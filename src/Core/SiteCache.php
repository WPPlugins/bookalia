<?php
/**
 * Caches and Bookalia: changes show on the website at once.
 *
 * Bookalia never caches pages itself. It works with the cache tools a site already has:
 * when the owner saves something that shows on the website, Bookalia asks those tools to
 * clear, the same way they ask other plugins to. The website parts also ask for the newest
 * settings when they open (public/fresh), so a page kept by a cache still shows them.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

use Bookalia\Front\Shortcodes;
use Bookalia\Front\Skeleton;
use Bookalia\Front\SiteLook;

defined( 'ABSPATH' ) || exit;

/**
 * Clear site caches on save, the "Clear cache" link and fresh website settings.
 */
final class SiteCache {

	public const OPTION = 'bookalia_content_version';

	public const HOOK = 'bookalia_clear_site_cache';

	public const ACTION = 'bookalia_clear_cache';

	/**
	 * Saves to these Bookalia routes never change what the website shows (or it loads them live).
	 *
	 * @var string[]
	 */
	private const SKIP = array( 'public', 'portal', 'bookings', 'booking', 'customers', 'customer-merge', 'payments', 'ai', 'assistant', 'dashboard', 'search', 'export', 'import', 'alerts', 'push', 'calendars', 'checkin', 'check-in', 'my-schedule', 'support', 'version', 'next-steps', 'geo', 'inbox', 'chat', 'reports', 'activity', 'notes', 'invoices', 'share', 'notifications', 'messages', 'waitlist', 'tasks', 'jobs', 'logs' );

