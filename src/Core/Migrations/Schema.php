<?php
/**
 * Helpers for creating and checking Bookalia tables.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Builds CREATE TABLE statements in the format dbDelta needs.
 */
final class Schema {

	/**
	 * Full table name with the WordPress and Bookalia prefixes.
	 *
	 * @param string $name Short table name, for example "bookings".
	 * @return string
	 */
	public static function table( string $name ): string {
		global $wpdb;
		return $wpdb->prefix . 'bookalia_' . $name;
	}

	/**
	 * Column list with an id, created_at, updated_at and the primary key added.
	 *
	 * Times are saved in UTC by the code, so there are no database defaults for them.
	 *
	 * @param string[] $columns    Column lines.
	 * @param string[] $keys       Index lines, for example "KEY status (status)".
	 * @param bool     $timestamps Add created_at and updated_at.
	 * @return string
	 */
	public static function columns( array $columns, array $keys = array(), bool $timestamps = true ): string {
		$lines = array_merge( array( 'id bigint(20) unsigned NOT NULL AUTO_INCREMENT' ), $columns );
		if ( $timestamps ) {
			$lines[] = 'created_at datetime NULL DEFAULT NULL';
			$lines[] = 'updated_at datetime NULL DEFAULT NULL';
		}
		$lines[] = 'PRIMARY KEY  (id)';
		return implode( ",\n", array_merge( $lines, $keys ) );
	}

	/**
	 * Create or update tables with dbDelta.
	 *
	 * @param array<string, string> $tables Short table name => column list from columns().
	 * @return void
	 */
	public static function create( array $tables ): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$collate = $wpdb->get_charset_collate();
		$sql     = array();
		foreach ( $tables as $name => $columns ) {
			$sql[] = 'CREATE TABLE ' . self::table( $name ) . " (\n" . $columns . "\n) " . $collate . ';';
		}
		dbDelta( $sql );
	}

	/**
	 * Whether a table exists.
	 *
	 * @param string $name Short table name.
	 * @return bool
	 */
	public static function exists( string $name ): bool {
		global $wpdb;
		$table = self::table( $name );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live check of the schema.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}
}
