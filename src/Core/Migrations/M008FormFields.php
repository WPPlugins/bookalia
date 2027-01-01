<?php
/**
 * Migration 8: booking form questions and the answers on each booking.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds slug and help to the M001 form_fields table, and answers (JSON) to bookings.
 */
final class M008FormFields implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 8;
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
	 * Full table definitions.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'form_fields' => Schema::columns(
				array(
					"label varchar(191) NOT NULL DEFAULT ''",
					"slug varchar(64) NOT NULL DEFAULT ''",
					"type varchar(20) NOT NULL DEFAULT 'text'",
					"help varchar(255) NOT NULL DEFAULT ''",
					'options longtext NULL',
					'required tinyint(1) NOT NULL DEFAULT 0',
					'sort int(11) NOT NULL DEFAULT 0',
					"status varchar(20) NOT NULL DEFAULT 'active'",
				)
			),
			'bookings'    => Schema::columns(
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
					'answers longtext NULL',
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
		return array(
			'form_fields' => array( 'slug', 'help' ),
			'bookings'    => array( 'answers' ),
		);
	}
}
