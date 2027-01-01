<?php
/**
 * PayPal Checkout: send the customer to PayPal to approve, then capture the payment.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

use Bookalia\Services\Money;
use Bookalia\Support\RemoteData;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Uses the owner's own PayPal app keys and PayPal's Orders API. No PayPal script loads
 * on the site: the customer approves on paypal.com and comes back.
 */
final class PayPal {

	/**
	 * The API address for the mode.
	 *
	 * @return string
	 */
	private static function base(): string {
		return 'live' === PaymentSettings::all()['paypal_mode'] ? 'https://api-m.paypal.com/' : 'https://api-m.sandbox.paypal.com/';
	}

	/**
	 * Create an order for a booking.
	 *
	 * @param array  $b       Booking.
	 * @param int    $cents   Amount.
	 * @param string $success Return address after approving.
	 * @param string $cancel  Return address after giving up.
	 * @return array{ref: string, url: string}|WP_Error
	 */
	public static function start( array $b, int $cents, string $success, string $cancel ) {
		$res = self::call(
			'POST',
			'v2/checkout/orders',
			array(
				'intent'              => 'CAPTURE',
				'purchase_units'      => array(
					array(
						'reference_id' => (string) $b['id'],
						'custom_id'    => (string) $b['id'],
						'description'  => mb_substr( (string) $b['service'] . ' · ' . (string) $b['date'] . ' ' . (string) $b['time'], 0, 120 ),
						'amount'       => array(
							'currency_code' => strtoupper( (string) $b['currency'] ),
							'value'         => self::value( $cents, (string) $b['currency'] ),
						),
					),
				),
				'application_context' => array(
					'return_url'  => $success,
					'cancel_url'  => $cancel,
					'user_action' => 'PAY_NOW',
					'brand_name'  => mb_substr( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), 0, 120 ),
				),
			),
			// The same click twice gets the same order (PayPal's idempotency header).
			StripeApi::once_key( 'pp', $b, $cents )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$url = '';
		foreach ( (array) ( $res['links'] ?? array() ) as $link ) {
			if ( is_array( $link ) && in_array( $link['rel'] ?? '', array( 'approve', 'payer-action' ), true ) ) {
				$url = RemoteData::url( $link['href'] ?? '' );
			}
		}
		$ref = RemoteData::id( $res['id'] ?? '', 64 );
		if ( '' === $ref || '' === $url ) {
			return new WP_Error( 'bookalia_pay_failed', __( 'We could not start the PayPal payment. Try again or pick another way to pay.', 'bookalia' ), array( 'status' => 502 ) );
		}
		return array(
			'ref' => $ref,
			'url' => $url,
		);
	}

	/**
	 * Capture an approved order, or read a captured one.
	 *
	 * @param string $ref Order id.
	 * @return array{paid: bool, open: bool, waiting: bool, amount: int, currency: string, booking: int}|WP_Error
	 */
	public static function check( string $ref ) {
		if ( ! preg_match( '/^[A-Z0-9]{10,30}$/', $ref ) ) {
			return new WP_Error( 'bookalia_pay_ref', __( 'This payment link is not right.', 'bookalia' ), array( 'status' => 400 ) );
		}
		$order = self::call( 'GET', 'v2/checkout/orders/' . rawurlencode( $ref ), null );
		if ( is_wp_error( $order ) ) {
			return $order;
		}
		// An approved order is not paid yet. When the time went to someone else, take no money.
		if ( 'APPROVED' === ( $order['status'] ?? '' ) && ! Checkout::too_late( 'paypal', $ref ) ) {
			$captured = self::call( 'POST', 'v2/checkout/orders/' . rawurlencode( $ref ) . '/capture', new \stdClass() );
			if ( ! is_wp_error( $captured ) ) {
				$order = $captured;
			}
		}
		$unit     = (array) ( $order['purchase_units'][0] ?? array() );
		$capture  = (array) ( $unit['payments']['captures'][0] ?? array() );
		$amount   = (array) ( $capture['amount'] ?? $unit['amount'] ?? array() );
		$currency = substr( (string) preg_replace( '/[^A-Z]/', '', strtoupper( RemoteData::text( $amount['currency_code'] ?? '' ) ) ), 0, 3 );
		return array(
			'paid'     => 'COMPLETED' === ( $order['status'] ?? '' ) && 'COMPLETED' === ( $capture['status'] ?? 'COMPLETED' ),
			'open'     => in_array( $order['status'] ?? '', array( 'CREATED', 'SAVED', 'PAYER_ACTION_REQUIRED' ), true ),
			// The customer paid, but PayPal still checks it (a bank payment, or a review).
			'waiting'  => 'COMPLETED' === ( $order['status'] ?? '' ) && 'PENDING' === ( $capture['status'] ?? '' ),
			'amount'   => (int) Money::to_cents( RemoteData::text( $amount['value'] ?? '0', 32 ), $currency ),
			'currency' => $currency,
			'booking'  => RemoteData::int( $unit['custom_id'] ?? $capture['custom_id'] ?? $unit['reference_id'] ?? 0 ),
		);
	}

