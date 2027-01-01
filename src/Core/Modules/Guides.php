<?php
/**
 * Where each module is set up, and a short "How it works" guide for the Features page.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * The guides of the built-in modules. Add-ons can add the guides of their modules
 * with the `bookalia_module_guides` filter.
 *
 * A guide is:
 * - setup: the admin route the Set up button opens while the module is on, like
 *   "settings?s=stripe". Empty when the feature has no page of its own.
 * - where: where the feature shows, in one short sentence.
 * - steps: two to four short steps.
 * - links: related places, each array( 'label' => text, 'to' => route ).
 */
final class Guides {

	/**
	 * Every guide, keyed by module id. Call after translations load.
	 *
	 * @return array<string, array{setup: string, where: string, steps: string[], links: array<int, array{label: string, to: string}>}>
	 */
	public static function all(): array {
		/**
		 * Add or change module guides. Add-ons can add the guides of their modules here.
		 *
		 * @param array $guides Guides keyed by module id.
		 */
		$guides = (array) apply_filters( 'bookalia_module_guides', self::own() );
		$out    = array();
		foreach ( $guides as $id => $guide ) {
			if ( is_string( $id ) && is_array( $guide ) ) {
				$out[ $id ] = self::normalise( $guide );
			}
		}
		return $out;
	}

	/**
	 * Fill in missing keys and drop anything that is not text.
	 *
	 * @param array $guide One guide.
	 * @return array{setup: string, where: string, steps: string[], links: array<int, array{label: string, to: string}>}
	 */
	public static function normalise( array $guide ): array {
		$steps = array();
		foreach ( (array) ( $guide['steps'] ?? array() ) as $step ) {
			if ( is_string( $step ) && '' !== $step ) {
				$steps[] = $step;
			}
		}
		$links = array();
		foreach ( (array) ( $guide['links'] ?? array() ) as $link ) {
			if ( is_array( $link ) && ! empty( $link['label'] ) && ! empty( $link['to'] ) ) {
				$links[] = array(
					'label' => (string) $link['label'],
					'to'    => (string) $link['to'],
				);
			}
		}
		return array(
			'setup' => (string) ( $guide['setup'] ?? '' ),
			'where' => (string) ( $guide['where'] ?? '' ),
			'steps' => $steps,
			'links' => $links,
		);
	}

	/**
	 * Guides of the modules that come with Free.
	 *
	 * @return array
	 */
	private static function own(): array {
		$service  = bookalia_term( 'service' );
		$services = bookalia_term( 'service', 'plural' );
		$booking  = bookalia_term( 'booking' );
		$bookings = bookalia_term( 'booking', 'plural' );
		return array(
			'service_extras'  => array(
				'setup' => 'extras',
				'where' => sprintf( /* translators: 1: business word for booking, 2: business word for a service. */ __( 'On the %1$s form, right after people pick the %2$s, and in the New %1$s drawer.', 'bookalia' ), bookalia_term( 'booking' ), $service ),
				'steps' => array(
					__( 'Open Extras and add an extra with its price and extra time.', 'bookalia' ),
					/* translators: %s: business word for services. */
					sprintf( __( 'Choose which %s each extra is offered with.', 'bookalia' ), $services ),
					__( 'People tick the extras they want, and the price and time go up by themselves.', 'bookalia' ),
				),
				'links' => array(
					array(
						'label' => __( 'Open Extras', 'bookalia' ),
						'to'    => 'extras',
					),
				),
			),
			'stripe'          => array(
				'setup' => 'settings?s=stripe',
				'where' => sprintf( /* translators: %s: business word, like service or client. */ __( 'On the %s form at the pay step, as a way to pay by card, Apple Pay, Google Pay or another way you turn on in Stripe.', 'bookalia' ), bookalia_term( 'booking' ) ),
				'steps' => array(
					__( 'Open Settings, Stripe, and paste the publishable and secret keys from your Stripe dashboard.', 'bookalia' ),
					sprintf( /* translators: %s: business word, like service or client. */ __( 'Save, then make a test %s and pay with a Stripe test card.', 'bookalia' ), bookalia_term( 'booking' ) ),
					/* translators: %s: business word for a booking. */
					sprintf( __( 'After paying, the %s is marked as paid and the payment shows in Payments.', 'bookalia' ), $booking ),
				),
				'links' => array(
					array(
						'label' => __( 'Open Payments', 'bookalia' ),
						'to'    => 'payments',
					),
				),
			),
			'paypal'          => array(
				'setup' => 'settings?s=paypal',
				'where' => sprintf( /* translators: %s: business word, like service or client. */ __( 'On the %s form at the pay step, as a PayPal button.', 'bookalia' ), bookalia_term( 'booking' ) ),
				'steps' => array(
					__( 'Open Settings, PayPal, and paste the client ID and secret from your PayPal developer dashboard.', 'bookalia' ),
					sprintf( /* translators: %s: business word, like service or client. */ __( 'Save, then make a test %s with a PayPal sandbox account.', 'bookalia' ), bookalia_term( 'booking' ) ),
					/* translators: %s: business word for a booking. */
					sprintf( __( 'After paying, the %s is marked as paid and the payment shows in Payments.', 'bookalia' ), $booking ),
				),
				'links' => array(
					array(
						'label' => __( 'Open Payments', 'bookalia' ),
						'to'    => 'payments',
					),
				),
			),
			'google_calendar' => array(
				'setup' => 'settings?s=calendar',
				/* translators: %s: business word for bookings. */
				'where' => sprintf( __( 'In your own Google Calendar, and as busy times in the Bookalia calendar so nobody books over them. New %s show in Google.', 'bookalia' ), $bookings ),
				'steps' => array(
					__( 'Open Settings, Calendar sync.', 'bookalia' ),
					__( 'Connect your Google account and pick the calendar to use.', 'bookalia' ),
					/* translators: %s: business word for bookings. */
					sprintf( __( 'New %s are added to Google, and Google events block those times for booking.', 'bookalia' ), $bookings ),
				),
				'links' => array(
					array(
						'label' => __( 'Open the calendar', 'bookalia' ),
						'to'    => 'calendar',
					),
				),
			),
		);
	}
}
