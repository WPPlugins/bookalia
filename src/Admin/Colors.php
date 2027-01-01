<?php
/**
 * Colour helpers: clean a hex code, measure contrast, pick readable text, make shades.
 *
 * The admin app does the same sums in admin-app/src/look.js for the live preview.
 *
 * @package Bookalia
 */

namespace Bookalia\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Pure colour sums, no WordPress calls.
 */
final class Colors {

	/**
	 * Dark text Bookalia puts on light colours.
	 */
	public const INK = '#15142B';

	/**
	 * A clean colour code: "#RRGGBB" in capitals, or null when it is not a colour.
	 * Takes 3 or 6 hex digits, with or without the #.
	 *
	 * @param mixed $value Colour from a form.
	 * @return string|null
	 */
	public static function hex( $value ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$hex = ltrim( trim( $value ), '#' );
		if ( ! preg_match( '/^([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/', $hex ) ) {
			return null;
		}
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		return '#' . strtoupper( $hex );
	}

	/**
	 * Red, green and blue from 0 to 255.
	 *
	 * @param string $hex Clean colour code.
	 * @return int[]
	 */
	public static function rgb( string $hex ): array {
		$hex = (string) self::hex( $hex );
		if ( '' === $hex ) {
			return array( 0, 0, 0 );
		}
		return array( (int) hexdec( substr( $hex, 1, 2 ) ), (int) hexdec( substr( $hex, 3, 2 ) ), (int) hexdec( substr( $hex, 5, 2 ) ) );
	}

	/**
	 * Relative brightness from 0 (black) to 1 (white), as the WCAG contrast rules count it.
	 *
	 * @param string $hex Colour code.
	 * @return float
	 */
	public static function luminance( string $hex ): float {
		$parts = array_map(
			static function ( int $c ): float {
				$c = $c / 255;
				return $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4;
			},
			self::rgb( $hex )
		);
		return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
	}

	/**
	 * Contrast between two colours, from 1 (same) to 21 (black on white).
	 *
	 * @param string $a Colour code.
	 * @param string $b Colour code.
	 * @return float
	 */
	public static function contrast( string $a, string $b ): float {
		$la = self::luminance( $a );
		$lb = self::luminance( $b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Text colour for a background: white or Bookalia's dark ink, whichever reads better.
	 *
	 * @param string $hex Background colour.
	 * @return string "#FFFFFF" or "#15142B".
	 */
	public static function on( string $hex ): string {
		return self::contrast( $hex, '#FFFFFF' ) >= self::contrast( $hex, self::INK ) ? '#FFFFFF' : self::INK;
	}

	/**
	 * Mix two colours. 0 keeps $a, 1 gives $b.
	 *
	 * @param string $a      Colour code.
	 * @param string $b      Colour code.
	 * @param float  $amount How much of $b.
	 * @return string
	 */
	public static function mix( string $a, string $b, float $amount ): string {
		$amount = max( 0.0, min( 1.0, $amount ) );
		$ca     = self::rgb( $a );
		$cb     = self::rgb( $b );
		$out    = '#';
		foreach ( array( 0, 1, 2 ) as $i ) {
			$out .= sprintf( '%02X', (int) round( $ca[ $i ] + ( $cb[ $i ] - $ca[ $i ] ) * $amount ) );
		}
		return $out;
	}

	/**
	 * The accent and the shades made from it: on (text on the accent), hover (a bit darker),
	 * text_light and text_dark (the accent as text that reads on a light or dark page).
	 *
	 * @param string $hex Accent colour.
	 * @return array{accent: string, on: string, hover: string, text_light: string, text_dark: string, contrast: float}
	 */
	public static function shades( string $hex ): array {
		$accent = self::hex( $hex ) ?? Appearance::DEFAULT_ACCENT;
		$light  = $accent;
		$step   = 0;
		while ( $step < 20 && self::contrast( $light, '#FFFFFF' ) < 4.5 ) {
			++$step;
			$light = self::mix( $accent, '#000000', $step * 0.05 );
		}
		$dark = self::mix( $accent, '#FFFFFF', 0.28 );
		$step = 0;
		while ( $step < 20 && self::contrast( $dark, '#0D0D10' ) < 4.5 ) {
			++$step;
			$dark = self::mix( $accent, '#FFFFFF', 0.28 + $step * 0.036 );
		}
		$on = self::on( $accent );
		return array(
			'accent'     => $accent,
			'on'         => $on,
			'hover'      => self::mix( $accent, '#000000', 0.14 ),
			'text_light' => $light,
			'text_dark'  => $dark,
			'contrast'   => round( self::contrast( $accent, $on ), 2 ),
		);
	}
}
