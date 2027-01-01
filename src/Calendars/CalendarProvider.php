<?php
/**
 * An outside calendar that Bookalia syncs with.
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Google Calendar for the owner is built in. Add-ons can add more calendar services
 * with the bookalia_calendar_providers filter.
 */
interface CalendarProvider {

	/**
	 * Short id, for example "google".
	 *
	 * @return string
	 */
	public function id(): string;

	/**
	 * Name people see.
	 *
	 * @return string
	 */
	public function name(): string;

	/**
	 * Whether the owner connected it. Nothing is sent before this is true.
	 *
	 * @return bool
	 */
	public function connected(): bool;

	/**
	 * Write a booking to the calendar: add it, or change it when it is there already.
	 *
	 * @param array $booking Booking from BookingRepository::find().
	 * @return true|\WP_Error
	 */
	public function push( array $booking );

	/**
	 * Take a booking off the calendar.
	 *
	 * @param int $booking_id Booking id.
	 * @return true|\WP_Error
	 */
	public function remove( int $booking_id );

	/**
	 * Busy times in the calendar, not counting Bookalia's own events.
	 *
	 * @param DateTimeImmutable $from Start, UTC.
	 * @param DateTimeImmutable $to   End, UTC.
	 * @return \Bookalia\Domain\Availability\BusyTime[]|\WP_Error
	 */
	public function busy( DateTimeImmutable $from, DateTimeImmutable $to );

	/**
	 * State for the admin screen. Never holds secrets.
	 *
	 * @return array
	 */
	public function status(): array;
}
