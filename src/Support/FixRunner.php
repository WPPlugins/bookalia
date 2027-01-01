<?php
/**
 * The fixed list of things a fix file may do, with preview, backup and undo.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

use Bookalia\Core\Migrations\Migrator;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixes change Bookalia's own rows and settings, with a backup.

/**
 * Operations (anything else is refused):
 * - set_setting    { module, key, value } or { option, value }
 * - delete_setting { module, key } or { option }
 * - update_row     { table, id, set: { column: value } }  (allowed tables and columns only)
 * - delete_orphans { table }  (rows whose parent row is gone)
 * - rerun_migration { key: "core" or a module id, version }
 * - clear_cache    {}
 * - cancel_job     { hook, action_id? }  (Bookalia background jobs only)
 * - reschedule_job { hook, action_id?, when }
 *
 * Everything is checked before anything changes. Settings and rows change in one database
 * transaction; database updates, caches and jobs run after it. Old values are saved, so
 * Undo can put them back.
 */
final class FixRunner {

	public const HISTORY = 'bookalia_fix_history';

	public const KEEP = 10;

	public const MAX_ROWS = 5000;

	public const OPS = array( 'set_setting', 'delete_setting', 'update_row', 'delete_orphans', 'rerun_migration', 'clear_cache', 'cancel_job', 'reschedule_job' );

	/**
	 * Tables and the columns a fix may change. Ids, tokens, links to WordPress users and times
	 * the plugin keeps are never on this list.
	 */
	public const ROWS = array(
		'bookings'           => array( 'status', 'start_utc', 'end_utc', 'timezone', 'location_id', 'customer_id', 'total_cents', 'paid_cents', 'extra_cents', 'pay_status', 'currency', 'private_note', 'customer_note', 'hold_until' ),
		'booking_items'      => array( 'service_id', 'staff_id', 'start_utc', 'end_utc', 'duration_min', 'price_cents', 'people' ),
		'customers'          => array( 'first_name', 'last_name', 'email', 'phone_code', 'phone', 'phone_key', 'birthday', 'gender', 'group_id', 'note', 'marketing_ok', 'status', 'address', 'tags' ),
		'services'           => array( 'category_id', 'name', 'description', 'price_cents', 'duration_min', 'buffer_before_min', 'buffer_after_min', 'capacity', 'min_notice_min', 'reschedule_notice_min', 'cancel_notice_min', 'show_online', 'show_price', 'available_from', 'available_to', 'max_per_day', 'status', 'web_status', 'step_min', 'own_hours', 'sort', 'slug' ),
		'staff'              => array( 'name', 'first_name', 'last_name', 'email', 'phone_code', 'phone', 'role_title', 'color', 'custom_hours', 'max_per_day' ),
		'staff_hours'        => array( 'weekday', 'start_local', 'end_local' ),
		'staff_breaks'       => array( 'weekday', 'start_local', 'end_local' ),
		'staff_days_off'     => array( 'date_from', 'date_to', 'note' ),
		'staff_special_days' => array( 'date', 'start_local', 'end_local', 'is_off' ),
		'location_hours'     => array( 'weekday', 'start_local', 'end_local' ),
		'service_hours'      => array( 'weekday', 'start_local', 'end_local' ),
		'service_days_off'   => array( 'date_from', 'date_to', 'note' ),
	);

	/**
	 * Child table => list of [ column, parent table ]. A row is an orphan when one parent is gone.
	 */
	public const ORPHANS = array(
		'booking_items'          => array( array( 'booking_id', 'bookings' ) ),
		'booking_extras'         => array( array( 'booking_item_id', 'booking_items' ) ),
		'booking_history'        => array( array( 'booking_id', 'bookings' ) ),
		'service_staff'          => array( array( 'service_id', 'services' ), array( 'staff_id', 'staff' ) ),
		'service_extra_services' => array( array( 'service_id', 'services' ), array( 'extra_id', 'service_extras' ) ),
		'staff_hours'            => array( array( 'staff_id', 'staff' ) ),
		'staff_breaks'           => array( array( 'staff_id', 'staff' ) ),
		'staff_days_off'         => array( array( 'staff_id', 'staff' ) ),
		'staff_special_days'     => array( array( 'staff_id', 'staff' ) ),
		'location_hours'         => array( array( 'location_id', 'locations' ) ),
		'service_hours'          => array( array( 'service_id', 'services' ) ),
		'service_days_off'       => array( array( 'service_id', 'services' ) ),
	);

	/**
	 * Setting keys and option names a fix may never touch.
	 */
	private const SECRET = '/pass|secret|token|key|auth|signature|nonce|cookie|salt|credential|private|license|licence/i';

	/**
	 * Options a fix may never touch, even when the name looks harmless.
	 */
	private const BLOCKED_OPTIONS = array( self::HISTORY, 'bookalia_google_calendar' );

	/**
	 * Options a fix may never touch.
	 *
	 * @return string[]
	 */
	private static function blocked_options(): array {
		/**
		 * Filters the options a support fix file may never change. Other plugins add their
		 * own options that hold access or sign-in data.
		 *
		 * @param string[] $options Option names.
		 */
		$more = (array) apply_filters( 'bookalia_fix_blocked_options', array() );
		return array_merge( self::BLOCKED_OPTIONS, array_map( 'strval', $more ) );
	}

