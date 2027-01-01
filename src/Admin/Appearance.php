<?php
/**
 * How the Bookalia admin looks: accent colour, logo, light or dark, smooth motion.
 *
 * @package Bookalia
 */

namespace Bookalia\Admin;

use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Settings saved from the setup's "Make it yours" step and Settings, Look.
 */
final class Appearance {

	public const MODULE = 'appearance';

	/**
	 * The ready-made colours, as in the design. People can also pick any colour of their own.
	 */
	public const COLORS = array( '#F26B1D', '#5B4BF5', '#E0457B', '#2563EB', '#0E7C86', '#16A34A', '#DC2626', '#35344F' );

	/**
	 * The Bookalia orange, the same as getbookalia.com. A new install starts with it.
	 */
	public const DEFAULT_ACCENT = '#F26B1D';

	/**
	 * The purple default from before. A site that still has it saved never picked a colour.
	 */
	public const OLD_ACCENT = '#5B4BF5';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'accent'  => array(
				'type'    => 'color',
				'default' => self::DEFAULT_ACCENT,
			),
			'logo_id' => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
			),
			'theme'   => array(
				'type'    => 'enum',
				'default' => 'light',
				'choices' => array( 'light', 'dark' ),
			),
			// Smooth moves for pages, buttons and the menu. On by default.
			'motion'  => array(
				'type'    => 'bool',
				'default' => true,
			),
		);
	}

	/**
	 * Whether a colour is one of the untouched defaults (the orange now, or the old purple).
	 *
	 * @param string $hex Colour.
	 * @return bool
	 */
	public static function is_default( string $hex ): bool {
		return 0 === strcasecmp( $hex, self::DEFAULT_ACCENT ) || 0 === strcasecmp( $hex, self::OLD_ACCENT );
	}

	/**
	 * The saved look with the logo address, for the admin app.
	 *
	 * With the shades made from the accent: text on it, hover, and the accent as readable text.
	 *
	 * @return array{accent: string, logo_id: int, logo_url: string, theme: string, motion: bool, shades: array}
	 */
	public static function get(): array {
		$all             = Plugin::instance()->settings()->all( self::MODULE );
		$all['accent']   = Colors::hex( (string) $all['accent'] ) ?? self::DEFAULT_ACCENT;
		$all['shades']   = Colors::shades( $all['accent'] );
		$all['logo_id']  = (int) $all['logo_id'];
		$all['motion']   = ! isset( $all['motion'] ) || (bool) $all['motion'];
		$all['logo_url'] = $all['logo_id'] ? (string) wp_get_attachment_image_url( $all['logo_id'], 'thumbnail' ) : '';
		return $all;
	}
}
