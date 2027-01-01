<?php
/**
 * The installed Bookalia version, the database version and the bundled changelog.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

use Bookalia\Core\Migrations\Migrator;

defined( 'ABSPATH' ) || exit;

/**
 * Data for Settings, Advanced, Version. Everything here is read on the site itself: the
 * changelog comes from the readme.txt inside the plugin, and nothing is fetched from outside.
 *
 * Add-ons can add their own part (their version, updates and earlier versions) with the
 * `bookalia_version_info` filter, under the `extra` key.
 */
final class VersionInfo {

	/**
	 * How many changelog entries the "What's new" panel shows.
	 */
	public const CHANGELOG_LIMIT = 5;

	/**
	 * Everything the Version section shows.
	 *
	 * @param string $readme Path to readme.txt. Empty for the one in the plugin.
	 * @return array
	 */
	public static function info( string $readme = '' ): array {
		if ( '' === $readme && defined( 'BOOKALIA_PATH' ) ) {
			$readme = BOOKALIA_PATH . 'readme.txt';
		}
		$current = Migrator::current( Migrator::CORE );
		$latest  = Migrator::latest( Migrator::core_migrations() );

		$info = array(
			'version'   => defined( 'BOOKALIA_VERSION' ) ? (string) BOOKALIA_VERSION : '',
			'db'        => array(
				'current' => $current,
				'latest'  => $latest,
				'ok'      => $current >= $latest,
			),
			'wp'        => (string) get_bloginfo( 'version' ),
			'php'       => PHP_VERSION,
			'changelog' => self::changelog( $readme ),
			'extra'     => array(),
		);

		/**
		 * Filter the Version section's data. Add-ons can add their part under `extra`.
		 *
		 * @param array $info Version data.
		 */
		$info = apply_filters( 'bookalia_version_info', $info );
		return is_array( $info ) ? $info : array();
	}

	/**
	 * The newest changelog entries in a readme.txt.
	 *
	 * @param string $file  Path to readme.txt.
	 * @param int    $limit How many entries.
	 * @return array<int, array{version: string, notes: string[]}>
	 */
	public static function changelog( string $file, int $limit = self::CHANGELOG_LIMIT ): array {
		if ( '' === $file || ! is_readable( $file ) ) {
			return array();
		}
		// A file inside the plugin itself, never a web address.
		$text = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local readme.txt in the plugin folder.
		return self::parse_changelog( $text, $limit );
	}

	/**
	 * Read the "== Changelog ==" part of a readme.txt into entries.
	 *
	 * Each "= 1.2.0 =" line starts an entry and each "* note" line is one note.
	 *
	 * @param string $text  The readme text.
	 * @param int    $limit How many entries.
	 * @return array<int, array{version: string, notes: string[]}>
	 */
	public static function parse_changelog( string $text, int $limit = self::CHANGELOG_LIMIT ): array {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		if ( ! preg_match( '/^==\s*Changelog\s*==\s*$/mi', $text, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$body = substr( $text, $m[0][1] + strlen( $m[0][0] ) );
		// Stop at the next "== Section ==".
		if ( preg_match( '/^==[^=].*==\s*$/m', $body, $next, PREG_OFFSET_CAPTURE ) ) {
			$body = substr( $body, 0, $next[0][1] );
		}

		$entries = array();
		$current = null;
		foreach ( explode( "\n", $body ) as $line ) {
			$line = trim( $line );
			if ( preg_match( '/^=\s*([^=]+?)\s*=$/', $line, $v ) ) {
				if ( null !== $current ) {
					$entries[] = $current;
				}
				if ( count( $entries ) >= $limit ) {
					$current = null;
					break;
				}
				$current = array(
					'version' => sanitize_text_field( $v[1] ),
					'notes'   => array(),
				);
				continue;
			}
			if ( null !== $current && preg_match( '/^[*-]\s+(.+)$/', $line, $n ) ) {
				$current['notes'][] = sanitize_text_field( $n[1] );
			}
		}
		if ( null !== $current && count( $entries ) < $limit ) {
			$entries[] = $current;
		}
		return $entries;
	}
}
