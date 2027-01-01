<?php
/**
 * The printable "Scan to book" poster for the booking link page.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

use Bookalia\Invoices\Invoice;
use Bookalia\Invoices\QrCode;
use Bookalia\Options\LinkPage as Settings;

defined( 'ABSPATH' ) || exit;

/**
 * An A4 or A5 page with the logo, business name, "Scan to book", a big QR code of the link
 * and the link written out. Made on this server with the PDF library the invoices use.
 * The admin draws the same poster on a canvas for the PNG download.
 */
final class LinkPoster {

	public const SIZES = array( 'a4', 'a5' );

	/**
	 * The words and parts of the poster, also sent to the admin for the PNG.
	 *
	 * @return array{name: string, title: string, line: string, url: string, short: string, accent: string, logo: string}
	 */
	public static function data(): array {
		$biz = LinkPage::business();
		$url = Settings::url();
		return array(
			'name'   => (string) $biz['name'],
			'title'  => __( 'Scan to book', 'bookalia' ),
			'line'   => __( 'Point your phone camera at the code. It takes less than a minute.', 'bookalia' ),
			'url'    => $url,
			'short'  => preg_replace( '#^https?://(www\.)?#', '', untrailingslashit( $url ) ),
			'accent' => (string) ( sanitize_hex_color( (string) $biz['accent'] ) ? $biz['accent'] : '#15142b' ),
			'logo'   => (string) $biz['logo'],
		);
	}

	/**
	 * The poster HTML for the PDF library (dompdf). Its styles go to the library apart, see css().
	 *
	 * @param string $size a4 or a5.
	 * @return string
	 */
	public static function html( string $size ): string {
		$d    = self::data();
		$svg  = QrCode::svg( $d['url'], 600 );
		$logo = self::logo_data( $d['logo'] );
		$h    = '<!DOCTYPE html><html><head><meta charset="utf-8"></head><body class="' . esc_attr( 'a5' === $size ? 'a5' : 'a4' ) . '"><div class="top"></div><div class="in">';
		if ( '' !== $logo ) {
			$h .= '<img class="logo" alt="" src="' . esc_attr( $logo ) . '"><br>';
		}
		$h .= '<p class="name">' . esc_html( $d['name'] ) . '</p>';
		$h .= '<p class="title">' . esc_html( $d['title'] ) . '</p>';
		if ( '' !== $svg ) {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image placed inside the PDF.
			$h .= '<img class="qr" alt="" src="data:image/svg+xml;base64,' . base64_encode( $svg ) . '">';
		}
		$h .= '<p class="line">' . esc_html( $d['line'] ) . '</p>';
		$h .= '<p class="url">' . esc_html( $d['short'] ) . '</p>';
		return $h . '</div></body></html>';
	}

	/**
	 * The poster as a PDF.
	 *
	 * @param string $size a4 or a5.
	 * @return string|\WP_Error
	 */
	public static function pdf( string $size ) {
		$size = in_array( $size, self::SIZES, true ) ? $size : 'a4';
		return Invoice::render( self::html( $size ), strtoupper( $size ), '', 'portrait', self::css( $size ) );
	}

	/**
	 * The poster styles. The PDF library (dompdf) reads them straight from Invoice::render(),
	 * so no style tag is needed in the page.
	 *
	 * @param string $size a4 or a5.
	 * @return string
	 */
	public static function css( string $size ): string {
		$d     = self::data();
		$small = 'a5' === $size;
		$qr    = $small ? 220 : 320;
		return '@page{margin:0}body{margin:0;font-family:"DejaVu Sans",sans-serif;color:#15142b;text-align:center}'
			. '.top{background:' . $d['accent'] . ';height:' . ( $small ? 14 : 20 ) . 'pt}'
			. '.in{padding:' . ( $small ? '30pt 30pt' : '56pt 48pt' ) . '}'
			. '.logo{width:' . ( $small ? 56 : 80 ) . 'pt;height:' . ( $small ? 56 : 80 ) . 'pt;margin-bottom:12pt}'
			. '.name{font-size:' . ( $small ? 16 : 22 ) . 'pt;font-weight:bold;margin:0 0 ' . ( $small ? 16 : 26 ) . 'pt}'
			. '.title{font-size:' . ( $small ? 34 : 50 ) . 'pt;font-weight:bold;color:' . $d['accent'] . ';margin:0 0 ' . ( $small ? 14 : 22 ) . 'pt;line-height:1.1}'
			. '.qr{width:' . $qr . 'pt;height:' . $qr . 'pt;padding:12pt;border:2pt solid #e6e5ee;border-radius:14pt}'
			. '.line{font-size:' . ( $small ? 10 : 13 ) . 'pt;color:#55546a;margin:' . ( $small ? 14 : 22 ) . 'pt auto 6pt;width:80%}'
			. '.url{font-size:' . ( $small ? 11 : 14 ) . 'pt;font-weight:bold}';
	}

	/**
	 * The logo as a data address, read from this site's own files (the PDF library loads
	 * nothing from outside). Empty when it is not a local PNG or JPEG.
	 *
	 * @param string $url Logo address.
	 * @return string
	 */
	private static function logo_data( string $url ): string {
		if ( '' === $url ) {
			return '';
		}
		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['baseurl'] ) || 0 !== strpos( $url, (string) $uploads['baseurl'] ) ) {
			return '';
		}
		$path = (string) $uploads['basedir'] . substr( $url, strlen( (string) $uploads['baseurl'] ) );
		$type = wp_check_filetype( $path );
		if ( ! in_array( $type['type'], array( 'image/png', 'image/jpeg' ), true ) || ! is_readable( $path ) || filesize( $path ) > 2 * MB_IN_BYTES ) {
			return '';
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local upload.
		$bytes = (string) file_get_contents( $path );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image placed inside the PDF.
		return '' !== $bytes ? 'data:' . $type['type'] . ';base64,' . base64_encode( $bytes ) : '';
	}
}
