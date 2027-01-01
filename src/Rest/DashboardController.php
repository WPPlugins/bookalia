<?php
/**
 * REST route for the Dashboard numbers.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Visible;
use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingService;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Services\Money;
use DateTimeImmutable;
use DateTimeZone;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Only real numbers from the bookings. Add-ons can add more with the bookalia_dashboard filter.
 */
final class DashboardController extends Controller {

	/**
	 * Days in the Booked value chart.
	 */
	private const DAYS = 14;

	/**
	 * Services shown by name in the mix. The rest are grouped.
	 */
	private const MIX = 4;

	/**
	 * User meta with each person's own widget layout.
	 */
	public const LAYOUT_META = 'bookalia_dashboard_layout';

	/**
	 * Version of the saved layout. 1 was a plain list; 2 (group 61) keeps the list under
	 * "items" and starts with the greeting card, so older layouts get it once. 3 (group 120) makes
	 * the greeting a full width banner, adds the At a glance rows under it, and drops the widgets
	 * those rows and Lia's messages repeat (Today in numbers, Needs your attention). Customize can
	 * add them back.
	 */
	public const LAYOUT_VERSION = 3;

	/**
	 * Widgets the greeting and the At a glance rows repeat, dropped once by the version 3 move.
	 */
	public const REPEATS = array( 'kpis', 'attention' );

	/**
	 * Option with the team notes.
	 */
	public const NOTES_OPTION = 'bookalia_team_notes';

	/**
	 * Widget sizes: small, medium, large, full width.
	 */
	public const SIZES = array( 's', 'm', 'l', 'f' );

	/**
	 * The tiles in Today in numbers each person can show or hide.
	 */
	public const KPIS = array( 'today', 'value', 'pending', 'noshow', 'new', 'rebook' );

