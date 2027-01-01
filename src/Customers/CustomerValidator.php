<?php
/**
 * Cleans and checks customer input.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Rest\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Pure checks with no database, so they are easy to test. The messages are
 * the ones from the design.
 */
final class CustomerValidator {

	public const STATUSES = array( 'active', 'inactive' );

	public const GENDERS = array( '', 'female', 'male', 'other' );

	/**
	 * Fewest digits a mobile number can have.
	 */
	public const MIN_PHONE_DIGITS = 8;

	/**
	 * Clean the fields that were sent. Fields that were not sent are left out.
	 *
	 * @param array $params Raw request params.
	 * @return array
	 */
	public static function clean( array $params ): array {
		$out = array();
		foreach ( array( 'first_name', 'last_name' ) as $key ) {
			if ( array_key_exists( $key, $params ) ) {
				$out[ $key ] = self::text( $params[ $key ], 191 );
			}
		}
		if ( array_key_exists( 'email', $params ) ) {
			$out['email'] = strtolower( self::text( $params['email'], 191 ) );
		}
		if ( array_key_exists( 'phone_code', $params ) ) {
			$out['phone_code'] = self::phone_code( $params['phone_code'] );
		}
		if ( array_key_exists( 'phone', $params ) ) {
			$out['phone'] = self::text( $params['phone'], 50 );
		}
		if ( array_key_exists( 'birthday', $params ) ) {
			$out['birthday'] = self::birthday( $params['birthday'] ) ?? '';
		}
		if ( array_key_exists( 'gender', $params ) ) {
			$gender        = strtolower( self::text( $params['gender'], 20 ) );
			$out['gender'] = in_array( $gender, self::GENDERS, true ) ? $gender : '';
		}
		foreach ( array( 'note', 'health_note' ) as $key ) {
			if ( array_key_exists( $key, $params ) ) {
				$out[ $key ] = self::long_text( $params[ $key ] );
			}
		}
		foreach ( array( 'marketing_ok', 'welcome' ) as $key ) {
			if ( array_key_exists( $key, $params ) ) {
				$out[ $key ] = self::flag( $params[ $key ] );
			}
		}
		if ( array_key_exists( 'status', $params ) ) {
			$status        = self::text( $params['status'], 20 );
			$out['status'] = in_array( $status, self::STATUSES, true ) ? $status : 'active';
		}
		foreach ( array( 'group_id', 'photo_id' ) as $key ) {
			if ( array_key_exists( $key, $params ) ) {
				$out[ $key ] = is_numeric( $params[ $key ] ) ? max( 0, (int) $params[ $key ] ) : 0;
			}
		}
		if ( array_key_exists( 'address', $params ) ) {
			$out['address'] = is_scalar( $params['address'] ) ? mb_substr( sanitize_textarea_field( (string) $params['address'] ), 0, 1000 ) : '';
		}
		if ( array_key_exists( 'tags', $params ) ) {
			$out['tags'] = self::tags_text( self::tags( $params['tags'] ) );
		}
		return $out;
	}

	/**
	 * Most tags one customer can have.
	 */
	public const MAX_TAGS = 10;

