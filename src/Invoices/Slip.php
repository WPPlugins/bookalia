<?php
/**
 * Everything on a customer's booking slip and invoice.
 *
 * @package Bookalia
 */

namespace Bookalia\Invoices;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingRules;
use Bookalia\Bookings\Totals;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Built only for someone who holds the booking's private link or owns the booking.
 */
final class Slip {

	/**
	 * The invoice number. It comes from the booking id, so it never changes or repeats.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	public static function number( array $b ): string {
		$number = 'INV-' . gmdate( 'Y', (int) strtotime( (string) $b['created_at'] ) ) . '-' . str_pad( (string) (int) $b['id'], 5, '0', STR_PAD_LEFT );

		/**
		 * The invoice number shown for a booking. Add-ons can use their own numbers.
		 *
		 * @param string $number Number made from the booking id.
		 * @param array  $b      Booking.
		 */
		return (string) apply_filters( 'bookalia_invoice_number', $number, $b );
	}

	/**
	 * The booking's own QR code: its private link, or its code when there is no page.
	 *
	 * @param array  $b   Booking.
	 * @param string $url Private link.
	 * @return string SVG.
	 */
	public static function qr( array $b, string $url ): string {
		return QrCode::svg( '' !== $url ? $url : (string) $b['code'] );
	}

	/**
	 * Slip details for a booking.
	 *
	 * @param array  $b      Booking from the repository.
	 * @param string $qr_url What the QR code opens.
	 * @return array
	 */
	public static function data( array $b, string $qr_url ): array {
		$totals = Totals::for_booking( $b );
		$lines  = array();
		foreach ( $totals['lines'] as $line ) {
			if ( 'item' !== $line['kind'] ) {
				continue;
			}
			$lines[] = array(
				'name'   => 'service' === $line['key'] ? (string) $b['service'] : (string) preg_replace( '/ × \d+$/', '', $line['label'] ),
				'detail' => 'service' === $line['key'] ? (string) $b['date'] . ' ' . (string) $b['time'] : '',
				'qty'    => (int) ( $line['meta']['qty'] ?? 1 ),
				'amount' => $line['amount'],
			);
		}

		$general = Plugin::instance()->settings()->all( 'general' );
		$name    = trim( (string) ( $general['business_name'] ?? '' ) );
		$payment = ( new BookingRepository() )->last_payment( (int) $b['id'] );

		return array(
			'invoice'   => self::number( $b ),
			'booked_on' => self::day( (string) $b['created_at'], (string) ( $b['timezone'] ?? '' ) ),
			'business'  => array(
				'name'    => '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'address' => (string) ( $general['address'] ?? '' ),
				'phone'   => (string) ( $general['phone'] ?? '' ),
				'email'   => (string) ( $general['email'] ?? '' ),
			),
			'location'  => array(
				'name'    => (string) ( $b['location'] ?? '' ),
				'address' => self::address( (int) ( $b['location_id'] ?? 0 ), (string) ( $general['address'] ?? '' ) ),
			),
			'place'     => array(
				'type'    => (string) ( $b['place'] ?? 'business' ),
				'label'   => \Bookalia\Services\Places::label( (string) ( $b['place'] ?? '' ) ),
				'address' => (string) ( $b['place_address'] ?? '' ),
				'link'    => (string) ( $b['meeting_link'] ?? '' ),
			),
			'phone'     => (string) ( $b['phone'] ?? '' ),
			'note'      => (string) ( $b['customer_note'] ?? '' ),
			'answers'   => (array) ( $b['answers'] ?? array() ),
			'lines'     => $lines,
			// Fees, discounts and taxes from add-ons, then the total.
			'totals'    => array(
				'subtotal' => $totals['subtotal'],
				'lines'    => array_map(
					static function ( array $line ): array {
						return array(
							'label'    => $line['label'],
							'amount'   => $line['amount'],
							'kind'     => $line['kind'],
							'included' => $line['included'],
						);
					},
					Totals::adjustments( $totals )
				),
				'total'    => $totals['total'],
			),
			'method'    => self::method( $payment ),
			'pay_ref'   => $payment ? (string) $payment['gateway_ref'] : '',
			'hours'     => (int) BookingRules::get( 'cancel_hours' ),
			'qr'        => self::qr( $b, $qr_url ),
		);
	}

	/**
	 * How the booking was paid, in words.
	 *
	 * @param array|null $payment Latest payment.
	 * @return string
	 */
	private static function method( ?array $payment ): string {
		if ( ! $payment ) {
			return __( 'Pay at the shop', 'bookalia' );
		}
		$gateways = array(
			'stripe' => __( 'Card', 'bookalia' ),
			'paypal' => __( 'PayPal', 'bookalia' ),
		);
		if ( isset( $gateways[ $payment['gateway'] ] ) ) {
			return $gateways[ $payment['gateway'] ];
		}
		return \Bookalia\Payments\PaymentLabels::method( (string) $payment['method'] );
	}

	/**
	 * The day a UTC time falls on where the booking takes place.
	 *
	 * @param string $utc  UTC time, Y-m-d H:i:s.
	 * @param string $zone Time zone of the booking.
	 * @return string Y-m-d.
	 */
	private static function day( string $utc, string $zone ): string {
		$time = strtotime( $utc . ' UTC' );
		return false === $time ? substr( $utc, 0, 10 ) : ( new \DateTimeImmutable( '@' . $time ) )->setTimezone( \Bookalia\Availability\AvailabilityLoader::timezone( $zone ) )->format( 'Y-m-d' );
	}

	/**
	 * A location's address.
	 *
	 * @param int    $id       Location id.
	 * @param string $fallback Business address.
	 * @return string
	 */
	private static function address( int $id, string $fallback ): string {
		global $wpdb;
		if ( ! $id ) {
			return $fallback;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, small read.
		$address = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT address FROM %i WHERE id = %d', Schema::table( 'locations' ), $id ) );
		return '' !== $address ? $address : $fallback;
	}
}
