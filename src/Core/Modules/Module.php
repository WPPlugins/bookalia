<?php
/**
 * A module with its own code.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Modules;

use Bookalia\Core\Migrations\Migration;

defined( 'ABSPATH' ) || exit;

/**
 * Only created and booted when the module is on.
 */
interface Module {

	/**
	 * Add hooks. Called once per request while the module is on.
	 *
	 * @return void
	 */
	public function boot(): void;

	/**
	 * The module's own database migrations.
	 *
	 * @return Migration[]
	 */
	public function migrations(): array;

	/**
	 * Short names of the module's own tables, for health checks.
	 *
	 * @return string[]
	 */
	public function tables(): array;
}
