<?php
/**
 * Settings, General, Booking link.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

use Bookalia\Invoices\QrCode;

defined( 'ABSPATH' ) || exit;

/**
 * The clean booking page for Instagram and Google (Front\LinkPage): on or off, its address,
 * a short line under the name, what it shows and whether search engines may list it.
 */
final class LinkPage extends Section {

	public const MODULE = 'link_page';

	/**
	 * Addresses WordPress or Bookalia already use.
	 */
	private const RESERVED = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'page', 'comments', 'search', 'author', 'category', 'tag', 'embed', 'bookalia-desk' );

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'on'           => array(
				'type'    => 'bool',
				'default' => false,
			),
			'slug'         => array(
				'type'    => 'string',
				'default' => 'book-with',
			),
			'line'         => array(
				'type'    => 'string',
				'default' => '',
			),
			'show_hours'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			'show_address' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'noindex'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'show_popular' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'tiles'        => array(
				'type'    => 'string',
				'default' => '',
			),
			'hide'         => array(
				'type'    => 'string',
				'default' => '',
			),
			'instagram'    => array(
				'type'    => 'string',
				'default' => '',
			),
			'parking'      => array(
				'type'    => 'string',
				'default' => '',
			),
			// Service ids to show, in a comma list. Empty shows every service booked online.
			'services'     => array(
				'type'    => 'string',
				'default' => '',
			),
			'cover_id'     => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
			),
			'tiktok'       => array(
				'type'    => 'string',
				'default' => '',
			),
			'facebook'     => array(
				'type'    => 'string',
				'default' => '',
			),
			'youtube'      => array(
				'type'    => 'string',
				'default' => '',
			),
			'whatsapp'     => array(
				'type'    => 'string',
				'default' => '',
			),
			// site: the theme's colours and fonts. bookalia: Bookalia's own look.
			'look'         => array(
				'type'    => 'enum',
				'default' => 'site',
				'choices' => array( 'site', 'bookalia' ),
			),
			// A small "Booking by Bookalia" link at the bottom. Off unless the owner turns it on.
			'credit'       => array(
				'type'    => 'bool',
				'default' => false,
			),
		);
	}

	/**
	 * The page address part, cleaned.
	 *
	 * @return string
	 */
	public static function slug(): string {
		$slug = sanitize_title( (string) self::get( 'slug' ) );
		return '' !== $slug ? $slug : 'book-with';
	}

	/**
	 * The full address of the page. Plain permalinks use ?bookalia_link=1.
	 *
	 * @return string
	 */
	public static function url(): string {
		if ( '' === (string) get_option( 'permalink_structure' ) ) {
			return add_query_arg( 'bookalia_link', '1', home_url( '/' ) );
		}
		return home_url( '/' . self::slug() . '/' );
	}

	/**
	 * Clean the address before it is saved.
	 *
	 * @param array $input Values.
	 * @return array<string, string>
	 */
	public static function save( array $input ): array {
		if ( isset( $input['slug'] ) ) {
			$input['slug'] = sanitize_title( \Bookalia\Support\HookInput::raw( $input['slug'] ) );
		}
		if ( isset( $input['line'] ) ) {
			$input['line'] = mb_substr( sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['line'] ) ), 0, 160 );
		}
		foreach ( array( 'tiles', 'hide' ) as $key ) {
			if ( isset( $input[ $key ] ) ) {
				$input[ $key ] = implode( ',', self::keys( \Bookalia\Support\HookInput::raw( $input[ $key ] ) ) );
			}
		}
		if ( isset( $input['instagram'] ) ) {
			$input['instagram'] = self::instagram( \Bookalia\Support\HookInput::raw( $input['instagram'] ) );
		}
		foreach ( array( 'tiktok', 'facebook', 'youtube', 'whatsapp' ) as $net ) {
			if ( isset( $input[ $net ] ) ) {
				$input[ $net ] = self::social( $net, \Bookalia\Support\HookInput::raw( $input[ $net ] ) );
			}
		}
		if ( isset( $input['services'] ) ) {
			$ids               = is_array( $input['services'] ) ? $input['services'] : explode( ',', \Bookalia\Support\HookInput::raw( $input['services'] ) );
			$input['services'] = implode( ',', array_slice( array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) ), 0, 200 ) );
		}
		if ( isset( $input['cover_id'] ) && (int) $input['cover_id'] && ! wp_attachment_is_image( (int) $input['cover_id'] ) ) {
			$input['cover_id'] = 0;
		}
		if ( isset( $input['parking'] ) ) {
			$input['parking'] = mb_substr( sanitize_textarea_field( \Bookalia\Support\HookInput::raw( $input['parking'] ) ), 0, 300 );
		}
		return parent::save( $input );
	}

	/**
	 * Tile keys from a comma list: short, lowercase, unique.
	 *
	 * @param string $comma_list Comma list.
	 * @return string[]
	 */
	public static function keys( string $comma_list ): array {
		$out = array();
		foreach ( explode( ',', strtolower( $comma_list ) ) as $key ) {
			$key = preg_replace( '/[^a-z0-9_-]/', '', $key );
			if ( '' !== $key && strlen( $key ) <= 30 && ! in_array( $key, $out, true ) ) {
				$out[] = $key;
			}
		}
		return array_slice( $out, 0, 30 );
	}

	/**
	 * An Instagram link from a link, an @name or a name.
	 *
	 * @param string $value What the owner typed.
	 * @return string Full link, or ''.
	 */
	public static function instagram( string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		if ( preg_match( '#instagram\.com/([A-Za-z0-9._]{1,30})#', $value, $m ) || preg_match( '#^@?([A-Za-z0-9._]{1,30})$#', $value, $m ) ) {
			return 'https://www.instagram.com/' . $m[1] . '/';
		}
		return '';
	}

	/**
	 * A full link for a social button from a link, an @name or a name. WhatsApp keeps only
	 * the phone number's digits.
	 *
	 * @param string $network tiktok, facebook, youtube or whatsapp.
	 * @param string $value   What the owner typed.
	 * @return string Full link (digits for WhatsApp), or ''.
	 */
	public static function social( string $network, string $value ): string {
		$value = trim( $value );
		if ( '' === $value ) {
			return '';
		}
		switch ( $network ) {
			case 'whatsapp':
				if ( preg_match( '#wa\.me/(\d{6,15})#', $value, $m ) ) {
					return $m[1];
				}
				$digits = preg_replace( '/\D/', '', $value );
				return strlen( $digits ) >= 6 && strlen( $digits ) <= 15 ? $digits : '';
			case 'tiktok':
				if ( preg_match( '#tiktok\.com/@([A-Za-z0-9._]{2,24})#', $value, $m ) || preg_match( '#^@?([A-Za-z0-9._]{2,24})$#', $value, $m ) ) {
					return 'https://www.tiktok.com/@' . $m[1];
				}
				return '';
			case 'facebook':
				if ( preg_match( '#(?:facebook|fb)\.com/([A-Za-z0-9.\-]{2,80})#', $value, $m ) || preg_match( '#^@?([A-Za-z0-9.\-]{2,80})$#', $value, $m ) ) {
					return 'https://www.facebook.com/' . $m[1];
				}
				return '';
			case 'youtube':
				if ( preg_match( '#youtube\.com/(@[A-Za-z0-9._\-]{2,40}|channel/[A-Za-z0-9_\-]{10,40}|c/[A-Za-z0-9._\-]{2,60})#', $value, $m ) ) {
					return 'https://www.youtube.com/' . $m[1];
				}
				if ( preg_match( '#^@?([A-Za-z0-9._\-]{2,40})$#', $value, $m ) ) {
					return 'https://www.youtube.com/@' . $m[1];
				}
				return '';
		}
		return '';
	}

	/**
	 * Every social button the owner filled in, in a fixed order.
	 *
	 * @return array<int, array{key: string, label: string, url: string}>
	 */
	public static function socials(): array {
		$out   = array();
		$names = array(
			'instagram' => __( 'Instagram', 'bookalia' ),
			'tiktok'    => __( 'TikTok', 'bookalia' ),
			'facebook'  => __( 'Facebook', 'bookalia' ),
			'youtube'   => __( 'YouTube', 'bookalia' ),
			'whatsapp'  => __( 'WhatsApp', 'bookalia' ),
		);
		foreach ( $names as $key => $label ) {
			$value = (string) self::get( $key );
			if ( '' === $value ) {
				continue;
			}
			$out[] = array(
				'key'   => $key,
				'label' => $label,
				'url'   => 'whatsapp' === $key ? 'https://wa.me/' . $value : $value,
			);
		}
		return $out;
	}

	/**
	 * The service ids the owner picked. Empty means every service booked online.
	 *
	 * @return int[]
	 */
	public static function service_ids(): array {
		return array_values( array_filter( array_map( 'absint', explode( ',', (string) self::get( 'services' ) ) ) ) );
	}

	/**
	 * Addresses the Bookalia website pages use (Book, My account and the rest), even while
	 * the page itself is missing, so the link page never takes one of them.
	 *
	 * @return string[]
	 */
	public static function page_slugs(): array {
		$out   = array();
		$pages = new \Bookalia\Front\Pages\Pages();
		foreach ( \Bookalia\Front\Pages\Pages::definitions() as $key => $def ) {
			$out[] = sanitize_title( (string) $def['slug'] );
			$post  = $pages->page( (string) $key );
			if ( $post ) {
				$out[] = (string) $post->post_name;
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * The address must be free.
	 *
	 * @param array $next Values about to be saved.
	 * @return array<string, string>
	 */
	protected static function check( array $next ): array {
		$slug = (string) $next['slug'];
		if ( '' === $slug ) {
			return array( 'slug' => __( 'Type an address for the page, like book-with.', 'bookalia' ) );
		}
		if ( in_array( $slug, self::RESERVED, true ) || in_array( $slug, self::page_slugs(), true ) || get_page_by_path( $slug ) || get_page_by_path( $slug, OBJECT, 'post' ) ) {
			return array( 'slug' => __( 'This address is already used on your site. Pick another one.', 'bookalia' ) );
		}
		return array();
	}

	/**
	 * Settings plus the address and its QR code.
	 *
	 * @return array
	 */
	public static function for_rest(): array {
		$url = self::url();
		$svg = QrCode::svg( $url, 480 );
		return array_merge(
			self::all(),
			array(
				'url'          => $url,
				'base'         => home_url( '/' ),
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An image made on this server.
				'qr'           => '' !== $svg ? 'data:image/svg+xml;base64,' . base64_encode( $svg ) : '',
				'pretty'       => '' !== (string) get_option( 'permalink_structure' ),
				'cover_url'    => (int) self::get( 'cover_id' ) ? (string) wp_get_attachment_image_url( (int) self::get( 'cover_id' ), 'medium' ) : '',
				// Every service booked online, for the "which services" picker.
				'service_list' => array_map(
					static fn( $r ) => array(
						'id'       => (int) $r['id'],
						'name'     => (string) $r['name'],
						'category' => (string) ( $r['group_name'] ?? '' ),
					),
					\Bookalia\Front\LinkPage::services( true )
				),
				// Every tile the page can show, for the order and show or hide list.
				'all'          => array_map(
					static fn( $t ) => array(
						'key'   => (string) $t['key'],
						'title' => (string) $t['title'],
					),
					\Bookalia\Front\LinkPage::tiles( true )
				),
			)
		);
	}
}
