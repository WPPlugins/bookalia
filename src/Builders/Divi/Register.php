<?php
/**
 * Divi module: register.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the register part.
 */
final class Register extends Module {

	public const ELEMENT = 'register';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_register';
}
