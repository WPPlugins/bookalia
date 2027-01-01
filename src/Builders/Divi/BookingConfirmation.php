<?php
/**
 * Divi module: booking-confirmation.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the booking-confirmation part.
 */
final class BookingConfirmation extends Module {

	public const ELEMENT = 'booking-confirmation';

	/**
	 * Module slug. Divi also uses it as a shortcode name, so it is never one of ours.
	 *
	 * @var string
	 */
	public $slug = 'bookalia_divi_booking_confirmation';
}
