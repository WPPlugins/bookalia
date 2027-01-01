<?php
/**
 * Industry presets: the settings that fit a kind of business.
 *
 * @package Bookalia
 */

namespace Bookalia\Setup;

use Bookalia\Admin\Appearance;
use Bookalia\Bookings\BookingRules;
use Bookalia\Bookings\FormFields;
use Bookalia\Core\Capabilities;
use Bookalia\Core\Modules\Registry;
use Bookalia\Core\Plugin;
use Bookalia\Core\Settings;
use Bookalia\Front\FormSettings;
use Bookalia\I18n\Terms;
use Bookalia\Locations\BusinessPlace;
use Bookalia\Notifications\Templates;
use Bookalia\Options\BookingDefaults;
use Bookalia\Services\CategoryRepository;
use Bookalia\Services\Places;
use Bookalia\Services\ServiceRepository;

defined( 'ABSPATH' ) || exit;

/**
 * Each industry is one data file in bookalia/presets/ with two parts: `settings` and `demo`.
 *
 * Choosing an industry applies the settings part only: words, booking rules, defaults for new
 * services, form steps, suggested form fields, customer messages, reminder times, opening hours,
 * features and the accent colour. It adds no services, staff, customers or bookings, and never
 * deletes anything. The settings it changes are kept in a snapshot first, so one Undo puts them
 * back. The demo part is only used by DemoData, from the separate "Add demo data" button.
 */
final class Presets {

	public const TYPE_OPTION     = 'bookalia_business_type';
	public const SAMPLE_OPTION   = 'bookalia_preset_samples';
	public const WORDS_OPTION    = 'bookalia_preset_words';
	public const STATE_OPTION    = 'bookalia_preset_state';
	public const SNAPSHOT_OPTION = 'bookalia_preset_snapshot';

	/**
	 * Kinds of marked rows, in the order they are removed. Services and categories come from
	 * presets made before demo data had its own button.
	 */
	private const KINDS = array( 'services', 'categories', 'form_fields' );

	/**
	 * Loaded presets per locale.
	 *
	 * @var array<string, array>
	 */
	private static array $cache = array();

	/**
	 * Hook in.
	 *
	 * @return void
	 */
	public static function register(): void {
		add_filter( 'bookalia_service_items', array( self::class, 'mark_services' ) );
	}

	/**
	 * Groups of industries, in the order the picker shows them.
	 *
	 * @return array<string, string>
	 */
	public static function groups(): array {
		/**
		 * Filter the industry groups.
		 *
		 * @param array<string, string> $groups id => name.
		 */
		return (array) apply_filters(
			'bookalia_preset_groups',
			array(
				'beauty'       => __( 'Beauty and wellness', 'bookalia' ),
				'fitness'      => __( 'Fitness and sport', 'bookalia' ),
				'health'       => __( 'Health and care', 'bookalia' ),
				'education'    => __( 'Lessons and coaching', 'bookalia' ),
				'professional' => __( 'Professional services', 'bookalia' ),
				'events'       => __( 'Events and creative', 'bookalia' ),
				'home'         => __( 'Home and repairs', 'bookalia' ),
			)
		);
	}

	/**
	 * Every preset, keyed by id, in group order.
	 *
	 * @return array<string, array>
	 */
	public static function all(): array {
		$locale = function_exists( 'determine_locale' ) ? \Bookalia\I18n\Languages::current() : 'en_US';
		if ( isset( self::$cache[ $locale ] ) ) {
			return self::$cache[ $locale ];
		}
		$list = array();
		foreach ( (array) glob( dirname( __DIR__, 2 ) . '/presets/*.php' ) as $file ) {
			$preset = include $file;
			if ( is_array( $preset ) ) {
				$preset['id'] = sanitize_key( basename( (string) $file, '.php' ) );
				$list[]       = $preset;
			}
		}
		/**
		 * Filter the industry presets. Other plugins can add presets or change their settings.
		 *
		 * @param array[] $list Presets, each from one data file.
		 */
		$list  = (array) apply_filters( 'bookalia_presets', $list );
		$order = array_flip( array_keys( self::groups() ) );
		$clean = array();
		foreach ( $list as $preset ) {
			$preset = self::normalise( (array) $preset );
			if ( '' !== $preset['id'] && isset( $order[ $preset['group'] ] ) ) {
				$clean[ $preset['id'] ] = $preset;
			}
		}
		uasort(
			$clean,
			static function ( array $a, array $b ) use ( $order ): int {
				return array( $order[ $a['group'] ], $a['sort'], $a['name'] ) <=> array( $order[ $b['group'] ], $b['sort'], $b['name'] );
			}
		);
		self::$cache[ $locale ] = $clean;
		return $clean;
	}

	/**
	 * Forget the loaded presets, for tests.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$cache = array();
	}

	/**
	 * One preset.
	 *
	 * @param string $id Preset id.
	 * @return array|null
	 */
	public static function find( string $id ): ?array {
		$all = self::all();
		return $all[ $id ] ?? null;
	}

