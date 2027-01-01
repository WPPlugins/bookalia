<?php
/**
 * The support file: one JSON file about this site, made on the site.
 *
 * @package Bookalia
 */

namespace Bookalia\Support;

use Bookalia\Calendars\GoogleCalendar;
use Bookalia\Core\Migrations\Migrator;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Options\DebugLog;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only counts and recent rows for the support file.

/**
 * Nothing is sent anywhere: the owner downloads the file and decides who gets it.
 * Every secret is removed (keys, tokens, passwords, webhook secrets). People's names,
 * emails and phones are never in it: sample records use placeholders.
 */
final class SupportFile {

	public const FORMAT = 1;

	public const SAMPLES = 50;

	/**
	 * Keys whose values are always removed, at any depth.
	 */
	public const SECRET_KEYS = '/pass|secret|token|key|auth|signature|nonce|cookie|salt|credential|private|bearer|webhook_sig|sid$/i';

	/**
	 * Keys that look secret but are safe and useful.
	 */
	private const SAFE_KEYS = '/^(phone_key|page_key|sort_key|key_area|publishable_key|public_key)$/i';

	/**
	 * Build the file.
	 *
	 * @param bool $samples Add the last 50 bookings, services, staff and locations, with placeholders for people.
	 * @return array
	 */
	public function build( bool $samples = false ): array {
		$out = array(
			'bookalia_support' => self::FORMAT,
			'made'             => gmdate( 'c' ),
			'site'             => $this->site(),
			'settings'         => $this->settings(),
			'modules'          => $this->modules(),
			'database'         => $this->database(),
			'errors'           => $this->errors(),
			'failed'           => $this->failed(),
			'jobs'             => $this->jobs(),
			'fixes'            => FixRunner::history_summary(),
		);
		if ( $samples ) {
			$out['samples'] = $this->samples();
		}

		/**
		 * The support file. Add-ons can add their version and plan. Secrets are removed after this filter.
		 *
		 * @param array $out     File.
		 * @param bool  $samples Whether sample records are in it.
		 */
		$out = (array) apply_filters( 'bookalia_support_file', $out, $samples );

		/**
		 * Something was done with a support file or a fix file, for an add-on's activity log.
		 *
		 * @param string $action  Short action key.
		 * @param string $message What happened, in plain words.
		 */
		do_action( 'bookalia_support_log', 'support_file', $samples ? 'Support file downloaded with sample records' : 'Support file downloaded' );
		return self::without_secrets( $out );
	}

