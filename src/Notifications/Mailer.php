<?php
/**
 * Build and send booking emails: placeholders, HTML layout, plain text part, calendar file.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\I18n\Multilingual;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Front\Pages\BookingLink;
use Bookalia\Services\Places;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * Sends with wp_mail(), so any mail plugin the site uses (SMTP and so on) works.
 */
final class Mailer {

	/**
	 * Plain text part for the next email, set on phpmailer_init.
	 *
	 * @var string
	 */
	private static string $alt = '';

	/**
	 * Send one event's emails for a booking: to the customer, staff and admin when on.
	 *
	 * @param string $event    Event key.
	 * @param int    $id       Booking id.
	 * @param array  $skip_who People not to send to, like array( 'customer' ).
	 * @param bool   $channels Also tell add-ons (text messages, WhatsApp, Telegram). False when an email is tried again.
	 * @return int How many emails were sent.
	 */
	public static function send_event( string $event, int $id, array $skip_who = array(), bool $channels = true ): int {
		$booking = ( new BookingRepository() )->find( $id );
		if ( ! $booking ) {
			return 0;
		}
		$sent   = 0;
		$events = Templates::events();
		$allow  = isset( $events[ $event ] ) ? (array) $events[ $event ]['who'] : array();
		// The customer turned reminder emails off in their account.
		if ( in_array( $event, array( 'remind', 'remind2' ), true ) && ! self::wants_reminders( (int) ( $booking['customer_id'] ?? 0 ) ) ) {
			$skip_who[] = 'customer';
		}
		if ( $channels ) {
			/**
			 * A notification event happened for a booking. Add-ons can send text messages,
			 * WhatsApp and Telegram alerts from here, next to the emails.
			 *
			 * @param string   $event    Event key.
			 * @param int      $id       Booking id.
			 * @param string[] $skip_who People not to send to.
			 */
			do_action( 'bookalia_notification_event', $event, $id, $skip_who );
		}
		foreach ( Templates::WHO as $who ) {
			if ( ! in_array( $who, $allow, true ) ) {
				continue;
			}
			if ( in_array( $who, $skip_who, true ) ) {
				continue;
			}
			$template = Templates::get( $event, $who );
			$to       = self::address( $who, $booking );
			if ( 'email_check' === $event ) {
				// The code and the link are for the customer alone, never a copy.
				$template['cc'] = '';
			}
			if ( ! $template['on'] || '' === $to ) {
				continue;
			}
			if ( 'admin' === $who && self::staff_gets_it( $event, $booking, $allow, $skip_who, $to ) ) {
				// The admin is the staff member of this booking and already gets the staff copy.
				continue;
			}
			if ( 'staff' === $who ) {
				/**
				 * More emails that get a staff member's booking emails, as copies.
				 * Add-ons can add the extra notice contacts of the staff member.
				 *
				 * @param string[] $emails   Emails.
				 * @param int      $staff_id Staff member.
				 */
				$more = array_filter( (array) apply_filters( 'bookalia_staff_notice_emails', array(), (int) ( $booking['staff_id'] ?? 0 ) ), 'is_email' );
				if ( $more ) {
					$template['cc'] = implode( ', ', array_filter( array_merge( array( (string) ( $template['cc'] ?? '' ) ), $more ) ) );
				}
			}
			// A reminder or other scheduled message goes only once.
			if ( MessageLog::already( $event, $id, $who ) ) {
				continue;
			}
			// The customer gets the email in the language they booked in.
			$locale = 'customer' === $who ? (string) ( $booking['locale'] ?? '' ) : '';
			$ok     = Multilingual::in_locale(
				$locale,
				static function () use ( $event, $who, $template, $to, $id, $booking ): bool {
					$fresh               = '' !== (string) ( $booking['locale'] ?? '' ) ? ( new BookingRepository() )->find( $id ) : $booking;
					$template['subject'] = Multilingual::t( "email {$event} {$who} subject", (string) $template['subject'] );
					$template['body']    = Multilingual::t( "email {$event} {$who} body", (string) $template['body'] );
					$values              = self::values( $fresh ? $fresh : $booking );
					if ( 'customer' === $who ) {
						/**
						 * Filter a customer email before it is sent. Add-ons can add a "Sign your
						 * form" button when the booking still needs a consent form.
						 *
						 * @param array  $template subject, body, cc, ics.
						 * @param string $event    Event key, like approved or remind.
						 * @param array  $values   Placeholder values.
						 * @param array  $booking  Booking.
						 */
						$template = (array) apply_filters( 'bookalia_customer_email', $template, $event, $values, $fresh ? $fresh : $booking );
					}
					if ( 'customer' !== $who ) {
						// Approve and Reject buttons for the team while the booking waits.
						$decide = DecideLinks::values( $fresh ? $fresh : $booking );
						if ( $decide ) {
							$values += $decide;
							if ( false === strpos( (string) $template['body'], '{approve_link}' ) ) {
								$template['body'] .= DecideLinks::buttons();
							}
						}
					}
					return self::send( $to, $template, $values, $booking );
				}
			);
			MessageLog::record( $event, $id, $who, $to, (bool) $ok );
			if ( $ok ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Whether a customer wants reminder emails (they can turn them off in the portal).
	 *
	 * @param int $customer_id Customer id.
	 * @return bool
	 */
	public static function wants_reminders( int $customer_id ): bool {
		if ( $customer_id <= 0 ) {
			return true;
		}
		$customer = ( new \Bookalia\Customers\CustomerRepository() )->find( $customer_id );
		return ! $customer || ! empty( $customer['reminders'] );
	}

	/**
	 * Send one template.
	 *
	 * @param string $to       Address.
	 * @param array  $template subject, body, cc, ics.
	 * @param array  $values   Placeholder values.
	 * @param array  $booking  Booking, for the calendar file. Empty for none.
	 * @param array  $attach   More files to attach: name => bytes. Add-ons can send gift card PDFs.
	 * @return bool
	 */
	public static function send( string $to, array $template, array $values, array $booking = array(), array $attach = array() ): bool {
		// A detail this message does not have, like a service name in a birthday message, stays empty.
		$values += array_fill_keys( array_diff( array_merge( ...array_values( array_map( 'array_values', Templates::placeholders() ) ) ), array( 'accent_color' ) ), '' ) + array(
			'approve_link' => '',
			'reject_link'  => '',
		);
		$subject = self::fill( (string) $template['subject'], $values, false );
		$inner   = self::fill( (string) $template['body'], $values, true );
		$text    = self::to_text( $inner );
		$html    = self::layout( $inner, $subject );
		$headers = array_merge( array( 'Content-Type: text/html; charset=UTF-8' ), EmailSettings::from_headers() );
		$from    = (string) Plugin::instance()->settings()->get( 'general', 'email' );
		$name    = (string) Plugin::instance()->settings()->get( 'general', 'business_name' );
		if ( '' !== $from && is_email( $from ) ) {
			$headers[] = 'Reply-To: ' . ( '' !== $name ? str_replace( array( "\r", "\n", '"', ',', '<', '>' ), '', $name ) . ' <' . $from . '>' : $from );
		}
		foreach ( array_filter( array_map( 'trim', explode( ',', (string) ( $template['cc'] ?? '' ) ) ) ) as $cc ) {
			if ( is_email( $cc ) ) {
				$headers[] = 'Cc: ' . $cc;
			}
		}

		$files = array();
		if ( ! empty( $template['ics'] ) && $booking ) {
			$ics = self::temp_path( 'booking.ics' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temp file in Bookalia's locked uploads folder, removed right after sending.
			if ( '' !== $ics && false !== file_put_contents( $ics, Ics::for_booking( $booking ) ) ) {
				$files[] = $ics;
			}
		}

		if ( ! empty( $template['pdf'] ) && $booking ) {
			$pdf = self::invoice_file( $booking );
			if ( '' !== $pdf ) {
				$files[] = $pdf;
			}
		}

		foreach ( $attach as $name => $bytes ) {
			$path = self::temp_path( (string) $name );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temp file in Bookalia's locked uploads folder, removed right after sending.
			if ( '' !== $path && '' !== (string) $bytes && false !== file_put_contents( $path, (string) $bytes ) ) {
				$files[] = $path;
			}
		}

		self::$alt = $text;
		add_action( 'phpmailer_init', array( self::class, 'add_text_part' ) );
		$ok = wp_mail( $to, $subject, $html, $headers, $files );
		remove_action( 'phpmailer_init', array( self::class, 'add_text_part' ) );
		self::$alt = '';
		foreach ( $files as $file ) {
			wp_delete_file( $file );
			$dir = dirname( $file );
			if ( is_dir( $dir ) && str_starts_with( $dir, \Bookalia\Files\PrivateUploads::folder( 'mail' ) . '/' ) ) {
				@rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- The empty folder made for this one email.
			}
		}
		return (bool) $ok;
	}

	/**
	 * The booking's invoice as a temporary PDF file, or "" when it cannot be made.
	 *
	 * @param array $booking Booking.
	 * @return string Path.
	 */
	private static function invoice_file( array $booking ): string {
		$links = new BookingLink();
		$slip  = \Bookalia\Invoices\Slip::data( $booking, $links->url( 'confirmed', (int) $booking['id'], $links->token( (int) $booking['id'] ) ) );
		$bytes = \Bookalia\Invoices\Invoice::pdf( $booking, $slip );
		if ( is_wp_error( $bytes ) || '' === (string) $bytes ) {
			return '';
		}
		$path = self::temp_path( strtolower( (string) $slip['invoice'] ) . '.pdf' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- A temp file in Bookalia's locked uploads folder, removed right after sending.
		return '' !== $path && false !== file_put_contents( $path, (string) $bytes ) ? $path : '';
	}

	/**
	 * A path for a file that goes with one email, in Bookalia's own locked folder in uploads.
	 * Each email gets its own folder, so the file keeps its name for the person who gets it.
	 *
	 * @param string $name File name.
	 * @return string Path, or "" when the folder cannot be made.
	 */
	private static function temp_path( string $name ): string {
		$base = \Bookalia\Files\PrivateUploads::folder( 'mail' );
		$name = sanitize_file_name( $name );
		if ( '' === $base || '' === $name ) {
			return '';
		}
		$dir = $base . '/' . strtolower( wp_generate_password( 12, false ) );
		return wp_mkdir_p( $dir ) ? $dir . '/' . $name : '';
	}

	/**
	 * Send an event to a customer without a booking, like the birthday message.
	 *
	 * @param string $event    Event key.
	 * @param array  $customer first_name, last_name, email.
	 * @param array  $extra    More placeholder values, like set_password_link.
	 * @return bool
	 */
	public static function send_customer( string $event, array $customer, array $extra = array() ): bool {
		$template = Templates::get( $event, 'customer' );
		$to       = (string) ( $customer['email'] ?? '' );
		if ( ! $template['on'] || ! is_email( $to ) ) {
			return false;
		}
		$values          = array_merge(
			self::business_values(),
			array(
				'customer_first_name' => (string) ( $customer['first_name'] ?? '' ),
				'customer_full_name'  => trim( (string) ( $customer['first_name'] ?? '' ) . ' ' . (string) ( $customer['last_name'] ?? '' ) ),
				'customer_email'      => $to,
				'customer_phone'      => '',
				'customer_note'       => '',
			),
			$extra
		);
		$template['ics'] = false;
		$template['pdf'] = false;
		if ( in_array( $event, array( 'account_ready', 'email_check' ), true ) ) {
			// Codes and links that open an account are for the customer alone, never a copy.
			$template['cc'] = '';
		}
		$template['subject'] = Multilingual::t( "email {$event} customer subject", (string) $template['subject'] );
		$template['body']    = Multilingual::t( "email {$event} customer body", (string) $template['body'] );
		return self::send( $to, $template, $values );
	}

	/**
	 * Values that do not need a booking.
	 *
	 * @return array<string, string>
	 */
	public static function business_values(): array {
		$general = Plugin::instance()->settings()->all( 'general' );
		$emails  = EmailSettings::all();
		$pages   = new \Bookalia\Front\Pages\Pages();
		return array(
			'business_name'    => EmailSettings::brand()['name'],
			'business_phone'   => (string) ( $general['phone'] ?? '' ),
			'business_email'   => EmailSettings::site_from(),
			'business_address' => (string) ( $general['address'] ?? '' ),
			'book_again_link'  => (string) $pages->url( 'book' ),
			'account_link'     => (string) $pages->url( 'my-account' ),
			'review_link'      => (string) $emails['review_link'],
			'accent_color'     => EmailSettings::accent(),
		);
	}

	/**
	 * The plain text part from the message HTML.
	 *
	 * @param string $html Filled message.
	 * @return string
	 */
	public static function to_text( string $html ): string {
		$html = preg_replace( '#<a\s[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', '$2 ($1)', $html );
		$html = preg_replace( '#</(p|div|h[1-6]|tr|li|table|blockquote)>|<br\s*/?>#i', "\n", (string) $html );
		$html = preg_replace( '#</td>#i', '  ', (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( (string) $html ), ENT_QUOTES, 'UTF-8' );
		$text = preg_replace( "/[ \t]+\n/", "\n", $text );
		return trim( (string) preg_replace( "/\n{3,}/", "\n\n", (string) $text ) );
	}

	/**
	 * Add the plain text part.
	 *
	 * @param \PHPMailer\PHPMailer\PHPMailer $mailer Mailer.
	 * @return void
	 */
	public static function add_text_part( $mailer ): void {
		if ( '' !== self::$alt && is_object( $mailer ) ) {
			$mailer->AltBody = self::$alt; // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer property.
		}
	}

	/**
	 * Whether the staff copy of an event goes to the same address as the admin copy, so the
	 * admin copy would be a duplicate.
	 *
	 * @param string   $event    Event key.
	 * @param array    $booking  Booking.
	 * @param string[] $allow    Who this event may go to.
	 * @param string[] $skip_who People not to send to.
	 * @param string   $admin    Admin address.
	 * @return bool
	 */
	public static function staff_gets_it( string $event, array $booking, array $allow, array $skip_who, string $admin ): bool {
		if ( ! in_array( 'staff', $allow, true ) || in_array( 'staff', $skip_who, true ) || ! Templates::get( $event, 'staff' )['on'] ) {
			return false;
		}
		return 0 === strcasecmp( trim( self::address( 'staff', $booking ) ), trim( $admin ) );
	}

	/**
	 * Who gets the email.
	 *
	 * @param string $who     customer, staff or admin.
	 * @param array  $booking Booking.
	 * @return string Email, or "" for none.
	 */
	public static function address( string $who, array $booking ): string {
		if ( 'customer' === $who ) {
			return is_email( (string) $booking['email'] ) ? (string) $booking['email'] : '';
		}
		if ( 'staff' === $who ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One small read.
			$email = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT email FROM %i WHERE id = %d', Schema::table( 'staff' ), (int) $booking['staff_id'] ) );
			return is_email( $email ) ? $email : '';
		}
		$email = (string) Plugin::instance()->settings()->get( 'general', 'email' );
		if ( ! is_email( $email ) ) {
			$email = (string) get_option( 'admin_email' );
		}
		return is_email( $email ) ? $email : '';
	}

	/**
	 * The amount of a booking's latest payment, in cents: what {payment_amount} shows.
	 *
	 * @param array $b Booking.
	 * @return int
	 */
	private static function last_amount( array $b ): int {
		global $wpdb;
		if ( empty( $b['id'] ) || ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return (int) ( $b['paid_cents'] ?? 0 );
		}
		$last = ( new \Bookalia\Bookings\BookingRepository() )->last_payment( (int) $b['id'] );
		return null !== $last && isset( $last['amount_cents'] ) ? (int) $last['amount_cents'] : (int) ( $b['paid_cents'] ?? 0 );
	}

	/**
	 * Placeholder values for a booking.
	 *
	 * @param array $b Booking from the repository.
	 * @return array<string, string>
	 */
	public static function values( array $b ): array {
		global $wpdb;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Small reads for one email.
		$service = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT s.price_cents, COALESCE(c.name, \'\') AS category FROM %i s LEFT JOIN %i c ON c.id = s.category_id WHERE s.id = %d', Schema::table( 'services' ), Schema::table( 'categories' ), (int) $b['service_id'] ), ARRAY_A );
		$staff   = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT name, first_name, phone_code, phone FROM %i WHERE id = %d', Schema::table( 'staff' ), (int) $b['staff_id'] ), ARRAY_A );
		$place   = (array) $wpdb->get_row( $wpdb->prepare( 'SELECT name, address FROM %i WHERE id = %d', Schema::table( 'locations' ), (int) $b['location_id'] ), ARRAY_A );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$general = Plugin::instance()->settings()->all( 'general' );
		$zone    = self::zone( (string) $b['timezone'] );
		$start   = new DateTimeImmutable( (string) $b['start'] );
		$local   = $start->setTimezone( $zone );
		$links   = new BookingLink();
		$token   = $links->token( (int) $b['id'] );
		$address = '' !== (string) ( $place['address'] ?? '' ) ? (string) $place['address'] : (string) ( $general['address'] ?? '' );
		$kind    = Places::clean( (string) ( $b['place'] ?? '' ) );
		$map     = Places::CUSTOMER === $kind ? (string) ( $b['place_address'] ?? '' ) : ( Places::ONLINE === $kind ? '' : $address );
		$parts   = explode( ' ', trim( (string) $b['customer'] ) );
		$names   = array();
		foreach ( (array) $b['extras'] as $x ) {
			$names[] = $x['name'] . ( $x['qty'] > 1 ? ' × ' . $x['qty'] : '' );
		}

		$values = array(
			'customer_first_name'  => (string) ( $parts[0] ?? '' ),
			'customer_full_name'   => (string) $b['customer'],
			'customer_email'       => (string) $b['email'],
			'customer_phone'       => (string) $b['phone'],
			'customer_note'        => (string) $b['customer_note'],
			'account_note'         => \Bookalia\Customers\AutoAccount::note( (int) ( $b['customer_id'] ?? 0 ) ),
			'booking_answers'      => implode(
				"\n",
				array_map(
					static function ( array $a ): string {
						return $a['label'] . ': ' . $a['value'];
					},
					(array) ( $b['answers'] ?? array() )
				)
			),
			'booking_id'           => (string) $b['code'],
			'booking_date'         => wp_date( \Bookalia\Options\Formats::date_format(), $local->getTimestamp(), $zone ),
			'booking_time'         => wp_date( \Bookalia\Options\Formats::time_format(), $local->getTimestamp(), $zone ),
			'booking_status'       => \Bookalia\Bookings\Statuses::label( (string) $b['status'] ),
			'amount_due'           => \Bookalia\Services\Money::format( max( 0, (int) $b['total_cents'] - (int) $b['paid_cents'] ), (string) $b['currency'] ),
			'manage_booking_link'  => '' !== $token ? $links->url( 'confirmed', (int) $b['id'], $token ) : '',
			'add_to_calendar_link' => Ics::google_link( $b ),
			'service_name'         => (string) $b['service'],
			/* translators: %d: minutes. */
			'service_length'       => sprintf( __( '%d minutes', 'bookalia' ), (int) $b['duration_min'] ),
			'service_price'        => \Bookalia\Services\Money::format( (int) ( $service['price_cents'] ?? 0 ), (string) $b['currency'] ),
			'service_extras'       => implode( ', ', $names ),
			'category_name'        => (string) ( $service['category'] ?? '' ),
			'staff_name'           => (string) ( $staff['name'] ?? '' ),
			'staff_first_name'     => '' !== (string) ( $staff['first_name'] ?? '' ) ? (string) $staff['first_name'] : (string) ( $staff['name'] ?? '' ),
			'staff_phone'          => trim( (string) ( $staff['phone_code'] ?? '' ) . ' ' . (string) ( $staff['phone'] ?? '' ) ),
			'location_name'        => (string) ( $place['name'] ?? '' ),
			'map_link'             => '' !== $map ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $map ) : '',
			'booking_place'        => Places::label( $kind ),
			'booking_where'        => Places::BUSINESS === $kind ? trim( (string) ( $place['name'] ?? '' ) . ( '' !== (string) ( $place['name'] ?? '' ) && '' !== $address ? ', ' : '' ) . $address ) : Places::where( $b ),
			'customer_address'     => (string) ( $b['place_address'] ?? '' ),
			'meeting_link'         => (string) ( $b['meeting_link'] ?? '' ),
			'booking_end_time'     => wp_date( \Bookalia\Options\Formats::time_format(), ( new DateTimeImmutable( (string) $b['end'] ) )->getTimestamp(), $zone ),
			'amount_paid'          => \Bookalia\Services\Money::format( (int) $b['paid_cents'], (string) $b['currency'] ),
			'payment_amount'       => \Bookalia\Services\Money::format( self::last_amount( $b ), (string) $b['currency'] ),
			'invoice_link'         => '' !== $token ? add_query_arg( 'token', rawurlencode( $token ), rest_url( 'bookalia/v1/public/booking/' . (int) $b['id'] . '/invoice' ) ) : '',
			'booking_total'        => \Bookalia\Services\Money::format( (int) $b['total_cents'], (string) $b['currency'] ),
			'price_breakdown'      => \Bookalia\Bookings\Totals::text( \Bookalia\Bookings\Totals::for_booking( $b ) ),
		) + array_merge( self::business_values(), array( 'business_address' => $address ) ) + FieldTokens::values( FieldTokens::fields(), (array) ( $b['answers'] ?? array() ) );

		/**
		 * The values for an email's {placeholders}. Add-ons add their own, like {invoice_number}.
		 *
		 * @param array<string, string> $values Values.
		 * @param array                 $b      Booking.
		 */
		return (array) apply_filters( 'bookalia_email_values', $values, $b );
	}

	/**
	 * Sample values for "Send me a test".
	 *
	 * @return array<string, string>
	 */
	public static function sample(): array {
		$general = Plugin::instance()->settings()->all( 'general' );
		$values  = array(
			'customer_first_name'  => 'Emma',
			'customer_full_name'   => 'Emma Wilson',
			'customer_email'       => 'emma@example.com',
			'customer_phone'       => '+61 412 345 678',
			'customer_note'        => __( 'First visit', 'bookalia' ),
			'account_note'         => __( 'We made an account for you so you can see and manage your bookings. We email you a link to set your password.', 'bookalia' ),
			'booking_answers'      => __( 'Scalp type: Oily', 'bookalia' ),
			'booking_id'           => 'BK7F3K9Q',
			'booking_date'         => wp_date( \Bookalia\Options\Formats::date_format(), time() + DAY_IN_SECONDS ),
			'booking_time'         => '10:00 am',
			'booking_status'       => __( 'Confirmed', 'bookalia' ),
			'amount_due'           => \Bookalia\Services\Money::format( 12000, (string) ( $general['currency'] ?? 'USD' ) ),
			'manage_booking_link'  => home_url( '/' ),
			'add_to_calendar_link' => home_url( '/' ),
			'service_name'         => __( 'Japanese head spa', 'bookalia' ),
			'service_length'       => __( '60 minutes', 'bookalia' ),
			'service_price'        => \Bookalia\Services\Money::format( 12000, (string) ( $general['currency'] ?? 'USD' ) ),
			'service_extras'       => '',
			'category_name'        => __( 'Head spa', 'bookalia' ),
			'staff_name'           => 'Aiko Tanaka',
			'staff_first_name'     => 'Aiko',
			'staff_phone'          => '',
			'business_name'        => '' !== (string) ( $general['business_name'] ?? '' ) ? (string) $general['business_name'] : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'business_phone'       => (string) ( $general['phone'] ?? '' ),
			'business_address'     => (string) ( $general['address'] ?? '' ),
			'location_name'        => '',
			'map_link'             => '',
			'booking_place'        => Places::label( Places::BUSINESS ),
			'booking_where'        => (string) ( $general['address'] ?? '' ),
			'customer_address'     => '',
			'meeting_link'         => '',
			'booking_end_time'     => '11:00 am',
			'amount_paid'          => \Bookalia\Services\Money::format( 0, (string) ( $general['currency'] ?? 'USD' ) ),
			'payment_amount'       => \Bookalia\Services\Money::format( 4000, (string) ( $general['currency'] ?? 'USD' ) ),
			'invoice_link'         => home_url( '/' ),
			'booking_total'        => \Bookalia\Services\Money::format( 12000, (string) ( $general['currency'] ?? 'USD' ) ),
			'price_breakdown'      => __( 'Japanese head spa', 'bookalia' ) . ': ' . \Bookalia\Services\Money::format( 12000, (string) ( $general['currency'] ?? 'USD' ) ),
			'set_password_link'    => home_url( '/' ),
		) + self::business_values() + FieldTokens::sample( FieldTokens::fields() );

		/**
		 * Sample values for previews and test emails. Add-ons can add gift card values.
		 *
		 * @param array $values Values.
		 */
		return (array) apply_filters( 'bookalia_email_sample', $values );
	}

	/**
	 * Put the values into the text. In HTML, values are escaped, a placeholder in a link or
	 * image address becomes that address, and a bare link becomes a clickable link.
	 *
	 * @param string $text   Text with {placeholders}.
	 * @param array  $values Values.
	 * @param bool   $html   Make HTML.
	 * @return string
	 */
	public static function fill( string $text, array $values, bool $html ): string {
		if ( ! $html ) {
			return (string) preg_replace_callback(
				'/\{([a-z_]+)\}/',
				static function ( array $m ) use ( $values ): string {
					return array_key_exists( $m[1], $values ) ? (string) $values[ $m[1] ] : $m[0];
				},
				$text
			);
		}
		/**
		 * Filter an HTML message before its placeholders are filled. Add-ons can put the
		 * gift card picture in place of {gift_card} here. Values are not escaped yet.
		 *
		 * @param string $text   Message HTML with {placeholders}.
		 * @param array  $values Placeholder values.
		 */
		$text   = (string) apply_filters( 'bookalia_email_fill_html', $text, $values );
		$accent = sanitize_hex_color( (string) ( $values['accent_color'] ?? '' ) );
		$text   = str_replace( '{accent_color}', $accent ? $accent : EmailSettings::accent(), $text );
		// A button or link with nowhere to go (no review link or address yet) is left out: a
		// paragraph that only holds it goes away, and other links become plain words.
		$empty = static fn( string $key ): bool => '' === trim( (string) ( $values[ $key ] ?? '' ) );
		$keep  = $text;
		$text  = (string) preg_replace_callback(
			'#<p\b[^>]*>\s*<a\b[^>]*\bhref=(["\'])\{([a-z_]+)\}\1[^>]*>(?:[^<]++|<(?!/a>))*+</a>\s*</p>#i',
			static fn( array $m ): string => $empty( $m[2] ) ? '' : $m[0],
			$text
		);
		$text  = (string) preg_replace_callback(
			'#<a\b[^>]*\bhref=(["\'])\{([a-z_]+)\}\1[^>]*>((?:[^<]++|<(?!/a>))*+)</a>#i',
			static fn( array $m ): string => $empty( $m[2] ) ? $m[3] : $m[0],
			$text
		);
		// A message that is too odd to read stays as it was, never empty.
		$text = '' === $text ? $keep : $text;
		// Addresses inside href="" and src="".
		$text = (string) preg_replace_callback(
			'/\b(href|src)=(["\'])\{([a-z_]+)\}\2/i',
			static function ( array $m ) use ( $values ): string {
				$url = array_key_exists( $m[3], $values ) ? esc_url( (string) $values[ $m[3] ] ) : '';
				return $m[1] . '="' . ( '' !== $url ? $url : '#' ) . '"';
			},
			$text
		);
		// A longer address with a placeholder in it, like https://example.com/?e={customer_email}, would
		// send details of the customer to that site. Only the business' own details stay in one.
		$text    = (string) preg_replace_callback(
			'/\b(?:href|src|background|style)=(["\']).*?\1/is',
			static function ( array $m ) use ( $values ): string {
				return (string) preg_replace_callback(
					'/\{([a-z_]+)\}/',
					static fn( array $k ): string => str_starts_with( $k[1], 'business_' ) ? esc_attr( (string) ( $values[ $k[1] ] ?? '' ) ) : '',
					$m[0]
				);
			},
			$text
		);
		$is_html = Templates::is_html( $text );
		$parts   = preg_split( '/(\{[a-z_]+\})/', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		$out     = '';
		foreach ( (array) $parts as $part ) {
			$part = (string) $part;
			$key  = preg_match( '/^\{([a-z_]+)\}$/', $part, $m ) ? $m[1] : '';
			if ( '' === $key || ! array_key_exists( $key, $values ) ) {
				$out .= $is_html ? $part : esc_html( $part );
				continue;
			}
			$value = (string) $values[ $key ];
			// Only link placeholders become links. Names and other text people type stay plain text.
			$out .= ( ( str_ends_with( $key, '_link' ) || str_ends_with( $key, '_url' ) ) && preg_match( '#^https?://#', $value ) )
				? '<a href="' . esc_url( $value ) . '" style="color:inherit;font-weight:700">' . esc_html( self::link_label( $key ) ) . '</a>'
				: nl2br( esc_html( $value ) );
		}
		if ( ! $is_html ) {
			return nl2br( $out );
		}
		// A closing line with nothing in it, like {account_note} when no account was made, is left out.
		$out = (string) preg_replace( '#<p style="margin:18px 0 0">\s*</p>#', '', $out );
		// Detail rows with nothing in them, like an empty note, are left out.
		return (string) preg_replace( '#<tr>\s*<td[^>]*>[^<]*</td>\s*<td[^>]*>\s*</td>\s*</tr>#', '', $out );
	}

	/**
	 * Words for a link.
	 *
	 * @param string $key Placeholder key.
	 * @return string
	 */
	private static function link_label( string $key ): string {
		switch ( $key ) {
			case 'manage_booking_link':
				return sprintf( /* translators: %s: business word, like service or client. */ __( 'Move or cancel your %s', 'bookalia' ), bookalia_term( 'booking' ) );
			case 'add_to_calendar_link':
				return __( 'Add to your calendar', 'bookalia' );
			case 'map_link':
				return __( 'Get directions', 'bookalia' );
			case 'book_again_link':
				return __( 'Book again', 'bookalia' );
			case 'account_link':
				return __( 'Go to my account', 'bookalia' );
			case 'set_password_link':
				return __( 'Set your password', 'bookalia' );
			case 'review_link':
				return __( 'Leave a review', 'bookalia' );
			case 'invoice_link':
				return __( 'Download invoice', 'bookalia' );
			case 'meeting_link':
				return __( 'Join the online meeting', 'bookalia' );
			case 'approve_link':
				return __( 'Approve', 'bookalia' );
			case 'reject_link':
				return __( 'Reject', 'bookalia' );
			default:
				return __( 'Open the link', 'bookalia' );
		}
	}

	/**
	 * The HTML email layout: logo or name on top, the message on a white card, and a footer.
	 * Logo, name, colours and footer come from Settings, Emails. An email, never a WordPress
	 * page: every style is an inline style attribute, as email apps need.
	 *
	 * @param string $body    Message HTML.
	 * @param string $subject Subject, for the title.
	 * @return string
	 */
	public static function layout( string $body, string $subject ): string {
		$brand  = EmailSettings::brand();
		$accent = esc_attr( $brand['accent'] );
		$bg     = esc_attr( $brand['background'] );
		$dir    = \Bookalia\I18n\Languages::is_rtl() ? 'rtl' : 'ltr';
		$foot   = '' !== trim( $brand['footer'] ) ? '<div style="margin-bottom:6px">' . nl2br( esc_html( $brand['footer'] ) ) . '</div>' : '';
		$top    = '<!doctype html><html dir="' . $dir . '" style="color-scheme:light;supported-color-schemes:light"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><meta name="supported-color-schemes" content="light"><title>' . esc_html( $subject ) . '</title></head>';
		$font   = 'font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;color:#15142B';

		if ( 'simple' === $brand['style'] ) {
			$html = $top
				. '<body style="margin:0;padding:0;background:#FFFFFF;' . $font . '">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#FFFFFF"><tr><td style="padding:20px 16px">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px">'
				. '<tr><td style="padding:0 0 14px;font-size:15px;font-weight:700;color:#15142B">' . esc_html( $brand['name'] ) . '</td></tr>'
				. '<tr><td style="font-size:15px;line-height:1.6">' . self::simple_body( $body ) . '</td></tr>'
				. '<tr><td style="padding:22px 0 0;font-size:12.5px;line-height:1.6;color:#5F5E73">' . $foot . esc_html( $brand['name'] ) . '</td></tr>'
				. \Bookalia\Admin\Branding::email_row()
				. '</table></td></tr></table></body></html>';
		} else {
			$head = '' !== $brand['logo']
				? '<img src="' . esc_url( $brand['logo'] ) . '" alt="' . esc_attr( $brand['name'] ) . '" style="max-height:56px;max-width:220px;height:auto;width:auto;border:0;display:inline-block">'
				: '<span style="font-size:20px;font-weight:800;color:#15142B">' . esc_html( $brand['name'] ) . '</span>';
			$html = $top
				. '<body style="margin:0;padding:0;background:' . $bg . ';' . $font . ';-webkit-font-smoothing:antialiased">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $bg . '"><tr><td align="center" style="padding:28px 12px">'
				. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px">'
				. '<tr><td align="center" style="padding:6px 0 22px">' . $head . '</td></tr>'
				. '<tr><td style="background:#ffffff;border-radius:20px;overflow:hidden;box-shadow:0 6px 24px rgba(21,20,43,.06)">'
				. '<div style="height:6px;background:' . $accent . ';line-height:6px;font-size:0">&nbsp;</div>'
				. '<div style="padding:30px 30px 32px;font-size:15px;line-height:1.65">' . $body . '</div>'
				. '</td></tr>'
				. '<tr><td align="center" style="padding:22px 16px 0;font-size:12.5px;line-height:1.6;color:#6B6B85">' . $foot . esc_html( $brand['name'] ) . '</td></tr>'
				. \Bookalia\Admin\Branding::email_row()
				. '</table></td></tr></table></body></html>';
		}

		/**
		 * Filter the whole email HTML.
		 *
		 * @param string $html    Email.
		 * @param string $body    Message.
		 * @param array  $brand   Logo, name, colours, footer, style.
		 */
		return (string) apply_filters( 'bookalia_email_html', $html, $body, $brand );
	}

	/**
	 * The message for the simple style: big buttons become normal text links, pictures are left
	 * out and big headings become normal bold text, so it reads like a personal email.
	 *
	 * @param string $body Message HTML.
	 * @return string
	 */
	public static function simple_body( string $body ): string {
		// Buttons: a link with a padded, coloured box.
		$body = (string) preg_replace_callback(
			'#<a\s([^>]*?)style="[^"]*display:\s*inline-block[^"]*"([^>]*)>#i',
			static function ( array $m ): string {
				return '<a ' . $m[1] . 'style="color:#1A56DB;text-decoration:underline;font-weight:600"' . $m[2] . '>';
			},
			$body
		);
		$body = (string) preg_replace( '#<img\b[^>]*>#i', '', $body );
		$body = (string) preg_replace( '#<h[1-3]\b[^>]*>#i', '<p style="margin:0 0 12px;font-size:16px;font-weight:700">', $body );
		return (string) preg_replace( '#</h[1-3]>#i', '</p>', $body );
	}

	/**
	 * A time zone, or UTC when the name is bad.
	 *
	 * @param string $name Name.
	 * @return DateTimeZone
	 */
	private static function zone( string $name ): DateTimeZone {
		try {
			return new DateTimeZone( '' !== $name ? $name : 'UTC' );
		} catch ( \Exception $e ) {
			return new DateTimeZone( 'UTC' );
		}
	}
}
