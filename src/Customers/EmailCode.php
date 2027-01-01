<?php
/**
 * A 6 digit code that proves someone can read an email address.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Core\SiteKey;
use Bookalia\Notifications\Mailer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Bookalia never makes a website account, sets a password or signs anyone in for an email
 * address until that address is proven. This is the proof: a code is emailed, lasts 15
 * minutes, allows 5 tries and works once. Only a keyed hash of the code is saved.
 */
final class EmailCode {

	public const LIFE = 15 * MINUTE_IN_SECONDS;

	public const TRIES = 5;

	/**
	 * Codes one address can ask for in an hour.
	 */
	public const PER_HOUR = 5;

	/**
	 * Email a new code.
	 *
	 * @param string $email   Email, already checked.
	 * @param string $purpose What the code is for: booking or register. A code for one never works for the other.
	 * @param string $where   Words for where to type it, like "the booking form".
	 * @return true|WP_Error
	 */
	public static function send( string $email, string $purpose, string $where ) {
		$email = strtolower( trim( $email ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'bookalia_email', __( 'Add a valid email.', 'bookalia' ), array( 'status' => 422 ) );
		}
		$limit = self::count( $email, $purpose );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}
		$code = (string) random_int( 100000, 999999 );
		set_transient(
			self::key( $email, $purpose ),
			array(
				'hash'  => self::hash( $email, $purpose, $code ),
				'tries' => 0,
				'until' => time() + self::LIFE,
			),
			self::LIFE
		);
		$values = Mailer::sample();
		Mailer::send(
			$email,
			array(
				/* translators: 1: code, 2: business name. */
				'subject' => sprintf( __( '%1$s is your code for %2$s', 'bookalia' ), $code, $values['business_name'] ),
				'body'    => __( 'Hi,', 'bookalia' ) . "\n\n"
					. sprintf( /* translators: 1: code, 2: where to type it, like "the booking form". */ __( 'Your code is %1$s. Type it on %2$s to finish. It works for 15 minutes.', 'bookalia' ), $code, $where )
					. "\n\n" . __( 'If you did not ask for it, you can ignore this email.', 'bookalia' ),
				'cc'      => '',
				'ics'     => false,
			),
			array()
		);
		return true;
	}

	/**
	 * Check a typed code. A right code works once, unless $keep is on: then the caller ends
	 * it with done() when its own work is saved (the booking form, so a time that was just
	 * taken does not cost the guest their code).
	 *
	 * @param string $email   Email.
	 * @param string $purpose The purpose the code was sent for.
	 * @param string $code    Typed code.
	 * @param bool   $keep    Leave a right code in place until done() is called.
	 * @return string ok, gone (no code, or it ran out), wrong, or tries (too many wrong codes).
	 */
	public static function check( string $email, string $purpose, string $code, bool $keep = false ): string {
		$email = strtolower( trim( $email ) );
		$code  = (string) preg_replace( '/\D+/', '', $code );
		$key   = self::key( $email, $purpose );
		$saved = get_transient( $key );
		if ( ! is_array( $saved ) || empty( $saved['hash'] ) ) {
			return 'gone';
		}
		if ( 6 !== strlen( $code ) || ! hash_equals( (string) $saved['hash'], self::hash( $email, $purpose, $code ) ) ) {
			$saved['tries'] = (int) ( $saved['tries'] ?? 0 ) + 1;
			if ( $saved['tries'] >= self::TRIES ) {
				delete_transient( $key );
				return 'tries';
			}
			// A wrong try never makes the code last longer.
			set_transient( $key, $saved, max( 1, (int) ( $saved['until'] ?? 0 ) - time() ) );
			return 'wrong';
		}
		if ( ! $keep ) {
			delete_transient( $key );
		}
		return 'ok';
	}

	/**
	 * End a code that check() kept.
	 *
	 * @param string $email   Email.
	 * @param string $purpose Purpose.
	 * @return void
	 */
	public static function done( string $email, string $purpose ): void {
		delete_transient( self::key( strtolower( trim( $email ) ), $purpose ) );
	}

	/**
	 * Save a code nobody knows for an address that gets no real code (it already has an
	 * account). Typing codes for it then answers exactly like a wrong code for any other
	 * address, so the form never shows which emails have an account.
	 *
	 * @param string $email   Email.
	 * @param string $purpose Purpose.
	 * @return true|WP_Error WP_Error when too many codes were asked for.
	 */
	public static function decoy( string $email, string $purpose ) {
		$email = strtolower( trim( $email ) );
		// Counted like a real code, so the limit answers the same for every email.
		$limit = self::count( $email, $purpose );
		if ( is_wp_error( $limit ) ) {
			return $limit;
		}
		set_transient(
			self::key( $email, $purpose ),
			array(
				'hash'  => self::hash( $email, $purpose, bin2hex( random_bytes( 16 ) ) ),
				'tries' => 0,
				'until' => time() + self::LIFE,
			),
			self::LIFE
		);
		return true;
	}

	/**
	 * Count a code asked for this email, at most PER_HOUR an hour.
	 *
	 * @param string $email   Email, lower case.
	 * @param string $purpose Purpose.
	 * @return true|WP_Error
	 */
	private static function count( string $email, string $purpose ) {
		$count_key = 'bookalia_ecn_' . SiteKey::name( 'email-code-count', $purpose . '|' . $email );
		$count     = (int) get_transient( $count_key );
		if ( $count >= self::PER_HOUR ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many codes asked for. Wait a while and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		set_transient( $count_key, $count + 1, HOUR_IN_SECONDS );
		return true;
	}

	/**
	 * Transient key.
	 *
	 * @param string $email   Email.
	 * @param string $purpose Purpose.
	 * @return string
	 */
	private static function key( string $email, string $purpose ): string {
		return 'bookalia_ec_' . SiteKey::name( 'email-code-key', $purpose . '|' . $email );
	}

	/**
	 * The saved form of a code.
	 *
	 * @param string $email   Email.
	 * @param string $purpose Purpose.
	 * @param string $code    Code.
	 * @return string
	 */
	private static function hash( string $email, string $purpose, string $code ): string {
		return SiteKey::sign( 'email-code', $purpose . '|' . $email . '|' . $code );
	}
}
