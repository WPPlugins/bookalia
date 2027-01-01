<?php
/**
 * Base for the Bookalia Elementor widgets: one shared kit of controls.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Background;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

defined( 'ABSPATH' ) || exit;

/**
 * A widget shows one shortcode. The kit adds, from a few lists each widget fills in:
 * Content: show switches for each part, text overrides, layout (grid, list or slider,
 * columns per device, paging). Conditions: categories, items, price, dates, add-on conditions,
 * level, order and how many. Style: typography, colours, background, border, corners, shadow,
 * padding and margin for each part, with hover for cards and buttons.
 * Every style starts empty, so the widget follows the site theme until the owner changes it.
 */
abstract class Widget extends Widget_Base {

	/**
	 * Shortcode method on Bookalia\Front\Shortcodes.
	 *
	 * @return string
	 */
	abstract protected function method(): string;

	/**
	 * Settings people can change: key => array( label, 'text', 'number', 'switch', 'select' or a
	 * pick list source like 'services', options ).
	 *
	 * @return array<string, array>
	 */
	protected function fields(): array {
		return array();
	}

	/**
	 * Whether the website script draws this widget.
	 *
	 * @return bool
	 */
	protected function scripted(): bool {
		return true;
	}

	/**
	 * Parts this widget has (ids from Kit::parts()). Each gets a Style section.
	 *
	 * @return string[]
	 */
	protected function parts(): array {
		return array( 'card', 'title', 'description', 'button' );
	}

	/**
	 * Parts with a Show switch. Cards and paging are always there.
	 *
	 * @return string[]
	 */
	public function toggles(): array {
		return array_values( array_diff( $this->parts(), array( 'card', 'pagination', 'arrows', 'dots', 'search' ) ) );
	}

	/**
	 * Text in the search box, like "Search services". Empty means the widget has no search box.
	 *
	 * @return string
	 */
	public function search_label(): string {
		return '';
	}

	/**
	 * Whether the search box is on before the owner touches the switch.
	 *
	 * @return bool
	 */
	protected function search_default(): bool {
		return false;
	}

	/**
	 * Parts with a Style section: the widget's parts, plus the search box when it has one.
	 *
	 * @return string[]
	 */
	public function styled_parts(): array {
		$parts = $this->parts();
		if ( '' === $this->search_label() || in_array( 'search', $parts, true ) ) {
			return $parts;
		}
		$at = 0;
		foreach ( array( 'heading', 'subheading' ) as $first ) {
			$i = array_search( $first, $parts, true );
			if ( false !== $i ) {
				$at = max( $at, (int) $i + 1 );
			}
		}
		array_splice( $parts, $at, 0, array( 'search' ) );
		return $parts;
	}

	/**
	 * Conditions this widget offers: categories, items, price, dates, order,
	 * and add-on conditions.
	 *
	 * @return string[]
	 */
	public function conditions(): array {
		return array();
	}

	/**
	 * Pick list for "items" (include or exclude): a Kit::choices() source.
	 *
	 * @return string
	 */
	protected function item_source(): string {
		return 'services';
	}

	/**
	 * Whether the widget shows a list with layout, columns and paging.
	 *
	 * @return bool
	 */
	protected function has_layout(): bool {
		return false;
	}

	/**
	 * Whether the widget is a slider (Slider section, arrows and dots).
	 *
	 * @return bool
	 */
	protected function has_slider(): bool {
		return false;
	}

	/**
	 * Whether the widget shows cards (the Card layout section: image position, alignment,
	 * spacing and order).
	 *
	 * @return bool
	 */
	public function has_cards(): bool {
		return false;
	}

	/**
	 * The look settings that change something in this widget.
	 *
	 * @return string[]
	 */
	protected function looks(): array {
		return array( 'accent', 'background', 'radius' );
	}

	/**
	 * Whether the widget shows a text of the owner when there is nothing to show.
	 *
	 * @return bool
	 */
	protected function has_empty_text(): bool {
		return true;
	}

	/**
	 * Extra CSS selectors for parts: part => selector, used instead of the shared ones.
	 *
	 * @return array<string, string>
	 */
	protected function selectors(): array {
		return array();
	}

	/**
	 * Search words for the panel.
	 *
	 * @return string[]
	 */
	protected function words(): array {
		return array();
	}

	/**
	 * Widget group.
	 *
	 * @return string[]
	 */
	public function get_categories() {
		return array( 'bookalia' );
	}

	/**
	 * Search words: Bookalia, book, booking and the widget's own.
	 *
	 * @return string[]
	 */
	public function get_keywords() {
		return array_values( array_unique( array_merge( array( 'bookalia', 'book', 'booking', 'appointment' ), $this->words() ) ) );
	}

	/**
	 * Load the kit's styles and script with the widget.
	 *
	 * @return string[]
	 */
	public function get_style_depends(): array {
		return array( Loader::HANDLE );
	}

	/**
	 * Load the kit's paging script with the widget.
	 *
	 * @return string[]
	 */
	public function get_script_depends(): array {
		return array( Loader::HANDLE );
	}

	/**
	 * Add the settings.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->content_controls();
		$this->kit_controls();
		$this->style_controls();
		$this->part_styles();
	}

	/**
	 * The widget's own settings.
	 *
	 * @return void
	 */
	protected function content_controls(): void {
		$fields = $this->fields();
		if ( ! $fields ) {
			return;
		}
		$this->start_controls_section( 'content', array( 'label' => __( 'Content', 'bookalia' ) ) );
		foreach ( $fields as $key => $field ) {
			$this->add_control( $key, self::field_control( $field ) );
		}
		$this->end_controls_section();
	}

