<?php
/**
 * Divi module: customer-portal.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the customer-portal part.
 */
final class CustomerPortal extends Module {

	public const ELEMENT = 'customer-portal';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_customer_portal';
}
