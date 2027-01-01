<?php
/**
 * The one list of Bookalia website parts that page builders can place: blocks, WPBakery
 * elements and Divi modules all read it. Each part is a shortcode with its settings.
 *
 * @package Bookalia
 */

namespace Bookalia\Builders;

use Bookalia\Core\Migrations\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bookalia's own tables, always prepared.

/**
 * A part is an array:
 *   id       Short name, like booking-form. Blocks are bookalia/<id>.
 *   tag      The shortcode it shows.
 *   title    Name people see.
 *   text     One short line about it.
 *   icon     Dashicon name for the block editor.
 *   preview  How the editors show it: server (the real HTML), live (the website script runs
 *            in the block editor) or card (a simple box, for pages that need a private link).
 *   fields   Settings: key => array( label, type, options ). Types: text, number, switch,
 *            select, checks, a pick list (service, category) or a list of ids (services,
 *            categories). Add-ons can add pick lists with bookalia_builder_pickers and
 *            bookalia_builder_multi, and fill them with bookalia_builder_choices.
 *   divi     Divi module class (optional).
 *   block    Folder with the block.json (optional).
 *
 * Add-ons can add their parts with the bookalia_builder_elements filter.
 */
final class Catalog {

	/**
	 * Fields that take several ids ("1,2,3") and the pick list each one uses.
	 */
	public const MULTI = array(
		'categories' => 'category',
		'services'   => 'service',
	);

	/**
	 * Fields that pick one id from a list.
	 */
	public const PICKERS = array( 'service', 'category' );

	/**
	 * Parts for this request, by id.
	 *
	 * @var array<string, array>|null
	 */
	private static ?array $cache = null;

