<?php
/**
 * Turns a list widget into a slider widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * A slider keeps the list's cards, switches, conditions and styles, swaps Layout and paging for
 * the Slider section, and adds Style sections for the arrows and dots.
 */
trait Slider {

	/**
	 * A slider.
	 *
	 * @return bool
	 */
	protected function has_slider(): bool {
		return true;
	}

	/**
	 * No grid layout or paging.
	 *
	 * @return bool
	 */
	protected function has_layout(): bool {
		return false;
	}

	/**
	 * The list's parts, with arrows and dots instead of page numbers.
	 *
	 * @return string[]
	 */
	protected function parts(): array {
		return array_values( array_merge( array_diff( parent::parts(), array( 'pagination' ) ), array( 'arrows', 'dots' ) ) );
	}

	/**
	 * Search words.
	 *
	 * @return string[]
	 */
	protected function words(): array {
		return array_merge( parent::words(), array( 'slider', 'carousel', 'slideshow', 'swipe' ) );
	}
}
