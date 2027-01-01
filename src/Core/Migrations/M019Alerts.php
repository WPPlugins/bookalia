<?php
/**
 * Migration 19: live pop-up alerts in the admin.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds alerts: one row per thing that happened (a new booking, a moved or cancelled booking,
 * and from an add-on a gift card, membership or package bought). The admin app polls it for
 * the pop-up alerts.
 */
final class M019Alerts implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 19;
	}

	/**
	 * Create the table.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * Table definitions.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'alerts' => Schema::columns(
				array(
					"type varchar(40) NOT NULL DEFAULT ''",
					'booking_id bigint(20) unsigned NOT NULL DEFAULT 0',
					'staff_id bigint(20) unsigned NOT NULL DEFAULT 0',
					'customer_id bigint(20) unsigned NOT NULL DEFAULT 0',
					'object_id bigint(20) unsigned NOT NULL DEFAULT 0',
					'user_id bigint(20) unsigned NOT NULL DEFAULT 0',
					'data longtext NULL',
				),
				array( 'KEY created_at (created_at)', 'KEY staff_id (staff_id)', 'KEY booking_id (booking_id)' )
			),
		);
	}
}
