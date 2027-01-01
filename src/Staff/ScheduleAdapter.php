<?php
/**
 * Turns saved staff shifts into the availability engine's StaffSchedule.
 *
 * @package Bookalia
 */

namespace Bookalia\Staff;

use Bookalia\Domain\Availability\StaffSchedule;
use Bookalia\Domain\Availability\TimeRange;
use Bookalia\Domain\Availability\WeeklyHours;

defined( 'ABSPATH' ) || exit;

/**
 * Saved shifts and the engine both use local wall-clock times, so nothing is moved
 * between time zones here. Only the shapes change:
 *
 * - weekdays go from 0 (Monday) to 6 (Sunday) in the database, and from 1 to 7 (ISO) in the engine;
 * - "own working hours" off means the business hours apply (or the whole day, when the
 *   business has no hours; the engine still cuts the day to the location's hours);
 * - holidays that repeat every year are copied into each year of the dates asked for;
 * - a special day range becomes one entry per date, with its break cut out;
 * - a special day that is only for some services is a day off for the other services.
 */
final class ScheduleAdapter {

	/**
	 * Build one schedule.
	 *
	 * @param array            $staff          Staff item with id, custom_hours and max_per_day.
	 * @param array            $days           Seven days from StaffRepository::week().
	 * @param array            $days_off       Holidays from StaffRepository::days_off().
	 * @param array            $special_days   Special days from StaffRepository::special_days().
	 * @param string           $from_date      First local date that will be asked for.
	 * @param string           $to_date        Last local date that will be asked for.
	 * @param int              $service_id     Service being booked, or 0 for any.
	 * @param WeeklyHours|null $business_hours Business hours for staff without their own hours.
	 * @return StaffSchedule
	 */
	public static function to_schedule( array $staff, array $days, array $days_off, array $special_days, string $from_date, string $to_date, int $service_id = 0, ?WeeklyHours $business_hours = null ): StaffSchedule {
		$hours  = new WeeklyHours();
		$breaks = new WeeklyHours();
		if ( ! empty( $staff['custom_hours'] ) ) {
			foreach ( $days as $day ) {
				if ( empty( $day['on'] ) ) {
					continue;
				}
				$iso   = (int) $day['weekday'] + 1;
				$hours = $hours->with( $iso, TimeRange::from_strings( $day['start'], $day['end'] ) );
				foreach ( $day['breaks'] as $brk ) {
					$breaks = $breaks->with( $iso, TimeRange::from_strings( $brk['start'], $brk['end'] ) );
				}
			}
		} elseif ( $business_hours ) {
			$hours = $business_hours;
		} else {
			for ( $iso = 1; $iso <= 7; $iso++ ) {
				$hours = $hours->with( $iso, new TimeRange( 0, 1440 ) );
			}
		}

		return new StaffSchedule(
			(int) $staff['id'],
			$hours,
			$breaks,
			self::days_off( $days_off, $from_date, $to_date ),
			self::special_days( $special_days, $from_date, $to_date, $service_id ),
			(int) ( $staff['max_per_day'] ?? 0 )
		);
	}

	/**
	 * Holidays as array( from, to ) pairs. A holiday that repeats every year is copied into
	 * every year from the year before $from_date (for ranges over New Year) to $to_date's year.
	 *
	 * @param array  $days_off  Holidays.
	 * @param string $from_date First local date.
	 * @param string $to_date   Last local date.
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function days_off( array $days_off, string $from_date, string $to_date ): array {
		$out = array();
		foreach ( $days_off as $off ) {
			if ( empty( $off['repeat'] ) ) {
				$out[] = array( (string) $off['from'], (string) $off['to'] );
				continue;
			}
			$base = (int) substr( (string) $off['from'], 0, 4 );
			$last = (int) substr( $to_date, 0, 4 );
			for ( $year = (int) substr( $from_date, 0, 4 ) - 1; $year <= $last; $year++ ) {
				if ( $year < $base ) {
					continue;
				}
				$shift = $year - $base;
				$from  = self::shift_years( (string) $off['from'], $shift );
				$to    = self::shift_years( (string) $off['to'], $shift );
				if ( $to >= $from_date && $from <= $to_date ) {
					$out[] = array( $from, $to );
				}
			}
		}
		return $out;
	}

	/**
	 * Special days as date => working ranges, only for dates between $from_date and $to_date.
	 *
	 * @param array  $special_days Special days.
	 * @param string $from_date    First local date.
	 * @param string $to_date      Last local date.
	 * @param int    $service_id   Service being booked, or 0 for any.
	 * @return array<string, TimeRange[]>
	 */
	public static function special_days( array $special_days, string $from_date, string $to_date, int $service_id = 0 ): array {
		$out = array();
		foreach ( $special_days as $day ) {
			$ranges = array();
			$closed = ! empty( $day['is_off'] ) || '' === (string) $day['start'] || '' === (string) $day['end']
				|| ( $service_id > 0 && empty( $day['all_services'] ) && ! in_array( $service_id, array_map( 'intval', (array) $day['service_ids'] ), true ) );
			if ( ! $closed ) {
				$work   = TimeRange::from_strings( $day['start'], $day['end'] );
				$ranges = array( $work );
				if ( ! empty( $day['break'] ) && '' !== (string) $day['break_start'] ) {
					$brk    = TimeRange::from_strings( $day['break_start'], $day['break_end'] );
					$ranges = array();
					if ( $brk->start_min > $work->start_min ) {
						$ranges[] = new TimeRange( $work->start_min, $brk->start_min );
					}
					if ( $brk->end_min < $work->end_min ) {
						$ranges[] = new TimeRange( $brk->end_min, $work->end_min );
					}
				}
			}
			$date = max( (string) $day['from'], $from_date );
			$last = min( (string) ( $day['to'] ? $day['to'] : $day['from'] ), $to_date );
			while ( $date <= $last ) {
				$out[ $date ] = $ranges;
				$date         = StaffValidator::add_days( $date, 1 );
			}
		}
		ksort( $out );
		return $out;
	}

	/**
	 * A date moved by whole years. 29 February becomes 28 February in other years.
	 *
	 * @param string $date  Date "Y-m-d".
	 * @param int    $years Years to add.
	 * @return string
	 */
	private static function shift_years( string $date, int $years ): string {
		$year  = (int) substr( $date, 0, 4 ) + $years;
		$month = (int) substr( $date, 5, 2 );
		$day   = (int) substr( $date, 8, 2 );
		if ( 2 === $month && 29 === $day && ! checkdate( 2, 29, $year ) ) {
			$day = 28;
		}
		return sprintf( '%04d-%02d-%02d', $year, $month, $day );
	}
}