	/**
	 * Check the shape of every operation. No database reads.
	 *
	 * @param array $operations Operations from the file.
	 * @return array|WP_Error Clean operations.
	 */
	public static function validate( array $operations ) {
		$out = array();
		foreach ( array_values( $operations ) as $i => $op ) {
			$clean = is_array( $op ) ? self::validate_one( $op ) : null;
			if ( ! is_array( $clean ) ) {
				return new WP_Error(
					'bookalia_fix_operation',
					/* translators: %d: number of the change in the fix file. */
					sprintf( __( 'Change %d in this fix file is not allowed. Nothing was changed.', 'bookalia' ), $i + 1 ),
					array(
						'status' => 422,
						'index'  => $i,
					)
				);
			}
			$out[] = $clean;
		}
		return $out;
	}

	/**
	 * One operation, cleaned, or null when it is not allowed.
	 *
	 * @param array $op Operation.
	 * @return array|null
	 */
	private static function validate_one( array $op ): ?array {
		$type = (string) ( $op['op'] ?? '' );
		if ( ! in_array( $type, self::OPS, true ) ) {
			return null;
		}
		switch ( $type ) {
			case 'set_setting':
			case 'delete_setting':
				$target = self::setting_target( $op );
				if ( null === $target ) {
					return null;
				}
				if ( 'set_setting' === $type ) {
					if ( ! array_key_exists( 'value', $op ) || ! self::safe_value( $op['value'] ) ) {
						return null;
					}
					$target['value'] = $op['value'];
				}
				return array_merge( array( 'op' => $type ), $target );

			case 'update_row':
				$table = (string) ( $op['table'] ?? '' );
				$id    = (int) ( $op['id'] ?? 0 );
				$set   = $op['set'] ?? null;
				if ( ! isset( self::ROWS[ $table ] ) || $id < 1 || ! is_array( $set ) || ! $set ) {
					return null;
				}
				foreach ( $set as $column => $value ) {
					if ( ! in_array( (string) $column, self::ROWS[ $table ], true ) || ! ( is_scalar( $value ) || null === $value ) || ( is_string( $value ) && strlen( $value ) > 10000 ) ) {
						return null;
					}
				}
				return array(
					'op'    => $type,
					'table' => $table,
					'id'    => $id,
					'set'   => $set,
				);

			case 'delete_orphans':
				$table = (string) ( $op['table'] ?? '' );
				return isset( self::orphans()[ $table ] ) ? array(
					'op'    => $type,
					'table' => $table,
				) : null;

			case 'rerun_migration':
				$key     = sanitize_key( (string) ( $op['key'] ?? '' ) );
				$version = (int) ( $op['version'] ?? 0 );
				return '' !== $key && $version > 0 ? array(
					'op'      => $type,
					'key'     => $key,
					'version' => $version,
				) : null;

			case 'clear_cache':
				return array( 'op' => $type );

			case 'cancel_job':
			case 'reschedule_job':
				$hook = (string) ( $op['hook'] ?? '' );
				if ( ! preg_match( '/^bookalia[a-z0-9_]*$/', $hook ) ) {
					return null;
				}
				$clean = array(
					'op'        => $type,
					'hook'      => $hook,
					'action_id' => max( 0, (int) ( $op['action_id'] ?? 0 ) ),
				);
				if ( 'reschedule_job' === $type ) {
					$when = strtotime( (string) ( $op['when'] ?? '' ) . ( preg_match( '/Z|[+-]\d\d:?\d\d$/', (string) ( $op['when'] ?? '' ) ) ? '' : ' UTC' ) );
					if ( false === $when ) {
						return null;
					}
					$clean['when'] = (int) $when;
				}
				return $clean;
		}
		return null;
	}

	/**
	 * Where a setting lives: { module, key } in bookalia_settings_{module}, or { option }.
	 *
	 * @param array $op Operation.
	 * @return array|null
	 */
	private static function setting_target( array $op ): ?array {
		if ( isset( $op['option'] ) ) {
			$name = (string) $op['option'];
			if ( ! preg_match( '/^bookalia_[a-z0-9_]{1,150}$/', $name ) || preg_match( self::SECRET, $name ) || in_array( $name, self::blocked_options(), true ) ) {
				return null;
			}
			return array( 'option' => $name );
		}
		$module = (string) ( $op['module'] ?? '' );
		$key    = (string) ( $op['key'] ?? '' );
		if ( ! preg_match( '/^[a-z0-9_]{1,60}$/', $module ) || ! preg_match( '/^[a-z0-9_]{1,80}$/', $key ) || preg_match( self::SECRET, $key ) ) {
			return null;
		}
		return array(
			'module' => $module,
			'key'    => $key,
		);
	}

