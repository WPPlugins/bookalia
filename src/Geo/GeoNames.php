<?php
/**
 * GeoNames: city and postcode suggestions and time zone lookups, with the owner's own free account.
 *
 * @package Bookalia
 */

namespace Bookalia\Geo;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Off by default. Nothing is sent to GeoNames until the owner turns it on and saves their own
 * GeoNames username (or presses Test connection with one). The username stays on the server:
 * the website and portal only talk to our own REST routes.
 *
 * Answers are cached in transients, so the same search does not go out twice.
 */
final class GeoNames {

	public const OPTION = 'bookalia_geonames';
	public const API    = 'https://secure.geonames.org/';

	/**
	 * Cache times in seconds.
	 */
	public const CACHE_HIT   = WEEK_IN_SECONDS;
	public const CACHE_ERROR = 5 * MINUTE_IN_SECONDS;

	/**
	 * Saved settings.
	 *
	 * @return array{on: bool, username: string, country: string}
	 */
	public static function settings(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		return array(
			'on'       => ! empty( $saved['on'] ),
			'username' => self::clean_username( (string) ( $saved['username'] ?? '' ) ),
			'country'  => self::clean_country( (string) ( $saved['country'] ?? '' ) ),
		);
	}

	/**
	 * Save settings. Unknown keys are dropped.
	 *
	 * @param array $patch Changes.
	 * @return array Saved settings.
	 */
	public static function save( array $patch ): array {
		$next = self::settings();
		if ( array_key_exists( 'on', $patch ) ) {
			$next['on'] = rest_sanitize_boolean( $patch['on'] );
		}
		if ( array_key_exists( 'username', $patch ) ) {
			$next['username'] = self::clean_username( \Bookalia\Support\HookInput::raw( $patch['username'] ) );
		}
		if ( array_key_exists( 'country', $patch ) ) {
			$next['country'] = self::clean_country( \Bookalia\Support\HookInput::raw( $patch['country'] ) );
		}
		update_option( self::OPTION, $next, false );
		return $next;
	}

	/**
	 * On, with a username: the only time searches go out.
	 *
	 * @return bool
	 */
	public static function ready(): bool {
		$s = self::settings();
		return $s['on'] && '' !== $s['username'];
	}

	/**
	 * A GeoNames username: letters, numbers, dot, dash and underscore.
	 *
	 * @param string $value Raw.
	 * @return string
	 */
	public static function clean_username( string $value ): string {
		return substr( (string) preg_replace( '/[^A-Za-z0-9._-]/', '', trim( $value ) ), 0, 60 );
	}

	/**
	 * A two letter country code, or empty for every country.
	 *
	 * @param string $value Raw.
	 * @return string
	 */
	public static function clean_country( string $value ): string {
		$value = strtoupper( trim( $value ) );
		return preg_match( '/^[A-Z]{2}$/', $value ) ? $value : '';
	}

