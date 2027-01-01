<?php
/**
 * The data people can download from the admin, as CSV or PDF.
 *
 * @package Bookalia
 */

namespace Bookalia\Export;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Plugin;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Invoices\Slip;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Every downloadable list. Built in: customers, bookings, payments and services. Add-ons can
 * add their own lists with the bookalia_export_datasets filter.
 *
 * A dataset is id => array(
 *     'label'  => 'Customers',            // For the dialog title, "Download Customers".
 *     'noun'   => 'customers',            // For the count, "142 customers".
 *     'area'   => 'customers',            // Capabilities::areas(), the View permission it needs.
 *     'rows'   => callable( array $filters, int $page, int $per_page ): array{items: array, found: int},
 *     'range'  => callable( array $filters, string $from, string $to ): array, // Optional: adds a date range.
 *     'fields' => array( array(
 *         'id'      => 'email',
 *         'label'   => 'Email',
 *         'group'   => 'Contact',
 *         'type'    => 'text', // text, number, money, date, datetime, utc, bool, list.
 *         'default' => true,   // Ticked the first time.
 *         'value'   => 'email' or callable( array $item ): mixed, // A key in the item, or a callback.
 *         'currency'=> 'currency' or callable, // Money only: the item key with the currency code.
 *     ) ),
 * )
 */
final class Datasets {

	/**
	 * Lets another user download data. Administrators can always download.
	 */
	public const CAP = 'bookalia_export';

	/**
	 * Saved field choices, per dataset (user meta).
	 */
	public const META = 'bookalia_export_fields';

