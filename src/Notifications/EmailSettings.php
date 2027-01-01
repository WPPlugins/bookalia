<?php
/**
 * How Bookalia emails look and how they are sent.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * The look (logo, name, colour, footer) starts from the site's own settings, and the owner
 * can change it. Sending can go through the site's normal mail or an SMTP server.
 */
final class EmailSettings {

	public const MODULE = 'emails';

	/**
	 * The SMTP password is kept in its own option and never sent to the browser.
	 */
	public const PASS_OPTION = 'bookalia_smtp_pass';

	/**
	 * The old default email colour. A saved value equal to it means the owner picked nothing.
	 */
	public const OLD_ACCENT = '#5B4BF5';

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		Plugin::instance()->settings()->register( self::MODULE, self::schema() );
		add_action( 'phpmailer_init', array( self::class, 'smtp' ) );
		add_action( 'update_option_' . \Bookalia\Core\Settings::option_name( 'general' ), array( self::class, 'business_renamed' ), 10, 2 );
	}

	/**
	 * When the business name changes, a sender name or email name that was only a copy of the
	 * old business name is cleared, so emails follow the new name. Before this, an old saved
	 * copy kept sending mail under a business name that was no longer used.
	 *
	 * @param mixed $old        Old general settings.
	 * @param mixed $now_values New general settings.
	 * @return void
	 */
	public static function business_renamed( $old, $now_values ): void {
		$was = trim( (string) ( is_array( $old ) ? ( $old['business_name'] ?? '' ) : '' ) );
		$now = trim( (string) ( is_array( $now_values ) ? ( $now_values['business_name'] ?? '' ) : '' ) );
		if ( '' === $was || $was === $now ) {
			return;
		}
		$all   = self::all();
		$clear = array();
		foreach ( array( 'from_name', 'name' ) as $key ) {
			if ( 0 === strcasecmp( trim( (string) $all[ $key ] ), $was ) ) {
				$clear[ $key ] = '';
			}
		}
		if ( $clear ) {
			Plugin::instance()->settings()->update( self::MODULE, $clear );
		}
	}

	/**
	 * The email style: "designed" (logo, colour bar, card and buttons) or "simple" (looks like
	 * a normal message: plain white, the business name as text and normal links).
	 *
	 * @return string
	 */
	public static function style(): string {
		return 'simple' === (string) ( self::all()['style'] ?? '' ) ? 'simple' : 'designed';
	}

	/**
	 * Settings fields.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'style'       => array(
				'type'    => 'enum',
				'default' => 'designed',
				'choices' => array( 'designed', 'simple' ),
			),
			'logo_id'     => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
			),
			'show_logo'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			'name'        => array(
				'type'    => 'string',
				'default' => '',
			),
			'accent'      => array(
				'type'    => 'color',
				'default' => self::OLD_ACCENT,
			),
			'background'  => array(
				'type'    => 'color',
				'default' => '#F4F4F8',
			),
			'footer'      => array(
				'type'    => 'text',
				'default' => '',
			),
			'review_link' => array(
				'type'    => 'url',
				'default' => '',
			),
			// A small "Made with Bookalia" line at the bottom of emails. Off unless the owner turns it on.
			'credit'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'from_name'   => array(
				'type'    => 'string',
				'default' => '',
			),
			'from_email'  => array(
				'type'    => 'email',
				'default' => '',
			),
			'smtp_on'     => array(
				'type'    => 'bool',
				'default' => false,
			),
			'smtp_host'   => array(
				'type'    => 'string',
				'default' => '',
			),
			'smtp_port'   => array(
				'type'    => 'int',
				'default' => 587,
				'min'     => 1,
				'max'     => 65535,
			),
			'smtp_secure' => array(
				'type'    => 'enum',
				'default' => 'tls',
				'choices' => array( 'none', 'ssl', 'tls' ),
			),
			'smtp_auth'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			'smtp_user'   => array(
				'type'    => 'string',
				'default' => '',
			),
		);
	}

	/**
	 * Saved settings.
	 *
	 * @return array
	 */
	public static function all(): array {
		return Plugin::instance()->settings()->all( self::MODULE );
	}

	/**
	 * Settings for the admin screen, with what the site gives when a field is empty.
	 *
	 * @return array
	 */
	public static function for_admin(): array {
		$all                   = self::all();
		$brand                 = self::brand();
		$all['has_pass']       = '' !== (string) get_option( self::PASS_OPTION, '' );
		$all['can_send_setup'] = self::may_change_sending();
		$all['logo_url']       = $brand['logo'];
		$all['site_name']      = self::site_name();
		$all['site_from']      = self::site_from();
		// What emails use while the owner has not picked a colour: the website accent.
		$all['site_accent'] = \Bookalia\Front\SiteLook::page_accent();
		return $all;
	}

	/**
	 * The settings that decide how every email of the site is sent, and who it comes from
	 * (customers' answers go to the sender).
	 */
	public const TRANSPORT = array( 'from_name', 'from_email', 'smtp_on', 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_auth', 'smtp_user' );

	/**
	 * Whether these values would change how the site sends email.
	 *
	 * @param array $values Values from the request.
	 * @return bool
	 */
	public static function changes_sending( array $values ): bool {
		if ( ( isset( $values['smtp_pass'] ) && '' !== \Bookalia\Support\HookInput::raw( $values['smtp_pass'] ) ) || ! empty( $values['clear_pass'] ) ) {
			return true;
		}
		$now  = self::all();
		$next = Plugin::instance()->settings()->sanitize( self::MODULE, array_merge( $now, $values ) );
		foreach ( self::TRANSPORT as $key ) {
			if ( array_key_exists( $key, $values ) && (string) ( $now[ $key ] ?? '' ) !== (string) ( $next[ $key ] ?? '' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Only a site admin may change how every email of the site is sent.
	 *
	 * @return bool
	 */
	public static function may_change_sending(): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Save the settings. An empty password keeps the saved one.
	 *
	 * @param array $values Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $values ): array {
		$errors = array();
		if ( ! empty( $values['from_email'] ) && ! is_email( \Bookalia\Support\HookInput::raw( $values['from_email'] ) ) ) {
			$errors['from_email'] = __( 'Check the email address', 'bookalia' );
		}
		if ( ! empty( $values['smtp_on'] ) && rest_sanitize_boolean( $values['smtp_on'] ) && '' === trim( \Bookalia\Support\HookInput::raw( $values['smtp_host'] ?? self::all()['smtp_host'] ) ) ) {
			$errors['smtp_host'] = __( 'Add the SMTP server, like smtp.gmail.com', 'bookalia' );
		}
		if ( $errors ) {
			return $errors;
		}
		$new_pass = isset( $values['smtp_pass'] ) && '' !== \Bookalia\Support\HookInput::raw( $values['smtp_pass'] );
		// A new server or user without a new password: the saved password is not sent to it.
		if ( ! $new_pass ) {
			$now  = self::all();
			$next = Plugin::instance()->settings()->sanitize( self::MODULE, array_merge( $now, $values ) );
			foreach ( array( 'smtp_host', 'smtp_port', 'smtp_secure', 'smtp_user' ) as $key ) {
				if ( array_key_exists( $key, $values ) && (string) ( $now[ $key ] ?? '' ) !== (string) ( $next[ $key ] ?? '' ) ) {
					delete_option( self::PASS_OPTION );
					break;
				}
			}
		}
		if ( $new_pass ) {
			// A password is kept exactly as typed, and locked like the other keys.
			update_option( self::PASS_OPTION, \Bookalia\Core\Secret::lock( \Bookalia\Support\HookInput::raw( $values['smtp_pass'] ) ), false );
		}
		if ( ! empty( $values['clear_pass'] ) ) {
			delete_option( self::PASS_OPTION );
		}
		unset( $values['smtp_pass'], $values['clear_pass'] );
		Plugin::instance()->settings()->update( self::MODULE, $values );
		return array();
	}

	/**
	 * The business name from Business details, or the site title.
	 *
	 * @return string
	 */
	public static function site_name(): string {
		$name = (string) Plugin::instance()->settings()->get( 'general', 'business_name' );
		return '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES );
	}

	/**
	 * The email address mail comes from when nothing is set.
	 *
	 * @return string
	 */
	public static function site_from(): string {
		$email = (string) Plugin::instance()->settings()->get( 'general', 'email' );
		return is_email( $email ) ? $email : (string) get_option( 'admin_email' );
	}

	/**
	 * What every email shows: logo, name, colours and footer.
	 *
	 * @return array{logo: string, name: string, accent: string, background: string, footer: string, style: string}
	 */
	public static function brand(): array {
		$all  = self::all();
		$logo = '';
		if ( $all['show_logo'] ) {
			if ( (int) $all['logo_id'] ) {
				$logo = (string) wp_get_attachment_image_url( (int) $all['logo_id'], 'medium' );
			}
			if ( '' === $logo && get_theme_mod( 'custom_logo' ) ) {
				$logo = (string) wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'medium' );
			}
			if ( '' === $logo ) {
				$logo = (string) get_site_icon_url( 128 );
			}
		}
		$general = Plugin::instance()->settings()->all( 'general' );
		$footer  = (string) $all['footer'];
		if ( '' === trim( $footer ) ) {
			$footer = implode( "\n", array_filter( array( (string) ( $general['address'] ?? '' ), (string) ( $general['phone'] ?? '' ) ) ) );
		}
		return array(
			'logo'       => $logo,
			'name'       => '' !== (string) $all['name'] ? (string) $all['name'] : self::site_name(),
			'accent'     => self::accent(),
			'background' => (string) $all['background'],
			'footer'     => $footer,
			'style'      => self::style(),
		);
	}

	/**
	 * The colour of buttons and lines in emails: the owner's own pick, or the website accent
	 * when nothing is picked (empty, or still the old purple default).
	 *
	 * @return string Hex colour.
	 */
	public static function accent(): string {
		$own = (string) sanitize_hex_color( (string) self::all()['accent'] );
		if ( '' !== $own && 0 !== strcasecmp( $own, self::OLD_ACCENT ) ) {
			return $own;
		}
		$site = (string) sanitize_hex_color( \Bookalia\Front\SiteLook::page_accent() );
		return '' !== $site ? $site : \Bookalia\Front\SiteLook::bookalia_accent();
	}

	/**
	 * Headers for the sender, when the owner set a name or address.
	 *
	 * @return string[]
	 */
	public static function from_headers(): array {
		$all   = self::all();
		$email = (string) $all['from_email'];
		$name  = (string) $all['from_name'];
		if ( '' === $email || ! is_email( $email ) ) {
			// No own address: keep WordPress' default address, but show the business name
			// instead of "WordPress".
			$host  = strtolower( (string) wp_parse_url( network_home_url(), PHP_URL_HOST ) );
			$host  = preg_replace( '/^www\./', '', $host );
			$email = is_email( 'wordpress@' . $host ) ? 'wordpress@' . $host : self::site_from();
			if ( ! is_email( $email ) ) {
				return array();
			}
		}
		$name = '' !== $name ? $name : self::site_name();
		return array( 'From: ' . str_replace( array( "\r", "\n", '"', '<', '>' ), '', $name ) . ' <' . $email . '>' );
	}

	/**
	 * Send through SMTP when it is turned on. This is for every email the site sends.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 * @return void
	 */
	public static function smtp( $mailer ): void {
		$all = self::all();
		if ( ! $all['smtp_on'] || '' === (string) $all['smtp_host'] ) {
			return;
		}
		$mailer->isSMTP();
		$mailer->Host        = (string) $all['smtp_host']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->Port        = (int) $all['smtp_port']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->SMTPSecure  = 'none' === $all['smtp_secure'] ? '' : (string) $all['smtp_secure']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->SMTPAutoTLS = 'none' !== $all['smtp_secure']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		$mailer->SMTPAuth    = (bool) $all['smtp_auth']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		if ( $all['smtp_auth'] ) {
			$mailer->Username = (string) $all['smtp_user']; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
			$mailer->Password = \Bookalia\Core\Secret::open( (string) get_option( self::PASS_OPTION, '' ) ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}
		$from = (string) $all['from_email'];
		if ( is_email( $from ) ) {
			$mailer->setFrom( $from, '' !== (string) $all['from_name'] ? (string) $all['from_name'] : self::site_name(), false );
		}
	}

	/**
	 * Send a test email to check the sending settings.
	 *
	 * @param string $to Address.
	 * @return true|\WP_Error
	 */
	public static function test( string $to ) {
		$error = '';
		$catch = static function ( $wp_error ) use ( &$error ): void {
			$error = $wp_error instanceof \WP_Error ? $wp_error->get_error_message() : '';
		};
		add_action( 'wp_mail_failed', $catch );
		$body = '<h1 style="margin:0 0 12px;font-size:22px">' . esc_html__( 'Your emails work', 'bookalia' ) . '</h1><p>' . esc_html__( 'This test came from Bookalia. Booking emails will look like this.', 'bookalia' ) . '</p>';
		$ok   = wp_mail( $to, __( 'Bookalia test email', 'bookalia' ), Mailer::layout( $body, __( 'Bookalia test email', 'bookalia' ) ), array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), self::from_headers() ) );
		remove_action( 'wp_mail_failed', $catch );
		if ( ! $ok ) {
			/* translators: %s: the error from the mail server. */
			return new \WP_Error( 'bookalia_mail_failed', '' !== $error ? sprintf( __( 'The email could not be sent: %s', 'bookalia' ), $error ) : __( 'The test email could not be sent. Check that your site can send email.', 'bookalia' ), array( 'status' => 500 ) );
		}
		return true;
	}
}
