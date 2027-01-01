<?php
/**
 * The daily schedule email: the day's bookings and open times.
 *
 * @package Bookalia
 */

namespace Bookalia\Notifications;

use Bookalia\Availability\AvailabilityLoader;
use Bookalia\Availability\AvailabilityRequest;
use Bookalia\Bookings\BookingRepository;
use Bookalia\Bookings\Statuses;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Domain\Availability\OpenTimes;
use Bookalia\Services\Money;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

/**
 * A recurring job runs every 15 minutes. The owner gets the email once per local day, after the
 * send time, in the business time zone. Off by default. Add-ons can add more people.
 */
final class DailySchedule {

	/**
	 * Event key on the Notifications page.
	 */
	public const EVENT = 'daily';

	/**
	 * Action Scheduler hook, every 15 minutes.
	 */
	public const HOOK = 'bookalia_daily_schedule';

	/**
	 * Settings: send time, which days, cancelled bookings.
	 */
	public const OPTION = 'bookalia_daily_schedule';

	/**
	 * Sent markers: staff id => date, sent, tries.
	 */
	public const SENT_OPTION = 'bookalia_daily_schedule_sent';

	/**
	 * Tries for a failed email on one day.
	 */
	public const MAX_TRIES = 3;

	/**
	 * Placeholders that hold HTML made by this class.
	 */
	public const HTML_KEYS = array( 'day_bookings_table', 'open_times' );

	/**
	 * Add hooks.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		add_action( 'init', array( self::class, 'plan' ) );
		add_filter( 'bookalia_email_fill_html', array( self::class, 'fill_html' ), 5, 2 );
		add_filter( 'bookalia_email_sample', array( self::class, 'sample' ) );
	}

	/**
	 * Plan the job every 15 minutes.
	 *
	 * @return void
	 */
	public static function plan(): void {
		if ( ! function_exists( 'as_has_scheduled_action' ) || as_has_scheduled_action( self::HOOK, array(), Notifier::GROUP ) ) {
			return;
		}
		as_schedule_recurring_action( time() + 60, 15 * MINUTE_IN_SECONDS, self::HOOK, array(), Notifier::GROUP );
	}

	/**
	 * The settings.
	 *
	 * @return array{time: string, days: string, cancelled: bool}
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$time  = (string) ( $saved['time'] ?? '' );
		return array(
			'time'      => preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ? $time : '07:00',
			'days'      => 'booked' === ( $saved['days'] ?? '' ) ? 'booked' : 'all',
			'cancelled' => ! empty( $saved['cancelled'] ),
		);
	}

	/**
	 * Save the settings.
	 *
	 * @param array $data time, days, cancelled.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save_settings( array $data ): array {
		$time = sanitize_text_field( \Bookalia\Support\HookInput::raw( $data['time'] ?? '07:00' ) );
		if ( ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $time ) ) {
			return array( 'time' => __( 'Pick a send time', 'bookalia' ) );
		}
		update_option(
			self::OPTION,
			array(
				'time'      => $time,
				'days'      => 'booked' === ( $data['days'] ?? '' ) ? 'booked' : 'all',
				'cancelled' => ! empty( $data['cancelled'] ) && rest_sanitize_boolean( $data['cancelled'] ),
			),
			false
		);
		return array();
	}

	/**
	 * The local date the email is due for, or "" when it is not due: before the send time, or
	 * already sent today, or failed too often today.
	 *
	 * @param string       $send_at Send time, "07:00".
	 * @param DateTimeZone $zone    Location time zone.
	 * @param int          $now     Now, UTC timestamp.
	 * @param array        $marker  Last marker: date, sent, tries.
	 * @return string
	 */
	public static function due( string $send_at, DateTimeZone $zone, int $now, array $marker ): string {
		$local = ( new DateTimeImmutable( '@' . $now ) )->setTimezone( $zone );
		$date  = $local->format( 'Y-m-d' );
		if ( $local->format( 'H:i' ) < $send_at ) {
			return '';
		}
		if ( ( $marker['date'] ?? '' ) === $date && ( ! empty( $marker['sent'] ) || (int) ( $marker['tries'] ?? 0 ) >= self::MAX_TRIES ) ) {
			return '';
		}
		return $date;
	}

