<?php
/**
 * Migration 16: customer profile answers and the IP address of website bookings.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- A versioned migration on Bookalia's own tables.

/**
 * Adds customers.profile (JSON answers to the owner's profile fields) and bookings.ip.
 * Version 15 belongs to another group of steps, so this is 16.
 */
final class M016CustomerProfileIp implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 16;
	}

	/**
	 * Add the columns, once.
	 *
	 * @return void
	 */
	public function up(): void {
		global $wpdb;
		$customers = Schema::table( 'customers' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $customers, 'profile' ) ) ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN profile longtext NULL', $customers ) );
		}
		$bookings = Schema::table( 'bookings' );
		if ( ! $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $bookings, 'ip' ) ) ) {
			$wpdb->query( $wpdb->prepare( "ALTER TABLE %i ADD COLUMN ip varchar(45) NOT NULL DEFAULT ''", $bookings ) );
		}
	}
}
