<?php
/**
 * Optional email check for guest bookings: the booking waits until the guest confirms
 * their email with a code or a link.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Front\Pages\BookingLink;
use Bookalia\Notifications\Mailer;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Booking rules, "Guests confirm their email before the booking is final" (off by default).
 *
 * A guest's website booking is saved as "Waiting for email" and holds its time for a set
 * number of minutes (bookings.hold_until, which the availability engine already reads).
 * The guest gets an email with a 6 digit code and a link. When they confirm, the booking goes
 * on as usual: to its normal status with the normal emails, or to the online payment. When the
 * time runs out, an Action Scheduler job lets the time go and tells the guest.
 *
 * The check state (code hash, link key hash, tries, sends) lives in one option per booking
 * (autoload off) and is removed when the booking is confirmed or let go.
 */
final class EmailCheck {

	public const STATUS = 'email_wait';

	public const HOOK = 'bookalia_email_check_expire';

	public const PREFIX = 'bookalia_email_check_';

	public const DEFAULT_MINUTES = 30;

	public const MAX_SENDS = 5;

	public const MAX_TRIES = 5;

	public const RESEND_GAP = 60;

	/**
	 * Placeholder values for the email being sent now.
	 *
	 * @var array<string, string>
	 */
	private static array $values = array();

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'expire' ) );
		add_filter( 'bookalia_email_values', array( self::class, 'values' ), 10, 1 );
		add_filter( 'bookalia_email_sample', array( self::class, 'sample' ) );
		add_filter( 'bookalia_notification_placeholders', array( self::class, 'placeholders' ) );
	}

	/**
	 * Whether the rule is on.
	 *
	 * @return bool
	 */
	public static function on(): bool {
		return (bool) BookingRules::get( 'email_check' );
	}

	/**
	 * Minutes the time is held while the guest confirms.
	 *
	 * @return int
	 */
	public static function minutes(): int {
		$min = (int) BookingRules::get( 'email_check_minutes' );
		return max( 5, min( 1440, $min ? $min : self::DEFAULT_MINUTES ) );
	}

	/**
	 * Whether this website booking must wait for the email check. Signed in customers and
	 * guests who typed the password of their own account skip it.
	 *
	 * @param array $params What the form sent.
	 * @param array $guest  State from WebsiteBooking::before().
	 * @return bool
	 */
	public static function needed( array $params, array $guest = array() ): bool {
		$need = self::on() && ! is_user_logged_in() && empty( $guest['user'] );
		/**
		 * Whether a website booking waits for the guest to confirm their email.
		 *
		 * @param bool  $need   Wait for the email check.
		 * @param array $params What the form sent, cleaned.
		 */
		return (bool) apply_filters( 'bookalia_email_check_needed', $need, \Bookalia\Support\HookInput::clean( $params ) );
	}

	/**
	 * The booking was saved as waiting: hold the time, plan the end and send the email.
	 *
	 * @param int    $id     Booking id.
	 * @param string $target Status once confirmed (pending for an online payment).
	 * @param string $method   Way to pay, shop for none online.
	 * @param bool   $typed_ok The guest typed the email we have (so they may see it in full).
	 * @param string $name     The name the guest typed.
	 * @return array What the form needs: minutes, until, email, resend_in.
	 */
	public static function start( int $id, string $target, string $method, bool $typed_ok = false, string $name = '' ): array {
		$until = gmdate( 'Y-m-d H:i:s', time() + self::minutes() * MINUTE_IN_SECONDS );
		$repo  = new BookingRepository();
		$repo->update( $id, array( 'hold_until' => $until ) );
		$state = array(
			'target'   => Statuses::exists( $target ) ? $target : 'confirmed',
			'method'   => sanitize_key( $method ),
			'until'    => $until,
			'tries'    => 0,
			'sends'    => array(),
			'typed_ok' => $typed_ok,
			'name'     => $name,
			// A yes to offers and news waits for the proof too.
			'news'     => BookingService::said_yes_to_news( (int) ( $repo->find( $id )['customer_id'] ?? 0 ) ),
		);
		self::save( $id, $state );
		if ( function_exists( 'as_schedule_single_action' ) ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::HOOK, array( $id ), 'bookalia' );
			}
			as_schedule_single_action( strtotime( $until . ' UTC' ) + 30, self::HOOK, array( $id ), 'bookalia' );
		}
		$repo->log( $id, 'email_check_sent', array( 'minutes' => self::minutes() ) );
		self::send( $id );
		return self::info( $id );
	}

	/**
	 * What the form and the booking page show while the booking waits.
	 *
	 * @param int $id Booking id.
	 * @return array
	 */
	public static function info( int $id ): array {
		$state   = self::state( $id );
		$booking = ( new BookingRepository() )->find( $id );
		$last    = $state && $state['sends'] ? (int) max( $state['sends'] ) : 0;
		return array(
			'minutes'    => self::minutes(),
			'until'      => $state ? (string) $state['until'] : '',
			'left'       => $state ? max( 0, strtotime( $state['until'] . ' UTC' ) - time() ) : 0,
			'email'      => $booking ? (string) $booking['email'] : '',
			'resend_in'  => $last ? max( 0, $last + self::RESEND_GAP - time() ) : 0,
			'sends_left' => $state ? max( 0, self::MAX_SENDS - count( $state['sends'] ) ) : 0,
		);
	}

	/**
	 * Send (or send again) the email with a fresh code and link.
	 *
	 * @param int $id Booking id.
	 * @return true|WP_Error
	 */
	public static function send( int $id ) {
		$state = self::state( $id );
		if ( ! $state ) {
			return self::gone();
		}
		$now  = time();
		$last = $state['sends'] ? (int) max( $state['sends'] ) : 0;
		if ( $last && $now - $last < self::RESEND_GAP ) {
			/* translators: %d: seconds. */
			return new WP_Error( 'bookalia_too_soon', sprintf( __( 'Wait %d seconds, then ask for a new code.', 'bookalia' ), $last + self::RESEND_GAP - $now ), array( 'status' => 429 ) );
		}
		if ( count( $state['sends'] ) >= self::MAX_SENDS ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many codes asked for. Check your spam folder, or change your email.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$code             = (string) random_int( 100000, 999999 );
		$key              = wp_generate_password( 32, false );
		$state['code']    = self::hash( $id, 'code|' . $code );
		$state['key']     = self::hash( $id, 'key|' . $key );
		$state['tries']   = 0;
		$state['sends'][] = $now;
		self::save( $id, $state );

		$links = new BookingLink();
		$token = $links->token( $id );
		$page  = $links->url( 'confirmed', $id, $token );
		if ( '' === $page ) {
			// No "Booking confirmed" page yet: the home page with the same address parts.
			$page = add_query_arg(
				array(
					'booking' => $id,
					'token'   => rawurlencode( $token ),
				),
				home_url( '/' )
			);
		}
		self::$values = array(
			'email_code'          => $code,
			'email_check_link'    => add_query_arg( 'bk_verify', rawurlencode( $key ), $page ),
			'email_check_minutes' => (string) self::minutes(),
		);
		Mailer::send_event( 'email_check', $id, array( 'staff', 'admin' ), false );
		self::$values = array();
		return true;
	}

	/**
	 * Check a typed code or the key from the link, and confirm the booking when right.
	 *
	 * @param int    $id   Booking id.
	 * @param string $code Typed 6 digit code, or ''.
	 * @param string $key  Key from the email link, or ''.
	 * @return array|WP_Error What confirm() returns.
	 */
	public static function verify( int $id, string $code, string $key ) {
		$booking = ( new BookingRepository() )->find( $id );
		$state   = self::state( $id );
		if ( ! $booking || self::STATUS !== $booking['status'] || ! $state ) {
			if ( $booking && self::STATUS !== $booking['status'] && 'cancelled' !== $booking['status'] ) {
				// Already confirmed (for example the link was opened twice). Nothing runs again.
				return array(
					'booking' => $booking,
					'already' => true,
				);
			}
			return self::gone();
		}
		$code = (string) preg_replace( '/\D+/', '', $code );
		$ok   = ( '' !== $code && ! empty( $state['code'] ) && hash_equals( (string) $state['code'], self::hash( $id, 'code|' . $code ) ) )
			|| ( '' !== $key && ! empty( $state['key'] ) && hash_equals( (string) $state['key'], self::hash( $id, 'key|' . $key ) ) );
		if ( ! $ok ) {
			++$state['tries'];
			if ( $state['tries'] >= self::MAX_TRIES ) {
				$state['code'] = '';
				self::save( $id, $state );
				return \Bookalia\Rest\Controller::invalid( array( 'email_code' => __( 'Too many wrong codes. Ask for a new code.', 'bookalia' ) ) );
			}
			self::save( $id, $state );
			return \Bookalia\Rest\Controller::invalid( array( 'email_code' => __( 'That code is not right. Check the email and try again.', 'bookalia' ) ) );
		}
		return self::confirm( $id );
	}

	/**
	 * The email is confirmed: the booking goes on like any website booking.
	 *
	 * @param int $id Booking id.
	 * @return array|WP_Error booking, plus checkout_url, card or pay_error for an online payment.
	 */
	public static function confirm( int $id ) {
		$repo    = new BookingRepository();
		$booking = $repo->find( $id );
		$state   = self::state( $id );
		if ( ! $booking || self::STATUS !== $booking['status'] || ! $state ) {
			return self::gone();
		}
		$online  = 'shop' !== $state['method'] && '' !== $state['method'];
		$target  = $online ? 'pending' : (string) $state['target'];
		$service = new BookingService( $repo );
		$kept    = $service->locked(
			static function () use ( $repo, $service, $booking, $state, $id, $target ): bool {
				// Two clicks at the same moment: only the first one goes on.
				if ( self::STATUS !== ( $repo->find( $id )['status'] ?? '' ) ) {
					return false;
				}
				// The hold ran out before the job ran: only go on when the time is still free.
				if ( strtotime( $state['until'] . ' UTC' ) <= time() && ! $service->fits( $booking ) ) {
					return false;
				}
				$repo->update(
					$id,
					array(
						'status'     => $target,
						'hold_until' => null,
					)
				);
				return true;
			}
		);
		if ( is_wp_error( $kept ) ) {
			return $kept;
		}
		$now = $kept ? null : $repo->find( $id );
		if ( ! $kept && ( ! $now || 'cancelled' === $now['status'] ) ) {
			return self::gone();
		}
		if ( $now && self::STATUS !== $now['status'] ) {
			return array(
				'booking' => $now,
				'already' => true,
			);
		}
		if ( ! $kept ) {
			self::release( $id, 'email_check_expired', true );
			return new WP_Error( 'bookalia_time_taken', __( 'This time is not free any more. Pick another time.', 'bookalia' ), array( 'status' => 409 ) );
		}
		self::forget( $id );
		$repo->log( $id, 'email_confirmed', array( 'status' => $target ) );
		if ( ! empty( $state['news'] ) && (int) $booking['customer_id'] > 0 ) {
			BookingService::keep_news( (int) $booking['customer_id'] );
		}
		/** This action is documented in src/Bookings/BookingService.php */
		do_action( 'bookalia_booking_status', $id, $target, self::STATUS );
		// The bookings made with it (for example more items from the same cart, or the other visits of a
		// repeat series) go on with it.
		foreach ( self::group( $id ) as $other ) {
			$b = $repo->find( $other );
			if ( ! $b || self::STATUS !== $b['status'] ) {
				continue;
			}
			$repo->update(
				$other,
				array(
					'status'     => $target,
					'hold_until' => null,
				)
			);
			$repo->log( $other, 'email_confirmed', array( 'status' => $target ) );
			/** This action is documented in src/Bookings/BookingService.php */
			do_action( 'bookalia_booking_status', $other, $target, self::STATUS );
		}
		$booking = (array) $repo->find( $id );
		$out     = array(
			'booking' => $booking,
			'method'  => (string) $state['method'],
		);

		if ( $online ) {
			$due = (int) $booking['total_cents'] - (int) $booking['paid_cents'];
			if ( $due <= 0 ) {
				\Bookalia\Payments\Checkout::settle( $id );
			} else {
				$url = \Bookalia\Payments\Checkout::start( $booking, (string) $state['method'], false, true );
				if ( is_wp_error( $url ) ) {
					$out['pay_error'] = $url->get_error_message();
				} else {
					$out['checkout_url'] = $url;
					$card                = \Bookalia\Payments\CardPage::config_for_url( $url );
					if ( $card ) {
						$out['card'] = $card;
					}
				}
			}
		} else {
			// Now the team and the customer hear about the new booking, as they would have.
			\Bookalia\Notifications\Notifier::created( $booking, array() );
			\Bookalia\Notifications\Alerts::created( $booking, array() );
			\Bookalia\Push\Push::on_created( $booking, array() );
			\Bookalia\Customers\AutoAccount::confirmed( $id );
		}
		/**
		 * A guest confirmed their email and the booking went on.
		 *
		 * @param array $booking The booking now.
		 * @param bool  $online  True when it goes on to an online payment.
		 */
		do_action( 'bookalia_booking_email_confirmed', $booking, $online );
		$out['booking'] = (array) $repo->find( $id );
		return $out;
	}

	/**
	 * The guest wants to use another email: let this booking go now, quietly.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	public static function cancel( int $id ): bool {
		return self::release( $id, 'email_check_changed', false );
	}

	/**
	 * Action Scheduler: the time ran out. Let the booking go and tell the guest.
	 *
	 * @param int|string $id Booking id.
	 * @return void
	 */
	public static function expire( $id ): void {
		$id    = (int) $id;
		$state = self::state( $id );
		if ( $state && strtotime( $state['until'] . ' UTC' ) > time() ) {
			return;
		}
		self::release( $id, 'email_check_expired', true );
	}

	/**
	 * Let a waiting booking go.
	 *
	 * @param int    $id    Booking id.
	 * @param string $event Log event.
	 * @param bool   $tell  Email the guest.
	 * @return bool Whether it was let go.
	 */
	private static function release( int $id, string $event, bool $tell ): bool {
		$repo    = new BookingRepository();
		$booking = $repo->find( $id );
		$work    = static function () use ( $repo, $id ): bool {
			if ( self::STATUS !== ( $repo->find( $id )['status'] ?? '' ) ) {
				return false;
			}
			$repo->update(
				$id,
				array(
					'status'     => 'cancelled',
					'hold_until' => null,
				)
			);
			return true;
		};
		// Inside the booking lock, so a guest who confirms at this very moment keeps the booking.
		$done = ( new BookingService( $repo ) )->locked( $work );
		if ( ! $booking || ! ( is_wp_error( $done ) ? $work() : $done ) ) {
			return false;
		}
		self::forget( $id );
		$repo->log( $id, $event, array() );
		foreach ( self::group( $id ) as $other ) {
			$b = $repo->find( $other );
			if ( $b && self::STATUS === $b['status'] ) {
				$repo->update(
					$other,
					array(
						'status'     => 'cancelled',
						'hold_until' => null,
					)
				);
				$repo->log( $other, $event, array( 'with' => $id ) );
			}
		}
		/** This action is documented in src/Payments/Checkout.php */
		do_action( 'bookalia_booking_released', $id );
		if ( $tell ) {
			self::$values = array( 'email_check_minutes' => (string) self::minutes() );
			Mailer::send_event( 'email_expired', $id, array( 'staff', 'admin' ), false );
			self::$values = array();
		}
		return true;
	}

	/**
	 * Bookings that go with a waiting booking: confirmed and let go together with it.
	 *
	 * @param int $id The first booking.
	 * @return int[]
	 */
	public static function group( int $id ): array {
		/**
		 * Bookings made together with a booking that waits for the guest's email. Add-ons can
		 * add more items from the same cart and the other visits of a repeat series.
		 *
		 * @param int[] $ids Booking ids.
		 * @param int   $id  The first booking.
		 */
		$ids = array_map( 'intval', (array) apply_filters( 'bookalia_email_check_group', array(), $id ) );
		return array_values( array_unique( array_diff( array_filter( $ids ), array( $id ) ) ) );
	}

	/**
	 * Add the code and link to the email being sent.
	 *
	 * @param array $values Placeholder values.
	 * @return array
	 */
	public static function values( $values ): array {
		$values = (array) $values;
		return self::$values ? array_merge( $values, self::$values ) : $values + array(
			'email_code'          => '',
			'email_check_link'    => '',
			'email_check_minutes' => (string) self::minutes(),
		);
	}

	/**
	 * Sample values for previews.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function sample( $values ): array {
		return array_merge(
			(array) $values,
			array(
				'email_code'          => '482913',
				'email_check_link'    => home_url( '/' ),
				'email_check_minutes' => (string) self::minutes(),
			)
		);
	}

	/**
	 * Show the placeholders in the "Insert details" box.
	 *
	 * @param array $groups Group => keys.
	 * @return array
	 */
	public static function placeholders( $groups ): array {
		$groups = (array) $groups;
		$name   = bookalia_term( 'booking', 'singular', true );
		if ( isset( $groups[ $name ] ) && is_array( $groups[ $name ] ) ) {
			$groups[ $name ] = array_merge( $groups[ $name ], array( 'email_code', 'email_check_link', 'email_check_minutes' ) );
		}
		return $groups;
	}

	/**
	 * The saved state of a waiting booking.
	 *
	 * @param int $id Booking id.
	 * @return array|null
	 */
	public static function state( int $id ): ?array {
		$state = get_option( self::PREFIX . $id );
		if ( ! is_array( $state ) || empty( $state['until'] ) ) {
			return null;
		}
		$state['sends']  = array_map( 'intval', (array) ( $state['sends'] ?? array() ) );
		$state['tries']  = (int) ( $state['tries'] ?? 0 );
		$state['method'] = (string) ( $state['method'] ?? 'shop' );
		$state['target'] = (string) ( $state['target'] ?? 'confirmed' );
		return $state;
	}

	/**
	 * Save the state.
	 *
	 * @param int   $id    Booking id.
	 * @param array $state State.
	 * @return void
	 */
	private static function save( int $id, array $state ): void {
		update_option( self::PREFIX . $id, $state, false );
	}

	/**
	 * Someone else decided about a booking that waited: stop waiting for its email check.
	 *
	 * @param int $id Booking id.
	 * @return bool True when it was still waiting.
	 */
	public static function settled( int $id ): bool {
		if ( ! self::state( $id ) ) {
			return false;
		}
		self::forget( $id );
		return true;
	}

	/**
	 * Remove the state and the planned job.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	private static function forget( int $id ): void {
		delete_option( self::PREFIX . $id );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( $id ), 'bookalia' );
		}
	}

	/**
	 * A keyed hash of a secret.
	 *
	 * @param int    $id     Booking id.
	 * @param string $secret Secret.
	 * @return string
	 */
	private static function hash( int $id, string $secret ): string {
		return \Bookalia\Core\SiteKey::sign( 'email-check', $id . '|' . $secret );
	}

	/**
	 * The booking is not waiting any more.
	 *
	 * @return WP_Error
	 */
	private static function gone(): WP_Error {
		/* translators: %s: business word for booking. */
		return new WP_Error( 'bookalia_email_check_gone', sprintf( __( 'This %s is not waiting for an email check any more. Book again if you still need a time.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 410 ) );
	}
}
