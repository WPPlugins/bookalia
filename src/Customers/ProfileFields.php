<?php
/**
 * Customer profile fields: the owner's own details about each customer.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

defined( 'ABSPATH' ) || exit;

/**
 * Profile fields are separate from booking questions. They belong to the customer, not to
 * one booking: staff fill them in the customer form, and customers can fill the ones marked
 * "In the portal" on the Account tab. Answers live in customers.profile as JSON.
 */
final class ProfileFields {

	public const OPTION = 'bookalia_profile_fields';

	public const TYPES = array( 'text', 'textarea', 'number', 'date', 'select', 'checkbox' );

	public const MAX_FIELDS = 30;

	/**
	 * Every field, in order.
	 *
	 * @return array<int, array{key: string, label: string, type: string, options: string[], required: bool, portal: bool}>
	 */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		$out   = array();
		foreach ( is_array( $saved ) ? $saved : array() as $f ) {
			if ( is_array( $f ) && ! empty( $f['key'] ) ) {
				$out[] = self::shape( $f );
			}
		}
		return $out;
	}

	/**
	 * Fields customers can see and change in the portal.
	 *
	 * @return array
	 */
	public static function for_portal(): array {
		return array_values(
			array_filter(
				self::all(),
				static function ( array $f ): bool {
					return $f['portal'];
				}
			)
		);
	}

	/**
	 * One field with every key and the label in the site language.
	 *
	 * @param array $f Field.
	 * @return array
	 */
	private static function shape( array $f ): array {
		return array(
			'key'      => sanitize_key( (string) $f['key'] ),
			'label'    => \Bookalia\I18n\Multilingual::t( 'profile field ' . sanitize_key( (string) $f['key'] ), (string) ( $f['label'] ?? '' ) ),
			'type'     => in_array( $f['type'] ?? '', self::TYPES, true ) ? (string) $f['type'] : 'text',
			'options'  => array_values( array_map( 'strval', (array) ( $f['options'] ?? array() ) ) ),
			'required' => ! empty( $f['required'] ),
			'portal'   => ! empty( $f['portal'] ),
		);
	}

	/**
	 * Check and save the list of fields.
	 *
	 * @param mixed $fields Fields from the settings screen.
	 * @return array{0: array, 1: array<string, string>} Saved fields and errors.
	 */
	public static function save( $fields ): array {
		$list = is_array( $fields ) ? array_slice( array_values( $fields ), 0, self::MAX_FIELDS ) : array();
		$out  = array();
		$seen = array();
		foreach ( $list as $i => $f ) {
			$f     = is_array( $f ) ? $f : array();
			$label = mb_substr( trim( sanitize_text_field( (string) ( $f['label'] ?? '' ) ) ), 0, 120 );
			if ( '' === $label ) {
				return array( array(), array( 'fields.' . $i => __( 'Give every field a name.', 'bookalia' ) ) );
			}
			$key = sanitize_key( (string) ( $f['key'] ?? '' ) );
			$key = '' !== $key ? $key : sanitize_key( str_replace( ' ', '_', remove_accents( $label ) ) );
			$key = '' !== $key ? substr( $key, 0, 40 ) : 'field_' . ( $i + 1 );
			while ( isset( $seen[ $key ] ) ) {
				$key .= '_2';
			}
			$seen[ $key ] = true;
			$type         = in_array( $f['type'] ?? '', self::TYPES, true ) ? (string) $f['type'] : 'text';
			$options      = array();
			if ( 'select' === $type ) {
				foreach ( (array) ( $f['options'] ?? array() ) as $o ) {
					$o = mb_substr( trim( sanitize_text_field( (string) $o ) ), 0, 120 );
					if ( '' !== $o && ! in_array( $o, $options, true ) ) {
						$options[] = $o;
					}
				}
				if ( ! $options ) {
					return array( array(), array( 'fields.' . $i => __( 'Add at least one choice to a list field.', 'bookalia' ) ) );
				}
			}
			$out[] = array(
				'key'      => $key,
				'label'    => $label,
				'type'     => $type,
				'options'  => $options,
				'required' => ! empty( $f['required'] ),
				'portal'   => ! empty( $f['portal'] ),
			);
		}
		update_option( self::OPTION, $out, false );
		return array( self::all(), array() );
	}

	/**
	 * Clean answers. Unknown keys are dropped. Required fields are checked only when the
	 * customer fills them in the portal; staff can leave them empty.
	 *
	 * @param mixed $in     Answers by key.
	 * @param bool  $portal From the portal: only portal fields, required ones checked.
	 * @param array $old    Saved answers, kept for fields not sent.
	 * @return array{0: array, 1: array<string, string>} Answers and errors keyed profile.<key>.
	 */
	public static function answers( $in, bool $portal, array $old = array() ): array {
		$in     = is_array( $in ) ? $in : array();
		$out    = $old;
		$errors = array();
		foreach ( $portal ? self::for_portal() : self::all() as $f ) {
			$key = $f['key'];
			if ( ! array_key_exists( $key, $in ) ) {
				if ( $portal && $f['required'] && '' === (string) ( $old[ $key ] ?? '' ) ) {
					$errors[ 'profile.' . $key ] = __( 'Please fill this in.', 'bookalia' );
				}
				continue;
			}
			$raw   = $in[ $key ];
			$value = '';
			switch ( $f['type'] ) {
				case 'checkbox':
					$value = rest_sanitize_boolean( $raw ) ? '1' : '';
					break;
				case 'number':
					$raw   = is_scalar( $raw ) ? trim( (string) $raw ) : '';
					$value = '' === $raw ? '' : ( is_numeric( $raw ) ? (string) ( 0 + $raw ) : null );
					break;
				case 'date':
					$raw   = is_scalar( $raw ) ? trim( (string) $raw ) : '';
					$value = '' === $raw ? '' : ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ? $raw : null );
					break;
				case 'select':
					$raw   = is_scalar( $raw ) ? (string) $raw : '';
					$value = '' === $raw ? '' : ( in_array( $raw, $f['options'], true ) ? $raw : null );
					break;
				case 'textarea':
					$value = is_scalar( $raw ) ? mb_substr( sanitize_textarea_field( (string) $raw ), 0, 2000 ) : '';
					break;
				default:
					$value = is_scalar( $raw ) ? mb_substr( sanitize_text_field( (string) $raw ), 0, 255 ) : '';
			}
			if ( null === $value ) {
				$errors[ 'profile.' . $key ] = __( 'Check this answer.', 'bookalia' );
				continue;
			}
			if ( $portal && $f['required'] && '' === $value ) {
				$errors[ 'profile.' . $key ] = __( 'Please fill this in.', 'bookalia' );
				continue;
			}
			if ( '' === $value ) {
				unset( $out[ $key ] );
			} else {
				$out[ $key ] = $value;
			}
		}
		return array( $out, $errors );
	}

	/**
	 * Saved answers from a customers.profile value.
	 *
	 * @param mixed $json Column value.
	 * @return array<string, string>
	 */
	public static function decode( $json ): array {
		$data = is_string( $json ) && '' !== $json ? json_decode( $json, true ) : ( is_array( $json ) ? $json : array() );
		$out  = array();
		foreach ( is_array( $data ) ? $data : array() as $k => $v ) {
			if ( is_scalar( $v ) ) {
				$out[ sanitize_key( (string) $k ) ] = (string) $v;
			}
		}
		return $out;
	}
}
