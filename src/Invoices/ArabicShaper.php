<?php
/**
 * Arabic and Urdu letter shaping and right-to-left order for PDFs.
 *
 * @package Bookalia
 */

namespace Bookalia\Invoices;

defined( 'ABSPATH' ) || exit;

/**
 * The PDF library draws each letter on its own and left to right. Arabic letters change
 * shape by their place in a word, and the text reads right to left. Before a page goes to the
 * PDF, this swaps each letter for its joined form (Unicode presentation forms, which the
 * bundled DejaVu Sans font has) and puts right-to-left runs in the order they are seen.
 *
 * Written for Bookalia. It follows the Unicode joining rules (ArabicShaping.txt) and a short
 * form of the bidi rules: enough for names, services, addresses and short lines. A long
 * right-to-left paragraph that wraps onto several lines may show its lines in the wrong order.
 */
final class ArabicShaper {

	/**
	 * Letters: code point => isolated, final, initial, medial. Two forms means it joins only
	 * to the letter before it (right-joining).
	 */
	private const FORMS = array(
		0x0621 => array( 0xFE80 ),
		0x0622 => array( 0xFE81, 0xFE82 ),
		0x0623 => array( 0xFE83, 0xFE84 ),
		0x0624 => array( 0xFE85, 0xFE86 ),
		0x0625 => array( 0xFE87, 0xFE88 ),
		0x0626 => array( 0xFE89, 0xFE8A, 0xFE8B, 0xFE8C ),
		0x0627 => array( 0xFE8D, 0xFE8E ),
		0x0628 => array( 0xFE8F, 0xFE90, 0xFE91, 0xFE92 ),
		0x0629 => array( 0xFE93, 0xFE94 ),
		0x062A => array( 0xFE95, 0xFE96, 0xFE97, 0xFE98 ),
		0x062B => array( 0xFE99, 0xFE9A, 0xFE9B, 0xFE9C ),
		0x062C => array( 0xFE9D, 0xFE9E, 0xFE9F, 0xFEA0 ),
		0x062D => array( 0xFEA1, 0xFEA2, 0xFEA3, 0xFEA4 ),
		0x062E => array( 0xFEA5, 0xFEA6, 0xFEA7, 0xFEA8 ),
		0x062F => array( 0xFEA9, 0xFEAA ),
		0x0630 => array( 0xFEAB, 0xFEAC ),
		0x0631 => array( 0xFEAD, 0xFEAE ),
		0x0632 => array( 0xFEAF, 0xFEB0 ),
		0x0633 => array( 0xFEB1, 0xFEB2, 0xFEB3, 0xFEB4 ),
		0x0634 => array( 0xFEB5, 0xFEB6, 0xFEB7, 0xFEB8 ),
		0x0635 => array( 0xFEB9, 0xFEBA, 0xFEBB, 0xFEBC ),
		0x0636 => array( 0xFEBD, 0xFEBE, 0xFEBF, 0xFEC0 ),
		0x0637 => array( 0xFEC1, 0xFEC2, 0xFEC3, 0xFEC4 ),
		0x0638 => array( 0xFEC5, 0xFEC6, 0xFEC7, 0xFEC8 ),
		0x0639 => array( 0xFEC9, 0xFECA, 0xFECB, 0xFECC ),
		0x063A => array( 0xFECD, 0xFECE, 0xFECF, 0xFED0 ),
		0x0641 => array( 0xFED1, 0xFED2, 0xFED3, 0xFED4 ),
		0x0642 => array( 0xFED5, 0xFED6, 0xFED7, 0xFED8 ),
		0x0643 => array( 0xFED9, 0xFEDA, 0xFEDB, 0xFEDC ),
		0x0644 => array( 0xFEDD, 0xFEDE, 0xFEDF, 0xFEE0 ),
		0x0645 => array( 0xFEE1, 0xFEE2, 0xFEE3, 0xFEE4 ),
		0x0646 => array( 0xFEE5, 0xFEE6, 0xFEE7, 0xFEE8 ),
		0x0647 => array( 0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC ),
		0x0648 => array( 0xFEED, 0xFEEE ),
		0x0649 => array( 0xFEEF, 0xFEF0 ),
		0x064A => array( 0xFEF1, 0xFEF2, 0xFEF3, 0xFEF4 ),
		// Persian and Urdu letters.
		0x0679 => array( 0xFB66, 0xFB67, 0xFB68, 0xFB69 ),
		0x067E => array( 0xFB56, 0xFB57, 0xFB58, 0xFB59 ),
		0x0686 => array( 0xFB7A, 0xFB7B, 0xFB7C, 0xFB7D ),
		0x0688 => array( 0xFB88, 0xFB89 ),
		0x0691 => array( 0xFB8C, 0xFB8D ),
		0x0698 => array( 0xFB8A, 0xFB8B ),
		0x06A9 => array( 0xFB8E, 0xFB8F, 0xFB90, 0xFB91 ),
		0x06AF => array( 0xFB92, 0xFB93, 0xFB94, 0xFB95 ),
		0x06BA => array( 0xFB9E, 0xFB9F, 0xFEE7, 0xFEE8 ),
		0x06BE => array( 0xFBAA, 0xFBAB, 0xFBAC, 0xFBAD ),
		0x06CC => array( 0xFBFC, 0xFBFD, 0xFBFE, 0xFBFF ),
		// The bundled font has no heh goal or yeh barree, so these use the nearest letters it has.
		0x06C0 => array( 0xFEE9, 0xFEEA ),
		0x06C1 => array( 0xFEE9, 0xFEEA, 0xFEEB, 0xFEEC ),
		0x06D2 => array( 0xFEEF, 0xFEF0 ),
		0x06D3 => array( 0xFE89, 0xFE8A ),
	);

