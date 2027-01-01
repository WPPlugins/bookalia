<?php
/**
 * The PDF look for downloads: a clean report with the business logo and a styled table.
 *
 * @package Bookalia
 */

namespace Bookalia\Export;

use Bookalia\Admin\Appearance;
use Bookalia\Invoices\Invoice;
use Bookalia\Services\Money;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * A4, landscape when there are more than five columns. The heading row repeats on every page,
 * money is lined up on the end side with a totals row, and every page has a footer with its
 * number. DejaVu Sans covers most scripts, and Arabic is joined by Invoice::render().
 */
final class Pdf {

	/**
	 * PDF bytes.
	 *
	 * @param array   $set     Dataset.
	 * @param array[] $columns Columns.
	 * @param array   $table   From Exporter::table().
	 * @param array   $notes   Filter lines, like "Status: Confirmed".
	 * @return string|WP_Error
	 */
	public static function make( array $set, array $columns, array $table, array $notes = array() ) {
		$wide = count( $columns ) > 5;
		return Invoice::render( self::html( $set, $columns, $table, $notes ), 'A4', 'bookalia-export', $wide ? 'landscape' : 'portrait', self::css( count( $columns ) ) );
	}

	/**
	 * The page styles. The PDF library (dompdf) reads them straight from Invoice::render(),
	 * so no style tag is needed in the page.
	 *
	 * @param int $column_count Number of columns.
	 * @return string
	 */
	public static function css( int $column_count ): string {
		$rtl    = \Bookalia\I18n\Languages::is_rtl();
		$start  = $rtl ? 'right' : 'left';
		$end    = $rtl ? 'left' : 'right';
		$look   = class_exists( Appearance::class ) ? Appearance::get() : array( 'shades' => array() );
		$accent = (string) ( $look['shades']['accent'] ?? \Bookalia\Admin\Appearance::DEFAULT_ACCENT );
		$on     = (string) ( $look['shades']['on'] ?? '#FFFFFF' );
		$soft   = self::tint( $accent );
		$small  = $column_count > 9 ? '7pt' : ( $column_count > 6 ? '7.8pt' : '8.6pt' );
		/* translators: 1: this page number, 2: number of pages. Keep the two codes. */
		$page_of = esc_html__( 'Page {page} of {pages}', 'bookalia' );
		$page_of = str_replace( array( '{page}', '{pages}' ), array( '" counter(page) "', '" counter(pages) "' ), $page_of );
		return '
			@page { margin: 22mm 12mm 16mm 12mm; }
			body { font-family: "DejaVu Sans", sans-serif; font-size: ' . $small . '; color: #17162B; line-height: 1.35; text-align: ' . $start . '; }
			.top { position: fixed; top: -16mm; left: 0; right: 0; height: 12mm; border-bottom: 0.8pt solid #E4E3EC; }
			.top td { vertical-align: middle; font-size: 8pt; color: #5F5E73; }
			.top .b { font-size: 10.5pt; font-weight: bold; color: #17162B; }
			.top img { height: 9mm; max-width: 40mm; }
			.bottom { position: fixed; bottom: -11mm; left: 0; right: 0; height: 7mm; border-top: 0.8pt solid #E4E3EC; font-size: 7.5pt; color: #8A899C; padding-top: 2mm; }
			.bottom .pg:after { content: "' . $page_of . '"; }
			.hero { margin: 0 0 4mm 0; }
			h1 { font-size: 17pt; margin: 0 0 1mm 0; color: #17162B; }
			.meta { font-size: 8.5pt; color: #5F5E73; }
			.pill { display: inline-block; background: ' . $soft . '; color: ' . $accent . '; border-radius: 8pt; padding: 1pt 6pt; font-weight: bold; font-size: 8pt; }
			.f { margin-top: 2mm; font-size: 8pt; color: #5F5E73; }
			.cap { margin: 2mm 0 3mm 0; padding: 2mm 3mm; background: #FFF6E5; color: #7A4B00; border-radius: 3pt; font-size: 8pt; }
			table.d { width: 100%; border-collapse: collapse; }
			table.d thead { display: table-header-group; }
			table.d tfoot { display: table-row-group; }
			table.d tr { page-break-inside: avoid; }
			table.d th { background: ' . $accent . '; color: ' . $on . '; font-weight: bold; font-size: 0.95em; padding: 2.4mm 2mm; }
			table.d td { padding: 2mm; border-bottom: 0.5pt solid #ECEBF2; vertical-align: top; word-wrap: break-word; }
			table.d tr.z td { background: #F7F7FB; }
			table.d tr.t td { font-weight: bold; border-top: 1.2pt solid #17162B; border-bottom: 0; background: ' . $soft . '; }
			.s { text-align: ' . $start . '; }
			.e { text-align: ' . $end . '; white-space: nowrap; }
			.none { text-align: center; color: #5F5E73; padding: 8mm; }
';
	}

	/**
	 * The page.
	 *
	 * @param array   $set     Dataset.
	 * @param array[] $columns Columns.
	 * @param array   $table   From Exporter::table().
	 * @param array   $notes   Filter lines.
	 * @return string
	 */
	public static function html( array $set, array $columns, array $table, array $notes = array() ): string {
		$rtl   = \Bookalia\I18n\Languages::is_rtl();
		$name  = Exporter::business_name();
		$rows  = (array) $table['rows'];
		$shown = count( $rows );
		$found = (int) $table['found'];

		// Heading row.
		$head = '';
		foreach ( $columns as $col ) {
			$head .= '<th class="' . ( self::is_end( $col ) ? 'e' : 's' ) . '">' . esc_html( (string) $col['label'] ) . '</th>';
		}

		// Body rows.
		$body = '';
		foreach ( $rows as $i => $row ) {
			$body .= '<tr' . ( $i % 2 ? ' class="z"' : '' ) . '>';
			foreach ( $columns as $c => $col ) {
				$body .= '<td class="' . ( self::is_end( $col ) ? 'e' : 's' ) . '">' . esc_html( (string) ( $row[ $c ] ?? '' ) ) . '</td>';
			}
			$body .= '</tr>';
		}
		if ( ! $rows ) {
			$body = '<tr><td class="none" colspan="' . count( $columns ) . '">' . esc_html__( 'Nothing matches these filters.', 'bookalia' ) . '</td></tr>';
		}

		// Totals for money columns, one line per currency.
		$sums = array();
		foreach ( (array) $table['cents'] as $money ) {
			foreach ( $money as $c => $pair ) {
				$sums[ $c ][ $pair[1] ] = ( $sums[ $c ][ $pair[1] ] ?? 0 ) + (int) $pair[0];
			}
		}
		$foot = '';
		if ( $sums && $rows ) {
			$foot = '<tfoot><tr class="t">';
			foreach ( $columns as $c => $col ) {
				if ( isset( $sums[ $c ] ) ) {
					$parts = array();
					foreach ( $sums[ $c ] as $code => $cents ) {
						$parts[] = esc_html( Money::format( (int) $cents, (string) $code ) );
					}
					$foot .= '<td class="e">' . implode( '<br>', $parts ) . '</td>';
				} else {
					$foot .= '<td class="s">' . ( 0 === $c ? esc_html__( 'Total', 'bookalia' ) : '' ) . '</td>';
				}
			}
			$foot .= '</tr></tfoot>';
		}

		$look  = class_exists( Appearance::class ) ? Appearance::get() : array();
		$logo  = self::logo( (int) ( $look['logo_id'] ?? 0 ) );
		$title = sprintf(
			/* translators: %s: what is downloaded, like Customers. */
			__( '%s report', 'bookalia' ),
			(string) $set['label']
		);
		$made = sprintf(
			/* translators: %s: date and time. */
			__( 'Made on %s', 'bookalia' ),
			wp_date( get_option( 'date_format', 'Y-m-d' ) . ' ' . get_option( 'time_format', 'H:i' ), null, \Bookalia\Availability\AvailabilityLoader::timezone( '' ) )
		);
		$count = sprintf(
			/* translators: 1: a number, 2: what is counted, like customers. */
			__( '%1$s %2$s', 'bookalia' ),
			number_format_i18n( $shown ),
			(string) $set['noun']
		);
		$cap = '';
		if ( $found > $shown ) {
			$cap = '<div class="cap">' . esc_html(
				sprintf(
					/* translators: 1: rows in this file, 2: rows that match. */
					__( 'This PDF shows the first %1$s of %2$s rows. Download CSV to get them all.', 'bookalia' ),
					number_format_i18n( $shown ),
					number_format_i18n( $found )
				)
			) . '</div>';
		}
		$filters = $notes ? '<div class="f">' . esc_html( implode( '  ·  ', array_map( 'strval', $notes ) ) ) . '</div>' : '';

		// The styles go to the PDF library apart, see css().
		return '<!doctype html><html' . ( $rtl ? ' dir="rtl"' : '' ) . '><head><meta charset="utf-8"></head><body>
			<div class="top"><table width="100%"><tr>' . self::row(
			$rtl,
			array(
				'<td class="s">' . ( '' !== $logo ? $logo : '<span class="b">' . esc_html( $name ) . '</span>' ) . '</td>',
				'<td class="e">' . ( '' !== $logo ? '<span class="b">' . esc_html( $name ) . '</span><br>' : '' ) . esc_html( $made ) . '</td>',
			)
		) . '</tr></table></div>
			<div class="bottom"><table width="100%"><tr>' . self::row(
			$rtl,
			array(
				'<td class="s">' . esc_html( $name . ' · ' . $title ) . '</td>',
				'<td class="e"><span class="pg"></span></td>',
			)
		) . '</tr></table></div>
			<div class="hero"><h1>' . esc_html( $title ) . '</h1>
				<div class="meta"><span class="pill">' . esc_html( $count ) . '</span>  ' . esc_html( $made ) . '</div>' . $filters . '</div>' . $cap . '
			<table class="d"><thead><tr>' . $head . '</tr></thead>' . $foot . '<tbody>' . $body . '</tbody></table>
		</body></html>';
	}

	/**
	 * Whether a column sits on the end side (numbers and money).
	 *
	 * @param array $col Column.
	 * @return bool
	 */
	private static function is_end( array $col ): bool {
		return in_array( (string) $col['type'], array( 'money', 'number' ), true );
	}

	/**
	 * Cells in reading order. Dompdf lays tables out left to right, so right-to-left pages flip them.
	 *
	 * @param bool     $rtl   Right to left.
	 * @param string[] $cells Cells.
	 * @return string
	 */
	private static function row( bool $rtl, array $cells ): string {
		return implode( '', $rtl ? array_reverse( $cells ) : $cells );
	}

	/**
	 * A pale tint of the accent for the count pill and totals row.
	 *
	 * @param string $hex Accent.
	 * @return string
	 */
	private static function tint( string $hex ): string {
		$hex = ltrim( $hex, '#' );
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			return '#EEEBFF';
		}
		$out = '#';
		foreach ( str_split( $hex, 2 ) as $part ) {
			$out .= str_pad( dechex( (int) round( hexdec( $part ) * 0.12 + 255 * 0.88 ) ), 2, '0', STR_PAD_LEFT );
		}
		return $out;
	}

	/**
	 * The admin logo as an image placed inside the file (the PDF never loads remote files).
	 *
	 * @param int $id Attachment id.
	 * @return string
	 */
	private static function logo( int $id ): string {
		if ( ! $id ) {
			return '';
		}
		$file = (string) get_attached_file( $id );
		$type = (string) get_post_mime_type( $id );
		if ( '' === $file || ! is_readable( $file ) || ! in_array( $type, array( 'image/png', 'image/jpeg', 'image/gif' ), true ) || filesize( $file ) > 600000 ) {
			return '';
		}
		$bytes = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local upload.
		return '<img alt="" src="data:' . esc_attr( $type ) . ';base64,' . base64_encode( $bytes ) . '">'; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image placed inside the PDF.
	}
}
