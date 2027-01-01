<?php
/**
 * Divi module: reset-password.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the reset-password part.
 */
final class ResetPassword extends Module {

	public const ELEMENT = 'reset-password';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_reset_password';
}
