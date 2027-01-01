<?php
/**
 * Migration 11: where an appointment happens, per service and per booking.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Services get a place (at the business, online or at the customer's address) and the
 * owner's own meeting link. Bookings keep the place, the address the customer typed and the
 * meeting link from when they were made.
 */
final class M011AppointmentPlaces implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 11;
	}

	/**
	 * Add the columns. dbDelta adds what is missing and keeps the rest.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * Full table definitions.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'services' => Schema::columns(
				array(
					'category_id bigint(20) unsigned NULL DEFAULT NULL',
					"name varchar(191) NOT NULL DEFAULT ''",
					'description text NULL',
					'photo_id bigint(20) unsigned NULL DEFAULT NULL',
					'price_cents bigint(20) NOT NULL DEFAULT 0',
					'duration_min int(11) NOT NULL DEFAULT 60',
					'buffer_before_min int(11) NOT NULL DEFAULT 0',
					'buffer_after_min int(11) NOT NULL DEFAULT 0',
					'capacity int(11) NOT NULL DEFAULT 1',
					'min_notice_min int(11) NOT NULL DEFAULT 0',
					'reschedule_notice_min int(11) NOT NULL DEFAULT 0',
					'cancel_notice_min int(11) NOT NULL DEFAULT 0',
					'show_online tinyint(1) NOT NULL DEFAULT 1',
					'show_price tinyint(1) NOT NULL DEFAULT 1',
					'available_from date NULL DEFAULT NULL',
					'available_to date NULL DEFAULT NULL',
					'max_per_day int(11) NOT NULL DEFAULT 0',
					'price_min_cents bigint(20) NOT NULL DEFAULT 0',
					'price_max_cents bigint(20) NOT NULL DEFAULT 0',
					"slug varchar(191) NOT NULL DEFAULT ''",
					"status varchar(20) NOT NULL DEFAULT 'active'",
					'sort int(11) NOT NULL DEFAULT 0',
					"place varchar(20) NOT NULL DEFAULT 'business'",
					"meeting_link varchar(255) NOT NULL DEFAULT ''",
				),
				array( 'KEY category_id (category_id)', 'KEY status (status)', 'KEY slug (slug)' )
			),
			'bookings' => Schema::columns(
				array(
					"code varchar(20) NOT NULL DEFAULT ''",
					'customer_id bigint(20) unsigned NULL DEFAULT NULL',
					'location_id bigint(20) unsigned NULL DEFAULT NULL',
					"status varchar(30) NOT NULL DEFAULT 'pending'",
					'start_utc datetime NOT NULL',
					'end_utc datetime NOT NULL',
					"timezone varchar(64) NOT NULL DEFAULT 'UTC'",
					'total_cents bigint(20) NOT NULL DEFAULT 0',
					'paid_cents bigint(20) NOT NULL DEFAULT 0',
					'extra_cents bigint(20) NOT NULL DEFAULT 0',
					"pay_status varchar(20) NOT NULL DEFAULT 'unpaid'",
					"currency char(3) NOT NULL DEFAULT 'USD'",
					"source varchar(20) NOT NULL DEFAULT 'admin'",
					'private_note text NULL',
					'customer_note text NULL',
					'answers longtext NULL',
					"manage_token_hash varchar(64) NOT NULL DEFAULT ''",
					"locale varchar(20) NOT NULL DEFAULT ''",
					"place varchar(20) NOT NULL DEFAULT ''",
					'place_address text NULL',
					"meeting_link varchar(255) NOT NULL DEFAULT ''",
				),
				array( 'UNIQUE KEY code (code)', 'KEY customer_id (customer_id)', 'KEY status_start (status,start_utc)', 'KEY start_utc (start_utc)' )
			),
		);
	}
}
