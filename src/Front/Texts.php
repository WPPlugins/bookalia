<?php
/**
 * The owner's own words for the website parts (Customize, Texts).
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

use Bookalia\I18n\Multilingual;

defined( 'ABSPATH' ) || exit;

/**
 * Every label and message on the website has a key and a translatable default. The owner can
 * type their own text for any key. Overrides are kept in one option and replace the default on
 * this site. With WPML or Polylang the overrides are listed for translating like other owner text.
 * Each booking step also has an optional side text: a title, a description and a help line.
 */
final class Texts {

	public const OPTION = 'bookalia_texts';

	/**
	 * Longest text the owner can save.
	 */
	public const MAX = 500;

	/**
	 * Registry cache per locale.
	 *
	 * @var array<string, array>
	 */
	private static array $cache = array();

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'bookalia_translatable_strings', array( self::class, 'translatable' ) );
	}

	/**
	 * Names of the places, in the order the Texts screen shows them.
	 *
	 * @return array<string, string>
	 */
	public static function groups(): array {
		$groups = array(
			'form'    => sprintf( /* translators: %s: business word, like booking or appointment. */ __( '%s form', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
			'steps'   => __( 'Side text for each step', 'bookalia' ),
			'summary' => __( 'Summary and payment', 'bookalia' ),
			'done'    => __( 'Done screen', 'bookalia' ),
			'portal'  => sprintf( /* translators: %s: business word, like customer or client. */ __( '%s account', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) ),
			'login'   => __( 'Log in, register and reset', 'bookalia' ),
			'manage'  => __( 'Reschedule and Cancel pages', 'bookalia' ),
			'errors'  => __( 'Error messages', 'bookalia' ),
		);

		/**
		 * Filter the places on the Texts screen. Add-ons can add the package page, the gift
		 * card shop and the membership page.
		 *
		 * @param array<string, string> $groups Group key => name.
		 */
		return (array) apply_filters( 'bookalia_text_groups', $groups );
	}

	/**
	 * Every text: group => key => default.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function registry(): array {
		$locale = \Bookalia\I18n\Languages::current();
		if ( isset( self::$cache[ $locale ] ) ) {
			return self::$cache[ $locale ];
		}
		$list          = (array) require BOOKALIA_PATH . 'config/texts.php';
		$list['steps'] = self::step_keys();

		/**
		 * Filter the texts the owner can change. Add-ons can add their own groups and keys.
		 * Keys look like "group.name", and the default is the translated text.
		 *
		 * @param array<string, array<string, string>> $list Group => key => default.
		 */
		$list = (array) apply_filters( 'bookalia_text_keys', $list );

		$clean = array();
		foreach ( $list as $group => $items ) {
			foreach ( (array) $items as $key => $text ) {
				if ( is_string( $key ) && preg_match( '/^[a-z0-9_.-]{1,80}$/', $key ) ) {
					$clean[ (string) $group ][ $key ] = (string) $text;
				}
			}
		}
		self::$cache[ $locale ] = $clean;
		return $clean;
	}

	/**
	 * Forget the cached list (after add-ons add keys late, and in tests).
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$cache = array();
	}

	/**
	 * The side text keys for each booking step. They are empty by default.
	 *
	 * @return array<string, string>
	 */
	public static function step_keys(): array {
		$steps = array_keys( FormSettings::step_list() );
		$steps = array_merge( $steps, array( 'pay' ) );
		$out   = array();
		foreach ( array_unique( array_map( 'sanitize_key', $steps ) ) as $step ) {
			foreach ( array( 'title', 'desc', 'help' ) as $part ) {
				$out[ "steps.{$step}.{$part}" ] = '';
			}
		}
		return $out;
	}

	/**
	 * Every key with its default.
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		$out = array();
		foreach ( self::registry() as $items ) {
			$out += $items;
		}
		return $out;
	}

	/**
	 * The saved overrides, as the owner typed them.
	 *
	 * @return array<string, string>
	 */
	public static function overrides(): array {
		$saved = get_option( self::OPTION, array() );
		$out   = array();
		foreach ( is_array( $saved ) ? $saved : array() as $key => $value ) {
			if ( is_string( $key ) && is_string( $value ) && '' !== trim( $value ) ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The text for a key: the owner's text in the visitor's language, or the default.
	 *
	 * @param string $key     Text key.
	 * @param string $fallback Default text (already translated).
	 * @return string
	 */
	public static function get( string $key, string $fallback ): string {
		$overrides = self::overrides();
		return isset( $overrides[ $key ] ) ? Multilingual::t( 'text ' . $key, $overrides[ $key ] ) : $fallback;
	}

	/**
	 * Clean one text: plain words on one line, not too long.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean( $value ): string {
		$value = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		return mb_substr( $value, 0, self::MAX );
	}

	/**
	 * Save some texts. An empty text goes back to the default. Unknown keys are left out.
	 *
	 * @param array $values Key => text.
	 * @return array<string, string> Every override after the save.
	 */
	public static function save( array $values ): array {
		$known = self::defaults();
		$saved = self::overrides();
		foreach ( $values as $key => $value ) {
			$key = (string) $key;
			if ( ! array_key_exists( $key, $known ) ) {
				continue;
			}
			$value = self::clean( $value );
			if ( '' === trim( $value ) || $value === $known[ $key ] ) {
				unset( $saved[ $key ] );
			} else {
				$saved[ $key ] = $value;
			}
		}
		update_option( self::OPTION, $saved, false );
		return $saved;
	}

	/**
	 * The overrides for the website script, in the visitor's language.
	 *
	 * @return array<string, string>
	 */
	public static function for_js(): array {
		$out = array();
		foreach ( self::overrides() as $key => $value ) {
			$out[ $key ] = Multilingual::t( 'text ' . $key, $value );
		}
		return $out;
	}

	/**
	 * List the overrides for WPML and Polylang, like other owner text.
	 *
	 * @param array $out name => array( text, multiline ).
	 * @return array
	 */
	public static function translatable( $out ): array {
		$out = is_array( $out ) ? $out : array();
		foreach ( self::overrides() as $key => $value ) {
			$out[ 'text ' . $key ] = array( $value, false );
		}
		return $out;
	}
}
