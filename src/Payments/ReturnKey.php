<?php
/**
 * A short-lived, single use key for coming back from a payment service.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

defined( 'ABSPATH' ) || exit;

/**
 * The addresses Bookalia gives Stripe, PayPal and other payment services to send the customer
 * back to never hold the booking's private link token. They hold this key instead: random,
 * about 2 hours long, used once, and only its hash is saved (as the transient name). The
 * Booking confirmed page swaps it once for the booking (public/booking/{id}/return).
 */
final class ReturnKey {

	/**
	 * The address part that holds the key.
	 */
	public const PARAM = 'bk_return';

	/**
	 * How long a key works.
	 */
	public const LIFE = 2 * HOUR_IN_SECONDS;

	/**
	 * Key length in characters (32 random bytes as hex).
	 */
	public const LENGTH = 64;

	/**
	 * Make a key for a booking.
	 *
	 * @param int    $booking_id Booking id.
	 * @param int    $life       Seconds it works. At least LIFE.
	 * @param string $same       When set, the same text gives the same key again. A payment started
	 *                           twice in one minute then goes out with the same return address.
	 * @return string The key.
	 */
	public static function issue( int $booking_id, int $life = self::LIFE, string $same = '' ): string {
		$key = '' === $same ? bin2hex( random_bytes( self::LENGTH / 2 ) ) : \Bookalia\Core\SiteKey::sign( 'payment-return', $booking_id . '|' . $same );
		set_transient( self::name( $key ), $booking_id, max( self::LIFE, $life ) );
		return $key;
	}

	/**
	 * Use a key: true when it is the right key for this booking. It stops working at once.
	 *
	 * @param string $key        Key from the address.
	 * @param int    $booking_id Booking id from the address.
	 * @return bool
	 */
	public static function take( string $key, int $booking_id ): bool {
		$key = strtolower( trim( $key ) );
		if ( $booking_id <= 0 || self::LENGTH !== strlen( $key ) || ! ctype_xdigit( $key ) ) {
			return false;
		}
		$name  = self::name( $key );
		$saved = get_transient( $name );
		if ( false === $saved || (int) $saved !== $booking_id ) {
			return false;
		}
		return delete_transient( $name );
	}

	/**
	 * The transient name: a hash of the key, so the saved data can not be turned back into a key.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function name( string $key ): string {
		return 'bookalia_rk_' . hash( 'sha256', $key );
	}
}
