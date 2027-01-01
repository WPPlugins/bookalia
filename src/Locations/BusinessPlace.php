<?php
/**
 * The business address with its opening hours.
 *
 * @package Bookalia
 */

namespace Bookalia\Locations;

use Bookalia\Core\Migrations\Schema;
use Bookalia\Core\Plugin;
use Bookalia\Rest\Validator;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables. Every query is prepared.

/**
 * Bookalia is made for a business with one address. The name, address, phone, email and time
 * zone come from Business details; only the opening hours are typed here.
 */
final class BusinessPlace {

	/**
	 * The business address' record, saved when it is made.
	 */
	public const RECORD = 'bookalia_place_record';

	/**
	 * Keep the place in step with Business details, wherever they are saved from.
	 *
	 * @return void
	 */
	public static function register(): void {
		$option = \Bookalia\Core\Settings::option_name( 'general' );
		add_action( 'update_option_' . $option, array( self::class, 'follow' ), 10, 2 );
		add_action( 'add_option_' . $option, static fn( $name, $value ) => self::follow( array(), $value ), 10, 2 );
	}

	/**
	 * The id of the business address.
	 *
	 * @return int Id, or 0 when nothing is saved yet.
	 */
	public static function id(): int {
		global $wpdb;
		$id = (int) get_option( self::RECORD, 0 );
		if ( ! $id || ! $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM %i WHERE id = %d', Schema::table( 'locations' ), $id ) ) ) {
			// Sites from before the id was saved.
			$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MIN(id) FROM %i', Schema::table( 'locations' ) ) );
			if ( $id ) {
				update_option( self::RECORD, $id, true );
			}
		}
		/**
		 * Filter the id of the business address.
		 *
		 * @param int $id Id, or 0.
		 */
		return (int) apply_filters( 'bookalia_place_id', $id );
	}

