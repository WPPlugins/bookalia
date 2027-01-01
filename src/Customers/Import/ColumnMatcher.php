<?php
/**
 * Guesses which Bookalia field each column of an import file holds.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers\Import;

defined( 'ABSPATH' ) || exit;

/**
 * Field keys: skip, first, last, full, email, phone, dob, group, note, health.
 */
final class ColumnMatcher {

	public const FIELDS = array( 'skip', 'first', 'last', 'full', 'email', 'phone', 'dob', 'group', 'note', 'health' );

	/**
	 * Field key => label people see in the "Match the columns" step.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			'skip'   => __( 'Do not import', 'bookalia' ),
			'first'  => __( 'First name', 'bookalia' ),
			'last'   => __( 'Last name', 'bookalia' ),
			'full'   => __( 'Full name', 'bookalia' ),
			'email'  => __( 'Email', 'bookalia' ),
			'phone'  => __( 'Mobile', 'bookalia' ),
			'dob'    => __( 'Birthday', 'bookalia' ),
			'group'  => __( 'Group', 'bookalia' ),
			'note'   => __( 'Note', 'bookalia' ),
			'health' => __( 'Allergies and health', 'bookalia' ),
		);
	}

	/**
	 * Best guess for one column heading.
	 *
	 * @param string $heading Column heading.
	 * @return string Field key.
	 */
	public static function guess( string $heading ): string {
		$h = strtolower( trim( $heading ) );
		if ( '' === $h || preg_match( '/since|visit|spent|points|offers|marketing|no.?shows?|created|joined/', $h ) ) {
			return 'skip';
		}
		$rules = array(
			'first'  => '/first|given|forename/',
			'last'   => '/last|surname|family/',
			'email'  => '/mail/',
			'phone'  => '/phone|mobile|cell|tel/',
			'dob'    => '/birth|dob/',
			'group'  => '/group|tag|type/',
			'health' => '/health|allerg|medical/',
			'note'   => '/note|comment/',
			'full'   => '/name|full|customer|client/',
		);
		foreach ( $rules as $field => $pattern ) {
			if ( preg_match( $pattern, $h ) ) {
				return $field;
			}
		}
		return 'skip';
	}

	/**
	 * Guess every column. A field goes to the first column that matches it,
	 * later columns with the same guess are skipped.
	 *
	 * @param string[] $headings Column headings.
	 * @return string[] Field key per column.
	 */
	public static function guess_all( array $headings ): array {
		$used = array();
		$map  = array();
		foreach ( array_values( $headings ) as $heading ) {
			$field = self::guess( (string) $heading );
			if ( 'skip' !== $field && isset( $used[ $field ] ) ) {
				$field = 'skip';
			}
			$used[ $field ] = true;
			$map[]          = $field;
		}
		return $map;
	}

	/**
	 * Clean a map sent by the browser to the number of columns.
	 *
	 * @param mixed $map     Raw map.
	 * @param int   $columns Number of columns.
	 * @return string[]
	 */
	public static function clean_map( $map, int $columns ): array {
		$map = array_values( (array) $map );
		$out = array();
		for ( $i = 0; $i < $columns; $i++ ) {
			$field = isset( $map[ $i ] ) && is_string( $map[ $i ] ) ? $map[ $i ] : 'skip';
			$out[] = in_array( $field, self::FIELDS, true ) ? $field : 'skip';
		}
		return $out;
	}

	/**
	 * What is missing from a map, in the design's words, or "".
	 *
	 * @param string[] $map Field key per column.
	 * @return string
	 */
	public static function map_error( array $map ): string {
		if ( ! in_array( 'first', $map, true ) && ! in_array( 'full', $map, true ) ) {
			return __( 'Match a column to First name or Full name', 'bookalia' );
		}
		if ( ! in_array( 'email', $map, true ) && ! in_array( 'phone', $map, true ) ) {
			return __( 'Match a column to Email or Mobile', 'bookalia' );
		}
		return '';
	}
}
