<?php
/**
 * The list of online payment gateways.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * Stripe and PayPal are built in. The `bookalia_payment_gateways` filter lets
 * other plugins add their own, keyed by a short id like "square".
 */
final class Gateways {

	/**
	 * Every gateway, ready or not.
	 *
	 * @return array<string, Gateway>
	 */
	public static function all(): array {
		$all = array(
			'stripe' => new BuiltInGateway( 'stripe' ),
			'paypal' => new BuiltInGateway( 'paypal' ),
		);

		/**
		 * Add online payment gateways. Each one implements Bookalia\Payments\Gateway.
		 *
		 * @param array<string, Gateway> $all Key => gateway.
		 */
		$all = apply_filters( 'bookalia_payment_gateways', $all );
		$out = array();
		foreach ( (array) $all as $key => $gateway ) {
			if ( $gateway instanceof Gateway && is_string( $key ) && 'shop' !== $key && sanitize_key( $key ) === $key ) {
				$out[ $key ] = $gateway;
			}
		}
		return $out;
	}

	/**
	 * One gateway.
	 *
	 * @param string $key Key.
	 * @return Gateway|null
	 */
	public static function get( string $key ): ?Gateway {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Gateways customers can pick now.
	 *
	 * @return array<string, Gateway>
	 */
	public static function ready(): array {
		return array_filter(
			self::all(),
			static function ( Gateway $g ): bool {
				return $g->ready();
			}
		);
	}
}
