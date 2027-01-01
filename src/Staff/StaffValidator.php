<?php
/**
 * Cleans and checks the owner's details, hours, breaks and days off.
 *
 * @package Bookalia
 */

namespace Bookalia\Staff;

use Bookalia\Rest\Validator;
use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Messages come from My details and the hours drawer in the design.
 *
 * Every time here is a local wall-clock time ("HH:MM") in the location time zone,
 * and every date is a local date ("Y-m-d"). Weekdays are 0 for Monday to 6 for Sunday,
 * the same as location opening hours.
 */
final class StaffValidator {

	/**
	 * Longest holiday or special day range, in days.
	 */
	public const MAX_RANGE_DAYS = 366;

	/**
	 * Most weeks a special day can be repeated for.
	 */
	public const MAX_REPEAT_WEEKS = 52;

	/**
	 * Most bookings in one day can be at most this.
	 */
	public const MAX_PER_DAY = 999;

	/**
	 * Clean the profile keys that are present. Keys left out stay out, so an edit
	 * can send only what changed.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function clean_profile( array $input ): array {
		$clean = array();

		foreach ( array( 'first_name', 'last_name', 'email', 'phone', 'role_title' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = is_scalar( $input[ $key ] ) ? trim( sanitize_text_field( (string) $input[ $key ] ) ) : '';
			}
		}
		if ( isset( $clean['email'] ) ) {
			$clean['email'] = strtolower( $clean['email'] );
		}
		if ( array_key_exists( 'phone_code', $input ) ) {
			$code                = is_scalar( $input['phone_code'] ) ? (string) $input['phone_code'] : '';
			$digits              = substr( Validator::digits( $code ), 0, 4 );
			$clean['phone_code'] = '' === $digits ? '' : '+' . $digits;
		}
		if ( array_key_exists( 'color', $input ) ) {
			$color          = is_scalar( $input['color'] ) ? (string) $input['color'] : '';
			$clean['color'] = preg_match( '/^#[0-9a-fA-F]{6}$/', $color ) ? strtoupper( $color ) : '';
		}
		if ( array_key_exists( 'service_ids', $input ) ) {
			$clean['service_ids'] = Validator::ids( $input['service_ids'] );
		}

		return $clean;
	}

	/**
	 * Check a full, cleaned profile. Messages and their order follow the form.
	 *
	 * @param array $staff         Cleaned details, with every field.
	 * @param int   $service_count How many services exist. Only checked when there are some.
	 * @return array<string, string> Field => message.
	 */
	public static function validate_profile( array $staff, int $service_count ): array {
		$check = new Validator();
		$email = (string) ( $staff['email'] ?? '' );

		$check->required( $staff['first_name'] ?? '', 'first_name', __( 'Add a first name', 'bookalia' ) )
			->check( '' === $email || ! is_email( $email ), 'email', sprintf( /* translators: %s: business word, like service or client. */ __( 'Add a valid email. %s alerts go here.', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ) )
			->phone( (string) ( $staff['phone'] ?? '' ), 'phone', __( 'Check the phone number', 'bookalia' ) )
			->check( $service_count > 0 && empty( $staff['service_ids'] ), 'service_ids', sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick at least one %s you do', 'bookalia' ), bookalia_term( 'service' ) ) );

		return $check->errors();
	}

	/**
	 * Clean the weekly part of the shifts: own hours on or off, most bookings a day,
	 * and seven days with hours and breaks. Bad times stay null so validate_week() can say so.
	 *
	 * @param array $input Raw input with custom_hours, max_per_day and days.
	 * @return array{custom_hours?: bool, max_per_day?: int|false, days?: array}
	 */
	public static function clean_week( array $input ): array {
		$clean = array();
		if ( array_key_exists( 'custom_hours', $input ) ) {
			$clean['custom_hours'] = self::flag( $input['custom_hours'] );
		}
		if ( array_key_exists( 'max_per_day', $input ) ) {
			$max                  = $input['max_per_day'];
			$clean['max_per_day'] = ( null === $max || '' === $max ) ? 0 : ( ( is_numeric( $max ) && (int) $max == $max ) ? (int) $max : false ); // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- "3" and 3.0 are whole numbers.
		}
		if ( array_key_exists( 'days', $input ) ) {
			$days = array();
			foreach ( is_array( $input['days'] ) ? $input['days'] : array() as $index => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$weekday = isset( $row['weekday'] ) && is_numeric( $row['weekday'] ) ? (int) $row['weekday'] : (int) $index;
				$breaks  = array();
				foreach ( isset( $row['breaks'] ) && is_array( $row['breaks'] ) ? $row['breaks'] : array() as $brk ) {
					if ( is_array( $brk ) ) {
						$breaks[] = array(
							'start' => Validator::time( $brk['start'] ?? null ),
							'end'   => Validator::time( $brk['end'] ?? null ),
						);
					}
				}
				$days[ $weekday ] = array(
					'weekday' => $weekday,
					'on'      => self::flag( $row['on'] ?? false ),
					'start'   => Validator::time( $row['start'] ?? null ),
					'end'     => Validator::time( $row['end'] ?? null ),
					'breaks'  => $breaks,
				);
			}
			ksort( $days );
			$clean['days'] = array_values( $days );
		}
		return $clean;
	}

	/**
	 * Check the weekly hours. Only checked with own working hours.
	 *
	 * @param array $week Cleaned week from clean_week(), with every key.
	 * @return array<string, string> Field => message. Day errors use "days.N".
	 */
	public static function validate_week( array $week ): array {
		$check = new Validator();
		$max   = $week['max_per_day'] ?? 0;
		$check->check( false === $max || $max < 0 || $max > self::MAX_PER_DAY, 'max_per_day', sprintf( /* translators: %s: business word, like service or client. */ __( 'Most %s in one day must be a whole number, or empty for no limit', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) );

		if ( empty( $week['custom_hours'] ) ) {
			return $check->errors();
		}

		$working = 0;
		foreach ( (array) ( $week['days'] ?? array() ) as $day ) {
			if ( $day['weekday'] < 0 || $day['weekday'] > 6 ) {
				$check->add( 'days', __( 'Check the working days', 'bookalia' ) );
				continue;
			}
			if ( ! $day['on'] ) {
				continue;
			}
			++$working;
			$error = self::day_error( $day );
			if ( '' !== $error ) {
				/* translators: 1: day name like Monday, 2: what is wrong. */
				$check->add( 'days.' . $day['weekday'], sprintf( __( '%1$s: %2$s', 'bookalia' ), self::day_name( $day['weekday'] ), $error ) );
			}
		}
		$check->check( 0 === $working, 'days', __( 'Turn on at least one working day', 'bookalia' ) );

		return $check->errors();
	}

	/**
	 * What is wrong with one working day, or "" when it is fine.
	 * End after start, every break inside the hours, breaks do not overlap.
	 *
	 * @param array $day Cleaned day.
	 * @return string
	 */
	public static function day_error( array $day ): string {
		if ( null === $day['start'] || null === $day['end'] || '24:00' === $day['start'] ) {
			return __( 'Pick a start and end time', 'bookalia' );
		}
		if ( $day['end'] <= $day['start'] ) {
			return __( 'The end time must be after the start time', 'bookalia' );
		}
		$breaks = $day['breaks'];
		usort(
			$breaks,
			static function ( array $a, array $b ): int {
				return (string) $a['start'] <=> (string) $b['start'];
			}
		);
		$last_end = null;
		foreach ( $breaks as $brk ) {
			if ( null === $brk['start'] || null === $brk['end'] || $brk['end'] <= $brk['start'] ) {
				return __( 'A break must end after it starts', 'bookalia' );
			}
			if ( $brk['start'] < $day['start'] || $brk['end'] > $day['end'] ) {
				return __( 'Breaks must be inside working hours', 'bookalia' );
			}
			if ( null !== $last_end && $brk['start'] < $last_end ) {
				return __( 'Breaks must not overlap', 'bookalia' );
			}
			$last_end = $brk['end'];
		}
		return '';
	}

	/**
	 * Clean holidays (days off).
	 *
	 * @param mixed $input Raw list.
	 * @return array<int, array{id: int, name: string, from: string|null, to: string|null, repeat: bool}>
	 */
	public static function clean_days_off( $input ): array {
		$clean = array();
		foreach ( is_array( $input ) ? $input : array() as $row ) {
			if ( is_array( $row ) ) {
				$clean[] = self::clean_day_off( $row );
			}
		}
		return $clean;
	}

	/**
	 * Clean one holiday.
	 *
	 * @param array $row Raw holiday.
	 * @return array{id: int, name: string, from: string|null, to: string|null, repeat: bool}
	 */
	public static function clean_day_off( array $row ): array {
		$name = isset( $row['name'] ) && is_scalar( $row['name'] ) ? trim( sanitize_text_field( (string) $row['name'] ) ) : '';
		return array(
			'id'     => isset( $row['id'] ) && is_numeric( $row['id'] ) ? max( 0, (int) $row['id'] ) : 0,
			'name'   => mb_substr( $name, 0, 191 ),
			'from'   => self::date( $row['from'] ?? null ),
			'to'     => self::date( $row['to'] ?? null ),
			'repeat' => self::flag( $row['repeat'] ?? false ),
		);
	}

	/**
	 * What is wrong with one holiday, or "" when it is fine.
	 *
	 * @param array $off Cleaned holiday.
	 * @return string
	 */
	public static function day_off_error( array $off ): string {
		if ( '' === $off['name'] ) {
			return __( 'Give it a name, like Annual leave', 'bookalia' );
		}
		if ( null === $off['from'] || null === $off['to'] ) {
			return __( 'Pick the dates', 'bookalia' );
		}
		if ( $off['to'] < $off['from'] ) {
			return __( 'The end date must be on or after the start date', 'bookalia' );
		}
		if ( self::days_between( $off['from'], $off['to'] ) >= self::MAX_RANGE_DAYS ) {
			return __( 'A holiday can be one year long at most', 'bookalia' );
		}
		return '';
	}

	/**
	 * Check a list of holidays.
	 *
	 * @param array $days_off Cleaned holidays.
	 * @return array<string, string> "days_off.N" => message.
	 */
	public static function validate_days_off( array $days_off ): array {
		$check = new Validator();
		foreach ( array_values( $days_off ) as $i => $off ) {
			$error = self::day_off_error( $off );
			$check->check( '' !== $error, 'days_off.' . $i, $error );
		}
		return $check->errors();
	}

	/**
	 * Clean special days. A special day with "repeat_weeks" above 1 becomes one special
	 * day per week ("apply to many weeks"), each 7 days after the one before.
	 *
	 * @param mixed $input Raw list.
	 * @return array<int, array>
	 */
	public static function clean_special_days( $input ): array {
		$clean = array();
		foreach ( is_array( $input ) ? $input : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$item  = self::clean_special_day( $row );
			$weeks = min( self::MAX_REPEAT_WEEKS, $item['repeat_weeks'] );
			unset( $item['repeat_weeks'] );
			$clean[] = $item;
			if ( $weeks > 1 && null !== $item['from'] && null !== $item['to'] && $item['to'] >= $item['from'] ) {
				for ( $week = 1; $week < $weeks; $week++ ) {
					$copy         = $item;
					$copy['id']   = 0;
					$copy['from'] = self::add_days( $item['from'], 7 * $week );
					$copy['to']   = self::add_days( $item['to'], 7 * $week );
					$clean[]      = $copy;
				}
			}
		}
		usort(
			$clean,
			static function ( array $a, array $b ): int {
				return (string) $a['from'] <=> (string) $b['from'];
			}
		);
		return $clean;
	}

	/**
	 * Clean one special day.
	 *
	 * @param array $row Raw special day.
	 * @return array{id: int, from: string|null, to: string|null, start: string|null, end: string|null, break: bool, break_start: string|null, break_end: string|null, all_services: bool, service_ids: int[], repeat_weeks: int}
	 */
	public static function clean_special_day( array $row ): array {
		$from  = self::date( $row['from'] ?? null );
		$to    = array_key_exists( 'to', $row ) && '' !== $row['to'] && null !== $row['to'] ? self::date( $row['to'] ) : $from;
		$weeks = isset( $row['repeat_weeks'] ) && is_numeric( $row['repeat_weeks'] ) ? (int) $row['repeat_weeks'] : 1;
		$brk   = self::flag( $row['break'] ?? false );
		return array(
			'id'           => isset( $row['id'] ) && is_numeric( $row['id'] ) ? max( 0, (int) $row['id'] ) : 0,
			'from'         => $from,
			'to'           => $to,
			'start'        => Validator::time( $row['start'] ?? null ),
			'end'          => Validator::time( $row['end'] ?? null ),
			'break'        => $brk,
			'break_start'  => $brk ? Validator::time( $row['break_start'] ?? null ) : null,
			'break_end'    => $brk ? Validator::time( $row['break_end'] ?? null ) : null,
			'all_services' => ! array_key_exists( 'all_services', $row ) || self::flag( $row['all_services'] ),
			'service_ids'  => Validator::ids( $row['service_ids'] ?? array() ),
			'repeat_weeks' => $weeks,
		);
	}

	/**
	 * What is wrong with one special day, or "" when it is fine.
	 *
	 * @param array $day Cleaned special day.
	 * @return string
	 */
	public static function special_day_error( array $day ): string {
		if ( isset( $day['repeat_weeks'] ) && ( $day['repeat_weeks'] < 1 || $day['repeat_weeks'] > self::MAX_REPEAT_WEEKS ) ) {
			/* translators: %d: most weeks. */
			return sprintf( __( 'Repeat it for 1 to %d weeks', 'bookalia' ), self::MAX_REPEAT_WEEKS );
		}
		if ( null === $day['from'] || null === $day['to'] ) {
			return __( 'Pick the dates', 'bookalia' );
		}
		if ( $day['to'] < $day['from'] ) {
			return __( 'The end date must be on or after the start date', 'bookalia' );
		}
		if ( self::days_between( $day['from'], $day['to'] ) >= self::MAX_RANGE_DAYS ) {
			return __( 'A special day range can be one year long at most', 'bookalia' );
		}
		if ( null === $day['start'] || null === $day['end'] || '24:00' === $day['start'] ) {
			return __( 'Pick a start and end time', 'bookalia' );
		}
		if ( $day['end'] <= $day['start'] ) {
			return __( 'The end time must be after the start time', 'bookalia' );
		}
		if ( $day['break'] && ( null === $day['break_start'] || null === $day['break_end'] || $day['break_end'] <= $day['break_start'] || $day['break_start'] < $day['start'] || $day['break_end'] > $day['end'] ) ) {
			return __( 'The break must be inside the hours', 'bookalia' );
		}
		if ( ! $day['all_services'] && ! $day['service_ids'] ) {
			return sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick at least one %s', 'bookalia' ), bookalia_term( 'service' ) );
		}
		return '';
	}

	/**
	 * Check a list of special days, including that no two overlap.
	 *
	 * @param array $days Cleaned special days, sorted by start date.
	 * @return array<string, string> "special_days.N" => message.
	 */
	public static function validate_special_days( array $days ): array {
		$check = new Validator();
		$days  = array_values( $days );
		foreach ( $days as $i => $day ) {
			$error = self::special_day_error( $day );
			if ( '' === $error ) {
				foreach ( $days as $j => $other ) {
					if ( $j !== $i && null !== $other['from'] && null !== $other['to'] && ! ( $day['to'] < $other['from'] || $day['from'] > $other['to'] ) ) {
						$error = __( 'These dates overlap another special day', 'bookalia' );
						break;
					}
				}
			}
			$check->check( '' !== $error, 'special_days.' . $i, $error );
		}
		return $check->errors();
	}

	/**
	 * Day name for a weekday from 0 (Monday) to 6 (Sunday).
	 *
	 * @param int $weekday Weekday.
	 * @return string
	 */
	public static function day_name( int $weekday ): string {
		$names = array( __( 'Monday', 'bookalia' ), __( 'Tuesday', 'bookalia' ), __( 'Wednesday', 'bookalia' ), __( 'Thursday', 'bookalia' ), __( 'Friday', 'bookalia' ), __( 'Saturday', 'bookalia' ), __( 'Sunday', 'bookalia' ) );
		return $names[ $weekday ] ?? '';
	}

	/**
	 * A real calendar date as "Y-m-d", or null.
	 *
	 * @param mixed $value Raw date.
	 * @return string|null
	 */
	public static function date( $value ): ?string {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $value ), $m ) ) {
			return null;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[0] : null;
	}

	/**
	 * A date plus some days. Dates have no time, so daylight saving never moves them.
	 *
	 * @param string $date Date "Y-m-d".
	 * @param int    $days Days to add.
	 * @return string
	 */
	public static function add_days( string $date, int $days ): string {
		return ( new DateTimeImmutable( $date . ' 12:00:00', new \DateTimeZone( 'UTC' ) ) )->modify( ( $days >= 0 ? '+' : '' ) . $days . ' days' )->format( 'Y-m-d' );
	}

	/**
	 * Whole days from one date to another.
	 *
	 * @param string $from Date.
	 * @param string $to   Date.
	 * @return int
	 */
	public static function days_between( string $from, string $to ): int {
		$utc = new \DateTimeZone( 'UTC' );
		return (int) ( new DateTimeImmutable( $from, $utc ) )->diff( new DateTimeImmutable( $to, $utc ) )->format( '%r%a' );
	}

	/**
	 * A yes or no value.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private static function flag( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'true', 'yes', 'on' ), true );
	}
}
