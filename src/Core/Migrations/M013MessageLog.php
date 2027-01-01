<?php
/**
 * Migration 13: a log of every message sent.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds message_log: which message went to whom, if it worked, and how many tries. It stops
 * doubles (a reminder goes once) and lets failed emails try again.
 */
final class M013MessageLog implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 13;
	}

	/**
	 * Create the table.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create( self::tables() );
	}

	/**
	 * Table definitions.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'message_log' => Schema::columns(
				array(
					"event varchar(40) NOT NULL DEFAULT ''",
					'booking_id bigint(20) unsigned NOT NULL DEFAULT 0',
					"who varchar(20) NOT NULL DEFAULT ''",
					"channel varchar(20) NOT NULL DEFAULT 'email'",
					"recipient varchar(191) NOT NULL DEFAULT ''",
					"status varchar(12) NOT NULL DEFAULT 'sent'",
					'tries int(11) NOT NULL DEFAULT 1',
				),
				array( 'KEY booking_event (booking_id,event)', 'KEY created_at (created_at)' )
			),
		);
	}
}
