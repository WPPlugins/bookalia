<?php
/**
 * Merge duplicate customers into one, with undo for 30 days.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Core\Migrations\Schema;
use WP_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Merging writes Bookalia's own tables in one go; nothing here can be cached.

/**
 * The owner picks the customer to keep and, for each detail, whose value stays. Everything that
 * belongs to the other customers moves to the kept one: bookings, payments, devices, alerts, and
 * every table an add-on names with the `bookalia_customer_merge_tables` filter. Tags, form answers
 * (profile) and notes are joined. The other customers are then deleted.
 *
 * Each merge is saved in customer_merges with a snapshot: the deleted rows, the kept customer's
 * values before, and the ids of the rows that moved. Undo puts all of it back. The snapshot is
 * removed after 30 days (Action Scheduler), and then the merge can no longer be undone.
 */
final class CustomerMerge {

	public const UNDO_DAYS = 30;

	public const EXPIRE_HOOK = 'bookalia_customer_merge_expire';

	public const MAX_AT_ONCE = 10;

	/**
	 * Details the owner can pick, with their columns.
	 */
	public const FIELDS = array(
		'name'         => array( 'first_name', 'last_name' ),
		'email'        => array( 'email' ),
		'phone'        => array( 'phone_code', 'phone', 'phone_key' ),
		'birthday'     => array( 'birthday' ),
		'gender'       => array( 'gender' ),
		'group'        => array( 'group_id' ),
		'photo'        => array( 'photo_id' ),
		'address'      => array( 'address', 'address_parts' ),
		'account'      => array( 'wp_user_id' ),
		'note'         => array( 'note' ),
		'health_note'  => array( 'health_note' ),
		'marketing_ok' => array( 'marketing_ok' ),
		'reminders'    => array( 'reminders' ),
	);

