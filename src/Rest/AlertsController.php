<?php
/**
 * REST routes for the bell in the top bar and the sidebar badge.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingService;
use Bookalia\Core\Capabilities;
use Bookalia\Notifications\Alerts;
use Bookalia\Options\AlertPrefs;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * What happened to bookings lately, which of it this person has not seen, and how many
 * bookings wait to be confirmed. Things a person did themselves never count as new.
 *
 * With ?since= the answer also has the live pop-up alerts after that id (see
 * Bookalia\Notifications\Alerts). A user who only sees their own bookings only gets
 * their own items; this is checked here, on the server.
 */
final class AlertsController extends Controller {

	/**
	 * User meta: the last time this person opened the bell (UTC, Y-m-d H:i:s).
	 */
	public const SEEN_META = 'bookalia_alerts_seen';

	/**
	 * Items in the bell.
	 */
	private const LIMIT = 15;

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/alerts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
					'args'                => array(
						'since' => array(
							'type'    => 'integer',
							'minimum' => 0,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/alerts/shown',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'shown' ),
					// Saves only the signed-in person's own user meta (last alert shown).
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
					'args'                => array(
						'id' => array(
							'type'     => 'integer',
							'required' => true,
							'minimum'  => 0,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/alerts/sound',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'sound' ),
					// Saves only the signed-in person's own user meta (sound on or off).
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
					'args'                => array(
						'muted' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/alerts/(?P<id>\\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/alerts/seen',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'seen' ),
					// Saves only the signed-in person's own user meta (bell read time).
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
	}

	/**
	 * The bell's items, the unread count and the bookings to confirm. With since, also the
	 * new pop-up alerts.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( $request = null ) {
		$me    = get_current_user_id();
		$seen  = (string) get_user_meta( $me, \Bookalia\Core\Multisite::user_key( self::SEEN_META ), true );
		$items = DashboardController::activity( AvailabilityLoader::timezone( '' ), BookingService::currency(), self::LIMIT, 30 );
		// Gift cards, memberships and packages (from add-ons) are not in the booking history.
		$more = Alerts::bell_items( 30, self::LIMIT );
		if ( $more ) {
			$items = array_merge( $items, $more );
			usort(
				$items,
				static function ( array $a, array $b ): int {
					return strcmp( (string) $b['at'], (string) $a['at'] );
				}
			);
			$items = array_slice( $items, 0, self::LIMIT );
		}
		$unread = 0;
		foreach ( $items as $i => $item ) {
			$new                   = $item['user'] !== $me && ( '' === $seen || $item['at'] > $seen );
			$items[ $i ]['unread'] = $new;
			unset( $items[ $i ]['user'] );
			if ( $new ) {
				++$unread;
			}
		}
		$out = array(
			'pending' => ( new BookingRepository() )->seen()->count_pending(),
			'unread'  => $unread,
			'items'   => $items,
			/**
			 * Unread customer chats for the Inbox badge. Add-ons can add them.
			 *
			 * @param int $count Unread chats.
			 */
			'inbox'   => (int) apply_filters( 'bookalia_admin_inbox_unread', 0 ),
			/**
			 * More menu badges: screen or group key => count. Add-ons can add some.
			 *
			 * @param array $badges Badges.
			 */
			'more'    => (object) array_map( 'intval', (array) apply_filters( 'bookalia_admin_menu_badges', array() ) ),
			'notes'   => self::notes(),
		);
		if ( $request instanceof WP_REST_Request && null !== $request->get_param( 'since' ) ) {
			$live        = Alerts::live( (int) $request->get_param( 'since' ) );
			$out['live'] = $live['items'];
			$out['last'] = $live['last'];
			$out['pop']  = self::prefs();
		}
		return self::item_response( $out );
	}

	/**
	 * Pop-up alert settings for this person.
	 *
	 * @return array{on: bool, sound: bool, muted: bool}
	 */
	private static function prefs(): array {
		return array(
			'on'    => (bool) AlertPrefs::get( 'popups' ),
			'sound' => (bool) AlertPrefs::get( 'sound' ),
			'muted' => (bool) get_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( Alerts::MUTE_META ), true ),
		);
	}

	/**
	 * Remember the pop-up alerts this person was shown, so a refresh does not show them again.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function shown( WP_REST_Request $request ) {
		return self::item_response( array( 'last' => Alerts::mark_shown( (int) $request['id'] ) ) );
	}

	/**
	 * Turn the alert sound off or on for this person.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function sound( WP_REST_Request $request ) {
		$muted = rest_sanitize_boolean( $request['muted'] );
		if ( $muted ) {
			update_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( Alerts::MUTE_META ), 1 );
		} else {
			delete_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( Alerts::MUTE_META ) );
		}
		return self::item_response( self::prefs() );
	}

	/**
	 * Everything about one alert, for its details drawer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$detail = Alerts::detail( (int) $request['id'] );
		return $detail ? self::item_response( $detail ) : self::not_found();
	}

	/**
	 * Short notes at the top of the bell, like low stock from an add-on. Each note has id,
	 * title, text, href (an admin app link like #/products) and tone (info or warn).
	 *
	 * @return array
	 */
	private static function notes(): array {
		/**
		 * Notes at the top of the admin bell.
		 *
		 * @param array $notes Notes: id, title, text, href, tone.
		 */
		$notes = (array) apply_filters( 'bookalia_admin_alert_notes', array() );
		$out   = array();
		foreach ( array_slice( $notes, 0, 10 ) as $n ) {
			if ( ! is_array( $n ) || '' === (string) ( $n['title'] ?? '' ) ) {
				continue;
			}
			$href  = (string) ( $n['href'] ?? '' );
			$out[] = array(
				'id'    => sanitize_key( (string) ( $n['id'] ?? '' ) ),
				'title' => sanitize_text_field( (string) $n['title'] ),
				'text'  => sanitize_text_field( (string) ( $n['text'] ?? '' ) ),
				'href'  => 1 === preg_match( '/^#\/[a-z0-9_\/-]*$/', $href ) ? $href : '',
				'tone'  => 'warn' === ( $n['tone'] ?? '' ) ? 'warn' : 'info',
			);
		}
		return $out;
	}

	/**
	 * Mark everything as seen.
	 *
	 * @return \WP_REST_Response
	 */
	public function seen() {
		update_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( self::SEEN_META ), gmdate( 'Y-m-d H:i:s' ) );
		return $this->list_items();
	}
}
