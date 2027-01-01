<?php
/**
 * The Help Centre guides, searched on the site itself, so the assistant answers "how do I" with
 * the real steps.
 *
 * @package Bookalia
 */

namespace Bookalia\AI;

use Bookalia\Core\Capabilities;
use Bookalia\Core\Plugin;

defined( 'ABSPATH' ) || exit;

/**
 * Loads bookalia/data/help-articles.json (built by bin/build-help-knowledge.py), ranks the guides
 * for a question with BM25 and writes the best few as notes for the AI. No outside calls: the
 * guides ship with the plugin. Other plugins can add guides, notes and rules through filters.
 */
final class HelpKnowledge {

	/**
	 * Guides given to the AI with each question, in full.
	 */
	public const TOP = 3;

	/**
	 * More guides named by title only.
	 */
	public const MORE = 2;

	/**
	 * Lowest score a guide needs to be given at all.
	 */
	public const MIN_SCORE = 5.5;

	/**
	 * Longest guide text given to the AI, in characters.
	 */
	private const MAX_TEXT = 2200;

	/**
	 * BM25 settings.
	 */
	private const K1 = 1.2;
	private const B  = 0.75;

	/**
	 * Loaded guides.
	 *
	 * @var array<int, array>|null
	 */
	private static ?array $articles = null;

	/**
	 * Search index: per guide term => weight, lengths and document counts.
	 *
	 * @var array|null
	 */
	private static ?array $index = null;

	/**
	 * Words that say nothing about the topic.
	 */
	private const STOP = array( 'a', 'an', 'and', 'are', 'as', 'at', 'be', 'but', 'by', 'can', 'do', 'does', 'doing', 'for', 'from', 'get', 'go', 'has', 'have', 'how', 'i', 'if', 'in', 'into', 'is', 'it', 'its', 'me', 'my', 'of', 'on', 'or', 'our', 'so', 'than', 'that', 'the', 'their', 'them', 'then', 'there', 'they', 'this', 'to', 'up', 'us', 'was', 'we', 'what', 'when', 'where', 'which', 'who', 'why', 'will', 'with', 'you', 'your', 'want', 'wanna', 'need', 'please', 'help', 'make', 'way', 'should', 'would', 'could', 'just', 'some', 'any', 'all', 'one', 'also', 'not', 'no', 'yes', 'ok', 'hi', 'hello', 'bookalia', 'add', 'change', 'set', 'setup', 'turn', 'edit', 'create', 'new', 'use', 'put', 'give', 'says', 'see', 'like', 'know', 'tell', 'show', 'there', 'thing', 'things', 'now', 'today', 'many', 'much', 'got' );

	/**
	 * Words people use for the same thing. Each word on the left also searches the words on the right.
	 */
	private const SYNONYMS = array(
		'staff'       => 'team member',
		'employee'    => 'staff team member',
		'employees'   => 'staff team member',
		'worker'      => 'staff team',
		'stylist'     => 'staff',
		'barber'      => 'staff',
		'therapist'   => 'staff',
		'teacher'     => 'staff',
		'trainer'     => 'staff',
		'client'      => 'customer',
		'patient'     => 'customer',
		'student'     => 'customer',
		'guest'       => 'customer',
		'appointment' => 'booking',
		'session'     => 'booking',
		'reservation' => 'booking',
		'treatment'   => 'service',
		'opening'     => 'hours',
		'schedule'    => 'hours shifts',
		'holiday'     => 'days off',
		'vacation'    => 'days off',
		'cash'        => 'shop pay',
		'gcal'        => 'google calendar',
		'reminder'    => 'reminders notification email',
		'reminders'   => 'notification email',
		'widget'      => 'elementor',
		'shortcode'   => 'form page',
		'login'       => 'log in password',
	);

	/**
	 * Every guide: slug (s), title (t), category, area, type, where, module, cap, url, text.
	 *
	 * @return array<int, array>
	 */
	public static function articles(): array {
		if ( null === self::$articles ) {
			$rows = array();
			$file = dirname( __DIR__, 2 ) . '/data/help-articles.json';
			if ( is_readable( $file ) ) {
				$data = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local data file.
				$rows = is_array( $data ) ? (array) ( $data['articles'] ?? array() ) : array();
			}
			/**
			 * Filter the help guides the assistant knows, for example to add guides.
			 *
			 * @param array $rows List of guides (s, t, cat, area, type, where, module, cap, url, text).
			 */
			$rows           = (array) apply_filters( 'bookalia_ai_help_articles', $rows );
			self::$articles = array_values( array_filter( $rows, static fn( $r ): bool => is_array( $r ) && ! empty( $r['s'] ) && ! empty( $r['t'] ) ) );
			self::$index    = null;
		}
		return self::$articles;
	}

