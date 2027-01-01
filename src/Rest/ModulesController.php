<?php
/**
 * REST routes for the Features page.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Calendars\GoogleCalendar;
use Bookalia\Core\Capabilities;
use Bookalia\Core\Modules\Guides;
use Bookalia\Core\Modules\Registry;
use Bookalia\Core\Plans;
use Bookalia\Core\Plugin;
use Bookalia\Payments\Gateways;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /modules lists every module with its plan; PUT /modules/{id} turns one on or off.
 *
 * A module can be turned on when its code is installed. A module without code is only a name,
 * a short text and a plan badge.
 */
final class ModulesController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/modules',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_items' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/modules/(?P<id>[a-z0-9_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
					'args'                => array(
						'on' => array(
							'type'     => 'boolean',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Every module, in groups, with its plan and whether it is on.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_items() {
		$registry = Plugin::instance()->modules();
		$groups   = array();
		foreach ( Registry::groups() as $id => $name ) {
			$groups[ $id ] = array(
				'id'    => $id,
				'name'  => $name,
				'items' => array(),
			);
		}
		$guides = Guides::all();
		foreach ( $registry->all() as $id => $module ) {
			$group                       = isset( $groups[ $module['group'] ] ) ? $module['group'] : 'booking';
			$groups[ $group ]['items'][] = self::shape( $registry, $id, $module, $guides[ $id ] ?? null );
		}
		$plans = array();
		foreach ( array_keys( Plans::config()['plans'] ) as $id ) {
			$id      = (string) $id;
			$plans[] = array(
				'id'    => $id,
				'label' => Plans::label( $id ),
			);
		}
		return self::item_response(
			array(
				'groups' => array_values( array_filter( $groups, static fn( array $g ): bool => (bool) $g['items'] ) ),
				'plans'  => $plans,
			)
		);
	}

	/**
	 * Turn a module on or off.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$registry = Plugin::instance()->modules();
		$id       = self::str( $request['id'] );
		$module   = $registry->get( $id );
		if ( ! $module ) {
			return self::not_found( __( 'We could not find this module.', 'bookalia' ) );
		}
		if ( (bool) $request['on'] ) {
			if ( ! $registry->available( $id ) ) {
				return new \WP_Error(
					'bookalia_module_missing',
					__( 'This feature is not installed.', 'bookalia' ),
					array( 'status' => 403 )
				);
			}
			$registry->enable( $id );
		} else {
			$registry->disable( $id );
		}
		return self::item_response( self::shape( $registry, $id, (array) $registry->get( $id ), Guides::all()[ Registry::resolve( $id ) ] ?? null ) );
	}

	/**
	 * Whether a feature that is connected with an account works now.
	 *
	 * @param string $id Module id.
	 * @return bool|null Null for a feature with a normal switch.
	 */
	public static function connected( string $id ): ?bool {
		if ( 'google_calendar' === $id ) {
			return ( new GoogleCalendar() )->connected();
		}
		if ( ! in_array( $id, array( 'stripe', 'paypal' ), true ) ) {
			return null;
		}
		$gateway = Gateways::get( $id );
		return $gateway && $gateway->ready();
	}

	/**
	 * One module for the app.
	 *
	 * @param Registry $registry Registry.
	 * @param string   $id       Module id.
	 * @param array    $module   Module data.
	 * @param array    $guide    Where Set up goes and the How it works guide, or null.
	 * @return array
	 */
	private static function shape( Registry $registry, string $id, array $module, ?array $guide = null ): array {
		$plan      = (string) ( $module['plan'] ?? Plans::FREE );
		$connected = self::connected( $id );
		return array(
			'id'          => $id,
			'name'        => (string) $module['name'],
			'description' => (string) $module['description'],
			'icon'        => (string) $module['icon'],
			'plan'        => $plan,
			'plan_label'  => Plans::label( $plan ),
			'free'        => Plans::FREE === $plan,
			'available'   => $registry->available( $id ),
			'on'          => null === $connected ? $registry->is_enabled( $id ) : $connected,
			// These work once they are connected on their own page, so they have no switch.
			'connect'     => null !== $connected,
			'setup'       => $guide ? $guide['setup'] : '',
			'guide'       => $guide && ( '' !== $guide['where'] || $guide['steps'] ) ? array(
				'where' => $guide['where'],
				'steps' => $guide['steps'],
				'links' => $guide['links'],
			) : null,
		);
	}
}
