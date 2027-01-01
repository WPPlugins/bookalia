<?php
/**
 * Customer sign in: a one-time email code or a password, as a normal WordPress user.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Core\SiteKey;
use Bookalia\Notifications\Mailer;
use WP_Error;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Customers are WordPress users with Bookalia's own customer role (it can only "read"),
 * linked to their customer record. They need an account to see, move and cancel their own
 * bookings on the website.
 *
 * The rules that keep this safe:
 * - A password sign in goes through wp_authenticate(), so WordPress and security plugins
 *   check it like any other login.
 * - A sign in code or a reset link is only ever sent to the WordPress account's own email
 *   address (user_email). The email saved on a customer record, which the team can edit,
 *   never decides who is signed in.
 * - Only customer accounts (see may_sign_in()) sign in here at all: with a password, a code
 *   or a reset link. Anyone who can change the site uses the WordPress login page.
 * - No WordPress account is made, and nobody is signed in, before the email address is proven
 *   with an emailed code or link. A customer who booked before gets our own signed link
 *   (AutoAccount::invite_link()) in their own inbox; the account is made only when that link is
 *   opened and a password is chosen.
 * - Code and link sign ins run WordPress' authenticate filter, so login limit and two-step
 *   plugins see them. Password sign ins go through wp_authenticate().
 * - A customer record is only linked to an account that proved the record's email address
 *   (see customer_for()).
 * Codes are 6 digits, last 10 minutes, allow 5 tries and are rate limited. Reset links last
 * 1 hour and sign the account out everywhere else.
 */
final class CustomerAuth {

	public const CODE_LIFE      = 10 * MINUTE_IN_SECONDS;
	public const CODE_TRIES     = 5;
	public const CODES_PER_HOUR = 5;
	public const RESET_LIFE     = HOUR_IN_SECONDS;

	/**
	 * User meta: the email address this account proved (a code or a link in that inbox).
	 */
	public const PROVED_META = 'bookalia_email_proved';

	/**
	 * Wrong passwords for one account in 15 minutes before it waits.
	 */
	public const FAILS_PER_ACCOUNT = 10;

	/**
	 * Customers.
	 *
	 * @var CustomerRepository
	 */
	private CustomerRepository $repo;

	/**
	 * Set up.
	 *
	 * @param CustomerRepository|null $repo Repository.
	 */
	public function __construct( ?CustomerRepository $repo = null ) {
		$this->repo = $repo ? $repo : new CustomerRepository();
	}

