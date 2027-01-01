<?php
/**
 * A location's time zone and opening hours.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use DateTimeZone;

/**
 * Every local time in the engine is read in this time zone.
 */
final class LocationRules {

	/**
	 * Make location rules.
	 *
	 * @param int              $location_id   Location id.
	 * @param DateTimeZone     $timezone      Location time zone.
	 * @param WeeklyHours|null $opening_hours Opening hours, or null for no limit.
	 */
	public function __construct(
		public readonly int $location_id,
		public readonly DateTimeZone $timezone,
		public readonly ?WeeklyHours $opening_hours = null
	) {
	}
}
