<?php
/**
 * Live pop-up alerts in the admin.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\Totals;
use Bookalia\Core\Visible;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Options\AlertPrefs;
use Bookalia\Options\Formats;
use Bookalia\Rest\BookingsController;
use Bookalia\Services\Money;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Saves what happened (a new, moved or cancelled booking) so the admin app can pop it up.
 * Add-ons can add their own kinds with the bookalia_alert_types filter and save them with
 * do_action( 'bookalia_alert', $type, $args ).
 *
 * A user who only sees their own bookings only gets alerts for those. People who see
 * every booking get every alert. Nobody gets an alert for something they did themselves.
 */
final class Alerts {

	/**
	 * User meta: the last alert id this person was shown.
	 */
	public const SHOWN_META = 'bookalia_alerts_shown';

	/**
	 * User meta: this person turned the alert sound off.
	 */
	public const MUTE_META = 'bookalia_alerts_muted';

	/**
	 * Only alerts this new pop up (seconds). Older ones stay in the bell.
	 */
	public const FRESH = 900;

	/**
	 * Days to keep alerts.
	 */
	public const KEEP_DAYS = 60;

	/**
	 * Most alerts one poll returns.
	 */
	private const MAX_LIVE = 10;

	/**
	 * Listen to the booking steps and to alerts from add-ons.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'bookalia_booking_created', array( self::class, 'created' ), 20, 2 );
		add_action( 'bookalia_booking_moved', array( self::class, 'moved' ), 20, 2 );
		add_action( 'bookalia_booking_status', array( self::class, 'status' ), 20, 3 );
		add_action( 'bookalia_booking_paid', array( self::class, 'paid' ), 20, 1 );
		add_action( 'bookalia_alert', array( self::class, 'emit' ), 10, 2 );
		add_action( 'bookalia_customer_erased', array( self::class, 'forget' ) );
	}

	/**
	 * Remove the alerts about a customer whose details were deleted: they hold the name.
	 *
	 * @param int $customer_id Customer.
	 * @return void
	 */
	public static function forget( $customer_id ): void {
		if ( (int) $customer_id > 0 && Schema::exists( 'alerts' ) ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			$wpdb->delete( self::table(), array( 'customer_id' => (int) $customer_id ), array( '%d' ) );
		}
	}

	/**
	 * The table.
	 *
	 * @return string
	 */
	public static function table(): string {
		return Schema::table( 'alerts' );
	}