	/**
	 * The business type picked last, or an empty string.
	 *
	 * @return string
	 */
	public static function current(): string {
		$id = (string) get_option( self::TYPE_OPTION, '' );
		return null !== self::find( $id ) ? $id : '';
	}

	/**
	 * Pick a business type and set up what fits it. Only settings change, plus suggested form
	 * fields the owner can delete. Applying the same type again changes nothing more.
	 *
	 * @param string $id   Preset id.
	 * @param array  $what words (bool): use the type's words. Default true.
	 * @return array{changes: array[], form_fields: int, words: int}|null Null when there is no such preset.
	 */
	public static function apply( string $id, array $what = array() ): ?array {
		$preset = self::find( $id );
		if ( ! $preset ) {
			return null;
		}
		$snapshot = self::snapshot();
		$set      = $preset['settings'];
		$changes  = array();
		$fields   = array();
		$words    = 0;

		update_option( self::TYPE_OPTION, $id, false );
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();

		if ( $what['words'] ?? true ) {
			$words = self::apply_words( $set['words'] );
			if ( $words ) {
				$changes[] = self::change( 'words', self::words_text( $set['words'] ) );
			}
		}

		self::apply_rules( $set );
		$changes[] = self::change( 'rules', self::rules_text( $set['rules'] ) );

		self::apply_service_defaults( $set );
		$changes[] = self::change( 'service', self::service_text( $set ) );

		$steps = self::apply_form( $set['form'] );
		if ( $steps ) {
			$changes[] = self::change( 'form', implode( ' > ', $steps ) );
		}

		$fields = self::add_fields( array_merge( $set['fields'], $set['customer_fields'] ) );
		if ( $fields ) {
			$changes[] = self::change(
				'fields',
				/* translators: %d: number of questions. */
				sprintf( _n( '%d question added to the form. You can change or delete it in Form fields.', '%d questions added to the form. You can change or delete them in Form fields.', count( $fields ), 'bookalia' ), count( $fields ) )
			);
		}

		// Customer messages need the same right here as in Notifications.
		if ( Capabilities::can_share_bookings() ) {
			$changes[] = self::change( 'messages', self::apply_messages( $set ) );
		}

		$hours = self::apply_hours( $set['hours'], $state );
		if ( null !== $hours ) {
			$state['hours'] = $hours;
			$changes[]      = self::change( 'hours', self::hours_text( $set['hours'] ) );
		}

		$on = self::apply_modules( $set );
		if ( $on ) {
			$changes[] = self::change(
				'modules',
				/* translators: %s: feature names. */
				sprintf( __( 'Switched on: %s', 'bookalia' ), implode( ', ', $on ) )
			);
		}

		$accent = self::apply_look( $set['look'], $state );
		if ( '' !== $accent ) {
			$state['accent'] = $accent;
			$changes[]       = self::change( 'look', __( 'Brand colour set to fit this type. Change it in Settings, Look.', 'bookalia' ) );
		}
		update_option( self::STATE_OPTION, $state, false );

		$snapshot['fields'] = $fields;
		update_option( self::SNAPSHOT_OPTION, $snapshot, false );

		$added = array(
			'changes'     => $changes,
			'notes'       => self::notes( $preset ),
			'form_fields' => count( $fields ),
			'words'       => $words,
		);

		/**
		 * After a business type is picked. Only settings change here; demo data has its own
		 * button and the bookalia_demo_added action.
		 *
		 * @param array $preset The preset.
		 * @param array $added  What changed.
		 */
		do_action( 'bookalia_preset_applied', $preset, $added );
		return $added;
	}

	/**
	 * Whether the last apply can be undone.
	 *
	 * @return bool
	 */
	public static function can_undo(): bool {
		$snap = get_option( self::SNAPSHOT_OPTION, array() );
		return is_array( $snap ) && ! empty( $snap['options'] );
	}

