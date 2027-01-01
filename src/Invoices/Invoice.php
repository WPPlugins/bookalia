<?php
/**
 * The invoice as a PDF.
 *
 * @package Bookalia
 */

namespace Bookalia\Invoices;

use Bookalia\Services\Money;
use Bookalia\Vendor\Dompdf\Dompdf;
use Bookalia\Vendor\Dompdf\Options;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Remote files and PHP are off, and every value is escaped, so booking text can never
 * reach out to another server or run as code.
 */
final class Invoice {

	/**
	 * The invoice page. Words people see stay translatable.
	 *
	 * @param array $b    Booking.
	 * @param array $slip Slip details.
	 * @return string
	 */
	public static function html( array $b, array $slip ): string {
		$currency = (string) $b['currency'];
		$due      = max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] );
		$rows     = array();
		foreach ( $slip['lines'] as $line ) {
			$rows[] = array( '<td>' . esc_html( $line['name'] ) . ( '' !== $line['detail'] ? '<div class="m">' . esc_html( $line['detail'] ) . '</div>' : '' ) . '</td>', '<td class="r">' . (int) $line['qty'] . '</td>', '<td class="r">' . esc_html( $line['amount'] ) . '</td>' );
		}
		$sums   = array();
		$adjust = (array) ( $slip['totals']['lines'] ?? array() );
		if ( $adjust ) {
			$sums[] = array( '<td>' . esc_html__( 'Subtotal', 'bookalia' ) . '</td>', '<td class="r">' . esc_html( (string) $slip['totals']['subtotal'] ) . '</td>', '' );
			foreach ( $adjust as $line ) {
				$sums[] = array( '<td' . ( $line['included'] ? ' class="m"' : '' ) . '>' . esc_html( $line['label'] ) . '</td>', '<td class="r' . ( $line['included'] ? ' m' : '' ) . '">' . esc_html( $line['amount'] ) . '</td>', '' );
			}
		}
		$qr       = '' !== $slip['qr'] ? '<img class="qr" alt="" src="data:image/svg+xml;base64,' . base64_encode( $slip['qr'] ) . '">' : ''; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image placed inside the PDF.
		$contact  = array_filter( array( $slip['business']['address'], $slip['business']['phone'], $slip['business']['email'] ) );
		$customer = array_filter( array( (string) $b['customer'], (string) $b['email'], $slip['phone'] ) );
		$rtl      = \Bookalia\I18n\Languages::is_rtl();
		$row      = static fn( array $cells ): string => implode( '', $rtl ? array_reverse( $cells ) : $cells );
		$status   = 'cancelled' === $b['status'] ? __( 'Cancelled', 'bookalia' ) : ( $due ? __( 'Payment due at the visit', 'bookalia' ) : __( 'Paid in full', 'bookalia' ) );

		$items = '';
		foreach ( $rows as $cells ) {
			$items .= '<tr>' . $row( $cells ) . '</tr>';
		}
		$totals = '';
		foreach ( $sums as $cells ) {
			$totals .= '<tr>' . $row( array( $cells[0], $cells[1] ) ) . '</tr>';
		}
		$money   = static fn( string $label, int $cents, string $css = '' ): string => '<tr' . ( '' !== $css ? ' class="' . $css . '"' : '' ) . '>' . $row( array( '<td>' . esc_html( $label ) . '</td>', '<td class="r">' . esc_html( Money::format( $cents, $currency ) ) . '</td>' ) ) . '</tr>';
		$totals .= $money( __( 'Total', 'bookalia' ), (int) $b['total_cents'] ) . $money( __( 'Paid', 'bookalia' ), (int) $b['paid_cents'] ) . $money( __( 'Amount due', 'bookalia' ), $due, 'all' );
		$details = esc_html(
			/* translators: %s: date. */
			sprintf( __( 'Issued %s', 'bookalia' ), $slip['booked_on'] )
		) . '<br>' . esc_html(
			sprintf( /* translators: 1: business word for booking, 2: booking code. */ __( '%1$s %2$s', 'bookalia' ), bookalia_term( 'booking', 'singular', true ), (string) $b['code'] )
		) . '<br>' . esc_html( $status );

		// The styles go to the PDF library apart, see css().
		return '<!doctype html><html' . ( $rtl ? ' dir="rtl"' : '' ) . '><head><meta charset="utf-8"></head><body>
		<table class="top"><tr>' . $row(
			array(
				'<td><div class="biz">' . esc_html( $slip['business']['name'] ) . '</div><div class="m">' . esc_html( implode( ' · ', $contact ) ) . '</div></td>',
				'<td><h1>' . esc_html__( 'Invoice', 'bookalia' ) . '</h1><div class="no">' . esc_html( $slip['invoice'] ) . '</div></td>',
			)
		) . '</tr></table>
		<table class="meta"><tr>' . $row(
			array(
				'<td><div class="lab">' . esc_html__( 'Bill to', 'bookalia' ) . '</div>' . implode( '<br>', array_map( 'esc_html', $customer ) ) . '</td>',
				'<td><div class="lab">' . esc_html__( 'Details', 'bookalia' ) . '</div>' . $details . '</td>',
			)
		) . '</tr></table>
		<table class="items"><thead><tr>' . $row( array( '<th>' . esc_html__( 'Item', 'bookalia' ) . '</th>', '<th class="r">' . esc_html__( 'Qty', 'bookalia' ) . '</th>', '<th class="r">' . esc_html__( 'Amount', 'bookalia' ) . '</th>' ) ) . '</tr></thead><tbody>' . $items . '</tbody></table>
		<table class="bot"><tr>' . $row(
			array(
				'<td style="width:55%">' . $qr . '<div class="m">' . esc_html( $slip['method'] . ( '' !== $slip['pay_ref'] ? ', ' . $slip['pay_ref'] : '' ) ) . '</div></td>',
				'<td><table class="tot">' . $totals . '</table></td>',
			)
		) . '</tr></table>
		<div class="foot">' . esc_html(
			/* translators: %s: business name. */
			sprintf( __( 'Thank you for booking with %s.', 'bookalia' ), $slip['business']['name'] )
		) . '</div></body></html>';
	}

	/**
	 * The invoice styles. The PDF library (dompdf) reads them straight from Invoice::render(),
	 * so no style tag is needed in the page.
	 *
	 * @param bool $rtl Right to left.
	 * @return string
	 */
	public static function css( bool $rtl ): string {
		$start = $rtl ? 'right' : 'left';
		$end   = $rtl ? 'left' : 'right';
		return '
			@page { margin: 36pt; }
			body { font-family: "DejaVu Sans", sans-serif; font-size: 10pt; color: #17162B; line-height: 1.4; text-align: ' . $start . '; }
			table { width: 100%; border-collapse: collapse; }
			td, th { text-align: ' . $start . '; }
			.top td { vertical-align: top; padding: 0 0 12pt; }
			.top { border-bottom: 2pt solid #17162B; }
			.biz { font-size: 14pt; font-weight: bold; }
			.m { color: #5F5E73; font-size: 8.5pt; }
			h1 { font-size: 20pt; margin: 0; text-align: ' . $end . '; }
			.no { text-align: ' . $end . '; color: #5F5E73; }
			.meta td { vertical-align: top; width: 50%; padding: 12pt 0; }
			.lab { font-size: 8pt; font-weight: bold; color: #5F5E73; }
			.items th { font-size: 8pt; color: #5F5E73; padding: 5pt 0; border-bottom: 1pt solid #E4E3EC; }
			.items td { padding: 7pt 0; border-bottom: 1pt solid #E4E3EC; vertical-align: top; }
			.r, th.r { text-align: ' . $end . '; padding-' . $start . ': 8pt; white-space: nowrap; }
			.bot td { vertical-align: top; padding-top: 12pt; }
			.qr { width: 84pt; height: 84pt; }
			.tot td { padding: 2pt 0; }
			.all td { font-weight: bold; font-size: 12pt; border-top: 1.5pt solid #17162B; padding-top: 5pt; }
			.foot { margin-top: 18pt; padding-top: 8pt; border-top: 1pt solid #E4E3EC; color: #5F5E73; font-size: 8.5pt; }
';
	}

	/**
	 * The invoice page that goes into the PDF. Add-ons can give their own design.
	 *
	 * @param array $b    Booking.
	 * @param array $slip Slip::data().
	 * @return string
	 */
	public static function document( array $b, array $slip ): string {
		/**
		 * The invoice HTML for the PDF. Return a full HTML page to use another design.
		 *
		 * @param string $html Free's design.
		 * @param array  $b    Booking.
		 * @param array  $slip Slip details.
		 */
		return (string) apply_filters( 'bookalia_invoice_html', self::html( $b, $slip ), $b, $slip );
	}

	/**
	 * The booking's invoice as PDF bytes.
	 *
	 * @param array $b    Booking.
	 * @param array $slip Slip::data().
	 * @return string|WP_Error
	 */
	public static function pdf( array $b, array $slip ) {
		// The booking code goes in the file's keywords, so the front desk can read it from an
		// uploaded PDF (the QR picture inside a PDF is hard to read in a browser).
		$own = self::html( $b, $slip );
		/** This filter is documented in src/Invoices/Invoice.php */
		$doc = (string) apply_filters( 'bookalia_invoice_html', $own, $b, $slip );
		// An add-on's own design brings its own styles.
		$css = $doc === $own ? self::css( str_contains( $own, ' dir="rtl"' ) ) : '';
		return self::render( $doc, 'A4', 'bookalia:' . (string) ( $b['code'] ?? '' ), 'portrait', $css );
	}

	/**
	 * Any HTML as PDF bytes, with the same safe settings as invoices (no remote files, no
	 * scripts). Add-ons can use it for their own documents.
	 *
	 * @param string $html  Page.
	 * @param mixed  $paper    Paper name like "A4", or array( 0, 0, width, height ) in points.
	 * @param string $keywords    Keywords saved in the file, or empty.
	 * @param string $orientation portrait or landscape.
	 * @param string $css         Styles for the page, read by the PDF library itself.
	 * @return string|WP_Error
	 */
	public static function render( string $html, $paper = 'A4', string $keywords = '', string $orientation = 'portrait', string $css = '' ) {
		QrCode::load_libraries();
		if ( ! class_exists( Dompdf::class ) ) {
			return new WP_Error( 'bookalia_no_pdf', __( 'Invoices are not available right now.', 'bookalia' ), array( 'status' => 500 ) );
		}
		// Working files for the PDF library stay in Bookalia's own locked folder in uploads.
		$temp = \Bookalia\Files\PrivateUploads::folder( 'pdf' );
		if ( '' === $temp ) {
			return new WP_Error( 'bookalia_no_pdf', __( 'Invoices are not available right now.', 'bookalia' ), array( 'status' => 500 ) );
		}

		$options = new Options();
		$options->setIsRemoteEnabled( false );
		$options->setIsPhpEnabled( false );
		$options->setIsJavascriptEnabled( false );
		$options->setDefaultFont( 'DejaVu Sans' );
		$options->setFontCache( $temp );
		$options->setFontDir( $temp );
		$options->setTempDir( $temp );

		$pdf = new Dompdf( $options );
		// Join Arabic and Urdu letters and put right-to-left text in the order it is seen.
		$pdf->loadHtml( ArabicShaper::html( $html ), 'UTF-8' );
		if ( '' !== $css ) {
			$pdf->getCss()->load_css( $css );
		}
		$pdf->setPaper( $paper, 'landscape' === $orientation ? 'landscape' : 'portrait' );
		$pdf->render();
		if ( '' !== $keywords ) {
			$pdf->addInfo( 'Keywords', $keywords );
		}
		return (string) $pdf->output();
	}
}
