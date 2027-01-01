<?php
/**
 * Base for the Bookalia Divi modules (Divi 4 module API, also used by Divi 5 in its
 * backward compatibility mode).
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

use Bookalia\Builders\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * A module shows one Bookalia part. Its settings mirror the shortcode attributes and it
 * renders the shortcode. Divi draws it in the visual builder from the server (partial
 * support), so the builder shows the shortcode's own HTML.
 *
 * This file is only loaded inside Divi's et_builder_ready action, when ET_Builder_Module exists.
 */
abstract class Module extends \ET_Builder_Module {

	/**
	 * Part id in the Catalog.
	 */
	public const ELEMENT = '';

	/**
	 * Drawn by the server in the visual builder.
	 *
	 * @var string
	 */
	public $vb_support = 'partial';

	/**
	 * Name and settings.
	 *
	 * @return void
	 */
	public function init() {
		$el                           = Catalog::get( static::ELEMENT );
		$this->name                   = $el ? (string) $el['title'] : static::ELEMENT;
		$this->icon_path              = BOOKALIA_PATH . 'assets/builders/bookalia.svg';
		$this->settings_modal_toggles = array(
			'general' => array(
				'toggles' => array(
					'main_content' => __( 'Settings', 'bookalia' ),
				),
			),
		);
		// Bookalia parts follow the theme. Divi's spacing, borders and background still work.
		$this->advanced_fields = array(
			'fonts'        => false,
			'text'         => false,
			'button'       => false,
			'link_options' => false,
		);
	}

	/**
	 * Settings that mirror the shortcode attributes.
	 *
	 * @return array
	 */
	public function get_fields() {
		$el = Catalog::get( static::ELEMENT );
		if ( ! $el ) {
			return array();
		}
		return Fields::for_element( $el );
	}

	/**
	 * Show the shortcode.
	 *
	 * @param array  $attrs       Raw attributes.
	 * @param string $content     Content.
	 * @param string $render_slug Module slug.
	 * @return string
	 */
	public function render( $attrs, $content = null, $render_slug = '' ) {
		$el = Catalog::get( static::ELEMENT );
		if ( ! $el ) {
			return '';
		}
		return Catalog::render( static::ELEMENT, Fields::to_atts( $el, (array) $this->props ) );
	}
}
