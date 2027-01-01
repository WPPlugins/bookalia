<?php
/**
 * Open times in one day: free slots from the availability engine, joined into time ranges.
 *
 * @package Bookalia
 */

namespace Bookalia\Domain\Availability;

use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Plain PHP, so it is easy to test. Used by the daily schedule email: the engine finds every
 * time that could still be booked for each service, and the slots are joined into ranges
 * like "11:00 to 12:30". A slot covers its start to its end, so the ranges show the time
 * that is still free to book.
 */
final class OpenTimes {

	/**
	 * Run the engine for each service and join the free slots.
	 *
	 * @param array<int, array{0: AvailabilityInput, 1: SlotQuery}> $pairs  Engine input and query per service.
	 * @param AvailabilityEngine|null                               $engine Engine. Leave out for the normal one.
	 * @return array<int, array{0: int, 1: int}> Ranges as UTC timestamps, soonest first.
	 */
	public static function from_engine( array $pairs, ?AvailabilityEngine $engine = null ): array {
		$engine = $engine ?? new AvailabilityEngine();
		$slots  = array();
		foreach ( $pairs as $pair ) {
			if ( ! is_array( $pair ) || ! ( $pair[0] ?? null ) instanceof AvailabilityInput || ! ( $pair[1] ?? null ) instanceof SlotQuery ) {
				continue;
			}
			foreach ( $engine->find( $pair[0], $pair[1] ) as $slot ) {
				$slots[] = $slot;
			}
		}
		return self::join( $slots );
	}

	/**
	 * Join slots into ranges. Slots that touch or overlap become one range.
	 *
	 * @param Slot[] $slots Slots.
	 * @return array<int, array{0: int, 1: int}> Ranges as UTC timestamps.
	 */
	public static function join( array $slots ): array {
		$spans = array();
		foreach ( $slots as $slot ) {
			if ( $slot instanceof Slot ) {
				$spans[] = array( $slot->start_utc->getTimestamp(), $slot->end_utc->getTimestamp() );
			}
		}
		usort(
			$spans,
			static function ( array $a, array $b ): int {
				return $a[0] <=> $b[0];
			}
		);
		$out = array();
		foreach ( $spans as $span ) {
			$last = count( $out ) - 1;
			if ( $last >= 0 && $span[0] <= $out[ $last ][1] ) {
				$out[ $last ][1] = max( $out[ $last ][1], $span[1] );
				continue;
			}
			$out[] = $span;
		}
		return $out;
	}

	/**
	 * Total minutes in the ranges.
	 *
	 * @param array<int, array{0: int, 1: int}> $ranges Ranges.
	 * @return int
	 */
	public static function minutes( array $ranges ): int {
		$total = 0;
		foreach ( $ranges as $range ) {
			$total += max( 0, (int) $range[1] - (int) $range[0] );
		}
		return intdiv( $total, 60 );
	}

	/**
	 * Ranges as local wall-clock text, like "11:00 to 12:30".
	 *
	 * @param array<int, array{0: int, 1: int}> $ranges Ranges.
	 * @param DateTimeZone                      $zone   Location time zone.
	 * @param string                            $format PHP time format, like "H:i" or "g:i a".
	 * @param string                            $joiner Words between the times, like " to ".
	 * @return string[]
	 */
	public static function labels( array $ranges, DateTimeZone $zone, string $format = 'H:i', string $joiner = ' to ' ): array {
		$out = array();
		foreach ( $ranges as $range ) {
			$from = ( new \DateTimeImmutable( '@' . (int) $range[0] ) )->setTimezone( $zone );
			$to   = ( new \DateTimeImmutable( '@' . (int) $range[1] ) )->setTimezone( $zone );
			// A joiner with %1$s and %2$s is a whole phrase, like "%1$s to %2$s".
			$out[] = false !== strpos( $joiner, '%1$s' )
				? sprintf( $joiner, $from->format( $format ), $to->format( $format ) )
				: $from->format( $format ) . $joiner . $to->format( $format );
		}
		return $out;
	}

	/**
	 * Whether the person is off on a date: a holiday, a special day marked off, or no
	 * working hours that weekday with nothing booked.
	 *
	 * @param StaffSchedule $schedule    Staff schedule.
	 * @param string        $date        Local date.
	 * @param int           $weekday     ISO weekday of that date.
	 * @param int           $booked      Bookings on that day.
	 * @return bool
	 */
	public static function is_off( StaffSchedule $schedule, string $date, int $weekday, int $booked ): bool {
		if ( $schedule->is_day_off( $date ) ) {
			return true;
		}
		if ( array_key_exists( $date, $schedule->special_days ) && ! $schedule->special_days[ $date ] ) {
			return true;
		}
		return 0 === $booked && ! $schedule->working_ranges( $date, $weekday );
	}
}
