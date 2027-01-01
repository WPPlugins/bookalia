<?php
/**
 * Booking confirmation widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Booking confirmation.
 */
final class BookingConfirmation extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-booking-confirmation';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		return sprintf( /* translators: %s: business word, like service or client. */ __( '%s confirmation', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-check-circle-o';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'confirmation';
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
		return array( 'confirmation', 'thank you', 'slip' );
	}

	/**
	 * What the Style sections change in this widget.
	 *
	 * @return array<string, string>
	 */
	protected function selectors(): array {
		return array(
			'card'   => '.bkf-slip',
			'title'  => '.bkf-title, .bkf-slip h3',
			'button' => '.bkf-go, .bkf-btn',
		);
	}
}
