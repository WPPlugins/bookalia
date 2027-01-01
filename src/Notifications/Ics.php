<?php
/**
 * Calendar files (.ics) and "Add to Google Calendar" links for bookings.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Core\Plugin;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Times are written in UTC, so every calendar app shows the right local time.
 */
final class Ics {

	/**
	 * A calendar file for one booking.
	 *
	 * @param array $b Booking from the repository.
	 * @return string
	 */
	public static function for_booking( array $b ): string {
		$utc   = new DateTimeZone( 'UTC' );
		$start = ( new DateTimeImmutable( (string) $b['start'] ) )->setTimezone( $utc );
		$end   = ( new DateTimeImmutable( (string) $b['end'] ) )->setTimezone( $utc );
		$name  = self::business();
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$lines = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//Bookalia//Booking//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			'BEGIN:VEVENT',
			'UID:booking-' . (int) $b['id'] . '@' . ( '' !== $host ? $host : 'bookalia' ),
			'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
			'DTSTART:' . $start->format( 'Ymd\THis\Z' ),
			'DTEND:' . $end->format( 'Ymd\THis\Z' ),
			'SUMMARY:' . self::escape( $b['service'] . ( '' !== $name ? ', ' . $name : '' ) ),
			'DESCRIPTION:' . self::escape( trim( ( $b['staff'] ? sprintf( /* translators: %s: staff member's name. */ __( 'With %s', 'bookalia' ), $b['staff'] ) . "\n" : '' ) . self::code_line( $b['code'] ) ) ),
			'LOCATION:' . self::escape( self::address( $b ) ),
			'STATUS:' . ( 'cancelled' === $b['status'] ? 'CANCELLED' : 'CONFIRMED' ),
			'END:VEVENT',
			'END:VCALENDAR',
		);
		return implode( "\r\n", array_map( array( self::class, 'fold' ), $lines ) ) . "\r\n";
	}

	/**
	 * An "Add to Google Calendar" link. It only opens Google when the person taps it.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	public static function google_link( array $b ): string {
		$utc   = new DateTimeZone( 'UTC' );
		$start = ( new DateTimeImmutable( (string) $b['start'] ) )->setTimezone( $utc );
		$end   = ( new DateTimeImmutable( (string) $b['end'] ) )->setTimezone( $utc );
		$name  = self::business();
		return add_query_arg(
			array(
				'action'   => 'TEMPLATE',
				'text'     => rawurlencode( $b['service'] . ( '' !== $name ? ', ' . $name : '' ) ),
				'dates'    => $start->format( 'Ymd\THis\Z' ) . '/' . $end->format( 'Ymd\THis\Z' ),
				'details'  => rawurlencode( self::code_line( $b['code'] ) ),
				'location' => rawurlencode( self::address( $b ) ),
			),
			'https://calendar.google.com/calendar/render'
		);
	}

	/**
	 * The business name.
	 *
	 * @return string
	 */
	private static function business(): string {
		$name = (string) Plugin::instance()->settings()->get( 'general', 'business_name' );
		return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Where it happens: the meeting link, the customer's address or the business address.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	private static function address( array $b ): string {
		$place = (string) ( $b['place'] ?? '' );
		if ( 'online' === $place ) {
			return (string) ( $b['meeting_link'] ?? '' );
		}
		if ( 'customer' === $place ) {
			return (string) ( $b['place_address'] ?? '' );
		}
		return (string) Plugin::instance()->settings()->get( 'general', 'address' );
	}

	/**
	 * Escape text for a calendar file.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function escape( string $text ): string {
		return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n' ), $text );
	}

	/**
	 * Fold long lines at 75 bytes, as calendar files need.
	 *
	 * @param string $line Line.
	 * @return string
	 */
	private static function fold( string $line ): string {
		$out  = '';
		$left = strlen( $line );
		while ( $left > 75 ) {
			$part = mb_strcut( $line, 0, 75, 'UTF-8' );
			$out .= $part . "\r\n ";
			$line = substr( $line, strlen( $part ) );
			$left = strlen( $line );
		}
		return $out . $line;
	}

	/**
	 * "Booking code: ABC123", with the business word, in the order the language needs.
	 *
	 * @param string $code Booking code.
	 * @return string
	 */
	private static function code_line( string $code ): string {
		/* translators: 1: business word, like Booking or Appointment, 2: booking code. */
		return sprintf( __( '%1$s code: %2$s', 'bookalia' ), bookalia_term( 'booking', 'singular', true ), $code );
	}
}
