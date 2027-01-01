<?php
/**
 * REST routes for Settings › General › Business details.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Plugin;
use Bookalia\Core\Settings;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET and POST /bookalia/v1/settings/general.
 */
final class SettingsController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings/general',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_general' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_general' ),
					// The callback also asks for the right to share bookings (alert email) and for the owner's right (remove data).
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/setup/done',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'setup_done' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings/general/choices',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_choices' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
			)
		);
	}

	/**
	 * The time zones and currencies people can pick in Business details.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_choices() {
		return self::item_response(
			array(
				'timezones'  => timezone_identifiers_list(),
				'currencies' => array_values( Settings::currencies() ),
			)
		);
	}

	/**
	 * The first-run setup was finished or skipped, so it does not open by itself again.
	 *
	 * @return \WP_REST_Response
	 */
	public function setup_done() {
		update_option( 'bookalia_setup_done', 1, false );
		return self::item_response( array( 'done' => true ) );
	}



	/**
	 * The business details.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_general() {
		return self::item_response( Plugin::instance()->settings()->all( 'general' ) );
	}

	/**
	 * Save the business details. Keys left out keep their value.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_general( WP_REST_Request $request ) {
		$settings = Plugin::instance()->settings();
		$schema   = $settings->schema( 'general' );
		$input    = array_intersect_key( (array) $request->get_json_params() + (array) $request->get_body_params(), $schema );
		$values   = array_merge( $settings->all( 'general' ), $input );

		// Alerts with customer details and links that change bookings go to this address.
		if ( array_key_exists( 'email', $input ) && ( is_scalar( $input['email'] ) ? (string) $input['email'] : '' ) !== (string) $settings->get( 'general', 'email' ) && ! Capabilities::can_share_bookings() ) {
			return self::invalid( array( 'email' => __( 'You do not have permission to change the email that gets the alerts', 'bookalia' ) ) );
		}

		// This makes deleting the plugin delete every booking and customer too: owners only.
		if ( array_key_exists( 'remove_data', $input ) && ! current_user_can( Capabilities::MANAGE ) ) {
			$clean = $settings->sanitize( 'general', $values );
			if ( (bool) $clean['remove_data'] !== (bool) $settings->get( 'general', 'remove_data' ) ) {
				return self::invalid( array( 'remove_data' => __( 'You do not have permission to change this', 'bookalia' ) ) );
			}
		}

		$errors = self::validate_general( $values );
		if ( $errors ) {
			return self::invalid( $errors );
		}

		return self::item_response( $settings->update( 'general', $input ) );
	}

	/**
	 * Check the business details before saving.
	 *
	 * @param array $values Every general value, after merging the new ones.
	 * @return array<string, string> Field => message.
	 */
	public static function validate_general( array $values ): array {
		$check = new Validator();
		$email = is_scalar( $values['email'] ?? '' ) ? trim( (string) ( $values['email'] ?? '' ) ) : 'x';

		$check->required( $values['business_name'] ?? '', 'business_name', __( 'Add your business name', 'bookalia' ) )
			->check( '' !== $email && ! is_email( $email ), 'email', __( 'Check the email address', 'bookalia' ) )
			->phone( is_scalar( $values['phone'] ?? '' ) ? (string) ( $values['phone'] ?? '' ) : '', 'phone', __( 'Check the phone number', 'bookalia' ) )
			->check( ! in_array( $values['timezone'] ?? '', timezone_identifiers_list(), true ), 'timezone', __( 'Pick a time zone from the list', 'bookalia' ) )
			->check( ! in_array( $values['currency'] ?? '', Settings::currencies(), true ), 'currency', __( 'Pick a currency from the list', 'bookalia' ) )
			->check( ! in_array( $values['week_start'] ?? '', array( 'monday', 'sunday' ), true ), 'week_start', __( 'Pick Monday or Sunday', 'bookalia' ) );

		return $check->errors();
	}
}
