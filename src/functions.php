<?php
/**
 * Global helper functions.
 *
 * @package Bookalia
 */

defined( 'ABSPATH' ) || exit;

/**
 * A business word that fits the business, like "client" in place of "customer".
 *
 * @param string $key     staff, service, customer, booking or location.
 * @param string $form    singular or plural.
 * @param bool   $capital Start with a capital letter, for titles and buttons.
 * @return string
 */
function bookalia_term( string $key, string $form = 'singular', bool $capital = false ): string {
	return \Bookalia\I18n\Terms::get( $key, $form, $capital );
}

/**
 * A label or message on the website: the owner's own text from Customize, Texts, or the default.
 *
 * @param string $key      Text key, like "errors.time_taken".
 * @param string $fallback Default text, already translated.
 * @return string
 */
function bookalia_text( string $key, string $fallback ): string {
	return \Bookalia\Front\Texts::get( $key, $fallback );
}
