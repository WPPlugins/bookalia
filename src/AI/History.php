<?php
/**
 * The admin AI assistant's chats: kept on the server for each admin user, never deleted.
 *
 * @package Bookalia
 */

namespace Bookalia\AI;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * A thread is one chat of one person. Every message is saved: what the person asked (with the
 * names of files they added), and the answer with its buttons and change cards. There is no way
 * to delete a chat; "New chat" starts another thread and the old ones stay in the list.
 */
final class History {

	/**
	 * Most characters kept of one message.
	 */
	private const MAX_TEXT = 20000;

	/**
	 * Whether the tables are there (the migration ran).
	 *
	 * @return bool
	 */
	public static function ready(): bool {
		static $ready = null;
		if ( null === $ready ) {
			$ready = Schema::exists( 'ai_threads' ) && Schema::exists( 'ai_messages' );
		}
		return $ready;
	}

	/**
	 * The person's chats, newest first.
	 *
	 * @param int $user  User id.
	 * @param int $limit Most chats.
	 * @return array List of id, title, messages, created_at, updated_at.
	 */
	public static function threads( int $user, int $limit = 100 ): array {
		if ( ! self::ready() || ! $user ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, title, messages, created_at, updated_at FROM %i WHERE user_id = %d AND messages > 0 ORDER BY updated_at DESC, id DESC LIMIT %d', Schema::table( 'ai_threads' ), $user, max( 1, min( 500, $limit ) ) ), ARRAY_A );
		return array_map(
			static fn( array $r ): array => array(
				'id'         => (int) $r['id'],
				'title'      => (string) $r['title'],
				'messages'   => (int) $r['messages'],
				'created_at' => (string) $r['created_at'],
				'updated_at' => (string) $r['updated_at'],
			),
			$rows
		);
	}

	/**
	 * A thread of this person, or null.
	 *
	 * @param int $id   Thread id.
	 * @param int $user User id.
	 * @return array|null
	 */
	public static function find( int $id, int $user ): ?array {
		if ( ! self::ready() || ! $id || ! $user ) {
			return null;
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d AND user_id = %d', Schema::table( 'ai_threads' ), $id, $user ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * The person's thread with this id, or a new one.
	 *
	 * @param int $id   Thread id (0 for a new chat).
	 * @param int $user User id.
	 * @return int Thread id, 0 when the tables are not there.
	 */
	public static function ensure( int $id, int $user ): int {
		if ( ! self::ready() || ! $user ) {
			return 0;
		}
		if ( $id && self::find( $id, $user ) ) {
			return $id;
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bookalia's own table.
		$wpdb->insert(
			Schema::table( 'ai_threads' ),
			array(
				'user_id'    => $user,
				'title'      => '',
				'messages'   => 0,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Save one message.
	 *
	 * @param int    $thread Thread id (the person's own).
	 * @param int    $user   User id.
	 * @param string $role   user or ai.
	 * @param string $text   Text.
	 * @param array  $data   links, actions, files (names), error.
	 * @return int Message id, 0 when not saved.
	 */
	public static function add( int $thread, int $user, string $role, string $text, array $data = array() ): int {
		$row = self::find( $thread, $user );
		if ( ! $row ) {
			return 0;
		}
		$role = 'user' === $role ? 'user' : 'ai';
		// A pasted key is never kept in the chat history either.
		$text = mb_substr( Secrets::redact( sanitize_textarea_field( $text ) )['text'], 0, self::MAX_TEXT );
		$data = self::clean_data( $data );
		if ( '' === trim( $text ) && ! $data ) {
			return 0;
		}
		global $wpdb;
		$now = current_time( 'mysql', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bookalia's own table.
		$wpdb->insert(
			Schema::table( 'ai_messages' ),
			array(
				'thread_id'  => $thread,
				'user_id'    => $user,
				'role'       => $role,
				'text'       => $text,
				'data'       => $data ? wp_json_encode( $data ) : null,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$id     = (int) $wpdb->insert_id;
		$update = array(
			'messages'   => (int) $row['messages'] + 1,
			'updated_at' => $now,
		);
		// The first question names the chat in the list.
		if ( '' === (string) $row['title'] && 'user' === $role ) {
			$update['title'] = mb_substr( '' !== trim( $text ) ? trim( preg_replace( '/\s+/', ' ', $text ) ) : implode( ', ', (array) ( $data['files'] ?? array() ) ), 0, 120 );
		}
		$wpdb->update( Schema::table( 'ai_threads' ), $update, array( 'id' => $thread ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		return $id;
	}

	/**
	 * The messages of a thread, oldest first.
	 *
	 * @param int $thread Thread id.
	 * @param int $user   User id.
	 * @return array List of id, role, text, at, links, actions, files.
	 */
	public static function messages( int $thread, int $user ): array {
		if ( ! self::find( $thread, $user ) ) {
			return array();
		}
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, role, text, data, created_at FROM %i WHERE thread_id = %d ORDER BY id ASC LIMIT 2000', Schema::table( 'ai_messages' ), $thread ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$data = json_decode( (string) $r['data'], true );
			$msg  = array_merge(
				array(
					'id'   => (int) $r['id'],
					'role' => 'user' === $r['role'] ? 'user' : 'ai',
					'text' => (string) $r['text'],
					'at'   => (string) $r['created_at'],
				),
				is_array( $data ) ? $data : array()
			);

			/**
			 * One saved message as it goes back to the screen. Add-ons can put the current state
			 * of their cards in (done, not done) so a reloaded chat shows the result.
			 *
			 * @param array $msg Message.
			 */
			$out[] = (array) apply_filters( 'bookalia_ai_history_message', $msg );
		}
		return $out;
	}

	/**
	 * Only what the screen needs, cleaned: links (label, url), actions (id and what the card
	 * shows), files (names), error.
	 *
	 * @param array $data Data.
	 * @return array
	 */
	public static function clean_data( array $data ): array {
		$out   = array();
		$links = array();
		foreach ( array_slice( (array) ( $data['links'] ?? array() ), 0, 20 ) as $l ) {
			if ( is_array( $l ) && ! empty( $l['url'] ) ) {
				$links[] = array(
					'label' => sanitize_text_field( (string) ( $l['label'] ?? '' ) ),
					'url'   => esc_url_raw( (string) $l['url'] ),
				);
			}
		}
		if ( $links ) {
			$out['links'] = $links;
		}
		$actions = array();
		foreach ( array_slice( (array) ( $data['actions'] ?? array() ), 0, 20 ) as $a ) {
			if ( is_array( $a ) && ! empty( $a['id'] ) ) {
				$actions[] = array(
					'id'      => absint( $a['id'] ),
					'summary' => sanitize_text_field( (string) ( $a['summary'] ?? '' ) ),
					'status'  => sanitize_key( (string) ( $a['status'] ?? '' ) ),
				);
			}
		}
		if ( $actions ) {
			$out['actions'] = $actions;
		}
		$cards = self::clean_cards( (array) ( $data['cards'] ?? array() ) );
		if ( $cards ) {
			$out['cards'] = $cards;
		}
		$files = array();
		foreach ( array_slice( (array) ( $data['files'] ?? array() ), 0, 10 ) as $f ) {
			$name = sanitize_file_name( (string) ( is_array( $f ) ? ( $f['name'] ?? '' ) : $f ) );
			if ( '' !== $name ) {
				$files[] = $name;
			}
		}
		if ( $files ) {
			$out['files'] = $files;
		}
		if ( ! empty( $data['error'] ) ) {
			$out['error'] = true;
		}
		return $out;
	}

	/**
	 * Booking and customer cards, cleaned, once each.
	 *
	 * @param array $cards Cards.
	 * @return array
	 */
	public static function clean_cards( array $cards ): array {
		$out  = array();
		$text = array( 'date', 'time', 'end_time', 'customer', 'phone', 'service', 'staff', 'status_label', 'pay_label', 'total', 'name', 'email', 'last_visit' );
		foreach ( $cards as $c ) {
			if ( ! is_array( $c ) || ! in_array( $c['type'] ?? '', array( 'booking', 'customer' ), true ) || empty( $c['id'] ) ) {
				continue;
			}
			$row = array(
				'type' => (string) $c['type'],
				'id'   => absint( $c['id'] ),
			);
			foreach ( $text as $key ) {
				if ( isset( $c[ $key ] ) ) {
					$row[ $key ] = sanitize_text_field( (string) $c[ $key ] );
				}
			}
			foreach ( array( 'customer_id', 'visits' ) as $key ) {
				if ( isset( $c[ $key ] ) ) {
					$row[ $key ] = absint( $c[ $key ] );
				}
			}
			if ( isset( $c['status'] ) ) {
				$row['status'] = sanitize_key( (string) $c['status'] );
			}
			if ( isset( $c['paid'] ) ) {
				$row['paid'] = (bool) $c['paid'];
			}
			$out[ $row['type'] . $row['id'] ] = $row;
		}
		return array_slice( array_values( $out ), 0, 40 );
	}

	/**
	 * A customer's personal details were deleted: take their cards, and messages that name
	 * them, out of the saved chats.
	 *
	 * @param int      $id       Customer id.
	 * @param int[]    $bookings Their bookings.
	 * @param string[] $words    Their name, email and mobile.
	 * @return void
	 */
	public static function forget_customer( int $id, array $bookings, array $words ): void {
		if ( ! self::ready() ) {
			return;
		}
		global $wpdb;
		$words = array_filter( array_map( 'trim', $words ), static fn( string $w ): bool => mb_strlen( $w ) > 4 );
		$named = static function ( string $text ) use ( $words ): bool {
			foreach ( $words as $word ) {
				if ( false !== mb_stripos( $text, $word ) ) {
					return true;
				}
			}
			return false;
		};
		$gone  = __( 'This message was removed with the personal details of someone in it.', 'bookalia' );
		$last  = 0;
		do {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
			$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, text, data FROM %i WHERE id > %d ORDER BY id ASC LIMIT 500', Schema::table( 'ai_messages' ), $last ), ARRAY_A );
			$more = 500 === count( $rows );
			foreach ( $rows as $row ) {
				$last = (int) $row['id'];
				$data = json_decode( (string) $row['data'], true );
				$data = is_array( $data ) ? $data : array();
				$new  = $data;
				if ( isset( $data['cards'] ) ) {
					$new['cards'] = array_values(
						array_filter(
							(array) $data['cards'],
							static fn( $c ): bool => ! ( is_array( $c ) && ( 'customer' === ( $c['type'] ?? '' ) ? (int) ( $c['id'] ?? 0 ) === $id : ( (int) ( $c['customer_id'] ?? 0 ) === $id || in_array( (int) ( $c['id'] ?? 0 ), $bookings, true ) ) ) )
						)
					);
				}
				foreach ( (array) ( $new['actions'] ?? array() ) as $n => $action ) {
					if ( $named( (string) ( $action['summary'] ?? '' ) ) ) {
						$new['actions'][ $n ]['summary'] = $gone;
					}
				}
				$text = $named( (string) $row['text'] ) ? $gone : (string) $row['text'];
				if ( $new !== $data || $text !== (string) $row['text'] ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
					$wpdb->update(
						Schema::table( 'ai_messages' ),
						array(
							'text' => $text,
							'data' => $new ? wp_json_encode( $new ) : null,
						),
						array( 'id' => $last )
					);
				}
			}
		} while ( $more );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, title FROM %i WHERE title <> ''", Schema::table( 'ai_threads' ) ), ARRAY_A ) as $row ) {
			if ( $named( (string) $row['title'] ) ) {
				$wpdb->update( Schema::table( 'ai_threads' ), array( 'title' => __( 'Chat', 'bookalia' ) ), array( 'id' => (int) $row['id'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
			}
		}
	}
}