	/**
	 * Email a sign in code. Says the same thing whether or not we know the email,
	 * so nobody can find out who is a customer.
	 *
	 * @param string $email Email.
	 * @return true|WP_Error
	 */
	public function send_code( string $email ) {
		if ( ! LoginSettings::allows( 'code' ) ) {
			return self::way_off();
		}
		$email = strtolower( trim( sanitize_email( $email ) ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'bookalia_email', bookalia_text( 'errors.add_a_valid_email', __( 'Add a valid email.', 'bookalia' ) ), array( 'status' => 422 ) );
		}
		if ( ! self::allowed( 'code_ip', 20 ) || ! self::allowed( 'code_' . $email, self::CODES_PER_HOUR ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many codes asked for. Wait a while and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		// Nobody to sign in with this address (unknown, a team account, or a customer whose
		// account uses another email): say the same thing and send nothing.
		if ( ! in_array( $this->who( $email )[0], array( 'user', 'customer' ), true ) ) {
			// A code nobody knows, so typing codes for this address answers like any wrong code.
			set_transient(
				self::key( $email ),
				array(
					'hash'  => self::hash( $email, bin2hex( random_bytes( 16 ) ) ),
					'tries' => 0,
					'until' => time() + self::CODE_LIFE,
				),
				self::CODE_LIFE
			);
			return true;
		}
		$code = (string) random_int( 100000, 999999 );
		set_transient(
			self::key( $email ),
			array(
				'hash'  => self::hash( $email, $code ),
				'tries' => 0,
				'until' => time() + self::CODE_LIFE,
			),
			self::CODE_LIFE
		);

		$values  = Mailer::sample();
		$subject = sprintf(
			/* translators: 1: code, 2: business name. */
			__( '%1$s is your sign in code for %2$s', 'bookalia' ),
			$code,
			$values['business_name']
		);
		$body = __( 'Hi,', 'bookalia' ) . "\n\n" . sprintf(
			/* translators: %s: code. */
			__( 'Your sign in code is %s. It works for 10 minutes.', 'bookalia' ),
			$code
		) . "\n\n" . __( 'If you did not ask for it, you can ignore this email.', 'bookalia' );

		Mailer::send(
			$email,
			array(
				'subject' => $subject,
				'body'    => $body,
				'cc'      => '',
				'ics'     => false,
			),
			array()
		);
		return true;
	}

	/**
	 * Check a code. On success the person is signed in.
	 *
	 * @param string $email    Email.
	 * @param string $code     Code.
	 * @param bool   $remember Stay signed in after the browser closes.
	 * @return int|WP_Error Customer id.
	 */
	public function verify_code( string $email, string $code, bool $remember = true ) {
		if ( ! LoginSettings::allows( 'code' ) ) {
			return self::way_off();
		}
		$email = strtolower( trim( sanitize_email( $email ) ) );
		$code  = preg_replace( '/\D+/', '', $code );
		// Each code allows 5 tries, and asking for new codes is limited too, so guessing stays slow.
		if ( ! self::allowed( 'verify_ip', 30, 15 * MINUTE_IN_SECONDS ) || ! self::allowed( 'verify_' . $email, 12 ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$saved = get_transient( self::key( $email ) );
		if ( ! is_array( $saved ) ) {
			return new WP_Error( 'bookalia_code_gone', bookalia_text( 'errors.code_gone', __( 'This code has run out. Ask for a new one.', 'bookalia' ) ), array( 'status' => 422 ) );
		}
		if ( ! hash_equals( (string) $saved['hash'], self::hash( $email, (string) $code ) ) ) {
			++$saved['tries'];
			if ( $saved['tries'] >= self::CODE_TRIES ) {
				delete_transient( self::key( $email ) );
				return new WP_Error( 'bookalia_code_tries', __( 'Too many wrong codes. Ask for a new one.', 'bookalia' ), array( 'status' => 429 ) );
			}
			// A wrong try never makes the code last longer.
			set_transient( self::key( $email ), $saved, max( 1, (int) ( $saved['until'] ?? 0 ) - time() ) );
			return new WP_Error( 'bookalia_code_wrong', bookalia_text( 'errors.code_wrong', __( 'That code is not right. Check the email and try again.', 'bookalia' ) ), array( 'status' => 422 ) );
		}
		delete_transient( self::key( $email ) );

		// The code proved this email address. Sign in the account whose own email it is, or
		// make that account now for a customer who has none. Looked up again here, so a change
		// made after the code was sent can not point it at another account.
		list( $kind, $found ) = $this->who( $email );
		if ( 'user' === $kind ) {
			$user = self::end_unproven( $found );
		} elseif ( 'customer' === $kind ) {
			$user = $this->user_for( (int) $found );
			if ( is_wp_error( $user ) ) {
				return $user;
			}
		} else {
			return new WP_Error( 'bookalia_code_gone', bookalia_text( 'errors.code_gone', __( 'This code has run out. Ask for a new one.', 'bookalia' ) ), array( 'status' => 422 ) );
		}
		$signed = self::sign_in( $user, $remember );
		if ( is_wp_error( $signed ) ) {
			return $signed;
		}
		$customer = $this->customer_for( $user, true );
		if ( ! $customer ) {
			return new WP_Error( 'bookalia_save_failed', __( 'We could not open your account. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return $customer;
	}

	/**
	 * Whether a password may be tried for this login now. The same lock as the sign in form.
	 *
	 * @param string $login Username or email.
	 * @return bool
	 */
	public static function may_try_password( string $login ): bool {
		return self::count( 'pw_fail_' . strtolower( trim( $login ) ) ) < self::FAILS_PER_ACCOUNT;
	}

	/**
	 * Count a wrong password for this login.
	 *
	 * @param string $login Username or email.
	 * @return void
	 */
	public static function wrong_password( string $login ): void {
		self::allowed( 'pw_fail_' . strtolower( trim( $login ) ), 0, 15 * MINUTE_IN_SECONDS );
	}

	/**
	 * Sign in with a username or email and a password.
	 *
	 * @param string $login    Username or email.
	 * @param string $password Password.
	 * @param bool   $remember Stay signed in after the browser closes ("Remember me").
	 * @return int|WP_Error Customer id.
	 */
	public function password( string $login, string $password, bool $remember = false ) {
		$login = trim( $login );
		$login = is_email( $login ) ? sanitize_email( $login ) : sanitize_user( $login );
		if ( ! LoginSettings::allows( 'password' ) ) {
			return self::way_off();
		}
		if ( ! self::allowed( 'pw_ip', 20, 15 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$account = 'pw_fail_' . strtolower( trim( $login ) );
		if ( self::count( $account ) >= self::FAILS_PER_ACCOUNT ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$wrong = new WP_Error( 'bookalia_login', bookalia_text( 'errors.login_wrong', __( 'The email or password is not right.', 'bookalia' ) ), array( 'status' => 422 ) );
		// Only customer accounts sign in here. Anyone who can change the site uses the WordPress
		// login page, with every protection that page has. A team account gets the same answer
		// as a wrong password, after the same amount of work, and its password is never looked
		// at, so this form tells nobody which emails belong to the team or whether a password is right.
		$named = is_email( trim( $login ) ) ? get_user_by( 'email', trim( $login ) ) : get_user_by( 'login', trim( $login ) );
		if ( $named instanceof WP_User && ! self::may_sign_in( $named ) ) {
			wp_hash_password( $password );
			self::allowed( $account, 0, 15 * MINUTE_IN_SECONDS );
			return $wrong;
		}
		$user = wp_authenticate( trim( $login ), $password );
		if ( is_wp_error( $user ) || ! $user instanceof WP_User || ! self::may_sign_in( $user ) ) {
			self::allowed( $account, 0, 15 * MINUTE_IN_SECONDS );
			return $wrong;
		}
		/**
		 * Stop a portal password sign in after the password was right, for example for a second
		 * step. It runs after the limits above, so it never tells anyone a password is right when
		 * the account or this address is locked.
		 *
		 * @param WP_Error|null $stop Null to go on.
		 * @param WP_User       $user The person.
		 */
		$stop = apply_filters( 'bookalia_portal_password_ok', null, $user );
		if ( is_wp_error( $stop ) ) {
			return $stop;
		}
		$customer = $this->customer_for( $user );
		if ( ! $customer ) {
			// This account never proved its email, so no customer record opens or is made yet.
			return new WP_Error( 'bookalia_prove_email', __( 'To open your bookings, sign in once with a code sent to your email, or use Forgot password.', 'bookalia' ), array( 'status' => 422 ) );
		}
		// wp_authenticate() checked the password above, with every check WordPress and other
		// plugins add to a login (the authenticate filter ran there). The cookie is the normal
		// WordPress login cookie.
		self::start_session( $user, $remember, false );
		return $customer;
	}

	/**
	 * Email a link to set a new password. The link opens the Reset password page and
	 * works for 1 hour. Says the same thing whether or not we know the email.
	 *
	 * @param string $email Email.
	 * @param string $page  Address of the Reset password page. Empty uses the WordPress one.
	 * @return true|WP_Error
	 */
	public function send_reset( string $email, string $page = '' ) {
		if ( ! LoginSettings::allows( 'password' ) ) {
			return self::way_off();
		}
		$email = strtolower( trim( sanitize_email( $email ) ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'bookalia_email', bookalia_text( 'errors.add_a_valid_email', __( 'Add a valid email.', 'bookalia' ) ), array( 'status' => 422 ) );
		}
		if ( ! self::allowed( 'reset_ip', 10 ) || ! self::allowed( 'reset_' . $email, 3 ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many links asked for. Wait a while and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		// The link only goes to the account's own email address, and only for a customer account.
		list( $kind, $found ) = $this->who( $email );
		$user                 = 'user' === $kind ? $found : null;
		if ( 'customer' === $kind ) {
			// A customer record with no account yet (from a booking or an import). Nothing is made
			// now: the email gets our own signed link, and the account is only made when that link
			// is opened and a password is chosen (reset_password()), so the email is proven first.
			self::send_reset_mail( $email, AutoAccount::invite_link( (array) $this->repo->find( (int) $found ), $page, false, self::RESET_LIFE ) );
			return true;
		}
		if ( ! $user instanceof WP_User || ! self::may_sign_in( $user ) || strtolower( (string) $user->user_email ) !== $email ) {
			return true;
		}
		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return true;
		}
		// A new key from "Forgot password" works for 1 hour, not the 7 days of the account email.
		delete_user_meta( (int) $user->ID, AutoAccount::UNTIL_META );
		$args = array(
			'key'   => $key,
			'login' => rawurlencode( $user->user_login ),
		);
		$link = '' !== $page
			? add_query_arg( $args, $page )
			: add_query_arg(
				array(
					'action' => 'rp',
					'key'    => $key,
					'login'  => rawurlencode( $user->user_login ),
				),
				wp_login_url()
			);
		self::send_reset_mail( $email, $link );
		return true;
	}

	/**
	 * The "Set a new password" email.
	 *
	 * @param string $email Address.
	 * @param string $link  Link to set the password.
	 * @return void
	 */
	private static function send_reset_mail( string $email, string $link ): void {
		if ( '' === $link ) {
			return;
		}
		$values  = Mailer::sample();
		$subject = sprintf(
			/* translators: %s: business name. */
			__( 'Set a new password for %s', 'bookalia' ),
			$values['business_name']
		);
		$body = '<p>' . esc_html__( 'Hi,', 'bookalia' ) . '</p><p>' . esc_html__( 'Open this link to set a new password. It works for 1 hour.', 'bookalia' ) . '</p><p><a href="{reset_link}">' . esc_html__( 'Set a new password', 'bookalia' ) . '</a></p><p>' . esc_html__( 'If you did not ask for it, you can ignore this email. Your password stays the same.', 'bookalia' ) . '</p>';

		Mailer::send(
			$email,
			array(
				'subject' => $subject,
				'body'    => $body,
				'cc'      => '',
				'ics'     => false,
			),
			array( 'reset_link' => $link )
		);
	}

	/**
	 * Set a new password from a reset link. Every other device is signed out, then the
	 * person is signed in here.
	 *
	 * The link is WordPress' own reset key, or Bookalia's signed link for a customer with no
	 * account yet (AutoAccount::invite_link(), from "Your account is ready" or Forgot password).
	 * That one makes the account now: the link came to the customer's own inbox, so the email
	 * is proven.
	 *
	 * @param string $login    Username from the link (the email for a signed link).
	 * @param string $key      Key from the link.
	 * @param string $password New password.
	 * @return int|WP_Error Customer id.
	 */
	public function reset_password( string $login, string $key, string $password ) {
		if ( ! LoginSettings::allows( 'password' ) ) {
			return self::way_off();
		}
		if ( ! self::allowed( 'rp_ip', 10, 15 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$gone = new WP_Error( 'bookalia_reset_gone', __( 'This link has run out or was already used. Ask for a new one.', 'bookalia' ), array( 'status' => 422 ) );
		if ( AutoAccount::is_invite( $key ) ) {
			return $this->accept_invite( $key, $password, $gone );
		}
		$life = static function () use ( $login ): int {
			return AutoAccount::key_life( sanitize_user( $login ), self::RESET_LIFE );
		};
		add_filter( 'password_reset_expiration', $life, 99 );
		$user = check_password_reset_key( sanitize_text_field( $key ), sanitize_user( $login ) );
		remove_filter( 'password_reset_expiration', $life, 99 );
		// Team accounts set their password on the WordPress login page, never here.
		if ( is_wp_error( $user ) || ! $user instanceof WP_User || ! self::may_sign_in( $user ) ) {
			return $gone;
		}
		$bad = self::password_problem( $password, $user );
		if ( $bad ) {
			return $bad;
		}
		// The reset key came to the account's own inbox, so the email is proven.
		$customer = $this->customer_for( $user, true );
		if ( ! $customer ) {
			return new WP_Error( 'bookalia_save_failed', __( 'We could not open your account. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return $this->finish_reset( $user, $password, $customer, true );
	}

	/**
	 * Set the first password from Bookalia's signed link, and make the account now.
	 *
	 * @param string   $key      Signed link key.
	 * @param string   $password New password.
	 * @param WP_Error $gone     The "link ran out" error.
	 * @return int|WP_Error Customer id.
	 */
	private function accept_invite( string $key, string $password, WP_Error $gone ) {
		$customer_id = AutoAccount::check_invite( $key, false );
		$customer    = $customer_id ? $this->repo->find( $customer_id ) : null;
		if ( ! $customer ) {
			return $gone;
		}
		$existing = get_user_by( 'email', strtolower( trim( (string) $customer['email'] ) ) );
		$existing = $existing instanceof WP_User ? $existing : null;
		$bad      = self::password_problem( $password, $existing );
		if ( $bad ) {
			return $bad;
		}
		// Used up now, before the account is made, so the same link can not be used twice.
		if ( AutoAccount::check_invite( $key, true ) !== $customer_id ) {
			return $gone;
		}
		$user = $this->user_for( $customer_id );
		if ( ! $user instanceof WP_User || ! self::may_sign_in( $user ) ) {
			return $gone;
		}
		if ( ! $existing ) {
			add_user_meta( (int) $user->ID, AutoAccount::MADE_META, time(), true );
		}
		// The link came to this inbox: the email is proven.
		$linked = $this->customer_for( $user, true );
		if ( ! $linked ) {
			return new WP_Error( 'bookalia_save_failed', __( 'We could not open your account. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		// They chose their password, so no other set-password email.
		add_user_meta( (int) $user->ID, AutoAccount::SENT_META, time(), true );
		return $this->finish_reset( $user, $password, $linked, null !== $existing );
	}

	/**
	 * Why a new password can not be used, or null. For an account that exists it also runs
	 * WordPress' validate_password_reset action, so other plugins can refuse the password.
	 *
	 * @param string       $password New password.
	 * @param WP_User|null $user     The account, when there is one.
	 * @return WP_Error|null
	 */
	private static function password_problem( string $password, ?WP_User $user ): ?WP_Error {
		if ( ! self::strong( $password ) ) {
			return \Bookalia\Rest\Controller::invalid( array( 'password' => __( 'Use 8 or more characters with letters and numbers.', 'bookalia' ) ) );
		}
		$leak = LeakCheck::refuse( $password );
		if ( '' !== $leak ) {
			return \Bookalia\Rest\Controller::invalid( array( 'password' => $leak ) );
		}
		if ( $user ) {
			$errors = new WP_Error();
			/** This action is documented in wp-login.php */
			do_action( 'validate_password_reset', $errors, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook, so other plugins check the new password.
			if ( $errors->has_errors() ) {
				return \Bookalia\Rest\Controller::invalid( array( 'password' => wp_strip_all_tags( $errors->get_error_message() ) ) );
			}
		}
		return null;
	}

	/**
	 * Save the new password, sign out every other device and sign in here.
	 *
	 * @param WP_User $user     User.
	 * @param string  $password New password.
	 * @param int     $customer Customer id.
	 * @param bool    $reset    True when the account was there before: WordPress' reset_password()
	 *                          runs (password_reset and after_password_reset) and the "password was
	 *                          changed" email goes out. False for an account made a moment ago.
	 * @return int|WP_Error Customer id.
	 */
	private function finish_reset( WP_User $user, string $password, int $customer, bool $reset ) {
		if ( $reset ) {
			// Sets the new password with WordPress' own hooks.
			reset_password( $user, $password );
			self::tell_password_changed( $user );
		} else {
			wp_set_password( $password, (int) $user->ID );
		}
		// wp_set_password() also removes the used reset key, so the link can not be used again.
		delete_user_meta( (int) $user->ID, AutoAccount::UNTIL_META );
		AutoAccount::password_set( (int) $user->ID );
		self::end_access( (int) $user->ID );
		$fresh  = get_userdata( (int) $user->ID );
		$signed = self::sign_in( $fresh ? $fresh : $user, false );
		return is_wp_error( $signed ) ? $signed : $customer;
	}

	/**
	 * Make an account: a WordPress user and a customer, then sign in. In two steps, so no
	 * account exists and nobody is signed in until the email address is proven:
	 *
	 * 1. Without a code: a 6 digit code is emailed. Nothing is saved. The answer is 0.
	 * 2. With the right code: the account is made and the person is signed in.
	 *
	 * When the email already has an account, nothing is made. That address gets an email with
	 * a sign in link instead of a code, and the answer is 0 as well, so the form never tells
	 * anyone which emails have an account.
	 *
	 * @param array $in first_name, last_name, email, password, email_code.
	 * @return int|WP_Error Customer id, or 0 when a code (or the "you have an account" email) was sent.
	 */
	public function register( array $in ) {
		if ( ! LoginSettings::allows( 'password' ) ) {
			return self::way_off();
		}
		$email    = strtolower( trim( sanitize_email( \Bookalia\Support\HookInput::raw( $in['email'] ?? '' ) ) ) );
		$first    = trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $in['first_name'] ?? '' ) ) );
		$password = \Bookalia\Support\HookInput::raw( $in['password'] ?? '' );
		$code     = (string) preg_replace( '/\D+/', '', is_scalar( $in['email_code'] ?? '' ) ? (string) ( $in['email_code'] ?? '' ) : '' );
		// Asking for a code is limited harder than typing one.
		if ( '' === $code ? ! self::allowed( 'reg_ip', 5 ) : ! self::allowed( 'regv_ip', 30, 15 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many new accounts from here. Try again later.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$errors = array();
		if ( '' === $first ) {
			$errors['first_name'] = __( 'Add your first name', 'bookalia' );
		}
		if ( '' === $email || ! is_email( $email ) ) {
			$errors['email'] = bookalia_text( 'errors.add_a_valid_email', __( 'Add a valid email.', 'bookalia' ) );
		}
		if ( ! self::strong( $password ) ) {
			$errors['password'] = __( 'Use 8 or more characters with letters and numbers.', 'bookalia' );
		} elseif ( ! $errors ) {
			$leak = LeakCheck::refuse( $password );
			if ( '' !== $leak ) {
				$errors['password'] = $leak;
			}
		}
		if ( $errors ) {
			return \Bookalia\Rest\Controller::invalid( $errors );
		}
		if ( '' === $code ) {
			// The same checks as WordPress' own sign up form, so anti-spam plugins see this one.
			$checks = new WP_Error();
			$name   = self::username( $email );
			/** This action is documented in wp-includes/user.php */
			do_action( 'register_post', $name, $email, $checks ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
			/** This filter is documented in wp-includes/user.php */
			$checks = apply_filters( 'registration_errors', $checks, $name, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
			if ( is_wp_error( $checks ) && $checks->has_errors() ) {
				return new WP_Error( 'bookalia_register_refused', wp_strip_all_tags( $checks->get_error_message() ), array( 'status' => 422 ) );
			}
		}
		// A customer record with this email (from a booking, an import or the team) belongs to the
		// person who owns the email. A new password account would take it over without proof, so
		// treat it like an existing account: they get an email and sign in with a code instead.
		$taken = email_exists( $email ) || $this->repo->match( $email, '' );
		$wrong = \Bookalia\Rest\Controller::invalid( array( 'email_code' => bookalia_text( 'errors.code_wrong', __( 'That code is not right. Check the email and try again.', 'bookalia' ) ) ) );
		if ( '' === $code ) {
			if ( $taken ) {
				$limit = EmailCode::decoy( $email, 'register' );
				if ( is_wp_error( $limit ) ) {
					return $limit;
				}
				self::email_account_exists( $email );
				return 0;
			}
			$sent = EmailCode::send( $email, 'register', __( 'the page where you make your account', 'bookalia' ) );
			return is_wp_error( $sent ) ? $sent : 0;
		}
		$checked = EmailCode::check( $email, 'register', $code );
		if ( $taken && 'ok' === $checked ) {
			// No real code is ever sent for an address that has an account.
			return $wrong;
		}
		if ( 'ok' !== $checked ) {
			return 'wrong' === $checked ? $wrong : \Bookalia\Rest\Controller::invalid( array( 'email_code' => __( 'This code has run out. Clear the code box and try again for a new one.', 'bookalia' ) ) );
		}
		Role::ensure();
		$user_id = wp_insert_user(
			array(
				'user_login'   => self::username( $email ),
				'user_email'   => $email,
				'user_pass'    => $password,
				'first_name'   => $first,
				'last_name'    => trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $in['last_name'] ?? '' ) ) ),
				'display_name' => $first,
				'role'         => Role::NAME,
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return new WP_Error( 'bookalia_save_failed', __( 'We could not make your account. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		AutoAccount::password_set( (int) $user_id );
		$user     = get_userdata( (int) $user_id );
		$customer = $user ? $this->customer_for( $user, true ) : 0;
		if ( ! $customer ) {
			return new WP_Error( 'bookalia_save_failed', __( 'We could not make your account. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		// The account was made a moment ago for an email proven by the code, with the customer role.
		$signed = self::sign_in( $user, true );
		return is_wp_error( $signed ) ? $signed : $customer;
	}

	/**
	 * Tell the owner of an email that someone tried to make an account with it. At most 3 a
	 * day per address, so the form can not be used to fill someone's inbox.
	 *
	 * @param string $email Email that already has an account.
	 * @return void
	 */
	private static function email_account_exists( string $email ): void {
		$user = get_user_by( 'email', $email );
		if ( $user ? ! self::may_sign_in( $user ) : ! ( new CustomerRepository() )->match( $email, '' ) ) {
			return;
		}
		if ( ! self::allowed( 'regx_' . $email, 3, DAY_IN_SECONDS ) ) {
			return;
		}
		$pages  = new \Bookalia\Front\Pages\Pages();
		$login  = $pages->url( 'login' );
		$reset  = $pages->url( 'reset-password' );
		$values = Mailer::sample();
		$body   = '<p>' . esc_html__( 'Hi,', 'bookalia' ) . '</p><p>' . esc_html__( 'Someone tried to make a new account with this email. You already have an account, so nothing changed.', 'bookalia' ) . '</p>';
		if ( '' !== $login ) {
			$body .= '<p><a href="{login_link}">' . esc_html__( 'Sign in', 'bookalia' ) . '</a></p>';
		}
		if ( '' !== $reset ) {
			$body .= '<p>' . esc_html__( 'Forgot your password?', 'bookalia' ) . ' <a href="{reset_page}">' . esc_html__( 'Set a new one', 'bookalia' ) . '</a></p>';
		}
		$body .= '<p>' . esc_html__( 'If this was not you, you can ignore this email.', 'bookalia' ) . '</p>';
		Mailer::send(
			$email,
			array(
				'subject' => sprintf(
					/* translators: %s: business name. */
					__( 'You already have an account with %s', 'bookalia' ),
					$values['business_name']
				),
				'body'    => $body,
				'cc'      => '',
				'ics'     => false,
			),
			array(
				'login_link' => $login,
				'reset_page' => $reset,
			)
		);
	}

	/**
	 * Whether a password is strong enough: 8 or more characters with letters and numbers.
	 *
	 * @param string $password Password.
	 * @return bool
	 */
	public static function strong( string $password ): bool {
		return strlen( $password ) >= 8 && preg_match( '/[A-Za-z]/', $password ) && preg_match( '/\d/', $password );
	}

	/**
	 * The error when a sign in way is switched off in Settings.
	 *
	 * @return WP_Error
	 */
	private static function way_off(): WP_Error {
		return new WP_Error( 'bookalia_login_off', __( 'This way of signing in is switched off.', 'bookalia' ), array( 'status' => 403 ) );
	}

	/**
	 * Whether this signed in account must prove its email before its customer record opens:
	 * it has no customer record yet and never proved its email. That covers a customer with
	 * the account's email who is not linked yet, and an account with no customer at all (made
	 * by another plugin's sign up page, which may never check the email). One emailed code
	 * (portal/code) proves it.
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	public function needs_proof( WP_User $user ): bool {
		$email = strtolower( (string) $user->user_email );
		if ( '' === $email || ! self::may_sign_in( $user ) || $this->repo->id_for_user( (int) $user->ID ) || self::proved( $user ) ) {
			return false;
		}
		$match = $this->repo->match( $email, '' );
		$found = $match ? $this->repo->find( (int) $match['id'] ) : null;
		return ! ( $found && (int) $found['wp_user_id'] === (int) $user->ID );
	}

	/**
	 * The real owner of the inbox proved the email of an account that never proved it before.
	 * Another plugin's sign up form may have let somebody else make that account, with a
	 * password only they know. So that password, its open sessions and its application
	 * passwords end now, and the owner of the inbox hears how to choose a new password.
	 *
	 * Someone who is signed in to this account already showed they know the password too, so
	 * they keep it. An account that proved this email before is not changed.
	 *
	 * Call this before the person is signed in and before customer_for() with proof.
	 *
	 * @param WP_User $user Account whose own email was proven a moment ago.
	 * @return WP_User The account as it is now.
	 */
	public static function end_unproven( WP_User $user ): WP_User {
		if ( self::proved( $user ) || ! self::may_sign_in( $user ) || get_current_user_id() === (int) $user->ID ) {
			return $user;
		}
		wp_set_password( wp_generate_password( 40, true, true ), (int) $user->ID );
		self::end_access( (int) $user->ID );
		// Once is enough, also when another plugin stops this sign in.
		update_user_meta( (int) $user->ID, self::PROVED_META, strtolower( (string) $user->user_email ) );
		self::tell_password_ended( $user );
		$fresh = get_userdata( (int) $user->ID );
		return $fresh ? $fresh : $user;
	}

	/**
	 * Sign an account out everywhere and end its application passwords.
	 *
	 * @param int $user_id User id.
	 * @return void
	 */
	private static function end_access( int $user_id ): void {
		\WP_Session_Tokens::get_instance( $user_id )->destroy_all();
		\WP_Application_Passwords::delete_all_application_passwords( $user_id );
	}

	/**
	 * Whether this account proved its own email address (a code or a link in that inbox).
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	private static function proved( WP_User $user ): bool {
		$email = strtolower( (string) $user->user_email );
		return '' !== $email && (string) get_user_meta( (int) $user->ID, self::PROVED_META, true ) === $email;
	}

	/**
	 * The customer for a signed in WordPress user: linked, matched by email, or new.
	 *
	 * A customer that is here already (from a booking, an import or the team) is only linked
	 * to an account that proved its email address: with an emailed code, a reset link, or the
	 * code when the account was made. The proof is remembered on the account. A new customer
	 * record is only made for a proven email too: a record made for an email that was only
	 * claimed would later match that person's guest bookings. Without proof the answer is 0
	 * and nothing is linked or made, so an account that only claims an email never opens
	 * anyone's bookings.
	 *
	 * @param WP_User $user   User.
	 * @param bool    $proved The email address was proven a moment ago.
	 * @return int Customer id, or 0.
	 */
	public function customer_for( WP_User $user, bool $proved = false ): int {
		$email = strtolower( (string) $user->user_email );
		if ( $proved && '' !== $email ) {
			update_user_meta( (int) $user->ID, self::PROVED_META, $email );
		}
		$id = $this->repo->id_for_user( (int) $user->ID );
		if ( $id ) {
			return $id;
		}
		$match = $this->repo->match( $email, '' );
		$found = $match ? $this->repo->find( (int) $match['id'] ) : null;
		if ( $found && empty( $found['wp_user_id'] ) ) {
			if ( ! self::proved( $user ) ) {
				return 0;
			}
			$this->repo->save( array( 'wp_user_id' => (int) $user->ID ), (int) $match['id'] );
			return (int) $match['id'];
		}
		// Already linked to this same person: the portal sends a few requests at once, and another
		// one may have linked it a moment ago. Making a second customer here would split their data.
		if ( $found && (int) $found['wp_user_id'] === (int) $user->ID ) {
			return (int) $match['id'];
		}
		// No customer yet: one is only made for an email this account proved.
		if ( ! self::proved( $user ) ) {
			return 0;
		}
		return $this->repo->save(
			array(
				'wp_user_id' => (int) $user->ID,
				'first_name' => '' !== (string) $user->first_name ? (string) $user->first_name : (string) $user->display_name,
				'last_name'  => (string) $user->last_name,
				'email'      => strtolower( (string) $user->user_email ),
				'source'     => 'portal',
			)
		);
	}

	/**
	 * Who an email address can sign in as. The WordPress account's own email decides, never
	 * the email on a customer record: the team can edit a customer record, and that must not
	 * let anyone into somebody else's account.
	 *
	 * @param string $email Email, lower case.
	 * @return array{0: string, 1: mixed} user + the WP_User (a customer account with this email),
	 *                                    customer + the customer id (a customer with this email and
	 *                                    no account yet), team (a team account), or none.
	 */
	private function who( string $email ): array {
		if ( '' === $email ) {
			return array( 'none', null );
		}
		$user = get_user_by( 'email', $email );
		if ( $user instanceof WP_User ) {
			return self::may_sign_in( $user ) ? array( 'user', $user ) : array( 'team', null );
		}
		$match    = $this->repo->match( $email, '' );
		$customer = $match ? $this->repo->find( (int) $match['id'] ) : null;
		if ( ! $customer || strtolower( (string) $customer['email'] ) !== $email ) {
			return array( 'none', null );
		}
		// Linked to an account that uses another email: that account signs in with its own email.
		if ( ! empty( $customer['wp_user_id'] ) && get_userdata( (int) $customer['wp_user_id'] ) ) {
			return array( 'none', null );
		}
		return array( 'customer', (int) $customer['id'] );
	}

	/**
	 * The WordPress account of a customer, made when there is none.
	 *
	 * Only ever the account whose own email is the customer's email. A customer record that
	 * is linked to an account with another email gets an error here, so changing the email on
	 * a customer record can never hand over that account. Team accounts get an error too.
	 *
	 * A new account gets the customer role (it can only "read") and a long random password.
	 * Callers only sign it in after the email was proven; otherwise the person gets a
	 * set-password link in their own inbox.
	 *
	 * @param int $customer_id Customer id.
	 * @return WP_User|WP_Error
	 */
	public function user_for( int $customer_id ) {
		$customer = $this->repo->find( $customer_id );
		if ( ! $customer ) {
			return new WP_Error( 'bookalia_not_found', __( 'We could not find your account.', 'bookalia' ), array( 'status' => 404 ) );
		}
		$email = strtolower( trim( (string) $customer['email'] ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return new WP_Error( 'bookalia_not_found', __( 'We could not find your account.', 'bookalia' ), array( 'status' => 404 ) );
		}
		$user = $customer['wp_user_id'] ? get_userdata( (int) $customer['wp_user_id'] ) : false;
		if ( ! $user ) {
			$found = get_user_by( 'email', $email );
			$user  = $found ? $found : false;
		}
		if ( $user && ! self::may_sign_in( $user ) ) {
			return self::team_login();
		}
		if ( $user && strtolower( (string) $user->user_email ) !== $email ) {
			return new WP_Error( 'bookalia_account_email', __( 'This account uses another email address. Sign in with the email of your account.', 'bookalia' ), array( 'status' => 403 ) );
		}
		if ( $user && is_multisite() && ! is_user_member_of_blog( (int) $user->ID ) ) {
			// A network user who never used this site: add them here as a customer only.
			add_user_to_blog( get_current_blog_id(), (int) $user->ID, Role::NAME );
		}
		if ( ! $user ) {
			Role::ensure();
			$user_id = wp_insert_user(
				array(
					'user_login'   => self::username( $email ),
					'user_email'   => $email,
					'user_pass'    => wp_generate_password( 24 ),
					'first_name'   => (string) $customer['first_name'],
					'last_name'    => (string) $customer['last_name'],
					'display_name' => trim( (string) $customer['first_name'] . ' ' . (string) $customer['last_name'] ),
					'role'         => Role::NAME,
				)
			);
			if ( is_wp_error( $user_id ) ) {
				return new WP_Error( 'bookalia_save_failed', __( 'We could not open your account. Try again.', 'bookalia' ), array( 'status' => 500 ) );
			}
			$user = get_userdata( (int) $user_id );
		}
		if ( ! $user ) {
			return new WP_Error( 'bookalia_save_failed', __( 'We could not open your account. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		if ( (int) $customer['wp_user_id'] !== (int) $user->ID ) {
			$this->repo->save( array( 'wp_user_id' => (int) $user->ID ), $customer_id );
		}
		return $user;
	}

	/**
	 * The error for a team account on a customer sign in.
	 *
	 * @return WP_Error
	 */
	private static function team_login(): WP_Error {
		return new WP_Error( 'bookalia_team_login', __( 'This email belongs to a team account. Please use the normal WordPress login.', 'bookalia' ), array( 'status' => 403 ) );
	}

	/**
	 * Whether a user can change the site (so never signs in with a code).
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	public static function is_team( WP_User $user ): bool {
		return user_can( $user, 'edit_posts' ) || user_can( $user, 'manage_options' ) || user_can( $user, \Bookalia\Core\Capabilities::cap( 'dashboard', 'view' ) );
	}

	/**
	 * The roles a customer account may have. Anything else is a team account.
	 *
	 * @return string[]
	 */
	public static function customer_roles(): array {
		/**
		 * Filter the roles that count as a customer account for the website sign in: Bookalia's
		 * customer role, WordPress' subscriber and the "customer" role of shop plugins. Only add
		 * roles that can do nothing but read.
		 *
		 * @param string[] $roles Role names.
		 */
		$roles = apply_filters( 'bookalia_customer_login_roles', array( Role::NAME, 'subscriber', 'customer' ) );
		return array_values( array_filter( array_map( 'strval', (array) $roles ) ) );
	}

	/**
	 * Whether this is a customer account: the only kind Bookalia signs in with an emailed
	 * code, sends a reset link to, or signs in after a booking.
	 *
	 * It is not when the account can change anything on the site (see is_team()), has a role
	 * that is not a customer role, is a network administrator, or has such a role on another
	 * site of the network (the login cookie works on every site of a network).
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	public static function may_sign_in( WP_User $user ): bool {
		if ( ! $user->exists() || self::is_team( $user ) ) {
			return false;
		}
		$allowed = self::customer_roles();
		if ( array_diff( array_values( (array) $user->roles ), $allowed ) ) {
			return false;
		}
		// Nothing but reading: a customer role or a single account that was given more
		// (uploads, a shop's back office, listing users) is not a customer account.
		if ( array_diff( array_keys( array_filter( (array) $user->allcaps ) ), $allowed, array( 'read', 'level_0' ) ) ) {
			return false;
		}
		if ( is_multisite() ) {
			if ( is_super_admin( (int) $user->ID ) ) {
				return false;
			}
			global $wpdb;
			foreach ( get_blogs_of_user( (int) $user->ID ) as $site ) {
				$caps = get_user_meta( (int) $user->ID, $wpdb->get_blog_prefix( (int) $site->userblog_id ) . 'capabilities', true );
				if ( is_array( $caps ) && array_diff( array_keys( array_filter( $caps ) ), $allowed ) ) {
					return false;
				}
			}
		}
		return true;
	}

	/**
	 * Sign a customer account in, after their email address was proven (a code, or a reset
	 * link in their own inbox). Any other account is refused.
	 *
	 * @param WP_User $user     User.
	 * @param bool    $remember Keep the cookie after the browser closes (14 days), or only
	 *                          for this browser session.
	 * @return bool False when the account is not a customer account. Nobody is signed in then.
	 */
	public static function sign_in_customer( WP_User $user, bool $remember ): bool {
		return true === self::sign_in( $user, $remember );
	}

	/**
	 * Like sign_in_customer(), with the reason when nobody was signed in.
	 *
	 * @param WP_User $user     User.
	 * @param bool    $remember Keep the cookie after the browser closes.
	 * @return true|WP_Error
	 */
	public static function sign_in( WP_User $user, bool $remember ) {
		if ( ! self::may_sign_in( $user ) ) {
			return self::team_login();
		}
		if ( is_multisite() && ! is_user_member_of_blog( (int) $user->ID ) ) {
			// A network user who never used this site: add them here as a customer only.
			add_user_to_blog( get_current_blog_id(), (int) $user->ID, Role::NAME );
		}
		return self::start_session( $user, $remember );
	}

	/**
	 * Set the normal WordPress login cookie, the same way wp_signon() does after its checks.
	 *
	 * A sign in with a code or a link has no password, so first it runs WordPress' authenticate
	 * filter with the account, like wp_authenticate() does: login limit and two-step plugins see
	 * it and can stop it (WordPress' own handlers pass an account straight through).
	 *
	 * @param WP_User $user     User.
	 * @param bool    $remember Keep the cookie after the browser closes.
	 * @param bool    $check    Run the authenticate filter. False only right after wp_authenticate().
	 * @return true|WP_Error
	 */
	private static function start_session( WP_User $user, bool $remember, bool $check = true ) {
		if ( $check ) {
			/** This filter is documented in wp-includes/pluggable.php */
			$checked = apply_filters( 'authenticate', $user, $user->user_login, '' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook, so security plugins see this sign in.
			if ( is_wp_error( $checked ) ) {
				$data = $checked->get_error_data();
				if ( ! is_array( $data ) || empty( $data['status'] ) ) {
					$checked->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => 403 ) ) );
				}
				return $checked;
			}
			if ( ! $checked instanceof WP_User || (int) $checked->ID !== (int) $user->ID ) {
				return new WP_Error( 'bookalia_login_stopped', __( 'We could not sign you in. Try again, or use the WordPress login page.', 'bookalia' ), array( 'status' => 403 ) );
			}
		}
		wp_set_current_user( (int) $user->ID );
		wp_set_auth_cookie( (int) $user->ID, $remember );
		/** This action is documented in wp-includes/user.php */
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core hook.
		return true;
	}

	/**
	 * A free username from an email.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private static function username( string $email ): string {
		$base = sanitize_user( (string) strstr( $email, '@', true ), true );
		$base = '' !== $base ? $base : 'customer';
		$name = $base;
		$n    = 2;
		while ( username_exists( $name ) ) {
			$name = $base . $n;
			++$n;
		}
		return $name;
	}

	/**
	 * Storage key for a code.
	 *
	 * @param string $email Email.
	 * @return string
	 */
	private static function key( string $email ): string {
		return 'bookalia_code_' . SiteKey::name( 'login-code-key', $email );
	}

	/**
	 * The stored form of a code.
	 *
	 * @param string $email Email.
	 * @param string $code  Code.
	 * @return string
	 */
	private static function hash( string $email, string $code ): string {
		return SiteKey::sign( 'login-code', $email . '|' . $code );
	}

	/**
	 * Email the customer that their password was changed, so a change they did not make is
	 * noticed straight away.
	 *
	 * @param WP_User $user User.
	 * @return void
	 */
	private static function tell_password_changed( WP_User $user ): void {
		$email = (string) $user->user_email;
		if ( '' === $email ) {
			return;
		}
		$values  = Mailer::sample();
		$subject = sprintf(
			/* translators: %s: business name. */
			__( 'Your password for %s was changed', 'bookalia' ),
			$values['business_name']
		);
		$body = '<p>' . esc_html__( 'Hi,', 'bookalia' ) . '</p><p>' . esc_html__( 'The password of your account was just changed. If you did this, you do not need to do anything.', 'bookalia' ) . '</p><p>' . esc_html__( 'If you did not change it, ask for a new password link straight away and contact us.', 'bookalia' ) . '</p>';
		Mailer::send(
			$email,
			array(
				'subject' => $subject,
				'body'    => $body,
				'cc'      => '',
				'ics'     => false,
			),
			array()
		);
	}

	/**
	 * Email the owner of the inbox that the old password of the account does not work any more.
	 *
	 * @param WP_User $user User.
	 * @return void
	 */
	private static function tell_password_ended( WP_User $user ): void {
		$values = Mailer::sample();
		$body   = '<p>' . esc_html__( 'Hi,', 'bookalia' ) . '</p><p>' . esc_html__( 'You confirmed your email for the first time. An account with your email was already here, so to keep it safe we ended its old password and signed it out on every device.', 'bookalia' ) . '</p><p>' . esc_html__( 'You can keep signing in with a code. If you want a password, choose a new one with "Forgot password".', 'bookalia' ) . '</p>';
		Mailer::send(
			(string) $user->user_email,
			array(
				/* translators: %s: business name. */
				'subject' => sprintf( __( 'Your account for %s is confirmed', 'bookalia' ), $values['business_name'] ),
				'body'    => $body,
				'cc'      => '',
				'ics'     => false,
			),
			array()
		);
	}

	/**
	 * How many times an action was counted in its window.
	 *
	 * @param string $what Action and who.
	 * @return int
	 */
	private static function count( string $what ): int {
		return (int) get_transient( self::limit_key( $what ) );
	}

	/**
	 * Storage key of a counter.
	 *
	 * @param string $what Action and who.
	 * @return string
	 */
	private static function limit_key( string $what ): string {
		$ip = \Bookalia\Support\ClientIp::get();
		return 'bookalia_rl_' . SiteKey::name( 'rate-limit', $what . '|' . ( str_ends_with( $what, '_ip' ) ? $ip : '' ) );
	}

	/**
	 * Count an action and say whether it is still allowed.
	 *
	 * @param string $what   Action and who.
	 * @param int    $max    Most in the window.
	 * @param int    $window Seconds.
	 * @return bool
	 */
	private static function allowed( string $what, int $max, int $window = HOUR_IN_SECONDS ): bool {
		$key = self::limit_key( $what );
		$n   = (int) get_transient( $key );
		/** This filter is documented in src/Rest/PublicBookingController.php */
		$max = (int) apply_filters( 'bookalia_rate_limit', $max, $what );
		if ( $max > 0 && $n >= $max ) {
			return false;
		}
		set_transient( $key, $n + 1, $window );
		return true;
	}
}
