<?php
/**
 * Book button widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Book now button for a service: pick what it books, the day, and how it opens.
 */
final class BookButton extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-book-button';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		/* translators: %s: business word, like service. */
		return sprintf( __( 'Book now button (%s)', 'bookalia' ), bookalia_term( 'service', 'singular' ) );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-button';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'button';
	}

	/**
	 * Settings.
	 *
	 * @return array<string, array>
	 */
	protected function fields(): array {
		$fields = array(
			'text'         => array( __( 'Button text', 'bookalia' ), 'text' ),
			'service'      => array( bookalia_term( 'service', 'singular', true ), 'services' ),
			'category'     => array( __( 'Category', 'bookalia' ), 'categories', __( 'All categories', 'bookalia' ) ),
			'date'         => array( __( 'Day (optional)', 'bookalia' ), 'date' ),
			'hide_summary' => array( __( 'Skip the summary', 'bookalia' ), 'switch' ),
			'mode'         => array( __( 'Opens', 'bookalia' ), 'select', self::modes() ),
			'style'        => array(
				__( 'Button style', 'bookalia' ),
				'select',
				array(
					'primary' => __( 'Filled', 'bookalia' ),
					'outline' => __( 'Outline', 'bookalia' ),
					'text'    => __( 'Text link', 'bookalia' ),
				),
			),
			'size'         => array(
				__( 'Size', 'bookalia' ),
				'select',
				array(
					'medium' => __( 'Medium', 'bookalia' ),
					'small'  => __( 'Small', 'bookalia' ),
					'large'  => __( 'Large', 'bookalia' ),
				),
			),
			'align'        => array(
				__( 'Align', 'bookalia' ),
				'select',
				array(
					''       => __( 'Default', 'bookalia' ),
					'left'   => __( 'Left', 'bookalia' ),
					'center' => __( 'Center', 'bookalia' ),
					'right'  => __( 'Right', 'bookalia' ),
				),
			),
			'full_width'   => array( __( 'Full width', 'bookalia' ), 'switch' ),
		);
		/**
		 * Settings of a Bookalia widget. Add-ons can add their own.
		 *
		 * @param array<string, array> $fields Key => array( label, type, options ).
		 * @param string               $widget Widget name.
		 */
		return (array) apply_filters( 'bookalia_elementor_fields', $fields, $this->get_name() );
	}

	/**
	 * How the button opens the form.
	 *
	 * @return array<string, string>
	 */
	public static function modes(): array {
		return array(
			'popup' => __( 'A popup', 'bookalia' ),
			''      => __( 'As in Settings', 'bookalia' ),
			/* translators: %s: business word, like booking. */
			'page'  => sprintf( __( 'The %s page', 'bookalia' ), bookalia_term( 'booking' ) ),
		);
	}

	/**
	 * Only the button.
	 *
	 * @return string[]
	 */
	protected function parts(): array {
		return array( 'button' );
	}

	/**
	 * No show switches.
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
		return array( 'button', 'book now', 'cta', 'service', 'treatment', 'popup' );
	}

	/**
	 * Content settings plus an icon.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		parent::content_controls();
		\Bookalia\Elementor\Buttons::icon_controls( $this );
	}

	/**
	 * The button with its icon.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	protected function markup( array $atts ): string {
		return \Bookalia\Elementor\Buttons::with_icon( parent::markup( $atts ), $this->get_settings_for_display() );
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
	 * A button has no background behind it.
	 *
	 * @return string[]
	 */
	protected function looks(): array {
		return array( 'accent', 'radius' );
	}
}
