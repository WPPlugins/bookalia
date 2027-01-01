<?php
/**
 * Finds customers who are probably the same person.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Customers, "Possible duplicates". Three reasons, joined into groups (a person found by email
 * and by mobile shows once): the same email, the same mobile (CustomerValidator::phone_key(),
 * the last 9 digits), or a very similar name with a mobile that ends the same (last 7 digits,
 * for a typo or a missing country code). Groups the owner marked "Not the same person" are hidden.
 */
final class Duplicates {

	public const DISMISSED = 'bookalia_not_duplicates';

	/**
	 * Most customers read for the similar name check.
	 */
	public const MAX_SCAN = 20000;

	/**
	 * Every group, biggest first.
	 *
	 * @return array<int, array{key: string, ids: int[], reasons: string[]}>
	 */
	public static function groups(): array {
		global $wpdb;
		$table = Schema::table( 'customers' );
		$pairs = array();
		self::long_lists();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live reads of Bookalia's own table.
		$email = (array) $wpdb->get_col( $wpdb->prepare( "SELECT GROUP_CONCAT(id ORDER BY id) FROM %i WHERE TRIM(email) <> '' GROUP BY LOWER(TRIM(email)) HAVING COUNT(*) > 1", $table ) );
		$phone = (array) $wpdb->get_col( $wpdb->prepare( "SELECT GROUP_CONCAT(id ORDER BY id) FROM %i WHERE phone_key <> '' GROUP BY phone_key HAVING COUNT(*) > 1", $table ) );
		$near  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, first_name, last_name, phone_key FROM %i WHERE CHAR_LENGTH(phone_key) >= 7 AND SUBSTR(phone_key, -7) IN ( SELECT t.k FROM ( SELECT SUBSTR(phone_key, -7) AS k FROM %i WHERE CHAR_LENGTH(phone_key) >= 7 GROUP BY k HAVING COUNT(DISTINCT phone_key) > 1 ) t ) ORDER BY id LIMIT %d', $table, $table, self::MAX_SCAN ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		foreach ( array(
			'email' => $email,
			'phone' => $phone,
		) as $reason => $lists ) {
			foreach ( $lists as $list ) {
				$ids = array_map( 'intval', explode( ',', (string) $list ) );
				for ( $i = 1, $n = count( $ids ); $i < $n; $i++ ) {
					$pairs[] = array( $ids[0], $ids[ $i ], $reason );
				}
			}
		}
		// Similar names with a mobile that ends the same.
		$by_end = array();
		foreach ( $near as $row ) {
			$by_end[ substr( (string) $row['phone_key'], -7 ) ][] = $row;
		}
		foreach ( $by_end as $rows ) {
			$count = count( $rows );
			for ( $i = 0; $i < $count; $i++ ) {
				for ( $j = $i + 1; $j < $count; $j++ ) {
					if ( $rows[ $i ]['phone_key'] !== $rows[ $j ]['phone_key'] && self::similar( self::name( $rows[ $i ] ), self::name( $rows[ $j ] ) ) ) {
						$pairs[] = array( (int) $rows[ $i ]['id'], (int) $rows[ $j ]['id'], 'name_phone' );
					}
				}
			}
		}
		return self::join( $pairs );
	}

	/**
	 * Let the database give long lists of ids. It cuts them at 1024 letters if not told, and half
	 * an id would be another customer.
	 *
	 * @return void
	 */
	private static function long_lists(): void {
		global $wpdb;
		$wpdb->query( 'SET SESSION group_concat_max_len = 1000000' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only for this connection.
	}

	/**
	 * How many groups there are.
	 *
	 * @return int
	 */
	public static function count(): int {
		return count( self::groups() );
	}

	/**
	 * Groups of customers with the same email (the bulk "merge all exact email matches").
	 *
	 * @return array<int, int[]>
	 */
	public static function email_groups(): array {
		global $wpdb;
		self::long_lists();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read.
		$lists = (array) $wpdb->get_col( $wpdb->prepare( "SELECT GROUP_CONCAT(id ORDER BY id) FROM %i WHERE TRIM(email) <> '' GROUP BY LOWER(TRIM(email)) HAVING COUNT(*) > 1", Schema::table( 'customers' ) ) );
		$out   = array();
		$gone  = self::dismissed();
		foreach ( $lists as $list ) {
			$ids = array_map( 'intval', explode( ',', (string) $list ) );
			if ( ! isset( $gone[ self::key( $ids ) ] ) ) {
				$out[] = $ids;
			}
		}
		return $out;
	}

	/**
	 * Mark a group as "Not the same person".
	 *
	 * @param int[] $ids Customer ids.
	 * @return void
	 */
	public static function dismiss( array $ids ): void {
		$gone                      = self::dismissed();
		$gone[ self::key( $ids ) ] = time();
		// Keep the list small: the newest 500.
		arsort( $gone );
		update_option( self::DISMISSED, array_slice( $gone, 0, 500, true ), false );
	}

	/**
	 * Groups marked "Not the same person": key => time.
	 *
	 * @return array<string, int>
	 */
	public static function dismissed(): array {
		$gone = get_option( self::DISMISSED, array() );
		return is_array( $gone ) ? $gone : array();
	}

	/**
	 * A stable key for a set of ids.
	 *
	 * @param int[] $ids Ids.
	 * @return string
	 */
	public static function key( array $ids ): string {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		sort( $ids );
		return implode( '-', $ids );
	}

	/**
	 * Whether two names are very similar: the same letters, or at most 2 letters apart
	 * (one name inside the other counts too, like "Emma" and "Emma Wilson").
	 *
	 * @param string $a Name.
	 * @param string $b Name.
	 * @return bool
	 */
	public static function similar( string $a, string $b ): bool {
		$a = self::plain( $a );
		$b = self::plain( $b );
		if ( '' === $a || '' === $b ) {
			return false;
		}
		if ( $a === $b ) {
			return true;
		}
		$short = min( strlen( $a ), strlen( $b ) );
		if ( $short >= 3 && ( 0 === strpos( $a, $b ) || 0 === strpos( $b, $a ) ) ) {
			return true;
		}
		return $short >= 4 && levenshtein( $a, $b ) <= 2;
	}

	/**
	 * Join pairs into groups (people found by more than one reason show once).
	 *
	 * @param array<int, array{0: int, 1: int, 2: string}> $pairs Pairs with a reason.
	 * @return array<int, array{key: string, ids: int[], reasons: string[]}>
	 */
	private static function join( array $pairs ): array {
		$parent = array();
		$find   = static function ( int $x ) use ( &$parent, &$find ): int {
			if ( ! isset( $parent[ $x ] ) ) {
				$parent[ $x ] = $x;
			}
			if ( $parent[ $x ] !== $x ) {
				$parent[ $x ] = $find( $parent[ $x ] );
			}
			return $parent[ $x ];
		};
		foreach ( $pairs as $p ) {
			$a = $find( $p[0] );
			$b = $find( $p[1] );
			if ( $a !== $b ) {
				$parent[ max( $a, $b ) ] = min( $a, $b );
			}
		}
		$groups = array();
		foreach ( $pairs as $p ) {
			$root = $find( $p[0] );
			if ( ! isset( $groups[ $root ] ) ) {
				$groups[ $root ] = array(
					'ids'     => array(),
					'reasons' => array(),
				);
			}
			$groups[ $root ]['ids'][ $p[0] ]     = true;
			$groups[ $root ]['ids'][ $p[1] ]     = true;
			$groups[ $root ]['reasons'][ $p[2] ] = true;
		}
		$gone = self::dismissed();
		$out  = array();
		foreach ( $groups as $g ) {
			$ids = array_keys( $g['ids'] );
			sort( $ids );
			$key = self::key( $ids );
			if ( isset( $gone[ $key ] ) ) {
				continue;
			}
			$out[] = array(
				'key'     => $key,
				'ids'     => $ids,
				'reasons' => array_keys( $g['reasons'] ),
			);
		}
		usort(
			$out,
			static function ( array $x, array $y ): int {
				$size = count( $y['ids'] ) <=> count( $x['ids'] );
				return 0 !== $size ? $size : $x['ids'][0] <=> $y['ids'][0];
			}
		);
		return $out;
	}

	/**
	 * The full name of a row.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private static function name( array $row ): string {
		return trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] );
	}

	/**
	 * A name in plain lower case letters, without accents, spaces or signs.
	 *
	 * @param string $name Name.
	 * @return string
	 */
	private static function plain( string $name ): string {
		$name = mb_strtolower( remove_accents( $name ) );
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $name );
	}
}
