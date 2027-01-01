<?php
/**
 * The website pages Bookalia makes on install.
 *
 * @package Bookalia
 */

namespace Bookalia\Front\Pages;

use Bookalia\Core\Plugin;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the website pages, tracks them by ID and reports their status.
 * Never edits a page the user made.
 */
final class Pages {

	public const STATUS_PUBLISHED = 'published';
	public const STATUS_DRAFT     = 'draft';
	public const STATUS_MISSING   = 'missing';

	/**
	 * Post meta that marks a page made by Bookalia. The value is the page key.
	 */
	public const META_KEY = '_bookalia_page';

	/**
	 * Page map.
	 *
	 * @var PageMap
	 */
	private PageMap $map;

	/**
	 * Set up.
	 *
	 * @param PageMap|null $map Page map, for tests.
	 */
	public function __construct( ?PageMap $map = null ) {
		$this->map = $map ?? new PageMap();
	}

	/**
	 * Runs on activation when the "create pages on activation" setting is on.
	 *
	 * @return void
	 */
	public static function on_activate(): void {
		if ( Plugin::instance()->settings()->get( 'general', 'create_pages' ) ) {
			( new self() )->install();
		}
	}

	/**
	 * The website pages: key => title, slug, shortcode tag and widget name: the nine
	 * built-in pages. Add-ons can add a page with the bookalia_pages filter when their feature is built.
	 *
	 * @return array<string, array{title: string, slug: string, shortcode: string, widget: string}>
	 */
	public static function definitions(): array {
		$pages = array(
			'book'              => array( __( 'Book an appointment', 'bookalia' ), 'bookalia_form', sprintf( /* translators: %s: business word, like service or client. */ __( '%s form', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ) ),
			'booking-confirmed' => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s confirmed', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), 'bookalia_confirmation', sprintf( /* translators: %s: business word, like service or client. */ __( '%s confirmation', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ) ),
			'reschedule'        => array( __( 'Reschedule', 'bookalia' ), 'bookalia_reschedule', __( 'Reschedule', 'bookalia' ) ),
			'cancel-booking'    => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Cancel %s', 'bookalia' ), bookalia_term( 'booking' ) ), 'bookalia_cancel', sprintf( /* translators: %s: business word, like service or client. */ __( 'Cancel %s', 'bookalia' ), bookalia_term( 'booking' ) ) ),
			'my-account'        => array( __( 'My account', 'bookalia' ), 'bookalia_portal', sprintf( /* translators: %s: business word, like service or client. */ __( '%s portal', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) ) ),
			'login'             => array( __( 'Log in', 'bookalia' ), 'bookalia_login', __( 'Login', 'bookalia' ) ),
			'register'          => array( __( 'Register', 'bookalia' ), 'bookalia_register', __( 'Register', 'bookalia' ) ),
			'reset-password'    => array( __( 'Reset password', 'bookalia' ), 'bookalia_reset_password', __( 'Reset password', 'bookalia' ) ),
			'services'          => array( bookalia_term( 'service', 'plural', true ), 'bookalia_services', sprintf( /* translators: %s: business word, like service or client. */ __( '%s grid', 'bookalia' ), bookalia_term( 'service', 'plural', true ) ) ),
		);

		/**
		 * Filter the website pages.
		 *
		 * @param array $pages Key => array( title, shortcode tag, widget name ).
		 */
		$pages = (array) apply_filters( 'bookalia_pages', $pages );

		$out = array();
		foreach ( $pages as $key => $page ) {
			$out[ $key ] = array(
				'title'     => $page[0],
				'slug'      => $key,
				'shortcode' => $page[1],
				'widget'    => $page[2],
			);
		}
		return $out;
	}

	/**
	 * The words people see for a status.
	 *
	 * @param string $status One of the STATUS_ constants.
	 * @return string
	 */
	public static function status_label( string $status ): string {
		switch ( $status ) {
			case self::STATUS_PUBLISHED:
				return __( 'Published', 'bookalia' );
			case self::STATUS_DRAFT:
				return __( 'Draft', 'bookalia' );
			default:
				return __( 'Missing', 'bookalia' );
		}
	}

	/**
	 * The linked page, or null when it is missing or in the trash.
	 *
	 * @param string $key Page key.
	 * @return WP_Post|null
	 */
	public function page( string $key ): ?WP_Post {
		$id = $this->map->get( $key );
		if ( ! $id ) {
			return null;
		}
		$post = get_post( $id );
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
			return null;
		}
		return $post;
	}

