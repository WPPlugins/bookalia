<?php
/**
 * Booking rules about one customer: most future bookings and no-shows.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Only website bookings are checked. The owner can always book from the admin.
 */
final class CustomerLimits {

	/**
	 * Problems with a new website booking for this customer, as field => message.
	 *
	 * @param int    $customer_id Customer, 0 for none.
	 * @param string $pay         How they pay: venue (at the shop), unpaid (online now) or paid.
	 * @param string $now_utc     Now, for tests. Empty for the real now.
	 * @return array<string, string>
	 */
	public static function errors( int $customer_id, string $pay, string $now_utc = '' ): array {
		if ( ! $customer_id ) {
			return array();
		}
		$rules = BookingRules::all();
		$now   = '' !== $now_utc ? $now_utc : gmdate( 'Y-m-d H:i:s' );

		$limit = (int) ( $rules['noshow_limit'] ?? 0 );
		if ( $limit > 0 && self::no_shows( $customer_id ) >= $limit ) {
			$block = 'block' === ( $rules['noshow_action'] ?? 'prepay' );
			if ( $block || 'venue' === $pay ) {
				$text = trim( (string) ( $rules['noshow_message'] ?? '' ) );
				if ( '' === $text ) {
					$text = $block
						/* translators: %s: business word for booking. */
						? sprintf( __( 'You cannot book online right now. Please call us to make a %s.', 'bookalia' ), bookalia_term( 'booking' ) )
						: __( 'Please pay online now to book. Pay at the shop is not open for your account.', 'bookalia' );
				}
				return array( $block ? 'form' : 'pay_method' => $text );
			}
		}

		$max = (int) ( $rules['max_future'] ?? 0 );
		if ( $max > 0 && self::future( $customer_id, $now ) >= $max ) {
			return array(
				'form' => sprintf(
					/* translators: 1: most bookings, 2: business word for bookings. */
					_n( 'You can have %1$d upcoming %2$s at a time. Wait until it is done, or move it.', 'You can have %1$d upcoming %2$s at a time. Wait until one is done, or move one.', $max, 'bookalia' ),
					$max,
					bookalia_term( 'booking', 1 === $max ? 'singular' : 'plural' )
				),
			);
		}
		return array();
	}

	/**
	 * How many of the customer's bookings are no-shows.
	 *
	 * @param int $customer_id Customer.
	 * @return int
	 */
	public static function no_shows( int $customer_id ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live count.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE customer_id = %d AND status = %s', Schema::table( 'bookings' ), $customer_id, 'no_show' ) );
	}

	/**
	 * How many upcoming bookings the customer has that hold time.
	 *
	 * @param int    $customer_id Customer.
	 * @param string $now_utc     Now.
	 * @return int
	 */
	public static function future( int $customer_id, string $now_utc ): int {
		global $wpdb;
		$frees = Statuses::free();
		$in    = implode( ',', array_fill( 0, count( $frees ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Live count; $in is only placeholders.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE customer_id = %d AND start_utc > %s AND status NOT IN ($in) AND ( hold_until IS NULL OR hold_until > %s OR status NOT IN ('pending', 'email_wait') )",
				array_merge( array( Schema::table( 'bookings' ), $customer_id, $now_utc ), $frees, array( $now_utc ) )
			)
		);
		// phpcs:enable
	}
}
