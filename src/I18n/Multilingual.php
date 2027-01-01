<?php
/**
 * Works with multilingual plugins (WPML and Polylang) for the words owners type in:
 * service names, extras, form questions, email text and more.
 *
 * @package Bookalia
 */

namespace Bookalia\I18n;

use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Owner text is registered as strings in the multilingual plugin, so it can be translated
 * there, and shown in the visitor's language. Plugins that translate the whole page
 * (for example TranslatePress) need nothing from here.
 */
final class Multilingual {

	public const GROUP = 'Bookalia';

	/**
	 * Hash of the strings last registered with WPML.
	 */
	private const HASH_OPTION = 'bookalia_i18n_hash';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'rest_request_before_callbacks', array( self::class, 'from_request' ), 10, 3 );
		add_action( 'admin_init', array( self::class, 'register_strings' ) );
	}

	/**
	 * Which plugin is active: wpml, polylang or an empty string.
	 *
	 * @return string
	 */
	public static function plugin(): string {
		if ( defined( 'ICL_SITEPRESS_VERSION' ) || has_filter( 'wpml_translate_single_string' ) ) {
			return 'wpml';
		}
		if ( function_exists( 'pll_current_language' ) && function_exists( 'pll_translate_string' ) ) {
			return 'polylang';
		}
		return '';
	}

	/**
	 * The current language code (for example "fr"), or an empty string.
	 *
	 * @return string
	 */
	public static function lang(): string {
		$plugin = self::plugin();
		if ( 'wpml' === $plugin ) {
			return (string) apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		}
		if ( 'polylang' === $plugin ) {
			return (string) pll_current_language();
		}
		return '';
	}

	/**
	 * Show the API answer in the language the website page asked for (?lang=fr).
	 *
	 * @param mixed            $response Response so far.
	 * @param array            $handler  Route handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function from_request( $response, $handler, $request ) {
		unset( $handler );
		if ( ! $request instanceof \WP_REST_Request || ! str_starts_with( $request->get_route(), '/bookalia/v1/' ) ) {
			return $response;
		}
		$lang = sanitize_key( \Bookalia\Support\HookInput::raw( $request->get_param( 'lang' ) ) );
		if ( '' !== $lang ) {
			self::switch_to( $lang );
		}
		return $response;
	}

	/**
	 * Switch the language and the WordPress words to a language code or locale.
	 *
	 * @param string $lang Language code (fr) or locale (fr_FR).
	 * @return bool Whether the WordPress words were switched (undo with restore_previous_locale()).
	 */
	public static function switch_to( string $lang ): bool {
		$locale = self::switch_plugin( $lang );
		if ( '' === $locale && preg_match( '/^[a-z]{2,3}(_[A-Za-z0-9]+)*$/', $lang ) && in_array( $lang, get_available_languages(), true ) ) {
			$locale = $lang;
		}
		return '' !== $locale && determine_locale() !== $locale && switch_to_locale( $locale );
	}

	/**
	 * Switch only the multilingual plugin's language.
	 *
	 * @param string $lang Language code or locale.
	 * @return string The language's locale, or an empty string.
	 */
	private static function switch_plugin( string $lang ): string {
		$plugin = self::plugin();
		if ( 'wpml' === $plugin ) {
			$code = self::wpml_code( $lang );
			if ( '' !== $code ) {
				do_action( 'wpml_switch_language', $code ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
				return (string) apply_filters( 'wpml_current_language_locale', '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
			}
		} elseif ( 'polylang' === $plugin && function_exists( 'PLL' ) ) {
			$language = PLL()->model->get_language( $lang );
			if ( $language ) {
				PLL()->curlang = $language;
				return (string) $language->locale;
			}
		}
		return '';
	}

	/**
	 * WPML language code for a code or locale.
	 *
	 * @param string $lang Code or locale.
	 * @return string
	 */
	private static function wpml_code( string $lang ): string {
		$languages = apply_filters( 'wpml_active_languages', null, array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		if ( ! is_array( $languages ) || ! $languages ) {
			return $lang;
		}
		foreach ( $languages as $code => $info ) {
			if ( strtolower( (string) $code ) === strtolower( $lang ) || ( is_array( $info ) && strtolower( (string) ( $info['default_locale'] ?? '' ) ) === strtolower( $lang ) ) ) {
				return (string) $code;
			}
		}
		return '';
	}

	/**
	 * Run something in a language (a saved locale), then switch back.
	 *
	 * @template T
	 * @param string        $locale   Locale saved on a booking. Empty runs it as it is.
	 * @param callable(): T $callback What to run.
	 * @return T
	 */
	public static function in_locale( string $locale, callable $callback ) {
		if ( '' === $locale || determine_locale() === $locale ) {
			return $callback();
		}
		$before   = self::lang();
		$switched = self::switch_to( $locale );
		try {
			return $callback();
		} finally {
			if ( '' !== $before ) {
				self::switch_plugin( $before );
			}
			if ( $switched ) {
				restore_previous_locale();
			}
		}
	}

	/**
	 * Translate owner text into the current language.
	 *
	 * @param string $name  Unique name, for example "service 4 name".
	 * @param string $value Text in the main language.
	 * @return string
	 */
	public static function t( string $name, string $value ): string {
		if ( '' === trim( $value ) ) {
			return $value;
		}
		$plugin = self::plugin();
		if ( 'wpml' === $plugin ) {
			return (string) apply_filters( 'wpml_translate_single_string', $value, self::GROUP, $name, self::lang() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own filter.
		}
		if ( 'polylang' === $plugin ) {
			return (string) pll_translate_string( $value, self::lang() );
		}
		/**
		 * Translate owner text with another tool.
		 *
		 * @param string $value Text.
		 * @param string $name  Unique name.
		 */
		return (string) apply_filters( 'bookalia_translate', $value, $name );
	}

	/**
	 * Every piece of owner text people see: name => array( text, multiline ).
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function strings(): array {
		global $wpdb;
		$out = array();
		$add = static function ( string $name, $value, bool $multi = false ) use ( &$out ): void {
			if ( is_string( $value ) && '' !== trim( $value ) ) {
				$out[ $name ] = array( $value, $multi );
			}
		};

		$general = Plugin::instance()->settings()->all( 'general' );
		$add( 'business name', (string) ( $general['business_name'] ?? '' ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read once when the admin loads, only with a multilingual plugin.
		$tables = array(
			'services'       => array( 'name', 'description' ),
			'categories'     => array( 'name', 'description' ),
			'service_extras' => array( 'name', 'description' ),
			'locations'      => array( 'name' ),
			'staff'          => array( 'role_title' ),
		);
		foreach ( $tables as $table => $cols ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', Schema::table( $table ) ), ARRAY_A );
			foreach ( $rows as $row ) {
				foreach ( $cols as $col ) {
					$add( self::key( $table, (int) $row['id'], $col ), (string) ( $row[ $col ] ?? '' ), 'description' === $col );
				}
			}
		}
		$fields = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, label, help, options FROM %i', Schema::table( 'form_fields' ) ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		foreach ( $fields as $f ) {
			$add( self::key( 'form_fields', (int) $f['id'], 'label' ), (string) $f['label'] );
			$add( self::key( 'form_fields', (int) $f['id'], 'help' ), (string) $f['help'] );
			$options = json_decode( (string) $f['options'], true );
			foreach ( is_array( $options ) ? $options : array() as $option ) {
				if ( is_string( $option ) ) {
					$add( self::option_key( (int) $f['id'], $option ), $option );
				}
			}
		}

		$rules = \Bookalia\Bookings\BookingRules::all();
		$add( 'policy text', (string) ( $rules['policy_text'] ?? '' ), true );
		$add( 'privacy consent text', (string) ( \Bookalia\Customers\PrivacySettings::all()['consent_text'] ?? '' ) );
		$add( 'pay at the shop note', (string) ( \Bookalia\Payments\PaymentSettings::all()['shop_note'] ?? '' ), true );

		foreach ( array_keys( \Bookalia\Notifications\Templates::events() ) as $event ) {
			foreach ( \Bookalia\Notifications\Templates::WHO as $who ) {
				$template = \Bookalia\Notifications\Templates::get( $event, $who );
				$add( "email {$event} {$who} subject", (string) $template['subject'] );
				$add( "email {$event} {$who} body", (string) $template['body'], true );
			}
		}

		/**
		 * Owner text to translate. Add-ons can add their own.
		 *
		 * @param array<string, array{0: string, 1: bool}> $out name => array( text, multiline ).
		 */
		return (array) apply_filters( 'bookalia_translatable_strings', $out );
	}

	/**
	 * String name for a column of a row.
	 *
	 * @param string $table Table without prefix.
	 * @param int    $id    Row id.
	 * @param string $col   Column.
	 * @return string
	 */
	public static function key( string $table, int $id, string $col ): string {
		return str_replace( '_', ' ', $table ) . " {$id} {$col}";
	}

	/**
	 * String name for one choice of a form question.
	 *
	 * @param int    $id     Question id.
	 * @param string $option Choice text.
	 * @return string
	 */
	public static function option_key( int $id, string $option ): string {
		return "form fields {$id} option " . substr( md5( $option ), 0, 8 );
	}

	/**
	 * Translate a column of a row.
	 *
	 * @param string $table Table without prefix.
	 * @param int    $id    Row id.
	 * @param string $col   Column.
	 * @param string $value Text.
	 * @return string
	 */
	public static function row( string $table, int $id, string $col, string $value ): string {
		return self::t( self::key( $table, $id, $col ), $value );
	}

	/**
	 * Register the strings so the multilingual plugin lists them for translating.
	 * Polylang needs them on every admin load. WPML keeps them, so only send changes.
	 *
	 * @return void
	 */
	public static function register_strings(): void {
		$plugin = self::plugin();
		if ( '' === $plugin || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$strings = self::strings();
		if ( 'polylang' === $plugin ) {
			if ( function_exists( 'pll_register_string' ) ) {
				foreach ( $strings as $name => $s ) {
					pll_register_string( $name, $s[0], self::GROUP, $s[1] );
				}
			}
			return;
		}
		$hash = md5( (string) wp_json_encode( $strings ) );
		if ( get_option( self::HASH_OPTION ) === $hash ) {
			return;
		}
		foreach ( $strings as $name => $s ) {
			do_action( 'wpml_register_single_string', self::GROUP, $name, $s[0] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML's own action.
		}
		update_option( self::HASH_OPTION, $hash, false );
	}
}
