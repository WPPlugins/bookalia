<?php
/**
 * Reads and writes the owner's own record: details, services, hours, breaks and days off.
 *
 * @package Bookalia
 */

namespace Bookalia\Staff;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables. Every query is prepared.

/**
 * Bookalia is made for one person, the owner, who takes every booking. This class keeps that
 * one record. Every method works on a single id.
 *
 * Hours, breaks, holidays and special days are saved as local wall-clock times and
 * local dates, exactly as people type them. Weekdays are 0 for Monday to 6 for Sunday.
 */
class StaffRepository {

	/**
	 * Columns people can set on the staff table.
	 */
	public const COLUMNS = array( 'name', 'first_name', 'last_name', 'email', 'phone_code', 'phone', 'role_title', 'color', 'custom_hours', 'max_per_day' );

	/**
	 * The calendar colour when none is picked. From the design.
	 */
	public const COLOR = '#0E9F9F';

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	protected $db;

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
	 * One person's record with their links.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'staff' ), $id ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		return $this->item(
			$row,
			array(
				'services'     => $this->column( 'SELECT service_id FROM %i WHERE staff_id = %d ORDER BY service_id ASC', 'service_staff', $id ),
				'days'         => $this->days( $id ),
				'days_off'     => count( $this->column( 'SELECT id FROM %i WHERE staff_id = %d', 'staff_days_off', $id ) ),
				'special_days' => count( $this->column( 'SELECT id FROM %i WHERE staff_id = %d', 'staff_special_days', $id ) ),
			)
		);
	}

	/**
	 * The owner's record, saved when it is made.
	 */
	public const OWNER = 'bookalia_owner_record';

	/**
	 * The owner's record.
	 *
	 * @return int Id, or 0 when their record is not made yet.
	 */
	public function owner_id(): int {
		$id = (int) get_option( self::OWNER, 0 );
		if ( ! $id || ! $this->db->get_var( $this->db->prepare( 'SELECT id FROM %i WHERE id = %d', Schema::table( 'staff' ), $id ) ) ) {
			// Sites from before the id was saved.
			$id = (int) $this->db->get_var( $this->db->prepare( 'SELECT MIN(id) FROM %i', Schema::table( 'staff' ) ) );
			if ( $id ) {
				update_option( self::OWNER, $id, true );
			}
		}
		/**
		 * Filter the id of the owner's record.
		 *
		 * @param int $id Id, or 0.
		 */
		return (int) apply_filters( 'bookalia_owner_id', $id );
	}

	/**
	 * The owner, when they do this service.
	 *
	 * @param int $service_id Service id.
	 * @return int Id, or 0.
	 */
	public function owner_for( int $service_id ): int {
		$id = $this->owner_id();
		if ( ! $id ) {
			return 0;
		}
		return (int) $this->db->get_var(
			$this->db->prepare(
				'SELECT s.id FROM %i s INNER JOIN %i l ON l.staff_id = s.id WHERE s.id = %d AND l.service_id = %d LIMIT 1',
				Schema::table( 'staff' ),
				Schema::table( 'service_staff' ),
				$id,
				$service_id
			)
		);
	}

	/**
	 * Change the owner's record. service_ids are replaced only when they are in $data. Other plugins can save more columns with the bookalia_staff_columns filter.
	 *
	 * @param array $data Cleaned details, with storage keys.
	 * @param int   $id   Id.
	 * @return int The id, or 0 when saving failed.
	 */
	public function save( array $data, int $id ): int {
		if ( $id <= 0 || false === $this->db->update( Schema::table( 'staff' ), $this->fields( $data ), array( 'id' => $id ) ) ) {
			return 0;
		}
		$this->save_links( $data, $id );
		return $id;
	}

	/**
	 * The columns to save from cleaned details.
	 *
	 * @param array $data Cleaned details.
	 * @return array
	 */
	protected function fields( array $data ): array {
		$fields = array_intersect_key( $data, array_flip( self::columns() ) );
		if ( array_key_exists( 'custom_hours', $fields ) ) {
			$fields['custom_hours'] = $fields['custom_hours'] ? 1 : 0;
		}
		$fields['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		return $fields;
	}

	/**
	 * Save the service links that are in the details.
	 *
	 * @param array $data Cleaned details.
	 * @param int   $id   Id.
	 * @return void
	 */
	protected function save_links( array $data, int $id ): void {
		if ( isset( $data['service_ids'] ) ) {
			$this->sync_links( 'service_staff', 'service_id', $id, $data['service_ids'] );
		}
	}

	/**
	 * Columns of the staff table that save() writes.
	 *
	 * @return string[]
	 */
	public static function columns(): array {
		/**
		 * Columns of the staff table that save() writes. Other plugins that add fields to a
		 * person's record list their columns here.
		 *
		 * @param string[] $columns Column names.
		 */
		$more = (array) apply_filters( 'bookalia_staff_columns', array() );
		return array_values( array_unique( array_merge( self::COLUMNS, array_map( 'strval', $more ) ) ) );
	}

	/**
	 * Make the owner's record when there is none, so bookings always have someone. They work
	 * the business hours.
	 *
	 * @param string $name  Name, usually the business name.
	 * @param string $email Email for booking alerts.
	 * @return int Id, or 0 when there already is one.
	 */
	public function ensure_default( string $name, string $email ): int {
		if ( $this->owner_id() > 0 ) {
			return 0;
		}
		$name = '' !== trim( $name ) ? trim( $name ) : bookalia_term( 'staff', 'singular', true );
		$now  = gmdate( 'Y-m-d H:i:s' );
		$done = $this->db->insert(
			Schema::table( 'staff' ),
			array(
				'name'         => $name,
				'first_name'   => $name,
				'email'        => sanitize_email( $email ),
				'color'        => self::COLOR,
				'custom_hours' => 0,
				'created_at'   => $now,
				'updated_at'   => $now,
			)
		);
		$id   = $done ? (int) $this->db->insert_id : 0;
		if ( $id ) {
			update_option( self::OWNER, $id, true );
		}
		return $id;
	}

	/**
	 * The weekly part of the person's shifts.
	 *
	 * Without saved hours, Monday to Friday 9:00 to 17:00 with a short lunch break is
	 * shown, as in the design. It only counts once "Own working hours" is saved.
	 *
	 * @param int $id Id.
	 * @return array{custom_hours: bool, max_per_day: int, days: array}
	 */
	public function week( int $id ): array {
		$row = $this->db->get_row( $this->db->prepare( 'SELECT custom_hours, max_per_day FROM %i WHERE id = %d', Schema::table( 'staff' ), $id ), ARRAY_A );
		return array(
			'custom_hours' => ! empty( $row['custom_hours'] ),
			'max_per_day'  => (int) ( $row['max_per_day'] ?? 0 ),
			'days'         => $this->days( $id ) ?? self::default_days(),
		);
	}

	/**
	 * The seven saved days, or null when no hours are saved yet.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	protected function days( int $id ): ?array {
		$read = fn( string $table ): array => (array) $this->db->get_results( $this->db->prepare( 'SELECT weekday, start_local, end_local FROM %i WHERE staff_id = %d ORDER BY weekday ASC, start_local ASC', Schema::table( $table ), $id ), ARRAY_A );
		return self::week_days( $read( 'staff_hours' ), $read( 'staff_breaks' ) );
	}

	/**
	 * Seven days from the saved hours and breaks, or null when there are no hours.
	 *
	 * @param array $hours  Rows with weekday, start_local and end_local.
	 * @param array $breaks Rows with weekday, start_local and end_local.
	 * @return array|null
	 */
	protected static function week_days( array $hours, array $breaks ): ?array {
		if ( ! $hours ) {
			return null;
		}
		$days = array();
		for ( $weekday = 0; $weekday <= 6; $weekday++ ) {
			$days[ $weekday ] = array(
				'weekday' => $weekday,
				'on'      => false,
				'start'   => '09:00',
				'end'     => '17:00',
				'breaks'  => array(),
			);
		}
		foreach ( $hours as $row ) {
			$weekday = (int) $row['weekday'];
			if ( ! isset( $days[ $weekday ] ) ) {
				continue;
			}
			$start = self::hm( $row['start_local'] );
			$end   = self::hm( $row['end_local'] );
			if ( ! $days[ $weekday ]['on'] ) {
				$days[ $weekday ]['start'] = $start;
				$days[ $weekday ]['end']   = $end;
			} elseif ( $start > $days[ $weekday ]['end'] ) {
				// Two parts of one day: the time between them is a break.
				$days[ $weekday ]['breaks'][] = array(
					'start' => $days[ $weekday ]['end'],
					'end'   => $start,
				);
			}
			$days[ $weekday ]['on']  = true;
			$days[ $weekday ]['end'] = max( $days[ $weekday ]['end'], $end );
		}
		foreach ( $breaks as $row ) {
			$weekday = (int) $row['weekday'];
			if ( isset( $days[ $weekday ] ) ) {
				$days[ $weekday ]['breaks'][] = array(
					'start' => self::hm( $row['start_local'] ),
					'end'   => self::hm( $row['end_local'] ),
				);
			}
		}
		return array_values( $days );
	}

	/**
	 * Save the weekly part. Days are only replaced when "days" is in $week, so turning
	 * off own hours keeps the hours people typed for next time.
	 *
	 * @param int   $id   Id.
	 * @param array $week Cleaned week.
	 * @return void
	 */
	public function save_week( int $id, array $week ): void {
		$fields = array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) );
		if ( array_key_exists( 'custom_hours', $week ) ) {
			$fields['custom_hours'] = $week['custom_hours'] ? 1 : 0;
		}
		if ( array_key_exists( 'max_per_day', $week ) ) {
			$fields['max_per_day'] = (int) $week['max_per_day'];
		}
		$this->db->update( Schema::table( 'staff' ), $fields, array( 'id' => $id ) );

		if ( ! isset( $week['days'] ) ) {
			return;
		}
		$hours  = Schema::table( 'staff_hours' );
		$breaks = Schema::table( 'staff_breaks' );
		$now    = gmdate( 'Y-m-d H:i:s' );
		$this->db->delete( $hours, array( 'staff_id' => $id ), array( '%d' ) );
		$this->db->delete( $breaks, array( 'staff_id' => $id ), array( '%d' ) );
		foreach ( $week['days'] as $day ) {
			if ( empty( $day['on'] ) ) {
				continue;
			}
			$this->db->insert(
				$hours,
				array(
					'staff_id'    => $id,
					'weekday'     => (int) $day['weekday'],
					'start_local' => $day['start'] . ':00',
					'end_local'   => $day['end'] . ':00',
					'created_at'  => $now,
					'updated_at'  => $now,
				)
			);
			foreach ( $day['breaks'] as $brk ) {
				$this->db->insert(
					$breaks,
					array(
						'staff_id'    => $id,
						'weekday'     => (int) $day['weekday'],
						'start_local' => $brk['start'] . ':00',
						'end_local'   => $brk['end'] . ':00',
						'created_at'  => $now,
						'updated_at'  => $now,
					)
				);
			}
		}
	}

	/**
	 * The person's shifts as the availability engine's input.
	 *
	 * @param int                                            $id             Id.
	 * @param string                                         $from_date      First local date.
	 * @param string                                         $to_date        Last local date.
	 * @param int                                            $service_id     Service being booked, or 0 for any.
	 * @param \Bookalia\Domain\Availability\WeeklyHours|null $business_hours Hours when they have no own hours.
	 * @param int                                            $location_id    Address, or 0.
	 * @return \Bookalia\Domain\Availability\StaffSchedule|null Null when there is no such person.
	 */
	public function schedule( int $id, string $from_date, string $to_date, int $service_id = 0, $business_hours = null, int $location_id = 0 ) {
		$staff = $this->find( $id );
		if ( ! $staff ) {
			return null;
		}
		$schedule = ScheduleAdapter::to_schedule( $staff, $staff['days'], $this->days_off( $id ), $this->special_days( $id ), $from_date, $to_date, $service_id, $business_hours );
		/**
		 * The person's working time for these dates. Add-ons can add time to it.
		 *
		 * @param \Bookalia\Domain\Availability\StaffSchedule $schedule    Hours, breaks and days off.
		 * @param string                                      $from_date   First local date.
		 * @param string                                      $to_date     Last local date.
		 * @param int                                         $location_id Address, or 0.
		 */
		$filtered = apply_filters( 'bookalia_staff_schedule', $schedule, $from_date, $to_date, $location_id );
		return $filtered instanceof \Bookalia\Domain\Availability\StaffSchedule ? $filtered : $schedule;
	}

	/**
	 * Holidays (days off), oldest first.
	 *
	 * @param int $id Id.
	 * @return array
	 */
	public function days_off( int $id ): array {
		$rows = $this->db->get_results(
			$this->db->prepare( 'SELECT * FROM %i WHERE staff_id = %d ORDER BY date_from ASC, id ASC', Schema::table( 'staff_days_off' ), $id ),
			ARRAY_A
		);
		return array_map( array( self::class, 'day_off_item' ), (array) $rows );
	}

	/**
	 * One holiday.
	 *
	 * @param int $id     Id.
	 * @param int $off_id Holiday id.
	 * @return array|null
	 */
	public function find_day_off( int $id, int $off_id ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT * FROM %i WHERE staff_id = %d AND id = %d', Schema::table( 'staff_days_off' ), $id, $off_id ),
			ARRAY_A
		);
		return $row ? self::day_off_item( $row ) : null;
	}

	/**
	 * Add or change one holiday.
	 *
	 * @param int   $id  Id.
	 * @param array $off Cleaned holiday. Its "id" picks the row to change.
	 * @return int Holiday id, or 0 when saving failed.
	 */
	public function save_day_off( int $id, array $off ): int {
		$now    = gmdate( 'Y-m-d H:i:s' );
		$table  = Schema::table( 'staff_days_off' );
		$fields = array(
			'staff_id'      => $id,
			'date_from'     => $off['from'],
			'date_to'       => $off['to'],
			'note'          => $off['name'],
			'repeat_yearly' => $off['repeat'] ? 1 : 0,
			'updated_at'    => $now,
		);
		if ( ! empty( $off['id'] ) ) {
			$done = $this->db->update(
				$table,
				$fields,
				array(
					'id'       => (int) $off['id'],
					'staff_id' => $id,
				)
			);
			return false === $done ? 0 : (int) $off['id'];
		}
		$fields['created_at'] = $now;
		return $this->db->insert( $table, $fields ) ? (int) $this->db->insert_id : 0;
	}

	/**
	 * Replace every holiday. Rows that keep their id keep it.
	 *
	 * @param int   $id       Id.
	 * @param array $days_off Cleaned holidays.
	 * @return void
	 */
	public function replace_days_off( int $id, array $days_off ): void {
		$keep = array();
		foreach ( $days_off as $off ) {
			if ( ! empty( $off['id'] ) && ! $this->find_day_off( $id, (int) $off['id'] ) ) {
				$off['id'] = 0;
			}
			$keep[] = $this->save_day_off( $id, $off );
		}
		$this->delete_other( 'staff_days_off', $id, $keep );
	}

	/**
	 * Special days, oldest first.
	 *
	 * @param int $id Id.
	 * @return array
	 */
	public function special_days( int $id ): array {
		$rows = $this->db->get_results(
			$this->db->prepare( 'SELECT * FROM %i WHERE staff_id = %d ORDER BY date ASC, id ASC', Schema::table( 'staff_special_days' ), $id ),
			ARRAY_A
		);
		return array_map( array( self::class, 'special_day_item' ), (array) $rows );
	}

	/**
	 * One special day.
	 *
	 * @param int $id         Id.
	 * @param int $special_id Special day id.
	 * @return array|null
	 */
	public function find_special_day( int $id, int $special_id ): ?array {
		$row = $this->db->get_row(
			$this->db->prepare( 'SELECT * FROM %i WHERE staff_id = %d AND id = %d', Schema::table( 'staff_special_days' ), $id, $special_id ),
			ARRAY_A
		);
		return $row ? self::special_day_item( $row ) : null;
	}

	/**
	 * Add or change one special day.
	 *
	 * @param int   $id  Id.
	 * @param array $day Cleaned special day. Its "id" picks the row to change.
	 * @return int Special day id, or 0 when saving failed.
	 */
	public function save_special_day( int $id, array $day ): int {
		$now    = gmdate( 'Y-m-d H:i:s' );
		$table  = Schema::table( 'staff_special_days' );
		$fields = array(
			'staff_id'          => $id,
			'date'              => $day['from'],
			'date_to'           => $day['to'],
			'start_local'       => $day['start'] . ':00',
			'end_local'         => $day['end'] . ':00',
			'break_start_local' => $day['break'] ? $day['break_start'] . ':00' : null,
			'break_end_local'   => $day['break'] ? $day['break_end'] . ':00' : null,
			'service_ids'       => $day['all_services'] ? null : implode( ',', array_map( 'intval', $day['service_ids'] ) ),
			'is_off'            => 0,
			'updated_at'        => $now,
		);
		if ( ! empty( $day['id'] ) ) {
			$done = $this->db->update(
				$table,
				$fields,
				array(
					'id'       => (int) $day['id'],
					'staff_id' => $id,
				)
			);
			return false === $done ? 0 : (int) $day['id'];
		}
		$fields['created_at'] = $now;
		return $this->db->insert( $table, $fields ) ? (int) $this->db->insert_id : 0;
	}

	/**
	 * Replace every special day. Rows that keep their id keep it.
	 *
	 * @param int   $id   Id.
	 * @param array $days Cleaned special days.
	 * @return void
	 */
	public function replace_special_days( int $id, array $days ): void {
		$keep = array();
		foreach ( $days as $day ) {
			if ( ! empty( $day['id'] ) && ! $this->find_special_day( $id, (int) $day['id'] ) ) {
				$day['id'] = 0;
			}
			$keep[] = $this->save_special_day( $id, $day );
		}
		$this->delete_other( 'staff_special_days', $id, $keep );
	}

	/**
	 * The ids from the list that exist in the services table.
	 *
	 * @param string $table "services".
	 * @param int[]  $ids   Ids.
	 * @return int[]
	 */
	public function existing_ids( string $table, array $ids ): array {
		if ( ! $ids || 'services' !== $table ) {
			return array();
		}
		$found = $this->db->get_col(
			$this->db->prepare(
				'SELECT id FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')',
				array_merge( array( Schema::table( $table ) ), $ids )
			)
		);
		$found = array_map( 'intval', (array) $found );
		return array_values( array_intersect( $ids, $found ) );
	}

	/**
	 * How many rows a table has. For "pick at least one" rules.
	 *
	 * @param string $table "services".
	 * @return int
	 */
	public function count_of( string $table ): int {
		if ( 'services' !== $table ) {
			return 0;
		}
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( $table ) ) );
	}

	/**
	 * Services to pick from: id and name.
	 *
	 * @return array<int, array{id: int, name: string}>
	 */
	public function services(): array {
		$rows = (array) $this->db->get_results( $this->db->prepare( 'SELECT id, name FROM %i ORDER BY sort ASC, name ASC, id ASC', Schema::table( 'services' ) ), ARRAY_A );
		return array_map(
			static fn( array $row ): array => array(
				'id'   => (int) $row['id'],
				'name' => (string) $row['name'],
			),
			$rows
		);
	}

	/**
	 * Weekdays the business is open (0 is Monday), so someone on business hours sees their days.
	 *
	 * @return int[]
	 */
	public function open_days(): array {
		$place = \Bookalia\Locations\BusinessPlace::get();
		return array_values( array_unique( array_map( 'intval', array_column( (array) ( $place['hours'] ?? array() ), 'weekday' ) ) ) );
	}

	/**
	 * How many bookings the person has between two UTC times. Cancelled ones are left out.
	 *
	 * @param int    $id       Id.
	 * @param string $from_utc Start, "Y-m-d H:i:s".
	 * @param string $to_utc   End, "Y-m-d H:i:s".
	 * @return int
	 */
	public function booking_count( int $id, string $from_utc, string $to_utc ): int {
		return (int) $this->db->get_var(
			$this->db->prepare(
				'SELECT COUNT(*) FROM %i i JOIN %i b ON b.id = i.booking_id WHERE i.staff_id = %d AND i.start_utc >= %s AND i.start_utc < %s AND b.status NOT IN (%s, %s)',
				Schema::table( 'booking_items' ),
				Schema::table( 'bookings' ),
				$id,
				$from_utc,
				$to_utc,
				'cancelled',
				'rejected'
			)
		);
	}

	/**
	 * A row of the staff table as an API item.
	 *
	 * @param array $row   Row.
	 * @param array $parts services (ids), days (or null), days_off and special_days (counts).
	 * @return array
	 */
	protected function item( array $row, array $parts ): array {
		$item = array(
			'id'           => (int) $row['id'],
			'name'         => (string) $row['name'],
			'first_name'   => (string) $row['first_name'],
			'last_name'    => (string) $row['last_name'],
			'email'        => (string) $row['email'],
			'phone_code'   => (string) $row['phone_code'],
			'phone'        => (string) $row['phone'],
			'role_title'   => (string) $row['role_title'],
			'color'        => (string) $row['color'],
			'custom_hours' => ! empty( $row['custom_hours'] ),
			'max_per_day'  => (int) $row['max_per_day'],
			'service_ids'  => array_map( 'intval', $parts['services'] ),
			'days'         => $parts['days'] ?? self::default_days(),
			'counts'       => array(
				'special_days' => (int) $parts['special_days'],
				'days_off'     => (int) $parts['days_off'],
			),
			'created_at'   => (string) $row['created_at'],
			'updated_at'   => (string) $row['updated_at'],
		);
		/**
		 * The person's record as the REST API and screens get it. Other plugins that save more
		 * columns (see bookalia_staff_columns) add their fields here.
		 *
		 * @param array $item Record.
		 * @param array $row  Row from the staff table.
		 */
		return (array) apply_filters( 'bookalia_staff_item', $item, $row );
	}

	/**
	 * One column of ids.
	 *
	 * @param string $sql   Query with %i for the table and %d for the person.
	 * @param string $table Short table name.
	 * @param int    $id    Id.
	 * @return int[]
	 */
	private function column( string $sql, string $table, int $id ): array {
		return array_map( 'intval', (array) $this->db->get_col( $this->db->prepare( $sql, Schema::table( $table ), $id ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql is fixed text from find().
	}

	/**
	 * Days shown before any hours are saved: Monday to Friday, 9:00 to 17:00, lunch 12:30 to 13:00.
	 *
	 * @return array
	 */
	public static function default_days(): array {
		$days = array();
		for ( $weekday = 0; $weekday <= 6; $weekday++ ) {
			$days[] = array(
				'weekday' => $weekday,
				'on'      => $weekday < 5,
				'start'   => '09:00',
				'end'     => '17:00',
				'breaks'  => $weekday < 5 ? array(
					array(
						'start' => '12:30',
						'end'   => '13:00',
					),
				) : array(),
			);
		}
		return $days;
	}

	/**
	 * A holiday row as an API item.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	protected static function day_off_item( array $row ): array {
		return array(
			'id'     => (int) $row['id'],
			'name'   => (string) $row['note'],
			'from'   => (string) $row['date_from'],
			'to'     => (string) $row['date_to'],
			'repeat' => ! empty( $row['repeat_yearly'] ),
		);
	}

	/**
	 * A special day row as an API item.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	protected static function special_day_item( array $row ): array {
		$ids = null === $row['service_ids'] || '' === (string) $row['service_ids'] ? array() : array_values( array_filter( array_map( 'intval', explode( ',', (string) $row['service_ids'] ) ) ) );
		$brk = null !== $row['break_start_local'] && null !== $row['break_end_local'];
		return array(
			'id'           => (int) $row['id'],
			'from'         => (string) $row['date'],
			'to'           => (string) ( $row['date_to'] ? $row['date_to'] : $row['date'] ),
			'start'        => null === $row['start_local'] ? '' : self::hm( $row['start_local'] ),
			'end'          => null === $row['end_local'] ? '' : self::hm( $row['end_local'] ),
			'is_off'       => ! empty( $row['is_off'] ),
			'break'        => $brk,
			'break_start'  => $brk ? self::hm( $row['break_start_local'] ) : '',
			'break_end'    => $brk ? self::hm( $row['break_end_local'] ) : '',
			'all_services' => null === $row['service_ids'] || '' === (string) $row['service_ids'],
			'service_ids'  => $ids,
		);
	}

	/**
	 * "HH:MM:SS" from the database as "HH:MM".
	 *
	 * @param mixed $time Time.
	 * @return string
	 */
	protected static function hm( $time ): string {
		return substr( (string) $time, 0, 5 );
	}

	/**
	 * Delete the person's rows in a table, except some ids.
	 *
	 * @param string $table Short table name.
	 * @param int    $id    Id.
	 * @param int[]  $keep  Row ids to keep.
	 * @return void
	 */
	private function delete_other( string $table, int $id, array $keep ): void {
		$keep = array_values( array_filter( array_map( 'intval', $keep ) ) );
		if ( ! $keep ) {
			$this->db->delete( Schema::table( $table ), array( 'staff_id' => $id ), array( '%d' ) );
			return;
		}
		$this->db->query(
			$this->db->prepare(
				'DELETE FROM %i WHERE staff_id = %d AND id NOT IN (' . implode( ',', array_fill( 0, count( $keep ), '%d' ) ) . ')',
				array_merge( array( Schema::table( $table ), $id ), $keep )
			)
		);
	}

	/**
	 * Replace the links in a join table.
	 *
	 * @param string $table  Join table, like "service_staff".
	 * @param string $column Its other column, like "service_id".
	 * @param int    $id     Id.
	 * @param int[]  $ids    Linked ids.
	 * @return void
	 */
	protected function sync_links( string $table, string $column, int $id, array $ids ): void {
		$table = Schema::table( $table );
		$this->db->delete( $table, array( 'staff_id' => $id ), array( '%d' ) );
		foreach ( $ids as $linked ) {
			$this->db->insert(
				$table,
				array(
					$column    => (int) $linked,
					'staff_id' => $id,
				),
				array( '%d', '%d' )
			);
		}
	}
}
