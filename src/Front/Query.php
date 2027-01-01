<?php
/**
 * Filters and order for website lists (services and more).
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

defined( 'ABSPATH' ) || exit;

/**
 * One shape for every list: which categories and items to show, a price range, dates, levels,
 * order and how many. Add-ons can add their own id lists with bookalia_query_id_lists and
 * bookalia_query_checks. Page builders and shortcodes send it as attributes, script-drawn
 * parts get it in data-options "filters". Plain PHP so it is easy to test.
 */
final class Query {

	/**
	 * Lists of ids.
	 */
	public const ID_LISTS = array( 'cat_in', 'cat_out', 'ids_in', 'ids_out' );

	/**
	 * Id lists a row must match (filter => map key, and whether it must match or must not).
	 */
	public const CHECKS = array(
		'cat_in'  => array( 'category', true ),
		'cat_out' => array( 'category', false ),
	);

	/**
	 * Ways to order a list.
	 */
	public const ORDERS = array( 'custom', 'name', 'price', 'popularity', 'date' );

	/**
	 * Clean filters from shortcode attributes or builder settings. Unknown keys are left out.
	 *
	 * @param array $atts Raw attributes ("1,2,3" or arrays for id lists).
	 * @return array
	 */
	public static function from_atts( $atts ): array {
		$atts = is_array( $atts ) ? $atts : array();
		$out  = array();
		foreach ( self::id_lists() as $key ) {
			$ids = self::ids( $atts[ $key ] ?? array() );
			if ( $ids ) {
				$out[ $key ] = $ids;
			}
		}
		foreach ( array( 'price_min', 'price_max' ) as $key ) {
			if ( isset( $atts[ $key ] ) && '' !== trim( (string) $atts[ $key ] ) && is_numeric( $atts[ $key ] ) ) {
				// Prices come in as money (12.50) and are kept in cents.
				$out[ $key ] = (int) \Bookalia\Services\Money::to_cents( max( 0, (float) $atts[ $key ] ), \Bookalia\Bookings\BookingService::currency() );
			}
		}
		$limit = absint( $atts['limit'] ?? 0 );
		if ( $limit ) {
			$out['limit'] = min( 200, $limit );
		}
		$orderby = sanitize_key( (string) ( $atts['orderby'] ?? '' ) );
		if ( in_array( $orderby, self::ORDERS, true ) && 'custom' !== $orderby ) {
			$out['orderby'] = $orderby;
			$order          = strtolower( (string) ( $atts['order'] ?? '' ) );
			// No order given: most booked and newest come first, names and prices go up.
			$natural      = in_array( $orderby, array( 'popularity', 'date' ), true ) ? 'desc' : 'asc';
			$out['order'] = in_array( $order, array( 'asc', 'desc' ), true ) ? $order : $natural;
		}
		/**
		 * Clean filters from the raw attributes. Add-ons can add their own.
		 *
		 * @param array $out  Clean filters.
		 * @param array $atts Raw attributes.
		 */
		return (array) apply_filters( 'bookalia_query_atts', $out, $atts );
	}

	/**
	 * The id lists filters can have. Add-ons can add their own.
	 *
	 * @return string[]
	 */
	public static function id_lists(): array {
		/**
		 * Id lists the list filters take, like cat_in.
		 *
		 * @param string[] $keys Filter keys.
		 */
		return array_values( array_unique( array_map( 'sanitize_key', (array) apply_filters( 'bookalia_query_id_lists', self::ID_LISTS ) ) ) );
	}

	/**
	 * The id lists a row is checked against: filter => array( map key, must match ).
	 *
	 * @return array<string, array{0: string, 1: bool}>
	 */
	public static function checks(): array {
		/**
		 * Id lists a row is checked against. Add-ons can add their own.
		 *
		 * @param array<string, array{0: string, 1: bool}> $checks Filter => array( map key, must match ).
		 */
		$out = array();
		foreach ( (array) apply_filters( 'bookalia_query_checks', self::CHECKS ) as $key => $check ) {
			if ( is_array( $check ) && isset( $check[0] ) ) {
				$out[ (string) $key ] = array( (string) $check[0], ! empty( $check[1] ) );
			}
		}
		return $out;
	}

