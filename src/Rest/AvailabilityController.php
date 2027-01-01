<?php
/**
 * REST route for free times: GET bookalia/v1/availability.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Availability\AvailabilityRequest;
use Bookalia\Availability\NextFree;
use Bookalia\Domain\Availability\Slot;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Public and read only, because the booking form on the website needs it before anyone logs in.
 * It only shows what customers could book anyway: services shown online, at the hours the
 * business is open. It never shows who booked or why a time is taken. Inputs are checked and the
 * date range is limited (AvailabilityRequest::MAX_DAYS).
 *
 * Query args: service (required), from and to (local Y-m-d) and extras ("3,5:2" or extras[3]=1).
 */
final class AvailabilityController extends Controller {

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_items' ),
				// Public on purpose: the free times the website booking form shows to every visitor. Read only.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/availability/next',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'next' ),
				// Public on purpose: the next free time for the website booking form. Read only.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * The next free time for the website form, looking ahead as far as people can book.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function next( WP_REST_Request $request ) {
		$today = ( new DateTimeImmutable( 'now', AvailabilityLoader::timezone( '' ) ) )->format( 'Y-m-d' );
		$out   = NextFree::find( self::args( $request ), $today, false, array( 'params' => \Bookalia\Support\HookInput::clean( $request->get_params() ) ) );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$response = self::item_response( $out );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Checked query args for the availability engine.
	 *
	 * @param WP_REST_Request $request Request.
	 * @param bool            $admin   True for the admin's own screens.
	 * @return array
	 */
	public static function args( WP_REST_Request $request, bool $admin = false ): array {
		$args = array();
		foreach ( array( 'service', 'from', 'to', 'extras' ) as $key ) {
			$value = $request->get_param( $key );
			if ( null !== $value ) {
				$args[ $key ] = is_array( $value ) ? $value : ( is_scalar( $value ) ? (string) $value : '' );
			}
		}
		/**
		 * What is asked from the free times. Add-ons with their own loader (see
		 * bookalia_availability_loader) can add args for it here.
		 *
		 * @param array $args   Args for AvailabilityRequest::from_args().
		 * @param array $params What was sent, cleaned.
		 * @param bool  $admin  True for the admin's own screens.
		 */
		return (array) apply_filters( 'bookalia_availability_args', $args, \Bookalia\Support\HookInput::clean( $request->get_params() ), $admin );
	}

	/**
	 * Free times, grouped by local date.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function get_items( WP_REST_Request $request ) {
		$today = ( new DateTimeImmutable( 'now', AvailabilityLoader::timezone( '' ) ) )->format( 'Y-m-d' );
		$req   = AvailabilityRequest::from_args( self::args( $request ), $today );
		if ( ! $req->ok() ) {
			return self::invalid( $req->errors );
		}

		$loader = AvailabilityLoader::make();
		$loaded = $loader->load( $req );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $input, $query ) = $loaded;

		$slots = $loader->engine()->find( $input, $query );

		/**
		 * Free times for the website form. Add-ons can keep only times that fit a whole group.
		 *
		 * @param \Bookalia\Domain\Availability\Slot[] $slots   Free slots.
		 * @param array                                $context input, query, params (what was sent, cleaned) and location_id.
		 */
		$slots = array_values(
			(array) apply_filters(
				'bookalia_available_slots',
				$slots,
				array(
					'input'       => $input,
					'query'       => $query,
					'params'      => \Bookalia\Support\HookInput::clean( $request->get_params() ),
					'location_id' => $loader->location_id,
				)
			)
		);

		$data = self::shape( $req, $loader->location_id, $input->location->timezone, $query->length_min( $input->service ), $slots );
		// Settings, Booking form can show taken times greyed out. Only the time is shared, never who or why.
		if ( $request->get_param( 'booked' ) && \Bookalia\Front\FormSettings::get( 'slot_booked' ) ) {
			$data = self::add_booked( $data, $loader->engine()->grid( $input, $query ), $input->location->timezone );
		}

		$response = self::item_response( $data );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Add the taken times to each day: grid starts in working hours that are not free.
	 *
	 * @param array                $data     Response from shape().
	 * @param array<string, int[]> $grid     Local date => UTC timestamps from the engine.
	 * @param DateTimeZone         $timezone Location time zone.
	 * @return array
	 */
	public static function add_booked( array $data, array $grid, DateTimeZone $timezone ): array {
		foreach ( $data['days'] as $i => $day ) {
			$free  = array_column( $day['times'], 'time' );
			$taken = array();
			foreach ( $grid[ $day['date'] ] ?? array() as $ts ) {
				$local = ( new DateTimeImmutable( '@' . $ts ) )->setTimezone( $timezone );
				$time  = $local->format( 'H:i' );
				if ( ! in_array( $time, $free, true ) ) {
					$taken[] = array(
						'time'  => $time,
						'start' => $local->setTimezone( new DateTimeZone( 'UTC' ) )->format( DateTimeInterface::ATOM ),
					);
				}
			}
			$data['days'][ $i ]['booked'] = $taken;
		}
		return $data;
	}

	/**
	 * The response: every date in the range, each with its free times.
	 *
	 * @param AvailabilityRequest $req         Request.
	 * @param int                 $location_id Location used, or 0.
	 * @param DateTimeZone        $timezone    Location time zone.
	 * @param int                 $length      Booking length in minutes.
	 * @param Slot[]              $slots       Free slots.
	 * @return array
	 */
	public static function shape( AvailabilityRequest $req, int $location_id, DateTimeZone $timezone, int $length, array $slots ): array {
		$days = array();
		$date = new DateTimeImmutable( $req->from, new DateTimeZone( 'UTC' ) );
		$last = $req->to;
		while ( $date->format( 'Y-m-d' ) <= $last ) {
			$days[ $date->format( 'Y-m-d' ) ] = array();
			$date                             = $date->modify( '+1 day' );
		}

		foreach ( $slots as $slot ) {
			$day = $slot->local_date();
			if ( ! array_key_exists( $day, $days ) ) {
				continue;
			}
			$days[ $day ][] = $slot->to_array();
		}

		$out = array();
		foreach ( $days as $day => $times ) {
			$out[] = array(
				'date'  => $day,
				'times' => $times,
			);
		}

		return array(
			'service'    => $req->service,
			'location'   => $location_id,
			'timezone'   => $timezone->getName(),
			'from'       => $req->from,
			'to'         => $req->to,
			'length_min' => $length,
			'days'       => $out,
		);
	}
}
