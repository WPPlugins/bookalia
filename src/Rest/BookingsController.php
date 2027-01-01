<?php
/**
 * REST routes for bookings, the calendar, booking statuses and booking rules.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Availability\AvailabilityRequest;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingRules;
use Bookalia\Bookings\BookingService;
use Bookalia\Bookings\Statuses;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Services\Money;
use Bookalia\Staff\StaffRepository;
use DateTimeImmutable;
use DateTimeZone;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Small reads of Bookalia's own tables for the booking screens; fresh data is needed.

/**
 * Bookings use the Bookings capability area; statuses and rules use Settings.
 */
final class BookingsController extends Controller {

	/**
	 * Repository.
	 *
	 * @var BookingRepository
	 */
	private BookingRepository $repo;

	/**
	 * Set up.
	 */
	public function __construct() {
		$this->repo = new BookingRepository();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$list                        = $this->list_args();
		$list['per_page']['default'] = 10;
		$list['tab']                 = array(
			'type'    => 'string',
			'default' => 'all',
			'enum'    => BookingRepository::TABS,
		);
		$list['when']                = array(
			'type'    => 'string',
			'default' => '',
			'enum'    => array( '', 'today', 'upcoming', 'past', 'range' ),
		);
		$list['pay']                 = array(
			'type'    => 'string',
			'default' => '',
			'enum'    => array_merge( array( '' ), BookingRepository::PAY ),
		);
		foreach ( array_merge( array( 'customer' ), array_keys( BookingRepository::matches() ) ) as $key ) {
			$list[ $key ] = array(
				'type'    => 'integer',
				'default' => 0,
				'minimum' => 0,
			);
		}
		foreach ( array( 'from', 'to' ) as $key ) {
			$list[ $key ] = array(
				'type'    => 'string',
				'default' => '',
			);
		}
		$list['sort'] = array(
			'type'    => 'string',
			'default' => '',
			'enum'    => array( '', 'soonest', 'latest' ),
		);

		register_rest_route(
			self::NAMESPACE,
			'/bookings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
					'args'                => $list,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					// The callback also asks for the rights to add or see customers and to change payments, when the booking does that.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'add' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		$export = $list;
		unset( $export['page'], $export['per_page'] );
		register_rest_route(
			self::NAMESPACE,
			'/bookings/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
					'args'                => $export,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/(?P<id>\d+)/edit',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'edit_item' ),
					// The callback also asks for the right to change payments for a new price.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/bulk',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'bulk' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/setup',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'setup' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/free-times',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'free_times' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/(?P<id>\d+)/invoice',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'invoice' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ) && current_user_can( Capabilities::cap( 'invoices', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/next-free',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'next_free' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/bookings/calendar',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'calendar' ),
					// The calendar shows bookings with names, so it needs the right to see bookings too.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'calendar', 'view' ) ) && current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/booking-statuses',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_statuses' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_statuses' ),
					// A status rule changes what existing bookings mean (whether they keep their time), so
					// this needs the right to change every booking too.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) && \Bookalia\Core\Visible::everything(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/booking-rules',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_rules' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_rules' ),
					// The callback also asks for the right to edit services when their times change.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
	}

	/**
	 * The Bookings list.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$this->repo->seen();
		$filters        = self::filters( $request );
		$page           = (int) $request['page'];
		$per_page       = (int) $request['per_page'];
		$result         = $this->repo->list( $filters, $page, $per_page );
		$response       = self::list_response( array_map( array( self::class, 'shape' ), $result['items'] ), $result['found'], $result['total'], $page, $per_page );
		$data           = $response->get_data();
		$data['counts'] = $result['counts'];
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Download the bookings that match the list's tab, search and filters as a CSV file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function export( WP_REST_Request $request ) {
		if ( ! \Bookalia\Export\Datasets::can_export() ) {
			return new \WP_Error( 'bookalia_forbidden', __( 'You do not have permission to download data.', 'bookalia' ), array( 'status' => 403 ) );
		}
		$this->repo->seen();
		$result = $this->repo->list( self::filters( $request ), 1, 5000 );
		$out    = array(
			array(
				sprintf( /* translators: %s: business word, like service or client. */ __( '%s code', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				__( 'Date', 'bookalia' ),
				__( 'Time', 'bookalia' ),
				__( 'Minutes', 'bookalia' ),
				bookalia_term( 'customer', 'singular', true ),
				__( 'Email', 'bookalia' ),
				__( 'Phone', 'bookalia' ),
				bookalia_term( 'service', 'singular', true ),
				bookalia_term( 'staff', 'plural', true ),
				__( 'Status', 'bookalia' ),
				__( 'Payment', 'bookalia' ),
				__( 'Price', 'bookalia' ),
				__( 'Paid', 'bookalia' ),
				__( 'Currency', 'bookalia' ),
				__( 'Answers', 'bookalia' ),
			),
		);
		foreach ( $result['items'] as $row ) {
			$b     = self::shape( $row );
			$out[] = array(
				(string) $b['code'],
				(string) $b['date'],
				(string) $b['time'],
				(string) $b['duration_min'],
				(string) $b['customer'],
				(string) $b['email'],
				(string) $b['phone'],
				(string) $b['service'],
				(string) $b['staff'],
				(string) $b['status_label'],
				(string) $b['pay_label'],
				\Bookalia\Services\Money::to_plain( (int) $b['total_cents'], (string) $b['currency'] ),
				\Bookalia\Services\Money::to_plain( (int) $b['paid_cents'], (string) $b['currency'] ),
				(string) $b['currency'],
				self::answers_text( (array) ( $b['answers'] ?? array() ) ),
			);
		}
		$formats  = \Bookalia\Files\Formats::all();
		$ext      = sanitize_key( self::str( $request->get_param( 'format' ) ) );
		$ext      = isset( $formats[ $ext ] ) ? $ext : 'csv';
		$response = new \WP_REST_Response( (string) call_user_func( $formats[ $ext ]['write'], $out ), 200 );
		$response->header( 'Content-Type', (string) $formats[ $ext ]['mime'] );
		$response->header( 'Content-Disposition', 'attachment; filename="bookalia-bookings-' . gmdate( 'Y-m-d' ) . '.' . $ext . '"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( 'X-Bookalia-Rows', (string) count( $result['items'] ) );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * The list filters from a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function filters( WP_REST_Request $request ): array {
		$filters = array(
			'tab'      => self::str( $request['tab'] ),
			'search'   => self::str( $request['search'] ),
			'customer' => (int) $request['customer'],
			'pay'      => self::str( $request['pay'] ),
			'sort'     => self::str( $request['sort'] ),
		);
		foreach ( array_keys( BookingRepository::matches() ) as $key ) {
			$filters[ $key ] = (int) $request[ $key ];
		}
		$when = self::str( $request['when'] );
		$zone = self::zone();
		$utc  = new DateTimeZone( 'UTC' );
		if ( 'today' === $when ) {
			$day                 = new DateTimeImmutable( 'today', $zone );
			$filters['from_utc'] = $day->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$filters['to_utc']   = $day->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		} elseif ( 'range' === $when ) {
			$from = self::date( self::str( $request['from'] ) );
			$to   = self::date( self::str( $request['to'] ) );
			if ( $from ) {
				$filters['from_utc'] = ( new DateTimeImmutable( $from, $zone ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			}
			if ( $to ) {
				$filters['to_utc'] = ( new DateTimeImmutable( $to, $zone ) )->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			}
		} elseif ( in_array( $when, array( 'upcoming', 'past' ), true ) ) {
			$filters['when'] = $when;
		}
		return $filters;
	}

	/**
	 * One booking with its history.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$this->repo->seen();
		$booking = $this->repo->find( (int) $request['id'] );
		if ( ! $booking ) {
			return self::booking_not_found();
		}
		$shaped               = self::shape( $booking );
		$shaped['checked_in'] = \Bookalia\Bookings\CheckIn::last( (int) $booking['id'] );
		return self::item_response( $shaped );
	}

	/**
	 * Make a booking from the New booking drawer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$p      = $request->get_params();
		$hook_p = \Bookalia\Support\HookInput::clean( $p );
		// A new customer needs the right to add customers.
		if ( empty( $p['customer_id'] ) && ! empty( $p['new_customer'] ) && ! current_user_can( Capabilities::cap( 'customers', 'add' ) ) ) {
			/* translators: %s: business word, like customers. */
			return new WP_Error( 'bookalia_forbidden', sprintf( __( 'You do not have permission to add %s.', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ), array( 'status' => 403 ) );
		}
		// The answer shows who the booking is for, so picking a saved customer needs the right to see one.
		if ( ! empty( $p['customer_id'] ) && ! current_user_can( Capabilities::cap( 'customers', 'view' ) ) ) {
			/* translators: %s: business word, like customers. */
			return new WP_Error( 'bookalia_forbidden', sprintf( __( 'You do not have permission to see %s.', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ), array( 'status' => 403 ) );
		}
		$pay = sanitize_key( \Bookalia\Support\HookInput::raw( $p['pay'] ?? 'unpaid' ) );
		// Marking money as received needs the right to change payments. Nothing to pay stays "Paid".
		$free_is_paid = false;
		if ( 'paid' === $pay && ! self::may_take_payment() ) {
			$pay          = 'unpaid';
			$free_is_paid = true;
		}
		// The same questions as the website form, checked the same way.
		list( $answers, $bad ) = ( new \Bookalia\Bookings\FormFields() )->answers(
			$p['answers'] ?? array(),
			array(
				'service_id' => absint( $p['service_id'] ?? 0 ),
				'params'     => $hook_p,
				'admin'      => true,
			)
		);
		if ( $bad ) {
			return self::invalid( $bad );
		}
		$result = ( new BookingService() )->create(
			/** This filter is documented in src/Rest/PublicBookingController.php */
			(array) apply_filters(
				'bookalia_booking_request',
				array(
					'customer_id'  => (int) ( $p['customer_id'] ?? 0 ),
					'new_customer' => isset( $p['new_customer'] ) && is_array( $p['new_customer'] ) ? \Bookalia\Support\HookInput::clean( $p['new_customer'] ) : null,
					'service_id'   => (int) ( $p['service_id'] ?? 0 ),
					'extras'       => \Bookalia\Support\HookInput::ints( $p['extras'] ?? array() ),
					'date'         => \Bookalia\Support\HookInput::text( $p['date'] ?? '' ),
					'time'         => \Bookalia\Support\HookInput::text( $p['time'] ?? '' ),
					'manual'       => rest_sanitize_boolean( $p['manual'] ?? false ),
					'status'       => sanitize_key( \Bookalia\Support\HookInput::raw( $p['status'] ?? 'confirmed' ) ),
					'note'         => \Bookalia\Support\HookInput::textarea( $p['note'] ?? '' ),
					'no_notify'    => rest_sanitize_boolean( $p['no_notify'] ?? false ),
					'add_amount'   => \Bookalia\Support\HookInput::text( $p['add_amount'] ?? '' ),
					'pay'          => $pay,
					'free_is_paid' => $free_is_paid,
					'address'      => \Bookalia\Support\HookInput::textarea( $p['address'] ?? '' ),
					'answers'      => $answers,
					'source'       => 'admin',
				),
				$hook_p,
				'admin'
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		// Read it again: add-ons may have paid part of it (for example with a gift card).
		$booking = self::shape( (array) $this->repo->find( (int) $result['id'] ) );
		if ( ! current_user_can( Capabilities::cap( 'customers', 'view' ) ) ) {
			// The email or phone typed can match a saved customer: their saved details stay hidden.
			foreach ( array( 'customer', 'email', 'phone', 'profile_note' ) as $key ) {
				$booking[ $key ] = '';
			}
		}
		return self::item_response( $booking, 201 );
	}

	/**
	 * Answers in one cell: "Question: answer" lines.
	 *
	 * @param array $answers Answers with label and value.
	 * @return string
	 */
	public static function answers_text( array $answers ): string {
		$lines = array();
		foreach ( $answers as $a ) {
			if ( is_array( $a ) && isset( $a['label'], $a['value'] ) ) {
				$lines[] = $a['label'] . ': ' . $a['value'];
			}
		}
		return implode( "\n", $lines );
	}

	/**
	 * Whether the person may mark money as received.
	 *
	 * @return bool
	 */
	private static function may_take_payment(): bool {
		return current_user_can( Capabilities::cap( 'payments', 'edit' ) );
	}

	/**
	 * Change a booking: status, move, note or take payment. Only what is sent changes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$this->repo->seen();
		$id      = (int) $request['id'];
		$booking = $this->repo->find( $id );
		if ( ! $booking ) {
			return self::booking_not_found();
		}
		$p       = $request->get_params();
		$service = new BookingService( $this->repo );
		if ( ! empty( $p['paid'] ) && ! self::may_take_payment() ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to change payments.', 'bookalia' ), array( 'status' => 403 ) );
		}

		if ( isset( $p['date'] ) || isset( $p['time'] ) ) {
			/**
			 * More for a booking moved in the admin, for the bookalia_slot_args filter. Return a
			 * WP_Error to refuse the move.
			 *
			 * @param array|WP_Error $more    More args.
			 * @param array          $p       What was sent, cleaned.
			 * @param array          $booking The booking now.
			 */
			$more = apply_filters( 'bookalia_booking_move_request', array(), \Bookalia\Support\HookInput::clean( $p ), $booking );
			if ( is_wp_error( $more ) ) {
				return $more;
			}
			$moved = $service->move( $id, \Bookalia\Support\HookInput::text( $p['date'] ?? $booking['date'] ), \Bookalia\Support\HookInput::text( $p['time'] ?? $booking['time'] ), rest_sanitize_boolean( $p['manual'] ?? false ), false, (array) $more );
			if ( is_wp_error( $moved ) ) {
				return $moved;
			}
		}
		if ( isset( $p['status'] ) ) {
			$changed = $service->set_status( array( $id ), sanitize_key( \Bookalia\Support\HookInput::raw( $p['status'] ) ) );
			if ( is_wp_error( $changed ) ) {
				return $changed;
			}
		}
		if ( array_key_exists( 'note', $p ) ) {
			$this->repo->update( $id, array( 'private_note' => \Bookalia\Support\HookInput::textarea( $p['note'] ) ) );
		}
		if ( ! empty( $p['paid'] ) ) {
			/**
			 * Ways to mark a booking as paid by hand: cash and card at the shop. Add-ons can add more.
			 *
			 * @param string[] $methods Method keys.
			 */
			$methods = (array) apply_filters( 'bookalia_manual_pay_methods', array( 'cash', 'card' ) );
			$method  = in_array( $p['method'] ?? '', $methods, true ) ? (string) $p['method'] : 'cash';
			$paid    = $service->mark_paid( $id, $method );
			if ( is_wp_error( $paid ) ) {
				return $paid;
			}
		}
		return self::item_response( self::shape( (array) $this->repo->find( $id ) ) );
	}

	/**
	 * Edit a booking from its details drawer: service, extras, price (with a reason), note, date
	 * and time.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function edit_item( WP_REST_Request $request ) {
		$this->repo->seen();
		$id      = (int) $request['id'];
		$booking = $this->repo->find( $id );
		if ( ! $booking ) {
			return self::booking_not_found();
		}
		$p  = $request->get_params();
		$in = array();
		if ( isset( $p['service_id'] ) && is_scalar( $p['service_id'] ) && '' !== (string) $p['service_id'] ) {
			$in['service_id'] = absint( $p['service_id'] );
		}
		foreach ( array( 'date', 'time', 'price', 'price_reason' ) as $key ) {
			if ( isset( $p[ $key ] ) && is_scalar( $p[ $key ] ) ) {
				$in[ $key ] = sanitize_text_field( (string) $p[ $key ] );
			}
		}
		if ( array_key_exists( 'note', $p ) && is_scalar( $p['note'] ) ) {
			$in['note'] = sanitize_textarea_field( (string) $p['note'] );
		}
		if ( array_key_exists( 'extras', $p ) ) {
			$in['extras'] = array();
			foreach ( is_array( $p['extras'] ) ? $p['extras'] : array() as $extra => $qty ) {
				if ( is_scalar( $qty ) && absint( $extra ) && absint( $qty ) ) {
					$in['extras'][ absint( $extra ) ] = min( 99, absint( $qty ) );
				}
			}
		}
		// Another price can turn an unpaid booking into a paid one, so it needs the right to change payments.
		if ( isset( $in['price'] ) && '' !== trim( $in['price'] ) && ! self::may_take_payment() ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to change payments.', 'bookalia' ), array( 'status' => 403 ) );
		}
		$in['notify'] = rest_sanitize_boolean( $p['notify'] ?? true );
		/**
		 * What changes in a booking edited in the admin. Add-ons add their own keys. Return a
		 * WP_Error to refuse the change.
		 *
		 * @param array|WP_Error $in      Input for BookingService::edit().
		 * @param array          $p       What was sent, cleaned.
		 * @param array          $booking The booking now.
		 */
		$in = apply_filters( 'bookalia_booking_edit_request', $in, \Bookalia\Support\HookInput::clean( $p ), $booking );
		if ( is_wp_error( $in ) ) {
			return $in;
		}
		$done = ( new BookingService( $this->repo ) )->edit( $id, (array) $in );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$shaped                   = self::shape( $done['booking'] );
		$shaped['changes']        = $done['changes'];
		$shaped['owed_cents']     = $done['owed_cents'];
		$shaped['refund_cents']   = $done['refund_cents'];
		$shaped['owed_display']   = Money::format( (int) $done['owed_cents'], (string) $shaped['currency'] );
		$shaped['refund_display'] = Money::format( (int) $done['refund_cents'], (string) $shaped['currency'] );
		return self::item_response( $shaped );
	}

	/**
	 * Change the status of many bookings.
	 *
	 * @param WP_REST_Request $request Request with ids and status.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function bulk( WP_REST_Request $request ) {
		$this->repo->seen();
		$ids = array_slice( array_values( array_filter( array_map( 'intval', (array) $request->get_param( 'ids' ) ) ) ), 0, 200 );
		// A user who only sees their own bookings can only change those.
		$ids = array_values( array_filter( $ids, fn( int $id ): bool => null !== $this->repo->find( $id ) ) );
		if ( ! $ids ) {
			return self::invalid( array( 'ids' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick at least one %s', 'bookalia' ), bookalia_term( 'booking' ) ) ) );
		}
		$changed = ( new BookingService( $this->repo ) )->set_status( $ids, sanitize_key( self::str( $request->get_param( 'status' ) ) ) );
		return is_wp_error( $changed ) ? $changed : self::item_response( array( 'changed' => $changed ) );
	}

	/**
	 * What the booking screens need.
	 *
	 * @return \WP_REST_Response
	 */
	public function setup() {
		global $wpdb;
		$currency  = BookingService::currency();
		$services  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT s.id, s.name, s.duration_min, s.price_cents, s.place, s.category_id, COALESCE(c.name, \'\') AS category, COALESCE(c.color, \'\') AS color, COALESCE(p.id, 0) AS parent_id, COALESCE(p.name, \'\') AS parent FROM %i s LEFT JOIN %i c ON c.id = s.category_id LEFT JOIN %i p ON p.id = c.parent_id WHERE s.status = %s ORDER BY COALESCE(p.sort, c.sort), COALESCE(p.id, c.id), p.id IS NOT NULL, c.sort, s.sort, s.name', Schema::table( 'services' ), Schema::table( 'categories' ), Schema::table( 'categories' ), 'active' ), ARRAY_A );
		$extras_on = Plugin::instance()->modules()->is_enabled( 'service_extras' );
		$extras    = array();
		$ex_links  = array();
		if ( $extras_on ) {
			$extras = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name, price_cents, duration_min, min_qty, max_qty FROM %i WHERE status = %s ORDER BY sort, name', Schema::table( 'service_extras' ), 'active' ), ARRAY_A );
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT service_id, extra_id FROM %i', Schema::table( 'service_extra_services' ) ), ARRAY_A ) as $link ) {
				$ex_links[ (int) $link['service_id'] ][] = (int) $link['extra_id'];
			}
		}
		$repo  = new StaffRepository();
		$owner = (array) $repo->find( $repo->owner_id() );

		/**
		 * Filter what the booking screens get. Add-ons can add other lengths.
		 *
		 * @param array $data Setup data.
		 */
		return self::item_response(
			(array) apply_filters(
				'bookalia_booking_setup',
				array(
					'currency'   => $currency,
					'symbol'     => Money::symbol( $currency ),
					'decimals'   => Money::decimals( $currency ),
					'timezone'   => self::zone()->getName(),
					'today'      => ( new DateTimeImmutable( 'now', self::zone() ) )->format( 'Y-m-d' ),
					'fields'     => ( new \Bookalia\Bookings\FormFields() )->all( true ),
					'week_start' => (string) Plugin::instance()->settings()->get( 'general', 'week_start' ),
					'statuses'   => Statuses::for_api(),
					// The person who takes the bookings.
					'owner'      => array(
						'id'    => (int) ( $owner['id'] ?? 0 ),
						'name'  => (string) ( $owner['name'] ?? '' ),
						'first' => '' !== (string) ( $owner['first_name'] ?? '' ) ? (string) $owner['first_name'] : (string) ( $owner['name'] ?? '' ),
						'color' => '' !== (string) ( $owner['color'] ?? '' ) ? (string) $owner['color'] : '#5B4BF5',
					),
					'services'   => array_map(
						static function ( array $s ) use ( $owner, $ex_links ): array {
							$id = (int) $s['id'];
							return array(
								'id'           => $id,
								'name'         => (string) $s['name'],
								'category'     => (string) $s['category'],
								'category_id'  => (int) $s['category_id'],
								// The main category when the service is in a subcategory, '' otherwise.
								'parent'       => (string) $s['parent'],
								'color'        => (string) $s['color'],
								'duration_min' => (int) $s['duration_min'],
								'price_cents'  => (int) $s['price_cents'],
								// Whether the owner does it (My schedule).
								'bookable'     => in_array( $id, (array) ( $owner['service_ids'] ?? array() ), true ),
								'extra_ids'    => $ex_links[ $id ] ?? array(),
								'place'        => \Bookalia\Services\Places::clean( $s['place'] ?? '' ),
							);
						},
						$services
					),
					'extras'     => array_map(
						static function ( array $x ): array {
							return array(
								'id'           => (int) $x['id'],
								'name'         => (string) $x['name'],
								'price_cents'  => (int) $x['price_cents'],
								'duration_min' => (int) $x['duration_min'],
								'min_qty'      => max( 1, (int) $x['min_qty'] ),
								'max_qty'      => max( 1, (int) $x['max_qty'] ),
							);
						},
						$extras
					),
				)
			)
		);
	}

