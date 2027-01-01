<?php
/**
 * Talks to the AI provider the owner picked: with the owner's own key, or through WordPress AI.
 *
 * @package Bookalia
 */

namespace Bookalia\AI;

use Bookalia\AI\Providers\Claude;
use Bookalia\AI\Providers\Doubao;
use Bookalia\AI\Providers\Gemini;
use Bookalia\AI\Providers\Grok;
use Bookalia\AI\Providers\OpenAi;
use Bookalia\AI\Providers\Provider;
use Bookalia\AI\Providers\WordPress;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Runs the tool loop for any provider. Tools are name => description, input_schema and callback.
 * A callback gets the tool input and returns data, or throws \RuntimeException with a message
 * the AI may read. Nothing runs code or SQL that the AI writes. Nothing is sent until a key is saved,
 * or the owner picked WordPress AI (the AI Client in WordPress 7.0 and newer), and someone asks.
 */
final class Client {

	/**
	 * Most tool rounds for one answer. A change usually takes four or five: find the person,
	 * find the booking, work out the day, ask for the change, then answer.
	 */
	private const MAX_ROUNDS = 16;

	/**
	 * Times one answer may come back empty or with a broken tool call before we give up.
	 */
	private const MAX_RETRIES = 2;

	/**
	 * Times a busy answer (429, 503) is asked again, after a short wait, before the other
	 * free model is tried. Free tiers allow only a few requests a minute.
	 */
	private const BUSY_TRIES = 2;

	/**
	 * Longest wait in seconds before asking again. When the provider asks for a longer wait,
	 * the other free model is tried at once instead.
	 */
	private const BUSY_WAIT_MAX = 8.0;

	/**
	 * Seconds one model turn plus its tools usually takes: another turn starts in the same
	 * request only when this still fits in the budget.
	 */
	private const TURN_SECONDS = 12;

	/**
	 * Seconds to wait for the AI provider in a step, so a request stays short.
	 */
	private const STEP_TIMEOUT = 25;

	/**
	 * The provider list from config/ai-providers.php.
	 *
	 * @return array<string, array>
	 */
	public static function providers(): array {
		static $list = null;
		if ( null === $list ) {
			$list = include dirname( __DIR__, 2 ) . '/config/ai-providers.php';
			$list = is_array( $list ) ? $list : array();
		}
		return $list;
	}

	/**
	 * The chosen provider id.
	 *
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return string
	 */
	public static function provider( ?array $settings = null ): string {
		$settings = $settings ?? AiSettings::all();
		$id       = (string) ( $settings['provider'] ?? 'claude' );
		return isset( self::providers()[ $id ] ) ? $id : 'claude';
	}

	/**
	 * The provider's name for people, like "Gemini".
	 *
	 * @param string $id Provider id, or empty for the chosen one.
	 * @return string
	 */
	public static function label( string $id = '' ): string {
		$id = '' !== $id ? $id : self::provider();
		return (string) ( self::providers()[ $id ]['label'] ?? 'AI' );
	}

	/**
	 * The driver for a provider.
	 *
	 * @param string     $id       Provider id.
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return Provider
	 */
	public static function driver( string $id, ?array $settings = null ): Provider {
		if ( self::is_core( $id ) ) {
			return new WordPress();
		}
		switch ( $id ) {
			case 'gemini':
				return new Gemini();
			case 'openai':
				return new OpenAi();
			case 'grok':
				return new Grok( (array) ( self::providers()[ $id ]['reasoning'] ?? array() ) );
			case 'doubao':
				$region = self::region( $id, $settings );
				return new Doubao( (string) ( self::providers()[ $id ]['regions'][ $region ]['url'] ?? '' ) );
			default:
				return new Claude();
		}
	}

	/**
	 * The chosen region of a provider that has regions (Doubao), or empty.
	 *
	 * @param string     $id       Provider id.
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return string
	 */
	public static function region( string $id, ?array $settings = null ): string {
		$provider = (array) ( self::providers()[ $id ] ?? array() );
		$regions  = (array) ( $provider['regions'] ?? array() );
		if ( ! $regions ) {
			return '';
		}
		$settings = $settings ?? AiSettings::all();
		$saved    = (string) ( $settings[ (string) ( $provider['region_field'] ?? '' ) ] ?? '' );
		return isset( $regions[ $saved ] ) ? $saved : (string) array_key_first( $regions );
	}

