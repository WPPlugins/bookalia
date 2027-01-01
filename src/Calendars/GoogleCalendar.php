<?php
/**
 * Google Calendar two-way sync with the owner's own Google account.
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingService;
use Bookalia\Bookings\Statuses;
use Bookalia\Domain\Availability\BusyTime;
use Bookalia\Notifications\Mailer;
use Bookalia\Support\RemoteData;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Throwable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The owner makes an OAuth client in their own Google Cloud project and pastes its id and
 * secret. Nothing is sent to Google before they press Connect. Tokens stay on the server.
 *
 * One object is one Google account: the owner's, saved in one option.
 */
class GoogleCalendar implements CalendarProvider, SyncsBookings {

	public const OPTION   = 'bookalia_google_calendar';
	public const CALLBACK = 'bookalia_google_oauth';
	public const CHANGES  = 'bookalia_google_changes';

	/**
	 * How the account was connected: with the owner's own Google keys, or the easy way through
	 * Bookalia's sign in relay (GoogleRelay).
	 */
	public const MODE_OWN   = 'own';
	public const MODE_RELAY = 'relay';

	public const AUTH_URL   = 'https://accounts.google.com/o/oauth2/v2/auth';
	public const TOKEN_URL  = 'https://oauth2.googleapis.com/token';
	public const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
	public const API_URL    = 'https://www.googleapis.com/calendar/v3';

	/**
	 * Write events, and list calendars to pick one.
	 */
	public const SCOPES = 'https://www.googleapis.com/auth/calendar.events https://www.googleapis.com/auth/calendar.calendarlist.readonly';

	/**
	 * Bookalia events found in the calendar while reading busy times, for two-way changes.
	 *
	 * @var array[]
	 */
	private array $own = array();

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'google';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name(): string {
		return __( 'Google Calendar', 'bookalia' );
	}

	/**
	 * Which account this is: "" for the owner. A class that extends this one can name its own.
	 *
	 * @return string
	 */
	public function account(): string {
		return '';
	}

	/**
	 * The person whose free times this calendar blocks: the owner.
	 *
	 * @return int
	 */
	public function staff(): int {
		return self::staff_id();
	}

	/**
	 * The owner's saved values with defaults.
	 *
	 * @return array
	 */
	public static function data(): array {
		$saved = get_option( self::OPTION );
		return array_merge(
			array(
				'client_id'     => '',
				'client_secret' => '',
				'calendar_id'   => '',
				'calendar_name' => '',
				'access_token'  => '',
				'expires_at'    => 0,
				'refresh_token' => '',
				'push'          => true,
				'block'         => true,
				'error'         => '',
				'error_at'      => 0,
				'synced_at'     => 0,
				'account_email' => '',
				'mode'          => '',
			),
			GoogleRules::defaults(),
			is_array( $saved ) ? $saved : array()
		);
	}

	/**
	 * This account's saved values.
	 *
	 * @return array
	 */
	protected function get(): array {
		return self::data();
	}

	/**
	 * Save some of this account's values.
	 *
	 * @param array $patch Values.
	 * @return void
	 */
	protected function set( array $patch ): void {
		update_option( self::OPTION, array_merge( self::data(), $patch ), false );
	}

	/**
	 * The advanced settings this account uses.
	 *
	 * @return array
	 */
	public function settings(): array {
		return GoogleRules::clean( $this->get() );
	}

	/**
	 * The business's own OAuth client.
	 *
	 * @return array{client_id: string, client_secret: string}
	 */
	public function client(): array {
		$d = self::data();
		return array(
			'client_id'     => (string) $d['client_id'],
			'client_secret' => (string) $d['client_secret'],
		);
	}

	/**
	 * Whether the current person may connect or change this account.
	 *
	 * @return bool
	 */
	public function can_manage(): bool {
		return \Bookalia\Rest\CalendarsController::can_change();
	}

	/**
	 * Connected: has a refresh token and a calendar.
	 *
	 * @return bool
	 */
	public function connected(): bool {
		$d = $this->get();
		return '' !== (string) $d['refresh_token'] && '' !== (string) $d['calendar_id'];
	}

	/**
	 * Whether this account uses the easy way (Bookalia's relay) for its tokens.
	 *
	 * @return bool
	 */
	public function uses_relay(): bool {
		return self::MODE_RELAY === (string) ( $this->get()['mode'] ?? '' );
	}

	/**
	 * Whether the easy way is offered.
	 *
	 * @return bool
	 */
	public static function relay_enabled(): bool {
		/**
		 * Offer "Connect Google Calendar" through Bookalia's sign in relay.
		 *
		 * @param bool $on On.
		 */
		return (bool) apply_filters( 'bookalia_google_relay_enabled', true );
	}

	/**
	 * The relay address to start the easy way for this account.
	 *
	 * @return string|WP_Error
	 */
	public function start_relay() {
		if ( ! self::relay_enabled() ) {
			return new WP_Error( 'bookalia_invalid', __( 'Use your own Google keys to connect.', 'bookalia' ), array( 'status' => 422 ) );
		}
		return GoogleRelay::start_url( $this );
	}

	/**
	 * The address Google sends people back to. The owner adds it to their OAuth client.
	 *
	 * @return string
	 */
	public static function redirect_uri(): string {
		return admin_url( 'admin-post.php?action=' . self::CALLBACK );
	}

