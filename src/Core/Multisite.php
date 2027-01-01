<?php
/**
 * WordPress Multisite support.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Each site in a network is its own Bookalia: own tables (the site's table prefix), own
 * options, own scheduled jobs. Nothing is saved network-wide.
 *
 * - Network activation sets up every site, in batches. Big networks finish in the background.
 * - A new site is set up when Bookalia is network-active.
 * - A deleted site's Bookalia tables are dropped with the site.
 * - Any site that was missed sets itself up on its first page load.
 */
final class Multisite {

	/**
	 * Sites set up in one go. More than this are done in the background.
	 */
	public const BATCH = 50;

	/**
	 * Background hook that sets up the next batch of sites.
	 */
	public const BATCH_HOOK = 'bookalia_network_install_batch';

	/**
	 * Hook the network events. Safe to call on single sites (it does nothing there).
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::BATCH_HOOK, array( self::class, 'install_batch' ) );
		add_action( 'switch_blog', array( self::class, 'on_switch' ), 10, 2 );
		if ( ! is_multisite() ) {
			return;
		}
		// After WordPress has made the new site's own tables.
		add_action( 'wp_initialize_site', array( self::class, 'on_new_site' ), 200 );
		// WordPress drops these together with its own tables when a site is deleted.
		add_filter( 'wpmu_drop_tables', array( self::class, 'drop_tables' ), 10, 2 );

		// On init, so pages can be made.
		add_action( 'init', array( self::class, 'maybe_set_up_site' ), 20 );
	}

	/**
	 * Whether Bookalia is network-active.
	 *
	 * @return bool
	 */
	public static function network_active(): bool {
		if ( ! is_multisite() ) {
			return false;
		}
		$active = (array) get_site_option( 'active_sitewide_plugins', array() );
		return isset( $active[ plugin_basename( BOOKALIA_FILE ) ] );
	}

	/**
	 * Network activation: set up the first batch now and the rest in the background.
	 *
	 * @return void
	 */
	public static function activate_network(): void {
		self::install_batch( 0 );
	}

	/**
	 * Set up one batch of sites, then queue the next batch if there are more.
	 *
	 * @param int $offset Sites to skip.
	 * @return int How many sites were set up.
	 */
	public static function install_batch( $offset = 0 ): int {
		if ( ! is_multisite() ) {
			return 0;
		}
		$offset = max( 0, (int) $offset );
		$ids    = self::site_ids( self::BATCH, $offset );
		foreach ( $ids as $id ) {
			self::install_on( $id );
		}
		if ( count( $ids ) === self::BATCH ) {
			self::queue_batch( $offset + self::BATCH );
		}
		return count( $ids );
	}

	/**
	 * A new site was made: set it up when Bookalia is network-active.
	 *
	 * @param \WP_Site $site New site.
	 * @return void
	 */
	public static function on_new_site( $site ): void {
		if ( $site instanceof \WP_Site && self::network_active() ) {
			self::install_on( (int) $site->blog_id );
		}
	}

	/**
	 * Add the deleted site's Bookalia tables (core and every module) to WordPress' drop list.
	 * Its options, transients and scheduled jobs live in its own options table, which
	 * WordPress drops too.
	 *
	 * @param string[] $tables  Tables WordPress will drop.
	 * @param int      $site_id Site being deleted.
	 * @return string[]
	 */
	public static function drop_tables( $tables, $site_id = 0 ): array {
		$tables = (array) $tables;
		if ( (int) $site_id < 1 ) {
			return $tables;
		}
		return array_values( array_unique( array_merge( $tables, self::site_tables( (int) $site_id ) ) ) );
	}

	/**
	 * Every Bookalia table of one site. The name is the site's prefix plus "bookalia_", which is
	 * how the migrations (Schema::table) name every core and module table.
	 *
	 * @param int $site_id Site id.
	 * @return string[]
	 */
	public static function site_tables( int $site_id ): array {
		global $wpdb;
		$like = $wpdb->esc_like( $wpdb->get_blog_prefix( $site_id ) . 'bookalia_' ) . '%';
		return array_map( 'strval', (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only runs when a site is deleted.
	}

	/**
	 * A site that was missed (for example a big network still working through its batches)
	 * sets itself up on its first page load.
	 *
	 * @return void
	 */
	public static function maybe_set_up_site(): void {
		if ( false === get_option( 'bookalia_installed_at' ) && self::network_active() ) {
			Installer::install_site();
		}
	}

	/**
	 * Clear per-request caches when code switches to another site, so one site's data is never
	 * used on another. Add-ons can clear their own caches on the same action.
	 *
	 * @param int $new_id New site id.
	 * @param int $old_id Old site id.
	 * @return void
	 */
	public static function on_switch( $new_id, $old_id ): void {
		if ( (int) $new_id === (int) $old_id ) {
			return;
		}
		\Bookalia\Bookings\FormFields::forget_order();
		\Bookalia\Builders\Catalog::reset();

		/**
		 * Fires after WordPress switched to another site in a network.
		 *
		 * @param int $new_id New site id.
		 * @param int $old_id Old site id.
		 */
		do_action( 'bookalia_site_switched', (int) $new_id, (int) $old_id );
	}

	/**
	 * User meta key for things that belong to one site (a Dashboard layout, the last alert
	 * seen). Users are shared by every site in a network, so on other sites than the main one
	 * the key gets the site's table prefix. Single sites and the main site keep the plain key.
	 *
	 * @param string $key Plain key.
	 * @return string
	 */
	public static function user_key( string $key ): string {
		if ( ! is_multisite() || is_main_site() ) {
			return $key;
		}
		global $wpdb;
		return $wpdb->get_blog_prefix() . $key;
	}

	/**
	 * Run the installer on one site.
	 *
	 * @param int $site_id Site id.
	 * @return void
	 */
	public static function install_on( int $site_id ): void {
		$switched = get_current_blog_id() !== $site_id;
		if ( $switched ) {
			switch_to_blog( $site_id );
		}
		try {
			Installer::install_site();
		} finally {
			if ( $switched ) {
				restore_current_blog();
			}
		}
	}

	/**
	 * Site ids in the network, oldest first.
	 *
	 * @param int $number How many (0 for all).
	 * @param int $offset Sites to skip.
	 * @return int[]
	 */
	public static function site_ids( int $number = 0, int $offset = 0 ): array {
		return array_map(
			'intval',
			get_sites(
				array(
					'fields'                 => 'ids',
					'number'                 => $number,
					'offset'                 => $offset,
					'orderby'                => 'id',
					'order'                  => 'ASC',
					'update_site_meta_cache' => false,
				)
			)
		);
	}

	/**
	 * Queue the next batch: Action Scheduler when it is ready, else WordPress cron.
	 *
	 * @param int $offset Sites to skip.
	 * @return void
	 */
	private static function queue_batch( int $offset ): void {
		if ( function_exists( 'as_enqueue_async_action' ) && did_action( 'action_scheduler_init' ) ) {
			as_enqueue_async_action( self::BATCH_HOOK, array( $offset ), 'bookalia' );
			return;
		}
		wp_schedule_single_event( time(), self::BATCH_HOOK, array( $offset ) );
	}
}
