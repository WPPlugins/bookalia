<?php
/**
 * REST routes for the customer portal and customer sign in.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Invoices\Slip;
use Bookalia\Bookings\BookingRules;
use Bookalia\Bookings\BookingService;
use Bookalia\Bookings\Statuses;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Customers\CustomerAuth;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Customers\LoginSettings;
use Bookalia\Front\Pages\BookingLink;
use Bookalia\Front\Pages\Pages;
use Bookalia\Notifications\Ics;
use Bookalia\Services\Money;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Small reads of the customer's own data.

/**
 * Sign in routes are open (and rate limited). Every other route needs a signed in
 * customer and only ever shows or changes that customer's own data.
 */
final class PortalController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// Public on purpose: signing in, signing up and resetting a password happen before there is
		// a login. Each one is rate limited and checks the email code, password or reset key itself.
		foreach ( array(
			'/portal/code'        => array( WP_REST_Server::CREATABLE, 'send_code' ),
			'/portal/code/verify' => array( WP_REST_Server::CREATABLE, 'verify_code' ),
			'/portal/login'       => array( WP_REST_Server::CREATABLE, 'login' ),
			'/portal/register'    => array( WP_REST_Server::CREATABLE, 'register' ),
			'/portal/reset'       => array( WP_REST_Server::CREATABLE, 'reset' ),
			'/portal/reset/new'   => array( WP_REST_Server::CREATABLE, 'reset_new' ),
		) as $path => $route ) {
			register_rest_route(
				self::NAMESPACE,
				$path,
				array(
					'methods'             => $route[0],
					'callback'            => array( $this, $route[1] ),
					// Public on purpose: there is no login yet. See the note above this loop.
					'permission_callback' => '__return_true',
				)
			);
		}
		// The customer's own account: a signed in person. Each answer holds only the customer
		// linked to that login (customer_id()).
		foreach ( array(
			'/portal/logout'   => array( WP_REST_Server::CREATABLE, 'logout' ),
			'/portal/bookings' => array( WP_REST_Server::READABLE, 'bookings' ),
			'/portal/payments' => array( WP_REST_Server::READABLE, 'payments' ),
			'/portal/home'     => array( WP_REST_Server::READABLE, 'home' ),
			'/portal/export'   => array( WP_REST_Server::READABLE, 'export' ),
			'/portal/delete'   => array( WP_REST_Server::CREATABLE, 'delete' ),
		) as $path => $route ) {
			register_rest_route(
				self::NAMESPACE,
				$path,
				array(
					'methods'             => $route[0],
					'callback'            => array( $this, $route[1] ),
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( 'read' ) ? true : self::signed_out(),
				)
			);
		}
		register_rest_route(
			self::NAMESPACE,
			'/portal/bookings/(?P<id>\d+)/pay',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'pay' ),
				'permission_callback' => static fn() => is_user_logged_in() && current_user_can( 'read' ) ? true : self::signed_out(),
				'args'                => array(
					'method' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/customer-login',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'login_settings' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_login_settings' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/privacy',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'privacy_settings' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_privacy_settings' ),
					// The callback also asks for the rights to delete customers and edit bookings when the clean-up time changes.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/profile-fields',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'profile_fields' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_profile_fields' ),
					// Decides who sees and changes answers that are already saved for customers.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && current_user_can( Capabilities::cap( 'customers', 'edit' ) ) && \Bookalia\Core\Visible::everything(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/portal/me',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'me' ),
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( 'read' ) ? true : self::signed_out(),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_me' ),
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( 'read' ) ? true : self::signed_out(),
				),
			)
		);
	}

	/**
	 * Permission: a signed in person (with the REST nonce for cookie logins).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function signed_in( WP_REST_Request $request ) {
		return is_user_logged_in() && current_user_can( 'read' ) ? true : self::signed_out();
	}

	/**
	 * The error for a customer who is not signed in.
	 *
	 * @return WP_Error
	 */
	public static function signed_out(): WP_Error {
		return new WP_Error( 'bookalia_signed_out', __( 'Please sign in first.', 'bookalia' ), array( 'status' => 401 ) );
	}

	/**
	 * The signed in customer's id. Links or makes the customer record when needed.
	 *
	 * @return int
	 */
	private static function customer_id(): int {
		$user = wp_get_current_user();
		return $user && $user->ID ? ( new CustomerAuth() )->customer_for( $user ) : 0;
	}

	/**
	 * Email a sign in code.
	 *
	 * @param WP_REST_Request $request Request with email.
	 * @return WP_REST_Response|WP_Error
	 */
	public function send_code( WP_REST_Request $request ) {
		$stop = PublicBookingController::check( 'code', (array) $request->get_params() );
		if ( $stop ) {
			return $stop;
		}
		$sent = ( new CustomerAuth() )->send_code( self::str( $request->get_param( 'email' ) ) );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		return self::item_response(
			array(
				'sent'    => true,
				'message' => __( 'If we know this email, a 6 digit code is on its way. It works for 10 minutes.', 'bookalia' ),
			)
		);
	}

	/**
	 * Check a code and sign in.
	 *
	 * @param WP_REST_Request $request Request with email and code.
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify_code( WP_REST_Request $request ) {
		$ok = ( new CustomerAuth() )->verify_code( self::str( $request->get_param( 'email' ) ), self::str( $request->get_param( 'code' ) ), rest_sanitize_boolean( $request->get_param( 'remember' ) ?? true ) );
		return is_wp_error( $ok ) ? $ok : self::item_response( self::after_sign_in() );
	}

	/**
	 * After signing in: a fresh REST nonce and the customer's details, so the booking form
	 * can carry on without reloading the page.
	 *
	 * @return array
	 */
	public static function after_sign_in(): array {
		$customer = ( new CustomerRepository() )->find( self::customer_id() );
		$out      = array(
			'signed_in' => true,
			'customer'  => $customer ? self::profile( $customer ) : null,
		);
		// The login cookie reaches the browser with this answer. The form then asks WordPress for
		// a fresh REST nonce (admin-ajax.php?action=rest-nonce). A nonce is only sent from here
		// when this request already carries the new session.
		if ( '' !== wp_get_session_token() ) {
			$out['nonce'] = wp_create_nonce( 'wp_rest' );
		}
		return $out;
	}

	/**
	 * Sign in with a password.
	 *
	 * @param WP_REST_Request $request Request with login, password and remember.
	 * @return WP_REST_Response|WP_Error
	 */
	public function login( WP_REST_Request $request ) {
		$stop = PublicBookingController::check( 'login', (array) $request->get_params() );
		if ( $stop ) {
			return $stop;
		}
		$ok = ( new CustomerAuth() )->password( self::str( $request->get_param( 'login' ) ), self::str( $request->get_param( 'password' ) ), rest_sanitize_boolean( $request->get_param( 'remember' ) ?? false ) );
		return is_wp_error( $ok ) ? $ok : self::item_response( array( 'signed_in' => true ) );
	}

	/**
	 * Make an account.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function register( WP_REST_Request $request ) {
		// Settings, Customer login, "Customers can make an account on the website" (and the
		// bookalia_customer_register filter).
		if ( LoginSettings::allows( 'password' ) && ! LoginSettings::registers() ) {
			return new WP_Error( 'bookalia_no_register', __( 'New accounts are made when you book.', 'bookalia' ), array( 'status' => 403 ) );
		}
		// Step 1 (no code yet) asks for the emailed code and passes the spam checks. Step 2 sends the
		// code back: the code itself is the check then, and typing codes has its own limit.
		$with_code = '' !== (string) preg_replace( '/\D+/', '', is_scalar( $request->get_param( 'email_code' ) ) ? self::str( $request->get_param( 'email_code' ) ) : '' );
		$stop      = $with_code ? null : PublicBookingController::check( 'register', (array) $request->get_params() );
		if ( $stop ) {
			return $stop;
		}
		$ok = ( new CustomerAuth() )->register( (array) $request->get_params() );
		if ( is_wp_error( $ok ) ) {
			return $ok;
		}
		if ( 0 === $ok ) {
			// A code is on its way to prove the email. An email that already has an account got
			// another email instead, and the answer here is the same, so nobody can tell which.
			return self::item_response(
				array(
					'signed_in'   => false,
					'check_email' => true,
					'need_code'   => true,
				)
			);
		}
		return self::item_response( self::after_sign_in(), 201 );
	}

	/**
	 * Email a link to set a new password. It opens the Reset password page.
	 *
	 * @param WP_REST_Request $request Request with email.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reset( WP_REST_Request $request ) {
		$stop = PublicBookingController::check( 'reset', (array) $request->get_params() );
		if ( $stop ) {
			return $stop;
		}
		$sent = ( new CustomerAuth() )->send_reset( self::str( $request->get_param( 'email' ) ), ( new Pages() )->url( 'reset-password' ) );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		return self::item_response(
			array(
				'sent'    => true,
				'message' => __( 'If we know this email, a link to set a new password is on its way.', 'bookalia' ),
			)
		);
	}

	/**
	 * Set a new password from the emailed link. Signs out every other device.
	 *
	 * @param WP_REST_Request $request Request with login, key and password.
	 * @return WP_REST_Response|WP_Error
	 */
	public function reset_new( WP_REST_Request $request ) {
		$ok = ( new CustomerAuth() )->reset_password( self::str( $request->get_param( 'login' ) ), self::str( $request->get_param( 'key' ) ), self::str( $request->get_param( 'password' ) ) );
		return is_wp_error( $ok ) ? $ok : self::item_response( array( 'signed_in' => true ) );
	}

	/**
	 * Settings, Customer login.
	 *
	 * @return WP_REST_Response
	 */
	public function login_settings() {
		return self::item_response( LoginSettings::all() );
	}

	/**
	 * Save Settings, Customer login.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_login_settings( WP_REST_Request $request ) {
		$errors = LoginSettings::save( (array) $request->get_json_params() + (array) $request->get_body_params() );
		return $errors ? self::invalid( $errors ) : self::item_response( LoginSettings::all() );
	}

	/**
	 * Settings, Privacy, with the privacy policy page for the screen.
	 *
	 * @return WP_REST_Response
	 */
	public function privacy_settings() {
		return self::item_response(
			\Bookalia\Customers\PrivacySettings::all() + array(
				'policy_url'  => function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '',
				'policy_edit' => admin_url( 'options-privacy.php' ),
			)
		);
	}

	/**
	 * Save Settings, Privacy.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_privacy_settings( WP_REST_Request $request ) {
		$input = (array) $request->get_json_params() + (array) $request->get_body_params();
		// How long customers are kept: the clean-up erases customers and their answers and notes in bookings,
		// so it needs the rights for both.
		$now = (int) ( \Bookalia\Customers\PrivacySettings::all()['retention_months'] ?? 0 );
		if ( array_key_exists( 'retention_months', $input ) && ( ! is_numeric( $input['retention_months'] ) || (int) $input['retention_months'] !== $now )
			&& ( ! current_user_can( Capabilities::cap( 'customers', 'delete' ) ) || ! current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) || ! \Bookalia\Core\Visible::everything() ) ) {
			/* translators: %s: business word, like customers. */
			return self::invalid( array( 'retention_months' => sprintf( __( 'You do not have permission to remove %s', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ) ) );
		}
		$errors = \Bookalia\Customers\PrivacySettings::save( $input );
		return $errors ? self::invalid( $errors ) : $this->privacy_settings();
	}

	/**
	 * Sign out.
	 *
	 * @param WP_REST_Request $request Request. everywhere=1 signs out every device too.
	 * @return WP_REST_Response
	 */
	public function logout( WP_REST_Request $request ) {
		if ( rest_sanitize_boolean( $request->get_param( 'everywhere' ) ) ) {
			\WP_Session_Tokens::get_instance( get_current_user_id() )->destroy_all();
		}
		wp_logout();
		return self::item_response( array( 'signed_out' => true ) );
	}

	/**
	 * The customer profile fields.
	 *
	 * @return WP_REST_Response
	 */
	public function profile_fields() {
		return self::item_response( array( 'fields' => \Bookalia\Customers\ProfileFields::all() ) );
	}

	/**
	 * Save the customer profile fields.
	 *
	 * @param WP_REST_Request $request Request with fields.
	 * @return WP_REST_Response|WP_Error
	 */
	public function save_profile_fields( WP_REST_Request $request ) {
		list( $fields, $errors ) = \Bookalia\Customers\ProfileFields::save( $request->get_param( 'fields' ) );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		return self::item_response( array( 'fields' => $fields ) );
	}

	/**
	 * The portal home: details, next visit, counts and things to book again.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function me() {
		$id       = self::customer_id();
		$customer = ( new CustomerRepository() )->find( $id );
		if ( ! $customer ) {
			$user = wp_get_current_user();
			if ( $user && $user->ID && ( new CustomerAuth() )->needs_proof( $user ) ) {
				// The bookings under this email open once the account proves it with an emailed code.
				return new WP_Error(
					'bookalia_prove_email',
					sprintf( /* translators: %s: business word, like bookings. */ __( 'To see your %s, confirm your email once. We send a 6 digit code to it.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
					array(
						'status' => 403,
						'email'  => (string) $user->user_email,
					)
				);
			}
			return self::not_found( __( 'We could not find your account.', 'bookalia' ) );
		}
		$up   = $this->rows( $id, 'upcoming', 1 );
		$past = $this->rows( $id, 'past', 50 );
		$book = ( new Pages() )->url( 'book' );

		$again = array();
		foreach ( $past as $b ) {
			if ( ! isset( $again[ $b['service_id'] ] ) && 'cancelled' !== $b['status'] ) {
				$again[ $b['service_id'] ] = array(
					'id'   => $b['service_id'],
					'name' => $b['service'],
					'url'  => $book ? add_query_arg( 'service', $b['service_id'], $book ) : '',
				);
			}
		}
		return self::item_response(
			array(
				'customer' => self::profile( $customer ),
				'next'     => $up ? $up[0] : null,
				'counts'   => array(
					'upcoming' => $this->count( $id, 'upcoming' ),
					'past'     => $this->count( $id, 'past' ),
				),
				'again'    => array_values( array_slice( $again, 0, 6 ) ),
				'book_url' => $book,
				'policy'   => array( 'cancel_hours' => (int) BookingRules::get( 'cancel_hours' ) ),
			)
		);
	}

	/**
	 * Change my details.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_me( WP_REST_Request $request ) {
		$id   = self::customer_id();
		$repo = new CustomerRepository();
		if ( $id <= 0 || ! $repo->find( $id ) ) {
			// No customer record for this account (yet): answer like the portal home does.
			$home = $this->me();
			return is_wp_error( $home ) ? $home : self::not_found( __( 'We could not find your account.', 'bookalia' ) );
		}
		$p     = $request->get_params();
		$first = trim( sanitize_text_field( self::str( $p['first_name'] ?? '' ) ) );
		if ( '' === $first ) {
			return self::invalid( array( 'first_name' => __( 'Add your first name', 'bookalia' ) ) );
		}
		$data = array(
			'first_name'   => $first,
			'last_name'    => trim( sanitize_text_field( self::str( $p['last_name'] ?? '' ) ) ),
			'phone_code'   => sanitize_text_field( self::str( $p['phone_code'] ?? '' ) ),
			'phone'        => sanitize_text_field( self::str( $p['phone'] ?? '' ) ),
			'marketing_ok' => rest_sanitize_boolean( $p['marketing_ok'] ?? false ),
		);
		if ( array_key_exists( 'reminders', $p ) ) {
			$data['reminders'] = rest_sanitize_boolean( $p['reminders'] );
		}
		if ( array_key_exists( 'birthday', $p ) ) {
			$data['birthday'] = self::birthday( self::str( $p['birthday'] ) );
		}
		if ( isset( $p['address_parts'] ) && is_array( $p['address_parts'] ) ) {
			$parts                 = \Bookalia\Customers\Address::clean( $p['address_parts'] );
			$data['address']       = mb_substr( \Bookalia\Customers\Address::join( $parts ), 0, 500 );
			$data['address_parts'] = $parts;
		} elseif ( array_key_exists( 'address', $p ) ) {
			$data['address'] = mb_substr( trim( sanitize_textarea_field( self::str( $p['address'] ) ) ), 0, 500 );
		}
		if ( isset( $p['profile'] ) || \Bookalia\Customers\ProfileFields::for_portal() ) {
			$saved                   = (array) ( $repo->find( $id )['profile'] ?? array() );
			list( $answers, $wrong ) = \Bookalia\Customers\ProfileFields::answers( $p['profile'] ?? array(), true, $saved );
			if ( $wrong ) {
				return self::invalid( $wrong );
			}
			$data['profile'] = $answers;
		}
		$repo->save( $data, $id );
		return self::item_response( self::profile( (array) $repo->find( $id ) ) );
	}

	/**
	 * My bookings: upcoming, past or cancelled. Each has its private link token, which
	 * the portal uses to move or cancel, with the same rules as the email links.
	 *
	 * @param WP_REST_Request $request Request with tab.
	 * @return WP_REST_Response
	 */
	public function bookings( WP_REST_Request $request ) {
		$tab = in_array( $request->get_param( 'tab' ), array( 'upcoming', 'past', 'cancelled' ), true ) ? self::str( $request->get_param( 'tab' ) ) : 'upcoming';
		return self::item_response( array( 'items' => $this->rows( self::customer_id(), $tab, 100 ) ) );
	}

	/**
	 * My payments.
	 *
	 * @return WP_REST_Response
	 */
	public function payments() {
		global $wpdb;
		if ( self::customer_id() <= 0 ) {
			// No customer record for this account: nothing of anyone else's.
			return self::item_response(
				array(
					'items' => array(),
					'due'   => array(),
					'pay'   => self::pay_options(),
				)
			);
		}
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.amount_cents, p.currency, p.method, p.status, p.paid_at_utc, p.created_at, b.id AS booking_id, b.code, COALESCE(s.name, \'\') AS service FROM %i p LEFT JOIN %i b ON b.id = p.booking_id LEFT JOIN %i i ON i.booking_id = b.id LEFT JOIN %i s ON s.id = i.service_id WHERE p.customer_id = %d AND p.status IN (\'paid\', \'partly_refunded\', \'refunded\') ORDER BY p.id DESC LIMIT 100',
				Schema::table( 'payments' ),
				Schema::table( 'bookings' ),
				Schema::table( 'booking_items' ),
				Schema::table( 'services' ),
				self::customer_id()
			),
			ARRAY_A
		);
		$due  = array();
		foreach ( $this->rows( self::customer_id(), 'upcoming', 50 ) as $b ) {
			if ( $b['due_cents'] > 0 ) {
				$due[] = $b;
			}
		}
		return self::item_response(
			array(
				'items' => array_map(
					static function ( array $r ): array {
						return array(
							'invoice'      => \Bookalia\Front\FormSettings::customers_can( 'invoices' ) ? self::file_link( (int) $r['booking_id'], ( new BookingLink() )->token( (int) $r['booking_id'] ), 'invoice' ) : '',
							'amount'       => Money::format( (int) $r['amount_cents'], (string) $r['currency'] ),
							'method'       => (string) $r['method'],
							'label'        => \Bookalia\Payments\PaymentLabels::method( (string) $r['method'] ),
							'status'       => (string) $r['status'],
							'status_label' => in_array( $r['status'], array( 'refunded', 'partly_refunded' ), true ) ? \Bookalia\Payments\PaymentLabels::status( (string) $r['status'] ) : '',
							'date'         => (string) ( $r['paid_at_utc'] ? $r['paid_at_utc'] : $r['created_at'] ),
							// The day in the business time zone, for people to read.
							'day'          => wp_date( 'Y-m-d', (int) strtotime( ( $r['paid_at_utc'] ? $r['paid_at_utc'] : $r['created_at'] ) . ' UTC' ), \Bookalia\Availability\AvailabilityLoader::timezone( '' ) ),
							'code'         => (string) $r['code'],
							'service'      => (string) $r['service'],
						);
					},
					$rows
				),
				'due'   => $due,
				'pay'   => self::pay_options(),
			)
		);
	}

	/**
	 * The phone dashboard: a greeting in the business's time zone, live numbers (coming up, to pay),
	 * recent activity and the tiles of the plus button. An add-on adds the points and credit
	 * balance, active packages and memberships and more activity with bookalia_portal_home.
	 *
	 * @return WP_REST_Response
	 */
	public function home() {
		global $wpdb;
		$id       = self::customer_id();
		$currency = BookingService::currency();
		$upcoming = $this->rows( $id, 'upcoming', 50 );
		$due      = 0;
		$first    = null;
		foreach ( $upcoming as $b ) {
			$due += (int) $b['due_cents'];
			if ( ! $first && (int) $b['due_cents'] > 0 ) {
				$first = $b;
			}
		}
		$zone = \Bookalia\Availability\AvailabilityLoader::timezone( '' );
		$hour = (int) ( new \DateTimeImmutable( 'now', $zone ) )->format( 'G' );
		if ( $hour < 12 ) {
			$hello = __( 'Good morning', 'bookalia' );
		} elseif ( $hour < 17 ) {
			$hello = __( 'Good afternoon', 'bookalia' );
		} else {
			$hello = __( 'Good evening', 'bookalia' );
		}
		$activity = array();
		// Activity is what already happened: past visits, payments, refunds (coming visits have their own card).
		foreach ( $this->rows( $id, 'past', 6 ) as $b ) {
			$activity[] = array(
				'kind'   => 'booking',
				'title'  => (string) $b['service'],
				'date'   => (string) $b['date'] . ' ' . (string) $b['time'],
				'amount' => (string) $b['total'],
				'sign'   => '',
				'label'  => (string) $b['status_label'],
			);
		}
		$pays = $id <= 0 ? array() : (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT p.amount_cents, p.currency, p.method, p.status, p.paid_at_utc, p.created_at, COALESCE(s.name, \'\') AS service FROM %i p LEFT JOIN %i i ON i.booking_id = p.booking_id LEFT JOIN %i s ON s.id = i.service_id WHERE p.customer_id = %d AND p.status IN (\'paid\', \'refunded\', \'partly_refunded\') ORDER BY p.id DESC LIMIT 8',
				Schema::table( 'payments' ),
				Schema::table( 'booking_items' ),
				Schema::table( 'services' ),
				$id
			),
			ARRAY_A
		);
		foreach ( $pays as $p ) {
			$refund     = 'refunded' === (string) $p['status'] || (int) $p['amount_cents'] < 0;
			$when       = (string) ( $p['paid_at_utc'] ? $p['paid_at_utc'] : $p['created_at'] );
			$activity[] = array(
				'kind'   => $refund ? 'refund' : 'payment',
				'title'  => '' !== (string) $p['service'] ? (string) $p['service'] : \Bookalia\Payments\PaymentLabels::method( (string) $p['method'] ),
				'date'   => wp_date( 'Y-m-d H:i', (int) strtotime( $when . ' UTC' ), \Bookalia\Availability\AvailabilityLoader::timezone( '' ) ),
				'amount' => Money::format( abs( (int) $p['amount_cents'] ), (string) $p['currency'] ),
				'sign'   => $refund ? '+' : '-',
				'label'  => $refund ? __( 'Refund', 'bookalia' ) : ( '' !== (string) $p['service'] ? \Bookalia\Payments\PaymentLabels::method( (string) $p['method'] ) : __( 'Paid', 'bookalia' ) ),
			);
		}
		$add = array();
		foreach ( \Bookalia\Front\LinkPage::tiles( true ) as $t ) {
			if ( 0 === strpos( (string) $t['key'], 'link-' ) || '' === (string) ( $t['url'] ?? '' ) ) {
				continue;
			}
			$add[] = array(
				'key'   => (string) $t['key'],
				'title' => (string) $t['title'],
				'hint'  => (string) ( $t['hint'] ?? '' ),
				'icon'  => (string) ( $t['icon'] ?? '' ),
				// How it opens inside the portal: a booking form tab, or a website part.
				'tab'   => (string) ( $t['tab'] ?? '' ),
				'view'  => (string) ( $t['view'] ?? '' ),
				'url'   => (string) $t['url'],
			);
		}
		$data = array(
			'hello'    => $hello,
			'upcoming' => count( $upcoming ),
			'due'      => $due > 0 ? Money::format( $due, $currency ) : '',
			'due_id'   => $first ? (int) $first['id'] : 0,
			'balance'  => null,
			'credit'   => null,
			'active'   => array(),
			'tiles'    => array(),
			'activity' => $activity,
			'add'      => $add,
		);
		/**
		 * The phone dashboard. Add a balance (array: value, unit, note, link tab), a credit
		 * (array: label, value), active things (array: title, text, tab), a quick tile
		 * (array: key, title, text, tab or url) and activity rows (kind, title, date
		 * "Y-m-d H:i", amount, sign "+", "-" or "", label).
		 *
		 * @param array $data        Data.
		 * @param int   $customer_id Customer.
		 */
		$data             = (array) apply_filters( 'bookalia_portal_home', $data, $id );
		$now              = wp_date( 'Y-m-d H:i', null, \Bookalia\Availability\AvailabilityLoader::timezone( '' ) );
		$data['activity'] = array_values( array_filter( (array) $data['activity'], static fn( $a ) => (string) $a['date'] <= $now ) );
		usort( $data['activity'], static fn( $a, $b ) => strcmp( (string) $b['date'], (string) $a['date'] ) );
		$data['activity'] = array_slice( $data['activity'], 0, 8 );
		return self::item_response( $data );
	}

	/**
	 * How customers can pay what they still owe: online (when a payment is set up and the
	 * owner allows it) and at the shop.
	 *
	 * @return array{online: bool, shop: bool, methods: array}
	 */
	private static function pay_options(): array {
		$online = array_values(
			array_filter(
				\Bookalia\Payments\PaymentSettings::methods(),
				static function ( array $m ): bool {
					return 'shop' !== $m['key'];
				}
			)
		);
		$online = array_map(
			static function ( array $m ): array {
				return array(
					'key'   => (string) $m['key'],
					'label' => (string) $m['label'],
				);
			},
			$online
		);
		$can    = \Bookalia\Front\FormSettings::customers_can( 'pay_online' ) && $online;
		return array(
			'online'  => (bool) $can,
			'shop'    => \Bookalia\Front\FormSettings::customers_can( 'pay_shop' ),
			'methods' => $can ? $online : array(),
		);
	}

	/**
	 * Pay what is still owed on one of my bookings online, all of it.
	 *
	 * @param WP_REST_Request $request Request with id and method.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pay( WP_REST_Request $request ) {
		$booking = ( new BookingRepository() )->find( (int) $request['id'] );
		$mine    = self::customer_id();
		if ( $mine <= 0 || ! $booking || $mine !== (int) $booking['customer_id'] ) {
			return new WP_Error( 'bookalia_not_found', sprintf( /* translators: %s: business word, like booking. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		if ( ! self::pay_options()['online'] ) {
			return new WP_Error( 'bookalia_pay_off', __( 'Paying online is not on. Please pay at the shop.', 'bookalia' ), array( 'status' => 403 ) );
		}
		if ( in_array( $booking['status'], \Bookalia\Bookings\Statuses::ALWAYS_FREE, true ) ) {
			return new WP_Error( 'bookalia_cancelled', sprintf( /* translators: %s: business word, like booking. */ __( 'This %s is cancelled.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 409 ) );
		}
		$url = \Bookalia\Payments\Checkout::start( $booking, sanitize_key( self::str( $request->get_param( 'method' ) ) ), true );
		return is_wp_error( $url ) ? $url : self::item_response( array( 'checkout_url' => $url ) );
	}

	/**
	 * Download my data as a JSON file.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function export() {
		$id = self::customer_id();
		if ( $id <= 0 ) {
			// No customer record for this account: answer like the portal home does.
			$home = $this->me();
			return is_wp_error( $home ) ? $home : self::not_found( __( 'We could not find your account.', 'bookalia' ) );
		}
		$customer = (array) ( new CustomerRepository() )->find( $id );
		$account  = \Bookalia\Customers\AutoAccount::status( $customer );
		$wp_user  = ! empty( $customer['wp_user_id'] ) ? get_userdata( (int) $customer['wp_user_id'] ) : false;
		// The team's own notes stay with the team; the WordPress privacy export has them when asked for.
		unset( $customer['note'], $customer['health_note'], $customer['wp_user_id'], $customer['group_id'], $customer['group'], $customer['group_color'], $customer['tags'], $customer['photo_id'], $customer['wp_user'], $customer['account'] );
		// Only the profile fields they see in the portal; the others are the team's own too.
		$customer['profile'] = array_intersect_key( (array) ( $customer['profile'] ?? array() ), array_flip( wp_list_pluck( \Bookalia\Customers\ProfileFields::for_portal(), 'key' ) ) );
		$data                = array(
			'exported_at' => gmdate( 'c' ),
			'business'    => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'customer'    => $customer,
			// The website account, without its password.
			'account'     => $wp_user ? array(
				'username'        => (string) $wp_user->user_login,
				'email'           => (string) $wp_user->user_email,
				'display_name'    => (string) $wp_user->display_name,
				'registered'      => (string) $wp_user->user_registered,
				'password_chosen' => $account['password_set'],
			) : null,
			'bookings'    => array_merge( $this->rows( $id, 'upcoming', 500 ), $this->rows( $id, 'past', 500 ), $this->rows( $id, 'cancelled', 500 ) ),
			'payments'    => $this->payments()->get_data()['items'],
		);
		foreach ( $data['bookings'] as $i => $b ) {
			unset( $data['bookings'][ $i ]['token'], $data['bookings'][ $i ]['links'], $data['bookings'][ $i ]['qr'] );
		}

		/**
		 * Filter "Download my data". Add-ons add what they keep about the customer.
		 *
		 * @param array $data Data.
		 * @param int   $id   Customer id.
		 */
		$data     = (array) apply_filters( 'bookalia_portal_export', $data, $id );
		$response = new WP_REST_Response( (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), 200 );
		$response->header( 'Content-Type', 'application/json; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="my-data.json"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * Delete my account: cancel upcoming bookings, remove my personal details and my
	 * login. Past bookings stay for the business's records, without my details.
	 *
	 * @param WP_REST_Request $request Request with confirm = "delete".
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete( WP_REST_Request $request ) {
		if ( 'delete' !== strtolower( trim( self::str( $request->get_param( 'confirm' ) ) ) ) ) {
			return self::invalid( array( 'confirm' => __( 'Type delete to confirm.', 'bookalia' ) ) );
		}
		$user = wp_get_current_user();
		// Only a customer account deletes itself here, never a team or other account.
		if ( ! $user->exists() || CustomerAuth::is_team( $user ) || ! CustomerAuth::may_sign_in( $user ) ) {
			return new WP_Error( 'bookalia_team_login', __( 'Team accounts cannot be deleted here.', 'bookalia' ), array( 'status' => 403 ) );
		}
		$id = self::customer_id();
		if ( $id > 0 ) {
			self::erase( $id );
		}
		wp_logout();
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		// Anything this person wrote on the website stays, with an administrator as the author.
		$admins = get_users(
			array(
				'role'    => 'administrator',
				'number'  => 1,
				'orderby' => 'ID',
				'fields'  => 'ID',
			)
		);
		wp_delete_user( (int) $user->ID, $admins ? (int) $admins[0] : null );
		return self::item_response( array( 'deleted' => true ) );
	}

	/**
	 * Remove a customer's personal details and cancel their upcoming bookings.
	 *
	 * @param int $id Customer id.
	 * @return void
	 */
	public static function erase( int $id ): void {
		global $wpdb;
		\Bookalia\Customers\AutoAccount::forget_invite( $id );
		$ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE customer_id = %d AND end_utc > %s AND status NOT IN (\'cancelled\', \'completed\')', Schema::table( 'bookings' ), $id, gmdate( 'Y-m-d H:i:s' ) ) ) );
		if ( $ids ) {
			( new BookingService() )->set_status( $ids, 'cancelled' );
		}
		$booking_ids = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE customer_id = %d', Schema::table( 'bookings' ), $id ) ) );
		/**
		 * A customer's personal details are about to be deleted, while their answers are still
		 * there. Add-ons delete files and other things linked from the answers here.
		 *
		 * @param int   $id          Customer id.
		 * @param int[] $booking_ids Their bookings.
		 */
		do_action( 'bookalia_customer_erasing', $id, $booking_ids );
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET customer_note = \'\', manage_token_hash = %s, answers = NULL, place_address = NULL, ip = \'\' WHERE customer_id = %d', Schema::table( 'bookings' ), \Bookalia\Front\Pages\BookingLink::REVOKED, $id ) );
		$before = ( new CustomerRepository() )->find( $id );
		self::erase_photo( $before );
		if ( $before ) {
			\Bookalia\AI\History::forget_customer( $id, $booking_ids, array( trim( $before['first_name'] . ' ' . $before['last_name'] ), (string) $before['email'], (string) $before['phone'] ) );
		}
		if ( $before && '' !== (string) $before['email'] && Schema::exists( 'message_log' ) ) {
			// Messages with no booking, like "Your account is ready".
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET recipient = \'\' WHERE booking_id = 0 AND recipient = %s', Schema::table( 'message_log' ), (string) $before['email'] ) );
		}
		if ( $booking_ids ) {
			// Why they cancelled, in their own words.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE action = \'reason\' AND booking_id IN (' . implode( ',', array_fill( 0, count( $booking_ids ), '%d' ) ) . ')', array_merge( array( Schema::table( 'booking_history' ) ), $booking_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built from the count.
		}
		if ( $booking_ids && Schema::exists( 'message_log' ) ) {
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET recipient = \'\' WHERE booking_id IN (' . implode( ',', array_fill( 0, count( $booking_ids ), '%d' ) ) . ')', array_merge( array( Schema::table( 'message_log' ) ), $booking_ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders built from the count.
		}
		( new CustomerRepository() )->save(
			array(
				'wp_user_id'   => 0,
				'first_name'   => __( 'Deleted', 'bookalia' ),
				'last_name'    => bookalia_term( 'customer' ),
				'email'        => '',
				'phone_code'   => '',
				'phone'        => '',
				'birthday'     => '',
				'gender'       => '',
				'note'         => '',
				'health_note'  => '',
				'marketing_ok' => false,
				'status'       => 'inactive',
				'address'      => '',
				'tags'         => '',
				'photo_id'     => 0,
				'profile'      => array(),
			),
			$id
		);
		/**
		 * A customer's personal details were deleted. Add-ons delete what they keep about them.
		 *
		 * @param int $id Customer id.
		 */
		do_action( 'bookalia_customer_erased', $id );
		// Calendar events of their bookings are written again, now without their details.
		foreach ( $booking_ids as $booking_id ) {
			\Bookalia\Calendars\Calendars::queue( $booking_id );
		}
	}

	/**
	 * Delete the customer's photo when they uploaded it themselves. A photo the team picked
	 * from the media library stays there, because it may be used elsewhere.
	 *
	 * @param array|null $customer Customer before the change.
	 * @return void
	 */
	private static function erase_photo( ?array $customer ): void {
		$photo = (int) ( $customer['photo_id'] ?? 0 );
		$user  = (int) ( $customer['wp_user_id'] ?? 0 );
		if ( $photo <= 0 || $user <= 0 ) {
			return;
		}
		$post = get_post( $photo );
		if ( $post && 'attachment' === $post->post_type && $user === (int) $post->post_author ) {
			wp_delete_attachment( $photo, true );
		}
	}

	/**
	 * A download link (invoice or calendar file) for one of my bookings. It has the REST nonce
	 * too, so it still opens after the booking's link ran out (see BookingLink::days()).
	 *
	 * @param int    $id    Booking id.
	 * @param string $token Link token.
	 * @param string $kind  invoice or ics.
	 * @return string
	 */
	private static function file_link( int $id, string $token, string $kind ): string {
		return add_query_arg(
			array(
				'token'    => rawurlencode( $token ),
				'_wpnonce' => wp_create_nonce( 'wp_rest' ),
			),
			rest_url( self::NAMESPACE . '/public/booking/' . $id . '/' . $kind )
		);
	}

	/**
	 * A customer's bookings for one tab, with private link tokens.
	 *
	 * @param int    $customer Customer id.
	 * @param string $tab      upcoming, past or cancelled.
	 * @param int    $limit    Most rows.
	 * @return array
	 */
	private function rows( int $customer, string $tab, int $limit ): array {
		if ( ! $customer ) {
			return array();
		}
		$repo    = new BookingRepository();
		$filters = array( 'customer' => $customer );
		if ( 'cancelled' === $tab ) {
			$filters['tab'] = 'cancelled';
		} elseif ( 'upcoming' === $tab ) {
			$filters['tab'] = 'upcoming';
		} else {
			$filters['when'] = 'past';
		}
		$list  = $repo->list( $filters, 1, $limit );
		$items = $list['items'];
		if ( 'past' === $tab ) {
			$items = array_values(
				array_filter(
					$items,
					static function ( array $b ): bool {
						return 'cancelled' !== $b['status'];
					}
				)
			);
		}
		$links = new BookingLink();
		$book  = ( new Pages() )->url( 'book' );
		$out   = array();
		foreach ( $items as $b ) {
			$token = $links->token( (int) $b['id'] );
			$item  = array(
				'id'           => (int) $b['id'],
				'code'         => (string) $b['code'],
				'status'       => (string) $b['status'],
				'status_label' => Statuses::label( (string) $b['status'] ),
				'date'         => (string) $b['date'],
				'time'         => (string) $b['time'],
				'end_time'     => (string) $b['end_time'],
				'service_id'   => (int) $b['service_id'],
				'service'      => (string) $b['service'],
				'staff'        => (string) $b['staff'],
				'total'        => Money::format( (int) $b['total_cents'], (string) $b['currency'] ),
				'due_cents'    => max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] ),
				'due'          => Money::format( max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] ), (string) $b['currency'] ),
				'pay_status'   => (string) $b['pay_status'],
				'can_change'   => PublicBookingController::can_change( $b ),
				'can_move'     => PublicBookingController::can_change( $b ) && \Bookalia\Front\FormSettings::customers_can( 'move' ),
				'can_cancel'   => PublicBookingController::can_change( $b ) && \Bookalia\Front\FormSettings::customers_can( 'cancel' ),
				'invoices'     => \Bookalia\Front\FormSettings::customers_can( 'invoices' ),
				'change_until' => self::change_until( $b ),
				'paid_cents'   => (int) $b['paid_cents'],
				'paid'         => Money::format( (int) $b['paid_cents'], (string) $b['currency'] ),
				'map'          => self::map_link( $b ),
				'again_url'    => $book ? add_query_arg( 'service', (int) $b['service_id'], $book ) : '',
				'token'        => $token,
				'qr'           => 'past' === $tab ? '' : Slip::qr( $b, $links->url( 'confirmed', (int) $b['id'], $token ) ),
				'invoice_no'   => Slip::number( $b ),
				'links'        => array(
					'invoice' => self::file_link( (int) $b['id'], $token, 'invoice' ),
					'google'  => Ics::google_link( $b ),
					'ics'     => self::file_link( (int) $b['id'], $token, 'ics' ),
				),
			);
			/**
			 * Filter one booking in My bookings. An add-on adds repeat booking details.
			 *
			 * @param array $item    Portal item.
			 * @param array $booking The booking.
			 */
			$out[] = (array) apply_filters( 'bookalia_portal_booking', $item, $b );
		}
		return $out;
	}

	/**
	 * The last moment the customer can still move or cancel online, in the booking's time zone
	 * ("Y-m-d H:i"), or an empty string when the rule has no limit.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	private static function change_until( array $b ): string {
		$hours = (int) \Bookalia\Bookings\BookingRules::get( 'cancel_hours' );
		if ( $hours <= 0 ) {
			return '';
		}
		try {
			$zone = new \DateTimeZone( '' !== (string) $b['timezone'] ? (string) $b['timezone'] : wp_timezone_string() );
		} catch ( \Exception $e ) {
			$zone = \Bookalia\Availability\AvailabilityLoader::timezone( '' );
		}
		return ( new \DateTimeImmutable( (string) $b['start'] ) )->modify( '-' . $hours . ' hours' )->setTimezone( $zone )->format( 'Y-m-d H:i' );
	}

	/**
	 * A directions link for a visit at the business or at the customer's address.
	 *
	 * @param array $b Booking.
	 * @return string
	 */
	private static function map_link( array $b ): string {
		static $addresses = array();
		$place            = (string) ( $b['place'] ?? 'business' );
		if ( \Bookalia\Services\Places::ONLINE === $place ) {
			return '';
		}
		$address = (string) ( $b['place_address'] ?? '' );
		if ( \Bookalia\Services\Places::CUSTOMER !== $place ) {
			$loc = (int) $b['location_id'];
			if ( ! isset( $addresses[ $loc ] ) ) {
				global $wpdb;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Once per location per request.
				$addresses[ $loc ] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT address FROM %i WHERE id = %d', Schema::table( 'locations' ), $loc ) );
			}
			$address = $addresses[ $loc ];
		}
		return '' !== trim( $address ) ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address ) : '';
	}

	/**
	 * How many bookings in a tab.
	 *
	 * @param int    $customer Customer id.
	 * @param string $tab      upcoming or past.
	 * @return int
	 */
	private function count( int $customer, string $tab ): int {
		return count( $this->rows( $customer, $tab, 500 ) );
	}

	/**
	 * What the customer sees of their own record.
	 *
	 * @param array $c Customer.
	 * @return array
	 */
	private static function profile( array $c ): array {
		return array(
			'first_name'    => (string) ( $c['first_name'] ?? '' ),
			'last_name'     => (string) ( $c['last_name'] ?? '' ),
			'email'         => (string) ( $c['email'] ?? '' ),
			'phone_code'    => (string) ( $c['phone_code'] ?? '' ),
			'phone'         => (string) ( $c['phone'] ?? '' ),
			'marketing_ok'  => ! empty( $c['marketing_ok'] ),
			'reminders'     => ! isset( $c['reminders'] ) || ! empty( $c['reminders'] ),
			'birthday'      => (string) ( $c['birthday'] ?? '' ),
			'address'       => (string) ( $c['address'] ?? '' ),
			'address_parts' => (object) ( isset( $c['address_parts'] ) ? \Bookalia\Customers\Address::clean( (array) $c['address_parts'] ) : \Bookalia\Customers\Address::decode( null, (string) ( $c['address'] ?? '' ) ) ),
			'fields'        => \Bookalia\Customers\ProfileFields::for_portal(),
			'profile'       => (object) array_intersect_key( (array) ( $c['profile'] ?? array() ), array_flip( wp_list_pluck( \Bookalia\Customers\ProfileFields::for_portal(), 'key' ) ) ),
		);
	}

	/**
	 * A birthday from the account form: a real date in the past, or empty.
	 *
	 * @param string $value Y-m-d.
	 * @return string
	 */
	private static function birthday( string $value ): string {
		$value = sanitize_text_field( $value );
		$date  = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $value || $date->getTimestamp() > time() || (int) $date->format( 'Y' ) < 1900 ) {
			return '';
		}
		return $value;
	}
}
