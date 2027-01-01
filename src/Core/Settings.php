<?php
/**
 * Settings for the core and each module.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * One option per module (bookalia_settings_{module}), with a schema that
 * gives every key a type and a default. Values are always sanitised before
 * they are saved, and bad values fall back to the default.
 */
final class Settings {

	public const TYPES = array( 'bool', 'int', 'string', 'text', 'email', 'url', 'color', 'enum', 'timezone', 'money_cents', 'time' );

	/**
	 * Schemas keyed by module.
	 *
	 * @var array<string, array<string, array>>
	 */
	private array $schemas = array();

	/**
	 * Register the schema for a module.
	 *
	 * Each field: type (one of TYPES), default, and optional choices, min, max.
	 *
	 * @param string $module Module key, for example "general".
	 * @param array  $schema Key => field.
	 * @return void
	 */
	public function register( string $module, array $schema ): void {
		foreach ( $schema as $key => $field ) {
			$field['type'] = in_array( $field['type'] ?? '', self::TYPES, true ) ? $field['type'] : 'string';
			if ( ! array_key_exists( 'default', $field ) ) {
				$field['default'] = null;
			}
			$schema[ $key ] = $field;
		}
		$this->schemas[ $module ] = $schema;
	}

	/**
	 * The schema for a module.
	 *
	 * @param string $module Module key.
	 * @return array
	 */
	public function schema( string $module ): array {
		return $this->schemas[ $module ] ?? array();
	}

	/**
	 * Option name for a module.
	 *
	 * @param string $module Module key.
	 * @return string
	 */
	public static function option_name( string $module ): string {
		return 'bookalia_settings_' . $module;
	}

