<?php
/**
 * A calendar with its own rules for which bookings it keeps.
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

defined( 'ABSPATH' ) || exit;

/**
 * Calendars::sync_booking() hands the whole decision to a provider that has this, instead of
 * pushing every booking that holds time and removing the rest.
 */
interface SyncsBookings {

	/**
	 * Add, change, mark or remove a booking's event.
	 *
	 * @param int        $id      Booking id.
	 * @param array|null $booking The booking, or null when it is gone.
	 * @return true|\WP_Error
	 */
	public function sync( int $id, ?array $booking );
}
