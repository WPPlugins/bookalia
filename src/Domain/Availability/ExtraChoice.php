<?php
/**
 * An extra the customer picked.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

/**
 * Only the time matters here. Prices are worked out elsewhere.
 */
final class ExtraChoice {

	/**
	 * Make an extra choice.
	 *
	 * @param int $duration_min Minutes one adds.
	 * @param int $qty          How many.
	 */
	public function __construct(
		public readonly int $duration_min,
		public readonly int $qty = 1
	) {
	}
}