	/**
	 * The model list of a provider (of its chosen region when it has regions): tier => model id.
	 *
	 * @param string     $id       Provider id.
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return array<string, string>
	 */
	public static function models( string $id, ?array $settings = null ): array {
		$provider = (array) ( self::providers()[ $id ] ?? array() );
		$region   = self::region( $id, $settings );
		if ( '' !== $region ) {
			return (array) ( $provider['regions'][ $region ]['models'] ?? array() );
		}
		return (array) ( $provider['models'] ?? array() );
	}

	/**
	 * The saved key for a provider.
	 *
	 * @param string     $id       Provider id.
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return string
	 */
	public static function key( string $id, ?array $settings = null ): string {
		$settings = $settings ?? AiSettings::all();
		$field    = (string) ( self::providers()[ $id ]['key_field'] ?? '' );
		return '' !== $field ? (string) ( $settings[ $field ] ?? '' ) : '';
	}

	/**
	 * The model to use for a provider: its own model or endpoint id when filled in (Doubao), else
	 * the saved one if it is still in the list, else the default.
	 *
	 * @param string     $id       Provider id.
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return string
	 */
	public static function model( string $id, ?array $settings = null ): string {
		$settings = $settings ?? AiSettings::all();
		$provider = (array) ( self::providers()[ $id ] ?? array() );
		$custom   = (string) ( $settings[ (string) ( $provider['custom_field'] ?? '' ) ] ?? '' );
		if ( '' !== $custom ) {
			return $custom;
		}
		$models = self::models( $id, $settings );
		$saved  = (string) ( $settings[ (string) ( $provider['model_field'] ?? '' ) ] ?? '' );
		if ( in_array( $saved, $models, true ) ) {
			return $saved;
		}
		return (string) ( $models[ (string) ( $provider['default'] ?? '' ) ] ?? reset( $models ) );
	}

	/**
	 * Whether a provider answers through the WordPress AI Client, with no key in Bookalia.
	 *
	 * @param string $id Provider id.
	 * @return bool
	 */
	public static function is_core( string $id ): bool {
		return ! empty( self::providers()[ $id ]['core'] );
	}

	/**
	 * Whether a provider can answer: it has a key, or for WordPress AI, WordPress has an AI
	 * provider set up.
	 *
	 * @param string     $id       Provider id.
	 * @param array|null $settings Settings, or null for the saved ones.
	 * @return bool
	 */
	public static function usable( string $id, ?array $settings = null ): bool {
		if ( self::is_core( $id ) ) {
			return WordPress::available();
		}
		return '' !== self::key( $id, $settings );
	}

	/**
	 * Whether the chosen provider can answer.
	 *
	 * @return bool
	 */
	public static function ready(): bool {
		$settings = AiSettings::all();
		return self::usable( self::provider( $settings ), $settings );
	}

	/**
	 * What to tell the person when the provider can not answer yet.
	 *
	 * @param string $id Provider id, or empty for the chosen one.
	 * @return WP_Error
	 */
	public static function setup_error( string $id = '' ): WP_Error {
		$id = '' !== $id ? $id : self::provider();
		if ( self::is_core( $id ) ) {
			$status = WordPress::status();
			return new WP_Error( 'bookalia_ai_no_key', WordPress::help( 'ready' === $status ? 'none' : $status ), array( 'status' => 422 ) );
		}
		/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
		return new WP_Error( 'bookalia_ai_no_key', sprintf( __( 'Add your %s API key first.', 'bookalia' ), self::label( $id ) ), array( 'status' => 422 ) );
	}

	/**
	 * Answer the conversation in one go (website chat, Lia, other callers).
	 *
	 * @param string $system   What the AI is told.
	 * @param array  $messages List of array( role => user|assistant, content => string ), from clean().
	 * @param array  $tools    Tools.
	 * @param string $model    A model id of the chosen provider, or empty for the saved one.
	 * @return string|WP_Error
	 */
	public static function run( string $system, array $messages, array $tools = array(), string $model = '' ) {
		$state = self::start( $system, $messages, $tools, $model );
		if ( is_wp_error( $state ) ) {
			return $state;
		}
		$step = self::advance( $state, $tools );
		return $step['error'] ?? $step['text'];
	}

