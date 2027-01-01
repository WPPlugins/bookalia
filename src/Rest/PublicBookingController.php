<?php
/**
 * Public REST routes for the website booking form and the private booking pages.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\I18n\Multilingual;
use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Availability\AvailabilityRequest;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingRules;
use Bookalia\Bookings\BookingService;
use Bookalia\Bookings\Statuses;
use Bookalia\Customers\CustomerAuth;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Customers\LoginSettings;
use Bookalia\Front\FormSettings;
use Bookalia\Invoices\Invoice;
use Bookalia\Invoices\Slip;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Front\Pages\BookingLink;
use Bookalia\Notifications\Ics;
use Bookalia\Payments\Checkout;
use Bookalia\Payments\PaymentSettings;
use Bookalia\Payments\ReturnKey;
use Bookalia\Services\Money;
use DateTimeImmutable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Small reads of Bookalia's own tables; booking data must be fresh.

/**
 * Anyone can read the form setup and book. The booking pages need the booking's secret
 * token (from the private link), which is the proof, like a password. Bookings and link
 * actions are rate limited per IP address.
 */
final class PublicBookingController extends Controller {

	public const MAX_BOOKINGS_PER_HOUR = 10;
	public const MAX_LINK_TRIES        = 30;

	/**
	 * The email the guest typed in this request (lower case), to decide what they may see.
	 *
	 * @var string
	 */
	private static string $typed_email = '';

	/**
	 * The mobile the guest typed in this request (CustomerValidator::phone_key()).
	 *
	 * @var string
	 */
	private static string $typed_phone = '';

