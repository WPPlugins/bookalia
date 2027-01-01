<?php
/**
 * The Bookalia language: the owner picks it in setup or Settings, General.
 *
 * @package Bookalia
 */

namespace Bookalia\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Bookalia's own words come from translate.wordpress.org: WordPress keeps them as language
 * packs (none are bundled). The owner picks the Bookalia language as the first step of setup,
 * or later in Settings, General. It is saved in the bookalia_locale option and only changes
 * Bookalia's own text domains (bookalia, and the ones add-ons add with the
 * bookalia_language_dirs filter): admin, website parts, emails and samples. The WordPress
 * site language stays as it is. Without a pick, Bookalia follows the WordPress language
 * (Bookalia\I18n\Languages).
 *
 * Bookalia never loads a file itself. WordPress loads its words just in time, and Bookalia
 * only swaps the language in the file name WordPress asks for, when that file is there.
 */
final class Language {

	public const OPTION = 'bookalia_locale';

	/**
	 * True while Bookalia asks WordPress for the folder of the picked language.
	 *
	 * @var bool
	 */
	private static bool $finding = false;

	/**
	 * Text domain => one more folder to look in for its files ('' when the folder WordPress
	 * gives is enough). Add-ons can add their text domains and bundled folders.
	 *
	 * @return array<string, string>
	 */
	private static function dirs(): array {
		/**
		 * Text domains that follow the Bookalia language, each with one more folder to look in
		 * for its files ('' for none). Add-ons can add their own here.
		 *
		 * @param array<string, string> $dirs Text domain => folder.
		 */
		$dirs = (array) apply_filters( 'bookalia_language_dirs', array( 'bookalia' => '' ) );
		return array_filter( $dirs, 'is_string' );
	}

	/**
	 * Hook Bookalia's language into WordPress. Call once, early.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'plugin_locale', array( self::class, 'plugin_locale' ), 20, 2 );
		add_filter( 'lang_dir_for_domain', array( self::class, 'lang_dir' ), 20, 3 );
		add_filter( 'load_translation_file', array( self::class, 'translation_file' ), 20, 3 );
		add_filter( 'load_textdomain_mofile', array( self::class, 'mofile' ), 20, 2 );
		add_filter( 'load_script_translation_file', array( self::class, 'script_file' ), 20, 3 );
		add_filter( 'style_loader_src', array( self::class, 'style_src' ), 20, 2 );
		add_action( 'change_locale', array( self::class, 'reload' ) );
		add_action( 'update_option_' . self::OPTION, array( self::class, 'reload' ) );
		add_action( 'add_option_' . self::OPTION, array( self::class, 'reload' ) );
		// Words that loaded before every add-on was there load again, in the Bookalia language.
		add_action( 'init', array( self::class, 'reload' ), 20 );
		add_filter( 'bookalia_locale', array( self::class, 'locale' ) );
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * The language picked for Bookalia, or '' when the owner has not picked one.
	 *
	 * @return string
	 */
	public static function picked(): string {
		$locale = (string) get_option( self::OPTION, '' );
		return '' !== $locale && ( 'en_US' === $locale || isset( self::known()[ $locale ] ) ) ? $locale : '';
	}

	/**
	 * The language Bookalia's words are in right now.
	 *
	 * @return string
	 */
	public static function current(): string {
		return Languages::current();
	}

	/**
	 * Filter bookalia_locale: the picked language, unless a locale switch or a multi-language
	 * plugin on the website decides.
	 *
	 * @param string $locale Locale WordPress would use.
	 * @return string
	 */
	public static function locale( $locale ) {
		$picked = self::picked();
		// The locale switcher is made late in WordPress' start; before that, nothing is switched.
		$switched = function_exists( 'is_locale_switched' ) && isset( $GLOBALS['wp_locale_switcher'] ) && is_locale_switched();
		if ( '' !== $picked && ! $switched && ( is_admin() || wp_doing_cron() || '' === Multilingual::plugin() || self::is_rest() ) ) {
			return $picked;
		}
		return (string) $locale;
	}

	/**
	 * Whether this is a Bookalia REST request without its own language.
	 *
	 * @return bool
	 */
	private static function is_rest(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only reads which language to use.
		return defined( 'REST_REQUEST' ) && REST_REQUEST && empty( $_GET['lang'] );
	}

	/**
	 * Filter: the locale WordPress uses for Bookalia's text domains.
	 *
	 * @param string $locale Locale.
	 * @param string $domain Text domain.
	 * @return string
	 */
	public static function plugin_locale( $locale, $domain ) {
		return isset( self::dirs()[ $domain ] ) && '' !== self::picked() ? self::current() : $locale;
	}

