<?php
/**
 * Each person's own admin look: their accent colour and light or dark mode.
 *
 * @package Bookalia
 */

namespace Bookalia\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Saved in the person's user meta and used only for them. Empty values follow the business look
 * from Settings, Look, so nothing changes for people who never pick.
 */
final class MyLook {

	/**
	 * User meta key.
	 */
	public const META = 'bookalia_my_look';

	/**
	 * Clean values: a colour code or '', and light, dark or ''.
	 *
	 * @param array $values Values.
	 * @return array{accent: string, theme: string}
	 */
	public static function clean( array $values ): array {
		$accent = isset( $values['accent'] ) ? Colors::hex( $values['accent'] ) : null;
		$theme  = isset( $values['theme'] ) && is_string( $values['theme'] ) ? $values['theme'] : '';
		return array(
			'accent' => null === $accent ? '' : $accent,
			'theme'  => in_array( $theme, array( 'light', 'dark' ), true ) ? $theme : '',
		);
	}

	/**
	 * A person's saved look.
	 *
	 * @param int $user User id, or 0 for the person signed in.
	 * @return array{accent: string, theme: string}
	 */
	public static function get( int $user = 0 ): array {
		$user  = $user ? $user : get_current_user_id();
		$saved = $user ? get_user_meta( $user, self::META, true ) : array();
		return self::clean( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Save some values for the person signed in. Keys left out keep their value.
	 *
	 * @param array $values Values.
	 * @return array{accent: string, theme: string}
	 */
	public static function save( array $values ): array {
		$look = self::clean( array_merge( self::get(), array_intersect_key( $values, array_flip( array( 'accent', 'theme' ) ) ) ) );
		update_user_meta( get_current_user_id(), self::META, $look );
		return $look;
	}

	/**
	 * The business look with the person's own choices on top.
	 *
	 * @param array $look Business look from Appearance::get().
	 * @param int   $user User id, or 0 for the person signed in.
	 * @return array
	 */
	public static function apply( array $look, int $user = 0 ): array {
		$mine = self::get( $user );
		if ( '' !== $mine['accent'] ) {
			$look['accent'] = $mine['accent'];
			$look['shades'] = Colors::shades( $mine['accent'] );
		}
		if ( '' !== $mine['theme'] ) {
			$look['theme'] = $mine['theme'];
		}
		return $look;
	}
}
