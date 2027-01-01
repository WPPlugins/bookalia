<?php
/**
 * [bookalia_business_info] and [bookalia_link_page]: the business card and the booking link page
 * as parts of any page.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The business address and its opening hours. The business info part shows
 * them with a phone link and an optional "Get directions" link (a plain link, nothing loads
 * from another site). The link page part shows what /book-with/ shows, inside the theme.
 */
final class BusinessInfo {

	/**
	 * Name, address, phone and opening hours.
	 *
	 * @return array{name: string, address: string, phone: string, hours: array}
	 */
	public static function data(): array {
		$general = Plugin::instance()->settings()->all( 'general' );
		$biz     = LinkPage::business();
		return array(
			'name'    => (string) $biz['name'],
			'address' => trim( (string) ( $general['address'] ?? '' ) ),
			'phone'   => trim( (string) ( $general['phone'] ?? '' ) ),
			'hours'   => LinkPage::hours(),
		);
	}

	/**
	 * Whether a switch value is on.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	private static function on( $value ): bool {
		return in_array( strtolower( trim( (string) $value ) ), array( 'yes', 'on', '1', 'true' ), true );
	}

	/**
	 * [bookalia_business_info show="" directions=""].
	 *
	 * @param array|string $atts show: all, hours or contact. directions: yes to add a directions link.
	 * @return string
	 */
	public static function render( $atts ): string {
		$atts = shortcode_atts(
			array(
				'show'       => '',
				'directions' => '',
			),
			$atts,
			'bookalia_business_info'
		);
		Shortcodes::enqueue();
		$show  = in_array( $atts['show'], array( 'hours', 'contact' ), true ) ? $atts['show'] : 'all';
		$data  = self::data();
		$cards = '';
		if ( 'contact' !== $show && $data['hours'] ) {
			$rows = '';
			foreach ( $data['hours'] as $d ) {
				$rows .= '<div><dt>' . esc_html( $d['day'] ) . '</dt><dd>' . esc_html( $d['times'] ) . '</dd></div>';
			}
			$cards .= '<article class="bkw-card bkw-info"><div class="bkw-body"><h3 class="bkw-t">' . esc_html__( 'Opening hours', 'bookalia' ) . '</h3><dl class="bkw-hours">' . $rows . '</dl></div></article>';
		}
		if ( 'hours' !== $show && ( '' !== $data['address'] || '' !== $data['phone'] ) ) {
			$body = '';
			if ( '' !== $data['address'] ) {
				$body .= '<p class="bkw-addr">' . nl2br( esc_html( $data['address'] ) ) . '</p>';
			}
			if ( '' !== $data['phone'] ) {
				$body .= '<p><a class="bkw-link" href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', $data['phone'] ) ) . '">' . esc_html( $data['phone'] ) . '</a></p>';
			}
			$foot = '';
			if ( '' !== $data['address'] && self::on( $atts['directions'] ) ) {
				$foot = '<div class="bkw-foot"><a class="bkf-btn pri bkw-btn" href="' . esc_url( self::map_url( $data['address'] ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get directions', 'bookalia' ) . '</a></div>';
			}
			$cards .= '<article class="bkw-card bkw-info"><div class="bkw-body"><h3 class="bkw-t">' . esc_html__( 'Find us', 'bookalia' ) . '</h3>' . $body . $foot . '</div></article>';
		}
		if ( '' === $cards ) {
			// Only the owner sees this hint, never a visitor.
			if ( ! current_user_can( 'bookalia_manage' ) ) {
				return '';
			}
			return '<div class="bkf"><p>' . esc_html__( 'Add your address and opening hours in Settings to show them here.', 'bookalia' ) . '</p></div>';
		}
		return '<div class="bkf bkw' . ( Shortcodes::site_headings() ? ' hsite' : '' ) . '"><div class="bkw-grid bkw-info-grid">' . $cards . '</div></div>';
	}

	/**
	 * A maps search link for an address. Only a link: nothing loads until the visitor clicks.
	 *
	 * @param string $address Address.
	 * @return string
	 */
	public static function map_url( string $address ): string {
		return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( preg_replace( '/\s+/', ' ', $address ) );
	}

	/**
	 * [bookalia_link_page header="" buttons="" info=""]: the booking link page inside any page.
	 *
	 * @param array|string $atts header, buttons (the popular services strip) and info: "no" hides that part.
	 * @return string
	 */
	public static function link_page( $atts ): string {
		$atts = shortcode_atts(
			array(
				'header'  => '',
				'buttons' => '',
				'info'    => '',
			),
			$atts,
			'bookalia_link_page'
		);
		$off  = static fn( $v ): bool => in_array( strtolower( trim( (string) $v ) ), array( 'no', 'off', '0', 'false' ), true );
		$out  = '<div class="bkw-lp">' . LinkPage::body(
			array(
				'header'  => ! $off( $atts['header'] ),
				'tiles'   => true,
				'popular' => ! $off( $atts['buttons'] ),
				'info'    => ! $off( $atts['info'] ),
			)
		);
		return $out . '</div>';
	}
}
