<?php
/**
 * Check in by QR: find a booking from what was scanned or typed, and mark it Arrived.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Core\Migrations\Schema;
use DateTimeImmutable;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Every booking's QR holds its private link (with the booking id) or its code. Check ins are
 * lines in the booking history, so they show in booking details and can be undone.
 */
final class CheckIn {

	/**
	 * Statuses that move to Arrived on check in. Later ones (in progress, completed) stay.
	 */
	public const MOVES = array( 'pending', 'confirmed' );

	/**
	 * Repository.
	 *
	 * @var BookingRepository
	 */
	private BookingRepository $repo;

	/**
	 * Set up.
	 *
	 * @param BookingRepository|null $repo Repository, already scoped to the staff member.
	 */
	public function __construct( ?BookingRepository $repo = null ) {
		$this->repo = $repo ? $repo : new BookingRepository();
	}

	/**
	 * What a scan or typed text points to.
	 *
	 * @param string $scan QR text or typed code.
	 * @return array{id: int, code: string}
	 */
	public static function parse( string $scan ): array {
		$scan = trim( $scan );
		$out  = array(
			'id'   => 0,
			'code' => '',
		);
		if ( preg_match( '#^https?://#i', $scan ) ) {
			$query = (string) wp_parse_url( $scan, PHP_URL_QUERY );
			parse_str( $query, $args );
			if ( isset( $args['booking'] ) && is_scalar( $args['booking'] ) && ctype_digit( (string) $args['booking'] ) ) {
				$out['id'] = (int) $args['booking'];
			}
			return $out;
		}
		$code = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $scan ) );
		if ( preg_match( '/^BK[A-Z0-9]{4,18}$/', $code ) ) {
			$out['code'] = $code;
		}
		return $out;
	}

	/**
	 * Find the booking for a scan, with its check in state and any warning.
	 *
	 * @param string $scan QR text or typed code.
	 * @return array|WP_Error booking, checked_in (at, by) or null, warning, can.
	 */
	public function look( string $scan ) {
		$hit = self::parse( $scan );
		$id  = $hit['id'] ? $hit['id'] : ( '' !== $hit['code'] ? $this->repo->id_by_code( $hit['code'] ) : 0 );
		if ( ! $hit['id'] && '' === $hit['code'] ) {
			return new WP_Error( 'bookalia_checkin_unknown', sprintf( /* translators: %s: business word, like service or client. */ __( 'This QR code is not from Bookalia. Try again or type the %s code.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 400 ) );
		}
		$booking = $id ? $this->repo->find( $id ) : null;
		if ( ! $booking ) {
			return new WP_Error( 'bookalia_checkin_missing', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		return $this->state( $booking );
	}

	/**
	 * A booking with its check in state.
	 *
	 * @param array $booking Booking from the repository.
	 * @return array
	 */
	public function state( array $booking ): array {
		$today   = ( new DateTimeImmutable( 'now', AvailabilityLoader::timezone( '' ) ) )->format( 'Y-m-d' );
		$warning = '';
		$can     = true;
		if ( in_array( (string) $booking['status'], Statuses::free(), true ) ) {
			$warning = sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s is cancelled. It cannot be checked in.', 'bookalia' ), bookalia_term( 'booking' ) );
			$can     = false;
		} elseif ( (string) $booking['date'] !== $today ) {
			$warning = (string) $booking['date'] < $today ? sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s was on an earlier day.', 'bookalia' ), bookalia_term( 'booking' ) ) : sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s is for another day.', 'bookalia' ), bookalia_term( 'booking' ) );
		}
		return array(
			'booking'    => $booking,
			'checked_in' => self::last( (int) $booking['id'] ),
			'warning'    => $warning,
			'can'        => $can,
		);
	}

	/**
	 * Mark a booking as checked in.
	 *
	 * @param int    $id  Booking id.
	 * @param string $via How: "qr" or "code".
	 * @return array|WP_Error The new state, with already = true when it was checked in before.
	 */
	public function mark( int $id, string $via ) {
		$booking = $this->repo->find( $id );
		if ( ! $booking ) {
			return new WP_Error( 'bookalia_checkin_missing', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		$state = $this->state( $booking );
		if ( ! $state['can'] ) {
			return new WP_Error( 'bookalia_checkin_cancelled', $state['warning'], array( 'status' => 409 ) );
		}
		if ( $state['checked_in'] ) {
			return array_merge( $state, array( 'already' => true ) );
		}
		$via = in_array( $via, array( 'qr', 'code' ), true ) ? $via : 'code';
		if ( in_array( (string) $booking['status'], self::MOVES, true ) ) {
			$moved = ( new BookingService( $this->repo ) )->set_status( array( $id ), 'arrived' );
			if ( is_wp_error( $moved ) ) {
				return $moved;
			}
		}
		$this->repo->log( $id, 'checked_in', array( 'via' => $via ) );

		/**
		 * After a booking is checked in at the door.
		 *
		 * @param int    $id  Booking id.
		 * @param string $via "qr" or "code".
		 */
		do_action( 'bookalia_booking_checked_in', $id, $via );

		return array_merge( $this->state( (array) $this->repo->find( $id ) ), array( 'already' => false ) );
	}

	/**
	 * Undo a check in. Arrived goes back to Confirmed.
	 *
	 * @param int $id Booking id.
	 * @return array|WP_Error The new state.
	 */
	public function undo( int $id ) {
		$booking = $this->repo->find( $id );
		if ( ! $booking ) {
			return new WP_Error( 'bookalia_checkin_missing', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		if ( ! self::last( $id ) ) {
			return $this->state( $booking );
		}
		if ( 'arrived' === (string) $booking['status'] ) {
			$back = ( new BookingService( $this->repo ) )->set_status( array( $id ), 'confirmed' );
			if ( is_wp_error( $back ) ) {
				return $back;
			}
		}
		$this->repo->log( $id, 'check_in_undone' );
		return $this->state( (array) $this->repo->find( $id ) );
	}

	/**
	 * The last check in of a booking, unless it was undone after.
	 *
	 * @param int $id Booking id.
	 * @return array|null at (UTC), by.
	 */
	public static function last( int $id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live state at the door.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT h.action, h.created_at, COALESCE(u.display_name, \'\') AS by_name FROM %i h LEFT JOIN %i u ON u.ID = h.user_id WHERE h.booking_id = %d AND h.action IN (\'checked_in\', \'check_in_undone\') ORDER BY h.id DESC LIMIT 1', Schema::table( 'booking_history' ), $wpdb->users, $id ), ARRAY_A );
		if ( ! $row || 'checked_in' !== $row['action'] ) {
			return null;
		}
		return array(
			'at' => (string) $row['created_at'],
			'by' => (string) $row['by_name'],
		);
	}

	/**
	 * Check ins today (business day), newest first, for the history on the Scan screen.
	 *
	 * @param int $limit Most rows.
	 * @return array List of id, code, customer, service, time, at, by, undone.
	 */
	public static function today( int $limit = 50 ): array {
		global $wpdb;
		$zone   = AvailabilityLoader::timezone( '' );
		$start  = ( new DateTimeImmutable( 'today', $zone ) )->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		$sql    = 'SELECT h.booking_id, h.action, h.created_at, COALESCE(u.display_name, \'\') AS by_name, b.code, b.start_utc, c.first_name, c.last_name, COALESCE(s.name, \'\') AS service_name
			FROM %i h
			INNER JOIN %i b ON b.id = h.booking_id
			INNER JOIN %i i ON i.booking_id = b.id
			LEFT JOIN %i s ON s.id = i.service_id
			LEFT JOIN %i c ON c.id = b.customer_id
			LEFT JOIN %i u ON u.ID = h.user_id
			WHERE h.action IN (\'checked_in\', \'check_in_undone\') AND h.created_at >= %s' . \Bookalia\Core\Visible::sql( 'b.id' ) . '
			ORDER BY h.id DESC LIMIT %d';
		$args   = array( Schema::table( 'booking_history' ), Schema::table( 'bookings' ), Schema::table( 'booking_items' ), Schema::table( 'services' ), Schema::table( 'customers' ), $wpdb->users, $start );
		$args[] = max( 1, $limit );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Prepared here, live list.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$local = ( new DateTimeImmutable( (string) $r['start_utc'], new \DateTimeZone( 'UTC' ) ) )->setTimezone( $zone );
			$out[] = array(
				'id'       => (int) $r['booking_id'],
				'action'   => (string) $r['action'],
				'code'     => (string) $r['code'],
				'customer' => trim( (string) $r['first_name'] . ' ' . (string) $r['last_name'] ),
				'service'  => (string) $r['service_name'],
				'date'     => $local->format( 'Y-m-d' ),
				'time'     => $local->format( 'H:i' ),
				'at'       => (string) $r['created_at'],
				'by'       => (string) $r['by_name'],
			);
		}
		return $out;
	}
}
