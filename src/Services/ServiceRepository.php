<?php
/**
 * Reads and writes services and their extras.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables. Every query is prepared.

/**
 * All SQL for services lives here. Money is in cents.
 */
final class ServiceRepository extends Repository {

	/**
	 * Columns people can set on the services table in this step.
	 */
	public const COLUMNS = array( 'category_id', 'name', 'description', 'photo_id', 'price_cents', 'duration_min', 'buffer_before_min', 'buffer_after_min', 'capacity', 'min_notice_min', 'reschedule_notice_min', 'cancel_notice_min', 'show_online', 'show_price', 'available_from', 'available_to', 'status', 'sort', 'place', 'meeting_link', 'price_min_cents', 'price_max_cents', 'step_min', 'web_status', 'own_hours', 'max_per_day' );

	/**
	 * One service with everything linked to it.
	 *
	 * @param int $id Service id.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'services' ), $id ), ARRAY_A );
		return $row ? $this->hydrate( array( $row ) )[0] : null;
	}

	/**
	 * A page of services, in category order, then service order.
	 *
	 * @param string $search      Text to find in the name or category.
	 * @param int    $category_id Only this category and its subcategories, or 0 for all.
	 * @param string $status      "active", "inactive" or "" for both.
	 * @param int    $page        Page number, from 1.
	 * @param int    $per_page    Rows per page.
	 * @return array{items: array, found: int, total: int}
	 */
	public function list( string $search = '', int $category_id = 0, string $status = '', int $page = 1, int $per_page = 50 ): array {
		$where = array( '1=1' );
		$args  = array( Schema::table( 'services' ), Schema::table( 'categories' ) );
		if ( '' !== $search ) {
			$like    = '%' . $this->db->esc_like( $search ) . '%';
			$where[] = '(s.name LIKE %s OR c.name LIKE %s)';
			array_push( $args, $like, $like );
		}
		if ( $category_id > 0 ) {
			// A main category also shows the services in its subcategories.
			$where[] = '(s.category_id = %d OR c.parent_id = %d)';
			array_push( $args, $category_id, $category_id );
		}
		if ( '' !== $status ) {
			$where[] = 's.status = %s';
			$args[]  = $status;
		}
		$where = implode( ' AND ', $where );
		$from  = 'FROM %i s LEFT JOIN %i c ON c.id = s.category_id';

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $from and $where are built above from fixed text with placeholders only.
		$found = (int) $this->db->get_var( $this->db->prepare( "SELECT COUNT(*) {$from} WHERE {$where}", $args ) );
		$rows  = $this->db->get_results(
			$this->db->prepare(
				"SELECT s.* {$from} WHERE {$where} ORDER BY c.id IS NULL ASC, c.sort ASC, c.name ASC, s.sort ASC, s.name ASC, s.id ASC LIMIT %d OFFSET %d",
				array_merge( $args, array( $per_page, ( max( 1, $page ) - 1 ) * $per_page ) )
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared

		return array(
			'items' => $this->hydrate( (array) $rows ),
			'found' => $found,
			'total' => $this->count_rows( 'services' ),
		);
	}

	/**
	 * Whether another service already has this name. Not case sensitive.
	 *
	 * @param string $name   Name.
	 * @param int    $except Service id to skip, for edits.
	 * @return bool
	 */
	public function name_taken( string $name, int $except = 0 ): bool {
		$count = $this->db->get_var(
			$this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE LOWER(name) = LOWER(%s) AND id <> %d', Schema::table( 'services' ), trim( $name ), $except )
		);
		return (int) $count > 0;
	}

	/**
	 * Create or update a service. extra_ids are replaced only when they are in $data. A new
	 * service goes on the owner's calendar, so it can be booked right away.
	 *
	 * @param array $data Cleaned service.
	 * @param int   $id   Service id, or 0 to create one.
	 * @return int Service id, or 0 when saving failed.
	 */
	public function save( array $data, int $id = 0 ): int {
		$now    = self::now();
		$fields = array_intersect_key( $data, array_flip( self::COLUMNS ) );
		foreach ( array( 'photo_id', 'category_id' ) as $key ) {
			if ( array_key_exists( $key, $fields ) && ! $fields[ $key ] ) {
				$fields[ $key ] = null;
			}
		}
		foreach ( array( 'show_online', 'show_price', 'own_hours' ) as $key ) {
			if ( array_key_exists( $key, $fields ) ) {
				$fields[ $key ] = $fields[ $key ] ? 1 : 0;
			}
		}
		$fields['updated_at'] = $now;
		$isnew                = $id <= 0;

		if ( ! $isnew ) {
			if ( false === $this->db->update( Schema::table( 'services' ), $fields, array( 'id' => $id ) ) ) {
				return 0;
			}
		} else {
			$fields['created_at'] = $now;
			if ( ! $this->db->insert( Schema::table( 'services' ), $fields ) ) {
				return 0;
			}
			$id = (int) $this->db->insert_id;
		}

		if ( isset( $data['extra_ids'] ) ) {
			$this->sync_links( 'service_extra_services', 'service_id', 'extra_id', $id, $data['extra_ids'] );
		}
		if ( $isnew ) {
			$owner = ( new \Bookalia\Staff\StaffRepository( $this->db ) )->owner_id();
			if ( $owner ) {
				$this->sync_links( 'service_staff', 'service_id', 'staff_id', $id, array( $owner ) );
			}
		}
		if ( isset( $data['hours'] ) && Schema::exists( 'service_hours' ) ) {
			$table = Schema::table( 'service_hours' );
			$this->db->delete( $table, array( 'service_id' => $id ), array( '%d' ) );
			foreach ( (array) $data['hours'] as $row ) {
				$this->db->insert(
					$table,
					array(
						'service_id'  => $id,
						'weekday'     => (int) $row['weekday'],
						'start_local' => $row['start'] . ':00',
						'end_local'   => '24:00' === $row['end'] ? '23:59:59' : $row['end'] . ':00',
					)
				);
			}
		}
		if ( isset( $data['days_off'] ) && Schema::exists( 'service_days_off' ) ) {
			$table = Schema::table( 'service_days_off' );
			$this->db->delete( $table, array( 'service_id' => $id ), array( '%d' ) );
			foreach ( (array) $data['days_off'] as $row ) {
				$this->db->insert(
					$table,
					array(
						'service_id' => $id,
						'date_from'  => (string) $row['from'],
						'date_to'    => (string) $row['to'],
						'note'       => (string) $row['note'],
					)
				);
			}
		}
		return $id;
	}

	/**
	 * Whether a service has bookings, so it must not be deleted.
	 *
	 * @param int $id Service id.
	 * @return bool
	 */
	public function has_bookings( int $id ): bool {
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i WHERE service_id = %d', Schema::table( 'booking_items' ), $id ) ) > 0;
	}

	/**
	 * Delete a service and its links.
	 *
	 * @param int $id Service id.
	 * @return bool
	 */
	public function delete( int $id ): bool {
		$deleted = (int) $this->db->delete( Schema::table( 'services' ), array( 'id' => $id ), array( '%d' ) );
		foreach ( array( 'service_staff', 'service_extra_services' ) as $table ) {
			$this->db->delete( Schema::table( $table ), array( 'service_id' => $id ), array( '%d' ) );
		}
		foreach ( array( 'service_hours', 'service_days_off' ) as $table ) {
			if ( Schema::exists( $table ) ) {
				$this->db->delete( Schema::table( $table ), array( 'service_id' => $id ), array( '%d' ) );
			}
		}
		if ( $deleted > 0 ) {
			/**
			 * A service was deleted. Add-ons remove their own rows for it.
			 *
			 * @param int $id Service id.
			 */
			do_action( 'bookalia_service_deleted', $id );
		}
		return $deleted > 0;
	}

	/**
	 * Id and name pairs from a table, for the simple pickers.
	 *
	 * @param string $table "service_extras".
	 * @return array<int, array{id: int, name: string, status: string, price_cents: int}>
	 */
	public function options( string $table ): array {
		if ( 'service_extras' !== $table ) {
			return array();
		}
		$rows = $this->db->get_results( $this->db->prepare( 'SELECT id, name, status, price_cents FROM %i ORDER BY sort ASC, name ASC, id ASC', Schema::table( $table ) ), ARRAY_A );
		return array_map(
			static fn( array $row ): array => array(
				'id'          => (int) $row['id'],
				'name'        => (string) $row['name'],
				'status'      => (string) $row['status'],
				'price_cents' => (int) $row['price_cents'],
			),
			(array) $rows
		);
	}

	/**
	 * Turn rows into API items, loading each linked table in one query.
	 *
	 * @param array $rows Rows from the services table.
	 * @return array
	 */
	private function hydrate( array $rows ): array {
		if ( ! $rows ) {
			return array();
		}
		$ids      = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$extras   = $this->linked( 'service_extra_services', 'service_id', 'service_id, extra_id', $ids, 'extra_id ASC' );
		$booked   = $this->booked_this_month( $ids );
		$hours    = Schema::exists( 'service_hours' ) ? $this->linked( 'service_hours', 'service_id', 'service_id, weekday, start_local, end_local', $ids, 'weekday ASC, start_local ASC' ) : array();
		$days_off = Schema::exists( 'service_days_off' ) ? $this->linked( 'service_days_off', 'service_id', 'service_id, date_from, date_to, note', $ids, 'date_from ASC' ) : array();

		$items = array();
		foreach ( $rows as $row ) {
			$id       = (int) $row['id'];
			$photo_id = (int) $row['photo_id'];
			$items[]  = array(
				'id'                    => $id,
				'category_id'           => (int) $row['category_id'],
				'name'                  => (string) $row['name'],
				'description'           => (string) $row['description'],
				'photo_id'              => $photo_id,
				'photo_url'             => $photo_id ? (string) wp_get_attachment_image_url( $photo_id, 'medium' ) : '',
				'price_cents'           => (int) $row['price_cents'],
				'duration_min'          => (int) $row['duration_min'],
				'buffer_before_min'     => (int) $row['buffer_before_min'],
				'buffer_after_min'      => (int) $row['buffer_after_min'],
				'capacity'              => (int) $row['capacity'],
				'extra_ids'             => array_map( 'intval', wp_list_pluck( $extras[ $id ] ?? array(), 'extra_id' ) ),
				'min_notice_min'        => (int) $row['min_notice_min'],
				'reschedule_notice_min' => (int) ( $row['reschedule_notice_min'] ?? 0 ),
				'cancel_notice_min'     => (int) ( $row['cancel_notice_min'] ?? 0 ),
				'max_per_day'           => (int) ( $row['max_per_day'] ?? 0 ),
				'show_online'           => (bool) (int) $row['show_online'],
				'show_price'            => (bool) (int) $row['show_price'],
				'available_from'        => $row['available_from'] ? (string) $row['available_from'] : null,
				'available_to'          => $row['available_to'] ? (string) $row['available_to'] : null,
				'status'                => (string) $row['status'],
				'sort'                  => (int) $row['sort'],
				'place'                 => Places::clean( $row['place'] ?? '' ),
				'meeting_link'          => (string) ( $row['meeting_link'] ?? '' ),
				'price_min_cents'       => (int) ( $row['price_min_cents'] ?? 0 ),
				'price_max_cents'       => (int) ( $row['price_max_cents'] ?? 0 ),
				'step_min'              => (int) ( $row['step_min'] ?? 0 ),
				'web_status'            => (string) ( $row['web_status'] ?? '' ),
				'own_hours'             => (bool) (int) ( $row['own_hours'] ?? 0 ),
				'hours'                 => array_map(
					static function ( array $h ): array {
						return array(
							'weekday' => (int) $h['weekday'],
							'start'   => substr( (string) $h['start_local'], 0, 5 ),
							'end'     => '23:59' === substr( (string) $h['end_local'], 0, 5 ) ? '24:00' : substr( (string) $h['end_local'], 0, 5 ),
						);
					},
					$hours[ $id ] ?? array()
				),
				'days_off'              => array_map(
					static function ( array $d ): array {
						return array(
							'from' => (string) $d['date_from'],
							'to'   => (string) $d['date_to'],
							'note' => (string) $d['note'],
						);
					},
					$days_off[ $id ] ?? array()
				),
				'booked_month'          => $booked[ $id ] ?? 0,
				'created_at'            => (string) $row['created_at'],
				'updated_at'            => (string) $row['updated_at'],
			);
		}
		/**
		 * Filter the service items. Add-ons can add their own fields here, like the deposit
		 * and other lengths, from the same rows.
		 *
		 * @param array $items Service items.
		 * @param array $rows  Rows from the services table, in the same order.
		 */
		return (array) apply_filters( 'bookalia_service_items', $items, $rows );
	}

	/**
	 * Booking items per service that start this month.
	 *
	 * @param int[] $ids Service ids.
	 * @return array<int, int>
	 */
	private function booked_this_month( array $ids ): array {
		$rows   = $this->db->get_results(
			$this->db->prepare(
				'SELECT service_id, COUNT(*) AS n FROM %i WHERE start_utc >= %s AND service_id IN (' . self::placeholders( $ids ) . ') GROUP BY service_id',
				array_merge( array( Schema::table( 'booking_items' ), self::month_start() ), $ids )
			),
			ARRAY_A
		);
		$counts = array();
		foreach ( (array) $rows as $row ) {
			$counts[ (int) $row['service_id'] ] = (int) $row['n'];
		}
		return $counts;
	}

	/**
	 * Services customers can book on the website, in the same order as the booking form.
	 *
	 * @param int $category Category id (a main category includes its subcategories), or 0 for all.
	 * @param int $limit    Most to return, or 0 for all.
	 * @return array<int, array<string, mixed>>
	 */
	public function online( int $category = 0, int $limit = 0 ): array {
		$sql  = 'SELECT s.id, s.name, s.description, s.price_cents, s.price_min_cents, s.price_max_cents, s.show_price, s.duration_min, s.place, s.category_id, s.photo_id FROM %i s LEFT JOIN %i c ON c.id = s.category_id WHERE s.status = %s AND s.show_online = 1';
		$args = array( Schema::table( 'services' ), Schema::table( 'categories' ), 'active' );
		if ( $category ) {
			$sql .= ' AND (s.category_id = %d OR c.parent_id = %d)';
			array_push( $args, $category, $category );
		}
		$sql .= ' ORDER BY c.sort, c.name, s.sort, s.name';
		$rows = self::on_website( (array) $this->db->get_results( $this->db->prepare( $sql, $args ), ARRAY_A ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Built from fixed parts with placeholders.
		return $limit ? array_slice( $rows, 0, $limit ) : $rows;
	}

	/**
	 * Only the services whose category is shown on the website.
	 *
	 * @param array $rows Services that are shown online, each with a category_id.
	 * @return array
	 */
	public static function on_website( array $rows ): array {
		$hidden = $rows ? CategoryRepository::hidden_ids() : array();
		return $hidden ? array_values( array_filter( $rows, static fn( $row ) => ! in_array( (int) $row['category_id'], $hidden, true ) ) ) : $rows;
	}

	/**
	 * Whether customers can book a service on the website: its own switch and its category's.
	 *
	 * @param array $service Service with show_online and category_id.
	 * @return bool
	 */
	public static function is_online( array $service ): bool {
		return ! empty( $service['show_online'] ) && array() !== self::on_website( array( $service ) );
	}

	/**
	 * How many services customers can book on the website.
	 *
	 * @return int
	 */
	public static function count_online(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live number.
		return count( self::on_website( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT category_id FROM %i WHERE status = %s AND show_online = 1', Schema::table( 'services' ), 'active' ), ARRAY_A ) ) );
	}

	/**
	 * Give every service with one of these notice times another one, in minutes.
	 *
	 * @param int[] $from Notice times to change.
	 * @param int   $to   New notice time.
	 * @return void
	 */
	public function change_notice( array $from, int $to ): void {
		foreach ( array_unique( array_map( 'intval', $from ) ) as $old ) {
			$this->db->update( Schema::table( 'services' ), array( 'min_notice_min' => $to ), array( 'min_notice_min' => $old ), array( '%d' ), array( '%d' ) );
		}
	}

	/**
	 * How long ahead each service must be booked.
	 *
	 * @return array<int, int> Service id => minutes.
	 */
	public function notices(): array {
		return array_map( 'intval', array_column( (array) $this->db->get_results( $this->db->prepare( 'SELECT id, min_notice_min FROM %i', Schema::table( 'services' ) ), ARRAY_A ), 'min_notice_min', 'id' ) );
	}

	/**
	 * Put those times back.
	 *
	 * @param array<int, int> $times From notices().
	 * @return void
	 */
	public function set_notices( array $times ): void {
		foreach ( $times as $id => $minutes ) {
			$this->db->update( Schema::table( 'services' ), array( 'min_notice_min' => (int) $minutes ), array( 'id' => (int) $id ), array( '%d' ), array( '%d' ) );
		}
	}
}
