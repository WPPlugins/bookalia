<?php
/**
 * Divi module: book-button.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the book-button part.
 */
final class BookButton extends Module {

	public const ELEMENT = 'book-button';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_book_button';
}
