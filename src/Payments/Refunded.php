<?php
/**
 * How much of a payment was given back.
 *
 * @package Bookalia
 */

declare( strict_types=1 );

namespace Bookalia\Payments;

use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Visible;

defined( 'ABSPATH' ) || exit;

/**
 * A payment can be refunded in parts. The payment row keeps the full amount, so totals ask here
 * how much came back.
 */
final class Refunded {

	/**
	 * Cents given back on one payment.
	 *
	 * @param array $payment Payment row with id, booking_id, amount_cents and status.
	 * @return int
	 */
	public static function cents( array $payment ): int {
		$all = (int) $payment['amount_cents'];
		if ( 'refunded' === $payment['status'] ) {
			return $all;
		}
		if ( 'partly_refunded' !== $payment['status'] ) {
			return 0;
		}
		/**
		 * Cents given back on a payment that was refunded in part.
		 *
		 * @param int   $cents   Cents known so far.
		 * @param array $payment Payment row.
		 */
		return min( $all, max( 0, (int) apply_filters( 'bookalia_payment_refunded_cents', self::by_stripe( $payment ), $payment ) ) );
	}

	/**
	 * Cents of a payment that were refunded in Stripe, as Stripe told us.
	 *
	 * @param array $payment Payment row with id and booking_id.
	 * @return int
	 */
	public static function by_stripe( array $payment ): int {
		global $wpdb;
		$known = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a booking's history.
		$rows = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT details FROM %i WHERE booking_id = %d AND action = %s', Schema::table( 'booking_history' ), (int) $payment['booking_id'], 'refunded' ) );
		foreach ( $rows as $json ) {
			$d = json_decode( (string) $json, true );
			if ( is_array( $d ) && (int) ( $d['payment_id'] ?? 0 ) === (int) $payment['id'] && 'stripe' === ( $d['source'] ?? '' ) ) {
				$known = max( $known, (int) ( $d['refunded'] ?? 0 ) );
			}
		}
		return $known;
	}

	/**
	 * What a booking has paid once more money went back. A payment made twice counts once on the
	 * booking, so giving the second one back does not make a paid booking unpaid. Ask this
	 * before the payment row changes.
	 *
	 * @param array $booking Booking with id and paid_cents.
	 * @param int   $more    Cents that go back now.
	 * @return int
	 */
	public static function left_on( array $booking, int $more ): int {
		global $wpdb;
		$paid = (int) $booking['paid_cents'];
		$kept = 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read of a booking's payments.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, booking_id, amount_cents, status FROM %i WHERE booking_id = %d AND status IN ('paid', 'partly_refunded')", Schema::table( 'payments' ), (int) $booking['id'] ), ARRAY_A );
		foreach ( $rows as $row ) {
			$kept += (int) $row['amount_cents'] - self::cents( $row );
		}
		$extra = max( 0, $kept - $paid );
		return max( 0, $paid - max( 0, $more - $extra ) );
	}

	/**
	 * Payments that were refunded in part, each with "kept" and "back" in cents.
	 *
	 * @param string $since UTC time: paid or changed from then on.
	 * @return array[]
	 */
	public static function in_part( string $since ): array {
		global $wpdb;
		$seen = Visible::sql( 'p.booking_id' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, live numbers. The condition from Visible is prepared or empty.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.id, p.booking_id, p.amount_cents, p.method, p.status, p.paid_at_utc, p.updated_at FROM %i p WHERE p.status = 'partly_refunded' AND ( p.paid_at_utc >= %s OR p.updated_at >= %s ){$seen}", Schema::table( 'payments' ), $since, $since ), ARRAY_A );
		foreach ( $rows as $i => $row ) {
			$back               = self::cents( $row );
			$rows[ $i ]['back'] = $back;
			$rows[ $i ]['kept'] = (int) $row['amount_cents'] - $back;
		}
		return $rows;
	}

	/**
	 * What is left of payments made in a time, for payments refunded in part.
	 *
	 * @param string $since UTC time.
	 * @param string $until UTC time, or empty for no end.
	 * @return array{count: int, cents: int}
	 */
	public static function kept( string $since, string $until = '' ): array {
		$rows = array_filter( self::in_part( $since ), static fn( $r ) => (string) $r['paid_at_utc'] >= $since && ( '' === $until || (string) $r['paid_at_utc'] < $until ) );
		return array(
			'count' => count( $rows ),
			'cents' => (int) array_sum( array_column( $rows, 'kept' ) ),
		);
	}
}