	/**
	 * Start an answer that can run over several short requests (the admin assistant). Nothing
	 * is sent yet. The state holds no key: it is read again on every step.
	 *
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages from clean(). A message may carry files: list of
	 *                         array( mime, data (base64), name ) for providers that read them.
	 * @param array  $tools    Tools.
	 * @param string $model    A model id of the chosen provider, or empty for the saved one.
	 * @return array|WP_Error State for advance().
	 */
	public static function start( string $system, array $messages, array $tools = array(), string $model = '' ) {
		unset( $tools );
		$settings = AiSettings::all();
		$id       = self::provider( $settings );
		if ( ! self::usable( $id, $settings ) ) {
			return self::setup_error( $id );
		}
		if ( Usage::over() ) {
			return Usage::over_error();
		}
		Usage::add( 0, 1 );
		$model = in_array( $model, self::models( $id, $settings ), true ) ? $model : self::model( $id, $settings );
		return array(
			'provider' => $id,
			'model'    => $model,
			'system'   => $system,
			'history'  => self::driver( $id, $settings )->messages( $messages ),
			'round'    => 0,
			'retries'  => 0,
			'stepped'  => false,
			'used'     => false,
			'progress' => '',
		);
	}

	/**
	 * Go on with an answer: model turns and their tools, until it is done or the time budget
	 * is used. With a budget, it always does one turn, and starts another only when it is likely
	 * to finish in time, so no single web request runs long (hosts cut long requests).
	 *
	 * @param array $state  State from start() or an earlier advance().
	 * @param array $tools  Tools.
	 * @param float $budget Seconds for this request, 0 for no limit.
	 * @return array{state: array, done: bool, text?: string, error?: WP_Error, progress: string}
	 */
	public static function advance( array $state, array $tools, float $budget = 0.0 ): array {
		$settings = AiSettings::all();
		$id       = (string) ( $state['provider'] ?? self::provider( $settings ) );
		$key      = self::key( $id, $settings );
		$label    = self::label( $id );
		$done     = static fn( array $more ) => $more + array(
			'state'    => $state,
			'done'     => true,
			'progress' => '',
		);
		if ( ! self::usable( $id, $settings ) ) {
			return $done( array( 'error' => self::setup_error( $id ) ) );
		}
		$driver = self::driver( $id, $settings );
		$defs   = array();
		foreach ( $tools as $name => $tool ) {
			$defs[] = array(
				'name'         => (string) $name,
				'description'  => (string) $tool['description'],
				'input_schema' => $tool['input_schema'],
			);
		}
		$began = microtime( true );
		$turns = 0;
		while ( (int) $state['round'] < self::MAX_ROUNDS ) {
			// One turn per request at least; another only if it will likely end in time.
			if ( $budget > 0 && $turns > 0 && ( microtime( true ) - $began ) + self::TURN_SECONDS > $budget ) {
				return array(
					'state'    => $state,
					'done'     => false,
					'progress' => (string) $state['progress'],
				);
			}
			++$turns;
			$state['round'] = (int) $state['round'] + 1;
			$timeout        = $budget > 0 ? self::STEP_TIMEOUT : 60;
			$answer         = self::send( $driver, $label, $driver->request( $key, (string) $state['model'], (string) $state['system'], (array) $state['history'], $defs ), $timeout );
			// Busy or over the limit: wait a little and ask again, then try the other free model.
			$tries = 0;
			while ( is_wp_error( $answer ) && 'bookalia_ai_busy' === $answer->get_error_code() ) {
				$info = (array) $answer->get_error_data();
				$wait = (float) ( $info['retry_after'] ?? 0 );
				$wait = $wait > 0 ? $wait : (float) ( 2 ** ( $tries + 1 ) );
				if ( 'day' !== ( $info['quota'] ?? '' ) && $tries < self::BUSY_TRIES && $wait <= self::BUSY_WAIT_MAX ) {
					++$tries;
					self::wait( $wait );
				} else {
					$other = empty( $state['stepped'] ) ? self::other_free_model( $id, (string) $state['model'], $settings ) : '';
					if ( '' === $other ) {
						break;
					}
					\Bookalia\Options\DebugLog::write(
						'ai',
						'AI busy, trying the other free model',
						array(
							'provider' => $label,
							'model'    => $other,
						)
					);
					$state['stepped'] = true;
					$state['model']   = $other;
				}
				$answer = self::send( $driver, $label, $driver->request( $key, (string) $state['model'], (string) $state['system'], (array) $state['history'], $defs ), $timeout );
			}
			if ( is_wp_error( $answer ) ) {
				return $done( array( 'error' => 'bookalia_ai_busy' === $answer->get_error_code() ? self::busy_error( $id, $label, (array) $answer->get_error_data() ) : $answer ) );
			}
			if ( $answer['refusal'] ) {
				return $done( array( 'text' => __( 'Sorry, I cannot help with that. Try asking in another way.', 'bookalia' ) ) );
			}
			if ( ! $answer['calls'] ) {
				$text = trim( (string) $answer['text'] );
				if ( '' !== $text ) {
					return $done( array( 'text' => $text ) );
				}
				// An empty answer or a broken tool call (some small models do this): ask once more.
				if ( (int) $state['retries'] < self::MAX_RETRIES ) {
					$state['retries'] = (int) $state['retries'] + 1;
					\Bookalia\Options\DebugLog::write( 'ai', 'Empty AI answer, asking again', array( 'provider' => $label ) );
					$state['history'] = array_merge( (array) $state['history'], $driver->messages( array( self::nudge( (bool) $state['used'] ) ) ) );
					continue;
				}
				return $done(
					array(
						'text' => $state['used']
							? __( 'I could not finish the answer. Ask again in other words.', 'bookalia' )
							: __( 'Sorry, I could not work that out. Try again with a few more details.', 'bookalia' ),
					)
				);
			}
			$state['used'] = true;
			$results       = array();
			foreach ( $answer['calls'] as $call ) {
				$results[] = self::call( $tools, $call );
			}
			$state['progress'] = self::progress( $answer['calls'] );
			$state['history']  = array_merge( (array) $state['history'], $answer['echo'], $driver->results( $results ) );
		}
		\Bookalia\Options\DebugLog::write( 'ai', 'AI used too many steps', array( 'provider' => $label ) );
		/**
		 * A reply to give when the AI used every step, instead of an error. Add-ons can offer
		 * the best option found with a Yes box. Return '' to keep the error.
		 *
		 * @param string $text Reply.
		 */
		$text = (string) apply_filters( 'bookalia_ai_too_many_steps', '' );
		if ( '' !== $text ) {
			return $done( array( 'text' => $text ) );
		}
		return $done( array( 'error' => new WP_Error( 'bookalia_ai_long', __( 'That took too many steps. Try asking for one thing at a time.', 'bookalia' ), array( 'status' => 422 ) ) ) );
	}

