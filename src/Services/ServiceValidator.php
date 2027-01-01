<?php
/**
 * Cleans and checks service input.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

use Bookalia\Rest\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Messages and their order come from the service form in the design.
 */
final class ServiceValidator {

	public const STATUSES   = array( 'active', 'inactive' );
	public const MIN_LENGTH = 5;
	public const MAX_LENGTH = 600;
	public const MAX_BUFFER = 240;
	public const MAX_PEOPLE = 50;
	public const MAX_NOTICE = 525600;

	/**
	 * Most bookings of one service in one day.
	 */
	public const MAX_PER_DAY = 500;

	/**
	 * Whole number fields and their limits. Values outside the limits are kept so
	 * validate() can say so.
	 */
	private const INTS = array( 'duration_min', 'buffer_before_min', 'buffer_after_min', 'capacity', 'min_notice_min', 'reschedule_notice_min', 'cancel_notice_min', 'sort', 'step_min' );

	/**
	 * Default status for website bookings of one service. Empty follows Booking rules.
	 */
	public const WEB_STATUSES = array( '', 'confirmed', 'pending' );

	/**
	 * Most days off rows one service can have.
	 */
	public const MAX_DAYS_OFF = 60;

	/**
	 * Clean the keys that are present. Keys left out stay out, so an edit can
	 * send only what changed. A price that is not a number becomes null.
	 *
	 * @param array  $input    Raw input.
	 * @param string $currency ISO 4217 code from the general settings.
	 * @return array
	 */
	public static function clean( array $input, string $currency ): array {
		$clean = array();

		if ( array_key_exists( 'name', $input ) ) {
			$clean['name'] = mb_substr( trim( self::text( $input['name'] ) ), 0, 191 );
		}
		if ( array_key_exists( 'description', $input ) ) {
			$clean['description'] = is_scalar( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '';
		}
		foreach ( array( 'category_id', 'photo_id' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = is_numeric( $input[ $key ] ) ? max( 0, (int) $input[ $key ] ) : 0;
			}
		}
		if ( array_key_exists( 'price', $input ) ) {
			$clean['price_cents'] = Money::to_cents( $input['price'], $currency );
		} elseif ( array_key_exists( 'price_cents', $input ) ) {
			$clean['price_cents'] = self::cents( $input['price_cents'] );
		}
		foreach ( self::INTS as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = is_numeric( $input[ $key ] ) ? (int) $input[ $key ] : -1;
			}
		}
		if ( array_key_exists( 'max_per_day', $input ) ) {
			// Most bookings in one day: empty means no limit (0).
			$raw                  = is_scalar( $input['max_per_day'] ) ? trim( (string) $input['max_per_day'] ) : '';
			$clean['max_per_day'] = '' === $raw ? 0 : ( ctype_digit( $raw ) ? (int) $raw : -1 );
		}
		foreach ( array( 'show_online', 'show_price' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = rest_sanitize_boolean( $input[ $key ] );
			}
		}
		if ( array_key_exists( 'status', $input ) ) {
			$clean['status'] = self::text( $input['status'] );
		}
		if ( array_key_exists( 'place', $input ) ) {
			$clean['place'] = is_scalar( $input['place'] ) ? (string) $input['place'] : '';
		}
		if ( array_key_exists( 'meeting_link', $input ) ) {
			$clean['meeting_link'] = Places::link( $input['meeting_link'] );
		}
		foreach ( array( 'available_from', 'available_to' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = self::date( $input[ $key ] );
			}
		}
		if ( array_key_exists( 'extra_ids', $input ) ) {
			$clean['extra_ids'] = Validator::ids( $input['extra_ids'] );
		}
		// Price range shown on the website. It never changes what is charged.
		foreach ( array(
			'price_from' => 'price_min_cents',
			'price_to'   => 'price_max_cents',
		) as $key => $column ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $column ] = '' === trim( is_scalar( $input[ $key ] ) ? (string) $input[ $key ] : '' ) ? 0 : Money::to_cents( $input[ $key ], $currency );
			} elseif ( array_key_exists( $column, $input ) ) {
				// The same range in cents, as the API returns it. 0 clears it.
				$clean[ $column ] = self::cents( $input[ $column ] );
			}
		}
		if ( array_key_exists( 'web_status', $input ) ) {
			$clean['web_status'] = is_scalar( $input['web_status'] ) ? sanitize_key( (string) $input['web_status'] ) : 'x';
		}
		if ( array_key_exists( 'own_hours', $input ) ) {
			$clean['own_hours'] = rest_sanitize_boolean( $input['own_hours'] );
		}
		if ( array_key_exists( 'hours', $input ) ) {
			$clean['hours'] = self::hours( $input['hours'] );
		}
		if ( array_key_exists( 'days_off', $input ) ) {
			$clean['days_off'] = self::days_off( $input['days_off'] );
		}
		return $clean;
	}

	/**
	 * Weekly hours rows: weekday 0 (Monday) to 6, start and end as H:i. Bad rows keep a
	 * false time so validate() can say so.
	 *
	 * @param mixed $raw List of { weekday, start, end }.
	 * @return array
	 */
	public static function hours( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$out[] = array(
				'weekday' => is_numeric( $row['weekday'] ?? null ) ? (int) $row['weekday'] : -1,
				'start'   => self::time( $row['start'] ?? '' ),
				'end'     => self::time( $row['end'] ?? '' ),
			);
		}
		return array_slice( $out, 0, 21 );
	}

	/**
	 * Days off rows: from, to (Y-m-d) and a short note.
	 *
	 * @param mixed $raw List of { from, to, note }.
	 * @return array
	 */
	public static function days_off( $raw ): array {
		$out = array();
		foreach ( is_array( $raw ) ? array_values( $raw ) : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$from  = self::date( $row['from'] ?? '' );
			$to    = self::date( $row['to'] ?? '' );
			$out[] = array(
				'from' => $from,
				'to'   => null === $to ? $from : $to,
				'note' => mb_substr( self::text( $row['note'] ?? '' ), 0, 191 ),
			);
		}
		return $out;
	}

	/**
	 * A time as H:i, or false.
	 *
	 * @param mixed $value Raw time.
	 * @return string|false
	 */
	private static function time( $value ) {
		$text = is_scalar( $value ) ? substr( trim( (string) $value ), 0, 5 ) : '';
		if ( '24:00' === $text ) {
			return $text;
		}
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $text ) ? $text : false;
	}

	/**
	 * Check a full, cleaned service.
	 *
	 * @param array $service Cleaned service, with every field.
	 * @param array $context name_taken (bool), category_ok (bool), currency (string).
	 * @return array<string, string> Field => message, in the order of the form.
	 */
	public static function validate( array $service, array $context ): array {
		$check  = new Validator();
		$price  = $service['price_cents'] ?? null;
		$length = (int) ( $service['duration_min'] ?? 0 );

		$check->required( $service['name'] ?? '', 'name', sprintf( /* translators: %s: business word, like service or client. */ __( 'Add the %s name', 'bookalia' ), bookalia_term( 'service' ) ) )
			->check( ! empty( $context['name_taken'] ), 'name', sprintf( /* translators: %s: business word, like service or client. */ __( 'Another %s already has this name', 'bookalia' ), bookalia_term( 'service' ) ) )
			->check( empty( $context['category_ok'] ), 'category_id', __( 'Pick or add a category', 'bookalia' ) )
			->check( null === $price || $price < 0, 'price', __( 'Add a price, or 0 if it is free', 'bookalia' ) )
			->check( $length < self::MIN_LENGTH || $length > self::MAX_LENGTH, 'duration_min', __( 'Set how long it takes', 'bookalia' ) );

		$check->check( self::out_of( $service['buffer_before_min'] ?? 0, 0, self::MAX_BUFFER ), 'buffer_before_min', __( 'Free time before must be 0 to 240 minutes', 'bookalia' ) )
			->check( self::out_of( $service['buffer_after_min'] ?? 0, 0, self::MAX_BUFFER ), 'buffer_after_min', __( 'Clean up time after must be 0 to 240 minutes', 'bookalia' ) )
			->check( self::out_of( $service['capacity'] ?? 1, 1, self::MAX_PEOPLE ), 'capacity', __( 'People at the same time must be 1 to 50', 'bookalia' ) );

		$from = $service['available_from'] ?? null;
		$to   = $service['available_to'] ?? null;
		$check->check( ( null === $from ) !== ( null === $to ) || ( null !== $from && $to < $from ) || false === $from || false === $to, 'available_to', __( 'The end date must be on or after the start date', 'bookalia' ) )
			->check( ! in_array( $service['status'] ?? '', self::STATUSES, true ), 'status', __( 'Pick a status from the list', 'bookalia' ) )
			->check( ! in_array( $service['place'] ?? Places::BUSINESS, Places::ALL, true ), 'place', __( 'Pick where it happens', 'bookalia' ) );
		foreach ( array( 'min_notice_min', 'reschedule_notice_min', 'cancel_notice_min' ) as $key ) {
			$check->check( self::out_of( $service[ $key ] ?? 0, 0, self::MAX_NOTICE ), $key, __( 'Pick a time from the list', 'bookalia' ) );
		}
		$check->check( self::out_of( $service['max_per_day'] ?? 0, 0, self::MAX_PER_DAY ), 'max_per_day', __( 'Most bookings in one day must be a whole number from 0 to 500. Leave it empty for no limit.', 'bookalia' ) );

		$low  = $service['price_min_cents'] ?? 0;
		$high = $service['price_max_cents'] ?? 0;
		$check->check( null === $low || null === $high || (int) $low < 0 || (int) $high < 0, 'price_from', __( 'The price range must be 0 or more', 'bookalia' ) )
			->check( (int) $low > 0 && (int) $high > 0 && (int) $high < (int) $low, 'price_to', __( 'The highest price must be more than the lowest', 'bookalia' ) )
			->check( ! in_array( (int) ( $service['step_min'] ?? 0 ), array_merge( array( 0 ), \Bookalia\Bookings\BookingRules::STEPS ), true ), 'step_min', __( 'Pick a time slot step from the list', 'bookalia' ) )
			->check( ! in_array( (string) ( $service['web_status'] ?? '' ), self::WEB_STATUSES, true ), 'web_status', __( 'Pick a status from the list', 'bookalia' ) );

		foreach ( (array) ( $service['hours'] ?? array() ) as $row ) {
			if ( $row['weekday'] < 0 || $row['weekday'] > 6 || false === $row['start'] || false === $row['end'] || $row['end'] <= $row['start'] ) {
				$check->check( true, 'hours', __( 'Each day needs a start time before its end time', 'bookalia' ) );
				break;
			}
		}
		$off = (array) ( $service['days_off'] ?? array() );
		$check->check( count( $off ) > self::MAX_DAYS_OFF, 'days_off', __( 'You can add up to 60 days off', 'bookalia' ) );
		foreach ( $off as $row ) {
			if ( ! $row['from'] || ! $row['to'] || $row['to'] < $row['from'] ) {
				$check->check( true, 'days_off', __( 'Each day off needs a date, and the end on or after the start', 'bookalia' ) );
				break;
			}
		}

		return $check->errors();
	}

	/**
	 * Plain text from a scalar.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function text( $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * A whole number of cents, or null.
	 *
	 * @param mixed $value Raw value.
	 * @return int|null
	 */
	private static function cents( $value ): ?int {
		if ( is_int( $value ) || ( is_string( $value ) && preg_match( '/^\d+$/', $value ) ) ) {
			return (int) $value;
		}
		return null;
	}

	/**
	 * A date as Y-m-d, null when empty, false when it is not a real date.
	 *
	 * @param mixed $value Raw date.
	 * @return string|null|false
	 */
	private static function date( $value ) {
		$text = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( '' === $text ) {
			return null;
		}
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $text, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return false;
		}
		return $text;
	}

	/**
	 * Whether a number is outside the limits.
	 *
	 * @param mixed $value Number.
	 * @param int   $min   Lowest allowed.
	 * @param int   $max   Highest allowed.
	 * @return bool
	 */
	private static function out_of( $value, int $min, int $max ): bool {
		return (int) $value < $min || (int) $value > $max;
	}
}
