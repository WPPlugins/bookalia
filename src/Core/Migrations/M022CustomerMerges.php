<?php
/**
 * Migration 22: the log of customer merges, for undo.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds customer_merges. Each row is one merge: the customer kept, the customers merged into it,
 * and a snapshot (the merged customers' rows, the kept customer's values before, and which rows
 * of which tables moved) so the merge can be undone for 30 days.
 */
final class M022CustomerMerges implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 22;
	}

	/**
	 * Create the table.
	 *
	 * @return void
	 */
	public function up(): void {
		Schema::create(
			array(
				'customer_merges' => Schema::columns(
					array(
						'kept_id bigint(20) unsigned NOT NULL DEFAULT 0',
						"merged_ids varchar(191) NOT NULL DEFAULT ''",
						'names text NULL',
						'snapshot longtext NULL',
						'user_id bigint(20) unsigned NULL DEFAULT NULL',
						"how varchar(20) NOT NULL DEFAULT 'manual'",
						'undone_at datetime NULL DEFAULT NULL',
					),
					array( 'KEY kept_id (kept_id)', 'KEY created_at (created_at)' )
				),
			)
		);
	}
}
