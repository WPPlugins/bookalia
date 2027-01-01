<?php
/**
 * REST: the printable poster for the booking link page.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Front\LinkPoster;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /link-page/poster?size=a4|a5 sends the "Scan to book" poster as a PDF.
 * GET /link-page/poster-data sends its words for the PNG the admin draws.
 * Both need the settings view capability and the REST nonce (cookie sign in).
 */
final class LinkPageController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/link-page/poster',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'poster' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				'args'                => array(
					'size'     => array(
						'type'    => 'string',
						'enum'    => LinkPoster::SIZES,
						'default' => 'a4',
					),
					'download' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/link-page/poster-data',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'poster_data' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
			)
		);
	}

	/**
	 * The poster PDF.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function poster( WP_REST_Request $request ) {
		$size = self::str( $request->get_param( 'size' ) );
		$pdf  = LinkPoster::pdf( $size );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		$response = new \WP_REST_Response( $pdf, 200 );
		$response->header( 'Content-Type', 'application/pdf' );
		$response->header( 'Content-Disposition', ( rest_sanitize_boolean( $request->get_param( 'download' ) ) ? 'attachment' : 'inline' ) . '; filename="scan-to-book-' . sanitize_file_name( $size ) . '.pdf"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * The poster words for the PNG.
	 *
	 * @return \WP_REST_Response
	 */
	public function poster_data() {
		return self::item_response( LinkPoster::data() );
	}
}
