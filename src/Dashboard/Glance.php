<?php
/**
 * "At a glance": rows of small number boxes on the Dashboard (Today, Money, Customers, Work).
 * Each row leads with one bigger box, then up to four more, and every box links to the screen
 * behind its number.
 *
 * The built-in rows come from Bookalia's own data (see Facts). Add-ons can add rows or boxes with the
 * `bookalia_dashboard_glance` filter. Never any numbers from outside services.
 *
 * @package Bookalia
 */

namespace Bookalia\Dashboard;

defined( 'ABSPATH' ) || exit;

/**
 * The glance rows.
 */
final class Glance {

	/**
	 * Boxes in a row: one lead box and four more.
	 */
	public const PER_ROW = 5;

	/**
	 * Every row this person may see.
	 *
	 * @return array{rows: array}
	 */
	public static function data(): array {
		$facts = Facts::get();
		/**
		 * The "At a glance" rows. Add a row, or boxes to a row, built with Glance::row() and
		 * Glance::tile().
		 *
		 * @param array $rows  Rows.
		 * @param array $facts The facts they were built from.
		 */
		$rows = (array) apply_filters( 'bookalia_dashboard_glance', self::from_facts( $facts ), $facts );
		return array( 'rows' => self::clean( $rows ) );
	}

	/**
	 * Keep rows that have boxes, at most five boxes each.
	 *
	 * @param array $rows Rows.
	 * @return array
	 */
	public static function clean( array $rows ): array {
		$out = array();
		foreach ( $rows as $r ) {
			if ( ! is_array( $r ) || empty( $r['id'] ) || empty( $r['tiles'] ) || ! is_array( $r['tiles'] ) ) {
				continue;
			}
			$r['tiles'] = array_slice( array_values( array_filter( $r['tiles'], 'is_array' ) ), 0, self::PER_ROW );
			$r['need']  = count( array_filter( $r['tiles'], static fn( $t ) => in_array( $t['tone'] ?? '', array( 'warn', 'bad' ), true ) ) );
			$out[]      = $r;
		}
		return $out;
	}

	/**
	 * One row.
	 *
	 * @param string $id    Id.
	 * @param string $title Title.
	 * @param string $sub   Short line.
	 * @param string $icon  Icon name.
	 * @param string $color Row colour.
	 * @param string $link  Screen for "See all".
	 * @param array  $tiles Boxes.
	 * @return array
	 */
	public static function row( string $id, string $title, string $sub, string $icon, string $color, string $link, array $tiles ): array {
		return array(
			'id'    => $id,
			'title' => $title,
			'sub'   => $sub,
			'icon'  => $icon,
			'color' => $color,
			'link'  => $link,
			'tiles' => $tiles,
		);
	}

	/**
	 * One box.
	 *
	 * @param string $label Label.
	 * @param string $value Big number.
	 * @param string $icon  Icon.
	 * @param string $link  Screen (like "payments").
	 * @param string $sub   Small line under the number.
	 * @param string $tone  ok, warn, bad or ''.
	 * @param array  $spark Recent values, oldest first, for a small trend line.
	 * @return array
	 */
	public static function tile( string $label, string $value, string $icon, string $link = '', string $sub = '', string $tone = '', array $spark = array() ): array {
		return array(
			'label' => $label,
			'value' => $value,
			'icon'  => $icon,
			'link'  => $link,
			'sub'   => $sub,
			'tone'  => in_array( $tone, array( 'ok', 'warn', 'bad' ), true ) ? $tone : '',
			'spark' => self::spark( $spark ),
		);
	}

	/**
	 * Clean trend values: whole numbers, at most 30, and none when every value is zero.
	 *
	 * @param array $values Values.
	 * @return int[]
	 */
	public static function spark( array $values ): array {
		$v = array_slice( array_map( 'intval', array_values( $values ) ), -30 );
		return count( $v ) >= 2 && max( $v ) > 0 ? $v : array();
	}

	/**
	 * Free's rows from the facts.
	 *
	 * @param array $f Facts.
	 * @return array
	 */
	public static function from_facts( array $f ): array {
		$rows = array( self::today( $f ) );
		if ( ! empty( $f['money'] ) && isset( $f['month_paid'] ) ) {
			$rows[] = self::money( $f );
		}
		if ( empty( $f['scoped'] ) && isset( $f['customers_total'] ) ) {
			$rows[] = self::customers( $f );
		}
		$rows[] = self::work( $f );
		return $rows;
	}

