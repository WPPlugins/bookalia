<?php
/**
 * Base for the small settings sections in Settings, More.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Each section is one settings module (bookalia_settings_{MODULE}) with its own schema.
 * The module registers itself the first time it is read, so Plugin.php needs no change.
 */
abstract class Section {

	public const MODULE = '';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	abstract public static function schema(): array;

	/**
	 * Every setting, defaults filled in.
	 *
	 * @return array
	 */
	public static function all(): array {
		$settings = Plugin::instance()->settings();
		if ( ! $settings->schema( static::MODULE ) ) {
			$settings->register( static::MODULE, static::schema() );
		}
		return $settings->all( static::MODULE );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting key.
	 * @return mixed
	 */
	public static function get( string $key ) {
		$all = static::all();
		return $all[ $key ] ?? null;
	}

	/**
	 * Extra checks on the full cleaned values. Field => message.
	 *
	 * @param array $next Values about to be saved.
	 * @return array<string, string>
	 */
	protected static function check( array $next ): array {
		unset( $next );
		return array();
	}

	/**
	 * What the REST route returns.
	 *
	 * @return array
	 */
	public static function for_rest(): array {
		return static::all();
	}

	/**
	 * Save some settings. Keys left out keep their value.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $input ): array {
		$current = static::all();
		$input   = array_intersect_key( $input, static::schema() );
		$next    = Plugin::instance()->settings()->sanitize( static::MODULE, array_merge( $current, $input ) );
		$errors  = static::check( $next );
		if ( $errors ) {
			return $errors;
		}
		Plugin::instance()->settings()->update( static::MODULE, $next );
		return array();
	}
}
