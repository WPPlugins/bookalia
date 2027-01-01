<?php
/**
 * Migration 4: the rest of the service form.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the reschedule and cancel notice times, and the columns for "More options"
 * and "Its own booking page" (sections 6 and 7 of the service form).
 * Money is in integer cents.
 */
final class M004Services implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 4;
	}

	/**
	 * Add the columns and tables. dbDelta adds missing columns to services.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * Table definitions: short name => columns. Includes the full services table.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'services' => Schema::columns(
				array(
					'category_id bigint(20) unsigned NULL DEFAULT NULL',
					"name varchar(191) NOT NULL DEFAULT ''",
					'description text NULL',
					'photo_id bigint(20) unsigned NULL DEFAULT NULL',
					'price_cents bigint(20) NOT NULL DEFAULT 0',
					'duration_min int(11) NOT NULL DEFAULT 60',
					'buffer_before_min int(11) NOT NULL DEFAULT 0',
					'buffer_after_min int(11) NOT NULL DEFAULT 0',
					'capacity int(11) NOT NULL DEFAULT 1',
					'min_notice_min int(11) NOT NULL DEFAULT 0',
					'reschedule_notice_min int(11) NOT NULL DEFAULT 0',
					'cancel_notice_min int(11) NOT NULL DEFAULT 0',
					'show_online tinyint(1) NOT NULL DEFAULT 1',
					'show_price tinyint(1) NOT NULL DEFAULT 1',
					'available_from date NULL DEFAULT NULL',
					'available_to date NULL DEFAULT NULL',
					'max_per_day int(11) NOT NULL DEFAULT 0',
					'price_min_cents bigint(20) NOT NULL DEFAULT 0',
					'price_max_cents bigint(20) NOT NULL DEFAULT 0',
					"slug varchar(191) NOT NULL DEFAULT ''",
					"status varchar(20) NOT NULL DEFAULT 'active'",
					'sort int(11) NOT NULL DEFAULT 0',
				),
				array( 'KEY category_id (category_id)', 'KEY status (status)', 'KEY slug (slug)' )
			),
		);
	}

	/**
	 * Tables this migration creates (not the ones it changes).
	 *
	 * @return string[]
	 */
	public static function new_tables(): array {
		return array();
	}
}
