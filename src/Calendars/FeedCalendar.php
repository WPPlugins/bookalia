<?php
/**
 * Other calendars that block time: calendar feed links (iCal / ICS).
 *
 * @package Bookalia
 */

namespace Bookalia\Calendars;

use Bookalia\Domain\Availability\BusyTime;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The owner pastes feed links from other calendars (an iCloud or Outlook calendar link, a
 * booking platform or rental site feed). Nothing is fetched until a link is added. Each link
 * is read at most every 15 minutes in the background (Calendars::refresh() through Action
 * Scheduler), or right away with Sync now. Its events block free times with the same all day,
 * Free and buffer rules as Google Calendar. Bookalia never writes to these calendars.
 *
 * These are the owner's links.
 */
class FeedCalendar implements CalendarProvider, SyncsBookings {

	public const OPTION = 'bookalia_calendar_feeds';
	public const CACHE  = 'bookalia_calendar_feeds_cache';

	/**
	 * Seconds between reads of one link.
	 */
	public const EVERY = 900;

	/**
	 * Most links per person.
	 */
	public const MAX = 10;

	/**
	 * Read every link now, not only stale ones (Sync now).
	 *
	 * @var bool
	 */
	private static bool $force = false;

	/**
	 * Id.
	 *
	 * @return string
	 */
	public function id(): string {
		return 'feeds';
	}

	/**
	 * Name.
	 *
	 * @return string
	 */
	public function name(): string {
		return __( 'Other calendars', 'bookalia' );
	}

	/**
	 * Whose links: "" for the owner. A class that extends this one can name its own.
	 *
	 * @return string
	 */
	public function key(): string {
		return '';
	}

	/**
	 * The person these busy times block: the owner.
	 *
	 * @return int
	 */
	public function staff(): int {
		return GoogleCalendar::staff_id();
	}

	/**
	 * Saved links.
	 *
	 * @return array[] Each: id, url, name, error, checked_at, count.
	 */
	public function get_feeds(): array {
		$saved = get_option( self::OPTION );
		return is_array( $saved ) ? array_values( array_filter( $saved, 'is_array' ) ) : array();
	}

	/**
	 * Save the links.
	 *
	 * @param array[] $feeds Links.
	 * @return void
	 */
	protected function put_feeds( array $feeds ): void {
		update_option( self::OPTION, array_values( $feeds ), false );
	}

	/**
	 * The busy rules: all day, Free and buffers from the Google Calendar advanced settings.
	 *
	 * @return array
	 */
	public function settings(): array {
		return GoogleRules::clean( GoogleCalendar::data() );
	}

	/**
	 * Read every link on the next refresh.
	 *
	 * @return void
	 */
	public static function force_next(): void {
		self::$force = true;
	}

	/**
	 * Has links.
	 *
	 * @return bool
	 */
	public function connected(): bool {
		return (bool) $this->get_feeds();
	}

	/**
	 * Feeds are only read, so there is nothing to write.
	 *
	 * @param int        $id      Booking id.
	 * @param array|null $booking Booking.
	 * @return true
	 */
	public function sync( int $id, ?array $booking ) {
		return true;
	}

	/**
	 * Nothing to write.
	 *
	 * @param array $booking Booking.
	 * @return true
	 */
	public function push( array $booking ) {
		return true;
	}

	/**
	 * Nothing to take off.
	 *
	 * @param int $booking_id Booking id.
	 * @return true
	 */
	public function remove( int $booking_id ) {
		return true;
	}

	/**
	 * Clean a link people paste. webcal:// becomes https://.
	 *
	 * @param string $url Link.
	 * @return string The link, or "" when it is not a web address.
	 */
	public static function clean_url( string $url ): string {
		$url = trim( $url );
		if ( preg_match( '#^webcals?://#i', $url ) ) {
			$url = 'https://' . preg_replace( '#^webcals?://#i', '', $url );
		}
		$url  = esc_url_raw( $url, array( 'http', 'https' ) );
		$host = '' !== $url ? (string) wp_parse_url( $url, PHP_URL_HOST ) : '';
		// Local and private addresses are refused when the link is fetched (wp_safe_remote_get).
		return '' !== $host && false !== strpos( $host, '.' ) && preg_match( '#^https?://#i', $url ) ? $url : '';
	}

