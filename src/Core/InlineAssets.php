<?php
/**
 * Small styles and scripts printed through the WordPress style and script lists.
 *
 * Some pages Bookalia serves on their own (the booking link page, the approve or reject page,
 * the phone app's offline page) and the loading placeholder of the website parts need a few
 * lines of CSS or JS right where they are printed. These helpers register a handle with no file
 * (src false), add the code with wp_add_inline_style() or wp_add_inline_script(), and let
 * WordPress print it, so no raw style or script tag is written by the plugin.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Register, fill and print inline-only style and script handles.
 */
final class InlineAssets {

	/**
	 * The printed style tag for a handle that holds only this CSS.
	 *
	 * @param string $handle Style handle, like bookalia-link.
	 * @param string $css    CSS, without a style tag.
	 * @return string
	 */
	public static function style( string $handle, string $css ): string {
		$handle = self::fresh( $handle, wp_styles() );
		wp_register_style( $handle, false, array(), BOOKALIA_VERSION );
		wp_add_inline_style( $handle, $css );
		ob_start();
		wp_print_styles( array( $handle ) );
		return (string) ob_get_clean();
	}

	/**
	 * The printed script tag for a handle that holds only this JS.
	 *
	 * @param string $handle Script handle, like bookalia-app-offline.
	 * @param string $js     JS, without a script tag.
	 * @return string
	 */
	public static function script( string $handle, string $js ): string {
		$handle = self::fresh( $handle, wp_scripts() );
		wp_register_script( $handle, false, array(), BOOKALIA_VERSION, false );
		wp_add_inline_script( $handle, $js );
		ob_start();
		wp_print_scripts( array( $handle ) );
		return (string) ob_get_clean();
	}

	/**
	 * A handle not used yet on this page: the asked one, or the asked one with a number.
	 *
	 * @param string           $handle Handle.
	 * @param \WP_Dependencies $deps   WordPress' styles or scripts.
	 * @return string
	 */
	private static function fresh( string $handle, \WP_Dependencies $deps ): string {
		$name = $handle;
		$n    = 1;
		while ( isset( $deps->registered[ $name ] ) ) {
			++$n;
			$name = $handle . '-' . $n;
		}
		return $name;
	}

	/**
	 * The printed stylesheet link for a stylesheet file of this plugin.
	 *
	 * @param string $handle Style handle.
	 * @param string $path   Path under the plugin folder, like assets/pages/decide.css.
	 * @return string
	 */
	public static function file( string $handle, string $path ): string {
		wp_register_style( $handle, BOOKALIA_URL . $path, array(), BOOKALIA_VERSION );
		ob_start();
		wp_print_styles( array( $handle ) );
		return (string) ob_get_clean();
	}
}
