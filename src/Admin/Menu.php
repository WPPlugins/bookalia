<?php
/**
 * The Bookalia page in wp-admin.
 *
 * @package Bookalia
 */

namespace Bookalia\Admin;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Adds one top-level menu page and loads the admin app on it, and nowhere else.
 */
final class Menu {

	public const SLUG = 'bookalia';

	public const HANDLE = 'bookalia-admin';

	/**
	 * Hook suffix of our page, set when the menu is added.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'menu_style' ) );
		add_filter( 'admin_body_class', array( self::class, 'body_class' ) );
	}

	/**
	 * Add the Bookalia menu page.
	 *
	 * @return void
	 */
	public static function add_menu(): void {
		$hook       = add_menu_page(
			__( 'Bookalia', 'bookalia' ),
			__( 'Bookalia', 'bookalia' ),
			Capabilities::panel_cap(),
			self::SLUG,
			array( self::class, 'render' ),
			self::icon(),
			56
		);
		self::$hook = is_string( $hook ) ? $hook : '';
	}

	/**
	 * Print the mount point. The app draws everything inside it.
	 *
	 * @return void
	 */
	public static function render(): void {
		if ( ! current_user_can( Capabilities::panel_cap() ) ) {
			return;
		}
		echo '<div id="bookalia-admin" class="bookalia-root"></div>';
	}

	/**
	 * Whether the given hook suffix is our page.
	 *
	 * @param string $hook Hook suffix from admin_enqueue_scripts.
	 * @return bool
	 */
	public static function is_page( string $hook ): bool {
		return '' !== self::$hook && self::$hook === $hook;
	}

	/**
	 * Load the app, its styles and the font, only on our page.
	 *
	 * @param string $hook Hook suffix of the current admin page.
	 * @return void
	 */
	public static function enqueue( $hook ): void {
		if ( ! is_string( $hook ) || ! self::is_page( $hook ) ) {
			return;
		}

		$asset_file = BOOKALIA_PATH . 'assets/build/admin.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array();
		$deps       = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array( 'wp-element', 'wp-i18n' );
		$version    = isset( $asset['version'] ) ? (string) $asset['version'] : BOOKALIA_VERSION;

		// Plus Jakarta Sans is bundled (assets/fonts), so the admin calls no outside server.
		wp_enqueue_style( 'bookalia-font', BOOKALIA_URL . 'assets/fonts/fonts.css', array(), \Bookalia\Core\AssetVersion::of( 'assets/fonts/fonts.css' ) );
		wp_enqueue_style( self::HANDLE, BOOKALIA_URL . 'assets/build/admin.css', array( 'bookalia-font' ), $version );
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		// WordPress's own editor, for the email messages (Visual and Code tabs).
		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}
		wp_enqueue_script( self::HANDLE, BOOKALIA_URL . 'assets/build/admin.js', $deps, $version, true );
		wp_set_script_translations( self::HANDLE, 'bookalia' );
		wp_add_inline_script( self::HANDLE, 'window.bookaliaAdmin = ' . wp_json_encode( self::boot_data() ) . ';', 'before' );