	/**
	 * Put back the settings from before the last apply. Questions it added go again (answers on
	 * bookings stay). Nothing else is touched.
	 *
	 * @return bool False when there is nothing to undo.
	 */
	public static function undo(): bool {
		$snap = get_option( self::SNAPSHOT_OPTION, array() );
		if ( ! is_array( $snap ) || empty( $snap['options'] ) ) {
			return false;
		}
		$rules = Settings::option_name( BookingRules::MODULE );
		$now   = get_option( $rules, array() );
		$keep  = array_intersect_key( is_array( $now ) ? $now : array(), array_flip( BookingRules::AUTO_COMPLETE ) );
		foreach ( (array) $snap['options'] as $name => $value ) {
			if ( in_array( $name, array( Templates::PRESET_OPTION, Templates::OFFSETS_OPTION ), true ) && ! Capabilities::can_share_bookings() ) {
				continue; // Customer messages need their own right.
			}
			if ( $rules === $name ) {
				// A business type never changes these, so neither does going back.
				$value = array_diff_key( (array) $value, array_flip( BookingRules::AUTO_COMPLETE ) ) + $keep;
				$value = $value ? $value : null;
			}
			if ( null === $value ) {
				delete_option( (string) $name );
				if ( $rules === $name ) {
					BookingRules::changed( $now, array() );
				}
			} else {
				update_option( (string) $name, $value, Terms::OPTION === $name );
			}
		}
		$hours = (array) ( $snap['hours'] ?? array() );
		if ( ! empty( $hours['location'] ) ) {
			BusinessPlace::save_hours( (array) ( $hours['hours'] ?? array() ), false );
		}
		// Each service had its own time to book ahead, also when it was the same as the type's.
		( new \Bookalia\Services\ServiceRepository() )->set_notices( (array) ( $snap['notice'] ?? array() ) );
		$form = new FormFields();
		foreach ( array_map( 'intval', (array) ( $snap['fields'] ?? array() ) ) as $field ) {
			if ( $field && $form->find( $field ) ) {
				$form->delete( $field );
			}
		}
		delete_option( self::SNAPSHOT_OPTION );
		return true;
	}

	/**
	 * The settings an apply can change, as they are now.
	 *
	 * @return array{options: array, hours: array, fields: int[], at: int}
	 */
	private static function snapshot(): array {
		$names   = array(
			Terms::OPTION,
			self::WORDS_OPTION,
			self::TYPE_OPTION,
			self::STATE_OPTION,
			self::SAMPLE_OPTION,
			Settings::option_name( BookingRules::MODULE ),
			Settings::option_name( BookingDefaults::MODULE ),
			Settings::option_name( FormSettings::MODULE ),
			Settings::option_name( Appearance::MODULE ),
			Templates::PRESET_OPTION,
			Templates::OFFSETS_OPTION,
			Registry::OPTION,
		);
		$missing = new \stdClass();
		$options = array();
		foreach ( $names as $name ) {
			$value            = get_option( $name, $missing );
			$options[ $name ] = $value === $missing ? null : $value;
		}
		$location = self::location();
		return array(
			'options' => $options,
			'hours'   => $location ? array(
				'location' => (int) $location['id'],
				'hours'    => self::hour_rows( (array) ( $location['hours'] ?? array() ) ),
			) : array(),
			'fields'  => array(),
			'notice'  => ( new \Bookalia\Services\ServiceRepository() )->notices(),
			'at'      => time(),
		);
	}

	/**
	 * One line of the summary.
	 *
	 * @param string $area Area key.
	 * @param string $text What changed.
	 * @return array{area: string, label: string, text: string}
	 */
	private static function change( string $area, string $text ): array {
		$labels = array(
			'words'    => __( 'Words', 'bookalia' ),
			/* translators: %s: business word, like booking or appointment. */
			'rules'    => sprintf( __( '%s rules', 'bookalia' ), bookalia_term( 'booking', 'singular', true ) ),
			/* translators: %s: business word, like service or lesson. */
			'service'  => sprintf( __( 'New %s', 'bookalia' ), bookalia_term( 'service', 'plural' ) ),
			'form'     => __( 'Booking form steps', 'bookalia' ),
			'fields'   => __( 'Form fields', 'bookalia' ),
			'messages' => __( 'Messages and reminders', 'bookalia' ),
			'hours'    => __( 'Opening hours', 'bookalia' ),
			'modules'  => __( 'Features', 'bookalia' ),
			'look'     => __( 'Look', 'bookalia' ),
		);
		return array(
			'area'  => $area,
			'label' => $labels[ $area ] ?? $area,
			'text'  => $text,
		);
	}

	/**
	 * Use the preset's words where the owner has not typed their own. The words are not saved
	 * as text: Terms looks them up in the current language, so they follow the language.
	 *
	 * @param array $words key => array( singular, plural ).
	 * @return int How many words changed.
	 */
	private static function apply_words( array $words ): int {
		$before = Terms::all();
		$custom = Terms::custom();
		$keys   = array();
		$clear  = array();
		foreach ( $custom as $key => $own ) {
			if ( empty( $words[ $key ]['singular'] ) && empty( $words[ $key ]['plural'] ) ) {
				continue;
			}
			// The owner's own word stays.
			if ( '' !== $own['singular'] || '' !== $own['plural'] ) {
				continue;
			}
			$keys[]        = $key;
			$clear[ $key ] = array(
				'singular' => '',
				'plural'   => '',
			);
		}
		Terms::save( $clear );
		Terms::use_preset( $keys );
		$after   = Terms::all();
		$changed = 0;
		foreach ( $after as $key => $row ) {
			if ( ( $before[ $key ] ?? null ) !== $row ) {
				++$changed;
			}
		}
		return $changed;
	}

