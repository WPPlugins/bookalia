<?php
/**
 * Sends booking emails when bookings change, and schedules reminders.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\Statuses;
use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Reminders run with Action Scheduler (bundled), or WP-Cron when it is missing.
 * A reminder checks the booking again when it runs, so a cancelled or moved booking
 * never gets the old reminder.
 */
final class Notifier {

	/**
	 * The daily birthday check.
	 */
	public const BIRTHDAY_HOOK = 'bookalia_birthdays';

	/**
	 * Action Scheduler hook for the welcome email.
	 */
	public const WELCOME_HOOK = 'bookalia_send_welcome';

	public const HOOK  = 'bookalia_send_reminder';
	public const GROUP = 'bookalia';

	/**
	 * Hook into the booking actions.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'bookalia_booking_created', array( self::class, 'created' ), 10, 2 );
		add_action( 'bookalia_booking_status', array( self::class, 'status' ), 10, 3 );
		add_action( 'bookalia_booking_moved', array( self::class, 'moved' ), 10, 2 );
		add_action( self::HOOK, array( self::class, 'remind' ), 10, 3 );
		add_action( 'bookalia_booking_paid', array( self::class, 'paid' ), 10, 1 );
		add_action( self::BIRTHDAY_HOOK, array( self::class, 'birthdays' ) );
		add_action( self::WELCOME_HOOK, array( self::class, 'welcome' ) );
		add_action( 'init', array( self::class, 'plan_birthdays' ) );
	}

	/**
	 * A new booking.
	 *
	 * @param array $booking Booking.
	 * @param array $in      What was sent, with no_notify.
	 * @return void
	 */
	public static function created( $booking, $in ): void {
		$id = (int) ( $booking['id'] ?? 0 );
		// A booking waiting for online payment gets its emails once it is paid, and one waiting
		// for the guest's email check once the email is confirmed (Bookings\EmailCheck).
		if ( ! empty( $in['silent'] ) || \Bookalia\Bookings\EmailCheck::STATUS === (string) ( $booking['status'] ?? '' ) ) {
			return;
		}
		$skip = ! empty( $in['no_notify'] ) ? array( 'customer' ) : array();
		if ( 'pending' === $booking['status'] ) {
			Mailer::send_event( 'pending', $id, $skip );
		} elseif ( ! in_array( $booking['status'], Statuses::free(), true ) && 'completed' !== $booking['status'] ) {
			Mailer::send_event( 'approved', $id, $skip );
		}
		self::schedule( $booking );
	}

	/**
	 * A status changed.
	 *
	 * @param int    $id     Booking id.
	 * @param string $status New status.
	 * @param string $old    Old status.
	 * @return void
	 */
	public static function status( $id, $status, $old ): void {
		$id = (int) $id;
		if ( 'cancelled' === $status ) {
			// The team said no to a booking that was waiting: that is a decline.
			$declined = 'pending' === $old && ( DecideLinks::$deciding || current_user_can( \Bookalia\Core\Capabilities::cap( 'bookings', 'edit' ) ) );
			Mailer::send_event( $declined ? 'rejected' : 'cancelled', $id );
			self::unschedule( $id );
			return;
		}
		// Said yes to, or back after it was cancelled.
		if ( 'confirmed' === $status && in_array( $old, array( 'pending', 'cancelled' ), true ) ) {
			Mailer::send_event( 'approved', $id );
		}
		// The team confirmed it while it still waited for the email check: the check is over.
		if ( \Bookalia\Bookings\EmailCheck::STATUS === $old && \Bookalia\Bookings\EmailCheck::settled( $id ) && 'confirmed' === $status ) {
			Mailer::send_event( 'approved', $id );
		}
		$booking = ( new BookingRepository() )->find( $id );
		if ( $booking ) {
			self::schedule( $booking );
		}
	}

