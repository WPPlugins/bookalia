<?php
/**
 * The easy way to connect Google Calendar, through Bookalia's sign in relay on getbookalia.com.
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

use Bookalia\Support\RemoteData;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Only used after the owner presses "Connect Google Calendar" (the easy way). Then:
 *
 * 1. The site asks the relay once for a site id and key (it sends only the site address).
 * 2. The person goes to the relay with a signed state, then to Google, and agrees there.
 * 3. The relay sends them back here with a one time code. The site swaps it for the tokens with a
 *    signed server call. The tokens are kept in this site, like with the owner's own keys.
 * 4. When the access token runs out, the site sends its refresh token to the relay, which asks Google
 *    for a new access token. Calendar events go straight from the site to Google, never through the relay.
 *
 * Disconnect tells Google to drop the access straight from the site.
 */
final class GoogleRelay {

	public const OPTION = 'bookalia_google_relay';
	public const RETURN = 'bookalia_google_relay';
	public const BASE   = 'https://getbookalia.com/connect/google';

	/**
	 * The relay's address.
	 *
	 * @return string
	 */
	public static function base(): string {
		/**
		 * The address of the Google sign in relay.
		 *
		 * @param string $url Address without a slash at the end.
		 */
		return rtrim( (string) apply_filters( 'bookalia_google_relay_url', self::BASE ), '/' );
	}

	/**
	 * This site's address as the relay knows it (where wp-admin lives).
	 *
	 * @return string
	 */
	public static function site(): string {
		return rtrim( (string) site_url(), '/' );
	}

	/**
	 * The address the relay sends people back to.
	 *
	 * @return string
	 */
	public static function return_url(): string {
		return admin_url( 'admin-post.php?action=' . self::RETURN );
	}

