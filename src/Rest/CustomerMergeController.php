<?php
/**
 * REST: possible duplicate customers, merging them, the merge log and undo.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Customers\CustomerMerge;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Customers\Duplicates;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Seeing duplicates needs customers "view". Merging and undo delete customer records, so they
 * need customers "delete". WordPress checks the REST nonce for cookie logins.
 */
final class CustomerMergeController extends Controller {

	/**
	 * Joining two customers changes one, removes the other and moves their bookings and
	 * payments, so it needs the rights for all of them, for all bookings and not only their own.
	 *
	 * @return bool
	 */
	private static function can_merge(): bool {
		return current_user_can( Capabilities::cap( 'customers', 'view' ) )
			&& current_user_can( Capabilities::cap( 'customers', 'edit' ) )
			&& current_user_can( Capabilities::cap( 'customers', 'delete' ) )
			&& current_user_can( Capabilities::cap( 'bookings', 'edit' ) )
			&& current_user_can( Capabilities::cap( 'payments', 'edit' ) )
			&& \Bookalia\Core\Visible::everything()
			// The kept customer can get another email, which booking messages and sign-in codes go to.
			&& Capabilities::can_share_bookings();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$ids = array(
			'ids' => array(
				'type'     => 'array',
				'items'    => array( 'type' => 'integer' ),
				'required' => true,
			),
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/duplicates',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'duplicates' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/duplicates/summary',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'summary' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/duplicates/dismiss',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'dismiss' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'edit' ) ),
				'args'                => $ids,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/merge/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				// Read only, but it shows how many bookings and payments would move.
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ) && self::can_merge(),
				'args'                => $ids,
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/merge',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'merge' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'delete' ) ) && self::can_merge(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/merge/email',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'merge_email' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'delete' ) ) && self::can_merge(),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/merges',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'log' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/merges/(?P<id>\d+)/undo',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'undo' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'delete' ) ) && self::can_merge(),
			)
		);
	}

	/**
	 * Every group of possible duplicates, with the customers in it.
	 *
	 * @return WP_REST_Response
	 */
	public function duplicates(): WP_REST_Response {
		$repo   = new CustomerRepository();
		$groups = array();
		foreach ( array_slice( Duplicates::groups(), 0, 200 ) as $g ) {
			$counts = CustomerMerge::counts( $g['ids'] );
			$people = array();
			foreach ( $g['ids'] as $id ) {
				$c = $repo->find( (int) $id );
				if ( $c ) {
					$people[] = self::person( $c, $counts[ $id ] ?? array() );
				}
			}
			if ( count( $people ) > 1 ) {
				$groups[] = array(
					'key'       => $g['key'],
					'reasons'   => $g['reasons'],
					'customers' => $people,
				);
			}
		}
		return self::item_response(
			array(
				'groups'       => $groups,
				'email_groups' => count( Duplicates::email_groups() ),
			)
		);
	}

	/**
	 * How many groups there are and whether there are recent merges (for the Customers button).
	 *
	 * @return WP_REST_Response
	 */
	public function summary(): WP_REST_Response {
		return self::item_response(
			array(
				'groups' => Duplicates::count(),
				'merges' => count(
					array_filter(
						CustomerMerge::recent( 50 ),
						static function ( array $m ): bool {
							return $m['can_undo'];
						}
					)
				),
			)
		);
	}

	/**
	 * Mark a group "Not the same person".
	 *
	 * @param WP_REST_Request $request Request with ids.
	 * @return WP_REST_Response
	 */
	public function dismiss( WP_REST_Request $request ): WP_REST_Response {
		Duplicates::dismiss( array_map( 'absint', (array) $request->get_param( 'ids' ) ) );
		return self::item_response( array( 'ok' => true ) );
	}

	/**
	 * The default choices and counts for a merge.
	 *
	 * @param WP_REST_Request $request Request with ids, the one to keep first.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function preview( WP_REST_Request $request ) {
		$out = CustomerMerge::preview( array_map( 'absint', (array) $request->get_param( 'ids' ) ) );
		return is_wp_error( $out ) ? $out : self::item_response( $out );
	}

	/**
	 * Merge customers: keep, merge (ids), choices (detail => id).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function merge( WP_REST_Request $request ) {
		$choices = $request->get_param( 'choices' );
		$out     = CustomerMerge::merge(
			absint( $request->get_param( 'keep' ) ),
			array_map( 'absint', (array) $request->get_param( 'merge' ) ),
			is_array( $choices ) ? $choices : array(),
			'manual'
		);
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$out['message'] = sprintf(
			/* translators: 1: number merged, 2: business word for customer. */
			_n( 'Merged %1$d into one %2$s. You can undo this for 30 days.', 'Merged %1$d into one %2$s. You can undo this for 30 days.', count( $out['merged'] ) + 1, 'bookalia' ),
			count( $out['merged'] ) + 1,
			bookalia_term( 'customer' )
		);
		return self::item_response( $out );
	}

	/**
	 * Merge every group with exactly the same email.
	 *
	 * @return WP_REST_Response
	 */
	public function merge_email(): WP_REST_Response {
		$out            = CustomerMerge::merge_all_email();
		$out['message'] = sprintf(
			/* translators: %d: number of groups merged. */
			_n( 'Merged %d group with the same email. You can undo each one for 30 days.', 'Merged %d groups with the same email. You can undo each one for 30 days.', $out['groups'], 'bookalia' ),
			$out['groups']
		);
		return self::item_response( $out );
	}

	/**
	 * The merge log.
	 *
	 * @return WP_REST_Response
	 */
	public function log(): WP_REST_Response {
		return self::item_response( array( 'items' => CustomerMerge::recent( 50 ) ) );
	}

	/**
	 * Undo a merge.
	 *
	 * @param WP_REST_Request $request Request with id.
	 * @return WP_REST_Response|\WP_Error
	 */
	public function undo( WP_REST_Request $request ) {
		$out = CustomerMerge::undo( (int) $request['id'] );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$out['message'] = __( 'Merge undone. Everyone is back as before.', 'bookalia' );
		return self::item_response( $out );
	}

	/**
	 * One customer as the duplicates view shows them.
	 *
	 * @param array $c      Customer from CustomerRepository::find().
	 * @param array $counts bookings, payments.
	 * @return array
	 */
	private static function person( array $c, array $counts ): array {
		$c        = CustomersController::allowed_numbers( $c );
		$bookings = current_user_can( Capabilities::cap( 'bookings', 'view' ) ) && \Bookalia\Core\Visible::everything();
		$payments = $bookings && current_user_can( Capabilities::cap( 'payments', 'view' ) );
		return array(
			'id'           => (int) $c['id'],
			'name'         => (string) $c['name'],
			'first_name'   => (string) $c['first_name'],
			'last_name'    => (string) $c['last_name'],
			'email'        => (string) $c['email'],
			'mobile'       => (string) $c['mobile'],
			'birthday'     => (string) $c['birthday'],
			'gender'       => (string) $c['gender'],
			'group'        => (string) $c['group'],
			'group_id'     => (int) $c['group_id'],
			'photo_url'    => (string) $c['photo_url'],
			'address'      => (string) $c['address'],
			'note'         => (string) $c['note'],
			'health'       => '' !== (string) ( $c['health_note'] ?? '' ),
			'account'      => (int) $c['wp_user_id'],
			'account_name' => isset( $c['wp_user']['login'] ) ? (string) $c['wp_user']['login'] : '',
			'marketing_ok' => (bool) $c['marketing_ok'],
			'reminders'    => (bool) $c['reminders'],
			'tags'         => (array) $c['tags'],
			'visits'       => (int) $c['visits'],
			'bookings'     => $bookings ? (int) ( $counts['bookings'] ?? 0 ) : 0,
			'payments'     => $payments ? (int) ( $counts['payments'] ?? 0 ) : 0,
			'created_at'   => (string) $c['created_at'],
		);
	}
}