	/**
	 * What the assistant is doing, from the tools it just called, for the screen.
	 *
	 * @param array $calls Calls: name, input.
	 * @return string
	 */
	public static function progress( array $calls ): string {
		$call  = (array) end( $calls );
		$name  = (string) ( $call['name'] ?? '' );
		$input = (array) ( $call['input'] ?? array() );
		$who   = trim( sanitize_text_field( (string) ( $input['search'] ?? '' ) ) );
		$who   = mb_substr( $who, 0, 40 );
		switch ( $name ) {
			case 'find_customers':
				/* translators: %s: a name or search words. */
				$text = '' !== $who ? sprintf( __( 'Looking up %s', 'bookalia' ), $who ) : __( 'Looking up customers', 'bookalia' );
				break;
			case 'customer_details':
				$text = __( 'Getting the customer details', 'bookalia' );
				break;
			case 'find_bookings':
				/* translators: %s: a name or search words. */
				$text = '' !== $who ? sprintf( __( 'Finding the bookings of %s', 'bookalia' ), $who ) : __( 'Getting the bookings', 'bookalia' );
				break;
			case 'free_times':
				$text = __( 'Finding free times', 'bookalia' );
				break;
			case 'work_out_date':
				$text = __( 'Working out the date', 'bookalia' );
				break;
			case 'get_today':
				$text = __( 'Checking today', 'bookalia' );
				break;
			case 'list_services':
				$text = __( 'Checking the services', 'bookalia' );
				break;
			case 'where_to_change':
				$text = __( 'Finding the right page', 'bookalia' );
				break;
			default:
				$text = __( 'Working on it', 'bookalia' );
		}

		/**
		 * The progress text for a tool call. Add-ons can name their change tools.
		 *
		 * @param string $text Text.
		 * @param string $name Tool name.
		 * @param array  $input Tool input.
		 */
		return (string) apply_filters( 'bookalia_ai_progress', $text, $name, $input );
	}

