<?php
/**
 * Versions for plugin files that are not in assets/build.
 *
 * @package Bookalia
 */

namespace Bookalia\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Built files get a content hash from their .asset.php file. Hand-written files (the Elementor
 * kit, the fonts) use this instead, so browsers fetch them again as soon as they change.
 */
final class AssetVersion {

	/**
	 * The plugin version plus the file's change time, or just the version when the file is missing.
	 *
	 * @param string $path Path inside the free plugin folder, like "assets/elementor/kit.css".
	 * @return string
	 */
	public static function of( string $path ): string {
		$file = dirname( __DIR__, 2 ) . '/' . ltrim( $path, '/' );
		$time = is_readable( $file ) ? (int) filemtime( $file ) : 0;
		return $time ? BOOKALIA_VERSION . '.' . $time : BOOKALIA_VERSION;
	}
}
