<?php
/**
 * Migration 18: customers' own devices for app notifications (reminders).
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A versioned migration on Bookalia's own table.

/**
 * Adds push_subscriptions.customer_id. A customer's device has user_id 0 and their customer id.
 */
final class M018PushCustomers implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 18;
	}

	/**
	 * Add the column and its index, once.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;
		$table = Schema::table( 'push_subscriptions' );
		if ( ! Schema::exists( 'push_subscriptions' ) ) {
			Schema::create( M017PushSubscriptions::tables() );
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'customer_id' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN customer_id bigint(20) unsigned NOT NULL DEFAULT 0, ADD KEY customer_id (customer_id)', $table ) );
		}
	}
}
