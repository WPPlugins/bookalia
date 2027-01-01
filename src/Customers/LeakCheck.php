<?php
/**
 * Optional check that a new customer password is not in a known data leak.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

defined( 'ABSPATH' ) || exit;

/**
 * Off until the owner turns it on (Customer login settings). Uses the free Pwned Passwords
 * service with k-anonymity: only the first 5 characters of the password's SHA-1 hash are sent,
 * never the password or the full hash, and the match is made on this site. When the service
 * cannot be reached the password is accepted, so customers are never stuck.
 */
final class LeakCheck {

	public const URL = 'https://api.pwnedpasswords.com/range/';

	/**
	 * Whether the owner turned the check on.
	 *
	 * @return bool
	 */
	public static function on(): bool {
		return (bool) ( LoginSettings::all()['leak_check'] ?? false );
	}

	/**
	 * An error message when the check is on and the password was found in a leak, else ''.
	 *
	 * @param string $password The new password.
	 * @return string
	 */
	public static function refuse( string $password ): string {
		if ( '' === $password || ! self::on() || ! self::found( $password ) ) {
			return '';
		}
		return __( 'This password showed up in a data leak on another website. Please pick a different one.', 'bookalia' );
	}

	/**
	 * Whether a password is in the leak list.
	 *
	 * @param string $password Password.
	 * @return bool
	 */
	public static function found( string $password ): bool {
		$hash = strtoupper( sha1( $password ) );
		$res  = wp_remote_get(
			self::URL . substr( $hash, 0, 5 ),
			array(
				'timeout'    => 3,
				'headers'    => array( 'Add-Padding' => 'true' ),
				'user-agent' => 'Bookalia WordPress plugin',
			)
		);
		if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
			return false;
		}
		return self::in_list( substr( $hash, 5 ), (string) wp_remote_retrieve_body( $res ) );
	}

	/**
	 * Whether a hash end is in a range answer ("SUFFIX:COUNT" lines; padding lines have count 0).
	 *
	 * @param string $suffix Hash after the first 5 characters, upper case.
	 * @param string $body   Answer.
	 * @return bool
	 */
	public static function in_list( string $suffix, string $body ): bool {
		foreach ( preg_split( '/\r?\n/', $body ) as $line ) {
			$parts = explode( ':', trim( $line ) );
			if ( 2 === count( $parts ) && hash_equals( $suffix, strtoupper( $parts[0] ) ) && (int) $parts[1] > 0 ) {
				return true;
			}
		}
		return false;
	}
}