	/**
	 * Filter lang_dir_for_domain: when WordPress has no folder for a Bookalia text domain in the
	 * site language, use the folder it has for the Bookalia language. WordPress then asks for
	 * the file, and translation_file() swaps the language in its name.
	 *
	 * @param string|false $path   Folder WordPress found, or false.
	 * @param string       $domain Text domain.
	 * @param string       $locale Locale WordPress asked for.
	 * @return string|false
	 */
	public static function lang_dir( $path, $domain, $locale ) {
		if ( ! empty( $path ) || self::$finding || ! isset( self::dirs()[ (string) $domain ] ) || '' === self::picked() ) {
			return $path;
		}
		$want = self::current();
		if ( $want === (string) $locale ) {
			return $path;
		}
		global $wp_textdomain_registry;
		if ( ! is_object( $wp_textdomain_registry ) || ! method_exists( $wp_textdomain_registry, 'get' ) ) {
			return $path;
		}
		self::$finding = true;
		$found         = $wp_textdomain_registry->get( (string) $domain, $want );
		self::$finding = false;
		return is_string( $found ) && '' !== $found ? $found : $path;
	}

	/**
	 * The same file in the Bookalia language: in the same folder, else in the text domain's own
	 * folder. Only a file that is there is used.
	 *
	 * @param string $file   File path WordPress asks for.
	 * @param string $domain Text domain.
	 * @param string $tail   Pattern for what follows the locale in the file name.
	 * @return string '' when Bookalia does not change it.
	 */
	private static function swap( string $file, string $domain, string $tail ): string {
		$dirs = self::dirs();
		if ( ! isset( $dirs[ $domain ] ) || '' === self::picked() ) {
			return '';
		}
		$name = basename( $file );
		if ( ! preg_match( '/^' . preg_quote( $domain, '/' ) . '-([A-Za-z0-9_@]+)(' . $tail . ')$/', $name, $m ) ) {
			return '';
		}
		$want = self::current();
		if ( $m[1] === $want ) {
			return '';
		}
		$new     = $domain . '-' . $want . $m[2];
		$folders = array( dirname( $file ) );
		if ( '' !== $dirs[ $domain ] ) {
			$folders[] = $dirs[ $domain ];
		}
		foreach ( $folders as $folder ) {
			$path = trailingslashit( $folder ) . $new;
			if ( is_readable( $path ) ) {
				return $path;
			}
		}
		// English is in the plugin itself and has no file. A path without a file stops WordPress
		// from loading the language of the site instead.
		return 'en_US' === $want ? trailingslashit( dirname( $file ) ) . $new : '';
	}

	/**
	 * Filter: the file WordPress loads for a Bookalia text domain, in the Bookalia language.
	 *
	 * @param string $file   File path.
	 * @param string $domain Text domain.
	 * @param string $locale Locale WordPress asked for.
	 * @return string
	 */
	public static function translation_file( $file, $domain, $locale = '' ) {
		unset( $locale );
		if ( ! is_string( $file ) ) {
			return $file;
		}
		$own = self::swap( $file, (string) $domain, '\\.mo|\\.l10n\\.php' );
		return '' !== $own ? $own : $file;
	}

	/**
	 * Filter: the same for the .mo path WordPress asks for first.
	 *
	 * @param string $file   File path.
	 * @param string $domain Text domain.
	 * @return string
	 */
	public static function mofile( $file, $domain ) {
		return self::translation_file( $file, $domain );
	}

	/**
	 * Filter: the JSON translations for Bookalia's scripts in the Bookalia language.
	 *
	 * @param string|false $file   File path.
	 * @param string       $handle Script handle.
	 * @param string       $domain Text domain.
	 * @return string|false
	 */
	public static function script_file( $file, $handle, $domain ) {
		unset( $handle );
		if ( ! is_string( $file ) ) {
			return $file;
		}
		$own = self::swap( $file, (string) $domain, '-[A-Za-z0-9_.-]+\\.json' );
		return '' !== $own ? $own : $file;
	}

