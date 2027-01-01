<?php
/**
 * Bookalia elements for WPBakery Page Builder.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders;

defined( 'ABSPATH' ) || exit;

/**
 * Each element maps a Bookalia shortcode (vc_lean_map), so WPBakery saves and shows our own
 * shortcode. The hooks only run when WPBakery is active, and the settings are only built
 * when its editor asks for them.
 */
final class WPBakery {

	/**
	 * Hook in. vc_before_init only fires when WPBakery is active.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'vc_before_init', array( self::class, 'map' ) );
	}

	/**
	 * Map every part.
	 *
	 * @return void
	 */
	public static function map(): void {
		foreach ( Catalog::all() as $el ) {
			$id = $el['id'];
			if ( function_exists( 'vc_lean_map' ) ) {
				vc_lean_map(
					(string) $el['tag'],
					static function () use ( $id ) {
						return self::settings( $id );
					}
				);
			} elseif ( function_exists( 'vc_map' ) ) {
				vc_map( self::settings( $id ) );
			}
		}
	}

	/**
	 * WPBakery settings for one part.
	 *
	 * @param string $id Part id.
	 * @return array
	 */
	public static function settings( string $id ): array {
		$el = Catalog::get( $id );
		if ( ! $el ) {
			return array();
		}
		$params  = array();
		$choices = null;
		$pickers = Catalog::pickers();
		$multi   = Catalog::multi();
		foreach ( (array) $el['fields'] as $key => $f ) {
			$type  = (string) ( $f[1] ?? 'text' );
			$param = array(
				'type'        => 'textfield',
				'heading'     => (string) $f[0],
				'param_name'  => (string) $key,
				'value'       => '',
				'admin_label' => in_array( $type, array( 'service', 'text' ), true ),
			);
			if ( 'switch' === $type ) {
				$param['type']        = 'checkbox';
				$param['value']       = array( __( 'Yes', 'bookalia' ) => 'yes' );
				$param['admin_label'] = false;
			} elseif ( 'select' === $type ) {
				$param['type']  = 'dropdown';
				$param['value'] = self::flip( (array) ( $f[2] ?? array() ) );
				$param['std']   = (string) array_key_first( (array) ( $f[2] ?? array() ) );
			} elseif ( 'checks' === $type ) {
				$param['type']        = 'checkbox';
				$param['value']       = self::flip( (array) ( $f[2] ?? array() ) );
				$param['admin_label'] = false;
			} elseif ( isset( $multi[ $type ] ) ) {
				if ( null === $choices ) {
					$choices = Catalog::choices();
				}
				$list = Catalog::options_for( $multi[ $type ], $choices );
				unset( $list[''] );
				$param['type']        = 'checkbox';
				$param['value']       = self::flip( $list );
				$param['admin_label'] = false;
			} elseif ( in_array( $type, $pickers, true ) ) {
				if ( null === $choices ) {
					$choices = Catalog::choices();
				}
				$param['type']  = 'dropdown';
				$param['value'] = self::flip( Catalog::options_for( $type, $choices ) );
				$param['std']   = '';
			}
			$params[] = $param;
		}
		return array(
			'name'                    => (string) $el['title'],
			'base'                    => (string) $el['tag'],
			'description'             => (string) $el['text'],
			'category'                => __( 'Bookalia', 'bookalia' ),
			'icon'                    => BOOKALIA_URL . 'assets/builders/bookalia.svg',
			'show_settings_on_create' => ! empty( $params ),
			'params'                  => $params,
		);
	}

	/**
	 * WPBakery lists are label => value.
	 *
	 * @param array<string, string> $options value => label.
	 * @return array<string, string>
	 */
	private static function flip( array $options ): array {
		$out = array();
		foreach ( $options as $value => $label ) {
			$out[ (string) $label ] = (string) $value;
		}
		return $out;
	}
}
