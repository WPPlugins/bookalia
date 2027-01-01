<?php
/**
 * Google Calendar advanced settings and the rules that use them.
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

defined( 'ABSPATH' ) || exit;

/**
 * Plain rules with no outside calls, so they are easy to test: which settings exist and their
 * defaults, filling event title and text templates, which booking statuses make events, which
 * Google events block time, buffers around Google events, and what to do when a Bookalia event
 * was moved or deleted in Google.
 */
final class GoogleRules {

	/**
	 * What happens to a booking's event.
	 */
	public const PUSH   = 'push';
	public const REMOVE = 'remove';
	public const CANCEL = 'cancel';

	/**
	 * What to do with a change made in Google.
	 */
	public const NONE   = 'none';
	public const UPDATE = 'update';
	public const ASK    = 'ask';
	public const IGNORE = 'ignore';

	/**
	 * Google's event colours, by id.
	 */
	public const COLORS = array( '1', '2', '3', '4', '5', '6', '7', '8', '9', '10', '11' );

	/**
	 * Advanced settings and their defaults. The defaults keep how sync worked before.
	 *
	 * @return array
	 */
	public static function defaults(): array {
		return array(
			'busy_calendars' => array(),
			'title'          => '',
			'description'    => '',
			'where'          => 'auto',
			'color'          => '',
			'send_confirmed' => true,
			'send_pending'   => true,
			'cancelled'      => 'delete',
			'invite'         => false,
			'reminders'      => 'default',
			'reminder_min'   => 30,
			'all_day'        => 'mark',
			'ignore_free'    => true,
			'buffer_before'  => 0,
			'buffer_after'   => 0,
			'days_back'      => 1,
			'days_ahead'     => 0,
			'google_changes' => self::ASK,
		);
	}

	/**
	 * The title template used when the owner leaves it empty.
	 *
	 * @return string
	 */
	public static function default_title(): string {
		return '{service_name}: {customer_full_name}';
	}

	/**
	 * The description template used when the owner leaves it empty.
	 *
	 * @return string
	 */
	public static function default_description(): string {
		return implode(
			"\n",
			array(
				'{customer_full_name}',
				'{customer_phone}',
				'{customer_email}',
				'{customer_note}',
				'{service_extras}',
				/* translators: {booking_id} stays as it is: it is filled with the booking code. */
				__( 'Code: {booking_id}', 'bookalia' ),
				'{manage_booking_link}',
			)
		);
	}

	/**
	 * Clean advanced settings. Unknown or wrong values fall back to the default.
	 *
	 * @param array $in Values.
	 * @return array Every advanced setting.
	 */
	public static function clean( array $in ): array {
		$d   = self::defaults();
		$out = array();

		$cals = array();
		foreach ( (array) ( $in['busy_calendars'] ?? array() ) as $id ) {
			$id = trim( \Bookalia\Support\HookInput::raw( $id ) );
			if ( '' !== $id && strlen( $id ) <= 500 && ! preg_match( '/[\s<>"]/', $id ) ) {
				$cals[] = $id;
			}
		}
		$out['busy_calendars'] = array_values( array_unique( array_slice( $cals, 0, 20 ) ) );

		foreach ( array(
			'title'       => 300,
			'description' => 4000,
		) as $key => $max ) {
			$text        = str_replace( array( "\r\n", "\r" ), "\n", is_scalar( $in[ $key ] ?? '' ) ? (string) ( $in[ $key ] ?? '' ) : '' );
			$text        = 'title' === $key ? trim( preg_replace( '/\s+/', ' ', $text ) ) : trim( $text );
			$out[ $key ] = self::cut( wp_strip_all_tags( $text ), $max );
		}

		$out['where']          = self::pick( $in['where'] ?? '', array( 'auto', 'business', 'online', 'customer', 'none' ), $d['where'] );
		$color                 = is_scalar( $in['color'] ?? '' ) ? (string) ( $in['color'] ?? '' ) : '';
		$out['color']          = in_array( $color, self::COLORS, true ) ? $color : '';
		$out['cancelled']      = self::pick( $in['cancelled'] ?? '', array( 'delete', 'keep' ), $d['cancelled'] );
		$out['reminders']      = self::pick( $in['reminders'] ?? '', array( 'default', 'none', 'custom' ), $d['reminders'] );
		$out['all_day']        = self::pick( $in['all_day'] ?? '', array( 'mark', 'always', 'never' ), $d['all_day'] );
		$out['google_changes'] = self::pick( $in['google_changes'] ?? '', array( self::UPDATE, self::ASK, self::IGNORE ), $d['google_changes'] );

		foreach ( array( 'send_confirmed', 'send_pending', 'invite', 'ignore_free' ) as $key ) {
			$out[ $key ] = array_key_exists( $key, $in ) ? self::flag( $in[ $key ] ) : $d[ $key ];
		}

		$out['reminder_min']  = self::number( $in['reminder_min'] ?? $d['reminder_min'], 0, 40320 );
		$out['buffer_before'] = self::number( $in['buffer_before'] ?? 0, 0, 240 );
		$out['buffer_after']  = self::number( $in['buffer_after'] ?? 0, 0, 240 );
		$out['days_back']     = self::number( $in['days_back'] ?? $d['days_back'], 0, 30 );
		$out['days_ahead']    = self::number( $in['days_ahead'] ?? 0, 0, 400 );
		return $out;
	}

