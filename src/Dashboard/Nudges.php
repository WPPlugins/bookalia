<?php
/**
 * What Lia brings to the Dashboard greeting: the things to look at now, most urgent first.
 * Each message has a stable id, so the screen can tell when something is new.
 *
 * The built-in messages come from Bookalia's own data only (see Facts). Add-ons can add their own with
 * the `bookalia_dashboard_nudges` filter (waiting list, reviews and more).
 *
 * @package Bookalia
 */

namespace Bookalia\Dashboard;

defined( 'ABSPATH' ) || exit;

/**
 * Lia's messages.
 */
final class Nudges {

	/**
	 * Most messages at once.
	 */
	public const MAX = 8;

	/**
	 * Tones: bad (red, urgent), warn (orange, waiting), good (green), info (slate).
	 */
	public const TONES = array( 'bad', 'warn', 'good', 'info' );

	/**
	 * Lia's poses a message may use.
	 */
	public const POSES = array( 'point', 'cheer', 'search', 'wave', 'sit' );

	/**
	 * One message.
	 *
	 * @param string $key    What it is about (part of the id).
	 * @param int    $weight Higher shows first.
	 * @param string $text   Short headline.
	 * @param string $detail One more line.
	 * @param string $link   Admin screen (like "appointments") or address.
	 * @param string $label  Button text.
	 * @param string $tone   bad, warn, good or info.
	 * @param string $pose   Lia's pose.
	 * @return array
	 */
	public static function make( string $key, int $weight, string $text, string $detail, string $link, string $label, string $tone = 'info', string $pose = 'point' ): array {
		return array(
			'id'     => substr( md5( $key . '|' . $text ), 0, 10 ),
			'weight' => $weight,
			'text'   => $text,
			'detail' => $detail,
			'link'   => $link,
			'label'  => $label,
			'tone'   => in_array( $tone, self::TONES, true ) ? $tone : 'info',
			'pose'   => in_array( $pose, self::POSES, true ) ? $pose : 'point',
		);
	}

	/**
	 * Clean, sort by weight, keep at most eight, and say "all clear" when there is nothing.
	 *
	 * @param array $items Messages.
	 * @return array
	 */
	public static function order( array $items ): array {
		$items = array_values(
			array_filter(
				$items,
				static fn( $n ) => is_array( $n ) && '' !== (string) ( $n['text'] ?? '' ) && '' !== (string) ( $n['id'] ?? '' )
			)
		);
		usort( $items, static fn( $a, $b ) => (int) ( $b['weight'] ?? 0 ) <=> (int) ( $a['weight'] ?? 0 ) );
		$items = array_slice( $items, 0, self::MAX );
		if ( ! $items ) {
			$items[] = self::make( 'clear', 0, __( 'All clear for now.', 'bookalia' ), __( 'Nothing is waiting for you. I will come back when something needs you.', 'bookalia' ), 'calendar', __( 'Open the calendar', 'bookalia' ), 'good', 'cheer' );
		}
		return $items;
	}

	/**
	 * Everything Lia could say to this person now.
	 *
	 * @return array
	 */
	public static function all(): array {
		$facts = Facts::get();
		/**
		 * Lia's messages on the Dashboard. Add one with Nudges::make().
		 *
		 * @param array $items Messages.
		 * @param array $facts The facts they were built from.
		 */
		return self::order( (array) apply_filters( 'bookalia_dashboard_nudges', self::from_facts( $facts ), $facts ) );
	}