		/**
		 * Fires after the Bookalia admin app is enqueued, on the Bookalia page only.
		 * Add-ons can enqueue their own admin script here; it must depend on wp-hooks
		 * and add their filters before the app starts on dom ready.
		 *
		 * @param string $handle The admin app script handle.
		 */
		do_action( 'bookalia_admin_enqueue', self::HANDLE );
	}

	/**
	 * Mark our page so the stylesheet can hide the WordPress menu and bar there.
	 *
	 * @param string $classes Admin body classes.
	 * @return string
	 */
	public static function body_class( $classes ): string {
		$classes = is_string( $classes ) ? $classes : '';
		$screen  = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && '' !== self::$hook && self::$hook === $screen->id ) {
			$classes .= ' bookalia-app';
		}
		return $classes;
	}

	/**
	 * Data the app needs before it can talk to the REST API.
	 *
	 * @return array<string, mixed>
	 */
	public static function boot_data(): array {
		$user  = wp_get_current_user();
		$first = (string) $user->first_name;
		$name  = (string) $user->display_name;
		$zone  = \Bookalia\Availability\AvailabilityLoader::timezone( '' );
		$first = '' !== $first ? $first : strtok( '' !== $name ? $name : (string) $user->user_login, ' ' );

		$data = array(
			'lang'        => \Bookalia\I18n\Languages::html_lang(),
			'dir'         => \Bookalia\I18n\Languages::is_rtl() ? 'rtl' : 'ltr',
			'siteName'    => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'firstName'   => (string) $first,
			'userName'    => '' !== $name ? $name : (string) $user->user_login,
			'initials'    => self::initials( '' !== $name ? $name : (string) $user->user_login ),
			'email'       => (string) $user->user_email,
			'today'       => wp_date( 'D, j M', null, $zone ),
			'todayLong'   => wp_date( 'l, j F', null, $zone ),
			'todayIso'    => wp_date( 'Y-m-d', null, $zone ),
			'month'       => wp_date( 'F Y', null, $zone ),
			'hour'        => (int) wp_date( 'G', null, $zone ),
			'adminUrl'    => admin_url(),
			'logoutUrl'   => WebApp::logout_url(),
			'restUrl'     => esc_url_raw( rest_url( 'bookalia/v1/' ) ),
			'ajaxUrl'     => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
			'nonce'       => wp_create_nonce( 'wp_rest' ),
			'modules'     => self::module_states(),
			'access'      => Capabilities::for_js(),
			'exports'     => \Bookalia\Export\Datasets::allowed_ids(),
			'setupNeeded' => self::setup_needed(),
			'prefs'       => \Bookalia\Options\Registry::for_apps(),
			'terms'       => \Bookalia\I18n\Terms::for_js(),
			// The business look with the person's own colour and mode on top (MyLook).
			'look'        => MyLook::apply( Appearance::get() ),
			'myLook'      => MyLook::get(),
			'siteAccent'  => (string) Appearance::get()['accent'],
			'demo'        => \Bookalia\Setup\DemoData::has(),
			'upgradeUrl'  => 'https://getbookalia.com/pricing/',
			'frontCss'    => BOOKALIA_URL . 'assets/build/' . ( \Bookalia\I18n\Languages::is_rtl() && is_readable( BOOKALIA_PATH . 'assets/build/front-rtl.css' ) ? 'front-rtl.css' : 'front.css' ) . '?ver=' . rawurlencode( BOOKALIA_VERSION ),
			'geo'         => \Bookalia\Geo\GeoNames::ready(),
			'branding'    => Branding::show(),
			'version'     => BOOKALIA_VERSION,
		);

		/**
		 * Filter the data the admin app gets before it starts. Add-ons can add their own data here.
		 *
		 * @param array $data Boot data.
		 */
		return (array) apply_filters( 'bookalia_admin_boot', $data );
	}

	/**
	 * Whether to show the first-run setup: a new install, for someone who can change settings.
	 *
	 * @return bool
	 */
	private static function setup_needed(): bool {
		$can = current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::cap( 'settings', 'edit' ) );
		return $can && ! get_option( 'bookalia_setup_done' ) && '' === trim( (string) Plugin::instance()->settings()->get( 'general', 'business_name' ) );
	}

	/**
	 * Each module's plan and whether it is on, for badges and hiding screens.
	 *
	 * @return array<string, array{plan: string, on: bool}>
	 */
	private static function module_states(): array {
		$registry = \Bookalia\Core\Plugin::instance()->modules();
		$out      = array();
		foreach ( $registry->ids() as $id ) {
			$module     = $registry->get( $id );
			$out[ $id ] = array(
				'plan' => (string) ( $module['plan'] ?? 'free' ),
				'on'   => $registry->is_enabled( $id ) || true === \Bookalia\Rest\ModulesController::connected( $id ),
			);
		}
		return $out;
	}

	/**
	 * Up to two capital letters from a name.
	 *
	 * @param string $name Any name.
	 * @return string
	 */
	public static function initials( string $name ): string {
		$out = '';
		foreach ( preg_split( '/\s+/', trim( $name ) ) as $word ) {
			if ( '' !== $word && strlen( $out ) < 2 ) {
				$out .= strtoupper( substr( $word, 0, 1 ) );
			}
		}
		return '' !== $out ? $out : '?';
	}

	/**
	 * The menu icon: the Bookalia "B" as an SVG data URI.
	 *
	 * @return string
	 */
	private static function icon(): string {
		// The logo is drawn by menu_style(), so WordPress shows no icon of its own here.
		return 'none';
	}

	/**
	 * The Bookalia "b" logo as the menu icon. The menu item itself keeps WordPress' own colours,
	 * like every other item. Added on every admin page as an inline style of a handle with no file.
	 *
	 * @return void
	 */
	public static function menu_style(): void {
		$mark = static function ( string $ink, string $block ): string {
			$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="14 4 98 112"><rect x="20" y="8" width="23" height="104" rx="11.5" fill="' . $ink . '"/><path d="M94.32 78.99 A24.5 24.5 0 1 1 67.01 51.68" fill="none" stroke="' . $ink . '" stroke-width="23"/><path d="M72.99 51.68 A24.5 24.5 0 0 1 94.32 73.01" fill="none" stroke="' . $block . '" stroke-width="23"/></svg>';
			return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Menu icons need a data URI.
		};
		$item = '#adminmenu .toplevel_page_' . self::SLUG;
		$css  = $item . ' .wp-menu-image{background:url("' . $mark( '#A7AAAD', '#F26B1D' ) . '") no-repeat center/19px auto}'
			. $item . ' .wp-menu-image:before{content:none}';
		wp_register_style( 'bookalia-menu-icon', false, array(), BOOKALIA_VERSION );
		wp_add_inline_style( 'bookalia-menu-icon', $css );
		wp_enqueue_style( 'bookalia-menu-icon' );
	}
}
