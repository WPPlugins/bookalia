<?php
/**
 * The business address and its opening hours.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Locations\BusinessPlace;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * The address, phone and email from Business details plus the opening hours.
 *
 * GET  bookalia/v1/business-location  the location, or a new one not saved yet.
 * POST bookalia/v1/business-location  save the opening hours (and copy the business details in).
 */
final class BusinessLocationController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/business-location',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
	}

	/**
	 * The business address with its hours, or a new one built from Business details.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_item() {
		$place = BusinessPlace::get();
		return self::item_response(
			$place ? $place : BusinessPlace::details() + array(
				'hours' => array(),
				'id'    => 0,
			)
		);
	}

	/**
	 * Save the opening hours. The name, address, phone, email and time zone always
	 * come from Business details, so they stay the same everywhere.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$saved  = BusinessPlace::get();
		$hours  = null !== $request->get_param( 'hours' ) ? BusinessPlace::clean_hours( $request->get_param( 'hours' ) ) : (array) ( $saved['hours'] ?? array() );
		$errors = BusinessPlace::errors( BusinessPlace::details() + array( 'hours' => $hours ) );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		if ( ! BusinessPlace::save_hours( $hours ) ) {
			return new \WP_Error( 'bookalia_save_failed', __( 'Could not save. Please try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return self::item_response( (array) BusinessPlace::get() );
	}
}
