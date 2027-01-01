<?php
/**
 * Words for payment methods and payment states.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * One place for the words the Payments page and the Dashboard show.
 */
final class PaymentLabels {

	/**
	 * How someone paid, in plain words.
	 *
	 * @param string $method Method key, like "cash" or "stripe".
	 * @return string
	 */
	public static function method( string $method ): string {
		$labels = array(
			'cash'   => __( 'Cash', 'bookalia' ),
			'card'   => __( 'Card at the shop', 'bookalia' ),
			'shop'   => __( 'Paid at the shop', 'bookalia' ),
			'stripe' => __( 'Stripe', 'bookalia' ),
			'paypal' => __( 'PayPal', 'bookalia' ),
			'bank'   => __( 'Bank transfer', 'bookalia' ),
			'manual' => __( 'Marked as paid', 'bookalia' ),
		);

		/**
		 * Filter the payment method words. Add-ons can add their own gateways.
		 *
		 * @param array<string, string> $labels Method => words.
		 */
		$labels = (array) apply_filters( 'bookalia_payment_method_labels', $labels );
		return (string) ( $labels[ $method ] ?? ( '' !== $method ? ucfirst( str_replace( '_', ' ', $method ) ) : __( 'Other', 'bookalia' ) ) );
	}

	/**
	 * A payment's state, in plain words.
	 *
	 * @param string $status State key.
	 * @return string
	 */
	public static function status( string $status ): string {
		$labels = array(
			'paid'            => __( 'Paid', 'bookalia' ),
			'pending'         => __( 'Waiting', 'bookalia' ),
			'failed'          => __( 'Failed', 'bookalia' ),
			'replaced'        => __( 'Replaced', 'bookalia' ),
			'refunded'        => __( 'Refunded', 'bookalia' ),
			'partly_refunded' => __( 'Partly refunded', 'bookalia' ),
		);
		return (string) ( $labels[ $status ] ?? ucfirst( $status ) );
	}
}
