<?php
/**
 * Email templates: one per event and per person.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

defined( 'ABSPATH' ) || exit;

/**
 * Bookalia sends email for booking events, reminders, a thank you after the visit, a birthday
 * message and the owner's own scheduled messages. Text messages, WhatsApp and the other
 * events can be added by add-ons.
 */
final class Templates {

	public const OPTION = 'bookalia_notifications';

	/**
	 * The owner's own scheduled messages.
	 */
	public const CUSTOM_OPTION = 'bookalia_notifications_custom';

	/**
	 * Wording an industry preset gives some customer messages: event => subject, title, text.
	 * The owner's own edited messages always win over it.
	 */
	public const PRESET_OPTION = 'bookalia_notification_preset';

	/**
	 * Minutes before the start for the two reminders: remind and remind2.
	 */
	public const OFFSETS_OPTION = 'bookalia_reminder_offsets';

	/**
	 * Customer messages a preset can give its own wording.
	 */
	public const PRESET_EVENTS = array( 'approved', 'remind', 'remind2', 'follow' );

	/**
	 * The usual reminder times, in minutes before the start.
	 */
	public const DEFAULT_OFFSETS = array(
		'remind'  => 1440,
		'remind2' => 120,
	);

	public const WHO = array( 'customer', 'staff', 'admin' );

	/**
	 * Most of the owner's own messages.
	 */
	public const MAX_CUSTOM = 20;

	/**
	 * Minutes after a visit for the "Time to book again" message (4 weeks).
	 */
	public const REBOOK_AFTER = 40320;

	/**
	 * Messages that only go to the customer.
	 */
	public const CUSTOMER_ONLY = array( 'rebook', 'birthday', 'welcome', 'account_ready', 'email_check', 'email_expired' );

	/**
	 * Messages that only go to staff.
	 */
	public const STAFF_ONLY = array( 'daily' );

	/**
	 * Events, in the order of the Notifications page.
	 *
	 * Each: name, group (default, scheduled or custom), at (event, start, end or birthday),
	 * offset in minutes from that moment (minus is before), who can get it, and before
	 * (minutes before the start, for older code).
	 *
	 * @return array<string, array{name: string, group: string, at: string, offset: int, who: string[], before: int}>
	 */
	public static function events(): array {
		$events = array(
			'approved'      => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s confirmed', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), 'default', 'event', 0 ),
			'pending'       => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s waiting to be confirmed', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), 'default', 'event', 0 ),
			'rejected'      => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s declined', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), 'default', 'event', 0 ),
			'cancelled'     => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s cancelled', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), 'default', 'event', 0 ),
			'moved'         => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s moved', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), 'default', 'event', 0 ),
			'paid'          => array( __( 'Payment received', 'bookalia' ), 'default', 'event', 0 ),
			'remind'        => array( self::reminder_name( 'remind' ), 'scheduled', 'start', -self::offsets()['remind'] ),
			'remind2'       => array( self::reminder_name( 'remind2' ), 'scheduled', 'start', -self::offsets()['remind2'] ),
			'follow'        => array( __( 'Thank you and review request', 'bookalia' ), 'scheduled', 'end', 120 ),
			'rebook'        => array( __( 'Time to book again', 'bookalia' ), 'scheduled', 'end', self::REBOOK_AFTER ),
			'birthday'      => array( __( 'Birthday message', 'bookalia' ), 'scheduled', 'birthday', 0 ),
			'daily'         => array( __( 'Your daily schedule', 'bookalia' ), 'scheduled', 'daily', 0 ),
			'welcome'       => array( __( 'Welcome to your account', 'bookalia' ), 'default', 'account', 0 ),
			// Sent once when a website account is made for a new customer (Customers\AutoAccount).
			'account_ready' => array( __( 'Your account is ready', 'bookalia' ), 'default', 'account_ready', 0 ),
			// Booking rules, "Guests confirm their email" (Bookings\EmailCheck).
			'email_check'   => array( __( 'Confirm your email', 'bookalia' ), 'default', 'event', 0 ),
			/* translators: %s: business word, like booking or appointment. */
			'email_expired' => array( sprintf( __( 'Email not confirmed in time, %s let go', 'bookalia' ), bookalia_term( 'booking' ) ), 'default', 'event', 0 ),
		);
		$out = array();
		foreach ( $events as $key => $e ) {
			$who         = in_array( $key, self::CUSTOMER_ONLY, true ) ? array( 'customer' ) : self::WHO;
			$out[ $key ] = self::event( $e[0], $e[1], $e[2], $e[3], in_array( $key, self::STAFF_ONLY, true ) ? array( 'staff' ) : $who );
		}
		foreach ( self::custom() as $key => $c ) {
			$out[ $key ] = self::event( $c['name'], 'custom', $c['at'], $c['offset'], self::WHO );
		}

		/**
		 * Filter the notification events. Add-ons can add their own.
		 *
		 * @param array $out Event key => name, group, at, offset, who and before.
		 */
		return (array) apply_filters( 'bookalia_notification_events', $out );
	}

