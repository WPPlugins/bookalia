<?php
/**
 * The Bookalia item in the WordPress top bar.
 *
 * @package Bookalia
 */

namespace Bookalia\Admin;

use Bookalia\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * An orange "Bookalia" item in the black WordPress top bar, in wp-admin and on the website,
 * with quick links into the Bookalia page. Only people who can open Bookalia see it.
 */
final class AdminBar {

	public const NODE = 'bookalia';

	public const ORANGE = '#F26B1D';

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		// After WordPress' own items (site name, updates, comments, New).
		add_action( 'admin_bar_menu', array( self::class, 'add' ), 75 );
		add_action( 'admin_bar_init', array( self::class, 'style' ) );
	}

	/**
	 * Whether the current person may see the item.
	 *
	 * @return bool
	 */
	public static function can_see(): bool {
		return is_user_logged_in() && current_user_can( Capabilities::panel_cap() );
	}

	/**
	 * A link into the Bookalia page, like url( 'calendar' ).
	 *
	 * @param string $route Screen key with an optional query.
	 * @return string
	 */
	public static function url( string $route = '' ): string {
		$url = admin_url( 'admin.php?page=' . Menu::SLUG );
		return '' === $route ? $url : $url . '#/' . ltrim( $route, '#/' );
	}

	/**
	 * The quick links the current person may open: id => [ title, href ].
	 *
	 * @return array<string, array{title: string, href: string}>
	 */
	public static function items(): array {
		$can = static function ( string $area, string $action = 'view' ): bool {
			return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::cap( $area, $action ) );
		};

		$items = array();
		if ( $can( 'dashboard' ) ) {
			$items['dashboard'] = array(
				'title' => __( 'Dashboard', 'bookalia' ),
				'href'  => self::url( 'dashboard' ),
			);
		}
		if ( $can( 'calendar' ) ) {
			$items['calendar'] = array(
				'title' => __( 'Calendar', 'bookalia' ),
				'href'  => self::url( 'calendar' ),
			);
		}
		if ( $can( 'bookings' ) ) {
			$items['bookings'] = array(
				'title' => bookalia_term( 'booking', 'plural', true ),
				'href'  => self::url( 'appointments' ),
			);
		}
		if ( $can( 'bookings', 'add' ) ) {
			$items['new'] = array(
				/* translators: %s: business word, like booking or appointment. */
				'title' => sprintf( __( 'New %s', 'bookalia' ), bookalia_term( 'booking' ) ),
				'href'  => self::url( 'appointments?new=1' ),
			);
		}
		if ( $can( 'settings' ) ) {
			$items['settings'] = array(
				'title' => __( 'Settings', 'bookalia' ),
				'href'  => self::url( 'settings' ),
			);
		}

		/**
		 * Filter the quick links under Bookalia in the WordPress top bar. Add-ons can add their own.
		 * Each link is id => [ 'title' => text, 'href' => address ].
		 *
		 * @param array $items Links, in order.
		 */
		$items = apply_filters( 'bookalia_admin_bar_items', $items );
		$out   = array();
		foreach ( is_array( $items ) ? $items : array() as $id => $item ) {
			if ( is_array( $item ) && ! empty( $item['title'] ) && ! empty( $item['href'] ) ) {
				$out[ sanitize_key( (string) $id ) ] = array(
					'title' => (string) $item['title'],
					'href'  => (string) $item['href'],
				);
			}
		}
		return $out;
	}

	/**
	 * Add the item and its links to the top bar.
	 *
	 * @param \WP_Admin_Bar $bar The top bar.
	 * @return void
	 */
	public static function add( $bar ): void {
		if ( ! $bar instanceof \WP_Admin_Bar || ! self::can_see() ) {
			return;
		}
		$label = __( 'Bookalia', 'bookalia' );
		$bar->add_node(
			array(
				'id'    => self::NODE,
				'title' => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html( $label ) . '</span>',
				'href'  => esc_url( self::url() ),
				'meta'  => array( 'title' => $label ),
			)
		);
		foreach ( self::items() as $id => $item ) {
			$bar->add_node(
				array(
					'parent' => self::NODE,
					'id'     => self::NODE . '-' . $id,
					'title'  => esc_html( $item['title'] ),
					'href'   => esc_url( $item['href'] ),
				)
			);
		}
	}

	/**
	 * The Bookalia icon, added to WordPress' own top bar styles.
	 *
	 * @return void
	 */
	public static function style(): void {
		if ( ! self::can_see() ) {
			return;
		}
		wp_add_inline_style( 'admin-bar', self::css() );
	}

	/**
	 * The CSS: the Bookalia "b" icon next to the label, icon only on phones like WordPress' own
	 * items. The item keeps WordPress' own colours, like every other item in the top bar.
	 *
	 * @return string
	 */
	public static function css(): string {
		$svg  = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="14 4 98 112"><rect x="20" y="8" width="23" height="104" rx="11.5" fill="#A7AAAD"/><path d="M94.32 78.99 A24.5 24.5 0 1 1 67.01 51.68" fill="none" stroke="#A7AAAD" stroke-width="23"/><path d="M72.99 51.68 A24.5 24.5 0 0 1 94.32 73.01" fill="none" stroke="' . self::ORANGE . '" stroke-width="23"/></svg>';
		$icon = 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- CSS icons need a data URI.
		$top  = '#wpadminbar #wp-admin-bar-' . self::NODE;
		// WordPress hides every icon's background in the top bar, so the logo needs a stronger rule.
		$icn = '#wpadminbar>#wp-toolbar>#wp-admin-bar-root-default>#wp-admin-bar-' . self::NODE . '>.ab-item .ab-icon';
		return $icn . '{float:none!important;display:inline-block!important;vertical-align:top;width:16px!important;height:32px!important;margin:0!important;margin-inline-end:6px!important;padding:0!important;background:url("' . $icon . '") no-repeat center/15px auto!important}'
			. $icn . ':before{content:none!important}'
			. '@media screen and (max-width:782px){'
			. '#wpadminbar li' . substr( $top, strlen( '#wpadminbar ' ) ) . '{display:block}'
			. $top . '>.ab-item{width:52px;padding:0;text-align:center;overflow:hidden}'
			. $icn . '{width:52px!important;height:46px!important;margin:0!important;background-size:22px auto!important}'
			. $top . '>.ab-item .ab-label{display:none!important}'
			. '}';
	}
}