	/**
	 * Check the saved keys work.
	 *
	 * @return true|WP_Error
	 */
	public static function test() {
		$token = self::token( true );
		return is_wp_error( $token ) ? $token : true;
	}

	/**
	 * An amount as PayPal wants it, like "95.00".
	 *
	 * @param int    $cents    Amount.
	 * @param string $currency Currency.
	 * @param bool   $up       Round up where PayPal takes no decimals (payments), or down (refunds in part).
	 * @return string
	 */
	public static function value( int $cents, string $currency, bool $up = true ): string {
		$places = Money::decimals( $currency );
		// PayPal takes no decimals for these two, Bookalia stores them with two.
		if ( in_array( strtoupper( $currency ), array( 'HUF', 'TWD' ), true ) ) {
			return (string) ( intdiv( $cents, 100 ) + ( $up && $cents % 100 ? 1 : 0 ) );
		}
		return number_format( $cents / pow( 10, $places ), $places, '.', '' );
	}

	/**
	 * An access token, kept for a short time.
	 *
	 * @param bool $fresh Ask for a new one.
	 * @return string|WP_Error
	 */
	private static function token( bool $fresh = false ) {
		$all = PaymentSettings::all();
		$key = 'bookalia_paypal_token_' . md5( $all['paypal_client'] . $all['paypal_mode'] );
		if ( ! $fresh ) {
			$saved = get_transient( $key );
			if ( is_string( $saved ) && '' !== $saved ) {
				return $saved;
			}
		}
		if ( '' === (string) $all['paypal_client'] || '' === (string) $all['paypal_secret'] ) {
			return new WP_Error( 'bookalia_pay_setup', __( 'PayPal is not set up yet.', 'bookalia' ), array( 'status' => 400 ) );
		}
		$res   = wp_remote_post(
			self::base() . 'v1/oauth2/token',
			array(
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => 20,
				'headers'    => array(
					'Authorization' => 'Basic ' . base64_encode( $all['paypal_client'] . ':' . $all['paypal_secret'] ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic auth, as PayPal needs.
					'Content-Type'  => 'application/x-www-form-urlencoded',
				),
				'body'       => array( 'grant_type' => 'client_credentials' ),
			)
		);
		$json  = is_wp_error( $res ) ? null : json_decode( (string) wp_remote_retrieve_body( $res ), true );
		$token = is_array( $json ) ? RemoteData::token( $json['access_token'] ?? null ) : '';
		if ( '' === $token ) {
			return new WP_Error( 'bookalia_pay_failed', __( 'PayPal did not accept these keys. Check the client ID, secret and mode.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$expires = isset( $json['expires_in'] ) ? RemoteData::int( $json['expires_in'] ) : 3600;
		set_transient( $key, $token, max( 60, min( DAY_IN_SECONDS, $expires ) - 120 ) );
		return $token;
	}

	/**
	 * Call the PayPal API.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $path   Path.
	 * @param mixed|null $body   JSON body.
	 * @param string     $once   PayPal-Request-Id for a POST. Empty for none.
	 * @return array|WP_Error
	 */
	private static function call( string $method, string $path, $body, string $once = '' ) {
		$token = self::token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args = array(
			'method'     => $method,
			'user-agent' => 'Bookalia WordPress plugin',
			'timeout'    => 20,
			'headers'    => array(
				'Authorization' => 'Bearer ' . $token,
				'Content-Type'  => 'application/json',
			),
		);
		if ( null !== $body ) {
			$args['body'] = (string) wp_json_encode( $body );
		}
		if ( '' !== $once && 'POST' === $method ) {
			$args['headers']['PayPal-Request-Id'] = $once;
		}
		$res = wp_remote_request( self::base() . $path, $args );
		if ( is_wp_error( $res ) ) {
			return new WP_Error( 'bookalia_pay_failed', __( 'We could not reach PayPal. Try again in a moment.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		$json = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		if ( $code >= 300 || ! is_array( $json ) ) {
			return new WP_Error( 'bookalia_pay_failed', __( 'PayPal could not do this. Try again or pick another way to pay.', 'bookalia' ), array( 'status' => 502 ) );
		}
		return $json;
	}
}
