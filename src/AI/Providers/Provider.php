<?php
/**
 * One AI provider: builds its API request and reads its answer.
 *
 * @package Bookalia
 */

namespace Bookalia\AI\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * A driver only turns data into the provider's own shape and back. It never sends anything
 * itself: Bookalia\AI\Client sends the request, runs the tools and loops.
 *
 * Shapes used by every driver:
 * - Messages from Client: list of array( role => user|assistant, content => string ).
 * - Tools: list of array( name, description, input_schema ) where input_schema is a JSON schema.
 * - A parsed answer: array( text => string, calls => list of array( id, name, input ), refusal => bool,
 *   echo => list of messages in the provider's shape to add to the history before the tool results ).
 * - Tool results: list of array( id, name, content => JSON string, is_error => bool ).
 */
interface Provider {

	/**
	 * Messages in the provider's shape.
	 *
	 * @param array $messages Messages from Client.
	 * @return array
	 */
	public function messages( array $messages ): array;

	/**
	 * The HTTP request.
	 *
	 * @param string $key      API key.
	 * @param string $model    Model id.
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages in the provider's shape.
	 * @param array  $tools    Tools.
	 * @return array{url: string, headers: array<string, string>, body: array}
	 */
	public function request( string $key, string $model, string $system, array $messages, array $tools ): array;

	/**
	 * Read a decoded answer.
	 *
	 * @param array $data Decoded JSON body.
	 * @return array{text: string, calls: array, refusal: bool, echo: array}
	 */
	public function parse( array $data ): array;

	/**
	 * Tool results as messages in the provider's shape.
	 *
	 * @param array $results Tool results.
	 * @return array
	 */
	public function results( array $results ): array;

	/**
	 * Whether a failed answer means the key was not accepted.
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Raw body.
	 * @return bool
	 */
	public function bad_key( int $code, string $body ): bool;
}
