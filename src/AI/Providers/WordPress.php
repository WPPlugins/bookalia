<?php
/**
 * WordPress AI: the AI Client that ships in WordPress 7.0 and newer.
 *
 * @package Bookalia
 */

namespace Bookalia\AI\Providers;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the assistant through wp_ai_client_prompt() (wp-includes/ai-client.php), with the AI
 * provider the site owner set up in WordPress under Settings, Connectors. Bookalia keeps no key
 * for it and WordPress picks the model. The core client does not stream: an answer comes back
 * whole, which is what Bookalia\AI\Client expects from every driver.
 *
 * Unlike the other drivers this one also sends: Client::send() hands it the request, because
 * the request goes through WordPress and not through wp_remote_post().
 *
 * Messages are kept as plain arrays in the client's own array shape (Message::toArray() and
 * Message::fromArray() in wp-includes/php-ai-client/src/Messages/DTO/Message.php), so an
 * unfinished answer can wait in a transient between two short requests.
 */
final class WordPress implements Provider {

	/**
	 * Transient that remembers whether WordPress can answer, so pages do not ask it every time.
	 */
	public const CACHE = 'bookalia_ai_wp_ready';

	/**
	 * Whether WordPress can answer, worked out once per request.
	 *
	 * @var bool|null
	 */
	private static ?bool $ready = null;

	/**
	 * Tool calls in each model message of the last answer, to group the results the same way.
	 *
	 * @var int[]
	 */
	private array $groups = array();

	/**
	 * Send every tool result in its own message (providers that take one result per message).
	 *
	 * @var bool
	 */
	private bool $split = false;

