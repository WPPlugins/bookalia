<?php
/**
 * The "Share booking link" builder.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Front\Pages\Pages;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A short read of published page ids for the link builder.

/**
 * GET /share returns the pages that have a booking form and the services to pick.
 * The link itself is built in the browser on top of the address prefill the form already
 * reads (?service=) plus bk_lock=1 when the customer can not change the choices.
 * Add-ons can add staff and places through admin filters.
 */
final class ShareController extends Controller {

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/share',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'options' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'bookings', 'view' ) ),
			)
		);
	}

	/**
	 * Pages and services for the builder.
	 *
	 * @return \WP_REST_Response
	 */
	public function options() {
		return self::item_response(
			array(
				'pages'    => self::pages(),
				'services' => self::services(),
			)
		);
	}

	/**
	 * Published pages with a booking form: the Book page first, then pages with the
	 * shortcode, the block or a Bookalia Elementor widget.
	 *
	 * @return array<int, array{id: int, title: string, url: string}>
	 */
	public static function pages(): array {
		global $wpdb;
		$out  = array();
		$book = ( new Pages() )->page( 'book' );
		if ( $book ) {
			$out[ (int) $book->ID ] = (int) $book->ID;
		}
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM %i WHERE post_type = 'page' AND post_status = 'publish' AND ( post_content LIKE %s OR post_content LIKE %s ) ORDER BY post_title LIMIT 50",
				$wpdb->posts,
				'%' . $wpdb->esc_like( '[bookalia_form' ) . '%',
				'%' . $wpdb->esc_like( 'wp:bookalia/booking-form' ) . '%'
			)
		);
		$ids = array_merge(
			$ids,
			(array) $wpdb->get_col(
				$wpdb->prepare(
					"SELECT p.ID FROM %i p JOIN %i m ON m.post_id = p.ID WHERE p.post_type = 'page' AND p.post_status = 'publish' AND m.meta_key = '_elementor_data' AND m.meta_value LIKE %s LIMIT 50",
					$wpdb->posts,
					$wpdb->postmeta,
					'%' . $wpdb->esc_like( 'bookalia-booking-form' ) . '%'
				)
			)
		);
		foreach ( $ids as $id ) {
			$out[ (int) $id ] = (int) $id;
		}
		$list = array();
		foreach ( $out as $id ) {
			$url = get_permalink( $id );
			if ( $url && 'publish' === get_post_status( $id ) ) {
				$list[] = array(
					'id'    => $id,
					'title' => html_entity_decode( get_the_title( $id ), ENT_QUOTES ),
					'url'   => $url,
				);
			}
		}
		if ( \Bookalia\Options\LinkPage::get( 'on' ) ) {
			$list[] = array(
				'id'    => -1,
				'title' => sprintf( /* translators: %s: business word, like service or client. */ __( '%s link page', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				'url'   => \Bookalia\Options\LinkPage::url(),
			);
		}
		return $list;
	}

	/**
	 * Active services, by name.
	 *
	 * @return array<int, array{id: int, name: string}>
	 */
	private static function services(): array {
		global $wpdb;
		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, name FROM %i WHERE status = 'active' ORDER BY sort, name", \Bookalia\Core\Migrations\Schema::table( 'services' ) ), ARRAY_A );
		return array_map(
			static function ( array $r ): array {
				return array(
					'id'   => (int) $r['id'],
					'name' => \Bookalia\I18n\Multilingual::row( 'services', (int) $r['id'], 'name', (string) $r['name'] ),
				);
			},
			$rows
		);
	}
}
