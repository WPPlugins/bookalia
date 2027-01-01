<?php
/**
 * Keeps speed settings from breaking the booking form.
 *
 * Speed tools can delay, combine or shrink scripts. A delayed booking form waits for a scroll
 * or a second tap, and a combined one can stop working. Bookalia marks its website scripts
 * (and the WordPress scripts they need) so these tools leave them alone, using the marks and
 * lists those tools offer for this. A Site Health check tells the owner if one still does.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Script marks, speed tool exclusions and the Site Health check.
 */
final class SpeedGuard {

	public const TEST = 'bookalia_speed_settings';

	/**
	 * Parts of script addresses that speed tools must leave alone: only Bookalia's own folder
	 * (and its add-ons next to it) and its own script data. The WordPress scripts it needs get
	 * their marks from mark(), so other scripts on the site are not changed.
	 *
	 * @return string[]
	 */
	private static function patterns(): array {
		$own = rtrim( (string) wp_parse_url( BOOKALIA_URL, PHP_URL_PATH ), '/' );
		return array_values( array_filter( array( $own, 'bookaliaFront', 'bookaliaPro' ) ) );
	}

	/**
	 * Address path of the booking form script.
	 *
	 * @return string
	 */
	private static function front_script(): string {
		return (string) wp_parse_url( BOOKALIA_URL . 'assets/build/front.js', PHP_URL_PATH );
	}