	/**
	 * Where WordPress AI stands on this site.
	 *
	 * @param bool $recheck Ask WordPress again when it said no a moment ago (the settings screen).
	 * @return string old (WordPress before 7.0), off (AI turned off), none (no AI provider set up) or ready.
	 */
	public static function status( bool $recheck = false ): string {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return 'old';
		}
		// The WP_AI_SUPPORT constant or the wp_supports_ai filter turns AI off for the whole site.
		if ( function_exists( 'wp_supports_ai' ) && ! wp_supports_ai() ) {
			return 'off';
		}
		return self::available( $recheck ) ? 'ready' : 'none';
	}

	/**
	 * Whether WordPress has an AI provider that can run the assistant.
	 *
	 * WordPress may list the provider's models over the network to answer this, and it keeps that
	 * list only in the object cache. So the answer is kept here: a yes for a day, a no for a few
	 * minutes. A stale yes only costs one friendly error, which clears it.
	 *
	 * @param bool $recheck Ask WordPress again when the kept answer is no.
	 * @return bool
	 */
	public static function available( bool $recheck = false ): bool {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return false;
		}
		if ( null !== self::$ready && ( self::$ready || ! $recheck ) ) {
			return self::$ready;
		}
		$kept = get_transient( self::CACHE );
		if ( 'yes' === $kept || ( 'no' === $kept && ! $recheck ) ) {
			self::$ready = 'yes' === $kept;
			return self::$ready;
		}
		$ready = self::supported();
		// WordPress hands the keys to its AI client on init, so an answer from before the site
		// has loaded is not kept.
		if ( ! did_action( 'wp_loaded' ) ) {
			return $ready;
		}
		self::$ready = $ready;
		set_transient( self::CACHE, $ready ? 'yes' : 'no', $ready ? DAY_IN_SECONDS : 5 * MINUTE_IN_SECONDS );
		return $ready;
	}

	/**
	 * Forget the kept answer, so the next check asks WordPress again.
	 *
	 * @return void
	 */
	public static function forget(): void {
		self::$ready = null;
		delete_transient( self::CACHE );
	}

	/**
	 * The Connectors screen (wp-admin/options-connectors.php, WordPress 7.0), for people who may
	 * open it. Empty for everyone else and on older WordPress.
	 *
	 * @return string
	 */
	public static function connectors_url(): string {
		if ( ! function_exists( 'wp_ai_client_prompt' ) || ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		return admin_url( 'options-connectors.php' );
	}

	/**
	 * What to do before WordPress AI can answer. Empty when it is ready.
	 *
	 * @param string $status Status from status().
	 * @return string
	 */
	public static function help( string $status ): string {
		switch ( $status ) {
			case 'old':
				return __( 'WordPress AI needs WordPress 7.0 or newer. Update WordPress, or pick another AI provider and add its key.', 'bookalia' );
			case 'off':
				return __( 'AI is turned off in WordPress on this site. Ask the person who looks after the site to turn it on.', 'bookalia' );
			case 'none':
				return __( 'No AI provider is set up in WordPress yet. Add one in Settings, Connectors, then come back here.', 'bookalia' );
			default:
				return '';
		}
	}

	/**
	 * For the settings screen.
	 *
	 * @return array{status: string, help: string, url: string}
	 */
	public static function for_admin(): array {
		$status = self::status( true );
		return array(
			'status' => $status,
			'help'   => self::help( $status ),
			'url'    => self::connectors_url(),
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $messages Messages from Client.
	 * @return array
	 */
	public function messages( array $messages ): array {
		return array_map(
			static function ( array $m ): array {
				$parts = array();
				foreach ( 'user' === $m['role'] ? (array) ( $m['files'] ?? array() ) : array() as $f ) {
					// Pictures and PDFs go inline, before the words (File::fromArray() in the client).
					$parts[] = array(
						'file' => array(
							'fileType'   => 'inline',
							'mimeType'   => (string) $f['mime'],
							'base64Data' => (string) $f['data'],
						),
					);
				}
				$parts[] = array( 'text' => (string) $m['content'] );
				return array(
					'role'  => 'user' === $m['role'] ? 'user' : 'model',
					'parts' => $parts,
				);
			},
			$messages
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * There is no address and no key here: send() gives the body to WordPress.
	 *
	 * @param string $key      Not used: WordPress holds the key.
	 * @param string $model    Not used: WordPress picks the model.
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages.
	 * @param array  $tools    Tools.
	 * @return array
	 */
	public function request( string $key, string $model, string $system, array $messages, array $tools ): array {
		unset( $key, $model );
		return array(
			'url'     => '',
			'headers' => array(),
			'body'    => array(
				'system'   => $system,
				'messages' => $messages,
				'tools'    => $tools,
			),
		);
	}

	/**
	 * Ask WordPress for the next answer.
	 *
	 * @param array  $request Request from request().
	 * @param string $label   Name for people, like "WordPress AI".
	 * @param int    $timeout Seconds to wait.
	 * @return array|WP_Error The answer as an array (GenerativeAiResult::toArray()), or a friendly error.
	 */
	public function send( array $request, string $label, int $timeout = 60 ) {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			return new WP_Error( 'bookalia_ai_no_key', self::help( 'old' ), array( 'status' => 422 ) );
		}
		$body = (array) ( $request['body'] ?? array() );
		try {
			$answer = $this->generate( $body, $timeout );
			// Some providers take one tool result per message. They say so before anything is
			// sent, so asking again with the results apart costs nothing.
			if ( is_wp_error( $answer ) && ! $this->split && 'prompt_invalid_argument' === $answer->get_error_code() && self::has_grouped_results( (array) ( $body['messages'] ?? array() ) ) ) {
				$this->split = true;
				$answer      = $this->generate( $body, $timeout );
			}
		} catch ( \Throwable $e ) {
			// WordPress 7.0 turns only exceptions into errors, so anything else is caught here.
			$answer = new WP_Error( 'prompt_builder_error', $e->getMessage(), array( 'status' => 500 ) );
		}
		return is_wp_error( $answer ) ? self::friendly( $answer, $label ) : $answer;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Reads every candidate: some providers give each tool call as its own candidate.
	 *
	 * @param array $data The answer from send().
	 * @return array
	 */
	public function parse( array $data ): array {
		$out          = array(
			'text'    => '',
			'calls'   => array(),
			'refusal' => false,
			'echo'    => array(),
		);
		$this->groups = array();
		$turns        = array();
		$blocked      = false;
		foreach ( (array) ( $data['candidates'] ?? array() ) as $candidate ) {
			$parts = array_values( array_filter( (array) ( $candidate['message']['parts'] ?? array() ), 'is_array' ) );
			$calls = 0;
			foreach ( $parts as $part ) {
				if ( isset( $part['functionCall'] ) ) {
					$call           = (array) $part['functionCall'];
					$out['calls'][] = array(
						'id'    => (string) ( $call['id'] ?? '' ),
						'name'  => (string) ( $call['name'] ?? '' ),
						'input' => (array) ( $call['args'] ?? array() ),
					);
					++$calls;
				} elseif ( isset( $part['text'] ) && 'thought' !== ( $part['channel'] ?? 'content' ) ) {
					$out['text'] .= (string) $part['text'];
				}
			}
			if ( $parts ) {
				$turns[] = array(
					'calls'   => $calls,
					'message' => array(
						'role'  => 'model',
						'parts' => $parts,
					),
				);
			}
			$blocked = $blocked || 'content_filter' === ( $candidate['finishReason'] ?? '' );
		}
		$out['text'] = trim( $out['text'] );
		if ( ! $out['calls'] ) {
			$out['refusal'] = $blocked && '' === $out['text'];
			return $out;
		}
		// The model's turn goes back unchanged, so thought signatures stay with their tool calls.
		foreach ( $turns as $turn ) {
			$out['echo'][] = $turn['message'];
			if ( $turn['calls'] ) {
				$this->groups[] = $turn['calls'];
			}
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * One message of results for each model message that asked, the same grouping the provider
	 * used. Without an answer read before, all results go in one message, as WordPress itself
	 * does (WP_AI_Client_Ability_Function_Resolver::execute_abilities()).
	 *
	 * @param array $results Tool results.
	 * @return array
	 */
	public function results( array $results ): array {
		$parts = array();
		foreach ( $results as $r ) {
			// The result goes as JSON, not text: take off the <data> tags first. What a tool
			// returns stays data for the AI, as the system prompt says.
			$content  = (string) preg_replace( '#^<data>(.*)</data>$#s', '$1', (string) $r['content'] );
			$decoded  = json_decode( $content, true );
			$response = array(
				'name'     => (string) $r['name'],
				'response' => ! empty( $r['is_error'] ) ? array( 'error' => (string) $r['content'] ) : array( 'result' => null === $decoded ? $content : $decoded ),
			);
			if ( '' !== (string) $r['id'] ) {
				$response = array( 'id' => (string) $r['id'] ) + $response;
			}
			$parts[] = array( 'functionResponse' => $response );
		}
		$out = array();
		$at  = 0;
		foreach ( $this->groups as $count ) {
			$group = array_slice( $parts, $at, $count );
			$at   += $count;
			if ( $group ) {
				$out[] = array(
					'role'  => 'user',
					'parts' => $group,
				);
			}
		}
		$rest = array_slice( $parts, $at );
		if ( $rest ) {
			$out[] = array(
				'role'  => 'user',
				'parts' => $rest,
			);
		}
		$this->groups = array();
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Raw body.
	 * @return bool
	 */
	public function bad_key( int $code, string $body ): bool {
		unset( $body );
		return 401 === $code || 403 === $code;
	}

	/**
	 * Build the prompt and ask.
	 *
	 * @param array $body    system, messages, tools.
	 * @param int   $timeout Seconds to wait.
	 * @return array|WP_Error
	 */
	private function generate( array $body, int $timeout ) {
		$messages = (array) ( $body['messages'] ?? array() );
		$builder  = self::builder( (string) ( $body['system'] ?? '' ), $this->split ? self::split_results( $messages ) : $messages, (array) ( $body['tools'] ?? array() ), $timeout );
		// generate_text_result() gives a GenerativeAiResult or a WP_Error (class-wp-ai-client-prompt-builder.php).
		$result = $builder->generate_text_result();
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return (array) $result->toArray();
	}

	/**
	 * The prompt builder with the chat, the system prompt and the tools.
	 *
	 * Every call here is in WP_AI_Client_Prompt_Builder since WordPress 7.0. The first message
	 * and the last one must come from the person (PromptBuilder::validateMessages()).
	 *
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages in the client's array shape.
	 * @param array  $tools    Tools: name, description, input_schema.
	 * @param int    $timeout  Seconds to wait, 0 for the WordPress default.
	 * @return object WP_AI_Client_Prompt_Builder.
	 */
	private static function builder( string $system, array $messages, array $tools, int $timeout = 0 ) {
		$builder = wp_ai_client_prompt( array_map( array( '\WordPress\AiClient\Messages\DTO\Message', 'fromArray' ), array_values( $messages ) ) );
		if ( '' !== $system ) {
			$builder = $builder->using_system_instruction( $system );
		}
		$declarations = array();
		foreach ( $tools as $tool ) {
			$schema         = $tool['input_schema'] ?? null;
			$declarations[] = new \WordPress\AiClient\Tools\DTO\FunctionDeclaration( (string) $tool['name'], (string) $tool['description'], null === $schema ? null : (array) $schema );
		}
		if ( $declarations ) {
			$builder = $builder->using_function_declarations( ...$declarations );
		}
		if ( $timeout > 0 && class_exists( '\WordPress\AiClient\Providers\Http\DTO\RequestOptions' ) ) {
			// The same call WordPress makes for its own default of 30 seconds.
			$builder = $builder->using_request_options(
				\WordPress\AiClient\Providers\Http\DTO\RequestOptions::fromArray(
					array( \WordPress\AiClient\Providers\Http\DTO\RequestOptions::KEY_TIMEOUT => (float) $timeout )
				)
			);
		}
		/**
		 * Models to prefer for the assistant when WordPress AI answers, best first, like
		 * array( 'claude-sonnet-5-5' ). Empty lets WordPress pick. It is a wish, not a rule:
		 * WordPress falls back to any model that can do the job.
		 *
		 * @param string[] $models Model ids.
		 */
		$wanted = array_values( array_filter( array_map( 'strval', (array) apply_filters( 'bookalia_ai_wordpress_models', array() ) ), static fn( string $id ): bool => '' !== trim( $id ) ) );
		if ( $wanted ) {
			$builder = $builder->using_model_preference( ...$wanted );
		}
		return $builder;
	}

	/**
	 * Ask WordPress whether a model can run the assistant: a chat with a system prompt and tools.
	 *
	 * @return bool
	 */
	private static function supported(): bool {
		try {
			$said    = static fn( string $role ): array => array(
				'role'  => $role,
				'parts' => array( array( 'text' => 'Hi' ) ),
			);
			$tool    = array(
				'name'         => 'get_today',
				'description'  => 'Today.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
			);
			$builder = self::builder( 'Check.', array( $said( 'user' ), $said( 'model' ), $said( 'user' ) ), array( $tool ) );
			return true === $builder->is_supported_for_text_generation();
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Whether a message carries more than one tool result.
	 *
	 * @param array $messages Messages.
	 * @return bool
	 */
	private static function has_grouped_results( array $messages ): bool {
		foreach ( $messages as $message ) {
			if ( count( array_filter( (array) ( $message['parts'] ?? array() ), static fn( $part ): bool => isset( $part['functionResponse'] ) ) ) > 1 ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Give every tool result its own message.
	 *
	 * @param array $messages Messages.
	 * @return array
	 */
	private static function split_results( array $messages ): array {
		$out = array();
		foreach ( $messages as $message ) {
			$parts = (array) ( $message['parts'] ?? array() );
			if ( count( array_filter( $parts, static fn( $part ): bool => isset( $part['functionResponse'] ) ) ) < 2 ) {
				$out[] = $message;
				continue;
			}
			foreach ( $parts as $part ) {
				$out[] = array(
					'role'  => (string) $message['role'],
					'parts' => array( $part ),
				);
			}
		}
		return $out;
	}

	/**
	 * Turn an error from WordPress into the words the other providers use.
	 *
	 * The codes and the HTTP status come from WP_AI_Client_Prompt_Builder: prompt_prevented,
	 * prompt_network_error, prompt_client_error, prompt_upstream_server_error,
	 * prompt_token_limit_reached, prompt_invalid_argument and prompt_builder_error.
	 *
	 * @param WP_Error $error Error from WordPress.
	 * @param string   $label Name for people.
	 * @return WP_Error
	 */
	private static function friendly( WP_Error $error, string $label ): WP_Error {
		$code   = (string) $error->get_error_code();
		$info   = $error->get_error_data();
		$status = (int) ( is_array( $info ) ? ( $info['status'] ?? 0 ) : 0 );
		// For the debug log only: Client::send() takes these two out before the error goes on.
		$more = array(
			'core'   => $code,
			'detail' => $error->get_error_message(),
		);
		if ( 'prompt_prevented' === $code ) {
			self::forget();
			return new WP_Error( 'bookalia_ai_no_key', self::help( 'off' ), array( 'status' => 422 ) + $more );
		}
		if ( 'prompt_network_error' === $code ) {
			/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
			return new WP_Error( 'bookalia_ai_down', sprintf( __( 'We could not reach %s. Try again.', 'bookalia' ), $label ), array( 'status' => 502 ) + $more );
		}
		if ( 401 === $status || 403 === $status ) {
			return new WP_Error( 'bookalia_ai_key', __( 'The AI provider set up in WordPress did not accept its key. Check it in Settings, Connectors.', 'bookalia' ), array( 'status' => 422 ) + $more );
		}
		if ( 429 === $status || 503 === $status || 529 === $status ) {
			/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
			return new WP_Error( 'bookalia_ai_busy', sprintf( __( '%s is busy or you reached your limit. Wait a minute and try again.', 'bookalia' ), $label ), array( 'status' => 429 ) + $more );
		}
		if ( 'prompt_token_limit_reached' === $code ) {
			return new WP_Error( 'bookalia_ai_long', __( 'That answer got too long. Try asking for one thing at a time.', 'bookalia' ), array( 'status' => 422 ) + $more );
		}
		// No model fits any more (the provider was taken out, or its key was removed).
		if ( 'prompt_invalid_argument' === $code && ! self::supported() ) {
			self::forget();
			return new WP_Error( 'bookalia_ai_no_key', self::help( 'none' ), array( 'status' => 422 ) + $more );
		}
		/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
		return new WP_Error( 'bookalia_ai_error', sprintf( __( '%s could not answer. Try again.', 'bookalia' ), $label ), array( 'status' => 502 ) + $more );
	}
}
