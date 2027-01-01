<?php
/**
 * Keeps secret keys unreadable in the database.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Secret keys (Stripe, PayPal) are saved locked, so they are never readable in the settings
 * table, in an export of it, or in a log. The key comes from Bookalia's own site secret
 * (see SiteKey). WordPress ships sodium (or its polyfill), so this always works.
 */
final class Secret {

	private const MARK = 'bka2:';

	/**
	 * The mark of values locked by Bookalia 0.9.10 and older.
	 */
	private const OLD_MARK = 'bka1:';

	/**
	 * Lock a value. A value that is already locked stays as it is.
	 *
	 * @param string $plain Value.
	 * @return string
	 */
	public static function lock( string $plain ): string {
		if ( '' === $plain || self::is_locked( $plain ) ) {
			return $plain;
		}
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::MARK . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Stores bytes as text.
	}

	/**
	 * Open a locked value. Values saved before locking are returned as they are.
	 * A value locked on another site (another secret) opens as an empty string.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function open( string $stored ): string {
		if ( self::is_old( $stored ) ) {
			return self::open_old( 'secret', $stored );
		}
		if ( ! self::is_locked( $stored ) ) {
			return $stored;
		}
		$raw = base64_decode( substr( $stored, strlen( self::MARK ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reads bytes stored as text.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$plain = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() );
		return false === $plain ? '' : $plain;
	}

	/**
	 * Whether a stored value is locked.
	 *
	 * @param string $stored Stored value.
	 * @return bool
	 */
	public static function is_locked( string $stored ): bool {
		return 0 === strpos( $stored, self::MARK ) || self::is_old( $stored );
	}

	/**
	 * Whether a value was locked by an older Bookalia, with its older key.
	 *
	 * @param string $stored Stored value.
	 * @return bool
	 */
	public static function is_old( string $stored ): bool {
		return 0 === strpos( $stored, self::OLD_MARK );
	}

	/**
	 * Lock again a value that an older Bookalia locked, so it uses today's key. A value that
	 * can not be opened stays as it is.
	 *
	 * @param string $stored Stored value.
	 * @return string
	 */
	public static function renew( string $stored ): string {
		if ( ! self::is_old( $stored ) ) {
			return $stored;
		}
		$plain = self::open_old( 'secret', $stored );
		return '' === $plain ? $stored : self::lock( $plain );
	}

	/**
	 * Open a value an older Bookalia locked. Bookalia itself no longer has that key, so the
	 * answer is empty unless an add-on that still knows it opens the value.
	 *
	 * @param string $kind   secret (a locked setting), push (the notifications key) or
	 *                       booking-link (the token in emails sent before the update).
	 * @param string $stored Stored value. For booking-link: "booking id|created at".
	 * @return string Empty when nothing can open it. The owner then saves the key again.
	 */
	public static function open_old( string $kind, string $stored ): string {
		/**
		 * Open a value that Bookalia 0.9.10 or older locked with its older key.
		 *
		 * @param string $plain  The opened value. Empty when it can not be opened.
		 * @param string $stored The stored value.
		 * @param string $kind   secret, push or booking-link.
		 */
		$plain = apply_filters( 'bookalia_open_old_secret', '', $stored, $kind );
		return is_string( $plain ) ? $plain : '';
	}

	/**
	 * The key, from Bookalia's own site secret.
	 *
	 * @return string
	 */
	private static function key(): string {
		return SiteKey::derive( 'secret' );
	}
}
