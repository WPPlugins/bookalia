<?php
/**
 * Keeps uploaded import files where nobody can open them from the web.
 *
 * @package Bookalia
 */

namespace Bookalia\Files;

use WP_Error;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Bookalia's own private folder.

/**
 * Files go in uploads/bookalia/private/imports (or the folder from the
 * bookalia_private_dir filter). When the uploads folder has an error, nothing is
 * saved and callers get "" or a WP_Error.
 * The folder blocks web access, files get a random name with no extension,
 * only the person who uploaded a file can use it, and files are deleted
 * after the import or after 2 hours.
 */
final class PrivateUploads {

	public const MAX_BYTES = 5 * 1024 * 1024;

	public const LIFETIME = 2 * HOUR_IN_SECONDS;

	/**
	 * Check an upload and move it into the private folder.
	 *
	 * @param array $file One entry from $_FILES (name, tmp_name, size, error).
	 * @return array{token: string, name: string, ext: string, path: string}|WP_Error
	 */
	public static function store( array $file ) {
		$error = self::check( $file );
		if ( $error ) {
			return $error;
		}
		$dir = self::dir();
		if ( ! $dir ) {
			return new WP_Error( 'bookalia_upload_folder', __( 'We could not save the file on your server. Check that the uploads folder can be written to.', 'bookalia' ), array( 'status' => 500 ) );
		}
		self::clean_up();

		$token = bin2hex( random_bytes( 16 ) );
		$path  = $dir . '/' . $token . '.upload';
		$moved = self::move( $file, $dir, $token . '.upload' );
		if ( is_wp_error( $moved ) ) {
			return $moved;
		}
		if ( ! $moved || ! is_file( $path ) ) {
			return new WP_Error( 'bookalia_upload_failed', __( 'We could not save the file. Try again.', 'bookalia' ), array( 'status' => 500 ) );
		}
		// The same check again on the saved file, so what was saved is what was checked.
		$error = Formats::check( $path, self::extension( (string) $file['name'] ) );
		if ( $error ) {
			wp_delete_file( $path );
			return $error;
		}
		chmod( $path, 0600 );

		$meta = array(
			'user' => get_current_user_id(),
			'name' => sanitize_file_name( (string) $file['name'] ),
			'ext'  => self::extension( (string) $file['name'] ),
			'time' => time(),
		);
		set_transient( self::key( $token ), $meta, self::LIFETIME );

		return array(
			'token' => $token,
			'name'  => $meta['name'],
			'ext'   => $meta['ext'],
			'path'  => $path,
		);
	}

	/**
	 * Move the file into the private folder with WordPress' own upload handling. A real upload
	 * from the browser goes through wp_handle_upload(), with WordPress' own type test for the
	 * import file types. A file that is already on the server (not an upload) is moved with
	 * wp_handle_sideload(); its type was checked by check().
	 *
	 * @param array  $file One entry from $_FILES.
	 * @param string $dir  Private folder.
	 * @param string $name File name to use.
	 * @return bool|WP_Error
	 */
	private static function move( array $file, string $dir, string $name ) {
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$to_private = static function ( array $uploads ) use ( $dir ): array {
			return array_merge(
				$uploads,
				array(
					'path'    => $dir,
					'url'     => '',
					'subdir'  => '',
					'basedir' => $dir,
					'baseurl' => '',
					'error'   => false,
				)
			);
		};
		$rename     = static function () use ( $name ): string {
			return $name;
		};
		$upload     = is_uploaded_file( (string) $file['tmp_name'] );
		add_filter( 'upload_dir', $to_private );
		if ( $upload ) {
			$result = wp_handle_upload(
				$file,
				array(
					'test_form'                => false,
					'mimes'                    => self::mimes(),
					'unique_filename_callback' => $rename,
				)
			);
		} else {
			$result = wp_handle_sideload(
				$file,
				array(
					'test_form'                => false,
					'mimes'                    => self::mimes(),
					'unique_filename_callback' => $rename,
				)
			);
		}
		remove_filter( 'upload_dir', $to_private );
		if ( $upload && is_array( $result ) && ! empty( $result['error'] ) ) {
			return self::wrong_type();
		}
		return is_array( $result ) && empty( $result['error'] );
	}

	/**
	 * Extension => content type for the import file types, for WordPress' type test.
	 *
	 * @return array<string, string>
	 */
	private static function mimes(): array {
		$mimes = array();
		foreach ( Formats::all() as $ext => $format ) {
			$type = trim( explode( ';', (string) ( $format['mime'] ?? '' ) )[0] );
			if ( '' !== $type ) {
				$mimes[ (string) $ext ] = $type;
			}
		}
		return $mimes;
	}