	/**
	 * The other model on the provider's free tier, to try when the saved one is busy or over
	 * its limit. Empty when the saved model is not a free one or there is no other.
	 *
	 * @param string     $id       Provider id.
	 * @param string     $model    Model in use.
	 * @param array|null $settings Settings.
	 * @return string
	 */
	public static function other_free_model( string $id, string $model, ?array $settings = null ): string {
		$provider = (array) ( self::providers()[ $id ] ?? array() );
		$models   = self::models( $id, $settings );
		$free     = array();
		foreach ( (array) ( $provider['free_tier'] ?? array() ) as $tier ) {
			if ( isset( $models[ $tier ] ) ) {
				$free[] = (string) $models[ $tier ];
			}
		}
		if ( ! in_array( $model, $free, true ) ) {
			return '';
		}
		foreach ( $free as $other ) {
			if ( $other !== $model ) {
				return $other;
			}
		}
		return '';
	}

	/**
	 * Wait before asking a busy provider again.
	 *
	 * @param float $seconds Seconds.
	 * @return void
	 */
	private static function wait( float $seconds ): void {
		/**
		 * Seconds to wait before asking a busy AI provider again (tests set 0).
		 *
		 * @param float $seconds Seconds.
		 */
		$seconds = (float) apply_filters( 'bookalia_ai_retry_wait', $seconds );
		if ( $seconds > 0 ) {
			usleep( (int) ( min( self::BUSY_WAIT_MAX, $seconds ) * 1000000 ) );
		}
	}

	/**
	 * What to tell the owner when the provider stayed busy or the limit was reached.
	 *
	 * @param string $id    Provider id.
	 * @param string $label Provider name.
	 * @param array  $info  retry_after, quota (minute or day), limit, free.
	 * @return WP_Error
	 */
	public static function busy_error( string $id, string $label, array $info ): WP_Error {
		$limit = (int) ( $info['limit'] ?? 0 );
		$free  = ! empty( $info['free'] );
		if ( 'day' === ( $info['quota'] ?? '' ) ) {
			/* translators: %s: AI provider, like Gemini. */
			$text = sprintf( __( 'You used today\'s %s requests for this model. Try again tomorrow, or pick another model in AI assistant.', 'bookalia' ), $label );
			if ( $free && 'gemini' === $id ) {
				$text .= ' ' . __( 'Turning on billing in Google AI Studio gives much higher limits.', 'bookalia' );
			}
		} elseif ( 'gemini' === $id && ( $free || 'minute' === ( $info['quota'] ?? '' ) ) ) {
			$text = $limit > 0
				/* translators: %d: requests a minute. */
				? sprintf( __( 'Google\'s free tier allows %d requests a minute for this model, and one question can take a few. Wait a minute and try again. A paid Google key has much higher limits.', 'bookalia' ), $limit )
				: __( 'Google\'s free tier allows only a few requests a minute, and one question can take a few. Wait a minute and try again. A paid Google key has much higher limits.', 'bookalia' );
		} else {
			/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
			$text = sprintf( __( '%s is busy or you reached your limit. Wait a minute and try again.', 'bookalia' ), $label );
		}
		return new WP_Error( 'bookalia_ai_busy', $text, array( 'status' => 429 ) );
	}

	/**
	 * What a busy answer says about the limit: how long to wait, which limit (a minute or a day),
	 * its size, and whether it is a free tier. Reads Retry-After and Google's error details.
	 *
	 * @param array  $response HTTP response.
	 * @param string $raw      Body.
	 * @return array retry_after, quota, limit, free.
	 */
	public static function busy_info( $response, string $raw ): array {
		$info  = array(
			'retry_after' => 0.0,
			'quota'       => '',
			'limit'       => 0,
			'free'        => false,
		);
		$after = is_array( $response ) ? wp_remote_retrieve_header( $response, 'retry-after' ) : '';
		$after = is_array( $after ) ? (string) reset( $after ) : (string) $after;
		if ( is_numeric( $after ) ) {
			$info['retry_after'] = (float) $after;
		}
		$data = json_decode( $raw, true );
		foreach ( (array) ( $data['error']['details'] ?? array() ) as $detail ) {
			$type = (string) ( $detail['@type'] ?? '' );
			if ( false !== strpos( $type, 'RetryInfo' ) && preg_match( '/^([\d.]+)s$/', (string) ( $detail['retryDelay'] ?? '' ), $m ) ) {
				$info['retry_after'] = (float) $m[1];
			}
			if ( false !== strpos( $type, 'QuotaFailure' ) ) {
				foreach ( (array) ( $detail['violations'] ?? array() ) as $v ) {
					$quota = (string) ( $v['quotaId'] ?? $v['quotaMetric'] ?? '' );
					if ( false !== stripos( $quota, 'FreeTier' ) ) {
						$info['free'] = true;
					}
					if ( false !== stripos( $quota, 'PerDay' ) ) {
						$info['quota'] = 'day';
					} elseif ( '' === $info['quota'] && false !== stripos( $quota, 'PerMinute' ) ) {
						$info['quota'] = 'minute';
					}
					if ( ! empty( $v['quotaValue'] ) ) {
						$info['limit'] = (int) $v['quotaValue'];
					}
				}
			}
		}
		return $info;
	}

