<?php
/**
 * The website shortcodes: booking form, booking pages, account pages, and the book
 * button, services grid and account link.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Each shortcode prints a small box that the website script (front-app) fills in, and
 * a plain message for people without JavaScript. The script and styles only load on
 * pages that use a shortcode. They follow the theme's fonts and colours.
 */
final class Shortcodes {

	public const HANDLE = 'bookalia-front';

	/**
	 * Script handle of Stripe.js.
	 */
	public const STRIPE_HANDLE = 'bookalia-stripe-js';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'add' ), 10 );
		add_filter( 'show_admin_bar', array( self::class, 'preview_bar' ) );
	}

	/**
	 * No admin bar inside the phone preview on Customize, Booking form and portal.
	 *
	 * @param bool $show Whether to show it.
	 * @return bool
	 */
	public static function preview_bar( $show ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only hides the admin bar, changes nothing.
		return isset( $_GET['bookalia_preview'] ) ? false : $show;
	}

	/**
	 * Add the shortcodes.
	 *
	 * @return void
	 */
	public static function add(): void {
		add_shortcode( 'bookalia_form', array( self::class, 'form' ) );
		add_shortcode( 'bookalia_confirmation', array( self::class, 'confirmation' ) );
		add_shortcode( 'bookalia_reschedule', array( self::class, 'reschedule' ) );
		add_shortcode( 'bookalia_cancel', array( self::class, 'cancel' ) );
		add_shortcode( 'bookalia_portal', array( self::class, 'portal' ) );
		add_shortcode( 'bookalia_login', array( self::class, 'login' ) );
		add_shortcode( 'bookalia_register', array( self::class, 'register_form' ) );
		add_shortcode( 'bookalia_reset_password', array( self::class, 'reset' ) );
		add_shortcode( 'bookalia_button', array( self::class, 'button' ) );
		add_shortcode( 'bookalia_services', array( self::class, 'services' ) );
		add_shortcode( 'bookalia_account', array( self::class, 'account' ) );
		add_shortcode( 'bookalia_business_info', array( self::class, 'business_info' ) );
		add_shortcode( 'bookalia_link_page', array( self::class, 'link_page' ) );
	}

	/**
	 * [bookalia_form service="" category="" hide_summary="" only_categories="" only_services=""
	 * hide_steps=""]. The only_* lists narrow the services tab; hide_steps skips steps that can
	 * fill themselves. Add-ons can add attributes. See Bookalia\Front\FormOptions.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function form( $atts ): string {
		$atts = shortcode_atts( FormOptions::defaults(), is_array( $atts ) ? $atts : array(), 'bookalia_form' );
		$data = FormOptions::from_atts( $atts );
		return self::mount( 'form', $data, sprintf( /* translators: %s: business word, like service or client. */ __( 'Loading the %s form…', 'bookalia' ), bookalia_term( 'booking' ) ) );
	}


	/**
	 * [bookalia_confirmation]: the booking from its private link.
	 *
	 * @return string
	 */
	public static function confirmation(): string {
		return self::mount( 'confirmed', array(), sprintf( /* translators: %s: business word, like service or client. */ __( 'Loading your %s…', 'bookalia' ), bookalia_term( 'booking' ) ) );
	}

	/**
	 * [bookalia_reschedule].
	 *
	 * @return string
	 */
	public static function reschedule(): string {
		return self::mount( 'reschedule', array(), sprintf( /* translators: %s: business word, like service or client. */ __( 'Loading your %s…', 'bookalia' ), bookalia_term( 'booking' ) ) );
	}

	/**
	 * [bookalia_cancel].
	 *
	 * @return string
	 */
	public static function cancel(): string {
		return self::mount( 'cancel', array(), sprintf( /* translators: %s: business word, like service or client. */ __( 'Loading your %s…', 'bookalia' ), bookalia_term( 'booking' ) ) );
	}

	/**
	 * [bookalia_portal]: the customer's account. Shows sign in when signed out.
	 *
	 * @return string
	 */
	public static function portal(): string {
		return self::mount( 'portal', array(), __( 'Loading your account…', 'bookalia' ) );
	}

	/**
	 * [bookalia_login].
	 *
	 * @return string
	 */
	public static function login(): string {
		return self::mount( 'login', array(), __( 'Loading…', 'bookalia' ) );
	}

	/**
	 * [bookalia_register].
	 *
	 * @return string
	 */
	public static function register_form(): string {
		return self::mount( 'register', array(), __( 'Loading…', 'bookalia' ) );
	}

	/**
	 * [bookalia_reset_password].
	 *
	 * @return string
	 */
	public static function reset(): string {
		return self::mount( 'reset', array(), __( 'Loading…', 'bookalia' ) );
	}

	/**
	 * The box the script fills in, and the script itself.
	 *
	 * @param string $view    Which part.
	 * @param array  $data    Settings for it.
	 * @param string $loading Text before the script runs.
	 * @return string
	 */
	public static function mount( string $view, array $data, string $loading ): string {
		self::enqueue();
		if ( 'form' === $view || 'portal' === $view ) {
			// Only the booking form and the account can take a card.
			self::stripe_script();
		}
		$html = sprintf(
			'<div class="bkf%5$s%6$s" data-bookalia="%1$s" data-options="%2$s"><p class="bkf-loading" role="status">%3$s</p><noscript><p>%4$s</p></noscript></div>',
			esc_attr( $view ),
			esc_attr( (string) wp_json_encode( $data ) ),
			esc_html( $loading ),
			esc_html( bookalia_text( 'form.turn_on_javascript', __( 'Please turn on JavaScript to book online.', 'bookalia' ) ) ),
			self::site_headings() ? ' hsite' : '',
			// The customer account parts use the account panel colours (Customize, Account panel).
			in_array( $view, SiteLook::PORTAL_VIEWS, true ) ? ' bkf-p' : ''
		);
		// Keep the space of the real part while the script loads, so the page does not jump.
		return Skeleton::wrap( $html );
	}

	/**
	 * Whether headings use the site font: when the owner picks it, or when the language is
	 * written in letters the Bookalia font does not have (Arabic, Chinese, Cyrillic and more).
	 *
	 * @return bool
	 */
	public static function site_headings(): bool {
		if ( 'site' === ( FormSettings::all()['headings'] ?? '' ) ) {
			return true;
		}
		$lang = strtolower( (string) strtok( \Bookalia\I18n\Languages::current(), '_' ) );
		return in_array( $lang, array( 'am', 'ar', 'be', 'bg', 'bn', 'el', 'fa', 'gu', 'he', 'hi', 'hy', 'ja', 'ka', 'kk', 'km', 'kn', 'ko', 'ky', 'lo', 'mk', 'ml', 'mn', 'mr', 'my', 'ne', 'pa', 'ps', 'ru', 'sd', 'si', 'sr', 'ta', 'te', 'th', 'ug', 'uk', 'ur', 'zh' ), true );
	}

	/**
	 * [bookalia_button service="" category="" extras="" date="" text=""
	 * mode="popup|page" style="primary|outline|text" size="small|medium|large" align="left|center|right"
	 * full_width="yes"]: a Book button. In popup mode it opens the booking form over the page,
	 * already at the next step when it names a service. Without JavaScript it is a link.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function button( $atts ): string {
		$atts = shortcode_atts(
			array(
				'text'         => '',
				'service'      => '',
				'category'     => '',
				'extras'       => '',
				'date'         => '',
				'hide_summary' => '',
				'mode'         => '',
				'style'        => '',
				'size'         => '',
				'align'        => '',
				'full_width'   => '',
			),
			$atts,
			'bookalia_button'
		);
		self::styles();
		$text    = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : __( 'Book now', 'bookalia' );
		$style   = self::pick( (string) $atts['style'], array( 'primary', 'outline', 'text' ), 'primary' );
		$size    = self::pick( (string) $atts['size'], array( 'small', 'medium', 'large' ), 'medium' );
		$align   = self::pick( (string) $atts['align'], array( 'left', 'center', 'right' ), '' );
		$classes = array( 'bkf-btn', 'bkf-bk', 'is-' . $style, 'is-' . $size );
		if ( 'primary' === $style ) {
			$classes[] = 'pri';
		}
		if ( self::yes( $atts['full_width'] ) ) {
			$classes[] = 'is-full';
		}
		return sprintf(
			'<div class="bkf bkf-bw%1$s"><a %2$s>%3$s</a></div>',
			'' !== $align ? ' at-' . esc_attr( $align ) : '',
			Popup::link_attrs( $atts, (string) $atts['mode'], implode( ' ', $classes ) ),
			esc_html( $text )
		);
	}

	/**
	 * [bookalia_services category="" limit="" mode="popup|page" text="" photos="" empty=""]: the services
	 * customers can book. Also takes the list filters from Bookalia\Front\Query (cat_in, cat_out,
	 * ids_in, ids_out, price_min, price_max, orderby, order, and add-on lists). "Book now" on each
	 * card opens the booking form for that service.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function services( $atts ): string {
		$filters = Query::from_atts( $atts );
		$atts    = shortcode_atts(
			array(
				'category' => '',
				'limit'    => '',
				'mode'     => '',
				'text'     => '',
				'photos'   => 'yes',
				'empty'    => '',
			),
			$atts,
			'bookalia_services'
		);
		self::styles();
		$limit    = absint( $atts['limit'] );
		$rows     = ( new \Bookalia\Services\ServiceRepository() )->online( absint( $atts['category'] ), $filters ? 0 : $limit );
		$currency = \Bookalia\Bookings\BookingService::currency();
		if ( $filters ) {
			if ( $limit && empty( $filters['limit'] ) ) {
				$filters['limit'] = $limit;
			}
			$rows = self::filter_services( $rows, $filters );
		}
		if ( ! $rows ) {
			$empty = '' !== trim( (string) $atts['empty'] ) ? (string) $atts['empty'] : sprintf( /* translators: %s: business word, like service or client. */ __( 'No %s to show yet.', 'bookalia' ), bookalia_term( 'service', 'plural' ) );
			return '<div class="bkf"><p>' . esc_html( $empty ) . '</p></div>';
		}
		$label  = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : __( 'Book now', 'bookalia' );
		$photos = ! in_array( strtolower( trim( (string) $atts['photos'] ) ), array( 'no', '0', 'false', 'off' ), true );
		$cards  = '';
		$parent = array();
		$names  = array();
		foreach ( ( new \Bookalia\Services\CategoryRepository() )->list()['items'] as $c ) {
			$parent[ $c['id'] ] = (int) $c['parent_id'];
			$names[ $c['id'] ]  = \Bookalia\I18n\Multilingual::row( 'categories', (int) $c['id'], 'name', (string) $c['name'] );
		}
		$main_of = static function ( int $id ) use ( $parent ): int {
			return ! empty( $parent[ $id ] ) && isset( $parent[ $parent[ $id ] ] ) ? (int) $parent[ $id ] : $id;
		};
		$used    = array();
		foreach ( $rows as $row ) {
			$cat  = (int) ( $row['category_id'] ?? 0 );
			$main = $cat ? $main_of( $cat ) : 0;
			if ( $main ) {
				$used[ $main ] = $used[ $main ] ?? array();
				if ( $main !== $cat ) {
					$used[ $main ][ $cat ] = true;
				}
			}
		}
		foreach ( $rows as $row ) {
			$cat   = (int) ( $row['category_id'] ?? 0 );
			$main  = $cat ? $main_of( $cat ) : 0;
			$cents = (int) $row['price_cents'];
			$price = '';
			if ( (int) $row['show_price'] ) {
				$range = \Bookalia\Services\PriceRange::text( (int) ( $row['price_min_cents'] ?? 0 ), (int) ( $row['price_max_cents'] ?? 0 ), $currency );
				$price = '' !== $range ? $range : ( $cents ? \Bookalia\Services\Money::format( $cents, $currency ) : __( 'Free', 'bookalia' ) );
			}
			$photo = $photos && (int) $row['photo_id'] ? (string) wp_get_attachment_image(
				(int) $row['photo_id'],
				'medium_large',
				false,
				array(
					'class'   => 'bkf-svcph',
					'loading' => 'lazy',
					'alt'     => '',
				)
			) : '';
			/**
			 * Extra HTML at the top of a services grid card, like a sale badge. Return escaped HTML.
			 *
			 * @param string $html Badge HTML.
			 * @param array  $row  Service.
			 */
			$badge  = (string) apply_filters( 'bookalia_services_card_badge', '', $row );
			$cards .= sprintf(
				'<article class="bkf-svc bkw-card" data-cat="%1$s" data-sub="%2$s">%3$s</article>',
				esc_attr( (string) $main ),
				esc_attr( (string) ( $main !== $cat ? $cat : 0 ) ),
				self::card_inner(
					array(
						'title'   => (string) $row['name'],
						'minutes' => (int) $row['duration_min'],
						'price'   => $price,
						'text'    => (string) $row['description'],
						'photo'   => $photo,
						'badge'   => wp_kses_post( $badge ),
						'button'  => sprintf( '<a %1$s>%2$s</a>', Popup::link_attrs( array( 'service' => (int) $row['id'] ), (string) $atts['mode'], 'bkf-btn pri bkw-btn' ), esc_html( $label ) ),
					)
				)
			);
		}
		self::more_script();
		return '<div class="bkf bkf-sgrid bkw' . ( self::site_headings() ? ' hsite' : '' ) . '">' . self::category_chips( $used, $names ) . '<div class="bkf-svcs bkw-grid">' . $cards . '</div></div>';
	}


	/**
	 * Apply list filters to services: categories (with their subcategories), add-on filters,
	 * price, order (most booked uses booking counts) and how many.
	 *
	 * @param array $rows    Services.
	 * @param array $filters Clean filters.
	 * @return array
	 */
	public static function filter_services( array $rows, array $filters ): array {
		global $wpdb;
		$ids = array_map( 'intval', array_column( $rows, 'id' ) );
		if ( ! $ids ) {
			return array();
		}
		$parent = array();
		foreach ( ( new \Bookalia\Services\CategoryRepository() )->list()['items'] as $c ) {
			$parent[ (int) $c['id'] ] = (int) $c['parent_id'];
		}
		$count = array();
		if ( 'popularity' === ( $filters['orderby'] ?? '' ) && \Bookalia\Core\Migrations\Schema::exists( 'booking_items' ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia table, prepared.
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT service_id, COUNT(*) AS n FROM %i GROUP BY service_id', \Bookalia\Core\Migrations\Schema::table( 'booking_items' ) ), ARRAY_A ) as $c ) {
				$count[ (int) $c['service_id'] ] = (int) $c['n'];
			}
		}
		$map = array(
			'id'         => 'id',
			'name'       => 'name',
			'price'      => 'price_cents',
			// A service counts for its own category and the main category above it.
			'category'   => static function ( array $r ) use ( $parent ): array {
				$cat = (int) ( $r['category_id'] ?? 0 );
				return array_filter( array( $cat, (int) ( $parent[ $cat ] ?? 0 ) ) );
			},
			'popularity' => static function ( array $r ) use ( $count ): int {
				return $count[ (int) $r['id'] ] ?? 0;
			},
			'date'       => 'id',
		);
		/**
		 * Where the services grid finds each filter's value on a service. Add-ons can add the
		 * map keys of their own filters.
		 *
		 * @param array $map     Map key => field name or callable.
		 * @param array $filters Clean filters.
		 */
		$map = (array) apply_filters( 'bookalia_services_query_map', $map, $filters );
		return Query::apply( $rows, $filters, $map );
	}

	/**
	 * The inside of a website card: photo, title, length and price pills, a short text with
	 * "More", and a compact button. The services grid uses it, and add-ons can too.
	 *
	 * @param array $card title, minutes, price, text (plain), photo (escaped HTML), badge (escaped HTML),
	 *                    button (escaped HTML), sub (plain, a line under the title), chips (plain strings).
	 * @return string Escaped HTML.
	 */
	public static function card_inner( array $card ): string {
		$pills = '';
		if ( ! empty( $card['minutes'] ) ) {
			$pills .= '<span class="bkw-pill"><svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="12" cy="12" r="9"></circle><path d="M12 7v5l3 2"></path></svg>'
				/* translators: %d: minutes. */
				. esc_html( sprintf( __( '%d min', 'bookalia' ), (int) $card['minutes'] ) ) . '</span>';
		}
		if ( '' !== (string) ( $card['price'] ?? '' ) ) {
			$pills .= '<span class="bkw-pill is-price">' . esc_html( (string) $card['price'] ) . '</span>';
		}
		$chips = '';
		$list  = array_values( array_filter( array_map( 'strval', (array) ( $card['chips'] ?? array() ) ) ) );
		if ( $list ) {
			foreach ( array_slice( $list, 0, 3 ) as $chip ) {
				$chips .= '<li>' . esc_html( $chip ) . '</li>';
			}
			if ( count( $list ) > 3 ) {
				/* translators: %d: how many more. */
				$chips .= '<li class="is-more" title="' . esc_attr( implode( ', ', array_slice( $list, 3 ) ) ) . '">' . esc_html( sprintf( __( '+%d more', 'bookalia' ), count( $list ) - 3 ) ) . '</li>';
			}
			$chips = '<ul class="bkw-chips">' . $chips . '</ul>';
		}
		$text  = trim( wp_strip_all_tags( (string) ( $card['text'] ?? '' ) ) );
		$desc  = '' !== $text ? '<p class="bkw-desc">' . esc_html( wp_trim_words( $text, 60 ) ) . '</p><button type="button" class="bkw-more" hidden aria-expanded="false" data-less="' . esc_attr__( 'Less', 'bookalia' ) . '">' . esc_html__( 'More', 'bookalia' ) . '</button>' : '';
		$media = '' !== (string) ( $card['photo'] ?? '' ) ? '<div class="bkw-media">' . $card['photo'] . (string) ( $card['badge'] ?? '' ) . '</div>' : (string) ( $card['badge'] ?? '' );
		return $media . '<div class="bkw-body">'
			. ( (string) ( $card['head'] ?? '' ) )
			. '<h3 class="bkw-t">' . esc_html( (string) $card['title'] ) . '</h3>'
			. ( '' !== (string) ( $card['sub'] ?? '' ) ? '<p class="bkw-sub">' . esc_html( (string) $card['sub'] ) . '</p>' : '' )
			. ( '' !== $pills ? '<div class="bkw-pills">' . $pills . '</div>' : '' )
			// Detail rows with icons, already escaped by the caller (for example where a class happens).
			. ( (string) ( $card['details'] ?? '' ) )
			. $desc . $chips
			. ( '' !== (string) ( $card['button'] ?? '' ) ? '<div class="bkw-foot">' . $card['button'] . '</div>' : '' )
			. '</div>';
	}

	/**
	 * The few lines that show "More" on card texts that are cut short, and open them.
	 * Printed once, in the footer.
	 *
	 * @return void
	 */
	public static function more_script(): void {
		if ( wp_script_is( 'bookalia-more', 'enqueued' ) ) {
			return;
		}
		wp_register_script( 'bookalia-more', false, array(), BOOKALIA_VERSION, true );
		wp_enqueue_script( 'bookalia-more' );
		wp_add_inline_script(
			'bookalia-more',
			'(function(){function f(){document.querySelectorAll(".bkw-desc").forEach(function(p){var b=p.nextElementSibling;if(b&&b.classList.contains("bkw-more")&&!p.classList.contains("open")){b.hidden=p.scrollHeight<=p.clientHeight+2;}});}'
			. 'document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".bkw-more");if(!b){return;}var p=b.previousElementSibling,o=p.classList.toggle("open");b.setAttribute("aria-expanded",o?"true":"false");if(!b.getAttribute("data-more")){b.setAttribute("data-more",b.textContent);}b.textContent=o?b.getAttribute("data-less"):b.getAttribute("data-more");});'
			. 'if(document.readyState!=="loading"){f();}else{document.addEventListener("DOMContentLoaded",f);}window.addEventListener("load",f);window.addEventListener("resize",f);document.addEventListener("click",function(){setTimeout(f,0);});})();'
		);
	}

	/**
	 * Chips above the services grid: main categories, then a row of subcategories for each.
	 * Shown only when there is something to pick. A small script filters the cards.
	 *
	 * @param array<int, array<int, bool>> $used  Main category id => subcategory ids with services.
	 * @param array<int, string>           $names Category names by id.
	 * @return string
	 */
	private static function category_chips( array $used, array $names ): string {
		$has_subs = (bool) array_filter( $used );
		if ( count( $used ) < 2 && ! $has_subs ) {
			return '';
		}
		$chip = static function ( string $name, string $attr, bool $on ): string {
			return sprintf( '<button type="button" class="bkf-chip%1$s" aria-pressed="%2$s" %3$s>%4$s</button>', $on ? ' on' : '', $on ? 'true' : 'false', $attr, esc_html( $name ) );
		};
		$out  = '';
		if ( count( $used ) > 1 ) {
			$out .= '<div class="bkf-chips scroll" role="group" aria-label="' . esc_attr__( 'Categories', 'bookalia' ) . '">' . $chip( __( 'All', 'bookalia' ), 'data-pick-cat="0"', true );
			foreach ( array_keys( $used ) as $id ) {
				$out .= $chip( (string) ( $names[ $id ] ?? '' ), 'data-pick-cat="' . esc_attr( (string) $id ) . '"', false );
			}
			$out .= '</div>';
		}
		foreach ( $used as $id => $subs ) {
			if ( ! $subs ) {
				continue;
			}
			$hidden = count( $used ) > 1 ? ' hidden' : '';
			$out   .= '<div class="bkf-chips bkf-subchips scroll" role="group" data-subs-of="' . esc_attr( (string) $id ) . '" aria-label="' . esc_attr__( 'Subcategories', 'bookalia' ) . '"' . $hidden . '>' . $chip( __( 'All', 'bookalia' ), 'data-pick-sub="0"', true );
			foreach ( array_keys( $subs ) as $sub ) {
				$out .= $chip( (string) ( $names[ $sub ] ?? '' ), 'data-pick-sub="' . esc_attr( (string) $sub ) . '"', false );
			}
			$out .= '</div>';
		}
		self::grid_script();
		return $out;
	}

	/**
	 * The few lines that make the grid chips work. Printed once, in the footer.
	 *
	 * @return void
	 */
	private static function grid_script(): void {
		if ( wp_script_is( 'bookalia-grid', 'enqueued' ) ) {
			return;
		}
		wp_register_script( 'bookalia-grid', false, array(), BOOKALIA_VERSION, true );
		wp_enqueue_script( 'bookalia-grid' );
		wp_add_inline_script(
			'bookalia-grid',
			'document.addEventListener("click",function(e){var b=e.target.closest&&e.target.closest(".bkf-sgrid [data-pick-cat],.bkf-sgrid [data-pick-sub]");if(!b){return;}var g=b.closest(".bkf-sgrid"),row=b.parentNode,cat=g.getAttribute("data-cat")||"0",sub="0";'
			. 'row.querySelectorAll(".bkf-chip").forEach(function(x){x.classList.toggle("on",x===b);x.setAttribute("aria-pressed",x===b?"true":"false");});'
			. 'if(b.hasAttribute("data-pick-cat")){cat=b.getAttribute("data-pick-cat");g.setAttribute("data-cat",cat);g.querySelectorAll("[data-subs-of]").forEach(function(r){r.hidden=r.getAttribute("data-subs-of")!==cat;r.querySelectorAll(".bkf-chip").forEach(function(x,i){x.classList.toggle("on",!i);x.setAttribute("aria-pressed",!i?"true":"false");});});}'
			. 'else{sub=b.getAttribute("data-pick-sub");cat=row.getAttribute("data-subs-of");}'
			. 'g.querySelectorAll(".bkf-svc").forEach(function(c){c.hidden=!("0"===cat||c.getAttribute("data-cat")===cat)||!("0"===sub||c.getAttribute("data-sub")===sub);});});'
		);
	}

	/**
	 * [bookalia_business_info]: opening hours, address and phone.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function business_info( $atts ): string {
		return BusinessInfo::render( $atts );
	}

	/**
	 * [bookalia_link_page]: the booking link page inside any page.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function link_page( $atts ): string {
		return BusinessInfo::link_page( $atts );
	}

	/**
	 * [bookalia_account text=""]: a link to the customer's account.
	 *
	 * @param array|string $atts Attributes.
	 * @return string
	 */
	public static function account( $atts ): string {
		$atts = shortcode_atts( array( 'text' => '' ), $atts, 'bookalia_account' );
		self::enqueue();
		$text = '' !== trim( (string) $atts['text'] ) ? (string) $atts['text'] : ( is_user_logged_in() ? __( 'My account', 'bookalia' ) : __( 'Log in', 'bookalia' ) );
		$url  = ( new Pages\Pages() )->url( 'my-account' );
		return sprintf(
			'<div class="bkf bkf-p"><a class="bkf-acct" href="%1$s"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4 21a8 8 0 0 1 16 0"></path></svg><span>%2$s</span></a></div>',
			esc_url( $url ),
			esc_html( $text )
		);
	}

	/**
	 * Only the website styles, for buttons and cards that need no script until clicked.
	 *
	 * @return void
	 */
	public static function styles(): void {
		if ( wp_style_is( self::HANDLE, 'enqueued' ) || ! is_readable( BOOKALIA_PATH . 'assets/build/front.css' ) ) {
			return;
		}
		$asset_file = BOOKALIA_PATH . 'assets/build/front.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array();
		$version    = isset( $asset['version'] ) ? (string) $asset['version'] : BOOKALIA_VERSION;
		$fonts      = array();
		if ( ! self::site_headings() || SiteLook::needs_font() ) {
			wp_register_style( 'bookalia-font', BOOKALIA_URL . 'assets/fonts/fonts.css', array(), \Bookalia\Core\AssetVersion::of( 'assets/fonts/fonts.css' ) );
			$fonts[] = 'bookalia-font';
		}
		wp_enqueue_style( self::HANDLE, BOOKALIA_URL . 'assets/build/front.css', $fonts, $version );
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );
		// Customize, Booking form, Look: the chosen colours and fonts.
		// The loading placeholder, also for parts the script adds later (popups, steps).
		wp_add_inline_style( self::HANDLE, Skeleton::css() );
		SiteLook::add_styles( self::HANDLE );
	}

	/**
	 * Stripe's own script (Stripe.js), only for parts that take a card (the booking form, the
	 * account, the popup form and the card page), when the owner turned on Stripe with the card
	 * form on the site. Add-ons call it for their own payment parts. Never on pages with a
	 * private link in the address (link_in_address()). Stripe requires loading it from
	 * js.stripe.com, with no version in the address. It is listed under External services in
	 * readme.txt.
	 *
	 * @param bool $card_page The card page itself, whose address holds only its own pay link.
	 * @return void
	 */
	public static function stripe_script( bool $card_page = false ): void {
		$pay = \Bookalia\Payments\PaymentSettings::all();
		if ( empty( $pay['stripe_on'] ) || ! \Bookalia\Payments\StripeApi::on_site() || ( ! $card_page && self::link_in_address() ) ) {
			return;
		}
		// Stripe serves Stripe.js only from this exact address, with no version.
		wp_enqueue_script(
			self::STRIPE_HANDLE,
			'https://js.stripe.com/v3/',
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- No version: Stripe.js must load from this exact address.
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);
	}

	/**
	 * Whether this page can hold a private link in its address: the sign in, register, reset
	 * password, confirmation, reschedule and cancel pages, or any address with a booking link,
	 * sign in key or payment return key. Stripe's script never loads there, so it never sees
	 * them. None of these pages takes a card.
	 *
	 * @return bool
	 */
	private static function link_in_address(): bool {
		foreach ( array( 'token', 'key', 'login', 'btoken', 'bk_return', 'bk_verify' ) as $name ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checks whether a value is there; nothing is read or changed.
			if ( isset( $_GET[ $name ] ) ) {
				return true;
			}
		}
		if ( ! is_singular( 'page' ) ) {
			return false;
		}
		$id    = (int) get_queried_object_id();
		$pages = new Pages\Pages();
		foreach ( array( 'login', 'register', 'reset-password', 'booking-confirmed', 'reschedule', 'cancel-booking' ) as $key ) {
			if ( $id > 0 && $pages->page_id( $key ) === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Load the website script and styles once.
	 *
	 * @return void
	 */
	public static function enqueue(): void {
		if ( wp_script_is( self::HANDLE, 'enqueued' ) ) {
			return;
		}
		$asset_file = BOOKALIA_PATH . 'assets/build/front.asset.php';
		$asset      = is_readable( $asset_file ) ? require $asset_file : array();
		$deps       = isset( $asset['dependencies'] ) && is_array( $asset['dependencies'] ) ? $asset['dependencies'] : array( 'wp-element', 'wp-i18n' );
		$version    = isset( $asset['version'] ) ? (string) $asset['version'] : BOOKALIA_VERSION;

		self::styles();
		wp_enqueue_script( self::HANDLE, BOOKALIA_URL . 'assets/build/front.js', $deps, $version, true );
		wp_set_script_translations( self::HANDLE, 'bookalia' );

		/**
		 * The website script is on the page. Add-ons can add their form steps here.
		 */
		do_action( 'bookalia_front_enqueue' );
		wp_add_inline_script(
			self::HANDLE,
			'window.bookaliaFront = ' . wp_json_encode(
				array_merge(
					array(
						'restUrl'  => esc_url_raw( rest_url( 'bookalia/v1/' ) ),
						'ajaxUrl'  => esc_url_raw( admin_url( 'admin-ajax.php' ) ),
						'locale'   => \Bookalia\I18n\Languages::html_lang(),
						'dir'      => \Bookalia\I18n\Languages::is_rtl() ? 'rtl' : 'ltr',
						'lang'     => \Bookalia\I18n\Multilingual::lang(),
						'signedIn' => is_user_logged_in(),
						'nonce'    => is_user_logged_in() ? wp_create_nonce( 'wp_rest' ) : '',
						// Changes on every save, so a page from a cache can ask for the newest settings.
						'v'        => \Bookalia\Core\SiteCache::version(),
					),
					self::boot_settings()
				)
			) . ';',
			'before'
		);
	}

	/**
	 * The settings part of the website boot data: words, texts, formats and the look. A page from
	 * a cache may hold old ones, so public/fresh sends these again when they changed.
	 *
	 * @return array<string, mixed>
	 */
	public static function boot_settings(): array {
		return array(
			'business' => self::business(),
			'pages'    => self::page_urls(),
			'login'    => \Bookalia\Customers\LoginSettings::for_front(),
			'prefs'    => \Bookalia\Options\Registry::for_apps(),
			'terms'    => \Bookalia\I18n\Terms::for_js(),
			'texts'    => Texts::for_js(),
			'look'     => SiteLook::for_js(),
			'after'    => FormSettings::after_urls(),
			'confirm'  => (string) FormSettings::get( 'confirm_style' ),
			'geo'      => \Bookalia\Geo\GeoNames::ready(),
			'app'      => \Bookalia\Push\CustomerApp::for_js(),
		);
	}

	/**
	 * The business name.
	 *
	 * @return string
	 */
	private static function business(): string {
		$name = (string) \Bookalia\Core\Plugin::instance()->settings()->get( 'general', 'business_name' );
		return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * Addresses of the account pages.
	 *
	 * @return array<string, string>
	 */
	private static function page_urls(): array {
		$pages = new Pages\Pages();
		$out   = array();
		foreach ( array( 'book', 'my-account', 'login', 'register', 'reset-password' ) as $key ) {
			$out[ $key ] = $pages->url( $key );
		}
		return $out;
	}

	/**
	 * One of a few allowed words, or the default.
	 *
	 * @param string   $value    Value.
	 * @param string[] $allowed  Allowed words.
	 * @param string   $fallback Default.
	 * @return string
	 */
	private static function pick( string $value, array $allowed, string $fallback ): string {
		$value = strtolower( trim( $value ) );
		return in_array( $value, $allowed, true ) ? $value : $fallback;
	}

	/**
	 * A yes or no shortcode attribute.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function yes( $value ): bool {
		return in_array( strtolower( trim( (string) $value ) ), array( '1', 'yes', 'true', 'on' ), true );
	}
}
