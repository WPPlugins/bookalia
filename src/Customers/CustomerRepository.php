<?php
/**
 * Reads and writes customers and customer groups.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables. Every query is prepared.

/**
 * All SQL for customers lives here. Visits, spend and no-shows come from the
 * bookings table, so they are always right.
 */
final class CustomerRepository {

	/**
	 * Columns people can set on the customers table.
	 */
	public const COLUMNS = array( 'wp_user_id', 'first_name', 'last_name', 'email', 'phone_code', 'phone', 'birthday', 'gender', 'group_id', 'photo_id', 'note', 'health_note', 'marketing_ok', 'welcome', 'source', 'status', 'address', 'address_parts', 'tags', 'reminders', 'profile' );

	/**
	 * Booking status that counts as a visit.
	 */
	public const VISIT_STATUS = 'completed';

	/**
	 * Booking status for a no-show.
	 */
	public const NO_SHOW_STATUS = 'no_show';

	/**
	 * Sort keys for lists.
	 */
	public const SORTS = array( '', 'name', 'visits', 'spent' );

	/**
	 * Tag keys for lists: new (0 or 1 visit), regular (2 or more), missed (2 or more no-shows).
	 */
	public const TAGS = array( '', 'new', 'regular', 'missed' );

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $db;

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
	 * One customer, with the health note and the linked WordPress user.
	 *
	 * @param int $id Customer id.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		$rows = $this->select( array( 'c.id = %d' ), array( $id ), '', 1, 0 );
		if ( ! $rows ) {
			return null;
		}
		return $this->item( $rows[0], true );
	}

	/**
	 * A page of customers.
	 *
	 * @param array $filters  search, group ("" all, "none" or an id), tag, sort.
	 * @param int   $page     Page number, from 1.
	 * @param int   $per_page Rows per page.
	 * @return array{items: array, found: int, total: int}
	 */
	public function list( array $filters, int $page = 1, int $per_page = 50 ): array {
		list( $where, $args ) = $this->where( $filters );
		$rows                 = $this->select( $where, $args, (string) ( $filters['sort'] ?? '' ), $per_page, ( max( 1, $page ) - 1 ) * $per_page );

		return array(
			'items' => array_map(
				function ( array $row ): array {
					return $this->item( $row, false );
				},
				$rows
			),
			'found' => $this->count( $where, $args ),
			'total' => $this->count_all(),
		);
	}

	/**
	 * Customers for a download, with the group name and visit totals.
	 *
	 * @param array $filters Same as list(), plus from and to (UTC "Y-m-d H:i:s"):
	 *                       customers who joined or visited in that range.
	 * @return array<int, array>
	 */
	public function export_rows( array $filters ): array {
		list( $where, $args ) = $this->where( $filters );
		if ( ! empty( $filters['from'] ) && ! empty( $filters['to'] ) ) {
			// The last visit comes from bookings.
			if ( ! is_user_logged_in() || ( current_user_can( \Bookalia\Core\Capabilities::cap( 'bookings', 'view' ) ) && \Bookalia\Core\Visible::everything() ) ) {
				$where[] = '((c.created_at BETWEEN %s AND %s) OR (s.last_visit BETWEEN %s AND %s))';
				array_push( $args, $filters['from'], $filters['to'], $filters['from'], $filters['to'] );
			} else {
				$where[] = 'c.created_at BETWEEN %s AND %s';
				array_push( $args, $filters['from'], $filters['to'] );
			}
		}
		$rows = $this->select( $where, $args, (string) ( $filters['sort'] ?? 'name' ), 0, 0 );
		return array_map(
			function ( array $row ): array {
				return $this->item( $row, true );
			},
			$rows
		);
	}

	/**
	 * Every tag the owner uses, with how many customers have it, most used first.
	 *
	 * @return array<int, array{name: string, n: int}>
	 */
	public function all_tags(): array {
		$counts = array();
		$names  = array();
		foreach ( (array) $this->db->get_col( $this->db->prepare( "SELECT tags FROM %i WHERE tags <> ''", Schema::table( 'customers' ) ) ) as $text ) {
			foreach ( CustomerValidator::tags_list( (string) $text ) as $tag ) {
				$key            = mb_strtolower( $tag );
				$counts[ $key ] = ( $counts[ $key ] ?? 0 ) + 1;
				$names[ $key ]  = $names[ $key ] ?? $tag;
			}
		}
		arsort( $counts );
		$out = array();
		foreach ( $counts as $key => $n ) {
			$out[] = array(
				'name' => $names[ $key ],
				'n'    => $n,
			);
		}
		return $out;
	}

	/**
	 * How many customers there are.
	 *
	 * @return int
	 */
	public function count_all(): int {
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'customers' ) ) );
	}

	/**
	 * Create or update a customer.
	 *
	 * @param array $data Cleaned customer fields.
	 * @param int   $id   Customer id, or 0 to create one.
	 * @return int Customer id, or 0 when saving failed.
	 */
	public function save( array $data, int $id = 0 ): int {
		$now    = gmdate( 'Y-m-d H:i:s' );
		$fields = array_intersect_key( $data, array_flip( self::COLUMNS ) );
		if ( array_key_exists( 'phone', $fields ) ) {
			$fields['phone_key'] = CustomerValidator::phone_key( (string) $fields['phone'] );
		}
		if ( array_key_exists( 'tags', $fields ) && ! is_string( $fields['tags'] ) ) {
			$fields['tags'] = CustomerValidator::tags_text( CustomerValidator::tags( $fields['tags'] ) );
		}
		if ( array_key_exists( 'profile', $fields ) && is_array( $fields['profile'] ) ) {
			$fields['profile'] = $fields['profile'] ? (string) wp_json_encode( $fields['profile'] ) : null;
		}
		if ( array_key_exists( 'address_parts', $fields ) ) {
			$fields['address_parts'] = is_array( $fields['address_parts'] ) && ! Address::is_empty( $fields['address_parts'] ) ? (string) wp_json_encode( Address::clean( $fields['address_parts'] ) ) : null;
		} elseif ( array_key_exists( 'address', $fields ) ) {
			// The address was typed as one text (the team's customer form): the old parts no longer match.
			$fields['address_parts'] = null;
		}
		if ( array_key_exists( 'birthday', $fields ) && '' === (string) $fields['birthday'] ) {
			$fields['birthday'] = null;
		}
		foreach ( array( 'group_id', 'photo_id', 'wp_user_id' ) as $key ) {
			if ( array_key_exists( $key, $fields ) && ! $fields[ $key ] ) {
				$fields[ $key ] = null;
			}
		}
		foreach ( array( 'marketing_ok', 'welcome', 'reminders' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				$fields[ $key ] = $fields[ $key ] ? 1 : 0;
			}
		}
		$fields['updated_at'] = $now;

		if ( $id > 0 ) {
			if ( false === $this->db->update( Schema::table( 'customers' ), $fields, array( 'id' => $id ) ) ) {
				return 0;
			}
			self::saved( $id, $fields, false );
			return $id;
		}
		$fields['created_at'] = $now;
		if ( ! $this->db->insert( Schema::table( 'customers' ), $fields ) ) {
			return 0;
		}
		$id = (int) $this->db->insert_id;
		self::saved( $id, $fields, true );
		return $id;
	}

	/**
	 * Tell add-ons a customer was saved.
	 *
	 * @param int   $id      Customer id.
	 * @param array $fields  Columns that were saved.
	 * @param bool  $created True for a new customer.
	 * @return void
	 */
	private static function saved( int $id, array $fields, bool $created ): void {
		/**
		 * After a customer is created or changed. Add-ons can send them to a mailing list
		 * when `marketing_ok` is in the saved fields, for example.
		 *
		 * @param int   $id      Customer id.
		 * @param array $fields  Columns that were saved.
		 * @param bool  $created True for a new customer.
		 */
		do_action( 'bookalia_customer_saved', $id, $fields, $created );
	}

	/**
	 * Delete a customer. Their bookings stay, without a customer.
	 *
	 * @param int $id Customer id.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		$deleted = (int) $this->db->delete( Schema::table( 'customers' ), array( 'id' => $id ), array( '%d' ) );
		foreach ( array( 'bookings', 'payments' ) as $table ) {
			$this->db->query( $this->db->prepare( 'UPDATE %i SET customer_id = NULL WHERE customer_id = %d', Schema::table( $table ), $id ) );
		}
		// An unused "Your account is ready" link of this customer stops working.
		AutoAccount::forget_invite( $id );
		return $deleted > 0;
	}

	/**
	 * The same person: first by email, then by mobile (last 9 digits).
	 *
	 * @param string $email     Email, lower case.
	 * @param string $phone_key Key from CustomerValidator::phone_key().
	 * @param int    $except    Customer id to skip, for edits.
	 * @param string $mode      either (email, then mobile), email, phone, or both (the same row has both).
	 * @return array{id: int, name: string, by: string}|null
	 */
	public function match( string $email, string $phone_key, int $except = 0, string $mode = 'either' ): ?array {
		$table = Schema::table( 'customers' );
		if ( 'both' === $mode ) {
			if ( '' === $email || '' === $phone_key ) {
				return null;
			}
			$row = $this->db->get_row( $this->db->prepare( 'SELECT id, first_name, last_name, marketing_ok FROM %i WHERE LOWER(email) = %s AND phone_key = %s AND id <> %d ORDER BY id ASC LIMIT 1', $table, $email, $phone_key, $except ), ARRAY_A );
			return $row ? self::matched( $row, 'both' ) : null;
		}
		$tries = array(
			'email' => array( 'LOWER(email) = %s', $email ),
			'phone' => array( 'phone_key = %s', $phone_key ),
		);
		if ( 'email' === $mode || 'phone' === $mode ) {
			$tries = array( $mode => $tries[ $mode ] );
		}
		foreach ( $tries as $by => $try ) {
			if ( '' === $try[1] ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $try[0] is fixed text with a placeholder.
			$row = $this->db->get_row( $this->db->prepare( "SELECT id, first_name, last_name, marketing_ok FROM %i WHERE {$try[0]} AND id <> %d ORDER BY id ASC LIMIT 1", $table, $try[1], $except ), ARRAY_A );
			if ( $row ) {
				return self::matched( $row, $by );
			}
		}
		return null;
	}

	/**
	 * The customer a visitor's contact details belong to: the one with the email they typed.
	 * Anyone can type or save a mobile number that is not theirs, so a mobile never leads to a
	 * customer with another email, or with none: the visit would show with that person, and the
	 * emails would go to them or to nobody.
	 *
	 * @param string $email     Email the visitor typed, lower case.
	 * @param string $phone_key Key from CustomerValidator::phone_key().
	 * @param string $mode      "both" when the mobile must be the same too, as in match().
	 * @return array{id: int, name: string, by: string}|null
	 */
	public function match_visitor( string $email, string $phone_key, string $mode = 'email' ): ?array {
		if ( '' === $email && '' !== $phone_key ) {
			// Booked with a mobile only: someone we know by that mobile alone, never an account.
			$row = $this->db->get_row( $this->db->prepare( "SELECT id, first_name, last_name, marketing_ok FROM %i WHERE phone_key = %s AND COALESCE(email, '') = '' AND COALESCE(wp_user_id, 0) = 0 ORDER BY id ASC LIMIT 1", Schema::table( 'customers' ), $phone_key ), ARRAY_A );
			return $row ? self::matched( $row, 'phone' ) : null;
		}
		return $this->match( $email, $phone_key, 0, 'both' === $mode ? 'both' : 'email' );
	}

	/**
	 * Every customer with an email. One email can have more customers when people are told apart by phone.
	 *
	 * @param string $email Email.
	 * @return int[]
	 */
	public function with_email( string $email ): array {
		$email = strtolower( trim( $email ) );
		return '' === $email ? array() : array_map( 'intval', (array) $this->db->get_col( $this->db->prepare( 'SELECT id FROM %i WHERE LOWER(email) = %s ORDER BY id ASC', Schema::table( 'customers' ), $email ) ) );
	}

	/**
	 * A match result.
	 *
	 * @param array  $row Row.
	 * @param string $by  How it matched.
	 * @return array
	 */
	private static function matched( array $row, string $by ): array {
		return array(
			'id'           => (int) $row['id'],
			'name'         => trim( $row['first_name'] . ' ' . $row['last_name'] ),
			'by'           => $by,
			'marketing_ok' => ! empty( $row['marketing_ok'] ),
		);
	}

	/**
	 * The customer id linked to a WordPress user.
	 *
	 * @param int $wp_user_id WordPress user id.
	 * @return int Customer id, or 0.
	 */
	public function id_for_user( int $wp_user_id ): int {
		if ( $wp_user_id <= 0 ) {
			return 0;
		}
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE wp_user_id = %d ORDER BY id ASC LIMIT 1', Schema::table( 'customers' ), $wp_user_id ) );
	}

	/**
	 * Name of the customer linked to a WordPress user, or "".
	 *
	 * @param int $wp_user_id WordPress user id.
	 * @param int $except     Customer id to skip, for edits.
	 * @return string
	 */
	public function linked_to( int $wp_user_id, int $except = 0 ): string {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT first_name, last_name FROM %i WHERE wp_user_id = %d AND id <> %d LIMIT 1', Schema::table( 'customers' ), $wp_user_id, $except ),
			ARRAY_A
		);
		return $row ? trim( $row['first_name'] . ' ' . $row['last_name'] ) : '';
	}

	/**
	 * Every group with how many customers are in it.
	 *
	 * @return array<int, array{id: int, name: string, color: string, count: int}>
	 */
	public function groups(): array {
		$rows = $this->db->get_results(
			$this->db->prepare(
				'SELECT g.id, g.name, g.color, COUNT(c.id) AS n FROM %i g LEFT JOIN %i c ON c.group_id = g.id GROUP BY g.id, g.name, g.color, g.sort ORDER BY g.sort ASC, g.name ASC',
				Schema::table( 'customer_groups' ),
				Schema::table( 'customers' )
			),
			ARRAY_A
		);
		return array_map(
			static function ( array $row ): array {
				return array(
					'id'    => (int) $row['id'],
					'name'  => (string) $row['name'],
					'color' => (string) $row['color'],
					'count' => (int) $row['n'],
				);
			},
			(array) $rows
		);
	}

	/**
	 * Whether a group exists.
	 *
	 * @param int $id Group id.
	 * @return bool
	 */
	public function group_exists( int $id ): bool {
		return $id > 0 && (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', Schema::table( 'customer_groups' ), $id ) ) > 0;
	}

	/**
	 * Id of the group with this name (not case sensitive). Adds the group when it is new.
	 *
	 * @param string $name Group name.
	 * @return int 0 for an empty name or "None".
	 */
	public function group_id( string $name ): int {
		$name = trim( sanitize_text_field( $name ) );
		if ( '' === $name || 'none' === strtolower( $name ) ) {
			return 0;
		}
		$table = Schema::table( 'customer_groups' );
		$id    = (int) $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE LOWER(name) = LOWER(%s) LIMIT 1', $table, $name ) );
		if ( $id ) {
			return $id;
		}
		$now  = gmdate( 'Y-m-d H:i:s' );
		$sort = (int) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(MAX(sort), -1) + 1 FROM %i', $table ) );
		$this->db->insert(
			$table,
			array(
				'name'       => mb_substr( $name, 0, 191 ),
				'color'      => '',
				'sort'       => $sort,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return (int) $this->db->insert_id;
	}

	/**
	 * WHERE parts for the list filters.
	 *
	 * @param array $filters search, group, tag.
	 * @return array{0: string[], 1: array}
	 */
	private function where( array $filters ): array {
		$where  = array( '1=1' );
		$args   = array();
		$search = trim( (string) ( $filters['search'] ?? '' ) );
		if ( '' !== $search ) {
			$like    = '%' . $this->db->esc_like( $search ) . '%';
			$parts   = array( "CONCAT(c.first_name, ' ', c.last_name) LIKE %s", 'c.email LIKE %s', 'c.phone LIKE %s', 'c.note LIKE %s' );
			$args    = array( $like, $like, $like, $like );
			$digits  = preg_replace( '/\D+/', '', $search );
			$parts[] = strlen( (string) $digits ) >= 3 ? 'c.phone_key LIKE %s' : '0=1';
			if ( strlen( (string) $digits ) >= 3 ) {
				$args[] = '%' . $this->db->esc_like( substr( (string) $digits, -9 ) ) . '%';
			}
			$where[] = '(' . implode( ' OR ', $parts ) . ')';
		}

		$group = (string) ( $filters['group'] ?? '' );
		if ( 'none' === $group ) {
			$where[] = '(c.group_id IS NULL OR c.group_id = 0)';
		} elseif ( ctype_digit( $group ) && (int) $group > 0 ) {
			$where[] = 'c.group_id = %d';
			$args[]  = (int) $group;
		}

		$tag = (string) ( $filters['tag'] ?? '' );
		if ( 'new' === $tag ) {
			$where[] = 'COALESCE(s.visits, 0) <= 1';
		} elseif ( 'regular' === $tag ) {
			$where[] = 'COALESCE(s.visits, 0) >= 2';
		} elseif ( 'missed' === $tag ) {
			$where[] = 'COALESCE(s.no_shows, 0) >= 2';
		}

		// The owner's own tags.
		$label = trim( (string) ( $filters['label'] ?? '' ) );
		if ( '' !== $label ) {
			$where[] = 'c.tags LIKE %s';
			$args[]  = '%,' . $this->db->esc_like( $label ) . ',%';
		}

		// Visits: "0" is none yet, a number is at least that many.
		$visits = (string) ( $filters['visits'] ?? '' );
		if ( '0' === $visits ) {
			$where[] = 'COALESCE(s.visits, 0) = 0';
		} elseif ( ctype_digit( $visits ) ) {
			$where[] = 'COALESCE(s.visits, 0) >= %d';
			$args[]  = (int) $visits;
		}

		// Spend in cents: "0" is nothing yet, a number is at least that much.
		$spend = (string) ( $filters['spend_cents'] ?? '' );
		if ( '0' === $spend ) {
			$where[] = 'COALESCE(s.spent_cents, 0) = 0';
		} elseif ( ctype_digit( $spend ) ) {
			$where[] = 'COALESCE(s.spent_cents, 0) >= %d';
			$args[]  = (int) $spend;
		}

		// Booked service: customers with at least one booking of this service.
		$service = (int) ( $filters['service'] ?? 0 );
		if ( $service > 0 ) {
			$where[] = 'EXISTS (SELECT 1 FROM %i bb INNER JOIN %i bi ON bi.booking_id = bb.id WHERE bb.customer_id = c.id AND bi.service_id = %d)';
			array_push( $args, Schema::table( 'bookings' ), Schema::table( 'booking_items' ), $service );
		}

		$segment = (string) ( $filters['segment'] ?? '' );
		if ( '' !== $segment ) {
			/**
			 * Narrow the customer list to a list an add-on keeps, like a smart group.
			 * Return array( SQL with placeholders about `c.id`, values ), or null for no change.
			 * An unknown segment should return array( '0=1', array() ).
			 *
			 * @param array|null $part    Null.
			 * @param string     $segment Like "sg:3".
			 */
			$part = apply_filters( 'bookalia_customer_segment', null, $segment );
			if ( is_array( $part ) && isset( $part[0] ) && is_string( $part[0] ) ) {
				$where[] = '(' . $part[0] . ')';
				$args    = array_merge( $args, array_values( (array) ( $part[1] ?? array() ) ) );
			}
		}
		return array( $where, $args );
	}

	/**
	 * Customer rows joined with their group and visit totals.
	 *
	 * @param string[] $where  WHERE parts with placeholders.
	 * @param array    $args   Values for the placeholders.
	 * @param string   $sort   One of SORTS.
	 * @param int      $limit  Rows, or 0 for all.
	 * @param int      $offset Rows to skip.
	 * @return array<int, array>
	 */
	private function select( array $where, array $args, string $sort, int $limit, int $offset ): array {
		$orders = array(
			''       => 'c.id DESC',
			'name'   => 'c.first_name ASC, c.last_name ASC, c.id ASC',
			'visits' => 'visits DESC, c.id DESC',
			'spent'  => 'spent_cents DESC, c.id DESC',
		);
		$order  = $orders[ $sort ] ?? $orders[''];
		$sql    = 'SELECT c.*, g.name AS group_name, g.color AS group_color, COALESCE(s.visits, 0) AS visits, COALESCE(s.no_shows, 0) AS no_shows, COALESCE(s.spent_cents, 0) AS spent_cents, s.last_visit'
			. ' FROM %i c LEFT JOIN %i g ON g.id = c.group_id LEFT JOIN (' . $this->stats_sql() . ') s ON s.customer_id = c.id'
			. ' WHERE ' . implode( ' AND ', $where ) . ' ORDER BY ' . $order;
		$values = array_merge( array( Schema::table( 'customers' ), Schema::table( 'customer_groups' ) ), $this->stats_args(), $args );
		if ( $limit > 0 ) {
			$sql   .= ' LIMIT %d OFFSET %d';
			$values = array_merge( $values, array( $limit, $offset ) );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built above from fixed text with placeholders only.
		return (array) $this->db->get_results( $this->db->prepare( $sql, $values ), ARRAY_A );
	}

	/**
	 * How many rows match.
	 *
	 * @param string[] $where WHERE parts.
	 * @param array    $args  Values.
	 * @return int
	 */
	private function count( array $where, array $args ): int {
		$sql = 'SELECT COUNT(*) FROM %i c LEFT JOIN (' . $this->stats_sql() . ') s ON s.customer_id = c.id WHERE ' . implode( ' AND ', $where );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from fixed text with placeholders only.
		return (int) $this->db->get_var( $this->db->prepare( $sql, array_merge( array( Schema::table( 'customers' ) ), $this->stats_args(), $args ) ) );
	}

	/**
	 * Visit totals per customer from the bookings table.
	 *
	 * @return string
	 */
	private function stats_sql(): string {
		return 'SELECT customer_id, SUM(status = %s) AS visits, SUM(status = %s) AS no_shows, SUM(paid_cents) AS spent_cents, MAX(CASE WHEN status = %s THEN start_utc END) AS last_visit'
			. ' FROM %i WHERE customer_id IS NOT NULL GROUP BY customer_id';
	}

	/**
	 * Values for stats_sql().
	 *
	 * @return array
	 */
	private function stats_args(): array {
		return array( self::VISIT_STATUS, self::NO_SHOW_STATUS, self::VISIT_STATUS, Schema::table( 'bookings' ) );
	}

	/**
	 * Turn a row into an API item.
	 *
	 * @param array $row  Joined row.
	 * @param bool  $full Add the health note and the WordPress user.
	 * @return array
	 */
	private function item( array $row, bool $full ): array {
		$photo_id = (int) $row['photo_id'];
		$visits   = (int) $row['visits'];
		$no_shows = (int) $row['no_shows'];
		$tag      = 'regular';
		if ( $no_shows >= 2 ) {
			$tag = 'missed';
		} elseif ( $visits <= 1 ) {
			$tag = 'new';
		}
		$item = array(
			'id'            => (int) $row['id'],
			'first_name'    => (string) $row['first_name'],
			'last_name'     => (string) $row['last_name'],
			'name'          => trim( $row['first_name'] . ' ' . $row['last_name'] ),
			'email'         => (string) $row['email'],
			'phone_code'    => (string) $row['phone_code'],
			'phone'         => (string) $row['phone'],
			'mobile'        => CustomerValidator::join_phone( (string) $row['phone_code'], (string) $row['phone'] ),
			'birthday'      => (string) $row['birthday'],
			'gender'        => (string) $row['gender'],
			'group_id'      => (int) $row['group_id'],
			'group'         => (string) $row['group_name'],
			'group_color'   => (string) $row['group_color'],
			'photo_id'      => $photo_id,
			'photo_url'     => $photo_id ? (string) wp_get_attachment_image_url( $photo_id, 'thumbnail' ) : '',
			'note'          => (string) $row['note'],
			'address'       => (string) ( $row['address'] ?? '' ),
			'address_parts' => (object) Address::decode( $row['address_parts'] ?? null, (string) ( $row['address'] ?? '' ) ),
			'tags'          => CustomerValidator::tags_list( (string) ( $row['tags'] ?? '' ) ),
			'marketing_ok'  => (bool) $row['marketing_ok'],
			'welcome'       => (bool) $row['welcome'],
			'reminders'     => (bool) ( $row['reminders'] ?? true ),
			'profile'       => (object) ProfileFields::decode( $row['profile'] ?? '' ),
			'source'        => (string) $row['source'],
			'status'        => (string) $row['status'],
			'wp_user_id'    => (int) $row['wp_user_id'],
			'visits'        => $visits,
			'no_shows'      => $no_shows,
			'spent_cents'   => (int) $row['spent_cents'],
			'last_visit'    => (string) $row['last_visit'],
			'tag'           => $tag,
			'created_at'    => (string) $row['created_at'],
			'updated_at'    => (string) $row['updated_at'],
		);
		if ( $full ) {
			$item['health_note'] = (string) $row['health_note'];
			$item['wp_user']     = null;
			$user                = $item['wp_user_id'] ? get_userdata( $item['wp_user_id'] ) : false;
			if ( $user ) {
				$item['wp_user'] = array(
					'id'    => (int) $user->ID,
					'login' => (string) $user->user_login,
					'name'  => (string) $user->display_name,
					'email' => (string) $user->user_email,
				);
			}
			// Website account: made automatically or not, password chosen or not.
			$item['account'] = AutoAccount::status( $item );
		}
		return $item;
	}
}
