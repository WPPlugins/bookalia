<?php
/**
 * Send the site's emails through the owner's own Gmail account.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Options\DebugLog;
use Bookalia\Support\RemoteData;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Opt-in. The owner makes their own Google OAuth client (the same kind as for Google
 * Calendar), connects their Gmail account, and turns sending on. Emails then go out with
 * the Gmail API (gmail.send scope only). When Gmail can not send, the email goes out the
 * normal way (wp_mail), so nothing is lost. Nothing is sent to Google until the owner connects.
 */
final class Gmail {

	/**
	 * Whether wp_mail is building an email right now.
	 *
	 * @var bool
	 */
	private static bool $expected = false;

	public const OPTION    = 'bookalia_gmail';
	public const CALLBACK  = 'bookalia_gmail_oauth';
	public const AUTH_URL  = 'https://accounts.google.com/o/oauth2/v2/auth';
	public const TOKEN_URL = 'https://oauth2.googleapis.com/token';
	public const SEND_URL  = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';
	public const INFO_URL  = 'https://www.googleapis.com/oauth2/v3/userinfo';
	public const SCOPES    = 'https://www.googleapis.com/auth/gmail.send https://www.googleapis.com/auth/userinfo.email';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_post_' . self::CALLBACK, array( self::class, 'callback' ) );
		// Last, so a plugin that already sends the email itself still wins.
		add_filter( 'pre_wp_mail', array( self::class, 'expect' ), PHP_INT_MAX );
		// Last, when WordPress and other plugins have filled in the whole email.
		add_action( 'phpmailer_init', array( self::class, 'deliver' ), PHP_INT_MAX );
	}

	/**
	 * Saved values.
	 *
	 * @return array
	 */
	public static function data(): array {
		$saved = get_option( self::OPTION );
		return array_merge(
			array(
				'on'            => false,
				'client_id'     => '',
				'client_secret' => '',
				'access_token'  => '',
				'expires_at'    => 0,
				'refresh_token' => '',
				'account'       => '',
				'error'         => '',
			),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * Save some values.
	 *
	 * @param array $patch Values.
	 * @return void
	 */
	private static function put( array $patch ): void {
		update_option( self::OPTION, array_merge( self::data(), $patch ), false );
	}

	/**
	 * Connected and switched on.
	 *
	 * @return bool
	 */
	public static function active(): bool {
		$d = self::data();
		return ! empty( $d['on'] ) && '' !== $d['refresh_token'];
	}

	/**
	 * The address Google sends the owner back to.
	 *
	 * @return string
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=' . self::CALLBACK );
	}

	/**
	 * Save the client and the switch.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors.
	 */
	public static function save( array $input ): array {
		$d     = self::data();
		$patch = array();
		if ( isset( $input['client_id'] ) ) {
			$id = trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['client_id'] ) ) );
			if ( '' !== $id && ! preg_match( '/^[A-Za-z0-9._-]+$/', $id ) ) {
				return array( 'client_id' => __( 'Check the client ID. Copy it again from Google Cloud.', 'bookalia' ) );
			}
			$patch['client_id'] = $id;
		}
		if ( isset( $input['client_secret'] ) && '' !== trim( \Bookalia\Support\HookInput::raw( $input['client_secret'] ) ) ) {
			$patch['client_secret'] = trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['client_secret'] ) ) );
		}
		if ( isset( $input['on'] ) ) {
			$patch['on'] = rest_sanitize_boolean( $input['on'] );
			if ( $patch['on'] && '' === $d['refresh_token'] ) {
				return array( 'on' => __( 'Connect your Gmail account first.', 'bookalia' ) );
			}
		}
		if ( isset( $patch['client_id'] ) && $patch['client_id'] !== $d['client_id'] && '' !== $d['refresh_token'] ) {
			// A new client can not use the old tokens.
			$patch += array(
				'access_token'  => '',
				'refresh_token' => '',
				'account'       => '',
				'on'            => false,
			);
		}
		self::put( $patch );
		return array();
	}

	/**
	 * The Google sign in address, with a one time state.
	 *
	 * @return string|WP_Error
	 */
	public static function auth_url() {
		$d = self::data();
		if ( '' === $d['client_id'] || '' === $d['client_secret'] ) {
			return new WP_Error( 'bookalia_invalid', __( 'Add your client ID and client secret first.', 'bookalia' ), array( 'status' => 422 ) );
		}
		$state = wp_generate_password( 32, false );
		set_transient( 'bookalia_gmail_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
		return add_query_arg(
			rawurlencode_deep(
				array(
					'client_id'     => $d['client_id'],
					'redirect_uri'  => self::redirect_uri(),
					'response_type' => 'code',
					'scope'         => self::SCOPES,
					'access_type'   => 'offline',
					'prompt'        => 'consent',
					'state'         => $state,
				)
			),
			self::AUTH_URL
		);
	}

	/**
	 * Google sends the owner back here.
	 *
	 * @return void
	 */
	public static function callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bookalia' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The one time OAuth state is checked in finish().
		$result = self::finish(
			isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '',
			isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '',
			isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : ''
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		wp_safe_redirect( admin_url( 'admin.php?page=bookalia#/settings?s=sending&gmail=' . ( is_wp_error( $result ) ? 'error' : 'connected' ) ) );
		exit;
	}

	/**
	 * Check the state and swap the code for tokens.
	 *
	 * @param string $state State.
	 * @param string $code  Code.
	 * @param string $error Error.
	 * @return true|WP_Error
	 */
	public static function finish( string $state, string $code, string $error = '' ) {
		$key  = 'bookalia_gmail_state_' . get_current_user_id();
		$want = get_transient( $key );
		delete_transient( $key );
		if ( ! is_string( $want ) || '' === $want || ! hash_equals( $want, $state ) ) {
			return self::fail( __( 'The link to Google ran out. Press Connect again.', 'bookalia' ) );
		}
		if ( '' !== $error || '' === $code ) {
			return self::fail( __( 'Google did not connect. Press Connect again and allow access.', 'bookalia' ) );
		}
		$d    = self::data();
		$json = self::token_call(
			array(
				'code'          => $code,
				'client_id'     => $d['client_id'],
				'client_secret' => $d['client_secret'],
				'redirect_uri'  => self::redirect_uri(),
				'grant_type'    => 'authorization_code',
			)
		);
		if ( is_wp_error( $json ) ) {
			return self::fail( $json->get_error_message() );
		}
		if ( empty( $json['refresh_token'] ) ) {
			return self::fail( __( 'Google did not send a refresh token. Remove Bookalia from your Google account access and connect again.', 'bookalia' ) );
		}
		$account = '';
		$info    = wp_remote_get(
			self::INFO_URL,
			array(
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => 15,
				'headers'    => array( 'Authorization' => 'Bearer ' . RemoteData::token( $json['access_token'] ?? '' ) ),
			)
		);
		if ( ! is_wp_error( $info ) ) {
			$who     = json_decode( (string) wp_remote_retrieve_body( $info ), true );
			$account = is_array( $who ) ? RemoteData::email( $who['email'] ?? '' ) : '';
		}
		self::put(
			array(
				'access_token'  => RemoteData::token( $json['access_token'] ?? '' ),
				'expires_at'    => time() + RemoteData::int( $json['expires_in'] ?? HOUR_IN_SECONDS ),
				'refresh_token' => RemoteData::token( $json['refresh_token'] ?? '' ),
				'account'       => $account,
				'on'            => true,
				'error'         => '',
			)
		);
		return true;
	}

	/**
	 * Forget the tokens and stop sending with Gmail.
	 *
	 * @return void
	 */
	public static function disconnect(): void {
		$d = self::data();
		if ( '' !== $d['refresh_token'] ) {
			wp_remote_post(
				'https://oauth2.googleapis.com/revoke',
				array(
					'user-agent' => 'Bookalia WordPress plugin',
					'timeout'    => 10,
					'body'       => array( 'token' => $d['refresh_token'] ),
				)
			);
		}
		self::put(
			array(
				'access_token'  => '',
				'expires_at'    => 0,
				'refresh_token' => '',
				'account'       => '',
				'on'            => false,
				'error'         => '',
			)
		);
	}

	/**
	 * A fresh access token.
	 *
	 * @return string|WP_Error
	 */
	public static function token() {
		$d = self::data();
		if ( '' === $d['refresh_token'] ) {
			return new WP_Error( 'bookalia_google', __( 'Gmail is not connected.', 'bookalia' ) );
		}
		if ( '' !== $d['access_token'] && (int) $d['expires_at'] > time() + 60 ) {
			return $d['access_token'];
		}
		$json = self::token_call(
			array(
				'client_id'     => $d['client_id'],
				'client_secret' => $d['client_secret'],
				'refresh_token' => $d['refresh_token'],
				'grant_type'    => 'refresh_token',
			)
		);
		if ( is_wp_error( $json ) ) {
			self::put( array( 'error' => $json->get_error_message() ) );
			return $json;
		}
		self::put(
			array(
				'access_token' => RemoteData::token( $json['access_token'] ?? '' ),
				'expires_at'   => time() + RemoteData::int( $json['expires_in'] ?? HOUR_IN_SECONDS ),
				'error'        => '',
			)
		);
		return RemoteData::token( $json['access_token'] ?? '' );
	}

	/**
	 * Send one ready MIME message.
	 *
	 * @param string $mime Whole message with headers.
	 * @return true|WP_Error
	 */
	public static function send_raw( string $mime ) {
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$res = wp_remote_post(
			self::SEND_URL,
			array(
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => 20,
				'headers'    => array(
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json',
				),
				'body'       => (string) wp_json_encode( array( 'raw' => rtrim( strtr( base64_encode( $mime ), '+/', '-_' ), '=' ) ) ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- The Gmail API takes the message as base64url.
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'bookalia_gmail', __( 'We could not reach Gmail.', 'bookalia' ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code < 200 || $code > 299 ) {
			$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			/* translators: %s: error from Google. */
			return new WP_Error( 'bookalia_gmail', sprintf( __( 'Gmail said: %s', 'bookalia' ), is_array( $json ) ? RemoteData::text( $json['error']['message'] ?? $code ) : (string) $code ) );
		}
		return true;
	}

	/**
	 * Filter pre_wp_mail: note that wp_mail sends the next email. The value is never changed.
	 *
	 * @param mixed $pre Short circuit value from other plugins.
	 * @return mixed
	 */
	public static function expect( $pre ) {
		self::$expected = null === $pre;
		return $pre;
	}

	/**
	 * Action phpmailer_init: while Gmail is on, send the finished email with the Gmail API.
	 * When that does not work, the mailer stays as it is and WordPress sends it the normal way.
	 *
	 * @param mixed $mailer WordPress' mailer with the whole email in it, by reference.
	 * @return void
	 */
	public static function deliver( &$mailer ): void {
		$expected       = self::$expected;
		self::$expected = false;
		if ( ! $expected || ! self::active() || ! $mailer instanceof \PHPMailer\PHPMailer\PHPMailer ) {
			return;
		}
		$mime = self::mime( $mailer );
		$sent = is_wp_error( $mime ) ? $mime : self::send_raw( $mime );
		if ( is_wp_error( $sent ) ) {
			self::log_failure( $sent->get_error_message() );
			return;
		}
		$mailer = new GmailMailer( true );
	}

	/**
	 * The text of the whole message, made with a copy of the mailer.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer with the email in it.
	 * @return string|WP_Error
	 */
	private static function mime( \PHPMailer\PHPMailer\PHPMailer $mailer ) {
		$copy = clone $mailer;
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer's own properties.
		$copy->XMailer = ' ';
		// As for sendmail, every header stays in the text, Bcc included; Gmail takes the Bcc
		// header out when it sends.
		$copy->Mailer = 'sendmail';
		try {
			return $copy->preSend() ? $copy->getSentMIMEMessage() : new WP_Error( 'bookalia_gmail', $copy->ErrorInfo );
		} catch ( \PHPMailer\PHPMailer\Exception $e ) {
			return new WP_Error( 'bookalia_gmail', $e->getMessage() );
		}
		// phpcs:enable
	}

	/**
	 * Log a Gmail problem.
	 *
	 * @param string $message Message.
	 * @return void
	 */
	public static function log_failure( string $message ): void {
		self::put( array( 'error' => $message ) );
		DebugLog::write( 'emails', 'Gmail could not send, sent the normal way: ' . $message );
	}

	/**
	 * State for the screen. The secret and tokens never leave the server.
	 *
	 * @return array
	 */
	public static function status(): array {
		$d = self::data();
		return array(
			'on'           => self::active(),
			'connected'    => '' !== $d['refresh_token'],
			'client_id'    => $d['client_id'],
			'has_secret'   => '' !== $d['client_secret'],
			'account'      => $d['account'],
			'error'        => $d['error'],
			'redirect_uri' => self::redirect_uri(),
		);
	}

	/**
	 * A POST to the token address.
	 *
	 * @param array $body Fields.
	 * @return array|WP_Error
	 */
	private static function token_call( array $body ) {
		$res = wp_remote_post(
			self::TOKEN_URL,
			array(
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => 15,
				'body'       => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'bookalia_google', __( 'We could not reach Google. Try again soon.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$json   = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$code   = (int) wp_remote_retrieve_response_code( $res );
		$access = is_array( $json ) ? RemoteData::token( $json['access_token'] ?? '' ) : '';
		if ( $code < 200 || $code > 299 || '' === $access ) {
			return new WP_Error( 'bookalia_google', __( 'Google did not accept the connection. Press Connect again.', 'bookalia' ), array( 'status' => 422 ) );
		}
		// Keep only the clean token fields.
		$secs = isset( $json['expires_in'] ) ? RemoteData::int( $json['expires_in'] ) : 0;
		return array(
			'access_token'  => $access,
			'refresh_token' => RemoteData::token( $json['refresh_token'] ?? '' ),
			'expires_in'    => $secs >= 60 && $secs <= DAY_IN_SECONDS ? $secs : HOUR_IN_SECONDS,
		);
	}

	/**
	 * Save an error and return it.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function fail( string $message ): WP_Error {
		self::put( array( 'error' => $message ) );
		return new WP_Error( 'bookalia_google', $message, array( 'status' => 422 ) );
	}
}
