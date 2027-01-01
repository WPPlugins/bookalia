<?php
/**
 * REST routes for the shared Download dialog.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Export\Datasets;
use Bookalia\Export\Exporter;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET export/{dataset}: the fields, the saved choice and how many rows match.
 * POST export: the file, as CSV or PDF (or a format an add-on adds).
 * Only people who may download data get in: administrators, and users the owner allows.
 */
final class ExportController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$common = array(
			'filters' => array(
				'default' => array(),
			),
			'from'    => array(
				'type'    => 'string',
				'default' => '',
			),
			'to'      => array(
				'type'    => 'string',
				'default' => '',
			),
		);
		register_rest_route(
			self::NAMESPACE,
			'/export/(?P<dataset>[a-z0-9_-]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'describe' ),
					// Site admins, and users the owner lets download data, who may also see what is in this file.
					'permission_callback' => static fn( WP_REST_Request $request ) => ( current_user_can( 'manage_options' ) || current_user_can( Datasets::CAP ) ) && self::may_see( $request ),
					'args'                => $common,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/export',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'download' ),
					// Site admins, and users the owner lets download data, who may also see what is in this file.
					'permission_callback' => static fn( WP_REST_Request $request ) => ( current_user_can( 'manage_options' ) || current_user_can( Datasets::CAP ) ) && self::may_see( $request ),
					'args'                => array_merge(
						$common,
						array(
							'dataset' => array(
								'type'     => 'string',
								'required' => true,
							),
							'fields'  => array(
								'type'    => 'array',
								'items'   => array( 'type' => 'string' ),
								'default' => array(),
							),
							'format'  => array(
								'type'    => 'string',
								'default' => 'csv',
							),
							'notes'   => array(
								'type'    => 'array',
								'items'   => array( 'type' => 'string' ),
								'default' => array(),
							),
						)
					),
				),
			)
		);
	}

	/**
	 * Whether the person may see the area this file is about, for example customers. A name that
	 * does not exist goes on to the handler, which answers "not found".
	 *
	 * @param WP_REST_Request $request Request.
	 * @return bool
	 */
	private static function may_see( WP_REST_Request $request ): bool {
		$set = Datasets::all()[ self::str( $request['dataset'] ) ] ?? null;
		return ! is_array( $set ) || Datasets::can_download( $set );
	}

	/**
	 * The dialog's data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function describe( WP_REST_Request $request ) {
		$id  = self::str( $request['dataset'] );
		$set = $this->dataset( $id );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		$filters = Exporter::filters( $set, self::raw_filters( $request ), self::str( $request['from'] ), self::str( $request['to'] ) );
		$saved   = get_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( Datasets::META ), true );
		$saved   = is_array( $saved ) && isset( $saved[ $id ] ) && is_array( $saved[ $id ] ) ? array_values( array_map( 'strval', $saved[ $id ] ) ) : array();
		$fields  = array();
		foreach ( $set['fields'] as $field ) {
			$fields[] = array(
				'id'      => (string) $field['id'],
				'label'   => (string) $field['label'],
				'group'   => (string) ( $field['group'] ?? '' ),
				'type'    => (string) ( $field['type'] ?? 'text' ),
				'default' => ! empty( $field['default'] ),
			);
		}
		// Buttons in this order: PDF, other formats and CSV last, as the main button.
		$formats = array( 'pdf' );
		$names   = array();
		foreach ( \Bookalia\Files\Formats::all() as $ext => $format ) {
			$names[ $ext ] = trim( (string) preg_replace( '/\s*\(.*\)$/', '', (string) ( $format['label'] ?? strtoupper( (string) $ext ) ) ) );
			if ( 'csv' !== $ext ) {
				$formats[] = (string) $ext;
			}
		}
		$formats[] = 'csv';
		return new WP_REST_Response(
			array(
				'id'      => $id,
				'label'   => (string) $set['label'],
				'noun'    => (string) $set['noun'],
				'dates'   => isset( $set['range'] ) && is_callable( $set['range'] ),
				'fields'  => $fields,
				'saved'   => $saved,
				'count'   => Exporter::count( $set, $filters ),
				'pdf_max' => Exporter::MAX_PDF_ROWS,
				'formats' => $formats,
				'names'   => $names,
			),
			200
		);
	}

	/**
	 * The file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function download( WP_REST_Request $request ) {
		$id  = self::str( $request['dataset'] );
		$set = $this->dataset( $id );
		if ( is_wp_error( $set ) ) {
			return $set;
		}
		$fields  = array_values( array_filter( array_map( 'sanitize_key', (array) $request['fields'] ) ) );
		$filters = Exporter::filters( $set, self::raw_filters( $request ), self::str( $request['from'] ), self::str( $request['to'] ) );
		$format  = sanitize_key( self::str( $request['format'] ) );
		$notes   = array_slice( array_map( 'sanitize_text_field', array_map( 'strval', (array) $request['notes'] ) ), 0, 8 );

		try {
			$file = Exporter::make( $id, $set, $fields, $filters, $format, $notes );
		} catch ( \Throwable $e ) {
			return new WP_Error( 'bookalia_export_failed', __( 'We could not make the file. Try CSV instead.', 'bookalia' ), array( 'status' => 500 ) );
		}
		if ( is_wp_error( $file ) ) {
			return $file;
		}

		// Remember the choice for next time.
		if ( $fields ) {
			$saved        = get_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( Datasets::META ), true );
			$saved        = is_array( $saved ) ? $saved : array();
			$saved[ $id ] = $fields;
			update_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( Datasets::META ), $saved );
		}

		$response = new WP_REST_Response( $file['bytes'], 200 );
		$response->header( 'Content-Type', $file['mime'] );
		$response->header( 'Content-Disposition', 'attachment; filename="' . $file['name'] . '"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( 'X-Bookalia-Rows', (string) $file['rows'] );
		$response->header( 'X-Bookalia-Found', (string) $file['found'] );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * A dataset this person may download.
	 *
	 * @param string $id Id.
	 * @return array|WP_Error
	 */
	private function dataset( string $id ) {
		$set = Datasets::get( $id );
		if ( ! $set ) {
			return self::not_found( __( 'This list cannot be downloaded.', 'bookalia' ) );
		}
		return Datasets::can_download( $set ) ? $set : self::forbidden();
	}

	/**
	 * Filters sent as an object, or as JSON text from a GET request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function raw_filters( WP_REST_Request $request ): array {
		$filters = $request['filters'];
		if ( is_string( $filters ) ) {
			$filters = json_decode( $filters, true );
		}
		return is_array( $filters ) ? $filters : array();
	}

	/**
	 * No permission.
	 *
	 * @return WP_Error
	 */
	private static function forbidden(): WP_Error {
		return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to download this.', 'bookalia' ), array( 'status' => 403 ) );
	}
}
