<?php
/**
 * Grok by xAI, with the xAI Responses API.
 *
 * @package Bookalia
 */

namespace Bookalia\AI\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * The xAI Responses API has the same shape as OpenAI's (xAI calls its Chat Completions API legacy),
 * so this driver uses the OpenAI driver for the message, tool call and result shapes, and only
 * changes the address, sets the thinking effort and leaves out PDFs: xAI reads a file only from a
 * public link or an uploaded file id, never sent inline. Pictures are sent inline, as xAI allows.
 *
 * Checked 2026-12-01: docs.grok.com/developers/tools/function-calling,
 * /developers/model-capabilities/text/reasoning and /developers/model-capabilities/images/understanding.
 */
final class Grok implements Provider {

	public const URL = 'https://api.x.ai/v1/responses';

	/**
	 * Thinking effort per model id (low, medium, high or xhigh). Models not listed use xAI's default.
	 *
	 * @var array<string, string>
	 */
	private array $efforts;

	/**
	 * The OpenAI driver, for the shared Responses API shapes.
	 *
	 * @var OpenAi
	 */
	private OpenAi $responses;

	/**
	 * Driver.
	 *
	 * @param array<string, string> $efforts Thinking effort per model id, from config/ai-providers.php.
	 */
	public function __construct( array $efforts = array() ) {
		$this->efforts   = $efforts;
		$this->responses = new OpenAi();
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $messages Messages from Client.
	 * @return array
	 */
	public function messages( array $messages ): array {
		foreach ( $messages as $i => $m ) {
			$files = (array) ( $m['files'] ?? array() );
			if ( ! $files ) {
				continue;
			}
			$keep = array_values( array_filter( $files, static fn( $f ): bool => 'application/pdf' !== ( $f['mime'] ?? '' ) ) );
			if ( count( $keep ) < count( $files ) ) {
				$m['content'] = trim( (string) $m['content'] . "\n(A PDF was attached, but it cannot be read with this AI provider. Ask for the details in words.)" );
			}
			$m['files']     = $keep;
			$messages[ $i ] = $m;
		}
		return $this->responses->messages( $messages );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key      API key.
	 * @param string $model    Model id.
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages.
	 * @param array  $tools    Tools.
	 * @return array
	 */
	public function request( string $key, string $model, string $system, array $messages, array $tools ): array {
		$request        = $this->responses->request( $key, $model, $system, $messages, $tools );
		$request['url'] = self::URL;
		$effort         = (string) ( $this->efforts[ $model ] ?? '' );
		if ( '' !== $effort ) {
			$request['body']['reasoning'] = array( 'effort' => $effort );
		}
		return $request;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $data Decoded body.
	 * @return array
	 */
	public function parse( array $data ): array {
		return $this->responses->parse( $data );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $results Tool results.
	 * @return array
	 */
	public function results( array $results ): array {
		return $this->responses->results( $results );
	}

	/**
	 * {@inheritDoc}
	 *
	 * A wrong key gets 400 from xAI as well as 401 (docs.grok.com/developers/debugging), so a 400
	 * that talks about the key is a key problem too.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Raw body.
	 * @return bool
	 */
	public function bad_key( int $code, string $body ): bool {
		return 401 === $code || 403 === $code || ( 400 === $code && 1 === preg_match( '/api[ _-]?key/i', $body ) );
	}
}