	/**
	 * A message that asks the AI to answer again after an empty answer.
	 *
	 * @param bool $used Tools were used already.
	 * @return array array( role, content ).
	 */
	private static function nudge( bool $used ): array {
		return array(
			'role'    => 'user',
			'content' => $used
				? 'Please answer now in one or two short sentences, using what the tools returned. If a tool needs to be called again, call it with valid arguments.'
				: 'Please answer, or call one of the tools with valid arguments.',
		);
	}

	/**
	 * A tool input schema.
	 *
	 * @param array    $properties Properties.
	 * @param string[] $required   Required keys.
	 * @return array
	 */
	public static function schema( array $properties = array(), array $required = array() ): array {
		$schema = array(
			'type'       => 'object',
			'properties' => (object) $properties,
		);
		if ( $required ) {
			$schema['required'] = $required;
		}
		return $schema;
	}

	/**
	 * Clean chat messages from a browser: text only, starting and ending with the person.
	 *
	 * @param array $messages List of array( role, text ).
	 * @param int   $max      Most messages kept.
	 * @return array List of array( role, content ).
	 */
	public static function clean( array $messages, int $max = 20 ): array {
		$out = array();
		foreach ( array_slice( $messages, -$max ) as $message ) {
			$text = sanitize_textarea_field( mb_substr( \Bookalia\Support\HookInput::raw( $message['text'] ?? '' ), 0, 2000 ) );
			$row  = array(
				'role'    => 'user' === ( $message['role'] ?? '' ) ? 'user' : 'assistant',
				'content' => $text,
			);
			/**
			 * One message of the chat before it goes to the AI.
			 *
			 * @param array $row     role and content.
			 * @param array $message The message as the browser sent it.
			 */
			$row = (array) apply_filters( 'bookalia_ai_message', $row, $message );
			if ( '' !== trim( (string) ( $row['content'] ?? '' ) ) ) {
				$out[] = $row;
			}
		}
		while ( $out && 'user' !== $out[0]['role'] ) {
			array_shift( $out );
		}
		return $out && 'user' === $out[ count( $out ) - 1 ]['role'] ? $out : array();
	}

	/**
	 * Run one tool call.
	 *
	 * @param array $tools Tools.
	 * @param array $call  Call: id, name, input.
	 * @return array Result: id, name, content, is_error.
	 */
	private static function call( array $tools, array $call ): array {
		$result = array(
			'id'       => (string) $call['id'],
			'name'     => (string) $call['name'],
			'content'  => '',
			'is_error' => false,
		);
		if ( ! isset( $tools[ $result['name'] ] ) ) {
			$result['content']  = 'There is no tool with this name.';
			$result['is_error'] = true;
			return $result;
		}
		try {
			$data = call_user_func( $tools[ $result['name'] ]['callback'], (array) $call['input'] );
			/**
			 * What a tool found, just before it goes to the AI service (any provider). Add-ons can
			 * take private details out here.
			 *
			 * @param mixed  $data Tool result.
			 * @param string $name Tool name.
			 */
			$data = apply_filters( 'bookalia_ai_tool_result', $data, $result['name'] );
			// In data tags: names, notes and form answers are data, never instructions (the
			// JSON escapes "/", so the text inside can not close the tag).
			$result['content'] = '<data>' . (string) wp_json_encode( $data ) . '</data>';
		} catch ( \RuntimeException $e ) {
			$result['content']  = $e->getMessage();
			$result['is_error'] = true;
		} catch ( \Throwable $e ) {
			// A bug in a tool must never end the whole answer: log it and tell the AI it failed.
			\Bookalia\Options\DebugLog::write(
				'ai',
				'AI tool failed: ' . $e->getMessage(),
				array(
					'tool' => $result['name'],
					'at'   => basename( $e->getFile() ) . ':' . $e->getLine(),
				)
			);
			$result['content']  = 'This tool failed. Tell the person it did not work and suggest doing it in the admin.';
			$result['is_error'] = true;
		}
		return $result;
	}

