<?php
/**
 * Read and check a signed fix file.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * A fix file is { "bookalia_fix": 1, "payload": base64 JSON, "signature": base64 }.
 * The Ed25519 signature covers the exact payload text, and only the public keys in
 * config/fix-key.php can check it. The payload holds a title, an optional site and expiry,
 * and a list of operations from FixRunner's fixed list. It never holds code.
 */
final class FixFile {

	public const FORMAT = 1;

	public const MAX_BYTES = 2 * 1024 * 1024;

	public const MAX_OPERATIONS = 200;

	/**
	 * Check the signature, site, expiry and operations.
	 *
	 * @param mixed    $file Decoded fix file.
	 * @param int|null $now  Time to check the expiry against. Null for now.
	 * @return array|WP_Error The payload: id, title, note, site, expires, made, operations.
	 */
	public static function open( $file, ?int $now = null ) {
		if ( ! is_array( $file ) || self::FORMAT !== (int) ( $file['bookalia_fix'] ?? 0 ) || ! is_string( $file['payload'] ?? null ) || ! is_string( $file['signature'] ?? null ) ) {
			return self::error( 'bookalia_fix_format', __( 'This is not a Bookalia fix file.', 'bookalia' ) );
		}
		if ( strlen( $file['payload'] ) > self::MAX_BYTES ) {
			return self::error( 'bookalia_fix_format', __( 'This fix file is too big.', 'bookalia' ) );
		}
		if ( ! self::verify( $file['payload'], $file['signature'] ) ) {
			return self::error( 'bookalia_fix_signature', __( 'This fix file is not signed by Bookalia support, or it was changed after signing. Nothing was changed.', 'bookalia' ) );
		}
		$json    = base64_decode( $file['payload'], true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- The signed payload is base64 JSON.
		$payload = false === $json ? null : json_decode( $json, true );
		if ( ! is_array( $payload ) || ! isset( $payload['operations'] ) || ! is_array( $payload['operations'] ) ) {
			return self::error( 'bookalia_fix_format', __( 'This fix file has no changes in it.', 'bookalia' ) );
		}

		$site = isset( $payload['site'] ) ? (string) $payload['site'] : '';
		if ( '' !== $site && self::normal_url( $site ) !== self::normal_url( home_url( '/' ) ) ) {
			return self::error( 'bookalia_fix_site', __( 'This fix file was made for another website. Nothing was changed.', 'bookalia' ) );
		}

		$expires = self::expiry( isset( $payload['expires'] ) ? (string) $payload['expires'] : '' );
		if ( false === $expires ) {
			return self::error( 'bookalia_fix_format', __( 'The end date in this fix file is not a date.', 'bookalia' ) );
		}
		if ( $expires && $expires < ( null === $now ? time() : $now ) ) {
			return self::error( 'bookalia_fix_expired', __( 'This fix file has expired. Ask Bookalia support for a new one. Nothing was changed.', 'bookalia' ) );
		}

		if ( ! $payload['operations'] || count( $payload['operations'] ) > self::MAX_OPERATIONS ) {
			return self::error( 'bookalia_fix_format', __( 'This fix file has no changes in it, or too many.', 'bookalia' ) );
		}
		$operations = FixRunner::validate( $payload['operations'] );
		if ( is_wp_error( $operations ) ) {
			return $operations;
		}

		$id = preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) ( $payload['id'] ?? '' ) );
		return array(
			'id'         => '' !== $id ? substr( $id, 0, 64 ) : substr( hash( 'sha256', $file['payload'] ), 0, 16 ),
			'title'      => sanitize_text_field( (string) ( $payload['title'] ?? '' ) ),
			'note'       => sanitize_textarea_field( (string) ( $payload['note'] ?? '' ) ),
			'site'       => esc_url_raw( $site ),
			'expires'    => $expires ? gmdate( 'Y-m-d H:i', $expires ) . ' UTC' : '',
			'made'       => sanitize_text_field( (string) ( $payload['made'] ?? '' ) ),
			'operations' => $operations,
		);
	}

	/**
	 * Whether one of the trusted public keys signed this payload.
	 *
	 * @param string $payload   Base64 payload, exactly as in the file.
	 * @param string $signature Base64 signature.
	 * @return bool
	 */
	public static function verify( string $payload, string $signature ): bool {
		if ( ! function_exists( 'sodium_crypto_sign_verify_detached' ) ) {
			return false;
		}
		$sig = base64_decode( $signature, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Signature bytes.
		if ( false === $sig || strlen( $sig ) !== SODIUM_CRYPTO_SIGN_BYTES ) {
			return false;
		}
		foreach ( self::public_keys() as $key ) {
			try {
				if ( sodium_crypto_sign_verify_detached( $sig, $payload, $key ) ) {
					return true;
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return false;
	}

	/**
	 * Trusted public keys, as raw bytes.
	 *
	 * @return string[]
	 */
	public static function public_keys(): array {
		$keys = (array) require dirname( __DIR__, 2 ) . '/config/fix-key.php';
		if ( defined( 'BOOKALIA_FIX_EXTRA_KEY' ) ) {
			// For test sites only: a key set in wp-config.php, which only the server owner can change.
			$keys[] = (string) constant( 'BOOKALIA_FIX_EXTRA_KEY' );
		}

		/**
		 * Public keys (base64) that may sign fix files. Used by tests.
		 *
		 * @param string[] $keys Keys.
		 */
		$keys = (array) apply_filters( 'bookalia_fix_public_keys', $keys );
		$out  = array();
		foreach ( $keys as $key ) {
			$raw = base64_decode( (string) $key, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Key bytes.
			if ( false !== $raw && strlen( $raw ) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES ) {
				$out[] = $raw;
			}
		}
		return $out;
	}

	/**
	 * A site address without the scheme, www and the last slash, for comparing.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	public static function normal_url( string $url ): string {
		$url = strtolower( trim( $url ) );
		$url = (string) preg_replace( '#^[a-z]+://#', '', $url );
		$url = (string) preg_replace( '#^www\.#', '', $url );
		return rtrim( $url, '/' );
	}

	/**
	 * The end time: a Y-m-d date counts until the end of that day (UTC).
	 *
	 * @param string $value Date or date and time.
	 * @return int|false 0 when there is no end date, false when it is not a date.
	 */
	private static function expiry( string $value ) {
		$value = trim( $value );
		if ( '' === $value ) {
			return 0;
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ) {
			$value .= 'T23:59:59Z';
		}
		$time = strtotime( $value );
		return false === $time ? false : (int) $time;
	}

	/**
	 * An error for the REST response.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function error( string $code, string $message ): WP_Error {
		return new WP_Error( $code, $message, array( 'status' => 422 ) );
	}
}