	/**
	 * Send the email when it is due.
	 *
	 * @param int|null $now Now, UTC timestamp. For tests.
	 * @return int How many were sent.
	 */
	public static function run( $now = null ): int {
		$template = Templates::get( self::EVENT, 'staff' );
		if ( empty( $template['on'] ) ) {
			return 0;
		}
		$now      = is_int( $now ) ? $now : time();
		$settings = self::settings();
		$markers  = get_option( self::SENT_OPTION, array() );
		$markers  = is_array( $markers ) ? $markers : array();
		$sent     = 0;
		foreach ( self::people() as $staff ) {
			$id    = (int) $staff['id'];
			$to    = (string) $staff['email'];
			$place = self::place( $id );
			$date  = self::due( $settings['time'], $place['zone'], $now, (array) ( $markers[ $id ] ?? array() ) );
			if ( '' === $date || ! is_email( $to ) || ! self::wanted( $staff ) ) {
				continue;
			}
			$bookings = self::day_bookings( $id, $date, $place['zone'], $settings['cancelled'] );
			$holding  = self::holding( $bookings );
			$weekday  = (int) ( new DateTimeImmutable( $date ) )->format( 'N' );
			$schedule = self::schedule( $id, $date, (int) $place['id'] );
			if ( ! $schedule || OpenTimes::is_off( $schedule, $date, $weekday, count( $holding ) ) ) {
				continue;
			}
			if ( 'booked' === $settings['days'] && ! $holding ) {
				continue;
			}
			$ranges = self::open_ranges( $id, $date, $place['zone'] );
			$values = array_merge( Mailer::business_values(), self::values( $staff, $date, $place['zone'], $bookings, $ranges ) );
			$ok     = Mailer::send(
				$to,
				array_merge(
					$template,
					array(
						'ics' => false,
						'pdf' => false,
					)
				),
				$values
			);
			MessageLog::record( self::EVENT, 0, 'staff', $to, $ok, false );
			$old            = (array) ( $markers[ $id ] ?? array() );
			$markers[ $id ] = array(
				'date'  => $date,
				'sent'  => $ok,
				'tries' => ( ( $old['date'] ?? '' ) === $date ? (int) ( $old['tries'] ?? 0 ) : 0 ) + 1,
			);
			update_option( self::SENT_OPTION, $markers, false );
			if ( $ok ) {
				++$sent;
			}
		}
		return $sent;
	}

	/**
	 * Who gets the email: the owner, when they have an email address.
	 *
	 * @return array[] id, name, first_name and email.
	 */
	public static function people(): array {
		global $wpdb;
		$id = ( new \Bookalia\Staff\StaffRepository() )->owner_id();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One row, every 15 minutes.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, name, first_name, email FROM %i WHERE id = %d AND email <> ''", Schema::table( 'staff' ), $id ), ARRAY_A );
		/**
		 * Who gets the daily schedule email, each with their own calendar.
		 *
		 * @param array[] $people Rows with id, name, first_name and email.
		 */
		return array_values( array_filter( (array) apply_filters( 'bookalia_daily_schedule_people', $row ? array( $row ) : array() ), 'is_array' ) );
	}

	/**
	 * A person's working time on one day.
	 *
	 * @param int    $id       Person.
	 * @param string $date     Local date.
	 * @param int    $location Address.
	 * @return \Bookalia\Domain\Availability\StaffSchedule|null
	 */
	private static function schedule( int $id, string $date, int $location ) {
		$hours = ( new AvailabilityLoader() )->opening_hours( $location ) ?? new \Bookalia\Domain\Availability\WeeklyHours();
		return ( new \Bookalia\Staff\StaffRepository() )->schedule( $id, $date, $date, 0, $hours, $location );
	}

