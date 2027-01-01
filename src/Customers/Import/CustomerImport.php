<?php
/**
 * Reads an import file, previews it and saves the customers.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers\Import;

use Bookalia\Customers\CustomerRepository;
use Bookalia\Customers\CustomerValidator;
use Bookalia\Files\Formats;

defined( 'ABSPATH' ) || exit;

/**
 * The four steps: choose file (read), match columns (columns), options and
 * check (preview), then import (run).
 */
final class CustomerImport {

	/**
	 * Most data rows in one file. A bigger file is turned down with a message (too_many()).
	 */
	public const MAX_ROWS = 5000;

	public const MAX_COLS = 50;

	public const PREVIEW_ROWS = 8;

	/**
	 * Repository.
	 *
	 * @var CustomerRepository
	 */
	private CustomerRepository $repo;

	/**
	 * Set up the import.
	 *
	 * @param CustomerRepository|null $repo Repository. Leave out for the default.
	 */
	public function __construct( ?CustomerRepository $repo = null ) {
		$this->repo = $repo ? $repo : new CustomerRepository();
	}

	/**
	 * Whether a file has more data rows than one import takes.
	 *
	 * @param array<int, string[]> $rows Rows from read(), heading first.
	 * @return bool
	 */
	public static function too_many( array $rows ): bool {
		return count( $rows ) > self::MAX_ROWS + 1;
	}

	/**
	 * Rows of a stored file, heading first. Reads one row past the limit, so too_many() can tell.
	 *
	 * @param string $path File path.
	 * @param string $ext  File type, like "csv".
	 * @return array<int, string[]>
	 */
	public static function read( string $path, string $ext ): array {
		$rows = Formats::read( $path, $ext, self::MAX_ROWS + 2, self::MAX_COLS );

		// Drop empty columns at the end, then make every row as wide as the heading.
		$width = 0;
		foreach ( $rows as $row ) {
			for ( $i = count( $row ) - 1; $i >= $width; $i-- ) {
				if ( '' !== $row[ $i ] ) {
					$width = $i + 1;
					break;
				}
			}
		}
		return array_map(
			static function ( array $row ) use ( $width ): array {
				return array_pad( array_slice( $row, 0, $width ), $width, '' );
			},
			$rows
		);
	}

	/**
	 * The "Match the columns" step: each heading, an example and our guess.
	 *
	 * @param array<int, string[]> $rows Rows, heading first.
	 * @return array{rows: int, columns: array, map: string[]}
	 */
	public static function columns( array $rows ): array {
		$head    = $rows[0] ?? array();
		$data    = array_slice( $rows, 1 );
		$columns = array();
		foreach ( $head as $i => $heading ) {
			$sample = '';
			foreach ( $data as $row ) {
				if ( '' !== ( $row[ $i ] ?? '' ) ) {
					$sample = $row[ $i ];
					break;
				}
			}
			$columns[] = array(
				/* translators: %d: column number. */
				'head'   => '' !== $heading ? $heading : sprintf( __( 'Column %d', 'bookalia' ), $i + 1 ),
				'sample' => mb_substr( $sample, 0, 80 ),
			);
		}
		return array(
			'rows'    => count( $data ),
			'columns' => $columns,
			'map'     => ColumnMatcher::guess_all( $head ),
		);
	}

	/**
	 * Plan every data row.
	 *
	 * @param array<int, string[]> $rows Rows, heading first.
	 * @param string[]             $map  Field per column.
	 * @param string               $dup  "update" or "skip".
	 * @return array{rows: array, counts: array}
	 */
	public function plan( array $rows, array $map, string $dup ): array {
		$repo    = $this->repo;
		$planner = new ImportPlanner(
			static function ( string $email, string $phone_key ) use ( $repo ): ?array {
				return $repo->match( $email, $phone_key );
			}
		);
		return $planner->plan( array_slice( $rows, 1 ), $map, $dup );
	}

