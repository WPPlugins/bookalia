<?php
/**
 * Page builder support: blocks, WPBakery and Divi.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * Elementor has its own loader (Bookalia\Elementor). Each builder here only hooks into
 * actions that its builder fires, so a site without it pays nothing.
 */
final class Loader {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		Blocks::register();
		WPBakery::register();
		DiviLoader::register();
	}
}
