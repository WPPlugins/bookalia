<?php
/**
 * Migration 17: devices that get push notifications.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds push_subscriptions: one row per signed in person and device that turned notifications on,
 * with the browser's push address and keys, the events it wants and when it was last used.
 */
final class M017PushSubscriptions implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 17;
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
			'push_subscriptions' => Schema::columns(
				array(
					'user_id bigint(20) unsigned NOT NULL DEFAULT 0',
					"device varchar(100) NOT NULL DEFAULT ''",
					'endpoint text NOT NULL',
					"endpoint_hash char(64) NOT NULL DEFAULT ''",
					"p256dh varchar(200) NOT NULL DEFAULT ''",
					"auth varchar(64) NOT NULL DEFAULT ''",
					'events text NULL',
					'last_used datetime NULL DEFAULT NULL',
				),
				array( 'UNIQUE KEY endpoint_hash (endpoint_hash)', 'KEY user_id (user_id)' )
			),
		);
	}
}
