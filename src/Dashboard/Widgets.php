<?php
/**
 * Dashboard widgets that load their own numbers: the list, whether each one is ready, and its data.
 *
 * The built-in widgets are registered here. Add-ons add their own widgets with the
 * `bookalia_dashboard_widgets` filter.
 *
 * @package Bookalia
 */

namespace Bookalia\Dashboard;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Visible;
use Bookalia\Core\Plugin;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * One entry per widget:
 * - module: the module it belongs to ('' for core widgets). A module that is off holds back the
 *   widget. A widget whose module is not installed is not listed.
 * - needs:  callable(): ?array, the widget's own reason it cannot show yet (reason, label and
 *   go or href), or null. Asked before the other checks.
 * - scope:  'staff' (a user an add-on narrows sees only their own numbers) or 'business' (business wide,
 *   hidden from a user who only sees their own bookings).
 * - cap:    array( area, action ) the person needs, or empty.
 * - ready:  callable that says the feature is set up, or null.
 * - setup:  array( reason, label, go ) shown while it is not set up.
 * - data:   callable(): array, or null when the widget loads its own data.
 * - ttl:    seconds to keep the numbers (default 300).
 */
final class Widgets {

	/**
	 * Seconds the numbers are kept.
	 */
	public const TTL = 300;

	/**
	 * Every widget, after add-ons add their own.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		/**
		 * Filter the dashboard widgets that have their own data or need a feature. Add-ons add their own.
		 *
		 * @param array $widgets Widgets keyed by id.
		 */
		$all     = (array) apply_filters( 'bookalia_dashboard_widgets', FreeWidgets::all() );
		$out     = array();
		$modules = Plugin::instance()->modules();
		foreach ( $all as $id => $w ) {
			if ( ! is_array( $w ) || ! preg_match( '/^[a-z0-9_]+$/', (string) $id ) ) {
				continue;
			}
			// A widget of a module that is not installed is left out, unless it says itself what it needs.
			$module = (string) ( $w['module'] ?? '' );
			if ( '' !== $module && ! is_callable( $w['needs'] ?? null ) && ! $modules->available( $module ) ) {
				continue;
			}
			$out[ $id ] = array_merge(
				array(
					'module' => '',
					'needs'  => null,
					'scope'  => 'bookings',
					'cap'    => array(),
					'ready'  => null,
					'setup'  => array(),
					'data'   => null,
					'ttl'    => self::TTL,
				),
				$w
			);
		}
		return $out;
	}

	/**
	 * Whether each widget can show for the person now, and why not.
	 *
	 * @return array<string, array> id => array( hidden: bool, needs: array|null ).
	 */
	public static function states(): array {
		$out = array();
		foreach ( self::all() as $id => $w ) {
			// The module goes along, so the tip of the day can tell a feature is not set up yet.
			$out[ $id ] = self::state( $w ) + array( 'module' => (string) $w['module'] );
		}
		return $out;
	}

	/**
	 * One widget's state.
	 *
	 * @param array $w Widget.
	 * @return array{hidden: bool, needs: array|null}
	 */
	public static function state( array $w ): array {
		if ( ! self::may_see( $w ) ) {
			return array(
				'hidden' => true,
				'needs'  => null,
			);
		}
		return array(
			'hidden' => false,
			'needs'  => self::needs( $w ),
		);
	}

	/**
	 * Whether the person may see this widget at all (role and scope).
	 *
	 * @param array $w Widget.
	 * @return bool
	 */
	private static function may_see( array $w ): bool {
		if ( 'business' === $w['scope'] && ! Visible::everything() ) {
			return false;
		}
		$cap = (array) $w['cap'];
		if ( 2 === count( $cap ) && ! current_user_can( Capabilities::MANAGE ) && ! current_user_can( Capabilities::cap( (string) $cap[0], (string) $cap[1] ) ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Why the widget cannot be turned on yet, or null when it is ready.
	 *
	 * @param array $w Widget.
	 * @return array|null kind (off, setup, or the widget's own), reason, label, go or href.
	 */
	private static function needs( array $w ): ?array {
		if ( is_callable( $w['needs'] ) ) {
			$own = call_user_func( $w['needs'] );
			if ( is_array( $own ) && $own ) {
				return array_merge(
					array(
						'kind'   => 'own',
						'reason' => '',
						'label'  => '',
					),
					$own
				);
			}
		}
		$module = (string) $w['module'];
		if ( '' !== $module ) {
			$modules = Plugin::instance()->modules();
			$info    = $modules->get( $module );
			$name    = $info ? (string) $info['name'] : $module;
			if ( ! $modules->is_enabled( $module ) ) {
				return array(
					'kind'   => 'off',
					/* translators: %s: feature name, like Gift cards. */
					'reason' => sprintf( __( '%s is off', 'bookalia' ), $name ),
					/* translators: %s: feature name, like Gift cards. */
					'label'  => sprintf( __( 'Turn on %s', 'bookalia' ), $name ),
					'go'     => 'modules',
				);
			}
		}
		if ( is_callable( $w['ready'] ) && ! call_user_func( $w['ready'] ) ) {
			$setup = (array) $w['setup'];
			return array(
				'kind'   => 'setup',
				'reason' => (string) ( $setup['reason'] ?? __( 'Set this up first', 'bookalia' ) ),
				'label'  => (string) ( $setup['label'] ?? __( 'Set it up', 'bookalia' ) ),
				'go'     => (string) ( $setup['go'] ?? 'settings' ),
			);
		}
		return null;
	}

	/**
	 * A widget's numbers for the person, kept for a few minutes.
	 *
	 * @param string $id Widget id.
	 * @return array|WP_Error
	 */
	public static function data( string $id ) {
		$all = self::all();
		if ( ! isset( $all[ $id ] ) || ! is_callable( $all[ $id ]['data'] ) ) {
			return new WP_Error( 'bookalia_not_found', __( 'This widget was not found.', 'bookalia' ), array( 'status' => 404 ) );
		}
		$w     = $all[ $id ];
		$state = self::state( $w );
		if ( $state['hidden'] ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You cannot see this widget.', 'bookalia' ), array( 'status' => 403 ) );
		}
		if ( $state['needs'] ) {
			return new WP_Error( 'bookalia_widget_not_ready', $state['needs']['reason'], array( 'status' => 409 ) );
		}
		$key = 'bookalia_dw_' . md5( $id . '|' . Visible::condition( 'b.id' ) . '|' . wp_json_encode( Capabilities::for_js()['can'] ) . '|' . \Bookalia\I18n\Languages::current() . '|' . wp_date( 'Y-m-d-H' ) );
		$hit = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$out = self::shape( (array) call_user_func( $w['data'] ) );
		set_transient( $key, $out, max( 30, (int) $w['ttl'] ) );
		return $out;
	}

	/**
	 * Every widget answer has the same shape, so one card can draw any of them.
	 *
	 * @param array $raw What the widget gave.
	 * @return array stats, list, empty, empty_text, link, link_label, note.
	 */
	public static function shape( array $raw ): array {
		$stats = array();
		foreach ( (array) ( $raw['stats'] ?? array() ) as $s ) {
			if ( is_array( $s ) ) {
				$stats[] = array(
					'label' => (string) ( $s['label'] ?? '' ),
					'value' => (string) ( $s['value'] ?? '' ),
					'sub'   => (string) ( $s['sub'] ?? '' ),
					'tone'  => in_array( $s['tone'] ?? '', array( 'up', 'dn', 'nt', 'warn' ), true ) ? $s['tone'] : '',
				);
			}
		}
		$list = array();
		foreach ( array_slice( (array) ( $raw['list'] ?? array() ), 0, 7 ) as $row ) {
			if ( is_array( $row ) ) {
				$list[] = array(
					'title' => (string) ( $row['title'] ?? '' ),
					'sub'   => (string) ( $row['sub'] ?? '' ),
					'value' => (string) ( $row['value'] ?? '' ),
				);
			}
		}
		return array(
			'stats'      => $stats,
			'list'       => $list,
			'list_title' => (string) ( $raw['list_title'] ?? '' ),
			'empty'      => (bool) ( $raw['empty'] ?? ( ! $list && ! array_filter( array_column( $stats, 'value' ), static fn( $v ) => '' !== $v && '0' !== $v ) ) ),
			'empty_text' => (string) ( $raw['empty_text'] ?? '' ),
			'link'       => (string) ( $raw['link'] ?? '' ),
			'link_label' => (string) ( $raw['link_label'] ?? '' ),
			'note'       => (string) ( $raw['note'] ?? '' ),
		);
	}

	/**
	 * A change badge tone: up when the number grew, dn when it fell.
	 *
	 * @param int  $now           This period.
	 * @param int  $before        Last period.
	 * @param bool $lower_is_good True when a smaller number is better.
	 * @return string
	 */
	public static function tone( int $now, int $before, bool $lower_is_good = false ): string {
		if ( $now === $before ) {
			return 'nt';
		}
		return ( $now > $before ) !== $lower_is_good ? 'up' : 'dn';
	}

	/**
	 * "+3 vs last month" text.
	 *
	 * @param int $now    This period.
	 * @param int $before Last period.
	 * @return string
	 */
	public static function vs_last_month( int $now, int $before ): string {
		$d = $now - $before;
		/* translators: %s: a change like +3 or -2. */
		return sprintf( __( '%s vs last month', 'bookalia' ), ( $d > 0 ? '+' : '' ) . $d );
	}
}
