<?php
/**
 * Divi module: opening hours and address.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the opening hours and address part.
 */
final class BusinessInfo extends Module {

	public const ELEMENT = 'business-info';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_business_info';
}
