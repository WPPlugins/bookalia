<?php
/**
 * Divi module: services-grid.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the services-grid part.
 */
final class ServicesGrid extends Module {

	public const ELEMENT = 'services-grid';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_services_grid';
}
