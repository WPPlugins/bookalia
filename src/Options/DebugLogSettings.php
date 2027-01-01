<?php
/**
 * Settings, More, Debug logs.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Which areas write to the private debug log. All off by default.
 */
final class DebugLogSettings extends Section {

	public const MODULE = 'debug_log';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		$out = array();
		foreach ( DebugLog::areas() as $area ) {
			$out[ $area ] = array(
				'type'    => 'bool',
				'default' => false,
			);
		}
		return $out;
	}

	/**
	 * Settings plus the size of each log.
	 *
	 * @return array
	 */
	public static function for_rest(): array {
		$sizes = array();
		foreach ( DebugLog::areas() as $area ) {
			$sizes[ $area ] = DebugLog::size( $area );
		}
		return array_merge( self::all(), array( 'sizes' => $sizes ) );
	}
}
