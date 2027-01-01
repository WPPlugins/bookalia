<?php
/**
 * An extra rule for free times.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

// phpcs:disable Generic.CodeAnalysis.UnusedFunctionParameter -- The defaults change nothing; rules override them and use the context.

/**
 * Extension point for the availability engine. Rules come from the
 * `bookalia_availability_rules` filter. Each method gets what the engine worked out so far
 * and returns it unchanged by default, so a rule only overrides what it needs. With no rules,
 * the engine works on the service, hours, location and bookings alone.
 */
abstract class SlotRule {

	/**
	 * Places at one start. 0 closes the time.
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param int               $staff_id The person who takes the booking.
	 * @param int               $start    Start, UTC timestamp.
	 * @param int               $places   Places so far.
	 * @return int
	 */
	public function places( AvailabilityInput $input, int $staff_id, int $start, int $places ): int {
		return $places;
	}

	/**
	 * The most places any time can have.
	 *
	 * @param int $places Most places so far.
	 * @return int
	 */
	public function most( int $places ): int {
		return $places;
	}

	/**
	 * Does an overlapping booking of this person keep them busy?
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param int               $staff_id The person who takes the booking.
	 * @param ExistingBooking   $booking  Their booking.
	 * @return bool
	 */
	public function blocks( AvailabilityInput $input, int $staff_id, ExistingBooking $booking ): bool {
		return true;
	}

	/**
	 * Can a new session start here? Asked last, once every other check passed.
	 *
	 * @param AvailabilityInput $input    Rules and data.
	 * @param int               $staff_id The person who takes the booking.
	 * @param int               $start    Start, UTC timestamp.
	 * @param int               $end      End, UTC timestamp.
	 * @return bool
	 */
	public function allows( AvailabilityInput $input, int $staff_id, int $start, int $end ): bool {
		return true;
	}
}
