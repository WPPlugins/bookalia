<?php
/**
 * Private debug logs for payments, emails and bookings.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

use Bookalia\Files\PrivateUploads;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.WP.AlternativeFunctions -- Bookalia's own private log files.

/**
 * One file per area in uploads/bookalia/private/logs, which blocks web access, with a
 * name nobody can guess. Lines never hold passwords, keys, tokens or card numbers. A log
 * that grows past MAX_BYTES keeps only its newest lines.
 */
final class DebugLog {

	public const AREAS = array( 'payments', 'emails', 'bookings', 'import_export', 'ai', 'calendar_sync' );

	public const MAX_BYTES = 512 * 1024;

	public const KEEP_BYTES = 256 * 1024;

	/**
	 * Context keys that are never written.
	 */
	private const SECRET_KEYS = '/pass|secret|token|key|card|cvc|cvv|auth|signature|iban|nonce|cookie/i';

	/**
	 * Hook in. Only areas that are on write anything.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action(
			'bookalia_booking_created',
			static function ( $booking ): void {
				$booking = (array) $booking;
				self::write(
					'bookings',
					'Booking created',
					array(
						'id'     => $booking['id'] ?? 0,
						'code'   => $booking['code'] ?? '',
						'status' => $booking['status'] ?? '',
						'source' => $booking['source'] ?? '',
					)
				);
			}
		);
		add_action(
			'bookalia_booking_status',
			static function ( $id, $status, $before ): void {
				self::write(
					'bookings',
					'Status changed',
					array(
						'id'   => (int) $id,
						'from' => (string) $before,
						'to'   => (string) $status,
					)
				);
			},
			10,
			3
		);
		add_action(
			'bookalia_booking_moved',
			static function ( $moved ): void {
				$moved = (array) $moved;
				self::write(
					'bookings',
					'Booking moved',
					array(
						'id'    => $moved['id'] ?? 0,
						'start' => $moved['start_utc'] ?? '',
					)
				);
			}
		);
		add_action(
			'bookalia_booking_paid',
			static function ( $id ): void {
				self::write( 'payments', 'Payment received', array( 'booking' => (int) $id ) );
			}
		);
		add_action(
			'wp_mail_succeeded',
			static function ( $mail ): void {
				$mail = (array) $mail;
				self::write(
					'emails',
					'Email sent',
					// Never the subject: it can hold a sign in code or a private link.
					array( 'to' => self::mask_emails( $mail['to'] ?? array() ) )
				);
			}
		);
		add_action(
			'wp_mail_failed',
			static function ( $error ): void {
				if ( ! is_wp_error( $error ) ) {
					return;
				}
				$data = (array) $error->get_error_data();
				self::write(
					'emails',
					'Email failed: ' . (string) preg_replace( '/[^\s@<>]+@/', '***@', $error->get_error_message() ),
					array( 'to' => self::mask_emails( $data['to'] ?? array() ) )
				);
			}
		);
	}

	/**
	 * Every area: the built-in ones, plus areas add-ons add.
	 *
	 * @return string[]
	 */
	public static function areas(): array {
		/**
		 * Debug log areas. Add-ons can add their own.
		 *
		 * @param string[] $areas Area keys.
		 */
		$list = (array) apply_filters( 'bookalia_debug_log_areas', self::AREAS );
		return array_values( array_unique( array_filter( array_map( 'sanitize_key', $list ) ) ) );
	}

