<?php
/**
 * Migration 12: customers can turn reminder emails off in the portal.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds reminders (1 = send reminder emails, the default) to customers.
 */
final class M012CustomerReminders implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 12;
	}

	/**
	 * Add the column.
	 *
	 * @return void
	 */
	public function up(): void {
		$tables              = M010CustomerAddressTags::tables();
		$tables['customers'] = str_replace(
			"tags varchar(500) NOT NULL DEFAULT '',",
			"tags varchar(500) NOT NULL DEFAULT '',\nreminders tinyint(1) NOT NULL DEFAULT 1,",
			$tables['customers']
		);
		Schema::create( $tables );
	}
}
