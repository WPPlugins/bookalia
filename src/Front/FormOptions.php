<?php
/**
 * Options of the booking form: which tabs show, the filters of the services tab and the steps
 * it can skip. Shared by [bookalia_form], the page builders and the public form data.
 *
 * @package Bookalia
 */

namespace Bookalia\Front;

defined( 'ABSPATH' ) || exit;

/**
 * One tab is built in, "Book a service", with its filters (categories and services) and the
 * steps it may skip. Add-ons can add their tabs, their filters and their steps with the
 * filters below. Plain PHP, easy to test.
 */
final class FormOptions {

	/**
	 * Shortcode attributes and their starting values. Add-ons can add their own with bookalia_form_atts.
	 *
	 * @return array<string, string>
	 */
	public static function defaults(): array {
		$out = array(
			'service'         => '',
			'category'        => '',
			'hide_summary'    => '',
			'only_categories' => '',
			'only_services'   => '',
			'hide_steps'      => '',
		);
		/**
		 * Attributes [bookalia_form] takes. Add-ons can add the filters of their tabs.
		 *
		 * @param array<string, string> $out Attribute => starting value.
		 */
		return (array) apply_filters( 'bookalia_form_atts', $out );
	}

	/**
	 * The tabs a form can show, in their usual order: key => label. The services tab is built in.
	 *
	 * @return array<string, string>
	 */
	public static function tabs(): array {
		/* translators: %s: business word, like service or appointment. */
		$out = array( 'book' => sprintf( __( 'Book a %s', 'bookalia' ), bookalia_term( 'service' ) ) );
		/**
		 * Tabs of the booking form. Add-ons can add events, rentals, classes and more.
		 *
		 * @param array<string, string> $out Tab key => label.
		 */
		return (array) apply_filters( 'bookalia_form_tabs', $out );
	}

	/**
	 * Steps of the services tab that can be skipped: key => label. Add-ons can add their steps.
	 *
	 * @return array<string, string>
	 */
	public static function steps(): array {
		$out = array(
			/* translators: %s: business word, like service. */
			'service' => sprintf( __( 'Pick a %s', 'bookalia' ), bookalia_term( 'service' ) ),
			'extras'  => __( 'Extras', 'bookalia' ),
		);
		/**
		 * Steps a booking form can skip. Add-ons can add their own steps.
		 *
		 * @param array<string, string> $out Step key => label.
		 */
		return (array) apply_filters( 'bookalia_form_steps', $out );
	}

	/**
	 * Form options for the website script from shortcode attributes.
	 *
	 * @param array $atts Attributes (already through shortcode_atts).
	 * @return array
	 */
	public static function from_atts( array $atts ): array {
		$yes  = static fn( $v ): bool => in_array( strtolower( trim( (string) $v ) ), array( 'yes', '1', 'true', 'on' ), true );
		$data = array(
			'service'     => absint( $atts['service'] ?? 0 ),
			'category'    => absint( $atts['category'] ?? 0 ),
			'hideSummary' => $yes( $atts['hide_summary'] ?? '' ),
		);
		foreach ( array(
			'only_categories' => 'cat_in',
			'only_services'   => 'svc_in',
		) as $att => $key ) {
			$ids = Query::ids( $atts[ $att ] ?? '' );
			if ( $ids ) {
				$data[ $key ] = $ids;
			}
		}
		$hide = array_values( array_intersect( self::words( $atts['hide_steps'] ?? '' ), array_keys( self::steps() ) ) );
		if ( $hide ) {
			$data['hide_steps'] = array_values( array_unique( $hide ) );
		}
		/**
		 * Form options for the website script. Add-ons can add their own options and the
		 * filters of their tabs ("per").
		 *
		 * @param array $data Options.
		 * @param array $atts Shortcode attributes.
		 */
		return (array) apply_filters( 'bookalia_form_options', $data, $atts );
	}

	/**
	 * Narrow the public form data to the services tab's filters: categories (a main category
	 * brings its subcategories) and services. Add-ons can narrow by their own filters with
	 * bookalia_form_narrow. Then only the categories of the services left are kept.
	 *
	 * @param array $data Public form data (services, categories, form).
	 * @param array $want cat_in, svc_in and add-on filters (ids).
	 * @return array
	 */
	public static function narrow( array $data, array $want ): array {
		$cats = Query::ids( $want['cat_in'] ?? array() );
		$svcs = Query::ids( $want['svc_in'] ?? array() );
		$any  = false;
		foreach ( $want as $ids ) {
			if ( Query::ids( $ids ) ) {
				$any = true;
				break;
			}
		}
		if ( ! $any ) {
			return $data;
		}
		$parent = array();
		foreach ( (array) ( $data['categories'] ?? array() ) as $c ) {
			$parent[ (int) ( $c['id'] ?? 0 ) ] = (int) ( $c['parent_id'] ?? 0 );
		}
		$services = array();
		foreach ( (array) ( $data['services'] ?? array() ) as $s ) {
			$id  = (int) $s['id'];
			$cat = (int) ( $s['category_id'] ?? 0 );
			if ( $svcs && ! in_array( $id, $svcs, true ) ) {
				continue;
			}
			if ( $cats && ! in_array( $cat, $cats, true ) && ! in_array( (int) ( $parent[ $cat ] ?? 0 ), $cats, true ) ) {
				continue;
			}
			$services[] = $s;
		}
		$data['services'] = $services;
		/**
		 * Narrow the public form data by an add-on's filters.
		 *
		 * @param array $data Form data, services already narrowed by categories and services.
		 * @param array $want The filters asked for.
		 */
		$data             = (array) apply_filters( 'bookalia_form_narrow', $data, $want );
		$services         = array_values( (array) ( $data['services'] ?? array() ) );
		$form             = (array) ( $data['form'] ?? array() );
		$data['services'] = $services;
		$keep             = array();
		foreach ( $services as $s ) {
			$cat                                    = (int) ( $s['category_id'] ?? 0 );
			$keep[ $cat ]                           = true;
			$keep[ (int) ( $parent[ $cat ] ?? 0 ) ] = true;
		}
		$data['categories'] = array_values( array_filter( (array) ( $data['categories'] ?? array() ), static fn( $c ) => isset( $keep[ (int) ( $c['id'] ?? 0 ) ] ) ) );
		$data['form']       = $form;
		return $data;
	}

	/**
	 * Keys from "a, b" or an array.
	 *
	 * @param mixed $value Value.
	 * @return string[]
	 */
	private static function words( $value ): array {
		$list = is_array( $value ) ? $value : explode( ',', (string) $value );
		return array_values( array_filter( array_map( 'sanitize_key', array_map( 'trim', array_map( 'strval', $list ) ) ) ) );
	}
}
