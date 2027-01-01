<?php
/**
 * Divi module: login.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the login part.
 */
final class Login extends Module {

	public const ELEMENT = 'login';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_login';
}
