<?php
/**
 * Reads calendar feeds (iCal / ICS) into busy times.
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

use DateInterval;
use DateTimeImmutable;
use DateTimeZone;
use Exception;

defined( 'ABSPATH' ) || exit;

/**
 * A small reader for the parts of a calendar feed that matter for busy times: events with
 * their start, end or length, all day events, repeats (RRULE with FREQ DAILY, WEEKLY, MONTHLY
 * or YEARLY, INTERVAL, COUNT, UNTIL, BYDAY, BYMONTHDAY and BYMONTH), extra dates (RDATE),
 * skipped dates (EXDATE), changed single repeats (RECURRENCE-ID), time zones (TZID, also
 * Windows names from Outlook), cancelled events and events marked Free (TRANSP:TRANSPARENT).
 * Plain PHP with no outside calls, so it is easy to test.
 */
final class IcsParser {

	/**
	 * Stop a feed from running forever: most periods walked per repeating event.
	 */
	private const MAX_STEPS = 6000;

	/**
	 * Most times returned for one feed.
	 */
	private const MAX_OUT = 5000;

	/**
	 * The longest name and settings part of one line, in bytes.
	 */
	private const MAX_HEAD = 4096;

	/**
	 * The times events take up in a window.
	 *
	 * @param string       $ics     Feed text.
	 * @param int          $from    Window start, timestamp.
	 * @param int          $to      Window end, timestamp.
	 * @param DateTimeZone $fallback Time zone for times without one and for all day events,
	 *                              when the feed does not name one (X-WR-TIMEZONE).
	 * @return array<int, array{start: int, end: int, all_day: bool, free: bool}>
	 */
	public static function occurrences( string $ics, int $from, int $to, DateTimeZone $fallback ): array {
		$cal    = self::parse( $ics );
		$zone   = '' !== $cal['zone'] ? self::zone( $cal['zone'], $fallback ) : $fallback;
		$moved  = array();
		$single = array();
		$master = array();
		foreach ( $cal['events'] as $event ) {
			if ( empty( $event['DTSTART'] ) ) {
				continue;
			}
			if ( ! empty( $event['RECURRENCE-ID'] ) ) {
				$rid = self::time( $event['RECURRENCE-ID'][0], $zone );
				if ( $rid ) {
					$moved[ (string) ( $event['UID'][0]['value'] ?? '' ) ][] = $rid[0]->getTimestamp();
				}
				$single[] = $event;
			} elseif ( ! empty( $event['RRULE'] ) || ! empty( $event['RDATE'] ) ) {
				$master[] = $event;
			} else {
				$single[] = $event;
			}
		}

		$out = array();
		foreach ( $single as $event ) {
			if ( self::cancelled( $event ) ) {
				continue;
			}
			$start = self::time( $event['DTSTART'][0], $zone );
			if ( ! $start ) {
				continue;
			}
			$end = self::end( $event, $start[0], $start[1], $zone );
			self::add( $out, $start[0]->getTimestamp(), $end->getTimestamp(), $start[1], self::free( $event ), $from, $to );
		}
		foreach ( $master as $event ) {
			if ( self::cancelled( $event ) ) {
				continue;
			}
			$start = self::time( $event['DTSTART'][0], $zone );
			if ( ! $start ) {
				continue;
			}
			list( $first, $all_day ) = $start;
			$length                  = self::end( $event, $first, $all_day, $zone )->getTimestamp() - $first->getTimestamp();
			$skip                    = array_merge( self::dates( $event['EXDATE'] ?? array(), $zone ), $moved[ (string) ( $event['UID'][0]['value'] ?? '' ) ] ?? array() );
			$starts                  = ! empty( $event['RRULE'] ) ? self::expand( $first, self::rule( (string) $event['RRULE'][0]['value'] ), $to, $zone, $all_day ) : array( $first->getTimestamp() );
			$starts                  = array_merge( $starts, self::dates( $event['RDATE'] ?? array(), $zone ) );
			foreach ( array_unique( $starts ) as $at ) {
				if ( in_array( $at, $skip, true ) ) {
					continue;
				}
				self::add( $out, $at, $at + $length, $all_day, self::free( $event ), $from, $to );
				if ( count( $out ) >= self::MAX_OUT ) {
					break 2;
				}
			}
		}
		usort(
			$out,
			static function ( array $a, array $b ): int {
				return $a['start'] <=> $b['start'];
			}
		);
		return $out;
	}

