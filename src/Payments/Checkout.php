<?php
/**
 * Online payment for a booking: start, confirm when the customer comes back, and
 * release unpaid bookings.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingRules;
use Bookalia\Bookings\BookingService;
use Bookalia\Front\Pages\BookingLink;
use Bookalia\Notifications\Mailer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * A booking that waits for payment holds its time as "To confirm" with an open
 * payment. It is confirmed only after the server asks the gateway itself. A
 * background check releases it when it is not paid in time, and catches payments
 * where the customer closed the browser before coming back.
 */
final class Checkout {

	public const EXPIRE_HOOK = 'bookalia_payment_expire';

	/**
	 * The booking whose payment is being recorded too late, or 0.
	 *
	 * @var int
	 */
	private static int $late = 0;

	/**
	 * Runs when the time held for a customer who pays online runs out.
	 */
	public const HOLD_HOOK = 'bookalia_hold_expire';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::EXPIRE_HOOK, array( self::class, 'expire' ) );
		add_action( self::HOLD_HOOK, array( self::class, 'hold_expired' ) );
	}

	/**
	 * A gateway by key (Free's Stripe and PayPal, or one another plugin added).
	 *
	 * @param string $method Gateway key.
	 * @return Gateway|null
	 */
	private static function gateway( string $method ): ?Gateway {
		return Gateways::get( $method );
	}

	/**
	 * Start paying a booking online.
	 *
	 * @param array  $b      Booking.
	 * @param string $method Gateway key, like stripe or paypal.
	 * @param bool   $all    Take everything still owed (paying from the portal).
	 * @param bool   $hold   The booking was just made to be paid online: hold its time only while
	 *                       the customer pays, and let it go when they do not.
	 * @return string|WP_Error The address to send the customer to.
	 */
	public static function start( array $b, string $method, bool $all = false, bool $hold = false ) {
		$class = self::gateway( $method );
		$keys  = wp_list_pluck( PaymentSettings::methods(), 'key' );
		if ( ! $class || ! in_array( $method, $keys, true ) ) {
			return new WP_Error( 'bookalia_pay_method', __( 'Pick a way to pay from the list.', 'bookalia' ), array( 'status' => 422 ) );
		}
		$left = max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] );
		if ( $left <= 0 ) {
			return new WP_Error( 'bookalia_paid', sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s is already paid.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 409 ) );
		}
		// An earlier payment that is still being checked, or just came in: never ask for the money twice.
		$first = self::first_payment( $b );
		if ( is_wp_error( $first ) ) {
			return $first;
		}
		// Paying again after the held time ran out: the time must still be free.
		$held = self::hold_until( (int) $b['id'] );
		if ( ! self::hold_again( $b, $method ) ) {
			return new WP_Error( 'bookalia_time_taken', __( 'This time is not free any more. Pick another time.', 'bookalia' ), array( 'status' => 409 ) );
		}
		/**
		 * How much to take online now.
		 *
		 * @param int   $left What is still to pay.
		 * @param array $b    The booking.
		 */
		$due = $all ? $left : max( 1, min( $left, (int) apply_filters( 'bookalia_checkout_due', $left, $b ) ) );

		$back    = self::return_url( (int) $b['id'], $method );
		$success = add_query_arg( 'bk_paid', $method, $back );
		$cancel  = add_query_arg( 'bk_unpaid', $method, $back );
		$started = $class->start( $b, $due, $success, $cancel );
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		$repo = new BookingRepository();
		$open = $repo->pending_payment( (int) $b['id'] );
		// A double click gets the same payment back: it stays one row.
		$again = $open && $method === $open['gateway'] && (string) $started['ref'] === (string) $open['gateway_ref'] && $due === (int) $open['amount_cents'];
		if ( $open && ! $again ) {
			$repo->update_payment( (int) $open['id'], array( 'status' => 'replaced' ) );
		}
		if ( ! $again ) {
			$repo->add_payment( (int) $b['id'], (int) $b['customer_id'], $due, (string) $b['currency'], $method, $method, $started['ref'], 'pending' );
		}
		$repo->log(
			(int) $b['id'],
			'payment_started',
			array(
				'method' => $method,
				'cents'  => $due,
			)
		);
		self::schedule_expire( (int) $b['id'], $method );
		if ( $hold || '' !== $held ) {
			self::hold( (int) $b['id'], $method );
		}
		return $started['url'];
	}

	/**
	 * Look at the payment this booking started before, when there is one.
	 *
	 * @param array $b Booking.
	 * @return true|WP_Error True when a new payment may start.
	 */
	private static function first_payment( array $b ) {
		$id    = (int) $b['id'];
		$open  = ( new BookingRepository() )->pending_payment( $id );
		$class = $open ? self::gateway( (string) $open['gateway'] ) : null;
		$check = $class ? $class->check( (string) $open['gateway_ref'] ) : null;
		if ( ! is_array( $check ) ) {
			return true;
		}
		if ( ! empty( $check['waiting'] ) ) {
			return new WP_Error( 'bookalia_pay_waiting', __( 'Your payment is still being checked. You do not need to pay again.', 'bookalia' ), array( 'status' => 409 ) );
		}
		if ( self::record_paid( $id, $open, $check ) ) {
			return new WP_Error( 'bookalia_paid', __( 'Your payment just came in. Reload this page to see it.', 'bookalia' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * The address a payment service sends the customer back to: the Booking confirmed page with
	 * the booking id and a single use return key (ReturnKey), never the private link token.
	 * The page swaps the key once for the booking (public/booking/{id}/return).
	 *
	 * @param int    $id     Booking id.
	 * @param string $method Gateway key, for a way to pay that takes longer.
	 * @return string
	 */
	public static function return_url( int $id, string $method = '' ): string {
		$page = ( new \Bookalia\Front\Pages\Pages() )->url( BookingLink::PAGES['confirmed'] );
		$page = '' !== $page ? $page : home_url( '/' );
		$life = ( self::wait( $method, (int) PaymentSettings::all()['pay_minutes'] ) + 30 ) * MINUTE_IN_SECONDS;
		return add_query_arg(
			array(
				'booking'        => $id,
				ReturnKey::PARAM => ReturnKey::issue( $id, $life, $method . '|' . (int) floor( time() / MINUTE_IN_SECONDS ) ),
			),
			$page
		);
	}

	/**
	 * Hold the time while the customer pays: nobody else can book it until the hold ends.
	 *
	 * @param int    $id      Booking id.
	 * @param string $gateway Gateway key, for a way to pay that needs longer (a bank transfer).
	 * @return string The end of the hold, UTC.
	 */
	public static function hold( int $id, string $gateway = '' ): string {
		$until = gmdate( 'Y-m-d H:i:s', time() + self::wait( $gateway, BookingRules::hold_minutes() ) * MINUTE_IN_SECONDS );
		( new BookingRepository() )->update( $id, array( 'hold_until' => $until ) );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::HOLD_HOOK, array( $id ), 'bookalia' );
			}
			as_schedule_single_action( strtotime( $until . ' UTC' ) + 30, self::HOLD_HOOK, array( $id ), 'bookalia' );
		}
		return $until;
	}

	/**
	 * End the hold now, for example when the customer came back without paying. The booking
	 * stays, so they can try again, but others can book the time meanwhile.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function end_hold( int $id ): void {
		$repo = new BookingRepository();
		if ( '' !== self::hold_until( $id ) && $repo->pending_payment( $id ) ) {
			$repo->update( $id, array( 'hold_until' => gmdate( 'Y-m-d H:i:s', time() - 1 ) ) );
			$repo->log( $id, 'hold_ended', array() );
		}
	}

	/**
	 * Hold the time again when the hold ran out and nobody took the time meanwhile.
	 *
	 * @param array  $b      Booking.
	 * @param string $method Gateway key.
	 * @return bool False when the time is taken.
	 */
	public static function hold_again( array $b, string $method ): bool {
		$id    = (int) $b['id'];
		$ended = static function () use ( $id ): bool {
			$held = self::hold_until( $id );
			return '' !== $held && strtotime( $held . ' UTC' ) <= time();
		};
		if ( ! $ended() ) {
			return true;
		}
		$service = new BookingService();
		// Inside the booking lock, so nobody can book the time between the check and the hold.
		return true === $service->locked(
			static function () use ( $b, $id, $method, $service, $ended ): bool {
				if ( $ended() ) {
					if ( ! $service->fits( $b ) ) {
						return false;
					}
					self::hold( $id, $method );
				}
				return true;
			}
		);
	}

	/**
	 * When the hold of a booking ends, UTC, or '' for none.
	 *
	 * @param int $id Booking id.
	 * @return string
	 */
	public static function hold_until( int $id ): string {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read.
		return (string) $wpdb->get_var( $wpdb->prepare( 'SELECT hold_until FROM %i WHERE id = %d', \Bookalia\Core\Migrations\Schema::table( 'bookings' ), $id ) );
	}

	/**
	 * The hold ran out: confirm a payment that came in, or let the time go.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function hold_expired( $id ): void {
		$id    = (int) $id;
		$repo  = new BookingRepository();
		$until = self::hold_until( $id );
		$open  = $repo->pending_payment( $id );
		if ( '' === $until || strtotime( $until . ' UTC' ) > time() || ! $open ) {
			return;
		}
		$class = self::gateway( (string) $open['gateway'] );
		$check = $class ? $class->check( (string) $open['gateway_ref'] ) : null;
		if ( is_array( $check ) && $check['paid'] ) {
			self::confirm( $id );
			return;
		}
		if ( self::keep_waiting( $id, $open, $check ) ) {
			return;
		}
		self::release( $id, 'hold_expired', (string) $open['gateway'] );
	}

	/**
	 * Let an unpaid website booking go quietly: the customer never got a confirmation.
	 *
	 * @param int    $id     Booking id.
	 * @param string $event  Log event.
	 * @param string $method Gateway.
	 * @return void
	 */
	private static function release( int $id, string $event, string $method ): void {
		$repo    = new BookingRepository();
		$booking = $repo->find( $id );
		// Only a booking whose time was held for this payment. One that waits for the owner's
		// answer, or that has some money on it, stays.
		if ( ! $booking || 'pending' !== $booking['status'] || (int) $booking['paid_cents'] > 0 || '' === self::hold_until( $id ) ) {
			return;
		}
		$repo->update( $id, array( 'status' => 'cancelled' ) );
		$repo->log( $id, $event, array( 'method' => $method ) );
		/**
		 * An unpaid website booking was let go after its payment time ran out. Add-ons can
		 * let go of the bookings made with it (more items from the same checkout).
		 *
		 * @param int $id Booking id.
		 */
		do_action( 'bookalia_booking_released', $id );
	}

	/**
	 * Confirm a booking's open payment with the gateway.
	 *
	 * @param int $id Booking id.
	 * @return array|WP_Error The booking.
	 */
	public static function confirm( int $id ) {
		$repo    = new BookingRepository();
		$booking = $repo->find( $id );
		if ( ! $booking ) {
			return new WP_Error( 'bookalia_not_found', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		$open = $repo->pending_payment( $id );
		if ( ! $open ) {
			// Nothing open: already confirmed, or paid at the shop. A page they left open may be paid too.
			return self::earlier_paid( $id ) ? (array) $repo->find( $id ) : $booking;
		}
		$class = self::gateway( (string) $open['gateway'] );
		if ( ! $class ) {
			return $booking;
		}
		$check = $class->check( (string) $open['gateway_ref'] );
		if ( is_wp_error( $check ) ) {
			return $check;
		}
		if ( ! self::matches( $id, $open, $check ) ) {
			if ( self::earlier_paid( $id ) ) {
				return (array) $repo->find( $id );
			}
			if ( empty( $check['waiting'] ) && self::covered( $booking ) ) {
				if ( self::close_page( $id, $open ) ) {
					return (array) $repo->find( $id );
				}
				// Already paid another way, like on the first of two payment pages: this one is not needed.
				$repo->update_payment( (int) $open['id'], array( 'status' => 'replaced' ) );
				return $booking;
			}
			return new WP_Error( 'bookalia_not_paid', __( 'We have not got your payment yet. If you paid, wait a moment and reload this page.', 'bookalia' ), array( 'status' => 402 ) );
		}
		self::record_paid( $id, $open, $check );
		return (array) $repo->find( $id );
	}

	/**
	 * Whether a booking has nothing left to pay.
	 *
	 * @param array $booking Booking.
	 * @return bool
	 */
	private static function covered( array $booking ): bool {
		return (int) $booking['paid_cents'] > 0 && (int) $booking['paid_cents'] >= (int) $booking['total_cents'];
	}

	/**
	 * The customer started paying again, but paid on the first payment page after all (two open
	 * tabs): record that payment.
	 *
	 * @param int $id Booking id.
	 * @return bool True when an earlier payment is paid.
	 */
	private static function earlier_paid( int $id ): bool {
		global $wpdb;
		$since = gmdate( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, must be fresh.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, gateway, gateway_ref, amount_cents, currency FROM %i WHERE booking_id = %d AND status IN (%s, %s) AND created_at > %s ORDER BY id DESC LIMIT 3', \Bookalia\Core\Migrations\Schema::table( 'payments' ), $id, 'replaced', 'failed', $since ), ARRAY_A );
		foreach ( $rows as $row ) {
			$class = self::gateway( (string) $row['gateway'] );
			$check = $class ? $class->check( (string) $row['gateway_ref'] ) : null;
			if ( is_array( $check ) && self::record_paid( $id, $row, $check ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a gateway's answer pays this open payment in full.
	 *
	 * @param int   $id    Booking id.
	 * @param array $open  Payment row.
	 * @param array $check paid, amount, currency, booking.
	 * @return bool
	 */
	private static function matches( int $id, array $open, array $check ): bool {
		return ! empty( $check['paid'] )
			&& (int) $check['amount'] >= (int) $open['amount_cents']
			&& strtoupper( (string) $open['currency'] ) === (string) $check['currency']
			&& ( 0 === (int) $check['booking'] || $id === (int) $check['booking'] );
	}

	/**
	 * Record a payment the gateway says is paid, once. Used by the return check, the
	 * background check and the Stripe webhook; only the first one that gets here records it.
	 *
	 * @param int   $id    Booking id.
	 * @param array $open  Payment row (id, amount_cents, currency, gateway).
	 * @param array $check paid, amount, currency, booking.
	 * @return bool True when this call recorded it.
	 */
	public static function record_paid( int $id, array $open, array $check ): bool {
		if ( ! self::matches( $id, $open, $check ) ) {
			return false;
		}
		global $wpdb;
		$now   = gmdate( 'Y-m-d H:i:s' );
		$table = \Bookalia\Core\Migrations\Schema::table( 'payments' );
		// A payment the customer started again, or one let go just before it was paid, still counts.
		// The same payment of the gateway counts once, even when two rows hold its reference.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, guarded change.
		$claimed = $wpdb->query( $wpdb->prepare( "UPDATE %i p LEFT JOIN %i q ON q.booking_id = p.booking_id AND q.id <> p.id AND q.gateway = p.gateway AND q.gateway_ref = p.gateway_ref AND q.gateway_ref <> '' AND q.status IN ('paid', 'partly_refunded', 'refunded') SET p.status = 'paid', p.paid_at_utc = %s, p.updated_at = %s WHERE p.id = %d AND p.status IN ('pending', 'replaced', 'failed') AND q.id IS NULL", $table, $table, $now, $now, (int) $open['id'] ) );
		if ( 1 !== (int) $claimed ) {
			return false;
		}
		$booking = ( new BookingRepository() )->find( $id );
		// Asked for after the booking was paid (something extra): that is not paying twice.
		$full = $booking && (int) $booking['total_cents'] > 0 && (int) $booking['paid_cents'] >= (int) $booking['total_cents'];
		if ( $full && ! self::asked_since( $id, (int) $open['id'], false ) ) {
			self::paid_twice( $booking, $open );
		} else {
			/**
			 * A payment is paid, before its booking is. Add-ons put things that were paid with it
			 * on the booking here.
			 *
			 * @param int $payment Payment id.
			 */
			do_action( 'bookalia_payment_received', (int) $open['id'] );
			$booking = ( new BookingRepository() )->find( $id );
			if ( $booking ) {
				self::mark_paid( $booking, $open );
			}
		}
		/**
		 * After a payment is recorded and its booking is marked paid.
		 *
		 * @param int $payment Payment id.
		 */
		do_action( 'bookalia_payment_recorded', (int) $open['id'] );
		return true;
	}

	/**
	 * A payment came in for a booking that was already paid in full, for example from a
	 * second open tab. The money is kept on record and the owner is told to refund it.
	 *
	 * @param array $booking Booking.
	 * @param array $open    Payment row.
	 * @return void
	 */
	private static function paid_twice( array $booking, array $open ): void {
		$id = (int) $booking['id'];
		( new BookingRepository() )->log(
			$id,
			'paid_twice',
			array(
				'cents'  => (int) $open['amount_cents'],
				'method' => (string) $open['gateway'],
				'ref'    => (string) ( $open['gateway_ref'] ?? '' ),
			)
		);
		self::tell_owner(
			sprintf(
				/* translators: 1: business word, like booking. 2: booking code. */
				__( 'Paid twice: %1$s %2$s', 'bookalia' ),
				bookalia_term( 'booking' ),
				(string) ( $booking['code'] ?? $id )
			),
			sprintf(
				/* translators: 1: business word, like booking. 2: booking code. 3: payment service, like stripe. 4: payment reference. */
				__( '%1$s %2$s was already paid, and a second payment came in through %3$s (reference %4$s). Refund the second payment in your %3$s account.', 'bookalia' ),
				ucfirst( bookalia_term( 'booking' ) ),
				(string) ( $booking['code'] ?? $id ),
				(string) $open['gateway'],
				(string) ( $open['gateway_ref'] ?? '' )
			)
		);

		/**
		 * A payment came in for a booking that was already paid in full.
		 *
		 * @param int   $id   Booking id.
		 * @param array $open Payment row.
		 */
		do_action( 'bookalia_booking_paid_twice', $id, $open );
	}

	/**
	 * Whether a cancelled booking was let go because its payment time ran out, and not
	 * cancelled by a person.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	private static function let_go( int $id ): bool {
		global $wpdb;
		$last = (string) $wpdb->get_var( $wpdb->prepare( "SELECT action FROM %i WHERE booking_id = %d AND action IN ('status', 'cancelled', 'hold_expired', 'payment_expired') ORDER BY id DESC LIMIT 1", \Bookalia\Core\Migrations\Schema::table( 'booking_history' ), $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read.
		return in_array( $last, array( 'hold_expired', 'payment_expired' ), true );
	}

	/**
	 * Whether the time of a booking is lost: its hold ran out, and someone else has the time now.
	 *
	 * @param array $booking Booking.
	 * @return bool
	 */
	private static function time_lost( array $booking ): bool {
		$id   = (int) $booking['id'];
		$held = self::hold_until( $id );
		$gone = 'cancelled' === $booking['status'] ? self::let_go( $id ) : 'pending' === $booking['status'] && '' !== $held && strtotime( $held . ' UTC' ) <= time();
		return $gone && ! ( new BookingService() )->fits( $booking );
	}

	/**
	 * Whether an approved payment must not be taken any more, because the booking is cancelled
	 * or its time is lost.
	 * The gateway asks this before it takes the money.
	 *
	 * @param string $gateway Gateway key.
	 * @param string $ref     The gateway's reference.
	 * @return bool
	 */
	public static function too_late( string $gateway, string $ref ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read.
		$row     = '' === $ref ? null : $wpdb->get_row( $wpdb->prepare( 'SELECT id, booking_id FROM %i WHERE gateway = %s AND gateway_ref = %s ORDER BY id DESC LIMIT 1', \Bookalia\Core\Migrations\Schema::table( 'payments' ), $gateway, $ref ), ARRAY_A );
		$id      = (int) ( $row['booking_id'] ?? 0 );
		$booking = $id ? ( new BookingRepository() )->find( $id ) : null;
		if ( $booking && self::covered( $booking ) && ! self::asked_since( $id, (int) $row['id'], false ) ) {
			return true; // Paid in full on another page already.
		}
		return $booking && ( self::is_over( $id ) ? self::closed( $id, (int) $row['id'] ) : self::time_lost( $booking ) );
	}

	/**
	 * Whether a payment was asked for after a person cancelled the booking, like a fee for
	 * cancelling late. It is not for the booking's time, so it is always fine to pay.
	 *
	 * @param int $id      Booking id.
	 * @param int $payment Payment id.
	 * @return bool
	 */
	private static function asked_after( int $id, int $payment ): bool {
		return self::is_over( $id ) && self::asked_since( $id, $payment, true );
	}

	/**
	 * Whether a payment is for a booking a person cancelled after the payment was asked for.
	 *
	 * @param int $id      Booking id.
	 * @param int $payment Payment id.
	 * @return bool
	 */
	public static function closed( int $id, int $payment ): bool {
		return self::is_over( $id ) && ! self::asked_since( $id, $payment, true );
	}

	/**
	 * Whether a person cancelled the booking.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	private static function is_over( int $id ): bool {
		$booking = $id ? ( new BookingRepository() )->find( $id ) : null;
		return $booking && self::ended( (string) $booking['status'] ) && ! self::let_go( $id );
	}

	/**
	 * Whether a status means the booking does not go on. A visit that is done or under way does,
	 * also when the owner chose that such a status does not keep the time.
	 *
	 * @param string $status Status key.
	 * @return bool
	 */
	private static function ended( string $status ): bool {
		$all = \Bookalia\Bookings\Statuses::all();
		return in_array( $status, \Bookalia\Bookings\Statuses::ALWAYS_FREE, true ) || ( isset( $all[ $status ] ) && ! $all[ $status ]['builtin'] && ! $all[ $status ]['holds'] );
	}

	/**
	 * Whether a payment was asked for on its own (not when booking), after the booking got its
	 * status, or after the last money came in.
	 *
	 * @param int  $id      Booking id.
	 * @param int  $payment Payment id.
	 * @param bool $status  True for since its status, false for since the last money.
	 * @return bool
	 */
	private static function asked_since( int $id, int $payment, bool $status ): bool {
		global $wpdb;
		$words = $status ? array( 'status', 'cancelled' ) : array( 'paid', 'paid' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live read.
		return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM %i p WHERE p.id = %d AND p.kind <> 'full' AND p.created_at >= COALESCE( ( SELECT MAX(h.created_at) FROM %i h WHERE h.booking_id = %d AND h.action IN (%s, %s) ), p.created_at )", \Bookalia\Core\Migrations\Schema::table( 'payments' ), $payment, \Bookalia\Core\Migrations\Schema::table( 'booking_history' ), $id, $words[0], $words[1] ) );
	}

	/**
	 * The booking's time once it is paid: keep it, bring it back, or see that it is lost.
	 *
	 * @param int $id Booking id.
	 * @return bool False when the booking has no time any more.
	 */
	private static function keep_time( int $id ): bool {
		$work = static function () use ( $id ): bool {
			$repo    = new BookingRepository();
			$booking = (array) $repo->find( $id );
			$lost    = self::time_lost( $booking );
			if ( self::ended( (string) ( $booking['status'] ?? '' ) ) ) {
				if ( $lost || ! self::let_go( $id ) ) {
					return false;
				}
				$repo->update(
					$id,
					array(
						'status'     => 'pending',
						'hold_until' => null,
					)
				);
				$repo->log( $id, 'hold_restored', array() );
				/**
				 * A booking that was let go was paid after all, and its time was still free: it is
				 * back. Add-ons bring back what they let go with it. Runs inside the booking lock.
				 *
				 * @param int $id Booking id.
				 */
				do_action( 'bookalia_booking_restored', $id );
				return true;
			}
			if ( $lost ) {
				self::release( $id, 'hold_expired', '' );
				return false;
			}
			$repo->update( $id, array( 'hold_until' => null ) );
			return true;
		};
		$done = ( new BookingService() )->locked( $work );
		// The money is in, so when the site is very busy go on without the lock.
		return is_wp_error( $done ) ? $work() : (bool) $done;
	}

	/**
	 * A booking was paid when it had no time any more: it was cancelled, or someone else has the
	 * time now. The money is kept on record and the owner is told.
	 *
	 * @param array $booking Booking.
	 * @param array $open    Payment row.
	 * @return void
	 */
	private static function paid_late( array $booking, array $open ): void {
		$id = (int) $booking['id'];
		( new BookingRepository() )->log( $id, 'paid_time_taken', array( 'method' => (string) $open['gateway'] ) );
		self::tell_owner(
			sprintf(
				/* translators: 1: business word, like booking. 2: booking code. */
				__( 'Paid, but cancelled: %1$s %2$s', 'bookalia' ),
				bookalia_term( 'booking' ),
				(string) ( $booking['code'] ?? $id )
			),
			sprintf(
				/* translators: 1: business word, like booking. 2: booking code. 3: payment service, like stripe. 4: payment reference. */
				__( '%1$s %2$s was paid through %3$s (reference %4$s) after it was cancelled, or after its time went to someone else. Offer another time, or give the money back.', 'bookalia' ),
				ucfirst( bookalia_term( 'booking' ) ),
				(string) ( $booking['code'] ?? $id ),
				(string) $open['gateway'],
				(string) ( $open['gateway_ref'] ?? '' )
			)
		);
	}

	/**
	 * Whether the payment being recorded came too late for this booking. Then the customer gets
	 * no "Thank you, all is set" message.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	public static function was_late( int $id ): bool {
		return self::$late === $id;
	}

	/**
	 * Email the owner about a payment.
	 *
	 * @param string $subject Subject.
	 * @param string $text    Plain text.
	 * @return void
	 */
	private static function tell_owner( string $subject, string $text ): void {
		$to = \Bookalia\Notifications\EmailSettings::site_from();
		if ( is_email( $to ) ) {
			\Bookalia\Notifications\Mailer::send(
				$to,
				array(
					'subject' => $subject,
					'body'    => '<p>' . esc_html( $text ) . '</p>',
					'cc'      => '',
					'ics'     => false,
				),
				array()
			);
		}
	}

	/**
	 * Add the payment to the booking and confirm it (or keep it for the owner to approve).
	 * The payment row is already marked paid by record_paid().
	 *
	 * @param array $booking Booking.
	 * @param array $open    Open payment row.
	 * @return void
	 */
	private static function mark_paid( array $booking, array $open ): void {
		$repo = new BookingRepository();
		$id   = (int) $booking['id'];
		// Paid after the hold ran out: the booking only goes on when the time is still free.
		$late = ! self::asked_after( $id, (int) $open['id'] ) && ! self::keep_time( $id );
		$paid = min( (int) $booking['total_cents'], (int) $booking['paid_cents'] + (int) $open['amount_cents'] );
		$repo->update(
			$id,
			array(
				'paid_cents' => $paid,
				'pay_status' => $paid >= (int) $booking['total_cents'] ? 'paid' : 'unpaid',
			)
		);
		$repo->log(
			$id,
			'paid',
			array(
				'cents'  => (int) $open['amount_cents'],
				'method' => (string) $open['gateway'],
			)
		);
		/**
		 * A payment came in for a booking.
		 *
		 * @param int $id Booking id.
		 */
		self::$late = $late ? $id : 0;
		do_action( 'bookalia_booking_paid', $id );
		self::$late = 0;
		if ( $late ) {
			self::paid_late( $booking, $open );
			return;
		}
		self::settle( $id );
	}

	/**
	 * A website booking waiting for payment has nothing left to pay: confirm it, or keep it
	 * for the owner to approve and tell the customer.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function settle( int $id ): void {
		$repo    = new BookingRepository();
		$booking = $repo->find( $id );
		if ( ! $booking || 'pending' !== $booking['status'] ) {
			return;
		}
		$own = \Bookalia\Options\BookingDefaults::service_status( (int) ( $booking['service_id'] ?? 0 ) );
		if ( 'pending' === $own || ( '' === $own && 'pending' === BookingRules::get( 'new_status' ) ) ) {
			Mailer::send_event( 'pending', $id );
			return;
		}
		( new BookingService( $repo ) )->set_status( array( $id ), 'confirmed' );
	}

	/**
	 * The background check: confirm a late payment, or release an unpaid booking.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function expire( $id ): void {
		$id   = (int) $id;
		$repo = new BookingRepository();
		$open = $repo->pending_payment( $id );
		if ( ! $open ) {
			return;
		}
		$confirmed = self::confirm( $id );
		if ( ! is_wp_error( $confirmed ) ) {
			return;
		}
		$class = self::gateway( (string) $open['gateway'] );
		$check = $class ? $class->check( (string) $open['gateway_ref'] ) : null;
		// The first answer was lost on the way, but the money is in after all.
		if ( is_array( $check ) && self::record_paid( $id, $open, $check ) ) {
			return;
		}
		if ( self::keep_waiting( $id, $open, $check ) ) {
			return;
		}
		if ( is_array( $check ) && $check['open'] && ! self::past_due( $open ) ) {
			self::schedule_expire( $id, (string) $open['gateway'] ); // Still on the payment page: look again later.
			return;
		}
		if ( is_wp_error( $check ) && ! self::past_due( $open ) ) {
			self::schedule_expire( $id, (string) $open['gateway'] ); // No answer from the payment service: ask again later.
			return;
		}
		if ( self::close_page( $id, $open ) ) {
			return;
		}
		$booking = $repo->find( $id );
		if ( $booking && self::covered( $booking ) ) {
			$repo->update_payment( (int) $open['id'], array( 'status' => 'replaced' ) );
			return;
		}
		$repo->update_payment( (int) $open['id'], array( 'status' => 'failed' ) );
		\Bookalia\Support\ErrorLog::add(
			'payments',
			'Online payment not finished in time',
			array(
				'booking' => $id,
				'gateway' => (string) $open['gateway'],
			)
		);
		/**
		 * An online payment for a booking did not go through in time.
		 *
		 * @param int    $id      Booking id.
		 * @param string $gateway Gateway id.
		 */
		do_action( 'bookalia_payment_failed', $id, (string) $open['gateway'] );
		self::release( $id, 'payment_expired', (string) $open['gateway'] );
	}

	/**
	 * Close a payment nobody waits for any more at the payment service, so a card form left open
	 * takes no money later.
	 *
	 * @param int   $id   Booking id.
	 * @param array $open Payment row.
	 * @return bool True when it was paid just before, and that money is recorded now.
	 */
	private static function close_page( int $id, array $open ): bool {
		if ( 'stripe' !== $open['gateway'] || StripeApi::close( (string) $open['gateway_ref'] ) ) {
			return false;
		}
		$check = StripeApi::check( (string) $open['gateway_ref'] );
		return is_array( $check ) && self::record_paid( $id, $open, $check );
	}

	/**
	 * The customer paid but the payment service still checks the payment: keep the time when
	 * it is still free, and look again later, for up to 10 days.
	 *
	 * @param int   $id    Booking id.
	 * @param array $open  Payment row.
	 * @param mixed $check What the payment service said.
	 * @return bool True when the booking keeps waiting.
	 */
	private static function keep_waiting( int $id, array $open, $check ): bool {
		if ( ! is_array( $check ) || empty( $check['waiting'] ) || self::made_at( $open ) + 10 * DAY_IN_SECONDS < time() ) {
			return false;
		}
		$next    = time() + HOUR_IN_SECONDS;
		$service = new BookingService();
		// The hold may have ended a moment ago: it only goes on when nobody else took the time.
		$service->locked(
			static function () use ( $id, $next, $service ): bool {
				$repo    = new BookingRepository();
				$booking = $repo->find( $id );
				$until   = self::hold_until( $id );
				if ( ! $booking || '' === $until || ( strtotime( $until . ' UTC' ) <= time() && ! $service->fits( $booking ) ) ) {
					return false;
				}
				$repo->update( $id, array( 'hold_until' => gmdate( 'Y-m-d H:i:s', $next + HOUR_IN_SECONDS ) ) );
				return true;
			}
		);
		if ( function_exists( 'as_schedule_single_action' ) ) {
			as_unschedule_all_actions( self::HOLD_HOOK, array( $id ), 'bookalia' );
			as_unschedule_all_actions( self::EXPIRE_HOOK, array( $id ), 'bookalia' );
			as_schedule_single_action( $next, self::EXPIRE_HOOK, array( $id ), 'bookalia' );
			return true;
		}
		wp_clear_scheduled_hook( self::EXPIRE_HOOK, array( $id ) );
		wp_schedule_single_event( $next, self::EXPIRE_HOOK, array( $id ) );
		return true;
	}

	/**
	 * When an open payment was started.
	 *
	 * @param array $open Payment row.
	 * @return int Unix time, 0 when not known.
	 */
	private static function made_at( array $open ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One small read.
		$made = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT created_at FROM %i WHERE id = %d', \Bookalia\Core\Migrations\Schema::table( 'payments' ), (int) $open['id'] ) );
		return '' !== $made ? (int) strtotime( $made . ' UTC' ) : 0;
	}

	/**
	 * Whether an open payment is well past its time.
	 *
	 * @param array $open Payment row.
	 * @return bool
	 */
	private static function past_due( array $open ): bool {
		$made = self::made_at( $open );
		$mins = self::wait( (string) $open['gateway'], (int) PaymentSettings::all()['pay_minutes'] );
		return $made && $made + ( $mins + 60 ) * MINUTE_IN_SECONDS < time();
	}

	/**
	 * How many minutes a payment may take. Most are paid on the spot; a way to pay like a bank
	 * transfer can ask for longer. Never shorter than the setting.
	 *
	 * @param string $gateway Gateway key.
	 * @param int    $minutes Minutes from the settings.
	 * @return int
	 */
	public static function wait( string $gateway, int $minutes ): int {
		if ( '' === $gateway ) {
			return $minutes;
		}
		/**
		 * Minutes a payment with this gateway may take. Add-ons can give bank and wallet
		 * transfers hours, so the time stays held while the customer pays from their bank app.
		 *
		 * @param int    $minutes Minutes.
		 * @param string $gateway Gateway key.
		 */
		return max( $minutes, (int) apply_filters( 'bookalia_payment_minutes', $minutes, $gateway ) );
	}

	/**
	 * Plan the background check.
	 *
	 * @param int    $id      Booking id.
	 * @param string $gateway Gateway key.
	 * @return void
	 */
	private static function schedule_expire( int $id, string $gateway = '' ): void {
		$at = time() + ( self::wait( $gateway, (int) PaymentSettings::all()['pay_minutes'] ) + 5 ) * MINUTE_IN_SECONDS;
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::EXPIRE_HOOK, array( $id ), 'bookalia' );
			}
			as_schedule_single_action( $at, self::EXPIRE_HOOK, array( $id ), 'bookalia' );
			return;
		}
		wp_clear_scheduled_hook( self::EXPIRE_HOOK, array( $id ) );
		wp_schedule_single_event( $at, self::EXPIRE_HOOK, array( $id ) );
	}
}
