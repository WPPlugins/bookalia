<?php
/**
 * Making and moving bookings, with a fresh availability check every time.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Availability\AvailabilityRequest;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Customers\CustomerRepository;
use Bookalia\Customers\CustomerValidator;
use Bookalia\Services\Money;
use Bookalia\Services\Places;
use DateTimeImmutable;
use DateTimeZone;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Every save takes a database lock, checks the time is still free with the same engine
 * that shows free times, then writes. So two people booking the same time at once cannot
 * both get it. "Pick any time" (manual) skips the free time check on purpose.
 */
final class BookingService {

	/**
	 * Customers this request made (not ones it found by email or mobile).
	 *
	 * @var array<int, bool>
	 */
	private static array $made_customers = array();

	/**
	 * Whether this request made this customer, so it is not someone who was already here.
	 *
	 * @param int $customer_id Customer id.
	 * @return bool
	 */
	public static function customer_made_now( int $customer_id ): bool {
		return ! empty( self::$made_customers[ $customer_id ] );
	}

	/**
	 * Customers who were already here and got a yes to offers and news in this request, from
	 * someone who did not prove yet that they are this customer.
	 *
	 * @var array<int, bool>
	 */
	private static array $said_yes = array();

	/**
	 * Whether this request asked for offers and news for a customer without proof so far.
	 *
	 * @param int $customer_id Customer id.
	 * @return bool
	 */
	public static function said_yes_to_news( int $customer_id ): bool {
		return ! empty( self::$said_yes[ $customer_id ] );
	}

	/**
	 * Save the yes to offers and news, after the email of this customer was proven.
	 *
	 * @param int $customer_id Customer id.
	 * @return void
	 */
	public static function keep_news( int $customer_id ): void {
		unset( self::$said_yes[ $customer_id ] );
		( new CustomerRepository() )->save( array( 'marketing_ok' => true ), $customer_id );
	}

	/**
	 * Whether the signed in person is this customer.
	 *
	 * @param CustomerRepository $repo        Customers.
	 * @param int                $customer_id Customer id.
	 * @return bool
	 */
	private static function signed_in_as( CustomerRepository $repo, int $customer_id ): bool {
		$user = get_current_user_id();
		$c    = $user ? $repo->find( $customer_id ) : null;
		return $c && (int) ( $c['wp_user_id'] ?? 0 ) === $user;
	}

	/**
	 * Seconds to wait for the lock.
	 */
	public const LOCK_WAIT = 10;

	/**
	 * Repository.
	 *
	 * @var BookingRepository
	 */
	private BookingRepository $repo;

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $db;

	/**
	 * Website mode: only services shown online, and the "how early" and "how far ahead"
	 * rules apply. Admin mode (the default) books any active service at any time.
	 *
	 * @var bool
	 */
	public bool $public = false;

	/**
	 * Set up.
	 *
	 * @param BookingRepository|null $repo Repository.
	 */
	public function __construct( ?BookingRepository $repo = null ) {
		global $wpdb;
		$this->db   = $wpdb;
		$this->repo = $repo ? $repo : new BookingRepository();
	}

