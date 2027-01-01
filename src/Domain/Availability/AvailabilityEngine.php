<?php
/**
 * The availability engine.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Free time = the person's hours (or a special day), minus days off and breaks, inside location hours,
 * minus bookings with their buffers and busy times, inside the booking window, within the limits
 * per day and the group size. Extra rules (SlotRule) from the caller can change the places of a
 * time, which bookings keep the person busy, and which new sessions are allowed.
 *
 * The person's and the location's hours are local wall-clock times. They are turned into UTC one day at a time
 * with the location time zone, so daylight saving never moves them. All clash checks use UTC
 * timestamps. A local time that does not exist (clocks jump forward) is skipped, and a local time
 * that happens twice (clocks go back) is used once, as PHP reads it.
 */
class AvailabilityEngine {

	/**
	 * Bookings per local day: sessions of the person and of each service.
	 *
	 * @var array<string, array{person: int, service: array<int, int>}>
	 */
	private array $day_stats = array();

	/**
	 * Free times for the query, in time order.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @param SlotQuery         $query What is wanted.
	 * @return Slot[]
	 */
	public function find( AvailabilityInput $input, SlotQuery $query ): array {
		$length = $query->length_min( $input->service );
		if ( null === $input->staff || ! $this->query_fits( $input, $query, $length ) ) {
			return array();
		}
		$this->day_stats = $this->day_stats( $input );
		$step            = max( 1, $input->step_min );
		$slots           = array();
		foreach ( $this->days( $input, $query ) as $day ) {
			$plan   = $this->person_day( $input, $input->staff, $day );
			$starts = $this->candidates( $input, $plan, $day, $step );
			sort( $starts );
			foreach ( $starts as $start ) {
				$spots = $this->spots_left( $input, $query, $input->staff, $plan, $day, $start, $length );
				if ( null !== $spots ) {
					$slots[] = $this->make_slot( $input, $input->staff->staff_id, $start, $length, $spots );
				}
			}
		}
		return $slots;
	}

	/**
	 * The local dates asked for that can be booked, in order.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @param SlotQuery         $query What is wanted.
	 * @return string[]
	 */
	private function days( AvailabilityInput $input, SlotQuery $query ): array {
		$utc  = new DateTimeZone( 'UTC' );
		$date = new DateTimeImmutable( $query->from_date, $utc );
		$last = new DateTimeImmutable( $query->to_date, $utc );
		$out  = array();
		while ( $date <= $last ) {
			$day  = $date->format( 'Y-m-d' );
			$date = $date->modify( '+1 day' );
			if ( $this->date_in_window( $input, $day ) ) {
				$out[] = $day;
			}
		}
		return $out;
	}

	/**
	 * Places at one start: the service's places, as the extra rules see them.
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param int               $staff_id The person who takes the booking.
	 * @param int               $start    Start, UTC timestamp.
	 * @return int
	 */
	public function places_at( AvailabilityInput $input, int $staff_id, int $start ): int {
		$places = $input->service->capacity;
		if ( array() === $input->rules ) {
			return $places;
		}
		foreach ( $input->rules as $rule ) {
			$places = $rule->places( $input, $staff_id, $start, $places );
		}
		return max( 0, $places );
	}

	/**
	 * The most places any time of the service can have.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @return int
	 */
	protected function most_places( AvailabilityInput $input ): int {
		$normal = $input->service->capacity;
		$most   = $normal;
		foreach ( $input->rules as $rule ) {
			$most = $rule->most( $most );
		}
		return max( $normal, $most );
	}

	/**
	 * Group service: some time has more than one place, so people share a session.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @return bool
	 */
	protected function is_group( AvailabilityInput $input ): bool {
		return $this->most_places( $input ) > 1;
	}

	/**
	 * Every start on the step grid inside working hours, free or not, by local date. The
	 * website form can show the taken ones greyed out. Past times and times inside the
	 * notice are left out, the same as for free times.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @param SlotQuery         $query What is wanted.
	 * @return array<string, int[]> Local date => UTC timestamps, in time order.
	 */
	public function grid( AvailabilityInput $input, SlotQuery $query ): array {
		$length = $query->length_min( $input->service );
		if ( null === $input->staff || ! $this->query_fits( $input, $query, $length ) ) {
			return array();
		}
		$step   = max( 1, $input->step_min );
		$after  = $input->now->getTimestamp() + $input->service->min_notice_min * 60;
		$starts = array();
		foreach ( $this->days( $input, $query ) as $day ) {
			$found = array();
			$plan  = $this->person_day( $input, $input->staff, $day );
			foreach ( $this->candidates( $input, $plan, $day, $step ) as $start ) {
				// A time with 0 places is closed: it does not show at all, not even greyed out.
				if ( $start >= $after && $this->inside_open( $plan, $start, $this->fit_end( $input, $query, $start, $length ) ) && $this->places_at( $input, $input->staff->staff_id, $start ) > 0 ) {
					$found[] = $start;
				}
			}
			if ( $found ) {
				sort( $found );
				$starts[ $day ] = $found;
			}
		}
		return $starts;
	}

