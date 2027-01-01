<?php
/**
 * Settings, More, Formats.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Phone country code, date and time format, and how prices look.
 * "wp" means the format from Settings, General in WordPress.
 */
final class Formats extends Section {

	public const MODULE = 'formats';

	public const DATE_FORMATS = array( 'wp', 'j F Y', 'F j, Y', 'd/m/Y', 'm/d/Y', 'd.m.Y', 'Y-m-d' );

	public const TIME_FORMATS = array( 'wp', 'g:i a', 'H:i' );

	public const SEPARATORS = array(
		'comma'      => ',',
		'dot'        => '.',
		'space'      => ' ',
		'apostrophe' => "'",
		'none'       => '',
	);

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'phone_code'   => array(
				'type'    => 'string',
				'default' => '+61',
			),
			'date_format'  => array(
				'type'    => 'enum',
				'default' => 'wp',
				'choices' => self::DATE_FORMATS,
			),
			'time_format'  => array(
				'type'    => 'enum',
				'default' => 'wp',
				'choices' => self::TIME_FORMATS,
			),
			'symbol_place' => array(
				'type'    => 'enum',
				'default' => 'auto',
				'choices' => array( 'auto', 'before', 'before_space', 'after', 'after_space' ),
			),
			'cents'        => array(
				'type'    => 'enum',
				'default' => 'when_needed',
				'choices' => array( 'when_needed', 'always' ),
			),
			'thousands'    => array(
				'type'    => 'enum',
				'default' => 'comma',
				'choices' => array_keys( self::SEPARATORS ),
			),
			'decimal'      => array(
				'type'    => 'enum',
				'default' => 'dot',
				'choices' => array( 'dot', 'comma' ),
			),
		);
	}

	/**
	 * The phone code is a + and 1 to 4 digits, and the two separators differ.
	 *
	 * @param array $next Values about to be saved.
	 * @return array<string, string>
	 */
	protected static function check( array $next ): array {
		if ( ! preg_match( '/^\+\d{1,4}$/', (string) $next['phone_code'] ) ) {
			return array( 'phone_code' => __( 'Use a + and 1 to 4 digits, like +61.', 'bookalia' ) );
		}
		if ( $next['thousands'] === $next['decimal'] ) {
			return array( 'decimal' => __( 'The decimal mark must be different from the thousands mark.', 'bookalia' ) );
		}
		return array();
	}

	/**
	 * The PHP date format to use.
	 *
	 * @return string
	 */
	public static function date_format(): string {
		$format = (string) self::get( 'date_format' );
		if ( 'wp' === $format || '' === $format ) {
			$format = (string) get_option( 'date_format', 'j F Y' );
		}
		return '' !== $format ? $format : 'j F Y';
	}

	/**
	 * The PHP time format to use.
	 *
	 * @return string
	 */
	public static function time_format(): string {
		$format = (string) self::get( 'time_format' );
		if ( 'wp' === $format || '' === $format ) {
			$format = (string) get_option( 'time_format', 'g:i a' );
		}
		return '' !== $format ? $format : 'g:i a';
	}

	/**
	 * Whether times show on a 24 hour clock.
	 *
	 * @return bool
	 */
	public static function time_24(): bool {
		return (bool) preg_match( '/[GH]/', self::time_format() );
	}

	/**
	 * The thousands and decimal marks.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function marks(): array {
		$all = self::all();
		return array(
			self::SEPARATORS[ $all['thousands'] ] ?? ',',
			'comma' === $all['decimal'] ? ',' : '.',
		);
	}
}
