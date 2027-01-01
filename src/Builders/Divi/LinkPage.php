<?php
/**
 * Divi module: booking link page.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the booking link page part.
 */
final class LinkPage extends Module {

	public const ELEMENT = 'link-page';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_link_page';
}
