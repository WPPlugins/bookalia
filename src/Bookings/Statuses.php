<?php
/**
 * Booking statuses: the built-in ones and the owner's own.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

defined( 'ABSPATH' ) || exit;

/**
 * Built-in statuses always exist. Custom statuses (like Checked in or Running late) are
 * saved in one option. A status either holds the time in the calendar or frees it.
 */
final class Statuses {

	public const OPTION = 'bookalia_custom_statuses';

	/**
	 * Status rules for the built-in statuses: key => holds, pending, hide.
	 */
	public const RULES_OPTION = 'bookalia_status_rules';

	/**
	 * Statuses that never hold time, whatever the rules say.
	 */
	public const NEVER_HOLD = array( 'cancelled' );

	public const MAX_CUSTOM = 20;

	/**
	 * Statuses whose time is free for other bookings. Kept for older data too.
	 */
	public const ALWAYS_FREE = array( 'cancelled', 'rejected', 'declined', 'expired' );

	/**
	 * The built-in statuses: key => array( label, colour, holds time ).
	 *
	 * @return array<string, array{label: string, color: string, holds: bool, pending: bool, hide: bool, builtin: bool}>
	 */
	public static function builtin(): array {
		$rows  = array(
			'pending'     => self::row( __( 'To confirm', 'bookalia' ), '#D68C14', true, true ),
			'confirmed'   => self::row( __( 'Confirmed', 'bookalia' ), '#2563EB', true ),
			'arrived'     => self::row( __( 'Arrived', 'bookalia' ), '#0D9488', true ),
			'in_progress' => self::row( __( 'In progress', 'bookalia' ), '#2563EB', true ),
			'completed'   => self::row( __( 'Completed', 'bookalia' ), '#16A34A', true ),
			'no_show'     => self::row( __( 'No-show', 'bookalia' ), '#DC2626', true ),
			'cancelled'   => self::row( __( 'Cancelled', 'bookalia' ), '#5F6079', false, false, true ),
			// A guest's website booking waiting for them to confirm their email (Booking rules).
			// It holds the time only until bookings.hold_until.
			'email_wait'  => self::row( __( 'Waiting for email', 'bookalia' ), '#9A8C6E', true ),
		);
		$rules = get_option( self::RULES_OPTION, array() );
		foreach ( is_array( $rules ) ? $rules : array() as $key => $rule ) {
			if ( ! isset( $rows[ $key ] ) || ! is_array( $rule ) ) {
				continue;
			}
			foreach ( array( 'holds', 'pending', 'hide' ) as $flag ) {
				if ( isset( $rule[ $flag ] ) ) {
					$rows[ $key ][ $flag ] = (bool) $rule[ $flag ];
				}
			}
			if ( in_array( $key, self::NEVER_HOLD, true ) ) {
				$rows[ $key ]['holds'] = false;
			}
		}
		return $rows;
	}

