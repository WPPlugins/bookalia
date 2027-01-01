<?php
/**
 * Migration 15: per service hours, time steps and website status, and holds while paying.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds to services: step_min (0 uses Booking rules), web_status ('' uses Booking rules) and
 * own_hours (1 when the service has its own weekly hours). Adds service_hours and
 * service_days_off. Adds bookings.hold_until: while a customer pays online, the time is held
 * until then. dbDelta only adds what is missing, so the short table lists are safe.
 */
final class M015ServiceSchedules implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 15;
	}

	/**
	 * Add the columns and tables.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * Table definitions. services and bookings list only the new columns.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'services'         => Schema::columns(
				array(
					'step_min int(11) NOT NULL DEFAULT 0',
					"web_status varchar(20) NOT NULL DEFAULT ''",
					'own_hours tinyint(1) NOT NULL DEFAULT 0',
				),
				array(),
				false
			),
			'service_hours'    => Schema::columns(
				array(
					'service_id bigint(20) unsigned NOT NULL',
					'weekday tinyint(1) NOT NULL DEFAULT 0',
					'start_local time NOT NULL',
					'end_local time NOT NULL',
				),
				array( 'KEY service_id (service_id)' ),
				false
			),
			'service_days_off' => Schema::columns(
				array(
					'service_id bigint(20) unsigned NOT NULL',
					'date_from date NOT NULL',
					'date_to date NOT NULL',
					"note varchar(191) NOT NULL DEFAULT ''",
				),
				array( 'KEY service_dates (service_id,date_from,date_to)' ),
				false
			),
			'bookings'         => Schema::columns(
				array( 'hold_until datetime NULL DEFAULT NULL' ),
				array(),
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
		return array( 'service_hours', 'service_days_off' );
	}
}
