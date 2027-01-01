<?php
/**
 * QR codes as SVG.
 *
 * @package Bookalia
 */

namespace Bookalia\Invoices;

use Bookalia\Vendor\BaconQrCode\Renderer\Image\SvgImageBackEnd;
use Bookalia\Vendor\BaconQrCode\Renderer\ImageRenderer;
use Bookalia\Vendor\BaconQrCode\Renderer\RendererStyle\RendererStyle;
use Bookalia\Vendor\BaconQrCode\Writer;

defined( 'ABSPATH' ) || exit;

/**
 * Made on the site's own server, so a customer's link is never sent to another service.
 */
final class QrCode {

	/**
	 * The packaged libraries, loaded only when a QR code or invoice is needed.
	 *
	 * @return void
	 */
	public static function load_libraries(): void {
		$file = BOOKALIA_PATH . 'vendor-prefixed/autoload.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * A QR code as an SVG image.
	 *
	 * @param string $text What the code holds.
	 * @param int    $size Size in pixels.
	 * @return string SVG, or an empty string when the libraries are missing.
	 */
	public static function svg( string $text, int $size = 220 ): string {
		self::load_libraries();
		if ( ! class_exists( Writer::class ) ) {
			return '';
		}
		$writer = new Writer( new ImageRenderer( new RendererStyle( $size, 0 ), new SvgImageBackEnd() ) );
		return preg_replace( '/^<\?xml[^>]*\?>\s*/', '', $writer->writeString( $text ) );
	}
}