	/**
	 * The name the guest typed in this request.
	 *
	 * @var string
	 */
	private static string $typed_name = '';

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		// The website booking form is public: visitors book without an account. Every write is
		// rate limited and checked (BotTrap, check()), and the server works out prices and times.
		register_rest_route(
			self::NAMESPACE,
			'/public/form',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'form' ),
				// Public on purpose: the form's services, times and texts that every visitor sees.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/public/quote',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'quote' ),
				// Public on purpose: the price for the visitor's choices, saves nothing.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/public/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'book' ),
				// Public on purpose: a visitor makes a booking. Rate limited and validated.
				'permission_callback' => '__return_true',
			)
		);
		// The link token comes in the X-Bookalia-Token header, or in "token" (links in emails).
		// from_link() refuses a request without one.
		$token = array(
			'token' => array(
				'type'    => 'string',
				'default' => '',
			),
		);
		foreach ( array(
			''               => array( WP_REST_Server::READABLE, 'show' ),
			'/times'         => array( WP_REST_Server::READABLE, 'times' ),
			'/move'          => array( WP_REST_Server::CREATABLE, 'move' ),
			'/cancel'        => array( WP_REST_Server::CREATABLE, 'cancel' ),
			'/ics'           => array( WP_REST_Server::READABLE, 'ics' ),
			'/invoice'       => array( WP_REST_Server::READABLE, 'invoice' ),
			'/pay'           => array( WP_REST_Server::CREATABLE, 'pay' ),
			'/paid'          => array( WP_REST_Server::CREATABLE, 'paid' ),
			'/unpaid'        => array( WP_REST_Server::CREATABLE, 'unpaid' ),
			// Booking rules, "Guests confirm their email" (Bookings\EmailCheck).
			'/verify'        => array( WP_REST_Server::CREATABLE, 'verify' ),
			'/verify/resend' => array( WP_REST_Server::CREATABLE, 'verify_resend' ),
			'/verify/cancel' => array( WP_REST_Server::CREATABLE, 'verify_cancel' ),
			// Back from a payment service: the single use return key opens the booking once.
			'/return'        => array( WP_REST_Server::CREATABLE, 'back_from_payment' ),
		) as $path => $route ) {
			register_rest_route(
				self::NAMESPACE,
				'/public/booking/(?P<id>\d+)' . $path,
				array(
					'methods'             => $route[0],
					'callback'            => array( $this, $route[1] ),
					// Public on purpose: from_link() checks the secret token from the email with hash_equals.
					// Only /return has no token: back_from_payment() checks its own single use key.
					'permission_callback' => '__return_true',
					'args'                => $token,
				)
			);
		}
	}

	/**
	 * What the booking form needs. Filters: service and category (ids), and id lists like cat_in
	 * and svc_in ("1,2") from the form's own settings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function form( WP_REST_Request $request ) {
		global $wpdb;
		$currency = BookingService::currency();
		$general  = Plugin::instance()->settings()->all( 'general' );
		$rules    = BookingRules::all();
		$zone     = AvailabilityLoader::timezone( '' );

		// One fixed query: 0 means "any" for the service and the category.
		// A main category also brings the services of its subcategories.
		$service  = absint( $request->get_param( 'service' ) );
		$category = absint( $request->get_param( 'category' ) );
		$rows     = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT s.id, s.name, s.description, s.photo_id, s.price_cents, s.price_min_cents, s.price_max_cents, s.show_price, s.duration_min, s.capacity, s.place, s.category_id, COALESCE(c.name, \'\') AS category, COALESCE(c.color, \'\') AS color FROM %i s LEFT JOIN %i c ON c.id = s.category_id WHERE s.status = %s AND s.show_online = 1 AND ( %d = 0 OR s.id = %d ) AND ( %d = 0 OR s.category_id = %d OR c.parent_id = %d ) ORDER BY c.sort, c.name, s.sort, s.name',
				Schema::table( 'services' ),
				Schema::table( 'categories' ),
				'active',
				$service,
				$service,
				$category,
				$category,
				$category
			),
			ARRAY_A
		);
		$rows     = \Bookalia\Services\ServiceRepository::on_website( $rows );

		$repo  = new \Bookalia\Staff\StaffRepository();
		$owner = (array) $repo->find( $repo->owner_id() );
		$doing = array_map( 'intval', (array) ( $owner['service_ids'] ?? array() ) );
		/**
		 * Which services can be booked now: the ones the owner does. Add-ons with a team can
		 * answer for everyone.
		 *
		 * @param int[] $doing  Service ids.
		 * @param array $params What was sent, cleaned.
		 */
		$doing = array_map( 'intval', (array) apply_filters( 'bookalia_bookable_services', $doing, \Bookalia\Support\HookInput::clean( $request->get_params() ) ) );

		$extras_on = Plugin::instance()->modules()->is_enabled( 'service_extras' );
		$extras    = array();
		$ex_links  = array();
		if ( $extras_on ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, description, price_cents, duration_min, min_qty, max_qty FROM %i WHERE status = %s ORDER BY sort, name', Schema::table( 'service_extras' ), 'active' ), ARRAY_A ) as $x ) {
				$extras[] = array(
					'id'           => (int) $x['id'],
					'name'         => Multilingual::row( 'service_extras', (int) $x['id'], 'name', (string) $x['name'] ),
					'description'  => wp_strip_all_tags( Multilingual::row( 'service_extras', (int) $x['id'], 'description', (string) $x['description'] ) ),
					'price_cents'  => (int) $x['price_cents'],
					'duration_min' => (int) $x['duration_min'],
					'min_qty'      => max( 1, (int) $x['min_qty'] ),
					'max_qty'      => max( 1, (int) $x['max_qty'] ),
				);
			}
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT service_id, extra_id FROM %i', Schema::table( 'service_extra_services' ) ), ARRAY_A ) as $l ) {
				$ex_links[ (int) $l['service_id'] ][] = (int) $l['extra_id'];
			}
		}

		$services = array();
		foreach ( $rows as $s ) {
			$id = (int) $s['id'];
			if ( ! in_array( $id, $doing, true ) ) {
				continue; // Nobody does it.
			}
			$services[] = array(
				'id'           => $id,
				'name'         => Multilingual::row( 'services', $id, 'name', (string) $s['name'] ),
				'description'  => wp_strip_all_tags( Multilingual::row( 'services', $id, 'description', (string) $s['description'] ) ),
				'photo_url'    => (int) $s['photo_id'] ? (string) wp_get_attachment_image_url( (int) $s['photo_id'], 'medium' ) : '',
				'category_id'  => (int) $s['category_id'],
				'category'     => Multilingual::row( 'categories', (int) $s['category_id'], 'name', (string) $s['category'] ),
				'color'        => (string) $s['color'],
				'duration_min' => (int) $s['duration_min'],
				'capacity'     => max( 1, (int) $s['capacity'] ),
				'price_cents'  => (int) $s['show_price'] ? (int) $s['price_cents'] : null,
				// "From $70 to $150", shown instead of the price when set.
				'price_range'  => (int) $s['show_price'] ? \Bookalia\Services\PriceRange::text( (int) $s['price_min_cents'], (int) $s['price_max_cents'], BookingService::currency() ) : '',
				'extra_ids'    => $ex_links[ $id ] ?? array(),
				'place'        => \Bookalia\Services\Places::clean( $s['place'] ?? '' ),
			);
		}
		$response = self::item_response(
			array(
				'business'   => '' !== (string) $general['business_name'] ? Multilingual::t( 'business name', (string) $general['business_name'] ) : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'currency'   => $currency,
				'symbol'     => Money::symbol( $currency ),
				'decimals'   => Money::decimals( $currency ),
				'timezone'   => $zone->getName(),
				'today'      => ( new DateTimeImmutable( 'now', $zone ) )->format( 'Y-m-d' ),
				'latest'     => ( new DateTimeImmutable( 'now', $zone ) )->modify( '+' . AvailabilityLoader::max_days_ahead() . ' days' )->format( 'Y-m-d' ),
				'week_start' => (string) $general['week_start'],
				'policy'     => array(
					'accept'       => (bool) $rules['accept_policy'],
					'text'         => Multilingual::t( 'policy text', (string) $rules['policy_text'] ),
					'cancel_hours' => (int) $rules['cancel_hours'],
				),
				'privacy'    => \Bookalia\Customers\PrivacySettings::for_front(),
				'form'       => FormSettings::for_form(),
				'fields'     => array_map( array( self::class, 'translate_field' ), ( new \Bookalia\Bookings\FormFields() )->all( true ) ),
				// Rows of columns for the questions; questions not asked here are skipped by the form.
				'layout'     => ( new \Bookalia\Bookings\FormFields() )->layout(),
				// True when an add-on changes the total (fees, discounts, tax): the form then asks public/quote.
				'quote'      => has_filter( 'bookalia_booking_totals' ),
				'payments'   => array(
					'methods' => PaymentSettings::methods(),
					'note'    => Multilingual::t( 'pay at the shop note', (string) PaymentSettings::all()['shop_note'] ),
				),
				'services'   => $services,
				'categories' => self::form_categories( $services ),
				'extras'     => $extras,
			)
		);
		/**
		 * Filter what the booking form gets. An add-on adds other lengths and repeat options.
		 *
		 * @param array $data Form data.
		 */
		$data = (array) apply_filters( 'bookalia_public_form', $response->get_data() );
		// The form's own filters (a page builder or [bookalia_form] only_* lists) come last.
		// Every "*_in" id list the form sent (add-ons narrow by their own lists).
		$want = array();
		foreach ( (array) $request->get_params() as $name => $value ) {
			if ( is_string( $name ) && preg_match( '/^[a-z]{1,20}_in$/', $name ) ) {
				$want[ $name ] = (string) preg_replace( '/[^0-9,]/', '', self::str( $value ) );
			}
		}
		$data = \Bookalia\Front\FormOptions::narrow( $data, $want );
		$response->set_data( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Categories the form can filter by: the ones with services and the main categories above them,
	 * in the owner's order. parent_id 0 means a main category.
	 *
	 * @param array $services Services on the form.
	 * @return array<int, array{id: int, name: string, description: string, parent_id: int, color: string}>
	 */
	private static function form_categories( array $services ): array {
		global $wpdb;
		$used = array_filter( array_unique( array_map( 'intval', wp_list_pluck( $services, 'category_id' ) ) ) );
		if ( ! $used ) {
			return array();
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, parent_id, name, description, color FROM %i ORDER BY sort, name, id', Schema::table( 'categories' ) ), ARRAY_A );
		$keep = array();
		foreach ( $rows as $row ) {
			if ( in_array( (int) $row['id'], $used, true ) ) {
				$keep[ (int) $row['id'] ]        = true;
				$keep[ (int) $row['parent_id'] ] = true;
			}
		}
		$ids = array_map( 'intval', wp_list_pluck( $rows, 'id' ) );
		$out = array();
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			if ( empty( $keep[ $id ] ) ) {
				continue;
			}
			$parent = (int) $row['parent_id'];
			$out[]  = array(
				'id'          => $id,
				'name'        => Multilingual::row( 'categories', $id, 'name', (string) $row['name'] ),
				'description' => wp_strip_all_tags( Multilingual::row( 'categories', $id, 'description', (string) $row['description'] ) ),
				'parent_id'   => in_array( $parent, $ids, true ) ? $parent : 0,
				'color'       => (string) $row['color'],
			);
		}
		return $out;
	}

	/**
	 * A form question in the visitor's language. Choices keep their saved value, with a label to show.
	 *
	 * @param array $f Question.
	 * @return array
	 */
	public static function translate_field( array $f ): array {
		$f['label']         = Multilingual::row( 'form_fields', (int) $f['id'], 'label', (string) $f['label'] );
		$f['help']          = Multilingual::row( 'form_fields', (int) $f['id'], 'help', (string) $f['help'] );
		$f['option_labels'] = new \stdClass();
		foreach ( (array) $f['options'] as $option ) {
			$label = Multilingual::t( Multilingual::option_key( (int) $f['id'], (string) $option ), (string) $option );
			if ( $label !== $option ) {
				$f['option_labels']->{$option} = $label;
			}
		}
		return $f;
	}

	/**
	 * Book from the website. The form sends a request key: when the visitor's browser gave up
	 * waiting and they press Book again, the same booking comes back instead of a second one.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function book( WP_REST_Request $request ) {
		$key = self::str( $request->get_param( 'request_key' ) );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $key ) ) {
			return $this->book_once( $request );
		}
		$name = 'bookalia_req_' . md5( $key );
		$seen = get_transient( $name );
		if ( is_array( $seen ) && ! empty( $seen['done'] ) ) {
			return new WP_REST_Response( $seen['data'], (int) $seen['status'] );
		}
		if ( is_array( $seen ) ) {
			return new WP_Error( 'bookalia_saving', sprintf( /* translators: %s: business word, like service or client. */ __( 'We are still saving this %s. Wait a moment, then try again.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 409 ) );
		}
		set_transient( $name, array( 'done' => false ), 2 * MINUTE_IN_SECONDS );
		$res = $this->book_once( $request );
		if ( is_wp_error( $res ) ) {
			delete_transient( $name );
			return $res;
		}
		$res = rest_ensure_response( $res );
		if ( $res->get_status() < 300 ) {
			set_transient(
				$name,
				array(
					'done'   => true,
					'data'   => $res->get_data(),
					'status' => $res->get_status(),
				),
				HOUR_IN_SECONDS
			);
		} else {
			delete_transient( $name );
		}
		return $res;
	}

	/**
	 * Make the booking.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	private function book_once( WP_REST_Request $request ) {
		$p                 = $request->get_params();
		$hook_p            = \Bookalia\Support\HookInput::clean( $p );
		self::$typed_email = strtolower( trim( sanitize_email( self::str( $p['email'] ?? '' ) ) ) );
		self::$typed_phone = \Bookalia\Customers\CustomerValidator::phone_key( self::str( $p['phone'] ?? '' ) );
		self::$typed_name  = trim( \Bookalia\Support\HookInput::text( $p['first_name'] ?? '' ) . ' ' . \Bookalia\Support\HookInput::text( $p['last_name'] ?? '' ) );
		// A hidden field people never fill in. Bots often do.
		if ( ! empty( $p['website'] ) ) {
			return self::invalid( array( 'form' => sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not take this %s. Try again.', 'bookalia' ), bookalia_term( 'booking' ) ) ) );
		}
		$stop = self::check( 'book', $p );
		if ( $stop ) {
			return $stop;
		}
		if ( ! self::throttle( 'book', self::MAX_BOOKINGS_PER_HOUR ) ) {
			return new WP_Error( 'bookalia_too_many', bookalia_text( 'errors.too_many_bookings', __( 'Too many bookings from here in the last hour. Try again later or call us.', 'bookalia' ) ), array( 'status' => 429 ) );
		}
		$rules = BookingRules::all();
		if ( ! empty( $rules['accept_policy'] ) && ! rest_sanitize_boolean( $p['consent'] ?? false ) ) {
			return self::invalid( array( 'consent' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Please agree to the %s policy', 'bookalia' ), bookalia_term( 'booking' ) ) ) );
		}
		$privacy_box = \Bookalia\Customers\PrivacySettings::for_front()['box'];
		if ( $privacy_box && ! rest_sanitize_boolean( $p['privacy'] ?? false ) ) {
			return self::invalid( array( 'privacy' => __( 'Please agree to the privacy policy', 'bookalia' ) ) );
		}
		$email = sanitize_email( self::str( $p['email'] ?? '' ) );
		if ( '' === $email || ! is_email( $email ) ) {
			return self::invalid( array( 'email' => __( 'Add a valid email. Your confirmation goes there.', 'bookalia' ) ) );
		}
		$method = sanitize_key( self::str( $p['pay_method'] ?? 'shop' ) );
		if ( ! in_array( $method, wp_list_pluck( PaymentSettings::methods(), 'key' ), true ) ) {
			return self::invalid( array( 'pay_method' => __( 'Pick a way to pay from the list.', 'bookalia' ) ) );
		}
		$online = 'shop' !== $method;
		if ( \Bookalia\Options\WebsitePrefs::get( 'phone_check' ) && strlen( Validator::digits( self::str( $p['phone'] ?? '' ) ) ) < \Bookalia\Customers\CustomerValidator::MIN_PHONE_DIGITS ) {
			return self::invalid( array( 'phone' => __( 'Add a valid mobile number.', 'bookalia' ) ) );
		}
		$guest = \Bookalia\Customers\WebsiteBooking::before( $p );
		if ( is_wp_error( $guest ) ) {
			return $guest;
		}
		// Booking rules: a guest confirms their email before the booking is final.
		$check                 = \Bookalia\Bookings\EmailCheck::needed( $p, $guest );
		$target                = $online ? 'pending' : \Bookalia\Options\BookingDefaults::website_status( true, absint( $p['service_id'] ?? 0 ) );
		list( $answers, $bad ) = ( new \Bookalia\Bookings\FormFields() )->answers(
			$p['answers'] ?? array(),
			array(
				'service_id' => absint( $p['service_id'] ?? 0 ),
				'params'     => $hook_p,
			)
		);
		if ( $bad ) {
			return self::invalid( $bad );
		}

		$service         = new BookingService();
		$service->public = true;
		$result          = $service->create(
			self::keep_email_wait(
			/**
			 * What goes into a new booking. An add-on adds gift card and package choices.
			 *
			 * @param array  $in     Booking input for BookingService::create().
			 * @param array  $params What was sent.
			 * @param string $from   website or admin.
			 */
				(array) apply_filters(
					'bookalia_booking_request',
					array(
						'new_customer'  => array(
							'first_name'   => \Bookalia\Support\HookInput::text( $p['first_name'] ?? '' ),
							'last_name'    => \Bookalia\Support\HookInput::text( $p['last_name'] ?? '' ),
							'email'        => $email,
							'phone_code'   => \Bookalia\Support\HookInput::text( $p['phone_code'] ?? '' ),
							'phone'        => \Bookalia\Support\HookInput::text( $p['phone'] ?? '' ),
							'marketing_ok' => rest_sanitize_boolean( $p['news'] ?? false ),
						),
						'service_id'    => absint( $p['service_id'] ?? 0 ),
						'extras'        => \Bookalia\Support\HookInput::ints( $p['extras'] ?? array() ),
						'date'          => \Bookalia\Support\HookInput::text( $p['date'] ?? '' ),
						'time'          => \Bookalia\Support\HookInput::text( $p['time'] ?? '' ),
						'status'        => $check ? \Bookalia\Bookings\EmailCheck::STATUS : $target,
						'customer_note' => mb_substr( \Bookalia\Support\HookInput::textarea( $p['note'] ?? '' ), 0, 2000 ),
						'pay'           => $online ? 'unpaid' : 'venue',
						'source'        => 'website',
						// "Only when they ask": the guest ticked "Make an account".
						'make_account'  => ! is_user_logged_in() && rest_sanitize_boolean( $p['make_account'] ?? false ),
						'silent'        => $online || $check,
						'answers'       => $answers,
						'address'       => \Bookalia\Support\HookInput::textarea( $p['address'] ?? '' ),
					),
					$hook_p,
					'website'
				),
				$check,
				$target
			)
		);
		if ( is_wp_error( $result ) ) {
			\Bookalia\Customers\AutoAccount::$quiet = false;
			return $result;
		}
		// Keep a record of what the customer agreed to, with the time.
		( new \Bookalia\Bookings\BookingRepository() )->log(
			(int) $result['id'],
			'consent',
			array(
				'policy'  => ! empty( $rules['accept_policy'] ),
				'privacy' => $privacy_box,
				'offers'  => rest_sanitize_boolean( $p['news'] ?? false ),
			)
		);
		$signed_in = \Bookalia\Customers\WebsiteBooking::after( (array) $result, $guest );
		// Read it again: add-ons may have paid part of it (for example with a gift card).
		$result = (array) ( new \Bookalia\Bookings\BookingRepository() )->find( (int) $result['id'] );
		if ( $check && \Bookalia\Bookings\EmailCheck::STATUS === (string) $result['status'] ) {
			// Email first, then the payment (if any) once the email is confirmed.
			\Bookalia\Bookings\EmailCheck::start( (int) $result['id'], $target, $method, strtolower( (string) $result['email'] ) === self::$typed_email, self::$typed_name );
			return self::item_response( $this->public_view( $result, ( new BookingLink() )->token( (int) $result['id'] ) ), 201 );
		}
		$due = (int) $result['total_cents'] - (int) $result['paid_cents'];
		if ( $online && $due <= 0 ) {
			// Nothing left to pay online.
			Checkout::settle( (int) $result['id'] );
			$result = (array) ( new \Bookalia\Bookings\BookingRepository() )->find( (int) $result['id'] );
		}
		$view = $this->public_view( $result, ( new BookingLink() )->token( (int) $result['id'] ) );
		if ( $signed_in ) {
			$view['signed_in'] = true;
		}
		/**
		 * Whether to open the payment company's own page now. An add-on turns this off for a
		 * booking made in its website chat, where the payment opens inside the chat instead.
		 *
		 * @param bool   $start  Open the checkout page.
		 * @param array  $result The booking.
		 * @param string $method Way to pay.
		 * @param array  $p      What was sent.
		 */
		if ( $online && $due > 0 && apply_filters( 'bookalia_public_checkout_start', true, $result, $method, $hook_p ) ) {
			$url = Checkout::start( $result, $method, false, true );
			if ( is_wp_error( $url ) ) {
				// Keep the time: they can pay again from the booking page or at the shop.
				$view['pay_error'] = $url->get_error_message();
			} else {
				$view['checkout_url'] = $url;
				$card                 = \Bookalia\Payments\CardPage::config_for_url( $url );
				if ( $card ) {
					$view['card'] = $card; // The form shows the card form in place.
				}
			}
		}
		/**
		 * What the website form gets back after booking. An add-on sends people to Stripe
		 * here to save a card when the booking needs one.
		 *
		 * @param array  $view   Public view of the booking.
		 * @param array  $result The booking.
		 * @param string $method Way to pay.
		 * @param array  $p      What was sent.
		 */
		$view = (array) apply_filters( 'bookalia_public_booked', $view, $result, $method, $hook_p );
		return self::item_response( $view, 201 );
	}

	/**
	 * What the booking would cost, with the lines add-ons add (fees, discounts, tax).
	 * Problems with a typed code come back in `errors`, so the form can show them by the field.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function quote( WP_REST_Request $request ) {
		if ( ! self::throttle( 'quote', 300 ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many tries from here. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$p      = $request->get_params();
		$hook_p = \Bookalia\Support\HookInput::clean( $p );
		$stop   = self::check( 'quote', (array) $p );
		if ( $stop ) {
			return $stop;
		}
		$service         = new BookingService();
		$service->public = true;
		$quote           = $service->quote(
			array(
				'service_id' => absint( $p['service_id'] ?? 0 ),
				'extras'     => \Bookalia\Support\HookInput::ints( $p['extras'] ?? array() ),
				'date'       => \Bookalia\Support\HookInput::text( $p['date'] ?? '' ),
				'time'       => \Bookalia\Support\HookInput::text( $p['time'] ?? '' ),
				'email'      => sanitize_email( \Bookalia\Support\HookInput::text( $p['email'] ?? '' ) ),
				'in'         => $hook_p,
			)
		);
		if ( is_wp_error( $quote ) ) {
			return $quote;
		}
		/**
		 * What is taken online when they book. An add-on sets a deposit here.
		 *
		 * @param int   $due   The total.
		 * @param array $quote The quote.
		 * @param array $p     What was sent.
		 */
		$quote['due_now_cents'] = max( 0, min( (int) $quote['total_cents'], (int) apply_filters( 'bookalia_quote_due_now', (int) $quote['total_cents'], $quote, $hook_p ) ) );
		/**
		 * Add facts the booking form needs to the quote, like a deposit the customer can skip.
		 *
		 * @param array $quote The quote.
		 * @param array $p     What was sent.
		 */
		$quote = (array) apply_filters( 'bookalia_public_quote', $quote, $hook_p );
		foreach ( $quote['lines'] as $i => $line ) {
			unset( $quote['lines'][ $i ]['meta'] ); // Only for the server.
		}
		$response = self::item_response( $quote );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * A booking from its private link.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function show( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		return is_wp_error( $booking ) ? $booking : self::item_response( $this->public_view( $booking, self::str( $request['token'] ) ) );
	}

	/**
	 * Free times to move a booking to. Its own time counts as free.
	 *
	 * @param WP_REST_Request $request Request with from and to.
	 * @return WP_REST_Response|WP_Error
	 */
	public function times( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$extras = array();
		foreach ( $booking['extras'] as $x ) {
			$extras[ $x['id'] ] = $x['qty'];
		}
		$zone  = AvailabilityLoader::timezone( (string) $booking['timezone'] );
		$today = ( new DateTimeImmutable( 'now', $zone ) )->format( 'Y-m-d' );
		$args  = array(
			'service' => (int) $booking['service_id'],
			'from'    => self::str( $request->get_param( 'from' ) ),
			'to'      => self::str( $request->get_param( 'to' ) ),
			'extras'  => $extras,
		);
		/** This filter is documented in src/Bookings/BookingService.php */
		$args = (array) apply_filters( 'bookalia_slot_args', $args, array(), $booking );
		$req  = AvailabilityRequest::from_args( $args, $today );
		if ( ! $req->ok() ) {
			return self::invalid( $req->errors );
		}
		$loader = AvailabilityLoader::make();
		$loader->for_booking( $booking, $req->service );
		$loaded = $loader->load( $req );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $input, $query ) = $loaded;
		$slots                 = $loader->engine()->find( $input, $query );
		$response              = self::item_response( AvailabilityController::shape( $req, $loader->location_id, $input->location->timezone, $query->length_min( $input->service ), $slots ) );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Move a booking from its private link, inside the free change time.
	 *
	 * @param WP_REST_Request $request Request with date and time.
	 * @return WP_REST_Response|WP_Error
	 */
	public function move( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$late = $this->too_late( $booking );
		if ( $late ) {
			return $late;
		}
		if ( ! FormSettings::customers_can( 'move' ) ) {
			return self::not_online( sprintf( /* translators: %s: business word, like service or client. */ __( 'Moving %s online is turned off. Please call us.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) );
		}
		if ( self::sign_in_needed( $booking ) ) {
			return self::sign_in_error();
		}
		$stop = self::change( $booking, 'move', $request );
		if ( $stop ) {
			return $stop;
		}
		$service         = new BookingService();
		$service->public = true;
		$moved           = $service->move( (int) $booking['id'], self::str( $request->get_param( 'date' ) ), self::str( $request->get_param( 'time' ) ) );
		return is_wp_error( $moved ) ? $moved : self::item_response( $this->public_view( $moved, self::str( $request['token'] ) ) );
	}

	/**
	 * Cancel a booking from its private link, inside the free change time.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function cancel( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		if ( 'cancelled' === $booking['status'] ) {
			return self::item_response( $this->public_view( $booking, self::str( $request['token'] ) ) );
		}
		$late = $this->too_late( $booking );
		if ( $late ) {
			return $late;
		}
		if ( ! FormSettings::customers_can( 'cancel' ) ) {
			return self::not_online( sprintf( /* translators: %s: business word, like service or client. */ __( 'Cancelling %s online is turned off. Please call us.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) );
		}
		if ( self::sign_in_needed( $booking ) ) {
			return self::sign_in_error();
		}
		$stop = self::change( $booking, 'cancel', $request );
		if ( $stop ) {
			return $stop;
		}
		$changed = ( new BookingService() )->set_status( array( (int) $booking['id'] ), 'cancelled' );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		/**
		 * Why the customer cancelled, saved in the history. An add-on saves its own reasons
		 * and returns an empty array here.
		 *
		 * @param array           $reason  Reason and note, or an empty array.
		 * @param array           $booking Booking row.
		 * @param array           $params  What was sent, cleaned (never the link token).
		 */
		$reason = (array) apply_filters( 'bookalia_cancel_reason', self::cancel_reason( $request ), $booking, self::change_params( $request ) );
		if ( $reason ) {
			( new BookingRepository() )->log( (int) $booking['id'], 'reason', $reason );
		}
		return self::item_response( $this->public_view( (array) ( new BookingRepository() )->find( (int) $booking['id'] ), self::str( $request['token'] ) ) );
	}

	/**
	 * The owner turned this off for customers.
	 *
	 * @param string $message Message.
	 * @return WP_Error
	 */
	private static function not_online( string $message ): WP_Error {
		return new WP_Error( 'bookalia_not_online', $message, array( 'status' => 403 ) );
	}

	/**
	 * Why the customer cancelled: one of the reasons on the form and an optional note.
	 *
	 * @param WP_REST_Request $request Request with reason and note.
	 * @return array{reason: string, note: string}|array{}
	 */
	public static function cancel_reason( WP_REST_Request $request ): array {
		$reason = sanitize_key( self::str( $request->get_param( 'reason' ) ) );
		$note   = mb_substr( sanitize_textarea_field( self::str( $request->get_param( 'note' ) ) ), 0, 300 );
		if ( ! in_array( $reason, array( 'plans', 'unwell', 'mistake', 'other' ), true ) ) {
			$reason = '' !== $note ? 'other' : '';
		}
		return '' === $reason ? array() : array(
			'reason' => $reason,
			'note'   => $note,
		);
	}

	/**
	 * Pay a booking online (again), from its private link.
	 *
	 * @param WP_REST_Request $request Request with method.
	 * @return WP_REST_Response|WP_Error
	 */
	public function pay( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		if ( in_array( $booking['status'], \Bookalia\Bookings\Statuses::ALWAYS_FREE, true ) ) {
			return new WP_Error( 'bookalia_cancelled', sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s is cancelled.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 409 ) );
		}
		if ( \Bookalia\Bookings\EmailCheck::STATUS === $booking['status'] ) {
			return new WP_Error( 'bookalia_email_check', __( 'Confirm your email first. Then you can pay.', 'bookalia' ), array( 'status' => 409 ) );
		}
		$url = Checkout::start( $booking, sanitize_key( self::str( $request->get_param( 'method' ) ) ) );
		if ( is_wp_error( $url ) ) {
			return $url;
		}
		$card = \Bookalia\Payments\CardPage::config_for_url( $url );
		return self::item_response(
			$card ? array(
				'checkout_url' => $url,
				'card'         => $card,
			) : array( 'checkout_url' => $url )
		);
	}

	/**
	 * A guest confirms their email with the 6 digit code or the key from the email link.
	 * The private link token is the proof that this is their booking; tries are limited.
	 *
	 * @param WP_REST_Request $request Request with token, and code or key.
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$done = \Bookalia\Bookings\EmailCheck::verify(
			(int) $booking['id'],
			sanitize_text_field( self::str( $request->get_param( 'code' ) ) ),
			sanitize_text_field( self::str( $request->get_param( 'key' ) ) )
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$view = $this->public_view( (array) $done['booking'], self::str( $request['token'] ) );
		foreach ( array( 'checkout_url', 'card', 'pay_error' ) as $k ) {
			if ( isset( $done[ $k ] ) ) {
				$view[ $k ] = $done[ $k ];
			}
		}
		if ( ! empty( $done['already'] ) ) {
			// Opened again: only show it. The steps after booking ran once, when the code was right.
			return self::item_response( $view );
		}
		$method = (string) ( $done['method'] ?? 'shop' );
		/** This filter is documented in src/Rest/PublicBookingController.php */
		$view = (array) apply_filters(
			'bookalia_public_booked',
			$view,
			(array) $done['booking'],
			$method,
			array(
				'email_confirmed' => true,
				// The booking's own choices, never made up: add-ons decide from these.
				'service_id'      => (int) ( $done['booking']['service_id'] ?? 0 ),
				'pay_method'      => '' !== $method ? $method : 'shop',
			)
		);
		return self::item_response( $view );
	}

	/**
	 * Send the email check code again (at most once a minute, five times in all).
	 *
	 * @param WP_REST_Request $request Request with token.
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify_resend( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		if ( \Bookalia\Bookings\EmailCheck::STATUS !== $booking['status'] ) {
			return self::item_response( $this->public_view( $booking, self::str( $request['token'] ) ) );
		}
		$sent = \Bookalia\Bookings\EmailCheck::send( (int) $booking['id'] );
		if ( is_wp_error( $sent ) ) {
			return $sent;
		}
		( new \Bookalia\Bookings\BookingRepository() )->log( (int) $booking['id'], 'email_check_sent', array( 'again' => true ) );
		return self::item_response( $this->public_view( $booking, self::str( $request['token'] ) ) );
	}

	/**
	 * The guest typed a wrong email: let this waiting booking go, so they can book again.
	 *
	 * @param WP_REST_Request $request Request with token.
	 * @return WP_REST_Response|WP_Error
	 */
	public function verify_cancel( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		return self::item_response( array( 'ok' => \Bookalia\Bookings\EmailCheck::cancel( (int) $booking['id'] ) ) );
	}

	/**
	 * Back from Stripe or PayPal: check the payment with them and confirm the booking.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function paid( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$done = Checkout::confirm( (int) $booking['id'] );
		return is_wp_error( $done ) ? $done : self::item_response( $this->public_view( $done, self::str( $request['token'] ) ) );
	}

	/**
	 * Back from Stripe or PayPal without paying: the held time is let go, so others can book
	 * it. The booking stays, and paying again checks the time is still free.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function unpaid( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		Checkout::end_hold( (int) $booking['id'] );
		return self::item_response( array( 'ok' => true ) );
	}

	/**
	 * The calendar file for a booking.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function ics( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		$response = new WP_REST_Response( Ics::for_booking( $booking ), 200 );
		$response->header( 'Content-Type', 'text/calendar; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="booking-' . sanitize_file_name( (string) $booking['code'] ) . '.ics"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * The invoice for a booking, as a PDF.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function invoice( WP_REST_Request $request ) {
		$booking = $this->from_link( $request );
		if ( is_wp_error( $booking ) ) {
			return $booking;
		}
		if ( ! FormSettings::customers_can( 'invoices' ) ) {
			return self::not_online( __( 'Invoices are not available online. Please ask us for one.', 'bookalia' ) );
		}
		// The invoice follows the same rule as the booking page: someone who did not type this
		// customer's email does not see their full name, email or mobile.
		$seen                = self::private_parts(
			array(
				'customer' => (string) ( $booking['customer'] ?? '' ),
				'email'    => (string) ( $booking['email'] ?? '' ),
				'slip'     => array( 'phone' => (string) ( $booking['phone'] ?? '' ) ),
			),
			$booking
		);
		$booking['customer'] = $seen['customer'];
		if ( ! empty( $seen['email_masked'] ) ) {
			$booking['email']  = $seen['email'];
			$booking['phone']  = $seen['slip']['phone'];
			$booking['masked'] = true;
		}
		$slip = Slip::data( $booking, ( new BookingLink() )->url( 'confirmed', (int) $booking['id'], self::str( $request['token'] ) ) );
		$pdf  = Invoice::pdf( $booking, $slip );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		$response = new WP_REST_Response( $pdf, 200 );
		$response->header( 'Content-Type', 'application/pdf' );
		$response->header( 'Content-Disposition', 'attachment; filename="' . sanitize_file_name( strtolower( $slip['invoice'] ) ) . '.pdf"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * The booking a private link opens, or an error.
	 *
	 * @param WP_REST_Request $request Request with id and token.
	 * @return array|WP_Error
	 */
	private function from_link( WP_REST_Request $request ) {
		// Opened from a link: nothing was typed in this request.
		self::$typed_email = '';
		self::$typed_phone = '';
		self::$typed_name  = '';
		if ( ! self::throttle( 'link', self::MAX_LINK_TRIES, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$id    = (int) $request['id'];
		$token = self::link_token( $request );
		// Every handler after this one reads the token from the request.
		$request->set_param( 'token', $token );
		$links = new BookingLink();
		$ok    = $links->verify( $id, $token );
		if ( ! $ok && $links->verify( $id, $token, false ) && self::own_booking( $id ) ) {
			// An old booking's link ran out, but the signed in customer it belongs to may still
			// open it from their account (for example its invoice).
			$ok = true;
		}
		if ( ! $ok ) {
			return new WP_Error( 'bookalia_bad_link', bookalia_text( 'errors.bad_link', __( 'This link does not work. Use the latest link from your email.', 'bookalia' ) ), array( 'status' => 403 ) );
		}
		$booking = ( new BookingRepository() )->find( $id );
		return $booking ? $booking : new WP_Error( 'bookalia_bad_link', bookalia_text( 'errors.bad_link', __( 'This link does not work. Use the latest link from your email.', 'bookalia' ) ), array( 'status' => 403 ) );
	}

	/**
	 * The link token of a request: the X-Bookalia-Token header, or the "token" value (links in
	 * emails already sent).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return string
	 */
	public static function link_token( WP_REST_Request $request ): string {
		$header = $request->get_header( 'X-Bookalia-Token' );
		$token  = is_string( $header ) && '' !== $header ? $header : $request->get_param( 'token' );
		return is_string( $token ) ? sanitize_text_field( $token ) : '';
	}

	/**
	 * Whether the signed in customer (with a valid REST nonce) owns this booking.
	 *
	 * @param int $id Booking id.
	 * @return bool
	 */
	private static function own_booking( int $id ): bool {
		$user = wp_get_current_user();
		if ( ! $user->exists() || ! CustomerAuth::may_sign_in( $user ) ) {
			return false;
		}
		$mine    = ( new CustomerRepository() )->id_for_user( (int) $user->ID );
		$booking = $mine ? ( new BookingRepository() )->find( $id ) : null;
		return $booking && (int) $booking['customer_id'] === (int) $mine;
	}

	/**
	 * Back from Stripe, PayPal or another payment service. The address held a single use return
	 * key, not the link token. The key opens the booking once; the answer holds the token for the
	 * page's next steps (check the payment, pay again, move or cancel).
	 *
	 * @param WP_REST_Request $request Request with id and key.
	 * @return WP_REST_Response|WP_Error
	 */
	public function back_from_payment( WP_REST_Request $request ) {
		self::$typed_email = '';
		self::$typed_phone = '';
		self::$typed_name  = '';
		if ( ! self::throttle( 'link', self::MAX_LINK_TRIES, 10 * MINUTE_IN_SECONDS ) ) {
			return new WP_Error( 'bookalia_too_many', __( 'Too many tries. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		$id      = (int) $request['id'];
		$key     = $request->get_param( 'key' );
		$booking = is_string( $key ) && ReturnKey::take( $key, $id ) ? ( new BookingRepository() )->find( $id ) : null;
		if ( ! $booking ) {
			return new WP_Error( 'bookalia_bad_link', bookalia_text( 'errors.bad_link', __( 'This link does not work. Use the latest link from your email.', 'bookalia' ) ), array( 'status' => 403 ) );
		}
		return self::item_response( $this->public_view( $booking, ( new BookingLink() )->token( $id ) ) );
	}

	/**
	 * An error when the free change time has passed, else null.
	 *
	 * @param array $booking Booking.
	 * @return WP_Error|null
	 */
	private function too_late( array $booking ): ?WP_Error {
		if ( ! self::can_change( $booking ) ) {
			return new WP_Error( 'bookalia_too_late', bookalia_text( 'errors.too_late_change', __( 'It is too late to change this booking online. Please call us.', 'bookalia' ) ), array( 'status' => 409 ) );
		}
		return null;
	}

	/**
	 * Whether the customer can still move or cancel online.
	 *
	 * @param array $booking Booking.
	 * @return bool
	 */
	public static function can_change( array $booking ): bool {
		if ( in_array( $booking['status'], array_merge( Statuses::free(), array( 'completed', 'no_show' ) ), true ) ) {
			return false;
		}
		$hours = (int) BookingRules::get( 'cancel_hours' );
		return ( new DateTimeImmutable( (string) $booking['start'] ) )->getTimestamp() - $hours * HOUR_IN_SECONDS > time();
	}

	/**
	 * Whether this person must sign in before moving or cancelling (Settings, Customer
	 * login: booking links need sign in). The booking's own customer and the team can.
	 *
	 * @param array $booking Booking.
	 * @return bool
	 */
	public static function sign_in_needed( array $booking ): bool {
		if ( LoginSettings::open_links() ) {
			return false;
		}
		$user_id = get_current_user_id();
		if ( ! $user_id ) {
			return true;
		}
		if ( current_user_can( \Bookalia\Core\Capabilities::cap( 'bookings', 'edit' ) ) ) {
			return false;
		}
		$mine = ( new CustomerRepository() )->id_for_user( $user_id );
		return ! $mine || (int) ( $booking['customer_id'] ?? 0 ) !== $mine;
	}

	/**
	 * The error when the booking links need a signed in customer.
	 *
	 * @return WP_Error
	 */
	private static function sign_in_error(): WP_Error {
		return new WP_Error( 'bookalia_sign_in_first', bookalia_text( 'errors.sign_in_to_change', __( 'Please sign in to change this booking.', 'bookalia' ) ), array( 'status' => 401 ) );
	}

	/**
	 * What the customer may see of a booking.
	 *
	 * @param array  $b     Booking.
	 * @param string $token The link token, for the links.
	 * @return array
	 */
	private function public_view( array $b, string $token ): array {
		/**
		 * Filter what a booking page (private link or portal) shows. An add-on adds the
		 * other visits of a repeat booking and the reasons to pick from.
		 *
		 * @param array $view    The view.
		 * @param array $booking The booking.
		 */
		$view = $this->view_of( $b, $token );
		if ( \Bookalia\Bookings\EmailCheck::STATUS === (string) $b['status'] ) {
			$view['email_check'] = \Bookalia\Bookings\EmailCheck::info( (int) $b['id'] );
			$view['can_move']    = false;
		}
		return self::private_parts( (array) apply_filters( 'bookalia_public_booking_view', $view, $b ), $b );
	}

	/**
	 * When the email must be confirmed first, the booking always waits for it, whatever an add-on
	 * set. A status an add-on wanted (like waiting for a card) becomes the one used after the email
	 * is confirmed, so no account, sign in or payment step starts before that.
	 *
	 * @param array  $req    Booking input after add-ons.
	 * @param bool   $check  Whether the email is checked first.
	 * @param string $target Status after the check; changed to the add-on's choice.
	 * @return array
	 */
	private static function keep_email_wait( array $req, bool $check, string &$target ): array {
		if ( ! $check ) {
			return $req;
		}
		$wanted = (string) ( $req['status'] ?? '' );
		if ( '' !== $wanted && \Bookalia\Bookings\EmailCheck::STATUS !== $wanted && \Bookalia\Bookings\Statuses::exists( $wanted ) ) {
			$target = $wanted;
		}
		$req['status'] = \Bookalia\Bookings\EmailCheck::STATUS;
		$req['silent'] = true;
		return $req;
	}

	/**
	 * Hide the customer's email and mobile from someone who did not type them. A guest who books
	 * with a mobile (or email) that belongs to an existing customer gets that customer's booking,
	 * and must never see the rest of that customer's details. A signed in customer looking at
	 * their own booking, and a guest who typed exactly that email or mobile, see them in full.
	 *
	 * @param array $view The view.
	 * @param array $b    The booking.
	 * @return array
	 */
	private static function private_parts( array $view, array $b ): array {
		$customer = (int) ( $b['customer_id'] ?? 0 );
		$user     = get_current_user_id();
		if ( $customer && $user && ( new \Bookalia\Customers\CustomerRepository() )->id_for_user( $user ) === $customer ) {
			$view['email_masked'] = false;
			return $view;
		}
		$email      = strtolower( trim( (string) ( $b['email'] ?? '' ) ) );
		$state      = \Bookalia\Bookings\EmailCheck::state( (int) $b['id'] );
		$email_ok   = '' !== $email && ( ( '' !== self::$typed_email && self::$typed_email === $email ) || ! empty( $state['typed_ok'] ) );
		$phone_key  = \Bookalia\Customers\CustomerValidator::phone_key( (string) ( $b['phone'] ?? '' ) );
		$phone_ok   = '' !== $phone_key && self::$typed_phone === $phone_key;
		$masked     = \Bookalia\Customers\Mask::email( (string) ( $b['email'] ?? '' ) );
		$view_email = $email_ok ? (string) ( $b['email'] ?? '' ) : $masked;
		if ( array_key_exists( 'email', $view ) ) {
			$view['email'] = $view_email;
		}
		$view['email_masked'] = ! $email_ok;
		// The saved name is never shown to someone who is not signed in as this customer, so the
		// form can not turn an email or a mobile number into a name. They see the name they typed.
		if ( isset( $view['customer'] ) && is_string( $view['customer'] ) ) {
			$name             = trim( $view['customer'] );
			$typed            = '' !== self::$typed_name ? self::$typed_name : (string) ( $state['name'] ?? '' );
			$hidden           = '' === $name ? '' : mb_substr( $name, 0, 1 ) . \Bookalia\Customers\Mask::DOTS;
			$view['customer'] = $email_ok && '' !== $typed ? $typed : $hidden;
		}
		if ( isset( $view['email_check'] ) && is_array( $view['email_check'] ) ) {
			$view['email_check']['email']  = $view_email;
			$view['email_check']['masked'] = ! $email_ok;
		}
		if ( ! $phone_ok && isset( $view['slip'] ) && is_array( $view['slip'] ) && '' !== (string) ( $view['slip']['phone'] ?? '' ) ) {
			$view['slip']['phone'] = \Bookalia\Customers\Mask::phone( (string) $view['slip']['phone'] );
		}
		return $view;
	}

	/**
	 * Run add-on checks before a website action, like a spam check (an add-on adds
	 * Cloudflare Turnstile). Returns an error to stop, or null.
	 *
	 * @param string $action book, quote, login, code, register or reset.
	 * @param array  $params What was sent.
	 * @return WP_Error|null
	 */
	public static function check( string $action, array $params ): ?WP_Error {
		/**
		 * Stop a website action. Return a WP_Error to stop it.
		 *
		 * @param WP_Error|null $stop   Null to go on.
		 * @param string        $action book, quote, login, code, register or reset.
		 * @param array         $params What was sent, cleaned: never passwords, codes, keys or tokens.
		 */
		$stop = apply_filters( 'bookalia_public_check', null, $action, \Bookalia\Support\HookInput::clean( $params ) );
		return is_wp_error( $stop ) ? $stop : null;
	}

	/**
	 * Run add-on checks before a customer moves or cancels a booking (an add-on asks
	 * for a reason here). Returns an error to stop, or null.
	 *
	 * @param array           $booking The booking.
	 * @param string          $action  move or cancel.
	 * @param WP_REST_Request $request Request.
	 * @return WP_Error|null
	 */
	private static function change( array $booking, string $action, WP_REST_Request $request ): ?WP_Error {
		/**
		 * Before a customer moves or cancels a booking from a link or the portal.
		 * Return a WP_Error to stop it.
		 *
		 * @param WP_Error|null $stop    Null to go on.
		 * @param array         $booking The booking.
		 * @param string        $action  move or cancel.
		 * @param array         $params  What was sent, cleaned: reason, note, date (Y-m-d)
		 *                               and time (H:i). Never the link token.
		 * @param array         $sent    Everything that was sent, cleaned, without the token.
		 */
		$stop = apply_filters( 'bookalia_public_change', null, $booking, $action, self::change_params( $request ), array_diff_key( \Bookalia\Support\HookInput::clean( $request->get_params() ), array_flip( array( 'token', 'key' ) ) ) );
		return is_wp_error( $stop ) ? $stop : null;
	}

	/**
	 * The cleaned values a move or cancel sends, for add-ons.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array{reason: string, note: string, date: string, time: string}
	 */
	private static function change_params( WP_REST_Request $request ): array {
		$text = static function ( $value ): string {
			return is_scalar( $value ) ? (string) $value : '';
		};
		$date = $text( $request->get_param( 'date' ) );
		$time = $text( $request->get_param( 'time' ) );
		return array(
			'reason' => mb_substr( trim( sanitize_text_field( $text( $request->get_param( 'reason' ) ) ) ), 0, 191 ),
			'note'   => mb_substr( trim( sanitize_textarea_field( $text( $request->get_param( 'note' ) ) ) ), 0, 1000 ),
			'date'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			'time'   => preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : '',
		);
	}

	/**
	 * The booking page data before add-ons.
	 *
	 * @param array  $b     Booking.
	 * @param string $token Link token.
	 * @return array
	 */
	private function view_of( array $b, string $token ): array {
		$links = new BookingLink();
		return array(
			'id'           => (int) $b['id'],
			'code'         => (string) $b['code'],
			'status'       => (string) $b['status'],
			'status_label' => Statuses::label( (string) $b['status'] ),
			'date'         => (string) $b['date'],
			'time'         => (string) $b['time'],
			'end_time'     => (string) $b['end_time'],
			'start'        => (string) $b['start'],
			'timezone'     => (string) $b['timezone'],
			'duration_min' => (int) $b['duration_min'],
			'service'      => (string) $b['service'],
			'service_id'   => (int) $b['service_id'],
			'staff'        => (string) $b['staff'],
			'place'        => (string) ( $b['place'] ?? 'business' ),
			'address'      => (string) ( $b['place_address'] ?? '' ),
			'meeting_link' => (string) ( $b['meeting_link'] ?? '' ),
			'where'        => \Bookalia\Services\Places::where( $b ),
			'extras'       => array_map(
				static function ( array $x ): array {
					return array(
						'name'        => $x['name'],
						'qty'         => $x['qty'],
						'price_cents' => $x['price_cents'],
					);
				},
				(array) $b['extras']
			),
			'customer'     => (string) $b['customer'],
			'email'        => (string) $b['email'],
			'total_cents'  => (int) $b['total_cents'],
			'paid_cents'   => (int) $b['paid_cents'],
			'currency'     => (string) $b['currency'],
			'total'        => Money::format( (int) $b['total_cents'], (string) $b['currency'] ),
			'due'          => Money::format( max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] ), (string) $b['currency'] ),
			'can_change'   => self::can_change( $b ),
			'can_move'     => self::can_change( $b ) && FormSettings::customers_can( 'move' ),
			'today'        => ( new DateTimeImmutable( 'now', AvailabilityLoader::timezone( (string) $b['timezone'] ) ) )->format( 'Y-m-d' ),
			'latest'       => ( new DateTimeImmutable( 'now', AvailabilityLoader::timezone( (string) $b['timezone'] ) ) )->modify( '+' . AvailabilityLoader::max_days_ahead() . ' days' )->format( 'Y-m-d' ),
			'week_start'   => (string) ( Plugin::instance()->settings()->all( 'general' )['week_start'] ?? 'monday' ),
			'can_cancel'   => self::can_change( $b ) && FormSettings::customers_can( 'cancel' ),
			'invoices'     => FormSettings::customers_can( 'invoices' ),
			'sign_in'      => self::sign_in_needed( $b ),
			// A website account is made for this guest (now, or once paid), so the form skips its offer.
			'account_auto' => \Bookalia\Customers\AutoAccount::notice( $b ),
			'pay_status'   => (string) $b['pay_status'],
			'paid'         => Money::format( (int) $b['paid_cents'], (string) $b['currency'] ),
			'pay_methods'  => array_values(
				array_filter(
					PaymentSettings::methods(),
					static function ( array $m ): bool {
						return 'shop' !== $m['key'];
					}
				)
			),
			'token'        => $token,
			'slip'         => Slip::data( $b, $links->url( 'confirmed', (int) $b['id'], $token ) ),
			'links'        => array(
				'invoice'    => add_query_arg( 'token', rawurlencode( $token ), rest_url( self::NAMESPACE . '/public/booking/' . (int) $b['id'] . '/invoice' ) ),
				'confirmed'  => $links->url( 'confirmed', (int) $b['id'], $token ),
				'reschedule' => $links->url( 'reschedule', (int) $b['id'], $token ),
				'cancel'     => $links->url( 'cancel', (int) $b['id'], $token ),
				'google'     => Ics::google_link( $b ),
				'ics'        => add_query_arg( 'token', rawurlencode( $token ), rest_url( self::NAMESPACE . '/public/booking/' . (int) $b['id'] . '/ics' ) ),
			),
		);
	}

	/**
	 * Count an action from this IP address and say whether it is still allowed.
	 *
	 * @param string $action What, like "book".
	 * @param int    $max    Most in the window.
	 * @param int    $window Seconds.
	 * @return bool
	 */
	public static function throttle( string $action, int $max, int $window = HOUR_IN_SECONDS ): bool {
		$ip  = \Bookalia\Support\ClientIp::get();
		$key = 'bookalia_rl_' . \Bookalia\Core\SiteKey::name( 'rate-limit', $action . '|' . $ip );
		$n   = (int) get_transient( $key );

		/**
		 * Filter the most actions per IP address in the window. Use 0 for no limit.
		 *
		 * @param int    $max    Most actions.
		 * @param string $action Action.
		 */
		$max = (int) apply_filters( 'bookalia_rate_limit', $max, $action );
		if ( $max > 0 && $n >= $max ) {
			return false;
		}
		set_transient( $key, $n + 1, $window );
		return true;
	}
}
