<?php
/**
 * REST routes for the Form fields screen.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Bookings\FormFields;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Settings capability area.
 */
final class FormFieldsController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/form-fields',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/form-fields/order',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'order' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/form-fields/layout',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'save_layout' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/form-fields/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
	}

	/**
	 * Every question.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_items() {
		return self::with_layout( new FormFields() );
	}

	/**
	 * Every question and the layout.
	 *
	 * @param FormFields $fields Questions.
	 * @return \WP_REST_Response
	 */
	private static function with_layout( FormFields $fields ) {
		$items          = $fields->all();
		$response       = self::list_response( $items, count( $items ), count( $items ) );
		$data           = (array) $response->get_data();
		$data['layout'] = $fields->layout();
		$response->set_data( $data );
		return $response;
	}

	/**
	 * Save the layout: questions and rows of columns, in order.
	 *
	 * @param WP_REST_Request $request Request with items.
	 * @return \WP_REST_Response
	 */
	public function save_layout( WP_REST_Request $request ) {
		$fields = new FormFields();
		$fields->save_layout( $request->get_param( 'items' ) );
		return self::with_layout( $fields );
	}

	/**
	 * Add a question.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$fields = new FormFields();
		if ( $fields->count() >= FormFields::MAX_FIELDS ) {
			/* translators: %d: most questions. */
			return self::invalid( array( 'label' => sprintf( __( 'You can have up to %d questions', 'bookalia' ), FormFields::MAX_FIELDS ) ) );
		}
		list( $clean, $errors ) = FormFields::clean( (array) $request->get_params() );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		$id = $fields->save( $clean );
		if ( ! $id ) {
			return self::not_saved();
		}
		self::saved( $id, $request );
		return self::item_response( (array) $fields->find( $id ), 201 );
	}

	/**
	 * Change a question. Only the fields sent are changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$fields   = new FormFields();
		$existing = $fields->find( (int) $request['id'] );
		if ( ! $existing ) {
			return self::not_found( __( 'We could not find this question.', 'bookalia' ) );
		}
		list( $clean, $errors ) = FormFields::clean( array_merge( $existing, (array) $request->get_params() ) );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		if ( ! $fields->save( $clean, (int) $existing['id'] ) ) {
			return self::not_saved();
		}
		self::saved( (int) $existing['id'], $request );
		return self::item_response( (array) $fields->find( (int) $existing['id'] ) );
	}

	/**
	 * The error when the database did not save a question.
	 *
	 * @return \WP_Error
	 */
	private static function not_saved(): \WP_Error {
		return new \WP_Error( 'bookalia_save_failed', __( 'The question could not be saved. Try a shorter question or try again.', 'bookalia' ), array( 'status' => 500 ) );
	}

	/**
	 * Delete a question.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$fields   = new FormFields();
		$existing = $fields->find( (int) $request['id'] );
		if ( ! $existing ) {
			return self::not_found( __( 'We could not find this question.', 'bookalia' ) );
		}
		$fields->delete( (int) $existing['id'] );

		/**
		 * After a question is deleted.
		 *
		 * @param int $id Question id.
		 */
		do_action( 'bookalia_form_field_deleted', (int) $existing['id'] );
		return self::item_response(
			array(
				'deleted'  => true,
				'previous' => $existing,
			)
		);
	}

	/**
	 * Put the questions in order.
	 *
	 * @param WP_REST_Request $request Request with ids.
	 * @return \WP_REST_Response
	 */
	public function order( WP_REST_Request $request ) {
		$fields = new FormFields();
		$fields->order( (array) $request->get_param( 'ids' ) );
		return self::with_layout( $fields );
	}

	/**
	 * Let add-ons save their own parts of a question.
	 *
	 * @param int             $id      Question id.
	 * @param WP_REST_Request $request Request.
	 * @return void
	 */
	private static function saved( int $id, WP_REST_Request $request ): void {
		/**
		 * After a question is added or changed.
		 *
		 * @param int   $id     Question id.
		 * @param array $params Everything sent.
		 */
		do_action( 'bookalia_form_field_saved', $id, \Bookalia\Support\HookInput::clean( $request->get_params() ) );
	}
}
