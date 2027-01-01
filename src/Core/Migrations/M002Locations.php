<?php
/**
 * Migration 2: more details for the business address, and opening hours.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds description, phone_code and photo_id to locations, and the table location_hours.
 * Hours are local times.
 */
final class M002Locations implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 2;
	}

	/**
	 * Add the columns and tables. dbDelta adds missing columns to locations.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * Table definitions: short name => columns. Includes the full locations table.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'locations'      => Schema::columns(
				array(
					"name varchar(191) NOT NULL DEFAULT ''",
					'address text NULL',
					'description text NULL',
					"phone_code varchar(8) NOT NULL DEFAULT ''",
					"phone varchar(50) NOT NULL DEFAULT ''",
					"email varchar(191) NOT NULL DEFAULT ''",
					"timezone varchar(64) NOT NULL DEFAULT 'UTC'",
					'photo_id bigint(20) unsigned NULL DEFAULT NULL',
					"status varchar(20) NOT NULL DEFAULT 'active'",
					'sort int(11) NOT NULL DEFAULT 0',
				),
				array( 'KEY status (status)' )
			),
			'location_hours' => Schema::columns(
				array(
					'location_id bigint(20) unsigned NOT NULL',
					'weekday tinyint(1) NOT NULL',
					'start_local time NOT NULL',
					'end_local time NOT NULL',
				),
				array( 'KEY location_day (location_id,weekday)' ),
				false
			),
		);
	}

	/**
	 * Tables this migration creates (not the ones it changes).
	 *
	 * @return string[]
	 */
	public static function new_tables(): array {
		return array( 'location_hours' );
	}
}
