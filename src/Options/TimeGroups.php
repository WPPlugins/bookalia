<?php
/**
 * Settings, More, Booking form times.
 *
 * @package Bookalia
 */

namespace Bookalia\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Free times are shown in groups: Morning, Afternoon, Evening and Night. Each group has
 * a start time, and Afternoon, Evening and Night can be switched off (their times then
 * join the group before). Times before Morning starts count as Night when Night is on.
 */
final class TimeGroups extends Section {

	public const MODULE = 'time_groups';

	public const KEYS = array( 'morning', 'afternoon', 'evening', 'night' );

	/**
	 * Settings schema.
	 *
	 * @return array
	 */
	public static function schema(): array {
		return array(
			'morning'      => array(
				'type'    => 'time',
				'default' => '05:00',
			),
			'afternoon'    => array(
				'type'    => 'time',
				'default' => '12:00',
			),
			'evening'      => array(
				'type'    => 'time',
				'default' => '17:00',
			),
			'night'        => array(
				'type'    => 'time',
				'default' => '21:00',
			),
			'afternoon_on' => array(
				'type'    => 'bool',
				'default' => true,
			),
			'evening_on'   => array(
				'type'    => 'bool',
				'default' => true,
			),
			'night_on'     => array(
				'type'    => 'bool',
				'default' => true,
			),
		);
	}

	/**
	 * Each group that is on must start later than the one before.
	 *
	 * @param array $next Values about to be saved.
	 * @return array<string, string>
	 */
	protected static function check( array $next ): array {
		$last = '';
		foreach ( self::KEYS as $key ) {
			if ( 'morning' !== $key && empty( $next[ $key . '_on' ] ) ) {
				continue;
			}
			if ( '' !== $last && $next[ $key ] <= $last ) {
				return array( $key => __( 'Each group must start later than the one before it.', 'bookalia' ) );
			}
			$last = $next[ $key ];
		}
		return array();
	}

	/**
	 * The groups that are on, in order: [ key, start ].
	 *
	 * @return array<int, array{key: string, start: string}>
	 */
	public static function groups(): array {
		$all = self::all();
		$out = array();
		foreach ( self::KEYS as $key ) {
			if ( 'morning' === $key || ! empty( $all[ $key . '_on' ] ) ) {
				$out[] = array(
					'key'   => $key,
					'start' => (string) $all[ $key ],
				);
			}
		}
		return $out;
	}
}