	/**
	 * Booking rules: how early and how far ahead, time steps, cancel window and approval.
	 *
	 * @param array $set Settings part.
	 * @return void
	 */
	private static function apply_rules( array $set ): void {
		$r    = $set['rules'];
		$step = in_array( $r['step'], BookingRules::STEPS, true ) ? (string) $r['step'] : '15';
		Plugin::instance()->settings()->update(
			BookingRules::MODULE,
			array(
				'earliest_min' => $r['lead'],
				'latest_days'  => $r['ahead'],
				'step_min'     => $step,
				'cancel_hours' => $r['cancel'],
				'new_status'   => $r['approve'] ? 'pending' : 'confirmed',
			)
		);
	}

	/**
	 * What new services start with: length, free time, where and notice times.
	 *
	 * @param array $set Settings part.
	 * @return void
	 */
	private static function apply_service_defaults( array $set ): void {
		BookingDefaults::all();
		Plugin::instance()->settings()->update(
			BookingDefaults::MODULE,
			array(
				'service_length' => $set['service']['length'],
				'buffer_before'  => $set['service']['before'],
				'buffer_after'   => $set['service']['after'],
				'service_place'  => $set['places'][0] ?? Places::BUSINESS,
				'notice_min'     => $set['rules']['lead'],
				'reschedule_min' => $set['rules']['reschedule'] * 60,
				'cancel_min'     => $set['rules']['cancel'] * 60,
			)
		);
	}

	/**
	 * Booking form steps and what it shows. Steps this site does not have are left out.
	 *
	 * @param array $form Form part.
	 * @return string[] Names of the steps, in order.
	 */
	private static function apply_form( array $form ): array {
		$list  = FormSettings::step_list();
		$steps = array_values( array_filter( $form['steps'], static fn( $k ) => isset( $list[ $k ] ) ) );
		// Steps the preset does not name stay in: at the end.
		foreach ( array_keys( $list ) as $key ) {
			if ( ! in_array( $key, $steps, true ) ) {
				$steps[] = $key;
			}
		}
		$order = FormSettings::clean_order( $steps );
		if ( '' !== FormSettings::order_problem( $order ) ) {
			$order = '';
		}
		// The normal order is saved as empty, so steps added later still find their place.
		if ( implode( ',', array_slice( array_keys( $list ), 0, count( $steps ) ) ) === $order ) {
			$order = '';
		}
		FormSettings::all();
		Plugin::instance()->settings()->update(
			FormSettings::MODULE,
			array(
				'step_order'  => $order,
				'show_prices' => $form['prices'],
				'show_extras' => $form['extras'],
			)
		);
		$names = array();
		foreach ( '' !== $order ? explode( ',', $order ) : array_keys( $list ) as $key ) {
			if ( isset( $list[ $key ] ) ) {
				$names[] = (string) $list[ $key ];
			}
		}
		return $names;
	}

	/**
	 * Add suggested questions that are not on the form yet. They are marked so they can be
	 * found again, and they are the owner's to change or delete.
	 *
	 * @param array $questions Questions.
	 * @return int[] Ids of the questions added.
	 */
	private static function add_fields( array $questions ): array {
		$marked   = self::marked();
		$fields   = new FormFields();
		$existing = array_map( 'mb_strtolower', wp_list_pluck( $fields->all(), 'label' ) );
		$added    = array();
		foreach ( $questions as $question ) {
			if ( $fields->count() >= FormFields::MAX_FIELDS || in_array( mb_strtolower( $question['label'] ), $existing, true ) ) {
				continue;
			}
			list( $clean, $errors ) = FormFields::clean( $question );
			if ( $errors ) {
				continue;
			}
			$id = $fields->save( $clean );
			if ( $id ) {
				$marked['form_fields'][] = $id;
				$existing[]              = mb_strtolower( $question['label'] );
				$added[]                 = $id;
			}
		}
		update_option( self::SAMPLE_OPTION, $marked, false );
		return $added;
	}

	/**
	 * Customer message wording and reminder times. The owner's own edited messages always win,
	 * and a reminder the owner has written keeps its time, so its words still fit.
	 *
	 * @param array $set Settings part.
	 * @return string What changed.
	 */
	private static function apply_messages( array $set ): string {
		update_option( Templates::PRESET_OPTION, $set['messages'], false );
		$saved   = get_option( Templates::OPTION, array() );
		$saved   = is_array( $saved ) ? $saved : array();
		$offsets = Templates::offsets();
		$times   = array();
		foreach ( array( 'remind', 'remind2' ) as $i => $event ) {
			$minutes = (int) ( $set['reminders'][ $i ] ?? 0 );
			if ( $minutes > 0 && empty( $saved[ $event ]['customer'] ) ) {
				$offsets[ $event ] = $minutes;
			}
			$times[] = Templates::duration( $offsets[ $event ] );
		}
		update_option( Templates::OFFSETS_OPTION, $offsets, false );
		/* translators: 1: first reminder time, like "1 day", 2: second reminder time, like "2 hours". */
		return sprintf( __( 'Messages use words that fit. Reminders go %1$s and %2$s before.', 'bookalia' ), $times[0], $times[1] );
	}

