<?php
/**
 * REST routes for the owner's own details, hours, breaks and days off.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Plugin;
use Bookalia\Staff\Shifts;
use Bookalia\Staff\StaffRepository;
use Bookalia\Staff\StaffValidator;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * The owner's own calendar: details, services, hours, breaks and days off.
 */
final class MyScheduleController extends Controller {

	/**
	 * Fields the owner can change here.
	 */
	private const FIELDS = array( 'first_name', 'last_name', 'email', 'phone_code', 'phone', 'role_title', 'color', 'service_ids' );

	/**
	 * Repository.
	 *
	 * @var StaffRepository
	 */
	private StaffRepository $repo;

	/**
	 * Set up the controller.
	 *
	 * @param StaffRepository|null $repo Repository. Leave out for the default.
	 */
	public function __construct( ?StaffRepository $repo = null ) {
		$this->repo = $repo ? $repo : new StaffRepository();
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/my-schedule',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'staff', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					// The callback also asks for the right to edit services when the owner's services change.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'staff', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/my-schedule/shifts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_shifts' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'staff', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_shifts' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'staff', 'edit' ) ),
				),
			)
		);
	}

	/**
	 * The owner, the services they can do and the business time zone.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_item() {
		return self::item_response( $this->payload( $this->owner_id() ) );
	}

	/**
	 * Change the owner's details. Only the fields sent are changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$id       = $this->owner_id();
		$existing = (array) $this->repo->find( $id );
		$input    = array_intersect_key( StaffValidator::clean_profile( $request->get_params() ), array_flip( self::FIELDS ) );
		if ( isset( $input['service_ids'] ) ) {
			$input['service_ids'] = $this->repo->existing_ids( 'services', $input['service_ids'] );
			$old                  = array_map( 'intval', (array) ( $existing['service_ids'] ?? array() ) );
			$new                  = array_map( 'intval', $input['service_ids'] );
			sort( $old );
			sort( $new );
			// A service nobody gives can not be booked, so this needs the right to edit services too.
			if ( $old !== $new && ! current_user_can( Capabilities::cap( 'services', 'edit' ) ) ) {
				return self::invalid( array( 'service_ids' => sprintf( /* translators: %s: business word, like bookings. */ __( 'You do not have permission to change %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ) ) );
			}
		}

		// The daily schedule and booking alerts, with customer details, go to this address.
		if ( isset( $input['email'] ) && strtolower( (string) ( $existing['email'] ?? '' ) ) !== strtolower( (string) $input['email'] ) && ! Capabilities::can_share_bookings() ) {
			return self::invalid( array( 'email' => __( 'You do not have permission to change the email that gets the alerts', 'bookalia' ) ) );
		}

		$staff  = array_merge( $existing, $input );
		$errors = StaffValidator::validate_profile( $staff, $this->repo->count_of( 'services' ) );
		/**
		 * Filters the errors for the owner's details, so an add-on can add its own checks.
		 *
		 * @param array<string, string> $errors Field => message.
		 * @param array                 $staff  The owner's details after this change.
		 * @param int                   $id     The owner's staff id.
		 */
		$errors = (array) apply_filters( 'bookalia_owner_profile_errors', $errors, $staff, $id );
		if ( $errors ) {
			return self::invalid( $errors );
		}

		if ( isset( $input['first_name'] ) || isset( $input['last_name'] ) ) {
			$input['first_name'] = (string) $staff['first_name'];
			$input['last_name']  = (string) $staff['last_name'];
			$input['name']       = trim( $input['first_name'] . ' ' . $input['last_name'] );
		}
		if ( ! $this->repo->save( $input, $id ) ) {
			return new WP_Error( 'bookalia_save_failed', __( 'We could not save your details. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return self::item_response( $this->payload( $id ) );
	}

	/**
	 * Everything in the Shifts drawer.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_shifts() {
		return self::item_response( ( new Shifts( $this->repo ) )->get( $this->owner_id() ) );
	}

	/**
	 * Save the Shifts drawer.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_shifts( WP_REST_Request $request ) {
		$id     = $this->owner_id();
		$shifts = new Shifts( $this->repo );
		$errors = $shifts->save( $id, $request->get_params() );
		if ( $errors ) {
			return self::invalid( $errors );
		}
		return self::item_response( $shifts->get( $id ) );
	}

	/**
	 * The owner's staff id. Adds them when nobody is there yet.
	 *
	 * @return int
	 */
	private function owner_id(): int {
		$id = $this->repo->owner_id();
		if ( ! $id ) {
			$id = $this->repo->ensure_default( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), (string) get_option( 'admin_email' ) );
		}
		return $id;
	}

	/**
	 * Screen payload.
	 *
	 * @param int $id Staff id.
	 * @return array
	 */
	private function payload( int $id ): array {
		$staff          = (array) $this->repo->find( $id );
		$zone           = \Bookalia\Availability\AvailabilityLoader::timezone( '' );
		$start          = new \DateTimeImmutable( 'today', $zone );
		$utc            = new \DateTimeZone( 'UTC' );
		$staff['today'] = ! current_user_can( Capabilities::cap( 'bookings', 'view' ) ) || ! \Bookalia\Core\Visible::everything() ? 0 : $this->repo->booking_count(
			$id,
			$start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
			$start->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' )
		);

		return array(
			'staff'     => $staff,
			'services'  => $this->repo->services(),
			'open_days' => $this->repo->open_days(),
			'timezone'  => (string) Plugin::instance()->settings()->get( 'general', 'timezone' ),
		);
	}
}
