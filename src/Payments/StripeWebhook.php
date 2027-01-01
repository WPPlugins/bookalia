<?php
/**
 * Stripe webhook: Stripe tells the site when a card payment went through or was refunded.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Services\Money;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Optional. Only works after the owner adds the signing secret of a webhook they made in
 * their own Stripe dashboard. Every event is checked against that secret, so nobody else
 * can mark a booking paid. It works next to the check on return and the background check:
 * whichever comes first records the payment, and the others see it is done.
 */
final class StripeWebhook {

	/**
	 * Events Bookalia uses. The owner picks these in the Stripe dashboard.
	 */
	public const EVENTS = array( 'payment_intent.succeeded', 'checkout.session.completed', 'checkout.session.async_payment_succeeded', 'charge.refunded' );

	/**
	 * How old a signed event may be, in seconds (Stripe's own advice).
	 */
	public const TOLERANCE = 300;

	/**
	 * Where Stripe sends events.
	 *
	 * @return string
	 */
	public static function url(): string {
		return rest_url( 'bookalia/v1/payments/stripe/webhook' );
	}

	/**
	 * Check the Stripe-Signature header against the signing secret.
	 *
	 * @param string   $payload Raw request body.
	 * @param string   $header  Stripe-Signature header.
	 * @param string   $secret  Signing secret (whsec_...).
	 * @param int|null $now     Time to check against, for tests.
	 * @return bool
	 */
	public static function verify( string $payload, string $header, string $secret, ?int $now = null ): bool {
		if ( '' === $secret || '' === $header || '' === $payload ) {
			return false;
		}
		$time  = 0;
		$signs = array();
		foreach ( explode( ',', $header ) as $part ) {
			$pair = explode( '=', trim( $part ), 2 );
			if ( 2 !== count( $pair ) ) {
				continue;
			}
			if ( 't' === $pair[0] ) {
				$time = (int) $pair[1];
			} elseif ( 'v1' === $pair[0] ) {
				$signs[] = $pair[1];
			}
		}
		$now = null === $now ? time() : $now;
		if ( ! $time || ! $signs || abs( $now - $time ) > self::TOLERANCE ) {
			return false;
		}
		$want = hash_hmac( 'sha256', $time . '.' . $payload, $secret );
		foreach ( $signs as $sign ) {
			if ( hash_equals( $want, (string) $sign ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Handle one checked event.
	 *
	 * @param array $event Decoded Stripe event.
	 * @return string What happened: paid, refunded, done (already recorded), ignored.
	 */
	public static function handle( array $event ): string {
		$type   = (string) ( $event['type'] ?? '' );
		$object = (array) ( $event['data']['object'] ?? array() );
		$done   = 'ignored';
		if ( in_array( $type, array( 'checkout.session.completed', 'checkout.session.async_payment_succeeded' ), true ) ) {
			$done = self::session_paid( $object );
		} elseif ( 'payment_intent.succeeded' === $type ) {
			$done = self::intent_paid( $object );
		} elseif ( 'charge.refunded' === $type ) {
			$done = self::refunded( $object );
		}
		/**
		 * A checked Stripe event. Add-ons handle their own events here (for example saving cards
		 * and records fees charged to a saved card).
		 *
		 * @param string $done  What happened so far: paid, refunded, done or ignored.
		 * @param array  $event The decoded, checked event.
		 */
		return (string) apply_filters( 'bookalia_stripe_webhook_event', $done, $event );
	}

	/**
	 * A Checkout Session was paid.
	 *
	 * @param array $session Checkout Session object.
	 * @return string
	 */
	private static function session_paid( array $session ): string {
		$ref = (string) ( $session['id'] ?? '' );
		if ( 'paid' !== ( $session['payment_status'] ?? '' ) || '' === $ref ) {
			return 'ignored'; // Bank payments that are still on the way send async_payment_succeeded later.
		}
		$payment = self::payment_by_ref( $ref );
		if ( ! $payment ) {
			return 'ignored'; // Not one of Bookalia's sessions.
		}
		$id    = (int) $payment['booking_id'];
		$check = array(
			'paid'     => true,
			'amount'   => Money::from_stripe( (int) ( $session['amount_total'] ?? 0 ), (string) ( $session['currency'] ?? '' ) ),
			'currency' => strtoupper( (string) ( $session['currency'] ?? '' ) ),
			'booking'  => (int) ( $session['metadata']['booking_id'] ?? 0 ),
		);
		return Checkout::record_paid( $id, $payment, $check ) ? 'paid' : 'done';
	}

	/**
	 * A PaymentIntent from the card form on the site was paid. This is the source of truth:
	 * it records the payment even when the customer closed the page before it came back.
	 *
	 * @param array $intent PaymentIntent object.
	 * @return string
	 */
	private static function intent_paid( array $intent ): string {
		$ref = (string) ( $intent['id'] ?? '' );
		if ( 'succeeded' !== ( $intent['status'] ?? '' ) || '' === $ref ) {
			return 'ignored';
		}
		$payment = self::payment_by_ref( $ref );
		if ( ! $payment ) {
			return 'ignored'; // Made by Stripe Checkout (its session is the reference), or not Bookalia's.
		}
		$check = array(
			'paid'     => true,
			'amount'   => Money::from_stripe( (int) ( $intent['amount_received'] ?? 0 ), (string) ( $intent['currency'] ?? '' ) ),
			'currency' => strtoupper( (string) ( $intent['currency'] ?? '' ) ),
			'booking'  => (int) ( $intent['metadata']['booking_id'] ?? 0 ),
		);
		return Checkout::record_paid( (int) $payment['booking_id'], $payment, $check ) ? 'paid' : 'done';
	}

	/**
	 * A charge was refunded, in full or in part (refunds made in the Stripe dashboard too).
	 *
	 * @param array $charge Charge object.
	 * @return string
	 */
	private static function refunded( array $charge ): string {
		$intent = (string) ( $charge['payment_intent'] ?? '' );
		if ( '' === $intent ) {
			return 'ignored';
		}
		$payment = self::payment_by_ref( $intent ); // Card form payments use the PaymentIntent itself.
		if ( ! $payment ) {
			$ref = StripeApi::session_for_intent( $intent );
			if ( is_wp_error( $ref ) || '' === $ref ) {
				return 'ignored';
			}
			$payment = self::payment_by_ref( $ref );
		}
		if ( ! $payment || ! in_array( (string) $payment['status'], array( 'paid', 'partly_refunded', 'refunded' ), true ) ) {
			return 'ignored';
		}
		// One at a time, so two copies of the same event cannot both take money off.
		global $wpdb;
		$lock = 'bookalia_refund_' . (int) $payment['id'];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A short database lock.
		if ( 1 !== (int) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 10)', $lock ) ) ) {
			return 'busy'; // The answer tells Stripe to send it again.
		}
		try {
			$now = self::payment_by_ref( (string) $payment['gateway_ref'] );
			return $now && 'refunded' !== (string) $now['status'] ? self::take_off( $now, $charge ) : 'done';
		} finally {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $lock ) );
		}
		// phpcs:enable
	}

	/**
	 * Take the new part of a refund off the payment and its booking.
	 *
	 * @param array $payment Payment row.
	 * @param array $charge  Stripe charge.
	 * @return string
	 */
	private static function take_off( array $payment, array $charge ): string {
		$back  = Money::from_stripe( (int) ( $charge['amount_refunded'] ?? 0 ), (string) ( $charge['currency'] ?? $payment['currency'] ?? '' ) );
		$total = min( (int) $payment['amount_cents'], max( 0, $back ) );
		$known = self::known_refund( $payment );
		$more  = $total - $known;
		if ( $more <= 0 ) {
			return 'done';
		}
		global $wpdb;
		$status  = $total >= (int) $payment['amount_cents'] ? 'refunded' : 'partly_refunded';
		$repo    = new BookingRepository();
		$booking = $repo->find( (int) $payment['booking_id'] );
		$paid    = $booking ? Refunded::left_on( $booking, $more ) : 0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET status = %s, updated_at = %s WHERE id = %d', Schema::table( 'payments' ), $status, gmdate( 'Y-m-d H:i:s' ), (int) $payment['id'] ) );
		if ( $booking ) {
			$repo->update(
				(int) $booking['id'],
				array(
					'paid_cents' => $paid,
					'pay_status' => $paid > 0 && $paid >= (int) $booking['total_cents'] ? 'paid' : 'unpaid',
				)
			);
			$repo->log(
				(int) $booking['id'],
				'refunded',
				array(
					'cents'      => $more,
					'payment_id' => (int) $payment['id'],
					'refunded'   => $total,
					'method'     => 'stripe',
					'source'     => 'stripe',
				)
			);
		}
		/**
		 * Stripe told us about a refund on a booking payment.
		 *
		 * @param int $payment_id Payment id.
		 * @param int $cents      The new part refunded now.
		 * @param int $total      Everything refunded on this payment so far.
		 */
		do_action( 'bookalia_payment_refunded', (int) $payment['id'], $more, $total );
		return 'refunded';
	}

	/**
	 * How much of a payment is already known to be refunded: what this webhook recorded,
	 * or what another part of the site recorded (an add-on's refund tool keeps its own count).
	 *
	 * @param array $payment Payment row.
	 * @return int Cents.
	 */
	private static function known_refund( array $payment ): int {
		$known = Refunded::by_stripe( $payment );
		/**
		 * Cents of this payment already recorded as refunded, so a Stripe event for a refund
		 * made elsewhere on the site is not counted twice.
		 *
		 * @param int   $known   Cents known so far.
		 * @param array $payment Payment row.
		 */
		return max( 0, (int) apply_filters( 'bookalia_payment_known_refund', $known, $payment ) );
	}

	/**
	 * Bookalia's Stripe payment for a Checkout Session id.
	 *
	 * @param string $ref Session id.
	 * @return array|null
	 */
	private static function payment_by_ref( string $ref ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read by an indexed column.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, booking_id, gateway, gateway_ref, amount_cents, currency, status FROM %i WHERE gateway = %s AND gateway_ref = %s ORDER BY id DESC LIMIT 1', Schema::table( 'payments' ), 'stripe', $ref ), ARRAY_A );
		return $row ? (array) $row : null;
	}

	/**
	 * Check and handle a raw request.
	 *
	 * @param string $payload Raw body.
	 * @param string $header  Stripe-Signature header.
	 * @return string|WP_Error What happened.
	 */
	public static function receive( string $payload, string $header ) {
		$secret = (string) PaymentSettings::all()['stripe_webhook_secret'];
		if ( '' === $secret ) {
			return new WP_Error( 'bookalia_webhook_off', 'Webhook is not set up.', array( 'status' => 404 ) );
		}
		if ( ! self::verify( $payload, $header, $secret ) ) {
			return new WP_Error( 'bookalia_webhook_signature', 'Signature check failed.', array( 'status' => 400 ) );
		}
		$event = json_decode( $payload, true );
		if ( ! is_array( $event ) || 'event' !== ( $event['object'] ?? '' ) ) {
			return new WP_Error( 'bookalia_webhook_body', 'Not a Stripe event.', array( 'status' => 400 ) );
		}
		return self::handle( $event );
	}
}
