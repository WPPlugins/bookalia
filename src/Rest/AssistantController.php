<?php
/**
 * REST routes for the AI assistant.
 *
 * @package Bookalia
 */

namespace Bookalia\Rest;

use Bookalia\Core\Capabilities;
use Bookalia\AI\AiSettings;
use Bookalia\AI\Assistant;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * The key and model need the settings capability. Asking needs the dashboard one, and
 * each tool then checks the person's own permissions.
 */
final class AssistantController extends Controller {

	/**
	 * What people who may not see settings get: whether there is an assistant to talk to.
	 */
	private const READY_KEYS = array( 'ready', 'provider' );

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings/ai',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_item' ),
					// The assistant panel needs to know if it is set up. Keys are masked.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
				),
				array(
					'methods'             => WP_REST_Server::EDITABLE,
					'callback'            => array( $this, 'update_item' ),
					// The provider picked here gets the questions with booking and customer data.
					'permission_callback' => static fn() => current_user_can( Capabilities::cap( 'settings', 'edit' ) ) && Capabilities::can_share_bookings(),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/ai/chat',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'chat' ),
				// The read-only assistant. Saves only the signed-in person's own chat history.
				'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
			)
		);
		// The person's own chats: list, open, add. There is no delete: chats are kept.
		register_rest_route(
			self::NAMESPACE,
			'/ai/threads',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'threads' ),
				// Lists only the signed-in person's own chats.
				'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/ai/threads/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'thread' ),
				// Reads only the signed-in person's own chat.
				'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/ai/threads/(?P<id>\d+)/messages',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'add_messages' ),
				// Saves only to the signed-in person's own chat.
				'permission_callback' => static fn() => is_user_logged_in() && current_user_can( Capabilities::cap( 'dashboard', 'view' ) ),
			)
		);
	}

	/**
	 * The settings, with the key masked.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_item() {
		$data = AiSettings::for_admin();
		// People who may not see settings only learn whether the assistant is ready.
		if ( ! current_user_can( Capabilities::cap( 'settings', 'view' ) ) ) {
			$data = array_intersect_key( $data, array_flip( self::READY_KEYS ) );
		}
		return self::item_response( $data );
	}

	/**
	 * Save the key and model.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function update_item( WP_REST_Request $request ) {
		$errors = AiSettings::save( (array) $request->get_json_params() + (array) $request->get_body_params() );
		return $errors ? self::invalid( $errors ) : self::item_response( AiSettings::for_admin() );
	}

	/**
	 * Answer a question.
	 *
	 * @param WP_REST_Request $request Request with messages, or run to go on with an answer.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function chat( WP_REST_Request $request ) {
		// Every chat is kept: the question is saved before the AI answers, the answer when done.
		$user   = get_current_user_id();
		$run    = self::str( $request->get_param( 'run' ) );
		$thread = (int) $request->get_param( 'thread' );
		$busy   = self::too_many( $user, '' === $run );
		if ( $busy ) {
			return $busy;
		}
		if ( '' === $run ) {
			$thread = \Bookalia\AI\History::ensure( $thread, $user );
			self::save_question( $thread, $user, (array) $request->get_param( 'messages' ) );
		} elseif ( ! \Bookalia\AI\History::find( $thread, $user ) ) {
			$thread = 0;
		}
		try {
			// One short step per request: the screen asks again with the run id until it is done.
			$step = Assistant::step(
				array(
					'messages' => (array) $request->get_param( 'messages' ),
					'run'      => self::str( $request->get_param( 'run' ) ),
				)
			);
		} catch ( \Throwable $e ) {
			\Bookalia\Options\DebugLog::write(
				'ai',
				'AI assistant failed: ' . $e->getMessage(),
				array( 'at' => basename( $e->getFile() ) . ':' . $e->getLine() )
			);
			return new \WP_Error( 'bookalia_ai_failed', __( 'Something went wrong while answering. Try again. If it keeps happening, check Settings, Debug log.', 'bookalia' ), array( 'status' => 500 ) );
		}
		if ( is_wp_error( $step ) ) {
			// The screen keeps the chat it is in, so Try again stays in the same chat.
			$step->add_data( array_merge( (array) $step->get_error_data(), array( 'thread' => $thread ) ) );
			return $step;
		}

		/**
		 * Filter the assistant's answer before it goes to the admin. Add-ons can add the changes
		 * waiting for a yes.
		 *
		 * @param array           $data    Reply and links.
		 * @param WP_REST_Request $request Request.
		 */
		$data           = apply_filters(
			'bookalia_ai_chat_response',
			array(
				'reply'    => (string) $step['reply'],
				'status'   => (string) $step['status'],
				'run'      => (string) $step['run'],
				'progress' => (string) $step['progress'],
				'links'    => Assistant::links(),
				'cards'    => Assistant::cards(),
			),
			$request
		);
		$data           = (array) $data;
		$data['thread'] = $thread;
		self::save_answer( $thread, $user, (string) ( $step['key'] ?? '' ), $data );
		return self::item_response( $data );
	}

	/**
	 * Limit how often one person can ask, so a stolen login or a stuck screen can not run up
	 * the owner's AI bill. New questions: 30 in 10 minutes. Steps of an answer: 300 in 10 minutes.
	 *
	 * @param int  $user     User id.
	 * @param bool $question A new question (not the next step of an answer).
	 * @return \WP_Error|null
	 */
	private static function too_many( int $user, bool $question ): ?\WP_Error {
		$what = $question ? 'q' : 's';
		/**
		 * How many AI questions (or answer steps) one person can send in 10 minutes.
		 *
		 * @param int    $max  Most allowed.
		 * @param string $what q for new questions, s for answer steps.
		 */
		$max = (int) apply_filters( 'bookalia_ai_rate_limit', $question ? 30 : 300, $what );
		if ( $max <= 0 ) {
			return null;
		}
		// A fixed 10 minute window, so steady use is never locked out for good.
		$key = 'bookalia_ai_rate_' . $what . '_' . $user . '_' . intdiv( time(), 10 * MINUTE_IN_SECONDS );
		$n   = (int) get_transient( $key );
		if ( $n >= $max ) {
			return new \WP_Error( 'bookalia_ai_too_many', __( 'You asked a lot in a short time. Wait a few minutes and try again.', 'bookalia' ), array( 'status' => 429 ) );
		}
		set_transient( $key, $n + 1, 10 * MINUTE_IN_SECONDS );
		return null;
	}

	/**
	 * Save the person's newest question (with the names of files they added). A "Try again"
	 * sends the same question again: it is saved once.
	 *
	 * @param int   $thread   Thread id.
	 * @param int   $user     User id.
	 * @param array $messages Messages from the screen.
	 * @return void
	 */
	private static function save_question( int $thread, int $user, array $messages ): void {
		$last = end( $messages );
		if ( ! $thread || ! is_array( $last ) || 'user' !== ( $last['role'] ?? '' ) ) {
			return;
		}
		$text  = is_scalar( $last['text'] ?? null ) ? (string) $last['text'] : '';
		$saved = \Bookalia\AI\History::messages( $thread, $user );
		$prev  = end( $saved );
		if ( is_array( $prev ) && 'user' === $prev['role'] && trim( (string) $prev['text'] ) === trim( sanitize_textarea_field( $text ) ) ) {
			return;
		}
		\Bookalia\AI\History::add( $thread, $user, 'user', $text, array( 'files' => (array) ( $last['names'] ?? array() ) ) );
	}

	/**
	 * Keep the buttons and change cards of each step of an answer, and save the answer with all
	 * of them when it is done.
	 *
	 * @param int    $thread Thread id.
	 * @param int    $user   User id.
	 * @param string $key    The answer's run id.
	 * @param array  $data   This step's reply, status, links and actions.
	 * @return void
	 */
	private static function save_answer( int $thread, int $user, string $key, array $data ): void {
		if ( ! $thread || '' === $key ) {
			return;
		}
		$name            = 'bookalia_ai_parts_' . sanitize_key( $key );
		$kept            = get_transient( $name );
		$kept            = is_array( $kept ) ? $kept : array(
			'links'   => array(),
			'actions' => array(),
			'cards'   => array(),
		);
		$kept['links']   = array_merge( $kept['links'], (array) ( $data['links'] ?? array() ) );
		$kept['cards']   = array_merge( (array) ( $kept['cards'] ?? array() ), (array) ( $data['cards'] ?? array() ) );
		$kept['actions'] = array_merge( $kept['actions'], (array) ( $data['actions'] ?? array() ) );
		if ( 'working' === ( $data['status'] ?? '' ) ) {
			set_transient( $name, $kept, 10 * MINUTE_IN_SECONDS );
			return;
		}
		delete_transient( $name );
		\Bookalia\AI\History::add( $thread, $user, 'ai', (string) ( $data['reply'] ?? '' ), $kept );
	}

	/**
	 * The person's past chats, newest first.
	 *
	 * @return \WP_REST_Response
	 */
	public function threads() {
		return self::item_response( array( 'items' => \Bookalia\AI\History::threads( get_current_user_id() ) ) );
	}

	/**
	 * One of the person's chats with every message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function thread( WP_REST_Request $request ) {
		$user = get_current_user_id();
		$row  = \Bookalia\AI\History::find( (int) $request['id'], $user );
		if ( ! $row ) {
			return new \WP_Error( 'bookalia_not_found', __( 'We could not find this chat.', 'bookalia' ), array( 'status' => 404 ) );
		}
		return self::item_response(
			array(
				'id'       => (int) $row['id'],
				'title'    => (string) $row['title'],
				'messages' => \Bookalia\AI\History::messages( (int) $row['id'], $user ),
			)
		);
	}

	/**
	 * Add messages the screen made itself (like what was said on a call) to a chat.
	 *
	 * @param WP_REST_Request $request Request with items: role, text, links, actions.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function add_messages( WP_REST_Request $request ) {
		$user   = get_current_user_id();
		$thread = \Bookalia\AI\History::ensure( (int) $request['id'], $user );
		if ( ! $thread ) {
			return new \WP_Error( 'bookalia_not_found', __( 'We could not find this chat.', 'bookalia' ), array( 'status' => 404 ) );
		}
		$added = 0;
		foreach ( array_slice( (array) $request->get_param( 'items' ), 0, 50 ) as $m ) {
			if ( is_array( $m ) && \Bookalia\AI\History::add( $thread, $user, self::str( $m['role'] ?? 'ai' ), self::str( $m['text'] ?? '' ), $m ) ) {
				++$added;
			}
		}
		return self::item_response(
			array(
				'thread' => $thread,
				'added'  => $added,
			)
		);
	}
}
