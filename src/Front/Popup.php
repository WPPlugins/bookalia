<?php
/**
 * The booking popup: opens the full booking form over any page, and the floating book button.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

defined( 'ABSPATH' ) || exit;

/**
 * A small script on every page listens for clicks on Book buttons, links with the
 * bookalia-popup class or data-bookalia-service, and links to #bookalia or
 * #bookalia-service-12. The first click loads the booking form's own script and styles,
 * which wait in a <template> at the end of the page, and opens the form in a popup.
 * Without JavaScript every one of these is a plain link to the booking page.
 */
final class Popup {

	public const HANDLE = 'bookalia-popup';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_for_float' ), 20 );
		// The popup script loads only on pages with something that opens it: the floating
		// button, a Book button in popup mode, or a "#bookalia" link in the content or a menu.
		add_filter( 'the_content', array( self::class, 'enqueue_if_linked' ), 99 );
		add_filter( 'render_block', array( self::class, 'enqueue_if_linked' ), 99 );
		add_filter( 'wp_nav_menu', array( self::class, 'enqueue_if_linked' ), 99 );
		add_filter( 'widget_text', array( self::class, 'enqueue_if_linked' ), 99 );
		add_action( 'wp_footer', array( self::class, 'float_button' ), 5 );
		add_action( 'wp_footer', array( self::class, 'lazy_assets' ), 100 );
	}

	/**
	 * Settings for the popup and the floating button.
	 *
	 * @return array
	 */
	public static function settings(): array {
		return FormSettings::all();
	}

	/**
	 * How Book buttons open the form when the button does not say: popup or page.
	 *
	 * @param string $asked The button's own mode, or empty.
	 * @return string popup or page.
	 */
	public static function mode( string $asked = '' ): string {
		$asked = strtolower( trim( $asked ) );
		if ( in_array( $asked, array( 'popup', 'page' ), true ) ) {
			return $asked;
		}
		return 'page' === ( self::settings()['popup_mode'] ?? 'popup' ) ? 'page' : 'popup';
	}

	/**
	 * Which ids a Book link can carry to the form.
	 *
	 * @return string[]
	 */
	public static function link_keys(): array {
		/**
		 * Which ids a Book link can carry to the form. Add-ons add their own.
		 *
		 * @param string[] $keys Keys, like service and category.
		 */
		return array_values( array_filter( array_map( 'sanitize_key', (array) apply_filters( 'bookalia_book_link_keys', array( 'service', 'category' ) ) ) ) );
	}

	/**
	 * Which parts of the form a Book link can skip.
	 *
	 * @return string[]
	 */
	public static function link_flags(): array {
		/**
		 * Which form parts a Book link can skip. Add-ons add their own.
		 *
		 * @param string[] $keys Keys, like hide_summary.
		 */
		return array_values( array_filter( array_map( 'sanitize_key', (array) apply_filters( 'bookalia_book_link_flags', array( 'hide_summary' ) ) ) ) );
	}

	/**
	 * The attributes of a Book link: the booking page address, and in popup mode the
	 * class and data the popup script reads. Escaped, ready to print in a tag.
	 *
	 * @param array  $args  service, category (and ids add-ons add), extras (ids, comma list), date (Y-m-d).
	 * @param string $mode  popup or page, or empty for the setting.
	 * @param string $more_classes More classes.
	 * @return string
	 */
	public static function link_attrs( array $args, string $mode = '', string $more_classes = '' ): string {
		if ( 'popup' === self::mode( $mode ) ) {
			self::enqueue();
		}
		$url = ( new Pages\Pages() )->url( 'book' );
		$url = '' !== $url ? $url : home_url( '/' );
		$out = array();
		foreach ( self::link_keys() as $key ) {
			$id = absint( $args[ $key ] ?? 0 );
			if ( $id ) {
				$url                            = add_query_arg( $key, $id, $url );
				$out[ 'data-bookalia-' . $key ] = (string) $id;
			}
		}
		$extras = self::ids( (string) ( $args['extras'] ?? '' ) );
		if ( $extras ) {
			$out['data-bookalia-extras'] = implode( ',', $extras );
		}
		// A day, or a day with a time from a date picker (the time is left out).
		$date = trim( (string) ( $args['date'] ?? '' ) );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})(?: \d{2}:\d{2}(?::\d{2})?)?$/', $date, $day ) ) {
			$out['data-bookalia-date'] = $day[1];
		}
		// Steps to skip in the form.
		foreach ( self::link_flags() as $key ) {
			if ( in_array( strtolower( trim( (string) ( $args[ $key ] ?? '' ) ) ), array( 'yes', '1', 'true', 'on' ), true ) ) {
				$out[ 'data-bookalia-' . str_replace( '_', '-', $key ) ] = '1';
			}
		}
		$classes = trim( $more_classes );
		if ( 'popup' === self::mode( $mode ) ) {
			$classes = trim( $classes . ' bookalia-popup' );
		} else {
			// On the booking page the same choices go along in the address.
			if ( $extras && absint( $args['service'] ?? 0 ) ) {
				$url = add_query_arg( 'extras', implode( ',', $extras ), $url );
			}
			if ( isset( $out['data-bookalia-date'] ) ) {
				$url = add_query_arg( 'bk_day', $out['data-bookalia-date'], $url );
			}
			if ( isset( $out['data-bookalia-hide-summary'] ) ) {
				$url = add_query_arg( 'bk_nosum', '1', $url );
			}
			$out = array();
		}
		$html = 'href="' . esc_url( $url ) . '"';
		if ( '' !== $classes ) {
			$html .= ' class="' . esc_attr( $classes ) . '"';
		}
		foreach ( $out as $name => $value ) {
			$html .= ' ' . $name . '="' . esc_attr( $value ) . '"';
		}
		return $html;
	}

	/**
	 * Ids from a comma list, positive and unique.
	 *
	 * @param string $ids_text Comma list.
	 * @return int[]
	 */
	public static function ids( string $ids_text ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $ids_text ) ) ) ) );
	}

	/**
	 * The popup script and its small styles, on every page of the website. The booking
	 * form itself loads only when someone opens the popup.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		// Not in the Elementor editor's preview, where clicks select widgets.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only skips a script.
		if ( is_admin() || isset( $_GET['elementor-preview'] ) || wp_script_is( self::HANDLE, 'enqueued' ) || wp_script_is( self::HANDLE, 'done' ) ) {
			return;
		}
		$asset_file = BOOKALIA_PATH . 'assets/build/popup.asset.php';
		if ( ! is_readable( $asset_file ) ) {
			return;
		}
		$asset   = require $asset_file;
		$version = isset( $asset['version'] ) ? (string) $asset['version'] : BOOKALIA_VERSION;
		if ( is_readable( BOOKALIA_PATH . 'assets/build/popup.css' ) ) {
			$fonts = array();
			if ( ! Shortcodes::site_headings() ) {
				wp_register_style( 'bookalia-font', BOOKALIA_URL . 'assets/fonts/fonts.css', array(), \Bookalia\Core\AssetVersion::of( 'assets/fonts/fonts.css' ) );
				$fonts[] = 'bookalia-font';
			}
			wp_enqueue_style( self::HANDLE, BOOKALIA_URL . 'assets/build/popup.css', $fonts, $version );
			wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		}
		wp_enqueue_script(
			self::HANDLE,
			BOOKALIA_URL . 'assets/build/popup.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			self::HANDLE,
			'window.bookaliaPopup = ' . wp_json_encode( self::for_js() ) . ';',
			'before'
		);
	}

	/**
	 * Load the popup when the floating button shows on this page.
	 *
	 * @return void
	 */
	public static function enqueue_for_float(): void {
		if ( self::float_shown() ) {
			self::enqueue();
		}
	}

	/**
	 * Load the popup when some printed HTML has a link or button that opens it. The HTML is
	 * not changed.
	 *
	 * @param mixed $html Printed HTML.
	 * @return mixed
	 */
	public static function enqueue_if_linked( $html ) {
		if ( is_string( $html ) && ! is_admin() && ( false !== strpos( $html, '#bookalia' ) || false !== strpos( $html, 'bookalia-popup' ) || false !== strpos( $html, 'data-bookalia-service' ) ) ) {
			self::enqueue();
		}
		return $html;
	}

	/**
	 * What the popup script needs.
	 *
	 * @return array
	 */
	public static function for_js(): array {
		$word  = bookalia_term( 'booking' );
		$title = \Bookalia\I18n\Terms::takes_an( $word )
			/* translators: %s: business word that starts with a vowel sound, like appointment. */
			? sprintf( __( 'Make an %s', 'bookalia' ), $word )
			/* translators: %s: business word, like booking or session. */
			: sprintf( __( 'Make a %s', 'bookalia' ), $word );
		return array(
			'title'   => $title,
			'close'   => __( 'Close', 'bookalia' ),
			'loading' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Loading the %s form…', 'bookalia' ), bookalia_term( 'booking' ) ),
			'failed'  => sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'The %1$s form did not load. Please try again, or open the %2$s page.', 'bookalia' ), bookalia_term( 'booking' ), bookalia_term( 'booking' ) ),
			'open'    => sprintf( /* translators: %s: business word, like service or client. */ __( 'Open the %s page', 'bookalia' ), bookalia_term( 'booking' ) ),
			'book'    => ( new Pages\Pages() )->url( 'book' ),
			'heading' => Shortcodes::site_headings() ? 'site' : 'bookalia',
			'keys'    => self::link_keys(),
			'flags'   => self::link_flags(),
		);
	}

	/**
	 * The booking form's script and styles, waiting in a template until the popup opens.
	 * Nothing here runs or loads before that. Pages that already show the form skip it.
	 *
	 * @return void
	 */
	public static function lazy_assets(): void {
		if ( is_admin() || ! wp_script_is( self::HANDLE, 'done' ) ) {
			return;
		}
		// The form's handles are added to WordPress' own lists and printed by its printers, only
		// into this template: what the page already printed is not printed twice, and nothing
		// here runs before the popup opens. The popup form can take a card, so Stripe's script
		// waits here too, when the card form is on.
		// Add-ons load their parts of the form on bookalia_front_enqueue, so every handle queued
		// here goes in the template, not only the form's own.
		$scripts_before = wp_scripts()->queue;
		$styles_before  = wp_styles()->queue;
		Shortcodes::enqueue();
		Shortcodes::stripe_script();
		$scripts = array_values( array_unique( array_merge( array( Shortcodes::HANDLE ), array_diff( wp_scripts()->queue, $scripts_before ) ) ) );
		$styles  = array_values( array_unique( array_merge( array( Shortcodes::HANDLE ), array_diff( wp_styles()->queue, $styles_before ) ) ) );
		ob_start();
		wp_styles()->do_items( $styles );
		wp_scripts()->do_items( $scripts );
		$html = (string) ob_get_clean();
		if ( '' === trim( $html ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Tags printed by WordPress' own script and style printers.
		echo "\n<template id=\"bookalia-lazy\">" . $html . "</template>\n";
	}

	/**
	 * Whether the floating button shows on this page.
	 *
	 * @return bool
	 */
	public static function float_shown(): bool {
		$set = self::settings();
		if ( empty( $set['float_on'] ) || is_admin() || is_feed() || is_embed() ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only hides the button in the admin preview.
		if ( isset( $_GET['bookalia_preview'] ) && 'float' !== sanitize_key( wp_unslash( $_GET['bookalia_preview'] ) ) ) {
			return false;
		}
		$page = (int) get_queried_object_id();
		$book = (int) ( new Pages\Pages() )->page_id( 'book' );
		$show = true;
		if ( ! empty( $set['float_hide_book'] ) && $page && $book === $page ) {
			$show = false;
		}
		if ( $show && 'chosen' === ( $set['float_pages'] ?? 'all' ) ) {
			$show = $page && in_array( $page, self::ids( (string) ( $set['float_page_ids'] ?? '' ) ), true );
		}

		/**
		 * Whether the floating book button shows on this page. Add-ons can add show rules.
		 *
		 * @param bool  $show Whether it shows.
		 * @param array $set  Booking form settings.
		 */
		return (bool) apply_filters( 'bookalia_float_button_show', $show, $set );
	}

	/**
	 * The floating book button. A plain link to the booking page, which the popup script
	 * turns into a popup.
	 *
	 * @return void
	 */
	public static function float_button(): void {
		if ( ! self::float_shown() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built with esc_* inside.
		echo self::float_html( self::settings() );
	}

	/**
	 * The button's HTML.
	 *
	 * @param array $set Booking form settings.
	 * @return string
	 */
	public static function float_html( array $set ): string {
		$position = in_array( $set['float_position'] ?? 'right', array( 'right', 'left', 'top' ), true ) ? (string) $set['float_position'] : 'right';
		$text     = trim( (string) ( $set['float_text'] ?? '' ) );
		$text     = '' !== $text ? $text : __( 'Book now', 'bookalia' );
		$icon     = self::icon( (string) ( $set['float_icon'] ?? 'calendar' ) );
		$classes  = array( 'bkf-float', 'at-' . $position );
		if ( ! empty( $set['float_phone_bar'] ) ) {
			$classes[] = 'phone-bar';
		}

		/**
		 * Classes on the floating button. Add-ons can add device rules and an entrance animation.
		 *
		 * @param string[] $classes Classes.
		 * @param array    $set     Booking form settings.
		 */
		$classes = array_map( 'sanitize_html_class', (array) apply_filters( 'bookalia_float_button_classes', $classes, $set ) );

		/**
		 * More data attributes on the floating button, name => value. Add-ons can add time rules.
		 *
		 * @param array<string, string> $attrs Attributes.
		 * @param array                 $set   Booking form settings.
		 */
		$attrs = (array) apply_filters( 'bookalia_float_button_attrs', array(), $set );
		$extra = '';
		foreach ( $attrs as $name => $value ) {
			$name = preg_replace( '/[^a-z0-9-]/', '', strtolower( (string) $name ) );
			if ( '' !== $name && 0 === strpos( $name, 'data-' ) ) {
				$extra .= ' ' . $name . '="' . esc_attr( (string) $value ) . '"';
			}
		}
		$hsite = Shortcodes::site_headings() ? ' hsite' : '';
		return sprintf(
			'<div class="%1$s%5$s"%4$s><a %2$s>%3$s<span>%6$s</span></a></div>',
			esc_attr( implode( ' ', $classes ) ),
			self::link_attrs( array(), 'popup', 'bkf-float-btn' ),
			$icon,
			$extra,
			esc_attr( $hsite ),
			esc_html( $text )
		);
	}

	/**
	 * The icons the floating button can show.
	 *
	 * @param string $key calendar, clock, sparkle or none.
	 * @return string SVG, or empty.
	 */
	public static function icon( string $key ): string {
		$paths = array(
			'calendar' => '<rect x="3" y="5" width="18" height="16" rx="3"></rect><path d="M3 10h18M8 3v4M16 3v4"></path>',
			'clock'    => '<circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path>',
			'sparkle'  => '<path d="M12 3l1.8 5.2L19 10l-5.2 1.8L12 17l-1.8-5.2L5 10l5.2-1.8z"></path><path d="M19 16l.7 1.8 1.8.7-1.8.7L19 21l-.7-1.8-1.8-.7 1.8-.7z"></path>',
		);
		if ( ! isset( $paths[ $key ] ) ) {
			return '';
		}
		return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . $paths[ $key ] . '</svg>';
	}
}
