<?php
/**
 * Where an appointment happens.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Each service picks one place: at the business, online with the owner's own meeting link,
 * or at the customer's address, which the customer types on the booking form.
 * The address is typed by hand.
 */
final class Places {

	public const BUSINESS = 'business';
	public const ONLINE   = 'online';
	public const CUSTOMER = 'customer';
	public const ALL      = array( self::BUSINESS, self::ONLINE, self::CUSTOMER );

	public const MAX_ADDRESS = 500;

	/**
	 * A good place, or "business".
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function clean( $value ): string {
		return is_string( $value ) && in_array( $value, self::ALL, true ) ? $value : self::BUSINESS;
	}

	/**
	 * Names for the place picker.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::BUSINESS => __( 'At the business', 'bookalia' ),
			self::ONLINE   => __( 'Online', 'bookalia' ),
			/* translators: %s: the word for customer, like "client". */
			self::CUSTOMER => sprintf( __( 'At the address of the %s', 'bookalia' ), bookalia_term( 'customer' ) ),
		);
	}

	/**
	 * Short name of a place.
	 *
	 * @param string $place Place.
	 * @return string
	 */
	public static function label( string $place ): string {
		$labels = self::labels();
		return $labels[ self::clean( $place ) ];
	}

	/**
	 * A clean address the customer typed.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function address( $value ): string {
		$text = is_scalar( $value ) ? trim( sanitize_textarea_field( (string) $value ) ) : '';
		return mb_substr( $text, 0, self::MAX_ADDRESS );
	}

	/**
	 * A clean meeting link: http or https only.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function link( $value ): string {
		$url = is_scalar( $value ) ? esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) ) : '';
		return mb_substr( $url, 0, 255 );
	}

	/**
	 * One line that says where a booking happens, for emails, the slip and the admin.
	 *
	 * @param array $booking Booking item with place, place_address, meeting_link and location.
	 * @return string
	 */
	public static function where( array $booking ): string {
		$place = (string) ( $booking['place'] ?? '' );
		if ( self::ONLINE === $place ) {
			$link = (string) ( $booking['meeting_link'] ?? '' );
			/* translators: %s: meeting link. */
			return '' !== $link ? sprintf( __( 'Online: %s', 'bookalia' ), $link ) : __( 'Online. We send you the link.', 'bookalia' );
		}
		if ( self::CUSTOMER === $place ) {
			$address = (string) ( $booking['place_address'] ?? '' );
			/* translators: %s: the customer's address. */
			return '' !== $address ? sprintf( __( 'At your address: %s', 'bookalia' ), $address ) : __( 'At your address', 'bookalia' );
		}
		return (string) ( $booking['location'] ?? '' );
	}
}
