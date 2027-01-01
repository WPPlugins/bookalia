<?php
/**
 * Booking link page widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Builders\Catalog;
use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Shows [bookalia_link_page]. Settings come from the builder list (Bookalia\Builders\Catalog).
 */
final class LinkPage extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-link-page';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		$el = Catalog::get( 'link-page' );
		return $el ? (string) $el['title'] : 'Booking link page';
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-link';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'link_page';
	}

	/**
	 * Settings.
	 *
	 * @return array<string, array>
	 */
	protected function fields(): array {
		$el = Catalog::get( 'link-page' );
		return $el ? (array) $el['fields'] : array();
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
		return array( 'link', 'bio', 'links' );
	}

	/**
	 * What the Style sections change in this widget.
	 *
	 * @return array<string, string>
	 */
	protected function selectors(): array {
		return array(
			'card'   => '.bkl-card, .bkl-tile',
			'title'  => '.bkl-h2',
			'button' => '.bkl-svbtn, .bkl-act',
		);
	}
}
