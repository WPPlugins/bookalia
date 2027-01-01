<?php
/**
 * Keeps API keys and passwords out of the assistant chat.
 *
 * @package Bookalia
 */

namespace Bookalia\AI;

defined( 'ABSPATH' ) || exit;

/**
 * The chat is sent to the AI provider, so a key pasted in it would leave the site. Keys that look
 * like keys are taken out of every message before it is sent, and the assistant answers a message
 * with a key itself, pointing to the right settings field.
 */
final class Secrets {

	/**
	 * Patterns of keys, secrets and tokens from the services Bookalia connects to.
	 */
	private const PATTERNS = array(
		'stripe'   => '/\b(?:sk|rk|pk)_(?:live|test)_[A-Za-z0-9]{8,}\b/',
		'stripe_w' => '/\bwhsec_[A-Za-z0-9]{8,}\b/',
		'claude'   => '/\bsk-ant-[A-Za-z0-9_\-]{8,}/',
		'openai'   => '/\bsk-(?:proj-)?[A-Za-z0-9_\-]{20,}/',
		'google'   => '/\bAIza[0-9A-Za-z_\-]{30,}/',
		'google_s' => '/\bGOCSPX-[0-9A-Za-z_\-]{10,}/',
		'slack'    => '/\bxox[abpr]-[0-9A-Za-z\-]{10,}/',
		'meta'     => '/\bEAA[A-Za-z0-9]{30,}/',
		'github'   => '/\bgh[pousr]_[A-Za-z0-9]{20,}/',
		'jwt'      => '/\beyJ[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}\.[A-Za-z0-9_\-]{10,}/',
		// "password: x", "secret = x", "api key x": the value after the word.
		'labelled' => '/\b(?:password|passwd|pass|secret|api[ _-]?key|token|client[ _-]?secret|auth[ _-]?token)\s*(?:is|:|=)\s*(?=\S*[0-9])(?=\S*[A-Za-z])\S{8,}/i',
	);

	/**
	 * Words that replace a removed key.
	 */
	public const MASK = '[key removed]';

	/**
	 * Take keys out of a text.
	 *
	 * @param string $text Text.
	 * @return array{text: string, found: string[]} Clean text and which kinds of keys were found.
	 */
	public static function redact( string $text ): array {
		$found = array();
		foreach ( self::PATTERNS as $kind => $pattern ) {
			$text = (string) preg_replace_callback(
				$pattern,
				static function () use ( $kind, &$found ): string {
					$found[] = $kind;
					return self::MASK;
				},
				$text
			);
		}
		return array(
			'text'  => $text,
			'found' => array_values( array_unique( $found ) ),
		);
	}


	/**
	 * Take keys out of every message in a chat.
	 *
	 * @param array $history Messages with role and content.
	 * @return array{history: array, found: string[], last: bool} Clean messages, kinds found, and
	 *               whether the last message had one.
	 */
	public static function clean_history( array $history ): array {
		$found = array();
		$last  = false;
		$end   = count( $history ) - 1;
		foreach ( $history as $i => $m ) {
			if ( ! isset( $m['content'] ) || ! is_string( $m['content'] ) ) {
				continue;
			}
			$clean = self::redact( $m['content'] );
			if ( $clean['found'] ) {
				$history[ $i ]['content'] = $clean['text'];
				$found                    = array_merge( $found, $clean['found'] );
				if ( $i === $end ) {
					$last = true;
				}
			}
		}
		return array(
			'history' => $history,
			'found'   => array_values( array_unique( $found ) ),
			'last'    => $last,
		);
	}

	/**
	 * The answer when someone pastes a key: never sent to the AI.
	 *
	 * @param string[] $found Kinds of keys found.
	 * @return string
	 */
	public static function warning( array $found ): string {
		if ( in_array( 'stripe', $found, true ) || in_array( 'stripe_w', $found, true ) ) {
			Assistant::add_link( __( 'Open the Stripe key fields', 'bookalia' ), admin_url( 'admin.php?page=bookalia' ) . '#/settings?s=stripe&focus=stripe_secret' );
		} elseif ( array_intersect( array( 'claude', 'openai', 'google' ), $found ) ) {
			Assistant::add_link( __( 'Open the AI key field', 'bookalia' ), admin_url( 'admin.php?page=bookalia' ) . '#/assistant' );
		}
		return __( 'That looks like a key or password, so I did not send it to the AI. Please paste it straight into its settings field instead. Chat messages can go to the AI provider, settings fields stay on your site.', 'bookalia' );
	}
}
