<?php
/**
 * Shared SQL helpers for the service repositories.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables. Every query is prepared.

/**
 * Join tables, id checks and counts. Table and column names are fixed text from
 * the subclasses, never from input.
 */
abstract class Repository {

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	protected $db;

	/**
	 * Set up the repository.
	 *
	 * @param \wpdb|null $db Database. Leave out to use the global one.
	 */
	public function __construct( $db = null ) {
		global $wpdb;
		$this->db = $db ? $db : $wpdb;
	}

	/**
	 * The ids from the list that exist in a table.
	 *
	 * @param string $table Short table name: services, service_extras, categories.
	 * @param int[]  $ids   Ids.
	 * @return int[]
	 */
	public function existing_ids( string $table, array $ids ): array {
		if ( ! $ids || ! in_array( $table, array( 'services', 'service_extras', 'categories' ), true ) ) {
			return array();
		}
		$found = $this->db->get_col(
			$this->db->prepare(
				'SELECT id FROM %i WHERE id IN (' . self::placeholders( $ids ) . ')',
				array_merge( array( Schema::table( $table ) ), $ids )
			)
		);
		return array_values( array_intersect( $ids, array_map( 'intval', (array) $found ) ) );
	}

	/**
	 * How many rows a table has.
	 *
	 * @param string $table Short table name.
	 * @return int
	 */
	public function count_rows( string $table ): int {
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( $table ) ) );
	}

	/**
	 * Rows from a linked table, grouped by one column.
	 *
	 * @param string $table   Short table name.
	 * @param string $key     Column to group by and filter on.
	 * @param string $columns Fixed column list.
	 * @param int[]  $ids     Values of $key.
	 * @param string $order   Fixed ORDER BY text.
	 * @return array<int, array>
	 */
	protected function linked( string $table, string $key, string $columns, array $ids, string $order ): array {
		if ( ! $ids ) {
			return array();
		}
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- $columns and $order are fixed text from the subclasses, values use placeholders.
		$rows = $this->db->get_results(
			$this->db->prepare(
				"SELECT {$columns} FROM %i WHERE %i IN (" . self::placeholders( $ids ) . ") ORDER BY {$order}",
				array_merge( array( Schema::table( $table ), $key ), $ids )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

		$grouped = array();
		foreach ( (array) $rows as $row ) {
			$grouped[ (int) $row[ $key ] ][] = $row;
		}
		return $grouped;
	}

	/**
	 * Replace the links in a join table for one owner.
	 *
	 * @param string $table  Short table name.
	 * @param string $owner  Owner column, for example "service_id".
	 * @param string $column Linked column, for example "staff_id".
	 * @param int    $id     Owner id.
	 * @param int[]  $ids    Linked ids.
	 * @return void
	 */
	protected function sync_links( string $table, string $owner, string $column, int $id, array $ids ): void {
		$table = Schema::table( $table );
		$this->db->delete( $table, array( $owner => $id ), array( '%d' ) );
		foreach ( $ids as $linked ) {
			$this->db->insert(
				$table,
				array(
					$owner  => $id,
					$column => (int) $linked,
				),
				array( '%d', '%d' )
			);
		}
	}

	/**
	 * Start of this month in UTC, for "this month" counts.
	 *
	 * @return string
	 */
	protected static function month_start(): string {
		return gmdate( 'Y-m-01 00:00:00' );
	}

	/**
	 * "%d,%d,%d" for a list of ids.
	 *
	 * @param array $ids Ids.
	 * @return string
	 */
	protected static function placeholders( array $ids ): string {
		return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	}

	/**
	 * Current time in UTC for created_at and updated_at.
	 *
	 * @return string
	 */
	protected static function now(): string {
		return gmdate( 'Y-m-d H:i:s' );
	}
}