	/**
	 * Opening hours, only when the business has none yet or still has the hours an earlier
	 * type set. Hours the owner set stay.
	 *
	 * @param array $hours days, open, close.
	 * @param array $state What earlier types set.
	 * @return array|null The hours set, or null when they stay.
	 */
	private static function apply_hours( array $hours, array $state ): ?array {
		$rows = array();
		foreach ( str_split( $hours['days'] ) as $day => $open ) {
			if ( '1' === $open ) {
				$rows[] = array(
					'weekday' => $day,
					'start'   => $hours['open'],
					'end'     => $hours['close'],
				);
			}
		}
		if ( ! $rows ) {
			return null;
		}
		$location = self::location();
		$now      = $location ? self::hour_rows( (array) ( $location['hours'] ?? array() ) ) : array();
		if ( $now && ( $state['hours'] ?? null ) !== $now ) {
			return null;
		}
		BusinessPlace::save_hours( $rows, false );
		return $rows;
	}

	/**
	 * Switch on the features the type uses and suggests, when they are installed. Nothing is
	 * switched off.
	 *
	 * @param array $set Settings part.
	 * @return string[] Names of the features switched on now.
	 */
	private static function apply_modules( array $set ): array {
		$registry = Plugin::instance()->modules();
		$on       = array();
		foreach ( array_unique( array_merge( $set['modules'], $set['suggest'] ) ) as $id ) {
			if ( ! $registry->available( $id ) || $registry->is_enabled( $id ) ) {
				continue;
			}
			if ( $registry->enable( $id ) ) {
				$on[] = (string) ( $registry->get( $id )['name'] ?? $id );
			}
		}
		return $on;
	}

	/**
	 * The brand colour, only while it is the usual one or the one an earlier type set.
	 *
	 * @param array $look  Look part.
	 * @param array $state What earlier types set.
	 * @return string The colour set, or an empty string.
	 */
	private static function apply_look( array $look, array $state ): string {
		$accent = (string) ( $look['accent'] ?? '' );
		if ( '' === $accent ) {
			return '';
		}
		$now     = strtoupper( (string) Plugin::instance()->settings()->get( Appearance::MODULE, 'accent' ) );
		$default = strtoupper( (string) ( Appearance::schema()['accent']['default'] ?? '' ) );
		if ( strtoupper( $accent ) === $now || ( $now !== $default && strtoupper( (string) ( $state['accent'] ?? '' ) ) !== $now ) ) {
			return '';
		}
		Plugin::instance()->settings()->update( Appearance::MODULE, array( 'accent' => $accent ) );
		return $accent;
	}

	/**
	 * Short plain-text notes shown with a preset, like a tip about a feature that suits the type.
	 * Empty unless another plugin adds some.
	 *
	 * @param array $preset Preset.
	 * @return string[]
	 */
	public static function notes( array $preset ): array {
		/**
		 * Filters the short notes shown with a business type. Plain text only.
		 *
		 * @param string[] $notes  Notes.
		 * @param array    $preset Preset.
		 */
		return array_values( array_map( 'strval', (array) apply_filters( 'bookalia_preset_notes', array(), $preset ) ) );
	}

	/**
	 * Features the type suggests: id and name, only the ones on this site.
	 *
	 * @param array $preset Preset.
	 * @return array[]
	 */
	private static function suggested( array $preset ): array {
		$registry = Plugin::instance()->modules();
		$out      = array();
		foreach ( $preset['settings']['suggest'] as $id ) {
			$module = $registry->get( $id );
			if ( null !== $module && $registry->available( $id ) ) {
				$out[] = array(
					'id'   => $id,
					'name' => (string) $module['name'],
				);
			}
		}
		return $out;
	}

	/**
	 * The business address with its hours, or null.
	 *
	 * @return array|null
	 */
	private static function location(): ?array {
		return BusinessPlace::get();
	}

	/**
	 * Hours as plain weekday, start and end rows, to compare and save.
	 *
	 * @param array $hours Hours from the location.
	 * @return array[]
	 */
	private static function hour_rows( array $hours ): array {
		$rows = array();
		foreach ( $hours as $row ) {
			$row    = (array) $row;
			$rows[] = array(
				'weekday' => (int) ( $row['weekday'] ?? 0 ),
				'start'   => substr( (string) ( $row['start'] ?? '' ), 0, 5 ),
				'end'     => substr( (string) ( $row['end'] ?? '' ), 0, 5 ),
			);
		}
		return $rows;
	}

