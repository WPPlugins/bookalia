<?php
/**
 * REST routes for push notifications on this person's devices.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Push\Events;
use Bookalia\Push\Keys;
use Bookalia\Push\Push;
use Bookalia\Push\Subscriptions;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Each person only sees and changes their own devices. Turning notifications on for a device
 * (POST /push/subscribe) is the opt-in: nothing is sent before it.
 */
final class PushController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$routes = array(
			'/push'                     => array( WP_REST_Server::READABLE, 'state' ),
			'/push/subscribe'           => array( WP_REST_Server::CREATABLE, 'subscribe' ),
			'/push/unsubscribe'         => array( WP_REST_Server::CREATABLE, 'unsubscribe' ),
			'/push/quiet'               => array( WP_REST_Server::CREATABLE, 'quiet' ),
			'/push/test'                => array( WP_REST_Server::CREATABLE, 'test' ),
			'/push/devices/(?P<id>\d+)' => array( WP_REST_Server::EDITABLE, 'update_device' ),
		);
		foreach ( $routes as $path => $route ) {
			register_rest_route(
				self::NAMESPACE,
				$path,
				array(
					array(
						'methods'             => $route[0],
						'callback'            => array( $this, $route[1] ),
						// The signed in person's own devices: everyone who may use notifications.
						'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ) || Push::can_use( get_current_user_id() ),
					),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/push/devices/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_device' ),
					// The signed in person's own devices: everyone who may use notifications.
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ) || Push::can_use( get_current_user_id() ),
				),
			)
		);
	}

	/**
	 * A device for the screen.
	 *
	 * @param array $sub Subscription.
	 * @return array
	 */
	private static function device( array $sub ): array {
		return array(
			'id'        => $sub['id'],
			'device'    => $sub['device'],
			'hash'      => hash( 'sha256', $sub['endpoint'] ),
			'events'    => Events::clean( $sub['events'] ),
			'created'   => $sub['created'],
			'last_used' => $sub['last_used'],
		);
	}

	/**
	 * The person's own device, or an error.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	private static function own( WP_REST_Request $request ) {
		$sub = Subscriptions::find( (int) $request['id'] );
		if ( ! $sub || get_current_user_id() !== $sub['user_id'] ) {
			return new WP_Error( 'bookalia_not_found', __( 'This device is not on your list any more.', 'bookalia' ), array( 'status' => 404 ) );
		}
		return $sub;
	}

	/**
	 * Everything the settings screen needs.
	 *
	 * @return \WP_REST_Response
	 */
	public function state() {
		$me     = get_current_user_id();
		$owner  = user_can( $me, \Bookalia\Core\Capabilities::MANAGE );
		$events = array();
		foreach ( Events::all() as $key => $e ) {
			if ( $owner || ! $e['owner'] ) {
				$events[] = array(
					'key'     => $key,
					'label'   => $e['label'],
					'group'   => $e['group'],
					'default' => $e['default'],
				);
			}
		}
		return rest_ensure_response(
			array(
				'key'     => Keys::public_key(),
				'devices' => array_map( array( self::class, 'device' ), Subscriptions::for_user( $me ) ),
				'events'  => $events,
				'quiet'   => Push::quiet_hours( $me ),
				'owner'   => $owner,
			)
		);
	}

	/**
	 * Turn on notifications for this device.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function subscribe( WP_REST_Request $request ) {
		$endpoint = esc_url_raw( self::str( $request->get_param( 'endpoint' ) ), array( 'https' ) );
		$keys     = (array) $request->get_param( 'keys' );
		$p256dh   = preg_replace( '/[^A-Za-z0-9_-]/', '', self::str( $keys['p256dh'] ?? '' ) );
		$auth     = preg_replace( '/[^A-Za-z0-9_-]/', '', self::str( $keys['auth'] ?? '' ) );
		if ( ! Subscriptions::endpoint_ok( $endpoint ) || 65 !== strlen( \Bookalia\Push\WebPush::b64url_decode( $p256dh ) ) || 16 !== strlen( \Bookalia\Push\WebPush::b64url_decode( $auth ) ) ) {
			return $this->error( 'bookalia_push_bad', __( 'This browser gave an address we cannot use. Try another browser.', 'bookalia' ), 400 );
		}
		if ( '' === Keys::public_key() ) {
			return $this->error( 'bookalia_push_keys', __( 'This server cannot make notification keys. Ask your host to turn on OpenSSL for PHP.', 'bookalia' ), 500 );
		}
		$device = sanitize_text_field( self::str( $request->get_param( 'device' ) ) );
		$events = $request->has_param( 'events' ) ? Events::clean( $request->get_param( 'events' ) ) : Events::defaults();
		$id     = Subscriptions::save( get_current_user_id(), '' !== $device ? $device : __( 'This device', 'bookalia' ), $endpoint, $p256dh, $auth, $events );
		if ( ! $id ) {
			return $this->error( 'bookalia_push_save', __( 'We could not save this device. Please try again.', 'bookalia' ), 500 );
		}
		return rest_ensure_response( self::device( (array) Subscriptions::find( $id ) ) );
	}

	/**
	 * Turn off notifications for this device.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function unsubscribe( WP_REST_Request $request ) {
		Subscriptions::delete_endpoint( get_current_user_id(), self::str( $request->get_param( 'endpoint' ) ) );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Change which events a device gets.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_device( WP_REST_Request $request ) {
		$sub = self::own( $request );
		if ( is_wp_error( $sub ) ) {
			return $sub;
		}
		Subscriptions::set_events( $sub['id'], Events::clean( $request->get_param( 'events' ) ) );
		return rest_ensure_response( self::device( (array) Subscriptions::find( $sub['id'] ) ) );
	}

	/**
	 * Remove a device.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_device( WP_REST_Request $request ) {
		$sub = self::own( $request );
		if ( is_wp_error( $sub ) ) {
			return $sub;
		}
		Subscriptions::delete( $sub['id'] );
		return rest_ensure_response( array( 'ok' => true ) );
	}

	/**
	 * Save quiet hours.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function quiet( WP_REST_Request $request ) {
		$me = get_current_user_id();
		update_user_meta(
			$me,
			Push::QUIET_META,
			array(
				'on'   => (bool) $request->get_param( 'on' ),
				'from' => sanitize_text_field( self::str( $request->get_param( 'from' ) ) ),
				'to'   => sanitize_text_field( self::str( $request->get_param( 'to' ) ) ),
			)
		);
		return rest_ensure_response( Push::quiet_hours( $me ) );
	}

	/**
	 * Send a test message now to one of the person's devices, or all of them.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function test( WP_REST_Request $request ) {
		$only = (int) $request->get_param( 'id' );
		$sent = 0;
		$gone = 0;
		foreach ( Subscriptions::for_user( get_current_user_id() ) as $sub ) {
			if ( $only && $sub['id'] !== $only ) {
				continue;
			}
			$message = Push::message( 'test', array() );
			if ( $message && Push::push( $sub, $message, null, 'high' ) ) {
				++$sent;
			} elseif ( ! Subscriptions::find( $sub['id'] ) ) {
				++$gone;
			}
		}
		if ( ! $sent ) {
			return $this->error(
				'bookalia_push_test',
				$gone ? __( 'This device turned notifications off. Turn them on again.', 'bookalia' ) : __( 'The test did not go through. Check your internet and try again.', 'bookalia' ),
				400
			);
		}
		return rest_ensure_response( array( 'sent' => $sent ) );
	}

	/**
	 * An error response.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private function error( string $code, string $message, int $status ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => $status ) );
	}
}
