<?php
/**
 * Migration 7: booking payment status and the additional amount.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds pay_status (unpaid, paid, venue) and extra_cents (the "Additional amount" in the
 * New booking drawer) to the bookings table. dbDelta adds missing columns to the M001 table.
 */
final class M007Bookings implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 7;
	}

	/**
	 * Add the columns.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * The full bookings table.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'bookings' => Schema::columns(
				array(
					"code varchar(20) NOT NULL DEFAULT ''",
					'customer_id bigint(20) unsigned NULL DEFAULT NULL',
					'location_id bigint(20) unsigned NULL DEFAULT NULL',
					"status varchar(30) NOT NULL DEFAULT 'pending'",
					'start_utc datetime NOT NULL',
					'end_utc datetime NOT NULL',
					"timezone varchar(64) NOT NULL DEFAULT 'UTC'",
					'total_cents bigint(20) NOT NULL DEFAULT 0',
					'paid_cents bigint(20) NOT NULL DEFAULT 0',
					'extra_cents bigint(20) NOT NULL DEFAULT 0',
					"pay_status varchar(20) NOT NULL DEFAULT 'unpaid'",
					"currency char(3) NOT NULL DEFAULT 'USD'",
					"source varchar(20) NOT NULL DEFAULT 'admin'",
					'private_note text NULL',
					'customer_note text NULL',
					"manage_token_hash varchar(64) NOT NULL DEFAULT ''",
				),
				array( 'UNIQUE KEY code (code)', 'KEY customer_id (customer_id)', 'KEY status_start (status,start_utc)', 'KEY start_utc (start_utc)' )
			),
		);
	}

	/**
	 * Columns this migration adds, for tests.
	 *
	 * @return array<string, string[]>
	 */
	public static function new_columns(): array {
		return array( 'bookings' => array( 'extra_cents', 'pay_status' ) );
	}
}