	/**
	 * Base64url without padding.
	 *
	 * @param string $raw Bytes.
	 * @return string
	 */
	public static function b64( string $raw ): string {
		return rtrim( strtr( base64_encode( $raw ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- URL-safe form of signed data, not hiding code.
	}

	/**
	 * Sign a state: base64url JSON, a dot, and a base64url HMAC-SHA256 with the site key.
	 *
	 * @param array  $payload Values.
	 * @param string $key     Site key.
	 * @return string
	 */
	public static function sign( array $payload, string $key ): string {
		$body = self::b64( (string) wp_json_encode( $payload ) );
		return $body . '.' . self::b64( hash_hmac( 'sha256', $body, $key, true ) );
	}

	/**
	 * Check a state this site made and read it.
	 *
	 * @param string $state State.
	 * @param string $key   Site key.
	 * @return array|null
	 */
	public static function verify( string $state, string $key ): ?array {
		$parts = explode( '.', $state );
		if ( 2 !== count( $parts ) || '' === $key || strlen( $state ) > 2048 ) {
			return null;
		}
		if ( ! hash_equals( self::b64( hash_hmac( 'sha256', $parts[0], $key, true ) ), $parts[1] ) ) {
			return null;
		}
		$raw  = base64_decode( strtr( $parts[0], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- URL-safe form of signed data, not hiding code.
		$data = false === $raw ? null : json_decode( $raw, true );
		return is_array( $data ) && (int) ( $data['e'] ?? 0 ) >= time() ? $data : null;
	}

	/**
	 * The signature of a server call to the relay.
	 *
	 * @param string $key   Site key.
	 * @param string $kind  "redeem" or "refresh".
	 * @param int    $time  Time.
	 * @param string $value Code or refresh token.
	 * @return string
	 */
	public static function call_signature( string $key, string $kind, int $time, string $value ): string {
		return hash_hmac( 'sha256', $kind . "\n" . $time . "\n" . $value, $key );
	}

	/**
	 * This site's id and key from the relay. Asks the relay once, and again when the address changed.
	 *
	 * @return array{site_id: string, key: string, site: string}|WP_Error
	 */
	public static function credentials() {
		$saved = get_option( self::OPTION );
		$site  = self::site();
		if ( is_array( $saved ) && ! empty( $saved['site_id'] ) && ! empty( $saved['key'] ) && ( $saved['site'] ?? '' ) === $site ) {
			return array(
				'site_id' => (string) $saved['site_id'],
				'key'     => (string) $saved['key'],
				'site'    => $site,
			);
		}
		$res = self::post( 'register', array( 'site' => $site ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$site_id = RemoteData::id( $res['site_id'] ?? '', 64 );
		$key     = RemoteData::token( $res['key'] ?? '' );
		if ( '' === $site_id || '' === $key || ! preg_match( '/^bs_[a-f0-9]{24}$/', $site_id ) ) {
			return self::unreachable();
		}
		$creds = array(
			'site_id' => $site_id,
			'key'     => $key,
			'site'    => $site,
		);
		update_option( self::OPTION, $creds, false );
		return $creds;
	}

	/**
	 * The relay address to start the easy connect for an account.
	 *
	 * @param GoogleCalendar $account Account.
	 * @return string|WP_Error
	 */
	public static function start_url( GoogleCalendar $account ) {
		$creds = self::credentials();
		if ( is_wp_error( $creds ) ) {
			return $creds;
		}
		$nonce = wp_generate_password( 24, false );
		set_transient(
			'bookalia_gcal_relay_' . get_current_user_id(),
			array(
				'nonce'   => $nonce,
				'account' => $account->account(),
			),
			30 * MINUTE_IN_SECONDS
		);
		$state = self::sign(
			array(
				's' => $creds['site_id'],
				'u' => $creds['site'],
				'n' => $nonce,
				'r' => self::return_url(),
				'e' => time() + 25 * MINUTE_IN_SECONDS,
			),
			$creds['key']
		);
		return add_query_arg(
			rawurlencode_deep(
				array(
					'site'  => $creds['site'],
					'state' => $state,
				)
			),
			self::base() . '/start'
		);
	}

	/**
	 * Swap the one time code for tokens.
	 *
	 * @param string $code One time code.
	 * @return array{access_token: string, refresh_token: string, expires_in: int}|WP_Error
	 */
	public static function redeem( string $code ) {
		$creds = self::credentials();
		if ( is_wp_error( $creds ) ) {
			return $creds;
		}
		$res = self::post( 'redeem', self::signed( $creds, 'redeem', 'code', $code ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$access  = RemoteData::token( $res['access_token'] ?? '' );
		$refresh = RemoteData::token( $res['refresh_token'] ?? '' );
		if ( '' === $access || '' === $refresh ) {
			return new WP_Error( 'bookalia_google', __( 'Google did not connect. Press Connect again and allow access.', 'bookalia' ), array( 'status' => 422 ) );
		}
		return array(
			'access_token'  => $access,
			'refresh_token' => $refresh,
			'expires_in'    => isset( $res['expires_in'] ) ? RemoteData::int( $res['expires_in'] ) : 3600,
		);
	}

	/**
	 * A new access token for a refresh token.
	 *
	 * @param string $refresh_token Refresh token.
	 * @return array{access_token: string, expires_in: int}|WP_Error Code bookalia_google_revoked when Google took the access back.
	 */
	public static function refresh( string $refresh_token ) {
		$creds = self::credentials();
		if ( is_wp_error( $creds ) ) {
			return $creds;
		}
		$res = self::post( 'refresh', self::signed( $creds, 'refresh', 'refresh_token', $refresh_token ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$access = RemoteData::token( $res['access_token'] ?? '' );
		if ( '' === $access ) {
			return self::unreachable();
		}
		return array(
			'access_token' => $access,
			'expires_in'   => isset( $res['expires_in'] ) ? RemoteData::int( $res['expires_in'] ) : 3600,
		);
	}

	/**
	 * The fields of a signed server call.
	 *
	 * @param array  $creds Site id and key.
	 * @param string $kind  "redeem" or "refresh".
	 * @param string $field Field name of the value.
	 * @param string $value Value.
	 * @return array
	 */
	private static function signed( array $creds, string $kind, string $field, string $value ): array {
		$time = time();
		return array(
			'site_id' => $creds['site_id'],
			'site'    => $creds['site'],
			'time'    => $time,
			$field    => $value,
			'sig'     => self::call_signature( $creds['key'], $kind, $time, $value ),
		);
	}

	/**
	 * POST to the relay.
	 *
	 * @param string $path Path after the base.
	 * @param array  $body Fields.
	 * @return array|WP_Error JSON.
	 */
	private static function post( string $path, array $body ) {
		$res = wp_remote_post(
			self::base() . '/' . $path,
			array(
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => 15,
				'body'       => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return self::unreachable();
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$json = is_array( $json ) ? $json : array();
		if ( $code >= 200 && $code < 300 ) {
			return $json;
		}
		$why = sanitize_key( RemoteData::text( $json['error'] ?? '' ) );
		if ( 'invalid_grant' === $why ) {
			return new WP_Error( 'bookalia_google_revoked', __( 'Google did not accept the connection. Press Connect again.', 'bookalia' ), array( 'status' => 422 ) );
		}
		if ( 'bad_signature' === $why ) {
			// The relay does not know this key (for example the site moved). Ask for a new one next time.
			delete_option( self::OPTION );
		}
		if ( 'gone' === $why ) {
			return new WP_Error( 'bookalia_google', __( 'The link to Google ran out. Press Connect again.', 'bookalia' ), array( 'status' => 422 ) );
		}
		return self::unreachable();
	}

	/**
	 * The relay could not help.
	 *
	 * @return WP_Error
	 */
	private static function unreachable(): WP_Error {
		return new WP_Error( 'bookalia_google', __( 'We could not reach the Bookalia connect service. Try again in a few minutes, or use your own Google keys.', 'bookalia' ), array( 'status' => 502 ) );
	}

	/**
	 * The relay sends people back here.
	 *
	 * @return void
	 */
	public static function callback(): void {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bookalia' ), '', array( 'response' => 403 ) );
		}
		// Only someone who may manage this calendar account gets any further.
		$peek    = get_transient( 'bookalia_gcal_relay_' . get_current_user_id() );
		$account = is_array( $peek ) ? (string) ( $peek['account'] ?? '' ) : '';
		$asked   = GoogleCalendar::for_account( $account );
		if ( ! ( $asked ? $asked : new GoogleCalendar() )->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bookalia' ), '', array( 'response' => 403 ) );
		}
		$result = self::finish(
			isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The signed one time state is checked in finish().
			isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The signed one time state is checked in finish().
			isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '' // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The signed one time state is checked in finish().
		);
		if ( is_wp_error( $result ) && 'bookalia_forbidden' === $result->get_error_code() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bookalia' ), '', array( 'response' => 403 ) );
		}

		/** This filter is documented in src/Calendars/GoogleCalendar.php */
		$back = (string) apply_filters( 'bookalia_google_return', admin_url( 'admin.php?page=bookalia#/settings?s=calendar&google=' . ( is_wp_error( $result ) ? 'error' : 'connected' ) ), $result, $account );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Check the state, then swap the code for the account the connect was started for.
	 *
	 * @param string $state State the relay sent back.
	 * @param string $code  One time code.
	 * @param string $error Error the relay sent back.
	 * @return true|WP_Error
	 */
	public static function finish( string $state, string $code, string $error = '' ) {
		$key  = 'bookalia_gcal_relay_' . get_current_user_id();
		$want = get_transient( $key );
		delete_transient( $key );
		$want    = is_array( $want ) ? $want : array();
		$account = GoogleCalendar::for_account( (string) ( $want['account'] ?? '' ) );
		$account = $account ? $account : new GoogleCalendar();
		$saved   = get_option( self::OPTION );
		$data    = self::verify( $state, is_array( $saved ) ? (string) ( $saved['key'] ?? '' ) : '' );
		if ( null === $data || empty( $want['nonce'] ) || ! hash_equals( (string) $want['nonce'], (string) ( $data['n'] ?? '' ) ) ) {
			return $account->fail_message( __( 'The link to Google ran out. Press Connect again.', 'bookalia' ) );
		}
		if ( ! $account->can_manage() ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to do this.', 'bookalia' ), array( 'status' => 403 ) );
		}
		if ( '' !== $error || '' === $code ) {
			return $account->fail_message(
				'no_refresh_token' === $error
					? __( 'Google did not send a refresh token. Remove Bookalia from your Google account access and connect again.', 'bookalia' )
					: __( 'Google did not connect. Press Connect again and allow access.', 'bookalia' )
			);
		}
		$tokens = self::redeem( $code );
		if ( is_wp_error( $tokens ) ) {
			return $account->fail_message( $tokens->get_error_message() );
		}
		return $account->use_tokens( $tokens, GoogleCalendar::MODE_RELAY );
	}
}
