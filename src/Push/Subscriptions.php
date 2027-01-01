<?php
/**
 * Devices that turned on push notifications.
 *
 * @package Bookalia
 */

namespace Bookalia\Push;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table, always read fresh.

/**
 * Reads and writes the push_subscriptions table.
 */
final class Subscriptions {

	/**
	 * Push services we post to. Browsers only give addresses on these, so anything else is refused.
	 *
	 * @return string[] Host names; a leading dot allows any sub-domain.
	 */
	public static function hosts(): array {
		/**
		 * Filter the push service hosts Bookalia will post to.
		 *
		 * @param string[] $hosts Host names. A leading dot allows sub-domains.
		 */
		return (array) apply_filters(
			'bookalia_push_hosts',
			array( 'fcm.googleapis.com', 'android.googleapis.com', '.push.apple.com', '.push.services.mozilla.com', '.notify.windows.com', '.wns.windows.com' )
		);
	}

	/**
	 * Whether a push address is https on a known push service.
	 *
	 * @param string $endpoint Address.
	 * @return bool
	 */
	public static function endpoint_ok( string $endpoint ): bool {
		$parts = wp_parse_url( $endpoint );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) || empty( $parts['host'] ) || strlen( $endpoint ) > 1000 ) {
			return false;
		}
		$host = strtolower( (string) $parts['host'] );
		foreach ( self::hosts() as $allowed ) {
			$allowed = strtolower( (string) $allowed );
			if ( '' === $allowed ) {
				continue;
			}
			if ( '.' === $allowed[0] ? str_ends_with( '.' . $host, $allowed ) : $host === $allowed ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Table name.
	 *
	 * @return string
	 */
	private static function table(): string {
		return Schema::table( 'push_subscriptions' );
	}

	/**
	 * Turn a row into the shape the code uses.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function shape( array $row ): array {
		$events = json_decode( (string) ( $row['events'] ?? '' ), true );
		return array(
			'id'        => (int) $row['id'],
			'user_id'   => (int) $row['user_id'],
			'customer'  => (int) ( $row['customer_id'] ?? 0 ),
			'device'    => (string) $row['device'],
			'endpoint'  => (string) $row['endpoint'],
			'p256dh'    => (string) $row['p256dh'],
			'auth'      => (string) $row['auth'],
			'events'    => is_array( $events ) ? array_values( array_map( 'strval', $events ) ) : array(),
			'created'   => (string) $row['created_at'],
			'last_used' => (string) ( $row['last_used'] ?? '' ),
		);
	}

	/**
	 * Save a device, or update it when the same push address signs up again.
	 *
	 * @param int      $user_id  Person.
	 * @param string   $device   Device name.
	 * @param string   $endpoint Push address.
	 * @param string   $p256dh   Device key (base64url).
	 * @param string   $auth     Device secret (base64url).
	 * @param string[] $events   Events this device gets.
	 * @param int      $customer Customer id, for a customer's own device (user_id is then 0).
	 * @param int      $booking  Booking id when the device was turned on from that booking's link: it then hears about that booking only.
	 * @return int Row id, 0 on failure.
	 */
	public static function save( int $user_id, string $device, string $endpoint, string $p256dh, string $auth, array $events, int $customer = 0, int $booking = 0 ): int {
		global $wpdb;
		$now  = gmdate( 'Y-m-d H:i:s' );
		$hash = hash( 'sha256', $endpoint );
		$data = array(
			'user_id'       => $user_id,
			'device'        => mb_substr( $device, 0, 100 ),
			'endpoint'      => $endpoint,
			'endpoint_hash' => $hash,
			'p256dh'        => $p256dh,
			'auth'          => $auth,
			'events'        => wp_json_encode( array_values( $events ) ),
			'updated_at'    => $now,
		);
		if ( $customer > 0 ) {
			$data['customer_id'] = $customer;
			if ( self::has_bookings() ) {
				$data['booking_id'] = max( 0, $booking );
			}
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE endpoint_hash = %s', self::table(), $hash ) );
		if ( $id ) {
			$wpdb->update( self::table(), $data, array( 'id' => $id ) );
			return $id;
		}
		$data['created_at'] = $now;
		return $wpdb->insert( self::table(), $data ) ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * One device.
	 *
	 * @param int $id Row id.
	 * @return array|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A );
		return $row ? self::shape( $row ) : null;
	}

	/**
	 * A person's devices, newest first.
	 *
	 * @param int $user_id Person.
	 * @return array[]
	 */
	public static function for_user( int $user_id ): array {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id = %d ORDER BY id DESC', self::table(), $user_id ), ARRAY_A );
		return array_map( array( self::class, 'shape' ), $rows );
	}

	/**
	 * A customer's own devices.
	 *
	 * @param int $customer_id Customer.
	 * @return array[]
	 */
	public static function for_customer( int $customer_id ): array {
		global $wpdb;
		if ( $customer_id <= 0 || ! self::has_customers() ) {
			return array();
		}
		// Devices turned on from one booking's link hear only about that booking (for_booking).
		$rows = self::has_bookings()
			? (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE customer_id = %d AND user_id = 0 AND booking_id = 0 ORDER BY id DESC', self::table(), $customer_id ), ARRAY_A )
			: (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE customer_id = %d AND user_id = 0 ORDER BY id DESC', self::table(), $customer_id ), ARRAY_A );
		return array_map( array( self::class, 'shape' ), $rows );
	}

	/**
	 * Devices turned on from one booking's private link: they hear about that booking only.
	 *
	 * @param int $customer_id Customer.
	 * @param int $booking_id  Booking.
	 * @return array[]
	 */
	public static function for_booking( int $customer_id, int $booking_id ): array {
		global $wpdb;
		if ( $customer_id <= 0 || $booking_id <= 0 || ! self::has_customers() || ! self::has_bookings() ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE customer_id = %d AND user_id = 0 AND booking_id = %d ORDER BY id DESC', self::table(), $customer_id, $booking_id ), ARRAY_A );
		return array_map( array( self::class, 'shape' ), $rows );
	}

	/**
	 * Whether the booking column is there yet (migration 24).
	 *
	 * @return bool
	 */
	private static function has_bookings(): bool {
		global $wpdb;
		static $has = null;
		if ( null === $has ) {
			$has = Schema::exists( 'push_subscriptions' ) && (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', self::table(), 'booking_id' ) );
		}
		return $has;
	}

	/**
	 * Whether the customer column is there yet (migration 18).
	 *
	 * @return bool
	 */
	private static function has_customers(): bool {
		global $wpdb;
		static $has = null;
		if ( null === $has ) {
			$has = Schema::exists( 'push_subscriptions' ) && (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', self::table(), 'customer_id' ) );
		}
		return $has;
	}

	/**
	 * Remove all of a customer's devices (their details were deleted).
	 *
	 * @param int $customer_id Customer.
	 * @return void
	 */
	public static function delete_customer( $customer_id ): void {
		global $wpdb;
		if ( (int) $customer_id > 0 && self::has_customers() ) {
			$wpdb->delete(
				self::table(),
				array(
					'customer_id' => (int) $customer_id,
					'user_id'     => 0,
				)
			);
		}
	}

	/**
	 * Remove a customer's device by its push address (turned off on that device).
	 *
	 * @param string $endpoint Address.
	 * @return void
	 */
	public static function delete_customer_endpoint( string $endpoint ): void {
		global $wpdb;
		$wpdb->delete(
			self::table(),
			array(
				'user_id'       => 0,
				'endpoint_hash' => hash( 'sha256', $endpoint ),
			)
		);
	}

	/**
	 * Every team device (not customers' devices).
	 *
	 * @return array[]
	 */
	public static function all(): array {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE user_id > 0 ORDER BY user_id, id', self::table() ), ARRAY_A );
		return array_map( array( self::class, 'shape' ), $rows );
	}

	/**
	 * Whether any team device is signed up, so nothing is queued when nobody listens.
	 *
	 * @return bool
	 */
	public static function any(): bool {
		global $wpdb;
		if ( ! Schema::exists( 'push_subscriptions' ) ) {
			return false;
		}
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE user_id > 0 LIMIT 1', self::table() ) );
	}

	/**
	 * Change the events a device gets.
	 *
	 * @param int      $id     Row id.
	 * @param string[] $events Events.
	 * @return void
	 */
	public static function set_events( int $id, array $events ): void {
		global $wpdb;
		$wpdb->update(
			self::table(),
			array(
				'events'     => wp_json_encode( array_values( $events ) ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( 'id' => $id )
		);
	}

	/**
	 * Note a message went out.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function touch( int $id ): void {
		global $wpdb;
		$wpdb->update( self::table(), array( 'last_used' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $id ) );
	}

	/**
	 * Remove one device.
	 *
	 * @param int $id Row id.
	 * @return void
	 */
	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ) );
	}

	/**
	 * Remove a device by its push address (the browser turned it off).
	 *
	 * @param int    $user_id  Person.
	 * @param string $endpoint Address.
	 * @return void
	 */
	public static function delete_endpoint( int $user_id, string $endpoint ): void {
		global $wpdb;
		$wpdb->delete(
			self::table(),
			array(
				'user_id'       => $user_id,
				'endpoint_hash' => hash( 'sha256', $endpoint ),
			)
		);
	}

	/**
	 * Remove all of a person's devices (their account was deleted).
	 *
	 * @param int $user_id Person.
	 * @return void
	 */
	public static function delete_user( $user_id ): void {
		global $wpdb;
		if ( Schema::exists( 'push_subscriptions' ) ) {
			$wpdb->delete( self::table(), array( 'user_id' => (int) $user_id ) );
		}
	}

	/**
	 * Remove every device (the site's push key changed).
	 *
	 * @return void
	 */
	public static function delete_all(): void {
		global $wpdb;
		if ( Schema::exists( 'push_subscriptions' ) ) {
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table() ) );
		}
	}
}
