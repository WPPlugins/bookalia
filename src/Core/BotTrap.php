<?php
/**
 * A quiet spam trap for the website forms: no outside service and nothing for people to do.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The website forms send two signs with each booking, quote, sign up, email code and lost
 * password request:
 *
 * - X-Bookalia-Hp: a hidden box people never see. Spam robots fill in every box they find.
 * - X-Bookalia-Ms: how many milliseconds the page was open. People need a few seconds;
 *   robots send at once.
 *
 * A request with a filled hidden box, or sent faster than a person can, is stopped with a
 * short "try again" note. Requests without the signs (other apps using the REST API) are
 * left to the rate limits. Sign in with a password skips the speed check, since password
 * managers fill it in quickly.
 */
final class BotTrap {

	/**
	 * Fewest milliseconds a page is open before a person can send a form.
	 */
	public const MIN_MS = 1500;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'bookalia_public_check', array( self::class, 'check' ), 5, 2 );
	}

	/**
	 * Stop requests that look like a robot.
	 *
	 * @param WP_Error|null $stop   Null to go on.
	 * @param string        $action book, quote, login, code, register or reset.
	 * @return WP_Error|null
	 */
	public static function check( $stop, $action ) {
		if ( is_wp_error( $stop ) ) {
			return $stop;
		}
		$why = self::why( (string) $action, self::header( 'HTTP_X_BOOKALIA_HP' ), self::header( 'HTTP_X_BOOKALIA_MS' ) );
		if ( '' === $why ) {
			return $stop;
		}

		/**
		 * A website request was stopped as spam.
		 *
		 * @param string $action What was tried.
		 * @param string $why    hidden-box or too-fast.
		 */
		do_action( 'bookalia_bot_blocked', (string) $action, $why );
		return new WP_Error( 'bookalia_try_again', __( 'We could not send this. Wait a moment and try again.', 'bookalia' ), array( 'status' => 400 ) );
	}

	/**
	 * Why a request looks like a robot, or an empty string.
	 *
	 * @param string      $action What was tried.
	 * @param string|null $hp     Hidden box value, null when not sent.
	 * @param string|null $ms     Milliseconds the page was open, null when not sent.
	 * @return string
	 */
	public static function why( string $action, ?string $hp, ?string $ms ): string {
		/**
		 * Switch the quiet spam trap off.
		 *
		 * @param bool   $on     On.
		 * @param string $action What was tried.
		 */
		if ( ! apply_filters( 'bookalia_bot_trap', true, $action ) ) {
			return '';
		}
		if ( null !== $hp && '' !== trim( $hp ) ) {
			return 'hidden-box';
		}
		if ( null === $ms || 'login' === $action || ! preg_match( '/^\d{1,12}$/', $ms ) ) {
			return '';
		}

		/**
		 * Fewest milliseconds a page is open before a person can send a form.
		 *
		 * @param int    $min    Milliseconds.
		 * @param string $action What was tried.
		 */
		$min = (int) apply_filters( 'bookalia_bot_trap_min_ms', self::MIN_MS, $action );
		return (int) $ms < $min ? 'too-fast' : '';
	}

	/**
	 * A request header, or null when it was not sent.
	 *
	 * @param string $key $_SERVER key.
	 * @return string|null
	 */
	private static function header( string $key ): ?string {
		if ( ! isset( $_SERVER[ $key ] ) ) {
			return null;
		}
		return substr( sanitize_text_field( wp_unslash( (string) $_SERVER[ $key ] ) ), 0, 200 );
	}
}