	/**
	 * The "Check before you import" step: counts and the first rows.
	 *
	 * @param array $plan From plan().
	 * @return array{counts: array, preview: array}
	 */
	public static function preview( array $plan ): array {
		$preview = array();
		foreach ( array_slice( $plan['rows'], 0, self::PREVIEW_ROWS ) as $row ) {
			$data      = $row['data'];
			$preview[] = array(
				'line'   => $row['line'],
				'status' => $row['status'],
				'name'   => $row['name'],
				'sub'    => '' !== $row['why'] ? $row['why'] : implode( ' · ', array_filter( array( $data['email'], CustomerValidator::join_phone( $data['phone_code'], $data['phone'] ) ) ) ),
			);
		}
		return array(
			'counts'  => $plan['counts'],
			'preview' => $preview,
		);
	}

	/**
	 * Save the planned rows.
	 *
	 * @param array $plan    From plan().
	 * @param array $options group ("keep", "none" or a group id), welcome, consent.
	 * @return array{created: int, updated: int, skipped: int, problems: int}
	 */
	public function run( array $plan, array $options ): array {
		$group   = (string) ( $options['group'] ?? 'keep' );
		$welcome = ! empty( $options['welcome'] );
		$consent = ! empty( $options['consent'] );
		$result  = array(
			'created'  => 0,
			'updated'  => 0,
			'skipped'  => (int) $plan['counts']['skip'],
			'problems' => (int) $plan['counts']['problem'],
		);

		foreach ( $plan['rows'] as $row ) {
			if ( 'new' !== $row['status'] && 'update' !== $row['status'] ) {
				continue;
			}
			$data   = $row['data'];
			$fields = array(
				'first_name'  => $data['first_name'],
				'last_name'   => $data['last_name'],
				'email'       => $data['email'],
				'phone_code'  => $data['phone_code'],
				'phone'       => $data['phone'],
				'birthday'    => (string) CustomerValidator::birthday( $data['birthday_raw'] ),
				'note'        => sanitize_textarea_field( $data['note'] ),
				'health_note' => sanitize_textarea_field( $data['health_note'] ),
			);
			foreach ( array( 'first_name', 'last_name', 'email', 'phone_code', 'phone' ) as $key ) {
				$fields[ $key ] = sanitize_text_field( $fields[ $key ] );
			}

			if ( 'keep' === $group ) {
				$name = '' !== $data['group'] || 'update' === $row['status'] ? $data['group'] : __( 'New', 'bookalia' );
				if ( '' !== $name ) {
					$fields['group_id'] = $this->repo->group_id( $name );
				}
			} else {
				$fields['group_id'] = 'none' === $group ? 0 : (int) $group;
			}

			if ( 'new' === $row['status'] ) {
				$fields['source']       = 'import';
				$fields['welcome']      = $welcome;
				$fields['marketing_ok'] = $consent;
				$new_id                 = $this->repo->save( $fields );
				if ( $new_id ) {
					++$result['created'];
					if ( $welcome && '' !== (string) ( $fields['email'] ?? '' ) ) {
						\Bookalia\Notifications\Notifier::welcome_later( (int) $new_id );
					}
				}
				continue;
			}

			// An update never empties a field the file left blank.
			$keep = array_filter(
				$fields,
				static function ( $value, string $key ): bool {
					return 'group_id' === $key || ( '' !== $value && null !== $value );
				},
				ARRAY_FILTER_USE_BOTH
			);
			if ( ! \Bookalia\Core\Capabilities::can_share_bookings() ) {
				// Sign in codes and booking emails go to the saved email: changing it needs more rights.
				unset( $keep['email'] );
			}
			if ( isset( $keep['phone'] ) && ! isset( $keep['phone_code'] ) ) {
				$keep['phone_code'] = '';
			}
			if ( $this->repo->save( $keep, (int) $row['existing_id'] ) ) {
				++$result['updated'];
			}
		}
		return $result;
	}
}