	/**
	 * Free times for the New booking drawer and Reschedule. Hidden services count and
	 * there is no "how early" limit. With "except", that booking's own time is free.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function free_times( WP_REST_Request $request ) {
		$today = ( new DateTimeImmutable( 'now', self::zone() ) )->format( 'Y-m-d' );
		$req   = AvailabilityRequest::from_args( AvailabilityController::args( $request, true ), $today );
		if ( ! $req->ok() ) {
			return self::invalid( $req->errors );
		}
		$loader        = AvailabilityLoader::make();
		$loader->admin = true;
		// A booking that moves keeps the length it was made with.
		$loader->for_booking( (array) $this->repo->seen()->find( (int) $request->get_param( 'except' ) ), $req->service );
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
	 * The booking's invoice as a PDF, for View and Download in booking details and Payments.
	 * With download=1 the browser saves it, else it opens.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function invoice( WP_REST_Request $request ) {
		$this->repo->seen();
		$booking = $this->repo->find( (int) $request['id'] );
		if ( ! $booking ) {
			return self::booking_not_found();
		}
		// Contact details are customer data, not part of the booking (see shape()).
		if ( ! current_user_can( Capabilities::cap( 'customers', 'view' ) ) ) {
			$booking['email'] = '';
			$booking['phone'] = '';
		}
		$links = new \Bookalia\Front\Pages\BookingLink();
		// The private link can move and cancel the booking, so it is only on the invoice for people who may do that.
		$url  = current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) ? $links->url( 'confirmed', (int) $booking['id'], $links->token( (int) $booking['id'] ) ) : '';
		$slip = \Bookalia\Invoices\Slip::data( $booking, $url );
		$pdf  = \Bookalia\Invoices\Invoice::pdf( $booking, $slip );
		if ( is_wp_error( $pdf ) ) {
			return $pdf;
		}
		$name     = sanitize_file_name( strtolower( (string) $slip['invoice'] ) ) . '.pdf';
		$response = new \WP_REST_Response( $pdf, 200 );
		$response->header( 'Content-Type', 'application/pdf' );
		$response->header( 'Content-Disposition', ( rest_sanitize_boolean( $request->get_param( 'download' ) ) ? 'attachment' : 'inline' ) . '; filename="' . $name . '"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * The next free time for the New booking drawer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function next_free( WP_REST_Request $request ) {
		$today   = ( new DateTimeImmutable( 'now', self::zone() ) )->format( 'Y-m-d' );
		$booking = $this->repo->seen()->find( (int) $request->get_param( 'except' ) );
		$out     = \Bookalia\Availability\NextFree::find( AvailabilityController::args( $request, true ), $today, true, $booking ? array( 'booking' => $booking ) : array() );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$response = self::item_response( $out );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Calendar: bookings in a date range, and which days are off.
	 *
	 * @param WP_REST_Request $request Request with from and to (local dates).
	 * @return \WP_REST_Response|WP_Error
	 */
	public function calendar( WP_REST_Request $request ) {
		$this->repo->seen();
		$from = self::date( self::str( $request->get_param( 'from' ) ) );
		$to   = self::date( self::str( $request->get_param( 'to' ) ) );
		if ( ! $from || ! $to || $to < $from || AvailabilityRequest::days_between( $from, $to ) > 42 ) {
			return self::invalid( array( 'from' => __( 'Pick up to 6 weeks at a time', 'bookalia' ) ) );
		}
		$zone  = self::zone();
		$utc   = new DateTimeZone( 'UTC' );
		$start = ( new DateTimeImmutable( $from, $zone ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$end   = ( new DateTimeImmutable( $to, $zone ) )->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		/**
		 * Filters for the bookings on the calendar, the same as the list's (see bookalia_bookings_matches).
		 *
		 * @param array           $only    Filters.
		 * @param WP_REST_Request $request Request.
		 */
		$only  = (array) apply_filters( 'bookalia_calendar_filters', array(), $request );
		$items = array_map( array( self::class, 'shape' ), $this->repo->range( $start, $end, $only ) );

		// The owner's own days, so days off show grey.
		$repo     = new StaffRepository();
		$place    = (int) ( \Bookalia\Locations\BusinessPlace::get()['id'] ?? 0 );
		$schedule = $repo->schedule( $repo->owner_id(), $from, $to, 0, $place ? ( new AvailabilityLoader() )->opening_hours( $place ) : null );
		$worked   = $schedule ? self::worked_days( $schedule, $from, $to ) : array(
			'off'   => array(),
			'start' => 24 * 60,
			'end'   => 0,
		);
		$data     = array(
			'from'     => $from,
			'to'       => $to,
			'items'    => $items,
			'days_off' => $worked['off'],
			'hours'    => self::day_view( $items, $worked['start'], $worked['end'] ),
		);
		/**
		 * What the calendar shows. Add-ons can add their own notes and hours.
		 *
		 * @param array           $data    from, to, items, days_off (dates) and hours (minutes).
		 * @param WP_REST_Request $request Request.
		 */
		return self::item_response( (array) apply_filters( 'bookalia_calendar_data', $data, $request ) );
	}

	/**
	 * Days off, and the earliest and latest working minute, in a date range.
	 *
	 * @param \Bookalia\Domain\Availability\StaffSchedule $schedule Working hours.
	 * @param string                                      $from     First day.
	 * @param string                                      $to       Last day.
	 * @return array{off: string[], start: int, end: int}
	 */
	public static function worked_days( $schedule, string $from, string $to ): array {
		$out   = array(
			'off'   => array(),
			'start' => 24 * 60,
			'end'   => 0,
		);
		$count = AvailabilityRequest::days_between( $from, $to );
		for ( $i = 0; $i <= $count; $i++ ) {
			$d      = ( new DateTimeImmutable( $from ) )->modify( '+' . $i . ' days' );
			$date   = $d->format( 'Y-m-d' );
			$ranges = $schedule->is_day_off( $date ) ? array() : $schedule->working_ranges( $date, (int) $d->format( 'N' ) );
			if ( ! $ranges ) {
				$out['off'][] = $date;
			}
			foreach ( $ranges as $range ) {
				$out['start'] = min( $out['start'], $range->start_min );
				$out['end']   = max( $out['end'], $range->end_min );
			}
		}
		return $out;
	}

	/**
	 * The hours the Day view shows: the working hours and every booking, in full hours.
	 *
	 * @param array $items Bookings with time and end_time.
	 * @param int   $start Earliest working minute.
	 * @param int   $end   Latest working minute.
	 * @return array{start: int, end: int}
	 */
	public static function day_view( array $items, int $start, int $end ): array {
		if ( $end <= $start ) {
			$start = 9 * 60;
			$end   = 18 * 60;
		}
		foreach ( $items as $item ) {
			list( $h, $m ) = array_map( 'intval', explode( ':', $item['time'] ) );
			$start         = min( $start, $h * 60 + $m );
			list( $h, $m ) = array_map( 'intval', explode( ':', $item['end_time'] ) );
			$end           = max( $end, $item['end_time'] < $item['time'] ? 24 * 60 : $h * 60 + $m );
		}
		return array(
			'start' => (int) ( floor( $start / 60 ) * 60 ),
			'end'   => (int) min( 24 * 60, ceil( $end / 60 ) * 60 ),
		);
	}

	/**
	 * Every status.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_statuses() {
		return self::item_response( array( 'items' => Statuses::for_api() ) );
	}

	/**
	 * Save the owner's own statuses. A status in use cannot be removed.
	 *
	 * @param WP_REST_Request $request Request with statuses.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_statuses( WP_REST_Request $request ) {
		list( $clean, $errors ) = Statuses::clean_custom( $request->get_param( 'statuses' ) );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		global $wpdb;
		$keep = wp_list_pluck( $clean, 'key' );
		foreach ( array_keys( Statuses::custom() ) as $key ) {
			if ( in_array( $key, $keep, true ) ) {
				continue;
			}
			$used = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE status = %s', Schema::table( 'bookings' ), $key ) );
			if ( $used ) {
				/* translators: 1: status name, 2: number of bookings. */
				return self::invalid( array( 'statuses' => sprintf( _n( '%1$s is used by %2$d booking. Change it first.', '%1$s is used by %2$d bookings. Change them first.', $used, 'bookalia' ), Statuses::label( $key ), $used ) ) );
			}
		}
		Statuses::save_custom( $clean );
		// Rules of the built-in statuses: blocks time, on the pending list, hidden on the calendar.
		if ( null !== $request->get_param( 'builtin' ) ) {
			Statuses::save_rules( $request->get_param( 'builtin' ) );
		}
		return self::item_response( array( 'items' => Statuses::for_api() ) );
	}

	/**
	 * Booking rules.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_rules() {
		/**
		 * Booking rules for the admin app. Add-ons can add their own rules here.
		 *
		 * @param array $rules Rules.
		 */
		return self::item_response( (array) apply_filters( 'bookalia_booking_rules', BookingRules::all() ) );
	}

	/**
	 * Save booking rules. Keys left out keep their value.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_rules( WP_REST_Request $request ) {
		$settings = Plugin::instance()->settings();
		$schema   = $settings->schema( BookingRules::MODULE );
		$input    = array_intersect_key( (array) $request->get_json_params() + (array) $request->get_body_params(), $schema );
		$check    = new Validator();
		if ( isset( $input['step_min'] ) ) {
			$check->check( BookingRules::STEP_LENGTH !== $input['step_min'] && ! in_array( (int) $input['step_min'], BookingRules::STEPS, true ), 'step_min', __( 'Pick a time slot step from the list', 'bookalia' ) );
		}
		if ( isset( $input['latest_days'] ) ) {
			$check->check( ! is_numeric( $input['latest_days'] ) || (int) $input['latest_days'] < 1 || (int) $input['latest_days'] > 730, 'latest_days', __( 'Pick 1 to 730 days ahead', 'bookalia' ) );
		}
		if ( isset( $input['new_status'] ) ) {
			$check->check( ! in_array( $input['new_status'], array( 'confirmed', 'pending' ), true ), 'new_status', sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick how new %s start', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) );
		}
		// These mark visits completed by themselves, so changing them needs the right to change bookings.
		$now = BookingRules::all();
		$new = $settings->sanitize( BookingRules::MODULE, array_merge( $now, $input ) );
		foreach ( BookingRules::AUTO_COMPLETE as $key ) {
			if ( array_key_exists( $key, $input ) && (string) ( $now[ $key ] ?? '' ) !== (string) ( $new[ $key ] ?? '' ) ) {
				$check->check( ! current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) || ! \Bookalia\Core\Visible::everything(), $key, sprintf( /* translators: %s: business word, like bookings. */ __( 'You do not have permission to change %s', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) );
			}
		}
		// A new earliest time is also given to the existing services that used the old one (BookingRules::changed()).
		if ( array_key_exists( 'earliest_min', $input ) && (int) $now['earliest_min'] !== (int) $new['earliest_min'] ) {
			$check->check( ! current_user_can( Capabilities::cap( 'services', 'edit' ) ), 'earliest_min', sprintf( /* translators: %s: business word, like bookings. */ __( 'You do not have permission to change %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ) );
		}
		if ( isset( $input['noshow_message'] ) ) {
			$input['noshow_message'] = mb_substr( sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['noshow_message'] ) ), 0, 300 );
		}
		if ( $check->errors() ) {
			return self::invalid( $check->errors() );
		}
		$saved = $settings->update( BookingRules::MODULE, $input );
		/**
		 * After Booking rules are saved, with everything that was sent. Add-ons can save their
		 * own rules here.
		 *
		 * @param array $params What was sent.
		 */
		do_action( 'bookalia_booking_rules_saved', \Bookalia\Support\HookInput::clean( (array) $request->get_json_params() + (array) $request->get_body_params() ) );
		/** This filter is documented in src/Rest/BookingsController.php */
		return self::item_response( (array) apply_filters( 'bookalia_booking_rules', $saved ) );
	}

	/**
	 * A booking for the admin app, with labels and shown amounts.
	 *
	 * @param array $b Booking from the repository.
	 * @return array
	 */
	public static function shape( array $b ): array {
		$all                = Statuses::all();
		$b['status_label']  = isset( $all[ $b['status'] ] ) ? $all[ $b['status'] ]['label'] : $b['status'];
		$b['status_color']  = isset( $all[ $b['status'] ] ) ? $all[ $b['status'] ]['color'] : '#5F6079';
		$b['total_display'] = $b['total_cents'] ? Money::format( (int) $b['total_cents'], (string) $b['currency'] ) : __( 'Free', 'bookalia' );
		$b['due_cents']     = max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] );
		$b['due_display']   = Money::format( (int) $b['due_cents'], (string) $b['currency'] );
		$b['place_label']   = \Bookalia\Services\Places::label( (string) ( $b['place'] ?? '' ) );
		$b['pay_label']     = array(
			'paid'   => __( 'Paid', 'bookalia' ),
			'unpaid' => __( 'Unpaid', 'bookalia' ),
			'venue'  => __( 'Pay at venue', 'bookalia' ),
		)[ $b['pay_status'] ] ?? $b['pay_status'];
		if ( 'unpaid' === $b['pay_status'] && (int) $b['paid_cents'] > 0 ) {
			$b['pay_label'] = __( 'Part paid', 'bookalia' );
		}
		if ( ! $b['total_cents'] ) {
			$b['pay_label'] = __( 'No charge', 'bookalia' );
		}
		// The contact details and the private note on the customer are customer data, not part of the booking.
		if ( is_user_logged_in() && ! current_user_can( Capabilities::cap( 'customers', 'view' ) ) ) {
			$b['email']        = '';
			$b['phone']        = '';
			$b['profile_note'] = '';
		}
		/**
		 * Small labels shown next to a booking in the list and details. Add-ons can add some.
		 *
		 * @param array $badges Each: key, label, color.
		 * @param array $b      Booking.
		 */
		$b['badges'] = array_values( (array) apply_filters( 'bookalia_booking_badges', array(), $b ) );

		/**
		 * Filter a booking for the admin screens (list, calendar, details). Add-ons can show who
		 * a booking is for (a family member or pet).
		 *
		 * @param array $b Booking.
		 */
		$b = (array) apply_filters( 'bookalia_admin_booking', $b );
		return $b;
	}

	/**
	 * The business time zone.
	 *
	 * @return DateTimeZone
	 */
	private static function zone(): DateTimeZone {
		return AvailabilityLoader::timezone( '' );
	}

	/**
	 * A checked Y-m-d date, or null.
	 *
	 * @param string $value Value.
	 * @return string|null
	 */
	private static function date( string $value ): ?string {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
		return $d && $d->format( 'Y-m-d' ) === $value ? $value : null;
	}

	/**
	 * No booking with this id.
	 *
	 * @return WP_Error
	 */
	private static function booking_not_found(): WP_Error {
		return self::not_found( sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ) );
	}
}
