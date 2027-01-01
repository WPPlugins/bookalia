<?php
/**
 * A customer's address in parts.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

defined( 'ABSPATH' ) || exit;

/**
 * Street, suburb, town or city, state, postcode and country. The whole address is also kept as
 * text (customers.address) for invoices and visits at the customer's address.
 */
final class Address {

	/**
	 * Parts in the order they are written.
	 */
	public const KEYS = array( 'street', 'suburb', 'city', 'state', 'postcode', 'country' );

	/**
	 * Clean parts from a form: known keys only, plain text, not too long.
	 *
	 * @param mixed $raw Parts.
	 * @return array<string, string>
	 */
	public static function clean( $raw ): array {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( self::KEYS as $key ) {
			$value       = is_scalar( $raw[ $key ] ?? null ) ? (string) $raw[ $key ] : '';
			$out[ $key ] = mb_substr( trim( preg_replace( '/\s+/', ' ', sanitize_text_field( $value ) ) ), 0, 'street' === $key ? 200 : 80 );
		}
		return $out;
	}

	/**
	 * Whether every part is empty.
	 *
	 * @param array $parts Parts.
	 * @return bool
	 */
	public static function is_empty( array $parts ): bool {
		return '' === implode( '', array_map( 'strval', $parts ) );
	}

	/**
	 * The whole address as text, one line per part group: street, suburb, "city state postcode", country.
	 *
	 * @param array $parts Clean parts.
	 * @return string
	 */
	public static function join( array $parts ): string {
		$lines = array(
			$parts['street'] ?? '',
			$parts['suburb'] ?? '',
			trim( implode( ' ', array_filter( array( $parts['city'] ?? '', $parts['state'] ?? '', $parts['postcode'] ?? '' ), 'strlen' ) ) ),
			$parts['country'] ?? '',
		);
		return implode( "\n", array_filter( array_map( 'trim', $lines ), 'strlen' ) );
	}

	/**
	 * Parts from the saved JSON. An address saved before parts existed goes in the street.
	 *
	 * @param string|null $json Saved parts.
	 * @param string      $text The whole address as text.
	 * @return array<string, string>
	 */
	public static function decode( ?string $json, string $text = '' ): array {
		$parts = json_decode( (string) $json, true );
		$parts = self::clean( is_array( $parts ) ? $parts : array() );
		if ( self::is_empty( $parts ) && '' !== trim( $text ) ) {
			$parts['street'] = mb_substr( trim( preg_replace( '/\s+/', ' ', $text ) ), 0, 200 );
		}
		return $parts;
	}
}
