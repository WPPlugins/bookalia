<?php
/**
 * A booking that already takes time.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;

/**
 * One booking item. Pass only bookings that hold time (not cancelled ones).
 */
final class ExistingBooking {

	/**
	 * Make a booking.
	 *
	 * @param int               $staff_id          Staff id.
	 * @param int               $service_id        Service id.
	 * @param DateTimeImmutable $start_utc         Start.
	 * @param DateTimeImmutable $end_utc           End.
	 * @param int               $people            People in it.
	 * @param int               $buffer_before_min Its own free time before.
	 * @param int               $buffer_after_min  Its own clean up time after.
	 */
	public function __construct(
		public readonly int $staff_id,
		public readonly int $service_id,
		public readonly DateTimeImmutable $start_utc,
		public readonly DateTimeImmutable $end_utc,
		public readonly int $people = 1,
		public readonly int $buffer_before_min = 0,
		public readonly int $buffer_after_min = 0
	) {
	}
}
