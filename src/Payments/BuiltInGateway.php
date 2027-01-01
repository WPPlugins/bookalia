<?php
/**
 * Free's own gateways (Stripe and PayPal) in the Gateway shape.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Hands each call to the Stripe or PayPal class.
 */
final class BuiltInGateway implements Gateway {

	/**
	 * Stripe or PayPal.
	 *
	 * @var string
	 */
	private string $key;

	/**
	 * Make one.
	 *
	 * @param string $key stripe or paypal.
	 */
	public function __construct( string $key ) {
		$this->key = 'paypal' === $key ? 'paypal' : 'stripe';
	}

	/**
	 * Button name.
	 *
	 * @return string
	 */
	public function label(): string {
		return 'paypal' === $this->key ? __( 'PayPal', 'bookalia' ) : __( 'Card', 'bookalia' );
	}

	/**
	 * Line under the name.
	 *
	 * @return string
	 */
	public function help(): string {
		if ( 'paypal' === $this->key ) {
			return __( 'You finish on PayPal, then come back here.', 'bookalia' );
		}
		return StripeApi::on_site() ? __( 'You pay safely with your card on this page.', 'bookalia' ) : __( 'You pay safely on Stripe’s page, then come back here.', 'bookalia' );
	}

	/**
	 * On and keys saved.
	 *
	 * @return bool
	 */
	public function ready(): bool {
		$all = PaymentSettings::all();
		return ! empty( $all[ $this->key . '_on' ] ) && '' !== (string) $all[ $this->key . '_secret' ];
	}

	/**
	 * Start paying.
	 *
	 * @param array  $b       Booking.
	 * @param int    $cents   Amount.
	 * @param string $success Return address after paying.
	 * @param string $cancel  Return address after giving up.
	 * @return array{ref: string, url: string}|\WP_Error
	 */
	public function start( array $b, int $cents, string $success, string $cancel ) {
		return 'paypal' === $this->key ? PayPal::start( $b, $cents, $success, $cancel ) : StripeApi::start( $b, $cents, $success, $cancel );
	}

	/**
	 * Check a payment.
	 *
	 * @param string $ref Reference.
	 * @return array|\WP_Error
	 */
	public function check( string $ref ) {
		return 'paypal' === $this->key ? PayPal::check( $ref ) : StripeApi::check( $ref );
	}
}