	/**
	 * The linked page ID, or 0 when it is missing.
	 *
	 * @param string $key Page key.
	 * @return int
	 */
	public function page_id( string $key ): int {
		$post = $this->page( $key );
		return $post ? (int) $post->ID : 0;
	}

	/**
	 * Published, Draft or Missing.
	 *
	 * @param string $key Page key.
	 * @return string One of the STATUS_ constants.
	 */
	public function status( string $key ): string {
		$post = $this->page( $key );
		if ( ! $post ) {
			return self::STATUS_MISSING;
		}
		return 'publish' === $post->post_status ? self::STATUS_PUBLISHED : self::STATUS_DRAFT;
	}

	/**
	 * The address of the linked page, or an empty string when it is missing.
	 *
	 * @param string $key Page key.
	 * @return string
	 */
	public function url( string $key ): string {
		$post = $this->page( $key );
		if ( ! $post ) {
			return '';
		}
		$url = get_permalink( $post );
		return $url ? $url : '';
	}

	/**
	 * Everything the Website pages screen shows, one row per page.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function rows(): array {
		$rows = array();
		foreach ( self::definitions() as $key => $page ) {
			$post   = $this->page( $key );
			$status = $this->status( $key );
			$rows[] = array(
				'key'          => $key,
				'title'        => $page['title'],
				'slug'         => $post ? $post->post_name : $page['slug'],
				'shortcode'    => '[' . $page['shortcode'] . ']',
				'widget'       => $page['widget'],
				'status'       => $status,
				'status_label' => self::status_label( $status ),
				'page_id'      => $post ? (int) $post->ID : 0,
				'url'          => $this->url( $key ),
				'made_by_us'   => $post && self::made_by_us( (int) $post->ID, $key ),
			);
		}
		return $rows;
	}

	/**
	 * On activation: make pages only for keys that were never linked.
	 * A page the user trashed or deleted stays Missing until they ask for it again.
	 *
	 * @return string[] Keys of the pages that were made or linked.
	 */
	public function install(): array {
		$done = array();
		foreach ( array_keys( self::definitions() ) as $key ) {
			if ( null === $this->map->get( $key ) && $this->recreate( $key ) ) {
				$done[] = $key;
			}
		}
		return $done;
	}

	/**
	 * Make every missing page ("Create missing pages").
	 *
	 * @return string[] Keys of the pages that were made or linked.
	 */
	public function create_missing(): array {
		$done = array();
		foreach ( array_keys( self::definitions() ) as $key ) {
			if ( self::STATUS_MISSING === $this->status( $key ) && $this->recreate( $key ) ) {
				$done[] = $key;
			}
		}
		return $done;
	}

	/**
	 * Bring back one page ("Create it"). Does nothing when the page is fine.
	 *
	 * Order: restore our own page from the trash, then link a page with the same
	 * address that already has the shortcode, then make a new page.
	 *
	 * @param string $key Page key.
	 * @return int The page ID, or 0 when it could not be made.
	 */
	public function recreate( string $key ): int {
		$definitions = self::definitions();
		if ( ! isset( $definitions[ $key ] ) ) {
			return 0;
		}

		$current = $this->page_id( $key );
		if ( $current ) {
			return $current;
		}

		$page = $definitions[ $key ];
		$id   = $this->restore_trashed( $key );
		if ( ! $id ) {
			$id = $this->find_with_shortcode( $page );
		}
		if ( ! $id ) {
			$id = $this->insert( $key, $page );
		}

		if ( $id ) {
			$this->map->set( $key, $id );
		}
		return $id;
	}