	/**
	 * Read the feed into events with their lines.
	 *
	 * @param string $ics Feed text.
	 * @return array{zone: string, events: array[]}
	 */
	public static function parse( string $ics ): array {
		$text   = str_replace( array( "\r\n", "\r" ), "\n", $ics );
		$text   = preg_replace( "/\n[ \t]/", '', $text );
		$events = array();
		$zone   = '';
		$cur    = null;
		$depth  = 0;
		foreach ( explode( "\n", (string) $text ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$prop = self::line( $line );
			if ( ! $prop ) {
				continue;
			}
			list( $name, $params, $value ) = $prop;
			if ( 'BEGIN' === $name ) {
				if ( 'VEVENT' === strtoupper( $value ) && null === $cur ) {
					$cur   = array();
					$depth = 0;
				} elseif ( null !== $cur ) {
					++$depth;
				}
				continue;
			}
			if ( 'END' === $name ) {
				if ( null !== $cur && 'VEVENT' === strtoupper( $value ) && 0 === $depth ) {
					$events[] = $cur;
					$cur      = null;
				} elseif ( null !== $cur ) {
					$depth = max( 0, $depth - 1 );
				}
				continue;
			}
			if ( null === $cur ) {
				if ( 'X-WR-TIMEZONE' === $name ) {
					$zone = trim( $value );
				}
				continue;
			}
			if ( 0 === $depth ) {
				$cur[ $name ][] = array(
					'params' => $params,
					'value'  => $value,
				);
			}
		}
		return array(
			'zone'   => $zone,
			'events' => $events,
		);
	}

	/**
	 * One content line: name, parameters and value.
	 *
	 * @param string $line Line.
	 * @return array{0: string, 1: array<string, string>, 2: string}|null
	 */
	private static function line( string $line ): ?array {
		$quoted = false;
		$len    = strlen( $line );
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $line[ $i ];
			if ( '"' === $c ) {
				$quoted = ! $quoted;
			} elseif ( ':' === $c && ! $quoted ) {
				break;
			}
		}
		if ( $i >= $len ) {
			return null;
		}
		// A real property head is short. A huge one is not a calendar and would take very long.
		if ( $i > self::MAX_HEAD ) {
			return null;
		}
		$head   = substr( $line, 0, $i );
		$value  = substr( $line, $i + 1 );
		$parts  = preg_split( '/;(?=(?:[^"]*"[^"]*")*[^"]*$)/', $head );
		$parts  = is_array( $parts ) ? $parts : array( $head );
		$name   = strtoupper( trim( (string) array_shift( $parts ) ) );
		$params = array();
		foreach ( $parts as $part ) {
			$kv = explode( '=', (string) $part, 2 );
			if ( 2 === count( $kv ) ) {
				$params[ strtoupper( trim( $kv[0] ) ) ] = trim( $kv[1], " \t\"" );
			}
		}
		return array( $name, $params, $value );
	}

