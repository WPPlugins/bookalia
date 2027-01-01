<?php
/**
 * Migration 20: the admin AI assistant keeps every chat.
 *
 * @package Bookalia
 */

namespace Bookalia\Core\Migrations;

defined( 'ABSPATH' ) || exit;

/**
 * Adds ai_threads (one chat of one admin user) and ai_messages (every message in it, both
 * sides, with its buttons, change cards and file names in data). Chats are never deleted.
 */
final class M020AiChats implements Migration {

	/**
	 * Version number.
	 *
	 * @return int
	 */
	public function version(): int {
		return 20;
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
	 * Table definitions.
	 *
	 * @return array<string, string>
	 */
	public static function tables(): array {
		return array(
			'ai_threads'  => Schema::columns(
				array(
					'user_id bigint(20) unsigned NOT NULL DEFAULT 0',
					"title varchar(191) NOT NULL DEFAULT ''",
					'messages int(10) unsigned NOT NULL DEFAULT 0',
				),
				array( 'KEY user_updated (user_id, updated_at)' )
			),
			'ai_messages' => Schema::columns(
				array(
					'thread_id bigint(20) unsigned NOT NULL DEFAULT 0',
					'user_id bigint(20) unsigned NOT NULL DEFAULT 0',
					"role varchar(10) NOT NULL DEFAULT 'user'",
					'text longtext NULL',
					'data longtext NULL',
				),
				array( 'KEY thread_id (thread_id)' )
			),
		);
	}
}
