<?php
/**
 * The spreadsheet file types Bookalia can read and write for import and export.
 *
 * @package Bookalia
 */

namespace Bookalia\Files;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * CSV is built in. Add-ons can add more formats with the
 * bookalia_file_formats filter.
 *
 * Each format is ext => array(
 *     'label' => 'CSV',
 *     'mime'  => 'text/csv; charset=utf-8',
 *     'read'  => callable( string $path, int $max_rows, int $max_cols ): array,
 *     'write' => callable( array $rows, string $title ): string,
 *     'check' => callable( string $tmp_path ): ?WP_Error, // Is this upload really this type?
 * )
 */
final class Formats {

	/**
	 * Every format, CSV first.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		$formats = array(
			'csv' => array(
				'label' => 'CSV',
				'mime'  => 'text/csv; charset=utf-8',
				'read'  => array( Csv::class, 'read' ),
				'write' => static function ( array $rows ): string {
					return Csv::write( $rows );
				},
				'check' => static function ( string $path ): ?WP_Error {
					return PrivateUploads::looks_like_text( $path ) ? null : PrivateUploads::wrong_type();
				},
			),
		);

		/**
		 * Filter the import and export file types. Add-ons can add more.
		 *
		 * @param array<string, array> $formats Ext => format.
		 */
		$more = apply_filters( 'bookalia_file_formats', $formats );
		$out  = array();
		foreach ( is_array( $more ) ? $more : $formats as $ext => $format ) {
			if ( is_array( $format ) && isset( $format['read'], $format['write'] ) && is_callable( $format['read'] ) && is_callable( $format['write'] ) ) {
				$out[ (string) $ext ] = $format;
			}
		}
		return $out ? $out : $formats;
	}

	/**
	 * File extensions, like array( 'csv' ).
	 *
	 * @return string[]
	 */
	public static function exts(): array {
		return array_keys( self::all() );
	}

	/**
	 * The format to pick first: the last one added (one an add-on brought), else CSV.
	 *
	 * @return string
	 */
	public static function preferred(): string {
		$exts = self::exts();
		return (string) end( $exts );
	}

	/**
	 * Labels for the screens: ext => label.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array_map(
			static function ( array $format ): string {
				return (string) ( $format['label'] ?? '' );
			},
			self::all()
		);
	}

	/**
	 * One format, or null.
	 *
	 * @param string $ext Extension.
	 * @return array|null
	 */
	public static function get( string $ext ): ?array {
		$all = self::all();
		return $all[ $ext ] ?? null;
	}

	/**
	 * Read rows from a file.
	 *
	 * @param string $path     File.
	 * @param string $ext      Extension.
	 * @param int    $max_rows Most rows.
	 * @param int    $max_cols Most columns.
	 * @return array
	 * @throws \RuntimeException When the type is unknown.
	 */
	public static function read( string $path, string $ext, int $max_rows, int $max_cols ): array {
		$format = self::get( $ext );
		if ( ! $format ) {
			throw new \RuntimeException( 'Unknown file type.' );
		}
		return (array) call_user_func( $format['read'], $path, $max_rows, $max_cols );
	}

	/**
	 * Write rows to file bytes.
	 *
	 * @param array  $rows  Rows.
	 * @param string $ext   Extension.
	 * @param string $title Sheet name.
	 * @return string
	 */
	public static function write( array $rows, string $ext, string $title ): string {
		$format = self::get( $ext );
		$format = $format ? $format : self::all()['csv'];
		return (string) call_user_func( $format['write'], $rows, $title );
	}

	/**
	 * Check that an uploaded file really is its type.
	 *
	 * @param string $path Temp file.
	 * @param string $ext  Extension.
	 * @return WP_Error|null
	 */
	public static function check( string $path, string $ext ): ?WP_Error {
		$format = self::get( $ext );
		if ( ! $format ) {
			return PrivateUploads::wrong_type();
		}
		if ( empty( $format['check'] ) || ! is_callable( $format['check'] ) ) {
			return null;
		}
		$result = call_user_func( $format['check'], $path );
		return $result instanceof WP_Error ? $result : null;
	}

	/**
	 * The content type of a download.
	 *
	 * @param string $ext Extension.
	 * @return string
	 */
	public static function mime( string $ext ): string {
		$format = self::get( $ext );
		return $format && ! empty( $format['mime'] ) ? (string) $format['mime'] : 'application/octet-stream';
	}
}
