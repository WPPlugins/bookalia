<?php
/**
 * Collects validation errors for one request.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Field => message, first error per field wins, in the order they were added.
 */
final class Validator {

	/**
	 * Errors keyed by field.
	 *
	 * @var array<string, string>
	 */
	private array $errors = array();

	/**
	 * Add an error. A field keeps its first error.
	 *
	 * @param string $field   Field key.
	 * @param string $message Message people see.
	 * @return self
	 */
	public function add( string $field, string $message ): self {
		if ( ! isset( $this->errors[ $field ] ) ) {
			$this->errors[ $field ] = $message;
		}
		return $this;
	}

	/**
	 * Add an error when a condition is true.
	 *
	 * @param bool   $failed  Whether the check failed.
	 * @param string $field   Field key.
	 * @param string $message Message people see.
	 * @return self
	 */
	public function check( bool $failed, string $field, string $message ): self {
		return $failed ? $this->add( $field, $message ) : $this;
	}

	/**
	 * Error when the value is empty after trimming.
	 *
	 * @param mixed  $value   Value.
	 * @param string $field   Field key.
	 * @param string $message Message people see.
	 * @return self
	 */
	public function required( $value, string $field, string $message ): self {
		return $this->check( '' === trim( is_scalar( $value ) ? (string) $value : '' ), $field, $message );
	}

	/**
	 * Error when a phone number has some digits, but fewer than $min.
	 *
	 * @param string $value   Phone number.
	 * @param string $field   Field key.
	 * @param string $message Message people see.
	 * @param int    $min     Fewest digits allowed.
	 * @return self
	 */
	public function phone( string $value, string $field, string $message, int $min = 8 ): self {
		$digits = strlen( self::digits( $value ) );
		return $this->check( $digits > 0 && $digits < $min, $field, $message );
	}

	/**
	 * Whether there are errors.
	 *
	 * @return bool
	 */
	public function failed(): bool {
		return ! empty( $this->errors );
	}

	/**
	 * All errors.
	 *
	 * @return array<string, string>
	 */
	public function errors(): array {
		return $this->errors;
	}

	/**
	 * Only the digits in a string.
	 *
	 * @param string $value Any text.
	 * @return string
	 */
	public static function digits( string $value ): string {
		return (string) preg_replace( '/\D+/', '', $value );
	}

	/**
	 * A 24 hour time as HH:MM, or null when it is not a valid time.
	 * Accepts H:MM, HH:MM and HH:MM:SS.
	 *
	 * @param mixed $value Raw time.
	 * @return string|null
	 */
	public static function time( $value ): ?string {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{1,2}):(\d{2})(?::(\d{2}))?$/', trim( $value ), $m ) ) {
			return null;
		}
		$hour   = (int) $m[1];
		$minute = (int) $m[2];
		if ( 24 === $hour && 0 === $minute ) {
			return '24:00';
		}
		if ( $hour > 23 || $minute > 59 ) {
			return null;
		}
		return sprintf( '%02d:%02d', $hour, $minute );
	}

	/**
	 * Unique positive whole numbers from a list.
	 *
	 * @param mixed $value Raw list.
	 * @return int[]
	 */
	public static function ids( $value ): array {
		$ids = array();
		foreach ( (array) $value as $id ) {
			if ( is_numeric( $id ) && (int) $id > 0 ) {
				$ids[ (int) $id ] = (int) $id;
			}
		}
		return array_values( $ids );
	}
}
