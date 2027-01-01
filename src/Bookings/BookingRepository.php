<?php
/**
 * Reads and writes bookings, their items, extras and history.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\I18n\Multilingual;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Visible;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * All SQL for bookings lives here. Times are UTC "Y-m-d H:i:s". Money is in cents.
 * A booking has one or more items (a service with a staff member and a time).
 */
final class BookingRepository {

	/**
	 * Filter tabs on the Bookings page: key => statuses ("" means any).
	 */
	public const TABS = array( 'all', 'upcoming', 'pending', 'completed', 'cancelled' );

	/**
	 * Payment states.
	 */
	public const PAY = array( 'unpaid', 'paid', 'venue' );

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $db;

	/**
	 * Only the bookings the current user sees. Set by the admin screens.
	 *
	 * @var bool
	 */
	private bool $seen = false;

	/**
	 * Read only the bookings the current user sees (see Bookalia\Core\Visible).
	 *
	 * @return self
	 */
	public function seen(): self {
		$this->seen = true;
		return $this;
	}

	/**
	 * Set up.
	 *
	 * @param \wpdb|null $db Database. Leave out for the global one.
	 */
	public function __construct( $db = null ) {
		global $wpdb;
		$this->db = $db ? $db : $wpdb;
	}

	/**
	 * One booking with its items, extras and history.
	 *
	 * @param int $id Booking id.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		$rows = $this->select( array( 'b.id = %d' ), array( $id ), 1, 0 );
		if ( ! $rows ) {
			return null;
		}
		$item = $rows[0];

		$item['extras']  = $this->extras( (int) $item['item_id'] );
		$item['history'] = array_map(
			static function ( array $row ): array {
				$details = json_decode( (string) $row['details'], true );
				return array(
					'action'  => (string) $row['action'],
					'details' => is_array( $details ) ? $details : array(),
					'user'    => (string) $row['user_name'],
					'at'      => (string) $row['created_at'],
				);
			},
			(array) $this->db->get_results(
				$this->db->prepare(
					'SELECT h.action, h.details, h.created_at, COALESCE(u.display_name, \'\') AS user_name FROM %i h LEFT JOIN %i u ON u.ID = h.user_id WHERE h.booking_id = %d ORDER BY h.id DESC LIMIT 50',
					Schema::table( 'booking_history' ),
					$this->db->users,
					$id
				),
				ARRAY_A
			)
		);
		return $item;
	}

	/**
	 * The id of the booking with this code, like "BK7F3K9Q". Only bookings the current user sees when seen() is on.
	 *
	 * @param string $code Booking code.
	 * @return int 0 when there is none.
	 */
	public function id_by_code( string $code ): int {
		$rows = $this->select( array( 'b.code = %s' ), array( strtoupper( $code ) ), 1, 0 );
		return $rows ? (int) $rows[0]['id'] : 0;
	}

	/**
	 * A page of bookings, with counts for each tab.
	 *
	 * @param array $filters  tab, search, service, pay, from_utc, to_utc, after_utc, before_utc, sort (soonest or latest first).
	 * @param int   $page     Page from 1.
	 * @param int   $per_page Rows per page.
	 * @return array{items: array, found: int, total: int, counts: array<string, int>}
	 */
	public function list( array $filters, int $page = 1, int $per_page = 10 ): array {
		$now               = gmdate( 'Y-m-d H:i:s' );
		list( $w, $a )     = $this->where( $filters, $now );
		list( $tw, $targ ) = self::tab_where( (string) ( $filters['tab'] ?? 'all' ), $now );
		$sort              = (string) ( $filters['sort'] ?? '' );
		$asc               = '' === $sort ? 'upcoming' === (string) ( $filters['tab'] ?? '' ) : 'soonest' === $sort;
		$rows              = $this->select( array_merge( $w, $tw ), array_merge( $a, $targ ), $per_page, ( max( 1, $page ) - 1 ) * $per_page, $asc ? 'ASC' : 'DESC' );

		$counts = array();
		foreach ( self::TABS as $tab ) {
			list( $cw, $ca ) = self::tab_where( $tab, $now );
			$counts[ $tab ]  = $this->count( array_merge( $w, $cw ), array_merge( $a, $ca ) );
		}

		return array(
			'items'  => $rows,
			'found'  => $this->count( array_merge( $w, $tw ), array_merge( $a, $targ ) ),
			'total'  => $this->count( array(), array() ),
			'counts' => $counts,
		);
	}

