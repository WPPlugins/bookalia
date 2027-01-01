<?php
/**
 * The shared Elementor kit: parts, show switches, conditions and pick lists.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor;

use Bookalia\Core\Migrations\Schema;
use Bookalia\Front\Query;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia tables, always prepared, only for builder pick lists.

/**
 * Plain PHP, no Elementor classes, so the mapping from settings to what the website shows can be
 * tested without the builder. Widget.php turns this into Elementor controls.
 */
final class Kit {

	/**
	 * Pick lists already read in this request.
	 *
	 * @var array<string, array<string, string>>
	 */
	private static array $choices = array();

	/**
	 * Every part a widget can have: id => array( label, CSS selector inside the widget ).
	 * Selectors use the shared website card classes, plus the parts the website script draws.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function parts(): array {
		$parts     = array(
			'heading'     => array( __( 'Heading', 'bookalia' ), '.bk-el-head h2' ),
			'subheading'  => array( __( 'Subheading', 'bookalia' ), '.bk-el-head p' ),
			'search'      => array( __( 'Search', 'bookalia' ), '.bk-el-search input' ),
			'filters'     => array( __( 'Filter bar', 'bookalia' ), '.bkf-chips .bkf-chip' ),
			'card'        => array( __( 'Card', 'bookalia' ), '.bkw-card, .bkf-card' ),
			'image'       => array( __( 'Image', 'bookalia' ), '.bkw-media img, .bkw-avatar img, .bkf-svcph' ),
			'title'       => array( __( 'Title', 'bookalia' ), '.bkw-t, .bkf-card h3, .bkf-title' ),
			'meta'        => array( __( 'Details', 'bookalia' ), '.bkw-sub, .bkw-pill:not(.is-price), .bkw-when, .bkw-addr, .bkw-chips li' ),
			'price'       => array( __( 'Price', 'bookalia' ), '.bkw-pill.is-price' ),
			'badge'       => array( __( 'Badge', 'bookalia' ), '.bkw-badge' ),
			'description' => array( __( 'Description', 'bookalia' ), '.bkw-desc' ),
			'button'      => array( __( 'Button', 'bookalia' ), '.bkw-btn, .bkf-btn' ),
			'pagination'  => array( __( 'Pagination', 'bookalia' ), '.bk-el-pages button' ),
			'arrows'      => array( __( 'Slider arrows', 'bookalia' ), '.bk-sl-btn' ),
			'dots'        => array( __( 'Slider dots', 'bookalia' ), '.bk-sl-dots button' ),
		);
		$selectors = self::selectors( array_map( static fn( $part ) => $part[1], $parts ), 'parts' );
		foreach ( $parts as $id => $part ) {
			$parts[ $id ][1] = $selectors[ $id ] ?? $part[1];
		}
		return $parts;
	}

	/**
	 * CSS selectors with the class names add-ons use on their own cards.
	 *
	 * @param array<string, string> $selectors Part => selectors.
	 * @param string                $group     parts, hide or card.
	 * @return array<string, string>
	 */
	public static function selectors( array $selectors, string $group ): array {
		/**
		 * Filter the CSS selectors of the parts of a card.
		 *
		 * @param array<string, string> $selectors Part => selectors, split by commas.
		 * @param string                $group     parts (styles), hide (switched off) or card (layout).
		 */
		return array_map( 'strval', (array) apply_filters( 'bookalia_elementor_selectors', $selectors, $group ) );
	}

	/**
	 * Parts that hide whole elements, and what to hide for each. Some parts hide more than
	 * their styled element (the image hides its frame, the description its "More" link).
	 *
	 * @return array<string, string>
	 */
	public static function hide_selectors(): array {
		return self::selectors(
			array(
				'heading'     => '.bk-el-head h2',
				'subheading'  => '.bk-el-head p',
				'filters'     => '.bkf-chips',
				'image'       => '.bkw-media, .bkw-avatar, .bkf-svcph',
				'title'       => '.bkw-t',
				'meta'        => '.bkw-sub, .bkw-pill:not(.is-price), .bkw-when, .bkw-addr, .bkw-chips',
				'price'       => '.bkw-pill.is-price',
				'badge'       => '.bkw-badge',
				'description' => '.bkw-desc, .bkw-more',
				'button'      => '.bkw-foot, .bkw-btn',
				'pagination'  => '.bk-el-pages',
			),
			'hide'
		);
	}

	/**
	 * Wrapper classes for the parts switched off. A switch that was never touched counts as on.
	 *
	 * @param array    $settings Widget settings.
	 * @param string[] $toggles  Parts with a switch.
	 * @return string[]
	 */
	public static function hidden( array $settings, array $toggles ): array {
		$out = array();
		foreach ( $toggles as $part ) {
			$value = $settings[ 'show_' . $part ] ?? 'yes';
			if ( 'yes' !== $value ) {
				$out[] = $part;
			}
		}
		return $out;
	}