	/**
	 * Free's messages from the facts.
	 *
	 * @param array $f Facts (see Facts::get()).
	 * @return array
	 */
	public static function from_facts( array $f ): array {
		$out      = array();
		$booking  = bookalia_term( 'booking' );
		$bookings = bookalia_term( 'booking', 'plural' );

		$pending = (int) ( $f['pending'] ?? 0 );
		if ( $pending ) {
			$out[] = self::make(
				'pending' . $pending,
				90,
				/* translators: 1: number, 2: business word for booking or bookings. */
				sprintf( _n( '%1$d %2$s waits for your answer.', '%1$d %2$s wait for your answer.', $pending, 'bookalia' ), $pending, 1 === $pending ? $booking : $bookings ),
				__( 'They get a message as soon as you confirm.', 'bookalia' ),
				'appointments?tab=pending',
				__( 'Review now', 'bookalia' ),
				'bad',
				'point'
			);
		}

		$failed = (int) ( $f['failed'] ?? 0 );
		if ( $failed && ! empty( $f['money'] ) ) {
			$out[] = self::make(
				'failed' . $failed,
				85,
				/* translators: %d: payments. */
				sprintf( _n( '%d online payment failed this week.', '%d online payments failed this week.', $failed, 'bookalia' ), $failed ),
				__( 'Ask them to pay again from the booking link, or take payment at the visit.', 'bookalia' ),
				'payments',
				__( 'See payments', 'bookalia' ),
				'bad',
				'search'
			);
		}

		$soon = (array) ( $f['soon'] ?? array() );
		if ( ! empty( $soon['count'] ) && ! empty( $soon['first'] ) ) {
			$first = (array) $soon['first'];
			$out[] = self::make(
				'soon' . $first['id'],
				75,
				/* translators: 1: customer name, 2: minutes. */
				sprintf( _n( '%1$s comes in %2$d minute.', '%1$s comes in %2$d minutes.', (int) $first['in_min'], 'bookalia' ), $first['customer'], (int) $first['in_min'] ),
				(int) $soon['count'] > 1
					/* translators: 1: service, 2: number of other bookings soon. */
					? sprintf( _n( '%1$s. %2$d more starts within the hour.', '%1$s. %2$d more start within the hour.', (int) $soon['count'] - 1, 'bookalia' ), $first['service'], (int) $soon['count'] - 1 )
					: (string) $first['service'],
				'calendar',
				__( 'Open the calendar', 'bookalia' ),
				'warn',
				'point'
			);
		}

		$unpaid = (array) ( $f['unpaid_today'] ?? array() );
		if ( ! empty( $unpaid['count'] ) && ! empty( $f['money'] ) ) {
			$n     = (int) $unpaid['count'];
			$out[] = self::make(
				'unpaid' . $n,
				65,
				/* translators: 1: number, 2: business word, 3: money due. */
				sprintf( _n( '%1$d %2$s today is not paid yet, %3$s due.', '%1$d %2$s today are not paid yet, %3$s due.', $n, 'bookalia' ), $n, 1 === $n ? $booking : $bookings, $unpaid['label'] ),
				__( 'Take payment when they arrive.', 'bookalia' ),
				'appointments',
				/* translators: %s: business word for bookings. */
				sprintf( __( 'See %s', 'bookalia' ), $bookings ),
				'warn',
				'search'
			);
		}

		$changes   = (array) ( $f['changes'] ?? array() );
		$cancelled = (int) ( $changes['cancelled'] ?? 0 );
		$moved     = (int) ( $changes['moved'] ?? 0 );
		if ( $cancelled ) {
			$out[] = self::make(
				'cxl' . $cancelled,
				60,
				/* translators: 1: number, 2: business word for booking or bookings. */
				sprintf( _n( '%1$d %2$s was cancelled since yesterday.', '%1$d %2$s were cancelled since yesterday.', $cancelled, 'bookalia' ), $cancelled, 1 === $cancelled ? $booking : $bookings ),
				__( 'Those times are open again for someone else.', 'bookalia' ),
				'appointments?tab=cancelled',
				__( 'See who', 'bookalia' ),
				'warn',
				'search'
			);
		}
		if ( $moved ) {
			$out[] = self::make(
				'moved' . $moved,
				45,
				/* translators: 1: number, 2: business word for booking or bookings. */
				sprintf( _n( '%1$d %2$s was moved since yesterday.', '%1$d %2$s were moved since yesterday.', $moved, 'bookalia' ), $moved, 1 === $moved ? $booking : $bookings ),
				__( 'Check the new times in your calendar.', 'bookalia' ),
				'calendar',
				__( 'Open the calendar', 'bookalia' ),
				'info',
				'point'
			);
		}

		$off = (array) ( $f['days_off'] ?? array() );
		if ( ! empty( $off['count'] ) && '' !== (string) ( $off['first'] ?? '' ) ) {
			$out[] = self::make(
				'off' . $off['first'] . $off['count'],
				30,
				/* translators: %d: days. */
				sprintf( _n( '%d day off in the next two weeks.', '%d days off in the next two weeks.', (int) $off['count'], 'bookalia' ), (int) $off['count'] ),
				/* translators: %s: date. */
				sprintf( __( 'The first one is %s.', 'bookalia' ), self::date( (string) $off['first'] ) ),
				'staff',
				__( 'Check days off', 'bookalia' ),
				'info',
				'point'
			);
		}

		$empty = (array) ( $f['empty_days'] ?? array() );
		if ( ! empty( $empty['count'] ) && '' !== (string) ( $empty['first'] ?? '' ) ) {
			$out[] = self::make(
				'empty' . $empty['first'] . $empty['count'],
				25,
				/* translators: 1: days, 2: business word for bookings. */
				sprintf( _n( '%1$d working day this week has no %2$s yet.', '%1$d working days this week have no %2$s yet.', (int) $empty['count'], 'bookalia' ), (int) $empty['count'], $bookings ),
				/* translators: %s: date. */
				sprintf( __( 'Starting %s. Share your booking link to fill it.', 'bookalia' ), self::date( (string) $empty['first'] ) ),
				'pages',
				__( 'Get my link', 'bookalia' ),
				'info',
				'search'
			);
		}

		$new = (int) ( $f['new_week'] ?? 0 );
		if ( $new ) {
			$out[] = self::make(
				'new' . $new,
				20,
				/* translators: 1: number, 2: business word for customer or customers. */
				sprintf( _n( '%1$d new %2$s this week!', '%1$d new %2$s this week!', $new, 'bookalia' ), $new, 1 === $new ? bookalia_term( 'customer' ) : bookalia_term( 'customer', 'plural' ) ),
				__( 'A warm welcome helps them come back.', 'bookalia' ),
				'customers',
				__( 'Say hello', 'bookalia' ),
				'good',
				'cheer'
			);
		}

		// Nobody can book without a service shown online: urgent.
		if ( 0 === (int) ( $f['bookable'] ?? -1 ) ) {
			$out[] = self::make(
				'bookable0',
				// Below a booking waiting for an answer (90): that one already has a person waiting.
				88,
				/* translators: %s: business word for service. */
				sprintf( __( 'Add a %s people can book online.', 'bookalia' ), bookalia_term( 'service' ) ),
				/* translators: %s: business word for bookings. */
				sprintf( __( 'Until then nobody can make %s on your website.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
				'services',
				__( 'Do it now', 'bookalia' ),
				'bad',
				'point'
			);
		}

		// The What's next steps (Setup\NextSteps::unfinished(), add-ons add more with bookalia_next_steps).
		$left = array_values( array_filter( (array) ( $f['setup'] ?? array() ), static fn( $s ) => is_array( $s ) && empty( $s['done'] ) && ! empty( $s['id'] ) ) );
		if ( $left ) {
			$first = $left[0];
			$n     = count( $left );
			$item  = self::make(
				'setup' . $n . $first['id'],
				40,
				/* translators: %d: steps. */
				sprintf( _n( '%d setup step is not finished.', '%d setup steps are not finished.', $n, 'bookalia' ), $n ),
				'' !== (string) ( $first['title'] ?? '' ) ? (string) $first['title'] . '. ' . (string) ( $first['text'] ?? '' ) : (string) ( $first['text'] ?? '' ),
				'' !== (string) ( $first['go'] ?? '' ) ? (string) $first['go'] : 'dashboard',
				__( 'Do it now', 'bookalia' ),
				'info',
				'point'
			);
			// A step with no data to check is ticked when it is opened, like in the checklist.
			if ( ! empty( $first['manual'] ) ) {
				$item['mark'] = sanitize_key( (string) $first['id'] );
			}
			$out[] = $item;
		}
		return $out;
	}

	/**
	 * A date in the site's words, like "Mon 8 Dec".
	 *
	 * @param string $ymd Y-m-d.
	 * @return string
	 */
	private static function date( string $ymd ): string {
		$t = strtotime( $ymd . ' 12:00:00 UTC' );
		return false === $t ? $ymd : (string) wp_date( 'D j M', $t, new \DateTimeZone( 'UTC' ) );
	}
}