	/**
	 * Bookings that touch a time range, for the calendar. Cancelled ones are left out.
	 *
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @param array  $filters  The same filters as the list.
	 * @return array
	 */
	public function range( string $from_utc, string $to_utc, array $filters = array() ): array {
		list( $where, $args ) = $this->where( $filters, $from_utc );

		array_push( $where, 'i.start_utc < %s', 'i.end_utc > %s' );
		array_push( $args, $to_utc, $from_utc );
		$hide = array_values( array_map( 'sanitize_key', Statuses::hidden_keys() ) );
		if ( $hide ) {
			$where[] = 'b.status NOT IN (' . implode( ',', array_fill( 0, count( $hide ), '%s' ) ) . ')';
			$args    = array_merge( $args, $hide );
		}
		return $this->select( $where, $args, 500, 0, 'ASC' );
	}

	/**
	 * The next booking that has not started.
	 *
	 * @param string $now_utc Now.
	 * @return array|null
	 */
	public function next( string $now_utc ): ?array {
		$rows = $this->select( array( 'b.start_utc > %s', "b.status NOT IN ('cancelled','no_show','completed')" ), array( $now_utc ), 1, 0, 'ASC' );
		return $rows ? $rows[0] : null;
	}

	/**
	 * How many bookings wait to be confirmed.
	 *
	 * @return int
	 */
	public function count_pending(): int {
		$keys = array_values( array_map( 'sanitize_key', Statuses::pending_keys() ) );
		$keys = $keys ? $keys : array( '' );
		return $this->count( array( 'b.status IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')' ), $keys );
	}

	/**
	 * Light rows for charts: start, value and service of every booking in a range,
	 * with cancelled and no-show ones left out. No row limit, so totals stay true.
	 *
	 * @param string $from_utc Start.
	 * @param string $to_utc   End.
	 * @return array<int, array{start_utc: string, total_cents: string, service_name: string}>
	 */
	public function stats( string $from_utc, string $to_utc ): array {
		$seen = $this->seen ? Visible::sql( 'b.id' ) : '';
		return (array) $this->db->get_results(
			$this->db->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $seen is a prepared condition or empty.
				'SELECT b.start_utc, b.total_cents, COALESCE(s.name, \'\') AS service_name FROM %i b INNER JOIN %i i ON i.booking_id = b.id LEFT JOIN %i s ON s.id = i.service_id WHERE b.start_utc >= %s AND b.start_utc < %s AND b.status NOT IN (\'cancelled\',\'no_show\')' . $seen,
				Schema::table( 'bookings' ),
				Schema::table( 'booking_items' ),
				Schema::table( 'services' ),
				$from_utc,
				$to_utc
			),
			ARRAY_A
		);
	}

