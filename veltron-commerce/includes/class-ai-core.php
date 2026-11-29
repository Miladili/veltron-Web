<?php
/**
 * Veltron AI Core — Dual-mode intelligence layer.
 *
 * Provides one audited surface for the whole AI suite:
 *  - External providers: OpenAI, Anthropic (Claude), Google Gemini, OpenRouter,
 *    Mistral, xAI Grok, DeepSeek, Groq, Together, Ollama / LM Studio (local) and
 *    any custom OpenAI-compatible endpoint (base URL + model + key).
 *  - Internal engine (`engine = 'internal'`): zero-cost, zero-API semantic
 *    understanding built on the live WooCommerce catalog — synonym expansion,
 *    multilingual intent maps, price/attribute extraction, typo-tolerant
 *    trigram matching and affinity ranking.
 *  - Automatic failover: if the external provider fails (quota, timeout, bad
 *    key) the request transparently falls back to the internal engine so the
 *    storefront never shows an error to a shopper.
 *  - Usage accounting, daily quota guard, response caching and safe logging.
 *
 * All outbound calls use `wp_remote_post()` (WP HTTP API) so hosts without cURL
 * PHP extensions and with strict outbound filters keep working.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_Core {

	const OPTION_SETTINGS   = 'wsp_ai_settings';
	const OPTION_USAGE      = 'wsp_ai_usage_rollup';
	const OPTION_DB_VERSION = 'wsp_ai_db_version';
	const DB_VERSION        = '1.0.0';
	const NONCE_ADMIN       = 'wsp_ai_admin_nonce';
	const NONCE_PUBLIC      = 'wsp_ai_public_nonce';
	const CACHE_PREFIX      = 'wsp_ai_c_';

	/**
	 * Cached settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $settings = null;

	/**
	 * Whether the core is enabled in the Admin Hub.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'ai_hub' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Register plugin-wide hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install_schema' ), 6 );
		add_action( 'init', array( __CLASS__, 'sync_hub_features' ), 9 );
		add_action( 'wsp_ai_rfm_recalculate', array( __NAMESPACE__ . '\\AI_RFM', 'run_nightly_scoring' ) );
		add_action( 'wsp_ai_session_cleanup', array( __NAMESPACE__ . '\\AI_Live_Chat', 'cleanup_stale_sessions' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_wsp_ai_save_settings', array( __CLASS__, 'handle_save_settings' ) );
			add_action( 'admin_post_wsp_ai_test_provider', array( __CLASS__, 'handle_test_provider' ) );
		}
	}

	/**
	 * Register the feature inside the Admin Hub catalog & defaults.
	 *
	 * Called from AI-related modules so the toggle appears in Dashboard & Modules
	 * without editing the hub file for every future AI module.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function feature_catalog(): array {
		return array(
			'ai_hub'        => array(
				'title' => __( 'Veltron AI Hub (Concierge, Smart Search, Copywriter, RFM)', 'wsp-elementor-product' ),
				'desc'  => __( 'Dual-mode AI: connect OpenAI / Claude / Gemini / OpenRouter, or run the built-in zero-cost engine on your live WooCommerce catalog.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-hub',
			),
			'ai_live_chat'  => array(
				'title' => __( 'Live Chat Desk (Human + AI agent)', 'wsp-elementor-product' ),
				'desc'  => __( 'Real-time live chat inbox with polling, sound alerts, product picker and an AI co-pilot for human agents.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-live-chat',
			),
			'ai_concierge'  => array(
				'title' => __( 'AI Shopping Concierge (floating bubble + widget)', 'wsp-elementor-product' ),
				'desc'  => __( 'Conversational product advisor that renders real product cards with prices, stock and add-to-cart inside the chat.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-hub',
			),
			'ai_search'     => array(
				'title' => __( 'AI Smart Search', 'wsp-elementor-product' ),
				'desc'  => __( 'Typo, descriptive, voice and colour search.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-search-settings',
			),
			'ai_copywriter' => array(
				'title' => __( 'AI Copywriter & Translator', 'wsp-elementor-product' ),
				'desc'  => __( 'Bulk descriptions, SEO and Polylang translations.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-copywriter',
			),
			'ai_rfm'        => array(
				'title' => __( 'AI RFM & Risk Guard', 'wsp-elementor-product' ),
				'desc'  => __( 'Customer value scoring and COD risk protection.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-rfm',
			),
		);
	}

	/**
	 * Sync feature keys into the Admin Hub settings (idempotent, cheap).
	 */
	public static function sync_hub_features(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			return;
		}
		// Version-stamped so a release that adds new feature keys re-seeds them
		// on already-upgraded sites, instead of running once and never again.
		$stamp = defined( 'WSP_VERSION' ) ? (string) WSP_VERSION : '';
		if ( '' !== $stamp && $stamp === (string) get_option( 'wsp_ai_hub_synced', '' ) ) {
			return;
		}
		$settings = Admin_Hub::get_settings();
		foreach ( array_keys( self::feature_catalog() ) as $key ) {
			if ( ! isset( $settings['features'][ $key ] ) ) {
				$settings['features'][ $key ] = true;
			}
		}
		Admin_Hub::save_settings( $settings );
		update_option( 'wsp_ai_hub_synced', $stamp, false );
	}

	/* ---------------------------------------------------------------------
	 * Settings
	 * ------------------------------------------------------------------ */

	/**
	 * Default settings for the AI suite.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			// Global engine switch.
			'engine'                => 'internal', // internal | external | hybrid.
			'provider'              => 'openai',   // openai | anthropic | gemini | openrouter | mistral | groq | deepseek | xai | together | custom | ollama.
			'api_key'               => '',
			'api_base'              => '',
			'model'                 => 'gpt-4o-mini',
			'model_fast'            => '',
			'temperature'           => 0.6,
			'max_tokens'            => 700,
			'timeout'               => 25,
			'fallback_internal'     => 'yes',
			'daily_request_cap'     => 500,
			'cache_minutes'         => 45,
			'log_retention_days'    => 30,
			// Behaviour.
			'store_persona'         => '',
			'brand_name'            => '',
			'response_language'     => 'auto',
			'show_source'           => 'no',
			'grounding_strict'      => 'yes',
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function settings(): array {
		if ( null !== self::$settings ) {
			return self::$settings;
		}
		$saved = get_option( self::OPTION_SETTINGS, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$defaults          = self::defaults();
		$merged            = array();
		foreach ( $defaults as $k => $v ) {
			$merged[ $k ] = array_key_exists( $k, $saved ) ? $saved[ $k ] : $v;
		}
		self::$settings = $merged;
		return self::$settings;
	}

	/**
	 * Read a single setting with a fallback.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function setting( string $key, $default = null ) {
		$all = self::settings();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Persist a partial settings change.
	 *
	 * @param array<string, mixed> $patch Key => value pairs.
	 */
	public static function save_settings( array $patch ): void {
		$current = self::settings();
		$allowed = array_keys( self::defaults() );
		foreach ( $patch as $k => $v ) {
			if ( ! in_array( $k, $allowed, true ) ) {
				continue;
			}
			$current[ $k ] = $v;
		}
		update_option( self::OPTION_SETTINGS, $current, false );
		self::$settings = null;
	}

	/**
	 * Provider catalog with labels, base URLs and default models.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function providers(): array {
		return array(
			'openai'     => array(
				'label'        => 'OpenAI',
				'base'         => 'https://api.openai.com/v1',
				'default'      => 'gpt-4o-mini',
				'models'       => array( 'gpt-4o-mini', 'gpt-4o', 'gpt-4.1', 'gpt-4.1-mini', 'o4-mini' ),
				'protocol'     => 'openai',
				'free_tier'    => false,
				'docs'         => 'https://platform.openai.com/api-keys',
			),
			'anthropic'  => array(
				'label'        => 'Anthropic (Claude)',
				'base'         => 'https://api.anthropic.com/v1',
				'default'      => 'claude-3-5-haiku-latest',
				'models'       => array( 'claude-3-5-haiku-latest', 'claude-3-5-sonnet-latest', 'claude-3-7-sonnet-latest' ),
				'protocol'     => 'anthropic',
				'free_tier'    => false,
				'docs'         => 'https://console.anthropic.com/settings/keys',
			),
			'gemini'     => array(
				'label'        => 'Google Gemini',
				'base'         => 'https://generativelanguage.googleapis.com/v1beta',
				'default'      => 'gemini-2.0-flash',
				'models'       => array( 'gemini-2.0-flash', 'gemini-1.5-flash', 'gemini-1.5-pro' ),
				'protocol'     => 'gemini',
				'free_tier'    => true,
				'docs'         => 'https://aistudio.google.com/app/apikey',
			),
			'openrouter' => array(
				'label'        => 'OpenRouter',
				'base'         => 'https://openrouter.ai/api/v1',
				'default'      => 'openai/gpt-4o-mini',
				'models'       => array( 'openai/gpt-4o-mini', 'anthropic/claude-3.5-sonnet', 'google/gemini-flash-1.5', 'meta-llama/llama-3.3-70b-instruct' ),
				'protocol'     => 'openai',
				'free_tier'    => true,
				'docs'         => 'https://openrouter.ai/keys',
			),
			'mistral'    => array(
				'label'        => 'Mistral AI',
				'base'         => 'https://api.mistral.ai/v1',
				'default'      => 'mistral-small-latest',
				'models'       => array( 'mistral-small-latest', 'mistral-large-latest', 'open-mistral-nemo' ),
				'protocol'     => 'openai',
				'free_tier'    => true,
				'docs'         => 'https://console.mistral.ai/api-keys/',
			),
			'groq'       => array(
				'label'        => 'Groq (fast)',
				'base'         => 'https://api.groq.com/openai/v1',
				'default'      => 'llama-3.3-70b-versatile',
				'models'       => array( 'llama-3.3-70b-versatile', 'llama-3.1-8b-instant', 'mixtral-8x7b-32768' ),
				'protocol'     => 'openai',
				'free_tier'    => true,
				'docs'         => 'https://console.groq.com/keys',
			),
			'deepseek'   => array(
				'label'        => 'DeepSeek',
				'base'         => 'https://api.deepseek.com/v1',
				'default'      => 'deepseek-chat',
				'models'       => array( 'deepseek-chat', 'deepseek-reasoner' ),
				'protocol'     => 'openai',
				'free_tier'    => false,
				'docs'         => 'https://platform.deepseek.com/api_keys',
			),
			'xai'        => array(
				'label'        => 'xAI (Grok)',
				'base'         => 'https://api.x.ai/v1',
				'default'      => 'grok-2-latest',
				'models'       => array( 'grok-2-latest', 'grok-beta' ),
				'protocol'     => 'openai',
				'free_tier'    => false,
				'docs'         => 'https://console.x.ai/',
			),
			'together'   => array(
				'label'        => 'Together AI',
				'base'         => 'https://api.together.xyz/v1',
				'default'      => 'meta-llama/Llama-3.3-70B-Instruct-Turbo',
				'models'       => array( 'meta-llama/Llama-3.3-70B-Instruct-Turbo', 'Qwen/Qwen2.5-72B-Instruct-Turbo' ),
				'protocol'     => 'openai',
				'free_tier'    => false,
				'docs'         => 'https://api.together.ai/settings/api-keys',
			),
			'ollama'     => array(
				'label'        => 'Ollama / LM Studio (local, free)',
				'base'         => 'http://localhost:11434/v1',
				'default'      => 'llama3.1',
				'models'       => array( 'llama3.1', 'qwen2.5', 'mistral', 'phi3' ),
				'protocol'     => 'openai',
				'free_tier'    => true,
				'docs'         => 'https://ollama.com/download',
				'local'        => true,
			),
			'custom'     => array(
				'label'        => 'Custom OpenAI-compatible endpoint',
				'base'         => '',
				'default'      => '',
				'models'       => array(),
				'protocol'     => 'openai',
				'free_tier'    => true,
				'docs'         => '',
			),
		);
	}

	/**
	 * Whether an external provider is actually configured.
	 */
	public static function is_external_ready(): bool {
		$s        = self::settings();
		$provider = (string) $s['provider'];
		if ( ! isset( self::providers()[ $provider ] ) ) {
			return false;
		}
		if ( 'ollama' === $provider || 'custom' === $provider ) {
			return '' !== trim( (string) $s['api_base'] ) || '' !== trim( (string) self::providers()[ $provider ]['base'] );
		}
		return '' !== trim( (string) $s['api_key'] );
	}

	/**
	 * Resolve the effective mode for a given module request.
	 *
	 * @return string 'external' or 'internal'.
	 */
	public static function effective_mode(): string {
		$s      = self::settings();
		$engine = (string) $s['engine'];
		if ( 'internal' === $engine ) {
			return 'internal';
		}
		if ( self::is_external_ready() && self::quota_available() ) {
			return 'external';
		}
		return 'internal';
	}

	/* ---------------------------------------------------------------------
	 * Schema
	 * ------------------------------------------------------------------ */

	/**
	 * Sessions table name.
	 */
	public static function sessions_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_ai_chat_sessions';
	}

	/**
	 * Messages table name.
	 */
	public static function messages_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_ai_chat_messages';
	}

	/**
	 * Usage log table name.
	 */
	public static function usage_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_ai_usage_log';
	}

	/**
	 * Create tables & schedule crons once.
	 */
	public static function maybe_install_schema(): void {
		if ( get_option( self::OPTION_DB_VERSION ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$sessions = self::sessions_table();
		$messages = self::messages_table();
		$usage    = self::usage_table();

		$sql_sessions = "CREATE TABLE {$sessions} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			token varchar(64) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			customer_name varchar(190) NOT NULL DEFAULT '',
			customer_email varchar(190) NOT NULL DEFAULT '',
			customer_phone varchar(64) NOT NULL DEFAULT '',
			lang varchar(10) NOT NULL DEFAULT 'en',
			channel varchar(20) NOT NULL DEFAULT 'concierge',
			status varchar(20) NOT NULL DEFAULT 'open',
			agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			unread_for_admin int(11) NOT NULL DEFAULT 0,
			unread_for_user int(11) NOT NULL DEFAULT 0,
			last_message_at datetime NULL DEFAULT NULL,
			page_url varchar(255) NOT NULL DEFAULT '',
			meta longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY token (token),
			KEY status (status),
			KEY user_id (user_id),
			KEY last_message_at (last_message_at)
		) {$charset};";

		$sql_messages = "CREATE TABLE {$messages} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_id bigint(20) unsigned NOT NULL,
			role varchar(20) NOT NULL DEFAULT 'user',
			content longtext NULL,
			products longtext NULL,
			agent_id bigint(20) unsigned NOT NULL DEFAULT 0,
			lang varchar(10) NOT NULL DEFAULT '',
			meta longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY session_id (session_id),
			KEY created_at (created_at)
		) {$charset};";

		$sql_usage = "CREATE TABLE {$usage} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			module varchar(32) NOT NULL DEFAULT '',
			mode varchar(16) NOT NULL DEFAULT 'internal',
			provider varchar(32) NOT NULL DEFAULT '',
			model varchar(120) NOT NULL DEFAULT '',
			tokens_in int(11) NOT NULL DEFAULT 0,
			tokens_out int(11) NOT NULL DEFAULT 0,
			latency_ms int(11) NOT NULL DEFAULT 0,
			ok tinyint(1) NOT NULL DEFAULT 1,
			note varchar(190) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY module (module),
			KEY created_at (created_at)
		) {$charset};";

		dbDelta( $sql_sessions );
		dbDelta( $sql_messages );
		dbDelta( $sql_usage );

		update_option( self::OPTION_DB_VERSION, self::DB_VERSION, false );

		if ( ! wp_next_scheduled( 'wsp_ai_rfm_recalculate' ) ) {
			wp_schedule_event( time() + 3600, 'daily', 'wsp_ai_rfm_recalculate' );
		}
		if ( ! wp_next_scheduled( 'wsp_ai_session_cleanup' ) ) {
			wp_schedule_event( time() + 7200, 'daily', 'wsp_ai_session_cleanup' );
		}
	}

	/* ---------------------------------------------------------------------
	 * Quota & usage
	 * ------------------------------------------------------------------ */

	/**
	 * Whether today's external request budget is not exhausted.
	 */
	public static function quota_available(): bool {
		$cap = (int) self::setting( 'daily_request_cap', 500 );
		if ( $cap <= 0 ) {
			return true;
		}
		return self::usage_today() < $cap;
	}

	/**
	 * Count of billed external requests today.
	 */
	public static function usage_today(): int {
		$roll = get_option( self::OPTION_USAGE, array() );
		$day  = gmdate( 'Y-m-d' );
		if ( ! is_array( $roll ) || ( $roll['day'] ?? '' ) !== $day ) {
			return 0;
		}
		return (int) ( $roll['count'] ?? 0 );
	}

	/**
	 * Increment the daily rollup.
	 */
	private static function bump_usage(): void {
		$day  = gmdate( 'Y-m-d' );
		$roll = get_option( self::OPTION_USAGE, array() );
		if ( ! is_array( $roll ) || ( $roll['day'] ?? '' ) !== $day ) {
			$roll = array(
				'day'   => $day,
				'count' => 0,
			);
		}
		$roll['count'] = (int) $roll['count'] + 1;
		update_option( self::OPTION_USAGE, $roll, false );
	}

	/**
	 * Log a single AI call for diagnostics & cost visibility.
	 *
	 * @param array<string, mixed> $row Log row.
	 */
	public static function log_usage( array $row ): void {
		global $wpdb;
		$table = self::usage_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table,
			array(
				'module'     => sanitize_key( (string) ( $row['module'] ?? '' ) ),
				'mode'       => sanitize_key( (string) ( $row['mode'] ?? 'internal' ) ),
				'provider'   => sanitize_key( (string) ( $row['provider'] ?? '' ) ),
				'model'      => substr( sanitize_text_field( (string) ( $row['model'] ?? '' ) ), 0, 120 ),
				'tokens_in'  => (int) ( $row['tokens_in'] ?? 0 ),
				'tokens_out' => (int) ( $row['tokens_out'] ?? 0 ),
				'latency_ms' => (int) ( $row['latency_ms'] ?? 0 ),
				'ok'         => ! empty( $row['ok'] ) ? 1 : 0,
				'note'       => substr( sanitize_text_field( (string) ( $row['note'] ?? '' ) ), 0, 190 ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Public completion API
	 * ------------------------------------------------------------------ */

	/**
	 * High-level completion used by every AI module.
	 *
	 * @param array<string, mixed> $args {
	 *     @type string   $module      Module slug for logging (search|concierge|copy|rfm|chat).
	 *     @type string   $system      System prompt.
	 *     @type array    $messages    Chat history [ [role, content], ... ].
	 *     @type string   $prompt      Single user prompt (alternative to $messages).
	 *     @type float    $temperature Sampling temperature.
	 *     @type int      $max_tokens  Token budget.
	 *     @type bool     $json        Request strict JSON output.
	 *     @type int      $cache_ttl   Seconds to cache identical requests (0 = no cache).
	 *     @type callable $internal    Callback returning the internal-engine answer.
	 * }
	 * @return array<string, mixed> {
	 *     @type bool   $ok       Success.
	 *     @type string $text     Answer text.
	 *     @type string $mode     external|internal.
	 *     @type string $provider Provider slug (external only).
	 *     @type string $error    Error message when not ok.
	 *     @type array  $raw      Raw provider payload.
	 * }
	 */
	public static function complete( array $args ): array {
		$module      = sanitize_key( (string) ( $args['module'] ?? 'general' ) );
		$mode        = self::effective_mode();
		$fallback    = 'yes' === (string) self::setting( 'fallback_internal', 'yes' );
		$want_json   = ! empty( $args['json'] );
		$internal_fn = isset( $args['internal'] ) && is_callable( $args['internal'] ) ? $args['internal'] : null;

		if ( 'internal' === $mode ) {
			return self::internal_result( $module, $internal_fn, $want_json );
		}

		$cache_key = '';
		$ttl       = (int) ( $args['cache_ttl'] ?? ( (int) self::setting( 'cache_minutes', 45 ) * MINUTE_IN_SECONDS ) );
		if ( $ttl > 0 ) {
			$sig       = md5( wp_json_encode( array( $args['system'] ?? '', $args['messages'] ?? array(), $args['prompt'] ?? '', $want_json, self::setting( 'model' ) ) ) );
			$cache_key = self::CACHE_PREFIX . $sig;
			$cached    = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$cached['cached'] = true;
				return $cached;
			}
		}

		$start    = microtime( true );
		$response = self::call_provider( $args );

		if ( empty( $response['ok'] ) ) {
			self::log_usage(
				array(
					'module'     => $module,
					'mode'       => 'external',
					'provider'   => (string) self::setting( 'provider' ),
					'model'      => (string) self::setting( 'model' ),
					'latency_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
					'ok'         => false,
					'note'       => (string) ( $response['error'] ?? 'provider_error' ),
				)
			);
			if ( $fallback ) {
				$result              = self::internal_result( $module, $internal_fn, $want_json );
				$result['degraded']  = true;
				$result['error']     = (string) ( $response['error'] ?? '' );
				return $result;
			}
			return $response;
		}

		self::bump_usage();
		self::log_usage(
			array(
				'module'     => $module,
				'mode'       => 'external',
				'provider'   => (string) ( $response['provider'] ?? '' ),
				'model'      => (string) ( $response['model'] ?? '' ),
				'tokens_in'  => (int) ( $response['tokens_in'] ?? 0 ),
				'tokens_out' => (int) ( $response['tokens_out'] ?? 0 ),
				'latency_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
				'ok'         => true,
			)
		);

		if ( $ttl > 0 && '' !== $cache_key ) {
			set_transient( $cache_key, $response, $ttl );
		}
		return $response;
	}

	/**
	 * Wrap the internal engine callback into the standard result shape.
	 *
	 * @param string        $module      Module slug.
	 * @param callable|null $internal_fn Internal callback.
	 * @param bool          $want_json   Whether JSON was requested.
	 * @return array<string, mixed>
	 */
	private static function internal_result( string $module, ?callable $internal_fn, bool $want_json ): array {
		$start = microtime( true );
		$text  = '';
		$data  = array();
		if ( $internal_fn ) {
			$out = call_user_func( $internal_fn );
			if ( is_array( $out ) ) {
				$text = (string) ( $out['text'] ?? '' );
				$data = $out;
			} else {
				$text = (string) $out;
			}
		}
		self::log_usage(
			array(
				'module'     => $module,
				'mode'       => 'internal',
				'provider'   => 'internal',
				'model'      => 'veltron-local-engine',
				'latency_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ),
				'ok'         => true,
			)
		);
		return array(
			'ok'       => true,
			'text'     => $text,
			'mode'     => 'internal',
			'provider' => 'internal',
			'model'    => 'veltron-local-engine',
			'data'     => $data,
			'json'     => $want_json ? self::extract_json( $text ) : null,
			'raw'      => array(),
		);
	}

	/* ---------------------------------------------------------------------
	 * Provider transport
	 * ------------------------------------------------------------------ */

	/**
	 * Normalised chat messages for every protocol.
	 *
	 * @param array<string, mixed> $args Completion args.
	 * @return array<int, array<string, string>>
	 */
	private static function normalized_messages( array $args ): array {
		$messages = array();
		if ( ! empty( $args['messages'] ) && is_array( $args['messages'] ) ) {
			foreach ( $args['messages'] as $m ) {
				if ( ! is_array( $m ) || empty( $m['content'] ) ) {
					continue;
				}
				$role       = in_array( ( $m['role'] ?? 'user' ), array( 'system', 'assistant', 'user' ), true ) ? $m['role'] : 'user';
				$messages[] = array(
					'role'    => $role,
					'content' => (string) $m['content'],
				);
			}
		}
		if ( ! empty( $args['prompt'] ) ) {
			$messages[] = array(
				'role'    => 'user',
				'content' => (string) $args['prompt'],
			);
		}
		return $messages;
	}

	/**
	 * Perform the provider HTTP call.
	 *
	 * @param array<string, mixed> $args Completion args.
	 * @return array<string, mixed>
	 */
	public static function call_provider( array $args ): array {
		$settings = self::settings();
		$provider = (string) $settings['provider'];
		$catalog  = self::providers();
		if ( ! isset( $catalog[ $provider ] ) ) {
			return array(
				'ok'    => false,
				'error' => 'unknown_provider',
			);
		}
		$spec     = $catalog[ $provider ];
		$protocol = (string) $spec['protocol'];
		$model    = trim( (string) $settings['model'] );
		if ( '' === $model ) {
			$model = (string) $spec['default'];
		}
		$base = trim( (string) $settings['api_base'] );
		if ( '' === $base ) {
			$base = (string) $spec['base'];
		}
		$base = untrailingslashit( $base );

		$system     = (string) ( $args['system'] ?? '' );
		$messages   = self::normalized_messages( $args );
		$temperature = isset( $args['temperature'] ) ? (float) $args['temperature'] : (float) $settings['temperature'];
		$max_tokens = isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : (int) $settings['max_tokens'];
		$timeout    = max( 5, (int) $settings['timeout'] );
		$want_json  = ! empty( $args['json'] );

		if ( empty( $messages ) ) {
			return array(
				'ok'    => false,
				'error' => 'empty_prompt',
			);
		}

		$headers = array(
			'Content-Type' => 'application/json',
		);
		$body    = array();

		if ( 'anthropic' === $protocol ) {
			$headers['x-api-key']         = (string) $settings['api_key'];
			$headers['anthropic-version'] = '2023-06-01';
			if ( '' !== $system ) {
				$body['system'] = $system;
			}
			$body['model']       = $model;
			$body['max_tokens']  = max( 64, $max_tokens );
			$body['temperature'] = max( 0, min( 1, $temperature ) );
			$body['messages']    = array_values(
				array_filter(
					$messages,
					static function ( $m ) {
						return 'system' !== $m['role'];
					}
				)
			);
			$url = $base . '/messages';
		} elseif ( 'gemini' === $protocol ) {
			$url = $base . '/models/' . rawurlencode( $model ) . ':generateContent?key=' . rawurlencode( (string) $settings['api_key'] );
			$contents = array();
			foreach ( $messages as $m ) {
				if ( 'system' === $m['role'] ) {
					$system .= ( '' === $system ? '' : "\n" ) . $m['content'];
					continue;
				}
				$contents[] = array(
					'role'  => 'assistant' === $m['role'] ? 'model' : 'user',
					'parts' => array( array( 'text' => $m['content'] ) ),
				);
			}
			$body = array(
				'contents'          => $contents,
				'generationConfig'  => array(
					'temperature'      => max( 0, min( 2, $temperature ) ),
					'maxOutputTokens'  => max( 64, $max_tokens ),
					'responseMimeType' => $want_json ? 'application/json' : 'text/plain',
				),
			);
			if ( '' !== $system ) {
				$body['systemInstruction'] = array( 'parts' => array( array( 'text' => $system ) ) );
			}
		} else {
			// OpenAI-compatible (OpenAI, OpenRouter, Groq, Mistral, DeepSeek, xAI, Together, Ollama, custom).
			$headers['Authorization'] = 'Bearer ' . (string) $settings['api_key'];
			if ( 'openrouter' === $provider ) {
				$headers['HTTP-Referer'] = home_url( '/' );
				$headers['X-Title']      = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			}
			$full = $messages;
			if ( '' !== $system ) {
				array_unshift(
					$full,
					array(
						'role'    => 'system',
						'content' => $system,
					)
				);
			}
			$body = array(
				'model'       => $model,
				'messages'    => $full,
				'temperature' => max( 0, min( 2, $temperature ) ),
				'max_tokens'  => max( 64, $max_tokens ),
				'stream'      => false,
			);
			if ( $want_json ) {
				$body['response_format'] = array( 'type' => 'json_object' );
			}
			$url = $base . '/chat/completions';
		}

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => $timeout,
				'redirection' => 2,
				'headers'     => $headers,
				'body'        => wp_json_encode( $body ),
				'data_format' => 'body',
			)
		);

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'    => false,
				'error' => 'http:' . $response->get_error_code(),
			);
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$raw  = (string) wp_remote_retrieve_body( $response );
		$json = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			$msg = is_array( $json ) ? (string) ( $json['error']['message'] ?? $json['error'] ?? '' ) : '';
			return array(
				'ok'    => false,
				'error' => 'http_' . $code . ( '' !== $msg ? ': ' . substr( $msg, 0, 160 ) : '' ),
			);
		}
		if ( ! is_array( $json ) ) {
			return array(
				'ok'    => false,
				'error' => 'invalid_json_response',
			);
		}

		$text      = '';
		$tokens_in = 0;
		$tokens_out = 0;

		if ( 'anthropic' === $protocol ) {
			if ( ! empty( $json['content'] ) && is_array( $json['content'] ) ) {
				foreach ( $json['content'] as $part ) {
					if ( isset( $part['text'] ) ) {
						$text .= (string) $part['text'];
					}
				}
			}
			$tokens_in  = (int) ( $json['usage']['input_tokens'] ?? 0 );
			$tokens_out = (int) ( $json['usage']['output_tokens'] ?? 0 );
		} elseif ( 'gemini' === $protocol ) {
			$cands = $json['candidates'][0]['content']['parts'] ?? array();
			foreach ( (array) $cands as $part ) {
				if ( isset( $part['text'] ) ) {
					$text .= (string) $part['text'];
				}
			}
			$tokens_in  = (int) ( $json['usageMetadata']['promptTokenCount'] ?? 0 );
			$tokens_out = (int) ( $json['usageMetadata']['candidatesTokenCount'] ?? 0 );
		} else {
			$text       = (string) ( $json['choices'][0]['message']['content'] ?? '' );
			$tokens_in  = (int) ( $json['usage']['prompt_tokens'] ?? 0 );
			$tokens_out = (int) ( $json['usage']['completion_tokens'] ?? 0 );
		}

		if ( '' === trim( $text ) ) {
			return array(
				'ok'    => false,
				'error' => 'empty_completion',
			);
		}

		return array(
			'ok'         => true,
			'text'       => trim( $text ),
			'mode'       => 'external',
			'provider'   => $provider,
			'model'      => $model,
			'tokens_in'  => $tokens_in,
			'tokens_out' => $tokens_out,
			'json'       => $want_json ? self::extract_json( $text ) : null,
			'raw'        => $json,
		);
	}

	/**
	 * Extract the first JSON object/array from a model answer.
	 *
	 * @param string $text Raw model text.
	 * @return array<string, mixed>|array<int, mixed>|null
	 */
	public static function extract_json( string $text ) {
		$text = trim( $text );
		$text = preg_replace( '/^```(?:json)?\s*/i', '', $text );
		$text = preg_replace( '/\s*```$/', '', (string) $text );
		$decoded = json_decode( (string) $text, true );
		if ( is_array( $decoded ) ) {
			return $decoded;
		}
		if ( preg_match( '/\{[\s\S]*\}/', (string) $text, $m ) ) {
			$decoded = json_decode( $m[0], true );
			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}
		return null;
	}

	/* ---------------------------------------------------------------------
	 * Shared prompt scaffolding
	 * ------------------------------------------------------------------ */

	/**
	 * Build the store-aware system prompt used by conversational modules.
	 *
	 * @param string $lang     Storefront language.
	 * @param string $extra    Module specific instructions.
	 * @param bool   $currency Whether to include the store currency.
	 */
	public static function store_system_prompt( string $lang, string $extra = '', bool $currency = true ): string {
		$s        = self::settings();
		$persona  = trim( (string) $s['store_persona'] );
		$brand    = trim( (string) $s['brand_name'] );
		if ( '' === $brand ) {
			$brand = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		}
		$currency_code = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR';
		$symbol        = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '€';
		$lang_name     = self::language_name( $lang );

		$lines   = array();
		$lines[] = 'You are the AI shopping assistant of the online store "' . $brand . '".';
		$lines[] = 'Always answer in ' . $lang_name . ' unless the customer clearly writes in another language.';
		$lines[] = 'Be warm, concise and genuinely helpful — like an experienced boutique salesperson.';
		$lines[] = 'Never invent products, prices, stock levels or order data. Only use the product catalog given to you.';
		$lines[] = 'If nothing fits, say so honestly and suggest the closest alternatives.';
		$lines[] = 'When you recommend products, call them by their exact product ID so the storefront can render real product cards.';
		if ( $currency ) {
			$lines[] = 'Prices are in ' . $currency_code . ' (' . $symbol . '). Format money exactly as the store does.';
		}
		if ( '' !== $persona ) {
			$lines[] = 'Store persona & tone: ' . $persona;
		}
		if ( '' !== $extra ) {
			$lines[] = $extra;
		}
		return implode( "\n", $lines );
	}

	/**
	 * Human readable language name from a two letter code.
	 *
	 * @param string $lang Language code.
	 */
	public static function language_name( string $lang ): string {
		$map = array(
			'en' => 'English',
			'de' => 'German (Deutsch)',
			'fr' => 'French (Français)',
			'fa' => 'Persian (فارسی)',
			'ar' => 'Arabic (العربية)',
			'nl' => 'Dutch (Nederlands)',
			'es' => 'Spanish (Español)',
			'it' => 'Italian (Italiano)',
			'tr' => 'Turkish (Türkçe)',
			'ru' => 'Russian (Русский)',
			'pt' => 'Portuguese (Português)',
			'pl' => 'Polish (Polski)',
			'sv' => 'Swedish (Svenska)',
			'he' => 'Hebrew (עברית)',
		);
		$short = strtolower( substr( $lang, 0, 2 ) );
		return $map[ $short ] ?? 'the store language';
	}

	/**
	 * Serialise a compact catalog snapshot for prompt grounding.
	 *
	 * @param array<int, array<string, mixed>> $products Product cards.
	 * @param int                              $max_chars Safety cap.
	 */
	public static function catalog_context( array $products, int $max_chars = 6000 ): string {
		$rows = array();
		foreach ( $products as $p ) {
			$rows[] = sprintf(
				'#%d | %s | %s | %s | stock:%s | cats:%s',
				(int) ( $p['id'] ?? 0 ),
				(string) ( $p['title'] ?? '' ),
				(string) ( $p['price_html_plain'] ?? $p['price'] ?? '' ),
				(string) ( $p['short'] ?? '' ),
				(string) ( $p['stock'] ?? 'unknown' ),
				implode( ',', (array) ( $p['cats'] ?? array() ) )
			);
		}
		$context = implode( "\n", $rows );
		if ( strlen( $context ) > $max_chars ) {
			$context = substr( $context, 0, $max_chars ) . "\n…";
		}
		return $context;
	}

	/**
	 * Lightweight JSON cache helper for slow aggregates (catalog index, RFM scores).
	 *
	 * @param string   $key      Cache key suffix.
	 * @param int      $ttl      TTL seconds.
	 * @param callable $callback Producer.
	 * @return mixed
	 */
	public static function remember( string $key, int $ttl, callable $callback ) {
		$cache_key = self::CACHE_PREFIX . md5( $key );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return $cached;
		}
		$value = call_user_func( $callback );
		set_transient( $cache_key, $value, max( 60, $ttl ) );
		return $value;
	}

	/* ---------------------------------------------------------------------
	 * Admin POST handlers
	 * ------------------------------------------------------------------ */

	/**
	 * Capability + nonce guard shared by admin POST handlers.
	 */
	private static function guard_admin(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Veltron AI settings.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );
	}

	/**
	 * Persist AI settings from the hub form.
	 */
	public static function handle_save_settings(): void {
		self::guard_admin();

		$post = isset( $_POST['wsp_ai'] ) && is_array( $_POST['wsp_ai'] ) ? wp_unslash( $_POST['wsp_ai'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$patch = array();
		$patch['engine']            = in_array( ( $post['engine'] ?? 'internal' ), array( 'internal', 'external', 'hybrid' ), true ) ? $post['engine'] : 'internal';
		$patch['provider']          = isset( self::providers()[ (string) ( $post['provider'] ?? '' ) ] ) ? sanitize_key( $post['provider'] ) : 'openai';
		$raw_key                    = trim( (string) ( $post['api_key'] ?? '' ) );
		if ( '' !== $raw_key && ! preg_match( '/^\*+$/', $raw_key ) ) {
			$patch['api_key'] = sanitize_text_field( $raw_key );
		}
		$patch['api_base']          = esc_url_raw( trim( (string) ( $post['api_base'] ?? '' ) ) );
		$patch['model']             = sanitize_text_field( (string) ( $post['model'] ?? '' ) );
		$patch['temperature']       = max( 0, min( 2, (float) ( $post['temperature'] ?? 0.6 ) ) );
		$patch['max_tokens']        = max( 128, min( 4000, absint( $post['max_tokens'] ?? 700 ) ) );
		$patch['timeout']           = max( 5, min( 90, absint( $post['timeout'] ?? 25 ) ) );
		$patch['fallback_internal'] = empty( $post['fallback_internal'] ) ? 'no' : 'yes';
		$patch['daily_request_cap'] = max( 0, absint( $post['daily_request_cap'] ?? 500 ) );
		$patch['cache_minutes']     = max( 0, min( 1440, absint( $post['cache_minutes'] ?? 45 ) ) );
		$patch['store_persona']     = sanitize_textarea_field( (string) ( $post['store_persona'] ?? '' ) );
		$patch['brand_name']        = sanitize_text_field( (string) ( $post['brand_name'] ?? '' ) );
		$patch['response_language'] = in_array( ( $post['response_language'] ?? 'auto' ), array( 'auto', 'en', 'de', 'fr', 'fa', 'ar', 'nl', 'es', 'it', 'tr', 'ru' ), true ) ? $post['response_language'] : 'auto';
		$patch['show_source']       = empty( $post['show_source'] ) ? 'no' : 'yes';
		$patch['grounding_strict']  = empty( $post['grounding_strict'] ) ? 'no' : 'yes';

		self::save_settings( $patch );

		wp_safe_redirect( admin_url( 'admin.php?page=wsp-ai-hub&ai_saved=settings' ) );
		exit;
	}

	/**
	 * AJAX-free connection test from the settings screen.
	 */
	public static function handle_test_provider(): void {
		self::guard_admin();

		$result = self::call_provider(
			array(
				'system'     => 'You are a connectivity probe. Reply with exactly: VELTRON_OK',
				'messages'   => array(
					array(
						'role'    => 'user',
						'content' => 'ping',
					),
				),
				'max_tokens' => 24,
				'json'       => false,
			)
		);

		set_transient(
			'wsp_ai_last_test',
			array(
				'ok'      => ! empty( $result['ok'] ),
				'at'      => time(),
				'message' => ! empty( $result['ok'] )
					/* translators: 1: model name, 2: latency in ms */
					? sprintf( __( '%1$s answered in %2$d ms.', 'wsp-elementor-product' ), (string) ( $result['model'] ?? '' ), (int) ( $result['latency_ms'] ?? 0 ) )
					: substr( (string) ( $result['error'] ?? __( 'Unknown error.', 'wsp-elementor-product' ) ), 0, 200 ),
			),
			15 * MINUTE_IN_SECONDS
		);
		wp_safe_redirect( admin_url( 'admin.php?page=wsp-ai-hub&ai_saved=test' ) );
		exit;
	}
}
