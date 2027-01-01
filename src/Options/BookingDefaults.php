<?php
/**
 * Settings, More, Booking defaults.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

use Bookalia\Bookings\BookingRules;
use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The status of new website bookings (kept in Booking rules, shown here too so there is
 * one place to store it), the status when the customer picks pay at the shop, and the
 * length a new service starts with.
 */
final class BookingDefaults extends Section {

	public const MODULE = 'booking_defaults';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'shop_status'    => array(
				'type'    => 'enum',
				'default' => 'same',
				'choices' => array( 'same', 'confirmed', 'pending' ),
			),
			'service_length' => array(
				'type'    => 'int',
				'default' => 60,
				'min'     => 5,
				'max'     => 600,
			),
			// What a new service starts with. The business type sets these.
			'buffer_before'  => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 240,
			),
			'buffer_after'   => array(
				'type'    => 'int',
				'default' => 15,
				'min'     => 0,
				'max'     => 240,
			),
			'service_place'  => array(
				'type'    => 'enum',
				'default' => 'business',
				'choices' => array( 'business', 'online', 'customer' ),
			),
			'notice_min'     => array(
				'type'    => 'int',
				'default' => 120,
				'min'     => 0,
				'max'     => 525600,
			),
			'reschedule_min' => array(
				'type'    => 'int',
				'default' => 1440,
				'min'     => 0,
				'max'     => 525600,
			),
			'cancel_min'     => array(
				'type'    => 'int',
				'default' => 1440,
				'min'     => 0,
				'max'     => 525600,
			),
		);
	}

	/**
	 * The section with the website status from Booking rules.
	 *
	 * @return array
	 */
	public static function for_rest(): array {
		return array_merge( self::all(), array( 'new_status' => (string) BookingRules::get( 'new_status' ) ) );
	}

	/**
	 * Save, writing new_status to Booking rules.
	 *
	 * @param array $input Values.
	 * @return array<string, string>
	 */
	public static function save( array $input ): array {
		if ( isset( $input['new_status'] ) && ! in_array( $input['new_status'], array( 'confirmed', 'pending' ), true ) ) {
			return array( 'new_status' => __( 'Pick a status from the list.', 'bookalia' ) );
		}
		if ( isset( $input['service_length'] ) && ( ! is_numeric( $input['service_length'] ) || (int) $input['service_length'] < 5 || (int) $input['service_length'] > 600 ) ) {
			return array( 'service_length' => __( 'Use 5 to 600 minutes.', 'bookalia' ) );
		}
		$errors = parent::save( $input );
		if ( ! $errors && isset( $input['new_status'] ) ) {
			Plugin::instance()->settings()->update( BookingRules::MODULE, array( 'new_status' => $input['new_status'] ) );
		}
		return $errors;
	}

	/**
	 * What a new service starts with, in the service form's field names.
	 *
	 * @return array{duration_min: int, buffer_before_min: int, buffer_after_min: int, place: string, min_notice_min: int, reschedule_notice_min: int, cancel_notice_min: int}
	 */
	public static function new_service(): array {
		$all = self::all();
		return array(
			'duration_min'          => (int) $all['service_length'],
			'buffer_before_min'     => (int) $all['buffer_before'],
			'buffer_after_min'      => (int) $all['buffer_after'],
			'place'                 => (string) $all['service_place'],
			'min_notice_min'        => (int) BookingRules::get( 'earliest_min' ),
			'reschedule_notice_min' => (int) $all['reschedule_min'],
			'cancel_notice_min'     => (int) $all['cancel_min'],
		);
	}

	/**
	 * The status for a new website booking.
	 *
	 * @param bool $at_shop    The customer picked pay at the shop.
	 * @param int  $service_id The service, whose own setting wins when it has one.
	 * @return string confirmed or pending.
	 */
	public static function website_status( bool $at_shop, int $service_id = 0 ): string {
		$own = self::service_status( $service_id );
		if ( '' !== $own ) {
			return $own;
		}
		$status = (string) BookingRules::get( 'new_status' );
		$shop   = (string) self::get( 'shop_status' );
		if ( $at_shop && 'same' !== $shop ) {
			$status = $shop;
		}
		return 'pending' === $status ? 'pending' : 'confirmed';
	}

	/**
	 * A service's own status for website bookings, or '' to follow Booking rules.
	 *
	 * @param int $service_id Service.
	 * @return string confirmed, pending or ''.
	 */
	public static function service_status( int $service_id ): string {
		global $wpdb;
		if ( ! $service_id ) {
			return '';
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One small read.
		$own = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT web_status FROM %i WHERE id = %d', \Bookalia\Core\Migrations\Schema::table( 'services' ), $service_id ) );
		return in_array( $own, array( 'confirmed', 'pending' ), true ) ? $own : '';
	}
}
