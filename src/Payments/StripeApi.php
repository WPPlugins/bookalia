<?php
/**
 * Stripe: a card form on the owner's site (Payment Element), or Stripe's own payment page.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

use Bookalia\Services\Money;
use Bookalia\Support\RemoteData;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the owner's own Stripe keys and Stripe's REST API. With "Card form on your site"
 * (the default) a PaymentIntent is made and the customer types their card on the site:
 * Stripe's own script (js.stripe.com) loads only on pages that can take a card (the booking
 * form and the account), never on pages with a private link in the address. With "Stripe payment
 * page" the customer pays on checkout.stripe.com and comes back. Either way the server asks
 * Stripe itself before anything is marked paid.
 */
final class StripeApi {

	public const API = 'https://api.stripe.com/v1/';

	/**
	 * Start a Checkout Session for a booking.
	 *
	 * @param array  $b       Booking.
	 * @param int    $cents   Amount.
	 * @param string $success Return address after paying.
	 * @param string $cancel  Return address after giving up.
	 * @return array{ref: string, url: string}|WP_Error
	 */
	public static function start( array $b, int $cents, string $success, string $cancel ) {
		if ( self::on_site() ) {
			return self::start_intent( $b, $cents, $success, $cancel );
		}
		$params = array(
			'mode'                                   => 'payment',
			'success_url'                            => $success . ( false === strpos( $success, '?' ) ? '?' : '&' ) . 'session_id={CHECKOUT_SESSION_ID}',
			'cancel_url'                             => $cancel,
			'client_reference_id'                    => (string) $b['id'],
			'customer_email'                         => is_email( (string) $b['email'] ) ? (string) $b['email'] : null,
			'metadata[booking_id]'                   => (string) $b['id'],
			'metadata[booking_code]'                 => (string) $b['code'],
			'line_items[0][quantity]'                => 1,
			'line_items[0][price_data][currency]'    => strtolower( (string) $b['currency'] ),
			'line_items[0][price_data][unit_amount]' => Money::to_stripe( $cents, (string) $b['currency'] ),
			'line_items[0][price_data][product_data][name]' => mb_substr( (string) $b['service'] . ' · ' . (string) $b['date'] . ' ' . (string) $b['time'], 0, 250 ),
			// Rounded to the minute, so a second click in the same minute sends the same request (see once_key).
			'expires_at'                             => (int) floor( time() / MINUTE_IN_SECONDS ) * MINUTE_IN_SECONDS + MINUTE_IN_SECONDS + max( 30, (int) PaymentSettings::all()['pay_minutes'] ) * MINUTE_IN_SECONDS,
		);
		/**
		 * What Stripe Checkout gets for a booking payment. Add-ons can keep the card for later here.
		 *
		 * @param array $params Checkout Session params.
		 * @param array $b      Booking.
		 * @param int   $cents  Amount.
		 */
		$params = (array) apply_filters( 'bookalia_stripe_checkout_params', $params, $b, $cents );
		$res    = self::call( 'POST', 'checkout/sessions', $params, self::once_key( 'cs', $b, $cents ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ref = RemoteData::id( $res['id'] ?? '' );
		$url = RemoteData::url( $res['url'] ?? '' );
		if ( '' === $ref || '' === $url ) {
			return new WP_Error( 'bookalia_pay_failed', __( 'We could not start the card payment. Try again or pick another way to pay.', 'bookalia' ), array( 'status' => 502 ) );
		}
		return array(
			'ref' => $ref,
			'url' => $url,
		);
	}

	/**
	 * Whether customers type their card on the site (Payment Element).
	 *
	 * @return bool
	 */
	public static function on_site(): bool {
		$all = PaymentSettings::all();
		$on  = 'page' !== ( $all['stripe_flow'] ?? 'element' ) && '' !== (string) $all['stripe_public'];
		/**
		 * Whether Stripe payments use the card form on the site (true) or Stripe's payment page.
		 *
		 * @param bool $on From Settings, Payments, Stripe, How people pay.
		 */
		return (bool) apply_filters( 'bookalia_stripe_on_site', $on );
	}

	/**
	 * Start a PaymentIntent and send the customer to the card form on the site.
	 *
	 * @param array  $b       Booking (or a sale in the same shape).
	 * @param int    $cents   Amount.
	 * @param string $success Return address after paying.
	 * @param string $cancel  Return address after giving up.
	 * @return array{ref: string, url: string, client_secret: string}|WP_Error
	 */
	public static function start_intent( array $b, int $cents, string $success, string $cancel ) {
		$currency = (string) $b['currency'];
		$label    = trim( (string) $b['service'] . ( '' !== (string) ( $b['date'] ?? '' ) ? ' · ' . (string) $b['date'] . ' ' . (string) ( $b['time'] ?? '' ) : '' ) );
		$params   = array(
			'amount'                             => Money::to_stripe( $cents, $currency ),
			'currency'                           => strtolower( $currency ),
			'automatic_payment_methods[enabled]' => 'true',
			'description'                        => mb_substr( $label, 0, 250 ),
			'receipt_email'                      => is_email( (string) ( $b['email'] ?? '' ) ) ? (string) $b['email'] : null,
			'metadata[booking_id]'               => (string) (int) $b['id'],
			'metadata[booking_code]'             => (string) $b['code'],
			'metadata[source]'                   => 'bookalia',
		);
		/**
		 * What Stripe gets for a card form payment (PaymentIntent params).
		 *
		 * @param array $params PaymentIntent params.
		 * @param array $b      Booking.
		 * @param int   $cents  Amount.
		 */
		$params = (array) apply_filters( 'bookalia_stripe_intent_params', $params, $b, $cents );
		$res    = self::call( 'POST', 'payment_intents', $params, self::once_key( 'pi', $b, $cents ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$ref    = RemoteData::id( $res['id'] ?? '' );
		$secret = RemoteData::token( $res['client_secret'] ?? '' );
		if ( '' === $ref || '' === $secret ) {
			return new WP_Error( 'bookalia_pay_failed', __( 'We could not start the card payment. Try again or pick another way to pay.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$url = CardPage::open(
			array(
				'intent'        => $ref,
				'client_secret' => $secret,
				'success'       => $success,
				'cancel'        => $cancel,
				'cents'         => $cents,
				'currency'      => strtoupper( $currency ),
				'label'         => $label,
			)
		);
		return array(
			'ref'           => $ref,
			'url'           => $url,
			'client_secret' => $secret,
		);
	}

	/**
	 * Ask Stripe whether a payment went through: a PaymentIntent (card form) or a Checkout Session.
	 *
	 * @param string $ref PaymentIntent id (pi_) or Checkout Session id (cs_).
	 * @return array{paid: bool, open: bool, waiting: bool, amount: int, currency: string, booking: int}|WP_Error
	 */
	public static function check( string $ref ) {
		if ( preg_match( '/^pi_[A-Za-z0-9]+$/', $ref ) ) {
			$res = self::call( 'GET', 'payment_intents/' . rawurlencode( $ref ), array() );
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$status = sanitize_key( RemoteData::text( $res['status'] ?? '' ) );
			return array(
				'paid'     => 'succeeded' === $status,
				'open'     => in_array( $status, array( 'requires_payment_method', 'requires_confirmation', 'requires_action', 'processing' ), true ),
				// The customer paid, but the bank still works on it (bank debits take days).
				'waiting'  => 'processing' === $status,
				'amount'   => Money::from_stripe( 'succeeded' === $status ? RemoteData::int( $res['amount_received'] ?? 0 ) : 0, self::currency( $res ) ),
				'currency' => strtoupper( self::currency( $res ) ),
				'booking'  => RemoteData::int( $res['metadata']['booking_id'] ?? 0 ),
			);
		}
		if ( ! preg_match( '/^cs_(test|live)_[A-Za-z0-9]+$/', $ref ) ) {
			return new WP_Error( 'bookalia_pay_ref', __( 'This payment link is not right.', 'bookalia' ), array( 'status' => 400 ) );
		}
		$path = 'checkout/sessions/' . rawurlencode( $ref );
		$res  = self::call( 'GET', $path, array( 'expand[]' => 'payment_intent' ) );
		if ( is_wp_error( $res ) ) {
			// A restricted key may read the payment page only, not the payment inside it.
			$res = self::call( 'GET', $path, array() );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$intent = $res['payment_intent'] ?? null;
		// Without the details of the payment, one that is not paid yet may still be on its way.
		$state = is_array( $intent ) ? RemoteData::text( $intent['status'] ?? '' ) : ( $intent ? 'processing' : '' );
		return array(
			'paid'     => 'paid' === ( $res['payment_status'] ?? '' ),
			'open'     => 'open' === ( $res['status'] ?? '' ),
			// Paid by a bank debit that is not in yet. One the bank refused is not waiting any more.
			'waiting'  => 'complete' === ( $res['status'] ?? '' ) && 'unpaid' === ( $res['payment_status'] ?? '' ) && 'processing' === $state,
			'amount'   => Money::from_stripe( RemoteData::int( $res['amount_total'] ?? 0 ), self::currency( $res ) ),
			'currency' => strtoupper( self::currency( $res ) ),
			'booking'  => RemoteData::int( $res['metadata']['booking_id'] ?? 0 ),
		);
	}

	/**
	 * Close a payment at Stripe, so nobody can pay it any more.
	 *
	 * @param string $ref Payment Intent or Checkout Session id.
	 * @return bool False when Stripe did not close it, for example because it is paid.
	 */
	public static function close( string $ref ): bool {
		if ( preg_match( '/^pi_[A-Za-z0-9]+$/', $ref ) ) {
			return ! is_wp_error( self::call( 'POST', 'payment_intents/' . rawurlencode( $ref ) . '/cancel', array() ) );
		}
		return preg_match( '/^cs_(test|live)_[A-Za-z0-9]+$/', $ref ) && ! is_wp_error( self::call( 'POST', 'checkout/sessions/' . rawurlencode( $ref ) . '/expire', array() ) );
	}

	/**
	 * The three letter currency code from a Stripe answer, lower case, or "".
	 *
	 * @param array $res Stripe answer.
	 * @return string
	 */
	private static function currency( array $res ): string {
		$code = strtolower( RemoteData::text( $res['currency'] ?? '' ) );
		return preg_match( '/^[a-z]{3}$/', $code ) ? $code : '';
	}

	/**
	 * The Checkout Session that made a payment, for refund events (they only name the payment).
	 *
	 * @param string $intent Payment Intent id.
	 * @return string|WP_Error Session id, or empty when none.
	 */
	public static function session_for_intent( string $intent ) {
		if ( ! preg_match( '/^pi_[A-Za-z0-9]+$/', $intent ) ) {
			return '';
		}
		$res = self::call(
			'GET',
			'checkout/sessions',
			array(
				'payment_intent' => $intent,
				'limit'          => 1,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		return RemoteData::id( $res['data'][0]['id'] ?? '' );
	}

	/**
	 * Check the saved keys work.
	 *
	 * @return true|WP_Error
	 */
	public static function test() {
		$res = self::call( 'GET', 'balance', array() );
		return is_wp_error( $res ) ? $res : true;
	}

	/**
	 * A key that makes Stripe answer the same start twice (a double click, a retry on a slow
	 * network) with the same payment, so the customer can never get two open payments from one
	 * click. It changes every minute, with the amount and with
	 * what is already paid, so paying again later (or the second half) starts fresh.
	 *
	 * @param string $kind  cs or pi.
	 * @param array  $b     Booking (or a sale in the same shape).
	 * @param int    $cents Amount.
	 * @return string
	 */
	public static function once_key( string $kind, array $b, int $cents ): string {
		return 'bookalia-' . $kind . '-' . \Bookalia\Core\SiteKey::name( 'payment-request', $kind . '|' . (string) ( $b['id'] ?? '' ) . '|' . (string) ( $b['code'] ?? '' ) . '|' . (int) ( $b['paid_cents'] ?? 0 ) . '|' . $cents . '|' . (int) floor( time() / MINUTE_IN_SECONDS ), 40 );
	}

	/**
	 * Call the Stripe API.
	 *
	 * @param string $method GET or POST.
	 * @param string $path   Path.
	 * @param array  $params Params.
	 * @param string $once   Idempotency key for a POST. Empty for none.
	 * @return array|WP_Error
	 */
	private static function call( string $method, string $path, array $params, string $once = '' ) {
		$key = (string) PaymentSettings::all()['stripe_secret'];
		if ( '' === $key ) {
			return new WP_Error( 'bookalia_pay_setup', __( 'Card payments are not set up yet.', 'bookalia' ), array( 'status' => 400 ) );
		}
		$params = array_filter(
			$params,
			static function ( $v ): bool {
				return null !== $v;
			}
		);
		$args   = array(
			'method'     => $method,
			'user-agent' => 'Bookalia WordPress plugin',
			'timeout'    => 20,
			'headers'    => array(
				'Authorization'  => 'Bearer ' . $key,
				'Stripe-Version' => '2024-06-20',
			),
		);
		if ( '' !== $once && 'POST' === $method ) {
			$args['headers']['Idempotency-Key'] = $once;
		}
		$url = self::API . $path;
		if ( 'GET' === $method ) {
			$url = $params ? add_query_arg( $params, $url ) : $url;
		} else {
			$args['body'] = $params;
		}
		$res = wp_remote_request( $url, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'bookalia_pay_failed', __( 'We could not reach Stripe. Try again in a moment.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 300 || ! is_array( $json ) ) {
			$why = is_array( $json ) && isset( $json['error']['message'] ) ? RemoteData::text( $json['error']['message'] ) : '';
			/* translators: %s: message from Stripe. */
			return new WP_Error( 'bookalia_pay_failed', '' !== $why ? sprintf( __( 'Stripe said: %s', 'bookalia' ), $why ) : __( 'Stripe could not do this. Check your Stripe keys.', 'bookalia' ), array( 'status' => 502 ) );
		}
		return $json;
	}
}
