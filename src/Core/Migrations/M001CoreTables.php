<?php
/**
 * Migration 1: the core tables every booking needs.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Money is in integer cents. Booking times are UTC. Staff hours are local times.
 */
final class M001CoreTables implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 1;
	}

	/**
	 * Create the tables.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * Table definitions: short name => columns.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'locations'              => Schema::columns(
				array(
					"name varchar(191) NOT NULL DEFAULT ''",
					'address text NULL',
					"phone varchar(50) NOT NULL DEFAULT ''",
					"email varchar(191) NOT NULL DEFAULT ''",
					"timezone varchar(64) NOT NULL DEFAULT 'UTC'",
					"status varchar(20) NOT NULL DEFAULT 'active'",
					'sort int(11) NOT NULL DEFAULT 0',
				),
				array( 'KEY status (status)' )
			),
			'categories'             => Schema::columns(
				array(
					"name varchar(191) NOT NULL DEFAULT ''",
					"color varchar(7) NOT NULL DEFAULT ''",
					'description text NULL',
					'show_online tinyint(1) NOT NULL DEFAULT 1',
					'sort int(11) NOT NULL DEFAULT 0',
				)
			),
			'services'               => Schema::columns(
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
					'show_online tinyint(1) NOT NULL DEFAULT 1',
					'show_price tinyint(1) NOT NULL DEFAULT 1',
					'available_from date NULL DEFAULT NULL',
					'available_to date NULL DEFAULT NULL',
					"status varchar(20) NOT NULL DEFAULT 'active'",
					'sort int(11) NOT NULL DEFAULT 0',
				),
				array( 'KEY category_id (category_id)', 'KEY status (status)' )
			),
			'service_extras'         => Schema::columns(
				array(
					"name varchar(191) NOT NULL DEFAULT ''",
					'description text NULL',
					'price_cents bigint(20) NOT NULL DEFAULT 0',
					'duration_min int(11) NOT NULL DEFAULT 0',
					'min_qty int(11) NOT NULL DEFAULT 0',
					'max_qty int(11) NOT NULL DEFAULT 1',
					"status varchar(20) NOT NULL DEFAULT 'active'",
					'sort int(11) NOT NULL DEFAULT 0',
				)
			),
			'service_extra_services' => Schema::columns(
				array(
					'extra_id bigint(20) unsigned NOT NULL',
					'service_id bigint(20) unsigned NOT NULL',
				),
				array( 'UNIQUE KEY extra_service (extra_id,service_id)', 'KEY service_id (service_id)' ),
				false
			),
			'service_staff'          => Schema::columns(
				array(
					'service_id bigint(20) unsigned NOT NULL',
					'staff_id bigint(20) unsigned NOT NULL',
				),
				array( 'UNIQUE KEY service_staff (service_id,staff_id)', 'KEY staff_id (staff_id)' ),
				false
			),
			'staff'                  => Schema::columns(
				array(
					"name varchar(191) NOT NULL DEFAULT ''",
					"email varchar(191) NOT NULL DEFAULT ''",
					"phone varchar(50) NOT NULL DEFAULT ''",
					"role_title varchar(191) NOT NULL DEFAULT ''",
					"color varchar(7) NOT NULL DEFAULT ''",
					'max_per_day int(11) NOT NULL DEFAULT 0',
				)
			),
			'staff_hours'            => Schema::columns(
				array(
					'staff_id bigint(20) unsigned NOT NULL',
					'weekday tinyint(1) NOT NULL',
					'start_local time NOT NULL',
					'end_local time NOT NULL',
				),
				array( 'KEY staff_day (staff_id,weekday)' )
			),
			'staff_breaks'           => Schema::columns(
				array(
					'staff_id bigint(20) unsigned NOT NULL',
					'weekday tinyint(1) NOT NULL',
					'start_local time NOT NULL',
					'end_local time NOT NULL',
				),
				array( 'KEY staff_day (staff_id,weekday)' )
			),
			'staff_days_off'         => Schema::columns(
				array(
					'staff_id bigint(20) unsigned NOT NULL',
					'date_from date NOT NULL',
					'date_to date NOT NULL',
					"note varchar(191) NOT NULL DEFAULT ''",
				),
				array( 'KEY staff_dates (staff_id,date_from,date_to)' )
			),
			'staff_special_days'     => Schema::columns(
				array(
					'staff_id bigint(20) unsigned NOT NULL',
					'date date NOT NULL',
					'start_local time NULL DEFAULT NULL',
					'end_local time NULL DEFAULT NULL',
					'is_off tinyint(1) NOT NULL DEFAULT 0',
				),
				array( 'KEY staff_date (staff_id,date)' )
			),
			'customers'              => Schema::columns(
				array(
					'wp_user_id bigint(20) unsigned NULL DEFAULT NULL',
					"first_name varchar(191) NOT NULL DEFAULT ''",
					"last_name varchar(191) NOT NULL DEFAULT ''",
					"email varchar(191) NOT NULL DEFAULT ''",
					"phone varchar(50) NOT NULL DEFAULT ''",
					'birthday date NULL DEFAULT NULL',
					"gender varchar(20) NOT NULL DEFAULT ''",
					'note text NULL',
					'health_note text NULL',
					'marketing_ok tinyint(1) NOT NULL DEFAULT 0',
					"status varchar(20) NOT NULL DEFAULT 'active'",
				),
				array( 'KEY email (email)', 'KEY phone (phone)', 'KEY wp_user_id (wp_user_id)' )
			),
			'form_fields'            => Schema::columns(
				array(
					"label varchar(191) NOT NULL DEFAULT ''",
					"type varchar(20) NOT NULL DEFAULT 'text'",
					'options longtext NULL',
					'required tinyint(1) NOT NULL DEFAULT 0',
					'sort int(11) NOT NULL DEFAULT 0',
					"status varchar(20) NOT NULL DEFAULT 'active'",
				)
			),
			'bookings'               => Schema::columns(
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
					"currency char(3) NOT NULL DEFAULT 'USD'",
					"source varchar(20) NOT NULL DEFAULT 'admin'",
					'private_note text NULL',
					'customer_note text NULL',
					"manage_token_hash varchar(64) NOT NULL DEFAULT ''",
				),
				array( 'UNIQUE KEY code (code)', 'KEY customer_id (customer_id)', 'KEY status_start (status,start_utc)', 'KEY start_utc (start_utc)' )
			),
			'booking_items'          => Schema::columns(
				array(
					'booking_id bigint(20) unsigned NOT NULL',
					'service_id bigint(20) unsigned NOT NULL',
					'staff_id bigint(20) unsigned NULL DEFAULT NULL',
					'start_utc datetime NOT NULL',
					'end_utc datetime NOT NULL',
					'duration_min int(11) NOT NULL DEFAULT 0',
					'price_cents bigint(20) NOT NULL DEFAULT 0',
					'people int(11) NOT NULL DEFAULT 1',
				),
				array( 'KEY booking_id (booking_id)', 'KEY staff_time (staff_id,start_utc,end_utc)', 'KEY service_time (service_id,start_utc)' )
			),
			'booking_extras'         => Schema::columns(
				array(
					'booking_item_id bigint(20) unsigned NOT NULL',
					'extra_id bigint(20) unsigned NOT NULL',
					'qty int(11) NOT NULL DEFAULT 1',
					'price_cents bigint(20) NOT NULL DEFAULT 0',
					'duration_min int(11) NOT NULL DEFAULT 0',
				),
				array( 'KEY booking_item_id (booking_item_id)' )
			),
			'booking_history'        => Schema::columns(
				array(
					'booking_id bigint(20) unsigned NOT NULL',
					'user_id bigint(20) unsigned NULL DEFAULT NULL',
					"action varchar(50) NOT NULL DEFAULT ''",
					'details longtext NULL',
				),
				array( 'KEY booking_id (booking_id)' )
			),
			'payments'               => Schema::columns(
				array(
					'booking_id bigint(20) unsigned NULL DEFAULT NULL',
					'customer_id bigint(20) unsigned NULL DEFAULT NULL',
					'amount_cents bigint(20) NOT NULL DEFAULT 0',
					"currency char(3) NOT NULL DEFAULT 'USD'",
					"method varchar(30) NOT NULL DEFAULT ''",
					"gateway varchar(30) NOT NULL DEFAULT ''",
					"gateway_ref varchar(191) NOT NULL DEFAULT ''",
					"status varchar(30) NOT NULL DEFAULT 'pending'",
					"kind varchar(20) NOT NULL DEFAULT 'full'",
					'paid_at_utc datetime NULL DEFAULT NULL',
				),
				array( 'KEY booking_id (booking_id)', 'KEY customer_id (customer_id)', 'KEY status (status)', 'KEY gateway_ref (gateway_ref)' )
			),
			'notifications'          => Schema::columns(
				array(
					"event varchar(50) NOT NULL DEFAULT ''",
					"recipient varchar(20) NOT NULL DEFAULT 'customer'",
					"channel varchar(20) NOT NULL DEFAULT 'email'",
					'subject text NULL',
					'body longtext NULL',
					'enabled tinyint(1) NOT NULL DEFAULT 1',
					'settings longtext NULL',
				),
				array( 'KEY event (event,recipient,channel)' )
			),
			'pages_map'              => Schema::columns(
				array(
					"page_key varchar(50) NOT NULL DEFAULT ''",
					'page_id bigint(20) unsigned NOT NULL DEFAULT 0',
				),
				array( 'UNIQUE KEY page_key (page_key)' )
			),
		);
	}
}
