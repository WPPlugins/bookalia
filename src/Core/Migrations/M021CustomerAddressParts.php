<?php
/**
 * Migration 21: the parts of a customer's address (street, suburb, city and so on).
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A versioned migration on Bookalia's own table.

/**
 * Adds customers.address_parts (JSON). customers.address keeps the whole address as text, so
 * invoices, visits at the customer's address and exports keep working as before.
 */
final class M021CustomerAddressParts implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 21;
	}

	/**
	 * Add the column, once.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;
		$table = Schema::table( 'customers' );
		if ( ! Schema::exists( 'customers' ) ) {
			return;
		}
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'address_parts' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN address_parts text NULL AFTER address', $table ) );
		}
	}
}
