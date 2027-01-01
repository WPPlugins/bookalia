<?php
/**
 * The numbers behind Lia's messages and the "At a glance" rows on the Dashboard, read once per
 * request from Free's own tables. Nudges and Glance build their words from this array, so they
 * can be tested without a database.
 *
 * Only the business's own data: bookings, payments, customers, hours and days off. Never any
 * numbers from outside services.
 *
 * @package Bookalia
 */

namespace Bookalia\Dashboard;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingService;
use Bookalia\Core\Capabilities;
use Bookalia\Core\Visible;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Payments\Refunded;
use Bookalia\Services\Money;
use Bookalia\Setup\NextSteps;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Dashboard facts.
 */
final class Facts {

	/**
	 * Minutes ahead that count as "starting soon".
	 */
	public const SOON_MIN = 60;

	/**
	 * Days in the trend lines.
	 */
	public const SPARK_DAYS = 14;

	/**
	 * Facts for this request.
	 *
	 * @var array|null
	 */
	private static ?array $cache = null;

	/**
	 * Who the facts were read for. Each person only gets what they may see.
	 *
	 * @var int
	 */
	private static int $for = -1;

	/**
	 * Forget the facts (tests, or after a change in the same request).
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache = null;
	}

	/**
	 * Every fact for the person viewing now.
	 *
	 * @return array
	 */
	public static function get(): array {
		if ( null !== self::$cache && get_current_user_id() === self::$for ) {
			return self::$cache;
		}
		$repo     = ( new BookingRepository() )->seen();
		$currency = BookingService::currency();
		$zone     = AvailabilityLoader::timezone( '' );
		$now      = new DateTimeImmutable( 'now', $zone );
		$day      = $now->setTime( 0, 0 );
		$tomorrow = $day->modify( '+1 day' );
		$month    = $day->modify( 'first day of this month' );
		$week     = $day->modify( '-6 days' );
		$manage   = current_user_can( Capabilities::MANAGE );

		$sees  = current_user_can( Capabilities::cap( 'bookings', 'view' ) );
		$today = $sees ? $repo->range( self::utc( $day ), self::utc( $tomorrow ) ) : array();
		$live  = array_values( array_filter( $today, static fn( $b ) => ! in_array( $b['status'], array( 'cancelled', 'no_show' ), true ) ) );
		$soon  = array_values(
			array_filter(
				$live,
				static function ( $b ) use ( $now ) {
					$in = ( strtotime( (string) $b['start'] ) - $now->getTimestamp() ) / 60;
					return $in >= 0 && $in <= self::SOON_MIN && 'completed' !== $b['status'];
				}
			)
		);
		$due   = array_values( array_filter( $live, static fn( $b ) => max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] ) > 0 && 'paid' !== $b['pay_status'] ) );
		$next  = $sees ? $repo->next( self::utc( $now ) ) : null;

		$facts = array(
			'manage'          => $manage,
			'scoped'          => ! Visible::everything(),
			'money'           => $manage || current_user_can( Capabilities::cap( 'payments', 'view' ) ),
			'currency'        => $currency,
			'pending'         => $sees ? $repo->count_pending() : 0,
			'today'           => count( $live ),
			'today_confirmed' => count( array_filter( $live, static fn( $b ) => in_array( $b['status'], array( 'confirmed', 'approved' ), true ) ) ),
			'today_pending'   => count( array_filter( $live, static fn( $b ) => 'pending' === $b['status'] ) ),
			'today_done'      => count( array_filter( $live, static fn( $b ) => 'completed' === $b['status'] ) ),
			'today_cancelled' => $sees ? self::cancelled_on( self::utc( $day ), self::utc( $tomorrow ) ) : 0,
			'still'           => count( array_filter( $live, static fn( $b ) => strtotime( (string) $b['start'] ) > $now->getTimestamp() && 'completed' !== $b['status'] ) ),
			'soon'            => array(
				'count' => count( $soon ),
				'first' => $soon ? self::brief( $soon[0], $now ) : null,
			),
			'next'            => $next ? self::brief( $next, $now ) : null,
			'unpaid_today'    => array(
				'count' => count( $due ),
				'label' => Money::format( (int) array_sum( array_map( static fn( $b ) => max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] ), $due ) ), $currency ),
			),
			'changes'         => $sees ? self::customer_changes( gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) ) : array(),
			'spark_bookings'  => $sees ? self::bookings_by_day( $repo, $day, $zone ) : array(),
		);

		if ( $facts['money'] ) {
			$facts += self::money( self::utc( $month ), self::utc( $now ), $currency, $day, $zone );
		}
		if ( ! $facts['scoped'] && current_user_can( Capabilities::cap( 'customers', 'view' ) ) ) {
			$facts += self::customers( self::utc( $week ), self::utc( $month ), $day, $zone );
		}
		$work = self::work( $now, $live );
		if ( ! $sees ) {
			// Free time says how much is booked: only for people who may see bookings.
			$work['open_today_min'] = 0;
			$work['empty_days']     = array(
				'count' => 0,
				'first' => '',
			);
		}
		$facts += $work;
		// The steps after setup come from the What's next checklist, so Lia and the checklist agree.
		$facts['setup']    = current_user_can( Capabilities::cap( 'settings', 'view' ) ) ? NextSteps::unfinished() : array();
		$facts['bookable'] = $manage ? self::bookable() : -1;

		/**
		 * Filter the facts behind the Dashboard's messages and glance rows. Add-ons can add their own.
		 *
		 * @param array $facts Facts.
		 */
		self::$cache = (array) apply_filters( 'bookalia_dashboard_facts', $facts );
		self::$for   = get_current_user_id();
		return self::$cache;
	}

	/**
	 * A booking in a few words for a message.
	 *
	 * @param array             $b   Booking row.
	 * @param DateTimeImmutable $now Now.
	 * @return array{id: int, customer: string, service: string, time: string, date: string, in_min: int}
	 */
	private static function brief( array $b, DateTimeImmutable $now ): array {
		return array(
			'id'       => (int) $b['id'],
			'customer' => (string) $b['customer'],
			'service'  => (string) $b['service'],
			'time'     => (string) $b['time'],
			'date'     => (string) $b['date'],
			'in_min'   => max( 0, (int) ceil( ( strtotime( (string) $b['start'] ) - $now->getTimestamp() ) / 60 ) ),
		);
	}

	/**
	 * Bookings cancelled that start in a range.
	 *
	 * @param string $from  UTC.
	 * @param string $to    UTC.
	 * @return int
	 */
	private static function cancelled_on( string $from, string $to ): int {
		global $wpdb;
		$seen = Visible::sql( 'b.id' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables, live numbers. The condition from Visible is prepared or empty.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT b.id) FROM %i b WHERE b.start_utc >= %s AND b.start_utc < %s AND b.status = 'cancelled'{$seen}", Schema::table( 'bookings' ), $from, $to ) );
	}

	/**
	 * Bookings customers moved or cancelled themselves (website, portal or email link) since a time.
	 *
	 * @param string $since UTC.
	 * @return array{moved: int, cancelled: int}
	 */
	public static function customer_changes( string $since ): array {
		global $wpdb;
		$seen = Visible::sql( 'h.booking_id' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables, live numbers. The condition from Visible is prepared or empty.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT h.booking_id, h.user_id, h.action, h.details FROM %i h WHERE h.created_at >= %s AND h.action IN ('moved','status'){$seen} ORDER BY h.id DESC LIMIT 200", Schema::table( 'booking_history' ), $since ), ARRAY_A );
		$out  = array(
			'moved'     => 0,
			'cancelled' => 0,
		);
		$seen = array();
		foreach ( $rows as $r ) {
			$uid = (int) $r['user_id'];
			if ( $uid && ( user_can( $uid, Capabilities::MANAGE ) || user_can( $uid, Capabilities::cap( 'bookings', 'edit' ) ) ) ) {
				continue;
			}
			$key = $r['booking_id'] . $r['action'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			if ( 'moved' === $r['action'] ) {
				++$out['moved'];
			} else {
				$d = json_decode( (string) $r['details'], true );
				if ( is_array( $d ) && 'cancelled' === ( $d['to'] ?? '' ) ) {
					++$out['cancelled'];
				}
			}
		}
		return $out;
	}

	/**
	 * Live bookings per local day for the last days, oldest first.
	 *
	 * @param BookingRepository $repo Scoped repository.
	 * @param DateTimeImmutable $day  Today, midnight local.
	 * @param DateTimeZone      $zone Business time zone.
	 * @return int[]
	 */
	private static function bookings_by_day( BookingRepository $repo, DateTimeImmutable $day, DateTimeZone $zone ): array {
		$first = $day->modify( '-' . ( self::SPARK_DAYS - 1 ) . ' days' );
		$out   = self::days( $first );
		foreach ( $repo->stats( self::utc( $first ), self::utc( $day->modify( '+1 day' ) ) ) as $r ) {
			$d = self::local_day( (string) $r['start_utc'], $zone );
			if ( isset( $out[ $d ] ) ) {
				++$out[ $d ];
			}
		}
		return array_values( $out );
	}

	/**
	 * Money this month: paid, still to pay, pay at the shop, refunds, failed payments.
	 *
	 * @param string            $month    UTC start of the month.
	 * @param string            $now      UTC now.
	 * @param string            $currency Currency.
	 * @param DateTimeImmutable $day      Today, midnight local.
	 * @param DateTimeZone      $zone     Business time zone.
	 * @return array
	 */
	private static function money( string $month, string $now, string $currency, DateTimeImmutable $day, DateTimeZone $zone ): array {
		global $wpdb;
		$p    = Schema::table( 'payments' );
		$b    = Schema::table( 'bookings' );
		$pays = Visible::sql( 'p.booking_id' );
		$seen = Visible::sql( 'b.id' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables, live numbers. The condition from Visible is prepared or empty.
		$paid   = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(p.amount_cents),0) AS c FROM %i p WHERE p.status = 'paid' AND p.paid_at_utc >= %s{$pays}", $p, $month ), ARRAY_A );
		$refund = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(p.amount_cents),0) AS c FROM %i p WHERE p.status = 'refunded' AND p.updated_at >= %s{$pays}", $p, $month ), ARRAY_A );
		$failed = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT p.booking_id) FROM %i p INNER JOIN %i b ON b.id = p.booking_id WHERE p.status = 'failed' AND p.updated_at >= %s AND b.pay_status <> 'paid' AND b.status NOT IN ('cancelled'){$pays}", $p, $b, gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
		$unpaid = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT b.id) AS n, COALESCE(SUM(b.total_cents - b.paid_cents),0) AS c FROM %i b WHERE b.start_utc >= %s AND b.start_utc < %s AND b.status NOT IN ('cancelled','no_show') AND b.pay_status = 'unpaid' AND b.total_cents > b.paid_cents{$seen}", $b, $month, $now ), ARRAY_A );
		$venue  = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(DISTINCT b.id) AS n, COALESCE(SUM(b.total_cents - b.paid_cents),0) AS c FROM %i b WHERE b.start_utc >= %s AND b.status NOT IN ('cancelled','no_show') AND b.pay_status = 'venue'{$seen}", $b, $now ), ARRAY_A );
		$first  = $day->modify( '-' . ( self::SPARK_DAYS - 1 ) . ' days' );
		$by_day = (array) $wpdb->get_results( $wpdb->prepare( "SELECT p.paid_at_utc, p.amount_cents FROM %i p WHERE p.status = 'paid' AND p.paid_at_utc >= %s{$pays}", $p, self::utc( $first ) ), ARRAY_A );
		// phpcs:enable
		$spark = self::days( $first );
		foreach ( $by_day as $r ) {
			$d = self::local_day( (string) $r['paid_at_utc'], $zone );
			if ( isset( $spark[ $d ] ) ) {
				$spark[ $d ] += (int) $r['amount_cents'];
			}
		}
		// Payments refunded in part: what stayed is income, what went back is a refund.
		foreach ( Refunded::in_part( min( $month, self::utc( $first ) ) ) as $r ) {
			if ( (string) $r['paid_at_utc'] >= $month ) {
				$paid['n'] = (int) ( $paid['n'] ?? 0 ) + 1;
				$paid['c'] = (int) ( $paid['c'] ?? 0 ) + $r['kept'];
			}
			if ( (string) $r['updated_at'] >= $month ) {
				$refund['n'] = (int) ( $refund['n'] ?? 0 ) + 1;
				$refund['c'] = (int) ( $refund['c'] ?? 0 ) + $r['back'];
			}
			$d = self::local_day( (string) $r['paid_at_utc'], $zone );
			if ( isset( $spark[ $d ] ) ) {
				$spark[ $d ] += $r['kept'];
			}
		}
		return array(
			'month_paid'   => array(
				'count' => (int) ( $paid['n'] ?? 0 ),
				'cents' => (int) ( $paid['c'] ?? 0 ),
				'label' => Money::format( (int) ( $paid['c'] ?? 0 ), $currency ),
			),
			'month_unpaid' => array(
				'count' => (int) ( $unpaid['n'] ?? 0 ),
				'label' => Money::format( max( 0, (int) ( $unpaid['c'] ?? 0 ) ), $currency ),
			),
			'venue'        => array(
				'count' => (int) ( $venue['n'] ?? 0 ),
				'label' => Money::format( max( 0, (int) ( $venue['c'] ?? 0 ) ), $currency ),
			),
			'refunds'      => array(
				'count' => (int) ( $refund['n'] ?? 0 ),
				'label' => Money::format( (int) ( $refund['c'] ?? 0 ), $currency ),
			),
			'failed'       => $failed,
			'spark_money'  => array_map( static fn( $c ) => (int) round( $c / 100 ), array_values( $spark ) ),
		);
	}

	/**
	 * Customers: new this week and month, returning this month, total, birthdays this week.
	 *
	 * @param string            $week  UTC start of the last 7 days.
	 * @param string            $month UTC start of the month.
	 * @param DateTimeImmutable $day   Today, midnight local.
	 * @param DateTimeZone      $zone  Business time zone.
	 * @return array
	 */
	private static function customers( string $week, string $month, DateTimeImmutable $day, DateTimeZone $zone ): array {
		global $wpdb;
		$c = Schema::table( 'customers' );
		$b = Schema::table( 'bookings' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables, live numbers. The condition from Visible is prepared or empty.
		$total     = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE status <> 'deleted'", $c ) );
		$new_week  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND status <> 'deleted'", $c, $week ) );
		$new_month = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND status <> 'deleted'", $c, $month ) );
		$returning = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT b.customer_id) FROM %i b WHERE b.start_utc >= %s AND b.status NOT IN ('cancelled','no_show') AND b.customer_id IS NOT NULL AND EXISTS ( SELECT 1 FROM %i o WHERE o.customer_id = b.customer_id AND o.start_utc < %s AND o.status NOT IN ('cancelled','no_show') )", $b, $month, $b, $month ) );
		$birthdays = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DATE_FORMAT(birthday, '%%m-%%d') FROM %i WHERE birthday IS NOT NULL AND status <> 'deleted'", $c ) );
		$first     = $day->modify( '-' . ( self::SPARK_DAYS - 1 ) . ' days' );
		$created   = (array) $wpdb->get_col( $wpdb->prepare( "SELECT created_at FROM %i WHERE created_at >= %s AND status <> 'deleted'", $c, self::utc( $first ) ) );
		// phpcs:enable
		$coming = array();
		for ( $n = 0; $n < 7; $n++ ) {
			$coming[] = $day->modify( '+' . $n . ' days' )->format( 'm-d' );
		}
		$spark = self::days( $first );
		foreach ( $created as $t ) {
			$d = self::local_day( (string) $t, $zone );
			if ( isset( $spark[ $d ] ) ) {
				++$spark[ $d ];
			}
		}
		return array(
			'customers_total' => $total,
			'new_week'        => $new_week,
			'new_month'       => $new_month,
			// Who came back is read from bookings.
			'returning'       => current_user_can( Capabilities::cap( 'bookings', 'view' ) ) ? $returning : 0,
			'birthdays_week'  => count( array_filter( $birthdays, static fn( $md ) => in_array( (string) $md, $coming, true ) ) ),
			'spark_customers' => array_values( $spark ),
		);
	}

	/**
	 * Work: hours today, time left open today, days off and blocked days in the next two weeks,
	 * and working days next week with nothing booked yet.
	 *
	 * @param DateTimeImmutable $now   Now, local.
	 * @param array             $live  Today's live bookings.
	 * @return array
	 */
	private static function work( DateTimeImmutable $now, array $live ): array {
		$day       = $now->setTime( 0, 0 );
		$from      = $day->format( 'Y-m-d' );
		$schedules = self::schedules( $from, $day->modify( '+14 days' )->format( 'Y-m-d' ) );

		$nowm     = (int) $now->format( 'G' ) * 60 + (int) $now->format( 'i' );
		$work_min = 0;
		$left_min = 0;
		foreach ( $schedules as $schedule ) {
			foreach ( $schedule->working_ranges( $from, (int) $now->format( 'N' ) ) as $range ) {
				$work_min += $range->end_min - $range->start_min;
				$left_min += max( 0, $range->end_min - max( $range->start_min, $nowm ) );
			}
		}
		foreach ( $live as $b ) {
			$start = self::minutes( (string) $b['time'] );
			$end   = $start + (int) $b['duration_min'];
			if ( $end > $nowm && 'completed' !== $b['status'] ) {
				$left_min -= max( 0, $end - max( $start, $nowm ) );
			}
		}

		// Working days in the next 7 days (from tomorrow) with no bookings yet.
		$start = $day->modify( '+1 day' );
		$taken = array();
		foreach ( ( new BookingRepository() )->seen()->stats( self::utc( $start ), self::utc( $start->modify( '+7 days' ) ) ) as $r ) {
			$taken[ self::local_day( (string) $r['start_utc'], $now->getTimezone() ) ] = true;
		}

		$off   = array();
		$empty = array();
		$block = 0;
		$hours = false;
		for ( $n = 0; $n <= 14; $n++ ) {
			$d     = $day->modify( '+' . $n . ' days' );
			$date  = $d->format( 'Y-m-d' );
			$works = false;
			foreach ( $schedules as $schedule ) {
				if ( $schedule->is_day_off( $date ) ) {
					$off[] = $date;
				} elseif ( array_key_exists( $date, $schedule->special_days ) && ! $schedule->special_days[ $date ] ) {
					++$block;
				}
				$works = $works || (bool) $schedule->working_ranges( $date, (int) $d->format( 'N' ) );
				$hours = $hours || (bool) $schedule->hours->ranges_for( (int) $d->format( 'N' ) );
			}
			if ( $works && $n >= 1 && $n <= 7 && empty( $taken[ $date ] ) ) {
				$empty[] = $date;
			}
		}
		$off = array_values( array_unique( $off ) );
		return array(
			'work_today_min' => $work_min,
			'open_today_min' => max( 0, $left_min ),
			'days_off'       => array(
				'count' => count( $off ),
				'first' => $off ? $off[0] : '',
			),
			'blocked'        => $block,
			'empty_days'     => array(
				'count' => count( $empty ),
				'first' => $empty ? $empty[0] : '',
			),
			'has_hours'      => $hours,
		);
	}

	/**
	 * The working time behind the Work row: the owner's own hours, or the opening hours.
	 *
	 * @param string $from  First local date.
	 * @param string $to    Last local date.
	 * @return \Bookalia\Domain\Availability\StaffSchedule[]
	 */
	private static function schedules( string $from, string $to ): array {
		$place = (int) ( \Bookalia\Locations\BusinessPlace::get()['id'] ?? 0 );
		$hours = ( new AvailabilityLoader() )->opening_hours( $place ) ?? new \Bookalia\Domain\Availability\WeeklyHours();
		$repo  = new \Bookalia\Staff\StaffRepository();
		$own   = $repo->owner_id() ? $repo->schedule( $repo->owner_id(), $from, $to, 0, $hours, $place ) : null;
		/**
		 * The schedules behind the Work row of the Dashboard. Empty when nobody has hours.
		 *
		 * @param \Bookalia\Domain\Availability\StaffSchedule[] $schedules Schedules.
		 * @param string                                          $from      First local date.
		 * @param string                                          $to        Last local date.
		 * @param \Bookalia\Domain\Availability\WeeklyHours     $hours     Opening hours.
		 */
		return array_filter(
			(array) apply_filters( 'bookalia_dashboard_schedules', $own ? array( $own ) : array(), $from, $to, $hours ),
			static fn( $s ): bool => $s instanceof \Bookalia\Domain\Availability\StaffSchedule
		);
	}

	/**
	 * Services people can book online. Without one, nobody can book.
	 *
	 * @return int
	 */
	private static function bookable(): int {
		return \Bookalia\Services\ServiceRepository::count_online();
	}

	/**
	 * Zeroed days from a date to today, keyed Y-m-d.
	 *
	 * @param DateTimeImmutable $first First day.
	 * @return array<string, int>
	 */
	private static function days( DateTimeImmutable $first ): array {
		$out = array();
		for ( $n = 0; $n < self::SPARK_DAYS; $n++ ) {
			$out[ $first->modify( '+' . $n . ' days' )->format( 'Y-m-d' ) ] = 0;
		}
		return $out;
	}

	/**
	 * Minutes after midnight of H:i or H:i:s.
	 *
	 * @param string $t Time.
	 * @return int
	 */
	public static function minutes( string $t ): int {
		$p = explode( ':', $t );
		return (int) ( $p[0] ?? 0 ) * 60 + (int) ( $p[1] ?? 0 );
	}

	/**
	 * The local day of a UTC time.
	 *
	 * @param string       $utc  UTC time.
	 * @param DateTimeZone $zone Zone.
	 * @return string
	 */
	private static function local_day( string $utc, DateTimeZone $zone ): string {
		return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d' );
	}

	/**
	 * A time as UTC for the database.
	 *
	 * @param DateTimeImmutable $time Time.
	 * @return string
	 */
	private static function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
}
