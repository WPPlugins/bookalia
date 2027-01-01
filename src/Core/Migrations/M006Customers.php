<?php
/**
 * Migration 6: customer groups and more customer details.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds phone_code, phone_key, group_id, photo_id, welcome and source to
 * customers, and the customer_groups table with three starter groups.
 *
 * The phone_key column holds the last 9 digits of the mobile number, so the same person
 * is found with or without the country code or a leading 0.
 */
final class M006Customers implements Migration {

	/**
	 * Groups every new site starts with: name => colour.
	 */
	public const STARTER_GROUPS = array(
		'VIP'       => '#5B4BF5',
		'New'       => '#0E7C86',
		'Corporate' => '#2563EB',
	);

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 6;
	}

	/**
	 * Add the columns and the groups table, then the starter groups.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
		self::add_starter_groups();
	}

	/**
	 * Table definitions: short name => columns. Includes the full customers table.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'customers'       => Schema::columns(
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
				),
				array( 'KEY email (email)', 'KEY phone (phone)', 'KEY phone_key (phone_key)', 'KEY wp_user_id (wp_user_id)', 'KEY group_id (group_id)' )
			),
			'customer_groups' => Schema::columns(
				array(
					"name varchar(191) NOT NULL DEFAULT ''",
					"color varchar(7) NOT NULL DEFAULT ''",
					'sort int(11) NOT NULL DEFAULT 0',
				)
			),
		);
	}

	/**
	 * Tables this migration creates (not the ones it changes).
	 *
	 * @return string[]
	 */
	public static function new_tables(): array {
		return array( 'customer_groups' );
	}

	/**
	 * Add the starter groups when there are none yet.
	 *
	 * @return void
	 */
	private static function add_starter_groups(): void {
		global $wpdb;
		$table = Schema::table( 'customer_groups' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One time set up.
		if ( (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ) > 0 ) {
			return;
		}
		$now  = gmdate( 'Y-m-d H:i:s' );
		$sort = 0;
		foreach ( self::STARTER_GROUPS as $name => $color ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- One time set up.
				$table,
				array(
					'name'       => $name,
					'color'      => $color,
					'sort'       => $sort++,
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
		}
	}
}
