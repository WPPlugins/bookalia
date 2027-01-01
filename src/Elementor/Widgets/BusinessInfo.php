<?php
/**
 * Opening hours and address widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Builders\Catalog;
use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Shows [bookalia_business_info]. Settings come from the builder list (Bookalia\Builders\Catalog).
 */
final class BusinessInfo extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-business-info';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		$el = Catalog::get( 'business-info' );
		return $el ? (string) $el['title'] : 'Opening hours and address';
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-info-circle-o';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'business_info';
	}

	/**
	 * Settings.
	 *
	 * @return array<string, array>
	 */
	protected function fields(): array {
		$el = Catalog::get( 'business-info' );
		return $el ? (array) $el['fields'] : array();
	}

	/**
	 * Drawn on the server.
	 *
	 * @return bool
	 */
	protected function scripted(): bool {
		return false;
	}

	/**
	 * Parts with their own Style section.
	 *
	 * @return string[]
	 */
	protected function parts(): array {
		return array( 'heading', 'subheading', 'card', 'title' );
	}

	/**
	 * Search words.
	 *
	 * @return string[]
	 */
	protected function words(): array {
		return array( 'hours', 'address', 'opening', 'location', 'map' );
	}

	/**
	 * With no address and hours the widget shows nothing, so there is no text to set.
	 *
	 * @return bool
	 */
	protected function has_empty_text(): bool {
		return false;
	}
}
