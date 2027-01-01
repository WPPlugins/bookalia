<?php
/**
 * The price range a service shows on the website.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

defined( 'ABSPATH' ) || exit;

/**
 * "From $70 to $150", "From $70" or "Up to $150". Only words people see; the amount
 * charged is always the service price.
 */
final class PriceRange {

	/**
	 * The range as text, or '' when the service has none.
	 *
	 * @param int    $from_cents Lowest price, 0 for none.
	 * @param int    $to_cents   Highest price, 0 for none.
	 * @param string $currency   ISO 4217 code.
	 * @return string
	 */
	public static function text( int $from_cents, int $to_cents, string $currency ): string {
		if ( $from_cents > 0 && $to_cents > 0 && $to_cents !== $from_cents ) {
			/* translators: 1: lowest price, 2: highest price. */
			return sprintf( __( 'From %1$s to %2$s', 'bookalia' ), Money::format( $from_cents, $currency ), Money::format( $to_cents, $currency ) );
		}
		if ( $from_cents > 0 ) {
			/* translators: %s: lowest price. */
			return sprintf( __( 'From %s', 'bookalia' ), Money::format( $from_cents, $currency ) );
		}
		if ( $to_cents > 0 ) {
			/* translators: %s: highest price. */
			return sprintf( __( 'Up to %s', 'bookalia' ), Money::format( $to_cents, $currency ) );
		}
		return '';
	}
}
