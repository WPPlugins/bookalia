<?php
/**
 * Money helpers. Amounts are whole numbers in the currency's smallest unit (cents).
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Turns typed prices into cents, works out percents and shows amounts.
 * Never uses floats for stored amounts.
 */
final class Money {

	/**
	 * Currencies that have no cents.
	 */
	public const NO_DECIMALS = array( 'JPY', 'KRW', 'IDR', 'VND', 'UGX', 'RWF', 'XOF', 'XAF', 'CLP' );

	/**
	 * Currencies where Stripe counts more small units than Bookalia stores.
	 * Stripe treats IDR as a two-decimal currency, Bookalia stores whole rupiah.
	 * Stripe takes UGX with two zeros at the end, Bookalia stores whole shillings.
	 * Code => how many Stripe units make one stored unit.
	 */
	private const STRIPE_FACTORS = array(
		'IDR' => 100,
		'UGX' => 100,
	);

	/**
	 * Symbols for the common currencies. Others show the code.
	 */
	private const SYMBOLS = array(
		'USD' => '$',
		'AUD' => '$',
		'NZD' => '$',
		'CAD' => '$',
		'SGD' => '$',
		'HKD' => '$',
		'MXN' => '$',
		'GBP' => '£',
		'EUR' => '€',
		'JPY' => '¥',
		'CNY' => '¥',
		'KRW' => '₩',
		'INR' => '₹',
		'PHP' => '₱',
		'THB' => '฿',
		'NGN' => '₦',
		'BRL' => 'R$',
		'ZAR' => 'R',
		'BDT' => '৳',
		'VND' => '₫',
		'TRY' => '₺',
		'UAH' => '₴',
		'ILS' => '₪',
		'GHS' => '₵',
	);

	/**
	 * How many decimals the currency uses.
	 *
	 * @param string $currency ISO 4217 code.
	 * @return int
	 */
	public static function decimals( string $currency ): int {
		return in_array( strtoupper( $currency ), self::NO_DECIMALS, true ) ? 0 : 2;
	}

