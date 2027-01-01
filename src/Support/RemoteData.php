<?php
/**
 * Cleans values that come back from outside services before Bookalia keeps them.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Every value from a remote response that is saved in an option, transient, meta or table
 * goes through one of these first, so only clean values of the expected shape are kept.
 */
final class RemoteData {

	/**
	 * An access or refresh token: letters, digits and the URL-safe and base64 signs only, at most
	 * 4096 characters. "" when the value is not a token.
	 *
	 * @param mixed $value Value from the response.
	 * @return string
	 */
	public static function token( $value ): string {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > 4096 ) {
			return '';
		}
		return preg_match( '/^[A-Za-z0-9._~+\/=-]+$/', $value ) ? sanitize_text_field( $value ) : '';
	}

	/**
	 * A short id, like a payment, sync or channel id. "" when it is not one.
	 *
	 * @param mixed $value Value from the response.
	 * @param int   $max   Longest length.
	 * @return string
	 */
	public static function id( $value, int $max = 255 ): string {
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$value = (string) $value;
		if ( '' === $value || strlen( $value ) > $max || ! preg_match( '/^[A-Za-z0-9._~+\/=:@-]+$/', $value ) ) {
			return '';
		}
		return sanitize_text_field( $value );
	}

	/**
	 * Plain one-line text.
	 *
	 * @param mixed $value Value from the response.
	 * @param int   $max   Longest length.
	 * @return string
	 */
	public static function text( $value, int $max = 500 ): string {
		return is_scalar( $value ) ? mb_substr( sanitize_text_field( (string) $value ), 0, $max ) : '';
	}

	/**
	 * A whole number of seconds or a count, 0 or more.
	 *
	 * @param mixed $value Value from the response.
	 * @return int
	 */
	public static function int( $value ): int {
		return is_numeric( $value ) ? absint( $value ) : 0;
	}

	/**
	 * An email address, or "".
	 *
	 * @param mixed $value Value from the response.
	 * @return string
	 */
	public static function email( $value ): string {
		return is_string( $value ) ? (string) sanitize_email( $value ) : '';
	}

	/**
	 * A web address, or "".
	 *
	 * @param mixed $value Value from the response.
	 * @return string
	 */
	public static function url( $value ): string {
		return is_string( $value ) ? esc_url_raw( $value, array( 'https', 'http' ) ) : '';
	}
}