	/**
	 * Save the owner's client id, secret and choices from the settings screen.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $input ): array {
		return ( new self() )->save_input( $input );
	}

	/**
	 * Save choices for this account. Only the owner's account holds the OAuth client.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public function save_input( array $input ): array {
		$d     = $this->get();
		$patch = array();
		$owner = '' === $this->account();
		if ( $owner && isset( $input['client_id'] ) ) {
			$id = trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['client_id'] ) ) );
			if ( '' !== $id && ! preg_match( '/^[A-Za-z0-9._-]+$/', $id ) ) {
				return array( 'client_id' => __( 'Check the client ID. Copy it again from Google Cloud.', 'bookalia' ) );
			}
			$patch['client_id'] = $id;
		}
		if ( $owner && isset( $input['client_secret'] ) && '' !== trim( \Bookalia\Support\HookInput::raw( $input['client_secret'] ) ) ) {
			$patch['client_secret'] = trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['client_secret'] ) ) );
		}
		foreach ( array( 'push', 'block' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$patch[ $key ] = rest_sanitize_boolean( $input[ $key ] );
			}
		}

		// Advanced settings: only the ones sent change.
		$advanced = array_intersect_key( $input, GoogleRules::defaults() );
		if ( $advanced ) {
			$patch = array_merge( $patch, array_intersect_key( GoogleRules::clean( array_merge( GoogleRules::clean( $d ), $advanced ) ), $advanced ) );
		}

		$new_cal   = isset( $input['calendar_id'] ) && \Bookalia\Support\HookInput::raw( $input['calendar_id'] ) !== (string) $d['calendar_id'];
		$new_busy  = isset( $patch['busy_calendars'] ) && GoogleRules::clean( $d )['busy_calendars'] !== $patch['busy_calendars'];
		$need_list = '' !== (string) $d['refresh_token'] && ( $new_cal || $new_busy );
		$list      = $need_list ? $this->calendars() : array();
		if ( is_wp_error( $list ) ) {
			return array( 'calendar_id' => $list->get_error_message() );
		}
		if ( isset( $input['calendar_id'] ) && '' !== (string) $d['refresh_token'] ) {
			$want = sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['calendar_id'] ) );
			if ( $want !== $d['calendar_id'] ) {
				$found = null;
				foreach ( $list as $cal ) {
					if ( $cal['id'] === $want && $cal['write'] ) {
						$found = $cal;
					}
				}
				if ( ! $found ) {
					return array( 'calendar_id' => __( 'Pick a calendar from the list', 'bookalia' ) );
				}
				$patch['calendar_id']   = $found['id'];
				$patch['calendar_name'] = $found['name'];
			}
		}
		if ( isset( $patch['busy_calendars'] ) && $need_list ) {
			$ids = wp_list_pluck( $list, 'id' );
			foreach ( $patch['busy_calendars'] as $cal ) {
				if ( ! in_array( $cal, $ids, true ) ) {
					return array( 'busy_calendars' => __( 'Pick calendars from the list', 'bookalia' ) );
				}
			}
		}
		$changed_id = isset( $patch['client_id'] ) && $patch['client_id'] !== $d['client_id'];
		$this->set( $patch );
		// A new client cannot use the old tokens. The easy way does not use the owner's client.
		if ( $changed_id && '' !== $d['refresh_token'] && self::MODE_RELAY !== (string) ( $d['mode'] ?? '' ) ) {
			$this->disconnect();
		}
		if ( array_intersect_key( $patch, array_flip( array( 'calendar_id', 'block', 'busy_calendars', 'all_day', 'ignore_free', 'buffer_before', 'buffer_after', 'days_back', 'days_ahead' ) ) ) ) {
			Calendars::refresh();
		}
		return array();
	}

	/**
	 * The Google sign in address for the owner.
	 *
	 * @return string|WP_Error
	 */
	public static function auth_url() {
		return ( new self() )->start();
	}

	/**
	 * The Google sign in address for this account, with a one time state tied to this user.
	 *
	 * @return string|WP_Error
	 */
	public function start() {
		$c = $this->client();
		if ( '' === $c['client_id'] || '' === $c['client_secret'] ) {
			return new WP_Error( 'bookalia_invalid', __( 'Add your client ID and client secret first.', 'bookalia' ), array( 'status' => 422 ) );
		}
		$state = wp_generate_password( 32, false );
		set_transient(
			'bookalia_gcal_state_' . get_current_user_id(),
			array(
				'state'   => $state,
				'account' => $this->account(),
			),
			15 * MINUTE_IN_SECONDS
		);
		return add_query_arg(
			rawurlencode_deep(
				array(
					'client_id'              => $c['client_id'],
					'redirect_uri'           => self::redirect_uri(),
					'response_type'          => 'code',
					'scope'                  => self::SCOPES,
					'access_type'            => 'offline',
					'prompt'                 => 'consent',
					'include_granted_scopes' => 'true',
					'state'                  => $state,
				)
			),
			self::AUTH_URL
		);
	}

	/**
	 * The account object for an account key.
	 *
	 * @param string $account Account key.
	 * @return GoogleCalendar|null
	 */
	public static function for_account( string $account ): ?GoogleCalendar {
		if ( '' === $account ) {
			return new self();
		}

		/**
		 * The Google account object for a key. Add-ons can answer this.
		 *
		 * @param GoogleCalendar|null $found   Account, or null.
		 * @param string              $account Account key.
		 */
		$found = apply_filters( 'bookalia_google_account', null, $account );
		return $found instanceof self ? $found : null;
	}