	/**
	 * The "show" map for script-drawn parts: part => true or false.
	 *
	 * @param array    $settings Widget settings.
	 * @param string[] $toggles  Parts with a switch.
	 * @return array<string, bool>
	 */
	public static function show( array $settings, array $toggles ): array {
		$hidden = self::hidden( $settings, $toggles );
		$out    = array();
		foreach ( $toggles as $part ) {
			$out[ $part ] = ! in_array( $part, $hidden, true );
		}
		return $out;
	}

	/**
	 * Clean filters from the widget's condition settings.
	 *
	 * @param array    $settings   Widget settings (keys bk_cat_in, bk_ids_in and so on).
	 * @param string[] $conditions Conditions the widget offers.
	 * @return array
	 */
	public static function filters( array $settings, array $conditions ): array {
		$keys = array(
			'categories' => array( 'cat_in', 'cat_out' ),
			'items'      => array( 'ids_in', 'ids_out' ),
			'price'      => array( 'price_min', 'price_max' ),
			'order'      => array( 'orderby', 'order', 'limit' ),
		);
		/**
		 * Condition => the filter keys it sets. Add-ons can add their own conditions.
		 *
		 * @param array<string, string[]> $keys Condition => filter keys.
		 */
		$keys = (array) apply_filters( 'bookalia_elementor_filter_keys', $keys );
		$raw  = array();
		foreach ( $conditions as $condition ) {
			foreach ( $keys[ $condition ] ?? array() as $key ) {
				if ( isset( $settings[ 'bk_' . $key ] ) ) {
					$raw[ $key ] = $settings[ 'bk_' . $key ];
				}
			}
		}
		return Query::from_atts( $raw );
	}

	/**
	 * Add keys to the first data-options of the markup, so the website script gets them.
	 *
	 * @param string $html  Markup.
	 * @param array  $extra Keys to add.
	 * @return string
	 */
	public static function inject( string $html, array $extra ): string {
		$extra = array_filter(
			$extra,
			static function ( $v ) {
				return array() !== $v && '' !== $v && null !== $v;
			}
		);
		if ( ! $extra || ! preg_match( '/data-options="([^"]*)"/', $html, $m ) ) {
			return $html;
		}
		$options = json_decode( html_entity_decode( $m[1], ENT_QUOTES ), true );
		$options = is_array( $options ) ? $options : array();
		$options = array_merge( $options, $extra );
		$attr    = 'data-options="' . esc_attr( (string) wp_json_encode( (object) $options ) ) . '"';
		$pos     = strpos( $html, $m[0] );
		return substr_replace( $html, $attr, (int) $pos, strlen( $m[0] ) );
	}

	/**
	 * The wrapper around a widget: switched off parts, layout and paging, plus the optional heading.
	 *
	 * @param string $html Widget markup.
	 * @param array  $args hidden (parts), layout, per_page, paging, heading, subheading, search (box text),
	 *                     slider (settings from Kit::slider(), turns the list into a slider).
	 * @return string
	 */
	public static function wrap( string $html, array $args ): string {
		$classes = array( 'bk-el' );
		foreach ( (array) ( $args['hidden'] ?? array() ) as $part ) {
			$classes[] = 'bk-hide-' . sanitize_html_class( (string) $part );
		}
		$layout = (string) ( $args['layout'] ?? '' );
		if ( in_array( $layout, array( 'grid', 'list', 'carousel' ), true ) ) {
			$classes[] = 'bk-layout-' . $layout;
		}
		$attrs    = '';
		$per_page = absint( $args['per_page'] ?? 0 );
		$paging   = (string) ( $args['paging'] ?? '' );
		if ( $per_page && in_array( $paging, array( 'pages', 'more' ), true ) ) {
			$attrs .= ' data-per-page="' . esc_attr( (string) $per_page ) . '" data-paging="' . esc_attr( $paging ) . '"';
			$attrs .= ' data-more="' . esc_attr( '' !== (string) ( $args['more'] ?? '' ) ? (string) $args['more'] : __( 'Load more', 'bookalia' ) ) . '"';
		}
		if ( ! empty( $args['slider'] ) && is_array( $args['slider'] ) ) {
			$classes[] = 'bk-slider';
			if ( ! empty( $args['slider']['center'] ) ) {
				$classes[] = 'bk-sl-center';
			}
			$classes[] = 'bk-sl-at-' . sanitize_html_class( (string) ( $args['slider']['arrows_at'] ?? 'sides' ) );
			$attrs    .= ' data-bk-slider="' . esc_attr( (string) wp_json_encode( $args['slider'] ) ) . '" role="region" aria-roledescription="' . esc_attr__( 'carousel', 'bookalia' ) . '"';
			$attrs    .= ' aria-label="' . esc_attr( '' !== (string) ( $args['slider']['label'] ?? '' ) ? (string) $args['slider']['label'] : __( 'Slider', 'bookalia' ) ) . '"';
		}
		$head = '';
		if ( '' !== trim( (string) ( $args['heading'] ?? '' ) ) || '' !== trim( (string) ( $args['subheading'] ?? '' ) ) ) {
			$head = '<div class="bk-el-head">'
				. ( '' !== trim( (string) ( $args['heading'] ?? '' ) ) ? '<h2>' . esc_html( (string) $args['heading'] ) . '</h2>' : '' )
				. ( '' !== trim( (string) ( $args['subheading'] ?? '' ) ) ? '<p>' . esc_html( (string) $args['subheading'] ) . '</p>' : '' )
				. '</div>';
		}
		$search = trim( (string) ( $args['search'] ?? '' ) );
		$none   = '';
		if ( '' !== $search ) {
			$classes[] = 'bk-has-search';
			// Filters the cards on the page as people type (assets/elementor/kit.js).
			$head .= '<div class="bk-el-search" role="search"><label><span class="bk-el-sr">' . esc_html( $search ) . '</span>'
				. '<input type="search" autocomplete="off" enterkeyhint="search" placeholder="' . esc_attr( $search ) . '"></label></div>';
			$none  = '<p class="bk-el-none" role="status" data-text="' . esc_attr__( 'No results. Try another word.', 'bookalia' ) . '"></p>';
		}
		return '<div class="' . esc_attr( implode( ' ', $classes ) ) . '"' . $attrs . '>' . $head . $html . $none . '</div>';
	}

