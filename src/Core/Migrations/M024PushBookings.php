<?php
/**
 * Migration 24: a device turned on from a booking link hears about that one booking only.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A versioned migration on Bookalia's own table.

/**
 * Adds push_subscriptions.booking_id. 0 means every booking of the customer (signed in);
 * a booking id means only that booking (turned on from its private link).
 */
final class M024PushBookings implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 24;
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
			return;
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'booking_id' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN booking_id bigint(20) unsigned NOT NULL DEFAULT 0, ADD KEY booking_id (booking_id)', $table ) );
		}
	}
}