	/**
	 * Whether a person gets the email. Yes, unless other code says no.
	 *
	 * @param array $staff Staff row.
	 * @return bool
	 */
	public static function wanted( array $staff ): bool {
		/**
		 * Whether a person gets the daily schedule email.
		 *
		 * @param bool  $want  Send it. True by default.
		 * @param array $staff Staff row.
		 */
		return (bool) apply_filters( 'bookalia_daily_schedule_wanted', true, $staff );
	}

	/**
	 * The business address and its time zone.
	 *
	 * @param int $staff_id Person the email is for.
	 * @return array{id: int, zone: DateTimeZone}
	 */
	public static function place( int $staff_id ): array {
		$place = (array) \Bookalia\Locations\BusinessPlace::get();
		/**
		 * Where a person works, for their daily schedule email.
		 *
		 * @param array $place    id and timezone.
		 * @param int   $staff_id Person.
		 */
		$place = (array) apply_filters( 'bookalia_daily_schedule_place', $place, $staff_id );
		return array(
			'id'   => (int) ( $place['id'] ?? 0 ),
			'zone' => AvailabilityLoader::timezone( (string) ( $place['timezone'] ?? '' ) ),
		);
	}

	/**
	 * The person's bookings on a local day, in time order.
	 *
	 * @param int          $staff_id  Staff id.
	 * @param string       $date      Local date.
	 * @param DateTimeZone $zone      Time zone.
	 * @param bool         $cancelled Include cancelled bookings.
	 * @return array[] Bookings from the repository.
	 */
	public static function day_bookings( int $staff_id, string $date, DateTimeZone $zone, bool $cancelled ): array {
		global $wpdb;
		$utc   = new DateTimeZone( 'UTC' );
		$from  = ( new DateTimeImmutable( $date . ' 00:00', $zone ) )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$to    = ( new DateTimeImmutable( $date . ' 00:00', $zone ) )->modify( '+1 day' )->setTimezone( $utc )->format( 'Y-m-d H:i:s' );
		$skip  = $cancelled ? array( 'expired' ) : array_values( array_unique( array_merge( Statuses::free(), array( 'expired' ) ) ) );
		$in    = implode( ',', array_fill( 0, count( $skip ), '%s' ) );
		$query = "SELECT b.id FROM %i b INNER JOIN %i i ON i.booking_id = b.id WHERE i.staff_id = %d AND i.start_utc < %s AND i.end_utc > %s AND b.status NOT IN ($in) ORDER BY i.start_utc ASC, b.id ASC LIMIT 200";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.NotPrepared -- $in only holds %s placeholders.
		$ids  = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( $query, array_merge( array( Schema::table( 'bookings' ), Schema::table( 'booking_items' ), $staff_id, $to, $from ), $skip ) ) ) );
		$repo = new BookingRepository();
		$out  = array();
		foreach ( array_unique( $ids ) as $id ) {
			$booking = $repo->find( $id );
			if ( $booking ) {
				$out[] = $booking;
			}
		}
		return $out;
	}

	/**
	 * Bookings that hold time (not cancelled or another free status).
	 *
	 * @param array[] $bookings Bookings.
	 * @return array[]
	 */
	private static function holding( array $bookings ): array {
		$free = Statuses::free();
		return array_values(
			array_filter(
				$bookings,
				static function ( array $b ) use ( $free ): bool {
					return ! in_array( (string) $b['status'], $free, true );
				}
			)
		);
	}

	/**
	 * Open times on a day, from the availability engine for each of the person's
	 * services. Admin mode, so hidden services count and booking rules limits do not.
	 *
	 * @param int          $staff_id    Staff id.
	 * @param string       $date        Local date.
	 * @param DateTimeZone $zone        Time zone.
	 * @return array<int, array{0: int, 1: int}> Ranges as UTC timestamps.
	 */
	public static function open_ranges( int $staff_id, string $date, DateTimeZone $zone ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Small read.
		$services = array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT s.id FROM %i s INNER JOIN %i l ON l.service_id = s.id WHERE l.staff_id = %d AND s.status = %s', Schema::table( 'services' ), Schema::table( 'service_staff' ), $staff_id, 'active' ) ) );
		// The whole day counts, also the hours before the email goes out.
		$start = ( new DateTimeImmutable( $date . ' 00:00', $zone ) )->setTimezone( new DateTimeZone( 'UTC' ) );
		$pairs = array();
		foreach ( $services as $service ) {
			$req = AvailabilityRequest::from_args(
				array(
					'service' => $service,
					'from'    => $date,
					'to'      => $date,
				),
				$date
			);
			if ( ! $req->ok() ) {
				continue;
			}
			$loader        = AvailabilityLoader::make();
			$loader->admin = true;
			$loaded        = $loader->load( $req, $start );
			if ( ! is_wp_error( $loaded ) ) {
				$pairs[] = $loaded;
			}
		}
		/**
		 * Open times in the daily schedule email, as UTC timestamp ranges.
		 *
		 * @param array  $ranges   Ranges.
		 * @param int    $staff_id Staff id.
		 * @param string $date     Local date.
		 */
		return (array) apply_filters( 'bookalia_daily_schedule_open', OpenTimes::from_engine( $pairs, AvailabilityLoader::make()->engine() ), $staff_id, $date );
	}

	/**
	 * One booking as plain text cells for the email.
	 *
	 * @param array $b Booking.
	 * @return array<string, string>
	 */
	public static function row( array $b ): array {
		$v     = Mailer::values( $b );
		$total = (int) $b['total_cents'];
		$paid  = (int) $b['paid_cents'];
		$owes  = Money::format( max( 0, $total - $paid ), (string) $b['currency'] );
		if ( $total <= 0 ) {
			$pay = '';
		} elseif ( $paid >= $total ) {
			$pay = __( 'Paid', 'bookalia' );
		} elseif ( $paid > 0 ) {
			/* translators: %s: amount still to pay. */
			$pay = sprintf( __( 'Part paid, owes %s', 'bookalia' ), $owes );
		} else {
			/* translators: %s: amount to pay. */
			$pay = sprintf( __( 'Owes %s', 'bookalia' ), $owes );
		}
		return array(
			'time'     => (string) $v['booking_time'],
			'end'      => (string) $v['booking_end_time'],
			'customer' => (string) $v['customer_full_name'],
			'phone'    => (string) $v['customer_phone'],
			'email'    => (string) $v['customer_email'],
			'service'  => (string) $v['service_name'],
			'extras'   => (string) $v['service_extras'],
			'where'    => (string) $v['booking_where'],
			'meeting'  => (string) ( $b['meeting_link'] ?? '' ),
			'status'   => (string) $v['booking_status'],
			'pay'      => $pay,
			'note'     => (string) $v['customer_note'],
			'answers'  => (string) $v['booking_answers'],
			'link'     => admin_url( 'admin.php?page=bookalia#/appointments?booking=' . (int) $b['id'] ),
			'minutes'  => (string) intdiv( max( 0, ( new DateTimeImmutable( (string) $b['end'] ) )->getTimestamp() - ( new DateTimeImmutable( (string) $b['start'] ) )->getTimestamp() ), 60 ),
			'free'     => in_array( (string) $b['status'], Statuses::free(), true ) ? '1' : '',
		);
	}

	/**
	 * The placeholder values for one staff member's day.
	 *
	 * @param array        $staff    Staff row.
	 * @param string       $date     Local date.
	 * @param DateTimeZone $zone     Time zone.
	 * @param array[]      $bookings Bookings.
	 * @param array        $ranges   Open ranges.
	 * @return array<string, string>
	 */
	public static function values( array $staff, string $date, DateTimeZone $zone, array $bookings, array $ranges ): array {
		$day = ( new DateTimeImmutable( $date . ' 12:00', $zone ) )->getTimestamp();
		return self::render(
			$staff,
			wp_date( 'D j M', $day, $zone ),
			array_map( array( self::class, 'row' ), $bookings ),
			/* translators: 1: start time, 2: end time. */
			OpenTimes::labels( $ranges, $zone, \Bookalia\Options\Formats::time_format(), __( '%1$s to %2$s', 'bookalia' ) )
		);
	}

	/**
	 * Build the values from plain rows. Kept apart from the database for tests.
	 *
	 * @param array    $staff Staff row: name, first_name.
	 * @param string   $day   Day text, like "Tue 24 Nov".
	 * @param array[]  $rows  Rows from row().
	 * @param string[] $open  Open times, like "11:00 to 12:30".
	 * @return array<string, string>
	 */
	public static function render( array $staff, string $day, array $rows, array $open ): array {
		$holding = array_values(
			array_filter(
				$rows,
				static function ( array $r ): bool {
					return empty( $r['free'] );
				}
			)
		);
		$minutes = 0;
		foreach ( $holding as $r ) {
			$minutes += (int) $r['minutes'];
		}
		$count = count( $holding );
		$first = '' !== (string) ( $staff['first_name'] ?? '' ) ? (string) $staff['first_name'] : (string) ( $staff['name'] ?? '' );
		return array(
			'staff_first_name'   => $first,
			'staff_name'         => (string) ( $staff['name'] ?? $first ),
			'day_date'           => $day,
			'booking_count'      => (string) $count,
			'day_bookings_table' => self::table_html( $rows, $count, $minutes, count( $open ) ),
			'open_times'         => self::open_html( $open, $count ),
		);
	}

	/**
	 * Hours and minutes, like "4 h 30 min".
	 *
	 * @param int $minutes Minutes.
	 * @return string
	 */
	public static function span( int $minutes ): string {
		$h = intdiv( $minutes, 60 );
		$m = $minutes % 60;
		if ( $h && $m ) {
			/* translators: 1: hours, 2: minutes. */
			return sprintf( __( '%1$d h %2$d min', 'bookalia' ), $h, $m );
		}
		/* translators: %d: hours. */
		return $h ? sprintf( __( '%d h', 'bookalia' ), $h ) : sprintf( /* translators: %d: minutes. */ __( '%d min', 'bookalia' ), $m );
	}

	/**
	 * The summary line and the day's bookings, one card each so it reads well on a phone.
	 *
	 * @param array[] $rows    Rows.
	 * @param int     $count   Bookings that hold time.
	 * @param int     $minutes Minutes booked.
	 * @param int     $open    Open time ranges.
	 * @return string HTML.
	 */
	public static function table_html( array $rows, int $count, int $minutes, int $open ): string {
		$booking  = bookalia_term( 'booking', 1 === $count ? 'singular' : 'plural' );
		$customer = bookalia_term( 'customer', 'singular', true );
		$service  = bookalia_term( 'service', 'singular', true );
		$stats    = array(
			array( (string) $count, $booking ),
			array( self::span( $minutes ), __( 'booked', 'bookalia' ) ),
			array( (string) $open, 1 === $open ? __( 'open time', 'bookalia' ) : __( 'open times', 'bookalia' ) ),
		);
		$html     = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 18px"><tr>';
		foreach ( $stats as $s ) {
			$html .= '<td align="center" style="padding:12px 6px;background:#F7F7FB;border-radius:14px;border:4px solid #ffffff;width:33%"><div style="font-size:20px;font-weight:800;color:#15142B">' . esc_html( $s[0] ) . '</div><div style="font-size:12.5px;color:#6B6B85">' . esc_html( $s[1] ) . '</div></td>';
		}
		$html .= '</tr></table>';
		if ( ! $rows ) {
			/* translators: %s: business word for bookings. */
			return $html . '<p style="margin:0 0 18px">' . esc_html( sprintf( __( 'No %s today.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) ) . '</p>';
		}
		foreach ( $rows as $r ) {
			/* translators: 1: start time, 2: end time. */
			$time  = '' !== (string) $r['end'] ? sprintf( __( '%1$s to %2$s', 'bookalia' ), (string) $r['time'], (string) $r['end'] ) : (string) $r['time'];
			$lines = array(
				$customer                   => trim( (string) $r['customer'] ),
				__( 'Phone', 'bookalia' )   => (string) $r['phone'],
				__( 'Email', 'bookalia' )   => (string) $r['email'],
				$service                    => trim( (string) $r['service'] . ( '' !== (string) $r['extras'] ? ' + ' . (string) $r['extras'] : '' ) ),
				__( 'Where', 'bookalia' )   => (string) $r['where'],
				__( 'Status', 'bookalia' )  => trim( (string) $r['status'] . ( '' !== (string) $r['pay'] ? ', ' . (string) $r['pay'] : '' ) ),
				__( 'Note:', 'bookalia' )   => (string) $r['note'],
				__( 'Details', 'bookalia' ) => (string) $r['answers'],
			);
			$faded = ! empty( $r['free'] ) ? 'opacity:.6;' : '';
			$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;background:#F7F7FB;border-radius:14px;margin:0 0 12px;' . $faded . '">';
			$html .= '<tr><td colspan="2" style="padding:12px 16px 8px;font-size:16px;font-weight:800;color:#15142B;border-bottom:1px solid #ECECF3"><span style="color:{accent_color}">' . esc_html( $time ) . '</span> &nbsp;' . esc_html( (string) $r['customer'] ) . '</td></tr>';
			foreach ( $lines as $label => $value ) {
				if ( '' === trim( $value ) ) {
					continue;
				}
				$html .= '<tr><td style="padding:7px 16px;color:#6B6B85;font-size:13px;width:32%;vertical-align:top">' . esc_html( $label ) . '</td><td style="padding:7px 16px;font-weight:600;font-size:14px">' . nl2br( esc_html( $value ) ) . '</td></tr>';
			}
			if ( '' !== (string) $r['meeting'] ) {
				$html .= '<tr><td style="padding:7px 16px;color:#6B6B85;font-size:13px;width:32%">' . esc_html__( 'Online', 'bookalia' ) . '</td><td style="padding:7px 16px;font-weight:600;font-size:14px"><a href="' . esc_url( (string) $r['meeting'] ) . '" style="color:inherit">' . esc_html__( 'Join the online meeting', 'bookalia' ) . '</a></td></tr>';
			}
			/* translators: %s: business word for booking. */
			$html .= '<tr><td colspan="2" style="padding:6px 16px 12px"><a href="' . esc_url( (string) $r['link'] ) . '" style="color:{accent_color};font-weight:700;text-decoration:none">' . esc_html( sprintf( __( 'Open the %s', 'bookalia' ), bookalia_term( 'booking' ) ) ) . '</a></td></tr>';
			$html .= '</table>';
		}
		return $html;
	}

	/**
	 * The "Open times today" part.
	 *
	 * @param string[] $open  Open times, like "11:00 to 12:30".
	 * @param int      $count Bookings that hold time.
	 * @return string HTML.
	 */
	public static function open_html( array $open, int $count ): string {
		$html = '<h2 style="margin:22px 0 10px;font-size:18px;color:#15142B">' . esc_html__( 'Open times today', 'bookalia' ) . '</h2>';
		if ( ! $open ) {
			return $html . '<p style="margin:0">' . esc_html__( 'You are fully booked today.', 'bookalia' ) . '</p>';
		}
		if ( 0 === $count ) {
			/* translators: %s: business word for bookings. */
			$html .= '<p style="margin:0 0 10px">' . esc_html( sprintf( __( 'No %s yet. The whole day is open.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ) ) . '</p>';
		}
		$html .= '<p style="margin:0">';
		foreach ( $open as $label ) {
			$html .= '<span style="display:inline-block;margin:0 6px 8px 0;padding:6px 12px;border-radius:999px;background:#F7F7FB;font-weight:600;font-size:14px">' . esc_html( $label ) . '</span>';
		}
		return $html . '</p>';
	}

	/**
	 * Put the HTML parts in before the other placeholders are filled (and escaped).
	 *
	 * @param string $text   Message HTML.
	 * @param array  $values Values.
	 * @return string
	 */
	public static function fill_html( $text, $values ): string {
		$text = (string) $text;
		foreach ( self::HTML_KEYS as $key ) {
			if ( isset( $values[ $key ] ) && false !== strpos( $text, '{' . $key . '}' ) ) {
				// Made by this class with every value escaped.
				$text = str_replace( '{' . $key . '}', (string) $values[ $key ], $text );
			}
		}
		return $text;
	}

	/**
	 * Sample values for Preview and Send me a test.
	 *
	 * @param array $values Values.
	 * @return array
	 */
	public static function sample( $values ): array {
		$values = (array) $values;
		$rows   = array(
			array(
				'time'     => '9:00 am',
				'end'      => '10:00 am',
				'customer' => 'Emma Wilson',
				'phone'    => '+61 412 345 678',
				'email'    => 'emma@example.com',
				'service'  => __( 'Japanese head spa', 'bookalia' ),
				'extras'   => __( 'Scalp oil', 'bookalia' ),
				'where'    => (string) ( $values['business_address'] ?? '' ),
				'meeting'  => '',
				'status'   => __( 'Confirmed', 'bookalia' ),
				'pay'      => __( 'Paid', 'bookalia' ),
				'note'     => __( 'First visit', 'bookalia' ),
				'answers'  => __( 'Scalp type: Oily', 'bookalia' ),
				'link'     => admin_url( 'admin.php?page=bookalia#/appointments' ),
				'minutes'  => '60',
				'free'     => '',
			),
			array(
				'time'     => '1:30 pm',
				'end'      => '2:15 pm',
				'customer' => 'Liam Chen',
				'phone'    => '+61 498 765 432',
				'email'    => 'liam@example.com',
				'service'  => __( 'Scalp check', 'bookalia' ),
				'extras'   => '',
				'where'    => __( 'Online', 'bookalia' ),
				'meeting'  => '',
				'status'   => __( 'To confirm', 'bookalia' ),
				/* translators: %s: amount to pay. */
				'pay'      => sprintf( __( 'Owes %s', 'bookalia' ), '$45.00' ),
				'note'     => '',
				'answers'  => '',
				'link'     => admin_url( 'admin.php?page=bookalia#/appointments' ),
				'minutes'  => '45',
				'free'     => '',
			),
		);
		$open   = array(
			/* translators: 1: start time, 2: end time. */
			sprintf( __( '%1$s to %2$s', 'bookalia' ), '10:00 am', '1:30 pm' ),
			/* translators: 1: start time, 2: end time. */
			sprintf( __( '%1$s to %2$s', 'bookalia' ), '2:15 pm', '5:00 pm' ),
		);
		$day    = wp_date( 'D j M', null, \Bookalia\Availability\AvailabilityLoader::timezone( '' ) );
		return array_merge(
			$values,
			self::render(
				array(
					'name'       => (string) ( $values['staff_name'] ?? 'Aiko Tanaka' ),
					'first_name' => (string) ( $values['staff_first_name'] ?? 'Aiko' ),
				),
				is_string( $day ) ? $day : '',
				$rows,
				$open
			)
		);
	}
}
