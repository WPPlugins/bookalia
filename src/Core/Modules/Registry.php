<?php
/**
 * The list of modules and whether each one is on.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Modules;

use Bookalia\Core\Migrations\Migrator;
use Bookalia\Core\Plans;

defined( 'ABSPATH' ) || exit;

/**
 * Holds plain data for every module. A module's class is only created and
 * booted while the module is on, so a module that is off loads no code.
 */
final class Registry {

	public const OPTION = 'bookalia_modules';

	/**
	 * Old module ids that now mean another module. They keep working everywhere a module id
	 * is asked for (the website chat and the AI chat became one module, `ai_chat`).
	 */
	public const ALIASES = array(
		'ai_chatbot' => 'ai_chat',
		'chat_inbox' => 'ai_chat',
	);

	/**
	 * Modules whose code is part of Bookalia itself, so they need no code class (`core`).
	 */
	public const CORE = array( 'service_extras', 'stripe', 'paypal', 'google_calendar' );

	/**
	 * The module id an old id now means.
	 *
	 * @param string $id Module id.
	 * @return string
	 */
	public static function resolve( string $id ): string {
		return self::ALIASES[ $id ] ?? $id;
	}

	/**
	 * Module definitions keyed by id, built on first use.
	 *
	 * @var array<string, array{id: string, name: string, description: string, group: string, icon: string, default: bool, class: string, core: bool, plan: string}>|null
	 */
	private ?array $definitions;

	/**
	 * Module instances created so far, keyed by id.
	 *
	 * @var array<string, Module>
	 */
	private array $instances = array();

	/**
	 * Ids of modules already booted in this request.
	 *
	 * @var array<string, bool>
	 */
	private array $booted = array();

	/**
	 * Set up the registry.
	 *
	 * @param array|null $definitions Module definitions. Leave out to use the built-in list.
	 */
	public function __construct( ?array $definitions = null ) {
		$this->definitions = null === $definitions ? null : self::normalise( $definitions );
	}

	/**
	 * Every module with its name and short text, keyed by id. Call this from
	 * screens and commands, after translations have loaded.
	 *
	 * @return array<string, array{id: string, name: string, description: string, group: string, icon: string, default: bool, class: string}>
	 */
	public function all(): array {
		$labels = self::labels();
		$all    = array();
		foreach ( $this->definitions() as $id => $module ) {
			if ( '' === $module['name'] && isset( $labels[ $id ] ) ) {
				$module['name']        = $labels[ $id ][0];
				$module['description'] = $labels[ $id ][1];
			}
			$all[ $id ] = $module;
		}
		return $all;
	}

	/**
	 * One module with its name, or null when there is no module with this id.
	 *
	 * @param string $id Module id.
	 * @return array|null
	 */
	public function get( string $id ): ?array {
		return $this->all()[ self::resolve( $id ) ] ?? null;
	}

	/**
	 * Every module id.
	 *
	 * @return string[]
	 */
	public function ids(): array {
		return array_keys( $this->definitions() );
	}

	/**
	 * Module data without translated text, safe to use before translations load.
	 *
	 * @return array
	 */
	private function definitions(): array {
		if ( null === $this->definitions ) {
			$this->definitions = self::normalise( self::built_in() );
		}
		return $this->definitions;
	}

	/**
	 * One module's data without translated text.
	 *
	 * @param string $id Module id.
	 * @return array|null
	 */
	private function definition( string $id ): ?array {
		return $this->definitions()[ self::resolve( $id ) ] ?? null;
	}

	/**
	 * Whether a module is on. A module not saved yet uses its default.
	 *
	 * @param string $id Module id.
	 * @return bool
	 */
	public function is_enabled( string $id ): bool {
		$id     = self::resolve( $id );
		$module = $this->definition( $id );
		if ( null === $module || ! $this->available( $id ) ) {
			return false;
		}
		$state = get_option( self::OPTION, array() );
		if ( is_array( $state ) && array_key_exists( $id, $state ) ) {
			return (bool) $state[ $id ];
		}
		return $module['default'];
	}

	/**
	 * Whether a module can be switched on: its code is installed. That is true for the modules
	 * built into Bookalia (CORE) and for every module an add-on registered a code class for.
	 * A module without code is only a name and a short text for the Features page.
	 *
	 * @param string $id Module id.
	 * @return bool
	 */
	public function available( string $id ): bool {
		$id     = self::resolve( $id );
		$module = $this->definition( $id );
		if ( null === $module ) {
			return false;
		}
		$installed = $module['core'] || '' !== $module['class'];

		/**
		 * Whether a module can be switched on: true when its code is installed. An add-on that
		 * installs a module's code another way than a code class says so here.
		 *
		 * @param bool   $available Whether the module's code is installed.
		 * @param string $id        Module id.
		 */
		return (bool) apply_filters( 'bookalia_module_available', $installed, $id );
	}

	/**
	 * Ids of every module that is on.
	 *
	 * @return string[]
	 */
	public function enabled_ids(): array {
		return array_values( array_filter( $this->ids(), array( $this, 'is_enabled' ) ) );
	}

	/**
	 * Turn a module on and make its tables if they are missing.
	 *
	 * @param string $id Module id.
	 * @return bool False when there is no module with this id, or its code is not installed.
	 */
	public function enable( string $id ): bool {
		$id = self::resolve( $id );
		if ( null === $this->definition( $id ) || ! $this->available( $id ) ) {
			return false;
		}
		$this->save( $id, true );
		$module = $this->instance( $id );
		if ( $module ) {
			Migrator::run( $id, $module->migrations() );
		}
		return true;
	}

	/**
	 * Turn a module off. Its data and tables are kept.
	 *
	 * @param string $id Module id.
	 * @return bool False when there is no module with this id.
	 */
	public function disable( string $id ): bool {
		$id = self::resolve( $id );
		if ( null === $this->definition( $id ) ) {
			return false;
		}
		$this->save( $id, false );
		return true;
	}

	/**
	 * The module's object, only while it is on and has code.
	 *
	 * @param string $id Module id.
	 * @return Module|null
	 */
	public function instance( string $id ): ?Module {
		$id = self::resolve( $id );
		if ( isset( $this->instances[ $id ] ) ) {
			return $this->instances[ $id ];
		}
		$module = $this->definition( $id );
		if ( null === $module || '' === $module['class'] || ! $this->is_enabled( $id ) ) {
			return null;
		}
		$class    = $module['class'];
		$instance = new $class();
		if ( ! $instance instanceof Module ) {
			return null;
		}
		$this->instances[ $id ] = $instance;
		return $instance;
	}

	/**
	 * Boot every module that is on and has code. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot_enabled(): void {
		foreach ( $this->enabled_ids() as $id ) {
			if ( isset( $this->booted[ $id ] ) ) {
				continue;
			}
			$module = $this->instance( $id );
			if ( $module ) {
				$module->boot();
				$this->booted[ $id ] = true;
			}
		}
	}

	/**
	 * Save one module's state.
	 *
	 * @param string $id      Module id.
	 * @param bool   $enabled On or off.
	 * @return void
	 */
	private function save( string $id, bool $enabled ): void {
		$state = get_option( self::OPTION, array() );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		$state[ $id ] = $enabled;
		update_option( self::OPTION, $state, true );
	}

