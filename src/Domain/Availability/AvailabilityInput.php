<?php
/**
 * Everything the engine needs to know.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Plain data, loaded by the caller. The engine never reads the database.
 */
class AvailabilityInput {

	/**
	 * "Now" in UTC.
	 *
	 * @var DateTimeImmutable
	 */
	public readonly DateTimeImmutable $now;

	/**
	 * Extra rules.
	 *
	 * @var SlotRule[]
	 */
	public readonly array $rules;

	/**
	 * Make the input.
	 *
	 * @param ServiceRules       $service       The service to book.
	 * @param LocationRules      $location      Where.
	 * @param StaffSchedule|null $staff        Hours of the person who takes the booking, or null when
	 *                                         they do not do this service.
	 * @param DateTimeImmutable  $now           The current time.
	 * @param ExistingBooking[]  $bookings      Bookings that hold time near the dates.
	 * @param BusyTime[]         $busy_times    Busy times from outside calendars.
	 * @param int                $step_min      Time slot steps, in minutes.
	 * @param bool               $step_from_open Count the steps from when each open range starts
	 *                                           (used when the step is the booking length).
	 * @param bool               $shared_capacity Group services: overlapping bookings share the places.
	 * @param bool               $extras_past_hours Extras may run past the end of the working hours:
	 *                                           only the service's own length must fit (they still block).
	 * @param SlotRule[]         $rules         Extra rules from the bookalia_availability_rules filter.
	 */
	public function __construct(
		public readonly ServiceRules $service,
		public readonly LocationRules $location,
		public readonly ?StaffSchedule $staff,
		DateTimeImmutable $now,
		public readonly array $bookings = array(),
		public readonly array $busy_times = array(),
		public readonly int $step_min = 15,
		public readonly bool $step_from_open = false,
		public readonly bool $shared_capacity = false,
		public readonly bool $extras_past_hours = false,
		array $rules = array()
	) {
		$this->now   = $now->setTimezone( new DateTimeZone( 'UTC' ) );
		$this->rules = array_values(
			array_filter(
				$rules,
				static function ( $rule ): bool {
					return $rule instanceof SlotRule;
				}
			)
		);
	}
}
