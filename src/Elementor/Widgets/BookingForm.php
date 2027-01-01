<?php
/**
 * Booking form widget.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor\Widgets;

use Bookalia\Elementor\Kit;
use Bookalia\Elementor\Widget;
use Bookalia\Front\FormOptions;
use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * Booking form.
 */
final class BookingForm extends Widget {

	/**
	 * Widget id.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'bookalia-booking-form';
	}

	/**
	 * Widget name.
	 *
	 * @return string
	 */
	public function get_title() {
		return sprintf( /* translators: %s: business word, like service or client. */ __( '%s form', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) );
	}

	/**
	 * Widget icon.
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'bk-eicon eicon-form-horizontal';
	}

	/**
	 * Shortcode method.
	 *
	 * @return string
	 */
	protected function method(): string {
		return 'form';
	}

	/**
	 * Settings.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	protected function fields(): array {
		$fields = array(
			/* translators: %s: business word, like service. */
			'service'      => array( sprintf( __( 'Start with this %s', 'bookalia' ), bookalia_term( 'service' ) ), 'services' ),
			'category'     => array( __( 'Start with this category', 'bookalia' ), 'categories', __( 'All categories', 'bookalia' ) ),
			'hide_summary' => array( __( 'Hide the summary', 'bookalia' ), 'switch' ),
		);
		/** This filter is documented in src/Elementor/Widgets/BookButton.php */
		return (array) apply_filters( 'bookalia_elementor_fields', $fields, $this->get_name() );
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
		return array( 'form', 'schedule', 'appointment', 'calendar' );
	}

	/**
	 * The panel: the booking section with its filters and the steps it can skip. Add-ons can add
	 * sections with the bookalia_elementor_form_top and bookalia_elementor_form_controls actions,
	 * and filters with bookalia_elementor_form_filters.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		/**
		 * Add panel sections above the booking section (added by add-ons).
		 *
		 * @param Widget $widget This widget.
		 */
		do_action( 'bookalia_elementor_form_top', $this );

		$tabs = FormOptions::tabs();
		$this->start_controls_section( 'content', array( 'label' => $tabs['book'] ?? __( 'Booking', 'bookalia' ) ) );
		$multi = function ( string $key, string $label, string $source ): void {
			$this->add_control(
				$key,
				array(
					'label'       => $label,
					'type'        => Controls_Manager::SELECT2,
					'multiple'    => true,
					'label_block' => true,
					'options'     => Kit::choices( $source ),
					'default'     => array(),
				)
			);
		};
		$multi( 'only_categories', __( 'Only these categories', 'bookalia' ), 'categories' );
		/* translators: %s: business word, like services. */
		$multi( 'only_services', sprintf( __( 'Only these %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ), 'services' );
		/**
		 * Add filters of the booking section (added by add-ons).
		 *
		 * @param Widget $widget This widget.
		 */
		do_action( 'bookalia_elementor_form_filters', $this );
		$this->add_control(
			'bk_only_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				/* translators: %s: business word, like service. */
				'raw'  => esc_html( sprintf( __( 'When only one %s is left, it is picked by itself.', 'bookalia' ), bookalia_term( 'service' ) ) ),
			)
		);
		foreach ( $this->fields() as $key => $field ) {
			$control = self::field_control( $field );
			if ( 'service' === $key ) {
				$control['separator'] = 'before';
			}
			$this->add_control( $key, $control );
		}
		$this->add_control(
			'hide_steps',
			array(
				'label'       => __( 'Skip these steps', 'bookalia' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => FormOptions::steps(),
				'default'     => array(),
				'separator'   => 'before',
			)
		);
		$this->add_control(
			'bk_steps_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				/* translators: %s: business word, like service. */
				'raw'  => esc_html( sprintf( __( 'A step is skipped only when it can be filled by itself: one choice is left, or you picked a %s above. Otherwise it stays, so people can still book.', 'bookalia' ), bookalia_term( 'service' ) ) ),
			)
		);
		$this->end_controls_section();

		/**
		 * Add the panel sections of other tabs (added by add-ons).
		 *
		 * @param Widget $widget This widget.
		 */
		do_action( 'bookalia_elementor_form_controls', $this );
	}

	/**
	 * Settings for the website: the filters and the skipped steps. Add-ons add theirs with
	 * bookalia_elementor_form_atts.
	 *
	 * @param array $settings Widget settings.
	 * @return array
	 */
	public function render_args( array $settings ): array {
		$args = parent::render_args( $settings );
		$atts = $args['atts'];
		foreach ( array( 'only_categories', 'only_services', 'hide_steps' ) as $key ) {
			$value = $settings[ $key ] ?? array();
			$value = is_array( $value ) ? implode( ',', array_map( 'strval', $value ) ) : (string) $value;
			if ( '' !== $value ) {
				$atts[ $key ] = $value;
			}
		}
		/**
		 * Shortcode attributes from add-on panel sections.
		 *
		 * @param array $atts     Attributes.
		 * @param array $settings Widget settings.
		 */
		$args['atts'] = (array) apply_filters( 'bookalia_elementor_form_atts', $atts, $settings );
		return $args;
	}

	/**
	 * What the Style sections change in this widget.
	 *
	 * @return array<string, string>
	 */
	protected function selectors(): array {
		return array(
			'card'   => '.bkf-st',
			'title'  => '.bkf-sh .t b',
			'button' => '.bkf-go, .bkf-btn',
		);
	}
}
