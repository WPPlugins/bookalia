<?php
/**
 * REST routes for the Payments page.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Visible;
use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Bookings\BookingService;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Files\Csv;
use Bookalia\Payments\PaymentLabels;
use Bookalia\Services\Money;
use DateTimeImmutable;
use DateTimeZone;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /payments and GET /payments/export: the list of payments, read only.
 */
final class PaymentsController extends Controller {

	/**
	 * Tabs: key => payment states ("" means any).
	 */
	public const TABS = array(
		'all'     => array(),
		'paid'    => array( 'paid', 'partly_refunded' ),
		'waiting' => array( 'pending' ),
		'failed'  => array( 'failed', 'replaced' ),
	);

	/**
	 * Tabs and the payment states each one shows. Add-ons can add Refunds.
	 *
	 * @return array<string, string[]>
	 */
	public static function tabs(): array {
		/**
		 * Filter the Payments tabs: tab key => payment states.
		 *
		 * @param array<string, string[]> $tabs Tabs.
		 */
		return (array) apply_filters( 'bookalia_payments_tabs', self::TABS );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$args = array(
			'tab'     => array(
				'type'    => 'string',
				'default' => 'all',
				'enum'    => array_keys( self::tabs() ),
			),
			'search'  => array(
				'type'              => 'string',
				'default'           => '',
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'method'  => array(
				'type'    => 'string',
				'default' => '',
				'pattern' => '^[a-z0-9_]*$',
			),
			'when'    => array(
				'type'    => 'string',
				'default' => '',
				'enum'    => array( '', 'today', 'week', 'month' ),
			),
			// Payments for bookings with this service.
			'service' => array(
				'type'    => 'string',
				'default' => '',
				'pattern' => '^\\d{0,9}$',
			),
		);
		register_rest_route(
			self::NAMESPACE,
			'/payments',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'payments', 'view' ) ),
					'args'                => array_merge( $this->list_args(), $args ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/payments/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'payments', 'view' ) ),
					'args'                => $args,
				),
			)
		);
	}

	/**
	 * A page of payments with the totals and tab counts.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$page                 = max( 1, (int) $request['page'] );
		$per_page             = max( 1, (int) $request['per_page'] );
		list( $where, $args ) = self::where( $request, true );
		$rows                 = self::rows( $where, $args, $per_page, ( $page - 1 ) * $per_page );

		$counts          = array();
		list( $bw, $ba ) = self::where( $request, false );
		foreach ( array_keys( self::tabs() ) as $tab ) {
			list( $tw, $targ ) = self::tab_where( $tab );
			$counts[ $tab ]    = self::count( array_merge( $bw, $tw ), array_merge( $ba, $targ ) );
		}

		$response        = self::list_response( array_map( array( self::class, 'shape' ), $rows ), self::count( $where, $args ), self::count( ...self::seen() ), $page, $per_page );
		$data            = $response->get_data();
		$data['counts']  = $counts;
		$data['tiles']   = self::tiles();
		$data['methods'] = self::methods();
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Download the payments that match the filters as a CSV file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function export( WP_REST_Request $request ) {
		if ( ! \Bookalia\Export\Datasets::can_export() ) {
			return new \WP_Error( 'bookalia_forbidden', __( 'You do not have permission to download data.', 'bookalia' ), array( 'status' => 403 ) );
		}
		list( $where, $args ) = self::where( $request, true );
		$out                  = array(
			array(
				__( 'Date', 'bookalia' ),
				bookalia_term( 'customer', 'singular', true ),
				__( 'Email', 'bookalia' ),
				__( 'What', 'bookalia' ),
				sprintf( /* translators: %s: business word, like service or client. */ __( '%s code', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				__( 'Method', 'bookalia' ),
				__( 'Status', 'bookalia' ),
				__( 'Amount', 'bookalia' ),
				__( 'Currency', 'bookalia' ),
			),
		);
		foreach ( self::rows( $where, $args, 5000, 0 ) as $row ) {
			$p     = self::shape( $row );
			$out[] = array( $p['date'] . ' ' . $p['time'], $p['customer'], $p['email'], $p['service'], $p['code'], $p['method_label'], $p['status_label'], \Bookalia\Services\Money::to_plain( (int) $p['amount_cents'], (string) $p['currency'] ), $p['currency'] );
		}
		$response = new WP_REST_Response( Csv::write( $out ), 200 );
		$response->header( 'Content-Type', 'text/csv; charset=utf-8' );
		$response->header( 'Content-Disposition', 'attachment; filename="bookalia-payments-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( CustomersController::FILE_HEADER, '1' );
		if ( ! has_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( CustomersController::class, 'serve_file' ), 10, 2 );
		}
		return $response;
	}

	/**
	 * A payment for the app.
	 *
	 * @param array $row Joined row.
	 * @return array
	 */
	public static function shape( array $row ): array {
		$zone = AvailabilityLoader::timezone( '' );
		$when = (string) ( $row['paid_at_utc'] ? $row['paid_at_utc'] : $row['created_at'] );
		$at   = ( new DateTimeImmutable( $when, new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone );
		$item = array(
			'id'             => (int) $row['id'],
			'booking_id'     => (int) $row['booking_id'],
			'code'           => (string) $row['code'],
			'customer_id'    => (int) $row['customer_id'],
			'customer'       => trim( (string) $row['customer'] ),
			// The email is customer data, not part of the payment.
			'email'          => current_user_can( Capabilities::cap( 'customers', 'view' ) ) ? (string) ( $row['email'] ?? '' ) : '',
			'service'        => (string) $row['service'],
			'method'         => (string) $row['method'],
			'method_label'   => PaymentLabels::method( (string) $row['method'] ),
			'status'         => (string) $row['status'],
			'status_label'   => PaymentLabels::status( (string) $row['status'] ),
			'amount_cents'   => (int) $row['amount_cents'],
			'amount'         => Money::format( (int) $row['amount_cents'], (string) $row['currency'] ),
			// What went back to the customer.
			'refunded_cents' => \Bookalia\Payments\Refunded::cents( $row ),
			'currency'       => (string) $row['currency'],
			'date'           => $at->format( 'Y-m-d' ),
			'time'           => $at->format( 'H:i' ),
		);

		/**
		 * One payment for the Payments page. Add-ons can add what was refunded and what can be done.
		 *
		 * @param array $item Payment.
		 * @param array $row  Database row.
		 */
		return (array) apply_filters( 'bookalia_payment_item', $item, $row );
	}

	/**
	 * WHERE parts for the filters, with or without the tab.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool            $tab     Add the tab.
	 * @return array{0: string[], 1: array}
	 */
	private static function where( WP_REST_Request $request, bool $tab ): array {
		global $wpdb;
		list( $where, $args ) = self::seen();

		$search = trim( self::str( $request['search'] ) );
		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			$part = "CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, '')) LIKE %s OR s.name LIKE %s OR b.code LIKE %s";
			array_push( $args, $like, $like, $like );
			// No finding by an email the person may not see.
			if ( current_user_can( Capabilities::cap( 'customers', 'view' ) ) ) {
				$part  .= ' OR c.email LIKE %s';
				$args[] = $like;
			}
			$where[] = '(' . $part . ')';
		}
		$method = self::str( $request['method'] );
		if ( '' !== $method ) {
			$where[] = 'p.method = %s';
			$args[]  = $method;
		}
		$when = self::str( $request['when'] );
		if ( '' !== $when ) {
			$zone  = AvailabilityLoader::timezone( '' );
			$start = new DateTimeImmutable( 'today', $zone );
			if ( 'week' === $when ) {
				$start = $start->modify( '-6 days' );
			} elseif ( 'month' === $when ) {
				$start = $start->modify( 'first day of this month' );
			}
			$where[] = 'COALESCE(p.paid_at_utc, p.created_at) >= %s';
			$args[]  = $start->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}
		$service = (int) $request['service'];
		if ( $service > 0 ) {
			$where[] = 'p.booking_id IN (SELECT booking_id FROM %i WHERE service_id = %d)';
			array_push( $args, Schema::table( 'booking_items' ), $service );
		}
		if ( $tab ) {
			list( $tw, $ta ) = self::tab_where( self::str( $request['tab'] ) );
			$where           = array_merge( $where, $tw );
			$args            = array_merge( $args, $ta );
		}
		return array( $where, $args );
	}

	/**
	 * WHERE part: payments for the bookings the current user sees.
	 *
	 * @return array{0: string[], 1: array}
	 */
	private static function seen(): array {
		$seen = Visible::condition( 'p.booking_id' );
		return array( '' === $seen ? array() : array( $seen ), array() );
	}

	/**
	 * WHERE part for a tab.
	 *
	 * @param string $tab Tab key.
	 * @return array{0: string[], 1: array}
	 */
	private static function tab_where( string $tab ): array {
		$states = self::tabs()[ $tab ] ?? array();
		if ( ! $states ) {
			return array( array(), array() );
		}
		return array( array( 'p.status IN (' . implode( ',', array_fill( 0, count( $states ), '%s' ) ) . ')' ), $states );
	}

	/**
	 * The FROM part with the joins.
	 *
	 * @return string
	 */
	private static function from(): string {
		return ' FROM %i p LEFT JOIN %i b ON b.id = p.booking_id LEFT JOIN %i c ON c.id = p.customer_id'
			. ' LEFT JOIN (SELECT booking_id, MIN(service_id) AS service_id FROM %i GROUP BY booking_id) i ON i.booking_id = p.booking_id LEFT JOIN %i s ON s.id = i.service_id';
	}

	/**
	 * Tables for from().
	 *
	 * @return string[]
	 */
	private static function tables(): array {
		return array( Schema::table( 'payments' ), Schema::table( 'bookings' ), Schema::table( 'customers' ), Schema::table( 'booking_items' ), Schema::table( 'services' ) );
	}

	/**
	 * Payment rows, newest first.
	 *
	 * @param string[] $where  WHERE parts.
	 * @param array    $args   Values.
	 * @param int      $limit  Rows.
	 * @param int      $offset Rows to skip.
	 * @return array
	 */
	private static function rows( array $where, array $args, int $limit, int $offset ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where only holds fixed text with placeholders from where() and tab_where(); every value goes through prepare. Own tables, live list.
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.*, COALESCE(b.code, '') AS code, CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, '')) AS customer, COALESCE(c.email, '') AS email, COALESCE(s.name, '') AS service"
					. self::from() . ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' ) . ' ORDER BY COALESCE(p.paid_at_utc, p.created_at) DESC, p.id DESC LIMIT %d OFFSET %d',
				array_merge( self::tables(), $args, array( $limit, $offset ) )
			),
			ARRAY_A
		);
		// phpcs:enable
	}

	/**
	 * How many payments match.
	 *
	 * @param string[] $where WHERE parts.
	 * @param array    $args  Values.
	 * @return int
	 */
	private static function count( array $where, array $args ): int {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where only holds fixed text with placeholders from where() and tab_where(); every value goes through prepare. Own tables, live count.
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*)' . self::from() . ( $where ? ' WHERE ' . implode( ' AND ', $where ) : '' ), array_merge( self::tables(), $args ) ) );
	}

	/**
	 * The numbers on top: this month, today, waiting online and still to pay.
	 *
	 * @return array
	 */
	private static function tiles(): array {
		global $wpdb;
		$currency = BookingService::currency();
		$zone     = AvailabilityLoader::timezone( '' );
		$utc      = new DateTimeZone( 'UTC' );
		$today    = new DateTimeImmutable( 'today', $zone );
		$month    = $today->modify( 'first day of this month' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$day      = $today->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$table    = Schema::table( 'payments' );

		$pays = Visible::sql( 'p.booking_id' );
		$seen = Visible::sql( 'b.id' );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables, live numbers. The conditions from Visible are prepared or empty.
		$m = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(p.amount_cents), 0) AS cents FROM %i p WHERE p.status = %s AND p.paid_at_utc >= %s{$pays}", $table, 'paid', $month ), ARRAY_A );
		$d = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(p.amount_cents), 0) AS cents FROM %i p WHERE p.status = %s AND p.paid_at_utc >= %s{$pays}", $table, 'paid', $day ), ARRAY_A );
		// What stayed of payments refunded in part.
		foreach ( array( $month, $day ) as $i => $since ) {
			$part = \Bookalia\Payments\Refunded::kept( $since );
			if ( 0 === $i ) {
				$m = array(
					'n'     => (int) ( $m['n'] ?? 0 ) + $part['count'],
					'cents' => (int) ( $m['cents'] ?? 0 ) + $part['cents'],
				);
			} else {
				$d = array(
					'n'     => (int) ( $d['n'] ?? 0 ) + $part['count'],
					'cents' => (int) ( $d['cents'] ?? 0 ) + $part['cents'],
				);
			}
		}
		$w = (array) $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, COALESCE(SUM(p.amount_cents), 0) AS cents FROM %i p WHERE p.status = %s{$pays}", $table, 'pending' ), ARRAY_A );
		$u = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS n, COALESCE(SUM(b.total_cents - b.paid_cents), 0) AS cents FROM %i b WHERE b.total_cents > b.paid_cents AND b.status NOT IN ('cancelled', 'no_show', 'rejected', 'declined', 'expired') AND b.start_utc >= %s{$seen}",
				Schema::table( 'bookings' ),
				$day
			),
			ARRAY_A
		);
		// phpcs:enable
		$tiles = array(
			array(
				'key'   => 'month',
				'label' => __( 'Paid this month', 'bookalia' ),
				'value' => Money::format( (int) ( $m['cents'] ?? 0 ), $currency ),
				/* translators: %d: payments. */
				'note'  => sprintf( _n( '%d payment', '%d payments', (int) ( $m['n'] ?? 0 ), 'bookalia' ), (int) ( $m['n'] ?? 0 ) ),
			),
			array(
				'key'   => 'today',
				'label' => __( 'Paid today', 'bookalia' ),
				'value' => Money::format( (int) ( $d['cents'] ?? 0 ), $currency ),
				/* translators: %d: payments. */
				'note'  => sprintf( _n( '%d payment', '%d payments', (int) ( $d['n'] ?? 0 ), 'bookalia' ), (int) ( $d['n'] ?? 0 ) ),
			),
			array(
				'key'   => 'waiting',
				'label' => __( 'Waiting online', 'bookalia' ),
				'value' => Money::format( (int) ( $w['cents'] ?? 0 ), $currency ),
				'note'  => __( 'Started with Stripe or PayPal, not finished yet', 'bookalia' ),
			),
			array(
				'key'   => 'due',
				'label' => __( 'Still to pay', 'bookalia' ),
				'value' => Money::format( (int) ( $u['cents'] ?? 0 ), $currency ),
				/* translators: %d: bookings. */
				'note'  => sprintf( _n( 'For %d booking from today on', 'For %d bookings from today on', (int) ( $u['n'] ?? 0 ), 'bookalia' ), (int) ( $u['n'] ?? 0 ) ),
			),
		);

		/**
		 * The numbers on top of the Payments page. Add-ons can add refunds and deposits.
		 *
		 * @param array $tiles Tiles: key, label, value, note.
		 */
		return (array) apply_filters( 'bookalia_payments_tiles', $tiles );
	}

	/**
	 * Payment methods used so far, for the filter.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private static function methods(): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
		$keys = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT method FROM %i WHERE method <> '' ORDER BY method", Schema::table( 'payments' ) ) );
		return array_map( static fn( $k ): array => array( (string) $k, PaymentLabels::method( (string) $k ) ), $keys );
	}
}