	/**
	 * Google sends people back here after they agree.
	 *
	 * @return void
	 */
	public static function callback(): void {
		if ( ! is_user_logged_in() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bookalia' ), '', array( 'response' => 403 ) );
		}
		// Only someone who may manage this calendar account gets any further.
		$peek    = get_transient( 'bookalia_gcal_state_' . get_current_user_id() );
		$account = is_array( $peek ) ? (string) ( $peek['account'] ?? '' ) : '';
		$asked   = self::for_account( $account );
		if ( ! ( $asked ? $asked : new self() )->can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bookalia' ), '', array( 'response' => 403 ) );
		}
		$result = self::finish(
			isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The one time OAuth state is checked in finish().
			isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The one time OAuth state is checked in finish().
			isset( $_GET['error'] ) ? sanitize_key( wp_unslash( $_GET['error'] ) ) : '' // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- The one time OAuth state is checked in finish().
		);
		if ( is_wp_error( $result ) && 'bookalia_forbidden' === $result->get_error_code() ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'bookalia' ), '', array( 'response' => 403 ) );
		}

		/**
		 * Where to go back after the Google sign in.
		 *
		 * @param string        $url     Address.
		 * @param true|WP_Error $result  How it went.
		 * @param string        $account Account key: "" for the owner.
		 */
		$back = (string) apply_filters( 'bookalia_google_return', admin_url( 'admin.php?page=bookalia#/settings?s=calendar&google=' . ( is_wp_error( $result ) ? 'error' : 'connected' ) ), $result, $account );
		wp_safe_redirect( $back );
		exit;
	}

	/**
	 * Check the state, then finish the sign in for the account it was started for.
	 *
	 * @param string $state State Google sent back.
	 * @param string $code  Code Google sent back.
	 * @param string $error Error Google sent back.
	 * @return true|WP_Error
	 */
	public static function finish( string $state, string $code, string $error = '' ) {
		$key  = 'bookalia_gcal_state_' . get_current_user_id();
		$want = get_transient( $key );
		delete_transient( $key );
		$saved   = is_array( $want ) ? (string) ( $want['state'] ?? '' ) : ( is_string( $want ) ? $want : '' );
		$account = self::for_account( is_array( $want ) ? (string) ( $want['account'] ?? '' ) : '' );
		if ( ! $account ) {
			$account = new self();
		}
		if ( '' === $saved || ! hash_equals( $saved, $state ) ) {
			return $account->fail( __( 'The link to Google ran out. Press Connect again.', 'bookalia' ) );
		}
		if ( ! $account->can_manage() ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to do this.', 'bookalia' ), array( 'status' => 403 ) );
		}
		return $account->complete( $code, $error );
	}

	/**
	 * Swap the code for tokens and pick the main calendar.
	 *
	 * @param string $code  Code Google sent back.
	 * @param string $error Error Google sent back.
	 * @return true|WP_Error
	 */
	public function complete( string $code, string $error = '' ) {
		if ( '' !== $error || '' === $code ) {
			return $this->fail( __( 'Google did not connect. Press Connect again and allow access.', 'bookalia' ) );
		}
		$c    = $this->client();
		$json = self::token_call(
			array(
				'code'          => $code,
				'client_id'     => $c['client_id'],
				'client_secret' => $c['client_secret'],
				'redirect_uri'  => self::redirect_uri(),
				'grant_type'    => 'authorization_code',
			)
		);
		if ( is_wp_error( $json ) ) {
			return $this->fail( $json->get_error_message() );
		}
		return $this->use_tokens( $json, self::MODE_OWN );
	}

	/**
	 * Keep new tokens and pick the main calendar.
	 *
	 * @param array  $json Tokens: access_token, refresh_token, expires_in.
	 * @param string $mode MODE_OWN or MODE_RELAY.
	 * @return true|WP_Error
	 */
	public function use_tokens( array $json, string $mode ) {
		$access  = RemoteData::token( $json['access_token'] ?? '' );
		$refresh = RemoteData::token( $json['refresh_token'] ?? '' );
		if ( '' === $refresh || '' === $access ) {
			return $this->fail( __( 'Google did not send a refresh token. Remove Bookalia from your Google account access and connect again.', 'bookalia' ) );
		}
		$this->set(
			array(
				'access_token'  => $access,
				'expires_at'    => time() + self::expires_in( $json ),
				'refresh_token' => $refresh,
				'mode'          => self::MODE_RELAY === $mode ? self::MODE_RELAY : self::MODE_OWN,
				'error'         => '',
				'error_at'      => 0,
			)
		);

		// Start with the main calendar. The owner can pick another one.
		$list = $this->calendars();
		$main = null;
		foreach ( is_wp_error( $list ) ? array() : $list as $cal ) {
			if ( $cal['write'] && ( $cal['primary'] || ! $main ) ) {
				$main = $cal;
			}
		}
		$this->set(
			array(
				'calendar_id'   => $main ? $main['id'] : 'primary',
				'calendar_name' => $main ? $main['name'] : __( 'Main calendar', 'bookalia' ),
				'account_email' => $main && $main['primary'] ? \Bookalia\Support\RemoteData::email( $main['id'] ) : '',
			)
		);
		Calendars::reset();
		Calendars::refresh();
		Calendars::plan_refresh();
		return true;
	}

	/**
	 * Save an error for the screen and return it (for the easy way in GoogleRelay).
	 *
	 * @param string $message Message people see.
	 * @return WP_Error
	 */
	public function fail_message( string $message ): WP_Error {
		return $this->fail( $message );
	}

	/**
	 * Save an error for the screen and return it.
	 *
	 * @param string $message Message people see.
	 * @return WP_Error
	 */
	protected function fail( string $message ): WP_Error {
		$this->set(
			array(
				'error'    => $message,
				'error_at' => time(),
			)
		);
		return new WP_Error( 'bookalia_google', $message, array( 'status' => 422 ) );
	}

	/**
	 * Forget the tokens and the busy times, and tell Google to drop the access.
	 *
	 * @param bool $remove_events Also delete the events Bookalia made, from yesterday on.
	 * @return int How many events were deleted.
	 */
	public function disconnect( bool $remove_events = false ): int {
		$d       = $this->get();
		$removed = 0;
		if ( $remove_events && $this->connected() ) {
			$removed = $this->remove_all();
		}
		$token = '' !== (string) $d['refresh_token'] ? (string) $d['refresh_token'] : (string) $d['access_token'];
		if ( '' !== $token ) {
			wp_remote_post(
				self::REVOKE_URL,
				array(
					'user-agent' => 'Bookalia WordPress plugin',
					'timeout'    => 8,
					'body'       => array( 'token' => $token ),
				)
			);
		}
		$this->set(
			array(
				'access_token'  => '',
				'expires_at'    => 0,
				'refresh_token' => '',
				'calendar_id'   => '',
				'calendar_name' => '',
				'account_email' => '',
				'mode'          => '',
				'error'         => '',
				'error_at'      => 0,
			)
		);
		$this->forget_changes();
		Calendars::reset();
		Calendars::refresh();
		Calendars::plan_refresh();
		return $removed;
	}

	/**
	 * Delete Bookalia's events in the chosen calendar, from yesterday to a year ahead.
	 *
	 * @return int How many were deleted.
	 */
	private function remove_all(): int {
		$utc   = new DateTimeZone( 'UTC' );
		$from  = ( new DateTimeImmutable( 'now', $utc ) )->modify( '-1 day' );
		$to    = ( new DateTimeImmutable( 'now', $utc ) )->modify( '+400 days' );
		$ids   = array();
		$page  = '';
		$count = 0;
		for ( $i = 0; $i < 20; $i++ ) {
			$query = array(
				'timeMin'      => $from->format( 'Y-m-d\TH:i:s\Z' ),
				'timeMax'      => $to->format( 'Y-m-d\TH:i:s\Z' ),
				'singleEvents' => 'true',
				'maxResults'   => 250,
				'fields'       => 'nextPageToken,items(id)',
			);
			if ( '' !== $page ) {
				$query['pageToken'] = $page;
			}
			$res = $this->api( 'GET', $this->cal_path(), null, $query );
			if ( is_wp_error( $res ) || 200 !== $res[0] ) {
				break;
			}
			foreach ( (array) ( $res[1]['items'] ?? array() ) as $item ) {
				$id = is_array( $item ) ? (string) ( $item['id'] ?? '' ) : '';
				if ( 0 === strpos( $id, self::prefix() ) ) {
					$ids[] = $id;
				}
			}
			$page = (string) ( $res[1]['nextPageToken'] ?? '' );
			if ( '' === $page ) {
				break;
			}
		}
		foreach ( array_unique( $ids ) as $id ) {
			$res = $this->api( 'DELETE', $this->cal_path() . '/' . $id, null, array( 'sendUpdates' => 'none' ) );
			if ( ! is_wp_error( $res ) && ( ( $res[0] >= 200 && $res[0] < 300 ) || in_array( $res[0], array( 404, 410 ), true ) ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * A POST to the token address.
	 *
	 * @param array $body Form fields.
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
			return new WP_Error( 'bookalia_google', __( 'We could not reach Google. Check the internet connection of your website, then try again.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( $code < 200 || $code > 299 || ! is_array( $json ) || empty( $json['access_token'] ) ) {
			$why = is_array( $json ) ? sanitize_key( RemoteData::text( $json['error'] ?? '' ) ) : '';
			return new WP_Error(
				'invalid_grant' === $why ? 'bookalia_google_revoked' : 'bookalia_google',
				'invalid_client' === $why ? __( 'Google did not accept the client ID or secret. Check them and try again.', 'bookalia' ) : __( 'Google did not accept the connection. Press Connect again.', 'bookalia' ),
				array( 'status' => 422 )
			);
		}
		$access = RemoteData::token( $json['access_token'] );
		if ( '' === $access ) {
			return new WP_Error( 'bookalia_google', __( 'Google did not accept the connection. Press Connect again.', 'bookalia' ), array( 'status' => 422 ) );
		}
		// Keep only the clean token fields.
		return array(
			'access_token'  => $access,
			'refresh_token' => RemoteData::token( $json['refresh_token'] ?? '' ),
			'expires_in'    => self::expires_in( $json ),
		);
	}

	/**
	 * A fresh access token. Uses the refresh token when the old one ran out.
	 *
	 * @param bool $force Get a new one even when the old one still works.
	 * @return string|WP_Error
	 */
	public function token( bool $force = false ) {
		$d = $this->get();
		if ( '' === (string) $d['refresh_token'] ) {
			return new WP_Error( 'bookalia_google', __( 'Google Calendar is not connected.', 'bookalia' ), array( 'status' => 422 ) );
		}
		if ( ! $force && '' !== (string) $d['access_token'] && (int) $d['expires_at'] > time() + 60 ) {
			return (string) $d['access_token'];
		}
		if ( self::MODE_RELAY === (string) ( $d['mode'] ?? '' ) ) {
			// The easy way: the relay holds the client secret and asks Google for us.
			$json = GoogleRelay::refresh( (string) $d['refresh_token'] );
		} else {
			$c    = $this->client();
			$json = self::token_call(
				array(
					'client_id'     => $c['client_id'],
					'client_secret' => $c['client_secret'],
					'refresh_token' => (string) $d['refresh_token'],
					'grant_type'    => 'refresh_token',
				)
			);
		}
		if ( is_wp_error( $json ) ) {
			if ( 'bookalia_google_revoked' === $json->get_error_code() ) {
				// The access was taken away in Google. Stop syncing and say so.
				$this->set(
					array(
						'access_token'  => '',
						'refresh_token' => '',
						'error'         => __( 'Google stopped the connection. This happens when access is removed in the Google account, or the password changes. Press Connect again.', 'bookalia' ),
						'error_at'      => time(),
					)
				);
				Calendars::reset();
			}
			return $json;
		}
		$access = RemoteData::token( $json['access_token'] ?? '' );
		if ( '' === $access ) {
			return new WP_Error( 'bookalia_google', __( 'Google did not accept the connection. Press Connect again.', 'bookalia' ), array( 'status' => 422 ) );
		}
		$patch   = array(
			'access_token' => $access,
			'expires_at'   => time() + self::expires_in( $json ),
		);
		$refresh = RemoteData::token( $json['refresh_token'] ?? '' );
		if ( '' !== $refresh ) {
			$patch['refresh_token'] = $refresh;
		}
		$this->set( $patch );
		return $patch['access_token'];
	}

	/**
	 * Seconds until a new access token runs out, from Google's answer: 1 minute to 1 day, else 1 hour.
	 *
	 * @param array $json Token answer.
	 * @return int
	 */
	private static function expires_in( array $json ): int {
		$secs = isset( $json['expires_in'] ) ? RemoteData::int( $json['expires_in'] ) : 0;
		return $secs >= 60 && $secs <= DAY_IN_SECONDS ? $secs : HOUR_IN_SECONDS;
	}

	/**
	 * Call the Calendar API. Tries once more with a new token when Google says the token is old.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path after /calendar/v3.
	 * @param array|null $body   JSON body.
	 * @param array      $query  Query args.
	 * @return array{0: int, 1: array}|WP_Error Status code and JSON.
	 */
	public function api( string $method, string $path, ?array $body = null, array $query = array() ) {
		$url = self::API_URL . $path;
		if ( $query ) {
			$url = add_query_arg( rawurlencode_deep( $query ), $url );
		}
		for ( $try = 0; $try < 2; $try++ ) {
			$token = $this->token( $try > 0 );
			if ( is_wp_error( $token ) ) {
				return $token;
			}
			$args = array(
				'method'     => $method,
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => 15,
				'headers'    => array(
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				),
			);
			if ( null !== $body ) {
				$args['headers']['Content-Type'] = 'application/json';
				$args['body']                    = (string) wp_json_encode( $body );
			}
			$res = wp_remote_request( $url, $args );
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'bookalia_google', __( 'We could not reach Google. Check the internet connection of your website, then try again.', 'bookalia' ), array( 'status' => 502 ) );
			}
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( 401 !== $code ) {
				$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
				return array( $code, is_array( $json ) ? $json : array() );
			}
		}
		return new WP_Error( 'bookalia_google', GoogleRules::explain( 401 ), array( 'status' => 422 ) );
	}

	/**
	 * Calendars in the account. `write` is true for the ones Bookalia can add events to.
	 *
	 * @return array<int, array{id: string, name: string, primary: bool, write: bool, color: string}>|WP_Error
	 */
	public function calendars() {
		$res = $this->api( 'GET', '/users/me/calendarList', null, array( 'maxResults' => 250 ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 200 !== $res[0] ) {
			return new WP_Error( 'bookalia_google', __( 'We could not read your calendars from Google.', 'bookalia' ) . ' ' . GoogleRules::explain( (int) $res[0] ), array( 'status' => 502 ) );
		}
		$out = array();
		foreach ( (array) ( $res[1]['items'] ?? array() ) as $item ) {
			if ( is_array( $item ) && ! empty( $item['id'] ) ) {
				$role = RemoteData::text( $item['accessRole'] ?? 'writer' );
				$id   = RemoteData::text( $item['id'], 1024 );
				if ( '' === $id ) {
					continue;
				}
				$out[] = array(
					'id'      => $id,
					'name'    => RemoteData::text( $item['summaryOverride'] ?? $item['summary'] ?? $id, 255 ),
					'primary' => ! empty( $item['primary'] ),
					'write'   => in_array( $role, array( 'owner', 'writer' ), true ),
					'color'   => (string) sanitize_hex_color( RemoteData::text( $item['backgroundColor'] ?? '' ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * The Google event id of a booking. Google allows the letters a to v and digits. The site
	 * part keeps two sites that share a calendar apart.
	 *
	 * @param int $booking_id Booking id.
	 * @return string
	 */
	public static function event_id( int $booking_id ): string {
		return self::prefix() . $booking_id;
	}

	/**
	 * Start of every event id this site writes.
	 *
	 * @return string
	 */
	public static function prefix(): string {
		return 'bk' . substr( md5( (string) home_url() ), 0, 10 ) . 'b';
	}

	/**
	 * Path of a calendar's events. The chosen calendar when none is given.
	 *
	 * @param string $calendar Calendar id.
	 * @return string
	 */
	protected function cal_path( string $calendar = '' ): string {
		return '/calendars/' . rawurlencode( '' !== $calendar ? $calendar : (string) $this->get()['calendar_id'] ) . '/events';
	}

	/**
	 * Write a booking out, take it off, or keep it marked cancelled, by its status.
	 *
	 * @param int        $id      Booking id.
	 * @param array|null $booking The booking, or null when it is gone.
	 * @return true|WP_Error
	 */
	public function sync( int $id, ?array $booking ) {
		if ( ! $this->connected() || ! $this->get()['push'] ) {
			return true;
		}
		$status = $booking ? (string) $booking['status'] : '';
		$action = GoogleRules::action( (bool) $booking, $booking && ! in_array( $status, Statuses::free(), true ), $booking && in_array( $status, Statuses::pending_keys(), true ), $this->settings() );
		if ( GoogleRules::PUSH === $action ) {
			return $this->push( (array) $booking );
		}
		if ( GoogleRules::CANCEL === $action ) {
			// Deleted in Google first: do not bring it back.
			if ( get_transient( $this->gone_key( $id ) ) ) {
				return true;
			}
			return $this->write( (array) $booking, true );
		}
		return $this->remove( $id );
	}

	/**
	 * Add or change the booking's event.
	 *
	 * @param array $booking Booking.
	 * @return true|WP_Error
	 */
	public function push( array $booking ) {
		if ( ! $this->connected() || ! $this->get()['push'] ) {
			return true;
		}
		return $this->write( $booking, false );
	}

	/**
	 * Save the event in Google: change it, or add it when it is not there.
	 *
	 * @param array $booking   Booking.
	 * @param bool  $cancelled Mark it cancelled (it stays, but does not block time).
	 * @return true|WP_Error
	 */
	private function write( array $booking, bool $cancelled ) {
		$id       = (int) $booking['id'];
		$settings = $this->settings();
		$event    = self::event( $booking, $settings, $cancelled );
		$query    = array( 'sendUpdates' => ! empty( $settings['invite'] ) ? 'all' : 'none' );
		$res      = $this->api( 'PUT', $this->cal_path() . '/' . self::event_id( $id ), $event, $query );
		if ( ! is_wp_error( $res ) && 404 === $res[0] ) {
			$res = $this->api( 'POST', $this->cal_path(), array_merge( array( 'id' => self::event_id( $id ) ), $event ), $query );
		}
		$out = $this->result( $res );
		\Bookalia\Options\DebugLog::write( 'calendar_sync', true === $out ? 'Event saved in Google Calendar' : 'Google Calendar save failed: ' . $out->get_error_message(), array( 'booking' => $id ) );
		if ( true !== $out ) {
			\Bookalia\Support\ErrorLog::add( 'calendar_sync', 'Google Calendar save failed: ' . $out->get_error_message(), array( 'booking' => $id ) );
		}
		return $out;
	}

	/**
	 * Delete the booking's event.
	 *
	 * @param int $booking_id Booking id.
	 * @return true|WP_Error
	 */
	public function remove( int $booking_id ) {
		if ( ! $this->connected() || ! $this->get()['push'] ) {
			return true;
		}
		$query = array( 'sendUpdates' => ! empty( $this->settings()['invite'] ) ? 'all' : 'none' );
		$res   = $this->api( 'DELETE', $this->cal_path() . '/' . self::event_id( $booking_id ), null, $query );
		if ( ! is_wp_error( $res ) && in_array( $res[0], array( 404, 410 ), true ) ) {
			return true;
		}
		$out = $this->result( $res );
		\Bookalia\Options\DebugLog::write( 'calendar_sync', true === $out ? 'Event removed from Google Calendar' : 'Google Calendar remove failed: ' . $out->get_error_message(), array( 'booking' => $booking_id ) );
		if ( true !== $out ) {
			\Bookalia\Support\ErrorLog::add( 'calendar_sync', 'Google Calendar remove failed: ' . $out->get_error_message(), array( 'booking' => $booking_id ) );
		}
		return $out;
	}

	/**
	 * Turn an API answer into true or an error, and remember the last error for the screen.
	 *
	 * @param array|WP_Error $res Answer.
	 * @return true|WP_Error
	 */
	private function result( $res ) {
		if ( is_wp_error( $res ) ) {
			return $this->fail( $res->get_error_message() );
		}
		if ( $res[0] < 200 || $res[0] > 299 ) {
			return $this->fail( GoogleRules::explain( (int) $res[0] ) );
		}
		$this->ok();
		return true;
	}

	/**
	 * A call worked: clear the error and note the time.
	 *
	 * @return void
	 */
	private function ok(): void {
		$patch = array( 'synced_at' => time() );
		if ( '' !== (string) $this->get()['error'] ) {
			$patch['error']    = '';
			$patch['error_at'] = 0;
		}
		$this->set( $patch );
	}

	/**
	 * The event Google gets for a booking: when, what and who. No payment details.
	 *
	 * @param array $booking   Booking.
	 * @param array $settings  Advanced settings. The owner's when empty.
	 * @param bool  $cancelled Mark it cancelled.
	 * @return array
	 */
	public static function event( array $booking, array $settings = array(), bool $cancelled = false ): array {
		$settings = $settings ? $settings : ( new self() )->settings();
		$values   = self::values( $booking );
		$title    = GoogleRules::title( $settings, $values );
		$event    = array(
			/* translators: %s: event title. */
			'summary'            => $cancelled ? sprintf( __( 'Cancelled: %s', 'bookalia' ), $title ) : $title,
			'description'        => GoogleRules::description( $settings, $values ),
			'start'              => array(
				'dateTime' => (string) $booking['start'],
				'timeZone' => (string) ( $booking['timezone'] ?? 'UTC' ),
			),
			'end'                => array(
				'dateTime' => (string) $booking['end'],
				'timeZone' => (string) ( $booking['timezone'] ?? 'UTC' ),
			),
			'status'             => 'confirmed',
			'transparency'       => $cancelled ? 'transparent' : 'opaque',
			'extendedProperties' => array( 'private' => array( 'bookalia_booking' => (string) (int) $booking['id'] ) ),
		);
		$where    = GoogleRules::where( $settings, $values );
		if ( '' !== $where ) {
			$event['location'] = $where;
		}
		if ( '' !== (string) $settings['color'] ) {
			$event['colorId'] = (string) $settings['color'];
		}
		$email = sanitize_email( (string) ( $booking['email'] ?? '' ) );
		if ( ! empty( $settings['invite'] ) && '' !== $email && ! $cancelled ) {
			$event['attendees'] = array(
				array(
					'email'       => $email,
					'displayName' => (string) ( $booking['customer'] ?? '' ),
				),
			);
		}
		$reminders = GoogleRules::reminders( $settings );
		if ( null !== $reminders ) {
			$event['reminders'] = $reminders;
		}

		/**
		 * Filter the Google Calendar event for a booking.
		 *
		 * @param array $event   Event.
		 * @param array $booking Booking.
		 */
		return (array) apply_filters( 'bookalia_google_event', $event, $booking );
	}

	/**
	 * Placeholder values for a booking, the same ones emails use.
	 *
	 * @param array $booking Booking.
	 * @return array<string, string>
	 */
	private static function values( array $booking ): array {
		try {
			return Mailer::values( $booking + array( 'extras' => array() ) );
		} catch ( Throwable $e ) {
			$parts = explode( ' ', trim( (string) ( $booking['customer'] ?? '' ) ) );
			return array(
				'customer_full_name'  => (string) ( $booking['customer'] ?? '' ),
				'customer_first_name' => (string) ( $parts[0] ?? '' ),
				'customer_email'      => (string) ( $booking['email'] ?? '' ),
				'customer_phone'      => (string) ( $booking['phone'] ?? '' ),
				'customer_note'       => (string) ( $booking['customer_note'] ?? '' ),
				'service_name'        => (string) ( $booking['service'] ?? '' ),
				'booking_id'          => (string) ( $booking['code'] ?? '' ),
				'booking_where'       => (string) ( $booking['location'] ?? '' ),
			);
		}
	}

	/**
	 * Busy events in the chosen calendars, with the owner's busy rules and buffers. While reading
	 * the calendar that holds Bookalia's events, it also looks for events moved or deleted in
	 * Google, and handles them (see handle_changes()).
	 *
	 * @param DateTimeImmutable $from Start.
	 * @param DateTimeImmutable $to   End.
	 * @return BusyTime[]|WP_Error
	 */
	public function busy( DateTimeImmutable $from, DateTimeImmutable $to ) {
		if ( ! $this->connected() ) {
			return array();
		}
		$d        = $this->get();
		$settings = $this->settings();
		$target   = (string) $d['calendar_id'];
		$block    = (bool) $d['block'];
		$watch    = (bool) $d['push'] && GoogleRules::IGNORE !== $settings['google_changes'];
		$staff    = $this->staff();
		$busy_ids = $settings['busy_calendars'] ? $settings['busy_calendars'] : array( $target );
		$read     = $block && $staff ? $busy_ids : array();
		if ( $watch && ! in_array( $target, $read, true ) ) {
			$read[] = $target;
		}
		if ( ! $read ) {
			return array();
		}
		$this->own = array();
		$out       = array();
		$failed    = array();
		foreach ( $read as $calendar ) {
			$res = $this->read_calendar( $calendar, $from, $to, $block && $staff && in_array( $calendar, $busy_ids, true ), $watch && $calendar === $target, $staff, $settings );
			if ( is_wp_error( $res ) ) {
				$failed[] = $res;
				continue;
			}
			$out = array_merge( $out, $res );
		}
		if ( $failed ) {
			$this->fail( $failed[0]->get_error_message() );
			if ( count( $failed ) === count( $read ) ) {
				return $failed[0];
			}
		} else {
			$this->ok();
		}
		if ( $watch && ! in_array( $target, array_map( static fn( WP_Error $e ) => (string) $e->get_error_data( 'calendar' ), $failed ), true ) ) {
			$this->handle_changes( $this->own, $settings );
		}
		return $out;
	}

	/**
	 * Read one calendar's events.
	 *
	 * @param string            $calendar Calendar id.
	 * @param DateTimeImmutable $from     Start.
	 * @param DateTimeImmutable $to       End.
	 * @param bool              $block    Count its events as busy.
	 * @param bool              $watch    Keep Bookalia's own events for two-way changes.
	 * @param int               $staff    Staff id.
	 * @param array             $settings Advanced settings.
	 * @return BusyTime[]|WP_Error
	 */
	private function read_calendar( string $calendar, DateTimeImmutable $from, DateTimeImmutable $to, bool $block, bool $watch, int $staff, array $settings ) {
		$utc    = new DateTimeZone( 'UTC' );
		$prefix = self::prefix();
		$out    = array();
		$page   = '';
		for ( $i = 0; $i < 20; $i++ ) {
			$query = array(
				'timeMin'      => $from->setTimezone( $utc )->format( 'Y-m-d\TH:i:s\Z' ),
				'timeMax'      => $to->setTimezone( $utc )->format( 'Y-m-d\TH:i:s\Z' ),
				'singleEvents' => 'true',
				'maxResults'   => 250,
				'fields'       => 'timeZone,nextPageToken,items(id,status,transparency,start,end,updated)',
			);
			if ( $watch ) {
				$query['showDeleted'] = 'true';
			}
			if ( '' !== $page ) {
				$query['pageToken'] = $page;
			}
			$res = $this->api( 'GET', $this->cal_path( $calendar ), null, $query );
			if ( is_wp_error( $res ) ) {
				$res->add_data( array( 'calendar' => $calendar ) );
				return $res;
			}
			if ( 200 !== $res[0] ) {
				return new WP_Error( 'bookalia_google', __( 'We could not read busy times from Google.', 'bookalia' ) . ' ' . GoogleRules::explain( (int) $res[0] ), array( 'calendar' => $calendar ) );
			}
			$zone = self::zone( (string) ( $res[1]['timeZone'] ?? 'UTC' ) );
			foreach ( (array) ( $res[1]['items'] ?? array() ) as $item ) {
				$item = is_array( $item ) ? $item : array();
				if ( 0 === strpos( (string) ( $item['id'] ?? '' ), $prefix ) ) {
					if ( $watch ) {
						$this->own[] = $item;
					}
					continue;
				}
				$time = $block ? self::busy_time( $item, $staff, $zone, $settings ) : null;
				if ( $time ) {
					$out[] = $time;
				}
			}
			$page = (string) ( $res[1]['nextPageToken'] ?? '' );
			if ( '' === $page ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * One Google event as a busy time, or null when it does not block time.
	 *
	 * @param array        $item     Event.
	 * @param int          $staff    Staff id.
	 * @param DateTimeZone $zone     Calendar time zone, for all day events.
	 * @param array        $settings Advanced settings.
	 * @return BusyTime|null
	 */
	public static function busy_time( array $item, int $staff, DateTimeZone $zone, array $settings ): ?BusyTime {
		if ( ! GoogleRules::blocks( $item, $settings ) ) {
			return null;
		}
		try {
			$utc = new DateTimeZone( 'UTC' );
			if ( ! empty( $item['start']['dateTime'] ) && ! empty( $item['end']['dateTime'] ) ) {
				$start   = ( new DateTimeImmutable( (string) $item['start']['dateTime'] ) )->setTimezone( $utc );
				$end     = ( new DateTimeImmutable( (string) $item['end']['dateTime'] ) )->setTimezone( $utc );
				$all_day = false;
			} elseif ( ! empty( $item['start']['date'] ) && ! empty( $item['end']['date'] ) ) {
				$start   = ( new DateTimeImmutable( (string) $item['start']['date'] . ' 00:00', $zone ) )->setTimezone( $utc );
				$end     = ( new DateTimeImmutable( (string) $item['end']['date'] . ' 00:00', $zone ) )->setTimezone( $utc );
				$all_day = true;
			} else {
				return null;
			}
		} catch ( Exception $e ) {
			return null;
		}
		list( $a, $b ) = GoogleRules::pad( $start->getTimestamp(), $end->getTimestamp(), $settings, $all_day );
		if ( $b <= $a ) {
			return null;
		}
		return new BusyTime( $staff, ( new DateTimeImmutable( '@' . $a ) )->setTimezone( $utc ), ( new DateTimeImmutable( '@' . $b ) )->setTimezone( $utc ) );
	}

	/**
	 * Bookalia events moved or deleted in Google: change the booking, ask the owner, or leave it.
	 *
	 * @param array[] $own      Bookalia's events as Google has them.
	 * @param array   $settings Advanced settings.
	 * @return void
	 */
	public function handle_changes( array $own, array $settings ): void {
		$repo    = new BookingRepository();
		$prefix  = self::prefix();
		$all     = get_option( self::CHANGES );
		$all     = is_array( $all ) ? $all : array();
		$mine    = isset( $all[ $this->account() ] ) && is_array( $all[ $this->account() ] ) ? $all[ $this->account() ] : array();
		$changed = false;
		foreach ( $own as $event ) {
			$id = (int) substr( (string) ( $event['id'] ?? '' ), strlen( $prefix ) );
			if ( $id <= 0 ) {
				continue;
			}
			$booking = $repo->find( $id );
			if ( ! $booking ) {
				continue;
			}
			$status = (string) $booking['status'];
			$holds  = ! in_array( $status, Statuses::free(), true );
			// Only bookings Bookalia keeps in Google count. Others were taken off by Bookalia.
			if ( GoogleRules::PUSH !== GoogleRules::action( true, $holds, in_array( $status, Statuses::pending_keys(), true ), $settings ) ) {
				continue;
			}
			// Changed here and not in Google yet, or this list is from before it was: not a change made there.
			$sent    = Calendars::sent( $id );
			$updated = (int) strtotime( (string) ( $event['updated'] ?? '' ) );
			if ( $sent && ( empty( $sent['done'] ) || ( $updated && $updated < (int) $sent['at'] ) ) ) {
				continue;
			}
			$change = GoogleRules::change(
				array(
					'holds' => $holds,
					'start' => (string) $booking['start'],
				),
				$event,
				$settings
			);
			if ( GoogleRules::NONE === $change['action'] ) {
				if ( isset( $mine[ $id ] ) ) {
					unset( $mine[ $id ] );
					$changed = true;
				}
				continue;
			}
			if ( GoogleRules::UPDATE === $change['action'] ) {
				$this->apply_change( $booking, $change['kind'], (int) $change['start'] );
				unset( $mine[ $id ] );
				$changed = true;
			} elseif ( GoogleRules::ASK === $change['action'] ) {
				$old = $mine[ $id ] ?? null;
				if ( ! is_array( $old ) || $old['kind'] !== $change['kind'] || (int) $old['start'] !== (int) $change['start'] ) {
					$mine[ $id ] = array(
						'kind'  => $change['kind'],
						'start' => (int) $change['start'],
						'at'    => time(),
					);
					$changed     = true;
				}
			}
		}
		if ( $changed ) {
			$all[ $this->account() ] = $mine;
			update_option( self::CHANGES, array_filter( $all ), false );
		}
	}

	/**
	 * Change a booking to match Google: move it, or cancel it.
	 *
	 * @param array  $booking Booking.
	 * @param string $kind    moved or deleted.
	 * @param int    $start   New start timestamp, for moved.
	 * @return true|WP_Error
	 */
	private function apply_change( array $booking, string $kind, int $start ) {
		$service = new BookingService();
		$id      = (int) $booking['id'];
		if ( 'deleted' === $kind ) {
			set_transient( $this->gone_key( $id ), 1, HOUR_IN_SECONDS );
			$res = $service->set_status( array( $id ), 'cancelled' );
			$log = 'Cancelled because the event was deleted in Google Calendar';
		} else {
			$zone  = self::zone( (string) ( $booking['timezone'] ?? 'UTC' ) );
			$local = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( $zone );
			$res   = $service->move( $id, $local->format( 'Y-m-d' ), $local->format( 'H:i' ), true );
			$log   = 'Moved because the event was moved in Google Calendar';
		}
		if ( is_wp_error( $res ) ) {
			\Bookalia\Support\ErrorLog::add( 'calendar_sync', 'Google Calendar change not applied: ' . $res->get_error_message(), array( 'booking' => $id ) );
			return $res;
		}
		( new BookingRepository() )->log( $id, 'calendar_sync', array( 'note' => $log ) );
		\Bookalia\Options\DebugLog::write( 'calendar_sync', $log, array( 'booking' => $id ) );
		return true;
	}

	/**
	 * Changes made in Google that wait for an answer, for the screen.
	 *
	 * @return array[]
	 */
	public function changes(): array {
		$all  = get_option( self::CHANGES );
		$mine = is_array( $all ) && isset( $all[ $this->account() ] ) && is_array( $all[ $this->account() ] ) ? $all[ $this->account() ] : array();
		$repo = new BookingRepository();
		$out  = array();
		foreach ( $mine as $id => $row ) {
			$booking = $repo->find( (int) $id );
			if ( ! $booking || ! is_array( $row ) ) {
				continue;
			}
			$out[] = array(
				'booking_id' => (int) $id,
				'code'       => (string) $booking['code'],
				'customer'   => (string) $booking['customer'],
				'service'    => (string) $booking['service'],
				'kind'       => (string) $row['kind'],
				'was'        => (string) $booking['start'],
				'start'      => $row['start'] ? gmdate( DATE_ATOM, (int) $row['start'] ) : '',
				'timezone'   => (string) $booking['timezone'],
			);
		}
		return $out;
	}

	/**
	 * Answer a change made in Google: apply it to the booking, or keep the booking and put the
	 * event back as it was.
	 *
	 * @param int  $booking_id Booking id.
	 * @param bool $apply      Apply it.
	 * @return true|WP_Error
	 */
	public function resolve( int $booking_id, bool $apply ) {
		$all  = get_option( self::CHANGES );
		$all  = is_array( $all ) ? $all : array();
		$row  = $all[ $this->account() ][ $booking_id ] ?? null;
		$repo = new BookingRepository();
		$book = $repo->find( $booking_id );
		if ( ! is_array( $row ) || ! $book ) {
			return new WP_Error( 'bookalia_not_found', __( 'This change is not waiting any more.', 'bookalia' ), array( 'status' => 404 ) );
		}
		$res = $apply ? $this->apply_change( $book, (string) $row['kind'], (int) $row['start'] ) : $this->push( $book );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		unset( $all[ $this->account() ][ $booking_id ] );
		update_option( self::CHANGES, array_filter( $all ), false );
		return true;
	}

	/**
	 * Forget the changes that wait for this account.
	 *
	 * @return void
	 */
	private function forget_changes(): void {
		$all = get_option( self::CHANGES );
		if ( is_array( $all ) && isset( $all[ $this->account() ] ) ) {
			unset( $all[ $this->account() ] );
			update_option( self::CHANGES, $all, false );
		}
	}

	/**
	 * Key that says a booking's event was deleted in Google, so Bookalia does not add it again.
	 *
	 * @param int $booking_id Booking id.
	 * @return string
	 */
	private function gone_key( int $booking_id ): string {
		return 'bookalia_gcal_gone_' . md5( $this->account() . ':' . $booking_id );
	}

	/**
	 * A time zone, or UTC.
	 *
	 * @param string $name Name.
	 * @return DateTimeZone
	 */
	private static function zone( string $name ): DateTimeZone {
		try {
			return new DateTimeZone( '' !== $name ? $name : 'UTC' );
		} catch ( Exception $e ) {
			return new DateTimeZone( 'UTC' );
		}
	}

	/**
	 * The person whose free times the Google busy times block: the owner.
	 *
	 * @return int
	 */
	public static function staff_id(): int {
		$id = ( new \Bookalia\Staff\StaffRepository() )->owner_id();

		/**
		 * Filter the person that Google Calendar belongs to.
		 *
		 * @param int $id Staff id.
		 */
		return (int) apply_filters( 'bookalia_google_calendar_staff', $id );
	}

	/**
	 * Advanced settings and state for the screen. The secret and tokens never leave the server.
	 *
	 * @return array
	 */
	public function advanced_status(): array {
		$d = $this->get();
		return array_merge(
			$this->settings(),
			array(
				'calendar_id'   => (string) $d['calendar_id'],
				'calendar_name' => (string) $d['calendar_name'],
				'account_email' => (string) ( $d['account_email'] ?? '' ),
				'push'          => (bool) $d['push'],
				'block'         => (bool) $d['block'],
				'error'         => (string) $d['error'],
				'error_at'      => (int) $d['error_at'] ? gmdate( DATE_ATOM, (int) $d['error_at'] ) : '',
				'synced_at'     => (int) $d['synced_at'] ? gmdate( DATE_ATOM, (int) $d['synced_at'] ) : '',
				'changes'       => $this->changes(),
			)
		);
	}

	/**
	 * State for the screen. The secret and tokens never leave the server.
	 *
	 * @return array
	 */
	public function status(): array {
		$d = $this->get();
		return array_merge(
			$this->advanced_status(),
			array(
				'client_id'           => (string) $d['client_id'],
				'has_secret'          => '' !== (string) $d['client_secret'],
				'mode'                => (string) ( $d['mode'] ?? '' ),
				'relay'               => self::relay_enabled(),
				'redirect_uri'        => self::redirect_uri(),
				'default_title'       => GoogleRules::default_title(),
				'default_description' => GoogleRules::default_description(),
			)
		);
	}
}
