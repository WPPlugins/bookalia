<?php
/**
 * Calendar sync: writes bookings out and reads busy times in.
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\Statuses;
use Bookalia\Domain\Availability\BusyTime;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Bookings are written in the background (Action Scheduler) so saving a booking never waits for
 * an outside server. Busy times are kept in one option for a few minutes and refreshed in the
 * background, so the booking form never waits either.
 */
final class Calendars {

	public const SYNC_HOOK    = 'bookalia_calendar_sync_booking';
	public const REFRESH_HOOK = 'bookalia_calendar_refresh';
	public const GROUP        = 'bookalia';
	public const CACHE        = 'bookalia_calendar_busy';

	/**
	 * How long busy times are fresh, in seconds.
	 */
	public const TTL = 300;

	/**
	 * Start of the transient that says how sending a booking went.
	 */
	private const SENT = 'bookalia_cal_sent_';

	/**
	 * How often a booking a calendar did not take is sent again: after 5, 10, 20, 40, 80
	 * and 160 minutes.
	 */
	private const TRIES = 6;

	/**
	 * Providers, made once per request.
	 *
	 * @var CalendarProvider[]|null
	 */
	private static ?array $providers = null;

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'bookalia_booking_created', array( self::class, 'on_created' ), 20, 1 );
		add_action( 'bookalia_booking_moved', array( self::class, 'on_created' ), 20, 1 );
		add_action( 'bookalia_booking_status', array( self::class, 'queue' ), 20, 1 );
		add_action( 'bookalia_booking_released', array( self::class, 'queue' ), 20, 1 );
		add_action( 'bookalia_booking_restored', array( self::class, 'queue' ), 20, 1 );
		add_action( self::SYNC_HOOK, array( self::class, 'sync_booking' ), 10, 1 );
		add_action( self::REFRESH_HOOK, array( self::class, 'refresh' ) );
		add_action( 'admin_post_' . GoogleCalendar::CALLBACK, array( GoogleCalendar::class, 'callback' ) );
		add_action( 'admin_post_' . GoogleRelay::RETURN, array( GoogleRelay::class, 'callback' ) );
		add_action( 'init', array( self::class, 'plan_refresh' ) );
	}

	/**
	 * Every provider, connected or not.
	 *
	 * @return CalendarProvider[] Keyed by id.
	 */
	public static function providers(): array {
		if ( null === self::$providers ) {
			$google = new GoogleCalendar();
			$feeds  = new FeedCalendar();

			/**
			 * Filter the calendar providers. Add-ons can add more.
			 *
			 * @param CalendarProvider[] $providers Providers keyed by id.
			 */
			$list = (array) apply_filters(
				'bookalia_calendar_providers',
				array(
					$google->id() => $google,
					$feeds->id()  => $feeds,
				)
			);

			self::$providers = array();
			foreach ( $list as $provider ) {
				if ( $provider instanceof CalendarProvider ) {
					self::$providers[ $provider->id() ] = $provider;
				}
			}
		}
		return self::$providers;
	}


	/**
	 * Forget the made providers, for tests and after settings change.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$providers = null;
	}

	/**
	 * Connected providers.
	 *
	 * @return CalendarProvider[]
	 */
	public static function connected(): array {
		return array_filter(
			self::providers(),
			static function ( CalendarProvider $p ): bool {
				return $p->connected();
			}
		);
	}

	/**
	 * A booking was made or moved.
	 *
	 * @param array $booking The booking.
	 * @return void
	 */
	public static function on_created( $booking ): void {
		if ( is_array( $booking ) && ! empty( $booking['id'] ) ) {
			self::queue( (int) $booking['id'] );
		}
	}

	/**
	 * Write a booking out in the background. Does nothing until a calendar is connected.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function queue( $id ): void {
		$id = (int) $id;
		if ( $id <= 0 || ! self::connected() ) {
			return;
		}
		// Until this is saved in the calendar, the older event there is not a change to follow.
		set_transient(
			self::SENT . $id,
			array(
				'at'    => time(),
				'done'  => false,
				'tries' => 0,
			),
			WEEK_IN_SECONDS
		);
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			// One job for each booking. "Unique" would look at the hook only, and one booking that
			// waits to be tried again would hold up all the others.
			as_unschedule_all_actions( self::SYNC_HOOK, array( $id ), self::GROUP );
			as_enqueue_async_action( self::SYNC_HOOK, array( $id ), self::GROUP );
			return;
		}
		self::sync_booking( $id );
	}

	/**
	 * Write one booking to every connected calendar, or take it off when it no longer holds time.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function sync_booking( $id ): void {
		$id      = (int) $id;
		$booking = ( new BookingRepository() )->find( $id );
		$free    = ! $booking || in_array( (string) $booking['status'], Statuses::free(), true );
		$sent    = self::sent( $id );
		$failed  = array();
		foreach ( self::connected() as $provider ) {
			if ( ! empty( $sent['only'] ) && ! in_array( $provider->id(), (array) $sent['only'], true ) ) {
				continue; // This one worked last time.
			}
			/**
			 * Filter whether a booking goes to a calendar.
			 *
			 * @param bool             $send     Whether to send it.
			 * @param array|null       $booking  The booking, or null when it is gone.
			 * @param CalendarProvider $provider The calendar.
			 */
			if ( ! apply_filters( 'bookalia_calendar_push', true, $booking, $provider ) ) {
				continue;
			}
			if ( $provider instanceof SyncsBookings ) {
				// It has its own status rules (Google: pending, cancelled kept or deleted).
				$done = $provider->sync( $id, $booking ? (array) $booking : null );
			} elseif ( $free ) {
				$done = $provider->remove( $id );
			} else {
				$done = $provider->push( (array) $booking );
			}
			if ( is_wp_error( $done ) ) {
				$failed[] = $provider->id();
			}
		}
		self::settle( $id, $sent, $failed );
	}

	/**
	 * What we know about sending a booking to the calendars.
	 *
	 * @param int $id Booking id.
	 * @return array{at: int, done: bool, tries: int, only?: string[]}|array Empty when nothing was sent lately.
	 */
	public static function sent( int $id ): array {
		$sent = get_transient( self::SENT . $id );
		return is_array( $sent ) ? $sent : array();
	}

	/**
	 * Note that a booking was sent, or try the calendars that did not answer again later.
	 *
	 * @param int      $id     Booking id.
	 * @param array    $sent   What sent() said before.
	 * @param string[] $failed Ids of the calendars that did not take it.
	 * @return void
	 */
	private static function settle( int $id, array $sent, array $failed ): void {
		$now = self::sent( $id );
		if ( (int) ( $now['at'] ?? 0 ) !== (int) ( $sent['at'] ?? 0 ) || (int) ( $now['tries'] ?? 0 ) !== (int) ( $sent['tries'] ?? 0 ) ) {
			return; // It changed again meanwhile: the newer job goes on.
		}
		$tries = (int) ( $sent['tries'] ?? 0 );
		$state = array(
			'at'    => (int) ( $sent['at'] ?? time() ),
			'done'  => ! $failed,
			'tries' => $tries + ( $failed ? 1 : 0 ),
			'only'  => $failed,
		);
		set_transient( self::SENT . $id, $state, $failed ? WEEK_IN_SECONDS : HOUR_IN_SECONDS );
		if ( $failed && $tries < self::TRIES && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + ( 5 * MINUTE_IN_SECONDS ) * ( 2 ** $tries ), self::SYNC_HOOK, array( $id ), self::GROUP );
		}
	}

	/**
	 * Busy times in a time range, from the cache. A stale cache is refreshed in the background
	 * and used meanwhile.
	 *
	 * @param DateTimeImmutable $from Start, UTC.
	 * @param DateTimeImmutable $to   End, UTC.
	 * @return BusyTime[]
	 */
	public static function busy_times( DateTimeImmutable $from, DateTimeImmutable $to ): array {
		$out = array();
		if ( self::connected() ) {
			$cache = get_option( self::CACHE );
			if ( ! is_array( $cache ) || (int) ( $cache['at'] ?? 0 ) < time() - self::TTL ) {
				self::refresh_soon();
			}
			$utc  = new DateTimeZone( 'UTC' );
			$a    = $from->getTimestamp();
			$b    = $to->getTimestamp();
			$list = is_array( $cache ) && isset( $cache['items'] ) && is_array( $cache['items'] ) ? $cache['items'] : array();
			foreach ( $list as $item ) {
				if ( ! is_array( $item ) || count( $item ) < 3 ) {
					continue;
				}
				list( $staff, $start, $end ) = array_map( 'intval', $item );
				if ( $start < $b && $end > $a ) {
					$out[] = new BusyTime( $staff, ( new DateTimeImmutable( '@' . $start ) )->setTimezone( $utc ), ( new DateTimeImmutable( '@' . $end ) )->setTimezone( $utc ) );
				}
			}
		}

		/**
		 * Filter the busy times from outside calendars.
		 *
		 * @param BusyTime[]        $out  Busy times.
		 * @param DateTimeImmutable $from Start, UTC.
		 * @param DateTimeImmutable $to   End, UTC.
		 */
		return (array) apply_filters( 'bookalia_availability_busy_times', $out, $from, $to );
	}

	/**
	 * Read busy times from every connected calendar into the cache. How far back and ahead
	 * comes from the Google Calendar advanced settings (by default yesterday to as far ahead
	 * as people can book).
	 *
	 * @return void
	 */
	public static function refresh(): void {
		$connected = self::connected();
		if ( ! $connected ) {
			delete_option( self::CACHE );
			return;
		}
		$utc                  = new DateTimeZone( 'UTC' );
		list( $back, $ahead ) = GoogleRules::window( ( new GoogleCalendar() )->settings(), AvailabilityLoader::max_days_ahead() );
		$from                 = ( new DateTimeImmutable( 'now', $utc ) )->modify( '-' . $back . ' days' );
		$to                   = ( new DateTimeImmutable( 'now', $utc ) )->modify( '+' . $ahead . ' days' );
		$old                  = get_option( self::CACHE );
		$items                = array();
		foreach ( $connected as $provider ) {
			$busy = $provider->busy( $from, $to );
			if ( is_wp_error( $busy ) ) {
				// Keep the last busy times of this calendar when it cannot be read.
				foreach ( is_array( $old ) && isset( $old['by'][ $provider->id() ] ) ? (array) $old['by'][ $provider->id() ] : array() as $item ) {
					$items[ $provider->id() ][] = $item;
				}
				continue;
			}
			$items[ $provider->id() ] = array();
			foreach ( $busy as $time ) {
				if ( $time instanceof BusyTime ) {
					$items[ $provider->id() ][] = array( $time->staff_id, $time->start_utc->getTimestamp(), $time->end_utc->getTimestamp() );
				}
			}
		}
		update_option(
			self::CACHE,
			array(
				'at'    => time(),
				'by'    => $items,
				'items' => $items ? array_merge( ...array_values( $items ) ) : array(),
			),
			false
		);
	}

	/**
	 * Refresh the busy times in the background, once.
	 *
	 * @return void
	 */
	public static function refresh_soon(): void {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::REFRESH_HOOK, array(), self::GROUP, true );
		}
	}

	/**
	 * Keep a refresh every few minutes while a calendar is connected, and none when not.
	 *
	 * @return void
	 */
	public static function plan_refresh(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}
		$planned = as_has_scheduled_action( self::REFRESH_HOOK, array(), self::GROUP );
		if ( self::connected() && ! $planned ) {
			as_schedule_recurring_action( time() + self::TTL, self::TTL, self::REFRESH_HOOK, array(), self::GROUP );
		} elseif ( ! self::connected() && $planned && function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::REFRESH_HOOK, array(), self::GROUP );
		}
	}

	/**
	 * Status of every provider, for the admin screen.
	 *
	 * @return array[]
	 */
	public static function statuses(): array {
		$cache = get_option( self::CACHE );
		$out   = array();
		foreach ( self::providers() as $provider ) {
			$out[] = array_merge(
				array(
					'id'        => $provider->id(),
					'name'      => $provider->name(),
					'connected' => $provider->connected(),
					'checked'   => is_array( $cache ) ? gmdate( DATE_ATOM, (int) ( $cache['at'] ?? 0 ) ) : '',
				),
				$provider->status()
			);
		}
		return $out;
	}
}
