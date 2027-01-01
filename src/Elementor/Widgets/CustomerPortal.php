<?php
/**
 * Customer portal widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Customer portal.
 */
final class CustomerPortal extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-customer-portal';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		return sprintf( /* translators: %s: business word, like service or client. */ __( '%s portal', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-single-page';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'portal';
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
		return array( 'portal', 'account', 'my bookings' );
	}
}
