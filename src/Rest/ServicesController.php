<?php
/**
 * REST routes for services.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Plugin;
use Bookalia\Services\Money;
use Bookalia\Services\ServiceRepository;
use Bookalia\Services\ServiceValidator;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Services and their extras. Extras need the Service extras
 * module; while it is off its field is left out of every response and ignored in requests.
 *
 * Add-ons can add their own service fields (deposit, other lengths) through the
 * bookalia_service_* filters and the bookalia_service_saved action.
 */
final class ServicesController extends Controller {

	/**
	 * Repository.
	 *
	 * @var ServiceRepository
	 */
	private ServiceRepository $repo;

	/**
	 * Set up the controller.
	 *
	 * @param ServiceRepository|null $repo Repository. Leave out for the default.
	 */
	public function __construct( ?ServiceRepository $repo = null ) {
		$this->repo = $repo ? $repo : new ServiceRepository();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$list_args                        = $this->list_args();
		$list_args['category_id']         = array(
			'type'    => 'integer',
			'default' => 0,
			'minimum' => 0,
		);
		$list_args['status']              = array(
			'type'    => 'string',
			'default' => '',
			'enum'    => array_merge( array( '' ), ServiceValidator::STATUSES ),
		);
		$list_args['per_page']['default'] = 200;

		register_rest_route(
			self::NAMESPACE,
			'/services',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'view' ) ),
					'args'                => $list_args,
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
			'/services/(?P<id>\d+)',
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
			'/services/setup',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'setup' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'services', 'view' ) ),
			)
		);
	}

	/**
	 * List services in category order.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_items( WP_REST_Request $request ) {
		$page     = (int) $request['page'];
		$per_page = (int) $request['per_page'];
		$result   = $this->repo->list( self::str( $request['search'] ), (int) $request['category_id'], self::str( $request['status'] ), $page, $per_page );
		return self::list_response( array_map( array( $this, 'prepare' ), $result['items'] ), $result['found'], $result['total'], $page, $per_page );
	}

	/**
	 * One service.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function get_item( WP_REST_Request $request ) {
		$service = $this->repo->find( (int) $request['id'] );
		return $service ? self::item_response( $this->prepare( $service ) ) : self::service_not_found();
	}

	/**
	 * Add a service.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$input   = $this->clean_input( $request, null );
		$service = array_merge( self::defaults(), $input );
		$errors  = $this->errors( $service, 0 );
		if ( $errors ) {
			return self::invalid( $errors );
		}

		$id = $this->repo->save( $service );
		if ( ! $id ) {
			return self::save_failed();
		}
		$this->saved( $id, $service, true );
		return self::item_response( $this->prepare( (array) $this->repo->find( $id ) ), 201 );
	}

	/**
	 * Change a service. Only the fields sent are changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::service_not_found();
		}

		$input   = $this->clean_input( $request, $existing );
		$service = array_merge( $existing, $input );
		$errors  = $this->errors( $service, $id );
		if ( $errors ) {
			return self::invalid( $errors );
		}

		if ( ! $this->repo->save( $input, $id ) ) {
			return self::save_failed();
		}
		$this->saved( $id, $input, false );
		return self::item_response( $this->prepare( (array) $this->repo->find( $id ) ) );
	}

	/**
	 * Delete a service that has no bookings.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function delete_item( WP_REST_Request $request ) {
		$id       = (int) $request['id'];
		$existing = $this->repo->find( $id );
		if ( ! $existing ) {
			return self::service_not_found();
		}
		if ( $this->repo->has_bookings( $id ) ) {
			return new WP_Error( 'bookalia_service_booked', sprintf( /* translators: %1$s, %2$s, %3$s: business words, like service or client. */ __( 'This %1$s has %2$s, so it cannot be deleted. Turn off online %3$s instead.', 'bookalia' ), bookalia_term( 'service' ), bookalia_term( 'booking', 'plural' ), bookalia_term( 'booking' ) ), array( 'status' => 409 ) );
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
	 * What the service screens need: currency, modules, and the extras to pick from.
	 *
	 * @return \WP_REST_Response
	 */
	public function setup() {
		$currency = self::currency();
		$extras   = self::on( 'service_extras' );
		$data     = array(
			'currency' => $currency,
			'decimals' => Money::decimals( $currency ),
			'symbol'   => Money::symbol( $currency ),
			'modules'  => array(
				'service_extras' => $extras,
			),
			'places'   => \Bookalia\Services\Places::labels(),
		);
		if ( $extras ) {
			$data['extras'] = $this->repo->options( 'service_extras' );
		}

		/**
		 * Filter what the service screens get. Add-ons can add their modules and settings.
		 *
		 * @param array $data Setup data.
		 */
		$data = (array) apply_filters( 'bookalia_service_setup', $data );
		return self::item_response( $data );
	}

	/**
	 * Add the shown amounts and leave out the fields of modules that are off.
	 *
	 * @param array $service Service from the repository.
	 * @return array
	 */
	public function prepare( array $service ): array {
		$currency                 = self::currency();
		$service['price']         = Money::to_decimal( $service['price_cents'], $currency );
		$service['price_display'] = $service['price_cents'] ? Money::format( $service['price_cents'], $currency ) : __( 'Free', 'bookalia' );
		$service['price_from']    = ! empty( $service['price_min_cents'] ) ? Money::to_decimal( (int) $service['price_min_cents'], $currency ) : '';
		$service['price_to']      = ! empty( $service['price_max_cents'] ) ? Money::to_decimal( (int) $service['price_max_cents'], $currency ) : '';
		$service['price_range']   = \Bookalia\Services\PriceRange::text( (int) ( $service['price_min_cents'] ?? 0 ), (int) ( $service['price_max_cents'] ?? 0 ), $currency );

		if ( ! self::on( 'service_extras' ) ) {
			unset( $service['extra_ids'] );
		}
		// How often it was booked is for people who may see all bookings.
		if ( ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) || ! \Bookalia\Core\Visible::everything() ) {
			$service['booked_month'] = 0;
		}

		/**
		 * Filter one service before it is sent. Add-ons can add their shown amounts here.
		 *
		 * @param array  $service  Service.
		 * @param string $currency ISO 4217 code.
		 */
		$service = (array) apply_filters( 'bookalia_service_prepare', $service, $currency );
		return $service;
	}

	/**
	 * Cleaned input. Fields of modules that are off are dropped, and linked ids
	 * that do not exist are dropped.
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param array|null      $existing The saved service, or null for a new one.
	 * @return array
	 */
	private function clean_input( WP_REST_Request $request, ?array $existing ): array {
		$params = $request->get_params();
		$input  = ServiceValidator::clean( $params, self::currency() );
		unset( $input['id'] );

		if ( ! self::on( 'service_extras' ) ) {
			unset( $input['extra_ids'] );
		}

		/**
		 * Filter the cleaned service input. Add-ons can clean their own fields from the raw
		 * request here.
		 *
		 * @param array      $input    Cleaned input.
		 * @param array      $params   What was sent, cleaned.
		 * @param array|null $existing The saved service, or null for a new one.
		 * @param string     $currency ISO 4217 code.
		 */
		$input = (array) apply_filters( 'bookalia_service_input', $input, \Bookalia\Support\HookInput::clean( $params ), $existing, self::currency() );

		if ( isset( $input['extra_ids'] ) ) {
			$input['extra_ids'] = $this->repo->existing_ids( 'service_extras', $input['extra_ids'] );
		}
		return $input;
	}

	/**
	 * Problems with a full service, from Bookalia and from add-ons.
	 *
	 * @param array $service Full service.
	 * @param int   $id      Service id, 0 for a new one.
	 * @return array<string, string>
	 */
	private function errors( array $service, int $id ): array {
		$context = $this->context( $service, $id );

		/**
		 * Filter the problems with a service. Add-ons can check their own fields here.
		 *
		 * @param array<string, string> $errors  Field => message.
		 * @param array                 $service Full service.
		 * @param array                 $context What the validator knows about the site.
		 */
		return (array) apply_filters( 'bookalia_service_errors', ServiceValidator::validate( $service, $context ), $service, $context );
	}

	/**
	 * Tell add-ons a service was saved, so they can save their own fields.
	 *
	 * @param int   $id    Service id.
	 * @param array $input Fields that were saved.
	 * @param bool  $isnew Whether the service is new.
	 * @return void
	 */
	private function saved( int $id, array $input, bool $isnew ): void {
		/**
		 * After a service is saved.
		 *
		 * @param int   $id    Service id.
		 * @param array $input Cleaned fields that were sent.
		 * @param bool  $isnew Whether the service is new.
		 */
		do_action( 'bookalia_service_saved', $id, $input, $isnew );
	}

	/**
	 * What the validator needs to know about the rest of the site.
	 *
	 * @param array $service Full service.
	 * @param int   $id      Service id, 0 for a new one.
	 * @return array
	 */
	private function context( array $service, int $id ): array {
		$category = (int) ( $service['category_id'] ?? 0 );
		return array(
			'name_taken'  => $this->repo->name_taken( (string) $service['name'], $id ),
			'category_ok' => $category > 0 && array() !== $this->repo->existing_ids( 'categories', array( $category ) ),
			'currency'    => self::currency(),
		);
	}

	/**
	 * A new service before the input is added. Values from the design.
	 *
	 * @return array
	 */
	private static function defaults(): array {
		// Length, free time, where and notice times come from the business type (Settings, Booking defaults).
		return array_merge( self::base_defaults(), \Bookalia\Options\BookingDefaults::new_service() );
	}

	/**
	 * A new service before the business type defaults are added.
	 *
	 * @return array
	 */
	private static function base_defaults(): array {
		return array(
			'category_id'           => 0,
			'name'                  => '',
			'description'           => '',
			'photo_id'              => 0,
			'price_cents'           => null,
			'duration_min'          => 60,
			'buffer_before_min'     => 0,
			'buffer_after_min'      => 15,
			'capacity'              => 1,
			'extra_ids'             => array(),
			'min_notice_min'        => 120,
			'reschedule_notice_min' => 1440,
			'cancel_notice_min'     => 1440,
			'show_online'           => true,
			'show_price'            => true,
			'available_from'        => null,
			'available_to'          => null,
			'status'                => 'active',
			'sort'                  => 0,
			'place'                 => 'business',
			'meeting_link'          => '',
		);
	}

	/**
	 * Currency from the general settings.
	 *
	 * @return string
	 */
	public static function currency(): string {
		$currency = Plugin::instance()->settings()->get( 'general', 'currency' );
		return is_string( $currency ) && '' !== $currency ? $currency : 'USD';
	}

	/**
	 * Whether a module is on.
	 *
	 * @param string $id Module id.
	 * @return bool
	 */
	private static function on( string $id ): bool {
		return Plugin::instance()->modules()->is_enabled( $id );
	}

	/**
	 * No service with this id.
	 *
	 * @return WP_Error
	 */
	private static function service_not_found(): WP_Error {
		return self::not_found( sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'service' ) ) );
	}

	/**
	 * The database did not save.
	 *
	 * @return WP_Error
	 */
	private static function save_failed(): WP_Error {
		return new WP_Error( 'bookalia_save_failed', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not save this %s. Try again.', 'bookalia' ), bookalia_term( 'service' ) ), array( 'status' => 500 ) );
	}
}