	/**
	 * Lam followed by these alefs becomes one letter: alef => isolated, final.
	 */
	private const LAM_ALEF = array(
		0x0622 => array( 0xFEF5, 0xFEF6 ),
		0x0623 => array( 0xFEF7, 0xFEF8 ),
		0x0625 => array( 0xFEF9, 0xFEFA ),
		0x0627 => array( 0xFEFB, 0xFEFC ),
	);

	/**
	 * Brackets that swap in right-to-left text.
	 */
	private const MIRROR = array(
		'(' => ')',
		')' => '(',
		'[' => ']',
		']' => '[',
		'{' => '}',
		'}' => '{',
		'<' => '>',
		'>' => '<',
		'«' => '»',
		'»' => '«',
	);

	/**
	 * Whether text has Arabic script in it.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function has_arabic( string $text ): bool {
		return 1 === preg_match( '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $text );
	}

	/**
	 * Shape and order every text part of an HTML page. Tags, attributes and styles stay as
	 * they are. Pages without Arabic come back unchanged.
	 *
	 * @param string $html Page.
	 * @return string
	 */
	public static function html( string $html ): string {
		if ( ! self::has_arabic( $html ) ) {
			return $html;
		}
		$parts = preg_split( '/(<[^>]*>)/u', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( false === $parts ) {
			return $html;
		}
		$skip = false;
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^<(style|script)\b#i', $part ) ) {
					$skip = true;
				} elseif ( preg_match( '#^</(style|script)\b#i', $part ) ) {
					$skip = false;
				}
				continue;
			}
			if ( $skip || ! self::has_arabic( $part ) ) {
				continue;
			}
			$plain       = html_entity_decode( $part, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			$parts[ $i ] = htmlspecialchars( self::text( $plain ), ENT_QUOTES | ENT_HTML5, 'UTF-8', false );
		}
		return implode( '', $parts );
	}

	/**
	 * Shape a line of text and put it in visual order (left to right, as the PDF draws it).
	 *
	 * @param string $text Text in reading order.
	 * @return string
	 */
	public static function text( string $text ): string {
		if ( ! self::has_arabic( $text ) ) {
			return $text;
		}
		return self::visual( self::shape( $text ) );
	}

	/**
	 * Swap Arabic letters for their joined forms. Order does not change.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function shape( string $text ): string {
		$chars = self::chars( $text );
		$codes = array_map( 'mb_ord', $chars );
		$count = count( $codes );
		$out   = array();
		for ( $i = 0; $i < $count; $i++ ) {
			$c = $codes[ $i ];
			if ( ! isset( self::FORMS[ $c ] ) ) {
				$out[] = $chars[ $i ];
				continue;
			}
			$prev      = self::neighbour( $codes, $i, -1 );
			$next      = self::neighbour( $codes, $i, 1 );
			$join_prev = null !== $prev && self::joins_next( $codes[ $prev ] );
			if ( 0x0644 === $c && null !== $next && isset( self::LAM_ALEF[ $codes[ $next ] ] ) ) {
				$out[] = self::chr( self::LAM_ALEF[ $codes[ $next ] ][ $join_prev ? 1 : 0 ] );
				for ( $j = $i + 1; $j < $next; $j++ ) {
					$out[] = $chars[ $j ];
				}
				$i = $next;
				continue;
			}
			$forms     = self::FORMS[ $c ];
			$join_next = 4 === count( $forms ) && null !== $next && ( isset( self::FORMS[ $codes[ $next ] ] ) || 0x0640 === $codes[ $next ] ) && 0x0621 !== $codes[ $next ];
			$join_prev = $join_prev && count( $forms ) > 1;
			if ( $join_prev && $join_next ) {
				$form = $forms[3];
			} elseif ( $join_prev ) {
				$form = $forms[1];
			} elseif ( $join_next ) {
				$form = $forms[2];
			} else {
				$form = $forms[0];
			}
			$out[] = self::chr( $form );
		}
		return implode( '', $out );
	}

	/**
	 * Put text in visual order: right-to-left runs are turned around, and in a line that
	 * starts right to left the runs themselves go right to left.
	 *
	 * @param string $text Shaped text in reading order.
	 * @return string
	 */
	public static function visual( string $text ): string {
		$chars = self::chars( $text );
		$types = array_map( array( self::class, 'type' ), $chars );
		$base  = 'L';
		foreach ( $types as $t ) {
			if ( 'N' !== $t ) {
				$base = $t;
				break;
			}
		}
		// Neutral characters take the direction around them, else the line's direction.
		$count = count( $types );
		for ( $i = 0; $i < $count; $i++ ) {
			if ( 'N' !== $types[ $i ] ) {
				continue;
			}
			$j = $i;
			while ( $j < $count && 'N' === $types[ $j ] ) {
				++$j;
			}
			$before = $i > 0 ? $types[ $i - 1 ] : $base;
			$after  = $j < $count ? $types[ $j ] : $base;
			$dir    = $before === $after ? $before : $base;
			for ( $k = $i; $k < $j; $k++ ) {
				$types[ $k ] = $dir;
			}
			$i = $j - 1;
		}
		// Runs of one direction.
		$runs = array();
		foreach ( $chars as $i => $ch ) {
			$last = count( $runs ) - 1;
			if ( $last >= 0 && $runs[ $last ]['dir'] === $types[ $i ] ) {
				$runs[ $last ]['chars'][] = $ch;
			} else {
				$runs[] = array(
					'dir'   => $types[ $i ],
					'chars' => array( $ch ),
				);
			}
		}
		$out = array();
		foreach ( $runs as $run ) {
			if ( 'R' === $run['dir'] ) {
				$run['chars'] = array_map( static fn( string $c ): string => self::MIRROR[ $c ] ?? $c, array_reverse( $run['chars'] ) );
			}
			$out[] = implode( '', $run['chars'] );
		}
		if ( 'R' === $base ) {
			$out = array_reverse( $out );
		}
		return implode( '', $out );
	}

	/**
	 * Direction type of a character: R (right to left), L (left to right) or N (neutral).
	 *
	 * @param string $ch Character.
	 * @return string
	 */
	private static function type( string $ch ): string {
		if ( preg_match( '/[\x{0660}-\x{0669}\x{06F0}-\x{06F9}]/u', $ch ) ) {
			return 'L';
		}
		if ( preg_match( '/[\x{0590}-\x{08FF}\x{FB1D}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $ch ) ) {
			return 'R';
		}
		return preg_match( '/[\p{L}\p{N}]/u', $ch ) ? 'L' : 'N';
	}

	/**
	 * The nearest letter before or after a place, skipping vowel marks.
	 *
	 * @param int[] $codes Code points.
	 * @param int   $i     Place.
	 * @param int   $step  -1 for before, 1 for after.
	 * @return int|null Its place, or null.
	 */
	private static function neighbour( array $codes, int $i, int $step ): ?int {
		$count = count( $codes );
		for ( $j = $i + $step; $j >= 0 && $j < $count; $j += $step ) {
			if ( ! self::transparent( $codes[ $j ] ) ) {
				return isset( self::FORMS[ $codes[ $j ] ] ) || 0x0640 === $codes[ $j ] ? $j : null;
			}
		}
		return null;
	}

	/**
	 * Whether a letter joins to the letter after it (dual-joining letters and tatweel).
	 *
	 * @param int $c Code point.
	 * @return bool
	 */
	private static function joins_next( int $c ): bool {
		return 0x0640 === $c || ( isset( self::FORMS[ $c ] ) && 4 === count( self::FORMS[ $c ] ) );
	}

	/**
	 * Vowel marks and other signs that sit on a letter and do not break joining.
	 *
	 * @param int $c Code point.
	 * @return bool
	 */
	private static function transparent( int $c ): bool {
		return ( $c >= 0x064B && $c <= 0x065F ) || 0x0670 === $c || ( $c >= 0x06D6 && $c <= 0x06DC ) || ( $c >= 0x06DF && $c <= 0x06E4 ) || 0x06E7 === $c || 0x06E8 === $c || ( $c >= 0x06EA && $c <= 0x06ED );
	}

	/**
	 * A character from its code point, as UTF-8.
	 *
	 * @param int $c Code point (below 0x10000).
	 * @return string
	 */
	private static function chr( int $c ): string {
		if ( $c < 0x80 ) {
			return chr( $c );
		}
		if ( $c < 0x800 ) {
			return chr( 0xC0 | ( $c >> 6 ) ) . chr( 0x80 | ( $c & 0x3F ) );
		}
		return chr( 0xE0 | ( $c >> 12 ) ) . chr( 0x80 | ( ( $c >> 6 ) & 0x3F ) ) . chr( 0x80 | ( $c & 0x3F ) );
	}

	/**
	 * Split text into characters.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	private static function chars( string $text ): array {
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return false === $chars ? array() : $chars;
	}
}
