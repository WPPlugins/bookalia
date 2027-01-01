<?php
/**
 * Settings, Pop-up alerts.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Live pop-up alerts in the admin: on or off, the sound, and which kinds of alerts pop up.
 * Kinds are saved as the list that is turned off, so new kinds (from add-ons) start on.
 */
final class AlertPrefs extends Section {

	public const MODULE = 'admin_alerts';

	/**
	 * Fields.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'popups' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'sound'  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'off'    => array(
				'type'    => 'string',
				'default' => '',
			),
		);
	}

	/**
	 * Kinds of alerts that are turned off.
	 *
	 * @return string[]
	 */
	public static function off(): array {
		return array_values( array_filter( array_map( 'sanitize_key', explode( ',', (string) self::get( 'off' ) ) ) ) );
	}

	/**
	 * The settings plus the list of alert kinds, for the Settings screen.
	 *
	 * @return array
	 */
	public static function for_rest(): array {
		$out   = self::all();
		$kinds = array();
		foreach ( \Bookalia\Notifications\Alerts::types() as $key => $type ) {
			$kinds[] = array(
				'key'   => $key,
				'label' => $type['label'],
			);
		}
		$out['kinds'] = $kinds;
		return $out;
	}

	/**
	 * Save, keeping only known kinds in the off list.
	 *
	 * @param array $input Input.
	 * @return array Errors.
	 */
	public static function save( array $input ): array {
		if ( isset( $input['off'] ) ) {
			$list         = is_array( $input['off'] ) ? $input['off'] : explode( ',', (string) $input['off'] );
			$known        = array_keys( \Bookalia\Notifications\Alerts::types() );
			$input['off'] = implode( ',', array_values( array_intersect( array_map( 'sanitize_key', array_filter( $list, 'is_scalar' ) ), $known ) ) );
		}
		return parent::save( $input );
	}
}
