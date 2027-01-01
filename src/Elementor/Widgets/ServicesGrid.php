<?php
/**
 * Services grid widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Services archive: every service as cards, with category tabs, conditions and paging.
 */
class ServicesGrid extends Widget {

	/**
	 * Widget id (kept from the first version, so saved pages keep working).
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-services-grid';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		/* translators: %s: business word, like Services. */
		return sprintf( __( '%s archive', 'bookalia' ), bookalia_term( 'service', 'plural', true ) );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-gallery-grid';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'services';
	}

	/**
	 * Settings.
	 *
	 * @return array<string, array>
	 */
	protected function fields(): array {
		return array(
			'text' => array( __( 'Button text', 'bookalia' ), 'text' ),
			'mode' => array( __( 'Book opens', 'bookalia' ), 'select', BookButton::modes() ),
		);
	}

	/**
	 * Search box text.
	 *
	 * @return string
	 */
	public function search_label(): string {
		/* translators: %s: business word in the plural, like services. */
		return sprintf( __( 'Search %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) );
	}

	/**
	 * Parts.
	 *
	 * @return string[]
	 */
	protected function parts(): array {
		$parts = array( 'heading', 'subheading', 'filters', 'card', 'image', 'title', 'meta', 'price', 'description', 'button', 'pagination' );
		if ( has_filter( 'bookalia_services_card_badge' ) ) {
			// Another plugin puts a badge on the cards, so it can be styled too.
			array_splice( $parts, 8, 0, array( 'badge' ) );
		}
		return $parts;
	}

	/**
	 * Conditions.
	 *
	 * @return string[]
	 */
	public function conditions(): array {
		/**
		 * Conditions of a Bookalia widget. Add-ons can add their own.
		 *
		 * @param string[] $conditions Conditions.
		 * @param string   $widget     Widget name.
		 */
		return array_values( (array) apply_filters( 'bookalia_elementor_conditions', array( 'categories', 'items', 'price', 'order' ), $this->get_name() ) );
	}

	/**
	 * A list with layout and paging.
	 *
	 * @return bool
	 */
	protected function has_layout(): bool {
		return true;
	}

	/**
	 * Search words.
	 *
	 * @return string[]
	 */
	protected function words(): array {
		return array( 'service', 'services', 'treatment', 'menu', 'grid', 'archive', 'list', 'price' );
	}

	/**
	 * Pages saved before the kit had a category and a number. They still work.
	 *
	 * @param array $settings Widget settings.
	 * @return array
	 */
	public function render_args( array $settings ): array {
		$args = parent::render_args( $settings );
		foreach ( array( 'category', 'limit' ) as $key ) {
			if ( ! empty( $settings[ $key ] ) && ! isset( $args['atts'][ $key ] ) ) {
				$args['atts'][ $key ] = (string) absint( $settings[ $key ] );
			}
		}
		return $args;
	}

	/**
	 * Drawn on the server, so the editor shows the real thing.
	 *
	 * @return bool
	 */
	protected function scripted(): bool {
		return false;
	}

	/**
	 * Shows cards: the Card layout section.
	 *
	 * @return bool
	 */
	public function has_cards(): bool {
		return true;
	}
}
