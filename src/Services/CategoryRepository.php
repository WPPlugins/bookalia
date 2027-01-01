<?php
/**
 * Reads and writes service categories.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables. Every query is prepared.

/**
 * All SQL for categories lives here. The sort order is the order on the booking page.
 */
final class CategoryRepository extends Repository {

	/**
	 * Columns people can set.
	 */
	public const COLUMNS = array( 'parent_id', 'name', 'color', 'description', 'show_online', 'sort' );

	/**
	 * One category.
	 *
	 * @param int $id Category id.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'categories' ), $id ), ARRAY_A );
		return $row ? $this->hydrate( array( $row ) )[0] : null;
	}

	/**
	 * Every category in order, optionally only those that match a search.
	 *
	 * @param string $search Text to find in the name or description.
	 * @return array{items: array, found: int, total: int}
	 */
	public function list( string $search = '' ): array {
		$table = Schema::table( 'categories' );
		if ( '' !== $search ) {
			$like = '%' . $this->db->esc_like( $search ) . '%';
			$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i WHERE name LIKE %s OR description LIKE %s ORDER BY sort ASC, name ASC, id ASC', $table, $like, $like ), ARRAY_A );
		} else {
			$rows = $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i ORDER BY sort ASC, name ASC, id ASC', $table ), ARRAY_A );
		}
		$items = $this->hydrate( (array) $rows );
		return array(
			'items' => $items,
			'found' => count( $items ),
			'total' => $this->count_rows( 'categories' ),
		);
	}

	/**
	 * Every category id in order.
	 *
	 * @return int[]
	 */
	public function ordered_ids(): array {
		return array_map( 'intval', (array) $this->db->get_col( $this->db->prepare( 'SELECT id FROM %i ORDER BY sort ASC, name ASC, id ASC', Schema::table( 'categories' ) ) ) );
	}

	/**
	 * Whether another category already has this name. Not case sensitive.
	 *
	 * @param string $name   Name.
	 * @param int    $except Category id to skip, for edits.
	 * @return bool
	 */
	public function name_taken( string $name, int $except = 0 ): bool {
		$count = $this->db->get_var(
			$this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE LOWER(name) = LOWER(%s) AND id <> %d', Schema::table( 'categories' ), trim( $name ), $except )
		);
		return (int) $count > 0;
	}

	/**
	 * Create or update a category. A new one goes last.
	 *
	 * @param array $data Cleaned category.
	 * @param int   $id   Category id, or 0 to create one.
	 * @return int Category id, or 0 when saving failed.
	 */
	public function save( array $data, int $id = 0 ): int {
		$table  = Schema::table( 'categories' );
		$fields = array_intersect_key( $data, array_flip( self::COLUMNS ) );
		if ( array_key_exists( 'show_online', $fields ) ) {
			$fields['show_online'] = $fields['show_online'] ? 1 : 0;
		}
		$fields['updated_at'] = self::now();

		if ( $id > 0 ) {
			return false === $this->db->update( $table, $fields, array( 'id' => $id ) ) ? 0 : $id;
		}
		if ( ! array_key_exists( 'sort', $fields ) ) {
			$fields['sort'] = 1 + (int) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(MAX(sort), -1) FROM %i', $table ) );
		}
		$fields['created_at'] = $fields['updated_at'];
		return $this->db->insert( $table, $fields ) ? (int) $this->db->insert_id : 0;
	}

	/**
	 * Save a new order. Sort numbers become 0, 1, 2 in the order given.
	 *
	 * @param int[] $ids Every category id in the new order.
	 * @return void
	 */
	public function reorder( array $ids ): void {
		$table = Schema::table( 'categories' );
		foreach ( array_values( $ids ) as $sort => $id ) {
			$this->db->update( $table, array( 'sort' => $sort ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
		}
	}

	/**
	 * Ids of the subcategories of a category.
	 *
	 * @param int $id Category id.
	 * @return int[]
	 */
	public function child_ids( int $id ): array {
		if ( $id <= 0 ) {
			return array();
		}
		return array_map( 'intval', (array) $this->db->get_col( $this->db->prepare( 'SELECT id FROM %i WHERE parent_id = %d ORDER BY sort ASC, name ASC, id ASC', Schema::table( 'categories' ), $id ) ) );
	}


	/**
	 * How many services are in a category.
	 *
	 * @param int $id Category id.
	 * @return int
	 */
	public function service_count( int $id ): int {
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE category_id = %d', Schema::table( 'services' ), $id ) );
	}

	/**
	 * Whether a category has subcategories.
	 *
	 * @param int $id Category id.
	 * @return bool
	 */
	public function has_children( int $id ): bool {
		return $id > 0 && (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE parent_id = %d', Schema::table( 'categories' ), $id ) ) > 0;
	}

	/**
	 * Delete a category.
	 *
	 * @param int $id Category id.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		// Subcategories move to the top level. Services are never deleted here.
		$this->db->update( Schema::table( 'categories' ), array( 'parent_id' => 0 ), array( 'parent_id' => $id ), array( '%d' ), array( '%d' ) );
		return (int) $this->db->delete( Schema::table( 'categories' ), array( 'id' => $id ), array( '%d' ) ) > 0;
	}

	/**
	 * Turn rows into API items with their service counts.
	 *
	 * @param array $rows Rows from the categories table.
	 * @return array
	 */
	private function hydrate( array $rows ): array {
		if ( ! $rows ) {
			return array();
		}
		$ids    = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$counts = array();
		$found  = $this->db->get_results(
			$this->db->prepare(
				'SELECT category_id, COUNT(*) AS n FROM %i WHERE category_id IN (' . self::placeholders( $ids ) . ') GROUP BY category_id',
				array_merge( array( Schema::table( 'services' ) ), $ids )
			),
			ARRAY_A
		);
		foreach ( (array) $found as $row ) {
			$counts[ (int) $row['category_id'] ] = (int) $row['n'];
		}
		$children = array();
		$kids     = $this->db->get_results(
			$this->db->prepare(
				'SELECT parent_id, COUNT(*) AS n FROM %i WHERE parent_id IN (' . self::placeholders( $ids ) . ') GROUP BY parent_id',
				array_merge( array( Schema::table( 'categories' ) ), $ids )
			),
			ARRAY_A
		);
		foreach ( (array) $kids as $row ) {
			$children[ (int) $row['parent_id'] ] = (int) $row['n'];
		}

		return array_map(
			static function ( array $row ) use ( $counts, $children ): array {
				$id = (int) $row['id'];
				return array(
					'id'            => $id,
					'parent_id'     => (int) ( $row['parent_id'] ?? 0 ),
					'child_count'   => $children[ $id ] ?? 0,
					'name'          => (string) $row['name'],
					'color'         => '' !== (string) $row['color'] ? (string) $row['color'] : CategoryValidator::COLORS[0],
					'description'   => (string) $row['description'],
					'show_online'   => (bool) (int) $row['show_online'],
					'sort'          => (int) $row['sort'],
					'service_count' => $counts[ $id ] ?? 0,
				);
			},
			$rows
		);
	}

	/**
	 * Categories that are hidden from the website: their own switch is off, or their main category's.
	 *
	 * @return int[]
	 */
	public static function hidden_ids(): array {
		global $wpdb;
		$table = Schema::table( 'categories' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own small table.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT c.id FROM %i c LEFT JOIN %i p ON p.id = c.parent_id WHERE c.show_online = 0 OR p.show_online = 0', $table, $table ) ) );
	}
}
