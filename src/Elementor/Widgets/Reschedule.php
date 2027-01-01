<?php
/**
 * Reschedule widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Reschedule.
 */
final class Reschedule extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-reschedule';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Reschedule', 'bookalia' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-calendar';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'reschedule';
	}

	/**
	 * Parts with their own Style section.
	 *
	 * @return string[]
	 */
	protected function parts(): array {
		return array( 'card', 'title', 'button' );
	}

	/**
	 * No show switches: every part of this screen is needed.
	 *
	 * @return string[]
	 */
	public function toggles(): array {
		return array();
	}

	/**
	 * Search words.
	 *
	 * @return string[]
	 */
	protected function words(): array {
		return array( 'reschedule', 'move', 'change' );
	}
}
