<?php
/**
 * REST routes for the admin look and the demo data.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Admin\Appearance;
use Bookalia\Admin\Colors;
use Bookalia\Admin\MyLook;
use Bookalia\Admin\WebApp;
use Bookalia\Invoices\QrCode;
use Bookalia\Core\Plugin;
use Bookalia\Setup\DemoData;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET and PUT /settings/appearance, GET and PUT /me/look (each person's own look), GET
 * /me/phone-app (the app address and its QR code), and GET, POST and DELETE /setup/demo.
 */
final class AppearanceController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings/appearance',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_look' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_look' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		// Anyone who uses the Bookalia admin can pick their own colour and mode.
		register_rest_route(
			self::NAMESPACE,
			'/me/look',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_my_look' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_my_look' ),
					// Saves only the signed-in person's own user meta (their admin colour and mode).
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
			)
		);
		// The phone app address as a QR code, so a person on a computer can open it on their phone.
		register_rest_route(
			self::NAMESPACE,
			'/me/phone-app',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_phone_app' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/setup/demo',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_demo' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'add_demo' ),
					// Sample services, customers and bookings: owner only.
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'remove_demo' ),
					// Sample services, customers and bookings: owner only.
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				),
			)
		);
	}

	/**
	 * The address the phone app opens, and a QR code (SVG data URL) for it.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_phone_app() {
		$url = WebApp::scope();
		$svg = QrCode::svg( $url, 360 );
		return self::item_response(
			array(
				'url' => $url,
				'qr'  => '' !== $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : '', // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image shown in the admin.
			)
		);
	}

	/**
	 * The admin look.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_look() {
		return self::item_response( Appearance::get() );
	}

	/**
	 * Save the admin look. Keys left out keep their value.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_look( WP_REST_Request $request ) {
		$values = array_intersect_key( (array) $request->get_json_params(), Appearance::schema() );
		if ( isset( $values['logo_id'] ) && (int) $values['logo_id'] && ! wp_attachment_is_image( (int) $values['logo_id'] ) ) {
			return self::invalid( array( 'logo_id' => __( 'Pick an image for the logo.', 'bookalia' ) ) );
		}
		if ( isset( $values['accent'] ) ) {
			$accent = Colors::hex( $values['accent'] );
			if ( null === $accent ) {
				return self::invalid( array( 'accent' => __( 'Use a colour code like #5B4BF5.', 'bookalia' ) ) );
			}
			$values['accent'] = $accent;
		}
		Plugin::instance()->settings()->update( Appearance::MODULE, $values );
		return self::item_response( Appearance::get() );
	}

	/**
	 * The person's own look, and the look they see with it.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_my_look() {
		return self::item_response( self::my_look_answer() );
	}

	/**
	 * Save the person's own colour or mode. An empty value goes back to the business look.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_my_look( WP_REST_Request $request ) {
		$values = (array) $request->get_json_params();
		if ( isset( $values['accent'] ) && '' !== $values['accent'] && null === Colors::hex( $values['accent'] ) ) {
			return self::invalid( array( 'accent' => __( 'Use a colour code like #5B4BF5.', 'bookalia' ) ) );
		}
		MyLook::save( $values );
		return self::item_response( self::my_look_answer() );
	}

	/**
	 * What the app needs: the person's choices, the look with them applied, the business colour.
	 *
	 * @return array{mine: array, look: array, business: string}
	 */
	private static function my_look_answer(): array {
		$site = Appearance::get();
		return array(
			'mine'     => MyLook::get(),
			'look'     => MyLook::apply( $site ),
			'business' => (string) $site['accent'],
		);
	}

	/**
	 * Whether demo data is in the site.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_demo() {
		return self::item_response(
			array(
				'has'    => DemoData::has(),
				'counts' => DemoData::counts(),
				'plan'   => DemoData::plan(),
			)
		);
	}

	/**
	 * Add the demo data.
	 *
	 * @return \WP_REST_Response
	 */
	public function add_demo() {
		return self::item_response(
			array(
				'has'    => true,
				'counts' => DemoData::add(),
			),
			201
		);
	}

	/**
	 * Remove the demo data, and only that.
	 *
	 * @return \WP_REST_Response
	 */
	public function remove_demo() {
		return self::item_response(
			array(
				'has'     => false,
				'removed' => DemoData::remove(),
			)
		);
	}
}
