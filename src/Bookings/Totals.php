<?php
/**
 * What a booking costs, as labelled lines.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Core\Migrations\Schema;
use Bookalia\Services\Money;

defined( 'ABSPATH' ) || exit;

/**
 * The one place that adds up a booking. Free makes the lines for the service, its extras
 * and any amount added by hand, then runs the `bookalia_booking_totals` filter so add-ons
 * can add their own lines (a fee, a discount or a tax) without changing Free.
 *
 * A line is an array:
 *   key      Unique id, like "service", "extra_4" or "tax_2".
 *   kind     "item" (what was booked), "fee", "discount" (negative cents), "tax",
 *            or "credit" (already paid another way, negative cents).
 *   label    Words people see.
 *   cents    Amount in cents.
 *   included True for tax already inside the prices: shown, but not added again.
 *   meta     Anything the add-on needs later, like an id.
 *
 * Suggested filter priorities: fees 5, discounts 20, tax 50, credits 90.
 */
final class Totals {

	public const KINDS = array( 'item', 'fee', 'discount', 'tax', 'credit' );

	/**
	 * Add up a booking before it is saved.
	 *
	 * @param array $ctx service (id, name, price_cents), extras (id, qty, price_cents for all of them),
	 *                   add_cents, staff_id, customer_id, email, location_id, start_utc, currency,
	 *                   source, public, booking_id, editing (true when a saved booking
	 *                   is priced again), in (what was sent, for add-ons that read
	 *                   their own fields).
	 * @return array{lines: array, errors: array, subtotal_cents: int, total_cents: int, currency: string}
	 */
	public static function quote( array $ctx ): array {
		$ctx      = self::context( $ctx );
		$currency = $ctx['currency'];
		$names    = self::extra_names( array_map( array( self::class, 'extra_id' ), $ctx['extras'] ) );
		$lines    = array();
		if ( $ctx['service'] ) {
			$lines[] = array(
				'key'   => 'service',
				'kind'  => 'item',
				'label' => (string) ( $ctx['service']['name'] ?? '' ),
				'cents' => (int) ( $ctx['service']['price_cents'] ?? 0 ),
				'meta'  => array( 'service_id' => (int) ( $ctx['service']['id'] ?? 0 ) ),
			);
		}
		foreach ( $ctx['extras'] as $x ) {
			$qty     = max( 1, (int) ( $x['qty'] ?? 1 ) );
			$xid     = self::extra_id( $x );
			$name    = $names[ $xid ] ?? __( 'Extra', 'bookalia' );
			$lines[] = array(
				'key'   => 'extra_' . $xid,
				'kind'  => 'item',
				'label' => $qty > 1 ? $name . ' × ' . $qty : $name,
				'cents' => (int) ( $x['price_cents'] ?? 0 ),
				'meta'  => array(
					'extra_id' => $xid,
					'qty'      => $qty,
				),
			);
		}
		if ( $ctx['add_cents'] > 0 ) {
			$lines[] = array(
				'key'   => 'additional',
				'kind'  => 'item',
				'label' => __( 'Additional amount', 'bookalia' ),
				'cents' => $ctx['add_cents'],
			);
		}

		// Lines from the simpler bookalia_booking_adjustments filter (key, label, cents), like a package visit.
		$subtotal = (int) array_sum( wp_list_pluck( $lines, 'cents' ) );
		$adjusted = BookingService::adjustments(
			array(
				'in'          => (array) ( $ctx['in'] ?? array() ),
				'service'     => $ctx['service'],
				'extras'      => $ctx['extras'],
				'staff_id'    => (int) $ctx['staff_id'],
				'location_id' => (int) $ctx['location_id'],
				'customer_id' => (int) $ctx['customer_id'],
				'start_utc'   => (string) $ctx['start_utc'],
				'currency'    => $currency,
				'subtotal'    => $subtotal,
			)
		);
		foreach ( $adjusted as $line ) {
			$lines[] = array(
				'key'   => $line['key'],
				'kind'  => $line['cents'] < 0 ? 'discount' : 'fee',
				'label' => $line['label'],
				'cents' => $line['cents'],
				'meta'  => array( 'stack' => true ),
			);
		}

		/**
		 * Add, change or check the lines of a booking before it is saved. Add a message to
		 * `errors` (field => message) to stop the booking, for example when a code does not work.
		 *
		 * @param array $totals { lines: array, errors: array }.
		 * @param array $ctx    What is being booked (see Totals::quote()).
		 */
		$totals = (array) apply_filters(
			'bookalia_booking_totals',
			array(
				'lines'  => $lines,
				'errors' => array(),
			),
			$ctx
		);
		return self::finish( $totals, $currency );
	}

