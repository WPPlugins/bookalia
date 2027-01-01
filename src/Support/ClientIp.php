<?php
/**
 * The visitor's IP address, for rate limits and logs.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Uses REMOTE_ADDR. Forwarded headers (CF-Connecting-IP, X-Forwarded-For) are only read
 * when the request comes from a proxy the owner trusts, so a visitor can never pick their
 * own address by sending a header. Trusted proxies are off by default. Add them in
 * wp-config.php, for example:
 *
 * Example: define( 'BOOKALIA_TRUSTED_PROXIES', '173.245.48.0/20, 103.21.244.0/22, 10.0.0.5' );
 *
 * Or use the bookalia_trusted_proxies filter.
 */
final class ClientIp {

	/**
	 * The visitor's IP address. Empty when it is not known.
	 *
	 * @return string
	 */
	public static function get(): string {
		$remote  = self::valid( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '' );
		$ip      = $remote;
		$proxies = self::proxies();
		if ( '' !== $remote && $proxies && self::in_list( $remote, $proxies ) ) {
			$ip = self::forwarded( $proxies, $remote );
		}

		/**
		 * The visitor's IP address used for rate limits and logs.
		 *
		 * @param string $ip     Address.
		 * @param string $remote REMOTE_ADDR.
		 */
		return (string) apply_filters( 'bookalia_client_ip', $ip, $remote );
	}

	/**
	 * Whether an address is in a list of addresses and ranges (CIDR).
	 *
	 * @param string   $ip   Address.
	 * @param string[] $ranges Addresses and ranges.
	 * @return bool
	 */
	public static function in_list( string $ip, array $ranges ): bool {
		$bin = @inet_pton( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bad input returns false.
		if ( false === $bin ) {
			return false;
		}
		foreach ( $ranges as $entry ) {
			$entry = trim( (string) $entry );
			if ( '' === $entry ) {
				continue;
			}
			$bits  = null;
			$range = $entry;
			if ( false !== strpos( $entry, '/' ) ) {
				list( $range, $bits ) = explode( '/', $entry, 2 );
				$bits                 = (int) $bits;
			}
			$net = @inet_pton( trim( $range ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Bad input returns false.
			if ( false === $net || strlen( $net ) !== strlen( $bin ) ) {
				continue;
			}
			$len  = strlen( $bin ) * 8;
			$bits = null === $bits ? $len : max( 0, min( $len, $bits ) );
			$full = intdiv( $bits, 8 );
			if ( substr( $bin, 0, $full ) !== substr( $net, 0, $full ) ) {
				continue;
			}
			$rest = $bits % 8;
			if ( 0 === $rest ) {
				return true;
			}
			$mask = chr( ( 0xff << ( 8 - $rest ) ) & 0xff );
			if ( ( $bin[ $full ] & $mask ) === ( $net[ $full ] & $mask ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The trusted proxies.
	 *
	 * @return string[]
	 */
	private static function proxies(): array {
		$list = defined( 'BOOKALIA_TRUSTED_PROXIES' ) ? (string) constant( 'BOOKALIA_TRUSTED_PROXIES' ) : '';

		/**
		 * Proxies and load balancers whose forwarded headers are trusted. Empty by default.
		 *
		 * @param string[] $proxies Addresses and CIDR ranges.
		 */
		$proxies = apply_filters( 'bookalia_trusted_proxies', array_filter( array_map( 'trim', explode( ',', $list ) ) ) );
		return is_array( $proxies ) ? array_values( array_filter( array_map( 'strval', $proxies ) ) ) : array();
	}

	/**
	 * The address a trusted proxy forwarded.
	 *
	 * @param string[] $proxies Trusted proxies.
	 * @param string   $remote  REMOTE_ADDR.
	 * @return string
	 */
	private static function forwarded( array $proxies, string $remote ): string {
		$cf = self::valid( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) ) : '' );
		if ( '' !== $cf ) {
			return $cf;
		}
		$chain = isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) : '';
		// Read from the right: the first address that is not one of our proxies is the visitor.
		foreach ( array_reverse( explode( ',', $chain ) ) as $hop ) {
			$hop = self::valid( trim( $hop ) );
			if ( '' !== $hop && ! self::in_list( $hop, $proxies ) ) {
				return $hop;
			}
		}
		return $remote;
	}

	/**
	 * A valid IP address, or empty.
	 *
	 * @param string $ip Address.
	 * @return string
	 */
	private static function valid( string $ip ): string {
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}
}