	/**
	 * One field as an Elementor control.
	 *
	 * @param array $field array( label, type, options ).
	 * @return array
	 */
	public static function field_control( array $field ): array {
		$type    = (string) ( $field[1] ?? 'text' );
		$control = array(
			'label'       => (string) $field[0],
			'type'        => Controls_Manager::TEXT,
			'label_block' => false,
		);
		/**
		 * Pick list sources a field can use (Kit::choices() sources). Add-ons can add their own.
		 *
		 * @param string[] $sources Sources.
		 */
		$sources = (array) apply_filters( 'bookalia_elementor_sources', array( 'services', 'categories' ) );
		if ( 'number' === $type ) {
			$control['type'] = Controls_Manager::NUMBER;
		} elseif ( 'switch' === $type ) {
			$control['type']         = Controls_Manager::SWITCHER;
			$control['return_value'] = 'yes';
		} elseif ( 'date' === $type ) {
			$control['type']           = Controls_Manager::DATE_TIME;
			$control['picker_options'] = array( 'enableTime' => false );
		} elseif ( 'select' === $type && ! empty( $field[2] ) && is_array( $field[2] ) ) {
			$control['type']    = Controls_Manager::SELECT;
			$control['options'] = $field[2];
			$control['default'] = (string) array_key_first( $field[2] );
		} elseif ( in_array( $type, $sources, true ) ) {
			// One item to pick, with search.
			$control['type']        = Controls_Manager::SELECT2;
			$control['options']     = array( '' => (string) ( $field[2] ?? __( 'Let them choose', 'bookalia' ) ) ) + Kit::choices( $type );
			$control['default']     = '';
			$control['label_block'] = true;
		}
		// A fourth item is the starting value, like 'yes' for a switch that starts on.
		if ( isset( $field[3] ) ) {
			$control['default'] = $field[3];
		}
		return $control;
	}

	/**
	 * Show switches, texts, layout and conditions.
	 *
	 * @return void
	 */
	protected function kit_controls(): void {
		$all     = Kit::parts();
		$toggles = $this->toggles();
		$search  = $this->search_label();
		if ( $toggles || '' !== $search ) {
			$this->start_controls_section( 'bk_show', array( 'label' => __( 'Show or hide', 'bookalia' ) ) );
			if ( '' !== $search ) {
				$this->add_control(
					'show_search',
					array(
						'label'        => __( 'Show search', 'bookalia' ),
						'type'         => Controls_Manager::SWITCHER,
						'label_on'     => __( 'Show', 'bookalia' ),
						'label_off'    => __( 'Hide', 'bookalia' ),
						'return_value' => 'yes',
						'default'      => $this->search_default() ? 'yes' : '',
					)
				);
				$this->add_control(
					'bk_search_text',
					array(
						'label'       => __( 'Search box text', 'bookalia' ),
						'type'        => Controls_Manager::TEXT,
						'label_block' => true,
						'placeholder' => $search,
						'condition'   => array( 'show_search' => 'yes' ),
					)
				);
			}
			foreach ( $toggles as $part ) {
				$this->add_control(
					'show_' . $part,
					array(
						'label'        => $all[ $part ][0] ?? $part,
						'type'         => Controls_Manager::SWITCHER,
						'label_on'     => __( 'Show', 'bookalia' ),
						'label_off'    => __( 'Hide', 'bookalia' ),
						'return_value' => 'yes',
						'default'      => 'yes',
					)
				);
			}
			$this->end_controls_section();
		}

		if ( in_array( 'heading', $this->parts(), true ) || $this->has_layout() ) {
			$this->start_controls_section( 'bk_texts', array( 'label' => __( 'Texts', 'bookalia' ) ) );
			$this->add_control(
				'bk_heading',
				array(
					'label'       => __( 'Heading', 'bookalia' ),
					'type'        => Controls_Manager::TEXT,
					'label_block' => true,
					'dynamic'     => array( 'active' => true ),
				)
			);
			$this->add_control(
				'bk_subheading',
				array(
					'label'   => __( 'Subheading', 'bookalia' ),
					'type'    => Controls_Manager::TEXTAREA,
					'rows'    => 2,
					'dynamic' => array( 'active' => true ),
				)
			);
			if ( $this->has_empty_text() ) {
				$this->add_control(
					'bk_empty',
					array(
						'label'       => __( 'Text when there is nothing to show', 'bookalia' ),
						'type'        => Controls_Manager::TEXT,
						'label_block' => true,
					)
				);
			}
			$this->end_controls_section();
		}

		if ( $this->has_layout() ) {
			$this->layout_controls();
		}
		if ( $this->has_slider() || $this->has_layout() ) {
			$this->slider_controls();
		}
		if ( $this->has_cards() ) {
			$this->card_layout_controls();
		}

		$conditions = $this->conditions();
		if ( $conditions ) {
			$this->condition_controls( $conditions );
		}
	}

