<?php
/**
 * Integrated Luxury Cart Engine, Admin_Hub Governance & Loyalty Cart Integration.
 *
 * Takes full plugin ownership of the `Likadeo Luxury Cart` v2.0.1 widget (`likadeo_luxury_cart` /
 * `[likadeo_cart]`) while keeping its exact visual styling untouched, adding centralized Admin_Hub
 * governance, conflict-safe legacy snippet detection, and built-in Elementor controls & live
 * rendering for the Loyalty Points Top Progress Bar and Summary Banner inside the Cart widget.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Luxury_Cart {

	const OPTION_KEY        = 'wsp_luxury_cart_config';
	const MENU_SLUG         = 'wsp-luxury-cart';
	const NONCE_SAVE        = 'wsp_cart_save_config';
	const NONCE_ASSIGN_PAGE = 'wsp_cart_assign_page';

	/**
	 * Cached admin config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $admin_cfg_cache = null;

	/**
	 * Active render-time cfg.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $active_cfg = null;

	/**
	 * Whether Luxury Cart rendered on current request.
	 *
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * Whether standalone Likadeo Luxury Cart snippet/plugin is already active.
	 *
	 * @var bool
	 */
	private static $snippet_conflict = false;

	/**
	 * Guard against duplicate `<style id="likadeo-cart-head-css">` printing.
	 *
	 * @var bool
	 */
	private static $head_css_printed = false;

	/**
	 * Track rendered flag.
	 */
	public static function was_rendered(): bool {
		return self::$rendered;
	}

	/**
	 * Detect active standalone snippet/plugin conflict.
	 */
	public static function has_snippet_conflict(): bool {
		return self::$snippet_conflict;
	}

	/**
	 * Check whether module is enabled via Admin_Hub & global settings.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'luxury_cart' ) ) {
			return false;
		}
		$cfg = self::get_admin_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Saved admin defaults for Cart widget & shortcode.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_admin_defaults(): array {
		return array(
			'enabled'                  => 'yes',
			'enforce_global'           => 'no',
			'cart_style_preset'        => 'atelier_classic',
			// Single-Page Express Boutique Cart by default (multistep & 2-step remain optional).
			'cart_layout_mode'         => 'single_page',
			'stepper_style'            => 'floating_pills',
			'step_navigation_mode'     => 'free_jump',
			'show_step_progress_pct'   => 'yes',
			'enable_step_delivery'     => 'yes',
			'enable_step_rewards'      => 'yes',
			'show_quick_note_chips'    => 'yes',
			'require_final_confirm'    => 'yes',
			'auto_scroll_step'         => 'yes',
			// Colors & Surface Tokens (full parity with Elementor Style tab).
			'primary_color'            => '',
			'accent_color'             => '',
			'bg_color'                 => '',
			'card_color'               => '',
			'soft_color'               => '',
			'text_color'               => '',
			'muted_color'              => '',
			'border_color'             => '',
			'sp_bg_color'              => '',
			'qv_bg_color'              => '',
			'saved_bg_color'           => '',
			'success_color'            => '',
			'danger_color'             => '',
			'summary_bg_color'         => '',
			'btn_text_color'           => '',
			// Multistep & Confirmation Design Tokens.
			'stepper_bg_color'         => '',
			'stepper_active_bg'        => '',
			'stepper_active_text'      => '',
			'stepper_done_color'       => '',
			'stepper_line_color'       => '',
			'confirm_box_bg'           => '',
			'confirm_box_border'       => '',
			'stepper_radius'           => 14,
			// Dimensions & Spacing.
			'card_radius'              => 16,
			'btn_radius'               => 12,
			'card_pad'                 => 30,
			'max_width'                => 1240,
			'col_gap'                  => 36,
			'summary_width'            => 400,
			'sticky_top'               => 120,
			'bar_bottom'               => 0,
			'img_size'                 => 82,
			'img_radius'               => 12,
			// Core Cart Controls & Advanced Item Capabilities.
			'show_shipping_bar'        => 'yes',
			'show_clear'               => 'yes',
			'show_share_bag'           => 'yes',
			'show_unit_price'          => 'yes',
			'show_sku'                 => 'no',
			'show_line_savings'        => 'yes',
			'show_item_loyalty_pts'    => 'yes',
			'show_item_quick_view'     => 'no',
			'show_item_variant_switch' => 'yes',
			'show_save_for_later'      => 'yes',
			'show_coupon'              => 'yes',
			'show_trust'               => 'yes',
			'trust_badges'             => array( '1', '2', '3', '4' ),
			'show_continue'            => 'yes',
			'show_cross_sells'         => 'yes',
			'show_mobile_bar'          => 'yes',
			'sticky'                   => 'yes',
			'show_loyalty_bar'         => 'yes',
			'show_loyalty_notice'      => 'yes',
			'loyalty_bar_position'     => 'top',
			'free_threshold'           => 0,
			'cross_limit'              => 8,
			// Minimal Carousel & Smart Pairing Engine (no artificial limits).
			'pairing_mode'             => 'smart_auto',
			'pairing_placement'        => 'below_items',
			'pairing_layout'           => 'carousel',
			'pairing_card_density'     => 'balanced',
			'pairing_cols_desktop'     => 4,
			'pairing_cols_tablet'      => 3,
			'pairing_cols_mobile'      => 2,
			'pairing_arrows'           => 'yes',
			'pairing_dots'             => 'yes',
			'pairing_autoplay'         => 'no',
			'pairing_autoplay_speed'   => 4500,
			'pairing_img_ratio'        => '1/1',
			'pairing_hover_second_img' => 'yes',
			'pairing_visible_count'    => 10,
			'pairing_pool_limit'       => 0,
			'pairing_allow_variable'   => 'yes',
			'show_pairing_tabs'        => 'yes',
			'show_summary_booster'     => 'yes',
			// Quick-View Popup (disabled in cart UX).
			'enable_quick_view'        => 'no',
			'qv_show_gallery'          => 'yes',
			'qv_show_rating'           => 'yes',
			'qv_show_short_desc'       => 'yes',
			'qv_show_specs'            => 'yes',
			'qv_show_stock'            => 'yes',
			'qv_show_loyalty'          => 'yes',
			'qv_show_full_link'        => 'yes',
			// Conversion, Delivery, Estimator, Gift Studio & Payment Badges.
			'enable_milestones'        => 'yes',
			'show_available_coupons'   => 'yes',
			'show_cart_gift_wrap'      => 'yes',
			'show_order_note'          => 'yes',
			'show_savings_banner'      => 'yes',
			'show_low_stock_badge'     => 'yes',
			'low_stock_threshold'      => 5,
			'show_reservation_bar'     => 'yes',
			'reservation_minutes'      => 15,
			'show_est_delivery'        => 'yes',
			'est_delivery_min'         => 2,
			'est_delivery_max'         => 4,
			'show_shipping_estimator'  => 'yes',
			'show_payment_icons'       => 'yes',
			'payment_methods'          => array( 'visa', 'mastercard', 'applepay', 'paypal', 'ssl' ),
			'pairing_rules'            => array(),
			'milestones'               => array(),
			'custom_texts'             => array(),
		);
	}

	/**
	 * Load merged saved admin configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_admin_config(): array {
		if ( null !== self::$admin_cfg_cache ) {
			return self::$admin_cfg_cache;
		}
		$saved = get_option( self::OPTION_KEY, null );
		$defs  = self::get_admin_defaults();
		if ( ! is_array( $saved ) ) {
			self::$admin_cfg_cache = $defs;
			return self::$admin_cfg_cache;
		}
		self::$admin_cfg_cache = array_merge( $defs, $saved );
		return self::$admin_cfg_cache;
	}

	/**
	 * Persist admin configuration.
	 *
	 * @param array<string, mixed> $config Configuration array.
	 */
	public static function save_admin_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$admin_cfg_cache = null;
	}

	/**
	 * Bootstrap hooks cleanly.
	 */
	public static function init(): void {
		// Conflict guard against standalone Likadeo Luxury Cart plugin/snippet.
		if ( function_exists( 'likadeo_render_cart_markup' ) || class_exists( '\Likadeo_Luxury_Cart_Elementor_Widget' ) ) {
			self::$snippet_conflict = true;
			if ( is_admin() ) {
				add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 57 );
				add_action( 'admin_notices', array( __CLASS__, 'render_conflict_notice' ) );
			}
			return;
		}

		require_once WSP_PLUGIN_DIR . 'includes/class-luxury-cart-compat.php';

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 57 );
			add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_ASSIGN_PAGE, array( __CLASS__, 'handle_admin_assign_cart_page' ) );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'init', array( __CLASS__, 'maybe_upgrade_to_single_page' ), 4 );
		add_action( 'init', array( __CLASS__, 'ensure_cart' ), 5 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'elementor/frontend/after_register_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'elementor/preview/enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );

		// Fast wc-ajax endpoints (no admin-ajax overhead, page-cache safe nonce retry).
		add_action( 'wc_ajax_likadeo_cart_action', array( __CLASS__, 'handle_cart_ajax' ) );
		add_action( 'wc_ajax_likadeo_cart_nonce', array( __CLASS__, 'ajax_fresh_nonce' ) );

		// Shortcodes (Veltron aliases + legacy compatible tags).
		add_shortcode( 'veltron_cart', array( __CLASS__, 'shortcode_cart' ) );
		add_shortcode( 'likadeo_cart', array( __CLASS__, 'shortcode_cart' ) );
		add_shortcode( 'wsp_cart', array( __CLASS__, 'shortcode_cart' ) );
	}

	/**
	 * One-time upgrade of legacy `fast_2step` defaults to cohesive `single_page` cart flow.
	 * Respects any explicit mode choice saved after this v7.5.3 migration.
	 */
	public static function maybe_upgrade_to_single_page(): void {
		if ( '1' === get_option( 'wsp_cart_v753_single_page_sync', '' ) ) {
			return;
		}
		update_option( 'wsp_cart_v753_single_page_sync', '1', true );

		$saved = get_option( self::OPTION_KEY, null );
		if ( is_array( $saved ) && isset( $saved['cart_layout_mode'] ) && 'fast_2step' === (string) $saved['cart_layout_mode'] ) {
			$saved['cart_layout_mode'] = 'single_page';
			update_option( self::OPTION_KEY, $saved, false );
			self::$admin_cfg_cache = null;
		}

		global $wpdb;
		if ( ! $wpdb instanceof \wpdb ) {
			return;
		}
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s AND meta_value LIKE %s LIMIT 200",
				'_elementor_data',
				'%likadeo_luxury_cart%',
				'%fast_2step%'
			)
		);
		if ( empty( $rows ) || ! is_array( $rows ) ) {
			return;
		}
		foreach ( $rows as $row ) {
			$post_id = isset( $row->post_id ) ? (int) $row->post_id : 0;
			$raw     = isset( $row->meta_value ) ? (string) $row->meta_value : '';
			if ( $post_id <= 0 || '' === $raw ) {
				continue;
			}
			$decoded = json_decode( $raw, true );
			if ( ! is_array( $decoded ) ) {
				continue;
			}
			if ( self::migrate_elementor_cart_nodes( $decoded ) ) {
				update_post_meta( $post_id, '_elementor_data', wp_slash( (string) wp_json_encode( $decoded ) ) );
				delete_post_meta( $post_id, '_elementor_css' );
			}
		}
	}

	/**
	 * Recursively convert legacy `fast_2step` on `likadeo_luxury_cart` widgets to `single_page`.
	 *
	 * @param array<int, array<string, mixed>> $nodes Elementor data tree.
	 */
	private static function migrate_elementor_cart_nodes( array &$nodes ): bool {
		$changed = false;
		foreach ( $nodes as &$node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			if (
				'widget' === ( $node['elType'] ?? '' )
				&& 'likadeo_luxury_cart' === ( $node['widgetType'] ?? '' )
				&& isset( $node['settings'] )
				&& is_array( $node['settings'] )
				&& isset( $node['settings']['cart_layout_mode'] )
				&& 'fast_2step' === (string) $node['settings']['cart_layout_mode']
			) {
				$node['settings']['cart_layout_mode'] = 'single_page';
				$changed                              = true;
			}
			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				if ( self::migrate_elementor_cart_nodes( $node['elements'] ) ) {
					$changed = true;
				}
			}
		}
		unset( $node );
		return $changed;
	}

	/**
	 * Ensure WC()->cart exists (frontend, wc-ajax, Elementor editor AJAX).
	 */
	public static function ensure_cart(): bool {
		if ( ! function_exists( 'WC' ) || ! WC() ) {
			return false;
		}
		$is_editor_or_rest = ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST );
		if ( is_admin() && ! wp_doing_ajax() && ! $is_editor_or_rest ) {
			return false;
		}
		if ( null === WC()->cart || ! ( WC()->cart instanceof \WC_Cart ) ) {
			if ( function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			}
		}
		return ( WC()->cart instanceof \WC_Cart );
	}

	/**
	 * Supported UI override languages (preserves DE/FR + adds FA/EN cleanly).
	 *
	 * @return string[]
	 */
	public static function supported_langs(): array {
		return apply_filters( 'likadeo_cart_languages', array( 'de', 'fr', 'fa', 'en' ) );
	}

	/**
	 * Backwards-compatible alias for supported_langs().
	 *
	 * @return string[]
	 */
	public static function langs(): array {
		return self::supported_langs();
	}

	public static function current_lang(): string {
		$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::current_lang()
			: strtolower( substr( (string) ( function_exists( 'determine_locale' ) ? determine_locale() : get_locale() ), 0, 2 ) );
		return in_array( $lang, self::supported_langs(), true ) ? $lang : 'en';
	}

	public static function sanitize_lang( string $lang ): string {
		$lang = strtolower( sanitize_key( $lang ) );
		return in_array( $lang, self::supported_langs(), true ) ? $lang : self::current_lang();
	}

	/**
	 * Text keys which can be overridden per language inside Elementor widget.
	 *
	 * @return array<string, string>
	 */
	public static function override_keys(): array {
		return array(
			'cart_title'            => __( 'Cart Title', 'wsp-elementor-product' ),
			'checkout'              => __( 'Checkout Button', 'wsp-elementor-product' ),
			'empty_title'           => __( 'Empty Cart — Title', 'wsp-elementor-product' ),
			'empty_desc'            => __( 'Empty Cart — Subtitle', 'wsp-elementor-product' ),
			'empty_btn'             => __( 'Empty Cart — Button', 'wsp-elementor-product' ),
			'continue_shopping'     => __( 'Continue Shopping Link', 'wsp-elementor-product' ),
			'pair_heading'          => __( 'Smart Carousel Heading', 'wsp-elementor-product' ),
			'pair_subtitle'         => __( 'Smart Carousel Subtitle', 'wsp-elementor-product' ),
			'order_summary'         => __( 'Order Summary Heading', 'wsp-elementor-product' ),
			'clear_cart'            => __( 'Clear Cart Button', 'wsp-elementor-product' ),
			'step1_title'           => __( 'Multistep — Step 1 Title (Bag)', 'wsp-elementor-product' ),
			'step2_title'           => __( 'Multistep — Step 2 Title (Delivery & Gift)', 'wsp-elementor-product' ),
			'step3_title'           => __( 'Multistep — Step 3 Title (Coupons & Rewards)', 'wsp-elementor-product' ),
			'step4_title'           => __( 'Multistep — Step 4 Title (Review & Confirm)', 'wsp-elementor-product' ),
			'confirm_checkbox_text' => __( 'Final Confirmation Checkbox Label', 'wsp-elementor-product' ),
			'confirm_cta_label'     => __( 'Final Confirm & Pay Button', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Default runtime cfg seeded from saved admin configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function default_cfg(): array {
		$adm = self::get_admin_config();
		$pos = (string) ( $adm['loyalty_bar_position'] ?? 'top' );
		if ( ! in_array( $pos, array( 'top', 'inside_pane' ), true ) ) {
			$pos = 'top';
		}
		$preset = sanitize_key( (string) ( $adm['cart_style_preset'] ?? 'atelier_classic' ) );
		if ( ! in_array( $preset, array( 'atelier_classic', 'aurora_glass', 'minimal_pure', 'obsidian_vip', 'warm_sand', 'grocery_market', 'bistro_warm', 'perfume_noir' ), true ) ) {
			$preset = 'atelier_classic';
		}
		$layout_mode = sanitize_key( (string) ( $adm['cart_layout_mode'] ?? 'single_page' ) );
		if ( ! in_array( $layout_mode, array( 'fast_2step', 'multistep', 'single_page' ), true ) ) {
			$layout_mode = 'single_page';
		}
		$stepper_style = sanitize_key( (string) ( $adm['stepper_style'] ?? 'floating_pills' ) );
		if ( ! in_array( $stepper_style, array( 'floating_pills', 'timeline_line', 'compact_cards' ), true ) ) {
			$stepper_style = 'floating_pills';
		}
		$step_nav_mode = sanitize_key( (string) ( $adm['step_navigation_mode'] ?? 'free_jump' ) );
		if ( ! in_array( $step_nav_mode, array( 'free_jump', 'guided_locked' ), true ) ) {
			$step_nav_mode = 'free_jump';
		}
		$p_place = sanitize_key( (string) ( $adm['pairing_placement'] ?? 'below_items' ) );
		if ( ! in_array( $p_place, array( 'below_items', 'inside_summary', 'both' ), true ) ) {
			$p_place = 'below_items';
		}
		$p_mode = sanitize_key( (string) ( $adm['pairing_mode'] ?? 'smart_auto' ) );
		if ( ! in_array( $p_mode, array( 'smart_auto', 'cross_sell_only', 'custom_rules_first' ), true ) ) {
			$p_mode = 'smart_auto';
		}
		$p_layout = sanitize_key( (string) ( $adm['pairing_layout'] ?? 'carousel' ) );
		if ( ! in_array( $p_layout, array( 'carousel', 'grid', 'compact_list' ), true ) ) {
			$p_layout = 'carousel';
		}
		$p_density = sanitize_key( (string) ( $adm['pairing_card_density'] ?? 'balanced' ) );
		if ( ! in_array( $p_density, array( 'ultra_minimal', 'balanced', 'detailed' ), true ) ) {
			$p_density = 'balanced';
		}
		$p_ratio = (string) ( $adm['pairing_img_ratio'] ?? '1/1' );
		if ( ! in_array( $p_ratio, array( '1/1', '4/5', '3/4', '4/3' ), true ) ) {
			$p_ratio = '1/1';
		}
		$vis_cnt      = max( 1, (int) ( $adm['pairing_visible_count'] ?? ( $adm['cross_limit'] ?? 10 ) ) );
		$trust_badges = isset( $adm['trust_badges'] ) && is_array( $adm['trust_badges'] ) ? array_values( array_intersect( array( '1', '2', '3', '4' ), array_map( 'strval', $adm['trust_badges'] ) ) ) : array( '1', '2', '3', '4' );
		$pay_methods  = isset( $adm['payment_methods'] ) && is_array( $adm['payment_methods'] ) ? array_values( array_map( 'sanitize_key', $adm['payment_methods'] ) ) : array( 'visa', 'mastercard', 'applepay', 'paypal', 'ssl' );
		$custom_texts = isset( $adm['custom_texts'] ) && is_array( $adm['custom_texts'] ) ? $adm['custom_texts'] : array();

		return array(
			'cart_style_preset'        => $preset,
			'cart_layout_mode'         => $layout_mode,
			'stepper_style'            => $stepper_style,
			'step_navigation_mode'     => $step_nav_mode,
			'show_step_progress_pct'   => ( 'yes' === ( $adm['show_step_progress_pct'] ?? 'yes' ) ) ? 1 : 0,
			'enable_step_delivery'     => ( 'yes' === ( $adm['enable_step_delivery'] ?? 'yes' ) ) ? 1 : 0,
			'enable_step_rewards'      => ( 'yes' === ( $adm['enable_step_rewards'] ?? 'yes' ) ) ? 1 : 0,
			'show_quick_note_chips'    => ( 'yes' === ( $adm['show_quick_note_chips'] ?? 'yes' ) ) ? 1 : 0,
			'require_final_confirm'    => ( 'yes' === ( $adm['require_final_confirm'] ?? 'yes' ) ) ? 1 : 0,
			'auto_scroll_step'         => ( 'yes' === ( $adm['auto_scroll_step'] ?? 'yes' ) ) ? 1 : 0,
			'show_shipping_bar'        => ( 'yes' === ( $adm['show_shipping_bar'] ?? 'yes' ) ) ? 1 : 0,
			'show_clear'               => ( 'yes' === ( $adm['show_clear'] ?? 'yes' ) ) ? 1 : 0,
			'show_share_bag'           => ( 'yes' === ( $adm['show_share_bag'] ?? 'yes' ) ) ? 1 : 0,
			'show_unit_price'          => ( 'yes' === ( $adm['show_unit_price'] ?? 'yes' ) ) ? 1 : 0,
			'show_sku'                 => ( 'yes' === ( $adm['show_sku'] ?? 'no' ) ) ? 1 : 0,
			'show_line_savings'        => ( 'yes' === ( $adm['show_line_savings'] ?? 'yes' ) ) ? 1 : 0,
			'show_item_loyalty_pts'    => ( 'yes' === ( $adm['show_item_loyalty_pts'] ?? 'yes' ) ) ? 1 : 0,
			'show_item_quick_view'     => ( 'yes' === ( $adm['show_item_quick_view'] ?? 'no' ) ) ? 1 : 0,
			'show_item_variant_switch' => ( 'yes' === ( $adm['show_item_variant_switch'] ?? 'yes' ) ) ? 1 : 0,
			'show_save_for_later'      => ( 'yes' === ( $adm['show_save_for_later'] ?? 'yes' ) ) ? 1 : 0,
			'show_coupon'              => ( 'yes' === ( $adm['show_coupon'] ?? 'yes' ) ) ? 1 : 0,
			'show_trust'               => ( 'yes' === ( $adm['show_trust'] ?? 'yes' ) ) ? 1 : 0,
			'show_continue'            => ( 'yes' === ( $adm['show_continue'] ?? 'yes' ) ) ? 1 : 0,
			'show_cross_sells'         => ( 'yes' === ( $adm['show_cross_sells'] ?? 'yes' ) ) ? 1 : 0,
			'show_mobile_bar'          => ( 'yes' === ( $adm['show_mobile_bar'] ?? 'yes' ) ) ? 1 : 0,
			'sticky'                   => ( 'yes' === ( $adm['sticky'] ?? 'yes' ) ) ? 1 : 0,
			'show_loyalty_bar'         => ( 'yes' === ( $adm['show_loyalty_bar'] ?? 'yes' ) ) ? 1 : 0,
			'show_loyalty_notice'      => ( 'yes' === ( $adm['show_loyalty_notice'] ?? 'yes' ) ) ? 1 : 0,
			'loyalty_bar_position'     => $pos,
			'show_loyalty_demo'        => 1,
			'badges'                   => $trust_badges,
			'free_threshold'           => max( 0, (float) ( $adm['free_threshold'] ?? 0 ) ),
			'cross_limit'              => $vis_cnt,
			'pairing_mode'             => $p_mode,
			'pairing_placement'        => $p_place,
			'pairing_layout'           => $p_layout,
			'pairing_card_density'     => $p_density,
			'pairing_cols_desktop'     => max( 1, min( 8, (int) ( $adm['pairing_cols_desktop'] ?? 4 ) ) ),
			'pairing_cols_tablet'      => max( 1, min( 6, (int) ( $adm['pairing_cols_tablet'] ?? 3 ) ) ),
			'pairing_cols_mobile'      => max( 1, min( 4, (int) ( $adm['pairing_cols_mobile'] ?? 2 ) ) ),
			'pairing_arrows'           => ( 'yes' === ( $adm['pairing_arrows'] ?? 'yes' ) ) ? 1 : 0,
			'pairing_dots'             => ( 'yes' === ( $adm['pairing_dots'] ?? 'yes' ) ) ? 1 : 0,
			'pairing_autoplay'         => ( 'yes' === ( $adm['pairing_autoplay'] ?? 'no' ) ) ? 1 : 0,
			'pairing_autoplay_speed'   => max( 1500, min( 15000, (int) ( $adm['pairing_autoplay_speed'] ?? 4500 ) ) ),
			'pairing_img_ratio'        => $p_ratio,
			'pairing_hover_second_img' => ( 'yes' === ( $adm['pairing_hover_second_img'] ?? 'yes' ) ) ? 1 : 0,
			'pairing_visible_count'    => $vis_cnt,
			'pairing_pool_limit'       => max( 0, (int) ( $adm['pairing_pool_limit'] ?? 0 ) ),
			'pairing_allow_variable'   => ( 'yes' === ( $adm['pairing_allow_variable'] ?? 'yes' ) ) ? 'yes' : 'no',
			'show_pairing_tabs'        => ( 'yes' === ( $adm['show_pairing_tabs'] ?? 'yes' ) ) ? 1 : 0,
			'show_summary_booster'     => ( 'yes' === ( $adm['show_summary_booster'] ?? 'yes' ) ) ? 1 : 0,
			// Quick-View Popup.
			'enable_quick_view'        => ( 'yes' === ( $adm['enable_quick_view'] ?? 'no' ) ) ? 1 : 0,
			'qv_show_gallery'          => ( 'yes' === ( $adm['qv_show_gallery'] ?? 'yes' ) ) ? 1 : 0,
			'qv_show_rating'           => ( 'yes' === ( $adm['qv_show_rating'] ?? 'yes' ) ) ? 1 : 0,
			'qv_show_short_desc'       => ( 'yes' === ( $adm['qv_show_short_desc'] ?? 'yes' ) ) ? 1 : 0,
			'qv_show_specs'            => ( 'yes' === ( $adm['qv_show_specs'] ?? 'yes' ) ) ? 1 : 0,
			'qv_show_stock'            => ( 'yes' === ( $adm['qv_show_stock'] ?? 'yes' ) ) ? 1 : 0,
			'qv_show_loyalty'          => ( 'yes' === ( $adm['qv_show_loyalty'] ?? 'yes' ) ) ? 1 : 0,
			'qv_show_full_link'        => ( 'yes' === ( $adm['qv_show_full_link'] ?? 'yes' ) ) ? 1 : 0,
			// Boosters & Delivery & Payment.
			'enable_milestones'        => ( 'yes' === ( $adm['enable_milestones'] ?? 'yes' ) ) ? 1 : 0,
			'show_available_coupons'   => ( 'yes' === ( $adm['show_available_coupons'] ?? 'yes' ) ) ? 1 : 0,
			'show_cart_gift_wrap'      => ( 'yes' === ( $adm['show_cart_gift_wrap'] ?? 'yes' ) ) ? 1 : 0,
			'show_order_note'          => ( 'yes' === ( $adm['show_order_note'] ?? 'yes' ) ) ? 1 : 0,
			'show_savings_banner'      => ( 'yes' === ( $adm['show_savings_banner'] ?? 'yes' ) ) ? 1 : 0,
			'show_low_stock_badge'     => ( 'yes' === ( $adm['show_low_stock_badge'] ?? 'yes' ) ) ? 1 : 0,
			'low_stock_threshold'      => max( 1, (int) ( $adm['low_stock_threshold'] ?? 5 ) ),
			'show_reservation_bar'     => ( 'yes' === ( $adm['show_reservation_bar'] ?? 'yes' ) ) ? 1 : 0,
			'reservation_minutes'      => max( 1, (int) ( $adm['reservation_minutes'] ?? 15 ) ),
			'show_est_delivery'        => ( 'yes' === ( $adm['show_est_delivery'] ?? 'yes' ) ) ? 1 : 0,
			'est_delivery_min'         => max( 1, (int) ( $adm['est_delivery_min'] ?? 2 ) ),
			'est_delivery_max'         => max( 1, (int) ( $adm['est_delivery_max'] ?? 4 ) ),
			'show_shipping_estimator'  => ( 'yes' === ( $adm['show_shipping_estimator'] ?? 'yes' ) ) ? 1 : 0,
			'show_payment_icons'       => ( 'yes' === ( $adm['show_payment_icons'] ?? 'yes' ) ) ? 1 : 0,
			'payment_methods'          => $pay_methods,
			// Visual Tokens.
			'primary_color'            => sanitize_hex_color( (string) ( $adm['primary_color'] ?? '' ) ) ?: '',
			'accent_color'             => sanitize_hex_color( (string) ( $adm['accent_color'] ?? '' ) ) ?: '',
			'bg_color'                 => sanitize_hex_color( (string) ( $adm['bg_color'] ?? '' ) ) ?: '',
			'custom_accent'            => sanitize_hex_color( (string) ( $adm['custom_accent'] ?? '' ) ) ?: '',
			'custom_secondary'         => sanitize_hex_color( (string) ( $adm['custom_secondary'] ?? '' ) ) ?: '',
			'custom_surface'           => sanitize_hex_color( (string) ( $adm['custom_surface'] ?? '' ) ) ?: '',
			'custom_text'              => sanitize_hex_color( (string) ( $adm['custom_text'] ?? '' ) ) ?: '',
			'card_color'               => sanitize_hex_color( (string) ( $adm['card_color'] ?? '' ) ) ?: '',
			'soft_color'               => sanitize_hex_color( (string) ( $adm['soft_color'] ?? '' ) ) ?: '',
			'text_color'               => sanitize_hex_color( (string) ( $adm['text_color'] ?? '' ) ) ?: '',
			'muted_color'              => sanitize_hex_color( (string) ( $adm['muted_color'] ?? '' ) ) ?: '',
			'border_color'             => sanitize_hex_color( (string) ( $adm['border_color'] ?? '' ) ) ?: '',
			'sp_bg_color'              => sanitize_hex_color( (string) ( $adm['sp_bg_color'] ?? '' ) ) ?: '',
			'qv_bg_color'              => sanitize_hex_color( (string) ( $adm['qv_bg_color'] ?? '' ) ) ?: '',
			'saved_bg_color'           => sanitize_hex_color( (string) ( $adm['saved_bg_color'] ?? '' ) ) ?: '',
			'success_color'            => sanitize_hex_color( (string) ( $adm['success_color'] ?? '' ) ) ?: '',
			'danger_color'             => sanitize_hex_color( (string) ( $adm['danger_color'] ?? '' ) ) ?: '',
			'summary_bg_color'         => sanitize_hex_color( (string) ( $adm['summary_bg_color'] ?? '' ) ) ?: '',
			'btn_text_color'           => sanitize_hex_color( (string) ( $adm['btn_text_color'] ?? '' ) ) ?: '',
			'stepper_bg_color'         => sanitize_hex_color( (string) ( $adm['stepper_bg_color'] ?? '' ) ) ?: '',
			'stepper_active_bg'        => sanitize_hex_color( (string) ( $adm['stepper_active_bg'] ?? '' ) ) ?: '',
			'stepper_active_text'      => sanitize_hex_color( (string) ( $adm['stepper_active_text'] ?? '' ) ) ?: '',
			'stepper_done_color'       => sanitize_hex_color( (string) ( $adm['stepper_done_color'] ?? '' ) ) ?: '',
			'stepper_line_color'       => sanitize_hex_color( (string) ( $adm['stepper_line_color'] ?? '' ) ) ?: '',
			'confirm_box_bg'           => sanitize_hex_color( (string) ( $adm['confirm_box_bg'] ?? '' ) ) ?: '',
			'confirm_box_border'       => sanitize_hex_color( (string) ( $adm['confirm_box_border'] ?? '' ) ) ?: '',
			'stepper_radius'           => max( 0, min( 50, (int) ( $adm['stepper_radius'] ?? 14 ) ) ),
			'card_radius'              => max( 0, min( 32, (int) ( $adm['card_radius'] ?? 16 ) ) ),
			'btn_radius'               => max( 0, min( 50, (int) ( $adm['btn_radius'] ?? 12 ) ) ),
			'card_pad'                 => max( 12, min( 60, (int) ( $adm['card_pad'] ?? 30 ) ) ),
			'max_width'                => max( 600, min( 1800, (int) ( $adm['max_width'] ?? 1240 ) ) ),
			'col_gap'                  => max( 8, min( 80, (int) ( $adm['col_gap'] ?? 36 ) ) ),
			'summary_width'            => max( 300, min( 560, (int) ( $adm['summary_width'] ?? 400 ) ) ),
			'sticky_top'               => max( 0, min( 250, (int) ( $adm['sticky_top'] ?? 120 ) ) ),
			'bar_bottom'               => max( 0, min( 120, (int) ( $adm['bar_bottom'] ?? 0 ) ) ),
			'img_size'                 => max( 48, min( 180, (int) ( $adm['img_size'] ?? 82 ) ) ),
			'img_radius'               => max( 0, min( 60, (int) ( $adm['img_radius'] ?? 12 ) ) ),
			'pairing_rules'            => is_array( $adm['pairing_rules'] ?? null ) ? $adm['pairing_rules'] : array(),
			'milestones'               => is_array( $adm['milestones'] ?? null ) ? $adm['milestones'] : array(),
			'texts'                    => $custom_texts,
		);
	}

	/**
	 * Get/set active config for current render pass.
	 *
	 * @param array<string, mixed>|null $set Config array.
	 * @return array<string, mixed>
	 */
	public static function active_cfg( ?array $set = null ): array {
		if ( is_array( $set ) ) {
			self::$active_cfg = wp_parse_args( $set, self::default_cfg() );
		}
		return is_array( self::$active_cfg ) ? self::$active_cfg : self::default_cfg();
	}

	/**
	 * Convert Elementor widget settings into signed runtime cart cfg.
	 * Honors Dashboard `enforce_global` override so Dashboard updates propagate immediately to saved Elementor widgets.
	 *
	 * @param array<string, mixed> $s Elementor widget settings.
	 * @return array<string, mixed>
	 */
	public static function cfg_from_settings( array $s ): array {
		$adm     = self::get_admin_config();
		$cfg     = self::default_cfg();
		$enforce = ( 'yes' === ( $adm['enforce_global'] ?? 'no' ) );

		if ( ! $enforce ) {
			$flags = array(
				'show_shipping_bar',
				'show_clear',
				'show_share_bag',
				'show_unit_price',
				'show_sku',
				'show_line_savings',
				'show_item_loyalty_pts',
				'show_item_quick_view',
				'show_item_variant_switch',
				'show_save_for_later',
				'show_coupon',
				'show_trust',
				'show_continue',
				'show_cross_sells',
				'show_mobile_bar',
				'sticky',
				'show_loyalty_bar',
				'show_loyalty_notice',
				'show_loyalty_demo',
				'pairing_arrows',
				'pairing_dots',
				'pairing_autoplay',
				'pairing_hover_second_img',
				'show_pairing_tabs',
				'show_summary_booster',
				'enable_quick_view',
				'qv_show_gallery',
				'qv_show_rating',
				'qv_show_short_desc',
				'qv_show_specs',
				'qv_show_stock',
				'qv_show_loyalty',
				'qv_show_full_link',
				'enable_milestones',
				'show_available_coupons',
				'show_cart_gift_wrap',
				'show_order_note',
				'show_savings_banner',
				'show_low_stock_badge',
				'show_reservation_bar',
				'show_est_delivery',
				'show_shipping_estimator',
				'show_payment_icons',
				'show_step_progress_pct',
				'enable_step_delivery',
				'enable_step_rewards',
				'show_quick_note_chips',
				'require_final_confirm',
				'auto_scroll_step',
			);
			foreach ( $flags as $f ) {
				if ( isset( $s[ $f ] ) && 'inherit' !== $s[ $f ] ) {
					$cfg[ $f ] = ( 'yes' === $s[ $f ] || 'sticky' === $s[ $f ] ) ? 1 : 0;
				}
			}
			if ( isset( $s['cart_style_preset'] ) && 'inherit' !== $s['cart_style_preset'] && in_array( (string) $s['cart_style_preset'], array( 'atelier_classic', 'aurora_glass', 'minimal_pure', 'obsidian_vip', 'warm_sand', 'grocery_market', 'bistro_warm', 'perfume_noir' ), true ) ) {
				$cfg['cart_style_preset'] = (string) $s['cart_style_preset'];
			}
			if ( isset( $s['cart_layout_mode'] ) && 'inherit' !== $s['cart_layout_mode'] && in_array( (string) $s['cart_layout_mode'], array( 'fast_2step', 'multistep', 'single_page' ), true ) ) {
				$cfg['cart_layout_mode'] = (string) $s['cart_layout_mode'];
			}
			if ( isset( $s['stepper_style'] ) && 'inherit' !== $s['stepper_style'] && in_array( (string) $s['stepper_style'], array( 'floating_pills', 'timeline_line', 'compact_cards' ), true ) ) {
				$cfg['stepper_style'] = (string) $s['stepper_style'];
			}
			if ( isset( $s['step_navigation_mode'] ) && 'inherit' !== $s['step_navigation_mode'] && in_array( (string) $s['step_navigation_mode'], array( 'free_jump', 'guided_locked' ), true ) ) {
				$cfg['step_navigation_mode'] = (string) $s['step_navigation_mode'];
			}
			foreach ( array( 'stepper_bg_color', 'stepper_active_bg', 'stepper_active_text', 'stepper_done_color', 'stepper_line_color', 'confirm_box_bg', 'confirm_box_border' ) as $scol ) {
				if ( ! empty( $s[ $scol ] ) ) {
					$hx = sanitize_hex_color( (string) $s[ $scol ] );
					if ( $hx ) {
						$cfg[ $scol ] = $hx;
					}
				}
			}
			if ( isset( $s['stepper_radius']['size'] ) && is_numeric( $s['stepper_radius']['size'] ) ) {
				$cfg['stepper_radius'] = max( 0, min( 50, (int) $s['stepper_radius']['size'] ) );
			} elseif ( isset( $s['stepper_radius'] ) && is_numeric( $s['stepper_radius'] ) ) {
				$cfg['stepper_radius'] = max( 0, min( 50, (int) $s['stepper_radius'] ) );
			}
			if ( isset( $s['loyalty_bar_position'] ) && in_array( $s['loyalty_bar_position'], array( 'top', 'inside_pane' ), true ) ) {
				$cfg['loyalty_bar_position'] = (string) $s['loyalty_bar_position'];
			}
			if ( isset( $s['pairing_placement'] ) && 'inherit' !== $s['pairing_placement'] && in_array( $s['pairing_placement'], array( 'below_items', 'inside_summary', 'both' ), true ) ) {
				$cfg['pairing_placement'] = (string) $s['pairing_placement'];
			}
			if ( isset( $s['pairing_layout'] ) && 'inherit' !== $s['pairing_layout'] && in_array( $s['pairing_layout'], array( 'carousel', 'grid', 'compact_list' ), true ) ) {
				$cfg['pairing_layout'] = (string) $s['pairing_layout'];
			}
			if ( isset( $s['pairing_card_density'] ) && 'inherit' !== $s['pairing_card_density'] && in_array( $s['pairing_card_density'], array( 'ultra_minimal', 'balanced', 'detailed' ), true ) ) {
				$cfg['pairing_card_density'] = (string) $s['pairing_card_density'];
			}
			if ( isset( $s['pairing_img_ratio'] ) && in_array( $s['pairing_img_ratio'], array( '1/1', '4/5', '3/4', '4/3' ), true ) ) {
				$cfg['pairing_img_ratio'] = (string) $s['pairing_img_ratio'];
			}
			if ( isset( $s['pairing_allow_variable'] ) && 'inherit' !== $s['pairing_allow_variable'] ) {
				$cfg['pairing_allow_variable'] = ( 'yes' === $s['pairing_allow_variable'] ) ? 'yes' : 'no';
			}
			$cfg['free_threshold']         = isset( $s['free_threshold'] ) ? max( 0, (float) $s['free_threshold'] ) : $cfg['free_threshold'];
			$cfg['pairing_cols_desktop']   = isset( $s['pairing_cols_desktop'] ) ? max( 1, min( 8, (int) $s['pairing_cols_desktop'] ) ) : $cfg['pairing_cols_desktop'];
			$cfg['pairing_cols_tablet']    = isset( $s['pairing_cols_tablet'] ) ? max( 1, min( 6, (int) $s['pairing_cols_tablet'] ) ) : $cfg['pairing_cols_tablet'];
			$cfg['pairing_cols_mobile']    = isset( $s['pairing_cols_mobile'] ) ? max( 1, min( 4, (int) $s['pairing_cols_mobile'] ) ) : $cfg['pairing_cols_mobile'];
			$cfg['pairing_autoplay_speed'] = isset( $s['pairing_autoplay_speed'] ) ? max( 1500, min( 15000, (int) $s['pairing_autoplay_speed'] ) ) : $cfg['pairing_autoplay_speed'];
			$cfg['low_stock_threshold']    = isset( $s['low_stock_threshold'] ) ? max( 1, (int) $s['low_stock_threshold'] ) : $cfg['low_stock_threshold'];
			$cfg['reservation_minutes']    = isset( $s['reservation_minutes'] ) ? max( 1, (int) $s['reservation_minutes'] ) : $cfg['reservation_minutes'];
			$cfg['est_delivery_min']       = isset( $s['est_delivery_min'] ) ? max( 1, (int) $s['est_delivery_min'] ) : $cfg['est_delivery_min'];
			$cfg['est_delivery_max']       = isset( $s['est_delivery_max'] ) ? max( $cfg['est_delivery_min'], (int) $s['est_delivery_max'] ) : $cfg['est_delivery_max'];

			if ( isset( $s['cross_limit'] ) && (int) $s['cross_limit'] > 0 ) {
				$cfg['cross_limit']           = max( 1, (int) $s['cross_limit'] );
				$cfg['pairing_visible_count'] = $cfg['cross_limit'];
			}
			if ( isset( $s['pairing_visible_count'] ) && (int) $s['pairing_visible_count'] > 0 ) {
				$cfg['pairing_visible_count'] = max( 1, (int) $s['pairing_visible_count'] );
				$cfg['cross_limit']           = $cfg['pairing_visible_count'];
			}
			if ( isset( $s['pairing_pool_limit'] ) ) {
				$cfg['pairing_pool_limit'] = max( 0, (int) $s['pairing_pool_limit'] );
			}
			if ( isset( $s['badges'] ) && is_array( $s['badges'] ) ) {
				$cfg['badges'] = array_values( array_intersect( array( '1', '2', '3', '4' ), array_map( 'strval', $s['badges'] ) ) );
			}
			if ( isset( $s['payment_methods'] ) && is_array( $s['payment_methods'] ) ) {
				$cfg['payment_methods'] = array_values( array_map( 'sanitize_key', $s['payment_methods'] ) );
			}
			if ( ! empty( $s['widget_pairing_rules'] ) && is_array( $s['widget_pairing_rules'] ) ) {
				$wr = array();
				foreach ( $s['widget_pairing_rules'] as $r ) {
					$sc = absint( $r['source_cat'] ?? 0 );
					$tc = absint( $r['target_cat'] ?? 0 );
					$sp = absint( $r['source_product'] ?? 0 );
					$tp = absint( $r['target_product'] ?? 0 );
					if ( ( $sc > 0 || $sp > 0 ) && ( $tc > 0 || $tp > 0 ) ) {
						$wr[] = array(
							'source_cat'     => $sc,
							'target_cat'     => $tc,
							'source_product' => $sp,
							'target_product' => $tp,
							'badge'          => sanitize_text_field( (string) ( $r['badge'] ?? '' ) ),
							'boost'          => max( 20, min( 300, absint( $r['boost'] ?? 125 ) ) ),
						);
					}
				}
				if ( ! empty( $wr ) ) {
					$cfg['pairing_rules'] = $wr;
				}
			}
			if ( ! empty( $s['widget_milestones'] ) && is_array( $s['widget_milestones'] ) ) {
				$wm = array();
				foreach ( $s['widget_milestones'] as $idx => $m ) {
					$amt = max( 0.0, (float) ( $m['amount'] ?? 0 ) );
					if ( $amt > 0 ) {
						$wm[] = array(
							'id'              => 'el_ms_' . $idx,
							'amount'          => $amt,
							'type'            => sanitize_key( (string) ( $m['type'] ?? 'free_shipping' ) ),
							'value'           => max( 0.0, (float) ( $m['value'] ?? 0 ) ),
							'gift_product_id' => absint( $m['gift_product_id'] ?? 0 ),
							'label'           => sanitize_text_field( (string) ( $m['label'] ?? '' ) ),
						);
					}
				}
				if ( ! empty( $wm ) ) {
					$cfg['milestones'] = $wm;
				}
			}
		} else {
			if ( isset( $s['show_loyalty_demo'] ) ) {
				$cfg['show_loyalty_demo'] = ( 'yes' === $s['show_loyalty_demo'] ) ? 1 : 0;
			}
		}

		foreach ( self::supported_langs() as $lang ) {
			foreach ( array_keys( self::override_keys() ) as $key ) {
				$field = $lang . '_' . $key;
				if ( ! empty( $s[ $field ] ) && ! $enforce ) {
					$cfg['texts'][ $lang ][ $key ] = sanitize_text_field( (string) $s[ $field ] );
				} elseif ( ! empty( $s[ $field ] ) && empty( $cfg['texts'][ $lang ][ $key ] ) ) {
					$cfg['texts'][ $lang ][ $key ] = sanitize_text_field( (string) $s[ $field ] );
				}
			}
		}
		return $cfg;
	}

	/**
	 * Pack & HMAC-sign cfg so AJAX re-renders preserve every Elementor control.
	 *
	 * @return array{0: string, 1: string}
	 */
	public static function pack_cfg( array $cfg ): array {
		$b64 = base64_encode( (string) wp_json_encode( $cfg ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		return array( $b64, hash_hmac( 'sha256', $b64, wp_salt( 'auth' ) ) );
	}

	/**
	 * Verify & unpack signed cfg.
	 *
	 * @return array<string, mixed>
	 */
	public static function unpack_cfg( string $b64, string $sig ): array {
		if ( '' !== $b64 && '' !== $sig && hash_equals( hash_hmac( 'sha256', $b64, wp_salt( 'auth' ) ), $sig ) ) {
			$cfg = json_decode( (string) base64_decode( $b64 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
			if ( is_array( $cfg ) ) {
				return wp_parse_args( $cfg, self::default_cfg() );
			}
		}
		return self::default_cfg();
	}

	/**
	 * Multilingual UI dictionary (DE / FR preserved verbatim + FA / EN added cleanly).
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function strings(): array {
		static $strings = null;
		if ( null !== $strings ) {
			return $strings;
		}
		$strings = apply_filters(
			'likadeo_cart_strings',
			array(
				'cart_title'             => array( 'de' => 'Ihr Warenkorb', 'fr' => 'Votre Panier', 'fa' => 'سبد خرید شما', 'en' => 'Your Shopping Bag' ),
				'items_count'            => array( 'de' => 'Artikel', 'fr' => 'articles', 'fa' => 'کالا', 'en' => 'items' ),
				'items_count_one'        => array( 'de' => 'Artikel', 'fr' => 'article', 'fa' => 'کالا', 'en' => 'item' ),
				'clear_cart'             => array( 'de' => 'Warenkorb leeren', 'fr' => 'Vider le panier', 'fa' => 'خالی کردن سبد', 'en' => 'Clear Cart' ),
				'confirm_clear'          => array( 'de' => 'Möchten Sie Ihren Warenkorb wirklich leeren?', 'fr' => 'Voulez-vous vraiment vider votre panier ?', 'fa' => 'آیا از خالی کردن سبد خرید اطمینان دارید؟', 'en' => 'Are you sure you want to empty your bag?' ),
				'free_shipping_away'     => array( 'de' => 'Noch {remaining} bis zum kostenlosen Versand!', 'fr' => 'Plus que {remaining} pour bénéficier de la livraison gratuite !', 'fa' => 'تنها {remaining} تا ارسال رایگان باقی مانده است!', 'en' => 'Add {remaining} more for complimentary shipping!' ),
				'free_shipping_achieved' => array( 'de' => 'Glückwunsch! Ihre Bestellung ist versandkostenfrei', 'fr' => 'Félicitations ! Vous profitez de la livraison offerte', 'fa' => 'تبریک! ارسال سفارش شما رایگان شد', 'en' => 'Congratulations! Your order qualifies for free shipping' ),
				'unit_price'             => array( 'de' => 'Stückpreis:', 'fr' => 'Prix unitaire :', 'fa' => 'قیمت واحد:', 'en' => 'Unit price:' ),
				'sku'                    => array( 'de' => 'Art.-Nr.:', 'fr' => 'Réf. :', 'fa' => 'کد محصول:', 'en' => 'SKU:' ),
				'coupon_placeholder'     => array( 'de' => 'Gutscheincode eingeben...', 'fr' => 'Code promo ou bon de réduction...', 'fa' => 'کد تخفیف را وارد کنید...', 'en' => 'Enter promo code...' ),
				'apply_coupon'           => array( 'de' => 'Einlösen', 'fr' => 'Appliquer', 'fa' => 'اعمال کد', 'en' => 'Apply' ),
				'order_summary'          => array( 'de' => 'Bestellübersicht', 'fr' => 'Récapitulatif de commande', 'fa' => 'خلاصه سفارش', 'en' => 'Order Summary' ),
				'subtotal'               => array( 'de' => 'Zwischensumme', 'fr' => 'Sous-total', 'fa' => 'جمع جزء', 'en' => 'Subtotal' ),
				'shipping'               => array( 'de' => 'Versandkosten', 'fr' => 'Frais de port', 'fa' => 'هزینه ارسال', 'en' => 'Shipping' ),
				'shipping_calc'          => array( 'de' => 'Wird an der Kasse berechnet', 'fr' => 'Calculé lors de la commande', 'fa' => 'محاسبه در صفحه پرداخت', 'en' => 'Calculated at checkout' ),
				'shipping_free'          => array( 'de' => 'Kostenlos', 'fr' => 'Gratuite', 'fa' => 'رایگان', 'en' => 'Free' ),
				'no_shipping'            => array( 'de' => 'Für Ihre Adresse ist derzeit keine Versandart verfügbar.', 'fr' => 'Aucun mode de livraison n\'est disponible pour votre adresse.', 'fa' => 'روش ارسالی برای آدرس شما موجود نیست.', 'en' => 'No shipping options available for your address.' ),
				'tax_incl'               => array( 'de' => 'Enthaltene MwSt.', 'fr' => 'Dont TVA', 'fa' => 'شامل مالیات', 'en' => 'Incl. VAT' ),
				'tax_excl'               => array( 'de' => 'zzgl. MwSt.', 'fr' => 'TVA', 'fa' => 'مالیات', 'en' => 'Tax' ),
				'total'                  => array( 'de' => 'Gesamtsumme', 'fr' => 'Montant total', 'fa' => 'مبلغ قابل پرداخت', 'en' => 'Total' ),
				'checkout'               => array( 'de' => 'Sicher zur Kasse', 'fr' => 'Commander en toute sécurité', 'fa' => 'ادامه و تسویه حساب امن', 'en' => 'Proceed to Secure Checkout' ),
				'discount'               => array( 'de' => 'Rabatt', 'fr' => 'Remise', 'fa' => 'تخفیف', 'en' => 'Discount' ),
				'remove'                 => array( 'de' => 'Entfernen', 'fr' => 'Supprimer', 'fa' => 'حذف', 'en' => 'Remove' ),
				'remove_coupon'          => array( 'de' => 'Gutschein entfernen', 'fr' => 'Retirer le code', 'fa' => 'حذف کد تخفیف', 'en' => 'Remove coupon' ),
				'undo'                   => array( 'de' => 'Rückgängig', 'fr' => 'Annuler', 'fa' => 'بازگردانی', 'en' => 'Undo' ),
				'close'                  => array( 'de' => 'Schließen', 'fr' => 'Fermer', 'fa' => 'بستن', 'en' => 'Close' ),
				'qty_less'               => array( 'de' => 'Menge verringern', 'fr' => 'Diminuer la quantité', 'fa' => 'کاهش تعداد', 'en' => 'Decrease quantity' ),
				'qty_more'               => array( 'de' => 'Menge erhöhen', 'fr' => 'Augmenter la quantité', 'fa' => 'افزایش تعداد', 'en' => 'Increase quantity' ),
				'item_removed'           => array( 'de' => '„%s“ wurde entfernt.', 'fr' => '« %s » a été retiré.', 'fa' => '«%s» از سبد حذف شد.', 'en' => '"%s" was removed.' ),
				'added_to_cart'          => array( 'de' => '„%s“ wurde Ihrem Warenkorb hinzugefügt.', 'fr' => '« %s » a été ajouté à votre panier.', 'fa' => '«%s» به سبد خرید اضافه شد.', 'en' => '"%s" added to your bag.' ),
				'max_qty'                => array( 'de' => 'Maximal verfügbare Menge: %d', 'fr' => 'Quantité maximale disponible : %d', 'fa' => 'حداکثر موجودی مجاز: %d', 'en' => 'Maximum quantity available: %d' ),
				'continue_shopping'      => array( 'de' => 'Weiter einkaufen', 'fr' => 'Continuer mes achats', 'fa' => 'بازگشت به فروشگاه', 'en' => 'Continue Shopping' ),
				'you_may_like'           => array( 'de' => 'Das könnte Ihnen auch gefallen', 'fr' => 'Vous aimerez aussi', 'fa' => 'شاید بپسندید', 'en' => 'You May Also Like' ),
				'add_to_cart'            => array( 'de' => 'In den Warenkorb', 'fr' => 'Ajouter au panier', 'fa' => 'افزودن به سبد', 'en' => 'Add to Bag' ),
				'select_options'         => array( 'de' => 'Optionen wählen', 'fr' => 'Choisir les options', 'fa' => 'انتخاب گزینه‌ها', 'en' => 'Select Options' ),
				'badge_1_title'          => array( 'de' => '100% Echtheitsgarantie', 'fr' => 'Authenticité 100% garantie', 'fa' => 'تضمین ۱۰۰٪ اصالت کالا', 'en' => '100% Authenticity Guarantee' ),
				'badge_1_sub'            => array( 'de' => 'Geprüfte Markenqualität', 'fr' => 'Qualité certifiée d\'origine', 'fa' => 'کیفیت و اصالت تضمین‌شده', 'en' => 'Certified authentic quality' ),
				'badge_2_title'          => array( 'de' => 'Versicherter Expressversand', 'fr' => 'Expédition express & assurée', 'fa' => 'ارسال اکسپرس بیمه‌شده', 'en' => 'Insured Express Shipping' ),
				'badge_2_sub'            => array( 'de' => 'Sicher verpackt mit Tracking', 'fr' => 'Emballage luxueux avec suivi', 'fa' => 'بسته‌بندی لوکس با کد رهگیری', 'en' => 'Tracked luxury packaging' ),
				'badge_3_title'          => array( 'de' => '14 Tage Bedenkzeit', 'fr' => 'Retour sous 14 jours', 'fa' => '۱۴ روز ضمانت بازگشت', 'en' => '14-Day Return Policy' ),
				'badge_3_sub'            => array( 'de' => 'Einfache Retoure', 'fr' => 'Échange ou remboursement facile', 'fa' => 'بازگشت یا تعویض آسان', 'en' => 'Hassle-free returns' ),
				'badge_4_title'          => array( 'de' => 'Sichere Bezahlung', 'fr' => 'Paiement 100% sécurisé', 'fa' => 'پرداخت ۱۰۰٪ ایمن', 'en' => '100% Secure Payment' ),
				'badge_4_sub'            => array( 'de' => '256-Bit SSL-Verschlüsselung', 'fr' => 'Cryptage bancaire SSL certifié', 'fa' => 'رمزنگاری پیشرفته ۲۵۶ بیتی SSL', 'en' => '256-bit SSL encryption' ),
				'empty_title'            => array( 'de' => 'Ihr Warenkorb ist derzeit leer', 'fr' => 'Votre panier est actuellement vide', 'fa' => 'سبد خرید شما در حال حاضر خالی است', 'en' => 'Your bag is currently empty' ),
				'empty_desc'             => array(
					'de' => sprintf( 'Entdecken Sie die kuratierten Kollektionen von %s und finden Sie Ihr perfektes Stück.', class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ? Environment_Detector::get_store_name() : get_bloginfo( 'name' ) ),
					'fr' => sprintf( 'Découvrez les créations raffinées de %s et sélectionnez la pièce de vos désirs.', class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ? Environment_Detector::get_store_name() : get_bloginfo( 'name' ) ),
					'fa' => 'مجموعه‌های لوکس ما را کشف کنید و انتخاب ایده‌آل خود را به سبد خرید اضافه نمایید.',
					'en' => 'Explore our curated collection and discover your next signature piece.',
				),
				'empty_btn'              => array( 'de' => 'Kollektion entdecken', 'fr' => 'Découvrir la collection', 'fa' => 'مشاهده محصولات', 'en' => 'Explore Collection' ),
			)
		);
		return $strings;
	}

	/**
	 * Resolve text in current language honoring Elementor & Dashboard overrides (and Cart_Smart_Engine fallback).
	 */
	public static function i18n( string $key, ?string $lang = null ): string {
		$lang = $lang ? self::sanitize_lang( $lang ) : self::current_lang();
		$cfg  = self::active_cfg();
		if ( ! empty( $cfg['texts'][ $lang ][ $key ] ) ) {
			return (string) $cfg['texts'][ $lang ][ $key ];
		}
		$strings = self::strings();
		if ( isset( $strings[ $key ][ $lang ] ) ) {
			return (string) $strings[ $key ][ $lang ];
		}
		if ( isset( $strings[ $key ]['en'] ) ) {
			return (string) $strings[ $key ]['en'];
		}
		if ( isset( $strings[ $key ]['de'] ) ) {
			return (string) $strings[ $key ]['de'];
		}
		if ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
			$smart = Cart_Smart_Engine::t( $key, $lang );
			if ( '' !== $smart ) {
				return $smart;
			}
		}
		return '';
	}

	/**
	 * Read WooCommerce free shipping threshold for current package.
	 *
	 * @return array{threshold: float, ignore_discounts: bool}
	 */
	private static function free_shipping_info(): array {
		$info = array( 'threshold' => 0.0, 'ignore_discounts' => false );
		$cfg  = self::active_cfg();

		if ( ! empty( $cfg['free_threshold'] ) && $cfg['free_threshold'] > 0 ) {
			$info['threshold'] = (float) $cfg['free_threshold'];
			return $info;
		}
		if ( ! class_exists( 'WC_Shipping_Zones' ) || ! WC()->cart ) {
			return $info;
		}

		$packages = WC()->cart->get_shipping_packages();
		$package  = reset( $packages );
		if ( ! $package ) {
			return $info;
		}

		$zone = \WC_Shipping_Zones::get_zone_matching_package( $package );
		if ( ! $zone ) {
			return $info;
		}

		foreach ( $zone->get_shipping_methods( true ) as $method ) {
			if ( 'free_shipping' !== $method->id ) {
				continue;
			}
			$requires = $method->get_option( 'requires' );
			if ( ! in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) ) {
				continue;
			}
			$min = (float) $method->get_option( 'min_amount' );
			if ( $min > 0 && ( 0.0 === $info['threshold'] || $min < $info['threshold'] ) ) {
				$info['threshold']        = $min;
				$info['ignore_discounts'] = ( 'yes' === $method->get_option( 'ignore_discounts' ) );
			}
		}
		return $info;
	}

	private static function free_shipping_cart_amount( bool $ignore_discounts ): float {
		$cart  = WC()->cart;
		$total = (float) $cart->get_displayed_subtotal();
		if ( $cart->display_prices_including_tax() ) {
			$total -= (float) $cart->get_discount_tax();
		}
		if ( ! $ignore_discounts ) {
			$total -= (float) $cart->get_discount_total();
		}
		return round( $total, wc_get_price_decimals() );
	}

	/**
	 * Demo view model for Elementor editor preview.
	 *
	 * @return array<string, mixed>
	 */
	private static function demo_view_model( string $lang ): array {
		$thumb = function_exists( 'wc_placeholder_img' ) ? wc_placeholder_img( 'woocommerce_thumbnail' ) : '';
		$item1 = array(
			'de' => 'Solitär-Ring 750 Gold – Edition 0,50 ct',
			'fr' => 'Bague solitaire or 750 – Édition 0,50 ct',
			'fa' => 'انگشتر تک‌نگین طلای ۱۸ عیار – نسخه ویژه',
			'en' => 'Signature Atelier Solitaire Ring – Limited Edition',
		);
		$item2 = array(
			'de' => 'Klassisches Tennisarmband Weißgold',
			'fr' => 'Bracelet tennis or blanc',
			'fa' => 'دستبند تنیس کلاسیک طلای سفید',
			'en' => 'Classic Heritage Tennis Bracelet',
		);
		$ship_lbl = array(
			'de' => 'Versicherter Expressversand',
			'fr' => 'Expédition express assurée',
			'fa' => 'ارسال اکسپرس بیمه‌شده',
			'en' => 'Insured Express Shipping',
		);
		$demo_pairs = array(
			array(
				'id'            => 9001,
				'name'          => 'de' === $lang ? 'Passende Creolen 750 Gold' : ( 'fr' === $lang ? 'Créoles assorties or 750' : ( 'fa' === $lang ? 'گوشواره حلقه ست طلای ۱۸ عیار' : 'Matching Heritage Gold Hoops' ) ),
				'link'          => '#',
				'image'         => $thumb,
				'secondary_img' => '',
				'price_num'     => 185,
				'price_html'    => wc_price( 185 ),
				'on_sale'       => false,
				'discount_pct'  => 0,
				'rating_avg'    => 4.9,
				'review_count'  => 24,
				'is_variable'   => false,
				'variants'      => array(),
				'ajax_add'      => true,
				'reason_key'    => 'reason_set',
				'reason_text'   => Cart_Smart_Engine::t( 'reason_set', $lang ),
				'buckets'       => array( 'set' ),
				'earn_pts'      => 185,
			),
			array(
				'id'            => 9002,
				'name'          => 'de' === $lang ? 'Schmuck-Pflegetuch & Etui' : ( 'fr' === $lang ? 'Coffret entretien & chamoisine' : ( 'fa' === $lang ? 'کیف نگهداری و پولیش جواهر' : 'Atelier Care Kit & Suede Pouch' ) ),
				'link'          => '#',
				'image'         => $thumb,
				'secondary_img' => '',
				'price_num'     => 39,
				'price_html'    => wc_price( 39 ),
				'on_sale'       => true,
				'discount_pct'  => 15,
				'rating_avg'    => 4.8,
				'review_count'  => 41,
				'is_variable'   => false,
				'variants'      => array(),
				'ajax_add'      => true,
				'reason_key'    => 'reason_shipping',
				'reason_text'   => Cart_Smart_Engine::t( 'reason_shipping', $lang ),
				'buckets'       => array( 'reward', 'bestseller' ),
				'earn_pts'      => 39,
			),
			array(
				'id'            => 9003,
				'name'          => 'de' === $lang ? 'Filigrane Halskette Eleni' : ( 'fr' === $lang ? 'Collier fin Eleni' : ( 'fa' === $lang ? 'گردنبند ظریف کلکسیون النی' : 'Eleni Fine Layering Necklace' ) ),
				'link'          => '#',
				'image'         => $thumb,
				'secondary_img' => '',
				'price_num'     => 240,
				'price_html'    => wc_price( 240 ),
				'on_sale'       => false,
				'discount_pct'  => 0,
				'rating_avg'    => 5.0,
				'review_count'  => 19,
				'is_variable'   => true,
				'variants'      => array(
					array( 'id' => 9101, 'label' => '18K Gold · 42 cm', 'price_html' => wp_kses_post( (string) wc_price( 240 ) ), 'attrs' => array() ),
					array( 'id' => 9102, 'label' => 'Rose Gold · 45 cm', 'price_html' => wp_kses_post( (string) wc_price( 255 ) ), 'attrs' => array() ),
				),
				'ajax_add'      => true,
				'reason_key'    => 'reason_copurchase',
				'reason_text'   => Cart_Smart_Engine::t( 'reason_copurchase', $lang ),
				'buckets'       => array( 'set', 'bestseller' ),
				'earn_pts'      => 240,
			),
			array(
				'id'            => 9004,
				'name'          => 'de' === $lang ? 'Stapelring Minimal 18k' : ( 'fr' === $lang ? 'Bague fine à superposer' : ( 'fa' === $lang ? 'انگشتر مینیمال قابل ست شدن' : 'Minimalist Stacking Band' ) ),
				'link'          => '#',
				'image'         => $thumb,
				'secondary_img' => '',
				'price_num'     => 145,
				'price_html'    => wc_price( 145 ),
				'on_sale'       => false,
				'discount_pct'  => 0,
				'rating_avg'    => 4.7,
				'review_count'  => 12,
				'is_variable'   => false,
				'variants'      => array(),
				'ajax_add'      => true,
				'reason_key'    => 'reason_style',
				'reason_text'   => Cart_Smart_Engine::t( 'reason_style', $lang ),
				'buckets'       => array( 'set' ),
				'earn_pts'      => 145,
			),
			array(
				'id'            => 9005,
				'name'          => 'de' === $lang ? 'Ohrstecker Perle Minimal' : ( 'fr' === $lang ? 'Puces d\'oreilles perle' : ( 'fa' === $lang ? 'گوشواره میخی مروارید مینیمال' : 'Minimalist Freshwater Pearl Studs' ) ),
				'link'          => '#',
				'image'         => $thumb,
				'secondary_img' => '',
				'price_num'     => 110,
				'price_html'    => wc_price( 110 ),
				'on_sale'       => false,
				'discount_pct'  => 0,
				'rating_avg'    => 4.9,
				'review_count'  => 33,
				'is_variable'   => false,
				'variants'      => array(),
				'ajax_add'      => true,
				'reason_key'    => 'reason_set',
				'reason_text'   => Cart_Smart_Engine::t( 'reason_set', $lang ),
				'buckets'       => array( 'set', 'bestseller' ),
				'earn_pts'      => 110,
			),
		);
		$cfg = self::active_cfg();
		return array(
			'demo'         => true,
			'is_empty'     => false,
			'count'        => 3,
			'items'        => array(
				array(
					'key'          => 'demo1',
					'product_id'   => 9001,
					'variation_id' => 0,
					'is_variable'  => false,
					'permalink'    => '#',
					'thumb'        => $thumb,
					'name'         => $item1[ $lang ] ?? $item1['en'],
					'variations'   => '',
					'sku'          => 'WSP-1042',
					'unit'         => wc_price( 1490 ),
					'qty'          => 1,
					'max'          => 5,
					'single'       => false,
					'subtotal'     => wc_price( 1490 ),
					'low_stock'    => 2,
					'line_savings' => 120.0,
					'earn_pts'     => 1490,
					'is_auto_gift' => false,
				),
				array(
					'key'          => 'demo2',
					'product_id'   => 9003,
					'variation_id' => 9101,
					'is_variable'  => true,
					'permalink'    => '#',
					'thumb'        => $thumb,
					'name'         => $item2[ $lang ] ?? $item2['en'],
					'variations'   => '',
					'sku'          => 'WSP-2310',
					'unit'         => wc_price( 390 ),
					'qty'          => 2,
					'max'          => 5,
					'single'       => false,
					'subtotal'     => wc_price( 780 ),
					'low_stock'    => 0,
					'line_savings' => 0.0,
					'earn_pts'     => 780,
					'is_auto_gift' => false,
				),
			),
			'subtotal_html' => wc_price( 2270 ),
			'coupons'       => array(),
			'fees'          => array(),
			'needs_shipping'=> true,
			'show_shipping' => true,
			'packages'      => array(
				array(
					'rates' => array(
						array(
							'id'        => 'demo:1',
							'label'     => $ship_lbl[ $lang ] ?? $ship_lbl['en'],
							'cost_html' => '<span class="likadeo-free">' . esc_html( self::i18n( 'shipping_free', $lang ) ) . '</span>',
							'chosen'    => true,
						),
					),
				),
			),
			'tax'           => array(
				'label' => self::i18n( 'tax_incl', $lang ),
				'html'  => wc_price( 362.44 ),
				'incl'  => true,
			),
			'total_html'    => wc_price( 2270 ),
			'bar'           => array(
				'threshold' => 2500,
				'percent'   => 91,
				'remaining' => wc_price( 230 ),
				'reached'   => false,
			),
			'milestones'    => array(
				'enabled' => true,
				'percent' => 82,
				'steps'   => array(
					array( 'id' => 'ms1', 'amount' => 1500, 'type' => 'free_shipping', 'label' => Cart_Smart_Engine::t( 'reason_shipping', $lang ), 'reached' => true, 'remaining' => 0, 'pos_percent' => 55 ),
					array( 'id' => 'ms2', 'amount' => 2500, 'type' => 'discount_percent', 'label' => '10% VIP', 'reached' => false, 'remaining' => 230, 'pos_percent' => 100 ),
				),
				'next'    => array( 'id' => 'ms2', 'amount' => 2500, 'type' => 'discount_percent', 'label' => '10% VIP', 'reached' => false, 'remaining' => 230 ),
			),
			'smart_pairings' => array(
				'items'         => $demo_pairs,
				'visible_items' => $demo_pairs,
				'total_pool'    => 12,
				'has_more'      => true,
				'dismissed_cnt' => 0,
				'tabs'          => array( 'all' => 12, 'set' => 7, 'reward' => 4, 'bestseller' => 5 ),
				'active_tab'    => 'all',
				'booster'       => $demo_pairs[1],
			),
			'avail_coupons' => array(
				array( 'code' => 'ATELIER10', 'label' => '10%', 'applied' => false, 'ready' => true, 'need' => 0, 'need_html' => '' ),
			),
			'gift_wrap'      => Cart_Smart_Engine::get_cart_gift_wrap_ui_data( $lang ),
			'saved_items'    => array(),
			'order_note'     => '',
			'quick_notes'    => Cart_Smart_Engine::get_quick_note_chips( $lang ),
			'stock_issue'    => false,
			'cart_confirmed' => false,
			'savings'        => 120.0,
			'est_delivery'  => Cart_Smart_Engine::get_estimated_delivery_text( (int) ( $cfg['est_delivery_min'] ?? 2 ), (int) ( $cfg['est_delivery_max'] ?? 4 ), $lang ),
			'share_url'     => '#',
			'cross_sells'   => array(),
			'checkout_url'  => '#',
			'shop_url'      => '#',
		);
	}

	/**
	 * Build live WooCommerce cart view model.
	 *
	 * @param string               $lang Active language.
	 * @param array<string, mixed> $cfg  Cart configuration.
	 * @return array<string, mixed>
	 */
	private static function build_view_model( string $lang, array $cfg, string $filter_tab = 'all' ): array {
		$cart = WC()->cart;
		$cart->calculate_totals();

		$vm = array(
			'demo'           => false,
			'is_empty'       => $cart->is_empty(),
			'count'          => (int) $cart->get_cart_contents_count(),
			'items'          => array(),
			'coupons'        => array(),
			'fees'           => array(),
			'packages'       => array(),
			'tax'            => null,
			'bar'            => null,
			'milestones'     => array( 'enabled' => false, 'steps' => array() ),
			'smart_pairings' => array(),
			'avail_coupons'  => array(),
			'gift_wrap'      => array( 'available' => false ),
			'saved_items'    => ( ! empty( $cfg['show_save_for_later'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) ? Cart_Smart_Engine::get_saved_items( $lang ) : array(),
			'order_note'     => '',
			'quick_notes'    => class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ? Cart_Smart_Engine::get_quick_note_chips( $lang ) : array(),
			'stock_issue'    => false,
			'cart_confirmed' => class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ? Cart_Smart_Engine::get_cart_confirmed_session() : false,
			'savings'        => 0.0,
			'est_delivery'   => ( ! empty( $cfg['show_est_delivery'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) )
				? Cart_Smart_Engine::get_estimated_delivery_text( (int) ( $cfg['est_delivery_min'] ?? 2 ), (int) ( $cfg['est_delivery_max'] ?? 4 ), $lang )
				: '',
			'share_url'      => ( ! empty( $cfg['show_share_bag'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) ? Cart_Smart_Engine::build_share_bag_url() : '',
			'cross_sells'    => array(),
			'checkout_url'   => wc_get_checkout_url(),
			'shop_url'       => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
		);
		if ( $vm['is_empty'] ) {
			return $vm;
		}

		$low_thresh = max( 1, (int) ( $cfg['low_stock_threshold'] ?? 5 ) );
		$lp_enabled = ! empty( $cfg['show_item_loyalty_pts'] ) && class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		foreach ( $cart->get_cart() as $key => $item ) {
			$product = apply_filters( 'woocommerce_cart_item_product', $item['data'], $item, $key );
			if ( ! $product || ! $product->exists() || $item['quantity'] <= 0 || ! apply_filters( 'woocommerce_cart_item_visible', true, $item, $key ) ) {
				continue;
			}
			$permalink     = apply_filters( 'woocommerce_cart_item_permalink', $product->is_visible() ? $product->get_permalink( $item ) : '', $item, $key );
			$max           = $product->get_max_purchase_quantity();
			$is_auto_gift  = ! empty( $item[ Cart_Smart_Engine::AUTO_GIFT_META_KEY ] );
			if ( ! $is_auto_gift ) {
				if ( ! $product->is_in_stock() || ( $product->managing_stock() && ! $product->backorders_allowed() && (int) $item['quantity'] > (int) $product->get_stock_quantity() ) ) {
					$vm['stock_issue'] = true;
				}
			}
			$stock_qty     = ( ! $is_auto_gift && $product->managing_stock() ) ? (int) $product->get_stock_quantity() : 0;
			$low_stock     = ( ! empty( $cfg['show_low_stock_badge'] ) && $stock_qty > 0 && $stock_qty <= $low_thresh ) ? $stock_qty : 0;
			$pid           = (int) ( $item['product_id'] ?? $product->get_id() );
			$vid           = (int) ( $item['variation_id'] ?? 0 );
			$line_savings  = 0.0;
			if ( ! $is_auto_gift && ! empty( $cfg['show_line_savings'] ) && $product->is_on_sale() ) {
				$reg_p = (float) $product->get_regular_price();
				$cur_p = (float) $product->get_price();
				if ( $reg_p > $cur_p ) {
					$line_savings = round( ( $reg_p - $cur_p ) * max( 1, (int) $item['quantity'] ), wc_get_price_decimals() );
				}
			}
			$item_pts = 0;
			if ( $lp_enabled && ! $is_auto_gift && method_exists( Loyalty_Points::class, 'get_product_earn_points' ) ) {
				$item_pts = (int) Loyalty_Points::get_product_earn_points( $product ) * max( 1, (int) $item['quantity'] );
			}

			$vm['items'][] = array(
				'key'          => $key,
				'product_id'   => $pid,
				'variation_id' => $vid,
				'is_variable'  => $vid > 0 || $product->is_type( 'variation' ) || $product->is_type( 'variable' ),
				'permalink'    => $permalink,
				'thumb'        => apply_filters( 'woocommerce_cart_item_thumbnail', $product->get_image( 'woocommerce_single', array( 'class' => 'likadeo-cart-thumb', 'loading' => 'lazy' ) ), $item, $key ),
				'name'         => wp_strip_all_tags( apply_filters( 'woocommerce_cart_item_name', $product->get_name(), $item, $key ) ),
				'variations'   => wc_get_formatted_cart_item_data( $item ),
				'sku'          => $product->get_sku(),
				'unit'         => apply_filters( 'woocommerce_cart_item_price', $cart->get_product_price( $product ), $item, $key ),
				'qty'          => $item['quantity'],
				'max'          => ( $max > 0 ) ? $max : 999,
				'single'       => $product->is_sold_individually() || $is_auto_gift,
				'subtotal'     => $is_auto_gift ? '<span class="likadeo-free">' . esc_html( self::i18n( 'shipping_free', $lang ) ) . '</span>' : apply_filters( 'woocommerce_cart_item_subtotal', $cart->get_product_subtotal( $product, $item['quantity'] ), $item, $key ),
				'low_stock'    => $low_stock,
				'line_savings' => $line_savings,
				'earn_pts'     => $item_pts,
				'is_auto_gift' => $is_auto_gift,
			);
		}

		$vm['subtotal_html'] = $cart->get_cart_subtotal();

		$free_ship_coupon = false;
		foreach ( $cart->get_coupons() as $code => $coupon ) {
			$amount = (float) $cart->get_coupon_discount_amount( $code, $cart->display_cart_ex_tax );
			if ( $coupon->get_free_shipping() ) {
				$free_ship_coupon = true;
			}
			$vm['coupons'][] = array(
				'code' => $code,
				'html' => $amount > 0 ? '&minus;' . wc_price( $amount ) : ( $coupon->get_free_shipping() ? esc_html( self::i18n( 'shipping_free', $lang ) ) : '' ),
			);
		}

		foreach ( $cart->get_fees() as $fee ) {
			$amount = (float) $fee->total;
			if ( $cart->display_prices_including_tax() ) {
				$amount += (float) $fee->tax;
			}
			$vm['fees'][] = array( 'name' => $fee->name, 'html' => wc_price( $amount ) );
		}

		$vm['needs_shipping'] = $cart->needs_shipping();
		$vm['show_shipping']  = $vm['needs_shipping'] && $cart->show_shipping();
		if ( $vm['show_shipping'] && WC()->session ) {
			$chosen = (array) WC()->session->get( 'chosen_shipping_methods', array() );
			foreach ( WC()->shipping()->get_packages() as $i => $package ) {
				$rates = array();
				$pick  = $chosen[ $i ] ?? '';
				if ( ! empty( $package['rates'] ) ) {
					if ( ! $pick || ! isset( $package['rates'][ $pick ] ) ) {
						$pick = key( $package['rates'] );
					}
					foreach ( $package['rates'] as $rate_id => $rate ) {
						$cost = (float) $rate->get_cost();
						if ( $cart->display_prices_including_tax() ) {
							$cost += (float) $rate->get_shipping_tax();
						}
						$rates[] = array(
							'id'        => $rate_id,
							'label'     => $rate->get_label(),
							'cost_html' => $cost > 0 ? wc_price( $cost ) : '<span class="likadeo-free">' . esc_html( self::i18n( 'shipping_free', $lang ) ) . '</span>',
							'chosen'    => ( (string) $rate_id === (string) $pick ),
						);
					}
				}
				$vm['packages'][ $i ] = array( 'rates' => $rates );
			}
		}

		if ( wc_tax_enabled() && (float) $cart->get_taxes_total() > 0 ) {
			$incl      = $cart->display_prices_including_tax();
			$vm['tax'] = array(
				'label' => self::i18n( $incl ? 'tax_incl' : 'tax_excl', $lang ),
				'html'  => wc_price( $cart->get_taxes_total() ),
				'incl'  => $incl,
			);
		}

		$vm['total_html'] = $cart->get_total();

		$ship_info = self::free_shipping_info();
		$cart_amt  = self::free_shipping_cart_amount( $ship_info['ignore_discounts'] );

		if ( $vm['needs_shipping'] && ! empty( $cfg['show_shipping_bar'] ) ) {
			if ( $free_ship_coupon ) {
				$vm['bar'] = array( 'threshold' => 0, 'percent' => 100, 'remaining' => '', 'reached' => true );
			} elseif ( $ship_info['threshold'] > 0 ) {
				$percent   = (int) min( 100, max( 0, floor( ( $cart_amt / $ship_info['threshold'] ) * 100 ) ) );
				$remaining = max( 0, $ship_info['threshold'] - $cart_amt );
				$vm['bar'] = array(
					'threshold' => $ship_info['threshold'],
					'percent'   => $percent,
					'remaining' => wc_price( $remaining ),
					'reached'   => ( $remaining <= 0 ),
				);
			}
		}

		if ( ! empty( $cfg['enable_milestones'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
			$vm['milestones'] = Cart_Smart_Engine::evaluate_milestones( $cart_amt, $ship_info, $lang, $free_ship_coupon, $cfg );
		}

		if ( ! empty( $cfg['show_cross_sells'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
			$vm['smart_pairings'] = Cart_Smart_Engine::get_smart_pairings( $lang, $cfg, $filter_tab, $vm['milestones'] );
		}

		if ( ! empty( $cfg['show_available_coupons'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
			$vm['avail_coupons'] = Cart_Smart_Engine::get_eligible_cart_coupons( $lang );
		}

		if ( ! empty( $cfg['show_cart_gift_wrap'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
			$vm['gift_wrap'] = Cart_Smart_Engine::get_cart_gift_wrap_ui_data( $lang );
		}

		if ( ! empty( $cfg['show_order_note'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
			$vm['order_note'] = Cart_Smart_Engine::get_order_note_session();
		}

		if ( ! empty( $cfg['show_savings_banner'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
			$vm['savings'] = Cart_Smart_Engine::calculate_total_savings();
		}

		return $vm;
	}

	/**
	 * Inline crisp SVG icons (preserved identically + minimal conversion icons).
	 */
	public static function icon( string $name ): string {
		$a = 'fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"';
		switch ( $name ) {
			case 'truck':
				return '<svg width="20" height="20" viewBox="0 0 24 24" ' . $a . '><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>';
			case 'shield':
				return '<svg width="20" height="20" viewBox="0 0 24 24" ' . $a . '><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>';
			case 'return':
				return '<svg width="20" height="20" viewBox="0 0 24 24" ' . $a . '><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>';
			case 'lock':
				return '<svg width="18" height="18" viewBox="0 0 24 24" ' . $a . '><rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect><path d="M7 11V7a5 5 0 0 1 10 0v4"></path></svg>';
			case 'trash':
				return '<svg width="17" height="17" viewBox="0 0 24 24" ' . $a . '><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>';
			case 'bag':
				return '<svg width="80" height="80" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"></path><path d="M3 6h18"></path><path d="M16 10a4 4 0 0 1-8 0"></path></svg>';
			case 'arrow-left':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>';
			case 'tag':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>';
			case 'x':
				return '<svg width="14" height="14" viewBox="0 0 24 24" ' . $a . '><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';
			case 'gift':
				return '<svg width="18" height="18" viewBox="0 0 24 24" ' . $a . '><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>';
			case 'sparkle':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><path d="m12 3-1.912 5.813a2 2 0 0 1-1.275 1.275L3 12l5.813 1.912a2 2 0 0 1 1.275 1.275L12 21l1.912-5.813a2 2 0 0 1 1.275-1.275L21 12l-5.813-1.912a2 2 0 0 1-1.275-1.275L12 3Z"></path></svg>';
			case 'clock':
				return '<svg width="15" height="15" viewBox="0 0 24 24" ' . $a . '><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>';
			case 'note':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline><line x1="16" y1="13" x2="8" y2="13"></line><line x1="16" y1="17" x2="8" y2="17"></line></svg>';
			case 'refresh':
				return '<svg width="14" height="14" viewBox="0 0 24 24" ' . $a . '><polyline points="23 4 23 10 17 10"></polyline><path d="M20.49 15a9 9 0 1 1-2.12-9.36L23 10"></path></svg>';
			case 'eye':
				return '<svg width="15" height="15" viewBox="0 0 24 24" ' . $a . '><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
			case 'bookmark':
				return '<svg width="15" height="15" viewBox="0 0 24 24" ' . $a . '><path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path></svg>';
			case 'share':
				return '<svg width="15" height="15" viewBox="0 0 24 24" ' . $a . '><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>';
			case 'chevron-left':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><polyline points="15 18 9 12 15 6"></polyline></svg>';
			case 'chevron-right':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><polyline points="9 18 15 12 9 6"></polyline></svg>';
			case 'star':
				return '<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" stroke="none" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
			case 'calendar':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>';
			case 'sliders':
				return '<svg width="14" height="14" viewBox="0 0 24 24" ' . $a . '><line x1="4" y1="21" x2="4" y2="14"></line><line x1="4" y1="10" x2="4" y2="3"></line><line x1="12" y1="21" x2="12" y2="12"></line><line x1="12" y1="8" x2="12" y2="3"></line><line x1="20" y1="21" x2="20" y2="16"></line><line x1="20" y1="12" x2="20" y2="3"></line><line x1="1" y1="14" x2="7" y2="14"></line><line x1="9" y1="8" x2="15" y2="8"></line><line x1="17" y1="16" x2="23" y2="16"></line></svg>';
			case 'check-circle':
				return '<svg width="17" height="17" viewBox="0 0 24 24" ' . $a . '><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>';
			case 'check':
				return '<svg width="14" height="14" viewBox="0 0 24 24" ' . $a . ' stroke-width="2.4"><polyline points="20 6 9 17 4 12"></polyline></svg>';
			case 'award':
				return '<svg width="17" height="17" viewBox="0 0 24 24" ' . $a . '><circle cx="12" cy="8" r="6"></circle><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"></path></svg>';
			case 'clipboard-check':
				return '<svg width="17" height="17" viewBox="0 0 24 24" ' . $a . '><rect x="8" y="2" width="8" height="4" rx="1" ry="1"></rect><path d="M16 4h2a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2h2"></path><path d="m9 14 2 2 4-4"></path></svg>';
			case 'bag-sm':
				return '<svg width="17" height="17" viewBox="0 0 24 24" ' . $a . '><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"></path><path d="M3 6h18"></path><path d="M16 10a4 4 0 0 1-8 0"></path></svg>';
			case 'arrow-right':
				return '<svg width="16" height="16" viewBox="0 0 24 24" ' . $a . '><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>';
			default:
				return '';
		}
	}

	/**
	 * Render subtle luxury payment method badges below Checkout CTA.
	 *
	 * @param string[] $methods Configured method keys.
	 */
	private static function render_payment_badges( array $methods ): void {
		if ( empty( $methods ) ) {
			return;
		}
		$labels = array(
			'visa'       => 'VISA',
			'mastercard' => 'Mastercard',
			'applepay'   => 'Apple Pay',
			'paypal'     => 'PayPal',
			'amex'       => 'AMEX',
			'klarna'     => 'Klarna',
			'sepa'       => 'SEPA',
			'shetab'     => 'Shetab',
			'cod'        => 'COD',
			'ssl'        => '256-Bit SSL',
		);
		echo '<div class="wsp-cart-pay-badges" aria-label="Accepted payment methods">';
		foreach ( $methods as $m ) {
			$m = sanitize_key( (string) $m );
			if ( isset( $labels[ $m ] ) ) {
				echo '<span class="wsp-pay-pill">' . esc_html( $labels[ $m ] ) . '</span>';
			}
		}
		echo '</div>';
	}

	/**
	 * Collect WooCommerce error/info notices while suppressing green/success chatter.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function collect_notices(): array {
		$out = array();
		if ( ! function_exists( 'wc_get_notices' ) ) {
			return $out;
		}
		$hidden = (array) apply_filters( 'likadeo_cart_hidden_notice_types', array( 'success' ) );

		foreach ( (array) wc_get_notices() as $type => $messages ) {
			$normalized = ( 'notice' === $type ) ? 'info' : $type;
			if ( in_array( $type, $hidden, true ) || in_array( $normalized, $hidden, true ) ) {
				continue;
			}
			foreach ( (array) $messages as $m ) {
				$text = is_array( $m ) ? ( $m['notice'] ?? '' ) : $m;
				if ( '' !== trim( (string) $text ) ) {
					$out[] = array( 'type' => $normalized, 'text' => (string) $text );
				}
			}
		}

		wc_clear_notices();
		return $out;
	}

	/**
	 * Render the self-replenishing Smart Pairings Carousel / Grid cleanly (supports Ultra-Minimal, Balanced & Detailed modes + Quick-View Popup).
	 *
	 * @param array<string, mixed> $sp            Output of Cart_Smart_Engine::get_smart_pairings().
	 * @param string               $lang          Active language.
	 * @param array<string, mixed> $cfg           Cart configuration.
	 * @param array<string, mixed> $state         {offset, replaced_slot, demo, context: 'main'|'summary'}.
	 */
	public static function render_smart_pairings_section( array $sp, string $lang, array $cfg, array $state = array() ): void {
		$all_items     = isset( $sp['items'] ) && is_array( $sp['items'] ) ? $sp['items'] : array();
		$dismissed_cnt = (int) ( $sp['dismissed_cnt'] ?? 0 );
		if ( empty( $all_items ) && $dismissed_cnt <= 0 ) {
			return;
		}

		$context       = ( 'summary' === ( $state['context'] ?? 'main' ) ) ? 'summary' : 'main';
		$layout        = ( 'summary' === $context ) ? 'compact_list' : (string) ( $cfg['pairing_layout'] ?? 'carousel' );
		if ( ! in_array( $layout, array( 'carousel', 'grid', 'compact_list' ), true ) ) {
			$layout = 'carousel';
		}
		$density       = (string) ( $cfg['pairing_card_density'] ?? 'balanced' );
		if ( ! in_array( $density, array( 'ultra_minimal', 'balanced', 'detailed' ), true ) ) {
			$density = 'balanced';
		}
		$cols_d        = max( 1, min( 8, (int) ( $cfg['pairing_cols_desktop'] ?? 4 ) ) );
		$cols_t        = max( 1, min( 6, (int) ( $cfg['pairing_cols_tablet'] ?? 3 ) ) );
		$cols_m        = max( 1, min( 4, (int) ( $cfg['pairing_cols_mobile'] ?? 2 ) ) );
		$img_ratio     = (string) ( $cfg['pairing_img_ratio'] ?? '1/1' );
		$hover_2nd     = ! empty( $cfg['pairing_hover_second_img'] );
		$enable_qv     = false; // Quick-View buttons intentionally disabled inside Cart.
		$show_arrows   = ( 'carousel' === $layout ) && ! empty( $cfg['pairing_arrows'] );
		$show_dots     = ( 'carousel' === $layout ) && ! empty( $cfg['pairing_dots'] );
		$autoplay      = ( 'carousel' === $layout ) && ! empty( $cfg['pairing_autoplay'] );
		$autoplay_ms   = max( 1500, (int) ( $cfg['pairing_autoplay_speed'] ?? 4500 ) );

		$visible_count = ( 'summary' === $context )
			? min( 3, max( 1, (int) ( $cfg['pairing_visible_count'] ?? 3 ) ) )
			: max( 1, (int) ( $cfg['pairing_visible_count'] ?? ( $cfg['cross_limit'] ?? 10 ) ) );
		if ( 'carousel' === $layout && $visible_count < $cols_d ) {
			$visible_count = max( $cols_d * 2, $visible_count );
		}

		$total_pool = count( $all_items );
		$offset     = max( 0, (int) ( $state['offset'] ?? 0 ) );
		if ( $total_pool > 0 && $offset >= $total_pool ) {
			$offset = 0;
		}
		$slice = array_slice( $all_items, $offset, $visible_count );
		if ( count( $slice ) < $visible_count && $offset > 0 && $total_pool > count( $slice ) ) {
			$needed = $visible_count - count( $slice );
			$slice  = array_merge( $slice, array_slice( $all_items, 0, min( $needed, $offset ) ) );
		}

		$active_tab    = (string) ( $sp['active_tab'] ?? 'all' );
		$tabs          = (array) ( $sp['tabs'] ?? array() );
		$replaced_slot = isset( $state['replaced_slot'] ) ? (int) $state['replaced_slot'] : -1;
		$is_demo       = ! empty( $state['demo'] );
		$show_tabs     = ( 'main' === $context && ! empty( $cfg['show_pairing_tabs'] ) && $total_pool > 1 );
		$heading_txt   = self::i18n( 'pair_heading', $lang );
		$sub_txt       = self::i18n( 'pair_subtitle', $lang );
		$sec_style     = sprintf(
			'--wsp-sp-cols-d:%d;--wsp-sp-cols-t:%d;--wsp-sp-cols-m:%d;--wsp-sp-ratio:%s;',
			$cols_d,
			$cols_t,
			$cols_m,
			esc_attr( $img_ratio )
		);
		$total_pages   = ( 'carousel' === $layout && count( $slice ) > $cols_d ) ? (int) ceil( count( $slice ) / $cols_d ) : 1;
		?>
		<div class="wsp-sp-section <?php echo 'summary' === $context ? 'is-summary-compact' : 'is-main-strip'; ?> is-layout-<?php echo esc_attr( $layout ); ?> is-density-<?php echo esc_attr( $density ); ?>"
			 style="<?php echo esc_attr( $sec_style ); ?>"
			 data-sp-context="<?php echo esc_attr( $context ); ?>"
			 data-sp-tab="<?php echo esc_attr( $active_tab ); ?>"
			 data-sp-offset="<?php echo esc_attr( (string) $offset ); ?>"
			 data-autoplay="<?php echo $autoplay ? '1' : '0'; ?>"
			 data-speed="<?php echo esc_attr( (string) $autoplay_ms ); ?>">

			<div class="wsp-sp-header">
				<div class="wsp-sp-title-wrap">
					<span class="wsp-sp-kicker"><?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div>
						<h2 class="wsp-sp-title"><?php echo esc_html( $heading_txt ); ?></h2>
						<?php if ( 'main' === $context && 'ultra_minimal' !== $density && '' !== $sub_txt ) : ?>
							<p class="wsp-sp-sub"><?php echo esc_html( $sub_txt ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<div class="wsp-sp-header-actions">
					<?php if ( $show_arrows && count( $slice ) > 1 ) : ?>
						<div class="wsp-sp-nav-arrows">
							<button type="button" class="wsp-sp-arrow is-prev" aria-label="<?php echo esc_attr( Cart_Smart_Engine::t( 'carousel_prev', $lang ) ); ?>">
								<?php echo self::icon( 'chevron-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
							<button type="button" class="wsp-sp-arrow is-next" aria-label="<?php echo esc_attr( Cart_Smart_Engine::t( 'carousel_next', $lang ) ); ?>">
								<?php echo self::icon( 'chevron-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						</div>
					<?php endif; ?>
					<?php if ( $total_pool > $visible_count ) : ?>
						<button type="button" class="wsp-sp-more-btn" data-next-offset="<?php echo esc_attr( (string) ( ( $offset + $visible_count ) % max( 1, $total_pool ) ) ); ?>">
							<?php echo self::icon( 'refresh' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<span><?php echo esc_html( Cart_Smart_Engine::t( 'next_batch', $lang ) ); ?></span>
						</button>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( $show_tabs ) : ?>
				<div class="wsp-sp-tabs" role="tablist">
					<?php
					$tab_defs = array(
						'all'        => Cart_Smart_Engine::t( 'tab_all', $lang ),
						'set'        => Cart_Smart_Engine::t( 'tab_set', $lang ),
						'reward'     => Cart_Smart_Engine::t( 'tab_reward', $lang ),
						'bestseller' => Cart_Smart_Engine::t( 'tab_bestseller', $lang ),
					);
					foreach ( $tab_defs as $tkey => $tlabel ) :
						$cnt = (int) ( $tabs[ $tkey ] ?? 0 );
						if ( 'all' !== $tkey && $cnt <= 0 ) {
							continue;
						}
						?>
						<button type="button"
								role="tab"
								aria-selected="<?php echo $active_tab === $tkey ? 'true' : 'false'; ?>"
								class="wsp-sp-tab <?php echo $active_tab === $tkey ? 'is-active' : ''; ?>"
								data-tab="<?php echo esc_attr( $tkey ); ?>">
							<span><?php echo esc_html( $tlabel ); ?></span>
							<span class="wsp-sp-tab-cnt"><?php echo esc_html( (string) $cnt ); ?></span>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( empty( $slice ) ) : ?>
				<div class="wsp-sp-empty">
					<p><?php echo esc_html( Cart_Smart_Engine::t( 'no_more_matches', $lang ) ); ?></p>
					<?php if ( $dismissed_cnt > 0 ) : ?>
						<button type="button" class="wsp-sp-reset-btn"><?php echo esc_html( Cart_Smart_Engine::t( 'reset_dismissed', $lang ) ); ?></button>
					<?php endif; ?>
				</div>
			<?php else : ?>
				<div class="wsp-sp-carousel-shell">
					<div class="wsp-sp-track <?php echo 'carousel' === $layout ? 'is-carousel-track' : 'wsp-sp-grid'; ?>">
						<?php foreach ( $slice as $idx => $sp_item ) : ?>
							<?php
							$is_fresh      = ( $replaced_slot >= 0 && $idx === $replaced_slot );
							$has_vars      = ! empty( $sp_item['is_variable'] ) && ! empty( $sp_item['variants'] );
							$first_var     = $has_vars ? $sp_item['variants'][0] : null;
							$first_attrs   = ( $has_vars && is_array( $first_var['attrs'] ?? null ) ) ? $first_var['attrs'] : array();
							$card_price    = $has_vars && ! empty( $first_var['price_html'] ) ? $first_var['price_html'] : $sp_item['price_html'];
							$has_2nd       = $hover_2nd && ! empty( $sp_item['secondary_img'] );
							$disc_pct      = (int) ( $sp_item['discount_pct'] ?? 0 );
							$sw_groups     = ( 'compact_list' !== $layout && ! empty( $sp_item['swatch_groups'] ) && is_array( $sp_item['swatch_groups'] ) ) ? $sp_item['swatch_groups'] : array();
							$var_matrix    = ! empty( $sp_item['var_matrix'] ) ? (string) wp_json_encode( $sp_item['var_matrix'] ) : '';
							$orig_img_url  = (string) ( $sp_item['orig_img_url'] ?? '' );
							$var_price_map = array();
							if ( $has_vars ) {
								foreach ( $sp_item['variants'] as $v_row ) {
									$var_price_map[ (string) ( $v_row['id'] ?? 0 ) ] = Plugin::clean_price_text( (string) ( $v_row['price_html'] ?? '' ) );
								}
							}
							?>
							<div class="wsp-sp-card <?php echo $is_fresh ? 'is-fresh' : ''; ?> <?php echo $has_2nd ? 'has-alt-img' : ''; ?>"
								 data-product="<?php echo esc_attr( (string) $sp_item['id'] ); ?>"
								 data-slot="<?php echo esc_attr( (string) $idx ); ?>"
								 <?php if ( '' !== $orig_img_url ) : ?>data-orig-img="<?php echo esc_url( $orig_img_url ); ?>"<?php endif; ?>
								 <?php if ( '' !== $var_matrix ) : ?>data-lk-var="<?php echo esc_attr( $var_matrix ); ?>"<?php endif; ?>
								 <?php if ( ! empty( $var_price_map ) ) : ?>data-var-prices="<?php echo esc_attr( (string) wp_json_encode( $var_price_map ) ); ?>"<?php endif; ?>>

								<div class="wsp-sp-visual-wrap">
									<a class="wsp-sp-visual"
									   href="<?php echo esc_url( $sp_item['link'] ); ?>"
									   data-product="<?php echo esc_attr( (string) $sp_item['id'] ); ?>"
									   <?php if ( $first_var ) : ?>data-variation="<?php echo esc_attr( (string) $first_var['id'] ); ?>"<?php endif; ?>>
										<?php echo $sp_item['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php if ( $has_2nd ) : ?>
											<?php echo $sp_item['secondary_img']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<?php endif; ?>
									</a>

									<?php if ( $disc_pct > 0 ) : ?>
										<span class="wsp-sp-sale-badge">-<?php echo esc_html( (string) $disc_pct ); ?>%</span>
									<?php elseif ( ! empty( $sp_item['reason_text'] ) && 'compact_list' !== $layout ) : ?>
										<span class="wsp-sp-reason-pill is-<?php echo esc_attr( sanitize_html_class( (string) ( $sp_item['reason_key'] ?? 'reason_set' ) ) ); ?>">
											<?php echo esc_html( (string) $sp_item['reason_text'] ); ?>
										</span>
									<?php endif; ?>

									<div class="wsp-sp-float-actions">
										<?php if ( ! $is_demo && 'ultra_minimal' !== $density ) : ?>
											<button type="button"
													class="wsp-sp-dismiss"
													data-product="<?php echo esc_attr( (string) $sp_item['id'] ); ?>"
													data-slot="<?php echo esc_attr( (string) $idx ); ?>"
													title="<?php echo esc_attr( Cart_Smart_Engine::t( 'dismiss_pair', $lang ) ); ?>"
													aria-label="<?php echo esc_attr( Cart_Smart_Engine::t( 'dismiss_pair', $lang ) ); ?>">
												<?php echo self::icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											</button>
										<?php endif; ?>
									</div>
								</div>

								<div class="wsp-sp-body">
									<a class="wsp-sp-name"
									   href="<?php echo esc_url( $sp_item['link'] ); ?>"
									   data-product="<?php echo esc_attr( (string) $sp_item['id'] ); ?>"
									   <?php if ( $first_var ) : ?>data-variation="<?php echo esc_attr( (string) $first_var['id'] ); ?>"<?php endif; ?>>
										<?php echo esc_html( $sp_item['name'] ); ?>
									</a>

									<div class="wsp-sp-meta-row">
										<div class="wsp-sp-price"><?php echo wp_kses_post( $card_price ); ?></div>
										<?php if ( 'detailed' === $density && ! empty( $sp_item['rating_avg'] ) && (float) $sp_item['rating_avg'] > 0 ) : ?>
											<span class="wsp-sp-rating">
												<?php echo self::icon( 'star' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php echo esc_html( number_format( (float) $sp_item['rating_avg'], 1 ) ); ?>
											</span>
										<?php elseif ( 'ultra_minimal' !== $density && ! empty( $sp_item['earn_pts'] ) ) : ?>
											<span class="wsp-sp-pts">+<?php echo esc_html( (string) (int) $sp_item['earn_pts'] ); ?> <?php echo esc_html( Cart_Smart_Engine::t( 'pts_short', $lang ) ); ?></span>
										<?php endif; ?>
									</div>

									<?php if ( ! empty( $sw_groups ) ) : ?>
										<div class="wsp-lk-sw-stack is-card-compact">
											<?php foreach ( array_slice( $sw_groups, 0, 'ultra_minimal' === $density ? 1 : 2 ) as $grp ) : ?>
												<?php $grp_sel_val = (string) ( $first_attrs[ $grp['key'] ] ?? '' ); ?>
												<div class="wsp-lk-sw-row wsp-lk-sw-row-<?php echo esc_attr( (string) $grp['mode'] ); ?>" data-attr="<?php echo esc_attr( (string) $grp['key'] ); ?>">
													<?php
													$vis_sw = array_slice( (array) $grp['items'], 0, 5 );
													$rem_sw = count( (array) $grp['items'] ) - count( $vis_sw );
													foreach ( $vis_sw as $sw_idx => $sw_it ) :
														$is_def_sel = ( '' !== $grp_sel_val && $grp_sel_val === (string) $sw_it['raw'] ) || ( '' === $grp_sel_val && 0 === $sw_idx && empty( $sw_it['oos'] ) );
														$sw_cls = 'wsp-lk-sw is-' . (string) $sw_it['mode'] . ( $is_def_sel ? ' is-selected' : '' ) . ( ! empty( $sw_it['oos'] ) ? ' is-oos' : '' );
														?>
														<button type="button"
																class="<?php echo esc_attr( $sw_cls ); ?>"
																data-attr="<?php echo esc_attr( (string) $grp['key'] ); ?>"
																data-val="<?php echo esc_attr( (string) $sw_it['raw'] ); ?>"
																data-slug="<?php echo esc_attr( (string) ( $sw_it['slug'] ?? '' ) ); ?>"
																title="<?php echo esc_attr( (string) $sw_it['name'] ); ?>"
																aria-label="<?php echo esc_attr( (string) $sw_it['name'] ); ?>"
																<?php if ( ! empty( $sw_it['preview'] ) ) : ?>data-preview="<?php echo esc_url( (string) $sw_it['preview'] ); ?>"<?php endif; ?>
																<?php if ( ! empty( $sw_it['oos'] ) ) : ?>data-oos="1"<?php endif; ?>
																<?php if ( 'color' === $sw_it['mode'] && ! empty( $sw_it['color'] ) ) : ?>style="background-color:<?php echo esc_attr( (string) $sw_it['color'] ); ?>"<?php endif; ?>>
															<?php if ( 'image' === $sw_it['mode'] && ! empty( $sw_it['img'] ) ) : ?>
																<img src="<?php echo esc_url( (string) $sw_it['img'] ); ?>" alt="" width="22" height="22" loading="lazy" />
															<?php elseif ( 'label' === $sw_it['mode'] ) : ?>
																<?php echo esc_html( (string) $sw_it['name'] ); ?>
															<?php endif; ?>
														</button>
													<?php endforeach; ?>
													<?php if ( $rem_sw > 0 ) : ?>
														<a class="wsp-lk-sw-more" href="<?php echo esc_url( $sp_item['link'] ); ?>">+<?php echo esc_html( (string) $rem_sw ); ?></a>
													<?php endif; ?>
												</div>
											<?php endforeach; ?>
										</div>
									<?php elseif ( $has_vars ) : ?>
										<select class="wsp-sp-variant-select" aria-label="<?php echo esc_attr( self::i18n( 'select_options', $lang ) ); ?>">
											<?php foreach ( $sp_item['variants'] as $var ) : ?>
												<option value="<?php echo esc_attr( (string) $var['id'] ); ?>"
														data-price-html="<?php echo esc_attr( Plugin::clean_price_text( (string) $var['price_html'] ) ); ?>"
														data-attrs="<?php echo esc_attr( (string) wp_json_encode( $var['attrs'] ?? array() ) ); ?>">
													<?php echo esc_html( (string) $var['label'] ); ?>
												</option>
											<?php endforeach; ?>
										</select>
									<?php endif; ?>

									<div class="wsp-sp-cta-row">
										<?php if ( ! empty( $sp_item['ajax_add'] ) ) : ?>
											<button type="button"
													class="wsp-sp-add-btn"
													data-product="<?php echo esc_attr( (string) $sp_item['id'] ); ?>"
													<?php if ( $has_vars && $first_var ) : ?>
														data-variation="<?php echo esc_attr( (string) $first_var['id'] ); ?>"
														data-attrs="<?php echo esc_attr( (string) wp_json_encode( $first_var['attrs'] ?? array() ) ); ?>"
													<?php endif; ?>
													data-slot="<?php echo esc_attr( (string) $idx ); ?>">
												<?php echo esc_html( Cart_Smart_Engine::t( 'add_instant', $lang ) ); ?>
											</button>
										<?php else : ?>
											<a class="wsp-sp-add-btn" href="<?php echo esc_url( $sp_item['link'] ); ?>">
												<?php echo esc_html( self::i18n( 'select_options', $lang ) ); ?>
											</a>
										<?php endif; ?>
									</div>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<?php if ( $show_dots && $total_pages > 1 ) : ?>
					<div class="wsp-sp-dots" aria-hidden="true">
						<?php for ( $d = 0; $d < $total_pages; $d++ ) : ?>
							<button type="button" class="wsp-sp-dot <?php echo 0 === $d ? 'is-active' : ''; ?>" data-page="<?php echo esc_attr( (string) $d ); ?>"></button>
						<?php endfor; ?>
					</div>
				<?php endif; ?>

				<?php if ( $dismissed_cnt > 0 ) : ?>
					<div class="wsp-sp-footer-meta">
						<button type="button" class="wsp-sp-reset-btn"><?php echo esc_html( Cart_Smart_Engine::t( 'reset_dismissed', $lang ) ); ?> (<?php echo esc_html( (string) $dismissed_cnt ); ?>)</button>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Cart-Level Luxury Gift Packaging card (bridges directly into Gift_Wrapping studio).
	 *
	 * @param array<string, mixed> $gw   Payload from Cart_Smart_Engine::get_cart_gift_wrap_ui_data().
	 * @param string               $lang Active language.
	 */
	private static function render_cart_gift_wrap_card( array $gw, string $lang ): void {
		if ( empty( $gw['available'] ) ) {
			return;
		}
		$sel         = is_array( $gw['selection'] ?? null ) ? $gw['selection'] : array( 'enabled' => false );
		$is_enabled  = ! empty( $sel['enabled'] );
		$boxes       = (array) ( $gw['boxes'] ?? array() );
		$cards       = (array) ( $gw['cards'] ?? array() );
		$active_box  = ! empty( $sel['box_id'] ) ? (string) $sel['box_id'] : ( ! empty( $boxes[0]['id'] ) ? (string) $boxes[0]['id'] : '' );
		$active_card = (string) ( $sel['card_id'] ?? '' );
		$active_msg  = (string) ( $sel['message'] ?? '' );
		?>
		<div class="wsp-cart-gift-card <?php echo $is_enabled ? 'is-selected' : ''; ?>">
			<button type="button" class="wsp-cart-gift-head" aria-expanded="<?php echo $is_enabled ? 'true' : 'false'; ?>">
				<span class="wsp-cart-gift-ico"><?php echo self::icon( 'gift' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<span class="wsp-cart-gift-copy">
					<strong><?php echo esc_html( Cart_Smart_Engine::t( 'gift_wrap_card_title', $lang ) ); ?></strong>
					<?php if ( $is_enabled && ! empty( $sel['fee_label'] ) ) : ?>
						<small class="is-active-summary">
							<?php echo self::icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php echo esc_html( (string) $sel['box_title'] ); ?>
							<?php if ( ! empty( $sel['card_title'] ) ) : ?> + <?php echo esc_html( (string) $sel['card_title'] ); ?><?php endif; ?>
						</small>
					<?php else : ?>
						<small><?php echo esc_html( Cart_Smart_Engine::t( 'gift_wrap_card_sub', $lang ) ); ?></small>
					<?php endif; ?>
				</span>
				<span class="wsp-cart-gift-toggle-pill">
					<?php if ( $is_enabled ) : ?>
						<?php echo esc_html( Cart_Smart_Engine::t( 'gift_wrap_update', $lang ) ); ?>
					<?php else : ?>
						+ <?php echo esc_html( Cart_Smart_Engine::t( 'coupon_apply_chip', $lang ) ); ?>
					<?php endif; ?>
				</span>
			</button>

			<div class="wsp-cart-gift-drawer" <?php echo $is_enabled ? '' : 'hidden'; ?>>
				<?php if ( ! empty( $boxes ) ) : ?>
					<div class="wsp-cart-gift-options">
						<?php foreach ( $boxes as $box ) : ?>
							<label class="wsp-cart-gift-opt <?php echo $active_box === (string) $box['id'] ? 'is-checked' : ''; ?>">
								<input type="radio" name="wsp_cgw_box" value="<?php echo esc_attr( (string) $box['id'] ); ?>" <?php checked( $active_box, (string) $box['id'] ); ?> />
								<img src="<?php echo esc_url( (string) $box['image'] ); ?>" alt="<?php echo esc_attr( (string) $box['title'] ); ?>" loading="lazy" />
								<span class="wsp-cgw-meta">
									<strong><?php echo esc_html( (string) $box['title'] ); ?></strong>
									<small><?php echo esc_html( (string) $box['price_html'] ); ?></small>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $cards ) ) : ?>
					<div class="wsp-cart-gift-cards-row">
						<select class="wsp-cgw-card-select">
							<option value=""><?php echo esc_html( class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_ui_text( 'no_card_title' ) : 'No Greeting Card' ); ?></option>
							<?php foreach ( $cards as $card ) : ?>
								<option value="<?php echo esc_attr( (string) $card['id'] ); ?>" <?php selected( $active_card, (string) $card['id'] ); ?>>
									<?php echo esc_html( (string) $card['title'] . ' (' . (string) $card['price_html'] . ')' ); ?>
								</option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $gw['allow_message'] ) ) : ?>
					<textarea class="wsp-cgw-message" rows="2" maxlength="300" placeholder="<?php echo esc_attr( Cart_Smart_Engine::t( 'gift_wrap_msg_ph', $lang ) ); ?>"><?php echo esc_textarea( $active_msg ); ?></textarea>
				<?php endif; ?>

				<div class="wsp-cgw-actions">
					<button type="button" class="wsp-cgw-apply-btn">
						<?php echo esc_html( $is_enabled ? Cart_Smart_Engine::t( 'gift_wrap_update', $lang ) : Cart_Smart_Engine::t( 'gift_wrap_apply', $lang ) ); ?>
					</button>
					<?php if ( $is_enabled ) : ?>
						<button type="button" class="wsp-cgw-remove-btn">
							<?php echo esc_html( Cart_Smart_Engine::t( 'gift_wrap_remove', $lang ) ); ?>
						</button>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Resolve multistep label honoring Elementor/Dashboard per-language text overrides.
	 */
	private static function step_label( string $override_key, string $smart_key, string $lang ): string {
		$cfg = self::active_cfg();
		if ( ! empty( $cfg['texts'][ $lang ][ $override_key ] ) ) {
			return (string) $cfg['texts'][ $lang ][ $override_key ];
		}
		return Cart_Smart_Engine::t( $smart_key, $lang );
	}

	/**
	 * Build active ordered steps for Multistep Guided Cart mode.
	 *
	 * @param array<string, mixed> $cfg  Cart config.
	 * @param string               $lang Active language.
	 * @return array<int, array<string, mixed>>
	 */
	private static function build_cart_steps( array $cfg, string $lang ): array {
		$is_fast = ( 'fast_2step' === (string) ( $cfg['cart_layout_mode'] ?? 'single_page' ) );
		$steps   = array(
			array(
				'id'    => 'bag',
				'icon'  => 'bag-sm',
				'title' => self::step_label( 'step1_title', 'step_bag', $lang ),
			),
		);
		if ( ! $is_fast && ! empty( $cfg['enable_step_delivery'] ) ) {
			$steps[] = array(
				'id'    => 'delivery',
				'icon'  => 'truck',
				'title' => self::step_label( 'step2_title', 'step_delivery', $lang ),
			);
		}
		if ( ! $is_fast && ! empty( $cfg['enable_step_rewards'] ) ) {
			$steps[] = array(
				'id'    => 'rewards',
				'icon'  => 'award',
				'title' => self::step_label( 'step3_title', 'step_rewards', $lang ),
			);
		}
		$steps[] = array(
			'id'    => 'review',
			'icon'  => 'clipboard-check',
			'title' => self::step_label( 'step4_title', 'step_review', $lang ),
		);
		foreach ( $steps as $idx => &$st ) {
			$st['num'] = $idx + 1;
		}
		unset( $st );
		return $steps;
	}

	/**
	 * Render Cart Items collection & Saved for Later drawer cleanly across layouts.
	 */
	private static function render_cart_items_block( array $vm, array $cfg, string $lang, bool $demo, bool $enable_qv, array $saved_items ): void {
		?>
		<div class="likadeo-items-collection">
			<?php foreach ( $vm['items'] as $it ) : ?>
				<?php
				$item_pid       = (int) ( $it['product_id'] ?? 0 );
				$item_vid       = (int) ( $it['variation_id'] ?? 0 );
				$can_qv         = false; // Quick-View button intentionally removed from cart items.
				$can_switch_var = ! empty( $cfg['show_item_variant_switch'] ) && ! empty( $it['is_variable'] ) && $item_pid > 0 && empty( $it['is_auto_gift'] );
				$can_save_later = ! empty( $cfg['show_save_for_later'] ) && empty( $it['is_auto_gift'] ) && ! $demo;
				?>
				<div class="likadeo-item-card <?php echo ! empty( $it['is_auto_gift'] ) ? 'is-auto-gift' : ''; ?>" data-key="<?php echo esc_attr( $it['key'] ); ?>" data-product="<?php echo esc_attr( (string) $item_pid ); ?>">
					<div class="likadeo-item-visual">
						<?php if ( $it['permalink'] ) : ?>
							<a href="<?php echo esc_url( $it['permalink'] ); ?>"><?php echo $it['thumb']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
						<?php else : ?>
							<?php echo $it['thumb']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php endif; ?>
					</div>

					<div class="likadeo-item-details">
						<h3 class="likadeo-item-name">
							<?php if ( $it['permalink'] ) : ?>
								<a href="<?php echo esc_url( $it['permalink'] ); ?>"><?php echo esc_html( $it['name'] ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $it['name'] ); ?>
							<?php endif; ?>
						</h3>

						<?php if ( ! empty( $it['variations'] ) ) : ?>
							<div class="likadeo-item-variations"><?php echo $it['variations']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<?php endif; ?>

						<?php if ( ! empty( $cfg['show_sku'] ) && ! empty( $it['sku'] ) ) : ?>
							<div class="likadeo-item-sku"><span class="likadeo-muted"><?php echo esc_html( self::i18n( 'sku', $lang ) ); ?></span> <?php echo esc_html( $it['sku'] ); ?></div>
						<?php endif; ?>

						<?php if ( ! empty( $cfg['show_unit_price'] ) ) : ?>
							<div class="likadeo-item-single-rate">
								<span class="likadeo-muted"><?php echo esc_html( self::i18n( 'unit_price', $lang ) ); ?></span>
								<span class="likadeo-unit-num"><?php echo wp_kses_post( $it['unit'] ); ?></span>
							</div>
						<?php endif; ?>

						<div class="wsp-item-badges-row">
							<?php if ( ! empty( $it['low_stock'] ) ) : ?>
								<span class="wsp-cart-low-stock">
									<?php echo esc_html( sprintf( Cart_Smart_Engine::t( 'low_stock_only', $lang ), (int) $it['low_stock'] ) ); ?>
								</span>
							<?php endif; ?>
							<?php if ( ! empty( $cfg['show_line_savings'] ) && ! empty( $it['line_savings'] ) && (float) $it['line_savings'] > 0 ) : ?>
								<span class="wsp-item-save-pill">
									<?php echo esc_html( Cart_Smart_Engine::t( 'line_save_label', $lang ) ); ?> <?php echo function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( (float) $it['line_savings'] ) ) : esc_html( (string) $it['line_savings'] ); ?>
								</span>
							<?php endif; ?>
							<?php if ( ! empty( $cfg['show_item_loyalty_pts'] ) && ! empty( $it['earn_pts'] ) && (int) $it['earn_pts'] > 0 ) : ?>
								<span class="wsp-item-pts-pill">
									+<?php echo esc_html( (string) (int) $it['earn_pts'] ); ?> <?php echo esc_html( Cart_Smart_Engine::t( 'pts_short', $lang ) ); ?>
								</span>
							<?php endif; ?>
						</div>
					</div>

					<?php
					$act_count = ( $can_switch_var ? 1 : 0 ) + ( $can_save_later ? 1 : 0 );
					if ( $act_count > 0 ) :
						?>
						<div class="wsp-item-inline-actions" data-act-count="<?php echo esc_attr( (string) $act_count ); ?>">
							<?php if ( $can_switch_var ) : ?>
								<button type="button" class="wsp-inline-act wsp-qv-trigger" data-product="<?php echo esc_attr( (string) $item_pid ); ?>" data-variation="<?php echo esc_attr( (string) $item_vid ); ?>" data-cart-key="<?php echo esc_attr( $it['key'] ); ?>" data-qty="<?php echo esc_attr( (string) $it['qty'] ); ?>" title="<?php echo esc_attr( Cart_Smart_Engine::t( 'switch_variant_btn', $lang ) ); ?>">
									<?php echo self::icon( 'sliders' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( Cart_Smart_Engine::t( 'switch_variant_btn', $lang ) ); ?></span>
								</button>
							<?php endif; ?>
							<?php if ( $can_save_later ) : ?>
								<button type="button" class="wsp-inline-act wsp-save-later-btn" data-key="<?php echo esc_attr( $it['key'] ); ?>" title="<?php echo esc_attr( Cart_Smart_Engine::t( 'save_for_later_btn', $lang ) ); ?>">
									<?php echo self::icon( 'bookmark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( Cart_Smart_Engine::t( 'save_for_later_btn', $lang ) ); ?></span>
								</button>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<div class="likadeo-item-controls">
						<?php if ( $it['single'] ) : ?>
							<span class="likadeo-single-indicator">1</span>
						<?php else : ?>
							<div class="likadeo-stepper" data-key="<?php echo esc_attr( $it['key'] ); ?>">
								<button type="button" class="likadeo-step-btn minus" aria-label="<?php echo esc_attr( self::i18n( 'qty_less', $lang ) ); ?>">&minus;</button>
								<input type="number" class="likadeo-step-input" inputmode="numeric" value="<?php echo esc_attr( (string) $it['qty'] ); ?>" min="1" max="<?php echo esc_attr( (string) $it['max'] ); ?>" data-prev="<?php echo esc_attr( (string) $it['qty'] ); ?>">
								<button type="button" class="likadeo-step-btn plus" aria-label="<?php echo esc_attr( self::i18n( 'qty_more', $lang ) ); ?>">&plus;</button>
							</div>
						<?php endif; ?>

						<div class="likadeo-item-line-total"><?php echo wp_kses_post( $it['subtotal'] ); ?></div>

						<?php if ( empty( $it['is_auto_gift'] ) ) : ?>
							<button type="button" class="likadeo-item-remove" data-key="<?php echo esc_attr( $it['key'] ); ?>" title="<?php echo esc_attr( self::i18n( 'remove', $lang ) ); ?>" aria-label="<?php echo esc_attr( self::i18n( 'remove', $lang ) ); ?>">
								<?php echo self::icon( 'trash' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if ( ! empty( $saved_items ) ) : ?>
			<div class="wsp-saved-later-wrap">
				<div class="wsp-saved-later-head">
					<span class="wsp-saved-ico"><?php echo self::icon( 'bookmark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<h3><?php echo esc_html( Cart_Smart_Engine::t( 'saved_later_heading', $lang ) ); ?> <span>(<?php echo esc_html( (string) count( $saved_items ) ); ?>)</span></h3>
				</div>
				<div class="wsp-saved-later-list">
					<?php foreach ( $saved_items as $sv ) : ?>
						<div class="wsp-saved-card" data-saved-id="<?php echo esc_attr( (string) $sv['id'] ); ?>">
							<a class="wsp-saved-thumb" href="<?php echo esc_url( (string) $sv['permalink'] ); ?>"><?php echo $sv['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
							<div class="wsp-saved-meta">
								<a class="wsp-saved-name" href="<?php echo esc_url( (string) $sv['permalink'] ); ?>"><?php echo esc_html( (string) $sv['name'] ); ?></a>
								<?php if ( ! empty( $sv['var_label'] ) ) : ?>
									<small class="wsp-saved-var"><?php echo esc_html( (string) $sv['var_label'] ); ?></small>
								<?php endif; ?>
								<div class="wsp-saved-price"><?php echo wp_kses_post( (string) $sv['price_html'] ); ?></div>
							</div>
							<div class="wsp-saved-actions">
								<button type="button" class="wsp-saved-move-btn" data-saved-id="<?php echo esc_attr( (string) $sv['id'] ); ?>"><?php echo esc_html( Cart_Smart_Engine::t( 'move_to_bag', $lang ) ); ?></button>
								<button type="button" class="wsp-saved-remove-btn" data-saved-id="<?php echo esc_attr( (string) $sv['id'] ); ?>" aria-label="<?php echo esc_attr( Cart_Smart_Engine::t( 'remove_saved', $lang ) ); ?>"><?php echo self::icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Render Promo Coupon Field + 1-Click Eligible Store Coupon Chips.
	 *
	 * @param array<string, mixed>      $vm       Cart view model.
	 * @param array<string, mixed>      $cfg      Cart configuration.
	 * @param string                    $lang     Active language.
	 * @param array<string, string>|null $feedback Optional inline coupon status payload (`type`, `text`).
	 */
	private static function render_coupon_box( array $vm, array $cfg, string $lang, ?array $feedback = null ): void {
		if ( empty( $cfg['show_coupon'] ) || ! wc_coupons_enabled() ) {
			return;
		}
		$fb_type = is_array( $feedback ) ? sanitize_key( (string) ( $feedback['type'] ?? '' ) ) : '';
		$fb_text = is_array( $feedback ) ? trim( (string) ( $feedback['text'] ?? '' ) ) : '';
		?>
		<div class="likadeo-coupon-drawer">
			<div class="likadeo-coupon-field-wrap">
				<span class="likadeo-coupon-ico"><?php echo self::icon( 'tag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<input type="text" class="likadeo-coupon-code" autocomplete="off" placeholder="<?php echo esc_attr( self::i18n( 'coupon_placeholder', $lang ) ); ?>">
				<button type="button" class="likadeo-coupon-apply-btn"><?php echo esc_html( self::i18n( 'apply_coupon', $lang ) ); ?></button>
			</div>

			<div class="wsp-coupon-inline-feedback <?php echo '' !== $fb_text ? 'is-' . esc_attr( $fb_type ? $fb_type : 'warn' ) : ''; ?>" role="status" aria-live="polite"<?php echo '' === $fb_text ? ' hidden' : ''; ?>>
				<?php if ( '' !== $fb_text ) : ?>
					<span class="wsp-cpn-fb-dot" aria-hidden="true"></span>
					<span class="wsp-cpn-fb-msg"><?php echo esc_html( $fb_text ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $cfg['show_available_coupons'] ) && ! empty( $vm['avail_coupons'] ) ) : ?>
				<div class="wsp-avail-coupons">
					<span class="wsp-avail-cpn-lbl"><?php echo esc_html( Cart_Smart_Engine::t( 'coupons_heading', $lang ) ); ?>:</span>
					<div class="wsp-avail-cpn-list">
						<?php foreach ( $vm['avail_coupons'] as $ac ) : ?>
							<?php if ( ! empty( $ac['applied'] ) ) : ?>
								<span class="wsp-cpn-chip is-applied">
									<strong><?php echo esc_html( $ac['code'] ); ?></strong>
									<span><?php echo esc_html( $ac['label'] ); ?></span>
									<em><?php echo esc_html( Cart_Smart_Engine::t( 'coupon_applied_chip', $lang ) ); ?></em>
								</span>
							<?php elseif ( ! empty( $ac['ready'] ) ) : ?>
								<button type="button" class="wsp-cpn-chip is-ready" data-coupon="<?php echo esc_attr( $ac['code'] ); ?>">
									<strong><?php echo esc_html( $ac['code'] ); ?></strong>
									<span><?php echo esc_html( $ac['label'] ); ?></span>
									<em><?php echo esc_html( Cart_Smart_Engine::t( 'coupon_apply_chip', $lang ) ); ?></em>
								</button>
							<?php else : ?>
								<?php
								$need_txt   = ! empty( $ac['need_html'] )
									? str_replace( '{remaining}', (string) $ac['need_html'], Cart_Smart_Engine::t( 'coupon_need_more', $lang ) )
									: Cart_Smart_Engine::t( 'coupon_unmet_chip', $lang );
								$reason_txt = ! empty( $ac['reason'] ) ? (string) $ac['reason'] : $need_txt;
								?>
								<button type="button"
										class="wsp-cpn-chip is-locked"
										data-coupon="<?php echo esc_attr( $ac['code'] ); ?>"
										data-reason="<?php echo esc_attr( $reason_txt ); ?>"
										title="<?php echo esc_attr( $reason_txt ); ?>">
									<strong><?php echo esc_html( $ac['code'] ); ?></strong>
									<span><?php echo esc_html( $ac['label'] ); ?></span>
									<em><?php echo esc_html( $need_txt ); ?></em>
								</button>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Order Note Field + 1-Click Quick Note Chips.
	 */
	private static function render_order_note_box( array $vm, array $cfg, string $lang, bool $always_open = false ): void {
		if ( empty( $cfg['show_order_note'] ) ) {
			return;
		}
		$cur_note = (string) ( $vm['order_note'] ?? '' );
		$is_open  = $always_open || '' !== $cur_note;
		$chips    = ! empty( $cfg['show_quick_note_chips'] ) ? (array) ( $vm['quick_notes'] ?? array() ) : array();
		?>
		<div class="wsp-cart-note-wrap">
			<button type="button" class="wsp-cart-note-toggle" aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>">
				<?php echo self::icon( 'note' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<span><?php echo esc_html( Cart_Smart_Engine::t( 'order_note_toggle', $lang ) ); ?></span>
				<?php if ( '' !== $cur_note ) : ?>
					<em class="wsp-note-saved-dot"><?php echo self::icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></em>
				<?php endif; ?>
			</button>
			<div class="wsp-cart-note-drawer" <?php echo $is_open ? '' : 'hidden'; ?>>
				<div class="wsp-note-field-row">
					<textarea class="wsp-cart-note-input" rows="2" maxlength="500" placeholder="<?php echo esc_attr( Cart_Smart_Engine::t( 'order_note_ph', $lang ) ); ?>"><?php echo esc_textarea( $cur_note ); ?></textarea>
					<button type="button" class="wsp-cart-note-save"><?php echo esc_html( Cart_Smart_Engine::t( 'order_note_save', $lang ) ); ?></button>
				</div>
				<?php if ( ! empty( $chips ) ) : ?>
					<div class="wsp-quick-notes-bar">
						<span class="wsp-quick-notes-lbl"><?php echo esc_html( Cart_Smart_Engine::t( 'quick_notes_lbl', $lang ) ); ?></span>
						<?php foreach ( $chips as $chip ) : ?>
							<button type="button" class="wsp-quick-note-chip" data-note="<?php echo esc_attr( $chip ); ?>">+ <?php echo esc_html( $chip ); ?></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Step 2 Interactive Shipping Method + Estimator Panel (for Multistep Delivery Step).
	 */
	private static function render_step_shipping_panel( array $vm, array $cfg, string $lang ): void {
		if ( empty( $vm['needs_shipping'] ) ) {
			return;
		}
		?>
		<div class="wsp-step-ship-card">
			<div class="wsp-step-subhead">
				<span class="wsp-step-subico"><?php echo self::icon( 'truck' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
				<div>
					<strong><?php echo esc_html( self::i18n( 'shipping', $lang ) ); ?></strong>
					<?php if ( ! empty( $cfg['show_est_delivery'] ) && ! empty( $vm['est_delivery'] ) ) : ?>
						<small><?php echo esc_html( Cart_Smart_Engine::t( 'est_delivery_label', $lang ) . ': ' . (string) $vm['est_delivery'] ); ?></small>
					<?php endif; ?>
				</div>
			</div>
			<?php if ( ! empty( $vm['show_shipping'] ) && ! empty( $vm['packages'] ) ) : ?>
				<div class="likadeo-ship-wrap">
					<?php foreach ( $vm['packages'] as $pi => $pkg ) : ?>
						<?php if ( empty( $pkg['rates'] ) ) : ?>
							<p class="likadeo-ship-none"><?php echo esc_html( self::i18n( 'no_shipping', $lang ) ); ?></p>
						<?php elseif ( count( $pkg['rates'] ) === 1 ) : $r = $pkg['rates'][0]; ?>
							<div class="likadeo-ship-option is-single is-active">
								<span class="likadeo-ship-label"><?php echo esc_html( $r['label'] ); ?></span>
								<span class="likadeo-ship-cost"><?php echo wp_kses_post( $r['cost_html'] ); ?></span>
							</div>
						<?php else : ?>
							<?php foreach ( $pkg['rates'] as $r ) : ?>
								<label class="likadeo-ship-option <?php echo $r['chosen'] ? 'is-active' : ''; ?>">
									<input type="radio" class="likadeo-ship-input" name="likadeo_ship_step_<?php echo esc_attr( (string) $pi ); ?>" data-pkg="<?php echo esc_attr( (string) $pi ); ?>" value="<?php echo esc_attr( $r['id'] ); ?>" <?php checked( $r['chosen'] ); ?>>
									<span class="likadeo-ship-label"><?php echo esc_html( $r['label'] ); ?></span>
									<span class="likadeo-ship-cost"><?php echo wp_kses_post( $r['cost_html'] ); ?></span>
								</label>
							<?php endforeach; ?>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			<?php else : ?>
				<p class="likadeo-dimmed-sm" style="margin:6px 0 0;"><?php echo esc_html( self::i18n( 'shipping_calc', $lang ) ); ?></p>
			<?php endif; ?>

			<?php if ( ! empty( $cfg['show_shipping_estimator'] ) ) : ?>
				<?php
				$countries_obj = ( function_exists( 'WC' ) && WC()->countries ) ? WC()->countries : null;
				$allowed_ct    = $countries_obj ? $countries_obj->get_shipping_countries() : array();
				$cur_ct        = ( WC()->customer && method_exists( WC()->customer, 'get_shipping_country' ) ) ? WC()->customer->get_shipping_country() : '';
				$cur_zip       = ( WC()->customer && method_exists( WC()->customer, 'get_shipping_postcode' ) ) ? WC()->customer->get_shipping_postcode() : '';
				?>
				<div class="wsp-ship-estimator" style="margin-top:12px;">
					<button type="button" class="wsp-ship-est-toggle" aria-expanded="false">
						<?php echo self::icon( 'truck' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( Cart_Smart_Engine::t( 'ship_estimator_toggle', $lang ) ); ?></span>
					</button>
					<div class="wsp-ship-est-drawer" hidden>
						<?php if ( ! empty( $allowed_ct ) ) : ?>
							<select class="wsp-est-country">
								<?php foreach ( $allowed_ct as $cc => $cname ) : ?>
									<option value="<?php echo esc_attr( (string) $cc ); ?>" <?php selected( $cur_ct, $cc ); ?>><?php echo esc_html( (string) $cname ); ?></option>
								<?php endforeach; ?>
							</select>
						<?php endif; ?>
						<div class="wsp-est-zip-row">
							<input type="text" class="wsp-est-postcode" value="<?php echo esc_attr( (string) $cur_zip ); ?>" placeholder="<?php echo esc_attr( Cart_Smart_Engine::t( 'ship_postcode_ph', $lang ) ); ?>" />
							<button type="button" class="wsp-est-calc-btn"><?php echo esc_html( Cart_Smart_Engine::t( 'ship_calc_btn', $lang ) ); ?></button>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render Dedicated Multistep Final Order Ledger Card inside Step 4 (replaces duplicate right sidebar).
	 *
	 * @param array<string, mixed> $vm  Cart view model.
	 * @param array<string, mixed> $cfg Cart config.
	 * @param string               $lang Language code.
	 */
	private static function render_multistep_final_ledger( array $vm, array $cfg, string $lang, string $loyalty_notice_html = '' ): void {
		$chosen_ship_label = '';
		$chosen_ship_cost  = '';
		if ( ! empty( $vm['packages'] ) ) {
			foreach ( $vm['packages'] as $pkg ) {
				foreach ( (array) ( $pkg['rates'] ?? array() ) as $rt ) {
					if ( ! empty( $rt['chosen'] ) ) {
						$chosen_ship_label = (string) $rt['label'];
						$chosen_ship_cost  = (string) $rt['cost_html'];
						break 2;
					}
				}
			}
		}
		?>
		<aside class="wsp-ms-ledger-card" aria-label="<?php echo esc_attr( self::i18n( 'order_summary', $lang ) ); ?>">
			<div class="wsp-ms-ledger-head">
				<h3><?php echo esc_html( self::i18n( 'order_summary', $lang ) ); ?></h3>
			</div>
			<div class="likadeo-summary-table wsp-ms-ledger-table">
				<div class="likadeo-summary-row">
					<span class="likadeo-dimmed"><?php echo esc_html( self::i18n( 'subtotal', $lang ) ); ?></span>
					<span class="likadeo-bold"><?php echo wp_kses_post( $vm['subtotal_html'] ); ?></span>
				</div>

				<?php foreach ( (array) $vm['coupons'] as $cp ) : ?>
					<div class="likadeo-summary-row likadeo-discount-row">
						<span class="likadeo-discount-tag">
							<?php echo esc_html( self::i18n( 'discount', $lang ) ); ?>: <?php echo esc_html( $cp['code'] ); ?>
							<button type="button" class="likadeo-coupon-discard" data-coupon="<?php echo esc_attr( $cp['code'] ); ?>" aria-label="<?php echo esc_attr( self::i18n( 'remove_coupon', $lang ) ); ?>" title="<?php echo esc_attr( self::i18n( 'remove_coupon', $lang ) ); ?>">&times;</button>
						</span>
						<span class="likadeo-discount-val"><?php echo wp_kses_post( $cp['html'] ); ?></span>
					</div>
				<?php endforeach; ?>

				<?php foreach ( (array) $vm['fees'] as $fee ) : ?>
					<div class="likadeo-summary-row">
						<span class="likadeo-dimmed"><?php echo esc_html( $fee['name'] ); ?></span>
						<span class="likadeo-bold"><?php echo wp_kses_post( $fee['html'] ); ?></span>
					</div>
				<?php endforeach; ?>

				<?php if ( ! empty( $vm['needs_shipping'] ) ) : ?>
					<div class="likadeo-summary-row">
						<span class="likadeo-dimmed">
							<?php echo esc_html( self::i18n( 'shipping', $lang ) ); ?>
							<?php if ( '' !== $chosen_ship_label ) : ?>
								<small class="wsp-ms-ledger-ship-name">(<?php echo esc_html( $chosen_ship_label ); ?>)</small>
							<?php endif; ?>
						</span>
						<span class="likadeo-bold">
							<?php
							if ( '' !== $chosen_ship_cost ) {
								echo wp_kses_post( $chosen_ship_cost );
							} else {
								echo '<span class="likadeo-dimmed-sm">' . esc_html( self::i18n( 'shipping_calc', $lang ) ) . '</span>';
							}
							?>
						</span>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $vm['tax'] ) && empty( $vm['tax']['incl'] ) ) : ?>
					<div class="likadeo-summary-row">
						<span class="likadeo-dimmed"><?php echo esc_html( $vm['tax']['label'] ); ?></span>
						<span class="likadeo-bold"><?php echo wp_kses_post( $vm['tax']['html'] ); ?></span>
					</div>
				<?php endif; ?>

				<div class="likadeo-summary-row likadeo-final-total">
					<span><?php echo esc_html( self::i18n( 'total', $lang ) ); ?></span>
					<span class="likadeo-total-amount"><?php echo wp_kses_post( $vm['total_html'] ); ?></span>
				</div>

				<?php if ( ! empty( $vm['tax'] ) && ! empty( $vm['tax']['incl'] ) ) : ?>
					<div class="likadeo-summary-row likadeo-tax-note">
						<span><?php echo esc_html( $vm['tax']['label'] ); ?></span>
						<span><?php echo wp_kses_post( $vm['tax']['html'] ); ?></span>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $cfg['show_savings_banner'] ) && ! empty( $vm['savings'] ) && (float) $vm['savings'] > 0 ) : ?>
					<div class="wsp-cart-savings-pill">
						<?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( Cart_Smart_Engine::t( 'savings_badge', $lang ) ); ?>:</span>
						<strong><?php echo function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( (float) $vm['savings'] ) ) : esc_html( (string) $vm['savings'] ); ?></strong>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $cfg['show_est_delivery'] ) && ! empty( $vm['est_delivery'] ) ) : ?>
					<div class="wsp-est-delivery-pill">
						<?php echo self::icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( Cart_Smart_Engine::t( 'est_delivery_label', $lang ) ); ?>:</span>
						<strong><?php echo esc_html( (string) $vm['est_delivery'] ); ?></strong>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( '' !== $loyalty_notice_html ) : ?>
				<div class="wsp-ms-ledger-loyalty">
					<?php echo $loyalty_notice_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $cfg['show_payment_icons'] ) && ! empty( $cfg['payment_methods'] ) ) : ?>
				<?php self::render_payment_badges( (array) $cfg['payment_methods'] ); ?>
			<?php endif; ?>

			<?php if ( ! empty( $cfg['show_trust'] ) && ! empty( $cfg['badges'] ) ) : ?>
				<div class="likadeo-trust-signals wsp-ms-ledger-trust">
					<?php
					$badge_icons = array( '1' => 'shield', '2' => 'truck', '3' => 'return', '4' => 'lock' );
					foreach ( $cfg['badges'] as $b ) :
						if ( ! isset( $badge_icons[ $b ] ) ) {
							continue;
						}
						?>
						<div class="likadeo-trust-unit">
							<div class="likadeo-trust-ico"><?php echo self::icon( $badge_icons[ $b ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
							<div class="likadeo-trust-meta">
								<strong><?php echo esc_html( self::i18n( 'badge_' . $b . '_title', $lang ) ); ?></strong>
								<span><?php echo esc_html( self::i18n( 'badge_' . $b . '_sub', $lang ) ); ?></span>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</aside>
		<?php
	}

	/**
	 * Render Step 4: Final Pre-Checkout Review, Complete Financial Ledger & Explicit Confirmation Gate.
	 *
	 * @param array<string, mixed>            $vm                  Cart view model.
	 * @param array<string, mixed>            $cfg                 Cart config.
	 * @param string                          $lang                Language code.
	 * @param array<int, array<string,mixed>> $steps               Built steps list.
	 * @param bool                            $demo                Demo flag.
	 * @param string                          $loyalty_notice_html Optional loyalty banner HTML.
	 */
	private static function render_final_review_step( array $vm, array $cfg, string $lang, array $steps, bool $demo, string $loyalty_notice_html = '' ): void {
		$step_map = array();
		foreach ( $steps as $st ) {
			$step_map[ $st['id'] ] = (int) $st['num'];
		}
		$bag_step      = $step_map['bag'] ?? 1;
		$delivery_step = $step_map['delivery'] ?? $bag_step;
		$rewards_step  = $step_map['rewards'] ?? $bag_step;

		$chosen_ship = '';
		if ( ! empty( $vm['packages'] ) ) {
			foreach ( $vm['packages'] as $pkg ) {
				foreach ( (array) ( $pkg['rates'] ?? array() ) as $rt ) {
					if ( ! empty( $rt['chosen'] ) ) {
						$chosen_ship = (string) $rt['label'];
						break 2;
					}
				}
			}
		}
		if ( '' === $chosen_ship ) {
			$chosen_ship = ! empty( $vm['needs_shipping'] ) ? self::i18n( 'shipping_calc', $lang ) : self::i18n( 'shipping_free', $lang );
		}

		$gw_sel   = is_array( $vm['gift_wrap']['selection'] ?? null ) ? $vm['gift_wrap']['selection'] : array();
		$gw_label = ! empty( $gw_sel['enabled'] )
			? trim( (string) ( $gw_sel['box_title'] ?? '' ) . ( ! empty( $gw_sel['card_title'] ) ? ' + ' . (string) $gw_sel['card_title'] : '' ) )
			: Cart_Smart_Engine::t( 'none_selected', $lang );
		$note_val = '' !== trim( (string) ( $vm['order_note'] ?? '' ) ) ? (string) $vm['order_note'] : Cart_Smart_Engine::t( 'none_selected', $lang );

		$cp_codes = array();
		foreach ( (array) ( $vm['coupons'] ?? array() ) as $cp ) {
			$cp_codes[] = (string) $cp['code'];
		}
		$cp_summary   = ! empty( $cp_codes ) ? implode( ', ', $cp_codes ) : Cart_Smart_Engine::t( 'none_selected', $lang );
		$stock_ok     = empty( $vm['stock_issue'] );
		$confirm_txt  = self::step_label( 'confirm_checkbox_text', 'confirm_checkbox_text', $lang );
		$confirm_cta  = self::step_label( 'confirm_cta_label', 'step_confirm_checkout', $lang );
		$req_confirm  = ! empty( $cfg['require_final_confirm'] );
		$is_confirmed = ! empty( $vm['cart_confirmed'] );
		?>
		<div class="wsp-review-shell">
			<div class="wsp-review-header">
				<div class="wsp-review-ico"><?php echo self::icon( 'clipboard-check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
				<div>
					<h2 class="wsp-review-title"><?php echo esc_html( Cart_Smart_Engine::t( 'review_heading', $lang ) ); ?></h2>
					<p class="wsp-review-sub"><?php echo esc_html( Cart_Smart_Engine::t( 'review_sub', $lang ) ); ?></p>
				</div>
			</div>

			<!-- Live Pre-Checkout Readiness Checklist -->
			<div class="wsp-readiness-card">
				<div class="wsp-readiness-title"><?php echo esc_html( Cart_Smart_Engine::t( 'review_ready_title', $lang ) ); ?></div>
				<div class="wsp-readiness-grid">
					<span class="wsp-ready-pill <?php echo $stock_ok ? 'is-ok' : 'is-warn'; ?>">
						<?php echo self::icon( 'check-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( Cart_Smart_Engine::t( $stock_ok ? 'review_stock_ok' : 'review_stock_warn', $lang ) ); ?></span>
					</span>
					<span class="wsp-ready-pill is-ok">
						<?php echo self::icon( 'check-circle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( Cart_Smart_Engine::t( 'review_ship_ok', $lang ) ); ?></span>
					</span>
					<span class="wsp-ready-pill is-ok">
						<?php echo self::icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( Cart_Smart_Engine::t( 'review_total_ok', $lang ) ); ?></span>
					</span>
				</div>
			</div>

			<!-- Dedicated Multistep Step 4 Split: Review Cards + Integrated Final Order Ledger -->
			<div class="wsp-review-stage-grid">
				<div class="wsp-review-cards-col">
					<div class="wsp-review-matrix">
						<div class="wsp-rv-card wsp-rv-items-card">
							<div class="wsp-rv-card-head">
								<strong><?php echo esc_html( Cart_Smart_Engine::t( 'review_items_lbl', $lang ) ); ?> (<?php echo esc_html( (string) (int) $vm['count'] ); ?>)</strong>
								<button type="button" class="wsp-rv-edit-btn" data-goto-step="<?php echo esc_attr( (string) $bag_step ); ?>"><?php echo esc_html( Cart_Smart_Engine::t( 'step_edit', $lang ) ); ?></button>
							</div>
							<div class="wsp-rv-items-mini">
								<?php foreach ( (array) $vm['items'] as $it ) : ?>
									<div class="wsp-rv-mini-row">
										<div class="wsp-rv-mini-thumb"><?php echo $it['thumb']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
										<div class="wsp-rv-mini-name">
											<span><?php echo esc_html( (string) $it['name'] ); ?></span>
											<small>&times; <?php echo esc_html( (string) (int) $it['qty'] ); ?></small>
										</div>
										<div class="wsp-rv-mini-price"><?php echo wp_kses_post( (string) $it['subtotal'] ); ?></div>
									</div>
								<?php endforeach; ?>
							</div>
						</div>

						<?php if ( ! empty( $cfg['enable_step_delivery'] ) ) : ?>
							<div class="wsp-rv-card">
								<div class="wsp-rv-card-head">
									<strong><?php echo esc_html( Cart_Smart_Engine::t( 'review_ship_lbl', $lang ) ); ?></strong>
									<button type="button" class="wsp-rv-edit-btn" data-goto-step="<?php echo esc_attr( (string) $delivery_step ); ?>"><?php echo esc_html( Cart_Smart_Engine::t( 'step_edit', $lang ) ); ?></button>
								</div>
								<div class="wsp-rv-kv">
									<div><span><?php echo esc_html( self::i18n( 'shipping', $lang ) ); ?>:</span> <strong><?php echo esc_html( $chosen_ship ); ?></strong></div>
									<?php if ( ! empty( $cfg['show_cart_gift_wrap'] ) && ! empty( $vm['gift_wrap']['available'] ) ) : ?>
										<div><span><?php echo esc_html( Cart_Smart_Engine::t( 'review_gift_lbl', $lang ) ); ?>:</span> <strong><?php echo esc_html( $gw_label ); ?></strong></div>
									<?php endif; ?>
									<?php if ( ! empty( $cfg['show_order_note'] ) ) : ?>
										<div><span><?php echo esc_html( Cart_Smart_Engine::t( 'review_note_lbl', $lang ) ); ?>:</span> <strong class="wsp-rv-note-val"><?php echo esc_html( $note_val ); ?></strong></div>
									<?php endif; ?>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $cfg['enable_step_rewards'] ) ) : ?>
							<div class="wsp-rv-card">
								<div class="wsp-rv-card-head">
									<strong><?php echo esc_html( Cart_Smart_Engine::t( 'review_rewards_lbl', $lang ) ); ?></strong>
									<button type="button" class="wsp-rv-edit-btn" data-goto-step="<?php echo esc_attr( (string) $rewards_step ); ?>"><?php echo esc_html( Cart_Smart_Engine::t( 'step_edit', $lang ) ); ?></button>
								</div>
								<div class="wsp-rv-kv">
									<div><span><?php echo esc_html( self::i18n( 'discount', $lang ) ); ?>:</span> <strong><?php echo esc_html( $cp_summary ); ?></strong></div>
									<?php if ( ! empty( $vm['savings'] ) && (float) $vm['savings'] > 0 ) : ?>
										<div><span><?php echo esc_html( Cart_Smart_Engine::t( 'savings_badge', $lang ) ); ?>:</span> <strong style="color:var(--lk-success);"><?php echo function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( (float) $vm['savings'] ) ) : esc_html( (string) $vm['savings'] ); ?></strong></div>
									<?php endif; ?>
								</div>
							</div>
						<?php endif; ?>
					</div>
				</div>

				<div class="wsp-review-ledger-col">
					<?php self::render_multistep_final_ledger( $vm, $cfg, $lang, $loyalty_notice_html ); ?>
				</div>
			</div>

			<!-- Explicit Pre-Checkout Confirmation Gate -->
			<div class="wsp-final-confirm-box <?php echo $is_confirmed ? 'is-checked' : ''; ?>">
				<?php if ( $req_confirm ) : ?>
					<label class="wsp-confirm-check-label">
						<input type="checkbox" class="wsp-final-confirm-cb" value="1" <?php checked( $is_confirmed ); ?> />
						<span class="wsp-confirm-box-tick" aria-hidden="true"><?php echo self::icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
						<span class="wsp-confirm-label-text"><?php echo esc_html( $confirm_txt ); ?></span>
					</label>
					<div class="wsp-confirm-error-msg" hidden>
						<?php echo esc_html( Cart_Smart_Engine::t( 'confirm_required_err', $lang ) ); ?>
					</div>
				<?php endif; ?>

				<div class="wsp-confirm-actions-row">
					<button type="button" class="wsp-step-prev-btn">
						<?php echo self::icon( 'arrow-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( Cart_Smart_Engine::t( 'step_prev', $lang ) ); ?></span>
					</button>
					<a href="<?php echo esc_url( $demo ? '#' : (string) $vm['checkout_url'] ); ?>"
					   class="likadeo-cta-checkout wsp-confirm-pay-btn"
					   data-confirm-gate="1">
						<?php echo self::icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<span><?php echo esc_html( $confirm_cta ); ?></span>
					</a>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Luxury Cart markup (preserves original HTML/CSS design + Multistep Guided Cart + Smart Pairing & Conversion Suite).
	 *
	 * @param array<string, mixed>|null $cfg        Optional config override.
	 * @param string|null               $force_lang Optional language override.
	 * @param array<string, mixed>      $extra      Extra notice & state data (e.g. undo, pairing_tab, replaced_slot).
	 * @param bool                      $demo       Whether editor demo mode is active.
	 */
	public static function render_cart_markup( ?array $cfg = null, ?string $force_lang = null, array $extra = array(), bool $demo = false ): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		self::$rendered = true;

		$is_editor = ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() )
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST );

		if ( ! function_exists( 'WC' ) ) {
			if ( current_user_can( 'manage_options' ) ) {
				echo '<p>' . esc_html__( 'WooCommerce is not active.', 'wsp-elementor-product' ) . '</p>';
			}
			return;
		}

		if ( ! self::ensure_cart() ) {
			if ( $is_editor ) {
				$demo = true;
			} else {
				if ( current_user_can( 'manage_options' ) ) {
					echo '<p>' . esc_html__( 'Cart session is currently initializing. Please refresh the page.', 'wsp-elementor-product' ) . '</p>';
				}
				return;
			}
		}

		self::register_assets();
		wp_enqueue_style( 'likadeo-cart' );
		wp_enqueue_script( 'likadeo-cart' );

		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			if ( ! wp_doing_ajax() ) {
				Plugin::print_inline_css_once();
			}
		}

		$cfg         = self::active_cfg( is_array( $cfg ) ? $cfg : self::default_cfg() );
		$lang        = $force_lang ? self::sanitize_lang( $force_lang ) : self::current_lang();
		$pairing_tab = isset( $extra['pairing_tab'] ) ? sanitize_key( (string) $extra['pairing_tab'] ) : 'all';
		$vm          = $demo ? self::demo_view_model( $lang ) : self::build_view_model( $lang, $cfg, $pairing_tab );

		$notices = $demo ? array() : self::collect_notices();
		$coupon_feedback = ( isset( $extra['coupon_feedback'] ) && is_array( $extra['coupon_feedback'] ) ) ? $extra['coupon_feedback'] : null;
		if ( ! empty( $extra['undo'] ) ) {
			$notices[] = array(
				'type'     => 'success',
				'text'     => sprintf( self::i18n( 'item_removed', $lang ), esc_html( (string) ( $extra['undo_name'] ?? '' ) ) ),
				'undo_key' => (string) $extra['undo'],
			);
		}

		// Loyalty Points Cart integration (respecting both Loyalty global settings & Cart Elementor controls).
		$loyalty_top_html     = '';
		$loyalty_notice_html  = '';
		$loyalty_pos          = ( 'inside_pane' === ( $cfg['loyalty_bar_position'] ?? 'top' ) ) ? 'inside_pane' : 'top';
		$lp_enabled           = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		$lp_cfg               = $lp_enabled ? Loyalty_Points::get_config() : array();

		if ( $lp_enabled ) {
			Loyalty_Points::mark_cart_top_bar_rendered();
			$allow_top    = ! empty( $cfg['show_loyalty_bar'] ) && ( 'yes' === ( $lp_cfg['show_cart_top_bar'] ?? 'yes' ) || $demo );
			$allow_notice = ! empty( $cfg['show_loyalty_notice'] ) && ( 'yes' === ( $lp_cfg['show_cart_notice'] ?? 'yes' ) || $demo );

			if ( $allow_top ) {
				if ( $demo && ! empty( $cfg['show_loyalty_demo'] ) ) {
					$loyalty_top_html = Loyalty_Points::get_cart_demo_top_bar_html();
				} elseif ( ! $vm['is_empty'] ) {
					$loyalty_top_html = Loyalty_Points::get_cart_top_progress_bar_html( true );
				}
			}
			if ( $allow_notice ) {
				if ( $demo && ! empty( $cfg['show_loyalty_demo'] ) ) {
					$loyalty_notice_html = Loyalty_Points::get_cart_demo_notice_html();
				} elseif ( ! $vm['is_empty'] ) {
					$loyalty_notice_html = Loyalty_Points::get_cart_points_notice_html( true );
				}
			}
		}

		list( $cfg_b64, $cfg_sig ) = self::pack_cfg( $cfg );
		$count_label   = ( 1 === (int) $vm['count'] ) ? self::i18n( 'items_count_one', $lang ) : self::i18n( 'items_count', $lang );
		$preset        = sanitize_html_class( (string) ( $cfg['cart_style_preset'] ?? 'atelier_classic' ) );
		$layout_mode   = in_array( (string) ( $cfg['cart_layout_mode'] ?? 'single_page' ), array( 'fast_2step', 'multistep', 'single_page' ), true ) ? (string) $cfg['cart_layout_mode'] : 'single_page';
		$is_multistep  = in_array( $layout_mode, array( 'fast_2step', 'multistep' ), true );
		$is_fast_cart  = ( 'fast_2step' === $layout_mode );
		$stepper_style = sanitize_html_class( (string) ( $cfg['stepper_style'] ?? 'floating_pills' ) );
		$step_nav_mode = in_array( (string) ( $cfg['step_navigation_mode'] ?? 'free_jump' ), array( 'free_jump', 'guided_locked' ), true ) ? (string) $cfg['step_navigation_mode'] : 'free_jump';
		$steps         = $is_multistep ? self::build_cart_steps( $cfg, $lang ) : array();
		$total_steps   = max( 1, count( $steps ) );
		$active_step   = $is_multistep ? max( 1, min( $total_steps, (int) ( $extra['active_step'] ?? 1 ) ) ) : 1;
		$max_step      = $is_multistep ? max( $active_step, min( $total_steps, (int) ( $extra['max_step'] ?? $active_step ) ) ) : 1;
		$is_last_step  = $is_multistep ? ( $active_step >= $total_steps ) : true;
		$step_pct      = $is_multistep ? (int) round( ( $active_step / $total_steps ) * 100 ) : 100;

		$classes     = 'likadeo-cart-root wsp-cart-preset-' . $preset;
		$classes    .= $is_multistep ? ' is-multistep wsp-stepper-style-' . $stepper_style . ( $is_fast_cart ? ' is-fast-2step' : '' ) : ' is-single-page';
		$classes    .= ! empty( $cfg['sticky'] ) ? ' is-sticky' : '';
		$classes    .= ( ! $vm['is_empty'] && ! empty( $cfg['show_mobile_bar'] ) ) ? ' likadeo-has-mobile-bar' : '';
		$classes    .= $demo ? ' is-demo' : '';
		if ( is_rtl() || 'fa' === $lang ) {
			$classes .= ' is-rtl';
		}
		$cart_vars = array();
		$eff_primary = ! empty( $cfg['primary_color'] ) ? $cfg['primary_color'] : ( $cfg['custom_accent'] ?? '' );
		$eff_accent  = ! empty( $cfg['accent_color'] ) ? $cfg['accent_color'] : ( $cfg['custom_secondary'] ?? '' );
		$eff_card    = ! empty( $cfg['card_color'] ) ? $cfg['card_color'] : ( $cfg['custom_surface'] ?? '' );
		$eff_text    = ! empty( $cfg['text_color'] ) ? $cfg['text_color'] : ( $cfg['custom_text'] ?? '' );
		if ( ! empty( $eff_primary ) ) {
			$eff_primary_hex = sanitize_hex_color( (string) $eff_primary );
			if ( $eff_primary_hex ) {
				$cart_vars[] = '--lk-primary:' . $eff_primary_hex;
				$cart_vars[] = '--lk-primary-h:' . $eff_primary_hex;
				$eff_btn_txt = sanitize_hex_color( (string) ( $cfg['btn_text_color'] ?? '' ) );
				if ( ! $eff_btn_txt && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
					$eff_btn_txt = Industry_Presets::best_text_contrast( $eff_primary_hex );
				}
				if ( $eff_btn_txt ) {
					$cart_vars[] = '--lk-btn-text:' . $eff_btn_txt;
					if ( empty( $cfg['stepper_active_text'] ) ) {
						$cart_vars[] = '--wsp-step-active-txt:' . $eff_btn_txt;
					}
				}
			}
		} elseif ( ! empty( $cfg['btn_text_color'] ) ) {
			$cart_vars[] = '--lk-btn-text:' . sanitize_hex_color( (string) $cfg['btn_text_color'] );
		}
		if ( ! empty( $eff_accent ) ) {
			$cart_vars[] = '--lk-gold:' . sanitize_hex_color( (string) $eff_accent );
		}
		if ( ! empty( $cfg['bg_color'] ) ) {
			$bg_hex = sanitize_hex_color( (string) $cfg['bg_color'] );
			if ( $bg_hex ) {
				// Prevent light palette surface tints from painting a stray boxed rectangle around the centered cart container.
				$is_dark_bg = class_exists( __NAMESPACE__ . '\\Industry_Presets' )
					? ( Industry_Presets::hex_luminance( $bg_hex ) < 0.45 )
					: false;
				if ( $is_dark_bg ) {
					$cart_vars[] = '--lk-bg:' . $bg_hex;
					$classes    .= ' wsp-has-dark-cart-bg';
				}
			}
		}
		if ( ! empty( $eff_card ) ) {
			$cart_vars[] = '--lk-card:' . sanitize_hex_color( (string) $eff_card );
		}
		if ( ! empty( $eff_text ) ) {
			$cart_vars[] = '--lk-text:' . sanitize_hex_color( (string) $eff_text );
		}
		if ( ! empty( $cfg['muted_color'] ) ) {
			$cart_vars[] = '--lk-muted:' . sanitize_hex_color( (string) $cfg['muted_color'] );
		}
		if ( ! empty( $cfg['border_color'] ) ) {
			$cart_vars[] = '--lk-border:' . sanitize_hex_color( (string) $cfg['border_color'] );
		}
		if ( ! empty( $cfg['sp_bg_color'] ) ) {
			$cart_vars[] = '--wsp-sp-bg:' . sanitize_hex_color( (string) $cfg['sp_bg_color'] );
		}
		if ( ! empty( $cfg['qv_bg_color'] ) ) {
			$cart_vars[] = '--wsp-qv-bg:' . sanitize_hex_color( (string) $cfg['qv_bg_color'] );
		}
		if ( ! empty( $cfg['saved_bg_color'] ) ) {
			$cart_vars[] = '--wsp-saved-bg:' . sanitize_hex_color( (string) $cfg['saved_bg_color'] );
		}
		if ( ! empty( $cfg['stepper_bg_color'] ) ) {
			$cart_vars[] = '--wsp-step-bg:' . sanitize_hex_color( (string) $cfg['stepper_bg_color'] );
		}
		if ( ! empty( $cfg['stepper_active_bg'] ) ) {
			$cart_vars[] = '--wsp-step-active:' . sanitize_hex_color( (string) $cfg['stepper_active_bg'] );
		}
		if ( ! empty( $cfg['stepper_active_text'] ) ) {
			$cart_vars[] = '--wsp-step-active-txt:' . sanitize_hex_color( (string) $cfg['stepper_active_text'] );
		}
		if ( ! empty( $cfg['stepper_done_color'] ) ) {
			$cart_vars[] = '--wsp-step-done:' . sanitize_hex_color( (string) $cfg['stepper_done_color'] );
		}
		if ( ! empty( $cfg['stepper_line_color'] ) ) {
			$cart_vars[] = '--wsp-step-line:' . sanitize_hex_color( (string) $cfg['stepper_line_color'] );
		}
		if ( ! empty( $cfg['confirm_box_bg'] ) ) {
			$cart_vars[] = '--wsp-confirm-bg:' . sanitize_hex_color( (string) $cfg['confirm_box_bg'] );
		}
		if ( ! empty( $cfg['confirm_box_border'] ) ) {
			$cart_vars[] = '--wsp-confirm-border:' . sanitize_hex_color( (string) $cfg['confirm_box_border'] );
		}
		if ( isset( $cfg['stepper_radius'] ) && 14 !== (int) $cfg['stepper_radius'] ) {
			$cart_vars[] = '--wsp-step-radius:' . max( 0, min( 50, (int) $cfg['stepper_radius'] ) ) . 'px';
		}
		if ( isset( $cfg['card_radius'] ) && 16 !== (int) $cfg['card_radius'] ) {
			$cart_vars[] = '--lk-radius:' . max( 0, min( 32, (int) $cfg['card_radius'] ) ) . 'px';
		}
		if ( isset( $cfg['item_spacing'] ) && 14 !== (int) $cfg['item_spacing'] ) {
			$cart_vars[] = '--lk-item-gap:' . max( 4, min( 40, (int) $cfg['item_spacing'] ) ) . 'px';
		}
		if ( isset( $cfg['btn_height'] ) && 50 !== (int) $cfg['btn_height'] ) {
			$cart_vars[] = '--lk-btn-h:' . max( 36, min( 68, (int) $cfg['btn_height'] ) ) . 'px';
		}
		$cart_style_attr = ! empty( $cart_vars ) ? implode( ';', array_filter( $cart_vars ) ) . ';' : '';
		$cart_uid        = 'likadeo-cart-' . sanitize_html_class( (string) wp_rand( 1000, 999999 ) );
		$p_place         = (string) ( $cfg['pairing_placement'] ?? 'below_items' );
		$sp_state        = array(
			'offset'        => (int) ( $extra['pairing_offset'] ?? 0 ),
			'replaced_slot' => isset( $extra['replaced_slot'] ) ? (int) $extra['replaced_slot'] : -1,
			'demo'          => $demo,
		);
		$ms              = (array) ( $vm['milestones'] ?? array() );
		$has_multi_ms    = ! empty( $ms['enabled'] ) && count( (array) ( $ms['steps'] ?? array() ) ) > 1;
		$enable_qv       = ! empty( $cfg['enable_quick_view'] );
		$saved_items     = ! empty( $cfg['show_save_for_later'] ) ? (array) ( $vm['saved_items'] ?? array() ) : array();
		if ( '' !== $cart_style_attr ) {
			echo '<style>:where(#' . esc_attr( $cart_uid ) . '){' . wp_strip_all_tags( $cart_style_attr ) . '}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
		<div id="<?php echo esc_attr( $cart_uid ); ?>" class="<?php echo esc_attr( $classes ); ?>"
			 data-lang="<?php echo esc_attr( $lang ); ?>"
			 data-demo="<?php echo $demo ? '1' : '0'; ?>"
			 data-layout="<?php echo esc_attr( $is_multistep ? 'multistep' : 'single_page' ); ?>"
			 data-cart-mode="<?php echo esc_attr( $layout_mode ); ?>"
			 data-nav-mode="<?php echo esc_attr( $step_nav_mode ); ?>"
			 data-active-step="<?php echo esc_attr( (string) $active_step ); ?>"
			 data-max-step="<?php echo esc_attr( (string) $max_step ); ?>"
			 data-total-steps="<?php echo esc_attr( (string) $total_steps ); ?>"
			 data-require-confirm="<?php echo ! empty( $cfg['require_final_confirm'] ) ? '1' : '0'; ?>"
			 data-auto-scroll="<?php echo ! empty( $cfg['auto_scroll_step'] ) ? '1' : '0'; ?>"
			 data-stock-issue="<?php echo ! empty( $vm['stock_issue'] ) ? '1' : '0'; ?>"
			 data-checkout-url="<?php echo esc_url( $demo ? '#' : (string) $vm['checkout_url'] ); ?>"
			 data-step-fmt="<?php echo esc_attr( Cart_Smart_Engine::t( 'step_of_fmt', $lang ) ); ?>"
			 data-redirect-msg="<?php echo esc_attr( Cart_Smart_Engine::t( 'confirmed_redirecting', $lang ) ); ?>"
			 data-cfg="<?php echo esc_attr( $cfg_b64 ); ?>"
			 data-sig="<?php echo esc_attr( $cfg_sig ); ?>"
			 data-res-min="<?php echo esc_attr( (string) max( 1, (int) ( $cfg['reservation_minutes'] ?? 15 ) ) ); ?>">

			<div class="likadeo-notices-box" role="status" aria-live="polite">
				<?php foreach ( $notices as $n ) : ?>
					<div class="likadeo-notice likadeo-notice--<?php echo esc_attr( $n['type'] ); ?>">
						<span class="likadeo-notice-text"><?php echo function_exists( 'wc_kses_notice' ) ? wc_kses_notice( $n['text'] ) : wp_kses_post( $n['text'] ); ?></span>
						<?php if ( ! empty( $n['undo_key'] ) ) : ?>
							<button type="button" class="likadeo-undo" data-key="<?php echo esc_attr( $n['undo_key'] ); ?>"><?php echo esc_html( self::i18n( 'undo', $lang ) ); ?></button>
						<?php endif; ?>
						<button type="button" class="likadeo-notice-close" aria-label="<?php echo esc_attr( self::i18n( 'close', $lang ) ); ?>"><?php echo self::icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
					</div>
				<?php endforeach; ?>
			</div>

			<?php if ( $vm['is_empty'] ) : ?>

				<div class="likadeo-empty-card">
					<div class="likadeo-empty-art"><?php echo self::icon( 'bag' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<h2 class="likadeo-empty-title"><?php echo esc_html( self::i18n( 'empty_title', $lang ) ); ?></h2>
					<p class="likadeo-empty-subtitle"><?php echo esc_html( self::i18n( 'empty_desc', $lang ) ); ?></p>
					<a href="<?php echo esc_url( $vm['shop_url'] ); ?>" class="likadeo-btn-shop"><?php echo esc_html( self::i18n( 'empty_btn', $lang ) ); ?></a>
				</div>

				<?php if ( ! empty( $saved_items ) ) : ?>
					<div class="wsp-saved-later-wrap">
						<div class="wsp-saved-later-head">
							<span class="wsp-saved-ico"><?php echo self::icon( 'bookmark' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
							<h3><?php echo esc_html( Cart_Smart_Engine::t( 'saved_later_heading', $lang ) ); ?> <span>(<?php echo esc_html( (string) count( $saved_items ) ); ?>)</span></h3>
						</div>
						<div class="wsp-saved-later-list">
							<?php foreach ( $saved_items as $sv ) : ?>
								<div class="wsp-saved-card" data-saved-id="<?php echo esc_attr( (string) $sv['id'] ); ?>">
									<a class="wsp-saved-thumb" href="<?php echo esc_url( (string) $sv['permalink'] ); ?>"><?php echo $sv['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
									<div class="wsp-saved-meta">
										<a class="wsp-saved-name" href="<?php echo esc_url( (string) $sv['permalink'] ); ?>"><?php echo esc_html( (string) $sv['name'] ); ?></a>
										<?php if ( ! empty( $sv['var_label'] ) ) : ?>
											<small class="wsp-saved-var"><?php echo esc_html( (string) $sv['var_label'] ); ?></small>
										<?php endif; ?>
										<div class="wsp-saved-price"><?php echo wp_kses_post( (string) $sv['price_html'] ); ?></div>
									</div>
									<div class="wsp-saved-actions">
										<button type="button" class="wsp-saved-move-btn" data-saved-id="<?php echo esc_attr( (string) $sv['id'] ); ?>"><?php echo esc_html( Cart_Smart_Engine::t( 'move_to_bag', $lang ) ); ?></button>
										<button type="button" class="wsp-saved-remove-btn" data-saved-id="<?php echo esc_attr( (string) $sv['id'] ); ?>" aria-label="<?php echo esc_attr( Cart_Smart_Engine::t( 'remove_saved', $lang ) ); ?>"><?php echo self::icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
									</div>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>

			<?php else : ?>

				<?php
				$has_top_loyalty = ( 'top' === $loyalty_pos && '' !== trim( $loyalty_top_html ) && false === strpos( $loyalty_top_html, 'is-empty' ) );
				$has_ship_bar    = ( $has_multi_ms || ! empty( $vm['bar'] ) );
				?>

				<?php if ( $has_top_loyalty || $has_ship_bar ) : ?>
					<div class="wsp-cart-unified-bar <?php echo ( $has_top_loyalty && $has_ship_bar ) ? 'is-dual' : 'is-single'; ?>">
						<?php if ( $has_ship_bar ) : ?>
							<div class="wsp-unified-cell wsp-unified-ship">
								<?php if ( $has_multi_ms ) : ?>
									<?php
									$ms_next   = $ms['next'] ?? null;
									$ms_all_ok = empty( $ms_next );
									$ms_pct    = (int) ( $ms['percent'] ?? 0 );
									?>
									<div class="likadeo-shipping-bar-wrap wsp-milestones-wrap <?php echo $ms_all_ok ? 'is-achieved' : ''; ?>">
										<div class="likadeo-shipping-bar-header">
											<div class="likadeo-shipping-msg">
												<?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<span>
													<?php
													if ( $ms_all_ok ) {
														echo esc_html( Cart_Smart_Engine::t( 'milestone_all_done', $lang ) );
													} else {
														$rem_fmt = function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( (float) $ms_next['remaining'] ) ) : (string) $ms_next['remaining'];
														$raw_ms  = esc_html( Cart_Smart_Engine::t( 'milestone_away', $lang ) );
														echo wp_kses_post( str_replace( array( '{remaining}', '{label}' ), array( '<strong>' . $rem_fmt . '</strong>', '<strong>' . esc_html( (string) $ms_next['label'] ) . '</strong>' ), $raw_ms ) );
													}
													?>
												</span>
											</div>
											<span class="likadeo-shipping-percent"><?php echo esc_html( (string) $ms_pct ); ?>%</span>
										</div>
										<div class="likadeo-progress-track wsp-ms-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $ms_pct ); ?>">
											<div class="likadeo-progress-fill" style="width: <?php echo esc_attr( (string) $ms_pct ); ?>%;"></div>
										</div>
										<div class="wsp-ms-steps">
											<?php foreach ( (array) $ms['steps'] as $step ) : ?>
												<span class="wsp-ms-step <?php echo ! empty( $step['reached'] ) ? 'is-done' : ''; ?>">
													<span class="wsp-ms-dot"><?php echo ! empty( $step['reached'] ) ? self::icon( 'check' ) : '·'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
													<span class="wsp-ms-lbl"><?php echo esc_html( (string) $step['label'] ); ?></span>
												</span>
											<?php endforeach; ?>
										</div>
									</div>
								<?php elseif ( ! empty( $vm['bar'] ) ) : $bar = $vm['bar']; ?>
									<div class="likadeo-shipping-bar-wrap <?php echo $bar['reached'] ? 'is-achieved' : ''; ?>">
										<div class="likadeo-shipping-bar-header">
											<div class="likadeo-shipping-msg">
												<?php echo self::icon( 'truck' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<span>
													<?php
													if ( $bar['reached'] ) {
														echo esc_html( self::i18n( 'free_shipping_achieved', $lang ) );
													} else {
														echo wp_kses_post( str_replace( '{remaining}', '<strong>' . $bar['remaining'] . '</strong>', esc_html( self::i18n( 'free_shipping_away', $lang ) ) ) );
													}
													?>
												</span>
											</div>
											<span class="likadeo-shipping-percent"><?php echo esc_html( (string) $bar['percent'] ); ?>%</span>
										</div>
										<div class="likadeo-progress-track" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo esc_attr( (string) $bar['percent'] ); ?>">
											<div class="likadeo-progress-fill" style="width: <?php echo esc_attr( (string) $bar['percent'] ); ?>%;"></div>
										</div>
									</div>
								<?php endif; ?>
							</div>
						<?php endif; ?>
						<?php if ( $has_top_loyalty ) : ?>
							<div class="wsp-unified-cell wsp-unified-loyalty">
								<?php echo $loyalty_top_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( $is_multistep ) : ?>
					<nav class="wsp-cart-stepper" aria-label="<?php echo esc_attr( self::i18n( 'cart_title', $lang ) ); ?>">
						<div class="wsp-stepper-track" role="tablist">
							<?php foreach ( $steps as $idx => $st ) :
								$s_num     = (int) $st['num'];
								$is_cur    = ( $s_num === $active_step );
								$is_done   = ( $s_num < $active_step );
								$is_locked = ( 'guided_locked' === $step_nav_mode && $s_num > $max_step );
								?>
								<?php if ( $idx > 0 ) : ?>
									<div class="wsp-step-connector <?php echo $s_num <= $active_step ? 'is-filled' : ''; ?>" aria-hidden="true"></div>
								<?php endif; ?>
								<button type="button"
										role="tab"
										class="wsp-step-tab <?php echo $is_cur ? 'is-active' : ''; ?> <?php echo $is_done ? 'is-done' : ''; ?> <?php echo $is_locked ? 'is-locked' : ''; ?>"
										data-step="<?php echo esc_attr( (string) $s_num ); ?>"
										data-step-id="<?php echo esc_attr( (string) $st['id'] ); ?>"
										aria-selected="<?php echo $is_cur ? 'true' : 'false'; ?>"
										<?php echo $is_locked ? 'aria-disabled="true"' : ''; ?>>
									<span class="wsp-step-badge">
										<span class="wsp-step-num"><?php echo esc_html( (string) $s_num ); ?></span>
										<span class="wsp-step-check"><?php echo self::icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
									</span>
									<span class="wsp-step-meta">
										<span class="wsp-step-kicker"><?php echo esc_html( sprintf( Cart_Smart_Engine::t( 'step_of_fmt', $lang ), $s_num, $total_steps ) ); ?></span>
										<strong class="wsp-step-title"><?php echo esc_html( (string) $st['title'] ); ?></strong>
									</span>
								</button>
							<?php endforeach; ?>
						</div>
						<?php if ( ! empty( $cfg['show_step_progress_pct'] ) ) : ?>
							<div class="wsp-stepper-meta-bar">
								<span class="wsp-stepper-count-txt"><?php echo esc_html( sprintf( Cart_Smart_Engine::t( 'step_of_fmt', $lang ), $active_step, $total_steps ) ); ?></span>
								<div class="wsp-stepper-mini-track" aria-hidden="true">
									<div class="wsp-stepper-mini-fill" style="width: <?php echo esc_attr( (string) $step_pct ); ?>%;"></div>
								</div>
								<span class="wsp-stepper-pct-badge"><?php echo esc_html( (string) $step_pct ); ?>% <?php echo esc_html( Cart_Smart_Engine::t( 'step_progress_lbl', $lang ) ); ?></span>
							</div>
						<?php endif; ?>
					</nav>
				<?php endif; ?>

				<div class="likadeo-cart-grid">

					<!-- ITEMS / STEP PANELS -->
					<div class="likadeo-cart-items-pane">
						<div class="likadeo-pane-inner">
							<div class="likadeo-pane-head">
								<h1 class="likadeo-main-title">
									<?php echo esc_html( self::i18n( 'cart_title', $lang ) ); ?>
									<span class="likadeo-badge-count">(<?php echo esc_html( $vm['count'] . ' ' . $count_label ); ?>)</span>
								</h1>
								<div class="wsp-pane-head-actions">
									<?php if ( ! empty( $cfg['show_share_bag'] ) && ! empty( $vm['share_url'] ) ) : ?>
										<button type="button"
												class="wsp-share-bag-btn"
												data-share-url="<?php echo esc_url( (string) $vm['share_url'] ); ?>"
												data-copied="<?php echo esc_attr( Cart_Smart_Engine::t( 'share_bag_copied', $lang ) ); ?>">
											<?php echo self::icon( 'share' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<span><?php echo esc_html( Cart_Smart_Engine::t( 'share_bag_btn', $lang ) ); ?></span>
										</button>
									<?php endif; ?>
									<?php if ( ! empty( $cfg['show_clear'] ) ) : ?>
										<button type="button" class="likadeo-clear-btn" data-confirm="<?php echo esc_attr( self::i18n( 'confirm_clear', $lang ) ); ?>">
											<?php echo esc_html( self::i18n( 'clear_cart', $lang ) ); ?>
										</button>
									<?php endif; ?>
								</div>
							</div>

							<?php if ( ! empty( $cfg['show_reservation_bar'] ) ) : ?>
								<?php
								$reserve_lang = ( 'en' === $lang && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) )
									? Polylang_Compat::current_lang()
									: $lang;
								?>
								<div class="wsp-cart-reserve-bar">
									<span class="wsp-reserve-dot" aria-hidden="true"></span>
									<?php echo self::icon( 'clock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( Cart_Smart_Engine::t( 'reserved_msg', $reserve_lang ) ); ?></span>
									<strong class="wsp-reserve-timer"><?php echo esc_html( sprintf( '%02d:00', max( 1, (int) ( $cfg['reservation_minutes'] ?? 15 ) ) ) ); ?></strong>
								</div>
							<?php endif; ?>

							<?php if ( 'inside_pane' === $loyalty_pos && '' !== $loyalty_top_html ) : ?>
								<?php echo $loyalty_top_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endif; ?>

							<?php if ( $is_multistep ) : ?>
								<?php foreach ( $steps as $idx => $st ) :
									$s_num     = (int) $st['num'];
									$s_id      = (string) $st['id'];
									$is_cur    = ( $s_num === $active_step );
									$has_prev  = ( $s_num > 1 );
									$next_step = $steps[ $idx + 1 ] ?? null;
									?>
									<section class="wsp-step-panel <?php echo $is_cur ? 'is-active' : ''; ?>"
											 data-step="<?php echo esc_attr( (string) $s_num ); ?>"
											 data-step-id="<?php echo esc_attr( $s_id ); ?>"
											 <?php echo $is_cur ? '' : 'hidden'; ?>>

										<?php if ( 'bag' === $s_id ) : ?>
											<?php self::render_cart_items_block( $vm, $cfg, $lang, $demo, $enable_qv, $saved_items ); ?>
											<?php
											if ( $is_fast_cart || empty( $cfg['enable_step_delivery'] ) ) {
												if ( ! empty( $cfg['show_cart_gift_wrap'] ) && ! empty( $vm['gift_wrap']['available'] ) ) {
													self::render_cart_gift_wrap_card( $vm['gift_wrap'], $lang );
												}
												self::render_order_note_box( $vm, $cfg, $lang );
											}
											if ( $is_fast_cart || empty( $cfg['enable_step_rewards'] ) ) {
												self::render_coupon_box( $vm, $cfg, $lang, $coupon_feedback );
											}
											?>
											<?php if ( ! empty( $cfg['show_cross_sells'] ) && in_array( $p_place, array( 'below_items', 'both' ), true ) && ! empty( $vm['smart_pairings'] ) ) : ?>
												<div class="wsp-step-pairings-inline">
													<?php self::render_smart_pairings_section( $vm['smart_pairings'], $lang, $cfg, array_merge( $sp_state, array( 'context' => 'main' ) ) ); ?>
												</div>
											<?php endif; ?>

										<?php elseif ( 'delivery' === $s_id ) : ?>
											<div class="wsp-step-stack">
												<?php self::render_step_shipping_panel( $vm, $cfg, $lang ); ?>
												<?php if ( ! empty( $cfg['show_cart_gift_wrap'] ) && ! empty( $vm['gift_wrap']['available'] ) ) : ?>
													<?php self::render_cart_gift_wrap_card( $vm['gift_wrap'], $lang ); ?>
												<?php endif; ?>
												<?php self::render_order_note_box( $vm, $cfg, $lang, true ); ?>
											</div>

										<?php elseif ( 'rewards' === $s_id ) : ?>
											<div class="wsp-step-stack">
												<?php self::render_coupon_box( $vm, $cfg, $lang, $coupon_feedback ); ?>
												<?php
												$ms_booster = ( ! empty( $cfg['show_summary_booster'] ) && ! empty( $vm['smart_pairings']['booster'] ) ) ? $vm['smart_pairings']['booster'] : null;
												if ( $ms_booster ) :
													$b_is_var  = ! empty( $ms_booster['is_variable'] ) && ! empty( $ms_booster['variants'] );
													$b_first_v = $b_is_var ? $ms_booster['variants'][0] : null;
													$b_price   = ( $b_is_var && ! empty( $b_first_v['price_html'] ) ) ? $b_first_v['price_html'] : $ms_booster['price_html'];
													$b_hint    = ( 'free_shipping' === ( $ms_booster['gap_type'] ?? 'free_shipping' ) )
														? Cart_Smart_Engine::t( 'booster_hint_ship', $lang )
														: Cart_Smart_Engine::t( 'booster_hint_reward', $lang );
													?>
													<div class="wsp-summary-booster wsp-ms-rewards-booster">
														<div class="wsp-sb-head">
															<?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
															<span><?php echo esc_html( $b_hint ); ?></span>
														</div>
														<div class="wsp-sb-row">
															<a class="wsp-sb-thumb" href="<?php echo esc_url( $ms_booster['link'] ); ?>"><?php echo $ms_booster['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
															<div class="wsp-sb-meta">
																<a class="wsp-sb-name" href="<?php echo esc_url( $ms_booster['link'] ); ?>"><?php echo esc_html( $ms_booster['name'] ); ?></a>
																<span class="wsp-sb-price"><?php echo wp_kses_post( $b_price ); ?></span>
															</div>
															<?php if ( ! $b_is_var && ! empty( $ms_booster['ajax_add'] ) ) : ?>
																<button type="button" class="wsp-sp-add-btn wsp-sb-btn" data-product="<?php echo esc_attr( (string) $ms_booster['id'] ); ?>" data-slot="-1">
																	<?php echo esc_html( Cart_Smart_Engine::t( 'add_instant', $lang ) ); ?>
																</button>
															<?php elseif ( $b_is_var && $b_first_v ) : ?>
																<button type="button" class="wsp-sp-add-btn wsp-sb-btn" data-product="<?php echo esc_attr( (string) $ms_booster['id'] ); ?>" data-variation="<?php echo esc_attr( (string) $b_first_v['id'] ); ?>" data-attrs="<?php echo esc_attr( (string) wp_json_encode( $b_first_v['attrs'] ?? array() ) ); ?>" data-slot="-1">
																	<?php echo esc_html( Cart_Smart_Engine::t( 'add_instant', $lang ) ); ?>
																</button>
															<?php endif; ?>
														</div>
													</div>
												<?php endif; ?>
												<?php if ( ! empty( $cfg['show_savings_banner'] ) && ! empty( $vm['savings'] ) && (float) $vm['savings'] > 0 ) : ?>
													<div class="wsp-cart-savings-pill wsp-rewards-save-card">
														<?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
														<span><?php echo esc_html( Cart_Smart_Engine::t( 'savings_badge', $lang ) ); ?>:</span>
														<strong><?php echo function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( (float) $vm['savings'] ) ) : esc_html( (string) $vm['savings'] ); ?></strong>
													</div>
												<?php endif; ?>
												<?php if ( '' !== $loyalty_notice_html ) : ?>
													<div class="wsp-rewards-loyalty-card">
														<?php echo $loyalty_notice_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
													</div>
												<?php endif; ?>
											</div>

										<?php elseif ( 'review' === $s_id ) : ?>
											<?php self::render_final_review_step( $vm, $cfg, $lang, $steps, $demo, $loyalty_notice_html ); ?>
										<?php endif; ?>

										<?php if ( 'review' !== $s_id ) : ?>
											<div class="wsp-step-footer">
												<div class="wsp-step-footer-left">
													<?php if ( $has_prev ) : ?>
														<button type="button" class="wsp-step-prev-btn">
															<?php echo self::icon( 'arrow-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
															<span><?php echo esc_html( Cart_Smart_Engine::t( 'step_prev', $lang ) ); ?></span>
														</button>
													<?php elseif ( ! empty( $cfg['show_continue'] ) ) : ?>
														<a class="likadeo-continue-link" href="<?php echo esc_url( $vm['shop_url'] ); ?>">
															<?php echo self::icon( 'arrow-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
															<span><?php echo esc_html( self::i18n( 'continue_shopping', $lang ) ); ?></span>
														</a>
													<?php endif; ?>
												</div>
												<div class="wsp-step-footer-right">
													<div class="wsp-ms-footer-summary">
														<span class="wsp-ms-foot-lbl"><?php echo esc_html( self::i18n( 'total', $lang ) ); ?>:</span>
														<strong class="wsp-ms-foot-val"><?php echo wp_kses_post( $vm['total_html'] ); ?></strong>
													</div>
													<?php if ( $s_num < $total_steps - 1 ) : ?>
														<button type="button" class="wsp-step-skip-review-btn" data-goto-step="<?php echo esc_attr( (string) $total_steps ); ?>">
															<?php echo esc_html( Cart_Smart_Engine::t( 'step_goto_review', $lang ) ); ?>
														</button>
													<?php endif; ?>
													<?php if ( $next_step ) : ?>
														<button type="button" class="wsp-step-next-btn" data-next-step="<?php echo esc_attr( (string) $next_step['num'] ); ?>">
															<span><?php echo esc_html( Cart_Smart_Engine::t( 'step_next', $lang ) . ': ' . (string) $next_step['title'] ); ?></span>
															<?php echo self::icon( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
														</button>
													<?php endif; ?>
												</div>
											</div>
										<?php endif; ?>
									</section>
								<?php endforeach; ?>
							<?php else : ?>
								<?php self::render_cart_items_block( $vm, $cfg, $lang, $demo, $enable_qv, $saved_items ); ?>

								<?php if ( ! empty( $cfg['show_cart_gift_wrap'] ) && ! empty( $vm['gift_wrap']['available'] ) ) : ?>
									<?php self::render_cart_gift_wrap_card( $vm['gift_wrap'], $lang ); ?>
								<?php endif; ?>

								<?php self::render_coupon_box( $vm, $cfg, $lang, $coupon_feedback ); ?>

								<?php self::render_order_note_box( $vm, $cfg, $lang ); ?>

								<?php if ( ! empty( $cfg['show_continue'] ) ) : ?>
									<a class="likadeo-continue-link" href="<?php echo esc_url( $vm['shop_url'] ); ?>">
										<?php echo self::icon( 'arrow-left' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( self::i18n( 'continue_shopping', $lang ) ); ?></span>
									</a>
								<?php endif; ?>
							<?php endif; ?>
						</div>

						<?php if ( ! $is_multistep && ! empty( $cfg['show_cross_sells'] ) && in_array( $p_place, array( 'below_items', 'both' ), true ) && ! empty( $vm['smart_pairings'] ) ) : ?>
							<?php self::render_smart_pairings_section( $vm['smart_pairings'], $lang, $cfg, array_merge( $sp_state, array( 'context' => 'main' ) ) ); ?>
						<?php endif; ?>
					</div>

					<?php
					$confirm_cta_lbl = $is_multistep
						? self::step_label( 'confirm_cta_label', 'step_confirm_checkout', $lang )
						: self::i18n( 'checkout', $lang );
					?>
					<?php if ( ! $is_multistep ) : ?>
					<!-- SUMMARY (Single-Page Mode Only — Dedicated Multistep Mode Uses Integrated Step 4 Ledger) -->
					<div class="likadeo-cart-summary-pane">
						<div class="likadeo-summary-card">
							<h2 class="likadeo-summary-heading"><?php echo esc_html( self::i18n( 'order_summary', $lang ) ); ?></h2>

							<div class="likadeo-summary-table">
								<div class="likadeo-summary-row">
									<span class="likadeo-dimmed"><?php echo esc_html( self::i18n( 'subtotal', $lang ) ); ?></span>
									<span class="likadeo-bold"><?php echo wp_kses_post( $vm['subtotal_html'] ); ?></span>
								</div>

								<?php foreach ( $vm['coupons'] as $cp ) : ?>
									<div class="likadeo-summary-row likadeo-discount-row">
										<span class="likadeo-discount-tag">
											<?php echo esc_html( self::i18n( 'discount', $lang ) ); ?>: <?php echo esc_html( $cp['code'] ); ?>
											<button type="button" class="likadeo-coupon-discard" data-coupon="<?php echo esc_attr( $cp['code'] ); ?>" aria-label="<?php echo esc_attr( self::i18n( 'remove_coupon', $lang ) ); ?>" title="<?php echo esc_attr( self::i18n( 'remove_coupon', $lang ) ); ?>">&times;</button>
										</span>
										<span class="likadeo-discount-val"><?php echo wp_kses_post( $cp['html'] ); ?></span>
									</div>
								<?php endforeach; ?>

								<?php foreach ( $vm['fees'] as $fee ) : ?>
									<div class="likadeo-summary-row">
										<span class="likadeo-dimmed"><?php echo esc_html( $fee['name'] ); ?></span>
										<span class="likadeo-bold"><?php echo wp_kses_post( $fee['html'] ); ?></span>
									</div>
								<?php endforeach; ?>

								<?php if ( ! empty( $vm['needs_shipping'] ) ) : ?>
									<?php if ( ! empty( $vm['show_shipping'] ) && ! empty( $vm['packages'] ) ) : ?>
										<div class="likadeo-ship-wrap">
											<span class="likadeo-dimmed likadeo-ship-title"><?php echo esc_html( self::i18n( 'shipping', $lang ) ); ?></span>
											<?php foreach ( $vm['packages'] as $pi => $pkg ) : ?>
												<?php if ( empty( $pkg['rates'] ) ) : ?>
													<p class="likadeo-ship-none"><?php echo esc_html( self::i18n( 'no_shipping', $lang ) ); ?></p>
												<?php elseif ( count( $pkg['rates'] ) === 1 ) : $r = $pkg['rates'][0]; ?>
													<div class="likadeo-ship-option is-single">
														<span class="likadeo-ship-label"><?php echo esc_html( $r['label'] ); ?></span>
														<span class="likadeo-ship-cost"><?php echo wp_kses_post( $r['cost_html'] ); ?></span>
													</div>
												<?php else : ?>
													<?php foreach ( $pkg['rates'] as $r ) : ?>
														<label class="likadeo-ship-option <?php echo $r['chosen'] ? 'is-active' : ''; ?>">
															<input type="radio" class="likadeo-ship-input" name="likadeo_ship_<?php echo esc_attr( (string) $pi ); ?>" data-pkg="<?php echo esc_attr( (string) $pi ); ?>" value="<?php echo esc_attr( $r['id'] ); ?>" <?php checked( $r['chosen'] ); ?>>
															<span class="likadeo-ship-label"><?php echo esc_html( $r['label'] ); ?></span>
															<span class="likadeo-ship-cost"><?php echo wp_kses_post( $r['cost_html'] ); ?></span>
														</label>
													<?php endforeach; ?>
												<?php endif; ?>
											<?php endforeach; ?>
										</div>
									<?php else : ?>
										<div class="likadeo-summary-row">
											<span class="likadeo-dimmed"><?php echo esc_html( self::i18n( 'shipping', $lang ) ); ?></span>
											<span class="likadeo-dimmed-sm"><?php echo esc_html( self::i18n( 'shipping_calc', $lang ) ); ?></span>
										</div>
									<?php endif; ?>
								<?php endif; ?>

								<?php if ( $vm['tax'] && ! $vm['tax']['incl'] ) : ?>
									<div class="likadeo-summary-row">
										<span class="likadeo-dimmed"><?php echo esc_html( $vm['tax']['label'] ); ?></span>
										<span class="likadeo-bold"><?php echo wp_kses_post( $vm['tax']['html'] ); ?></span>
									</div>
								<?php endif; ?>

								<div class="likadeo-summary-row likadeo-final-total">
									<span><?php echo esc_html( self::i18n( 'total', $lang ) ); ?></span>
									<span class="likadeo-total-amount"><?php echo wp_kses_post( $vm['total_html'] ); ?></span>
								</div>

								<?php if ( $vm['tax'] && $vm['tax']['incl'] ) : ?>
									<div class="likadeo-summary-row likadeo-tax-note">
										<span><?php echo esc_html( $vm['tax']['label'] ); ?></span>
										<span><?php echo wp_kses_post( $vm['tax']['html'] ); ?></span>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $cfg['show_savings_banner'] ) && ! empty( $vm['savings'] ) && (float) $vm['savings'] > 0 ) : ?>
									<div class="wsp-cart-savings-pill">
										<?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( Cart_Smart_Engine::t( 'savings_badge', $lang ) ); ?>:</span>
										<strong><?php echo function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( (float) $vm['savings'] ) ) : esc_html( (string) $vm['savings'] ); ?></strong>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $cfg['show_est_delivery'] ) && ! empty( $vm['est_delivery'] ) ) : ?>
									<div class="wsp-est-delivery-pill">
										<?php echo self::icon( 'calendar' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( Cart_Smart_Engine::t( 'est_delivery_label', $lang ) ); ?>:</span>
										<strong><?php echo esc_html( (string) $vm['est_delivery'] ); ?></strong>
									</div>
								<?php endif; ?>

								<?php if ( ! empty( $cfg['show_shipping_estimator'] ) && ! empty( $vm['needs_shipping'] ) ) : ?>
									<?php
									$countries_obj = ( function_exists( 'WC' ) && WC()->countries ) ? WC()->countries : null;
									$allowed_ct    = $countries_obj ? $countries_obj->get_shipping_countries() : array();
									$cur_ct        = ( WC()->customer && method_exists( WC()->customer, 'get_shipping_country' ) ) ? WC()->customer->get_shipping_country() : '';
									$cur_zip       = ( WC()->customer && method_exists( WC()->customer, 'get_shipping_postcode' ) ) ? WC()->customer->get_shipping_postcode() : '';
									?>
									<div class="wsp-ship-estimator">
										<button type="button" class="wsp-ship-est-toggle" aria-expanded="false">
											<?php echo self::icon( 'truck' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
											<span><?php echo esc_html( Cart_Smart_Engine::t( 'ship_estimator_toggle', $lang ) ); ?></span>
										</button>
										<div class="wsp-ship-est-drawer" hidden>
											<?php if ( ! empty( $allowed_ct ) ) : ?>
												<select class="wsp-est-country">
													<?php foreach ( $allowed_ct as $cc => $cname ) : ?>
														<option value="<?php echo esc_attr( (string) $cc ); ?>" <?php selected( $cur_ct, $cc ); ?>><?php echo esc_html( (string) $cname ); ?></option>
													<?php endforeach; ?>
												</select>
											<?php endif; ?>
											<div class="wsp-est-zip-row">
												<input type="text" class="wsp-est-postcode" value="<?php echo esc_attr( (string) $cur_zip ); ?>" placeholder="<?php echo esc_attr( Cart_Smart_Engine::t( 'ship_postcode_ph', $lang ) ); ?>" />
												<button type="button" class="wsp-est-calc-btn"><?php echo esc_html( Cart_Smart_Engine::t( 'ship_calc_btn', $lang ) ); ?></button>
											</div>
										</div>
									</div>
								<?php endif; ?>
							</div>

							<?php
							$booster_item = ( ! empty( $cfg['show_summary_booster'] ) && ! empty( $vm['smart_pairings']['booster'] ) ) ? $vm['smart_pairings']['booster'] : null;
							if ( $booster_item && 'inside_summary' !== $p_place ) :
								$b_is_var  = ! empty( $booster_item['is_variable'] ) && ! empty( $booster_item['variants'] );
								$b_first_v = $b_is_var ? $booster_item['variants'][0] : null;
								$b_price   = ( $b_is_var && ! empty( $b_first_v['price_html'] ) ) ? $b_first_v['price_html'] : $booster_item['price_html'];
								$b_hint    = ( 'free_shipping' === ( $booster_item['gap_type'] ?? 'free_shipping' ) )
									? Cart_Smart_Engine::t( 'booster_hint_ship', $lang )
									: Cart_Smart_Engine::t( 'booster_hint_reward', $lang );
								?>
								<div class="wsp-summary-booster">
									<div class="wsp-sb-head">
										<?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( $b_hint ); ?></span>
									</div>
									<div class="wsp-sb-row">
										<a class="wsp-sb-thumb" href="<?php echo esc_url( $booster_item['link'] ); ?>"><?php echo $booster_item['image']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></a>
										<div class="wsp-sb-meta">
											<a class="wsp-sb-name" href="<?php echo esc_url( $booster_item['link'] ); ?>"><?php echo esc_html( $booster_item['name'] ); ?></a>
											<span class="wsp-sb-price"><?php echo wp_kses_post( $b_price ); ?></span>
										</div>
										<?php if ( ! $b_is_var && ! empty( $booster_item['ajax_add'] ) ) : ?>
											<button type="button" class="wsp-sp-add-btn wsp-sb-btn" data-product="<?php echo esc_attr( (string) $booster_item['id'] ); ?>" data-slot="-1">
												<?php echo esc_html( Cart_Smart_Engine::t( 'add_instant', $lang ) ); ?>
											</button>
										<?php elseif ( $b_is_var && $b_first_v ) : ?>
											<button type="button" class="wsp-sp-add-btn wsp-sb-btn" data-product="<?php echo esc_attr( (string) $booster_item['id'] ); ?>" data-variation="<?php echo esc_attr( (string) $b_first_v['id'] ); ?>" data-attrs="<?php echo esc_attr( (string) wp_json_encode( $b_first_v['attrs'] ?? array() ) ); ?>" data-slot="-1">
												<?php echo esc_html( Cart_Smart_Engine::t( 'add_instant', $lang ) ); ?>
											</button>
										<?php endif; ?>
									</div>
								</div>
							<?php endif; ?>

							<?php if ( ! empty( $cfg['show_cross_sells'] ) && in_array( $p_place, array( 'inside_summary', 'both' ), true ) && ! empty( $vm['smart_pairings'] ) ) : ?>
								<?php self::render_smart_pairings_section( $vm['smart_pairings'], $lang, $cfg, array_merge( $sp_state, array( 'context' => 'summary' ) ) ); ?>
							<?php endif; ?>

							<?php if ( '' !== $loyalty_notice_html ) : ?>
								<?php echo $loyalty_notice_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php endif; ?>

							<a href="<?php echo esc_url( $demo ? '#' : $vm['checkout_url'] ); ?>" class="likadeo-cta-checkout">
								<?php echo self::icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span><?php echo esc_html( $confirm_cta_lbl ); ?></span>
							</a>

							<?php if ( ! empty( $cfg['show_payment_icons'] ) && ! empty( $cfg['payment_methods'] ) ) : ?>
								<?php self::render_payment_badges( (array) $cfg['payment_methods'] ); ?>
							<?php endif; ?>

							<?php if ( ! empty( $cfg['show_trust'] ) && ! empty( $cfg['badges'] ) ) : ?>
								<div class="likadeo-trust-signals">
									<?php
									$badge_icons = array( '1' => 'shield', '2' => 'truck', '3' => 'return', '4' => 'lock' );
									foreach ( $cfg['badges'] as $b ) :
										if ( ! isset( $badge_icons[ $b ] ) ) {
											continue;
										}
										?>
										<div class="likadeo-trust-unit">
											<div class="likadeo-trust-ico"><?php echo self::icon( $badge_icons[ $b ] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
											<div class="likadeo-trust-meta">
												<strong><?php echo esc_html( self::i18n( 'badge_' . $b . '_title', $lang ) ); ?></strong>
												<span><?php echo esc_html( self::i18n( 'badge_' . $b . '_sub', $lang ) ); ?></span>
											</div>
										</div>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					</div>
					<?php endif; ?>
				</div>

				<?php if ( ! empty( $cfg['show_mobile_bar'] ) ) : ?>
					<div class="likadeo-mobile-bar">
						<div class="likadeo-mobile-total">
							<span><?php echo esc_html( self::i18n( 'total', $lang ) ); ?></span>
							<strong><?php echo wp_kses_post( $vm['total_html'] ); ?></strong>
						</div>
						<?php if ( $is_multistep ) : ?>
							<button type="button"
									class="likadeo-cta-checkout likadeo-cta-mobile wsp-summary-step-next"
									<?php echo $is_last_step ? 'hidden' : ''; ?>>
								<span><?php echo esc_html( Cart_Smart_Engine::t( 'step_next', $lang ) ); ?></span>
								<?php echo self::icon( 'arrow-right' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
							<a href="<?php echo esc_url( $demo ? '#' : $vm['checkout_url'] ); ?>"
							   class="likadeo-cta-checkout likadeo-cta-mobile wsp-summary-pay-cta"
							   data-confirm-gate="1"
							   <?php echo $is_last_step ? '' : 'hidden'; ?>>
								<?php echo self::icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span><?php echo esc_html( $confirm_cta_lbl ); ?></span>
							</a>
						<?php else : ?>
							<a href="<?php echo esc_url( $demo ? '#' : $vm['checkout_url'] ); ?>" class="likadeo-cta-checkout likadeo-cta-mobile">
								<?php echo self::icon( 'lock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								<span><?php echo esc_html( $confirm_cta_lbl ); ?></span>
							</a>
						<?php endif; ?>
					</div>
				<?php endif; ?>

			<?php endif; ?>

			<?php if ( $enable_qv ) : ?>
				<div class="wsp-qv-overlay"
					 id="wsp-qv-modal"
					 role="dialog"
					 aria-modal="true"
					 aria-hidden="true"
					 data-view-lbl="<?php echo esc_attr( Cart_Smart_Engine::t( 'qv_view_full', $lang ) ); ?>"
					 hidden>
					<div class="wsp-qv-backdrop"></div>
					<div class="wsp-qv-dialog">
						<button type="button" class="wsp-qv-close" aria-label="<?php echo esc_attr( self::i18n( 'close', $lang ) ); ?>">
							<?php echo self::icon( 'x' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</button>
						<div class="wsp-qv-body">
							<div class="wsp-qv-loading">
								<span class="wsp-qv-spinner"></span>
							</div>
							<div class="wsp-qv-content" hidden></div>
						</div>
					</div>
				</div>
			<?php endif; ?>

		</div>
		<?php
	}

	/**
	 * wc-ajax endpoint: return fresh nonce when page cache expires nonce.
	 */
	public static function ajax_fresh_nonce(): void {
		nocache_headers();
		wp_send_json_success( array( 'nonce' => wp_create_nonce( 'likadeo_cart_nonce' ) ) );
	}

	/**
	 * wc-ajax endpoint: handle cart mutations & re-render markup.
	 */
	public static function handle_cart_ajax(): void {
		nocache_headers();

		if ( ! self::ensure_cart() ) {
			wp_send_json_error( array( 'code' => 'no_cart' ), 500 );
		}
		if ( ! check_ajax_referer( 'likadeo_cart_nonce', 'security', false ) ) {
			wp_send_json_error( array( 'code' => 'bad_nonce' ), 403 );
		}

		$cart          = WC()->cart;
		$type          = isset( $_POST['cart_action'] ) ? sanitize_key( wp_unslash( $_POST['cart_action'] ) ) : '';
		$lang          = self::sanitize_lang( isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '' );
		$cfg           = self::unpack_cfg(
			isset( $_POST['cfg'] ) ? sanitize_text_field( wp_unslash( $_POST['cfg'] ) ) : '',
			isset( $_POST['sig'] ) ? sanitize_text_field( wp_unslash( $_POST['sig'] ) ) : ''
		);
		$key           = isset( $_POST['cart_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_key'] ) ) : '';
		$pairing_tab   = isset( $_POST['pairing_tab'] ) ? sanitize_key( wp_unslash( $_POST['pairing_tab'] ) ) : 'all';
		$pairing_off   = isset( $_POST['pairing_offset'] ) ? max( 0, absint( $_POST['pairing_offset'] ) ) : 0;
		$replaced_slot = isset( $_POST['slot'] ) ? (int) $_POST['slot'] : -1;
		$active_step   = isset( $_POST['active_step'] ) ? max( 1, min( 6, absint( $_POST['active_step'] ) ) ) : 1;
		$max_step      = isset( $_POST['max_step'] ) ? max( $active_step, min( 6, absint( $_POST['max_step'] ) ) ) : $active_step;
		$extra         = array(
			'pairing_tab'    => $pairing_tab,
			'pairing_offset' => $pairing_off,
			'active_step'    => $active_step,
			'max_step'       => $max_step,
		);
		self::active_cfg( $cfg );

		// Lightweight Smart Pairing strip-only updates (no full cart re-render / zero scroll jump).
		if ( in_array( $type, array( 'dismiss_smart_pair', 'filter_smart_pairs', 'page_smart_pairs', 'reset_dismissed_pairs' ), true ) ) {
			if ( 'dismiss_smart_pair' === $type ) {
				$dpid = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
				if ( $dpid > 0 && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
					Cart_Smart_Engine::add_dismissed_id( $dpid );
				}
				$extra['replaced_slot'] = $replaced_slot;
			} elseif ( 'reset_dismissed_pairs' === $type && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
				Cart_Smart_Engine::clear_dismissed_ids();
				$pairing_off = 0;
			}

			$context   = isset( $_POST['context'] ) && 'summary' === $_POST['context'] ? 'summary' : 'main';
			$ship_info = self::free_shipping_info();
			$cart_amt  = self::free_shipping_cart_amount( $ship_info['ignore_discounts'] );
			$ms_ctx    = ( ! empty( $cfg['enable_milestones'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) )
				? Cart_Smart_Engine::evaluate_milestones( $cart_amt, $ship_info, $lang, false, $cfg )
				: array();
			$sp_data   = class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' )
				? Cart_Smart_Engine::get_smart_pairings( $lang, $cfg, $pairing_tab, $ms_ctx )
				: array();

			ob_start();
			self::render_smart_pairings_section(
				$sp_data,
				$lang,
				$cfg,
				array(
					'offset'        => $pairing_off,
					'replaced_slot' => $extra['replaced_slot'] ?? -1,
					'demo'          => false,
					'context'       => $context,
				)
			);
			wp_send_json_success(
				array(
					'strip_only' => true,
					'strip_html' => (string) ob_get_clean(),
					'total_pool' => (int) ( $sp_data['total_pool'] ?? 0 ),
				)
			);
		}

		// Quick-View Product Payload (full product gallery, showcase swatches, variation galleries, specs, stock, ratings, milestone hint).
		if ( 'quick_view_product' === $type ) {
			ob_start();
			$pid         = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
			$is_demo_req = ! empty( $_POST['demo'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['demo'] ) );
			if ( $is_demo_req && $pid >= 9001 && $pid <= 9010 ) {
				$payload = self::demo_quick_view_payload( $pid, $lang, $cfg );
				if ( ob_get_level() > 0 ) {
					ob_clean();
				}
				wp_send_json_success( $payload );
			}
			$qv_cart_key = isset( $_POST['cart_key'] ) ? sanitize_text_field( wp_unslash( $_POST['cart_key'] ) ) : '';
			$qv_cur_vid  = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
			if ( $qv_cur_vid <= 0 && '' !== $qv_cart_key ) {
				$qv_cart_item = $cart->get_cart_item( $qv_cart_key );
				if ( is_array( $qv_cart_item ) ) {
					$qv_cur_vid = absint( $qv_cart_item['variation_id'] ?? 0 );
				}
			}
			$ship_info = self::free_shipping_info();
			$cart_amt  = self::free_shipping_cart_amount( $ship_info['ignore_discounts'] );
			$ms_ctx    = ( ! empty( $cfg['enable_milestones'] ) && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) )
				? Cart_Smart_Engine::evaluate_milestones( $cart_amt, $ship_info, $lang, false, $cfg )
				: array();
			$payload   = class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' )
				? Cart_Smart_Engine::get_quick_view_payload( $pid, $lang, $cfg, $qv_cart_key, $qv_cur_vid, false )
				: array();
			if ( empty( $payload ) || empty( $payload['ok'] ) ) {
				if ( ob_get_level() > 0 ) {
					ob_clean();
				}
				wp_send_json_error( array( 'code' => 'not_found' ), 404 );
			}
			if ( ! empty( $ms_ctx['next'] ) && ! empty( $ms_ctx['next']['remaining'] ) ) {
				$rem_fmt = function_exists( 'wc_price' ) ? html_entity_decode( wp_strip_all_tags( (string) wc_price( (float) $ms_ctx['next']['remaining'] ) ), ENT_QUOTES, 'UTF-8' ) : (string) $ms_ctx['next']['remaining'];
				$payload['milestone_hint'] = str_replace(
					array( '{remaining}', '{label}' ),
					array( $rem_fmt, (string) ( $ms_ctx['next']['label'] ?? '' ) ),
					Cart_Smart_Engine::t( 'milestone_away', $lang )
				);
			} else {
				$payload['milestone_hint'] = '';
			}
			$payload['ui'] = array(
				'show_gallery'     => ! empty( $cfg['qv_show_gallery'] ),
				'show_rating'      => ! empty( $cfg['qv_show_rating'] ),
				'show_sku'         => ! empty( $cfg['qv_show_sku'] ),
				'show_stock'       => ! empty( $cfg['qv_show_stock'] ),
				'show_short_desc'  => ! empty( $cfg['qv_show_short_desc'] ),
				'show_specs'       => ! empty( $cfg['qv_show_specs'] ),
				'show_full_link'   => ! empty( $cfg['qv_show_full_link'] ),
				'show_loyalty_pts' => ! empty( $cfg['qv_show_loyalty'] ) && ! empty( $cfg['show_item_loyalty_pts'] ),
				'labels'           => array(
					'sku'             => self::i18n( 'sku', $lang ),
					'add'             => Cart_Smart_Engine::t( 'add_instant', $lang ),
					'update_bag'      => Cart_Smart_Engine::t( 'qv_update_bag', $lang ),
					'view_full'       => Cart_Smart_Engine::t( 'qv_view_full', $lang ),
					'specs'           => Cart_Smart_Engine::t( 'qv_specs_heading', $lang ),
					'desc'            => Cart_Smart_Engine::t( 'qv_desc_heading', $lang ),
					'reviews'         => Cart_Smart_Engine::t( 'qv_reviews_lbl', $lang ),
					'in_stock'        => Cart_Smart_Engine::t( 'qv_in_stock', $lang ),
					'out_of_stock'    => Cart_Smart_Engine::t( 'qv_out_of_stock', $lang ),
					'variant_oos'     => Cart_Smart_Engine::t( 'qv_variant_oos', $lang ),
					'select_hint'     => Cart_Smart_Engine::t( 'qv_select_hint', $lang ),
					'pts_earn'        => Cart_Smart_Engine::t( 'qv_earn_pts', $lang ),
					'pts_short'       => Cart_Smart_Engine::t( 'pts_short', $lang ),
					'choose_var'      => Cart_Smart_Engine::t( 'qv_choose_variant', $lang ),
				),
			);
			if ( ob_get_level() > 0 ) {
				ob_clean();
			}
			wp_send_json_success( $payload );
		}

		// Lightweight Order Note save in WC session (no page jump).
		if ( 'set_order_note' === $type ) {
			$note = isset( $_POST['order_note'] ) ? sanitize_textarea_field( wp_unslash( $_POST['order_note'] ) ) : '';
			if ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
				Cart_Smart_Engine::set_order_note_session( $note );
			}
			wp_send_json_success( array( 'note_saved' => true ) );
		}

		// Explicit Pre-Checkout Confirmation status persisted to WC session for Checkout & Order Meta.
		if ( 'confirm_checkout_ready' === $type ) {
			$confirmed = ! empty( $_POST['confirmed'] ) && '1' === sanitize_text_field( wp_unslash( $_POST['confirmed'] ) );
			if ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
				Cart_Smart_Engine::set_cart_confirmed_session( $confirmed );
			}
			wp_send_json_success(
				array(
					'confirmed'    => $confirmed,
					'checkout_url' => wc_get_checkout_url(),
				)
			);
		}

		// Any cart contents/shipping/coupon/gift mutation resets final confirmation until user re-reviews.
		if ( in_array( $type, array( 'update_qty', 'remove_item', 'restore_item', 'clear_cart', 'apply_coupon', 'remove_coupon', 'set_shipping', 'add_cross_sell', 'add_smart_pair', 'switch_cart_variant', 'save_for_later', 'move_saved_to_bag', 'estimate_shipping', 'set_cart_gift_wrap', 'remove_cart_gift_wrap' ), true ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
				Cart_Smart_Engine::set_cart_confirmed_session( false );
			}
		}

		switch ( $type ) {
			case 'update_qty':
				$item = $key ? $cart->get_cart_item( $key ) : null;
				if ( $item ) {
					$qty = isset( $_POST['qty'] ) ? wc_stock_amount( wp_unslash( $_POST['qty'] ) ) : 1;
					if ( $qty <= 0 ) {
						$extra = array_merge( $extra, self::remove_item( $cart, $key, $item ) );
					} else {
						$product = $item['data'];
						if ( $product->is_sold_individually() ) {
							$qty = 1;
						}
						$max = $product->get_max_purchase_quantity();
						if ( $max > 0 && $qty > $max ) {
							$qty = $max;
							wc_add_notice( sprintf( self::i18n( 'max_qty', $lang ), $max ), 'error' );
						}
						$cart->set_quantity( $key, $qty, true );
					}
				}
				break;

			case 'remove_item':
				$item = $key ? $cart->get_cart_item( $key ) : null;
				if ( $item ) {
					$extra = array_merge( $extra, self::remove_item( $cart, $key, $item ) );
				}
				break;

			case 'restore_item':
				if ( $key && isset( $cart->get_removed_cart_contents()[ $key ] ) ) {
					$cart->restore_cart_item( $key );
				}
				break;

			case 'clear_cart':
				$cart->empty_cart();
				if ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
					Cart_Smart_Engine::clear_dismissed_ids();
				}
				break;

			case 'apply_coupon':
				$code = isset( $_POST['coupon_code'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) ) : '';
				if ( '' !== $code ) {
					$coupon_obj = class_exists( '\WC_Coupon' ) ? new \WC_Coupon( $code ) : null;
					$min_amt    = ( $coupon_obj && $coupon_obj->get_id() > 0 ) ? (float) $coupon_obj->get_minimum_amount() : 0.0;
					$sub_disp   = (float) $cart->get_displayed_subtotal();

					// Snapshot existing error count so we can surface exact inline coupon feedback right below the coupon box.
					$prev_errs = function_exists( 'wc_get_notices' ) ? (array) wc_get_notices( 'error' ) : array();
					$applied   = $cart->apply_coupon( $code );
					$cart->calculate_totals();
					$after_errs = function_exists( 'wc_get_notices' ) ? (array) wc_get_notices( 'error' ) : array();
					$new_errs   = array_slice( $after_errs, count( $prev_errs ) );

					if ( $applied ) {
						$disc_amt  = (float) $cart->get_coupon_discount_amount( $code, $cart->display_cart_ex_tax );
						$free_ship = ( $coupon_obj && $coupon_obj->get_free_shipping() );
						if ( $disc_amt <= 0 && ! $free_ship ) {
							// Prevent deceptive zero-discount coupon activation; remove and explain clearly.
							$cart->remove_coupon( $code );
							$cart->calculate_totals();
							$reason_msg = '';
							if ( $min_amt > $sub_disp && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) && function_exists( 'wc_price' ) ) {
								$rem_html   = Plugin::clean_price_text( (string) wc_price( max( 0.0, $min_amt - $sub_disp ) ) );
								$min_html   = Plugin::clean_price_text( (string) wc_price( $min_amt ) );
								$reason_msg = str_replace(
									array( '{code}', '{remaining}', '{min}' ),
									array( strtoupper( $code ), $rem_html, $min_html ),
									Cart_Smart_Engine::t( 'coupon_min_err', $lang )
								);
							} elseif ( class_exists( '\WC_Discounts' ) && $coupon_obj ) {
								$d_chk = new \WC_Discounts( $cart );
								$v_res = $d_chk->is_coupon_valid( $coupon_obj );
								if ( is_wp_error( $v_res ) ) {
									$reason_msg = trim( wp_strip_all_tags( (string) $v_res->get_error_message() ) );
								}
							}
							if ( '' === $reason_msg && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
								$reason_msg = str_replace( '{code}', strtoupper( $code ), Cart_Smart_Engine::t( 'coupon_zero_err', $lang ) );
							}
							if ( function_exists( 'wc_clear_notices' ) ) {
								wc_clear_notices();
							}
							$extra['coupon_feedback'] = array(
								'type' => 'warn',
								'text' => $reason_msg,
							);
						} else {
							$disc_txt = ( $disc_amt > 0 && function_exists( 'wc_price' ) )
								? Plugin::clean_price_text( (string) wc_price( $disc_amt ) )
								: self::i18n( 'shipping_free', $lang );
							if ( function_exists( 'wc_clear_notices' ) ) {
								wc_clear_notices();
							}
							$ok_msg = class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' )
								? str_replace( array( '{code}', '{discount}' ), array( strtoupper( $code ), $disc_txt ), Cart_Smart_Engine::t( 'coupon_applied_msg', $lang ) )
								: ( strtoupper( $code ) . ' (' . $disc_txt . ')' );
							$extra['coupon_feedback'] = array(
								'type' => 'success',
								'text' => $ok_msg,
							);
						}
					} else {
						$err_text = '';
						if ( $min_amt > 0 && $sub_disp < $min_amt && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) && function_exists( 'wc_price' ) ) {
							$rem_html = Plugin::clean_price_text( (string) wc_price( max( 0.0, $min_amt - $sub_disp ) ) );
							$min_html = Plugin::clean_price_text( (string) wc_price( $min_amt ) );
							$err_text = str_replace(
								array( '{code}', '{remaining}', '{min}' ),
								array( strtoupper( $code ), $rem_html, $min_html ),
								Cart_Smart_Engine::t( 'coupon_min_err', $lang )
							);
						}
						if ( '' === $err_text && ! empty( $new_errs ) ) {
							$first = reset( $new_errs );
							$raw   = is_array( $first ) ? (string) ( $first['notice'] ?? '' ) : (string) $first;
							$err_text = trim( wp_strip_all_tags( html_entity_decode( $raw, ENT_QUOTES, 'UTF-8' ) ) );
						}
						if ( '' === $err_text && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
							$err_text = str_replace( '{code}', strtoupper( $code ), Cart_Smart_Engine::t( 'coupon_zero_err', $lang ) );
						}
						if ( function_exists( 'wc_clear_notices' ) ) {
							wc_clear_notices();
						}
						$extra['coupon_feedback'] = array(
							'type' => 'error',
							'text' => $err_text,
						);
					}
				}
				break;

			case 'remove_coupon':
				$code = isset( $_POST['coupon_code'] ) ? wc_format_coupon_code( sanitize_text_field( wp_unslash( $_POST['coupon_code'] ) ) ) : '';
				if ( '' !== $code && $cart->has_discount( $code ) ) {
					$cart->remove_coupon( $code );
				}
				break;

			case 'set_shipping':
				$pkg      = isset( $_POST['pkg'] ) ? absint( $_POST['pkg'] ) : 0;
				$method   = isset( $_POST['method'] ) ? wc_clean( wp_unslash( $_POST['method'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$packages = WC()->shipping()->get_packages();
				if ( $method && isset( $packages[ $pkg ]['rates'][ $method ] ) && WC()->session ) {
					$chosen         = (array) WC()->session->get( 'chosen_shipping_methods', array() );
					$chosen[ $pkg ] = $method;
					WC()->session->set( 'chosen_shipping_methods', $chosen );
				}
				break;

			case 'add_cross_sell':
			case 'add_smart_pair':
				$pid     = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
				$vid     = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
				$qty     = isset( $_POST['qty'] ) ? max( 1, absint( $_POST['qty'] ) ) : 1;
				$raw_at  = isset( $_POST['variation_attrs'] ) ? sanitize_text_field( wp_unslash( $_POST['variation_attrs'] ) ) : '';
				$attrs   = array();
				if ( '' !== $raw_at ) {
					$decoded = json_decode( $raw_at, true );
					if ( is_array( $decoded ) ) {
						foreach ( $decoded as $ak => $av ) {
							$attrs[ sanitize_text_field( (string) $ak ) ] = sanitize_text_field( (string) $av );
						}
					}
				}
				$product = $pid ? wc_get_product( $pid ) : false;
				if ( $product && $product->is_purchasable() ) {
					if ( $product->is_type( 'variable' ) && $vid > 0 ) {
						$vp = wc_get_product( $vid );
						if ( $vp && $vp->is_purchasable() && $vp->is_in_stock() ) {
							if ( method_exists( $vp, 'get_variation_attributes' ) ) {
								$vp_attrs = (array) $vp->get_variation_attributes();
								foreach ( $vp_attrs as $vk => $vv ) {
									if ( '' !== (string) $vv ) {
										$attrs[ $vk ] = (string) $vv;
									}
								}
							}
							$cart->add_to_cart( $pid, $qty, $vid, $attrs );
							$extra['replaced_slot'] = $replaced_slot;
						}
					} elseif ( $product->is_type( 'simple' ) && $product->is_in_stock() ) {
						$cart->add_to_cart( $pid, $qty );
						$extra['replaced_slot'] = $replaced_slot;
					}
				}
				break;

			case 'switch_cart_variant':
				$old_item = $key ? $cart->get_cart_item( $key ) : null;
				$pid      = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : (int) ( $old_item['product_id'] ?? 0 );
				$vid      = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
				$qty      = isset( $_POST['qty'] ) ? max( 1, absint( $_POST['qty'] ) ) : (int) ( $old_item['quantity'] ?? 1 );
				$raw_at   = isset( $_POST['variation_attrs'] ) ? sanitize_text_field( wp_unslash( $_POST['variation_attrs'] ) ) : '';
				$attrs    = array();
				if ( '' !== $raw_at ) {
					$decoded = json_decode( $raw_at, true );
					if ( is_array( $decoded ) ) {
						foreach ( $decoded as $ak => $av ) {
							$attrs[ sanitize_text_field( (string) $ak ) ] = sanitize_text_field( (string) $av );
						}
					}
				}
				if ( $old_item && $pid > 0 ) {
					$product = wc_get_product( $pid );
					$old_vid = absint( $old_item['variation_id'] ?? 0 );
					if ( $product && $product->is_type( 'variable' ) && $vid > 0 && $vid !== $old_vid ) {
						$vp = wc_get_product( $vid );
						if ( $vp && $vp->is_purchasable() && $vp->is_in_stock() ) {
							if ( method_exists( $vp, 'get_variation_attributes' ) ) {
								$vp_attrs = (array) $vp->get_variation_attributes();
								foreach ( $vp_attrs as $vk => $vv ) {
									if ( '' !== (string) $vv ) {
										$attrs[ $vk ] = (string) $vv;
									}
								}
							}
							$cart->remove_cart_item( $key );
							$cart->add_to_cart( $pid, $qty, $vid, $attrs );
						}
					} elseif ( $product && $qty !== (int) $old_item['quantity'] ) {
						$cart->set_quantity( $key, $qty, true );
					}
				}
				break;

			case 'save_for_later':
				if ( $key && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
					Cart_Smart_Engine::save_item_for_later( $key );
				}
				break;

			case 'move_saved_to_bag':
				$saved_id = isset( $_POST['saved_id'] ) ? sanitize_key( wp_unslash( $_POST['saved_id'] ) ) : '';
				if ( '' !== $saved_id && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
					$entry = Cart_Smart_Engine::pop_saved_item( $saved_id, true );
					if ( ! empty( $entry ) ) {
						$cart->add_to_cart(
							(int) $entry['product_id'],
							max( 1, (int) ( $entry['qty'] ?? 1 ) ),
							(int) ( $entry['variation_id'] ?? 0 ),
							is_array( $entry['variation'] ?? null ) ? $entry['variation'] : array()
						);
					}
				}
				break;

			case 'remove_saved_item':
				$saved_id = isset( $_POST['saved_id'] ) ? sanitize_key( wp_unslash( $_POST['saved_id'] ) ) : '';
				if ( '' !== $saved_id && class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
					Cart_Smart_Engine::pop_saved_item( $saved_id, true );
				}
				break;

			case 'estimate_shipping':
				$country  = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
				$postcode = isset( $_POST['postcode'] ) ? sanitize_text_field( wp_unslash( $_POST['postcode'] ) ) : '';
				if ( WC()->customer ) {
					if ( '' !== $country ) {
						WC()->customer->set_shipping_country( $country );
						WC()->customer->set_billing_country( $country );
					}
					WC()->customer->set_shipping_postcode( $postcode );
					WC()->customer->set_calculated_shipping( true );
					WC()->customer->save();
				}
				WC()->shipping()->reset_shipping();
				$cart->calculate_shipping();
				$cart->calculate_totals();
				break;

			case 'set_cart_gift_wrap':
				$box_id  = isset( $_POST['box_id'] ) ? sanitize_text_field( wp_unslash( $_POST['box_id'] ) ) : '';
				$card_id = isset( $_POST['card_id'] ) ? sanitize_text_field( wp_unslash( $_POST['card_id'] ) ) : '';
				$g_msg   = isset( $_POST['gift_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['gift_message'] ) ) : '';
				if ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
					Cart_Smart_Engine::set_cart_gift_wrap_session( $box_id, $card_id, $g_msg );
				}
				break;

			case 'remove_cart_gift_wrap':
				if ( class_exists( __NAMESPACE__ . '\\Cart_Smart_Engine' ) ) {
					Cart_Smart_Engine::clear_cart_gift_wrap_session();
				}
				break;

			case 'refresh':
				break;
		}

		$cart->maybe_set_cart_cookies();

		ob_start();
		self::render_cart_markup( $cfg, $lang, $extra );
		$html = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'html'       => $html,
				'cart_count' => $cart->get_cart_contents_count(),
				'is_empty'   => $cart->is_empty(),
			)
		);
	}

	/**
	 * Build demo Quick-View payload strictly for explicit Elementor editor demo previews.
	 *
	 * @return array<string, mixed>
	 */
	private static function demo_quick_view_payload( int $pid, string $lang, array $cfg ): array {
		$thumb_url = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_single' ) : '';
		$is_var    = ( 9003 === $pid );
		$title_map = array(
			9001 => 'de' === $lang ? 'Passende Creolen 750 Gold' : ( 'fr' === $lang ? 'Créoles assorties or 750' : ( 'fa' === $lang ? 'گوشواره حلقه ست طلای ۱۸ عیار' : 'Matching Heritage Gold Hoops' ) ),
			9002 => 'de' === $lang ? 'Schmuck-Pflegetuch & Etui' : ( 'fr' === $lang ? 'Coffret entretien & chamoisine' : ( 'fa' === $lang ? 'کیف نگهداری و پولیش جواهر' : 'Atelier Care Kit & Suede Pouch' ) ),
			9003 => 'de' === $lang ? 'Filigrane Halskette Eleni' : ( 'fr' === $lang ? 'Collier fin Eleni' : ( 'fa' === $lang ? 'گردنبند ظریف کلکسیون النی' : 'Eleni Fine Layering Necklace' ) ),
		);
		$demo_vars = $is_var ? array(
			array( 'id' => 9101, 'label' => '18K Gold · 42 cm', 'price_html' => function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( 240 ) ) : '$240', 'in_stock' => true, 'stock_label' => Cart_Smart_Engine::t( 'qv_in_stock', $lang ), 'max_qty' => 5, 'sku' => 'WSP-9003-G42', 'attrs' => array( 'attribute_pa_color' => 'gold', 'attribute_pa_size' => '42cm' ), 'image' => $thumb_url ),
			array( 'id' => 9102, 'label' => 'Rose Gold · 45 cm', 'price_html' => function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( 255 ) ) : '$255', 'in_stock' => true, 'stock_label' => Cart_Smart_Engine::t( 'qv_in_stock', $lang ), 'max_qty' => 3, 'sku' => 'WSP-9003-RG45', 'attrs' => array( 'attribute_pa_color' => 'rosegold', 'attribute_pa_size' => '45cm' ), 'image' => $thumb_url ),
		) : array();
		$demo_sw_groups = $is_var ? array(
			array(
				'key'     => 'attribute_pa_color',
				'label'   => 'fr' === $lang ? 'Finition' : ( 'de' === $lang ? 'Legierung' : ( 'fa' === $lang ? 'رنگ' : 'Finish' ) ),
				'mode'    => 'color',
				'is_size' => false,
				'items'   => array(
					array( 'raw' => 'gold', 'slug' => 'gold', 'name' => '18K Gold', 'mode' => 'color', 'img' => '', 'color' => '#d4af37', 'preview' => $thumb_url, 'oos' => false ),
					array( 'raw' => 'rosegold', 'slug' => 'rosegold', 'name' => 'Rose Gold', 'mode' => 'color', 'img' => '', 'color' => '#d99b84', 'preview' => $thumb_url, 'oos' => false ),
				),
			),
			array(
				'key'     => 'attribute_pa_size',
				'label'   => 'fr' === $lang ? 'Longueur' : ( 'de' === $lang ? 'Länge' : ( 'fa' === $lang ? 'سایز' : 'Length' ) ),
				'mode'    => 'label',
				'is_size' => true,
				'items'   => array(
					array( 'raw' => '42cm', 'slug' => '42cm', 'name' => '42 cm', 'mode' => 'label', 'img' => '', 'color' => '', 'preview' => '', 'oos' => false ),
					array( 'raw' => '45cm', 'slug' => '45cm', 'name' => '45 cm', 'mode' => 'label', 'img' => '', 'color' => '', 'preview' => '', 'oos' => false ),
				),
			),
		) : array();
		$demo_matrix = $is_var ? array(
			'k' => array( 'attribute_pa_color', 'attribute_pa_size' ),
			'v' => array(
				array( 9101, 'gold', '42cm', 1, 5 ),
				array( 9102, 'rosegold', '45cm', 1, 3 ),
			),
			's' => 1,
		) : null;

		return array(
			'ok'                  => true,
			'id'                  => $pid,
			'name'                => $title_map[ $pid ] ?? ( 'fa' === $lang ? 'قطعه لوکس آتلیه' : 'Signature Atelier Piece' ),
			'link'                => '#',
			'permalink'           => '#',
			'sku'                 => 'WSP-' . $pid,
			'categories'          => array( 'fa' === $lang ? 'کلکسیون اختصاصی' : 'Fine Atelier' ),
			'gallery'             => $thumb_url ? array(
				array( 'id' => 1, 'url' => $thumb_url, 'large' => $thumb_url, 'thumb' => $thumb_url, 'alt' => 'Preview' ),
			) : array(),
			'price_html'          => function_exists( 'wc_price' ) ? wp_kses_post( (string) wc_price( 9003 === $pid ? 240 : 185 ) ) : '$185',
			'price_num'           => ( 9003 === $pid ? 240.0 : 185.0 ),
			'on_sale'             => false,
			'discount_pct'        => 0,
			'rating_avg'          => 4.9,
			'review_count'        => 24,
			'in_stock'            => true,
			'stock_qty'           => 6,
			'stock_label'         => Cart_Smart_Engine::t( 'qv_in_stock', $lang ),
			'short_desc'          => 'fa' === $lang
				? 'طراحی دست‌ساز با پرداخت آینه‌ای، بسته‌بندی کادویی اختصاصی و ضمانت اصالت مادام‌العمر.'
				: 'Hand-finished signature edition crafted with precision tolerances and presented in archival gift packaging.',
			'specs'               => array(
				array( 'label' => 'fa' === $lang ? 'جنس' : 'Material', 'value' => '18K Solid Gold' ),
				array( 'label' => 'fa' === $lang ? 'وزن تقریبی' : 'Weight', 'value' => '4.8 g' ),
				array( 'label' => 'fa' === $lang ? 'گارانتی' : 'Warranty', 'value' => 'Lifetime Atelier Care' ),
			),
			'is_variable'         => $is_var,
			'variants'            => $demo_vars,
			'variations'          => $demo_vars,
			'swatch_groups'       => $demo_sw_groups,
			'var_matrix'          => $demo_matrix,
			'variation_galleries' => array(),
			'selected_attrs'      => $is_var ? array( 'attribute_pa_color' => 'gold', 'attribute_pa_size' => '42cm' ) : array(),
			'ajax_add'            => true,
			'earn_pts'            => ( 9003 === $pid ? 240 : 185 ),
			'milestone_hint'      => Cart_Smart_Engine::t( 'reason_shipping', $lang ),
			'ui'                  => array(
				'show_gallery'     => ! empty( $cfg['qv_show_gallery'] ),
				'show_rating'      => ! empty( $cfg['qv_show_rating'] ),
				'show_sku'         => ! empty( $cfg['qv_show_sku'] ),
				'show_stock'       => ! empty( $cfg['qv_show_stock'] ),
				'show_short_desc'  => ! empty( $cfg['qv_show_short_desc'] ),
				'show_specs'       => ! empty( $cfg['qv_show_specs'] ),
				'show_full_link'   => ! empty( $cfg['qv_show_full_link'] ),
				'show_loyalty_pts' => ! empty( $cfg['qv_show_loyalty'] ) && ! empty( $cfg['show_item_loyalty_pts'] ),
				'labels'           => array(
					'sku'          => self::i18n( 'sku', $lang ),
					'add'          => Cart_Smart_Engine::t( 'add_instant', $lang ),
					'update_bag'   => Cart_Smart_Engine::t( 'qv_update_bag', $lang ),
					'view_full'    => Cart_Smart_Engine::t( 'qv_view_full', $lang ),
					'specs'        => Cart_Smart_Engine::t( 'qv_specs_heading', $lang ),
					'desc'         => Cart_Smart_Engine::t( 'qv_desc_heading', $lang ),
					'reviews'      => Cart_Smart_Engine::t( 'qv_reviews_lbl', $lang ),
					'in_stock'     => Cart_Smart_Engine::t( 'qv_in_stock', $lang ),
					'out_of_stock' => Cart_Smart_Engine::t( 'qv_out_of_stock', $lang ),
					'variant_oos'  => Cart_Smart_Engine::t( 'qv_variant_oos', $lang ),
					'select_hint'  => Cart_Smart_Engine::t( 'qv_select_hint', $lang ),
					'pts_earn'     => Cart_Smart_Engine::t( 'qv_earn_pts', $lang ),
					'pts_short'    => Cart_Smart_Engine::t( 'pts_short', $lang ),
					'choose_var'   => Cart_Smart_Engine::t( 'qv_choose_variant', $lang ),
				),
			),
		);
	}

	/**
	 * Remove item helper returning undo notice payload.
	 *
	 * @param \WC_Cart             $cart Cart object.
	 * @param string               $key  Cart item key.
	 * @param array<string, mixed> $item Cart item array.
	 * @return array{undo: string, undo_name: string}
	 */
	private static function remove_item( \WC_Cart $cart, string $key, array $item ): array {
		$name = ! empty( $item['data'] ) ? wp_strip_all_tags( $item['data']->get_name() ) : '';
		$cart->remove_cart_item( $key );
		return array(
			'undo'      => $key,
			'undo_name' => $name,
		);
	}

	/**
	 * Print Luxury Cart CSS safely once inside `<head>` (prevents optimizer plugins from dropping `src=false` handles).
	 */
	public static function print_head_css_once(): void {
		if ( self::$head_css_printed || wp_style_is( 'likadeo-cart', 'done' ) ) {
			return;
		}
		self::$head_css_printed = true;
		echo '<style id="likadeo-cart-head-css">' . self::get_css() . '</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Register cart-specific style & script handles (loaded only when widget/shortcode renders).
	 */
	public static function register_assets(): void {
		if ( ! wp_style_is( 'likadeo-cart', 'registered' ) ) {
			wp_register_style( 'likadeo-cart', false, array(), WSP_VERSION );
			wp_add_inline_style( 'likadeo-cart', self::get_css() );
		}
		if ( ! self::$head_css_printed && ! wp_style_is( 'likadeo-cart', 'done' ) ) {
			if ( did_action( 'wp_head' ) ) {
				self::print_head_css_once();
			} else {
				add_action( 'wp_head', array( __CLASS__, 'print_head_css_once' ), 98 );
			}
		}

		if ( ! wp_script_is( 'likadeo-cart', 'registered' ) ) {
			wp_register_script( 'likadeo-cart', '', array( 'jquery' ), WSP_VERSION, true );

			$endpoint = class_exists( 'WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'likadeo_cart_action' ) : '';
			$nonce_ep = class_exists( 'WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'likadeo_cart_nonce' ) : '';
			wp_add_inline_script(
				'likadeo-cart',
				'window.likadeoCart = ' . wp_json_encode(
					array(
						'ajaxUrl'  => $endpoint,
						'nonceUrl' => $nonce_ep,
						'nonce'    => wp_create_nonce( 'likadeo_cart_nonce' ),
					)
				) . ';',
				'before'
			);
			wp_add_inline_script( 'likadeo-cart', self::get_js() );
		}
	}

	/**
	 * Shortcode renderer (`[likadeo_cart]` / `[wsp_cart]`).
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes (supports `preset="minimal_pure|obsidian_vip|warm_sand"`).
	 */
	public static function shortcode_cart( $atts = array() ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'preset' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'likadeo_cart'
		);
		$cfg = self::default_cfg();
		if ( '' !== $atts['preset'] && in_array( sanitize_key( (string) $atts['preset'] ), array( 'atelier_classic', 'aurora_glass', 'minimal_pure', 'obsidian_vip', 'warm_sand', 'grocery_market', 'bistro_warm', 'perfume_noir' ), true ) ) {
			$cfg['cart_style_preset'] = sanitize_key( (string) $atts['preset'] );
		}
		ob_start();
		self::render_cart_markup( $cfg );
		return (string) ob_get_clean();
	}

	/**
	 * Preserved CSS of Likadeo Luxury Cart v2.0.1 + Commercial Visual Presets + RTL support.
	 */
	public static function get_css(): string {
		return <<<'CSS'
.elementor-widget-likadeo_luxury_cart,.elementor-widget-likadeo_luxury_cart>.elementor-widget-container{min-width:0;max-width:100%}
.likadeo-cart-root{--lk-primary:#111111;--lk-primary-h:#2b2b2b;--lk-btn-text:#ffffff;--lk-gold:#b38e5d;--lk-text:#121212;--lk-muted:#64646d;--lk-card:#ffffff;--lk-border:#ebebeb;--lk-soft:#fafafa;--lk-success:#059669;--lk-danger:#dc2626;--lk-radius:16px;--lk-pad:28px;--lk-gap:28px;--lk-sum-w:400px;--lk-sticky-top:110px;--lk-img:88px;--lk-btn-radius:12px;--lk-bar-bottom:0px;position:relative;width:100%;min-width:0;max-width:1240px;overflow-x:clip;font-family:inherit;font-size:15px;line-height:1.55;color:var(--lk-text);margin:16px auto 52px;box-sizing:border-box}
/* Cart Style Presets (default atelier_classic untouched) */
.likadeo-cart-root.wsp-cart-preset-minimal_pure{--lk-primary:#0f172a;--lk-primary-h:#1e293b;--lk-gold:#64748b;--lk-card:#ffffff;--lk-border:#e2e8f0;--lk-soft:#f8fafc;--lk-radius:10px;--lk-btn-radius:8px}
.likadeo-cart-root.wsp-cart-preset-minimal_pure .wsp-cart-unified-bar,.likadeo-cart-root.wsp-cart-preset-minimal_pure .likadeo-pane-inner,.likadeo-cart-root.wsp-cart-preset-minimal_pure .likadeo-summary-card{box-shadow:none}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip{--lk-primary:#d4af37;--lk-primary-h:#c49d28;--lk-btn-text:#181715;--lk-gold:#d4af37;--lk-text:#f8f5ef;--lk-muted:#a8a29e;--lk-card:#181715;--lk-border:rgba(212,175,55,.24);--lk-soft:#23211d;--lk-radius:16px}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-cta-checkout,.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-coupon-apply-btn{color:var(--lk-btn-text,#181715)!important;font-weight:700}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-pane-head,.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-summary-heading{border-bottom-color:rgba(212,175,55,.18)}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-item-card{border-bottom-color:rgba(255,255,255,.07)}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-step-btn{background:#2d2a24;color:#f8f5ef}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-cart-unified-bar{background:var(--lk-card);border-color:rgba(212,175,55,.26)}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-cart-loyalty-banner{background:var(--lk-soft);border-color:var(--lk-border);color:var(--lk-text)}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-unified-loyalty .wsp-cart-top-progress-pill{background:#2d2a24;color:#f3d8a8;border-color:rgba(212,175,55,.26)}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-shipping-bar-wrap.is-achieved .likadeo-shipping-percent{background:#12241c;border-color:#065f46;color:#6ee7b7}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-mobile-bar{background:#181715;border-top-color:rgba(212,175,55,.25)}
.likadeo-cart-root.wsp-cart-preset-warm_sand{--lk-primary:#5b3e28;--lk-primary-h:#422c1b;--lk-gold:#b8864a;--lk-text:#2d241e;--lk-muted:#7d6b5d;--lk-card:#fdfbf7;--lk-border:#e6dccf;--lk-soft:#f5efe6;--lk-radius:20px;--lk-btn-radius:999px}
.likadeo-cart-root.wsp-cart-preset-grocery_market{--lk-primary:#15803d;--lk-primary-h:#166534;--lk-gold:#f59e0b;--lk-text:#0f172a;--lk-muted:#475569;--lk-card:#ffffff;--lk-border:#dcfce7;--lk-soft:#f0fdf4;--lk-radius:16px;--lk-btn-radius:14px}
.likadeo-cart-root.wsp-cart-preset-bistro_warm{--lk-primary:#b45309;--lk-primary-h:#92400e;--lk-gold:#dc2626;--lk-text:#271c15;--lk-muted:#786051;--lk-card:#ffffff;--lk-border:#fed7aa;--lk-soft:#fffbeb;--lk-radius:18px;--lk-btn-radius:999px}
.likadeo-cart-root.wsp-cart-preset-perfume_noir{--lk-primary:#1e293b;--lk-primary-h:#0f172a;--lk-gold:#d4af37;--lk-text:#0f172a;--lk-muted:#64748b;--lk-card:#ffffff;--lk-border:#e2e8f0;--lk-soft:#f8fafc;--lk-radius:10px;--lk-btn-radius:6px}
.likadeo-cart-root.wsp-cart-preset-aurora_glass{--lk-primary:#0f766e;--lk-primary-h:#115e59;--lk-gold:#0284c7;--lk-text:#0f172a;--lk-muted:#475569;--lk-card:rgba(255,255,255,.78);--lk-border:rgba(15,118,110,.18);--lk-soft:rgba(240,253,250,.72);--lk-radius:20px;--lk-btn-radius:14px;--wsp-step-bg:rgba(255,255,255,.72);--wsp-step-active:#0f766e;--wsp-step-active-txt:#ffffff;--wsp-step-done:#059669;--wsp-step-line:rgba(2,132,199,.25);--wsp-confirm-bg:rgba(240,253,250,.85);--wsp-confirm-border:rgba(15,118,110,.32)}
.likadeo-cart-root.wsp-cart-preset-aurora_glass .wsp-cart-unified-bar,.likadeo-cart-root.wsp-cart-preset-aurora_glass .likadeo-pane-inner,.likadeo-cart-root.wsp-cart-preset-aurora_glass .likadeo-summary-card,.likadeo-cart-root.wsp-cart-preset-aurora_glass .wsp-cart-stepper,.likadeo-cart-root.wsp-cart-preset-aurora_glass .wsp-ms-ledger-card{backdrop-filter:blur(18px) saturate(160%);-webkit-backdrop-filter:blur(18px) saturate(160%);box-shadow:0 14px 38px rgba(15,118,110,.08),inset 0 1px 0 rgba(255,255,255,.75)}
.likadeo-cart-root.wsp-cart-preset-aurora_glass .likadeo-cta-checkout,.likadeo-cart-root.wsp-cart-preset-aurora_glass .wsp-step-next-btn{background:linear-gradient(135deg,#0f766e 0%,#0284c7 100%);box-shadow:0 10px 24px rgba(15,118,110,.22)}
.likadeo-cart-root.wsp-cart-preset-aurora_glass .likadeo-cta-checkout:hover,.likadeo-cart-root.wsp-cart-preset-aurora_glass .wsp-step-next-btn:hover{background:linear-gradient(135deg,#115e59 0%,#0369a1 100%)}
.likadeo-cart-root.is-rtl{direction:rtl}
.likadeo-cart-root.is-rtl .likadeo-coupon-ico{left:auto;right:16px}
.likadeo-cart-root.is-rtl input.likadeo-coupon-code{padding:13px 44px 13px 18px}
.likadeo-cart-root.is-rtl .likadeo-item-line-total{text-align:left}
.likadeo-cart-root *,.likadeo-cart-root *::before,.likadeo-cart-root *::after{box-sizing:border-box}
.likadeo-cart-root button,.likadeo-cart-root input,.likadeo-cart-root select,.likadeo-cart-root textarea{font-family:inherit;text-transform:none;letter-spacing:normal;min-height:0;box-shadow:none;margin:0;max-width:100%}
.likadeo-cart-root button{-webkit-appearance:none;appearance:none;line-height:1.2;cursor:pointer}
.likadeo-cart-root h1,.likadeo-cart-root h2,.likadeo-cart-root h3{text-transform:none}
.likadeo-cart-root a{box-shadow:none}
.likadeo-cart-root :focus-visible{outline:2px solid var(--lk-gold);outline-offset:2px}

/* Loader */
.likadeo-panel-loading{display:flex;position:absolute;inset:0;background:rgba(255,255,255,.72);backdrop-filter:blur(3px);-webkit-backdrop-filter:blur(3px);z-index:30;border-radius:inherit;justify-content:center;align-items:center;padding:12px}
.likadeo-ring{width:45px;height:45px;border:3px solid #e8e8e8;border-top-color:var(--lk-gold);border-radius:50%;animation:likadeoSpin .75s linear infinite}
@keyframes likadeoSpin{to{transform:rotate(360deg)}}
@media (prefers-reduced-motion:reduce){.likadeo-ring{animation-duration:2s}.likadeo-cart-root *{transition:none!important}}

/* Notices */
.likadeo-notices-box:empty{display:none}
.likadeo-notices-box{display:flex;flex-direction:column;gap:10px;margin-bottom:22px;width:100%;max-width:100%}
.likadeo-notice{position:relative;display:flex;align-items:center;flex-wrap:wrap;gap:10px 12px;padding:14px 18px;border-radius:12px;font-size:14px;line-height:1.5;background:#f4f4f5;border:1px solid #e4e4e7;color:#27272a;max-width:100%}
.likadeo-notice--success{background:#f0fdf4;border-color:#bbf7d0;color:#166534}
.likadeo-notice--error{background:#fef2f2;border-color:#fecaca;color:#991b1b}
.likadeo-notice-text{flex:1;min-width:0;overflow-wrap:anywhere}
.likadeo-notice-text a{color:inherit;text-decoration:underline}
.likadeo-notice-text ul,.likadeo-notice-text li{margin:0;padding:0;list-style:none}
.likadeo-undo{background:none;border:none;font-weight:700;font-size:13px;color:inherit;text-decoration:underline;padding:4px}
.likadeo-notice-close{background:none;border:none;color:inherit;opacity:.55;padding:4px;display:flex;flex-shrink:0}
.likadeo-notice-close:hover{opacity:1}

/* Hide any stray WooCommerce / theme notices (WoodMart etc.) inside the cart widget area */
.likadeo-cart-root .woocommerce-message,
.likadeo-cart-root .wc-block-components-notice-banner.is-success{display:none!important}

/* Unified Top Status Bar (Cohesive Shipping + Loyalty Strip — Clean Spacious Hierarchy) */
.wsp-cart-unified-bar{width:100%;max-width:100%;min-width:0;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:var(--lk-radius);box-shadow:0 2px 12px rgba(0,0,0,.02);margin-bottom:22px;display:grid;grid-template-columns:minmax(0,1fr);overflow:hidden}
.wsp-cart-unified-bar.is-dual{grid-template-columns:minmax(0,1fr) minmax(0,1fr)}
.wsp-unified-cell{padding:16px 22px;min-width:0;display:flex;flex-direction:column;justify-content:center}
.wsp-cart-unified-bar.is-dual .wsp-unified-cell + .wsp-unified-cell{border-inline-start:1px solid var(--lk-border)}
.wsp-unified-cell .likadeo-shipping-bar-wrap{width:100%;background:transparent!important;border:none!important;border-radius:0!important;padding:0!important;margin:0!important;box-shadow:none!important}
.wsp-unified-cell .likadeo-shipping-bar-header{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:9px}
.wsp-unified-cell .likadeo-shipping-msg{display:flex;align-items:center;gap:9px;font-size:14.5px;font-weight:500;line-height:1.45;min-width:0;flex:1 1 auto;overflow-wrap:break-word;color:var(--lk-text)}
.wsp-unified-cell .likadeo-shipping-msg svg{color:var(--lk-gold);flex-shrink:0;width:19px;height:19px}
.wsp-unified-cell .likadeo-shipping-bar-wrap.is-achieved .likadeo-shipping-msg svg{color:var(--lk-success)}
.wsp-unified-cell .likadeo-shipping-percent{display:inline-flex;align-items:center;font-size:13px;font-weight:700;color:var(--lk-muted);padding:3px 11px;border-radius:999px;background:var(--lk-soft);border:1px solid var(--lk-border);flex-shrink:0;white-space:nowrap}
.wsp-unified-cell .likadeo-shipping-bar-wrap.is-achieved .likadeo-shipping-percent{color:#065f46;background:#ecfdf5;border-color:#a7f3d0}
.wsp-unified-cell .likadeo-progress-track{height:5px;background:var(--lk-soft);border-radius:999px;overflow:hidden}
.likadeo-progress-fill{height:100%;background:linear-gradient(90deg,#c5a980 0%,var(--lk-primary) 100%);border-radius:999px;transition:width .4s ease}
.likadeo-shipping-bar-wrap.is-achieved .likadeo-progress-fill{background:var(--lk-success)}
/* Seamless Loyalty cell inside Unified Top Bar (strips heavy outer cream box) */
.wsp-unified-loyalty .wsp-cart-top-progress-wrap{margin:0!important;width:100%;min-width:0}
.wsp-unified-loyalty .wsp-cart-top-progress-card{background:transparent!important;border:none!important;border-radius:0!important;padding:0!important;box-shadow:none!important}
.wsp-unified-loyalty .wsp-cart-top-progress-head{display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:nowrap;margin-bottom:9px}
.wsp-unified-loyalty .wsp-cart-top-progress-title{font-size:14.5px;line-height:1.45;color:var(--lk-text);gap:8px;flex:1 1 auto;min-width:0}
.wsp-unified-loyalty .wsp-cart-top-progress-title strong{color:var(--lk-gold);font-weight:700}
.wsp-unified-loyalty .wsp-cart-top-progress-pill{font-size:13px;font-weight:700;padding:3px 11px;background:var(--lk-soft);color:var(--lk-text);border:1px solid var(--lk-border);flex-shrink:0}
.wsp-unified-loyalty .wsp-cart-top-progress-track{height:5px;background:var(--lk-soft)}
.wsp-unified-loyalty .wsp-cart-top-progress-proj{background:linear-gradient(90deg,#dfc396,#eed9b6)}
.wsp-unified-loyalty .wsp-cart-top-progress-cur{background:linear-gradient(90deg,var(--lk-gold),var(--lk-primary))}
.wsp-unified-loyalty .wsp-cart-top-progress-foot{margin-top:8px;gap:10px;align-items:center}
.wsp-unified-loyalty .wsp-cart-top-progress-sub{font-size:13px;line-height:1.45;color:var(--lk-muted)}
.wsp-unified-loyalty .wsp-cart-instant-redeem-btn{padding:6px 14px;font-size:13px;border-radius:999px;box-shadow:none;white-space:nowrap}
/* Standalone fallback shipping bar inside other contexts */
.likadeo-shipping-bar-wrap{width:100%;max-width:100%;min-width:0;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:var(--lk-radius);padding:16px 20px;margin-bottom:20px;transition:all .3s ease}
.likadeo-shipping-bar-header{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:9px}
.likadeo-shipping-msg{display:flex;align-items:center;gap:10px;font-size:14.5px;font-weight:500;min-width:0;flex:1 1 auto;overflow-wrap:break-word}
.likadeo-shipping-msg svg{color:var(--lk-gold);flex-shrink:0}
.likadeo-shipping-bar-wrap.is-achieved .likadeo-shipping-msg svg{color:var(--lk-success)}
.likadeo-shipping-percent{font-size:13px;font-weight:700;color:var(--lk-muted);flex-shrink:0}
.likadeo-progress-track{height:5px;background:var(--lk-soft);border-radius:999px;overflow:hidden}

/* Grid */
.likadeo-cart-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,var(--lk-sum-w));gap:var(--lk-gap);align-items:start;width:100%;max-width:100%}
.likadeo-cart-items-pane{min-width:0;width:100%;max-width:100%}

/* Items */
.likadeo-pane-inner{position:relative;width:100%;max-width:100%;min-width:0;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:var(--lk-radius);padding:var(--lk-pad);box-shadow:0 2px 14px rgba(0,0,0,.02)}
.likadeo-pane-head{display:flex;justify-content:space-between;align-items:center;gap:16px;padding-bottom:16px;border-bottom:1px solid var(--lk-border);margin-bottom:0}
.likadeo-main-title{font-size:24px;font-weight:600;letter-spacing:-.02em;margin:0;padding:0;color:var(--lk-text);line-height:1.3;min-width:0}
.likadeo-badge-count{font-size:16px;color:var(--lk-muted);font-weight:400;margin-inline-start:6px}
.likadeo-clear-btn{background:none;border:none;color:var(--lk-muted);font-size:14px;font-weight:500;padding:5px 0;transition:color .2s}
.likadeo-clear-btn:hover{color:var(--lk-danger)}
.likadeo-item-card{position:relative;display:grid;grid-template-columns:var(--lk-img) minmax(0,1fr) auto;align-items:center;gap:0 22px;padding:24px 0;border-bottom:1px solid #f0f0f0;transition:opacity .3s;min-width:0;max-width:100%}
.likadeo-item-card:last-child{border-bottom:none}
.likadeo-item-visual{grid-column:1;grid-row:1 / span 2;flex-shrink:0;width:var(--lk-img);height:var(--lk-img);border-radius:12px;border:1px solid var(--lk-border);background:#faf8f4;padding:5px;overflow:hidden;display:flex;align-items:center;justify-content:center}
.likadeo-item-visual a{display:flex;align-items:center;justify-content:center;width:100%;height:100%}
.likadeo-item-visual img{display:block;max-width:100%;max-height:100%;width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;border-radius:7px}
.likadeo-item-details{grid-column:2;grid-row:1;align-self:center;flex:1;min-width:0}
.likadeo-item-name{font-size:17px;font-weight:600;margin:0 0 7px;padding:0;line-height:1.45;overflow-wrap:break-word}
.likadeo-item-name a{color:var(--lk-text);text-decoration:none;transition:color .2s}
.likadeo-item-name a:hover{color:var(--lk-gold)}
.likadeo-item-variations{font-size:14px;line-height:1.5;color:var(--lk-muted);margin-bottom:6px;overflow-wrap:break-word}
.likadeo-item-variations dl,.likadeo-item-variations dt,.likadeo-item-variations dd,.likadeo-item-variations p{display:inline;margin:0;padding:0;font-size:inherit}
.likadeo-item-variations dt{font-weight:600;color:var(--lk-text)}
.likadeo-item-variations dd{margin-inline-end:12px}
.likadeo-item-sku,.likadeo-item-single-rate{font-size:14px;line-height:1.5;color:var(--lk-muted)}
.likadeo-muted{color:var(--lk-muted)}
.likadeo-item-controls{grid-column:3;grid-row:1 / span 2;align-self:center;display:flex;align-items:center;gap:22px;flex-shrink:0}
.likadeo-single-indicator{min-width:36px;text-align:center;font-weight:600;font-size:15px}

/* Stepper */
.likadeo-stepper{display:inline-flex;align-items:center;border:1px solid #e2e2e5;border-radius:9px;background:var(--lk-soft);padding:3px}
.likadeo-cart-root .likadeo-step-btn{width:34px;height:34px;padding:0;border-radius:7px;border:none;background:#fff;color:#111;font-size:17px;display:flex;align-items:center;justify-content:center;box-shadow:0 1px 3px rgba(0,0,0,.04);transition:all .2s}
.likadeo-cart-root .likadeo-step-btn:hover{background:var(--lk-primary);color:#fff}
.likadeo-cart-root input.likadeo-step-input{width:44px;height:34px;padding:0;border:none;border-radius:0;background:transparent;text-align:center;font-weight:600;font-size:15px;color:var(--lk-text);outline:none;-moz-appearance:textfield}
.likadeo-step-input::-webkit-outer-spin-button,.likadeo-step-input::-webkit-inner-spin-button{-webkit-appearance:none;margin:0}
.likadeo-item-line-total{font-size:17px;font-weight:700;min-width:96px;text-align:end}
.likadeo-cart-root .likadeo-item-remove{background:none;border:none;color:#8c8c96;padding:8px;border-radius:7px;transition:all .2s;display:flex;flex-shrink:0}
.likadeo-cart-root .likadeo-item-remove:hover{color:#ef4444;background:#fee2e2}

/* Coupon */
.likadeo-coupon-drawer{margin-top:18px;padding-top:22px;border-top:1px dashed #e8e8e8}
.likadeo-coupon-field-wrap{display:flex;gap:12px;position:relative}
.likadeo-coupon-ico{position:absolute;left:16px;top:50%;transform:translateY(-50%);color:var(--lk-gold);display:flex;pointer-events:none}
.likadeo-cart-root input.likadeo-coupon-code{flex:1;min-width:0;height:auto;background:var(--lk-soft);border:1px solid #e0e0e0;border-radius:10px;padding:14px 18px 14px 44px;font-size:15px;outline:none;transition:border-color .2s;color:var(--lk-text)}
.likadeo-cart-root input.likadeo-coupon-code:focus{border-color:var(--lk-primary);background:#fff}
.likadeo-cart-root .likadeo-coupon-apply-btn{background:var(--lk-primary);color:var(--lk-btn-text,#fff);border:none;border-radius:10px;padding:0 26px;font-weight:600;font-size:15px;transition:background .2s}
.likadeo-cart-root .likadeo-coupon-apply-btn:hover{background:var(--lk-primary-h)}
.likadeo-continue-link{display:inline-flex;align-items:center;gap:8px;margin-top:24px;font-size:14.5px;font-weight:500;color:var(--lk-muted);text-decoration:none;transition:color .2s}
.likadeo-continue-link:hover{color:var(--lk-gold)}

/* Cross sells */
.likadeo-cross-sells{margin-top:var(--lk-gap)}
.likadeo-cross-title{font-size:20px;font-weight:600;margin:0 0 18px;letter-spacing:-.01em}
.likadeo-cross-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(185px,1fr));gap:18px}
.likadeo-xs-card{position:relative;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:14px;padding:16px;display:flex;flex-direction:column;gap:10px}
.likadeo-xs-img{display:flex;align-items:center;justify-content:center;background:#faf8f4;border-radius:10px;padding:8px;aspect-ratio:1/1;overflow:hidden}
.likadeo-xs-img img{display:block;max-width:100%;max-height:100%;width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;border-radius:6px}
.likadeo-xs-name{font-size:15px;font-weight:600;color:var(--lk-text);text-decoration:none;line-height:1.4}
.likadeo-xs-name:hover{color:var(--lk-gold)}
.likadeo-xs-price{font-size:15px;font-weight:700}
.likadeo-cart-root .likadeo-xs-add{margin-top:auto;display:block;text-align:center;text-decoration:none;background:transparent;color:var(--lk-primary);border:1px solid var(--lk-primary);border-radius:10px;padding:11px 14px;font-size:14px;font-weight:600;transition:all .2s}
.likadeo-cart-root .likadeo-xs-add:hover{background:var(--lk-primary);color:#fff}

/* Summary */
.likadeo-cart-summary-pane{min-width:0;width:100%;max-width:100%}
.likadeo-cart-root.is-sticky .likadeo-cart-summary-pane{position:sticky;top:var(--lk-sticky-top)}
.likadeo-summary-card{position:relative;width:100%;max-width:100%;min-width:0;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:var(--lk-radius);padding:var(--lk-pad,28px);box-shadow:0 2px 14px rgba(0,0,0,.02)}
.likadeo-summary-heading{font-size:20px;font-weight:600;letter-spacing:-.01em;margin:0 0 20px;padding:0 0 15px;border-bottom:1px solid var(--lk-border)}
.likadeo-summary-table{display:flex;flex-direction:column;gap:16px;margin-bottom:26px}
.likadeo-summary-row{display:flex;justify-content:space-between;align-items:center;gap:12px;font-size:15.5px;min-width:0}
.likadeo-summary-row>*{min-width:0;overflow-wrap:break-word}
.likadeo-dimmed{color:var(--lk-muted)}
.likadeo-dimmed-sm{color:var(--lk-muted);font-size:13.5px;text-align:end}
.likadeo-bold{font-weight:600}
.likadeo-discount-row{color:var(--lk-success);font-weight:600}
.likadeo-discount-tag{display:inline-flex;align-items:center;flex-wrap:wrap;gap:6px;min-width:0}
.likadeo-cart-root .likadeo-coupon-discard{background:none;border:none;color:#ef4444;font-size:18px;margin-inline-start:6px;padding:0 4px}
.likadeo-final-total{padding-top:18px;margin-top:6px;border-top:1px dashed #e0e0e0;font-size:18px;font-weight:700}
.likadeo-total-amount{font-size:22px;font-weight:800;white-space:nowrap}
.likadeo-total-amount small,.likadeo-total-amount .includes_tax{display:none}
.likadeo-tax-note{font-size:13.5px;color:var(--lk-muted);margin-top:-6px}
.likadeo-free{color:var(--lk-success);font-weight:700}

/* Shipping options */
.likadeo-ship-wrap{display:flex;flex-direction:column;gap:10px;min-width:0}
.likadeo-ship-title{font-size:15px}
.likadeo-ship-option{display:flex;align-items:center;gap:10px;padding:12px 15px;border:1px solid #e4e4e7;border-radius:10px;font-size:14.5px;cursor:pointer;background:var(--lk-soft);transition:all .2s;min-width:0}
.likadeo-ship-option.is-single{cursor:default}
.likadeo-ship-option.is-active{border-color:var(--lk-primary);background:#fff}
.likadeo-ship-option input{accent-color:var(--lk-primary);width:17px;height:17px;flex-shrink:0}
.likadeo-ship-label{flex:1;min-width:0;overflow-wrap:break-word}
.likadeo-ship-cost{font-weight:700;white-space:nowrap;flex-shrink:0}
.likadeo-ship-none{margin:0;font-size:14px;color:var(--lk-danger)}

/* Loyalty inside Cart spacing (when placed inside pane or summary) */
.likadeo-cart-root .likadeo-pane-inner>.wsp-cart-top-progress-wrap{margin:14px 0 6px;max-width:100%;min-width:0}
.likadeo-cart-root .likadeo-pane-inner>.wsp-cart-top-progress-wrap .wsp-cart-top-progress-card{background:var(--lk-soft);border:1px solid var(--lk-border);box-shadow:none;padding:14px 16px;border-radius:12px}
.likadeo-cart-root .likadeo-summary-card .wsp-cart-loyalty-banner{margin:0 0 18px;max-width:100%;min-width:0;background:var(--lk-soft);border-color:var(--lk-border);color:var(--lk-text)}

/* CTA */
.likadeo-cart-root .likadeo-cta-checkout{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;background:var(--lk-primary);color:var(--lk-btn-text,#fff)!important;text-decoration:none!important;font-size:16px;font-weight:600;letter-spacing:.02em;padding:17px 24px;border-radius:var(--lk-btn-radius);box-shadow:0 8px 24px rgba(0,0,0,.12);transition:all .3s}
.likadeo-cart-root .likadeo-cta-checkout:hover{background:var(--lk-primary-h);transform:translateY(-2px);box-shadow:0 10px 28px rgba(0,0,0,.16)}

/* Trust */
.likadeo-trust-signals{margin-top:26px;padding-top:22px;border-top:1px solid #f0f0f0;display:flex;flex-direction:column;gap:18px}
.likadeo-trust-unit{display:flex;align-items:center;gap:14px;min-width:0}
.likadeo-trust-ico{width:42px;height:42px;background:#f8f8fa;border:1px solid #efeff2;border-radius:11px;display:flex;align-items:center;justify-content:center;color:var(--lk-gold);flex-shrink:0}
.likadeo-trust-meta{display:flex;flex-direction:column;min-width:0}
.likadeo-trust-meta strong{font-size:14.5px;font-weight:600;color:var(--lk-text)}
.likadeo-trust-meta span{font-size:13px;color:var(--lk-muted);margin-top:2px;line-height:1.45}

/* Empty */
.likadeo-empty-card{text-align:center;padding:80px 20px;width:100%;max-width:620px;margin:0 auto;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:18px}
.likadeo-empty-art{color:var(--lk-gold);margin-bottom:22px;display:flex;justify-content:center}
.likadeo-empty-title{font-size:24px;font-weight:600;margin:0 0 12px}
.likadeo-empty-subtitle{font-size:15.5px;color:var(--lk-muted);margin:0 0 30px;line-height:1.65}
.likadeo-cart-root .likadeo-btn-shop{display:inline-block;background:var(--lk-primary);color:var(--lk-btn-text,#fff)!important;text-decoration:none!important;padding:15px 36px;border-radius:10px;font-weight:600;font-size:15.5px;transition:background .2s}
.likadeo-cart-root .likadeo-btn-shop:hover{background:var(--lk-primary-h)}

/* Mobile bar */
.likadeo-mobile-bar{display:none}

/* === Veltron Commerce Smart Cart Pairings & Conversion Suite === */
@keyframes wspPairEnter{from{opacity:0;transform:translateY(8px) scale(.97)}to{opacity:1;transform:none}}
@keyframes wspPulseDot{0%,100%{opacity:1;transform:scale(1)}50%{opacity:.45;transform:scale(.8)}}
.wsp-cart-reserve-bar{display:flex;align-items:center;gap:9px;padding:12px 0;margin:0;border:none;border-bottom:1px solid var(--lk-border);border-radius:0;background:transparent;font-size:14px;color:var(--lk-muted)}
.wsp-cart-reserve-bar svg{color:var(--lk-gold);flex-shrink:0;width:16px;height:16px}
.wsp-cart-reserve-bar strong{color:var(--lk-text);font-variant-numeric:tabular-nums}
.wsp-reserve-dot{width:8px;height:8px;border-radius:50%;background:var(--lk-gold);flex-shrink:0;animation:wspPulseDot 2s ease-in-out infinite}
.wsp-ms-steps{display:flex;flex-wrap:wrap;gap:10px 16px;margin-top:12px;padding-top:11px;border-top:1px dashed var(--lk-border)}
.wsp-ms-step{display:inline-flex;align-items:center;gap:7px;font-size:13px;color:var(--lk-muted);font-weight:500}
.wsp-ms-step .wsp-ms-dot{width:19px;height:19px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:11px;font-weight:700;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--lk-muted)}
.wsp-ms-step .wsp-ms-dot svg{width:11px;height:11px}
.wsp-ms-step.is-done{color:var(--lk-success);font-weight:600}
.wsp-ms-step.is-done .wsp-ms-dot{background:#10b981;border-color:#10b981;color:#fff}
.wsp-cart-low-stock{display:inline-flex;align-items:center;gap:5px;margin-top:6px;padding:4px 10px;border-radius:7px;font-size:12.5px;font-weight:600;color:#b45309;background:#fffbeb;border:1px solid #fde68a}
.likadeo-item-card.is-auto-gift{background:linear-gradient(90deg,rgba(179,142,93,.06),transparent);padding-inline:12px;border-radius:10px}

/* Available Coupons Strip */
.wsp-avail-coupons{margin-top:14px;display:flex;flex-wrap:wrap;align-items:center;gap:9px}
.wsp-avail-cpn-lbl{font-size:13.5px;color:var(--lk-muted);font-weight:500}
.wsp-avail-cpn-list{display:flex;flex-wrap:wrap;gap:8px}
.likadeo-cart-root .wsp-cpn-chip{display:inline-flex;align-items:center;gap:7px;padding:6px 12px;border-radius:8px;border:1px dashed var(--lk-gold);background:var(--lk-soft);font-size:13px;color:var(--lk-text);transition:all .2s}
.likadeo-cart-root button.wsp-cpn-chip.is-ready:hover{background:var(--lk-primary);border-color:var(--lk-primary);color:#fff}
.likadeo-cart-root button.wsp-cpn-chip.is-ready:hover em{color:#fff;opacity:.9}
.wsp-cpn-chip strong{font-family:ui-monospace,monospace;font-size:12.5px;letter-spacing:.03em}
.wsp-cpn-chip em{font-style:normal;font-size:12.5px;font-weight:600;color:var(--lk-gold)}
.wsp-cpn-chip.is-applied{border-style:solid;border-color:#10b981;background:#ecfdf5;color:#065f46}
.wsp-cpn-chip.is-applied em{color:#059669}
.likadeo-cart-root .wsp-cpn-chip.is-locked{opacity:.88;border-style:dotted;cursor:pointer}
.likadeo-cart-root .wsp-cpn-chip.is-locked:hover{opacity:1;border-color:var(--lk-gold);background:var(--lk-card)}
.wsp-coupon-inline-feedback{margin-top:12px;display:flex;align-items:flex-start;gap:9px;padding:10px 14px;border-radius:9px;font-size:13.5px;line-height:1.5;font-weight:500;border:1px solid #fde68a;background:#fffbeb;color:#92400e}
.wsp-coupon-inline-feedback[hidden]{display:none}
.wsp-coupon-inline-feedback.is-error{border-color:#fecaca;background:#fef2f2;color:#991b1b}
.wsp-coupon-inline-feedback.is-success{border-color:#a7f3d0;background:#ecfdf5;color:#065f46}
.wsp-coupon-inline-feedback.is-warn{border-color:#fde68a;background:#fffbeb;color:#92400e}
.wsp-cpn-fb-dot{width:7px;height:7px;border-radius:50%;background:currentColor;margin-top:7px;flex-shrink:0}
.wsp-cpn-fb-msg{flex:1;min-width:0}

/* Cart Gift Packaging Card */
.wsp-cart-gift-card{margin-top:18px;width:100%;max-width:100%;min-width:0;border:1px solid var(--lk-border);border-radius:12px;background:var(--lk-soft);overflow:hidden;transition:border-color .2s}
.wsp-cart-gift-card.is-selected{border-color:var(--lk-gold);background:var(--lk-card)}
.likadeo-cart-root .wsp-cart-gift-head{width:100%;display:flex;align-items:center;gap:14px;padding:14px 18px;background:none;border:none;text-align:inherit;color:var(--lk-text)}
.wsp-cart-gift-ico{width:38px;height:38px;border-radius:10px;background:var(--lk-card);border:1px solid var(--lk-border);display:flex;align-items:center;justify-content:center;color:var(--lk-gold);flex-shrink:0}
.wsp-cart-gift-copy{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px}
.wsp-cart-gift-copy strong{font-size:15px;font-weight:600}
.wsp-cart-gift-copy small{font-size:13.5px;color:var(--lk-muted);display:inline-flex;align-items:center;gap:5px}
.wsp-cart-gift-copy small.is-active-summary{color:var(--lk-success);font-weight:600}
.wsp-cart-gift-toggle-pill{padding:6px 14px;border-radius:999px;border:1px solid var(--lk-border);background:var(--lk-card);font-size:13px;font-weight:600;color:var(--lk-primary);white-space:nowrap;flex-shrink:0}
.wsp-cart-gift-drawer{padding:14px 18px 18px;border-top:1px dashed var(--lk-border);display:flex;flex-direction:column;gap:12px}
.wsp-cart-gift-drawer[hidden]{display:none}
.wsp-cart-gift-options{display:grid;grid-template-columns:repeat(auto-fill,minmax(175px,1fr));gap:10px;min-width:0}
.wsp-cart-gift-opt{display:flex;align-items:center;gap:10px;padding:10px 12px;border-radius:10px;border:1px solid var(--lk-border);background:var(--lk-card);cursor:pointer;transition:border-color .2s;min-width:0}
.wsp-cart-gift-opt.is-checked{border-color:var(--lk-gold);box-shadow:0 0 0 1px var(--lk-gold)}
.wsp-cart-gift-opt input{display:none}
.wsp-cart-gift-opt img{width:42px;height:42px;border-radius:7px;object-fit:cover;flex-shrink:0}
.wsp-cgw-meta{display:flex;flex-direction:column;min-width:0;gap:2px}
.wsp-cgw-meta strong{font-size:13.5px;line-height:1.3;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wsp-cgw-meta small{font-size:12.5px;color:var(--lk-gold);font-weight:600}
.wsp-cgw-card-select,.wsp-cgw-message,.wsp-cart-note-input{width:100%;min-width:0;padding:10px 13px;border-radius:9px;border:1px solid var(--lk-border);background:var(--lk-card);color:var(--lk-text);font-family:inherit;font-size:14px;outline:none}
.wsp-cgw-card-select:focus,.wsp-cgw-message:focus,.wsp-cart-note-input:focus{border-color:var(--lk-gold)}
.wsp-cgw-actions{display:flex;gap:10px;align-items:center}
.likadeo-cart-root .wsp-cgw-apply-btn{background:var(--lk-primary);color:#fff;border:none;border-radius:9px;padding:10px 18px;font-size:13.5px;font-weight:600}
.likadeo-cart-root .wsp-cgw-remove-btn{background:none;border:none;color:var(--lk-danger);font-size:13.5px;font-weight:600;padding:7px 12px}

/* Order Note */
.wsp-cart-note-wrap{margin-top:16px}
.likadeo-cart-root .wsp-cart-note-toggle{display:inline-flex;align-items:center;gap:8px;background:none;border:none;padding:5px 0;font-size:14px;font-weight:500;color:var(--lk-muted);transition:color .2s}
.likadeo-cart-root .wsp-cart-note-toggle:hover{color:var(--lk-gold)}
.wsp-note-saved-dot{font-style:normal;color:var(--lk-success);font-weight:700;display:inline-flex;align-items:center}
.wsp-cart-note-drawer{margin-top:10px;display:flex;gap:10px;align-items:flex-start}
.wsp-cart-note-drawer[hidden]{display:none}
.likadeo-cart-root .wsp-cart-note-save{background:var(--lk-soft);color:var(--lk-text);border:1px solid var(--lk-border);border-radius:9px;padding:10px 16px;font-size:13.5px;font-weight:600;white-space:nowrap}
.likadeo-cart-root .wsp-cart-note-save.is-saved{border-color:#10b981;color:#059669;background:#ecfdf5}

/* Savings Pill & Summary Booster */
.wsp-cart-savings-pill{display:flex;align-items:center;justify-content:center;gap:8px;padding:11px 14px;margin-top:6px;border-radius:10px;background:#ecfdf5;border:1px solid #a7f3d0;color:#065f46;font-size:14px}
.wsp-summary-booster{margin:0 0 20px;padding:14px 16px;border-radius:12px;background:var(--lk-soft);border:1px solid var(--lk-border)}
.wsp-sb-head{display:flex;align-items:center;gap:7px;font-size:13.5px;font-weight:600;color:var(--lk-text);margin-bottom:10px}
.wsp-sb-head svg{color:var(--lk-gold);flex-shrink:0}
.wsp-sb-row{display:flex;align-items:center;gap:12px}
.wsp-sb-thumb{width:52px;height:52px;border-radius:9px;background:#faf8f4;border:1px solid var(--lk-border);padding:3px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden}
.wsp-sb-thumb img{width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;display:block}
.wsp-sb-meta{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px}
.wsp-sb-name{font-size:14px;font-weight:600;color:var(--lk-text);text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wsp-sb-price{font-size:13.5px;font-weight:700;color:var(--lk-gold)}
.likadeo-cart-root .wsp-sb-btn{width:auto!important;margin-top:0!important;padding:8px 14px!important;font-size:13px!important;white-space:nowrap}

/* Smart Self-Replenishing Pairings Strip */
.wsp-sp-section{position:relative;width:100%;max-width:100%;min-width:0;overflow:hidden;margin-top:28px;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:var(--lk-radius);padding:24px 26px;box-shadow:0 4px 25px rgba(0,0,0,.02)}
.wsp-sp-section.is-summary-compact{margin-top:0;margin-bottom:20px;padding:18px;background:var(--lk-soft)}
.wsp-sp-header{display:flex;justify-content:space-between;align-items:flex-start;gap:12px;margin-bottom:16px}
.wsp-sp-title-wrap{display:flex;align-items:flex-start;gap:11px;min-width:0;flex:1 1 auto}
.wsp-sp-kicker{width:34px;height:34px;border-radius:10px;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--lk-gold);display:flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:2px}
.wsp-sp-title{font-size:19px;font-weight:600;letter-spacing:-.01em;margin:0;line-height:1.35;color:var(--lk-text)}
.wsp-sp-sub{font-size:14px;color:var(--lk-muted);margin:4px 0 0;line-height:1.45}
.likadeo-cart-root .wsp-sp-more-btn{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:999px;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--lk-text);font-size:13px;font-weight:600;white-space:nowrap;transition:all .2s}
.likadeo-cart-root .wsp-sp-more-btn:hover{border-color:var(--lk-gold);color:var(--lk-gold)}
.wsp-sp-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:18px;max-width:100%}
.likadeo-cart-root .wsp-sp-tab{display:inline-flex;align-items:center;gap:6px;padding:7px 14px;border-radius:999px;border:1px solid var(--lk-border);background:transparent;color:var(--lk-muted);font-size:13.5px;font-weight:500;transition:all .2s}
.likadeo-cart-root .wsp-sp-tab.is-active{background:var(--lk-primary);border-color:var(--lk-primary);color:#fff}
.wsp-sp-tab-cnt{font-size:12px;opacity:.8}
.wsp-sp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(185px,1fr));gap:16px;width:100%;max-width:100%;min-width:0}
.wsp-sp-section.is-summary-compact .wsp-sp-grid{grid-template-columns:minmax(0,1fr);gap:12px}
.wsp-sp-card{position:relative;min-width:0;background:var(--lk-card);border:1px solid var(--lk-border);border-radius:14px;padding:14px;display:flex;flex-direction:column;gap:10px;transition:transform .2s,border-color .2s,box-shadow .2s}
.wsp-sp-card:hover{border-color:var(--lk-gold);box-shadow:0 6px 18px rgba(0,0,0,.04)}
.wsp-sp-card.is-fresh{animation:wspPairEnter .4s cubic-bezier(.16,1,.3,1)}
.wsp-sp-card.is-leaving{opacity:.35;transform:scale(.96);pointer-events:none}
.wsp-sp-section.is-summary-compact .wsp-sp-card{flex-direction:row;align-items:center;gap:12px;padding:12px}
.likadeo-cart-root .wsp-sp-dismiss{position:absolute;top:8px;right:8px;z-index:2;width:24px;height:24px;border-radius:50%;border:1px solid var(--lk-border);background:rgba(255,255,255,.94);color:var(--lk-muted);display:flex;align-items:center;justify-content:center;padding:0;opacity:.78;transition:all .2s}
.likadeo-cart-root.is-rtl .wsp-sp-dismiss{right:auto;left:8px}
.likadeo-cart-root .wsp-sp-dismiss:hover{opacity:1;color:var(--lk-danger);border-color:var(--lk-danger)}
.wsp-sp-visual{position:relative;display:flex;align-items:center;justify-content:center;aspect-ratio:var(--wsp-sp-ratio,1/1);padding:12px;border-radius:11px;overflow:hidden;background:linear-gradient(160deg,#faf8f4 0%,#f4f1ea 100%)}
.wsp-sp-section.is-summary-compact .wsp-sp-visual{width:64px;height:64px;padding:4px;flex-shrink:0}
.wsp-sp-visual img{display:block;max-width:100%;max-height:100%;width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;transition:transform .35s ease,opacity .35s ease}
.wsp-sp-card:hover .wsp-sp-visual img{transform:scale(1.03)}
.wsp-sp-reason-pill{position:absolute;left:8px;bottom:8px;max-width:calc(100% - 16px);padding:4px 9px;border-radius:6px;background:rgba(17,17,17,.82);backdrop-filter:blur(4px);color:#fff;font-size:11.5px;font-weight:600;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wsp-sp-section.is-summary-compact .wsp-sp-reason-pill{display:none}
.wsp-sp-reason-pill.is-reason_shipping,.wsp-sp-reason-pill.is-reason_reward{background:rgba(5,150,105,.92)}
.wsp-sp-body{display:flex;flex-direction:column;flex:1;min-width:0;gap:8px}
.wsp-sp-name{font-size:15px;font-weight:600;color:var(--lk-text);text-decoration:none;line-height:1.4;display:-webkit-box;-webkit-line-clamp:2;-webkit-box-orient:vertical;overflow:hidden}
.wsp-sp-name:hover{color:var(--lk-gold)}
.wsp-sp-meta-row{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.wsp-sp-price{font-size:15px;font-weight:700;color:var(--lk-text)}
.wsp-sp-pts{font-size:12px;font-weight:600;padding:3px 8px;border-radius:999px;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--lk-gold)}
.wsp-sp-variant-select{width:100%;padding:7px 10px;border-radius:8px;border:1px solid var(--lk-border);background:var(--lk-soft);color:var(--lk-text);font-size:13px;font-family:inherit;outline:none}
.likadeo-cart-root .wsp-sp-add-btn{margin-top:auto;display:flex;align-items:center;justify-content:center;width:100%;text-decoration:none;background:transparent;color:var(--lk-primary);border:1px solid var(--lk-primary);border-radius:9px;padding:10px 14px;min-height:40px;font-size:14px;font-weight:600;transition:all .2s}
.likadeo-cart-root .wsp-sp-add-btn:hover{background:var(--lk-primary);color:#fff}
.wsp-sp-empty{text-align:center;padding:22px 12px;color:var(--lk-muted);font-size:14.5px}
.wsp-sp-footer-meta{margin-top:14px;display:flex;justify-content:flex-end}
.likadeo-cart-root .wsp-sp-reset-btn{background:none;border:none;font-size:13.5px;color:var(--lk-muted);text-decoration:underline;padding:3px 5px}
.likadeo-cart-root .wsp-sp-reset-btn:hover{color:var(--lk-gold)}

/* Obsidian VIP Dark Overrides for Smart Cart Suite */
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-sp-tab.is-active,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-cgw-apply-btn,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-sp-add-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-qv-submit-btn,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-saved-move-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-lk-sw.is-label.is-selected{color:#181715!important;font-weight:700}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-sp-dismiss,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-sp-qv-btn{background:#23211d;color:#f8f5ef}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-cart-savings-pill{background:#12241c;border-color:#065f46;color:#6ee7b7}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-qv-dialog{background:#181715;color:#f8f5ef;border-color:rgba(212,175,55,.28)}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-qv-close{background:#23211d;color:#f8f5ef;border-color:rgba(212,175,55,.25)}

/* Custom CSS Variable Surface Overrides */
.likadeo-cart-root{background:transparent;padding-inline:clamp(10px,2vw,20px)}
.likadeo-cart-root.wsp-has-dark-cart-bg{background:var(--lk-bg,transparent);padding:clamp(18px,3vw,28px);border-radius:var(--lk-radius,16px)}
.elementor-widget-likadeo_luxury_cart .likadeo-cart-root:not(.wsp-has-dark-cart-bg){padding-inline:0}
.likadeo-items-collection{display:flex;flex-direction:column;gap:var(--lk-item-gap,0px)}
.likadeo-cart-root .likadeo-cta-checkout{min-height:var(--lk-btn-h,50px)}
.wsp-sp-section{background:var(--wsp-sp-bg,var(--lk-card))}
.wsp-saved-later-wrap{background:var(--wsp-saved-bg,var(--lk-card))}

/* Header Share Bag & Advanced Item Actions */
.wsp-pane-head-actions{display:flex;align-items:center;gap:14px;flex-wrap:wrap}
.likadeo-cart-root .wsp-share-bag-btn{display:inline-flex;align-items:center;gap:7px;padding:7px 14px;border-radius:999px;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--lk-text);font-size:13px;font-weight:600;transition:all .2s}
.likadeo-cart-root .wsp-share-bag-btn:hover{border-color:var(--lk-gold);color:var(--lk-gold)}
.likadeo-cart-root .wsp-share-bag-btn.is-copied{border-color:#10b981;color:#059669;background:#ecfdf5}
.wsp-item-badges-row{display:flex;flex-wrap:wrap;align-items:center;gap:8px;margin-top:8px}
.wsp-item-badges-row:empty{display:none}
.wsp-item-badges-row .wsp-cart-low-stock{margin-top:0}
.wsp-item-save-pill{display:inline-flex;align-items:center;padding:4px 10px;border-radius:7px;font-size:12.5px;font-weight:600;color:#065f46;background:#ecfdf5;border:1px solid #a7f3d0}
.wsp-item-pts-pill{display:inline-flex;align-items:center;padding:4px 10px;border-radius:7px;font-size:12.5px;font-weight:600;color:var(--lk-gold);background:var(--lk-soft);border:1px solid var(--lk-border)}
.wsp-item-inline-actions{grid-column:2;grid-row:2;align-self:start;display:flex;flex-wrap:wrap;gap:16px;margin-top:10px;min-width:0}
.likadeo-cart-root .wsp-inline-act{display:inline-flex;align-items:center;gap:6px;padding:0;border:none;background:none;color:var(--lk-muted);font-size:13.5px;font-weight:500;transition:color .2s}
.likadeo-cart-root .wsp-inline-act svg{width:15px;height:15px;flex-shrink:0}
.likadeo-cart-root .wsp-inline-act:hover{color:var(--lk-gold)}

/* Save for Later Drawer */
.wsp-saved-later-wrap{margin-top:24px;width:100%;max-width:100%;min-width:0;border:1px solid var(--lk-border);border-radius:var(--lk-radius);padding:22px 26px}
.wsp-saved-later-head{display:flex;align-items:center;gap:10px;margin-bottom:16px}
.wsp-saved-ico{color:var(--lk-gold);display:flex}
.wsp-saved-later-head h3{margin:0;font-size:17px;font-weight:600;color:var(--lk-text)}
.wsp-saved-later-head h3 span{font-weight:400;color:var(--lk-muted);font-size:14.5px}
.wsp-saved-later-list{display:flex;flex-direction:column;gap:12px}
.wsp-saved-card{display:flex;align-items:center;gap:14px;padding:12px 14px;border:1px solid var(--lk-border);border-radius:12px;background:var(--lk-soft);min-width:0;max-width:100%}
.wsp-saved-thumb{width:62px;height:62px;border-radius:9px;background:#faf8f4;border:1px solid var(--lk-border);padding:4px;display:flex;align-items:center;justify-content:center;flex-shrink:0;overflow:hidden}
.wsp-saved-thumb img{width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;display:block}
.wsp-saved-meta{flex:1;min-width:0;display:flex;flex-direction:column;gap:3px}
.wsp-saved-name{font-size:15px;font-weight:600;color:var(--lk-text);text-decoration:none;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wsp-saved-var{font-size:13px;color:var(--lk-muted)}
.wsp-saved-price{font-size:14.5px;font-weight:700;color:var(--lk-text)}
.wsp-saved-actions{display:flex;align-items:center;gap:8px;flex-shrink:0}
.likadeo-cart-root .wsp-saved-move-btn{padding:8px 15px;border-radius:9px;background:transparent;border:1px solid var(--lk-primary);color:var(--lk-primary);font-size:13.5px;font-weight:600;transition:all .2s}
.likadeo-cart-root .wsp-saved-move-btn:hover{background:var(--lk-primary);color:#fff}
.likadeo-cart-root .wsp-saved-remove-btn{width:32px;height:32px;border-radius:8px;border:1px solid var(--lk-border);background:var(--lk-card);color:var(--lk-muted);display:flex;align-items:center;justify-content:center;padding:0}
.likadeo-cart-root .wsp-saved-remove-btn:hover{color:var(--lk-danger);border-color:var(--lk-danger)}

/* Estimated Delivery, Shipping Estimator & Payment Badges */
.wsp-est-delivery-pill{display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:8px;padding:11px 14px;margin-top:4px;border-radius:10px;background:var(--lk-soft);border:1px solid var(--lk-border);font-size:13.5px;color:var(--lk-muted);text-align:center}
.wsp-est-delivery-pill svg{color:var(--lk-gold);flex-shrink:0}
.wsp-est-delivery-pill strong{color:var(--lk-text)}
.wsp-ship-estimator{margin-top:6px;min-width:0}
.likadeo-cart-root .wsp-ship-est-toggle{display:inline-flex;align-items:center;gap:6px;background:none;border:none;padding:5px 0;font-size:13.5px;font-weight:600;color:var(--lk-gold);text-decoration:underline}
.wsp-ship-est-drawer{margin-top:10px;padding:14px;border-radius:10px;background:var(--lk-soft);border:1px solid var(--lk-border);display:flex;flex-direction:column;gap:9px}
.wsp-ship-est-drawer[hidden]{display:none}
.wsp-est-country,.wsp-est-postcode{width:100%;min-width:0;padding:10px 12px;border-radius:8px;border:1px solid var(--lk-border);background:var(--lk-card);color:var(--lk-text);font-size:13.5px;font-family:inherit;outline:none}
.wsp-est-zip-row{display:flex;gap:8px;min-width:0}
.likadeo-cart-root .wsp-est-calc-btn{padding:10px 16px;border-radius:8px;border:none;background:var(--lk-primary);color:#fff;font-size:13.5px;font-weight:600;white-space:nowrap}
.wsp-cart-pay-badges{display:flex;flex-wrap:wrap;justify-content:center;gap:7px;margin-top:16px}
.wsp-pay-pill{display:inline-flex;align-items:center;padding:4px 11px;border-radius:7px;border:1px solid var(--lk-border);background:var(--lk-soft);font-size:12px;font-weight:700;letter-spacing:.03em;color:var(--lk-muted)}

/* Ultra-Minimalist Carousel & Density System */
.wsp-sp-header-actions{display:flex;align-items:center;gap:8px;flex-shrink:0}
.wsp-sp-nav-arrows{display:inline-flex;align-items:center;gap:5px}
.likadeo-cart-root .wsp-sp-arrow{width:30px;height:30px;border-radius:50%;border:1px solid var(--lk-border);background:var(--lk-card);color:var(--lk-text);display:flex;align-items:center;justify-content:center;padding:0;transition:all .2s}
.likadeo-cart-root .wsp-sp-arrow:hover{border-color:var(--lk-gold);color:var(--lk-gold);transform:scale(1.04)}
.likadeo-cart-root.is-rtl .wsp-sp-arrow svg{transform:scaleX(-1)}
.wsp-sp-carousel-shell{position:relative;width:100%;max-width:100%;min-width:0;overflow:hidden}
.wsp-sp-track.is-carousel-track{display:flex;gap:14px;width:100%;max-width:100%;min-width:0;overflow-x:auto;scroll-snap-type:x mandatory;scroll-behavior:smooth;-webkit-overflow-scrolling:touch;scrollbar-width:none;padding-bottom:2px}
.wsp-sp-track.is-carousel-track::-webkit-scrollbar{display:none}
.wsp-sp-track.is-carousel-track .wsp-sp-card{flex:0 0 calc((100% - (14px * (var(--wsp-sp-cols-d,4) - 1))) / var(--wsp-sp-cols-d,4));scroll-snap-align:start;min-width:0}
.wsp-sp-section.is-layout-grid .wsp-sp-grid{grid-template-columns:repeat(var(--wsp-sp-cols-d,4),minmax(0,1fr))}
.wsp-sp-section.is-layout-compact_list .wsp-sp-grid{grid-template-columns:minmax(0,1fr);gap:10px}
.wsp-sp-section.is-layout-compact_list .wsp-sp-card{flex-direction:row;align-items:center;gap:12px}
.wsp-sp-section.is-layout-compact_list .wsp-sp-visual-wrap{width:64px;flex-shrink:0}
.wsp-sp-visual-wrap{position:relative}
.wsp-sp-card.has-alt-img .wsp-sp-visual img:first-child{transition:transform .35s ease,opacity .26s ease}
.wsp-sp-card.has-alt-img .wsp-sp-visual img.wsp-sp-img-alt,.wsp-sp-card.has-alt-img .wsp-sp-visual img:nth-child(2){position:absolute;inset:10px;width:calc(100% - 20px)!important;height:calc(100% - 20px)!important;max-width:calc(100% - 20px)!important;max-height:calc(100% - 20px)!important;opacity:0;pointer-events:none;z-index:1;transition:transform .35s ease,opacity .26s ease}
.wsp-sp-section.is-summary-compact .wsp-sp-card.has-alt-img .wsp-sp-visual img.wsp-sp-img-alt,.wsp-sp-section.is-summary-compact .wsp-sp-card.has-alt-img .wsp-sp-visual img:nth-child(2){inset:4px;width:calc(100% - 8px)!important;height:calc(100% - 8px)!important;max-width:calc(100% - 8px)!important;max-height:calc(100% - 8px)!important}
.wsp-sp-card.has-alt-img:not(.is-swatch-previewing) .wsp-sp-visual-wrap:hover .wsp-sp-visual img:first-child{opacity:0}
.wsp-sp-card.has-alt-img:not(.is-swatch-previewing) .wsp-sp-visual-wrap:hover .wsp-sp-visual img.wsp-sp-img-alt,.wsp-sp-card.has-alt-img:not(.is-swatch-previewing) .wsp-sp-visual-wrap:hover .wsp-sp-visual img:nth-child(2){opacity:1}
.wsp-qv-portal{position:fixed;inset:0;z-index:999999;pointer-events:none;margin:0!important;padding:0!important;max-width:none!important;width:100%!important;overflow:visible}
.wsp-qv-error{text-align:center;padding:34px 18px;display:flex;flex-direction:column;align-items:center;gap:14px;color:var(--lk-muted);font-size:14px}
.likadeo-cart-root .wsp-qv-error-link{display:inline-flex;align-items:center;justify-content:center;padding:10px 22px;border-radius:var(--lk-btn-radius,10px);background:var(--lk-primary);color:#fff!important;text-decoration:none!important;font-weight:600;font-size:13.5px}
.wsp-sp-sale-badge{position:absolute;top:7px;left:7px;z-index:2;padding:2px 7px;border-radius:6px;background:var(--lk-primary);color:#fff;font-size:10.5px;font-weight:700}
.likadeo-cart-root.is-rtl .wsp-sp-sale-badge{left:auto;right:7px}
.wsp-sp-float-actions{position:absolute;top:7px;right:7px;z-index:3;display:flex;flex-direction:column;gap:5px}
.likadeo-cart-root.is-rtl .wsp-sp-float-actions{right:auto;left:7px}
.wsp-sp-float-actions .wsp-sp-dismiss{position:static}
.likadeo-cart-root .wsp-sp-qv-btn{width:28px;height:28px;border-radius:50%;border:1px solid var(--lk-border);background:rgba(255,255,255,.92);color:var(--lk-text);display:flex;align-items:center;justify-content:center;padding:0;box-shadow:0 2px 8px rgba(0,0,0,.07);opacity:.82;transition:all .2s}
.wsp-sp-card:hover .wsp-sp-qv-btn,.wsp-sp-qv-btn:focus-visible{opacity:1;transform:translateY(-1px)}
@media (hover:none){.likadeo-cart-root .wsp-sp-qv-btn{opacity:1}}
.likadeo-cart-root .wsp-sp-qv-btn:hover{border-color:var(--lk-gold);color:var(--lk-gold);background:#fff}

/* Minimalist Showcase-Matched Swatches (Carousel & Quick View) */
.wsp-lk-sw-stack{display:flex;flex-direction:column;gap:5px;margin:2px 0 4px}
.wsp-lk-sw-row{display:flex;flex-wrap:wrap;align-items:center;gap:5px}
.likadeo-cart-root .wsp-lk-sw{position:relative;display:inline-flex;align-items:center;justify-content:center;padding:0;margin:0;border:1px solid rgba(17,17,17,.14);background:#fff;color:var(--lk-text);cursor:pointer;transition:transform .16s ease,border-color .16s ease,box-shadow .16s ease,background-color .16s ease;flex-shrink:0}
.likadeo-cart-root .wsp-lk-sw.is-image{width:24px;height:24px;border-radius:50%;padding:2px;background:#faf8f4;overflow:hidden}
.likadeo-cart-root .wsp-lk-sw.is-image img{width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;border-radius:50%;display:block}
.likadeo-cart-root .wsp-lk-sw.is-color{width:18px;height:18px;border-radius:50%;box-shadow:inset 0 0 0 1px rgba(0,0,0,.08)}
.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="gold"],.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="gelbgold"]{background:linear-gradient(135deg,#f6df98 0%,#d4af37 50%,#b2861c 100%)!important}
.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="silver"],.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="silber"]{background:linear-gradient(135deg,#f5f6f8 0%,#d0d4da 55%,#9fa6b2 100%)!important}
.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="rosegold"],.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="rose-gold"],.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="rosagold"]{background:linear-gradient(135deg,#f4d3c5 0%,#dca089 55%,#ba7961 100%)!important}
.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="bicolor"]{background:linear-gradient(135deg,#e3e6ea 0%,#e3e6ea 48%,#d4af37 52%,#d4af37 100%)!important}
.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="pearl-white"],.likadeo-cart-root .wsp-lk-sw.is-color[data-slug="pearl_white"]{background:radial-gradient(circle at 32% 30%,#ffffff 0%,#f5f0e8 60%,#dfd6c8 100%)!important}
.likadeo-cart-root .wsp-lk-sw.is-label{height:21px;min-width:26px;padding:0 7px;border-radius:5px;font-size:10.5px;font-weight:600;letter-spacing:.01em;background:var(--lk-soft);border-color:var(--lk-border)}
.likadeo-cart-root .wsp-lk-sw:hover{transform:translateY(-1px);border-color:var(--lk-gold)}
.likadeo-cart-root .wsp-lk-sw.is-image.is-selected{border-color:var(--lk-gold);box-shadow:0 0 0 1.5px var(--lk-gold)}
.likadeo-cart-root .wsp-lk-sw.is-color.is-selected{border-color:#fff;box-shadow:0 0 0 1.5px var(--lk-primary),inset 0 0 0 1px rgba(0,0,0,.1)}
.likadeo-cart-root .wsp-lk-sw.is-label.is-selected{background:var(--lk-primary);border-color:var(--lk-primary);color:#fff}
.likadeo-cart-root .wsp-lk-sw.is-oos{opacity:.36}
.likadeo-cart-root .wsp-lk-sw.is-image.is-oos::after,.likadeo-cart-root .wsp-lk-sw.is-color.is-oos::after{content:"";position:absolute;inset:2px;background:linear-gradient(to top right,transparent calc(50% - 1px),rgba(17,17,17,.65) 50%,transparent calc(50% + 1px));border-radius:50%;pointer-events:none}
.likadeo-cart-root .wsp-lk-sw.is-label.is-oos{text-decoration:line-through}
.likadeo-cart-root .wsp-lk-sw-more{height:20px;padding:0 6px;border-radius:999px;border:1px solid var(--lk-border);background:transparent;color:var(--lk-muted);font-size:10px;font-weight:600}
.likadeo-cart-root .wsp-lk-sw-more:hover{border-color:var(--lk-gold);color:var(--lk-gold)}
.wsp-qv-swatches{display:flex;flex-direction:column;gap:12px;margin:4px 0 16px;padding:12px 0;border-top:1px solid var(--lk-border);border-bottom:1px solid var(--lk-border)}
.wsp-qv-sw-group{display:flex;flex-direction:column;gap:7px}
.wsp-qv-sw-head{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--lk-muted)}
.wsp-qv-sw-head strong{color:var(--lk-text);font-weight:600}
.wsp-qv-sw-chosen{color:var(--lk-gold);font-weight:600}
.wsp-qv-swatches .wsp-lk-sw.is-image{width:34px;height:34px;padding:3px}
.wsp-qv-swatches .wsp-lk-sw.is-color{width:24px;height:24px}
.wsp-qv-swatches .wsp-lk-sw.is-label{height:30px;min-width:36px;padding:0 11px;border-radius:7px;font-size:12px}
.wsp-sp-rating{display:inline-flex;align-items:center;gap:3px;font-size:11.5px;font-weight:600;color:#d97706}
.wsp-sp-cta-row{margin-top:auto}
.wsp-sp-dots{display:flex;justify-content:center;gap:6px;margin-top:14px}
.likadeo-cart-root .wsp-sp-dot{width:7px;height:7px;border-radius:999px;border:none;padding:0;background:var(--lk-border);transition:all .25s}
.likadeo-cart-root .wsp-sp-dot.is-active{width:20px;background:var(--lk-gold)}

/* Spacious Editorial Card Density (Clean readable spacing — never cramped minimal clutter) */
.wsp-sp-section.is-density-ultra_minimal{border:1px solid var(--lk-border);background:var(--lk-card);padding:22px 24px;box-shadow:0 4px 22px rgba(0,0,0,.02)}
.wsp-sp-section.is-density-ultra_minimal .wsp-sp-card{border-color:var(--lk-border);background:var(--lk-card);padding:14px}
.wsp-sp-section.is-density-ultra_minimal .wsp-sp-card:hover{border-color:var(--lk-gold);box-shadow:0 6px 18px rgba(0,0,0,.04)}
.wsp-sp-section.is-density-ultra_minimal .wsp-sp-visual{border-radius:11px;border:1px solid var(--lk-border)}
.wsp-sp-section.is-density-ultra_minimal .wsp-sp-reason-pill{display:none}
.wsp-sp-section.is-density-ultra_minimal .wsp-sp-add-btn{border-color:var(--lk-primary);color:var(--lk-primary);background:transparent;border-radius:9px;font-size:14px;padding:10px 14px;min-height:40px}
.wsp-sp-section.is-density-ultra_minimal .wsp-sp-add-btn:hover{border-color:var(--lk-primary);background:var(--lk-primary);color:#fff}

/* Product Quick-View Popup Modal */
.wsp-qv-overlay{position:fixed;inset:0;z-index:99999;display:flex;align-items:center;justify-content:center;padding:18px;opacity:0;pointer-events:none;transition:opacity .25s ease}
.wsp-qv-overlay.is-open{opacity:1;pointer-events:auto}
.wsp-qv-overlay[hidden]{display:none}
.wsp-qv-backdrop{position:absolute;inset:0;background:rgba(15,15,15,.62);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px)}
.wsp-qv-dialog{position:relative;z-index:2;width:100%;max-width:880px;max-height:90vh;overflow-y:auto;background:var(--wsp-qv-bg,var(--lk-card,#ffffff));color:var(--lk-text);border:1px solid var(--lk-border);border-radius:20px;box-shadow:0 28px 70px rgba(0,0,0,.28);padding:28px;transform:translateY(12px) scale(.98);transition:transform .28s cubic-bezier(.16,1,.3,1)}
.wsp-qv-overlay.is-open .wsp-qv-dialog{transform:none}
.likadeo-cart-root .wsp-qv-close{position:sticky;top:0;float:right;z-index:5;width:34px;height:34px;border-radius:50%;border:1px solid var(--lk-border);background:var(--lk-card);color:var(--lk-text);display:flex;align-items:center;justify-content:center;padding:0;margin:-8px -8px 8px 8px}
.likadeo-cart-root.is-rtl .wsp-qv-close{float:left;margin:-8px 8px 8px -8px}
.likadeo-cart-root .wsp-qv-close:hover{border-color:var(--lk-gold);color:var(--lk-gold)}
.wsp-qv-loading{display:flex;align-items:center;justify-content:center;min-height:260px}
.wsp-qv-spinner{width:38px;height:38px;border:3px solid var(--lk-border);border-top-color:var(--lk-gold);border-radius:50%;animation:likadeoSpin .75s linear infinite}
.wsp-qv-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1.08fr);gap:28px;align-items:start}
.wsp-qv-media,.wsp-qv-info{min-width:0;max-width:100%}
.wsp-qv-main-img{position:relative;border-radius:16px;overflow:hidden;border:1px solid var(--lk-border);background:linear-gradient(160deg,#faf8f4 0%,#f4f1ea 100%);padding:18px;aspect-ratio:1/1;display:flex;align-items:center;justify-content:center}
.wsp-qv-main-img img{max-width:100%;max-height:100%;width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;display:block;transition:opacity .2s ease}
.wsp-qv-thumbs{display:flex;gap:8px;margin-top:10px;overflow-x:auto;padding-bottom:2px;max-width:100%}
.likadeo-cart-root .wsp-qv-thumb{width:58px;height:58px;padding:4px;border-radius:9px;overflow:hidden;border:1.5px solid var(--lk-border);background:#faf8f4;flex-shrink:0;display:flex;align-items:center;justify-content:center}
.likadeo-cart-root .wsp-qv-thumb.is-active{border-color:var(--lk-gold);box-shadow:0 0 0 1px var(--lk-gold)}
.wsp-qv-thumb img{width:100%;height:100%;object-fit:contain!important;mix-blend-mode:multiply;display:block}
.wsp-qv-cats{font-size:11.5px;font-weight:600;text-transform:uppercase;letter-spacing:.06em;color:var(--lk-gold);margin-bottom:4px}
.wsp-qv-title{font-size:21px;font-weight:700;margin:0 0 8px;line-height:1.3;color:var(--lk-text);overflow-wrap:break-word}
.wsp-qv-meta-line{display:flex;flex-wrap:wrap;align-items:center;gap:10px;font-size:12.5px;color:var(--lk-muted);margin-bottom:12px}
.wsp-qv-rating-badge{display:inline-flex;align-items:center;gap:4px;color:#d97706;font-weight:600}
.wsp-qv-stock-pill{padding:2px 8px;border-radius:999px;font-size:11.5px;font-weight:600;background:#ecfdf5;color:#065f46;border:1px solid #a7f3d0}
.wsp-qv-stock-pill.is-out{background:#fef2f2;color:#991b1b;border-color:#fecaca}
.wsp-qv-price-row{display:flex;flex-wrap:wrap;align-items:center;gap:10px;margin-bottom:14px}
.wsp-qv-price{font-size:21px;font-weight:800;color:var(--lk-text)}
.wsp-qv-pts-badge,.wsp-qv-ms-badge{padding:3px 9px;border-radius:999px;font-size:11.5px;font-weight:600;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--lk-gold)}
.wsp-qv-ms-badge{color:#059669;background:#ecfdf5;border-color:#a7f3d0}
.wsp-qv-desc{font-size:13.5px;line-height:1.65;color:var(--lk-muted);margin-bottom:14px;overflow-wrap:break-word}
.wsp-qv-specs{margin-bottom:16px;border:1px solid var(--lk-border);border-radius:10px;overflow:hidden;max-width:100%}
.wsp-qv-specs-title{padding:8px 12px;font-size:12px;font-weight:700;background:var(--lk-soft);border-bottom:1px solid var(--lk-border);color:var(--lk-text)}
.wsp-qv-specs table{width:100%;border-collapse:collapse;font-size:12.5px;table-layout:fixed}
.wsp-qv-specs th,.wsp-qv-specs td{padding:7px 12px;text-align:inherit;border-bottom:1px solid var(--lk-border);word-break:break-word}
.wsp-qv-specs tr:last-child th,.wsp-qv-specs tr:last-child td{border-bottom:none}
.wsp-qv-specs th{width:40%;color:var(--lk-muted);font-weight:500}
.wsp-qv-specs td{color:var(--lk-text);font-weight:600}
.wsp-qv-variants{margin-bottom:14px}
.wsp-qv-var-select{width:100%;padding:10px 12px;border-radius:10px;border:1px solid var(--lk-border);background:var(--lk-soft);color:var(--lk-text);font-size:13.5px;font-family:inherit;outline:none}
.wsp-qv-actions{display:flex;align-items:center;gap:10px;flex-wrap:wrap;margin-top:6px}
.wsp-qv-qty-box{display:inline-flex;align-items:center;border:1px solid var(--lk-border);border-radius:10px;background:var(--lk-soft);padding:2px}
.likadeo-cart-root .wsp-qv-qty-btn{width:34px;height:36px;border:none;background:var(--lk-card);color:var(--lk-text);border-radius:8px;font-size:16px;display:flex;align-items:center;justify-content:center}
.likadeo-cart-root .wsp-qv-qty-val{width:42px;height:36px;border:none;background:transparent;text-align:center;font-weight:700;color:var(--lk-text);font-size:14px}
.likadeo-cart-root .wsp-qv-submit-btn{flex:1;min-width:160px;padding:12px 20px;border:none;border-radius:var(--lk-btn-radius,10px);background:var(--lk-primary);color:#fff;font-size:14px;font-weight:600;transition:background .2s}
.likadeo-cart-root .wsp-qv-submit-btn:hover{background:var(--lk-primary-h)}
.wsp-qv-full-link{display:inline-block;margin-top:12px;font-size:13px;font-weight:600;color:var(--lk-gold);text-decoration:underline}

/* === Multistep Guided Cart Dedicated Architecture (Pure Focused Single-Stage Flow + Integrated Step 4 Ledger) === */
.likadeo-cart-root.is-multistep{max-width:min(var(--lk-max-w,1000px),1000px)}
.likadeo-cart-root.is-multistep .likadeo-cart-grid{grid-template-columns:minmax(0,1fr)!important;gap:0!important}
.likadeo-cart-root.is-multistep .likadeo-pane-inner{padding:clamp(22px,3vw,34px)}
.wsp-cart-stepper{margin-bottom:24px;padding:18px 22px;border-radius:var(--wsp-step-radius,16px);background:var(--wsp-step-bg,var(--lk-card));border:1px solid var(--lk-border);box-shadow:0 10px 30px rgba(0,0,0,.04);min-width:0;max-width:100%}
.wsp-stepper-track{display:flex;align-items:center;justify-content:space-between;gap:10px;min-width:0}
.likadeo-cart-root .wsp-step-tab{position:relative;display:flex;align-items:center;gap:11px;flex:1 1 0;min-width:0;padding:12px 15px;border-radius:var(--wsp-step-radius,14px);border:1px solid var(--lk-border);background:var(--lk-soft);color:var(--lk-text);text-align:start;transition:all .22s ease}
.likadeo-cart-root .wsp-step-tab:hover:not(.is-locked){border-color:var(--wsp-step-active,var(--lk-primary));transform:translateY(-1px)}
.likadeo-cart-root .wsp-step-tab.is-active{background:var(--wsp-step-active,var(--lk-primary));color:var(--wsp-step-active-txt,#ffffff);border-color:var(--wsp-step-active,var(--lk-primary));box-shadow:0 8px 22px rgba(0,0,0,.11)}
.likadeo-cart-root .wsp-step-tab.is-done{border-color:var(--wsp-step-done,var(--lk-success));background:var(--lk-card)}
.likadeo-cart-root .wsp-step-tab.is-locked{opacity:.52;cursor:not-allowed}
.wsp-step-badge{width:30px;height:30px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-size:13px;font-weight:700;flex-shrink:0;background:var(--lk-card);color:var(--lk-text);border:1px solid var(--lk-border);transition:all .2s}
.wsp-step-tab.is-active .wsp-step-badge{background:rgba(255,255,255,.2);color:var(--wsp-step-active-txt,#ffffff);border-color:rgba(255,255,255,.35)}
.wsp-step-tab.is-done .wsp-step-badge{background:var(--wsp-step-done,var(--lk-success));color:#ffffff;border-color:var(--wsp-step-done,var(--lk-success))}
.wsp-step-check{display:none;line-height:0}
.wsp-step-tab.is-done .wsp-step-num{display:none}
.wsp-step-tab.is-done .wsp-step-check{display:inline-flex}
.wsp-step-meta{display:flex;flex-direction:column;min-width:0;gap:1px}
.wsp-step-kicker{font-size:10.5px;font-weight:600;opacity:.72;text-transform:uppercase;letter-spacing:.03em;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wsp-step-title{font-size:13.5px;font-weight:700;line-height:1.25;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wsp-step-connector{flex:0 0 18px;height:2px;border-radius:99px;background:var(--wsp-step-line,var(--lk-border));transition:background .25s ease}
.wsp-step-connector.is-filled{background:var(--wsp-step-done,var(--lk-success))}
.wsp-stepper-meta-bar{display:flex;align-items:center;gap:12px;margin-top:12px;padding-top:10px;border-top:1px dashed var(--lk-border);font-size:12px;color:var(--lk-muted)}
.wsp-stepper-count-txt{font-weight:600;white-space:nowrap}
.wsp-stepper-mini-track{flex:1;height:5px;border-radius:99px;background:var(--lk-soft);overflow:hidden;border:1px solid var(--lk-border)}
.wsp-stepper-mini-fill{height:100%;border-radius:99px;background:var(--wsp-step-active,var(--lk-primary));transition:width .35s cubic-bezier(.4,0,.2,1)}
.wsp-stepper-pct-badge{font-weight:700;color:var(--wsp-step-active,var(--lk-primary));white-space:nowrap}
/* Stepper Variants */
.likadeo-cart-root.wsp-stepper-style-timeline_line{--wsp-step-bg:var(--lk-card)}
.likadeo-cart-root.wsp-stepper-style-timeline_line .wsp-stepper-track{gap:0}
.likadeo-cart-root.wsp-stepper-style-timeline_line .wsp-step-tab{background:transparent;border:none;border-radius:0;padding:8px 10px;flex-direction:column;align-items:center;text-align:center;gap:6px;box-shadow:none!important}
.likadeo-cart-root.wsp-stepper-style-timeline_line .wsp-step-tab.is-active{background:transparent;color:var(--wsp-step-active,var(--lk-primary))}
.likadeo-cart-root.wsp-stepper-style-timeline_line .wsp-step-tab.is-active .wsp-step-badge{background:var(--wsp-step-active,var(--lk-primary));color:var(--wsp-step-active-txt,#fff);border-color:var(--wsp-step-active,var(--lk-primary))}
.likadeo-cart-root.wsp-stepper-style-timeline_line .wsp-step-meta{align-items:center}
.likadeo-cart-root.wsp-stepper-style-timeline_line .wsp-step-connector{flex:1 1 28px;min-width:16px;margin-top:-20px}
.likadeo-cart-root.wsp-stepper-style-compact_cards .wsp-cart-stepper{padding:12px 14px}
.likadeo-cart-root.wsp-stepper-style-compact_cards .wsp-step-tab{padding:9px 12px;border-radius:10px}
.likadeo-cart-root.wsp-stepper-style-compact_cards .wsp-step-kicker{display:none}
.likadeo-cart-root.wsp-stepper-style-compact_cards .wsp-step-connector{flex-basis:10px}

/* Step Panels, Shipping Card & Live Footer Totals */
.wsp-step-panel[hidden]{display:none!important}
.wsp-step-panel.is-active{animation:wspStepFade .22s ease}
@keyframes wspStepFade{from{opacity:0;transform:translateY(5px)}to{opacity:1;transform:translateY(0)}}
.wsp-step-stack{display:flex;flex-direction:column;gap:16px}
.wsp-step-pairings-inline{margin-top:20px}
.wsp-step-subhead{display:flex;align-items:flex-start;gap:10px;margin-bottom:12px}
.wsp-step-subico{width:32px;height:32px;border-radius:9px;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--lk-gold);display:inline-flex;align-items:center;justify-content:center;flex-shrink:0}
.wsp-step-subhead strong{display:block;font-size:14.5px;font-weight:700;color:var(--lk-text)}
.wsp-step-subhead small{display:block;font-size:12px;color:var(--lk-muted);margin-top:2px}
.wsp-step-ship-card{padding:18px 20px;border-radius:14px;border:1px solid var(--lk-border);background:var(--lk-soft)}
.wsp-step-ship-card .likadeo-ship-wrap{padding-bottom:0;border-bottom:none}
.wsp-ms-rewards-booster{margin:0}

/* Quick Notes & Order Note Drawer */
.wsp-note-field-row{display:flex;gap:10px;align-items:stretch;width:100%}
.wsp-cart-note-drawer{flex-direction:column;align-items:stretch}
.wsp-quick-notes-bar{display:flex;flex-wrap:wrap;align-items:center;gap:6px;margin-top:4px}
.wsp-quick-notes-lbl{font-size:11.5px;font-weight:600;color:var(--lk-muted)}
.likadeo-cart-root .wsp-quick-note-chip{padding:5px 10px;border-radius:999px;border:1px dashed var(--lk-border);background:var(--lk-soft);color:var(--lk-text);font-size:11.5px;font-weight:600;transition:all .18s}
.likadeo-cart-root .wsp-quick-note-chip:hover{border-color:var(--lk-gold);color:var(--lk-gold)}

/* Step Footer Controls & Live Total Pill */
.wsp-step-footer{display:flex;align-items:center;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-top:24px;padding-top:18px;border-top:1px solid var(--lk-border)}
.wsp-step-footer-left,.wsp-step-footer-right{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.wsp-ms-footer-summary{display:inline-flex;align-items:baseline;gap:8px;padding:8px 14px;border-radius:11px;background:var(--lk-soft);border:1px solid var(--lk-border);font-size:13px}
.wsp-ms-foot-lbl{color:var(--lk-muted);font-weight:500}
.wsp-ms-foot-val{font-size:15px;font-weight:800;color:var(--lk-text)}
.likadeo-cart-root .wsp-step-prev-btn{display:inline-flex;align-items:center;gap:8px;padding:11px 16px;border-radius:var(--lk-btn-radius,12px);border:1px solid var(--lk-border);background:var(--lk-soft);color:var(--lk-text);font-size:13.5px;font-weight:600;transition:all .2s}
.likadeo-cart-root .wsp-step-prev-btn:hover{border-color:var(--lk-text)}
.likadeo-cart-root.is-rtl .wsp-step-prev-btn svg,.likadeo-cart-root.is-rtl .wsp-step-next-btn svg,.likadeo-cart-root.is-rtl .wsp-summary-step-next svg{transform:scaleX(-1)}
.likadeo-cart-root .wsp-step-skip-review-btn{background:none;border:none;color:var(--lk-muted);font-size:12.5px;font-weight:600;text-decoration:underline;padding:6px 8px}
.likadeo-cart-root .wsp-step-skip-review-btn:hover{color:var(--lk-gold)}
.likadeo-cart-root .wsp-step-next-btn{display:inline-flex;align-items:center;justify-content:center;gap:9px;padding:13px 24px;border:none;border-radius:var(--lk-btn-radius,12px);background:var(--wsp-step-active,var(--lk-primary));color:var(--wsp-step-active-txt,#ffffff);font-size:14px;font-weight:600;box-shadow:0 8px 20px rgba(0,0,0,.09);transition:all .22s}
.likadeo-cart-root .wsp-step-next-btn:hover{filter:brightness(1.07);transform:translateY(-1px)}
.likadeo-cart-root .wsp-summary-step-next[hidden],.likadeo-cart-root .wsp-summary-pay-cta[hidden]{display:none!important}

/* Step 4 Final Pre-Checkout Review, Integrated Order Ledger & Mandatory Confirmation Gate */
.wsp-review-shell{display:flex;flex-direction:column;gap:18px}
.wsp-review-header{display:flex;align-items:center;gap:12px}
.wsp-review-ico{width:42px;height:42px;border-radius:12px;background:var(--lk-soft);border:1px solid var(--lk-border);color:var(--wsp-step-done,var(--lk-success));display:flex;align-items:center;justify-content:center;flex-shrink:0}
.wsp-review-title{margin:0;font-size:19px;font-weight:700;color:var(--lk-text)}
.wsp-review-sub{margin:3px 0 0;font-size:13px;color:var(--lk-muted)}
.wsp-readiness-card{padding:14px 18px;border-radius:13px;background:var(--lk-soft);border:1px solid var(--lk-border)}
.wsp-readiness-title{font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--lk-muted);margin-bottom:10px}
.wsp-readiness-grid{display:flex;flex-wrap:wrap;gap:8px}
.wsp-ready-pill{display:inline-flex;align-items:center;gap:6px;padding:6px 12px;border-radius:999px;font-size:12px;font-weight:600;border:1px solid transparent}
.wsp-ready-pill.is-ok{background:#ecfdf5;border-color:#a7f3d0;color:#065f46}
.wsp-ready-pill.is-warn{background:#fef2f2;border-color:#fecaca;color:#b91c1c}
.wsp-review-stage-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,350px);gap:18px;align-items:start}
.wsp-review-cards-col,.wsp-review-ledger-col{min-width:0}
.wsp-review-matrix{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px}
.wsp-rv-card{padding:15px 17px;border-radius:14px;border:1px solid var(--lk-border);background:var(--lk-card);display:flex;flex-direction:column;gap:10px}
.wsp-rv-card.wsp-rv-items-card{grid-column:1 / -1}
.wsp-rv-card-head{display:flex;align-items:center;justify-content:space-between;gap:10px;padding-bottom:8px;border-bottom:1px solid var(--lk-border)}
.wsp-rv-card-head strong{font-size:13.5px;font-weight:700;color:var(--lk-text)}
.likadeo-cart-root .wsp-rv-edit-btn{padding:4px 10px;border-radius:7px;border:1px solid var(--lk-border);background:var(--lk-soft);color:var(--lk-gold);font-size:11.5px;font-weight:600}
.likadeo-cart-root .wsp-rv-edit-btn:hover{border-color:var(--lk-gold)}
.wsp-rv-items-mini{display:flex;flex-direction:column;gap:9px}
.wsp-rv-mini-row{display:flex;align-items:center;gap:10px}
.wsp-rv-mini-thumb{width:42px;height:42px;border-radius:9px;background:var(--lk-soft);border:1px solid var(--lk-border);padding:3px;flex-shrink:0;overflow:hidden}
.wsp-rv-mini-thumb img{width:100%;height:100%;object-fit:contain!important;display:block}
.wsp-rv-mini-name{flex:1;min-width:0;display:flex;align-items:baseline;gap:6px;font-size:13px;font-weight:600}
.wsp-rv-mini-name span{white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.wsp-rv-mini-name small{color:var(--lk-muted);flex-shrink:0}
.wsp-rv-mini-price{font-size:13px;font-weight:700;white-space:nowrap}
.wsp-rv-kv{display:flex;flex-direction:column;gap:7px;font-size:12.5px;color:var(--lk-muted)}
.wsp-rv-kv strong{color:var(--lk-text)}
.wsp-ms-ledger-card{padding:18px 20px;border-radius:16px;background:var(--lk-soft);border:1px solid var(--lk-border);display:flex;flex-direction:column;gap:14px}
.wsp-ms-ledger-head h3{margin:0;padding-bottom:12px;border-bottom:1px solid var(--lk-border);font-size:16.5px;font-weight:700;color:var(--lk-text)}
.wsp-ms-ledger-table{margin-bottom:2px}
.wsp-ms-ledger-ship-name{display:block;font-size:11.5px;color:var(--lk-muted);margin-top:2px}
.wsp-ms-ledger-trust{margin-top:4px;padding-top:14px;display:grid;grid-template-columns:1fr;gap:10px}
.wsp-final-confirm-box{padding:18px 20px;border-radius:14px;background:var(--wsp-confirm-bg,var(--lk-soft));border:1.5px solid var(--wsp-confirm-border,var(--lk-border));display:flex;flex-direction:column;gap:14px;transition:border-color .22s,box-shadow .22s}
.wsp-final-confirm-box.is-checked{border-color:var(--wsp-step-done,var(--lk-success));box-shadow:0 8px 24px rgba(5,150,105,.09)}
.wsp-final-confirm-box.is-error{border-color:var(--lk-danger)!important;animation:wspShake .36s ease}
@keyframes wspShake{0%,100%{transform:translateX(0)}25%{transform:translateX(-5px)}75%{transform:translateX(5px)}}
.wsp-confirm-check-label{display:flex;align-items:flex-start;gap:11px;cursor:pointer;font-size:13.5px;font-weight:600;line-height:1.5;color:var(--lk-text)}
.wsp-final-confirm-cb{position:absolute;opacity:0;width:1px;height:1px}
.wsp-confirm-box-tick{width:22px;height:22px;border-radius:7px;border:2px solid var(--wsp-confirm-border,var(--lk-border));background:var(--lk-card);color:#ffffff;display:inline-flex;align-items:center;justify-content:center;flex-shrink:0;margin-top:1px;transition:all .18s}
.wsp-confirm-box-tick svg{opacity:0;transform:scale(.7);transition:all .16s}
.wsp-final-confirm-cb:checked + .wsp-confirm-box-tick{background:var(--wsp-step-done,var(--lk-success));border-color:var(--wsp-step-done,var(--lk-success))}
.wsp-final-confirm-cb:checked + .wsp-confirm-box-tick svg{opacity:1;transform:scale(1)}
.wsp-confirm-error-msg{padding:9px 12px;border-radius:9px;background:#fef2f2;border:1px solid #fecaca;color:#b91c1c;font-size:12.5px;font-weight:600}
.wsp-confirm-error-msg[hidden]{display:none}
.wsp-confirm-actions-row{display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap}
.likadeo-cart-root .wsp-confirm-pay-btn{width:auto;flex:1;min-width:220px}
/* Obsidian VIP Dark Overrides for Multistep */
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-ready-pill.is-ok{background:#12241c;border-color:#065f46;color:#6ee7b7}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-step-next-btn{color:#181715;font-weight:700}

/* === Complete Multi-Viewport Responsive Architecture (Desktop -> Tablet -> Mobile) === */
@media (max-width:1199px){
  .likadeo-cart-root{--lk-sum-w:clamp(300px,34vw,370px);--lk-gap:22px;--lk-pad:22px}
  .likadeo-pane-inner,.likadeo-summary-card{padding:clamp(18px,2.4vw,var(--lk-pad))}
  .likadeo-item-card{gap:14px;padding:18px 0}
  .likadeo-item-controls{gap:12px}
  .likadeo-item-line-total{min-width:74px;font-size:15px}
}
@media (max-width:1024px){
  .likadeo-cart-root{--lk-pad:20px;--lk-img:74px;max-width:100%!important;margin:14px auto 44px}
  .likadeo-cart-grid,.wsp-review-stage-grid{grid-template-columns:minmax(0,1fr)!important;gap:22px!important}
  .likadeo-cart-root.is-sticky .likadeo-cart-summary-pane{position:static!important;width:100%}
  .wsp-sp-track.is-carousel-track .wsp-sp-card{flex:0 0 calc((100% - (14px * (var(--wsp-sp-cols-t,3) - 1))) / var(--wsp-sp-cols-t,3))}
  .wsp-sp-section.is-layout-grid .wsp-sp-grid{grid-template-columns:repeat(var(--wsp-sp-cols-t,3),minmax(0,1fr))}
}
@media (max-width:860px){
  .wsp-cart-unified-bar.is-dual{grid-template-columns:minmax(0,1fr)}
  .wsp-cart-unified-bar.is-dual .wsp-unified-cell + .wsp-unified-cell{border-inline-start:none;border-top:1px dashed var(--lk-border)}
}
@media (max-width:991px){
  .likadeo-cart-root.likadeo-has-mobile-bar{padding-bottom:96px}
  .likadeo-mobile-bar{display:flex;position:fixed;left:0;right:0;bottom:var(--lk-bar-bottom);width:100%;max-width:100vw;box-sizing:border-box;z-index:99;background:var(--lk-card);border-top:1px solid var(--lk-border);box-shadow:0 -6px 24px rgba(0,0,0,.08);padding:12px 16px calc(12px + env(safe-area-inset-bottom,0px));gap:12px;align-items:center;justify-content:space-between}
  .likadeo-mobile-total{display:flex;flex-direction:column;font-size:12px;color:var(--lk-muted);line-height:1.3;min-width:0}
  .likadeo-mobile-total strong{font-size:17px;color:var(--lk-text);white-space:nowrap}
  .likadeo-mobile-total small,.likadeo-mobile-total .includes_tax{display:none}
  .likadeo-cart-root .likadeo-cta-mobile{width:auto;flex:1;max-width:250px;min-height:44px;padding:12px 16px;box-shadow:none}
}
@media (max-width:767px){
  .likadeo-cart-root{--lk-pad:18px;--lk-img:74px;margin:10px auto 32px;padding-inline:10px}
  .elementor-widget-likadeo_luxury_cart .likadeo-cart-root{padding-inline:0}
  .likadeo-pane-inner,.likadeo-summary-card,.wsp-saved-later-wrap{padding:min(var(--lk-pad,20px),20px)!important;border-radius:14px}
  .wsp-sp-section:not(.is-density-ultra_minimal),.wsp-sp-section.is-density-ultra_minimal{padding:min(var(--lk-pad,20px),20px)!important;border-radius:14px}
  .likadeo-notices-box{margin-bottom:14px}
  .likadeo-notice{padding:12px 14px;font-size:14px}
  .wsp-cart-unified-bar{margin-bottom:16px;border-radius:14px}
  .wsp-unified-cell{padding:13px 16px}
  .wsp-unified-cell .likadeo-shipping-bar-header{gap:8px;align-items:flex-start;margin-bottom:7px}
  .wsp-unified-cell .likadeo-shipping-msg{gap:8px;font-size:13.5px;line-height:1.45}
  .wsp-unified-cell .likadeo-shipping-percent{font-size:12.5px}
  .wsp-ms-steps{gap:7px 12px;margin-top:9px;padding-top:8px}
  .wsp-ms-step{font-size:12.5px}
  .wsp-unified-loyalty .wsp-cart-top-progress-head{gap:8px;margin-bottom:7px}
  .wsp-unified-loyalty .wsp-cart-top-progress-title{font-size:13.5px;line-height:1.45}
  .wsp-unified-loyalty .wsp-cart-top-progress-pill{max-width:100%;overflow:hidden;text-overflow:ellipsis;font-size:12.5px}
  .wsp-unified-loyalty .wsp-cart-top-progress-foot{flex-direction:column;align-items:stretch;gap:8px}
  .wsp-unified-loyalty .wsp-cart-instant-redeem-btn{width:100%;text-align:center;justify-content:center;padding:8px 14px;font-size:13px}
  .likadeo-cart-root .likadeo-pane-inner>.wsp-cart-top-progress-wrap .wsp-cart-top-progress-foot{flex-direction:column;align-items:stretch;gap:8px}
  .likadeo-cart-root .likadeo-pane-inner>.wsp-cart-top-progress-wrap .wsp-cart-instant-redeem-btn{width:100%;text-align:center;justify-content:center}
  .likadeo-cart-root .wsp-cart-loyalty-banner{padding:12px 14px;font-size:13.5px;line-height:1.5;align-items:flex-start;margin-bottom:14px}
  .likadeo-pane-head{flex-wrap:wrap;gap:10px;padding-bottom:14px;margin-bottom:0}
  .likadeo-main-title{font-size:21px;flex:1 1 auto}
  .likadeo-badge-count{font-size:14.5px}
  .wsp-pane-head-actions{gap:10px;max-width:100%}
  .likadeo-cart-root .wsp-share-bag-btn{font-size:13px;padding:6px 12px}
  .wsp-cart-reserve-bar{flex-wrap:wrap;gap:6px 9px;padding:10px 0;font-size:13px;line-height:1.45}
  .wsp-reserve-timer{margin-inline-start:auto}
  .likadeo-item-card{grid-template-columns:min(var(--lk-img,74px),74px) minmax(0,1fr);align-items:start;gap:10px 14px;padding:18px 0}
  .likadeo-item-visual{grid-column:1;grid-row:1;width:min(var(--lk-img,74px),74px);height:min(var(--lk-img,74px),74px)}
  .likadeo-item-details{grid-column:2;grid-row:1;flex:none;width:100%;min-width:0}
  .likadeo-item-name{font-size:15.5px;margin-bottom:5px}
  .likadeo-item-variations,.likadeo-item-sku,.likadeo-item-single-rate{font-size:13.5px}
  .wsp-item-inline-actions{grid-column:1 / -1;grid-row:2;display:flex;flex-wrap:wrap;align-items:center;gap:8px;width:100%;margin-top:4px}
  .likadeo-cart-root .wsp-inline-act{font-size:13px;padding:7px 12px;min-height:34px;gap:6px;white-space:nowrap;flex:0 0 auto;background:var(--lk-soft);border:1px solid var(--lk-border);border-radius:8px;justify-content:center}
  .likadeo-cart-root .wsp-inline-act svg{width:14px;height:14px}
  .likadeo-item-controls{grid-column:1 / -1;grid-row:3;width:100%;justify-content:space-between;gap:12px;margin-top:4px;padding-top:11px;border-top:1px dashed var(--lk-border)}
  .likadeo-cart-root .likadeo-step-btn{width:36px;height:34px}
  .likadeo-cart-root input.likadeo-step-input{width:36px;height:34px;font-size:14.5px}
  .likadeo-item-line-total{min-width:0;margin-inline-start:auto;text-align:end;font-size:16px}
  .wsp-saved-later-wrap{margin-top:18px}
  .wsp-saved-card{flex-wrap:wrap;gap:10px 12px;padding:12px}
  .wsp-saved-thumb{width:56px;height:56px}
  .wsp-saved-meta{flex:1 1 calc(100% - 72px)}
  .wsp-saved-actions{width:100%;display:flex;gap:8px}
  .likadeo-cart-root .wsp-saved-move-btn{flex:1;min-height:38px;text-align:center;font-size:13.5px}
  .likadeo-cart-root .wsp-saved-remove-btn{width:38px;height:38px}
  .likadeo-cart-root .wsp-cart-gift-head{flex-wrap:wrap;padding:13px 15px;gap:10px}
  .wsp-cart-gift-copy{flex:1 1 calc(100% - 54px)}
  .wsp-cart-gift-toggle-pill{margin-inline-start:auto}
  .wsp-cart-gift-drawer{padding:13px 15px 15px}
  .wsp-cart-gift-options{grid-template-columns:minmax(0,1fr)}
  .wsp-cgw-actions{flex-wrap:wrap}
  .likadeo-cart-root .wsp-cgw-apply-btn{flex:1 1 180px;min-height:42px;font-size:14px}
  .likadeo-coupon-drawer{margin-top:18px;padding-top:18px}
  .wsp-cart-note-drawer{flex-direction:column;align-items:stretch;gap:8px}
  .likadeo-cart-root .wsp-cart-note-save{width:100%;min-height:42px;font-size:14px}
  .wsp-sp-section{margin-top:20px}
  .wsp-sp-header{flex-wrap:wrap;gap:10px;margin-bottom:14px}
  .wsp-sp-title{font-size:17.5px}
  .wsp-sp-header-actions{flex-wrap:wrap;gap:8px}
  .wsp-sp-tabs{flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none;-webkit-overflow-scrolling:touch;padding-bottom:4px;margin-bottom:14px}
  .wsp-sp-tabs::-webkit-scrollbar{display:none}
  .likadeo-cart-root .wsp-sp-tab{flex-shrink:0;white-space:nowrap;font-size:13px;padding:6px 12px}
  .likadeo-summary-heading{font-size:18.5px;margin-bottom:16px;padding-bottom:13px}
  .likadeo-summary-table{gap:14px;margin-bottom:20px}
  .likadeo-summary-row{font-size:15px}
  .likadeo-total-amount{font-size:20.5px}
  .likadeo-ship-option{padding:11px 13px;gap:9px;font-size:14px}
  .wsp-est-zip-row{flex-wrap:wrap}
  .wsp-est-postcode{flex:1 1 140px}
  .likadeo-cart-root .wsp-est-calc-btn{flex:1 1 auto;min-height:40px;font-size:13.5px}
  .wsp-sb-row{flex-wrap:wrap;gap:10px}
  .likadeo-cart-root .wsp-sb-btn{width:100%!important;flex:1 0 100%;margin-top:2px!important;min-height:38px;font-size:13.5px!important}
  .likadeo-trust-signals{margin-top:22px;padding-top:18px;display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
  .likadeo-trust-unit{gap:11px;align-items:flex-start}
  .likadeo-trust-ico{width:38px;height:38px}
  .wsp-qv-overlay{padding:10px}
  .wsp-qv-dialog{padding:16px;border-radius:16px;max-height:92dvh}
  .likadeo-cart-root .wsp-qv-close{position:sticky;top:0;width:32px;height:32px;margin:-4px -4px 8px 8px}
  .likadeo-cart-root.is-rtl .wsp-qv-close{margin:-4px 8px 8px -4px}
  .wsp-qv-grid{grid-template-columns:minmax(0,1fr);gap:14px}
  .wsp-qv-main-img{aspect-ratio:auto;height:230px;max-height:240px;padding:10px}
  .wsp-qv-title{font-size:18px}
  .wsp-qv-price{font-size:18.5px}
  .wsp-qv-specs th{width:44%}
  .wsp-qv-specs th,.wsp-qv-specs td{padding:6px 9px;font-size:12px}
  .likadeo-cart-root .wsp-qv-thumb{width:48px;height:48px}
}
@media (max-width:640px){
  .likadeo-coupon-field-wrap{flex-direction:column;gap:9px}
  .likadeo-coupon-ico{top:23px;transform:translateY(-50%)}
  .likadeo-cart-root input.likadeo-coupon-code{width:100%;height:46px;font-size:14.5px}
  .likadeo-cart-root .likadeo-coupon-apply-btn{width:100%;padding:12px 16px;min-height:44px;font-size:14.5px}
  .wsp-avail-coupons{gap:8px}
  .likadeo-cart-root .wsp-cpn-chip{font-size:12.5px;padding:6px 11px;max-width:100%;flex-wrap:wrap}
  .wsp-sp-track.is-carousel-track{gap:12px}
  .wsp-sp-track.is-carousel-track .wsp-sp-card{flex:0 0 calc((100% - (12px * (var(--wsp-sp-cols-m,2) - 1))) / var(--wsp-sp-cols-m,2))}
  .wsp-sp-section.is-layout-grid .wsp-sp-grid{grid-template-columns:repeat(var(--wsp-sp-cols-m,2),minmax(0,1fr));gap:12px}
  .wsp-sp-card{padding:11px;gap:8px}
  .wsp-sp-visual{padding:8px;border-radius:10px}
  .wsp-sp-name{font-size:14px;line-height:1.4}
  .wsp-sp-price{font-size:14px}
  .likadeo-cart-root .wsp-sp-add-btn{font-size:13px;padding:8px 10px;min-height:38px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
  .likadeo-empty-card{padding:44px 18px;border-radius:14px}
  .likadeo-empty-title{font-size:21px}
  .wsp-cart-stepper{padding:12px 14px;margin-bottom:16px}
  .wsp-stepper-track{overflow-x:auto;scrollbar-width:none;-webkit-overflow-scrolling:touch;gap:8px;padding-bottom:2px}
  .wsp-stepper-track::-webkit-scrollbar{display:none}
  .likadeo-cart-root .wsp-step-tab{flex:0 0 auto;padding:9px 12px;gap:8px}
  .wsp-step-connector{display:none}
  .wsp-step-title{font-size:13.5px}
  .wsp-review-matrix{grid-template-columns:minmax(0,1fr)}
  .wsp-note-field-row{flex-direction:column}
  .wsp-step-footer{flex-direction:column-reverse;align-items:stretch}
  .wsp-step-footer-left,.wsp-step-footer-right{width:100%;justify-content:space-between}
  .wsp-ms-footer-summary{width:100%;justify-content:space-between}
  .likadeo-cart-root .wsp-step-next-btn,.likadeo-cart-root .wsp-confirm-pay-btn{width:100%}
}
@media (max-width:480px){
  .likadeo-trust-signals{grid-template-columns:minmax(0,1fr);gap:12px}
  .wsp-qv-actions{flex-wrap:wrap}
  .likadeo-cart-root .wsp-qv-submit-btn{flex:1 0 100%;min-width:0;min-height:44px}
  .likadeo-mobile-bar{padding:11px 14px calc(11px + env(safe-area-inset-bottom,0px));gap:10px}
  .likadeo-mobile-total strong{font-size:16.5px}
  .likadeo-cart-root .likadeo-cta-mobile{padding:12px 16px;font-size:14.5px;max-width:none}
  .wsp-sp-section.is-summary-compact .wsp-sp-card{flex-wrap:wrap;gap:10px}
}
@media (max-width:380px){
  .likadeo-cart-root{padding-inline:6px}
  .likadeo-item-card{grid-template-columns:64px minmax(0,1fr);gap:8px 12px}
  .likadeo-item-visual{width:64px!important;height:64px!important}
  .likadeo-cart-root .wsp-inline-act{font-size:12px;padding:6px 9px}
  .wsp-sp-track.is-carousel-track .wsp-sp-card{flex:0 0 78%}
  .wsp-sp-section.is-layout-grid .wsp-sp-grid{grid-template-columns:minmax(0,1fr)}
  .likadeo-mobile-bar{padding:10px 12px calc(10px + env(safe-area-inset-bottom,0px));gap:8px}
  .likadeo-mobile-total strong{font-size:15.5px}
  .likadeo-cart-root .likadeo-cta-mobile{padding:11px 13px;font-size:14px}
}

/* === Theme-Safe Button, Link & Hover Isolation (Overrides WoodMart / Elementor Global Hover Styles) === */
.likadeo-cart-root a:not(.likadeo-cta-checkout):not(.likadeo-btn-shop):not(.likadeo-xs-add):not(.wsp-sp-add-btn):not(.wsp-qv-error-link){
  transition:color .18s ease,text-decoration-color .18s ease,opacity .18s ease!important;
}
.likadeo-cart-root a:not(.likadeo-cta-checkout):not(.likadeo-btn-shop):not(.likadeo-xs-add):not(.wsp-sp-add-btn):not(.wsp-qv-error-link):hover{
  color:var(--lk-gold)!important;
  background-color:transparent!important;
  text-decoration:underline!important;
  text-decoration-color:var(--lk-gold)!important;
  text-underline-offset:3px!important;
}
.likadeo-cart-root .likadeo-item-visual a:hover,
.likadeo-cart-root .likadeo-xs-img:hover,
.likadeo-cart-root .wsp-sp-visual:hover,
.likadeo-cart-root .wsp-sb-thumb:hover,
.likadeo-cart-root .wsp-saved-thumb:hover{text-decoration:none!important}
.likadeo-cart-root .likadeo-continue-link{color:var(--lk-text)!important;text-decoration:underline!important;text-decoration-color:rgba(179,142,93,.45)!important;text-underline-offset:3px!important}
.likadeo-cart-root .likadeo-continue-link:hover{color:var(--lk-gold)!important;text-decoration-color:var(--lk-gold)!important}
.likadeo-cart-root .likadeo-cta-checkout,
.likadeo-cart-root .likadeo-coupon-apply-btn,
.likadeo-cart-root .likadeo-btn-shop,
.likadeo-cart-root .wsp-step-next-btn,
.likadeo-cart-root .wsp-cgw-apply-btn,
.likadeo-cart-root .wsp-est-calc-btn,
.likadeo-cart-root .wsp-qv-submit-btn,
.likadeo-cart-root .wsp-qv-error-link{
  border:1px solid var(--lk-primary)!important;
  background-color:var(--lk-primary)!important;
  color:#ffffff!important;
  text-decoration:none!important;
  transition:background-color .2s ease,border-color .2s ease,color .2s ease,transform .18s ease,box-shadow .2s ease!important;
}
.likadeo-cart-root .likadeo-cta-checkout:hover,
.likadeo-cart-root .likadeo-coupon-apply-btn:hover,
.likadeo-cart-root .likadeo-btn-shop:hover,
.likadeo-cart-root .wsp-step-next-btn:hover,
.likadeo-cart-root .wsp-cgw-apply-btn:hover,
.likadeo-cart-root .wsp-est-calc-btn:hover,
.likadeo-cart-root .wsp-qv-submit-btn:hover,
.likadeo-cart-root .wsp-qv-error-link:hover{
  background-color:var(--lk-gold)!important;
  background-image:linear-gradient(135deg,var(--lk-primary) 0%,var(--lk-gold) 135%)!important;
  border-color:var(--lk-gold)!important;
  color:#ffffff!important;
  text-decoration:none!important;
  transform:translateY(-1px)!important;
  box-shadow:0 10px 26px rgba(17,17,17,.16)!important;
  opacity:1!important;
}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-cta-checkout,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-coupon-apply-btn,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-step-next-btn,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-cgw-apply-btn,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-qv-submit-btn,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-cta-checkout:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-coupon-apply-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-step-next-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-cgw-apply-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-qv-submit-btn:hover{
  color:#181715!important;
}
.likadeo-cart-root .likadeo-step-btn,
.likadeo-cart-root .wsp-qv-qty-btn{
  background-color:var(--lk-card)!important;
  color:var(--lk-text)!important;
  border:1px solid transparent!important;
}
.likadeo-cart-root .likadeo-step-btn:hover,
.likadeo-cart-root .wsp-qv-qty-btn:hover{
  background-color:var(--lk-primary)!important;
  border-color:var(--lk-primary)!important;
  color:#ffffff!important;
}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-step-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-qv-qty-btn:hover{
  color:#181715!important;
}
.likadeo-cart-root .wsp-sp-add-btn,
.likadeo-cart-root .likadeo-xs-add,
.likadeo-cart-root .wsp-saved-move-btn{
  background-color:transparent!important;
  color:var(--lk-primary)!important;
  border:1px solid var(--lk-primary)!important;
  text-decoration:none!important;
}
.likadeo-cart-root .wsp-sp-add-btn:hover,
.likadeo-cart-root .likadeo-xs-add:hover,
.likadeo-cart-root .wsp-saved-move-btn:hover,
.likadeo-cart-root button.wsp-cpn-chip.is-ready:hover{
  background-color:var(--lk-primary)!important;
  border-color:var(--lk-primary)!important;
  color:#ffffff!important;
  text-decoration:none!important;
  transform:translateY(-1px);
  box-shadow:0 6px 16px rgba(17,17,17,.10)!important;
}
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-sp-add-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .likadeo-xs-add:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip .wsp-saved-move-btn:hover,
.likadeo-cart-root.wsp-cart-preset-obsidian_vip button.wsp-cpn-chip.is-ready:hover{
  color:#181715!important;
}
.likadeo-cart-root .wsp-step-prev-btn:hover,
.likadeo-cart-root .wsp-cart-note-save:hover,
.likadeo-cart-root .wsp-share-bag-btn:hover,
.likadeo-cart-root .wsp-sp-more-btn:hover,
.likadeo-cart-root .wsp-sp-arrow:hover,
.likadeo-cart-root .wsp-rv-edit-btn:hover,
.likadeo-cart-root .wsp-quick-note-chip:hover,
.likadeo-cart-root .wsp-sp-tab:not(.is-active):hover{
  background-color:var(--lk-card)!important;
  border-color:var(--lk-gold)!important;
  color:var(--lk-gold)!important;
}
.likadeo-cart-root .likadeo-clear-btn:hover,
.likadeo-cart-root .likadeo-item-remove:hover,
.likadeo-cart-root .wsp-saved-remove-btn:hover,
.likadeo-cart-root .wsp-sp-dismiss:hover,
.likadeo-cart-root .wsp-cgw-remove-btn:hover,
.likadeo-cart-root .likadeo-coupon-discard:hover{
  color:var(--lk-danger)!important;
  background-color:#fef2f2!important;
  border-color:#fecaca!important;
}
.likadeo-cart-root .likadeo-clear-btn:hover,
.likadeo-cart-root .wsp-cgw-remove-btn:hover,
.likadeo-cart-root .likadeo-coupon-discard:hover{
  background-color:transparent!important;
  border-color:transparent!important;
}
.likadeo-cart-root .wsp-cart-note-toggle:hover,
.likadeo-cart-root .wsp-inline-act:hover,
.likadeo-cart-root .wsp-ship-est-toggle:hover,
.likadeo-cart-root .wsp-sp-reset-btn:hover,
.likadeo-cart-root .wsp-step-skip-review-btn:hover{
  background-color:transparent!important;
  color:var(--lk-gold)!important;
}
.likadeo-cart-root .likadeo-ship-option:hover:not(.is-active):not(.is-single){
  border-color:var(--lk-gold)!important;
  background-color:var(--lk-card)!important;
}
CSS;
	}

	/**
	 * Luxury Cart JS + Self-Replenishing Smart Pairings, Variant Quick-Add & Conversion Handlers.
	 */
	public static function get_js(): string {
		return <<<'JS'
(function ($) {
    'use strict';
    var C = window.likadeoCart || {};

    function inEditor() {
        return $('body').hasClass('elementor-editor-active');
    }

    function refreshNonce(cb) {
        $.ajax({ url: C.nonceUrl, type: 'POST', dataType: 'json' })
            .done(function (res) {
                if (res && res.success && res.data && res.data.nonce) { C.nonce = res.data.nonce; }
            })
            .always(cb);
    }

    function getLoadingTarget($root, action, payload) {
        payload = payload || {};
        var $target = $();

        if ((action === 'update_qty' || action === 'remove_item') && payload.cart_key) {
            $target = $root.find('.likadeo-item-card').filter(function () {
                return String($(this).attr('data-key')) === String(payload.cart_key);
            }).first();
        } else if (action === 'restore_item' && payload.cart_key) {
            $target = $root.find('.likadeo-undo').filter(function () {
                return String($(this).attr('data-key')) === String(payload.cart_key);
            }).first().closest('.likadeo-notice');
        } else if ((action === 'add_cross_sell' || action === 'add_smart_pair') && payload.product_id) {
            $target = $root.find('.wsp-sp-card[data-product="' + payload.product_id + '"], .wsp-summary-booster').first();
        } else if (action === 'apply_coupon' || action === 'remove_coupon' || action === 'set_shipping' || action === 'refresh' || action === 'set_cart_gift_wrap' || action === 'remove_cart_gift_wrap') {
            $target = $root.find('.likadeo-summary-card, .wsp-step-panel.is-active, .wsp-ms-ledger-card').first();
        } else {
            $target = $root.find('.likadeo-pane-inner').first();
        }

        if (!$target.length) { $target = $root.find('.likadeo-pane-inner').first(); }
        if (!$target.length) { $target = $root; }
        return $target;
    }

    function request(root, action, payload, retried) {
        var $root = $(root);
        if (inEditor() || ($root.hasClass('is-busy') && !retried)) { return; }
        $root.addClass('is-busy');

        var $loadingTarget = getLoadingTarget($root, action, payload);
        if (!$loadingTarget.children('.likadeo-panel-loading').length) {
            $loadingTarget.append('<div class="likadeo-panel-loading" aria-hidden="true"><div class="likadeo-ring"></div></div>');
        }

        var $sp = $root.find('.wsp-sp-section').first();
        var data = $.extend({
            cart_action: action,
            lang: $root.attr('data-lang') || 'de',
            cfg: $root.attr('data-cfg') || '',
            sig: $root.attr('data-sig') || '',
            active_step: parseInt($root.attr('data-active-step'), 10) || 1,
            max_step: parseInt($root.attr('data-max-step'), 10) || 1,
            pairing_tab: $sp.length ? ($sp.attr('data-sp-tab') || 'all') : 'all',
            pairing_offset: $sp.length ? ($sp.attr('data-sp-offset') || 0) : 0,
            security: C.nonce
        }, payload || {});

        $.ajax({ url: C.ajaxUrl, type: 'POST', data: data, dataType: 'json' })
            .done(function (res) {
                if (res && res.success && res.data) {
                    var $new = $($.parseHTML($.trim(res.data.html)));
                    $root.replaceWith($new);
                    initReservationTimers();
                    var $box = $new.find('.likadeo-notices-box').first();
                    if ($box.length && $box.children().length) {
                        var top = $box[0].getBoundingClientRect().top;
                        if (top < 0 || top > window.innerHeight * 0.8) {
                            $box[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                    } else {
                        var $cpnFb = $new.find('.wsp-coupon-inline-feedback:not([hidden])').first();
                        if ($cpnFb.length) {
                            var cTop = $cpnFb[0].getBoundingClientRect().top;
                            if (cTop < 0 || cTop > window.innerHeight * 0.85) {
                                $cpnFb[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
                            }
                        }
                    }
                    $(document.body).trigger('wc_fragment_refresh');
                    $(document.body).trigger('likadeo_cart_updated', [res.data]);
                    return;
                }
                if (res && res.data && res.data.code === 'bad_nonce' && !retried) {
                    return refreshNonce(function () { request(root, action, payload, true); });
                }
                $root.removeClass('is-busy');
                $root.find('.likadeo-panel-loading').remove();
            })
            .fail(function (xhr) {
                if (xhr.status === 403 && !retried) {
                    return refreshNonce(function () { request(root, action, payload, true); });
                }
                $root.removeClass('is-busy');
                $root.find('.likadeo-panel-loading').remove();
            });
    }

    function requestStripOnly($strip, action, payload, retried) {
        var $root = $strip.closest('.likadeo-cart-root');
        if (inEditor() || !$root.length || ($strip.hasClass('is-swapping') && !retried)) { return; }
        $strip.addClass('is-swapping');

        var data = $.extend({
            cart_action: action,
            lang: $root.attr('data-lang') || 'de',
            cfg: $root.attr('data-cfg') || '',
            sig: $root.attr('data-sig') || '',
            context: $strip.attr('data-sp-context') || 'main',
            pairing_tab: $strip.attr('data-sp-tab') || 'all',
            pairing_offset: $strip.attr('data-sp-offset') || 0,
            security: C.nonce
        }, payload || {});

        $.ajax({ url: C.ajaxUrl, type: 'POST', data: data, dataType: 'json' })
            .done(function (res) {
                if (res && res.success && res.data && res.data.strip_only) {
                    var $next = $($.parseHTML($.trim(res.data.strip_html)));
                    if ($next.length) {
                        $strip.replaceWith($next);
                    } else {
                        $strip.remove();
                    }
                    return;
                }
                if (res && res.data && res.data.code === 'bad_nonce' && !retried) {
                    return refreshNonce(function () { requestStripOnly($strip, action, payload, true); });
                }
                $strip.removeClass('is-swapping');
            })
            .fail(function (xhr) {
                if (xhr.status === 403 && !retried) {
                    return refreshNonce(function () { requestStripOnly($strip, action, payload, true); });
                }
                $strip.removeClass('is-swapping');
            });
    }

    function rootOf(el) { return $(el).closest('.likadeo-cart-root'); }

    // Cart reservation countdown timer persisted in sessionStorage across AJAX refreshes.
    var timerHandle = null;
    function initReservationTimers() {
        var $roots = $('.likadeo-cart-root');
        if (!$roots.length || !$roots.find('.wsp-reserve-timer').length) { return; }
        var mins = parseInt($roots.first().attr('data-res-min'), 10) || 15;
        var key  = 'wsp_cart_reserved_until';
        var now  = Date.now();
        var exp  = 0;
        try { exp = parseInt(window.sessionStorage.getItem(key) || '0', 10); } catch (e) {}
        if (!exp || exp < now) {
            exp = now + (mins * 60000);
            try { window.sessionStorage.setItem(key, String(exp)); } catch (e) {}
        }
        function tick() {
            var diff = Math.max(0, Math.floor((exp - Date.now()) / 1000));
            if (diff <= 0) {
                exp = Date.now() + (mins * 60000);
                try { window.sessionStorage.setItem(key, String(exp)); } catch (e) {}
                diff = mins * 60;
            }
            var m = Math.floor(diff / 60), s = diff % 60;
            var txt = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
            $('.wsp-reserve-timer').text(txt);
        }
        tick();
        if (!timerHandle) {
            timerHandle = window.setInterval(tick, 1000);
        }
    }
    $(initReservationTimers);

    // Quantity buttons
    $(document).on('click', '.likadeo-step-btn', function (e) {
        e.preventDefault();
        var $s = $(this).closest('.likadeo-stepper'), $i = $s.find('.likadeo-step-input');
        var val = parseInt($i.val(), 10) || 1, min = parseInt($i.attr('min'), 10) || 1, max = parseInt($i.attr('max'), 10) || 999;
        var next = $(this).hasClass('plus') ? val + 1 : val - 1;
        if (next < min || next > max) { return; }
        request(rootOf(this), 'update_qty', { cart_key: $s.data('key'), qty: next });
    });

    // Quantity typed manually
    $(document).on('change', '.likadeo-step-input', function () {
        var $i = $(this), min = parseInt($i.attr('min'), 10) || 1, max = parseInt($i.attr('max'), 10) || 999;
        var val = Math.min(max, Math.max(min, parseInt($i.val(), 10) || min));
        $i.val(val);
        if (String(val) !== String($i.attr('data-prev'))) {
            request(rootOf(this), 'update_qty', { cart_key: $i.closest('.likadeo-stepper').data('key'), qty: val });
        }
    });
    $(document).on('keydown', '.likadeo-step-input', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); $(this).trigger('change').trigger('blur'); }
    });

    // Remove / undo / clear
    $(document).on('click', '.likadeo-item-remove', function (e) {
        e.preventDefault();
        $(this).closest('.likadeo-item-card').css('opacity', 0.3);
        request(rootOf(this), 'remove_item', { cart_key: $(this).data('key') });
    });
    $(document).on('click', '.likadeo-undo', function (e) {
        e.preventDefault();
        request(rootOf(this), 'restore_item', { cart_key: $(this).data('key') });
    });
    $(document).on('click', '.likadeo-clear-btn', function (e) {
        e.preventDefault();
        if (window.confirm($(this).attr('data-confirm') || '?')) {
            request(rootOf(this), 'clear_cart', {});
        }
    });

    // Coupons & 1-Click Available Coupon Chips
    function applyCoupon($root, overrideCode) {
        var $f = $root.find('.likadeo-coupon-code'), code = $.trim(overrideCode || $f.val());
        if (!code) { $f.trigger('focus'); return; }
        request($root, 'apply_coupon', { coupon_code: code });
    }
    $(document).on('click', '.likadeo-coupon-apply-btn', function (e) { e.preventDefault(); applyCoupon(rootOf(this)); });
    $(document).on('keydown', '.likadeo-coupon-code', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); applyCoupon(rootOf(this)); }
    });
    $(document).on('click', 'button.wsp-cpn-chip.is-ready', function (e) {
        e.preventDefault();
        applyCoupon(rootOf(this), $(this).attr('data-coupon'));
    });
    $(document).on('click', 'button.wsp-cpn-chip.is-locked', function (e) {
        e.preventDefault();
        var $btn    = $(this);
        var $drawer = $btn.closest('.likadeo-coupon-drawer');
        var $fb     = $drawer.find('.wsp-coupon-inline-feedback').first();
        var reason  = $btn.attr('data-reason') || $btn.attr('title') || '';
        if ($fb.length && reason) {
            $fb.removeClass('is-error is-success').addClass('is-warn').prop('hidden', false)
               .html('<span class="wsp-cpn-fb-dot" aria-hidden="true"></span><span class="wsp-cpn-fb-msg"></span>')
               .find('.wsp-cpn-fb-msg').text(reason);
        }
    });
    $(document).on('click', '.likadeo-coupon-discard', function (e) {
        e.preventDefault();
        request(rootOf(this), 'remove_coupon', { coupon_code: $(this).data('coupon') });
    });

    // Shipping method
    $(document).on('change', '.likadeo-ship-input', function () {
        request(rootOf(this), 'set_shipping', { pkg: $(this).data('pkg'), method: $(this).val() });
    });

    // Shared Showcase-grade Variation Matrix Helpers
    function matrixChosenMap($container) {
        var c = {};
        $container.find('.wsp-lk-sw.is-selected').each(function () {
            c[$(this).attr('data-attr')] = $(this).attr('data-val');
        });
        return c;
    }

    function matrixMatch(matrix, chosen) {
        if (!matrix || !matrix.v || !matrix.k) { return null; }
        var keys = matrix.k;
        for (var j = 0; j < keys.length; j++) {
            if (!chosen[keys[j]]) { return null; }
        }
        for (var i = 0; i < matrix.v.length; i++) {
            var row = matrix.v[i], ok = true;
            for (var k = 0; k < keys.length; k++) {
                var rv = row[k + 1];
                if (rv !== '' && rv !== chosen[keys[k]]) { ok = false; break; }
            }
            if (ok) { return { vid: row[0], in_stock: !!row[keys.length + 1], qty: row[keys.length + 2] || 99 }; }
        }
        return false;
    }

    function matrixOptionHasStock(matrix, chosen, attrKey, val) {
        if (!matrix || !matrix.v || !matrix.k) { return true; }
        var keys = matrix.k;
        var test = $.extend({}, chosen);
        test[attrKey] = val;
        for (var i = 0; i < matrix.v.length; i++) {
            var row = matrix.v[i], ok = true;
            for (var k = 0; k < keys.length; k++) {
                var c = test[keys[k]];
                var rv = row[k + 1];
                if (c && rv !== '' && rv !== c) { ok = false; break; }
            }
            if (ok && !!row[keys.length + 1]) { return true; }
        }
        return false;
    }

    function refreshMatrixAvail($container, matrix) {
        if (!matrix) { return; }
        var chosen = matrixChosenMap($container);
        $container.find('.wsp-lk-sw').each(function () {
            var $b = $(this);
            $b.toggleClass('is-oos', !matrixOptionHasStock(matrix, chosen, $b.attr('data-attr'), $b.attr('data-val')));
        });
    }

    // Smart Pairings: Showcase-grade Swatches on Carousel Cards (hover preview + click selection + variation sync)
    $(document).on('mouseenter', '.wsp-sp-card .wsp-lk-sw', function () {
        var pv = $(this).attr('data-preview');
        var $card = $(this).closest('.wsp-sp-card');
        if (pv) {
            $card.addClass('is-swatch-previewing');
            var $img = $card.find('.wsp-sp-visual img').first();
            if ($img.length) { $img.attr('src', pv).removeAttr('srcset').removeAttr('sizes'); }
        }
    });
    $(document).on('mouseleave', '.wsp-sp-card .wsp-lk-sw-stack', function () {
        var $card = $(this).closest('.wsp-sp-card');
        $card.removeClass('is-swatch-previewing');
        var $sel = $card.find('.wsp-lk-sw.is-selected[data-preview]').last();
        var src  = $sel.length ? $sel.attr('data-preview') : $card.attr('data-orig-img');
        if (src) {
            var $img = $card.find('.wsp-sp-visual img').first();
            if ($img.length) { $img.attr('src', src).removeAttr('srcset').removeAttr('sizes'); }
        }
    });
    $(document).on('click', '.wsp-sp-card .wsp-lk-sw', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $sw   = $(this);
        var $card = $sw.closest('.wsp-sp-card');
        $sw.siblings('.wsp-lk-sw').removeClass('is-selected');
        $sw.addClass('is-selected');
        var pv = $sw.attr('data-preview');
        if (pv) {
            $card.find('.wsp-sp-visual img').first().attr('src', pv).removeAttr('srcset').removeAttr('sizes');
        }
        var rawM = $card.attr('data-lk-var'), matrix = null;
        if (rawM) { try { matrix = JSON.parse(rawM); } catch (err) {} }
        if (matrix) {
            refreshMatrixAvail($card, matrix);
            var chosen = matrixChosenMap($card);
            var hit    = matrixMatch(matrix, chosen);
            var $add   = $card.find('button.wsp-sp-add-btn');
            var $qv    = $card.find('.wsp-qv-trigger');
            if (hit && hit.vid) {
                $add.attr('data-variation', hit.vid).attr('data-attrs', JSON.stringify(chosen));
                $qv.attr('data-variation', hit.vid);
                var rawP = $card.attr('data-var-prices');
                if (rawP) {
                    try {
                        var pmap = JSON.parse(rawP);
                        if (pmap && pmap[String(hit.vid)]) {
                            $card.find('.wsp-sp-price').text(pmap[String(hit.vid)]);
                        }
                    } catch (err2) {}
                }
            } else {
                $add.removeAttr('data-variation').attr('data-attrs', JSON.stringify(chosen));
            }
        }
    });

    // Smart Pairings: live price preview on variant select
    $(document).on('change', '.wsp-sp-variant-select', function () {
        var $opt = $(this).find('option:selected');
        var priceTxt = $opt.attr('data-price-html');
        if (priceTxt) {
            $(this).closest('.wsp-sp-card').find('.wsp-sp-price').text(priceTxt);
        }
    });

    // Smart Pairings & Summary Booster: Instant 1-Click Add + Auto-Replenish
    $(document).on('click', 'button.wsp-sp-add-btn, button.likadeo-xs-add', function (e) {
        e.preventDefault();
        var $btn  = $(this);
        var $card = $btn.closest('.wsp-sp-card');
        var pid   = $btn.attr('data-product');
        var slot  = $btn.attr('data-slot');
        var vid   = $btn.attr('data-variation') || '';
        var attrs = $btn.attr('data-attrs') || '';

        var $sel = $card.find('.wsp-sp-variant-select');
        if ($sel.length) {
            vid   = $sel.val() || '';
            attrs = $sel.find('option:selected').attr('data-attrs') || '';
        }
        if ($card.length && $card.find('.wsp-lk-sw-stack').length && !vid) {
            var $root = rootOf(this);
            if ($root.find('#wsp-qv-modal').length) {
                openQuickView($root, pid, '', 1, 0, false);
                return;
            }
        }
        if ($card.length) {
            $card.addClass('is-leaving');
        }
        request(rootOf(this), 'add_smart_pair', {
            product_id: pid,
            variation_id: vid,
            variation_attrs: attrs,
            slot: (typeof slot !== 'undefined') ? slot : -1
        });
    });

    // Smart Pairings: Dismiss current card & swap immediately with next best match
    $(document).on('click', '.wsp-sp-dismiss', function (e) {
        e.preventDefault();
        var $btn   = $(this);
        var $strip = $btn.closest('.wsp-sp-section');
        $btn.closest('.wsp-sp-card').addClass('is-leaving');
        requestStripOnly($strip, 'dismiss_smart_pair', {
            product_id: $btn.attr('data-product'),
            slot: $btn.attr('data-slot')
        });
    });

    // Smart Pairings: Filter tabs, Next batch, Reset hidden
    $(document).on('click', '.wsp-sp-tab', function (e) {
        e.preventDefault();
        var $tab   = $(this);
        var $strip = $tab.closest('.wsp-sp-section');
        requestStripOnly($strip, 'filter_smart_pairs', {
            pairing_tab: $tab.attr('data-tab') || 'all',
            pairing_offset: 0
        });
    });
    $(document).on('click', '.wsp-sp-more-btn', function (e) {
        e.preventDefault();
        var $btn   = $(this);
        var $strip = $btn.closest('.wsp-sp-section');
        requestStripOnly($strip, 'page_smart_pairs', {
            pairing_offset: $btn.attr('data-next-offset') || 0
        });
    });
    $(document).on('click', '.wsp-sp-reset-btn', function (e) {
        e.preventDefault();
        var $strip = $(this).closest('.wsp-sp-section');
        requestStripOnly($strip, 'reset_dismissed_pairs', { pairing_offset: 0 });
    });

    // Cart-Level Gift Packaging drawer & apply/remove
    $(document).on('click', '.wsp-cart-gift-head', function (e) {
        e.preventDefault();
        var $btn = $(this), $drawer = $btn.siblings('.wsp-cart-gift-drawer');
        var open = $drawer.is(':hidden');
        $drawer.prop('hidden', !open);
        $btn.attr('aria-expanded', open ? 'true' : 'false');
    });
    $(document).on('change', '.wsp-cart-gift-opt input[type="radio"]', function () {
        var $wrap = $(this).closest('.wsp-cart-gift-options');
        $wrap.find('.wsp-cart-gift-opt').removeClass('is-checked');
        $(this).closest('.wsp-cart-gift-opt').addClass('is-checked');
    });
    $(document).on('click', '.wsp-cgw-apply-btn', function (e) {
        e.preventDefault();
        var $card = $(this).closest('.wsp-cart-gift-card');
        request(rootOf(this), 'set_cart_gift_wrap', {
            box_id: $card.find('input[name="wsp_cgw_box"]:checked').val() || '',
            card_id: $card.find('.wsp-cgw-card-select').val() || '',
            gift_message: $card.find('.wsp-cgw-message').val() || ''
        });
    });
    $(document).on('click', '.wsp-cgw-remove-btn', function (e) {
        e.preventDefault();
        request(rootOf(this), 'remove_cart_gift_wrap', {});
    });

    // Cart Order Note toggle & lightweight session save
    $(document).on('click', '.wsp-cart-note-toggle', function (e) {
        e.preventDefault();
        var $btn = $(this), $drawer = $btn.siblings('.wsp-cart-note-drawer');
        var open = $drawer.is(':hidden');
        $drawer.prop('hidden', !open);
        $btn.attr('aria-expanded', open ? 'true' : 'false');
    });
    $(document).on('click', '.wsp-cart-note-save', function (e) {
        e.preventDefault();
        var $btn = $(this), $root = rootOf(this), note = $btn.siblings('.wsp-cart-note-input').val() || '';
        if (inEditor()) { return; }
        $.ajax({
            url: C.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                cart_action: 'set_order_note',
                lang: $root.attr('data-lang') || 'de',
                cfg: $root.attr('data-cfg') || '',
                sig: $root.attr('data-sig') || '',
                order_note: note,
                security: C.nonce
            }
        }).done(function (res) {
            if (res && res.success) {
                $btn.addClass('is-saved').html('<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>');
                window.setTimeout(function () { $btn.removeClass('is-saved'); }, 2200);
            }
        });
    });

    // Notice close
    $(document).on('click', '.likadeo-notice-close', function () {
        $(this).closest('.likadeo-notice').remove();
    });

    // Share Bag URL copy
    $(document).on('click', '.wsp-share-bag-btn', function (e) {
        e.preventDefault();
        var $btn = $(this), url = $btn.attr('data-share-url') || '';
        if (!url || url === '#') { return; }
        var origHtml = $btn.data('origHtml') || $btn.html();
        $btn.data('origHtml', origHtml);
        function markCopied() {
            $btn.addClass('is-copied').find('span').text($btn.attr('data-copied') || 'Copied!');
            window.setTimeout(function () { $btn.removeClass('is-copied').html(origHtml); }, 2400);
        }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(markCopied).catch(function () {
                window.prompt('', url);
            });
        } else {
            window.prompt('', url);
            markCopied();
        }
    });

    // Save for Later, Move to Bag, Remove Saved
    $(document).on('click', '.wsp-save-later-btn', function (e) {
        e.preventDefault();
        request(rootOf(this), 'save_for_later', { cart_key: $(this).attr('data-key') });
    });
    $(document).on('click', '.wsp-saved-move-btn', function (e) {
        e.preventDefault();
        request(rootOf(this), 'move_saved_to_bag', { saved_id: $(this).attr('data-saved-id') });
    });
    $(document).on('click', '.wsp-saved-remove-btn', function (e) {
        e.preventDefault();
        request(rootOf(this), 'remove_saved_item', { saved_id: $(this).attr('data-saved-id') });
    });

    // Shipping Estimator toggle & calculate
    $(document).on('click', '.wsp-ship-est-toggle', function (e) {
        e.preventDefault();
        var $btn = $(this), $drawer = $btn.siblings('.wsp-ship-est-drawer');
        var open = $drawer.is(':hidden');
        $drawer.prop('hidden', !open);
        $btn.attr('aria-expanded', open ? 'true' : 'false');
    });
    $(document).on('click', '.wsp-est-calc-btn', function (e) {
        e.preventDefault();
        var $drawer = $(this).closest('.wsp-ship-est-drawer');
        request(rootOf(this), 'estimate_shipping', {
            country: $drawer.find('.wsp-est-country').val() || '',
            postcode: $drawer.find('.wsp-est-postcode').val() || ''
        });
    });

    // Minimalist Carousel Navigation (Arrows, Dots, Autoplay, RTL-aware)
    var carouselTimers = [];
    function initCarousels() {
        carouselTimers.forEach(function (id) { window.clearInterval(id); });
        carouselTimers = [];

        $('.wsp-sp-section.is-layout-carousel').each(function () {
            var $sec   = $(this);
            var $track = $sec.find('.wsp-sp-track.is-carousel-track');
            if (!$track.length || !$track[0]) { return; }
            var el     = $track[0];
            var isRtl  = $sec.closest('.likadeo-cart-root').hasClass('is-rtl');

            function stepSize() {
                var card = $track.find('.wsp-sp-card').first()[0];
                if (!card) { return el.clientWidth * 0.85; }
                var cw = card.getBoundingClientRect().width + 12;
                var perPage = Math.max(1, Math.floor((el.clientWidth + 12) / Math.max(1, cw)));
                return cw * (perPage >= 3 ? 2 : 1);
            }
            function scrollByDir(dir) {
                var delta = stepSize() * dir * (isRtl ? -1 : 1);
                el.scrollBy({ left: delta, behavior: 'smooth' });
            }
            $sec.off('click.wspCarousel').on('click.wspCarousel', '.wsp-sp-arrow', function (e) {
                e.preventDefault();
                scrollByDir($(this).hasClass('is-prev') ? -1 : 1);
            }).on('click.wspCarouselDot', '.wsp-sp-dot', function (e) {
                e.preventDefault();
                var page = parseInt($(this).attr('data-page'), 10) || 0;
                var target = page * el.clientWidth * (isRtl ? -1 : 1);
                el.scrollTo({ left: target, behavior: 'smooth' });
            });

            $track.off('scroll.wspCarousel').on('scroll.wspCarousel', function () {
                var $dots = $sec.find('.wsp-sp-dot');
                if (!$dots.length || !el.clientWidth) { return; }
                var idx = Math.round(Math.abs(el.scrollLeft) / el.clientWidth);
                $dots.removeClass('is-active').eq(Math.min($dots.length - 1, Math.max(0, idx))).addClass('is-active');
            });

            if ($sec.attr('data-autoplay') === '1' && !$sec.data('hovered')) {
                var speed = parseInt($sec.attr('data-speed'), 10) || 4500;
                var timer = window.setInterval(function () {
                    if ($sec.data('hovered') || $('.wsp-qv-overlay.is-open').length) { return; }
                    var maxScroll = Math.max(0, el.scrollWidth - el.clientWidth - 4);
                    if (Math.abs(el.scrollLeft) >= maxScroll) {
                        el.scrollTo({ left: 0, behavior: 'smooth' });
                    } else {
                        scrollByDir(1);
                    }
                }, speed);
                carouselTimers.push(timer);
            }
            $sec.off('mouseenter.wspHov mouseleave.wspHov')
                .on('mouseenter.wspHov', function () { $sec.data('hovered', true); })
                .on('mouseleave.wspHov', function () { $sec.data('hovered', false); });
        });
    }
    $(initCarousels);
    $(document.body).on('likadeo_cart_updated', initCarousels);

    // Rich Product Quick-View Popup Modal
    function escHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (m) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m];
        });
    }

    function renderQvGalleryHtml(list, altFallback) {
        if (!list || !list.length) { return ''; }
        var mainUrl = list[0].url || list[0].large || '';
        var h = '<div class="wsp-qv-main-img"><img src="' + escHtml(mainUrl) + '" alt="' + escHtml(list[0].alt || altFallback || '') + '"></div>';
        if (list.length > 1) {
            h += '<div class="wsp-qv-thumbs">';
            list.forEach(function (g, i) {
                var full = g.url || g.large || '';
                var th   = g.thumb || full;
                h += '<button type="button" class="wsp-qv-thumb' + (i === 0 ? ' is-active' : '') + '" data-full="' + escHtml(full) + '"><img src="' + escHtml(th) + '" alt="' + escHtml(g.alt || altFallback || '') + '"></button>';
            });
            h += '</div>';
        }
        return h;
    }

    function syncQuickViewVariant($grid) {
        var d   = $grid.data('qvData');
        if (!d) { return; }
        var ui  = d.ui || {};
        var lbl = ui.labels || {};
        var ckey = $grid.attr('data-cart-key') || '';
        var baseBtnLabel = ckey ? (lbl.update_bag || 'Update in Bag') : (lbl.add || 'Add to Bag');

        var $btn    = $grid.find('.wsp-qv-submit-btn');
        var $qtyInp = $grid.find('.wsp-qv-qty-val');
        var $stock  = $grid.find('.wsp-qv-stock-pill');
        var $price  = $grid.find('.wsp-qv-price');
        var $sku    = $grid.find('.wsp-qv-sku-val');
        var $media  = $grid.find('.wsp-qv-media');

        // Update chosen value labels next to each attribute title
        $grid.find('.wsp-qv-sw-group').each(function () {
            var $grp = $(this);
            var $sel = $grp.find('.wsp-lk-sw.is-selected');
            $grp.find('.wsp-qv-sw-chosen').text($sel.length ? ($sel.attr('data-name') || $sel.attr('title') || '') : '');
        });

        if (d.var_matrix && d.swatch_groups && d.swatch_groups.length) {
            refreshMatrixAvail($grid, d.var_matrix);
            var chosen = matrixChosenMap($grid);
            var hit    = matrixMatch(d.var_matrix, chosen);
            $grid.data('qvChosen', chosen);

            if (hit === null) {
                $grid.data('qvVid', 0);
                if (d.price_html) { $price.html(d.price_html); }
                if ($sku.length && d.sku) { $sku.text(d.sku); }
                if ($media.length && d.gallery && d.gallery.length) {
                    $media.html(renderQvGalleryHtml(d.gallery, d.name));
                }
                if ($stock.length) {
                    $stock.removeClass('is-out').text(d.in_stock ? (d.stock_label || lbl.in_stock || 'In Stock') : (lbl.out_of_stock || 'Out of Stock'));
                }
                $btn.prop('disabled', true).text(lbl.choose_var || 'Choose Variant');
                return;
            }
            if (hit === false || !hit.in_stock) {
                $grid.data('qvVid', hit && hit.vid ? hit.vid : 0);
                if (hit && hit.vid && d.variation_galleries && d.variation_galleries[hit.vid] && d.variation_galleries[hit.vid].length && $media.length) {
                    $media.html(renderQvGalleryHtml(d.variation_galleries[hit.vid], d.name));
                }
                if ($stock.length) { $stock.addClass('is-out').text(lbl.variant_oos || lbl.out_of_stock || 'Out of Stock'); }
                $btn.prop('disabled', true).text(lbl.variant_oos || lbl.out_of_stock || 'Out of Stock');
                return;
            }

            $grid.data('qvVid', hit.vid);
            var matchedVar = null;
            var varsList = d.variants || d.variations || [];
            for (var i = 0; i < varsList.length; i++) {
                if (Number(varsList[i].id) === Number(hit.vid)) { matchedVar = varsList[i]; break; }
            }
            if (matchedVar) {
                if (matchedVar.price_html) { $price.html(matchedVar.price_html); }
                if ($sku.length) { $sku.text(matchedVar.sku || d.sku || ''); }
                if ($stock.length) {
                    $stock.toggleClass('is-out', !matchedVar.in_stock).text(matchedVar.stock_label || (matchedVar.in_stock ? (lbl.in_stock || 'In Stock') : (lbl.out_of_stock || 'Out of Stock')));
                }
                var maxQ = matchedVar.max_qty ? parseInt(matchedVar.max_qty, 10) : 99;
                if (maxQ > 0) {
                    $qtyInp.attr('max', maxQ);
                    if (parseInt($qtyInp.val(), 10) > maxQ) { $qtyInp.val(maxQ); }
                }
            }
            // Live Variation Gallery switching (Woodmart / Woo variation image)
            if ($media.length) {
                if (d.variation_galleries && d.variation_galleries[hit.vid] && d.variation_galleries[hit.vid].length) {
                    $media.html(renderQvGalleryHtml(d.variation_galleries[hit.vid], d.name));
                } else if (matchedVar && matchedVar.image) {
                    $media.find('.wsp-qv-main-img img').attr('src', matchedVar.image);
                } else if (d.gallery && d.gallery.length) {
                    $media.html(renderQvGalleryHtml(d.gallery, d.name));
                }
            }
            $btn.prop('disabled', false).text(baseBtnLabel);
            return;
        }

        // Fallback for variable products without swatch groups (dropdown)
        var $sel = $grid.find('.wsp-qv-var-select');
        if ($sel.length) {
            var $opt = $sel.find('option:selected');
            var p = $opt.attr('data-price'), img = $opt.attr('data-img');
            if (p) { $price.html(p); }
            if (img && $media.length) { $media.find('.wsp-qv-main-img img').attr('src', img); }
        }
    }

    function renderQuickView($root, d, cartKey, initQty) {
        var ui     = d.ui || {};
        var lbl    = ui.labels || {};
        var gal    = (d.gallery && d.gallery.length) ? d.gallery : [];
        var vars   = (d.is_variable && (d.variants || d.variations) && (d.variants || d.variations).length) ? (d.variants || d.variations) : [];
        var swGrps = (d.is_variable && d.swatch_groups && d.swatch_groups.length) ? d.swatch_groups : [];
        var selMap = d.selected_attrs || {};
        var html   = '<div class="wsp-qv-grid" data-product="' + escHtml(d.id) + '" data-cart-key="' + escHtml(cartKey || '') + '">';

        if (ui.show_gallery !== false && gal.length) {
            html += '<div class="wsp-qv-media">' + renderQvGalleryHtml(gal, d.name) + '</div>';
        }

        html += '<div class="wsp-qv-info">';
        if (d.categories && d.categories.length) {
            html += '<div class="wsp-qv-cats">' + escHtml(d.categories.join(' · ')) + '</div>';
        }
        html += '<h2 class="wsp-qv-title">' + escHtml(d.name) + '</h2>';

        html += '<div class="wsp-qv-meta-line">';
        if (ui.show_rating !== false && d.rating_avg > 0) {
            html += '<span class="wsp-qv-rating-badge"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg> ' + Number(d.rating_avg).toFixed(1) + ' (' + escHtml(d.review_count || 0) + ' ' + escHtml(lbl.reviews || 'reviews') + ')</span>';
        }
        if (ui.show_sku !== false && d.sku) {
            html += '<span>' + escHtml(lbl.sku || 'SKU') + ' <strong class="wsp-qv-sku-val">' + escHtml(d.sku) + '</strong></span>';
        }
        if (ui.show_stock !== false) {
            html += '<span class="wsp-qv-stock-pill' + (d.in_stock ? '' : ' is-out') + '">' + escHtml(d.in_stock ? (d.stock_label || lbl.in_stock || 'In Stock') : (lbl.out_of_stock || 'Out of Stock')) + '</span>';
        }
        html += '</div>';

        html += '<div class="wsp-qv-price-row">';
        html += '<div class="wsp-qv-price">' + (d.price_html || '') + '</div>';
        if (ui.show_loyalty_pts !== false && d.earn_pts > 0) {
            html += '<span class="wsp-qv-pts-badge">+' + escHtml(d.earn_pts) + ' ' + escHtml(lbl.pts_short || 'pts') + '</span>';
        }
        if (d.milestone_hint) {
            html += '<span class="wsp-qv-ms-badge">' + escHtml(d.milestone_hint) + '</span>';
        }
        html += '</div>';

        if (ui.show_short_desc !== false && (d.short_desc || d.full_desc)) {
            html += '<div class="wsp-qv-desc">' + escHtml(d.short_desc || d.full_desc) + '</div>';
        }

        if (swGrps.length) {
            html += '<div class="wsp-qv-swatches">';
            swGrps.forEach(function (grp) {
                var chosenRaw = selMap[grp.key] || '';
                if (!chosenRaw && grp.items && grp.items.length === 1) {
                    chosenRaw = grp.items[0].raw;
                }
                html += '<div class="wsp-qv-sw-group" data-attr="' + escHtml(grp.key) + '">';
                html += '<div class="wsp-qv-sw-head"><strong>' + escHtml(grp.label) + ':</strong> <span class="wsp-qv-sw-chosen"></span></div>';
                html += '<div class="wsp-lk-sw-row wsp-lk-sw-row-' + escHtml(grp.mode) + '">';
                (grp.items || []).forEach(function (it) {
                    var isSel = chosenRaw && String(chosenRaw) === String(it.raw);
                    var cls   = 'wsp-lk-sw is-' + escHtml(it.mode) + (isSel ? ' is-selected' : '') + (it.oos ? ' is-oos' : '');
                    var st    = (it.mode === 'color' && it.color) ? (' style="background-color:' + escHtml(it.color) + '"') : '';
                    var pv    = it.preview ? (' data-preview="' + escHtml(it.preview) + '"') : '';
                    html += '<button type="button" class="' + cls + '" data-attr="' + escHtml(grp.key) + '" data-val="' + escHtml(it.raw) + '" data-slug="' + escHtml(it.slug || '') + '" data-name="' + escHtml(it.name) + '" title="' + escHtml(it.name) + '"' + pv + st + '>';
                    if (it.mode === 'image' && it.img) {
                        html += '<img src="' + escHtml(it.img) + '" alt="" width="30" height="30">';
                    } else if (it.mode === 'label') {
                        html += escHtml(it.name);
                    }
                    html += '</button>';
                });
                html += '</div></div>';
            });
            html += '</div>';
        } else if (vars.length) {
            html += '<div class="wsp-qv-variants"><select class="wsp-qv-var-select" aria-label="' + escHtml(lbl.choose_var || 'Choose Variant') + '">';
            vars.forEach(function (v) {
                html += '<option value="' + escHtml(v.id) + '" data-price="' + escHtml(v.price_html) + '" data-img="' + escHtml(v.image || '') + '" data-attrs="' + escHtml(JSON.stringify(v.attrs || {})) + '">' + escHtml(v.label) + '</option>';
            });
            html += '</select></div>';
        }

        if (ui.show_specs !== false && d.specs && d.specs.length) {
            html += '<div class="wsp-qv-specs"><div class="wsp-qv-specs-title">' + escHtml(lbl.specs || 'Specifications') + '</div><table>';
            d.specs.forEach(function (sp) {
                html += '<tr><th>' + escHtml(sp.label) + '</th><td>' + escHtml(sp.value) + '</td></tr>';
            });
            html += '</table></div>';
        }

        var btnLabel = cartKey ? (lbl.update_bag || 'Update in Bag') : (lbl.add || 'Add to Bag');
        html += '<div class="wsp-qv-actions">';
        html += '<div class="wsp-qv-qty-box">';
        html += '<button type="button" class="wsp-qv-qty-btn minus">&minus;</button>';
        html += '<input type="number" class="wsp-qv-qty-val" min="1" max="99" value="' + escHtml(initQty || 1) + '">';
        html += '<button type="button" class="wsp-qv-qty-btn plus">&plus;</button>';
        html += '</div>';
        html += '<button type="button" class="wsp-qv-submit-btn"' + (d.in_stock ? '' : ' disabled') + '>' + escHtml(btnLabel) + '</button>';
        html += '</div>';

        if (ui.show_full_link !== false && (d.permalink || d.link) && (d.permalink || d.link) !== '#') {
            html += '<a class="wsp-qv-full-link" href="' + escHtml(d.permalink || d.link) + '">' + escHtml(lbl.view_full || 'View Full Product →') + '</a>';
        }
        html += '</div></div>';
        return html;
    }

    var qvActiveXhr = null;
    var qvSeq       = 0;
    var qvOpenedAt  = 0;

    function ensureQvModal($root) {
        var $portal = $('#wsp-qv-portal-root');
        var $modal  = $portal.find('#wsp-qv-modal');
        if (!$modal.length) {
            $modal = ($root && $root.length ? $root.find('#wsp-qv-modal') : $('#wsp-qv-modal')).first();
            if (!$modal.length) { return $(); }
            if (!$portal.length) {
                $portal = $('<div id="wsp-qv-portal-root"></div>').appendTo('body');
            }
            $modal.appendTo($portal);
        }
        // Remove duplicate modal shells generated inside cart roots after AJAX cart re-renders.
        $('.likadeo-cart-root').not('#wsp-qv-portal-root').find('#wsp-qv-modal').remove();
        if ($root && $root.length) {
            $portal.attr('class', ($root.attr('class') || 'likadeo-cart-root') + ' wsp-qv-portal');
            if ($root[0] && $root[0].style && $root[0].style.cssText) {
                $portal[0].style.cssText = $root[0].style.cssText;
            }
            $modal.data('qvCartRoot', $root);
        }
        return $modal;
    }

    function showQvFallback($modal, fallbackHref, msg) {
        var viewLbl = $modal.attr('data-view-lbl') || 'View Full Product →';
        var h = '<div class="wsp-qv-error">';
        if (msg) {
            h += '<div>' + escHtml(msg) + '</div>';
        }
        if (fallbackHref && fallbackHref !== '#') {
            h += '<a class="wsp-qv-error-link" href="' + escHtml(fallbackHref) + '">' + escHtml(viewLbl) + '</a>';
        }
        h += '</div>';
        $modal.find('.wsp-qv-loading').hide();
        $modal.find('.wsp-qv-content').html(h).prop('hidden', false);
    }

    function openQuickView($root, productId, cartKey, initQty, variationId, fallbackHref, retried) {
        var $modal = ensureQvModal($root);
        if (!$modal.length) { return; }

        if (qvActiveXhr && qvActiveXhr.readyState !== 4) {
            try { qvActiveXhr.abort(); } catch (e) {}
        }
        var seq = ++qvSeq;
        qvOpenedAt = Date.now();

        $modal.prop('hidden', false).attr('aria-hidden', 'false').addClass('is-open');
        $modal.find('.wsp-qv-loading').show();
        $modal.find('.wsp-qv-content').prop('hidden', true).empty();

        qvActiveXhr = $.ajax({
            url: C.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                cart_action: 'quick_view_product',
                product_id: productId,
                variation_id: variationId || 0,
                cart_key: cartKey || '',
                demo: $root.attr('data-demo') === '1' ? '1' : '0',
                lang: $root.attr('data-lang') || 'de',
                cfg: $root.attr('data-cfg') || '',
                sig: $root.attr('data-sig') || '',
                security: C.nonce
            }
        }).done(function (res) {
            if (seq !== qvSeq) { return; }
            if (res && res.success && res.data) {
                try {
                    var $content = $modal.find('.wsp-qv-content');
                    $modal.find('.wsp-qv-loading').hide();
                    $content.html(renderQuickView($root, res.data, cartKey, initQty)).prop('hidden', false);
                    var $grid = $content.find('.wsp-qv-grid');
                    if ($grid.length) {
                        $grid.data('qvData', res.data);
                        syncQuickViewVariant($grid);
                    }
                    return;
                } catch (renderErr) {
                    showQvFallback($modal, fallbackHref, '');
                    return;
                }
            }
            if (res && res.data && res.data.code === 'bad_nonce' && !retried) {
                return refreshNonce(function () {
                    if (seq === qvSeq) {
                        openQuickView($root, productId, cartKey, initQty, variationId, fallbackHref, true);
                    }
                });
            }
            if (fallbackHref && fallbackHref !== '#' && (!res || !res.success)) {
                showQvFallback($modal, fallbackHref, '');
            } else {
                closeQuickView($modal);
            }
        }).fail(function (xhr, status) {
            if (status === 'abort' || seq !== qvSeq) { return; }
            if (xhr.status === 403 && !retried) {
                return refreshNonce(function () {
                    if (seq === qvSeq) {
                        openQuickView($root, productId, cartKey, initQty, variationId, fallbackHref, true);
                    }
                });
            }
            showQvFallback($modal, fallbackHref, '');
        });
    }

    function closeQuickView($modal) {
        $modal = $modal && $modal.length ? $modal : $('.wsp-qv-overlay.is-open');
        if (!$modal.length) { return; }
        ++qvSeq;
        if (qvActiveXhr && qvActiveXhr.readyState !== 4) {
            try { qvActiveXhr.abort(); } catch (e) {}
        }
        $modal.removeClass('is-open').attr('aria-hidden', 'true');
        window.setTimeout(function () {
            if (!$modal.hasClass('is-open')) { $modal.prop('hidden', true); }
        }, 240);
    }

    $(document).on('click', '.wsp-qv-trigger', function (e) {
        var $el   = $(this);
        var $root = rootOf(this);
        if (!$root.length || $root.is('#wsp-qv-portal-root')) {
            $root = $('.likadeo-cart-root').not('#wsp-qv-portal-root').first();
        }
        var pid   = $el.attr('data-product');
        if (!pid || (!$root.find('#wsp-qv-modal').length && !$('#wsp-qv-portal-root #wsp-qv-modal').length)) { return; }
        e.preventDefault();
        e.stopPropagation();
        e.stopImmediatePropagation();
        openQuickView(
            $root,
            pid,
            $el.attr('data-cart-key') || '',
            $el.attr('data-qty') || 1,
            $el.attr('data-variation') || 0,
            $el.attr('href') || '',
            false
        );
    });
    $(document).on('click', '.wsp-qv-close', function (e) {
        e.preventDefault();
        e.stopPropagation();
        closeQuickView($(this).closest('.wsp-qv-overlay'));
    });
    $(document).on('click', '.wsp-qv-backdrop', function (e) {
        if (e.target !== e.currentTarget) { return; }
        if ((Date.now() - qvOpenedAt) < 350) { return; }
        e.stopPropagation();
        closeQuickView($(this).closest('.wsp-qv-overlay'));
    });
    $(document).on('keydown', function (e) {
        if (e.key === 'Escape') { closeQuickView(); }
    });
    $(document).on('click', '.wsp-qv-thumb', function () {
        var $t = $(this), url = $t.attr('data-full');
        $t.addClass('is-active').siblings().removeClass('is-active');
        if (url) { $t.closest('.wsp-qv-media').find('.wsp-qv-main-img img').attr('src', url); }
    });
    $(document).on('click', '.wsp-qv-swatches .wsp-lk-sw', function (e) {
        e.preventDefault();
        var $sw   = $(this);
        var $grid = $sw.closest('.wsp-qv-grid');
        $sw.siblings('.wsp-lk-sw').removeClass('is-selected');
        $sw.addClass('is-selected');
        var pv = $sw.attr('data-preview');
        if (pv) {
            $grid.find('.wsp-qv-main-img img').attr('src', pv);
        }
        syncQuickViewVariant($grid);
    });
    $(document).on('change', '.wsp-qv-var-select', function () {
        syncQuickViewVariant($(this).closest('.wsp-qv-grid'));
    });
    $(document).on('click', '.wsp-qv-qty-btn', function () {
        var $inp = $(this).siblings('.wsp-qv-qty-val');
        var max  = parseInt($inp.attr('max'), 10) || 99;
        var v    = parseInt($inp.val(), 10) || 1;
        $inp.val(Math.max(1, Math.min(max, $(this).hasClass('plus') ? v + 1 : v - 1)));
    });
    $(document).on('click', '.wsp-qv-submit-btn', function (e) {
        e.preventDefault();
        var $btn  = $(this);
        if ($btn.prop('disabled')) { return; }
        var $modal = $btn.closest('.wsp-qv-overlay');
        var $root  = $modal.data('qvCartRoot');
        if (!$root || !$root.length || !document.body.contains($root[0])) {
            $root = $('.likadeo-cart-root').not('#wsp-qv-portal-root').first();
        }
        var $grid = $btn.closest('.wsp-qv-grid');
        var pid   = $grid.attr('data-product');
        var ckey  = $grid.attr('data-cart-key') || '';
        var qty   = parseInt($grid.find('.wsp-qv-qty-val').val(), 10) || 1;
        var vid   = $grid.data('qvVid') || '';
        var attrs = '';
        if ($grid.data('qvChosen')) {
            attrs = JSON.stringify($grid.data('qvChosen'));
        } else {
            var $sel = $grid.find('.wsp-qv-var-select');
            if ($sel.length) {
                vid   = $sel.val() || '';
                attrs = $sel.find('option:selected').attr('data-attrs') || '';
            }
        }
        closeQuickView($modal);
        if (!$root.length || $root.attr('data-demo') === '1' || inEditor()) { return; }
        if (ckey) {
            request($root[0], 'switch_cart_variant', {
                cart_key: ckey,
                product_id: pid,
                variation_id: vid,
                variation_attrs: attrs,
                qty: qty
            });
        } else {
            request($root[0], 'add_smart_pair', {
                product_id: pid,
                variation_id: vid,
                variation_attrs: attrs,
                qty: qty,
                slot: -1
            });
        }
    });

    // Live refresh after Loyalty Instant Redeem inside Cart
    $(document.body).on('wsp_luxury_cart_refresh', function (e, rootEl) {
        var $r = rootEl ? $(rootEl) : $('.likadeo-cart-root').first();
        if ($r.length) {
            request($r[0], 'refresh', {});
        }
    });

    // === Multistep Guided Cart Controller (Client-Side Instant Transitions + Pre-Checkout Gate) ===
    function goToStep($root, targetStep, shouldScroll) {
        if (!$root.length || $root.attr('data-layout') !== 'multistep') { return; }
        var total   = Math.max(1, parseInt($root.attr('data-total-steps'), 10) || 1);
        var navMode = $root.attr('data-nav-mode') || 'free_jump';
        var curMax  = Math.max(1, parseInt($root.attr('data-max-step'), 10) || 1);
        var next    = Math.max(1, Math.min(total, parseInt(targetStep, 10) || 1));
        if (navMode === 'guided_locked' && next > curMax + 1) { return; }
        if (next > curMax) { curMax = next; }

        $root.attr('data-active-step', String(next)).attr('data-max-step', String(curMax));

        $root.find('.wsp-step-tab').each(function () {
            var $t   = $(this);
            var num  = parseInt($t.attr('data-step'), 10) || 1;
            var cur  = (num === next);
            var done = (num < next);
            var lock = (navMode === 'guided_locked' && num > curMax);
            $t.toggleClass('is-active', cur)
              .toggleClass('is-done', done)
              .toggleClass('is-locked', lock)
              .attr('aria-selected', cur ? 'true' : 'false');
            if (lock) { $t.attr('aria-disabled', 'true'); } else { $t.removeAttr('aria-disabled'); }
        });

        var conIdx = 0;
        $root.find('.wsp-step-connector').each(function () {
            conIdx++;
            $(this).toggleClass('is-filled', conIdx < next);
        });

        var pct = Math.round((next / total) * 100);
        $root.find('.wsp-stepper-mini-fill').css('width', pct + '%');
        var fmt = $root.attr('data-step-fmt') || 'Step %1$d of %2$d';
        var stepText = fmt
            .replace(/%1\$d/g, String(next))
            .replace(/%2\$d/g, String(total))
            .replace('%d', String(next))
            .replace('%d', String(total));
        $root.find('.wsp-stepper-count-txt').text(stepText);
        var $pctBadge = $root.find('.wsp-stepper-pct-badge');
        if ($pctBadge.length) {
            var lblParts = $pctBadge.text().split('%');
            $pctBadge.text(pct + '%' + (lblParts.length > 1 ? lblParts.slice(1).join('%') : ''));
        }

        $root.find('.wsp-step-panel').each(function () {
            var $p = $(this);
            var pNum = parseInt($p.attr('data-step'), 10) || 1;
            var match = (pNum === next);
            $p.toggleClass('is-active', match).prop('hidden', !match);
        });

        var isLast = (next >= total);
        $root.find('.wsp-summary-step-next').prop('hidden', isLast);
        $root.find('.wsp-summary-pay-cta').prop('hidden', !isLast);

        if (shouldScroll !== false && $root.attr('data-auto-scroll') === '1') {
            var $stepper = $root.find('.wsp-cart-stepper').first();
            if ($stepper.length && $stepper[0].getBoundingClientRect) {
                var r = $stepper[0].getBoundingClientRect();
                if (r.top < 0 || r.top > window.innerHeight * 0.45) {
                    $stepper[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
                }
            }
        }
    }

    $(document).on('click', '.wsp-step-tab', function (e) {
        e.preventDefault();
        var $t = $(this);
        if ($t.hasClass('is-locked')) { return; }
        goToStep(rootOf(this), $t.attr('data-step'), false);
    });
    $(document).on('click', '.wsp-step-next-btn', function (e) {
        e.preventDefault();
        var $root = rootOf(this);
        var cur   = parseInt($root.attr('data-active-step'), 10) || 1;
        var tgt   = $(this).attr('data-next-step') || (cur + 1);
        goToStep($root, tgt, true);
    });
    $(document).on('click', '.wsp-summary-step-next', function (e) {
        e.preventDefault();
        var $root = rootOf(this);
        var cur   = parseInt($root.attr('data-active-step'), 10) || 1;
        goToStep($root, cur + 1, true);
    });
    $(document).on('click', '.wsp-step-prev-btn', function (e) {
        e.preventDefault();
        var $root = rootOf(this);
        var cur   = parseInt($root.attr('data-active-step'), 10) || 1;
        goToStep($root, cur - 1, true);
    });
    $(document).on('click', '.wsp-rv-edit-btn, .wsp-step-skip-review-btn', function (e) {
        e.preventDefault();
        goToStep(rootOf(this), $(this).attr('data-goto-step'), true);
    });

    // 1-Click Quick Note Chips -> Appends/Sets Order Note + Live Step 4 Sync + Session Save
    $(document).on('click', '.wsp-quick-note-chip', function (e) {
        e.preventDefault();
        var $chip  = $(this);
        var $root  = rootOf(this);
        var $wrap  = $chip.closest('.wsp-cart-note-wrap');
        var $ta    = $wrap.find('.wsp-cart-note-input');
        var addTxt = $.trim($chip.attr('data-note') || '');
        if (!addTxt || !$ta.length) { return; }
        var curVal = $.trim($ta.val() || '');
        var nextVal = curVal ? (curVal.indexOf(addTxt) === -1 ? curVal + ' | ' + addTxt : curVal) : addTxt;
        $ta.val(nextVal);
        $root.find('.wsp-rv-note-val').text(nextVal);
        if (inEditor() || $root.attr('data-demo') === '1') { return; }
        $wrap.find('.wsp-cart-note-save').trigger('click');
    });

    // Also mirror typed order notes into Step 4 review card live
    $(document).on('input', '.wsp-cart-note-input', function () {
        var $root = rootOf(this);
        var val   = $.trim($(this).val() || '');
        if (val) { $root.find('.wsp-rv-note-val').text(val); }
    });

    // Final Pre-Checkout Confirmation Checkbox State & Mandatory Gate
    $(document).on('change', '.wsp-final-confirm-cb', function () {
        var $cb   = $(this);
        var $root = rootOf(this);
        var $box  = $cb.closest('.wsp-final-confirm-box');
        var isOk  = $cb.is(':checked');
        $box.toggleClass('is-checked', isOk).removeClass('is-error');
        $box.find('.wsp-confirm-error-msg').prop('hidden', true);
        if (inEditor() || $root.attr('data-demo') === '1') { return; }
        $.ajax({
            url: C.ajaxUrl,
            type: 'POST',
            dataType: 'json',
            data: {
                cart_action: 'confirm_checkout_ready',
                confirmed: isOk ? '1' : '0',
                lang: $root.attr('data-lang') || 'de',
                cfg: $root.attr('data-cfg') || '',
                sig: $root.attr('data-sig') || '',
                security: C.nonce
            }
        });
    });

    $(document).on('click', '.likadeo-cta-checkout[data-confirm-gate="1"]', function (e) {
        var $btn  = $(this);
        var $root = rootOf(this);
        if ($root.attr('data-layout') !== 'multistep') { return; }
        var total = Math.max(1, parseInt($root.attr('data-total-steps'), 10) || 1);
        var cur   = parseInt($root.attr('data-active-step'), 10) || 1;
        if (cur < total) {
            e.preventDefault();
            goToStep($root, total, true);
            return;
        }
        var reqConfirm = $root.attr('data-require-confirm') === '1';
        var $cb = $root.find('.wsp-final-confirm-cb').first();
        if (reqConfirm && $cb.length && !$cb.is(':checked')) {
            e.preventDefault();
            var $box = $cb.closest('.wsp-final-confirm-box');
            $box.removeClass('is-error');
            void $box[0].offsetWidth;
            $box.addClass('is-error');
            $box.find('.wsp-confirm-error-msg').prop('hidden', false);
            $cb.trigger('focus');
            return;
        }
        if (inEditor() || $root.attr('data-demo') === '1') {
            e.preventDefault();
            return;
        }
        if (reqConfirm && $cb.length) {
            e.preventDefault();
            var href = $btn.attr('href') || $root.attr('data-checkout-url') || '';
            var redirMsg = $root.attr('data-redirect-msg') || '';
            if (redirMsg) { $btn.find('span').text(redirMsg); }
            $btn.css('pointer-events', 'none');
            $.ajax({
                url: C.ajaxUrl,
                type: 'POST',
                dataType: 'json',
                data: {
                    cart_action: 'confirm_checkout_ready',
                    confirmed: '1',
                    lang: $root.attr('data-lang') || 'de',
                    cfg: $root.attr('data-cfg') || '',
                    sig: $root.attr('data-sig') || '',
                    security: C.nonce
                }
            }).always(function (res) {
                var target = (res && res.success && res.data && res.data.checkout_url) ? res.data.checkout_url : href;
                if (target && target !== '#') {
                    window.location.href = target;
                }
            });
        }
    });
})(jQuery);
JS;
	}

	/**
	 * Register submenu under Veltron Commerce Hub.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Cart Builder', 'wsp-elementor-product' ),
			__( 'Cart Builder', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Admin warning if standalone Cart snippet/plugin is still active.
	 */
	public static function render_conflict_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen ? (string) $screen->id : '';
		if ( ! Admin_Hub::is_hub_admin_screen() && false === strpos( $screen_id, 'snippets' ) && 'plugins' !== $screen_id ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Veltron Commerce Cart Widget Notice:', 'wsp-elementor-product' ); ?></strong>
				<?php
				esc_html_e(
					'A standalone legacy Cart plugin or Code Snippet is still active and managing the Cart widget. Deactivate it so Veltron Commerce manages the Cart widget and its built-in Loyalty Points banner settings cleanly.',
					'wsp-elementor-product'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save Cart Widget defaults & sync Loyalty Cart visibility toggles.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$pos = isset( $_POST['loyalty_bar_position'] ) ? sanitize_key( wp_unslash( $_POST['loyalty_bar_position'] ) ) : 'top';
		if ( ! in_array( $pos, array( 'top', 'inside_pane' ), true ) ) {
			$pos = 'top';
		}

		$p_place = isset( $_POST['pairing_placement'] ) ? sanitize_key( wp_unslash( $_POST['pairing_placement'] ) ) : 'below_items';
		if ( ! in_array( $p_place, array( 'below_items', 'inside_summary', 'both' ), true ) ) {
			$p_place = 'below_items';
		}
		$p_mode = isset( $_POST['pairing_mode'] ) ? sanitize_key( wp_unslash( $_POST['pairing_mode'] ) ) : 'smart_auto';
		if ( ! in_array( $p_mode, array( 'smart_auto', 'cross_sell_only', 'custom_rules_first' ), true ) ) {
			$p_mode = 'smart_auto';
		}
		$vis_cnt   = max( 1, absint( $_POST['pairing_visible_count'] ?? ( $_POST['cross_limit'] ?? 10 ) ) );
		$p_layout  = isset( $_POST['pairing_layout'] ) ? sanitize_key( wp_unslash( $_POST['pairing_layout'] ) ) : 'carousel';
		if ( ! in_array( $p_layout, array( 'carousel', 'grid', 'compact_list' ), true ) ) {
			$p_layout = 'carousel';
		}
		$p_density = isset( $_POST['pairing_card_density'] ) ? sanitize_key( wp_unslash( $_POST['pairing_card_density'] ) ) : 'ultra_minimal';
		if ( ! in_array( $p_density, array( 'ultra_minimal', 'balanced', 'detailed' ), true ) ) {
			$p_density = 'ultra_minimal';
		}
		$p_ratio = isset( $_POST['pairing_img_ratio'] ) ? sanitize_text_field( wp_unslash( $_POST['pairing_img_ratio'] ) ) : '1/1';
		if ( ! in_array( $p_ratio, array( '1/1', '4/5', '3/4' ), true ) ) {
			$p_ratio = '1/1';
		}
		$badges_in  = isset( $_POST['badges'] ) && is_array( $_POST['badges'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['badges'] ) ) : array();
		$badges_ok  = array_values( array_intersect( $badges_in, array( '1', '2', '3', '4' ) ) );
		$pay_in     = isset( $_POST['payment_methods'] ) && is_array( $_POST['payment_methods'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['payment_methods'] ) ) : array();
		$pay_allow  = array( 'visa', 'mastercard', 'applepay', 'paypal', 'amex', 'klarna', 'sepa', 'shetab', 'cod', 'ssl' );
		$pay_ok     = array_values( array_intersect( $pay_in, $pay_allow ) );
		$est_min    = max( 0, absint( $_POST['est_delivery_min'] ?? 2 ) );
		$est_max    = max( $est_min, absint( $_POST['est_delivery_max'] ?? 4 ) );
		$layout_m   = isset( $_POST['cart_layout_mode'] ) ? sanitize_key( wp_unslash( $_POST['cart_layout_mode'] ) ) : 'single_page';
		if ( ! in_array( $layout_m, array( 'fast_2step', 'multistep', 'single_page' ), true ) ) {
			$layout_m = 'single_page';
		}
		$step_st    = isset( $_POST['stepper_style'] ) ? sanitize_key( wp_unslash( $_POST['stepper_style'] ) ) : 'floating_pills';
		if ( ! in_array( $step_st, array( 'floating_pills', 'timeline_line', 'compact_cards' ), true ) ) {
			$step_st = 'floating_pills';
		}
		$step_nav   = isset( $_POST['step_navigation_mode'] ) ? sanitize_key( wp_unslash( $_POST['step_navigation_mode'] ) ) : 'free_jump';
		if ( ! in_array( $step_nav, array( 'free_jump', 'guided_locked' ), true ) ) {
			$step_nav = 'free_jump';
		}
		$custom_txt = array();
		if ( isset( $_POST['custom_texts'] ) && is_array( $_POST['custom_texts'] ) ) {
			$ov_keys = array_keys( self::override_keys() );
			foreach ( self::supported_langs() as $lk ) {
				if ( empty( $_POST['custom_texts'][ $lk ] ) || ! is_array( $_POST['custom_texts'][ $lk ] ) ) {
					continue;
				}
				foreach ( $ov_keys as $ok ) {
					$v = sanitize_text_field( (string) wp_unslash( $_POST['custom_texts'][ $lk ][ $ok ] ?? '' ) );
					if ( '' !== $v ) {
						$custom_txt[ $lk ][ $ok ] = $v;
					}
				}
			}
		}

		// Unlimited Custom Pairing Rules.
		$pairing_rules = array();
		if ( isset( $_POST['wsp_pr_src_cat'] ) && is_array( $_POST['wsp_pr_src_cat'] ) ) {
			$src_cats  = array_map( 'absint', wp_unslash( $_POST['wsp_pr_src_cat'] ) );
			$tgt_cats  = array_map( 'absint', wp_unslash( (array) ( $_POST['wsp_pr_tgt_cat'] ?? array() ) ) );
			$src_prods = array_map( 'absint', wp_unslash( (array) ( $_POST['wsp_pr_src_prod'] ?? array() ) ) );
			$tgt_prods = array_map( 'absint', wp_unslash( (array) ( $_POST['wsp_pr_tgt_prod'] ?? array() ) ) );
			$badges    = array_map( 'sanitize_text_field', wp_unslash( (array) ( $_POST['wsp_pr_badge'] ?? array() ) ) );
			$boosts    = array_map( 'absint', wp_unslash( (array) ( $_POST['wsp_pr_boost'] ?? array() ) ) );
			foreach ( $src_cats as $i => $sc ) {
				$tc = $tgt_cats[ $i ] ?? 0;
				$sp = $src_prods[ $i ] ?? 0;
				$tp = $tgt_prods[ $i ] ?? 0;
				if ( ( $sc > 0 || $sp > 0 ) && ( $tc > 0 || $tp > 0 ) ) {
					$pairing_rules[] = array(
						'source_cat'     => $sc,
						'target_cat'     => $tc,
						'source_product' => $sp,
						'target_product' => $tp,
						'badge'          => (string) ( $badges[ $i ] ?? '' ),
						'boost'          => max( 20, min( 300, (int) ( $boosts[ $i ] ?? 125 ) ) ),
					);
				}
			}
		}

		// Unlimited Reward Milestones.
		$milestones = array();
		if ( isset( $_POST['wsp_ms_amount'] ) && is_array( $_POST['wsp_ms_amount'] ) ) {
			$amounts  = wp_unslash( $_POST['wsp_ms_amount'] );
			$types    = wp_unslash( (array) ( $_POST['wsp_ms_type'] ?? array() ) );
			$values   = wp_unslash( (array) ( $_POST['wsp_ms_value'] ?? array() ) );
			$gift_ids = wp_unslash( (array) ( $_POST['wsp_ms_gift'] ?? array() ) );
			$labels   = wp_unslash( (array) ( $_POST['wsp_ms_label'] ?? array() ) );
			foreach ( $amounts as $i => $raw_amt ) {
				$amt = max( 0.0, (float) $raw_amt );
				if ( $amt <= 0 ) {
					continue;
				}
				$mtype = sanitize_key( (string) ( $types[ $i ] ?? 'free_shipping' ) );
				if ( ! in_array( $mtype, array( 'free_shipping', 'discount_percent', 'discount_fixed', 'free_gift', 'badge_only' ), true ) ) {
					$mtype = 'badge_only';
				}
				$milestones[] = array(
					'id'              => 'ms_' . $i,
					'amount'          => $amt,
					'type'            => $mtype,
					'value'           => max( 0.0, (float) ( $values[ $i ] ?? 0 ) ),
					'gift_product_id' => absint( $gift_ids[ $i ] ?? 0 ),
					'label'           => sanitize_text_field( (string) ( $labels[ $i ] ?? '' ) ),
				);
			}
		}

		$prev          = self::get_admin_config();
		$new_preset    = sanitize_key( (string) wp_unslash( $_POST['cart_style_preset'] ?? 'atelier_classic' ) );
		$auto_sync     = ! isset( $_POST['auto_sync_palette'] ) || ! empty( $_POST['auto_sync_palette'] );
		$cart_style_id = sanitize_key( (string) wp_unslash( $_POST['cart_page_style'] ?? '' ) );

		$in_primary    = sanitize_hex_color( (string) wp_unslash( $_POST['primary_color'] ?? '' ) ) ?: '';
		$in_accent     = sanitize_hex_color( (string) wp_unslash( $_POST['accent_color'] ?? '' ) ) ?: '';
		$in_bg         = sanitize_hex_color( (string) wp_unslash( $_POST['bg_color'] ?? ( $prev['bg_color'] ?? '' ) ) ) ?: '';
		$in_card       = sanitize_hex_color( (string) wp_unslash( $_POST['card_color'] ?? '' ) ) ?: '';
		$in_text       = sanitize_hex_color( (string) wp_unslash( $_POST['text_color'] ?? ( $prev['text_color'] ?? '' ) ) ) ?: '';
		$in_muted      = sanitize_hex_color( (string) wp_unslash( $_POST['muted_color'] ?? ( $prev['muted_color'] ?? '' ) ) ) ?: '';
		$in_border     = sanitize_hex_color( (string) wp_unslash( $_POST['border_color'] ?? ( $prev['border_color'] ?? '' ) ) ) ?: '';
		$in_radius     = min( 32, max( 0, absint( $_POST['card_radius'] ?? 16 ) ) );

		$colors_same   = (
			$in_primary === (string) ( $prev['primary_color'] ?? '' )
			&& $in_accent === (string) ( $prev['accent_color'] ?? '' )
			&& $in_card === (string) ( $prev['card_color'] ?? '' )
		);

		$pal = array();
		if ( '' !== $cart_style_id && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$sp_def = Industry_Presets::get_surface_page_style( 'cart', $cart_style_id );
			if ( ! empty( $sp_def['cart_preset'] ) ) {
				$new_preset = (string) $sp_def['cart_preset'];
			}
			if ( $auto_sync && ! empty( $sp_def['palette'] ) ) {
				$pal = Industry_Presets::derive_palette_tokens( (array) $sp_def['palette'] );
			}
		} elseif ( $auto_sync && $new_preset !== (string) ( $prev['cart_style_preset'] ?? 'atelier_classic' ) && $colors_same && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$pal = Industry_Presets::resolve_palette_for_preset( 'cart', $new_preset );
		}

		if ( ! empty( $pal ) ) {
			$in_primary = (string) ( $pal['accent'] ?? $in_primary );
			$in_accent  = (string) ( $pal['secondary'] ?? $in_accent );
			$in_bg      = (string) ( $pal['surface'] ?? $in_bg );
			$in_card    = (string) ( $pal['card_bg'] ?? $in_card );
			$in_text    = (string) ( $pal['text'] ?? $in_text );
			$in_muted   = (string) ( $pal['muted'] ?? $in_muted );
			$in_border  = (string) ( $pal['border'] ?? $in_border );
			if ( isset( $pal['radius'] ) ) {
				$in_radius = min( 32, max( 0, (int) $pal['radius'] ) );
			}
		}

		self::save_admin_config(
			array(
				'enabled'                  => ! empty( $_POST['enabled'] ) ? 'yes' : 'no',
				'enforce_global'           => ! empty( $_POST['enforce_global'] ) ? 'yes' : 'no',
				'cart_style_preset'        => $new_preset,
				'primary_color'            => $in_primary,
				'accent_color'             => $in_accent,
				'bg_color'                 => $in_bg,
				'card_color'               => $in_card,
				'text_color'               => $in_text,
				'muted_color'              => $in_muted,
				'border_color'             => $in_border,
				'sp_bg_color'              => sanitize_hex_color( (string) wp_unslash( $_POST['sp_bg_color'] ?? '' ) ) ?: '',
				'qv_bg_color'              => sanitize_hex_color( (string) wp_unslash( $_POST['qv_bg_color'] ?? '' ) ) ?: '',
				'saved_bg_color'           => sanitize_hex_color( (string) wp_unslash( $_POST['saved_bg_color'] ?? '' ) ) ?: '',
				'card_radius'              => $in_radius,
				'item_spacing'             => min( 40, max( 4, absint( $_POST['item_spacing'] ?? 14 ) ) ),
				'btn_height'               => min( 68, max( 36, absint( $_POST['btn_height'] ?? 50 ) ) ),
				'show_shipping_bar'        => ! empty( $_POST['show_shipping_bar'] ) ? 'yes' : 'no',
				'show_clear'               => ! empty( $_POST['show_clear'] ) ? 'yes' : 'no',
				'show_share_bag'           => ! empty( $_POST['show_share_bag'] ) ? 'yes' : 'no',
				'show_unit_price'          => ! empty( $_POST['show_unit_price'] ) ? 'yes' : 'no',
				'show_sku'                 => ! empty( $_POST['show_sku'] ) ? 'yes' : 'no',
				'show_line_savings'        => ! empty( $_POST['show_line_savings'] ) ? 'yes' : 'no',
				'show_item_loyalty_pts'    => ! empty( $_POST['show_item_loyalty_pts'] ) ? 'yes' : 'no',
				'show_item_quick_view'     => ! empty( $_POST['show_item_quick_view'] ) ? 'yes' : 'no',
				'show_item_variant_switch' => ! empty( $_POST['show_item_variant_switch'] ) ? 'yes' : 'no',
				'show_save_for_later'      => ! empty( $_POST['show_save_for_later'] ) ? 'yes' : 'no',
				'show_coupon'              => ! empty( $_POST['show_coupon'] ) ? 'yes' : 'no',
				'show_trust'               => ! empty( $_POST['show_trust'] ) ? 'yes' : 'no',
				'badges'                   => $badges_ok,
				'show_continue'            => ! empty( $_POST['show_continue'] ) ? 'yes' : 'no',
				'show_cross_sells'         => ! empty( $_POST['show_cross_sells'] ) ? 'yes' : 'no',
				'show_mobile_bar'          => ! empty( $_POST['show_mobile_bar'] ) ? 'yes' : 'no',
				'sticky'                   => ! empty( $_POST['sticky'] ) ? 'yes' : 'no',
				'show_loyalty_bar'         => ! empty( $_POST['show_loyalty_bar'] ) ? 'yes' : 'no',
				'show_loyalty_notice'      => ! empty( $_POST['show_loyalty_notice'] ) ? 'yes' : 'no',
				'loyalty_bar_position'     => $pos,
				'free_threshold'           => max( 0, (float) ( $_POST['free_threshold'] ?? 0 ) ),
				'cross_limit'              => $vis_cnt,
				'pairing_mode'             => $p_mode,
				'pairing_placement'        => $p_place,
				'pairing_visible_count'    => $vis_cnt,
				'pairing_pool_limit'       => max( 0, absint( $_POST['pairing_pool_limit'] ?? 0 ) ),
				'pairing_allow_variable'   => ! empty( $_POST['pairing_allow_variable'] ) ? 'yes' : 'no',
				'pairing_layout'           => $p_layout,
				'pairing_card_density'     => $p_density,
				'pairing_cols_desktop'     => min( 8, max( 1, absint( $_POST['pairing_cols_desktop'] ?? 4 ) ) ),
				'pairing_cols_tablet'      => min( 6, max( 1, absint( $_POST['pairing_cols_tablet'] ?? 3 ) ) ),
				'pairing_cols_mobile'      => min( 4, max( 1, absint( $_POST['pairing_cols_mobile'] ?? 2 ) ) ),
				'pairing_arrows'           => ! empty( $_POST['pairing_arrows'] ) ? 'yes' : 'no',
				'pairing_dots'             => ! empty( $_POST['pairing_dots'] ) ? 'yes' : 'no',
				'pairing_autoplay'         => ! empty( $_POST['pairing_autoplay'] ) ? 'yes' : 'no',
				'pairing_autoplay_speed'   => min( 15000, max( 1500, absint( $_POST['pairing_autoplay_speed'] ?? 4500 ) ) ),
				'pairing_img_ratio'        => $p_ratio,
				'pairing_hover_second_img' => ! empty( $_POST['pairing_hover_second_img'] ) ? 'yes' : 'no',
				'enable_quick_view'        => ! empty( $_POST['enable_quick_view'] ) ? 'yes' : 'no',
				'qv_show_gallery'          => ! empty( $_POST['qv_show_gallery'] ) ? 'yes' : 'no',
				'qv_show_rating'           => ! empty( $_POST['qv_show_rating'] ) ? 'yes' : 'no',
				'qv_show_sku'              => ! empty( $_POST['qv_show_sku'] ) ? 'yes' : 'no',
				'qv_show_stock'            => ! empty( $_POST['qv_show_stock'] ) ? 'yes' : 'no',
				'qv_show_short_desc'       => ! empty( $_POST['qv_show_short_desc'] ) ? 'yes' : 'no',
				'qv_show_specs'            => ! empty( $_POST['qv_show_specs'] ) ? 'yes' : 'no',
				'qv_show_full_link'        => ! empty( $_POST['qv_show_full_link'] ) ? 'yes' : 'no',
				'show_pairing_tabs'        => ! empty( $_POST['show_pairing_tabs'] ) ? 'yes' : 'no',
				'show_summary_booster'     => ! empty( $_POST['show_summary_booster'] ) ? 'yes' : 'no',
				'enable_milestones'        => ! empty( $_POST['enable_milestones'] ) ? 'yes' : 'no',
				'show_available_coupons'   => ! empty( $_POST['show_available_coupons'] ) ? 'yes' : 'no',
				'show_cart_gift_wrap'      => ! empty( $_POST['show_cart_gift_wrap'] ) ? 'yes' : 'no',
				'show_order_note'          => ! empty( $_POST['show_order_note'] ) ? 'yes' : 'no',
				'show_savings_banner'      => ! empty( $_POST['show_savings_banner'] ) ? 'yes' : 'no',
				'show_low_stock_badge'     => ! empty( $_POST['show_low_stock_badge'] ) ? 'yes' : 'no',
				'low_stock_threshold'      => max( 1, absint( $_POST['low_stock_threshold'] ?? 5 ) ),
				'show_reservation_bar'     => ! empty( $_POST['show_reservation_bar'] ) ? 'yes' : 'no',
				'reservation_minutes'      => max( 1, absint( $_POST['reservation_minutes'] ?? 15 ) ),
				'show_est_delivery'        => ! empty( $_POST['show_est_delivery'] ) ? 'yes' : 'no',
				'est_delivery_min'         => $est_min,
				'est_delivery_max'         => $est_max,
				'show_shipping_estimator'  => ! empty( $_POST['show_shipping_estimator'] ) ? 'yes' : 'no',
				'show_payment_icons'       => ! empty( $_POST['show_payment_icons'] ) ? 'yes' : 'no',
				'payment_methods'          => $pay_ok,
				'cart_layout_mode'         => $layout_m,
				'stepper_style'            => $step_st,
				'step_navigation_mode'     => $step_nav,
				'show_step_progress_pct'   => ! empty( $_POST['show_step_progress_pct'] ) ? 'yes' : 'no',
				'enable_step_delivery'     => ! empty( $_POST['enable_step_delivery'] ) ? 'yes' : 'no',
				'enable_step_rewards'      => ! empty( $_POST['enable_step_rewards'] ) ? 'yes' : 'no',
				'show_quick_note_chips'    => ! empty( $_POST['show_quick_note_chips'] ) ? 'yes' : 'no',
				'require_final_confirm'    => ! empty( $_POST['require_final_confirm'] ) ? 'yes' : 'no',
				'auto_scroll_step'         => ! empty( $_POST['auto_scroll_step'] ) ? 'yes' : 'no',
				'stepper_bg_color'         => sanitize_hex_color( (string) wp_unslash( $_POST['stepper_bg_color'] ?? '' ) ) ?: '',
				'stepper_active_bg'        => sanitize_hex_color( (string) wp_unslash( $_POST['stepper_active_bg'] ?? '' ) ) ?: '',
				'stepper_active_text'      => sanitize_hex_color( (string) wp_unslash( $_POST['stepper_active_text'] ?? '' ) ) ?: '',
				'stepper_done_color'       => sanitize_hex_color( (string) wp_unslash( $_POST['stepper_done_color'] ?? '' ) ) ?: '',
				'stepper_line_color'       => sanitize_hex_color( (string) wp_unslash( $_POST['stepper_line_color'] ?? '' ) ) ?: '',
				'confirm_box_bg'           => sanitize_hex_color( (string) wp_unslash( $_POST['confirm_box_bg'] ?? '' ) ) ?: '',
				'confirm_box_border'       => sanitize_hex_color( (string) wp_unslash( $_POST['confirm_box_border'] ?? '' ) ) ?: '',
				'stepper_radius'           => min( 50, max( 0, absint( $_POST['stepper_radius'] ?? 14 ) ) ),
				'pairing_rules'            => $pairing_rules,
				'milestones'               => $milestones,
				'custom_texts'             => $custom_txt,
			)
		);

		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ) {
			$lp_cfg                           = Loyalty_Points::get_config();
			$lp_cfg['show_cart_top_bar']      = ! empty( $_POST['lp_show_cart_top_bar'] ) ? 'yes' : 'no';
			$lp_cfg['show_cart_quick_redeem'] = ! empty( $_POST['lp_show_cart_quick_redeem'] ) ? 'yes' : 'no';
			$lp_cfg['show_cart_notice']       = ! empty( $_POST['lp_show_cart_notice'] ) ? 'yes' : 'no';
			Loyalty_Points::save_config( $lp_cfg );
		}

		if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$sync_key = '' !== $cart_style_id ? $cart_style_id : $new_preset;
			Industry_Presets::apply_surface_palette_sync(
				'cart',
				$sync_key,
				false,
				array_filter(
					array(
						'accent'        => $in_primary,
						'secondary'     => $in_accent,
						'surface'       => $in_bg,
						'card_bg'       => $in_card,
						'text'          => $in_text,
						'muted'         => $in_muted,
						'border'        => $in_border,
						'border_radius' => $in_radius,
					),
					static function ( $v ) {
						return '' !== $v && null !== $v;
					}
				)
			);
		}

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_cart_saved=1' )
		);
		exit;
	}

	/**
	 * Optional 1-click helper to replace `[woocommerce_cart]` / WC Block with `[likadeo_cart]` on WooCommerce Cart page(s).
	 */
	public static function handle_admin_assign_cart_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ASSIGN_PAGE );

		$cart_ids = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			$base = (int) wc_get_page_id( 'cart' );
			if ( $base > 0 ) {
				$cart_ids[] = $base;
				if ( function_exists( 'pll_get_post_translations' ) ) {
					foreach ( (array) pll_get_post_translations( $base ) as $tid ) {
						$tid = (int) $tid;
						if ( $tid > 0 ) {
							$cart_ids[] = $tid;
						}
					}
				}
			}
		}

		$updated = 0;
		foreach ( array_unique( $cart_ids ) as $pid ) {
			$post = get_post( $pid );
			if ( ! $post ) {
				continue;
			}
			// Never overwrite custom Elementor pages automatically; only standard WC cart pages lacking likadeo_cart.
			$is_el = 'builder' === get_post_meta( $pid, '_elementor_edit_mode', true );
			if ( $is_el ) {
				continue;
			}
			if ( false === strpos( (string) $post->post_content, '[likadeo_cart]' ) ) {
				wp_update_post(
					array(
						'ID'           => $pid,
						'post_content' => '[likadeo_cart]',
					)
				);
				$updated++;
			}
		}

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_cart_assigned=' . $updated )
		);
		exit;
	}

	/**
	 * Render Veltron Commerce -> Cart Widget management screen.
	 */
	public static function render_admin_page(): void {
		$cfg    = self::get_admin_config();
		$lp_cfg = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ? Loyalty_Points::get_config() : array();
		$lp_on  = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();

		$cart_page_id   = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'cart' ) : 0;
		$cart_edit_url  = $cart_page_id > 0
			? ( class_exists( __NAMESPACE__ . '\\Template_Manager' )
				? Template_Manager::quick_action_url( 'open_surface_el', 'cart', self::MENU_SLUG, array( 'wsp_tm_post' => $cart_page_id ) )
				: admin_url( 'post.php?post=' . $cart_page_id . '&action=elementor' ) )
			: '';
		$cart_view_url  = $cart_page_id > 0 ? get_permalink( $cart_page_id ) : '';
		$cart_has_wsp   = false;
		if ( $cart_page_id > 0 ) {
			$cpost        = get_post( $cart_page_id );
			$el_data      = get_post_meta( $cart_page_id, '_elementor_data', true );
			$cart_has_wsp = ( $cpost && ( false !== strpos( (string) $cpost->post_content, 'likadeo_cart' ) || false !== strpos( (string) $cpost->post_content, 'veltron_cart' ) ) )
				|| ( is_string( $el_data ) && false !== strpos( $el_data, 'likadeo_luxury_cart' ) );
		}
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<?php Admin_Hub::render_surface_builder_bar( 'cart', self::MENU_SLUG ); ?>

			<?php if ( self::$snippet_conflict ) : ?>
				<div class="wsp-hub-notice is-error">
					<strong><?php esc_html_e( 'Standalone Cart Plugin / Snippet Still Active:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Deactivate your standalone legacy Cart plugin or snippet so Veltron Commerce manages the Cart widget and its built-in Loyalty Points settings directly.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['wsp_cart_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Cart Widget defaults & Loyalty Cart banner settings saved & synced.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['wsp_tm_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Smart Cart Page Takeover & Theme Layout override updated.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<?php if ( isset( $_GET['wsp_cart_assigned'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php
					printf(
						/* translators: %d: number of updated cart pages */
						esc_html__( 'Updated %d WooCommerce Cart page(s) to use [veltron_cart].', 'wsp-elementor-product' ),
						absint( $_GET['wsp_cart_assigned'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					);
					?>
				</div>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Cart Widget Status', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">
						<?php echo self::$snippet_conflict ? esc_html__( 'Legacy Snippet Active', 'wsp-elementor-product' ) : ( self::is_enabled() ? esc_html__( 'Managed by Veltron Commerce', 'wsp-elementor-product' ) : esc_html__( 'Disabled', 'wsp-elementor-product' ) ); ?>
					</strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Original visual design preserved 100%', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Loyalty Cart Banners', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">
						<?php echo $lp_on ? esc_html__( 'Integrated & Active', 'wsp-elementor-product' ) : esc_html__( 'Loyalty Disabled', 'wsp-elementor-product' ); ?>
					</strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Top Progress Bar + Summary Notice + Elementor', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Elementor Widget & Shortcode', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:14px;"><code>likadeo_luxury_cart</code></strong>
					<span class="wsp-hub-kpi-sub"><code>[veltron_cart]</code> · <code>[wsp_cart]</code> · <code>[likadeo_cart]</code></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'WooCommerce Cart Page', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">
						<?php echo $cart_has_wsp ? esc_html__( 'Smart Cart Detected ✓', 'wsp-elementor-product' ) : esc_html__( 'Ready to Attach', 'wsp-elementor-product' ); ?>
					</strong>
					<span class="wsp-hub-kpi-sub">
						<?php if ( $cart_edit_url ) : ?>
							<a href="<?php echo esc_url( $cart_edit_url ); ?>"><?php esc_html_e( 'Edit in Elementor →', 'wsp-elementor-product' ); ?></a>
						<?php else : ?>
							<?php esc_html_e( 'Polylang DE / FR / FA / EN', 'wsp-elementor-product' ); ?>
						<?php endif; ?>
					</span>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
				<?php wp_nonce_field( self::NONCE_SAVE ); ?>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '1. Smart Cart Master & Loyalty Points Integration', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Manage global defaults for the Cart widget and keep Loyalty Points Cart banners synchronized with Elementor and Loyalty & Points.', 'wsp-elementor-product' ); ?></p>
						</div>
						<label class="wsp-toggle">
							<input type="checkbox" name="enabled" value="1" <?php checked( 'yes' === ( $cfg['enabled'] ?? 'yes' ) ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>

					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row" style="grid-column:1 / -1;background:#fffbf2;border-color:#e8d7b8;">
							<span>
								<strong><?php esc_html_e( 'Enforce Dashboard Settings Across All Elementor Cart Widgets & Shortcodes', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'When ON, changes saved here immediately override pre-saved Elementor widget settings across your entire site. Turn OFF if you customize each Elementor Cart widget individually.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="enforce_global" value="1" <?php checked( 'yes' === ( $cfg['enforce_global'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Loyalty: Top Progress Bar inside Cart Widget', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Shows points earned on this cart + VIP goal bar natively inside the Cart widget.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_loyalty_bar" value="1" <?php checked( 'yes' === ( $cfg['show_loyalty_bar'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Loyalty: Summary Notice Above Checkout Button', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Displays total cart earn points directly inside the Cart Summary card.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_loyalty_notice" value="1" <?php checked( 'yes' === ( $cfg['show_loyalty_notice'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Global Sync: Loyalty Cart Top Progress Bar', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Master Loyalty switch for Cart Top Progress Bar (synced with Loyalty & Points).', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="lp_show_cart_top_bar" value="1" <?php checked( 'yes' === ( $lp_cfg['show_cart_top_bar'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Global Sync: 1-Click Instant Points Redeem in Cart', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Lets signed-in shoppers redeem points and apply a voucher right inside Cart.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="lp_show_cart_quick_redeem" value="1" <?php checked( 'yes' === ( $lp_cfg['show_cart_quick_redeem'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Global Sync: Loyalty Cart Totals Notice', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Master Loyalty switch for Cart Summary Points Banner.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="lp_show_cart_notice" value="1" <?php checked( 'yes' === ( $lp_cfg['show_cart_notice'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Free Shipping Progress Bar', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Default state for shortcode [likadeo_cart] and new Elementor Cart widgets.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_shipping_bar" value="1" <?php checked( 'yes' === ( $cfg['show_shipping_bar'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Coupon Field & Clear Cart Button', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Shows promo code drawer and empty-cart action inside items card.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_coupon" value="1" <?php checked( 'yes' === ( $cfg['show_coupon'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Clear Cart Button', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Displays "Clear Cart" link in items header.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_clear" value="1" <?php checked( 'yes' === ( $cfg['show_clear'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Unit Price & Cross-Sells', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Show unit price per line item.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_unit_price" value="1" <?php checked( 'yes' === ( $cfg['show_unit_price'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Show Product SKU', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Show product SKU below variation details.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_sku" value="1" <?php checked( 'yes' === ( $cfg['show_sku'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Cross-Sells Carousel Grid', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Display WooCommerce cross-sells under items list.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_cross_sells" value="1" <?php checked( 'yes' === ( $cfg['show_cross_sells'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Trust Signals & Continue Shopping', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Show security & authenticity badges below Checkout CTA.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_trust" value="1" <?php checked( 'yes' === ( $cfg['show_trust'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Continue Shopping Link', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Shows back-to-shop link at bottom of cart card.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_continue" value="1" <?php checked( 'yes' === ( $cfg['show_continue'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Sticky Summary & Mobile Bar', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Keep summary sticky on desktop scroll.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="sticky" value="1" <?php checked( 'yes' === ( $cfg['sticky'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Default: Mobile Fixed Checkout Bar', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Sticky total + checkout CTA bar on mobile screens.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_mobile_bar" value="1" <?php checked( 'yes' === ( $cfg['show_mobile_bar'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>

					<?php
					$cart_styles = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_surface_page_styles( 'cart' ) : array();
					$cart_pals   = array();
					if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
						foreach ( array( 'atelier_classic', 'aurora_glass', 'minimal_pure', 'obsidian_vip', 'warm_sand', 'grocery_market', 'bistro_warm', 'perfume_noir' ) as $ck ) {
							$cart_pals[ $ck ] = Industry_Presets::resolve_palette_for_preset( 'cart', $ck );
						}
					}
					if ( ! empty( $cart_styles ) ) :
						?>
						<div style="margin-top:16px;padding:14px;border-radius:12px;background:#faf8f4;border:1px solid #e6ddd0;">
							<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap;">
								<strong style="font-size:13px;color:#1c1917;"><?php esc_html_e( 'Ready-Made Luxury Cart Styles (1-Click Auto-Colors + Layout)', 'wsp-elementor-product' ); ?></strong>
								<label style="font-size:12px;font-weight:600;color:#475569;">
									<input type="checkbox" id="wsp_cart_auto_sync" name="auto_sync_palette" value="1" checked />
									<?php esc_html_e( 'Auto-sync color palette when changing preset', 'wsp-elementor-product' ); ?>
								</label>
							</div>
							<input type="hidden" id="wsp_cart_page_style" name="cart_page_style" value="" />
							<input type="hidden" id="wsp_cart_bg_col" name="bg_color" value="<?php echo esc_attr( (string) ( $cfg['bg_color'] ?? '' ) ); ?>" />
							<input type="hidden" id="wsp_cart_text_col" name="text_color" value="<?php echo esc_attr( (string) ( $cfg['text_color'] ?? '' ) ); ?>" />
							<input type="hidden" id="wsp_cart_muted_col" name="muted_color" value="<?php echo esc_attr( (string) ( $cfg['muted_color'] ?? '' ) ); ?>" />
							<input type="hidden" id="wsp_cart_border_col" name="border_color" value="<?php echo esc_attr( (string) ( $cfg['border_color'] ?? '' ) ); ?>" />
							<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(215px,1fr));gap:10px;">
								<?php foreach ( $cart_styles as $sid => $st ) : ?>
									<?php
									$sp     = (array) ( $st['palette'] ?? array() );
									$is_cur = ( ( $cfg['cart_style_preset'] ?? 'atelier_classic' ) === ( $st['cart_preset'] ?? '' ) );
									?>
									<button type="button"
										class="wsp-cart-style-pick"
										data-style-id="<?php echo esc_attr( $sid ); ?>"
										data-preset="<?php echo esc_attr( (string) ( $st['cart_preset'] ?? 'atelier_classic' ) ); ?>"
										data-primary="<?php echo esc_attr( (string) ( $sp['accent'] ?? '#1C1917' ) ); ?>"
										data-accent="<?php echo esc_attr( (string) ( $sp['secondary'] ?? '#B8965A' ) ); ?>"
										data-bg="<?php echo esc_attr( (string) ( $sp['surface'] ?? '#FAF8F4' ) ); ?>"
										data-card="<?php echo esc_attr( (string) ( $sp['card_bg'] ?? '#FFFFFF' ) ); ?>"
										data-text="<?php echo esc_attr( (string) ( $sp['text'] ?? '#1C1917' ) ); ?>"
										data-radius="<?php echo esc_attr( (string) ( $sp['radius'] ?? 16 ) ); ?>"
										style="text-align:start;cursor:pointer;padding:11px 12px;border-radius:11px;border:2px solid <?php echo $is_cur ? '#b8965a' : '#e2e8f0'; ?>;background:<?php echo ! empty( $sp['is_dark'] ) ? '#16161b' : '#ffffff'; ?>;color:<?php echo ! empty( $sp['is_dark'] ) ? '#f5f1e8' : '#1e293b'; ?>;transition:all .16s ease;">
										<div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:6px;">
											<span style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.78;"><?php echo esc_html( (string) ( $st['badge'] ?? '' ) ); ?></span>
											<span style="display:inline-flex;gap:3px;">
												<i style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( (string) ( $sp['accent'] ?? '' ) ); ?>;border:1px solid rgba(128,128,128,.3);"></i>
												<i style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( (string) ( $sp['secondary'] ?? '' ) ); ?>;border:1px solid rgba(128,128,128,.3);"></i>
												<i style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( (string) ( $sp['surface'] ?? '' ) ); ?>;border:1px solid rgba(128,128,128,.3);"></i>
											</span>
										</div>
										<div style="font-size:12.5px;font-weight:700;line-height:1.35;margin-bottom:4px;"><?php echo esc_html( (string) ( $st['title'] ?? $sid ) ); ?></div>
										<div style="font-size:11px;opacity:.76;line-height:1.35;"><?php echo esc_html( wp_trim_words( (string) ( $st['desc'] ?? '' ), 14 ) ); ?></div>
									</button>
								<?php endforeach; ?>
							</div>
						</div>
					<?php endif; ?>

					<div class="wsp-hub-form-grid" style="margin-top:16px;">
						<div class="wsp-hub-field">
							<label for="wsp_cart_preset"><?php esc_html_e( 'Default Cart Visual Preset', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_cart_preset" name="cart_style_preset">
								<option value="atelier_classic" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'atelier_classic' ); ?>><?php esc_html_e( 'Atelier Luxury (Default)', 'wsp-elementor-product' ); ?></option>
								<option value="aurora_glass" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'aurora_glass' ); ?>><?php esc_html_e( 'Aurora Frosted Glass (Modern Teal)', 'wsp-elementor-product' ); ?></option>
								<option value="minimal_pure" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'minimal_pure' ); ?>><?php esc_html_e( 'Minimal Pure White', 'wsp-elementor-product' ); ?></option>
								<option value="obsidian_vip" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'obsidian_vip' ); ?>><?php esc_html_e( 'Obsidian Dark Luxury', 'wsp-elementor-product' ); ?></option>
								<option value="warm_sand" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'warm_sand' ); ?>><?php esc_html_e( 'Warm Sand & Bronze', 'wsp-elementor-product' ); ?></option>
								<option value="grocery_market" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'grocery_market' ); ?>><?php esc_html_e( 'Fresh Market & Grocery', 'wsp-elementor-product' ); ?></option>
								<option value="bistro_warm" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'bistro_warm' ); ?>><?php esc_html_e( 'Bistro & Cafe Order', 'wsp-elementor-product' ); ?></option>
								<option value="perfume_noir" <?php selected( $cfg['cart_style_preset'] ?? 'atelier_classic', 'perfume_noir' ); ?>><?php esc_html_e( 'Perfume & Fragrance Atelier', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_cart_primary_col"><?php esc_html_e( 'Primary / Checkout Button Color (Optional)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_cart_primary_col" type="text" name="primary_color" value="<?php echo esc_attr( (string) ( $cfg['primary_color'] ?? '' ) ); ?>" placeholder="#111111" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_cart_accent_col"><?php esc_html_e( 'Gold / Accent Color (Optional)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_cart_accent_col" type="text" name="accent_color" value="<?php echo esc_attr( (string) ( $cfg['accent_color'] ?? '' ) ); ?>" placeholder="#b38e5d" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_cart_card_col"><?php esc_html_e( 'Cart Card Surface Background (Optional)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_cart_card_col" type="text" name="card_color" value="<?php echo esc_attr( (string) ( $cfg['card_color'] ?? '' ) ); ?>" placeholder="#ffffff" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_cart_radius"><?php esc_html_e( 'Card Border Radius (px)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_cart_radius" type="number" min="0" max="32" name="card_radius" value="<?php echo absint( $cfg['card_radius'] ?? 16 ); ?>" />
						</div>
						<script>
						(function(){
							var cartPal = <?php echo wp_json_encode( $cart_pals ); ?>;
							var btns = document.querySelectorAll('.wsp-cart-style-pick');
							var hid = document.getElementById('wsp_cart_page_style');
							var syncCb = document.getElementById('wsp_cart_auto_sync');
							var preSel = document.getElementById('wsp_cart_preset');
							function sv(id, v){ var el = document.getElementById(id); if(el && typeof v !== 'undefined' && v !== null) el.value = v; }
							btns.forEach(function(b){
								b.addEventListener('click', function(){
									btns.forEach(function(x){ x.style.borderColor = '#e2e8f0'; });
									b.style.borderColor = '#b8965a';
									sv('wsp_cart_page_style', b.getAttribute('data-style-id') || '');
									sv('wsp_cart_preset', b.getAttribute('data-preset') || 'atelier_classic');
									if(!syncCb || syncCb.checked){
										sv('wsp_cart_primary_col', b.getAttribute('data-primary') || '');
										sv('wsp_cart_accent_col', b.getAttribute('data-accent') || '');
										sv('wsp_cart_bg_col', b.getAttribute('data-bg') || '');
										sv('wsp_cart_card_col', b.getAttribute('data-card') || '');
										sv('wsp_cart_text_col', b.getAttribute('data-text') || '');
										sv('wsp_cart_radius', b.getAttribute('data-radius') || '16');
									}
								});
							});
							if(preSel){
								preSel.addEventListener('change', function(){
									sv('wsp_cart_page_style', '');
									var p = cartPal[this.value];
									if(p && (!syncCb || syncCb.checked)){
										sv('wsp_cart_primary_col', p.accent || '');
										sv('wsp_cart_accent_col', p.secondary || '');
										sv('wsp_cart_bg_col', p.surface || '');
										sv('wsp_cart_card_col', p.card_bg || p.surface || '');
										sv('wsp_cart_text_col', p.text || '');
										sv('wsp_cart_muted_col', p.muted || '');
										sv('wsp_cart_border_col', p.border || '');
										if(typeof p.radius !== 'undefined') sv('wsp_cart_radius', String(p.radius));
									}
								});
							}
						})();
						</script>
						<div class="wsp-hub-field">
							<label for="wsp_cart_lp_pos"><?php esc_html_e( 'Default Loyalty Bar Position', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_cart_lp_pos" name="loyalty_bar_position">
								<option value="top" <?php selected( $cfg['loyalty_bar_position'] ?? 'top', 'top' ); ?>><?php esc_html_e( 'Top of Cart (Full Width, Above Shipping Bar & Grid)', 'wsp-elementor-product' ); ?></option>
								<option value="inside_pane" <?php selected( $cfg['loyalty_bar_position'] ?? 'top', 'inside_pane' ); ?>><?php esc_html_e( 'Inside Cart Items Card (Under Heading)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_cart_thresh"><?php esc_html_e( 'Manual Free Shipping Threshold (0 = Auto from WC Zones)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_cart_thresh" type="number" min="0" step="1" name="free_threshold" value="<?php echo esc_attr( (string) ( $cfg['free_threshold'] ?? 0 ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_cart_cross"><?php esc_html_e( 'Visible Smart Pairing Slots / Carousel Pool', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_cart_cross" type="number" min="1" name="pairing_visible_count" value="<?php echo absint( $cfg['pairing_visible_count'] ?? ( $cfg['cross_limit'] ?? 10 ) ); ?>" />
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '2. Multistep Guided Cart & Pre-Checkout Confirmation Gate', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Enable the 4-step guided shopping bag experience (Bag -> Delivery & Gift -> Coupons & Loyalty -> Final Review & Confirmation) or keep single-page layout, with full dedicated multistep styling.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>

					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label for="wsp_cart_layout_mode"><?php esc_html_e( 'Cart Layout Mode', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_cart_layout_mode" name="cart_layout_mode" onchange="var p=document.getElementById('wsp-cart-flow-live');if(p){p.setAttribute('data-mode',this.value);p.querySelector('[data-flow-desc]').textContent=this.options[this.selectedIndex].getAttribute('data-desc')||'';}">
								<option value="single_page" data-desc="<?php esc_attr_e( '1-View Cohesive Cart: Items, unified rewards bar, gift wrap, shipping & checkout on one seamless page (Recommended)', 'wsp-elementor-product' ); ?>" <?php selected( $cfg['cart_layout_mode'] ?? 'single_page', 'single_page' ); ?>><?php esc_html_e( 'Instant 1-Page Boutique Cart (Recommended)', 'wsp-elementor-product' ); ?></option>
								<option value="fast_2step" data-desc="<?php esc_attr_e( '2 Fast Steps: (1) Bag, Coupons & Gift Wrap -> (2) Final Confirm & Checkout', 'wsp-elementor-product' ); ?>" <?php selected( $cfg['cart_layout_mode'] ?? 'single_page', 'fast_2step' ); ?>><?php esc_html_e( 'Fast 2-Step Express Cart', 'wsp-elementor-product' ); ?></option>
								<option value="multistep" data-desc="<?php esc_attr_e( 'Full Guided Multi-Step: Bag -> Delivery -> Rewards -> Confirm (Up to 4 Steps)', 'wsp-elementor-product' ); ?>" <?php selected( $cfg['cart_layout_mode'] ?? 'single_page', 'multistep' ); ?>><?php esc_html_e( 'Full Guided Multi-Step Cart (Up to 4 Steps)', 'wsp-elementor-product' ); ?></option>
							</select>
							<div id="wsp-cart-flow-live" class="wsp-hub-notice is-info" style="margin-top:8px;padding:8px 12px;font-size:12px;">
								<span data-flow-desc>
									<?php
									$cm = (string) ( $cfg['cart_layout_mode'] ?? 'single_page' );
									echo 'fast_2step' === $cm
										? esc_html__( '2 Fast Steps: (1) Bag, Coupons & Gift Wrap -> (2) Final Confirm & Checkout', 'wsp-elementor-product' )
										: ( 'multistep' === $cm
											? esc_html__( 'Full Guided Multi-Step: Bag -> Delivery -> Rewards -> Confirm (Up to 4 Steps)', 'wsp-elementor-product' )
											: esc_html__( '1-View Cohesive Cart: Items, unified rewards bar, gift wrap, shipping & checkout on one seamless page (Recommended)', 'wsp-elementor-product' ) );
									?>
								</span>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_stepper_style"><?php esc_html_e( 'Stepper Visual Style', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_stepper_style" name="stepper_style">
								<option value="floating_pills" <?php selected( $cfg['stepper_style'] ?? 'floating_pills', 'floating_pills' ); ?>><?php esc_html_e( 'Floating Glass Pills', 'wsp-elementor-product' ); ?></option>
								<option value="timeline_line" <?php selected( $cfg['stepper_style'] ?? 'floating_pills', 'timeline_line' ); ?>><?php esc_html_e( 'Connected Timeline Track', 'wsp-elementor-product' ); ?></option>
								<option value="compact_cards" <?php selected( $cfg['stepper_style'] ?? 'floating_pills', 'compact_cards' ); ?>><?php esc_html_e( 'Compact Stepper Cards', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_step_nav_mode"><?php esc_html_e( 'Step Navigation Mode', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_step_nav_mode" name="step_navigation_mode">
								<option value="free_jump" <?php selected( $cfg['step_navigation_mode'] ?? 'free_jump', 'free_jump' ); ?>><?php esc_html_e( 'Free Clickable Steps', 'wsp-elementor-product' ); ?></option>
								<option value="guided_locked" <?php selected( $cfg['step_navigation_mode'] ?? 'free_jump', 'guided_locked' ); ?>><?php esc_html_e( 'Sequential Guided Lock', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
					</div>

					<div class="wsp-lp-toggles-grid" style="margin-top:14px;">
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Step Progress Percentage Bar', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Displays live "Step X of Y" and completion percentage below stepper.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_step_progress_pct" value="1" <?php checked( 'yes' === ( $cfg['show_step_progress_pct'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Step 2: Delivery, Gift Studio & Notes', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Dedicated step for shipping rate, gift wrap & order notes.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="enable_step_delivery" value="1" <?php checked( 'yes' === ( $cfg['enable_step_delivery'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Step 3: Coupons, Rewards & Savings', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Dedicated step for promo codes, 1-click coupons & loyalty rewards.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="enable_step_rewards" value="1" <?php checked( 'yes' === ( $cfg['enable_step_rewards'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( '1-Click Quick Note Suggestion Chips', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Quick pills (Leave at reception, Call before delivery, Gift note).', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_quick_note_chips" value="1" <?php checked( 'yes' === ( $cfg['show_quick_note_chips'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row" style="background:#f0fdf4;border-color:#86efac;">
							<span><strong><?php esc_html_e( 'Mandatory Final Confirmation Checkbox Before Checkout', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Requires shoppers to explicitly verify & check the final review box before paying.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="require_final_confirm" value="1" <?php checked( 'yes' === ( $cfg['require_final_confirm'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Auto-Scroll Smoothly Between Steps', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Scrolls gracefully to the top of the stepper on Next/Back transitions.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="auto_scroll_step" value="1" <?php checked( 'yes' === ( $cfg['auto_scroll_step'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>

					<div class="wsp-hub-form-grid" style="margin-top:14px;">
						<div class="wsp-hub-field">
							<label for="wsp_step_bg"><?php esc_html_e( 'Stepper Bar Background', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_step_bg" type="text" name="stepper_bg_color" value="<?php echo esc_attr( (string) ( $cfg['stepper_bg_color'] ?? '' ) ); ?>" placeholder="#ffffff" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_step_act_bg"><?php esc_html_e( 'Active Step Accent Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_step_act_bg" type="text" name="stepper_active_bg" value="<?php echo esc_attr( (string) ( $cfg['stepper_active_bg'] ?? '' ) ); ?>" placeholder="#0f766e" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_step_act_txt"><?php esc_html_e( 'Active Step Text Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_step_act_txt" type="text" name="stepper_active_text" value="<?php echo esc_attr( (string) ( $cfg['stepper_active_text'] ?? '' ) ); ?>" placeholder="#ffffff" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_step_done_col"><?php esc_html_e( 'Completed Step Check Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_step_done_col" type="text" name="stepper_done_color" value="<?php echo esc_attr( (string) ( $cfg['stepper_done_color'] ?? '' ) ); ?>" placeholder="#059669" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_step_line_col"><?php esc_html_e( 'Connector Track Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_step_line_col" type="text" name="stepper_line_color" value="<?php echo esc_attr( (string) ( $cfg['stepper_line_color'] ?? '' ) ); ?>" placeholder="#e2e8f0" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_confirm_bg"><?php esc_html_e( 'Final Confirm Box Background', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_confirm_bg" type="text" name="confirm_box_bg" value="<?php echo esc_attr( (string) ( $cfg['confirm_box_bg'] ?? '' ) ); ?>" placeholder="#f0fdf4" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_confirm_brd"><?php esc_html_e( 'Final Confirm Box Border', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_confirm_brd" type="text" name="confirm_box_border" value="<?php echo esc_attr( (string) ( $cfg['confirm_box_border'] ?? '' ) ); ?>" placeholder="#86efac" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_step_rad"><?php esc_html_e( 'Stepper Pill Radius (px)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_step_rad" type="number" min="0" max="50" name="stepper_radius" value="<?php echo absint( $cfg['stepper_radius'] ?? 14 ); ?>" />
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '3. Ultra-Minimalist Carousel & Product Quick-View Popup', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Configure horizontal swipe carousel presentation, responsive column counts, ultra-minimalist card density, and the high-information Quick-View popup modal.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>

					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label for="wsp_pairing_layout"><?php esc_html_e( 'Smart Pairings Display Layout', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_pairing_layout" name="pairing_layout">
								<option value="carousel" <?php selected( $cfg['pairing_layout'] ?? 'carousel', 'carousel' ); ?>><?php esc_html_e( 'Minimalist Horizontal Carousel (Recommended)', 'wsp-elementor-product' ); ?></option>
								<option value="grid" <?php selected( $cfg['pairing_layout'] ?? 'carousel', 'grid' ); ?>><?php esc_html_e( 'Clean Responsive Grid', 'wsp-elementor-product' ); ?></option>
								<option value="compact_list" <?php selected( $cfg['pairing_layout'] ?? 'carousel', 'compact_list' ); ?>><?php esc_html_e( 'Compact Vertical List', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_pairing_density"><?php esc_html_e( 'Card Visual Density', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_pairing_density" name="pairing_card_density">
								<option value="ultra_minimal" <?php selected( $cfg['pairing_card_density'] ?? 'ultra_minimal', 'ultra_minimal' ); ?>><?php esc_html_e( 'Ultra-Minimalist (Pure Image, Title, Price & Pill CTA)', 'wsp-elementor-product' ); ?></option>
								<option value="balanced" <?php selected( $cfg['pairing_card_density'] ?? 'ultra_minimal', 'balanced' ); ?>><?php esc_html_e( 'Balanced (Adds Reason Badge, Points & Variant Dropdown)', 'wsp-elementor-product' ); ?></option>
								<option value="detailed" <?php selected( $cfg['pairing_card_density'] ?? 'ultra_minimal', 'detailed' ); ?>><?php esc_html_e( 'Detailed (Adds Ratings, Subtitle & Full Meta)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_pairing_ratio"><?php esc_html_e( 'Carousel Image Aspect Ratio', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_pairing_ratio" name="pairing_img_ratio">
								<option value="1/1" <?php selected( $cfg['pairing_img_ratio'] ?? '1/1', '1/1' ); ?>>1:1 (Square Luxury)</option>
								<option value="4/5" <?php selected( $cfg['pairing_img_ratio'] ?? '1/1', '4/5' ); ?>>4:5 (Editorial Portrait)</option>
								<option value="3/4" <?php selected( $cfg['pairing_img_ratio'] ?? '1/1', '3/4' ); ?>>3:4 (Tall Lookbook)</option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sp_cols_d"><?php esc_html_e( 'Columns (Desktop)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sp_cols_d" type="number" min="1" max="8" name="pairing_cols_desktop" value="<?php echo absint( $cfg['pairing_cols_desktop'] ?? 4 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sp_cols_t"><?php esc_html_e( 'Columns (Tablet)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sp_cols_t" type="number" min="1" max="6" name="pairing_cols_tablet" value="<?php echo absint( $cfg['pairing_cols_tablet'] ?? 3 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sp_cols_m"><?php esc_html_e( 'Columns (Mobile)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sp_cols_m" type="number" min="1" max="4" name="pairing_cols_mobile" value="<?php echo absint( $cfg['pairing_cols_mobile'] ?? 2 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sp_speed"><?php esc_html_e( 'Carousel Autoplay Speed (ms)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sp_speed" type="number" min="1500" max="15000" step="250" name="pairing_autoplay_speed" value="<?php echo absint( $cfg['pairing_autoplay_speed'] ?? 4500 ); ?>" />
						</div>
					</div>

					<div class="wsp-lp-toggles-grid" style="margin-top:14px;">
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Carousel Prev / Next Arrows', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Show sleek circular left/right carousel buttons (RTL aware).', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="pairing_arrows" value="1" <?php checked( 'yes' === ( $cfg['pairing_arrows'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Carousel Pagination Dots', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Minimalist progress dots below carousel.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="pairing_dots" value="1" <?php checked( 'yes' === ( $cfg['pairing_dots'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Carousel Smooth Autoplay', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Gently advances carousel; pauses on hover or Quick-View open.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="pairing_autoplay" value="1" <?php checked( 'yes' === ( $cfg['pairing_autoplay'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Hover Second Gallery Image Swap', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Crossfades to the product’s 2nd gallery image on hover.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="pairing_hover_second_img" value="1" <?php checked( 'yes' === ( $cfg['pairing_hover_second_img'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row" style="background:#f8fafc;border-color:#cbd5e1;">
							<span><strong><?php esc_html_e( 'Enable Rich Product Quick-View Popup Modal', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Opens an instant luxury popup with gallery, specs, reviews, stock & variants.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="enable_quick_view" value="1" <?php checked( 'yes' === ( $cfg['enable_quick_view'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Quick-View: Image Gallery & Thumbnails', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Displays interactive gallery thumbnails + variation image switching.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="qv_show_gallery" value="1" <?php checked( 'yes' === ( $cfg['qv_show_gallery'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Quick-View: Rating & Reviews Count', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Shows star rating and total review count inside popup.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="qv_show_rating" value="1" <?php checked( 'yes' === ( $cfg['qv_show_rating'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Quick-View: Product SKU', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Displays SKU reference code in popup header.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="qv_show_sku" value="1" <?php checked( 'yes' === ( $cfg['qv_show_sku'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Quick-View: Live Stock Badge', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Shows real-time availability / remaining stock badge.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="qv_show_stock" value="1" <?php checked( 'yes' === ( $cfg['qv_show_stock'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Quick-View: Description Excerpt', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Displays short/full description inside popup.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="qv_show_short_desc" value="1" <?php checked( 'yes' === ( $cfg['qv_show_short_desc'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Quick-View: Technical Specifications Table', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Renders product attributes, dimensions & weight table.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="qv_show_specs" value="1" <?php checked( 'yes' === ( $cfg['qv_show_specs'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Quick-View: "View Full Product" Link', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Provides direct link to full single product page.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="qv_show_full_link" value="1" <?php checked( 'yes' === ( $cfg['qv_show_full_link'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '4. Advanced Cart Capabilities, Delivery & Payments', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Full feature parity with Elementor: Share Bag, Save for Later drawer, inline variant switching, line savings, delivery window, shipping estimator, payment icons & trust badges.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>

					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Shareable Cart Bag URL Button', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Generates a 1-click copyable link to restore this cart elsewhere.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_share_bag" value="1" <?php checked( 'yes' === ( $cfg['show_share_bag'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Save for Later Drawer', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Lets shoppers bookmark cart items and move them back anytime.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_save_for_later" value="1" <?php checked( 'yes' === ( $cfg['show_save_for_later'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Cart Item: Quick-View Button & Click', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Clicking cart item image/title/eye opens its full Quick-View modal.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_item_quick_view" value="1" <?php checked( 'yes' === ( $cfg['show_item_quick_view'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Cart Item: Inline Variant Switcher', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Allows switching size/color directly on variable items in the bag.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_item_variant_switch" value="1" <?php checked( 'yes' === ( $cfg['show_item_variant_switch'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Cart Item: Line Sale Savings Pill', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Shows exact discount amount saved on sale line items.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_line_savings" value="1" <?php checked( 'yes' === ( $cfg['show_line_savings'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Cart Item: Loyalty Earn Points Pill', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Displays points earned per cart line item.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_item_loyalty_pts" value="1" <?php checked( 'yes' === ( $cfg['show_item_loyalty_pts'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Estimated Delivery Date Pill', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Shows live formatted delivery window in summary card.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_est_delivery" value="1" <?php checked( 'yes' === ( $cfg['show_est_delivery'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Collapsible Shipping Calculator', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Instant country & postal-code shipping rate estimator.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_shipping_estimator" value="1" <?php checked( 'yes' === ( $cfg['show_shipping_estimator'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Accepted Payment Method Badges', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Minimal payment & SSL pills beneath Checkout CTA.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_payment_icons" value="1" <?php checked( 'yes' === ( $cfg['show_payment_icons'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>

					<div class="wsp-hub-form-grid" style="margin-top:14px;">
						<div class="wsp-hub-field">
							<label for="wsp_est_min"><?php esc_html_e( 'Min Delivery Days', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_est_min" type="number" min="0" max="60" name="est_delivery_min" value="<?php echo absint( $cfg['est_delivery_min'] ?? 2 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_est_max"><?php esc_html_e( 'Max Delivery Days', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_est_max" type="number" min="0" max="90" name="est_delivery_max" value="<?php echo absint( $cfg['est_delivery_max'] ?? 4 ); ?>" />
						</div>
						<div class="wsp-hub-field" style="grid-column:span 2;">
							<label><?php esc_html_e( 'Enabled Trust Signals', 'wsp-elementor-product' ); ?></label>
							<div style="display:flex;flex-wrap:wrap;gap:12px;padding-top:4px;">
								<?php
								$cur_badges = is_array( $cfg['badges'] ?? null ) ? $cfg['badges'] : array( '1', '2', '3', '4' );
								$b_labels   = array( '1' => __( 'Authenticity', 'wsp-elementor-product' ), '2' => __( 'Insured Shipping', 'wsp-elementor-product' ), '3' => __( 'Easy Returns', 'wsp-elementor-product' ), '4' => __( 'Secure SSL', 'wsp-elementor-product' ) );
								foreach ( $b_labels as $bk => $bl ) :
									?>
									<label style="display:inline-flex;align-items:center;gap:5px;font-weight:500;">
										<input type="checkbox" name="badges[]" value="<?php echo esc_attr( $bk ); ?>" <?php checked( in_array( $bk, $cur_badges, true ) ); ?> />
										<span><?php echo esc_html( $bl ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
						<div class="wsp-hub-field" style="grid-column:1 / -1;">
							<label><?php esc_html_e( 'Accepted Payment Method Pills', 'wsp-elementor-product' ); ?></label>
							<div style="display:flex;flex-wrap:wrap;gap:12px;padding-top:4px;">
								<?php
								$cur_pay = is_array( $cfg['payment_methods'] ?? null ) ? $cfg['payment_methods'] : array( 'visa', 'mastercard', 'applepay', 'paypal', 'ssl' );
								$p_list  = array( 'visa' => 'VISA', 'mastercard' => 'Mastercard', 'applepay' => 'Apple Pay', 'paypal' => 'PayPal', 'amex' => 'AMEX', 'klarna' => 'Klarna', 'sepa' => 'SEPA', 'shetab' => 'Shetab', 'cod' => 'Cash on Delivery', 'ssl' => '256-Bit SSL' );
								foreach ( $p_list as $pk => $pl ) :
									?>
									<label style="display:inline-flex;align-items:center;gap:5px;font-weight:500;">
										<input type="checkbox" name="payment_methods[]" value="<?php echo esc_attr( $pk ); ?>" <?php checked( in_array( $pk, $cur_pay, true ) ); ?> />
										<span><?php echo esc_html( $pl ); ?></span>
									</label>
								<?php endforeach; ?>
							</div>
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '5. Extended Colors, Spacing & Custom Multilingual Texts', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Fine-tune every surface color, spacing, button height, and optional DE / FR / FA / EN wording overrides identically to Elementor.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>

					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label for="wsp_bg_col"><?php esc_html_e( 'Outer Container Background', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_bg_col" type="text" name="bg_color" value="<?php echo esc_attr( (string) ( $cfg['bg_color'] ?? '' ) ); ?>" placeholder="transparent" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_txt_col"><?php esc_html_e( 'Main Text Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_txt_col" type="text" name="text_color" value="<?php echo esc_attr( (string) ( $cfg['text_color'] ?? '' ) ); ?>" placeholder="#121212" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_mut_col"><?php esc_html_e( 'Muted Text Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_mut_col" type="text" name="muted_color" value="<?php echo esc_attr( (string) ( $cfg['muted_color'] ?? '' ) ); ?>" placeholder="#71717a" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_brd_col"><?php esc_html_e( 'Border / Hairline Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_brd_col" type="text" name="border_color" value="<?php echo esc_attr( (string) ( $cfg['border_color'] ?? '' ) ); ?>" placeholder="#ebebeb" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sp_bg"><?php esc_html_e( 'Carousel Container Background', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sp_bg" type="text" name="sp_bg_color" value="<?php echo esc_attr( (string) ( $cfg['sp_bg_color'] ?? '' ) ); ?>" placeholder="#ffffff" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_qv_bg"><?php esc_html_e( 'Quick-View Modal Background', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_qv_bg" type="text" name="qv_bg_color" value="<?php echo esc_attr( (string) ( $cfg['qv_bg_color'] ?? '' ) ); ?>" placeholder="#ffffff" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_saved_bg"><?php esc_html_e( 'Saved-for-Later Background', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_saved_bg" type="text" name="saved_bg_color" value="<?php echo esc_attr( (string) ( $cfg['saved_bg_color'] ?? '' ) ); ?>" placeholder="#ffffff" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_item_gap"><?php esc_html_e( 'Cart Item Spacing (px)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_item_gap" type="number" min="4" max="40" name="item_spacing" value="<?php echo absint( $cfg['item_spacing'] ?? 14 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_btn_h"><?php esc_html_e( 'Checkout Button Min Height (px)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_btn_h" type="number" min="36" max="68" name="btn_height" value="<?php echo absint( $cfg['btn_height'] ?? 50 ); ?>" />
						</div>
					</div>

					<?php
					$ct_vals = is_array( $cfg['custom_texts'] ?? null ) ? $cfg['custom_texts'] : array();
					$ov_defs = self::override_keys();
					?>
					<div style="margin-top:18px;padding-top:16px;border-top:1px solid #e5e7eb;">
						<h3 style="margin:0 0 10px;font-size:15px;"><?php esc_html_e( 'Custom Text Overrides (Optional — Leave Blank for Auto Multilingual Defaults)', 'wsp-elementor-product' ); ?></h3>
						<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;">
							<?php foreach ( self::supported_langs() as $lk ) : ?>
								<div style="background:#f8fafc;padding:12px;border-radius:10px;border:1px solid #e2e8f0;">
									<strong style="display:block;margin-bottom:8px;font-size:13px;text-transform:uppercase;"><?php echo esc_html( strtoupper( $lk ) ); ?></strong>
									<?php foreach ( $ov_defs as $ok => $olabel ) : ?>
										<div style="margin-bottom:8px;">
											<label style="display:block;font-size:11.5px;color:#475569;margin-bottom:3px;"><?php echo esc_html( $olabel ); ?></label>
											<input type="text" style="width:100%;" name="custom_texts[<?php echo esc_attr( $lk ); ?>][<?php echo esc_attr( $ok ); ?>]" value="<?php echo esc_attr( (string) ( $ct_vals[ $lk ][ $ok ] ?? '' ) ); ?>" />
										</div>
									<?php endforeach; ?>
								</div>
							<?php endforeach; ?>
						</div>
					</div>
				</section>

				<?php
				$wc_cats = get_terms(
					array(
						'taxonomy'   => 'product_cat',
						'hide_empty' => false,
					)
				);
				$wc_cats       = is_array( $wc_cats ) ? $wc_cats : array();
				$pairing_rules = is_array( $cfg['pairing_rules'] ?? null ) ? $cfg['pairing_rules'] : array();
				$milestones    = is_array( $cfg['milestones'] ?? null ) ? $cfg['milestones'] : array();
				?>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '6. Smart Auto-Replenishing Pairings Rules & Reward Milestones', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Automatically analyzes cart items (Cross-Sells, Co-Purchases, Collection/Attributes, Complementary Categories & Reward Gaps) to surface matching products with instant 1-click add and zero-limit next-item replacement.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>

					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Filter Tabs (All / Complete Set / Unlock Reward / Best Sellers)', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Lets shoppers filter smart pairings without leaving the cart.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_pairing_tabs" value="1" <?php checked( 'yes' === ( $cfg['show_pairing_tabs'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( '1-Click Variant Selection on Variable Products', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Displays a compact size/color picker directly inside smart pairing cards.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="pairing_allow_variable" value="1" <?php checked( 'yes' === ( $cfg['pairing_allow_variable'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Summary Order Booster (Above Checkout CTA)', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Highlights the exact matching item that unlocks free shipping or the next reward.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_summary_booster" value="1" <?php checked( 'yes' === ( $cfg['show_summary_booster'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Multi-Tier Milestones, Auto Discounts & Free Gifts', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Turns the shipping bar into a multi-reward goal tracker with automatic cart discounts/gifts.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="enable_milestones" value="1" <?php checked( 'yes' === ( $cfg['enable_milestones'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( '1-Click Available Store Coupons Strip', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Shows eligible public coupons as clickable chips under the promo code box.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_available_coupons" value="1" <?php checked( 'yes' === ( $cfg['show_available_coupons'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Cart-Level Luxury Gift Packaging & Card Drawer', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Lets shoppers add Gift Studio boxes, greeting cards & a message to their whole order.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_cart_gift_wrap" value="1" <?php checked( 'yes' === ( $cfg['show_cart_gift_wrap'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Total Order Savings Pill', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Summarizes total savings from sales, coupons & unlocked milestone discounts.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_savings_banner" value="1" <?php checked( 'yes' === ( $cfg['show_savings_banner'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Order / Delivery Note Field', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Saves special order instructions into WooCommerce session and pre-fills Checkout.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_order_note" value="1" <?php checked( 'yes' === ( $cfg['show_order_note'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Low-Stock Scarcity Badge on Cart Items', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Shows "Only X left in stock" when item inventory drops below threshold.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_low_stock_badge" value="1" <?php checked( 'yes' === ( $cfg['show_low_stock_badge'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Subtle Cart Reservation Countdown Bar', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Displays a clean persistent timer above cart items to gently encourage checkout.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_reservation_bar" value="1" <?php checked( 'yes' === ( $cfg['show_reservation_bar'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>

					<div class="wsp-hub-form-grid" style="margin-top:16px;">
						<div class="wsp-hub-field">
							<label for="wsp_pairing_mode"><?php esc_html_e( 'Smart Pairing Scoring Strategy', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_pairing_mode" name="pairing_mode">
								<option value="smart_auto" <?php selected( $cfg['pairing_mode'] ?? 'smart_auto', 'smart_auto' ); ?>><?php esc_html_e( 'Smart 7-Layer AI Pairing (Cross-Sells + Co-Purchase + Collection + Gap)', 'wsp-elementor-product' ); ?></option>
								<option value="custom_rules_first" <?php selected( $cfg['pairing_mode'] ?? 'smart_auto', 'custom_rules_first' ); ?>><?php esc_html_e( 'Custom Rules Priority First', 'wsp-elementor-product' ); ?></option>
								<option value="cross_sell_only" <?php selected( $cfg['pairing_mode'] ?? 'smart_auto', 'cross_sell_only' ); ?>><?php esc_html_e( 'WooCommerce Cross-Sells Only', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_pairing_place"><?php esc_html_e( 'Smart Pairings Placement', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_pairing_place" name="pairing_placement">
								<option value="below_items" <?php selected( $cfg['pairing_placement'] ?? 'below_items', 'below_items' ); ?>><?php esc_html_e( 'Minimal Strip Below Cart Items + Summary Gap Booster (Recommended)', 'wsp-elementor-product' ); ?></option>
								<option value="inside_summary" <?php selected( $cfg['pairing_placement'] ?? 'below_items', 'inside_summary' ); ?>><?php esc_html_e( 'Compact List Inside Order Summary Card', 'wsp-elementor-product' ); ?></option>
								<option value="both" <?php selected( $cfg['pairing_placement'] ?? 'below_items', 'both' ); ?>><?php esc_html_e( 'Both Positions (Items Strip + Compact Summary)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_pairing_pool"><?php esc_html_e( 'Replenishment Queue Pool Limit (0 = Unlimited Store Catalog)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_pairing_pool" type="number" min="0" name="pairing_pool_limit" value="<?php echo absint( $cfg['pairing_pool_limit'] ?? 0 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_low_stock_t"><?php esc_html_e( 'Low-Stock Alert Threshold (Units)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_low_stock_t" type="number" min="1" name="low_stock_threshold" value="<?php echo absint( $cfg['low_stock_threshold'] ?? 5 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_res_mins"><?php esc_html_e( 'Reservation Timer Duration (Minutes)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_res_mins" type="number" min="1" name="reservation_minutes" value="<?php echo absint( $cfg['reservation_minutes'] ?? 15 ); ?>" />
						</div>
					</div>

					<div style="margin-top:22px;padding-top:18px;border-top:1px solid #e5e7eb;">
						<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap;">
							<div>
								<h3 style="margin:0;font-size:15px;"><?php esc_html_e( 'Custom Smart Pairing Rules (Unlimited)', 'wsp-elementor-product' ); ?></h3>
								<p style="margin:3px 0 0;font-size:12.5px;color:#64748b;"><?php esc_html_e( 'Optional rules to boost specific complementary categories or product IDs whenever a matching source item is in the cart.', 'wsp-elementor-product' ); ?></p>
							</div>
							<button type="button" class="button button-secondary" id="wsp-add-pairing-rule">+ <?php esc_html_e( 'Add Pairing Rule', 'wsp-elementor-product' ); ?></button>
						</div>
						<div id="wsp-pairing-rules-list" style="display:flex;flex-direction:column;gap:8px;">
							<?php foreach ( $pairing_rules as $pr ) : ?>
								<div class="wsp-cart-rule-row" style="display:grid;grid-template-columns:1fr 110px 1fr 110px 1fr 80px auto;gap:8px;align-items:center;background:#f8fafc;padding:10px;border-radius:8px;border:1px solid #e2e8f0;">
									<select name="wsp_pr_src_cat[]">
										<option value="0"><?php esc_html_e( 'Any Source Category', 'wsp-elementor-product' ); ?></option>
										<?php foreach ( $wc_cats as $cat ) : ?>
											<option value="<?php echo absint( $cat->term_id ); ?>" <?php selected( (int) ( $pr['source_cat'] ?? 0 ), (int) $cat->term_id ); ?>><?php echo esc_html( $cat->name ); ?></option>
										<?php endforeach; ?>
									</select>
									<input type="number" min="0" name="wsp_pr_src_prod[]" value="<?php echo absint( $pr['source_product'] ?? 0 ); ?>" placeholder="<?php esc_attr_e( 'Or Src ID', 'wsp-elementor-product' ); ?>" />
									<select name="wsp_pr_tgt_cat[]">
										<option value="0"><?php esc_html_e( 'Any Target Category', 'wsp-elementor-product' ); ?></option>
										<?php foreach ( $wc_cats as $cat ) : ?>
											<option value="<?php echo absint( $cat->term_id ); ?>" <?php selected( (int) ( $pr['target_cat'] ?? 0 ), (int) $cat->term_id ); ?>><?php echo esc_html( $cat->name ); ?></option>
										<?php endforeach; ?>
									</select>
									<input type="number" min="0" name="wsp_pr_tgt_prod[]" value="<?php echo absint( $pr['target_product'] ?? 0 ); ?>" placeholder="<?php esc_attr_e( 'Or Tgt ID', 'wsp-elementor-product' ); ?>" />
									<input type="text" name="wsp_pr_badge[]" value="<?php echo esc_attr( (string) ( $pr['badge'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Custom badge label...', 'wsp-elementor-product' ); ?>" />
									<input type="number" min="20" max="300" name="wsp_pr_boost[]" value="<?php echo absint( $pr['boost'] ?? 125 ); ?>" title="<?php esc_attr_e( 'Score Boost', 'wsp-elementor-product' ); ?>" />
									<button type="button" class="button wsp-remove-row" style="color:#b91c1c;">&times;</button>
								</div>
							<?php endforeach; ?>
						</div>
					</div>

					<div style="margin-top:22px;padding-top:18px;border-top:1px solid #e5e7eb;">
						<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap;">
							<div>
								<h3 style="margin:0;font-size:15px;"><?php esc_html_e( 'Multi-Tier Cart Reward Milestones (Unlimited)', 'wsp-elementor-product' ); ?></h3>
								<p style="margin:3px 0 0;font-size:12.5px;color:#64748b;"><?php esc_html_e( 'Reward higher cart values automatically with Free Shipping, Percentage/Fixed Discounts, or Complimentary Gift products.', 'wsp-elementor-product' ); ?></p>
							</div>
							<button type="button" class="button button-secondary" id="wsp-add-milestone">+ <?php esc_html_e( 'Add Reward Milestone', 'wsp-elementor-product' ); ?></button>
						</div>
						<div id="wsp-milestones-list" style="display:flex;flex-direction:column;gap:8px;">
							<?php foreach ( $milestones as $ms ) : ?>
								<div class="wsp-cart-ms-row" style="display:grid;grid-template-columns:120px 190px 110px 120px 1fr auto;gap:8px;align-items:center;background:#f8fafc;padding:10px;border-radius:8px;border:1px solid #e2e8f0;">
									<input type="number" min="1" step="0.01" name="wsp_ms_amount[]" value="<?php echo esc_attr( (string) ( $ms['amount'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Min Subtotal', 'wsp-elementor-product' ); ?>" />
									<select name="wsp_ms_type[]">
										<option value="free_shipping" <?php selected( $ms['type'] ?? '', 'free_shipping' ); ?>><?php esc_html_e( 'Free Shipping', 'wsp-elementor-product' ); ?></option>
										<option value="discount_percent" <?php selected( $ms['type'] ?? '', 'discount_percent' ); ?>><?php esc_html_e( 'Auto % Discount', 'wsp-elementor-product' ); ?></option>
										<option value="discount_fixed" <?php selected( $ms['type'] ?? '', 'discount_fixed' ); ?>><?php esc_html_e( 'Auto Fixed Discount', 'wsp-elementor-product' ); ?></option>
										<option value="free_gift" <?php selected( $ms['type'] ?? '', 'free_gift' ); ?>><?php esc_html_e( 'Auto Free Gift Product', 'wsp-elementor-product' ); ?></option>
										<option value="badge_only" <?php selected( $ms['type'] ?? '', 'badge_only' ); ?>><?php esc_html_e( 'VIP Goal Label Only', 'wsp-elementor-product' ); ?></option>
									</select>
									<input type="number" min="0" step="0.1" name="wsp_ms_value[]" value="<?php echo esc_attr( (string) ( $ms['value'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Discount Val', 'wsp-elementor-product' ); ?>" />
									<input type="number" min="0" name="wsp_ms_gift[]" value="<?php echo absint( $ms['gift_product_id'] ?? 0 ); ?>" placeholder="<?php esc_attr_e( 'Gift Prod ID', 'wsp-elementor-product' ); ?>" />
									<input type="text" name="wsp_ms_label[]" value="<?php echo esc_attr( (string) ( $ms['label'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Reward label (e.g. 10% VIP Off)', 'wsp-elementor-product' ); ?>" />
									<button type="button" class="button wsp-remove-row" style="color:#b91c1c;">&times;</button>
								</div>
							<?php endforeach; ?>
						</div>
					</div>

					<template id="wsp-tpl-pairing-rule">
						<div class="wsp-cart-rule-row" style="display:grid;grid-template-columns:1fr 110px 1fr 110px 1fr 80px auto;gap:8px;align-items:center;background:#f8fafc;padding:10px;border-radius:8px;border:1px solid #e2e8f0;">
							<select name="wsp_pr_src_cat[]">
								<option value="0"><?php esc_html_e( 'Any Source Category', 'wsp-elementor-product' ); ?></option>
								<?php foreach ( $wc_cats as $cat ) : ?>
									<option value="<?php echo absint( $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="number" min="0" name="wsp_pr_src_prod[]" value="0" placeholder="<?php esc_attr_e( 'Or Src ID', 'wsp-elementor-product' ); ?>" />
							<select name="wsp_pr_tgt_cat[]">
								<option value="0"><?php esc_html_e( 'Any Target Category', 'wsp-elementor-product' ); ?></option>
								<?php foreach ( $wc_cats as $cat ) : ?>
									<option value="<?php echo absint( $cat->term_id ); ?>"><?php echo esc_html( $cat->name ); ?></option>
								<?php endforeach; ?>
							</select>
							<input type="number" min="0" name="wsp_pr_tgt_prod[]" value="0" placeholder="<?php esc_attr_e( 'Or Tgt ID', 'wsp-elementor-product' ); ?>" />
							<input type="text" name="wsp_pr_badge[]" value="" placeholder="<?php esc_attr_e( 'Custom badge label...', 'wsp-elementor-product' ); ?>" />
							<input type="number" min="20" max="300" name="wsp_pr_boost[]" value="125" title="<?php esc_attr_e( 'Score Boost', 'wsp-elementor-product' ); ?>" />
							<button type="button" class="button wsp-remove-row" style="color:#b91c1c;">&times;</button>
						</div>
					</template>

					<template id="wsp-tpl-milestone">
						<div class="wsp-cart-ms-row" style="display:grid;grid-template-columns:120px 190px 110px 120px 1fr auto;gap:8px;align-items:center;background:#f8fafc;padding:10px;border-radius:8px;border:1px solid #e2e8f0;">
							<input type="number" min="1" step="0.01" name="wsp_ms_amount[]" value="150" placeholder="<?php esc_attr_e( 'Min Subtotal', 'wsp-elementor-product' ); ?>" />
							<select name="wsp_ms_type[]">
								<option value="free_shipping"><?php esc_html_e( 'Free Shipping', 'wsp-elementor-product' ); ?></option>
								<option value="discount_percent" selected><?php esc_html_e( 'Auto % Discount', 'wsp-elementor-product' ); ?></option>
								<option value="discount_fixed"><?php esc_html_e( 'Auto Fixed Discount', 'wsp-elementor-product' ); ?></option>
								<option value="free_gift"><?php esc_html_e( 'Auto Free Gift Product', 'wsp-elementor-product' ); ?></option>
								<option value="badge_only"><?php esc_html_e( 'VIP Goal Label Only', 'wsp-elementor-product' ); ?></option>
							</select>
							<input type="number" min="0" step="0.1" name="wsp_ms_value[]" value="10" placeholder="<?php esc_attr_e( 'Discount Val', 'wsp-elementor-product' ); ?>" />
							<input type="number" min="0" name="wsp_ms_gift[]" value="0" placeholder="<?php esc_attr_e( 'Gift Prod ID', 'wsp-elementor-product' ); ?>" />
							<input type="text" name="wsp_ms_label[]" value="" placeholder="<?php esc_attr_e( 'Reward label (e.g. 10% VIP Off)', 'wsp-elementor-product' ); ?>" />
							<button type="button" class="button wsp-remove-row" style="color:#b91c1c;">&times;</button>
						</div>
					</template>

					<div class="wsp-hub-save-bar">
						<button type="submit" class="button button-primary button-hero">
							<?php esc_html_e( 'Save Cart Widget & Sync Loyalty Settings', 'wsp-elementor-product' ); ?>
						</button>
					</div>
				</section>
			</form>
			<script>
			(function(){
				function bindAdd(btnId, tplId, listId){
					var btn = document.getElementById(btnId), tpl = document.getElementById(tplId), list = document.getElementById(listId);
					if(!btn || !tpl || !list) return;
					btn.addEventListener('click', function(){
						list.appendChild(tpl.content.cloneNode(true));
					});
				}
				bindAdd('wsp-add-pairing-rule', 'wsp-tpl-pairing-rule', 'wsp-pairing-rules-list');
				bindAdd('wsp-add-milestone', 'wsp-tpl-milestone', 'wsp-milestones-list');
				document.addEventListener('click', function(e){
					if(e.target && e.target.classList.contains('wsp-remove-row')){
						var row = e.target.closest('.wsp-cart-rule-row, .wsp-cart-ms-row');
						if(row) row.remove();
					}
				});
			})();
			</script>

			<?php
			$tm_cfg_cart      = class_exists( __NAMESPACE__ . '\\Template_Manager' ) ? Template_Manager::get_config() : array();
			$cart_takeover_on = ! empty( $tm_cfg_cart['cart']['mode'] ) && 'off' !== (string) $tm_cfg_cart['cart']['mode'];
			$wm_cart_active   = class_exists( __NAMESPACE__ . '\\Template_Manager' ) && Template_Manager::has_active_woodmart_layout( 'cart' );
			$active_theme_lbl = class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ? (string) ( Environment_Detector::get_theme_info()['name'] ?? wp_get_theme()->get( 'Name' ) ) : wp_get_theme()->get( 'Name' );
			?>
			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'WooCommerce Cart Page Deployment & Theme Override', 'wsp-elementor-product' ); ?></h2>
						<p>
							<?php esc_html_e( 'Enable Smart Cart Page Takeover to render Veltron Smart Cart independently on your Cart page — cleanly overriding active theme cart templates and WooCommerce Cart Blocks without touching your theme header or footer.', 'wsp-elementor-product' ); ?>
							<?php if ( $wm_cart_active ) : ?>
								<br /><strong>
									<?php
									echo $cart_takeover_on
										? esc_html( sprintf( __( '✓ Active %s Cart Layout detected and currently overridden by Veltron.', 'wsp-elementor-product' ), $active_theme_lbl ) )
										: esc_html( sprintf( __( '⚠ Active %s Cart Layout detected — click Enable Smart Cart Takeover to override it.', 'wsp-elementor-product' ), $active_theme_lbl ) );
									?>
								</strong>
							<?php endif; ?>
						</p>
					</div>
					<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
						<?php if ( class_exists( __NAMESPACE__ . '\\Template_Manager' ) ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
								<input type="hidden" name="action" value="<?php echo esc_attr( Template_Manager::NONCE_QUICK ); ?>" />
								<input type="hidden" name="wsp_tm_task" value="<?php echo $cart_takeover_on ? 'disable_cart' : 'enable_cart'; ?>" />
								<input type="hidden" name="wsp_tm_return" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
								<?php wp_nonce_field( Template_Manager::NONCE_QUICK ); ?>
								<button type="submit" class="button <?php echo $cart_takeover_on ? 'button-secondary' : 'button-primary'; ?>">
									<?php echo $cart_takeover_on ? esc_html__( '✓ Cart Page Takeover Active (Click to Disable)', 'wsp-elementor-product' ) : esc_html__( '⚡ Enable Built-in Smart Cart Takeover', 'wsp-elementor-product' ); ?>
								</button>
							</form>
							<?php if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) && Storefront_Builder::is_elementor_active() ) : ?>
								<a href="<?php echo esc_url( Template_Manager::quick_action_url( 'build_surface_el', 'cart', self::MENU_SLUG ) ); ?>" class="button button-primary">
									✨ <?php esc_html_e( 'Build / Sync Editable Elementor Cart Page', 'wsp-elementor-product' ); ?>
								</a>
							<?php endif; ?>
						<?php endif; ?>
						<?php if ( $cart_view_url ) : ?>
							<a href="<?php echo esc_url( $cart_view_url ); ?>" target="_blank" class="button button-secondary"><?php esc_html_e( 'View Cart Page', 'wsp-elementor-product' ); ?></a>
						<?php endif; ?>
						<?php if ( $cart_edit_url ) : ?>
							<a href="<?php echo esc_url( $cart_edit_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Edit Cart in Elementor', 'wsp-elementor-product' ); ?></a>
						<?php endif; ?>
						<?php if ( $cart_page_id > 0 && ! $cart_has_wsp ) : ?>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ASSIGN_PAGE ); ?>" />
								<?php wp_nonce_field( self::NONCE_ASSIGN_PAGE ); ?>
								<button type="submit" class="button button-secondary"><?php esc_html_e( 'Set [likadeo_cart] on Classic WC Cart Page', 'wsp-elementor-product' ); ?></button>
							</form>
						<?php endif; ?>
					</div>
				</div>
			</section>

			<?php
			Admin_Hub::render_surface_widgets_card(
				'cart',
				array( 'likadeo_luxury_cart' ),
				array(
					array(
						'code' => '[veltron_cart]',
						'desc' => __( 'Render the full Smart Cart experience on any WordPress page.', 'wsp-elementor-product' ),
					),
					array(
						'code' => '[likadeo_cart]',
						'desc' => __( 'Legacy-compatible Smart Cart shortcode alias.', 'wsp-elementor-product' ),
					),
				)
			);
			?>
		</div>
		<?php
	}
}
