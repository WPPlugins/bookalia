<?php
/**
 * Business words that fit the business, like "client" in place of "customer".
 *
 * @package Bookalia
 */

namespace Bookalia\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * The defaults live in config/terms.php and the business type's words in its preset file.
 * Both are translatable text, looked up in the current language every time, so they follow
 * the language. Only words the owner typed are saved as text (one option) and go through the
 * multilingual plugin, so each language can have its own. Every screen asks for words through
 * bookalia_term() in PHP and term() in JS.
 */
final class Terms {

	public const OPTION = 'bookalia_terms';

	public const FORMS = array( 'singular', 'plural' );

	public const MAX_LENGTH = 40;

	/**
	 * Keys that use the business type's words (key => true). The words themselves are not
	 * saved, so they follow the language.
	 */
	public const PRESET_OPTION = 'bookalia_preset_words';

	/**
	 * Set once old saved words that were really defaults or preset words are cleared.
	 */
	public const MIGRATED_OPTION = 'bookalia_terms_v2';

	/**
	 * Defaults per locale, so a switched language gets its own words.
	 *
	 * @var array<string, array>
	 */
	private static array $defaults = array();

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'bookalia_translatable_strings', array( self::class, 'translatable' ) );
		// After the words are loaded, so English and translated words can be compared.
		add_action( 'init', array( self::class, 'migrate' ), 30 );
	}

	/**
	 * The default words in the current language: key => singular, plural, label.
	 *
	 * @return array<string, array{singular: string, plural: string, label: string}>
	 */
	public static function defaults(): array {
		$locale = function_exists( 'determine_locale' ) ? \Bookalia\I18n\Languages::current() : 'en_US';
		if ( ! isset( self::$defaults[ $locale ] ) ) {
			$words = include dirname( __DIR__, 2 ) . '/config/terms.php';
			/**
			 * Filter the business words. Add-ons can add their own, like "item" for rentals.
			 *
			 * @param array $words key => array( singular, plural, label ).
			 */
			self::$defaults[ $locale ] = (array) apply_filters( 'bookalia_term_defaults', is_array( $words ) ? $words : array() );
		}
		return self::$defaults[ $locale ];
	}

	/**
	 * The owner's own words, as saved: key => singular, plural. Empty means the default.
	 *
	 * @return array<string, array{singular: string, plural: string}>
	 */
	public static function custom(): array {
		$saved = get_option( self::OPTION, array() );
		$out   = array();
		foreach ( array_keys( self::defaults() ) as $key ) {
			$row = is_array( $saved ) && isset( $saved[ $key ] ) && is_array( $saved[ $key ] ) ? $saved[ $key ] : array();
			foreach ( self::FORMS as $form ) {
				$out[ $key ][ $form ] = self::clean( $row[ $form ] ?? '' );
			}
		}
		return $out;
	}

	/**
	 * Every word in use now: key => singular, plural.
	 *
	 * @return array<string, array{singular: string, plural: string}>
	 */
	public static function all(): array {
		$custom = self::custom();
		$base   = self::base();
		$out    = array();
		foreach ( $base as $key => $row ) {
			foreach ( self::FORMS as $form ) {
				$own = $custom[ $key ][ $form ] ?? '';
				if ( '' === $own ) {
					$out[ $key ][ $form ] = $row[ $form ];
					continue;
				}
				// A word one of the business types uses (like "client" or "stylist"), typed in
				// English, shows in the current language like the business type's own words.
				$known                = self::known_word( (string) $key, $form, $own );
				$out[ $key ][ $form ] = null !== $known ? $known : Multilingual::t( "word {$key} {$form}", $own );
			}
		}
		return $out;
	}

	/**
	 * The current language's word for an English word a business type uses for this key and
	 * form, or null when it is not one of them (then it is truly the owner's own word).
	 *
	 * @param string $key  Key.
	 * @param string $form singular or plural.
	 * @param string $word The owner's word.
	 * @return string|null
	 */
	public static function known_word( string $key, string $form, string $word ): ?string {
		static $maps = array();
		$locale      = Languages::current();
		if ( 0 === strpos( $locale, 'en' ) || ! class_exists( \Bookalia\Setup\Presets::class ) ) {
			return null;
		}
		if ( ! isset( $maps[ $locale ] ) ) {
			$here  = self::preset_word_table();
			$plain = static function ( $translation, $text = '', $a = '', $b = '' ) {
				$domain = '' !== $b ? $b : $a;
				return str_starts_with( (string) $domain, 'bookalia' ) ? $text : $translation;
			};
			add_filter( 'gettext', $plain, PHP_INT_MAX, 3 );
			add_filter( 'gettext_with_context', $plain, PHP_INT_MAX, 4 );
			\Bookalia\Setup\Presets::reset();
			$english = self::preset_word_table();
			remove_filter( 'gettext', $plain, PHP_INT_MAX );
			remove_filter( 'gettext_with_context', $plain, PHP_INT_MAX );
			\Bookalia\Setup\Presets::reset();
			$map = array();
			foreach ( $english as $id => $words ) {
				foreach ( $words as $k => $row ) {
					foreach ( self::FORMS as $f ) {
						$en = mb_strtolower( trim( (string) ( $row[ $f ] ?? '' ) ) );
						$tr = (string) ( $here[ $id ][ $k ][ $f ] ?? '' );
						if ( '' !== $en && '' !== $tr && ! isset( $map[ $k . '|' . $f . '|' . $en ] ) ) {
							$map[ $k . '|' . $f . '|' . $en ] = $tr;
						}
					}
				}
			}
			$maps[ $locale ] = $map;
		}
		return $maps[ $locale ][ $key . '|' . $form . '|' . mb_strtolower( trim( $word ) ) ] ?? null;
	}

	/**
	 * Every business type's words: preset id => key => singular, plural.
	 *
	 * @return array<string, array>
	 */
	private static function preset_word_table(): array {
		$out = array();
		foreach ( \Bookalia\Setup\Presets::all() as $id => $preset ) {
			if ( is_array( $preset['settings']['words'] ?? null ) ) {
				$out[ $id ] = $preset['settings']['words'];
			}
		}
		return $out;
	}

	/**
	 * The words without the owner's own: the business type's words where it set them, else
	 * the defaults. Both in the current language.
	 *
	 * @return array<string, array{singular: string, plural: string}>
	 */
	public static function base(): array {
		$preset = self::preset_words();
		$keys   = self::preset_keys();
		$out    = array();
		foreach ( self::defaults() as $key => $word ) {
			foreach ( self::FORMS as $form ) {
				$from                 = isset( $keys[ $key ] ) ? (string) ( $preset[ $key ][ $form ] ?? '' ) : '';
				$out[ $key ][ $form ] = '' !== $from ? $from : (string) ( $word[ $form ] ?? $key );
			}
		}
		return $out;
	}

	/**
	 * Keys that use the business type's words.
	 *
	 * @return array<string, bool>
	 */
	public static function preset_keys(): array {
		$saved = get_option( self::PRESET_OPTION, array() );
		$out   = array();
		foreach ( is_array( $saved ) ? $saved : array() as $key => $value ) {
			// Older sites saved the words themselves here: any row means the key uses them.
			if ( $value ) {
				$out[ (string) $key ] = true;
			}
		}
		return $out;
	}

	/**
	 * Mark which keys use the business type's words.
	 *
	 * @param string[] $keys Keys.
	 * @return void
	 */
	public static function use_preset( array $keys ): void {
		update_option( self::PRESET_OPTION, array_fill_keys( array_map( 'strval', $keys ), true ), false );
	}

	/**
	 * The business type's words in the current language: key => singular, plural.
	 *
	 * @return array<string, array{singular: string, plural: string}>
	 */
	private static function preset_words(): array {
		if ( ! class_exists( \Bookalia\Setup\Presets::class ) ) {
			return array();
		}
		$id     = (string) get_option( \Bookalia\Setup\Presets::TYPE_OPTION, '' );
		$preset = '' !== $id ? \Bookalia\Setup\Presets::find( $id ) : null;
		return is_array( $preset['settings']['words'] ?? null ) ? $preset['settings']['words'] : array();
	}

	/**
	 * Whether a word is one Bookalia gives for this key and form (default or the business
	 * type's), in the current language or in English. Such a word is not the owner's own.
	 *
	 * @param string $key  Key.
	 * @param string $form singular or plural.
	 * @param string $word Word.
	 * @return bool
	 */
	public static function is_given( string $key, string $form, string $word ): bool {
		$word = mb_strtolower( trim( $word ) );
		if ( '' === $word ) {
			return false;
		}
		foreach ( array( self::base(), self::english_base() ) as $base ) {
			if ( isset( $base[ $key ][ $form ] ) && mb_strtolower( $base[ $key ][ $form ] ) === $word ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The same words as base(), in English (the words in the code).
	 *
	 * @return array<string, array{singular: string, plural: string}>
	 */
	public static function english_base(): array {
		static $cache = array();
		$id           = class_exists( \Bookalia\Setup\Presets::class ) ? (string) get_option( \Bookalia\Setup\Presets::TYPE_OPTION, '' ) : '';
		$id          .= '|' . implode( ',', array_keys( self::preset_keys() ) );
		if ( isset( $cache[ $id ] ) ) {
			return $cache[ $id ];
		}
		$plain = static function ( $translation, $text = '', $a = '', $b = '' ) {
			// gettext and gettext_with_context: text is the 2nd argument, domain the last.
			$domain = '' !== $b ? $b : $a;
			return str_starts_with( (string) $domain, 'bookalia' ) ? $text : $translation;
		};
		add_filter( 'gettext', $plain, PHP_INT_MAX, 3 );
		add_filter( 'gettext_with_context', $plain, PHP_INT_MAX, 4 );
		self::$defaults = array();
		if ( class_exists( \Bookalia\Setup\Presets::class ) ) {
			\Bookalia\Setup\Presets::reset();
		}
		$cache[ $id ] = self::base();
		remove_filter( 'gettext', $plain, PHP_INT_MAX );
		remove_filter( 'gettext_with_context', $plain, PHP_INT_MAX );
		self::$defaults = array();
		if ( class_exists( \Bookalia\Setup\Presets::class ) ) {
			\Bookalia\Setup\Presets::reset();
		}
		return $cache[ $id ];
	}

	/**
	 * Once: saved words that are really a default or the business type's word (saved as
	 * English text by older versions) are cleared, so they follow the language again.
	 *
	 * @return void
	 */
	public static function migrate(): void {
		if ( get_option( self::MIGRATED_OPTION ) ) {
			return;
		}
		$saved = get_option( self::OPTION, array() );
		$old   = get_option( self::PRESET_OPTION, array() );
		$old   = is_array( $old ) ? $old : array();
		$keys  = array();
		if ( is_array( $saved ) ) {
			foreach ( $saved as $key => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$from_preset = isset( $old[ $key ] ) && is_array( $old[ $key ] );
				foreach ( self::FORMS as $form ) {
					$word = (string) ( $row[ $form ] ?? '' );
					if ( '' === $word ) {
						continue;
					}
					$was_preset = $from_preset && mb_strtolower( (string) ( $old[ $key ][ $form ] ?? '' ) ) === mb_strtolower( $word );
					if ( $was_preset || self::is_given( (string) $key, $form, $word ) ) {
						$saved[ $key ][ $form ] = '';
						if ( $was_preset ) {
							$keys[ (string) $key ] = true;
						}
					}
				}
			}
			update_option( self::OPTION, $saved, true );
		}
		foreach ( $old as $key => $value ) {
			if ( $value && ! is_array( $value ) ) {
				$keys[ (string) $key ] = true;
			}
		}
		self::use_preset( array_keys( $keys ) );
		update_option( self::MIGRATED_OPTION, 1, true );
	}

	/**
	 * One word.
	 *
	 * @param string $key     staff, service, customer, booking or location.
	 * @param string $form    singular or plural.
	 * @param bool   $capital Start with a capital letter, for titles and buttons.
	 * @return string
	 */
	public static function get( string $key, string $form = 'singular', bool $capital = false ): string {
		$all  = self::all();
		$form = in_array( $form, self::FORMS, true ) ? $form : 'singular';
		$word = $all[ $key ][ $form ] ?? $key;
		return $capital ? self::capital( $word ) : $word;
	}

	/**
	 * Whether an English word takes "an" (an appointment, an hour) rather than "a" (a booking,
	 * a unit). Used to pick between two translatable strings, like "Make a %s" and "Make an %s",
	 * so other languages simply translate both.
	 *
	 * @param string $word Word.
	 * @return bool
	 */
	public static function takes_an( string $word ): bool {
		$w = strtolower( trim( $word ) );
		if ( '' === $w ) {
			return false;
		}
		if ( preg_match( '/^(hour|honest|honou?r|heir)/', $w ) ) {
			return true;
		}
		if ( preg_match( '/^(uni|use|usu|uti|ure|eu|ewe|one|once)/', $w ) ) {
			return false;
		}
		return (bool) preg_match( '/^[aeiou]/', $w );
	}

	/**
	 * Save the owner's words. Keys left out keep their words, and an empty word means the default.
	 *
	 * @param array $words key => array( singular, plural ).
	 * @return array<string, array{singular: string, plural: string}> The saved words.
	 */
	public static function save( array $words ): array {
		$saved = self::custom();
		foreach ( $words as $key => $row ) {
			if ( ! isset( $saved[ $key ] ) || ! is_array( $row ) ) {
				continue;
			}
			foreach ( self::FORMS as $form ) {
				if ( array_key_exists( $form, $row ) ) {
					$word = self::clean( $row[ $form ] );
					// A word Bookalia gives (default or business type) is not saved, so it keeps
					// following the language.
					$saved[ $key ][ $form ] = self::is_given( (string) $key, $form, $word ) ? '' : $word;
				}
			}
		}
		update_option( self::OPTION, $saved, true );
		return $saved;
	}

	/**
	 * Words for the admin and website apps: key => singular, plural.
	 *
	 * @return array<string, array{singular: string, plural: string}>
	 */
	public static function for_js(): array {
		return self::all();
	}

	/**
	 * The owner's words go to the multilingual plugin with the other owner text.
	 *
	 * @param array $strings name => array( text, multiline ).
	 * @return array
	 */
	public static function translatable( $strings ): array {
		$strings = is_array( $strings ) ? $strings : array();
		foreach ( self::custom() as $key => $row ) {
			foreach ( self::FORMS as $form ) {
				if ( '' !== $row[ $form ] ) {
					$strings[ "word {$key} {$form}" ] = array( $row[ $form ], false );
				}
			}
		}
		return $strings;
	}

	/**
	 * First letter as a capital, for any alphabet.
	 *
	 * @param string $word Word.
	 * @return string
	 */
	public static function capital( string $word ): string {
		return '' === $word ? $word : mb_strtoupper( mb_substr( $word, 0, 1 ) ) . mb_substr( $word, 1 );
	}

	/**
	 * One clean word: plain text, one line, not too long.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function clean( $value ): string {
		$text = is_scalar( $value ) ? trim( sanitize_text_field( (string) $value ) ) : '';
		return mb_substr( $text, 0, self::MAX_LENGTH );
	}
}
