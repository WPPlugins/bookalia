<?php
/**
 * REST routes for check in by QR: look up, check in, undo and today's list.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\CheckIn;
use Bookalia\Core\Capabilities;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Looking up needs "view bookings", checking in and undo need "change bookings", and only
 * for bookings the current user sees.
 */
final class CheckInController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$scan = array(
			'scan' => array(
				'type'     => 'string',
				'required' => true,
			),
		);
		$id   = array(
			'id'  => array(
				'type'     => 'integer',
				'required' => true,
				'minimum'  => 1,
			),
			'via' => array(
				'type'    => 'string',
				'default' => 'code',
				'enum'    => array( 'qr', 'code' ),
			),
		);
		register_rest_route(
			self::NAMESPACE,
			'/checkin/look',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'look' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				'args'                => $scan,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/checkin',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'today' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'mark' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
					'args'                => $id,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/checkin/undo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'undo' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				'args'                => array( 'id' => $id['id'] ),
			)
		);
	}

	/**
	 * The check in service for the current person.
	 *
	 * @return CheckIn
	 */
	private static function service(): CheckIn {
		return new CheckIn( ( new BookingRepository() )->seen() );
	}

	/**
	 * Find the booking for a scan or typed code.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function look( WP_REST_Request $request ) {
		$scan = sanitize_text_field( self::str( $request['scan'] ) );
		/**
		 * Let add-ons answer a scan that is not a booking, like a class place. Return an array
		 * with a `kind` key to answer it, a WP_Error to refuse it, or null to leave it.
		 *
		 * @param array|\WP_Error|null $other Answer.
		 * @param string               $scan  What was scanned or typed.
		 */
		$other = apply_filters( 'bookalia_checkin_look', null, $scan );
		if ( is_wp_error( $other ) ) {
			return $other;
		}
		if ( is_array( $other ) && ! empty( $other['kind'] ) ) {
			$response = self::item_response( $other );
			$response->header( 'Cache-Control', 'no-store' );
			return $response;
		}
		return self::answer( self::service()->look( $scan ) );
	}

	/**
	 * Check a booking in.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function mark( WP_REST_Request $request ) {
		return self::answer( self::service()->mark( (int) $request['id'], self::str( $request['via'] ) ) );
	}

	/**
	 * Undo a check in.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo( WP_REST_Request $request ) {
		return self::answer( self::service()->undo( (int) $request['id'] ) );
	}

	/**
	 * Today's check ins, newest first.
	 *
	 * @return \WP_REST_Response
	 */
	public function today() {
		$items = CheckIn::today();
		/**
		 * Add-ons add their own check ins of today (each with a `kind` key and the same fields).
		 *
		 * @param array $items       Check ins, newest first.
		 */
		$items = (array) apply_filters( 'bookalia_checkin_today', $items );
		usort( $items, static fn( $a, $b ) => strcmp( (string) ( $b['at'] ?? '' ), (string) ( $a['at'] ?? '' ) ) );
		$response = self::item_response( array( 'items' => $items ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * The response for a state, with the booking shaped for the admin app.
	 *
	 * @param array|\WP_Error $state State from CheckIn.
	 * @return \WP_REST_Response|\WP_Error
	 */
	private static function answer( $state ) {
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$state['booking'] = BookingsController::shape( $state['booking'] );
		unset( $state['booking']['history'] );
		$response = self::item_response( $state );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