	/**
	 * A start or end time.
	 *
	 * @param array        $prop    Line: params and value.
	 * @param DateTimeZone $fallback Time zone for floating times.
	 * @return array{0: DateTimeImmutable, 1: bool}|null The time and whether it is a whole day.
	 */
	private static function time( array $prop, DateTimeZone $fallback ): ?array {
		$value  = trim( (string) ( $prop['value'] ?? '' ) );
		$params = (array) ( $prop['params'] ?? array() );
		if ( false !== strpos( $value, ',' ) ) {
			$value = explode( ',', $value )[0];
		}
		try {
			if ( 'DATE' === strtoupper( (string) ( $params['VALUE'] ?? '' ) ) || preg_match( '/^\d{8}$/', $value ) ) {
				if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})/', $value, $m ) ) {
					return null;
				}
				return array( new DateTimeImmutable( $m[1] . '-' . $m[2] . '-' . $m[3] . ' 00:00:00', $fallback ), true );
			}
			if ( ! preg_match( '/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})?(Z)?$/i', $value, $m ) ) {
				return null;
			}
			$zone = ! empty( $m[7] ) ? new DateTimeZone( 'UTC' ) : ( isset( $params['TZID'] ) ? self::zone( (string) $params['TZID'], $fallback ) : $fallback );
			return array( new DateTimeImmutable( sprintf( '%s-%s-%s %s:%s:%s', $m[1], $m[2], $m[3], $m[4], $m[5], isset( $m[6] ) && '' !== $m[6] ? $m[6] : '00' ), $zone ), false );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * A time zone by name. Knows Windows names (Outlook) and names with a path in front.
	 *
	 * @param string       $name    Name.
	 * @param DateTimeZone $fallback Used when the name is unknown.
	 * @return DateTimeZone
	 */
	public static function zone( string $name, DateTimeZone $fallback ): DateTimeZone {
		$name = trim( $name, " \t\"" );
		if ( '' === $name ) {
			return $fallback;
		}
		try {
			return new DateTimeZone( $name );
		} catch ( Exception $e ) {
			unset( $e );
		}
		if ( class_exists( 'IntlTimeZone' ) ) {
			$id = \IntlTimeZone::getIDForWindowsID( $name );
			if ( is_string( $id ) && '' !== $id && 'Etc/Unknown' !== $id ) {
				try {
					return new DateTimeZone( $id );
				} catch ( Exception $e ) {
					unset( $e );
				}
			}
		}
		// Some feeds send names like "/citadel.org/20190101_1/Europe/London".
		if ( preg_match( '#([A-Za-z]+/[A-Za-z_]+(?:/[A-Za-z_]+)?)$#', $name, $m ) ) {
			try {
				return new DateTimeZone( $m[1] );
			} catch ( Exception $e ) {
				unset( $e );
			}
		}
		return $fallback;
	}

	/**
	 * When an event ends: DTEND, DTSTART plus DURATION, or one day for an all day event.
	 *
	 * @param array             $event   Event.
	 * @param DateTimeImmutable $start   Start.
	 * @param bool              $all_day Whole day.
	 * @param DateTimeZone      $zone    Default zone.
	 * @return DateTimeImmutable
	 */
	private static function end( array $event, DateTimeImmutable $start, bool $all_day, DateTimeZone $zone ): DateTimeImmutable {
		if ( ! empty( $event['DTEND'] ) ) {
			$end = self::time( $event['DTEND'][0], $all_day ? $start->getTimezone() : $zone );
			if ( $end && $end[0] > $start ) {
				return $end[0];
			}
		}
		if ( ! empty( $event['DURATION'] ) ) {
			$length = self::duration( (string) $event['DURATION'][0]['value'] );
			if ( $length ) {
				return $start->add( $length );
			}
		}
		return $all_day ? $start->modify( '+1 day' ) : $start;
	}

	/**
	 * A length like PT1H30M or P1D.
	 *
	 * @param string $value Value.
	 * @return DateInterval|null
	 */
	private static function duration( string $value ): ?DateInterval {
		$value = strtoupper( trim( $value ) );
		if ( '' === $value || '-' === $value[0] ) {
			return null;
		}
		try {
			return new DateInterval( ltrim( $value, '+' ) );
		} catch ( Exception $e ) {
			return null;
		}
	}

	/**
	 * Timestamps in EXDATE or RDATE lines (each can hold several, split by commas).
	 *
	 * @param array[]      $props Lines.
	 * @param DateTimeZone $zone  Default zone.
	 * @return int[]
	 */
	private static function dates( array $props, DateTimeZone $zone ): array {
		$out = array();
		foreach ( $props as $prop ) {
			foreach ( explode( ',', (string) ( $prop['value'] ?? '' ) ) as $one ) {
				$time = self::time(
					array(
						'params' => (array) ( $prop['params'] ?? array() ),
						'value'  => $one,
					),
					$zone
				);
				if ( $time ) {
					$out[] = $time[0]->getTimestamp();
				}
			}
		}
		return $out;
	}

	/**
	 * Read an RRULE value.
	 *
	 * @param string $value Value like FREQ=WEEKLY;BYDAY=MO,WE.
	 * @return array<string, string>
	 */
	public static function rule( string $value ): array {
		$out = array();
		foreach ( explode( ';', $value ) as $part ) {
			$kv = explode( '=', $part, 2 );
			if ( 2 === count( $kv ) ) {
				$out[ strtoupper( trim( $kv[0] ) ) ] = strtoupper( trim( $kv[1] ) );
			}
		}
		return $out;
	}

	/**
	 * Start times of a repeating event, up to the window end.
	 *
	 * @param DateTimeImmutable     $first   First start (DTSTART).
	 * @param array<string, string> $rule    Rule.
	 * @param int                   $to      Window end.
	 * @param DateTimeZone          $zone    Zone for UNTIL without one.
	 * @param bool                  $all_day Whole days.
	 * @return int[]
	 */
	public static function expand( DateTimeImmutable $first, array $rule, int $to, DateTimeZone $zone, bool $all_day = false ): array {
		$freq     = $rule['FREQ'] ?? '';
		$interval = min( 1000, max( 1, (int) ( $rule['INTERVAL'] ?? 1 ) ) );
		$count    = isset( $rule['COUNT'] ) ? max( 0, (int) $rule['COUNT'] ) : 0;
		$until    = PHP_INT_MAX;
		if ( isset( $rule['UNTIL'] ) ) {
			$u = self::time( array( 'value' => $rule['UNTIL'] ), $all_day ? $first->getTimezone() : $zone );
			if ( $u ) {
				$until = $u[1] ? $u[0]->modify( '+1 day' )->getTimestamp() - 1 : $u[0]->getTimestamp();
			}
		}
		if ( ! in_array( $freq, array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ), true ) ) {
			return array( $first->getTimestamp() );
		}
		$days   = self::byday( $rule['BYDAY'] ?? '' );
		$mdays  = self::ints( $rule['BYMONTHDAY'] ?? '' );
		$months = self::ints( $rule['BYMONTH'] ?? '' );
		$picks  = self::ints( $rule['BYSETPOS'] ?? '' );
		$out    = array();
		$made   = 0;
		$h      = (int) $first->format( 'G' );
		$i      = (int) $first->format( 'i' );
		$s      = (int) $first->format( 's' );
		for ( $step = 0; $step < self::MAX_STEPS; $step++ ) {
			$list = array();
			if ( 'DAILY' === $freq ) {
				$day = $first->modify( '+' . ( $step * $interval ) . ' days' );
				if ( self::fits( $day, $days, $mdays, $months ) ) {
					$list[] = $day;
				}
			} elseif ( 'WEEKLY' === $freq ) {
				$monday = $first->modify( '-' . ( (int) $first->format( 'N' ) - 1 ) . ' days' )->modify( '+' . ( $step * $interval * 7 ) . ' days' );
				$want   = $days ? array_unique( array_column( $days, 1 ) ) : array( (int) $first->format( 'N' ) );
				sort( $want );
				foreach ( $want as $n ) {
					$day = $monday->modify( '+' . ( $n - 1 ) . ' days' );
					if ( ! $months || in_array( (int) $day->format( 'n' ), $months, true ) ) {
						$list[] = $day;
					}
				}
			} else {
				$base = $first->setDate( (int) $first->format( 'Y' ), (int) $first->format( 'n' ), 1 );
				if ( 'MONTHLY' === $freq ) {
					$month_list = array( $base->modify( '+' . ( $step * $interval ) . ' months' ) );
				} else {
					$year       = (int) $first->format( 'Y' ) + $step * $interval;
					$month_list = array();
					foreach ( $months ? $months : array( (int) $first->format( 'n' ) ) as $m ) {
						$month_list[] = $first->setDate( $year, $m, 1 );
					}
				}
				foreach ( $month_list as $month ) {
					if ( 'MONTHLY' === $freq && $months && ! in_array( (int) $month->format( 'n' ), $months, true ) ) {
						continue;
					}
					foreach ( self::month_days( $month, $first, $days, $mdays ) as $day ) {
						$list[] = $day;
					}
				}
			}
			usort( $list, static fn( $a, $b ) => $a <=> $b );
			if ( $picks ) {
				// Only some days of this week, month or year, like -1 for the last one.
				$size = count( $list );
				$list = array_values( array_filter( $list, static fn( $n ) => in_array( $n + 1, $picks, true ) || in_array( $n - $size, $picks, true ), ARRAY_FILTER_USE_KEY ) );
			}
			foreach ( $list as $day ) {
				$at = $day->setTime( $h, $i, $s )->getTimestamp();
				if ( $at < $first->getTimestamp() ) {
					continue;
				}
				if ( $at > $until || ( $count && $made >= $count ) || $at >= $to ) {
					return $out;
				}
				$out[] = $at;
				++$made;
			}
		}
		return $out;
	}

	/**
	 * The days in one month that a MONTHLY or YEARLY rule picks.
	 *
	 * @param DateTimeImmutable $month First day of the month.
	 * @param DateTimeImmutable $first First start, for its day of the month.
	 * @param array[]           $days  BYDAY: list of [ordinal, weekday 1-7].
	 * @param int[]             $mdays BYMONTHDAY.
	 * @return DateTimeImmutable[]
	 */
	private static function month_days( DateTimeImmutable $month, DateTimeImmutable $first, array $days, array $mdays ): array {
		$last = (int) $month->format( 't' );
		$out  = array();
		if ( $mdays ) {
			foreach ( $mdays as $d ) {
				$n = $d > 0 ? $d : $last + $d + 1;
				if ( $n >= 1 && $n <= $last ) {
					$day = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), $n );
					if ( ! $days || in_array( (int) $day->format( 'N' ), array_column( $days, 1 ), true ) ) {
						$out[ $n ] = $day;
					}
				}
			}
		} elseif ( $days ) {
			foreach ( $days as $pair ) {
				list( $ord, $weekday ) = $pair;
				$hits                  = array();
				for ( $n = 1; $n <= $last; $n++ ) {
					$day = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), $n );
					if ( (int) $day->format( 'N' ) === $weekday ) {
						$hits[ $n ] = $day;
					}
				}
				if ( 0 === $ord ) {
					$out += $hits;
				} else {
					$keys = array_keys( $hits );
					$key  = $ord > 0 ? ( $keys[ $ord - 1 ] ?? null ) : ( $keys[ count( $keys ) + $ord ] ?? null );
					if ( null !== $key ) {
						$out[ $key ] = $hits[ $key ];
					}
				}
			}
		} else {
			$n = (int) $first->format( 'j' );
			if ( $n <= $last ) {
				$out[ $n ] = $month->setDate( (int) $month->format( 'Y' ), (int) $month->format( 'n' ), $n );
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * Whether a day fits BYDAY, BYMONTHDAY and BYMONTH (for DAILY rules).
	 *
	 * @param DateTimeImmutable $day    Day.
	 * @param array[]           $days   BYDAY.
	 * @param int[]             $mdays  BYMONTHDAY.
	 * @param int[]             $months BYMONTH.
	 * @return bool
	 */
	private static function fits( DateTimeImmutable $day, array $days, array $mdays, array $months ): bool {
		if ( $months && ! in_array( (int) $day->format( 'n' ), $months, true ) ) {
			return false;
		}
		if ( $days && ! in_array( (int) $day->format( 'N' ), array_column( $days, 1 ), true ) ) {
			return false;
		}
		if ( $mdays ) {
			$last = (int) $day->format( 't' );
			$n    = (int) $day->format( 'j' );
			foreach ( $mdays as $d ) {
				if ( ( $d > 0 ? $d : $last + $d + 1 ) === $n ) {
					return true;
				}
			}
			return false;
		}
		return true;
	}

	/**
	 * Read BYDAY, like MO,WE or 1MO,-1FR.
	 *
	 * @param string $value Value.
	 * @return array[] List of [ordinal (0 for every), weekday 1-7].
	 */
	private static function byday( string $value ): array {
		$map = array(
			'MO' => 1,
			'TU' => 2,
			'WE' => 3,
			'TH' => 4,
			'FR' => 5,
			'SA' => 6,
			'SU' => 7,
		);
		$out = array();
		foreach ( explode( ',', $value ) as $part ) {
			if ( preg_match( '/^([+-]?\d{1,2})?(MO|TU|WE|TH|FR|SA|SU)$/', trim( $part ), $m ) ) {
				$out[] = array( (int) ( $m[1] ?? 0 ), $map[ $m[2] ] );
			}
		}
		return $out;
	}

	/**
	 * A list of whole numbers, like 1,15,-1.
	 *
	 * @param string $value Value.
	 * @return int[]
	 */
	private static function ints( string $value ): array {
		$out = array();
		foreach ( explode( ',', $value ) as $part ) {
			if ( preg_match( '/^[+-]?\d+$/', trim( $part ) ) && 0 !== (int) $part ) {
				$out[] = (int) $part;
			}
		}
		return $out;
	}

	/**
	 * Whether an event is cancelled.
	 *
	 * @param array $event Event.
	 * @return bool
	 */
	private static function cancelled( array $event ): bool {
		return 'CANCELLED' === strtoupper( trim( (string) ( $event['STATUS'][0]['value'] ?? '' ) ) );
	}

	/**
	 * Whether an event is marked Free.
	 *
	 * @param array $event Event.
	 * @return bool
	 */
	private static function free( array $event ): bool {
		return 'TRANSPARENT' === strtoupper( trim( (string) ( $event['TRANSP'][0]['value'] ?? '' ) ) );
	}

	/**
	 * Add a time when it is in the window.
	 *
	 * @param array[] $out     List.
	 * @param int     $start   Start.
	 * @param int     $end     End.
	 * @param bool    $all_day Whole day.
	 * @param bool    $free    Marked Free.
	 * @param int     $from    Window start.
	 * @param int     $to      Window end.
	 * @return void
	 */
	private static function add( array &$out, int $start, int $end, bool $all_day, bool $free, int $from, int $to ): void {
		if ( $end > $start && $end > $from && $start < $to ) {
			$out[] = array(
				'start'   => $start,
				'end'     => $end,
				'all_day' => $all_day,
				'free'    => $free,
			);
		}
	}
}
