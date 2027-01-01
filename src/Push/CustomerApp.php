<?php
/**
 * The customers' app: the account page as a home screen app, and app notifications for their
 * own bookings (reminders, confirmed, moved, cancelled).
 *
 * @package Bookalia
 */

namespace Bookalia\Push;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Front\Pages\BookingLink;
use Bookalia\Front\Pages\Pages;
use Bookalia\I18n\Multilingual;
use Bookalia\Notifications\Mailer;
use Bookalia\Notifications\Templates;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is sent before a customer taps "Turn on reminders" on a device and allows notifications:
 * that is the opt-in for the browser's push service. The owner can switch it off for everyone
 * (Notifications, "Send reminders by app notification").
 */
final class CustomerApp {

	public const MANIFEST = 'bookalia_site_manifest';
	public const WORKER   = 'bookalia_site_sw';
	public const OPTION   = 'bookalia_customer_push';
	public const HOOK     = 'bookalia_customer_push_send';

	/**
	 * Booking messages that also go to the customer's devices.
	 */
	public const EVENTS = array( 'remind', 'remind2', 'approved', 'moved', 'cancelled', 'rejected' );

	/**
	 * Add the hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'wp_ajax_' . self::MANIFEST, array( self::class, 'manifest' ) );
		add_action( 'wp_ajax_nopriv_' . self::MANIFEST, array( self::class, 'manifest' ) );
		add_action( 'wp_ajax_' . self::WORKER, array( self::class, 'worker' ) );
		add_action( 'wp_ajax_nopriv_' . self::WORKER, array( self::class, 'worker' ) );
		add_action( 'bookalia_notification_event', array( self::class, 'on_event' ), 20, 3 );
		add_action( self::HOOK, array( self::class, 'deliver' ), 10, 2 );
		add_action( 'bookalia_customer_erased', array( Subscriptions::class, 'delete_customer' ) );
	}

	/**
	 * Whether the owner allows app notifications for customers (on unless switched off).
	 *
	 * @return bool
	 */
	public static function on(): bool {
		return '0' !== (string) get_option( self::OPTION, '1' );
	}

	/**
	 * Address of the manifest or the worker.
	 *
	 * @param string $action MANIFEST or WORKER.
	 * @return string
	 */
	public static function url( string $action ): string {
		return admin_url( 'admin-ajax.php?action=' . $action );
	}

	/**
	 * Where the app opens: the customer account page, or the home page.
	 *
	 * @return string
	 */
	public static function start(): string {
		$account = ( new Pages() )->url( 'my-account' );
		return '' !== $account ? $account : home_url( '/' );
	}

	/**
	 * The worker's scope: the path of the account page, so it never looks after other pages.
	 *
	 * @return string
	 */
	public static function scope(): string {
		$path = (string) wp_parse_url( self::start(), PHP_URL_PATH );
		return '' !== $path ? trailingslashit( $path ) : '/';
	}

