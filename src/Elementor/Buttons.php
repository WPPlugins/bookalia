<?php
/**
 * Shared parts of the Book now button widgets.
 *
 * @package Bookalia
 */

namespace Bookalia\Elementor;

use Elementor\Controls_Manager;

defined( 'ABSPATH' ) || exit;

/**
 * An icon before or after the button text. The service button uses it, and add-ons can too.
 */
final class Buttons {

	/**
	 * Add the Icon section to a widget.
	 *
	 * @param object $widget Elementor widget.
	 * @return void
	 */
	public static function icon_controls( $widget ): void {
		$widget->start_controls_section( 'bk_icon_section', array( 'label' => __( 'Icon', 'bookalia' ) ) );
		$widget->add_control(
			'bk_icon',
			array(
				'label'       => __( 'Icon', 'bookalia' ),
				'type'        => Controls_Manager::ICONS,
				'skin'        => 'inline',
				'label_block' => false,
			)
		);
		$widget->add_control(
			'bk_icon_at',
			array(
				'label'   => __( 'Icon position', 'bookalia' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'before',
				'options' => array(
					'before' => __( 'Before the text', 'bookalia' ),
					'after'  => __( 'After the text', 'bookalia' ),
				),
			)
		);
		$widget->add_responsive_control(
			'bk_icon_gap',
			array(
				'label'      => __( 'Icon spacing', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .bk-el .bkf-bk' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$widget->add_responsive_control(
			'bk_icon_size',
			array(
				'label'      => __( 'Icon size', 'bookalia' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .bk-el .bkf-bk .bk-ic' => 'font-size: {{SIZE}}{{UNIT}};' ),
			)
		);
		$widget->end_controls_section();
	}

	/**
	 * Put the chosen icon inside the first link of the markup.
	 *
	 * @param string     $html     Button markup.
	 * @param array|null $settings Widget settings.
	 * @return string
	 */
	public static function with_icon( string $html, $settings ): string {
		$icon = is_array( $settings ) ? ( $settings['bk_icon'] ?? array() ) : array();
		if ( empty( $icon['value'] ) || ! class_exists( '\Elementor\Icons_Manager' ) ) {
			return $html;
		}
		ob_start();
		\Elementor\Icons_Manager::render_icon( $icon, array( 'aria-hidden' => 'true' ) );
		$svg = '<span class="bk-ic">' . (string) ob_get_clean() . '</span>';
		if ( 'after' === ( $settings['bk_icon_at'] ?? 'before' ) ) {
			$pos = strpos( $html, '</a>' );
			return false === $pos ? $html : substr_replace( $html, $svg, $pos, 0 );
		}
		return (string) preg_replace( '#(<a\b[^>]*>)#', '$1' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), $svg ), $html, 1 );
	}
}
