<?php
/**
 * Migration 23: sites that still have the old purple saved switch to the Bookalia orange.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

use Bookalia\Admin\Appearance;
use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The purple was the default before. A site that still has it saved never picked a colour, so
 * it gets the new orange once. Anyone who picks purple after this keeps it.
 */
final class M023OrangeAccent implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 23;
	}

	/**
	 * Swap the old default for the new one.
	 *
	 * @return void
	 */
	public function up(): void {
		$look = Plugin::instance()->settings()->all( Appearance::MODULE );
		if ( 0 === strcasecmp( (string) ( $look['accent'] ?? '' ), Appearance::OLD_ACCENT ) ) {
			Plugin::instance()->settings()->update( Appearance::MODULE, array( 'accent' => Appearance::DEFAULT_ACCENT ) );
		}
	}
}
