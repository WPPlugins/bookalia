<?php
/**
 * REST routes for a customer to turn app notifications (reminders) on or off on their device.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Customers\CustomerAuth;
use Bookalia\Front\Pages\BookingLink;
use Bookalia\Push\CustomerApp;
use Bookalia\Push\Keys;
use Bookalia\Push\Subscriptions;
use Bookalia\Push\WebPush;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * After booking, the private booking link (id and token) proves who the customer is. In the
 * account page, the signed in customer. Turning reminders on (POST subscribe) is the opt-in.
 */
final class CustomerPushController extends Controller {

	/**
	 * Most tries from one address in an hour.
	 */
	private const MAX_TRIES = 60;

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/public/push/subscribe',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'by_link' ),
					// Public on purpose: by_link() checks the booking's secret token from the email with hash_equals.
					'permission_callback' => '__return_true',
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/portal/push/subscribe',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'by_account' ),
					// A signed in customer turns on reminders for their own account.
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( 'read' ) ? true : PortalController::signed_out(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/notifications/app-push',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'setting' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'save_setting' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && Capabilities::can_share_bookings(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/public/push/unsubscribe',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'unsubscribe' ),
					// Public on purpose: removes only the device whose secret push address is sent; the browser alone knows it.
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Turn on reminders from the booking confirmation (private link).
	 *
	 * @param WP_REST_Request $request id, token, endpoint, keys.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function by_link( WP_REST_Request $request ) {
		if ( ! PublicBookingController::throttle( 'push', self::MAX_TRIES ) ) {
			return self::slow_down();
		}
		$id = (int) $request->get_param( 'id' );
		if ( ! $id || ! ( new BookingLink() )->verify( $id, self::str( $request->get_param( 'token' ) ) ) ) {
			return new WP_Error( 'bookalia_link', __( 'This link does not work any more.', 'bookalia' ), array( 'status' => 403 ) );
		}
		$booking = ( new BookingRepository() )->find( $id );
		// The link proves this one booking, not the customer it was matched to: the device hears
		// about this booking only. Signing in turns it on for every booking.
		return self::save( $request, $booking ? (int) $booking['customer_id'] : 0, $id );
	}

	/**
	 * Turn on reminders in the account page.
	 *
	 * @param WP_REST_Request $request endpoint, keys.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function by_account( WP_REST_Request $request ) {
		$user = wp_get_current_user();
		return self::save( $request, $user && $user->ID ? ( new CustomerAuth() )->customer_for( $user ) : 0 );
	}

	/**
	 * Save the device for the customer.
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param int             $customer Customer id.
	 * @param int             $booking  Booking id for a device turned on from a booking link, 0 when signed in.
	 * @return \WP_REST_Response|WP_Error
	 */
	private static function save( WP_REST_Request $request, int $customer, int $booking = 0 ) {
		if ( ! CustomerApp::on() ) {
			return new WP_Error( 'bookalia_push_off', __( 'App reminders are off for this business.', 'bookalia' ), array( 'status' => 403 ) );
		}
		if ( $customer <= 0 ) {
			return new WP_Error( 'bookalia_push_customer', __( 'We could not find your details. Please sign in and try again.', 'bookalia' ), array( 'status' => 404 ) );
		}
		$endpoint = esc_url_raw( self::str( $request->get_param( 'endpoint' ) ), array( 'https' ) );
		$keys     = (array) $request->get_param( 'keys' );
		$p256dh   = preg_replace( '/[^A-Za-z0-9_-]/', '', self::str( $keys['p256dh'] ?? '' ) );
		$auth     = preg_replace( '/[^A-Za-z0-9_-]/', '', self::str( $keys['auth'] ?? '' ) );
		if ( ! Subscriptions::endpoint_ok( $endpoint ) || 65 !== strlen( WebPush::b64url_decode( $p256dh ) ) || 16 !== strlen( WebPush::b64url_decode( $auth ) ) ) {
			return new WP_Error( 'bookalia_push_bad', __( 'This browser gave an address we cannot use. Try another browser.', 'bookalia' ), array( 'status' => 400 ) );
		}
		if ( '' === Keys::public_key() ) {
			return new WP_Error( 'bookalia_push_keys', __( 'Reminders cannot be turned on right now. Please try again later.', 'bookalia' ), array( 'status' => 500 ) );
		}
		$device = sanitize_text_field( self::str( $request->get_param( 'device' ) ) );
		$id     = Subscriptions::save( 0, '' !== $device ? $device : __( 'Phone', 'bookalia' ), $endpoint, $p256dh, $auth, array( 'customer' ), $customer, $booking );
		if ( ! $id ) {
			return new WP_Error( 'bookalia_push_save', __( 'We could not save this. Please try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * The owner's switch: send reminders by app notification.
	 *
	 * @return \WP_REST_Response
	 */
	public function setting() {
		return rest_ensure_response( array( 'on' => CustomerApp::on() ) );
	}

	/**
	 * Save the owner's switch.
	 *
	 * @param WP_REST_Request $request on.
	 * @return \WP_REST_Response
	 */
	public function save_setting( WP_REST_Request $request ) {
		update_option( CustomerApp::OPTION, rest_sanitize_boolean( $request->get_param( 'on' ) ) ? '1' : '0', false );
		return $this->setting();
	}

	/**
	 * Turn reminders off on this device. The push address is the proof: only the device knows it.
	 *
	 * @param WP_REST_Request $request endpoint.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function unsubscribe( WP_REST_Request $request ) {
		if ( ! PublicBookingController::throttle( 'push', self::MAX_TRIES ) ) {
			return self::slow_down();
		}
		Subscriptions::delete_customer_endpoint( self::str( $request->get_param( 'endpoint' ) ) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Too many tries from one address.
	 *
	 * @return WP_Error
	 */
	private static function slow_down(): WP_Error {
		return new WP_Error( 'bookalia_rate_limited', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
	}
}