	/**
	 * Only the lines that have the text (any case), and only from a day on.
	 *
	 * @param string $text   Log text.
	 * @param string $search Text to look for. Empty for every line.
	 * @param string $since  Y-m-d. Empty for every day.
	 * @return string
	 */
	public static function filter( string $text, string $search, string $since = '' ): string {
		$search = trim( $search );
		$since  = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) ? $since : '';
		if ( '' === $search && '' === $since ) {
			return $text;
		}
		$out = array();
		foreach ( explode( "\n", $text ) as $line ) {
			if ( '' === $line ) {
				continue;
			}
			if ( '' !== $since && substr( $line, 0, 10 ) < $since ) {
				continue;
			}
			if ( '' !== $search && false === mb_stripos( $line, $search ) ) {
				continue;
			}
			$out[] = $line;
		}
		return $out ? implode( "\n", $out ) . "\n" : '';
	}

	/**
	 * Whether an area is on.
	 *
	 * @param string $area Area.
	 * @return bool
	 */
	public static function on( string $area ): bool {
		return in_array( $area, self::areas(), true ) && ! empty( DebugLogSettings::get( $area ) );
	}

	/**
	 * Add a line to an area's log, when that area is on.
	 *
	 * @param string $area    Area.
	 * @param string $message What happened.
	 * @param array  $context Details. Secret keys are dropped.
	 * @return bool Whether a line was written.
	 */
	public static function write( string $area, string $message, array $context = array() ): bool {
		if ( ! self::on( $area ) ) {
			return false;
		}
		$path = self::path( $area );
		if ( '' === $path ) {
			return false;
		}
		$line = gmdate( 'Y-m-d H:i:s' ) . ' UTC  ' . self::clean_text( str_replace( array( "\r", "\n" ), ' ', $message ) );
		if ( $context ) {
			$line .= '  ' . wp_json_encode( self::redact( $context ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		file_put_contents( $path, $line . "\n", FILE_APPEND | LOCK_EX );
		chmod( $path, 0600 );
		self::trim( $path );
		return true;
	}

	/**
	 * Remove secret keys and long digit runs (card numbers) from details.
	 *
	 * @param array $context Details.
	 * @return array
	 */
	public static function redact( array $context ): array {
		$out = array();
		foreach ( $context as $key => $value ) {
			if ( is_string( $key ) && preg_match( self::SECRET_KEYS, $key ) ) {
				$out[ $key ] = '[hidden]';
			} elseif ( is_array( $value ) ) {
				$out[ $key ] = self::redact( $value );
			} elseif ( is_string( $value ) ) {
				$out[ $key ] = self::clean_text( $value );
			} elseif ( is_scalar( $value ) || null === $value ) {
				$out[ $key ] = $value;
			} else {
				$out[ $key ] = '[object]';
			}
		}
		return $out;
	}

	/**
	 * Plain text for a log, also when it came from another server: no HTML, the first part of
	 * email addresses hidden, and no card numbers (runs of 12 or more digits, with or without
	 * spaces and dashes).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean_text( string $text ): string {
		$text = (string) preg_replace( '/[^\s@<>]+@(?=[^\s@<>])/', '***@', $text );
		return (string) preg_replace( '/\b(?:\d[ -]?){12,19}\b/', '[hidden]', sanitize_text_field( $text ) );
	}

	/**
	 * Keep only the newest lines when a log grows too big.
	 *
	 * @param string $path Log file.
	 * @return void
	 */
	public static function trim( string $path ): void {
		clearstatcache( true, $path );
		if ( ! is_file( $path ) || filesize( $path ) <= self::MAX_BYTES ) {
			return;
		}
		$text = (string) file_get_contents( $path );
		$tail = substr( $text, -self::KEEP_BYTES );
		$cut  = strpos( $tail, "\n" );
		$tail = false === $cut ? $tail : substr( $tail, $cut + 1 );
		file_put_contents( $path, $tail, LOCK_EX );
	}

	/**
	 * The log text.
	 *
	 * @param string $area Area.
	 * @return string
	 */
	public static function read( string $area ): string {
		$path = in_array( $area, self::areas(), true ) ? self::path( $area ) : '';
		return '' !== $path && is_file( $path ) ? (string) file_get_contents( $path ) : '';
	}

	/**
	 * The log size in bytes.
	 *
	 * @param string $area Area.
	 * @return int
	 */
	public static function size( string $area ): int {
		$path = in_array( $area, self::areas(), true ) ? self::path( $area ) : '';
		return '' !== $path && is_file( $path ) ? (int) filesize( $path ) : 0;
	}

	/**
	 * Empty a log.
	 *
	 * @param string $area Area.
	 * @return void
	 */
	public static function clear( string $area ): void {
		$path = in_array( $area, self::areas(), true ) ? self::path( $area ) : '';
		if ( '' !== $path && is_file( $path ) ) {
			wp_delete_file( $path );
		}
	}

	/**
	 * The file for an area, with a name nobody can guess.
	 *
	 * @param string $area Area.
	 * @return string
	 */
	public static function path( string $area ): string {
		$dir = PrivateUploads::folder( 'logs' );
		if ( '' === $dir ) {
			return '';
		}
		return $dir . '/' . $area . '-' . \Bookalia\Core\SiteKey::name( 'log-file', $area, 16 ) . '.log';
	}

	/**
	 * Emails with most of the name hidden, like "j***@example.com".
	 *
	 * @param mixed $to Address or addresses.
	 * @return string
	 */
	private static function mask_emails( $to ): string {
		$list = is_array( $to ) ? $to : explode( ',', (string) $to );
		$out  = array();
		foreach ( $list as $email ) {
			$email = trim( (string) $email );
			$at    = strpos( $email, '@' );
			$out[] = false === $at ? '***' : substr( $email, 0, 1 ) . '***' . substr( $email, $at );
		}
		return implode( ', ', $out );
	}
}
