<?php
/**
 * The language Bookalia's words are in.
 *
 * @package Bookalia
 */

namespace Bookalia\I18n;

defined( 'ABSPATH' ) || exit;

/**
 * Free follows the WordPress site language. The bookalia_locale filter lets another part
 * (like a language setting) choose a different language for Bookalia's words,
 * and the page direction and lang attributes follow it.
 */
final class Languages {

	/**
	 * The language Bookalia's words are in right now.
	 *
	 * @return string
	 */
	public static function current(): string {
		$locale = function_exists( 'determine_locale' ) ? determine_locale() : 'en_US';
		/**
		 * Filter the language Bookalia's words are in.
		 *
		 * @param string $locale Locale WordPress uses.
		 */
		return (string) apply_filters( 'bookalia_locale', $locale );
	}

	/**
	 * Whether Bookalia's words are written right to left now.
	 *
	 * @return bool
	 */
	public static function is_rtl(): bool {
		$locale = self::current();
		if ( function_exists( 'determine_locale' ) && determine_locale() === $locale ) {
			return is_rtl();
		}
		return in_array( $locale, self::rtl(), true ) || in_array( (string) strtok( $locale, '_' ), self::rtl(), true );
	}

	/**
	 * The current language as an HTML lang value, like ja or ko-KR.
	 *
	 * @return string
	 */
	public static function html_lang(): string {
		return str_replace( '_', '-', self::current() );
	}

	/**
	 * Languages written right to left.
	 *
	 * @return string[]
	 */
	public static function rtl(): array {
		return array( 'ar', 'fa_IR', 'he_IL', 'ur' );
	}
}
