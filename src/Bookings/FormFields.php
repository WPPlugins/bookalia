<?php
/**
 * Booking form questions: the owner's own extra questions, and checking the answers.
 *
 * @package Bookalia
 */

namespace Bookalia\Bookings;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

/**
 * Every question is asked on every booking. The answer types are in TYPES. Add-ons
 * can add answer types and rules for when a question is asked.
 */
final class FormFields {

	public const TYPES = array( 'text', 'textarea', 'select', 'radio', 'checkboxes', 'checkbox', 'date', 'time', 'number', 'email', 'phone', 'heading' );

	/**
	 * Types with a list of choices.
	 */
	public const CHOICE_TYPES = array( 'select', 'radio', 'checkboxes' );

	/**
	 * Option that keeps the form layout: questions and rows of 2 to 4 columns, in order.
	 */
	public const LAYOUT_OPTION = 'bookalia_form_layout';

	public const MAX_FIELDS = 100;

	/**
	 * How wide a question is on the form: the whole row, half of it or a third of it.
	 */
	public const WIDTHS = array( 'full', 'half', 'third' );

	/**
	 * Option that keeps each question's width: question id => half or third. Full is not stored.
	 */
	public const WIDTH_OPTION = 'bookalia_form_field_widths';

	/**
	 * Answer types. Add-ons can add their own (for example a signature box).
	 *
	 * @return string[]
	 */
	public static function types(): array {
		/**
		 * Filter the answer types a question can have.
		 *
		 * @param string[] $types Types.
		 */
		return array_values( array_unique( array_map( 'strval', (array) apply_filters( 'bookalia_form_field_types', self::TYPES ) ) ) );
	}

	/**
	 * Question id => place in the owner's order, read once per request.
	 *
	 * @var array<int, int>|null
	 */
	private static ?array $order_map = null;

	/**
	 * Database.
	 *
	 * @var \wpdb
	 */
	private $db;

	/**
	 * Set up.
	 */
	public function __construct() {
		global $wpdb;
		$this->db = $wpdb;
	}

	/**
	 * Every question, in order.
	 *
	 * @param bool $active_only Only the ones shown on the form.
	 * @return array
	 */
	public function all( bool $active_only = false ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		$rows = (array) $this->db->get_results( $this->db->prepare( 'SELECT * FROM %i ORDER BY sort ASC, id ASC', Schema::table( 'form_fields' ) ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $row ) {
			if ( $active_only && 'active' !== $row['status'] ) {
				continue;
			}
			$out[] = self::item( $row );
		}
		return $out;
	}

	/**
	 * The questions asked in one flow, in the owner's order: every active question on
	 * every booking. Add-ons can pick which questions are asked.
	 *
	 * @param string $flow    booking, or a flow of an add-on.
	 * @param array  $context What is booked, like service_id.
	 * @return array
	 */
	public function for_flow( string $flow, array $context = array() ): array {
		$all    = $this->all( true );
		$fields = 'booking' === $flow ? $all : array();

		/**
		 * The questions asked in a flow, in order.
		 *
		 * @param array  $fields  Questions asked. All on bookings, none elsewhere.
		 * @param string $flow    Flow.
		 * @param array  $context What is booked or bought.
		 * @param array  $all     Every active question.
		 */
		$out = apply_filters( 'bookalia_form_fields_for', $fields, $flow, $context, $all );
		return is_array( $out ) ? array_values( $out ) : $fields;
	}

	/**
	 * Put saved answers in the owner's current order. Answers to deleted questions go last.
	 *
	 * @param array $answers Answers with id, label and value.
	 * @return array
	 */
	public static function sort_answers( array $answers ): array {
		if ( count( $answers ) < 2 ) {
			return $answers;
		}
		if ( null === self::$order_map ) {
			self::$order_map = array();
			if ( Schema::exists( 'form_fields' ) ) {
				foreach ( ( new self() )->all() as $i => $f ) {
					self::$order_map[ (int) $f['id'] ] = $i;
				}
			}
		}
		$map  = self::$order_map;
		$keys = array();
		foreach ( array_values( $answers ) as $i => $a ) {
			$id     = (int) ( is_array( $a ) ? ( $a['id'] ?? 0 ) : 0 );
			$keys[] = array( $map[ $id ] ?? ( 10000 + $i ), $i );
		}
		$answers = array_values( $answers );
		$index   = array_keys( $answers );
		usort(
			$index,
			static function ( $a, $b ) use ( $keys ) {
				return $keys[ $a ] <=> $keys[ $b ];
			}
		);
		$out = array();
		foreach ( $index as $i ) {
			$out[] = $answers[ $i ];
		}
		return $out;
	}

	/**
	 * One question.
	 *
	 * @param int $id Id.
	 * @return array|null
	 */
	public function find( int $id ): ?array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		$row = $this->db->get_row( $this->db->prepare( 'SELECT * FROM %i WHERE id = %d', Schema::table( 'form_fields' ), $id ), ARRAY_A );
		return $row ? self::item( $row ) : null;
	}

