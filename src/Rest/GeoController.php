<?php
/**
 * REST routes for GeoNames: settings, test, place suggestions and time zone lookups.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Geo\GeoNames;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Settings and the time zone lookup need the settings capability. Place suggestions are open,
 * for the website booking form and the portal, rate limited per IP address, and always go
 * through this server so the GeoNames username stays private.
 */
final class GeoController extends Controller {

	public const MAX_SEARCHES = 60;
	public const WINDOW       = 10 * MINUTE_IN_SECONDS;

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/geonames',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_settings' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/geonames/test',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'test' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/geonames/timezone',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'timezone' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				'args'                => array(
					'address' => array(
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'lat'     => array( 'type' => 'number' ),
					'lng'     => array( 'type' => 'number' ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/geo/places',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'places' ),
				// Public on purpose: the address search in the booking form. Read only and rate limited.
				'permission_callback' => '__return_true',
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Settings for the admin screen.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_settings() {
		return self::item_response( GeoNames::settings() );
	}

	/**
	 * Save settings. Turning it on needs a username.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function save_settings( WP_REST_Request $request ) {
		$p    = (array) $request->get_json_params() + (array) $request->get_body_params();
		$next = array_merge( GeoNames::settings(), array_intersect_key( $p, array_flip( array( 'on', 'username', 'country' ) ) ) );
		if ( rest_sanitize_boolean( $next['on'] ) && '' === GeoNames::clean_username( self::str( $next['username'] ) ) ) {
			return self::invalid( array( 'username' => __( 'Add your GeoNames username', 'bookalia' ) ) );
		}
		if ( '' !== trim( self::str( $next['country'] ) ) && '' === GeoNames::clean_country( self::str( $next['country'] ) ) ) {
			return self::invalid( array( 'country' => __( 'Use a two letter country code, like AU, or leave it empty', 'bookalia' ) ) );
		}
		return self::item_response( GeoNames::save( $next ) );
	}

	/**
	 * Test a username, typed or saved.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function test( WP_REST_Request $request ) {
		$typed = self::str( $request->get_param( 'username' ) );
		$user  = '' !== trim( $typed ) ? $typed : GeoNames::settings()['username'];
		if ( '' === GeoNames::clean_username( $user ) ) {
			return self::invalid( array( 'username' => __( 'Add your GeoNames username', 'bookalia' ) ) );
		}
		$ok = GeoNames::test( $user );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		return self::item_response( array( 'ok' => true ) );
	}

	/**
	 * Suggest a time zone for an address or map position.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function timezone( WP_REST_Request $request ) {
		$lat = $request->get_param( 'lat' );
		$lng = $request->get_param( 'lng' );
		$has = is_numeric( $lat ) && is_numeric( $lng ) && abs( (float) $lat ) <= 90 && abs( (float) $lng ) <= 180;
		$r   = GeoNames::timezone( self::str( $request->get_param( 'address' ) ), $has ? (float) $lat : null, $has ? (float) $lng : null );
		return is_wp_error( $r ) ? $r : self::item_response( $r );
	}

	/**
	 * City and postcode suggestions. Off, too short, too many tries or an error give an empty list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function places( WP_REST_Request $request ) {
		if ( ! GeoNames::ready() ) {
			return self::item_response( array( 'items' => array() ) );
		}
		if ( ! self::throttle() ) {
			return new WP_Error( 'bookalia_rate_limited', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		return self::item_response( array( 'items' => GeoNames::places( self::str( $request->get_param( 'q' ) ) ) ) );
	}

	/**
	 * Count a search from this IP address and say whether it is still allowed.
	 *
	 * @return bool
	 */
	private static function throttle(): bool {
		$ip  = \Bookalia\Support\ClientIp::get();
		$key = 'bookalia_rl_' . \Bookalia\Core\SiteKey::name( 'rate-limit', 'geo|' . $ip );
		$n   = (int) get_transient( $key );

		/** This filter is documented in bookalia/src/Rest/PublicBookingController.php */
		$max = (int) apply_filters( 'bookalia_rate_limit', self::MAX_SEARCHES, 'geo' );
		if ( $max > 0 && $n >= $max ) {
			return false;
		}
		set_transient( $key, $n + 1, self::WINDOW );
		return true;
	}
}
