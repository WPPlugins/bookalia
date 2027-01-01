<?php
/**
 * Divi module: reschedule.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the reschedule part.
 */
final class Reschedule extends Module {

	public const ELEMENT = 'reschedule';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_reschedule';
}