	/**
	 * A booking moved.
	 *
	 * @param array $booking Booking now.
	 * @param array $before  Booking before.
	 * @return void
	 */
	public static function moved( $booking, $before ): void {
		if ( ( $before['start'] ?? '' ) !== ( $booking['start'] ?? '' ) ) {
			MessageLog::again( (int) $booking['id'] );
		}
		// "Tell the customer" was off when the booking was changed in the admin.
		Mailer::send_event( 'moved', (int) $booking['id'], empty( $booking['quiet'] ) ? array() : array( 'customer' ) );
		self::schedule( $booking );
	}

	/**
	 * Send a scheduled reminder, if the booking still starts at that time.
	 *
	 * @param int    $id    Booking id.
	 * @param string $event Event key.
	 * @param string $start Start (ATOM) when it was scheduled.
	 * @return void
	 */
	public static function remind( $id, $event = 'remind', $start = '' ): void {
		$booking = ( new BookingRepository() )->find( (int) $id );
		$events  = Templates::events();
		$after   = isset( $events[ $event ] ) && 'end' === $events[ $event ]['at'];
		$skip    = array_merge( Statuses::free(), $after ? array( 'no_show' ) : array( 'completed', 'no_show' ) );
		if ( ! $booking || $booking['start'] !== $start || in_array( $booking['status'], $skip, true ) ) {
			return;
		}
		if ( 'rebook' === $event && self::booked_after( $booking ) ) {
			return;
		}
		/**
		 * Whether a planned message still goes out. Add-ons can send "Book again" only after
		 * the last visit of a repeating series.
		 *
		 * @param bool   $due     Send it.
		 * @param string $event   Event key.
		 * @param array  $booking Booking.
		 */
		if ( ! apply_filters( 'bookalia_scheduled_message_due', true, (string) $event, $booking ) ) {
			return;
		}
		Mailer::send_event( (string) $event, (int) $id );
	}

	/**
	 * Plan the reminders for a booking (and remove old ones).
	 *
	 * @param array $booking Booking.
	 * @return void
	 */
	public static function schedule( array $booking ): void {
		$id = (int) $booking['id'];
		self::unschedule( $id );
		if ( in_array( $booking['status'], array_merge( Statuses::free(), array( 'no_show' ) ), true ) ) {
			return;
		}
		// A visit marked done early still gets the messages that go after it ends.
		$done  = 'completed' === $booking['status'];
		$start = ( new DateTimeImmutable( (string) $booking['start'] ) )->getTimestamp();
		$end   = ( new DateTimeImmutable( (string) $booking['end'] ) )->getTimestamp();
		foreach ( Templates::events() as $event => $info ) {
			if ( ! in_array( $info['at'] ?? '', array( 'start', 'end' ), true ) || ( $done && 'end' !== $info['at'] ) ) {
				continue;
			}
			$at = ( 'end' === $info['at'] ? $end : $start ) + (int) $info['offset'] * MINUTE_IN_SECONDS;
			if ( $at <= time() ) {
				continue;
			}
			$args = array( $id, $event, (string) $booking['start'] );
			if ( function_exists( 'as_schedule_single_action' ) ) {
				as_schedule_single_action( $at, self::HOOK, $args, self::GROUP );
			} else {
				wp_schedule_single_event( $at, self::HOOK, $args );
			}
		}
	}

