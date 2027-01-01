<?php
/**
 * A website account made for every new customer who books as a guest.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Front\Pages\Pages;
use Bookalia\Notifications\Mailer;
use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * When someone books with their email (website form, popup, chat, call or the admin New
 * booking), the customer gets one "Your account is ready" email with a link to set a password.
 * No WordPress user is made yet: the link is our own, signed for that customer and email, works
 * for 7 days and only once. When it is opened and a password is chosen, the email is proven
 * and the user is made then, with the customer role only (CustomerAuth::reset_password()).
 * An email that already has a proven account is linked to it: nothing is made and its role and
 * password stay. A booking paid online waits for the payment. In "only when they ask" mode only
 * a ticked "Make an account" box sends it. Nothing leaves the site.
 */
final class AutoAccount {

	public const EVENT = 'account_ready';

	/**
	 * User meta: when the set-password email went out (only once per user).
	 */
	public const SENT_META = 'bookalia_account_mail_sent';

	/**
	 * User meta: until when a set-password link from that email works.
	 */
	public const UNTIL_META = 'bookalia_setpw_until';

	/**
	 * How long the set-password link works.
	 */
	public const LINK_LIFE = 7 * DAY_IN_SECONDS;

	/**
	 * Action Scheduler hook for accounts made after a payment.
	 */
	public const HOOK = 'bookalia_auto_account';

	/**
	 * User meta: the account was made automatically (so it starts without a known password).
	 */
	public const MADE_META = 'bookalia_auto_made';

	/**
	 * User meta: when the customer chose their own password.
	 */
	public const PASSWORD_META = 'bookalia_password_set';

	/**
	 * Option prefix: the open account link of a customer with no user yet (hash, email, until, sent).
	 */
	public const INVITE_PREFIX = 'bookalia_invite_';

	/**
	 * Option prefix: a booking paid online whose customer ticked "Make an account".
	 */
	public const ASKED_PREFIX = 'bookalia_account_asked_';

	/**
	 * Customers whose set-password email waits until after the confirmation.
	 *
	 * @var array<int, bool>
	 */
	private static array $pending = array();

	/**
	 * Customers whose account was made in this request.
	 *
	 * @var array<int, bool>
	 */
	private static array $made = array();