	/**
	 * The app's scope as a full address: the account page, where customers sign in (password,
	 * email code or passkey), see their dashboard and sign out, all inside the app. Booking links
	 * from notifications open on top and close back to the account page.
	 *
	 * @return string
	 */
	public static function scope_url(): string {
		$parts = wp_parse_url( self::start() );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return home_url( '/' );
		}
		return ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] . ( empty( $parts['port'] ) ? '' : ':' . $parts['port'] ) . self::scope();
	}

	/**
	 * What the website script needs.
	 *
	 * @return array
	 */
	public static function for_js(): array {
		return array(
			'manifest'  => self::url( self::MANIFEST ),
			'worker'    => self::url( self::WORKER ),
			'scope'     => self::scope(),
			'icon'      => self::icon( 180 ),
			'name'      => self::name(),
			'reminders' => self::on(),
			'key'       => self::on() ? Keys::public_key_saved() : '',
		);
	}

	/**
	 * The business name.
	 *
	 * @return string
	 */
	private static function name(): string {
		$name = (string) \Bookalia\Core\Plugin::instance()->settings()->get( 'general', 'business_name' );
		return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * The site icon at a size, or Bookalia's app icon.
	 *
	 * @param int $size Pixels.
	 * @return string
	 */
	private static function icon( int $size ): string {
		$site = function_exists( 'get_site_icon_url' ) ? (string) get_site_icon_url( $size ) : '';
		if ( '' !== $site ) {
			return $site;
		}
		return BOOKALIA_URL . 'assets/app/' . ( $size > 192 ? 'icon-512.png' : ( 180 === $size ? 'apple-touch-icon.png' : 'icon-192.png' ) );
	}

	/**
	 * The manifest.
	 *
	 * @return array
	 */
	public static function manifest_data(): array {
		$name  = self::name();
		$short = function_exists( 'mb_strimwidth' ) ? mb_strimwidth( $name, 0, 14, '' ) : substr( $name, 0, 14 );
		return array(
			'name'             => $name,
			'short_name'       => '' !== $short ? $short : $name,
			/* translators: %s: business word for bookings. */
			'description'      => sprintf( __( 'Your %s, reminders and account.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
			'id'               => add_query_arg( 'bookalia-app', 'site', home_url( '/' ) ),
			'start_url'        => self::start(),
			'scope'            => self::scope_url(),
			'display'          => 'standalone',
			'background_color' => \Bookalia\Front\SiteLook::page_accent(),
			'theme_color'      => \Bookalia\Front\SiteLook::page_accent(),
			'lang'             => \Bookalia\I18n\Languages::html_lang(),
			'dir'              => \Bookalia\I18n\Languages::is_rtl() ? 'rtl' : 'ltr',
			'icons'            => array(
				array(
					'src'     => self::icon( 192 ),
					'sizes'   => '192x192',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
				array(
					'src'     => self::icon( 512 ),
					'sizes'   => '512x512',
					'type'    => 'image/png',
					'purpose' => 'any',
				),
			),
		);
	}

	/**
	 * Send the manifest.
	 *
	 * @return void
	 */
	public static function manifest(): void {
		nocache_headers();
		header( 'Content-Type: application/manifest+json; charset=utf-8' );
		echo wp_json_encode( self::manifest_data(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * The worker: it only shows notifications and opens the booking when one is tapped. It has no
	 * fetch handler, so it never changes how pages load.
	 *
	 * @return string
	 */
	public static function worker_js(): string {
		$vars = wp_json_encode(
			array(
				'home'  => home_url( '/' ),
				'start' => self::start(),
				'icon'  => self::icon( 192 ),
				'title' => self::name(),
			),
			JSON_UNESCAPED_SLASHES
		);
		// The code is a plain file in the plugin; only its settings line is filled in here.
		$code = (string) file_get_contents( BOOKALIA_PATH . 'assets/app/site-sw.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this plugin.
		$code = (string) preg_replace( '#\A/\*.*?\*/\n#s', '', $code );
		return strtr( $code, array( '{ /* BOOKALIA_CONFIG */ }' => (string) $vars ) );
	}

	/**
	 * Send the worker. It may look after the account page, which is outside admin-ajax.php's folder.
	 *
	 * @return void
	 */
	public static function worker(): void {
		nocache_headers();
		header( 'Content-Type: application/javascript; charset=utf-8' );
		header( 'Service-Worker-Allowed: ' . self::scope() );
		echo self::worker_js(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed code; the values in it are JSON encoded.
		exit;
	}

	/**
	 * A booking message went out: queue the app notification for the customer's devices.
	 *
	 * @param string   $event    Event key.
	 * @param int      $id       Booking id.
	 * @param string[] $skip_who People not to send to (the customer turned reminders off, or asked
	 *                           for no messages).
	 * @return void
	 */
	public static function on_event( $event, $id, $skip_who = array() ): void {
		$event = (string) $event;
		if ( ! self::on() || ! in_array( $event, self::EVENTS, true ) || in_array( 'customer', (array) $skip_who, true ) ) {
			return;
		}
		// Reminders follow the reminder switches in Notifications.
		if ( in_array( $event, array( 'remind', 'remind2' ), true ) && empty( Templates::get( $event, 'customer' )['on'] ) ) {
			return;
		}
		$booking = ( new BookingRepository() )->find( (int) $id );
		if ( ! $booking || ( ! Subscriptions::for_customer( (int) $booking['customer_id'] ) && ! Subscriptions::for_booking( (int) $booking['customer_id'], (int) $booking['id'] ) ) ) {
			return;
		}
		$args = array( (int) $id, $event );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, $args, Push::GROUP );
			return;
		}
		wp_schedule_single_event( time(), self::HOOK, $args );
	}

	/**
	 * Send one booking message to the customer's devices.
	 *
	 * @param int    $id    Booking id.
	 * @param string $event Event key.
	 * @return int How many devices got it.
	 */
	public static function deliver( $id, $event ): int {
		$booking = ( new BookingRepository() )->find( (int) $id );
		if ( ! $booking || ! self::on() ) {
			return 0;
		}
		$customer = (int) $booking['customer_id'];
		// Checked again when sending: the customer may have turned reminders off since.
		if ( in_array( (string) $event, array( 'remind', 'remind2' ), true ) && ! Mailer::wants_reminders( $customer ) ) {
			return 0;
		}
		$subs = array_merge( Subscriptions::for_customer( $customer ), Subscriptions::for_booking( $customer, (int) $booking['id'] ) );
		if ( ! $subs ) {
			return 0;
		}
		$message = Multilingual::in_locale(
			(string) ( $booking['locale'] ?? '' ),
			static fn() => self::message( (string) $event, $booking )
		);
		if ( ! is_array( $message ) ) {
			return 0;
		}
		$sent = 0;
		foreach ( $subs as $sub ) {
			if ( Push::push( $sub, $message, null, in_array( (string) $event, array( 'remind2', 'cancelled' ), true ) ? 'high' : 'normal' ) ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * The message for a booking event, like "Tomorrow at 10:15 am: Japanese head spa at Kumo The Rocks".
	 *
	 * @param string $event   Event key.
	 * @param array  $booking Booking.
	 * @return array|null title, body, url, tag.
	 */
	public static function message( string $event, array $booking ): ?array {
		$ts = strtotime( (string) $booking['start'] );
		if ( ! $ts ) {
			return null;
		}
		$zone  = new \DateTimeZone( (string) $booking['timezone'] );
		$time  = wp_date( (string) get_option( 'time_format', 'g:i a' ), $ts, $zone );
		$day   = wp_date( 'D j M', $ts, $zone );
		$where = '' !== (string) ( $booking['location'] ?? '' ) ? (string) $booking['location'] : self::name();
		$what  = (string) $booking['service'];
		$lines = array(
			// Usually sent one day before. On another day it names the day.
			'remind'    => wp_date( 'Y-m-d', time() + DAY_IN_SECONDS, $zone ) === wp_date( 'Y-m-d', $ts, $zone )
				/* translators: 1: time, 2: service, 3: place. */
				? sprintf( __( 'Tomorrow at %1$s: %2$s at %3$s', 'bookalia' ), $time, $what, $where )
				/* translators: 1: day, 2: time, 3: service, 4: place. */
				: sprintf( __( '%1$s at %2$s: %3$s at %4$s', 'bookalia' ), $day, $time, $what, $where ),
			/* translators: 1: time, 2: service, 3: place. */
			'remind2'   => sprintf( __( 'Soon, at %1$s: %2$s at %3$s', 'bookalia' ), $time, $what, $where ),
			/* translators: 1: service, 2: day, 3: time. */
			'approved'  => sprintf( __( 'Confirmed: %1$s, %2$s at %3$s', 'bookalia' ), $what, $day, $time ),
			/* translators: 1: service, 2: day, 3: time. */
			'moved'     => sprintf( __( 'Moved: %1$s, now %2$s at %3$s', 'bookalia' ), $what, $day, $time ),
			/* translators: 1: service, 2: day, 3: time. */
			'cancelled' => sprintf( __( 'Cancelled: %1$s, %2$s at %3$s', 'bookalia' ), $what, $day, $time ),
			/* translators: 1: service, 2: day, 3: time. */
			'rejected'  => sprintf( __( 'Not confirmed: %1$s, %2$s at %3$s', 'bookalia' ), $what, $day, $time ),
		);
		if ( ! isset( $lines[ $event ] ) ) {
			return null;
		}
		$links = new BookingLink();
		$url   = $links->url( 'confirmed', (int) $booking['id'], $links->token( (int) $booking['id'] ) );
		/**
		 * Filter a customer's app notification. Return null to send nothing.
		 *
		 * @param array|null $message title, body, url, tag.
		 * @param string     $event   Event key.
		 * @param array      $booking Booking.
		 */
		$message = apply_filters(
			'bookalia_customer_push_message',
			array(
				'title' => self::name(),
				'body'  => wp_strip_all_tags( $lines[ $event ] ),
				'url'   => '' !== $url ? $url : self::start(),
				'tag'   => 'booking-' . (int) $booking['id'],
				'event' => $event,
			),
			$event,
			$booking
		);
		return is_array( $message ) ? $message : null;
	}
}