	/**
	 * Use another page for a key ("Use this page"). Only changes the link, never the page.
	 *
	 * @param string $key     Page key.
	 * @param int    $page_id Page ID.
	 * @return true|WP_Error
	 */
	public function assign( string $key, int $page_id ) {
		if ( ! isset( self::definitions()[ $key ] ) ) {
			return new WP_Error( 'bookalia_page_unknown', __( 'That is not a Bookalia page.', 'bookalia' ), array( 'status' => 400 ) );
		}

		$post = get_post( $page_id );
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || 'trash' === $post->post_status ) {
			return new WP_Error( 'bookalia_page_invalid', __( 'Please choose a page that exists.', 'bookalia' ), array( 'status' => 400 ) );
		}

		$this->map->set( $key, (int) $post->ID );
		return true;
	}

	/**
	 * Whether Bookalia made this page for this key.
	 *
	 * @param int    $page_id Page ID.
	 * @param string $key     Page key.
	 * @return bool
	 */
	private static function made_by_us( int $page_id, string $key ): bool {
		$owner = (string) get_post_meta( $page_id, self::META_KEY, true );
		return $owner === $key;
	}

	/**
	 * Restore the last linked page from the trash, only if Bookalia made it.
	 *
	 * @param string $key Page key.
	 * @return int Page ID, or 0.
	 */
	private function restore_trashed( string $key ): int {
		$id = $this->trashed( $key );
		if ( ! $id || ! wp_untrash_post( $id ) ) {
			return 0;
		}
		return (int) wp_update_post(
			array(
				'ID'          => $id,
				'post_status' => 'publish',
			)
		);
	}

	/**
	 * The last linked page, when Bookalia made it and it is in the trash now.
	 *
	 * @param string $key Page key.
	 * @return int Page ID, or 0.
	 */
	private function trashed( string $key ): int {
		$id   = (int) $this->map->get( $key );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post instanceof WP_Post || 'page' !== $post->post_type || 'trash' !== $post->post_status ) {
			return 0;
		}
		return self::made_by_us( $id, $key ) ? $id : 0;
	}

	/**
	 * Whether the signed in person may make these pages again. A page in the trash is restored
	 * and published, so it needs WordPress' own rights on that page.
	 *
	 * @param string[] $keys Page keys. Leave out for all pages.
	 * @return bool
	 */
	public function may_make( array $keys = array() ): bool {
		if ( ! current_user_can( 'publish_pages' ) ) {
			return false;
		}
		foreach ( $keys ? $keys : array_keys( self::definitions() ) as $key ) {
			$id = $this->trashed( (string) $key );
			if ( $id && ! ( current_user_can( 'delete_post', $id ) && current_user_can( 'edit_post', $id ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * A top level page at the same address that already shows the shortcode.
	 *
	 * @param array $page Page definition.
	 * @return int Page ID, or 0.
	 */
	private function find_with_shortcode( array $page ): int {
		$post = get_page_by_path( $page['slug'], OBJECT, 'page' );
		if ( ! $post instanceof WP_Post || 'trash' === $post->post_status ) {
			return 0;
		}
		return has_shortcode( $post->post_content, $page['shortcode'] ) ? (int) $post->ID : 0;
	}

	/**
	 * Make a new page. WordPress picks a free address if the slug is taken.
	 *
	 * @param string $key  Page key.
	 * @param array  $page Page definition.
	 * @return int Page ID, or 0.
	 */
	private function insert( string $key, array $page ): int {
		$id = wp_insert_post(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_title'     => $page['title'],
				'post_name'      => $page['slug'],
				'post_content'   => '<!-- wp:shortcode -->[' . $page['shortcode'] . ']<!-- /wp:shortcode -->',
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
				'meta_input'     => array( self::META_KEY => $key ),
			),
			true
		);
		return is_wp_error( $id ) ? 0 : (int) $id;
	}
}