	/**
	 * Every dataset, checked.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		/**
		 * Lists people can download from the admin. Add-ons can add their own.
		 *
		 * @param array<string, array> $datasets Id => dataset.
		 */
		$all = apply_filters( 'bookalia_export_datasets', self::free() );
		$out = array();
		foreach ( (array) $all as $id => $set ) {
			if ( is_array( $set ) && isset( $set['rows'], $set['fields'] ) && is_callable( $set['rows'] ) && is_array( $set['fields'] ) ) {
				$out[ sanitize_key( (string) $id ) ] = $set + array(
					'label' => (string) $id,
					'noun'  => __( 'rows', 'bookalia' ),
					'area'  => 'settings',
				);
			}
		}
		return $out;
	}

	/**
	 * One dataset, or null.
	 *
	 * @param string $id Id.
	 * @return array|null
	 */
	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ sanitize_key( $id ) ] ?? null;
	}

	/**
	 * Whether the person signed in may download data at all.
	 *
	 * @param int $user_id User, 0 for the person signed in.
	 * @return bool
	 */
	public static function can_export( int $user_id = 0 ): bool {
		$user_id = $user_id ? $user_id : get_current_user_id();
		if ( ! $user_id ) {
			return false;
		}
		return user_can( $user_id, 'manage_options' ) || user_can( $user_id, self::CAP );
	}

	/**
	 * Whether the person signed in may download this dataset.
	 *
	 * @param array $set Dataset.
	 * @return bool
	 */
	public static function can_download( array $set ): bool {
		if ( ! self::can_export() ) {
			return false;
		}
		$area = (string) $set['area'];
		return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::cap( $area, 'view' ) );
	}

	/**
	 * Ids of the datasets the person signed in may download, for the admin app.
	 *
	 * @return string[]
	 */
	public static function allowed_ids(): array {
		if ( ! self::can_export() ) {
			return array();
		}
		return array_values( array_keys( array_filter( self::all(), array( self::class, 'can_download' ) ) ) );
	}

	/**
	 * Free's datasets.
	 *
	 * @return array<string, array>
	 */
	private static function free(): array {
		$contact = __( 'Contact', 'bookalia' );
		$booking = bookalia_term( 'booking', 'singular', true );
		$money   = __( 'Money', 'bookalia' );
		$visits  = __( 'Visits', 'bookalia' );
		$more    = __( 'More', 'bookalia' );
		$cur     = self::currency();

		return array(
			'customers' => array(
				'label'  => bookalia_term( 'customer', 'plural', true ),
				'noun'   => bookalia_term( 'customer', 'plural' ),
				'area'   => 'customers',
				'rows'   => array( self::class, 'customer_rows' ),
				'range'  => static function ( array $filters, string $from, string $to ): array {
					return array_merge(
						$filters,
						array(
							'from' => $from,
							'to'   => $to,
						)
					);
				},
				'fields' => array(
					self::field( 'name', __( 'Full name', 'bookalia' ), $contact, 'text', true, 'name' ),
					self::field( 'first_name', __( 'First name', 'bookalia' ), $contact, 'text', false, 'first_name' ),
					self::field( 'last_name', __( 'Last name', 'bookalia' ), $contact, 'text', false, 'last_name' ),
					self::field( 'email', __( 'Email', 'bookalia' ), $contact, 'text', true, 'email' ),
					self::field( 'phone', __( 'Phone', 'bookalia' ), $contact, 'text', true, 'mobile' ),
					self::field( 'address', __( 'Address', 'bookalia' ), $contact, 'text', false, 'address' ),
					self::field( 'birthday', __( 'Birthday', 'bookalia' ), $contact, 'date', false, 'birthday' ),
					self::field( 'gender', __( 'Gender', 'bookalia' ), $contact, 'text', false, 'gender' ),
					self::field( 'marketing_ok', __( 'Gets offers', 'bookalia' ), $contact, 'bool', false, 'marketing_ok' ),
					self::field( 'group', __( 'Group', 'bookalia' ), $more, 'text', true, 'group' ),
					self::field( 'tags', __( 'Tags', 'bookalia' ), $more, 'list', false, 'tags' ),
					self::field( 'source', __( 'Where they found you', 'bookalia' ), $more, 'text', false, 'source' ),
					self::field( 'note', __( 'Note', 'bookalia' ), $more, 'text', false, 'note' ),
					self::field( 'health_note', __( 'Allergies and health', 'bookalia' ), $more, 'text', false, 'health_note' ),
					self::field( 'visits', __( 'Visits', 'bookalia' ), $visits, 'number', true, 'visits' ),
					self::field( 'no_shows', __( 'No-shows', 'bookalia' ), $visits, 'number', false, 'no_shows' ),
					self::field( 'last_visit', __( 'Last visit', 'bookalia' ), $visits, 'utc', true, 'last_visit' ),
					self::field( 'created_at', __( 'Customer since', 'bookalia' ), $visits, 'utc', false, 'created_at' ),
					self::field( 'spent', __( 'Spent', 'bookalia' ), $money, 'money', true, 'spent_cents', static fn() => $cur ),
				),
			),
			'bookings'  => array(
				'label'  => bookalia_term( 'booking', 'plural', true ),
				'noun'   => bookalia_term( 'booking', 'plural' ),
				'area'   => 'bookings',
				'rows'   => self::rest( '/bookalia/v1/bookings' ),
				'range'  => static function ( array $filters, string $from, string $to ): array {
					return array_merge(
						$filters,
						array(
							'when' => 'range',
							'from' => $from,
							'to'   => $to,
						)
					);
				},
				'fields' => array(
					/* translators: %s: business word, like booking. */
					self::field( 'code', sprintf( __( '%s code', 'bookalia' ), $booking ), $booking, 'text', true, 'code' ),
					self::field( 'date', __( 'Date', 'bookalia' ), $booking, 'date', true, 'date' ),
					self::field( 'time', __( 'Time', 'bookalia' ), $booking, 'text', true, 'time' ),
					self::field( 'duration', __( 'Minutes', 'bookalia' ), $booking, 'number', false, 'duration_min' ),
					self::field( 'service', bookalia_term( 'service', 'singular', true ), $booking, 'text', true, 'service' ),
					self::field( 'staff', bookalia_term( 'staff', 'singular', true ), $booking, 'text', false, 'staff' ),
					self::field( 'location', bookalia_term( 'location', 'singular', true ), $booking, 'text', false, 'location' ),
					self::field( 'place', __( 'Where', 'bookalia' ), $booking, 'text', false, 'place_label' ),
					self::field( 'status', __( 'Status', 'bookalia' ), $booking, 'text', true, 'status_label' ),
					self::field( 'customer', bookalia_term( 'customer', 'singular', true ), $contact, 'text', true, 'customer' ),
					self::field( 'email', __( 'Email', 'bookalia' ), $contact, 'text', false, 'email' ),
					self::field( 'phone', __( 'Phone', 'bookalia' ), $contact, 'text', false, 'phone' ),
					self::field( 'pay', __( 'Payment', 'bookalia' ), $money, 'text', true, 'pay_label' ),
					self::field( 'total', __( 'Price', 'bookalia' ), $money, 'money', true, 'total_cents' ),
					self::field( 'paid', __( 'Paid', 'bookalia' ), $money, 'money', false, 'paid_cents' ),
					self::field( 'due', __( 'Amount due', 'bookalia' ), $money, 'money', false, 'due_cents' ),
					self::field(
						'invoice',
						__( 'Invoice number', 'bookalia' ),
						$money,
						'text',
						false,
						static function ( array $b ): string {
							return class_exists( Slip::class ) ? (string) Slip::number( $b ) : '';
						}
					),
					self::field(
						'answers',
						__( 'Answers', 'bookalia' ),
						$more,
						'text',
						false,
						static fn( array $b ): string => \Bookalia\Rest\BookingsController::answers_text( (array) ( $b['answers'] ?? array() ) )
					),
					self::field( 'note', __( 'Note', 'bookalia' ), $more, 'text', false, 'note' ),
				),
			),
			'payments'  => array(
				'label'  => __( 'Payments', 'bookalia' ),
				'noun'   => __( 'payments', 'bookalia' ),
				'area'   => 'payments',
				'rows'   => self::rest( '/bookalia/v1/payments' ),
				'fields' => array(
					self::field( 'date', __( 'Date', 'bookalia' ), $money, 'date', true, 'date' ),
					self::field( 'time', __( 'Time', 'bookalia' ), $money, 'text', true, 'time' ),
					self::field( 'amount', __( 'Amount', 'bookalia' ), $money, 'money', true, 'amount_cents' ),
					self::field( 'method', __( 'Method', 'bookalia' ), $money, 'text', true, 'method_label' ),
					self::field( 'status', __( 'Status', 'bookalia' ), $money, 'text', true, 'status_label' ),
					self::field( 'refunded', __( 'Refunded', 'bookalia' ), $money, 'money', false, 'refunded_cents' ),
					self::field( 'customer', bookalia_term( 'customer', 'singular', true ), $contact, 'text', true, 'customer' ),
					self::field( 'email', __( 'Email', 'bookalia' ), $contact, 'text', false, 'email' ),
					self::field( 'service', __( 'What', 'bookalia' ), $booking, 'text', true, 'service' ),
					/* translators: %s: business word, like booking. */
					self::field( 'code', sprintf( __( '%s code', 'bookalia' ), $booking ), $booking, 'text', false, 'code' ),
				),
			),
			'services'  => array(
				'label'  => bookalia_term( 'service', 'plural', true ),
				'noun'   => bookalia_term( 'service', 'plural' ),
				'area'   => 'services',
				'rows'   => self::rest( '/bookalia/v1/services' ),
				'fields' => array(
					self::field( 'name', __( 'Name', 'bookalia' ), $more, 'text', true, 'name' ),
					self::field( 'category', __( 'Category', 'bookalia' ), $more, 'text', true, array( self::class, 'category_name' ) ),
					self::field( 'duration', __( 'Minutes', 'bookalia' ), $more, 'number', true, 'duration_min' ),
					self::field( 'price', __( 'Price', 'bookalia' ), $money, 'money', true, 'price_cents', static fn() => $cur ),
					self::field( 'price_range', __( 'Price range', 'bookalia' ), $money, 'text', false, 'price_range' ),
					self::field( 'capacity', __( 'Places', 'bookalia' ), $more, 'number', false, 'capacity' ),
					self::field( 'status', __( 'Status', 'bookalia' ), $more, 'text', true, 'status' ),
					self::field( 'show_online', __( 'Shown online', 'bookalia' ), $more, 'bool', false, 'show_online' ),
					self::field( 'description', __( 'Description', 'bookalia' ), $more, 'text', false, 'description' ),
				),
			),
		);
	}

	/**
	 * A field.
	 *
	 * @param string          $id       Id.
	 * @param string          $label    Column heading.
	 * @param string          $group    Section in the dialog.
	 * @param string          $type     text, number, money, date, datetime, utc, bool or list.
	 * @param bool            $on       Ticked the first time.
	 * @param string|callable $value    Item key or callback.
	 * @param mixed           $currency Money only: item key or callback for the currency code.
	 * @return array
	 */
	public static function field( string $id, string $label, string $group, string $type, bool $on, $value, $currency = 'currency' ): array {
		return array(
			'id'       => $id,
			'label'    => $label,
			'group'    => $group,
			'type'     => $type,
			'default'  => $on,
			'value'    => $value,
			'currency' => $currency,
		);
	}

	/**
	 * Rows from one of Bookalia's own REST lists, with the same filters as its screen. The
	 * route's own permission check runs too.
	 *
	 * @param string $route    Route, like /bookalia/v1/bookings.
	 * @param string $key      Where the items are in the reply.
	 * @param array  $defaults Query values added to every request.
	 * @return callable
	 */
	public static function rest( string $route, string $key = 'items', array $defaults = array() ): callable {
		return static function ( array $filters, int $page, int $per_page ) use ( $route, $key, $defaults ): array {
			$request = new WP_REST_Request( 'GET', $route );
			$request->set_query_params(
				array_merge(
					$defaults,
					$filters,
					array(
						'page'     => $page,
						'per_page' => $per_page,
					)
				)
			);
			// The download request was checked already; the inner list checks the nonce again.
			$request->set_header( 'X-WP-Nonce', wp_create_nonce( 'wp_rest' ) );
			$response = rest_do_request( $request );
			if ( $response->is_error() ) {
				return array(
					'items' => array(),
					'found' => 0,
				);
			}
			$data  = (array) $response->get_data();
			$items = isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : ( array_is_list( $data ) ? $data : array() );
			$found = isset( $data['found'] ) ? (int) $data['found'] : (int) ( $response->get_headers()['X-WP-Total'] ?? count( $items ) );
			// A list without paging sends everything at once.
			if ( ! isset( $data['found'] ) && ! isset( $response->get_headers()['X-WP-Total'] ) ) {
				$found = count( $items );
				$items = array_slice( $items, ( $page - 1 ) * $per_page, $per_page );
			}
			return array(
				'items' => array_values( array_map( static fn( $i ) => (array) $i, $items ) ),
				'found' => $found,
			);
		};
	}

	/**
	 * Customer rows for the download (the same query as the old customer file).
	 *
	 * @param array $filters  Screen filters, plus from and to (Y-m-d, business time).
	 * @param int   $page     Page from 1.
	 * @param int   $per_page Rows per page.
	 * @return array{items: array, found: int}
	 */
	public static function customer_rows( array $filters, int $page, int $per_page ): array {
		static $cache = array();
		$request      = new WP_REST_Request( 'GET', '/bookalia/v1/customers' );
		$request->set_query_params( $filters );
		$clean = \Bookalia\Rest\CustomersController::list_filters( $request );
		$zone  = \Bookalia\Availability\AvailabilityLoader::timezone( '' );
		$from  = self::day( (string) ( $filters['from'] ?? '' ), $zone );
		$to    = self::day( (string) ( $filters['to'] ?? '' ), $zone );
		if ( $from && $to ) {
			$utc           = new \DateTimeZone( 'UTC' );
			$clean['from'] = $from->setTime( 0, 0, 0 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$clean['to']   = $to->setTime( 23, 59, 59 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		}
		if ( '' === (string) ( $clean['sort'] ?? '' ) ) {
			$clean['sort'] = 'name';
		}
		$key = md5( (string) wp_json_encode( $clean ) );
		if ( ! isset( $cache[ $key ] ) ) {
			$cache = array( $key => array_map( array( \Bookalia\Rest\CustomersController::class, 'allowed_numbers' ), ( new CustomerRepository() )->export_rows( $clean ) ) );
		}
		return array(
			'items' => array_slice( $cache[ $key ], ( max( 1, $page ) - 1 ) * $per_page, $per_page ),
			'found' => count( $cache[ $key ] ),
		);
	}

	/**
	 * A service's category name.
	 *
	 * @param array $service Service.
	 * @return string
	 */
	public static function category_name( array $service ): string {
		static $names = null;
		if ( null === $names ) {
			global $wpdb;
			$names = array();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One small read per download.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i', \Bookalia\Core\Migrations\Schema::table( 'categories' ) ), ARRAY_A ) as $row ) {
				$names[ (int) $row['id'] ] = (string) $row['name'];
			}
		}
		return $names[ (int) ( $service['category_id'] ?? 0 ) ] ?? '';
	}

	/**
	 * A Y-m-d day in a time zone, or null.
	 *
	 * @param string        $day  Day.
	 * @param \DateTimeZone $zone Zone.
	 * @return \DateTimeImmutable|null
	 */
	private static function day( string $day, \DateTimeZone $zone ): ?\DateTimeImmutable {
		$d = \DateTimeImmutable::createFromFormat( '!Y-m-d', $day, $zone );
		return $d && $d->format( 'Y-m-d' ) === $day ? $d : null;
	}

	/**
	 * The site currency.
	 *
	 * @return string
	 */
	public static function currency(): string {
		return (string) Plugin::instance()->settings()->get( 'general', 'currency' );
	}
}
