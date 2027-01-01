<?php
/**
 * The card form page on the owner's site (Stripe Payment Element).
 *
 * @package Bookalia
 */

namespace Bookalia\Payments;

use Bookalia\Front\Shortcodes;
use Bookalia\Services\Money;

defined( 'ABSPATH' ) || exit;

/**
 * Every Stripe payment that uses the card form gets a short random address on the site
 * (?bookalia_card=…). It shows what to pay and Stripe's card form, styled like the site.
 * The details live in a transient for the time to pay, so the address holds no secret
 * itself and stops working after that. The booking form and the portal show the same card
 * form in place, using config_for_url(), without opening this page.
 */
final class CardPage {

	public const PARAM = 'bookalia_card';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_render' ), 1 );
	}

	/**
	 * Save a payment's details and give its address.
	 *
	 * @param array $data intent, client_secret, success, cancel, cents, currency, label.
	 * @return string
	 */
	public static function open( array $data ): string {
		$token = wp_generate_password( 32, false, false );
		$mins  = max( 30, (int) PaymentSettings::all()['pay_minutes'] ) + 30;
		set_transient( 'bookalia_card_' . $token, $data, $mins * MINUTE_IN_SECONDS );
		return add_query_arg( self::PARAM, $token, home_url( '/' ) );
	}

	/**
	 * The saved details for a token.
	 *
	 * @param string $token Token.
	 * @return array|null
	 */
	public static function get( string $token ): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9]{32}$/', $token ) ) {
			return null;
		}
		$data = get_transient( 'bookalia_card_' . $token );
		return is_array( $data ) && ! empty( $data['client_secret'] ) ? $data : null;
	}

	/**
	 * What the website script needs to show the card form, from a card page address.
	 *
	 * @param string $url Address a gateway gave.
	 * @return array|null Null when the address is not a card page.
	 */
	public static function config_for_url( string $url ): ?array {
		$query = (string) wp_parse_url( $url, PHP_URL_QUERY );
		parse_str( $query, $args );
		$token = isset( $args[ self::PARAM ] ) ? (string) $args[ self::PARAM ] : '';
		$data  = '' !== $token ? self::get( $token ) : null;
		return $data ? self::config( $data ) : null;
	}

	/**
	 * Config for the website script. Never holds the secret key.
	 *
	 * @param array $data Saved details.
	 * @return array
	 */
	public static function config( array $data ): array {
		return array(
			'key'          => (string) PaymentSettings::all()['stripe_public'],
			'clientSecret' => (string) $data['client_secret'],
			'returnUrl'    => (string) $data['success'],
			'cancelUrl'    => (string) $data['cancel'],
			'amount'       => Money::format( (int) $data['cents'], (string) $data['currency'] ),
			'label'        => (string) $data['label'],
		);
	}

	/**
	 * Show the page when the address asks for it.
	 *
	 * @return void
	 */
	public static function maybe_render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- A random token in the address opens a payment page; nothing is changed here.
		$token = isset( $_GET[ self::PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::PARAM ] ) ) : '';
		if ( '' === $token ) {
			return;
		}
		$data = self::get( $token );
		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow', true );
		Shortcodes::enqueue();
		Shortcodes::stripe_script( true );
		// This page prints its own title.
		remove_action( 'wp_head', '_wp_render_title_tag', 1 );
		$title  = __( 'Pay by card', 'bookalia' );
		$config = $data ? self::config( $data ) : null;
		$dir    = is_rtl() ? 'rtl' : 'ltr';
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php echo esc_html( $title . ' · ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ); ?></title>
		<?php wp_head(); ?>
</head>
<body <?php body_class( 'bookalia-card-page' ); ?>>
		<?php wp_body_open(); ?>
<main style="max-width:520px;margin:0 auto;padding:32px 16px;">
	<div class="bkf" dir="<?php echo esc_attr( $dir ); ?>">
		<?php if ( $config ) : ?>
		<div data-bookalia-card="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<p class="bkf-loading"><?php esc_html_e( 'Loading the card form…', 'bookalia' ); ?></p>
		</div>
		<?php else : ?>
		<div class="bkf-card bkf-done">
			<h2><?php esc_html_e( 'This payment page has closed', 'bookalia' ); ?></h2>
			<p><?php esc_html_e( 'The time to pay ran out, or it is already paid. Go back and try again.', 'bookalia' ); ?></p>
			<p><a class="bkf-btn pri" href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Back to the website', 'bookalia' ); ?></a></p>
		</div>
		<?php endif; ?>
	</div>
</main>
		<?php wp_footer(); ?>
</body>
</html>
		<?php
		exit;
	}
}