	/**
	 * Add a booking and its item.
	 *
	 * @param array $booking customer_id, location_id, status, start_utc, end_utc, timezone, total_cents,
	 *                       extra_cents, paid_cents, pay_status, currency, source, private_note, customer_note.
	 * @param array $item    service_id, staff_id, start_utc, end_utc, duration_min, price_cents, people,
	 *                       extras (list of extra_id, qty, price_cents, duration_min).
	 * @return int Booking id, or 0.
	 */
	public function insert( array $booking, array $item ): int {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array_intersect_key( $booking, array_flip( array( 'customer_id', 'location_id', 'status', 'start_utc', 'end_utc', 'timezone', 'total_cents', 'extra_cents', 'paid_cents', 'pay_status', 'currency', 'source', 'private_note', 'customer_note', 'answers', 'manage_token_hash', 'locale', 'place', 'place_address', 'meeting_link' ) ) );

		$data['code']       = $this->new_code();
		$data['created_at'] = $now;
		$data['updated_at'] = $now;
		if ( ! $this->db->insert( Schema::table( 'bookings' ), $data ) ) {
			return 0;
		}
		$id = (int) $this->db->insert_id;

		$this->db->insert(
			Schema::table( 'booking_items' ),
			array(
				'booking_id'   => $id,
				'service_id'   => (int) $item['service_id'],
				'staff_id'     => $item['staff_id'] ? (int) $item['staff_id'] : null,
				'start_utc'    => (string) $item['start_utc'],
				'end_utc'      => (string) $item['end_utc'],
				'duration_min' => (int) $item['duration_min'],
				'price_cents'  => (int) $item['price_cents'],
				'people'       => max( 1, (int) ( $item['people'] ?? 1 ) ),
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		$item_id = (int) $this->db->insert_id;
		foreach ( (array) ( $item['extras'] ?? array() ) as $extra ) {
			$this->db->insert(
				Schema::table( 'booking_extras' ),
				array(
					'booking_item_id' => $item_id,
					'extra_id'        => (int) $extra['extra_id'],
					'qty'             => max( 1, (int) $extra['qty'] ),
					'price_cents'     => (int) $extra['price_cents'],
					'duration_min'    => (int) $extra['duration_min'],
					'created_at'      => $now,
					'updated_at'      => $now,
				)
			);
		}
		return $id;
	}

	/**
	 * Change booking fields.
	 *
	 * @param int   $id   Booking id.
	 * @param array $data Columns of the bookings table.
	 * @return bool
	 */
	public function update( int $id, array $data ): bool {
		$data = array_intersect_key( $data, array_flip( array( 'status', 'paid_cents', 'pay_status', 'private_note', 'customer_note', 'start_utc', 'end_utc', 'hold_until', 'ip' ) ) );
		if ( ! $data ) {
			return true;
		}
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		return false !== $this->db->update( Schema::table( 'bookings' ), $data, array( 'id' => $id ) );
	}

	/**
	 * Move a booking: its item and the booking times, and maybe its staff member.
	 *
	 * @param int    $id        Booking id.
	 * @param int    $item_id   Item id.
	 * @param string $start_utc New start.
	 * @param string $end_utc   New end.
	 * @param int    $staff_id  New staff id.
	 * @return bool
	 */
	public function move( int $id, int $item_id, string $start_utc, string $end_utc, int $staff_id ): bool {
		$now = gmdate( 'Y-m-d H:i:s' );
		$ok  = false !== $this->db->update(
			Schema::table( 'booking_items' ),
			array(
				'start_utc'  => $start_utc,
				'end_utc'    => $end_utc,
				'staff_id'   => $staff_id ? $staff_id : null,
				'updated_at' => $now,
			),
			array(
				'id'         => $item_id,
				'booking_id' => $id,
			)
		);
		return $ok && $this->update(
			$id,
			array(
				'start_utc' => $start_utc,
				'end_utc'   => $end_utc,
			)
		);
	}

	/**
	 * Save a booking changed in the admin: the booking row, its item and maybe its extras.
	 * Times that are null stay the same.
	 *
	 * @param int        $id      Booking id.
	 * @param int        $item_id Item id.
	 * @param array      $booking total_cents, pay_status, private_note, location_id, start_utc, end_utc.
	 * @param array      $item    service_id, staff_id, duration_min, price_cents, start_utc, end_utc.
	 * @param array|null $extras  New extras (extra_id, qty, price_cents, duration_min), or null to keep them.
	 * @return bool
	 */
	public function edit( int $id, int $item_id, array $booking, array $item, ?array $extras ): bool {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$row  = array(
			'total_cents'  => (int) $booking['total_cents'],
			'pay_status'   => (string) $booking['pay_status'],
			'private_note' => (string) $booking['private_note'],
			'location_id'  => $booking['location_id'] ? (int) $booking['location_id'] : null,
			'updated_at'   => $now,
		);
		$part = array(
			'service_id'   => (int) $item['service_id'],
			'staff_id'     => $item['staff_id'] ? (int) $item['staff_id'] : null,
			'duration_min' => (int) $item['duration_min'],
			'price_cents'  => (int) $item['price_cents'],
			'updated_at'   => $now,
		);
		if ( ! empty( $booking['start_utc'] ) && ! empty( $booking['end_utc'] ) ) {
			$row['start_utc']  = (string) $booking['start_utc'];
			$row['end_utc']    = (string) $booking['end_utc'];
			$part['start_utc'] = (string) $item['start_utc'];
			$part['end_utc']   = (string) $item['end_utc'];
		}
		$ok = false !== $this->db->update( Schema::table( 'bookings' ), $row, array( 'id' => $id ) );
		$ok = $ok && false !== $this->db->update(
			Schema::table( 'booking_items' ),
			$part,
			array(
				'id'         => $item_id,
				'booking_id' => $id,
			)
		);
		if ( $ok && null !== $extras ) {
			$this->db->delete( Schema::table( 'booking_extras' ), array( 'booking_item_id' => $item_id ) );
			foreach ( $extras as $extra ) {
				$this->db->insert(
					Schema::table( 'booking_extras' ),
					array(
						'booking_item_id' => $item_id,
						'extra_id'        => (int) $extra['extra_id'],
						'qty'             => max( 1, (int) $extra['qty'] ),
						'price_cents'     => (int) $extra['price_cents'],
						'duration_min'    => (int) $extra['duration_min'],
						'created_at'      => $now,
						'updated_at'      => $now,
					)
				);
			}
		}
		return $ok;
	}

	/**
	 * Write a history line.
	 *
	 * @param int    $id      Booking id.
	 * @param string $action  What happened, like "created" or "status".
	 * @param array  $details More about it.
	 * @return void
	 */
	public function log( int $id, string $action, array $details = array() ): void {
		$now = gmdate( 'Y-m-d H:i:s' );
		$this->db->insert(
			Schema::table( 'booking_history' ),
			array(
				'booking_id' => $id,
				'user_id'    => get_current_user_id() ? get_current_user_id() : null,
				'action'     => $action,
				'details'    => wp_json_encode( $details ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
	}

	/**
	 * The latest finished payment of a booking.
	 *
	 * @param int $id Booking id.
	 * @return array|null method, gateway, gateway_ref, amount_cents.
	 */
	public function last_payment( int $id ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( "SELECT method, gateway, gateway_ref, amount_cents FROM %i WHERE booking_id = %d AND status = 'paid' ORDER BY id DESC LIMIT 1", Schema::table( 'payments' ), $id ),
			ARRAY_A
		);
		return $row ? (array) $row : null;
	}

	/**
	 * Record a payment taken by hand.
	 *
	 * @param int    $id       Booking id.
	 * @param int    $customer Customer id.
	 * @param int    $cents    Amount.
	 * @param string $currency Currency.
	 * @param string $method   How, like "cash" or "card".
	 * @param string $gateway  "manual", "stripe" or "paypal".
	 * @param string $ref      The gateway's own id.
	 * @param string $status   "paid" or "pending".
	 * @return int Payment id.
	 */
	public function add_payment( int $id, int $customer, int $cents, string $currency, string $method, string $gateway = 'manual', string $ref = '', string $status = 'paid' ): int {
		$now = gmdate( 'Y-m-d H:i:s' );
		$this->db->insert(
			Schema::table( 'payments' ),
			array(
				'booking_id'   => $id,
				'customer_id'  => $customer ? $customer : null,
				'amount_cents' => $cents,
				'currency'     => $currency,
				'method'       => $method,
				'gateway'      => $gateway,
				'gateway_ref'  => $ref,
				'status'       => $status,
				'kind'         => 'full',
				'paid_at_utc'  => 'paid' === $status ? $now : null,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		return (int) $this->db->insert_id;
	}

	/**
	 * The open (pending) gateway payment of a booking.
	 *
	 * @param int $id Booking id.
	 * @return array|null id, gateway, gateway_ref, amount_cents, currency.
	 */
	public function pending_payment( int $id ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT id, gateway, gateway_ref, amount_cents, currency FROM %i WHERE booking_id = %d AND status = %s ORDER BY id DESC LIMIT 1', Schema::table( 'payments' ), $id, 'pending' ), ARRAY_A );
		return $row ? (array) $row : null;
	}

	/**
	 * Change a payment.
	 *
	 * @param int   $payment_id Payment id.
	 * @param array $data       status, gateway_ref.
	 * @return void
	 */
	public function update_payment( int $payment_id, array $data ): void {
		$data = array_intersect_key( $data, array_flip( array( 'status', 'gateway_ref' ) ) );
		if ( isset( $data['status'] ) && 'paid' === $data['status'] ) {
			$data['paid_at_utc'] = gmdate( 'Y-m-d H:i:s' );
		}
		$data['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		$this->db->update( Schema::table( 'payments' ), $data, array( 'id' => $payment_id ) );
	}

	/**
	 * Which of these booking ids exist.
	 *
	 * @param int[] $ids Ids.
	 * @return int[]
	 */
	public function existing( array $ids ): array {
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		return array_map( 'intval', (array) $this->db->get_col( $this->db->prepare( "SELECT id FROM %i WHERE id IN ($in)", array_merge( array( Schema::table( 'bookings' ) ), $ids ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is only %d placeholders.
	}

	/**
	 * Rows with the joined names, as API items.
	 *
	 * @param string[] $where  SQL parts with placeholders.
	 * @param array    $args   Values.
	 * @param int      $limit  Limit.
	 * @param int      $offset Offset.
	 * @param string   $order  ASC or DESC by start.
	 * @return array
	 */
	private function select( array $where, array $args, int $limit, int $offset, string $order = 'DESC' ): array {
		$seen = $this->seen ? Visible::condition( 'b.id' ) : '';
		if ( '' !== $seen ) {
			$where[] = $seen;
		}
		$order = 'ASC' === $order ? 'ASC' : 'DESC';
		$sql   = 'SELECT b.*, i.id AS item_id, i.service_id, i.staff_id, i.duration_min, i.price_cents, i.people,
				COALESCE(s.name, \'\') AS service_name, COALESCE(st.name, \'\') AS staff_name, COALESCE(st.color, \'\') AS staff_color,
				COALESCE(l.name, \'\') AS location_name, c.first_name, c.last_name, c.email AS customer_email, c.phone_code, c.phone AS customer_phone, c.note AS customer_profile_note
			FROM %i b
			INNER JOIN %i i ON i.booking_id = b.id
			LEFT JOIN %i s ON s.id = i.service_id
			LEFT JOIN %i st ON st.id = i.staff_id
			LEFT JOIN %i l ON l.id = b.location_id
			LEFT JOIN %i c ON c.id = b.customer_id' . ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' ) . " ORDER BY b.start_utc $order, b.id $order LIMIT %d OFFSET %d";

		$rows = (array) $this->db->get_results(
			$this->db->prepare( $sql, array_merge( self::tables(), $args, array( $limit, $offset ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from fixed parts with placeholders.
			ARRAY_A
		);
		return array_map( array( self::class, 'item' ), $rows );
	}

	/**
	 * How many bookings match.
	 *
	 * @param string[] $where SQL parts.
	 * @param array    $args  Values.
	 * @return int
	 */
	private function count( array $where, array $args ): int {
		$seen = $this->seen ? Visible::condition( 'b.id' ) : '';
		if ( '' !== $seen ) {
			$where[] = $seen;
		}
		$sql = 'SELECT COUNT(DISTINCT b.id) FROM %i b INNER JOIN %i i ON i.booking_id = b.id LEFT JOIN %i s ON s.id = i.service_id LEFT JOIN %i st ON st.id = i.staff_id LEFT JOIN %i l ON l.id = b.location_id LEFT JOIN %i c ON c.id = b.customer_id' . ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' );
		return (int) $this->db->get_var( $this->db->prepare( $sql, array_merge( self::tables(), $args ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from fixed parts with placeholders.
	}

	/**
	 * List filters that match one id: the filter's name => its column of the booked items.
	 *
	 * @return array<string, string>
	 */
	public static function matches(): array {
		/**
		 * List filters that match one id.
		 *
		 * @param array<string, string> $matches Filter name => column of the booking_items table.
		 */
		return array_filter( array_map( 'strval', (array) apply_filters( 'bookalia_bookings_matches', array( 'service' => 'service_id' ) ) ) );
	}

	/**
	 * The filters as SQL.
	 *
	 * @param array  $filters Filters.
	 * @param string $now     Now, UTC.
	 * @return array{0: string[], 1: array}
	 */
	private function where( array $filters, string $now ): array {
		$where = array();
		$args  = array();
		$q     = trim( (string) ( $filters['search'] ?? '' ) );
		if ( '' !== $q ) {
			$like   = '%' . $this->db->esc_like( ltrim( $q, '#' ) ) . '%';
			$digits = preg_replace( '/\D+/', '', $q );
			$part   = '(b.code LIKE %s OR CONCAT(c.first_name, \' \', c.last_name) LIKE %s OR s.name LIKE %s';
			$args   = array_merge( $args, array( $like, $like, $like ) );
			// No finding by an email or phone the person may not see.
			$contact = ! is_user_logged_in() || current_user_can( \Bookalia\Core\Capabilities::cap( 'customers', 'view' ) );
			if ( $contact ) {
				$part  .= ' OR c.email LIKE %s';
				$args[] = $like;
			}
			if ( ctype_digit( ltrim( $q, '#' ) ) ) {
				$part  .= ' OR b.id = %d';
				$args[] = (int) ltrim( $q, '#' );
			}
			if ( $contact && strlen( (string) $digits ) >= 4 ) {
				$part  .= ' OR c.phone_key LIKE %s';
				$args[] = '%' . $this->db->esc_like( (string) $digits ) . '%';
			}
			$where[] = $part . ')';
		}
		foreach ( self::matches() as $key => $column ) {
			if ( ! empty( $filters[ $key ] ) ) {
				$where[] = 'i.%i = %d';
				array_push( $args, $column, (int) $filters[ $key ] );
			}
		}
		if ( ! empty( $filters['pay'] ) && in_array( $filters['pay'], self::PAY, true ) ) {
			$where[] = 'b.pay_status = %s';
			$args[]  = (string) $filters['pay'];
		}
		if ( ! empty( $filters['customer'] ) ) {
			$where[] = 'b.customer_id = %d';
			$args[]  = (int) $filters['customer'];
		}
		if ( ! empty( $filters['from_utc'] ) ) {
			$where[] = 'b.start_utc >= %s';
			$args[]  = (string) $filters['from_utc'];
		}
		if ( ! empty( $filters['to_utc'] ) ) {
			$where[] = 'b.start_utc < %s';
			$args[]  = (string) $filters['to_utc'];
		}
		if ( 'upcoming' === ( $filters['when'] ?? '' ) ) {
			$where[] = 'b.end_utc > %s';
			$args[]  = $now;
		} elseif ( 'past' === ( $filters['when'] ?? '' ) ) {
			$where[] = 'b.end_utc <= %s';
			$args[]  = $now;
		}
		return array( $where, $args );
	}


	/**
	 * One tab as SQL.
	 *
	 * @param string $tab Tab key.
	 * @param string $now Now, UTC.
	 * @return array{0: string[], 1: array}
	 */
	private static function tab_where( string $tab, string $now ): array {
		switch ( $tab ) {
			case 'upcoming':
				return array( array( 'b.end_utc > %s', "b.status NOT IN ('cancelled','no_show','completed')" ), array( $now ) );
			case 'pending':
				$keys = array_values( array_map( 'sanitize_key', Statuses::pending_keys() ) );
				$keys = $keys ? $keys : array( '' );
				return array( array( 'b.status IN (' . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')' ), $keys );
			case 'completed':
				return array( array( "b.status = 'completed'" ), array() );
			case 'cancelled':
				return array( array( "b.status IN ('cancelled','no_show')" ), array() );
			default:
				return array( array(), array() );
		}
	}

	/**
	 * Table names in the order the queries use them.
	 *
	 * @return string[]
	 */
	private static function tables(): array {
		return array( Schema::table( 'bookings' ), Schema::table( 'booking_items' ), Schema::table( 'services' ), Schema::table( 'staff' ), Schema::table( 'locations' ), Schema::table( 'customers' ) );
	}

	/**
	 * Extras of one item.
	 *
	 * @param int $item_id Item id.
	 * @return array
	 */
	private function extras( int $item_id ): array {
		$rows = (array) $this->db->get_results(
			$this->db->prepare(
				'SELECT e.extra_id, e.qty, e.price_cents, e.duration_min, COALESCE(x.name, \'\') AS name FROM %i e LEFT JOIN %i x ON x.id = e.extra_id WHERE e.booking_item_id = %d ORDER BY e.id',
				Schema::table( 'booking_extras' ),
				Schema::table( 'service_extras' ),
				$item_id
			),
			ARRAY_A
		);
		return array_map(
			static function ( array $row ): array {
				return array(
					'id'           => (int) $row['extra_id'],
					'name'         => Multilingual::row( 'service_extras', (int) $row['extra_id'], 'name', (string) $row['name'] ),
					'qty'          => (int) $row['qty'],
					'price_cents'  => (int) $row['price_cents'],
					'duration_min' => (int) $row['duration_min'],
				);
			},
			$rows
		);
	}

	/**
	 * A unique booking code like "BK7F3K9Q".
	 *
	 * @return string
	 */
	private function new_code(): string {
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
		do {
			$code = 'BK';
			for ( $i = 0; $i < 6; $i++ ) {
				$code .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
			}
			$taken = (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE code = %s', Schema::table( 'bookings' ), $code ) );
		} while ( $taken );
		return $code;
	}

	/**
	 * A database row as an API item.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function item( array $row ): array {
		$utc  = new DateTimeZone( 'UTC' );
		$zone = self::zone( (string) $row['timezone'] );
		$s    = new DateTimeImmutable( (string) $row['start_utc'], $utc );
		$e    = new DateTimeImmutable( (string) $row['end_utc'], $utc );
		$name = trim( (string) $row['first_name'] . ' ' . (string) $row['last_name'] );
		return array(
			'id'            => (int) $row['id'],
			'code'          => (string) $row['code'],
			'item_id'       => (int) $row['item_id'],
			'status'        => (string) $row['status'],
			'start'         => $s->format( DATE_ATOM ),
			'end'           => $e->format( DATE_ATOM ),
			'date'          => $s->setTimezone( $zone )->format( 'Y-m-d' ),
			'time'          => $s->setTimezone( $zone )->format( 'H:i' ),
			'end_time'      => $e->setTimezone( $zone )->format( 'H:i' ),
			'timezone'      => $zone->getName(),
			'duration_min'  => (int) $row['duration_min'],
			'customer_id'   => (int) $row['customer_id'],
			'customer'      => '' !== $name ? $name : __( 'Guest', 'bookalia' ),
			'email'         => (string) ( $row['customer_email'] ?? '' ),
			'phone'         => '' !== (string) ( $row['customer_phone'] ?? '' ) ? trim( (string) ( $row['phone_code'] ?? '' ) . ' ' . (string) $row['customer_phone'] ) : '',
			'profile_note'  => (string) ( $row['customer_profile_note'] ?? '' ),
			'service_id'    => (int) $row['service_id'],
			'service'       => Multilingual::row( 'services', (int) $row['service_id'], 'name', (string) $row['service_name'] ),
			'staff_id'      => (int) $row['staff_id'],
			'staff'         => (string) $row['staff_name'],
			'staff_color'   => (string) $row['staff_color'],
			'location_id'   => (int) $row['location_id'],
			'location'      => Multilingual::row( 'locations', (int) $row['location_id'], 'name', (string) $row['location_name'] ),
			'people'        => (int) $row['people'],
			'price_cents'   => (int) $row['price_cents'],
			'total_cents'   => (int) $row['total_cents'],
			'extra_cents'   => (int) $row['extra_cents'],
			'paid_cents'    => (int) $row['paid_cents'],
			'pay_status'    => (string) $row['pay_status'],
			'currency'      => (string) $row['currency'],
			'source'        => (string) $row['source'],
			'note'          => (string) $row['private_note'],
			'customer_note' => (string) $row['customer_note'],
			'answers'       => self::answers( $row['answers'] ?? null ),
			'locale'        => (string) ( $row['locale'] ?? '' ),
			'place'         => '' !== (string) ( $row['place'] ?? '' ) ? (string) $row['place'] : 'business',
			'place_address' => (string) ( $row['place_address'] ?? '' ),
			'meeting_link'  => (string) ( $row['meeting_link'] ?? '' ),
			'ip'            => (string) ( $row['ip'] ?? '' ),
			'created_at'    => (string) $row['created_at'],
		);
	}

	/**
	 * Saved answers to the booking form questions.
	 *
	 * @param mixed $json JSON.
	 * @return array<int, array{label: string, value: string}>
	 */
	private static function answers( $json ): array {
		$list = json_decode( (string) $json, true );
		$out  = array();
		foreach ( is_array( $list ) ? $list : array() as $a ) {
			if ( is_array( $a ) && isset( $a['label'], $a['value'] ) ) {
				$one = array(
					'id'    => (int) ( $a['id'] ?? 0 ),
					'label' => (string) $a['label'],
					'value' => (string) $a['value'],
				);
				// An add-on's file answer keeps its private file key and type.
				if ( isset( $a['file'] ) && preg_match( '/^[a-f0-9]{32}$/', (string) $a['file'] ) ) {
					$one['file']      = (string) $a['file'];
					$one['file_type'] = sanitize_key( (string) ( $a['file_type'] ?? '' ) );
				}
				$out[] = $one;
			}
		}
		return FormFields::sort_answers( $out );
	}

	/**
	 * A time zone, or UTC when the name is bad.
	 *
	 * @param string $name Name.
	 * @return DateTimeZone
	 */
	private static function zone( string $name ): DateTimeZone {
		try {
			return new DateTimeZone( '' !== $name ? $name : 'UTC' );
		} catch ( \Exception $e ) {
			return new DateTimeZone( 'UTC' );
		}
	}
}