	/**
	 * A typed amount like "120", "99.5", "1,200.50" or "12,50" as cents.
	 * Extra decimals round half up. Returns null for empty, negative or bad input.
	 *
	 * @param mixed  $value    Typed amount, or a whole number of cents when it is an int.
	 * @param string $currency ISO 4217 code.
	 * @return int|null
	 */
	public static function to_cents( $value, string $currency = 'USD' ): ?int {
		if ( is_int( $value ) ) {
			$value = (string) $value;
		} elseif ( is_float( $value ) ) {
			$value = number_format( $value, 6, '.', '' );
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$text = trim( $value );
		if ( preg_match( '/^([\d.\s]*),(\d{1,2})$/', $text, $comma ) ) {
			// "12,50" and "1.234,50": a comma before the cents.
			$text = str_replace( '.', '', $comma[1] ) . '.' . $comma[2];
		}
		$text = str_replace( array( ',', ' ' ), '', $text );
		if ( '' === $text || ! preg_match( '/^(\d{0,13})(?:\.(\d*))?$/', $text, $m ) || ( '' === $m[1] && '' === ( $m[2] ?? '' ) ) ) {
			return null;
		}

		$places   = self::decimals( $currency );
		$fraction = str_pad( $m[2] ?? '', $places + 1, '0' );
		$cents    = (int) $m[1] * ( 10 ** $places ) + (int) substr( $fraction, 0, $places );
		if ( (int) $fraction[ $places ] >= 5 ) {
			++$cents;
		}
		return $cents;
	}

	/**
	 * Cents as a plain number for a form field, like "120" or "99.50".
	 *
	 * @param int    $cents    Amount.
	 * @param string $currency ISO 4217 code.
	 * @return string
	 */
	public static function to_decimal( int $cents, string $currency = 'USD' ): string {
		$places = self::decimals( $currency );
		if ( 0 === $places ) {
			return (string) $cents;
		}
		$sign  = $cents < 0 ? '-' : '';
		$cents = abs( $cents );
		$whole = intdiv( $cents, 100 );
		$part  = $cents % 100;
		return $sign . $whole . ( $part ? '.' . str_pad( (string) $part, 2, '0', STR_PAD_LEFT ) : '' );
	}

	/**
	 * Cents as a plain number for a file, always with every decimal, like "120.00".
	 *
	 * @param int    $cents    Amount.
	 * @param string $currency ISO 4217 code.
	 * @return string
	 */
	public static function to_plain( int $cents, string $currency = 'USD' ): string {
		$places = self::decimals( $currency );
		return number_format( $cents / ( 10 ** $places ), $places, '.', '' );
	}

	/**
	 * Cents for people to read, like "$120" or "$99.50". Whole amounts drop the cents
	 * unless Settings, Formats says always. Marks and the symbol place come from there too.
	 *
	 * @param int    $cents    Amount.
	 * @param string $currency ISO 4217 code.
	 * @return string
	 */
	public static function format( int $cents, string $currency = 'USD' ): string {
		$code  = strtoupper( $currency );
		$setup = self::setup( $code );
		return self::format_with( $cents, $setup );
	}

	/**
	 * Format with a setup from setup(). Same rules as the JS money helpers.
	 *
	 * @param int   $cents Amount.
	 * @param array $setup Setup.
	 * @return string
	 */
	public static function format_with( int $cents, array $setup ): string {
		$places = (int) $setup['decimals'];
		$show   = 0 === $places || ( 'always' !== $setup['cents'] && 0 === $cents % ( 10 ** $places ) ) ? 0 : $places;
		// The minus goes in front of the symbol: "-$4.50", never "$-4.50".
		$sign    = $cents < 0 ? '-' : '';
		$amount  = number_format( abs( $cents ) / ( 10 ** $places ), $show, (string) $setup['decimal'], (string) $setup['thousands'] );
		$symbol  = (string) $setup['symbol'];
		$is_code = (bool) preg_match( '/^[A-Z]{3}$/', $symbol );
		$place   = (string) $setup['position'];
		if ( 'auto' === $place ) {
			$place = $is_code ? 'after_space' : 'before';
		}
		$gap = $is_code || str_ends_with( $place, '_space' ) ? ' ' : '';
		return $sign . ( str_starts_with( $place, 'before' ) ? $symbol . $gap . $amount : $amount . $gap . $symbol );
	}

	/**
	 * The currency symbol, or the code when it has none.
	 *
	 * @param string $currency ISO 4217 code.
	 * @return string
	 */
	public static function symbol( string $currency ): string {
		$code = strtoupper( $currency );
		return self::SYMBOLS[ $code ] ?? $code;
	}

	/**
	 * Everything the apps need to show amounts like the server does.
	 *
	 * @param string $currency ISO 4217 code.
	 * @return array{currency: string, symbol: string, decimals: int, position: string, cents: string, thousands: string, decimal: string}
	 */
	public static function setup( string $currency ): array {
		$code  = strtoupper( $currency );
		$prefs = array(
			'symbol_place' => 'auto',
			'cents'        => 'when_needed',
		);
		$marks = array( ',', '.' );
		if ( function_exists( 'did_action' ) && did_action( 'plugins_loaded' ) ) {
			$prefs = \Bookalia\Options\Formats::all();
			$marks = \Bookalia\Options\Formats::marks();
		}
		return array(
			'currency'  => $code,
			'symbol'    => self::symbol( $code ),
			'decimals'  => self::decimals( $code ),
			'position'  => (string) $prefs['symbol_place'],
			'cents'     => (string) $prefs['cents'],
			'thousands' => $marks[0],
			'decimal'   => $marks[1],
		);
	}


	/**
	 * A stored amount as the number Stripe expects for the currency.
	 *
	 * @param int    $cents    Amount as Bookalia stores it.
	 * @param string $currency ISO 4217 code.
	 * @return int
	 */
	public static function to_stripe( int $cents, string $currency ): int {
		return $cents * self::stripe_factor( $currency );
	}

	/**
	 * An amount Stripe sent back (amount_total, amount_received, refunds) as Bookalia stores it.
	 * Rounds half away from zero when Stripe has a part that Bookalia cannot store.
	 *
	 * @param int    $amount   Amount from Stripe.
	 * @param string $currency ISO 4217 code.
	 * @return int
	 */
	public static function from_stripe( int $amount, string $currency ): int {
		$factor = self::stripe_factor( $currency );
		if ( 1 === $factor ) {
			return $amount;
		}
		$sign = $amount < 0 ? -1 : 1;
		return $sign * intdiv( abs( $amount ) + intdiv( $factor, 2 ), $factor );
	}

	/**
	 * How many Stripe units make one stored unit for the currency.
	 *
	 * @param string $currency ISO 4217 code.
	 * @return int
	 */
	private static function stripe_factor( string $currency ): int {
		return self::STRIPE_FACTORS[ strtoupper( $currency ) ] ?? 1;
	}
}
