<?php
/**
 * Elementor widget: services slider.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Slider;

defined( 'ABSPATH' ) || exit;

/**
 * The services archive as a slider: same cards, switches, conditions and styles.
 */
final class ServicesSlider extends ServicesGrid {

	use Slider;

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-services-slider';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		/* translators: %s: business word, like Services. */
		return sprintf( __( '%s slider', 'bookalia' ), bookalia_term( 'service', 'plural', true ) );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-slider-push';
	}
}
