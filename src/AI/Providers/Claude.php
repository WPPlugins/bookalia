<?php
/**
 * Claude by Anthropic, with the Messages API.
 *
 * @package Bookalia
 */

namespace Bookalia\AI\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * Answer blocks go back to Claude unchanged, as the Messages API asks.
 */
final class Claude implements Provider {

	public const URL = 'https://api.anthropic.com/v1/messages';

	private const API_VERSION = '2023-06-01';

	/**
	 * Refused requests move to another model. Haiku does not take this.
	 */
	private const FALLBACK_BETA = 'server-side-fallback-2026-07-01';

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
				// Pictures as image blocks and PDFs as document blocks, then the words.
				$content = array();
				foreach ( $files as $f ) {
					$content[] = array(
						'type'   => 'application/pdf' === $f['mime'] ? 'document' : 'image',
						'source' => array(
							'type'       => 'base64',
							'media_type' => (string) $f['mime'],
							'data'       => (string) $f['data'],
						),
					);
				}
				$content[] = array(
					'type' => 'text',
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
		$headers = array(
			'content-type'      => 'application/json',
			'x-api-key'         => $key,
			'anthropic-version' => self::API_VERSION,
		);
		$body    = array(
			'model'         => $model,
			'max_tokens'    => 16000,
			'system'        => $system,
			'output_config' => array( 'effort' => 'low' ),
		);
		if ( $tools ) {
			$body['tools'] = array_map(
				static fn( array $t ): array => array(
					'name'         => (string) $t['name'],
					'description'  => (string) $t['description'],
					'input_schema' => $t['input_schema'],
				),
				$tools
			);
		}
		$body['messages'] = $messages;
		if ( 'claude-haiku-5-5' !== $model ) {
			$headers['anthropic-beta'] = self::FALLBACK_BETA;
			$body['fallbacks']         = 'default';
		}
		return array(
			'url'     => self::URL,
			'headers' => $headers,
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
		$stop    = (string) ( $data['stop_reason'] ?? '' );
		$content = (array) ( $data['content'] ?? array() );
		$out     = array(
			'text'    => '',
			'calls'   => array(),
			'refusal' => 'refusal' === $stop,
			'echo'    => array(),
		);
		foreach ( $content as $i => $block ) {
			$type = (string) ( $block['type'] ?? '' );
			if ( 'text' === $type ) {
				$out['text'] .= (string) ( $block['text'] ?? '' );
			} elseif ( 'tool_use' === $type && 'tool_use' === $stop ) {
				// An empty tool input must stay a JSON object when it goes back.
				$content[ $i ]['input'] = (object) (array) ( $block['input'] ?? array() );
				$out['calls'][]         = array(
					'id'    => (string) ( $block['id'] ?? '' ),
					'name'  => (string) ( $block['name'] ?? '' ),
					'input' => (array) ( $block['input'] ?? array() ),
				);
			}
		}
		$out['text'] = trim( $out['text'] );
		if ( $out['calls'] ) {
			$out['echo'][] = array(
				'role'    => 'assistant',
				'content' => $content,
			);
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
		$blocks = array();
		foreach ( $results as $r ) {
			$block = array(
				'type'        => 'tool_result',
				'tool_use_id' => (string) $r['id'],
				'content'     => (string) $r['content'],
			);
			if ( ! empty( $r['is_error'] ) ) {
				$block['is_error'] = true;
			}
			$blocks[] = $block;
		}
		return array(
			array(
				'role'    => 'user',
				'content' => $blocks,
			),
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
