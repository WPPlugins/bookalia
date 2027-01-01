<?php
/**
 * The site's own VAPID key pair for Web Push.
 *
 * @package Bookalia
 */

namespace Bookalia\Push;

defined( 'ABSPATH' ) || exit;

/**
 * Made on this site the first time someone turns on notifications. The private key is saved
 * encrypted with Bookalia's own site secret, never shown and never sent anywhere.
 * Only the public key goes to the browser.
 */
final class Keys {

	public const OPTION = 'bookalia_push_vapid';

	/**
	 * The key pair, made when missing.
	 *
	 * @return array{private: string, public: string, subject: string}|null Null when this server cannot make keys.
	 */
	public static function get(): ?array {
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && ! empty( $saved['public'] ) && ! empty( $saved['private'] ) ) {
			$private = self::unlock( (string) $saved['private'] );
			$public  = WebPush::b64url_decode( (string) $saved['public'] );
			if ( '' === $private ) {
				// Saved by Bookalia 0.9.10 or older with its older key: an add-on that still knows that key may
				// open it once. It is then saved again with today's key, so devices stay signed up.
				$private = \Bookalia\Core\Secret::open_old( 'push', (string) $saved['private'] );
				if ( '' !== $private && WebPush::raw_public( $private ) === $public ) {
					$saved['private'] = self::lock( $private );
					update_option( self::OPTION, $saved, false );
				}
			}
			if ( '' !== $private && WebPush::raw_public( $private ) === $public ) {
				return array(
					'private' => $private,
					'public'  => $public,
					'subject' => self::subject(),
				);
			}
			// The site secret changed, so the old key cannot be read. Devices signed up with
			// it would refuse new messages, so they have to turn notifications on again.
			Subscriptions::delete_all();
		}
		$keys = WebPush::new_keys();
		if ( ! $keys ) {
			return null;
		}
		update_option(
			self::OPTION,
			array(
				'public'  => WebPush::b64url( $keys['public'] ),
				'private' => self::lock( $keys['private'] ),
			),
			false
		);
		return array(
			'private' => $keys['private'],
			'public'  => $keys['public'],
			'subject' => self::subject(),
		);
	}

	/**
	 * The public key for the browser, base64url.
	 *
	 * @return string Empty when this server cannot make keys.
	 */
	public static function public_key(): string {
		$keys = self::get();
		return $keys ? WebPush::b64url( $keys['public'] ) : '';
	}

	/**
	 * The public key from the database without opening the private key (for every website page).
	 * Makes the keys the first time.
	 *
	 * @return string
	 */
	public static function public_key_saved(): string {
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && ! empty( $saved['public'] ) && ! empty( $saved['private'] ) ) {
			return (string) $saved['public'];
		}
		return self::public_key();
	}

	/**
	 * The contact sent with each message: the site address (Apple needs one).
	 *
	 * @return string
	 */
	private static function subject(): string {
		/**
		 * Filter the VAPID contact, an https address or mailto: address.
		 *
		 * @param string $subject Contact.
		 */
		return (string) apply_filters( 'bookalia_push_subject', home_url( '/', 'https' ) );
	}

	/**
	 * The secret used to lock the private key.
	 *
	 * @return string 32 bytes.
	 */
	private static function secret(): string {
		return \Bookalia\Core\SiteKey::derive( 'push' );
	}

	/**
	 * Encrypt the private key for the database.
	 *
	 * @param string $pem Private key.
	 * @return string
	 */
	public static function lock( string $pem ): string {
		$iv     = random_bytes( 12 );
		$tag    = '';
		$cipher = openssl_encrypt( $pem, 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, $iv, $tag );
		return false === $cipher ? '' : WebPush::b64url( $iv . $tag . $cipher );
	}

	/**
	 * Decrypt the private key.
	 *
	 * @param string $locked Saved text.
	 * @return string Empty when it cannot be read.
	 */
	public static function unlock( string $locked ): string {
		$bin = WebPush::b64url_decode( $locked );
		if ( strlen( $bin ) < 29 ) {
			return '';
		}
		$plain = openssl_decrypt( substr( $bin, 28 ), 'aes-256-gcm', self::secret(), OPENSSL_RAW_DATA, substr( $bin, 0, 12 ), substr( $bin, 12, 16 ) );
		return false === $plain ? '' : $plain;
	}
}
