<?php
/**
 * Bookalia blocks for the block editor: one block per shortcode, a Bookalia group,
 * and ready-made patterns.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders;

use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Each block has a block.json in bookalia/blocks/<id>/ and is drawn on the server by its
 * shortcode, so a block and a shortcode always give the same HTML. Add-ons can register
 * their own blocks from their own folder with register_block().
 */
final class Blocks {

	public const HANDLE = 'bookalia-blocks';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'init' ), 20 );
		add_filter( 'block_categories_all', array( self::class, 'category' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'editor_data' ) );
		add_action( 'enqueue_block_assets', array( self::class, 'preview_assets' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the editor script and the Free blocks and patterns.
	 *
	 * @return void
	 */
	public static function init(): void {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		$asset_file = BOOKALIA_PATH . 'assets/build/blocks.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array();
		$deps       = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-api-fetch', 'wp-server-side-render', 'wp-shortcode' );
		$version    = isset( $asset['version'] ) ? (string) $asset['version'] : BOOKALIA_VERSION;
		wp_register_script( self::HANDLE, BOOKALIA_URL . 'assets/build/blocks.js', $deps, $version, true );
		wp_set_script_translations( self::HANDLE, 'bookalia' );
		if ( is_readable( BOOKALIA_PATH . 'assets/build/blocks.css' ) ) {
			wp_register_style( self::HANDLE, BOOKALIA_URL . 'assets/build/blocks.css', array(), $version );
			wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		}

		foreach ( Catalog::all() as $el ) {
			if ( 0 === strpos( (string) $el['block'], BOOKALIA_PATH ) ) {
				self::register_block( $el['id'] );
			}
		}
		self::patterns();
	}

	/**
	 * Register one part's block from its block.json. Add-ons can call this for their parts.
	 *
	 * @param string $id Part id.
	 * @return bool Whether it was registered.
	 */
	public static function register_block( string $id ): bool {
		$el = Catalog::get( $id );
		if ( ! $el || '' === (string) $el['block'] || ! is_readable( trailingslashit( (string) $el['block'] ) . 'block.json' ) ) {
			return false;
		}
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( 'bookalia/' . $id ) ) {
			return true;
		}
		$type = register_block_type(
			(string) $el['block'],
			array(
				'title'           => (string) $el['title'],
				'description'     => (string) $el['text'],
				'render_callback' => static function ( $attributes ) use ( $id ) {
					return self::render( $id, is_array( $attributes ) ? $attributes : array() );
				},
			)
		);
		return false !== $type;
	}

	/**
	 * Draw a block: its shortcode inside the block's wrapper.
	 *
	 * @param string $id         Part id.
	 * @param array  $attributes Block settings.
	 * @return string
	 */
	public static function render( string $id, array $attributes ): string {
		$html = Catalog::render( $id, $attributes );
		if ( '' === $html ) {
			return '';
		}
		$wrapper = function_exists( 'get_block_wrapper_attributes' ) && \WP_Block_Supports::$block_to_render ? get_block_wrapper_attributes() : 'class="wp-block-bookalia-' . esc_attr( $id ) . '"';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Wrapper attributes come escaped from WordPress and the shortcode escapes its own output.
		return '<div ' . $wrapper . '>' . $html . '</div>';
	}

	/**
	 * The Bookalia group in the block inserter.
	 *
	 * @param array $categories Block groups.
	 * @return array
	 */
	public static function category( $categories ): array {
		$categories = is_array( $categories ) ? $categories : array();
		foreach ( $categories as $c ) {
			if ( isset( $c['slug'] ) && 'bookalia' === $c['slug'] ) {
				return $categories;
			}
		}
		$categories[] = array(
			'slug'  => 'bookalia',
			'title' => __( 'Bookalia', 'bookalia' ),
			'icon'  => null,
		);
		return $categories;
	}

	/**
	 * Names and settings of every block for the editor script, in the site's words.
	 *
	 * @return void
	 */
	public static function editor_data(): void {
		if ( ! wp_script_is( self::HANDLE, 'registered' ) ) {
			return;
		}
		wp_add_inline_script(
			self::HANDLE,
			'window.bookaliaBlocks = ' . wp_json_encode(
				array(
					'elements' => Catalog::for_js(),
					'choices'  => 'bookalia/v1/builder/choices',
					'pickers'  => Catalog::pickers(),
					'multi'    => (object) Catalog::multi(),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * In the block editor, load the website script and styles so blocks show the real form.
	 * Only on block editor screens, never on the website.
	 *
	 * @return void
	 */
	public static function preview_assets(): void {
		if ( ! is_admin() || ! function_exists( 'get_current_screen' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen || ! method_exists( $screen, 'is_block_editor' ) || ! $screen->is_block_editor() ) {
			return;
		}
		\Bookalia\Front\Shortcodes::enqueue();
	}

	/**
	 * GET /builder/choices: the lists to pick from in the editors (services, categories and add-on lists).
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'bookalia/v1',
			'/builder/choices',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => static function () {
					return rest_ensure_response( Catalog::choices() );
				},
				'permission_callback' => static function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	/**
	 * Ready-made patterns: a book section, a services grid with a button, and an account page.
	 *
	 * @return void
	 */
	public static function patterns(): void {
		if ( ! function_exists( 'register_block_pattern' ) ) {
			return;
		}
		register_block_pattern_category( 'bookalia', array( 'label' => __( 'Bookalia', 'bookalia' ) ) );

		$heading = static function ( string $text ): string {
			return '<!-- wp:heading --><h2 class="wp-block-heading">' . esc_html( $text ) . '</h2><!-- /wp:heading -->';
		};
		$para    = static function ( string $text ): string {
			return '<!-- wp:paragraph --><p>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->';
		};
		$group   = static function ( string $inner ): string {
			return '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">' . $inner . '</div><!-- /wp:group -->';
		};

		register_block_pattern(
			'bookalia/book-section',
			array(
				'title'      => __( 'Book online section', 'bookalia' ),
				/* translators: %s: business word, like booking. */
				'content'    => $group( $heading( __( 'Book online', 'bookalia' ) ) . $para( sprintf( __( 'Pick a %s and a time that suits you. It only takes a minute.', 'bookalia' ), bookalia_term( 'service' ) ) ) . '<!-- wp:bookalia/booking-form /-->' ),
				'categories' => array( 'bookalia' ),
				'keywords'   => array( 'book', 'form' ),
			)
		);
		register_block_pattern(
			'bookalia/services-and-button',
			array(
				/* translators: %s: business word, like Services. */
				'title'      => sprintf( __( '%s with a Book button', 'bookalia' ), bookalia_term( 'service', 'plural', true ) ),
				'content'    => $group(
					$heading( bookalia_term( 'service', 'plural', true ) )
					/* translators: %s: business word, like services. */
					. $para( sprintf( __( 'See our %s and prices, then book the one you like.', 'bookalia' ), bookalia_term( 'service', 'plural' ) ) )
					. '<!-- wp:bookalia/services-grid /-->'
					. '<!-- wp:bookalia/book-button {"align":"center","size":"large"} /-->'
				),
				'categories' => array( 'bookalia' ),
				'keywords'   => array( 'services', 'prices', 'button' ),
			)
		);
		register_block_pattern(
			'bookalia/account-page',
			array(
				'title'      => __( 'Account page', 'bookalia' ),
				/* translators: %s: business word, like bookings. */
				'content'    => $group( $heading( __( 'My account', 'bookalia' ) ) . $para( sprintf( __( 'Sign in to see, move or cancel your %s.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) ) . '<!-- wp:bookalia/customer-portal /-->' ),
				'categories' => array( 'bookalia' ),
				'keywords'   => array( 'account', 'portal', 'login' ),
			)
		);
	}
}
