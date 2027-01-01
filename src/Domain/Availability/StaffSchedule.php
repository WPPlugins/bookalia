<?php
/**
 * When one staff member works.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

/**
 * All times are local wall-clock times in the location time zone. Dates are "Y-m-d".
 */
final class StaffSchedule {

	/**
	 * Make a schedule.
	 *
	 * @param int                                     $staff_id     Staff id.
	 * @param WeeklyHours                             $hours        Working hours.
	 * @param WeeklyHours                             $breaks       Weekly breaks.
	 * @param array<int, array{0: string, 1: string}> $days_off List of array( from date, to date ), both included.
	 * @param array<string, TimeRange[]>              $special_days Date => ranges. An empty list means the day is off.
	 * @param int                                     $max_per_day  Most bookings in one day, 0 for no limit.
	 */
	public function __construct(
		public readonly int $staff_id,
		public readonly WeeklyHours $hours,
		public readonly WeeklyHours $breaks = new WeeklyHours(),
		public readonly array $days_off = array(),
		public readonly array $special_days = array(),
		public readonly int $max_per_day = 0
	) {
	}

	/**
	 * Make a schedule from simple arrays.
	 *
	 * @param int              $staff_id     Staff id.
	 * @param WeeklyHours      $hours        Working hours.
	 * @param WeeklyHours|null $breaks       Weekly breaks.
	 * @param array            $days_off     List of array( from date, to date ).
	 * @param array            $special_days Date => list of array( from, to ). Empty list means off.
	 * @param int              $max_per_day  Most bookings in one day, 0 for no limit.
	 * @return self
	 */
	public static function from_array( int $staff_id, WeeklyHours $hours, ?WeeklyHours $breaks = null, array $days_off = array(), array $special_days = array(), int $max_per_day = 0 ): self {
		$special = array();
		foreach ( $special_days as $date => $ranges ) {
			$special[ (string) $date ] = array_map(
				static function ( array $range ): TimeRange {
					return TimeRange::from_strings( $range[0], $range[1] );
				},
				$ranges
			);
		}
		return new self( $staff_id, $hours, $breaks ?? new WeeklyHours(), $days_off, $special, $max_per_day );
	}

	/**
	 * Is this date a day off?
	 *
	 * @param string $date Local date.
	 * @return bool
	 */
	public function is_day_off( string $date ): bool {
		foreach ( $this->days_off as $range ) {
			if ( $date >= $range[0] && $date <= $range[1] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Working ranges on a date, before the opening hours and bookings.
	 * A special day replaces the weekly hours and breaks. A day off wins over everything.
	 *
	 * @param string $date    Local date.
	 * @param int    $weekday ISO weekday of that date.
	 * @return TimeRange[]
	 */
	public function working_ranges( string $date, int $weekday ): array {
		if ( $this->is_day_off( $date ) ) {
			return array();
		}
		if ( array_key_exists( $date, $this->special_days ) ) {
			return TimeRange::merge( $this->special_days[ $date ] );
		}
		return $this->hours->ranges_for( $weekday );
	}

	/**
	 * Breaks on a date. None on a special day.
	 *
	 * @param string $date    Local date.
	 * @param int    $weekday ISO weekday of that date.
	 * @return TimeRange[]
	 */
	public function break_ranges( string $date, int $weekday ): array {
		if ( array_key_exists( $date, $this->special_days ) ) {
			return array();
		}
		return $this->breaks->ranges_for( $weekday );
	}
}