	/**
	 * Columns joined from every customer, and the dates kept from the oldest.
	 */
	public const JOINED = array( 'tags', 'profile', 'welcome', 'created_at' );

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::EXPIRE_HOOK, array( self::class, 'expire' ) );
		add_action( 'bookalia_customer_erased', array( self::class, 'erased' ) );
	}

	/**
	 * A customer deleted their data: remove merge snapshots that hold it (no undo for those).
	 *
	 * @param int|string $id Customer id.
	 * @return void
	 */
	public static function erased( $id ): void {
		global $wpdb;
		if ( ! Schema::exists( 'customer_merges' ) ) {
			return;
		}
		// merged_ids is a comma list of ids. Plain SQL that works on every database WordPress runs on.
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET snapshot = NULL, names = NULL WHERE kept_id = %d OR CONCAT( ',', merged_ids, ',' ) LIKE %s", Schema::table( 'customer_merges' ), (int) $id, '%,' . (int) $id . ',%' ) );
	}

	/**
	 * Tables that point to a customer: "short table name" => column. Free's own, plus the ones
	 * add-ons add. Each listed table must have an `id` column for undo to move its rows back.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	public static function tables(): array {
		$tables = array(
			array( 'bookings', 'customer_id' ),
			array( 'payments', 'customer_id' ),
			array( 'push_subscriptions', 'customer_id' ),
			array( 'alerts', 'customer_id' ),
		);
		/**
		 * Tables with a customer id that move to the kept customer when customers are merged.
		 * An add-on adds gift cards, packages, memberships, loyalty, family members, chat and more.
		 * A table that does not exist (its module is off) is skipped.
		 *
		 * @param array<int, array{0: string, 1: string}> $tables List of array( short table name, column ).
		 */
		$tables = (array) apply_filters( 'bookalia_customer_merge_tables', $tables );
		$out    = array();
		foreach ( $tables as $t ) {
			if ( is_array( $t ) && isset( $t[0], $t[1] ) && preg_match( '/^[a-z0-9_]+$/', (string) $t[0] ) && preg_match( '/^[a-z0-9_]+$/', (string) $t[1] ) ) {
				$out[ $t[0] . '|' . $t[1] ] = array( (string) $t[0], (string) $t[1] );
			}
		}
		return array_values( $out );
	}

	/**
	 * What the merge screen needs for a group: the customers with their counts, the details to
	 * pick and the default choice for each.
	 *
	 * @param int[] $ids Customer ids, the one to keep first.
	 * @return array|WP_Error
	 */
	public static function preview( array $ids ) {
		$rows = self::rows( $ids );
		if ( count( $rows ) < 2 ) {
			return self::error( __( 'Pick at least two to merge.', 'bookalia' ) );
		}
		$keep = (int) array_key_first( $rows );
		return array(
			'keep'    => $keep,
			'choices' => self::defaults( $keep, $rows ),
			'counts'  => self::counts( array_keys( $rows ) ),
		);
	}

	/**
	 * Merge customers into one.
	 *
	 * @param int    $keep    Customer to keep.
	 * @param int[]  $others  Customers merged into it (they are deleted).
	 * @param array  $choices Detail key => customer id whose value stays ("both" for notes).
	 * @param string $how     manual, email or import, for the log.
	 * @return array|WP_Error id (log), kept, merged, moved (rows per table).
	 */
	public static function merge( int $keep, array $others, array $choices = array(), string $how = 'manual' ) {
		global $wpdb;
		$others = array_values( array_diff( array_unique( array_map( 'intval', $others ) ), array( $keep, 0 ) ) );
		if ( ! $others ) {
			return self::error( __( 'Pick at least two to merge.', 'bookalia' ) );
		}
		if ( count( $others ) + 1 > self::MAX_AT_ONCE ) {
			/* translators: %d: most at once. */
			return self::error( sprintf( __( 'Merge up to %d at once.', 'bookalia' ), self::MAX_AT_ONCE ) );
		}
		$rows = self::rows( array_merge( array( $keep ), $others ) );
		if ( ! isset( $rows[ $keep ] ) || count( $rows ) !== count( $others ) + 1 ) {
			/* translators: %s: business word for customers. */
			return self::error( sprintf( __( 'Some of these %s are gone. Reload and try again.', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ), 404 );
		}
		$choices = array_merge( self::defaults( $keep, $rows ), self::clean_choices( $choices, array_keys( $rows ) ) );
		$values  = self::values( $keep, $rows, $choices );
		$before  = $rows[ $keep ];
		$account = (int) ( $values['wp_user_id'] ?? 0 );
		if ( 'import' !== $how && $account > 0 && (int) ( $before['wp_user_id'] ?? 0 ) !== $account && ! current_user_can( 'edit_user', $account ) ) {
			// Moving a website login to another record needs the right to edit that login.
			return self::error( __( 'You cannot move this website login. Keep the login of the record you keep.', 'bookalia' ), 403 );
		}

		// No database transaction: the steps go in a safe order instead. Rows move first, then the
		// log is written, the kept customer changes and the others are deleted, so a failure never loses data.
		$moved = array();
		$stuck = array();
		foreach ( self::tables() as list( $short, $column ) ) {
			if ( ! Schema::exists( $short ) || ! self::has_column( $short, 'id' ) || ! self::has_column( $short, $column ) ) {
				continue;
			}
			$table = Schema::table( $short );
			$name  = $short . '|' . $column;
			foreach ( $others as $id ) {
				$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE %i = %d', $table, $column, $id ) ) );
				if ( ! $ids ) {
					continue;
				}
				// IGNORE: a row that would break a unique key (for example one settings row per
				// customer) stays where it is; the kept customer's own row wins. Undo brings it back.
				$wpdb->query( $wpdb->prepare( 'UPDATE IGNORE %i SET %i = %d WHERE %i = %d', $table, $column, $keep, $column, $id ) );
				$left = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE %i = %d', $table, $column, $id ) ) );
				$went = array_values( array_diff( $ids, $left ) );
				if ( $went ) {
					$moved[ $name ][ $id ] = $went;
				}
				if ( $left ) {
					$stuck[ $name ] = ( $stuck[ $name ] ?? 0 ) + count( $left );
				}
			}
		}
		$values['updated_at'] = gmdate( 'Y-m-d H:i:s' );
		$names                = array();
		foreach ( $others as $id ) {
			$names[] = trim( $rows[ $id ]['first_name'] . ' ' . $rows[ $id ]['last_name'] );
		}
		// The log goes first: it is what undo needs.
		$now    = gmdate( 'Y-m-d H:i:s' );
		$logged = $wpdb->insert(
			Schema::table( 'customer_merges' ),
			array(
				'kept_id'    => $keep,
				'merged_ids' => implode( ',', $others ),
				'names'      => (string) wp_json_encode(
					array(
						'kept'   => trim( $values['first_name'] . ' ' . $values['last_name'] ),
						'merged' => $names,
					)
				),
				'snapshot'   => (string) wp_json_encode(
					array(
						'kept_before' => $before,
						'merged'      => array_values( array_intersect_key( $rows, array_flip( $others ) ) ),
						'moved'       => $moved,
						'stuck'       => $stuck,
					)
				),
				'user_id'    => get_current_user_id() ? get_current_user_id() : null,
				'how'        => sanitize_key( $how ),
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		if ( ! $logged ) {
			// No log, no undo: put the rows back and stop before anything is deleted.
			foreach ( $moved as $name => $per ) {
				list( $short, $column ) = explode( '|', $name );
				foreach ( $per as $id => $ids ) {
					foreach ( $ids as $row_id ) {
						$wpdb->update( Schema::table( $short ), array( $column => $id ), array( 'id' => $row_id ), array( '%d' ), array( '%d' ) );
					}
				}
			}
			return self::error( __( 'We could not save this. Try again.', 'bookalia' ), 500 );
		}
		$log_id  = (int) $wpdb->insert_id;
		$saved   = $wpdb->update( Schema::table( 'customers' ), $values, array( 'id' => $keep ) );
		$deleted = 0;
		foreach ( $others as $id ) {
			$deleted += (int) $wpdb->delete( Schema::table( 'customers' ), array( 'id' => $id ), array( '%d' ) );
		}
		if ( false === $saved || count( $others ) !== $deleted ) {
			// Logged above, so it can still be undone.
			return self::error( __( 'Only part of the merge worked. Undo it from the merge log and try again.', 'bookalia' ), 500 );
		}

		if ( function_exists( 'as_schedule_single_action' ) && $log_id ) {
			as_schedule_single_action( time() + self::UNDO_DAYS * DAY_IN_SECONDS, self::EXPIRE_HOOK, array( $log_id ), 'bookalia' );
		}
		$counts = array();
		foreach ( $moved as $name => $per ) {
			$counts[ strtok( $name, '|' ) ] = ( $counts[ strtok( $name, '|' ) ] ?? 0 ) + array_sum( array_map( 'count', $per ) );
		}
		/** This action is documented in src/Customers/CustomerRepository.php */
		do_action( 'bookalia_customer_saved', $keep, $values, false );
		/**
		 * Customers were merged into one. An add-on tidies data that is more than a column
		 * here (for example a loyalty balance or a chat contact).
		 *
		 * @param int   $keep   The kept customer.
		 * @param int[] $others The customers merged into it (now deleted).
		 * @param int   $log_id The merge log row, for undo.
		 */
		do_action( 'bookalia_customers_merged', $keep, $others, $log_id );
		return array(
			'id'     => $log_id,
			'kept'   => $keep,
			'merged' => $others,
			'moved'  => $counts,
		);
	}

	/**
	 * Undo a merge: bring the merged customers back with their rows, and the kept customer's
	 * details as they were before.
	 *
	 * @param int $log_id Merge log id.
	 * @return array|WP_Error kept, restored.
	 */
	public static function undo( int $log_id ) {
		global $wpdb;
		$log = self::log_row( $log_id );
		if ( ! $log ) {
			return self::error( __( 'This merge was not found.', 'bookalia' ), 404 );
		}
		if ( ! self::can_undo( $log ) ) {
			return self::error( __( 'This merge can no longer be undone.', 'bookalia' ), 409 );
		}
		$snap = json_decode( (string) $log['snapshot'], true );
		$keep = (int) $log['kept_id'];
		if ( ! is_array( $snap ) || ! self::rows( array( $keep ) ) ) {
			return self::error( __( 'This merge can no longer be undone.', 'bookalia' ), 409 );
		}
		// A website login that moved with the merge moves back: the same right as moving it.
		$now_login = (int) ( self::rows( array( $keep ) )[ $keep ]['wp_user_id'] ?? 0 );
		$old_login = (int) ( $snap['kept_before']['wp_user_id'] ?? 0 );
		if ( $now_login !== $old_login ) {
			foreach ( array_filter( array( $now_login, $old_login ) ) as $login ) {
				if ( get_userdata( $login ) && ! current_user_can( 'edit_user', $login ) ) {
					return self::error( __( 'You do not have permission to change this', 'bookalia' ), 403 );
				}
			}
		}
		$table    = Schema::table( 'customers' );
		$restored = array();
		foreach ( (array) ( $snap['merged'] ?? array() ) as $row ) {
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				continue;
			}
			if ( $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', $table, (int) $row['id'] ) ) ) {
				continue;
			}
			if ( $wpdb->insert( $table, self::known_columns( $row ) ) ) {
				$restored[] = (int) $row['id'];
			}
		}
		foreach ( (array) ( $snap['moved'] ?? array() ) as $name => $per ) {
			list( $short, $column ) = array_pad( explode( '|', (string) $name ), 2, '' );
			if ( ! preg_match( '/^[a-z0-9_]+$/', $short ) || ! preg_match( '/^[a-z0-9_]+$/', $column ) || ! Schema::exists( $short ) ) {
				continue;
			}
			foreach ( (array) $per as $old => $ids ) {
				$ids = array_filter( array_map( 'intval', (array) $ids ) );
				if ( ! $ids ) {
					continue;
				}
				$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $in is only %d placeholders, filled from the array.
				$wpdb->query( $wpdb->prepare( "UPDATE %i SET %i = %d WHERE %i = %d AND id IN ($in)", array_merge( array( Schema::table( $short ), $column, (int) $old, $column, $keep ), $ids ) ) );
			}
		}
		$before = is_array( $snap['kept_before'] ?? null ) ? $snap['kept_before'] : array();
		$put    = array_intersect_key( $before, array_flip( array_merge( self::columns(), self::JOINED ) ) );
		unset( $put['id'] );
		if ( $put ) {
			$put['updated_at'] = gmdate( 'Y-m-d H:i:s' );
			$wpdb->update( $table, self::known_columns( $put ), array( 'id' => $keep ) );
		}
		$wpdb->update(
			Schema::table( 'customer_merges' ),
			array(
				'undone_at'  => gmdate( 'Y-m-d H:i:s' ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $log_id )
		);
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::EXPIRE_HOOK, array( $log_id ), 'bookalia' );
		}
		/**
		 * A merge was undone: the merged customers are back.
		 *
		 * @param int   $keep     The kept customer.
		 * @param int[] $restored The customers brought back.
		 * @param int   $log_id   The merge log row.
		 */
		do_action( 'bookalia_customers_unmerged', $keep, $restored, $log_id );
		return array(
			'kept'     => $keep,
			'restored' => $restored,
		);
	}

	/**
	 * Merge every group of customers with exactly the same email. The kept one is the one with
	 * the most bookings (the oldest when even); empty details are filled from the others.
	 *
	 * @param int $limit Most groups in one go.
	 * @return array{groups: int, merged: int, left: int}
	 */
	public static function merge_all_email( int $limit = 100 ): array {
		$groups = Duplicates::email_groups();
		$done   = 0;
		$merged = 0;
		foreach ( array_slice( $groups, 0, $limit ) as $ids ) {
			$counts = self::counts( $ids );
			usort(
				$ids,
				static function ( int $a, int $b ) use ( $counts ): int {
					$more = ( $counts[ $b ]['bookings'] ?? 0 ) <=> ( $counts[ $a ]['bookings'] ?? 0 );
					return 0 !== $more ? $more : $a <=> $b;
				}
			);
			$keep   = array_shift( $ids );
			$result = self::merge( $keep, array_slice( $ids, 0, self::MAX_AT_ONCE - 1 ), array(), 'email' );
			if ( ! is_wp_error( $result ) ) {
				++$done;
				$merged += count( $result['merged'] );
			}
		}
		return array(
			'groups' => $done,
			'merged' => $merged,
			'left'   => count( Duplicates::email_groups() ),
		);
	}

	/**
	 * Recent merges, newest first, for the log and Undo.
	 *
	 * @param int $limit Most rows.
	 * @return array<int, array>
	 */
	public static function recent( int $limit = 50 ): array {
		global $wpdb;
		if ( ! Schema::exists( 'customer_merges' ) ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, kept_id, merged_ids, names, how, user_id, undone_at, created_at, snapshot IS NOT NULL AS has_snapshot FROM %i ORDER BY id DESC LIMIT %d', Schema::table( 'customer_merges' ), $limit ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$names = json_decode( (string) $row['names'], true );
			$out[] = array(
				'id'         => (int) $row['id'],
				'kept_id'    => (int) $row['kept_id'],
				'kept'       => (string) ( $names['kept'] ?? '' ),
				'merged'     => array_values( array_map( 'strval', (array) ( $names['merged'] ?? array() ) ) ),
				'how'        => (string) $row['how'],
				'undone'     => ! empty( $row['undone_at'] ),
				'created_at' => (string) $row['created_at'],
				'can_undo'   => self::can_undo(
					array(
						'undone_at'  => $row['undone_at'],
						'created_at' => $row['created_at'],
						'snapshot'   => $row['has_snapshot'] ? '1' : null,
					)
				),
			);
		}
		return $out;
	}

	/**
	 * Action Scheduler, 30 days after a merge: remove its snapshot. Undo is no longer possible.
	 *
	 * @param int|string $log_id Merge log id.
	 * @return void
	 */
	public static function expire( $log_id ): void {
		global $wpdb;
		$wpdb->update(
			Schema::table( 'customer_merges' ),
			array(
				'snapshot'   => null,
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => (int) $log_id )
		);
	}

	/**
	 * Bookings, payments and moved rows per customer, for the merge screen.
	 *
	 * @param int[] $ids Customer ids.
	 * @return array<int, array{bookings: int, payments: int}>
	 */
	public static function counts( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = array(
				'bookings' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE customer_id = %d', Schema::table( 'bookings' ), $id ) ),
				'payments' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE customer_id = %d', Schema::table( 'payments' ), $id ) ),
			);
		}
		return $out;
	}

	/**
	 * The default choice for each detail: the kept customer's value, or the first other
	 * customer's when the kept one has none. Notes are kept from all ("both") when more than one has some.
	 *
	 * @param int   $keep Kept id.
	 * @param array $rows Rows by id, kept first.
	 * @return array<string, int|string>
	 */
	public static function defaults( int $keep, array $rows ): array {
		$out = array();
		foreach ( self::FIELDS as $key => $columns ) {
			$out[ $key ] = $keep;
			if ( ! self::blank( $rows[ $keep ], $columns ) ) {
				continue;
			}
			foreach ( $rows as $id => $row ) {
				if ( ! self::blank( $row, $columns ) ) {
					$out[ $key ] = (int) $id;
					break;
				}
			}
		}
		$notes = array_filter(
			array_map(
				static function ( array $r ): string {
					return trim( (string) $r['note'] );
				},
				$rows
			)
		);
		if ( count( array_unique( $notes ) ) > 1 ) {
			$out['note'] = 'both';
		}
		return $out;
	}

	/**
	 * The kept customer's new values.
	 *
	 * @param int   $keep    Kept id.
	 * @param array $rows    Rows by id.
	 * @param array $choices Detail => id or "both".
	 * @return array Columns.
	 */
	private static function values( int $keep, array $rows, array $choices ): array {
		$values = array();
		foreach ( self::FIELDS as $key => $columns ) {
			$from = $choices[ $key ] ?? $keep;
			if ( 'note' === $key && 'both' === $from ) {
				$values['note'] = implode( "\n\n", array_unique( array_filter( array_map( 'trim', wp_list_pluck( $rows, 'note' ) ) ) ) );
				continue;
			}
			$src = $rows[ (int) $from ] ?? $rows[ $keep ];
			foreach ( $columns as $column ) {
				if ( array_key_exists( $column, $src ) ) {
					$values[ $column ] = $src[ $column ];
				}
			}
		}
		// Tags from everyone.
		$tags = array();
		foreach ( $rows as $row ) {
			$tags = array_merge( $tags, CustomerValidator::tags_list( (string) ( $row['tags'] ?? '' ) ) );
		}
		$values['tags'] = CustomerValidator::tags_text( array_values( array_unique( $tags ) ) );
		// Form answers from everyone; the kept customer's answer wins.
		$profile = array();
		$filled  = static fn( $v ): bool => '' !== $v && null !== $v && array() !== $v;
		foreach ( $rows as $id => $row ) {
			$decoded = json_decode( (string) ( $row['profile'] ?? '' ), true );
			if ( (int) $id !== $keep && is_array( $decoded ) ) {
				$profile = array_merge( $profile, array_filter( $decoded, $filled ) );
			}
		}
		$mine = json_decode( (string) ( $rows[ $keep ]['profile'] ?? '' ), true );
		if ( is_array( $mine ) ) {
			$profile = array_merge( $profile, array_filter( $mine, $filled ) );
		}
		$values['profile'] = $profile ? (string) wp_json_encode( $profile ) : null;
		$values['welcome'] = max( array_map( 'intval', wp_list_pluck( $rows, 'welcome' ) ) );
		// "Customer since" is the oldest date.
		$dates                = array_filter( wp_list_pluck( $rows, 'created_at' ) );
		$values['created_at'] = $dates ? min( $dates ) : $rows[ $keep ]['created_at'];
		return self::known_columns( $values );
	}

	/**
	 * Only choices about the given customers.
	 *
	 * @param array $choices Raw choices.
	 * @param int[] $ids     Customer ids.
	 * @return array
	 */
	private static function clean_choices( array $choices, array $ids ): array {
		$out = array();
		foreach ( $choices as $key => $from ) {
			$key = sanitize_key( (string) $key );
			if ( ! isset( self::FIELDS[ $key ] ) ) {
				continue;
			}
			if ( 'note' === $key && 'both' === $from ) {
				$out[ $key ] = 'both';
			} elseif ( in_array( (int) $from, $ids, true ) ) {
				$out[ $key ] = (int) $from;
			}
		}
		return $out;
	}

	/**
	 * Raw customer rows by id, in the order asked.
	 *
	 * @param int[] $ids Ids.
	 * @return array<int, array>
	 */
	private static function rows( array $ids ): array {
		global $wpdb;
		$out = array();
		foreach ( array_values( array_unique( array_map( 'intval', $ids ) ) ) as $id ) {
			$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'customers' ), $id ), ARRAY_A );
			if ( $row ) {
				$out[ $id ] = $row;
			}
		}
		return $out;
	}

	/**
	 * Whether all the columns of a detail are empty.
	 *
	 * @param array    $row     Row.
	 * @param string[] $columns Columns.
	 * @return bool
	 */
	private static function blank( array $row, array $columns ): bool {
		foreach ( $columns as $column ) {
			$v = $row[ $column ] ?? '';
			if ( null !== $v && '' !== trim( (string) $v ) && '0' !== (string) $v ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Every column a detail can change.
	 *
	 * @return string[]
	 */
	private static function columns(): array {
		return array_merge( ...array_values( self::FIELDS ) );
	}

	/**
	 * Only columns the customers table has.
	 *
	 * @param array $values Column => value.
	 * @return array
	 */
	private static function known_columns( array $values ): array {
		static $cols = null;
		if ( null === $cols ) {
			global $wpdb;
			$cols = array_flip( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Schema::table( 'customers' ) ) ) );
		}
		return array_intersect_key( $values, $cols );
	}

	/**
	 * Whether a table has a column.
	 *
	 * @param string $short  Short table name.
	 * @param string $column Column.
	 * @return bool
	 */
	private static function has_column( string $short, string $column ): bool {
		static $seen = array();
		if ( ! isset( $seen[ $short ] ) ) {
			global $wpdb;
			$seen[ $short ] = array_flip( (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Schema::table( $short ) ) ) );
		}
		return isset( $seen[ $short ][ $column ] );
	}

	/**
	 * One merge log row.
	 *
	 * @param int $id Log id.
	 * @return array|null
	 */
	private static function log_row( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'customer_merges' ), $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * Whether a merge can still be undone.
	 *
	 * @param array $log Log row (undone_at, created_at, snapshot).
	 * @return bool
	 */
	private static function can_undo( array $log ): bool {
		return empty( $log['undone_at'] ) && null !== $log['snapshot'] && '' !== (string) $log['snapshot']
			&& strtotime( (string) $log['created_at'] . ' UTC' ) > time() - self::UNDO_DAYS * DAY_IN_SECONDS;
	}

	/**
	 * A field error.
	 *
	 * @param string $message Message.
	 * @param int    $status  HTTP status.
	 * @return WP_Error
	 */
	private static function error( string $message, int $status = 422 ): WP_Error {
		return new WP_Error( 'bookalia_merge', $message, array( 'status' => $status ) );
	}
}
