<?php
/**
 * Main plugin class.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

use Bookalia\Cli\Command;
use Bookalia\Core\Migrations\Migrator;
use Bookalia\Core\Modules\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Boots Bookalia: boot() hooks every part in.
 */
final class Plugin {

	/**
	 * The one instance.
	 *
	 * @var Plugin|null
	 */
	private static ?Plugin $instance = null;

	/**
	 * Whether boot() has already run.
	 *
	 * @var bool
	 */
	private bool $booted = false;

	/**
	 * Modules registry.
	 *
	 * @var Registry|null
	 */
	private ?Registry $modules = null;

	/**
	 * Settings service.
	 *
	 * @var Settings|null
	 */
	private ?Settings $settings = null;

	/**
	 * Get the one instance.
	 *
	 * @return Plugin
	 */
	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Use instance() instead.
	 */
	private function __construct() {}

	/**
	 * The modules registry.
	 *
	 * @return Registry
	 */
	public function modules(): Registry {
		if ( null === $this->modules ) {
			$this->modules = new Registry();
		}
		return $this->modules;
	}

	/**
	 * The settings service, with the core schemas registered.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		if ( null === $this->settings ) {
			$this->settings = new Settings();
			$this->settings->register( 'general', Settings::general_schema() );
			$this->settings->register( \Bookalia\Admin\Appearance::MODULE, \Bookalia\Admin\Appearance::schema() );
			$this->settings->register( \Bookalia\Bookings\BookingRules::MODULE, \Bookalia\Bookings\BookingRules::schema() );
			$this->settings->register( \Bookalia\Payments\PaymentSettings::MODULE, \Bookalia\Payments\PaymentSettings::schema() );
			$this->settings->register( \Bookalia\AI\AiSettings::MODULE, \Bookalia\AI\AiSettings::schema() );
			$this->settings->register( \Bookalia\Front\FormSettings::MODULE, \Bookalia\Front\FormSettings::schema() );
		}
		return $this->settings;
	}

	/**
	 * Start the plugin. Safe to call more than once.
	 *
	 * @return void
	 */
	public function boot(): void {
		if ( $this->booted ) {
			return;
		}
		$this->booted = true;

		// WordPress loads Bookalia's translations itself, from translate.wordpress.org.

		Migrator::maybe_migrate( $this->modules() );
		Installer::maybe_upgrade();
		$this->modules()->boot_enabled();

		Multisite::register();
		SiteHealth::register();
		SiteCache::register();
		SpeedGuard::register();
		BotTrap::register();
		\Bookalia\Rest\Routes::register();
		\Bookalia\Locations\BusinessPlace::register();
		\Bookalia\Notifications\EmailSettings::register();
		\Bookalia\Notifications\Notifier::register();
		\Bookalia\Notifications\Alerts::register();
		\Bookalia\Notifications\DecideLinks::register();
		\Bookalia\Notifications\Gmail::register();
		\Bookalia\Notifications\MessageLog::register();
		\Bookalia\Notifications\DailySchedule::register();
		\Bookalia\Calendars\Calendars::register();
		\Bookalia\Admin\WebApp::register();
		\Bookalia\Push\Push::register();
		\Bookalia\Push\CustomerApp::register();
		\Bookalia\Customers\Privacy::register();
		\Bookalia\Customers\Role::register();
		\Bookalia\Customers\AutoAccount::register();
		\Bookalia\Payments\Checkout::register();
		\Bookalia\Bookings\BookingRules::register();
		\Bookalia\Bookings\EmailCheck::register();
		\Bookalia\Bookings\AutoComplete::register();
		\Bookalia\Customers\CustomerMerge::register();
		\Bookalia\Payments\CardPage::register();
		\Bookalia\Front\Shortcodes::register();
		\Bookalia\Front\Texts::register();
		\Bookalia\Front\Popup::register();
		\Bookalia\Front\LinkPage::register();
		\Bookalia\Front\PrivatePages::register();
		\Bookalia\Options\WebsitePrefs::register();
		\Bookalia\Options\DebugLog::register();
		\Bookalia\Support\ErrorLog::register();
		// The Bookalia language, picked in setup or Settings, General.
		\Bookalia\I18n\Language::register();
		\Bookalia\I18n\Multilingual::register();
		\Bookalia\I18n\Terms::register();
		\Bookalia\Setup\Presets::register();
		\Bookalia\Elementor\Loader::register();
		\Bookalia\Builders\Loader::register();
		\Bookalia\Admin\Menu::register();
		\Bookalia\Admin\AdminBar::register();

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			Command::register();
		}
	}
}
