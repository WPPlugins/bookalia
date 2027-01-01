<?php
/**
 * Register widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Register.
 */
final class Register extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-register';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Register', 'bookalia' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-person';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'register_form';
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
		return array( 'register', 'sign up', 'account' );
	}
}