	/**
	 * Add a link. It is read once to check it works.
	 *
	 * @param string $url  Link.
	 * @param string $name Name people see. The site's name when empty.
	 * @return array|WP_Error The new link's state.
	 */
	public function add( string $url, string $name = '' ) {
		$clean = self::clean_url( $url );
		if ( '' === $clean ) {
			return new WP_Error( 'bookalia_invalid', '', array( 'url' => __( 'Paste a calendar link that starts with https:// or webcal://.', 'bookalia' ) ) );
		}
		$feeds = $this->get_feeds();
		if ( count( $feeds ) >= self::MAX ) {
			/* translators: %d: most links. */
			return new WP_Error( 'bookalia_invalid', '', array( 'url' => sprintf( __( 'You can add up to %d calendar links.', 'bookalia' ), self::MAX ) ) );
		}
		foreach ( $feeds as $feed ) {
			if ( $feed['url'] === $clean ) {
				return new WP_Error( 'bookalia_invalid', '', array( 'url' => __( 'This link is in the list already.', 'bookalia' ) ) );
			}
		}
		$feed = array(
			'id'         => 'f' . strtolower( wp_generate_password( 12, false ) ),
			'url'        => $clean,
			'name'       => '' !== trim( $name ) ? mb_substr( sanitize_text_field( $name ), 0, 80 ) : (string) wp_parse_url( $clean, PHP_URL_HOST ),
			'error'      => '',
			'checked_at' => 0,
			'count'      => 0,
		);
		$read = $this->read( $feed );
		if ( is_wp_error( $read ) ) {
			return new WP_Error( 'bookalia_invalid', '', array( 'url' => $read->get_error_message() ) );
		}
		$feeds[] = $read;
		$this->put_feeds( $feeds );
		Calendars::reset();
		Calendars::plan_refresh();
		Calendars::refresh_soon();
		return self::public_feed( $read );
	}

	/**
	 * Remove a link and what was read from it.
	 *
	 * @param string $id Link id.
	 * @return bool Whether it was there.
	 */
	public function delete( string $id ): bool {
		$feeds = $this->get_feeds();
		$left  = array_values(
			array_filter(
				$feeds,
				static function ( array $f ) use ( $id ): bool {
					return $f['id'] !== $id;
				}
			)
		);
		if ( count( $left ) === count( $feeds ) ) {
			return false;
		}
		$this->put_feeds( $left );
		$cache = get_option( self::CACHE );
		if ( is_array( $cache ) && isset( $cache[ $id ] ) ) {
			unset( $cache[ $id ] );
			update_option( self::CACHE, $cache, false );
		}
		Calendars::reset();
		Calendars::refresh();
		Calendars::plan_refresh();
		return true;
	}

	/**
	 * Fetch one link and keep its times. On a failure the last times are kept.
	 *
	 * @param array $feed Link.
	 * @return array|WP_Error The link with its new state, or an error when it was never read.
	 */
	public function read( array $feed ) {
		$res  = wp_safe_remote_get(
			(string) $feed['url'],
			array(
				'user-agent'          => 'Bookalia WordPress plugin',
				'timeout'             => 15,
				'redirection'         => 3,
				'limit_response_size' => 5 * MB_IN_BYTES,
				'headers'             => array( 'Accept' => 'text/calendar, text/plain, */*' ),
			)
		);
		$body = is_wp_error( $res ) ? '' : (string) wp_remote_retrieve_body( $res );
		$err  = self::problem( $res, $body );
		$now  = time();
		if ( '' !== $err ) {
			$feed['error']      = $err;
			$feed['checked_at'] = $now;
			$cache              = get_option( self::CACHE );
			return is_array( $cache ) && isset( $cache[ $feed['id'] ] ) ? $feed : new WP_Error( 'bookalia_feed', $err );
		}
		list( $back, $ahead ) = GoogleRules::window( $this->settings(), \Bookalia\Availability\AvailabilityLoader::max_days_ahead() );
		$times                = IcsParser::occurrences( $body, $now - $back * DAY_IN_SECONDS, $now + $ahead * DAY_IN_SECONDS, \Bookalia\Availability\AvailabilityLoader::timezone( '' ) );
		$items                = array();
		foreach ( $times as $t ) {
			$items[] = array( (int) $t['start'], (int) $t['end'], empty( $t['all_day'] ) ? 0 : 1, empty( $t['free'] ) ? 0 : 1 );
		}
		$cache = get_option( self::CACHE );
		$cache = is_array( $cache ) ? $cache : array();

		$cache[ $feed['id'] ] = array(
			'at'    => $now,
			'items' => $items,
		);
		update_option( self::CACHE, $cache, false );
		$feed['error']      = '';
		$feed['checked_at'] = $now;
		$feed['count']      = count( $items );
		return $feed;
	}

