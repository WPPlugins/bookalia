<?php
/**
 * Reads and writes service extras.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables. Every query is prepared.

/**
 * All SQL for extras lives here. Money is in cents, time in minutes.
 */
final class ExtraRepository extends Repository {

	/**
	 * Columns people can set.
	 */
	public const COLUMNS = array( 'name', 'description', 'price_cents', 'duration_min', 'min_qty', 'max_qty', 'status', 'sort' );

	/**
	 * One extra.
	 *
	 * @param int $id Extra id.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'service_extras' ), $id ), ARRAY_A );
		return $row ? $this->hydrate( array( $row ) )[0] : null;
	}

	/**
	 * Every extra in order, optionally only those that match a search.
	 *
	 * @param string $search Text to find in the name or description.
	 * @return array{items: array, found: int, total: int}
	 */
	public function list( string $search = '' ): array {
		$table = Schema::table( 'service_extras' );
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
			'total' => $this->count_rows( 'service_extras' ),
		);
	}

	/**
	 * Create or update an extra. service_ids are replaced only when present.
	 *
	 * @param array $data Cleaned extra.
	 * @param int   $id   Extra id, or 0 to create one.
	 * @return int Extra id, or 0 when saving failed.
	 */
	public function save( array $data, int $id = 0 ): int {
		$table                = Schema::table( 'service_extras' );
		$fields               = array_intersect_key( $data, array_flip( self::COLUMNS ) );
		$fields['updated_at'] = self::now();

		if ( $id > 0 ) {
			if ( false === $this->db->update( $table, $fields, array( 'id' => $id ) ) ) {
				return 0;
			}
		} else {
			$fields['created_at'] = $fields['updated_at'];
			if ( ! $this->db->insert( $table, $fields ) ) {
				return 0;
			}
			$id = (int) $this->db->insert_id;
		}

		if ( isset( $data['service_ids'] ) ) {
			$this->sync_links( 'service_extra_services', 'extra_id', 'service_id', $id, $data['service_ids'] );
		}
		return $id;
	}

	/**
	 * Delete an extra and its links. Past bookings keep their own copy of the price.
	 *
	 * @param int $id Extra id.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		$deleted = (int) $this->db->delete( Schema::table( 'service_extras' ), array( 'id' => $id ), array( '%d' ) );
		$this->db->delete( Schema::table( 'service_extra_services' ), array( 'extra_id' => $id ), array( '%d' ) );
		return $deleted > 0;
	}

	/**
	 * Turn rows into API items with their services and how many sold this month.
	 *
	 * @param array $rows Rows from the service_extras table.
	 * @return array
	 */
	private function hydrate( array $rows ): array {
		if ( ! $rows ) {
			return array();
		}
		$ids      = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$services = $this->linked( 'service_extra_services', 'extra_id', 'extra_id, service_id', $ids, 'service_id ASC' );
		$sold     = array();
		$found    = $this->db->get_results(
			$this->db->prepare(
				'SELECT extra_id, SUM(qty) AS n FROM %i WHERE created_at >= %s AND extra_id IN (' . self::placeholders( $ids ) . ') GROUP BY extra_id',
				array_merge( array( Schema::table( 'booking_extras' ), self::month_start() ), $ids )
			),
			ARRAY_A
		);
		foreach ( (array) $found as $row ) {
			$sold[ (int) $row['extra_id'] ] = (int) $row['n'];
		}

		return array_map(
			static function ( array $row ) use ( $services, $sold ): array {
				$id = (int) $row['id'];
				return array(
					'id'           => $id,
					'name'         => (string) $row['name'],
					'description'  => (string) $row['description'],
					'price_cents'  => (int) $row['price_cents'],
					'duration_min' => (int) $row['duration_min'],
					'min_qty'      => (int) $row['min_qty'],
					'max_qty'      => (int) $row['max_qty'],
					'status'       => (string) $row['status'],
					'sort'         => (int) $row['sort'],
					'service_ids'  => array_map( 'intval', wp_list_pluck( $services[ $id ] ?? array(), 'service_id' ) ),
					'sold_month'   => $sold[ $id ] ?? 0,
				);
			},
			$rows
		);
	}
}