	/**
	 * "Staff → stylists, customers → clients".
	 *
	 * @param array $words Preset words.
	 * @return string
	 */
	private static function words_text( array $words ): string {
		$defaults = Terms::defaults();
		$pairs    = array();
		foreach ( $words as $key => $word ) {
			if ( isset( $defaults[ $key ] ) ) {
				$pairs[] = ucfirst( (string) $defaults[ $key ]['plural'] ) . ' → ' . $word['plural'];
			}
		}
		return implode( ', ', $pairs );
	}

	/**
	 * Booking rules in a sentence.
	 *
	 * @param array $r Rules.
	 * @return string
	 */
	private static function rules_text( array $r ): string {
		$text = sprintf(
			/* translators: 1: time, like "2 hours", 2: number of days, 3: time, like "24 hours". */
			__( 'Book at least %1$s before, up to %2$d days ahead. Cancel or move up to %3$s before.', 'bookalia' ),
			Templates::duration( $r['lead'] ),
			$r['ahead'],
			Templates::duration( $r['cancel'] * 60 )
		);
		if ( $r['approve'] ) {
			$text .= ' ' . __( 'You confirm each new one.', 'bookalia' );
		}
		return $text;
	}

	/**
	 * New service defaults in a sentence.
	 *
	 * @param array $set Settings part.
	 * @return string
	 */
	private static function service_text( array $set ): string {
		$places = array_map( array( Places::class, 'label' ), array_slice( $set['places'], 0, 1 ) ); // New ones start with the first.
		return sprintf(
			/* translators: 1: minutes, 2: minutes, 3: where, like "At the business, Online". */
			__( 'Start at %1$d minutes with %2$d minutes free after. Where: %3$s.', 'bookalia' ),
			$set['service']['length'],
			$set['service']['after'],
			implode( ', ', $places )
		);
	}

	/**
	 * Opening hours in a sentence.
	 *
	 * @param array $hours days, open, close.
	 * @return string
	 */
	private static function hours_text( array $hours ): string {
		$names = array( __( 'Mon', 'bookalia' ), __( 'Tue', 'bookalia' ), __( 'Wed', 'bookalia' ), __( 'Thu', 'bookalia' ), __( 'Fri', 'bookalia' ), __( 'Sat', 'bookalia' ), __( 'Sun', 'bookalia' ) );
		$days  = array();
		foreach ( str_split( $hours['days'] ) as $i => $open ) {
			if ( '1' === $open ) {
				$days[] = $names[ $i ];
			}
		}
		/* translators: 1: days, like "Mon, Tue", 2: opening time, 3: closing time. */
		return sprintf( __( '%1$s, %2$s to %3$s. Change them any time.', 'bookalia' ), implode( ', ', $days ), $hours['open'], $hours['close'] );
	}

	/**
	 * How many marked rows of each kind are in the site.
	 *
	 * @return array<string, int>
	 */
	public static function samples(): array {
		return array_map( 'count', self::marked() );
	}

	/**
	 * Remove the marked rows: suggested questions, and sample services from older versions.
	 * A sample service that has bookings stays, and so does its category.
	 *
	 * @return array<string, int> How many of each kind were removed.
	 */
	public static function remove_samples(): array {
		$marked   = self::marked();
		$removed  = array_fill_keys( self::KINDS, 0 );
		$services = new ServiceRepository();
		foreach ( $marked['services'] as $id ) {
			if ( ! $services->has_bookings( $id ) ) {
				$removed['services'] += $services->delete( $id ) ? 1 : 0;
			}
		}
		$categories = new CategoryRepository();
		foreach ( $marked['categories'] as $id ) {
			if ( 0 === $categories->service_count( $id ) ) {
				$removed['categories'] += $categories->delete( $id ) ? 1 : 0;
			}
		}
		$fields = new FormFields();
		foreach ( $marked['form_fields'] as $id ) {
			if ( $fields->find( $id ) ) {
				$fields->delete( $id );
				++$removed['form_fields'];
			}
		}
		// What stays is the owner's now, so it is no longer a sample.
		delete_option( self::SAMPLE_OPTION );
		return $removed;
	}

	/**
	 * Add "sample" to sample services in the services list.
	 *
	 * @param array $items Service items.
	 * @return array
	 */
	public static function mark_services( $items ): array {
		$items = is_array( $items ) ? $items : array();
		$ids   = array_flip( array_merge( self::marked()['services'], DemoData::service_ids() ) );
		foreach ( $items as $i => $item ) {
			$items[ $i ]['sample'] = isset( $ids[ (int) ( $item['id'] ?? 0 ) ] );
		}
		return $items;
	}

