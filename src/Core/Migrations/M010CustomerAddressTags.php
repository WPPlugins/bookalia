<?php
/**
 * Migration 10: an address and the owner's own tags on each customer.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds address and tags to customers. Tags are saved as ",VIP,Late payer," so one LIKE finds a tag.
 */
final class M010CustomerAddressTags implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 10;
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
			'customers' => Schema::columns(
				array(
					'wp_user_id bigint(20) unsigned NULL DEFAULT NULL',
					"first_name varchar(191) NOT NULL DEFAULT ''",
					"last_name varchar(191) NOT NULL DEFAULT ''",
					"email varchar(191) NOT NULL DEFAULT ''",
					"phone_code varchar(8) NOT NULL DEFAULT ''",
					"phone varchar(50) NOT NULL DEFAULT ''",
					"phone_key varchar(20) NOT NULL DEFAULT ''",
					'birthday date NULL DEFAULT NULL',
					"gender varchar(20) NOT NULL DEFAULT ''",
					'group_id bigint(20) unsigned NULL DEFAULT NULL',
					'photo_id bigint(20) unsigned NULL DEFAULT NULL',
					'note text NULL',
					'health_note text NULL',
					'marketing_ok tinyint(1) NOT NULL DEFAULT 0',
					'welcome tinyint(1) NOT NULL DEFAULT 0',
					"source varchar(20) NOT NULL DEFAULT 'admin'",
					"status varchar(20) NOT NULL DEFAULT 'active'",
					'address text NULL',
					"tags varchar(500) NOT NULL DEFAULT ''",
				),
				array( 'KEY email (email)', 'KEY phone (phone)', 'KEY phone_key (phone_key)', 'KEY wp_user_id (wp_user_id)', 'KEY group_id (group_id)' )
			),
		);
	}
}
