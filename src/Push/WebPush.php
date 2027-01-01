<?php
/**
 * A small Web Push sender: the payload is encrypted for the device (RFC 8291, aes128gcm) and
 * the request is signed with the site's own VAPID key (RFC 8292, ES256). Only PHP's openssl.
 *
 * @package Bookalia
 */

namespace Bookalia\Push;

defined( 'ABSPATH' ) || exit;

/**
 * Pure helpers (encrypt, sign) plus send(), which posts one message to one browser push service.
 */
final class WebPush {

	/**
	 * DER header of a P-256 public key (SubjectPublicKeyInfo) before the 65 key bytes.
	 */
	private const P256_SPKI = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

	/**
	 * Record size written in the aes128gcm header.
	 */
	private const RECORD_SIZE = 4096;

	/**
	 * URL safe base64 without padding.
	 *
	 * @param string $bin Bytes.
	 * @return string
	 */
	public static function b64url( string $bin ): string {
		return rtrim( strtr( base64_encode( $bin ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Web Push needs base64url.
	}

	/**
	 * Decode URL safe base64 (with or without padding).
	 *
	 * @param string $text Text.
	 * @return string Empty when it is not valid.
	 */
	public static function b64url_decode( string $text ): string {
		$text = strtr( trim( $text ), '-_', '+/' );
		$pad  = strlen( $text ) % 4;
		if ( $pad ) {
			$text .= str_repeat( '=', 4 - $pad );
		}
		$bin = base64_decode( $text, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Web Push needs base64url.
		return false === $bin ? '' : $bin;
	}

	/**
	 * A new P-256 key pair.
	 *
	 * @return array{private: string, public: string}|null PEM private key and the raw 65 byte public key.
	 */
	public static function new_keys(): ?array {
		if ( ! function_exists( 'openssl_pkey_new' ) ) {
			return null;
		}
		$key = openssl_pkey_new(
			array(
				'private_key_type' => OPENSSL_KEYTYPE_EC,
				'curve_name'       => 'prime256v1',
			)
		);
		if ( ! $key || ! openssl_pkey_export( $key, $pem ) ) {
			return null;
		}
		$public = self::raw_public( $key );
		return '' === $public ? null : array(
			'private' => (string) $pem,
			'public'  => $public,
		);
	}

	/**
	 * The raw public point (0x04, x, y) of an EC key.
	 *
	 * @param \OpenSSLAsymmetricKey|string $key Key or PEM.
	 * @return string 65 bytes, or empty.
	 */
	public static function raw_public( $key ): string {
		if ( is_string( $key ) ) {
			$key = openssl_pkey_get_private( $key );
		}
		$details = $key ? openssl_pkey_get_details( $key ) : false;
		if ( ! is_array( $details ) || empty( $details['ec']['x'] ) || empty( $details['ec']['y'] ) ) {
			return '';
		}
		return "\x04" . str_pad( $details['ec']['x'], 32, "\0", STR_PAD_LEFT ) . str_pad( $details['ec']['y'], 32, "\0", STR_PAD_LEFT );
	}

	/**
	 * A public key object from the raw 65 byte point the browser gives.
	 *
	 * @param string $raw Raw point.
	 * @return \OpenSSLAsymmetricKey|null
	 */
	public static function public_key( string $raw ) {
		if ( 65 !== strlen( $raw ) || "\x04" !== $raw[0] ) {
			return null;
		}
		$pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( hex2bin( self::P256_SPKI ) . $raw ), 64, "\n" ) . "-----END PUBLIC KEY-----\n"; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PEM format.
		$key = openssl_pkey_get_public( $pem );
		return $key ? $key : null;
	}

	/**
	 * Encrypt a message for one device (RFC 8291, aes128gcm content coding).
	 *
	 * @param string     $payload   The message (JSON).
	 * @param string     $ua_public The device's p256dh key (raw 65 bytes).
	 * @param string     $auth      The device's auth secret (raw 16 bytes).
	 * @param array|null $local     For tests only: a fixed key pair (private PEM, public raw).
	 * @param string     $salt      For tests only: a fixed 16 byte salt.
	 * @return string|null The body to post, or null when the keys are not valid.
	 */
	public static function encrypt( string $payload, string $ua_public, string $auth, ?array $local = null, string $salt = '' ): ?string {
		$peer = self::public_key( $ua_public );
		if ( ! $peer || 16 !== strlen( $auth ) ) {
			return null;
		}
		$local = $local ? $local : self::new_keys();
		if ( ! $local ) {
			return null;
		}
		$private = openssl_pkey_get_private( $local['private'] );
		$secret  = $private ? openssl_pkey_derive( $peer, $private, 32 ) : false;
		if ( ! is_string( $secret ) || '' === $secret ) {
			return null;
		}
		$secret = str_pad( $secret, 32, "\0", STR_PAD_LEFT );
		$salt   = 16 === strlen( $salt ) ? $salt : random_bytes( 16 );

		$ikm   = hash_hkdf( 'sha256', $secret, 32, "WebPush: info\0" . $ua_public . $local['public'], $auth );
		$cek   = hash_hkdf( 'sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt );
		$nonce = hash_hkdf( 'sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt );

		$tag    = '';
		$cipher = openssl_encrypt( $payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16 );
		if ( false === $cipher ) {
			return null;
		}
		return $salt . pack( 'N', self::RECORD_SIZE ) . chr( 65 ) . $local['public'] . $cipher . $tag;
	}

	/**
	 * Turn an openssl DER signature into the 64 byte r and s form JWT needs.
	 *
	 * @param string $der DER signature.
	 * @return string Empty when it is not valid.
	 */
	public static function der_to_raw( string $der ): string {
		$pos = 0;
		$len = strlen( $der );
		if ( $len < 8 || "\x30" !== $der[0] ) {
			return '';
		}
		$pos = ( ord( $der[1] ) & 0x80 ) ? 2 + ( ord( $der[1] ) & 0x7f ) : 2;
		$out = '';
		for ( $i = 0; $i < 2; $i++ ) {
			if ( $pos + 2 > $len || "\x02" !== $der[ $pos ] ) {
				return '';
			}
			$n    = ord( $der[ $pos + 1 ] );
			$part = ltrim( substr( $der, $pos + 2, $n ), "\0" );
			if ( strlen( $part ) > 32 ) {
				return '';
			}
			$out .= str_pad( $part, 32, "\0", STR_PAD_LEFT );
			$pos += 2 + $n;
		}
		return $out;
	}

	/**
	 * A VAPID token (JWT signed with ES256) for one push service.
	 *
	 * @param string $endpoint Push address.
	 * @param string $private_key  VAPID private key (PEM).
	 * @param string $subject  Contact (an https address or mailto:).
	 * @param int    $now      Unix time.
	 * @return string Empty when signing failed.
	 */
	public static function jwt( string $endpoint, string $private_key, string $subject, int $now ): string {
		$parts = wp_parse_url( $endpoint );
		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$aud   = $parts['scheme'] . '://' . $parts['host'] . ( empty( $parts['port'] ) ? '' : ':' . $parts['port'] );
		$head  = self::b64url(
			(string) wp_json_encode(
				array(
					'typ' => 'JWT',
					'alg' => 'ES256',
				)
			)
		);
		$body  = self::b64url(
			(string) wp_json_encode(
				array(
					'aud' => $aud,
					'exp' => $now + 12 * HOUR_IN_SECONDS,
					'sub' => $subject,
				),
				JSON_UNESCAPED_SLASHES
			)
		);
		$input = $head . '.' . $body;
		$key   = openssl_pkey_get_private( $private_key );
		if ( ! $key || ! openssl_sign( $input, $der, $key, OPENSSL_ALGO_SHA256 ) ) {
			return '';
		}
		$raw = self::der_to_raw( (string) $der );
		return '' === $raw ? '' : $input . '.' . self::b64url( $raw );
	}

	/**
	 * Post one message to one device's push service.
	 *
	 * @param array  $sub     Subscription: endpoint, p256dh, auth (base64url).
	 * @param string $payload Message JSON.
	 * @param array  $vapid   private (PEM), public (raw), subject.
	 * @param int    $ttl     Seconds the push service may keep it.
	 * @param string $urgency very-low, low, normal or high.
	 * @return int HTTP status, 0 when it could not be sent.
	 */
	public static function send( array $sub, string $payload, array $vapid, int $ttl = 86400, string $urgency = 'normal' ): int {
		$endpoint = (string) ( $sub['endpoint'] ?? '' );
		if ( ! Subscriptions::endpoint_ok( $endpoint ) ) {
			return 0;
		}
		$body = self::encrypt( $payload, self::b64url_decode( (string) ( $sub['p256dh'] ?? '' ) ), self::b64url_decode( (string) ( $sub['auth'] ?? '' ) ) );
		$jwt  = self::jwt( $endpoint, (string) $vapid['private'], (string) $vapid['subject'], time() );
		if ( null === $body || '' === $jwt ) {
			return 0;
		}
		$response = wp_safe_remote_post(
			$endpoint,
			array(
				'user-agent'  => 'Bookalia WordPress plugin',
				'timeout'     => 10,
				'redirection' => 0,
				'headers'     => array(
					'Content-Type'     => 'application/octet-stream',
					'Content-Encoding' => 'aes128gcm',
					'TTL'              => (string) max( 0, $ttl ),
					'Urgency'          => in_array( $urgency, array( 'very-low', 'low', 'normal', 'high' ), true ) ? $urgency : 'normal',
					'Authorization'    => 'vapid t=' . $jwt . ', k=' . self::b64url( (string) $vapid['public'] ),
				),
				'body'        => $body,
			)
		);
		return is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
	}
}
