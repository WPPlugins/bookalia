<?php
/**
 * Short help for each page builder: where to find Bookalia in it.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * Builder names are fine here: they tell owners which builder a line is for.
 */
final class Help {

	/**
	 * One line per builder, with whether it is on this site.
	 *
	 * @return array<int, array{id: string, name: string, how: string, active: bool}>
	 */
	public static function lines(): array {
		$lines = array(
			array( 'blocks', __( 'Block editor', 'bookalia' ), __( 'Add a block and pick one from the Bookalia group. Patterns are in the Bookalia group too.', 'bookalia' ), function_exists( 'register_block_type' ) ),
			array( 'elementor', 'Elementor', __( 'Find the Bookalia group in the widget panel.', 'bookalia' ), did_action( 'elementor/loaded' ) > 0 ),
			array( 'wpbakery', 'WPBakery', __( 'Click Add element, then open the Bookalia tab.', 'bookalia' ), defined( 'WPB_VC_VERSION' ) ),
			array( 'divi', 'Divi', __( 'Add a module and search for Bookalia.', 'bookalia' ), defined( 'ET_BUILDER_VERSION' ) || function_exists( 'et_setup_theme' ) ),
			array( 'visualcomposer', 'Visual Composer', __( 'Add the Shortcode element (or a Text block) and paste a Bookalia shortcode.', 'bookalia' ), defined( 'VCV_VERSION' ) ),
			array( 'brizy', 'Brizy', __( 'Add the Shortcode element and paste a Bookalia shortcode.', 'bookalia' ), defined( 'BRIZY_VERSION' ) ),
		);
		$out   = array();
		foreach ( $lines as $l ) {
			$out[] = array(
				'id'     => $l[0],
				'name'   => $l[1],
				'how'    => $l[2],
				'active' => (bool) $l[3],
			);
		}
		return $out;
	}
}
