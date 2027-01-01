<?php
/**
 * A local wall-clock range inside one day.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

defined( 'ABSPATH' ) || exit;

use InvalidArgumentException;

/**
 * Minutes from local midnight, start included, end not included. 1440 is the end of the day.
 */
final class TimeRange {

	/**
	 * Make a range.
	 *
	 * @param int $start_min Minutes from midnight.
	 * @param int $end_min   Minutes from midnight, after the start, at most 1440.
	 * @throws InvalidArgumentException When the range is empty or out of the day.
	 */
	public function __construct(
		public readonly int $start_min,
		public readonly int $end_min
	) {
		if ( $start_min < 0 || $end_min > 1440 || $end_min <= $start_min ) {
			throw new InvalidArgumentException( 'A time range must end after it starts, inside one day.' );
		}
	}

	/**
	 * Make a range from "HH:MM" or "HH:MM:SS" text, as stored in the database.
	 *
	 * @param string $from Start time.
	 * @param string $to   End time. "24:00" is the end of the day.
	 * @return self
	 */
	public static function from_strings( string $from, string $to ): self {
		return new self( self::minutes( $from ), self::minutes( $to ) );
	}

	/**
	 * Turn "HH:MM" or "HH:MM:SS" into minutes from midnight.
	 *
	 * @param string $time Time text.
	 * @return int
	 * @throws InvalidArgumentException When the text is not a time.
	 */
	public static function minutes( string $time ): int {
		if ( ! preg_match( '/^(\d{1,2}):(\d{2})(?::\d{2})?$/', trim( $time ), $match ) ) {
			throw new InvalidArgumentException( 'A time must look like 09:30.' );
		}
		$hours   = (int) $match[1];
		$minutes = (int) $match[2];
		if ( $minutes > 59 || $hours > 24 || ( 24 === $hours && 0 !== $minutes ) ) {
			throw new InvalidArgumentException( 'A time must look like 09:30.' );
		}
		return $hours * 60 + $minutes;
	}

	/**
	 * Sort ranges and join the ones that overlap or touch.
	 *
	 * @param TimeRange[] $ranges Ranges.
	 * @return TimeRange[]
	 */
	public static function merge( array $ranges ): array {
		usort(
			$ranges,
			static function ( TimeRange $a, TimeRange $b ): int {
				return $a->start_min <=> $b->start_min;
			}
		);
		$out = array();
		foreach ( $ranges as $range ) {
			$last = end( $out );
			if ( false !== $last && $range->start_min <= $last->end_min ) {
				$out[ count( $out ) - 1 ] = new self( $last->start_min, max( $last->end_min, $range->end_min ) );
				continue;
			}
			$out[] = $range;
		}
		return $out;
	}

	/**
	 * The parts that are in both lists.
	 *
	 * @param TimeRange[] $first  Ranges.
	 * @param TimeRange[] $second Ranges.
	 * @return TimeRange[]
	 */
	public static function intersect( array $first, array $second ): array {
		$out = array();
		foreach ( self::merge( $first ) as $a ) {
			foreach ( self::merge( $second ) as $b ) {
				$start = max( $a->start_min, $b->start_min );
				$end   = min( $a->end_min, $b->end_min );
				if ( $end > $start ) {
					$out[] = new self( $start, $end );
				}
			}
		}
		return self::merge( $out );
	}
}
