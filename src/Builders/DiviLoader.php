<?php
/**
 * Bookalia modules for Divi (the Divi theme or the Divi Builder plugin).
 *
 * @package Bookalia
 */

namespace Bookalia\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * Divi fires et_builder_ready only when its builder loads, so nothing here costs anything
 * on sites without Divi. Divi 5 runs these Divi 4 modules in its backward compatibility mode.
 */
final class DiviLoader {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'et_builder_ready', array( self::class, 'modules' ) );
	}

	/**
	 * Make one module for each part that has a Divi class (parts from add-ons bring their own).
	 *
	 * @return string[] Module classes made.
	 */
	public static function modules(): array {
		$made = array();
		if ( ! class_exists( '\ET_Builder_Module' ) ) {
			return $made;
		}
		foreach ( Catalog::all() as $el ) {
			$class = (string) $el['divi'];
			if ( '' !== $class && class_exists( $class ) && is_subclass_of( $class, '\ET_Builder_Module' ) ) {
				new $class();
				$made[] = $class;
			}
		}
		return $made;
	}
}
