<?php
/**
 * REST routes for service extras.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Services\ExtraRepository;
use Bookalia\Services\ExtraValidator;
use Bookalia\Services\Money;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Add-ons customers pick when they book. Only registered while the
 * Service extras module is on (see Routes::controllers()).
 */
final class ExtrasController extends Controller {

	/**
	 * Repository.
	 *
	 * @var ExtraRepository
	 */
	private ExtraRepository $repo;

	/**
	 * Set up the controller.
	 *
	 * @param ExtraRepository|null $repo Repository. Leave out for the default.
	 */
	public function __construct( ?ExtraRepository $repo = null ) {
		$this->repo = $repo ? $repo : new ExtraRepository();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/extras',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'view' ) ),
					'args'                => array(
						'search' => array(
							'type'              => 'string',
							'default'           => '',
							'validate_callback' => 'rest_validate_request_arg',
							'sanitize_callback' => 'sanitize_text_field',
						),
					),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					// A new extra is put on services that exist already, which changes them.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'add' ) ) && current_user_can( Capabilities::cap( 'services', 'edit' ) ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/extras/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'edit' ) ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'delete' ) ),
				),
			)
		);
	}

	/**
	 * Every extra in order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$result = $this->repo->list( self::str( $request['search'] ) );
		return self::list_response( array_map( array( $this, 'prepare' ), $result['items'] ), $result['found'], $result['total'], 1, max( 1, $result['found'] ) );
	}

	/**
	 * One extra.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$extra = $this->repo->find( (int) $request['id'] );
		return $extra ? self::item_response( $this->prepare( $extra ) ) : self::extra_not_found();
	}

	/**
	 * Add an extra.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$input  = $this->clean_input( $request );
		$extra  = array_merge(
			array(
				'name'         => '',
				'description'  => '',
				'price_cents'  => null,
				'duration_min' => 0,
				'min_qty'      => 0,
				'max_qty'      => 1,
				'status'       => 'active',
				'service_ids'  => array(),
			),
			$input
		);
		$errors = ExtraValidator::validate( $extra, $this->repo->count_rows( 'services' ) );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		$id = $this->repo->save( $extra );
		if ( ! $id ) {
			return self::save_failed();
		}
		return self::item_response( $this->prepare( (array) $this->repo->find( $id ) ), 201 );
	}

	/**
	 * Change an extra. Only the fields sent are changed, so the On switch can
	 * send just the status.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::extra_not_found();
		}
		$input  = $this->clean_input( $request );
		$errors = ExtraValidator::validate( array_merge( $existing, $input ), $this->repo->count_rows( 'services' ) );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		if ( ! $this->repo->save( $input, $id ) ) {
			return self::save_failed();
		}
		return self::item_response( $this->prepare( (array) $this->repo->find( $id ) ) );
	}

	/**
	 * Delete an extra.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::extra_not_found();
		}
		// The services that have it lose it, which changes them.
		if ( ! empty( $existing['service_ids'] ) && ! current_user_can( Capabilities::cap( 'services', 'edit' ) ) ) {
			return new WP_Error( 'bookalia_forbidden', sprintf( /* translators: %s: business word, like bookings. */ __( 'You do not have permission to change %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ), array( 'status' => 403 ) );
		}
		$this->repo->delete( $id );
		return self::item_response(
			array(
				'deleted'  => true,
				'previous' => $this->prepare( $existing ),
			)
		);
	}

	/**
	 * Add the shown price.
	 *
	 * @param array $extra Extra from the repository.
	 * @return array
	 */
	public function prepare( array $extra ): array {
		$currency               = ServicesController::currency();
		$extra['price']         = Money::to_decimal( $extra['price_cents'], $currency );
		$extra['price_display'] = Money::format( $extra['price_cents'], $currency );
		// How often it was sold is for people who may see all bookings.
		if ( isset( $extra['sold_month'] ) && ( ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) || ! \Bookalia\Core\Visible::everything() ) ) {
			$extra['sold_month'] = 0;
		}
		return $extra;
	}

	/**
	 * Cleaned input with service ids that really exist.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private function clean_input( WP_REST_Request $request ): array {
		$input = ExtraValidator::clean( $request->get_params(), ServicesController::currency() );
		if ( isset( $input['service_ids'] ) ) {
			$input['service_ids'] = $this->repo->existing_ids( 'services', $input['service_ids'] );
		}
		return $input;
	}

	/**
	 * No extra with this id.
	 *
	 * @return WP_Error
	 */
	private static function extra_not_found(): WP_Error {
		return self::not_found( __( 'We could not find this extra.', 'bookalia' ) );
	}

	/**
	 * The database did not save.
	 *
	 * @return WP_Error
	 */
	private static function save_failed(): WP_Error {
		return new WP_Error( 'bookalia_save_failed', __( 'We could not save this extra. Try again.', 'bookalia' ), array( 'status' => 500 ) );
	}
}
