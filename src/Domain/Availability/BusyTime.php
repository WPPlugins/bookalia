<?php
/**
 * A time a staff member is busy outside Bookalia.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;

/**
 * For example an event in the staff member's Google Calendar.
 */
final class BusyTime {

	/**
	 * Make a busy time.
	 *
	 * @param int               $staff_id  Staff id.
	 * @param DateTimeImmutable $start_utc Start.
	 * @param DateTimeImmutable $end_utc   End.
	 */
	public function __construct(
		public readonly int $staff_id,
		public readonly DateTimeImmutable $start_utc,
		public readonly DateTimeImmutable $end_utc
	) {
	}
}