	/**
	 * Fill in missing keys and key the list by id.
	 *
	 * @param array $definitions Module definitions.
	 * @return array
	 */
	private static function normalise( array $definitions ): array {
		$out = array();
		foreach ( $definitions as $definition ) {
			$definition               = array_merge(
				array(
					'id'          => '',
					'name'        => '',
					'description' => '',
					'group'       => 'booking',
					'icon'        => '',
					'default'     => false,
					'class'       => '',
					'core'        => false,
					'plan'        => Plans::FREE,
				),
				$definition
			);
			$definition['default']    = (bool) $definition['default'];
			$definition['core']       = (bool) $definition['core'];
			$out[ $definition['id'] ] = $definition;
		}
		return $out;
	}

	/**
	 * Group names, in the order the Features page shows them.
	 *
	 * @return array<string, string>
	 */
	public static function groups(): array {
		return array(
			'booking'  => sprintf( /* translators: %s: business word, like service or client. */ __( '%s features', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
			'payments' => __( 'Payments', 'bookalia' ),
			'apps'     => __( 'Apps and messages', 'bookalia' ),
			'learning' => __( 'Classes and courses', 'bookalia' ),
		);
	}

	/**
	 * The built-in modules, copied from the approved design. No translated text
	 * here, because this runs before translations load. Names are in labels().
	 *
	 * @return array
	 */
	private static function built_in(): array {
		$list = array(
			// Booking features.
			array( 'staff', 'booking', 'idcard', false ),
			array( 'service_extras', 'booking', 'zap', true ),
			array( 'coupons', 'booking', 'pct', false ),
			array( 'deposits', 'booking', 'coin', false ),
			array( 'group_booking', 'booking', 'users', false ),
			array( 'slot_capacity', 'booking', 'users', false ),
			array( 'person_types', 'booking', 'users', false ),
			array( 'commission', 'booking', 'coin', false ),
			array( 'resources', 'booking', 'box', false ),
			array( 'tax', 'booking', 'receipt', false ),
			array( 'base_fee', 'booking', 'coin', false ),
			array( 'invoices', 'booking', 'receipt', false ),
			array( 'cart', 'booking', 'cart', false ),
			array( 'custom_length', 'booking', 'clock', false ),
			array( 'smart_pricing', 'booking', 'sun', false ),
			array( 'locations', 'booking', 'pin', false ),
			array( 'advanced_discounts', 'booking', 'pct', false ),
			array( 'gift_cards', 'booking', 'gift', false ),
			array( 'multi_staff', 'booking', 'idcard', false ),
			array( 'packages', 'booking', 'layers', false ),
			array( 'recurring', 'booking', 'repeat', false ),
			array( 'change_reasons', 'booking', 'chat', false ),
			array( 'url_prefill', 'booking', 'code', false ),
			array( 'link_shortener', 'apps', 'code', false ),
			array( 'waitlist', 'booking', 'clock', false ),
			array( 'tips', 'booking', 'coin', false ),
			array( 'reviews', 'booking', 'star', false ),
			array( 'import', 'booking', 'refund', false ),
			array( 'roles', 'booking', 'shield', false ),
			array( 'two_factor', 'booking', 'lock', false ),
			array( 'rest_api', 'booking', 'code', false ),
			array( 'webhooks', 'apps', 'code', false ),
			array( 'address_autocomplete', 'booking', 'pin', false ),
			array( 'loyalty', 'booking', 'star', false ),
			array( 'memberships', 'booking', 'crown', false ),
			array( 'preferences', 'booking', 'star', false ),
			array( 'rebooking', 'booking', 'repeat', false ),
			array( 'events', 'booking', 'ticket', false ),
			array( 'halls', 'booking', 'grid', false ),
			array( 'social_login', 'booking', 'idcard', false ),
			array( 'passkeys', 'booking', 'lock', false ),
			array( 'rides', 'booking', 'pin', false ),
			array( 'birthday_discount', 'booking', 'gift', false ),
			array( 'travel_time', 'booking', 'pin', false ),
			array( 'rentals', 'booking', 'box', false ),
			array( 'quotes', 'booking', 'receipt', false ),
			array( 'location_categories', 'booking', 'pin', false ),
			array( 'reports', 'booking', 'chart', false ),
			array( 'ai_actions', 'booking', 'zap', false ),
			array( 'custom_fields', 'booking', 'layers', false ),
			array( 'sensitive_data', 'booking', 'shield', false ),
			array( 'wallet_passes', 'booking', 'card', false ),
			array( 'card_on_file', 'booking', 'card', false ),
			array( 'booking_recovery', 'booking', 'mail', false ),
			array( 'smart_upsell', 'booking', 'spark', false ),
			array( 'patch_tests', 'booking', 'check', false ),
			array( 'customer_alerts', 'booking', 'shield', false ),
			array( 'customer_sources', 'booking', 'chart', false ),
			array( 'smart_groups', 'booking', 'users', false ),
			array( 'front_desk', 'booking', 'grid', false ),
			array( 'products', 'booking', 'box', false ),
			array( 'consent_forms', 'booking', 'check', false ),
			array( 'visit_notes', 'booking', 'camera', false ),
			array( 'family', 'booking', 'users', false ),
			array( 'body_chart', 'booking', 'heart', false ),
			array( 'open_shifts', 'booking', 'clock', false ),
			array( 'staff_choice', 'booking', 'idcard', false ),
			array( 'absence_recovery', 'booking', 'repeat', false ),
			array( 'book_together', 'booking', 'users', false ),
			array( 'referrals', 'booking', 'gift', false ),
			array( 'company_accounts', 'booking', 'idcard', false ),
			array( 'stock', 'booking', 'box', false ),
			array( 'noshow_risk', 'booking', 'shield', false ),
			array( 'job_tracking', 'booking', 'list', false ),
			array( 'day_windows', 'booking', 'clock', false ),
			array( 'extra_tiers', 'booking', 'layers', false ),
			array( 'visit_tracking', 'booking', 'pin', false ),
			// Payments.
			array( 'stripe', 'payments', 'card', true ),
			array( 'paypal', 'payments', 'card', true ),
			array( 'square', 'payments', 'card', false ),
			array( 'woocommerce', 'payments', 'cart', false ),
			array( 'wechat_pay', 'payments', 'card', false ),
			array( 'alipay', 'payments', 'card', false ),
			array( 'authorize_net', 'payments', 'card', false ),
			array( 'mollie', 'payments', 'card', false ),
			array( 'razorpay', 'payments', 'card', false ),
			array( 'paystack', 'payments', 'card', false ),
			array( 'klarna', 'payments', 'card', false ),
			array( 'afterpay', 'payments', 'card', false ),
			array( 'bank_transfer', 'payments', 'card', false ),
			array( 'jazzcash_transfer', 'payments', 'card', false ),
			array( 'veem', 'payments', 'card', false ),
			array( 'stripe_local', 'payments', 'card', false ),
			array( 'jazzcash', 'payments', 'card', false ),
			array( 'easypaisa', 'payments', 'card', false ),
			array( 'payfast_pk', 'payments', 'card', false ),
			array( 'safepay', 'payments', 'card', false ),
			array( 'mpgs', 'payments', 'card', false ),
			array( 'cybersource', 'payments', 'card', false ),
			array( 'cashfree', 'payments', 'card', false ),
			array( 'phonepe', 'payments', 'card', false ),
			array( 'sslcommerz', 'payments', 'card', false ),
			array( 'bkash', 'payments', 'card', false ),
			array( 'xendit', 'payments', 'card', false ),
			array( 'midtrans', 'payments', 'card', false ),
			array( 'vnpay', 'payments', 'card', false ),
			array( 'momo', 'payments', 'card', false ),
			array( 'mpesa', 'payments', 'card', false ),
			array( 'pesapal', 'payments', 'card', false ),
			array( 'yoco', 'payments', 'card', false ),
			array( 'ozow', 'payments', 'card', false ),
			array( 'paymob', 'payments', 'card', false ),
			array( 'iyzico', 'payments', 'card', false ),
			array( 'paytr', 'payments', 'card', false ),
			array( 'liqpay', 'payments', 'card', false ),
			array( 'wayforpay', 'payments', 'card', false ),
			array( 'monobank', 'payments', 'card', false ),
			array( 'braintree', 'payments', 'card', false ),
			array( 'mercado_pago', 'payments', 'card', false ),
			array( 'airwallex', 'payments', 'card', false ),
			array( 'barion', 'payments', 'card', false ),
			array( 'twocheckout', 'payments', 'card', false ),
			array( 'pagseguro', 'payments', 'card', false ),
			array( 'payu', 'payments', 'card', false ),
			array( 'payfast', 'payments', 'card', false ),
			array( 'paddle', 'payments', 'card', false ),
			array( 'worldpay', 'payments', 'card', false ),
			array( 'skrill', 'payments', 'card', false ),
			array( 'ecpay', 'payments', 'card', false ),
			array( 'paymongo', 'payments', 'card', false ),
			array( 'flutterwave', 'payments', 'card', false ),
			array( 'surecart', 'payments', 'cart', false ),
			array( 'paypal_card', 'payments', 'card', false ),
			array( 'online_discount', 'payments', 'pct', false ),
			array( 'tap_to_pay', 'payments', 'card', false ),
			array( 'payment_tools', 'payments', 'refund', false ),
			// Apps and messages.
			array( 'google_calendar', 'apps', 'cal', true ),
			array( 'apple_calendar', 'apps', 'cal', false ),
			array( 'outlook_calendar', 'apps', 'cal', false ),
			array( 'staff_google_calendar', 'apps', 'cal', false ),
			array( 'zoom', 'apps', 'video', false ),
			array( 'google_meet', 'apps', 'video', false ),
			array( 'teams', 'apps', 'video', false ),
			array( 'zapier', 'apps', 'code', false ),
			array( 'make', 'apps', 'code', false ),
			array( 'n8n', 'apps', 'code', false ),
			array( 'mailchimp', 'apps', 'mail', false ),
			array( 'omnisend', 'apps', 'mail', false ),
			array( 'fluentcrm', 'apps', 'mail', false ),
			array( 'aweber', 'apps', 'mail', false ),
			array( 'sms', 'apps', 'send', false ),
			array( 'whatsapp', 'apps', 'send', false ),
			array( 'telegram', 'apps', 'send', false ),
			array( 'reply_confirm', 'apps', 'check', false ),
			array( 'google_reviews', 'apps', 'star', false ),
			array( 'turnstile', 'apps', 'shield', false ),
			array( 'conversion_tracking', 'apps', 'target', false ),
			array( 'google_sheets', 'apps', 'grid', false ),
			array( 'accounting', 'apps', 'receipt', false ),
			array( 'ai_chat', 'apps', 'chat', false ),
			array( 'support_access', 'apps', 'shield', false ),
			array( 'campaigns', 'apps', 'send', false ),
			array( 'automations', 'apps', 'zap', false ),
			array( 'claude_connector', 'apps', 'spark', false ),
			array( 'workflows', 'apps', 'zap', false ),
			array( 'activity_log', 'apps', 'list', false ),
			// Classes and courses.
			array( 'classes', 'learning', 'users', false ),
			array( 'courses', 'learning', 'layers', false ),
		);

		$definitions = array();
		foreach ( $list as $row ) {
			$definitions[] = array(
				'id'      => $row[0],
				'group'   => $row[1],
				'icon'    => $row[2],
				'default' => $row[3],
				'class'   => $row[4] ?? '',
				'core'    => in_array( $row[0], self::CORE, true ),
				'plan'    => Plans::plan_of( $row[0] ),
			);
		}

		/**
		 * Register or change modules. Add-ons set the code class of each module they bring here.
		 *
		 * @param array $definitions Module definitions.
		 */
		return (array) apply_filters( 'bookalia_register_modules', $definitions );
	}

	/**
	 * Names and descriptions of the built-in modules, as shown on the Features page. Each
	 * description says in one or two short sentences how the feature works. Business words
	 * (staff, service, customer, booking, location) come from bookalia_term().
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function labels(): array {
		$staff     = bookalia_term( 'staff' );
		$staffs    = bookalia_term( 'staff', 'plural' );
		$service   = bookalia_term( 'service' );
		$services  = bookalia_term( 'service', 'plural' );
		$customer  = bookalia_term( 'customer' );
		$customers = bookalia_term( 'customer', 'plural' );
		$people    = bookalia_term( 'customer', 'plural', true );
		$booking   = bookalia_term( 'booking' );
		$bookings  = bookalia_term( 'booking', 'plural' );
		$locations = bookalia_term( 'location', 'plural' );
		return array(
			'staff'                 => array( bookalia_term( 'staff', 'plural', true ), sprintf( /* translators: 1: business word for a staff member, 2: business word for customers. */ __( 'Add your team. Each %1$s gets a login, a calendar, working hours and days off, and %2$s can pick who they want.', 'bookalia' ), $staff, $customers ) ),
			'service_extras'        => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s extras', 'bookalia' ), bookalia_term( 'service', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'Add-ons like a longer massage or a hair mask. People tick them on the %s form and the price and time go up.', 'bookalia' ), bookalia_term( 'booking' ) ) ),
			'coupons'               => array( __( 'Coupons', 'bookalia' ), __( 'Make discount codes. People type the code at checkout and the price drops by your amount or percent.', 'bookalia' ) ),
			'deposits'              => array( __( 'Deposits', 'bookalia' ), __( 'Take only part of the price online when people book. They pay the rest at the visit, so you get fewer no-shows.', 'bookalia' ) ),
			'group_booking'         => array( __( 'More than one person', 'bookalia' ), __( 'One person books for a group in one go. They pick how many people come, and the price counts each one.', 'bookalia' ) ),
			'slot_capacity'         => array( __( 'Places per time', 'bookalia' ), __( 'Give each time its own number of places, like 10 in the morning and 4 later', 'bookalia' ) ),
			'person_types'          => array( __( 'Person types', 'bookalia' ), __( 'Give adults, children, infants and seniors their own price. Each type gets its own line on the total, and people who take no place leave it free.', 'bookalia' ) ),
			'commission'            => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s commission', 'bookalia' ), bookalia_term( 'staff', 'plural', true ) ), sprintf( /* translators: 1: business word for a staff member, 2: business word for bookings. */ __( 'Set a percent or a fixed amount for each %1$s. Bookalia works out what each person earned from their %2$s.', 'bookalia' ), $staff, $bookings ) ),
			'resources'             => array( __( 'Resources and rooms', 'bookalia' ), sprintf( /* translators: %s: business word for services. */ __( 'Link rooms, chairs and machines to %s. A time only shows as free when the room or machine it needs is free too.', 'bookalia' ), $services ) ),
			'tax'                   => array( __( 'Tax', 'bookalia' ), __( 'Add GST, VAT or sales tax to your prices. Choose if prices include tax, and the tax shows on every invoice.', 'bookalia' ) ),
			'base_fee'              => array( __( 'Base fee', 'bookalia' ), sprintf( /* translators: %s: business word for a service. */ __( 'Add a fixed charge, like a booking or call-out fee, on top of the %s price. People see it clearly before they pay.', 'bookalia' ), $service ) ),
			'payment_tools'         => array( __( 'Refunds and payment links', 'bookalia' ), __( 'Send payment links by email or text, and give full or part refunds from one place.', 'bookalia' ) ),
			'invoices'              => array( __( 'Invoice tools', 'bookalia' ), __( 'Your own invoice numbers, your logo and your own design on each PDF, and one list of all invoices.', 'bookalia' ) ),
			'cart'                  => array( __( 'Cart', 'bookalia' ), sprintf( /* translators: %s: business word for services. */ __( 'People add more than one of your %s to a cart and pay for them all in one checkout. Each order shows in Orders.', 'bookalia' ), $services ) ),
			'custom_length'         => array( __( 'Custom length', 'bookalia' ), sprintf( /* translators: %s: business word for a service. */ __( 'Offer one %s in more than one length, like 60, 90 or 120 minutes, each with its own price.', 'bookalia' ), $service ) ),
			'smart_pricing'         => array( __( 'Smart pricing', 'bookalia' ), __( 'Change prices by time. Charge more at busy times and weekends, or less for quiet hours and last minute spots.', 'bookalia' ) ),
			'locations'             => array( bookalia_term( 'location', 'plural', true ), sprintf( /* translators: 1: business word for staff, 2: business word for services. */ __( 'Run more than one shop or branch. Each place has its own address, hours, %1$s and %2$s, and people pick one when they book.', 'bookalia' ), $staffs, $services ) ),
			'advanced_discounts'    => array( __( 'Advanced discounts', 'bookalia' ), __( 'Make deals like buy 3 get 1 free, early bird prices and flash sales. Bookalia takes the money off at checkout.', 'bookalia' ) ),
			'gift_cards'            => array( __( 'Gift cards', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Sell gift cards on your website. The buyer pays, the receiver gets a code by email and spends it on %s.', 'bookalia' ), $bookings ) ),
			'social_login'          => array( __( 'Google and Facebook login', 'bookalia' ), sprintf( /* translators: %s: business word for customers, with a capital letter. */ __( '%s and your team sign in with one tap using their Google or Facebook account, with no password to remember.', 'bookalia' ), $people ) ),
			'passkeys'              => array( __( 'Face ID and fingerprint login', 'bookalia' ), sprintf( /* translators: %s: business word for customers. */ __( 'Sign in with Face ID, Touch ID or a fingerprint instead of a password. It works for %s and for your team.', 'bookalia' ), $customers ) ),
			'birthday_discount'     => array( __( 'Birthday discount', 'bookalia' ), __( 'Give a discount around each person\'s birthday. After a quick ID check, the discount is taken off by itself when they book.', 'bookalia' ) ),
			'travel_time'           => array( __( 'Travel time', 'bookalia' ), __( 'For home visits: a travel fee by suburb or postcode, and one travel time for all home visits at once.', 'bookalia' ) ),
			'rentals'               => array( __( 'Rentals', 'bookalia' ), __( 'Rent out items like bikes, rooms or gear by the hour, day, night or week. Stock counts down so nothing is rented twice.', 'bookalia' ) ),
			'quotes'                => array( __( 'Quote requests', 'bookalia' ), __( 'For jobs with no fixed price. People send a request, you send a quote, and they accept and pay online.', 'bookalia' ) ),
			'rides'                 => array( __( 'Rides and transport', 'bookalia' ), __( 'Transfers, chauffeurs and taxis with a fare by distance and time', 'bookalia' ) ),
			'location_categories'   => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s categories', 'bookalia' ), bookalia_term( 'location', 'singular', true ) ), sprintf( /* translators: %s: business word for locations. */ __( 'Group your %s into categories like City, Suburbs or Online, so people find the right place fast on the booking form.', 'bookalia' ), $locations ) ),
			'reports'               => array( __( 'Reports', 'bookalia' ), __( 'Charts for any dates you pick, with your busy hours. Download each report as a file.', 'bookalia' ) ),
			'claude_connector'      => array( __( 'Claude connector', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Connect Claude to your site and work with your %s by chat. It also works with other AI apps that support MCP.', 'bookalia' ), $bookings ) ),
			'ai_actions'            => array( __( 'AI that can change things', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'The AI assistant can make changes for you, like moving a %s or changing a price. It always asks you before it saves.', 'bookalia' ), $booking ) ),
			'custom_fields'         => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Questions per %s', 'bookalia' ), bookalia_term( 'service' ) ), sprintf( /* translators: %s: business word for services. */ __( 'Ask extra questions only for some %s or genders, and show a question only when an earlier answer needs it.', 'bookalia' ), $services ) ),
			'sensitive_data'        => array( __( 'Sensitive data mode', 'bookalia' ), __( 'Keeps private notes and form answers out of emails, texts and the AI assistant. Your team still sees them inside Bookalia.', 'bookalia' ) ),
			'wallet_passes'         => array( __( 'Wallet passes', 'bookalia' ), __( 'People add their tickets, gift cards and member cards to Apple Wallet or Google Wallet, and show them on their phone.', 'bookalia' ) ),
			'card_on_file'          => array( __( 'Card on file and no-show fee', 'bookalia' ), __( 'Save a card when people book, without charging it. If someone does not show up, charge your no-show fee in one tap.', 'bookalia' ) ),
			'booking_recovery'      => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Bring back unfinished %s', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'When someone starts the %s form but leaves before the end, Bookalia sends one friendly email with a link to finish.', 'bookalia' ), bookalia_term( 'booking' ) ) ),
			'smart_upsell'          => array( __( 'Smart suggestions', 'bookalia' ), __( 'Before people pay, suggest an extra, a package or a gift card that fits what they picked. You set the rules.', 'bookalia' ) ),
			'patch_tests'           => array( __( 'Patch tests', 'bookalia' ), __( 'Ask for a patch test before some treatments. Bookalia checks it was done in time and keeps every result on file.', 'bookalia' ) ),
			'customer_alerts'       => array( __( 'Alerts and blocking', 'bookalia' ), sprintf( /* translators: %s: business word for a customer. */ __( 'Add a note that pops up when you open a %1$s, and block one %1$s from booking online by hand.', 'bookalia' ), $customer ) ),
			'customer_sources'      => array( __( 'How did you find us', 'bookalia' ), sprintf( /* translators: 1: business word for customers, 2: business word for bookings. */ __( 'Ask new %1$s where they heard of you. Reports show which answers bring the most %2$s and money.', 'bookalia' ), $customers, $bookings ) ),
			'smart_groups'          => array( __( 'Smart groups', 'bookalia' ), __( 'Groups that fill themselves by rules, like regulars, big spenders or not seen in 60 days. Use them for messages and offers.', 'bookalia' ) ),
			'front_desk'            => array( __( 'Front desk', 'bookalia' ), __( 'Turn a tablet at reception into a check in screen. People check themselves in, and walk-ins book a free time on the spot.', 'bookalia' ) ),
			'consent_forms'         => array( __( 'Consent forms', 'bookalia' ), __( 'Send forms people read and sign on their phone before a visit. Each signed form is saved as a PDF on their file.', 'bookalia' ) ),
			'visit_notes'           => array( __( 'Visit notes and photos', 'bookalia' ), sprintf( /* translators: %s: business word for a customer. */ __( 'Add before and after photos to each visit, with notes next to them. They stay on the %s\'s file for next time.', 'bookalia' ), $customer ) ),
			'staff_choice'          => array( sprintf( /* translators: %s: business word for a staff member. */ __( 'Automatic %s choice', 'bookalia' ), $staff ), sprintf( /* translators: 1: business word for customers, 2: business word for staff. */ __( 'When %1$s pick anyone free, choose who gets the work: the least busy, take turns, your order, the same as last time or random. Free %2$s are never skipped.', 'bookalia' ), $customers, $staffs ) ),
			'absence_recovery'      => array( __( 'Absence recovery', 'bookalia' ), sprintf( /* translators: 1: business word for a staff member, 2: business word for bookings. */ __( 'When a %1$s is off, see their %2$s and give each one to someone free, ask the person to pick a new time, or cancel.', 'bookalia' ), $staff, $bookings ) ),
			'book_together'         => array( __( 'Book together', 'bookalia' ), sprintf( /* translators: %s: business word for a staff member. */ __( 'Several people book for the same time in one go, each with their own %s. One total for everyone.', 'bookalia' ), $staff ) ),
			'stock'                 => array( sprintf( /* translators: %s: business word for services. */ __( 'Stock used in %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ), sprintf( /* translators: %s: business word for a service. */ __( 'Track the supplies you use, like hair colour or wax. Each %s takes its amount off when it is done, and you get an alert when stock runs low.', 'bookalia' ), bookalia_term( 'service' ) ) ),
			'noshow_risk'           => array( __( 'No-show score', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'See which upcoming %s may not show up, and why. Ask risky people for a deposit, an extra reminder or a reply to confirm.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) ),
			'job_tracking'          => array( __( 'Job tracking', 'bookalia' ), __( 'Give each repair its own line of steps, like Received and Ready, with an email at the steps you pick and a tracking link.', 'bookalia' ) ),
			'day_windows'           => array( __( 'Part of the day booking', 'bookalia' ), sprintf( /* translators: %s: business word for customers, with a capital letter. */ __( '%s pick a day and Morning, Afternoon or Any time. You set the exact time later, and they get it by email. Days fill up by how many visits you take.', 'bookalia' ), $people ) ),
			'extra_tiers'           => array( __( 'Prices by amount for extras', 'bookalia' ), __( 'Give an extra a price that changes with the amount, like a set price for 1 to 3 rooms and a price per room after that.', 'bookalia' ) ),
			'visit_tracking'        => array( __( 'Visit tracker', 'bookalia' ), sprintf( /* translators: 1: business word for customer, 2: business word for staff. */ __( 'For visits at the address of the %1$s. They get a message when the %2$s is on the way and when the job is done, and follow each step on a tracking link.', 'bookalia' ), bookalia_term( 'customer' ), bookalia_term( 'staff' ) ) ),
			'family'                => array( __( 'Family members', 'bookalia' ), sprintf( /* translators: %s: business word for customers, with a capital letter. */ __( '%s add children, partners or pets to their account, then book for any of them from the same login.', 'bookalia' ), $people ) ),
			'body_chart'            => array( __( 'Body chart', 'bookalia' ), __( 'Mark areas on a body drawing inside visit notes, like where it hurts or what you treated. Needs visit notes turned on.', 'bookalia' ) ),
			'open_shifts'           => array( __( 'Open shifts', 'bookalia' ), sprintf( /* translators: 1: business word for staff, 2: business word for bookings. */ __( 'Post shifts your %1$s pick from their own login, with approval or first come, first served. An approved shift opens that time for %2$s.', 'bookalia' ), $staffs, $bookings ) ),
			'ai_chat'               => array( __( 'AI chat', 'bookalia' ), __( 'A chat on your website that answers questions, books and sells by itself. Your team can step in from the Inbox at any time.', 'bookalia' ) ),
			'multi_staff'           => array( sprintf( /* translators: %1$s, %2$s: business words, like service or client. */ __( 'Several %1$s per %2$s', 'bookalia' ), bookalia_term( 'staff', 'plural' ), bookalia_term( 'booking' ) ), sprintf( /* translators: 1: business word for staff, 2: business word for a booking. */ __( 'For work that needs more than one person, like a couples massage. Book two or more %1$s at the same time for one %2$s.', 'bookalia' ), $staffs, $booking ) ),
			'packages'              => array( __( 'Packages', 'bookalia' ), __( 'Sell bundles of visits, like 5 massages for a lower price. People pay once and use one visit each time they book.', 'bookalia' ) ),
			'recurring'             => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Recurring %s', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ), __( 'Book the same time every week, two weeks or month in one go. People pick how many times it repeats.', 'bookalia' ) ),
			'change_reasons'        => array( __( 'Change reasons', 'bookalia' ), __( 'Add or remove reasons for people to pick from, and also ask why when they move a visit.', 'bookalia' ) ),
			'url_prefill'           => array( __( 'Fill in from links', 'bookalia' ), sprintf( /* translators: %s: business word for booking. */ __( 'Make links that also pick the time and fill in the answers on the %s form. Use them in ads and emails.', 'bookalia' ), bookalia_term( 'booking' ) ) ),
			'link_shortener'        => array( __( 'Link shortener', 'bookalia' ), __( 'Long links in text and WhatsApp messages become short ones, so messages cost less and look clean.', 'bookalia' ) ),
			'waitlist'              => array( __( 'Waiting list', 'bookalia' ), __( 'When a time is full, people join a waiting list. If a spot opens, the next person in line gets a message to book it.', 'bookalia' ) ),
			'tips'                  => array( __( 'Tips', 'bookalia' ), __( 'People add a tip when they pay, as a percent or their own amount. You see each tip and who it went to.', 'bookalia' ) ),
			'reviews'               => array( __( 'Ratings and reviews', 'bookalia' ), sprintf( /* translators: 1: business word for a staff member, 2: business word for a service. */ __( 'After a visit, people rate the %1$s and the %2$s. You approve reviews and show the stars on your website.', 'bookalia' ), $staff, $service ) ),
			'import'                => array( __( 'Import from another plugin', 'bookalia' ), sprintf( /* translators: 1: business word for services, 2: business word for staff, 3: business word for customers, 4: business word for bookings. */ __( 'Move your %1$s, %2$s, %3$s and %4$s from another booking plugin in a few clicks, without typing them again.', 'bookalia' ), $services, $staffs, $customers, $bookings ) ),
			'roles'                 => array( __( 'Roles and permissions', 'bookalia' ), __( 'Choose what each person on your team can see and do, like only their own calendar, or no money pages.', 'bookalia' ) ),
			'two_factor'            => array( __( 'Two step login', 'bookalia' ), __( 'Your team types a code from their email after their password, so a stolen password alone cannot open your admin.', 'bookalia' ) ),
			'rest_api'              => array( __( 'REST API', 'bookalia' ), __( 'Keys for your own software that open only Bookalia, not the rest of your site. Choose read only, or read and change.', 'bookalia' ) ),
			'webhooks'              => array( __( 'Webhooks', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'Send data to any web address the moment something happens, like a new, moved or cancelled %s.', 'bookalia' ), $booking ) ),
			'address_autocomplete'  => array( __( 'Address autocomplete', 'bookalia' ), __( 'Suggests the full street address from Google, with street and house number. It uses your own Google key.', 'bookalia' ) ),
			'referrals'             => array( __( 'Refer a friend', 'bookalia' ), sprintf( /* translators: %s: business word for customers. */ __( 'Each of your %s gets a share link. Their friend gets money off the first visit, and they get a reward when that visit is done.', 'bookalia' ), $customers ) ),
			'company_accounts'      => array( __( 'Company accounts', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Companies whose people book on account. One invoice per company at the end of each month lists all its %s.', 'bookalia' ), $bookings ) ),
			'loyalty'               => array( __( 'Loyalty program', 'bookalia' ), __( 'People earn points for each visit and the money they spend, then swap points for rewards. Add tiers like Silver and Gold.', 'bookalia' ) ),
			'preferences'           => array( __( 'Preference memory', 'bookalia' ), __( 'Remembers the usual extras, day and time of each person, and picks them for them next time.', 'bookalia' ) ),
			'rebooking'             => array( __( 'Rebooking predictions', 'bookalia' ), __( 'Works out when each person is due back from their own visits, and sends them a link to book', 'bookalia' ) ),
			'memberships'           => array( __( 'Memberships', 'bookalia' ), __( 'Sell monthly or yearly plans with benefits, like free visits or money off. Members pay on repeat and book with their plan.', 'bookalia' ) ),
			'events'                => array( __( 'Events and tickets', 'bookalia' ), __( 'Sell tickets to workshops and events. People get an e-ticket with a QR code, and you check them in at the door.', 'bookalia' ) ),
			'halls'                 => array( __( 'Halls and seats', 'bookalia' ), __( 'Draw a seat plan for each hall or room. People pick their own seats when they buy tickets for an event.', 'bookalia' ) ),
			'stripe'                => array( __( 'Stripe', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'Take cards, Apple Pay, Google Pay and the other ways you turn on in your Stripe account, like Klarna or iDEAL. When people pay, the %s is marked as paid.', 'bookalia' ), $booking ) ),
			'paypal'                => array( __( 'PayPal', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'People pay with PayPal, Pay Later or a card on PayPal\'s secure page, and the %s is marked as paid.', 'bookalia' ), $booking ) ),
			'square'                => array( __( 'Square', 'bookalia' ), __( 'Take card payments online on Square\'s secure page. The money lands in the same Square account you use at the desk.', 'bookalia' ) ),
			'woocommerce'           => array( __( 'WooCommerce', 'bookalia' ), __( 'Send people to your WooCommerce checkout to pay, so you can use any payment method your shop already has.', 'bookalia' ) ),
			'wechat_pay'            => array( __( 'WeChat Pay button', 'bookalia' ), __( 'Shows WeChat Pay as a button of its own at the pay step, next to your other ways to pay. It uses your own Stripe account.', 'bookalia' ) ),
			'alipay'                => array( __( 'Alipay button', 'bookalia' ), __( 'Shows Alipay as a button of its own at the pay step, next to your other ways to pay. It uses your own Stripe account.', 'bookalia' ) ),
			'authorize_net'         => array( __( 'Authorize.net', 'bookalia' ), __( 'Take card payments on Authorize.net\'s secure page. The money goes to your own Authorize.net merchant account.', 'bookalia' ) ),
			'mollie'                => array( __( 'Mollie', 'bookalia' ), __( 'Take cards, iDEAL, Bancontact and more, popular in Europe. People pay on Mollie\'s secure page when they book.', 'bookalia' ) ),
			'razorpay'              => array( __( 'Razorpay', 'bookalia' ), __( 'Take UPI, cards and netbanking, popular in India. People pay on Razorpay\'s secure page when they book.', 'bookalia' ) ),
			'paystack'              => array( __( 'Paystack', 'bookalia' ), __( 'Take cards, bank transfers and mobile money, popular in Africa. People pay on Paystack\'s secure page.', 'bookalia' ) ),
			'klarna'                => array( __( 'Klarna button', 'bookalia' ), __( 'Shows Klarna as a button of its own at the pay step, next to your other ways to pay. It uses your own Stripe account.', 'bookalia' ) ),
			'afterpay'              => array( __( 'Afterpay button', 'bookalia' ), __( 'Shows Afterpay as a button of its own at the pay step, next to your other ways to pay. It uses your own Stripe account.', 'bookalia' ) ),
			'bank_transfer'         => array( __( 'Bank or wallet transfer', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'People pay by bank, wallet or QR code using your details. You check the money arrived and mark the %s as paid.', 'bookalia' ), $booking ) ),
			'jazzcash_transfer'     => array( __( 'JazzCash wallet transfer', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'People send money to your JazzCash wallet. You check it arrived and mark the %s as paid with one tap.', 'bookalia' ), $booking ) ),
			'veem'                  => array( __( 'Veem (USD)', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'People abroad pay you in US dollars through Veem. You check the money arrived and mark the %s as paid.', 'bookalia' ), $booking ) ),
			'stripe_local'          => array( __( 'Button for local ways to pay', 'bookalia' ), __( 'Shows iDEAL, BLIK, Pix, PromptPay and other local ways as one button of its own at the pay step. It uses your own Stripe account.', 'bookalia' ) ),
			'jazzcash'              => array( __( 'JazzCash', 'bookalia' ), __( 'Take JazzCash wallet and card payments in Pakistan. People pay on the secure JazzCash page when they book.', 'bookalia' ) ),
			'easypaisa'             => array( __( 'Easypaisa', 'bookalia' ), __( 'Take Easypaisa account and card payments in Pakistan. People pay on the secure Easypaisa page when they book.', 'bookalia' ) ),
			'payfast_pk'            => array( __( 'PayFast Pakistan', 'bookalia' ), __( 'Take cards, bank accounts and wallets in Pakistan. People pay on the secure PayFast Pakistan page when they book.', 'bookalia' ) ),
			'safepay'               => array( __( 'Safepay', 'bookalia' ), __( 'Take cards and bank account payments in Pakistan. People pay on the secure Safepay page when they book.', 'bookalia' ) ),
			'mpgs'                  => array( __( 'Bank card (Mastercard Gateway)', 'bookalia' ), __( 'Take card payments through your own bank, like Meezan, UBL or Bank Alfalah, on the bank\'s secure Mastercard page.', 'bookalia' ) ),
			'cybersource'           => array( __( 'Bank card (Cybersource)', 'bookalia' ), __( 'Take card payments through your own bank, like HBL, on the secure Cybersource page when people book.', 'bookalia' ) ),
			'cashfree'              => array( __( 'Cashfree', 'bookalia' ), __( 'Take UPI, cards and netbanking in India. People pay on the secure Cashfree page when they book.', 'bookalia' ) ),
			'phonepe'               => array( __( 'PhonePe', 'bookalia' ), __( 'Take UPI, cards and netbanking in India. People pay on the secure PhonePe page when they book.', 'bookalia' ) ),
			'sslcommerz'            => array( __( 'SSLCOMMERZ', 'bookalia' ), __( 'Take bKash, Nagad, cards and bank payments in Bangladesh. People pay on the secure SSLCOMMERZ page.', 'bookalia' ) ),
			'bkash'                 => array( __( 'bKash', 'bookalia' ), __( 'Take bKash wallet payments in Bangladesh. People confirm the payment in bKash when they book.', 'bookalia' ) ),
			'xendit'                => array( __( 'Xendit', 'bookalia' ), __( 'Take cards, wallets and bank payments in Indonesia, the Philippines, Thailand, Vietnam and Malaysia on Xendit\'s secure page.', 'bookalia' ) ),
			'midtrans'              => array( __( 'Midtrans', 'bookalia' ), __( 'Take GoPay, QRIS, bank and card payments in Indonesia. People pay on the secure Midtrans page.', 'bookalia' ) ),
			'vnpay'                 => array( __( 'VNPAY', 'bookalia' ), __( 'Take bank app QR and card payments in Vietnam. People pay on the secure VNPAY page when they book.', 'bookalia' ) ),
			'momo'                  => array( __( 'MoMo', 'bookalia' ), __( 'Take MoMo wallet payments in Vietnam. People confirm the payment in the MoMo app when they book.', 'bookalia' ) ),
			'mpesa'                 => array( __( 'M-Pesa', 'bookalia' ), __( 'Take M-Pesa payments in Kenya. People get a payment prompt on their phone and type their PIN to pay.', 'bookalia' ) ),
			'pesapal'               => array( __( 'Pesapal', 'bookalia' ), __( 'Take mobile money and cards across East Africa. People pay on the secure Pesapal page when they book.', 'bookalia' ) ),
			'yoco'                  => array( __( 'Yoco', 'bookalia' ), __( 'Take cards, Apple Pay and Google Pay in South Africa. People pay on the secure Yoco page when they book.', 'bookalia' ) ),
			'ozow'                  => array( __( 'Ozow', 'bookalia' ), __( 'People in South Africa pay straight from their bank app with Ozow, with no card needed.', 'bookalia' ) ),
			'paymob'                => array( __( 'Paymob', 'bookalia' ), __( 'Take cards, wallets and Fawry in Egypt, the UAE and Saudi Arabia. People pay on the secure Paymob page.', 'bookalia' ) ),
			'iyzico'                => array( __( 'iyzico', 'bookalia' ), __( 'Take cards and iyzico wallet payments in Turkey. People pay on the secure iyzico page when they book.', 'bookalia' ) ),
			'paytr'                 => array( __( 'PayTR', 'bookalia' ), __( 'Take cards and bank transfers in Turkey. People pay on the secure PayTR page when they book.', 'bookalia' ) ),
			'liqpay'                => array( __( 'LiqPay', 'bookalia' ), __( 'Take cards, Apple Pay and Privat24 in Ukraine. People pay on the secure LiqPay page when they book.', 'bookalia' ) ),
			'wayforpay'             => array( __( 'WayForPay', 'bookalia' ), __( 'Take cards, Apple Pay and Google Pay in Ukraine. People pay on the secure WayForPay page when they book.', 'bookalia' ) ),
			'monobank'              => array( __( 'monobank', 'bookalia' ), __( 'Take cards and monobank app payments in Ukraine. People pay on the secure monobank page when they book.', 'bookalia' ) ),
			'braintree'             => array( __( 'Braintree', 'bookalia' ), __( 'Take cards and PayPal through your Braintree account. People pay on a secure form when they book.', 'bookalia' ) ),
			'mercado_pago'          => array( __( 'Mercado Pago', 'bookalia' ), __( 'Take cards and local ways to pay across Latin America. People pay on Mercado Pago\'s secure page.', 'bookalia' ) ),
			'airwallex'             => array( __( 'Airwallex', 'bookalia' ), __( 'Take cards and local ways to pay from around the world, in many currencies, on Airwallex\'s secure page.', 'bookalia' ) ),
			'barion'                => array( __( 'Barion', 'bookalia' ), __( 'Take cards and Barion wallet payments, popular in Hungary. People pay on Barion\'s secure page.', 'bookalia' ) ),
			'twocheckout'           => array( __( '2Checkout', 'bookalia' ), __( 'Take cards and PayPal from buyers around the world. People pay on the secure 2Checkout page.', 'bookalia' ) ),
			'pagseguro'             => array( __( 'PagSeguro', 'bookalia' ), __( 'Take card, Pix and boleto payments in Brazil. People pay on PagSeguro\'s secure page when they book.', 'bookalia' ) ),
			'payu'                  => array( __( 'PayU', 'bookalia' ), __( 'Take UPI, cards and netbanking in India. People pay on PayU\'s secure page when they book.', 'bookalia' ) ),
			'payfast'               => array( __( 'Payfast', 'bookalia' ), __( 'Take cards, instant EFT and more in South Africa. People pay on Payfast\'s secure page when they book.', 'bookalia' ) ),
			'paddle'                => array( __( 'Paddle', 'bookalia' ), __( 'Take payments through Paddle. Paddle sells on your behalf and works out and pays the sales tax for you.', 'bookalia' ) ),
			'worldpay'              => array( __( 'Worldpay', 'bookalia' ), __( 'Take card payments from around the world. People pay on Worldpay\'s secure page when they book.', 'bookalia' ) ),
			'skrill'                => array( __( 'Skrill', 'bookalia' ), __( 'People pay with their Skrill wallet or a card on Skrill\'s secure page when they book.', 'bookalia' ) ),
			'ecpay'                 => array( __( 'ECPay', 'bookalia' ), __( 'Take cards, ATM transfers and convenience store payments in Taiwan, on ECPay\'s secure page.', 'bookalia' ) ),
			'paymongo'              => array( __( 'PayMongo', 'bookalia' ), __( 'Take cards and GCash in the Philippines. People pay on PayMongo\'s secure page when they book.', 'bookalia' ) ),
			'flutterwave'           => array( __( 'Flutterwave', 'bookalia' ), __( 'Take cards, bank transfers and mobile money across Africa, on Flutterwave\'s secure page.', 'bookalia' ) ),
			'surecart'              => array( __( 'SureCart', 'bookalia' ), __( 'Send people to your SureCart checkout to pay, using the payment methods your SureCart store already has.', 'bookalia' ) ),
			'paypal_card'           => array( __( 'Card fields by PayPal', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'People type their card details right on your %s form, powered by PayPal. They do not need a PayPal account.', 'bookalia' ), bookalia_term( 'booking' ) ) ),
			'online_discount'       => array( __( 'Pay online discount', 'bookalia' ), __( 'Give money off when people pay online now instead of at the visit. You choose the percent.', 'bookalia' ) ),
			'tap_to_pay'            => array( __( 'Card reader at the desk', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'Take card payments in person with a Stripe Terminal reader at your desk. The %s is marked as paid straight away.', 'bookalia' ), $booking ) ),
			'google_calendar'       => array( __( 'Google Calendar', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Connect your Google Calendar. New %s show up there, and busy times in Google block those times in Bookalia.', 'bookalia' ), $bookings ) ),
			'apple_calendar'        => array( __( 'Apple Calendar', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'A private link adds your %s to the Calendar app on iPhone and Mac. It keeps itself up to date.', 'bookalia' ), $bookings ) ),
			'outlook_calendar'      => array( __( 'Outlook Calendar', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Sign in with Microsoft and new %s show in Outlook and Microsoft 365 by themselves. Changes go both ways.', 'bookalia' ), $bookings ) ),
			'staff_google_calendar' => array( __( 'Calendars for the team', 'bookalia' ), sprintf( /* translators: 1: business word for a staff member, 2: business word for bookings. */ __( 'Each %1$s links their own Google Calendar and calendar feed links. Their %2$s go to their calendar, and their busy times block only their free times.', 'bookalia' ), $staff, $bookings ) ),
			'zoom'                  => array( __( 'Zoom', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Online %s get their own Zoom meeting link. It goes in the confirmation email and the online portal.', 'bookalia' ), $bookings ) ),
			'google_meet'           => array( __( 'Google Meet', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Online %s get their own Google Meet link. It goes in the confirmation email and the online portal.', 'bookalia' ), $bookings ) ),
			'teams'                 => array( __( 'Microsoft Teams', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Online %s get their own Microsoft Teams link. It goes in the confirmation email and the online portal.', 'bookalia' ), $bookings ) ),
			'zapier'                => array( __( 'Zapier', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Send new and changed %s to Zapier, and from there to thousands of other apps, without writing code.', 'bookalia' ), $bookings ) ),
			'make'                  => array( __( 'Make', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Send new and changed %s to Make and build visual automations, like adding new people to your CRM.', 'bookalia' ), $bookings ) ),
			'n8n'                   => array( __( 'n8n', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Send new and changed %s to n8n, the automation tool you can host yourself, and run your own workflows.', 'bookalia' ), $bookings ) ),
			'mailchimp'             => array( __( 'Mailchimp', 'bookalia' ), __( 'Add people who book to your Mailchimp list with tags, so you can send them newsletters and offers.', 'bookalia' ) ),
			'omnisend'              => array( __( 'Omnisend', 'bookalia' ), __( 'Add people who book to Omnisend for email and SMS marketing, tagged by what they booked.', 'bookalia' ) ),
			'fluentcrm'             => array( __( 'FluentCRM', 'bookalia' ), __( 'Add people who book to FluentCRM, the CRM inside WordPress, with the tags and lists you choose.', 'bookalia' ) ),
			'aweber'                => array( __( 'AWeber', 'bookalia' ), __( 'Add people who book to your AWeber lists, and tag them by what they booked for later emails.', 'bookalia' ) ),
			'sms'                   => array( __( 'SMS', 'bookalia' ), __( 'Send confirmations, reminders and updates by text message, through Twilio or another SMS service you choose.', 'bookalia' ) ),
			'whatsapp'              => array( __( 'WhatsApp', 'bookalia' ), __( 'Send confirmations, reminders and updates on WhatsApp, from your own WhatsApp Business account.', 'bookalia' ) ),
			'telegram'              => array( __( 'Telegram', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'Your team gets a Telegram message the moment a %s is made, moved or cancelled.', 'bookalia' ), $booking ) ),
			'reply_confirm'         => array( __( 'Reply to confirm', 'bookalia' ), sprintf( /* translators: %s: business word for a booking. */ __( 'People reply 1 to confirm or 2 to cancel to your text or WhatsApp reminder, and the %s updates by itself.', 'bookalia' ), $booking ) ),
			'google_reviews'        => array( __( 'Google review requests', 'bookalia' ), __( 'Skips people who said no to reviews when it asks for a Google review, and shows who opened your Google page.', 'bookalia' ) ),
			'products'              => array( __( 'Products', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Sell retail products like shampoo or gear. Add them to %s or sell them at the desk, and stock counts down.', 'bookalia' ), $bookings ) ),
			'turnstile'             => array( __( 'Cloudflare Turnstile', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'Cloudflare Turnstile stops spam %s with a quiet check in the background. Real people never solve a puzzle.', 'bookalia' ), $bookings ) ),
			'conversion_tracking'   => array( __( 'Conversion tracking', 'bookalia' ), sprintf( /* translators: 1: business word for a booking, 2: business word for customers. */ __( 'Send each new %1$s to Google Analytics, Google Ads and Meta Pixel, so you see which ads bring you %2$s.', 'bookalia' ), $booking, $customers ) ),
			'google_sheets'         => array( __( 'Google Sheets', 'bookalia' ), sprintf( /* translators: 1: business word for bookings, 2: business word for customers. */ __( 'Send new and changed records, like %1$s and %2$s, to a Google Sheet you own. Each change adds or updates a row.', 'bookalia' ), $bookings, $customers ) ),
			'accounting'            => array( __( 'Xero and QuickBooks', 'bookalia' ), __( 'Send invoices, payments and refunds to your own Xero or QuickBooks Online account, with contacts matched by email.', 'bookalia' ) ),
			'support_access'        => array( __( 'Support access', 'bookalia' ), __( 'Give Bookalia support a login link that stops working by itself, so they can help you without your password.', 'bookalia' ) ),
			'campaigns'             => array( __( 'Email and SMS campaigns', 'bookalia' ), sprintf( /* translators: %s: business word for customers. */ __( 'Send emails and texts with offers and news to %s who said yes to marketing, and see who opened them.', 'bookalia' ), $customers ) ),
			'activity_log'          => array( __( 'Activity log', 'bookalia' ), sprintf( /* translators: %s: business word for bookings. */ __( 'One log for all of Bookalia, not only for %s. Filter it, download it as a CSV file and clear old rows.', 'bookalia' ), $bookings ) ),
			'automations'           => array( __( 'Win back and thank you messages', 'bookalia' ), __( 'Messages that can bring a coupon, for people who have not come for a long time, reach a visit number like 10, or come very often.', 'bookalia' ) ),
			'workflows'             => array( __( 'Workflows', 'bookalia' ), sprintf( /* translators: %s: business word for booking. */ __( 'When something happens, like a new %s, add tags, give points or call a webhook by itself. Start from ready-made workflows.', 'bookalia' ), $booking ) ),
			'classes'               => array( __( 'Classes', 'bookalia' ), __( 'Plan a timetable of sessions and courses with their own dates. People book one session, a whole course, or use a class pass.', 'bookalia' ) ),
			'courses'               => array( __( 'Courses and student portal', 'bookalia' ), __( 'Online courses with lessons, quizzes and files. Students learn in their own portal and instructors follow their progress.', 'bookalia' ) ),
		);
	}
}
