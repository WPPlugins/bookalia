<?php
/**
 * Migration 5: staff profile fields, holiday and special day details, one staff member.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

use Bookalia\Staff\StaffRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the fields from the staff form and the shifts drawer to the M001 staff tables.
 * Hours, breaks, holidays and special days stay local wall-clock times.
 * Also adds one staff member when there are none: the owner, whose own
 * hours, breaks and days off decide when people can book.
 */
final class M005Staff implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 5;
	}

	/**
	 * Add the columns and the one staff member. dbDelta adds missing columns to existing tables.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
		( new StaffRepository() )->ensure_default( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), (string) get_option( 'admin_email' ) );
	}

	/**
	 * Full definitions of the tables this migration changes.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'staff'              => Schema::columns(
				array(
					"name varchar(191) NOT NULL DEFAULT ''",
					"first_name varchar(191) NOT NULL DEFAULT ''",
					"last_name varchar(191) NOT NULL DEFAULT ''",
					"email varchar(191) NOT NULL DEFAULT ''",
					"phone_code varchar(8) NOT NULL DEFAULT ''",
					"phone varchar(50) NOT NULL DEFAULT ''",
					"role_title varchar(191) NOT NULL DEFAULT ''",
					"color varchar(7) NOT NULL DEFAULT ''",
					'custom_hours tinyint(1) NOT NULL DEFAULT 0',
					'max_per_day int(11) NOT NULL DEFAULT 0',
				),
				array( 'KEY email (email)' )
			),
			'staff_days_off'     => Schema::columns(
				array(
					'staff_id bigint(20) unsigned NOT NULL',
					'date_from date NOT NULL',
					'date_to date NOT NULL',
					"note varchar(191) NOT NULL DEFAULT ''",
					'repeat_yearly tinyint(1) NOT NULL DEFAULT 0',
				),
				array( 'KEY staff_dates (staff_id,date_from,date_to)' )
			),
			'staff_special_days' => Schema::columns(
				array(
					'staff_id bigint(20) unsigned NOT NULL',
					'date date NOT NULL',
					'date_to date NULL DEFAULT NULL',
					'start_local time NULL DEFAULT NULL',
					'end_local time NULL DEFAULT NULL',
					'break_start_local time NULL DEFAULT NULL',
					'break_end_local time NULL DEFAULT NULL',
					'service_ids text NULL',
					'is_off tinyint(1) NOT NULL DEFAULT 0',
				),
				array( 'KEY staff_date (staff_id,date)' )
			),
		);
	}

	/**
	 * Columns this migration adds, by table. Used by tests.
	 *
	 * @return array<string, string[]>
	 */
	public static function new_columns(): array {
		return array(
			'staff'              => array( 'first_name', 'last_name', 'phone_code', 'custom_hours' ),
			'staff_days_off'     => array( 'repeat_yearly' ),
			'staff_special_days' => array( 'date_to', 'break_start_local', 'break_end_local', 'service_ids' ),
		);
	}
}
