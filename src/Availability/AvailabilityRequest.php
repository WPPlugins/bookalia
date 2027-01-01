<?php
/**
 * Checks the input of GET bookalia/v1/availability.
 *
 * @package Bookalia
 */

namespace Bookalia\Availability;

defined( 'ABSPATH' ) || exit;

/**
 * Turns raw query args into clean values, or field => message errors.
 * Plain PHP, so it is easy to test. The route is public, so every value is checked.
 */
final class AvailabilityRequest {

	/**
	 * Longest date range in one request, both days included. Enough for a month view plus a week.
	 */
	public const MAX_DAYS = 42;

	/**
	 * Most different extras in one request.
	 */
	public const MAX_EXTRAS = 20;

	/**
	 * Most of one extra.
	 */
	public const MAX_QTY = 20;

	/**
	 * Service id.
	 *
	 * @var int
	 */
	public int $service = 0;

	/**
	 * The raw args. Add-ons can read more keys of their own from them.
	 *
	 * @var array
	 */
	public array $args = array();

	/**
	 * First local date, Y-m-d.
	 *
	 * @var string
	 */
	public string $from = '';

	/**
	 * Last local date, Y-m-d.
	 *
	 * @var string
	 */
	public string $to = '';

	/**
	 * Extras: extra id => quantity.
	 *
	 * @var array<int, int>
	 */
	public array $extras = array();

	/**
	 * Field => message.
	 *
	 * @var array<string, string>
	 */
	public array $errors = array();

	/**
	 * Read and check the raw args.
	 *
	 * @param array  $args  Raw args: service, from, to, extras.
	 * @param string $today Today in the business time zone, Y-m-d. Used when "from" is left out.
	 * @return self
	 */
	public static function from_args( array $args, string $today ): self {
		$req       = new self();
		$req->args = $args;

		$req->service = self::positive( $args['service'] ?? null );
		if ( ! $req->service ) {
			$req->error( 'service', sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick the %s', 'bookalia' ), bookalia_term( 'service' ) ) );
		}

		$from = isset( $args['from'] ) && '' !== $args['from'] ? self::date( $args['from'] ) : $today;
		$to   = isset( $args['to'] ) && '' !== $args['to'] ? self::date( $args['to'] ) : $from;
		if ( null === $from ) {
			$req->error( 'from', __( 'Pick a date', 'bookalia' ) );
		} elseif ( null === $to ) {
			$req->error( 'to', __( 'Pick a date', 'bookalia' ) );
		} elseif ( $to < $from ) {
			$req->error( 'to', __( 'The last date must be after the first date', 'bookalia' ) );
		} elseif ( self::days_between( $from, $to ) + 1 > self::MAX_DAYS ) {
			/* translators: %d: most days in one search. */
			$req->error( 'to', sprintf( __( 'Pick up to %d days at a time', 'bookalia' ), self::MAX_DAYS ) );
		}
		$req->from = (string) $from;
		$req->to   = (string) $to;

		$extras = self::extras( $args['extras'] ?? array() );
		if ( null === $extras ) {
			$req->error( 'extras', __( 'Check the extras', 'bookalia' ) );
		} elseif ( count( $extras ) > self::MAX_EXTRAS ) {
			/* translators: %d: most extras. */
			$req->error( 'extras', sprintf( __( 'Pick up to %d extras', 'bookalia' ), self::MAX_EXTRAS ) );
		} else {
			$req->extras = $extras;
		}

		return $req;
	}

	/**
	 * Whether every value is fine.
	 *
	 * @return bool
	 */
	public function ok(): bool {
		return ! $this->errors;
	}

	/**
	 * Add an error. A field keeps its first error.
	 *
	 * @param string $field   Field.
	 * @param string $message Message people see.
	 * @return void
	 */
	public function error( string $field, string $message ): void {
		if ( ! isset( $this->errors[ $field ] ) ) {
			$this->errors[ $field ] = $message;
		}
	}

	/**
	 * Days from one date to another.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return int
	 */
	public static function days_between( string $from, string $to ): int {
		$utc = new \DateTimeZone( 'UTC' );
		return (int) ( new \DateTimeImmutable( $from, $utc ) )->diff( new \DateTimeImmutable( $to, $utc ) )->format( '%r%a' );
	}

	/**
	 * A positive whole number, or 0. Also for add-ons that read their own args.
	 *
	 * @param mixed $value Raw value.
	 * @return int
	 */
	public static function positive( $value ): int {
		if ( is_int( $value ) ) {
			return max( 0, $value );
		}
		if ( is_string( $value ) && preg_match( '/^\d{1,9}$/', trim( $value ) ) ) {
			return (int) trim( $value );
		}
		return 0;
	}

	/**
	 * A real date as Y-m-d, or null.
	 *
	 * @param mixed $value Raw value.
	 * @return string|null
	 */
	private static function date( $value ): ?string {
		if ( ! is_string( $value ) || ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', trim( $value ), $m ) ) {
			return null;
		}
		return checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $m[0] : null;
	}

	/**
	 * Extras as id => quantity. Accepts "3,5:2", array( 3, 5 ), array( 3 => 1, 5 => 2 ) and
	 * array( array( 'id' => 5, 'qty' => 2 ) ). Null when something is wrong.
	 *
	 * @param mixed $value Raw value.
	 * @return array<int, int>|null
	 */
	private static function extras( $value ): ?array {
		if ( '' === $value || null === $value ) {
			return array();
		}
		$pairs = array();
		if ( is_string( $value ) ) {
			foreach ( explode( ',', $value ) as $part ) {
				$bits    = explode( ':', trim( $part ), 2 );
				$pairs[] = array( $bits[0], $bits[1] ?? '1' );
			}
		} elseif ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				if ( is_array( $item ) ) {
					$pairs[] = array( $item['id'] ?? '', $item['qty'] ?? '1' );
				} elseif ( is_int( $key ) && array_is_list( $value ) ) {
					$pairs[] = array( $item, '1' );
				} else {
					$pairs[] = array( $key, $item );
				}
			}
		} else {
			return null;
		}

		$out = array();
		foreach ( $pairs as $pair ) {
			$id  = self::positive( is_int( $pair[0] ) ? $pair[0] : \Bookalia\Support\HookInput::raw( $pair[0] ) );
			$qty = self::positive( is_int( $pair[1] ) ? $pair[1] : ( is_scalar( $pair[1] ) ? (string) $pair[1] : '' ) );
			if ( ! $id || ! $qty || $qty > self::MAX_QTY ) {
				return null;
			}
			$out[ $id ] = ( $out[ $id ] ?? 0 ) + $qty;
			if ( $out[ $id ] > self::MAX_QTY ) {
				return null;
			}
		}
		return $out;
	}
}
