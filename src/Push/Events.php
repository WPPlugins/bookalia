<?php
/**
 * What a phone or computer can be told about.
 *
 * @package Bookalia
 */

namespace Bookalia\Push;

defined( 'ABSPATH' ) || exit;

/**
 * The event list. Add-ons can add their own events with the bookalia_push_events filter.
 */
final class Events {

	/**
	 * Every event: key => label, group, default (on for new devices), owner (only people who
	 * manage Bookalia get it) and area (people who may see this area get the event).
	 *
	 * @return array<string, array{label: string, group: string, default: bool, owner: bool, area: string}>
	 */
	public static function all(): array {
		$booking  = bookalia_term( 'booking' );
		$bookings = bookalia_term( 'booking', 'plural', true );
		$events   = array(
			/* translators: %s: business word for booking. */
			'booking_new'       => array( sprintf( __( 'New %s', 'bookalia' ), $booking ), $bookings, true, false ),
			/* translators: %s: business word for booking. */
			'booking_pending'   => array( sprintf( __( '%s waiting for you to confirm', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), $bookings, true, false ),
			/* translators: %s: business word for booking. */
			'booking_moved'     => array( sprintf( __( '%s moved to a new time', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), $bookings, true, false ),
			/* translators: %s: business word for booking. */
			'booking_cancelled' => array( sprintf( __( '%s cancelled', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), $bookings, true, false ),
			'no_show'           => array( __( 'Marked as no-show', 'bookalia' ), $bookings, false, false ),
			/* translators: %s: business word for customer. */
			'checked_in'        => array( sprintf( __( '%s checked in', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) ), $bookings, true, false ),
			'payment_received'  => array( __( 'Payment received', 'bookalia' ), __( 'Payments', 'bookalia' ), true, true ),
			'payment_failed'    => array( __( 'Payment failed', 'bookalia' ), __( 'Payments', 'bookalia' ), true, true ),
		);
		$out = array();
		foreach ( $events as $key => $e ) {
			$out[ $key ] = array(
				'label'   => $e[0],
				'group'   => $e[1],
				'default' => $e[2],
				'owner'   => $e[3],
			);
		}
		/**
		 * Filter the push events. Each: label, group, default (on for new devices), owner (only
		 * for people who manage Bookalia) and area (one of Capabilities::areas(), bookings when
		 * left out). Add-ons can add their own events here.
		 *
		 * @param array $events Events by key.
		 */
		$out = (array) apply_filters( 'bookalia_push_events', $out );
		foreach ( $out as $key => $e ) {
			$area        = (string) ( $e['area'] ?? '' );
			$out[ $key ] = array(
				'label'   => (string) ( $e['label'] ?? $key ),
				'group'   => (string) ( $e['group'] ?? '' ),
				'default' => ! empty( $e['default'] ),
				'owner'   => ! empty( $e['owner'] ),
				'area'    => in_array( $area, \Bookalia\Core\Capabilities::areas(), true ) ? $area : 'bookings',
			);
		}
		return $out;
	}

	/**
	 * The events a new device gets.
	 *
	 * @return string[]
	 */
	public static function defaults(): array {
		return array_keys( array_filter( self::all(), static fn( $e ) => $e['default'] ) );
	}

	/**
	 * Keep only known events.
	 *
	 * @param mixed $keys Event keys.
	 * @return string[]
	 */
	public static function clean( $keys ): array {
		$known = self::all();
		$out   = array();
		foreach ( (array) $keys as $key ) {
			$key = sanitize_key( (string) $key );
			if ( isset( $known[ $key ] ) && ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}
}
