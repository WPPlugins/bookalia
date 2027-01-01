<?php
/**
 * Migration 25: removes the old custom CSS box value and moves private files into uploads/bookalia.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

use Bookalia\Files\PrivateUploads;
use Bookalia\Front\SiteLook;

defined( 'ABSPATH' ) || exit;

/**
 * The Look settings no longer take free-form CSS, so the saved CSS is deleted. Import files,
 * logs and other private files move from uploads/bookalia-private to uploads/bookalia/private.
 */
final class M025ReviewCleanup implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 25;
	}

	/**
	 * Delete the option and move the folder, once.
	 *
	 * @return void
	 */
	public function up(): void {
		delete_option( SiteLook::OLD_CSS_OPTION );
		PrivateUploads::move_old_folder();
		// Debug logs get new file names from this version on: remove the old files.
		$logs = PrivateUploads::folder( 'logs' );
		foreach ( '' !== $logs ? (array) glob( $logs . '/*.log' ) : array() as $file ) {
			if ( is_string( $file ) && is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}
}
