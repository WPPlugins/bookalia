<?php
/**
 * The log of messages sent.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, values are prepared.

/**
 * Every booking email is written here with its result. Scheduled messages (reminders, thank
 * you, time to book again) go once per booking and person. A failed email tries again in
 * 15 minutes, up to 3 tries, in the background. Rows older than 90 days are removed.
 */
final class MessageLog {

	public const RETRY_HOOK = 'bookalia_retry_message';

	public const MAX_TRIES = 3;

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::RETRY_HOOK, array( self::class, 'retry' ), 10, 3 );
	}

	/**
	 * Remove messages older than 90 days, once a day when a new one is written.
	 *
	 * @return void
	 */
	private static function forget_old(): void {
		if ( self::ready() && ! get_transient( 'bookalia_message_log_clean' ) ) {
			global $wpdb;
			set_transient( 'bookalia_message_log_clean', 1, DAY_IN_SECONDS );
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', Schema::table( 'message_log' ), gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ) ) );
		}
	}

	/**
	 * Whether this message must not go again.
	 *
	 * @param string $event      Event key.
	 * @param int    $booking_id Booking.
	 * @param string $who        customer, staff or admin.
	 * @return bool
	 */
	public static function already( string $event, int $booking_id, string $who ): bool {
		if ( ! self::ready() ) {
			return false;
		}
		$events = Templates::events();
		if ( 'scheduled' !== ( $events[ $event ]['group'] ?? '' ) ) {
			return false;
		}
		global $wpdb;
		$table = Schema::table( 'message_log' );
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE booking_id = %d AND event = %s AND who = %s AND status = 'sent' LIMIT 1", $table, $booking_id, $event, $who ) );
	}

	/**
	 * The booking has a new time: reminders that went out for the old time may go again.
	 *
	 * @param int $booking_id Booking.
	 * @return void
	 */
	public static function again( int $booking_id ): void {
		if ( ! self::ready() ) {
			return;
		}
		global $wpdb;
		foreach ( Templates::events() as $event => $e ) {
			if ( 'scheduled' === ( $e['group'] ?? '' ) ) {
				$wpdb->update(
					Schema::table( 'message_log' ),
					array( 'status' => 'sent_old' ),
					array(
						'booking_id' => $booking_id,
						'event'      => $event,
						'status'     => 'sent',
					)
				);
			}
		}
	}

	/**
	 * Write the result of one message, and plan a retry when it failed.
	 *
	 * @param string $event      Event key.
	 * @param int    $booking_id Booking.
	 * @param string $who        Who it was for.
	 * @param string $to         Address.
	 * @param bool   $ok         Whether it went.
	 * @param bool   $retry      Try a failed one again later (booking messages only).
	 * @return void
	 */
	public static function record( string $event, int $booking_id, string $who, string $to, bool $ok, bool $retry = true ): void {
		if ( ! self::ready() ) {
			return;
		}
		global $wpdb;
		self::forget_old();
		$table = Schema::table( 'message_log' );
		$now   = current_time( 'mysql', true );
		// Messages that are not tried again (like account emails) always get their own row.
		$row = ! $retry ? null : $wpdb->get_row( $wpdb->prepare( "SELECT id, tries FROM %i WHERE booking_id = %d AND event = %s AND who = %s AND status = 'failed' AND tries < %d ORDER BY id DESC LIMIT 1", $table, $booking_id, $event, $who, self::MAX_TRIES ), ARRAY_A );
		if ( $row ) {
			$tries = (int) $row['tries'] + 1;
			$wpdb->update(
				$table,
				array(
					'status'     => $ok ? 'sent' : 'failed',
					'tries'      => $tries,
					'updated_at' => $now,
				),
				array( 'id' => (int) $row['id'] )
			);
		} else {
			$tries = 1;
			$wpdb->insert(
				$table,
				array(
					'event'      => $event,
					'booking_id' => $booking_id,
					'who'        => $who,
					'channel'    => 'email',
					'recipient'  => $to,
					'status'     => $ok ? 'sent' : 'failed',
					'tries'      => 1,
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
		}
		if ( $retry && ! $ok && $tries < self::MAX_TRIES && function_exists( 'as_schedule_single_action' ) ) {
			as_schedule_single_action( time() + 15 * MINUTE_IN_SECONDS, self::RETRY_HOOK, array( $event, $booking_id, $who ), 'bookalia' );
		}
	}

	/**
	 * Try a failed message again (Action Scheduler).
	 *
	 * @param string $event      Event key.
	 * @param int    $booking_id Booking.
	 * @param string $who        Who it is for.
	 * @return void
	 */
	public static function retry( $event, $booking_id, $who ): void {
		$who = (string) $who;
		if ( 'email_check' === (string) $event ) {
			return; // Its code is never saved, so it cannot be sent again. The guest asks for a new one.
		}
		$booking = ( new \Bookalia\Bookings\BookingRepository() )->find( (int) $booking_id );
		// Cancelled or declined while the retry waited: never say after that that it is on.
		if ( in_array( (string) $event, array( 'approved', 'pending', 'moved', 'remind', 'remind2' ), true )
			&& ( ! $booking || in_array( (string) $booking['status'], \Bookalia\Bookings\Statuses::free(), true ) ) ) {
			return;
		}
		Mailer::send_event( (string) $event, (int) $booking_id, array_values( array_diff( Templates::WHO, array( $who ) ) ), false );
	}

	/**
	 * The latest messages for the Notifications page.
	 *
	 * @param int $limit How many.
	 * @return array[]
	 */
	public static function latest( int $limit = 50 ): array {
		if ( ! self::ready() ) {
			return array();
		}
		global $wpdb;
		$table = Schema::table( 'message_log' );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT event, booking_id, who, channel, recipient, status, tries, updated_at FROM %i WHERE created_at >= %s ORDER BY id DESC LIMIT %d', $table, gmdate( 'Y-m-d H:i:s', time() - 90 * DAY_IN_SECONDS ), max( 1, min( 200, $limit ) ) ), ARRAY_A );
		return array_map(
			static function ( array $r ): array {
				$r['booking_id'] = (int) $r['booking_id'];
				$r['tries']      = (int) $r['tries'];
				$r['status']     = 'sent_old' === $r['status'] ? 'sent' : $r['status'];
				return $r;
			},
			(array) $rows
		);
	}

	/**
	 * Whether the table is there (it is made by migration 13).
	 *
	 * @return bool
	 */
	private static function ready(): bool {
		static $ready = null;
		if ( null === $ready ) {
			$ready = Schema::exists( 'message_log' );
		}
		return $ready;
	}
}
