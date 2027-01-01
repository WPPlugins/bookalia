<?php
/**
 * Which WordPress page Bookalia uses for each of its pages.
 *
 * @package Bookalia
 */

namespace Bookalia\Front\Pages;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the pages_map table. Pages are kept by ID, so a rename keeps the link.
 */
final class PageMap {

	private const CACHE_KEY   = 'pages_map';
	private const CACHE_GROUP = 'bookalia';

	/**
	 * Every linked page.
	 *
	 * @return array<string, int> Page key => page ID.
	 */
	public function all(): array {
		$cached = wp_cache_get( self::CACHE_KEY, self::CACHE_GROUP );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table, cached below.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT page_key, page_id FROM %i', Schema::table( 'pages_map' ) ), ARRAY_A );

		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (string) $row['page_key'] ] = (int) $row['page_id'];
		}

		wp_cache_set( self::CACHE_KEY, $map, self::CACHE_GROUP );
		return $map;
	}

	/**
	 * The page ID for one key.
	 *
	 * @param string $key Page key.
	 * @return int|null Null when the key was never linked.
	 */
	public function get( string $key ): ?int {
		$map = $this->all();
		return array_key_exists( $key, $map ) ? $map[ $key ] : null;
	}

	/**
	 * Link a key to a page.
	 *
	 * @param string $key     Page key.
	 * @param int    $page_id Page ID.
	 * @return void
	 */
	public function set( string $key, int $page_id ): void {
		global $wpdb;
		$table = Schema::table( 'pages_map' );
		$now   = gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, cache cleared below.
		$id = $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE page_key = %s', $table, $key ) );

		if ( null === $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
			$wpdb->insert(
				$table,
				array(
					'page_key'   => $key,
					'page_id'    => $page_id,
					'created_at' => $now,
					'updated_at' => $now,
				),
				array( '%s', '%d', '%s', '%s' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, cache cleared below.
			$wpdb->update(
				$table,
				array(
					'page_id'    => $page_id,
					'updated_at' => $now,
				),
				array( 'page_key' => $key ),
				array( '%d', '%s' ),
				array( '%s' )
			);
		}

		wp_cache_delete( self::CACHE_KEY, self::CACHE_GROUP );
	}
}