	/**
	 * A short version of a preset for the picker and its preview.
	 *
	 * @param array $preset Preset.
	 * @return array
	 */
	public static function summary( array $preset ): array {
		$set = $preset['settings'];
		return array(
			'id'        => $preset['id'],
			'name'      => $preset['name'],
			'group'     => $preset['group'],
			'icon'      => $preset['icon'],
			'color'     => $preset['color'],
			'types'     => $set['types'],
			'words'     => $set['words'],
			'places'    => $set['places'],
			'service'   => $set['service'],
			'rules'     => array_merge( $set['rules'], array( 'text' => self::rules_text( $set['rules'] ) ) ),
			'hours'     => $set['hours'],
			'hoursText' => self::hours_text( $set['hours'] ),
			'reminders' => array_map( array( Templates::class, 'duration' ), $set['reminders'] ),
			'questions' => array_values( wp_list_pluck( array_merge( $set['fields'], $set['customer_fields'] ), 'label' ) ),
			'suggest'   => self::suggested( $preset ),
			'notes'     => self::notes( $preset ),
			'demo'      => array(
				'services' => array_map(
					static function ( array $s ): array {
						return array(
							'name'    => $s['name'],
							'minutes' => $s['minutes'],
							'price'   => $s['price'],
							'place'   => $s['place'],
						);
					},
					$preset['demo']['services']
				),
				'extras'   => array_values( wp_list_pluck( $preset['demo']['extras'], 'name' ) ),
			),
		);
	}