	/**
	 * The lines of a saved booking, for the slip, invoice, emails and portal.
	 *
	 * @param array $b Booking from BookingRepository::find().
	 * @return array{lines: array, errors: array, subtotal_cents: int, total_cents: int, currency: string}
	 */
	public static function for_booking( array $b ): array {
		$currency = (string) ( $b['currency'] ?? 'USD' );
		$extras   = (array) ( $b['extras'] ?? array() );
		$item     = (int) ( $b['price_cents'] ?? 0 );
		if ( ! isset( $b['price_cents'] ) ) {
			// Older rows: the service is what is left after the extras and the added amount.
			$item = (int) $b['total_cents'] - (int) ( $b['extra_cents'] ?? 0 );
			foreach ( $extras as $x ) {
				// Saved extras keep the price for the whole amount.
				$item -= (int) $x['price_cents'];
			}
		}
		$lines = array(
			array(
				'key'   => 'service',
				'kind'  => 'item',
				'label' => (string) ( $b['service'] ?? '' ),
				'cents' => max( 0, $item ),
			),
		);
		foreach ( $extras as $x ) {
			$qty     = max( 1, (int) $x['qty'] );
			$lines[] = array(
				'key'   => 'extra_' . self::extra_id( $x ),
				'kind'  => 'item',
				'label' => $qty > 1 ? (string) $x['name'] . ' × ' . $qty : (string) $x['name'],
				'cents' => (int) $x['price_cents'],
				'meta'  => array( 'qty' => $qty ),
			);
		}
		if ( (int) ( $b['extra_cents'] ?? 0 ) > 0 ) {
			$lines[] = array(
				'key'   => 'additional',
				'kind'  => 'item',
				'label' => __( 'Additional amount', 'bookalia' ),
				'cents' => (int) $b['extra_cents'],
			);
		}

		/**
		 * Every line of a saved booking, as it was charged. Add-ons can return the lines they
		 * saved when the booking was made. Null means nothing was saved.
		 *
		 * @param array|null $saved Saved lines, or null.
		 * @param array      $b     The booking.
		 */
		$saved = apply_filters( 'bookalia_booking_saved_lines', null, $b );
		if ( is_array( $saved ) ) {
			$lines = $saved;
		} else {
			/**
			 * Price lines saved by add-ons for a booking, like a package visit or tax. Each:
			 * label, detail and cents (minus for a discount). Shown on the slip and invoice.
			 *
			 * @param array $adjust Lines.
			 * @param array $b      Booking.
			 */
			$adjust = (array) apply_filters( 'bookalia_booking_lines', array(), $b );
			foreach ( $adjust as $i => $a ) {
				$cents = (int) ( $a['cents'] ?? 0 );
				// Older rows kept the whole total on the service line, so take these out of it.
				if ( ! isset( $b['price_cents'] ) ) {
					$lines[0]['cents'] -= $cents;
				}
				$lines[] = array(
					'key'   => 'line_' . $i,
					'kind'  => $cents < 0 ? 'discount' : 'fee',
					'label' => (string) ( $a['label'] ?? '' ),
					'cents' => $cents,
					'meta'  => array( 'detail' => (string) ( $a['detail'] ?? '' ) ),
				);
			}
		}
		$totals = self::finish( array( 'lines' => $lines ), $currency );
		// The saved total wins, so what people see always matches what they were charged.
		$totals['total_cents'] = (int) $b['total_cents'];
		$totals['total']       = Money::format( (int) $b['total_cents'], $currency );
		return $totals;
	}

