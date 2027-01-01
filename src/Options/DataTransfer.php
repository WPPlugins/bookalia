<?php
/**
 * Export and import Bookalia data as one JSON file.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

use Bookalia\Bookings\Statuses;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Core\Settings;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk copy of Bookalia's own tables.

/**
 * Parts: settings, services (with categories and extras), customers (with groups),
 * bookings, notifications and form fields. Rows are matched by something people can
 * see (a name, an email, a booking code), never by id, so files move between sites.
 * Passwords, secret keys and tokens are never exported.
 */
final class DataTransfer {

	public const PARTS = array( 'settings', 'services', 'customers', 'bookings', 'notifications', 'form_fields' );

	public const MAX_BYTES = 20 * 1024 * 1024;

	public const FORMAT = 1;

	/**
	 * Table columns, cached.
	 *
	 * @var array<string, array<string, string>>
	 */
	private array $columns = array();

	/**
	 * Match value => id, per table and column.
	 *
	 * @var array<string, array<string, int>>
	 */
	private array $index = array();

	/**
	 * Build the export.
	 *
	 * @param string[] $parts Parts to include.
	 * @return array
	 */
	public function export( array $parts ): array {
		$extra = self::extra_parts();
		$parts = array_values( array_intersect( self::parts(), $parts ) );
		$out   = array(
			'bookalia' => self::FORMAT,
			'version'  => defined( 'BOOKALIA_VERSION' ) ? BOOKALIA_VERSION : '',
			'made'     => gmdate( 'c' ),
			'parts'    => array(),
		);
		foreach ( $parts as $part ) {
			$out['parts'][ $part ] = isset( $extra[ $part ] ) ? (array) call_user_func( $extra[ $part ]['export'] ) : $this->{ 'export_' . $part }();
		}
		DebugLog::write( 'import_export', 'Export made', array( 'parts' => $parts ) );
		return $out;
	}

	/**
	 * Check a file and count what is in it and what already matches.
	 *
	 * @param mixed $data Decoded file.
	 * @return array|\WP_Error Part => { total, matches }.
	 */
	public function preview( $data ) {
		$parts = self::parts_of( $data );
		if ( is_wp_error( $parts ) ) {
			return $parts;
		}
		$out   = array();
		$extra = self::extra_parts();
		foreach ( $parts as $part => $rows ) {
			$out[ $part ] = isset( $extra[ $part ] ) ? (array) call_user_func( $extra[ $part ]['preview'], (array) $rows ) : $this->{ 'preview_' . $part }( (array) $rows );
		}
		return $out;
	}

	/**
	 * Import a file.
	 *
	 * @param mixed  $data Decoded file.
	 * @param string $mode skip or update, for rows that match.
	 * @return array|\WP_Error Part => { added, updated, skipped }.
	 */
	public function import( $data, string $mode ) {
		$parts = self::parts_of( $data );
		if ( is_wp_error( $parts ) ) {
			return $parts;
		}
		$update = 'update' === $mode;
		$out    = array();
		// Services and customers first, so bookings and form fields can find them.
		foreach ( array( 'settings', 'services', 'customers', 'form_fields', 'notifications', 'bookings' ) as $part ) {
			if ( isset( $parts[ $part ] ) ) {
				$out[ $part ] = $this->{ 'import_' . $part }( (array) $parts[ $part ], $update );
			}
		}
		// Parts from add-ons come in last, so they can find services and customers.
		foreach ( self::extra_parts() as $part => $calls ) {
			if ( isset( $parts[ $part ] ) ) {
				$out[ $part ] = (array) call_user_func( $calls['import'], (array) $parts[ $part ], $update );
			}
		}
		DebugLog::write( 'import_export', 'Import done', array( 'result' => $out ) );
		return $out;
	}

	/**
	 * The parts in a file, or an error when it is not a Bookalia file.
	 *
	 * @param mixed $data Decoded file.
	 * @return array|\WP_Error
	 */
	public static function parts_of( $data ) {
		if ( ! is_array( $data ) || (int) ( $data['bookalia'] ?? 0 ) !== self::FORMAT || ! isset( $data['parts'] ) || ! is_array( $data['parts'] ) ) {
			return new \WP_Error( 'bookalia_bad_file', __( 'This is not a Bookalia export file.', 'bookalia' ), array( 'status' => 422 ) );
		}
		/**
		 * The parts read from a file, before preview and import. Add-ons can reshape parts
		 * from a file made by an older version.
		 *
		 * @param array $parts Part key => rows.
		 * @param array $data  The whole decoded file.
		 */
		$parts = (array) apply_filters( 'bookalia_transfer_file_parts', $data['parts'], $data );
		return array_intersect_key( $parts, array_flip( self::parts() ) );
	}

	/**
	 * Every part: the built-in ones plus parts add-ons add.
	 *
	 * @return string[]
	 */
	public static function parts(): array {
		return array_merge( self::PARTS, array_keys( self::extra_parts() ) );
	}

