<?php
/**
 * Mark visits completed by themselves, a while after they end (Booking rules).
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Review requests, automations, stock use and loyalty points wait for a visit to be Completed.
 * With "Mark visits completed automatically" on, a job every 15 minutes sets confirmed, arrived and
 * in progress bookings to Completed once their end time plus the owner's delay has passed. It goes
 * through BookingService::set_status, so bookalia_booking_status fires as when staff do it.
 *
 * Only visits that ended in the last MAX_DAYS days are touched, so turning it on does not send review
 * emails for months of old bookings. Pending, waiting for email, cancelled, no-show and custom
 * statuses are never changed. Staff can still change a completed visit to no-show.
 */
final class AutoComplete {

	public const HOOK = 'bookalia_auto_complete';

	public const GROUP = 'bookalia';

	/**
	 * Statuses a finished visit can be completed from.
	 */
	public const FROM = array( 'confirmed', 'arrived', 'in_progress' );

	/**
	 * Only visits that ended within this many days.
	 */
	public const MAX_DAYS = 7;

	/**
	 * Most bookings in one run.
	 */
	public const BATCH = 100;

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'plan' ), 30 );
	}

	/**
	 * Plan the job every 15 minutes while the rule is on; take it away when it is off.
	 *
	 * @return void
	 */
	public static function plan(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$on   = (bool) BookingRules::get( 'auto_complete' );
		$have = as_has_scheduled_action( self::HOOK, array(), self::GROUP );
		if ( $on && ! $have ) {
			as_schedule_recurring_action( time() + 5 * MINUTE_IN_SECONDS, 15 * MINUTE_IN_SECONDS, self::HOOK, array(), self::GROUP );
		} elseif ( ! $on && $have && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array(), self::GROUP );
		}
	}

	/**
	 * The ids of finished visits to complete now, oldest first.
	 *
	 * @param int $now Unix time.
	 * @return int[]
	 */
	public static function due( int $now ): array {
		global $wpdb;
		$hours  = max( 0, min( 24, (int) BookingRules::get( 'auto_complete_hours' ) ) );
		$before = gmdate( 'Y-m-d H:i:s', $now - $hours * HOUR_IN_SECONDS );
		$after  = gmdate( 'Y-m-d H:i:s', $now - self::MAX_DAYS * DAY_IN_SECONDS );
		$paid   = (bool) BookingRules::get( 'auto_complete_paid' );
		$table  = Schema::table( 'bookings' );
		if ( $paid ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own bookings table, live read.
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status IN (%s, %s, %s) AND end_utc <= %s AND end_utc >= %s AND paid_cents >= total_cents ORDER BY end_utc ASC, id ASC LIMIT %d', $table, self::FROM[0], self::FROM[1], self::FROM[2], $before, $after, self::BATCH ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own bookings table, live read.
			$ids = $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE status IN (%s, %s, %s) AND end_utc <= %s AND end_utc >= %s ORDER BY end_utc ASC, id ASC LIMIT %d', $table, self::FROM[0], self::FROM[1], self::FROM[2], $before, $after, self::BATCH ) );
		}
		return array_map( 'intval', (array) $ids );
	}

	/**
	 * Complete the finished visits. Runs from the scheduled job.
	 *
	 * @param mixed $now Unix time (tests), else now.
	 * @return int How many were completed.
	 */
	public static function run( $now = null ): int {
		if ( ! BookingRules::get( 'auto_complete' ) ) {
			return 0;
		}
		$now     = is_numeric( $now ) ? (int) $now : time();
		$service = new BookingService();
		$done    = 0;
		foreach ( self::due( $now ) as $id ) {
			$changed = $service->set_status( array( $id ), 'completed', array( 'auto' => true ) );
			if ( ! is_wp_error( $changed ) ) {
				$done += (int) $changed;
			}
		}
		return $done;
	}
}