	/**
	 * What went wrong reading a link, in plain words with how to fix it, or "".
	 *
	 * @param array|WP_Error $res  Answer.
	 * @param string         $body Body.
	 * @return string
	 */
	public static function problem( $res, string $body ): string {
		if ( is_wp_error( $res ) ) {
			return __( 'We could not open this link. Check that it is the calendar’s iCal or ICS link and that the calendar is shared, then press Sync now.', 'bookalia' );
		}
		$code = (int) wp_remote_retrieve_response_code( $res );
		if ( 401 === $code || 403 === $code ) {
			return __( 'This link needs a sign in. Use the calendar’s public or secret iCal link instead.', 'bookalia' );
		}
		if ( 404 === $code || 410 === $code ) {
			return __( 'Nothing was found at this link. The calendar may be private now or deleted. Copy the link again.', 'bookalia' );
		}
		if ( $code < 200 || $code > 299 ) {
			return __( 'The calendar did not answer. Bookalia tries again in 15 minutes. Nothing to do.', 'bookalia' );
		}
		if ( false === stripos( $body, 'BEGIN:VCALENDAR' ) ) {
			return __( 'This link is not a calendar feed. Copy the iCal or ICS link of the calendar, not the web page.', 'bookalia' );
		}
		return '';
	}

	/**
	 * Busy times from every link. Stale links are read again first.
	 *
	 * @param DateTimeImmutable $from Start.
	 * @param DateTimeImmutable $to   End.
	 * @return BusyTime[]
	 */
	public function busy( DateTimeImmutable $from, DateTimeImmutable $to ) {
		$feeds = $this->get_feeds();
		if ( ! $feeds ) {
			return array();
		}
		$cache   = get_option( self::CACHE );
		$cache   = is_array( $cache ) ? $cache : array();
		$changed = false;
		foreach ( $feeds as $i => $feed ) {
			$at = (int) ( $cache[ $feed['id'] ]['at'] ?? 0 );
			if ( self::$force || $at < time() - self::EVERY ) {
				$read = $this->read( $feed );
				if ( ! is_wp_error( $read ) ) {
					$feeds[ $i ] = $read;
				} else {
					$feeds[ $i ]['error']      = $read->get_error_message();
					$feeds[ $i ]['checked_at'] = time();
				}
				$changed = true;
			}
		}
		if ( $changed ) {
			$this->put_feeds( $feeds );
			$cache = get_option( self::CACHE );
			$cache = is_array( $cache ) ? $cache : array();
		}
		$items = array();
		foreach ( $feeds as $feed ) {
			foreach ( (array) ( $cache[ $feed['id'] ]['items'] ?? array() ) as $item ) {
				$items[] = $item;
			}
		}
		return self::to_busy( $items, $this->staff(), $this->settings(), $from->getTimestamp(), $to->getTimestamp() );
	}

	/**
	 * Saved feed times as busy times, with the busy rules and buffers.
	 *
	 * @param array[] $items    List of [start, end, all day, free].
	 * @param int     $staff    Staff id.
	 * @param array   $settings Busy rules.
	 * @param int     $from     Window start.
	 * @param int     $to       Window end.
	 * @return BusyTime[]
	 */
	public static function to_busy( array $items, int $staff, array $settings, int $from, int $to ): array {
		$out = array();
		if ( $staff <= 0 ) {
			return $out;
		}
		$utc = new DateTimeZone( 'UTC' );
		foreach ( $items as $item ) {
			if ( ! is_array( $item ) || count( $item ) < 4 ) {
				continue;
			}
			$all_day = (bool) $item[2];
			$shape   = array(
				'transparency' => $item[3] ? 'transparent' : 'opaque',
				'start'        => $all_day ? array( 'date' => '1' ) : array( 'dateTime' => '1' ),
			);
			if ( ! GoogleRules::blocks( $shape, $settings ) ) {
				continue;
			}
			list( $a, $b ) = GoogleRules::pad( (int) $item[0], (int) $item[1], $settings, $all_day );
			if ( $b <= $a || $b <= $from || $a >= $to ) {
				continue;
			}
			try {
				$out[] = new BusyTime( $staff, ( new DateTimeImmutable( '@' . $a ) )->setTimezone( $utc ), ( new DateTimeImmutable( '@' . $b ) )->setTimezone( $utc ) );
			} catch ( Exception $e ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * A link for the screen: the address is cut short, because a secret link works like a
	 * password.
	 *
	 * @param array $feed Link.
	 * @return array
	 */
	public static function public_feed( array $feed ): array {
		$host = (string) wp_parse_url( (string) $feed['url'], PHP_URL_HOST );
		return array(
			'id'         => (string) $feed['id'],
			'name'       => (string) $feed['name'],
			'host'       => $host,
			'error'      => (string) $feed['error'],
			'checked_at' => (int) $feed['checked_at'] ? gmdate( DATE_ATOM, (int) $feed['checked_at'] ) : '',
			'count'      => (int) $feed['count'],
		);
	}

	/**
	 * State for the screen. Never holds the full links.
	 *
	 * @return array
	 */
	public function status(): array {
		return array(
			'feeds' => array_map( array( self::class, 'public_feed' ), $this->get_feeds() ),
			'max'   => self::MAX,
			'every' => (int) ( self::EVERY / 60 ),
		);
	}
}
