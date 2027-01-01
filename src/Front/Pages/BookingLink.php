<?php
/**
 * Private links that let a guest see, move or cancel one booking.
 *
 * @package Bookalia
 */

namespace Bookalia\Front\Pages;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A link is the booking ID plus a long random token. The table of
 * bookings only holds a hash of the token, never the link itself. A link stops opening
 * its booking 60 days after the booking ends (filter bookalia_booking_link_days).
 */
final class BookingLink {

	/**
	 * Token length in characters (32 random bytes as hex).
	 */
	public const TOKEN_LENGTH = 64;

	/**
	 * Saved in place of a hash when a booking's links are turned off, so they stay off.
	 */
	public const REVOKED = 'revoked';

	/**
	 * Days after the booking's end that its link keeps working (see days()).
	 */
	public const DAYS = 60;

	/**
	 * Link type => page key.
	 */
	public const PAGES = array(
		'confirmed'  => 'booking-confirmed',
		'reschedule' => 'reschedule',
		'cancel'     => 'cancel-booking',
	);

	/**
	 * Pages service.
	 *
	 * @var Pages|null
	 */
	private ?Pages $pages;

	/**
	 * Set up.
	 *
	 * @param Pages|null $pages Pages service, for tests.
	 */
	public function __construct( ?Pages $pages = null ) {
		$this->pages = $pages;
	}

	/**
	 * Make a new random token.
	 *
	 * @return string
	 */
	public static function new_token(): string {
		return bin2hex( random_bytes( self::TOKEN_LENGTH / 2 ) );
	}

	/**
	 * The hash that is saved for a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	public static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}

	/**
	 * Whether a token matches a saved hash. Takes the same time for every wrong token.
	 *
	 * @param string $saved_hash Hash from the database.
	 * @param string $token      Token from the link.
	 * @return bool
	 */
	public static function matches( string $saved_hash, string $token ): bool {
		if ( '' === $saved_hash || self::TOKEN_LENGTH !== strlen( $token ) || ! ctype_xdigit( $token ) ) {
			return false;
		}
		return hash_equals( $saved_hash, self::hash( strtolower( $token ) ) );
	}

	/**
	 * Give a booking a new token. Old links for it stop working.
	 *
	 * @param int $booking_id Booking ID.
	 * @return string The token, to put in the link. Empty when the booking does not exist.
	 */
	public function issue( int $booking_id ): string {
		$token = self::new_token();
		return $this->save_hash( $booking_id, self::hash( $token ) ) ? $token : '';
	}

	/**
	 * The token for a booking's links in emails and on the done screen.
	 *
	 * It is made from the booking and Bookalia's own site secret (SiteKey), so it can be made
	 * again for a reminder days later without saving it in plain text. Only its hash is stored.
	 *
	 * @param int $booking_id Booking ID.
	 * @return string The token. Empty when the booking does not exist.
	 */
	public function token( int $booking_id ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live check of a secret, never cached.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT created_at, manage_token_hash FROM %i WHERE id = %d', Schema::table( 'bookings' ), $booking_id ), ARRAY_A );
		if ( ! $row || self::REVOKED === (string) $row['manage_token_hash'] ) {
			// No booking, or its links were turned off: they stay off.
			return '';
		}
		$token = substr( \Bookalia\Core\SiteKey::sign( 'booking-link', $booking_id . '|' . (string) $row['created_at'] ), 0, self::TOKEN_LENGTH );
		$token = str_pad( $token, self::TOKEN_LENGTH, '0' );
		if ( ! self::matches( (string) $row['manage_token_hash'], $token ) ) {
			$this->save_hash( $booking_id, self::hash( $token ) );
		}
		return $token;
	}

	/**
	 * Turn off every link for a booking.
	 *
	 * @param int $booking_id Booking ID.
	 * @return bool
	 */
	public function revoke( int $booking_id ): bool {
		return $this->save_hash( $booking_id, self::REVOKED );
	}

	/**
	 * How many days after a booking ends its link stops opening it.
	 *
	 * @return int Days, at least 1.
	 */
	public static function days(): int {
		/**
		 * How many days after a booking ends its private link (in emails and on the done screen)
		 * stops opening it. Signed in customers still open their own bookings from their account.
		 *
		 * @param int $days Days. Default 60.
		 */
		return max( 1, (int) apply_filters( 'bookalia_booking_link_days', self::DAYS ) );
	}

	/**
	 * Whether a token opens this booking: it matches, and the booking ended less than days()
	 * ago.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $token      Token from the link.
	 * @param bool   $fresh      Also check the link has not run out. False only for callers that
	 *                           proved in another way that the booking is the person's own.
	 * @return bool
	 */
	public function verify( int $booking_id, string $token, bool $fresh = true ): bool {
		if ( $booking_id <= 0 ) {
			return false;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live check of a secret, never cached.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT manage_token_hash, end_utc FROM %i WHERE id = %d', Schema::table( 'bookings' ), $booking_id ), ARRAY_A );
		if ( ! $row || ! self::matches( (string) $row['manage_token_hash'], $token ) ) {
			return false;
		}
		return ! $fresh || ! self::ran_out( (string) $row['end_utc'] );
	}

	/**
	 * Whether a link for a booking that ends at this time has run out.
	 *
	 * @param string $end_utc Booking end, UTC (Y-m-d H:i:s).
	 * @return bool
	 */
	public static function ran_out( string $end_utc ): bool {
		$end = '' !== $end_utc ? strtotime( $end_utc . ' UTC' ) : false;
		return false !== $end && $end + self::days() * DAY_IN_SECONDS < time();
	}

	/**
	 * The private link for a booking.
	 *
	 * @param string $type       confirmed, reschedule or cancel.
	 * @param int    $booking_id Booking ID.
	 * @param string $token      Token from issue().
	 * @return string Empty when the type is unknown or the page is missing.
	 */
	public function url( string $type, int $booking_id, string $token ): string {
		if ( ! isset( self::PAGES[ $type ] ) ) {
			return '';
		}
		$base = $this->pages()->url( self::PAGES[ $type ] );
		if ( '' === $base ) {
			return '';
		}
		return add_query_arg(
			array(
				'booking' => $booking_id,
				'token'   => rawurlencode( $token ),
			),
			$base
		);
	}

	/**
	 * The booking the current link opens.
	 *
	 * The token itself is the proof, so there is no nonce here.
	 *
	 * @return int Booking ID, or 0 when the link is missing or wrong.
	 */
	public function from_request(): int {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The secret token is the check.
		$booking_id = isset( $_GET['booking'] ) ? absint( wp_unslash( $_GET['booking'] ) ) : 0;
		$token      = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		return $this->verify( $booking_id, $token ) ? $booking_id : 0;
	}

	/**
	 * Save a token hash on a booking.
	 *
	 * @param int    $booking_id Booking ID.
	 * @param string $hash       Hash, or empty to turn links off.
	 * @return bool False when the booking does not exist.
	 */
	private function save_hash( int $booking_id, string $hash ): bool {
		if ( $booking_id <= 0 ) {
			return false;
		}
		global $wpdb;
		$table = Schema::table( 'bookings' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$exists = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $table, $booking_id ) );
		if ( ! $exists ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$wpdb->update(
			$table,
			array(
				'manage_token_hash' => $hash,
				'updated_at'        => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $booking_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		return true;
	}

	/**
	 * The pages service.
	 *
	 * @return Pages
	 */
	private function pages(): Pages {
		if ( null === $this->pages ) {
			$this->pages = new Pages();
		}
		return $this->pages;
	}
}