	/**
	 * Clean and check a question.
	 *
	 * @param array $in Raw input.
	 * @return array{0: array, 1: array<string, string>} Clean question and errors.
	 */
	public static function clean( array $in ): array {
		$type    = in_array( $in['type'] ?? '', self::types(), true ) ? (string) $in['type'] : 'text';
		$label   = mb_substr( trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $in['label'] ?? '' ) ) ), 0, 191 );
		$options = array();
		$raw     = $in['options'] ?? array();
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/\r\n|\r|\n/', $raw );
		}
		foreach ( (array) $raw as $opt ) {
			$opt = mb_substr( trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $opt ) ) ), 0, 100 );
			if ( '' !== $opt && ! in_array( $opt, $options, true ) ) {
				$options[] = $opt;
			}
		}
		$clean  = array(
			'label'    => $label,
			'slug'     => self::slug_for( $label ),
			'type'     => $type,
			'help'     => mb_substr( trim( sanitize_text_field( \Bookalia\Support\HookInput::raw( $in['help'] ?? '' ) ) ), 0, 255 ),
			'options'  => in_array( $type, self::CHOICE_TYPES, true ) ? array_slice( $options, 0, 30 ) : array(),
			'required' => 'heading' !== $type && ! empty( $in['required'] ) && rest_sanitize_boolean( $in['required'] ),
			'status'   => isset( $in['status'] ) && 'inactive' === $in['status'] ? 'inactive' : 'active',
			'width'    => self::clean_width( $in['width'] ?? 'full' ),
		);
		$errors = array();
		if ( '' === $label ) {
			$errors['label'] = 'heading' === $type ? __( 'Write the heading', 'bookalia' ) : __( 'Write the question', 'bookalia' );
		}
		if ( in_array( $type, self::CHOICE_TYPES, true ) && count( $clean['options'] ) < 2 ) {
			$errors['options'] = __( 'Add at least two choices, one on each line', 'bookalia' );
		}
		return array( $clean, $errors );
	}

	/**
	 * The slug of a question (used in email placeholders), at most 50 characters. A long question
	 * keeps its start and gets a short hash, so it stays unique and fits the database column.
	 *
	 * @param string $label Question.
	 * @return string
	 */
	public static function slug_for( string $label ): string {
		$slug = sanitize_key( str_replace( '-', '_', sanitize_title( $label ) ) );
		if ( strlen( $slug ) <= 50 ) {
			return $slug;
		}
		return rtrim( substr( $slug, 0, 43 ), '_' ) . '_' . substr( md5( $slug ), 0, 6 );
	}

	/**
	 * Save a question.
	 *
	 * @param array $field Clean question.
	 * @param int   $id    Id, or 0 to add.
	 * @return int Id, or 0 when the database did not save it.
	 */
	public function save( array $field, int $id = 0 ): int {
		$now  = gmdate( 'Y-m-d H:i:s' );
		$data = array(
			'label'      => $field['label'],
			'slug'       => $field['slug'],
			'type'       => $field['type'],
			'help'       => $field['help'],
			'options'    => wp_json_encode( $field['options'] ),
			'required'   => $field['required'] ? 1 : 0,
			'status'     => $field['status'],
			'updated_at' => $now,
		);
		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bookalia's own table.
			if ( false === $this->db->update( Schema::table( 'form_fields' ), $data, array( 'id' => $id ) ) ) {
				return 0;
			}
			self::set_width( $id, (string) ( $field['width'] ?? 'full' ) );
			return $id;
		}
		$data['created_at'] = $now;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		$data['sort'] = (int) $this->db->get_var( $this->db->prepare( 'SELECT COALESCE(MAX(sort), 0) + 1 FROM %i', Schema::table( 'form_fields' ) ) );
		if ( ! $this->db->insert( Schema::table( 'form_fields' ), $data ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bookalia's own table.
			return 0;
		}
		$id = (int) $this->db->insert_id;
		self::set_width( $id, (string) ( $field['width'] ?? 'full' ) );
		return $id;
	}

	/**
	 * A width the form knows, or full.
	 *
	 * @param mixed $width Raw width.
	 * @return string full, half or third.
	 */
	public static function clean_width( $width ): string {
		$width = is_string( $width ) ? sanitize_key( $width ) : '';
		return in_array( $width, self::WIDTHS, true ) ? $width : 'full';
	}

	/**
	 * Every stored width: question id => half or third. Questions not listed are full width.
	 *
	 * @return array<int, string>
	 */
	public static function widths(): array {
		$out = array();
		foreach ( (array) get_option( self::WIDTH_OPTION, array() ) as $id => $width ) {
			$width = self::clean_width( $width );
			if ( 'full' !== $width && (int) $id > 0 ) {
				$out[ (int) $id ] = $width;
			}
		}
		return $out;
	}

	/**
	 * Keep one question's width.
	 *
	 * @param int    $id    Question id.
	 * @param string $width full, half or third.
	 * @return void
	 */
	public static function set_width( int $id, string $width ): void {
		$all   = self::widths();
		$width = self::clean_width( $width );
		$had   = $all[ $id ] ?? 'full';
		if ( $had === $width ) {
			return;
		}
		if ( 'full' === $width ) {
			unset( $all[ $id ] );
		} else {
			$all[ $id ] = $width;
		}
		update_option( self::WIDTH_OPTION, $all );
	}

	/**
	 * Delete a question. Answers on old bookings stay.
	 *
	 * @param int $id Id.
	 * @return void
	 */
	public function delete( int $id ): void {
		$this->db->delete( Schema::table( 'form_fields' ), array( 'id' => $id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bookalia's own table.
		self::set_width( $id, 'full' );
	}

	/**
	 * Forget the cached order (another site in a network has its own questions).
	 *
	 * @return void
	 */
	public static function forget_order(): void {
		self::$order_map = null;
	}

	/**
	 * Put the questions in this order.
	 *
	 * @param int[] $ids Ids in order.
	 * @return void
	 */
	public function order( array $ids ): void {
		$ids = array_values( array_map( 'intval', $ids ) );
		$this->write_sort( $ids );
		// Rows keep their columns; they move to where their first question now is.
		$rows   = array();
		$in_row = array();
		foreach ( $this->layout() as $item ) {
			if ( 'row' === $item['type'] ) {
				$rows[ $item['id'] ] = $item;
				foreach ( $item['slots'] as $slot ) {
					foreach ( $slot as $fid ) {
						$in_row[ $fid ] = $item['id'];
					}
				}
			}
		}
		if ( ! $rows ) {
			delete_option( self::LAYOUT_OPTION );
			return;
		}
		$out  = array();
		$done = array();
		foreach ( $ids as $id ) {
			if ( isset( $in_row[ $id ] ) ) {
				$rid = $in_row[ $id ];
				if ( empty( $done[ $rid ] ) ) {
					$out[]        = $rows[ $rid ];
					$done[ $rid ] = true;
				}
				continue;
			}
			$out[] = array(
				'type' => 'field',
				'id'   => $id,
			);
		}
		foreach ( $rows as $rid => $row ) {
			if ( empty( $done[ $rid ] ) ) {
				$out[] = $row;
			}
		}
		update_option( self::LAYOUT_OPTION, self::clean_layout( $out ) );
	}

	/**
	 * Write the place of each question.
	 *
	 * @param int[] $ids Ids in order.
	 * @return void
	 */
	private function write_sort( array $ids ): void {
		self::$order_map = null;
		foreach ( array_values( $ids ) as $i => $id ) {
			$this->db->update( Schema::table( 'form_fields' ), array( 'sort' => $i + 1 ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bookalia's own table.
		}
	}

	/**
	 * Clean a layout: questions ( type field, id ) and rows ( type row, id, cols 2 to 4, slots:
	 * one list of question ids per column ). Each question is used once.
	 *
	 * @param mixed $items Raw layout.
	 * @return array
	 */
	public static function clean_layout( $items ): array {
		$out  = array();
		$seen = array();
		$rows = 0;
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			if ( 'row' === ( $item['type'] ?? '' ) ) {
				if ( ++$rows > 30 ) {
					continue;
				}
				$cols  = max( 2, min( 4, (int) ( $item['cols'] ?? 2 ) ) );
				$raw   = is_array( $item['slots'] ?? null ) ? array_values( $item['slots'] ) : array();
				$slots = array();
				for ( $c = 0; $c < $cols; $c++ ) {
					$slot = array();
					foreach ( is_array( $raw[ $c ] ?? null ) ? $raw[ $c ] : array() as $fid ) {
						$fid = (int) $fid;
						if ( $fid > 0 && empty( $seen[ $fid ] ) ) {
							$seen[ $fid ] = true;
							$slot[]       = $fid;
						}
					}
					$slots[] = $slot;
				}
				$id    = substr( sanitize_key( (string) ( $item['id'] ?? '' ) ), 0, 24 );
				$out[] = array(
					'type'  => 'row',
					'id'    => '' !== $id ? $id : 'r' . $rows,
					'cols'  => $cols,
					'slots' => $slots,
				);
				continue;
			}
			$fid = (int) ( $item['id'] ?? 0 );
			if ( $fid > 0 && empty( $seen[ $fid ] ) ) {
				$seen[ $fid ] = true;
				$out[]        = array(
					'type' => 'field',
					'id'   => $fid,
				);
			}
		}
		return $out;
	}

	/**
	 * The form layout, with every question once: saved rows and places, then any question
	 * the layout does not have yet (in the owner's order). Deleted questions drop out.
	 *
	 * @return array
	 */
	public function layout(): array {
		$ids   = array_map( static fn( $f ) => (int) $f['id'], $this->all() );
		$known = array_flip( $ids );
		$out   = array();
		$seen  = array();
		foreach ( self::clean_layout( get_option( self::LAYOUT_OPTION, array() ) ) as $item ) {
			if ( 'row' === $item['type'] ) {
				foreach ( $item['slots'] as $c => $slot ) {
					$item['slots'][ $c ] = array_values( array_filter( $slot, static fn( $fid ) => isset( $known[ $fid ] ) ) );
					foreach ( $item['slots'][ $c ] as $fid ) {
						$seen[ $fid ] = true;
					}
				}
				$out[] = $item;
			} elseif ( isset( $known[ $item['id'] ] ) ) {
				$seen[ $item['id'] ] = true;
				$out[]               = $item;
			}
		}
		foreach ( $ids as $id ) {
			if ( empty( $seen[ $id ] ) ) {
				$out[] = array(
					'type' => 'field',
					'id'   => $id,
				);
			}
		}
		return $out;
	}

	/**
	 * Save the form layout. The questions' order follows it: rows column by column.
	 *
	 * @param mixed $items Layout from the builder.
	 * @return array The saved layout.
	 */
	public function save_layout( $items ): array {
		$known  = array_flip( array_map( static fn( $f ) => (int) $f['id'], $this->all() ) );
		$layout = self::clean_layout( $items );
		$flat   = array();
		foreach ( $layout as $i => $item ) {
			if ( 'row' === $item['type'] ) {
				foreach ( $item['slots'] as $c => $slot ) {
					$layout[ $i ]['slots'][ $c ] = array_values( array_filter( $slot, static fn( $fid ) => isset( $known[ $fid ] ) ) );
					$flat                        = array_merge( $flat, $layout[ $i ]['slots'][ $c ] );
				}
			} elseif ( isset( $known[ $item['id'] ] ) ) {
				$flat[] = $item['id'];
			} else {
				unset( $layout[ $i ] );
			}
		}
		// Questions the layout leaves out keep their order, after the others.
		foreach ( array_keys( $known ) as $id ) {
			if ( ! in_array( $id, $flat, true ) ) {
				$flat[] = $id;
			}
		}
		$this->write_sort( $flat );
		update_option( self::LAYOUT_OPTION, array_values( $layout ) );
		return $this->layout();
	}

	/**
	 * How many questions there are.
	 *
	 * @return int
	 */
	public function count(): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own table.
		return (int) $this->db->get_var( $this->db->prepare( 'SELECT COUNT(*) FROM %i', Schema::table( 'form_fields' ) ) );
	}

	/**
	 * Check the customer's answers against the active questions.
	 *
	 * @param mixed  $raw     Answers: field id => value.
	 * @param array  $context What is booked or bought: service_id and the request params.
	 * @param string $flow    Which form it is: booking, or an add-on's own.
	 * @return array{0: array, 1: array<string, string>} Answers to save and errors.
	 */
	public function answers( $raw, array $context = array(), string $flow = 'booking' ): array {
		$raw             = is_array( $raw ) ? $raw : array();
		$hook_raw        = \Bookalia\Support\HookInput::clean( $raw );
		$out             = array();
		$errors          = array();
		$context['flow'] = $flow;
		foreach ( $this->for_flow( $flow, $context ) as $f ) {
			/**
			 * Whether a question is asked for this booking. Add-ons can add
			 * questions per service and gender, and "only ask if" rules.
			 *
			 * @param bool  $applies Asked or not.
			 * @param array $f       The question.
			 * @param array $raw     Every answer sent, cleaned.
			 * @param array $context What is booked.
			 */
			if ( ! apply_filters( 'bookalia_form_field_applies', true, $f, $hook_raw, $context ) ) {
				continue;
			}
			$value = $raw[ $f['id'] ] ?? $raw[ (string) $f['id'] ] ?? '';
			if ( ! in_array( $f['type'], self::TYPES, true ) ) {
				/**
				 * Check and save the answer to a question of an add-on's own type.
				 *
				 * @param array|null $result  Null, or array( answer or null, error text or '' ).
				 * @param array      $f       The question.
				 * @param mixed      $value   What was sent.
				 * @param array      $context What is booked.
				 */
				$result = apply_filters( 'bookalia_form_field_answer', null, $f, $value, $context );
				if ( is_array( $result ) ) {
					if ( ! empty( $result[1] ) ) {
						$errors[ 'answers.' . $f['id'] ] = (string) $result[1];
					} elseif ( ! empty( $result[0] ) && is_array( $result[0] ) ) {
						$out[] = $result[0];
					}
				}
				continue;
			}
			if ( 'heading' === $f['type'] ) {
				continue;
			}
			if ( 'checkboxes' === $f['type'] ) {
				$picked = array();
				foreach ( is_array( $value ) ? $value : ( '' === $value ? array() : array( $value ) ) as $one ) {
					$one = is_scalar( $one ) ? sanitize_text_field( (string) $one ) : '';
					if ( in_array( $one, $f['options'], true ) && ! in_array( $one, $picked, true ) ) {
						$picked[] = $one;
					}
				}
				if ( $f['required'] && ! $picked ) {
					/* translators: %s: question. */
					$errors[ 'answers.' . $f['id'] ] = sprintf( __( 'Please answer: %s', 'bookalia' ), $f['label'] );
					continue;
				}
				if ( $picked ) {
					$out[] = array(
						'id'    => $f['id'],
						'label' => $f['label'],
						'value' => implode( ', ', $picked ),
					);
				}
				continue;
			}
			if ( 'checkbox' === $f['type'] ) {
				$value = rest_sanitize_boolean( $value );
				if ( $f['required'] && ! $value ) {
					/* translators: %s: question. */
					$errors[ 'answers.' . $f['id'] ] = sprintf( __( 'Please tick: %s', 'bookalia' ), $f['label'] );
				}
				$out[] = array(
					'id'    => $f['id'],
					'label' => $f['label'],
					'value' => $value ? __( 'Yes', 'bookalia' ) : __( 'No', 'bookalia' ),
				);
				continue;
			}
			$value = is_scalar( $value ) ? ( 'textarea' === $f['type'] ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value ) ) : '';
			$value = mb_substr( trim( $value ), 0, 'textarea' === $f['type'] ? 2000 : 255 );
			if ( 'date' === $f['type'] && '' !== $value ) {
				$date = \DateTimeImmutable::createFromFormat( '!Y-m-d', $value );
				if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
					/* translators: %s: question. */
					$errors[ 'answers.' . $f['id'] ] = sprintf( __( 'Pick a date for: %s', 'bookalia' ), $f['label'] );
					continue;
				}
			}
			$bad = self::bad_value( $f['type'], $value );
			if ( '' !== $bad ) {
				$errors[ 'answers.' . $f['id'] ] = sprintf( $bad, $f['label'] );
				continue;
			}
			if ( in_array( $f['type'], array( 'select', 'radio' ), true ) && '' !== $value && ! in_array( $value, $f['options'], true ) ) {
				/* translators: %s: question. */
				$errors[ 'answers.' . $f['id'] ] = sprintf( __( 'Pick an answer from the list for: %s', 'bookalia' ), $f['label'] );
				continue;
			}
			if ( $f['required'] && '' === $value ) {
				/* translators: %s: question. */
				$errors[ 'answers.' . $f['id'] ] = sprintf( __( 'Please answer: %s', 'bookalia' ), $f['label'] );
				continue;
			}
			if ( '' !== $value ) {
				$out[] = array(
					'id'    => $f['id'],
					'label' => $f['label'],
					'value' => $value,
				);
			}
		}
		return array( $out, $errors );
	}

	/**
	 * Check an answer to a time, number, email or phone question.
	 *
	 * @param string $type  Question type.
	 * @param string $value Clean answer.
	 * @return string An error with %s for the question, or '' when it is fine.
	 */
	private static function bad_value( string $type, string $value ): string {
		if ( '' === $value ) {
			return '';
		}
		if ( 'time' === $type && ! preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ) {
			/* translators: %s: question. */
			return __( 'Pick a time for: %s', 'bookalia' );
		}
		if ( 'number' === $type && ! is_numeric( $value ) ) {
			/* translators: %s: question. */
			return __( 'Write a number for: %s', 'bookalia' );
		}
		if ( 'email' === $type && ! is_email( $value ) ) {
			/* translators: %s: question. */
			return __( 'Write a valid email for: %s', 'bookalia' );
		}
		if ( 'phone' === $type && ! preg_match( '/^\+?[0-9 ()\-.]{5,30}$/', $value ) ) {
			/* translators: %s: question. */
			return __( 'Write a valid phone number for: %s', 'bookalia' );
		}
		return '';
	}

	/**
	 * A row as an item.
	 *
	 * @param array $row Row.
	 * @return array
	 */
	private static function item( array $row ): array {
		$options = json_decode( (string) $row['options'], true );
		$item    = array(
			'id'       => (int) $row['id'],
			'label'    => (string) $row['label'],
			'slug'     => (string) ( $row['slug'] ?? '' ),
			'type'     => in_array( $row['type'], self::types(), true ) ? (string) $row['type'] : 'text',
			'help'     => (string) ( $row['help'] ?? '' ),
			'options'  => is_array( $options ) ? array_values( array_map( 'strval', $options ) ) : array(),
			'required' => (bool) (int) $row['required'],
			'status'   => (string) $row['status'],
			'width'    => self::widths()[ (int) $row['id'] ] ?? 'full',
		);

		/**
		 * Filter a question as it leaves the database. Add-ons can add their rules.
		 *
		 * @param array $item The question.
		 */
		return (array) apply_filters( 'bookalia_form_field', $item );
	}
}
