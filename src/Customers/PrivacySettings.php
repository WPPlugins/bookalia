<?php
/**
 * Settings, Customers, Privacy.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers;

use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * An optional "I agree to the privacy policy" box on the booking form, and an optional
 * clean up that deletes the details of customers who have not booked for a number of months.
 * Both are off until the owner turns them on.
 */
final class PrivacySettings {

	public const MODULE = 'privacy';

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'consent_box'      => array(
				'type'    => 'bool',
				'default' => false,
			),
			'consent_text'     => array(
				'type'    => 'text',
				'default' => '',
			),
			'retention_months' => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 120,
			),
			// Keep the visitor's IP address on each website booking, as a record of who booked.
			'save_ip'          => array(
				'type'    => 'bool',
				'default' => true,
			),
		);
	}

	/**
	 * Every setting.
	 *
	 * @return array
	 */
	public static function all(): array {
		$settings = Plugin::instance()->settings();
		if ( ! $settings->schema( self::MODULE ) ) {
			$settings->register( self::MODULE, self::schema() );
		}
		return $settings->all( self::MODULE );
	}

	/**
	 * Save settings.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $input ): array {
		self::all();
		$input = array_intersect_key( $input, self::schema() );
		if ( isset( $input['retention_months'] ) ) {
			$months = (int) $input['retention_months'];
			if ( 0 !== $months && ( $months < 6 || $months > 120 ) ) {
				return array( 'retention_months' => __( 'Pick between 6 and 120 months, or 0 to keep details.', 'bookalia' ) );
			}
		}
		if ( isset( $input['consent_text'] ) ) {
			$input['consent_text'] = mb_substr( sanitize_text_field( \Bookalia\Support\HookInput::raw( $input['consent_text'] ) ), 0, 300 );
		}
		Plugin::instance()->settings()->update( self::MODULE, $input );
		Privacy::plan_cleanup();
		return array();
	}

	/**
	 * Months to keep details of customers who stopped booking. 0 keeps them.
	 *
	 * @return int
	 */
	public static function months(): int {
		return max( 0, (int) self::all()['retention_months'] );
	}

	/**
	 * Whether website bookings keep the visitor's IP address.
	 *
	 * @return bool
	 */
	public static function saves_ip(): bool {
		return ! empty( self::all()['save_ip'] );
	}

	/**
	 * What the booking form needs.
	 *
	 * @return array{box: bool, text: string, url: string}
	 */
	public static function for_front(): array {
		$all = self::all();
		return array(
			'box'  => ! empty( $all['consent_box'] ),
			'text' => \Bookalia\I18n\Multilingual::t( 'privacy consent text', (string) $all['consent_text'] ),
			'url'  => function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '',
		);
	}
}