	/**
	 * Whether a clear is already waiting for the end of this request.
	 *
	 * @var bool
	 */
	private static bool $pending = false;

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'rest_request_after_callbacks', array( self::class, 'after_save' ), 10, 3 );
		add_filter( 'rest_post_dispatch', array( self::class, 'no_store' ), 10, 3 );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
		add_action( self::HOOK, array( self::class, 'clear_now' ) );
		add_action( 'admin_post_' . self::ACTION, array( self::class, 'clear_from_link' ) );
		add_filter( 'bookalia_admin_bar_items', array( self::class, 'bar_item' ), 50 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'done_note' ) );
		add_action( 'wp_enqueue_scripts', array( self::class, 'done_note' ) );
		// A new Bookalia version: website pages ask for the newest settings once.
		add_action( 'upgrader_process_complete', array( self::class, 'touch' ) );
	}

	/**
	 * The current settings version. Changes on every save that shows on the website.
	 *
	 * @return string
	 */
	public static function version(): string {
		return BOOKALIA_VERSION . '.' . (int) get_option( self::OPTION, 0 );
	}

	/**
	 * Mark the website settings as changed.
	 *
	 * @return void
	 */
	public static function touch(): void {
		update_option( self::OPTION, time() . wp_rand( 100, 999 ), false );
	}

	/**
	 * After a save in Bookalia: new version, and the site caches clear.
	 *
	 * @param mixed            $response Response.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function after_save( $response, $handler, $request ) {
		unset( $handler );
		if ( ! $request instanceof \WP_REST_Request || ! self::changes_site( $request ) ) {
			return $response;
		}
		if ( is_wp_error( $response ) || ( $response instanceof \WP_HTTP_Response && $response->get_status() >= 400 ) ) {
			return $response;
		}
		self::touch();
		self::queue();
		return $response;
	}

	/**
	 * Whether a request saves something the website shows.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return bool
	 */
	public static function changes_site( \WP_REST_Request $request ): bool {
		if ( 'GET' === $request->get_method() || 'HEAD' === $request->get_method() ) {
			return false;
		}
		if ( ! preg_match( '#^/bookalia[a-z-]*/v\d+/([a-z0-9_-]+)#', (string) $request->get_route(), $m ) ) {
			return false;
		}
		if ( in_array( $m[1], self::SKIP, true ) ) {
			return false;
		}
		if ( ! is_user_logged_in() || ! current_user_can( Capabilities::panel_cap() ) ) {
			return false;
		}
		/**
		 * Filter whether Bookalia clears the site caches after this save. Return false to turn
		 * clearing on save off (the "Clear cache" link still works).
		 *
		 * @param bool   $clear  True to clear.
		 * @param string $route  The REST route that was saved, like /bookalia/v1/services.
		 * @param string $method POST, PUT, PATCH or DELETE.
		 */
		return (bool) apply_filters( 'bookalia_clear_cache_on_save', true, (string) $request->get_route(), (string) $request->get_method() );
	}

	/**
	 * Clear the caches soon, once, without slowing down the save.
	 *
	 * @return void
	 */
	public static function queue(): void {
		if ( self::$pending ) {
			return;
		}
		self::$pending = true;
		if ( function_exists( 'as_enqueue_async_action' ) && function_exists( 'as_has_scheduled_action' ) ) {
			if ( ! as_has_scheduled_action( self::HOOK, array(), 'bookalia' ) ) {
				as_enqueue_async_action( self::HOOK, array(), 'bookalia' );
			}
			return;
		}
		add_action( 'shutdown', array( self::class, 'clear_now' ) );
	}

	/**
	 * Clear the page caches (for the Action Scheduler job and the shutdown hook).
	 *
	 * @return void
	 */
	public static function clear_now(): void {
		self::clear( false );
	}

	/**
	 * Ask every cache tool on the site to clear. Each call is guarded, so a cache tool that
	 * is missing or fails never stops the others or the save.
	 *
	 * @param bool $all Also the page builder's style files (the "Clear cache" link).
	 * @return int How many cache tools cleared.
	 */
	public static function clear( bool $all = true ): int {
		$done  = 0;
		$calls = array(
			// Functions other plugins call to clear the page cache, each only when it exists.
			static fn() => function_exists( 'rocket_clean_domain' ) ? ( rocket_clean_domain() || true ) : false,
			static fn() => function_exists( 'w3tc_flush_all' ) ? ( w3tc_flush_all() || true ) : false,
			static fn() => function_exists( 'wp_cache_clear_cache' ) ? ( wp_cache_clear_cache() || true ) : false,
			static fn() => function_exists( 'sg_cachepress_purge_cache' ) ? ( sg_cachepress_purge_cache() || true ) : false,
			static fn() => function_exists( 'wpo_cache_flush' ) ? ( wpo_cache_flush() || true ) : false,
			static fn() => function_exists( 'spinupwp_purge_site' ) ? ( spinupwp_purge_site() || true ) : false,
			static fn() => function_exists( 'pantheon_wp_clear_edge_all' ) ? ( pantheon_wp_clear_edge_all() || true ) : false,
			static fn() => class_exists( '\WpeCommon' ) && method_exists( '\WpeCommon', 'purge_varnish_cache' ) ? ( \WpeCommon::purge_varnish_cache() || true ) : false,
			static fn() => class_exists( '\autoptimizeCache' ) && method_exists( '\autoptimizeCache', 'clearall' ) ? ( \autoptimizeCache::clearall() || true ) : false,
			static fn() => class_exists( '\Swift_Performance_Cache' ) && method_exists( '\Swift_Performance_Cache', 'clear_all_cache' ) ? ( \Swift_Performance_Cache::clear_all_cache() || true ) : false,
			static fn() => class_exists( '\FlyingPress\Purge' ) && method_exists( '\FlyingPress\Purge', 'purge_everything' ) ? ( \FlyingPress\Purge::purge_everything() || true ) : false,
		);
		// Actions other plugins listen to for "clear everything", each only when someone listens.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Other plugins' own hooks.
		foreach ( array( 'litespeed_purge_all', 'wpfc_clear_all_cache', 'cache_enabler_clear_complete_cache', 'wphb_clear_page_cache', 'breeze_clear_all_cache', 'rt_nginx_helper_purge_all', 'cloudflare_purge_everything' ) as $hook ) {
			$calls[] = static function () use ( $hook ) {
				if ( ! has_action( $hook ) ) {
					return false;
				}
				do_action( $hook ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Other plugins' own hooks, from the list above.
				return true;
			};
		}
		// phpcs:enable
		if ( $all ) {
			$calls[] = static function () {
				if ( ! class_exists( '\Elementor\Plugin' ) || ! isset( \Elementor\Plugin::$instance->files_manager ) ) {
					return false;
				}
				\Elementor\Plugin::$instance->files_manager->clear_cache();
				return true;
			};
		}
		foreach ( $calls as $call ) {
			try {
				$done += $call() ? 1 : 0;
			} catch ( \Throwable $e ) {
				unset( $e );
			}
		}
		/**
		 * After Bookalia asked the site caches to clear. Hosts and add-ons can clear their own here.
		 *
		 * @param bool $all True for the "Clear cache" link, false after a save.
		 */
		do_action( 'bookalia_site_cache_cleared', $all );
		return $done;
	}

	/**
	 * Saved settings and lists are never kept by a browser or a cache in front of the site.
	 *
	 * @param mixed            $response Response.
	 * @param \WP_REST_Server  $server   Server.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function no_store( $response, $server, $request ) {
		unset( $server );
		if ( $response instanceof \WP_HTTP_Response && $request instanceof \WP_REST_Request && str_starts_with( (string) $request->get_route(), '/bookalia' ) && empty( $response->get_headers()['Cache-Control'] ) ) {
			$response->header( 'Cache-Control', 'no-store, max-age=0' );
		}
		return $response;
	}

	/**
	 * GET public/fresh?v=: the newest website settings when they changed after the page was made.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'bookalia/v1',
			'/public/fresh',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'fresh' ),
				// Public on purpose: the same website settings and styles every visitor's page has. Read only.
				'permission_callback' => '__return_true',
				'args'                => array(
					'v' => array(
						'type'              => 'string',
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * The fresh settings answer.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public static function fresh( \WP_REST_Request $request ): \WP_REST_Response {
		$now = self::version();
		if ( (string) $request->get_param( 'v' ) === $now ) {
			return new \WP_REST_Response(
				array(
					'v'    => $now,
					'same' => true,
				)
			);
		}
		return new \WP_REST_Response(
			array(
				'v'    => $now,
				'boot' => Shortcodes::boot_settings(),
				'css'  => self::front_css(),
			)
		);
	}

	/**
	 * The same CSS as the website style's inline part: placeholder and look.
	 *
	 * @return string
	 */
	public static function front_css(): string {
		$parts = array( Skeleton::css() );
		$look  = SiteLook::css();
		if ( '' !== $look ) {
			$parts[] = '/* bookalia-look */' . SiteLook::shield( $look );
		}
		return implode( "\n", $parts );
	}

	/**
	 * Whether the current person may clear the caches.
	 *
	 * @return bool
	 */
	public static function can_clear(): bool {
		return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::cap( 'settings', 'edit' ) ) || current_user_can( 'manage_options' );
	}

	/**
	 * "Clear cache" under Bookalia in the WordPress top bar.
	 *
	 * @param array $items Links.
	 * @return array
	 */
	public static function bar_item( $items ): array {
		$items = is_array( $items ) ? $items : array();
		if ( ! self::can_clear() ) {
			return $items;
		}
		$back                 = self::here();
		$url                  = add_query_arg(
			array(
				'action'   => self::ACTION,
				'back'     => rawurlencode( $back ),
				'_wpnonce' => wp_create_nonce( self::ACTION ),
			),
			admin_url( 'admin-post.php' )
		);
		$items['clear-cache'] = array(
			'title' => __( 'Clear cache', 'bookalia' ),
			'href'  => $url,
		);
		return $items;
	}

	/**
	 * The address of the page being shown, to come back to after clearing.
	 *
	 * @return string
	 */
	private static function here(): string {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		if ( '' === $uri ) {
			return admin_url();
		}
		// The site's own scheme, host and port, with the path of this page.
		$home = wp_parse_url( home_url() );
		$port = isset( $home['port'] ) ? ':' . (int) $home['port'] : '';
		$url  = ( is_ssl() ? 'https' : 'http' ) . '://' . ( $home['host'] ?? '' ) . $port . $uri;
		return remove_query_arg( array( 'bookalia_cache' ), $url );
	}

	/**
	 * The "Clear cache" link: clear everything, then go back to the same page.
	 *
	 * @return void
	 */
	public static function clear_from_link(): void {
		check_admin_referer( self::ACTION );
		if ( ! self::can_clear() ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'bookalia' ), '', array( 'response' => 403 ) );
		}
		self::touch();
		self::clear( true );
		$back = isset( $_GET['back'] ) && is_string( $_GET['back'] ) ? esc_url_raw( wp_unslash( $_GET['back'] ) ) : '';
		$back = wp_validate_redirect( $back, admin_url() );
		// The Bookalia page keeps its screen after the #.
		$hash = '';
		if ( false !== strpos( $back, '#' ) ) {
			list( $back, $hash ) = explode( '#', $back, 2 );
			$hash                = '#' . $hash;
		}
		wp_safe_redirect( add_query_arg( 'bookalia_cache', 'cleared', $back ) . $hash );
		exit;
	}

	/**
	 * A short note after clearing, that goes away by itself.
	 *
	 * @return void
	 */
	public static function done_note(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a note, changes nothing.
		$flag = isset( $_GET['bookalia_cache'] ) ? sanitize_key( wp_unslash( $_GET['bookalia_cache'] ) ) : '';
		if ( 'cleared' !== $flag || ! self::can_clear() ) {
			return;
		}
		$text = wp_json_encode( __( 'Cache cleared. Your changes are live now.', 'bookalia' ) );
		wp_register_script( 'bookalia-cache-note', false, array(), BOOKALIA_VERSION, true );
		wp_enqueue_script( 'bookalia-cache-note' );
		wp_add_inline_script(
			'bookalia-cache-note',
			'(function(){try{var u=new URL(location.href);u.searchParams.delete("bookalia_cache");history.replaceState(null,"",u.toString());}catch(e){}'
			. 'var n=document.createElement("div");n.id="bookalia-cache-note";n.setAttribute("role","status");n.textContent=' . $text . ';'
			. 'n.style.cssText="position:fixed;z-index:999999;inset-inline:0;bottom:24px;margin:0 auto;width:max-content;max-width:calc(100% - 32px);box-sizing:border-box;padding:12px 18px;border-radius:14px;background:#15142b;color:#fff;font:600 14px/1.4 -apple-system,BlinkMacSystemFont,sans-serif;box-shadow:0 10px 30px rgba(0,0,0,.25)";'
			. 'document.body.appendChild(n);setTimeout(function(){n.remove();},5000);})();'
		);
	}
}
