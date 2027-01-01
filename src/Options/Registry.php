<?php
/**
 * The list of small settings sections and what the apps need from them.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

defined( 'ABSPATH' ) || exit;

/**
 * REST slug => section class, for /bookalia/v1/settings/{slug}.
 */
final class Registry {

	/**
	 * Sections by REST slug.
	 *
	 * @return array<string, class-string<Section>>
	 */
	public static function sections(): array {
		return array(
			'time-groups'      => TimeGroups::class,
			'formats'          => Formats::class,
			'booking-defaults' => BookingDefaults::class,
			'lists'            => ListPrefs::class,
			'website'          => WebsitePrefs::class,
			'link-page'        => LinkPage::class,
			'debug-log'        => DebugLogSettings::class,
			'alerts'           => AlertPrefs::class,
		);
	}

	/**
	 * What the admin app and the website script need, in one small object.
	 *
	 * @return array
	 */
	public static function for_apps(): array {
		$general  = \Bookalia\Core\Plugin::instance()->settings()->all( 'general' );
		$currency = (string) ( $general['currency'] ?? 'USD' );
		$website  = WebsitePrefs::all();
		return array(
			'timeGroups'    => TimeGroups::groups(),
			'phoneCode'     => (string) Formats::get( 'phone_code' ),
			'time24'        => Formats::time_24(),
			'dateFormat'    => Formats::date_format(),
			'money'         => \Bookalia\Services\Money::setup( $currency ),
			'perPage'       => (int) ListPrefs::get( 'per_page' ),
			'serviceLength' => (int) BookingDefaults::get( 'service_length' ),
			'newService'    => BookingDefaults::new_service(),
			'customerZone'  => ! empty( $website['customer_timezone'] ),
			'phoneCheck'    => ! empty( $website['phone_check'] ),
		);
	}
}
