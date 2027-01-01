<?php
/**
 * Adds the Bookalia widgets when Elementor is active.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing here needs Elementor to load. The widget classes are only read inside its hooks.
 */
final class Loader {

	/**
	 * Handle of the kit's styles and paging script.
	 */
	public const HANDLE = 'bookalia-elementor';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'elementor/elements/categories_registered', array( self::class, 'category' ) );
		add_action( 'elementor/widgets/register', array( self::class, 'widgets' ) );
		add_action( 'elementor/preview/enqueue_scripts', array( self::class, 'preview' ) );
		add_action( 'elementor/frontend/after_register_styles', array( self::class, 'assets' ) );
		add_action( 'elementor/frontend/after_register_scripts', array( self::class, 'assets' ) );
		add_action( 'elementor/editor/after_enqueue_styles', array( self::class, 'editor_style' ) );
	}

	/**
	 * Register the kit's CSS and paging script. Elementor loads them with each Bookalia widget.
	 *
	 * @return void
	 */
	public static function assets(): void {
		$url = plugins_url( 'assets/elementor/', BOOKALIA_FILE );
		if ( ! wp_style_is( self::HANDLE, 'registered' ) ) {
			wp_register_style( self::HANDLE, $url . 'kit.css', array(), \Bookalia\Core\AssetVersion::of( 'assets/elementor/kit.css' ) );
			wp_style_add_data( self::HANDLE, 'rtl', false );
			wp_add_inline_style( self::HANDLE, self::hide_css() );
		}
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			wp_register_script( self::HANDLE, $url . 'kit.js', array(), \Bookalia\Core\AssetVersion::of( 'assets/elementor/kit.js' ), true );
		}
		/**
		 * After the kit's style and script are registered, so an add-on can add its own lists.
		 *
		 * @param string $handle Handle of both.
		 */
		do_action( 'bookalia_elementor_assets', self::HANDLE );
	}

	/**
	 * Rules that hide the parts switched off in a widget.
	 *
	 * @return string
	 */
	public static function hide_css(): string {
		$css = '';
		foreach ( Kit::hide_selectors() as $part => $selectors ) {
			$list = array();
			foreach ( array_map( 'trim', explode( ',', $selectors ) ) as $one ) {
				$list[] = '.bk-el.bk-hide-' . $part . ' ' . $one;
			}
			$css .= implode( ',', $list ) . '{display:none!important}';
		}
		return $css;
	}

	/**
	 * The Bookalia "b" on our group in the editor panel.
	 *
	 * @return void
	 */
	public static function editor_style(): void {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="14 4 98 112"><rect x="20" y="8" width="23" height="104" rx="11.5"/><path d="M94.32 78.99 A24.5 24.5 0 1 1 67.01 51.68" fill="none" stroke="#000" stroke-width="23"/><path d="M72.99 51.68 A24.5 24.5 0 0 1 94.32 73.01" fill="none" stroke="#000" stroke-width="23"/></svg>';
		$uri = 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An icon mask needs a data URI.
		wp_register_style( 'bookalia-elementor-editor', false, array(), BOOKALIA_VERSION );
		wp_enqueue_style( 'bookalia-elementor-editor' );
		wp_add_inline_style(
			'bookalia-elementor-editor',
			'.bookalia-icon-b{display:inline-block;width:1em;height:1em}.bookalia-icon-b:before{content:"";display:block;width:100%;height:100%;background:#F26B1D;-webkit-mask:url("' . $uri . '") no-repeat center/contain;mask:url("' . $uri . '") no-repeat center/contain}'
			. '#elementor-panel-category-bookalia .elementor-panel-category-title{color:#F26B1D}'
			// Bookalia widget icons are orange in the panel, the navigator and search, in light and dark.
			. '.elementor-panel .bk-eicon,.elementor-element .icon .bk-eicon,#elementor-navigator .bk-eicon,.elementor-editor-dark-mode .elementor-panel .bk-eicon,.e-ui-theme-dark .bk-eicon,.bk-eicon{color:#F26B1D!important}'
			. '.elementor-element:hover .icon .bk-eicon{color:#D9580F!important}'
		);
	}

	/**
	 * Live preview in the Elementor editor: load the website script in the preview frame and
	 * fill each Bookalia box when Elementor draws (or redraws) a widget.
	 *
	 * @return void
	 */
	public static function preview(): void {
		\Bookalia\Front\Shortcodes::enqueue();
		self::assets();
		wp_enqueue_style( self::HANDLE );
		wp_enqueue_script( self::HANDLE );
		wp_add_inline_script(
			\Bookalia\Front\Shortcodes::HANDLE,
			'window.addEventListener("elementor/frontend/init",function(){if(!window.elementorFrontend||!elementorFrontend.hooks){return;}elementorFrontend.hooks.addAction("frontend/element_ready/widget",function(s){var el=s&&s[0]?s[0]:s;if(!el||!el.querySelectorAll||!window.bookaliaFrontUI){return;}el.querySelectorAll(".bkf[data-bookalia]:not([data-ready])").forEach(function(b){if(!b.closest(".bkf-pop")){window.bookaliaFrontUI.mount(b);}});});});'
		);
	}

	/**
	 * The Bookalia group in the widget panel.
	 *
	 * @param object $manager Elementor elements manager.
	 * @return void
	 */
	public static function category( $manager ): void {
		$manager->add_category(
			'bookalia',
			array(
				'title' => __( 'Bookalia', 'bookalia' ),
				'icon'  => 'bookalia-icon-b',
			)
		);
	}

	/**
	 * Register the widgets. Add-ons can add more with the bookalia_elementor_widgets filter.
	 *
	 * @param object $manager Elementor widgets manager.
	 * @return void
	 */
	public static function widgets( $manager ): void {
		$classes = array(
			Widgets\BookingForm::class,
			Widgets\BookButton::class,
			Widgets\ServicesGrid::class,
			Widgets\ServicesSlider::class,
			Widgets\Login::class,
			Widgets\Register::class,
			Widgets\ResetPassword::class,
			Widgets\AccountIcon::class,
			Widgets\CustomerPortal::class,
			Widgets\BookingConfirmation::class,
			Widgets\Reschedule::class,
			Widgets\Cancel::class,
			Widgets\BusinessInfo::class,
			Widgets\LinkPage::class,
		);

		/**
		 * Filter the Elementor widget classes.
		 *
		 * @param string[] $classes Class names.
		 */
		foreach ( (array) apply_filters( 'bookalia_elementor_widgets', $classes ) as $class ) {
			$manager->register( new $class() );
		}
	}
}
