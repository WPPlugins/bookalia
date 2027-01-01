<?php
/**
 * The clean booking page for Instagram, Google and other "link in bio" places.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

use Bookalia\Core\Plugin;
use Bookalia\Locations\BusinessPlace;
use Bookalia\Notifications\EmailSettings;
use Bookalia\Options\LinkPage as Settings;

defined( 'ABSPATH' ) || exit;

/**
 * When it is on, /book-with/ (the slug is a setting) prints its own small HTML page: logo,
 * name, a short line, the booking form, then opening hours and address. No theme around it,
 * so it loads fast on a phone. Only Bookalia's own styles and scripts load, all from this site.
 * ?service= and ?category= choose things in the form, like on any booking page.
 */
final class LinkPage {

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_show' ), 0 );
	}

	/**
	 * Whether this request is for the page.
	 *
	 * @return bool
	 */
	public static function is_request(): bool {
		if ( ! Settings::get( 'on' ) ) {
			return false;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the page to show.
		if ( isset( $_GET['bookalia_link'] ) ) {
			return true;
		}
		global $wp;
		$path = is_object( $wp ) && isset( $wp->request ) ? trim( (string) $wp->request, '/' ) : '';
		return '' !== $path && Settings::slug() === $path;
	}

	/**
	 * Print the page and stop.
	 *
	 * @return void
	 */
	public static function maybe_show(): void {
		if ( ! self::is_request() ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: text/html; charset=' . get_option( 'blog_charset' ) );
		if ( Settings::get( 'noindex' ) ) {
			header( 'X-Robots-Tag: noindex' );
		}
		echo self::html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts in html().
		exit;
	}

	/**
	 * What the page shows about the business.
	 *
	 * @return array{name: string, logo: string, line: string, address: string, phone: string, hours: array, accent: string, cover: string}
	 */
	public static function business(): array {
		$general = Plugin::instance()->settings()->all( 'general' );
		$brand   = EmailSettings::brand();
		$logo    = '';
		$look    = EmailSettings::all();
		if ( (int) ( $look['logo_id'] ?? 0 ) ) {
			$logo = (string) wp_get_attachment_image_url( (int) $look['logo_id'], 'medium' );
		}
		if ( '' === $logo && get_theme_mod( 'custom_logo' ) ) {
			$logo = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' );
		}
		if ( '' === $logo ) {
			$logo = (string) get_site_icon_url( 256 );
		}
		$name = trim( (string) ( $general['business_name'] ?? '' ) );
		$line = (string) Settings::get( 'line' );
		if ( '' === $line ) {
			$line = wp_specialchars_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES );
		}
		return array(
			'name'    => '' !== $name ? $name : (string) $brand['name'],
			'logo'    => $logo,
			'line'    => $line,
			'address' => Settings::get( 'show_address' ) ? (string) ( $general['address'] ?? '' ) : '',
			'phone'   => (string) ( $general['phone'] ?? '' ),
			'hours'   => Settings::get( 'show_hours' ) ? self::hours() : array(),
			'accent'  => 'bookalia' === Settings::get( 'look' ) ? SiteLook::bookalia_accent() : SiteLook::page_accent( (string) $brand['accent'] ),
			'cover'   => (int) Settings::get( 'cover_id' ) ? (string) wp_get_attachment_image_url( (int) Settings::get( 'cover_id' ), 'large' ) : '',
		);
	}

	/**
	 * Opening hours of the business location, one line per day with any time.
	 *
	 * @return array<int, array{day: string, times: string}>
	 */
	public static function hours(): array {
		$loc  = (array) BusinessPlace::get();
		$rows = isset( $loc['hours'] ) && is_array( $loc['hours'] ) ? $loc['hours'] : array();
		$days = array();
		foreach ( $rows as $r ) {
			$w = (int) ( $r['weekday'] ?? -1 );
			if ( $w < 0 || $w > 6 || empty( $r['start'] ) || empty( $r['end'] ) ) {
				continue;
			}
			$days[ $w ][] = sprintf( /* translators: 1: opening time, 2: closing time. */ __( '%1$s to %2$s', 'bookalia' ), self::time( (string) $r['start'] ), self::time( (string) $r['end'] ) );
		}
		$out    = array();
		$monday = strtotime( 'monday this week' );
		for ( $w = 0; $w < 7; $w++ ) {
			$out[] = array(
				'day'   => (string) wp_date( 'l', $monday + $w * DAY_IN_SECONDS, new \DateTimeZone( 'UTC' ) ),
				'times' => isset( $days[ $w ] ) ? implode( ', ', $days[ $w ] ) : __( 'Closed', 'bookalia' ),
			);
		}
		return $days ? $out : array();
	}

	/**
	 * A time in the site's format.
	 *
	 * @param string $hm Time like 09:30.
	 * @return string
	 */
	private static function time( string $hm ): string {
		$ts = strtotime( '1970-01-01 ' . substr( $hm, 0, 5 ) . ':00 UTC' );
		return false === $ts ? $hm : (string) wp_date( (string) get_option( 'time_format', 'g:i a' ), $ts, new \DateTimeZone( 'UTC' ) );
	}

	/**
	 * Small line icons for tiles and buttons (paths for a 24 by 24 box, drawn with a stroke).
	 *
	 * @param string $name Icon name.
	 * @return string SVG.
	 */
	public static function icon( string $name ): string {
		$paths = array(
			'calendar' => 'M7 3v3M17 3v3M4 8h16M5 5h14a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1zM9 14l2 2 4-4',
			'gift'     => 'M4 11h16v9H4zM3 7h18v4H3zM12 7v13M12 7c-1.5-3-5-3-5-1s3 1 5 1c2 0 5 1 5-1s-3.5-2-5 1',
			'card'     => 'M3 6h18v12H3zM3 10h18M7 15h4',
			'ticket'   => 'M3 8a2 2 0 0 0 0 4v4h18v-4a2 2 0 0 0 0-4V4H3zM13 4v16',
			'class'    => 'M22 10L12 5 2 10l10 5 10-5zM6 12v5c3 2 9 2 12 0v-5',
			'box'      => 'M3 7l9-4 9 4-9 4-9-4zM3 7v10l9 4 9-4V7M12 11v10',
			'key'      => 'M15 7a4 4 0 1 1-3.5 6L5 19v2h3v-2h2v-2l3.5-3.5A4 4 0 0 1 15 7zM16 8h.01',
			'quote'    => 'M4 5h16v11H8l-4 4zM8 9h8M8 12h5',
			'link'     => 'M10 14a4 4 0 0 0 6 0l3-3a4 4 0 0 0-6-6l-1 1M14 10a4 4 0 0 0-6 0l-3 3a4 4 0 0 0 6 6l1-1',
			'phone'    => 'M5 4h4l2 5-3 2a11 11 0 0 0 5 5l2-3 5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z',
			'pin'      => 'M12 21s-7-6.5-7-12a7 7 0 0 1 14 0c0 5.5-7 12-7 12zM12 11.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5z',
			'insta'    => 'M7 3h10a4 4 0 0 1 4 4v10a4 4 0 0 1-4 4H7a4 4 0 0 1-4-4V7a4 4 0 0 1 4-4zM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM17.5 6.5h.01',
			'clock'    => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 7v5l3 2',
			'copy'     => 'M9 9h11v11H9zM5 15H4V4h11v1',
			'go'       => 'M9 6l6 6-6 6',
			'star'     => 'M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1-5.4-2.9-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z',
			'tiktok'   => 'M14 3v11.5a3.5 3.5 0 1 1-3.5-3.5M14 3c.5 2.8 2.4 4.5 5 4.7',
			'facebook' => 'M14 8h3V4h-3a4 4 0 0 0-4 4v3H7v4h3v6h4v-6h3l1-4h-4V8z',
			'youtube'  => 'M3 8.5A3.5 3.5 0 0 1 6.5 5h11A3.5 3.5 0 0 1 21 8.5v7a3.5 3.5 0 0 1-3.5 3.5h-11A3.5 3.5 0 0 1 3 15.5zM10 9.5v5l4.5-2.5z',
			'whatsapp' => 'M4 20l1.3-4A8 8 0 1 1 8 18.7zM9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.6-2-1-1 .8a4.6 4.6 0 0 1-2.2-2.2l.8-1-1-2z',
		);
		$d     = $paths[ $name ] ?? $paths['link'];
		return '<svg class="bkl-ic" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="' . esc_attr( $d ) . '"/></svg>';
	}

	/**
	 * "Book a service", or "Book an appointment" when the word starts with a vowel sound.
	 *
	 * @return string
	 */
	private static function book_a(): string {
		$word = bookalia_term( 'service' );
		return \Bookalia\I18n\Terms::takes_an( $word )
			/* translators: %s: business word that starts with a vowel sound, like appointment. */
			? sprintf( __( 'Book an %s', 'bookalia' ), $word )
			/* translators: %s: business word, like treatment or service. */
			: sprintf( __( 'Book a %s', 'bookalia' ), $word );
	}

	/**
	 * The action tiles: Book first, then what add-ons give (gift cards, events and more), in
	 * the owner's order, without the hidden ones.
	 *
	 * @param bool $all Every tile, ignoring order and hidden ones (for the settings screen).
	 * @return array<int, array{key: string, title: string, hint: string, icon: string, tab: string, view: string, url: string}>
	 */
	public static function tiles( bool $all = false ): array {
		$book  = ( new Pages\Pages() )->url( 'book' );
		$tiles = array(
			array(
				'key'   => 'book',
				'title' => self::book_a(),
				'hint'  => self::from_price(),
				'icon'  => 'calendar',
				'tab'   => '',
				'view'  => 'form',
				'url'   => '' !== $book ? $book : Settings::url() . '#bookalia',
			),
		);
		/**
		 * More tiles on the booking link page. Each: key, title, hint (one short line), icon
		 * (calendar, gift, card, ticket, class, box, key, quote or link), and how it opens: tab (a
		 * booking form tab shown on its own in the popup), view (a website part in the popup) or
		 * only url (a plain link). url is also the link without JavaScript.
		 *
		 * @param array $tiles Tiles so far.
		 */
		$more = (array) apply_filters( 'bookalia_link_page_tiles', array() );
		/** This filter is documented in bookalia/src/Front/LinkPage.php (older plain buttons, still shown). */
		foreach ( (array) apply_filters( 'bookalia_link_page_buttons', array() ) as $i => $b ) {
			if ( is_array( $b ) && ! empty( $b['label'] ) && ! empty( $b['url'] ) ) {
				$more[] = array(
					'key'   => 'link-' . ( (int) $i + 1 ),
					'title' => (string) $b['label'],
					'url'   => (string) $b['url'],
				);
			}
		}
		foreach ( $more as $t ) {
			if ( ! is_array( $t ) || empty( $t['key'] ) || empty( $t['title'] ) ) {
				continue;
			}
			$tiles[] = array(
				'key'   => sanitize_key( (string) $t['key'] ),
				'title' => (string) $t['title'],
				'hint'  => (string) ( $t['hint'] ?? '' ),
				'icon'  => (string) ( $t['icon'] ?? 'link' ),
				'tab'   => sanitize_key( (string) ( $t['tab'] ?? '' ) ),
				'view'  => sanitize_key( (string) ( $t['view'] ?? '' ) ),
				'url'   => (string) ( $t['url'] ?? '' ),
			);
		}
		if ( $all ) {
			return $tiles;
		}
		$hide  = Settings::keys( (string) Settings::get( 'hide' ) );
		$order = Settings::keys( (string) Settings::get( 'tiles' ) );
		$tiles = array_values( array_filter( $tiles, static fn( $t ) => ! in_array( $t['key'], $hide, true ) ) );
		usort(
			$tiles,
			static function ( $a, $b ) use ( $order ) {
				$x = array_search( $a['key'], $order, true );
				$y = array_search( $b['key'], $order, true );
				$x = false === $x ? ( 'book' === $a['key'] ? -1 : 999 ) : $x;
				$y = false === $y ? ( 'book' === $b['key'] ? -1 : 999 ) : $y;
				return $x <=> $y;
			}
		);
		return $tiles;
	}

	/**
	 * "From $45" for the Book tile, from the cheapest service shown online with a price.
	 *
	 * @return string
	 */
	private static function from_price(): string {
		$low = 0;
		foreach ( ( new \Bookalia\Services\ServiceRepository() )->online( 0, 0 ) as $row ) {
			$cents = (int) ( $row['price_min_cents'] ?? 0 ) ? (int) $row['price_min_cents'] : (int) $row['price_cents'];
			if ( (int) $row['show_price'] && $cents > 0 && ( ! $low || $cents < $low ) ) {
				$low = $cents;
			}
		}
		if ( ! $low ) {
			return __( 'Pick a time that suits you', 'bookalia' );
		}
		/* translators: %s: price. */
		return sprintf( __( 'From %s', 'bookalia' ), \Bookalia\Services\Money::format( $low, \Bookalia\Bookings\BookingService::currency() ) );
	}

	/**
	 * One tile. It opens in the popup; without JavaScript it is a plain link.
	 *
	 * @param array $t     Tile.
	 * @param bool  $first The big one.
	 * @return string
	 */
	private static function tile( array $t, bool $first ): string {
		$attrs = '';
		$class = 'bkl-tile' . ( $first ? ' is-main' : '' );
		if ( '' !== $t['tab'] ) {
			$attrs .= ' data-bookalia-tab="' . esc_attr( $t['tab'] ) . '"';
		}
		if ( '' !== $t['view'] && 'form' !== $t['view'] ) {
			$attrs .= ' data-bookalia-view="' . esc_attr( $t['view'] ) . '"';
		}
		if ( '' !== $t['tab'] || '' !== $t['view'] ) {
			$class .= ' bookalia-popup';
			$attrs .= ' data-bookalia-title="' . esc_attr( $t['title'] ) . '" aria-haspopup="dialog"';
		}
		$href = '' !== $t['url'] ? $t['url'] : '#bookalia';
		return '<a class="' . esc_attr( $class ) . '" href="' . esc_url( $href ) . '" data-tile="' . esc_attr( $t['key'] ) . '"' . $attrs . '>'
			. '<span class="bkl-tic">' . self::icon( $t['icon'] ) . '</span>'
			. '<span class="bkl-ttx"><b>' . esc_html( $t['title'] ) . '</b>' . ( '' !== $t['hint'] ? '<small>' . esc_html( $t['hint'] ) . '</small>' : '' ) . '</span>'
			. '<span class="bkl-tgo">' . self::icon( 'go' ) . '</span></a>';
	}

	/**
	 * The services people can book: the ones the owner picked (or every service booked
	 * online), each with its length, price and a Book button that opens the popup at it.
	 * With more than six services in two or more categories, category tabs filter the list.
	 *
	 * @param bool $all Every service booked online, ignoring the owner's pick (for the settings screen).
	 * @return array<int, array<string, mixed>> Services with a 'group' (top category id) and 'group_name'.
	 */
	public static function services( bool $all = false ): array {
		$rows   = ( new \Bookalia\Services\ServiceRepository() )->online( 0, 0 );
		$picked = $all ? array() : Settings::service_ids();
		if ( $picked ) {
			$rows = array_values( array_filter( $rows, static fn( $r ) => in_array( (int) $r['id'], $picked, true ) ) );
		}
		$cats = array();
		foreach ( ( new \Bookalia\Services\CategoryRepository() )->list()['items'] as $c ) {
			$cats[ (int) $c['id'] ] = $c;
		}
		foreach ( $rows as $i => $r ) {
			$cid                      = (int) $r['category_id'];
			$top                      = isset( $cats[ $cid ] ) && (int) ( $cats[ $cid ]['parent_id'] ?? 0 ) && isset( $cats[ (int) $cats[ $cid ]['parent_id'] ] ) ? (int) $cats[ $cid ]['parent_id'] : $cid;
			$rows[ $i ]['group']      = isset( $cats[ $top ] ) ? $top : 0;
			$rows[ $i ]['group_name'] = isset( $cats[ $top ] ) ? (string) $cats[ $top ]['name'] : '';
		}
		return $rows;
	}

	/**
	 * The services section.
	 *
	 * @return string
	 */
	private static function popular(): string {
		if ( ! Settings::get( 'show_popular' ) ) {
			return '';
		}
		$rows = self::services();
		if ( ! $rows ) {
			return '';
		}
		$groups = array();
		foreach ( $rows as $row ) {
			if ( $row['group'] ) {
				$groups[ (int) $row['group'] ] = (string) $row['group_name'];
			}
		}
		$tabs  = count( $rows ) > 6 && count( $groups ) > 1;
		$cur   = \Bookalia\Bookings\BookingService::currency();
		$cards = '';
		foreach ( $rows as $row ) {
			$price = '';
			if ( (int) $row['show_price'] ) {
				$range = \Bookalia\Services\PriceRange::text( (int) ( $row['price_min_cents'] ?? 0 ), (int) ( $row['price_max_cents'] ?? 0 ), $cur );
				$price = '' !== $range ? $range : ( (int) $row['price_cents'] ? \Bookalia\Services\Money::format( (int) $row['price_cents'], $cur ) : __( 'Free', 'bookalia' ) );
			}
			$photo  = (int) $row['photo_id'] ? (string) wp_get_attachment_image_url( (int) $row['photo_id'], 'medium' ) : '';
			$mins   = (int) $row['duration_min'];
			$cards .= '<article class="bkl-svc" data-group="' . (int) $row['group'] . '">'
				. ( '' !== $photo ? '<img src="' . esc_url( $photo ) . '" alt="" loading="lazy">' : '<span class="bkl-svph" aria-hidden="true">' . self::icon( 'calendar' ) . '</span>' )
				. '<span class="bkl-svtx"><b>' . esc_html( (string) $row['name'] ) . '</b><small>' . esc_html( implode( ' · ', array_filter( array( $mins ? self::length( $mins ) : '', $price ) ) ) ) . '</small></span>'
				/* translators: %s: service name. */
				. '<a ' . Popup::link_attrs( array( 'service' => (int) $row['id'] ), 'popup', 'bkl-svbtn' ) . ' aria-label="' . esc_attr( sprintf( __( 'Book %s', 'bookalia' ), (string) $row['name'] ) ) . '">' . esc_html__( 'Book', 'bookalia' ) . '</a>'
				. '</article>';
		}
		$title = bookalia_term( 'service', 'plural', true );
		$h     = '<section class="bkl-sec bkl-pop" aria-label="' . esc_attr( $title ) . '"><h2 class="bkl-h2">' . esc_html( $title ) . '</h2>';
		if ( $tabs ) {
			$h .= '<div class="bkl-tabs bkl-cats" role="tablist" aria-label="' . esc_attr__( 'Categories', 'bookalia' ) . '">';
			$h .= '<button type="button" role="tab" class="bkl-tab bkl-cat" data-group="" aria-selected="true">' . esc_html__( 'All', 'bookalia' ) . '</button>';
			foreach ( $groups as $id => $name ) {
				$h .= '<button type="button" role="tab" class="bkl-tab bkl-cat" data-group="' . (int) $id . '" aria-selected="false">' . esc_html( $name ) . '</button>';
			}
			$h .= '</div>';
		}
		return $h . '<div class="bkl-svcs">' . $cards . '</div></section>';
	}

	/**
	 * "45 min", "1 h" or "1 h 30 min".
	 *
	 * @param int $mins Minutes.
	 * @return string
	 */
	private static function length( int $mins ): string {
		if ( $mins < 60 ) {
			/* translators: %d: minutes. */
			return sprintf( __( '%d min', 'bookalia' ), $mins );
		}
		$hours = intdiv( $mins, 60 );
		$rest  = $mins % 60;
		return $rest
			/* translators: 1: hours, 2: minutes. */
			? sprintf( __( '%1$d h %2$d min', 'bookalia' ), $hours, $rest )
			/* translators: %d: hours. */
			: sprintf( __( '%d h', 'bookalia' ), $hours );
	}

	/**
	 * One place for the hours and Find us cards, from a location row.
	 *
	 * @param array $loc  Row with name, address, phone, timezone and hours.
	 * @param bool  $only Whether an empty address falls back to the one in Business details.
	 * @return array{name: string, address: string, phone: string, tz: string, hours: array}
	 */
	public static function place( array $loc, bool $only = true ): array {
		$general = Plugin::instance()->settings()->all( 'general' );
		$days    = array();
		foreach ( (array) ( $loc['hours'] ?? array() ) as $r ) {
			$w = (int) ( $r['weekday'] ?? -1 );
			if ( $w >= 0 && $w <= 6 && ! empty( $r['start'] ) && ! empty( $r['end'] ) ) {
				$days[ $w ][] = array( (string) $r['start'], (string) $r['end'] );
			}
		}
		$address = trim( (string) ( $loc['address'] ?? '' ) );
		$phone   = trim( (string) ( $loc['phone'] ?? '' ) );
		return array(
			'name'    => (string) ( $loc['name'] ?? '' ),
			'address' => '' !== $address ? $address : ( $only ? trim( (string) ( $general['address'] ?? '' ) ) : '' ),
			'phone'   => '' !== $phone ? trim( (string) ( $loc['phone_code'] ?? '' ) . ' ' . $phone ) : trim( (string) ( $general['phone'] ?? '' ) ),
			'tz'      => '' !== (string) ( $loc['timezone'] ?? '' ) ? (string) $loc['timezone'] : wp_timezone_string(),
			'hours'   => $days,
		);
	}

	/**
	 * The business address with its opening hours (0 is Monday), for the hours and Find us cards.
	 *
	 * @return array{name: string, address: string, phone: string, tz: string, hours: array<int, array<int, array{0: string, 1: string}>>}
	 */
	private static function here(): array {
		$general = Plugin::instance()->settings()->all( 'general' );
		$saved   = BusinessPlace::get();
		$out     = $saved ? self::place( $saved ) : array(
			'name'    => '',
			'address' => trim( (string) ( $general['address'] ?? '' ) ),
			'phone'   => trim( (string) ( $general['phone'] ?? '' ) ),
			'tz'      => wp_timezone_string(),
			'hours'   => array(),
		);
		/**
		 * The address, phone, time zone and hours on the link page.
		 *
		 * @param array $out name, address, phone, tz, hours.
		 */
		return array_merge( $out, (array) apply_filters( 'bookalia_link_page_place', $out ) );
	}

	/**
	 * Holidays and special hours in the next three weeks (from the business owner's calendar).
	 *
	 * @return array<int, array{day: string, text: string}>
	 */
	private static function special(): array {
		$repo  = new \Bookalia\Staff\StaffRepository();
		$owner = $repo->owner_id();
		if ( ! $owner ) {
			return array();
		}
		$zone  = \Bookalia\Availability\AvailabilityLoader::timezone( '' );
		$today = wp_date( 'Y-m-d', null, $zone );
		$until = wp_date( 'Y-m-d', time() + 21 * DAY_IN_SECONDS, $zone );
		$fmt   = static fn( string $ymd ): string => (string) wp_date( 'D j M', (int) strtotime( $ymd . ' 12:00:00 UTC' ), new \DateTimeZone( 'UTC' ) );
		$out   = array();
		$off   = array_map( static fn( $d ) => array_merge( $d, array( 'to' => '' !== (string) $d['to'] ? (string) $d['to'] : (string) $d['from'] ) ), $repo->days_off( $owner ) );
		// Days off that repeat every year come back with this year's dates.
		foreach ( \Bookalia\Staff\ScheduleAdapter::days_off( $off, $today, $until ) as list( $from, $to ) ) {
			if ( $to >= $today && $from <= $until ) {
				$out[ $from ] = array(
					'day'  => $fmt( max( $from, $today ) ) . ( $to > $from ? ' - ' . $fmt( $to ) : '' ),
					// Not the name of the day off: it can be private.
					'text' => __( 'Closed', 'bookalia' ),
				);
			}
		}
		foreach ( $repo->special_days( $owner ) as $d ) {
			$from = (string) $d['from'];
			if ( (string) $d['to'] >= $today && $from <= $until ) {
				$out[ $from ] = array(
					'day'  => $fmt( max( $from, $today ) ),
					/* translators: 1: opening time, 2: closing time. */
					'text' => $d['is_off'] || '' === (string) $d['start'] ? __( 'Closed', 'bookalia' ) : sprintf( __( '%1$s to %2$s', 'bookalia' ), self::time( (string) $d['start'] ), self::time( (string) $d['end'] ) ),
				);
			}
		}
		ksort( $out );
		return array_values( array_slice( $out, 0, 6 ) );
	}

	/**
	 * The week with the opening times of a place. The script marks today.
	 *
	 * @param array $place Place with tz and hours.
	 * @return string
	 */
	public static function hours_table( array $place ): string {
		$monday = strtotime( 'monday this week' );
		$h      = '<dl class="bkl-hours" data-tz="' . esc_attr( $place['tz'] ) . '" data-week="' . esc_attr( (string) wp_json_encode( self::week( $place ) ) ) . '">';
		for ( $w = 0; $w < 7; $w++ ) {
			$day   = (string) wp_date( 'l', $monday + $w * DAY_IN_SECONDS, new \DateTimeZone( 'UTC' ) );
			$times = array_map( static fn( $r ) => sprintf( /* translators: 1: opening time, 2: closing time. */ __( '%1$s to %2$s', 'bookalia' ), self::time( $r[0] ), self::time( $r[1] ) ), $place['hours'][ $w ] ?? array() );
			$h    .= '<div data-day="' . (int) $w . '"><dt>' . esc_html( $day ) . '</dt><dd' . ( $times ? '' : ' class="is-off"' ) . '>' . esc_html( $times ? implode( ', ', $times ) : __( 'Closed', 'bookalia' ) ) . '</dd></div>';
		}
		return $h . '</dl>';
	}

	/**
	 * Opening times by weekday for the script, 0 is Monday.
	 *
	 * @param array $place Place with hours.
	 * @return array<int, array<int, array{0: string, 1: string}>>
	 */
	private static function week( array $place ): array {
		$week = array();
		for ( $w = 0; $w < 7; $w++ ) {
			$week[] = array_map( static fn( $r ) => array( $r[0], $r[1] ), $place['hours'][ $w ] ?? array() );
		}
		return $week;
	}

	/**
	 * The opening hours card: a live open or closed pill, today marked and holidays coming up.
	 *
	 * @param array $place Place.
	 * @return string
	 */
	private static function hours_card( array $place ): string {
		$table = empty( $place['hours'] ) ? '' : self::hours_table( $place );
		/**
		 * The opening times in the hours card.
		 *
		 * @param string $table HTML, already escaped. Empty hides the card.
		 * @param array  $place Place.
		 */
		$table = (string) apply_filters( 'bookalia_link_page_hours', $table, $place );
		if ( '' === $table ) {
			return '';
		}
		$h       = '<article class="bkl-card bkl-hcard"><header class="bkl-chead"><span class="bkl-cic">' . self::icon( 'clock' ) . '</span><h2 class="bkl-h2">' . esc_html__( 'Opening hours', 'bookalia' ) . '</h2><span class="bkl-open" role="status" hidden></span></header>';
		$h      .= $table;
		$special = self::special();
		if ( $special ) {
			$h .= '<div class="bkl-special"><b>' . esc_html__( 'Holidays and special hours', 'bookalia' ) . '</b><dl>';
			foreach ( $special as $d ) {
				$h .= '<div><dt>' . esc_html( $d['day'] ) . '</dt><dd>' . esc_html( $d['text'] ) . '</dd></div>';
			}
			$h .= '</dl></div>';
		}
		return $h . '</article>';
	}

	/**
	 * The Find us card: a map-style panel with a pin (no outside map loads), the address,
	 * Directions, Call and Copy address, and parking notes.
	 *
	 * @param array  $main  Place.
	 * @param string $phone Business phone.
	 * @return string
	 */
	private static function find_card( array $main, string $phone ): string {
		if ( '' === $main['address'] && '' === $phone ) {
			return '';
		}
		$tel     = static fn( string $n ): string => 'tel:' . preg_replace( '/[^0-9+]/', '', $n );
		$parking = trim( (string) Settings::get( 'parking' ) );
		$h       = '<article class="bkl-card bkl-fcard"><header class="bkl-chead"><span class="bkl-cic">' . self::icon( 'pin' ) . '</span><h2 class="bkl-h2">' . esc_html__( 'Find us', 'bookalia' ) . '</h2></header>';
		if ( '' !== $main['address'] ) {
			$parts = array_map( 'trim', explode( ',', preg_replace( '/\s*\n\s*/', ', ', $main['address'] ), 2 ) );
			$h    .= '<div class="bkl-map" aria-hidden="true"><span class="bkl-pin">' . self::icon( 'pin' ) . '</span></div>';
			$h    .= '<address class="bkl-addr"><b>' . esc_html( $parts[0] ) . '</b>' . ( isset( $parts[1] ) && '' !== $parts[1] ? '<span>' . esc_html( $parts[1] ) . '</span>' : '' ) . '</address>';
		}
		$h .= '<div class="bkl-acts">';
		if ( '' !== $main['address'] ) {
			$h .= '<a class="bkl-act is-pri" href="' . esc_url( BusinessInfo::map_url( $main['address'] ) ) . '" data-addr="' . esc_attr( $main['address'] ) . '" target="_blank" rel="noopener noreferrer">' . self::icon( 'pin' ) . esc_html__( 'Directions', 'bookalia' ) . '</a>';
		}
		$call = '' !== $main['phone'] ? $main['phone'] : $phone;
		if ( '' !== $call ) {
			$h .= '<a class="bkl-act" href="' . esc_url( $tel( $call ) ) . '">' . self::icon( 'phone' ) . esc_html__( 'Call', 'bookalia' ) . '</a>';
		}
		if ( '' !== $main['address'] ) {
			$h .= '<button type="button" class="bkl-act bkl-copy" data-copy="' . esc_attr( $main['address'] ) . '" data-done="' . esc_attr__( 'Copied', 'bookalia' ) . '">' . self::icon( 'copy' ) . '<span>' . esc_html__( 'Copy address', 'bookalia' ) . '</span></button>';
		}
		$h .= '</div>';
		if ( '' !== $parking ) {
			$h .= '<p class="bkl-note"><b>' . esc_html__( 'Getting here', 'bookalia' ) . '</b>' . nl2br( esc_html( $parking ) ) . '</p>';
		}
		/**
		 * More at the end of the Find us card.
		 *
		 * @param string $html HTML, already escaped.
		 * @param array  $main Place.
		 */
		$h .= (string) apply_filters( 'bookalia_link_page_find_end', '', $main );
		return $h . '</article>';
	}

	/**
	 * The page parts inside a .bkf box: header, tiles, popular services, hours and Find us,
	 * then account links. The /book-with/ page and [bookalia_link_page] both use it.
	 *
	 * @param array $parts header, tiles, popular and info: false hides that part.
	 * @return string
	 */
	public static function body( array $parts = array() ): string {
		$parts = array_merge(
			array(
				'header'  => true,
				'tiles'   => true,
				'popular' => true,
				'info'    => true,
			),
			$parts
		);
		self::script();
		$biz   = self::business();
		$place = self::here();
		// ?service= and ?category= open the booking popup at that choice.
		$pre = array();
		foreach ( Popup::link_keys() as $key ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only fills the form, changes nothing.
			$id = isset( $_GET[ $key ] ) ? absint( wp_unslash( $_GET[ $key ] ) ) : 0;
			if ( $id ) {
				$pre[ $key ] = $id;
			}
		}
		$h = '<div class="bkf bkw bkl' . ( Shortcodes::site_headings() ? ' hsite' : '' ) . '"' . ( $pre ? ' data-open="' . esc_attr( (string) wp_json_encode( $pre ) ) . '"' : '' ) . '>';
		if ( $parts['header'] ) {
			$h .= '<header class="bkl-head bkw-lp-head' . ( '' !== $biz['cover'] ? ' has-cover' : '' ) . '">';
			if ( '' !== $biz['cover'] ) {
				$h .= '<img class="bkl-cover" src="' . esc_url( $biz['cover'] ) . '" alt="" fetchpriority="high">';
			}
			if ( '' !== $biz['logo'] ) {
				$h .= '<img class="bkl-logo" src="' . esc_url( $biz['logo'] ) . '" alt="" width="80" height="80">';
			}
			$h .= '<h1 class="bkl-name">' . esc_html( $biz['name'] ) . '</h1>';
			if ( '' !== $biz['line'] ) {
				$h .= '<p class="bkl-line">' . esc_html( $biz['line'] ) . '</p>';
			}
			/**
			 * The star rating under the name, when reviews exist. Return array{avg: float, count: int}.
			 *
			 * @param array|null $rating Null when there is none.
			 */
			$rating = apply_filters( 'bookalia_link_page_rating', null );
			if ( is_array( $rating ) && (int) ( $rating['count'] ?? 0 ) > 0 ) {
				$avg = number_format_i18n( (float) $rating['avg'], 1 );
				/* translators: 1: average stars, 2: number of reviews. */
				$h .= '<p class="bkl-rate">' . self::icon( 'star' ) . '<b>' . esc_html( $avg ) . '</b><span>' . esc_html( sprintf( _n( '%2$s review', '%2$s reviews', (int) $rating['count'], 'bookalia' ), $avg, number_format_i18n( (int) $rating['count'] ) ) ) . '</span></p>';
			}
			// Open now or closed (painted by the script).
			if ( ! empty( $place['hours'] ) ) {
				$h .= '<span class="bkl-open bkl-hopen" role="status" data-tz="' . esc_attr( $place['tz'] ) . '" data-week="' . esc_attr( (string) wp_json_encode( self::week( $place ) ) ) . '" hidden></span>';
			}
			$chips = '';
			if ( '' !== $biz['phone'] ) {
				$chips .= '<a class="bkl-chip" href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $biz['phone'] ) ) . '">' . self::icon( 'phone' ) . esc_html__( 'Call', 'bookalia' ) . '</a>';
			}
			$first = '' !== $place['address'] ? $place['address'] : $biz['address'];
			if ( '' !== $first && Settings::get( 'show_address' ) ) {
				$chips .= '<a class="bkl-chip" href="' . esc_url( BusinessInfo::map_url( $first ) ) . '" data-addr="' . esc_attr( $first ) . '" target="_blank" rel="noopener noreferrer">' . self::icon( 'pin' ) . esc_html__( 'Map', 'bookalia' ) . '</a>';
			}
			foreach ( Settings::socials() as $so ) {
				$chips .= '<a class="bkl-chip" data-social="' . esc_attr( $so['key'] ) . '" href="' . esc_url( $so['url'] ) . '" target="_blank" rel="noopener noreferrer">' . self::icon( 'instagram' === $so['key'] ? 'insta' : $so['key'] ) . esc_html( $so['label'] ) . '</a>';
			}
			if ( '' !== $chips ) {
				$h .= '<nav class="bkl-chips" aria-label="' . esc_attr__( 'Contact', 'bookalia' ) . '">' . $chips . '</nav>';
			}
			$h .= '</header>';
		}
		if ( $parts['tiles'] ) {
			$tiles = self::tiles();
			if ( $tiles ) {
				$h .= '<nav class="bkl-tiles" aria-label="' . esc_attr__( 'What would you like to do?', 'bookalia' ) . '">';
				foreach ( $tiles as $i => $t ) {
					$h .= self::tile( $t, 0 === $i );
				}
				$h .= '</nav>';
			}
			// The business's app: install it, and reminders for signed in customers. The script
			// leaves it empty when the app is installed already or the browser cannot install it.
			$h .= '<div class="bkf bkl-app" data-bookalia="app"></div>';
		}
		if ( $parts['popular'] ) {
			$h .= self::popular();
		}
		if ( $parts['info'] ) {
			$hours = Settings::get( 'show_hours' ) ? self::hours_card( $place ) : '';
			$find  = Settings::get( 'show_address' ) ? self::find_card( $place, $biz['phone'] ) : '';
			if ( '' !== $hours . $find ) {
				$h .= '<section class="bkl-info' . ( '' !== $hours && '' !== $find ? ' is-two' : '' ) . '">' . $hours . $find . '</section>';
			}
			$pages = new Pages\Pages();
			$links = '';
			$acct  = (string) $pages->url( 'my-account' );
			if ( '' !== $acct ) {
				/* translators: %s: business word for bookings. */
				$links .= '<a href="' . esc_url( $acct ) . '">' . esc_html( sprintf( __( 'Manage my %s', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) ) . '</a>';
				$links .= '<a href="' . esc_url( $acct ) . '">' . esc_html( is_user_logged_in() ? __( 'My account', 'bookalia' ) : __( 'Sign in', 'bookalia' ) ) . '</a>';
			}
			if ( Settings::get( 'credit' ) ) {
				$links .= '<a href="' . esc_url( 'https://getbookalia.com/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Booking by Bookalia', 'bookalia' ) . '</a>';
			}
			if ( '' !== $links ) {
				$h .= '<nav class="bkl-foot" aria-label="' . esc_attr__( 'Your account', 'bookalia' ) . '">' . $links . '</nav>';
			}
		}
		return $h . '</div>';
	}

	/**
	 * The small script for the open now pill, today's row, Copy
	 * address and Apple Maps on Apple phones. Added once to the website script.
	 *
	 * @return void
	 */
	private static function script(): void {
		// Once per script list (a fresh list, like in tests, gets it again).
		static $done = 0;
		$list        = spl_object_id( wp_scripts() );
		if ( $done === $list && wp_script_is( Popup::HANDLE, 'enqueued' ) ) {
			return;
		}
		$done = $list;
		Shortcodes::enqueue();
		Popup::enqueue();
		$t  = array(
			/* translators: %s: closing time. */
			'open'   => __( 'Open now · closes %s', 'bookalia' ),
			/* translators: 1: day, 2: opening time. */
			'closed' => __( 'Closed · opens %1$s %2$s', 'bookalia' ),
			'shut'   => __( 'Closed', 'bookalia' ),
			'today'  => __( 'today', 'bookalia' ),
			'clock'  => (string) get_option( 'time_format', 'g:i a' ),
			'days'   => array_map( static fn( $w ) => (string) wp_date( 'D', strtotime( 'monday this week' ) + $w * DAY_IN_SECONDS, new \DateTimeZone( 'UTC' ) ), range( 0, 6 ) ),
		);
		$js = '(function(){var T=' . wp_json_encode( $t ) . ';'
			. 'function hm(s){var p=s.split(":");return +p[0]*60+ +p[1];}'
			. 'function fmt(s){var p=s.split(":"),h=+p[0],m=p[1];if(/[aAgh]/.test(T.clock)&&!/H|G/.test(T.clock)){var a=h>=12?"pm":"am";h=h%12||12;return h+":"+m+" "+a;}return (h<10?"0":"")+h+":"+m;}'
			. 'function now(tz){try{var d=new Date(new Date().toLocaleString("en-US",{timeZone:tz}));return d;}catch(e){return new Date();}}'
			. 'function state(week,tz){var d=now(tz||undefined);var w=(d.getDay()+6)%7,m=d.getHours()*60+d.getMinutes();var today=week[w]||[],open=null;today.forEach(function(r){if(m>=hm(r[0])&&m<hm(r[1]))open=r;});'
			. 'if(open){return{w:w,open:true,text:T.open.replace("%s",fmt(open[1]))};}var txt=T.shut;for(var i=0;i<8;i++){var dd=(w+i)%7,list=week[dd]||[];var next=list.filter(function(r){return i>0||hm(r[0])>m;})[0];if(next){txt=T.closed.replace("%1$s",i===0?T.today:T.days[dd]).replace("%2$s",fmt(next[0]));break;}}return{w:w,open:false,text:txt};}'
			. 'function pill(el,st){if(!el)return;el.textContent=st.text;el.className=el.className.replace(/ ?is-(open|closed)/g,"")+(st.open?" is-open":" is-closed");el.hidden=false;}'
			. 'function paint(dl){var card=dl.closest(".bkl-hcard");var st=state(JSON.parse(dl.getAttribute("data-week")||"[]"),dl.getAttribute("data-tz"));'
			. 'dl.querySelectorAll("[data-day]").forEach(function(r){r.classList.toggle("is-today",+r.getAttribute("data-day")===st.w);});pill(card&&card.querySelector(".bkl-open"),st);}'
			. 'function start(){document.querySelectorAll(".bkl-hours").forEach(function(dl){if(!dl.hidden)paint(dl);dl.addEventListener("bookalia:show",function(){paint(dl);});});'
			. 'document.querySelectorAll(".bkl-hopen").forEach(function(el){try{pill(el,state(JSON.parse(el.getAttribute("data-week")||"[]"),el.getAttribute("data-tz")));}catch(e){}});'
			. 'document.querySelectorAll(".bkl-cat").forEach(function(b){b.addEventListener("click",function(){var sec=b.closest(".bkl-pop"),g=b.getAttribute("data-group");sec.querySelectorAll(".bkl-cat").forEach(function(x){x.setAttribute("aria-selected",x===b?"true":"false");});sec.querySelectorAll(".bkl-svc").forEach(function(a){a.hidden=""!==g&&a.getAttribute("data-group")!==g;});});});'
			. 'document.querySelectorAll(".bkl-copy").forEach(function(b){b.addEventListener("click",function(){var s=b.querySelector("span"),old=s.textContent;var ok=function(){s.textContent=b.getAttribute("data-done");setTimeout(function(){s.textContent=old;},2000);};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(b.getAttribute("data-copy")).then(ok,function(){});}else{var t=document.createElement("textarea");t.value=b.getAttribute("data-copy");document.body.appendChild(t);t.select();try{document.execCommand("copy");ok();}catch(e){}t.remove();}});});'
			. 'var pre=document.querySelector(".bkl[data-open]");if(pre&&window.bookaliaOpenPopup){try{window.bookaliaOpenPopup(JSON.parse(pre.getAttribute("data-open")));}catch(e){}}'
			. 'if(/iPhone|iPad|Macintosh/.test(navigator.userAgent)){document.querySelectorAll(".bkl [data-addr]").forEach(function(a){a.href="https://maps.apple.com/?q="+encodeURIComponent(a.getAttribute("data-addr"));});}}'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",start);}else{start();}})();';
		wp_add_inline_script( Popup::HANDLE, $js );
	}

	/**
	 * The whole page.
	 *
	 * @return string
	 */
	public static function html(): string {
		$biz   = self::business();
		$body  = self::body();
		$title = sprintf( /* translators: %s: business name. */ __( 'Book with %s', 'bookalia' ), $biz['name'] );
		$desc  = '' !== $biz['line'] ? $biz['line'] : sprintf( /* translators: %s: business name. */ __( 'See free times and book with %s online.', 'bookalia' ), $biz['name'] );
		$url   = Settings::url();

		ob_start();
		wp_print_styles( wp_styles()->queue );
		$styles = (string) ob_get_clean();
		ob_start();
		wp_print_scripts( wp_scripts()->queue );
		$scripts = (string) ob_get_clean();

		$accent = sanitize_hex_color( $biz['accent'] );
		$accent = $accent ? $accent : SiteLook::theme_accent();
		$vars   = function_exists( 'wp_get_global_stylesheet' ) ? (string) wp_get_global_stylesheet( array( 'variables' ) ) : '';

		$h  = '<!DOCTYPE html><html ' . get_language_attributes() . '><head>';
		$h .= '<meta charset="' . esc_attr( (string) get_option( 'blog_charset' ) ) . '">';
		$h .= '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">';
		$h .= '<title>' . esc_html( $title ) . '</title>';
		$h .= '<meta name="description" content="' . esc_attr( $desc ) . '">';
		if ( Settings::get( 'noindex' ) ) {
			$h .= '<meta name="robots" content="noindex">';
		}
		$h .= '<link rel="canonical" href="' . esc_url( $url ) . '">';
		$h .= '<meta property="og:type" content="website">';
		$h .= '<meta property="og:title" content="' . esc_attr( $title ) . '">';
		$h .= '<meta property="og:description" content="' . esc_attr( $desc ) . '">';
		$h .= '<meta property="og:url" content="' . esc_url( $url ) . '">';
		$h .= '<meta property="og:site_name" content="' . esc_attr( $biz['name'] ) . '">';
		if ( '' !== $biz['logo'] ) {
			$h .= '<meta property="og:image" content="' . esc_url( $biz['logo'] ) . '">';
			$h .= '<link rel="icon" href="' . esc_url( $biz['logo'] ) . '">';
		}
		$h .= '<meta name="twitter:card" content="summary">';
		$h .= '<meta name="theme-color" content="' . esc_attr( $accent ) . '">';
		// The theme's colour and font variables, the website styles, then this page's own styles,
		// all printed by WordPress from handles with inline CSS.
		if ( '' !== $vars ) {
			$h .= \Bookalia\Core\InlineAssets::style( 'bookalia-link-vars', wp_strip_all_tags( $vars ) );
		}
		$h  .= $styles;
		$own = 'bookalia' === Settings::get( 'look' );
		$h  .= \Bookalia\Core\InlineAssets::style( 'bookalia-link', self::css( $accent, $own ) );
		$h  .= '</head><body class="bklink' . ( $own ? ' bkl-own' : '' ) . ( \Bookalia\I18n\Languages::is_rtl() ? ' rtl' : '' ) . '">';
		$h  .= '<main class="bkl-wrap">' . $body . '</main>';
		$h  .= $scripts;
		$h  .= '</body></html>';
		return $h;
	}

	/**
	 * Page styles for the page on its own (no theme around it). The parts are styled in widgets.css.
	 *
	 * @param string $accent Brand colour.
	 * @param bool   $own    Bookalia's own look instead of the theme's colours and fonts.
	 * @return string
	 */
	private static function css( string $accent, bool $own = false ): string {
		if ( $own ) {
			return ':root{--bkl-ac:' . $accent . ';color-scheme:light}'
				. '*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}'
				. 'body{margin:0;background:color-mix(in srgb,var(--bkl-ac) 5%,#fafafc);color:#16152b;font-family:"Plus Jakarta Sans",-apple-system,BlinkMacSystemFont,"Segoe UI",system-ui,sans-serif;line-height:1.5}'
				. '.bkl-wrap{max-width:880px;margin:0 auto;padding:28px 16px 40px}'
				. '.bkl-wrap .bkf{--bkf-ac:var(--bkl-ac);--bkf-on:' . SiteLook::on( $accent ) . ';--bkf-bg:#fff;--bkf-hf:"Plus Jakarta Sans",sans-serif;font-family:"Plus Jakarta Sans",sans-serif}';
		}
		return ':root{--bkl-ac:' . $accent . ';color-scheme:light}'
			. '*{box-sizing:border-box}html{-webkit-text-size-adjust:100%}'
			. 'body{margin:0;background:color-mix(in srgb,var(--bkl-ac) 5%,#fafafc);color:#16152b;font-family:var(--wp--preset--font-family--body,"Plus Jakarta Sans",-apple-system,BlinkMacSystemFont,"Segoe UI",system-ui,sans-serif);line-height:1.5}'
			. '.bkl-wrap{max-width:880px;margin:0 auto;padding:28px 16px 40px}'
			. '.bkl-wrap .bkf{--bkf-ac:var(--wp--preset--color--primary,var(--bkl-ac));--bkf-bg:#fff}';
	}
}
