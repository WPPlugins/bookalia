<?php
/**
 * Placeholders for the owner's own form questions, like {field_scalp_type}.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Bookings\FormFields;

defined( 'ABSPATH' ) || exit;

/**
 * Message placeholders only match {[a-z_]+}, so every question gets a key made of
 * lower-case letters and underscores, unique among all questions.
 */
final class FieldTokens {

	/**
	 * Every question, read once per request.
	 *
	 * @var array|null
	 */
	private static $fields = null;

	/**
	 * Every question from Customize, Form fields.
	 *
	 * @return array
	 */
	public static function fields(): array {
		if ( null === self::$fields ) {
			self::$fields = ( new FormFields() )->all();
		}
		return self::$fields;
	}

	/**
	 * Forget the questions read so far (after a question is saved, and in tests).
	 *
	 * @return void
	 */
	public static function flush(): void {
		self::$fields = null;
	}

	/**
	 * A key for each question: question id => key, in the questions' order.
	 *
	 * @param array $fields Questions with id, label and slug.
	 * @return array<int, string>
	 */
	public static function keys( array $fields ): array {
		$out  = array();
		$used = array();
		foreach ( $fields as $f ) {
			$base = self::base( (string) ( $f['slug'] ?? '' ) );
			if ( '' === $base ) {
				$base = self::base( (string) ( $f['label'] ?? '' ) );
			}
			$base = 'field_' . ( '' !== $base ? $base : 'question' );
			$key  = $base;
			$n    = 1;
			while ( isset( $used[ $key ] ) ) {
				$key = $base . '_' . self::letters( $n );
				++$n;
			}
			$used[ $key ]          = true;
			$out[ (int) $f['id'] ] = $key;
		}
		return $out;
	}

	/**
	 * The booking's answer for each question: key => answer. Questions with no answer are
	 * empty, so their placeholder is cleared in the message.
	 *
	 * @param array $fields  Questions.
	 * @param array $answers Answers saved on the booking: id, label, value.
	 * @return array<string, string>
	 */
	public static function values( array $fields, array $answers ): array {
		$by_id = array();
		foreach ( $answers as $a ) {
			if ( is_array( $a ) && isset( $a['id'] ) ) {
				$by_id[ (int) $a['id'] ] = is_scalar( $a['value'] ?? '' ) ? (string) ( $a['value'] ?? '' ) : '';
			}
		}
		$out = array();
		foreach ( self::keys( $fields ) as $id => $key ) {
			$out[ $key ] = $by_id[ $id ] ?? '';
		}
		return $out;
	}

	/**
	 * Sample answers for previews and test messages.
	 *
	 * @param array $fields Questions.
	 * @return array<string, string>
	 */
	public static function sample( array $fields ): array {
		$keys = self::keys( $fields );
		$out  = array();
		foreach ( $fields as $f ) {
			$type = (string) ( $f['type'] ?? 'text' );
			$opts = (array) ( $f['options'] ?? array() );
			if ( 'checkbox' === $type ) {
				$value = __( 'Yes', 'bookalia' );
			} elseif ( in_array( $type, array( 'select', 'radio' ), true ) && $opts ) {
				$value = (string) reset( $opts );
			} elseif ( 'date' === $type ) {
				$value = gmdate( 'Y-m-d' );
			} else {
				$value = __( 'Sample answer', 'bookalia' );
			}
			$out[ $keys[ (int) $f['id'] ] ] = $value;
		}
		return $out;
	}

	/**
	 * Letters and underscores from a slug or label.
	 *
	 * @param string $text Slug or label.
	 * @return string
	 */
	private static function base( string $text ): string {
		$text = strtolower( (string) preg_replace( '/%[0-9a-f]{2}/i', '', $text ) );
		$text = (string) preg_replace( '/[^a-z]+/', '_', $text );
		return trim( substr( trim( $text, '_' ), 0, 40 ), '_' );
	}

	/**
	 * 1 => b, 2 => c, 25 => z, 26 => ba and so on, to tell questions with the same words apart.
	 *
	 * @param int $n Number from 1.
	 * @return string
	 */
	private static function letters( int $n ): string {
		$out = '';
		while ( $n > 0 ) {
			$out = chr( 97 + ( $n % 26 ) ) . $out;
			$n   = intdiv( $n, 26 );
		}
		return $out;
	}
}
