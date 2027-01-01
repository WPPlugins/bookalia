<?php
/**
 * Settings, More, Website.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Website options: free times in the visitor's own time zone, a required and checked
 * mobile number, and loading the website script on every page for page builders.
 */
final class WebsitePrefs extends Section {

	public const MODULE = 'website';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'customer_timezone' => array(
				'type'    => 'bool',
				'default' => false,
			),
			'phone_check'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			'load_everywhere'   => array(
				'type'    => 'bool',
				'default' => false,
			),
		);
	}

	/**
	 * Hook in: load the website script on every page when asked.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			'wp_enqueue_scripts',
			static function (): void {
				if ( self::get( 'load_everywhere' ) ) {
					\Bookalia\Front\Shortcodes::enqueue();
				}
			}
		);
	}
}