	/**
	 * Slider settings for the website script from the widget's settings. Untouched switches use
	 * their starting value (arrows, dots, pause on hover and drag start on).
	 *
	 * @param array $settings Widget settings.
	 * @return array
	 */
	public static function slider( array $settings ): array {
		$on  = static function ( string $key, bool $start ) use ( $settings ): bool {
			if ( ! array_key_exists( $key, $settings ) ) {
				return $start;
			}
			return 'yes' === $settings[ $key ];
		};
		$at  = (string) ( $settings['bk_sl_arrows_at'] ?? 'sides' );
		$out = array(
			'autoplay'  => $on( 'bk_sl_autoplay', false ),
			'delay'     => max( 1000, min( 20000, (int) ( $settings['bk_sl_delay'] ?? 5000 ) ) ),
			'pause'     => $on( 'bk_sl_pause', true ),
			'loop'      => $on( 'bk_sl_loop', false ),
			'speed'     => max( 0, min( 3000, (int) ( $settings['bk_sl_speed'] ?? 450 ) ) ),
			'arrows'    => $on( 'bk_sl_arrows', true ),
			'arrows_at' => in_array( $at, array( 'sides', 'below', 'above' ), true ) ? $at : 'sides',
			'dots'      => $on( 'bk_sl_dots', true ),
			'center'    => $on( 'bk_sl_center', false ),
			'drag'      => $on( 'bk_sl_drag', true ),
			'label'     => sanitize_text_field( (string) ( $settings['bk_sl_label'] ?? '' ) ),
			'text'      => array(
				'role'  => __( 'slide', 'bookalia' ),
				'prev'  => __( 'Previous', 'bookalia' ),
				'next'  => __( 'Next', 'bookalia' ),
				/* translators: 1: slide number, 2: how many slides. */
				'slide' => __( '%1$d of %2$d', 'bookalia' ),
				/* translators: %d: slide number. */
				'go'    => __( 'Go to slide %d', 'bookalia' ),
			),
		);
		return $out;
	}

	/**
	 * A pick list for the builder: id => name. Add-ons can add their own lists with bookalia_elementor_choices.
	 * Sources: categories, services.
	 *
	 * @param string $source Source.
	 * @return array<string, string>
	 */
	public static function choices( string $source ): array {
		if ( isset( self::$choices[ $source ] ) ) {
			return self::$choices[ $source ];
		}
		$tables = array(
			'categories' => 'categories',
			'services'   => 'services',
		);
		$out    = array();
		if ( isset( $tables[ $source ] ) ) {
			$out = self::names( $tables[ $source ], 'categories' !== $source );
		}
		/**
		 * Pick lists for the Elementor conditions.
		 *
		 * @param array<string, string> $out    id => name.
		 * @param string                $source Source.
		 */
		self::$choices[ $source ] = (array) apply_filters( 'bookalia_elementor_choices', $out, $source );
		return self::$choices[ $source ];
	}

	/**
	 * Forget the pick lists (tests).
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$choices = array();
	}

	/**
	 * Names from a Bookalia table.
	 *
	 * @param string $table  Table.
	 * @param bool   $active Only active rows.
	 * @return array<string, string>
	 */
	public static function names( string $table, bool $active = true ): array {
		global $wpdb;
		if ( ! Schema::exists( $table ) ) {
			return array();
		}
		$out  = array();
		$rows = $active
			? $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i WHERE status = %s ORDER BY name LIMIT 500', Schema::table( $table ), 'active' ), ARRAY_A )
			: $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i ORDER BY name LIMIT 500', Schema::table( $table ) ), ARRAY_A );
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r['id'] ] = (string) $r['name'];
		}
		return $out;
	}
}
