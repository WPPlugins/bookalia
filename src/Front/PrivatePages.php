<?php
/**
 * Safer headers for the website pages that show a person's own details.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

use Bookalia\Front\Pages\Pages;

defined( 'ABSPATH' ) || exit;

/**
 * The booking confirmed, reschedule, cancel, account, log in, register and reset password
 * pages are never shown in search results, never kept by a cache and can not be put inside
 * another site's frame (so nobody can trick a visitor into clicking on them there).
 */
final class PrivatePages {

	/**
	 * Page keys from Pages::definitions().
	 */
	public const KEYS = array( 'booking-confirmed', 'reschedule', 'cancel-booking', 'my-account', 'login', 'register', 'reset-password' );

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'headers' ), 1 );
		add_filter( 'wp_robots', array( self::class, 'robots' ) );
	}

	/**
	 * Whether this request shows one of the private pages.
	 *
	 * @return bool
	 */
	public static function is_private(): bool {
		if ( ! is_singular( 'page' ) ) {
			return false;
		}
		$id    = (int) get_queried_object_id();
		$pages = new Pages();
		foreach ( self::KEYS as $key ) {
			if ( $id > 0 && $pages->page_id( $key ) === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Send the headers.
	 *
	 * @return void
	 */
	public static function headers(): void {
		if ( headers_sent() || ! self::is_private() ) {
			return;
		}
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		header( 'X-Frame-Options: SAMEORIGIN', true );
		header( 'Referrer-Policy: same-origin', true );
	}

	/**
	 * Robots meta tag for the private pages.
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots( $robots ) {
		$robots = (array) $robots;
		if ( self::is_private() ) {
			$robots['noindex']  = true;
			$robots['nofollow'] = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}
}
