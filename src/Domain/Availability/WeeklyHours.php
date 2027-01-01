<?php
/**
 * Hours for each day of the week.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

/**
 * Weekdays are ISO numbers: 1 is Monday, 7 is Sunday.
 */
final class WeeklyHours {

	/**
	 * Weekday => ranges.
	 *
	 * @var array<int, TimeRange[]>
	 */
	private array $days = array();

	/**
	 * Make weekly hours from a simple array.
	 *
	 * @param array $days Weekday => list of array( from, to ).
	 * @return self
	 */
	public static function from_array( array $days ): self {
		$hours = new self();
		foreach ( $days as $weekday => $ranges ) {
			foreach ( $ranges as $range ) {
				$hours = $hours->with( (int) $weekday, TimeRange::from_strings( $range[0], $range[1] ) );
			}
		}
		return $hours;
	}

	/**
	 * A copy with one more range.
	 *
	 * @param int       $weekday ISO weekday, 1 to 7.
	 * @param TimeRange $range   Local range.
	 * @return self
	 */
	public function with( int $weekday, TimeRange $range ): self {
		$copy                     = clone $this;
		$copy->days[ $weekday ][] = $range;
		return $copy;
	}

	/**
	 * Ranges on a weekday.
	 *
	 * @param int $weekday ISO weekday, 1 to 7.
	 * @return TimeRange[] Merged and sorted.
	 */
	public function ranges_for( int $weekday ): array {
		return TimeRange::merge( $this->days[ $weekday ] ?? array() );
	}
}
