<?php
/**
 * The one list of AI providers and their models.
 *
 * Update model ids here when a provider adds or retires a model. Each provider has three
 * choices: `best` (best answers), `balanced` and `low` (lowest cost). A saved model that is no
 * longer in this list falls back to the provider's `default`.
 *
 * Checked 2026-11-16 against the official model pages:
 * - Claude: https://platform.claude.com/docs/en/about-claude/models/overview
 * - Gemini: https://aistudio.google.com/docs/models and https://aistudio.google.com/docs/pricing
 *   (gemini-4-hydrogen and gemini-3.5-flash-lite have a free tier, gemini-4-carbon does not).
 * - OpenAI: https://developers.openai.com/api/docs/models
 * - Doubao (ByteDance): https://docs.volcengine.com/docs/82379/1330310 (China, Volcano Engine Ark) and
 *   https://docs.byteplus.com/en/docs/modelark/model-list (outside China, BytePlus ModelArk). Model ids differ
 *   by region, so Doubao lists them per region in `regions`. `custom_field` takes an endpoint id (ep-...) or
 *   any other model id, and wins over the list when it is filled in.
 * - Grok (xAI), checked 2026-12-01: https://docs.grok.com/developers/models and /developers/pricing.
 *   grok-4.7 is the flagship ($2 in, $6 out per 1M tokens), grok-4.3 is fast with strong tool calling
 *   ($1.25 in, $2.50 out), grok-4.20-0309-non-reasoning costs the same per token but spends no thinking
 *   tokens. `reasoning` sets the thinking effort per model (grok-4.7 defaults to high, which is slow for
 *   a chat).
 *
 * - WordPress AI, checked 2026-12-21 against WordPress 7.0 and 7.2 (wp-includes/ai-client.php): it has
 *   `core` set, which means the answer comes through the WordPress AI Client and the AI provider the
 *   owner set up in WordPress (Settings, Connectors). Bookalia keeps no key and no model for it.
 *
 * The AI assistant page shows the providers in this order.
 *
 * @package Bookalia
 */

defined( 'ABSPATH' ) || exit;

return array(
	'wordpress' => array(
		'label'       => 'WordPress AI',
		'company'     => 'WordPress',
		'core'        => true,
		'key_field'   => '',
		'model_field' => '',
		'key_prefix'  => '',
		'key_hint'    => '',
		'key_url'     => '',
		'models'      => array(),
		'default'     => '',
		'free_tier'   => array(),
	),
	'claude'    => array(
		'label'       => 'Claude',
		'company'     => 'Anthropic',
		'key_field'   => 'api_key',
		'model_field' => 'model',
		'key_prefix'  => 'sk-ant-',
		'key_hint'    => 'sk-ant-...',
		'key_url'     => 'https://platform.claude.com/settings/keys',
		'models'      => array(
			'best'     => 'claude-opus-5-5',
			'balanced' => 'claude-sonnet-5-5',
			'low'      => 'claude-haiku-5-5',
		),
		'default'     => 'best',
		'free_tier'   => array(),
	),
	'gemini'    => array(
		'label'       => 'Gemini',
		'company'     => 'Google',
		'key_field'   => 'gemini_key',
		'model_field' => 'gemini_model',
		'key_prefix'  => '',
		'key_hint'    => 'AIza...',
		'key_url'     => 'https://aistudio.google.com/apikey',
		'models'      => array(
			'best'     => 'gemini-4-carbon',
			'balanced' => 'gemini-4-hydrogen',
			'low'      => 'gemini-3.5-flash-lite',
		),
		'default'     => 'balanced',
		'free_tier'   => array( 'balanced', 'low' ),
	),
	'openai'    => array(
		'label'       => 'ChatGPT',
		'company'     => 'OpenAI',
		'key_field'   => 'openai_key',
		'model_field' => 'openai_model',
		'key_prefix'  => 'sk-',
		'key_not'     => 'sk-ant-',
		'key_hint'    => 'sk-...',
		'key_url'     => 'https://platform.openai.com/api-keys',
		'models'      => array(
			'best'     => 'gpt-6-astra',
			'balanced' => 'gpt-6.1-sol',
			'low'      => 'gpt-6-luna',
		),
		'default'     => 'balanced',
		'free_tier'   => array(),
	),
	'doubao'    => array(
		'label'        => 'Doubao',
		'company'      => 'ByteDance',
		'key_field'    => 'doubao_key',
		'model_field'  => 'doubao_model',
		'region_field' => 'doubao_region',
		'custom_field' => 'doubao_custom',
		'key_prefix'   => '',
		'key_hint'     => '',
		'key_url'      => 'https://console.byteplus.com/ark',
		'regions'      => array(
			'international' => array(
				'label'   => 'BytePlus ModelArk',
				'url'     => 'https://ark.ap-southeast.bytepluses.com/api/v3/chat/completions',
				'key_url' => 'https://console.byteplus.com/ark',
				'models'  => array(
					'best'     => 'seed-2-0-pro-260328',
					'balanced' => 'seed-2-0-lite-260428',
					'low'      => 'seed-2-0-mini-260428',
				),
			),
			'china'         => array(
				'label'   => 'Volcano Engine Ark',
				'url'     => 'https://ark.cn-beijing.volces.com/api/v3/chat/completions',
				'key_url' => 'https://console.volcengine.com/ark',
				'models'  => array(
					'best'     => 'doubao-seed-2-1-pro-260915',
					'balanced' => 'doubao-seed-2-1-lite-260915',
					'low'      => 'doubao-seed-2-0-mini-260428',
				),
			),
		),
		'default'      => 'balanced',
		'free_tier'    => array(),
	),
	'grok'      => array(
		'label'       => 'Grok',
		'company'     => 'xAI',
		'key_field'   => 'grok_key',
		'model_field' => 'grok_model',
		'key_prefix'  => '',
		'key_hint'    => '',
		'key_url'     => 'https://console.x.ai/team/default/api-keys',
		'models'      => array(
			'best'     => 'grok-4.7',
			'balanced' => 'grok-4.3',
			'low'      => 'grok-4.20-0309-non-reasoning',
		),
		'reasoning'   => array(
			'grok-4.7' => 'medium',
			'grok-4.3' => 'low',
		),
		'default'     => 'balanced',
		'free_tier'   => array(),
	),
);
