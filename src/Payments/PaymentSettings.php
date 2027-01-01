<?php
/**
 * Payment settings: pay at the shop, Stripe and PayPal.
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

use Bookalia\Core\Plugin;
use Bookalia\Core\Secret;

defined( 'ABSPATH' ) || exit;

/**
 * Settings module "payments". Secret keys are kept in the site's own database, locked
 * (see Secret), and are only ever shown masked. Nothing connects to Stripe or PayPal until
 * the owner turns them on and adds their own keys.
 */
final class PaymentSettings {

	public const MODULE = 'payments';

	public const MASK = '••••';

	/**
	 * Keys that are secret.
	 */
	public const SECRETS = array( 'stripe_secret', 'stripe_webhook_secret', 'paypal_secret' );

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		$text = array(
			'type'    => 'string',
			'default' => '',
		);
		return array(
			'shop'                  => array(
				'type'    => 'bool',
				'default' => true,
			),
			'shop_note'             => array(
				'type'    => 'text',
				'default' => '',
			),
			'stripe_on'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			'stripe_mode'           => array(
				'type'    => 'enum',
				'default' => 'test',
				'choices' => array( 'test', 'live' ),
			),
			'stripe_flow'           => array(
				'type'    => 'enum',
				'default' => 'element',
				'choices' => array( 'element', 'page' ),
			),
			'stripe_public'         => $text,
			'stripe_secret'         => $text,
			'stripe_webhook_secret' => $text,
			'paypal_on'             => array(
				'type'    => 'bool',
				'default' => false,
			),
			'paypal_mode'           => array(
				'type'    => 'enum',
				'default' => 'sandbox',
				'choices' => array( 'sandbox', 'live' ),
			),
			'paypal_client'         => $text,
			'paypal_secret'         => $text,
			'pay_minutes'           => array(
				'type'    => 'int',
				'default' => 30,
				'min'     => 10,
				'max'     => 120,
			),
		);
	}

	/**
	 * Every setting, with secrets.
	 *
	 * @return array
	 */
	public static function all(): array {
		$all   = Plugin::instance()->settings()->all( self::MODULE );
		$plain = array();
		foreach ( self::SECRETS as $key ) {
			$stored = (string) ( $all[ $key ] ?? '' );
			if ( '' !== $stored && ! Secret::is_locked( $stored ) ) {
				$plain[ $key ] = Secret::lock( $stored );
			} elseif ( Secret::is_old( $stored ) && Secret::renew( $stored ) !== $stored ) {
				// Locked by Bookalia 0.9.10 or older and still readable: lock it again with today's key.
				$plain[ $key ] = Secret::renew( $stored );
			}
			$all[ $key ] = Secret::open( $stored );
		}
		if ( $plain ) {
			// Keys saved before they were locked are locked now, once.
			Plugin::instance()->settings()->update( self::MODULE, $plain );
		}
		return $all;
	}

	/**
	 * Settings for the admin screen: secrets masked to their last 4 characters.
	 *
	 * @return array
	 */
	public static function for_admin(): array {
		$all = self::all();
		foreach ( self::SECRETS as $key ) {
			$value       = (string) $all[ $key ];
			$all[ $key ] = '' === $value ? '' : self::MASK . substr( $value, -4 );
		}
		$all['stripe_webhook_url'] = StripeWebhook::url();
		// Keys saved by an older Bookalia that can not be read any more: the screen asks for them again.
		$all['needs_again'] = self::unreadable();
		return $all;
	}

	/**
	 * Secret keys that were saved by Bookalia 0.9.10 or older and can not be opened on this
	 * site any more. They stay saved as they are until the owner types them again.
	 *
	 * @return string[] Setting keys.
	 */
	public static function unreadable(): array {
		$stored = Plugin::instance()->settings()->all( self::MODULE );
		$out    = array();
		foreach ( self::SECRETS as $key ) {
			$value = (string) ( $stored[ $key ] ?? '' );
			if ( Secret::is_old( $value ) && '' === Secret::open( $value ) ) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Save settings. A masked secret that was sent back keeps the saved one.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $input ): array {
		$settings = Plugin::instance()->settings();
		$input    = array_intersect_key( $input, self::schema() );
		foreach ( self::SECRETS as $key ) {
			if ( isset( $input[ $key ] ) && 0 === strpos( \Bookalia\Support\HookInput::raw( $input[ $key ] ), self::MASK ) ) {
				unset( $input[ $key ] );
			}
		}
		// An empty box for a key that can not be read any more never wipes the saved one.
		foreach ( self::unreadable() as $key ) {
			if ( isset( $input[ $key ] ) && '' === trim( \Bookalia\Support\HookInput::raw( $input[ $key ] ) ) ) {
				unset( $input[ $key ] );
			}
		}
		foreach ( array( 'stripe_public', 'stripe_secret', 'stripe_webhook_secret', 'paypal_client', 'paypal_secret' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$input[ $key ] = trim( preg_replace( '/\s+/', '', \Bookalia\Support\HookInput::raw( $input[ $key ] ) ) );
			}
		}
		$next   = array_merge( self::all(), $input );
		$errors = array();
		if ( ! empty( $next['stripe_on'] ) ) {
			if ( ! preg_match( '/^pk_(test|live)_[A-Za-z0-9]+$/', (string) $next['stripe_public'] ) ) {
				$errors['stripe_public'] = __( 'Add your Stripe publishable key. It starts with pk_.', 'bookalia' );
			}
			if ( ! preg_match( '/^(sk|rk)_(test|live)_[A-Za-z0-9]+$/', (string) $next['stripe_secret'] ) ) {
				$errors['stripe_secret'] = __( 'Add your Stripe secret key. It starts with sk_ or rk_.', 'bookalia' );
			} elseif ( false === strpos( (string) $next['stripe_secret'], '_' . $next['stripe_mode'] . '_' ) ) {
				$errors['stripe_secret'] = __( 'This key does not match the mode. Use a test key in Test mode and a live key in Live mode.', 'bookalia' );
			}
		}
		if ( '' !== (string) ( $next['stripe_webhook_secret'] ?? '' ) && ! preg_match( '/^whsec_[A-Za-z0-9]+$/', (string) $next['stripe_webhook_secret'] ) ) {
			$errors['stripe_webhook_secret'] = __( 'Add the signing secret of your Stripe webhook. It starts with whsec_.', 'bookalia' );
		}
		if ( ! empty( $next['paypal_on'] ) ) {
			if ( strlen( (string) $next['paypal_client'] ) < 20 ) {
				$errors['paypal_client'] = __( 'Add your PayPal client ID.', 'bookalia' );
			}
			if ( strlen( (string) $next['paypal_secret'] ) < 20 ) {
				$errors['paypal_secret'] = __( 'Add your PayPal secret.', 'bookalia' );
			}
		}
		$others = array_diff( array_keys( Gateways::ready() ), array( 'stripe', 'paypal' ) );
		if ( empty( $next['shop'] ) && empty( $next['stripe_on'] ) && empty( $next['paypal_on'] ) && ! $others ) {
			$errors['shop'] = __( 'Keep at least one way to pay.', 'bookalia' );
		}
		if ( $errors ) {
			return $errors;
		}
		foreach ( self::SECRETS as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$input[ $key ] = Secret::lock( \Bookalia\Support\HookInput::raw( $input[ $key ] ) );
			}
		}
		$settings->update( self::MODULE, $input );
		return array();
	}

	/**
	 * Ways to pay the customer can pick on the website, in order.
	 *
	 * @return array<int, array{key: string, label: string, help: string}>
	 */
	public static function methods(): array {
		$all = self::all();
		$out = array();
		foreach ( Gateways::ready() as $key => $gateway ) {
			$out[] = array(
				'key'   => $key,
				'label' => $gateway->label(),
				'help'  => $gateway->help(),
			);
		}
		if ( ! empty( $all['shop'] ) || ! $out ) {
			$out[] = array(
				'key'   => 'shop',
				'label' => __( 'Pay at the shop', 'bookalia' ),
				'help'  => '' !== (string) $all['shop_note'] ? (string) $all['shop_note'] : __( 'You pay at the shop on the day.', 'bookalia' ),
			);
		}

		/**
		 * The ways to pay on the website, in order. An add-on lets the owner reorder them.
		 *
		 * @param array $out Methods: key, label, help.
		 */
		$sorted = apply_filters( 'bookalia_payment_methods', $out );
		return is_array( $sorted ) && $sorted ? array_values( $sorted ) : $out;
	}
}
