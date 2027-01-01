<?php
/**
 * OpenAI (ChatGPT models), with the Responses API.
 *
 * @package Bookalia
 */

namespace Bookalia\AI\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Nothing is stored at OpenAI (store false). The output items, with the encrypted reasoning,
 * go back with the tool results, as the Responses API asks.
 */
final class OpenAi implements Provider {

	public const URL = 'https://api.openai.com/v1/responses';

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
				foreach ( $files as $f ) {
					$url       = 'data:' . $f['mime'] . ';base64,' . $f['data'];
					$content[] = 'application/pdf' === $f['mime']
						? array(
							'type'      => 'input_file',
							'filename'  => (string) ( $f['name'] ?? 'file.pdf' ),
							'file_data' => $url,
						)
						: array(
							'type'      => 'input_image',
							'image_url' => $url,
						);
				}
				$content[] = array(
					'type' => 'input_text',
					'text' => (string) $m['content'],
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
	 * @param string $model    Model id.
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages.
	 * @param array  $tools    Tools.
	 * @return array
	 */
	public function request( string $key, string $model, string $system, array $messages, array $tools ): array {
		$body = array(
			'model'             => $model,
			'instructions'      => $system,
			'input'             => $messages,
			'store'             => false,
			'include'           => array( 'reasoning.encrypted_content' ),
			'max_output_tokens' => 16000,
		);
		if ( $tools ) {
			$body['tools'] = array_map(
				static fn( array $t ): array => array(
					'type'        => 'function',
					'name'        => (string) $t['name'],
					'description' => (string) $t['description'],
					'parameters'  => $t['input_schema'],
					'strict'      => false,
				),
				$tools
			);
		}
		return array(
			'url'     => self::URL,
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
		$out     = array(
			'text'    => '',
			'calls'   => array(),
			'refusal' => false,
			'echo'    => array(),
		);
		$refused = false;
		$output  = (array) ( $data['output'] ?? array() );
		foreach ( $output as $item ) {
			$type = (string) ( $item['type'] ?? '' );
			if ( 'message' === $type ) {
				foreach ( (array) ( $item['content'] ?? array() ) as $part ) {
					if ( 'output_text' === ( $part['type'] ?? '' ) ) {
						$out['text'] .= (string) ( $part['text'] ?? '' );
					} elseif ( 'refusal' === ( $part['type'] ?? '' ) ) {
						$refused = true;
					}
				}
			} elseif ( 'function_call' === $type ) {
				$input          = json_decode( (string) ( $item['arguments'] ?? '' ), true );
				$out['calls'][] = array(
					'id'    => (string) ( $item['call_id'] ?? '' ),
					'name'  => (string) ( $item['name'] ?? '' ),
					'input' => is_array( $input ) ? $input : array(),
				);
			}
		}
		$out['text']    = trim( $out['text'] );
		$out['refusal'] = $refused && '' === $out['text'] && ! $out['calls'];
		if ( $out['calls'] ) {
			$out['echo'] = array_values( $output );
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
				'type'    => 'function_call_output',
				'call_id' => (string) $r['id'],
				'output'  => ! empty( $r['is_error'] ) ? 'Error: ' . (string) $r['content'] : (string) $r['content'],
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
