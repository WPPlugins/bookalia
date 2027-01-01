<?php
/**
 * REST route for the search box in the top bar.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Core\Capabilities;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Services\ServiceRepository;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Finds customers, bookings and services by name, email, phone or booking code. Each
 * kind only shows to people who can see that area.
 */
final class SearchController extends Controller {

	/**
	 * Results per kind.
	 */
	private const LIMIT = 5;

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/search',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'search' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
					'args'                => array(
						'q'     => array(
							'type'              => 'string',
							'required'          => true,
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'scope' => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'customers', 'bookings', 'services' ),
							'default' => 'all',
						),
					),
				),
			)
		);
	}

	/**
	 * Search.
	 *
	 * @param WP_REST_Request $request Request with q and scope.
	 * @return \WP_REST_Response
	 */
	public function search( WP_REST_Request $request ) {
		$q     = mb_substr( trim( self::str( $request->get_param( 'q' ) ) ), 0, 100 );
		$scope = self::str( $request->get_param( 'scope' ) );
		$out   = array(
			'customers' => array(),
			'bookings'  => array(),
			'services'  => array(),
		);
		if ( mb_strlen( $q ) < 2 ) {
			return self::item_response( $out );
		}
		$want = static function ( string $kind, string $area ) use ( $scope ): bool {
			return ( 'all' === $scope || $kind === $scope ) && current_user_can( Capabilities::cap( $area, 'view' ) );
		};

		if ( $want( 'customers', 'customers' ) ) {
			foreach ( ( new CustomerRepository() )->list( array( 'search' => $q ), 1, self::LIMIT )['items'] as $c ) {
				$out['customers'][] = array(
					'id'   => (int) $c['id'],
					'name' => (string) $c['name'],
					'sub'  => implode( ' · ', array_filter( array( (string) $c['email'], (string) $c['mobile'] ) ) ),
				);
			}
		}
		if ( $want( 'bookings', 'bookings' ) ) {
			foreach ( ( new BookingRepository() )->seen()->list( array( 'search' => $q ), 1, self::LIMIT )['items'] as $b ) {
				$out['bookings'][] = array(
					'id'       => (int) $b['id'],
					'code'     => (string) $b['code'],
					'customer' => (string) $b['customer'],
					'service'  => (string) $b['service'],
					'date'     => (string) $b['date'],
					'time'     => (string) $b['time'],
				);
			}
		}
		if ( $want( 'services', 'services' ) ) {
			foreach ( ( new ServiceRepository() )->list( $q, 0, '', 1, self::LIMIT )['items'] as $s ) {
				$out['services'][] = array(
					'id'     => (int) $s['id'],
					'name'   => (string) $s['name'],
					'price'  => (int) $s['price_cents'],
					'length' => (int) $s['duration_min'],
				);
			}
		}
		return self::item_response( $out );
	}
}
