<?php
/**
 * REST routes for customers, groups, import and export.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Plugin;
use Bookalia\Customers\AutoAccount;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Customers\CustomerValidator;
use Bookalia\Customers\Export\CustomerExport;
use Bookalia\Customers\Import\ColumnMatcher;
use Bookalia\Customers\Import\CustomerImport;
use Bookalia\Customers\Import\ImportPlanner;
use Bookalia\Customers\Role;
use Bookalia\Files\PrivateUploads;
use Bookalia\Files\Formats;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Everything on the Customers screen. Import works in steps: upload the file,
 * preview it with a column map and options, then run it. The file is deleted
 * after the run, or when the import is cancelled.
 */
final class CustomersController extends Controller {

	/**
	 * Header that marks a response as a file download.
	 */
	public const FILE_HEADER = 'X-Bookalia-File';

	/**
	 * Repository.
	 *
	 * @var CustomerRepository
	 */
	private CustomerRepository $repo;

	/**
	 * Set up the controller.
	 *
	 * @param CustomerRepository|null $repo Repository. Leave out for the default.
	 */
	public function __construct( ?CustomerRepository $repo = null ) {
		$this->repo = $repo ? $repo : new CustomerRepository();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		if ( ! has_filter( 'rest_pre_serve_request', array( self::class, 'serve_file' ) ) ) {
			add_filter( 'rest_pre_serve_request', array( self::class, 'serve_file' ), 10, 2 );
		}

		$list_args = array_merge( $this->list_args(), self::filter_args() );
		$token     = '/customers/import/(?P<token>[a-f0-9]{32})';
		$format    = array(
			'type'    => 'string',
			'default' => Formats::preferred(),
			'enum'    => Formats::exts(),
		);

		$wp_users = array(
			'search' => array(
				'type'              => 'string',
				'default'           => '',
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
		);
		$export   = array_merge(
			self::filter_args(),
			array(
				'search'        => array(
					'type'              => 'string',
					'default'           => '',
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'format'        => $format,
				'from'          => array(
					'type'    => 'string',
					'default' => '',
				),
				'to'            => array(
					'type'    => 'string',
					'default' => '',
				),
				'include_notes' => array(
					'type'    => 'boolean',
					'default' => false,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
					'args'                => $list_args,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'add' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/(?P<id>\d+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'edit' ) ),
				),
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'delete_item' ),
					// Their bookings and payments stay without a customer, so it needs the rights to change those too.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'delete' ) ) && current_user_can( Capabilities::cap( 'bookings', 'edit' ) ) && current_user_can( Capabilities::cap( 'payments', 'edit' ) ) && \Bookalia\Core\Visible::everything(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/(?P<id>\d+)/account-email',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'account_email' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/groups',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'groups' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/tags',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'tags' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/wp-users',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'wp_users' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'edit' ) ),
					'args'                => $wp_users,
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/import',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_upload' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'add' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/import/template',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'import_template' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
					'args'                => array( 'format' => $format ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$token . '/preview',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_preview' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'add' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$token . '/run',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'import_run' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'add' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			$token,
			array(
				array(
					'methods'             => WP_REST_Server::DELETABLE,
					'callback'            => array( $this, 'import_cancel' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'add' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/customers/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'export' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'customers', 'view' ) ),
					'args'                => $export,
				),
			)
		);
	}

	/**
	 * List customers with search, group, tag and sort.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$page     = (int) $request['page'];
		$per_page = (int) $request['per_page'];
		$result   = $this->repo->list( self::filters( $request ), $page, $per_page );
		$items    = array_map( array( self::class, 'with_money' ), $result['items'] );
		return self::list_response( $items, $result['found'], $result['total'], $page, $per_page );
	}

	/**
	 * One customer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$customer = $this->repo->find( (int) $request['id'] );
		return $customer ? self::item_response( self::with_money( $customer ) ) : self::customer_not_found();
	}

	/**
	 * Add a customer, and create or link their WordPress login.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$input = CustomerValidator::clean( $request->get_params() );
		if ( null !== $request->get_param( 'profile' ) ) {
			list( $input['profile'], $bad ) = \Bookalia\Customers\ProfileFields::answers( $request->get_param( 'profile' ), false );
			if ( $bad ) {
				return self::invalid( $bad );
			}
		}
		$customer = array_merge( self::defaults(), $input );
		$error    = $this->check( $customer, 0 );
		if ( $error ) {
			return $error;
		}

		$user = $this->login( $request, $customer, 0, 0 );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		if ( null !== $user ) {
			$customer['wp_user_id'] = $user;
		}

		$id = $this->repo->save( $customer );
		if ( ! $id ) {
			return self::save_failed();
		}
		if ( ! empty( $customer['welcome'] ) ) {
			\Bookalia\Notifications\Notifier::welcome_later( (int) $id );
		}
		self::rest_saved( (int) $id, $request, true );
		return self::item_response( $this->saved( $id ), 201 );
	}

	/**
	 * Change a customer. Only the fields sent are changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::customer_not_found();
		}

		$input = CustomerValidator::clean( $request->get_params() );
		if ( null !== $request->get_param( 'profile' ) ) {
			list( $input['profile'], $bad ) = \Bookalia\Customers\ProfileFields::answers( $request->get_param( 'profile' ), false, (array) $existing['profile'] );
			if ( $bad ) {
				return self::invalid( $bad );
			}
		}
		// Sign in codes and booking emails go to this address, so changing it opens their bookings.
		if ( isset( $input['email'] ) && strtolower( (string) $existing['email'] ) !== strtolower( (string) $input['email'] ) && ! Capabilities::can_share_bookings() ) {
			return self::invalid( array( 'email' => sprintf( /* translators: %s: business word, like customer. */ __( 'You do not have permission to change the email of a %s', 'bookalia' ), bookalia_term( 'customer' ) ) ) );
		}
		$customer = array_merge( $existing, $input );
		$error    = $this->check( $customer, $id );
		if ( $error ) {
			return $error;
		}

		$user = $this->login( $request, $customer, $id, (int) $existing['wp_user_id'] );
		if ( is_wp_error( $user ) ) {
			return $user;
		}
		if ( null !== $user ) {
			$input['wp_user_id'] = $user;
		}

		if ( ! $this->repo->save( $input, $id ) ) {
			return self::save_failed();
		}
		self::rest_saved( $id, $request, false );
		return self::item_response( $this->saved( $id ) );
	}

	/**
	 * Delete a customer. A linked WordPress user stays.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::customer_not_found();
		}
		$user_deleted = false;
		$user         = ! empty( $existing['wp_user_id'] ) ? get_userdata( (int) $existing['wp_user_id'] ) : false;
		if ( $user && rest_sanitize_boolean( $request->get_param( 'delete_user' ) ) ) {
			// Only a customer-only account, and only by someone who may delete users.
			if ( ! Role::only_customer( $user ) || ! current_user_can( 'delete_users' ) ) {
				return new WP_Error( 'bookalia_forbidden', __( 'This WordPress account can not be deleted here. It has more rights than a customer, or you may not delete users.', 'bookalia' ), array( 'status' => 403 ) );
			}
		}
		\Bookalia\AI\History::forget_customer( $id, array(), array( trim( $existing['first_name'] . ' ' . $existing['last_name'] ), (string) $existing['email'], (string) $existing['phone'] ) );
		\Bookalia\Customers\CustomerMerge::erased( $id );
		\Bookalia\Push\Subscriptions::delete_customer( $id );
		\Bookalia\Notifications\Alerts::forget( $id );
		$this->repo->delete( $id );
		if ( $user && rest_sanitize_boolean( $request->get_param( 'delete_user' ) ) ) {
			if ( is_multisite() ) {
				// The person may use other sites, so they only leave this one.
				$user_deleted = true === remove_user_from_blog( (int) $user->ID, get_current_blog_id() );
			} else {
				if ( ! function_exists( 'wp_delete_user' ) ) {
					require_once ABSPATH . 'wp-admin/includes/user.php';
				}
				$user_deleted = (bool) wp_delete_user( (int) $user->ID, get_current_user_id() );
			}
		}
		return self::item_response(
			array(
				'deleted'      => true,
				'user_deleted' => $user_deleted,
				'previous'     => current_user_can( Capabilities::cap( 'customers', 'view' ) ) ? self::allowed_numbers( $existing ) : array( 'id' => (int) $existing['id'] ),
			)
		);
	}

	/**
	 * The answer after a save: the whole record, or only its id for someone who may not see
	 * customers.
	 *
	 * @param int $id Customer id.
	 * @return array
	 */
	private function saved( int $id ): array {
		return current_user_can( Capabilities::cap( 'customers', 'view' ) ) ? self::with_money( (array) $this->repo->find( $id ) ) : array( 'id' => $id );
	}

	/**
	 * Send the "Set your password" email again.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function account_email( WP_REST_Request $request ) {
		$customer = $this->repo->find( (int) $request['id'] );
		if ( ! $customer ) {
			return self::customer_not_found();
		}
		if ( ! AutoAccount::status( $customer )['has'] ) {
			return self::invalid( array( 'account' => sprintf( /* translators: %s: customer word. */ __( 'This %s has no website account yet.', 'bookalia' ), bookalia_term( 'customer' ) ) ) );
		}
		if ( ! AutoAccount::resend( (int) $customer['id'] ) ) {
			return new WP_Error( 'bookalia_mail_failed', __( 'The email could not be sent. Check Settings, Emails and try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return self::item_response( $this->saved( (int) $customer['id'] ) );
	}

	/**
	 * Tell add-ons the admin customer form was saved, with what it sent. An add-on saves
	 * its own parts of the form (like "How did you find us") from the `ext` field.
	 *
	 * @param int             $id      Customer id.
	 * @param WP_REST_Request $request Request.
	 * @param bool            $created True for a new customer.
	 * @return void
	 */
	private static function rest_saved( int $id, WP_REST_Request $request, bool $created ): void {
		$ext = $request->get_param( 'ext' );
		/**
		 * After the admin customer form saved a customer.
		 *
		 * @param int   $id      Customer id.
		 * @param array $ext     Add-on fields sent as `ext`, cleaned as text.
		 * @param bool  $created True for a new customer.
		 */
		do_action( 'bookalia_customer_form_saved', $id, \Bookalia\Support\HookInput::clean( $ext ), $created );
	}

	/**
	 * Customer groups.
	 *
	 * @return WP_REST_Response
	 */
	public function groups() {
		return self::item_response( array( 'items' => $this->repo->groups() ) );
	}

	/**
	 * Every tag in use, most used first.
	 *
	 * @return WP_REST_Response
	 */
	public function tags() {
		return self::item_response( array( 'items' => $this->repo->all_tags() ) );
	}

	/**
	 * Find WordPress users to link. Needs the WordPress "list users" permission.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function wp_users( WP_REST_Request $request ) {
		if ( ! current_user_can( 'list_users' ) ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You need permission to see WordPress users to link one.', 'bookalia' ), array( 'status' => 403 ) );
		}
		$search = trim( self::str( $request['search'] ) );
		if ( '' === $search ) {
			return self::item_response( array( 'items' => array() ) );
		}
		$users = get_users(
			array(
				'search'         => '*' . $search . '*',
				'search_columns' => array( 'user_login', 'user_email', 'display_name' ),
				'number'         => 10,
				'orderby'        => 'display_name',
			)
		);
		$items = array();
		foreach ( $users as $user ) {
			$items[] = array(
				'id'     => (int) $user->ID,
				'login'  => (string) $user->user_login,
				'name'   => (string) $user->display_name,
				'email'  => (string) $user->user_email,
				'linked' => $this->linked_name( (int) $user->ID ),
			);
		}
		return self::item_response( array( 'items' => $items ) );
	}

	/**
	 * Import step 1: upload the file. Returns the columns to match.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_upload( WP_REST_Request $request ) {
		$files = $request->get_file_params();
		$file  = isset( $files['file'] ) && is_array( $files['file'] ) ? $files['file'] : array();
		$saved = PrivateUploads::store( $file );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}

		$rows = self::read_rows( $saved );
		if ( is_wp_error( $rows ) ) {
			PrivateUploads::delete( $saved['token'] );
			return $rows;
		}
		if ( count( $rows ) < 2 ) {
			PrivateUploads::delete( $saved['token'] );
			return new WP_Error( 'bookalia_empty_file', __( 'This file has no rows to import. The first row should be the column names.', 'bookalia' ), array( 'status' => 422 ) );
		}
		if ( CustomerImport::too_many( $rows ) ) {
			PrivateUploads::delete( $saved['token'] );
			return new WP_Error(
				'bookalia_too_many_rows',
				/* translators: %s: most rows in one file, like 5,000. */
				sprintf( __( 'Up to %s rows per file. This file has more, so split it and import each part.', 'bookalia' ), number_format_i18n( CustomerImport::MAX_ROWS ) ),
				array( 'status' => 422 )
			);
		}

		$fields = array();
		foreach ( ColumnMatcher::labels() as $key => $label ) {
			$fields[] = array(
				'v'     => $key,
				'label' => $label,
			);
		}
		return self::item_response(
			array_merge(
				array(
					'token'  => $saved['token'],
					'name'   => $saved['name'],
					'fields' => $fields,
				),
				CustomerImport::columns( $rows )
			),
			201
		);
	}

	/**
	 * Import steps 2 to 4: check the map and options, and count what will happen.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_preview( WP_REST_Request $request ) {
		$prepared = $this->prepare_import( $request );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		list( , $rows, $map, $dup ) = $prepared;

		$map_error = ColumnMatcher::map_error( $map );
		if ( '' !== $map_error ) {
			return self::item_response(
				array(
					'map_error' => $map_error,
					'counts'    => array(
						'new'     => 0,
						'update'  => 0,
						'skip'    => 0,
						'problem' => 0,
					),
					'preview'   => array(),
				)
			);
		}
		$plan = ( new CustomerImport( $this->repo ) )->plan( $rows, $map, $dup );
		if ( ! self::can( 'view' ) ) {
			// Whose details match shows only to people who may see customers.
			foreach ( $plan['rows'] as $i => $row ) {
				if ( 'skip' === $row['status'] || ! empty( $row['existing_id'] ) ) {
					$plan['rows'][ $i ]['why'] = __( 'Already saved', 'bookalia' );
				}
			}
		}
		return self::item_response( array_merge( array( 'map_error' => '' ), CustomerImport::preview( $plan ) ) );
	}

	/**
	 * Import: save the customers, then delete the file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_run( WP_REST_Request $request ) {
		$prepared = $this->prepare_import( $request );
		if ( is_wp_error( $prepared ) ) {
			return $prepared;
		}
		list( $saved, $rows, $map, $dup ) = $prepared;

		$map_error = ColumnMatcher::map_error( $map );
		if ( '' !== $map_error ) {
			return self::invalid( array( 'map' => $map_error ) );
		}
		if ( ImportPlanner::DUP_UPDATE === $dup && ! self::can( 'edit' ) ) {
			return new WP_Error( 'bookalia_forbidden', sprintf( /* translators: %s: business word, like service or client. */ __( 'You do not have permission to change %s. Pick Skip them.', 'bookalia' ), bookalia_term( 'customer', 'plural' ) ), array( 'status' => 403 ) );
		}

		$group = self::str( $request->get_param( 'group' ) );
		if ( '' === $group ) {
			$group = 'keep';
		}
		if ( ! in_array( $group, array( 'keep', 'none' ), true ) && ! $this->repo->group_exists( (int) $group ) ) {
			return self::invalid( array( 'group' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick the %s group', 'bookalia' ), bookalia_term( 'customer' ) ) ) );
		}

		$import = new CustomerImport( $this->repo );
		$plan   = $import->plan( $rows, $map, $dup );
		if ( ! $plan['counts']['new'] && ! $plan['counts']['update'] ) {
			return self::invalid( array( 'rows' => __( 'Nothing to import. Check the rows with problems.', 'bookalia' ) ) );
		}
		$result = $import->run(
			$plan,
			array(
				'group'   => $group,
				'welcome' => rest_sanitize_boolean( $request->get_param( 'welcome' ) ),
				'consent' => rest_sanitize_boolean( $request->get_param( 'consent' ) ),
			)
		);
		PrivateUploads::delete( $saved['token'] );

		$result['message'] = sprintf(
			/* translators: 1: customers added, 2: customers updated, 3: rows left out. */
			__( 'Imported %1$d new and updated %2$d. %3$d rows left out.', 'bookalia' ),
			$result['created'],
			$result['updated'],
			$result['skipped'] + $result['problems']
		);
		// Offer to merge people who look like the same person (for example the same mobile with
		// another email, or a name typed a little differently).
		$result['duplicates'] = \Bookalia\Customers\Duplicates::count();
		return self::item_response( $result );
	}

	/**
	 * Cancel an import and delete its file.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function import_cancel( WP_REST_Request $request ) {
		if ( PrivateUploads::find( self::str( $request['token'] ) ) ) {
			PrivateUploads::delete( self::str( $request['token'] ) );
		}
		return self::item_response( array( 'deleted' => true ) );
	}

	/**
	 * The empty import template with the right columns.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function import_template( WP_REST_Request $request ) {
		$format = self::str( $request['format'] );
		return self::file_response( CustomerExport::file( array( CustomerExport::template_head() ), $format ), 'bookalia-customers-template.' . $format, $format );
	}

	/**
	 * Download customers who joined or visited in a date range.
	 *
	 * The note and the allergy and health note are only added when include_notes is on.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function export( WP_REST_Request $request ) {
		if ( ! \Bookalia\Export\Datasets::can_export() ) {
			return new \WP_Error( 'bookalia_forbidden', __( 'You do not have permission to download data.', 'bookalia' ), array( 'status' => 403 ) );
		}
		$format = self::str( $request['format'] );

		$filters = self::filters( $request );
		$from    = self::local_date( self::str( $request['from'] ) );
		$to      = self::local_date( self::str( $request['to'] ) );
		if ( ( '' !== self::str( $request['from'] ) && ! $from ) || ( '' !== self::str( $request['to'] ) && ! $to ) || (bool) $from !== (bool) $to || ( $from && $to && $from > $to ) ) {
			return self::invalid( array( 'from' => __( 'The start date needs to be on or before the end date.', 'bookalia' ) ) );
		}
		if ( $from && $to ) {
			$utc             = new DateTimeZone( 'UTC' );
			$filters['from'] = $from->setTime( 0, 0, 0 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
			$filters['to']   = $to->setTime( 23, 59, 59 )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		}
		if ( '' === (string) $filters['sort'] ) {
			$filters['sort'] = 'name';
		}

		try {
			$rows  = CustomerExport::rows( array_map( array( self::class, 'allowed_numbers' ), $this->repo->export_rows( $filters ) ), (bool) $request['include_notes'], self::currency() );
			$bytes = CustomerExport::file( $rows, $format );
		} catch ( Throwable $e ) {
			return new WP_Error( 'bookalia_export_failed', __( 'We could not make the file. Try CSV instead.', 'bookalia' ), array( 'status' => 500 ) );
		}

		$name     = 'bookalia-customers' . ( $from && $to ? '-' . $from->format( 'Y-m-d' ) . '-to-' . $to->format( 'Y-m-d' ) : '' ) . '.' . $format;
		$response = self::file_response( $bytes, $name, $format );
		$response->header( 'X-Bookalia-Rows', (string) ( count( $rows ) - 1 ) );
		return $response;
	}

	/**
	 * Send file downloads as raw bytes instead of JSON.
	 *
	 * @param bool  $served Whether the request was already served.
	 * @param mixed $result Response.
	 * @return bool
	 */
	public static function serve_file( $served, $result ): bool {
		if ( $served || ! $result instanceof WP_REST_Response ) {
			return (bool) $served;
		}
		$headers = $result->get_headers();
		if ( empty( $headers[ self::FILE_HEADER ] ) || ! is_string( $result->get_data() ) ) {
			return false;
		}
		echo $result->get_data(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A file download, not HTML.
		return true;
	}

	/**
	 * Check a customer and look for another customer with the same email or mobile.
	 *
	 * @param array $customer Merged customer.
	 * @param int   $id       Customer id, 0 for new.
	 * @return WP_Error|null
	 */
	private function check( array $customer, int $id ): ?WP_Error {
		$email       = (string) $customer['email'];
		$email_owner = '' !== $email ? $this->repo->match( $email, '', $id ) : null;
		$phone_owner = $this->repo->match( '', CustomerValidator::phone_key( (string) $customer['phone'] ), $id );
		// Whose it is shows only to people who may see customers.
		$who    = static fn( ?array $owner ): string => ! $owner ? '' : ( self::can( 'view' ) ? (string) $owner['name'] : bookalia_term( 'customer', 'singular', true ) );
		$errors = CustomerValidator::validate( $customer, $who( $email_owner ), $who( $phone_owner ) );
		if ( ! empty( $customer['group_id'] ) && ! $this->repo->group_exists( (int) $customer['group_id'] ) ) {
			$errors['group_id'] = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick the %s group', 'bookalia' ), bookalia_term( 'customer' ) );
		}
		return $errors ? self::invalid( $errors ) : null;
	}

	/**
	 * A login for a saved customer opens all their bookings, so it needs the right to share those.
	 *
	 * @return WP_Error
	 */
	private static function no_login_change(): WP_Error {
		return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to change this', 'bookalia' ), array( 'status' => 403 ) );
	}

	/**
	 * Who a WordPress user is linked to. The name shows only to people who may see customers.
	 *
	 * @param int $user_id WordPress user.
	 * @param int $except  Customer id to skip.
	 * @return string Empty when nobody is linked.
	 */
	private function linked_name( int $user_id, int $except = 0 ): string {
		$name = $this->repo->linked_to( $user_id, $except );
		return '' === $name || self::can( 'view' ) ? $name : bookalia_term( 'customer', 'singular', true );
	}

	/**
	 * The portal login part of the form. Creates or links a WordPress user,
	 * and sends no email.
	 *
	 * @param WP_REST_Request $request  Request with wp_mode ("create", "link" or "none").
	 * @param array           $customer Checked customer.
	 * @param int             $id       Customer id, 0 for new.
	 * @param int             $current  WordPress user linked now.
	 * @return int|null|WP_Error The user id to save, null to leave it as it is.
	 */
	private function login( WP_REST_Request $request, array $customer, int $id, int $current ) {
		$mode = self::str( $request->get_param( 'wp_mode' ) );

		if ( 'none' === $mode ) {
			if ( $current > 0 && ! current_user_can( 'edit_user', $current ) ) {
				return new WP_Error( 'bookalia_forbidden', __( 'You need permission to edit this WordPress user to unlink it.', 'bookalia' ), array( 'status' => 403 ) );
			}
			return 0;
		}

		if ( 'link' === $mode ) {
			$user_id = (int) $request->get_param( 'wp_user_id' );
			if ( $user_id === $current && $current > 0 ) {
				return null;
			}
			if ( $id > 0 && ! Capabilities::can_share_bookings() ) {
				return self::no_login_change();
			}
			if ( ! $user_id || ! get_userdata( $user_id ) ) {
				return self::invalid( array( 'wp_user_id' => __( 'Pick the WordPress user to link', 'bookalia' ) ) );
			}
			if ( ! current_user_can( 'list_users' ) ) {
				return new WP_Error( 'bookalia_forbidden', __( 'You need permission to see WordPress users to link one.', 'bookalia' ), array( 'status' => 403 ) );
			}
			// Linking decides which WordPress user sees this customer's bookings in the portal, so
			// only someone who may edit that WordPress user can link it. Linking never changes who
			// can sign in: codes and reset links only go to the account's own email (CustomerAuth).
			if ( ! current_user_can( 'edit_user', $user_id ) ) {
				return new WP_Error( 'bookalia_forbidden', __( 'You need permission to edit this WordPress user to link it.', 'bookalia' ), array( 'status' => 403 ) );
			}
			$other = $this->linked_name( $user_id, $id );
			if ( '' !== $other ) {
				/* translators: %s: name of another customer. */
				return self::invalid( array( 'wp_user_id' => sprintf( __( '%s is linked to this WordPress user already', 'bookalia' ), $other ) ) );
			}
			return $user_id;
		}

		if ( 'create' !== $mode ) {
			return null;
		}
		if ( $id > 0 && ! Capabilities::can_share_bookings() ) {
			return self::no_login_change();
		}

		$username = sanitize_user( self::str( $request->get_param( 'username' ) ), true );
		$password = self::str( $request->get_param( 'password' ) );
		$email    = (string) $customer['email'];
		$v        = new Validator();
		$v->check( '' === $email, 'email', __( 'A login needs an email address', 'bookalia' ) );
		$v->check( strlen( $username ) < 3, 'username', __( 'The username needs 3 characters or more', 'bookalia' ) );
		$v->check( strlen( $username ) >= 3 && ( ! validate_username( $username ) || username_exists( $username ) ), 'username', __( 'This username is taken. Try another one', 'bookalia' ) );
		$v->check( strlen( $password ) < 8, 'password', __( 'The password needs 8 characters or more, or tap Generate', 'bookalia' ) );
		$v->check( '' !== $email && false !== email_exists( $email ), 'email', __( 'A WordPress user already uses this email. Pick Link existing user.', 'bookalia' ) );
		if ( $v->failed() ) {
			return self::invalid( $v->errors() );
		}
		if ( ! current_user_can( 'create_users' ) ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You need permission to add WordPress users. Pick Link existing user or No login.', 'bookalia' ), array( 'status' => 403 ) );
		}

		$user_id = wp_insert_user(
			array(
				'user_login' => $username,
				'user_pass'  => $password,
				'user_email' => $email,
				'first_name' => (string) $customer['first_name'],
				'last_name'  => (string) $customer['last_name'],
				'role'       => \Bookalia\Customers\Role::NAME,
			)
		);
		if ( is_wp_error( $user_id ) ) {
			return self::invalid( array( 'username' => $user_id->get_error_message() ) );
		}
		\Bookalia\Customers\AutoAccount::password_set( (int) $user_id );
		return (int) $user_id;
	}

	/**
	 * The stored file, its rows, the cleaned map and the duplicate choice.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array|WP_Error
	 */
	private function prepare_import( WP_REST_Request $request ) {
		$saved = PrivateUploads::find( self::str( $request['token'] ) );
		if ( ! $saved ) {
			return new WP_Error( 'bookalia_import_gone', __( 'This file is gone. Choose it again.', 'bookalia' ), array( 'status' => 404 ) );
		}
		$rows = self::read_rows( $saved );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$map = ColumnMatcher::clean_map( $request->get_param( 'map' ), count( $rows[0] ?? array() ) );
		$dup = ImportPlanner::DUP_SKIP === $request->get_param( 'dup' ) ? ImportPlanner::DUP_SKIP : ImportPlanner::DUP_UPDATE;
		return array( $saved, $rows, $map, $dup );
	}

	/**
	 * Read a stored file.
	 *
	 * @param array $saved From PrivateUploads.
	 * @return array|WP_Error
	 */
	private static function read_rows( array $saved ) {
		try {
			return CustomerImport::read( $saved['path'], $saved['ext'] );
		} catch ( Throwable $e ) {
			return new WP_Error( 'bookalia_unreadable', __( 'We could not read this file. Save it again and try again.', 'bookalia' ), array( 'status' => 422 ) );
		}
	}

	/**
	 * A file download response.
	 *
	 * @param string $bytes  File.
	 * @param string $name   File name.
	 * @param string $format File type, like "csv".
	 * @return WP_REST_Response
	 */
	private static function file_response( string $bytes, string $name, string $format ): WP_REST_Response {
		$response = new WP_REST_Response( $bytes, 200 );
		$response->header( 'Content-Type', Formats::mime( $format ) );
		$response->header( 'Content-Disposition', 'attachment; filename="' . sanitize_file_name( $name ) . '"' );
		$response->header( 'Cache-Control', 'no-store, private' );
		$response->header( 'X-Content-Type-Options', 'nosniff' );
		$response->header( self::FILE_HEADER, '1' );
		return $response;
	}

	/**
	 * Route arguments for the list filters.
	 *
	 * @return array
	 */
	private static function filter_args(): array {
		return array(
			'group'   => array(
				'type'    => 'string',
				'default' => '',
				'pattern' => '^(|none|\d+)$',
			),
			'tag'     => array(
				'type'    => 'string',
				'default' => '',
				'enum'    => CustomerRepository::TAGS,
			),
			'sort'    => array(
				'type'    => 'string',
				'default' => '',
				'enum'    => CustomerRepository::SORTS,
			),
			'label'   => array(
				'type'              => 'string',
				'default'           => '',
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'visits'  => array(
				'type'    => 'string',
				'default' => '',
				'pattern' => '^\\d{0,4}$',
			),
			'spend'   => array(
				'type'    => 'string',
				'default' => '',
				'pattern' => '^\\d{0,7}$',
			),
			// Customers who booked this service.
			'service' => array(
				'type'    => 'string',
				'default' => '',
				'pattern' => '^\\d{0,9}$',
			),
			// A list an add-on makes (like a smart group), as "kind:id".
			'segment' => array(
				'type'    => 'string',
				'default' => '',
				'pattern' => '^[a-z0-9_:-]{0,40}$',
			),
		);
	}

	/**
	 * Filters from a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	public static function list_filters( WP_REST_Request $request ): array {
		return self::filters( $request );
	}

	/**
	 * The list filters from a request.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return array
	 */
	private static function filters( WP_REST_Request $request ): array {
		$filters = array(
			'search'      => self::str( $request['search'] ),
			'group'       => self::str( $request['group'] ),
			'tag'         => self::str( $request['tag'] ),
			'sort'        => self::str( $request['sort'] ),
			'label'       => self::str( $request['label'] ),
			'visits'      => self::str( $request['visits'] ),
			'segment'     => self::str( $request['segment'] ),
			'service'     => (int) $request['service'],
			// Whole units from the screen, cents for the database.
			'spend_cents' => '' === self::str( $request['spend'] ) ? '' : (string) ( (int) $request['spend'] * ( 10 ** \Bookalia\Services\Money::decimals( self::currency() ) ) ),
		);
		// No sorting or filtering by numbers the person may not see. They count all bookings, so
		// someone who only sees their own does not get them either.
		$all = \Bookalia\Core\Visible::everything();
		if ( ! $all || ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) ) {
			$filters['visits']  = '';
			$filters['service'] = 0;
			$filters['tag']     = in_array( $filters['tag'], array( 'new', 'regular', 'missed' ), true ) ? '' : $filters['tag'];
			$filters['sort']    = 'visits' === $filters['sort'] ? '' : $filters['sort'];
		}
		if ( ! $all || ! current_user_can( Capabilities::cap( 'payments', 'view' ) ) ) {
			$filters['spend_cents'] = '';
			$filters['sort']        = 'spent' === $filters['sort'] ? '' : $filters['sort'];
		}
		return $filters;
	}

	/**
	 * A Y-m-d date in the business time zone, or null.
	 *
	 * @param string $date Date.
	 * @return DateTimeImmutable|null
	 */
	private static function local_date( string $date ): ?DateTimeImmutable {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return null;
		}
		$zone = (string) Plugin::instance()->settings()->get( 'general', 'timezone' );
		try {
			$tz = new DateTimeZone( '' !== $zone ? $zone : 'UTC' );
		} catch ( Throwable $e ) {
			$tz = new DateTimeZone( 'UTC' );
		}
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $tz );
		return $day && $day->format( 'Y-m-d' ) === $date ? $day : null;
	}

	/**
	 * Leave out what comes from bookings and payments for people who may not see those, or only
	 * their own.
	 *
	 * @param array $item Customer with visits, no_shows, last_visit and spent_cents.
	 * @return array
	 */
	public static function allowed_numbers( array $item ): array {
		$all = \Bookalia\Core\Visible::everything();
		if ( ! $all || ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) ) {
			$item = array_merge(
				$item,
				array(
					'visits'     => 0,
					'no_shows'   => 0,
					'last_visit' => '',
				),
				isset( $item['tag'] ) ? array( 'tag' => '' ) : array()
			);
		}
		if ( ! $all || ! current_user_can( Capabilities::cap( 'payments', 'view' ) ) ) {
			$item['spent_cents'] = 0;
		}
		return $item;
	}

	/**
	 * Add the money spent as text, like "$1,860".
	 *
	 * @param array $item Customer.
	 * @return array
	 */
	private static function with_money( array $item ): array {
		$item                = self::allowed_numbers( $item );
		$item['spent']       = \Bookalia\Services\Money::format( (int) $item['spent_cents'], self::currency() );
		$item['more_groups'] = array();

		/**
		 * Filter a customer before the admin app gets it. An add-on adds `more_groups`,
		 * the names of the smart groups the customer is in.
		 *
		 * @param array $item Customer.
		 */
		return (array) apply_filters( 'bookalia_customer_item', $item );
	}

	/**
	 * Business currency code.
	 *
	 * @return string
	 */
	private static function currency(): string {
		return (string) Plugin::instance()->settings()->get( 'general', 'currency' );
	}

	/**
	 * Whether the current person has a customers capability.
	 *
	 * @param string $action Action.
	 * @return bool
	 */
	private static function can( string $action ): bool {
		return current_user_can( Capabilities::MANAGE ) || current_user_can( Capabilities::cap( 'customers', $action ) );
	}

	/**
	 * A new customer before the input is added.
	 *
	 * @return array
	 */
	private static function defaults(): array {
		return array(
			'first_name'   => '',
			'last_name'    => '',
			'email'        => '',
			'phone_code'   => '',
			'phone'        => '',
			'birthday'     => '',
			'gender'       => '',
			'group_id'     => 0,
			'photo_id'     => 0,
			'note'         => '',
			'health_note'  => '',
			'marketing_ok' => false,
			'welcome'      => false,
			'source'       => 'admin',
			'status'       => 'active',
			'address'      => '',
			'tags'         => '',
		);
	}

	/**
	 * No customer with this id.
	 *
	 * @return WP_Error
	 */
	private static function customer_not_found(): WP_Error {
		return self::not_found( sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'customer' ) ) );
	}

	/**
	 * The database did not save.
	 *
	 * @return WP_Error
	 */
	private static function save_failed(): WP_Error {
		return new WP_Error( 'bookalia_save_failed', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not save this %s. Try again.', 'bookalia' ), bookalia_term( 'customer' ) ), array( 'status' => 500 ) );
	}
}
