<?php
/**
 * Runs when the plugin is deleted from the Plugins page.
 *
 * Data is only removed when the "remove all data" setting is on. On a network, every site
 * is checked on its own: a site keeps its data unless its own setting is on.
 *
 * @package Bookalia
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

if ( is_readable( __DIR__ . '/vendor/autoload.php' ) ) {
	require_once __DIR__ . '/vendor/autoload.php';
}

/**
 * Remove Bookalia's data from the current site, when its "remove all data" setting is on.
 *
 * @return void
 */
function bookalia_uninstall_site(): void {
	global $wpdb;

	$general = get_option( 'bookalia_settings_general', array() );
	$remove  = ( is_array( $general ) && ! empty( $general['remove_data'] ) )
		|| true === (bool) get_option( 'bookalia_remove_data', false );
	if ( ! $remove ) {
		return;
	}

	// Tables of the core and of every module (this site's prefix only).
	$tables = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One time clean up on uninstall.
		$wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'bookalia_' ) . '%' )
	);
	// The marks on the pages Bookalia made. The pages themselves stay.
	delete_post_meta_by_key( '_bookalia_page' );

	foreach ( $tables as $table ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- One time clean up on uninstall: Bookalia's own tables.
	}

	// Every bookalia_ option, including settings, versions and module states.
	$options = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One time clean up on uninstall.
		$wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s', $wpdb->options, $wpdb->esc_like( 'bookalia_' ) . '%' )
	);
	foreach ( $options as $option ) {
		delete_option( $option );
	}

	// Short-lived values (transients) saved in the options table.
	$transients = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One time clean up on uninstall.
		$wpdb->prepare(
			'SELECT option_name FROM %i WHERE option_name LIKE %s OR option_name LIKE %s',
			$wpdb->options,
			$wpdb->esc_like( '_transient_bookalia_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_bookalia_' ) . '%'
		)
	);
	foreach ( $transients as $transient ) {
		delete_option( $transient );
	}

	// Planned WordPress cron events of Bookalia.
	foreach ( array( 'bookalia_payment_expire', 'bookalia_network_install_batch', 'bookalia_customer_push_send', 'bookalia_push_send', 'bookalia_send_reminder' ) as $hook ) {
		wp_unschedule_hook( $hook );
	}

	// Planned background jobs of Bookalia in Action Scheduler (its tables stay: other plugins use them).
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), 'bookalia' );
	} else {
		$groups  = $wpdb->prefix . 'actionscheduler_groups';
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One time clean up on uninstall.
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $groups ) ) ) === $groups && $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions ) ) ) === $actions ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One time clean up on uninstall.
			$group_id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT group_id FROM %i WHERE slug = %s', $groups, 'bookalia' ) );
			if ( $group_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One time clean up on uninstall.
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE group_id = %d AND status = %s', $actions, $group_id, 'pending' ) );
			}
		}
	}

	// Bookalia's private files in the uploads folder (import files, logs).
	$uploads = wp_upload_dir( null, false );
	if ( empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		global $wp_filesystem;
		if ( WP_Filesystem() && $wp_filesystem ) {
			foreach ( array( 'bookalia', 'bookalia-private' ) as $folder ) {
				$path = trailingslashit( (string) $uploads['basedir'] ) . $folder;
				if ( $wp_filesystem->is_dir( $path ) ) {
					$wp_filesystem->delete( $path, true );
				}
			}
		}
	}

	// Each person's own settings for this site. On a network, other sites than the main one
	// use keys with the site's prefix (see Bookalia\Core\Multisite::user_key).
	$site_prefix = ( is_multisite() && ! is_main_site() ) ? $wpdb->get_blog_prefix() : '';
	foreach ( array( 'bookalia_dashboard_layout', 'bookalia_alerts_seen', 'bookalia_export_fields', 'bookalia_alerts_shown', 'bookalia_alerts_muted' ) as $key ) {
		delete_metadata( 'user', 0, $site_prefix . $key, '', true );
	}
	if ( '' === $site_prefix ) {
		foreach ( array( 'bookalia_push_quiet', 'bookalia_email_proved', 'bookalia_account_mail_sent', 'bookalia_setpw_until', 'bookalia_auto_made', 'bookalia_password_set', 'bookalia_my_look', 'bookalia_dashboard_tips', 'bookalia_no_daily_schedule' ) as $key ) {
			delete_metadata( 'user', 0, $key, '', true );
		}
	}

	// Capabilities on every role of this site.
	if ( class_exists( '\Bookalia\Core\Capabilities' ) ) {
		\Bookalia\Core\Capabilities::remove_all();
	}
	// Bookalia's customer role: its people keep their WordPress accounts, as Subscribers.
	if ( get_role( 'bookalia_customer' ) ) {
		foreach ( get_users(
			array(
				'role'   => 'bookalia_customer',
				'fields' => 'ID',
				'number' => -1,
			)
		) as $user_id ) {
			$user = get_userdata( (int) $user_id );
			if ( $user ) {
				// Roles from other plugins stay.
				$user->remove_role( 'bookalia_customer' );
				if ( ! $user->roles ) {
					$user->set_role( 'subscriber' );
				}
			}
		}
		remove_role( 'bookalia_customer' );
	}
}

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	) as $bookalia_site_id ) {
		switch_to_blog( (int) $bookalia_site_id );
		bookalia_uninstall_site();
		restore_current_blog();
	}
} else {
	bookalia_uninstall_site();
}
