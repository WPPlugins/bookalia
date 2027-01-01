<?php
/**
 * The next free time for a service: the soonest start, looking ahead window by window.
 *
 * @package Bookalia
 */

namespace Bookalia\Availability;

use Bookalia\Domain\Availability\Slot;
use DateTimeImmutable;
use DateTimeInterface;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Used by the website form ("Next free") and the New booking drawer. It reads the same
 * free times as the calendar, so it never offers a time that cannot be booked.
 */
final class NextFree {

	/**
	 * How many days ahead it looks at most.
	 */
	public const LOOK_DAYS = 126;

	/**
	 * Find the next free time.
	 *
	 * @param array  $args    Query args: service and extras.
	 * @param string $today   Local today, Y-m-d.
	 * @param bool   $admin   True for the admin (hidden services count, no booking rules limits).
	 * @param array  $context Extra context for filters (params) and booking (the one that moves).
	 * @return array|WP_Error Array with next (date, time, start, staff_id) or null, and timezone.
	 */
	public static function find( array $args, string $today, bool $admin = false, array $context = array() ) {
		unset( $args['from'], $args['to'] );
		$limit  = $admin ? self::LOOK_DAYS : min( self::LOOK_DAYS, AvailabilityLoader::max_days_ahead() + 1 );
		$start  = new DateTimeImmutable( $today );
		$slots  = array();
		$zone   = '';
		$offset = 0;
		while ( $offset < $limit && ! $slots ) {
			$days = min( AvailabilityRequest::MAX_DAYS, $limit - $offset );
			$req  = AvailabilityRequest::from_args(
				array_merge(
					$args,
					array(
						'from' => $start->modify( '+' . $offset . ' days' )->format( 'Y-m-d' ),
						'to'   => $start->modify( '+' . ( $offset + $days - 1 ) . ' days' )->format( 'Y-m-d' ),
					)
				),
				$today
			);
			if ( ! $req->ok() ) {
				return new WP_Error( 'bookalia_invalid', (string) reset( $req->errors ), array( 'status' => 400 ) );
			}
			$loader        = AvailabilityLoader::make();
			$loader->admin = $admin;
			$loader->for_booking( (array) ( $context['booking'] ?? array() ), $req->service );
			$loaded = $loader->load( $req );
			if ( is_wp_error( $loaded ) ) {
				return $loaded;
			}
			list( $input, $query ) = $loaded;
			$zone                  = $input->location->timezone->getName();
			$found                 = $loader->engine()->find( $input, $query );
			if ( ! $admin ) {
				/** This filter is documented in src/Rest/AvailabilityController.php */
				$found = (array) apply_filters(
					'bookalia_available_slots',
					$found,
					array(
						'input'       => $input,
						'query'       => $query,
						'params'      => isset( $context['params'] ) && is_array( $context['params'] ) ? $context['params'] : array(),
						'location_id' => $loader->location_id,
					)
				);
			}
			$slots   = array_values( $found );
			$offset += $days;
		}

		usort( $slots, static fn( Slot $a, Slot $b ): int => $a->start_utc <=> $b->start_utc );
		$first = $slots[0] ?? null;
		$out   = array(
			'next'     => $first ? self::slot( $first ) : null,
			'timezone' => $zone,
		);

		/**
		 * The next free time. Add-ons can add more to it.
		 *
		 * @param array  $out   next and timezone.
		 * @param Slot[] $slots Free slots in the first window that has any, soonest first.
		 * @param array  $args  Query args.
		 * @param bool   $admin True in the admin.
		 */
		return (array) apply_filters( 'bookalia_next_free', $out, $slots, $args, $admin );
	}

	/**
	 * One slot for the response.
	 *
	 * @param Slot $slot Slot.
	 * @return array
	 */
	public static function slot( Slot $slot ): array {
		return array(
			'date'     => $slot->local_date(),
			'time'     => $slot->local_time(),
			'start'    => $slot->start_utc->format( DateTimeInterface::ATOM ),
			'staff_id' => $slot->staff_id,
		);
	}
}
