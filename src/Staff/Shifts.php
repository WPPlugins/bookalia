<?php
/**
 * Read and save one staff member's shifts: weekly hours and breaks, holidays and special days.
 *
 * @package Bookalia
 */

namespace Bookalia\Staff;

defined( 'ABSPATH' ) || exit;

/**
 * Shared by the "My hours" screen and add-on screens.
 */
final class Shifts {

	/**
	 * Repository.
	 *
	 * @var StaffRepository
	 */
	private StaffRepository $repo;

	/**
	 * Set up.
	 *
	 * @param StaffRepository $repo Repository.
	 */
	public function __construct( StaffRepository $repo ) {
		$this->repo = $repo;
	}

	/**
	 * Everything in the Shifts drawer.
	 *
	 * @param int $id Staff id.
	 * @return array
	 */
	public function get( int $id ): array {
		return array_merge(
			$this->repo->week( $id ),
			array(
				'days_off'     => $this->repo->days_off( $id ),
				'special_days' => $this->repo->special_days( $id ),
			)
		);
	}

	/**
	 * Save the Shifts drawer. Each part (week, days_off, special_days) is only replaced
	 * when it is sent. Nothing is saved when any part has a problem.
	 *
	 * @param int   $id     Staff id.
	 * @param array $params Raw input.
	 * @return array<string, string> Field => message. Empty when saved.
	 */
	public function save( int $id, array $params ): array {
		$week    = StaffValidator::clean_week( $params );
		$current = array_merge( $this->repo->week( $id ), $week );
		$errors  = StaffValidator::validate_week( $current );

		$days_off = null;
		if ( array_key_exists( 'days_off', $params ) ) {
			$days_off = StaffValidator::clean_days_off( $params['days_off'] );
			$errors  += StaffValidator::validate_days_off( $days_off );
		}
		$special = null;
		if ( array_key_exists( 'special_days', $params ) ) {
			$raw = array();
			foreach ( is_array( $params['special_days'] ) ? $params['special_days'] : array() as $row ) {
				if ( is_array( $row ) ) {
					$raw[] = StaffValidator::clean_special_day( $row );
				}
			}
			foreach ( $raw as $i => $row ) {
				$error = StaffValidator::special_day_error( $row );
				if ( '' !== $error ) {
					$errors[ 'special_days.' . $i ] = $error;
				}
			}
			$special = StaffValidator::clean_special_days( $params['special_days'] );
			if ( ! $errors ) {
				$errors += StaffValidator::validate_special_days( $special );
			}
		}
		if ( $errors ) {
			return $errors;
		}

		// Without own hours the days are hidden and not checked, so keep the saved ones.
		if ( empty( $current['custom_hours'] ) ) {
			unset( $week['days'] );
		}
		$this->repo->save_week( $id, $week );
		if ( null !== $days_off ) {
			$this->repo->replace_days_off( $id, $days_off );
		}
		if ( null !== $special ) {
			$this->repo->replace_special_days( $id, $special );
		}
		return array();
	}
}
