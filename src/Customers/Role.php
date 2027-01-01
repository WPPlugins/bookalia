<?php
/**
 * The WordPress role for website customers.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use WP_User;

defined( 'ABSPATH' ) || exit;

/**
 * Customers get their own role with only "read", so a website account can never do more
 * than see its own portal. Roles are saved per site, so on multisite each site gets it the
 * first time Bookalia runs there.
 */
final class Role {

	public const NAME = 'bookalia_customer';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'ensure' ), 1 );
	}

	/**
	 * Add the role when this site does not have it yet.
	 *
	 * @return void
	 */
	public static function ensure(): void {
		if ( function_exists( 'get_role' ) && ! get_role( self::NAME ) ) {
			add_role( self::NAME, self::label(), array( 'read' => true ) );
		}
	}

	/**
	 * The role name people see, like "Customer (Bookalia)".
	 *
	 * @return string
	 */
	public static function label(): string {
		/* translators: %s: customer word, like "Customer" or "Client". */
		return sprintf( __( '%s (Bookalia)', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) );
	}

	/**
	 * Whether a user only has customer rights (the customer role, or WordPress' plain subscriber
	 * for accounts made before the role existed). Only such users may be deleted with a customer.
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	public static function only_customer( WP_User $user ): bool {
		if ( CustomerAuth::is_team( $user ) ) {
			return false;
		}
		$roles = array_values( (array) $user->roles );
		return ! array_diff( $roles, array( self::NAME, 'subscriber' ) );
	}
}
