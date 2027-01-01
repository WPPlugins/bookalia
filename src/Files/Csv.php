<?php
/**
 * Reads and writes CSV files safely.
 *
 * @package Bookalia
 */

namespace Bookalia\Files;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Streams in memory and on a private temp file, not plugin or theme files.

/**
 * CSV with a UTF-8 BOM so Excel opens accents right, and with formula
 * injection escaped: a cell that starts with = + - @ tab or return gets a '
 * in front, so spreadsheet apps show it as text and never run it.
 */
final class Csv {

	/**
	 * First characters that make spreadsheet apps treat a cell as a formula.
	 */
	public const FORMULA_STARTS = array( '=', '+', '-', '@', "\t", "\r" );

	/**
	 * Make a cell safe to open in a spreadsheet app.
	 *
	 * @param mixed $value Cell value.
	 * @return string
	 */
	public static function escape_cell( $value ): string {
		$text = is_scalar( $value ) ? (string) $value : '';
		if ( '' !== $text && in_array( $text[0], self::FORMULA_STARTS, true ) ) {
			return "'" . $text;
		}
		return $text;
	}

	/**
	 * Undo escape_cell() for a cell read back from a file Bookalia made.
	 *
	 * @param string $text Cell text.
	 * @return string
	 */
	public static function unescape_cell( string $text ): string {
		if ( strlen( $text ) > 1 && "'" === $text[0] && in_array( $text[1], self::FORMULA_STARTS, true ) ) {
			return substr( $text, 1 );
		}
		return $text;
	}

	/**
	 * Build a CSV file.
	 *
	 * @param array<int, array> $rows      Rows of cells. The first row is the heading.
	 * @param string            $separator Comma, semicolon or tab. Empty uses Settings, Lists and downloads.
	 * @return string
	 */
	public static function write( array $rows, string $separator = '' ): string {
		$separator = '' !== $separator ? $separator : self::separator();
		$out       = fopen( 'php://temp', 'r+' );
		fwrite( $out, "\xEF\xBB\xBF" );
		foreach ( $rows as $row ) {
			fputcsv( $out, array_map( array( self::class, 'escape_cell' ), array_values( (array) $row ) ), $separator, '"', '' );
		}
		rewind( $out );
		$csv = (string) stream_get_contents( $out );
		fclose( $out );
		return $csv;
	}

	/**
	 * The separator from Settings, Lists and downloads.
	 *
	 * @return string
	 */
	public static function separator(): string {
		return function_exists( 'did_action' ) && did_action( 'plugins_loaded' ) ? \Bookalia\Options\ListPrefs::csv_separator() : ',';
	}

	/**
	 * Read a CSV file into rows of text.
	 *
	 * Finds the separator (comma, semicolon or tab) from the first line,
	 * removes a BOM and turns old Windows text into UTF-8.
	 *
	 * @param string $path     File path.
	 * @param int    $max_rows Most rows to read, heading included.
	 * @param int    $max_cols Most columns to keep.
	 * @return array<int, string[]>
	 */
	public static function read( string $path, int $max_rows, int $max_cols ): array {
		$text = (string) file_get_contents( $path );
		if ( str_starts_with( $text, "\xEF\xBB\xBF" ) ) {
			$text = substr( $text, 3 );
		} elseif ( ! mb_check_encoding( $text, 'UTF-8' ) ) {
			$text = (string) mb_convert_encoding( $text, 'UTF-8', 'Windows-1252' );
		}

		$first_line = strtok( $text, "\r\n" );
		$delimiter  = self::delimiter( false === $first_line ? '' : $first_line );

		$in = fopen( 'php://temp', 'r+' );
		fwrite( $in, $text );
		rewind( $in );
		$rows = array();
		$read = 0;
		while ( $read < $max_rows ) {
			$cells = fgetcsv( $in, 0, $delimiter, '"', '' );
			if ( false === $cells ) {
				break;
			}
			if ( array( null ) === $cells ) {
				continue;
			}
			++$read;
			$rows[] = array_map(
				static function ( $cell ): string {
					return self::unescape_cell( trim( (string) $cell ) );
				},
				array_slice( $cells, 0, $max_cols )
			);
		}
		fclose( $in );
		return $rows;
	}

	/**
	 * The separator used most in a line, outside quotes.
	 *
	 * @param string $line First line of the file.
	 * @return string
	 */
	public static function delimiter( string $line ): string {
		$line = (string) preg_replace( '/"[^"]*"/', '', $line );
		$best = ',';
		$most = 0;
		foreach ( array( ',', ';', "\t" ) as $candidate ) {
			$count = substr_count( $line, $candidate );
			if ( $count > $most ) {
				$best = $candidate;
				$most = $count;
			}
		}
		return $best;
	}
}
