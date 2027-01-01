<?php
/**
 * What an online payment gateway does.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * A way to pay online that sends the customer to a payment page and comes back.
 * Stripe and PayPal are built in. Other plugins add more with the
 * `bookalia_payment_gateways` filter, without changing the checkout code.
 */
interface Gateway {

	/**
	 * Name on the booking form button, like "Card".
	 *
	 * @return string
	 */
	public function label(): string;

	/**
	 * One short line under the name on the booking form.
	 *
	 * @return string
	 */
	public function help(): string;

	/**
	 * Whether the owner turned it on and it is set up, so customers can pick it.
	 *
	 * @return bool
	 */
	public function ready(): bool;

	/**
	 * Start a payment and say where to send the customer.
	 *
	 * @param array  $b       Booking (id, code, email, currency, service, date, time). Id is 0 for sales that are not bookings.
	 * @param int    $cents   Amount in the currency's smallest unit.
	 * @param string $success Return address after paying.
	 * @param string $cancel  Return address after giving up.
	 * @return array{ref: string, url: string}|WP_Error
	 */
	public function start( array $b, int $cents, string $success, string $cancel );

	/**
	 * Ask the gateway itself whether a payment went through.
	 *
	 * @param string $ref The reference start() gave.
	 * @return array{paid: bool, open: bool, amount: int, currency: string, booking: int}|WP_Error
	 */
	public function check( string $ref );
}
