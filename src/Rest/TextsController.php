<?php
/**
 * REST routes for Customize, Texts and the website look.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Front\FormSettings;
use Bookalia\Front\SiteLook;
use Bookalia\Front\Texts;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET and PUT /settings/texts, GET and PUT /settings/site-look, POST /settings/site-look/preview.
 */
final class TextsController extends Controller {

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings/texts',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_texts' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_texts' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/site-look',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_look' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_look' ),
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/settings/site-look/preview',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'preview' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ),
			)
		);
	}

	/**
	 * Every text, grouped by place, with its default and the owner's text.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_texts() {
		$overrides = Texts::overrides();
		$labels    = Texts::groups();
		$groups    = array();
		foreach ( Texts::registry() as $group => $items ) {
			$rows = array();
			foreach ( $items as $key => $default ) {
				$rows[] = array(
					'key'     => $key,
					'label'   => 'steps' === $group ? self::step_label( $key ) : $default,
					'default' => $default,
					'value'   => $overrides[ $key ] ?? '',
				);
			}
			$groups[] = array(
				'key'   => $group,
				'label' => $labels[ $group ] ?? ucfirst( str_replace( '_', ' ', $group ) ),
				'items' => $rows,
			);
		}
		$order = array_flip( array_keys( $labels ) );
		usort(
			$groups,
			static function ( $a, $b ) use ( $order ) {
				return ( $order[ $a['key'] ] ?? 999 ) <=> ( $order[ $b['key'] ] ?? 999 );
			}
		);
		return self::item_response( array( 'groups' => $groups ) );
	}

	/**
	 * A name for a step side text, like "Date and time: help line".
	 *
	 * @param string $key Key like steps.time.help.
	 * @return string
	 */
	public static function step_label( string $key ): string {
		$parts = explode( '.', $key );
		$names = FormSettings::step_list() + array( 'pay' => __( 'How to pay', 'bookalia' ) );
		$step  = (string) ( $names[ $parts[1] ?? '' ] ?? ucfirst( (string) ( $parts[1] ?? '' ) ) );
		$what  = array(
			'title' => __( 'title', 'bookalia' ),
			'desc'  => __( 'description', 'bookalia' ),
			'help'  => __( 'help line', 'bookalia' ),
		);
		/* translators: 1: step name, 2: title, description or help line. */
		return sprintf( __( '%1$s: %2$s', 'bookalia' ), $step, $what[ $parts[2] ?? '' ] ?? '' );
	}

	/**
	 * Save texts: { texts: { key: text } }. An empty text goes back to the default.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_texts( WP_REST_Request $request ) {
		$texts = $request->get_param( 'texts' );
		if ( ! is_array( $texts ) ) {
			return self::invalid( array( 'texts' => __( 'Send the texts to save.', 'bookalia' ) ) );
		}
		Texts::save( $texts );
		return $this->get_texts();
	}

	/**
	 * The website look.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_look() {
		return self::item_response( SiteLook::for_admin() );
	}

	/**
	 * Save the look.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function update_look( WP_REST_Request $request ) {
		$values = (array) $request->get_json_params();
		$look   = array_intersect_key( $values, SiteLook::defaults() );
		if ( $look ) {
			SiteLook::save( $look );
		}
		return $this->get_look();
	}

	/**
	 * The CSS for a look that is not saved yet, for the live preview.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function preview( WP_REST_Request $request ) {
		$values = (array) $request->get_json_params();
		$css    = SiteLook::css( array_merge( SiteLook::get(), array_intersect_key( $values, SiteLook::defaults() ) ) );
		$look   = SiteLook::clean( array_merge( SiteLook::get(), $values ) );
		return self::item_response(
			array(
				'css'      => SiteLook::shield( $css ),
				'bg'       => 'custom' === $look['mode'] ? (string) $look['background'] : '',
				'portalBg' => SiteLook::portal_bg( $look ),
			)
		);
	}
}
