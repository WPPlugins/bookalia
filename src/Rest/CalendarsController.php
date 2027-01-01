<?php
/**
 * Settings, Apps, Calendar sync.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Calendars\Calendars;
use Bookalia\Calendars\FeedCalendar;
use Bookalia\Calendars\GoogleCalendar;
use Bookalia\Notifications\Templates;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /calendars lists every calendar provider. The /calendars/google routes save the owner's
 * OAuth client and advanced settings, start the Google sign in, list calendars, sync now,
 * answer changes made in Google (POST /calendars/google/changes/{id} with apply) and disconnect
 * (remove_events also deletes the events Bookalia made).
 */
final class CalendarsController extends Controller {

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/calendars',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'index' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/google/connect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'connect' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/google/calendars',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'calendars' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/google/sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'sync' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/google/disconnect',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'disconnect' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/feeds/sync',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'feeds_sync' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/google/changes/(?P<id>\\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'resolve' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
				'args'                => array(
					'id'    => array(
						'type'     => 'integer',
						'required' => true,
					),
					'apply' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/feeds',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'feeds' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'feeds_add' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/feeds/(?P<feed>f[a-z0-9]+)',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'feeds_delete' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/calendars/google',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'google' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && self::can_change(),
				),
			)
		);
	}

	/**
	 * Connecting a calendar sends every booking to it, and its answers block times, move and
	 * cancel bookings. So a change needs the right to edit settings, edit bookings and see customers,
	 * and is not for someone who only sees their own bookings.
	 *
	 * @return bool
	 */
	public static function can_change(): bool {
		return current_user_can( Capabilities::cap( 'settings', 'edit' ) )
			&& Capabilities::can_share_bookings();
	}

	/**
	 * Every provider.
	 *
	 * @return WP_REST_Response
	 */
	public function index(): WP_REST_Response {
		return self::item_response( array( 'items' => array_map( array( self::class, 'visible' ), Calendars::statuses() ) ) );
	}

	/**
	 * A provider without the bookings that wait for an answer, for someone who may not see them.
	 *
	 * @param array $status Provider state.
	 * @return array
	 */
	private static function visible( array $status ): array {
		if ( isset( $status['changes'] ) && ( ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) || ! \Bookalia\Core\Visible::everything() ) ) {
			$status['changes'] = array();
		}
		return $status;
	}

	/**
	 * Google state.
	 *
	 * @return WP_REST_Response
	 */
	public function google(): WP_REST_Response {
		foreach ( Calendars::statuses() as $status ) {
			if ( 'google' === $status['id'] ) {
				$status                 = self::visible( $status );
				$status['placeholders'] = self::placeholders();
				return self::item_response( $status );
			}
		}
		return self::item_response( array() );
	}

	/**
	 * Save the client id, secret, calendar and switches.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function save( WP_REST_Request $request ) {
		$errors = GoogleCalendar::save( (array) $request->get_json_params() + (array) $request->get_body_params() );
		return $errors ? self::invalid( $errors ) : $this->google();
	}

	/**
	 * The Google sign in address. mode=relay starts the easy way through Bookalia's relay.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function connect( WP_REST_Request $request ) {
		$url = 'relay' === $request->get_param( 'mode' ) ? ( new GoogleCalendar() )->start_relay() : GoogleCalendar::auth_url();
		return is_wp_error( $url ) ? $url : self::item_response( array( 'url' => $url ) );
	}

	/**
	 * Calendars to pick from.
	 *
	 * @return WP_REST_Response|\WP_Error
	 */
	public function calendars() {
		$list = ( new GoogleCalendar() )->calendars();
		return is_wp_error( $list ) ? $list : self::item_response( array( 'items' => $list ) );
	}

	/**
	 * Read busy times now.
	 *
	 * @return WP_REST_Response
	 */
	public function sync(): WP_REST_Response {
		Calendars::refresh();
		return $this->google();
	}

	/**
	 * Disconnect. remove_events also deletes the events Bookalia made.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function disconnect( WP_REST_Request $request ): WP_REST_Response {
		$removed  = ( new GoogleCalendar() )->disconnect( rest_sanitize_boolean( $request->get_param( 'remove_events' ) ) );
		$response = $this->google();
		$data     = $response->get_data();
		if ( is_array( $data ) ) {
			$data['removed'] = $removed;
			$response->set_data( $data );
		}
		return $response;
	}

	/**
	 * Answer a change made in Google: apply it to the booking, or keep the booking.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function resolve( WP_REST_Request $request ) {
		$res = ( new GoogleCalendar() )->resolve( (int) $request['id'], rest_sanitize_boolean( $request->get_param( 'apply' ) ) );
		return is_wp_error( $res ) ? $res : $this->google();
	}

	/**
	 * The owner's other calendar links.
	 *
	 * @return WP_REST_Response
	 */
	public function feeds(): WP_REST_Response {
		return self::item_response( ( new FeedCalendar() )->status() );
	}

	/**
	 * Add a calendar link (url, name). It is read once to check it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function feeds_add( WP_REST_Request $request ) {
		$res = ( new FeedCalendar() )->add( self::str( $request->get_param( 'url' ) ), self::str( $request->get_param( 'name' ) ) );
		if ( is_wp_error( $res ) ) {
			return 'bookalia_invalid' === $res->get_error_code() ? self::invalid( (array) $res->get_error_data() ) : $res;
		}
		return $this->feeds();
	}

	/**
	 * Remove a calendar link.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function feeds_delete( WP_REST_Request $request ) {
		return ( new FeedCalendar() )->delete( self::str( $request['feed'] ) ) ? $this->feeds() : self::not_found();
	}

	/**
	 * Read every calendar link now.
	 *
	 * @return WP_REST_Response
	 */
	public function feeds_sync(): WP_REST_Response {
		FeedCalendar::force_next();
		Calendars::refresh();
		return $this->feeds();
	}

	/**
	 * Placeholders for the event title and text: group => keys. Links only for people signed in
	 * to the website are left out.
	 *
	 * @return array<string, string[]>
	 */
	public static function placeholders(): array {
		$skip = array( 'set_password_link', 'account_link', 'book_again_link', 'review_link', 'accent_color', 'add_to_calendar_link' );
		$out  = array();
		foreach ( Templates::placeholders() as $group => $keys ) {
			$keys = array_values( array_diff( (array) $keys, $skip ) );
			if ( $keys ) {
				$out[ (string) $group ] = $keys;
			}
		}
		return $out;
	}
}
