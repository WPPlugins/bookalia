<?php
/**
 * Migration 14: service categories can have a parent (one level of subcategories).
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A versioned migration on Bookalia's own table.

/**
 * Adds parent_id (0 = a main category) to categories.
 */
final class M014CategoryParents implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 14;
	}

	/**
	 * Add the column and its index, once.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;
		$table = Schema::table( 'categories' );
		$has   = $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'parent_id' ) );
		if ( ! $has ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN parent_id bigint(20) unsigned NOT NULL DEFAULT 0 AFTER id, ADD KEY parent_id (parent_id)', $table ) );
		}
	}
}
