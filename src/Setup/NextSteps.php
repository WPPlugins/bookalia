<?php
/**
 * "What's next" after setup: a short checklist worked out from the site's own data.
 *
 * @package Bookalia
 */

namespace Bookalia\Setup;

use Bookalia\Calendars\GoogleCalendar;
use Bookalia\Core\Plugin;
use Bookalia\Core\Migrations\Schema;
use Bookalia\Options\LinkPage;

defined( 'ABSPATH' ) || exit;

/**
 * The steps people do after the setup wizard: make a test booking, connect Google Calendar,
 * check the email reminders, share the booking link and add the admin app to the phone.
 *
 * Each step is done when the site's data says so (a real booking exists, Google is connected,
 * the link page is on), or when the owner opened it from the checklist (saved per site in one
 * option). Add-ons can add steps with the `bookalia_next_steps` filter.
 *
 * The dashboard asks NextSteps::unfinished() for the steps still to do.
 */
final class NextSteps {

	/**
	 * Steps the owner opened or marked done, per site.
	 */
	public const OPTION = 'bookalia_next_steps';

	/**
	 * Every step with its done state, after the `bookalia_next_steps` filter.
	 *
	 * @param array|null $facts Site facts (tests pass their own). Leave out to read the site.
	 * @return array[] Each: id, title, text, go (admin route), manual, done.
	 */
	public static function all( ?array $facts = null ): array {
		$facts = null === $facts ? self::facts() : $facts;
		$seen  = self::seen();
		$steps = self::build( $facts, $seen );

		/**
		 * Filter the steps after setup. Add-ons can add their own here.
		 *
		 * Each step: id (string), title (string), text (string), go (admin route like
		 * "settings?s=link"), done (bool), manual (bool: no data to check, so opening it from
		 * the checklist ticks it). A step whose id was marked done is done.
		 *
		 * @param array[] $steps Steps.
		 * @param array   $facts Site facts.
		 */
		$steps = apply_filters( 'bookalia_next_steps', $steps, $facts );

		$out = array();
		foreach ( (array) $steps as $step ) {
			if ( ! is_array( $step ) || empty( $step['id'] ) ) {
				continue;
			}
			$id    = sanitize_key( (string) $step['id'] );
			$out[] = array(
				'id'     => $id,
				'title'  => (string) ( $step['title'] ?? '' ),
				'text'   => (string) ( $step['text'] ?? '' ),
				'go'     => (string) ( $step['go'] ?? '' ),
				'manual' => ! empty( $step['manual'] ),
				'done'   => ! empty( $step['done'] ) || in_array( $id, $seen, true ),
			);
		}
		return $out;
	}

	/**
	 * The steps that are not done yet. The dashboard shows these.
	 *
	 * @param array|null $facts Site facts (tests pass their own).
	 * @return array[]
	 */
	public static function unfinished( ?array $facts = null ): array {
		return array_values(
			array_filter(
				self::all( $facts ),
				static function ( array $step ): bool {
					return ! $step['done'];
				}
			)
		);
	}

	/**
	 * The built-in steps from the facts and the opened steps. No WordPress reads here.
	 *
	 * @param array    $facts Facts: bookings (int), google (bool), google_on (bool), link_on (bool).
	 * @param string[] $seen  Step ids the owner opened or marked done.
	 * @return array[]
	 */
	public static function build( array $facts, array $seen ): array {
		$steps = array(
			array(
				'id'    => 'test_booking',
				/* translators: %s: business word, like booking or appointment. */
				'title' => sprintf( __( 'Make a test %s', 'bookalia' ), bookalia_term( 'booking' ) ),
				'text'  => __( 'Book like a visitor would, so you see the form and the emails.', 'bookalia' ),
				'go'    => 'pages',
				'done'  => (int) ( $facts['bookings'] ?? 0 ) > 0,
			),
			array(
				'id'    => 'google_calendar',
				'title' => __( 'Connect Google Calendar', 'bookalia' ),
				/* translators: %s: business word, like bookings or appointments. */
				'text'  => sprintf( __( 'New %s show in your calendar, and busy times stay closed.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
				'go'    => 'settings?s=calendar',
				'done'  => ! empty( $facts['google'] ),
			),
			array(
				'id'     => 'reminders',
				'manual' => true,
				'title'  => __( 'Check your email reminders', 'bookalia' ),
				'text'   => __( 'See what people get and when. Change the words if you like.', 'bookalia' ),
				'go'     => 'notifications',
				'done'   => false,
			),
			array(
				'id'    => 'share_link',
				/* translators: %s: business word, like booking or appointment. */
				'title' => sprintf( __( 'Share your %s link', 'bookalia' ), bookalia_term( 'booking' ) ),
				'text'  => __( 'Turn on the clean page for your Instagram bio and Google profile.', 'bookalia' ),
				'go'    => 'settings?s=link',
				'done'  => ! empty( $facts['link_on'] ),
			),
			array(
				'id'     => 'phone_app',
				'manual' => true,
				'title'  => __( 'Add the app to your phone', 'bookalia' ),
				'text'   => __( 'Open Bookalia from your home screen, like any other app.', 'bookalia' ),
				'go'     => 'settings?s=phone',
				'done'   => false,
			),
		);
		// Google Calendar is an app the owner can switch off; then the step is not asked.
		if ( isset( $facts['google_on'] ) && ! $facts['google_on'] ) {
			$steps = array_values(
				array_filter(
					$steps,
					static function ( array $step ): bool {
						return 'google_calendar' !== $step['id'];
					}
				)
			);
		}
		foreach ( $steps as $i => $step ) {
			if ( in_array( $step['id'], $seen, true ) ) {
				$steps[ $i ]['done'] = true;
			}
		}
		return $steps;
	}

	/**
	 * Step ids the owner opened or marked done.
	 *
	 * @return string[]
	 */
	public static function seen(): array {
		$saved = get_option( self::OPTION, array() );
		return is_array( $saved ) ? array_values( array_filter( array_map( 'sanitize_key', $saved ) ) ) : array();
	}

	/**
	 * Mark a step done (the owner opened it from the checklist).
	 *
	 * @param string $id Step id.
	 * @return string[] Step ids marked done.
	 */
	public static function mark( string $id ): array {
		$id   = sanitize_key( $id );
		$seen = self::seen();
		if ( '' !== $id && ! in_array( $id, $seen, true ) ) {
			$seen[] = $id;
			update_option( self::OPTION, array_slice( $seen, -50 ), false );
		}
		return $seen;
	}

	/**
	 * What the site's data says.
	 *
	 * @return array
	 */
	public static function facts(): array {
		global $wpdb;
		$modules   = Plugin::instance()->modules();
		$connected = class_exists( GoogleCalendar::class ) && ( new GoogleCalendar() )->connected();
		$google_on = $connected || $modules->is_enabled( 'google_calendar' );
		$bookings  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE source <> 'demo'", Schema::table( 'bookings' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- A count, nothing to cache.
		return array(
			'bookings'  => $bookings,
			'google_on' => $google_on,
			'google'    => $connected,
			'link_on'   => (bool) LinkPage::get( 'on' ),
		);
	}
}
