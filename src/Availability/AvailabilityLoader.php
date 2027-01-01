<?php
/**
 * Reads the service, the owner's hours, the business address and bookings into inputs for the availability engine.
 *
 * @package Bookalia
 */

namespace Bookalia\Availability;

use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Domain\Availability\AvailabilityEngine;
use Bookalia\Domain\Availability\AvailabilityInput;
use Bookalia\Domain\Availability\ExistingBooking;
use Bookalia\Domain\Availability\ExtraChoice;
use Bookalia\Domain\Availability\LocationRules;
use Bookalia\Domain\Availability\ServiceRules;
use Bookalia\Domain\Availability\SlotQuery;
use Bookalia\Domain\Availability\SlotRule;
use Bookalia\Domain\Availability\WeeklyHours;
use Bookalia\Bookings\BookingRules;
use Bookalia\Calendars\Calendars;
use Bookalia\Bookings\Statuses;
use Bookalia\Staff\StaffRepository;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Only what customers can book online: active services shown online, at the hours of the one
 * person who takes the bookings. Weekdays in the database are 0 (Monday) to 6 (Sunday), the engine uses 1 to 7.
 */
class AvailabilityLoader {

	/**
	 * How far ahead people can book when there are no Booking rules saved.
	 */
	public const DEFAULT_MAX_DAYS_AHEAD = 60;

	/**
	 * Admin mode, for the New booking drawer and moving bookings: hidden services count,
	 * and there is no "how early" or "how far ahead" limit.
	 *
	 * @var bool
	 */
	public bool $admin = false;

	/**
	 * A booking whose own time does not count, because it is being moved.
	 *
	 * @var int
	 */
	public int $except_booking = 0;

	/**
	 * Whether that booking only checks the time it already has.
	 *
	 * @var bool
	 */
	public bool $own_time = false;

	/**
	 * Minutes a booking already has, so it keeps its length when the service changed later.
	 *
	 * @var int
	 */
	public int $booked_min = 0;

	/**
	 * True when the times are for a booking that is there already. Its own service and extras
	 * can be hidden or switched off by now, and the booking can still move.
	 *
	 * @var bool
	 */
	public bool $existing = false;

	/**
	 * Extras a booking already has: extra id => quantity and minutes for all of them. They keep
	 * working when the extra changed, was switched off or removed later.
	 *
	 * @var array<int, array{qty: int, min: int}>
	 */
	public array $booked_extras = array();

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	protected $db;

	/**
	 * The location that was used, after load().
	 *
	 * @var int
	 */
	public int $location_id = 0;

	/**
	 * Set up.
	 *
	 * @param \wpdb|null $db Database. Leave out for the global one.
	 */
	public function __construct( $db = null ) {
		global $wpdb;
		$this->db = $db ? $db : $wpdb;
	}

	/**
	 * The loader to use. Add-ons can give their own one that extends this class.
	 *
	 * @return AvailabilityLoader
	 */
	public static function make(): AvailabilityLoader {
		/**
		 * Filters the loader that reads the data for free times.
		 *
		 * @param AvailabilityLoader $loader Loader. Return one that extends this class.
		 */
		$loader = apply_filters( 'bookalia_availability_loader', new self() );
		return $loader instanceof self ? $loader : new self();
	}

	/**
	 * Read times for a booking that is there already: leave the booking itself out, and keep the
	 * length and extras it was made with when the service stays the same.
	 *
	 * @param array $booking Booking from the repository, or empty for a new one.
	 * @param int   $service Service id asked for.
	 * @return void
	 */
	public function for_booking( array $booking, int $service ): void {
		$this->except_booking = (int) ( $booking['id'] ?? 0 );
		$this->existing       = $booking && (int) $booking['service_id'] === $service;
		$this->booked_min     = $this->existing ? \Bookalia\Bookings\BookingService::booked_min( $booking ) : 0;
		$this->booked_extras  = array();
		foreach ( $this->existing ? (array) ( $booking['extras'] ?? array() ) : array() as $x ) {
			$this->booked_extras[ (int) $x['id'] ] = array(
				'qty' => (int) $x['qty'],
				'min' => (int) $x['duration_min'],
			);
		}
	}

	/**
	 * The engine that goes with this loader's input.
	 *
	 * @return AvailabilityEngine
	 */
	public function engine(): AvailabilityEngine {
		return new AvailabilityEngine();
	}

