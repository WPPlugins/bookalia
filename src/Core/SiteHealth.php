<?php
/**
 * Bookalia section in Tools > Site Health > Info.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

use Bookalia\Core\Migrations\M001CoreTables;
use Bookalia\Core\Migrations\M002Locations;
use Bookalia\Core\Migrations\Migrator;
use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the database version, each table and which modules are on.
 */
final class SiteHealth {

	/**
	 * Add the filter.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'add_section' ) );
	}

	/**
	 * Add the Bookalia section.
	 *
	 * @param array $info Site Health sections.
	 * @return array
	 */
	public static function add_section( $info ): array {
		$info   = is_array( $info ) ? $info : array();
		$yes    = __( 'Yes', 'bookalia' );
		$no     = __( 'No, missing', 'bookalia' );
		$fields = array(
			'version'    => array(
				'label' => __( 'Plugin version', 'bookalia' ),
				'value' => BOOKALIA_VERSION,
			),
			'db_version' => array(
				'label' => __( 'Database version', 'bookalia' ),
				'value' => (string) Migrator::current( Migrator::CORE ),
			),
		);

		foreach ( array_merge( array_keys( M001CoreTables::tables() ), M002Locations::new_tables() ) as $table ) {
			$fields[ 'table_' . $table ] = array(
				/* translators: %s: table name */
				'label' => sprintf( __( 'Table %s', 'bookalia' ), Schema::table( $table ) ),
				'value' => Schema::exists( $table ) ? $yes : $no,
				'debug' => Schema::exists( $table ) ? 'yes' : 'no',
			);
		}

		$registry = Plugin::instance()->modules();
		$on       = array();
		foreach ( $registry->all() as $id => $module ) {
			if ( ! $registry->is_enabled( $id ) ) {
				continue;
			}
			$on[]     = $module['name'];
			$instance = $registry->instance( $id );
			if ( ! $instance ) {
				continue;
			}
			foreach ( $instance->tables() as $table ) {
				$fields[ 'table_' . $table ] = array(
					/* translators: 1: table name, 2: module name */
					'label' => sprintf( __( 'Table %1$s (%2$s)', 'bookalia' ), Schema::table( $table ), $module['name'] ),
					'value' => Schema::exists( $table ) ? $yes : $no,
				);
			}
		}

		$fields['modules_on'] = array(
			/* translators: %d: number of modules that are on */
			'label' => sprintf( __( 'Modules on (%d)', 'bookalia' ), count( $on ) ),
			'value' => implode( ', ', $on ),
		);

		$info['bookalia'] = array(
			'label'  => __( 'Bookalia', 'bookalia' ),
			'fields' => $fields,
		);
		return $info;
	}
}