	/**
	 * Today: bookings today, the next one, confirmed, waiting, cancelled.
	 *
	 * @param array $f Facts.
	 * @return array
	 */
	private static function today( array $f ): array {
		$today   = (int) ( $f['today'] ?? 0 );
		$next    = $f['next'] ?? null;
		$pending = (int) ( $f['today_pending'] ?? 0 );
		$cxl     = (int) ( $f['today_cancelled'] ?? 0 );
		$nsub    = '';
		if ( $next ) {
			$nsub = wp_date( 'Y-m-d', null, \Bookalia\Availability\AvailabilityLoader::timezone( '' ) ) === (string) $next['date']
				? (string) $next['customer']
				/* translators: 1: customer, 2: date. */
				: sprintf( __( '%1$s, %2$s', 'bookalia' ), $next['customer'], wp_date( 'D j M', (int) strtotime( $next['date'] . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) ) );
		}
		return self::row(
			'today',
			__( 'Today', 'bookalia' ),
			/* translators: %s: business word for bookings. */
			sprintf( __( 'Your %s for the day', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
			'calcheck',
			'#2563EB',
			'calendar',
			array(
				self::tile(
					/* translators: %s: business word for bookings. */
					sprintf( __( '%s today', 'bookalia' ), bookalia_term( 'booking', 'plural', true ) ),
					number_format_i18n( $today ),
					'calcheck',
					'calendar',
					/* translators: %d: bookings still to come. */
					$today ? sprintf( __( '%d still to come', 'bookalia' ), (int) ( $f['still'] ?? 0 ) ) : __( 'Nothing booked today', 'bookalia' ),
					'',
					(array) ( $f['spark_bookings'] ?? array() )
				),
				self::tile( __( 'Up next', 'bookalia' ), $next ? (string) $next['time'] : '-', 'clock', 'calendar', $next ? $nsub : __( 'Nothing coming up', 'bookalia' ) ),
				self::tile( __( 'Confirmed', 'bookalia' ), number_format_i18n( (int) ( $f['today_confirmed'] ?? 0 ) ), 'check', 'appointments', __( 'Today', 'bookalia' ), (int) ( $f['today_confirmed'] ?? 0 ) ? 'ok' : '' ),
				self::tile(
					__( 'To confirm', 'bookalia' ),
					number_format_i18n( (int) ( $f['pending'] ?? 0 ) ),
					'alert',
					'appointments?tab=pending',
					/* translators: %d: waiting today. */
					$pending ? sprintf( __( '%d of them today', 'bookalia' ), $pending ) : __( 'Waiting for your answer', 'bookalia' ),
					(int) ( $f['pending'] ?? 0 ) ? 'warn' : ''
				),
				self::tile( __( 'Cancelled', 'bookalia' ), number_format_i18n( $cxl ), 'xcircle', 'appointments?tab=cancelled', __( 'Today', 'bookalia' ), $cxl ? 'bad' : '' ),
			)
		);
	}

	/**
	 * Money: paid this month, still to pay, pay at the shop, refunds, failed payments.
	 *
	 * @param array $f Facts.
	 * @return array
	 */
	private static function money( array $f ): array {
		$paid   = (array) $f['month_paid'];
		$unpaid = (array) ( $f['month_unpaid'] ?? array() );
		$venue  = (array) ( $f['venue'] ?? array() );
		$ref    = (array) ( $f['refunds'] ?? array() );
		$failed = (int) ( $f['failed'] ?? 0 );
		$bk     = static fn( int $n ): string => 1 === $n ? bookalia_term( 'booking' ) : bookalia_term( 'booking', 'plural' );
		return self::row(
			'money',
			__( 'Money', 'bookalia' ),
			__( 'This month so far', 'bookalia' ),
			'coins',
			'#16A34A',
			'payments',
			array(
				/* translators: %d: payments. */
				self::tile( __( 'Paid this month', 'bookalia' ), (string) ( $paid['label'] ?? '' ), 'coins', 'payments', sprintf( _n( '%d payment', '%d payments', (int) ( $paid['count'] ?? 0 ), 'bookalia' ), (int) ( $paid['count'] ?? 0 ) ), (int) ( $paid['cents'] ?? 0 ) > 0 ? 'ok' : '', (array) ( $f['spark_money'] ?? array() ) ),
				/* translators: 1: number, 2: business word. */
				self::tile( __( 'Still to pay', 'bookalia' ), (string) ( $unpaid['label'] ?? '' ), 'wallet', 'appointments', sprintf( __( '%1$d %2$s so far', 'bookalia' ), (int) ( $unpaid['count'] ?? 0 ), $bk( (int) ( $unpaid['count'] ?? 0 ) ) ), (int) ( $unpaid['count'] ?? 0 ) ? 'warn' : '' ),
				/* translators: 1: number, 2: business word. */
				self::tile( __( 'Pay at the shop', 'bookalia' ), (string) ( $venue['label'] ?? '' ), 'bag', 'appointments', sprintf( __( '%1$d coming %2$s', 'bookalia' ), (int) ( $venue['count'] ?? 0 ), $bk( (int) ( $venue['count'] ?? 0 ) ) ) ),
				self::tile( __( 'Refunds', 'bookalia' ), number_format_i18n( (int) ( $ref['count'] ?? 0 ) ), 'refresh', 'payments', (string) ( $ref['label'] ?? '' ) ),
				self::tile( __( 'Failed payments', 'bookalia' ), number_format_i18n( $failed ), 'alert', 'payments', __( 'Last 7 days', 'bookalia' ), $failed ? 'bad' : '' ),
			)
		);
	}

	/**
	 * Customers: new this week and month, returning, total, birthdays this week.
	 *
	 * @param array $f Facts.
	 * @return array
	 */
	private static function customers( array $f ): array {
		$plural = bookalia_term( 'customer', 'plural', true );
		return self::row(
			'customers',
			$plural,
			__( 'Who books with you', 'bookalia' ),
			'users',
			'#7C3AED',
			'customers',
			array(
				self::tile( __( 'New this week', 'bookalia' ), number_format_i18n( (int) ( $f['new_week'] ?? 0 ) ), 'userplus', 'customers', __( 'Last 7 days', 'bookalia' ), (int) ( $f['new_week'] ?? 0 ) ? 'ok' : '', (array) ( $f['spark_customers'] ?? array() ) ),
				self::tile( __( 'New this month', 'bookalia' ), number_format_i18n( (int) ( $f['new_month'] ?? 0 ) ), 'userplus', 'customers', __( 'Since the 1st', 'bookalia' ) ),
				self::tile( __( 'Came back', 'bookalia' ), number_format_i18n( (int) ( $f['returning'] ?? 0 ) ), 'refresh', 'customers', __( 'Booked again this month', 'bookalia' ) ),
				/* translators: %s: business word for customers. */
				self::tile( sprintf( __( 'All %s', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ), number_format_i18n( (int) ( $f['customers_total'] ?? 0 ) ), 'users', 'customers', __( 'In your list', 'bookalia' ) ),
				self::tile( __( 'Birthdays', 'bookalia' ), number_format_i18n( (int) ( $f['birthdays_week'] ?? 0 ) ), 'cake', 'customers', __( 'In the next 7 days', 'bookalia' ) ),
			)
		);
	}

	/**
	 * Work: my day, open time left, empty days, days off, blocked days.
	 *
	 * @param array $f Facts.
	 * @return array
	 */
	private static function work( array $f ): array {
		$work  = (int) ( $f['work_today_min'] ?? 0 );
		$open  = (int) ( $f['open_today_min'] ?? 0 );
		$off   = (array) ( $f['days_off'] ?? array() );
		$empty = (array) ( $f['empty_days'] ?? array() );
		$block = (int) ( $f['blocked'] ?? 0 );
		return self::row(
			'work',
			__( 'Work', 'bookalia' ),
			__( 'Your hours and free time', 'bookalia' ),
			'clock',
			'#E0652A',
			'staff',
			array(
				self::tile( __( 'My day', 'bookalia' ), $work ? self::hours( $work ) : __( 'Off', 'bookalia' ), 'sun', 'staff', $work ? __( 'Working hours today', 'bookalia' ) : __( 'No hours set for today', 'bookalia' ), empty( $f['has_hours'] ) ? 'warn' : '' ),
				self::tile( __( 'Open time left', 'bookalia' ), $open ? self::hours( $open ) : '-', 'clock', 'calendar', __( 'Not booked yet today', 'bookalia' ) ),
				/* translators: %s: business word for bookings. */
				self::tile( __( 'Empty days', 'bookalia' ), number_format_i18n( (int) ( $empty['count'] ?? 0 ) ), 'cal', 'calendar', sprintf( __( 'No %s in the next 7 days', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ), (int) ( $empty['count'] ?? 0 ) ? 'warn' : '' ),
				self::tile( __( 'Days off', 'bookalia' ), number_format_i18n( (int) ( $off['count'] ?? 0 ) ), 'leaf', 'staff', __( 'In the next 14 days', 'bookalia' ) ),
				self::tile( __( 'Blocked days', 'bookalia' ), number_format_i18n( $block ), 'lock', 'staff', __( 'Closed in the next 14 days', 'bookalia' ) ),
			)
		);
	}

	/**
	 * Minutes as "6 h 30 min" or "45 min".
	 *
	 * @param int $min Minutes.
	 * @return string
	 */
	public static function hours( int $min ): string {
		$h = intdiv( $min, 60 );
		$m = $min % 60;
		if ( ! $h ) {
			/* translators: %d: minutes. */
			return sprintf( __( '%d min', 'bookalia' ), $m );
		}
		/* translators: 1: hours, 2: minutes. */
		return $m ? sprintf( __( '%1$d h %2$d min', 'bookalia' ), $h, $m ) : sprintf( /* translators: %d: hours. */ __( '%d h', 'bookalia' ), $h );
	}
}
