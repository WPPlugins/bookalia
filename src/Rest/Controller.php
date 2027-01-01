<?php
/**
 * Base for every Bookalia REST controller.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * Shared checks and the JSON shapes for lists, single items and errors.
 *
 * Lists: { items, found, total, page, per_page }. "found" counts the rows that
 * match the search and filters, "total" counts every row, for "8 of 21".
 * Errors: code, message, data.status and data.errors (field => message).
 */
abstract class Controller {

	public const NAMESPACE = 'bookalia/v1';

	/**
	 * Register this controller's routes. Called on rest_api_init.
	 *
	 * @return void
	 */
	abstract public function register_routes(): void;

	/**
	 * A request value as text. An array or object sent in its place gives an empty string,
	 * so a crafted request never causes an "Array to string conversion" warning.
	 *
	 * @param mixed $value Value from the request.
	 * @return string
	 */
	protected static function str( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Permission callback that needs a Bookalia capability.
	 *
	 * Free's own routes write the same check inline, so it is easy to see:
	 * current_user_can( Capabilities::cap( $area, $action ) ). WordPress itself checks the
	 * wp_rest nonce of every REST request signed in with the login cookie before any route runs
	 * (rest_cookie_check_errors): without a nonce the request is signed out, so the capability
	 * check fails, and a wrong nonce is refused with rest_cookie_invalid_nonce.
	 * Add-on controllers use this helper. The owner (bookalia_manage) has every area
	 * capability, see Capabilities::owner_caps().
	 *
	 * @param string $area   One of Capabilities::areas().
	 * @param string $action One of Capabilities::ACTIONS.
	 * @return callable
	 */
	protected function permission( string $area, string $action ): callable {
		return static function () use ( $area, $action ) {
			return current_user_can( Capabilities::cap( $area, $action ) );
		};
	}

	/**
	 * Check the capability (WordPress checks the cookie nonce first).
	 *
	 * @param WP_REST_Request $request Request.
	 * @param string          $cap     Capability.
	 * @return true|WP_Error
	 */
	public static function authorize( WP_REST_Request $request, string $cap ) {
		unset( $request );
		if ( current_user_can( Capabilities::MANAGE ) || current_user_can( $cap ) ) {
			return true;
		}

		return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to do this.', 'bookalia' ), array( 'status' => rest_authorization_required_code() ) );
	}
	/**
	 * A list of items.
	 *
	 * @param array $items    Items on this page.
	 * @param int   $found    Items that match the search and filters.
	 * @param int   $total    All items.
	 * @param int   $page     Page number, from 1.
	 * @param int   $per_page Items per page.
	 * @return WP_REST_Response
	 */
	public static function list_response( array $items, int $found, int $total, int $page = 1, int $per_page = 0 ): WP_REST_Response {
		$per_page = $per_page > 0 ? $per_page : max( 1, count( $items ) );
		$response = new WP_REST_Response(
			array(
				'items'    => array_values( $items ),
				'found'    => $found,
				'total'    => $total,
				'page'     => max( 1, $page ),
				'per_page' => $per_page,
			),
			200
		);
		$response->header( 'X-WP-Total', (string) $found );
		$response->header( 'X-WP-TotalPages', (string) max( 1, (int) ceil( $found / $per_page ) ) );
		return $response;
	}

	/**
	 * One item.
	 *
	 * @param array $item   Item.
	 * @param int   $status HTTP status.
	 * @return WP_REST_Response
	 */
	public static function item_response( array $item, int $status = 200 ): WP_REST_Response {
		return new WP_REST_Response( $item, $status );
	}

	/**
	 * Validation failed. The message is the first error, so a simple screen can show it.
	 *
	 * @param array<string, string> $errors Field => message.
	 * @return WP_Error
	 */
	public static function invalid( array $errors ): WP_Error {
		$message = (string) reset( $errors );
		return new WP_Error(
			'bookalia_invalid',
			'' !== $message ? $message : __( 'Check the form and try again.', 'bookalia' ),
			array(
				'status' => 422,
				'errors' => $errors,
			)
		);
	}

	/**
	 * Nothing with this id.
	 *
	 * @param string $message Message people see.
	 * @return WP_Error
	 */
	public static function not_found( string $message = '' ): WP_Error {
		return new WP_Error( 'bookalia_not_found', '' !== $message ? $message : __( 'We could not find this.', 'bookalia' ), array( 'status' => 404 ) );
	}

	/**
	 * Route arguments for paged lists.
	 *
	 * @return array
	 */
	protected function list_args(): array {
		return array(
			'search'   => array(
				'type'              => 'string',
				'default'           => '',
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'page'     => array(
				'type'    => 'integer',
				'default' => 1,
				'minimum' => 1,
			),
			'per_page' => array(
				'type'    => 'integer',
				'default' => 50,
				'minimum' => 1,
				'maximum' => 200,
			),
		);
	}
}
