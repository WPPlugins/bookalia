<?php
/**
 * Plugin Name:       Bookalia
 * Plugin URI:        https://getbookalia.com
 * Description:       Take bookings on your website. Services, your hours, customers, payments and reminders.
 * Version:           0.9.13
 * Requires at least: 6.9
 * Requires PHP:      8.1
 * Author:            Saif
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bookalia
 *
 * @package Bookalia
 */

defined( 'ABSPATH' ) || exit;

define( 'BOOKALIA_VERSION', '0.9.13' );
define( 'BOOKALIA_FILE', __FILE__ );
define( 'BOOKALIA_PATH', plugin_dir_path( __FILE__ ) );
define( 'BOOKALIA_URL', plugin_dir_url( __FILE__ ) );

if ( ! is_readable( BOOKALIA_PATH . 'vendor/autoload.php' ) ) {
	add_action(
		'admin_notices',
		static function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html__( 'Bookalia is missing files. Please install it again.', 'bookalia' )
			);
		}
	);
	return;
}

require_once BOOKALIA_PATH . 'vendor/autoload.php';
require_once BOOKALIA_PATH . 'src/functions.php';

// Action Scheduler runs reminders in the background. It loads the newest copy any plugin ships.
if ( is_readable( BOOKALIA_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php' ) ) {
	require_once BOOKALIA_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
}

register_activation_hook( __FILE__, array( \Bookalia\Core\Installer::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( \Bookalia\Core\Installer::class, 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		\Bookalia\Core\Plugin::instance()->boot();
	}
);
