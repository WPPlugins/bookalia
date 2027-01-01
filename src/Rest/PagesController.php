<?php
/**
 * REST routes for the Website pages screen.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\Front\Pages\Pages;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * GET /pages, POST /pages/missing, POST /pages/{key} and POST /pages/{key}/use.
 * The pages are part of the website setup, so they use the Settings area.
 */
final class PagesController extends Controller {

	/**
	 * Most pages offered in "Use this page".
	 */
	public const MAX_CHOICES = 200;

	/**
	 * Pages service.
	 *
	 * @var Pages
	 */
	private Pages $pages;

	/**
	 * Set up the controller.
	 *
	 * @param Pages|null $pages Pages service. Leave out for the default.
	 */
	public function __construct( ?Pages $pages = null ) {
		$this->pages = $pages ? $pages : new Pages();
	}

	/**
	 * Register the routes. Making pages publishes them, so WordPress' own right to publish
	 * pages is needed too.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		$key = array(
			'key' => array(
				'type' => 'string',
				'enum' => array_keys( Pages::definitions() ),
			),
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'list_items' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'view' ) ),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages/missing',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_missing' ),
				'permission_callback' => fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && $this->pages->may_make(),
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages/(?P<key>[a-z-]+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_item' ),
				'permission_callback' => fn( WP_REST_Request $request ) => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && $this->pages->may_make( array( self::str( $request['key'] ) ) ),
				'args'                => $key,
			)
		);

		register_rest_route(
			self::NAMESPACE,
			'/pages/(?P<key>[a-z-]+)/use',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'use_page' ),
				'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && current_user_can( 'edit_pages' ),
				'args'                => $key + array(
					'page_id' => array(
						'type'     => 'integer',
						'required' => true,
						'minimum'  => 1,
					),
				),
			)
		);
	}

	/**
	 * The website pages, the pages people can pick instead, and whether Elementor is on.
	 *
	 * @return \WP_REST_Response
	 */
	public function list_items() {
		return self::item_response( $this->payload() );
	}

	/**
	 * "Create missing pages".
	 *
	 * @return \WP_REST_Response
	 */
	public function create_missing() {
		$made = $this->pages->create_missing();
		return self::item_response( $this->payload( array( 'made' => $made ) ) );
	}

	/**
	 * "Create it" for one page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function create_item( WP_REST_Request $request ) {
		$key = self::str( $request['key'] );
		if ( ! $this->pages->recreate( $key ) ) {
			return new WP_Error( 'bookalia_page_not_made', __( 'We could not make this page. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return self::item_response( $this->payload( array( 'made' => array( $key ) ) ) );
	}

	/**
	 * "Use this page": link another page. The page itself is not changed.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|WP_Error
	 */
	public function use_page( WP_REST_Request $request ) {
		$page = get_post( (int) $request['page_id'] );
		if ( $page && ! current_user_can( 'edit_post', $page->ID ) ) {
			return new WP_Error( 'bookalia_forbidden', __( 'You do not have permission to change this', 'bookalia' ), array( 'status' => 403 ) );
		}
		$done = $this->pages->assign( self::str( $request['key'] ), (int) $request['page_id'] );
		if ( is_wp_error( $done ) ) {
			return $done;
		}
		return self::item_response( $this->payload() );
	}

	/**
	 * Rows with links, the page choices and the Elementor flag.
	 *
	 * @param array $extra More keys to add.
	 * @return array
	 */
	private function payload( array $extra = array() ): array {
		$elementor = self::elementor_active();
		$rows      = array();
		foreach ( $this->pages->rows() as $row ) {
			$id                 = (int) $row['page_id'];
			$row['edit_url']    = $id ? (string) get_edit_post_link( $id, 'raw' ) : '';
			$row['builder_url'] = $id && $elementor ? add_query_arg(
				array(
					'post'   => $id,
					'action' => 'elementor',
				),
				admin_url( 'post.php' )
			) : '';
			$rows[]             = $row;
		}

		return array_merge(
			array(
				'items'     => $rows,
				'missing'   => count( wp_list_filter( $rows, array( 'status' => Pages::STATUS_MISSING ) ) ),
				'choices'   => self::choices(),
				'elementor' => $elementor,
				'builders'  => \Bookalia\Builders\Help::lines(),
			),
			$extra
		);
	}

	/**
	 * Pages people can pick for "Use this page", sorted by title.
	 *
	 * @return array<int, array{id: int, title: string, status: string}>
	 */
	private static function choices(): array {
		// Only pages this person may edit.
		if ( ! current_user_can( 'edit_pages' ) ) {
			return array();
		}
		$posts = get_posts(
			array(
				'post_type'        => 'page',
				'post_status'      => array( 'publish', 'draft', 'private' ),
				'posts_per_page'   => self::MAX_CHOICES,
				'orderby'          => 'title',
				'order'            => 'ASC',
				'suppress_filters' => false,
			)
		);

		$out = array();
		foreach ( $posts as $post ) {
			if ( $post instanceof WP_Post && current_user_can( 'edit_post', $post->ID ) ) {
				$title = '' !== $post->post_title ? $post->post_title : __( '(no title)', 'bookalia' );
				$out[] = array(
					'id'     => (int) $post->ID,
					'title'  => wp_specialchars_decode( $title, ENT_QUOTES ),
					'status' => (string) $post->post_status,
				);
			}
		}
		return $out;
	}

	/**
	 * Whether Elementor is active on this site.
	 *
	 * @return bool
	 */
	public static function elementor_active(): bool {
		return did_action( 'elementor/loaded' ) > 0 || defined( 'ELEMENTOR_VERSION' );
	}
}
