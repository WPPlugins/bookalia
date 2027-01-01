<?php
/**
 * The small Bookalia credit: one line in the admin menu, and an optional line in emails.
 *
 * @package Bookalia
 */

namespace Bookalia\Admin;

use Bookalia\Notifications\EmailSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Whether the credit shows, and its email line.
 *
 * The admin menu line is only seen by the owner and their team. The email line reaches
 * customers, so it is off unless the owner turns it on in Settings, Emails. Turning it off is
 * free for everyone. The email line sits outside the email templates, so editing a template
 * never adds or removes it.
 */
final class Branding {

	/**
	 * Whether the small credit shows at the bottom of the admin menu.
	 *
	 * @return bool
	 */
	public static function show(): bool {
		return true;
	}

	/**
	 * Whether the owner turned on the small Bookalia line in emails. Off by default.
	 *
	 * @return bool
	 */
	public static function in_emails(): bool {
		$on = ! empty( EmailSettings::all()['credit'] );
		/**
		 * Filter whether the small Bookalia line shows in emails to customers.
		 *
		 * @param bool $on What the owner picked in Settings, Emails.
		 */
		return (bool) apply_filters( 'bookalia_email_credit', $on );
	}

	/**
	 * Where the credit links to. Empty means plain text with no link.
	 *
	 * @return string
	 */
	public static function url(): string {
		/**
		 * Filter the address the email credit links to. Empty keeps it plain text.
		 *
		 * @param string $url Address.
		 */
		return (string) apply_filters( 'bookalia_email_credit_url', '' );
	}

	/**
	 * The email credit as a table row, or an empty string when it is off. Small and grey.
	 *
	 * @return string
	 */
	public static function email_row(): string {
		if ( ! self::in_emails() ) {
			return '';
		}
		$name = 'Bookalia';
		$url  = self::url();
		$word = '' !== $url
			? '<a href="' . esc_url( $url ) . '" style="color:#A3A3B8;text-decoration:underline">' . esc_html( $name ) . '</a>'
			: esc_html( $name );
		/* translators: %s: the name Bookalia, sometimes as a link. */
		$line = sprintf( esc_html__( 'Made with %s', 'bookalia' ), $word );
		return '<tr><td align="center" style="padding:14px 16px 0;font-size:10.5px;line-height:1.4;color:#A3A3B8" data-bookalia-credit="1">' . $line . '</td></tr>';
	}
}
