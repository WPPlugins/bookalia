<?php
/**
 * REST routes for the booking form settings.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Front\FormSettings;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Settings, Booking form.
 */
final class FormSettingsController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings/form',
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
	 * The settings.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_item() {
		return self::item_response( FormSettings::for_admin() );
	}

	/**
	 * Save the settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$errors = FormSettings::save( (array) $request->get_json_params() + (array) $request->get_body_params() );
		return $errors ? self::invalid( $errors ) : self::item_response( FormSettings::for_admin() );
	}
}
