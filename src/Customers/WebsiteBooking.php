<?php
/**
 * Customer rules for a booking made on the website.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Bookings\BookingRepository;
use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Runs around PublicBookingController::book() for guests (people not signed in):
 * an optional email code (asked from every guest the same way), an optional password chosen while booking,
 * an optional sign in right after the booking, and the IP address saved on the booking.
 * Every rule is off by default except saving the IP address.
 *
 * Nobody gets a password or a signed-in session here without proof: either the right
 * password of an account they already have (checked by wp_authenticate()), or a code
 * emailed to the address they booked with. Without that proof the account only gets a
 * set-password link in its own inbox. Team accounts are never signed in here.
 */
final class WebsiteBooking {

	public const CODE_LIFE = EmailCode::LIFE;

	public const CODE_TRIES = EmailCode::TRIES;

	public const MIN_PASSWORD = 8;

	/**
	 * Checks before the booking is saved.
	 *
	 * @param array $p What the form sent.
	 * @return array|WP_Error State for after(): password, user (an existing account that matched the password).
	 */
	public static function before( array $p ) {
		$state = array(
			'password' => '',
			'user'     => 0,
			'existing' => false,
			// The guest typed the code we emailed to this address.
			'proved'   => false,
			'email'    => '',
		);
		if ( is_user_logged_in() ) {
			return $state;
		}
		$email   = strtolower( trim( sanitize_email( (string) ( $p['email'] ?? '' ) ) ) );
		$all     = LoginSettings::all();
		$need_pw = LoginSettings::needs_password();
		$typed   = is_string( $p['password'] ?? null ) ? (string) $p['password'] : '';
		if ( $need_pw && strlen( $typed ) < self::MIN_PASSWORD ) {
			return self::invalid( array( 'password' => __( 'Choose a password with at least 8 characters.', 'bookalia' ) ) );
		}

		// The email is proven with a code before the booking is saved when the owner asks for it,
		// when the guest chooses a password, and before a session starts after the booking. Every
		// guest is asked the same way, known or not, so the form never shows who is a customer or
		// has an account. The booking rule "Guests confirm their email" checks the email after
		// saving instead: then no account is made and nobody is signed in until the link is opened.
		$later    = ! $need_pw && \Bookalia\Bookings\EmailCheck::needed( $p, $state );
		$for_auto = ! empty( $all['auto_login'] ) && AutoAccount::wanted( array_merge( $p, array( 'source' => 'website' ) ) );
		if ( ! $later && ( $need_pw || ! empty( $all['new_code'] ) || $for_auto ) ) {
			$code = preg_replace( '/\D+/', '', is_scalar( $p['email_code'] ?? '' ) ? (string) ( $p['email_code'] ?? '' ) : '' );
			if ( '' === $code ) {
				$sent = self::send_code( $email );
				if ( is_wp_error( $sent ) ) {
					return $sent;
				}
				return self::invalid( array( 'email_code' => __( 'We sent a 6 digit code to your email. Type it here to finish.', 'bookalia' ) ) );
			}
			$ok = self::check_code( $email, (string) $code );
			if ( is_wp_error( $ok ) ) {
				return $ok;
			}
			$state['proved'] = true;
			$state['email']  = $email;
		}

		if ( $need_pw ) {
			// Only reached with the code from this inbox, so the answers below go to its owner.
			$user = get_user_by( 'email', $email );
			if ( $user instanceof WP_User ) {
				// The account's own password, checked the WordPress way so login limits and other
				// security plugins see the try. Team accounts sign in on the WordPress login page.
				if ( ! CustomerAuth::may_try_password( $email ) ) {
					return new WP_Error( 'bookalia_too_many', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
				}
				$known = CustomerAuth::may_sign_in( $user ) ? wp_authenticate( $user->user_login, $typed ) : null;
				if ( ! $known instanceof WP_User || (int) $known->ID !== (int) $user->ID ) {
					CustomerAuth::wrong_password( $email );
					return self::invalid( array( 'password' => __( 'This email already has an account. Type its password, or sign in first.', 'bookalia' ) ) );
				}
				/** This filter is documented in src/Customers/CustomerAuth.php */
				$stop = apply_filters( 'bookalia_portal_password_ok', null, $known );
				if ( is_wp_error( $stop ) ) {
					return $stop;
				}
				$state['user'] = (int) $user->ID;
			} else {
				$leak = LeakCheck::refuse( $typed );
				if ( '' !== $leak ) {
					return self::invalid( array( 'password' => $leak ) );
				}
			}
			// This email or mobile already belongs to a customer with no account. Typing a password
			// here must not take that record over: they get the usual set-password email instead.
			$state['existing']  = ! $state['user'] && self::known( $email, (string) ( $p['phone'] ?? '' ) );
			$state['password']  = $state['existing'] ? '' : $typed;
			AutoAccount::$quiet = ! $state['user'] && ! $state['existing'];
		}
		return $state;
	}

	/**
	 * After the booking is saved: the IP address, the chosen password and the sign in.
	 *
	 * @param array $booking Saved booking.
	 * @param array $state   From before().
	 * @return bool Whether the customer is now signed in.
	 */
	public static function after( array $booking, array $state ): bool {
		$id = (int) ( $booking['id'] ?? 0 );
		if ( $id && ! empty( $state['proved'] ) && '' !== (string) ( $state['email'] ?? '' ) ) {
			// The booking is saved: the emailed code is used up.
			EmailCode::done( (string) $state['email'], 'booking' );
		}
		self::news( (int) ( $booking['customer_id'] ?? 0 ), $state );
		if ( $id && PrivacySettings::saves_ip() ) {
			$ip = self::ip();
			if ( '' !== $ip ) {
				( new BookingRepository() )->update( $id, array( 'ip' => $ip ) );
			}
		}
		// Waiting for the email check: no account and no sign in until the email is confirmed.
		if ( is_user_logged_in() || ! $id || \Bookalia\Bookings\EmailCheck::STATUS === (string) ( $booking['status'] ?? '' ) ) {
			AutoAccount::$quiet = false;
			return false;
		}
		$customer_id = (int) ( $booking['customer_id'] ?? 0 );
		$user_id     = (int) $state['user'];
		$fresh       = false;

		AutoAccount::$quiet = false;
		$proved             = ! empty( $state['proved'] );
		if ( '' !== $state['password'] && ! $user_id && $customer_id && $proved ) {
			// The guest chose a password and proved the email with the code: make the account
			// now, even before an online payment.
			$repo     = new CustomerRepository();
			$customer = $repo->find( $customer_id );
			$linked   = $customer && ! empty( $customer['wp_user_id'] ) && AutoAccount::made_now( $customer_id );
			$same     = $customer && strtolower( trim( (string) $customer['email'] ) ) === (string) ( $state['email'] ?? '' );
			if ( $same && ( $linked || ( empty( $customer['wp_user_id'] ) && ! get_user_by( 'email', (string) $customer['email'] ) ) ) ) {
				// user_for() only gives the account whose own email is this customer's email.
				$user = ( new CustomerAuth( $repo ) )->user_for( $customer_id );
				if ( $user instanceof WP_User && CustomerAuth::may_sign_in( $user ) && strtolower( (string) $user->user_email ) === (string) ( $state['email'] ?? '' ) ) {
					wp_set_password( $state['password'], (int) $user->ID );
					AutoAccount::password_set( (int) $user->ID );
					// The code proved this email: remember it, so the password they chose stays.
					( new CustomerAuth( $repo ) )->customer_for( $user, true );
					// They know their password, so no set-password email.
					add_user_meta( (int) $user->ID, AutoAccount::SENT_META, time(), true );
					$user_id = (int) $user->ID;
					$fresh   = true;
				}
			}
		} elseif ( $user_id && $customer_id ) {
			$repo     = new CustomerRepository();
			$customer = $repo->find( $customer_id );
			$account  = get_userdata( $user_id );
			// Only the customer with the account's own email is linked to it. A booking can find
			// another customer by its mobile number, and that one must never open in this account.
			// A customer who was here before this booking is only linked once the account proved
			// that email (a code or a link in that inbox), the same rule as CustomerAuth::customer_for().
			$email = $account ? strtolower( (string) $account->user_email ) : '';
			if ( $account && $proved && '' !== $email && (string) ( $state['email'] ?? '' ) === $email ) {
				// The account's password and the emailed code were both right: the email is proven.
				update_user_meta( $user_id, CustomerAuth::PROVED_META, $email );
			}
			$same   = $customer && '' !== $email && strtolower( (string) $customer['email'] ) === $email;
			$proved = $same && ( \Bookalia\Bookings\BookingService::customer_made_now( (int) $customer_id ) || (string) get_user_meta( $user_id, CustomerAuth::PROVED_META, true ) === $email );
			if ( $customer && empty( $customer['wp_user_id'] ) && $proved ) {
				$repo->save( array( 'wp_user_id' => $user_id ), $customer_id );
			}
		}

		// An account made now for a customer who was already here (found by email or mobile)
		// only gets the set-password email, never a signed-in session for whoever booked.
		if ( ! $user_id && $customer_id && $proved && AutoAccount::made_now( $customer_id ) && \Bookalia\Bookings\BookingService::customer_made_now( $customer_id ) ) {
			// The guest proved this email with the code a moment ago: the account is made now.
			$repo     = new CustomerRepository();
			$customer = $repo->find( $customer_id );
			$auth     = new CustomerAuth( $repo );
			$made     = $customer && strtolower( (string) $customer['email'] ) === (string) ( $state['email'] ?? '' ) && ! get_user_by( 'email', (string) $customer['email'] ) ? $auth->user_for( $customer_id ) : null;
			if ( $made instanceof WP_User && CustomerAuth::may_sign_in( $made ) ) {
				add_user_meta( (int) $made->ID, AutoAccount::MADE_META, time(), true );
				$auth->customer_for( $made, true );
				$user_id = (int) $made->ID;
				$fresh   = true;
			}
		}

		// Sign in only with proof: the account's own password was typed (checked in before()),
		// or this booking made the account for an email the guest proved with the emailed code.
		// Never an account that can change the site, and never one found only by its email.
		$all = LoginSettings::all();
		if ( empty( $all['auto_login'] ) || ! $user_id || ( ! $fresh && ! $state['user'] ) ) {
			return false;
		}
		$user = get_userdata( $user_id );
		if ( ! $user instanceof WP_User ) {
			return false;
		}
		// A new account must be the one for the very address the code went to.
		if ( ! $state['user'] && ( ! $proved || strtolower( (string) $user->user_email ) !== (string) ( $state['email'] ?? '' ) ) ) {
			return false;
		}
		return CustomerAuth::sign_in_customer( $user, false );
	}

	/**
	 * A yes to offers and news for a customer who was already here: saved only when the guest
	 * proved this customer's email, with the emailed code or the password of its account.
	 *
	 * @param int   $customer_id Customer id.
	 * @param array $state       From before().
	 * @return void
	 */
	private static function news( int $customer_id, array $state ): void {
		if ( ! $customer_id || ! \Bookalia\Bookings\BookingService::said_yes_to_news( $customer_id ) ) {
			return;
		}
		$customer = ( new CustomerRepository() )->find( $customer_id );
		$email    = strtolower( trim( (string) ( $customer['email'] ?? '' ) ) );
		if ( '' !== $email && ! empty( $state['proved'] ) && (string) ( $state['email'] ?? '' ) === $email ) {
			\Bookalia\Bookings\BookingService::keep_news( $customer_id );
		}
	}

	/**
	 * Whether this contact is already a customer, by the owner's matching rule.
	 *
	 * @param string $email Email.
	 * @param string $phone Mobile.
	 * @return bool
	 */
	public static function known( string $email, string $phone ): bool {
		return null !== ( new CustomerRepository() )->match_visitor( $email, CustomerValidator::phone_key( $phone ), LoginSettings::match_by() );
	}

	/**
	 * Email a code to a new contact.
	 *
	 * @param string $email Email.
	 * @return true|WP_Error
	 */
	public static function send_code( string $email ) {
		if ( '' === $email || ! is_email( $email ) ) {
			return self::invalid( array( 'email' => __( 'Add a valid email. Your confirmation goes there.', 'bookalia' ) ) );
		}
		/* translators: %s: business word for booking. */
		return EmailCode::send( $email, 'booking', sprintf( __( 'the %s form', 'bookalia' ), bookalia_term( 'booking' ) ) );
	}

	/**
	 * Check a typed code. A right code works for one saved booking.
	 *
	 * @param string $email Email.
	 * @param string $code  Code.
	 * @return true|WP_Error
	 */
	public static function check_code( string $email, string $code ) {
		// Kept until the booking is saved (see after()).
		switch ( EmailCode::check( $email, 'booking', $code, true ) ) {
			case 'ok':
				return true;
			case 'gone':
				return self::invalid( array( 'email_code' => __( 'This code has run out. Leave the box empty and book again for a new one.', 'bookalia' ) ) );
			case 'tries':
				return self::invalid( array( 'email_code' => __( 'Too many wrong codes. Leave the box empty and book again for a new one.', 'bookalia' ) ) );
			default:
				return self::invalid( array( 'email_code' => __( 'That code is not right. Check the email and try again.', 'bookalia' ) ) );
		}
	}

	/**
	 * The visitor's IP address, checked. Proxy headers are not trusted.
	 *
	 * @return string
	 */
	public static function ip(): string {
		$ip = \Bookalia\Support\ClientIp::get();
		/**
		 * The IP address saved on a website booking. Sites behind a trusted proxy can
		 * return the real visitor address here.
		 *
		 * @param string $ip Visitor address (see Support\ClientIp).
		 */
		$ip = (string) apply_filters( 'bookalia_booking_ip', $ip );
		return false !== filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/**
	 * A field error.
	 *
	 * @param array $errors Errors.
	 * @return WP_Error
	 */
	private static function invalid( array $errors ): WP_Error {
		return \Bookalia\Rest\Controller::invalid( $errors );
	}
}