	/**
	 * The saved place with its opening hours, or null when nothing is saved yet.
	 *
	 * @return array|null id, name, address, phone_code, phone, email, timezone, hours.
	 */
	public static function get(): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, name, address, phone_code, phone, email, timezone FROM %i WHERE id = %d', Schema::table( 'locations' ), self::id() ), ARRAY_A );
		if ( ! $row ) {
			return null;
		}
		$row['id']    = (int) $row['id'];
		$row['hours'] = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT weekday, start_local, end_local FROM %i WHERE location_id = %d ORDER BY weekday ASC, start_local ASC', Schema::table( 'location_hours' ), $row['id'] ), ARRAY_A ) as $hour ) {
			$row['hours'][] = array(
				'weekday' => (int) $hour['weekday'],
				'start'   => substr( (string) $hour['start_local'], 0, 5 ),
				'end'     => substr( (string) $hour['end_local'], 0, 5 ),
			);
		}
		return $row;
	}

	/**
	 * The place from Business details, without hours.
	 *
	 * @return array
	 */
	public static function details(): array {
		return self::from_general( Plugin::instance()->settings()->all( 'general' ) );
	}

	/**
	 * Business details changed: the place gets the new values, so times, emails and the link page
	 * all use them. Something that was typed for the place itself stays as it is.
	 *
	 * @param mixed $old Business details before, as saved.
	 * @param mixed $now Business details now, as saved.
	 * @return void
	 */
	public static function follow( $old, $now ): void {
		$saved = self::get();
		if ( ! $saved ) {
			return;
		}
		$settings = Plugin::instance()->settings();
		$old      = self::from_general( $settings->sanitize( 'general', is_array( $old ) ? $old : array() ) );
		$now      = self::from_general( $settings->sanitize( 'general', is_array( $now ) ? $now : array() ) );
		$change   = array();
		foreach ( $now as $key => $value ) {
			$has = trim( (string) $saved[ $key ] );
			if ( $value !== $old[ $key ] && ( '' === $has || trim( $old[ $key ] ) === $has ) ) {
				$change[ $key ] = $value;
			}
		}
		if ( $change ) {
			global $wpdb;
			$wpdb->update( Schema::table( 'locations' ), $change + array( 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $saved['id'] ) );
		}
	}

	/**
	 * The place's details from the general settings.
	 *
	 * @param array $general General settings.
	 * @return array
	 */
	private static function from_general( array $general ): array {
		$name = trim( (string) ( $general['business_name'] ?? '' ) );
		return array(
			'name'     => '' !== $name ? $name : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'address'  => (string) ( $general['address'] ?? '' ),
			'phone'    => (string) ( $general['phone'] ?? '' ),
			'email'    => (string) ( $general['email'] ?? '' ),
			'timezone' => (string) ( $general['timezone'] ?? 'UTC' ),
		);
	}

	/**
	 * Save the opening hours. Business details are copied in, so they are the same everywhere.
	 *
	 * @param array $hours   Rows of weekday, start and end from clean_hours().
	 * @param bool  $details Copy Business details in too.
	 * @return bool
	 */
	public static function save_hours( array $hours, bool $details = true ): bool {
		global $wpdb;
		$table = Schema::table( 'locations' );
		$now   = gmdate( 'Y-m-d H:i:s' );
		$saved = self::get();
		$id    = $saved ? $saved['id'] : 0;
		if ( ! $id ) {
			$row = self::details();
			if ( '' === trim( $row['timezone'] ) ) {
				$row['timezone'] = \Bookalia\Availability\AvailabilityLoader::site_timezone();
			}
			$done = $wpdb->insert(
				$table,
				$row + array(
					'status'     => 'active',
					'created_at' => $now,
					'updated_at' => $now,
				)
			);
			if ( ! $done ) {
				return false;
			}
			$id = (int) $wpdb->insert_id;
		} elseif ( $details && false === $wpdb->update( $table, self::details() + array( 'updated_at' => $now ), array( 'id' => $id ) ) ) {
			return false;
		}
		$wpdb->delete( Schema::table( 'location_hours' ), array( 'location_id' => $id ), array( '%d' ) );
		foreach ( $hours as $row ) {
			$wpdb->insert(
				Schema::table( 'location_hours' ),
				array(
					'location_id' => $id,
					'weekday'     => (int) $row['weekday'],
					'start_local' => $row['start'] . ':00',
					'end_local'   => $row['end'] . ':00',
				),
				array( '%d', '%d', '%s', '%s' )
			);
		}
		return true;
	}

	/**
	 * Opening hours as a list of { weekday, start, end }. Bad rows keep a null time, so
	 * errors() can say so instead of dropping them quietly.
	 *
	 * @param mixed $hours Raw hours.
	 * @return array<int, array{weekday: int, start: string|null, end: string|null}>
	 */
	public static function clean_hours( $hours ): array {
		$clean = array();
		foreach ( is_array( $hours ) ? $hours : array() as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$clean[] = array(
				'weekday' => isset( $row['weekday'] ) && is_numeric( $row['weekday'] ) ? (int) $row['weekday'] : -1,
				'start'   => Validator::time( $row['start'] ?? null ),
				'end'     => Validator::time( $row['end'] ?? null ),
			);
		}
		usort( $clean, static fn( array $a, array $b ): int => array( $a['weekday'], (string) $a['start'] ) <=> array( $b['weekday'], (string) $b['start'] ) );
		return $clean;
	}

	/**
	 * Check Business details and the opening hours.
	 *
	 * @param array $place Details with hours.
	 * @return array<string, string> Field => message, in the order of the form.
	 */
	public static function errors( array $place ): array {
		$check = new Validator();
		$email = (string) ( $place['email'] ?? '' );
		$check->required( $place['name'] ?? '', 'name', sprintf( /* translators: %s: business word, like service or client. */ __( 'Add the %s name', 'bookalia' ), bookalia_term( 'location' ) ) )
			->required( $place['address'] ?? '', 'address', __( 'Add the address', 'bookalia' ) )
			->phone( (string) ( $place['phone'] ?? '' ), 'phone', __( 'Check the phone number', 'bookalia' ) )
			->check( '' !== $email && ! is_email( $email ), 'email', __( 'Check the email address', 'bookalia' ) )
			->check( ! in_array( $place['timezone'] ?? '', timezone_identifiers_list(), true ), 'timezone', __( 'Pick a time zone from the list', 'bookalia' ) );

		$previous = null;
		foreach ( (array) ( $place['hours'] ?? array() ) as $row ) {
			$bad      = $row['weekday'] < 0 || $row['weekday'] > 6 || null === $row['start'] || null === $row['end'] || $row['end'] <= $row['start'] || '24:00' === $row['start'];
			$overlap  = $previous && $previous['weekday'] === $row['weekday'] && null !== $row['start'] && $row['start'] < (string) $previous['end'];
			$previous = $row;
			$check->check( $bad || $overlap, 'hours', __( 'Check the opening hours', 'bookalia' ) );
		}
		return $check->errors();
	}
}