	/**
	 * Make a booking.
	 *
	 * @param array $in customer_id or new_customer (first_name, last_name, email, phone_code, phone),
	 *                  service_id, extras (id => qty), staff ("any" or id), date (Y-m-d), time (H:i),
	 *                  manual (bool), status, note, add_amount, pay ("unpaid", "paid" or "venue"),
	 *                  source.
	 * @return array|WP_Error The booking.
	 */
	public function create( array $in ) {
		$errors  = array();
		$service = $this->service( (int) ( $in['service_id'] ?? 0 ) );
		if ( ! $service ) {
			$errors['service_id'] = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick the %s', 'bookalia' ), bookalia_term( 'service' ) );
		} else {
			$service = self::chosen_service( $service, $in );
		}
		$status = (string) ( $in['status'] ?? 'confirmed' );
		if ( ! Statuses::exists( $status ) ) {
			$errors['status'] = __( 'Pick a status from the list', 'bookalia' );
		}
		$pay = (string) ( $in['pay'] ?? 'unpaid' );
		if ( ! in_array( $pay, BookingRepository::PAY, true ) ) {
			$errors['pay'] = __( 'Pick what happens with the payment', 'bookalia' );
		}
		$currency = self::currency();
		$add      = isset( $in['add_amount'] ) && '' !== (string) $in['add_amount'] ? Money::to_cents( $in['add_amount'], $currency ) : 0;
		if ( null === $add || $add < 0 ) {
			$errors['add_amount'] = __( 'The additional amount must be 0 or more', 'bookalia' );
		}
		$when = self::local( (string) ( $in['date'] ?? '' ), (string) ( $in['time'] ?? '' ) );
		if ( ! $when ) {
			$errors['time'] = __( 'Pick a time', 'bookalia' );
		}
		$extras = $service ? $this->extras( (int) $service['id'], (array) ( $in['extras'] ?? array() ) ) : array();
		if ( null === $extras ) {
			$errors['extras'] = __( 'Check the extras', 'bookalia' );
		}
		$place   = $service ? Places::clean( $service['place'] ?? '' ) : Places::BUSINESS;
		$address = Places::CUSTOMER === $place ? Places::address( $in['address'] ?? '' ) : '';
		if ( Places::CUSTOMER === $place && '' === $address ) {
			$errors['address'] = __( 'Add the address where it happens', 'bookalia' );
		}
		$customer = $errors ? 0 : $this->customer( $in );
		if ( is_wp_error( $customer ) ) {
			return $customer;
		}
		if ( ! $errors && $this->public ) {
			// Booking rules about the customer: most upcoming bookings and no-shows.
			$errors = CustomerLimits::errors( (int) $customer, $pay );
		}
		if ( ! $errors ) {
			/**
			 * Check a new booking before it is saved. Add-ons can check gift card and
			 * package choices here. Return field => message for each problem.
			 *
			 * @param array $errors   Problems so far (none).
			 * @param array $in       What was sent.
			 * @param int   $customer Customer id, 0 for none.
			 * @param array $service  The service.
			 */
			$errors = (array) apply_filters( 'bookalia_booking_errors', $errors, $in, (int) $customer, $service );
		}
		if ( $errors ) {
			$this->forget_new_customer( (int) $customer );
			return self::invalid( $errors );
		}

		$manual = ! $this->public && ! empty( $in['manual'] );

		$made = $this->locked(
			function () use ( $in, $service, $extras, $manual, $when, $status, $pay, $add, $currency, $customer, $place, $address ) {
				/**
				 * Pick the time of a new booking before the free times are checked, while the
				 * booking lock is held. Add-ons can book a day and a part of the day here and
				 * the exact time is set later. Return a slot (start_utc, end_utc, staff_id,
				 * length, timezone, location_id and people), a WP_Error, or null to check the free times.
				 *
				 * @param array|WP_Error|null $slot    Null.
				 * @param array               $service The service.
				 * @param array               $extras  The extras.
				 * @param array               $in      What was sent.
				 * @param bool                $public  True for website bookings.
				 */
				$slot = apply_filters( 'bookalia_booking_slot', null, $service, $extras, $in, $this->public );
				if ( ! is_wp_error( $slot ) && ! self::is_slot( $slot ) ) {
					$slot = $this->slot( $service, $extras, $when, $manual, 0, $in );
				}
				if ( is_wp_error( $slot ) ) {
					return $slot;
				}
				// The same person cannot be in two places at once (website bookings).
				if ( $this->public && $customer && self::customer_busy( (int) $customer, (string) $slot['start_utc'], (string) $slot['end_utc'] ) ) {
					/* translators: %s: business word for booking. */
					return self::invalid( array( 'time' => sprintf( __( 'You already have a %s at this time. Pick another time.', 'bookalia' ), bookalia_term( 'booking' ) ) ) );
				}
				$quote = Totals::quote(
					array(
						'in'          => $in,
						'service'     => $service,
						'extras'      => $extras,
						'add_cents'   => (int) $add,
						'staff_id'    => (int) $slot['staff_id'],
						// How many places this booking takes: 1 unless its slot says otherwise.
						'people'      => max( 1, (int) ( $slot['people'] ?? 1 ) ),
						'customer_id' => (int) $customer,
						'email'       => $this->email_of( $in, (int) $customer ),
						'location_id' => (int) $slot['location_id'],
						'start_utc'   => (string) $slot['start_utc'],
						'currency'    => $currency,
						'source'      => sanitize_key( (string) ( $in['source'] ?? 'admin' ) ),
						'public'      => $this->public,
					)
				);
				if ( $quote['errors'] ) {
					return self::invalid( $quote['errors'] );
				}
				$total = (int) $quote['total_cents'];
				$id    = $this->repo->insert(
					array(
						'customer_id'   => $customer ? $customer : null,
						'location_id'   => $slot['location_id'] ? $slot['location_id'] : null,
						'status'        => $status,
						'start_utc'     => $slot['start_utc'],
						'end_utc'       => $slot['end_utc'],
						'timezone'      => $slot['timezone'],
						'total_cents'   => $total,
						'extra_cents'   => (int) $add,
						'paid_cents'    => 'paid' === $pay ? $total : 0,
						'pay_status'    => 0 === (int) $total && ! empty( $in['free_is_paid'] ) ? 'paid' : $pay,
						'currency'      => $currency,
						'source'        => sanitize_key( (string) ( $in['source'] ?? 'admin' ) ),
						'private_note'  => sanitize_textarea_field( (string) ( $in['note'] ?? '' ) ),
						'customer_note' => sanitize_textarea_field( (string) ( $in['customer_note'] ?? '' ) ),
						'answers'       => ! empty( $in['answers'] ) && is_array( $in['answers'] ) ? (string) wp_json_encode( array_values( $in['answers'] ) ) : null,
						// Website bookings keep the visitor's language, so their emails use it.
						'locale'        => $this->public && determine_locale() !== get_locale() ? determine_locale() : '',
						'place'         => $place,
						'place_address' => $address,
						'meeting_link'  => Places::ONLINE === $place ? (string) ( $service['meeting_link'] ?? '' ) : '',
					),
					array(
						'service_id'   => (int) $service['id'],
						'staff_id'     => $slot['staff_id'],
						'start_utc'    => $slot['start_utc'],
						'end_utc'      => $slot['end_utc'],
						'duration_min' => $slot['length'],
						'price_cents'  => (int) $service['price_cents'],
						'people'       => max( 1, (int) ( $slot['people'] ?? 1 ) ),
						'extras'       => $extras,
					)
				);
				if ( ! $id ) {
					return new WP_Error( 'bookalia_save_failed', bookalia_text( 'errors.save_failed', __( 'We could not save this booking. Try again.', 'bookalia' ) ), array( 'status' => 500 ) );
				}
				$this->repo->log(
					$id,
					'created',
					array(
						'status' => $status,
						'manual' => $manual,
						'notify' => empty( $in['no_notify'] ),
					)
				);
				if ( 'paid' === $pay && $total > 0 ) {
					$this->repo->add_payment( $id, (int) $customer, $total, $currency, 'manual' );
				}
				$adjusted = Totals::short_lines( $quote );
				if ( $adjusted ) {
					/**
					 * After a booking with price lines (discounts, tax, fees) is saved, before
					 * anything else hears about it. Add-ons can record gift card and package use here.
					 *
					 * @param int   $id    Booking id.
					 * @param array $lines Lines: key, label, cents (minus for a discount).
					 * @param array $in    What was sent.
					 */
					do_action( 'bookalia_booking_adjusted', $id, $adjusted, $in );
				}
				/**
				 * After a booking is saved, with the lines that make up its total. Add-ons save
				 * their lines here (and count a coupon as used, for example).
				 *
				 * @param int   $id    Booking id.
				 * @param array $quote Totals::quote() result.
				 * @param array $in    What was sent.
				 */
				do_action( 'bookalia_booking_totals_saved', $id, $quote, $in );
				$booking = (array) $this->repo->find( $id );

				/**
				 * After a booking is made.
				 *
				 * @param array $booking The booking.
				 * @param array $in      What was sent.
				 */
				do_action( 'bookalia_booking_created', $booking, $in );
				return $booking;
			}
		);
		if ( is_wp_error( $made ) ) {
			$this->forget_new_customer( (int) $customer );
			return $made;
		}

		/**
		 * After a booking is made and the booking lock is free again. Add-ons can make more
		 * bookings here, like the other visits of a repeat booking.
		 *
		 * @param array $made   The booking.
		 * @param array $in     What was sent.
		 * @param bool  $public True for website bookings.
		 */
		return (array) apply_filters( 'bookalia_booking_made', $made, $in, $this->public );
	}

	/**
	 * The service as this booking uses it. Add-ons can change its
	 * length and price.
	 *
	 * @param array $service Service row.
	 * @param array $in      What was sent.
	 * @return array
	 */
	public static function chosen_service( array $service, array $in ): array {
		/**
		 * Filter the service a booking uses: duration_min and price_cents can change.
		 *
		 * @param array $service Service row.
		 * @param array $in      What was sent.
		 */
		$chosen = apply_filters( 'bookalia_booking_service', $service, $in );
		return is_array( $chosen ) ? $chosen : $service;
	}

