<?php
/**
 * Runs database migrations for the core and for modules that are on.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

use Bookalia\Core\Modules\Registry;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the database at the version the code expects.
 *
 * The core version is saved in bookalia_db_version. Each module's version is
 * saved in bookalia_module_db_versions. Migrations also run after an update,
 * because WordPress does not run the activation hook when a plugin is replaced.
 */
final class Migrator {

	public const CORE_OPTION   = 'bookalia_db_version';
	public const MODULE_OPTION = 'bookalia_module_db_versions';
	public const LOCK          = 'bookalia_migrating';
	public const CORE          = 'core';

	/**
	 * Core migrations, in any order. They run sorted by version.
	 *
	 * @return Migration[]
	 */
	public static function core_migrations(): array {
		return array( new M001CoreTables(), new M002Locations(), new M004Services(), new M005Staff(), new M006Customers(), new M007Bookings(), new M008FormFields(), new M009BookingLocale(), new M010CustomerAddressTags(), new M011AppointmentPlaces(), new M012CustomerReminders(), new M013MessageLog(), new M014CategoryParents(), new M015ServiceSchedules(), new M016CustomerProfileIp(), new M017PushSubscriptions(), new M018PushCustomers(), new M019Alerts(), new M020AiChats(), new M021CustomerAddressParts(), new M022CustomerMerges(), new M023OrangeAccent(), new M024PushBookings(), new M025ReviewCleanup() );
	}

	/**
	 * Run anything that is missing, unless another request is already doing it.
	 *
	 * @param Registry $modules The modules registry.
	 * @return bool True when migrations ran.
	 */
	public static function maybe_migrate( Registry $modules ): bool {
		if ( ! self::needs_migration( $modules ) ) {
			return false;
		}
		if ( get_transient( self::LOCK ) ) {
			return false;
		}
		set_transient( self::LOCK, 1, 5 * MINUTE_IN_SECONDS );

		try {
			self::run( self::CORE, self::core_migrations() );
			foreach ( $modules->enabled_ids() as $id ) {
				$module = $modules->instance( $id );
				if ( $module ) {
					self::run( $id, $module->migrations() );
				}
			}
		} finally {
			delete_transient( self::LOCK );
		}
		return true;
	}

	/**
	 * Whether the core or any module that is on is behind.
	 *
	 * @param Registry $modules The modules registry.
	 * @return bool
	 */
	public static function needs_migration( Registry $modules ): bool {
		if ( self::current( self::CORE ) < self::latest( self::core_migrations() ) ) {
			return true;
		}
		foreach ( $modules->enabled_ids() as $id ) {
			$module = $modules->instance( $id );
			if ( $module && self::current( $id ) < self::latest( $module->migrations() ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Run the migrations that are newer than the saved version, oldest first.
	 *
	 * The version is saved after each one, so a failure never repeats finished work.
	 *
	 * @param string      $key        "core" or a module id.
	 * @param Migration[] $migrations Migrations for that key.
	 * @return int How many ran.
	 */
	public static function run( string $key, array $migrations ): int {
		usort(
			$migrations,
			static function ( Migration $a, Migration $b ): int {
				return $a->version() <=> $b->version();
			}
		);

		$current = self::current( $key );
		$ran     = 0;
		foreach ( $migrations as $migration ) {
			if ( $migration->version() <= $current ) {
				continue;
			}
			$migration->up();
			$current = $migration->version();
			self::save( $key, $current );
			++$ran;
		}
		return $ran;
	}

	/**
	 * Saved version for the core or a module.
	 *
	 * @param string $key "core" or a module id.
	 * @return int
	 */
	public static function current( string $key ): int {
		if ( self::CORE === $key ) {
			return (int) get_option( self::CORE_OPTION, 0 );
		}
		$versions = get_option( self::MODULE_OPTION, array() );
		return is_array( $versions ) && isset( $versions[ $key ] ) ? (int) $versions[ $key ] : 0;
	}

	/**
	 * Highest version in a list of migrations.
	 *
	 * @param Migration[] $migrations Migrations.
	 * @return int
	 */
	public static function latest( array $migrations ): int {
		$latest = 0;
		foreach ( $migrations as $migration ) {
			$latest = max( $latest, $migration->version() );
		}
		return $latest;
	}

	/**
	 * Save the version for the core or a module.
	 *
	 * @param string $key     "core" or a module id.
	 * @param int    $version Version.
	 * @return void
	 */
	private static function save( string $key, int $version ): void {
		if ( self::CORE === $key ) {
			update_option( self::CORE_OPTION, $version, true );
			return;
		}
		$versions = get_option( self::MODULE_OPTION, array() );
		if ( ! is_array( $versions ) ) {
			$versions = array();
		}
		$versions[ $key ] = $version;
		update_option( self::MODULE_OPTION, $versions, true );
	}
}