	/**
	 * Build the engine input and query.
	 *
	 * @param AvailabilityRequest    $req Checked request.
	 * @param DateTimeImmutable|null $now Now, for tests.
	 * @return array{0: AvailabilityInput, 1: SlotQuery}|WP_Error
	 */
	public function load( AvailabilityRequest $req, ?DateTimeImmutable $now = null ) {
		$now = $now ? $now : new DateTimeImmutable( 'now', new DateTimeZone( 'UTC' ) );
		if ( $this->existing ) {
			$service = $this->row( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'services' ), $req->service );
		} else {
			$service = $this->admin
				? $this->row( 'SELECT * FROM %i WHERE id = %d AND status = %s', Schema::table( 'services' ), $req->service, 'active' )
				: $this->row( 'SELECT * FROM %i WHERE id = %d AND status = %s AND show_online = 1', Schema::table( 'services' ), $req->service, 'active' );
			if ( $service && ! $this->admin && ! \Bookalia\Services\ServiceRepository::is_online( $service ) ) {
				$service = null;
			}
		}
		if ( ! $service ) {
			return new WP_Error( 'bookalia_not_found', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'service' ) ), array( 'status' => 404 ) );
		}
		$service_id = (int) $service['id'];

		$location = $this->location( $req, $service_id );
		if ( is_wp_error( $location ) ) {
			return $location;
		}
		$this->location_id = $location ? (int) $location['id'] : 0;

		$duration = $this->length( $service, $req );
		if ( is_wp_error( $duration ) ) {
			return $duration;
		}
		$extras = $this->extras( $service_id, $req->extras );
		if ( is_wp_error( $extras ) ) {
			return $extras;
		}

		$timezone = self::timezone( $location ? (string) $location['timezone'] : '' );

		$buffers = self::buffers( (int) $service['buffer_before_min'], (int) $service['buffer_after_min'], $service_id, (string) ( $service['place'] ?? '' ) );

		$rules = new ServiceRules(
			$service_id,
			(int) $service['duration_min'],
			$buffers[0],
			$buffers[1],
			max( 1, (int) $service['capacity'] ),
			$this->admin ? 0 : (int) $service['min_notice_min'],
			$this->admin ? 3650 : (int) apply_filters( 'bookalia_availability_max_days_ahead', self::max_days_ahead(), $service_id ),
			self::date_or_null( $service['available_from'] ?? null ),
			self::date_or_null( $service['available_to'] ?? null ),
			/**
			 * Most bookings of this service in one day, 0 for no limit. From the service
			 * (Services, Limits); add-ons can change it.
			 *
			 * @param int   $max     Most bookings in one day.
			 * @param array $service Service row.
			 */
			max( 0, (int) apply_filters( 'bookalia_service_max_per_day', (int) ( $service['max_per_day'] ?? 0 ), $service ) ),
			! empty( $service['own_hours'] ) ? $this->service_hours( $service_id ) : null,
			$this->service_days_off( $service_id, $req->from, $req->to )
		);

		$query = new SlotQuery( $req->from, $req->to, $duration === (int) $service['duration_min'] ? null : $duration, $extras );
		// Booking rules can make each time start when the one before ends, unless the service has its own step.
		$own_step  = (int) ( $service['step_min'] ?? 0 );
		$by_length = BookingRules::step_is_length() && ! in_array( $own_step, BookingRules::STEPS, true );
		// Holds while paying end on the real clock, even when admin mode moves "now" for the rules.
		$now_sql = gmdate( 'Y-m-d H:i:s' );
		$step    = in_array( $own_step, BookingRules::STEPS, true ) ? $own_step : BookingRules::step();
		if ( $by_length ) {
			$step = $query->length_min( $rules );
		}

		$parts = array(
			'service'           => $rules,
			'location'          => new LocationRules( $this->location_id, $timezone, $location ? $this->opening_hours( $this->location_id ) : null ),
			'now'               => $now,
			/**
			 * Minutes between free times: the service's own step or the Booking rules one.
			 *
			 * @param int $step       Minutes.
			 * @param int $service_id Service.
			 */
			'step_min'          => max( 5, (int) apply_filters( 'bookalia_availability_step_min', $step, $service_id ) ),
			'step_from_open'    => $by_length,
			'shared_capacity'   => (bool) BookingRules::get( 'shared_capacity' ),
			'extras_past_hours' => (bool) BookingRules::get( 'extras_past_hours' ),
		);
		return $this->with_person( $parts, $query, $service, $req, $now_sql );
	}

	/**
	 * Add the person who takes the bookings, with their hours, bookings and busy times.
	 *
	 * @param array               $parts   Named AvailabilityInput arguments so far.
	 * @param SlotQuery           $query   What is wanted.
	 * @param array               $service Service row.
	 * @param AvailabilityRequest $req     The request.
	 * @param string              $now_sql Now, UTC.
	 * @return array{0: AvailabilityInput, 1: SlotQuery}|WP_Error
	 */
	protected function with_person( array $parts, SlotQuery $query, array $service, AvailabilityRequest $req, string $now_sql ) {
		$repo     = new StaffRepository();
		$owner    = $repo->owner_for( (int) $service['id'] );
		$timezone = $parts['location']->timezone;
		// No opening hours yet: someone on business hours has no bookable time until they are set.
		$business = $this->opening_hours( $this->location_id ) ?? new WeeklyHours();

		$parts['staff']      = $owner ? $repo->schedule( $owner, $req->from, $req->to, (int) $service['id'], $business, $this->location_id ) : null;
		$parts['bookings']   = $owner ? self::of( $owner, $this->read_bookings( $req->from, $req->to, $timezone, $now_sql, ' AND i.staff_id = %d', array( $owner ) ) ) : array();
		$parts['busy_times'] = $owner ? self::of( $owner, $this->busy_times( $req->from, $req->to, $timezone ) ) : array();
		$parts['rules']      = $this->slot_rules( $service, $owner, $req, $timezone, $now_sql );
		return array( new AvailabilityInput( ...$parts ), $query );
	}

	/**
	 * Only the times of the person who takes the bookings.
	 *
	 * @param int   $id    Their id.
	 * @param array $times Bookings or busy times.
	 * @return array
	 */
	private static function of( int $id, array $times ): array {
		return array_values( array_filter( $times, static fn( $time ): bool => $time->staff_id === $id ) );
	}

	/**
	 * Extra rules from add-ons.
	 *
	 * @param array               $service  Service row.
	 * @param mixed               $person   The person who takes the booking.
	 * @param AvailabilityRequest $req      The request.
	 * @param DateTimeZone        $timezone Location time zone.
	 * @param string              $now_sql  Now, UTC.
	 * @return SlotRule[]
	 */
	protected function slot_rules( array $service, $person, AvailabilityRequest $req, DateTimeZone $timezone, string $now_sql ): array {
		/**
		 * Extra rules for free times. Each SlotRule can change the places of a time, say which
		 * bookings keep the person busy, and allow or refuse a new session. Empty by default:
		 * the times then come from the service, hours, location and bookings alone.
		 *
		 * @param SlotRule[]          $slot_rules  Rules so far.
		 * @param array               $service     Service row.
		 * @param mixed               $person      The person who takes the booking (their id).
		 * @param AvailabilityRequest $req         The request.
		 * @param DateTimeZone        $timezone    Location time zone.
		 * @param int                 $location_id Location, or 0.
		 * @param AvailabilityLoader  $loader      This loader.
		 * @param string              $now_sql     Now, UTC. Holds that ended before it do not count.
		 */
		return (array) apply_filters( 'bookalia_availability_rules', array(), $service, $person, $req, $timezone, $this->location_id, $this, $now_sql );
	}

	/**
	 * How far ahead people can book, from Booking rules.
	 *
	 * @return int Days.
	 */
	public static function max_days_ahead(): int {
		$days = (int) BookingRules::get( 'latest_days' );
		return $days > 0 ? $days : self::DEFAULT_MAX_DAYS_AHEAD;
	}

	/**
	 * The business address, or null when there is none yet.
	 *
	 * @param AvailabilityRequest $req        The request.
	 * @param int                 $service_id Service id.
	 * @return array|null|WP_Error
	 */
	protected function location( AvailabilityRequest $req, int $service_id ) {
		unset( $req, $service_id );
		return $this->row( 'SELECT * FROM %i WHERE id = %d AND status = %s', Schema::table( 'locations' ), \Bookalia\Locations\BusinessPlace::id(), 'active' );
	}

	/**
	 * The length of the visit without extras: the service's own, or the one the booking was made with.
	 *
	 * @param array               $service Service row.
	 * @param AvailabilityRequest $req     The request.
	 * @return int|WP_Error Minutes.
	 */
	protected function length( array $service, AvailabilityRequest $req ) {
		unset( $req );
		return $this->booked_min > 0 ? $this->booked_min : (int) $service['duration_min'];
	}

	/**
	 * Extras that belong to the service, with their length.
	 *
	 * @param int             $service_id Service id.
	 * @param array<int, int> $asked      Extra id => quantity.
	 * @return ExtraChoice[]|WP_Error
	 */
	private function extras( int $service_id, array $asked ) {
		$choices = array();
		foreach ( $asked as $id => $qty ) {
			$had = $this->booked_extras[ (int) $id ] ?? null;
			if ( $had && $had['qty'] === (int) $qty ) {
				$choices[] = new ExtraChoice( $had['min'] ); // As booked, for all of them.
				unset( $asked[ $id ] );
			}
		}
		if ( ! $asked ) {
			return $choices;
		}
		$ids  = array_keys( $asked );
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT e.id, e.duration_min, e.min_qty, e.max_qty FROM %i e INNER JOIN %i l ON l.extra_id = e.id WHERE l.service_id = %d AND ( e.status = %s OR 1 = %d ) AND e.id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders are built from the id count.
				array_merge( array( Schema::table( 'service_extras' ), Schema::table( 'service_extra_services' ), $service_id, 'active', $this->existing ? 1 : 0 ), $ids )
			),
			ARRAY_A
		);

		$found = array();
		foreach ( (array) $rows as $row ) {
			$found[ (int) $row['id'] ] = $row;
		}
		foreach ( $asked as $id => $qty ) {
			$row = $found[ $id ] ?? null;
			$max = $row ? (int) $row['max_qty'] : 0;
			// Less than the least they can add counts as the least.
			$qty = $row ? max( 1, (int) $row['min_qty'], $qty ) : $qty;
			if ( ! $row || ( $max > 0 && $qty > $max ) ) {
				return self::invalid( 'extras', __( 'Check the extras', 'bookalia' ) );
			}
			$choices[] = new ExtraChoice( (int) $row['duration_min'], $qty );
		}
		return $choices;
	}

	/**
	 * A service's own weekly hours. A service with the switch on and no rows is never open.
	 *
	 * @param int $service_id Service.
	 * @return WeeklyHours
	 */
	public function service_hours( int $service_id ): WeeklyHours {
		if ( ! Schema::exists( 'service_hours' ) ) {
			return WeeklyHours::from_array( array() );
		}
		$rows = (array) $this->db->get_results(
			$this->db->prepare( 'SELECT weekday, start_local, end_local FROM %i WHERE service_id = %d ORDER BY weekday, start_local', Schema::table( 'service_hours' ), $service_id ),
			ARRAY_A
		);
		return self::weekly( $rows );
	}

	/**
	 * A service's own days off that touch the dates.
	 *
	 * @param int    $service_id Service.
	 * @param string $from       First local date.
	 * @param string $to         Last local date.
	 * @return array List of array( from, to ).
	 */
	public function service_days_off( int $service_id, string $from, string $to ): array {
		if ( ! Schema::exists( 'service_days_off' ) ) {
			return array();
		}
		$rows = (array) $this->db->get_results(
			$this->db->prepare( 'SELECT date_from, date_to FROM %i WHERE service_id = %d AND date_to >= %s AND date_from <= %s', Schema::table( 'service_days_off' ), $service_id, $from, $to ),
			ARRAY_A
		);
		$out  = array();
		foreach ( $rows as $row ) {
			$out[] = array( (string) $row['date_from'], (string) $row['date_to'] );
		}
		return $out;
	}

	/**
	 * Weekly opening hours of a location. No rows means no limit.
	 *
	 * @param int $location_id Location id.
	 * @return WeeklyHours|null
	 */
	public function opening_hours( int $location_id ): ?WeeklyHours {
		$rows = (array) $this->db->get_results(
			$this->db->prepare( 'SELECT weekday, start_local, end_local FROM %i WHERE location_id = %d ORDER BY weekday, start_local', Schema::table( 'location_hours' ), $location_id ),
			ARRAY_A
		);
		return $rows ? self::weekly( $rows ) : null;
	}

	/**
	 * Bookings that hold time near the dates. A booking held while the customer pays stops
	 * holding at hold_until.
	 *
	 * @param string       $from     First local date.
	 * @param string       $to       Last local date.
	 * @param DateTimeZone $timezone Location time zone.
	 * @param string       $now_sql  Now, UTC. Empty for the real now.
	 * @param string       $and      Fixed SQL after WHERE 1=1, with placeholders.
	 * @param array        $args     Values for $and.
	 * @return ExistingBooking[]
	 */
	protected function read_bookings( string $from, string $to, DateTimeZone $timezone, string $now_sql, string $and = '', array $args = array() ): array {
		$now_sql = '' !== $now_sql ? $now_sql : gmdate( 'Y-m-d H:i:s' );
		// One day either side covers buffers and bookings that cross midnight.
		$start = ( new DateTimeImmutable( $from . ' 00:00', $timezone ) )->modify( '-1 day' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$end   = ( new DateTimeImmutable( $to . ' 00:00', $timezone ) )->modify( '+2 days' )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$frees = Statuses::free();
		$free  = implode( ',', array_fill( 0, count( $frees ), '%s' ) );
		$where = '1=1' . $and;
		/**
		 * Bookings that do not hold time yet, by id. Add-ons can list bookings for a day and
		 * a part of the day whose exact time is not set yet.
		 *
		 * @param int[]  $ids   Booking ids.
		 * @param string $start From, UTC "Y-m-d H:i:s".
		 * @param string $end   To, UTC "Y-m-d H:i:s".
		 * @param int    $except The booking that is changed, or 0.
		 * @param bool   $own    Whether it only checks the time it already has.
		 */
		$skip = array_values( array_filter( array_map( 'intval', (array) apply_filters( 'bookalia_bookings_not_holding', array(), $start, $end, $this->except_booking, $this->own_time ) ) ) );
		if ( $skip ) {
			$where .= ' AND b.id NOT IN (' . implode( ',', array_fill( 0, count( $skip ), '%d' ) ) . ')';
			$args   = array_merge( $args, $skip );
		}

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where and $free are only placeholders.
		$rows = (array) $this->db->get_results(
			$this->db->prepare(
				"SELECT i.staff_id, i.service_id, i.start_utc, i.end_utc, i.people, s.buffer_before_min, s.buffer_after_min, b.place
				FROM %i i INNER JOIN %i b ON b.id = i.booking_id LEFT JOIN %i s ON s.id = i.service_id
				WHERE $where AND b.status NOT IN ($free) AND i.start_utc < %s AND i.end_utc > %s AND b.id <> %d
				AND ( b.hold_until IS NULL OR b.hold_until > %s OR b.status NOT IN ('pending', 'email_wait') )",
				array_merge( array( Schema::table( 'booking_items' ), Schema::table( 'bookings' ), Schema::table( 'services' ) ), $args, $frees, array( $end, $start, $this->except_booking, $now_sql ) )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		$utc = new DateTimeZone( 'UTC' );
		$out = array();
		foreach ( $rows as $row ) {
			$buffers = self::buffers( (int) $row['buffer_before_min'], (int) $row['buffer_after_min'], (int) $row['service_id'], (string) ( $row['place'] ?? '' ) );
			$out[]   = new ExistingBooking(
				(int) $row['staff_id'],
				(int) $row['service_id'],
				new DateTimeImmutable( (string) $row['start_utc'], $utc ),
				new DateTimeImmutable( (string) $row['end_utc'], $utc ),
				max( 1, (int) $row['people'] ),
				$buffers[0],
				$buffers[1]
			);
		}
		/**
		 * More busy time, as bookings that hold time. Add-ons can add more, for example class
		 * sessions an instructor teaches when the class blocks the instructor.
		 *
		 * @param ExistingBooking[] $busy  More bookings that hold time.
		 * @param string            $start From, UTC "Y-m-d H:i:s".
		 * @param string            $end   To, UTC "Y-m-d H:i:s".
		 */
		$more = (array) apply_filters( 'bookalia_staff_busy', array(), $start, $end );
		foreach ( $more as $busy ) {
			if ( $busy instanceof ExistingBooking ) {
				$out[] = $busy;
			}
		}
		return $out;
	}

	/**
	 * Free time before and after a service. Add-ons can add travel time here for visits
	 * at the customer's address.
	 *
	 * @param int    $before     Minutes before.
	 * @param int    $after      Minutes after.
	 * @param int    $service_id Service.
	 * @param string $place      business, online or customer.
	 * @return int[] Before and after.
	 */
	private static function buffers( int $before, int $after, int $service_id, string $place ): array {
		/**
		 * Filter the minutes kept free before and after a service.
		 *
		 * @param int[]  $buffers    Before and after, in minutes.
		 * @param int    $service_id Service.
		 * @param string $place      business, online or customer.
		 */
		$out = (array) apply_filters( 'bookalia_service_buffers', array( $before, $after ), $service_id, $place );
		return array( max( 0, (int) ( $out[0] ?? $before ) ), max( 0, (int) ( $out[1] ?? $after ) ) );
	}

	/**
	 * Busy times from outside calendars, such as Google Calendar, near the dates.
	 *
	 * @param string       $from     First local date.
	 * @param string       $to       Last local date.
	 * @param DateTimeZone $timezone Location time zone.
	 * @return \Bookalia\Domain\Availability\BusyTime[]
	 */
	protected function busy_times( string $from, string $to, DateTimeZone $timezone ): array {
		$start = ( new DateTimeImmutable( $from . ' 00:00', $timezone ) )->modify( '-1 day' );
		$end   = ( new DateTimeImmutable( $to . ' 00:00', $timezone ) )->modify( '+2 days' );
		return Calendars::busy_times( $start, $end );
	}

	/**
	 * One row as an array.
	 *
	 * @param string $sql  Query.
	 * @param mixed  ...$args Values.
	 * @return array|null
	 */
	protected function row( string $sql, ...$args ): ?array {
		$row = $this->db->get_row( $this->db->prepare( $sql, ...$args ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is fixed text from this class.
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Weekly hours from rows with weekday 0 (Monday) to 6, start_local and end_local.
	 *
	 * @param array $rows Rows.
	 * @return WeeklyHours
	 */
	public static function weekly( array $rows ): WeeklyHours {
		$days = array();
		foreach ( $rows as $row ) {
			$weekday = (int) $row['weekday'];
			if ( $weekday < 0 || $weekday > 6 ) {
				continue;
			}
			$days[ $weekday + 1 ][] = array( self::hm( $row['start_local'] ), '23:59:59' === (string) $row['end_local'] ? '24:00' : self::hm( $row['end_local'] ) );
		}
		return WeeklyHours::from_array( $days );
	}

	/**
	 * "09:00:00" to "09:00".
	 *
	 * @param mixed $time Time from the database.
	 * @return string
	 */
	private static function hm( $time ): string {
		return substr( (string) $time, 0, 5 );
	}

	/**
	 * A date, or null for an empty one.
	 *
	 * @param mixed $date Date from the database.
	 * @return string|null
	 */
	private static function date_or_null( $date ): ?string {
		$date = (string) $date;
		return ( '' === $date || '0000-00-00' === $date ) ? null : $date;
	}

	/**
	 * The location time zone, or the business one.
	 *
	 * @param string $name Time zone name.
	 * @return DateTimeZone
	 */
	public static function timezone( string $name ): DateTimeZone {
		if ( '' === $name ) {
			$name = (string) Plugin::instance()->settings()->get( 'general', 'timezone' );
		}
		if ( '' === $name ) {
			// No time zone on the location or in Bookalia: the WordPress site's own, never UTC by mistake.
			$name = self::site_timezone();
		}
		try {
			return new DateTimeZone( '' !== $name ? $name : 'UTC' );
		} catch ( Exception $e ) {
			return new DateTimeZone( 'UTC' );
		}
	}

	/**
	 * The WordPress site's time zone name (a "+10:00" offset when only an offset is set), or "".
	 *
	 * @return string
	 */
	public static function site_timezone(): string {
		return function_exists( 'wp_timezone_string' ) ? (string) wp_timezone_string() : '';
	}

	/**
	 * A 422 error for one field.
	 *
	 * @param string $field   Field.
	 * @param string $message Message people see.
	 * @return WP_Error
	 */
	protected static function invalid( string $field, string $message ): WP_Error {
		return new WP_Error(
			'bookalia_invalid',
			$message,
			array(
				'status' => 422,
				'errors' => array( $field => $message ),
			)
		);
	}
}
