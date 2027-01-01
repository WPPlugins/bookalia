<?php
/**
 * Fonts and colours for the website parts (Customize, Booking form, Look).
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

defined( 'ABSPATH' ) || exit;

/**
 * Three looks: follow the theme (the default), the Bookalia look, or the owner's own colours,
 * corners and fonts. The look is for the booking form and every other part; the customer account
 * panel (portal, sign in, register, reset) can use the same look or its own (portal_* keys). Fonts are only the theme's own fonts or the bundled Plus Jakarta Sans,
 * so nothing loads from outside. The CSS loads only with Bookalia's parts.
 */
final class SiteLook {

	public const OPTION = 'bookalia_site_look';

	/**
	 * Website parts that belong to the customer account panel and use its colours.
	 */
	public const PORTAL_VIEWS = array( 'portal', 'login', 'register', 'reset' );

	/**
	 * Colour keys the account panel can set for itself.
	 */
	private const PORTAL_COLOURS = array( 'portal_accent', 'portal_background', 'portal_text', 'portal_button' );

	/**
	 * Option of the old free-form CSS box, removed in 0.9.11. Kept only so the upgrade can delete it.
	 */
	public const OLD_CSS_OPTION = 'bookalia_custom_css';

	/**
	 * The bundled heading and body font, with fall backs.
	 */
	private const JAKARTA = '"Plus Jakarta Sans", -apple-system, BlinkMacSystemFont, "Segoe UI", system-ui, Tahoma, "Noto Sans", sans-serif';

