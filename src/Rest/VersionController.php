<?php
/**
 * REST route for Settings, Advanced, Version.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Support\VersionInfo;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /bookalia/v1/version: the installed version, the database version and what's new.
 * Only the site owner (bookalia_manage) may read it, with a nonce.
 */
final class VersionController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/version',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_info' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
			)
		);
	}

	/**
	 * The version data.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_info() {
		$response = self::item_response( VersionInfo::info() );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}
}