	/**
	 * A stored file, only for the person who uploaded it.
	 *
	 * @param string $token Token from store().
	 * @return array{token: string, name: string, ext: string, path: string}|null
	 */
	public static function find( string $token ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return null;
		}
		$meta = get_transient( self::key( $token ) );
		$dir  = self::dir();
		$path = $dir . '/' . $token . '.upload';
		if ( '' === $dir || ! is_array( $meta ) || get_current_user_id() !== (int) $meta['user'] || ! is_file( $path ) ) {
			return null;
		}
		return array(
			'token' => $token,
			'name'  => (string) $meta['name'],
			'ext'   => (string) $meta['ext'],
			'path'  => $path,
		);
	}

	/**
	 * Delete a stored file.
	 *
	 * @param string $token Token from store().
	 * @return void
	 */
	public static function delete( string $token ): void {
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $token ) ) {
			return;
		}
		delete_transient( self::key( $token ) );
		$dir  = self::dir();
		$path = $dir . '/' . $token . '.upload';
		if ( '' !== $dir && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * Why an upload is refused, or null. Checks the name, the size and what
	 * is really inside, not only the name or the browser's type.
	 *
	 * @param array $file One entry from $_FILES.
	 * @return WP_Error|null
	 */
	public static function check( array $file ): ?WP_Error {
		$tmp  = (string) ( $file['tmp_name'] ?? '' );
		$code = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
			return self::too_big();
		}
		if ( UPLOAD_ERR_OK !== $code || '' === $tmp || ! is_file( $tmp ) ) {
			return new WP_Error( 'bookalia_no_file', __( 'Pick a file first', 'bookalia' ), array( 'status' => 400 ) );
		}
		if ( filesize( $tmp ) > self::MAX_BYTES ) {
			return self::too_big();
		}
		$ext = self::extension( (string) ( $file['name'] ?? '' ) );
		if ( ! in_array( $ext, Formats::exts(), true ) ) {
			return self::wrong_type();
		}
		return Formats::check( $tmp, $ext );
	}

	/**
	 * Whether a file is plain text: no zero bytes and a text type.
	 *
	 * @param string $path File path.
	 * @return bool
	 */
	public static function looks_like_text( string $path ): bool {
		$head = (string) file_get_contents( $path, false, null, 0, 8192 );
		if ( '' === $head || str_contains( $head, "\0" ) || str_starts_with( $head, 'PK' ) ) {
			return false;
		}
		if ( function_exists( 'finfo_open' ) ) {
			$info = finfo_open( FILEINFO_MIME_TYPE );
			$mime = $info ? (string) finfo_file( $info, $path ) : '';
			if ( $info ) {
				finfo_close( $info );
			}
			return '' === $mime || str_starts_with( $mime, 'text/' ) || in_array( $mime, array( 'application/csv', 'application/vnd.ms-excel' ), true );
		}
		return true;
	}

	/**
	 * Lower case extension of a file name.
	 *
	 * @param string $name File name.
	 * @return string
	 */
	public static function extension( string $name ): string {
		return strtolower( (string) pathinfo( $name, PATHINFO_EXTENSION ) );
	}

	/**
	 * The private folder, made and locked on first use. "" when it cannot be made.
	 *
	 * @return string
	 */
	public static function dir(): string {
		return self::folder( 'imports' );
	}

	/**
	 * Folder name inside uploads, named after the plugin.
	 */
	public const UPLOADS_FOLDER = 'bookalia';

	/**
	 * The old private folder inside uploads, before 0.9.11. Only read by the one time move.
	 */
	public const OLD_FOLDER = 'bookalia-private';

	/**
	 * The private folder: uploads/bookalia/private. "" when the uploads folder has an error.
	 *
	 * @return string
	 */
	public static function base(): string {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return '';
		}
		$base = untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::UPLOADS_FOLDER . '/private';

		/**
		 * Filter the private folder for import files and logs.
		 *
		 * @param string $base Folder path.
		 */
		return untrailingslashit( (string) apply_filters( 'bookalia_private_dir', $base ) );
	}

	/**
	 * A locked folder inside the private folder, like "imports" or "logs". "" when it cannot be made.
	 *
	 * @param string $name Folder name, letters only.
	 * @return string
	 */
	public static function folder( string $name ): string {
		$name = preg_replace( '/[^a-z]/', '', strtolower( $name ) );
		$base = self::base();
		if ( '' === $base || '' === $name ) {
			return '';
		}
		$dir = $base . '/' . $name;

		if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
			return '';
		}
		foreach ( array( $base, $dir ) as $folder ) {
			self::lock( $folder );
		}
		return $dir;
	}

	/**
	 * Move files from the old uploads/bookalia-private folder into uploads/bookalia/private, once.
	 * Both folders are inside the uploads folder. Files that cannot be moved stay where they are.
	 *
	 * @return void
	 */
	public static function move_old_folder(): void {
		$uploads = wp_upload_dir( null, false );
		if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
			return;
		}
		$old = untrailingslashit( (string) $uploads['basedir'] ) . '/' . self::OLD_FOLDER;
		$new = self::base();
		if ( '' === $new || ! is_dir( $old ) || realpath( $old ) === realpath( $new ) ) {
			return;
		}
		if ( ! is_dir( $new ) ) {
			if ( ! wp_mkdir_p( dirname( $new ) ) ) {
				return;
			}
			if ( @rename( $old, $new ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed move falls back to moving file by file.
				self::lock( $new );
				return;
			}
		}
		self::move_files( $old, $new );
	}

	/**
	 * Move every file from one folder into another, then remove the old folder when it is empty.
	 *
	 * @param string $from Old folder.
	 * @param string $to   New folder.
	 * @return void
	 */
	private static function move_files( string $from, string $to ): void {
		if ( ! is_dir( $to ) && ! wp_mkdir_p( $to ) ) {
			return;
		}
		self::lock( $to );
		foreach ( (array) scandir( $from ) as $item ) {
			if ( ! is_string( $item ) || '.' === $item || '..' === $item ) {
				continue;
			}
			$src = $from . '/' . $item;
			$dst = $to . '/' . $item;
			if ( is_dir( $src ) ) {
				self::move_files( $src, $dst );
			} elseif ( in_array( $item, array( 'index.php', '.htaccess', 'web.config' ), true ) ) {
				wp_delete_file( $src );
			} elseif ( ! file_exists( $dst ) ) {
				@rename( $src, $dst ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file that cannot be moved stays in the old folder.
			}
		}
		@rmdir( $from ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Only removed when empty.
	}

	/**
	 * Delete files older than the lifetime, left behind by imports that were never run.
	 *
	 * @return void
	 */
	public static function clean_up(): void {
		$dir = self::dir();
		if ( '' === $dir ) {
			return;
		}
		foreach ( (array) glob( $dir . '/*.upload' ) as $path ) {
			if ( is_string( $path ) && filemtime( $path ) < time() - self::LIFETIME ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Add files that stop web servers from listing or serving the folder.
	 *
	 * @param string $folder Folder path.
	 * @return void
	 */
	private static function lock( string $folder ): void {
		$files = array(
			'index.php'  => "<?php\n// Silence is golden.\n",
			'.htaccess'  => "# Bookalia private files.\n<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\nOptions -Indexes\n",
			'web.config' => "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
		);
		foreach ( $files as $name => $body ) {
			if ( ! is_file( $folder . '/' . $name ) ) {
				file_put_contents( $folder . '/' . $name, $body );
			}
		}
	}

	/**
	 * Transient key for a token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function key( string $token ): string {
		return 'bookalia_import_' . $token;
	}

	/**
	 * File is too big.
	 *
	 * @return WP_Error
	 */
	private static function too_big(): WP_Error {
		return new WP_Error( 'bookalia_file_too_big', __( 'This file is too big. The most is 5 MB.', 'bookalia' ), array( 'status' => 413 ) );
	}

	/**
	 * File is not one of the file types (CSV, and formats add-ons add).
	 *
	 * @return WP_Error
	 */
	public static function wrong_type(): WP_Error {
		$labels = array_values( Formats::labels() );
		$last   = array_pop( $labels );
		$list   = $labels ? sprintf(
			/* translators: 1: file types, like "Excel (.xlsx)", 2: last file type, like "CSV". */
			__( '%1$s or %2$s', 'bookalia' ),
			implode( ', ', $labels ),
			$last
		) : $last;
		/* translators: %s: file types, like "CSV" or "Excel (.xlsx) or CSV". */
		return new WP_Error( 'bookalia_file_type', sprintf( __( 'Use a %s file.', 'bookalia' ), $list ), array( 'status' => 415 ) );
	}
}