	/**
	 * Marks that tell speed tools not to delay, combine or shrink a script.
	 *
	 * @var array<string, string|bool>
	 */
	private const MARKS = array(
		'data-cfasync'            => 'false',
		'data-no-optimize'        => '1',
		'data-no-defer'           => '1',
		'data-no-minify'          => '1',
		'data-pagespeed-no-defer' => true,
		'nowprocket'              => true,
	);

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! is_admin() ) {
			add_filter( 'wp_script_attributes', array( self::class, 'mark' ) );
			add_filter( 'wp_inline_script_attributes', array( self::class, 'mark' ) );
		}
		// Each speed tool's own list of scripts to leave alone. A filter of a tool that is not
		// installed never runs.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Other plugins' own hooks.
		foreach ( array( 'rocket_delay_js_exclusions', 'rocket_exclude_defer_js', 'rocket_exclude_js', 'litespeed_optm_js_defer_exc', 'litespeed_optimize_js_excludes', 'litespeed_optm_gm_js_exc', 'perfmatters_delay_js_exclusions' ) as $hook ) {
			add_filter( $hook, array( self::class, 'add_patterns' ) );
		}
		foreach ( array( 'sgo_javascript_combine_exclude', 'sgo_js_minify_exclude', 'sgo_js_async_exclude' ) as $hook ) {
			add_filter( $hook, array( self::class, 'add_handles' ) );
		}
		add_filter( 'autoptimize_filter_js_exclude', array( self::class, 'add_to_text' ) );
		// phpcs:enable
		add_filter( 'site_status_tests', array( self::class, 'tests' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * The script handles to protect: Bookalia's own and every script they need.
	 *
	 * @return string[]
	 */
	public static function handles(): array {
		static $memo = array();
		$scripts     = wp_scripts();
		$key         = count( $scripts->queue ) . '.' . count( $scripts->done ) . '.' . count( $scripts->registered );
		if ( isset( $memo[ $key ] ) ) {
			return $memo[ $key ];
		}
		$seen = array();
		$todo = array();
		foreach ( array_keys( $scripts->registered ) as $handle ) {
			if ( str_starts_with( (string) $handle, 'bookalia' ) && ( in_array( $handle, $scripts->queue, true ) || in_array( $handle, $scripts->done, true ) ) ) {
				$todo[] = (string) $handle;
			}
		}
		while ( $todo ) {
			$handle = array_pop( $todo );
			if ( isset( $seen[ $handle ] ) || ! isset( $scripts->registered[ $handle ] ) ) {
				continue;
			}
			$seen[ $handle ] = true;
			foreach ( (array) $scripts->registered[ $handle ]->deps as $dep ) {
				$todo[] = (string) $dep;
			}
		}
		$memo = array( $key => array_keys( $seen ) );
		return $memo[ $key ];
	}

	/**
	 * Add the marks to a protected script tag (and its inline parts and translations).
	 *
	 * @param array $attributes Tag attributes.
	 * @return array
	 */
	public static function mark( $attributes ): array {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$id         = isset( $attributes['id'] ) ? (string) $attributes['id'] : '';
		if ( ! preg_match( '/^(.+)-js(-before|-after|-extra|-translations)?$/', $id, $m ) || ! in_array( $m[1], self::handles(), true ) ) {
			return $attributes;
		}
		return array_merge( self::MARKS, $attributes );
	}

	/**
	 * Add Bookalia's address parts to a speed tool's list.
	 *
	 * @param mixed $items List.
	 * @return array
	 */
	public static function add_patterns( $items ): array {
		$items = is_array( $items ) ? $items : array();
		return array_values( array_unique( array_merge( $items, self::patterns() ) ) );
	}

	/**
	 * Add Bookalia's script handles to a speed tool's list.
	 *
	 * @param mixed $items List.
	 * @return array
	 */
	public static function add_handles( $items ): array {
		$items = is_array( $items ) ? $items : array();
		// Only Bookalia's own handles: the WordPress scripts they need get their marks from mark().
		$own = array_filter( self::handles(), static fn( $handle ) => str_starts_with( (string) $handle, 'bookalia' ) );
		return array_values( array_unique( array_merge( $items, $own ) ) );
	}

	/**
	 * Add Bookalia's address parts to a list written as text, comma between.
	 *
	 * @param mixed $text List.
	 * @return string
	 */
	public static function add_to_text( $text ): string {
		$text = trim( (string) $text );
		return ( '' !== $text ? $text . ', ' : '' ) . implode( ', ', self::patterns() );
	}

	/**
	 * The Site Health check (Tools, Site Health).
	 *
	 * @param array $tests Tests.
	 * @return array
	 */
	public static function tests( $tests ): array {
		$tests                        = is_array( $tests ) ? $tests : array();
		$tests['async'][ self::TEST ] = array(
			'label'             => __( 'The booking form works with speed settings', 'bookalia' ),
			'test'              => rest_url( 'bookalia/v1/site-health/speed' ),
			'has_rest'          => true,
			'async_direct_test' => array( self::class, 'result' ),
		);
		return $tests;
	}

	/**
	 * The route Site Health calls.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'bookalia/v1',
			'/site-health/speed',
			array(
				'methods'             => 'GET',
				'callback'            => static fn() => new \WP_REST_Response( self::result() ),
				'permission_callback' => static fn() => current_user_can( 'view_site_health_checks' ),
			)
		);
	}

	/**
	 * Open the booking page like a visitor and look at how the booking form script loads.
	 *
	 * @return array Site Health result.
	 */
	public static function result(): array {
		$base = array(
			'label'       => __( 'The booking form works with speed settings', 'bookalia' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'Bookalia', 'bookalia' ),
				'color' => 'orange',
			),
			'description' => '<p>' . esc_html__( 'Speed settings on this site leave the booking form script alone, so it works at once.', 'bookalia' ) . '</p>',
			'actions'     => '',
			'test'        => self::TEST,
		);

		$unknown = array_merge( $base, array( 'status' => 'recommended' ) );
		// Not checked is not the same as fine.
		$unknown['label']       = __( 'Bookalia could not check the booking form with speed settings', 'bookalia' );
		$unknown['description'] = '<p>' . esc_html__( 'We could not open your booking page or did not find the form script on it. Open the page yourself and try the form once.', 'bookalia' ) . '</p>';

		$url = ( new \Bookalia\Front\Pages\Pages() )->url( 'book' );
		if ( '' === $url ) {
			return $unknown;
		}
		// The site's own page, like a visitor sees it.
		$res = wp_remote_get(
			$url,
			array(
				'timeout' => 10,
				'headers' => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $res ) ) {
			return $unknown;
		}
		$found = self::check( (string) wp_remote_retrieve_body( $res ) );
		if ( 'missing' === $found ) {
			return $unknown;
		}
		if ( 'delayed' === $found ) {
			$base['label']       = __( 'A speed setting delays the booking form', 'bookalia' );
			$base['status']      = 'recommended';
			$base['description'] = '<p>' . esc_html__( 'A speed or cache tool on this site waits before it runs the booking form script. Customers may need to scroll or tap twice before the form works.', 'bookalia' ) . '</p><p>' . esc_html__( 'Open your speed or cache tool. Where it delays or defers scripts, add "bookalia" to the scripts it leaves alone. Then clear the cache.', 'bookalia' ) . '</p>';
		}
		return $base;
	}

	/**
	 * How the booking form script loads in a page: ok, delayed or missing.
	 *
	 * @param string $html Page HTML.
	 * @return string
	 */
	public static function check( string $html ): string {
		if ( ! preg_match_all( '#<script\b[^>]*>#i', $html, $tags ) ) {
			return 'missing';
		}
		$script = self::front_script();
		foreach ( $tags[0] as $tag ) {
			if ( '' === $script || false === strpos( $tag, $script ) ) {
				continue;
			}
			// A script that does not run on its own: an unknown type, or its address moved aside.
			$type = preg_match( '#\btype\s*=\s*["\']?([^"\'\s>]+)#i', $tag, $t ) ? strtolower( $t[1] ) : '';
			$bad  = ( '' !== $type && ! in_array( $type, array( 'text/javascript', 'module', 'application/javascript' ), true ) )
				|| ( ! preg_match( '#\ssrc\s*=#i', $tag ) && preg_match( '#data-[a-z-]*src\s*=#i', $tag ) );
			return $bad ? 'delayed' : 'ok';
		}
		return 'missing';
	}
}