	/**
	 * Clean tags from a list or from text with commas: trimmed, no repeats (any case), at most 10.
	 *
	 * @param mixed $value List of tags, or "VIP, Late payer".
	 * @return string[]
	 */
	public static function tags( $value ): array {
		$parts = is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' );
		$out   = array();
		$seen  = array();
		foreach ( $parts as $part ) {
			$tag = is_scalar( $part ) ? sanitize_text_field( str_replace( ',', ' ', (string) $part ) ) : '';
			$tag = mb_substr( $tag, 0, 40 );
			$key = mb_strtolower( $tag );
			if ( '' === $tag || isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = $tag;
			if ( count( $out ) >= self::MAX_TAGS ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Tags as saved: ",VIP,Late payer," (empty for none), so one LIKE finds a tag.
	 *
	 * @param string[] $tags Clean tags.
	 * @return string
	 */
	public static function tags_text( array $tags ): string {
		return $tags ? ',' . implode( ',', $tags ) . ',' : '';
	}

	/**
	 * Saved tags as a list.
	 *
	 * @param string $text Saved text.
	 * @return string[]
	 */
	public static function tags_list( string $text ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', $text ) ), 'strlen' ) );
	}

	/**
	 * Check a whole customer. Returns field => message, empty when it is fine.
	 *
	 * @param array  $customer    Customer after cleaning and merging.
	 * @param string $email_owner Name of another customer with this email, or "".
	 * @param string $phone_owner Name of another customer with this mobile, or "".
	 * @return array<string, string>
	 */
	public static function validate( array $customer, string $email_owner = '', string $phone_owner = '' ): array {
		$v      = new Validator();
		$email  = (string) ( $customer['email'] ?? '' );
		$digits = Validator::digits( (string) ( $customer['phone'] ?? '' ) );

		$v->required( $customer['first_name'] ?? '', 'first_name', __( 'Add a first name', 'bookalia' ) );
		$v->check( '' === $email && '' === $digits, 'email', __( 'Add an email or a mobile number', 'bookalia' ) );
		$v->check( '' !== $email && ! self::email_ok( $email ), 'email', __( 'Check the email address', 'bookalia' ) );
		$v->phone( (string) ( $customer['phone'] ?? '' ), 'phone', __( 'Check the mobile number', 'bookalia' ), self::MIN_PHONE_DIGITS );
		/* translators: %s: the name of another customer. */
		$v->check( '' !== $email_owner, 'email', sprintf( __( '%s already uses this email', 'bookalia' ), $email_owner ) );
		/* translators: %s: the name of another customer. */
		$v->check( '' !== $phone_owner, 'phone', sprintf( __( '%s already uses this mobile number', 'bookalia' ), $phone_owner ) );
		return $v->errors();
	}

	/**
	 * Whether an email address looks right.
	 *
	 * @param string $email Email.
	 * @return bool
	 */
	public static function email_ok( string $email ): bool {
		return false !== filter_var( $email, FILTER_VALIDATE_EMAIL );
	}

	/**
	 * Key for finding the same mobile number: its last 9 digits.
	 * Numbers with fewer than 6 digits get no key, so they never match.
	 *
	 * @param string $phone Mobile number, with or without the country code.
	 * @return string
	 */
	public static function phone_key( string $phone ): string {
		$digits = Validator::digits( $phone );
		return strlen( $digits ) >= 6 ? substr( $digits, -9 ) : '';
	}

	/**
	 * Split "+61 412 345 678" into a country code and the rest.
	 * A number without a + code keeps an empty code.
	 *
	 * @param string $phone Mobile number as typed.
	 * @return array{0: string, 1: string} Country code and number.
	 */
	public static function split_phone( string $phone ): array {
		$phone = trim( $phone );
		if ( preg_match( '/^(\+\d{1,4})[\s\-.]+(.+)$/', $phone, $m ) ) {
			return array( $m[1], trim( $m[2] ) );
		}
		return array( '', $phone );
	}

	/**
	 * The mobile number as one string, for lists and files.
	 *
	 * @param string $code  Country code.
	 * @param string $phone Number.
	 * @return string
	 */
	public static function join_phone( string $code, string $phone ): string {
		return trim( '' !== $phone ? $code . ' ' . $phone : '' );
	}

	/**
	 * Split a full name into first and last name.
	 *
	 * @param string $name Full name.
	 * @return array{0: string, 1: string}
	 */
	public static function split_name( string $name ): array {
		$parts = preg_split( '/\s+/u', trim( $name ), 2 );
		return array( (string) ( $parts[0] ?? '' ), (string) ( $parts[1] ?? '' ) );
	}

	/**
	 * A birthday as Y-m-d, or null when it is not a date.
	 *
	 * Takes 1994-03-12, 12/03/1994, 12.03.1994, 12-03-1994 (day first) and
	 * Excel date numbers.
	 *
	 * @param mixed $value Raw birthday.
	 * @return string|null Y-m-d, "" for empty, or null when it is not a date.
	 */
	public static function birthday( $value ): ?string {
		if ( null === $value || ( is_string( $value ) && '' === trim( $value ) ) ) {
			return '';
		}
		if ( ! is_scalar( $value ) ) {
			return null;
		}
		$text = trim( (string) $value );

		if ( preg_match( '/^\d{1,5}(\.\d+)?$/', $text ) ) {
			// Excel counts days from 30 December 1899.
			$days = (int) floor( (float) $text );
			if ( $days < 1 || $days > 2958465 ) {
				return null;
			}
			return gmdate( 'Y-m-d', ( $days - 25569 ) * 86400 );
		}

		if ( preg_match( '/^(\d{4})-(\d{1,2})-(\d{1,2})(?:[ T].*)?$/', $text, $m ) ) {
			list( , $y, $mo, $d ) = $m;
		} elseif ( preg_match( '#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $text, $m ) ) {
			list( , $d, $mo, $y ) = $m;
		} else {
			return null;
		}
		if ( ! checkdate( (int) $mo, (int) $d, (int) $y ) || (int) $y < 1900 ) {
			return null;
		}
		return sprintf( '%04d-%02d-%02d', $y, $mo, $d );
	}

	/**
	 * One line of plain text, cut to a length.
	 *
	 * @param mixed $value Raw value.
	 * @param int   $max   Most characters.
	 * @return string
	 */
	private static function text( $value, int $max ): string {
		$text = is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
		return mb_substr( $text, 0, $max );
	}

	/**
	 * Text with line breaks.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function long_text( $value ): string {
		return is_scalar( $value ) ? mb_substr( sanitize_textarea_field( (string) $value ), 0, 5000 ) : '';
	}

	/**
	 * A + and up to 4 digits, or "".
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	private static function phone_code( $value ): string {
		$digits = is_scalar( $value ) ? substr( Validator::digits( (string) $value ), 0, 4 ) : '';
		return '' === $digits ? '' : '+' . $digits;
	}

	/**
	 * True for true, 1, "1", "yes" and "on".
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	private static function flag( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		return in_array( strtolower( trim( \Bookalia\Support\HookInput::raw( $value ) ) ), array( '1', 'true', 'yes', 'on' ), true );
	}
}
