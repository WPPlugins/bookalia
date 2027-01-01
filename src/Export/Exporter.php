<?php
/**
 * Turns a dataset, the chosen fields and the screen filters into a CSV or PDF file.
 *
 * @package Bookalia
 */

namespace Bookalia\Export;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Files\Csv;
use Bookalia\Files\Formats;
use Bookalia\Services\Money;
use DateTimeImmutable;
use DateTimeZone;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Columns follow the order of the chosen fields. Money is kept in cents until it is written,
 * then shown with the site's currency format. Dates use the site's date format and time zone.
 */
final class Exporter {

	/**
	 * Rows read per page.
	 */
	public const PAGE = 100;

	/**
	 * Most rows in one CSV file.
	 */
	public const MAX_ROWS = 50000;

	/**
	 * Most rows in one PDF file. Use CSV for more.
	 */
	public const MAX_PDF_ROWS = 2000;

	/**
	 * The chosen fields, in the chosen order. Unknown ids are dropped. No choice uses the defaults.
	 *
	 * @param array    $set Dataset.
	 * @param string[] $ids Field ids.
	 * @return array[]
	 */
	public static function columns( array $set, array $ids ): array {
		$by_id = array();
		foreach ( $set['fields'] as $field ) {
			$by_id[ (string) $field['id'] ] = $field;
		}
		$out = array();
		foreach ( $ids as $id ) {
			$id = (string) $id;
			if ( isset( $by_id[ $id ] ) && ! isset( $out[ $id ] ) ) {
				$out[ $id ] = $by_id[ $id ];
			}
		}
		if ( ! $out ) {
			foreach ( $set['fields'] as $field ) {
				if ( ! empty( $field['default'] ) ) {
					$out[ (string) $field['id'] ] = $field;
				}
			}
		}
		return array_values( $out );
	}