	/**
	 * Kinds of alerts: key => label, icon (from the admin icon set) and colour.
	 *
	 * @return array<string, array{label: string, icon: string, color: string}>
	 */
	public static function types(): array {
		$types = array(
			'booking_created'   => array(
				/* translators: %s: business word, like booking or appointment. */
				'label' => sprintf( __( 'New %s', 'bookalia' ), bookalia_term( 'booking' ) ),
				'icon'  => 'cal',
				'color' => '#F97316',
			),
			'booking_moved'     => array(
				/* translators: %s: business word, like booking or appointment. */
				'label' => sprintf( __( '%s moved', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				'icon'  => 'clock',
				'color' => '#2563EB',
			),
			'booking_cancelled' => array(
				/* translators: %s: business word, like booking or appointment. */
				'label' => sprintf( __( '%s cancelled', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				'icon'  => 'close',
				'color' => '#DC2626',
			),
		);
		/**
		 * Kinds of live pop-up alerts. Add-ons can add gift cards, memberships and packages.
		 *
		 * @param array $types Key => label, icon, color.
		 */
		$types = (array) apply_filters( 'bookalia_alert_types', $types );
		$out   = array();
		foreach ( $types as $key => $type ) {
			if ( ! is_array( $type ) || '' === (string) ( $type['label'] ?? '' ) ) {
				continue;
			}
			$color                       = sanitize_hex_color( (string) ( $type['color'] ?? '' ) );
			$out[ sanitize_key( $key ) ] = array(
				'label' => (string) $type['label'],
				'icon'  => sanitize_key( (string) ( $type['icon'] ?? 'bell' ) ),
				'color' => $color ? $color : '#F97316',
			);
		}
		return $out;
	}

	/**
	 * A booking was made. One waiting for online payment pops up once it is paid.
	 *
	 * @param array $booking The booking.
	 * @param array $in      What was sent.
	 * @return void
	 */
	public static function created( $booking, $in ): void {
		if ( ! empty( $in['silent'] ) ) {
			return;
		}
		self::emit( 'booking_created', array( 'booking_id' => (int) ( $booking['id'] ?? 0 ) ) );
	}

	/**
	 * A booking was paid online: the first time, it is new for the team.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function paid( $id ): void {
		$id = (int) $id;
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live check.
		$had = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE booking_id = %d AND type = %s', self::table(), $id, 'booking_created' ) );
		$b   = $had ? null : ( new BookingRepository() )->find( $id );
		// Only bookings made in the last day: an old booking paid now is not new.
		if ( $b && ! \Bookalia\Payments\Checkout::was_late( $id ) && strtotime( (string) $b['created_at'] . ' UTC' ) > time() - DAY_IN_SECONDS ) {
			self::emit( 'booking_created', array( 'booking_id' => $id ) );
		}
	}

	/**
	 * A booking was moved.
	 *
	 * @param array $moved  The booking now.
	 * @param array $before The booking before.
	 * @return void
	 */
	public static function moved( $moved, $before ): void {
		self::emit(
			'booking_moved',
			array(
				'booking_id' => (int) ( $moved['id'] ?? 0 ),
				'from'       => array(
					'date' => (string) ( $before['date'] ?? '' ),
					'time' => (string) ( $before['time'] ?? '' ),
				),
			)
		);
	}

	/**
	 * A booking was cancelled.
	 *
	 * @param int    $id     Booking id.
	 * @param string $status New status.
	 * @param string $old    Old status.
	 * @return void
	 */
	public static function status( $id, $status, $old ): void {
		if ( 'cancelled' === $status && 'cancelled' !== $old ) {
			self::emit( 'booking_cancelled', array( 'booking_id' => (int) $id ) );
		}
	}

	/**
	 * Save an alert.
	 *
	 * @param string $type Kind, from types().
	 * @param array  $args booking_id, staff_id, customer_id, object_id, lines (short text lines
	 *                     for the pop-up), rows (label and value pairs for the details), and for
	 *                     a moved booking from (date and time before).
	 * @return int Alert id, 0 when it was not saved.
	 */
	public static function emit( $type, $args = array() ): int {
		$type = sanitize_key( (string) $type );
		$args = is_array( $args ) ? $args : array();
		if ( ! isset( self::types()[ $type ] ) ) {
			return 0;
		}
		$booking = (int) ( $args['booking_id'] ?? 0 );
		$staff   = (int) ( $args['staff_id'] ?? 0 );
		$client  = (int) ( $args['customer_id'] ?? 0 );
		$data    = array(
			'lines' => array_slice( array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', (array) ( $args['lines'] ?? array() ) ) ) ) ), 0, 2 ),
			'rows'  => self::clean_rows( (array) ( $args['rows'] ?? array() ) ),
		);
		if ( $booking ) {
			$b = ( new BookingRepository() )->find( $booking );
			if ( ! $b ) {
				return 0;
			}
			$staff           = $staff ? $staff : (int) $b['staff_id'];
			$client          = $client ? $client : (int) $b['customer_id'];
			$data['booking'] = array(
				'customer' => (string) $b['customer'],
				'service'  => (string) $b['service'],
				'date'     => (string) $b['date'],
				'time'     => (string) $b['time'],
				'staff'    => (string) $b['staff'],
			);
			if ( ! empty( $args['from']['date'] ) ) {
				$data['from'] = array(
					'date' => (string) $args['from']['date'],
					'time' => (string) ( $args['from']['time'] ?? '' ),
				);
			}
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Own table.
		$wpdb->insert(
			self::table(),
			array(
				'type'        => $type,
				'booking_id'  => $booking,
				'staff_id'    => $staff,
				'customer_id' => $client,
				'object_id'   => (int) ( $args['object_id'] ?? 0 ),
				'user_id'     => get_current_user_id(),
				'data'        => (string) wp_json_encode( $data ),
				'created_at'  => $now,
				'updated_at'  => $now,
			)
		);
		$id = (int) $wpdb->insert_id;
		if ( $id && 0 === $id % 50 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clean up old rows now and then.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', self::table(), gmdate( 'Y-m-d H:i:s', time() - self::KEEP_DAYS * DAY_IN_SECONDS ) ) );
		}
		return $id;
	}

	/**
	 * Label and value pairs, cleaned.
	 *
	 * @param array $rows Rows.
	 * @return array<int, array{label: string, value: string}>
	 */
	private static function clean_rows( array $rows ): array {
		$out = array();
		foreach ( array_slice( $rows, 0, 20 ) as $row ) {
			if ( ! is_array( $row ) || '' === (string) ( $row['value'] ?? '' ) ) {
				continue;
			}
			$out[] = array(
				'label' => sanitize_text_field( (string) ( $row['label'] ?? '' ) ),
				'value' => sanitize_text_field( (string) $row['value'] ),
			);
		}
		return $out;
	}

	/**
	 * The newest alert id.
	 *
	 * @return int
	 */
	public static function last_id(): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(id) FROM %i', self::table() ) );
	}

	/**
	 * New alerts for the current person, after an id.
	 *
	 * @param int $since Last id the app has. 0: use what this person was last shown.
	 * @return array{items: array, last: int}
	 */
	public static function live( int $since ): array {
		$me   = get_current_user_id();
		$last = self::last_id();
		if ( ! metadata_exists( 'user', $me, \Bookalia\Core\Multisite::user_key( self::SHOWN_META ) ) ) {
			// The first time: nothing old pops up.
			update_user_meta( $me, \Bookalia\Core\Multisite::user_key( self::SHOWN_META ), $last );
			return array(
				'items' => array(),
				'last'  => $last,
			);
		}
		$from = max( $since, (int) get_user_meta( $me, \Bookalia\Core\Multisite::user_key( self::SHOWN_META ), true ) );
		if ( ! AlertPrefs::get( 'popups' ) || $from >= $last ) {
			return array(
				'items' => array(),
				'last'  => max( $from, $last ),
			);
		}
		$seen = Visible::sql( 'alerts' );
		// Alert kinds the person turned off. Plain SQL that works on every database WordPress runs on.
		$off  = array_values( array_filter( array_map( 'sanitize_key', AlertPrefs::off() ) ) );
		$skip = $off ? ' AND type NOT IN (' . implode( ',', array_fill( 0, count( $off ), '%s' ) ) . ')' : '';
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $seen is a prepared condition or empty, $skip is only %s placeholders, one per value in the array.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE id > %d AND id <= %d AND created_at >= %s AND user_id <> %d{$seen}{$skip} ORDER BY id DESC LIMIT %d",
				array_merge(
					array(
						self::table(),
						$from,
						$last,
						gmdate( 'Y-m-d H:i:s', time() - self::FRESH ),
						$me,
					),
					$off,
					array( self::MAX_LIVE )
				)
			),
			ARRAY_A
		);
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
		$out = array();
		foreach ( array_reverse( $rows ) as $row ) {
			$item = self::shape( $row );
			if ( $item ) {
				$out[] = $item;
			}
		}
		return array(
			'items' => $out,
			'last'  => $last,
		);
	}

	/**
	 * Remember that this person saw alerts up to an id, so they do not pop up again.
	 *
	 * @param int $id Alert id.
	 * @return int The id saved.
	 */
	public static function mark_shown( int $id ): int {
		$me    = get_current_user_id();
		$id    = min( max( 0, $id ), self::last_id() );
		$shown = (int) get_user_meta( $me, \Bookalia\Core\Multisite::user_key( self::SHOWN_META ), true );
		if ( $id > $shown ) {
			update_user_meta( $me, \Bookalia\Core\Multisite::user_key( self::SHOWN_META ), $id );
			return $id;
		}
		return $shown;
	}

	/**
	 * Alerts that are not about one booking (gift cards, memberships, packages) for the bell.
	 * Booking alerts are in the bell already, from the booking history.
	 *
	 * @param int $days  How far back.
	 * @param int $limit Most items.
	 * @return array
	 */
	public static function bell_items( int $days, int $limit ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table, live. The condition from Visible is prepared or empty.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE booking_id = 0 AND created_at >= %s' . Visible::sql( 'alerts' ) . ' ORDER BY id DESC LIMIT %d', self::table(), gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ), $limit ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			$item = self::shape( $row );
			if ( $item ) {
				$item['user'] = (int) $row['user_id'];
				$item['kind'] = 'alert';
				$out[]        = $item;
			}
		}
		return $out;
	}

	/**
	 * One alert row, if the current person may see it.
	 *
	 * @param int $id Alert id.
	 * @return array|null
	 */
	private static function find_visible( int $id ): ?array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own table. The condition from Visible is prepared or empty.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d' . Visible::sql( 'alerts' ), self::table(), $id ), ARRAY_A );
		return $row ? $row : null;
	}

	/**
	 * An alert for the admin app.
	 *
	 * @param array $row Database row.
	 * @return array|null
	 */
	private static function shape( array $row ): ?array {
		$types = self::types();
		$type  = (string) $row['type'];
		if ( ! isset( $types[ $type ] ) ) {
			return null;
		}
		$data  = json_decode( (string) $row['data'], true );
		$data  = is_array( $data ) ? $data : array();
		$b     = (array) ( $data['booking'] ?? array() );
		$lines = (array) ( $data['lines'] ?? array() );
		if ( ! $lines && $b ) {
			$when = self::when( (string) ( $b['date'] ?? '' ), (string) ( $b['time'] ?? '' ) );
			if ( 'booking_moved' === $type && ! empty( $data['from']['date'] ) ) {
				$lines = array(
					implode( ' · ', array_filter( array( (string) ( $b['customer'] ?? '' ), (string) ( $b['service'] ?? '' ) ) ) ),
					/* translators: 1: new day and time, 2: old day and time. */
					sprintf( __( 'Now %1$s, was %2$s', 'bookalia' ), $when, self::when( (string) $data['from']['date'], (string) ( $data['from']['time'] ?? '' ) ) ),
				);
			} else {
				$lines = array( implode( ' · ', array_filter( array( (string) ( $b['customer'] ?? '' ), (string) ( $b['service'] ?? '' ), $when ) ) ) );
			}
		}
		return array(
			'id'       => (int) $row['id'],
			'type'     => $type,
			'title'    => $types[ $type ]['label'],
			'icon'     => $types[ $type ]['icon'],
			'color'    => $types[ $type ]['color'],
			'lines'    => array_values( array_filter( array_map( 'strval', $lines ) ) ),
			'staff'    => Visible::everything() ? (string) ( $b['staff'] ?? '' ) : '',
			'booking'  => (int) $row['booking_id'],
			'customer' => (int) $row['customer_id'],
			'at'       => (string) $row['created_at'],
		);
	}

	/**
	 * A booking's day and time, like "Tue 3:00 pm".
	 *
	 * @param string $date Y-m-d, local.
	 * @param string $time H:i, local.
	 * @return string
	 */
	private static function when( string $date, string $time ): string {
		if ( '' === $date ) {
			return '';
		}
		$utc = new DateTimeZone( 'UTC' );
		$at  = DateTimeImmutable::createFromFormat( 'Y-m-d H:i', $date . ' ' . ( '' !== $time ? $time : '00:00' ), $utc );
		if ( ! $at ) {
			return $date;
		}
		// The time is already local: print it as it is.
		return (string) wp_date( 'D ' . Formats::time_format(), $at->getTimestamp(), $utc );
	}

	/**
	 * Everything about one alert, for the details drawer: the alert, sections of label and
	 * value rows, and the booking and customer to open.
	 *
	 * @param int $id Alert id.
	 * @return array|null Null when this person may not see it.
	 */
	public static function detail( int $id ): ?array {
		$row = self::find_visible( $id );
		if ( ! $row ) {
			return null;
		}
		$alert = self::shape( $row );
		if ( ! $alert ) {
			return null;
		}
		$data     = json_decode( (string) $row['data'], true );
		$data     = is_array( $data ) ? $data : array();
		$sections = array();
		if ( ! empty( $data['rows'] ) ) {
			$sections[] = array(
				'key'   => 'about',
				'title' => $alert['title'],
				'rows'  => (array) $data['rows'],
			);
		}
		$booking = null;
		if ( $alert['booking'] ) {
			$found = ( new BookingRepository() )->seen()->find( $alert['booking'] );
			if ( $found ) {
				$booking  = BookingsController::shape( $found );
				$sections = array_merge( $sections, self::booking_sections( $booking ) );
			}
		}
		$detail = array(
			'alert'    => $alert,
			'sections' => $sections,
			'booking'  => $booking ? (int) $booking['id'] : 0,
			'code'     => $booking ? (string) $booking['code'] : '',
			'customer' => $booking ? (int) $booking['customer_id'] : $alert['customer'],
			'name'     => $booking ? (string) $booking['customer'] : '',
			'gone'     => $alert['booking'] && ! $booking,
		);
		/**
		 * Everything shown in an alert's details. Add-ons can add products sold with a booking.
		 *
		 * @param array      $detail  alert, sections (key, title, rows of label and value), booking, customer.
		 * @param array|null $booking The booking for the admin, or null.
		 * @param array      $row     The alert row.
		 */
		$detail             = (array) apply_filters( 'bookalia_alert_detail', $detail, $booking, $row );
		$detail['sections'] = array_values(
			array_filter(
				(array) ( $detail['sections'] ?? array() ),
				static function ( $s ): bool {
					return is_array( $s ) && ! empty( $s['rows'] );
				}
			)
		);
		return $detail;
	}

	/**
	 * A booking's details as sections.
	 *
	 * @param array $b Booking from BookingsController::shape().
	 * @return array
	 */
	private static function booking_sections( array $b ): array {
		$cur  = (string) $b['currency'];
		$rows = static function ( array $pairs ): array {
			$out = array();
			foreach ( $pairs as $label => $value ) {
				if ( '' !== (string) $value ) {
					$out[] = array(
						'label' => (string) $label,
						'value' => (string) $value,
					);
				}
			}
			return $out;
		};
		/* translators: %d: minutes. */
		$mins     = static fn( int $m ): string => sprintf( __( '%d min', 'bookalia' ), $m );
		$day      = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $b['date'], new DateTimeZone( 'UTC' ) );
		$sections = array(
			array(
				'key'   => 'customer',
				'title' => bookalia_term( 'customer', 'singular', true ),
				'rows'  => $rows(
					array(
						__( 'Name', 'bookalia' )  => $b['customer'],
						__( 'Email', 'bookalia' ) => $b['email'],
						__( 'Phone', 'bookalia' ) => $b['phone'],
						__( 'About', 'bookalia' ) => $b['profile_note'],
					)
				),
			),
			array(
				'key'   => 'service',
				'title' => bookalia_term( 'service', 'singular', true ),
				'rows'  => $rows(
					array(
						__( 'Name', 'bookalia' )   => $b['service'],
						__( 'Length', 'bookalia' ) => $mins( (int) $b['duration_min'] ),
						__( 'Price', 'bookalia' )  => Money::format( (int) $b['price_cents'], $cur ),
					)
				),
			),
			array(
				'key'   => 'appointment',
				/* translators: %s: business word, like booking or appointment. */
				'title' => sprintf( __( '%s details', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				'rows'  => $rows(
					array(
						__( 'Date', 'bookalia' )   => $day ? (string) wp_date( Formats::date_format(), $day->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $b['date'],
						/* translators: 1: start time, 2: end time. */
						__( 'Time', 'bookalia' )   => sprintf( __( '%1$s to %2$s', 'bookalia' ), self::clock( (string) $b['time'] ), self::clock( (string) $b['end_time'] ) ),
						bookalia_term( 'staff', 'singular', true ) => $b['staff'],
						bookalia_term( 'location', 'singular', true ) => $b['location'],
						__( 'Where', 'bookalia' )  => trim( (string) $b['place_label'] . ( '' !== (string) $b['place_address'] ? ', ' . $b['place_address'] : '' ) ),
						__( 'Status', 'bookalia' ) => $b['status_label'],
						/* translators: %s: business word, like booking or appointment. */
						sprintf( __( '%s code', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ) => $b['code'],
					)
				),
			),
		);
		$extras   = array();
		foreach ( (array) ( $b['extras'] ?? array() ) as $x ) {
			$extras[] = array(
				'label' => (int) $x['qty'] > 1 ? sprintf( '%s × %d', $x['name'], (int) $x['qty'] ) : (string) $x['name'],
				'value' => Money::format( (int) $x['price_cents'], $cur ),
			);
		}
		$sections[] = array(
			'key'   => 'extras',
			'title' => __( 'Add-ons', 'bookalia' ),
			'rows'  => $extras,
		);
		/**
		 * More sections in a booking alert's details, after the add-ons. Add-ons can add products.
		 *
		 * @param array $more Sections: key, title, rows of label and value.
		 * @param array $b    The booking.
		 */
		$sections = array_merge( $sections, (array) apply_filters( 'bookalia_alert_booking_sections', array(), $b ) );

		$price  = array();
		$totals = Totals::for_booking( $b );
		foreach ( (array) $totals['lines'] as $line ) {
			$price[] = array(
				'label' => (string) ( $line['label'] ?? '' ),
				'value' => Money::format( (int) ( $line['cents'] ?? 0 ), $cur ),
			);
		}
		$sections[] = array(
			'key'   => 'price',
			'title' => __( 'Price and payment', 'bookalia' ),
			'rows'  => array_merge(
				$price,
				$rows(
					array(
						__( 'Total', 'bookalia' )        => $b['total_display'],
						__( 'Paid', 'bookalia' )         => (int) $b['paid_cents'] ? Money::format( (int) $b['paid_cents'], $cur ) : '',
						__( 'Still to pay', 'bookalia' ) => (int) $b['due_cents'] ? $b['due_display'] : '',
						__( 'Payment', 'bookalia' )      => $b['pay_label'],
					)
				)
			),
		);
		$sections[] = array(
			'key'   => 'notes',
			'title' => __( 'Notes', 'bookalia' ),
			'rows'  => $rows(
				array(
					/* translators: %s: business word, like customer or client. */
					sprintf( __( 'From the %s', 'bookalia' ), bookalia_term( 'customer' ) ) => $b['customer_note'],
					__( 'Private note', 'bookalia' ) => $b['note'],
				)
			),
		);
		$answers    = array();
		foreach ( (array) ( $b['answers'] ?? array() ) as $a ) {
			$answers[] = array(
				'label' => (string) $a['label'],
				'value' => (string) $a['value'],
			);
		}
		$sections[] = array(
			'key'   => 'answers',
			'title' => __( 'Form answers', 'bookalia' ),
			'rows'  => $answers,
		);
		return $sections;
	}

	/**
	 * "15:00" in the site's time format.
	 *
	 * @param string $hm H:i.
	 * @return string
	 */
	private static function clock( string $hm ): string {
		$at = DateTimeImmutable::createFromFormat( '!H:i', $hm, new DateTimeZone( 'UTC' ) );
		return $at ? (string) wp_date( Formats::time_format(), $at->getTimestamp(), new DateTimeZone( 'UTC' ) ) : $hm;
	}
}