	/**
	 * Layout: grid, list or slider, columns and gap per device, paging. Slider shows the Slider section.
	 *
	 * @return void
	 */
	protected function layout_controls(): void {
		$this->start_controls_section( 'bk_layout_section', array( 'label' => __( 'Layout', 'bookalia' ) ) );
		$this->add_control(
			'bk_layout',
			array(
				'label'   => __( 'Layout', 'bookalia' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'grid',
				'options' => array(
					'grid'   => __( 'Grid', 'bookalia' ),
					'list'   => __( 'List', 'bookalia' ),
					'slider' => __( 'Slider', 'bookalia' ),
				),
			)
		);
		$this->add_responsive_control(
			'bk_columns',
			array(
				'label'     => __( 'Columns', 'bookalia' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''  => __( 'Fit the space', 'bookalia' ),
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'selectors' => array( '{{WRAPPER}} .bk-el' => '--bk-cols: {{VALUE}}; --bk-min: 0px;' ),
				'condition' => array( 'bk_layout' => 'grid' ),
			)
		);
		$this->add_responsive_control(
			'bk_gap',
			array(
				'label'      => __( 'Space between', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .bk-el' => '--bk-gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'bk_paging',
			array(
				'label'     => __( 'Paging', 'bookalia' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'condition' => array( 'bk_layout!' => 'slider' ),
				'options'   => array(
					''      => __( 'Show all', 'bookalia' ),
					'pages' => __( 'Page numbers', 'bookalia' ),
					'more'  => __( 'Load more button', 'bookalia' ),
				),
			)
		);
		$this->add_control(
			'bk_per_page',
			array(
				'label'     => __( 'Items per page', 'bookalia' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'default'   => 6,
				'condition' => array(
					'bk_paging!' => '',
					'bk_layout!' => 'slider',
				),
			)
		);
		$this->add_control(
			'bk_more',
			array(
				'label'       => __( 'Load more text', 'bookalia' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Load more', 'bookalia' ),
				'condition'   => array(
					'bk_paging'  => 'more',
					'bk_layout!' => 'slider',
				),
			)
		);
		$this->end_controls_section();
	}

	/**
	 * The Slider section: slides per view per device, gap, peek, autoplay, loop, speed, arrows,
	 * dots, centred slides and drag. The website script in assets/elementor/kit.js runs it.
	 *
	 * @return void
	 */
	protected function slider_controls(): void {
		$section = array( 'label' => __( 'Slider', 'bookalia' ) );
		if ( ! $this->has_slider() ) {
			$section['condition'] = array( 'bk_layout' => 'slider' );
		}
		$this->start_controls_section( 'bk_slider', $section );
		$this->add_responsive_control(
			'bk_sl_per_view',
			array(
				'label'          => __( 'Slides per view', 'bookalia' ),
				'type'           => Controls_Manager::NUMBER,
				'min'            => 1,
				'max'            => 6,
				'step'           => 0.5,
				'default'        => 3,
				'tablet_default' => 2,
				'mobile_default' => 1,
				'selectors'      => array( '{{WRAPPER}} .bk-el' => '--bk-spv: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'bk_sl_gap',
			array(
				'label'      => __( 'Space between slides', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .bk-el' => '--bk-gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'bk_sl_peek',
			array(
				'label'      => __( 'Show part of the next slide', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 200,
					),
					'%'  => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array( '{{WRAPPER}} .bk-el' => '--bk-peek: {{SIZE}}{{UNIT}};' ),
			)
		);
		$switch = function ( string $key, string $label, string $start, array $more = array() ): void {
			$this->add_control(
				$key,
				array_merge(
					array(
						'label'        => $label,
						'type'         => Controls_Manager::SWITCHER,
						'return_value' => 'yes',
						'default'      => $start,
					),
					$more
				)
			);
		};
		$switch( 'bk_sl_autoplay', __( 'Play by itself', 'bookalia' ), '', array( 'separator' => 'before' ) );
		$this->add_control(
			'bk_sl_delay',
			array(
				'label'     => __( 'Time on each slide (milliseconds)', 'bookalia' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1000,
				'step'      => 500,
				'default'   => 5000,
				'condition' => array( 'bk_sl_autoplay' => 'yes' ),
			)
		);
		$switch( 'bk_sl_pause', __( 'Pause when the mouse is over it', 'bookalia' ), 'yes', array( 'condition' => array( 'bk_sl_autoplay' => 'yes' ) ) );
		$this->add_control(
			'bk_sl_motion_note',
			array(
				'type'      => Controls_Manager::RAW_HTML,
				'raw'       => esc_html__( 'Visitors who ask their device for less motion never see it play by itself.', 'bookalia' ),
				'condition' => array( 'bk_sl_autoplay' => 'yes' ),
			)
		);
		$switch( 'bk_sl_loop', __( 'Start again after the last slide', 'bookalia' ), '' );
		$this->add_control(
			'bk_sl_speed',
			array(
				'label'   => __( 'Slide speed (milliseconds)', 'bookalia' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'step'    => 50,
				'default' => 450,
			)
		);
		$switch( 'bk_sl_center', __( 'Centre the current slide', 'bookalia' ), '' );
		$switch( 'bk_sl_drag', __( 'Drag with the mouse', 'bookalia' ), 'yes', array( 'description' => __( 'Swiping on phones and tablets always works.', 'bookalia' ) ) );
		$switch( 'bk_sl_arrows', __( 'Arrows', 'bookalia' ), 'yes', array( 'separator' => 'before' ) );
		$this->add_control(
			'bk_sl_arrows_at',
			array(
				'label'     => __( 'Arrow position', 'bookalia' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'sides',
				'options'   => array(
					'sides' => __( 'On the sides', 'bookalia' ),
					'below' => __( 'Below', 'bookalia' ),
					'above' => __( 'Above, at the end', 'bookalia' ),
				),
				'condition' => array( 'bk_sl_arrows' => 'yes' ),
			)
		);
		$switch( 'bk_sl_dots', __( 'Dots', 'bookalia' ), 'yes' );
		$this->add_control(
			'bk_sl_label',
			array(
				'label'       => __( 'Name for screen readers', 'bookalia' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => __( 'Slider', 'bookalia' ),
				'separator'   => 'before',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * Parts of a card for the Card layout section: part => CSS selectors inside the widget.
	 * Add-ons add the class names of their own cards.
	 *
	 * @return array<string, string>
	 */
	public static function card_selectors(): array {
		return Kit::selectors(
			array(
				'card'     => '.bkw-card',
				'media'    => '.bkw-card > .bkw-media',
				'body'     => '.bkw-card > .bkw-body',
				'heading'  => '.bkw-t',
				'meta'     => '.bkw-sub, .bkw-pills, .bkw-when',
				'text'     => '.bkw-desc, .bkw-more',
				'badges'   => '.bkw-chips',
				'button'   => '.bkw-foot',
				'foot'     => '.bkw-foot > a, .bkw-foot > button',
				// Where the extra space before the details and the text goes.
				'gap_meta' => '.bkw-t + .bkw-sub, .bkw-t + .bkw-pills',
				'gap_text' => '.bkw-desc',
			),
			'card'
		);
	}

	/**
	 * Whether the cards of this widget can show small badges under the text. Bookalia's own
	 * cards never do; widgets another plugin adds may.
	 *
	 * @return bool
	 */
	protected function has_badges(): bool {
		return ! str_starts_with( static::class, __NAMESPACE__ . '\\' );
	}

	/**
	 * CSS selectors for a card part, each starting at the widget.
	 *
	 * @param string $part   Part from card_selectors().
	 * @param string $suffix Ending added to each selector.
	 * @return string
	 */
	public function card_css( string $part, string $suffix = '' ): string {
		$out = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', self::card_selectors()[ $part ] ?? '' ) ) ) as $one ) {
			$out[] = '{{WRAPPER}} .bk-el ' . $one . $suffix;
		}
		return implode( ', ', $out );
	}

	/**
	 * The Card layout section. Everything is per device and starts empty, so the card keeps the
	 * site's look until changed. Start and end follow the reading direction (right to left too).
	 *
	 * @return void
	 */
	protected function card_layout_controls(): void {
		$this->start_controls_section( 'bk_card_layout', array( 'label' => __( 'Card layout', 'bookalia' ) ) );
		$this->add_responsive_control(
			'bk_cl_image',
			array(
				'label'                => __( 'Image position', 'bookalia' ),
				'type'                 => Controls_Manager::CHOOSE,
				'options'              => array(
					'top'    => array(
						'title' => __( 'Top', 'bookalia' ),
						'icon'  => 'eicon-v-align-top',
					),
					'start'  => array(
						'title' => __( 'Start (left in English)', 'bookalia' ),
						'icon'  => 'eicon-h-align-left',
					),
					'end'    => array(
						'title' => __( 'End (right in English)', 'bookalia' ),
						'icon'  => 'eicon-h-align-right',
					),
					'bottom' => array(
						'title' => __( 'Bottom', 'bookalia' ),
						'icon'  => 'eicon-v-align-bottom',
					),
				),
				// Custom properties that kit.css and the shared card use on the image and its frame.
				'selectors_dictionary' => array(
					'top'    => 'flex-direction: column; --bk-media-flex: 0 0 auto; --bk-img-h: auto; --bkw-ratio: 4 / 3;',
					'start'  => 'flex-direction: row; --bk-media-flex: 0 0 var(--bk-media-w, 40%); --bk-img-h: 100%; --bkw-ratio: auto;',
					'end'    => 'flex-direction: row-reverse; --bk-media-flex: 0 0 var(--bk-media-w, 40%); --bk-img-h: 100%; --bkw-ratio: auto;',
					'bottom' => 'flex-direction: column-reverse; --bk-media-flex: 0 0 auto; --bk-img-h: auto; --bkw-ratio: 4 / 3;',
				),
				'selectors'            => array( $this->card_css( 'card' ) => 'display: flex !important; {{VALUE}}' ),
				'toggle'               => true,
			)
		);
		$this->add_responsive_control(
			'bk_cl_image_show',
			array(
				'label'     => __( 'Image', 'bookalia' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''     => __( 'As set above', 'bookalia' ),
					'none' => __( 'No image', 'bookalia' ),
				),
				'selectors' => array( $this->card_css( 'media' ) => 'display: {{VALUE}} !important;' ),
			)
		);
		$this->add_responsive_control(
			'bk_cl_image_width',
			array(
				'label'      => __( 'Image width on the side', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%', 'px' ),
				'range'      => array(
					'%'  => array(
						'min' => 15,
						'max' => 70,
					),
					'px' => array(
						'min' => 60,
						'max' => 600,
					),
				),
				'selectors'  => array( $this->card_css( 'card' ) => '--bk-media-w: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'bk_cl_image_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => esc_html__( 'Image height, shape, fit and corners are in the Style tab, under Image.', 'bookalia' ),
			)
		);

		$align = function ( string $key, string $label, string $part, bool $justify = false ) {
			$options = array(
				'start'  => array(
					'title' => __( 'Start', 'bookalia' ),
					'icon'  => 'eicon-text-align-left',
				),
				'center' => array(
					'title' => __( 'Centre', 'bookalia' ),
					'icon'  => 'eicon-text-align-center',
				),
				'end'    => array(
					'title' => __( 'End', 'bookalia' ),
					'icon'  => 'eicon-text-align-right',
				),
			);
			if ( $justify ) {
				$options['justify'] = array(
					'title' => __( 'Justify', 'bookalia' ),
					'icon'  => 'eicon-text-align-justify',
				);
			}
			$this->add_responsive_control(
				$key,
				array(
					'label'                => $label,
					'type'                 => Controls_Manager::CHOOSE,
					'options'              => $options,
					// Text lines up with text-align; rows of pills, chips and buttons with justify-content.
					'selectors_dictionary' => array(
						'start'   => 'start',
						'center'  => 'center',
						'end'     => 'end',
						'justify' => 'justify',
					),
					'selectors'            => array( $this->card_css( $part ) => 'align-self: stretch; text-align: {{VALUE}}; justify-content: {{VALUE}};' ),
					'separator'            => 'heading' === $part ? 'before' : 'none',
				)
			);
		};
		$align( 'bk_cl_align_heading', __( 'Heading alignment', 'bookalia' ), 'heading' );
		$align( 'bk_cl_align_meta', __( 'Details alignment (date, price, length)', 'bookalia' ), 'meta' );
		$align( 'bk_cl_align_text', __( 'Text alignment', 'bookalia' ), 'text', true );
		if ( $this->has_badges() ) {
			$align( 'bk_cl_align_badges', __( 'Badges alignment', 'bookalia' ), 'badges' );
		}
		$align( 'bk_cl_align_button', __( 'Button alignment', 'bookalia' ), 'button' );
		$this->add_responsive_control(
			'bk_cl_button_width',
			array(
				'label'                => __( 'Button width', 'bookalia' ),
				'type'                 => Controls_Manager::SELECT,
				'default'              => '',
				'options'              => array(
					''     => __( 'As the theme', 'bookalia' ),
					'auto' => __( 'Fit the text', 'bookalia' ),
					'full' => __( 'Full width', 'bookalia' ),
				),
				'selectors_dictionary' => array(
					'auto' => 'flex: 0 0 auto; width: auto;',
					'full' => 'flex: 1 1 100%; width: 100%;',
				),
				'selectors'            => array( $this->card_css( 'foot' ) => '{{VALUE}}' ),
			)
		);

		$space = function ( string $key, string $label, string $target, string $rule, string $separator = 'none' ) {
			$this->add_responsive_control(
				$key,
				array(
					'label'      => $label,
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px', 'em' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 80,
						),
					),
					'selectors'  => array( $target => $rule ),
					'separator'  => $separator,
				)
			);
		};
		$space( 'bk_cl_pad_x', __( 'Card padding, sides', 'bookalia' ), $this->card_css( 'body' ), 'padding-inline: {{SIZE}}{{UNIT}};', 'before' );
		$space( 'bk_cl_pad_y', __( 'Card padding, top and bottom', 'bookalia' ), $this->card_css( 'body' ), 'padding-block: {{SIZE}}{{UNIT}};' );
		$space( 'bk_cl_gap_image', __( 'Space between image and heading', 'bookalia' ), $this->card_css( 'card' ), 'gap: {{SIZE}}{{UNIT}};' );
		$space( 'bk_cl_gap_parts', __( 'Space between the other parts', 'bookalia' ), $this->card_css( 'body' ), 'gap: {{SIZE}}{{UNIT}};' );
		$space( 'bk_cl_gap_meta', __( 'Extra space, heading to details', 'bookalia' ), $this->card_css( 'gap_meta' ), 'margin-block-start: {{SIZE}}{{UNIT}};' );
		$space( 'bk_cl_gap_text', __( 'Extra space, details to text', 'bookalia' ), $this->card_css( 'gap_text' ), 'margin-block-start: {{SIZE}}{{UNIT}};' );
		$space( 'bk_cl_gap_button', __( 'Extra space, text to button', 'bookalia' ), '{{WRAPPER}} .bk-el .bkw-foot', 'padding-block-start: {{SIZE}}{{UNIT}};' );
		$space( 'bk_cl_gap_buttons', __( 'Space between buttons', 'bookalia' ), '{{WRAPPER}} .bk-el .bkw-foot', 'gap: {{SIZE}}{{UNIT}};' );
		if ( ! $this->has_layout() && ! $this->has_slider() ) {
			$space( 'bk_cl_gap_cards', __( 'Space between cards', 'bookalia' ), '{{WRAPPER}} .bk-el', '--bk-gap: {{SIZE}}{{UNIT}};' );
		}

		$this->add_control(
			'bk_cl_order_note',
			array(
				'type'      => Controls_Manager::RAW_HTML,
				'raw'       => esc_html__( 'Order: give each part a number. Lower numbers come first. Leave empty to keep the usual order.', 'bookalia' ),
				'separator' => 'before',
			)
		);
		foreach ( array(
			'heading' => __( 'Heading order', 'bookalia' ),
			'meta'    => __( 'Details order', 'bookalia' ),
			'text'    => __( 'Text order', 'bookalia' ),
			'badges'  => __( 'Badges order', 'bookalia' ),
			'button'  => __( 'Button order', 'bookalia' ),
		) as $part => $label ) {
			if ( 'badges' === $part && ! $this->has_badges() ) {
				continue;
			}
			$this->add_responsive_control(
				'bk_cl_order_' . $part,
				array(
					'label'     => $label,
					'type'      => Controls_Manager::NUMBER,
					'min'       => 1,
					'max'       => 9,
					'selectors' => array( $this->card_css( $part ) => 'order: {{VALUE}};' ),
				)
			);
		}
		$this->end_controls_section();
	}

	/**
	 * The Conditions section: what the list includes.
	 *
	 * @param string[] $conditions Conditions.
	 * @return void
	 */
	protected function condition_controls( array $conditions ): void {
		$this->start_controls_section( 'bk_query', array( 'label' => __( 'Conditions', 'bookalia' ) ) );
		$multi = function ( string $key, string $label, array $options ): void {
			$this->add_control(
				'bk_' . $key,
				array(
					'label'       => $label,
					'type'        => Controls_Manager::SELECT2,
					'multiple'    => true,
					'label_block' => true,
					'options'     => $options,
					'default'     => array(),
				)
			);
		};
		if ( in_array( 'categories', $conditions, true ) ) {
			$cats = Kit::choices( 'categories' );
			$multi( 'cat_in', __( 'Only these categories', 'bookalia' ), $cats );
			$multi( 'cat_out', __( 'Hide these categories', 'bookalia' ), $cats );
		}
		if ( in_array( 'items', $conditions, true ) ) {
			$items = Kit::choices( $this->item_source() );
			$multi( 'ids_in', __( 'Only these', 'bookalia' ), $items );
			$multi( 'ids_out', __( 'Hide these', 'bookalia' ), $items );
		}
		/**
		 * Add the controls of an add-on's conditions, after the item lists.
		 *
		 * @param Widget   $widget     This widget.
		 * @param string[] $conditions Conditions the widget offers.
		 */
		do_action( 'bookalia_elementor_condition_controls', $this, $conditions );
		if ( in_array( 'price', $conditions, true ) ) {
			foreach ( array(
				'price_min' => __( 'Lowest price', 'bookalia' ),
				'price_max' => __( 'Highest price', 'bookalia' ),
			) as $key => $label ) {
				$this->add_control(
					'bk_' . $key,
					array(
						'label' => $label,
						'type'  => Controls_Manager::NUMBER,
						'min'   => 0,
						'step'  => 0.01,
					)
				);
			}
		}
		if ( in_array( 'order', $conditions, true ) ) {
			$this->add_control(
				'bk_orderby',
				array(
					'label'     => __( 'Order by', 'bookalia' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => 'custom',
					'separator' => 'before',
					'options'   => array(
						'custom'     => __( 'Your own order', 'bookalia' ),
						'name'       => __( 'Name', 'bookalia' ),
						'price'      => __( 'Price', 'bookalia' ),
						'popularity' => __( 'Most booked', 'bookalia' ),
						'date'       => __( 'Date', 'bookalia' ),
					),
				)
			);
			$this->add_control(
				'bk_order',
				array(
					'label'     => __( 'Order', 'bookalia' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => '',
					'options'   => array(
						''     => __( 'Most useful first', 'bookalia' ),
						'asc'  => __( 'Low to high, A to Z', 'bookalia' ),
						'desc' => __( 'High to low, Z to A', 'bookalia' ),
					),
					'condition' => array( 'bk_orderby!' => 'custom' ),
				)
			);
			$this->add_control(
				'bk_limit',
				array(
					'label' => __( 'How many to show (empty for all)', 'bookalia' ),
					'type'  => Controls_Manager::NUMBER,
					'min'   => 1,
				)
			);
		}
		$this->end_controls_section();
	}

	/**
	 * The general Style section. Everything starts empty, so the widget follows the theme until changed.
	 *
	 * @return void
	 */
	protected function style_controls(): void {
		$this->start_controls_section(
			'bk_style',
			array(
				'label' => __( 'General', 'bookalia' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'bk_note',
			array(
				'type' => Controls_Manager::RAW_HTML,
				'raw'  => esc_html__( 'Leave these empty to use your theme colours, corners and fonts.', 'bookalia' ),
			)
		);
		$looks = $this->looks();
		if ( in_array( 'accent', $looks, true ) ) {
			$this->add_control(
				'bk_accent',
				array(
					'label'     => __( 'Accent colour', 'bookalia' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .bkf' => '--bkf-ac: {{VALUE}};' ),
				)
			);
		}
		$this->add_control(
			'bk_text',
			array(
				'label'     => __( 'Text colour', 'bookalia' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .bkf' => 'color: {{VALUE}};' ),
			)
		);
		if ( in_array( 'background', $looks, true ) ) {
			$this->add_control(
				'bk_background',
				array(
					'label'     => __( 'Background colour', 'bookalia' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( '{{WRAPPER}} .bkf' => '--bkf-bg: {{VALUE}} !important;' ),
				)
			);
		}
		if ( in_array( 'radius', $looks, true ) ) {
			$this->add_control(
				'bk_radius',
				array(
					'label'      => __( 'Corners', 'bookalia' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 0,
							'max' => 40,
						),
					),
					'selectors'  => array(
						'{{WRAPPER}} .bkf' => '--bkf-r: {{SIZE}}{{UNIT}};',
						'{{WRAPPER}} .bkf .bkf-btn, {{WRAPPER}} .bkf .bkf-card' => 'border-radius: {{SIZE}}{{UNIT}};',
					),
				)
			);
		}
		$this->add_responsive_control(
			'bk_align',
			array(
				'label'     => __( 'Alignment', 'bookalia' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'left'   => array(
						'title' => __( 'Left', 'bookalia' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'bookalia' ),
						'icon'  => 'eicon-text-align-center',
					),
					'right'  => array(
						'title' => __( 'Right', 'bookalia' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array( '{{WRAPPER}} .bkf, {{WRAPPER}} .bk-el-head' => 'text-align: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'bk_padding',
			array(
				'label'      => __( 'Padding', 'bookalia' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( '{{WRAPPER}} .bk-el' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'bk_heading_type',
				'label'    => __( 'Headings', 'bookalia' ),
				'selector' => '{{WRAPPER}} .bkf h2, {{WRAPPER}} .bkf h3, {{WRAPPER}} .bkf .bkf-title',
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'bk_body_type',
				'label'    => __( 'Text', 'bookalia' ),
				'selector' => '{{WRAPPER}} .bkf',
			)
		);
		$this->end_controls_section();
	}

	/**
	 * CSS selector for a part inside this widget, with an optional ending like ":hover".
	 * Starts at the widget wrapper, so it beats the theme-following defaults.
	 *
	 * @param string $part   Part id.
	 * @param string $suffix Ending added to each selector.
	 * @return string
	 */
	public function selector( string $part, string $suffix = '' ): string {
		$own  = $this->selectors();
		$list = $own[ $part ] ?? ( Kit::parts()[ $part ][1] ?? '' );
		$out  = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', $list ) ) ) as $one ) {
			// Buttons get :not(#bkw) so theme rules with an id do not win.
			$out[] = '{{WRAPPER}} .bk-el ' . $one . ( 'button' === $part ? ':not(#bkw)' : '' ) . $suffix;
		}
		return implode( ', ', $out );
	}

	/**
	 * A Style section for each part.
	 *
	 * @return void
	 */
	protected function part_styles(): void {
		$all   = Kit::parts();
		$parts = $this->styled_parts();
		$extra = array();
		if ( $this->has_layout() && ! $this->has_slider() ) {
			// Lists show arrows and dots when their Layout is Slider.
			$extra = array_diff( array( 'arrows', 'dots' ), $parts );
			$parts = array_merge( $parts, $extra );
		}
		foreach ( $parts as $part ) {
			if ( ! isset( $all[ $part ] ) ) {
				continue;
			}
			$section = array(
				'label' => $all[ $part ][0],
				'tab'   => Controls_Manager::TAB_STYLE,
			);
			if ( in_array( $part, $extra, true ) ) {
				$section['condition'] = array( 'bk_layout' => 'slider' );
			}
			$this->start_controls_section( 'bk_s_' . $part, $section );
			if ( 'image' === $part ) {
				$this->image_style();
			} else {
				$this->box_style( $part );
			}
			$this->end_controls_section();
		}
	}

	/**
	 * Style controls for a text or box part.
	 *
	 * @param string $part Part id.
	 * @return void
	 */
	protected function box_style( string $part ): void {
		$id    = 'bks_' . $part;
		$sel   = $this->selector( $part );
		$hover = in_array( $part, array( 'card', 'button', 'filters', 'pagination', 'arrows', 'dots' ), true );
		if ( 'card' !== $part ) {
			$this->add_group_control(
				Group_Control_Typography::get_type(),
				array(
					'name'     => $id . '_type',
					'selector' => $sel,
				)
			);
		}
		$states = $hover ? array(
			''       => __( 'Normal', 'bookalia' ),
			'_hover' => __( 'Hover', 'bookalia' ),
		) : array( '' => '' );
		if ( $hover ) {
			$this->start_controls_tabs( $id . '_tabs' );
		}
		foreach ( $states as $state => $label ) {
			if ( $hover ) {
				$this->start_controls_tab( $id . '_tab' . $state, array( 'label' => $label ) );
			}
			$target = '' === $state ? $sel : $this->selector( $part, ':hover' );
			if ( 'card' !== $part ) {
				$this->add_control(
					$id . '_color' . $state,
					array(
						'label'     => __( 'Text colour', 'bookalia' ),
						'type'      => Controls_Manager::COLOR,
						'selectors' => array( $target => 'color: {{VALUE}};' ),
					)
				);
			}
			$this->add_group_control(
				Group_Control_Background::get_type(),
				array(
					'name'     => $id . '_bg' . $state,
					'types'    => array( 'classic', 'gradient' ),
					'exclude'  => array( 'image' ), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- An Elementor control option (no background image), not a query.
					'selector' => $target,
				)
			);
			if ( '' !== $state ) {
				$this->add_control(
					$id . '_border_color' . $state,
					array(
						'label'     => __( 'Border colour', 'bookalia' ),
						'type'      => Controls_Manager::COLOR,
						'selectors' => array( $target => 'border-color: {{VALUE}};' ),
					)
				);
				if ( 'card' === $part ) {
					$this->add_control(
						$id . '_lift',
						array(
							'label'      => __( 'Lift on hover', 'bookalia' ),
							'type'       => Controls_Manager::SLIDER,
							'size_units' => array( 'px' ),
							'range'      => array(
								'px' => array(
									'min' => 0,
									'max' => 20,
								),
							),
							'selectors'  => array( $target => 'transform: translateY(-{{SIZE}}{{UNIT}}); transition: transform .2s, box-shadow .2s;' ),
						)
					);
				}
			}
			$this->add_group_control(
				Group_Control_Box_Shadow::get_type(),
				array(
					'name'     => $id . '_shadow' . $state,
					'selector' => $target,
				)
			);
			if ( $hover ) {
				$this->end_controls_tab();
			}
		}
		if ( $hover ) {
			$this->end_controls_tabs();
		}
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => $id . '_border',
				'selector'  => $sel,
				'separator' => 'before',
			)
		);
		$this->add_responsive_control(
			$id . '_radius',
			array(
				'label'      => __( 'Corners', 'bookalia' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%', 'em' ),
				'selectors'  => array( $sel => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			$id . '_padding',
			array(
				'label'      => __( 'Padding', 'bookalia' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( $sel => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			$id . '_margin',
			array(
				'label'      => __( 'Margin', 'bookalia' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( $sel => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		if ( in_array( $part, array( 'arrows', 'dots' ), true ) ) {
			$this->add_responsive_control(
				$id . '_size',
				array(
					'label'      => __( 'Size', 'bookalia' ),
					'type'       => Controls_Manager::SLIDER,
					'size_units' => array( 'px' ),
					'range'      => array(
						'px' => array(
							'min' => 'dots' === $part ? 4 : 24,
							'max' => 'dots' === $part ? 24 : 72,
						),
					),
					'selectors'  => array( $sel => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};' ),
				)
			);
		}
		if ( 'dots' === $part ) {
			$this->add_control(
				$id . '_active',
				array(
					'label'     => __( 'Current dot colour', 'bookalia' ),
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $this->selector( 'dots', '[aria-current="true"]' ) => 'background-color: {{VALUE}}; border-color: {{VALUE}};' ),
				)
			);
		}
		if ( 'button' === $part ) {
			$this->add_responsive_control(
				$id . '_width',
				array(
					'label'     => __( 'Full width', 'bookalia' ),
					'type'      => Controls_Manager::SELECT,
					'default'   => '',
					'options'   => array(
						''     => __( 'Default', 'bookalia' ),
						'100%' => __( 'Yes', 'bookalia' ),
						'auto' => __( 'No', 'bookalia' ),
					),
					'selectors' => array( $sel => 'width: {{VALUE}}; justify-content: center;' ),
				)
			);
		}
		if ( 'card' === $part ) {
			$this->add_responsive_control(
				$id . '_align',
				array(
					'label'     => __( 'Text alignment', 'bookalia' ),
					'type'      => Controls_Manager::CHOOSE,
					'options'   => array(
						'start'  => array(
							'title' => __( 'Start', 'bookalia' ),
							'icon'  => 'eicon-text-align-left',
						),
						'center' => array(
							'title' => __( 'Center', 'bookalia' ),
							'icon'  => 'eicon-text-align-center',
						),
						'end'    => array(
							'title' => __( 'End', 'bookalia' ),
							'icon'  => 'eicon-text-align-right',
						),
					),
					'selectors' => array( $sel => 'text-align: {{VALUE}};' ),
				)
			);
		}
	}

	/**
	 * Style controls for images: height, ratio, fit, corners, border, shadow and space.
	 *
	 * @return void
	 */
	protected function image_style(): void {
		$sel = $this->selector( 'image' );
		$this->add_responsive_control(
			'bk_image_ratio',
			array(
				'label'     => __( 'Shape', 'bookalia' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''     => __( 'Default', 'bookalia' ),
					'1/1'  => __( 'Square', 'bookalia' ),
					'4/3'  => '4:3',
					'3/2'  => '3:2',
					'16/9' => '16:9',
					'3/4'  => '3:4',
				),
				'selectors' => array( $sel => 'aspect-ratio: {{VALUE}}; height: auto !important;' ),
			)
		);
		$this->add_responsive_control(
			'bk_image_height',
			array(
				'label'      => __( 'Height', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'vh', 'em' ),
				'range'      => array(
					'px' => array(
						'min' => 40,
						'max' => 600,
					),
				),
				'selectors'  => array( $sel => 'height: {{SIZE}}{{UNIT}} !important; aspect-ratio: auto;' ),
			)
		);
		$this->add_responsive_control(
			'bk_image_width',
			array(
				'label'      => __( 'Width', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array(
						'min' => 40,
						'max' => 600,
					),
				),
				'selectors'  => array( $sel => 'width: {{SIZE}}{{UNIT}} !important;' ),
			)
		);
		$this->add_control(
			'bk_image_fit',
			array(
				'label'     => __( 'Fit', 'bookalia' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''        => __( 'Default', 'bookalia' ),
					'cover'   => __( 'Fill the space', 'bookalia' ),
					'contain' => __( 'Show all of it', 'bookalia' ),
				),
				'selectors' => array( $sel => 'object-fit: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'bk_image_border',
				'selector' => $sel,
			)
		);
		$this->add_responsive_control(
			'bk_image_radius',
			array(
				'label'      => __( 'Corners', 'bookalia' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', '%' ),
				'selectors'  => array( $sel => 'border-radius: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'bk_image_shadow',
				'selector' => $sel,
			)
		);
		$this->add_responsive_control(
			'bk_image_margin',
			array(
				'label'      => __( 'Margin', 'bookalia' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em', '%' ),
				'selectors'  => array( $sel => 'margin: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
	}

	/**
	 * Everything the website gets from the settings: shortcode attributes, filters for the
	 * script, the show map and the wrapper. Public so tests can check the mapping.
	 *
	 * @param array $settings Widget settings.
	 * @return array{atts: array, filters: array, show: array, wrap: array}
	 */
	public function render_args( array $settings ): array {
		$atts = array();
		foreach ( array_keys( $this->fields() ) as $key ) {
			$value        = $settings[ $key ] ?? '';
			$atts[ $key ] = is_array( $value ) ? implode( ',', array_map( 'strval', $value ) ) : (string) $value;
		}
		$filters = Kit::filters( $settings, $this->conditions() );
		$atts    = array_merge( $atts, \Bookalia\Front\Query::to_atts( $filters ) );
		$empty   = trim( (string) ( $settings['bk_empty'] ?? '' ) );
		if ( '' !== $empty ) {
			$atts['empty'] = $empty;
		}
		$toggles = $this->toggles();
		$hidden  = Kit::hidden( $settings, $toggles );
		$layout  = $this->has_layout() ? (string) ( $settings['bk_layout'] ?? 'grid' ) : '';
		// "carousel" is the old name of Slider, kept for pages saved before.
		$slide = $this->has_slider() || in_array( $layout, array( 'slider', 'carousel' ), true );
		return array(
			'atts'    => array_filter( $atts, 'strlen' ),
			'filters' => $filters,
			'show'    => Kit::show( $settings, $toggles ),
			'wrap'    => array(
				'hidden'     => $hidden,
				'layout'     => $slide ? '' : $layout,
				'paging'     => $this->has_layout() && ! $slide ? (string) ( $settings['bk_paging'] ?? '' ) : '',
				'per_page'   => $this->has_layout() && ! $slide ? absint( $settings['bk_per_page'] ?? 0 ) : 0,
				'more'       => (string) ( $settings['bk_more'] ?? '' ),
				'heading'    => (string) ( $settings['bk_heading'] ?? '' ),
				'subheading' => (string) ( $settings['bk_subheading'] ?? '' ),
				'search'     => $this->search_text( $settings ),
				'slider'     => $slide ? Kit::slider( $settings ) : array(),
			),
		);
	}

	/**
	 * The search box text when the search box is on, or an empty string.
	 *
	 * @param array $settings Widget settings.
	 * @return string
	 */
	public function search_text( array $settings ): string {
		$label = $this->search_label();
		if ( '' === $label ) {
			return '';
		}
		$on = $settings['show_search'] ?? ( $this->search_default() ? 'yes' : '' );
		if ( 'yes' !== $on ) {
			return '';
		}
		$own = trim( (string) ( $settings['bk_search_text'] ?? '' ) );
		return '' !== $own ? $own : $label;
	}

	/**
	 * The widget's own markup for these attributes.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	protected function markup( array $atts ): string {
		return (string) call_user_func( array( \Bookalia\Front\Shortcodes::class, $this->method() ), $atts );
	}

	/**
	 * The full output for these settings (also used by tests).
	 *
	 * @param array $settings Widget settings.
	 * @return string
	 */
	public function output( array $settings ): string {
		$args = $this->render_args( $settings );
		$html = $this->markup( $args['atts'] );
		if ( $this->scripted() ) {
			// Script-drawn parts read these from data-options.
			$html = Kit::inject(
				$html,
				array(
					'filters' => $args['filters'],
					'show'    => in_array( false, $args['show'], true ) ? $args['show'] : array(),
					'empty'   => (string) ( $args['atts']['empty'] ?? '' ),
				)
			);
		}
		return Kit::wrap( $html, $args['wrap'] );
	}

	/**
	 * Show the widget. In the editor, script-drawn parts are filled by the live preview (Loader::preview()).
	 *
	 * @return void
	 */
	protected function render() {
		$settings = $this->get_settings_for_display();
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The shortcode and Kit::wrap() escape their own output.
		echo $this->output( is_array( $settings ) ? $settings : array() );
	}
}
