<?php
/**
 * Google Gemini, with the Gemini API generateContent method.
 *
 * @package Bookalia
 */

namespace Bookalia\AI\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * The model's turn goes back with its parts unchanged, so thought signatures stay with the
 * function calls, as the Gemini API asks.
 */
final class Gemini implements Provider {

	public const URL = 'https://generativelanguage.googleapis.com/v1beta/models/';

	/**
	 * Finish reasons that mean Gemini would not answer.
	 */
	private const BLOCKED = array( 'SAFETY', 'RECITATION', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII' );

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
					// Pictures and PDFs go inline, before the words.
					$parts[] = array(
						'inline_data' => array(
							'mime_type' => (string) $f['mime'],
							'data'      => (string) $f['data'],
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
	 * @param string $key      API key.
	 * @param string $model    Model id.
	 * @param string $system   What the AI is told.
	 * @param array  $messages Messages.
	 * @param array  $tools    Tools.
	 * @return array
	 */
	public function request( string $key, string $model, string $system, array $messages, array $tools ): array {
		$body = array(
			'systemInstruction' => array( 'parts' => array( array( 'text' => $system ) ) ),
			'contents'          => $messages,
			'generationConfig'  => array( 'maxOutputTokens' => 16000 ),
		);
		if ( $tools ) {
			$body['tools'] = array(
				array(
					'functionDeclarations' => array_map(
						static fn( array $t ): array => array(
							'name'                 => (string) $t['name'],
							'description'          => (string) $t['description'],
							'parametersJsonSchema' => $t['input_schema'],
						),
						$tools
					),
				),
			);
		}
		return array(
			'url'     => self::URL . rawurlencode( $model ) . ':generateContent',
			'headers' => array(
				'content-type'   => 'application/json',
				'x-goog-api-key' => $key,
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
		$out       = array(
			'text'    => '',
			'calls'   => array(),
			'refusal' => false,
			'echo'    => array(),
		);
		$candidate = (array) ( $data['candidates'][0] ?? array() );
		if ( ! $candidate ) {
			$out['refusal'] = '' !== (string) ( $data['promptFeedback']['blockReason'] ?? '' );
			return $out;
		}
		$parts = (array) ( $candidate['content']['parts'] ?? array() );
		foreach ( $parts as $i => $part ) {
			if ( isset( $part['functionCall'] ) ) {
				$call = (array) $part['functionCall'];
				// Arguments must stay a JSON object when the turn goes back.
				$parts[ $i ]['functionCall']['args'] = (object) (array) ( $call['args'] ?? array() );
				$out['calls'][]                      = array(
					'id'    => (string) ( $call['id'] ?? '' ),
					'name'  => (string) ( $call['name'] ?? '' ),
					'input' => (array) ( $call['args'] ?? array() ),
				);
			} elseif ( isset( $part['text'] ) && empty( $part['thought'] ) ) {
				$out['text'] .= (string) $part['text'];
			}
		}
		$out['text'] = trim( $out['text'] );
		if ( ! $out['calls'] && '' === $out['text'] && in_array( (string) ( $candidate['finishReason'] ?? '' ), self::BLOCKED, true ) ) {
			$out['refusal'] = true;
		}
		if ( $out['calls'] ) {
			$out['echo'][] = array(
				'role'  => 'model',
				'parts' => $parts,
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
		$parts = array();
		foreach ( $results as $r ) {
			// Gemini takes the result as JSON, not text: take off the <data> tags first.
			$content  = (string) preg_replace( '#^<data>(.*)</data>$#s', '$1', (string) $r['content'] );
			$decoded  = json_decode( $content, true );
			$value    = null === $decoded ? $content : $decoded;
			$response = array(
				'name'     => (string) $r['name'],
				'response' => ! empty( $r['is_error'] ) ? array( 'error' => (string) $r['content'] ) : array( 'result' => $value ),
			);
			if ( '' !== (string) $r['id'] ) {
				$response = array( 'id' => (string) $r['id'] ) + $response;
			}
			$parts[] = array( 'functionResponse' => $response );
		}
		return array(
			array(
				'role'  => 'user',
				'parts' => $parts,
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
		return 401 === $code || 403 === $code || ( 400 === $code && false !== strpos( $body, 'API_KEY_INVALID' ) );
	}
}
