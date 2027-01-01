<?php
/**
 * REST routes for Settings, Help: the support file and fix files.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Support\FixFile;
use Bookalia\Support\FixRunner;
use Bookalia\Support\SupportFile;
use Bookalia\Support\SupportSend;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /support/file, POST /support/fix/preview, /support/fix/apply, /support/fix/undo and
 * GET /support/fix/history. Only the site owner (bookalia_manage) may use them, with a nonce.
 */
final class SupportController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Every support route is for the owner only (full access).
		register_rest_route(
			self::NAMESPACE,
			'/support/file',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'file' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				'args'                => array(
					'samples' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
			)
		);
		foreach ( array(
			'send-file' => 'send_file',
			'message'   => 'send_message',
		) as $path => $method ) {
			register_rest_route(
				self::NAMESPACE,
				'/support/' . $path,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $method ),
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				)
			);
		}

		register_rest_route(
			self::NAMESPACE,
			'/support/fix/history',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'history' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
			)
		);
		foreach ( array( 'preview', 'apply' ) as $action ) {
			register_rest_route(
				self::NAMESPACE,
				'/support/fix/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, $action ),
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/support/fix/undo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'undo' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				'args'                => array(
					'id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * The support file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function file( WP_REST_Request $request ) {
		$response = self::item_response( ( new SupportFile() )->build( (bool) $request->get_param( 'samples' ) ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Send the support file to Bookalia support (only when the owner pressed Send).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function send_file( WP_REST_Request $request ) {
		$res = SupportSend::file(
			array(
				'message' => self::str( $request->get_param( 'message' ) ),
				'name'    => self::str( $request->get_param( 'name' ) ),
				'email'   => self::str( $request->get_param( 'email' ) ),
				'consent' => true === $request->get_param( 'consent' ),
				'samples' => (bool) $request->get_param( 'samples' ),
				'allow'   => (bool) $request->get_param( 'allow' ),
			)
		);
		return is_wp_error( $res ) ? $res : self::item_response( array( 'ref' => sanitize_text_field( (string) ( $res['ref'] ?? '' ) ) ) );
	}

	/**
	 * Send a message to Bookalia support (only when the owner pressed Send).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function send_message( WP_REST_Request $request ) {
		$res = SupportSend::message(
			array(
				'kind'    => sanitize_key( self::str( $request->get_param( 'kind' ) ) ),
				'message' => self::str( $request->get_param( 'message' ) ),
				'name'    => self::str( $request->get_param( 'name' ) ),
				'email'   => self::str( $request->get_param( 'email' ) ),
				'consent' => true === $request->get_param( 'consent' ),
			)
		);
		return is_wp_error( $res ) ? $res : self::item_response( array( 'ref' => sanitize_text_field( (string) ( $res['ref'] ?? '' ) ) ) );
	}

	/**
	 * Fixes applied on this site.
	 *
	 * @return \WP_REST_Response
	 */
	public function history() {
		return self::item_response( array( 'fixes' => FixRunner::history_summary() ) );
	}

	/**
	 * What a fix file would change.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function preview( WP_REST_Request $request ) {
		$fix = self::fix_from( $request );
		if ( is_wp_error( $fix ) ) {
			return $fix;
		}
		$changes = FixRunner::preview( $fix['operations'] );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		return self::item_response(
			array(
				'id'      => $fix['id'],
				'title'   => $fix['title'],
				'note'    => $fix['note'],
				'site'    => $fix['site'],
				'expires' => $fix['expires'],
				'changes' => $changes,
			)
		);
	}

	/**
	 * Apply a fix file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function apply( WP_REST_Request $request ) {
		$fix = self::fix_from( $request );
		if ( is_wp_error( $fix ) ) {
			return $fix;
		}
		$result = FixRunner::apply( $fix );
		return is_wp_error( $result ) ? $result : self::item_response(
			array(
				'applied' => $result,
				'fixes'   => FixRunner::history_summary(),
			)
		);
	}

	/**
	 * Undo the newest fix.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function undo( WP_REST_Request $request ) {
		$result = FixRunner::undo( sanitize_text_field( self::str( $request['id'] ) ) );
		return is_wp_error( $result ) ? $result : self::item_response(
			array(
				'undone' => $result,
				'fixes'  => FixRunner::history_summary(),
			)
		);
	}

	/**
	 * The checked fix from the request body.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|\WP_Error
	 */
	private static function fix_from( WP_REST_Request $request ) {
		if ( strlen( (string) $request->get_body() ) > FixFile::MAX_BYTES * 2 ) {
			return new \WP_Error( 'bookalia_too_big', __( 'This fix file is too big.', 'bookalia' ), array( 'status' => 413 ) );
		}
		return FixFile::open( $request->get_param( 'file' ) );
	}
}