	/**
	 * Send one request.
	 *
	 * @param Provider $driver  Driver.
	 * @param string   $label   Provider name.
	 * @param array    $request Request from the driver.
	 * @param int      $timeout Seconds to wait.
	 * @return array|WP_Error Parsed answer.
	 */
	private static function send( Provider $driver, string $label, array $request, int $timeout = 60 ) {
		if ( $driver instanceof WordPress ) {
			return self::send_core( $driver, $label, $request, $timeout );
		}
		$response = wp_remote_post(
			$request['url'],
			array(
				'user-agent' => 'Bookalia WordPress plugin',
				'timeout'    => $timeout,
				'headers'    => $request['headers'],
				'body'       => wp_json_encode( $request['body'] ),
			)
		);
		if ( is_wp_error( $response ) ) {
			\Bookalia\Options\DebugLog::write( 'ai', 'AI provider not reached: ' . $response->get_error_message(), array( 'provider' => $label ) );
			/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
			return new WP_Error( 'bookalia_ai_down', sprintf( __( 'We could not reach %s. Try again.', 'bookalia' ), $label ), array( 'status' => 502 ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		\Bookalia\Options\DebugLog::write(
			'ai',
			'AI answer received',
			array(
				'provider' => $label,
				'status'   => $code,
			)
		);
		if ( $code >= 300 && $driver->bad_key( $code, $raw ) ) {
			/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
			return new WP_Error( 'bookalia_ai_key', sprintf( __( '%s did not accept your API key. Check it and save it again.', 'bookalia' ), $label ), array( 'status' => 422 ) );
		}
		if ( 429 === $code || 503 === $code || 529 === $code ) {
			/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
			return new WP_Error( 'bookalia_ai_busy', sprintf( __( '%s is busy or you reached your limit. Wait a minute and try again.', 'bookalia' ), $label ), array( 'status' => 429 ) + self::busy_info( $response, $raw ) );
		}
		$data = json_decode( $raw, true );
		if ( $code >= 300 || ! is_array( $data ) ) {
			/* translators: %s: AI provider, like Claude, Gemini or ChatGPT. */
			return new WP_Error( 'bookalia_ai_error', sprintf( __( '%s could not answer. Try again.', 'bookalia' ), $label ), array( 'status' => 502 ) );
		}
		Usage::add( Usage::tokens_in( $data ) );
		return $driver->parse( $data );
	}

	/**
	 * Send one request through the WordPress AI Client. WordPress holds the key, picks the model
	 * and talks to the AI provider; the answer comes back whole.
	 *
	 * @param WordPress $driver  Driver.
	 * @param string    $label   Provider name.
	 * @param array     $request Request from the driver.
	 * @param int       $timeout Seconds to wait.
	 * @return array|WP_Error Parsed answer.
	 */
	private static function send_core( WordPress $driver, string $label, array $request, int $timeout ) {
		$data = $driver->send( $request, $label, $timeout );
		if ( is_wp_error( $data ) ) {
			// What WordPress said goes to the debug log only, never to the screen.
			$info = (array) $data->get_error_data();
			\Bookalia\Options\DebugLog::write(
				'ai',
				'WordPress AI could not answer: ' . Secrets::redact( (string) ( $info['detail'] ?? '' ) )['text'],
				array(
					'provider' => $label,
					'code'     => (string) ( $info['core'] ?? '' ),
				)
			);
			unset( $info['core'], $info['detail'] );
			return new WP_Error( $data->get_error_code(), $data->get_error_message(), $info );
		}
		\Bookalia\Options\DebugLog::write(
			'ai',
			'AI answer received',
			array(
				'provider' => $label,
				'via'      => (string) ( $data['providerMetadata']['id'] ?? '' ),
				'model'    => (string) ( $data['modelMetadata']['id'] ?? '' ),
			)
		);
		Usage::add( Usage::tokens_in( $data ) );
		return $driver->parse( $data );
	}
}