	/**
	 * Filter: Bookalia's styles use their right to left file when the Bookalia language is
	 * written right to left, even when the WordPress site language is not (and the other way).
	 *
	 * @param string $src    Style URL.
	 * @param string $handle Style handle.
	 * @return string
	 */
	public static function style_src( $src, $handle ) {
		if ( ! is_string( $src ) || ! str_starts_with( (string) $handle, 'bookalia' ) || '' === self::picked() ) {
			return $src;
		}
		$styles = wp_styles();
		if ( empty( $styles->registered[ $handle ]->extra['rtl'] ) || 'replace' !== $styles->registered[ $handle ]->extra['rtl'] ) {
			return $src;
		}
		$want = Languages::is_rtl();
		$has  = str_contains( $src, '-rtl.css' );
		if ( $want && ! $has ) {
			return preg_replace( '/\.css(\?|$)/', '-rtl.css$1', $src, 1 );
		}
		if ( ! $want && $has ) {
			return str_replace( '-rtl.css', '.css', $src );
		}
		return $src;
	}

	/**
	 * Let WordPress load Bookalia's text domains again, just in time, in the current language.
	 *
	 * @return void
	 */
	public static function reload(): void {
		if ( '' === self::picked() ) {
			return;
		}
		foreach ( array_keys( self::dirs() ) as $domain ) {
			unload_textdomain( $domain, true );
			// WordPress keeps the files of a reloadable text domain: drop them so the new language wins.
			if ( class_exists( 'WP_Translation_Controller' ) ) {
				\WP_Translation_Controller::get_instance()->unload_textdomain( $domain );
			}
		}
	}

	/**
	 * Locale => name in that language.
	 *
	 * @return array<string, string>
	 */
	public static function all(): array {
		// A language shows only when its translation is really there: a language pack WordPress
		// downloaded from translate.wordpress.org, or a file in a folder an add-on gives.
		$list      = array( 'en_US' => 'English' );
		$installed = function_exists( 'wp_get_installed_translations' ) ? wp_get_installed_translations( 'plugins' ) : array();
		$packs     = isset( $installed['bookalia'] ) && is_array( $installed['bookalia'] ) ? $installed['bookalia'] : array();
		$extra     = (string) ( self::dirs()['bookalia'] ?? '' );
		$extra     = '' !== $extra ? trailingslashit( $extra ) : '';
		foreach ( self::known() as $locale => $name ) {
			if ( isset( $packs[ $locale ] ) || ( '' !== $extra && ( file_exists( $extra . 'bookalia-' . $locale . '.mo' ) || file_exists( $extra . 'bookalia-' . $locale . '.l10n.php' ) ) ) ) {
				$list[ $locale ] = $name;
			}
		}
		return $list;
	}

	/**
	 * Every language Bookalia knows, file or not.
	 *
	 * @return array<string, string>
	 */
	private static function known(): array {
		return array(
			'ar'    => 'العربية',
			'es_ES' => 'Español',
			'fr_FR' => 'Français',
			'ru_RU' => 'Русский',
			'zh_CN' => '简体中文',
			'ja'    => '日本語',
			'ko_KR' => '한국어',
			'de_DE' => 'Deutsch',
			'pt_BR' => 'Português (Brasil)',
			'it_IT' => 'Italiano',
		);
	}

	/**
	 * The list for setup and Settings, General, with the one in use.
	 *
	 * @return array{current: string, languages: array<int, array{locale: string, name: string}>}
	 */
	public static function choices(): array {
		$list    = array();
		$all     = self::all();
		$current = self::picked();
		if ( '' === $current ) {
			$current = get_locale();
		}
		if ( ! isset( $all[ $current ] ) ) {
			$current = 'en_US';
		}
		foreach ( $all as $locale => $name ) {
			$list[] = array(
				'locale' => $locale,
				'name'   => $name,
			);
		}
		return array(
			'current'   => $current,
			'languages' => $list,
		);
	}

	/**
	 * Use a language for all of Bookalia: admin, website parts, emails and new samples.
	 * The WordPress site language does not change.
	 *
	 * @param string $locale Locale from the list.
	 * @return array{locale: string}
	 */
	public static function use( string $locale ): array {
		if ( ! isset( self::all()[ $locale ] ) ) {
			$locale = 'en_US';
		}
		update_option( self::OPTION, $locale );
		return array( 'locale' => $locale );
	}

	/**
	 * GET and POST /bookalia/v1/language: the choices, and picking one.
	 *
	 * @return void
	 */
	public static function routes(): void {
		register_rest_route(
			'bookalia/v1',
			'/language',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => static fn() => rest_ensure_response( self::choices() ),
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
				),
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => static fn( \WP_REST_Request $request ) => rest_ensure_response( self::use( (string) $request->get_param( 'locale' ) ) ),
					'permission_callback' => static fn() => current_user_can( 'manage_options' ),
					'args'                => array(
						'locale' => array(
							'type'              => 'string',
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
			)
		);
	}
}
