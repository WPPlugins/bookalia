<?php
/**
 * Booking rules: how early, how far ahead and how to cancel.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Settings module "booking_rules" (Settings, General, Booking rules in the design).
 */
final class BookingRules {

	public const MODULE = 'booking_rules';

	/**
	 * Time slot steps people can pick, in minutes.
	 */
	public const STEPS = array( 5, 10, 15, 20, 30, 60 );

	/**
	 * The step value for "time step equals the service length".
	 */
	public const STEP_LENGTH = 'length';

	/**
	 * Rules that mark bookings completed by themselves. Changing them needs the right to change
	 * bookings, not only settings.
	 */
	public const AUTO_COMPLETE = array( 'auto_complete', 'auto_complete_hours', 'auto_complete_paid' );

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'earliest_min'        => array(
				'type'    => 'int',
				'default' => 120,
				'min'     => 0,
				'max'     => 525600,
			),
			'latest_days'         => array(
				'type'    => 'int',
				'default' => 60,
				'min'     => 1,
				'max'     => 730,
			),
			'step_min'            => array(
				'type'    => 'enum',
				'default' => '15',
				// "length": each time starts when the one before ends (the step is the booking length).
				'choices' => array_merge( array_map( 'strval', self::STEPS ), array( self::STEP_LENGTH ) ),
			),
			'new_status'          => array(
				'type'    => 'enum',
				'default' => 'confirmed',
				'choices' => array( 'confirmed', 'pending' ),
			),
			'cancel_hours'        => array(
				'type'    => 'int',
				'default' => 24,
				'min'     => 0,
				'max'     => 720,
			),
			'accept_policy'       => array(
				'type'    => 'bool',
				'default' => true,
			),
			'policy_text'         => array(
				'type'    => 'text',
				'default' => '',
			),
			// Extras may run past the end of the working hours: only the service's own length must fit.
			'extras_past_hours'   => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Group services: bookings that overlap (not only the same start) share the places.
			'shared_capacity'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Most future bookings one customer can have. 0 for no limit.
			'max_future'          => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 100,
			),
			// After this many no-shows, the action below. 0 for off.
			'noshow_limit'        => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 20,
			),
			'noshow_action'       => array(
				'type'    => 'enum',
				'default' => 'prepay',
				'choices' => array( 'prepay', 'block' ),
			),
			'noshow_message'      => array(
				'type'    => 'text',
				'default' => '',
			),
			// Minutes the time is held while the customer pays online.
			'hold_minutes'        => array(
				'type'    => 'int',
				'default' => 15,
				'min'     => 5,
				'max'     => 120,
			),
			// Guests (not signed in) confirm their email with a code or link before the booking is final.
			'email_check'         => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Minutes the time is held while the guest confirms their email.
			'email_check_minutes' => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 5,
				'max'     => 1440,
			),
			// Mark visits completed by themselves a while after they end (AutoComplete). Off: it sends emails.
			'auto_complete'       => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Hours after the end before a visit is marked completed.
			'auto_complete_hours' => array(
				'type'    => 'int',
				'default' => 1,
				'min'     => 0,
				'max'     => 24,
			),
			// Only visits that are paid in full.
			'auto_complete_paid'  => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Status after a customer moves a booking: keep it, or back to pending.
			'move_status'         => array(
				'type'    => 'enum',
				'default' => 'keep',
				'choices' => array( 'keep', 'pending' ),
			),
		);
	}

	/**
	 * Every rule.
	 *
	 * @return array
	 */
	public static function all(): array {
		return Plugin::instance()->settings()->all( self::MODULE );
	}

	/**
	 * One rule.
	 *
	 * @param string $key Rule key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		return Plugin::instance()->settings()->get( self::MODULE, $key );
	}

	/**
	 * Minutes the time is held while a customer pays online.
	 *
	 * @return int
	 */
	public static function hold_minutes(): int {
		return max( 5, min( 120, (int) self::get( 'hold_minutes' ) ) );
	}

	/**
	 * Follow every way the rules are saved.
	 *
	 * @return void
	 */
	public static function register(): void {
		$name = \Bookalia\Core\Settings::option_name( self::MODULE );
		add_action( 'update_option_' . $name, array( self::class, 'changed' ), 10, 2 );
		add_action( 'add_option_' . $name, static fn( $option, $value ) => self::changed( array(), $value ), 10, 2 );
	}

	/**
	 * "Earliest booking" changed, on its settings page, by a business type or by a file: services
	 * that used the old time use the new one. One with its own time keeps it.
	 *
	 * @param mixed $old Saved rules before.
	 * @param mixed $now Saved rules now.
	 * @return void
	 */
	public static function changed( $old, $now ): void {
		$first = (int) self::schema()['earliest_min']['default'];
		$was   = (int) ( is_array( $old ) ? ( $old['earliest_min'] ?? $first ) : $first );
		$is    = (int) ( is_array( $now ) ? ( $now['earliest_min'] ?? $first ) : $first );
		if ( $was === $is ) {
			return;
		}
		$start = (int) \Bookalia\Options\BookingDefaults::all()['notice_min'];
		( new \Bookalia\Services\ServiceRepository() )->change_notice( array( $was, $start ), $is );
		Plugin::instance()->settings()->update( \Bookalia\Options\BookingDefaults::MODULE, array( 'notice_min' => $is ) );
	}

	/**
	 * Minutes between free times.
	 *
	 * @return int
	 */
	public static function step(): int {
		$step = (int) self::get( 'step_min' );
		return in_array( $step, self::STEPS, true ) ? $step : 15;
	}

	/**
	 * Is the time step the length of the booking?
	 *
	 * @return bool
	 */
	public static function step_is_length(): bool {
		return self::STEP_LENGTH === (string) self::get( 'step_min' );
	}
}
