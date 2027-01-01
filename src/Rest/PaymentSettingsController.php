<?php
/**
 * REST routes for Settings › Payments.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Payments\PaymentSettings;
use Bookalia\Payments\PayPal;
use Bookalia\Payments\StripeApi;
use Bookalia\Payments\StripeWebhook;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Settings capability area. Secret keys only ever leave the server masked.
 */
final class PaymentSettingsController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings/payments',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && Capabilities::can_set_up_payments(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/payments/check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'check' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && Capabilities::can_set_up_payments(),
			)
		);
		// Stripe calls this itself, so there is no login: the signature made with the owner's
		// signing secret is the check (StripeWebhook::verify). Off until the secret is saved.
		register_rest_route(
			self::NAMESPACE,
			'/payments/stripe/webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'stripe_webhook' ),
				// Public on purpose: Stripe calls it. StripeWebhook::receive() checks the Stripe-Signature with the owner's signing secret (HMAC, hash_equals).
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * An event from Stripe.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function stripe_webhook( WP_REST_Request $request ) {
		$result = StripeWebhook::receive( (string) $request->get_body(), (string) $request->get_header( 'stripe_signature' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		if ( 'busy' === $result ) {
			// Stripe sends it again when the answer is an error.
			return new \WP_Error( 'bookalia_busy', __( 'Try again in a moment.', 'bookalia' ), array( 'status' => 503 ) );
		}
		return rest_ensure_response(
			array(
				'received' => true,
				'result'   => $result,
			)
		);
	}

	/**
	 * The settings, with secrets masked.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_item() {
		return self::item_response( PaymentSettings::for_admin() );
	}

	/**
	 * Save the settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$errors = PaymentSettings::save( (array) $request->get_json_params() + (array) $request->get_body_params() );
		return $errors ? self::invalid( $errors ) : self::item_response( PaymentSettings::for_admin() );
	}

	/**
	 * Check the saved keys with Stripe or PayPal.
	 *
	 * @param WP_REST_Request $request Request with gateway.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function check( WP_REST_Request $request ) {
		$gateway = self::str( $request->get_param( 'gateway' ) );
		$result  = 'paypal' === $gateway ? PayPal::test() : StripeApi::test();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return self::item_response(
			array(
				'ok'      => true,
				'message' => 'paypal' === $gateway ? __( 'PayPal accepted your keys.', 'bookalia' ) : __( 'Stripe accepted your keys.', 'bookalia' ),
			)
		);
	}
}
