<?php
/**
 * Which bookings the current user sees in the admin.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Everyone who may see bookings sees all of them. Another plugin can narrow that for some
 * users with one filter, and every admin list, number and alert follows it.
 */
final class Visible {

	/**
	 * The columns a condition can be asked for: the booking's id in the query, or alerts.
	 */
	private const COLUMNS = array( 'b.id', 'h.booking_id', 'p.booking_id', 'alerts' );

	/**
	 * A condition that no row meets.
	 */
	private const NOTHING = '1 = 0';

	/**
	 * A condition for the bookings the current user sees, or an empty string for all of them.
	 *
	 * @param string $column One of COLUMNS.
	 * @return string SQL, ready to use.
	 */
	public static function condition( string $column ): string {
		if ( ! in_array( $column, self::COLUMNS, true ) ) {
			return self::NOTHING;
		}
		if ( current_user_can( Capabilities::MANAGE ) ) {
			return '';
		}
		/**
		 * Narrow the bookings the current user sees. Users with full access always see all.
		 *
		 * @param array[] $conditions Conditions that must all be true, empty for all bookings.
		 *                            Each is a list: SQL with placeholders, then its values. The
		 *                            values are put in here with wpdb::prepare().
		 * @param string  $column     Column with the booking id, or "alerts" for the alerts table.
		 */
		$conditions = apply_filters( 'bookalia_visible_bookings', array(), $column );
		return is_array( $conditions ) ? self::prepare( $conditions ) : self::NOTHING;
	}

	/**
	 * Prepared SQL from the conditions. Anything unexpected shows nothing rather than everything.
	 *
	 * @param array $conditions Conditions: SQL with placeholders, then its values.
	 * @return string
	 */
	private static function prepare( array $conditions ): string {
		global $wpdb;
		$out = array();
		foreach ( $conditions as $condition ) {
			$sql    = is_array( $condition ) ? array_shift( $condition ) : null;
			$values = is_array( $condition ) ? array_values( $condition ) : array();
			if ( ! is_string( $sql ) || ! $values ) {
				return self::NOTHING;
			}
			$ready = (string) $wpdb->prepare( $sql, $values ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SQL text comes with placeholders and is prepared right here.
			if ( '' === $ready ) {
				return self::NOTHING;
			}
			$out[] = '( ' . $ready . ' )';
		}
		return implode( ' AND ', $out );
	}

	/**
	 * The same condition, ready to add to the end of a WHERE.
	 *
	 * @param string $column One of COLUMNS.
	 * @return string SQL that starts with AND, or an empty string.
	 */
	public static function sql( string $column ): string {
		$condition = self::condition( $column );
		return '' === $condition ? '' : ' AND ( ' . $condition . ' )';
	}

	/**
	 * Whether the current user sees every booking.
	 *
	 * @return bool
	 */
	public static function everything(): bool {
		return '' === self::condition( 'b.id' );
	}
}
