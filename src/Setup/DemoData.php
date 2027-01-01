<?php
/**
 * Optional demo data from the setup, and removing it again.
 *
 * @package Bookalia
 */

namespace Bookalia\Setup;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Services\CategoryRepository;
use Bookalia\Services\ExtraRepository;
use Bookalia\Services\ServiceRepository;
use Bookalia\Staff\StaffRepository;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Adds a sample category, services, extras, customers, bookings and payments, so a new owner can
 * see how Bookalia looks with real numbers. The services and extras come from the demo part of
 * the chosen business type, when there is one. Every row it adds is marked in one option, and
 * removing the demo deletes only those rows, never the owner's own data.
 */
final class DemoData {

	public const OPTION = 'bookalia_demo';

	/**
	 * Kinds of rows the demo adds, in the order they are removed.
	 */
	private const KINDS = array( 'payments', 'bookings', 'customers', 'extras', 'services', 'categories' );

	/**
	 * Demo customers: first and last name.
	 */
	private const PEOPLE = array( array( 'Alex', 'Morgan' ), array( 'Sam', 'Lee' ), array( 'Priya', 'Shah' ) );

	/**
	 * Demo bookings: day offset, time, service, customer, status, paid by.
	 */
	private const PLAN = array(
		array( -6, '11:00', 1, 2, 'no_show', '' ),
		array( -3, '15:00', 2, 1, 'completed', 'card' ),
		array( -1, '10:00', 1, 0, 'completed', 'cash' ),
		array( 0, '09:30', 0, 0, 'completed', 'cash' ),
		array( 0, '14:00', 1, 1, 'confirmed', '' ),
		array( 0, '16:30', 2, 2, 'pending', '' ),
		array( 1, '11:00', 1, 0, 'confirmed', '' ),
	);

	/**
	 * Whether demo data is in the site now.
	 *
	 * @return bool
	 */
	public static function has(): bool {
		$marked = self::marked();
		return (bool) array_filter( $marked );
	}

	/**
	 * How many demo rows of each kind are in the site.
	 *
	 * @return array<string, int>
	 */
	public static function counts(): array {
		return array_map( 'count', self::marked() );
	}

	/**
	 * Ids of the demo services, so lists can mark them as samples.
	 *
	 * @return int[]
	 */
	public static function service_ids(): array {
		return self::marked()['services'];
	}

	/**
	 * What the demo would add now, so the owner sees it before saying yes.
	 *
	 * @return array{type: string, category: string, services: array[], extras: string[], customers: int, bookings: int}
	 */
	public static function plan(): array {
		$set = self::content();
		return array(
			'type'      => $set['type'],
			'category'  => $set['category'],
			'services'  => array_map(
				static function ( array $s ): array {
					return array(
						'name'    => $s['name'],
						'minutes' => $s['minutes'],
					);
				},
				$set['services']
			),
			'extras'    => array_values( wp_list_pluck( $set['extras'], 'name' ) ),
			'customers' => count( self::PEOPLE ),
			'bookings'  => count( self::PLAN ),
		);
	}

	/**
	 * The category, services and extras to add: the business type's demo part, or a general set.
	 *
	 * @return array{type: string, name: string, color: string, category: string, services: array[], extras: array[]}
	 */
	private static function content(): array {
		$type   = Presets::current();
		$preset = '' !== $type ? Presets::find( $type ) : null;
		// A type with no demo services (add-ons add their own items) adds no services either.
		if ( $preset ) {
			return array(
				'type'     => $type,
				'name'     => $preset['name'],
				'color'    => $preset['color'],
				'category' => '' !== $preset['demo']['category'] ? $preset['demo']['category'] : __( 'Sample services', 'bookalia' ),
				'services' => $preset['demo']['services'],
				'extras'   => $preset['demo']['extras'],
			);
		}
		$row = static function ( string $name, int $minutes, int $price ): array {
			return array(
				'name'        => $name,
				'description' => '',
				'minutes'     => $minutes,
				'price'       => $price,
				'before'      => 0,
				'after'       => 15,
				'place'       => 'business',
			);
		};
		return array(
			'type'     => '',
			'name'     => '',
			'color'    => '#5B4BF5',
			'category' => __( 'Sample services', 'bookalia' ),
			'services' => array(
				$row( __( 'First visit', 'bookalia' ), 30, 4000 ),
				$row( __( 'Standard session', 'bookalia' ), 60, 8000 ),
				$row( __( 'Long session', 'bookalia' ), 90, 11000 ),
			),
			'extras'   => array(
				array(
					'name'    => __( 'Extra 15 minutes', 'bookalia' ),
					'minutes' => 15,
					'price'   => 2000,
				),
			),
		);
	}

