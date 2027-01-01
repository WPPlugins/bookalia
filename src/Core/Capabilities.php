<?php
/**
 * Bookalia capabilities.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * One capability for full access, plus View, Add, Edit and Delete for each
 * area of the admin. Add-ons add the areas of their own screens (areas()).
 */
final class Capabilities {

	public const MANAGE = 'bookalia_manage';

	/**
	 * The areas of Bookalia's own screens.
	 */
	public const AREAS = array( 'dashboard', 'calendar', 'bookings', 'customers', 'services', 'staff', 'payments', 'invoices', 'settings' );

	public const ACTIONS = array( 'view', 'add', 'edit', 'delete' );

	/**
	 * Every area: Bookalia's own, plus the areas add-ons add for their screens.
	 *
	 * @return string[]
	 */
	public static function areas(): array {
		/**
		 * Filter the areas that have View, Add, Edit and Delete capabilities. Add-ons add the
		 * areas of their own screens here.
		 *
		 * @param string[] $areas Area keys, lowercase letters and underscores.
		 */
		$areas = (array) apply_filters( 'bookalia_capability_areas', self::AREAS );
		return array_values( array_unique( array_filter( $areas, static fn( $area ): bool => is_string( $area ) && 1 === preg_match( '/^[a-z][a-z0-9_]*$/', $area ) ) ) );
	}

	/**
	 * Capability name for an area and action.
	 *
	 * @param string $area   One of areas().
	 * @param string $action One of ACTIONS.
	 * @return string
	 */
	public static function cap( string $area, string $action ): string {
		return 'bookalia_' . $area . '_' . $action;
	}

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( ! has_filter( 'user_has_cap', array( self::class, 'owner_caps' ) ) ) {
			add_filter( 'user_has_cap', array( self::class, 'owner_caps' ), 10, 2 );
		}
	}

	/**
	 * Full access (bookalia_manage) includes every area capability, so
	 * current_user_can( Capabilities::cap( $area, $action ) ) is the one check a route needs.
	 * Only adds area capabilities to people who already have full access.
	 *
	 * @param array $allcaps The person's capabilities.
	 * @param array $caps    Capabilities being checked.
	 * @return array
	 */
	public static function owner_caps( $allcaps, $caps ) {
		if ( ! is_array( $allcaps ) || empty( $allcaps[ self::MANAGE ] ) || ! is_array( $caps ) ) {
			return $allcaps;
		}
		foreach ( $caps as $cap ) {
			if ( is_string( $cap ) && empty( $allcaps[ $cap ] ) && self::is_area_cap( $cap ) ) {
				$allcaps[ $cap ] = true;
			}
		}
		return $allcaps;
	}

	/**
	 * Whether this is one of the area capabilities, like bookalia_bookings_edit.
	 *
	 * @param string $cap Capability.
	 * @return bool
	 */
	public static function is_area_cap( string $cap ): bool {
		if ( 0 !== strpos( $cap, 'bookalia_' ) ) {
			return false;
		}
		foreach ( self::ACTIONS as $action ) {
			$suffix = '_' . $action;
			if ( substr( $cap, -strlen( $suffix ) ) === $suffix ) {
				return in_array( substr( $cap, 9, -strlen( $suffix ) ), self::areas(), true );
			}
		}
		return false;
	}

	/**
	 * Every Bookalia capability.
	 *
	 * @return string[]
	 */
	public static function all(): array {
		$caps = array( self::MANAGE, \Bookalia\Export\Datasets::CAP );
		foreach ( self::areas() as $area ) {
			foreach ( self::ACTIONS as $action ) {
				$caps[] = self::cap( $area, $action );
			}
		}
		return $caps;
	}

	/**
	 * The menu capability: full access, or Dashboard view for a user whose role lets them in.
	 *
	 * @return string
	 */
	public static function panel_cap(): string {
		$cap = current_user_can( self::MANAGE ) ? self::MANAGE : self::cap( 'dashboard', 'view' );
		if ( self::MANAGE === $cap || current_user_can( $cap ) ) {
			return $cap;
		}
		/**
		 * Filters the capability that opens the Bookalia admin page for a user without
		 * Dashboard access. An add-on can let such a user in. They still see only the
		 * screens their capabilities allow.
		 *
		 * @param string $cap Capability.
		 */
		return (string) apply_filters( 'bookalia_panel_cap', $cap );
	}

	/**
	 * What the current person can do, for the admin app: area => allowed actions.
	 *
	 * @return array{admin: bool, can: array<string, string[]>, own: bool}
	 */
	public static function for_js(): array {
		$admin = current_user_can( self::MANAGE );
		$can   = array();
		foreach ( self::areas() as $area ) {
			foreach ( self::ACTIONS as $action ) {
				if ( $admin || current_user_can( self::cap( $area, $action ) ) ) {
					$can[ $area ][] = $action;
				}
			}
		}
		$access = array(
			'admin'  => $admin,
			'can'    => $can,
			// May use the Download buttons: administrators, and anyone an add-on allows.
			'export' => \Bookalia\Export\Datasets::can_export(),
		);
		/**
		 * What the admin app knows about the current user's rights. Add-ons can add their own keys.
		 *
		 * @param array $access admin, can and export.
		 */
		return (array) apply_filters( 'bookalia_admin_access', $access );
	}

	/**
	 * Whether the current user may choose who gets booking details, like the addresses that
	 * emails go to. Those emails hold customer details and links that change bookings, so it
	 * needs the rights to see customers and invoices and to see and edit bookings, for all bookings
	 * and not only their own.
	 *
	 * @return bool
	 */
	public static function can_share_bookings(): bool {
		return current_user_can( self::cap( 'bookings', 'edit' ) )
			&& current_user_can( self::cap( 'bookings', 'view' ) )
			&& current_user_can( self::cap( 'invoices', 'view' ) )
			&& current_user_can( self::cap( 'customers', 'view' ) )
			&& Visible::everything();
	}

	/**
	 * Whether the current user may choose where payments go: needs the right to edit payments,
	 * for all bookings and not only their own.
	 *
	 * @return bool
	 */
	public static function can_set_up_payments(): bool {
		return current_user_can( self::cap( 'settings', 'edit' ) )
			&& current_user_can( self::cap( 'payments', 'edit' ) )
			&& Visible::everything();
	}

	/**
	 * Give administrators every capability they do not have yet.
	 *
	 * @return void
	 */
	public static function grant_to_admins(): void {
		$role = get_role( 'administrator' );
		if ( ! $role ) {
			return;
		}
		foreach ( self::all() as $cap ) {
			if ( ! $role->has_cap( $cap ) ) {
				$role->add_cap( $cap );
			}
		}
	}

	/**
	 * Remove every Bookalia capability from every role.
	 *
	 * @return void
	 */
	public static function remove_all(): void {
		foreach ( wp_roles()->role_objects as $role ) {
			foreach ( self::all() as $cap ) {
				$role->remove_cap( $cap );
			}
		}
	}
}
