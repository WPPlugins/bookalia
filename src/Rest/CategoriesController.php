<?php
/**
 * REST routes for service categories.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Services\CategoryRepository;
use Bookalia\Services\CategoryValidator;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Categories group services. Their order is the order on the booking page.
 */
final class CategoriesController extends Controller {

	/**
	 * Repository.
	 *
	 * @var CategoryRepository
	 */
	private CategoryRepository $repo;

	/**
	 * Set up the controller.
	 *
	 * @param CategoryRepository|null $repo Repository. Leave out for the default.
	 */
	public function __construct( ?CategoryRepository $repo = null ) {
		$this->repo = $repo ? $repo : new CategoryRepository();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/categories',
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
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'add' ) ),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/categories/(?P<id>\d+)',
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

		register_rest_route(
			self::NAMESPACE,
			'/categories/reorder',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'reorder' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'edit' ) ),
				'args'                => array(
					'ids' => array(
						'type'     => 'array',
						'required' => true,
						'items'    => array( 'type' => 'integer' ),
					),
				),
			)
		);
	}

	/**
	 * Every category in order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$result = $this->repo->list( self::str( $request['search'] ) );
		return self::list_response( $result['items'], $result['found'], $result['total'], 1, max( 1, $result['found'] ) );
	}

	/**
	 * One category.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$category = $this->repo->find( (int) $request['id'] );
		return $category ? self::item_response( $category ) : self::category_not_found();
	}

	/**
	 * Add a category. It goes last.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$input    = CategoryValidator::clean( $request->get_params() );
		$category = array_merge(
			array(
				'parent_id'   => 0,
				'name'        => '',
				'color'       => CategoryValidator::COLORS[0],
				'description' => '',
				'show_online' => true,
			),
			$input
		);
		$errors   = CategoryValidator::validate( $category, $this->repo->name_taken( $category['name'] ), $this->parent_problem( 0, (int) $category['parent_id'] ) );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		$id = $this->repo->save( $category );
		if ( ! $id ) {
			return self::save_failed();
		}
		return self::item_response( (array) $this->repo->find( $id ), 201 );
	}

	/**
	 * Change a category. Only the fields sent are changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::category_not_found();
		}
		$input  = CategoryValidator::clean( $request->get_params() );
		$parent = array_key_exists( 'parent_id', $input ) ? $this->parent_problem( $id, (int) $input['parent_id'] ) : '';
		$errors = CategoryValidator::validate( array_merge( $existing, $input ), $this->repo->name_taken( (string) ( $input['name'] ?? $existing['name'] ), $id ), $parent );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		if ( ! $this->repo->save( $input, $id ) ) {
			return self::save_failed();
		}
		return self::item_response( (array) $this->repo->find( $id ) );
	}

	/**
	 * Delete an empty category. Its subcategories become main categories.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::category_not_found();
		}
		$count = $this->repo->service_count( $id );
		if ( $count > 0 ) {
			return new WP_Error(
				'bookalia_category_in_use',
				sprintf(
					/* translators: 1: category name, 2: how many services. */
					_n( '%1$s still has %2$d service. Move it to another category first.', '%1$s still has %2$d services. Move them to another category first.', $count, 'bookalia' ),
					$existing['name'],
					$count
				),
				array( 'status' => 409 )
			);
		}
		// Its subcategories move to the top, which changes them.
		if ( $this->repo->has_children( $id ) && ! current_user_can( Capabilities::cap( 'services', 'edit' ) ) ) {
			return new WP_Error( 'bookalia_forbidden', sprintf( /* translators: %s: business word, like bookings. */ __( 'You do not have permission to change %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ), array( 'status' => 403 ) );
		}
		$this->repo->delete( $id );
		return self::item_response(
			array(
				'deleted'  => true,
				'previous' => $existing,
			)
		);
	}

	/**
	 * Save a new order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function reorder( WP_REST_Request $request ) {
		$this->repo->reorder( CategoryValidator::order( $request['ids'], $this->repo->ordered_ids() ) );
		$result = $this->repo->list();
		return self::list_response( $result['items'], $result['found'], $result['total'], 1, max( 1, $result['found'] ) );
	}

	/**
	 * Why this parent cannot be used, or ''.
	 *
	 * @param int $id        Category being saved, or 0.
	 * @param int $parent_id Parent asked for.
	 * @return string
	 */
	private function parent_problem( int $id, int $parent_id ): string {
		if ( 0 === $parent_id ) {
			return '';
		}
		return CategoryValidator::parent_problem( $id, $parent_id, $this->repo->find( $parent_id ), $id ? count( $this->repo->child_ids( $id ) ) : 0 );
	}

	/**
	 * No category with this id.
	 *
	 * @return WP_Error
	 */
	private static function category_not_found(): WP_Error {
		return self::not_found( __( 'We could not find this category.', 'bookalia' ) );
	}

	/**
	 * The database did not save.
	 *
	 * @return WP_Error
	 */
	private static function save_failed(): WP_Error {
		return new WP_Error( 'bookalia_save_failed', __( 'We could not save this category. Try again.', 'bookalia' ), array( 'status' => 500 ) );
	}
}
