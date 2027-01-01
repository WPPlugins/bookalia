<?php
/**
 * REST: the "What's next" checklist after setup.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Setup\NextSteps;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /setup/next-steps lists the steps with their done state.
 * POST /setup/next-steps/{id} marks one done (the owner opened it from the checklist).
 * Both need the settings capability and the REST nonce.
 */
final class NextStepsController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/setup/next-steps',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_steps' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/setup/next-steps/(?P<id>[a-z0-9_-]{1,40})',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'mark' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
			)
		);
	}

	/**
	 * GET /setup/next-steps.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_steps() {
		return self::item_response( array( 'items' => NextSteps::all() ) );
	}

	/**
	 * POST /setup/next-steps/{id}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function mark( WP_REST_Request $request ) {
		NextSteps::mark( self::str( $request['id'] ) );
		return self::item_response( array( 'items' => NextSteps::all() ) );
	}
}
