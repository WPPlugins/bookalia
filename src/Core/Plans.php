<?php
/**
 * Reads the one plan list in config/plans.php.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Which plan each module belongs to. Only read for the plan badges on the Features and
 * Upgrade pages; nothing is switched on or off from it.
 */
final class Plans {

	public const FREE = 'free';

	/**
	 * Plan used for a module that is missing from the list.
	 */
	public const FALLBACK = 'pro';

	/**
	 * The loaded list.
	 *
	 * @var array|null
	 */
	private static ?array $config = null;

	/**
	 * The full list: `plans` and `modules`.
	 *
	 * @return array{plans: array<string, array{label: string}>, modules: array<string, string>}
	 */
	public static function config(): array {
		if ( null === self::$config ) {
			$file   = dirname( __DIR__, 2 ) . '/config/plans.php';
			$config = is_readable( $file ) ? include $file : array();

			/**
			 * Filter the plan list.
			 *
			 * @param array $config Plans and modules.
			 */
			$config = (array) apply_filters( 'bookalia_plans', is_array( $config ) ? $config : array() );

			self::$config = array(
				'plans'   => (array) ( $config['plans'] ?? array() ),
				'modules' => (array) ( $config['modules'] ?? array() ),
			);
		}
		return self::$config;
	}

	/**
	 * Plan ids from smallest to biggest.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_keys( self::config()['plans'] );
	}

	/**
	 * The smallest plan that includes a module.
	 *
	 * @param string $module Module id.
	 * @return string
	 */
	public static function plan_of( string $module ): string {
		$plan = self::config()['modules'][ \Bookalia\Core\Modules\Registry::resolve( $module ) ] ?? self::FALLBACK;
		return in_array( $plan, self::ids(), true ) ? $plan : self::FALLBACK;
	}

	/**
	 * Whether a module's badge is the first plan.
	 *
	 * @param string $module Module id.
	 * @return bool
	 */
	public static function is_free( string $module ): bool {
		return self::FREE === self::plan_of( $module );
	}

	/**
	 * Name of a plan as people see it.
	 *
	 * @param string $plan Plan id.
	 * @return string
	 */
	public static function label( string $plan ): string {
		return (string) ( self::config()['plans'][ $plan ]['label'] ?? ucfirst( $plan ) );
	}

	/**
	 * Forget the loaded list (for tests).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$config = null;
	}
}
