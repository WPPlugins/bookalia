<?php
/**
 * Divi module: booking-form.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the booking-form part.
 */
final class BookingForm extends Module {

	public const ELEMENT = 'booking-form';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_booking_form';
}
