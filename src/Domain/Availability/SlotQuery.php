<?php
/**
 * What the customer is looking for.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use InvalidArgumentException;

/**
 * Dates are local dates ("Y-m-d") in the location time zone.
 */
class SlotQuery {

	/**
	 * Make a query.
	 *
	 * @param string        $from_date    First date.
	 * @param string        $to_date      Last date.
	 * @param int|null      $duration_min Chosen duration option, or null for the normal length.
	 * @param ExtraChoice[] $extras       Extras picked.
	 * @throws InvalidArgumentException When a date is not "Y-m-d".
	 */
	public function __construct(
		public readonly string $from_date,
		public readonly string $to_date,
		public readonly ?int $duration_min = null,
		public readonly array $extras = array()
	) {
		foreach ( array( $from_date, $to_date ) as $date ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
				throw new InvalidArgumentException( 'A date must look like 2026-10-19.' );
			}
		}
	}

	/**
	 * Length of the booking: duration plus every extra times its quantity.
	 *
	 * @param ServiceRules $service The service.
	 * @return int Minutes.
	 */
	public function length_min( ServiceRules $service ): int {
		$length = $this->duration_min ?? $service->duration_min;
		foreach ( $this->extras as $extra ) {
			$length += max( 0, $extra->duration_min ) * max( 0, $extra->qty );
		}
		return $length;
	}
}