	/**
	 * Every part.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		if ( null !== self::$cache ) {
			return self::$cache;
		}
		$list = array();

		/**
		 * Filter the website parts page builders can place. Add-ons can add their own.
		 *
		 * @param array<string, array> $elements Parts by id.
		 */
		foreach ( (array) apply_filters( 'bookalia_builder_elements', self::free() ) as $id => $el ) {
			if ( ! is_array( $el ) || empty( $el['tag'] ) ) {
				continue;
			}
			$id          = sanitize_key( (string) $id );
			$list[ $id ] = array_merge(
				array(
					'id'      => $id,
					'title'   => (string) $el['tag'],
					'text'    => '',
					'icon'    => 'calendar-alt',
					'preview' => 'live',
					'fields'  => array(),
					'divi'    => '',
					'block'   => '',
				),
				$el,
				array( 'id' => $id )
			);
		}
		self::$cache = $list;
		return $list;
	}

	/**
	 * Forget the list (tests, or after modules change).
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$cache = null;
	}

	/**
	 * One part.
	 *
	 * @param string $id Part id.
	 * @return array|null
	 */
	public static function get( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * The parts in Bookalia (Free).
	 *
	 * @return array<string, array>
	 */
	private static function free(): array {
		$service = bookalia_term( 'service', 'singular', true );
		$dir     = BOOKALIA_PATH . 'blocks/';

		return array(
			'booking-form'         => array(
				'tag'    => 'bookalia_form',
				/* translators: %s: business word, like Booking. */
				'title'  => sprintf( __( '%s form', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				/* translators: %s: business word, like booking. */
				'text'   => sprintf( __( 'The full %s form with every step.', 'bookalia' ), bookalia_term( 'booking' ) ),
				'icon'   => 'calendar-alt',
				'fields' => array(
					'service'         => array( $service, 'service' ),
					'category'        => array( __( 'Category', 'bookalia' ), 'category' ),
					'hide_summary'    => array( __( 'Hide the summary', 'bookalia' ), 'switch' ),
					'only_categories' => array( __( 'Only these categories', 'bookalia' ), 'categories' ),
					/* translators: %s: business word, like services. */
					'only_services'   => array( sprintf( __( 'Only these %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ), 'services' ),
					'hide_steps'      => array( __( 'Skip these steps', 'bookalia' ), 'checks', \Bookalia\Front\FormOptions::steps() ),
				),
				'divi'   => Divi\BookingForm::class,
				'block'  => $dir . 'booking-form',
			),
			'book-button'          => array(
				'tag'     => 'bookalia_button',
				'title'   => __( 'Book button', 'bookalia' ),
				/* translators: %s: business word, like booking. */
				'text'    => sprintf( __( 'A button that opens the %s form.', 'bookalia' ), bookalia_term( 'booking' ) ),
				'icon'    => 'button',
				'preview' => 'server',
				'fields'  => array(
					'text'       => array( __( 'Button text', 'bookalia' ), 'text' ),
					'service'    => array( $service, 'service' ),
					'category'   => array( __( 'Category', 'bookalia' ), 'category' ),
					'mode'       => array( __( 'Opens', 'bookalia' ), 'select', self::modes() ),
					'style'      => array(
						__( 'Button style', 'bookalia' ),
						'select',
						array(
							'primary' => __( 'Filled', 'bookalia' ),
							'outline' => __( 'Outline', 'bookalia' ),
							'text'    => __( 'Text link', 'bookalia' ),
						),
					),
					'size'       => array(
						__( 'Size', 'bookalia' ),
						'select',
						array(
							'medium' => __( 'Medium', 'bookalia' ),
							'small'  => __( 'Small', 'bookalia' ),
							'large'  => __( 'Large', 'bookalia' ),
						),
					),
					'align'      => array(
						__( 'Align', 'bookalia' ),
						'select',
						array(
							''       => __( 'Default', 'bookalia' ),
							'left'   => __( 'Left', 'bookalia' ),
							'center' => __( 'Center', 'bookalia' ),
							'right'  => __( 'Right', 'bookalia' ),
						),
					),
					'full_width' => array( __( 'Full width', 'bookalia' ), 'switch' ),
				),
				'divi'    => Divi\BookButton::class,
				'block'   => $dir . 'book-button',
			),
			'services-grid'        => array(
				'tag'     => 'bookalia_services',
				/* translators: %s: business word, like Services. */
				'title'   => sprintf( __( '%s grid', 'bookalia' ), bookalia_term( 'service', 'plural', true ) ),
				/* translators: %s: business word, like services. */
				'text'    => sprintf( __( 'Your %s with prices and a Book button.', 'bookalia' ), bookalia_term( 'service', 'plural' ) ),
				'icon'    => 'grid-view',
				'preview' => 'server',
				'fields'  => array(
					'category' => array( __( 'Category', 'bookalia' ), 'category' ),
					'limit'    => array( __( 'How many to show', 'bookalia' ), 'number' ),
					'text'     => array( __( 'Button text', 'bookalia' ), 'text' ),
					'mode'     => array( __( 'Book opens', 'bookalia' ), 'select', self::modes() ),
				),
				'divi'    => Divi\ServicesGrid::class,
				'block'   => $dir . 'services-grid',
			),
			'customer-portal'      => array(
				'tag'   => 'bookalia_portal',
				'title' => sprintf( /* translators: %s: business word, like service or client. */ __( '%s portal', 'bookalia' ), bookalia_term( 'customer', 'singular', true ) ),
				/* translators: %s: business word, like bookings. */
				'text'  => sprintf( __( 'Sign in, see %s and account details.', 'bookalia' ), bookalia_term( 'booking', 'plural' ) ),
				'icon'  => 'id-alt',
				'divi'  => Divi\CustomerPortal::class,
				'block' => $dir . 'customer-portal',
			),
			'login'                => array(
				'tag'   => 'bookalia_login',
				'title' => __( 'Login', 'bookalia' ),
				'text'  => __( 'The sign in form.', 'bookalia' ),
				'icon'  => 'lock',
				'divi'  => Divi\Login::class,
				'block' => $dir . 'login',
			),
			'register'             => array(
				'tag'   => 'bookalia_register',
				'title' => __( 'Register', 'bookalia' ),
				'text'  => __( 'The form to make an account.', 'bookalia' ),
				'icon'  => 'admin-users',
				'divi'  => Divi\Register::class,
				'block' => $dir . 'register',
			),
			'reset-password'       => array(
				'tag'   => 'bookalia_reset_password',
				'title' => __( 'Reset password', 'bookalia' ),
				'text'  => __( 'The form to set a new password.', 'bookalia' ),
				'icon'  => 'unlock',
				'divi'  => Divi\ResetPassword::class,
				'block' => $dir . 'reset-password',
			),
			'account-icon'         => array(
				'tag'     => 'bookalia_account',
				'title'   => __( 'Account icon', 'bookalia' ),
				'text'    => __( 'A link to the account, or to sign in.', 'bookalia' ),
				'icon'    => 'admin-users',
				'preview' => 'server',
				'fields'  => array(
					'text' => array( __( 'Text (optional)', 'bookalia' ), 'text' ),
				),
				'divi'    => Divi\AccountIcon::class,
				'block'   => $dir . 'account-icon',
			),
			'booking-confirmation' => array(
				'tag'     => 'bookalia_confirmation',
				/* translators: %s: business word, like Booking. */
				'title'   => sprintf( __( '%s confirmation', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				/* translators: %s: business word, like booking. */
				'text'    => sprintf( __( 'Shows the %s from its private link.', 'bookalia' ), bookalia_term( 'booking' ) ),
				'icon'    => 'yes-alt',
				'preview' => 'card',
				'divi'    => Divi\BookingConfirmation::class,
				'block'   => $dir . 'booking-confirmation',
			),
			'reschedule'           => array(
				'tag'     => 'bookalia_reschedule',
				'title'   => __( 'Reschedule', 'bookalia' ),
				/* translators: %s: business word, like booking. */
				'text'    => sprintf( __( 'Lets people move a %s from its private link.', 'bookalia' ), bookalia_term( 'booking' ) ),
				'icon'    => 'update',
				'preview' => 'card',
				'divi'    => Divi\Reschedule::class,
				'block'   => $dir . 'reschedule',
			),
			'cancel'               => array(
				'tag'     => 'bookalia_cancel',
				/* translators: %s: business word, like booking. */
				'title'   => sprintf( __( 'Cancel %s', 'bookalia' ), bookalia_term( 'booking' ) ),
				/* translators: %s: business word, like booking. */
				'text'    => sprintf( __( 'Lets people cancel a %s from its private link.', 'bookalia' ), bookalia_term( 'booking' ) ),
				'icon'    => 'dismiss',
				'preview' => 'card',
				'divi'    => Divi\Cancel::class,
				'block'   => $dir . 'cancel',
			),
			'business-info'        => array(
				'tag'     => 'bookalia_business_info',
				'title'   => __( 'Opening hours and address', 'bookalia' ),
				'text'    => __( 'Your opening hours, address and phone.', 'bookalia' ),
				'icon'    => 'location',
				'preview' => 'server',
				'fields'  => array(
					'show'       => array(
						__( 'Show', 'bookalia' ),
						'select',
						array(
							''        => __( 'Hours and address', 'bookalia' ),
							'hours'   => __( 'Opening hours only', 'bookalia' ),
							'contact' => __( 'Address and phone only', 'bookalia' ),
						),
					),
					'directions' => array( __( 'Add a Get directions button', 'bookalia' ), 'switch' ),
				),
				'divi'    => Divi\BusinessInfo::class,
				'block'   => $dir . 'business-info',
			),
			'link-page'            => array(
				'tag'    => 'bookalia_link_page',
				'title'  => sprintf( /* translators: %s: business word, like service or client. */ __( '%s link page', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
				/* translators: 1: business word, like booking. 2: business word, like services. */
				'text'   => sprintf( __( 'Your name, a %1$s button, your %2$s and opening hours.', 'bookalia' ), bookalia_term( 'booking' ), bookalia_term( 'service', 'plural' ) ),
				'icon'   => 'admin-links',
				'fields' => array(
					'header'  => array(
						__( 'Name and logo', 'bookalia' ),
						'select',
						array(
							''   => __( 'Show', 'bookalia' ),
							'no' => __( 'Hide', 'bookalia' ),
						),
					),
					'buttons' => array(
						bookalia_term( 'service', 'plural', true ),
						'select',
						array(
							''   => __( 'Show', 'bookalia' ),
							'no' => __( 'Hide', 'bookalia' ),
						),
					),
					'info'    => array(
						__( 'Opening hours and address', 'bookalia' ),
						'select',
						array(
							''   => __( 'Show', 'bookalia' ),
							'no' => __( 'Hide', 'bookalia' ),
						),
					),
				),
				'divi'   => Divi\LinkPage::class,
				'block'  => $dir . 'link-page',
			),
		);
	}

	/**
	 * How a button opens the form.
	 *
	 * @return array<string, string>
	 */
	public static function modes(): array {
		return array(
			''      => __( 'As in Settings', 'bookalia' ),
			'popup' => __( 'A popup', 'bookalia' ),
			/* translators: %s: business word, like booking. */
			'page'  => sprintf( __( 'The %s page', 'bookalia' ), bookalia_term( 'booking' ) ),
		);
	}

	/**
	 * Field types that pick one id from a list. Add-ons can add their own lists.
	 *
	 * @return string[]
	 */
	public static function pickers(): array {
		/**
		 * Field types that pick one id from a list (filled by bookalia_builder_choices).
		 *
		 * @param string[] $types Types.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'bookalia_builder_pickers', self::PICKERS ) ) );
	}

	/**
	 * Field types that take several ids ("1,2,3") and the pick list each one uses.
	 *
	 * @return array<string, string>
	 */
	public static function multi(): array {
		/**
		 * Field types that take several ids, and the pick list each one uses.
		 *
		 * @param array<string, string> $types Type => pick list.
		 */
		return array_map( 'strval', (array) apply_filters( 'bookalia_builder_multi', self::MULTI ) );
	}

	/**
	 * Clean settings: only known keys, and each value checked for its type.
	 *
	 * @param array $el   Part.
	 * @param array $atts Raw settings.
	 * @return array<string, string> Settings that are set.
	 */
	public static function clean( array $el, array $atts ): array {
		$out     = array();
		$pickers = self::pickers();
		$multi   = self::multi();
		foreach ( (array) $el['fields'] as $key => $field ) {
			if ( ! isset( $atts[ $key ] ) || is_array( $atts[ $key ] ) || is_object( $atts[ $key ] ) ) {
				continue;
			}
			$raw   = trim( (string) $atts[ $key ] );
			$type  = (string) ( $field[1] ?? 'text' );
			$value = '';
			if ( 'number' === $type || in_array( $type, $pickers, true ) ) {
				$value = absint( $raw ) > 0 ? (string) absint( $raw ) : '';
			} elseif ( 'switch' === $type ) {
				$value = in_array( strtolower( $raw ), array( 'yes', 'on', '1', 'true' ), true ) ? 'yes' : '';
			} elseif ( 'select' === $type ) {
				$value = array_key_exists( $raw, (array) ( $field[2] ?? array() ) ) ? $raw : '';
			} elseif ( isset( $multi[ $type ] ) ) {
				$value = implode( ',', \Bookalia\Front\Query::ids( $raw ) );
			} elseif ( 'checks' === $type ) {
				$keys  = array_map( 'sanitize_key', array_map( 'trim', explode( ',', $raw ) ) );
				$value = implode( ',', array_values( array_intersect( $keys, array_keys( (array) ( $field[2] ?? array() ) ) ) ) );
			} else {
				$value = sanitize_text_field( $raw );
			}
			if ( '' !== $value ) {
				$out[ $key ] = $value;
			}
		}
		return $out;
	}

	/**
	 * The shortcode text for a part and its settings.
	 *
	 * @param array $el   Part.
	 * @param array $atts Raw settings.
	 * @return string
	 */
	public static function shortcode( array $el, array $atts ): string {
		$parts = array();
		foreach ( self::clean( $el, $atts ) as $key => $value ) {
			// Shortcode text cannot hold these characters.
			$value   = str_replace( array( '[', ']', '"' ), '', $value );
			$parts[] = $key . '="' . esc_attr( $value ) . '"';
		}
		return '[' . $el['tag'] . ( $parts ? ' ' . implode( ' ', $parts ) : '' ) . ']';
	}

	/**
	 * Show a part: the same HTML as its shortcode.
	 *
	 * @param string $id   Part id.
	 * @param array  $atts Raw settings.
	 * @return string
	 */
	public static function render( string $id, array $atts ): string {
		$el = self::get( $id );
		if ( ! $el || ! shortcode_exists( (string) $el['tag'] ) ) {
			return '';
		}
		if ( 'server' !== $el['preview'] && self::in_builder_preview() ) {
			return self::card( $el );
		}
		return do_shortcode( self::shortcode( $el, $atts ) );
	}

	/**
	 * Whether a page builder is drawing a preview now (Divi's builder, WPBakery's front editor).
	 * The website script does not run there, so script-drawn parts show a simple box.
	 *
	 * @return bool
	 */
	public static function in_builder_preview(): bool {
		$preview = false;
		if ( function_exists( 'et_core_is_fb_enabled' ) && et_core_is_fb_enabled() ) {
			$preview = true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only picks how a preview looks.
		$action = isset( $_POST['action'] ) ? sanitize_key( wp_unslash( $_POST['action'] ) ) : '';
		if ( wp_doing_ajax() && in_array( $action, array( 'et_fb_ajax_render_shortcode', 'vc_load_shortcode', 'vc_edit_form' ), true ) ) {
			$preview = true;
		}
		if ( function_exists( 'vc_is_inline' ) && vc_is_inline() ) {
			$preview = true;
		}

		/**
		 * Whether a page builder preview is being drawn.
		 *
		 * @param bool $preview Preview or not.
		 */
		return (bool) apply_filters( 'bookalia_builder_preview', $preview );
	}

	/**
	 * A simple box with the part's name, for editors where the website script does not run.
	 *
	 * @param array $el Part.
	 * @return string
	 */
	public static function card( array $el ): string {
		return sprintf(
			'<div class="bookalia-builder-card" style="padding:24px 16px;border:1px dashed #b9b6d3;border-radius:12px;text-align:center;line-height:1.5"><strong>%1$s</strong><br><span style="opacity:.75">%2$s</span><br><small style="opacity:.6">%3$s</small></div>',
			esc_html( (string) $el['title'] ),
			esc_html( (string) $el['text'] ),
			esc_html__( 'You see the real thing on the live page.', 'bookalia' )
		);
	}

	/**
	 * Lists to pick from: services and categories (id and name). Add-ons can add their lists.
	 *
	 * @return array<string, array<int, array{id: int, name: string}>>
	 */
	public static function choices(): array {
		$out = array();
		foreach ( array(
			'service'  => 'services',
			'category' => 'categories',
		) as $type => $table ) {
			$out[ $type ] = self::rows( $table );
		}

		/**
		 * Filter the lists the builders offer.
		 *
		 * @param array $choices Lists by type.
		 */
		return (array) apply_filters( 'bookalia_builder_choices', $out );
	}

	/**
	 * Categories in the owner's order, each subcategory right after its main category as "Main › Sub".
	 *
	 * @return array<int, array{id: int, name: string}>
	 */
	private static function category_rows(): array {
		$items = ( new \Bookalia\Services\CategoryRepository() )->list()['items'];
		$names = array_column( $items, 'name', 'id' );
		$out   = array();
		foreach ( $items as $c ) {
			if ( ! $c['parent_id'] || ! isset( $names[ $c['parent_id'] ] ) ) {
				$out[] = array(
					'id'   => (int) $c['id'],
					'name' => (string) $c['name'],
				);
				foreach ( $items as $sub ) {
					if ( (int) $sub['parent_id'] === (int) $c['id'] ) {
						$out[] = array(
							'id'   => (int) $sub['id'],
							/* translators: 1: main category, 2: subcategory. */
							'name' => sprintf( __( '%1$s › %2$s', 'bookalia' ), $c['name'], $sub['name'] ),
						);
					}
				}
			}
		}
		return array_slice( $out, 0, 300 );
	}

	/**
	 * Id and name of active rows in a Bookalia table. Add-ons can use it for their lists.
	 *
	 * @param string $table Table name without prefix.
	 * @return array<int, array{id: int, name: string}>
	 */
	public static function rows( string $table ): array {
		global $wpdb;
		if ( ! Schema::exists( $table ) ) {
			return array();
		}
		if ( 'categories' === $table ) {
			return self::category_rows();
		}
		$rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, name FROM %i WHERE status = %s ORDER BY name LIMIT 300', Schema::table( $table ), 'active' ), ARRAY_A );
		$out  = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'id'   => (int) $r['id'],
				'name' => (string) $r['name'],
			);
		}
		return $out;
	}

	/**
	 * Pick lists as value => label, with the empty choice first. Same names get their id.
	 *
	 * @param string $type    A pick list, like service or category.
	 * @param array  $choices From choices().
	 * @return array<string, string>
	 */
	public static function options_for( string $type, array $choices ): array {
		$out   = array( '' => self::none( $type ) );
		$names = array();
		foreach ( (array) ( $choices[ $type ] ?? array() ) as $c ) {
			$names[] = (string) $c['name'];
		}
		$counts = array_count_values( $names );
		foreach ( (array) ( $choices[ $type ] ?? array() ) as $c ) {
			$name                     = (string) $c['name'];
			$out[ (string) $c['id'] ] = ( $counts[ $name ] ?? 0 ) > 1 ? $name . ' (#' . (int) $c['id'] . ')' : $name;
		}
		return $out;
	}

	/**
	 * The empty choice of a pick list.
	 *
	 * @param string $type Type.
	 * @return string
	 */
	public static function none( string $type ): string {
		return 'category' === $type ? __( 'All categories', 'bookalia' ) : __( 'Let them choose', 'bookalia' );
	}

	/**
	 * What the block editor script needs: each part with its settings.
	 *
	 * @return array<int, array>
	 */
	public static function for_js(): array {
		$out     = array();
		$pickers = self::pickers();
		foreach ( self::all() as $el ) {
			if ( '' === (string) $el['block'] ) {
				continue;
			}
			$fields = array();
			foreach ( (array) $el['fields'] as $key => $f ) {
				$type    = (string) ( $f[1] ?? 'text' );
				$options = array();
				foreach ( (array) ( $f[2] ?? array() ) as $value => $label ) {
					$options[] = array(
						'value' => (string) $value,
						'label' => (string) $label,
					);
				}
				$fields[] = array(
					'key'     => (string) $key,
					'label'   => (string) $f[0],
					'type'    => $type,
					'options' => $options,
					'none'    => in_array( $type, $pickers, true ) ? self::none( $type ) : '',
				);
			}
			$out[] = array(
				'id'      => $el['id'],
				'name'    => 'bookalia/' . $el['id'],
				'tag'     => $el['tag'],
				'title'   => $el['title'],
				'text'    => $el['text'],
				'preview' => $el['preview'],
				'fields'  => $fields,
			);
		}
		return $out;
	}
}
