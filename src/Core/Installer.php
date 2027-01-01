<?php
/**
 * Activation, deactivation and updates.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

use Bookalia\Core\Migrations\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Runs when the plugin is turned on, turned off or updated. Never deletes data.
 */
final class Installer {

	/**
	 * Runs when the plugin is activated. Network activation sets up every site in the network.
	 *
	 * @param bool $network_wide Whether it was network-activated.
	 * @return void
	 */
	public static function activate( $network_wide = false ): void {
		if ( $network_wide && is_multisite() ) {
			Multisite::activate_network();
			return;
		}
		self::install_site();
	}

	/**
	 * Make the tables, pages and settings on the current site.
	 *
	 * @return void
	 */
	public static function install_site(): void {
		Migrator::maybe_migrate( Plugin::instance()->modules() );
		self::upgrade();
		\Bookalia\Front\Pages\Pages::on_activate();

		if ( false === get_option( 'bookalia_installed_at' ) ) {
			add_option( 'bookalia_installed_at', gmdate( 'Y-m-d H:i:s' ), '', false );
		}
	}

	/**
	 * Runs on every request. Does the upgrade work once after the code version changes.
	 *
	 * @return void
	 */
	public static function maybe_upgrade(): void {
		if ( BOOKALIA_VERSION !== get_option( 'bookalia_version' ) ) {
			self::upgrade();
		}
	}

	/**
	 * Give administrators any new capabilities and save the code version.
	 *
	 * @return void
	 */
	public static function upgrade(): void {
		Capabilities::grant_to_admins();
		if ( version_compare( (string) get_option( 'bookalia_version', '0' ), '0.9.13', '<' ) ) {
			// Older versions wrote email subjects in this log.
			\Bookalia\Options\DebugLog::clear( 'emails' );
		}
		update_option( 'bookalia_version', BOOKALIA_VERSION, false );
	}

	/**
	 * Runs when the plugin is deactivated. Keeps all data.
	 *
	 * The repeating background jobs stop here. Each one is planned again by itself the next
	 * time Bookalia runs. Reminders for single bookings stay planned, so turning the plugin
	 * off and on again loses none.
	 *
	 * @param bool $network_wide Turned off for the whole network: stop them on every site.
	 * @return void
	 */
	public static function deactivate( $network_wide = false ): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		if ( $network_wide && is_multisite() ) {
			foreach ( get_sites(
				array(
					'fields' => 'ids',
					'number' => 500,
				)
			) as $site_id ) {
				switch_to_blog( (int) $site_id );
				self::deactivate();
				restore_current_blog();
			}
			return;
		}
		$hooks = array(
			\Bookalia\Customers\Privacy::CLEANUP_HOOK,
			\Bookalia\Calendars\Calendars::REFRESH_HOOK,
			\Bookalia\Notifications\Notifier::BIRTHDAY_HOOK,
			\Bookalia\Notifications\DailySchedule::HOOK,
			\Bookalia\Bookings\AutoComplete::HOOK,
		);
		foreach ( $hooks as $hook ) {
			as_unschedule_all_actions( $hook, array(), \Bookalia\Notifications\Notifier::GROUP );
		}
	}
}