	/**
	 * Parts add-ons add, each with export, preview and import callbacks.
	 *
	 * @return array<string, array{export: callable, preview: callable, import: callable}>
	 */
	public static function extra_parts(): array {
		/**
		 * More parts for Settings, Import and export, added by add-ons.
		 * export() returns rows, preview( $rows ) returns { total, matches }, import( $rows, $update )
		 * returns { added, updated, skipped }.
		 *
		 * @param array $parts Part key => array( 'export' => callable, 'preview' => callable, 'import' => callable ).
		 */
		$list = (array) apply_filters( 'bookalia_transfer_parts', array() );
		$out  = array();
		foreach ( $list as $key => $calls ) {
			$key = sanitize_key( (string) $key );
			if ( '' !== $key && ! in_array( $key, self::PARTS, true ) && is_array( $calls ) && isset( $calls['export'], $calls['preview'], $calls['import'] ) && is_callable( $calls['export'] ) && is_callable( $calls['preview'] ) && is_callable( $calls['import'] ) ) {
				$out[ $key ] = $calls;
			}
		}
		return $out;
	}

	// Settings.

	/**
	 * Every saved settings module, without secrets, plus your own statuses.
	 *
	 * @return array
	 */
	private function export_settings(): array {
		global $wpdb;
		$modules = array();
		$names   = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'bookalia_settings_' ) . '%' ) );
		foreach ( $names as $name ) {
			$value = get_option( $name );
			if ( is_array( $value ) ) {
				$modules[ substr( (string) $name, strlen( 'bookalia_settings_' ) ) ] = self::without_secrets( $value );
			}
		}
		ksort( $modules );
		return array(
			'modules'  => $modules,
			'statuses' => Statuses::custom(),
		);
	}

	/**
	 * Drop text values whose key looks like a password, key or token.
	 *
	 * @param array $values Settings.
	 * @return array
	 */
	public static function without_secrets( array $values ): array {
		foreach ( $values as $key => $value ) {
			if ( is_string( $value ) && preg_match( '/pass|secret|token|key/i', (string) $key ) ) {
				unset( $values[ $key ] );
			}
		}
		return $values;
	}

	/**
	 * Count settings modules.
	 *
	 * @param array $rows Part.
	 * @return array
	 */
	private function preview_settings( array $rows ): array {
		$modules = (array) ( $rows['modules'] ?? array() );
		$matches = 0;
		foreach ( array_keys( $modules ) as $module ) {
			if ( false !== get_option( Settings::option_name( sanitize_key( (string) $module ) ) ) ) {
				++$matches;
			}
		}
		return array(
			'total'   => count( $modules ),
			'matches' => $matches,
		);
	}

	/**
	 * Save settings modules the site knows. Each value is cleaned by its schema.
	 *
	 * @param array $rows   Part.
	 * @param bool  $update Overwrite modules that are saved already.
	 * @return array
	 */
	private function import_settings( array $rows, bool $update ): array {
		self::register_lazy_modules();
		$settings = Plugin::instance()->settings();
		$count    = self::counts();
		foreach ( (array) ( $rows['modules'] ?? array() ) as $module => $values ) {
			$module = sanitize_key( (string) $module );
			if ( ! $settings->schema( $module ) || ! is_array( $values ) ) {
				++$count['skipped'];
				continue;
			}
			$exists = false !== get_option( Settings::option_name( $module ) );
			if ( $exists && ! $update ) {
				++$count['skipped'];
				continue;
			}
			$values = self::without_secrets( $values );
			if ( \Bookalia\Notifications\EmailSettings::MODULE === $module ) {
				// The mail server only changes for people who may change how the site sends email,
				// and the saved password never goes along to another server.
				if ( ! \Bookalia\Notifications\EmailSettings::may_change_sending() ) {
					$values = array_diff_key( $values, array_flip( \Bookalia\Notifications\EmailSettings::TRANSPORT ) );
				}
				if ( \Bookalia\Notifications\EmailSettings::save( $values ) ) {
					++$count['skipped'];
					continue;
				}
			} else {
				$settings->update( $module, $values );
			}
			++$count[ $exists ? 'updated' : 'added' ];
		}
		if ( isset( $rows['statuses'] ) && is_array( $rows['statuses'] ) && ( $update || ! Statuses::custom() ) ) {
			list( $clean, $errors ) = Statuses::clean_custom( $rows['statuses'] );
			if ( ! $errors ) {
				Statuses::save_custom( $clean );
			}
		}
		return $count;
	}

	/**
	 * Modules that register on first use.
	 *
	 * @return void
	 */
	private static function register_lazy_modules(): void {
		foreach ( Registry::sections() as $class ) {
			$class::all();
		}
		\Bookalia\Customers\LoginSettings::all();
		\Bookalia\Notifications\EmailSettings::all();
	}

	// Services.

	/**
	 * Categories, services and extras.
	 *
	 * @return array
	 */
	private function export_services(): array {
		$categories = $this->rows( 'categories' );
		$names      = array_column( $categories, 'name', 'id' );
		$services   = array();
		$times      = $this->export_times();
		foreach ( $this->rows( 'services' ) as $row ) {
			$row['category_name'] = $names[ (int) $row['category_id'] ] ?? '';
			$row['hours']         = $times[ (int) $row['id'] ]['hours'] ?? array();
			$row['days_off']      = $times[ (int) $row['id'] ]['days_off'] ?? array();
			$services[]           = self::strip( $row, array( 'category_id', 'photo_id' ) );
		}
		$service_names = array_column( $this->rows( 'services' ), 'name', 'id' );
		$links         = array();
		foreach ( $this->rows( 'service_extra_services', false ) as $link ) {
			$links[ (int) $link['extra_id'] ][] = $service_names[ (int) $link['service_id'] ] ?? '';
		}
		$extras = array();
		foreach ( $this->rows( 'service_extras' ) as $row ) {
			$row['service_names'] = array_values( array_filter( $links[ (int) $row['id'] ] ?? array() ) );
			$extras[]             = self::strip( $row, array() );
		}
		return array(
			'categories' => array_map(
				static function ( $row ) use ( $names ) {
					$row['parent_name'] = $names[ (int) ( $row['parent_id'] ?? 0 ) ] ?? '';
					return self::strip( $row, array( 'parent_id' ) );
				},
				$categories
			),
			'services'   => $services,
			'extras'     => $extras,
			'owner'      => $this->export_owner(),
		);
	}

	/**
	 * The owner's working details. They travel with the services.
	 *
	 * @return array
	 */
	private function export_owner(): array {
		global $wpdb;
		if ( ! current_user_can( \Bookalia\Core\Capabilities::cap( 'staff', 'view' ) ) ) {
			return array();
		}
		$row = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'staff' ), ( new \Bookalia\Staff\StaffRepository() )->owner_id() ), ARRAY_A );
		return self::strip( $row, array( 'wp_user_id', 'photo_id', 'google_sync', 'google_calendar', 'apple_sync' ) );
	}

	/**
	 * Count services.
	 *
	 * @param array $rows Part.
	 * @return array
	 */
	private function preview_services( array $rows ): array {
		return $this->count_by( 'services', 'name', (array) ( $rows['services'] ?? array() ) )
			+ array(
				'categories' => count( (array) ( $rows['categories'] ?? array() ) ),
				'extras'     => count( (array) ( $rows['extras'] ?? array() ) ),
			);
	}

	/**
	 * Import categories, services and extras, matched by name.
	 *
	 * @param array $rows   Part.
	 * @param bool  $update Overwrite matches.
	 * @return array
	 */
	private function import_services( array $rows, bool $update ): array {
		$count = self::counts();
		foreach ( (array) ( $rows['categories'] ?? array() ) as $row ) {
			$this->upsert( 'categories', 'name', (array) $row, $update );
		}
		$cats = $this->ids_by( 'categories', 'name' );
		foreach ( (array) ( $rows['categories'] ?? array() ) as $row ) {
			$row    = (array) $row;
			$parent = $cats[ (string) ( $row['parent_name'] ?? '' ) ] ?? 0;
			$self   = $cats[ (string) ( $row['name'] ?? '' ) ] ?? 0;
			if ( $parent && $self && $parent !== $self ) {
				$this->write( 'categories', array( 'parent_id' => $parent ), $self );
			}
		}
		foreach ( (array) ( $rows['services'] ?? array() ) as $row ) {
			$row                = (array) $row;
			$row['category_id'] = $cats[ (string) ( $row['category_name'] ?? '' ) ] ?? null;
			$result             = $this->upsert( 'services', 'name', $row, $update );
			$this->tally( $count, $result );
			$this->service_times( $result, $row );
		}
		if ( $update ) {
			$this->import_owner( (array) ( $rows['owner'] ?? array() ) );
		}
		$services = $this->ids_by( 'services', 'name' );
		foreach ( (array) ( $rows['extras'] ?? array() ) as $row ) {
			$row    = (array) $row;
			$result = $this->upsert( 'service_extras', 'name', $row, $update );
			if ( $result['id'] && 'skipped' !== $result['did'] ) {
				foreach ( (array) ( $row['service_names'] ?? array() ) as $name ) {
					if ( isset( $services[ (string) $name ] ) ) {
						$this->link(
							'service_extra_services',
							array(
								'extra_id'   => $result['id'],
								'service_id' => $services[ (string) $name ],
							)
						);
					}
				}
			}
		}
		return $count;
	}

	/**
	 * The owner takes the working details from the file.
	 *
	 * @param array $row The owner's details in the file.
	 * @return void
	 */
	private function import_owner( array $row ): void {
		$owner = ( new \Bookalia\Staff\StaffRepository() )->owner_id();
		if ( ! $row || ! $owner ) {
			return;
		}
		$this->write( 'staff', self::strip( $row, array( 'wp_user_id', 'photo_id', 'google_sync', 'google_calendar', 'apple_sync' ) ), $owner );
		unset( $this->index['staff.name'] );
	}

	// Customers.

	/**
	 * Customer groups and customers.
	 *
	 * @return array
	 */
	private function export_customers(): array {
		$groups    = $this->rows( 'customer_groups' );
		$names     = array_column( $groups, 'name', 'id' );
		$customers = array();
		foreach ( $this->rows( 'customers' ) as $row ) {
			$row['group_name'] = $names[ (int) $row['group_id'] ] ?? '';
			$customers[]       = self::strip( $row, array( 'group_id', 'photo_id', 'wp_user_id' ) );
		}
		return array(
			'groups'    => array_map(
				static function ( $row ) {
					return self::strip( $row, array() );
				},
				$groups
			),
			'customers' => $customers,
		);
	}

	/**
	 * Count customers.
	 *
	 * @param array $rows Part.
	 * @return array
	 */
	private function preview_customers( array $rows ): array {
		$list             = array_filter(
			(array) ( $rows['customers'] ?? array() ),
			static function ( $row ) {
				return is_array( $row ) && '' !== (string) ( $row['email'] ?? '' );
			}
		);
		$counted          = $this->count_by( 'customers', 'email', $list );
		$counted['total'] = count( (array) ( $rows['customers'] ?? array() ) );
		return $counted;
	}

	/**
	 * Import groups and customers. Customers match by email; ones without email are added.
	 *
	 * @param array $rows   Part.
	 * @param bool  $update Overwrite matches.
	 * @return array
	 */
	private function import_customers( array $rows, bool $update ): array {
		$count = self::counts();
		foreach ( (array) ( $rows['groups'] ?? array() ) as $row ) {
			$this->upsert( 'customer_groups', 'name', (array) $row, $update );
		}
		$groups = $this->ids_by( 'customer_groups', 'name' );
		// People without an email match on their name, phone and the moment they were added.
		$who  = array( self::class, 'person' );
		$here = array();
		foreach ( $this->rows( 'customers' ) as $old ) {
			if ( '' === (string) $old['email'] ) {
				$here[ $who( $old ) ] = (int) $old['id'];
			}
		}
		foreach ( (array) ( $rows['customers'] ?? array() ) as $row ) {
			$row             = self::strip( (array) $row, array( 'wp_user_id' ) );
			$row['group_id'] = $groups[ (string) ( $row['group_name'] ?? '' ) ] ?? null;
			$row['email']    = sanitize_email( (string) ( $row['email'] ?? '' ) );
			if ( isset( $row['phone'] ) ) {
				$row['phone_key'] = \Bookalia\Customers\CustomerValidator::phone_key( (string) $row['phone'] );
			}
			$same = '' === $row['email'] && ! empty( $row['created_at'] ) ? ( $here[ $who( $row ) ] ?? 0 ) : 0;
			if ( $same ) {
				if ( $update ) {
					$this->write( 'customers', $row, $same );
				}
				$this->tally(
					$count,
					array(
						'id'  => $same,
						'did' => $update ? 'updated' : 'skipped',
					)
				);
				continue;
			}
			$this->tally( $count, $this->upsert( 'customers', '' !== $row['email'] ? 'email' : '', $row, $update ) );
		}
		return $count;
	}

	// Form fields.

	/**
	 * Form fields.
	 *
	 * @return array
	 */
	private function export_form_fields(): array {
		return array_map( static fn( $row ) => self::strip( $row, array() ), $this->rows( 'form_fields' ) );
	}

	/**
	 * Count form fields.
	 *
	 * @param array $rows Part.
	 * @return array
	 */
	private function preview_form_fields( array $rows ): array {
		return $this->count_by( 'form_fields', 'slug', $rows );
	}

	/**
	 * Import form fields, matched by slug.
	 *
	 * @param array $rows   Part.
	 * @param bool  $update Overwrite matches.
	 * @return array
	 */
	private function import_form_fields( array $rows, bool $update ): array {
		$count = self::counts();
		foreach ( $rows as $row ) {
			$row = (array) $row;
			$this->tally( $count, $this->upsert( 'form_fields', 'slug', $row, $update ) );
		}
		return $count;
	}

	// Notifications.

	/**
	 * Notification messages.
	 *
	 * @return array
	 */
	private function export_notifications(): array {
		return array_map(
			static function ( $row ) {
				return self::strip( $row, array() );
			},
			$this->rows( 'notifications' )
		);
	}

	/**
	 * Count notifications.
	 *
	 * @param array $rows Part.
	 * @return array
	 */
	private function preview_notifications( array $rows ): array {
		$have    = array_flip( array_map( array( self::class, 'note_key' ), $this->rows( 'notifications' ) ) );
		$matches = 0;
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $have[ self::note_key( $row ) ] ) ) {
				++$matches;
			}
		}
		return array(
			'total'   => count( $rows ),
			'matches' => $matches,
		);
	}

	/**
	 * Import notifications, matched by event, recipient and channel.
	 *
	 * @param array $rows   Part.
	 * @param bool  $update Overwrite matches.
	 * @return array
	 */
	private function import_notifications( array $rows, bool $update ): array {
		$count = self::counts();
		$have  = array();
		foreach ( $this->rows( 'notifications' ) as $row ) {
			$have[ self::note_key( $row ) ] = (int) $row['id'];
		}
		foreach ( $rows as $row ) {
			$row = (array) $row;
			$key = self::note_key( $row );
			if ( isset( $have[ $key ] ) ) {
				if ( ! $update ) {
					++$count['skipped'];
					continue;
				}
				$this->write( 'notifications', $row, $have[ $key ] );
				++$count['updated'];
			} else {
				$have[ $key ] = $this->write( 'notifications', $row );
				++$count['added'];
			}
		}
		return $count;
	}

	/**
	 * Match key for a notification.
	 *
	 * @param array $row Row.
	 * @return string
	 */
	private static function note_key( array $row ): string {
		return (string) ( $row['event'] ?? '' ) . '|' . (string) ( $row['recipient'] ?? '' ) . '|' . (string) ( $row['channel'] ?? '' );
	}

	// Bookings.

	/**
	 * Bookings with their services, extras and customer email.
	 *
	 * @return array
	 */
	private function export_bookings(): array {
		$emails   = array_column( $this->rows( 'customers' ), 'email', 'id' );
		$phones   = array_column( $this->rows( 'customers' ), 'phone_key', 'id' );
		$people   = array_map( array( self::class, 'person' ), array_column( $this->rows( 'customers' ), null, 'id' ) );
		$services = array_column( $this->rows( 'services' ), 'name', 'id' );
		$extras   = array_column( $this->rows( 'service_extras' ), 'name', 'id' );
		$items    = array();
		foreach ( $this->rows( 'booking_items' ) as $item ) {
			$items[ (int) $item['booking_id'] ][ (int) $item['id'] ] = $item;
		}
		$item_extras = array();
		foreach ( $this->rows( 'booking_extras' ) as $x ) {
			$x['extra_name']                              = $extras[ (int) $x['extra_id'] ] ?? '';
			$item_extras[ (int) $x['booking_item_id'] ][] = self::strip( $x, array( 'booking_item_id', 'extra_id' ) );
		}
		$out = array();
		foreach ( $this->rows( 'bookings' ) as $row ) {
			$row['customer_email'] = $emails[ (int) $row['customer_id'] ] ?? '';
			$row['customer_phone'] = $phones[ (int) $row['customer_id'] ] ?? '';
			// Who it is, for people without an email who share a mobile.
			$row['customer_person'] = '' === $row['customer_email'] ? ( $people[ (int) $row['customer_id'] ] ?? '' ) : '';
			$row['items']           = array();
			foreach ( $items[ (int) $row['id'] ] ?? array() as $item_id => $item ) {
				$item['service_name'] = $services[ (int) $item['service_id'] ] ?? '';
				$item['extras']       = $item_extras[ $item_id ] ?? array();
				$row['items'][]       = self::strip( $item, array( 'booking_id', 'service_id', 'staff_id' ) );
			}
			$out[] = self::strip( $row, array( 'customer_id', 'location_id', 'manage_token_hash' ) );
		}
		return $out;
	}

	/**
	 * Count bookings.
	 *
	 * @param array $rows Part.
	 * @return array
	 */
	private function preview_bookings( array $rows ): array {
		return $this->count_by( 'bookings', 'code', $rows );
	}

	/**
	 * Import bookings, matched by booking code. A booking whose service or customer is
	 * not on this site is skipped. Times go to the site's own staff member and location.
	 *
	 * @param array $rows   Part.
	 * @param bool  $update Overwrite matches.
	 * @return array
	 */
	private function import_bookings( array $rows, bool $update ): array {
		global $wpdb;
		$count     = self::counts();
		$services  = $this->ids_by( 'services', 'name' );
		$extras    = $this->ids_by( 'service_extras', 'name' );
		$customers = $this->ids_by( 'customers', 'email' );
		$phones    = $this->phone_only_customers();
		$codes     = $this->ids_by( 'bookings', 'code' );
		$people    = array();
		foreach ( $this->rows( 'customers' ) as $c ) {
			if ( '' === (string) $c['email'] ) {
				$people[ self::person( $c ) ] = (int) $c['id'];
			}
		}

		$owners   = array_column( $this->rows( 'bookings' ), 'customer_id', 'id' );
		$staff    = ( new \Bookalia\Staff\StaffRepository() )->owner_id();
		$location = \Bookalia\Locations\BusinessPlace::id();

		foreach ( $rows as $row ) {
			$row      = (array) $row;
			$code     = sanitize_text_field( (string) ( $row['code'] ?? '' ) );
			$email    = (string) ( $row['customer_email'] ?? '' );
			$customer = '' !== $email ? ( $customers[ $email ] ?? 0 ) : ( $people[ (string) ( $row['customer_person'] ?? '' ) ] ?? $phones[ (string) ( $row['customer_phone'] ?? '' ) ] ?? 0 );
			$items    = array();
			foreach ( (array) ( $row['items'] ?? array() ) as $item ) {
				$item = (array) $item;
				if ( ! isset( $services[ (string) ( $item['service_name'] ?? '' ) ] ) ) {
					$items = array();
					break;
				}
				$items[] = $item;
			}
			$existing = $codes[ $code ] ?? 0;
			// A booking that is already here stays with its customer.
			$customer = ! empty( $owners[ $existing ] ) ? (int) $owners[ $existing ] : $customer;
			if ( '' === $code || ! $customer || ! $items || ( isset( $codes[ $code ] ) && ! $update ) ) {
				++$count['skipped'];
				continue;
			}
			unset( $row['manage_token_hash'] ); // The link of a booking is made on this site.
			$row['customer_id'] = $customer;
			$row['location_id'] = $location ? $location : null;
			if ( $existing ) {
				$this->write( 'bookings', $row, $existing );
				$this->delete_items( $existing );
				$id = $existing;
				++$count['updated'];
			} else {
				$id = $this->write( 'bookings', $row );
				if ( ! $id ) {
					++$count['skipped'];
					continue;
				}
				++$count['added'];
			}
			foreach ( $items as $item ) {
				$item['booking_id'] = $id;
				$item['service_id'] = $services[ (string) $item['service_name'] ];
				$item['staff_id']   = $staff ? $staff : null;
				$item_id            = $this->write( 'booking_items', $item );
				foreach ( (array) ( $item['extras'] ?? array() ) as $x ) {
					$x = (array) $x;
					if ( $item_id && isset( $extras[ (string) ( $x['extra_name'] ?? '' ) ] ) ) {
						$x['booking_item_id'] = $item_id;
						$x['extra_id']        = $extras[ (string) $x['extra_name'] ];
						$this->write( 'booking_extras', $x );
					}
				}
			}
		}
		return $count;
	}

	/**
	 * Remove a booking's items and their extras before writing them again.
	 *
	 * @param int $booking_id Booking id.
	 * @return void
	 */
	private function delete_items( int $booking_id ): void {
		global $wpdb;
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE booking_id = %d', Schema::table( 'booking_items' ), $booking_id ) ) );
		foreach ( $ids as $item_id ) {
			$wpdb->delete( Schema::table( 'booking_extras' ), array( 'booking_item_id' => $item_id ), array( '%d' ) );
		}
		$wpdb->delete( Schema::table( 'booking_items' ), array( 'booking_id' => $booking_id ), array( '%d' ) );
	}

	// Helpers.

	/**
	 * Every row of a table.
	 *
	 * @param string $table Short table name.
	 * @param bool   $by_id Order by id.
	 * @return array<int, array>
	 */
	private function rows( string $table, bool $by_id = true ): array {
		global $wpdb;
		$sql = $by_id ? 'SELECT * FROM %i ORDER BY id' : 'SELECT * FROM %i';
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, Schema::table( $table ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- One of two fixed queries.
	}

	/**
	 * Match value => id for a table.
	 *
	 * @param string $table  Short table name.
	 * @param string $column Match column.
	 * @return array<string, int>
	 */
	private function ids_by( string $table, string $column ): array {
		if ( isset( $this->index[ $table . '.' . $column ] ) ) {
			return $this->index[ $table . '.' . $column ];
		}
		$out = array();
		foreach ( $this->rows( $table ) as $row ) {
			$key = (string) $row[ $column ];
			if ( '' !== $key && ! isset( $out[ $key ] ) ) {
				$out[ $key ] = (int) $row['id'];
			}
		}
		$this->index[ $table . '.' . $column ] = $out;
		return $out;
	}

	/**
	 * One line that says who somebody without an email is: name, phone and when they were added.
	 *
	 * @param array $row Customer row.
	 * @return string
	 */
	private static function person( array $row ): string {
		return implode( '|', array_map( static fn( $k ) => (string) ( $row[ $k ] ?? '' ), array( 'first_name', 'last_name', 'phone', 'created_at' ) ) );
	}

	/**
	 * Customers who only left a mobile, by that mobile. A mobile more people share, or one of
	 * somebody with an email, says nothing about who booked.
	 *
	 * @return array<string, int>
	 */
	private function phone_only_customers(): array {
		$out  = array();
		$seen = array();
		foreach ( $this->rows( 'customers' ) as $row ) {
			$key = (string) $row['phone_key'];
			if ( '' === $key || '' !== (string) $row['email'] ) {
				continue;
			}
			$seen[ $key ] = ( $seen[ $key ] ?? 0 ) + 1;
			$out[ $key ]  = (int) $row['id'];
		}
		return array_filter( $out, static fn( $key ): bool => 1 === $seen[ $key ], ARRAY_FILTER_USE_KEY );
	}

	/**
	 * Total rows and how many match a row on this site.
	 *
	 * @param string $table  Short table name.
	 * @param string $column Match column.
	 * @param array  $rows   Rows in the file.
	 * @return array{total: int, matches: int}
	 */
	private function count_by( string $table, string $column, array $rows ): array {
		$have    = $this->ids_by( $table, $column );
		$matches = 0;
		foreach ( $rows as $row ) {
			if ( is_array( $row ) && isset( $have[ (string) ( $row[ $column ] ?? '' ) ] ) ) {
				++$matches;
			}
		}
		return array(
			'total'   => count( $rows ),
			'matches' => $matches,
		);
	}

	/**
	 * Add a row, or update or skip the one that matches.
	 *
	 * @param string $table  Short table name.
	 * @param string $column Match column, or "" to always add.
	 * @param array  $row    Row from the file.
	 * @param bool   $update Overwrite a match.
	 * @return array{id: int, did: string}
	 */
	private function upsert( string $table, string $column, array $row, bool $update ): array {
		$found = 0;
		if ( '' !== $column && '' !== (string) ( $row[ $column ] ?? '' ) ) {
			$found = $this->ids_by( $table, $column )[ (string) $row[ $column ] ] ?? 0;
		}
		if ( $found && ! $update ) {
			return array(
				'id'  => $found,
				'did' => 'skipped',
			);
		}
		if ( $found ) {
			$this->write( $table, $row, $found );
			return array(
				'id'  => $found,
				'did' => 'updated',
			);
		}
		$id = $this->write( $table, $row );
		if ( $id && '' !== $column && '' !== (string) ( $row[ $column ] ?? '' ) ) {
			$this->ids_by( $table, $column );
			$this->index[ $table . '.' . $column ][ (string) $row[ $column ] ] = $id;
		}
		return array(
			'id'  => $id,
			'did' => 'added',
		);
	}

	/**
	 * The own weekly hours and days off of every service, in the same shape as the services route.
	 *
	 * @return array<int, array{hours?: array, days_off?: array}>
	 */
	private function export_times(): array {
		$out = array();
		foreach ( Schema::exists( 'service_hours' ) ? $this->rows( 'service_hours', false ) : array() as $r ) {
			$out[ (int) $r['service_id'] ]['hours'][] = array(
				'weekday' => (int) $r['weekday'],
				'start'   => substr( (string) $r['start_local'], 0, 5 ),
				'end'     => 0 === strpos( (string) $r['end_local'], '23:59:59' ) ? '24:00' : substr( (string) $r['end_local'], 0, 5 ),
			);
		}
		foreach ( Schema::exists( 'service_days_off' ) ? $this->rows( 'service_days_off', false ) : array() as $r ) {
			$out[ (int) $r['service_id'] ]['days_off'][] = array(
				'from' => (string) $r['date_from'],
				'to'   => (string) $r['date_to'],
				'note' => (string) $r['note'],
			);
		}
		return $out;
	}

	/**
	 * What a service from the file needs next to its own row: its weekly hours, its days off
	 * and, for a new one, a place on the owner's calendar.
	 *
	 * @param array $result Upsert result.
	 * @param array $row    Service from the file.
	 * @return void
	 */
	private function service_times( array $result, array $row ): void {
		if ( ! $result['id'] || 'skipped' === $result['did'] ) {
			return;
		}
		if ( 'added' === $result['did'] ) {
			$owner = ( new \Bookalia\Staff\StaffRepository() )->owner_id();
			if ( $owner ) {
				$this->link(
					'service_staff',
					array(
						'service_id' => $result['id'],
						'staff_id'   => $owner,
					)
				);
			}
		}
		$services = new \Bookalia\Services\ServiceRepository();
		$data     = array();
		if ( isset( $row['hours'] ) ) {
			$data['hours'] = array_filter( \Bookalia\Services\ServiceValidator::hours( $row['hours'] ), static fn( $h ) => $h['weekday'] >= 0 && $h['weekday'] <= 6 && $h['start'] && $h['end'] );
		} elseif ( empty( $services->find( $result['id'] )['hours'] ) ) {
			// An older file does not say when the service is open, so the business hours count.
			$data['own_hours'] = false;
		}
		if ( isset( $row['days_off'] ) ) {
			$data['days_off'] = array_filter( \Bookalia\Services\ServiceValidator::days_off( $row['days_off'] ), static fn( $d ) => $d['from'] && $d['to'] );
		}
		if ( $data ) {
			$services->save( $data, $result['id'] );
		}
	}

	/**
	 * Count an upsert result.
	 *
	 * @param array $count  Counts.
	 * @param array $result Upsert result.
	 * @return void
	 */
	private function tally( array &$count, array $result ): void {
		++$count[ $result['id'] ? $result['did'] : 'skipped' ];
	}

	/**
	 * Insert or update a row with only the table's own columns, each value cleaned.
	 *
	 * @param string $table Short table name.
	 * @param array  $row   Row.
	 * @param int    $id    Row to update, or 0 to insert.
	 * @return int Row id, 0 on failure.
	 */
	private function write( string $table, array $row, int $id = 0 ): int {
		global $wpdb;
		$columns = $this->columns( $table );
		$data    = array();
		foreach ( $columns as $name => $type ) {
			if ( 'id' === $name || ! array_key_exists( $name, $row ) ) {
				continue;
			}
			$data[ $name ] = self::clean( $table, $name, $type, $row[ $name ] );
		}
		$now = current_time( 'mysql', true );
		if ( isset( $columns['updated_at'] ) ) {
			$data['updated_at'] = $now;
		}
		if ( $id ) {
			unset( $data['created_at'] );
			$wpdb->update( Schema::table( $table ), $data, array( 'id' => $id ) );
			return $id;
		}
		if ( isset( $columns['created_at'] ) && empty( $data['created_at'] ) ) {
			$data['created_at'] = $now;
		}
		return false === $wpdb->insert( Schema::table( $table ), $data ) ? 0 : (int) $wpdb->insert_id;
	}

	/**
	 * Add a link row unless it is there.
	 *
	 * @param string $table Short table name.
	 * @param array  $row   Link columns.
	 * @return void
	 */
	private function link( string $table, array $row ): void {
		global $wpdb;
		$args = array( Schema::table( $table ) );
		foreach ( $row as $col => $value ) {
			$args[] = $col;
			$args[] = (int) $value;
		}
		if ( ! (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE ' . implode( ' AND ', array_fill( 0, count( $row ), '%i = %d' ) ), $args ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One "%i = %d" per column, placeholders only.
			$wpdb->insert( Schema::table( $table ), $row );
		}
	}

	/**
	 * Column name => type for a table.
	 *
	 * @param string $table Short table name.
	 * @return array<string, string>
	 */
	private function columns( string $table ): array {
		global $wpdb;
		if ( ! isset( $this->columns[ $table ] ) ) {
			$this->columns[ $table ] = array();
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', Schema::table( $table ) ), ARRAY_A ) as $col ) {
				$this->columns[ $table ][ (string) $col['Field'] ] = strtolower( (string) $col['Type'] );
			}
		}
		return $this->columns[ $table ];
	}

	/**
	 * Clean one value for its column: numbers stay numbers, short text loses tags, long
	 * text keeps safe HTML (email bodies keep the email HTML), JSON stays JSON.
	 *
	 * @param string $table Short table name.
	 * @param string $name  Column.
	 * @param string $type  Column type.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	private static function clean( string $table, string $name, string $type, $value ) {
		if ( null === $value ) {
			return null;
		}
		if ( preg_match( '/^(tinyint|smallint|int|bigint)/', $type ) ) {
			return (int) $value;
		}
		if ( is_array( $value ) ) {
			$value = wp_json_encode( $value );
		}
		$value = is_scalar( $value ) ? (string) $value : '';
		if ( preg_match( '/text$/', $type ) ) {
			$json = json_decode( $value, true );
			if ( is_array( $json ) ) {
				return wp_json_encode( self::clean_json( $json ) );
			}
			if ( 'notifications' === $table && in_array( $name, array( 'body', 'subject' ), true ) ) {
				return wp_kses( $value, \Bookalia\Notifications\Templates::allowed_html() );
			}
			return wp_kses_post( $value );
		}
		return sanitize_text_field( $value );
	}

	/**
	 * Clean every text value in decoded JSON.
	 *
	 * @param array $data Data.
	 * @return array
	 */
	private static function clean_json( array $data ): array {
		foreach ( $data as $key => $value ) {
			if ( is_array( $value ) ) {
				$data[ $key ] = self::clean_json( $value );
			} elseif ( is_string( $value ) ) {
				$data[ $key ] = sanitize_textarea_field( $value );
			}
		}
		return $data;
	}

	/**
	 * A row without its id and some link columns.
	 *
	 * @param array    $row  Row.
	 * @param string[] $drop Columns to drop.
	 * @return array
	 */
	private static function strip( array $row, array $drop ): array {
		foreach ( array_merge( array( 'id' ), $drop ) as $col ) {
			unset( $row[ $col ] );
		}
		return $row;
	}

	/**
	 * Empty counts.
	 *
	 * @return array{added: int, updated: int, skipped: int}
	 */
	private static function counts(): array {
		return array(
			'added'   => 0,
			'updated' => 0,
			'skipped' => 0,
		);
	}
}
