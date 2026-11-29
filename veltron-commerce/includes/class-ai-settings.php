<?php
/**
 * AI module settings screens (Concierge, Live Chat, Smart Search).
 *
 * A single, consistent settings surface for the three storefront AI modules.
 * Each page writes into the option the module already reads, so the settings
 * and the runtime stay in lockstep — no duplicated defaults.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_Settings {

	const PAGE_CONCIERGE = 'wsp-ai-concierge-settings';
	const PAGE_SEARCH    = 'wsp-ai-search-settings';
	const NONCE          = 'wsp_ai_module_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenus' ), 31 );
		add_action( 'admin_post_wsp_ai_module_save', array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Register the two screens.
	 */
	public static function register_submenus(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'AI Concierge & Live Chat', 'wsp-elementor-product' ),
			__( 'AI Concierge', 'wsp-elementor-product' ),
			$cap,
			self::PAGE_CONCIERGE,
			array( __CLASS__, 'render_concierge' )
		);
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'AI Smart Search', 'wsp-elementor-product' ),
			__( 'AI Smart Search', 'wsp-elementor-product' ),
			$cap,
			self::PAGE_SEARCH,
			array( __CLASS__, 'render_search' )
		);
	}

	/**
	 * Shared save handler.
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE );

		$module = isset( $_POST['wsp_module'] ) ? sanitize_key( wp_unslash( (string) $_POST['wsp_module'] ) ) : '';
		$raw    = isset( $_POST['cfg'] ) && is_array( $_POST['cfg'] ) ? wp_unslash( $_POST['cfg'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		switch ( $module ) {
			case 'concierge':
				$cfg  = AI_Concierge::config();
				$map  = array(
					'enabled'               => 'toggle',
					'floating'              => 'toggle',
					'position'              => 'enum:right,left',
					'bubble_style'          => 'enum:aurora,minimal,obsidian,glass',
					'accent'                => 'color',
					'title'                 => 'text',
					'subtitle'             => 'text',
					'greeting'             => 'textarea',
					'card_style'           => 'enum:cards,list,carousel',
					'max_cards'            => 'int:1,6',
					'allow_order_lookup'   => 'toggle',
					'allow_handoff'        => 'toggle',
					'require_email_handoff' => 'toggle',
					'auto_open_seconds'    => 'int:0,120',
					'auto_open_once'       => 'toggle',
					'collect_lead'         => 'toggle',
					'show_mode_badge'      => 'toggle',
					'hide_on_cart_checkout' => 'toggle',
					'sound'                => 'toggle',
					'quick_replies'        => 'lines',
				);
				$cfg   = self::apply( $cfg, $raw, $map );
				update_option( AI_Concierge::OPTION_CONFIG, $cfg, false );
				$target = self::PAGE_CONCIERGE;
				break;

			case 'livechat':
				$cfg = AI_Live_Chat::config();
				$map = array(
					'enabled'        => 'toggle',
					'agent_name'     => 'text',
					'working_hours'  => 'text',
					'offline_message' => 'textarea',
					'poll_interval'  => 'int:2,15',
					'notify_sound'   => 'toggle',
					'notify_desktop' => 'toggle',
					'auto_ai_first'  => 'toggle',
					'ai_greeting'    => 'textarea',
					'visitor_typing' => 'toggle',
					'quick_replies'  => 'lines',
					'retention_days' => 'int:7,730',
					'email_transcript' => 'toggle',
				);
				$cfg = self::apply( $cfg, $raw, $map );
				update_option( 'wsp_ai_livechat_config', $cfg, false );
				$target = self::PAGE_CONCIERGE . '&tab=livechat';
				break;

			case 'search':
				$cfg = AI_Search::config();
				$map = array(
					'enable_voice'   => 'toggle',
					'enable_visual'  => 'toggle',
					'typo_tolerance' => 'toggle',
					'min_chars'      => 'int:1,5',
					'debounce_ms'    => 'int:80,900',
					'show_reasons'   => 'toggle',
					'show_popular'   => 'toggle',
					'max_results'    => 'int:4,24',
					'color_style'    => 'enum:gold,ink,rose,mint,violet',
					'layout'         => 'enum:pill,panel,minimal',
					'placeholder'    => 'text',
					'llm_rerank'     => 'toggle',
					'rate_limit'     => 'int:5,600',
					'auto_place'     => 'toggle',
					'auto_mode'      => 'enum:overlay,inline',
					'auto_pages'     => 'enum:all,shop,home',
				);
				$cfg = self::apply( $cfg, $raw, $map );
				update_option( 'wsp_ai_search_config', $cfg, false );
				$target = self::PAGE_SEARCH;
				break;

			default:
				$target = 'wsp-ai-hub';
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . $target . '&ai_saved=1' ) );
		exit;
	}

	/**
	 * Sanitise a config array against a rule map.
	 *
	 * @param array<string, mixed> $cfg  Existing config.
	 * @param array<string, mixed> $raw  Submitted values.
	 * @param array<string, string> $map  Key => rule.
	 * @return array<string, mixed>
	 */
	private static function apply( array $cfg, array $raw, array $map ): array {
		foreach ( $map as $key => $rule ) {
			$rule = explode( ':', $rule, 2 );
			$type = $rule[0];
			$args = $rule[1] ?? '';

			if ( 'toggle' === $type ) {
				$cfg[ $key ] = empty( $raw[ $key ] ) ? 'no' : 'yes';
				continue;
			}
			if ( ! array_key_exists( $key, $raw ) && 'lines' !== $type ) {
				continue;
			}
			$value = $raw[ $key ] ?? '';
			switch ( $type ) {
				case 'int':
					list( $min, $max ) = array_pad( array_map( 'intval', explode( ',', $args ) ), 2, 9999 );
					$cfg[ $key ] = max( $min, min( $max, absint( $value ) ) );
					break;
				case 'enum':
					$allowed     = explode( ',', $args );
					$cfg[ $key ] = in_array( (string) $value, $allowed, true ) ? (string) $value : ( $allowed[0] ?? '' );
					break;
				case 'color':
					$color       = sanitize_hex_color( (string) $value );
					$cfg[ $key ] = $color ? $color : '#ad8348';
					break;
				case 'textarea':
					$cfg[ $key ] = sanitize_textarea_field( (string) $value );
					break;
				case 'lines':
					$lines = preg_split( '/\r\n|\r|\n/', (string) $value );
					$lines = array_values( array_filter( array_map( 'sanitize_text_field', (array) $lines ) ) );
					$cfg[ $key ] = array_slice( $lines, 0, 12 );
					break;
				default:
					$cfg[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $cfg;
	}

	/**
	 * Render the concierge + live-chat settings screen.
	 */
	public static function render_concierge(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wsp-elementor-product' ) );
		}
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'concierge'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab = in_array( $tab, array( 'concierge', 'livechat', 'appearance' ), true ) ? $tab : 'concierge';
		$c   = AI_Concierge::config();
		$lc  = AI_Live_Chat::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-ai-admin', WSP_PLUGIN_URL . 'assets/css/wsp-ai-admin.css', array(), $ver );
		?>
		<div class="wrap wsp-aihub" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<?php if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) : ?>
				<?php Admin_Hub::render_hub_header( self::PAGE_CONCIERGE ); ?>
			<?php endif; ?>
			<?php if ( isset( $_GET['ai_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'wsp-elementor-product' ); ?></p></div>
			<?php endif; ?>

			<div class="wai-hero">
				<div class="wai-hero-copy">
					<span class="wai-kicker"><?php esc_html_e( 'AI Concierge', 'wsp-elementor-product' ); ?></span>
					<h2><?php esc_html_e( 'A shop assistant that never sleeps', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Place the concierge anywhere with the shortcode or the Elementor widget, or let the floating bubble follow visitors across the store.', 'wsp-elementor-product' ); ?></p>
				</div>
				<div class="wai-hero-badge is-check">
					<strong><?php esc_html_e( 'Shortcode', 'wsp-elementor-product' ); ?></strong>
					<code class="wai-copyable" data-copy="[veltron_ai_concierge]">[veltron_ai_concierge]</code>
					<button type="button" class="button button-small wai-copy-btn"><?php esc_html_e( 'Copy', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>

			<nav class="nav-tab-wrapper wai-tabs">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CONCIERGE ) ); ?>" class="nav-tab <?php echo 'concierge' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Concierge', 'wsp-elementor-product' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CONCIERGE . '&tab=appearance' ) ); ?>" class="nav-tab <?php echo 'appearance' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Look & feel', 'wsp-elementor-product' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PAGE_CONCIERGE . '&tab=livechat' ) ); ?>" class="nav-tab <?php echo 'livechat' === $tab ? 'nav-tab-active' : ''; ?>"><?php esc_html_e( 'Live chat agents', 'wsp-elementor-product' ); ?></a>
			</nav>

			<?php if ( 'livechat' === $tab ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wai-form wai-card">
					<input type="hidden" name="action" value="wsp_ai_module_save" />
					<input type="hidden" name="wsp_module" value="livechat" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h3><?php esc_html_e( 'Human handoff & real-time desk', 'wsp-elementor-product' ); ?></h3>
					<p class="wai-hint"><?php esc_html_e( 'When the bot cannot help, or the visitor asks for a human, the conversation moves to the Live Chat Desk with a sound alert for your team.', 'wsp-elementor-product' ); ?></p>
					<div class="wai-fields">
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[enabled]" value="1" <?php checked( 'yes', (string) $lc['enabled'] ); ?> /><span><?php esc_html_e( 'Enable live chat handoff', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[auto_ai_first]" value="1" <?php checked( 'yes', (string) $lc['auto_ai_first'] ); ?> /><span><?php esc_html_e( 'AI answers first, human takes over on request', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[notify_sound]" value="1" <?php checked( 'yes', (string) $lc['notify_sound'] ); ?> /><span><?php esc_html_e( 'Play a sound alert for new messages', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[notify_desktop]" value="1" <?php checked( 'yes', (string) $lc['notify_desktop'] ); ?> /><span><?php esc_html_e( 'Browser desktop notifications', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[visitor_typing]" value="1" <?php checked( 'yes', (string) $lc['visitor_typing'] ); ?> /><span><?php esc_html_e( 'Show typing indicator to visitors', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field"><span><?php esc_html_e( 'Agent display name', 'wsp-elementor-product' ); ?></span><input type="text" name="cfg[agent_name]" value="<?php echo esc_attr( (string) $lc['agent_name'] ); ?>" placeholder="<?php esc_attr_e( 'Veltron Support', 'wsp-elementor-product' ); ?>" /></label>
						<label class="wai-field"><span><?php esc_html_e( 'Working hours', 'wsp-elementor-product' ); ?></span><input type="text" name="cfg[working_hours]" value="<?php echo esc_attr( (string) $lc['working_hours'] ); ?>" /></label>
						<label class="wai-field"><span><?php esc_html_e( 'Refresh interval (seconds)', 'wsp-elementor-product' ); ?></span><input type="number" min="2" max="15" name="cfg[poll_interval]" value="<?php echo esc_attr( (string) $lc['poll_interval'] ); ?>" /></label>
						<label class="wai-field"><span><?php esc_html_e( 'Keep conversations (days)', 'wsp-elementor-product' ); ?></span><input type="number" min="7" max="730" name="cfg[retention_days]" value="<?php echo esc_attr( (string) $lc['retention_days'] ); ?>" /></label>
						<label class="wai-field wai-field-full"><span><?php esc_html_e( 'Offline message', 'wsp-elementor-product' ); ?></span><textarea name="cfg[offline_message]" rows="2"><?php echo esc_textarea( (string) $lc['offline_message'] ); ?></textarea></label>
						<label class="wai-field wai-field-full"><span><?php esc_html_e( 'Agent quick replies (one per line)', 'wsp-elementor-product' ); ?></span><textarea name="cfg[quick_replies]" rows="5"><?php echo esc_textarea( implode( "\n", (array) $lc['quick_replies'] ) ); ?></textarea></label>
					</div>
					<div class="wai-form-actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save live chat settings', 'wsp-elementor-product' ); ?></button>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-ai-live-chat' ) ); ?>"><?php esc_html_e( 'Open the Live Chat Desk', 'wsp-elementor-product' ); ?></a>
					</div>
				</form>

			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wai-form wai-card">
					<input type="hidden" name="action" value="wsp_ai_module_save" />
					<input type="hidden" name="wsp_module" value="concierge" />
					<?php wp_nonce_field( self::NONCE ); ?>

					<div class="wai-fields">
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[enabled]" value="1" <?php checked( 'yes', (string) $c['enabled'] ); ?> /><span><?php esc_html_e( 'Enable the concierge', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[floating]" value="1" <?php checked( 'yes', (string) $c['floating'] ); ?> /><span><?php esc_html_e( 'Show the floating bubble on every page', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[hide_on_cart_checkout]" value="1" <?php checked( 'yes', (string) $c['hide_on_cart_checkout'] ); ?> /><span><?php esc_html_e( 'Hide on cart & checkout (avoid distractions)', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[allow_order_lookup]" value="1" <?php checked( 'yes', (string) $c['allow_order_lookup'] ); ?> /><span><?php esc_html_e( 'Allow order-status questions', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[allow_handoff]" value="1" <?php checked( 'yes', (string) $c['allow_handoff'] ); ?> /><span><?php esc_html_e( 'Allow handoff to a human agent', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[sound]" value="1" <?php checked( 'yes', (string) $c['sound'] ); ?> /><span><?php esc_html_e( 'Sound on new bot replies', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field"><span><?php esc_html_e( 'Auto-open after (seconds, 0 = never)', 'wsp-elementor-product' ); ?></span><input type="number" min="0" max="120" name="cfg[auto_open_seconds]" value="<?php echo esc_attr( (string) $c['auto_open_seconds'] ); ?>" /></label>
						<label class="wai-field"><span><?php esc_html_e( 'Products per answer', 'wsp-elementor-product' ); ?></span><input type="number" min="1" max="6" name="cfg[max_cards]" value="<?php echo esc_attr( (string) $c['max_cards'] ); ?>" /></label>
						<label class="wai-field wai-field-full"><span><?php esc_html_e( 'Title', 'wsp-elementor-product' ); ?></span><input type="text" name="cfg[title]" value="<?php echo esc_attr( (string) $c['title'] ); ?>" /></label>
						<label class="wai-field wai-field-full"><span><?php esc_html_e( 'Subtitle', 'wsp-elementor-product' ); ?></span><input type="text" name="cfg[subtitle]" value="<?php echo esc_attr( (string) $c['subtitle'] ); ?>" /></label>
						<label class="wai-field wai-field-full"><span><?php esc_html_e( 'Greeting message', 'wsp-elementor-product' ); ?></span><textarea name="cfg[greeting]" rows="2"><?php echo esc_textarea( (string) $c['greeting'] ); ?></textarea></label>
						<label class="wai-field wai-field-full"><span><?php esc_html_e( 'Quick replies (one per line)', 'wsp-elementor-product' ); ?></span><textarea name="cfg[quick_replies]" rows="5"><?php echo esc_textarea( implode( "\n", (array) $c['quick_replies'] ) ); ?></textarea></label>
					</div>

					<?php if ( 'appearance' === $tab ) : ?>
						<h4 class="wai-subhead"><?php esc_html_e( 'Appearance', 'wsp-elementor-product' ); ?></h4>
						<div class="wai-fields">
							<label class="wai-field"><span><?php esc_html_e( 'Bubble position', 'wsp-elementor-product' ); ?></span>
								<select name="cfg[position]">
									<option value="right" <?php selected( 'right', (string) $c['position'] ); ?>><?php esc_html_e( 'Bottom right', 'wsp-elementor-product' ); ?></option>
									<option value="left" <?php selected( 'left', (string) $c['position'] ); ?>><?php esc_html_e( 'Bottom left', 'wsp-elementor-product' ); ?></option>
								</select>
							</label>
							<label class="wai-field"><span><?php esc_html_e( 'Bubble style', 'wsp-elementor-product' ); ?></span>
								<select name="cfg[bubble_style]">
									<?php foreach ( array( 'aurora' => __( 'Aurora gold', 'wsp-elementor-product' ), 'minimal' => __( 'Minimal', 'wsp-elementor-product' ), 'obsidian' => __( 'Obsidian', 'wsp-elementor-product' ), 'glass' => __( 'Frosted glass', 'wsp-elementor-product' ) ) as $slug => $label ) : ?>
										<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, (string) $c['bubble_style'] ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
							<label class="wai-field"><span><?php esc_html_e( 'Product card layout', 'wsp-elementor-product' ); ?></span>
								<select name="cfg[card_style]">
									<option value="cards" <?php selected( 'cards', (string) $c['card_style'] ); ?>><?php esc_html_e( 'Cards', 'wsp-elementor-product' ); ?></option>
									<option value="list" <?php selected( 'list', (string) $c['card_style'] ); ?>><?php esc_html_e( 'List', 'wsp-elementor-product' ); ?></option>
									<option value="carousel" <?php selected( 'carousel', (string) $c['card_style'] ); ?>><?php esc_html_e( 'Carousel', 'wsp-elementor-product' ); ?></option>
								</select>
							</label>
							<label class="wai-field"><span><?php esc_html_e( 'Accent colour', 'wsp-elementor-product' ); ?></span><input type="color" name="cfg[accent]" value="<?php echo esc_attr( (string) $c['accent'] ); ?>" /></label>
							<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[show_mode_badge]" value="1" <?php checked( 'yes', (string) $c['show_mode_badge'] ); ?> /><span><?php esc_html_e( 'Show the “AI” badge in the header', 'wsp-elementor-product' ); ?></span></label>
							<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[auto_open_once]" value="1" <?php checked( 'yes', (string) $c['auto_open_once'] ); ?> /><span><?php esc_html_e( 'Auto-open only once per visitor', 'wsp-elementor-product' ); ?></span></label>
						</div>
					<?php endif; ?>

					<div class="wai-form-actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save concierge settings', 'wsp-elementor-product' ); ?></button>
						<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-ai-live-chat' ) ); ?>"><?php esc_html_e( 'Open the Live Chat Desk', 'wsp-elementor-product' ); ?></a>
					</div>
				</form>
			<?php endif; ?>

			<section class="wai-card">
				<h3><?php esc_html_e( 'How to place it', 'wsp-elementor-product' ); ?></h3>
				<ul class="wai-list">
					<li><strong><?php esc_html_e( 'Shortcode', 'wsp-elementor-product' ); ?></strong> <code>[veltron_ai_concierge]</code> — <?php esc_html_e( 'drops the full chat panel into any page.', 'wsp-elementor-product' ); ?></li>
					<li><strong><?php esc_html_e( 'Elementor', 'wsp-elementor-product' ); ?></strong> — <?php esc_html_e( 'widget “Veltron AI Concierge” under “Veltron Commerce”.', 'wsp-elementor-product' ); ?></li>
					<li><strong><?php esc_html_e( 'Floating bubble', 'wsp-elementor-product' ); ?></strong> — <?php esc_html_e( 'enabled above; appears site-wide with no extra setup.', 'wsp-elementor-product' ); ?></li>
				</ul>
			</section>
		</div>
		<?php
	}

	/**
	 * Render the smart-search settings screen.
	 */
	public static function render_search(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wsp-elementor-product' ) );
		}
		$cfg = AI_Search::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-ai-admin', WSP_PLUGIN_URL . 'assets/css/wsp-ai-admin.css', array(), $ver );
		?>
		<div class="wrap wsp-aihub" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<?php if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) : ?>
				<?php Admin_Hub::render_hub_header( self::PAGE_SEARCH ); ?>
			<?php endif; ?>
			<?php if ( isset( $_GET['ai_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved.', 'wsp-elementor-product' ); ?></p></div>
			<?php endif; ?>

			<div class="wai-hero">
				<div class="wai-hero-copy">
					<span class="wai-kicker"><?php esc_html_e( 'AI Smart Search', 'wsp-elementor-product' ); ?></span>
					<h2><?php esc_html_e( 'Search that understands people', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Forgiving of typos, tolerant of long sentences, and able to answer “something warm under 50 €”. Voice and photo search included, no usage limits.', 'wsp-elementor-product' ); ?></p>
				</div>
				<div class="wai-hero-badge is-check">
					<strong><?php esc_html_e( 'Shortcode', 'wsp-elementor-product' ); ?></strong>
					<code class="wai-copyable" data-copy="[veltron_ai_search]">[veltron_ai_search]</code>
					<button type="button" class="button button-small wai-copy-btn"><?php esc_html_e( 'Copy', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wai-form wai-card">
				<input type="hidden" name="action" value="wsp_ai_module_save" />
				<input type="hidden" name="wsp_module" value="search" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<div class="wai-fields">
					<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[enable_voice]" value="1" <?php checked( 'yes', (string) $cfg['enable_voice'] ); ?> /><span><?php esc_html_e( 'Voice search (Web Speech API)', 'wsp-elementor-product' ); ?></span></label>
					<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[enable_visual]" value="1" <?php checked( 'yes', (string) $cfg['enable_visual'] ); ?> /><span><?php esc_html_e( 'Image search with automatic colour extraction', 'wsp-elementor-product' ); ?></span></label>
					<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[typo_tolerance]" value="1" <?php checked( 'yes', (string) $cfg['typo_tolerance'] ); ?> /><span><?php esc_html_e( 'Typo tolerance & “did you mean”', 'wsp-elementor-product' ); ?></span></label>
					<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[show_reasons]" value="1" <?php checked( 'yes', (string) $cfg['show_reasons'] ); ?> /><span><?php esc_html_e( 'Explain why a product matched', 'wsp-elementor-product' ); ?></span></label>
					<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[show_popular]" value="1" <?php checked( 'yes', (string) $cfg['show_popular'] ); ?> /><span><?php esc_html_e( 'Show trending searches when empty', 'wsp-elementor-product' ); ?></span></label>
					<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[llm_rerank]" value="1" <?php checked( 'yes', (string) $cfg['llm_rerank'] ); ?> /><span><?php esc_html_e( 'Use the AI engine to re-rank results', 'wsp-elementor-product' ); ?></span></label>
					<label class="wai-field"><span><?php esc_html_e( 'Layout', 'wsp-elementor-product' ); ?></span>
						<select name="cfg[layout]">
							<option value="pill" <?php selected( 'pill', (string) $cfg['layout'] ); ?>><?php esc_html_e( 'Pill (rounded)', 'wsp-elementor-product' ); ?></option>
							<option value="panel" <?php selected( 'panel', (string) $cfg['layout'] ); ?>><?php esc_html_e( 'Panel', 'wsp-elementor-product' ); ?></option>
							<option value="minimal" <?php selected( 'minimal', (string) $cfg['layout'] ); ?>><?php esc_html_e( 'Minimal underline', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>
					<label class="wai-field"><span><?php esc_html_e( 'Colour palette', 'wsp-elementor-product' ); ?></span>
						<select name="cfg[color_style]">
							<?php foreach ( array( 'gold' => 'Gold', 'ink' => 'Ink', 'rose' => 'Rose', 'mint' => 'Mint', 'violet' => 'Violet' ) as $slug => $label ) : ?>
								<option value="<?php echo esc_attr( $slug ); ?>" <?php selected( $slug, (string) $cfg['color_style'] ); ?>><?php echo esc_html( $label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="wai-field"><span><?php esc_html_e( 'Results per query', 'wsp-elementor-product' ); ?></span><input type="number" min="4" max="24" name="cfg[max_results]" value="<?php echo esc_attr( (string) $cfg['max_results'] ); ?>" /></label>
					<label class="wai-field"><span><?php esc_html_e( 'Minimum characters', 'wsp-elementor-product' ); ?></span><input type="number" min="1" max="5" name="cfg[min_chars]" value="<?php echo esc_attr( (string) $cfg['min_chars'] ); ?>" /></label>
					<label class="wai-field"><span><?php esc_html_e( 'Typing delay (ms)', 'wsp-elementor-product' ); ?></span><input type="number" min="80" max="900" step="20" name="cfg[debounce_ms]" value="<?php echo esc_attr( (string) $cfg['debounce_ms'] ); ?>" /></label>
					<label class="wai-field"><span><?php esc_html_e( 'Requests / minute / visitor', 'wsp-elementor-product' ); ?></span><input type="number" min="5" max="600" name="cfg[rate_limit]" value="<?php echo esc_attr( (string) $cfg['rate_limit'] ); ?>" /></label>
					<label class="wai-field wai-field-full"><span><?php esc_html_e( 'Custom placeholder (empty = multilingual default)', 'wsp-elementor-product' ); ?></span><input type="text" name="cfg[placeholder]" value="<?php echo esc_attr( (string) $cfg['placeholder'] ); ?>" /></label>
				</div>
				<div class="wai-form-actions">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save search settings', 'wsp-elementor-product' ); ?></button>
				</div>
			</form>

			<section class="wai-card">
				<h3><?php esc_html_e( 'Placement', 'wsp-elementor-product' ); ?></h3>
				<p class="wai-hint"><?php esc_html_e( 'A shortcode on its own is inert until someone adds it. Turn this on and search appears by itself on the storefront.', 'wsp-elementor-product' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="wsp_ai_module_save" />
					<input type="hidden" name="wsp_module" value="search" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<div class="wai-form-grid">
						<label class="wai-field wai-field-check"><input type="checkbox" name="cfg[auto_place]" value="1" <?php checked( 'yes', (string) $cfg['auto_place'] ); ?> /><span><?php esc_html_e( 'Show search automatically on the storefront', 'wsp-elementor-product' ); ?></span></label>
						<label class="wai-field"><span><?php esc_html_e( 'Mode', 'wsp-elementor-product' ); ?></span>
							<select name="cfg[auto_mode]">
								<option value="overlay" <?php selected( (string) $cfg['auto_mode'], 'overlay' ); ?>><?php esc_html_e( 'Floating trigger + full-width overlay', 'wsp-elementor-product' ); ?></option>
								<option value="inline" <?php selected( (string) $cfg['auto_mode'], 'inline' ); ?>><?php esc_html_e( 'Inline only (use the shortcode)', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>
						<label class="wai-field"><span><?php esc_html_e( 'Pages', 'wsp-elementor-product' ); ?></span>
							<select name="cfg[auto_pages]">
								<option value="all" <?php selected( (string) $cfg['auto_pages'], 'all' ); ?>><?php esc_html_e( 'Every page', 'wsp-elementor-product' ); ?></option>
								<option value="shop" <?php selected( (string) $cfg['auto_pages'], 'shop' ); ?>><?php esc_html_e( 'Shop and categories only', 'wsp-elementor-product' ); ?></option>
								<option value="home" <?php selected( (string) $cfg['auto_pages'], 'home' ); ?>><?php esc_html_e( 'Home page only', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>
					</div>
					<p class="wai-hint"><?php esc_html_e( 'Skipped on cart, checkout and account pages. If the Veltron store header is on and shows its own search, this stays quiet to avoid two search boxes.', 'wsp-elementor-product' ); ?></p>
					<p class="wai-hint"><?php esc_html_e( 'Press / anywhere to open the overlay, Esc to close.', 'wsp-elementor-product' ); ?></p>
					<div class="wai-form-actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save placement', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>
			</section>

			<section class="wai-card">
				<h3><?php esc_html_e( 'Embed it yourself', 'wsp-elementor-product' ); ?></h3>
				<ul class="wai-list">
					<li><code>[veltron_ai_search]</code> — <?php esc_html_e( 'full search panel with suggestions, wherever you paste it.', 'wsp-elementor-product' ); ?></li>
					<li><code>[veltron_ai_search layout="minimal"]</code> — <?php esc_html_e( 'slim bar for headers.', 'wsp-elementor-product' ); ?></li>
					<li><?php esc_html_e( 'Elementor widget “Veltron AI Smart Search” (same options as widget controls).', 'wsp-elementor-product' ); ?></li>
				</ul>
			</section>
		</div>
		<?php
	}
}
