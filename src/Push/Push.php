<?php
/**
 * Push notifications to the installed Bookalia app, also when it is closed or the phone is locked.
 *
 * @package Bookalia
 */

namespace Bookalia\Push;

use Bookalia\Admin\WebApp;
use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Core\Capabilities;
use DateTimeImmutable;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is sent before a person turns on notifications on a device: that is the opt-in for the
 * browser's push service. Events are queued with Action Scheduler and sent in the background.
 *
 * Everyone who can open Bookalia may turn on notifications, and gets the events of the areas
 * they may see. Add-ons can adjust who gets what with the bookalia_push_can_use and
 * bookalia_push_allowed filters, and add events with bookalia_push_events.
 */
final class Push {

	public const HOOK       = 'bookalia_push_send';
	public const GROUP      = 'bookalia';
	public const QUIET_META = 'bookalia_push_quiet';

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'deliver' ), 10, 2 );
		add_action( 'bookalia_push_notify', array( self::class, 'notify' ), 10, 2 );
		add_action( 'bookalia_booking_created', array( self::class, 'on_created' ), 20, 2 );
		add_action( 'bookalia_booking_status', array( self::class, 'on_status' ), 20, 3 );
		add_action( 'bookalia_booking_moved', array( self::class, 'on_moved' ), 20, 2 );
		add_action( 'bookalia_booking_checked_in', array( self::class, 'on_checked_in' ), 20, 1 );
		add_action( 'bookalia_booking_paid', array( self::class, 'on_paid' ), 20, 1 );
		add_action( 'bookalia_payment_failed', array( self::class, 'on_payment_failed' ), 20, 1 );
		add_action( 'delete_user', array( Subscriptions::class, 'delete_user' ) );
		add_action( 'remove_user_from_blog', array( Subscriptions::class, 'delete_user' ) );
	}

	/**
	 * Whether this person may turn on notifications: everyone who can open Bookalia.
	 *
	 * @param int $user_id Person.
	 * @return bool
	 */
	public static function can_use( int $user_id ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		if ( user_can( $user_id, Capabilities::MANAGE ) ) {
			return true;
		}
		/**
		 * Whether a person who does not manage Bookalia may turn on notifications. The default
		 * is whether they may open the Bookalia dashboard.
		 *
		 * @param bool $can     Allowed.
		 * @param int  $user_id Person.
		 */
		return (bool) apply_filters( 'bookalia_push_can_use', user_can( $user_id, Capabilities::cap( 'dashboard', 'view' ) ), $user_id );
	}

	/**
	 * Whether this person may get this event. People who manage Bookalia get everything; others
	 * get the events of the areas they may see, never the owner only events.
	 *
	 * @param int    $user_id Person.
	 * @param string $event   Event key.
	 * @param array  $data    Event data (booking_id, staff_id and more).
	 * @return bool
	 */
	public static function allowed( int $user_id, string $event, array $data ): bool {
		if ( user_can( $user_id, Capabilities::MANAGE ) ) {
			return true;
		}
		$events = Events::all();
		if ( ! isset( $events[ $event ] ) || $events[ $event ]['owner'] || ! self::can_use( $user_id ) ) {
			return false;
		}
		/**
		 * Whether a person who does not manage Bookalia gets this event. The default is whether
		 * they may see the event's area (for example bookings). Add-ons can narrow this, for
		 * example to a person's own bookings.
		 *
		 * @param bool   $allowed Allowed.
		 * @param int    $user_id Person.
		 * @param string $event   Event key.
		 * @param array  $data    Event data.
		 */
		return (bool) apply_filters( 'bookalia_push_allowed', user_can( $user_id, Capabilities::cap( $events[ $event ]['area'], 'view' ) ), $user_id, $event, $data );
	}

	/**
	 * A person's quiet hours.
	 *
	 * @param int $user_id Person.
	 * @return array{on: bool, from: string, to: string}
	 */
	public static function quiet_hours( int $user_id ): array {
		$saved = get_user_meta( $user_id, self::QUIET_META, true );
		$saved = is_array( $saved ) ? $saved : array();
		$time  = static fn( $v, $d ) => is_string( $v ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $v ) ? $v : $d;
		return array(
			'on'   => ! empty( $saved['on'] ),
			'from' => $time( $saved['from'] ?? '', '22:00' ),
			'to'   => $time( $saved['to'] ?? '', '07:00' ),
		);
	}

	/**
	 * Whether a time falls in quiet hours. Ranges can pass midnight (22:00 to 07:00).
	 *
	 * @param array             $quiet on, from, to.
	 * @param DateTimeImmutable $now   Time in the business time zone.
	 * @return bool
	 */
	public static function in_quiet( array $quiet, DateTimeImmutable $now ): bool {
		if ( empty( $quiet['on'] ) || $quiet['from'] === $quiet['to'] ) {
			return false;
		}
		$t = $now->format( 'H:i' );
		return $quiet['from'] < $quiet['to'] ? ( $t >= $quiet['from'] && $t < $quiet['to'] ) : ( $t >= $quiet['from'] || $t < $quiet['to'] );
	}

	/**
	 * Whether one device gets this event now.
	 *
	 * @param array  $sub   Subscription.
	 * @param string $event Event key.
	 * @param array  $data  Event data.
	 * @param int    $now   Unix time.
	 * @return bool
	 */
	public static function wants( array $sub, string $event, array $data, int $now ): bool {
		$user = (int) $sub['user_id'];
		if ( ! in_array( $event, (array) $sub['events'], true ) ) {
			return false;
		}
		// Things a person did themselves never notify them, and a message for one person
		// (only_user) goes only to them.
		if ( ( ! empty( $data['actor'] ) && (int) $data['actor'] === $user ) || ( ! empty( $data['only_user'] ) && (int) $data['only_user'] !== $user ) ) {
			return false;
		}
		if ( ! self::allowed( $user, $event, $data ) ) {
			return false;
		}
		$zone = AvailabilityLoader::timezone( '' );
		return ! self::in_quiet( self::quiet_hours( $user ), ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone ) );
	}

	/**
	 * Queue an event. Nothing is queued when no device is signed up.
	 *
	 * @param string $event Event key.
	 * @param array  $data  booking_id, staff_id, title, body, link (#/screen), tag, actor.
	 * @return void
	 */
	public static function notify( $event, $data = array() ): void {
		$event = sanitize_key( (string) $event );
		if ( '' === $event || ! Subscriptions::any() ) {
			return;
		}
		$data = is_array( $data ) ? $data : array();
		if ( ! isset( $data['actor'] ) ) {
			$data['actor'] = get_current_user_id();
		}
		$args = array( $event, $data );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, $args, self::GROUP );
			return;
		}
		wp_schedule_single_event( time(), self::HOOK, $args );
	}

	/**
	 * Send a queued event to every device that wants it.
	 *
	 * @param string $event Event key.
	 * @param array  $data  Event data.
	 * @return int How many devices got it.
	 */
	public static function deliver( $event, $data = array() ): int {
		$event = (string) $event;
		$data  = is_array( $data ) ? $data : array();
		$keys  = Keys::get();
		if ( ! $keys ) {
			return 0;
		}
		$sent = 0;
		$now  = time();
		foreach ( Subscriptions::all() as $sub ) {
			if ( ! self::wants( $sub, $event, $data, $now ) ) {
				continue;
			}
			$message = self::message_for( (int) $sub['user_id'], $event, $data );
			if ( ! $message ) {
				continue;
			}
			if ( self::push( $sub, $message, $keys ) ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Send one message to one device and look after the answer: dead devices are removed.
	 *
	 * @param array      $sub     Subscription.
	 * @param array      $message title, body, url, tag.
	 * @param array|null $keys    VAPID keys.
	 * @param string     $urgency Urgency.
	 * @return bool Sent.
	 */
	public static function push( array $sub, array $message, ?array $keys = null, string $urgency = 'normal' ): bool {
		$keys = $keys ? $keys : Keys::get();
		if ( ! $keys ) {
			return false;
		}
		$payload = (string) wp_json_encode( $message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		/**
		 * Short-circuit sending, for tests or another transport. Return an HTTP status to skip
		 * the real request.
		 *
		 * @param int|null $status  Null to send.
		 * @param array    $sub     Subscription.
		 * @param string   $payload Message JSON.
		 */
		$status = apply_filters( 'bookalia_push_pre_send', null, $sub, $payload );
		$status = null === $status ? WebPush::send( $sub, $payload, $keys, 86400, $urgency ) : (int) $status;
		return self::handle_status( $sub, $status );
	}

	/**
	 * Act on the push service's answer.
	 *
	 * @param array $sub    Subscription.
	 * @param int   $status HTTP status.
	 * @return bool Sent.
	 */
	public static function handle_status( array $sub, int $status ): bool {
		if ( $status >= 200 && $status < 300 ) {
			Subscriptions::touch( (int) $sub['id'] );
			return true;
		}
		// The device turned notifications off or the browser was removed.
		if ( 404 === $status || 410 === $status ) {
			Subscriptions::delete( (int) $sub['id'] );
		}
		return false;
	}

	/**
	 * The message for one person, in their own admin language.
	 *
	 * @param int    $user_id Person.
	 * @param string $event   Event key.
	 * @param array  $data    Event data.
	 * @return array|null
	 */
	private static function message_for( int $user_id, string $event, array $data ): ?array {
		$switched = function_exists( 'switch_to_user_locale' ) && switch_to_user_locale( $user_id );
		$message  = self::message( $event, $data );
		if ( $switched ) {
			restore_previous_locale();
		}
		return $message;
	}

	/**
	 * Build the title, text and link of a message.
	 *
	 * @param string $event Event key.
	 * @param array  $data  Event data.
	 * @return array|null title, body, url, tag, event.
	 */
	public static function message( string $event, array $data ): ?array {
		$booking = ! empty( $data['booking_id'] ) ? ( new BookingRepository() )->find( (int) $data['booking_id'] ) : null;
		$title   = (string) ( $data['title'] ?? '' );
		$body    = (string) ( $data['body'] ?? '' );
		$link    = (string) ( $data['link'] ?? '' );
		if ( $booking ) {
			$when  = self::when( $booking );
			$line  = sprintf( /* translators: 1: customer name, 2: service name, 3: day and time. */ __( '%1$s, %2$s, %3$s', 'bookalia' ), $booking['customer'], $booking['service'], $when );
			$auto  = array(
				/* translators: %s: business word for booking. */
				'booking_new'       => sprintf( __( 'New %s', 'bookalia' ), bookalia_term( 'booking' ) ),
				/* translators: %s: business word for booking. */
				'booking_pending'   => sprintf( __( 'New %s to confirm', 'bookalia' ), bookalia_term( 'booking' ) ),
				/* translators: %s: business word for booking. */
				'booking_moved'     => sprintf( __( '%s moved', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				/* translators: %s: business word for booking. */
				'booking_cancelled' => sprintf( __( '%s cancelled', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				'no_show'           => __( 'No-show', 'bookalia' ),
				/* translators: %s: business word for customer. */
				'checked_in'        => sprintf( __( '%s checked in', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) ),
				'payment_received'  => __( 'Payment received', 'bookalia' ),
				'payment_failed'    => __( 'Payment failed', 'bookalia' ),
			);
			$title = '' !== $title ? $title : (string) ( $auto[ $event ] ?? '' );
			$body  = '' !== $body ? $body : $line;
			$link  = '' !== $link ? $link : '#/appointments?booking=' . (int) $booking['id'];
		}
		if ( 'test' === $event ) {
			$title = __( 'Bookalia notifications are on', 'bookalia' );
			$body  = __( 'This is a test. You will see alerts like this one on this device.', 'bookalia' );
			$link  = '#/devicealerts';
		}
		$message = array(
			'title' => wp_strip_all_tags( $title ),
			'body'  => wp_strip_all_tags( $body ),
			'url'   => WebApp::scope() . self::clean_link( $link ),
			'tag'   => sanitize_key( (string) ( $data['tag'] ?? ( $booking ? 'booking-' . $booking['id'] : $event ) ) ),
			'event' => $event,
		);
		/**
		 * Filter a push message before it is sent. Return null to send nothing.
		 *
		 * @param array|null $message title, body, url, tag, event.
		 * @param string     $event   Event key.
		 * @param array      $data    Event data.
		 * @param array|null $booking The booking, when there is one.
		 */
		$message = apply_filters( 'bookalia_push_message', $message, $event, $data, $booking );
		return is_array( $message ) && '' !== (string) ( $message['title'] ?? '' ) ? $message : null;
	}

	/**
	 * Keep only an admin screen link like #/appointments?booking=12.
	 *
	 * @param string $link Link.
	 * @return string
	 */
	public static function clean_link( string $link ): string {
		return preg_match( '~^#/[a-z0-9_-]*(\?[a-z0-9_=&%.-]*)?$~i', $link ) ? $link : '#/dashboard';
	}

	/**
	 * "Fri 14 Nov, 10:30" in the booking's time zone and the site's formats.
	 *
	 * @param array $booking Booking.
	 * @return string
	 */
	private static function when( array $booking ): string {
		$ts = strtotime( (string) $booking['start'] );
		return $ts ? wp_date( 'D j M, ' . get_option( 'time_format', 'H:i' ), $ts, new \DateTimeZone( (string) $booking['timezone'] ) ) : '';
	}

	/**
	 * Data for a booking event.
	 *
	 * @param array $booking Booking.
	 * @return array
	 */
	private static function booking_data( array $booking ): array {
		return array(
			'booking_id' => (int) $booking['id'],
			'staff_id'   => (int) ( $booking['staff_id'] ?? 0 ),
		);
	}

	/**
	 * A new booking.
	 *
	 * @param array $booking Booking.
	 * @param array $in      What was sent.
	 * @return void
	 */
	public static function on_created( $booking, $in = array() ): void {
		// A website booking waiting for online payment is told about once it is paid.
		if ( ! is_array( $booking ) || ( is_array( $in ) && ! empty( $in['silent'] ) ) ) {
			return;
		}
		self::notify( 'pending' === ( $booking['status'] ?? '' ) ? 'booking_pending' : 'booking_new', self::booking_data( $booking ) );
	}

	/**
	 * A status changed.
	 *
	 * @param int    $id     Booking id.
	 * @param string $status New status.
	 * @param string $old    Old status.
	 * @return void
	 */
	public static function on_status( $id, $status, $old = '' ): void {
		unset( $old );
		$map = array(
			'cancelled' => 'booking_cancelled',
			'no_show'   => 'no_show',
		);
		if ( ! isset( $map[ (string) $status ] ) ) {
			return;
		}
		$booking = ( new BookingRepository() )->find( (int) $id );
		if ( $booking ) {
			self::notify( $map[ (string) $status ], self::booking_data( $booking ) );
		}
	}

	/**
	 * A booking moved.
	 *
	 * @param array $booking Booking now.
	 * @param array $before  Before.
	 * @return void
	 */
	public static function on_moved( $booking, $before = array() ): void {
		unset( $before );
		if ( is_array( $booking ) && ! empty( $booking['id'] ) ) {
			self::notify( 'booking_moved', self::booking_data( $booking ) );
		}
	}

	/**
	 * A booking for one id.
	 *
	 * @param string $event Event key.
	 * @param int    $id    Booking id.
	 * @return void
	 */
	private static function by_id( string $event, int $id ): void {
		$booking = ( new BookingRepository() )->find( $id );
		if ( $booking ) {
			self::notify( $event, self::booking_data( $booking ) );
		}
	}

	/**
	 * Checked in at the door.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function on_checked_in( $id ): void {
		self::by_id( 'checked_in', (int) $id );
	}

	/**
	 * A payment came in.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function on_paid( $id ): void {
		self::by_id( 'payment_received', (int) $id );
	}

	/**
	 * An online payment did not go through.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function on_payment_failed( $id ): void {
		self::by_id( 'payment_failed', (int) $id );
	}
}