	/**
	 * Ask GeoNames. The only place Bookalia calls GeoNames.
	 *
	 * @param string      $service  Web service, like "timezoneJSON".
	 * @param array       $args     Query arguments.
	 * @param string|null $username Username to test with. Null uses the saved one and needs the switch on.
	 * @return array|WP_Error Decoded answer.
	 */
	public static function request( string $service, array $args, ?string $username = null ) {
		if ( null === $username ) {
			if ( ! self::ready() ) {
				return new WP_Error( 'bookalia_geo_off', __( 'Place suggestions are off.', 'bookalia' ), array( 'status' => 400 ) );
			}
			$username = self::settings()['username'];
		}
		$username = self::clean_username( $username );
		if ( '' === $username ) {
			return new WP_Error( 'bookalia_geo_username', __( 'Add your GeoNames username.', 'bookalia' ), array( 'status' => 400 ) );
		}

		$url      = add_query_arg( array_map( 'rawurlencode', array_merge( $args, array( 'username' => $username ) ) ), self::API . $service );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 6,
				'user-agent' => 'Bookalia WordPress plugin',
			)
		);
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'bookalia_geo_http', __( 'GeoNames did not answer. Try again later.', 'bookalia' ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $code < 200 || $code >= 300 || ! is_array( $body ) ) {
			return new WP_Error( 'bookalia_geo_http', __( 'GeoNames did not answer. Try again later.', 'bookalia' ), array( 'status' => 502 ) );
		}
		if ( isset( $body['status'] ) && is_array( $body['status'] ) ) {
			return self::status_error( (int) ( $body['status']['value'] ?? 0 ), (string) ( $body['status']['message'] ?? '' ) );
		}
		return $body;
	}

	/**
	 * A GeoNames error in simple words.
	 *
	 * @param int    $value   GeoNames status code.
	 * @param string $message GeoNames message.
	 * @return WP_Error
	 */
	private static function status_error( int $value, string $message ): WP_Error {
		$lower = strtolower( $message );
		if ( 10 === $value && false !== strpos( $lower, 'not enabled' ) ) {
			$text = __( 'Turn on free web services in your GeoNames account, then try again.', 'bookalia' );
		} elseif ( 10 === $value ) {
			$text = __( 'GeoNames does not know this username. Check it and try again.', 'bookalia' );
		} elseif ( in_array( $value, array( 18, 19, 20 ), true ) ) {
			$text = __( 'Your GeoNames account reached its limit for now. Try again later.', 'bookalia' );
		} else {
			/* translators: %s: the error message from GeoNames. */
			$text = sprintf( __( 'GeoNames said: %s', 'bookalia' ), sanitize_text_field( $message ) );
		}
		return new WP_Error( 'bookalia_geo_status', $text, array( 'status' => 400 ) );
	}

	/**
	 * Test a username: ask for one time zone.
	 *
	 * @param string $username Username.
	 * @return true|WP_Error
	 */
	public static function test( string $username ) {
		$r = self::request(
			'timezoneJSON',
			array(
				'lat' => '-33.87',
				'lng' => '151.21',
			),
			$username
		);
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return empty( $r['timezoneId'] ) ? new WP_Error( 'bookalia_geo_http', __( 'GeoNames did not answer. Try again later.', 'bookalia' ), array( 'status' => 502 ) ) : true;
	}

	/**
	 * Cities and postcodes that start with what was typed. Errors give an empty list, so the
	 * field quietly stays a plain text field.
	 *
	 * @param string $query What was typed.
	 * @return array<int, array{label: string, value: string}>
	 */
	public static function places( string $query ): array {
		$query = trim( sanitize_text_field( $query ) );
		if ( ! self::ready() || mb_strlen( $query ) < 2 ) {
			return array();
		}
		$query = mb_substr( $query, 0, 80 );
		$s     = self::settings();
		$key   = 'bookalia_geo_p_' . md5( strtolower( $query ) . '|' . $s['country'] . '|' . $s['username'] );
		$hit   = get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}

		$args = array( 'maxRows' => '8' );
		if ( preg_match( '/^\d/', $query ) ) {
			$args['postalcode_startsWith'] = $query;
		} else {
			$args['placename_startsWith'] = $query;
		}
		if ( '' !== $s['country'] ) {
			$args['country'] = $s['country'];
		}
		$r = self::request( 'postalCodeSearchJSON', $args );
		if ( is_wp_error( $r ) ) {
			set_transient( $key, array(), self::CACHE_ERROR );
			return array();
		}

		$out  = array();
		$seen = array();
		foreach ( (array) ( $r['postalCodes'] ?? array() ) as $row ) {
			$item = self::place_item( (array) $row, $s['country'] );
			if ( $item && ! isset( $seen[ $item['label'] ] ) ) {
				$seen[ $item['label'] ] = true;
				$out[]                  = $item;
			}
		}
		set_transient( $key, $out, self::CACHE_HIT );
		return $out;
	}

	/**
	 * One suggestion: what the list shows and what goes in the field.
	 *
	 * @param array  $row     GeoNames postal code row.
	 * @param string $country The owner's country, left out of the text.
	 * @return array{label: string, value: string}|null
	 */
	private static function place_item( array $row, string $country ): ?array {
		$place = sanitize_text_field( (string) ( $row['placeName'] ?? '' ) );
		if ( '' === $place ) {
			return null;
		}
		$region = sanitize_text_field( (string) ( $row['adminCode1'] ?? '' ) );
		$region = preg_match( '/^[A-Za-z]{1,3}$/', $region ) ? strtoupper( $region ) : '';
		$post   = sanitize_text_field( (string) ( $row['postalCode'] ?? '' ) );
		$cc     = self::clean_country( (string) ( $row['countryCode'] ?? '' ) );
		$value  = trim( $place . ( '' !== $region ? ' ' . $region : '' ) . ( '' !== $post ? ' ' . $post : '' ) );
		return array(
			'label' => $value . ( '' !== $cc && $cc !== $country ? ', ' . $cc : '' ),
			'value' => $value,
		);
	}

	/**
	 * Map position for an address: the whole address first, then each part from the end.
	 *
	 * @param string $address Address.
	 * @return array{lat: float, lng: float, place: string}|WP_Error|null
	 */
	public static function locate( string $address ) {
		$address = trim( sanitize_textarea_field( $address ) );
		if ( '' === $address ) {
			return null;
		}
		$parts = array_values( array_filter( array_map( 'trim', preg_split( '/[,\n]+/', $address ) ) ) );
		$tries = array( implode( ', ', $parts ) );
		for ( $i = count( $parts ) - 1; $i >= 0; $i-- ) {
			$tries[] = $parts[ $i ];
		}
		$s = self::settings();
		foreach ( array_unique( $tries ) as $q ) {
			$args = array(
				'q'       => mb_substr( $q, 0, 120 ),
				'maxRows' => '1',
			);
			if ( '' !== $s['country'] ) {
				$args['country'] = $s['country'];
			}
			$r = self::request( 'searchJSON', $args );
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$g = (array) ( $r['geonames'][0] ?? array() );
			if ( isset( $g['lat'], $g['lng'] ) ) {
				return array(
					'lat'   => (float) $g['lat'],
					'lng'   => (float) $g['lng'],
					'place' => sanitize_text_field( (string) ( $g['name'] ?? '' ) ),
				);
			}
		}
		return null;
	}

	/**
	 * The time zone at a map position, or for an address. Only a suggestion: the owner saves it.
	 *
	 * @param string     $address Address, used when there is no position.
	 * @param float|null $lat     Latitude.
	 * @param float|null $lng     Longitude.
	 * @return array{timezone: string, place: string}|WP_Error
	 */
	public static function timezone( string $address, ?float $lat = null, ?float $lng = null ) {
		if ( ! self::ready() ) {
			return new WP_Error( 'bookalia_geo_off', __( 'Turn on GeoNames and add your username first.', 'bookalia' ), array( 'status' => 400 ) );
		}
		$place = '';
		if ( null === $lat || null === $lng ) {
			$at = self::locate( $address );
			if ( is_wp_error( $at ) ) {
				return $at;
			}
			if ( ! $at ) {
				return new WP_Error( 'bookalia_geo_none', __( 'We could not find this address. Add the suburb or city and try again.', 'bookalia' ), array( 'status' => 404 ) );
			}
			$lat   = $at['lat'];
			$lng   = $at['lng'];
			$place = $at['place'];
		}
		$key = 'bookalia_geo_tz_' . md5( round( $lat, 3 ) . '|' . round( $lng, 3 ) );
		$tz  = get_transient( $key );
		if ( ! is_string( $tz ) || '' === $tz ) {
			$r = self::request(
				'timezoneJSON',
				array(
					'lat' => (string) round( $lat, 5 ),
					'lng' => (string) round( $lng, 5 ),
				)
			);
			if ( is_wp_error( $r ) ) {
				return $r;
			}
			$tz = (string) ( $r['timezoneId'] ?? '' );
			if ( in_array( $tz, timezone_identifiers_list(), true ) ) {
				set_transient( $key, $tz, self::CACHE_HIT );
			}
		}
		if ( ! in_array( $tz, timezone_identifiers_list(), true ) ) {
			return new WP_Error( 'bookalia_geo_none', __( 'We could not find a time zone for this address.', 'bookalia' ), array( 'status' => 404 ) );
		}
		return array(
			'timezone' => $tz,
			'place'    => $place,
		);
	}
}