	/**
	 * Add the demo data. Does nothing when it is already there.
	 *
	 * @return array<string, int> Counts.
	 */
	public static function add(): array {
		if ( self::has() ) {
			return self::counts();
		}
		$marked   = array_fill_keys( self::KINDS, array() );
		$currency = (string) Plugin::instance()->settings()->get( 'general', 'currency' );
		$zone     = AvailabilityLoader::timezone( '' );
		$staff    = new StaffRepository();
		$owner    = $staff->owner_id();
		if ( ! $owner ) {
			$owner = $staff->ensure_default( wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), (string) get_option( 'admin_email' ) );
		}
		$location = \Bookalia\Locations\BusinessPlace::id();

		$set      = self::content();
		$note     = __( 'Demo data. Remove it in Settings, Look.', 'bookalia' );
		$category = ! $set['services'] ? 0 : ( new CategoryRepository() )->save(
			array(
				'name'        => $set['category'],
				'color'       => $set['color'],
				'description' => $note,
				'show_online' => 1,
				'sort'        => 99,
			)
		);
		if ( $category ) {
			$marked['categories'][] = $category;
		}

		$services = array();
		$repo     = new ServiceRepository();
		foreach ( $set['services'] as $i => $row ) {
			// A service with the same name is the owner's own, so the demo leaves it alone.
			if ( $repo->name_taken( $row['name'] ) ) {
				continue;
			}
			$id = $repo->save(
				array(
					'category_id'       => $category,
					'name'              => $row['name'],
					'description'       => '' !== $row['description'] ? $row['description'] : $note,
					'price_cents'       => $row['price'],
					'duration_min'      => $row['minutes'],
					'buffer_before_min' => $row['before'],
					'buffer_after_min'  => $row['after'],
					'place'             => $row['place'],
					'show_online'       => 1,
					'show_price'        => 1,
					'status'            => 'active',
					'min_notice_min'    => (int) \Bookalia\Bookings\BookingRules::get( 'earliest_min' ),
					'sort'              => 90 + $i,
				)
			);
			if ( $id ) {
				$services[]           = array( $id, $row['minutes'], $row['price'] );
				$marked['services'][] = $id;
			}
		}

		if ( $services && Schema::exists( 'service_extras' ) ) {
			$extras = new ExtraRepository();
			foreach ( $set['extras'] as $i => $row ) {
				$id = $extras->save(
					array(
						'name'         => $row['name'],
						'description'  => $note,
						'price_cents'  => $row['price'],
						'duration_min' => $row['minutes'],
						'min_qty'      => 0,
						'max_qty'      => max( 1, (int) ( $row['max'] ?? 1 ) ),
						'status'       => 'active',
						'sort'         => 90 + $i,
						'service_ids'  => wp_list_pluck( $services, 0 ),
					)
				);
				if ( $id ) {
					$marked['extras'][] = $id;
				}
			}
		}

		$customers = array();
		$people    = new CustomerRepository();
		foreach ( self::PEOPLE as $person ) {
			$id = $people->save(
				array(
					'first_name' => $person[0],
					'last_name'  => $person[1],
					'email'      => strtolower( $person[0] . '.' . $person[1] ) . '@example.com',
					'note'       => __( 'Demo customer.', 'bookalia' ),
					'source'     => 'demo',
					'status'     => 'active',
				)
			);
			if ( $id ) {
				$customers[]           = $id;
				$marked['customers'][] = $id;
			}
		}

		if ( $services && $customers ) {
			$today = new DateTimeImmutable( 'today', $zone );
			foreach ( self::PLAN as $row ) {
				$service = $services[ $row[2] % count( $services ) ];
				$who     = $customers[ $row[3] % count( $customers ) ];
				$booking = self::booking( $today, $row, $service, $who, $owner, $location, $currency, $zone );
				if ( $booking ) {
					$marked['bookings'][] = $booking[0];
					if ( $booking[1] ) {
						$marked['payments'][] = $booking[1];
					}
				}
			}
		}

		update_option( self::OPTION, $marked, false );