	/**
	 * Remove every value whose key looks secret, at any depth.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function without_secrets( array $values ): array {
		foreach ( $values as $key => $value ) {
			if ( is_string( $key ) && ( is_string( $value ) || is_array( $value ) || is_object( $value ) ) && preg_match( self::SECRET_KEYS, $key ) && ! preg_match( self::SAFE_KEYS, $key ) ) {
				$values[ $key ] = ( '' === $value || null === $value || false === $value || array() === $value ) ? '' : '[removed]';
			} elseif ( is_array( $value ) ) {
				$values[ $key ] = self::without_secrets( $value );
			} elseif ( is_string( $value ) ) {
				$values[ $key ] = self::clean_string( $value );
			} elseif ( is_object( $value ) ) {
				$values[ $key ] = self::without_secrets( (array) json_decode( (string) wp_json_encode( $value ), true ) );
			}
		}
		return $values;
	}

	/**
	 * Hide things in free text that look like keys or card numbers.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	public static function clean_string( string $text ): string {
		// Stripe, PayPal, Anthropic and similar keys: sk_live_..., rk_test_..., sk-ant-..., whsec_..., xoxb-....
		$text = (string) preg_replace( '/\b(sk|rk|pk_live|whsec|xox[abp]|sk-ant|ghp|AKIA)[-_][A-Za-z0-9_\-]{8,}/', '[removed]', $text );
		// Long random strings (tokens) of 32 or more letters and numbers.
		$text = (string) preg_replace( '/\b[A-Za-z0-9_\-]{40,}\b/', '[removed]', $text );
		return DebugLog::clean_text( $text );
	}

	/**
	 * Versions, server and site details.
	 *
	 * @return array
	 */
	private function site(): array {
		global $wpdb;
		$theme   = wp_get_theme();
		$plugins = array();
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();
		foreach ( (array) get_option( 'active_plugins', array() ) as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$plugins[] = array(
					'name'    => (string) $all[ $file ]['Name'],
					'version' => (string) $all[ $file ]['Version'],
					'file'    => (string) $file,
				);
			}
		}
		return array(
			'url'           => home_url( '/' ),
			'bookalia'      => defined( 'BOOKALIA_VERSION' ) ? BOOKALIA_VERSION : '',
			'wordpress'     => get_bloginfo( 'version' ),
			'php'           => PHP_VERSION,
			'mysql'         => method_exists( $wpdb, 'db_server_info' ) ? (string) $wpdb->db_server_info() : (string) $wpdb->db_version(),
			'multisite'     => is_multisite(),
			'theme'         => array(
				'name'    => (string) $theme->get( 'Name' ),
				'version' => (string) $theme->get( 'Version' ),
				'parent'  => $theme->parent() ? (string) $theme->parent()->get( 'Name' ) : '',
			),
			'plugins'       => $plugins,
			'timezone'      => wp_timezone_string(),
			'locale'        => get_locale(),
			'debug'         => defined( 'WP_DEBUG' ) && WP_DEBUG,
			'memory_limit'  => (string) ini_get( 'memory_limit' ),
			'cron_disabled' => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'sodium'        => function_exists( 'sodium_crypto_sign_verify_detached' ),
		);
	}

	/**
	 * Every saved Bookalia setting, without secrets.
	 *
	 * @return array
	 */
	private function settings(): array {
		global $wpdb;
		$out   = array();
		$names = (array) $wpdb->get_col( $wpdb->prepare( 'SELECT option_name FROM %i WHERE option_name LIKE %s ORDER BY option_name', $wpdb->options, $wpdb->esc_like( 'bookalia_settings_' ) . '%' ) );
		foreach ( $names as $name ) {
			$value = get_option( $name );
			$out[ substr( (string) $name, strlen( 'bookalia_settings_' ) ) ] = is_array( $value ) ? self::without_secrets( $value ) : '[not a list]';
		}
		return $out;
	}

	/**
	 * Which modules are on.
	 *
	 * @return array
	 */
	private function modules(): array {
		$registry = Plugin::instance()->modules();
		$out      = array();
		foreach ( $registry->all() as $module ) {
			$id = (string) ( $module['id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$out[ $id ] = array(
				'plan'      => (string) ( $module['plan'] ?? '' ),
				'available' => $registry->available( $id ),
				'on'        => $registry->is_enabled( $id ),
			);
		}
		return $out;
	}

	/**
	 * Database versions and row counts of every Bookalia table.
	 *
	 * @return array
	 */
	private function database(): array {
		global $wpdb;
		$tables = (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'bookalia_' ) . '%' ) );
		$counts = array();
		foreach ( $tables as $table ) {
			$counts[ substr( (string) $table, strlen( $wpdb->prefix . 'bookalia_' ) ) ] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		}
		$modules = get_option( Migrator::MODULE_OPTION, array() );
		return array(
			'core_version'    => Migrator::current( Migrator::CORE ),
			'core_latest'     => Migrator::latest( Migrator::core_migrations() ),
			'module_versions' => is_array( $modules ) ? $modules : array(),
			'charset'         => (string) $wpdb->charset,
			'tables'          => $counts,
		);
	}

	/**
	 * Recent errors and the end of each debug log.
	 *
	 * @return array
	 */
	private function errors(): array {
		$logs = array();
		foreach ( DebugLog::areas() as $area ) {
			$text = DebugLog::read( $area );
			if ( '' === $text ) {
				continue;
			}
			$lines         = array_filter( explode( "\n", $text ) );
			$logs[ $area ] = array_values( array_slice( $lines, -50 ) );
		}
		return array(
			'recent'     => array_slice( ErrorLog::all(), -50 ),
			'debug_logs' => $logs,
		);
	}

	/**
	 * Recent failed emails, payments and calendar syncs.
	 *
	 * @return array
	 */
	private function failed(): array {
		global $wpdb;
		$emails   = array();
		$payments = array();
		if ( Schema::exists( 'message_log' ) ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, event, booking_id, who, channel, recipient, tries, created_at FROM %i WHERE status = 'failed' ORDER BY id DESC LIMIT %d", Schema::table( 'message_log' ), 20 ), ARRAY_A );
			foreach ( $rows as $row ) {
				$row['recipient'] = self::mask( (string) $row['recipient'] );
				$emails[]         = $row;
			}
		}
		if ( Schema::exists( 'payments' ) ) {
			$payments = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, booking_id, amount_cents, currency, method, gateway, status, kind, created_at, updated_at FROM %i WHERE status IN ('failed', 'replaced') ORDER BY id DESC LIMIT %d", Schema::table( 'payments' ), 20 ), ARRAY_A );
		}
		$calendar = array();
		foreach ( array_filter( explode( "\n", DebugLog::read( 'calendar_sync' ) ) ) as $line ) {
			if ( false !== stripos( $line, 'fail' ) ) {
				$calendar[] = $line;
			}
		}
		foreach ( ErrorLog::all() as $error ) {
			if ( 'calendar_sync' === ( $error['area'] ?? '' ) ) {
				$calendar[] = $error['time'] . ' UTC  ' . $error['message'];
			}
		}
		$google = class_exists( GoogleCalendar::class ) ? GoogleCalendar::data() : array();
		return array(
			'emails'   => $emails,
			'payments' => $payments,
			'calendar' => array(
				'google_connected' => ! empty( $google['refresh_token'] ),
				'google_error'     => (string) ( $google['error'] ?? '' ),
				'recent'           => array_slice( $calendar, -20 ),
			),
		);
	}

	/**
	 * Pending and failed Action Scheduler jobs for Bookalia.
	 *
	 * @return array
	 */
	private function jobs(): array {
		global $wpdb;
		$actions = $wpdb->prefix . 'actionscheduler_actions';
		if ( $actions !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $actions ) ) ) ) {
			return array(
				'pending' => array(),
				'failed'  => array(),
			);
		}
		$out = array();
		foreach ( array( 'pending', 'failed' ) as $status ) {
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT action_id, hook, status, scheduled_date_gmt, args, attempts, last_attempt_gmt FROM %i WHERE hook LIKE %s AND status = %s ORDER BY action_id DESC LIMIT %d', $actions, $wpdb->esc_like( 'bookalia' ) . '%', $status, 100 ), ARRAY_A );
			if ( 'failed' === $status ) {
				$logs = $wpdb->prefix . 'actionscheduler_logs';
				foreach ( $rows as $i => $row ) {
					$rows[ $i ]['last_message'] = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT message FROM %i WHERE action_id = %d ORDER BY log_id DESC LIMIT 1', $logs, (int) $row['action_id'] ) );
				}
			}
			$out[ $status ] = $rows;
		}
		return $out;
	}

	/**
	 * The last 50 bookings and services, and the owner's and address records. People's names, emails and phones are placeholders.
	 *
	 * @return array
	 */
	private function samples(): array {
		global $wpdb;
		$out = array();
		foreach ( array( 'bookings', 'services', 'staff', 'locations' ) as $table ) {
			if ( ! Schema::exists( $table ) ) {
				continue;
			}
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Schema::table( $table ), self::SAMPLES ), ARRAY_A );
			foreach ( $rows as $i => $row ) {
				$rows[ $i ] = self::placeholders( $table, $row );
			}
			$out[ $table ] = $rows;
		}
		if ( ! empty( $out['bookings'] ) && Schema::exists( 'booking_items' ) ) {
			$ids                   = array_map( 'intval', wp_list_pluck( $out['bookings'], 'id' ) );
			$out['booking_items']  = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE booking_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ')', array_merge( array( Schema::table( 'booking_items' ) ), $ids ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- One %d per id.
			$customers             = array_values( array_unique( array_filter( array_map( 'intval', wp_list_pluck( $out['bookings'], 'customer_id' ) ) ) ) );
			$out['customers_note'] = sprintf( 'Customers %d in total. Their names, emails and phones are not in this file.', count( $customers ) );
		}
		return $out;
	}

	/**
	 * Replace people's details with placeholders.
	 *
	 * @param string $table Table.
	 * @param array  $row   Row.
	 * @return array
	 */
	public static function placeholders( string $table, array $row ): array {
		$id = (int) ( $row['id'] ?? 0 );
		if ( 'bookings' === $table ) {
			foreach ( array( 'private_note', 'customer_note', 'answers', 'meeting_link', 'manage_token_hash' ) as $col ) {
				if ( isset( $row[ $col ] ) && '' !== (string) $row[ $col ] ) {
					$row[ $col ] = '[removed]';
				}
			}
			foreach ( $row as $col => $value ) {
				if ( preg_match( '/name|email|phone|address|ip$/', (string) $col ) && '' !== (string) $value ) {
					$row[ $col ] = '[removed]';
				}
			}
			if ( ! empty( $row['customer_id'] ) ) {
				$row['customer'] = 'Customer ' . (int) $row['customer_id'];
			}
			return $row;
		}
		if ( 'staff' === $table ) {
			foreach ( array( 'name', 'first_name', 'last_name', 'email', 'phone', 'phone_code', 'note', 'bio', 'google_calendar' ) as $col ) {
				if ( isset( $row[ $col ] ) && '' !== (string) $row[ $col ] ) {
					$row[ $col ] = 'email' === $col ? 'staff' . $id . '@example.invalid' : ( 'phone' === $col ? '000 000 000' : '[removed]' );
				}
			}
			return $row;
		}
		if ( 'locations' === $table ) {
			foreach ( $row as $col => $value ) {
				if ( '' !== (string) $value && preg_match( '/name|email|phone|address|suburb|city|state|postcode|country|lat|lng|map|note|description/', (string) $col ) ) {
					$row[ $col ] = 'email' === $col ? 'location' . $id . '@example.invalid' : ( 'phone' === $col ? '000 000 000' : '[removed]' );
				}
			}
		}
		return $row;
	}

	/**
	 * An email or phone with most of it hidden.
	 *
	 * @param string $to Address.
	 * @return string
	 */
	private static function mask( string $to ): string {
		$at = strpos( $to, '@' );
		if ( false !== $at ) {
			return substr( $to, 0, 1 ) . '***' . substr( $to, $at );
		}
		return '' === $to ? '' : '***' . substr( $to, -3 );
	}
}