	/**
	 * Minutes before the start for each reminder.
	 *
	 * @return array{remind: int, remind2: int}
	 */
	public static function offsets(): array {
		$saved = get_option( self::OFFSETS_OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = self::DEFAULT_OFFSETS;
		foreach ( $out as $event => $minutes ) {
			if ( isset( $saved[ $event ] ) && is_numeric( $saved[ $event ] ) ) {
				$out[ $event ] = max( 15, min( 20160, (int) $saved[ $event ] ) );
			}
		}
		return $out;
	}

	/**
	 * A length of time in words: "45 minutes", "2 hours", "1 day".
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function duration( int $minutes ): string {
		$minutes = max( 0, $minutes );
		if ( $minutes >= 1440 && 0 === $minutes % 1440 ) {
			$days = intdiv( $minutes, 1440 );
			/* translators: %d: number of days. */
			return sprintf( _n( '%d day', '%d days', $days, 'bookalia' ), $days );
		}
		if ( $minutes >= 60 && 0 === $minutes % 60 ) {
			$hours = intdiv( $minutes, 60 );
			/* translators: %d: number of hours. */
			return sprintf( _n( '%d hour', '%d hours', $hours, 'bookalia' ), $hours );
		}
		/* translators: %d: number of minutes. */
		return sprintf( _n( '%d minute', '%d minutes', $minutes, 'bookalia' ), $minutes );
	}

	/**
	 * The name of a reminder with its time.
	 *
	 * @param string $event remind or remind2.
	 * @return string
	 */
	private static function reminder_name( string $event ): string {
		$minutes = self::offsets()[ $event ];
		if ( 'remind' === $event && 1440 === $minutes ) {
			return __( 'Reminder, 1 day before', 'bookalia' );
		}
		if ( 'remind2' === $event && 120 === $minutes ) {
			return __( 'Reminder, 2 hours before', 'bookalia' );
		}
		/* translators: %s: time, like "2 days". */
		return sprintf( __( 'Reminder, %s before', 'bookalia' ), self::duration( $minutes ) );
	}

	/**
	 * One event row.
	 *
	 * @param string   $name   Name.
	 * @param string   $group  Group.
	 * @param string   $at     When.
	 * @param int      $offset Minutes from that moment.
	 * @param string[] $who    Who can get it.
	 * @return array
	 */
	private static function event( string $name, string $group, string $at, int $offset, array $who ): array {
		return array(
			'name'   => $name,
			'group'  => $group,
			'at'     => $at,
			'offset' => $offset,
			'who'    => $who,
			'before' => 'start' === $at && $offset < 0 ? -$offset : 0,
		);
	}

	/**
	 * The owner's own scheduled messages: key => name, at (start or end) and offset.
	 *
	 * @return array<string, array{name: string, at: string, offset: int}>
	 */
	public static function custom(): array {
		$saved = get_option( self::CUSTOM_OPTION, array() );
		$out   = array();
		foreach ( is_array( $saved ) ? $saved : array() as $key => $c ) {
			if ( is_array( $c ) && preg_match( '/^c\d+$/', (string) $key ) && ! empty( $c['name'] ) ) {
				$out[ (string) $key ] = array(
					'name'   => (string) $c['name'],
					'at'     => 'end' === ( $c['at'] ?? '' ) ? 'end' : 'start',
					'offset' => (int) ( $c['offset'] ?? 0 ),
				);
			}
		}
		return $out;
	}

	/**
	 * Add or change one of the owner's own messages.
	 *
	 * @param string $key  Key, or an empty string for a new one.
	 * @param array  $data name, at (start or end), amount, unit (minutes, hours or days) and when (before or after).
	 * @return array|array<string, string> The message with its key, or errors (key "errors").
	 */
	public static function save_custom( string $key, array $data ): array {
		$all  = self::custom();
		$name = mb_substr( sanitize_text_field( \Bookalia\Support\HookInput::raw( $data['name'] ?? '' ) ), 0, 80 );
		if ( '' === trim( $name ) ) {
			return array( 'errors' => array( 'name' => __( 'Give the message a name', 'bookalia' ) ) );
		}
		if ( '' === $key ) {
			if ( count( $all ) >= self::MAX_CUSTOM ) {
				/* translators: %d: most messages. */
				return array( 'errors' => array( 'name' => sprintf( __( 'You can have up to %d of your own messages', 'bookalia' ), self::MAX_CUSTOM ) ) );
			}
			$n = 1;
			while ( isset( $all[ 'c' . $n ] ) ) {
				++$n;
			}
			$key = 'c' . $n;
		} elseif ( ! isset( $all[ $key ] ) ) {
			return array( 'errors' => array( 'name' => __( 'Pick a message from the list', 'bookalia' ) ) );
		}
		$units  = array(
			'minutes' => 1,
			'hours'   => 60,
			'days'    => 1440,
		);
		$unit   = isset( $units[ $data['unit'] ?? '' ] ) ? (string) $data['unit'] : 'hours';
		$amount = max( 0, min( 'days' === $unit ? 60 : ( 'hours' === $unit ? 720 : 1440 ), absint( $data['amount'] ?? 1 ) ) );
		$offset = $amount * $units[ $unit ] * ( 'before' === ( $data['when'] ?? 'before' ) ? -1 : 1 );

		$all[ $key ] = array(
			'name'   => $name,
			'at'     => 'end' === ( $data['at'] ?? 'start' ) ? 'end' : 'start',
			'offset' => $offset,
		);
		update_option( self::CUSTOM_OPTION, $all, false );
		return array_merge( array( 'key' => $key ), $all[ $key ] );
	}

	/**
	 * Remove one of the owner's own messages and its templates.
	 *
	 * @param string $key Key.
	 * @return bool
	 */
	public static function delete_custom( string $key ): bool {
		$all = self::custom();
		if ( ! isset( $all[ $key ] ) ) {
			return false;
		}
		unset( $all[ $key ] );
		update_option( self::CUSTOM_OPTION, $all, false );
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved[ $key ] ) ) {
			unset( $saved[ $key ] );
			update_option( self::OPTION, $saved, false );
		}
		return true;
	}

	/**
	 * One template, with the saved changes over the default.
	 *
	 * @param string $event Event key.
	 * @param string $who   customer, staff or admin.
	 * @return array{on: bool, subject: string, body: string, cc: string, ics: bool, pdf: bool}
	 */
	public static function get( string $event, string $who ): array {
		$saved = get_option( self::OPTION, array() );
		$mine  = is_array( $saved ) && isset( $saved[ $event ][ $who ] ) && is_array( $saved[ $event ][ $who ] ) ? $saved[ $event ][ $who ] : array();
		$out   = array_merge( self::fallback( $event, $who ), array_intersect_key( $mine, array_flip( array( 'on', 'subject', 'body', 'cc', 'ics', 'pdf' ) ) ) );
		// Messages saved before emails could hold HTML were plain text.
		if ( '' !== $out['body'] && ! self::is_html( $out['body'] ) ) {
			$out['body'] = wpautop( esc_html( $out['body'] ) );
		}
		return $out;
	}

	/**
	 * Whether text has HTML tags.
	 *
	 * @param string $text Text.
	 * @return bool
	 */
	public static function is_html( string $text ): bool {
		return (bool) preg_match( '/<[a-z][a-z0-9]*[\s>\/]/i', $text );
	}

	/**
	 * Every template, for the Notifications page.
	 *
	 * @return array
	 */
	public static function all(): array {
		$out = array();
		foreach ( self::events() as $event => $info ) {
			$row = array_merge( array( 'key' => $event ), $info, array( 'templates' => array() ) );
			foreach ( (array) $info['who'] as $who ) {
				$row['templates'][ $who ] = self::get( $event, $who );
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * HTML people can use in a message. More than most plugins allow, so emails can be
	 * designed: headings, tables, images, buttons and inline styles.
	 *
	 * @return array
	 */
	public static function allowed_html(): array {
		$common = array(
			'style' => true,
			'align' => true,
			'dir'   => true,
			'lang'  => true,
			'title' => true,
		);
		$cell   = array_merge(
			$common,
			array(
				'width'   => true,
				'height'  => true,
				'valign'  => true,
				'bgcolor' => true,
				'colspan' => true,
				'rowspan' => true,
			)
		);
		$tags   = array( 'div', 'span', 'p', 'br', 'hr', 'h1', 'h2', 'h3', 'h4', 'b', 'strong', 'i', 'em', 'u', 's', 'small', 'sub', 'sup', 'mark', 'blockquote', 'ul', 'ol', 'li', 'label', 'center', 'pre', 'code' );
		$out    = array();
		foreach ( $tags as $tag ) {
			$out[ $tag ] = $common;
		}
		$out['a']     = array_merge(
			$common,
			array(
				'href'   => true,
				'target' => true,
				'rel'    => true,
			)
		);
		$out['img']   = array_merge(
			$common,
			array(
				'src'    => true,
				'alt'    => true,
				'width'  => true,
				'height' => true,
				'border' => true,
			)
		);
		$out['table'] = array_merge(
			$cell,
			array(
				'role'        => true,
				'border'      => true,
				'cellpadding' => true,
				'cellspacing' => true,
			)
		);
		foreach ( array( 'thead', 'tbody', 'tfoot', 'tr' ) as $tag ) {
			$out[ $tag ] = $cell;
		}
		$out['td'] = $cell;
		$out['th'] = $cell;

		/**
		 * Filter the HTML allowed in email messages.
		 *
		 * @param array $out Tag => attributes.
		 */
		return (array) apply_filters( 'bookalia_email_allowed_html', $out );
	}

	/**
	 * Clean a message.
	 *
	 * @param string $body Message.
	 * @return string
	 */
	public static function clean_body( string $body ): string {
		$body = mb_substr( $body, 0, 50000 );
		return self::is_html( $body ) ? wp_kses( $body, self::allowed_html() ) : sanitize_textarea_field( $body );
	}

	/**
	 * Save one template.
	 *
	 * @param string $event Event key.
	 * @param string $who   Who.
	 * @param array  $data  on, subject, body, cc, ics, pdf.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( string $event, string $who, array $data ): array {
		$events = self::events();
		if ( ! isset( $events[ $event ] ) || ! in_array( $who, (array) $events[ $event ]['who'], true ) ) {
			return array( 'event' => __( 'Pick a message from the list', 'bookalia' ) );
		}
		$clean  = array(
			'on'      => ! empty( $data['on'] ) && rest_sanitize_boolean( $data['on'] ),
			'subject' => mb_substr( sanitize_text_field( \Bookalia\Support\HookInput::raw( $data['subject'] ?? '' ) ), 0, 200 ),
			'body'    => self::clean_body( \Bookalia\Support\HookInput::raw( $data['body'] ?? '' ) ),
			'cc'      => self::clean_cc( $data['cc'] ?? '' ),
			'ics'     => ! empty( $data['ics'] ) && rest_sanitize_boolean( $data['ics'] ),
			'pdf'     => ! empty( $data['pdf'] ) && rest_sanitize_boolean( $data['pdf'] ),
		);
		$errors = array();
		foreach ( array_filter( array_map( 'trim', explode( ',', is_scalar( $data['cc'] ?? '' ) ? (string) ( $data['cc'] ?? '' ) : '' ) ) ) as $email ) {
			if ( ! is_email( $email ) ) {
				$errors['cc'] = __( 'Check the copy to email addresses', 'bookalia' );
			}
		}
		if ( $clean['on'] && '' === trim( $clean['subject'] ) ) {
			$errors['subject'] = __( 'Add a subject', 'bookalia' );
		}
		if ( $clean['on'] && '' === trim( wp_strip_all_tags( $clean['body'] ) ) ) {
			$errors['body'] = __( 'Add a message', 'bookalia' );
		}
		if ( $errors ) {
			return $errors;
		}
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();

		$saved[ $event ][ $who ] = $clean;
		update_option( self::OPTION, $saved, false );
		return array();
	}

	/**
	 * The addresses that get a copy, cleaned: up to five, with commas between them.
	 *
	 * @param mixed $cc Text with commas.
	 * @return string
	 */
	public static function clean_cc( $cc ): string {
		$list = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', is_scalar( $cc ) ? (string) $cc : '' ) ) ) );
		return implode( ', ', array_slice( array_values( $list ), 0, 5 ) );
	}

	/**
	 * Put a saved template back to the default.
	 *
	 * @param string $event Event key.
	 * @param string $who   Who.
	 * @return void
	 */
	public static function reset( string $event, string $who ): void {
		$saved = get_option( self::OPTION, array() );
		if ( is_array( $saved ) && isset( $saved[ $event ][ $who ] ) ) {
			unset( $saved[ $event ][ $who ] );
			update_option( self::OPTION, $saved, false );
		}
	}

	/**
	 * A designed message: heading, greeting, text, the booking details and a button.
	 *
	 * @param string $title   Heading.
	 * @param string $hello   Greeting line, or empty.
	 * @param string $text    Text.
	 * @param array  $rows    Label => placeholder, for the details box.
	 * @param array  $button  Placeholder and label, or empty.
	 * @param string $after   Text after the box, or empty.
	 * @return string
	 */
	public static function design( string $title, string $hello, string $text, array $rows, array $button = array(), string $after = '' ): string {
		$html = '<h1 style="margin:0 0 14px;font-size:24px;line-height:1.25;color:#15142B">' . esc_html( $title ) . '</h1>';
		if ( '' !== $hello ) {
			$html .= '<p style="margin:0 0 10px">' . esc_html( $hello ) . '</p>';
		}
		$html .= '<p style="margin:0 0 18px">' . esc_html( $text ) . '</p>';
		if ( $rows ) {
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;background:#F7F7FB;border-radius:14px">';
			$last  = count( $rows );
			$n     = 0;
			foreach ( $rows as $label => $value ) {
				$line  = ++$n < $last ? 'border-bottom:1px solid #ECECF3;' : '';
				$html .= '<tr><td style="padding:10px 16px;color:#6B6B85;font-size:13px;width:38%;' . $line . '">' . esc_html( $label ) . '</td><td style="padding:10px 16px;font-weight:600;' . $line . '">' . $value . '</td></tr>';
			}
			$html .= '</table>';
		}
		if ( $button ) {
			$html .= '<p style="margin:24px 0 6px"><a href="{' . $button[0] . '}" style="display:inline-block;padding:13px 24px;border-radius:12px;background:{accent_color};color:#ffffff;text-decoration:none;font-weight:700">' . esc_html( $button[1] ) . '</a></p>';
		}
		if ( '' !== $after ) {
			$html .= '<p style="margin:18px 0 0">' . esc_html( $after ) . '</p>';
		}
		return $html;
	}

	/**
	 * The default template.
	 *
	 * @param string $event Event key.
	 * @param string $who   Who.
	 * @return array{on: bool, subject: string, body: string, cc: string, ics: bool, pdf: bool}
	 */
	public static function fallback( string $event, string $who ): array {
		/* translators: {customer_first_name} stays as it is: the customer's first name goes there. */
		$hi      = __( 'Hi {customer_first_name},', 'bookalia' );
		$service = bookalia_term( 'service', 'singular', true );
		$booking = bookalia_term( 'booking', 'singular', true );
		$visit   = array(
			$service                  => '{service_name}',
			__( 'Date', 'bookalia' )  => '{booking_date}',
			__( 'Time', 'bookalia' )  => '{booking_time}',
			__( 'With', 'bookalia' )  => '{staff_name}',
			__( 'Where', 'bookalia' ) => '{booking_where}',
			$booking                  => '{booking_id}',
		);
		$manage  = array( 'manage_booking_link', sprintf( /* translators: %s: business word, like service or client. */ __( 'Move or cancel your %s', 'bookalia' ), bookalia_term( 'booking' ) ) );
		$again   = array( 'book_again_link', __( 'Book again', 'bookalia' ) );
		$team    = array(
			bookalia_term( 'customer', 'singular', true ) => '{customer_full_name}',
			__( 'Email', 'bookalia' )                     => '{customer_email}',
			__( 'Phone', 'bookalia' )                     => '{customer_phone}',
			$service                                      => '{service_name}',
			__( 'Date', 'bookalia' )                      => '{booking_date}',
			__( 'Time', 'bookalia' )                      => '{booking_time}',
			__( 'With', 'bookalia' )                      => '{staff_name}',
			__( 'Where', 'bookalia' )                     => '{booking_where}',
			__( 'Note:', 'bookalia' )                     => '{customer_note}',
			__( 'Details', 'bookalia' )                   => '{booking_answers}',
		);
		$paid    = array(
			$service                       => '{service_name}',
			__( 'Date', 'bookalia' )       => '{booking_date}',
			__( 'Total', 'bookalia' )      => '{booking_total}',
			__( 'Paid', 'bookalia' )       => '{amount_paid}',
			__( 'Amount due', 'bookalia' ) => '{amount_due}',
			$booking                       => '{booking_id}',
		);

		// Wording from the industry preset, and whether the reminders are at their usual times.
		$preset  = get_option( self::PRESET_OPTION, array() );
		$preset  = is_array( $preset ) ? $preset : array();
		$say     = static function ( string $event, string $key, string $usual ) use ( $preset ): string {
			$own = isset( $preset[ $event ] ) && is_array( $preset[ $event ] ) ? trim( (string) ( $preset[ $event ][ $key ] ?? '' ) ) : '';
			return '' !== $own ? $own : $usual;
		};
		$offsets = self::offsets();
		$usual   = array(
			'remind'  => self::DEFAULT_OFFSETS['remind'] === $offsets['remind'],
			'remind2' => self::DEFAULT_OFFSETS['remind2'] === $offsets['remind2'],
		);
		$soon    = static function ( string $event ) use ( $offsets ): string {
			/* translators: %s: time, like "2 days". */
			return sprintf( /* translators: 1: business word for booking, 2: time, like "2 days". */ __( 'Your %1$s starts in about %2$s.', 'bookalia' ), bookalia_term( 'booking' ), self::duration( $offsets[ $event ] ) );
		};

		/* translators: Placeholders like {service_name} stay as they are. */
		$customer = array(
			'approved'      => array( $say( 'approved', 'subject', sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s is confirmed: {service_name}, {booking_date}', 'bookalia' ), bookalia_term( 'booking' ) ) ), self::design( $say( 'approved', 'title', sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s is confirmed.', 'bookalia' ), bookalia_term( 'booking' ) ) ), $hi, $say( 'approved', 'text', __( 'Thank you for booking with {business_name}.', 'bookalia' ) ), $visit, $manage, '{account_note}' ), true, true, false ),
			'pending'       => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'We got your %s request: {service_name}', 'bookalia' ), bookalia_term( 'booking' ) ), self::design( sprintf( /* translators: %s: business word, like service or client. */ __( '%s request sent', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), $hi, sprintf( /* translators: %s: business word, like service or client. */ __( 'Thank you. We got your %s request and will confirm it soon.', 'bookalia' ), bookalia_term( 'booking' ) ), $visit, array(), '{account_note}' ), true, false, false ),
			'rejected'      => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'We could not take your %s: {service_name}, {booking_date}', 'bookalia' ), bookalia_term( 'booking' ) ), self::design( sprintf( /* translators: %s: business word, like service or client. */ __( 'Sorry, we could not take this %s', 'bookalia' ), bookalia_term( 'booking' ) ), $hi, __( 'We are not able to see you at this time. Please pick another time.', 'bookalia' ), $visit, $again ), true, false, false ),
			'cancelled'     => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s is cancelled: {service_name}, {booking_date}', 'bookalia' ), bookalia_term( 'booking' ) ), self::design( sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s is cancelled.', 'bookalia' ), bookalia_term( 'booking' ) ), $hi, __( 'We hope to see you another time.', 'bookalia' ), $visit, $again ), true, false, false ),
			'moved'         => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s has moved: {booking_date} at {booking_time}', 'bookalia' ), bookalia_term( 'booking' ) ), self::design( sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s has a new time.', 'bookalia' ), bookalia_term( 'booking' ) ), $hi, __( 'Here are the new details.', 'bookalia' ), $visit, $manage ), true, true, false ),
			'paid'          => array( __( 'Payment received: {service_name}, {booking_date}', 'bookalia' ), self::design( __( 'Thank you for your payment', 'bookalia' ), $hi, __( 'We got your payment. Your invoice is attached.', 'bookalia' ), $paid ), false, false, true ),
			'remind'        => array( $say( 'remind', 'subject', $usual['remind'] ? __( 'See you tomorrow: {service_name} at {booking_time}', 'bookalia' ) : __( 'Coming up: {service_name} on {booking_date} at {booking_time}', 'bookalia' ) ), self::design( $say( 'remind', 'title', $usual['remind'] ? __( 'See you tomorrow', 'bookalia' ) : __( 'See you soon', 'bookalia' ) ), $hi, $say( 'remind', 'text', $usual['remind'] ? sprintf( /* translators: %s: business word, like service or client. */ __( 'A quick reminder of your %s tomorrow.', 'bookalia' ), bookalia_term( 'booking' ) ) : $soon( 'remind' ) ), $visit, $manage ), true, true, false ),
			'remind2'       => array( $say( 'remind2', 'subject', __( 'See you soon: {service_name} at {booking_time}', 'bookalia' ) ), self::design( $say( 'remind2', 'title', __( 'See you soon', 'bookalia' ) ), $hi, $say( 'remind2', 'text', $usual['remind2'] ? sprintf( /* translators: %s: business word, like service or client. */ __( 'Your %s starts in about 2 hours.', 'bookalia' ), bookalia_term( 'booking' ) ) : $soon( 'remind2' ) ), $visit, array( 'map_link', __( 'Get directions', 'bookalia' ) ) ), true, false, false ),
			'follow'        => array( $say( 'follow', 'subject', __( 'Thank you for visiting {business_name}', 'bookalia' ) ), self::design( $say( 'follow', 'title', __( 'Thank you for your visit', 'bookalia' ) ), $hi, $say( 'follow', 'text', __( 'We hope you enjoyed your {service_name}. We would love to hear how it went.', 'bookalia' ) ), array(), array( 'review_link', __( 'Leave a review', 'bookalia' ) ), __( 'See you next time.', 'bookalia' ) ), true, false, false ),
			'rebook'        => array( __( 'Time for your next visit at {business_name}?', 'bookalia' ), self::design( __( 'Ready for your next visit?', 'bookalia' ), $hi, __( 'It has been a few weeks since your {service_name}. Pick a time that suits you.', 'bookalia' ), array(), $again, __( 'We only send this when nothing else is booked.', 'bookalia' ) ), false, false, false ),
			'welcome'       => array( __( 'Welcome to {business_name}', 'bookalia' ), self::design( __( 'Welcome', 'bookalia' ), $hi, sprintf( /* translators: %s: business word, like service or client. */ __( 'You now have an account with {business_name}. Sign in to see, move and cancel your %s any time.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ), array(), array( 'account_link', __( 'Go to my account', 'bookalia' ) ) ), true, false, false ),
			'account_ready' => array( __( 'Your account at {business_name} is ready', 'bookalia' ), self::design( __( 'Your account is ready', 'bookalia' ), $hi, sprintf( /* translators: %s: business word, like service or client. */ __( 'We made an account for you at {business_name}. Set your password to see, move and cancel your %s any time. The link works for 7 days.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ), array(), array( 'set_password_link', __( 'Set your password', 'bookalia' ) ), __( 'If the link has run out, use Forgot password on the sign in page.', 'bookalia' ) ), true, false, false ),
			'email_check'   => array( __( '{email_code} is your code for {business_name}', 'bookalia' ), self::design( __( 'Confirm your email', 'bookalia' ), $hi, sprintf( /* translators: %s: business word, like booking or appointment. */ __( 'Your code is {email_code}. Type it on the %s form, or tap the button. We hold your time for {email_check_minutes} minutes.', 'bookalia' ), bookalia_term( 'booking' ) ), $visit, array( 'email_check_link', __( 'Confirm my email', 'bookalia' ) ), __( 'If you did not book this, you can ignore this email.', 'bookalia' ) ), true, false, false ),
			'email_expired' => array( sprintf( /* translators: %s: business word, like booking or appointment. */ __( 'Your %s was not kept: {service_name}, {booking_date}', 'bookalia' ), bookalia_term( 'booking' ) ), self::design( __( 'Your time was let go', 'bookalia' ), $hi, sprintf( /* translators: %s: business word, like booking or appointment. */ __( 'We did not get your email confirmation in time, so we let this %s go. You are welcome to book again.', 'bookalia' ), bookalia_term( 'booking' ) ), $visit, $again ), true, false, false ),
			'birthday'      => array( __( 'Happy birthday from {business_name}', 'bookalia' ), self::design( __( 'Happy birthday!', 'bookalia' ), $hi, __( 'Everyone at {business_name} wishes you a wonderful day.', 'bookalia' ), array(), $again ), false, false, false ),
		);
		$staff    = array(
			'approved'  => array( sprintf( /* translators: %s: business word, like service or client. */ __( 'New %s: {customer_full_name}, {booking_date} {booking_time}', 'bookalia' ), bookalia_term( 'booking' ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'A new %s is confirmed.', 'bookalia' ), bookalia_term( 'booking' ) ), true ),
			'pending'   => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s to confirm: {customer_full_name}, {booking_date} {booking_time}', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'A new %s is waiting for you to confirm it.', 'bookalia' ), bookalia_term( 'booking' ) ), true ),
			'rejected'  => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s declined: {customer_full_name}, {booking_date} {booking_time}', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s was declined.', 'bookalia' ), bookalia_term( 'booking' ) ), false ),
			'cancelled' => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s cancelled: {customer_full_name}, {booking_date} {booking_time}', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s is cancelled.', 'bookalia' ), bookalia_term( 'booking' ) ), true ),
			'moved'     => array( sprintf( /* translators: %s: business word, like service or client. */ __( '%s moved: {customer_full_name}, {booking_date} {booking_time}', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ), sprintf( /* translators: %s: business word, like service or client. */ __( 'This %s has a new time.', 'bookalia' ), bookalia_term( 'booking' ) ), true ),
			'paid'      => array( __( 'Payment received: {customer_full_name}, {payment_amount}', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. Placeholders stay as they are. */ __( 'A payment of {payment_amount} came in for this %s. Paid so far: {amount_paid} of {booking_total}. Left to pay: {amount_due}.', 'bookalia' ), bookalia_term( 'booking' ) ), false ),
			'remind'    => $usual['remind'] ? array( __( 'Tomorrow: {customer_full_name} at {booking_time}', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'One %s tomorrow.', 'bookalia' ), bookalia_term( 'booking' ) ), false ) : array( __( 'Coming up: {customer_full_name}, {booking_date} {booking_time}', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'One %s is coming up.', 'bookalia' ), bookalia_term( 'booking' ) ), false ),
			'remind2'   => $usual['remind2'] ? array( __( 'In 2 hours: {customer_full_name} at {booking_time}', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'One %s in about 2 hours.', 'bookalia' ), bookalia_term( 'booking' ) ), false ) : array( __( 'Coming up: {customer_full_name}, {booking_date} {booking_time}', 'bookalia' ), sprintf( /* translators: %s: business word, like service or client. */ __( 'One %s is coming up.', 'bookalia' ), bookalia_term( 'booking' ) ), false ),
			'follow'    => array( __( 'Visit done: {customer_full_name}', 'bookalia' ), __( 'This visit has ended.', 'bookalia' ), false ),
		);

		if ( 'daily' === $event && 'staff' === $who ) {
			// Off by default, like other optional messages. The day's list and open times are made by DailySchedule.
			return array(
				'on'      => false,
				'subject' => __( 'Your day: {day_date}', 'bookalia' ),
				'body'    => '<h1 style="margin:0 0 14px;font-size:24px;line-height:1.25;color:#15142B">' . esc_html__( 'Your day: {day_date}', 'bookalia' ) . '</h1>'
					. '<p style="margin:0 0 18px">' . esc_html__( 'Hi {staff_first_name}, here is your day at {business_name}.', 'bookalia' ) . '</p>'
					. '{day_bookings_table}{open_times}',
				'cc'      => '',
				'ics'     => false,
				'pdf'     => false,
			);
		}
		if ( 'customer' === $who && isset( $customer[ $event ] ) ) {
			return array(
				'on'      => $customer[ $event ][2],
				'subject' => $customer[ $event ][0],
				'body'    => $customer[ $event ][1],
				'cc'      => '',
				'ics'     => $customer[ $event ][3],
				'pdf'     => $customer[ $event ][4],
			);
		}
		if ( isset( $staff[ $event ] ) && 'customer' !== $who ) {
			// The staff copy already goes to the owner, so the admin copy is off by default.
			$admin = false;
			if ( 'admin' === $who ) {
				/**
				 * Whether the admin copy of a staff event is on before the owner saves the
				 * template (saved settings always win). Off by default, because the owner
				 * already gets the staff copy. Add-ons can turn it on.
				 *
				 * @param bool   $on    Admin copy on.
				 * @param string $event Event key, like approved or cancelled.
				 */
				$admin = (bool) apply_filters( 'bookalia_admin_copy_default', false, $event );
			}
			return array(
				'on'      => 'staff' === $who ? $staff[ $event ][2] : $admin,
				'subject' => $staff[ $event ][0],
				'body'    => self::design( $staff[ $event ][1], '', __( 'Here are the details.', 'bookalia' ), $team ),
				'cc'      => '',
				'ics'     => false,
				'pdf'     => false,
			);
		}
		/**
		 * The default template for an add-on's own event. Return on, subject, body, cc, ics
		 * and pdf, or null to leave it.
		 *
		 * @param array|null $template Default template.
		 * @param string     $event    Event key.
		 * @param string     $who      customer, staff or admin.
		 */
		$own = apply_filters( 'bookalia_notification_default', null, $event, $who );
		if ( is_array( $own ) ) {
			return array_merge(
				array(
					'on'      => false,
					'subject' => '',
					'body'    => '',
					'cc'      => '',
					'ics'     => false,
					'pdf'     => false,
				),
				$own
			);
		}
		// The owner's own messages start with the booking details.
		$custom = self::custom();
		if ( isset( $custom[ $event ] ) ) {
			return array(
				'on'      => 'customer' === $who,
				'subject' => $custom[ $event ]['name'] . ': {service_name}, {booking_date}',
				'body'    => 'customer' === $who ? self::design( $custom[ $event ]['name'], $hi, __( 'Here are the details.', 'bookalia' ), $visit, $manage ) : self::design( $custom[ $event ]['name'], '', __( 'Here are the details.', 'bookalia' ), $team ),
				'cc'      => '',
				'ics'     => false,
				'pdf'     => false,
			);
		}
		return array(
			'on'      => false,
			'subject' => '',
			'body'    => '',
			'cc'      => '',
			'ics'     => false,
			'pdf'     => false,
		);
	}

	/**
	 * Placeholders for the "Insert details" box: group => keys.
	 *
	 * @return array<string, string[]>
	 */
	public static function placeholders(): array {
		$groups = array(
			bookalia_term( 'customer', 'singular', true ) => array( 'customer_first_name', 'customer_full_name', 'customer_email', 'customer_phone', 'customer_note', 'customer_address', 'account_note' ),
			bookalia_term( 'booking', 'singular', true )  => array( 'booking_id', 'booking_date', 'booking_time', 'booking_end_time', 'booking_status', 'booking_place', 'booking_where', 'meeting_link', 'amount_due', 'amount_paid', 'payment_amount', 'booking_total', 'price_breakdown', 'booking_answers', 'manage_booking_link', 'add_to_calendar_link', 'invoice_link' ),
			bookalia_term( 'service', 'singular', true )  => array( 'service_name', 'service_length', 'service_price', 'service_extras', 'category_name' ),
			bookalia_term( 'staff', 'singular', true )    => array( 'staff_name', 'staff_first_name', 'staff_phone' ),
			/* translators: Group name in Insert details, for the daily schedule email. */
			__( 'Daily schedule', 'bookalia' )            => array( 'day_date', 'booking_count', 'day_bookings_table', 'open_times' ),
			__( 'Business', 'bookalia' )                  => array( 'business_name', 'business_phone', 'business_email', 'business_address', 'location_name', 'map_link', 'book_again_link', 'account_link', 'set_password_link', 'review_link', 'accent_color' ),
		);
		// The owner's own questions from Customize, Form fields.
		$fields = array_values( FieldTokens::keys( FieldTokens::fields() ) );
		if ( $fields ) {
			$groups[ __( 'Form fields', 'bookalia' ) ] = $fields;
		}

		/**
		 * Placeholder groups for the "Insert details" box. Add-ons can add gift card ones.
		 *
		 * @param array $groups Group name => keys.
		 */
		return (array) apply_filters( 'bookalia_notification_placeholders', $groups );
	}
}
