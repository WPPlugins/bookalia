<?php
/**
 * Doubao by ByteDance, with the Ark chat completions API (Volcano Engine in China, BytePlus outside).
 *
 * @package Bookalia
 */

namespace Bookalia\AI\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Ark's Chat API has the OpenAI chat completions shape: the system prompt is the first message,
 * the model's message with its tool_calls goes back unchanged, then one "tool" message per result.
 * The address depends on the region the owner picked, so the driver gets it from Client.
 */
final class Doubao implements Provider {

	/**
	 * Chat completions address of the chosen region.
	 *
	 * @var string
	 */
	private string $url;

	/**
	 * Driver for one region.
	 *
	 * @param string $url Chat completions address.
	 */
	public function __construct( string $url ) {
		$this->url = $url;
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
				$files = 'user' === $m['role'] ? (array) ( $m['files'] ?? array() ) : array();
				if ( ! $files ) {
					return array(
						'role'    => 'user' === $m['role'] ? 'user' : 'assistant',
						'content' => (string) $m['content'],
					);
				}
				$content = array();
				$text    = (string) $m['content'];
				foreach ( $files as $f ) {
					if ( 'application/pdf' === $f['mime'] ) {
						// This API reads pictures only.
						$text .= "\n(A PDF was attached, but this AI cannot read PDFs. Ask for a picture of it.)";
						continue;
					}
					$content[] = array(
						'type'      => 'image_url',
						'image_url' => array( 'url' => 'data:' . $f['mime'] . ';base64,' . $f['data'] ),
					);
				}
				$content[] = array(
					'type' => 'text',
					'text' => $text,
				);
				return array(
					'role'    => 'user',
					'content' => $content,
				);
			},
			$messages
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string $key      API key.
	 * @param string $model    Model id or endpoint id.
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages.
	 * @param array  $tools    Tools.
	 * @return array
	 */
	public function request( string $key, string $model, string $system, array $messages, array $tools ): array {
		$body = array(
			'model'    => $model,
			'messages' => array_merge(
				array(
					array(
						'role'    => 'system',
						'content' => $system,
					),
				),
				$messages
			),
		);
		if ( $tools ) {
			$body['tools'] = array_map(
				static fn( array $t ): array => array(
					'type'     => 'function',
					'function' => array(
						'name'        => (string) $t['name'],
						'description' => (string) $t['description'],
						'parameters'  => $t['input_schema'],
					),
				),
				$tools
			);
		}
		return array(
			'url'     => $this->url,
			'headers' => array(
				'content-type'  => 'application/json',
				'authorization' => 'Bearer ' . $key,
			),
			'body'    => $body,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $data Decoded body.
	 * @return array
	 */
	public function parse( array $data ): array {
		$choice  = (array) ( $data['choices'][0] ?? array() );
		$message = (array) ( $choice['message'] ?? array() );
		$out     = array(
			'text'    => trim( is_string( $message['content'] ?? null ) ? $message['content'] : '' ),
			'calls'   => array(),
			'refusal' => false,
			'echo'    => array(),
		);
		foreach ( (array) ( $message['tool_calls'] ?? array() ) as $call ) {
			$input          = json_decode( (string) ( $call['function']['arguments'] ?? '' ), true );
			$out['calls'][] = array(
				'id'    => (string) ( $call['id'] ?? '' ),
				'name'  => (string) ( $call['function']['name'] ?? '' ),
				'input' => is_array( $input ) ? $input : array(),
			);
		}
		if ( $out['calls'] ) {
			$message['role'] = 'assistant';
			$out['echo'][]   = $message;
		} elseif ( '' === $out['text'] && 'content_filter' === ( $choice['finish_reason'] ?? '' ) ) {
			$out['refusal'] = true;
		}
		return $out;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $results Tool results.
	 * @return array
	 */
	public function results( array $results ): array {
		return array_map(
			static fn( array $r ): array => array(
				'role'         => 'tool',
				'tool_call_id' => (string) $r['id'],
				'content'      => ! empty( $r['is_error'] ) ? 'Error: ' . (string) $r['content'] : (string) $r['content'],
			),
			$results
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param int    $code HTTP status.
	 * @param string $body Raw body.
	 * @return bool
	 */
	public function bad_key( int $code, string $body ): bool {
		return 401 === $code || 403 === $code;
	}
}
