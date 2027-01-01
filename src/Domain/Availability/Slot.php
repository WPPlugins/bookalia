<?php
/**
 * One free time.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;

/**
 * Start and end in UTC, plus the start in the location time zone for display.
 */
class Slot {

	/**
	 * Make a slot.
	 *
	 * @param DateTimeImmutable $start_utc      Start in UTC.
	 * @param DateTimeImmutable $end_utc        End in UTC, without buffers.
	 * @param DateTimeImmutable $local_start    Start in the location time zone.
	 * @param int               $staff_id       The person who takes the booking.
	 * @param int               $spots_left     Places left.
	 * @param int               $capacity       Places at this time (0 when not known).
	 */
	public function __construct(
		public readonly DateTimeImmutable $start_utc,
		public readonly DateTimeImmutable $end_utc,
		public readonly DateTimeImmutable $local_start,
		public readonly int $staff_id,
		public readonly int $spots_left,
		public readonly int $capacity = 0
	) {
	}

	/**
	 * Local date, "2026-10-19".
	 *
	 * @return string
	 */
	public function local_date(): string {
		return $this->local_start->format( 'Y-m-d' );
	}

	/**
	 * Local 24 hour time, "09:30". The booking form formats it for people.
	 *
	 * @return string
	 */
	public function local_time(): string {
		return $this->local_start->format( 'H:i' );
	}

	/**
	 * The slot for the REST API.
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'time'       => $this->local_time(),
			'start'      => $this->start_utc->format( \DateTimeInterface::ATOM ),
			'end'        => $this->end_utc->format( \DateTimeInterface::ATOM ),
			'staff_id'   => $this->staff_id,
			'spots_left' => $this->spots_left,
			'capacity'   => $this->capacity,
		);
	}
}
