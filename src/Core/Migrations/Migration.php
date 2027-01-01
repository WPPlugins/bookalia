<?php
/**
 * One database change with a version number.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * A migration runs once, in version order.
 */
interface Migration {

	/**
	 * The version this migration brings the database to. Starts at 1.
	 *
	 * @return int
	 */
	public function version(): int;

	/**
	 * Apply the change.
	 *
	 * @return void
	 */
	public function up(): void;
}