	/**
	 * Is this exact start still free? Used again just before a booking is saved.
	 * The time does not need to be on the step grid.
	 *
	 * @param AvailabilityInput $input     Rules and data.
	 * @param SlotQuery         $query     Duration and extras. Dates are not used.
	 * @param DateTimeImmutable $start_utc Start to check.
	 * @return bool
	 */
	public function is_free( AvailabilityInput $input, SlotQuery $query, DateTimeImmutable $start_utc ): bool {
		$length = $query->length_min( $input->service );
		$day    = $start_utc->setTimezone( $input->location->timezone )->format( 'Y-m-d' );
		if ( null === $input->staff || ! $this->query_fits( $input, $query, $length ) || ! $this->date_in_window( $input, $day ) ) {
			return false;
		}
		$this->day_stats = $this->day_stats( $input );
		$plan            = $this->person_day( $input, $input->staff, $day );
		return null !== $this->spots_left( $input, $query, $input->staff, $plan, $day, $start_utc->getTimestamp(), $length );
	}

	/**
	 * Checks that do not depend on the time.
	 *
	 * @param AvailabilityInput $input  Rules and data.
	 * @param SlotQuery         $query  What is wanted.
	 * @param int               $length Minutes.
	 * @return bool
	 */
	protected function query_fits( AvailabilityInput $input, SlotQuery $query, int $length ): bool {
		return $length > 0 && $this->has_room( $query, $this->most_places( $input ) );
	}