	/**
	 * Fill a template's {placeholders}. Unknown ones become empty. A line whose placeholders
	 * are all empty is dropped (so "Note: {customer_note}" goes away without a note), and so
	 * are empty lines, so the event text stays tidy.
	 *
	 * @param string                $template Template.
	 * @param array<string, string> $values   Placeholder values.
	 * @return string
	 */
	public static function render( string $template, array $values ): string {
		$lines = array();
		foreach ( explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $template ) ) as $line ) {
			$found  = 0;
			$filled = 0;
			$text   = preg_replace_callback(
				'/\{([a-z0-9_]+)\}/',
				static function ( array $m ) use ( $values, &$found, &$filled ): string {
					++$found;
					$value = isset( $values[ $m[1] ] ) && is_scalar( $values[ $m[1] ] ) ? trim( (string) $values[ $m[1] ] ) : '';
					if ( '' !== $value ) {
						++$filled;
					}
					return $value;
				},
				$line
			);
			$text   = rtrim( (string) $text );
			if ( '' === trim( $text ) || ( $found > 0 && 0 === $filled ) ) {
				continue;
			}
			$lines[] = $text;
		}
		return trim( implode( "\n", $lines ) );
	}

	/**
	 * The event title for a booking.
	 *
	 * @param array                 $settings Advanced settings.
	 * @param array<string, string> $values   Placeholder values.
	 * @return string
	 */
	public static function title( array $settings, array $values ): string {
		$template = '' !== (string) ( $settings['title'] ?? '' ) ? (string) $settings['title'] : self::default_title();
		$title    = trim( preg_replace( '/\s+/', ' ', self::render( $template, $values ) ) );
		$title    = trim( $title, " \t:,-" );
		return '' !== $title ? self::cut( $title, 1000 ) : (string) ( $values['service_name'] ?? '' );
	}

	/**
	 * The event text for a booking.
	 *
	 * @param array                 $settings Advanced settings.
	 * @param array<string, string> $values   Placeholder values.
	 * @return string
	 */
	public static function description( array $settings, array $values ): string {
		$template = '' !== (string) ( $settings['description'] ?? '' ) ? (string) $settings['description'] : self::default_description();
		return self::cut( self::render( $template, $values ), 8000 );
	}

	/**
	 * The event place. Falls back to where the booking happens when the chosen one is empty.
	 *
	 * @param array                 $settings Advanced settings.
	 * @param array<string, string> $values   Placeholder values.
	 * @return string
	 */
	public static function where( array $settings, array $values ): string {
		$auto = (string) ( $values['booking_where'] ?? '' );
		switch ( (string) ( $settings['where'] ?? 'auto' ) ) {
			case 'none':
				return '';
			case 'business':
				$pick = trim( (string) ( $values['business_address'] ?? '' ) );
				break;
			case 'online':
				$pick = trim( (string) ( $values['meeting_link'] ?? '' ) );
				break;
			case 'customer':
				$pick = trim( (string) ( $values['customer_address'] ?? '' ) );
				break;
			default:
				$pick = '';
		}
		if ( '' === $pick ) {
			$link = trim( (string) ( $values['meeting_link'] ?? '' ) );
			$pick = '' !== $auto ? $auto : $link;
		}
		return self::cut( $pick, 1000 );
	}

	/**
	 * What to do with a booking's event for its status.
	 *
	 * @param bool  $exists   Whether the booking still exists.
	 * @param bool  $holds    Whether its status holds time (cancelled and declined do not).
	 * @param bool  $pending  Whether its status waits for the owner to confirm.
	 * @param array $settings Advanced settings.
	 * @return string push, remove or cancel (keep the event, marked cancelled).
	 */
	public static function action( bool $exists, bool $holds, bool $pending, array $settings ): string {
		if ( ! $exists ) {
			return self::REMOVE;
		}
		if ( ! $holds ) {
			return 'keep' === ( $settings['cancelled'] ?? 'delete' ) ? self::CANCEL : self::REMOVE;
		}
		if ( $pending ) {
			return ! empty( $settings['send_pending'] ) ? self::PUSH : self::REMOVE;
		}
		return ! array_key_exists( 'send_confirmed', $settings ) || ! empty( $settings['send_confirmed'] ) ? self::PUSH : self::REMOVE;
	}

	/**
	 * The reminders part of an event, or null to leave the calendar's own default.
	 *
	 * @param array $settings Advanced settings.
	 * @return array|null
	 */
	public static function reminders( array $settings ): ?array {
		$mode = (string) ( $settings['reminders'] ?? 'default' );
		if ( 'none' === $mode ) {
			return array(
				'useDefault' => false,
				'overrides'  => array(),
			);
		}
		if ( 'custom' === $mode ) {
			return array(
				'useDefault' => false,
				'overrides'  => array(
					array(
						'method'  => 'popup',
						'minutes' => self::number( $settings['reminder_min'] ?? 30, 0, 40320 ),
					),
				),
			);
		}
		return null;
	}

	/**
	 * Whether a Google event blocks free times.
	 *
	 * @param array $item     Event from Google: status, transparency, start, end.
	 * @param array $settings Advanced settings.
	 * @return bool
	 */
	public static function blocks( array $item, array $settings ): bool {
		if ( 'cancelled' === ( $item['status'] ?? '' ) ) {
			return false;
		}
		$free    = 'transparent' === ( $item['transparency'] ?? '' );
		$all_day = empty( $item['start']['dateTime'] ) && ! empty( $item['start']['date'] );
		if ( $all_day ) {
			$mode = (string) ( $settings['all_day'] ?? 'mark' );
			if ( 'always' === $mode ) {
				return true;
			}
			if ( 'never' === $mode ) {
				return false;
			}
		}
		if ( $free ) {
			return ! array_key_exists( 'ignore_free', $settings ) ? false : empty( $settings['ignore_free'] );
		}
		return true;
	}

	/**
	 * Add the buffers to a Google busy time. All day events keep their own edges.
	 *
	 * @param int   $start    Start timestamp.
	 * @param int   $end      End timestamp.
	 * @param array $settings Advanced settings.
	 * @param bool  $all_day  Whether it is an all day event.
	 * @return array{0: int, 1: int}
	 */
	public static function pad( int $start, int $end, array $settings, bool $all_day = false ): array {
		if ( $all_day ) {
			return array( $start, $end );
		}
		$before = self::number( $settings['buffer_before'] ?? 0, 0, 240 );
		$after  = self::number( $settings['buffer_after'] ?? 0, 0, 240 );
		return array( $start - $before * 60, $end + $after * 60 );
	}

	/**
	 * How far back and ahead to read the calendar, in days.
	 *
	 * @param array $settings     Advanced settings.
	 * @param int   $bookable_max How far ahead people can book, in days.
	 * @return array{0: int, 1: int} Days back, days ahead.
	 */
	public static function window( array $settings, int $bookable_max ): array {
		$back  = self::number( $settings['days_back'] ?? 1, 0, 30 );
		$ahead = self::number( $settings['days_ahead'] ?? 0, 0, 400 );
		if ( 0 === $ahead ) {
			$ahead = min( 400, max( 1, $bookable_max ) + 2 );
		}
		return array( $back, $ahead );
	}

	/**
	 * Compare a booking with its event in Google and say what to do.
	 *
	 * @param array $booking  Booking: status holds time (`holds`), start (ISO time).
	 * @param array $event    Google event: status, start.
	 * @param array $settings Advanced settings.
	 * @return array{action: string, kind: string, start: int}
	 */
	public static function change( array $booking, array $event, array $settings ): array {
		$none = array(
			'action' => self::NONE,
			'kind'   => '',
			'start'  => 0,
		);
		if ( ! $booking || ! $event || ( array_key_exists( 'holds', $booking ) && ! $booking['holds'] ) ) {
			return $none;
		}
		if ( 'cancelled' === ( $event['status'] ?? '' ) ) {
			$kind  = 'deleted';
			$start = 0;
		} else {
			if ( empty( $event['start']['dateTime'] ) ) {
				// Made all day in Google. There is no time to move to, so leave it.
				return $none;
			}
			$start = strtotime( (string) $event['start']['dateTime'] );
			$was   = strtotime( (string) ( $booking['start'] ?? '' ) );
			if ( false === $start || false === $was || $start === $was ) {
				return $none;
			}
			$kind = 'moved';
		}
		$mode = (string) ( $settings['google_changes'] ?? self::ASK );
		return array(
			'action' => in_array( $mode, array( self::UPDATE, self::ASK, self::IGNORE ), true ) ? $mode : self::ASK,
			'kind'   => $kind,
			'start'  => (int) $start,
		);
	}

	/**
	 * A Google answer code in plain words, with how to fix it.
	 *
	 * @param int $code HTTP status.
	 * @return string
	 */
	public static function explain( int $code ): string {
		switch ( $code ) {
			case 401:
				return __( 'Google did not accept the connection. Press Disconnect, then connect again.', 'bookalia' );
			case 403:
				return __( 'Google did not allow this. Check that the Google Calendar API is turned on in your Google Cloud project, and that you can edit this calendar. Then press Sync now.', 'bookalia' );
			case 404:
			case 410:
				return __( 'Google could not find the calendar. Pick another calendar and save.', 'bookalia' );
			case 429:
				return __( 'Google asked us to slow down. Bookalia tries again in a few minutes. Nothing to do.', 'bookalia' );
			default:
				if ( $code >= 500 ) {
					return __( 'Google had a problem on its side. Bookalia tries again in a few minutes. Nothing to do.', 'bookalia' );
				}
				return __( 'Google did not save the event. Check that the calendar still exists, then press Sync now.', 'bookalia' );
		}
	}

	/**
	 * A whole number between two limits.
	 *
	 * @param mixed $value Value.
	 * @param int   $min   Smallest.
	 * @param int   $max   Largest.
	 * @return int
	 */
	private static function number( $value, int $min, int $max ): int {
		return max( $min, min( $max, (int) ( is_numeric( $value ) ? $value : 0 ) ) );
	}

	/**
	 * A yes or no.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function flag( $value ): bool {
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'true', 'yes', 'on' ), true );
		}
		return (bool) $value;
	}

	/**
	 * One of a list, or the fallback.
	 *
	 * @param mixed    $value    Value.
	 * @param string[] $allowed  Allowed values.
	 * @param string   $fallback Fallback.
	 * @return string
	 */
	private static function pick( $value, array $allowed, string $fallback ): string {
		$value = is_scalar( $value ) ? (string) $value : '';
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * Cut text to a length, by characters.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 * @return string
	 */
	private static function cut( string $text, int $max ): string {
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
	}
}