	/**
	 * What a booking would cost, before it is made. Used by the booking form to show the
	 * lines (fees and taxes from add-ons).
	 *
	 * @param array $in service_id, extras, date, time, email and in (everything sent).
	 * @return array|WP_Error Totals::quote() result.
	 */
	public function quote( array $in ) {
		global $wpdb;
		$service = $this->service( (int) ( $in['service_id'] ?? 0 ) );
		if ( ! $service || ( $this->public && ! \Bookalia\Services\ServiceRepository::is_online( $service ) ) ) {
			return self::invalid( array( 'service_id' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick the %s', 'bookalia' ), bookalia_term( 'service' ) ) ) );
		}
		$service = self::chosen_service( $service, array_merge( (array) ( $in['in'] ?? array() ), $in ) );
		$extras  = $this->extras( (int) $service['id'], (array) ( $in['extras'] ?? array() ) );
		if ( null === $extras ) {
			return self::invalid( array( 'extras' => __( 'Check the extras', 'bookalia' ) ) );
		}
		$when  = self::local( (string) ( $in['date'] ?? '' ), (string) ( $in['time'] ?? '' ) );
		$email = sanitize_email( (string) ( $in['email'] ?? '' ) );
		$id    = 0;
		if ( is_email( $email ) ) {
			$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE email = %s ORDER BY id LIMIT 1', Schema::table( 'customers' ), $email ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live read.
		}
		$start = '';
		if ( $when ) {
			$zone  = AvailabilityLoader::timezone( '' );
			$start = ( new DateTimeImmutable( $when['date'] . ' ' . $when['time'], $zone ) )->setTimezone( new DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
		}
		$ctx = array(
			'service'     => $service,
			'extras'      => $extras,
			'staff_id'    => 0,
			'people'      => 1,
			'customer_id' => $id,
			'email'       => is_email( $email ) ? $email : '',
			'location_id' => 0,
			'start_utc'   => $start,
			'currency'    => self::currency(),
			'source'      => $this->public ? 'website' : 'admin',
			'public'      => $this->public,
			'in'          => (array) ( $in['in'] ?? array() ),
		);
		/**
		 * What is priced before a booking is made.
		 *
		 * @param array $ctx What is priced, for Totals::quote().
		 * @param array $in  What was sent.
		 */
		return Totals::quote( (array) apply_filters( 'bookalia_quote_context', $ctx, $in ) );
	}

	/**
	 * Minutes a booking was made with, without its extras.
	 *
	 * @param array $booking Booking.
	 * @return int
	 */
	public static function booked_min( array $booking ): int {
		return max( 0, (int) $booking['duration_min'] - array_sum( array_map( 'intval', wp_list_pluck( (array) ( $booking['extras'] ?? array() ), 'duration_min' ) ) ) );
	}

	/**
	 * The service with the length and price a booking was made with. The service can have
	 * changed since then.
	 *
	 * @param array $service Service row.
	 * @param array $booking Booking.
	 * @return array
	 */
	private static function as_booked( array $service, array $booking ): array {
		$min = self::booked_min( $booking );
		if ( $min > 0 ) {
			$service['duration_min'] = $min;
		}
		if ( isset( $booking['price_cents'] ) ) {
			$service['price_cents'] = (int) $booking['price_cents'];
		}
		return $service;
	}

	/**
	 * The email of the customer being booked.
	 *
	 * @param array $in       What was sent.
	 * @param int   $customer Customer id.
	 * @return string
	 */
	private function email_of( array $in, int $customer ): string {
		$email = sanitize_email( (string) ( $in['new_customer']['email'] ?? '' ) );
		if ( is_email( $email ) ) {
			return $email;
		}
		global $wpdb;
		return $customer ? (string) $wpdb->get_var( $wpdb->prepare( 'SELECT email FROM %i WHERE id = %d', Schema::table( 'customers' ), $customer ) ) : ''; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Own table, live read.
	}

	/**
	 * Price lines added to a new booking: discounts, tax and fees from add-ons.
	 *
	 * @param array $ctx in, service, extras, staff_id, location_id, customer_id, start_utc, currency, subtotal.
	 * @return array<int, array{key: string, label: string, cents: int}>
	 */
	public static function adjustments( array $ctx ): array {
		/**
		 * Lines that change a new booking's total. Each line is key, label and cents (minus
		 * for a discount). Callbacks run in priority order and can read the lines before
		 * them, so a discount added late can see tax added early. Gift cards are payments,
		 * not lines.
		 *
		 * @param array $lines Lines so far.
		 * @param array $ctx   in, service, extras, staff_id, location_id, customer_id,
		 *                     start_utc, currency, subtotal (cents before any line).
		 */
		$lines = (array) apply_filters( 'bookalia_booking_adjustments', array(), $ctx );
		$out   = array();
		foreach ( $lines as $line ) {
			if ( is_array( $line ) && isset( $line['cents'] ) ) {
				$out[] = array(
					'key'   => sanitize_key( (string) ( $line['key'] ?? 'line' ) ),
					'label' => sanitize_text_field( (string) ( $line['label'] ?? '' ) ),
					'cents' => (int) $line['cents'],
				);
			}
		}
		return $out;
	}

	/**
	 * Move a booking to another time.
	 *
	 * @param int    $id     Booking id.
	 * @param string $date   Local date.
	 * @param string $time   Local time.
	 * @param bool   $manual Skip the free time check.
	 * @param bool   $quiet  Do not send the customer the "moved" message (the caller sends its own).
	 * @param array  $more   More for the bookalia_slot_args filter, from add-ons.
	 * @return array|WP_Error
	 */
	public function move( int $id, string $date, string $time, bool $manual = false, bool $quiet = false, array $more = array() ) {
		$booking = $this->repo->find( $id );
		if ( ! $booking ) {
			return new WP_Error( 'bookalia_not_found', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		if ( $this->public && EmailCheck::STATUS === $booking['status'] ) {
			return new WP_Error( 'bookalia_email_check', sprintf( /* translators: %s: business word for booking. */ __( 'Confirm your email first. Then you can move this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 409 ) );
		}
		$when = self::local( $date, $time );
		if ( ! $when ) {
			return self::invalid( array( 'time' => __( 'Pick a time', 'bookalia' ) ) );
		}
		$service = $this->service( (int) $booking['service_id'], false );
		if ( ! $service ) {
			return self::invalid( array( 'service_id' => sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'This %1$s is gone, so the %2$s cannot move', 'bookalia' ), bookalia_term( 'service' ), bookalia_term( 'booking' ) ) ) );
		}
		$extras = array();
		foreach ( $booking['extras'] as $extra ) {
			$extras[] = array(
				'extra_id'     => $extra['id'],
				'qty'          => $extra['qty'],
				'price_cents'  => $extra['price_cents'],
				'duration_min' => $extra['duration_min'],
			);
		}
		// Keep the length it was booked with.
		$service = self::as_booked( $service, $booking );
		$manual  = $manual && ! $this->public;

		return $this->locked(
			function () use ( $id, $booking, $service, $extras, $when, $manual, $quiet, $more ) {
				$slot = $this->slot( $service, $extras, $when, $manual, $id, $more, $booking );
				if ( is_wp_error( $slot ) ) {
					return $slot;
				}
				$this->repo->move( $id, (int) $booking['item_id'], $slot['start_utc'], $slot['end_utc'], (int) $slot['staff_id'] );
				$this->repo->log(
					$id,
					'moved',
					array(
						'from'   => $booking['date'] . ' ' . $booking['time'],
						'to'     => $when['date'] . ' ' . $when['time'],
						'staff'  => (int) $slot['staff_id'],
						'manual' => $manual,
					)
				);
				// Booking rules can send a booking the customer moved back for approval.
				$old_status = (string) $booking['status'];
				if ( $this->public && 'pending' === BookingRules::get( 'move_status' ) && 'pending' !== $old_status && ! in_array( $old_status, Statuses::free(), true ) ) {
					$this->repo->update( $id, array( 'status' => 'pending' ) );
					$this->repo->log(
						$id,
						'status',
						array(
							'from' => $old_status,
							'to'   => 'pending',
						)
					);
				}
				$moved = (array) $this->repo->find( $id );
				if ( $quiet ) {
					$moved['quiet'] = true;
				}
				if ( $moved['status'] !== $old_status ) {
					/** This action is documented in src/Bookings/BookingService.php */
					do_action( 'bookalia_booking_status', $id, $moved['status'], $old_status );
				}

				/**
				 * After a booking is moved.
				 *
				 * @param array $moved   The booking now.
				 * @param array $booking The booking before.
				 */
				do_action( 'bookalia_booking_moved', $moved, $booking );
				return $moved;
			}
		);
	}

	/**
	 * Change a booking from the admin: service, extras, price, note, date and time. Only what is
	 * sent changes. A new time or service is checked like a new booking, so nothing is double
	 * booked. The total is worked
	 * out again the way the booking form does when what it costs changes, unless a price is set.
	 *
	 * @param int   $id Booking id.
	 * @param array $in service_id, duration, extras (id => qty), price (money text,
	 *                  empty for none), price_reason, note, date, time, notify (bool).
	 * @return array|WP_Error booking, changes (keys), owed_cents, refund_cents.
	 */
	public function edit( int $id, array $in ) {
		$before = $this->repo->find( $id );
		if ( ! $before ) {
			return new WP_Error( 'bookalia_not_found', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		$errors     = array();
		$service_id = isset( $in['service_id'] ) ? absint( $in['service_id'] ) : (int) $before['service_id'];
		$same       = (int) $before['service_id'] === $service_id;
		// The booking's own service may be hidden now; a new one must be active.
		$service = $this->service( $service_id, ! $same );
		if ( ! $service ) {
			$errors['service_id'] = sprintf( /* translators: %s: business word, like service or client. */ __( 'Pick the %s', 'bookalia' ), bookalia_term( 'service' ) );
		}

		// Extras: the ones sent, else the booking's own when the service stays the same.
		$old_extras = array();
		foreach ( (array) $before['extras'] as $x ) {
			$old_extras[] = array(
				'extra_id'     => (int) $x['id'],
				'qty'          => (int) $x['qty'],
				'price_cents'  => (int) $x['price_cents'],
				'duration_min' => (int) $x['duration_min'],
			);
		}
		$extras = $same ? $old_extras : array();
		if ( $service && array_key_exists( 'extras', $in ) ) {
			$extras = $this->extras( $service_id, is_array( $in['extras'] ) ? $in['extras'] : array(), $same ? $old_extras : array() );
			if ( null === $extras ) {
				$errors['extras'] = __( 'Check the extras', 'bookalia' );
				$extras           = array();
			}
		}
		if ( $service ) {
			/**
			 * The service an edited booking uses. The same service keeps the length and price it was
			 * booked with. Add-ons can change them, or return a WP_Error to refuse the change.
			 *
			 * @param array $booked  The service as the booking uses it.
			 * @param array $service The service as it is now.
			 * @param array $in      What was sent.
			 * @param array $before  The booking now.
			 */
			$service = apply_filters( 'bookalia_booking_edit_service', $same ? self::as_booked( $service, $before ) : $service, $service, $in, $before );
			if ( is_wp_error( $service ) ) {
				return $service;
			}
		}

		$when = self::local( isset( $in['date'] ) ? (string) $in['date'] : (string) $before['date'], isset( $in['time'] ) ? (string) $in['time'] : (string) $before['time'] );
		if ( ! $when ) {
			$errors['time'] = __( 'Pick a time', 'bookalia' );
		}

		$currency = (string) ( $before['currency'] ? $before['currency'] : self::currency() );
		$override = null;
		if ( isset( $in['price'] ) && '' !== trim( (string) $in['price'] ) ) {
			$override = Money::to_cents( $in['price'], $currency );
			if ( null === $override || $override < 0 ) {
				$errors['price'] = __( 'The price must be 0 or more', 'bookalia' );
			}
		}
		$reason = sanitize_text_field( (string) ( $in['price_reason'] ?? '' ) );
		if ( null !== $override && ! isset( $errors['price'] ) && $override !== (int) $before['total_cents'] && '' === $reason ) {
			$errors['price_reason'] = __( 'Say why the price changed', 'bookalia' );
		}
		if ( $errors ) {
			return self::invalid( $errors );
		}

		$length  = (int) $service['duration_min'] + array_sum( array_map( 'intval', wp_list_pluck( $extras, 'duration_min' ) ) );
		$changes = array();
		if ( ! $same ) {
			$changes[] = 'service';
		}
		if ( $length !== (int) $before['duration_min'] ) {
			$changes[] = 'length';
		}
		/**
		 * More things that change in a booking and need its time checked again. Add-ons return
		 * short keys for what they change (see bookalia_slot_args).
		 *
		 * @param string[] $more   Keys.
		 * @param array    $before The booking now.
		 * @param array    $in     What was sent.
		 */
		$more    = array_map( 'sanitize_key', array_filter( (array) apply_filters( 'bookalia_booking_edit_keys', array(), $before, $in ), 'is_string' ) );
		$changes = array_merge( $changes, $more );
		if ( self::extras_key( $extras ) !== self::extras_key( $old_extras ) ) {
			$changes[] = 'extras';
		}
		if ( $when['date'] !== $before['date'] || $when['time'] !== $before['time'] ) {
			$changes[] = 'time';
		}
		$note = array_key_exists( 'note', $in ) ? sanitize_textarea_field( (string) $in['note'] ) : (string) $before['note'];
		if ( $note !== (string) $before['note'] ) {
			$changes[] = 'note';
		}
		$timing  = $more || array_intersect( $changes, array( 'service', 'length', 'extras', 'time' ) );
		$reprice = $more || array_intersect( $changes, array( 'service', 'length', 'extras' ) );

		$done = $this->locked(
			function () use ( $id, $in, $before, $service, $extras, $when, $timing, $reprice, $override, $currency, $note, $changes, $reason ) {
				$slot = null;
				if ( $timing ) {
					$slot = $this->slot( $service, $extras, $when, false, $id, $in, $before );
					if ( is_wp_error( $slot ) ) {
						return $slot;
					}
				}
				$total = (int) $before['total_cents'];
				$quote = null;
				if ( $reprice ) {
					$quote = Totals::quote(
						array(
							'in'          => $in,
							'service'     => $service,
							'extras'      => $extras,
							'add_cents'   => (int) $before['extra_cents'],
							'staff_id'    => $slot ? (int) $slot['staff_id'] : (int) $before['staff_id'],
							'people'      => max( 1, (int) ( $before['people'] ?? 1 ) ),
							'customer_id' => (int) $before['customer_id'],
							'email'       => (string) $before['email'],
							'location_id' => $slot ? (int) $slot['location_id'] : (int) $before['location_id'],
							'start_utc'   => $slot ? (string) $slot['start_utc'] : gmdate( 'Y-m-d H:i:s', strtotime( (string) $before['start'] ) ),
							'currency'    => $currency,
							'source'      => 'admin',
							'public'      => false,
							'booking_id'  => $id,
							'editing'     => true,
						)
					);
					if ( $quote['errors'] ) {
						return self::invalid( $quote['errors'] );
					}
					$total = (int) $quote['total_cents'];
				}
				if ( null !== $override ) {
					$by    = (int) $override - $total;
					$total = (int) $override;
					if ( $quote && $by ) {
						// The lines show what was picked, and the difference to the typed price.
						$quote['lines'][] = array(
							'key'   => 'typed',
							'kind'  => $by < 0 ? 'discount' : 'fee',
							'label' => __( 'Price changed by hand', 'bookalia' ),
							'cents' => $by,
						);
						$quote            = Totals::finish( $quote, $currency );
					}
				}
				$changes = $total !== (int) $before['total_cents'] ? array_merge( $changes, array( 'price' ) ) : $changes;
				if ( ! $changes ) {
					return array(
						'booking' => $before,
						'changes' => array(),
					);
				}

				$paid = (int) $before['paid_cents'];
				$pay  = (string) $before['pay_status'];
				if ( $total > 0 && $paid >= $total ) {
					$pay = 'paid';
				} elseif ( 'paid' === $pay && $paid < $total ) {
					$pay = 'unpaid';
				}
				$this->repo->edit(
					$id,
					(int) $before['item_id'],
					array(
						'total_cents'  => $total,
						'pay_status'   => $pay,
						'private_note' => $note,
						'location_id'  => $slot ? (int) $slot['location_id'] : (int) $before['location_id'],
						'start_utc'    => $slot ? $slot['start_utc'] : null,
						'end_utc'      => $slot ? $slot['end_utc'] : null,
					),
					array(
						'service_id'   => (int) $service['id'],
						'staff_id'     => $slot ? (int) $slot['staff_id'] : (int) $before['staff_id'],
						'duration_min' => $slot ? (int) $slot['length'] : (int) $before['duration_min'],
						// The price it was booked at stays, unless something that has a price changed.
						'price_cents'  => $reprice ? (int) $service['price_cents'] : (int) $before['price_cents'],
						'start_utc'    => $slot ? $slot['start_utc'] : null,
						'end_utc'      => $slot ? $slot['end_utc'] : null,
					),
					in_array( 'extras', $changes, true ) || in_array( 'service', $changes, true ) ? $extras : null
				);
				$this->repo->log(
					$id,
					'edited',
					array_filter(
						array(
							'changes' => $changes,
							'from'    => in_array( 'time', $changes, true ) ? $before['date'] . ' ' . $before['time'] : '',
							'to'      => in_array( 'time', $changes, true ) ? $when['date'] . ' ' . $when['time'] : '',
							'total'   => in_array( 'price', $changes, true ) ? array( (int) $before['total_cents'], $total ) : null,
							'reason'  => null !== $override ? $reason : '',
						)
					)
				);
				if ( $quote ) {
					/**
					 * After an edited booking got a new price from what was picked. When a person typed
					 * the price, a last line has the difference. Add-ons save the new lines here.
					 *
					 * @param int   $id     Booking id.
					 * @param array $quote  Totals::quote() result.
					 * @param array $before The booking before.
					 */
					do_action( 'bookalia_booking_repriced', $id, $quote, $before );
				}
				return array(
					'booking' => (array) $this->repo->find( $id ),
					'changes' => $changes,
				);
			}
		);
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		$after = $done['booking'];
		if ( array_intersect( $done['changes'], array_merge( array( 'service', 'time' ), $more ) ) ) {
			// Calendars, reminders and the "moved" message hear about it. The editor can keep the customer out of it.
			$after['quiet'] = array_key_exists( 'notify', $in ) && ! rest_sanitize_boolean( $in['notify'] );
			/** This action is documented in src/Bookings/BookingService.php */
			do_action( 'bookalia_booking_moved', $after, $before );
			unset( $after['quiet'] );
		}
		if ( $done['changes'] ) {
			/**
			 * After a booking is changed in the admin.
			 *
			 * @param array    $after   The booking now.
			 * @param array    $before  The booking before.
			 * @param string[] $changes What changed: service, length, extras, time, note, price, and keys from add-ons.
			 */
			do_action( 'bookalia_booking_edited', $after, $before, $done['changes'] );
		}
		$paid = (int) $after['paid_cents'];
		return array(
			'booking'      => $after,
			'changes'      => $done['changes'],
			'owed_cents'   => $paid > 0 ? max( 0, (int) $after['total_cents'] - $paid ) : 0,
			'refund_cents' => max( 0, $paid - (int) $after['total_cents'] ),
		);
	}

	/**
	 * Extras as one comparable text: id x qty, sorted.
	 *
	 * @param array $extras Extras with extra_id and qty.
	 * @return string
	 */
	private static function extras_key( array $extras ): string {
		$keys = array();
		foreach ( $extras as $x ) {
			$keys[] = (int) $x['extra_id'] . 'x' . (int) $x['qty'];
		}
		sort( $keys );
		return implode( ',', $keys );
	}

	/**
	 * Whether a booking's own time is still free for it, leaving the booking itself out.
	 * Used before taking a payment again after its hold ran out.
	 *
	 * @param array $booking Booking from the repository.
	 * @return bool
	 */
	public function fits( array $booking ): bool {
		return ! is_wp_error( $this->own_slot( $booking ) );
	}

	/**
	 * The slot of a booking's own time, or why it is not free any more.
	 *
	 * @param array $booking Booking from the repository.
	 * @return array|WP_Error
	 */
	private function own_slot( array $booking ) {
		$service = $this->service( (int) $booking['service_id'], false );
		if ( ! $service || empty( $booking['date'] ) ) {
			return self::invalid( array( 'service_id' => sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'This %1$s is gone, so the %2$s cannot move', 'bookalia' ), bookalia_term( 'service' ), bookalia_term( 'booking' ) ) ) );
		}
		$extras = array();
		foreach ( (array) ( $booking['extras'] ?? array() ) as $extra ) {
			$extras[] = array(
				'extra_id' => (int) $extra['id'],
				'qty'      => (int) $extra['qty'],
			);
		}
		$service = self::as_booked( $service, $booking );
		$when    = array(
			'date' => (string) $booking['date'],
			'time' => (string) $booking['time'],
		);
		/**
		 * Filter whether a booking holds its time. Add-ons say no for one whose exact time is not set yet.
		 *
		 * @param bool  $holds   Whether it does.
		 * @param array $booking Booking.
		 */
		$holds = (bool) apply_filters( 'bookalia_booking_holds_time', true, $booking );
		return $this->slot( $service, $extras, $when, ! $holds, (int) $booking['id'], array(), $booking, true );
	}

	/**
	 * Change the status of bookings.
	 *
	 * @param int[]  $ids    Booking ids.
	 * @param string $status New status.
	 * @param array  $more   More for the history line, like auto (marked completed automatically).
	 * @return int|WP_Error How many changed.
	 */
	public function set_status( array $ids, string $status, array $more = array() ) {
		if ( ! Statuses::exists( $status ) ) {
			return self::invalid( array( 'status' => __( 'Pick a status from the list', 'bookalia' ) ) );
		}
		$changed = 0;
		foreach ( $this->repo->existing( $ids ) as $id ) {
			$before = $this->repo->find( $id );
			if ( ! $before || $before['status'] === $status ) {
				continue;
			}
			$save = function () use ( $id, $status ) {
				// Someone decided about it, so its time is not held only for a payment any more.
				$this->repo->update(
					$id,
					array(
						'status'     => $status,
						'hold_until' => null,
					)
				);
				return true;
			};
			// A booking that comes back from cancelled, or whose hold ran out, must still fit.
			$until = (string) \Bookalia\Payments\Checkout::hold_until( $id );
			$ended = '' !== $until && strtotime( $until . ' UTC' ) <= time();
			if ( ! in_array( $status, Statuses::free(), true ) && ( $ended || in_array( $before['status'], Statuses::free(), true ) ) ) {
				$check = $this->locked(
					function () use ( $before, $save ) {
						$slot = $this->own_slot( $before );
						return is_wp_error( $slot ) ? $slot : $save();
					}
				);
				if ( is_wp_error( $check ) ) {
					return $check;
				}
			} else {
				$save();
			}
			$this->repo->log(
				$id,
				'status',
				array(
					'from' => $before['status'],
					'to'   => $status,
				) + $more
			);

			/**
			 * After a booking status changes.
			 *
			 * @param int    $id     Booking id.
			 * @param string $status New status.
			 * @param string $old    Old status.
			 */
			do_action( 'bookalia_booking_status', $id, $status, $before['status'] );
			++$changed;
		}
		return $changed;
	}

	/**
	 * Take payment for the rest of a booking, by hand.
	 *
	 * @param int    $id     Booking id.
	 * @param string $method How, like "cash" or "card".
	 * @return array|WP_Error
	 */
	public function mark_paid( int $id, string $method ) {
		// One at a time, so a double click does not take the money twice.
		return $this->locked( fn() => $this->take_rest( $id, $method ) );
	}

	/**
	 * The work of mark_paid().
	 *
	 * @param int    $id     Booking id.
	 * @param string $method How.
	 * @return array|WP_Error
	 */
	private function take_rest( int $id, string $method ) {
		$booking = $this->repo->find( $id );
		if ( ! $booking ) {
			return new WP_Error( 'bookalia_not_found', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not find this %s.', 'bookalia' ), bookalia_term( 'booking' ) ), array( 'status' => 404 ) );
		}
		$due = max( 0, (int) $booking['total_cents'] - (int) $booking['paid_cents'] );
		if ( $due > 0 ) {
			$this->repo->add_payment( $id, (int) $booking['customer_id'], $due, (string) $booking['currency'], sanitize_key( $method ) );
		}
		$this->repo->update(
			$id,
			array(
				// More than the total stays as it is, so the record of the money is right.
				'paid_cents' => max( (int) $booking['total_cents'], (int) $booking['paid_cents'] ),
				'pay_status' => 'paid',
				'hold_until' => null,
			)
		);
		$this->repo->log(
			$id,
			'paid',
			array(
				'cents'  => $due,
				'method' => sanitize_key( $method ),
			)
		);
		if ( $due > 0 ) {
			/** This action is documented in src/Payments/Checkout.php */
			do_action( 'bookalia_booking_paid', $id );
		}
		return (array) $this->repo->find( $id );
	}

	/**
	 * Run something while holding the booking lock, so no time is given away twice.
	 *
	 * @param callable $work Work.
	 * @return mixed What it returns, or a WP_Error when the lock is busy.
	 */
	public function locked( callable $work ) {
		$name = $this->db->prefix . 'bookalia_book';
		$got  = (int) $this->db->get_var( $this->db->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::LOCK_WAIT ) );
		if ( 1 !== $got ) {
			return new WP_Error( 'bookalia_busy', bookalia_text( 'errors.busy', __( 'Someone else is booking right now. Try again in a moment.', 'bookalia' ) ), array( 'status' => 409 ) );
		}
		try {
			return $work();
		} finally {
			$this->db->query( $this->db->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	/**
	 * The time to book: a free time from the engine, or any time when manual.
	 *
	 * @param array $service Service row.
	 * @param array $extras  Chosen extras.
	 * @param array $when    date and time.
	 * @param bool  $manual  Skip the free time check.
	 * @param int   $except  Booking id to leave out (when moving).
	 * @param array $in      What was sent.
	 * @param array $booking The booking being moved, or empty for a new one.
	 * @param bool  $own     Whether it only checks the time the booking already has.
	 * @return array|WP_Error start_utc, end_utc, staff_id, length, timezone, location_id, people.
	 */
	private function slot( array $service, array $extras, array $when, bool $manual, int $except, array $in = array(), array $booking = array(), bool $own = false ) {
		$args = array(
			'service' => (int) $service['id'],
			'from'    => $when['date'],
			'to'      => $when['date'],
			'extras'  => array(),
		);
		foreach ( $extras as $extra ) {
			$args['extras'][ (int) $extra['extra_id'] ] = (int) $extra['qty'];
		}
		/**
		 * What is asked from the free times for one booking. Add-ons with their own loader
		 * (see bookalia_availability_loader) can add args for it here.
		 *
		 * @param array $args    Args for AvailabilityRequest::from_args().
		 * @param array $in      What was sent.
		 * @param array $booking The booking being moved, or empty for a new one.
		 */
		$args = (array) apply_filters( 'bookalia_slot_args', $args, $in, $booking );
		$req  = AvailabilityRequest::from_args( $args, $when['date'] );
		if ( ! $req->ok() ) {
			return self::invalid( $req->errors );
		}
		$loader        = AvailabilityLoader::make();
		$loader->admin = ! $this->public;
		$loader->for_booking( $booking, (int) $service['id'] );
		$loader->except_booking = $except;
		$loader->own_time       = $own;
		$loader->booked_min     = (int) ( $service['duration_min'] ?? 0 );
		// The admin may book any time of the chosen day, even one that has passed, so "now" moves
		// to the start of that day. The day starts in the place's own time zone, which can be up
		// to 14 hours ahead of UTC: midnight UTC would hide the morning there (a 9:00 booking in
		// Sydney is before midnight UTC), while the free times offered it.
		$loaded = $loader->load( $req, $this->public ? null : ( new DateTimeImmutable( $when['date'] . ' 00:00', new DateTimeZone( 'UTC' ) ) )->modify( '-14 hours' ) );
		if ( is_wp_error( $loaded ) ) {
			return $loaded;
		}
		list( $input, $query ) = $loaded;
		$zone                  = $input->location->timezone;
		$length                = $query->length_min( $input->service );
		$context               = array(
			'service_id' => (int) $service['id'],
			'length'     => (int) ( $service['duration_min'] ?? 0 ),
			'extras'     => (array) $args['extras'],
			'date'       => $when['date'],
			'time'       => $when['time'],
			'booking'    => $booking,
			'manual'     => $manual,
			'public'     => $this->public,
		);

		if ( $manual ) {
			if ( null === $input->staff ) {
				/* translators: %s: business word, like service or client. */
				return self::invalid( array( 'staff' => sprintf( __( 'Nobody does this %s yet. Add it to your own calendar first.', 'bookalia' ), bookalia_term( 'service' ) ) ) );
			}
			$start = new DateTimeImmutable( $when['date'] . ' ' . $when['time'], $zone );
			$utc   = new DateTimeZone( 'UTC' );
			return self::found(
				array(
					'start_utc'   => $start->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					'end_utc'     => $start->modify( '+' . $length . ' minutes' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					'staff_id'    => $input->staff->staff_id,
					'length'      => $length,
					'timezone'    => $zone->getName(),
					'location_id' => $loader->location_id,
				),
				$query,
				$context
			);
		}

		// The time a booking already has can be off the time steps, like the second item of a cart.
		$at = new DateTimeImmutable( $when['date'] . ' ' . $when['time'], $zone );
		if ( $own && (int) ( $booking['staff_id'] ?? 0 ) > 0 && $loader->engine()->is_free( $input, $query, $at ) ) {
			$utc = new DateTimeZone( 'UTC' );
			return self::found(
				array(
					'start_utc'   => $at->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					'end_utc'     => $at->modify( '+' . $length . ' minutes' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					'staff_id'    => (int) $booking['staff_id'],
					'length'      => $length,
					'timezone'    => $zone->getName(),
					'location_id' => $loader->location_id,
				),
				$query,
				$context
			);
		}

		foreach ( $loader->engine()->find( $input, $query ) as $slot ) {
			if ( $slot->local_time() !== $when['time'] ) {
				continue;
			}
			$utc = new DateTimeZone( 'UTC' );
			return self::found(
				array(
					'start_utc'   => $slot->start_utc->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					'end_utc'     => $slot->end_utc->setTimezone( $utc )->format( 'Y-m-d H:i:s' ),
					'staff_id'    => (int) $slot->staff_id,
					'length'      => $length,
					'timezone'    => $zone->getName(),
					'location_id' => $loader->location_id,
				),
				$query,
				$context
			);
		}
		return new WP_Error( 'bookalia_time_taken', bookalia_text( 'errors.time_taken', __( 'This time is not free any more. Pick another time.', 'bookalia' ) ), array( 'status' => 409 ) );
	}

	/**
	 * The time that will be booked, for add-ons that save more with it.
	 *
	 * @param array                                   $slot  start_utc, end_utc, staff_id, length, timezone, location_id.
	 * @param \Bookalia\Domain\Availability\SlotQuery $query What was wanted.
	 * @param array                                   $context service_id, length (without extras), extras (id => qty), date, time, booking (empty for a new one), manual, public.
	 * @return array|WP_Error
	 */
	private static function found( array $slot, $query, array $context ) {
		/**
		 * Filter the time that will be booked. Return a WP_Error when it can not be booked after all.
		 *
		 * @param array                                    $slot    The time.
		 * @param \Bookalia\Domain\Availability\SlotQuery $query   What was wanted.
		 * @param array                                    $context service_id, length (without extras), extras (id => qty), date, time, booking (empty for a new one), manual, public.
		 */
		$more = apply_filters( 'bookalia_found_slot', $slot, $query, $context );
		if ( is_wp_error( $more ) ) {
			return $more;
		}
		return self::is_slot( $more ) ? $more : $slot;
	}

	/**
	 * Whether a value from the bookalia_booking_slot filter is a full slot.
	 *
	 * @param mixed $slot Value.
	 * @return bool
	 */
	private static function is_slot( $slot ): bool {
		if ( ! is_array( $slot ) ) {
			return false;
		}
		foreach ( array( 'start_utc', 'end_utc', 'staff_id', 'length', 'timezone', 'location_id' ) as $key ) {
			if ( ! array_key_exists( $key, $slot ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * An active service row.
	 *
	 * @param int  $id     Service id.
	 * @param bool $active Only active ones.
	 * @return array|null
	 */
	private function service( int $id, bool $active = true ): ?array {
		if ( $id <= 0 ) {
			return null;
		}
		$row = $active
			? $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d AND status = %s', Schema::table( 'services' ), $id, 'active' ), ARRAY_A )
			: $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'services' ), $id ), ARRAY_A );
		return $row ? (array) $row : null;
	}

	/**
	 * Chosen extras with their saved price and length, only ones that belong to the service.
	 *
	 * @param int   $service_id Service id.
	 * @param array $asked      Extra id => quantity, or a list of ids.
	 * @param array $booked     Extras the booking has already. Ones with the same quantity keep
	 *                          their price and length, also when the extra changed or is gone.
	 * @return array|null Null when an extra is not allowed.
	 */
	private function extras( int $service_id, array $asked, array $booked = array() ): ?array {
		$want = array();
		foreach ( $asked as $key => $value ) {
			if ( is_array( $value ) ) {
				$want[ (int) ( $value['id'] ?? 0 ) ] = max( 1, (int) ( $value['qty'] ?? 1 ) );
			} elseif ( array_is_list( $asked ) ) {
				$want[ (int) $value ] = 1;
			} else {
				$want[ (int) $key ] = max( 1, (int) $value );
			}
		}
		unset( $want[0] );
		$out = array();
		foreach ( $booked as $x ) {
			if ( ( $want[ (int) $x['extra_id'] ] ?? 0 ) === (int) $x['qty'] ) {
				$out[] = $x;
				unset( $want[ (int) $x['extra_id'] ] );
			}
		}
		if ( ! $want ) {
			return $out;
		}
		if ( ! Plugin::instance()->modules()->is_enabled( 'service_extras' ) ) {
			return null;
		}
		$ids  = array_keys( $want );
		$rows = (array) $this->db->get_results(
			$this->db->prepare(
				'SELECT e.id, e.price_cents, e.duration_min, e.min_qty, e.max_qty FROM %i e INNER JOIN %i l ON l.extra_id = e.id WHERE l.service_id = %d AND e.status = %s AND e.id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders built from the id count.
				array_merge( array( Schema::table( 'service_extras' ), Schema::table( 'service_extra_services' ), $service_id, 'active' ), $ids )
			),
			ARRAY_A
		);
		if ( count( $rows ) !== count( $ids ) ) {
			return null;
		}
		foreach ( $rows as $row ) {
			$qty  = min( max( $want[ (int) $row['id'] ], (int) $row['min_qty'] ), max( 1, (int) $row['max_qty'] ) );
			$unit = (int) $row['price_cents'];
			/**
			 * What an extra costs for an amount, in cents. Add-ons can give prices by amount
			 * here, like a set price for 1 to 3 rooms and a price per room after that.
			 *
			 * @param int $cents    Unit price times the amount.
			 * @param int $extra_id Extra id.
			 * @param int $qty      Amount.
			 * @param int $unit     Unit price.
			 */
			$cents = max( 0, (int) apply_filters( 'bookalia_extra_cents', $unit * $qty, (int) $row['id'], $qty, $unit ) );
			$out[] = array(
				'extra_id'     => (int) $row['id'],
				'qty'          => $qty,
				'price_cents'  => $cents,
				'duration_min' => (int) $row['duration_min'] * $qty,
			);
		}
		return $out;
	}

	/**
	 * The customer id: an existing one, a match, or a new customer.
	 *
	 * @param array $in Input.
	 * @return int|WP_Error 0 when there is no customer.
	 */
	private function customer( array $in ) {
		$repo = new CustomerRepository();
		if ( ! empty( $in['customer_id'] ) ) {
			return $repo->find( (int) $in['customer_id'] ) ? (int) $in['customer_id'] : self::invalid( array( 'customer_id' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Find or add the %s', 'bookalia' ), bookalia_term( 'customer' ) ) ) );
		}
		$new = isset( $in['new_customer'] ) && is_array( $in['new_customer'] ) ? $in['new_customer'] : null;
		if ( ! $new ) {
			return self::invalid( array( 'customer_id' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Find or add the %s', 'bookalia' ), bookalia_term( 'customer' ) ) ) );
		}
		$first = trim( sanitize_text_field( (string) ( $new['first_name'] ?? '' ) ) );
		$email = strtolower( trim( sanitize_email( (string) ( $new['email'] ?? '' ) ) ) );
		$phone = trim( sanitize_text_field( (string) ( $new['phone'] ?? '' ) ) );
		if ( '' === $first ) {
			return self::invalid( array( 'first_name' => sprintf( /* translators: %s: business word, like service or client. */ __( 'Add the %s first name', 'bookalia' ), bookalia_term( 'customer' ) ) ) );
		}
		if ( '' === $email && '' === $phone ) {
			return self::invalid( array( 'email' => __( 'Add their email or mobile', 'bookalia' ) ) );
		}
		if ( '' !== (string) ( $new['email'] ?? '' ) && ! is_email( $email ) ) {
			return self::invalid( array( 'email' => __( 'Check the email address', 'bookalia' ) ) );
		}
		// Saying yes to news while booking turns it on; leaving it empty never turns it off.
		$news = ! empty( $new['marketing_ok'] );
		$key  = CustomerValidator::phone_key( $phone );
		// A signed in customer who books with their own email keeps their own record.
		$mine = $this->public && '' !== $email && get_current_user_id() ? $repo->find( $repo->id_for_user( get_current_user_id() ) ) : null;
		if ( $mine && strtolower( trim( (string) $mine['email'] ) ) === $email ) {
			if ( $news && empty( $mine['marketing_ok'] ) ) {
				$repo->save( array( 'marketing_ok' => true ), (int) $mine['id'] );
			}
			return (int) $mine['id'];
		}
		$match = $this->public ? $repo->match_visitor( $email, $key, \Bookalia\Customers\LoginSettings::match_by() ) : $repo->match( $email, $key );
		if ( $match ) {
			if ( $news && empty( $match['marketing_ok'] ) ) {
				// The team changes a saved customer only with the right to edit customers.
				$team = ! $this->public && ( ! is_user_logged_in() || current_user_can( \Bookalia\Core\Capabilities::cap( 'customers', 'edit' ) ) );
				if ( $team || self::customer_made_now( (int) $match['id'] ) || self::signed_in_as( $repo, (int) $match['id'] ) ) {
					$repo->save( array( 'marketing_ok' => true ), (int) $match['id'] );
				} elseif ( $this->public ) {
					// Anyone can type someone's email: their choice only changes once it is proven.
					self::$said_yes[ (int) $match['id'] ] = true;
				}
			}
			return (int) $match['id'];
		}
		$id = $repo->save(
			array(
				'first_name'   => $first,
				'last_name'    => trim( sanitize_text_field( (string) ( $new['last_name'] ?? '' ) ) ),
				'email'        => $email,
				'phone_code'   => sanitize_text_field( (string) ( $new['phone_code'] ?? '' ) ),
				'phone'        => $phone,
				'source'       => 'booking',
				'marketing_ok' => $news,
			)
		);
		if ( $id ) {
			self::$made_customers[ (int) $id ] = true;
		}
		return $id ? $id : new WP_Error( 'bookalia_save_failed', sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not save the %s. Try again.', 'bookalia' ), bookalia_term( 'customer' ) ), array( 'status' => 500 ) );
	}

	/**
	 * A website booking that was refused leaves no customer behind: a customer this same
	 * request made, who has no booking, is taken away again. So trying again (another time,
	 * the same email code) works like the first try.
	 *
	 * @param int $customer_id Customer id.
	 * @return void
	 */
	private function forget_new_customer( int $customer_id ): void {
		if ( ! $this->public || $customer_id <= 0 || empty( self::$made_customers[ $customer_id ] ) ) {
			return;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live check right after a refused booking.
		$has = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE customer_id = %d', Schema::table( 'bookings' ), $customer_id ) );
		if ( $has > 0 ) {
			return;
		}
		( new CustomerRepository() )->delete( $customer_id );
		unset( self::$made_customers[ $customer_id ] );
	}

	/**
	 * A checked local date and time.
	 *
	 * @param string $date Y-m-d.
	 * @param string $time H:i.
	 * @return array{date: string, time: string}|null
	 */
	private static function local( string $date, string $time ): ?array {
		$d = DateTimeImmutable::createFromFormat( '!Y-m-d', $date );
		if ( ! $d || $d->format( 'Y-m-d' ) !== $date || ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return null;
		}
		return array(
			'date' => $date,
			'time' => $time,
		);
	}

	/**
	 * The shop currency.
	 *
	 * @return string
	 */
	public static function currency(): string {
		$currency = Plugin::instance()->settings()->get( 'general', 'currency' );
		return is_string( $currency ) && '' !== $currency ? $currency : 'USD';
	}

	/**
	 * A 422 with field messages, like the other controllers.
	 *
	 * @param array<string, string> $errors Field => message.
	 * @return WP_Error
	 */
	private static function invalid( array $errors ): WP_Error {
		return \Bookalia\Rest\Controller::invalid( $errors );
	}

	/**
	 * Whether a customer already has a booking that overlaps this time.
	 *
	 * @param int    $customer_id Customer.
	 * @param string $start_utc   Start, UTC.
	 * @param string $end_utc     End, UTC.
	 * @param int    $except      Booking to leave out, 0 for none.
	 * @return bool
	 */
	public static function customer_busy( int $customer_id, string $start_utc, string $end_utc, int $except = 0 ): bool {
		global $wpdb;
		$free  = Statuses::free();
		$marks = implode( ',', array_fill( 0, count( $free ), '%s' ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Own table; $marks is only placeholders, the values are passed as one array.
		$found = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE customer_id = %d AND id <> %d AND start_utc < %s AND end_utc > %s AND status NOT IN ($marks) AND ( hold_until IS NULL OR hold_until > %s OR status NOT IN ('pending', 'email_wait') )",
				array_merge( array( Schema::table( 'bookings' ), $customer_id, $except, $end_utc, $start_utc ), $free, array( gmdate( 'Y-m-d H:i:s' ) ) )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $found > 0;
	}
}