	/**
	 * True while a website booking whose guest chose a password is saved: no set-password email.
	 *
	 * @var bool
	 */
	public static bool $quiet = false;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		// The account is made after add-ons that pay part of the booking (gift cards run at
		// priority 1) and before the confirmation (priority 10), which then says an account was
		// made. The set-password email goes out after the confirmation.
		add_action( 'bookalia_booking_created', array( self::class, 'created' ), 5, 2 );
		add_action( 'bookalia_booking_created', array( self::class, 'send_pending' ), 20, 1 );
		add_action( 'bookalia_booking_paid', array( self::class, 'paid' ), 20, 1 );
		add_action( self::HOOK, array( self::class, 'later' ) );
	}

	/**
	 * Whether accounts are made for new customers.
	 *
	 * @return bool
	 */
	public static function enabled(): bool {
		$all = LoginSettings::all();
		return ! empty( $all['auto_account'] );
	}

	/**
	 * Whether the set-password email goes out.
	 *
	 * @return bool
	 */
	public static function emails(): bool {
		$all = LoginSettings::all();
		return ! empty( $all['auto_account'] ) && ! empty( $all['auto_email'] );
	}

	/**
	 * Whether the booking done screen says "Your account is on its way" instead of offering
	 * to make one: the account email went out in the last day, or goes out after the payment.
	 *
	 * @param array $booking Booking.
	 * @return bool
	 */
	public static function notice( array $booking ): bool {
		if ( 'website' !== (string) ( $booking['source'] ?? '' ) || ! self::emails() ) {
			return false;
		}
		$customer = ( new CustomerRepository() )->find( (int) ( $booking['customer_id'] ?? 0 ) );
		if ( ! $customer ) {
			return false;
		}
		if ( empty( $customer['wp_user_id'] ) ) {
			// Only when the email with the set-password link really went out.
			$open = self::invited( (int) $customer['id'] );
			return ! empty( $open['sent'] ) && (int) $open['sent'] > time() - DAY_IN_SECONDS && ! get_user_by( 'email', (string) $customer['email'] );
		}
		$sent = (int) get_user_meta( (int) $customer['wp_user_id'], self::SENT_META, true );
		return $sent > time() - DAY_IN_SECONDS;
	}

	/**
	 * A new website booking: make the account now, or after the payment.
	 *
	 * @param array $booking Booking.
	 * @param array $in      Input.
	 * @return void
	 */
	public static function created( $booking, $in ): void {
		if ( ! is_array( $booking ) || ! is_array( $in ) || ! self::wanted( $in ) ) {
			return;
		}
		$fresh = ( new BookingRepository() )->find( (int) $booking['id'] );
		if ( ! $fresh ) {
			return;
		}
		$source = (string) ( $in['source'] ?? '' );
		// Waiting for the guest to confirm their email: the account comes after (confirmed()).
		if ( \Bookalia\Bookings\EmailCheck::STATUS === (string) $fresh['status'] ) {
			if ( ! empty( $in['make_account'] ) ) {
				update_option( self::ASKED_PREFIX . (int) $fresh['id'], 1, false );
			}
			return;
		}
		// A website or chat booking paid online waits for the payment (bookalia_booking_paid).
		$online = 'unpaid' === ( $in['pay'] ?? '' ) && ! in_array( $source, array( 'admin', 'desk' ), true );
		if ( $online && (int) $fresh['paid_cents'] < (int) $fresh['total_cents'] ) {
			if ( ! empty( $in['make_account'] ) ) {
				update_option( self::ASKED_PREFIX . (int) $fresh['id'], 1, false );
			}
			return;
		}
		$was_quiet   = self::$quiet;
		self::$quiet = true;
		$result      = self::for_customer( (int) $fresh['customer_id'] );
		self::$quiet = $was_quiet;
		// The email follows the confirmation, unless the booking was saved without messages.
		if ( 'made' === $result && empty( $in['no_notify'] ) && ! $was_quiet ) {
			self::$pending[ (int) $fresh['customer_id'] ] = true;
		}
	}

	/**
	 * Whether this new booking should get an account: switched on, a channel that books for a
	 * real person (not demo data or an import), and in "only when they ask" mode the tick box.
	 *
	 * @param array $in Booking input.
	 * @return bool
	 */
	public static function wanted( array $in ): bool {
		if ( ! self::enabled() || in_array( (string) ( $in['source'] ?? '' ), array( 'demo', 'import' ), true ) ) {
			return false;
		}
		return ! self::ask_only() || ! empty( $in['make_account'] );
	}

	/**
	 * Whether accounts are only made when the customer ticks the box.
	 *
	 * @return bool
	 */
	public static function ask_only(): bool {
		$all = LoginSettings::all();
		return ! empty( $all['account_ask'] );
	}

	/**
	 * Send the set-password emails for accounts this request made.
	 *
	 * @param array $booking Booking.
	 * @return void
	 */
	public static function send_pending( $booking ): void {
		$id = is_array( $booking ) ? (int) ( $booking['customer_id'] ?? 0 ) : 0;
		if ( ! $id || empty( self::$pending[ $id ] ) ) {
			return;
		}
		unset( self::$pending[ $id ] );
		$repo     = new CustomerRepository();
		$customer = $repo->find( $id );
		$user     = $customer && ! empty( $customer['wp_user_id'] ) ? get_userdata( (int) $customer['wp_user_id'] ) : false;
		if ( ! self::emails() || ! $customer ) {
			return;
		}
		if ( $user ) {
			self::send( $user, (array) $customer );
		} elseif ( ! get_user_by( 'email', (string) $customer['email'] ) ) {
			self::send_invite( (array) $customer );
		}
	}

	/**
	 * When "Your account is ready" went out for a customer (0 when never).
	 *
	 * @param int $customer_id Customer id.
	 * @return int Unix time.
	 */
	public static function sent_at( int $customer_id ): int {
		$customer = ( new CustomerRepository() )->find( $customer_id );
		if ( ! $customer ) {
			return 0;
		}
		if ( ! empty( $customer['wp_user_id'] ) ) {
			return (int) get_user_meta( (int) $customer['wp_user_id'], self::SENT_META, true );
		}
		$saved = get_option( self::INVITE_PREFIX . $customer_id );
		return is_array( $saved ) ? (int) ( $saved['sent'] ?? 0 ) : 0;
	}

	/**
	 * Mark a user as having chosen their own password.
	 *
	 * @param int $user_id User id.
	 * @return void
	 */
	public static function password_set( int $user_id ): void {
		if ( $user_id > 0 ) {
			update_user_meta( $user_id, self::PASSWORD_META, time() );
		}
	}

	/**
	 * The website account of a customer, for the admin drawer and exports.
	 *
	 * @param array $customer Customer.
	 * @return array{has: bool, password_set: bool, auto: bool, sent_at: string, login: string}
	 */
	public static function status( array $customer ): array {
		$user = ! empty( $customer['wp_user_id'] ) ? get_userdata( (int) $customer['wp_user_id'] ) : false;
		$open = ! $user && ! empty( $customer['id'] ) ? self::invited( (int) $customer['id'] ) : array();
		if ( ! $user && $open ) {
			// The account email went out and its link was not used yet: the account is made
			// when it is. The team can send the email again.
			return array(
				'has'          => true,
				'password_set' => false,
				'auto'         => true,
				'sent_at'      => ! empty( $open['sent'] ) ? gmdate( 'Y-m-d H:i:s', (int) $open['sent'] ) : '',
				'login'        => '',
			);
		}
		if ( ! $user ) {
			return array(
				'has'          => false,
				'password_set' => false,
				'auto'         => false,
				'sent_at'      => '',
				'login'        => '',
			);
		}
		$auto = (bool) get_user_meta( (int) $user->ID, self::MADE_META, true );
		$sent = (int) get_user_meta( (int) $user->ID, self::SENT_META, true );
		return array(
			'has'          => true,
			// Accounts made some other way had a password from the start.
			'password_set' => ! $auto || (bool) get_user_meta( (int) $user->ID, self::PASSWORD_META, true ),
			'auto'         => $auto,
			'sent_at'      => $sent ? gmdate( 'Y-m-d H:i:s', $sent ) : '',
			'login'        => (string) $user->user_login,
		);
	}

	/**
	 * Send the set-password email again (admin). It makes a fresh link.
	 *
	 * @param int $customer_id Customer id.
	 * @return bool Sent.
	 */
	public static function resend( int $customer_id ): bool {
		$customer = ( new CustomerRepository() )->find( $customer_id );
		$user     = $customer && ! empty( $customer['wp_user_id'] ) ? get_userdata( (int) $customer['wp_user_id'] ) : false;
		if ( $customer && ! $user && self::invited( $customer_id ) ) {
			return self::send_invite( (array) $customer, true );
		}
		if ( ! $user || ! CustomerAuth::may_sign_in( $user ) ) {
			return false;
		}
		delete_user_meta( (int) $user->ID, self::SENT_META );
		return self::send( $user, (array) $customer );
	}

	/**
	 * The sentence for the booking confirmation while the account still has no password.
	 *
	 * @param int $customer_id Customer id.
	 * @return string
	 */
	public static function note( int $customer_id ): string {
		$customer = $customer_id ? ( new CustomerRepository() )->find( $customer_id ) : null;
		if ( ! $customer ) {
			return '';
		}
		$status = self::status( $customer );
		if ( ! $status['has'] || ! $status['auto'] || $status['password_set'] ) {
			return '';
		}
		/* translators: %s: bookings word, like "bookings". */
		return sprintf( __( 'We made an account for you so you can see and manage your %s. We email you a link to set your password.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) );
	}

	/**
	 * A booking was paid online.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function paid( $id ): void {
		if ( ! self::enabled() ) {
			return;
		}
		$booking = ( new BookingRepository() )->find( (int) $id );
		if ( ! $booking || in_array( (string) ( $booking['source'] ?? '' ), array( 'admin', 'desk', 'demo', 'import' ), true ) ) {
			return;
		}
		$asked = (bool) get_option( self::ASKED_PREFIX . (int) $id );
		delete_option( self::ASKED_PREFIX . (int) $id );
		if ( self::ask_only() && ! $asked ) {
			return;
		}
		// In the background, so the booking confirmation goes out first.
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array( (int) $booking['customer_id'] ), 'bookalia' );
			return;
		}
		self::for_customer( (int) $booking['customer_id'] );
	}

	/**
	 * A guest confirmed their email for a booking paid at the shop: make the account now,
	 * like a new booking would have. One paid online waits for the payment instead.
	 *
	 * @param int $id Booking id.
	 * @return void
	 */
	public static function confirmed( int $id ): void {
		$booking = ( new BookingRepository() )->find( $id );
		if ( ! $booking || ! self::enabled() ) {
			return;
		}
		$asked = (bool) get_option( self::ASKED_PREFIX . $id );
		delete_option( self::ASKED_PREFIX . $id );
		if ( self::ask_only() && ! $asked ) {
			return;
		}
		self::for_customer( (int) $booking['customer_id'] );
	}

	/**
	 * The background job after a payment.
	 *
	 * @param int|string $customer_id Customer id.
	 * @return void
	 */
	public static function later( $customer_id ): void {
		self::for_customer( (int) $customer_id );
	}

	/**
	 * Make or link the account for a customer, and send the email once.
	 *
	 * @param int  $customer_id Customer id.
	 * @param bool $force       Skip the "make accounts" setting (for callers that checked it).
	 * @return string made (the account email is on its way), linked, has (already linked, or its
	 *                account email is out and not used yet), skipped.
	 */
	public static function for_customer( int $customer_id, bool $force = false ): string {
		if ( ! $force && ! self::enabled() ) {
			return 'skipped';
		}
		$repo     = new CustomerRepository();
		$customer = $customer_id ? $repo->find( $customer_id ) : null;
		if ( ! $customer || ! is_email( (string) $customer['email'] ) ) {
			return 'skipped';
		}
		if ( ! empty( $customer['wp_user_id'] ) && get_userdata( (int) $customer['wp_user_id'] ) ) {
			return 'has';
		}
		$existing = get_user_by( 'email', (string) $customer['email'] );
		if ( $existing ) {
			if ( ! CustomerAuth::may_sign_in( $existing ) ) {
				return 'skipped';
			}
			// Someone with this email already has an account. It is linked only when that account
			// proved the email (a code or a link in that inbox); otherwise its owner proves it once
			// with a sign in code, and then this customer opens (CustomerAuth::customer_for()).
			$email = strtolower( (string) $existing->user_email );
			if ( (string) get_user_meta( (int) $existing->ID, CustomerAuth::PROVED_META, true ) !== $email ) {
				return 'skipped';
			}
			$repo->save( array( 'wp_user_id' => (int) $existing->ID ), $customer_id );
			return 'linked';
		}
		// No WordPress user yet: the email is not proven. The account email carries our own signed
		// link, and the user is made only when that link is opened (CustomerAuth::reset_password()).
		if ( self::invited( $customer_id ) ) {
			// The account is on its way already: its email went out (only once) or waits to be sent.
			return 'has';
		}
		self::$made[ $customer_id ] = true;
		// Remember the account is on its way (the booking confirmation says so).
		self::invite_link( (array) $customer );
		if ( self::emails() && ! self::$quiet ) {
			self::send_invite( (array) $customer );
		}
		return 'made';
	}

	/**
	 * Whether this request made the customer's account (for the sign in after booking).
	 *
	 * @param int $customer_id Customer id.
	 * @return bool
	 */
	public static function made_now( int $customer_id ): bool {
		return ! empty( self::$made[ $customer_id ] );
	}

	/**
	 * Send "Your account is ready" with a set-password link. Only once per user.
	 *
	 * @param WP_User $user     User.
	 * @param array   $customer Customer.
	 * @return bool Sent.
	 */
	public static function send( WP_User $user, array $customer ): bool {
		// Only customer accounts get a set-password link, and it only ever goes to the account's
		// own email address, whatever email the customer record has now.
		if ( ! CustomerAuth::may_sign_in( $user ) || ! is_email( (string) $user->user_email ) ) {
			return false;
		}
		$customer['email'] = (string) $user->user_email;
		if ( get_user_meta( (int) $user->ID, self::SENT_META, true ) ) {
			return false;
		}
		// Mark first, so two requests at the same moment can not send it twice.
		if ( ! add_user_meta( (int) $user->ID, self::SENT_META, time(), true ) ) {
			return false;
		}
		$link = self::link( $user );
		$sent = Mailer::send_customer( self::EVENT, $customer, array( 'set_password_link' => $link ) );
		// Shown in Settings, Logs with the other messages. Not tried again from the log: a new
		// link is made on the next booking or with Forgot password.
		\Bookalia\Notifications\MessageLog::record( self::EVENT, 0, 'customer', (string) $customer['email'], $sent, false );
		if ( ! $sent ) {
			delete_user_meta( (int) $user->ID, self::SENT_META );
		}
		return $sent;
	}

	/**
	 * The set-password link: WordPress' own reset key on Bookalia's Reset password page.
	 * With passwords switched off it opens the account page (sign in with an email code).
	 *
	 * @param WP_User $user User.
	 * @return string
	 */
	public static function link( WP_User $user ): string {
		$pages   = new Pages();
		$account = (string) $pages->url( 'my-account' );
		if ( ! LoginSettings::allows( 'password' ) ) {
			return '' !== $account ? $account : home_url( '/' );
		}
		$key = get_password_reset_key( $user );
		if ( is_wp_error( $key ) ) {
			return '' !== $account ? $account : home_url( '/' );
		}
		update_user_meta( (int) $user->ID, self::UNTIL_META, time() + self::LINK_LIFE );
		$page = (string) $pages->url( 'reset-password' );
		$args = array(
			'key'   => $key,
			'login' => rawurlencode( $user->user_login ),
			// The page says "Set your password" and opens the dashboard after.
			'first' => 1,
		);
		return '' !== $page
			? add_query_arg( $args, $page )
			: add_query_arg(
				array(
					'action' => 'rp',
					'key'    => $key,
					'login'  => rawurlencode( $user->user_login ),
				),
				wp_login_url()
			);
	}

	/**
	 * The open account link of a customer with no user yet, or an empty array.
	 *
	 * @param int $customer_id Customer id.
	 * @return array{hash?: string, email?: string, until?: int, sent?: int}
	 */
	public static function invited( int $customer_id ): array {
		$saved = get_option( self::INVITE_PREFIX . $customer_id );
		return is_array( $saved ) && (int) ( $saved['until'] ?? 0 ) > time() ? $saved : array();
	}

	/**
	 * Send "Your account is ready" to a customer with no user yet, with our own signed link.
	 * Only once, unless $again.
	 *
	 * @param array $customer Customer.
	 * @param bool  $again    Send even when it went out before.
	 * @return bool Sent.
	 */
	public static function send_invite( array $customer, bool $again = false ): bool {
		$id    = (int) ( $customer['id'] ?? 0 );
		$email = strtolower( trim( (string) ( $customer['email'] ?? '' ) ) );
		if ( ! $id || ! is_email( $email ) || ! empty( $customer['wp_user_id'] ) ) {
			return false;
		}
		$open = self::invited( $id );
		if ( ! $again && ! empty( $open['sent'] ) && (string) ( $open['email'] ?? '' ) === $email ) {
			return false;
		}
		$link  = self::invite_link( $customer );
		$saved = get_option( self::INVITE_PREFIX . $id );
		if ( '' === $link || ! is_array( $saved ) ) {
			return false;
		}
		// Marked first, so two requests at the same moment do not both send it.
		$saved['sent'] = time();
		update_option( self::INVITE_PREFIX . $id, $saved, false );
		$sent = Mailer::send_customer( self::EVENT, $customer, array( 'set_password_link' => $link ) );
		\Bookalia\Notifications\MessageLog::record( self::EVENT, 0, 'customer', $email, $sent, false );
		if ( ! $sent ) {
			$saved['sent'] = 0;
			update_option( self::INVITE_PREFIX . $id, $saved, false );
		}
		return $sent;
	}

	/**
	 * A signed, single use link to set the first password for a customer with no user yet. It
	 * opens Bookalia's Reset password page. Making a new link stops the older one.
	 *
	 * The key is "customer id.until.random.signature", signed with the site key over the customer
	 * id, the customer's email, the end time and the random part. Only a hash of the random part
	 * is saved, with the email, so a changed email or a used link no longer works.
	 *
	 * @param array  $customer Customer.
	 * @param string $page     Reset password page address. Empty finds it.
	 * @param bool   $first    The page says "Set your password" and opens the account after.
	 * @param int    $life     Seconds the link works.
	 * @return string Empty when the link can not be made.
	 */
	public static function invite_link( array $customer, string $page = '', bool $first = true, int $life = self::LINK_LIFE ): string {
		$id    = (int) ( $customer['id'] ?? 0 );
		$email = strtolower( trim( (string) ( $customer['email'] ?? '' ) ) );
		if ( ! $id || ! is_email( $email ) ) {
			return '';
		}
		$until = time() + max( MINUTE_IN_SECONDS, $life );
		$nonce = bin2hex( random_bytes( 16 ) );
		$old   = get_option( self::INVITE_PREFIX . $id );
		update_option(
			self::INVITE_PREFIX . $id,
			array(
				'hash'  => hash( 'sha256', $nonce ),
				'email' => $email,
				'until' => $until,
				'sent'  => is_array( $old ) && (string) ( $old['email'] ?? '' ) === $email ? (int) ( $old['sent'] ?? 0 ) : 0,
			),
			false
		);
		$pages = new Pages();
		$page  = '' !== $page ? $page : (string) $pages->url( 'reset-password' );
		if ( '' === $page || ! LoginSettings::allows( 'password' ) ) {
			// No page to choose a password on: the account page, where a sign in code makes the account.
			$account = (string) $pages->url( 'my-account' );
			return '' !== $account ? $account : home_url( '/' );
		}
		$key  = $id . '.' . $until . '.' . $nonce . '.' . self::invite_sign( $id, $email, $until, $nonce );
		$args = array(
			'key'   => $key,
			// The account signs in with this email, so password managers save it.
			'login' => rawurlencode( $email ),
		);
		if ( $first ) {
			$args['first'] = 1;
		}
		return add_query_arg( $args, $page );
	}

	/**
	 * Whether a key from the Reset password page is one of our signed account links.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function is_invite( string $key ): bool {
		return 3 === substr_count( $key, '.' );
	}

	/**
	 * Check a signed account link.
	 *
	 * @param string $key Key from the link.
	 * @param bool   $consume Use it up (it stops working).
	 * @return int Customer id, or 0 when the link is wrong, ran out or was used.
	 */
	public static function check_invite( string $key, bool $consume ): int {
		$parts = explode( '.', trim( $key ) );
		if ( 4 !== count( $parts ) || ! ctype_digit( $parts[0] ) || ! ctype_digit( $parts[1] ) || ! preg_match( '/^[a-f0-9]{32}$/', $parts[2] ) || ! preg_match( '/^[a-f0-9]{64}$/', $parts[3] ) ) {
			return 0;
		}
		list( $id, $until, $nonce, $sig ) = $parts;
		$id                               = (int) $id;
		$until                            = (int) $until;
		if ( $id <= 0 || $until < time() ) {
			return 0;
		}
		$customer = ( new CustomerRepository() )->find( $id );
		$email    = $customer ? strtolower( trim( (string) $customer['email'] ) ) : '';
		if ( '' === $email || ! hash_equals( self::invite_sign( $id, $email, $until, $nonce ), $sig ) ) {
			return 0;
		}
		$saved = get_option( self::INVITE_PREFIX . $id );
		if ( ! is_array( $saved ) || (int) ( $saved['until'] ?? 0 ) !== $until || (string) ( $saved['email'] ?? '' ) !== $email || ! hash_equals( (string) ( $saved['hash'] ?? '' ), hash( 'sha256', $nonce ) ) ) {
			return 0;
		}
		if ( $consume && ! delete_option( self::INVITE_PREFIX . $id ) ) {
			return 0;
		}
		return $id;
	}

	/**
	 * Forget the open account link of a customer (for example once their user is made).
	 *
	 * @param int $customer_id Customer id.
	 * @return void
	 */
	public static function forget_invite( int $customer_id ): void {
		delete_option( self::INVITE_PREFIX . $customer_id );
	}

	/**
	 * The signature of an account link.
	 *
	 * @param int    $id    Customer id.
	 * @param string $email Email.
	 * @param int    $until End time.
	 * @param string $nonce Random part.
	 * @return string
	 */
	private static function invite_sign( int $id, string $email, int $until, string $nonce ): string {
		return \Bookalia\Core\SiteKey::sign( 'account-invite', $id . '|' . $email . '|' . $until . '|' . $nonce );
	}

	/**
	 * How long a reset key works for this user: 7 days while the account email link is new.
	 *
	 * @param string $login Username.
	 * @param int    $base  Normal life in seconds.
	 * @return int
	 */
	public static function key_life( string $login, int $base ): int {
		$user  = get_user_by( 'login', $login );
		$until = $user ? (int) get_user_meta( (int) $user->ID, self::UNTIL_META, true ) : 0;
		return $until > time() ? max( $base, self::LINK_LIFE ) : $base;
	}
}
