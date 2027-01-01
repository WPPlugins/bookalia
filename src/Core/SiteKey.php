<?php
/**
 * Bookalia's own secret for this site.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * One random secret per site, made by Bookalia the first time it is needed and saved in
 * its own option. Every signed link, emailed code and locked value in Bookalia uses it,
 * so the plugin never reads the WordPress login keys and salts.
 *
 * A site owner can keep the secret out of the database by adding
 * define( 'BOOKALIA_SECRET_KEY', '64 or more random characters' ); to wp-config.php.
 */
final class SiteKey {

	public const OPTION = 'bookalia_site_key';

	/**
	 * The secret of each site, kept for this request (site id => secret).
	 *
	 * @var array<int, string>
	 */
	private static array $secrets = array();

	/**
	 * A key for one use, 32 bytes. Each use gets its own key, so a value signed for one
	 * thing never works for another.
	 *
	 * @param string $purpose What the key is for, like "booking-link".
	 * @return string Raw bytes.
	 */
	public static function derive( string $purpose ): string {
		return hash_hmac( 'sha256', 'bookalia|' . $purpose, self::secret(), true );
	}

	/**
	 * Sign a value for one use.
	 *
	 * @param string $purpose What the signature is for.
	 * @param string $data    Value.
	 * @return string 64 hex characters.
	 */
	public static function sign( string $purpose, string $data ): string {
		return hash_hmac( 'sha256', $data, self::derive( $purpose ) );
	}

	/**
	 * A short name for a transient or a file that nobody can guess from what it stands for.
	 *
	 * @param string $purpose What the name is for.
	 * @param string $data    What it stands for, like an email or an IP address.
	 * @param int    $length  Characters, up to 64.
	 * @return string
	 */
	public static function name( string $purpose, string $data, int $length = 32 ): string {
		return substr( self::sign( $purpose, $data ), 0, max( 8, min( 64, $length ) ) );
	}

	/**
	 * The site secret, made the first time.
	 *
	 * @return string
	 */
	private static function secret(): string {
		$site = (int) get_current_blog_id();
		if ( defined( 'BOOKALIA_SECRET_KEY' ) && is_string( BOOKALIA_SECRET_KEY ) && strlen( BOOKALIA_SECRET_KEY ) >= 32 ) {
			// One constant for a whole network still gives every site its own keys.
			return hash_hmac( 'sha256', 'site|' . $site, BOOKALIA_SECRET_KEY );
		}
		if ( isset( self::$secrets[ $site ] ) ) {
			return self::$secrets[ $site ];
		}
		$saved = get_option( self::OPTION, '' );
		if ( ! is_string( $saved ) || ! preg_match( '/^[a-f0-9]{64}$/', $saved ) ) {
			// Two requests can get here at the same moment. The first row wins and the other
			// request reads it back, so both end up with the same secret. With add_option() the
			// later request could overwrite the first.
			global $wpdb;
			if ( ! $wpdb instanceof \wpdb ) {
				add_option( self::OPTION, bin2hex( random_bytes( 32 ) ), '', true );
			} elseif ( false === $saved || '' === $saved ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- INSERT IGNORE keeps the first secret when two requests race; the option cache is cleared right below.
				$wpdb->query( $wpdb->prepare( 'INSERT IGNORE INTO %i (option_name, option_value, autoload) VALUES (%s, %s, %s)', $wpdb->options, self::OPTION, bin2hex( random_bytes( 32 ) ), 'on' ) );
			}
			wp_cache_delete( self::OPTION, 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			$saved = get_option( self::OPTION, '' );
			if ( ! is_string( $saved ) || ! preg_match( '/^[a-f0-9]{64}$/', $saved ) ) {
				// A broken value was saved before: replace it.
				$saved = bin2hex( random_bytes( 32 ) );
				update_option( self::OPTION, $saved, true );
			}
		}
		self::$secrets[ $site ] = $saved;
		return $saved;
	}

	/**
	 * Forget the secrets kept for this request (tests).
	 *
	 * @return void
	 */
	public static function forget(): void {
		self::$secrets = array();
	}
}