	/**
	 * Default values.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$defaults = array(
			'mode'              => 'theme',
			'accent'            => '',
			'background'        => '',
			'text'              => '',
			'button'            => '',
			'radius'            => 12,
			'heading_font'      => 'jakarta',
			'body_font'         => 'theme',
			// The account panel starts in the Bookalia look: the Bookalia accent (orange unless changed).
			'portal_mode'       => 'bookalia',
			'portal_accent'     => '',
			'portal_background' => '',
			'portal_text'       => '',
			'portal_button'     => '',
			'portal_radius'     => 12,
			// Space for the site's sticky header: "auto" finds it on the page, or a height in px.
			'sticky_top'        => 'auto',
		);
		/**
		 * Filters the website look settings and their default values. An add-on can add keys
		 * of its own here; it cleans them with bookalia_site_look_clean.
		 *
		 * @param array<string, mixed> $extra Extra keys and their defaults.
		 */
		$extra = (array) apply_filters( 'bookalia_site_look_defaults', array() );
		return array_merge( $extra, $defaults );
	}

	/**
	 * The saved look.
	 *
	 * @return array<string, mixed>
	 */
	public static function get(): array {
		$saved = get_option( self::OPTION, array() );
		return self::clean( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Clean values: known choices, real colours, a sane radius, allowed fonts. Bad values fall back.
	 *
	 * @param array $values Values.
	 * @return array<string, mixed>
	 */
	public static function clean( array $values ): array {
		$out  = self::defaults();
		$mode = isset( $values['mode'] ) && is_string( $values['mode'] ) ? $values['mode'] : '';
		if ( in_array( $mode, array( 'theme', 'bookalia', 'custom' ), true ) ) {
			$out['mode'] = $mode;
		}
		foreach ( array( 'accent', 'background', 'text', 'button' ) as $key ) {
			if ( ! isset( $values[ $key ] ) || ! is_string( $values[ $key ] ) ) {
				continue;
			}
			$color = (string) sanitize_hex_color( trim( $values[ $key ] ) );
			if ( '' !== $color || 'accent' !== $key ) {
				$out[ $key ] = '' !== $color ? strtolower( $color ) : '';
			}
		}
		if ( isset( $values['radius'] ) && is_numeric( $values['radius'] ) ) {
			$out['radius'] = max( 0, min( 32, (int) $values['radius'] ) );
		}
		$portal = isset( $values['portal_mode'] ) && is_string( $values['portal_mode'] ) ? $values['portal_mode'] : '';
		if ( in_array( $portal, array( 'same', 'theme', 'bookalia', 'custom' ), true ) ) {
			$out['portal_mode'] = $portal;
		}
		foreach ( self::PORTAL_COLOURS as $key ) {
			if ( isset( $values[ $key ] ) && is_string( $values[ $key ] ) ) {
				$out[ $key ] = strtolower( (string) sanitize_hex_color( trim( $values[ $key ] ) ) );
			}
		}
		if ( isset( $values['portal_radius'] ) && is_numeric( $values['portal_radius'] ) ) {
			$out['portal_radius'] = max( 0, min( 32, (int) $values['portal_radius'] ) );
		}
		if ( isset( $values['sticky_top'] ) ) {
			$out['sticky_top'] = self::clean_sticky_top( $values['sticky_top'] );
		}
		$fonts = wp_list_pluck( self::fonts(), 'value' );
		foreach ( array( 'heading_font', 'body_font' ) as $key ) {
			if ( isset( $values[ $key ] ) && in_array( $values[ $key ], $fonts, true ) ) {
				$out[ $key ] = (string) $values[ $key ];
			}
		}
		/**
		 * Filters the cleaned website look, so an add-on can clean the keys it added.
		 *
		 * @param array<string, mixed> $out    Clean values.
		 * @param array                $values Values as given.
		 */
		$filtered = apply_filters( 'bookalia_site_look_clean', $out, $values );
		return is_array( $filtered ) ? array_merge( $out, array_intersect_key( $filtered, $out ) ) : $out;
	}

	/**
	 * Save the look. Keys left out keep their value.
	 *
	 * @param array $values Values.
	 * @return array<string, mixed>
	 */
	public static function save( array $values ): array {
		$look = self::clean( array_merge( self::get(), $values ) );
		update_option( self::OPTION, $look, false );
		return $look;
	}

	/**
	 * Fonts the owner can pick: the theme's font, Plus Jakarta Sans and the theme's own font list.
	 *
	 * @return array<int, array{value: string, label: string}>
	 */
	public static function fonts(): array {
		$out      = array(
			array(
				'value' => 'theme',
				'label' => __( 'Your theme font', 'bookalia' ),
			),
			array(
				'value' => 'jakarta',
				'label' => 'Plus Jakarta Sans',
			),
		);
		$families = function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings( array( 'typography', 'fontFamilies' ) ) : array();
		foreach ( array( 'theme', 'custom' ) as $origin ) {
			foreach ( (array) ( $families[ $origin ] ?? array() ) as $family ) {
				$slug = isset( $family['slug'] ) ? sanitize_key( (string) $family['slug'] ) : '';
				if ( '' !== $slug ) {
					$out[] = array(
						'value' => 'preset-' . $slug,
						'label' => sanitize_text_field( (string) ( $family['name'] ?? $slug ) ),
					);
				}
			}
		}
		return $out;
	}

	/**
	 * CSS value for a font choice.
	 *
	 * @param string $font Font choice.
	 * @return string
	 */
	private static function font_css( string $font ): string {
		if ( 'jakarta' === $font ) {
			return self::JAKARTA;
		}
		if ( str_starts_with( $font, 'preset-' ) ) {
			return 'var(--wp--preset--font-family--' . sanitize_key( substr( $font, 7 ) ) . ')';
		}
		return 'inherit';
	}

	/**
	 * The theme's main colour as a hex value: the block theme palette's primary
	 * colour (the same order as --bkf-ac in front.css), else Elementor's primary, else the Bookalia accent. Pages Bookalia prints on
	 * their own (the booking link page) use it, so they never fall back to a fixed purple.
	 *
	 * @return string
	 */
	public static function theme_accent(): string {
		$by_slug = array();
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$palette = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
			foreach ( is_array( $palette ) ? $palette : array() as $c ) {
				if ( isset( $c['slug'], $c['color'] ) ) {
					$by_slug[ (string) $c['slug'] ] = (string) $c['color'];
				}
			}
			$hex = isset( $by_slug['primary'] ) ? sanitize_hex_color( $by_slug['primary'] ) : null;
			if ( $hex ) {
				return $hex;
			}
		}
		$kit = get_option( 'elementor_active_kit' );
		if ( $kit ) {
			$colors = get_post_meta( (int) $kit, '_elementor_page_settings', true );
			foreach ( (array) ( $colors['system_colors'] ?? array() ) as $c ) {
				if ( 'primary' === ( $c['_id'] ?? '' ) && sanitize_hex_color( (string) ( $c['color'] ?? '' ) ) ) {
					return (string) $c['color'];
				}
			}
		}
		// Themes without a primary colour (like Twenty Twenty-Five): their accent, else their text colour.
		foreach ( array( 'accent', 'contrast' ) as $slug ) {
			$hex = isset( $by_slug[ $slug ] ) ? sanitize_hex_color( $by_slug[ $slug ] ) : null;
			if ( $hex ) {
				return $hex;
			}
		}
		return self::bookalia_accent();
	}

	/**
	 * The last colour for website parts when the theme gives none (classic themes): the owner's
	 * accent from Settings, Look once they changed it, else a dark ink. Never the untouched
	 * default on someone's website.
	 *
	 * @return string Hex colour.
	 */
	public static function website_fallback(): string {
		$own = self::bookalia_accent();
		return ! \Bookalia\Admin\Appearance::is_default( $own ) ? $own : '#15142B';
	}

	/**
	 * The accent from Settings, General, Look (the admin brand colour).
	 *
	 * @return string Hex colour.
	 */
	public static function bookalia_accent(): string {
		$hex = class_exists( \Bookalia\Admin\Appearance::class ) ? sanitize_hex_color( (string) ( \Bookalia\Admin\Appearance::get()['accent'] ?? '' ) ) : '';
		return $hex ? $hex : \Bookalia\Admin\Appearance::DEFAULT_ACCENT;
	}

	/**
	 * The one Bookalia colour for the front desk, the installed apps and Bookalia's own pages:
	 * the accent from Settings, General, Look. Only while that is still the untouched
	 * default, the theme's main colour is used instead.
	 *
	 * @return string Hex colour.
	 */
	public static function brand_accent(): string {
		$own = self::bookalia_accent();
		if ( ! \Bookalia\Admin\Appearance::is_default( $own ) ) {
			return $own;
		}
		$theme = self::theme_accent();
		return '' !== $theme ? $theme : $own;
	}

	/**
	 * The colour for pages Bookalia prints on its own (booking link page, pay page, apps): the
	 * website accent when the owner set their own website colours, else the one Bookalia accent.
	 *
	 * @param string $brand Not used any more (kept for older callers).
	 * @return string Hex colour.
	 */
	public static function page_accent( string $brand = '' ): string {
		unset( $brand );
		$site = self::get();
		if ( 'custom' === $site['mode'] && '' !== (string) $site['accent'] ) {
			return (string) $site['accent'];
		}
		return self::brand_accent();
	}

	/**
	 * Dark or light text that reads well on a colour.
	 *
	 * @param string $hex Colour like #aabbcc.
	 * @return string
	 */
	public static function on( string $hex ): string {
		// White on strong colours (orange, pink, blue), dark only on light ones (cream, yellow).
		$hex = ltrim( (string) sanitize_hex_color( $hex ), '#' );
		// A short colour like #fc0 is #ffcc00.
		$hex = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
		$rgb = sscanf( $hex, '%02x%02x%02x' );
		if ( ! is_array( $rgb ) || 3 !== count( array_filter( $rgb, 'is_int' ) ) ) {
			return '#fff';
		}
		$l = 0.0;
		foreach ( array( 0.2126, 0.7152, 0.0722 ) as $i => $w ) {
			$c  = $rgb[ $i ] / 255;
			$l += $w * ( $c <= 0.03928 ? $c / 12.92 : ( ( $c + 0.055 ) / 1.055 ) ** 2.4 );
		}
		return $l > 0.36 ? '#15142b' : '#fff';
	}

	/**
	 * The CSS for a look. Empty when it follows the theme.
	 *
	 * @param array|null $look Look values, or the saved look.
	 * @return string
	 */
	public static function css( ?array $look = null ): string {
		$look = null === $look ? self::get() : self::clean( $look );
		$css  = self::css_for( $look, '.bkf.bkf' );
		/**
		 * Filters extra CSS for the website look, added after the form's own look. An add-on
		 * can set CSS variables for the keys it added. Return safe CSS only.
		 *
		 * @param string               $extra Extra CSS.
		 * @param array<string, mixed> $look  Clean look values.
		 */
		$css .= (string) apply_filters( 'bookalia_site_look_css', '', $look );
		if ( 'same' === $look['portal_mode'] ) {
			return $css;
		}
		// The account panel's own look, on its parts only (.bkf-p), after the form's look.
		$root   = '.bkf.bkf.bkf-p';
		$portal = array_merge(
			$look,
			array(
				'mode'       => $look['portal_mode'],
				'accent'     => $look['portal_accent'],
				'background' => $look['portal_background'],
				'text'       => $look['portal_text'],
				'button'     => $look['portal_button'],
				'radius'     => $look['portal_radius'],
			)
		);
		if ( 'custom' === $look['mode'] && 'custom' !== $portal['mode'] ) {
			// Undo the form's own colours on the account panel, so it follows its own choice.
			$css .= $root . '{background-color:transparent;color:inherit;--bkf-r:14px;--bkf-hf:inherit;}';
			$css .= "{$root} .bkf-go,{$root} a.bkf-go,{$root} .bkf-btn.pri{background:var(--bkf-ac);border-color:var(--bkf-ac);color:var(--bkf-on);}";
		}
		return $css . self::css_for( $portal, $root );
	}

	/**
	 * The CSS for one look on one root selector. Empty never: the theme look sets the accent.
	 *
	 * @param array  $look Clean look values.
	 * @param string $root Root selector.
	 * @return string
	 */
	private static function css_for( array $look, string $root ): string {
		if ( 'bookalia' === $look['mode'] ) {
			// The Bookalia look uses the owner's accent colour from Settings, Look (never a fixed purple).
			$accent = \Bookalia\Admin\Appearance::get()['accent'];
			return $root . '{--bkf-ac:' . $accent . ';--bkf-on:' . self::on( $accent ) . ';--bkf-card:rgba(255,255,255,.7);--bkf-hf:' . self::JAKARTA . ';font-family:' . self::JAKARTA . ';}';
		}
		if ( 'custom' !== $look['mode'] ) {
			// Theme look: the theme's main colour, else the Bookalia accent (never a fixed colour).
			return $root . '{--bkf-ac:var(--wp--preset--color--primary,var(--e-global-color-primary,var(--wp--preset--color--accent,var(--wp--preset--color--contrast,' . self::website_fallback() . '))));}';
		}
		if ( '' === (string) $look['accent'] ) {
			$look['accent'] = self::brand_accent();
		}
		$vars = array(
			'--bkf-ac:' . $look['accent'],
			'--bkf-on:' . self::on( $look['accent'] ),
			'--bkf-r:' . (int) $look['radius'] . 'px',
			'--bkf-hf:' . self::font_css( $look['heading_font'] ),
		);
		if ( '' !== $look['background'] ) {
			$vars[] = '--bkf-bg:' . $look['background'];
			$vars[] = 'background-color:' . $look['background'];
		}
		if ( '' !== $look['text'] ) {
			$vars[] = 'color:' . $look['text'];
		}
		if ( 'theme' !== $look['body_font'] ) {
			$vars[] = 'font-family:' . self::font_css( $look['body_font'] );
		}
		$css    = $root . '{' . implode( ';', $vars ) . ';}';
		$button = '' !== $look['button'] ? $look['button'] : $look['accent'];
		$css   .= "{$root} .bkf-go,{$root} a.bkf-go,{$root} .bkf-btn.pri{background:{$button};border-color:{$button};color:" . self::on( $button ) . ';}';
		$small  = (int) $look['radius'];
		$big    = (int) round( $small * 1.4 );
		$css   .= "{$root} .bkf-go,{$root} .bkf-btn,{$root} .bkf-in,{$root} .bkf-slot,{$root} .bkf-cd,{$root} .bkf-pay,{$root} .bkf-pcard{border-radius:{$small}px;}";
		$css   .= "{$root} .bkf-card,{$root} .bkf-st{border-radius:{$big}px;}";
		return $css;
	}

	/**
	 * Whether the look uses Plus Jakarta Sans, so the bundled font file must load.
	 *
	 * @return bool
	 */
	public static function needs_font(): bool {
		$look = self::get();
		return 'bookalia' === $look['mode'] || 'bookalia' === $look['portal_mode'] || ( in_array( 'custom', array( $look['mode'], $look['portal_mode'] ), true ) && in_array( 'jakarta', array( $look['heading_font'], $look['body_font'] ), true ) );
	}

	/**
	 * Add the look after the website styles. Runs only where Bookalia's parts load.
	 *
	 * @param string $handle Handle of the website stylesheet.
	 * @return void
	 */
	public static function add_styles( string $handle ): void {
		$look = self::css();
		if ( '' !== $look ) {
			wp_add_inline_style( $handle, '/* bookalia-look */' . self::shield( $look ) );
		}
	}

	/**
	 * The theme shield for the look CSS made here (the website CSS gets it at build
	 * time, see bin/postcss-theme-shield.js). Next to each plain background or color it adds the same
	 * value as --bkf-b or --bkf-c, which the shield rule paints buttons and fields from, so the
	 * owner's colours win over the theme and over our own defaults.
	 *
	 * @param string $css CSS.
	 * @return string
	 */
	public static function shield( string $css ): string {
		return (string) preg_replace_callback(
			'/(?<![-\w])(background-color|background|color)\s*:\s*([^;{}]+?)\s*(!important)?\s*(?=[;}])/i',
			static function ( array $m ): string {
				$prop  = strtolower( $m[1] );
				$value = trim( $m[2] );
				$imp   = empty( $m[3] ) ? '' : ' !important';
				if ( preg_match( '/^(inherit|initial|unset|revert|revert-layer)$/i', $value ) ) {
					return $m[0];
				}
				if ( 'color' !== $prop ) {
					if ( preg_match( '/url\(|gradient\(|image-set\(/i', $value ) ) {
						return $m[0];
					}
					$flat = (string) preg_replace( '/\([^()]*(\([^()]*\)[^()]*)*\)/', '()', $value );
					if ( preg_match( '/\s/', $flat ) ) {
						return $m[0];
					}
					$value = 'none' === strtolower( $value ) ? 'transparent' : $value;
					return $m[0] . ';--bkf-b:' . $value . $imp;
				}
				return $m[0] . ';--bkf-c:' . $value . $imp;
			},
			$css
		);
	}

	/**
	 * What the website script needs: the look, so it keeps the chosen background.
	 *
	 * @return array<string, string>
	 */
	public static function for_js(): array {
		$look = self::get();
		return array(
			'mode'      => (string) $look['mode'],
			'bg'        => 'custom' === $look['mode'] ? (string) $look['background'] : '',
			'portalBg'  => self::portal_bg( $look ),
			'stickyTop' => (string) $look['sticky_top'],
		);
	}

	/**
	 * The sticky header space: "auto", or a height in px from 0 to 300.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function clean_sticky_top( $value ): string {
		if ( is_numeric( $value ) && '' !== trim( (string) $value ) ) {
			return (string) max( 0, min( 300, (int) round( (float) $value ) ) );
		}
		return 'auto';
	}

	/**
	 * The account panel's own background, '' when it has none.
	 *
	 * @param array $look Clean look values.
	 * @return string
	 */
	public static function portal_bg( array $look ): string {
		if ( 'same' === $look['portal_mode'] ) {
			return 'custom' === $look['mode'] ? (string) $look['background'] : '';
		}
		return 'custom' === $look['portal_mode'] ? (string) $look['portal_background'] : '';
	}

	/**
	 * Everything for the admin screen.
	 *
	 * @return array<string, mixed>
	 */
	public static function for_admin(): array {
		return array_merge(
			self::get(),
			array(
				'fonts'    => self::fonts(),
				'defaults' => self::defaults(),
			)
		);
	}
}
