<?php
/**
 * Divi module: cancel.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the cancel part.
 */
final class Cancel extends Module {

	public const ELEMENT = 'cancel';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_cancel';
}