	/**
	 * Clean the lines and add them up.
	 *
	 * @param array  $totals   { lines, errors }.
	 * @param string $currency ISO 4217 code.
	 * @return array{lines: array, errors: array, subtotal_cents: int, total_cents: int, currency: string}
	 */
	public static function finish( array $totals, string $currency ): array {
		$lines    = array();
		$subtotal = 0;
		$total    = 0;
		foreach ( (array) ( $totals['lines'] ?? array() ) as $line ) {
			if ( ! is_array( $line ) ) {
				continue;
			}
			$kind     = in_array( $line['kind'] ?? '', self::KINDS, true ) ? (string) $line['kind'] : 'item';
			$cents    = (int) ( $line['cents'] ?? 0 );
			$included = 'tax' === $kind && ! empty( $line['included'] );
			if ( 'item' === $kind ) {
				$subtotal += $cents;
			}
			if ( ! $included ) {
				$total += $cents;
			}
			$lines[] = array(
				'key'      => sanitize_key( (string) ( $line['key'] ?? $kind ) ),
				'kind'     => $kind,
				'label'    => (string) ( $line['label'] ?? '' ),
				'cents'    => $cents,
				'amount'   => ( $cents < 0 ? '-' : '' ) . Money::format( abs( $cents ), $currency ),
				'included' => $included,
				'meta'     => isset( $line['meta'] ) && is_array( $line['meta'] ) ? $line['meta'] : array(),
			);
		}
		$total = max( 0, $total );
		return array(
			'lines'          => $lines,
			'errors'         => array_map( 'strval', (array) ( $totals['errors'] ?? array() ) ),
			'subtotal_cents' => $subtotal,
			'subtotal'       => Money::format( $subtotal, $currency ),
			'total_cents'    => $total,
			'total'          => Money::format( $total, $currency ),
			'currency'       => $currency,
		);
	}

	/**
	 * Lines other than what was booked: fees, discounts, taxes and credits.
	 *
	 * @param array $totals From quote() or for_booking().
	 * @return array
	 */
	public static function adjustments( array $totals ): array {
		return array_values(
			array_filter(
				(array) ( $totals['lines'] ?? array() ),
				static function ( $line ): bool {
					return 'item' !== ( $line['kind'] ?? 'item' );
				}
			)
		);
	}

	/**
	 * Lines in the short form of the bookalia_booking_adjusted action: key, label, cents.
	 * Tax inside the prices is left out, because it does not change the total.
	 *
	 * @param array $totals From quote().
	 * @return array<int, array{key: string, label: string, cents: int}>
	 */
	public static function short_lines( array $totals ): array {
		$out = array();
		foreach ( self::adjustments( $totals ) as $line ) {
			if ( empty( $line['included'] ) ) {
				$out[] = array(
					'key'   => $line['key'],
					'label' => $line['label'],
					'cents' => (int) $line['cents'],
				);
			}
		}
		return $out;
	}

	/**
	 * The lines as plain text, one per line, for emails.
	 *
	 * @param array $totals From for_booking().
	 * @return string
	 */
	public static function text( array $totals ): string {
		$rows = array();
		foreach ( (array) $totals['lines'] as $line ) {
			$rows[] = $line['label'] . ': ' . $line['amount'];
		}
		$rows[] = __( 'Total', 'bookalia' ) . ': ' . $totals['total'];
		return implode( "\n", $rows );
	}

	/**
	 * Fill in missing context keys.
	 *
	 * @param array $ctx Context.
	 * @return array
	 */
	private static function context( array $ctx ): array {
		return array_merge(
			array(
				'service'     => null,
				'extras'      => array(),
				'add_cents'   => 0,
				'staff_id'    => 0,
				'people'      => 1,
				'customer_id' => 0,
				'email'       => '',
				'location_id' => 0,
				'start_utc'   => '',
				'currency'    => 'USD',
				'source'      => 'admin',
				'public'      => false,
				'booking_id'  => 0,
				'in'          => array(),
			),
			$ctx
		);
	}

	/**
	 * An extra's id, from a booking or from BookingService.
	 *
	 * @param array $x Extra.
	 * @return int
	 */
	private static function extra_id( $x ): int {
		return (int) ( $x['extra_id'] ?? $x['id'] ?? 0 );
	}

	/**
	 * Extra names by id.
	 *
	 * @param array $ids Extra ids.
	 * @return array<int, string>
	 */
	private static function extra_names( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, small live read.
			$wpdb->prepare( 'SELECT id, name FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( Schema::table( 'service_extras' ) ), $ids ) ), // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- Placeholders built from the id count.
			ARRAY_A
		);
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row['id'] ] = (string) $row['name'];
		}
		return $out;
	}
}