	/**
	 * Save the rules of the built-in statuses: whether each one blocks time, shows on the
	 * pending list or is hidden on the calendar.
	 *
	 * @param mixed $rows List of { key, holds, pending, hide }.
	 * @return void
	 */
	public static function save_rules( $rows ): void {
		$keys = array( 'pending', 'confirmed', 'in_progress', 'completed', 'no_show', 'cancelled' );
		$out  = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$key = is_array( $row ) ? sanitize_key( (string) ( $row['key'] ?? '' ) ) : '';
			if ( ! in_array( $key, $keys, true ) ) {
				continue;
			}
			$out[ $key ] = array(
				'holds'   => ! in_array( $key, self::NEVER_HOLD, true ) && rest_sanitize_boolean( $row['holds'] ?? true ),
				'pending' => rest_sanitize_boolean( $row['pending'] ?? false ),
				'hide'    => rest_sanitize_boolean( $row['hide'] ?? false ),
			);
		}
		update_option( self::RULES_OPTION, $out, false );
	}

	/**
	 * Status keys that show on the "To confirm" list and count.
	 *
	 * @return string[]
	 */
	public static function pending_keys(): array {
		$out = array();
		foreach ( self::all() as $key => $status ) {
			if ( ! empty( $status['pending'] ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Status keys hidden on the calendar.
	 *
	 * @return string[]
	 */
	public static function hidden_keys(): array {
		$out = array();
		foreach ( self::all() as $key => $status ) {
			if ( ! empty( $status['hide'] ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Every status, built-in first, then the owner's own.
	 *
	 * @return array<string, array{label: string, color: string, holds: bool, pending: bool, hide: bool, builtin: bool}>
	 */
	public static function all(): array {
		$all = self::builtin();
		foreach ( self::custom() as $key => $status ) {
			if ( ! isset( $all[ $key ] ) ) {
				$all[ $key ] = $status;
			}
		}
		return $all;
	}

	/**
	 * The owner's own statuses.
	 *
	 * @return array<string, array{label: string, color: string, holds: bool, pending: bool, hide: bool, builtin: bool}>
	 */
	public static function custom(): array {
		$stored = get_option( self::OPTION, array() );
		$out    = array();
		foreach ( is_array( $stored ) ? $stored : array() as $row ) {
			if ( ! is_array( $row ) || empty( $row['key'] ) || empty( $row['label'] ) ) {
				continue;
			}
			$out[ (string) $row['key'] ] = array(
				'label'   => (string) $row['label'],
				'color'   => (string) ( $row['color'] ?? '#5F6079' ),
				'holds'   => ! empty( $row['holds'] ),
				'pending' => ! empty( $row['pending'] ),
				'hide'    => ! empty( $row['hide'] ),
				'builtin' => false,
			);
		}
		return $out;
	}

	/**
	 * Whether a key is a status.
	 *
	 * @param string $key Status key.
	 * @return bool
	 */
	public static function exists( string $key ): bool {
		return isset( self::all()[ $key ] );
	}

	/**
	 * Status keys whose time is free for other bookings.
	 *
	 * @return string[]
	 */
	public static function free(): array {
		$free = self::ALWAYS_FREE;
		foreach ( self::all() as $key => $status ) {
			if ( ! $status['holds'] ) {
				$free[] = $key;
			}
		}
		return array_values( array_unique( $free ) );
	}

	/**
	 * A status label, or the key when it is unknown.
	 *
	 * @param string $key Status key.
	 * @return string
	 */
	public static function label( string $key ): string {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ]['label'] : $key;
	}

	/**
	 * Clean and check the owner's own statuses.
	 *
	 * @param mixed $rows Raw list of { key?, label, color, holds }.
	 * @return array{0: array, 1: array<string, string>} Clean rows and errors.
	 */
	public static function clean_custom( $rows ): array {
		$clean  = array();
		$errors = array();
		$seen   = array_change_key_case( array_flip( array_map( 'strtolower', wp_list_pluck( self::builtin(), 'label' ) ) ) );
		$keys   = array();
		foreach ( is_array( $rows ) ? array_values( $rows ) : array() as $i => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$label = trim( sanitize_text_field( is_scalar( $row['label'] ?? null ) ? (string) $row['label'] : '' ) );
			$label = mb_substr( $label, 0, 40 );
			$color = sanitize_hex_color( is_scalar( $row['color'] ?? null ) ? (string) $row['color'] : '' );
			$key   = sanitize_key( is_scalar( $row['key'] ?? null ) ? (string) $row['key'] : '' );
			if ( '' === $key || isset( self::builtin()[ $key ] ) ) {
				$key = sanitize_key( 'c_' . str_replace( '-', '_', sanitize_title( $label ) ) );
			}
			if ( '' === $label ) {
				$errors[ 'statuses.' . $i ] = __( 'Give each status a name', 'bookalia' );
				continue;
			}
			if ( isset( $seen[ strtolower( $label ) ] ) ) {
				$errors[ 'statuses.' . $i ] = __( 'Each status needs its own name', 'bookalia' );
				continue;
			}
			$seen[ strtolower( $label ) ] = true;
			$base                         = $key;
			for ( $n = 2; isset( $keys[ $key ] ); $n++ ) {
				$key = $base . '_' . $n;
			}
			$keys[ $key ] = true;
			$clean[]      = array(
				'key'     => $key,
				'label'   => $label,
				'color'   => $color ? $color : '#5F6079',
				'holds'   => ! isset( $row['holds'] ) || rest_sanitize_boolean( $row['holds'] ),
				'pending' => rest_sanitize_boolean( $row['pending'] ?? false ),
				'hide'    => rest_sanitize_boolean( $row['hide'] ?? false ),
			);
		}
		if ( count( $clean ) > self::MAX_CUSTOM ) {
			/* translators: %d: most custom statuses. */
			$errors['statuses'] = sprintf( __( 'You can have up to %d of your own statuses', 'bookalia' ), self::MAX_CUSTOM );
		}
		return array( $clean, $errors );
	}

	/**
	 * Save the owner's own statuses.
	 *
	 * @param array $rows Clean rows from clean_custom().
	 * @return void
	 */
	public static function save_custom( array $rows ): void {
		update_option( self::OPTION, array_values( $rows ), false );
	}

	/**
	 * For the admin app: every status as a list.
	 *
	 * @return array<int, array{key: string, label: string, color: string, holds: bool, builtin: bool}>
	 */
	public static function for_api(): array {
		$out = array();
		foreach ( self::all() as $key => $status ) {
			$out[] = array_merge( array( 'key' => $key ), $status );
		}
		return $out;
	}

	/**
	 * One status row.
	 *
	 * @param string $label   Label.
	 * @param string $color   Colour.
	 * @param bool   $holds   Holds the time.
	 * @param bool   $pending Shows on the "To confirm" list.
	 * @param bool   $hide    Hidden on the calendar.
	 * @return array
	 */
	private static function row( string $label, string $color, bool $holds, bool $pending = false, bool $hide = false ): array {
		return array(
			'label'   => $label,
			'color'   => $color,
			'holds'   => $holds,
			'pending' => $pending,
			'hide'    => $hide,
			'builtin' => true,
		);
	}
}