		/**
		 * After the demo data is added. Add-ons can add sample rental items here.
		 *
		 * @param string $type The business type, or an empty string.
		 */
		do_action( 'bookalia_demo_added', $set['type'] );
		return self::counts();
	}

	/**
	 * Remove every demo row. The owner's own data stays.
	 *
	 * @return array<string, int> How many rows of each kind were removed.
	 */
	public static function remove(): array {
		global $wpdb;
		$marked  = self::marked();
		$removed = array_fill_keys( self::KINDS, 0 );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own tables, removing marked rows.
		foreach ( $marked['payments'] as $id ) {
			$removed['payments'] += (int) $wpdb->delete( Schema::table( 'payments' ), array( 'id' => (int) $id ), array( '%d' ) );
		}
		foreach ( $marked['bookings'] as $id ) {
			$items = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE booking_id = %d', Schema::table( 'booking_items' ), (int) $id ) ) );
			foreach ( $items as $item ) {
				$wpdb->delete( Schema::table( 'booking_extras' ), array( 'booking_item_id' => $item ), array( '%d' ) );
			}
			foreach ( array( 'booking_items', 'booking_history', 'payments' ) as $table ) {
				$wpdb->delete( Schema::table( $table ), array( 'booking_id' => (int) $id ), array( '%d' ) );
			}
			$removed['bookings'] += (int) $wpdb->delete( Schema::table( 'bookings' ), array( 'id' => (int) $id ), array( '%d' ) );
		}
		// phpcs:enable
		$people = new CustomerRepository();
		foreach ( $marked['customers'] as $id ) {
			// A demo customer with a real booking stays, so no booking loses its customer.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live check.
			if ( ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE customer_id = %d LIMIT 1', Schema::table( 'bookings' ), (int) $id ) ) ) {
				$removed['customers'] += $people->delete( (int) $id ) ? 1 : 0;
			}
		}
		$extras = new ExtraRepository();
		foreach ( $marked['extras'] as $id ) {
			$removed['extras'] += $extras->delete( (int) $id ) ? 1 : 0;
		}
		$services = new ServiceRepository();
		foreach ( $marked['services'] as $id ) {
			// A demo service the owner has since booked for real stays, so no booking loses its service.
			if ( ! $services->has_bookings( (int) $id ) ) {
				$removed['services'] += $services->delete( (int) $id ) ? 1 : 0;
			}
		}
		$categories = new CategoryRepository();
		foreach ( $marked['categories'] as $id ) {
			if ( 0 === $categories->service_count( (int) $id ) ) {
				$removed['categories'] += $categories->delete( (int) $id ) ? 1 : 0;
			}
		}
		delete_option( self::OPTION );

		/**
		 * After the demo data is removed. Add-ons can remove their sample rental items here.
		 */
		do_action( 'bookalia_demo_removed' );
		return $removed;
	}

	/**
	 * Add one demo booking, and its payment when it is paid.
	 *
	 * @param DateTimeImmutable $today    Start of today, local.
	 * @param array             $row      Day offset, time, service, customer, status, paid by.
	 * @param array             $service  Id, minutes, price in cents.
	 * @param int               $customer Customer id.
	 * @param int               $staff    Staff id.
	 * @param int               $location Location id.
	 * @param string            $currency Currency.
	 * @param DateTimeZone      $zone     Business time zone.
	 * @return array{0: int, 1: int}|null Booking id and payment id.
	 */
	private static function booking( DateTimeImmutable $today, array $row, array $service, int $customer, int $staff, int $location, string $currency, DateTimeZone $zone ): ?array {
		global $wpdb;
		list( $hour, $minute ) = array_map( 'intval', explode( ':', (string) $row[1] ) );
		$start                 = $today->modify( ( $row[0] >= 0 ? '+' : '' ) . (int) $row[0] . ' days' )->setTime( $hour, $minute );
		$utc                   = new DateTimeZone( 'UTC' );
		$start_utc             = $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$end_utc               = $start->modify( '+' . (int) $service[1] . ' minutes' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$paid                  = '' !== $row[5];
		$repo                  = new \Bookalia\Bookings\BookingRepository();
		$id                    = $repo->insert(
			array(
				'customer_id' => $customer,
				'location_id' => $location ? $location : null,
				'status'      => (string) $row[4],
				'start_utc'   => $start_utc,
				'end_utc'     => $end_utc,
				'timezone'    => $zone->getName(),
				'total_cents' => (int) $service[2],
				'paid_cents'  => $paid ? (int) $service[2] : 0,
				'pay_status'  => $paid ? 'paid' : 'unpaid',
				'currency'    => $currency,
				'source'      => 'demo',
			),
			array(
				'service_id'   => (int) $service[0],
				'staff_id'     => $staff,
				'start_utc'    => $start_utc,
				'end_utc'      => $end_utc,
				'duration_min' => (int) $service[1],
				'price_cents'  => (int) $service[2],
			)
		);
		if ( ! $id ) {
			return null;
		}
		$repo->log( $id, 'created', array( 'source' => 'demo' ) );
		if ( ! $paid ) {
			return array( $id, 0 );
		}
		$payment = $repo->add_payment( $id, $customer, (int) $service[2], $currency, (string) $row[5] );
		// The payment happened at the visit, not now.
		$at = min( $end_utc, gmdate( 'Y-m-d H:i:s' ) );
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table.
			Schema::table( 'payments' ),
			array(
				'paid_at_utc' => $at,
				'created_at'  => $at,
			),
			array( 'id' => $payment )
		);
		return array( $id, $payment );
	}

	/**
	 * The marked demo rows, keyed by kind.
	 *
	 * @return array<string, int[]>
	 */
	private static function marked(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::KINDS as $kind ) {
			$out[ $kind ] = array_values( array_filter( array_map( 'intval', (array) ( $saved[ $kind ] ?? array() ) ) ) );
		}
		return $out;
	}
}
