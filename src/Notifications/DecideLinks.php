<?php
/**
 * Approve and Reject buttons in the team emails for bookings that wait to be confirmed.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\BookingService;

defined( 'ABSPATH' ) || exit;

/**
 * Each link is signed with Bookalia's own site secret, ends after LIFE and works once: it only
 * acts while the booking still waits, and a used link is remembered until it would end.
 * Opening a link shows a small page with one button, so email scanners that open links
 * never approve anything by themselves. The button posts back and shows the result.
 */
final class DecideLinks {

	public const LIFE = 3 * DAY_IN_SECONDS;

	public const ACTS = array( 'approve', 'reject' );

	/**
	 * True while a link is changing a booking (the decline email goes out, not "cancelled").
	 *
	 * @var bool
	 */
	public static bool $deciding = false;

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_page' ), 1 );
	}

	/**
	 * A signed link.
	 *
	 * @param int    $booking Booking id.
	 * @param string $act     approve or reject.
	 * @param int    $now     Time, for tests.
	 * @return string
	 */
	public static function url( int $booking, string $act, int $now = 0 ): string {
		$exp   = ( $now ? $now : time() ) + self::LIFE;
		$nonce = wp_generate_password( 12, false, false );
		return add_query_arg(
			array(
				'bookalia_decide' => $act,
				'bookalia_b'      => $booking,
				'bookalia_e'      => $exp,
				'bookalia_n'      => $nonce,
				'bookalia_s'      => self::sign( $booking, $act, $exp, $nonce ),
			),
			home_url( '/' )
		);
	}

	/**
	 * Link values for the team email of a booking that waits. Empty for any other booking.
	 *
	 * @param array $booking Booking.
	 * @return array{approve_link?: string, reject_link?: string}
	 */
	public static function values( array $booking ): array {
		if ( 'pending' !== (string) ( $booking['status'] ?? '' ) || empty( $booking['id'] ) ) {
			return array();
		}
		return array(
			'approve_link' => self::url( (int) $booking['id'], 'approve' ),
			'reject_link'  => self::url( (int) $booking['id'], 'reject' ),
		);
	}

	/**
	 * The two buttons, added under a team email that does not place them itself.
	 *
	 * @return string HTML with {approve_link} and {reject_link}.
	 */
	public static function buttons(): string {
		$btn = 'display:inline-block;padding:12px 22px;border-radius:10px;font-weight:700;text-decoration:none;margin:4px';
		return '<p style="margin:24px 0 0;text-align:center">'
			. '<a href="{approve_link}" style="' . $btn . ';background:#16A34A;color:#ffffff">' . esc_html__( 'Approve', 'bookalia' ) . '</a> '
			. '<a href="{reject_link}" style="' . $btn . ';background:#DC2626;color:#ffffff">' . esc_html__( 'Reject', 'bookalia' ) . '</a>'
			. '</p><p style="margin:8px 0 0;text-align:center;font-size:12px;color:#5F6079">' . esc_html__( 'The buttons work once and stop working after 3 days.', 'bookalia' ) . '</p>';
	}

	/**
	 * Check a link.
	 *
	 * @param array $q   act, b, e, n, s.
	 * @param int   $now Time, for tests.
	 * @return array{ok: bool, booking: int, act: string, message: string}
	 */
	public static function check( array $q, int $now = 0 ): array {
		$now   = $now ? $now : time();
		$act   = sanitize_key( (string) ( $q['act'] ?? '' ) );
		$id    = absint( $q['b'] ?? 0 );
		$exp   = absint( $q['e'] ?? 0 );
		$nonce = preg_replace( '/[^A-Za-z0-9]/', '', (string) ( $q['n'] ?? '' ) );
		$sig   = preg_replace( '/[^a-f0-9]/', '', (string) ( $q['s'] ?? '' ) );
		$out   = array(
			'ok'      => false,
			'booking' => $id,
			'act'     => $act,
			'message' => __( 'This link is not valid.', 'bookalia' ),
		);
		if ( ! in_array( $act, self::ACTS, true ) || ! $id || ! $exp || '' === $nonce || ! hash_equals( self::sign( $id, $act, $exp, (string) $nonce ), (string) $sig ) ) {
			return $out;
		}
		if ( $exp < $now ) {
			$out['message'] = sprintf( /* translators: %s: business word, like service or client. */ __( 'This link has run out. Open the %s in Bookalia to change it.', 'bookalia' ), bookalia_term( 'booking' ) );
			return $out;
		}
		if ( get_transient( self::used_key( (string) $sig ) ) ) {
			$out['message'] = __( 'This link was used already.', 'bookalia' );
			return $out;
		}
		$booking = ( new BookingRepository() )->find( $id );
		if ( ! $booking ) {
			$out['message'] = sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s was deleted.', 'bookalia' ), bookalia_term( 'booking' ) );
			return $out;
		}
		if ( 'pending' !== $booking['status'] ) {
			$out['message'] = sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s does not wait to be confirmed any more. Someone already decided.', 'bookalia' ), bookalia_term( 'booking' ) );
			return $out;
		}
		$out['ok']      = true;
		$out['message'] = '';
		return $out;
	}

	/**
	 * Use a link: approve or reject the booking once.
	 *
	 * @param array $q   act, b, e, n, s.
	 * @param int   $now Time, for tests.
	 * @return array{ok: bool, message: string}
	 */
	public static function apply( array $q, int $now = 0 ): array {
		$check = self::check( $q, $now );
		if ( ! $check['ok'] ) {
			return array(
				'ok'      => false,
				'message' => $check['message'],
			);
		}
		$sig = preg_replace( '/[^a-f0-9]/', '', (string) $q['s'] );
		// Mark first, so two clicks at once can not both act.
		set_transient( self::used_key( (string) $sig ), 1, self::LIFE + HOUR_IN_SECONDS );
		$approve        = 'approve' === $check['act'];
		self::$deciding = true;
		$done           = ( new BookingService() )->set_status( array( $check['booking'] ), $approve ? 'confirmed' : 'cancelled' );
		self::$deciding = false;
		if ( is_wp_error( $done ) ) {
			delete_transient( self::used_key( (string) $sig ) );
			return array(
				'ok'      => false,
				'message' => $done->get_error_message(),
			);
		}
		( new BookingRepository() )->log( $check['booking'], 'email_link', array( 'act' => $check['act'] ) );
		return array(
			'ok'      => true,
			'message' => $approve
				/* translators: %s: booking word, like "booking". */
				? sprintf( __( 'The %s is confirmed. We let the person know.', 'bookalia' ), bookalia_term( 'booking' ) )
				/* translators: %s: booking word, like "booking". */
				: sprintf( __( 'The %s is declined. We let the person know.', 'bookalia' ), bookalia_term( 'booking' ) ),
		);
	}

	/**
	 * Show the confirm page or the result page.
	 *
	 * @return void
	 */
	public static function maybe_page(): void {
		// phpcs:disable WordPress.Security.NonceVerification -- The signed link is the secret; the form also has a nonce.
		if ( ! isset( $_REQUEST['bookalia_decide'] ) ) {
			return;
		}
		// Own names (bookalia_b and so on), so WordPress' own query vars like "s" (search) are
		// never set. Links in emails sent before 0.9.11 use the short names; they still work.
		$read = static function ( string $key ): string {
			foreach ( array( 'bookalia_' . $key, $key ) as $name ) {
				if ( isset( $_REQUEST[ $name ] ) ) {
					return sanitize_text_field( wp_unslash( $_REQUEST[ $name ] ) );
				}
			}
			return '';
		};
		$q    = array(
			'act' => sanitize_key( wp_unslash( $_REQUEST['bookalia_decide'] ) ),
			'b'   => absint( $read( 'b' ) ),
			'e'   => absint( $read( 'e' ) ),
			'n'   => $read( 'n' ),
			's'   => $read( 's' ),
		);
		$post = isset( $_SERVER['REQUEST_METHOD'] ) && 'post' === sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) );
		// phpcs:enable WordPress.Security.NonceVerification
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		if ( $post ) {
			$nonce  = isset( $_POST['_bkdecide'] ) ? sanitize_text_field( wp_unslash( $_POST['_bkdecide'] ) ) : '';
			$result = wp_verify_nonce( $nonce, 'bookalia_decide_' . $q['b'] )
				? self::apply( $q )
				: array(
					'ok'      => false,
					'message' => __( 'This page was open too long. Open the link from the email again.', 'bookalia' ),
				);
			self::page( $result['ok'] ? __( 'Done', 'bookalia' ) : __( 'Nothing changed', 'bookalia' ), $result['message'], '' );
		}
		$check = self::check( $q );
		if ( ! $check['ok'] ) {
			self::page( __( 'Nothing changed', 'bookalia' ), $check['message'], '' );
		}
		$booking = (array) ( new BookingRepository() )->find( $q['b'] );
		$what    = trim( $booking['service'] . ', ' . $booking['customer'] . ', ' . $booking['date'] . ' ' . $booking['time'], ' ,' );
		$approve = 'approve' === $q['act'];
		$form    = '<form method="post" action="' . esc_url(
			add_query_arg(
				array(
					'bookalia_decide' => $q['act'],
					'bookalia_b'      => $q['b'],
					'bookalia_e'      => $q['e'],
					'bookalia_n'      => $q['n'],
					'bookalia_s'      => $q['s'],
				),
				home_url( '/' )
			)
		) . '">'
			. wp_nonce_field( 'bookalia_decide_' . $q['b'], '_bkdecide', false, false )
			. '<button type="submit" class="bk-dc-btn ' . ( $approve ? 'ok' : 'no' ) . '">' . esc_html( $approve ? __( 'Yes, approve it', 'bookalia' ) : __( 'Yes, reject it', 'bookalia' ) ) . '</button></form>';
		self::page(
			/* translators: %s: booking word, like "booking". */
			$approve ? sprintf( __( 'Approve this %s?', 'bookalia' ), bookalia_term( 'booking' ) ) : sprintf( __( 'Reject this %s?', 'bookalia' ), bookalia_term( 'booking' ) ),
			$what,
			$form
		);
	}

	/**
	 * A small page and stop.
	 *
	 * @param string $title Title.
	 * @param string $text  Text.
	 * @param string $form  Form HTML, already escaped.
	 * @return void
	 */
	private static function page( string $title, string $text, string $form ): void {
		status_header( 200 );
		header( 'Content-Type: text/html; charset=utf-8' );
		$dir = \Bookalia\I18n\Languages::is_rtl() ? 'rtl' : 'ltr';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- $form is built from escaped parts above.
		echo '<!doctype html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '" dir="' . esc_attr( $dir ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . esc_html( $title ) . '</title>'
			. \Bookalia\Core\InlineAssets::file( 'bookalia-decide', 'assets/pages/decide.css' ) . '</head>'
			. '<body><main class="c"><h1>' . esc_html( $title ) . '</h1><p>' . esc_html( $text ) . '</p>' . $form . '</main></body></html>';
		// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Signature.
	 *
	 * @param int    $booking Booking.
	 * @param string $act     Act.
	 * @param int    $exp     End time.
	 * @param string $nonce   Random part.
	 * @return string
	 */
	private static function sign( int $booking, string $act, int $exp, string $nonce ): string {
		return \Bookalia\Core\SiteKey::sign( 'decide-link', $booking . '|' . $act . '|' . $exp . '|' . $nonce );
	}

	/**
	 * Transient key for a used link.
	 *
	 * @param string $sig Signature.
	 * @return string
	 */
	private static function used_key( string $sig ): string {
		return 'bookalia_dec_' . substr( $sig, 0, 40 );
	}
}