	/**
	 * A payment came in.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function paid( $id ): void {
		if ( ! \Bookalia\Payments\Checkout::was_late( (int) $id ) ) {
			Mailer::send_event( 'paid', (int) $id );
		}
	}

	/**
	 * Run the birthday check every morning at 9.
	 *
	 * @return void
	 */
	public static function plan_birthdays(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || as_has_scheduled_action( self::BIRTHDAY_HOOK, array(), self::GROUP ) ) {
			return;
		}
		$zone = \Bookalia\Availability\AvailabilityLoader::timezone( '' );
		$next = new DateTimeImmutable( 'today 09:00', $zone );
		if ( $next->getTimestamp() <= time() ) {
			$next = $next->modify( '+1 day' );
		}
		as_schedule_recurring_action( $next->getTimestamp(), DAY_IN_SECONDS, self::BIRTHDAY_HOOK, array(), self::GROUP );
	}

	/**
	 * Send the birthday message to customers who said yes to offers and have a birthday today.
	 *
	 * @return int How many were sent.
	 */
	public static function birthdays(): int {
		if ( ! Templates::get( 'birthday', 'customer' )['on'] ) {
			return 0;
		}
		global $wpdb;
		$today = ( new DateTimeImmutable( 'now', \Bookalia\Availability\AvailabilityLoader::timezone( '' ) ) )->format( 'm-d' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Once a day.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT first_name, last_name, email FROM %i WHERE marketing_ok = 1 AND email <> '' AND birthday IS NOT NULL AND DATE_FORMAT(birthday, '%%m-%%d') = %s", \Bookalia\Core\Migrations\Schema::table( 'customers' ), $today ), ARRAY_A );
		$sent = 0;
		foreach ( $rows as $row ) {
			if ( Mailer::send_customer( 'birthday', $row ) ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Whether the customer has another booking after this one, so "Time to book again" is not needed.
	 *
	 * @param array $booking Booking.
	 * @return bool
	 */
	public static function booked_after( array $booking ): bool {
		global $wpdb;
		$free = Statuses::free();
		$in   = implode( ',', array_fill( 0, count( $free ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One small read; $in only holds %s placeholders.
		$found = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE customer_id = %d AND id <> %d AND start_utc > %s AND status NOT IN ($in) LIMIT 1", array_merge( array( \Bookalia\Core\Migrations\Schema::table( 'bookings' ), (int) $booking['customer_id'], (int) $booking['id'], gmdate( 'Y-m-d H:i:s', ( new DateTimeImmutable( (string) $booking['start'] ) )->getTimestamp() ) ), $free ) ) );
		return null !== $found;
	}

	/**
	 * Send the welcome email in the background (many at once after an import).
	 *
	 * @param int $customer_id Customer id.
	 * @return void
	 */
	public static function welcome_later( int $customer_id ): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::WELCOME_HOOK, array( $customer_id ), self::GROUP );
			return;
		}
		self::welcome( $customer_id );
	}

	/**
	 * Send the welcome email to one customer.
	 *
	 * @param int $customer_id Customer id.
	 * @return bool
	 */
	public static function welcome( $customer_id ): bool {
		$customer = ( new \Bookalia\Customers\CustomerRepository() )->find( (int) $customer_id );
		if ( ! $customer || '' === (string) $customer['email'] ) {
			return false;
		}
		return Mailer::send_customer( 'welcome', $customer );
	}

	/**
	 * Remove a booking's planned reminders.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function unschedule( int $id ): void {
		if ( function_exists( 'as_get_scheduled_actions' ) && function_exists( 'as_unschedule_action' ) ) {
			$actions = as_get_scheduled_actions(
				array(
					'hook'     => self::HOOK,
					'group'    => self::GROUP,
					'status'   => \ActionScheduler_Store::STATUS_PENDING,
					'per_page' => -1,
					// Only this booking's: its id comes first in the saved arguments.
					'search'   => '[' . $id . ',',
				),
				OBJECT
			);
			foreach ( (array) $actions as $action ) {
				$args = is_object( $action ) && method_exists( $action, 'get_args' ) ? (array) $action->get_args() : array();
				if ( (int) ( $args[0] ?? 0 ) === $id ) {
					as_unschedule_action( self::HOOK, $args, self::GROUP );
				}
			}
			return;
		}
		$crons = _get_cron_array();
		foreach ( is_array( $crons ) ? $crons : array() as $time => $hooks ) {
			foreach ( (array) ( $hooks[ self::HOOK ] ?? array() ) as $event ) {
				if ( (int) ( $event['args'][0] ?? 0 ) === $id ) {
					wp_unschedule_event( (int) $time, self::HOOK, $event['args'] );
				}
			}
		}
	}
}