	/**
	 * Option with the owner's default layout for everyone who has not made their own.
	 */
	public const DEFAULT_OPTION = 'bookalia_dashboard_default';

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/dashboard',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'summary' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/layout',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_layout' ),
					// Saves only the signed-in person's own user meta (their dashboard layout).
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'reset_layout' ),
					// Deletes only the signed-in person's own user meta (their dashboard layout).
					'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
			)
		);
		// The owner's default layout for everyone (owner only, checked in the callback too).
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/default',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_default' ),
					// The default layout for everyone: owner only.
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'clear_default' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::MANAGE ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/widgets/(?P<id>[a-z0-9_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'widget' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
			)
		);
		// Lia's messages for the greeting, asked again every two minutes.
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/nudges',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'nudges' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/dashboard/notes',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'save_notes' ),
					// Notes are shared by everyone, so writing them needs Dashboard edit.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'edit' ) ),
					'args'                => array(
						'notes' => array(
							'type'     => 'string',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Lia's messages and the At a glance rows, fresh.
	 *
	 * @return \WP_REST_Response
	 */
	public function nudges() {
		\Bookalia\Dashboard\Facts::flush();
		return self::item_response(
			array(
				'nudges' => \Bookalia\Dashboard\Nudges::all(),
				'glance' => \Bookalia\Dashboard\Glance::data(),
			)
		);
	}

	/**
	 * One widget's own numbers (also of widgets from add-ons), kept for a few minutes.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function widget( WP_REST_Request $request ) {
		$data = \Bookalia\Dashboard\Widgets::data( self::str( $request['id'] ) );
		return is_wp_error( $data ) ? $data : self::item_response( $data );
	}

	/**
	 * Save the person's own widget layout: widget ids in order, each with a size.
	 *
	 * @param WP_REST_Request $request Request with layout.
	 * @return \WP_REST_Response
	 */
	public function save_layout( WP_REST_Request $request ) {
		$key   = \Bookalia\Core\Multisite::user_key( self::LAYOUT_META );
		$user  = get_current_user_id();
		$saved = get_user_meta( $user, $key, true );
		$saved = is_array( $saved ) ? $saved : array();
		// Widgets and tiles save on their own; what is left out keeps its value.
		if ( null !== $request->get_param( 'layout' ) ) {
			$layout = self::clean_layout( $request->get_param( 'layout' ) );
		} else {
			$layout = null !== self::saved_layout() ? self::saved_layout() : self::default_layout()['items'];
		}
		$kpis = null !== $request->get_param( 'kpis' ) ? self::clean_kpis( $request->get_param( 'kpis' ) ) : ( $saved['kpis'] ?? null );
		$row  = array(
			'v'     => self::LAYOUT_VERSION,
			'items' => (array) $layout,
		);
		if ( null !== $kpis ) {
			$row['kpis'] = self::clean_kpis( $kpis );
		}
		update_user_meta( $user, $key, $row );
		return self::item_response(
			array(
				'layout' => $row['items'],
				'kpis'   => $row['kpis'] ?? null,
			)
		);
	}

	/**
	 * Save a layout and tiles as the default for everyone who has not made their own.
	 *
	 * @param WP_REST_Request $request Request with layout and kpis.
	 * @return \WP_REST_Response
	 */
	public function save_default( WP_REST_Request $request ) {
		$row = array(
			'v'     => self::LAYOUT_VERSION,
			'items' => self::clean_layout( $request->get_param( 'layout' ) ),
			'kpis'  => null !== $request->get_param( 'kpis' ) ? self::clean_kpis( $request->get_param( 'kpis' ) ) : null,
		);
		update_option( self::DEFAULT_OPTION, $row, false );
		return self::item_response( $row );
	}

	/**
	 * Go back to Bookalia's own default for everyone.
	 *
	 * @return \WP_REST_Response
	 */
	public function clear_default() {
		delete_option( self::DEFAULT_OPTION );
		return self::item_response( self::default_layout() );
	}

	/**
	 * The owner's default layout and tiles, or nulls when there is none (Bookalia's own default).
	 *
	 * @return array{items: array|null, kpis: array|null}
	 */
	public static function default_layout(): array {
		$row = get_option( self::DEFAULT_OPTION );
		if ( ! is_array( $row ) ) {
			return array(
				'items' => null,
				'kpis'  => null,
			);
		}
		$items = self::clean_layout( $row );
		// A default saved before version 3 gets the banner and the At a glance rows too.
		if ( $items && (int) ( $row['v'] ?? 2 ) < 3 ) {
			$items = self::move_to_v3( $items );
		}
		return array(
			'items' => $items ? $items : null,
			'kpis'  => isset( $row['kpis'] ) && is_array( $row['kpis'] ) ? self::clean_kpis( $row['kpis'] ) : null,
		);
	}

	/**
	 * Known tile ids, in the order given, no repeats.
	 *
	 * @param mixed $raw Tile ids.
	 * @return string[]
	 */
	public static function clean_kpis( $raw ): array {
		$out = array();
		foreach ( (array) $raw as $id ) {
			$id = is_string( $id ) ? sanitize_key( $id ) : '';
			if ( in_array( $id, self::KPIS, true ) && ! in_array( $id, $out, true ) ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/**
	 * The tiles the person shows: their own choice, else the owner's default, else all (null).
	 *
	 * @return string[]|null
	 */
	private static function saved_kpis(): ?array {
		$saved = get_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( self::LAYOUT_META ), true );
		if ( is_array( $saved ) && isset( $saved['kpis'] ) && is_array( $saved['kpis'] ) ) {
			return self::clean_kpis( $saved['kpis'] );
		}
		return self::default_layout()['kpis'];
	}

	/**
	 * Go back to the default layout.
	 *
	 * @return \WP_REST_Response
	 */
	public function reset_layout() {
		delete_user_meta( get_current_user_id(), \Bookalia\Core\Multisite::user_key( self::LAYOUT_META ) );
		return self::item_response( array( 'layout' => null ) );
	}

	/**
	 * Save the team notes everyone on the Dashboard sees.
	 *
	 * @param WP_REST_Request $request Request with notes.
	 * @return \WP_REST_Response
	 */
	public function save_notes( WP_REST_Request $request ) {
		$notes = mb_substr( sanitize_textarea_field( self::str( $request->get_param( 'notes' ) ) ), 0, 5000 );
		update_option( self::NOTES_OPTION, $notes, false );
		return self::item_response( array( 'notes' => $notes ) );
	}

	/**
	 * A layout from the app, cleaned: known sizes, no repeats, at most 40 widgets.
	 * A minimised widget keeps `min` set to true.
	 *
	 * @param mixed $raw Raw layout.
	 * @return array<int, array{id: string, size: string, min?: bool}>
	 */
	public static function clean_layout( $raw ): array {
		if ( is_array( $raw ) && isset( $raw['items'] ) ) {
			$raw = $raw['items'];
		}
		$out  = array();
		$seen = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$id   = sanitize_key( self::str( $row['id'] ?? '' ) );
			$size = self::str( $row['size'] ?? '' );
			if ( '' === $id || isset( $seen[ $id ] ) || ! in_array( $size, self::SIZES, true ) ) {
				continue;
			}
			$seen[ $id ] = true;
			$item        = array(
				'id'   => $id,
				'size' => $size,
			);
			if ( ! empty( $row['min'] ) ) {
				$item['min'] = true;
			}
			$out[] = $item;
			if ( count( $out ) >= 40 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Every number on the Dashboard.
	 *
	 * @return \WP_REST_Response
	 */
	public function summary() {
		$repo     = ( new BookingRepository() )->seen();
		$currency = BookingService::currency();
		$zone     = AvailabilityLoader::timezone( '' );
		$now      = new DateTimeImmutable( 'now', $zone );
		$day      = $now->setTime( 0, 0 );
		$month    = $day->modify( 'first day of this month' );
		$tomorrow = $day->modify( '+1 day' );
		$first    = $day->modify( '-' . ( self::DAYS - 1 ) . ' days' );
		$from     = $first < $month ? $first : $month;

		$today = array_map( array( BookingsController::class, 'shape' ), $repo->range( self::utc( $day ), self::utc( $tomorrow ) ) );
		$live  = array_values(
			array_filter(
				$today,
				static fn( array $b ): bool => ! in_array( $b['status'], array( 'cancelled', 'no_show' ), true )
			)
		);
		$still = array_values(
			array_filter(
				$live,
				static fn( array $b ): bool => strtotime( (string) $b['start'] ) > $now->getTimestamp() && 'completed' !== $b['status']
			)
		);
		$value = (int) array_sum( array_column( $live, 'total_cents' ) );
		// The same day last week, for the change badges.
		$week_ago   = array_values(
			array_filter(
				array_map( array( BookingsController::class, 'shape' ), $repo->range( self::utc( $day->modify( '-7 days' ) ), self::utc( $day->modify( '-6 days' ) ) ) ),
				static fn( array $b ): bool => ! in_array( $b['status'], array( 'cancelled', 'no_show' ), true )
			)
		);
		$last_month = $month->modify( '-1 month' );
		$same_point = $last_month->add( $month->diff( $now ) );

		$due  = array_values( array_filter( $live, static fn( array $b ): bool => (int) $b['due_cents'] > 0 && 'paid' !== $b['pay_status'] ) );
		$next = $repo->next( self::utc( $now ) );

		// To the end of the month: the mix counts the whole month, the chart stops at today.
		$end  = $month->modify( '+1 month' );
		$rows = $repo->stats( self::utc( $from ), self::utc( $end > $tomorrow ? $end : $tomorrow ) );

		$data = array(
			'currency'        => $currency,
			'now'             => $now->format( 'H:i' ),
			'kpis'            => array(
				'today'         => count( $live ),
				'still'         => count( $still ),
				'value'         => Money::format( $value, $currency ),
				'pending'       => $repo->count_pending(),
				'new_customers' => self::new_customers( self::utc( $month ) ),
				'today_before'  => count( $week_ago ),
				'value_before'  => (int) array_sum( array_column( $week_ago, 'total_cents' ) ),
				'value_cents'   => $value,
				'new_before'    => self::new_customers( self::utc( $last_month ), self::utc( $same_point ) ),
				'missed_before' => self::missed_before( $live, $now ),
				'rebook'        => self::rebook_rate( $now ),
			),
			'today'           => array_map( array( self::class, 'row' ), $live ),
			'next'            => $next ? self::row( BookingsController::shape( $next ) ) + array( 'in_min' => max( 0, (int) ceil( ( strtotime( (string) $next['start'] ) - $now->getTimestamp() ) / 60 ) ) ) : null,
			'value'           => self::chart( $rows, $first, $zone, $currency ),
			'mix'             => self::mix( $rows, $month, $zone ),
			'unpaid'          => array(
				'count' => count( $due ),
				'total' => Money::format( (int) array_sum( array_column( $due, 'due_cents' ) ), $currency ),
			),
			'setup'           => array( 'services' => self::online_services() ),
			'activity'        => self::activity( $zone, $currency ),
			'top'             => self::top_customers( $currency ),
			'paid'            => self::payments_today( $day, $tomorrow, $currency ),
			'notes'           => (string) get_option( self::NOTES_OPTION, '' ),
			// The person's own layout, else the owner's default, else null (Bookalia's default).
			'layout'          => null !== self::saved_layout() ? self::saved_layout() : self::default_layout()['items'],
			'kpi_tiles'       => self::saved_kpis(),
			'can_set_default' => current_user_can( \Bookalia\Core\Capabilities::MANAGE ),
			'has_default'     => null !== self::default_layout()['items'],
			'default_layout'  => self::default_layout(),
			'widgets'         => \Bookalia\Dashboard\Widgets::states(),
			'nudges'          => \Bookalia\Dashboard\Nudges::all(),
			'glance'          => \Bookalia\Dashboard\Glance::data(),
			'name'            => self::first_name(),
		);
		$data = self::allowed( $data );

		/**
		 * Filter the Dashboard numbers. Add-ons can add their own widgets' data here.
		 *
		 * @param array $data Numbers.
		 */
		return self::item_response( (array) apply_filters( 'bookalia_dashboard', $data ) );
	}

	/**
	 * Leave out what the person may not see on the Dashboard: bookings, customers and money
	 * each follow the rights of their own screen.
	 *
	 * @param array $data Numbers.
	 * @return array
	 */
	private static function allowed( array $data ): array {
		$scoped = ! Visible::everything();
		if ( ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) ) {
			foreach ( array( 'today', 'still', 'pending', 'today_before', 'value_before', 'value_cents', 'missed_before' ) as $key ) {
				$data['kpis'][ $key ] = 0;
			}
			$data['kpis']['rebook'] = array(
				'rate'   => 0,
				'people' => 0,
			);
			$zero                   = Money::format( 0, (string) $data['currency'] );
			$data['kpis']['value']  = $zero;
			$data['today']          = array();
			$data['next']           = null;
			$data['activity']       = array();
			$data['mix']            = array(
				'total' => 0,
				'items' => array(),
			);
			$data['unpaid']         = array(
				'count' => 0,
				'total' => $zero,
			);
			$data['value']          = array(
				'days'  => array_map(
					static fn( array $d ): array => array(
						'date'  => $d['date'],
						'cents' => 0,
						'label' => $zero,
					),
					(array) $data['value']['days']
				),
				'total' => $zero,
			);
		}
		$people = current_user_can( Capabilities::cap( 'customers', 'view' ) );
		if ( $scoped || ! $people ) {
			$data['kpis']['new_customers'] = 0;
			$data['kpis']['new_before']    = 0;
			$data['kpis']['rebook']        = array(
				'rate'   => 0,
				'people' => 0,
			);
			$data['top']                   = array();
		}
		// What each customer spent and how often they came.
		if ( ! current_user_can( Capabilities::cap( 'payments', 'view' ) ) || ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) ) {
			$data['top'] = array();
		}
		// A user who only sees their own bookings gets no business wide lists.
		if ( $scoped ) {
			$data['activity'] = array();
		}
		if ( $scoped || ! current_user_can( Capabilities::cap( 'payments', 'view' ) ) ) {
			$data['paid'] = array();
		}
		return $data;
	}

	/**
	 * A booking as the Dashboard shows it.
	 *
	 * @param array $b Shaped booking.
	 * @return array
	 */
	private static function row( array $b ): array {
		return array(
			'id'           => (int) $b['id'],
			'time'         => (string) $b['time'],
			'customer'     => (string) $b['customer'],
			'service'      => (string) $b['service'],
			'staff'        => (string) $b['staff'],
			'status'       => (string) $b['status'],
			'status_label' => (string) $b['status_label'],
			'status_color' => (string) $b['status_color'],
			'duration_min' => (int) ( $b['duration_min'] ?? 0 ),
			'staff_id'     => (int) ( $b['staff_id'] ?? 0 ),
		);
	}

	/**
	 * The person's saved layout, or null for the default.
	 *
	 * @return array|null
	 */
	private static function saved_layout(): ?array {
		$user  = get_current_user_id();
		$saved = get_user_meta( $user, \Bookalia\Core\Multisite::user_key( self::LAYOUT_META ), true );
		if ( ! is_array( $saved ) ) {
			return null;
		}
		if ( (int) ( $saved['v'] ?? 1 ) < self::LAYOUT_VERSION ) {
			$saved = self::migrate_layout( $saved );
			update_user_meta( $user, \Bookalia\Core\Multisite::user_key( self::LAYOUT_META ), $saved );
		}
		return self::clean_layout( $saved );
	}

	/**
	 * Bring a saved layout up to the current version. Version 1 (a plain list) gets the greeting
	 * card first, unless it is already there. Sizes and order stay as the person left them.
	 *
	 * @param array $saved Saved layout, any version.
	 * @return array{v: int, items: array}
	 */
	public static function migrate_layout( array $saved ): array {
		$items = self::clean_layout( $saved );
		$from  = (int) ( $saved['v'] ?? 1 );
		if ( $from < 2 && ! in_array( 'hello', array_column( $items, 'id' ), true ) ) {
			array_unshift(
				$items,
				array(
					'id'   => 'hello',
					'size' => 'f',
				)
			);
		}
		if ( $from < 3 ) {
			$items = self::move_to_v3( $items );
		}
		return array(
			'v'     => self::LAYOUT_VERSION,
			'items' => array_slice( $items, 0, 40 ),
		);
	}

	/**
	 * Version 3: the greeting is a full width banner, the At a glance rows sit right under it,
	 * and the widgets they repeat leave. A greeting the person hid stays hidden.
	 *
	 * @param array $items Layout items.
	 * @return array
	 */
	public static function move_to_v3( array $items ): array {
		$items = array_values( array_filter( $items, static fn( $w ) => ! in_array( $w['id'], self::REPEATS, true ) ) );
		$at    = array_search( 'hello', array_column( $items, 'id' ), true );
		if ( false !== $at ) {
			$items[ $at ]['size'] = 'f';
		}
		if ( ! in_array( 'glance', array_column( $items, 'id' ), true ) ) {
			array_splice(
				$items,
				false === $at ? 0 : $at + 1,
				0,
				array(
					array(
						'id'   => 'glance',
						'size' => 'f',
					),
				)
			);
		}
		return $items;
	}

	/**
	 * The viewer's first name for the greeting.
	 *
	 * @return string
	 */
	private static function first_name(): string {
		$user = wp_get_current_user();
		$name = trim( (string) $user->first_name );
		return '' !== $name ? $name : (string) $user->display_name;
	}

	/**
	 * What happened lately, newest first: bookings made, moved, changed and paid.
	 *
	 * @param DateTimeZone $zone     Business time zone.
	 * @param string       $currency Currency.
	 * @param int          $limit    Most rows.
	 * @param int          $days     How many days back.
	 * @return array
	 */
	public static function activity( DateTimeZone $zone, string $currency, int $limit = 8, int $days = 7 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables, live feed.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT h.id, h.user_id, h.booking_id, h.action, h.details, h.created_at, TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) AS customer, COALESCE(s.name, '') AS service"
				. ' FROM %i h JOIN %i b ON b.id = h.booking_id LEFT JOIN %i c ON c.id = b.customer_id'
				. ' LEFT JOIN %i i ON i.booking_id = b.id LEFT JOIN %i s ON s.id = i.service_id'
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The condition from Visible is prepared or empty.
				. ' WHERE h.created_at >= %s' . Visible::sql( 'b.id' ) . ' ORDER BY h.id DESC LIMIT %d',
				Schema::table( 'booking_history' ),
				Schema::table( 'bookings' ),
				Schema::table( 'customers' ),
				Schema::table( 'booking_items' ),
				Schema::table( 'services' ),
				gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
				$limit
			),
			ARRAY_A
		);
		$utc = new DateTimeZone( 'UTC' );
		return array_map(
			static function ( array $row ) use ( $zone, $utc, $currency ): array {
				$details = json_decode( (string) $row['details'], true );
				$details = is_array( $details ) ? $details : array();
				$at      = ( new DateTimeImmutable( (string) $row['created_at'], $utc ) )->setTimezone( $zone );
				return array(
					'id'       => (int) $row['id'],
					'user'     => (int) $row['user_id'],
					'at'       => (string) $row['created_at'],
					'booking'  => (int) $row['booking_id'],
					'action'   => (string) $row['action'],
					'customer' => (string) $row['customer'],
					'service'  => (string) $row['service'],
					'from'     => (string) ( $details['from'] ?? '' ),
					'to'       => (string) ( $details['to'] ?? '' ),
					'amount'   => isset( $details['cents'] ) ? Money::format( (int) $details['cents'], $currency ) : '',
					'date'     => $at->format( 'Y-m-d' ),
					'time'     => $at->format( 'H:i' ),
				);
			},
			$rows
		);
	}

	/**
	 * The five customers who spent the most.
	 *
	 * @param string $currency Currency.
	 * @return array
	 */
	private static function top_customers( string $currency ): array {
		$page   = ( new CustomerRepository() )->list( array( 'sort' => 'spent' ), 1, 5 );
		$visits = self::visits( array_map( static fn( $c ) => (int) $c['id'], $page['items'] ) );
		$out    = array();
		foreach ( $page['items'] as $c ) {
			if ( (int) $c['spent_cents'] <= 0 ) {
				continue;
			}
			$out[] = array(
				'id'     => (int) $c['id'],
				'name'   => (string) $c['name'],
				'visits' => (int) ( $visits[ (int) $c['id'] ] ?? 0 ),
				'spent'  => Money::format( (int) $c['spent_cents'], $currency ),
			);
		}
		return $out;
	}

	/**
	 * Visits for Top customers, counted from the same bookings as the money spent: finished or
	 * past bookings, and paid ones, never cancelled or missed ones.
	 *
	 * @param int[] $ids Customer ids.
	 * @return array<int, int> id => visits.
	 */
	public static function visits( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Five customers, read once per dashboard load.
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The values are passed as one array.
				"SELECT customer_id, COUNT(*) AS n FROM %i WHERE customer_id IN ($in) AND status NOT IN ('cancelled','no_show','declined') AND (status = 'completed' OR start_utc <= %s OR paid_cents > 0) GROUP BY customer_id", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only %d placeholders.
				array_merge( array( Schema::table( 'bookings' ) ), $ids, array( gmdate( 'Y-m-d H:i:s' ) ) )
			),
			ARRAY_A
		);
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r['customer_id'] ] = (int) $r['n'];
		}
		return $out;
	}

	/**
	 * Money in today, by how people paid.
	 *
	 * @param DateTimeImmutable $day      Start of today, local.
	 * @param DateTimeImmutable $tomorrow Start of tomorrow, local.
	 * @param string            $currency Currency.
	 * @return array{total: string, count: int, rows: array}
	 */
	private static function payments_today( DateTimeImmutable $day, DateTimeImmutable $tomorrow, string $currency ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live numbers.
		$rows = (array) $wpdb->get_results(
			$wpdb->prepare(
				'SELECT method, COUNT(*) AS n, SUM(amount_cents) AS cents FROM %i WHERE status = %s AND paid_at_utc >= %s AND paid_at_utc < %s GROUP BY method ORDER BY cents DESC',
				Schema::table( 'payments' ),
				'paid',
				self::utc( $day ),
				self::utc( $tomorrow )
			),
			ARRAY_A
		);
		// Payments refunded in part: what stayed counts.
		$by = array_column( $rows, null, 'method' );
		foreach ( \Bookalia\Payments\Refunded::in_part( self::utc( $day ) ) as $r ) {
			if ( (string) $r['paid_at_utc'] < self::utc( $day ) || (string) $r['paid_at_utc'] >= self::utc( $tomorrow ) ) {
				continue;
			}
			$method        = (string) $r['method'];
			$by[ $method ] = array(
				'method' => $method,
				'n'      => (int) ( $by[ $method ]['n'] ?? 0 ) + 1,
				'cents'  => (int) ( $by[ $method ]['cents'] ?? 0 ) + $r['kept'],
			);
		}
		$rows = array_values( $by );
		usort( $rows, static fn( $a, $b ) => (int) $b['cents'] <=> (int) $a['cents'] );
		$total = (int) array_sum( array_column( $rows, 'cents' ) );
		return array(
			'total'       => Money::format( $total, $currency ),
			'total_cents' => $total,
			'count'       => (int) array_sum( array_column( $rows, 'n' ) ),
			'rows'        => array_map(
				static fn( array $r ): array => array(
					'method' => (string) $r['method'],
					'label'  => \Bookalia\Payments\PaymentLabels::method( (string) $r['method'] ),
					'cents'  => (int) $r['cents'],
					'amount' => Money::format( (int) $r['cents'], $currency ),
				),
				$rows
			),
		);
	}

	/**
	 * Booked value for each of the last days.
	 *
	 * @param array             $rows     Rows from BookingRepository::stats().
	 * @param DateTimeImmutable $first    First day, local.
	 * @param DateTimeZone      $zone     Business time zone.
	 * @param string            $currency Currency.
	 * @return array{days: array, total: string}
	 */
	private static function chart( array $rows, DateTimeImmutable $first, DateTimeZone $zone, string $currency ): array {
		$sums = array();
		for ( $i = 0; $i < self::DAYS; $i++ ) {
			$sums[ $first->modify( '+' . $i . ' days' )->format( 'Y-m-d' ) ] = 0;
		}
		foreach ( $rows as $row ) {
			$key = self::local_day( (string) $row['start_utc'], $zone );
			if ( isset( $sums[ $key ] ) ) {
				$sums[ $key ] += (int) $row['total_cents'];
			}
		}
		$days = array();
		foreach ( $sums as $date => $cents ) {
			$days[] = array(
				'date'  => $date,
				'cents' => $cents,
				'label' => Money::format( $cents, $currency ),
			);
		}
		return array(
			'days'  => $days,
			'total' => Money::format( (int) array_sum( $sums ), $currency ),
		);
	}

	/**
	 * Bookings per service this month, busiest first, with the rest grouped.
	 *
	 * @param array             $rows  Rows from BookingRepository::stats().
	 * @param DateTimeImmutable $month First day of the month, local.
	 * @param DateTimeZone      $zone  Business time zone.
	 * @return array{total: int, items: array}
	 */
	private static function mix( array $rows, DateTimeImmutable $month, DateTimeZone $zone ): array {
		$start  = $month->format( 'Y-m-d' );
		$counts = array();
		foreach ( $rows as $row ) {
			if ( self::local_day( (string) $row['start_utc'], $zone ) >= $start ) {
				$name            = (string) $row['service_name'];
				$counts[ $name ] = ( $counts[ $name ] ?? 0 ) + 1;
			}
		}
		arsort( $counts );
		$total = (int) array_sum( $counts );
		$items = array();
		foreach ( array_slice( $counts, 0, self::MIX, true ) as $name => $count ) {
			$items[] = array(
				'name'  => (string) $name,
				'count' => $count,
			);
		}
		$rest = $total - (int) array_sum( array_column( $items, 'count' ) );
		if ( $rest > 0 ) {
			$items[] = array(
				'name'  => '',
				'count' => $rest,
			);
		}
		return array(
			'total' => $total,
			'items' => $items,
		);
	}

	/**
	 * Customers added since a time (and before another, when given).
	 *
	 * @param string $since UTC.
	 * @param string $until UTC, or empty for up to now.
	 * @return int
	 */
	private static function new_customers( string $since, string $until = '' ): int {
		global $wpdb;
		if ( '' !== $until ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live numbers.
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND created_at < %s AND status <> 'deleted'", Schema::table( 'customers' ), $since, $until ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live numbers.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE created_at >= %s AND status <> 'deleted'", Schema::table( 'customers' ), $since ) );
	}

	/**
	 * Bookings still to come today whose customer missed a visit before.
	 *
	 * @param array             $live Today's bookings.
	 * @param DateTimeImmutable $now  Now.
	 * @return int
	 */
	private static function missed_before( array $live, DateTimeImmutable $now ): int {
		$ids = array();
		foreach ( $live as $b ) {
			if ( (int) $b['customer_id'] > 0 && strtotime( (string) $b['start'] ) > $now->getTimestamp() && 'completed' !== $b['status'] ) {
				$ids[] = (int) $b['customer_id'];
			}
		}
		if ( ! $ids ) {
			return 0;
		}
		global $wpdb;
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table, live numbers; $in only holds %d placeholders.
		$missed = (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT customer_id FROM %i WHERE status = 'no_show' AND customer_id IN ($in)", array_merge( array( Schema::table( 'bookings' ) ), $ids ) ) );
		$missed = array_map( 'intval', $missed );
		return count( array_filter( $ids, static fn( int $id ): bool => in_array( $id, $missed, true ) ) );
	}

	/**
	 * Of the people who came 1 to 4 months ago, the share who booked again after that visit.
	 *
	 * @param DateTimeImmutable $now Now.
	 * @return array{rate: int, people: int}
	 */
	private static function rebook_rate( DateTimeImmutable $now ): array {
		global $wpdb;
		$table = Schema::table( 'bookings' );
		$from  = self::utc( $now->modify( '-120 days' ) );
		$to    = self::utc( $now->modify( '-30 days' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live numbers.
		$row    = (array) $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS people, SUM( EXISTS( SELECT 1 FROM %i b2 WHERE b2.customer_id = v.customer_id AND b2.start_utc > v.last_visit AND b2.status NOT IN ('cancelled','no_show') ) ) AS again FROM ( SELECT customer_id, MIN(start_utc) AS last_visit FROM %i WHERE customer_id IS NOT NULL AND start_utc >= %s AND start_utc < %s AND status NOT IN ('cancelled','no_show') GROUP BY customer_id ) v",
				$table,
				$table,
				$from,
				$to
			),
			ARRAY_A
		);
		$people = (int) ( $row['people'] ?? 0 );
		return array(
			'rate'   => $people ? (int) round( 100 * (int) ( $row['again'] ?? 0 ) / $people ) : 0,
			'people' => $people,
		);
	}

	/**
	 * Services customers can book on the website.
	 *
	 * @return int
	 */
	private static function online_services(): int {
		return \Bookalia\Services\ServiceRepository::count_online();
	}

	/**
	 * The local day of a UTC time.
	 *
	 * @param string       $utc  UTC time.
	 * @param DateTimeZone $zone Business time zone.
	 * @return string Y-m-d.
	 */
	private static function local_day( string $utc, DateTimeZone $zone ): string {
		return ( new DateTimeImmutable( $utc, new DateTimeZone( 'UTC' ) ) )->setTimezone( $zone )->format( 'Y-m-d' );
	}

	/**
	 * A time as UTC for the database.
	 *
	 * @param DateTimeImmutable $time Time.
	 * @return string
	 */
	private static function utc( DateTimeImmutable $time ): string {
		return $time->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}
}
