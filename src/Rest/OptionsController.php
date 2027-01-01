<?php
/**
 * REST routes for the Settings sections in Bookalia\Options: booking form times,
 * formats, booking defaults, lists, website, debug logs, and data import and export.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Options\DataTransfer;
use Bookalia\Options\DebugLog;
use Bookalia\Options\Registry;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET and PUT /settings/{section}, the debug log files, and /data/export, /data/preview, /data/import.
 */
final class OptionsController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$slugs = implode( '|', array_map( 'preg_quote', array_keys( Registry::sections() ) ) );
		register_rest_route(
			self::NAMESPACE,
			'/settings/(?P<section>' . $slugs . ')',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_section' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_section' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/settings/debug-log/(?P<area>[a-z_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_log' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && Capabilities::can_share_bookings(),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'clear_log' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && Capabilities::can_share_bookings(),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/data/export',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'export' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				'args'                => array(
					'parts' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		// A file can change every setting, service and person at once: owner only.
		foreach ( array( 'preview', 'import' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/data/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import' === $action ? 'import' : 'preview' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				)
			);
		}
	}

	/**
	 * The class of the section in the address. A "section" sent with the request never wins from it.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string|null Null for a section that does not exist.
	 */
	private static function section( WP_REST_Request $request ): ?string {
		$url = $request->get_url_params();
		return Registry::sections()[ self::str( $url['section'] ?? '' ) ] ?? null;
	}

	/**
	 * One section.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_section( WP_REST_Request $request ) {
		$class = self::section( $request );
		if ( null === $class ) {
			return self::not_found();
		}
		return self::item_response( $class::for_rest() );
	}

	/**
	 * Save a section.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_section( WP_REST_Request $request ) {
		$class = self::section( $request );
		if ( null === $class ) {
			return self::not_found();
		}
		$input  = (array) $request->get_json_params();
		$errors = $class::save( $input ? $input : (array) $request->get_body_params() );
		return $errors ? self::invalid( $errors ) : self::item_response( array_merge( $class::for_rest(), array( '_prefs' => Registry::for_apps() ) ) );
	}

	/**
	 * A debug log as text.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_log( WP_REST_Request $request ) {
		$area = self::str( $request['area'] );
		if ( ! in_array( $area, DebugLog::areas(), true ) ) {
			return self::invalid( array( 'area' => __( 'Pick a log from the list.', 'bookalia' ) ) );
		}
		$response = self::item_response(
			array(
				'area' => $area,
				'text' => DebugLog::filter( DebugLog::read( $area ), sanitize_text_field( self::str( $request->get_param( 'q' ) ) ), sanitize_text_field( self::str( $request->get_param( 'since' ) ) ) ),
				'size' => DebugLog::size( $area ),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Empty a debug log.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function clear_log( WP_REST_Request $request ) {
		DebugLog::clear( self::str( $request['area'] ) );
		return self::item_response( array( 'cleared' => true ) );
	}

	/**
	 * Transfer parts that hold people, bookings or money, with the area whose rights they need.
	 */
	public const DATA_AREAS = array(
		'customers' => 'customers',
		'bookings'  => 'bookings',
		'services'  => 'services',
	);

	/**
	 * The area whose rights a transfer part needs, or empty for settings.
	 *
	 * @param string $part Part.
	 * @return string
	 */
	private static function area_of( string $part ): string {
		/**
		 * Filter which rights a part of the export needs. Add-ons add the parts they hold.
		 *
		 * @param array<string, string> $areas Part => area.
		 */
		$areas = (array) apply_filters( 'bookalia_data_areas', self::DATA_AREAS );
		return (string) ( $areas[ $part ] ?? '' );
	}

	/**
	 * Export chosen parts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function export( WP_REST_Request $request ) {
		$parts = array_intersect( DataTransfer::parts(), array_map( 'sanitize_key', explode( ',', self::str( $request['parts'] ) ) ) );
		if ( ! $parts ) {
			return self::invalid( array( 'parts' => __( 'Pick at least one thing to export.', 'bookalia' ) ) );
		}
		// Every part with people, bookings or money follows the same rules as the Download dialog,
		// with the rights of its own area.
		foreach ( $parts as $part ) {
			$area = self::area_of( $part );
			if ( '' === $area ) {
				continue;
			}
			if ( ! \Bookalia\Export\Datasets::can_download( array( 'area' => $area ) ) || ( in_array( $part, array( 'customers', 'bookings' ), true ) && ! \Bookalia\Core\Visible::everything() ) ) {
				return new \WP_Error( 'bookalia_forbidden', __( 'You do not have permission to download data.', 'bookalia' ), array( 'status' => 403 ) );
			}
			// Bookings carry the contact details of their customers.
			if ( 'bookings' === $part && ! \Bookalia\Export\Datasets::can_download( array( 'area' => 'customers' ) ) ) {
				return new \WP_Error( 'bookalia_forbidden', __( 'You do not have permission to download data.', 'bookalia' ), array( 'status' => 403 ) );
			}
		}
		$response = self::item_response( ( new DataTransfer() )->export( $parts ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Counts of what a file would add or change.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( WP_REST_Request $request ) {
		$data = self::file_from( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$result = ( new DataTransfer() )->preview( $data );
		return is_wp_error( $result ) ? $result : self::item_response( array( 'parts' => $result ) );
	}

	/**
	 * Import a file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function import( WP_REST_Request $request ) {
		$data = self::file_from( $request );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$mode = 'update' === $request->get_param( 'mode' ) ? 'update' : 'skip';
		$only = $request->get_param( 'parts' );
		if ( is_array( $only ) && isset( $data['parts'] ) && is_array( $data['parts'] ) ) {
			$data['parts'] = array_intersect_key( $data['parts'], array_flip( array_map( 'sanitize_key', $only ) ) );
		}
		$result = ( new DataTransfer() )->import( $data, $mode );
		return is_wp_error( $result ) ? $result : self::item_response( array( 'parts' => $result ) );
	}

	/**
	 * The file sent in the "file" field, checked for size.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	private static function file_from( WP_REST_Request $request ) {
		if ( strlen( (string) $request->get_body() ) > DataTransfer::MAX_BYTES ) {
			return new \WP_Error( 'bookalia_too_big', __( 'This file is too big. The most is 20 MB.', 'bookalia' ), array( 'status' => 413 ) );
		}
		$data = $request->get_param( 'file' );
		return is_array( $data ) ? $data : DataTransfer::parts_of( null );
	}
}
