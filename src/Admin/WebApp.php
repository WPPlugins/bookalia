<?php
/**
 * The phone app: the Bookalia admin page as an installable web app.
 *
 * @package Bookalia
 */

namespace Bookalia\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * A web app manifest, icons, an offline page and a service worker, all served by this site.
 * Nothing is sent to other servers. The service worker only looks after the Bookalia admin
 * page, and never stores bookings or other private data: it keeps only the offline page. It also
 * shows push notifications (Bookalia\Push) once a person turns them on, and opens the right
 * screen when one is tapped.
 */
final class WebApp {

	public const MANIFEST = 'bookalia_app_manifest';
	public const WORKER   = 'bookalia_app_sw';
	public const OFFLINE  = 'bookalia_app_offline';

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		foreach ( array(
			self::MANIFEST => 'manifest',
			self::WORKER   => 'worker',
			self::OFFLINE  => 'offline',
		) as $action => $method ) {
			// Browsers fetch the manifest and the worker without the login cookie, so these also
			// answer signed out visitors. They hold no private data.
			add_action( 'wp_ajax_' . $action, array( self::class, $method ) );
			add_action( 'wp_ajax_nopriv_' . $action, array( self::class, $method ) );
		}
		add_action( 'admin_head', array( self::class, 'head' ) );
		add_action( 'login_enqueue_scripts', array( self::class, 'login_script' ) );
		add_filter( 'bookalia_admin_boot', array( self::class, 'boot' ) );
	}

	/**
	 * The address of the Bookalia admin page. The app opens here and only looks after this page.
	 *
	 * @return string
	 */
	public static function scope(): string {
		return admin_url( 'admin.php?page=' . Menu::SLUG );
	}

	/**
	 * Where the installed team app stays: the WordPress admin and the login page, so the login
	 * page (with its passkey button) and the page after logging out open inside the app. The scope
	 * is the longest common start of admin_url() and wp_login_url(), so it also fits sites that
	 * moved those pages. Website pages a customer uses (pay links, the portal, the booking form)
	 * stay outside it and open in the browser. The service worker still only looks after the
	 * Bookalia page (scope()). The customers' app (Bookalia\Push\CustomerApp) has its own id and
	 * the account page as scope.
	 *
	 * @return string
	 */
	public static function app_scope(): string {
		return self::common_scope( admin_url(), wp_login_url(), home_url( '/' ) );
	}

	/**
	 * The longest common start of the admin and login addresses. When they are on different
	 * sites, or share only the site root (so website pages would open in the team app), the
	 * admin address alone. The admin address always starts with the result, so the start
	 * address (the Bookalia page) is always inside the scope.
	 *
	 * @param string $admin Admin address, like https://example.com/wp-admin/.
	 * @param string $login Login address, like https://example.com/wp-login.php.
	 * @param string $home  Website address, like https://example.com/ (optional).
	 * @return string
	 */
	public static function common_scope( string $admin, string $login, string $home = '' ): string {
		$strip = static fn( string $url ): string => (string) preg_replace( '/[?#].*$/s', '', $url );
		$admin = $strip( $admin );
		$login = $strip( $login );
		$a     = wp_parse_url( $admin );
		$l     = wp_parse_url( $login );
		if ( ! is_array( $a ) || ! is_array( $l ) || empty( $a['host'] ) ) {
			return $admin;
		}
		foreach ( array( 'scheme', 'host', 'port' ) as $part ) {
			if ( strtolower( (string) ( $a[ $part ] ?? '' ) ) !== strtolower( (string) ( $l[ $part ] ?? '' ) ) ) {
				return $admin;
			}
		}
		$a_path = (string) ( $a['path'] ?? '/' );
		$l_path = (string) ( $l['path'] ?? '/' );
		$max    = min( strlen( $a_path ), strlen( $l_path ) );
		$same   = 0;
		while ( $same < $max && $a_path[ $same ] === $l_path[ $same ] ) {
			++$same;
		}
		$path = substr( $a_path, 0, $same );
		$root = '' !== $home ? trim( (string) wp_parse_url( $home, PHP_URL_PATH ), '/' ) : '';
		// Only the site root, or a part of it: every website page would open in the team app.
		if ( '' === trim( $path, '/' ) || ( '' !== $root && 0 === strpos( $root . '/', ltrim( $path, '/' ) ) ) ) {
			return $admin;
		}
		$pos = strpos( $admin, $path, strlen( (string) ( $a['scheme'] ?? '' ) ) + 3 );
		return false === $pos ? $admin : substr( $admin, 0, $pos + strlen( $path ) );
	}

	/**
	 * Where to go after logging out of Bookalia: the login page, which brings the person back to
	 * the Bookalia dashboard (not wp-admin).
	 *
	 * @return string
	 */
	public static function logout_url(): string {
		// Raw address (no &amp;), so the app can open it and the nonce is read.
		return html_entity_decode( wp_logout_url( wp_login_url( self::scope() ) ), ENT_QUOTES );
	}

	/**
	 * Address of one of our files.
	 *
	 * @param string $action MANIFEST, WORKER or OFFLINE.
	 * @return string
	 */
	public static function url( string $action ): string {
		return admin_url( 'admin-ajax.php?action=' . $action );
	}

	/**
	 * The colour of the phone's top bar.
	 *
	 * @return string
	 */
	private static function color(): string {
		/**
		 * Filter the app colour.
		 *
		 * @param string $color Hex colour.
		 */
		$color = sanitize_hex_color( (string) apply_filters( 'bookalia_app_color', \Bookalia\Front\SiteLook::brand_accent() ) );
		return $color ? $color : \Bookalia\Front\SiteLook::bookalia_accent();
	}

	/**
	 * Tell the app where its worker lives.
	 *
	 * @param array $data Boot data.
	 * @return array
	 */
	public static function boot( $data ): array {
		$data        = is_array( $data ) ? $data : array();
		$data['app'] = array(
			'worker' => self::url( self::WORKER ),
			'scope'  => self::scope(),
		);
		return $data;
	}

	/**
	 * Manifest and phone tags, on the Bookalia page only.
	 *
	 * @return void
	 */
	public static function head(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! Menu::is_page( (string) $screen->id ) ) {
			return;
		}
		printf( '<link rel="manifest" href="%s">' . "\n", esc_url( self::url( self::MANIFEST ) ) );
		printf( '<meta name="theme-color" content="%s">' . "\n", esc_attr( self::color() ) );
		echo '<meta name="mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-capable" content="yes">' . "\n";
		echo '<meta name="apple-mobile-web-app-status-bar-style" content="default">' . "\n";
		printf( '<meta name="apple-mobile-web-app-title" content="%s">' . "\n", esc_attr( self::short_name() ) );
		printf( '<link rel="apple-touch-icon" href="%s">' . "\n", esc_url( BOOKALIA_URL . 'assets/app/apple-touch-icon.png' ) );
	}

	/**
	 * On the login page opened from the installed team app (it brings people back to Bookalia),
	 * tick "Remember Me", so the app keeps them signed in. Only in the installed app. The script
	 * runs in the page footer, after the form.
	 *
	 * @return void
	 */
	public static function login_script(): void {
		$to = isset( $_REQUEST['redirect_to'] ) && is_string( $_REQUEST['redirect_to'] ) ? sanitize_url( wp_unslash( $_REQUEST['redirect_to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only compared to tick a box, never printed or saved.
		if ( false === strpos( $to, 'page=' . Menu::SLUG ) ) {
			return;
		}
		wp_register_script( 'bookalia-app-login', false, array(), BOOKALIA_VERSION, true );
		wp_add_inline_script( 'bookalia-app-login', '(function(){var b=document.getElementById("rememberme");if(b&&((window.matchMedia&&window.matchMedia("(display-mode: standalone)").matches)||window.navigator.standalone===true)){b.checked=true;}})();' );
		wp_enqueue_script( 'bookalia-app-login' );
	}

	/**
	 * The name under the icon on the home screen.
	 *
	 * @return string
	 */
	private static function short_name(): string {
		return __( 'Bookalia', 'bookalia' );
	}

	/**
	 * The manifest as an array.
	 *
	 * @return array
	 */
	public static function manifest_data(): array {
		$site = wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
		$icon = BOOKALIA_URL . 'assets/app/';
		return array(
			/* translators: %s: site name. */
			'name'             => '' !== $site ? sprintf( __( '%s Bookalia', 'bookalia' ), $site ) : self::short_name(),
			'short_name'       => self::short_name(),
			'description'      => sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Your %1$s, calendar and %2$s.', 'bookalia' ), bookalia_term( 'booking', 'plural' ), bookalia_term( 'customer', 'plural' ) ),
			'id'               => self::scope(),
			'start_url'        => self::scope(),
			'scope'            => self::app_scope(),
			'display'          => 'standalone',
			'orientation'      => 'any',
			'background_color' => self::color(),
			'theme_color'      => self::color(),
			'lang'             => \Bookalia\I18n\Languages::html_lang(),
			'dir'              => \Bookalia\I18n\Languages::is_rtl() ? 'rtl' : 'ltr',
			'icons'            => array(
				array(
					'src'     => $icon . 'icon-192.png',
					'sizes'   => '192x192',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $icon . 'icon-512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => $icon . 'icon-maskable-512.png',
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'maskable',
				),
			),
		);
	}

	/**
	 * Send the manifest.
	 *
	 * @return void
	 */
	public static function manifest(): void {
		nocache_headers();
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( self::manifest_data(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * The service worker code. Pages of the Bookalia admin come from the network; when there is
	 * no network, the offline page shows instead. Nothing else is stored.
	 *
	 * @return string
	 */
	public static function worker_js(): string {
		$cache = 'bookalia-app-' . preg_replace( '/[^a-z0-9.-]/i', '', BOOKALIA_VERSION . '-' . \Bookalia\I18n\Languages::current() );
		$vars  = wp_json_encode(
			array(
				'cache'   => $cache,
				'offline' => self::url( self::OFFLINE ),
				'scope'   => self::scope(),
				'icon'    => BOOKALIA_URL . 'assets/app/icon-192.png',
				'badge'   => BOOKALIA_URL . 'assets/app/icon-192.png',
				'title'   => self::short_name(),
			),
			JSON_UNESCAPED_SLASHES
		);
		// The code is a plain file in the plugin; only its settings line is filled in here.
		$code = (string) file_get_contents( BOOKALIA_PATH . 'assets/app/admin-sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this plugin.
		$code = (string) preg_replace( '#\A/\*.*?\*/\n#s', '', $code );
		return strtr( $code, array( '{ /* BOOKALIA_CONFIG */ }' => (string) $vars ) );
	}

	/**
	 * Send the service worker.
	 *
	 * @return void
	 */
	public static function worker(): void {
		nocache_headers();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		echo self::worker_js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed code; the values in it are JSON encoded.
		exit;
	}

	/**
	 * The offline page.
	 *
	 * @return string
	 */
	public static function offline_html(): string {
		ob_start();
		?>
<!doctype html>
<html lang="<?php echo esc_attr( \Bookalia\I18n\Languages::html_lang() ); ?>" dir="<?php echo \Bookalia\I18n\Languages::is_rtl() ? 'rtl' : 'ltr'; ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="<?php echo esc_attr( self::color() ); ?>">
<title><?php esc_html_e( 'You are offline', 'bookalia' ); ?></title>
		<?php echo self::offline_style(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by WordPress from fixed CSS with an escaped colour. ?>
</head>
<body>
<main class="card">
<svg class="logo" viewBox="0 0 120 120" width="72" height="72" aria-hidden="true" focusable="false"><rect width="120" height="120" rx="36" fill="#F26B1D"/><g transform="translate(20.94 22.8) scale(0.62)"><rect x="20" y="8" width="23" height="104" rx="11.5" fill="#FFFFFF"/><path d="M94.32 78.99 A24.5 24.5 0 1 1 67.01 51.68" fill="none" stroke="#FFFFFF" stroke-width="23"/><path d="M72.99 51.68 A24.5 24.5 0 0 1 94.32 73.01" fill="none" stroke="#0E0E10" stroke-width="23"/></g></svg>
<h1><?php esc_html_e( 'You are offline', 'bookalia' ); ?></h1>
<p><?php esc_html_e( 'Bookalia needs the internet to show your bookings. Check your connection and try again.', 'bookalia' ); ?></p>
<button type="button" id="bk-retry"><?php esc_html_e( 'Try again', 'bookalia' ); ?></button>
</main>
		<?php echo \Bookalia\Core\InlineAssets::script( 'bookalia-app-offline', 'document.getElementById("bk-retry").addEventListener("click",function(){location.reload();});' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by WordPress from fixed code. ?>
</body>
</html>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * The offline page styles, printed by WordPress inline in the page itself: the page is kept by
	 * the service worker and shows with no network, so it cannot load a stylesheet file.
	 *
	 * @return string
	 */
	private static function offline_style(): string {
		$css = ':root{color-scheme:light dark;--bg:#F4F3FB;--card:rgba(255,255,255,.8);--ink:#1B1A2E;--mut:#6B6A80;--ac:' . esc_attr( self::color() ) . '}'
			. "\n" . '@media (prefers-color-scheme:dark){:root{--bg:#121220;--card:rgba(255,255,255,.07);--ink:#F3F2FA;--mut:#A9A8BE}}'
			. "\n" . '*{box-sizing:border-box}'
			. "\n" . 'body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:16px;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
			. "\n" . '.card{width:100%;max-width:380px;padding:28px 22px;border-radius:24px;background:var(--card);text-align:center;box-shadow:0 20px 50px rgba(40,30,90,.12)}'
			. "\n" . '.logo{display:block;width:72px;height:72px;margin:0 auto}'
			. "\n" . 'h1{font-size:22px;margin:16px 0 6px}'
			. "\n" . 'p{margin:0 0 20px;color:var(--mut)}'
			. "\n" . 'button{min-height:44px;padding:0 22px;border:0;border-radius:14px;background:var(--ac);color:#fff;font:inherit;font-weight:600;cursor:pointer}';
		return \Bookalia\Core\InlineAssets::style( 'bookalia-app-offline', $css );
	}

	/**
	 * Send the offline page.
	 *
	 * @return void
	 */
	public static function offline(): void {
		header( 'Content-Type: text/html; charset=utf-8' );
		header( 'Cache-Control: public, max-age=86400' );
		echo self::offline_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built above with every value escaped.
		exit;
	}
}
