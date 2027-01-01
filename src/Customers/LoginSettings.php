<?php
/**
 * Settings, Customers, Customer login.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * How customers sign in on the website: with a password, an email code, or both. When
 * both are off, customers use the private links in their booking emails. The booking
 * links can also be set to need a signed in customer before a booking is moved or cancelled.
 */
final class LoginSettings {

	public const MODULE = 'customer_login';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'password'      => array(
				'type'    => 'bool',
				'default' => true,
			),
			'code'          => array(
				'type'    => 'bool',
				'default' => true,
			),
			'go_to_account' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'open_links'    => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Customers can make an account on the website's Register page. The portal needs an
			// account, so this is on by default. WordPress' own "Anyone can register" does not
			// change it, because these accounts only have the customer role.
			'register'      => array(
				'type'    => 'bool',
				'default' => true,
			),
			'auto_account'  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'auto_email'    => array(
				'type'    => 'bool',
				'default' => true,
			),
			// Only make the account when the customer ticks "Make an account" on the form.
			'account_ask'   => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Sign the customer in right after a website booking that made their account.
			'auto_login'    => array(
				'type'    => 'bool',
				'default' => false,
			),
			// How a website booking finds an existing customer.
			'match_by'      => array(
				'type'    => 'enum',
				'default' => 'email',
				// either and phone are from older versions and mean the email now.
				'choices' => array( 'email', 'both', 'either', 'phone' ),
			),
			// Brand-new contacts confirm their email with a code before the booking is saved.
			'new_code'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'need_password' => array(
				'type'    => 'bool',
				'default' => false,
			),
			'hide_offer'    => array(
				'type'    => 'bool',
				'default' => false,
			),
			// Refuse new passwords found in known data leaks (Pwned Passwords, k-anonymity).
			'leak_check'    => array(
				'type'    => 'bool',
				'default' => false,
			),
		);
	}

	/**
	 * Every setting.
	 *
	 * @return array
	 */
	public static function all(): array {
		$settings = Plugin::instance()->settings();
		if ( ! $settings->schema( self::MODULE ) ) {
			$settings->register( self::MODULE, self::schema() );
		}
		return $settings->all( self::MODULE );
	}

	/**
	 * Whether a sign in way is on.
	 *
	 * @param string $way password or code.
	 * @return bool
	 */
	public static function allows( string $way ): bool {
		$all = self::all();
		return ! empty( $all[ $way ] );
	}

	/**
	 * Whether the booking links move and cancel without signing in.
	 *
	 * @return bool
	 */
	public static function open_links(): bool {
		$all = self::all();
		return ! empty( $all['open_links'] ) || ( empty( $all['password'] ) && empty( $all['code'] ) );
	}

	/**
	 * How a website booking finds an existing customer.
	 *
	 * @return string either, email, phone or both.
	 */
	public static function match_by(): string {
		return (string) self::all()['match_by'];
	}

	/**
	 * Whether a guest must choose a password while booking. Needs password sign in to be on.
	 *
	 * @return bool
	 */
	public static function needs_password(): bool {
		$all = self::all();
		return ! empty( $all['need_password'] ) && ! empty( $all['password'] );
	}

	/**
	 * Whether customers can make an account on the website (the Register page). Needs password
	 * sign in, and the bookalia_customer_register filter can turn it off.
	 *
	 * @return bool
	 */
	public static function registers(): bool {
		$all = self::all();
		/**
		 * Filter whether customers can make an account without booking first.
		 *
		 * @param bool $allowed Allowed.
		 */
		return ! empty( $all['register'] ) && ! empty( $all['password'] ) && (bool) apply_filters( 'bookalia_customer_register', true );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $input ): array {
		self::all();
		$input = array_intersect_key( $input, self::schema() );
		$next  = Plugin::instance()->settings()->sanitize( self::MODULE, array_merge( self::all(), $input ) );
		if ( empty( $next['password'] ) && empty( $next['code'] ) && empty( $next['open_links'] ) ) {
			return array( 'open_links' => sprintf( /* translators: %s: business word, like service or client. */ __( 'With no way to sign in, the %s links must work without signing in.', 'bookalia' ), bookalia_term( 'booking' ) ) );
		}
		Plugin::instance()->settings()->update( self::MODULE, $input );
		return array();
	}

	/**
	 * What the website needs.
	 *
	 * @return array
	 */
	public static function for_front(): array {
		$all = self::all();
		return array(
			'password'     => ! empty( $all['password'] ),
			'code'         => ! empty( $all['code'] ),
			'goToAccount'  => ! empty( $all['go_to_account'] ),
			'openLinks'    => self::open_links(),
			'autoAccount'  => ! empty( $all['auto_account'] ) && ! empty( $all['auto_email'] ),
			'needPassword' => ! empty( $all['need_password'] ) && ! empty( $all['password'] ),
			'register'     => self::registers(),
			'hideOffer'    => ! empty( $all['hide_offer'] ),
			// "Only when they ask": the form shows a "Make an account" tick box.
			'accountAsk'   => ! empty( $all['auto_account'] ) && ! empty( $all['account_ask'] ),
		);
	}
}