	/**
	 * One guide by slug.
	 *
	 * @param string $slug Slug.
	 * @return array|null
	 */
	public static function get( string $slug ): ?array {
		foreach ( self::articles() as $a ) {
			if ( $a['s'] === $slug ) {
				return $a;
			}
		}
		return null;
	}

	/**
	 * Forget the loaded guides (for tests and after the filter changes).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$articles = null;
		self::$index    = null;
	}

	/**
	 * Words of a text, lower case, without stop words, roughly stemmed.
	 *
	 * @param string $text Text.
	 * @return string[]
	 */
	public static function words( string $text ): array {
		$parts = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $text ), -1, PREG_SPLIT_NO_EMPTY );
		$out   = array();
		foreach ( (array) $parts as $w ) {
			if ( mb_strlen( $w ) < 2 || in_array( $w, self::STOP, true ) ) {
				continue;
			}
			$out[] = self::stem( $w );
		}
		return $out;
	}

	/**
	 * A rough English stem, so "bookings", "booked" and "booking" match.
	 *
	 * @param string $w Word.
	 * @return string
	 */
	private static function stem( string $w ): string {
		if ( mb_strlen( $w ) <= 4 ) {
			return $w;
		}
		foreach ( array( 'ings', 'ing', 'ies', 'ed', 'es', 's' ) as $end ) {
			$len = strlen( $end );
			if ( substr( $w, -$len ) === $end && mb_strlen( $w ) - $len >= 3 ) {
				$w = substr( $w, 0, -$len );
				if ( 'ies' === $end ) {
					$w .= 'y';
				}
				break;
			}
		}
		return $w;
	}

	/**
	 * The question's words, with the words people use for the same thing.
	 *
	 * @param string $question Question.
	 * @return string[]
	 */
	public static function query_words( string $question ): array {
		$raw   = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $question ), -1, PREG_SPLIT_NO_EMPTY );
		$extra = '';
		/**
		 * Words that mean the same in a question about the guides.
		 *
		 * @param array<string, string> $synonyms Word => words to search too.
		 */
		$same = (array) apply_filters( 'bookalia_ai_help_synonyms', self::SYNONYMS );
		foreach ( (array) $raw as $w ) {
			if ( isset( $same[ $w ] ) ) {
				$extra .= ' ' . $same[ $w ];
			}
		}
		return array_values( array_unique( self::words( $question . $extra ) ) );
	}

	/**
	 * Build the search index once per request.
	 *
	 * @return array
	 */
	private static function index(): array {
		if ( null !== self::$index ) {
			return self::$index;
		}
		$docs  = array();
		$df    = array();
		$total = 0;
		foreach ( self::articles() as $i => $a ) {
			$tf = array();
			// The title and where it is say the most, so they count more.
			$fields = array(
				array( (string) $a['t'], 4 ),
				array( (string) ( $a['area'] ?? '' ) . ' ' . (string) ( $a['cat'] ?? '' ) . ' ' . (string) ( $a['where'] ?? '' ) . ' ' . str_replace( '-', ' ', (string) ( $a['module'] ?? '' ) ), 2 ),
				array( (string) ( $a['text'] ?? '' ), 1 ),
			);
			foreach ( $fields as $field ) {
				foreach ( self::words( $field[0] ) as $w ) {
					$tf[ $w ] = ( $tf[ $w ] ?? 0 ) + $field[1];
				}
			}
			$len    = array_sum( $tf );
			$total += $len;
			foreach ( array_keys( $tf ) as $w ) {
				$df[ $w ] = ( $df[ $w ] ?? 0 ) + 1;
			}
			$docs[ $i ] = array(
				'tf'    => $tf,
				'len'   => max( 1, $len ),
				'title' => array_flip( self::words( (string) $a['t'] ) ),
			);
		}
		$n           = max( 1, count( $docs ) );
		self::$index = array(
			'docs' => $docs,
			'df'   => $df,
			'n'    => $n,
			'avg'  => max( 1, $total / $n ),
		);
		return self::$index;
	}

	/**
	 * The guides that best match a question, best first.
	 *
	 * @param string $question Question.
	 * @param int    $limit    Most guides.
	 * @return array<int, array> Guides, each with a score.
	 */
	public static function search( string $question, int $limit = 5 ): array {
		$words = self::query_words( $question );
		if ( ! $words ) {
			return array();
		}
		$index  = self::index();
		$scores = array();
		foreach ( $index['docs'] as $i => $doc ) {
			$score = 0.0;
			foreach ( $words as $w ) {
				$tf = $doc['tf'][ $w ] ?? 0;
				if ( ! $tf ) {
					continue;
				}
				$df     = $index['df'][ $w ];
				$idf    = log( 1 + ( $index['n'] - $df + 0.5 ) / ( $df + 0.5 ) );
				$score += $idf * ( $tf * ( self::K1 + 1 ) ) / ( $tf + self::K1 * ( 1 - self::B + self::B * $doc['len'] / $index['avg'] ) );
			}
			if ( $score > 0 ) {
				// The more of the question is in the title, the better the guide fits.
				$in     = count( array_filter( $words, static fn( string $w ): bool => isset( $doc['title'][ $w ] ) ) );
				$score *= 1 + 0.6 * $in / count( $words );
				// A guide that is written beats a list entry with only a title.
				$scores[ $i ] = '' === (string) ( self::articles()[ $i ]['text'] ?? '' ) ? $score * 0.6 : $score;
			}
		}
		arsort( $scores );
		$out = array();
		foreach ( array_slice( $scores, 0, max( 1, $limit ), true ) as $i => $score ) {
			$out[] = self::articles()[ $i ] + array( 'score' => round( $score, 3 ) );
		}
		return $out;
	}

	/**
	 * Whether the signed-in person may open the screens a guide uses.
	 *
	 * @param array $article Guide.
	 * @return bool
	 */
	public static function can_open( array $article ): bool {
		if ( current_user_can( Capabilities::MANAGE ) ) {
			return true;
		}
		$area = sanitize_key( (string) ( $article['cap'] ?? '' ) );
		if ( '' === $area || ! in_array( $area, Capabilities::areas(), true ) ) {
			return true;
		}
		return current_user_can( Capabilities::cap( $area, 'view' ) );
	}

	/**
	 * Whether the person is the owner (full access) or another user.
	 *
	 * @return bool
	 */
	public static function is_owner(): bool {
		return current_user_can( Capabilities::MANAGE );
	}

	/**
	 * Short notes about a guide for this site and person: module switch, permission.
	 *
	 * @param array $article Guide.
	 * @return string[]
	 */
	public static function notes( array $article ): array {
		$notes  = array();
		$module = sanitize_key( (string) ( $article['module'] ?? '' ) );
		$mods   = Plugin::instance()->modules();
		if ( '' !== $module && null !== $mods->get( $module ) && ! $mods->is_enabled( $module ) ) {
			$notes['module'] = 'Its module is off. The first step is to switch it on in Modules.';
		}
		if ( ! self::can_open( $article ) ) {
			$notes['access'] = 'This person cannot open these screens. Do not explain the steps; say the owner or an admin can do it.';
		}
		/**
		 * Filter the short notes the assistant gets with a guide.
		 *
		 * @param array $notes   Notes by key (module, access), in the order they are given.
		 * @param array $article The guide.
		 */
		$notes = (array) apply_filters( 'bookalia_ai_help_notes', $notes, $article );
		return array_values( array_filter( array_map( 'strval', $notes ), static fn( string $note ): bool => '' !== $note ) );
	}

	/**
	 * Notes for the AI with the best guides for the question. Empty when nothing matches well.
	 *
	 * @param string $question The person's last message.
	 * @return string
	 */
	public static function context( string $question ): string {
		$found = self::best( $question );
		if ( ! $found ) {
			return '';
		}
		$parts = array( 'Help Centre guides that match this question (use them only if they fit; the steps and screen names are exact):' );
		foreach ( $found as $n => $a ) {
			$notes = self::notes( $a );
			$head  = sprintf( '[guide:%1$s] %2$s. Where: %3$s.', $a['s'], $a['t'], (string) ( $a['where'] ?? '' ) );
			if ( $notes ) {
				$head .= ' Note: ' . implode( ' ', $notes );
			}
			if ( $n < self::TOP && '' !== (string) ( $a['text'] ?? '' ) ) {
				$parts[] = $head . "\n" . self::trim( (string) $a['text'] );
			} else {
				$parts[] = $head;
			}
		}
		return implode( "\n\n", $parts );
	}

	/**
	 * The guides worth giving the AI for a question.
	 *
	 * @param string $question Question.
	 * @return array<int, array>
	 */
	public static function best( string $question ): array {
		$found = self::search( $question, self::TOP + self::MORE );
		if ( ! $found || $found[0]['score'] < self::MIN_SCORE ) {
			return array();
		}
		$top = (float) $found[0]['score'];
		return array_values( array_filter( $found, static fn( array $a ): bool => (float) $a['score'] >= $top * 0.4 ) );
	}

	/**
	 * A guide's text, cut at a line end when it is long.
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function trim( string $text ): string {
		if ( mb_strlen( $text ) <= self::MAX_TEXT ) {
			return $text;
		}
		$cut = mb_substr( $text, 0, self::MAX_TEXT );
		$end = mb_strrpos( $cut, "\n" );
		return ( false !== $end && $end > self::MAX_TEXT / 2 ? mb_substr( $cut, 0, $end ) : $cut ) . "\n(more in the guide)";
	}

	/**
	 * Tool: search the guides.
	 *
	 * @param array $input query.
	 * @return array
	 */
	public static function tool_search( array $input ): array {
		$query = sanitize_text_field( (string) ( $input['query'] ?? '' ) );
		$out   = array();
		foreach ( self::search( $query, 4 ) as $n => $a ) {
			$row = array(
				'guide' => $a['s'],
				'title' => $a['t'],
				'where' => (string) ( $a['where'] ?? '' ),
			);
			if ( 0 === $n && '' !== (string) ( $a['text'] ?? '' ) ) {
				$row['text'] = self::trim( (string) $a['text'] );
			}
			$notes = self::notes( $a );
			if ( $notes ) {
				$row['note'] = implode( ' ', $notes );
			}
			$out[] = $row;
		}
		if ( ! $out ) {
			return array(
				'guides' => array(),
				'note'   => 'No guide matched. Try other words, or use where_to_change.',
			);
		}
		return array(
			'guides' => $out,
			'note'   => 'The first guide has its text. Add [guide:slug] at the end of your answer for the guide you used.',
		);
	}

	/**
	 * Buttons for the guides named in an answer: the guide on getbookalia.com and, when the person
	 * may open it, the screen. Removes the [guide:slug] markers from the text.
	 *
	 * @param string $text Answer.
	 * @return array{text: string, links: array<int, array{label: string, url: string}>}
	 */
	public static function take_markers( string $text ): array {
		$links = array();
		if ( preg_match_all( '/\[guide:([a-z0-9-]+)\]/', $text, $m ) ) {
			foreach ( array_slice( array_unique( $m[1] ), 0, 2 ) as $slug ) {
				$a = self::get( $slug );
				if ( ! $a ) {
					continue;
				}
				if ( '' !== (string) ( $a['url'] ?? '' ) ) {
					$links[] = array(
						/* translators: %s: help guide title. */
						'label' => sprintf( __( 'Guide: %s', 'bookalia' ), (string) $a['t'] ),
						'url'   => esc_url_raw( (string) $a['url'] ),
					);
				}
				$screen = self::can_open( $a ) ? self::screen( $a ) : null;
				/**
				 * Filter the button that opens a guide's screen. Null: no button.
				 *
				 * @param array|null $screen  Button (label, url) or null.
				 * @param array      $article The guide.
				 */
				$screen = apply_filters( 'bookalia_ai_help_screen', $screen, $a );
				if ( is_array( $screen ) && ! empty( $screen['label'] ) && ! empty( $screen['url'] ) ) {
					$links[] = array(
						'label' => (string) $screen['label'],
						'url'   => (string) $screen['url'],
					);
				}
			}
			$text = trim( (string) preg_replace( '/\s*\[guide:[a-z0-9-]+\]/', '', $text ) );
		}
		return array(
			'text'  => $text,
			'links' => $links,
		);
	}

	/**
	 * The admin screen a guide's "where" points to, as a button.
	 *
	 * @param array $article Guide.
	 * @return array{label: string, url: string}|null
	 */
	public static function screen( array $article ): ?array {
		$where = (string) ( $article['where'] ?? '' );
		if ( '' === $where ) {
			return null;
		}
		$found = Assistant::match_places( $where . ' ' . (string) ( $article['module'] ?? '' ), 1 );
		return $found ? $found[0] : null;
	}

	/**
	 * Rules for the AI about guides and the person asking.
	 *
	 * @return string
	 */
	public static function rules(): string {
		$who   = self::is_owner()
			? 'The person asking is the owner or an admin.'
			: 'The person asking is not the owner. Only explain screens they can open; for anything else say the owner or an admin can do it.';
		$rules = $who . ' For "how do I" questions, follow the matching Help Centre guide: give the real steps in order, name the exact screens, and keep it short (the key steps, not the whole guide). Then add [guide:slug] at the very end for the guide you used, so they get buttons for the guide and the screen. If no guide fits, call search_help with other words before saying you do not know.';
		/**
		 * Filter the rules the assistant gets about help guides.
		 *
		 * @param string $rules Rules, plain text.
		 */
		return (string) apply_filters( 'bookalia_ai_help_rules', $rules );
	}
}
