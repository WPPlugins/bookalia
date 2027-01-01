<?php
/**
 * Bookalia's own dashboard widgets that load their own numbers.
 *
 * @package Bookalia
 */

namespace Bookalia\Dashboard;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Core\Capabilities;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Visible;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, values are prepared, answers are kept for a few minutes by Widgets::data().

/**
 * Next 7 days, check-ins, messages, new customers, cancellations, Google Calendar and the AI assistant.
 */
final class FreeWidgets {

	/**
	 * Free's widgets.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		return array(
			'week'          => array(
				'cap'  => array( 'bookings', 'view' ),
				'data' => array( self::class, 'week' ),
			),
			'checkins'      => array(
				'cap'  => array( 'bookings', 'view' ),
				'data' => array( self::class, 'checkins' ),
			),
			'cancellations' => array(
				'cap'  => array( 'bookings', 'view' ),
				'data' => array( self::class, 'cancellations' ),
			),
			'newcustomers'  => array(
				'scope' => 'business',
				'cap'   => array( 'customers', 'view' ),
				'data'  => array( self::class, 'new_customers' ),
			),
			'emails'        => array(
				'scope' => 'business',
				'cap'   => array( 'settings', 'view' ),
				'data'  => array( self::class, 'emails' ),
			),
			'gcal'          => array(
				'module' => 'google_calendar',
				'scope'  => 'business',
				'cap'    => array( 'settings', 'view' ),
				'ready'  => array( self::class, 'gcal_ready' ),
				'setup'  => array(
					'reason' => __( 'Not connected yet', 'bookalia' ),
					'label'  => __( 'Connect Google Calendar', 'bookalia' ),
					'go'     => 'settings?s=calendar',
				),
				'data'   => array( self::class, 'gcal' ),
			),
			// The assistant card draws its own chat; it only needs an AI key.
			'assistant'     => array(
				'ready' => array( \Bookalia\AI\Client::class, 'ready' ),
				'setup' => array(
					'reason' => __( 'Add your own AI key first', 'bookalia' ),
					'label'  => __( 'Add your AI key', 'bookalia' ),
					'go'     => 'assistant',
				),
			),
		);
	}

	/**
	 * The business time zone.
	 *
	 * @return DateTimeZone
	 */
	private static function zone(): DateTimeZone {
		return AvailabilityLoader::timezone( '' );
	}

	/**
	 * Midnight today in the business time zone.
	 *
	 * @return DateTimeImmutable
	 */
	private static function today(): DateTimeImmutable {
		return ( new DateTimeImmutable( 'now', self::zone() ) )->setTime( 0, 0 );
	}

