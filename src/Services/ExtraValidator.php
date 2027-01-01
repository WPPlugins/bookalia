<?php
/**
 * Cleans and checks service extra input.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

use Bookalia\Rest\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Messages and their order come from the extra form in the design.
 */
final class ExtraValidator {

	public const STATUSES = array( 'active', 'inactive' );
	public const MAX_TIME = 600;
	public const MAX_QTY  = 20;

	/**
	 * Clean the keys that are present. A price that is not a number becomes null.
	 *
	 * @param array  $input    Raw input.
	 * @param string $currency ISO 4217 code.
	 * @return array
	 */
	public static function clean( array $input, string $currency ): array {
		$clean = array();
		if ( array_key_exists( 'name', $input ) ) {
			$clean['name'] = is_scalar( $input['name'] ) ? mb_substr( trim( sanitize_text_field( (string) $input['name'] ) ), 0, 191 ) : '';
		}
		if ( array_key_exists( 'description', $input ) ) {
			$clean['description'] = is_scalar( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '';
		}
		if ( array_key_exists( 'price', $input ) ) {
			$clean['price_cents'] = Money::to_cents( $input['price'], $currency );
		} elseif ( array_key_exists( 'price_cents', $input ) ) {
			$clean['price_cents'] = is_int( $input['price_cents'] ) && $input['price_cents'] >= 0 ? $input['price_cents'] : null;
		}
		foreach ( array( 'duration_min', 'min_qty', 'max_qty', 'sort' ) as $key ) {
			if ( array_key_exists( $key, $input ) ) {
				$clean[ $key ] = is_numeric( $input[ $key ] ) ? (int) $input[ $key ] : -1;
			}
		}
		if ( array_key_exists( 'status', $input ) ) {
			$clean['status'] = is_scalar( $input['status'] ) ? sanitize_text_field( (string) $input['status'] ) : '';
		}
		if ( array_key_exists( 'service_ids', $input ) ) {
			$clean['service_ids'] = Validator::ids( $input['service_ids'] );
		}
		return $clean;
	}

	/**
	 * Check a full, cleaned extra.
	 *
	 * @param array $extra         Cleaned extra.
	 * @param int   $service_count How many services exist. "Pick at least one
	 *                             service" only applies when there are some.
	 * @return array<string, string>
	 */
	public static function validate( array $extra, int $service_count ): array {
		$check = new Validator();
		$price = $extra['price_cents'] ?? null;
		$min   = (int) ( $extra['min_qty'] ?? 0 );
		$max   = (int) ( $extra['max_qty'] ?? 1 );
		$time  = (int) ( $extra['duration_min'] ?? 0 );

		$check->required( $extra['name'] ?? '', 'name', __( 'Give the extra a name', 'bookalia' ) )
			->check( null === $price || $price < 0, 'price', __( 'Set the price, or 0', 'bookalia' ) )
			->check( $time < 0 || $time > self::MAX_TIME, 'duration_min', __( 'Adds time must be 0 to 600 minutes', 'bookalia' ) )
			->check( $min < 0 || $min > self::MAX_QTY, 'min_qty', __( 'Least they can add must be 0 to 20', 'bookalia' ) )
			->check( $max < 1 || $max > self::MAX_QTY, 'max_qty', __( 'Most they can add must be 1 to 20', 'bookalia' ) )
			->check( $max < $min, 'max_qty', __( 'The most must be at least the least', 'bookalia' ) )
			->check( $service_count > 0 && empty( $extra['service_ids'] ), 'service_ids', sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick at least one %s', 'bookalia' ), bookalia_term( 'service' ) ) )
			->check( ! in_array( $extra['status'] ?? '', self::STATUSES, true ), 'status', __( 'Pick a status from the list', 'bookalia' ) );

		return $check->errors();
	}
}
