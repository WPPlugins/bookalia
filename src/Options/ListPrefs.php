<?php
/**
 * Settings, More, Lists and downloads.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

defined( 'ABSPATH' ) || exit;

/**
 * How many rows the admin lists show, and the separator for CSV downloads.
 */
final class ListPrefs extends Section {

	public const MODULE = 'admin_lists';

	public const PER_PAGE = array( '10', '20', '25', '50', '100' );

	public const CSV = array(
		'comma'     => ',',
		'semicolon' => ';',
		'tab'       => "\t",
	);

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'per_page'      => array(
				'type'    => 'enum',
				'default' => '20',
				'choices' => self::PER_PAGE,
			),
			'csv_separator' => array(
				'type'    => 'enum',
				'default' => 'comma',
				'choices' => array_keys( self::CSV ),
			),
		);
	}

	/**
	 * The CSV separator character.
	 *
	 * @return string
	 */
	public static function csv_separator(): string {
		return self::CSV[ (string) self::get( 'csv_separator' ) ] ?? ',';
	}
}