	/**
	 * All settings for a module, defaults filled in.
	 *
	 * @param string $module Module key.
	 * @return array
	 */
	public function all( string $module ): array {
		$stored = get_option( self::option_name( $module ), array() );
		return $this->sanitize( $module, is_array( $stored ) ? $stored : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $module Module key.
	 * @param string $key    Setting key.
	 * @return mixed Null when the key is not in the schema.
	 */
	public function get( string $module, string $key ) {
		$all = $this->all( $module );
		return $all[ $key ] ?? null;
	}

	/**
	 * Save some settings. Keys left out keep their current value.
	 *
	 * @param string $module Module key.
	 * @param array  $values Key => new value.
	 * @return array The saved settings.
	 */
	public function update( string $module, array $values ): array {
		$saved = $this->sanitize( $module, array_merge( $this->all( $module ), $values ) );
		update_option( self::option_name( $module ), $saved, false );
		return $saved;
	}

	/**
	 * Clean a full set of values against the schema. Unknown keys are dropped.
	 *
	 * @param string $module Module key.
	 * @param array  $values Raw values.
	 * @return array
	 */
	public function sanitize( string $module, array $values ): array {
		$clean = array();
		foreach ( $this->schema( $module ) as $key => $field ) {
			$clean[ $key ] = array_key_exists( $key, $values )
				? $this->sanitize_value( $field, $values[ $key ] )
				: $field['default'];
		}
		return $clean;
	}

	/**
	 * Clean one value. Returns the default when the value is not valid.
	 *
	 * @param array $field Schema field.
	 * @param mixed $value Raw value.
	 * @return mixed
	 */
	private function sanitize_value( array $field, $value ) {
		$default = $field['default'];

		switch ( $field['type'] ) {
			case 'bool':
				$bool = filter_var( $value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE );
				return null === $bool ? $default : $bool;

			case 'int':
				if ( ! is_numeric( $value ) ) {
					return $default;
				}
				$int = (int) $value;
				if ( isset( $field['min'] ) ) {
					$int = max( (int) $field['min'], $int );
				}
				if ( isset( $field['max'] ) ) {
					$int = min( (int) $field['max'], $int );
				}
				return $int;

			case 'money_cents':
				if ( ! is_numeric( $value ) || (int) $value < 0 ) {
					return $default;
				}
				return (int) $value;

			case 'text':
				return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : $default;

			case 'email':
				if ( ! is_scalar( $value ) ) {
					return $default;
				}
				$email = sanitize_email( (string) $value );
				return ( '' === $email || is_email( $email ) ) ? $email : $default;

			case 'url':
				return is_scalar( $value ) ? esc_url_raw( (string) $value ) : $default;

			case 'color':
				$color = is_scalar( $value ) ? sanitize_hex_color( (string) $value ) : null;
				return $color ? $color : $default;

			case 'enum':
				$choices = (array) ( $field['choices'] ?? array() );
				return ( is_scalar( $value ) && in_array( (string) $value, array_map( 'strval', $choices ), true ) ) ? (string) $value : $default;

			case 'time':
				return ( is_string( $value ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ) ? $value : $default;

			case 'timezone':
				return ( is_string( $value ) && in_array( $value, timezone_identifiers_list(), true ) ) ? $value : $default;

			case 'string':
			default:
				return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : $default;
		}
	}

	/**
	 * The time zone of the WordPress site, as a name from the list. A site that only has an offset,
	 * like UTC+10, gets a place that keeps that time all year. The owner can pick another one.
	 *
	 * @return string
	 */
	private static function site_zone(): string {
		static $found = array();
		$name         = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : 'UTC';
		if ( isset( $found[ $name ] ) ) {
			return $found[ $name ];
		}
		$found[ $name ] = 'UTC';
		if ( in_array( $name, timezone_identifiers_list(), true ) ) {
			$found[ $name ] = $name;
		} elseif ( preg_match( '/^([+-])(\d{2}):(\d{2})$/', $name, $m ) ) {
			$want = ( '-' === $m[1] ? -1 : 1 ) * ( (int) $m[2] * HOUR_IN_SECONDS + (int) $m[3] * MINUTE_IN_SECONDS );
			$now  = new \DateTimeImmutable( '@' . time() );
			$half = $now->modify( '+6 months' );
			foreach ( 0 === $want ? array() : timezone_identifiers_list( \DateTimeZone::ALL & ~\DateTimeZone::ANTARCTICA ) as $place ) {
				$zone = new \DateTimeZone( $place );
				if ( $zone->getOffset( $now ) === $want && $zone->getOffset( $half ) === $want ) {
					$found[ $name ] = $place;
					break;
				}
			}
		}
		return $found[ $name ];
	}

	/**
	 * Schema for the general settings.
	 *
	 * @return array
	 */
	public static function general_schema(): array {
		return array(
			'business_name' => array(
				'type'    => 'string',
				'default' => '',
			),
			'address'       => array(
				'type'    => 'text',
				'default' => '',
			),
			'phone'         => array(
				'type'    => 'string',
				'default' => '',
			),
			'email'         => array(
				'type'    => 'email',
				'default' => '',
			),
			'timezone'      => array(
				'type'    => 'timezone',
				'default' => self::site_zone(),
			),
			'currency'      => array(
				'type'    => 'enum',
				'default' => 'USD',
				'choices' => self::currencies(),
			),
			'week_start'    => array(
				'type'    => 'enum',
				'default' => 'monday',
				'choices' => array( 'monday', 'sunday' ),
			),
			'remove_data'   => array(
				'type'    => 'bool',
				'default' => false,
			),
			'create_pages'  => array(
				'type'    => 'bool',
				'default' => true,
			),
		);
	}

	/**
	 * Currency codes people can pick.
	 *
	 * @return string[]
	 */
	public static function currencies(): array {
		$codes = array( 'USD', 'AUD', 'NZD', 'CAD', 'GBP', 'EUR', 'CHF', 'SEK', 'NOK', 'DKK', 'PLN', 'AED', 'SAR', 'QAR', 'INR', 'PKR', 'SGD', 'MYR', 'HKD', 'JPY', 'CNY', 'KRW', 'THB', 'PHP', 'IDR', 'TWD', 'ZAR', 'NGN', 'KES', 'BRL', 'MXN', 'BDT', 'LKR', 'NPR', 'VND', 'EGP', 'MAD', 'TRY', 'UAH', 'ILS', 'CZK', 'HUF', 'RON', 'GHS', 'TZS', 'UGX', 'RWF', 'ZMW', 'ETB', 'MUR', 'XOF', 'XAF', 'ARS', 'CLP', 'COP', 'PEN', 'KZT', 'GEL' );

		/**
		 * Filter the list of currency codes.
		 *
		 * @param string[] $codes ISO 4217 codes.
		 */
		return (array) apply_filters( 'bookalia_currencies', $codes );
	}
}
