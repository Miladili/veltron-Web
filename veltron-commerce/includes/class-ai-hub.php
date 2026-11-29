<?php
/**
 * Veltron AI Hub — the control room for the whole AI suite.
 *
 * One screen manages:
 *  - the engine mode (built-in zero-cost engine vs. own API key vs. hybrid),
 *  - provider / model / key / quota / persona / language,
 *  - a live connection test with real latency and token reporting,
 *  - usage analytics (requests today, 7-day sparkline, module breakdown),
 *  - per-module toggles and shortcuts to every AI workspace.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Admin_AI_Hub {

	const MENU_SLUG = 'wsp-ai-hub';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 30 );
	}

	/**
	 * Register the submenu page.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Veltron AI Hub', 'wsp-elementor-product' ),
			__( 'AI Hub', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Modules shown on the overview grid.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function modules(): array {
		return array(
			'concierge'  => array(
				'title' => __( 'Shopping Concierge', 'wsp-elementor-product' ),
				'desc'  => __( 'Conversational advisor with real product cards.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-concierge-settings',
				'icon'  => 'dashicons-format-chat',
			),
			'search'     => array(
				'title' => __( 'Smart Search', 'wsp-elementor-product' ),
				'desc'  => __( 'Typo, descriptive, voice and colour search.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-search-settings',
				'icon'  => 'dashicons-search',
			),
			'copywriter' => array(
				'title' => __( 'Copywriter & Translator', 'wsp-elementor-product' ),
				'desc'  => __( 'Bulk descriptions, SEO and Polylang translations.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-copywriter',
				'icon'  => 'dashicons-edit',
			),
			'live_chat'  => array(
				'title' => __( 'Live Chat Desk', 'wsp-elementor-product' ),
				'desc'  => __( 'Real-time inbox with product picker and AI drafts.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-live-chat',
				'icon'  => 'dashicons-groups',
			),
			'rfm'        => array(
				'title' => __( 'RFM & Risk Guard', 'wsp-elementor-product' ),
				'desc'  => __( 'Customer value scoring and COD risk protection.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-rfm',
				'icon'  => 'dashicons-chart-pie',
			),
			'settings'   => array(
				'title' => __( 'Engine Settings', 'wsp-elementor-product' ),
				'desc'  => __( 'Keys, models, quota, persona and language.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-hub',
				'icon'  => 'dashicons-admin-generic',
			),
		);
	}

	/**
	 * 7-day usage series for the sparkline.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function usage_series(): array {
		global $wpdb;
		$table = AI_Core::usage_table();
		$rows  = $wpdb->get_results( 'SELECT DATE(created_at) AS d, COUNT(*) AS c, SUM(ok) AS okc FROM ' . $table . ' WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 7 DAY) GROUP BY DATE(created_at) ORDER BY d ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$map = array();
		foreach ( (array) $rows as $r ) {
			$map[ (string) $r['d'] ] = array( (int) $r['c'], (int) $r['okc'] );
		}
		$out = array();
		for ( $i = 6; $i >= 0; $i-- ) {
			$day   = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[] = array(
				'day'   => $day,
				'label' => gmdate( 'D', strtotime( $day . ' UTC' ) ),
				'total' => $map[ $day ][0] ?? 0,
				'ok'    => $map[ $day ][1] ?? 0,
			);
		}
		return $out;
	}

	/**
	 * Per-module totals for the last 30 days.
	 *
	 * @return array<string, array<string, int>>
	 */
	public static function usage_by_module(): array {
		global $wpdb;
		$table = AI_Core::usage_table();
		$rows  = $wpdb->get_results( 'SELECT module, COUNT(*) AS c, SUM(ok) AS okc, AVG(latency_ms) AS lat FROM ' . $table . ' WHERE created_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 30 DAY) GROUP BY module ORDER BY c DESC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$out = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r['module'] ] = array(
				'total'   => (int) $r['c'],
				'ok'      => (int) $r['okc'],
				'latency' => (int) round( (float) $r['lat'] ),
			);
		}
		return $out;
	}

	/**
	 * Recent log rows.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent_log( int $limit = 12 ): array {
		global $wpdb;
		$table = AI_Core::usage_table();
		$limit = max( 1, min( 100, $limit ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . $table . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Render the hub.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wsp-elementor-product' ) );
		}
		$settings  = AI_Core::settings();
		$providers = AI_Core::providers();
		$mode      = AI_Core::effective_mode();
		$series    = self::usage_series();
		$by_module = self::usage_by_module();
		$log       = self::recent_log( 10 );
		$today     = AI_Core::usage_today();
		$cap       = (int) ( $settings['daily_request_cap'] ?? 0 );
		$max_series = 1;
		foreach ( $series as $s ) {
			$max_series = max( $max_series, (int) $s['total'] );
		}
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-ai-admin', WSP_PLUGIN_URL . 'assets/css/wsp-ai-admin.css', array(), $ver );
		wp_enqueue_script( 'wsp-ai-admin', WSP_PLUGIN_URL . 'assets/js/wsp-ai-admin.js', array(), $ver, true );
		$saved = isset( $_GET['ai_saved'] ) ? sanitize_key( wp_unslash( (string) $_GET['ai_saved'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap wsp-hub-wrap wsp-aihub" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<?php if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) : ?>
				<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>
			<?php endif; ?>

			<?php if ( 'settings' === $saved ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'AI settings saved.', 'wsp-elementor-product' ); ?></p></div>
			<?php elseif ( 'test' === $saved ) : ?>
				<div class="notice notice-info is-dismissible"><p><?php esc_html_e( 'Connection test finished — see the result panel below.', 'wsp-elementor-product' ); ?></p></div>
			<?php endif; ?>

			<div class="wai-hero">
				<div class="wai-hero-copy">
					<span class="wai-kicker"><?php esc_html_e( 'Veltron AI', 'wsp-elementor-product' ); ?></span>
					<h2><?php esc_html_e( 'Your store, fluent in every language', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Concierge, smart search, bulk copywriting, live chat and customer risk scoring — powered by your own API key or by the built-in engine that runs on your live catalog with no external cost.', 'wsp-elementor-product' ); ?></p>
				</div>
				<div class="wai-hero-badge <?php echo 'external' === $mode ? 'is-external' : 'is-internal'; ?>">
					<span class="wai-pulse" aria-hidden="true"></span>
					<strong><?php echo 'external' === $mode ? esc_html__( 'Connected to your AI provider', 'wsp-elementor-product' ) : esc_html__( 'Built-in engine active', 'wsp-elementor-product' ); ?></strong>
					<small>
						<?php
						if ( 'external' === $mode ) {
							$p = $providers[ (string) $settings['provider'] ] ?? null;
							echo esc_html( ( $p['label'] ?? (string) $settings['provider'] ) . ' · ' . (string) $settings['model'] );
						} else {
							echo esc_html__( 'Zero API cost · works offline from your catalog data', 'wsp-elementor-product' );
						}
						?>
					</small>
				</div>
			</div>

			<div class="wai-stats">
				<div class="wai-stat">
					<span class="wai-stat-label"><?php esc_html_e( 'Requests today', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( (string) $today ); ?><?php if ( $cap > 0 ) : ?><small>/<?php echo esc_html( (string) $cap ); ?></small><?php endif; ?></strong>
					<div class="wai-meter"><span style="<?php echo esc_attr( 'width:' . ( $cap > 0 ? min( 100, (int) round( $today / $cap * 100 ) ) : 0 ) . '%' ); ?>"></span></div>
				</div>
				<div class="wai-stat">
					<span class="wai-stat-label"><?php esc_html_e( 'Last 7 days', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( (string) array_sum( wp_list_pluck( $series, 'total' ) ) ); ?></strong>
					<div class="wai-spark" aria-hidden="true">
						<?php foreach ( $series as $s ) : ?>
							<span style="<?php echo esc_attr( 'height:' . max( 4, (int) round( (int) $s['total'] / $max_series * 100 ) ) . '%' ); ?>" title="<?php echo esc_attr( $s['day'] . ': ' . $s['total'] ); ?>"></span>
						<?php endforeach; ?>
					</div>
				</div>
				<div class="wai-stat">
					<span class="wai-stat-label"><?php esc_html_e( 'Chats waiting', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( (string) self::waiting_chats() ); ?></strong>
					<a class="wai-stat-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-ai-live-chat' ) ); ?>"><?php esc_html_e( 'Open desk', 'wsp-elementor-product' ); ?></a>
				</div>
				<div class="wai-stat">
					<span class="wai-stat-label"><?php esc_html_e( 'VIP customers', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( (string) self::vip_count() ); ?></strong>
					<a class="wai-stat-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-ai-rfm' ) ); ?>"><?php esc_html_e( 'View RFM', 'wsp-elementor-product' ); ?></a>
				</div>
			</div>

			<div class="wai-grid">
				<section class="wai-card wai-card-wide">
					<header><h3><?php esc_html_e( 'Engine', 'wsp-elementor-product' ); ?></h3></header>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wai-form">
						<input type="hidden" name="action" value="wsp_ai_save_settings" />
						<?php wp_nonce_field( AI_Core::NONCE_ADMIN ); ?>

						<div class="wai-modes">
							<?php
							$modes = array(
								'internal' => array( __( 'Built-in engine', 'wsp-elementor-product' ), __( 'No API key, no cost. Answers from your live catalog with the deterministic engine.', 'wsp-elementor-product' ) ),
								'external' => array( __( 'My API key', 'wsp-elementor-product' ), __( 'Full LLM quality. Works with OpenAI, Claude, Gemini, OpenRouter, Groq, DeepSeek, Ollama and more.', 'wsp-elementor-product' ) ),
								'hybrid'   => array( __( 'Hybrid (recommended)', 'wsp-elementor-product' ), __( 'Use the LLM when available, fall back to the built-in engine on error or quota exhaustion.', 'wsp-elementor-product' ) ),
							);
							foreach ( $modes as $slug => $def ) :
								?>
								<label class="wai-mode <?php echo (string) $settings['engine'] === $slug ? 'is-on' : ''; ?>">
									<input type="radio" name="wsp_ai[engine]" value="<?php echo esc_attr( $slug ); ?>" <?php checked( (string) $settings['engine'], $slug ); ?> />
									<strong><?php echo esc_html( $def[0] ); ?></strong>
									<span><?php echo esc_html( $def[1] ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>

						<div class="wai-fields">
							<label class="wai-field">
								<span><?php esc_html_e( 'Provider', 'wsp-elementor-product' ); ?></span>
								<select name="wsp_ai[provider]" class="wai-provider">
									<?php foreach ( $providers as $slug => $p ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" data-base="<?php echo esc_attr( (string) $p['base'] ); ?>" data-model="<?php echo esc_attr( (string) $p['default'] ); ?>" <?php selected( (string) $settings['provider'], $slug ); ?>>
											<?php echo esc_html( (string) $p['label'] . ( ! empty( $p['free_tier'] ) ? ' — ' . __( 'free tier', 'wsp-elementor-product' ) : '' ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="wai-field">
								<span><?php esc_html_e( 'Model', 'wsp-elementor-product' ); ?></span>
								<input type="text" name="wsp_ai[model]" value="<?php echo esc_attr( (string) $settings['model'] ); ?>" list="wai-models" autocomplete="off" />
								<datalist id="wai-models">
									<?php
									$active = $providers[ (string) $settings['provider'] ] ?? null;
									foreach ( (array) ( $active['models'] ?? array() ) as $m ) :
										?>
										<option value="<?php echo esc_attr( (string) $m ); ?>"></option>
									<?php endforeach; ?>
								</datalist>
							</label>
							<label class="wai-field wai-field-full">
								<span><?php esc_html_e( 'API key', 'wsp-elementor-product' ); ?></span>
								<div class="wai-key-wrap">
									<input type="password" name="wsp_ai[api_key]" value="<?php echo esc_attr( (string) $settings['api_key'] ); ?>" autocomplete="new-password" placeholder="sk-…" class="wai-key" />
									<button type="button" class="button wai-toggle-key" aria-label="<?php esc_attr_e( 'Show key', 'wsp-elementor-product' ); ?>"><?php esc_html_e( 'Show', 'wsp-elementor-product' ); ?></button>
								</div>
								<small class="wai-hint">
									<?php
									$docs = $active['docs'] ?? '';
									echo esc_html__( 'Stored only in your database. Never sent anywhere except the provider you chose.', 'wsp-elementor-product' );
									if ( $docs ) {
										echo ' <a href="' . esc_url( (string) $docs ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Get a key', 'wsp-elementor-product' ) . '</a>';
									}
									?>
								</small>
							</label>
							<label class="wai-field">
								<span><?php esc_html_e( 'Custom API base', 'wsp-elementor-product' ); ?></span>
								<input type="url" name="wsp_ai[api_base]" value="<?php echo esc_attr( (string) $settings['api_base'] ); ?>" placeholder="<?php echo esc_attr( (string) ( $active['base'] ?? '' ) ); ?>" />
							</label>
							<label class="wai-field">
								<span><?php esc_html_e( 'Daily request cap', 'wsp-elementor-product' ); ?></span>
								<input type="number" min="0" max="100000" name="wsp_ai[daily_request_cap]" value="<?php echo esc_attr( (string) $settings['daily_request_cap'] ); ?>" />
								<small class="wai-hint"><?php esc_html_e( '0 = unlimited. Protects your bill from runaway loops.', 'wsp-elementor-product' ); ?></small>
							</label>
							<label class="wai-field">
								<span><?php esc_html_e( 'Temperature', 'wsp-elementor-product' ); ?></span>
								<input type="number" step="0.1" min="0" max="1.5" name="wsp_ai[temperature]" value="<?php echo esc_attr( (string) $settings['temperature'] ); ?>" />
							</label>
							<label class="wai-field">
								<span><?php esc_html_e( 'Max tokens', 'wsp-elementor-product' ); ?></span>
								<input type="number" min="64" max="8000" name="wsp_ai[max_tokens]" value="<?php echo esc_attr( (string) $settings['max_tokens'] ); ?>" />
							</label>
							<label class="wai-field">
								<span><?php esc_html_e( 'Cache (minutes)', 'wsp-elementor-product' ); ?></span>
								<input type="number" min="0" max="1440" name="wsp_ai[cache_minutes]" value="<?php echo esc_attr( (string) $settings['cache_minutes'] ); ?>" />
							</label>
						</div>

						<h4 class="wai-subhead"><?php esc_html_e( 'Brand voice & language', 'wsp-elementor-product' ); ?></h4>
						<div class="wai-fields">
							<label class="wai-field">
								<span><?php esc_html_e( 'Brand name', 'wsp-elementor-product' ); ?></span>
								<input type="text" name="wsp_ai[brand_name]" value="<?php echo esc_attr( (string) $settings['brand_name'] ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
							</label>
							<label class="wai-field">
								<span><?php esc_html_e( 'Response language', 'wsp-elementor-product' ); ?></span>
								<select name="wsp_ai[response_language]">
									<option value="auto" <?php selected( 'auto', (string) $settings['response_language'] ); ?>><?php esc_html_e( 'Match the visitor', 'wsp-elementor-product' ); ?></option>
									<?php foreach ( array( 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'fa' => 'فارسی', 'ar' => 'العربية', 'nl' => 'Nederlands', 'es' => 'Español', 'it' => 'Italiano', 'tr' => 'Türkçe' ) as $slug => $label ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, (string) $settings['response_language'] ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="wai-field wai-field-full">
								<span><?php esc_html_e( 'Store persona / tone instructions', 'wsp-elementor-product' ); ?></span>
								<textarea name="wsp_ai[store_persona]" rows="3" placeholder="<?php esc_attr_e( 'e.g. A discreet luxury atelier for handmade pieces. Warm, precise, never pushy. Use “you”, never “dear customer”.', 'wsp-elementor-product' ); ?>"><?php echo esc_textarea( (string) $settings['store_persona'] ); ?></textarea>
							</label>
							<label class="wai-field wai-field-check">
								<input type="checkbox" name="wsp_ai[fallback_internal]" value="yes" <?php checked( 'yes', (string) $settings['fallback_internal'] ); ?> />
								<span><?php esc_html_e( 'Fall back to the built-in engine when the provider fails', 'wsp-elementor-product' ); ?></span>
							</label>
							<label class="wai-field wai-field-check">
								<input type="checkbox" name="wsp_ai[grounding_strict]" value="yes" <?php checked( 'yes', (string) $settings['grounding_strict'] ); ?> />
								<span><?php esc_html_e( 'Strict grounding — never invent products, prices or stock', 'wsp-elementor-product' ); ?></span>
							</label>
							<label class="wai-field wai-field-check">
								<input type="checkbox" name="wsp_ai[show_source]" value="yes" <?php checked( 'yes', (string) $settings['show_source'] ); ?> />
								<span><?php esc_html_e( 'Show the engine badge in the concierge widget', 'wsp-elementor-product' ); ?></span>
							</label>
						</div>

						<div class="wai-form-actions">
							<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save settings', 'wsp-elementor-product' ); ?></button>
						</div>
					</form>
				</section>

				<section class="wai-card">
					<header><h3><?php esc_html_e( 'Connection test', 'wsp-elementor-product' ); ?></h3></header>
					<p class="wai-hint"><?php esc_html_e( 'Sends one short prompt to the selected provider and reports real latency and token usage.', 'wsp-elementor-product' ); ?></p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="wsp_ai_test_provider" />
						<?php wp_nonce_field( AI_Core::NONCE_ADMIN ); ?>
						<button type="submit" class="button"><?php esc_html_e( 'Test connection now', 'wsp-elementor-product' ); ?></button>
					</form>
					<?php
					$test = get_transient( 'wsp_ai_last_test' );
					if ( is_array( $test ) ) :
						?>
						<div class="wai-test-result <?php echo ! empty( $test['ok'] ) ? 'is-ok' : 'is-fail'; ?>">
							<strong><?php echo ! empty( $test['ok'] ) ? esc_html__( 'Connected', 'wsp-elementor-product' ) : esc_html__( 'Failed', 'wsp-elementor-product' ); ?></strong>
							<span><?php echo esc_html( (string) ( $test['message'] ?? '' ) ); ?></span>
							<small><?php echo esc_html( gmdate( 'Y-m-d H:i', (int) ( $test['at'] ?? time() ) ) . ' UTC' ); ?></small>
						</div>
					<?php endif; ?>
				</section>

				<?php if ( ! empty( $by_module ) ) : ?>
					<section class="wai-card">
						<header><h3><?php esc_html_e( 'Usage by module (30 days)', 'wsp-elementor-product' ); ?></h3></header>
						<ul class="wai-bars">
							<?php
							$module_max = max( 1, max( wp_list_pluck( $by_module, 'total' ) ) );
							foreach ( $by_module as $mod => $stat ) :
								?>
								<li>
									<span class="wai-bar-label"><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $mod ) ) ); ?></span>
									<span class="wai-bar-track"><span style="<?php echo esc_attr( 'width:' . max( 3, (int) round( $stat['total'] / $module_max * 100 ) ) . '%' ); ?>"></span></span>
									<span class="wai-bar-val"><?php echo esc_html( (string) $stat['total'] ); ?></span>
								</li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endif; ?>
			</div>

			<section class="wai-card">
				<header><h3><?php esc_html_e( 'AI workspaces', 'wsp-elementor-product' ); ?></h3></header>
				<div class="wai-modules">
					<?php foreach ( self::modules() as $key => $mod ) : ?>
						<a class="wai-module" href="<?php echo esc_url( admin_url( 'admin.php?page=' . $mod['page'] ) ); ?>">
							<span class="dashicons <?php echo esc_attr( $mod['icon'] ); ?>"></span>
							<strong><?php echo esc_html( $mod['title'] ); ?></strong>
							<small><?php echo esc_html( $mod['desc'] ); ?></small>
						</a>
					<?php endforeach; ?>
				</div>
			</section>

			<?php if ( ! empty( $log ) ) : ?>
				<section class="wai-card">
					<header><h3><?php esc_html_e( 'Recent activity', 'wsp-elementor-product' ); ?></h3></header>
					<table class="widefat striped wai-log">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Time', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Module', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Mode', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Model', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Latency', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Status', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $log as $row ) : ?>
								<tr>
									<td><?php echo esc_html( (string) $row['created_at'] ); ?></td>
									<td><?php echo esc_html( (string) $row['module'] ); ?></td>
									<td><?php echo esc_html( (string) $row['mode'] ); ?></td>
									<td><?php echo esc_html( '' !== (string) $row['model'] ? (string) $row['model'] : '—' ); ?></td>
									<td><?php echo esc_html( (string) $row['latency_ms'] . ' ms' ); ?></td>
									<td>
										<?php if ( ! empty( $row['ok'] ) ) : ?>
											<span class="wai-pill is-ok"><?php esc_html_e( 'OK', 'wsp-elementor-product' ); ?></span>
										<?php else : ?>
											<span class="wai-pill is-fail" title="<?php echo esc_attr( (string) $row['note'] ); ?>"><?php esc_html_e( 'Error', 'wsp-elementor-product' ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</section>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Number of live-chat sessions awaiting a reply.
	 */
	public static function waiting_chats(): int {
		if ( ! class_exists( __NAMESPACE__ . '\\AI_Live_Chat' ) ) {
			return 0;
		}
		return AI_Live_Chat::count_waiting();
	}

	/**
	 * VIP customers in the RFM snapshot.
	 */
	public static function vip_count(): int {
		if ( ! class_exists( __NAMESPACE__ . '\\AI_RFM' ) ) {
			return 0;
		}
		$counts = AI_RFM::segment_counts();
		return (int) ( $counts['vip'] ?? 0 );
	}
}
