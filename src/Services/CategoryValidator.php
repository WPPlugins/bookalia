<?php
/**
 * Cleans and checks category input.
 *
 * @package Bookalia
 */

namespace Bookalia\Services;

use Bookalia\Rest\Validator;

defined( 'ABSPATH' ) || exit;

/**
 * Messages come from the category form in the design.
 */
final class CategoryValidator {

	/**
	 * The colours people can pick, in the order of the form. The first is the fallback.
	 */
	public const COLORS = array( '#0E7C86', '#5B4BF5', '#E0457B', '#2563EB', '#A16207', '#16A34A', '#DC2626', '#35344F' );

	/**
	 * Clean the keys that are present.
	 *
	 * @param array $input Raw input.
	 * @return array
	 */
	public static function clean( array $input ): array {
		$clean = array();
		if ( array_key_exists( 'name', $input ) ) {
			$clean['name'] = is_scalar( $input['name'] ) ? mb_substr( trim( sanitize_text_field( (string) $input['name'] ) ), 0, 191 ) : '';
		}
		if ( array_key_exists( 'description', $input ) ) {
			$clean['description'] = is_scalar( $input['description'] ) ? sanitize_textarea_field( (string) $input['description'] ) : '';
		}
		if ( array_key_exists( 'color', $input ) ) {
			$color          = is_string( $input['color'] ) ? strtoupper( trim( $input['color'] ) ) : '';
			$clean['color'] = preg_match( '/^#[0-9A-F]{6}$/', $color ) ? $color : self::COLORS[0];
		}
		if ( array_key_exists( 'show_online', $input ) ) {
			$clean['show_online'] = rest_sanitize_boolean( $input['show_online'] );
		}
		if ( array_key_exists( 'parent_id', $input ) ) {
			$clean['parent_id'] = is_numeric( $input['parent_id'] ) ? max( 0, (int) $input['parent_id'] ) : 0;
		}
		if ( array_key_exists( 'sort', $input ) ) {
			$clean['sort'] = is_numeric( $input['sort'] ) ? (int) $input['sort'] : 0;
		}
		return $clean;
	}

	/**
	 * Check a full, cleaned category.
	 *
	 * @param array  $category       Cleaned category.
	 * @param bool   $name_taken     Another category already has this name.
	 * @param string $parent_problem Message from parent_problem(), or ''.
	 * @return array<string, string>
	 */
	public static function validate( array $category, bool $name_taken, string $parent_problem = '' ): array {
		$check = new Validator();
		$check->required( $category['name'] ?? '', 'name', __( 'Add a category name', 'bookalia' ) )
			->check( $name_taken, 'name', __( 'This category already exists', 'bookalia' ) )
			->check( '' !== $parent_problem, 'parent_id', $parent_problem );
		return $check->errors();
	}

	/**
	 * Why a parent cannot be used, or '' when it is fine. Subcategories go one level deep.
	 *
	 * @param int        $id          The category being saved, or 0 for a new one.
	 * @param int        $parent_id   The parent asked for. 0 means a main category.
	 * @param array|null $parent_row  The parent category, or null when it does not exist.
	 * @param int        $child_count How many subcategories the category being saved has.
	 * @return string
	 */
	public static function parent_problem( int $id, int $parent_id, ?array $parent_row, int $child_count ): string {
		if ( 0 === $parent_id ) {
			return '';
		}
		if ( ! $parent_row || $parent_id === $id ) {
			return __( 'Pick a main category from the list', 'bookalia' );
		}
		if ( ! empty( $parent_row['parent_id'] ) ) {
			return __( 'A subcategory cannot have its own subcategories. Pick a main category.', 'bookalia' );
		}
		if ( $child_count > 0 ) {
			return __( 'This category has subcategories, so it must stay a main category.', 'bookalia' );
		}
		return '';
	}

	/**
	 * The ids for a new order: only known ids, each once, and any left out go last.
	 *
	 * @param mixed $ids   Ids in the new order.
	 * @param int[] $known Every category id, in the current order.
	 * @return int[]
	 */
	public static function order( $ids, array $known ): array {
		$order = array_values( array_intersect( Validator::ids( $ids ), $known ) );
		return array_merge( $order, array_values( array_diff( $known, $order ) ) );
	}
}