	/**
	 * Clean filters from the screen: scalar values only, with the dialog's date range added.
	 *
	 * @param array  $set     Dataset.
	 * @param array  $filters Raw filters.
	 * @param string $from    Y-m-d or empty.
	 * @param string $to      Y-m-d or empty.
	 * @return array
	 */
	public static function filters( array $set, array $filters, string $from = '', string $to = '' ): array {
		$clean = array();
		foreach ( $filters as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key || in_array( $key, array( 'page', 'per_page', 'stamp', '_wpnonce' ), true ) ) {
				continue;
			}
			if ( is_bool( $value ) ) {
				$value = $value ? 1 : 0;
			}
			if ( is_scalar( $value ) ) {
				$clean[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		if ( isset( $set['range'] ) && is_callable( $set['range'] ) && self::is_day( $from ) && self::is_day( $to ) && $from <= $to ) {
			$clean = (array) call_user_func( $set['range'], $clean, $from, $to );
		}
		return $clean;
	}

	/**
	 * How many rows match.
	 *
	 * @param array $set     Dataset.
	 * @param array $filters Clean filters.
	 * @return int
	 */
	public static function count( array $set, array $filters ): int {
		$page = (array) call_user_func( $set['rows'], $filters, 1, 1 );
		return max( 0, (int) ( $page['found'] ?? 0 ) );
	}

	/**
	 * Every matching row as written cells, read page by page.
	 *
	 * @param array   $set     Dataset.
	 * @param array[] $columns Columns from columns().
	 * @param array   $filters Clean filters.
	 * @param int     $limit   Most rows.
	 * @return array{rows: array<int, array>, cents: array<int, array>, raw: array<int, array>, found: int}
	 *         rows: text for people; raw: typed values for spreadsheets (cents, numbers, local
	 *         "Y-m-d" or "Y-m-d H:i:s" dates, else text); cents: column => array( cents, currency ).
	 */
	public static function table( array $set, array $columns, array $filters, int $limit ): array {
		$rows  = array();
		$cents = array();
		$typed = array();
		$found = 0;
		$page  = 1;
		$seen  = 0;
		$done  = false;
		while ( ! $done ) {
			$chunk = (array) call_user_func( $set['rows'], $filters, $page, self::PAGE );
			$items = (array) ( $chunk['items'] ?? array() );
			$seen += count( $items );
			$found = max( $found, (int) ( $chunk['found'] ?? 0 ) );
			foreach ( $items as $item ) {
				if ( count( $rows ) >= $limit ) {
					break;
				}
				$item  = (array) $item;
				$row   = array();
				$money = array();
				$vals  = array();
				foreach ( $columns as $i => $col ) {
					$raw = self::raw( $col, $item );
					if ( 'money' === $col['type'] ) {
						$code        = self::currency( $col, $item );
						$empty       = '' === (string) $raw;
						$money[ $i ] = array( (int) $raw, $code );
						$row[]       = $empty ? '' : Money::format( (int) $raw, $code );
						$vals[]      = $empty ? '' : (int) $raw;
					} else {
						$text   = self::cell( (string) $col['type'], $raw );
						$row[]  = $text;
						$vals[] = self::typed( (string) $col['type'], $raw, $text );
					}
				}
				$rows[]  = $row;
				$cents[] = $money;
				$typed[] = $vals;
			}
			// Some lists keep their own page size, so stop on an empty page or once every row was read.
			$done = ! $items || $seen >= $found || count( $rows ) >= $limit || $page >= 1000;
			++$page;
		}
		return array(
			'rows'  => $rows,
			'cents' => $cents,
			'raw'   => $typed,
			'found' => max( $found, count( $rows ) ),
		);
	}

	/**
	 * Make the file.
	 *
	 * @param string   $id      Dataset id.
	 * @param array    $set     Dataset.
	 * @param string[] $fields  Field ids.
	 * @param array    $filters Clean filters.
	 * @param string   $format  csv, pdf, or another format from Formats (like xlsx).
	 * @param array    $notes   Filter lines for the PDF header.
	 * @return array{bytes: string, name: string, mime: string, rows: int, found: int}|WP_Error
	 */
	public static function make( string $id, array $set, array $fields, array $filters, string $format, array $notes = array() ) {
		$columns = self::columns( $set, $fields );
		if ( ! $columns ) {
			return new WP_Error( 'bookalia_export_fields', __( 'Pick at least one field.', 'bookalia' ), array( 'status' => 400 ) );
		}
		$formats = Formats::all();
		if ( 'pdf' !== $format && ! isset( $formats[ $format ] ) ) {
			$format = 'csv';
		}
		$table = self::table( $set, $columns, $filters, 'pdf' === $format ? self::MAX_PDF_ROWS : self::MAX_ROWS );
		$head  = array_map( static fn( $c ) => (string) $c['label'], $columns );
		$name  = self::file_name( $id, $set, $format );

		if ( 'pdf' === $format ) {
			$bytes = Pdf::make( $set, $columns, $table, $notes );
			if ( is_wp_error( $bytes ) ) {
				return $bytes;
			}
			$mime = 'application/pdf';
		} elseif ( 'csv' === $format ) {
			$bytes = Csv::write( array_merge( array( $head ), $table['rows'] ) );
			$mime  = 'text/csv; charset=utf-8';
		} elseif ( isset( $formats[ $format ]['report'] ) && is_callable( $formats[ $format ]['report'] ) ) {
			// A styled report with real numbers and dates (for example Excel).
			$bytes = (string) call_user_func( $formats[ $format ]['report'], $set, $columns, $table );
			$mime  = (string) $formats[ $format ]['mime'];
		} else {
			$bytes = (string) call_user_func( $formats[ $format ]['write'], array_merge( array( $head ), $table['rows'] ), (string) $set['label'] );
			$mime  = (string) $formats[ $format ]['mime'];
		}
		return array(
			'bytes' => (string) $bytes,
			'name'  => $name,
			'mime'  => $mime,
			'rows'  => count( $table['rows'] ),
			'found' => (int) $table['found'],
		);
	}

	/**
	 * File name like "kumo-head-spa-customers-2026-11-21.csv".
	 *
	 * @param string $id     Dataset id.
	 * @param array  $set    Dataset.
	 * @param string $format Extension.
	 * @return string
	 */
	public static function file_name( string $id, array $set, string $format ): string {
		$business = sanitize_title( self::business_name() );
		$business = '' !== $business ? $business : 'bookalia';
		$what     = sanitize_title( (string) $set['label'] );
		$what     = '' !== $what ? $what : sanitize_key( $id );
		return substr( $business, 0, 40 ) . '-' . substr( $what, 0, 40 ) . '-' . wp_date( 'Y-m-d', null, \Bookalia\Availability\AvailabilityLoader::timezone( '' ) ) . '.' . sanitize_key( $format );
	}

	/**
	 * The business name from Settings, else the site name.
	 *
	 * @return string
	 */
	public static function business_name(): string {
		$name = '';
		if ( class_exists( \Bookalia\Core\Plugin::class ) ) {
			$name = (string) \Bookalia\Core\Plugin::instance()->settings()->get( 'general', 'business_name' );
		}
		return '' !== trim( $name ) ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * A field's value in an item, before it is written.
	 *
	 * @param array $col  Column.
	 * @param array $item Item.
	 * @return mixed
	 */
	public static function raw( array $col, array $item ) {
		$value = $col['value'] ?? $col['id'];
		if ( is_callable( $value ) && ! is_string( $value ) ) {
			return call_user_func( $value, $item );
		}
		$value = (string) $value;
		if ( array_key_exists( $value, $item ) ) {
			return $item[ $value ];
		}
		// A path like "customer.name".
		$at = $item;
		foreach ( explode( '.', $value ) as $part ) {
			if ( ! is_array( $at ) || ! array_key_exists( $part, $at ) ) {
				return '';
			}
			$at = $at[ $part ];
		}
		return $at;
	}

	/**
	 * A written cell for people to read.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Value.
	 * @return string
	 */
	public static function cell( string $type, $value ): string {
		if ( null === $value ) {
			return '';
		}
		if ( 'bool' === $type ) {
			return $value && '0' !== $value ? __( 'Yes', 'bookalia' ) : __( 'No', 'bookalia' );
		}
		if ( 'list' === $type || is_array( $value ) ) {
			$list = is_array( $value ) ? $value : preg_split( '/\s*,\s*/', (string) $value );
			$list = array_map( static fn( $v ) => is_array( $v ) ? (string) ( $v['name'] ?? $v['label'] ?? '' ) : (string) $v, (array) $list );
			return implode( ', ', array_filter( $list, 'strlen' ) );
		}
		$text = trim( (string) $value );
		if ( '' === $text || '0000-00-00' === substr( $text, 0, 10 ) ) {
			return '';
		}
		if ( 'number' === $type ) {
			return is_numeric( $text ) ? number_format_i18n( (float) $text, ( floor( (float) $text ) === (float) $text ) ? 0 : 2 ) : $text;
		}
		if ( in_array( $type, array( 'date', 'datetime', 'utc' ), true ) ) {
			return self::when( $type, $text );
		}
		return wp_strip_all_tags( $text );
	}

	/**
	 * A typed value for spreadsheets: a number, a local date as "Y-m-d" or "Y-m-d H:i:s", else the text.
	 *
	 * @param string $type  Field type.
	 * @param mixed  $value Value.
	 * @param string $text  The text for people.
	 * @return mixed
	 */
	public static function typed( string $type, $value, string $text ) {
		$plain = is_scalar( $value ) ? trim( (string) $value ) : '';
		if ( 'number' === $type ) {
			return is_numeric( $plain ) ? (float) $plain : $text;
		}
		if ( ! in_array( $type, array( 'date', 'datetime', 'utc' ), true ) || '' === $plain || '0000-00-00' === substr( $plain, 0, 10 ) ) {
			return $text;
		}
		$zone = AvailabilityLoader::timezone( '' );
		try {
			$at = 'utc' === $type ? ( new DateTimeImmutable( $plain, new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone ) : new DateTimeImmutable( $plain, $zone );
		} catch ( \Exception $e ) {
			return $text;
		}
		return ( 'date' === $type || 10 === strlen( $plain ) ) ? $at->format( 'Y-m-d' ) : $at->format( 'Y-m-d H:i:s' );
	}

	/**
	 * A date in the site's format. "utc" values move to the business time zone.
	 *
	 * @param string $type date, datetime or utc.
	 * @param string $text Value.
	 * @return string
	 */
	private static function when( string $type, string $text ): string {
		$zone = AvailabilityLoader::timezone( '' );
		try {
			$at = 'utc' === $type ? ( new DateTimeImmutable( $text, new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone ) : new DateTimeImmutable( $text, $zone );
		} catch ( \Exception $e ) {
			return $text;
		}
		$date = (string) get_option( 'date_format', 'Y-m-d' );
		if ( 'date' === $type || ( 10 === strlen( $text ) ) ) {
			return wp_date( $date, $at->getTimestamp(), $zone );
		}
		return wp_date( $date . ' ' . (string) get_option( 'time_format', 'H:i' ), $at->getTimestamp(), $zone );
	}

	/**
	 * The currency code for a money column.
	 *
	 * @param array $col  Column.
	 * @param array $item Item.
	 * @return string
	 */
	private static function currency( array $col, array $item ): string {
		$from = $col['currency'] ?? 'currency';
		$code = is_callable( $from ) && ! is_string( $from ) ? (string) call_user_func( $from, $item ) : (string) ( $item[ (string) $from ] ?? '' );
		return preg_match( '/^[A-Za-z]{3}$/', $code ) ? strtoupper( $code ) : Datasets::currency();
	}

	/**
	 * Whether a value is a real Y-m-d day.
	 *
	 * @param string $day Value.
	 * @return bool
	 */
	public static function is_day( string $day ): bool {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $day );
		return $d && $d->format( 'Y-m-d' ) === $day;
	}
}
