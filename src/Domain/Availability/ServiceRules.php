<?php
/**
 * The booking rules of one service.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

/**
 * Lengths are minutes. 0 means "no limit" for the limits.
 */
final class ServiceRules {

	/**
	 * Make service rules.
	 *
	 * @param int              $id                Service id.
	 * @param int              $duration_min      Normal length.
	 * @param int              $buffer_before_min Free time before.
	 * @param int              $buffer_after_min  Clean up time after.
	 * @param int              $capacity          People at the same time.
	 * @param int              $min_notice_min    Earliest booking, in minutes from now.
	 * @param int              $max_days_ahead    Latest booking, in days from today. 0 for no limit.
	 * @param string|null      $available_from    First date it can be booked for.
	 * @param string|null      $available_to      Last date it can be booked for.
	 * @param int              $max_per_day       Most bookings in one day. 0 for no limit.
	 * @param WeeklyHours|null $hours        Its own weekly hours, or null to follow the person and place only.
	 * @param array            $days_off          Its own days off: list of array( from Y-m-d, to Y-m-d ).
	 */
	public function __construct(
		public readonly int $id,
		public readonly int $duration_min,
		public readonly int $buffer_before_min = 0,
		public readonly int $buffer_after_min = 0,
		public readonly int $capacity = 1,
		public readonly int $min_notice_min = 0,
		public readonly int $max_days_ahead = 0,
		public readonly ?string $available_from = null,
		public readonly ?string $available_to = null,
		public readonly int $max_per_day = 0,
		public readonly ?WeeklyHours $hours = null,
		public readonly array $days_off = array()
	) {
	}

	/**
	 * Is the service off on this local date (its own days off)?
	 *
	 * @param string $day Local date, Y-m-d.
	 * @return bool
	 */
	public function is_off( string $day ): bool {
		foreach ( $this->days_off as $range ) {
			if ( $day >= (string) $range[0] && $day <= (string) $range[1] ) {
				return true;
			}
		}
		return false;
	}
}