	/**
	 * Is the local date inside the service dates and how far ahead, and not in the past?
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @param string            $day   Local date.
	 * @return bool
	 */
	private function date_in_window( AvailabilityInput $input, string $day ): bool {
		$service = $input->service;
		$today   = $input->now->setTimezone( $input->location->timezone )->format( 'Y-m-d' );
		if ( $day < $today ) {
			return false;
		}
		if ( null !== $service->available_from && $day < $service->available_from ) {
			return false;
		}
		if ( null !== $service->available_to && $day > $service->available_to ) {
			return false;
		}
		if ( $service->max_days_ahead > 0 ) {
			$latest = ( new DateTimeImmutable( $today, new DateTimeZone( 'UTC' ) ) )->modify( '+' . $service->max_days_ahead . ' days' )->format( 'Y-m-d' );
			if ( $day > $latest ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The person's day: open ranges (local and UTC) and breaks (UTC).
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param StaffSchedule     $schedule The person's hours.
	 * @param string            $day      Local date.
	 * @return array{open: array<int, array{0: TimeRange, 1: int, 2: int}>, breaks: array<int, array{0: int, 1: int}>}
	 */
	protected function person_day( AvailabilityInput $input, StaffSchedule $schedule, string $day ): array {
		$weekday  = (int) ( new DateTimeImmutable( $day, new DateTimeZone( 'UTC' ) ) )->format( 'N' );
		$location = $input->location;
		$ranges   = $schedule->working_ranges( $day, $weekday );
		if ( null !== $location->opening_hours ) {
			$ranges = TimeRange::intersect( $ranges, $location->opening_hours->ranges_for( $weekday ) );
		}
		// A service with its own hours is only bookable inside them, and never on its days off.
		if ( $input->service->is_off( $day ) ) {
			$ranges = array();
		} elseif ( null !== $input->service->hours ) {
			$ranges = TimeRange::intersect( $ranges, $input->service->hours->ranges_for( $weekday ) );
		}
		$plan = array(
			'open'   => array(),
			'breaks' => array(),
		);
		foreach ( $ranges as $range ) {
			$plan['open'][] = array( $range, $this->local_ts( $location->timezone, $day, $range->start_min ), $this->local_ts( $location->timezone, $day, $range->end_min ) );
		}
		foreach ( $schedule->break_ranges( $day, $weekday ) as $range ) {
			$plan['breaks'][] = array( $this->local_ts( $location->timezone, $day, $range->start_min ), $this->local_ts( $location->timezone, $day, $range->end_min ) );
		}
		return $plan;
	}

	/**
	 * Start times on the step grid inside the open ranges, as UTC timestamps.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @param array             $plan  The day from person_day().
	 * @param string            $day   Local date.
	 * @param int               $step  Minutes between starts.
	 * @return int[]
	 */
	private function candidates( AvailabilityInput $input, array $plan, string $day, int $step ): array {
		$out = array();
		foreach ( $plan['open'] as $open ) {
			$range = $open[0];
			$first = $input->step_from_open ? $range->start_min : (int) ( ceil( $range->start_min / $step ) * $step );
			for ( $minute = $first; $minute < $range->end_min; $minute += $step ) {
				$start = $this->existing_local_ts( $input->location->timezone, $day, $minute );
				if ( null !== $start ) {
					$out[ $start ] = $start;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Places left at one start, or null when it is not free.
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param SlotQuery         $query    What is wanted.
	 * @param StaffSchedule     $schedule The person's hours.
	 * @param array             $plan     The day from person_day().
	 * @param string            $day      Local date.
	 * @param int               $start    Start, UTC timestamp.
	 * @param int               $length   Minutes.
	 * @return int|null
	 */
	private function spots_left( AvailabilityInput $input, SlotQuery $query, StaffSchedule $schedule, array $plan, string $day, int $start, int $length ): ?int {
		$service = $input->service;
		$end     = $start + $length * 60;
		if ( $start < $input->now->getTimestamp() + $service->min_notice_min * 60 ) {
			return null;
		}
		if ( ! $this->inside_open( $plan, $start, $this->fit_end( $input, $query, $start, $length ) ) ) {
			return null;
		}
		$places = $this->places_at( $input, $schedule->staff_id, $start );
		if ( $places < 1 ) {
			return null;
		}
		$group = $this->is_group( $input );

		// The new booking with its free time before and clean up time after.
		$from = $start - $service->buffer_before_min * 60;
		$to   = $end + $service->buffer_after_min * 60;
		// A break blocks the free time and clean up time too, unless they may run past the hours
		// (Booking rules): then only the service's own time must stay out of the break.
		$break_from = $input->extras_past_hours ? $start : $from;
		$break_to   = $input->extras_past_hours ? $this->fit_end( $input, $query, $start, $length ) : $to;
		foreach ( $plan['breaks'] as $break ) {
			if ( $this->overlaps( $break_from, $break_to, $break[0], $break[1] ) ) {
				return null;
			}
		}
		foreach ( $input->busy_times as $busy ) {
			if ( $this->overlaps( $from, $to, $busy->start_utc->getTimestamp(), $busy->end_utc->getTimestamp() ) ) {
				return null;
			}
		}

		$people  = 0;
		$joining = false;
		foreach ( $input->bookings as $booking ) {
			$booking_start = $booking->start_utc->getTimestamp();
			$same_service  = $group && $booking->service_id === $service->id;
			if ( $same_service && $booking_start === $start ) {
				$joining = true;
				$people += $booking->people;
				continue;
			}
			// Shared places: an overlapping session of the same group service uses some of them.
			if ( $same_service && $input->shared_capacity && $this->overlaps( $start, $end, $booking_start, $booking->end_utc->getTimestamp() ) ) {
				$people += $booking->people;
				continue;
			}
			// An extra rule can say this booking does not keep the person busy.
			if ( ! $this->holds( $input, $schedule->staff_id, $booking ) ) {
				continue;
			}
			$booking_from = $booking_start - $booking->buffer_before_min * 60;
			$booking_to   = $booking->end_utc->getTimestamp() + $booking->buffer_after_min * 60;
			if ( $this->overlaps( $from, $to, $booking_from, $booking_to ) ) {
				return null;
			}
		}
		if ( ! $this->allowed( $input, $start, $from, $to ) ) {
			return null;
		}
		$spots = $places - $people;
		if ( ! $this->has_room( $query, $spots ) ) {
			return null;
		}

		// Joining a session that already exists is not a new booking and needs no new checks.
		if ( ! $joining ) {
			$stats = $this->day_stats[ $day ] ?? array();
			if ( $schedule->max_per_day > 0 && ( $stats['person'] ?? 0 ) >= $schedule->max_per_day ) {
				return null;
			}
			if ( $service->max_per_day > 0 && ( $stats['service'][ $service->id ] ?? 0 ) >= $service->max_per_day ) {
				return null;
			}
			foreach ( $input->rules as $rule ) {
				if ( ! $rule->allows( $input, $schedule->staff_id, $start, $end ) ) {
					return null;
				}
			}
		}
		return $spots;
	}

	/**
	 * Whether there is room for the booking.
	 *
	 * @param SlotQuery $query What is wanted.
	 * @param int       $spots Places left.
	 * @return bool
	 */
	protected function has_room( SlotQuery $query, int $spots ): bool {
		unset( $query );
		return $spots > 0;
	}

	/**
	 * One last check of a time that is free. Engines that extend this one can say no.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @param int               $start Start timestamp.
	 * @param int               $from  Start with free time before.
	 * @param int               $to    End with clean up time after.
	 * @return bool
	 */
	protected function allowed( AvailabilityInput $input, int $start, int $from, int $to ): bool {
		unset( $input, $start, $from, $to );
		return true;
	}

	/**
	 * The end that must fit inside the working hours. Normally the whole length with the extras;
	 * with "Extras can run past closing" (Booking rules) only the service's own length. Buffers
	 * never need to fit. Everything still blocks the time and breaks.
	 *
	 * @param AvailabilityInput $input  Rules and data.
	 * @param SlotQuery         $query  What is wanted.
	 * @param int               $start  Start timestamp.
	 * @param int               $length Whole length in minutes.
	 * @return int
	 */
	private function fit_end( AvailabilityInput $input, SlotQuery $query, int $start, int $length ): int {
		if ( ! $input->extras_past_hours ) {
			return $start + $length * 60;
		}
		$own = $query->duration_min ?? $input->service->duration_min;
		return $start + min( $length, max( 1, $own ) ) * 60;
	}

	/**
	 * Does [start, end] sit inside one open range?
	 *
	 * @param array $plan  The day.
	 * @param int   $start Start timestamp.
	 * @param int   $end   End timestamp.
	 * @return bool
	 */
	private function inside_open( array $plan, int $start, int $end ): bool {
		foreach ( $plan['open'] as $open ) {
			if ( $start >= $open[1] && $end <= $open[2] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Does an overlapping booking keep the person busy? Yes, unless an extra rule
	 * says no.
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param int               $staff_id The person who takes the booking.
	 * @param ExistingBooking   $booking  Their booking.
	 * @return bool
	 */
	protected function holds( AvailabilityInput $input, int $staff_id, ExistingBooking $booking ): bool {
		foreach ( $input->rules as $rule ) {
			if ( ! $rule->blocks( $input, $staff_id, $booking ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Count bookings per local day. A group session counts once.
	 *
	 * @param AvailabilityInput $input Rules and data.
	 * @return array<string, array{person: int, service: array<int, int>}>
	 */
	protected function day_stats( AvailabilityInput $input ): array {
		$stats = array();
		$seen  = array();
		foreach ( $input->bookings as $booking ) {
			$key = $booking->service_id . '|' . $booking->start_utc->getTimestamp();
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$day          = $booking->start_utc->setTimezone( $input->location->timezone )->format( 'Y-m-d' );

			$stats[ $day ]['person'] = ( $stats[ $day ]['person'] ?? 0 ) + 1;

			$stats[ $day ]['service'][ $booking->service_id ] = ( $stats[ $day ]['service'][ $booking->service_id ] ?? 0 ) + 1;
		}
		return $stats;
	}

	/**
	 * Build a slot.
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param int               $staff_id The person who takes the booking.
	 * @param int               $start    Start timestamp.
	 * @param int               $length   Minutes.
	 * @param int               $spots    Places left.
	 * @return Slot
	 */
	private function make_slot( AvailabilityInput $input, int $staff_id, int $start, int $length, int $spots ): Slot {
		$start_utc = ( new DateTimeImmutable( '@' . $start ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		return new Slot(
			$start_utc,
			$start_utc->modify( '+' . $length . ' minutes' ),
			$start_utc->setTimezone( $input->location->timezone ),
			$staff_id,
			$spots,
			$this->places_at( $input, $staff_id, $start )
		);
	}

	/**
	 * Do two time spans overlap? Touching is fine.
	 *
	 * @param int $a_start First start.
	 * @param int $a_end   First end.
	 * @param int $b_start Second start.
	 * @param int $b_end   Second end.
	 * @return bool
	 */
	protected function overlaps( int $a_start, int $a_end, int $b_start, int $b_end ): bool {
		return $a_start < $b_end && $b_start < $a_end;
	}

	/**
	 * A local wall-clock time as a UTC timestamp. 1440 is midnight at the end of the day.
	 *
	 * @param DateTimeZone $zone   Location time zone.
	 * @param string       $day    Local date.
	 * @param int          $minute Minutes from midnight.
	 * @return int
	 */
	private function local_ts( DateTimeZone $zone, string $day, int $minute ): int {
		$midnight = new DateTimeImmutable( $day . ' 00:00', $zone );
		if ( $minute >= 1440 ) {
			return $midnight->modify( '+1 day' )->setTime( 0, 0 )->getTimestamp();
		}
		return $midnight->setTime( intdiv( $minute, 60 ), $minute % 60 )->getTimestamp();
	}

	/**
	 * Like local_ts(), but null when that local time does not exist that day.
	 *
	 * @param DateTimeZone $zone   Location time zone.
	 * @param string       $day    Local date.
	 * @param int          $minute Minutes from midnight.
	 * @return int|null
	 */
	private function existing_local_ts( DateTimeZone $zone, string $day, int $minute ): ?int {
		$text  = sprintf( '%s %02d:%02d', $day, intdiv( $minute, 60 ), $minute % 60 );
		$local = new DateTimeImmutable( $text, $zone );
		return $local->format( 'Y-m-d H:i' ) === $text ? $local->getTimestamp() : null;
	}
}
