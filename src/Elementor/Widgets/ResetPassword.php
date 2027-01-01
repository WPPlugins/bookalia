<?php
/**
 * Reset password widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Reset password.
 */
final class ResetPassword extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-reset-password';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Reset password', 'bookalia' );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-lock';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'reset';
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
		return array( 'password', 'reset', 'account' );
	}
}
