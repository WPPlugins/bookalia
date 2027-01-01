<?php
/**
 * Builds the customer download and the import template.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers\Export;

use Bookalia\Files\Formats;

defined( 'ABSPATH' ) || exit;

/**
 * The first columns match the import template, so a download can be
 * imported again. Notes and the allergy and health note are only in the
 * file when the person asks for them.
 */
final class CustomerExport {

	/**
	 * Column headings of the import template.
	 *
	 * @return string[]
	 */
	public static function template_head(): array {
		return array(
			__( 'First name', 'bookalia' ),
			__( 'Last name', 'bookalia' ),
			__( 'Email', 'bookalia' ),
			__( 'Mobile', 'bookalia' ),
			__( 'Birthday', 'bookalia' ),
			__( 'Group', 'bookalia' ),
			__( 'Note', 'bookalia' ),
		);
	}

	/**
	 * Rows for the download, heading first.
	 *
	 * @param array  $customers Items from CustomerRepository::export_rows().
	 * @param bool   $with_notes Add the note and the allergy and health note.
	 * @param string $currency  Currency code for the Spent heading.
	 * @return array<int, string[]>
	 */
	public static function rows( array $customers, bool $with_notes, string $currency ): array {
		$head = array(
			__( 'First name', 'bookalia' ),
			__( 'Last name', 'bookalia' ),
			__( 'Email', 'bookalia' ),
			__( 'Mobile', 'bookalia' ),
			__( 'Birthday', 'bookalia' ),
			__( 'Group', 'bookalia' ),
		);
		if ( $with_notes ) {
			$head[] = __( 'Note', 'bookalia' );
			$head[] = __( 'Allergies and health', 'bookalia' );
		}
		$head[] = __( 'Gets offers', 'bookalia' );
		$head[] = __( 'Visits', 'bookalia' );
		$head[] = __( 'No-shows', 'bookalia' );
		/* translators: %s: currency code, like USD. */
		$head[] = sprintf( __( 'Spent (%s)', 'bookalia' ), $currency );
		$head[] = __( 'Customer since', 'bookalia' );
		$head[] = __( 'Last visit', 'bookalia' );
		$head[] = __( 'Tags', 'bookalia' );
		$head[] = __( 'Address', 'bookalia' );

		$rows = array( $head );
		foreach ( $customers as $c ) {
			$row = array( $c['first_name'], $c['last_name'], $c['email'], $c['mobile'], $c['birthday'], $c['group'] );
			if ( $with_notes ) {
				$row[] = $c['note'];
				$row[] = $c['health_note'] ?? '';
			}
			$row[]  = $c['marketing_ok'] ? __( 'Yes', 'bookalia' ) : __( 'No', 'bookalia' );
			$row[]  = (string) $c['visits'];
			$row[]  = (string) $c['no_shows'];
			$row[]  = \Bookalia\Services\Money::to_plain( (int) $c['spent_cents'], \Bookalia\Bookings\BookingService::currency() );
			$row[]  = self::local_date( (string) $c['created_at'] );
			$row[]  = self::local_date( (string) $c['last_visit'] );
			$row[]  = implode( ', ', (array) ( $c['tags'] ?? array() ) );
			$row[]  = (string) ( $c['address'] ?? '' );
			$rows[] = array_map( 'strval', $row );
		}
		return $rows;
	}

	/**
	 * File bytes for rows.
	 *
	 * @param array<int, string[]> $rows   Rows, heading first.
	 * @param string               $format File type, like "csv".
	 * @return string
	 */
	public static function file( array $rows, string $format ): string {
		return Formats::write( $rows, $format, __( 'Customers', 'bookalia' ) );
	}

	/**
	 * A UTC time as the site's local date, or "".
	 *
	 * @param string $utc "Y-m-d H:i:s" in UTC.
	 * @return string
	 */
	private static function local_date( string $utc ): string {
		$time = '' !== $utc ? strtotime( $utc . ' UTC' ) : false;
		return $time ? wp_date( 'Y-m-d', $time, \Bookalia\Availability\AvailabilityLoader::timezone( '' ) ) : '';
	}
}
