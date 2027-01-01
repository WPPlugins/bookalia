<?php
/**
 * Settings for the AI assistant.
 *
 * @package Bookalia
 */

namespace Bookalia\AI;

use Bookalia\AI\Providers\WordPress;
use Bookalia\Core\Plugin;
use Bookalia\Core\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Settings module "ai". The owner picks WordPress AI (the AI provider set up in WordPress, no key
 * here), or Claude, Gemini, ChatGPT, Doubao or Grok and adds that company's API key.
 * Keys stay in the site's database and are only ever shown masked. Nothing goes to any AI service
 * until the owner picked WordPress AI or saved a key, and someone asks. The provider and model
 * list is config/ai-providers.php.
 */
final class AiSettings {

	public const MODULE = 'ai';

	public const MASK = '••••';

	/**
	 * Settings schema. The Claude key and model keep their first names, api_key and model.
	 *
	 * @return array
	 */
	public static function schema(): array {
		$providers = Client::providers();
		$schema    = array(
			'provider'    => array(
				'type'    => 'enum',
				'default' => 'claude',
				'choices' => array_keys( $providers ),
			),
			// The owner's own monthly limit in tokens for their key. 0 means no limit.
			'month_limit' => array(
				'type'    => 'int',
				'default' => 0,
				'min'     => 0,
				'max'     => 1000000000,
			),
		);
		foreach ( $providers as $provider ) {
			// WordPress AI has no key and no model of its own.
			if ( '' === (string) $provider['key_field'] ) {
				continue;
			}
			$regions = (array) ( $provider['regions'] ?? array() );
			$lists   = $regions ? array_column( $regions, 'models' ) : array( (array) $provider['models'] );
			$models  = array_values( array_unique( array_merge( ...array_map( 'array_values', $lists ) ) ) );

			$schema[ $provider['key_field'] ]   = array(
				'type'    => 'string',
				'default' => '',
			);
			$schema[ $provider['model_field'] ] = array(
				'type'    => 'enum',
				'default' => (string) ( $lists[0][ $provider['default'] ] ?? $models[0] ),
				'choices' => $models,
			);
			if ( $regions ) {
				$schema[ $provider['region_field'] ] = array(
					'type'    => 'enum',
					'default' => (string) array_key_first( $regions ),
					'choices' => array_keys( $regions ),
				);
			}
			if ( ! empty( $provider['custom_field'] ) ) {
				$schema[ $provider['custom_field'] ] = array(
					'type'    => 'string',
					'default' => '',
				);
			}
		}
		return $schema;
	}

	/**
	 * Every setting, with the keys.
	 *
	 * @return array
	 */
	public static function all(): array {
		return Plugin::instance()->settings()->all( self::MODULE );
	}

	/**
	 * Settings for the admin screen: keys masked to their last 4 characters, and the provider list.
	 *
	 * `wordpress` says where WordPress AI stands (status, what to do, the Connectors link).
	 * `suggested` is WordPress AI when nothing was ever saved here and WordPress can answer: the
	 * screen shows it picked, but it is only used once the owner chooses it.
	 *
	 * @return array
	 */
	public static function for_admin(): array {
		$saved = self::all();
		$all   = $saved;
		$keys  = array();
		$list  = array();
		$core  = '';
		foreach ( Client::providers() as $id => $provider ) {
			$core        = ! empty( $provider['core'] ) ? (string) $id : $core;
			$field       = (string) $provider['key_field'];
			$key         = '' !== $field ? (string) ( $all[ $field ] ?? '' ) : '';
			$keys[ $id ] = '' !== $key;
			if ( '' !== $field ) {
				$all[ $field ] = '' === $key ? '' : self::MASK . substr( $key, -4 );
			}
			$regions = array();
			foreach ( (array) ( $provider['regions'] ?? array() ) as $rid => $region ) {
				$regions[] = array(
					'id'      => (string) $rid,
					'label'   => (string) $region['label'],
					'key_url' => (string) $region['key_url'],
				);
			}
			$list[] = array(
				'id'           => $id,
				'label'        => (string) $provider['label'],
				'company'      => (string) $provider['company'],
				'core'         => ! empty( $provider['core'] ),
				'key_field'    => $field,
				'model_field'  => (string) $provider['model_field'],
				'key_hint'     => (string) $provider['key_hint'],
				'key_url'      => (string) $provider['key_url'],
				'models'       => Client::models( $id, $saved ),
				'free_tier'    => array_values( (array) $provider['free_tier'] ),
				'model'        => Client::model( $id, $saved ),
				'regions'      => $regions,
				'region'       => Client::region( $id, $saved ),
				'region_field' => (string) ( $provider['region_field'] ?? '' ),
				'custom_field' => (string) ( $provider['custom_field'] ?? '' ),
			);
		}
		$all['provider']  = Client::provider( $all );
		$all['keys']      = $keys;
		$all['providers'] = $list;
		$all['wordpress'] = WordPress::for_admin();
		$all['ready']     = Client::usable( $all['provider'], $saved );
		$all['suggested'] = 'ready' === $all['wordpress']['status'] && ! is_array( get_option( Settings::option_name( self::MODULE ) ) ) ? $core : '';
		$all['usage']     = Usage::for_admin();
		return $all;
	}

	/**
	 * Save settings. A masked key that was sent back keeps the saved one.
	 *
	 * @param array $input Values.
	 * @return array<string, string> Errors. Empty when saved.
	 */
	public static function save( array $input ): array {
		$input = array_intersect_key( $input, self::schema() );
		foreach ( Client::providers() as $provider ) {
			$custom = (string) ( $provider['custom_field'] ?? '' );
			if ( '' !== $custom && isset( $input[ $custom ] ) ) {
				$input[ $custom ] = trim( \Bookalia\Support\HookInput::raw( $input[ $custom ] ) );
				if ( ! preg_match( '/^[A-Za-z0-9._:\-]{0,120}$/', $input[ $custom ] ) ) {
					return array( $custom => __( 'Use only letters, numbers, dots, dashes and underscores, like ep-20260101-abcde.', 'bookalia' ) );
				}
			}
			$field = (string) $provider['key_field'];
			if ( '' === $field || ! isset( $input[ $field ] ) ) {
				continue;
			}
			if ( 0 === strpos( \Bookalia\Support\HookInput::raw( $input[ $field ] ), self::MASK ) ) {
				unset( $input[ $field ] );
				continue;
			}
			$key             = (string) preg_replace( '/\s+/', '', \Bookalia\Support\HookInput::raw( $input[ $field ] ) );
			$input[ $field ] = $key;
			if ( '' === $key ) {
				continue;
			}
			$prefix = (string) $provider['key_prefix'];
			$not    = (string) ( $provider['key_not'] ?? '' );
			if ( ( '' !== $prefix && 0 !== strpos( $key, $prefix ) ) || ( '' !== $not && 0 === strpos( $key, $not ) ) || ! preg_match( '/^[A-Za-z0-9_\-.]{8,300}$/', $key ) ) {
				return array(
					$field => '' !== $prefix
						/* translators: 1: AI provider, like Claude or ChatGPT, 2: how the key starts, like sk-. */
						? sprintf( __( 'Add your %1$s API key. It starts with %2$s.', 'bookalia' ), $provider['label'], $prefix )
						/* translators: %s: AI provider, like Gemini. */
						: sprintf( __( 'Add your %s API key. Copy it again and paste the whole key.', 'bookalia' ), $provider['label'] ),
				);
			}
		}
		Plugin::instance()->settings()->update( self::MODULE, $input );
		return array();
	}
}