	/**
	 * Filters as shortcode attributes ("1,2,3" for lists, money for prices).
	 *
	 * @param array $filters Clean filters.
	 * @return array<string, string>
	 */
	public static function to_atts( array $filters ): array {
		$out = array();
		foreach ( $filters as $key => $value ) {
			if ( is_array( $value ) ) {
				$out[ $key ] = implode( ',', array_map( 'strval', $value ) );
			} elseif ( is_bool( $value ) ) {
				$out[ $key ] = $value ? 'yes' : '';
			} elseif ( in_array( $key, array( 'price_min', 'price_max' ), true ) ) {
				$out[ $key ] = \Bookalia\Services\Money::to_decimal( (int) $value, \Bookalia\Bookings\BookingService::currency() );
			} else {
				$out[ $key ] = (string) $value;
			}
		}
		return array_filter( $out, 'strlen' );
	}

	/**
	 * Apply filters to rows. The map says where each value is on a row: a field name or a callable
	 * that gets the row. Keys: id, category, price, date, name, popularity,
	 * sort, and the map keys of add-on checks. A filter whose map key is missing is skipped.
	 *
	 * @param array $rows    Rows.
	 * @param array $filters Clean filters.
	 * @param array $map     Where the values are.
	 * @return array
	 */
	public static function apply( array $rows, array $filters, array $map ): array {
		$get     = static function ( array $row, string $key ) use ( $map ) {
			if ( ! isset( $map[ $key ] ) ) {
				return null;
			}
			return is_callable( $map[ $key ] ) ? call_user_func( $map[ $key ], $row ) : ( $row[ $map[ $key ] ] ?? null );
		};
		$has     = static function ( $value, array $want ): bool {
			$ids = array_map( 'intval', is_array( $value ) ? $value : array( $value ) );
			return (bool) array_intersect( $ids, $want );
		};
		$checks  = self::checks();
		$rows    = array_values(
			array_filter(
				$rows,
				static function ( $row ) use ( $filters, $get, $has, $map, $checks ) {
					$row = (array) $row;
					$id  = (int) $get( $row, 'id' );
					if ( ! empty( $filters['ids_in'] ) && ! in_array( $id, $filters['ids_in'], true ) ) {
						return false;
					}
					if ( ! empty( $filters['ids_out'] ) && in_array( $id, $filters['ids_out'], true ) ) {
						return false;
					}
					foreach ( $checks as $key => $check ) {
						if ( empty( $filters[ $key ] ) || ! isset( $map[ $check[0] ] ) ) {
							continue;
						}
						if ( $has( $get( $row, $check[0] ), $filters[ $key ] ) !== $check[1] ) {
							return false;
						}
					}
					if ( isset( $map['price'] ) ) {
						$price = (int) $get( $row, 'price' );
						if ( isset( $filters['price_min'] ) && $price < $filters['price_min'] ) {
							return false;
						}
						if ( isset( $filters['price_max'] ) && $price > $filters['price_max'] ) {
							return false;
						}
					}
					/**
					 * Whether a row stays in the list. Add-ons can check their own filters.
					 *
					 * @param bool     $ok      Whether it stays.
					 * @param array    $filters Clean filters.
					 * @param array    $map     Where the values are.
					 * @param callable $value   Gets a value of the row by its map key.
					 */
					return (bool) apply_filters( 'bookalia_query_match', true, $filters, $map, static fn( string $key ) => $get( $row, $key ) );
				}
			)
		);
		$orderby = (string) ( $filters['orderby'] ?? '' );
		$fields  = array(
			'name'       => 'name',
			'price'      => 'price',
			'popularity' => 'popularity',
			'date'       => 'date',
		);
		if ( isset( $fields[ $orderby ] ) && isset( $map[ $fields[ $orderby ] ] ) ) {
			$key  = $fields[ $orderby ];
			$desc = 'desc' === ( $filters['order'] ?? 'asc' );
			usort(
				$rows,
				static function ( $a, $b ) use ( $get, $key, $desc ) {
					$x = $get( (array) $a, $key );
					$y = $get( (array) $b, $key );
					$c = is_numeric( $x ) && is_numeric( $y ) ? ( $x <=> $y ) : strnatcasecmp( (string) $x, (string) $y );
					return $desc ? -$c : $c;
				}
			);
		}
		if ( ! empty( $filters['limit'] ) ) {
			$rows = array_slice( $rows, 0, (int) $filters['limit'] );
		}
		return $rows;
	}

	/**
	 * Positive whole numbers from "1, 2,3" or an array.
	 *
	 * @param mixed $value Value.
	 * @return int[]
	 */
	public static function ids( $value ): array {
		return array_values( array_unique( array_filter( array_map( 'absint', self::words( $value ) ) ) ) );
	}

	/**
	 * Words from "a, b" or an array.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	private static function words( $value ): array {
		$list = is_array( $value ) ? $value : explode( ',', (string) $value );
		return array_values( array_filter( array_map( 'trim', array_map( 'strval', $list ) ), 'strlen' ) );
	}
}
