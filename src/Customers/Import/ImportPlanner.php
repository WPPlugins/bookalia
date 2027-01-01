<?php
/**
 * Decides what happens to each row of an import file.
 *
 * @package Bookalia
 */

namespace Bookalia\Customers\Import;

use Bookalia\Customers\CustomerValidator;
use Bookalia\Rest\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Each row becomes new, update, skip or problem.
 *
 * The same person is found by email first, then by mobile (last 9 digits).
 * Pure logic: the database lookup is passed in, so it is easy to test.
 */
final class ImportPlanner {

	public const DUP_UPDATE = 'update';
	public const DUP_SKIP   = 'skip';

	/**
	 * Finds an existing customer: fn( string $email, string $phone_key ): ?array{id: int, name: string}.
	 *
	 * @var callable
	 */
	private $find;

	/**
	 * Set up the planner.
	 *
	 * @param callable $find Lookup for existing customers. Email first, then mobile.
	 */
	public function __construct( callable $find ) {
		$this->find = $find;
	}

	/**
	 * Plan every row.
	 *
	 * @param array<int, string[]> $rows Data rows, without the heading row.
	 * @param string[]             $map  Field key per column.
	 * @param string               $dup  DUP_UPDATE or DUP_SKIP.
	 * @return array{rows: array, counts: array{new: int, update: int, skip: int, problem: int}}
	 */
	public function plan( array $rows, array $map, string $dup ): array {
		$seen   = array();
		$out    = array();
		$counts = array(
			'new'     => 0,
			'update'  => 0,
			'skip'    => 0,
			'problem' => 0,
		);

		foreach ( array_values( $rows ) as $i => $row ) {
			$data = self::read_row( (array) $row, $map );
			if ( self::is_blank( $data ) ) {
				continue;
			}
			$plan = array(
				'line'        => $i + 2,
				'status'      => 'new',
				'why'         => '',
				'name'        => trim( $data['first_name'] . ' ' . $data['last_name'] ),
				'data'        => $data,
				'existing_id' => 0,
			);

			$why = self::problem( $data, $seen );
			if ( '' !== $why ) {
				$plan['status'] = 'problem';
				$plan['why']    = $why;
			} else {
				$found = ( $this->find )( $data['email'], CustomerValidator::phone_key( $data['phone'] ) );
				if ( is_array( $found ) && ! empty( $found['id'] ) ) {
					$plan['status']      = self::DUP_UPDATE === $dup ? 'update' : 'skip';
					$plan['existing_id'] = (int) $found['id'];
					/* translators: %s: the name of a customer who is already saved. */
					$plan['why'] = sprintf( __( 'Already a customer: %s', 'bookalia' ), (string) ( $found['name'] ?? '' ) );
				}
				if ( '' !== $data['email'] ) {
					$seen[ 'e:' . $data['email'] ] = true;
				}
				$key = CustomerValidator::phone_key( $data['phone'] );
				if ( '' !== $key ) {
					$seen[ 'p:' . $key ] = true;
				}
			}

			++$counts[ $plan['status'] ];
			$out[] = $plan;
		}

		return array(
			'rows'   => $out,
			'counts' => $counts,
		);
	}

	/**
	 * Turn one row into customer fields, using the map.
	 *
	 * A field mapped to more than one column takes the first value that is not empty.
	 *
	 * @param string[] $row Cells.
	 * @param string[] $map Field key per column.
	 * @return array{first_name: string, last_name: string, email: string, phone_code: string, phone: string, birthday_raw: string, group: string, note: string, health_note: string}
	 */
	public static function read_row( array $row, array $map ): array {
		$values = array();
		foreach ( $map as $col => $field ) {
			if ( 'skip' === $field ) {
				continue;
			}
			$cell = trim( (string) ( $row[ $col ] ?? '' ) );
			if ( '' !== $cell && ! isset( $values[ $field ] ) ) {
				$values[ $field ] = $cell;
			}
		}

		$first = $values['first'] ?? '';
		$last  = $values['last'] ?? '';
		if ( '' === $first && isset( $values['full'] ) ) {
			list( $first, $from_full ) = CustomerValidator::split_name( $values['full'] );
			$last                      = '' !== $last ? $last : $from_full;
		}
		list( $code, $phone ) = CustomerValidator::split_phone( $values['phone'] ?? '' );

		return array(
			'first_name'   => mb_substr( $first, 0, 191 ),
			'last_name'    => mb_substr( $last, 0, 191 ),
			'email'        => strtolower( mb_substr( $values['email'] ?? '', 0, 191 ) ),
			'phone_code'   => $code,
			'phone'        => mb_substr( $phone, 0, 50 ),
			'birthday_raw' => $values['dob'] ?? '',
			'group'        => mb_substr( $values['group'] ?? '', 0, 191 ),
			'note'         => $values['note'] ?? '',
			'health_note'  => $values['health'] ?? '',
		);
	}

	/**
	 * Why a row cannot be imported, or "" when it is fine.
	 *
	 * @param array $data Fields from read_row().
	 * @param array $seen Emails and mobile keys already in the file.
	 * @return string
	 */
	private static function problem( array $data, array $seen ): string {
		$digits = Validator::digits( $data['phone'] );
		if ( '' === trim( $data['first_name'] . $data['last_name'] ) ) {
			return __( 'No name', 'bookalia' );
		}
		if ( '' === $data['email'] && '' === $digits ) {
			return __( 'No email or mobile', 'bookalia' );
		}
		if ( '' !== $data['email'] && ! CustomerValidator::email_ok( $data['email'] ) ) {
			/* translators: %s: the email address from the file. */
			return sprintf( __( 'Email looks wrong: %s', 'bookalia' ), $data['email'] );
		}
		if ( '' !== $digits && strlen( $digits ) < CustomerValidator::MIN_PHONE_DIGITS ) {
			/* translators: %s: the mobile number from the file. */
			return sprintf( __( 'Mobile looks wrong: %s', 'bookalia' ), $data['phone'] );
		}
		if ( null === CustomerValidator::birthday( $data['birthday_raw'] ) ) {
			/* translators: %s: the birthday from the file. */
			return sprintf( __( 'Birthday looks wrong: %s', 'bookalia' ), $data['birthday_raw'] );
		}
		$key = CustomerValidator::phone_key( $data['phone'] );
		if ( ( '' !== $data['email'] && isset( $seen[ 'e:' . $data['email'] ] ) ) || ( '' !== $key && isset( $seen[ 'p:' . $key ] ) ) ) {
			return __( 'Same person twice in the file', 'bookalia' );
		}
		return '';
	}

	/**
	 * Whether every field is empty.
	 *
	 * @param array $data Fields from read_row().
	 * @return bool
	 */
	private static function is_blank( array $data ): bool {
		return '' === implode( '', array_map( 'strval', $data ) );
	}
}
