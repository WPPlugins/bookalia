<?php
/**
 * WP-CLI commands.
 *
 * @package Bookalia
 */

namespace Bookalia\Cli;

use Bookalia\Core\Plugin;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * Turn Bookalia modules on and off.
 */
final class Command {

	/**
	 * Register the commands. Only called when WP-CLI runs.
	 *
	 * @return void
	 */
	public static function register(): void {
		WP_CLI::add_command( 'bookalia module', self::class );
	}

	/**
	 * List every module and whether it is on.
	 *
	 * ## EXAMPLES
	 *
	 *     wp bookalia module list
	 *
	 * @subcommand list
	 *
	 * @return void
	 */
	public function list_(): void {
		$registry = Plugin::instance()->modules();
		$rows     = array();
		foreach ( $registry->all() as $id => $module ) {
			$rows[] = array(
				'id'    => $id,
				'name'  => $module['name'],
				'group' => $module['group'],
				'plan'  => $module['plan'],
				'on'    => $registry->is_enabled( $id ) ? 'yes' : 'no',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'name', 'group', 'plan', 'on' ) );
	}

	/**
	 * Turn a module on. Makes its tables if they are missing.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Module id, as shown by "wp bookalia module list".
	 *
	 * @param array $args Positional arguments.
	 * @return void
	 */
	public function enable( array $args ): void {
		$id       = (string) ( $args[0] ?? '' );
		$registry = Plugin::instance()->modules();
		$module   = $registry->get( $id );
		if ( null === $module ) {
			WP_CLI::error( sprintf( 'There is no module called "%s".', $id ) );
		}
		if ( ! $registry->enable( $id ) ) {
			WP_CLI::error( sprintf( 'Module "%s" is not installed.', $id ) );
		}
		WP_CLI::success( sprintf( 'Module "%s" is on.', $id ) );
	}

	/**
	 * Turn a module off. Its data is kept.
	 *
	 * ## OPTIONS
	 *
	 * <id>
	 * : Module id, as shown by "wp bookalia module list".
	 *
	 * @param array $args Positional arguments.
	 * @return void
	 */
	public function disable( array $args ): void {
		$id = (string) ( $args[0] ?? '' );
		if ( ! Plugin::instance()->modules()->disable( $id ) ) {
			WP_CLI::error( sprintf( 'There is no module called "%s".', $id ) );
		}
		WP_CLI::success( sprintf( 'Module "%s" is off. Its data is kept.', $id ) );
	}
}
