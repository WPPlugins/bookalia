<?php
/**
 * How much the owner's AI key was used this month, and the owner's own monthly limit.
 *
 * Counted on this site only: tokens come from each AI answer, so the number is close to what
 * the AI company bills, but their own bill is the real number.
 *
 * @package Bookalia
 */

declare(strict_types=1);

namespace Bookalia\AI;

defined( 'ABSPATH' ) || exit;

/**
 * Monthly token count and limit.
 */
final class Usage {

	/**
	 * Option that holds this month's count.
	 */
	public const OPTION = 'bookalia_ai_usage';

	/**
	 * This month, like 2026-12 (site time).
	 *
	 * @return string
	 */
	private static function month(): string {
		return wp_date( 'Y-m' );
	}

	/**
	 * This month's count.
	 *
	 * @return array{month: string, tokens: int, questions: int}
	 */
	public static function current(): array {
		$saved = get_option( self::OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		if ( ( $saved['month'] ?? '' ) !== self::month() ) {
			$saved = array();
		}
		return array(
			'month'     => self::month(),
			'tokens'    => max( 0, (int) ( $saved['tokens'] ?? 0 ) ),
			'questions' => max( 0, (int) ( $saved['questions'] ?? 0 ) ),
		);
	}

	/**
	 * Add to this month's count.
	 *
	 * @param int $tokens    Tokens used by one AI answer.
	 * @param int $questions New questions (answers started).
	 * @return void
	 */
	public static function add( int $tokens, int $questions = 0 ): void {
		if ( $tokens <= 0 && $questions <= 0 ) {
			return;
		}
		$now               = self::current();
		$now['tokens']    += max( 0, $tokens );
		$now['questions'] += max( 0, $questions );
		update_option( self::OPTION, $now, false );
	}

	/**
	 * Tokens one AI answer used, read from the answer of any provider.
	 *
	 * @param array $data Decoded answer.
	 * @return int
	 */
	public static function tokens_in( array $data ): int {
		// The WordPress AI Client (TokenUsage::toArray()): promptTokens, completionTokens, totalTokens.
		if ( isset( $data['tokenUsage'] ) && is_array( $data['tokenUsage'] ) ) {
			$total = (int) ( $data['tokenUsage']['totalTokens'] ?? 0 );
			return max( 0, $total > 0 ? $total : (int) ( $data['tokenUsage']['promptTokens'] ?? 0 ) + (int) ( $data['tokenUsage']['completionTokens'] ?? 0 ) );
		}
		$usage = $data['usage'] ?? $data['usageMetadata'] ?? null;
		if ( ! is_array( $usage ) ) {
			return 0;
		}
		if ( isset( $usage['totalTokenCount'] ) ) {
			return (int) $usage['totalTokenCount'];
		}
		if ( isset( $usage['total_tokens'] ) ) {
			return (int) $usage['total_tokens'];
		}
		$sum = 0;
		foreach ( array( 'input_tokens', 'output_tokens', 'prompt_tokens', 'completion_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens' ) as $field ) {
			$sum += (int) ( $usage[ $field ] ?? 0 );
		}
		return $sum;
	}

	/**
	 * The owner's monthly limit in tokens. 0 means no limit.
	 *
	 * @return int
	 */
	public static function limit(): int {
		$settings = AiSettings::all();
		/**
		 * The monthly token limit for the owner's AI key. 0 means no limit.
		 *
		 * @param int $limit Limit from Settings, AI.
		 */
		return max( 0, (int) apply_filters( 'bookalia_ai_month_limit', (int) ( $settings['month_limit'] ?? 0 ) ) );
	}

	/**
	 * Whether this month's limit is used up.
	 *
	 * @return bool
	 */
	public static function over(): bool {
		$limit = self::limit();
		return $limit > 0 && self::current()['tokens'] >= $limit;
	}

	/**
	 * The message when the limit is used up.
	 *
	 * @return \WP_Error
	 */
	public static function over_error(): \WP_Error {
		return new \WP_Error(
			'bookalia_ai_month_limit',
			__( 'The AI reached the monthly limit set on the AI assistant page. It starts again next month, or you can raise the limit.', 'bookalia' ),
			array( 'status' => 429 )
		);
	}

	/**
	 * For the settings screen.
	 *
	 * @return array{tokens: int, questions: int, limit: int}
	 */
	public static function for_admin(): array {
		$now = self::current();
		return array(
			'tokens'    => $now['tokens'],
			'questions' => $now['questions'],
			'limit'     => self::limit(),
		);
	}
}
