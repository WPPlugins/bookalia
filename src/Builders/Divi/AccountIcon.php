<?php
/**
 * Divi module: account-icon.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the account-icon part.
 */
final class AccountIcon extends Module {

	public const ELEMENT = 'account-icon';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_account_icon';
}
