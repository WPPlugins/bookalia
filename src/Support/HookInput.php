<?php
/**
 * What add-ons get of a request.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Hooks never get a raw request: passwords, sign in codes, keys and link tokens are taken out,
 * and every text value is cleaned. Add-ons check and clean their own values again.
 */
final class HookInput {

	/**
	 * Values that never go to a hook.
	 */
	private const SECRET = array( 'password', 'password2', 'password_confirm', 'pass', 'code', 'email_code', 'key', 'token', 'btoken', 'bk_return', 'bk_verify', 'request_key', '_wpnonce' );

	/**
	 * The cleaned values.
	 *
	 * @param mixed $params What was sent.
	 * @return array
	 */
	public static function clean( $params ): array {
		$params = is_array( $params ) ? $params : array();
		foreach ( self::SECRET as $name ) {
			unset( $params[ $name ] );
		}
		return self::deep( $params );
	}

	/**
	 * Clean every value, keeping the shape.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	private static function deep( array $values ): array {
		$out = array();
		foreach ( $values as $name => $value ) {
			$name = is_int( $name ) ? $name : sanitize_text_field( (string) $name );
			if ( is_array( $value ) ) {
				$out[ $name ] = self::deep( $value );
			} elseif ( is_string( $value ) ) {
				$out[ $name ] = sanitize_textarea_field( $value );
			} elseif ( is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ) {
				$out[ $name ] = $value;
			}
		}
		return $out;
	}

	/**
	 * A value as text, not cleaned yet. A list sent in place of text gives an empty string,
	 * never an "Array to string conversion" warning.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function raw( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * One line of text from the request.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function text( $value ): string {
		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Text with line breaks from the request.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function textarea( $value ): string {
		return is_scalar( $value ) ? sanitize_textarea_field( (string) $value ) : '';
	}

	/**
	 * Extras from the request as extra id => amount. Takes a list of ids, a list of
	 * { id, qty }, or id => amount, like the booking form sends.
	 *
	 * @param mixed $values Values.
	 * @return array<int, int>
	 */
	public static function ints( $values ): array {
		$values = is_array( $values ) ? $values : array();
		$list   = array_is_list( $values );
		$out    = array();
		foreach ( $values as $key => $value ) {
			if ( is_array( $value ) ) {
				$id  = absint( $value['id'] ?? 0 );
				$qty = max( 1, absint( $value['qty'] ?? 1 ) );
			} elseif ( ! is_scalar( $value ) ) {
				continue;
			} elseif ( $list ) {
				$id  = absint( $value );
				$qty = 1;
			} else {
				$id  = absint( $key );
				$qty = max( 1, absint( $value ) );
			}
			if ( $id > 0 ) {
				$out[ $id ] = $qty;
			}
		}
		return $out;
	}
}