	/**
	 * A value a setting may take: scalars, null and lists of them, with no secret-looking keys and no objects.
	 *
	 * @param mixed $value Value.
	 * @param int   $depth How deep we are.
	 * @return bool
	 */
	private static function safe_value( $value, int $depth = 0 ): bool {
		if ( is_scalar( $value ) || null === $value ) {
			return ! is_string( $value ) || strlen( $value ) <= 20000;
		}
		if ( ! is_array( $value ) || $depth > 5 ) {
			return false;
		}
		foreach ( $value as $key => $item ) {
			if ( ( is_string( $key ) && preg_match( self::SECRET, $key ) ) || ! self::safe_value( $item, $depth + 1 ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check every operation against the site and say what each will change, in plain words.
	 *
	 * @param array $operations Clean operations.
	 * @return array|WP_Error List of { text }.
	 */
	public static function preview( array $operations ) {
		$plan = self::plan( $operations );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		return array_map(
			static function ( array $step ): array {
				return array( 'text' => $step['text'] );
			},
			$plan
		);
	}

	/**
	 * Read what each operation will change. Nothing is written.
	 *
	 * @param array $operations Clean operations.
	 * @return array|WP_Error Steps: op plus what is there now, and text.
	 */
	private static function plan( array $operations ) {
		global $wpdb;
		$steps = array();
		foreach ( $operations as $i => $op ) {
			$step = $op;
			$fail = '';
			switch ( $op['op'] ) {
				case 'set_setting':
				case 'delete_setting':
					if ( isset( $op['option'] ) ) {
						$old = get_option( $op['option'], null );
						if ( is_array( $old ) && ! self::safe_value( $old ) ) {
							$fail = __( 'This setting holds a secret, so a fix file may not change it.', 'bookalia' );
							break;
						}
						$step['existed'] = null !== $old;
						$step['old']     = $old;
						$step['text']    = 'set_setting' === $op['op']
							/* translators: 1: setting name, 2: old value, 3: new value. */
							? sprintf( __( 'Change the setting %1$s from %2$s to %3$s.', 'bookalia' ), $op['option'], self::show( $old ), self::show( $op['value'] ) )
							/* translators: 1: setting name, 2: old value. */
							: sprintf( __( 'Remove the setting %1$s (now %2$s).', 'bookalia' ), $op['option'], self::show( $old ) );
					} else {
						$saved           = get_option( 'bookalia_settings_' . $op['module'], array() );
						$saved           = is_array( $saved ) ? $saved : array();
						$step['existed'] = array_key_exists( $op['key'], $saved );
						$step['old']     = $saved[ $op['key'] ] ?? null;
						$step['text']    = 'set_setting' === $op['op']
							/* translators: 1: setting name, 2: settings section, 3: old value, 4: new value. */
							? sprintf( __( 'Change the setting %1$s in %2$s from %3$s to %4$s.', 'bookalia' ), $op['key'], $op['module'], self::show( $step['old'] ), self::show( $op['value'] ) )
							/* translators: 1: setting name, 2: settings section, 3: old value. */
							: sprintf( __( 'Set %1$s in %2$s back to its default (now %3$s).', 'bookalia' ), $op['key'], $op['module'], self::show( $step['old'] ) );
					}
					break;

				case 'update_row':
					if ( ! Schema::exists( $op['table'] ) ) {
						$fail = __( 'A table in this fix file is not on this site.', 'bookalia' );
						break;
					}
					$columns = self::columns( $op['table'] );
					foreach ( array_keys( $op['set'] ) as $column ) {
						if ( ! in_array( $column, $columns, true ) ) {
							$fail = __( 'A column in this fix file is not on this site.', 'bookalia' );
							break 2;
						}
					}
					$keys = array_keys( $op['set'] );
					// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- One %i per column, the columns come from the table itself.
					$row = $wpdb->get_row( $wpdb->prepare( 'SELECT ' . implode( ', ', array_fill( 0, count( $keys ), '%i' ) ) . ' FROM %i WHERE id = %d', array_merge( $keys, array( Schema::table( $op['table'] ), $op['id'] ) ) ), ARRAY_A );
					if ( ! is_array( $row ) ) {
						/* translators: 1: kind of record, like booking, 2: its number. */
						$fail = sprintf( __( '%1$s %2$d is not on this site.', 'bookalia' ), self::table_label( $op['table'] ), $op['id'] );
						break;
					}
					$step['old'] = $row;
					$parts       = array();
					foreach ( $op['set'] as $column => $value ) {
						/* translators: 1: column name, 2: old value, 3: new value. */
						$parts[] = sprintf( __( '%1$s from %2$s to %3$s', 'bookalia' ), $column, self::show( $row[ $column ] ), self::show( $value ) );
					}
					/* translators: 1: kind of record, like booking, 2: its number, 3: list of changes. */
					$step['text'] = sprintf( __( 'Change %1$s %2$d: %3$s.', 'bookalia' ), self::table_label( $op['table'] ), $op['id'], implode( '; ', $parts ) );
					break;

				case 'delete_orphans':
					$where = self::orphan_where( $op['table'] );
					if ( null === $where ) {
						$fail = __( 'A table in this fix file is not on this site.', 'bookalia' );
						break;
					}
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed SQL, one check with %i placeholders per link.
					$count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i c WHERE ' . implode( ' OR ', array_fill( 0, count( $where['links'] ), '( c.%i > 0 AND NOT EXISTS (SELECT 1 FROM %i p WHERE p.id = c.%i) )' ) ), $where['args'] ) );
					if ( $count > self::MAX_ROWS ) {
						$fail = __( 'Too many rows to remove in one fix.', 'bookalia' );
						break;
					}
					$step['count'] = $count;
					/* translators: 1: number of rows, 2: table name. */
					$step['text'] = sprintf( _n( 'Remove %1$d leftover row from %2$s that belongs to nothing.', 'Remove %1$d leftover rows from %2$s that belong to nothing.', $count, 'bookalia' ), $count, $op['table'] );
					break;

				case 'rerun_migration':
					$migrations = self::migrations_for( $op['key'] );
					$versions   = array_map(
						static function ( $m ) {
							return $m->version();
						},
						$migrations
					);
					if ( ! in_array( $op['version'], $versions, true ) || $op['version'] > Migrator::current( $op['key'] ) ) {
						$fail = __( 'This database update is not on this site.', 'bookalia' );
						break;
					}
					$step['old'] = Migrator::current( $op['key'] );
					/* translators: 1: update number, 2: part of Bookalia, like core. */
					$step['text'] = sprintf( __( 'Run database update %1$d again for %2$s, and the updates after it.', 'bookalia' ), $op['version'], $op['key'] );
					break;

				case 'clear_cache':
					$step['text'] = __( 'Clear Bookalia caches and saved temporary data. They fill again by themselves.', 'bookalia' );
					break;

				case 'cancel_job':
				case 'reschedule_job':
					if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
						$fail = __( 'Background jobs are not running on this site.', 'bookalia' );
						break;
					}
					$jobs = self::find_jobs( $op['hook'], $op['action_id'] );
					if ( ! $jobs ) {
						$fail = __( 'A background job in this fix file is not waiting on this site.', 'bookalia' );
						break;
					}
					$step['jobs'] = $jobs;
					$step['text'] = 'cancel_job' === $op['op']
						/* translators: 1: number of jobs, 2: job name. */
						? sprintf( _n( 'Cancel %1$d waiting background job %2$s.', 'Cancel %1$d waiting background jobs %2$s.', count( $jobs ), 'bookalia' ), count( $jobs ), $op['hook'] )
						/* translators: 1: number of jobs, 2: job name, 3: new date and time. */
						: sprintf( _n( 'Move %1$d background job %2$s to %3$s.', 'Move %1$d background jobs %2$s to %3$s.', count( $jobs ), 'bookalia' ), count( $jobs ), $op['hook'], gmdate( 'Y-m-d H:i', $op['when'] ) . ' UTC' );
					break;
			}
			if ( '' !== $fail ) {
				return new WP_Error(
					'bookalia_fix_operation',
					/* translators: 1: number of the change, 2: why it cannot be done. */
					sprintf( __( 'Change %1$d: %2$s Nothing was changed.', 'bookalia' ), $i + 1, $fail ),
					array( 'status' => 422 )
				);
			}
			$steps[] = $step;
		}
		return $steps;
	}

	/**
	 * Apply a checked fix: back up old values, change everything, log it.
	 *
	 * @param array $fix Payload from FixFile::open().
	 * @return array|WP_Error The history entry, without backups.
	 */
	public static function apply( array $fix ) {
		foreach ( self::history() as $entry ) {
			if ( $entry['id'] === $fix['id'] && empty( $entry['undone'] ) ) {
				return new WP_Error( 'bookalia_fix_applied', __( 'This fix is already applied. Undo it first if you want to apply it again.', 'bookalia' ), array( 'status' => 409 ) );
			}
		}
		$steps = self::plan( $fix['operations'] );
		if ( is_wp_error( $steps ) ) {
			return $steps;
		}

		$backup = array();
		$later  = array();
		self::tx( 'begin' );
		try {
			foreach ( $steps as $step ) {
				if ( in_array( $step['op'], array( 'rerun_migration', 'clear_cache', 'cancel_job', 'reschedule_job' ), true ) ) {
					$later[] = $step;
					continue;
				}
				$backup[] = self::run_data_step( $step );
			}
			self::tx( 'commit' );
		} catch ( \Throwable $e ) {
			self::tx( 'rollback' );
			self::forget_option_cache( $steps );
			ErrorLog::add( 'support', 'Fix file failed: ' . $e->getMessage() );
			return new WP_Error( 'bookalia_fix_failed', __( 'The fix could not be applied, so nothing was changed.', 'bookalia' ), array( 'status' => 500 ) );
		}

		// Database updates, caches and jobs cannot be inside a transaction. They run after it.
		foreach ( $later as $step ) {
			$backup[] = self::run_later_step( $step );
		}

		$entry     = array(
			'id'      => $fix['id'],
			'title'   => $fix['title'],
			'note'    => $fix['note'],
			'changes' => wp_list_pluck( $steps, 'text' ),
			'applied' => gmdate( 'Y-m-d H:i:s' ),
			'user'    => get_current_user_id(),
			'undone'  => '',
			'backup'  => $backup,
		);
		$history   = self::history();
		$history[] = $entry;
		update_option( self::HISTORY, array_slice( $history, -self::KEEP ), false );

		/** This action is documented in src/Support/SupportFile.php */
		do_action( 'bookalia_support_log', 'fix_applied', sprintf( 'Fix file applied: %s', $fix['title'] ? $fix['title'] : $fix['id'] ) );
		do_action( 'bookalia_fix_applied', $entry );
		return self::summary( $entry );
	}

	/**
	 * Put back the old values of a fix. Only the newest fix that is still applied can be undone.
	 *
	 * @param string $id Fix id.
	 * @return array|WP_Error The history entry, without backups.
	 */
	public static function undo( string $id ) {
		$history = self::history();
		$at      = null;
		foreach ( $history as $i => $entry ) {
			if ( empty( $entry['undone'] ) ) {
				$at = $i;
			}
		}
		if ( null === $at || $history[ $at ]['id'] !== $id ) {
			return new WP_Error( 'bookalia_fix_undo', __( 'Only the newest fix can be undone. Undo the fixes after it first.', 'bookalia' ), array( 'status' => 409 ) );
		}
		$backup = array_reverse( (array) $history[ $at ]['backup'] );
		self::tx( 'begin' );
		try {
			foreach ( $backup as $item ) {
				self::restore_data( $item );
			}
			self::tx( 'commit' );
		} catch ( \Throwable $e ) {
			self::tx( 'rollback' );
			wp_cache_delete( 'alloptions', 'options' );
			ErrorLog::add( 'support', 'Fix undo failed: ' . $e->getMessage() );
			return new WP_Error( 'bookalia_fix_failed', __( 'The fix could not be undone, so nothing was changed.', 'bookalia' ), array( 'status' => 500 ) );
		}
		foreach ( $backup as $item ) {
			self::restore_later( $item );
		}
		$history[ $at ]['undone'] = gmdate( 'Y-m-d H:i:s' );
		update_option( self::HISTORY, $history, false );
		/** This action is documented in src/Support/SupportFile.php */
		do_action( 'bookalia_support_log', 'fix_undone', sprintf( 'Fix file undone: %s', $history[ $at ]['title'] ? $history[ $at ]['title'] : $id ) );
		do_action( 'bookalia_fix_undone', $history[ $at ] );
		return self::summary( $history[ $at ] );
	}

	/**
	 * Start, finish or roll back the database transaction. Inside a transaction that is already
	 * open (like the WordPress test suite's), a savepoint is used instead.
	 *
	 * @param string $what begin, commit or rollback.
	 * @return void
	 */
	private static function tx( string $what ): void {
		global $wpdb;
		/**
		 * How a fix keeps its changes together: transaction (default) or savepoint.
		 *
		 * @param string $mode Mode.
		 */
		$savepoint = 'savepoint' === apply_filters( 'bookalia_fix_transaction', 'transaction' );
		$sql       = array(
			'begin'    => $savepoint ? 'SAVEPOINT bookalia_fix' : 'START TRANSACTION',
			'commit'   => $savepoint ? 'RELEASE SAVEPOINT bookalia_fix' : 'COMMIT',
			'rollback' => $savepoint ? 'ROLLBACK TO SAVEPOINT bookalia_fix' : 'ROLLBACK',
		);
		$wpdb->query( $sql[ $what ] ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed statements.
	}

	/**
	 * Run a settings or row step and return its backup. Throws on a database error.
	 *
	 * @param array $step Step from plan().
	 * @return array Backup.
	 * @throws \RuntimeException When the database refuses a change.
	 */
	private static function run_data_step( array $step ): array {
		global $wpdb;
		switch ( $step['op'] ) {
			case 'set_setting':
			case 'delete_setting':
				$value = 'set_setting' === $step['op'] ? $step['value'] : null;
				if ( isset( $step['option'] ) ) {
					self::put_option( $step['option'], 'set_setting' === $step['op'], $value );
					return array(
						'type'    => 'option',
						'option'  => $step['option'],
						'existed' => $step['existed'],
						'old'     => $step['old'],
					);
				}
				self::put_module_key( $step['module'], $step['key'], 'set_setting' === $step['op'], $value );
				return array(
					'type'    => 'module',
					'module'  => $step['module'],
					'key'     => $step['key'],
					'existed' => $step['existed'],
					'old'     => $step['old'],
				);

			case 'update_row':
				$set = array();
				foreach ( $step['set'] as $column => $value ) {
					$set[ $column ] = self::clean_cell( $column, $value );
				}
				if ( in_array( 'updated_at', self::columns( $step['table'] ), true ) ) {
					$set['updated_at'] = gmdate( 'Y-m-d H:i:s' );
				}
				if ( false === $wpdb->update( Schema::table( $step['table'] ), $set, array( 'id' => $step['id'] ) ) ) {
					throw new \RuntimeException( 'Row update failed: ' . esc_html( $wpdb->last_error ) );
				}
				return array(
					'type'  => 'row',
					'table' => $step['table'],
					'id'    => $step['id'],
					'old'   => $step['old'],
				);

			case 'delete_orphans':
				$where = self::orphan_where( $step['table'] );
				if ( null === $where ) {
					throw new \RuntimeException( 'A table is missing.' );
				}
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Fixed SQL, one check with %i placeholders per link.
				$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT c.* FROM %i c WHERE ' . implode( ' OR ', array_fill( 0, count( $where['links'] ), '( c.%i > 0 AND NOT EXISTS (SELECT 1 FROM %i p WHERE p.id = c.%i) )' ) ), $where['args'] ), ARRAY_A );
				foreach ( array_chunk( array_map( 'intval', wp_list_pluck( $rows, 'id' ) ), 500 ) as $ids ) {
					$sql = $wpdb->prepare( 'DELETE FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( Schema::table( $step['table'] ) ), $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One %d per id.
					if ( false === $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared above.
						throw new \RuntimeException( 'Delete failed: ' . esc_html( $wpdb->last_error ) );
					}
				}
				return array(
					'type'  => 'orphans',
					'table' => $step['table'],
					'rows'  => $rows,
				);
		}
		return array( 'type' => 'none' );
	}

	/**
	 * Run a database update, cache or job step and return its backup.
	 *
	 * @param array $step Step from plan().
	 * @return array Backup.
	 */
	private static function run_later_step( array $step ): array {
		switch ( $step['op'] ) {
			case 'rerun_migration':
				self::save_version( $step['key'], $step['version'] - 1 );
				Migrator::run( $step['key'], self::migrations_for( $step['key'] ) );
				return array(
					'type' => 'migration',
					'key'  => $step['key'],
					'old'  => $step['old'],
				);

			case 'clear_cache':
				self::clear_caches();
				return array( 'type' => 'cache' );

			case 'cancel_job':
				foreach ( $step['jobs'] as $job ) {
					\ActionScheduler::store()->cancel_action( $job['id'] );
				}
				return array(
					'type' => 'jobs_cancelled',
					'jobs' => $step['jobs'],
				);

			case 'reschedule_job':
				$moved = array();
				foreach ( $step['jobs'] as $job ) {
					\ActionScheduler::store()->cancel_action( $job['id'] );
					$job['new_id'] = (int) as_schedule_single_action( $step['when'], $job['hook'], $job['args'], $job['group'] );
					$moved[]       = $job;
				}
				return array(
					'type' => 'jobs_moved',
					'jobs' => $moved,
				);
		}
		return array( 'type' => 'none' );
	}

	/**
	 * Put back settings and rows. Throws on a database error.
	 *
	 * @param array $item Backup.
	 * @return void
	 * @throws \RuntimeException When the database refuses a change.
	 */
	private static function restore_data( array $item ): void {
		global $wpdb;
		switch ( $item['type'] ?? '' ) {
			case 'option':
				self::put_option( $item['option'], ! empty( $item['existed'] ), $item['old'] );
				break;
			case 'module':
				self::put_module_key( $item['module'], $item['key'], ! empty( $item['existed'] ), $item['old'] );
				break;
			case 'row':
				if ( false === $wpdb->update( Schema::table( $item['table'] ), (array) $item['old'], array( 'id' => (int) $item['id'] ) ) ) {
					throw new \RuntimeException( 'Row restore failed: ' . esc_html( $wpdb->last_error ) );
				}
				break;
			case 'orphans':
				foreach ( (array) $item['rows'] as $row ) {
					if ( false === $wpdb->replace( Schema::table( $item['table'] ), (array) $row ) ) {
						throw new \RuntimeException( 'Row restore failed: ' . esc_html( $wpdb->last_error ) );
					}
				}
				break;
		}
	}

	/**
	 * Put back database versions and jobs.
	 *
	 * @param array $item Backup.
	 * @return void
	 */
	private static function restore_later( array $item ): void {
		switch ( $item['type'] ?? '' ) {
			case 'migration':
				self::save_version( $item['key'], (int) $item['old'] );
				break;
			case 'jobs_cancelled':
				foreach ( (array) $item['jobs'] as $job ) {
					as_schedule_single_action( max( time(), (int) $job['time'] ), $job['hook'], (array) $job['args'], (string) $job['group'] );
				}
				break;
			case 'jobs_moved':
				foreach ( (array) $item['jobs'] as $job ) {
					if ( ! empty( $job['new_id'] ) ) {
						\ActionScheduler::store()->cancel_action( (int) $job['new_id'] );
					}
					as_schedule_single_action( max( time(), (int) $job['time'] ), $job['hook'], (array) $job['args'], (string) $job['group'] );
				}
				break;
		}
	}

	/**
	 * Save or remove a whole option. Throws when the database refuses.
	 *
	 * @param string $name   Option.
	 * @param bool   $exists Whether it should exist after.
	 * @param mixed  $value  Value.
	 * @return void
	 */
	private static function put_option( string $name, bool $exists, $value ): void {
		if ( ! $exists ) {
			delete_option( $name );
			return;
		}
		$value = self::clean_value( $value );
		if ( get_option( $name, null ) === $value ) {
			return;
		}
		update_option( $name, $value, false );
		wp_cache_delete( $name, 'options' );
	}

	/**
	 * Save or remove one key in a settings module, cleaned by the module's schema.
	 *
	 * @param string $module Module.
	 * @param string $key    Key.
	 * @param bool   $exists Whether it should exist after.
	 * @param mixed  $value  Value.
	 * @return void
	 */
	private static function put_module_key( string $module, string $key, bool $exists, $value ): void {
		$name  = 'bookalia_settings_' . $module;
		$saved = get_option( $name, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( $exists ) {
			$schema = \Bookalia\Core\Plugin::instance()->settings()->schema( $module );
			// A known setting is cleaned by its own schema, any other value as plain data.
			$saved[ $key ] = isset( $schema[ $key ] )
				? ( \Bookalia\Core\Plugin::instance()->settings()->sanitize( $module, array( $key => $value ) )[ $key ] ?? null )
				: self::clean_value( $value );
		} else {
			unset( $saved[ $key ] );
		}
		update_option( $name, $saved, false );
	}

	/**
	 * Clean a setting value before it is saved: text keeps only simple HTML, numbers and true or
	 * false stay, anything else is dropped. Arrays keep their shape.
	 *
	 * @param mixed $value Value.
	 * @return mixed
	 */
	private static function clean_value( $value ) {
		if ( is_array( $value ) ) {
			$out = array();
			foreach ( $value as $k => $v ) {
				$out[ is_int( $k ) ? $k : sanitize_key( (string) $k ) ] = self::clean_value( $v );
			}
			return $out;
		}
		if ( is_string( $value ) ) {
			return wp_kses_post( $value );
		}
		return is_int( $value ) || is_float( $value ) || is_bool( $value ) || null === $value ? $value : null;
	}

	/**
	 * Clean a new cell value: plain text, except long descriptions which may have simple HTML.
	 *
	 * @param string $column Column.
	 * @param mixed  $value  Value.
	 * @return mixed
	 */
	private static function clean_cell( string $column, $value ) {
		if ( ! is_string( $value ) ) {
			return $value;
		}
		if ( 'description' === $column ) {
			return wp_kses_post( $value );
		}
		return in_array( $column, array( 'note', 'private_note', 'customer_note', 'address' ), true ) ? sanitize_textarea_field( $value ) : sanitize_text_field( $value );
	}

	/**
	 * Child tables a fix may clean, with the ones add-ons made.
	 *
	 * @return array<string, array>
	 */
	private static function orphans(): array {
		/**
		 * Child tables whose leftover rows a fix file may remove.
		 *
		 * @param array $orphans Child table => list of [ column, parent table ].
		 */
		return (array) apply_filters( 'bookalia_fix_orphans', self::ORPHANS );
	}

	/**
	 * The values for an orphan search, or null when a table or column is missing. The SQL is
	 * fixed: "%i c WHERE" and then one check per link (see delete_orphans), joined with OR. The values are the
	 * child table, then the column, parent table and column again for each link.
	 *
	 * @param string $table Child table.
	 * @return array{links: array, args: array}|null
	 */
	private static function orphan_where( string $table ): ?array {
		if ( ! isset( self::orphans()[ $table ] ) || ! Schema::exists( $table ) ) {
			return null;
		}
		$args = array( Schema::table( $table ) );
		$cols = self::columns( $table );
		foreach ( self::orphans()[ $table ] as $link ) {
			list( $column, $parent ) = $link;
			if ( ! in_array( $column, $cols, true ) || ! Schema::exists( $parent ) ) {
				return null;
			}
			array_push( $args, $column, Schema::table( $parent ), $column );
		}
		return array(
			'links' => self::orphans()[ $table ],
			'args'  => $args,
		);
	}

	/**
	 * Pending Bookalia jobs for a hook, or one job by id.
	 *
	 * @param string $hook      Hook.
	 * @param int    $action_id Action id, or 0 for every pending job of the hook.
	 * @return array List of { id, hook, args, group, time }.
	 */
	private static function find_jobs( string $hook, int $action_id ): array {
		$ids   = $action_id ? array( $action_id ) : (array) as_get_scheduled_actions(
			array(
				'hook'     => $hook,
				'status'   => \ActionScheduler_Store::STATUS_PENDING,
				'per_page' => 500,
			),
			'ids'
		);
		$store = \ActionScheduler::store();
		$out   = array();
		foreach ( $ids as $id ) {
			$id     = (int) $id;
			$action = $store->fetch_action( $id );
			if ( ! $action || $action->get_hook() !== $hook || \ActionScheduler_Store::STATUS_PENDING !== $store->get_status( $id ) ) {
				continue;
			}
			$date  = $action->get_schedule() ? $action->get_schedule()->get_date() : null;
			$out[] = array(
				'id'    => $id,
				'hook'  => $hook,
				'args'  => (array) $action->get_args(),
				'group' => (string) $action->get_group(),
				'time'  => $date ? (int) $date->getTimestamp() : time(),
			);
		}
		return $out;
	}

	/**
	 * Migrations for the core or a module that is on.
	 *
	 * @param string $key "core" or a module id.
	 * @return \Bookalia\Core\Migrations\Migration[]
	 */
	private static function migrations_for( string $key ): array {
		if ( Migrator::CORE === $key ) {
			return Migrator::core_migrations();
		}
		$modules = Plugin::instance()->modules();
		$module  = $modules->is_enabled( $key ) ? $modules->instance( $key ) : null;
		return $module ? $module->migrations() : array();
	}

	/**
	 * Save a database version.
	 *
	 * @param string $key     "core" or a module id.
	 * @param int    $version Version.
	 * @return void
	 */
	private static function save_version( string $key, int $version ): void {
		if ( Migrator::CORE === $key ) {
			update_option( Migrator::CORE_OPTION, $version, true );
			return;
		}
		$versions         = get_option( Migrator::MODULE_OPTION, array() );
		$versions         = is_array( $versions ) ? $versions : array();
		$versions[ $key ] = $version;
		update_option( Migrator::MODULE_OPTION, $versions, true );
	}

	/**
	 * Remove Bookalia transients and cached values.
	 *
	 * @return void
	 */
	public static function clear_caches(): void {
		global $wpdb;
		$names = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s', $wpdb->options, $wpdb->esc_like( '_transient_bookalia_' ) . '%', $wpdb->esc_like( '_site_transient_bookalia_' ) . '%' ) );
		foreach ( $names as $name ) {
			if ( 0 === strpos( (string) $name, '_site_transient_' ) ) {
				delete_site_transient( substr( (string) $name, 16 ) );
			} else {
				delete_transient( substr( (string) $name, 11 ) );
			}
		}
		if ( function_exists( 'wp_cache_flush_group' ) && wp_cache_supports( 'flush_group' ) ) {
			wp_cache_flush_group( 'bookalia' );
		}
		do_action( 'bookalia_clear_caches' );
	}

	/**
	 * Column names of a Bookalia table.
	 *
	 * @param string $table Short name.
	 * @return string[]
	 */
	private static function columns( string $table ): array {
		global $wpdb;
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Schema::table( $table ) ) ) );
	}

	/**
	 * Forget cached options a failed fix may have touched.
	 *
	 * @param array $steps Steps.
	 * @return void
	 */
	private static function forget_option_cache( array $steps ): void {
		wp_cache_delete( 'alloptions', 'options' );
		foreach ( $steps as $step ) {
			if ( isset( $step['option'] ) ) {
				wp_cache_delete( $step['option'], 'options' );
			} elseif ( isset( $step['module'] ) ) {
				wp_cache_delete( 'bookalia_settings_' . $step['module'], 'options' );
			}
		}
	}

	/**
	 * A business word for a table, like Booking.
	 *
	 * @param string $table Table.
	 * @return string
	 */
	private static function table_label( string $table ): string {
		$words = array(
			'bookings'      => 'booking',
			'booking_items' => 'booking',
			'customers'     => 'customer',
			'services'      => 'service',
			'staff'         => 'staff',
		);
		if ( isset( $words[ $table ] ) && function_exists( 'bookalia_term' ) ) {
			return bookalia_term( $words[ $table ], 'singular', true );
		}
		/* translators: %s: table name. */
		return sprintf( __( 'Row in %s', 'bookalia' ), $table );
	}

	/**
	 * A short, readable value.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private static function show( $value ): string {
		if ( null === $value ) {
			return __( '(not set)', 'bookalia' );
		}
		if ( is_bool( $value ) ) {
			return $value ? __( 'on', 'bookalia' ) : __( 'off', 'bookalia' );
		}
		$text = is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
		if ( '' === $text ) {
			return __( '(empty)', 'bookalia' );
		}
		return '"' . ( mb_strlen( $text ) > 80 ? mb_substr( $text, 0, 77 ) . '...' : $text ) . '"';
	}

	/**
	 * Saved fixes, oldest first.
	 *
	 * @return array
	 */
	public static function history(): array {
		$list = get_option( self::HISTORY, array() );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/**
	 * Fixes for the screen and the support file, newest first, without backups.
	 *
	 * @return array
	 */
	public static function history_summary(): array {
		$list   = array_reverse( self::history() );
		$newest = null;
		foreach ( $list as $entry ) {
			if ( empty( $entry['undone'] ) ) {
				$newest = $entry['id'];
				break;
			}
		}
		$out = array();
		foreach ( $list as $entry ) {
			$item             = self::summary( $entry );
			$item['can_undo'] = $entry['id'] === $newest && empty( $entry['undone'] );
			$out[]            = $item;
		}
		return $out;
	}

	/**
	 * One entry without its backup.
	 *
	 * @param array $entry Entry.
	 * @return array
	 */
	private static function summary( array $entry ): array {
		return array(
			'id'      => (string) $entry['id'],
			'title'   => (string) ( $entry['title'] ?? '' ),
			'note'    => (string) ( $entry['note'] ?? '' ),
			'changes' => array_values( (array) ( $entry['changes'] ?? array() ) ),
			'applied' => (string) ( $entry['applied'] ?? '' ),
			'undone'  => (string) ( $entry['undone'] ?? '' ),
		);
	}
}
