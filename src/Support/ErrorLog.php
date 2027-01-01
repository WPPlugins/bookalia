<?php
/**
 * A small, always-on list of recent Bookalia errors for the support file.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

use Bookalia\Options\DebugLog;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps the newest MAX errors in one option that is not autoloaded. Debug logs are off
 * by default, so this list makes sure the support file still shows what went wrong.
 * Messages are cleaned the same way as debug logs: no secrets and no card numbers.
 */
final class ErrorLog {

	public const OPTION = 'bookalia_error_log';

	public const MAX = 100;

	/**
	 * Hook in: failed emails, PHP errors in Bookalia's own files, and the bookalia_log_error action.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			'wp_mail_failed',
			static function ( $error ): void {
				if ( is_wp_error( $error ) ) {
					self::add( 'emails', 'Email failed: ' . $error->get_error_message() );
				}
			}
		);

		/**
		 * Log an error from Bookalia or add-on code.
		 *
		 * @param string $area    Short area, like payments or calendar_sync.
		 * @param string $message What went wrong.
		 * @param array  $context Details. Secret keys are dropped.
		 */
		add_action( 'bookalia_log_error', array( self::class, 'add' ), 10, 3 );

		register_shutdown_function( array( self::class, 'on_shutdown' ) );
	}

	/**
	 * Save a fatal error when it happened in a Bookalia file.
	 *
	 * @return void
	 */
	public static function on_shutdown(): void {
		$last = error_get_last();
		if ( ! is_array( $last ) || ! in_array( (int) $last['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR ), true ) ) {
			return;
		}
		$file = wp_normalize_path( (string) $last['file'] );
		/**
		 * Folders whose fatal errors are kept here. Add-ons add their own folder.
		 *
		 * @param string[] $folders Folders, from plugin_dir_path().
		 */
		$folders = (array) apply_filters( 'bookalia_error_log_folders', array( BOOKALIA_PATH ) );
		$ours    = false;
		foreach ( $folders as $folder ) {
			$folder = trailingslashit( wp_normalize_path( (string) $folder ) );
			if ( '/' !== $folder && str_starts_with( $file, $folder ) ) {
				$ours = true;
				break;
			}
		}
		if ( ! $ours ) {
			return;
		}
		self::add( 'php', (string) $last['message'], array( 'file' => self::short_path( $file ) . ':' . (int) $last['line'] ) );
	}

	/**
	 * Add an error.
	 *
	 * @param string $area    Area.
	 * @param string $message What went wrong.
	 * @param array  $context Details.
	 * @return void
	 */
	public static function add( $area, $message, $context = array() ): void {
		$list   = self::all();
		$list[] = array(
			'time'    => gmdate( 'Y-m-d H:i:s' ),
			'area'    => sanitize_key( (string) $area ),
			'message' => mb_substr( DebugLog::clean_text( (string) $message ), 0, 500 ),
			'context' => is_array( $context ) ? DebugLog::redact( $context ) : array(),
		);
		update_option( self::OPTION, array_slice( $list, -self::MAX ), false );
	}

	/**
	 * Every saved error, oldest first.
	 *
	 * @return array
	 */
	public static function all(): array {
		$list = get_option( self::OPTION, array() );
		if ( ! is_array( $list ) ) {
			return array();
		}
		// Lines saved by an older version are cleaned the same way.
		return array_map(
			static function ( $row ): array {
				$row = (array) $row;
				if ( isset( $row['message'] ) ) {
					$row['message'] = DebugLog::clean_text( (string) $row['message'] );
				}
				return $row;
			},
			array_values( $list )
		);
	}

	/**
	 * Empty the list.
	 *
	 * @return void
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * A path from the plugins folder on, so the server's folders are not in the file.
	 *
	 * @param string $file Full path.
	 * @return string
	 */
	private static function short_path( string $file ): string {
		$file  = wp_normalize_path( $file );
		$short = plugin_basename( $file );
		// Outside the plugins folders the path stays whole: keep only the file name.
		return trim( $file, '/' ) === $short ? basename( $file ) : $short;
	}
}
