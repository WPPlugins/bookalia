<?php
/**
 * REST routes for the business words and the industry presets.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\I18n\Terms;
use Bookalia\Setup\Presets;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Settings, General, Words and the business type picker in the setup and in Settings.
 */
final class IndustryController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings/terms',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_terms' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_terms' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/presets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_presets' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/presets/apply',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'apply' ),
				// Also changes how long ahead the existing services must be booked, so it needs the right to edit services too.
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && current_user_can( Capabilities::cap( 'services', 'edit' ) ),
				'args'                => array(
					'id'    => array(
						'type'              => 'string',
						'required'          => true,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_key',
					),
					'words' => array(
						'type'    => 'boolean',
						'default' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/presets/undo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'undo' ),
				// Also changes how long ahead the existing services must be booked, so it needs the right to edit services too.
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && current_user_can( Capabilities::cap( 'services', 'edit' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/presets/samples',
			array(
				'methods'             => WP_REST_Server::DELETABLE,
				'callback'            => array( $this, 'remove_samples' ),
				// Removing a sample category moves its subcategories to the top, so it needs the right to edit services too.
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && current_user_can( Capabilities::cap( 'services', 'edit' ) ) && current_user_can( Capabilities::cap( 'services', 'delete' ) ),
			)
		);
	}

	/**
	 * The words: defaults, the owner's own, and the ones in use.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_terms() {
		return self::item_response( self::terms_view() );
	}

	/**
	 * Save the owner's words. An empty word goes back to the default.
	 *
	 * @param WP_REST_Request $request Request with words: key => singular, plural.
	 * @return \WP_REST_Response
	 */
	public function update_terms( WP_REST_Request $request ) {
		$words = $request->get_param( 'words' );
		Terms::save( is_array( $words ) ? $words : array() );
		return self::item_response( self::terms_view() );
	}

	/**
	 * The presets for the picker, the groups and what is picked now.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_presets() {
		$groups = array();
		foreach ( Presets::groups() as $id => $name ) {
			$groups[] = array(
				'id'   => $id,
				'name' => $name,
			);
		}
		return self::item_response(
			array(
				'groups'  => $groups,
				'items'   => array_values( array_map( array( Presets::class, 'summary' ), Presets::all() ) ),
				'current' => Presets::current(),
				'samples' => Presets::samples(),
				'undo'    => Presets::can_undo(),
			)
		);
	}

	/**
	 * Pick a business type. Only settings change; demo data has its own button.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apply( WP_REST_Request $request ) {
		$added = Presets::apply( self::str( $request['id'] ), array( 'words' => rest_sanitize_boolean( $request['words'] ) ) );
		if ( null === $added ) {
			return self::invalid( array( 'id' => __( 'Pick a business type from the list', 'bookalia' ) ) );
		}
		return self::item_response(
			array(
				'added'   => $added,
				'current' => Presets::current(),
				'samples' => Presets::samples(),
				'undo'    => Presets::can_undo(),
				'terms'   => Terms::for_js(),
			)
		);
	}

	/**
	 * Put back the settings from before the last business type was picked.
	 *
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo() {
		if ( ! Presets::undo() ) {
			return new \WP_Error( 'bookalia_nothing_to_undo', __( 'There is nothing to undo.', 'bookalia' ), array( 'status' => 409 ) );
		}
		return self::item_response(
			array(
				'current' => Presets::current(),
				'samples' => Presets::samples(),
				'undo'    => false,
				'terms'   => Terms::for_js(),
			)
		);
	}

	/**
	 * Remove the suggested questions (and sample services from older versions).
	 *
	 * @return \WP_REST_Response
	 */
	public function remove_samples() {
		return self::item_response(
			array(
				'removed' => Presets::remove_samples(),
				'samples' => Presets::samples(),
			)
		);
	}

	/**
	 * What the Words screen needs.
	 *
	 * @return array
	 */
	private static function terms_view(): array {
		$defaults = array();
		$base     = Terms::base();
		foreach ( Terms::defaults() as $key => $word ) {
			// The word shown when the owner types none: the business type's or the default.
			$defaults[ $key ] = array(
				'singular' => (string) ( $base[ $key ]['singular'] ?? $word['singular'] ),
				'plural'   => (string) ( $base[ $key ]['plural'] ?? $word['plural'] ),
				'label'    => (string) ( $word['label'] ?? '' ),
			);
		}
		return array(
			'defaults' => $defaults,
			'custom'   => Terms::custom(),
			'terms'    => Terms::for_js(),
		);
	}
}
