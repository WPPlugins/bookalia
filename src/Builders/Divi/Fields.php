<?php
/**
 * Divi field lists made from a Bookalia part's settings. Needs no Divi class, so tests can
 * check it without Divi.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders\Divi;

use Bookalia\Builders\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Turns Catalog settings into Divi fields and Divi values back into shortcode attributes.
 */
final class Fields {

	/**
	 * Pick lists, read once per request.
	 *
	 * @var array|null
	 */
	private static ?array $choices = null;

	/**
	 * Divi fields for a part.
	 *
	 * @param array $el Part.
	 * @return array<string, array>
	 */
	public static function for_element( array $el ): array {
		$out     = array();
		$pickers = Catalog::pickers();
		foreach ( (array) $el['fields'] as $key => $f ) {
			$type  = (string) ( $f[1] ?? 'text' );
			$field = array(
				'label'           => (string) $f[0],
				'type'            => 'text',
				'option_category' => 'basic_option',
				'toggle_slug'     => 'main_content',
				'default'         => '',
			);
			if ( 'switch' === $type ) {
				$field['type']    = 'yes_no_button';
				$field['options'] = array(
					'off' => __( 'No', 'bookalia' ),
					'on'  => __( 'Yes', 'bookalia' ),
				);
				$field['default'] = 'off';
			} elseif ( 'select' === $type ) {
				$field['type']    = 'select';
				$field['options'] = (array) ( $f[2] ?? array() );
				$field['default'] = (string) array_key_first( $field['options'] );
			} elseif ( in_array( $type, $pickers, true ) ) {
				if ( null === self::$choices ) {
					self::$choices = Catalog::choices();
				}
				$field['type']    = 'select';
				$field['options'] = Catalog::options_for( $type, self::$choices );
			} elseif ( 'checks' === $type ) {
				/* translators: %s: list of short names, like service, time, details. */
				$field['description'] = sprintf( __( 'Write any of these with commas between them: %s.', 'bookalia' ), implode( ', ', array_keys( (array) ( $f[2] ?? array() ) ) ) );
			} elseif ( array_key_exists( $type, Catalog::multi() ) ) {
				$field['description'] = __( 'Write the id numbers with commas between them, like 3, 7.', 'bookalia' );
			}
			$out[ (string) $key ] = $field;
		}
		return $out;
	}

	/**
	 * Divi values to shortcode attributes (Divi's on and off become yes and empty).
	 *
	 * @param array $el    Part.
	 * @param array $props Divi values.
	 * @return array<string, string>
	 */
	public static function to_atts( array $el, array $props ): array {
		$atts = array();
		foreach ( (array) $el['fields'] as $key => $f ) {
			if ( ! isset( $props[ $key ] ) || ! is_scalar( $props[ $key ] ) ) {
				continue;
			}
			$value = (string) $props[ $key ];
			if ( 'switch' === ( $f[1] ?? '' ) ) {
				$value = 'on' === $value ? 'yes' : '';
			}
			$atts[ (string) $key ] = $value;
		}
		return Catalog::clean( $el, $atts );
	}
}