	/**
	 * Fill in and clean a preset from a data file. Presets in the older shape (words and
	 * services at the top) still work: their words go in settings and services in demo.
	 *
	 * @param array $p Raw preset.
	 * @return array
	 */
	public static function normalise( array $p ): array {
		$set  = isset( $p['settings'] ) && is_array( $p['settings'] ) ? $p['settings'] : array();
		$demo = isset( $p['demo'] ) && is_array( $p['demo'] ) ? $p['demo'] : array();
		foreach ( array( 'words', 'types', 'questions', 'customer_fields' ) as $key ) {
			if ( ! isset( $set[ $key ] ) && isset( $p[ $key ] ) ) {
				$set[ 'questions' === $key ? 'fields' : $key ] = $p[ $key ];
			}
		}
		foreach ( array( 'category', 'services' ) as $key ) {
			if ( ! isset( $demo[ $key ] ) && isset( $p[ $key ] ) ) {
				$demo[ $key ] = $p[ $key ];
			}
		}

		$words = array();
		foreach ( (array) ( $set['words'] ?? array() ) as $key => $pair ) {
			$pair = array_values( (array) $pair );
			if ( isset( $pair[0], $pair[1] ) ) {
				$words[ sanitize_key( (string) $key ) ] = array(
					'singular' => (string) $pair[0],
					'plural'   => (string) $pair[1],
				);
			}
		}
		$int    = static function ( $value, int $fallback, int $min, int $max ): int {
			return is_numeric( $value ) ? max( $min, min( $max, (int) $value ) ) : $fallback;
		};
		$places = array_values( array_unique( array_map( array( Places::class, 'clean' ), (array) ( $set['places'] ?? array( Places::BUSINESS ) ) ) ) );
		$rules  = (array) ( $set['rules'] ?? array() );
		$svc    = (array) ( $set['service'] ?? array() );
		$form   = (array) ( $set['form'] ?? array() );
		$hours  = (array) ( $set['hours'] ?? array() );
		$days   = preg_match( '/^[01]{7}$/', (string) ( $hours['days'] ?? '' ) ) ? (string) $hours['days'] : '1111100';
		$time   = static function ( $value, string $fallback ): string {
			return is_string( $value ) && preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $fallback;
		};
		$open   = $time( $hours['open'] ?? '', '09:00' );
		$close  = $time( $hours['close'] ?? '', '17:00' );
		if ( $close <= $open ) {
			$close = '17:00' > $open ? '17:00' : '23:30';
		}
		$messages = array();
		foreach ( (array) ( $set['messages'] ?? array() ) as $event => $m ) {
			$m = (array) $m;
			if ( in_array( $event, Templates::PRESET_EVENTS, true ) ) {
				$messages[ $event ] = array(
					'subject' => (string) ( $m['subject'] ?? '' ),
					'title'   => (string) ( $m['title'] ?? '' ),
					'text'    => (string) ( $m['text'] ?? '' ),
				);
			}
		}
		$reminders = array_values( (array) ( $set['reminders'] ?? array() ) );

		$services = array();
		foreach ( (array) ( $demo['services'] ?? array() ) as $s ) {
			$s = (array) $s;
			if ( empty( $s['name'] ) ) {
				continue;
			}
			$services[] = array(
				'name'        => (string) $s['name'],
				'description' => (string) ( $s['description'] ?? '' ),
				'minutes'     => $int( $s['minutes'] ?? 60, 60, 5, 600 ),
				'price'       => $int( $s['price'] ?? 0, 0, 0, PHP_INT_MAX ),
				'before'      => $int( $s['before'] ?? 0, 0, 0, 240 ),
				'after'       => $int( $s['after'] ?? 0, 0, 0, 240 ),
				'place'       => Places::clean( $s['place'] ?? Places::BUSINESS ),
			);
		}
		$extras = array();
		foreach ( (array) ( $demo['extras'] ?? array() ) as $e ) {
			$e = (array) $e;
			if ( ! empty( $e['name'] ) ) {
				$extras[] = array(
					'name'    => (string) $e['name'],
					'minutes' => $int( $e['minutes'] ?? 0, 0, 0, 600 ),
					'price'   => $int( $e['price'] ?? 0, 0, 0, PHP_INT_MAX ),
					// How many people can add, like up to 10 rooms.
					'max'     => $int( $e['max'] ?? 1, 1, 1, 20 ),
				);
			}
		}
		$questions = static function ( $rows ): array {
			$out = array();
			foreach ( (array) $rows as $q ) {
				$q = (array) $q;
				if ( ! empty( $q['label'] ) ) {
					$out[] = array(
						'label'    => (string) $q['label'],
						'type'     => in_array( $q['type'] ?? '', FormFields::TYPES, true ) ? (string) $q['type'] : 'text',
						'help'     => (string) ( $q['help'] ?? '' ),
						'options'  => array_values( array_map( 'strval', (array) ( $q['options'] ?? array() ) ) ),
						'required' => ! empty( $q['required'] ),
						'status'   => 'active',
					);
				}
			}
			return $out;
		};
		$keys      = static fn( $values ): array => array_values( array_unique( array_filter( array_map( 'sanitize_key', array_map( 'strval', (array) $values ) ) ) ) );
		$color     = sanitize_hex_color( (string) ( $p['color'] ?? '' ) ) ? (string) $p['color'] : '#5B4BF5';
		$accent    = sanitize_hex_color( (string) ( $set['look']['accent'] ?? '' ) ) ? (string) $set['look']['accent'] : '';
		$steps     = $keys( $form['steps'] ?? array( 'service', 'time', 'details' ) );

		return array(
			'id'       => sanitize_key( (string) ( $p['id'] ?? '' ) ),
			'name'     => (string) ( $p['name'] ?? '' ),
			'group'    => (string) ( $p['group'] ?? '' ),
			'icon'     => sanitize_key( (string) ( $p['icon'] ?? 'tag' ) ),
			'color'    => $color,
			'sort'     => (int) ( $p['sort'] ?? 10 ),
			'settings' => array(
				'types'           => $keys( $set['types'] ?? array( 'appointment' ) ),
				'words'           => $words,
				'places'          => $places ? $places : array( Places::BUSINESS ),
				'service'         => array(
					'length' => $int( $svc['length'] ?? 60, 60, 5, 600 ),
					'before' => $int( $svc['before'] ?? 0, 0, 0, 240 ),
					'after'  => $int( $svc['after'] ?? 15, 15, 0, 240 ),
				),
				'rules'           => array(
					'lead'       => $int( $rules['lead'] ?? 120, 120, 0, 525600 ),
					'ahead'      => $int( $rules['ahead'] ?? 60, 60, 1, 730 ),
					'step'       => $int( $rules['step'] ?? 15, 15, 5, 60 ),
					'cancel'     => $int( $rules['cancel'] ?? 24, 24, 0, 720 ),
					'reschedule' => $int( $rules['reschedule'] ?? ( $rules['cancel'] ?? 24 ), 24, 0, 720 ),
					'approve'    => ! empty( $rules['approve'] ),
				),
				'form'            => array(
					'steps'  => $steps ? $steps : array( 'service', 'time', 'details' ),
					'prices' => ! array_key_exists( 'prices', $form ) || ! empty( $form['prices'] ),
					'extras' => ! array_key_exists( 'extras', $form ) || ! empty( $form['extras'] ),
				),
				'fields'          => $questions( $set['fields'] ?? array() ),
				'customer_fields' => $questions( $set['customer_fields'] ?? array() ),
				'messages'        => $messages,
				'reminders'       => array(
					$int( $reminders[0] ?? 1440, 1440, 15, 20160 ),
					$int( $reminders[1] ?? 120, 120, 15, 20160 ),
				),
				'hours'           => array(
					'days'  => $days,
					'open'  => $open,
					'close' => $close,
				),
				'modules'         => $keys( $set['modules'] ?? array() ),
				'suggest'         => $keys( $set['suggest'] ?? array() ),
				'look'            => array( 'accent' => $accent ),
			),
			'demo'     => array(
				'category' => (string) ( $demo['category'] ?? ( $p['name'] ?? '' ) ),
				'services' => $services,
				'extras'   => $extras,
			),
		);
	}

	/**
	 * The marked rows, keyed by kind.
	 *
	 * @return array<string, int[]>
	 */
	private static function marked(): array {
		$saved = get_option( self::SAMPLE_OPTION, array() );
		$saved = is_array( $saved ) ? $saved : array();
		$out   = array();
		foreach ( self::KINDS as $kind ) {
			$out[ $kind ] = array_values( array_unique( array_filter( array_map( 'intval', (array) ( $saved[ $kind ] ?? array() ) ) ) ) );
		}
		return $out;
	}
}
