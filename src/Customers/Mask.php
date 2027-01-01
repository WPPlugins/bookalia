<?php
/**
 * Hide most of an email or mobile number from people who did not type it.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

defined( 'ABSPATH' ) || exit;

/**
 * A guest who books with a mobile or email that belongs to an existing customer gets that
 * customer's booking. They must never see the rest of that customer's details, so website
 * views show "s•••@g•••.com" and "•••• 678" instead.
 */
final class Mask {

	public const DOTS = '•••';

	/**
	 * "saif@gmail.com" becomes "s•••@g•••.com": the first letter of each part and the end of the domain.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	public static function email( string $email ): string {
		$email = trim( $email );
		$at    = strrpos( $email, '@' );
		if ( false === $at ) {
			return '' === $email ? '' : mb_substr( $email, 0, 1 ) . self::DOTS;
		}
		$local  = substr( $email, 0, $at );
		$domain = substr( $email, $at + 1 );
		$dot    = strrpos( $domain, '.' );
		$end    = false === $dot ? '' : substr( $domain, $dot );
		$name   = false === $dot ? $domain : substr( $domain, 0, $dot );
		return mb_substr( $local, 0, 1 ) . self::DOTS . '@' . mb_substr( $name, 0, 1 ) . self::DOTS . $end;
	}

	/**
	 * "+61 412 345 678" becomes "•••• 678": only the last 3 digits.
	 *
	 * @param string $phone Mobile.
	 * @return string
	 */
	public static function phone( string $phone ): string {
		$digits = (string) preg_replace( '/\D+/', '', $phone );
		return '' === $digits ? '' : '•••• ' . substr( $digits, -3 );
	}
}