	/**
	 * A local time as a UTC database string.
	 *
	 * @param DateTimeImmutable $t Time.
	 * @return string
	 */
	public static function utc( DateTimeImmutable $t ): string {
		return $t->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * Bookings each day for the next 7 days.
	 *
	 * @return array
	 */
	public static function week(): array {
		global $wpdb;
		$seen = Visible::sql( 'b.id' );
		$zone = self::zone();
		$day  = self::today();
		$end  = $day->modify( '+7 days' );
		// phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- $seen is a prepared condition or empty.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $seen is a prepared condition or empty.
				"SELECT b.start_utc FROM %i b WHERE b.start_utc >= %s AND b.start_utc < %s AND b.status NOT IN ('cancelled','no_show','declined'){$seen}",
				Schema::table( 'bookings' ),
				self::utc( $day ),
				self::utc( $end ),
			)
		);
		$count = array();
		foreach ( $rows as $start ) {
			$local           = ( new DateTimeImmutable( (string) $start, new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d' );
			$count[ $local ] = ( $count[ $local ] ?? 0 ) + 1;
		}
		$list = array();
		$busy = '';
		$max  = 0;
		for ( $i = 0; $i < 7; $i++ ) {
			$d   = $day->modify( '+' . $i . ' days' );
			$key = $d->format( 'Y-m-d' );
			$n   = (int) ( $count[ $key ] ?? 0 );
			if ( $n > $max ) {
				$max  = $n;
				$busy = wp_date( 'l', $d->getTimestamp(), $zone );
			}
			$list[] = array(
				'title' => 0 === $i ? __( 'Today', 'bookalia' ) : wp_date( 'D, j M', $d->getTimestamp(), $zone ),
				'value' => (string) $n,
			);
		}
		return array(
			'stats'      => array(
				array(
					'label' => __( 'Next 7 days', 'bookalia' ),
					'value' => (string) count( $rows ),
				),
				array(
					'label' => __( 'Busiest day', 'bookalia' ),
					'value' => $max ? $busy : '',
				),
			),
			'list'       => $list,
			'empty'      => ! $rows,
			/* translators: %s: business word, like appointments. */
			'empty_text' => sprintf( __( 'No %s in the next 7 days yet.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
			'link'       => 'calendar',
			'link_label' => __( 'Open the calendar', 'bookalia' ),
		);
	}

	/**
	 * Who came in today, checked in with the QR code or by hand.
	 *
	 * @return array
	 */
	public static function checkins(): array {
		global $wpdb;
		$seen = Visible::sql( 'b.id' );
		$day  = self::today();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $seen is a prepared condition or empty.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT b.id, b.start_utc, TRIM(CONCAT(COALESCE(c.first_name,''),' ',COALESCE(c.last_name,''))) AS name,
					(SELECT h.action FROM %i h WHERE h.booking_id = b.id AND h.action IN ('checked_in','check_in_undone') ORDER BY h.id DESC LIMIT 1) AS last
				FROM %i b LEFT JOIN %i c ON c.id = b.customer_id
				WHERE b.start_utc >= %s AND b.start_utc < %s AND b.status NOT IN ('cancelled','no_show','declined'){$seen}
				ORDER BY b.start_utc ASC",
				Schema::table( 'booking_history' ),
				Schema::table( 'bookings' ),
				Schema::table( 'customers' ),
				self::utc( $day ),
				self::utc( $day->modify( '+1 day' ) ),
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$in   = array_filter( (array) $rows, static fn( $r ) => 'checked_in' === $r['last'] );
		$list = array();
		foreach ( (array) $rows as $r ) {
			if ( 'checked_in' === $r['last'] ) {
				continue;
			}
			$list[] = array(
				'title' => '' !== trim( (string) $r['name'] ) ? (string) $r['name'] : '#' . (int) $r['id'],
				'value' => wp_date( get_option( 'time_format' ), strtotime( $r['start_utc'] . ' UTC' ), self::zone() ),
			);
		}
		return array(
			'stats'      => array(
				array(
					'label' => __( 'Checked in', 'bookalia' ),
					'value' => count( $in ) . ' / ' . count( (array) $rows ),
				),
				array(
					'label' => __( 'Still to come', 'bookalia' ),
					'value' => (string) count( $list ),
				),
			),
			'list'       => array_slice( $list, 0, 5 ),
			'list_title' => __( 'Not checked in yet', 'bookalia' ),
			'empty'      => ! $rows,
			/* translators: %s: business word, like appointments. */
			'empty_text' => sprintf( __( 'No %s today.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
			'link'       => 'checkin',
			'link_label' => __( 'Open check in', 'bookalia' ),
		);
	}

	/**
	 * Cancelled and no-show bookings this month against last month.
	 *
	 * @return array
	 */
	public static function cancellations(): array {
		global $wpdb;
		$seen  = Visible::sql( 'b.id' );
		$month = self::today()->modify( 'first day of this month' );
		$last  = $month->modify( '-1 month' );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $seen is a prepared condition or empty.
		$count = static function ( DateTimeImmutable $from, DateTimeImmutable $to, string $status ) use ( $wpdb, $seen ): int {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i b WHERE b.start_utc >= %s AND b.start_utc < %s AND b.status = %s{$seen}",
					Schema::table( 'bookings' ),
					self::utc( $from ),
					self::utc( $to ),
					$status,
				)
			);
		};
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$now     = new DateTimeImmutable( 'now', self::zone() );
		$cancel  = $count( $month, $now->modify( '+1 day' ), 'cancelled' );
		$noshow  = $count( $month, $now->modify( '+1 day' ), 'no_show' );
		$cancel0 = $count( $last, $month, 'cancelled' );
		$noshow0 = $count( $last, $month, 'no_show' );
		return array(
			'stats'      => array(
				array(
					'label' => __( 'Cancelled', 'bookalia' ),
					'value' => (string) $cancel,
					'sub'   => Widgets::vs_last_month( $cancel, $cancel0 ),
					'tone'  => Widgets::tone( $cancel, $cancel0, true ),
				),
				array(
					'label' => __( 'No-shows', 'bookalia' ),
					'value' => (string) $noshow,
					'sub'   => Widgets::vs_last_month( $noshow, $noshow0 ),
					'tone'  => Widgets::tone( $noshow, $noshow0, true ),
				),
			),
			'empty'      => 0 === $cancel + $noshow + $cancel0 + $noshow0,
			'empty_text' => __( 'Nobody cancelled or missed a visit this month. Nice.', 'bookalia' ),
			'link'       => 'appointments',
			/* translators: %s: business word, like appointments. */
			'link_label' => sprintf( __( 'See all %s', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
		);
	}

	/**
	 * New customers this month, with the newest few.
	 *
	 * @return array
	 */
	public static function new_customers(): array {
		global $wpdb;
		$month = self::today()->modify( 'first day of this month' );
		$last  = $month->modify( '-1 month' );
		$table = Schema::table( 'customers' );
		$now   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND status <> 'deleted'", $table, self::utc( $month ) ) );
		$was   = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s AND status <> 'deleted'", $table, self::utc( $last ), self::utc( $month ) ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT first_name, last_name, email, created_at FROM %i WHERE created_at >= %s AND status <> 'deleted' ORDER BY id DESC LIMIT 5", $table, self::utc( $month ) ), ARRAY_A );
		$list  = array();
		foreach ( (array) $rows as $r ) {
			$list[] = array(
				'title' => trim( $r['first_name'] . ' ' . $r['last_name'] ),
				'sub'   => (string) $r['email'],
				'value' => wp_date( 'j M', strtotime( $r['created_at'] . ' UTC' ), self::zone() ),
			);
		}
		return array(
			'stats'      => array(
				array(
					'label' => __( 'This month', 'bookalia' ),
					'value' => (string) $now,
					'sub'   => Widgets::vs_last_month( $now, $was ),
					'tone'  => Widgets::tone( $now, $was ),
				),
				array(
					'label' => __( 'Last month', 'bookalia' ),
					'value' => (string) $was,
				),
			),
			'list'       => $list,
			'empty'      => 0 === $now + $was,
			/* translators: %s: business word, like clients. */
			'empty_text' => sprintf( __( 'No new %s this month yet.', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ),
			'link'       => 'customers',
			/* translators: %s: business word, like clients. */
			'link_label' => sprintf( __( 'See all %s', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ),
		);
	}

	/**
	 * Emails sent and failed in the last 7 days.
	 *
	 * @return array
	 */
	public static function emails(): array {
		global $wpdb;
		$table = Schema::table( 'message_log' );
		if ( ! Schema::exists( 'message_log' ) ) {
			return array( 'empty' => true );
		}
		$since  = gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS );
		$counts = $wpdb->get_results( $wpdb->prepare( 'SELECT status, COUNT(*) AS n FROM %i WHERE created_at >= %s GROUP BY status', $table, $since ), ARRAY_A );
		$by     = array();
		foreach ( (array) $counts as $c ) {
			$by[ (string) $c['status'] ] = (int) $c['n'];
		}
		$sent   = (int) ( $by['sent'] ?? 0 ) + (int) ( $by['sent_old'] ?? 0 ) + (int) ( $by['delivered'] ?? 0 );
		$failed = (int) ( $by['failed'] ?? 0 );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT recipient, event, created_at FROM %i WHERE status = 'failed' AND created_at >= %s ORDER BY id DESC LIMIT 5", $table, $since ), ARRAY_A );
		$list   = array();
		$people = current_user_can( Capabilities::cap( 'customers', 'view' ) );
		foreach ( (array) $rows as $r ) {
			$list[] = array(
				'title' => $people ? (string) $r['recipient'] : __( 'Hidden', 'bookalia' ),
				'sub'   => str_replace( '_', ' ', (string) $r['event'] ),
				'value' => wp_date( 'j M', strtotime( $r['created_at'] . ' UTC' ), self::zone() ),
			);
		}
		return array(
			'stats'      => array(
				array(
					'label' => __( 'Sent', 'bookalia' ),
					'value' => (string) $sent,
					'sub'   => __( 'Last 7 days', 'bookalia' ),
				),
				array(
					'label' => __( 'Failed', 'bookalia' ),
					'value' => (string) $failed,
					'tone'  => $failed ? 'warn' : '',
				),
			),
			'list'       => $list,
			'list_title' => $list ? __( 'Did not send', 'bookalia' ) : '',
			'empty'      => 0 === $sent + $failed,
			'empty_text' => __( 'No emails went out in the last 7 days.', 'bookalia' ),
			'link'       => 'notifications',
			'link_label' => __( 'Open notifications', 'bookalia' ),
		);
	}

	/**
	 * Google Calendar is connected to a calendar.
	 *
	 * @return bool
	 */
	public static function gcal_ready(): bool {
		return ( new \Bookalia\Calendars\GoogleCalendar() )->connected();
	}

	/**
	 * Google Calendar sync at a glance.
	 *
	 * @return array
	 */
	public static function gcal(): array {
		global $wpdb;
		$s    = ( new \Bookalia\Calendars\GoogleCalendar() )->status();
		$day  = self::today();
		$sees = current_user_can( Capabilities::cap( 'bookings', 'view' ) ) && Visible::everything();
		$next = ! $sees ? 0 : (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE start_utc >= %s AND start_utc < %s AND status NOT IN ('cancelled','no_show','declined')",
				Schema::table( 'bookings' ),
				self::utc( $day ),
				self::utc( $day->modify( '+7 days' ) )
			)
		);
		$on   = __( 'On', 'bookalia' );
		$off  = __( 'Off', 'bookalia' );
		return array(
			'stats'      => array(
				array(
					'label' => __( 'Calendar', 'bookalia' ),
					'value' => '' !== $s['calendar_name'] ? (string) $s['calendar_name'] : (string) $s['calendar_id'],
				),
				array(
					/* translators: %s: business word, like appointments. */
					'label' => sprintf( __( 'Sending %s', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
					'value' => $s['push'] ? $on : $off,
				),
				array(
					'label' => __( 'Blocking busy times', 'bookalia' ),
					'value' => $s['block'] ? $on : $off,
				),
				...( $sees ? array(
					array(
						'label' => __( 'Next 7 days', 'bookalia' ),
						'value' => (string) $next,
					),
				) : array() ),
			),
			'empty'      => false,
			'note'       => (string) $s['error'],
			'link'       => 'settings?s=calendar',
			'link_label' => __( 'Calendar settings', 'bookalia' ),
		);
	}
}
