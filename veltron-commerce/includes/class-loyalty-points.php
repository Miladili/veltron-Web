<?php
/**
 * Purchase & Loyalty Points Engine (Ledger-Backed, HPOS-Safe, Multilingual).
 *
 * Integrates seamlessly with:
 *  - Standard WooCommerce & WoodMart My Account (dedicated menu endpoint + dashboard overview card)
 *  - Custom Likadeo Luxury Dashboard v11 (automatic menu endpoint injection + AJAX tab reload +
 *    dashboard overview card + header points stat + Coupon Wallet cache flush)
 *  - Veltron Commerce single-product pages (live variation points earn pill), Cart & Checkout banners,
 *    Purchase & Review/Media rewards, VIP Tiers, Refund Clawback, and Admin Customer Ledger Manager.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Loyalty_Points {

	const OPTION_KEY           = 'wsp_loyalty_points_config';
	const MENU_SLUG            = 'wsp-loyalty-points';
	const AWARDED_SLUG         = 'wsp-loyalty-points-awarded';
	const ENDPOINT             = 'loyalty-points';
	const DB_VERSION           = '1.0.0';
	const DB_VER_OPT           = 'wsp_loyalty_db_version';
	const SEEN_LEDGER_OPT      = 'wsp_lp_admin_seen_ledger_id';
	const REWRITE_VER_OPT      = 'wsp_loyalty_rewrite_ver';
	const NONCE_ADMIN          = 'wsp_loyalty_save_admin';
	const NONCE_ADJUST         = 'wsp_loyalty_adjust_user';
	const NONCE_BULK           = 'wsp_loyalty_bulk_action';
	const NONCE_EXPORT_AWARDED = 'wsp_loyalty_export_awarded';
	const AJAX_REDEEM          = 'wsp_redeem_points';
	const AJAX_CART_REDEEM     = 'wsp_cart_instant_redeem';
	const AJAX_APPLY_CPN       = 'wsp_apply_loyalty_coupon';
	const AJAX_PORTAL          = 'wsp_get_loyalty_portal';
	const AJAX_BIRTHDAY        = 'wsp_save_customer_birthday';
	const AJAX_MARK_SEEN       = 'wsp_lp_mark_alerts_seen';
	const CRON_DAILY           = 'wsp_loyalty_daily_maintenance';
	const META_BALANCE         = '_wsp_points_balance';
	const META_LIFETIME        = '_wsp_points_lifetime';
	const META_REG_SOURCE      = '_wsp_reg_source';
	const META_REF_BY          = '_wsp_referred_by';
	const META_BIRTHDAY        = '_wsp_birthday_md';
	const META_LAST_TIER       = '_wsp_last_notified_tier';
	const META_LAST_ACTIVITY   = '_wsp_last_points_activity';
	const ORDER_AWARDED        = '_wsp_loyalty_points_awarded';
	const PROD_OVERRIDE        = '_wsp_loyalty_override_points';
	const PROD_MULTIPLIER      = '_wsp_loyalty_multiplier';

	/**
	 * Cached config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Re-entrancy guard during tier upgrade notifications.
	 *
	 * @var bool
	 */
	private static $notifying_tier = false;

	/**
	 * Guard ensuring top cart progress bar renders once per request.
	 *
	 * @var bool
	 */
	private static $cart_top_bar_rendered = false;

	/**
	 * Guard ensuring Checkout points callout renders once per summary fragment.
	 *
	 * @var bool
	 */
	private static $checkout_callout_rendered = false;

	/**
	 * When Veltron's summary template renders the full Loyalty callout card inside `#order_review`,
	 * suppress the duplicate compact `<tr>` row inside `tfoot` to keep the financial ledger crisp.
	 *
	 * @var bool
	 */
	private static $suppress_checkout_row = false;

	/**
	 * Toggle duplicate checkout table row suppression from Veltron summary templates.
	 */
	public static function set_checkout_row_suppressed( bool $suppress = true ): void {
		self::$suppress_checkout_row = $suppress;
	}

	/**
	 * Initialize Loyalty Points Engine.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 22 );
			add_action( 'admin_post_' . self::NONCE_ADMIN, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_ADJUST, array( __CLASS__, 'handle_admin_adjust_points' ) );
			add_action( 'admin_post_' . self::NONCE_BULK, array( __CLASS__, 'handle_admin_bulk_action' ) );
			add_action( 'admin_post_' . self::NONCE_EXPORT_AWARDED, array( __CLASS__, 'handle_export_awarded_csv' ) );
			add_action( 'wp_ajax_' . self::AJAX_MARK_SEEN, array( __CLASS__, 'ajax_mark_awarded_seen' ) );
			add_action( 'add_meta_boxes_product', array( __CLASS__, 'register_product_metabox' ) );
			add_action( 'save_post_product', array( __CLASS__, 'save_product_metabox' ), 10, 2 );

			// WordPress Users Directory column & Edit User profile editor.
			add_filter( 'manage_users_columns', array( __CLASS__, 'add_users_list_column' ) );
			add_filter( 'manage_users_custom_column', array( __CLASS__, 'render_users_list_column' ), 10, 3 );
			add_action( 'show_user_profile', array( __CLASS__, 'render_user_profile_points_box' ) );
			add_action( 'edit_user_profile', array( __CLASS__, 'render_user_profile_points_box' ) );
			add_action( 'personal_options_update', array( __CLASS__, 'save_user_profile_points_box' ) );
			add_action( 'edit_user_profile_update', array( __CLASS__, 'save_user_profile_points_box' ) );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		// Ensure ledger table exists lazily (runs dbDelta once on install/upgrade).
		add_action( 'init', array( __CLASS__, 'maybe_install_schema' ), 5 );
		add_action( 'init', array( __CLASS__, 'capture_referral_cookie' ), 6 );

		// Schedule daily maintenance cron (Birthday Club & Optional Points Expiry).
		add_action( 'wp', array( __CLASS__, 'maybe_schedule_daily_cron' ) );
		add_action( self::CRON_DAILY, array( __CLASS__, 'run_daily_maintenance' ) );

		// Register WooCommerce My Account endpoint at init:0 alongside WC_Query so Likadeo & WoodMart discover it reliably.
		add_action( 'init', array( __CLASS__, 'register_account_endpoint' ), 0 );
		add_action( 'init', array( __CLASS__, 'maybe_flush_rewrite_rules' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_wc_query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'maybe_rescue_endpoint_request' ), 20 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_rescue_endpoint_404' ), 1 );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'inject_account_menu_item' ), 35 );
		add_action( 'woocommerce_account_' . self::ENDPOINT . '_endpoint', array( __CLASS__, 'render_account_endpoint' ) );
		add_action( 'woocommerce_account_dashboard', array( __CLASS__, 'render_standard_dashboard_card' ), 15 );

		// Automatic Likadeo Luxury Dashboard v11 overview, header stat & AJAX-tab recovery bridge.
		add_action( 'wp_footer', array( __CLASS__, 'maybe_print_likadeo_dashboard_bridge' ), 25 );

		// Shortcodes for anywhere placement (Veltron aliases + backward-compatible tags).
		add_shortcode( 'veltron_loyalty_account', array( __CLASS__, 'shortcode_account_hub' ) );
		add_shortcode( 'veltron_loyalty_card', array( __CLASS__, 'shortcode_dashboard_card' ) );
		add_shortcode( 'veltron_cart_loyalty_bar', array( __CLASS__, 'shortcode_cart_top_bar' ) );
		add_shortcode( 'wsp_loyalty_account', array( __CLASS__, 'shortcode_account_hub' ) );
		add_shortcode( 'wsp_loyalty_dashboard_card', array( __CLASS__, 'shortcode_dashboard_card' ) );
		add_shortcode( 'wsp_cart_loyalty_bar', array( __CLASS__, 'shortcode_cart_top_bar' ) );
		add_shortcode( 'wsp_cart_progress_bar', array( __CLASS__, 'shortcode_cart_top_bar' ) );

		// Purchase earning & clawback hooks.
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'handle_order_status_change' ), 20, 4 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'maybe_award_order_points' ), 20, 2 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'maybe_award_order_points' ), 20, 2 );

		// Engagement & Registration hooks (WoodMart Login/Social, WooCommerce, Nextend/Digits/3rd-party plugins & WP Core).
		add_action( 'user_register', array( __CLASS__, 'handle_user_signup' ), 25, 1 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'handle_wc_created_customer' ), 25, 1 );
		add_action( 'woodmart_after_social_login', array( __CLASS__, 'handle_woodmart_social_login' ), 25, 1 );
		add_action( 'nsl_register_new_user', array( __CLASS__, 'handle_user_signup' ), 25, 1 );
		add_action( 'wp_login', array( __CLASS__, 'handle_user_login_check' ), 25, 2 );
		add_action( 'comment_post', array( __CLASS__, 'handle_comment_posted' ), 20, 3 );
		add_action( 'transition_comment_status', array( __CLASS__, 'handle_comment_status_transition' ), 20, 3 );

		// Cart Top Progress Bar (works on BOTH standard WC carts AND custom PHP code-snippet Cart pages) + Checkout preview.
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'render_cart_top_progress_bar' ), 5 );
		add_filter( 'the_content', array( __CLASS__, 'maybe_prepend_cart_top_progress_bar' ), 20 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( __CLASS__, 'cart_top_bar_fragments' ) );
		add_action( 'woocommerce_before_cart_totals', array( __CLASS__, 'render_cart_points_notice' ), 15 );
		add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'render_checkout_points_row' ), 15 );
		add_action( 'woocommerce_checkout_after_order_review', array( __CLASS__, 'render_checkout_points_callout' ), 15 );

		// Logged-in customer AJAX actions (Redeem, Cart Instant 1-Click Redeem, Apply Coupon, Birthday, & Portal Fallback).
		add_action( 'wp_ajax_' . self::AJAX_REDEEM, array( __CLASS__, 'ajax_redeem_points' ) );
		add_action( 'wp_ajax_' . self::AJAX_CART_REDEEM, array( __CLASS__, 'ajax_cart_instant_redeem' ) );
		add_action( 'wp_ajax_' . self::AJAX_APPLY_CPN, array( __CLASS__, 'ajax_apply_coupon' ) );
		add_action( 'wp_ajax_' . self::AJAX_PORTAL, array( __CLASS__, 'ajax_get_loyalty_portal' ) );
		add_action( 'wp_ajax_' . self::AJAX_BIRTHDAY, array( __CLASS__, 'ajax_save_customer_birthday' ) );
	}

	/**
	 * Check if Loyalty Points Engine is globally enabled.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'loyalty_points' ) ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Default configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_defaults(): array {
		return array(
			'enabled'                                => 'yes',
			// Granular earning switches.
			'enable_purchase_points'                 => 'yes',
			'earn_rate'                              => 1.0,    // Points per X currency spent.
			'earn_currency_step'                     => 1.0,    // Currency spend step (e.g. 1.00 €).
			'earn_statuses'                          => array( 'processing', 'completed' ),
			'exclude_shipping'                       => 'yes',
			'exclude_tax'                            => 'no',
			'exclude_sale_products_earn'             => 'no',
			'exclude_orders_with_loyalty_coupon'     => 'no',
			'rounding'                               => 'floor', // floor | round | ceil.
			'min_order_total'                        => 0.0,
			// Granular bonus switches.
			'enable_signup_bonus'                     => 'yes',
			'grant_signup_on_first_login'             => 'no',
			'signup_bonus'                            => 50,
			'enable_first_order_bonus'                => 'yes',
			'first_order_bonus'                       => 100,
			'enable_review_bonus'                     => 'yes',
			'require_verified_owner_for_review_bonus' => 'no',
			'review_bonus'                            => 25,
			'enable_review_media_bonus'               => 'yes',
			'review_media_bonus'                      => 25,
			'enable_referral_bonus'                   => 'yes',
			'referral_inviter_bonus'                  => 100,
			'referral_friend_bonus'                   => 50,
			'referral_trigger'                        => 'first_order',
			'enable_birthday_bonus'                   => 'yes',
			'birthday_bonus'                          => 100,
			'enable_points_expiry'                    => 'no',
			'points_expiry_days'                      => 365,
			'points_expiry_warn_days'                 => 14,
			// Granular redemption switches.
			'enable_redemption'                       => 'yes',
			'redeem_points_unit'                      => 100,    // 100 points = €5.00 by default (20 pts = €1).
			'redeem_currency_value'                   => 5.0,
			'min_redeem_points'                       => 100,
			'max_redeem_points'                       => 10000,
			'coupon_expiry_days'                      => 60,
			'coupon_min_spend'                        => 0.0,
			'coupon_exclude_sale'                     => 'no',
			// Granular display visibility switches.
			'show_product_badge'                      => 'yes',
			'show_cart_top_bar'                       => 'yes',
			'show_cart_quick_redeem'                  => 'yes',
			'show_cart_notice'                        => 'yes',
			'show_checkout_notice'                    => 'yes',
			'show_dashboard_card'                     => 'yes',
			'show_likadeo_stat'                       => 'yes',
			'show_account_tab'                        => 'yes',
			'enable_tiers'                            => 'yes',
			'menu_labels'                            => array(),
			'ui_texts'                               => array(),
			'tiers'                                  => array(
				array(
					'key'        => 'bronze',
					'name'       => 'Member',
					'name_i18n'  => array(
						'de' => 'Mitglied',
						'fr' => 'Membre',
						'fa' => 'عضو پایه',
					),
					'min_points' => 0,
					'multiplier' => 1.0,
					'color'      => '#78716c',
				),
				array(
					'key'        => 'silver',
					'name'       => 'Silver',
					'name_i18n'  => array(
						'de' => 'Silber',
						'fr' => 'Argent',
						'fa' => 'نقره‌ای',
					),
					'min_points' => 500,
					'multiplier' => 1.25,
					'color'      => '#64748b',
				),
				array(
					'key'        => 'gold',
					'name'       => 'Gold',
					'name_i18n'  => array(
						'de' => 'Gold',
						'fr' => 'Or',
						'fa' => 'طلایی',
					),
					'min_points' => 1500,
					'multiplier' => 1.5,
					'color'      => '#ad8348',
				),
				array(
					'key'        => 'obsidian',
					'name'       => 'VIP Privé',
					'name_i18n'  => array(
						'de' => 'VIP Privé',
						'fr' => 'VIP Privé',
						'fa' => 'VIP ویژه',
					),
					'min_points' => 5000,
					'multiplier' => 2.0,
					'color'      => '#282624',
				),
			),
		);
	}

	/**
	 * Get merged configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config(): array {
		if ( null !== self::$config_cache ) {
			return self::$config_cache;
		}
		$saved    = get_option( self::OPTION_KEY, null );
		$defaults = self::get_defaults();
		if ( ! is_array( $saved ) ) {
			self::$config_cache = $defaults;
			return self::$config_cache;
		}
		$merged = array_merge( $defaults, $saved );
		if ( empty( $merged['tiers'] ) || ! is_array( $merged['tiers'] ) ) {
			$merged['tiers'] = $defaults['tiers'];
		}
		if ( empty( $merged['ui_texts'] ) || ! is_array( $merged['ui_texts'] ) ) {
			$merged['ui_texts'] = array();
		}
		if ( ! empty( $merged['menu_labels'] ) && is_array( $merged['menu_labels'] ) && empty( $merged['ui_texts']['menu_label'] ) ) {
			$leg = array();
			foreach ( $merged['menu_labels'] as $lc => $val ) {
				if ( '' !== trim( (string) $val ) ) {
					$leg[ sanitize_key( (string) $lc ) ] = (string) $val;
				}
			}
			if ( ! empty( $leg ) ) {
				$merged['ui_texts']['menu_label'] = $leg;
			}
		}
		if ( empty( $merged['earn_statuses'] ) || ! is_array( $merged['earn_statuses'] ) ) {
			$merged['earn_statuses'] = array( 'processing', 'completed' );
		}
		// Backward-compat: respect explicit legacy 0-values if user previously zeroed a bonus before granular switches existed.
		if ( ! array_key_exists( 'enable_signup_bonus', $saved ) && isset( $saved['signup_bonus'] ) && 0 === (int) $saved['signup_bonus'] ) {
			$merged['enable_signup_bonus'] = 'no';
		}
		if ( ! array_key_exists( 'enable_first_order_bonus', $saved ) && isset( $saved['first_order_bonus'] ) && 0 === (int) $saved['first_order_bonus'] ) {
			$merged['enable_first_order_bonus'] = 'no';
		}
		if ( ! array_key_exists( 'enable_review_bonus', $saved ) && isset( $saved['review_bonus'] ) && 0 === (int) $saved['review_bonus'] ) {
			$merged['enable_review_bonus'] = 'no';
		}
		if ( ! array_key_exists( 'enable_review_media_bonus', $saved ) && isset( $saved['review_media_bonus'] ) && 0 === (int) $saved['review_media_bonus'] ) {
			$merged['enable_review_media_bonus'] = 'no';
		}
		self::$config_cache = $merged;
		return self::$config_cache;
	}

	/**
	 * Schema of editable frontend labels for Loyalty & Points (Polylang-smart).
	 *
	 * @return array<string, array{label: string, default: string, raw_en: string, note?: string}>
	 */
	public static function get_editable_text_schema(): array {
		return array(
			'menu_label'      => array(
				'label'   => __( 'My Account Navigation Tab Title', 'wsp-elementor-product' ),
				'default' => __( 'Points & Rewards', 'wsp-elementor-product' ),
				'raw_en'  => 'Points & Rewards',
			),
			'points_unit'     => array(
				'label'   => __( 'Points Unit Word (Full)', 'wsp-elementor-product' ),
				'default' => __( 'Points', 'wsp-elementor-product' ),
				'raw_en'  => 'Points',
			),
			'points_short'    => array(
				'label'   => __( 'Points Unit Abbreviation', 'wsp-elementor-product' ),
				'default' => __( 'pts', 'wsp-elementor-product' ),
				'raw_en'  => 'pts',
			),
			'product_badge'   => array(
				'label'   => __( 'Product Page Earn Pill', 'wsp-elementor-product' ),
				'default' => __( 'Earn +{points} Loyalty Points with this purchase', 'wsp-elementor-product' ),
				'raw_en'  => 'Earn +{points} Loyalty Points with this purchase',
				'note'    => __( 'Use {points} where the point number should appear.', 'wsp-elementor-product' ),
			),
			'cart_banner'     => array(
				'label'   => __( 'Cart Page Earn Banner', 'wsp-elementor-product' ),
				'default' => __( 'Complete this order to earn +{points} Loyalty Points!', 'wsp-elementor-product' ),
				'raw_en'  => 'Complete this order to earn +{points} Loyalty Points!',
				'note'    => __( 'Use {points} where the point number should appear.', 'wsp-elementor-product' ),
			),
			'cart_progress_title' => array(
				'label'   => __( 'Cart Top Progress Bar Headline', 'wsp-elementor-product' ),
				'default' => __( 'You will earn +{points} Loyalty Points with this order!', 'wsp-elementor-product' ),
				'raw_en'  => 'You will earn +{points} Loyalty Points with this order!',
				'note'    => __( 'Use {points} where the points to earn should appear.', 'wsp-elementor-product' ),
			),
			'cart_progress_ready' => array(
				'label'   => __( 'Cart Top Progress Bar Unlocked Subtitle', 'wsp-elementor-product' ),
				'default' => __( 'Reward unlocked! Your balance reaches {total} pts ({reward} value)', 'wsp-elementor-product' ),
				'raw_en'  => 'Reward unlocked! Your balance reaches {total} pts ({reward} value)',
				'note'    => __( 'Optional placeholders: {total}, {reward}.', 'wsp-elementor-product' ),
			),
			'checkout_label'  => array(
				'label'   => __( 'Checkout Summary Row Label', 'wsp-elementor-product' ),
				'default' => __( 'Loyalty Points You Will Earn', 'wsp-elementor-product' ),
				'raw_en'  => 'Loyalty Points You Will Earn',
			),
			'balance_title'   => array(
				'label'   => __( 'Account Portal Balance Heading', 'wsp-elementor-product' ),
				'default' => __( 'Loyalty & Rewards Balance', 'wsp-elementor-product' ),
				'raw_en'  => 'Loyalty & Rewards Balance',
			),
			'redeem_title'    => array(
				'label'   => __( 'Redeem Box Heading', 'wsp-elementor-product' ),
				'default' => __( 'Redeem Points for a Discount Code', 'wsp-elementor-product' ),
				'raw_en'  => 'Redeem Points for a Discount Code',
			),
			'redeem_btn'      => array(
				'label'   => __( 'Convert to Voucher Button', 'wsp-elementor-product' ),
				'default' => __( 'Convert to Voucher', 'wsp-elementor-product' ),
				'raw_en'  => 'Convert to Voucher',
			),
			'earn_ways_title' => array(
				'label'   => __( '"How to Earn Points" Heading', 'wsp-elementor-product' ),
				'default' => __( 'How to Earn Points', 'wsp-elementor-product' ),
				'raw_en'  => 'How to Earn Points',
			),
			'vouchers_title'  => array(
				'label'   => __( 'Active Vouchers Section Heading', 'wsp-elementor-product' ),
				'default' => __( 'Your Active Reward Vouchers', 'wsp-elementor-product' ),
				'raw_en'  => 'Your Active Reward Vouchers',
			),
			'history_title'   => array(
				'label'   => __( 'Activity History Heading', 'wsp-elementor-product' ),
				'default' => __( 'Points Activity History', 'wsp-elementor-product' ),
				'raw_en'  => 'Points Activity History',
			),
			'dash_redeem_btn' => array(
				'label'   => __( 'Dashboard CTA (When Redeemable)', 'wsp-elementor-product' ),
				'default' => __( 'Redeem Points →', 'wsp-elementor-product' ),
				'raw_en'  => 'Redeem Points →',
			),
			'dash_view_btn'   => array(
				'label'   => __( 'Dashboard CTA (View Rewards)', 'wsp-elementor-product' ),
				'default' => __( 'View Rewards →', 'wsp-elementor-product' ),
				'raw_en'  => 'View Rewards →',
			),
		);
	}

	/**
	 * Resolve a customizable Loyalty UI text in the active Polylang language with smart fallback.
	 *
	 * @param string $key Text schema key.
	 */
	public static function get_ui_text( string $key ): string {
		$schema = self::get_editable_text_schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return '';
		}
		$cfg = self::get_config();
		$map = isset( $cfg['ui_texts'][ $key ] ) && is_array( $cfg['ui_texts'][ $key ] ) ? $cfg['ui_texts'][ $key ] : array();
		return Polylang_Compat::resolve_custom_label( $map, $schema[ $key ]['default'], $schema[ $key ]['raw_en'] );
	}

	/**
	 * Save configuration cleanly.
	 *
	 * @param array<string, mixed> $config New config.
	 */
	public static function save_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$config_cache = null;
	}

	/**
	 * Return ledger SQL table name.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_points_ledger';
	}

	/**
	 * Create ledger table once on plugin install/upgrade.
	 */
	public static function maybe_install_schema(): void {
		if ( get_option( self::DB_VER_OPT ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL,
			points int(11) NOT NULL,
			balance_after int(11) NOT NULL DEFAULT 0,
			type varchar(40) NOT NULL DEFAULT '',
			reference_id bigint(20) unsigned NOT NULL DEFAULT 0,
			note varchar(255) NOT NULL DEFAULT '',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY user_created (user_id, created_at),
			KEY type_ref (type, reference_id)
		) {$charset};";

		$prev_sup = $wpdb->suppress_errors( true );
		ob_start();
		dbDelta( $sql );
		ob_end_clean();
		$wpdb->suppress_errors( $prev_sup );
		update_option( self::DB_VER_OPT, self::DB_VERSION, true );
	}

	/**
	 * Register WooCommerce My Account endpoint & sync WC()->query if already booted.
	 */
	public static function register_account_endpoint(): void {
		add_rewrite_endpoint( self::ENDPOINT, EP_ROOT | EP_PAGES );
		if ( function_exists( 'WC' ) && isset( WC()->query ) ) {
			if ( isset( WC()->query->query_vars ) && is_array( WC()->query->query_vars ) && ! isset( WC()->query->query_vars[ self::ENDPOINT ] ) ) {
				WC()->query->query_vars[ self::ENDPOINT ] = self::ENDPOINT;
			}
		}
	}

	/**
	 * Flush rewrite rules whenever version advances OR when loyalty-points is missing from saved rules.
	 */
	public static function maybe_flush_rewrite_rules(): void {
		$ver_ok  = ( get_option( self::REWRITE_VER_OPT ) === WSP_VERSION );
		$has_ep  = false;
		$rules   = get_option( 'rewrite_rules' );
		if ( is_array( $rules ) ) {
			foreach ( array_keys( $rules ) as $pattern ) {
				if ( false !== strpos( (string) $pattern, self::ENDPOINT ) ) {
					$has_ep = true;
					break;
				}
			}
		}
		if ( $ver_ok && $has_ep ) {
			return;
		}
		flush_rewrite_rules( false );
		update_option( self::REWRITE_VER_OPT, WSP_VERSION, true );
	}

	/**
	 * Resolve the localized My Account page ID (Polylang-aware).
	 */
	private static function get_localized_myaccount_page_id(): int {
		$acc_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'myaccount' ) : 0;
		if ( $acc_id > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$tr = Polylang_Compat::translate_post_id( $acc_id );
			if ( $tr > 0 ) {
				return $tr;
			}
		}
		return $acc_id;
	}

	/**
	 * Parse-request rescue: if frontend URL ends in /loyalty-points under any language prefix
	 * (e.g. /de/mein-konto/loyalty-points/) and rewrite rules missed it, map directly to My Account.
	 *
	 * @param \WP $wp WordPress request instance.
	 */
	public static function maybe_rescue_endpoint_request( \WP $wp ): void {
		if ( is_admin() || isset( $wp->query_vars[ self::ENDPOINT ] ) ) {
			return;
		}
		$req_path = trim( (string) parse_url( isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( '' === $req_path ) {
			return;
		}
		if ( ! preg_match( '#(?:^|/)' . preg_quote( self::ENDPOINT, '#' ) . '$#', $req_path ) ) {
			return;
		}
		$acc_id = self::get_localized_myaccount_page_id();
		if ( $acc_id <= 0 ) {
			return;
		}
		$wp->query_vars['page_id']         = $acc_id;
		$wp->query_vars[ self::ENDPOINT ]  = '';
		unset( $wp->query_vars['error'], $wp->query_vars['name'], $wp->query_vars['pagename'] );
	}

	/**
	 * Template-redirect 404 rescue for cached/unflushed multilingual My Account loyalty-points URLs.
	 */
	public static function maybe_rescue_endpoint_404(): void {
		if ( is_admin() || ! is_404() ) {
			return;
		}
		$req_path = trim( (string) parse_url( isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! preg_match( '#(?:^|/)' . preg_quote( self::ENDPOINT, '#' ) . '$#', $req_path ) ) {
			return;
		}
		$acc_id = self::get_localized_myaccount_page_id();
		if ( $acc_id <= 0 ) {
			return;
		}
		global $wp, $wp_query;
		$wp->query_vars[ self::ENDPOINT ] = '';
		$wp_query = new \WP_Query( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			array(
				'page_id'        => $acc_id,
				self::ENDPOINT   => '',
			)
		);
		$wp_query->is_404  = false;
		$wp_query->is_page = true;
		status_header( 200 );
		delete_option( self::REWRITE_VER_OPT );
	}

	/**
	 * Register endpoint query var with WordPress.
	 *
	 * @param string[] $vars Existing vars.
	 * @return string[]
	 */
	public static function add_query_vars( array $vars ): array {
		$vars[] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * Register endpoint query var with WooCommerce so Likadeo & WoodMart recognize it natively.
	 *
	 * @param array<string, string> $vars Existing WC query vars.
	 * @return array<string, string>
	 */
	public static function add_wc_query_vars( array $vars ): array {
		$vars[ self::ENDPOINT ] = self::ENDPOINT;
		return $vars;
	}

	/**
	 * Get localized menu item label.
	 *
	 * @param string $lang Optional language code.
	 */
	public static function get_endpoint_label( string $lang = '' ): string {
		if ( '' === $lang ) {
			return self::get_ui_text( 'menu_label' );
		}
		$short = strtolower( substr( $lang, 0, 2 ) );
		$cfg   = self::get_config();
		if ( ! empty( $cfg['ui_texts']['menu_label'][ $short ] ) ) {
			return (string) $cfg['ui_texts']['menu_label'][ $short ];
		}
		return self::get_ui_text( 'menu_label' );
	}

	/**
	 * Inject Loyalty Points item into WooCommerce / WoodMart / Likadeo Account Menu.
	 * Placed cleanly right before `widerruf` / `customer-logout`.
	 *
	 * @param array<string, string> $items Menu items.
	 * @return array<string, string>
	 */
	public static function inject_account_menu_item( array $items ): array {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_account_tab'] ?? 'yes' ) ) {
			return $items;
		}
		if ( isset( $items[ self::ENDPOINT ] ) ) {
			return $items;
		}

		$label      = self::get_endpoint_label();
		$new_items  = array();
		$inserted   = false;

		foreach ( $items as $key => $val ) {
			if ( ! $inserted && in_array( $key, array( 'widerruf', 'customer-logout' ), true ) ) {
				$new_items[ self::ENDPOINT ] = $label;
				$inserted                    = true;
			}
			$new_items[ $key ] = $val;
		}

		if ( ! $inserted ) {
			$new_items[ self::ENDPOINT ] = $label;
		}
		return $new_items;
	}

	/**
	 * Get customer's current spendable points balance.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function get_user_balance( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		return max( 0, (int) get_user_meta( $user_id, self::META_BALANCE, true ) );
	}

	/**
	 * Get customer's lifetime earned points.
	 *
	 * @param int $user_id WordPress user ID.
	 */
	public static function get_user_lifetime_points( int $user_id ): int {
		if ( $user_id <= 0 ) {
			return 0;
		}
		$life = (int) get_user_meta( $user_id, self::META_LIFETIME, true );
		$bal  = self::get_user_balance( $user_id );
		return max( $life, $bal );
	}

	/**
	 * Convert points into monetary currency value based on redeem ratio.
	 *
	 * @param int $points Number of points.
	 */
	public static function points_to_currency( int $points ): float {
		$cfg  = self::get_config();
		$unit = max( 1, (int) ( $cfg['redeem_points_unit'] ?? 100 ) );
		$val  = max( 0.0, (float) ( $cfg['redeem_currency_value'] ?? 5.0 ) );
		return round( ( max( 0, $points ) / $unit ) * $val, 2 );
	}

	/**
	 * Resolve user's current VIP Tier & progress toward next tier.
	 *
	 * @param int $user_id User ID.
	 * @return array<string, mixed>
	 */
	public static function get_user_tier_info( int $user_id ): array {
		$cfg      = self::get_config();
		$tiers    = isset( $cfg['tiers'] ) && is_array( $cfg['tiers'] ) ? $cfg['tiers'] : array();
		$lifetime = self::get_user_lifetime_points( $user_id );
		$lang     = strtolower( substr( Polylang_Compat::current_lang(), 0, 2 ) );

		usort(
			$tiers,
			static function ( $a, $b ): int {
				return (int) ( $a['min_points'] ?? 0 ) <=> (int) ( $b['min_points'] ?? 0 );
			}
		);

		$current = ! empty( $tiers ) ? $tiers[0] : array(
			'key'        => 'bronze',
			'name'       => 'Member',
			'min_points' => 0,
			'multiplier' => 1.0,
			'color'      => '#78716c',
		);
		$next    = null;

		foreach ( $tiers as $t ) {
			if ( $lifetime >= (int) ( $t['min_points'] ?? 0 ) ) {
				$current = $t;
			} elseif ( null === $next ) {
				$next = $t;
			}
		}

		$name_field = 'name_' . $lang;
		$cur_name   = ! empty( $current['name_i18n'][ $lang ] )
			? (string) $current['name_i18n'][ $lang ]
			: ( ! empty( $current[ $name_field ] ) ? (string) $current[ $name_field ] : (string) ( $current['name'] ?? 'Member' ) );
		$next_name  = '';
		if ( $next ) {
			$next_name = ! empty( $next['name_i18n'][ $lang ] )
				? (string) $next['name_i18n'][ $lang ]
				: ( ! empty( $next[ $name_field ] ) ? (string) $next[ $name_field ] : (string) ( $next['name'] ?? '' ) );
		}

		$progress_pct = 100;
		$pts_to_next  = 0;
		if ( $next ) {
			$cur_min      = (int) ( $current['min_points'] ?? 0 );
			$nxt_min      = max( $cur_min + 1, (int) ( $next['min_points'] ?? 0 ) );
			$pts_to_next  = max( 0, $nxt_min - $lifetime );
			$progress_pct = (int) min( 100, max( 0, round( ( ( $lifetime - $cur_min ) / ( $nxt_min - $cur_min ) ) * 100 ) ) );
		}

		return array(
			'enabled'      => 'yes' === ( $cfg['enable_tiers'] ?? 'yes' ),
			'key'          => (string) ( $current['key'] ?? 'bronze' ),
			'name'         => $cur_name,
			'multiplier'   => max( 1.0, (float) ( $current['multiplier'] ?? 1.0 ) ),
			'color'        => (string) ( $current['color'] ?? '#ad8348' ),
			'lifetime'     => $lifetime,
			'next_name'    => $next_name,
			'next_min'     => $next ? (int) ( $next['min_points'] ?? 0 ) : 0,
			'pts_to_next'  => $pts_to_next,
			'progress_pct' => $progress_pct,
		);
	}

	/**
	 * Check whether a ledger entry already exists for (type, reference_id, user_id).
	 *
	 * @param int    $user_id User ID.
	 * @param string $type    Transaction type.
	 * @param int    $ref_id  Reference object ID.
	 */
	private static function has_ledger_entry( int $user_id, string $type, int $ref_id ): bool {
		if ( $user_id <= 0 || $ref_id <= 0 ) {
			return false;
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE user_id = %d AND type = %s AND reference_id = %d LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				$type,
				$ref_id
			)
		);
		return ! empty( $found );
	}

	/**
	 * Check if user already has any entry of a given type (e.g. first_order or signup_bonus).
	 *
	 * @param int    $user_id User ID.
	 * @param string $type    Entry type.
	 */
	private static function user_has_type( int $user_id, string $type ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$found = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM {$table} WHERE user_id = %d AND type = %s LIMIT 1", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				$type
			)
		);
		return ! empty( $found );
	}

	/**
	 * Atomically record a points ledger mutation and update user meta balance/lifetime.
	 *
	 * @param int    $user_id User ID.
	 * @param int    $delta   Signed points delta (+ earn, - spend/clawback).
	 * @param string $type    Ledger event type.
	 * @param int    $ref_id  Related order/comment/coupon ID.
	 * @param string $note    Human-readable reason note.
	 * @return int|false New balance on success, false on failure.
	 */
	public static function add_ledger_entry( int $user_id, int $delta, string $type, int $ref_id = 0, string $note = '' ) {
		if ( $user_id <= 0 || 0 === $delta ) {
			return false;
		}
		self::maybe_install_schema();

		$prev_tier = self::get_user_tier_info( $user_id );
		$prev_key  = (string) ( $prev_tier['key'] ?? '' );

		$current = self::get_user_balance( $user_id );
		$new_bal = max( 0, $current + $delta );

		update_user_meta( $user_id, self::META_BALANCE, $new_bal );
		if ( $delta > 0 ) {
			$life = self::get_user_lifetime_points( $user_id );
			update_user_meta( $user_id, self::META_LIFETIME, $life + $delta );
		}
		update_user_meta( $user_id, self::META_LAST_ACTIVITY, current_time( 'timestamp' ) );
		delete_user_meta( $user_id, '_wsp_expiry_warned_at' );

		$note_clean = sanitize_text_field( $note );
		$note_trim  = function_exists( 'mb_substr' ) ? mb_substr( $note_clean, 0, 250 ) : substr( $note_clean, 0, 250 );

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'user_id'       => $user_id,
				'points'        => $delta,
				'balance_after' => $new_bal,
				'type'          => sanitize_key( $type ),
				'reference_id'  => absint( $ref_id ),
				'note'          => $note_trim,
				'created_at'    => current_time( 'mysql' ),
			),
			array( '%d', '%d', '%d', '%s', '%d', '%s', '%s' )
		);

		if ( $delta > 0 ) {
			do_action( 'wsp_loyalty_ledger_added', $user_id, $delta, $type, $new_bal );
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
				Admin_Hub::invalidate_action_counts_cache();
			}
		}

		// Celebrate VIP Tier upgrades automatically when lifetime points cross a higher tier threshold.
		if ( $delta > 0 && ! self::$notifying_tier && 'points_expired' !== $type ) {
			$new_tier = self::get_user_tier_info( $user_id );
			$new_key  = (string) ( $new_tier['key'] ?? '' );
			$last_ntf = (string) get_user_meta( $user_id, self::META_LAST_TIER, true );
			if ( ! empty( $new_tier['enabled'] ) && '' !== $new_key && $new_key !== $prev_key && $new_key !== $last_ntf && (int) ( $new_tier['min_points'] ?? 0 ) > 0 ) {
				update_user_meta( $user_id, self::META_LAST_TIER, $new_key );
				if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
					self::$notifying_tier = true;
					Loyalty_Notifications::notify_points_event(
						$user_id,
						array(
							'type'            => 'tier_upgrade',
							'points_delta'    => $delta,
							'new_balance'     => $new_bal,
							'tier_name'       => (string) ( $new_tier['name'] ?? '' ),
							'tier_multiplier' => (string) ( $new_tier['multiplier'] ?? '1' ),
							'reason'          => '',
						)
					);
					self::$notifying_tier = false;
				}
			}
		}

		return $new_bal;
	}

	/**
	 * Count newly awarded positive loyalty points entries since the admin last reviewed them.
	 */
	public static function get_unseen_awarded_count(): int {
		if ( ! self::is_enabled() ) {
			return 0;
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();

		$seen_raw = get_option( self::SEEN_LEDGER_OPT, null );
		if ( null === $seen_raw ) {
			// On first activation of the counter, baseline older history (>7 days) so only recent/new awards surface.
			$cutoff   = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - ( 7 * DAY_IN_SECONDS ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$baseline = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COALESCE(MAX(id), 0) FROM {$table} WHERE created_at < %s",
					$cutoff
				)
			);
			update_option( self::SEEN_LEDGER_OPT, $baseline, false );
			$seen_id = $baseline;
		} else {
			$seen_id = absint( $seen_raw );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE points > 0 AND id > %d",
				$seen_id
			)
		);
	}

	/**
	 * Fetch recent newly awarded points ledger rows awaiting admin review.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_unseen_awarded_entries( int $limit = 6 ): array {
		if ( self::get_unseen_awarded_count() <= 0 ) {
			return array();
		}
		global $wpdb;
		$table   = self::table_name();
		$seen_id = absint( get_option( self::SEEN_LEDGER_OPT, 0 ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE points > 0 AND id > %d ORDER BY id DESC LIMIT %d",
				$seen_id,
				max( 1, min( 25, $limit ) )
			),
			ARRAY_A
		);
	}

	/**
	 * Mark all awarded points notifications up to the latest ledger entry as reviewed.
	 */
	public static function mark_awarded_seen(): int {
		self::maybe_install_schema();
		global $wpdb;
		$table  = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$max_id = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id), 0) FROM {$table}" );
		update_option( self::SEEN_LEDGER_OPT, $max_id, false );
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}
		return $max_id;
	}

	/**
	 * Admin AJAX: Clear newly awarded points notification badge.
	 */
	public static function ajax_mark_awarded_seen(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::AJAX_MARK_SEEN, 'nonce' );
		$max_id = self::mark_awarded_seen();
		wp_send_json_success( array( 'seen_id' => $max_id ) );
	}

	/**
	 * Capture referral URL code (?wsp_ref=...) into a 30-day visitor cookie.
	 */
	public static function capture_referral_cookie(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_admin() || empty( $_GET['wsp_ref'] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$raw     = sanitize_text_field( wp_unslash( $_GET['wsp_ref'] ) );
		$ref_uid = self::decode_referral_code( $raw );
		if ( $ref_uid > 0 && $ref_uid !== get_current_user_id() ) {
			if ( ! headers_sent() ) {
				setcookie( 'wsp_loyalty_ref', (string) $ref_uid, time() + ( 30 * DAY_IN_SECONDS ), COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), true );
			}
			$_COOKIE['wsp_loyalty_ref'] = (string) $ref_uid;
		}
	}

	/**
	 * Build deterministic verifiable referral token for a customer ID.
	 *
	 * @param int $user_id Referrer user ID.
	 */
	public static function get_user_referral_code( int $user_id ): string {
		$sig = substr( hash_hmac( 'sha256', (string) $user_id, wp_salt( 'auth' ) ), 0, 6 );
		return $user_id . '-' . strtoupper( $sig );
	}

	/**
	 * Validate & decode a referral token back to a WordPress user ID.
	 *
	 * @param string $code Referral token.
	 */
	public static function decode_referral_code( string $code ): int {
		$parts = explode( '-', trim( $code ) );
		if ( 2 !== count( $parts ) ) {
			return 0;
		}
		$uid = absint( $parts[0] );
		if ( $uid <= 0 ) {
			return 0;
		}
		$expected = self::get_user_referral_code( $uid );
		if ( ! hash_equals( strtoupper( $expected ), strtoupper( trim( $code ) ) ) ) {
			return 0;
		}
		return get_user_by( 'id', $uid ) ? $uid : 0;
	}

	/**
	 * Build localized shareable referral URL for a customer.
	 *
	 * @param int $user_id Customer ID.
	 */
	public static function get_user_referral_url( int $user_id ): string {
		$base = home_url( '/' );
		if ( function_exists( 'pll_home_url' ) && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			$lang = Loyalty_Notifications::get_user_lang( $user_id );
			$pl_h = pll_home_url( $lang );
			if ( is_string( $pl_h ) && '' !== $pl_h ) {
				$base = $pl_h;
			}
		}
		return add_query_arg( 'wsp_ref', self::get_user_referral_code( $user_id ), $base );
	}

	/**
	 * Return referral stats (total invited friends, total referral points earned) for a customer.
	 *
	 * @param int $user_id Customer ID.
	 * @return array{invited: int, points: int}
	 */
	public static function get_user_referral_stats( int $user_id ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$invited = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value = %s",
				self::META_REF_BY,
				(string) $user_id
			)
		);
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$pts = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(points), 0) FROM {$table} WHERE user_id = %d AND type = 'referral_bonus' AND points > 0", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id
			)
		);
		return array(
			'invited' => $invited,
			'points'  => $pts,
		);
	}

	/**
	 * Award Referral Points to both inviter & newly joined/ordering friend once.
	 *
	 * @param int $friend_id Invited customer user ID.
	 * @param int $ref_id    Optional order or signup ID.
	 */
	public static function maybe_award_referral_bonus( int $friend_id, int $ref_id = 0 ): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_referral_bonus'] ?? 'yes' ) ) {
			return;
		}
		$inviter_id = absint( get_user_meta( $friend_id, self::META_REF_BY, true ) );
		if ( $inviter_id <= 0 || $inviter_id === $friend_id || ! get_user_by( 'id', $inviter_id ) ) {
			return;
		}
		if ( '1' === (string) get_user_meta( $friend_id, '_wsp_referral_rewarded', true ) ) {
			return;
		}
		update_user_meta( $friend_id, '_wsp_referral_rewarded', '1' );

		$inviter_pts = max( 0, (int) ( $cfg['referral_inviter_bonus'] ?? 100 ) );
		$friend_pts  = max( 0, (int) ( $cfg['referral_friend_bonus'] ?? 50 ) );
		$ref         = $ref_id > 0 ? $ref_id : $friend_id;

		if ( $inviter_pts > 0 && ! self::has_ledger_entry( $inviter_id, 'referral_bonus', $friend_id ) ) {
			$reason  = __( 'Friend referral bonus', 'wsp-elementor-product' );
			$new_bal = self::add_ledger_entry( $inviter_id, $inviter_pts, 'referral_bonus', $friend_id, $reason );
			if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
				Loyalty_Notifications::notify_points_event(
					$inviter_id,
					array(
						'type'         => 'referral_bonus',
						'points_delta' => $inviter_pts,
						'new_balance'  => (int) $new_bal,
						'reason'       => $reason,
					)
				);
			}
		}

		if ( $friend_pts > 0 && ! self::has_ledger_entry( $friend_id, 'referral_bonus', $inviter_id ) ) {
			$reason  = __( 'Invited friend welcome bonus', 'wsp-elementor-product' );
			$new_bal = self::add_ledger_entry( $friend_id, $friend_pts, 'referral_bonus', $inviter_id, $reason );
			if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
				Loyalty_Notifications::notify_points_event(
					$friend_id,
					array(
						'type'         => 'referral_bonus',
						'points_delta' => $friend_pts,
						'new_balance'  => (int) $new_bal,
						'reason'       => $reason,
					)
				);
			}
		}
		unset( $ref );
	}

	/**
	 * Schedule daily WP-Cron task for Birthday Club & Optional Points Expiry.
	 */
	public static function maybe_schedule_daily_cron(): void {
		if ( ! wp_next_scheduled( self::CRON_DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::CRON_DAILY );
		}
	}

	/**
	 * Daily Cron: Dispatch Birthday Club bonuses + optional inactivity points expiry warnings/deductions.
	 */
	public static function run_daily_maintenance(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		$cfg = self::get_config();

		// 1. Customer Birthday Club bonus (once per calendar year on saved MM-DD).
		if ( 'yes' === ( $cfg['enable_birthday_bonus'] ?? 'yes' ) ) {
			$bday_pts = max( 0, (int) ( $cfg['birthday_bonus'] ?? 100 ) );
			if ( $bday_pts > 0 ) {
				$today_md = wp_date( 'm-d' );
				$year_key = '_wsp_bday_awarded_' . wp_date( 'Y' );
				$b_users  = get_users(
					array(
						'fields'     => array( 'ID' ),
						'number'     => 250,
						'meta_key'   => self::META_BIRTHDAY, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
						'meta_value' => $today_md, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					)
				);
				foreach ( (array) $b_users as $bu ) {
					$buid = (int) ( is_object( $bu ) ? $bu->ID : $bu );
					if ( $buid <= 0 || '1' === (string) get_user_meta( $buid, $year_key, true ) ) {
						continue;
					}
					update_user_meta( $buid, $year_key, '1' );
					$reason  = __( 'Happy Birthday Club gift!', 'wsp-elementor-product' );
					$new_bal = self::add_ledger_entry( $buid, $bday_pts, 'birthday_bonus', (int) wp_date( 'Y' ), $reason );
					if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
						Loyalty_Notifications::notify_points_event(
							$buid,
							array(
								'type'         => 'birthday_bonus',
								'points_delta' => $bday_pts,
								'new_balance'  => (int) $new_bal,
								'reason'       => $reason,
							)
						);
					}
				}
			}
		}

		// 2. Optional Points Inactivity Expiration & Expiring-Soon Reminder.
		if ( 'yes' === ( $cfg['enable_points_expiry'] ?? 'no' ) ) {
			$exp_days  = max( 30, (int) ( $cfg['points_expiry_days'] ?? 365 ) );
			$warn_days = max( 1, min( $exp_days - 1, (int) ( $cfg['points_expiry_warn_days'] ?? 14 ) ) );
			$now_ts    = current_time( 'timestamp' );
			$exp_cut   = $now_ts - ( $exp_days * DAY_IN_SECONDS );
			$warn_cut  = $now_ts - ( ( $exp_days - $warn_days ) * DAY_IN_SECONDS );

			$holders = get_users(
				array(
					'fields'       => array( 'ID' ),
					'number'       => 300,
					'meta_key'     => self::META_BALANCE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'   => '0', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'meta_compare' => '>',
				)
			);

			foreach ( (array) $holders as $hu ) {
				$huid = (int) ( is_object( $hu ) ? $hu->ID : $hu );
				if ( $huid <= 0 ) {
					continue;
				}
				$bal = self::get_user_balance( $huid );
				if ( $bal <= 0 ) {
					continue;
				}
				$last_act = (int) get_user_meta( $huid, self::META_LAST_ACTIVITY, true );
				if ( $last_act <= 0 ) {
					$uobj = get_userdata( $huid );
					$last_act = $uobj ? (int) strtotime( (string) $uobj->user_registered ) : $now_ts;
					update_user_meta( $huid, self::META_LAST_ACTIVITY, $last_act );
				}

				if ( $last_act <= $exp_cut ) {
					self::add_ledger_entry(
						$huid,
						-$bal,
						'points_expired',
						$huid,
						__( 'Points expired due to account inactivity', 'wsp-elementor-product' )
					);
				} elseif ( $last_act <= $warn_cut && ! get_user_meta( $huid, '_wsp_expiry_warned_at', true ) ) {
					update_user_meta( $huid, '_wsp_expiry_warned_at', (string) $now_ts );
					$exp_date = date_i18n( get_option( 'date_format' ), $last_act + ( $exp_days * DAY_IN_SECONDS ) );
					if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
						Loyalty_Notifications::notify_points_event(
							$huid,
							array(
								'type'         => 'expiry_warning',
								'points_delta' => -$bal,
								'new_balance'  => $bal,
								'expiry_date'  => $exp_date,
								'reason'       => '',
							)
						);
					}
				}
			}
		}
	}

	/**
	 * AJAX: Customer saves their Birth Month & Day inside My Account -> Points & Rewards.
	 */
	public static function ajax_save_customer_birthday(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		Polylang_Compat::maybe_reload_domain();

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please log in first.', 'wsp-elementor-product' ) ), 401 );
		}
		$uid   = get_current_user_id();
		$month = absint( $_POST['month'] ?? 0 );
		$day   = absint( $_POST['day'] ?? 0 );
		if ( $month < 1 || $month > 12 || $day < 1 || $day > 31 ) {
			wp_send_json_error( array( 'message' => __( 'Please choose a valid birth month and day.', 'wsp-elementor-product' ) ), 400 );
		}
		$md = sprintf( '%02d-%02d', $month, $day );
		update_user_meta( $uid, self::META_BIRTHDAY, $md );

		$cfg = self::get_config();
		$pts = max( 0, (int) ( $cfg['birthday_bonus'] ?? 100 ) );
		wp_send_json_success(
			array(
				'saved'   => $md,
				'message' => sprintf(
					/* translators: 1: date like 03-25, 2: bonus points */
					__( 'Birthday saved (%1$s)! You will automatically receive +%2$d bonus points on your birthday.', 'wsp-elementor-product' ),
					$md,
					$pts
				),
			)
		);
	}

	/**
	 * Compute rounded points from a monetary amount & optional multiplier.
	 *
	 * @param float $amount     Currency amount.
	 * @param float $multiplier Tier/product multiplier.
	 */
	public static function calculate_points_for_amount( float $amount, float $multiplier = 1.0 ): int {
		if ( $amount <= 0 ) {
			return 0;
		}
		$cfg       = self::get_config();
		$rate      = max( 0.0, (float) ( $cfg['earn_rate'] ?? 1.0 ) );
		$step      = max( 0.01, (float) ( $cfg['earn_currency_step'] ?? 1.0 ) );
		$rounding  = (string) ( $cfg['rounding'] ?? 'floor' );
		$raw       = ( $amount / $step ) * $rate * max( 0.0, $multiplier );

		if ( 'ceil' === $rounding ) {
			return max( 0, (int) ceil( $raw ) );
		}
		if ( 'round' === $rounding ) {
			return max( 0, (int) round( $raw ) );
		}
		return max( 0, (int) floor( $raw ) );
	}

	/**
	 * Compute points preview for a single product (supports per-product override/multiplier & user VIP tier).
	 *
	 * @param \WC_Product $product Product or variation object.
	 */
	public static function get_product_earn_points( \WC_Product $product ): int {
		if ( ! self::is_enabled() ) {
			return 0;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_purchase_points'] ?? 'yes' ) ) {
			return 0;
		}
		if ( 'yes' === ( $cfg['exclude_sale_products_earn'] ?? 'no' ) && $product->is_on_sale() ) {
			return 0;
		}
		$base_id  = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		$override = get_post_meta( $base_id, self::PROD_OVERRIDE, true );
		if ( '' !== (string) $override && is_numeric( $override ) ) {
			return max( 0, (int) $override );
		}

		$prod_mult = (float) get_post_meta( $base_id, self::PROD_MULTIPLIER, true );
		$prod_mult = $prod_mult > 0 ? $prod_mult : 1.0;

		$tier_mult = 1.0;
		if ( is_user_logged_in() ) {
			$tier_info = self::get_user_tier_info( get_current_user_id() );
			if ( ! empty( $tier_info['enabled'] ) ) {
				$tier_mult = (float) ( $tier_info['multiplier'] ?? 1.0 );
			}
		}

		$price = (float) $product->get_price();
		if ( $price <= 0 && $product->is_type( 'variable' ) ) {
			/** @var \WC_Product_Variable $product */
			$price = (float) $product->get_variation_price( 'min', true );
		}

		return self::calculate_points_for_amount( $price, $prod_mult * $tier_mult );
	}

	/**
	 * Calculate total points an entire cart will earn on checkout.
	 */
	public static function get_cart_earn_points(): int {
		if ( ! self::is_enabled() || ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return 0;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_purchase_points'] ?? 'yes' ) ) {
			return 0;
		}
		// Anti-double-dip check on cart if enabled.
		if ( 'yes' === ( $cfg['exclude_orders_with_loyalty_coupon'] ?? 'no' ) ) {
			foreach ( WC()->cart->get_applied_coupons() as $ccode ) {
				$cid = wc_get_coupon_id_by_code( $ccode );
				if ( $cid && '1' === (string) get_post_meta( $cid, '_wsp_loyalty_coupon', true ) ) {
					return 0;
				}
			}
		}

		$subtotal = max( 0.0, (float) WC()->cart->get_subtotal() - (float) WC()->cart->get_discount_total() );
		if ( 'no' === ( $cfg['exclude_tax'] ?? 'no' ) ) {
			$subtotal += max( 0.0, (float) WC()->cart->get_subtotal_tax() );
		}
		if ( $subtotal < (float) ( $cfg['min_order_total'] ?? 0 ) ) {
			return 0;
		}

		$tier_mult = 1.0;
		if ( is_user_logged_in() ) {
			$tier      = self::get_user_tier_info( get_current_user_id() );
			$tier_mult = ! empty( $tier['enabled'] ) ? (float) ( $tier['multiplier'] ?? 1.0 ) : 1.0;
		}

		// Factor per-product overrides & sale exclusions accurately if present.
		$excl_sale  = ( 'yes' === ( $cfg['exclude_sale_products_earn'] ?? 'no' ) );
		$total_pts  = 0;
		$has_custom = false;
		foreach ( WC()->cart->get_cart() as $item ) {
			$prod = $item['data'] ?? null;
			if ( ! $prod instanceof \WC_Product ) {
				continue;
			}
			if ( $excl_sale && $prod->is_on_sale() ) {
				$has_custom = true;
				continue;
			}
			$qty     = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			$base_id = $prod->get_parent_id() > 0 ? $prod->get_parent_id() : $prod->get_id();
			$ovr     = get_post_meta( $base_id, self::PROD_OVERRIDE, true );
			$mult    = (float) get_post_meta( $base_id, self::PROD_MULTIPLIER, true );
			if ( '' !== (string) $ovr && is_numeric( $ovr ) ) {
				$total_pts += max( 0, (int) $ovr ) * $qty;
				$has_custom = true;
			} elseif ( $mult > 0 && abs( $mult - 1.0 ) > 0.001 ) {
				$line_amt   = max( 0.0, (float) ( $item['line_total'] ?? ( (float) $prod->get_price() * $qty ) ) );
				$total_pts += self::calculate_points_for_amount( $line_amt, $mult * $tier_mult );
				$has_custom = true;
			} else {
				$line_amt   = max( 0.0, (float) ( $item['line_total'] ?? ( (float) $prod->get_price() * $qty ) ) );
				$total_pts += self::calculate_points_for_amount( $line_amt, $tier_mult );
			}
		}

		return $has_custom ? $total_pts : max( $total_pts, self::calculate_points_for_amount( $subtotal, $tier_mult ) );
	}

	/**
	 * Handle WooCommerce order status changes (award on earn status, clawback on cancel/refund/fail).
	 *
	 * @param int       $order_id   Order ID.
	 * @param string    $old_status Previous status.
	 * @param string    $new_status New status.
	 * @param \WC_Order $order      Order object.
	 */
	public static function handle_order_status_change( int $order_id, string $old_status, string $new_status, $order ): void {
		try {
			if ( ! $order instanceof \WC_Order ) {
				$order = wc_get_order( $order_id );
			}
			if ( ! $order instanceof \WC_Order ) {
				return;
			}
			$cfg           = self::get_config();
			$earn_statuses = isset( $cfg['earn_statuses'] ) && is_array( $cfg['earn_statuses'] ) ? $cfg['earn_statuses'] : array( 'processing', 'completed' );

			if ( in_array( $new_status, $earn_statuses, true ) ) {
				self::maybe_award_order_points( $order_id, $order );
			} elseif ( in_array( $new_status, array( 'cancelled', 'refunded', 'failed' ), true ) ) {
				self::maybe_clawback_order_points( $order_id, $order );
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Loyalty_Points::handle_order_status_change' );
			}
		}
	}

	/**
	 * Award purchase points (and first-order bonus) for a qualifying paid order once.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	public static function maybe_award_order_points( int $order_id, $order = null ): void {
		try {
			self::maybe_award_order_points_inner( $order_id, $order );
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Loyalty_Points::maybe_award_order_points' );
			}
		}
	}

	/**
	 * Internal implementation of order purchase points awarding.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	private static function maybe_award_order_points_inner( int $order_id, $order = null ): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$user_id = (int) $order->get_customer_id();
		if ( $user_id <= 0 ) {
			return;
		}

		$cfg           = self::get_config();
		$earn_statuses = isset( $cfg['earn_statuses'] ) && is_array( $cfg['earn_statuses'] ) ? $cfg['earn_statuses'] : array( 'processing', 'completed' );
		if ( ! in_array( $order->get_status(), $earn_statuses, true ) ) {
			return;
		}

		if ( self::has_ledger_entry( $user_id, 'order_earn', $order_id ) || (int) $order->get_meta( self::ORDER_AWARDED, true ) > 0 ) {
			return;
		}

		$total = (float) $order->get_total();
		if ( 'yes' === ( $cfg['exclude_shipping'] ?? 'yes' ) ) {
			$total -= (float) $order->get_shipping_total();
			if ( 'yes' === ( $cfg['exclude_tax'] ?? 'no' ) ) {
				$total -= (float) $order->get_shipping_tax();
			}
		}
		if ( 'yes' === ( $cfg['exclude_tax'] ?? 'no' ) ) {
			$total -= (float) $order->get_cart_tax();
		}
		$total = max( 0.0, $total );

		if ( $total < (float) ( $cfg['min_order_total'] ?? 0 ) ) {
			return;
		}

		// Anti-double-dip: skip purchase & first-order points if paid with a Loyalty Voucher.
		if ( 'yes' === ( $cfg['exclude_orders_with_loyalty_coupon'] ?? 'no' ) ) {
			foreach ( $order->get_coupon_codes() as $ccode ) {
				$cid = wc_get_coupon_id_by_code( $ccode );
				if ( $cid && '1' === (string) get_post_meta( $cid, '_wsp_loyalty_coupon', true ) ) {
					return;
				}
			}
		}

		$tier          = self::get_user_tier_info( $user_id );
		$tier_mult     = ! empty( $tier['enabled'] ) ? (float) ( $tier['multiplier'] ?? 1.0 ) : 1.0;
		$excl_sale     = ( 'yes' === ( $cfg['exclude_sale_products_earn'] ?? 'no' ) );
		$earn_purchase = ( 'yes' === ( $cfg['enable_purchase_points'] ?? 'yes' ) );

		// Evaluate line-by-line so per-product overrides, multipliers & sale exclusions are honored accurately.
		$points = 0;
		if ( $earn_purchase ) {
			foreach ( $order->get_items() as $item ) {
				if ( ! $item instanceof \WC_Order_Item_Product ) {
					continue;
				}
				if ( $excl_sale ) {
					$item_prod = $item->get_product();
					if ( $item_prod instanceof \WC_Product && $item_prod->is_on_sale() ) {
						continue;
					}
				}
				$pid   = (int) $item->get_product_id();
				$qty   = max( 1, (int) $item->get_quantity() );
				$ovr   = get_post_meta( $pid, self::PROD_OVERRIDE, true );
				$pmult = (float) get_post_meta( $pid, self::PROD_MULTIPLIER, true );
				$pmult = $pmult > 0 ? $pmult : 1.0;

				if ( '' !== (string) $ovr && is_numeric( $ovr ) ) {
					$points += max( 0, (int) $ovr ) * $qty;
				} else {
					$line_amt = (float) $item->get_total();
					if ( 'no' === ( $cfg['exclude_tax'] ?? 'no' ) ) {
						$line_amt += (float) $item->get_total_tax();
					}
					$points += self::calculate_points_for_amount( max( 0.0, $line_amt ), $pmult * $tier_mult );
				}
			}

			if ( $points <= 0 && ! $excl_sale ) {
				$points = self::calculate_points_for_amount( $total, $tier_mult );
			}
		}

		$awarded_total = 0;
		if ( $points > 0 ) {
			self::add_ledger_entry(
				$user_id,
				$points,
				'order_earn',
				$order_id,
				sprintf(
					/* translators: %s: order number */
					__( 'Order #%s purchase reward', 'wsp-elementor-product' ),
					$order->get_order_number()
				)
			);
			$order->update_meta_data( self::ORDER_AWARDED, $points );
			$order->add_order_note(
				sprintf(
					/* translators: %d: points awarded */
					__( 'Veltron Commerce Loyalty: Awarded +%d points to customer.', 'wsp-elementor-product' ),
					$points
				)
			);
			$order->save_meta_data();
			$awarded_total += $points;
		}

		// Optional First-Order Bonus.
		$first_bonus = ( 'yes' === ( $cfg['enable_first_order_bonus'] ?? 'yes' ) ) ? max( 0, (int) ( $cfg['first_order_bonus'] ?? 0 ) ) : 0;
		if ( $first_bonus > 0 && ! self::user_has_type( $user_id, 'first_order' ) ) {
			self::add_ledger_entry(
				$user_id,
				$first_bonus,
				'first_order',
				$order_id,
				sprintf(
					/* translators: %s: order number */
					__( 'First purchase welcome bonus (Order #%s)', 'wsp-elementor-product' ),
					$order->get_order_number()
				)
			);
			$awarded_total += $first_bonus;
		}

		if ( $awarded_total > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			Loyalty_Notifications::notify_points_event(
				$user_id,
				array(
					'type'         => 'order_earn',
					'points_delta' => $awarded_total,
					'new_balance'  => self::get_user_balance( $user_id ),
					'order_id'     => $order_id,
					'force_phone'  => (string) $order->get_billing_phone(),
					'reason'       => sprintf(
						/* translators: %s: order number */
						__( 'Order #%s purchase reward', 'wsp-elementor-product' ),
						$order->get_order_number()
					),
				)
			);
		}

		// Award dual Referral Bonus when the referred friend completes their first paid order.
		if ( 'first_order' === (string) ( $cfg['referral_trigger'] ?? 'first_order' ) ) {
			self::maybe_award_referral_bonus( $user_id, $order_id );
		}
	}

	/**
	 * Claw back previously awarded purchase points when an order is refunded/cancelled/failed.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	public static function maybe_clawback_order_points( int $order_id, $order = null ): void {
		try {
			self::maybe_clawback_order_points_inner( $order_id, $order );
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Loyalty_Points::maybe_clawback_order_points' );
			}
		}
	}

	/**
	 * Internal implementation of order points clawback.
	 *
	 * @param int            $order_id Order ID.
	 * @param \WC_Order|null $order    Order object.
	 */
	private static function maybe_clawback_order_points_inner( int $order_id, $order = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$user_id = (int) $order->get_customer_id();
		$awarded = (int) $order->get_meta( self::ORDER_AWARDED, true );
		if ( $user_id <= 0 || $awarded <= 0 || self::has_ledger_entry( $user_id, 'order_clawback', $order_id ) ) {
			return;
		}

		$reason = sprintf(
			/* translators: %s: order number */
			__( 'Points reversed for cancelled/refunded Order #%s', 'wsp-elementor-product' ),
			$order->get_order_number()
		);
		$new_bal = self::add_ledger_entry(
			$user_id,
			-$awarded,
			'order_clawback',
			$order_id,
			$reason
		);
		$order->add_order_note(
			sprintf(
				/* translators: %d: points reversed */
				__( 'Veltron Commerce Loyalty: Reversed -%d points due to order cancellation/refund.', 'wsp-elementor-product' ),
				$awarded
			)
		);

		if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			Loyalty_Notifications::notify_points_event(
				$user_id,
				array(
					'type'         => 'order_clawback',
					'points_delta' => -$awarded,
					'new_balance'  => (int) $new_bal,
					'order_id'     => $order_id,
					'force_phone'  => (string) $order->get_billing_phone(),
					'reason'       => $reason,
				)
			);
		}
	}

	/**
	 * Detect & persist how a user registered/signed in (WoodMart, WooCommerce, Social Login, or 3rd-party plugin).
	 *
	 * @param int    $user_id User ID.
	 * @param string $hint    Optional source hint.
	 */
	public static function record_user_reg_source( int $user_id, string $hint = '' ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		if ( '' !== $hint ) {
			update_user_meta( $user_id, self::META_REG_SOURCE, sanitize_key( $hint ) );
			return;
		}
		if ( '' !== (string) get_user_meta( $user_id, self::META_REG_SOURCE, true ) ) {
			return;
		}
		// Inspect request/meta hints for WoodMart social login, WoodMart account form, WooCommerce, or plugins.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['opauth'] ) || ! empty( $_REQUEST['woodmart_social'] ) || ! empty( get_user_meta( $user_id, 'woodmart_auth_provider', true ) ) ) {
			update_user_meta( $user_id, self::META_REG_SOURCE, 'woodmart_social' );
			return;
		}
		if ( isset( $_POST['register'] ) && isset( $_POST['woocommerce-register-nonce'] ) ) {
			$src = ( function_exists( 'woodmart_get_opt' ) ) ? 'woodmart_wc' : 'woocommerce';
			update_user_meta( $user_id, self::META_REG_SOURCE, $src );
			return;
		}
		if ( isset( $_POST['woocommerce-process-checkout-nonce'] ) ) {
			update_user_meta( $user_id, self::META_REG_SOURCE, 'wc_checkout' );
			return;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Resolve a human-readable registration/auth source badge for any user.
	 *
	 * @param \WP_User $user WordPress user object.
	 * @return array{key: string, label: string, color: string}
	 */
	public static function detect_user_auth_source( \WP_User $user ): array {
		$uid         = (int) $user->ID;
		$saved       = (string) get_user_meta( $uid, self::META_REG_SOURCE, true );
		$auth_source = (string) get_user_meta( $uid, 'wsp_auth_source', true );

		if ( in_array( $auth_source, array( 'veltron_sms_otp', 'auth_sms_otp' ), true ) ) {
			return array( 'key' => 'veltron_auth', 'label' => __( 'Veltron SMS OTP', 'wsp-elementor-product' ), 'color' => '#0891b2' );
		}
		if ( in_array( $auth_source, array( 'veltron_email_otp', 'auth_email_otp' ), true ) ) {
			return array( 'key' => 'veltron_auth', 'label' => __( 'Veltron Email OTP', 'wsp-elementor-product' ), 'color' => '#2563eb' );
		}
		if ( in_array( $auth_source, array( 'veltron_google', 'auth_google' ), true ) ) {
			return array( 'key' => 'veltron_auth', 'label' => __( 'Veltron Google Sign-In', 'wsp-elementor-product' ), 'color' => '#dc2626' );
		}
		if ( in_array( $auth_source, array( 'veltron_auth', 'auth_register' ), true ) ) {
			return array( 'key' => 'veltron_auth', 'label' => __( 'Veltron Auth Studio', 'wsp-elementor-product' ), 'color' => '#9a7038' );
		}

		// Check social/plugin meta signatures across popular plugins & WoodMart.
		$all_meta = get_user_meta( $uid );
		if ( is_array( $all_meta ) ) {
			foreach ( array_keys( $all_meta ) as $mk ) {
				$mkl = strtolower( (string) $mk );
				if ( false !== strpos( $mkl, 'woodmart' ) && ( false !== strpos( $mkl, 'social' ) || false !== strpos( $mkl, 'auth' ) || false !== strpos( $mkl, 'google' ) || false !== strpos( $mkl, 'facebook' ) || false !== strpos( $mkl, 'vk' ) ) ) {
					return array( 'key' => 'woodmart_social', 'label' => __( 'WoodMart Social', 'wsp-elementor-product' ), 'color' => '#7c3aed' );
				}
				if ( 0 === strpos( $mkl, 'nsl_' ) || 0 === strpos( $mkl, 'wsl_' ) || 0 === strpos( $mkl, 'mo_openid' ) ) {
					return array( 'key' => 'social_plugin', 'label' => __( 'Social Login Plugin', 'wsp-elementor-product' ), 'color' => '#2563eb' );
				}
				if ( 'digits_phone' === $mkl || 0 === strpos( $mkl, 'digits_' ) ) {
					return array( 'key' => 'digits', 'label' => __( 'Digits OTP/Mobile', 'wsp-elementor-product' ), 'color' => '#0891b2' );
				}
				if ( 'um_user_profile_url_slug_name_dash' === $mkl || 'account_status' === $mkl ) {
					return array( 'key' => 'membership', 'label' => __( 'Membership Plugin', 'wsp-elementor-product' ), 'color' => '#059669' );
				}
			}
		}

		if ( 'woodmart_social' === $saved ) {
			return array( 'key' => 'woodmart_social', 'label' => __( 'WoodMart Social', 'wsp-elementor-product' ), 'color' => '#7c3aed' );
		}
		if ( 'woodmart_wc' === $saved ) {
			return array( 'key' => 'woodmart_wc', 'label' => __( 'WoodMart Register', 'wsp-elementor-product' ), 'color' => '#9a7038' );
		}
		if ( 'wc_checkout' === $saved ) {
			return array( 'key' => 'wc_checkout', 'label' => __( 'WC Checkout', 'wsp-elementor-product' ), 'color' => '#1d4ed8' );
		}
		if ( 'woocommerce' === $saved || in_array( 'customer', (array) $user->roles, true ) ) {
			return array(
				'key'   => function_exists( 'woodmart_get_opt' ) ? 'woodmart_wc' : 'woocommerce',
				'label' => function_exists( 'woodmart_get_opt' ) ? __( 'WoodMart / WooCommerce', 'wsp-elementor-product' ) : __( 'WooCommerce', 'wsp-elementor-product' ),
				'color' => '#9a7038',
			);
		}
		return array( 'key' => 'wordpress', 'label' => __( 'WordPress / Plugin', 'wsp-elementor-product' ), 'color' => '#475569' );
	}

	/**
	 * Award registration bonus on user signup (WordPress, WoodMart, Digits, Nextend, etc.).
	 *
	 * @param int $user_id New user ID.
	 */
	public static function handle_user_signup( int $user_id ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		self::record_user_reg_source( $user_id );
		if ( ! self::is_enabled() ) {
			return;
		}
		// Persist referral link relationship from cookie if present.
		if ( ! empty( $_COOKIE['wsp_loyalty_ref'] ) && '' === (string) get_user_meta( $user_id, self::META_REF_BY, true ) ) {
			$ref_uid = absint( wp_unslash( $_COOKIE['wsp_loyalty_ref'] ) );
			if ( $ref_uid > 0 && $ref_uid !== $user_id && get_user_by( 'id', $ref_uid ) ) {
				update_user_meta( $user_id, self::META_REF_BY, $ref_uid );
			}
		}

		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_signup_bonus'] ?? 'yes' ) ) {
			if ( 'signup' === (string) ( $cfg['referral_trigger'] ?? 'first_order' ) ) {
				self::maybe_award_referral_bonus( $user_id );
			}
			return;
		}
		$bonus = max( 0, (int) ( $cfg['signup_bonus'] ?? 0 ) );
		if ( $bonus > 0 && ! self::user_has_type( $user_id, 'signup_bonus' ) ) {
			$reason  = __( 'Welcome registration bonus', 'wsp-elementor-product' );
			$new_bal = self::add_ledger_entry( $user_id, $bonus, 'signup_bonus', $user_id, $reason );
			if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
				Loyalty_Notifications::notify_points_event(
					$user_id,
					array(
						'type'         => 'signup_bonus',
						'points_delta' => $bonus,
						'new_balance'  => (int) $new_bal,
						'reason'       => $reason,
					)
				);
			}
		}
		if ( 'signup' === (string) ( $cfg['referral_trigger'] ?? 'first_order' ) ) {
			self::maybe_award_referral_bonus( $user_id );
		}
		update_user_meta( $user_id, '_wsp_signup_bonus_checked', '1' );
	}

	/**
	 * WooCommerce customer creation hook (captures WoodMart Account / Checkout registration).
	 *
	 * @param int $customer_id Customer ID.
	 */
	public static function handle_wc_created_customer( int $customer_id ): void {
		$hint = function_exists( 'woodmart_get_opt' ) ? 'woodmart_wc' : 'woocommerce';
		self::record_user_reg_source( $customer_id, $hint );
		self::handle_user_signup( $customer_id );
	}

	/**
	 * WoodMart Social Login dedicated hook.
	 *
	 * @param int|mixed $user_id User ID.
	 */
	public static function handle_woodmart_social_login( $user_id ): void {
		$uid = absint( $user_id );
		if ( $uid <= 0 ) {
			return;
		}
		self::record_user_reg_source( $uid, 'woodmart_social' );
		self::handle_user_signup( $uid );
	}

	/**
	 * Fallback on wp_login: catches any 3rd-party login/social registration plugin that bypassed user_register,
	 * and optionally grants missing welcome bonuses on first login when enabled.
	 *
	 * @param string   $user_login Username.
	 * @param \WP_User $user       User object.
	 */
	public static function handle_user_login_check( string $user_login, $user ): void {
		if ( ! $user instanceof \WP_User || ! self::is_enabled() ) {
			return;
		}
		$uid = (int) $user->ID;
		self::record_user_reg_source( $uid );
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['grant_signup_on_first_login'] ?? 'no' ) || 'yes' !== ( $cfg['enable_signup_bonus'] ?? 'yes' ) ) {
			return;
		}
		if ( '1' === (string) get_user_meta( $uid, '_wsp_signup_bonus_checked', true ) ) {
			return;
		}
		update_user_meta( $uid, '_wsp_signup_bonus_checked', '1' );
		$bonus = max( 0, (int) ( $cfg['signup_bonus'] ?? 0 ) );
		if ( $bonus > 0 && ! self::user_has_type( $uid, 'signup_bonus' ) ) {
			$reason  = __( 'Welcome sign-in bonus', 'wsp-elementor-product' );
			$new_bal = self::add_ledger_entry( $uid, $bonus, 'signup_bonus', $uid, $reason );
			if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
				Loyalty_Notifications::notify_points_event(
					$uid,
					array(
						'type'         => 'signup_bonus',
						'points_delta' => $bonus,
						'new_balance'  => (int) $new_bal,
						'reason'       => $reason,
					)
				);
			}
		}
	}

	/**
	 * Award bonus when an approved product review is posted directly.
	 *
	 * @param int        $comment_id       Comment ID.
	 * @param int|string $comment_approved Approval status.
	 * @param array      $commentdata      Comment data.
	 */
	public static function handle_comment_posted( int $comment_id, $comment_approved, array $commentdata = array() ): void {
		if ( 1 === (int) $comment_approved ) {
			self::maybe_award_review_bonus( $comment_id );
		}
	}

	/**
	 * Award bonus when a pending product review is approved by moderator.
	 *
	 * @param string      $new_status New status.
	 * @param string      $old_status Old status.
	 * @param \WP_Comment $comment    Comment object.
	 */
	public static function handle_comment_status_transition( string $new_status, string $old_status, $comment ): void {
		if ( 'approved' === $new_status && $comment instanceof \WP_Comment ) {
			self::maybe_award_review_bonus( (int) $comment->comment_ID );
		}
	}

	/**
	 * Award review & optional media bonus once per approved product review.
	 *
	 * @param int $comment_id Comment ID.
	 */
	public static function maybe_award_review_bonus( int $comment_id ): void {
		if ( ! self::is_enabled() || $comment_id <= 0 ) {
			return;
		}
		$comment = get_comment( $comment_id );
		if ( ! $comment instanceof \WP_Comment || 1 !== (int) $comment->comment_approved ) {
			return;
		}
		$user_id = (int) $comment->user_id;
		$post_id = (int) $comment->comment_post_ID;
		if ( $user_id <= 0 || 'product' !== get_post_type( $post_id ) ) {
			return;
		}

		$cfg = self::get_config();

		// Optional anti-spam guard: only reward verified purchasers of the product.
		if ( 'yes' === ( $cfg['require_verified_owner_for_review_bonus'] ?? 'no' ) && function_exists( 'wc_customer_bought_product' ) ) {
			$u = get_userdata( $user_id );
			$email = $u ? (string) $u->user_email : (string) $comment->comment_author_email;
			if ( ! wc_customer_bought_product( $email, $user_id, $post_id ) ) {
				return;
			}
		}

		$review_bonus = ( 'yes' === ( $cfg['enable_review_bonus'] ?? 'yes' ) ) ? max( 0, (int) ( $cfg['review_bonus'] ?? 0 ) ) : 0;
		$media_bonus  = ( 'yes' === ( $cfg['enable_review_media_bonus'] ?? 'yes' ) ) ? max( 0, (int) ( $cfg['review_media_bonus'] ?? 0 ) ) : 0;
		$prod_title   = get_the_title( $post_id );
		$rev_awarded  = 0;

		if ( $review_bonus > 0 && ! self::has_ledger_entry( $user_id, 'review_bonus', $comment_id ) ) {
			self::add_ledger_entry(
				$user_id,
				$review_bonus,
				'review_bonus',
				$comment_id,
				sprintf(
					/* translators: %s: product title */
					__( 'Product review bonus: %s', 'wsp-elementor-product' ),
					$prod_title
				)
			);
			$rev_awarded += $review_bonus;
		}

		$media_ids = get_comment_meta( $comment_id, '_wsp_review_media_ids', true );
		if ( $media_bonus > 0 && is_array( $media_ids ) && ! empty( $media_ids ) && ! self::has_ledger_entry( $user_id, 'review_media_bonus', $comment_id ) ) {
			self::add_ledger_entry(
				$user_id,
				$media_bonus,
				'review_media_bonus',
				$comment_id,
				sprintf(
					/* translators: %s: product title */
					__( 'Photo/video review bonus: %s', 'wsp-elementor-product' ),
					$prod_title
				)
			);
			$rev_awarded += $media_bonus;
		}

		if ( $rev_awarded > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			$rev_lang = function_exists( 'pll_get_post_language' ) ? (string) pll_get_post_language( $post_id, 'slug' ) : '';
			Loyalty_Notifications::notify_points_event(
				$user_id,
				array(
					'type'         => 'review_bonus',
					'points_delta' => $rev_awarded,
					'new_balance'  => self::get_user_balance( $user_id ),
					'force_lang'   => $rev_lang,
					'reason'       => sprintf(
						/* translators: %s: product title */
						__( 'Product review bonus: %s', 'wsp-elementor-product' ),
						$prod_title
					),
				)
			);
		}
	}

	/**
	 * Render product-page "Earn +X Loyalty Points" pill.
	 *
	 * @param \WC_Product $product Product object.
	 * @param bool        $force   Bypass global setting if widget explicitly turns it on.
	 */
	public static function render_product_earn_badge( \WC_Product $product, bool $force = false ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_purchase_points'] ?? 'yes' ) ) {
			return '';
		}
		if ( ! $force && 'yes' !== ( $cfg['show_product_badge'] ?? 'yes' ) ) {
			return '';
		}

		$base_id  = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		$override = get_post_meta( $base_id, self::PROD_OVERRIDE, true );
		$pmult    = (float) get_post_meta( $base_id, self::PROD_MULTIPLIER, true );
		$pmult    = $pmult > 0 ? $pmult : 1.0;

		$tier_mult = 1.0;
		$tier_name = '';
		if ( is_user_logged_in() ) {
			$tier      = self::get_user_tier_info( get_current_user_id() );
			$tier_mult = ! empty( $tier['enabled'] ) ? (float) ( $tier['multiplier'] ?? 1.0 ) : 1.0;
			$tier_name = ! empty( $tier['enabled'] ) ? (string) ( $tier['name'] ?? '' ) : '';
		}

		$pts = self::get_product_earn_points( $product );
		if ( $pts <= 0 && '' === (string) $override ) {
			return '';
		}

		$earn_rate = max( 0.0, (float) ( $cfg['earn_rate'] ?? 1.0 ) );
		$step      = max( 0.01, (float) ( $cfg['earn_currency_step'] ?? 1.0 ) );
		$rounding  = (string) ( $cfg['rounding'] ?? 'floor' );
		$tpl       = self::get_ui_text( 'product_badge' );
		if ( false === strpos( $tpl, '{points}' ) && false === strpos( $tpl, '%d' ) ) {
			$tpl .= ' (+{points})';
		}
		$rendered_text = str_replace( array( '{points}', '%d' ), number_format_i18n( $pts ), $tpl );

		ob_start();
		?>
		<div
			class="wsp-loyalty-earn-pill"
			data-override="<?php echo esc_attr( '' !== (string) $override && is_numeric( $override ) ? (string) (int) $override : '' ); ?>"
			data-rate="<?php echo esc_attr( (string) $earn_rate ); ?>"
			data-step="<?php echo esc_attr( (string) $step ); ?>"
			data-mult="<?php echo esc_attr( (string) ( $pmult * $tier_mult ) ); ?>"
			data-rounding="<?php echo esc_attr( $rounding ); ?>"
			data-tpl="<?php echo esc_attr( $tpl ); ?>"
		>
			<span class="wsp-loyalty-star" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
			<span class="wsp-loyalty-earn-text"><?php echo esc_html( $rendered_text ); ?></span>
			<?php if ( $tier_mult > 1.0 && '' !== $tier_name ) : ?>
				<span class="wsp-loyalty-vip-pill"><?php echo esc_html( sprintf( '%s %sx', $tier_name, (string) $tier_mult ) ); ?></span>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Build the sleek Top-of-Cart Loyalty Progress Bar HTML (compatible with both standard WC carts
	 * and custom PHP code-snippet Cart pages).
	 *
	 * @param bool $force Bypass global visibility switch when invoked via explicit shortcode.
	 */
	public static function get_cart_top_progress_bar_html( bool $force = false ): string {
		if ( ! self::is_enabled() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}
		$cfg = self::get_config();
		if ( ! $force && 'yes' !== ( $cfg['show_cart_top_bar'] ?? 'yes' ) ) {
			return '';
		}
		if ( WC()->cart->is_empty() ) {
			return '<div class="wsp-cart-top-progress-wrap is-empty" data-wsp-cart-top-bar></div>';
		}

		$cart_pts        = self::get_cart_earn_points();
		$first_bonus     = 0;
		$user_id         = is_user_logged_in() ? get_current_user_id() : 0;
		if ( 'yes' === ( $cfg['enable_first_order_bonus'] ?? 'yes' ) && (int) ( $cfg['first_order_bonus'] ?? 0 ) > 0 ) {
			if ( $user_id > 0 && ! self::user_has_type( $user_id, 'first_order' ) && function_exists( 'wc_get_customer_order_count' ) && 0 === wc_get_customer_order_count( $user_id ) ) {
				$first_bonus = (int) $cfg['first_order_bonus'];
			}
		}
		$order_total_pts = $cart_pts + $first_bonus;
		$min_order       = max( 0.0, (float) ( $cfg['min_order_total'] ?? 0 ) );
		$subtotal        = max( 0.0, (float) WC()->cart->get_subtotal() - (float) WC()->cart->get_discount_total() );
		if ( 'no' === ( $cfg['exclude_tax'] ?? 'no' ) ) {
			$subtotal += max( 0.0, (float) WC()->cart->get_subtotal_tax() );
		}

		if ( 'yes' !== ( $cfg['enable_purchase_points'] ?? 'yes' ) && $order_total_pts <= 0 ) {
			return '<div class="wsp-cart-top-progress-wrap is-empty" data-wsp-cart-top-bar></div>';
		}

		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			if ( ! wp_doing_ajax() ) {
				Plugin::print_inline_css_once();
			}
		}

		$pts_short  = self::get_ui_text( 'points_short' );
		$cur_bal    = $user_id > 0 ? self::get_user_balance( $user_id ) : 0;
		$cur_pct    = 0;
		$proj_pct   = 0;
		$headline   = '';
		$subline    = '';
		$badge_text = '';

		if ( $min_order > 0 && $subtotal < $min_order ) {
			$needed     = max( 0.01, $min_order - $subtotal );
			$proj_pct   = (int) min( 99, max( 6, round( ( $subtotal / $min_order ) * 100 ) ) );
			$headline   = sprintf(
				/* translators: %s: formatted remaining currency amount */
				__( 'Add %s more to unlock Loyalty Points on this order!', 'wsp-elementor-product' ),
				Plugin::clean_price_text( (string) wc_price( $needed ) )
			);
			$subline    = sprintf(
				/* translators: %s: minimum spend formatted */
				__( 'Minimum order total to earn points: %s', 'wsp-elementor-product' ),
				Plugin::clean_price_text( (string) wc_price( $min_order ) )
			);
			$badge_text = $proj_pct . '%';
		} elseif ( $order_total_pts > 0 ) {
			$projected  = $cur_bal + $order_total_pts;
			$min_redeem = max( 1, (int) ( $cfg['min_redeem_points'] ?? 100 ) );
			$can_redeem = ( 'yes' === ( $cfg['enable_redemption'] ?? 'yes' ) );

			$tpl_title = self::get_ui_text( 'cart_progress_title' );
			if ( false === strpos( $tpl_title, '{points}' ) ) {
				$tpl_title .= ' (+{points})';
			}
			$headline = str_replace( '{points}', '<strong>' . esc_html( number_format_i18n( $order_total_pts ) ) . '</strong>', esc_html( $tpl_title ) );

			if ( $can_redeem && $cur_bal < $min_redeem ) {
				$goal       = $min_redeem;
				$cur_pct    = (int) min( 100, max( 0, round( ( $cur_bal / $goal ) * 100 ) ) );
				$proj_pct   = (int) min( 100, max( $cur_pct, round( ( $projected / $goal ) * 100 ) ) );
				$reward_val = Plugin::clean_price_text( (string) wc_price( self::points_to_currency( max( $goal, $projected ) ) ) );

				if ( $projected >= $goal ) {
					$tpl_ready = self::get_ui_text( 'cart_progress_ready' );
					$subline   = str_replace(
						array( '{total}', '{reward}' ),
						array( number_format_i18n( $projected ), $reward_val ),
						esc_html( $tpl_ready )
					);
				} else {
					$subline = sprintf(
						/* translators: 1: projected pts, 2: target pts, 3: voucher value */
						__( 'Your balance reaches %1$s / %2$s pts toward your %3$s voucher!', 'wsp-elementor-product' ),
						number_format_i18n( $projected ),
						number_format_i18n( $goal ),
						Plugin::clean_price_text( (string) wc_price( self::points_to_currency( $goal ) ) )
					);
				}
			} else {
				$tier = $user_id > 0 ? self::get_user_tier_info( $user_id ) : array( 'enabled' => false, 'next_name' => '' );
				if ( ! empty( $tier['enabled'] ) && '' !== (string) $tier['next_name'] && (int) $tier['next_min'] > 0 ) {
					$goal      = max( 1, (int) $tier['next_min'] );
					$cur_life  = (int) $tier['lifetime'];
					$proj_life = $cur_life + $order_total_pts;
					$cur_pct   = (int) min( 100, max( 0, round( ( $cur_life / $goal ) * 100 ) ) );
					$proj_pct  = (int) min( 100, max( $cur_pct, round( ( $proj_life / $goal ) * 100 ) ) );
					$subline   = sprintf(
						/* translators: 1: projected lifetime pts, 2: goal pts, 3: next tier name */
						__( 'VIP Progress: %1$s / %2$s pts toward %3$s Tier!', 'wsp-elementor-product' ),
						number_format_i18n( $proj_life ),
						number_format_i18n( $goal ),
						(string) $tier['next_name']
					);
				} else {
					$cur_pct  = 100;
					$proj_pct = 100;
					$worth    = Plugin::clean_price_text( (string) wc_price( self::points_to_currency( $projected ) ) );
					$subline  = $can_redeem
						? sprintf(
							/* translators: 1: projected balance, 2: currency value */
							__( 'Projected balance after checkout: %1$s pts (%2$s reward value).', 'wsp-elementor-product' ),
							number_format_i18n( $projected ),
							$worth
						)
						: sprintf(
							/* translators: %s: projected balance */
							__( 'Projected balance after checkout: %s pts.', 'wsp-elementor-product' ),
							number_format_i18n( $projected )
						);
				}
			}

			$badge_text = '+' . number_format_i18n( $order_total_pts ) . ' ' . $pts_short;
		} else {
			return '<div class="wsp-cart-top-progress-wrap is-empty" data-wsp-cart-top-bar></div>';
		}

		$min_redeem_cfg = max( 1, (int) ( $cfg['min_redeem_points'] ?? 100 ) );
		$max_redeem_cfg = max( $min_redeem_cfg, (int) ( $cfg['max_redeem_points'] ?? 10000 ) );
		$quick_pts      = 0;
		$quick_val      = 0.0;
		if ( $user_id > 0 && 'yes' === ( $cfg['enable_redemption'] ?? 'yes' ) && 'yes' === ( $cfg['show_cart_quick_redeem'] ?? 'yes' ) && $cur_bal >= $min_redeem_cfg ) {
			$has_loyalty_cpn = false;
			foreach ( (array) WC()->cart->get_applied_coupons() as $ac ) {
				$acid = wc_get_coupon_id_by_code( (string) $ac );
				if ( $acid > 0 && '1' === (string) get_post_meta( $acid, '_wsp_loyalty_coupon', true ) ) {
					$has_loyalty_cpn = true;
					break;
				}
			}
			if ( ! $has_loyalty_cpn ) {
				$unit_pts  = max( 1, (int) ( $cfg['redeem_points_unit'] ?? 100 ) );
				$quick_pts = min( $cur_bal, $max_redeem_cfg );
				if ( $quick_pts > $min_redeem_cfg && $unit_pts > 0 ) {
					$step_down = (int) ( floor( $quick_pts / $unit_pts ) * $unit_pts );
					$quick_pts = max( $min_redeem_cfg, $step_down );
				}
				$quick_val = self::points_to_currency( $quick_pts );
			}
		}

		ob_start();
		?>
		<div class="wsp-cart-top-progress-wrap <?php echo is_rtl() ? 'wsp-is-rtl' : ''; ?>" data-wsp-cart-top-bar>
			<div class="wsp-cart-top-progress-card">
				<div class="wsp-cart-top-progress-head">
					<div class="wsp-cart-top-progress-title">
						<span class="wsp-loyalty-star" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
						<span><?php echo wp_kses_post( $headline ); ?></span>
					</div>
					<span class="wsp-cart-top-progress-pill"><?php echo esc_html( $badge_text ); ?></span>
				</div>
				<div class="wsp-cart-top-progress-track" aria-hidden="true">
					<div class="wsp-cart-top-progress-proj" style="width: <?php echo absint( $proj_pct ); ?>%;"></div>
					<div class="wsp-cart-top-progress-cur" style="width: <?php echo absint( $cur_pct ); ?>%;"></div>
				</div>
				<div class="wsp-cart-top-progress-foot">
					<?php if ( '' !== $subline ) : ?>
						<div class="wsp-cart-top-progress-sub"><?php echo esc_html( $subline ); ?></div>
					<?php endif; ?>
					<?php if ( $quick_pts >= $min_redeem_cfg && $quick_val > 0 ) : ?>
						<button type="button" class="wsp-cart-instant-redeem-btn" data-wsp-cart-instant-redeem="<?php echo absint( $quick_pts ); ?>">
							<?php
							printf(
								/* translators: 1: points count, 2: formatted discount amount */
								esc_html__( 'Use %1$s pts → Save %2$s now', 'wsp-elementor-product' ),
								esc_html( number_format_i18n( $quick_pts ) ),
								esc_html( Plugin::clean_price_text( (string) wc_price( $quick_val ) ) )
							);
							?>
						</button>
					<?php endif; ?>
				</div>
				<div class="wsp-cart-instant-msg" data-wsp-cart-instant-msg hidden></div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Mark top cart progress bar as already rendered on this request.
	 */
	public static function mark_cart_top_bar_rendered(): void {
		self::$cart_top_bar_rendered = true;
	}

	/**
	 * Output top cart progress bar on standard woocommerce_before_cart hook (once per request).
	 */
	public static function render_cart_top_progress_bar(): void {
		if ( self::$cart_top_bar_rendered ) {
			return;
		}
		$html = self::get_cart_top_progress_bar_html( false );
		if ( '' !== $html ) {
			self::$cart_top_bar_rendered = true;
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Auto-prepend top cart progress bar on custom-snippet Cart pages that skip woocommerce_before_cart.
	 *
	 * @param string $content Page content.
	 */
	public static function maybe_prepend_cart_top_progress_bar( string $content ): string {
		if ( self::$cart_top_bar_rendered || is_admin() || wp_doing_ajax() ) {
			return $content;
		}
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) {
			return $content;
		}
		if ( class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) && Luxury_Cart::was_rendered() ) {
			return $content;
		}
		if ( ! function_exists( 'is_cart' ) || ! is_cart() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if (
			false !== strpos( $content, 'wsp-cart-top-progress-wrap' )
			|| false !== strpos( $content, 'likadeo-cart-root' )
			|| has_shortcode( $content, 'wsp_cart_loyalty_bar' )
			|| has_shortcode( $content, 'wsp_cart_progress_bar' )
			|| has_shortcode( $content, 'likadeo_cart' )
			|| has_shortcode( $content, 'wsp_cart' )
		) {
			return $content;
		}
		$html = self::get_cart_top_progress_bar_html( false );
		if ( '' === $html ) {
			return $content;
		}
		self::$cart_top_bar_rendered = true;
		return $html . $content;
	}

	/**
	 * Refresh Cart Top Progress Bar cleanly via WooCommerce cart fragments.
	 *
	 * @param array<string, string> $fragments Cart fragments.
	 * @return array<string, string>
	 */
	public static function cart_top_bar_fragments( array $fragments ): array {
		$cfg = self::get_config();
		if ( 'yes' === ( $cfg['show_cart_top_bar'] ?? 'yes' ) ) {
			$fragments['[data-wsp-cart-top-bar]'] = self::get_cart_top_progress_bar_html( true );
		}
		return $fragments;
	}

	/**
	 * Shortcode: [wsp_cart_loyalty_bar] / [wsp_cart_progress_bar] for explicit placement inside custom Cart snippets.
	 */
	public static function shortcode_cart_top_bar(): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		self::$cart_top_bar_rendered = true;
		return self::get_cart_top_progress_bar_html( true );
	}

	/**
	 * Build Cart Loyalty Points summary notice HTML (used on WC hook + Luxury Cart widget).
	 *
	 * @param bool $force Bypass global show_cart_notice switch when explicitly requested.
	 */
	public static function get_cart_points_notice_html( bool $force = false ): string {
		if ( ! self::is_enabled() || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return '';
		}
		$cfg = self::get_config();
		if ( ! $force && 'yes' !== ( $cfg['show_cart_notice'] ?? 'yes' ) ) {
			return '';
		}
		$pts = self::get_cart_earn_points();
		if ( $pts <= 0 ) {
			return '';
		}
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			if ( ! wp_doing_ajax() ) {
				Plugin::print_inline_css_once();
			}
		}
		$tpl = self::get_ui_text( 'cart_banner' );
		if ( false === strpos( $tpl, '{points}' ) && false === strpos( $tpl, '%s' ) ) {
			$tpl .= ' (+{points})';
		}
		$safe_tpl  = esc_html( $tpl );
		$pts_badge = '<strong>' . esc_html( number_format_i18n( $pts ) ) . '</strong>';
		$html      = str_replace( array( '{points}', '%s' ), $pts_badge, $safe_tpl );

		return '<div class="wsp-cart-loyalty-banner"><span class="wsp-loyalty-star" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span><span>' . wp_kses_post( $html ) . '</span></div>';
	}

	/**
	 * Demo preview HTML for Elementor Editor when cart is empty.
	 */
	public static function get_cart_demo_top_bar_html(): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$pts_short  = self::get_ui_text( 'points_short' );
		$demo_pts   = 450;
		$tpl_title  = self::get_ui_text( 'cart_progress_title' );
		if ( false === strpos( $tpl_title, '{points}' ) ) {
			$tpl_title .= ' (+{points})';
		}
		$headline = str_replace( '{points}', '<strong>' . esc_html( number_format_i18n( $demo_pts ) ) . '</strong>', esc_html( $tpl_title ) );
		$subline  = sprintf(
			/* translators: 1: projected balance, 2: currency value */
			__( 'Projected balance after checkout: %1$s pts (%2$s reward value).', 'wsp-elementor-product' ),
			number_format_i18n( 950 ),
			Plugin::clean_price_text( (string) wc_price( 15 ) )
		);
		ob_start();
		?>
		<div class="wsp-cart-top-progress-wrap is-demo <?php echo is_rtl() ? 'wsp-is-rtl' : ''; ?>" data-wsp-cart-top-bar>
			<div class="wsp-cart-top-progress-card">
				<div class="wsp-cart-top-progress-head">
					<div class="wsp-cart-top-progress-title">
						<span class="wsp-loyalty-star" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
						<span><?php echo wp_kses_post( $headline ); ?></span>
					</div>
					<span class="wsp-cart-top-progress-pill">+<?php echo esc_html( number_format_i18n( $demo_pts ) . ' ' . $pts_short ); ?></span>
				</div>
				<div class="wsp-cart-top-progress-track" aria-hidden="true">
					<div class="wsp-cart-top-progress-proj" style="width: 78%;"></div>
					<div class="wsp-cart-top-progress-cur" style="width: 36%;"></div>
				</div>
				<div class="wsp-cart-top-progress-foot">
					<div class="wsp-cart-top-progress-sub"><?php echo esc_html( $subline ); ?></div>
					<span class="wsp-cart-instant-redeem-btn" aria-hidden="true">
						<?php
						printf(
							/* translators: 1: points count, 2: formatted discount amount */
							esc_html__( 'Use %1$s pts → Save %2$s now', 'wsp-elementor-product' ),
							esc_html( number_format_i18n( 200 ) ),
							esc_html( Plugin::clean_price_text( (string) wc_price( 10 ) ) )
						);
						?>
					</span>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Demo summary notice HTML for Elementor Editor when cart is empty.
	 */
	public static function get_cart_demo_notice_html(): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$tpl = self::get_ui_text( 'cart_banner' );
		if ( false === strpos( $tpl, '{points}' ) && false === strpos( $tpl, '%s' ) ) {
			$tpl .= ' (+{points})';
		}
		$safe_tpl  = esc_html( $tpl );
		$pts_badge = '<strong>' . esc_html( number_format_i18n( 450 ) ) . '</strong>';
		$html      = str_replace( array( '{points}', '%s' ), $pts_badge, $safe_tpl );

		return '<div class="wsp-cart-loyalty-banner"><span class="wsp-loyalty-star" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span><span>' . wp_kses_post( $html ) . '</span></div>';
	}

	/**
	 * Render Cart Loyalty Points summary notice.
	 */
	public static function render_cart_points_notice(): void {
		$html = self::get_cart_points_notice_html( false );
		if ( '' !== $html ) {
			echo $html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Estimate points an existing order will earn on successful payment (used on order-pay & previews).
	 *
	 * @param \WC_Order $order Order instance.
	 */
	public static function get_order_preview_earn_points( \WC_Order $order ): int {
		if ( ! self::is_enabled() ) {
			return 0;
		}
		$already = (int) $order->get_meta( self::ORDER_AWARDED, true );
		if ( $already > 0 ) {
			return $already;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_purchase_points'] ?? 'yes' ) ) {
			return 0;
		}

		// Anti-double-dip check if order used a loyalty coupon.
		if ( 'yes' === ( $cfg['exclude_orders_with_loyalty_coupon'] ?? 'no' ) ) {
			foreach ( $order->get_coupon_codes() as $ccode ) {
				$cid = wc_get_coupon_id_by_code( $ccode );
				if ( $cid && '1' === (string) get_post_meta( $cid, '_wsp_loyalty_coupon', true ) ) {
					return 0;
				}
			}
		}

		$subtotal = max( 0.0, (float) $order->get_subtotal() - (float) $order->get_discount_total() );
		if ( 'no' === ( $cfg['exclude_tax'] ?? 'no' ) ) {
			$subtotal += max( 0.0, (float) $order->get_total_tax() - (float) $order->get_shipping_tax() );
		}
		if ( $subtotal < (float) ( $cfg['min_order_total'] ?? 0 ) ) {
			return 0;
		}

		$uid       = (int) $order->get_user_id();
		$tier_mult = 1.0;
		if ( $uid > 0 ) {
			$tier      = self::get_user_tier_info( $uid );
			$tier_mult = ! empty( $tier['enabled'] ) ? (float) ( $tier['multiplier'] ?? 1.0 ) : 1.0;
		}

		$excl_sale  = ( 'yes' === ( $cfg['exclude_sale_products_earn'] ?? 'no' ) );
		$total_pts  = 0;
		$has_custom = false;
		foreach ( $order->get_items() as $item ) {
			if ( ! $item instanceof \WC_Order_Item_Product ) {
				continue;
			}
			$prod = $item->get_product();
			if ( ! $prod instanceof \WC_Product ) {
				continue;
			}
			if ( $excl_sale && $prod->is_on_sale() ) {
				$has_custom = true;
				continue;
			}
			$qty     = max( 1, (int) $item->get_quantity() );
			$base_id = $prod->get_parent_id() > 0 ? $prod->get_parent_id() : $prod->get_id();
			$ovr     = get_post_meta( $base_id, self::PROD_OVERRIDE, true );
			$mult    = (float) get_post_meta( $base_id, self::PROD_MULTIPLIER, true );
			$line_am = max( 0.0, (float) $item->get_total() + ( 'no' === ( $cfg['exclude_tax'] ?? 'no' ) ? (float) $item->get_total_tax() : 0.0 ) );

			if ( '' !== (string) $ovr && is_numeric( $ovr ) ) {
				$total_pts += max( 0, (int) $ovr ) * $qty;
				$has_custom = true;
			} elseif ( $mult > 0 && abs( $mult - 1.0 ) > 0.001 ) {
				$total_pts += self::calculate_points_for_amount( $line_am, $mult * $tier_mult );
				$has_custom = true;
			} else {
				$total_pts += self::calculate_points_for_amount( $line_am, $tier_mult );
			}
		}

		return $has_custom ? $total_pts : max( $total_pts, self::calculate_points_for_amount( $subtotal, $tier_mult ) );
	}

	/**
	 * Render Checkout order review Loyalty Points row (with transparent reward value).
	 */
	public static function render_checkout_points_row(): void {
		if ( ! self::is_enabled() || self::$suppress_checkout_row ) {
			return;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_checkout_notice'] ?? 'yes' ) ) {
			return;
		}
		$pts = self::get_cart_earn_points();
		if ( $pts <= 0 ) {
			return;
		}
		$val      = self::points_to_currency( $pts );
		$val_html = ( $val > 0 && function_exists( 'wc_price' ) ) ? Plugin::clean_price_text( (string) wc_price( $val ) ) : '';
		?>
		<tr class="wsp-checkout-loyalty-row">
			<th><span class="wsp-loyalty-star" aria-hidden="true"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span> <?php echo esc_html( self::get_ui_text( 'checkout_label' ) ); ?></th>
			<td>
				<strong>+<?php echo esc_html( number_format_i18n( $pts ) ); ?> <?php echo esc_html( self::get_ui_text( 'points_short' ) ); ?></strong>
				<?php if ( '' !== $val_html ) : ?>
					<small class="wsp-co-pts-val">(≈ <?php echo esc_html( $val_html ); ?>)</small>
				<?php endif; ?>
			</td>
		</tr>
		<?php
	}

	/**
	 * Build a clear, localized Loyalty Points highlight card for Checkout & Order-Pay summary sidebars.
	 *
	 * @param int    $pts  Optional precomputed points (-1 uses current cart).
	 * @param string $lang Optional language code.
	 */
	public static function get_checkout_points_callout_html( int $pts = -1, string $lang = '' ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_checkout_notice'] ?? 'yes' ) ) {
			return '';
		}
		if ( $pts < 0 ) {
			$pts = self::get_cart_earn_points();
		}
		if ( $pts <= 0 ) {
			return '';
		}
		if ( '' === $lang ) {
			$lang = strtolower( substr( Polylang_Compat::current_lang(), 0, 2 ) );
		}
		$val      = self::points_to_currency( $pts );
		$val_txt  = ( $val > 0 && function_exists( 'wc_price' ) ) ? Plugin::clean_price_text( (string) wc_price( $val ) ) : '';
		$pts_num  = number_format_i18n( $pts );

		$title_map = array(
			'de' => "Sie sammeln +{$pts_num} Treuepunkte mit dieser Bestellung",
			'fr' => "Vous gagnez +{$pts_num} points de fidélité avec cette commande",
			'fa' => "با تکمیل این سفارش +{$pts_num} امتیاز وفاداری دریافت می‌کنید",
			'ar' => "تكسب +{$pts_num} نقطة ولاء مع هذا الطلب",
			'es' => "Ganas +{$pts_num} puntos de fidelidad con este pedido",
			'it' => "Guadagni +{$pts_num} punti fedeltà con questo ordine",
			'nl' => "Je verdient +{$pts_num} loyaliteitspunten bij deze bestelling",
			'en' => "You'll earn +{$pts_num} Loyalty Points with this order",
		);
		$sub_map   = array(
			'de' => '' !== $val_txt ? "Entspricht ca. {$val_txt} Rabatt-Guthaben für Ihren nächsten Einkauf." : 'Wird nach Zahlungseingang automatisch Ihrem Konto gutgeschrieben.',
			'fr' => '' !== $val_txt ? "Équivaut à environ {$val_txt} de réduction sur votre prochain achat." : 'Crédité automatiquement dès confirmation du paiement.',
			'fa' => '' !== $val_txt ? "معادل حدود {$val_txt} اعتبار تخفیف برای خرید بعدی شما." : 'بلافاصله پس از تایید پرداخت به حساب شما اضافه می‌شود.',
			'ar' => '' !== $val_txt ? "يعادل حوالي {$val_txt} رصيد خصم لطلبك القادم." : 'تضاف تلقائياً إلى حسابك بعد إتمام الدفع.',
			'es' => '' !== $val_txt ? "Equivale a aprox. {$val_txt} de descuento en tu próxima compra." : 'Se acredita automáticamente al confirmar el pago.',
			'it' => '' !== $val_txt ? "Equivale a circa {$val_txt} di credito sconto sul prossimo acquisto." : 'Accreditato automaticamente alla conferma del pagamento.',
			'nl' => '' !== $val_txt ? "Gelijk aan ca. {$val_txt} kortingstegoed voor je volgende bestelling." : 'Wordt automatisch bijgeschreven na betaling.',
			'en' => '' !== $val_txt ? "Worth approx. {$val_txt} in reward credit for your next purchase." : 'Automatically credited once payment is confirmed.',
		);

		$title = $title_map[ $lang ] ?? $title_map['en'];
		$sub   = $sub_map[ $lang ] ?? $sub_map['en'];
		$uid   = get_current_user_id();
		$bal_line = '';
		if ( $uid > 0 ) {
			$cur_bal  = self::get_user_balance( $uid );
			$new_bal  = $cur_bal + $pts;
			$bal_num  = number_format_i18n( $new_bal );
			$bal_map  = array(
				'de' => "Neuer Punktestand danach: {$bal_num}",
				'fr' => "Nouveau solde après achat : {$bal_num}",
				'fa' => "موجودی جدید پس از خرید: {$bal_num} امتیاز",
				'ar' => "رصيدك الجديد بعد الطلب: {$bal_num} نقطة",
				'es' => "Nuevo saldo tras el pedido: {$bal_num} pts",
				'it' => "Nuovo saldo dopo l'ordine: {$bal_num} pt",
				'nl' => "Nieuw saldo na bestelling: {$bal_num} pt",
				'en' => "New balance after order: {$bal_num} pts",
			);
			$bal_line = $bal_map[ $lang ] ?? $bal_map['en'];
		}

		self::$checkout_callout_rendered = true;
		ob_start();
		?>
		<div class="wsp-co-loyalty-callout" data-wsp-co-loyalty>
			<div class="wsp-co-loy-ico" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></div>
			<div class="wsp-co-loy-copy">
				<strong><?php echo esc_html( $title ); ?></strong>
				<small><?php echo esc_html( $sub ); ?></small>
				<?php if ( '' !== $bal_line ) : ?>
					<span class="wsp-co-loy-bal"><?php echo esc_html( $bal_line ); ?></span>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Output the Checkout Loyalty Points callout once below the order review summary.
	 */
	public static function render_checkout_points_callout(): void {
		if ( self::$checkout_callout_rendered ) {
			return;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo self::get_checkout_points_callout_html();
	}

	/**
	 * Fetch recent ledger transactions for a customer.
	 *
	 * @param int $user_id User ID.
	 * @param int $limit   Row limit.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_user_history( int $user_id, int $limit = 30 ): array {
		if ( $user_id <= 0 ) {
			return array();
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, points, balance_after, type, reference_id, note, created_at FROM {$table} WHERE user_id = %d ORDER BY id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$user_id,
				max( 1, min( 200, $limit ) )
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Fetch active (unused & unexpired) Loyalty Discount Vouchers belonging to a user.
	 *
	 * @param int $user_id User ID.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_user_vouchers( int $user_id ): array {
		if ( $user_id <= 0 || ! class_exists( '\WC_Coupon' ) ) {
			return array();
		}
		$ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 25,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_wsp_loyalty_user_id',
						'value' => (string) $user_id,
					),
				),
			)
		);

		$out    = array();
		$now_ts = time();
		foreach ( (array) $ids as $cid ) {
			try {
				$c = new \WC_Coupon( (int) $cid );
				if ( ! $c->get_id() ) {
					continue;
				}
				$limit = (int) $c->get_usage_limit();
				if ( $limit > 0 && (int) $c->get_usage_count() >= $limit ) {
					continue;
				}
				$exp = $c->get_date_expires();
				if ( $exp instanceof \DateTimeInterface && $exp->getTimestamp() < $now_ts ) {
					continue;
				}
				$out[] = array(
					'id'        => $c->get_id(),
					'code'      => $c->get_code(),
					'amount'    => (float) $c->get_amount(),
					'pts_used'  => (int) $c->get_meta( '_wsp_loyalty_points_used', true ),
					'expires'   => $exp instanceof \DateTimeInterface ? date_i18n( get_option( 'date_format' ), $exp->getTimestamp() ) : '',
				);
			} catch ( \Throwable $e ) {
				continue;
			}
		}
		return $out;
	}

	/**
	 * Core helper: Convert points into a personal single-use WooCommerce voucher + ledger entry + notification.
	 *
	 * @param int $user_id Customer ID.
	 * @param int $req_pts Requested points to redeem.
	 * @return array{ok: bool, message: string, status?: int, code?: string, discount_val?: float, new_bal?: int}
	 */
	private static function create_loyalty_voucher_for_user( int $user_id, int $req_pts ): array {
		if ( ! self::is_enabled() ) {
			return array( 'ok' => false, 'message' => __( 'Loyalty Points system is currently disabled.', 'wsp-elementor-product' ), 'status' => 400 );
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_redemption'] ?? 'yes' ) ) {
			return array( 'ok' => false, 'message' => __( 'Points redemption is currently disabled.', 'wsp-elementor-product' ), 'status' => 400 );
		}
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return array( 'ok' => false, 'message' => __( 'Account not found.', 'wsp-elementor-product' ), 'status' => 404 );
		}

		$balance = self::get_user_balance( $user_id );
		$min_pts = max( 1, (int) ( $cfg['min_redeem_points'] ?? 100 ) );
		$max_pts = max( $min_pts, (int) ( $cfg['max_redeem_points'] ?? 10000 ) );

		if ( $req_pts < $min_pts ) {
			return array(
				'ok'      => false,
				'message' => sprintf(
					/* translators: %d: minimum points required */
					__( 'Minimum redemption is %d points.', 'wsp-elementor-product' ),
					$min_pts
				),
				'status'  => 400,
			);
		}
		if ( $req_pts > $balance ) {
			return array( 'ok' => false, 'message' => __( 'You do not have enough loyalty points for this redemption.', 'wsp-elementor-product' ), 'status' => 400 );
		}
		if ( $req_pts > $max_pts ) {
			$req_pts = $max_pts;
		}

		$discount_val = self::points_to_currency( $req_pts );
		if ( $discount_val <= 0 ) {
			return array( 'ok' => false, 'message' => __( 'Invalid redemption amount.', 'wsp-elementor-product' ), 'status' => 400 );
		}

		$code = '';
		for ( $attempt = 0; $attempt < 6; $attempt++ ) {
			$candidate = 'LKD-PTS-' . strtoupper( wp_generate_password( 6, false, false ) );
			if ( ! wc_get_coupon_id_by_code( $candidate ) ) {
				$code = $candidate;
				break;
			}
		}
		if ( '' === $code ) {
			$code = 'LKD-PTS-' . strtoupper( substr( md5( uniqid( (string) $user_id, true ) ), 0, 7 ) );
		}

		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'fixed_cart' );
		$coupon->set_amount( $discount_val );
		$coupon->set_individual_use( false );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_email_restrictions( array_filter( array( strtolower( trim( (string) $user->user_email ) ) ) ) );
		$coupon->set_exclude_sale_items( 'yes' === ( $cfg['coupon_exclude_sale'] ?? 'no' ) );

		$min_spend = max( 0.0, (float) ( $cfg['coupon_min_spend'] ?? 0 ) );
		if ( $min_spend > 0 ) {
			$coupon->set_minimum_amount( (string) $min_spend );
		}

		$expiry_days = max( 0, (int) ( $cfg['coupon_expiry_days'] ?? 60 ) );
		if ( $expiry_days > 0 ) {
			$coupon->set_date_expires( time() + ( $expiry_days * DAY_IN_SECONDS ) );
		}

		$coupon->set_description(
			sprintf(
				/* translators: 1: points redeemed, 2: user email */
				__( 'Loyalty Reward Voucher (%1$d points) for %2$s', 'wsp-elementor-product' ),
				$req_pts,
				$user->user_email
			)
		);

		$coupon->update_meta_data( '_wsp_loyalty_coupon', '1' );
		$coupon->update_meta_data( '_wsp_loyalty_user_id', $user_id );
		$coupon->update_meta_data( '_wsp_loyalty_points_used', $req_pts );
		$coupon->update_meta_data( '_likadeo_badge_de', 'Treue-Gutschein' );
		$coupon->update_meta_data( '_likadeo_badge_fr', 'Bon Fidélité' );
		$coupon->update_meta_data( '_likadeo_badge_fa', 'کد تخفیف وفاداری' );

		$coupon_id = $coupon->save();
		if ( ! $coupon_id ) {
			return array( 'ok' => false, 'message' => __( 'Could not generate discount voucher. Please try again.', 'wsp-elementor-product' ), 'status' => 500 );
		}

		$new_bal = self::add_ledger_entry(
			$user_id,
			-$req_pts,
			'redeem_coupon',
			(int) $coupon_id,
			sprintf(
				/* translators: 1: coupon code, 2: formatted discount value */
				__( 'Redeemed for voucher %1$s (%2$s)', 'wsp-elementor-product' ),
				$code,
				Plugin::clean_price_text( (string) wc_price( $discount_val ) )
			)
		);

		if ( function_exists( 'likadeo_flush_coupon_cache' ) ) {
			likadeo_flush_coupon_cache( $user_id );
		}

		if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			Loyalty_Notifications::notify_points_event(
				$user_id,
				array(
					'type'          => 'redeem_coupon',
					'points_delta'  => -$req_pts,
					'new_balance'   => (int) $new_bal,
					'coupon_code'   => $code,
					'coupon_amount' => $discount_val,
					'reason'        => sprintf(
						/* translators: 1: coupon code, 2: formatted discount value */
						__( 'Redeemed for voucher %1$s (%2$s)', 'wsp-elementor-product' ),
						$code,
						Plugin::clean_price_text( (string) wc_price( $discount_val ) )
					),
				)
			);
		}

		return array(
			'ok'           => true,
			'message'      => sprintf(
				/* translators: 1: coupon code, 2: formatted value */
				__( 'Success! Your personal discount code %1$s (%2$s) is ready.', 'wsp-elementor-product' ),
				$code,
				Plugin::clean_price_text( (string) wc_price( $discount_val ) )
			),
			'code'         => $code,
			'discount_val' => $discount_val,
			'new_bal'      => (int) $new_bal,
		);
	}

	/**
	 * AJAX: Redeem customer loyalty points into a personal single-use WooCommerce discount coupon.
	 */
	public static function ajax_redeem_points(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		Polylang_Compat::maybe_reload_domain();

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please log in to redeem your points.', 'wsp-elementor-product' ) ), 401 );
		}

		$user_id = get_current_user_id();
		$req_pts = isset( $_POST['points'] ) ? absint( wp_unslash( $_POST['points'] ) ) : 0;
		$res     = self::create_loyalty_voucher_for_user( $user_id, $req_pts );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( array( 'message' => (string) $res['message'] ), (int) ( $res['status'] ?? 400 ) );
		}

		$new_bal = (int) ( $res['new_bal'] ?? 0 );
		ob_start();
		self::render_vouchers_list_markup( self::get_user_vouchers( $user_id ) );
		$vouchers_html = (string) ob_get_clean();

		ob_start();
		self::render_history_table_markup( self::get_user_history( $user_id, 30 ) );
		$history_html = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'message'           => (string) $res['message'],
				'coupon_code'       => (string) $res['code'],
				'new_balance'       => $new_bal,
				'new_balance_fmt'   => number_format_i18n( $new_bal ),
				'cash_value_html'   => Plugin::clean_price_text( (string) wc_price( self::points_to_currency( $new_bal ) ) ),
				'vouchers_html'     => $vouchers_html,
				'history_html'      => $history_html,
				'dash_card_html'    => self::get_dashboard_card_html( $user_id ),
			)
		);
	}

	/**
	 * AJAX: 1-Click Instant Cart Points Redemption — creates voucher & applies it directly to active Cart.
	 */
	public static function ajax_cart_instant_redeem(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		Polylang_Compat::maybe_reload_domain();

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please log in to redeem your points.', 'wsp-elementor-product' ) ), 401 );
		}
		if ( function_exists( 'wc_load_cart' ) && ! WC()->cart ) {
			wc_load_cart();
		}
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_error( array( 'message' => __( 'Your cart is currently empty.', 'wsp-elementor-product' ) ), 400 );
		}

		$user_id = get_current_user_id();
		$req_pts = isset( $_POST['points'] ) ? absint( wp_unslash( $_POST['points'] ) ) : 0;
		$res     = self::create_loyalty_voucher_for_user( $user_id, $req_pts );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( array( 'message' => (string) $res['message'] ), (int) ( $res['status'] ?? 400 ) );
		}

		$code    = (string) $res['code'];
		$applied = WC()->cart->apply_coupon( $code );
		if ( ! $applied ) {
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$err = ! empty( $notices[0]['notice'] ) ? wp_strip_all_tags( $notices[0]['notice'] ) : __( 'Voucher created, apply code manually at checkout: ', 'wsp-elementor-product' ) . $code;
			wp_send_json_error( array( 'message' => $err ), 400 );
		}

		WC()->cart->calculate_totals();
		wp_send_json_success(
			array(
				'coupon_code' => $code,
				'message'     => sprintf(
					/* translators: 1: coupon code, 2: formatted discount value */
					__( 'Applied %1$s (%2$s off) to your cart!', 'wsp-elementor-product' ),
					$code,
					Plugin::clean_price_text( (string) wc_price( (float) $res['discount_val'] ) )
				),
			)
		);
	}

	/**
	 * AJAX: Apply a customer's earned Loyalty Voucher directly to their active WooCommerce Cart.
	 */
	public static function ajax_apply_coupon(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		Polylang_Compat::maybe_reload_domain();

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please log in first.', 'wsp-elementor-product' ) ), 401 );
		}
		$code = isset( $_POST['code'] ) ? wc_format_coupon_code( wp_unslash( $_POST['code'] ) ) : '';
		if ( '' === $code ) {
			wp_send_json_error( array( 'message' => __( 'Missing voucher code.', 'wsp-elementor-product' ) ), 400 );
		}

		$user_id = get_current_user_id();
		$cid     = wc_get_coupon_id_by_code( $code );
		if ( ! $cid ) {
			wp_send_json_error( array( 'message' => __( 'Voucher not found.', 'wsp-elementor-product' ) ), 404 );
		}
		$coupon = new \WC_Coupon( $cid );
		if ( (int) $coupon->get_meta( '_wsp_loyalty_user_id', true ) !== $user_id ) {
			wp_send_json_error( array( 'message' => __( 'This voucher belongs to another account.', 'wsp-elementor-product' ) ), 403 );
		}

		if ( function_exists( 'wc_load_cart' ) && ! WC()->cart ) {
			wc_load_cart();
		}
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Your cart is currently empty. Add an item first, or copy the code to use at checkout.', 'wsp-elementor-product' ),
				),
				400
			);
		}

		$applied = WC()->cart->apply_coupon( $code );
		if ( ! $applied ) {
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$err = ! empty( $notices[0]['notice'] ) ? wp_strip_all_tags( $notices[0]['notice'] ) : __( 'Coupon could not be applied to your cart.', 'wsp-elementor-product' );
			wp_send_json_error( array( 'message' => $err ), 400 );
		}

		WC()->cart->calculate_totals();
		wp_send_json_success(
			array(
				'message'  => sprintf(
					/* translators: %s: coupon code */
					__( 'Voucher %s applied to your cart!', 'wsp-elementor-product' ),
					$code
				),
				'cart_url' => wc_get_cart_url(),
			)
		);
	}

	/**
	 * AJAX: Return full rendered Loyalty Portal HTML for Likadeo/theme tab recovery fallback.
	 */
	public static function ajax_get_loyalty_portal(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		Polylang_Compat::maybe_reload_domain();

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in to view your Loyalty Points and Rewards.', 'wsp-elementor-product' ) ), 401 );
		}
		if ( ! self::is_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Loyalty Points system is currently disabled.', 'wsp-elementor-product' ) ), 400 );
		}

		ob_start();
		self::render_account_endpoint();
		$html = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'html'    => $html,
				'balance' => self::get_user_balance( get_current_user_id() ),
			)
		);
	}

	/**
	 * Render full Loyalty & Points Hub inside My Account -> Points & Rewards endpoint (and shortcode).
	 */
	public static function render_account_endpoint(): void {
		if ( ! is_user_logged_in() ) {
			echo '<p>' . esc_html__( 'Please sign in to view your Loyalty Points and Rewards.', 'wsp-elementor-product' ) . '</p>';
			return;
		}
		$is_ajax_frag = wp_doing_ajax() || ! empty( $_GET['likadeo_tab_ajax'] ) || ! empty( $_GET['wsp_acc_ajax'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			if ( ! $is_ajax_frag ) {
				Plugin::print_inline_css_once();
			}
		} else {
			wp_enqueue_style( 'wsp-frontend' );
			wp_enqueue_script( 'wsp-frontend' );
		}

		$user_id  = get_current_user_id();
		$cfg      = self::get_config();
		$balance  = self::get_user_balance( $user_id );
		$cash_val = self::points_to_currency( $balance );
		$tier     = self::get_user_tier_info( $user_id );
		$min_pts  = max( 1, (int) ( $cfg['min_redeem_points'] ?? 100 ) );
		$max_pts  = min( $balance, max( $min_pts, (int) ( $cfg['max_redeem_points'] ?? 10000 ) ) );
		$vouchers = self::get_user_vouchers( $user_id );
		$history  = self::get_user_history( $user_id, 30 );
		$unit     = max( 1, (int) ( $cfg['redeem_points_unit'] ?? 100 ) );
		$uval     = max( 0.0, (float) ( $cfg['redeem_currency_value'] ?? 5.0 ) );

		$can_redeem_sys = ( 'yes' === ( $cfg['enable_redemption'] ?? 'yes' ) );
		$pts_unit_lbl   = self::get_ui_text( 'points_unit' );
		$pts_short_lbl  = self::get_ui_text( 'points_short' );

		$preset_vals = array_unique( array_filter( array( $min_pts, $min_pts * 2, $min_pts * 5, $max_pts ) ) );
		?>
		<div class="wsp-loyalty-portal <?php echo is_rtl() ? 'wsp-is-rtl' : ''; ?>" data-wsp-loyalty-portal data-unit="<?php echo absint( $unit ); ?>" data-uval="<?php echo esc_attr( (string) $uval ); ?>" data-min="<?php echo absint( $min_pts ); ?>">
			<div class="wsp-loyalty-hero">
				<div class="wsp-loyalty-hero-main">
					<span class="wsp-loyalty-eyebrow"><?php echo esc_html( self::get_ui_text( 'balance_title' ) ); ?></span>
					<div class="wsp-loyalty-balance-row">
						<strong class="wsp-loyalty-big-pts" data-wsp-loyalty-balance><?php echo esc_html( number_format_i18n( $balance ) ); ?></strong>
						<span class="wsp-loyalty-pts-unit"><?php echo esc_html( $pts_unit_lbl ); ?></span>
					</div>
					<?php if ( $can_redeem_sys ) : ?>
						<p class="wsp-loyalty-cash-worth">
							<?php
							printf(
								/* translators: %s: formatted currency value */
								esc_html__( 'Redeemable value: %s', 'wsp-elementor-product' ),
								'<strong data-wsp-loyalty-worth>' . wp_kses_post( wc_price( $cash_val ) ) . '</strong>'
							);
							?>
						</p>
					<?php endif; ?>
				</div>

				<?php if ( ! empty( $tier['enabled'] ) ) : ?>
					<div class="wsp-loyalty-tier-card">
						<div class="wsp-loyalty-tier-top">
							<span class="wsp-loyalty-tier-badge" style="--wsp-tier-color: <?php echo esc_attr( $tier['color'] ); ?>;">
								<svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg> <?php echo esc_html( $tier['name'] ); ?>
							</span>
							<span class="wsp-loyalty-tier-mult">
								<?php
								printf(
									/* translators: %s: multiplier like 1.5 */
									esc_html__( '%sx Earn Rate', 'wsp-elementor-product' ),
									esc_html( (string) $tier['multiplier'] )
								);
								?>
							</span>
						</div>
						<div class="wsp-loyalty-tier-bar">
							<span style="width: <?php echo absint( $tier['progress_pct'] ); ?>%;"></span>
						</div>
						<div class="wsp-loyalty-tier-foot">
							<?php if ( '' !== $tier['next_name'] ) : ?>
								<span>
									<?php
									printf(
										/* translators: 1: points needed, 2: next tier name */
										esc_html__( '%1$s lifetime pts to reach %2$s', 'wsp-elementor-product' ),
										esc_html( number_format_i18n( (int) $tier['pts_to_next'] ) ),
										'<strong>' . esc_html( $tier['next_name'] ) . '</strong>'
									);
									?>
								</span>
							<?php else : ?>
								<span><?php esc_html_e( 'Top VIP Tier Unlocked — Maximum Rewards Active!', 'wsp-elementor-product' ); ?></span>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<div class="wsp-loyalty-grid-2">
				<?php if ( $can_redeem_sys ) : ?>
					<div class="wsp-loyalty-card">
						<h3><?php echo esc_html( self::get_ui_text( 'redeem_title' ) ); ?></h3>
						<p class="wsp-loyalty-sub">
							<?php
							printf(
								/* translators: 1: points unit, 2: currency value */
								esc_html__( 'Exchange rate: %1$s pts = %2$s off your next order.', 'wsp-elementor-product' ),
								esc_html( number_format_i18n( $unit ) ),
								wp_kses_post( wc_price( $uval ) )
							);
							?>
						</p>

						<?php if ( $balance >= $min_pts ) : ?>
							<div class="wsp-loyalty-presets">
								<?php foreach ( $preset_vals as $pv ) : ?>
									<?php if ( $pv >= $min_pts && $pv <= $balance ) : ?>
										<button type="button" class="wsp-loyalty-preset-btn" data-wsp-redeem-preset="<?php echo absint( $pv ); ?>">
											<?php echo esc_html( number_format_i18n( $pv ) ); ?> <?php echo esc_html( $pts_short_lbl ); ?>
											<span>(<?php echo wp_kses_post( wc_price( self::points_to_currency( $pv ) ) ); ?>)</span>
										</button>
									<?php endif; ?>
								<?php endforeach; ?>
							</div>

							<div class="wsp-loyalty-redeem-form">
								<input
									type="number"
									class="wsp-loyalty-redeem-input"
									min="<?php echo absint( $min_pts ); ?>"
									max="<?php echo absint( $max_pts ); ?>"
									step="10"
									value="<?php echo absint( min( $min_pts, $balance ) ); ?>"
									data-wsp-redeem-input
									aria-label="<?php esc_attr_e( 'Points to redeem', 'wsp-elementor-product' ); ?>"
								/>
								<button type="button" class="wsp-loyalty-redeem-btn" data-wsp-redeem-submit>
									<?php echo esc_html( self::get_ui_text( 'redeem_btn' ) ); ?>
								</button>
							</div>
							<div class="wsp-loyalty-redeem-preview" data-wsp-redeem-preview></div>
							<div class="wsp-loyalty-ajax-msg" data-wsp-loyalty-msg hidden></div>
						<?php else : ?>
							<div class="wsp-loyalty-empty-redeem">
								<?php
								printf(
									/* translators: 1: minimum points, 2: remaining points */
									esc_html__( 'Collect at least %1$s points to unlock your first reward voucher (%2$s more needed).', 'wsp-elementor-product' ),
									'<strong>' . esc_html( number_format_i18n( $min_pts ) ) . '</strong>',
									'<strong>' . esc_html( number_format_i18n( max( 0, $min_pts - $balance ) ) ) . '</strong>'
								);
								?>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<div class="wsp-loyalty-card">
					<h3><?php echo esc_html( self::get_ui_text( 'earn_ways_title' ) ); ?></h3>
					<ul class="wsp-loyalty-earn-ways">
						<?php if ( 'yes' === ( $cfg['enable_purchase_points'] ?? 'yes' ) ) : ?>
							<li>
								<span><?php esc_html_e( 'Shop & Order', 'wsp-elementor-product' ); ?></span>
								<strong>
									<?php
									printf(
										/* translators: 1: rate, 2: currency step */
										esc_html__( '+%1$s pt per %2$s', 'wsp-elementor-product' ),
										esc_html( (string) ( $cfg['earn_rate'] ?? 1 ) ),
										wp_kses_post( wc_price( (float) ( $cfg['earn_currency_step'] ?? 1 ) ) )
									);
									?>
								</strong>
							</li>
						<?php endif; ?>
						<?php if ( 'yes' === ( $cfg['enable_first_order_bonus'] ?? 'yes' ) && (int) ( $cfg['first_order_bonus'] ?? 0 ) > 0 ) : ?>
							<li>
								<span><?php esc_html_e( 'First Order Bonus', 'wsp-elementor-product' ); ?></span>
								<strong>+<?php echo esc_html( number_format_i18n( (int) $cfg['first_order_bonus'] ) ); ?> <?php echo esc_html( $pts_short_lbl ); ?></strong>
							</li>
						<?php endif; ?>
						<?php if ( 'yes' === ( $cfg['enable_review_bonus'] ?? 'yes' ) && (int) ( $cfg['review_bonus'] ?? 0 ) > 0 ) : ?>
							<li>
								<span><?php esc_html_e( 'Approved Product Review', 'wsp-elementor-product' ); ?></span>
								<strong>+<?php echo esc_html( number_format_i18n( (int) $cfg['review_bonus'] ) ); ?> <?php echo esc_html( $pts_short_lbl ); ?></strong>
							</li>
						<?php endif; ?>
						<?php if ( 'yes' === ( $cfg['enable_review_media_bonus'] ?? 'yes' ) && (int) ( $cfg['review_media_bonus'] ?? 0 ) > 0 ) : ?>
							<li>
								<span><?php esc_html_e( 'Photo / Video on Review', 'wsp-elementor-product' ); ?></span>
								<strong>+<?php echo esc_html( number_format_i18n( (int) $cfg['review_media_bonus'] ) ); ?> <?php echo esc_html( $pts_short_lbl ); ?></strong>
							</li>
						<?php endif; ?>
						<?php if ( 'yes' === ( $cfg['enable_signup_bonus'] ?? 'yes' ) && (int) ( $cfg['signup_bonus'] ?? 0 ) > 0 ) : ?>
							<li>
								<span><?php esc_html_e( 'Account Sign-Up Bonus', 'wsp-elementor-product' ); ?></span>
								<strong>+<?php echo esc_html( number_format_i18n( (int) $cfg['signup_bonus'] ) ); ?> <?php echo esc_html( $pts_short_lbl ); ?></strong>
							</li>
						<?php endif; ?>
						<?php if ( 'yes' === ( $cfg['enable_referral_bonus'] ?? 'yes' ) && (int) ( $cfg['referral_inviter_bonus'] ?? 0 ) > 0 ) : ?>
							<li>
								<span><?php esc_html_e( 'Invite a Friend (Referral)', 'wsp-elementor-product' ); ?></span>
								<strong>+<?php echo esc_html( number_format_i18n( (int) $cfg['referral_inviter_bonus'] ) ); ?> <?php echo esc_html( $pts_short_lbl ); ?></strong>
							</li>
						<?php endif; ?>
						<?php if ( 'yes' === ( $cfg['enable_birthday_bonus'] ?? 'yes' ) && (int) ( $cfg['birthday_bonus'] ?? 0 ) > 0 ) : ?>
							<li>
								<span><?php esc_html_e( 'Birthday Club Gift', 'wsp-elementor-product' ); ?></span>
								<strong>+<?php echo esc_html( number_format_i18n( (int) $cfg['birthday_bonus'] ) ); ?> <?php echo esc_html( $pts_short_lbl ); ?></strong>
							</li>
						<?php endif; ?>
					</ul>
				</div>
			</div>

			<?php
			$ref_enabled  = ( 'yes' === ( $cfg['enable_referral_bonus'] ?? 'yes' ) );
			$bday_enabled = ( 'yes' === ( $cfg['enable_birthday_bonus'] ?? 'yes' ) );
			if ( $ref_enabled || $bday_enabled ) :
				$ref_url    = $ref_enabled ? self::get_user_referral_url( $user_id ) : '';
				$ref_stats  = $ref_enabled ? self::get_user_referral_stats( $user_id ) : array( 'invited' => 0, 'points' => 0 );
				$saved_bday = (string) get_user_meta( $user_id, self::META_BIRTHDAY, true );
				$b_parts    = '' !== $saved_bday ? explode( '-', $saved_bday ) : array();
				$b_month    = isset( $b_parts[0] ) ? (int) $b_parts[0] : 0;
				$b_day      = isset( $b_parts[1] ) ? (int) $b_parts[1] : 0;
				?>
				<div class="wsp-loyalty-grid-2">
					<?php if ( $ref_enabled ) : ?>
						<div class="wsp-loyalty-card">
							<h3><?php esc_html_e( 'Invite Friends & Earn Points', 'wsp-elementor-product' ); ?></h3>
							<p class="wsp-loyalty-sub">
								<?php
								printf(
									/* translators: 1: inviter bonus, 2: friend bonus */
									esc_html__( 'Share your personal link: earn +%1$s pts when your friend joins/orders, and they get +%2$s pts!', 'wsp-elementor-product' ),
									esc_html( number_format_i18n( (int) ( $cfg['referral_inviter_bonus'] ?? 100 ) ) ),
									esc_html( number_format_i18n( (int) ( $cfg['referral_friend_bonus'] ?? 50 ) ) )
								);
								?>
							</p>
							<div class="wsp-loyalty-redeem-form">
								<input type="text" readonly class="wsp-loyalty-redeem-input" style="font-size:12.5px;" value="<?php echo esc_attr( $ref_url ); ?>" data-wsp-ref-input onclick="this.select();" />
								<button type="button" class="wsp-loyalty-redeem-btn" data-wsp-copy-voucher="<?php echo esc_attr( $ref_url ); ?>">
									<?php esc_html_e( 'Copy Link', 'wsp-elementor-product' ); ?>
								</button>
							</div>
							<div class="wsp-loyalty-ref-stats">
								<span><?php echo esc_html( sprintf( __( 'Friends Invited: %s', 'wsp-elementor-product' ), number_format_i18n( $ref_stats['invited'] ) ) ); ?></span>
								<span><?php echo esc_html( sprintf( __( 'Referral Points Earned: +%s', 'wsp-elementor-product' ), number_format_i18n( $ref_stats['points'] ) ) ); ?></span>
							</div>
						</div>
					<?php endif; ?>

					<?php if ( $bday_enabled ) : ?>
						<div class="wsp-loyalty-card" data-wsp-bday-card>
							<h3><?php esc_html_e( 'Birthday Club Reward', 'wsp-elementor-product' ); ?></h3>
							<p class="wsp-loyalty-sub">
								<?php
								printf(
									/* translators: %s: birthday bonus pts */
									esc_html__( 'Save your birth month & day to automatically receive +%s gift points every year on your birthday!', 'wsp-elementor-product' ),
									esc_html( number_format_i18n( (int) ( $cfg['birthday_bonus'] ?? 100 ) ) )
								);
								?>
							</p>
							<div class="wsp-loyalty-bday-row">
								<select data-wsp-bday-month aria-label="<?php esc_attr_e( 'Birth Month', 'wsp-elementor-product' ); ?>">
									<option value="0"><?php esc_html_e( 'Month', 'wsp-elementor-product' ); ?></option>
									<?php for ( $m = 1; $m <= 12; $m++ ) : ?>
										<option value="<?php echo absint( $m ); ?>" <?php selected( $b_month, $m ); ?>><?php echo esc_html( date_i18n( 'F', mktime( 0, 0, 0, $m, 10 ) ) ); ?></option>
									<?php endfor; ?>
								</select>
								<select data-wsp-bday-day aria-label="<?php esc_attr_e( 'Birth Day', 'wsp-elementor-product' ); ?>">
									<option value="0"><?php esc_html_e( 'Day', 'wsp-elementor-product' ); ?></option>
									<?php for ( $d = 1; $d <= 31; $d++ ) : ?>
										<option value="<?php echo absint( $d ); ?>" <?php selected( $b_day, $d ); ?>><?php echo absint( $d ); ?></option>
									<?php endfor; ?>
								</select>
								<button type="button" class="wsp-loyalty-redeem-btn" data-wsp-bday-save>
									<?php echo '' !== $saved_bday ? esc_html__( 'Update', 'wsp-elementor-product' ) : esc_html__( 'Save Birthday', 'wsp-elementor-product' ); ?>
								</button>
							</div>
							<div class="wsp-loyalty-ajax-msg" data-wsp-bday-msg hidden></div>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php if ( $can_redeem_sys || ! empty( $vouchers ) ) : ?>
				<div class="wsp-loyalty-card" data-wsp-vouchers-wrap>
					<h3><?php echo esc_html( self::get_ui_text( 'vouchers_title' ) ); ?></h3>
					<div data-wsp-vouchers-list>
						<?php self::render_vouchers_list_markup( $vouchers ); ?>
					</div>
				</div>
			<?php endif; ?>

			<div class="wsp-loyalty-card">
				<h3><?php echo esc_html( self::get_ui_text( 'history_title' ) ); ?></h3>
				<div data-wsp-history-wrap>
					<?php self::render_history_table_markup( $history ); ?>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render active user reward vouchers list.
	 *
	 * @param array<int, array<string, mixed>> $vouchers Vouchers array.
	 */
	private static function render_vouchers_list_markup( array $vouchers ): void {
		if ( empty( $vouchers ) ) {
			echo '<p class="wsp-loyalty-muted">' . esc_html__( 'No active loyalty vouchers yet. Convert your points above whenever you are ready!', 'wsp-elementor-product' ) . '</p>';
			return;
		}
		echo '<div class="wsp-loyalty-vouchers-grid">';
		foreach ( $vouchers as $v ) {
			?>
			<div class="wsp-loyalty-voucher-tile">
				<div class="wsp-loyalty-voucher-top">
					<strong><?php echo wp_kses_post( wc_price( (float) $v['amount'] ) ); ?> <?php esc_html_e( 'OFF', 'wsp-elementor-product' ); ?></strong>
					<?php if ( '' !== (string) $v['expires'] ) : ?>
						<span><?php echo esc_html( sprintf( __( 'Expires %s', 'wsp-elementor-product' ), $v['expires'] ) ); ?></span>
					<?php endif; ?>
				</div>
				<div class="wsp-loyalty-voucher-code-row">
					<code><?php echo esc_html( (string) $v['code'] ); ?></code>
					<button type="button" class="wsp-loyalty-mini-btn" data-wsp-copy-voucher="<?php echo esc_attr( (string) $v['code'] ); ?>">
						<?php esc_html_e( 'Copy', 'wsp-elementor-product' ); ?>
					</button>
					<button type="button" class="wsp-loyalty-mini-btn is-gold" data-wsp-apply-voucher="<?php echo esc_attr( (string) $v['code'] ); ?>">
						<?php esc_html_e( 'Apply to Cart', 'wsp-elementor-product' ); ?>
					</button>
				</div>
			</div>
			<?php
		}
		echo '</div>';
	}

	/**
	 * Render points ledger history table.
	 *
	 * @param array<int, array<string, mixed>> $history Ledger rows.
	 */
	private static function render_history_table_markup( array $history ): void {
		if ( empty( $history ) ) {
			echo '<p class="wsp-loyalty-muted">' . esc_html__( 'No points activity recorded yet. Place an order or share a product review to earn your first points!', 'wsp-elementor-product' ) . '</p>';
			return;
		}
		?>
		<div class="wsp-loyalty-table-scroll">
			<table class="wsp-loyalty-history-table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Date', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Activity', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Balance', 'wsp-elementor-product' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $history as $row ) : ?>
						<?php
						$pts      = (int) ( $row['points'] ?? 0 );
						$cls      = $pts >= 0 ? 'is-plus' : 'is-minus';
						$note_txt = trim( (string) ( $row['note'] ?? '' ) );
						if ( '' === $note_txt ) {
							$note_txt = 'admin_adjust' === (string) ( $row['type'] ?? '' )
								? __( 'Points Adjustment', 'wsp-elementor-product' )
								: ucfirst( str_replace( '_', ' ', (string) ( $row['type'] ?? '' ) ) );
						}
						?>
						<tr>
							<td data-label="<?php esc_attr_e( 'Date', 'wsp-elementor-product' ); ?>"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $row['created_at'] ) ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Activity', 'wsp-elementor-product' ); ?>"><?php echo esc_html( $note_txt ); ?></td>
							<td data-label="<?php esc_attr_e( 'Points', 'wsp-elementor-product' ); ?>" class="<?php echo esc_attr( $cls ); ?>"><?php echo esc_html( ( $pts >= 0 ? '+' : '' ) . number_format_i18n( $pts ) ); ?></td>
							<td data-label="<?php esc_attr_e( 'Balance', 'wsp-elementor-product' ); ?>"><?php echo esc_html( number_format_i18n( (int) ( $row['balance_after'] ?? 0 ) ) ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Build the sleek compact Loyalty Summary Card HTML used on BOTH standard WooCommerce/WoodMart
	 * My Account Dashboard AND Likadeo Luxury Dashboard overview.
	 *
	 * @param int $user_id Customer ID.
	 */
	public static function get_dashboard_card_html( int $user_id ): string {
		if ( $user_id <= 0 ) {
			return '';
		}
		$balance    = self::get_user_balance( $user_id );
		$worth      = self::points_to_currency( $balance );
		$tier       = self::get_user_tier_info( $user_id );
		$ep_url     = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( self::ENDPOINT ) : home_url( '/' );
		$cfg        = self::get_config();
		$min_pts    = max( 1, (int) ( $cfg['min_redeem_points'] ?? 100 ) );
		$can_redeem = ( 'yes' === ( $cfg['enable_redemption'] ?? 'yes' ) ) && ( $balance >= $min_pts );
		$show_worth = ( 'yes' === ( $cfg['enable_redemption'] ?? 'yes' ) );

		ob_start();
		?>
		<div class="wsp-loyalty-dash-card <?php echo is_rtl() ? 'wsp-is-rtl' : ''; ?>" data-wsp-loyalty-dash-card>
			<div class="wsp-loyalty-dash-left">
				<div class="wsp-loyalty-dash-eyebrow">
					<span class="wsp-loyalty-star" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
					<span><?php echo esc_html( self::get_endpoint_label() ); ?></span>
					<?php if ( ! empty( $tier['enabled'] ) ) : ?>
						<span class="wsp-loyalty-dash-tier" style="--wsp-tier-color: <?php echo esc_attr( $tier['color'] ); ?>;">
							<?php echo esc_html( $tier['name'] ); ?>
						</span>
					<?php endif; ?>
				</div>
				<div class="wsp-loyalty-dash-balance">
					<strong data-wsp-loyalty-balance><?php echo esc_html( number_format_i18n( $balance ) ); ?></strong>
					<span><?php echo esc_html( self::get_ui_text( 'points_unit' ) ); ?></span>
					<?php if ( $show_worth ) : ?>
						<em>· <?php echo esc_html( sprintf( __( 'Worth %s', 'wsp-elementor-product' ), Plugin::clean_price_text( (string) wc_price( $worth ) ) ) ); ?></em>
					<?php endif; ?>
				</div>
				<?php if ( ! empty( $tier['enabled'] ) && '' !== $tier['next_name'] ) : ?>
					<div class="wsp-loyalty-dash-progress">
						<div class="wsp-loyalty-dash-track"><span style="width: <?php echo absint( $tier['progress_pct'] ); ?>%;"></span></div>
						<small>
							<?php
							printf(
								/* translators: 1: points remaining, 2: next tier name */
								esc_html__( '%1$s pts to %2$s', 'wsp-elementor-product' ),
								esc_html( number_format_i18n( (int) $tier['pts_to_next'] ) ),
								esc_html( $tier['next_name'] )
							);
							?>
						</small>
					</div>
				<?php endif; ?>
			</div>
			<div class="wsp-loyalty-dash-actions">
				<a
					href="<?php echo esc_url( $ep_url ); ?>"
					class="wsp-loyalty-dash-btn wsp-acc-tab-trigger"
					data-endpoint="<?php echo esc_attr( self::ENDPOINT ); ?>"
					data-wsp-open-loyalty-tab="<?php echo esc_attr( self::ENDPOINT ); ?>"
				>
					<?php echo esc_html( $can_redeem ? self::get_ui_text( 'dash_redeem_btn' ) : self::get_ui_text( 'dash_view_btn' ) ); ?>
				</a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render dashboard card on standard WooCommerce / WoodMart My Account Dashboard.
	 */
	public static function render_standard_dashboard_card(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_dashboard_card'] ?? 'yes' ) ) {
			return;
		}
		if ( ( class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) && Account_Dashboard::was_rendered() )
			|| ( function_exists( 'likadeo_dashboard_was_rendered' ) && likadeo_dashboard_was_rendered() ) ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			Plugin::print_inline_css_once();
		}
		echo self::get_dashboard_card_html( get_current_user_id() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Automatically bridge legacy Likadeo Custom Account Dashboard snippet (if active on page)
	 * so the Loyalty Stat Box, Dashboard Loyalty Card, AND `loyalty-points` AJAX tab
	 * still mount cleanly. When Veltron Commerce's native Account_Dashboard renders,
	 * everything is already rendered natively SSR without needing DOM cloning!
	 */
	public static function maybe_print_likadeo_dashboard_bridge(): void {
		if ( ! is_user_logged_in() ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) && Account_Dashboard::was_rendered() ) {
			return;
		}
		$likadeo_active = function_exists( 'likadeo_dashboard_was_rendered' ) && likadeo_dashboard_was_rendered();
		if ( ! $likadeo_active ) {
			return;
		}

		$cfg       = self::get_config();
		$show_card = ( 'yes' === ( $cfg['show_dashboard_card'] ?? 'yes' ) );
		$show_stat = ( 'yes' === ( $cfg['show_likadeo_stat'] ?? 'yes' ) );
		$show_tab  = ( 'yes' === ( $cfg['show_account_tab'] ?? 'yes' ) );
		if ( ! $show_card && ! $show_stat && ! $show_tab ) {
			return;
		}

		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			Plugin::print_inline_css_once();
		}

		$user_id      = get_current_user_id();
		$balance      = self::get_user_balance( $user_id );
		$balance_fmt  = number_format_i18n( $balance );
		$pts_unit_lbl = self::get_ui_text( 'points_unit' );
		$card         = $show_card ? self::get_dashboard_card_html( $user_id ) : '';
		$ajax_url     = Polylang_Compat::get_ajax_url();
		$ajax_nonce   = wp_create_nonce( 'wsp_ajax_nonce' );
		$lang_slug    = Polylang_Compat::current_lang();
		?>
		<?php if ( $show_card ) : ?>
			<template id="wsp-likadeo-loyalty-card-tpl"><?php echo $card; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></template>
		<?php endif; ?>
		<?php if ( $show_stat ) : ?>
			<template id="wsp-likadeo-loyalty-stat-tpl">
				<div class="likadeo-acc-stat-box wsp-likadeo-stat-box" data-wsp-likadeo-stat data-wsp-open-loyalty-tab="<?php echo esc_attr( self::ENDPOINT ); ?>">
					<span class="likadeo-acc-stat-val" data-wsp-loyalty-balance><?php echo esc_html( $balance_fmt ); ?></span>
					<span class="likadeo-acc-stat-lbl"><?php echo esc_html( $pts_unit_lbl ); ?></span>
				</div>
			</template>
		<?php endif; ?>
		<script>
		(function($){
			if (!$) { return; }
			var wspPtsFmt = <?php echo wp_json_encode( $balance_fmt ); ?>;
			var wspPtsLbl = <?php echo wp_json_encode( $pts_unit_lbl ); ?>;
			var wspAjaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
			var wspNonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;
			var wspLang = <?php echo wp_json_encode( $lang_slug ); ?>;
			var wspEndpoint = <?php echo wp_json_encode( self::ENDPOINT ); ?>;
			var wspPortalFetching = false;

			function mountLikadeoLoyalty() {
				var $stats = $('.likadeo-acc-stats-row');
				if ($stats.length && !$stats.find('[data-wsp-likadeo-stat]').length) {
					var $sibling = $stats.children('.likadeo-acc-stat-box, div').first();
					if ($sibling.length && $sibling.children().length >= 2) {
						var $cloned = $sibling.clone();
						$cloned.addClass('wsp-likadeo-stat-box').attr('data-wsp-likadeo-stat', '1').attr('data-wsp-open-loyalty-tab', wspEndpoint);
						var $kids = $cloned.children();
						$kids.eq(0).attr('data-wsp-loyalty-balance', '1').text(wspPtsFmt);
						$kids.eq(1).text(wspPtsLbl);
						$stats.append($cloned);
						$stats.addClass('wsp-has-4-stats');
					} else {
						var statTpl = document.getElementById('wsp-likadeo-loyalty-stat-tpl');
						if (statTpl && statTpl.innerHTML) {
							$stats.append(statTpl.innerHTML);
							$stats.addClass('wsp-has-4-stats');
						}
					}
				}
				var $overview = $('.likadeo-dashboard-overview-view');
				if ($overview.length && !$overview.find('[data-wsp-loyalty-dash-card]').length) {
					var cardTpl = document.getElementById('wsp-likadeo-loyalty-card-tpl');
					if (cardTpl && cardTpl.innerHTML) {
						var $vip = $overview.find('.likadeo-vip-banner').first();
						if ($vip.length) {
							$(cardTpl.innerHTML).insertBefore($vip);
						} else {
							$overview.prepend(cardTpl.innerHTML);
						}
					}
				}
			}

			function isLoyaltyRouteActive() {
				if (window.location.pathname.indexOf('/' + wspEndpoint) !== -1) {
					return true;
				}
				var $active = $('.likadeo-acc-nav-item.is-active a, .likadeo-tab-trigger.is-active, .likadeo-acc-nav-link.is-active, .likadeo-acc-nav-link.active, .likadeo-mob-tab-pill.is-active, .likadeo-mob-tab-pill.active').first();
				return $active.length && ($active.attr('data-endpoint') === wspEndpoint || ($active.attr('href') || '').indexOf(wspEndpoint) !== -1);
			}

			function ensureLoyaltyPortalLoaded() {
				var $box = $('#likadeo-ajax-content-box');
				if (!$box.length || !isLoyaltyRouteActive()) {
					return;
				}
				if ($box.find('[data-wsp-loyalty-portal]').length || wspPortalFetching) {
					return;
				}
				// Only rescue if Likadeo left the content area empty or without our portal.
				var txt = $.trim($box.text());
				if (txt === '' || txt.length < 20 || $box.find('.woocommerce-info, .error404, .likadeo-404').length) {
					wspPortalFetching = true;
					$box.css('opacity', '0.6');
					$.post(wspAjaxUrl, {
						action: <?php echo wp_json_encode( self::AJAX_PORTAL ); ?>,
						nonce: wspNonce,
						lang: wspLang
					}).done(function(res){
						if (res && res.success && res.data && res.data.html) {
							$box.html(res.data.html);
							$(document.body).trigger('wsp_loyalty_portal_mounted');
						}
					}).always(function(){
						wspPortalFetching = false;
						$box.css('opacity', '');
					});
				}
			}

			$(function(){
				mountLikadeoLoyalty();
				setTimeout(ensureLoyaltyPortalLoaded, 180);
			});
			$(document.body).on('updated_wc_div', function(){
				mountLikadeoLoyalty();
				setTimeout(ensureLoyaltyPortalLoaded, 120);
			});
			$(document).ajaxComplete(function(evt, xhr, settings){
				if (settings && settings.url && settings.url.indexOf(wspEndpoint) !== -1 && settings.url.indexOf('likadeo_tab_ajax') !== -1) {
					setTimeout(ensureLoyaltyPortalLoaded, 80);
				}
			});
			$(document).on('click', '.likadeo-tab-trigger[data-endpoint="' + wspEndpoint + '"], .likadeo-acc-nav-link[data-endpoint="' + wspEndpoint + '"], .likadeo-mob-tab-pill[data-endpoint="' + wspEndpoint + '"], a[href*="' + wspEndpoint + '"]', function(){
				setTimeout(ensureLoyaltyPortalLoaded, 650);
			});
			$(document).on('click', '[data-wsp-open-loyalty-tab]', function(e) {
				var ep = $(this).attr('data-wsp-open-loyalty-tab');
				var $navLink = $('.likadeo-tab-trigger[data-endpoint="' + ep + '"], .likadeo-acc-nav-link[data-endpoint="' + ep + '"], .likadeo-mob-tab-pill[data-endpoint="' + ep + '"]').first();
				if ($navLink.length) {
					e.preventDefault();
					$navLink.trigger('click');
					setTimeout(ensureLoyaltyPortalLoaded, 650);
				}
			});
		})(window.jQuery);
		</script>
		<?php
	}

	/**
	 * Shortcode: Full Loyalty Portal.
	 */
	public static function shortcode_account_hub(): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		ob_start();
		self::render_account_endpoint();
		return (string) ob_get_clean();
	}

	/**
	 * Shortcode: Compact Dashboard Card.
	 */
	public static function shortcode_dashboard_card(): string {
		if ( ! self::is_enabled() || ! is_user_logged_in() ) {
			return '';
		}
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			Plugin::print_inline_css_once();
		}
		return self::get_dashboard_card_html( get_current_user_id() );
	}

	/**
	 * Register Product Metabox for Per-Product Points Override / Multiplier.
	 */
	public static function register_product_metabox(): void {
		add_meta_box(
			'wsp_loyalty_product_meta',
			__( 'Veltron Commerce: Loyalty Points', 'wsp-elementor-product' ),
			array( __CLASS__, 'render_product_metabox' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render product points metabox.
	 *
	 * @param \WP_Post $post Product post.
	 */
	public static function render_product_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'wsp_lp_product_meta', 'wsp_lp_product_nonce' );
		$ovr  = get_post_meta( $post->ID, self::PROD_OVERRIDE, true );
		$mult = get_post_meta( $post->ID, self::PROD_MULTIPLIER, true );
		?>
		<p>
			<label for="wsp_lp_override"><strong><?php esc_html_e( 'Fixed Points Override (optional):', 'wsp-elementor-product' ); ?></strong></label>
			<input id="wsp_lp_override" type="number" min="0" step="1" name="wsp_lp_override" value="<?php echo esc_attr( (string) $ovr ); ?>" placeholder="<?php esc_attr_e( 'Leave blank for auto', 'wsp-elementor-product' ); ?>" style="width:100%;margin-top:4px;" />
		</p>
		<p>
			<label for="wsp_lp_mult"><strong><?php esc_html_e( 'Bonus Multiplier (e.g. 2 = Double Points):', 'wsp-elementor-product' ); ?></strong></label>
			<input id="wsp_lp_mult" type="number" min="0" step="0.25" name="wsp_lp_mult" value="<?php echo esc_attr( (string) $mult ); ?>" placeholder="1.0" style="width:100%;margin-top:4px;" />
		</p>
		<?php
	}

	/**
	 * Save product points metabox.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public static function save_product_metabox( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['wsp_lp_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wsp_lp_product_nonce'] ) ), 'wsp_lp_product_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$ovr_raw = isset( $_POST['wsp_lp_override'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wsp_lp_override'] ) ) ) : '';
		if ( '' === $ovr_raw ) {
			delete_post_meta( $post_id, self::PROD_OVERRIDE );
		} else {
			update_post_meta( $post_id, self::PROD_OVERRIDE, max( 0, (int) $ovr_raw ) );
		}

		$mult_raw = isset( $_POST['wsp_lp_mult'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wsp_lp_mult'] ) ) ) : '';
		if ( '' === $mult_raw || (float) $mult_raw <= 0 ) {
			delete_post_meta( $post_id, self::PROD_MULTIPLIER );
		} else {
			update_post_meta( $post_id, self::PROD_MULTIPLIER, round( (float) str_replace( ',', '.', $mult_raw ), 2 ) );
		}
	}

	/**
	 * Admin Dashboard summary stats for Veltron Commerce Hub KPI cards.
	 *
	 * @return array{total_issued: int, members: int}
	 */
	public static function get_admin_summary_stats(): array {
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return array(
				'total_issued' => 0,
				'members'      => 0,
			);
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$issued = (int) $wpdb->get_var( "SELECT COALESCE(SUM(points), 0) FROM {$table} WHERE points > 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$members = (int) $wpdb->get_var( "SELECT COUNT(DISTINCT user_id) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array(
			'total_issued' => $issued,
			'members'      => $members,
		);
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
			__( 'Loyalty & Points Engine', 'wsp-elementor-product' ),
			__( 'Loyalty & Points', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Rewarded Members (Points Holders)', 'wsp-elementor-product' ),
			__( 'Points Holders (Awarded)', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG . '-awarded',
			array( __CLASS__, 'render_awarded_standalone_page' )
		);
	}

	/**
	 * Dedicated WordPress submenu entry rendering the Points Holders (Awarded) screen directly.
	 */
	public static function render_awarded_standalone_page(): void {
		self::render_admin_page( 'awarded' );
	}

	/**
	 * Handle saving Loyalty configuration from Admin Hub.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );

		$statuses = isset( $_POST['earn_statuses'] ) && is_array( $_POST['earn_statuses'] )
			? array_values( array_intersect( array_map( 'sanitize_key', wp_unslash( $_POST['earn_statuses'] ) ), array( 'processing', 'completed', 'on-hold' ) ) )
			: array( 'processing', 'completed' );
		if ( empty( $statuses ) ) {
			$statuses = array( 'completed' );
		}

		$rounding = isset( $_POST['rounding'] ) ? sanitize_key( wp_unslash( $_POST['rounding'] ) ) : 'floor';
		if ( ! in_array( $rounding, array( 'floor', 'round', 'ceil' ), true ) ) {
			$rounding = 'floor';
		}

		$ui_texts_in = isset( $_POST['ui_texts'] ) && is_array( $_POST['ui_texts'] ) ? wp_unslash( $_POST['ui_texts'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$ui_texts    = array();
		foreach ( array_keys( self::get_editable_text_schema() ) as $tk ) {
			if ( isset( $ui_texts_in[ $tk ] ) && is_array( $ui_texts_in[ $tk ] ) ) {
				foreach ( $ui_texts_in[ $tk ] as $lc => $val ) {
					$ui_texts[ $tk ][ sanitize_key( (string) $lc ) ] = sanitize_text_field( (string) $val );
				}
			}
		}

		$tiers_in = isset( $_POST['tiers'] ) && is_array( $_POST['tiers'] ) ? wp_unslash( $_POST['tiers'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$tiers    = array();
		foreach ( $tiers_in as $t ) {
			if ( ! is_array( $t ) || empty( $t['name'] ) ) {
				continue;
			}
			$name_i18n = array();
			if ( ! empty( $t['name_i18n'] ) && is_array( $t['name_i18n'] ) ) {
				foreach ( $t['name_i18n'] as $lc => $lv ) {
					if ( '' !== trim( (string) $lv ) ) {
						$name_i18n[ sanitize_key( (string) $lc ) ] = sanitize_text_field( (string) $lv );
					}
				}
			}
			foreach ( array( 'de', 'fr', 'fa' ) as $legacy_lc ) {
				if ( empty( $name_i18n[ $legacy_lc ] ) && ! empty( $t[ 'name_' . $legacy_lc ] ) ) {
					$name_i18n[ $legacy_lc ] = sanitize_text_field( (string) $t[ 'name_' . $legacy_lc ] );
				}
			}
			$tiers[] = array(
				'key'        => sanitize_key( (string) ( $t['key'] ?? $t['name'] ) ),
				'name'       => sanitize_text_field( (string) $t['name'] ),
				'name_i18n'  => $name_i18n,
				'name_de'    => (string) ( $name_i18n['de'] ?? '' ),
				'name_fr'    => (string) ( $name_i18n['fr'] ?? '' ),
				'name_fa'    => (string) ( $name_i18n['fa'] ?? '' ),
				'min_points' => max( 0, absint( $t['min_points'] ?? 0 ) ),
				'multiplier' => max( 1.0, round( (float) str_replace( ',', '.', (string) ( $t['multiplier'] ?? '1' ) ), 2 ) ),
				'color'      => sanitize_hex_color( (string) ( $t['color'] ?? '#ad8348' ) ) ?: '#ad8348',
			);
		}

		$new_cfg = array(
			'enabled'                                 => ! empty( $_POST['enabled'] ) ? 'yes' : 'no',
			'enable_purchase_points'                  => ! empty( $_POST['enable_purchase_points'] ) ? 'yes' : 'no',
			'earn_rate'                               => max( 0.0, (float) str_replace( ',', '.', (string) wp_unslash( $_POST['earn_rate'] ?? '1' ) ) ),
			'earn_currency_step'                      => max( 0.01, (float) str_replace( ',', '.', (string) wp_unslash( $_POST['earn_currency_step'] ?? '1' ) ) ),
			'earn_statuses'                           => $statuses,
			'exclude_shipping'                        => ! empty( $_POST['exclude_shipping'] ) ? 'yes' : 'no',
			'exclude_tax'                             => ! empty( $_POST['exclude_tax'] ) ? 'yes' : 'no',
			'exclude_sale_products_earn'              => ! empty( $_POST['exclude_sale_products_earn'] ) ? 'yes' : 'no',
			'exclude_orders_with_loyalty_coupon'      => ! empty( $_POST['exclude_orders_with_loyalty_coupon'] ) ? 'yes' : 'no',
			'rounding'                                => $rounding,
			'min_order_total'                         => max( 0.0, (float) str_replace( ',', '.', (string) wp_unslash( $_POST['min_order_total'] ?? '0' ) ) ),
			'enable_signup_bonus'                     => ! empty( $_POST['enable_signup_bonus'] ) ? 'yes' : 'no',
			'grant_signup_on_first_login'             => ! empty( $_POST['grant_signup_on_first_login'] ) ? 'yes' : 'no',
			'signup_bonus'                            => absint( $_POST['signup_bonus'] ?? 0 ),
			'enable_first_order_bonus'                => ! empty( $_POST['enable_first_order_bonus'] ) ? 'yes' : 'no',
			'first_order_bonus'                       => absint( $_POST['first_order_bonus'] ?? 0 ),
			'enable_review_bonus'                     => ! empty( $_POST['enable_review_bonus'] ) ? 'yes' : 'no',
			'require_verified_owner_for_review_bonus' => ! empty( $_POST['require_verified_owner_for_review_bonus'] ) ? 'yes' : 'no',
			'review_bonus'                            => absint( $_POST['review_bonus'] ?? 0 ),
			'enable_review_media_bonus'               => ! empty( $_POST['enable_review_media_bonus'] ) ? 'yes' : 'no',
			'review_media_bonus'                      => absint( $_POST['review_media_bonus'] ?? 0 ),
			'enable_referral_bonus'                   => ! empty( $_POST['enable_referral_bonus'] ) ? 'yes' : 'no',
			'referral_inviter_bonus'                  => absint( $_POST['referral_inviter_bonus'] ?? 0 ),
			'referral_friend_bonus'                   => absint( $_POST['referral_friend_bonus'] ?? 0 ),
			'referral_trigger'                        => in_array( (string) ( $_POST['referral_trigger'] ?? 'first_order' ), array( 'first_order', 'signup' ), true ) ? (string) wp_unslash( $_POST['referral_trigger'] ) : 'first_order',
			'enable_birthday_bonus'                   => ! empty( $_POST['enable_birthday_bonus'] ) ? 'yes' : 'no',
			'birthday_bonus'                          => absint( $_POST['birthday_bonus'] ?? 0 ),
			'enable_points_expiry'                    => ! empty( $_POST['enable_points_expiry'] ) ? 'yes' : 'no',
			'points_expiry_days'                      => max( 30, absint( $_POST['points_expiry_days'] ?? 365 ) ),
			'points_expiry_warn_days'                 => max( 1, absint( $_POST['points_expiry_warn_days'] ?? 14 ) ),
			'enable_redemption'                       => ! empty( $_POST['enable_redemption'] ) ? 'yes' : 'no',
			'redeem_points_unit'                      => max( 1, absint( $_POST['redeem_points_unit'] ?? 100 ) ),
			'redeem_currency_value'                   => max( 0.01, round( (float) str_replace( ',', '.', (string) wp_unslash( $_POST['redeem_currency_value'] ?? '5' ) ), 2 ) ),
			'min_redeem_points'                       => max( 1, absint( $_POST['min_redeem_points'] ?? 100 ) ),
			'max_redeem_points'                       => max( 1, absint( $_POST['max_redeem_points'] ?? 10000 ) ),
			'coupon_expiry_days'                      => absint( $_POST['coupon_expiry_days'] ?? 60 ),
			'coupon_min_spend'                        => max( 0.0, (float) str_replace( ',', '.', (string) wp_unslash( $_POST['coupon_min_spend'] ?? '0' ) ) ),
			'coupon_exclude_sale'                     => ! empty( $_POST['coupon_exclude_sale'] ) ? 'yes' : 'no',
			'show_product_badge'                      => ! empty( $_POST['show_product_badge'] ) ? 'yes' : 'no',
			'show_cart_top_bar'                       => ! empty( $_POST['show_cart_top_bar'] ) ? 'yes' : 'no',
			'show_cart_quick_redeem'                  => ! empty( $_POST['show_cart_quick_redeem'] ) ? 'yes' : 'no',
			'show_cart_notice'                        => ! empty( $_POST['show_cart_notice'] ) ? 'yes' : 'no',
			'show_checkout_notice'                    => ! empty( $_POST['show_checkout_notice'] ) ? 'yes' : 'no',
			'show_dashboard_card'                     => ! empty( $_POST['show_dashboard_card'] ) ? 'yes' : 'no',
			'show_likadeo_stat'                       => ! empty( $_POST['show_likadeo_stat'] ) ? 'yes' : 'no',
			'show_account_tab'                        => ! empty( $_POST['show_account_tab'] ) ? 'yes' : 'no',
			'enable_tiers'                            => ! empty( $_POST['enable_tiers'] ) ? 'yes' : 'no',
			'menu_labels'                             => array(),
			'ui_texts'                                => $ui_texts,
			'tiers'                                   => $tiers,
		);

		self::save_config( $new_cfg );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => self::MENU_SLUG,
					'tab'       => 'settings',
					'wsp_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle manual admin credit/debit or exact balance adjustment on a customer account.
	 */
	public static function handle_admin_adjust_points(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADJUST );

		$ident      = isset( $_POST['user_ident'] ) ? sanitize_text_field( wp_unslash( $_POST['user_ident'] ) ) : '';
		$mode       = isset( $_POST['adjust_mode'] ) ? sanitize_key( wp_unslash( $_POST['adjust_mode'] ) ) : 'delta';
		$val        = isset( $_POST['points_delta'] ) ? (int) wp_unslash( $_POST['points_delta'] ) : 0;
		$note       = isset( $_POST['reason'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['reason'] ) ) ) : '';
		$return_tab = isset( $_POST['return_tab'] ) ? sanitize_key( wp_unslash( $_POST['return_tab'] ) ) : 'ledger';
		if ( ! in_array( $return_tab, array( 'settings', 'awarded', 'customers', 'ledger' ), true ) ) {
			$return_tab = 'customers';
		}

		$user = null;
		if ( is_numeric( $ident ) ) {
			$user = get_user_by( 'id', absint( $ident ) );
		} elseif ( is_email( $ident ) ) {
			$user = get_user_by( 'email', $ident );
		} else {
			$user = get_user_by( 'login', $ident );
		}

		$extra = array(
			'page' => self::MENU_SLUG,
			'tab'  => $return_tab,
		);

		if ( $user instanceof \WP_User ) {
			$delta = $val;
			if ( 'set' === $mode ) {
				$current = self::get_user_balance( (int) $user->ID );
				$target  = max( 0, $val );
				$delta   = $target - $current;
			} elseif ( 'subtract' === $mode ) {
				$delta = -abs( $val );
			} elseif ( 'add' === $mode ) {
				$delta = abs( $val );
			}

			if ( 0 !== $delta ) {
				// Keep reason strictly empty when admin left the note blank (no artificial fallback text).
				$reason_str = $note;
				$new_bal    = self::add_ledger_entry(
					(int) $user->ID,
					$delta,
					'admin_adjust',
					get_current_user_id(),
					$reason_str
				);
				$should_notify = ! empty( $_POST['notify_customer'] );
				if ( $should_notify && false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
					Loyalty_Notifications::notify_points_event(
						(int) $user->ID,
						array(
							'type'         => 'admin_adjust',
							'points_delta' => $delta,
							'new_balance'  => (int) $new_bal,
							'reason'       => $reason_str,
						)
					);
				}
				$extra['wsp_adj']  = '1';
				$extra['expanded'] = (string) $user->ID;
			} else {
				$extra['wsp_adj'] = 'zero';
			}
		} else {
			$extra['wsp_adj'] = 'err';
		}

		wp_safe_redirect( add_query_arg( $extra, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Handle admin bulk/single utility actions on Customers tab (missing welcome bonuses, revoke voucher).
	 */
	public static function handle_admin_bulk_action(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_BULK );

		$sub_act    = isset( $_POST['bulk_op'] ) ? sanitize_key( wp_unslash( $_POST['bulk_op'] ) ) : '';
		$return_tab = isset( $_POST['return_tab'] ) && in_array( sanitize_key( wp_unslash( $_POST['return_tab'] ) ), array( 'customers', 'awarded' ), true )
			? sanitize_key( wp_unslash( $_POST['return_tab'] ) )
			: 'customers';
		$cfg        = self::get_config();
		$args       = array(
			'page' => self::MENU_SLUG,
			'tab'  => $return_tab,
		);

		if ( 'award_single_signup' === $sub_act ) {
			$uid   = absint( $_POST['user_id'] ?? 0 );
			$bonus = max( 0, (int) ( $cfg['signup_bonus'] ?? 0 ) );
			if ( $uid > 0 && $bonus > 0 && ! self::user_has_type( $uid, 'signup_bonus' ) ) {
				$reason  = __( 'Welcome registration bonus (awarded by admin)', 'wsp-elementor-product' );
				$new_bal = self::add_ledger_entry( $uid, $bonus, 'signup_bonus', $uid, $reason );
				update_user_meta( $uid, '_wsp_signup_bonus_checked', '1' );
				if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
					Loyalty_Notifications::notify_points_event(
						$uid,
						array(
							'type'         => 'signup_bonus',
							'points_delta' => $bonus,
							'new_balance'  => (int) $new_bal,
							'reason'       => $reason,
						)
					);
				}
				$args['wsp_adj']  = '1';
				$args['expanded'] = (string) $uid;
			}
		} elseif ( 'award_missing_signup' === $sub_act ) {
			$bonus = max( 0, (int) ( $cfg['signup_bonus'] ?? 0 ) );
			$count = 0;
			if ( $bonus > 0 ) {
				$users = get_users(
					array(
						'fields'   => array( 'ID' ),
						'number'   => 500,
						'role__in' => array( 'customer', 'subscriber' ),
					)
				);
				foreach ( (array) $users as $u ) {
					$uid = (int) ( is_object( $u ) ? $u->ID : $u );
					if ( $uid > 0 && ! self::user_has_type( $uid, 'signup_bonus' ) ) {
						self::add_ledger_entry( $uid, $bonus, 'signup_bonus', $uid, __( 'Welcome registration bonus (synced)', 'wsp-elementor-product' ) );
						update_user_meta( $uid, '_wsp_signup_bonus_checked', '1' );
						$count++;
					}
				}
			}
			$args['wsp_synced'] = (string) $count;
		} elseif ( 'revoke_voucher' === $sub_act ) {
			$cid = absint( $_POST['coupon_id'] ?? 0 );
			$uid = absint( $_POST['user_id'] ?? 0 );
			if ( $cid > 0 && 'shop_coupon' === get_post_type( $cid ) && '1' === (string) get_post_meta( $cid, '_wsp_loyalty_coupon', true ) ) {
				wp_trash_post( $cid );
				if ( $uid > 0 && function_exists( 'likadeo_flush_coupon_cache' ) ) {
					likadeo_flush_coupon_cache( $uid );
				}
				$args['wsp_revoked'] = '1';
				if ( $uid > 0 ) {
					$args['expanded'] = (string) $uid;
				}
			}
		} elseif ( 'delete_single_holder' === $sub_act ) {
			$uid = absint( $_POST['user_id'] ?? 0 );
			if ( $uid > 0 && self::delete_holder_loyalty_data( $uid, true ) ) {
				$args['tab']         = 'awarded';
				$args['wsp_deleted'] = '1';
			}
		} elseif ( 'delete_selected_holders' === $sub_act ) {
			$raw_ids = isset( $_POST['holder_ids'] ) && is_array( $_POST['holder_ids'] )
				? array_map( 'absint', wp_unslash( $_POST['holder_ids'] ) )
				: array();
			$ids     = array_values( array_unique( array_filter( $raw_ids ) ) );
			$del_cnt = 0;
			foreach ( $ids as $uid ) {
				if ( self::delete_holder_loyalty_data( $uid, true ) ) {
					$del_cnt++;
				}
			}
			$args['tab']         = 'awarded';
			$args['wsp_deleted'] = (string) $del_cnt;
		}

		foreach ( array( 's', 'src', 'lang_f', 'sort' ) as $keep_k ) {
			if ( isset( $_POST[ $keep_k ] ) && '' !== $_POST[ $keep_k ] ) {
				$args[ $keep_k ] = sanitize_text_field( wp_unslash( (string) $_POST[ $keep_k ] ) );
			}
		}

		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Permanently clear all Loyalty Points, ledger history, tier/birthday/referral metadata,
	 * and optionally trash unredeemed loyalty vouchers for a given user without deleting their WP user account.
	 *
	 * @param int  $user_id        WordPress User ID.
	 * @param bool $trash_vouchers Whether to move unredeemed loyalty vouchers owned by the user to trash.
	 * @return bool True on valid user ID.
	 */
	public static function delete_holder_loyalty_data( int $user_id, bool $trash_vouchers = true ): bool {
		if ( $user_id <= 0 ) {
			return false;
		}

		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();

		// 1. Delete all loyalty ledger entries for this user.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $table, array( 'user_id' => $user_id ), array( '%d' ) );

		// 2. Delete loyalty-specific user meta so the account cleanly leaves Points Holders.
		$meta_keys = array(
			self::META_BALANCE,
			self::META_LIFETIME,
			self::META_LAST_TIER,
			self::META_LAST_ACTIVITY,
			self::META_BIRTHDAY,
			self::META_REF_BY,
			'_wsp_signup_bonus_checked',
			'_wsp_lp_expiry_warned_at',
		);
		foreach ( $meta_keys as $mk ) {
			delete_user_meta( $user_id, $mk );
		}

		// 3. Move active unredeemed loyalty vouchers created by this user to trash.
		if ( $trash_vouchers ) {
			$vouchers = self::get_user_vouchers( $user_id );
			foreach ( $vouchers as $v ) {
				$cid = isset( $v['id'] ) ? absint( $v['id'] ) : 0;
				if ( $cid > 0 && 'shop_coupon' === get_post_type( $cid ) && '1' === (string) get_post_meta( $cid, '_wsp_loyalty_coupon', true ) ) {
					wp_trash_post( $cid );
				}
			}
		}

		if ( function_exists( 'likadeo_flush_coupon_cache' ) ) {
			likadeo_flush_coupon_cache( $user_id );
		}
		if ( function_exists( 'clean_user_cache' ) ) {
			clean_user_cache( $user_id );
		}

		return true;
	}

	/**
	 * Add Loyalty Points column to WordPress Users list table.
	 *
	 * @param array<string, string> $columns Existing columns.
	 * @return array<string, string>
	 */
	public static function add_users_list_column( array $columns ): array {
		$columns['wsp_loyalty_points'] = __( 'Loyalty Points', 'wsp-elementor-product' );
		return $columns;
	}

	/**
	 * Render Loyalty Points column cell on WP Admin -> Users.
	 *
	 * @param string $output      Existing cell markup.
	 * @param string $column_name Column slug.
	 * @param int    $user_id     User ID.
	 */
	public static function render_users_list_column( string $output, string $column_name, int $user_id ): string {
		if ( 'wsp_loyalty_points' !== $column_name ) {
			return $output;
		}
		$bal  = self::get_user_balance( $user_id );
		$tier = self::get_user_tier_info( $user_id );
		$lang = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_lang( $user_id ) : Polylang_Compat::current_lang();
		$url  = add_query_arg(
			array(
				'page'     => self::MENU_SLUG,
				'tab'      => $bal > 0 ? 'awarded' : 'customers',
				'expanded' => $user_id,
				's'        => $user_id,
			),
			admin_url( 'admin.php' )
		);
		return sprintf(
			'<a href="%s" style="font-weight:700;color:#8c632b;text-decoration:none;">%s pts</a> <span style="display:inline-block;padding:1px 6px;border-radius:4px;background:#eef2f7;color:#1d2327;font-size:10px;font-weight:700;">%s</span><div style="font-size:11px;color:#646970;">%s</div>',
			esc_url( $url ),
			esc_html( number_format_i18n( $bal ) ),
			esc_html( strtoupper( $lang ) ),
			esc_html( (string) ( $tier['name'] ?? '' ) )
		);
	}

	/**
	 * Render Loyalty Points editor section inside WP Admin -> Edit User profile page.
	 *
	 * @param \WP_User $user User being edited.
	 */
	public static function render_user_profile_points_box( \WP_User $user ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$uid       = (int) $user->ID;
		$bal       = self::get_user_balance( $uid );
		$life      = self::get_user_lifetime_points( $uid );
		$tier      = self::get_user_tier_info( $uid );
		$source    = self::detect_user_auth_source( $user );
		$lang_code = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_lang( $uid ) : 'en';
		$lang_disp = Polylang_Compat::get_language_display( $lang_code );
		$history   = self::get_user_history( $uid, 5 );
		wp_nonce_field( 'wsp_profile_pts_' . $uid, 'wsp_profile_pts_nonce' );
		?>
		<h2><?php esc_html_e( 'Veltron Commerce — Loyalty & Points', 'wsp-elementor-product' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th><label><?php esc_html_e( 'Current Balance & Tier', 'wsp-elementor-product' ); ?></label></th>
				<td>
					<strong style="font-size:18px;color:#8c632b;"><?php echo esc_html( number_format_i18n( $bal ) ); ?> <?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></strong>
					<span style="margin-inline-start:10px;padding:2px 9px;border-radius:999px;background:#f4efe6;color:#282624;font-size:12px;">
						★ <?php echo esc_html( (string) ( $tier['name'] ?? '' ) ); ?>
					</span>
					<span style="margin-inline-start:6px;padding:2px 9px;border-radius:999px;background:#e0f2fe;color:#0369a1;font-size:12px;font-weight:600;">
						<?php echo esc_html( $lang_disp ); ?>
					</span>
					<p class="description">
						<?php
						printf(
							/* translators: 1: lifetime pts, 2: auth source label */
							esc_html__( 'Lifetime earned: %1$s pts · Registration source: %2$s', 'wsp-elementor-product' ),
							esc_html( number_format_i18n( $life ) ),
							esc_html( $source['label'] )
						);
						?>
					</p>
				</td>
			</tr>
			<tr>
				<th><label for="wsp_profile_pts_delta"><?php esc_html_e( 'Adjust Balance (+/- Points)', 'wsp-elementor-product' ); ?></label></th>
				<td>
					<input type="number" name="wsp_profile_pts_delta" id="wsp_profile_pts_delta" value="" placeholder="e.g. 100 or -50" class="regular-text" style="max-width:170px;" />
					<input type="text" name="wsp_profile_pts_note" value="" placeholder="<?php esc_attr_e( 'Reason note (optional)', 'wsp-elementor-product' ); ?>" class="regular-text" />
					<p class="description"><?php esc_html_e( 'Leave blank for no change. Non-zero values are immediately recorded in the Loyalty Ledger.', 'wsp-elementor-product' ); ?></p>
					<?php if ( ! empty( $history ) ) : ?>
						<p class="description" style="margin-top:6px;">
							<strong><?php esc_html_e( 'Latest:', 'wsp-elementor-product' ); ?></strong>
							<?php
							$h    = $history[0];
							$note = trim( (string) $h['note'] );
							echo esc_html(
								'' !== $note
									? sprintf( '%s%d pts — %s (%s)', (int) $h['points'] >= 0 ? '+' : '', (int) $h['points'], $note, (string) $h['created_at'] )
									: sprintf( '%s%d pts (%s)', (int) $h['points'] >= 0 ? '+' : '', (int) $h['points'], (string) $h['created_at'] )
							);
							?>
						</p>
					<?php endif; ?>
				</td>
			</tr>
		</table>
		<?php
	}

	/**
	 * Save Loyalty Points adjustment from WP Admin -> Edit User profile page.
	 *
	 * @param int $user_id User ID.
	 */
	public static function save_user_profile_points_box( int $user_id ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! isset( $_POST['wsp_profile_pts_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wsp_profile_pts_nonce'] ) ), 'wsp_profile_pts_' . $user_id ) ) {
			return;
		}
		$delta = isset( $_POST['wsp_profile_pts_delta'] ) ? (int) wp_unslash( $_POST['wsp_profile_pts_delta'] ) : 0;
		if ( 0 !== $delta ) {
			$note       = isset( $_POST['wsp_profile_pts_note'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['wsp_profile_pts_note'] ) ) ) : '';
			$reason_str = $note;
			$new_bal    = self::add_ledger_entry(
				$user_id,
				$delta,
				'admin_adjust',
				get_current_user_id(),
				$reason_str
			);
			if ( false !== $new_bal && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
				Loyalty_Notifications::notify_points_event(
					$user_id,
					array(
						'type'         => 'admin_adjust',
						'points_delta' => $delta,
						'new_balance'  => (int) $new_bal,
						'reason'       => $reason_str,
					)
				);
			}
		}
	}

	/**
	 * Render Admin Loyalty & Points Engine Page (5 Tabs: Rules, Points Holders, All Users, Emails & SMS, Full Ledger).
	 *
	 * @param string $default_tab Default active tab when none specified in URL.
	 */
	public static function render_admin_page( string $default_tab = 'settings' ): void {
		if ( '' === $default_tab ) {
			$default_tab = 'settings';
		}
		self::maybe_install_schema();
		$cfg       = self::get_config();
		$stats     = self::get_admin_summary_stats();
		$tiers     = isset( $cfg['tiers'] ) && is_array( $cfg['tiers'] ) ? $cfg['tiers'] : array();
		$ui_texts  = isset( $cfg['ui_texts'] ) && is_array( $cfg['ui_texts'] ) ? $cfg['ui_texts'] : array();
		$est       = isset( $cfg['earn_statuses'] ) && is_array( $cfg['earn_statuses'] ) ? $cfg['earn_statuses'] : array( 'processing', 'completed' );
		$langs     = Polylang_Compat::get_active_languages();
		$tier_lc   = array_values( array_diff( $langs, array( 'en' ) ) );
		if ( empty( $tier_lc ) ) {
			$tier_lc = array( 'de', 'fr', 'fa' );
		}
		$text_rows = self::get_editable_text_schema();
		$cur_sym   = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '€';
		$cur_code  = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR';

		$earn_rate   = max( 0.0, (float) ( $cfg['earn_rate'] ?? 1 ) );
		$earn_step   = max( 0.01, (float) ( $cfg['earn_currency_step'] ?? 1 ) );
		$redeem_unit = max( 1, (int) ( $cfg['redeem_points_unit'] ?? 100 ) );
		$redeem_val  = max( 0.01, (float) ( $cfg['redeem_currency_value'] ?? 5 ) );
		$ex_100_pts  = self::calculate_points_for_amount( 100.0, 1.0 );
		$ex_100_val  = ( $ex_100_pts / $redeem_unit ) * $redeem_val;
		$cashback    = round( $ex_100_val, 2 );

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$active_tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : $default_tab;
		if ( ! in_array( $active_tab, array( 'settings', 'awarded', 'customers', 'notifications', 'ledger' ), true ) ) {
			$active_tab = $default_tab;
		}

		$user_counts   = count_users();
		$total_users   = (int) ( $user_counts['total_users'] ?? 0 );
		$awarded_stats = self::get_awarded_kpi_summary();
		?>
		<div class="wrap wsp-hub-wrap" data-wsp-lp-admin data-cur-sym="<?php echo esc_attr( $cur_sym ); ?>">
			<?php Admin_Hub::render_hub_header( 'awarded' === $active_tab ? self::MENU_SLUG . '-awarded' : self::MENU_SLUG ); ?>

			<?php if ( isset( $_GET['wsp_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Loyalty & Points rules saved successfully.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_notif_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Email, SMS & Language notification settings saved successfully.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_lang_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Customer language preference & SMS phone updated.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_adj'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<?php $adj_code = sanitize_key( wp_unslash( $_GET['wsp_adj'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<?php if ( '1' === $adj_code ) : ?>
					<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Customer loyalty balance updated and logged.', 'wsp-elementor-product' ); ?></div>
				<?php elseif ( 'zero' === $adj_code ) : ?>
					<div class="wsp-hub-notice is-error"><?php esc_html_e( 'Balance unchanged (delta was 0).', 'wsp-elementor-product' ); ?></div>
				<?php else : ?>
					<div class="wsp-hub-notice is-error"><?php esc_html_e( 'Could not find that customer ID / email or points delta was invalid.', 'wsp-elementor-product' ); ?></div>
				<?php endif; ?>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_synced'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php
					printf(
						/* translators: %d: awarded member count */
						esc_html__( 'Welcome sign-up bonus granted to %d members who had not received it yet.', 'wsp-elementor-product' ),
						absint( $_GET['wsp_synced'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					);
					?>
				</div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_revoked'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Customer reward voucher has been revoked and moved to trash.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_deleted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<?php
				$del_n   = absint( $_GET['wsp_deleted'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$del_msg = ( 1 === $del_n )
					? __( 'Loyalty points balance, ledger history, and reward vouchers cleared for %d account (WordPress user account preserved).', 'wsp-elementor-product' )
					: __( 'Loyalty points balance, ledger history, and reward vouchers cleared for %d accounts (WordPress user accounts preserved).', 'wsp-elementor-product' );
				?>
				<div class="wsp-hub-notice is-success">
					<?php printf( esc_html( $del_msg ), $del_n ); ?>
				</div>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Total Points Issued', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $stats['total_issued'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Across orders, reviews & bonuses', 'wsp-elementor-product' ); ?></span>
				</div>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=awarded' ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Points Holders (Awarded)', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $awarded_stats['holders_count'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub">
						<?php
						printf(
							/* translators: 1: active pts, 2: formatted cash liability */
							esc_html__( '%1$s active pts (%2$s) →', 'wsp-elementor-product' ),
							esc_html( number_format_i18n( $awarded_stats['active_balance'] ) ),
							wp_kses_post( wc_price( self::points_to_currency( $awarded_stats['active_balance'] ) ) )
						);
						?>
					</span>
				</a>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=customers' ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'All Registered Users', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $total_users ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Full WordPress directory →', 'wsp-elementor-product' ); ?></span>
				</a>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Current Exchange Rate', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" data-wsp-lp-kpi-rate><?php echo esc_html( $redeem_unit ); ?> <?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?> = <?php echo wp_kses_post( wc_price( $redeem_val ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php echo esc_html( sprintf( __( 'Store currency: %1$s (%2$s)', 'wsp-elementor-product' ), $cur_code, $cur_sym ) ); ?></span>
				</div>
			</div>

			<div class="wsp-lp-subtabs">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' ) ); ?>" class="wsp-lp-subtab <?php echo 'settings' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-admin-settings"></span>
					<?php esc_html_e( 'Rules, Formulas & Texts', 'wsp-elementor-product' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=awarded' ) ); ?>" class="wsp-lp-subtab <?php echo 'awarded' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-awards"></span>
					<?php esc_html_e( 'Points Holders (Awarded)', 'wsp-elementor-product' ); ?>
					<span class="wsp-lp-subtab-badge"><?php echo esc_html( number_format_i18n( $awarded_stats['holders_count'] ) ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=customers' ) ); ?>" class="wsp-lp-subtab <?php echo 'customers' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-groups"></span>
					<?php esc_html_e( 'All Registered Users', 'wsp-elementor-product' ); ?>
					<span class="wsp-lp-subtab-badge"><?php echo esc_html( number_format_i18n( $total_users ) ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=notifications' ) ); ?>" class="wsp-lp-subtab <?php echo 'notifications' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-email-alt"></span>
					<?php esc_html_e( 'Emails, SMS & Languages', 'wsp-elementor-product' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=ledger' ) ); ?>" class="wsp-lp-subtab <?php echo 'ledger' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-list-view"></span>
					<?php esc_html_e( 'Full Points Ledger', 'wsp-elementor-product' ); ?>
				</a>
			</div>

			<?php
			if ( 'awarded' === $active_tab ) {
				self::render_awarded_members_tab( $cfg, $cur_sym, $awarded_stats );
				echo '</div>';
				return;
			}
			if ( 'customers' === $active_tab ) {
				self::render_customers_manager_tab( $cfg, $cur_sym );
				echo '</div>';
				return;
			}
			if ( 'notifications' === $active_tab ) {
				if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
					Loyalty_Notifications::render_notifications_tab();
				}
				echo '</div>';
				return;
			}
			if ( 'ledger' === $active_tab ) {
				self::render_ledger_tab();
				echo '</div>';
				return;
			}
			?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADMIN ); ?>" />
				<?php wp_nonce_field( self::NONCE_ADMIN ); ?>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '1. Master Switch & Storefront Visibility Controls', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Independently switch every Loyalty badge, banner, progress bar, dashboard widget and account tab On or Off.', 'wsp-elementor-product' ); ?></p>
						</div>
						<label class="wsp-toggle" title="<?php esc_attr_e( 'Master Loyalty Engine Switch', 'wsp-elementor-product' ); ?>">
							<input type="checkbox" name="enabled" value="1" <?php checked( 'yes' === ( $cfg['enabled'] ?? 'yes' ) ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>

					<div class="wsp-lp-toggles-grid">
						<?php
						$vis_toggles = array(
							array( 'show_product_badge', __( 'Single Product "Earn Points" Pill', 'wsp-elementor-product' ), __( 'Shows live points earned + VIP multiplier badge directly under product price.', 'wsp-elementor-product' ) ),
							array( 'show_cart_top_bar', __( 'Cart Page Top Progress Bar', 'wsp-elementor-product' ), __( 'Auto-injects at top of Cart (works with custom PHP Cart snippets!) + shortcode [wsp_cart_loyalty_bar].', 'wsp-elementor-product' ) ),
							array( 'show_cart_quick_redeem', __( 'Cart 1-Click Instant Points Redemption Button', 'wsp-elementor-product' ), __( 'Lets logged-in shoppers redeem points and apply the discount straight onto Cart in 1 click.', 'wsp-elementor-product' ) ),
							array( 'show_cart_notice', __( 'Cart Totals Summary Banner', 'wsp-elementor-product' ), __( 'Shows total cart points right above Cart Totals.', 'wsp-elementor-product' ) ),
							array( 'show_checkout_notice', __( 'Checkout Order Summary Row', 'wsp-elementor-product' ), __( 'Shows points preview inside Checkout totals table.', 'wsp-elementor-product' ) ),
							array( 'show_account_tab', __( 'My Account "Points & Rewards" Tab', 'wsp-elementor-product' ), __( 'Adds the full loyalty, referrals, birthday & voucher portal inside the integrated Account Dashboard & My Account menu.', 'wsp-elementor-product' ) ),
							array( 'show_dashboard_card', __( 'Account Dashboard Loyalty Card', 'wsp-elementor-product' ), __( 'Displays balance, worth & VIP tier progress directly on Account Overview.', 'wsp-elementor-product' ) ),
							array( 'show_likadeo_stat', __( 'Account Header Points Counter', 'wsp-elementor-product' ), __( 'Shows the clickable customer balance stat tile inside the Account Dashboard header strip.', 'wsp-elementor-product' ) ),
						);
						foreach ( $vis_toggles as $vt ) :
							?>
							<label class="wsp-lp-switch-row">
								<span>
									<strong><?php echo esc_html( $vt[1] ); ?></strong>
									<small><?php echo esc_html( $vt[2] ); ?></small>
								</span>
								<span class="wsp-toggle">
									<input type="checkbox" name="<?php echo esc_attr( $vt[0] ); ?>" value="1" <?php checked( 'yes' === ( $cfg[ $vt[0] ] ?? 'yes' ) ); ?> />
									<span class="wsp-toggle-track"></span>
								</span>
							</label>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '2. Purchase Points Formula & Anti-Abuse Rules', 'wsp-elementor-product' ); ?></h2>
							<p><?php echo esc_html( sprintf( __( 'Define exactly how many Loyalty Points customers earn per amount spent in %1$s (%2$s).', 'wsp-elementor-product' ), $cur_code, $cur_sym ) ); ?></p>
						</div>
						<label class="wsp-toggle" title="<?php esc_attr_e( 'Enable Points on Purchases', 'wsp-elementor-product' ); ?>">
							<input type="checkbox" name="enable_purchase_points" value="1" <?php checked( 'yes' === ( $cfg['enable_purchase_points'] ?? 'yes' ) ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>

					<div class="wsp-lp-formula-box">
						<div class="wsp-lp-formula-row">
							<span class="wsp-lp-formula-word"><?php esc_html_e( 'Customer earns', 'wsp-elementor-product' ); ?></span>
							<div class="wsp-unit-input">
								<input type="number" step="0.1" min="0" name="earn_rate" id="wsp_lp_earn_rate" value="<?php echo esc_attr( (string) $earn_rate ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
							<span class="wsp-lp-formula-word"><?php esc_html_e( 'for every', 'wsp-elementor-product' ); ?></span>
							<div class="wsp-unit-input">
								<input type="number" step="0.01" min="0.01" name="earn_currency_step" id="wsp_lp_earn_step" value="<?php echo esc_attr( (string) $earn_step ); ?>" />
								<span><?php echo esc_html( $cur_sym ); ?></span>
							</div>
							<span class="wsp-lp-formula-word"><?php esc_html_e( 'spent', 'wsp-elementor-product' ); ?></span>
						</div>
						<div class="wsp-lp-live-example" data-wsp-lp-earn-example>
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: currency symbol, 2: example earned points, 3: currency symbol, 4: example cash value, 5: cashback % */
									__( 'Live Preview: A %1$s100.00 order earns +%2$s Points (= %3$s%4$s reward value · %5$s%% cashback).', 'wsp-elementor-product' ),
									$cur_sym,
									number_format_i18n( $ex_100_pts ),
									$cur_sym,
									number_format( $ex_100_val, 2, '.', '' ),
									number_format( $cashback, 1, '.', '' )
								)
							);
							?>
						</div>
					</div>

					<div class="wsp-hub-settings-grid" style="margin-top:16px;">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Award Points on Order Status', 'wsp-elementor-product' ); ?></label>
							<div style="display:flex;gap:14px;flex-wrap:wrap;padding-top:4px;">
								<label><input type="checkbox" name="earn_statuses[]" value="processing" <?php checked( in_array( 'processing', $est, true ) ); ?> /> <?php esc_html_e( 'Processing (Paid)', 'wsp-elementor-product' ); ?></label>
								<label><input type="checkbox" name="earn_statuses[]" value="completed" <?php checked( in_array( 'completed', $est, true ) ); ?> /> <?php esc_html_e( 'Completed (Shipped)', 'wsp-elementor-product' ); ?></label>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Points Rounding Method', 'wsp-elementor-product' ); ?></label>
							<select name="rounding" id="wsp_lp_rounding">
								<option value="floor" <?php selected( $cfg['rounding'] ?? 'floor', 'floor' ); ?>><?php esc_html_e( 'Round Down (Floor — e.g. 9.9 -> 9 pts)', 'wsp-elementor-product' ); ?></option>
								<option value="round" <?php selected( $cfg['rounding'] ?? 'floor', 'round' ); ?>><?php esc_html_e( 'Nearest Whole Point (Round)', 'wsp-elementor-product' ); ?></option>
								<option value="ceil" <?php selected( $cfg['rounding'] ?? 'floor', 'ceil' ); ?>><?php esc_html_e( 'Round Up (Ceil — e.g. 9.1 -> 10 pts)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php echo esc_html( sprintf( __( 'Minimum Order Total to Earn (%s)', 'wsp-elementor-product' ), $cur_sym ) ); ?></label>
							<div class="wsp-unit-input">
								<input type="number" step="0.01" min="0" name="min_order_total" value="<?php echo esc_attr( (string) ( $cfg['min_order_total'] ?? 0 ) ); ?>" />
								<span><?php echo esc_html( $cur_sym ); ?></span>
							</div>
							<small class="wsp-field-hint"><?php esc_html_e( 'Orders below this subtotal earn 0 purchase points (0 = no minimum).', 'wsp-elementor-product' ); ?></small>
						</div>
					</div>

					<div class="wsp-lp-toggles-grid" style="margin-top:16px;">
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Exclude Shipping Fees', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Do not award points on shipping charges.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="exclude_shipping" value="1" <?php checked( 'yes' === ( $cfg['exclude_shipping'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Exclude Taxes / VAT', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Calculate points on pre-tax item price only.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="exclude_tax" value="1" <?php checked( 'yes' === ( $cfg['exclude_tax'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Exclude Sale / Discounted Products', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Items already on sale will not earn purchase points.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="exclude_sale_products_earn" value="1" <?php checked( 'yes' === ( $cfg['exclude_sale_products_earn'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Prevent Double-Dipping (No Earn with Loyalty Voucher)', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Skip earning points if customer applied a Loyalty discount code.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="exclude_orders_with_loyalty_coupon" value="1" <?php checked( 'yes' === ( $cfg['exclude_orders_with_loyalty_coupon'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '3. Bonus Point Triggers (Independent Switches)', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Turn each bonus trigger On or Off individually and customize its exact point reward.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div class="wsp-lp-bonus-cards">
						<div class="wsp-lp-bonus-card">
							<div class="wsp-lp-bonus-head">
								<div>
									<strong><?php esc_html_e( 'First Order Welcome Bonus', 'wsp-elementor-product' ); ?></strong>
									<small><?php esc_html_e( 'One-time bonus awarded on a customer’s very first paid order.', 'wsp-elementor-product' ); ?></small>
								</div>
								<label class="wsp-toggle"><input type="checkbox" name="enable_first_order_bonus" value="1" <?php checked( 'yes' === ( $cfg['enable_first_order_bonus'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></label>
							</div>
							<div class="wsp-unit-input">
								<input type="number" min="0" name="first_order_bonus" value="<?php echo absint( $cfg['first_order_bonus'] ?? 100 ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
						</div>

						<div class="wsp-lp-bonus-card">
							<div class="wsp-lp-bonus-head">
								<div>
									<strong><?php esc_html_e( 'Account Sign-Up Bonus', 'wsp-elementor-product' ); ?></strong>
									<small><?php esc_html_e( 'Credited immediately when a shopper registers via WoodMart, Social Login, WooCommerce, or any login plugin.', 'wsp-elementor-product' ); ?></small>
								</div>
								<label class="wsp-toggle"><input type="checkbox" name="enable_signup_bonus" value="1" <?php checked( 'yes' === ( $cfg['enable_signup_bonus'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></label>
							</div>
							<div class="wsp-unit-input">
								<input type="number" min="0" name="signup_bonus" value="<?php echo absint( $cfg['signup_bonus'] ?? 50 ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
							<label class="wsp-lp-inline-check">
								<input type="checkbox" name="grant_signup_on_first_login" value="1" <?php checked( 'yes' === ( $cfg['grant_signup_on_first_login'] ?? 'no' ) ); ?> />
								<span><?php esc_html_e( 'Auto-grant on first login for existing / social accounts missing bonus', 'wsp-elementor-product' ); ?></span>
							</label>
						</div>

						<div class="wsp-lp-bonus-card">
							<div class="wsp-lp-bonus-head">
								<div>
									<strong><?php esc_html_e( 'Approved Product Review Bonus', 'wsp-elementor-product' ); ?></strong>
									<small><?php esc_html_e( 'Awarded once per review after store approval.', 'wsp-elementor-product' ); ?></small>
								</div>
								<label class="wsp-toggle"><input type="checkbox" name="enable_review_bonus" value="1" <?php checked( 'yes' === ( $cfg['enable_review_bonus'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></label>
							</div>
							<div class="wsp-unit-input">
								<input type="number" min="0" name="review_bonus" value="<?php echo absint( $cfg['review_bonus'] ?? 25 ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
							<label class="wsp-lp-inline-check">
								<input type="checkbox" name="require_verified_owner_for_review_bonus" value="1" <?php checked( 'yes' === ( $cfg['require_verified_owner_for_review_bonus'] ?? 'no' ) ); ?> />
								<span><?php esc_html_e( 'Verified Buyers Only (must have bought product)', 'wsp-elementor-product' ); ?></span>
							</label>
						</div>

						<div class="wsp-lp-bonus-card">
							<div class="wsp-lp-bonus-head">
								<div>
									<strong><?php esc_html_e( 'Photo / Video Review Bonus', 'wsp-elementor-product' ); ?></strong>
									<small><?php esc_html_e( 'Extra points when customer attaches photo or video media.', 'wsp-elementor-product' ); ?></small>
								</div>
								<label class="wsp-toggle"><input type="checkbox" name="enable_review_media_bonus" value="1" <?php checked( 'yes' === ( $cfg['enable_review_media_bonus'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></label>
							</div>
							<div class="wsp-unit-input">
								<input type="number" min="0" name="review_media_bonus" value="<?php echo absint( $cfg['review_media_bonus'] ?? 25 ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
						</div>

						<div class="wsp-lp-bonus-card">
							<div class="wsp-lp-bonus-head">
								<div>
									<strong><?php esc_html_e( 'Referral Program ("Invite & Earn")', 'wsp-elementor-product' ); ?></strong>
									<small><?php esc_html_e( 'Each customer gets a personal share link in My Account to invite friends.', 'wsp-elementor-product' ); ?></small>
								</div>
								<label class="wsp-toggle"><input type="checkbox" name="enable_referral_bonus" value="1" <?php checked( 'yes' === ( $cfg['enable_referral_bonus'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></label>
							</div>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
								<div>
									<label style="font-size:11px;display:block;margin-bottom:3px;"><?php esc_html_e( 'Inviter Reward', 'wsp-elementor-product' ); ?></label>
									<div class="wsp-unit-input">
										<input type="number" min="0" name="referral_inviter_bonus" value="<?php echo absint( $cfg['referral_inviter_bonus'] ?? 100 ); ?>" />
										<span><?php esc_html_e( 'pts', 'wsp-elementor-product' ); ?></span>
									</div>
								</div>
								<div>
									<label style="font-size:11px;display:block;margin-bottom:3px;"><?php esc_html_e( 'Friend Reward', 'wsp-elementor-product' ); ?></label>
									<div class="wsp-unit-input">
										<input type="number" min="0" name="referral_friend_bonus" value="<?php echo absint( $cfg['referral_friend_bonus'] ?? 50 ); ?>" />
										<span><?php esc_html_e( 'pts', 'wsp-elementor-product' ); ?></span>
									</div>
								</div>
							</div>
							<div style="margin-top:8px;">
								<select name="referral_trigger" style="width:100%;">
									<option value="first_order" <?php selected( $cfg['referral_trigger'] ?? 'first_order', 'first_order' ); ?>><?php esc_html_e( 'Award when friend completes 1st order (anti-fraud)', 'wsp-elementor-product' ); ?></option>
									<option value="signup" <?php selected( $cfg['referral_trigger'] ?? 'first_order', 'signup' ); ?>><?php esc_html_e( 'Award immediately when friend registers', 'wsp-elementor-product' ); ?></option>
								</select>
							</div>
						</div>

						<div class="wsp-lp-bonus-card">
							<div class="wsp-lp-bonus-head">
								<div>
									<strong><?php esc_html_e( 'Birthday Club Gift Points', 'wsp-elementor-product' ); ?></strong>
									<small><?php esc_html_e( 'Customers save their birth month/day and auto-receive annual birthday points & multilingual greeting email.', 'wsp-elementor-product' ); ?></small>
								</div>
								<label class="wsp-toggle"><input type="checkbox" name="enable_birthday_bonus" value="1" <?php checked( 'yes' === ( $cfg['enable_birthday_bonus'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></label>
							</div>
							<div class="wsp-unit-input">
								<input type="number" min="0" name="birthday_bonus" value="<?php echo absint( $cfg['birthday_bonus'] ?? 100 ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
						</div>

						<div class="wsp-lp-bonus-card">
							<div class="wsp-lp-bonus-head">
								<div>
									<strong><?php esc_html_e( 'Inactivity Points Expiration (Optional)', 'wsp-elementor-product' ); ?></strong>
									<small><?php esc_html_e( 'Expire points only after X days of zero points activity, with advance reminder email/SMS.', 'wsp-elementor-product' ); ?></small>
								</div>
								<label class="wsp-toggle"><input type="checkbox" name="enable_points_expiry" value="1" <?php checked( 'yes' === ( $cfg['enable_points_expiry'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></label>
							</div>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
								<div>
									<label style="font-size:11px;display:block;margin-bottom:3px;"><?php esc_html_e( 'Expire After', 'wsp-elementor-product' ); ?></label>
									<div class="wsp-unit-input">
										<input type="number" min="30" name="points_expiry_days" value="<?php echo absint( $cfg['points_expiry_days'] ?? 365 ); ?>" />
										<span><?php esc_html_e( 'Days', 'wsp-elementor-product' ); ?></span>
									</div>
								</div>
								<div>
									<label style="font-size:11px;display:block;margin-bottom:3px;"><?php esc_html_e( 'Warn Before', 'wsp-elementor-product' ); ?></label>
									<div class="wsp-unit-input">
										<input type="number" min="1" name="points_expiry_warn_days" value="<?php echo absint( $cfg['points_expiry_warn_days'] ?? 14 ); ?>" />
										<span><?php esc_html_e( 'Days', 'wsp-elementor-product' ); ?></span>
									</div>
								</div>
							</div>
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '4. Points Redemption & Discount Voucher Rules', 'wsp-elementor-product' ); ?></h2>
							<p><?php echo esc_html( sprintf( __( 'Define how many Loyalty Points convert into a discount in %1$s (%2$s). Vouchers auto-sync to your Coupon Wallet.', 'wsp-elementor-product' ), $cur_code, $cur_sym ) ); ?></p>
						</div>
						<label class="wsp-toggle" title="<?php esc_attr_e( 'Allow Customers to Redeem Points', 'wsp-elementor-product' ); ?>">
							<input type="checkbox" name="enable_redemption" value="1" <?php checked( 'yes' === ( $cfg['enable_redemption'] ?? 'yes' ) ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>

					<div class="wsp-lp-formula-box">
						<div class="wsp-lp-formula-row">
							<span class="wsp-lp-formula-word"><?php esc_html_e( 'Every', 'wsp-elementor-product' ); ?></span>
							<div class="wsp-unit-input">
								<input type="number" min="1" name="redeem_points_unit" id="wsp_lp_redeem_unit" value="<?php echo absint( $redeem_unit ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
							<span class="wsp-lp-formula-word">=</span>
							<div class="wsp-unit-input">
								<input type="number" step="0.01" min="0.01" name="redeem_currency_value" id="wsp_lp_redeem_val" value="<?php echo esc_attr( (string) $redeem_val ); ?>" />
								<span><?php echo esc_html( $cur_sym ); ?></span>
							</div>
							<span class="wsp-lp-formula-word"><?php esc_html_e( 'discount voucher', 'wsp-elementor-product' ); ?></span>
						</div>
						<div class="wsp-lp-live-example" data-wsp-lp-redeem-example>
							<?php
							$per_pt  = $redeem_val / $redeem_unit;
							$pts_per_one = $redeem_val > 0 ? round( $redeem_unit / $redeem_val, 1 ) : 0;
							echo esc_html(
								sprintf(
									/* translators: 1: points unit, 2: currency symbol, 3: value, 4: currency symbol, 5: per-point value, 6: pts per 1 currency unit, 7: currency symbol */
									__( 'Live Preview: %1$s Points = %2$s%3$s off (%4$s%5$s per point · %6$s Points = %7$s1.00).', 'wsp-elementor-product' ),
									number_format_i18n( $redeem_unit ),
									$cur_sym,
									number_format( $redeem_val, 2, '.', '' ),
									$cur_sym,
									number_format( $per_pt, 3, '.', '' ),
									(string) $pts_per_one,
									$cur_sym
								)
							);
							?>
						</div>
					</div>

					<div class="wsp-hub-settings-grid" style="margin-top:16px;">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Minimum Points per Redemption', 'wsp-elementor-product' ); ?></label>
							<div class="wsp-unit-input">
								<input type="number" min="1" name="min_redeem_points" value="<?php echo absint( $cfg['min_redeem_points'] ?? 100 ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Maximum Points per Voucher', 'wsp-elementor-product' ); ?></label>
							<div class="wsp-unit-input">
								<input type="number" min="1" name="max_redeem_points" value="<?php echo absint( $cfg['max_redeem_points'] ?? 10000 ); ?>" />
								<span><?php esc_html_e( 'Points', 'wsp-elementor-product' ); ?></span>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Generated Voucher Validity', 'wsp-elementor-product' ); ?></label>
							<div class="wsp-unit-input">
								<input type="number" min="0" name="coupon_expiry_days" value="<?php echo absint( $cfg['coupon_expiry_days'] ?? 60 ); ?>" />
								<span><?php esc_html_e( 'Days', 'wsp-elementor-product' ); ?></span>
							</div>
							<small class="wsp-field-hint"><?php esc_html_e( 'Set 0 so loyalty vouchers never expire.', 'wsp-elementor-product' ); ?></small>
						</div>
						<div class="wsp-hub-field">
							<label><?php echo esc_html( sprintf( __( 'Voucher Minimum Cart Spend (%s)', 'wsp-elementor-product' ), $cur_sym ) ); ?></label>
							<div class="wsp-unit-input">
								<input type="number" step="0.01" min="0" name="coupon_min_spend" value="<?php echo esc_attr( (string) ( $cfg['coupon_min_spend'] ?? 0 ) ); ?>" />
								<span><?php echo esc_html( $cur_sym ); ?></span>
							</div>
							<small class="wsp-field-hint"><?php esc_html_e( 'Set 0 for no minimum cart spend.', 'wsp-elementor-product' ); ?></small>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Exclude Sale Items on Voucher', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle"><input type="checkbox" name="coupon_exclude_sale" value="1" <?php checked( 'yes' === ( $cfg['coupon_exclude_sale'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></label>
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '5. VIP Loyalty Tiers & Earn Multipliers', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Reward loyal repeat shoppers with automatic tier progression and multiplier boosts. Add or remove tiers freely.', 'wsp-elementor-product' ); ?></p>
						</div>
						<div style="display:flex;align-items:center;gap:12px;">
							<button type="button" class="button button-secondary" data-wsp-lp-add-tier>+ <?php esc_html_e( 'Add New Tier', 'wsp-elementor-product' ); ?></button>
							<label class="wsp-toggle">
								<input type="checkbox" name="enable_tiers" value="1" <?php checked( 'yes' === ( $cfg['enable_tiers'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
					</div>
					<div class="wsp-i18n-matrix-scroll">
						<table class="widefat striped wsp-lp-tiers-table" data-wsp-lp-tiers-table data-next-index="<?php echo absint( count( $tiers ) ); ?>">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Tier Name (Default / EN)', 'wsp-elementor-product' ); ?></th>
									<?php foreach ( $tier_lc as $lc ) : ?>
										<th><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></th>
									<?php endforeach; ?>
									<th><?php esc_html_e( 'Min Lifetime Points', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Multiplier (x)', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Color', 'wsp-elementor-product' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( array_values( $tiers ) as $ti => $tier ) : ?>
									<tr>
										<td>
											<input type="hidden" name="tiers[<?php echo absint( $ti ); ?>][key]" value="<?php echo esc_attr( (string) ( $tier['key'] ?? 'tier' . $ti ) ); ?>" />
											<input type="text" name="tiers[<?php echo absint( $ti ); ?>][name]" value="<?php echo esc_attr( (string) ( $tier['name'] ?? '' ) ); ?>" required />
										</td>
										<?php foreach ( $tier_lc as $lc ) : ?>
											<?php
											$is_rtl_lang = in_array( $lc, array( 'fa', 'ar', 'he' ), true );
											$val_lc      = $tier['name_i18n'][ $lc ] ?? ( $tier[ 'name_' . $lc ] ?? '' );
											?>
											<td><input type="text" <?php echo $is_rtl_lang ? 'dir="rtl"' : ''; ?> name="tiers[<?php echo absint( $ti ); ?>][name_i18n][<?php echo esc_attr( $lc ); ?>]" value="<?php echo esc_attr( (string) $val_lc ); ?>" /></td>
										<?php endforeach; ?>
										<td>
											<div class="wsp-unit-input is-compact">
												<input type="number" min="0" name="tiers[<?php echo absint( $ti ); ?>][min_points]" value="<?php echo absint( $tier['min_points'] ?? 0 ); ?>" />
												<span><?php esc_html_e( 'pts', 'wsp-elementor-product' ); ?></span>
											</div>
										</td>
										<td>
											<div class="wsp-unit-input is-compact">
												<input type="number" min="1" step="0.05" name="tiers[<?php echo absint( $ti ); ?>][multiplier]" value="<?php echo esc_attr( (string) ( $tier['multiplier'] ?? 1 ) ); ?>" />
												<span>x</span>
											</div>
										</td>
										<td><input type="color" name="tiers[<?php echo absint( $ti ); ?>][color]" value="<?php echo esc_attr( (string) ( $tier['color'] ?? '#ad8348' ) ); ?>" /></td>
										<td>
											<button type="button" class="button button-link-delete wsp-gw-delete-btn" data-wsp-lp-del-tier title="<?php esc_attr_e( 'Remove tier', 'wsp-elementor-product' ); ?>">
												<span class="dashicons dashicons-trash"></span>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
					<template id="wsp-lp-tier-tpl">
						<tr>
							<td>
								<input type="hidden" name="tiers[__INDEX__][key]" value="" />
								<input type="text" name="tiers[__INDEX__][name]" value="" placeholder="<?php esc_attr_e( 'e.g. Platinum', 'wsp-elementor-product' ); ?>" required />
							</td>
							<?php foreach ( $tier_lc as $lc ) : ?>
								<?php $is_rtl_lang = in_array( $lc, array( 'fa', 'ar', 'he' ), true ); ?>
								<td><input type="text" <?php echo $is_rtl_lang ? 'dir="rtl"' : ''; ?> name="tiers[__INDEX__][name_i18n][<?php echo esc_attr( $lc ); ?>]" value="" /></td>
							<?php endforeach; ?>
							<td>
								<div class="wsp-unit-input is-compact">
									<input type="number" min="0" name="tiers[__INDEX__][min_points]" value="2500" />
									<span><?php esc_html_e( 'pts', 'wsp-elementor-product' ); ?></span>
								</div>
							</td>
							<td>
								<div class="wsp-unit-input is-compact">
									<input type="number" min="1" step="0.05" name="tiers[__INDEX__][multiplier]" value="1.5" />
									<span>x</span>
								</div>
							</td>
							<td><input type="color" name="tiers[__INDEX__][color]" value="#ad8348" /></td>
							<td>
								<button type="button" class="button button-link-delete wsp-gw-delete-btn" data-wsp-lp-del-tier title="<?php esc_attr_e( 'Remove tier', 'wsp-elementor-product' ); ?>">
									<span class="dashicons dashicons-trash"></span>
								</button>
							</td>
						</tr>
					</template>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '6. Editable Frontend Texts & Polylang Languages', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Every active Polylang language is detected automatically. Leave blank for smart automatic translations (Polylang String Translations & built-in dictionary), or override any wording per language.', 'wsp-elementor-product' ); ?></p>
						</div>
						<span class="wsp-hub-status-pill is-ready">
							<?php echo Polylang_Compat::is_polylang_active() ? esc_html__( 'Polylang Active', 'wsp-elementor-product' ) : esc_html__( 'Multi-Language Ready', 'wsp-elementor-product' ); ?>
						</span>
					</div>
					<div class="wsp-i18n-matrix-scroll">
						<table class="widefat striped wsp-i18n-matrix-table">
							<thead>
								<tr>
									<th style="min-width:210px;"><?php esc_html_e( 'Frontend Text / Element', 'wsp-elementor-product' ); ?></th>
									<?php foreach ( $langs as $lc ) : ?>
										<th style="min-width:190px;"><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></th>
									<?php endforeach; ?>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $text_rows as $tkey => $tmeta ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $tmeta['label'] ); ?></strong>
											<div style="font-size:11px;color:#646970;"><?php echo esc_html( $tmeta['default'] ); ?></div>
											<?php if ( ! empty( $tmeta['note'] ) ) : ?>
												<div style="font-size:10.5px;color:#8c632b;margin-top:2px;"><?php echo esc_html( $tmeta['note'] ); ?></div>
											<?php endif; ?>
										</td>
										<?php foreach ( $langs as $lc ) : ?>
											<?php $is_rtl_lang = in_array( $lc, array( 'fa', 'ar', 'he' ), true ); ?>
											<td>
												<input
													type="text"
													<?php echo $is_rtl_lang ? 'dir="rtl"' : ''; ?>
													name="ui_texts[<?php echo esc_attr( $tkey ); ?>][<?php echo esc_attr( $lc ); ?>]"
													value="<?php echo esc_attr( (string) ( $ui_texts[ $tkey ][ $lc ] ?? '' ) ); ?>"
													placeholder="<?php echo esc_attr__( 'Auto (Polylang)', 'wsp-elementor-product' ); ?>"
												/>
											</td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>

				<div class="wsp-hub-save-bar">
					<button type="submit" class="button button-primary button-hero">
						<?php esc_html_e( 'Save Loyalty Engine Rules, Tiers & Texts', 'wsp-elementor-product' ); ?>
					</button>
				</div>
			</form>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Shortcodes & Cart Snippet Integration', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'The Cart Top Progress Bar auto-injects at the top of your Cart page automatically. If your Cart uses a custom PHP snippet without standard hooks, you can also paste the shortcode anywhere inside your snippet:', 'wsp-elementor-product' ); ?></p>
					</div>
				</div>
				<div style="display:flex;gap:12px;flex-wrap:wrap;">
					<code>[wsp_cart_loyalty_bar]</code>
					<code>[wsp_loyalty_account]</code>
					<code>[wsp_loyalty_dashboard_card]</code>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Render Tab 2: Full Customers & Members Points Manager (WoodMart, Social Login, WooCommerce, All Plugins).
	 *
	 * @param array<string, mixed> $cfg     Plugin loyalty config.
	 * @param string               $cur_sym Store currency symbol.
	 */
	private static function render_customers_manager_tab( array $cfg, string $cur_sym ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$filter   = isset( $_GET['f'] ) ? sanitize_key( wp_unslash( $_GET['f'] ) ) : 'all';
		$lang_f   = isset( $_GET['lang_f'] ) ? sanitize_key( wp_unslash( $_GET['lang_f'] ) ) : '';
		$orderby  = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'registered';
		$paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$expanded = absint( $_GET['expanded'] ?? 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$langs    = Polylang_Compat::get_active_languages();
		$per_page = 25;
		$args     = array(
			'number'  => $per_page,
			'paged'   => $paged,
			'orderby' => 'registered',
			'order'   => 'DESC',
		);

		if ( '' !== $search ) {
			if ( is_numeric( $search ) ) {
				$args['include'] = array( absint( $search ) );
			} else {
				$args['search']         = '*' . $search . '*';
				$args['search_columns'] = array( 'user_login', 'user_email', 'display_name', 'user_nicename' );
			}
		}

		$meta_clauses = array();

		if ( 'customers_only' === $filter ) {
			$args['role__in'] = array( 'customer', 'subscriber' );
		} elseif ( 'with_points' === $filter ) {
			$meta_clauses[] = array(
				'key'     => self::META_BALANCE,
				'value'   => 0,
				'compare' => '>',
				'type'    => 'NUMERIC',
			);
		} elseif ( 'zero_points' === $filter ) {
			$meta_clauses[] = array(
				'relation' => 'OR',
				array(
					'key'     => self::META_BALANCE,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::META_BALANCE,
					'value'   => 0,
					'compare' => '<=',
					'type'    => 'NUMERIC',
				),
			);
		} elseif ( 'woodmart_social' === $filter ) {
			$meta_clauses[] = array(
				'relation' => 'OR',
				array(
					'key'     => self::META_REG_SOURCE,
					'value'   => array( 'woodmart_social', 'woodmart_wc' ),
					'compare' => 'IN',
				),
				array(
					'key'     => 'woodmart_auth_provider',
					'compare' => 'EXISTS',
				),
			);
		} elseif ( 'veltron_auth' === $filter ) {
			$meta_clauses[] = array(
				'key'     => 'wsp_auth_source',
				'compare' => 'EXISTS',
			);
		}

		if ( '' !== $lang_f && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			$meta_clauses[] = array(
				'key'     => Loyalty_Notifications::META_USER_LANG,
				'value'   => $lang_f,
				'compare' => '=',
			);
		}

		if ( ! empty( $meta_clauses ) ) {
			if ( count( $meta_clauses ) > 1 ) {
				$meta_clauses['relation'] = 'AND';
			}
			$args['meta_query'] = $meta_clauses; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		if ( 'balance' === $orderby ) {
			$args['meta_key'] = self::META_BALANCE;
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		} elseif ( 'lifetime' === $orderby ) {
			$args['meta_key'] = self::META_LIFETIME;
			$args['orderby']  = 'meta_value_num';
			$args['order']    = 'DESC';
		} elseif ( 'name' === $orderby ) {
			$args['orderby'] = 'display_name';
			$args['order']   = 'ASC';
		}

		$user_query  = new \WP_User_Query( $args );
		$users       = (array) $user_query->get_results();
		$total_found = (int) $user_query->get_total();
		$total_pages = max( 1, (int) ceil( $total_found / $per_page ) );
		$signup_pts  = max( 0, (int) ( $cfg['signup_bonus'] ?? 0 ) );
		?>
		<section class="wsp-hub-card">
			<div class="wsp-hub-card-head">
				<div>
					<h2><?php esc_html_e( 'Registered Customers & Members Directory', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'View and manage every customer registered via Veltron Auth Studio (SMS/Email OTP, Google, Register), WooCommerce, Theme Login/Social, or third-party auth plugins. Inspect their tracked Polylang language, adjust points with instant Email/SMS notification, or manage vouchers inline.', 'wsp-elementor-product' ); ?></p>
				</div>
				<?php if ( $signup_pts > 0 && 'yes' === ( $cfg['enable_signup_bonus'] ?? 'yes' ) ) : ?>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( sprintf( __( 'Grant the +%d Sign-Up Bonus to all customers/subscribers who have not received it yet?', 'wsp-elementor-product' ), $signup_pts ) ); ?>');">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_BULK ); ?>" />
						<input type="hidden" name="bulk_op" value="award_missing_signup" />
						<?php wp_nonce_field( self::NONCE_BULK ); ?>
						<button type="submit" class="button button-secondary">
							★ <?php echo esc_html( sprintf( __( 'Grant Missing Sign-Up Bonus (+%d pts)', 'wsp-elementor-product' ), $signup_pts ) ); ?>
						</button>
					</form>
				<?php endif; ?>
			</div>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wsp-cust-filterbar">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
				<input type="hidden" name="tab" value="customers" />
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search name, email, username or User ID...', 'wsp-elementor-product' ); ?>" class="regular-text" />
				<select name="f">
					<option value="all" <?php selected( $filter, 'all' ); ?>><?php esc_html_e( 'All Registered Users', 'wsp-elementor-product' ); ?></option>
					<option value="customers_only" <?php selected( $filter, 'customers_only' ); ?>><?php esc_html_e( 'Customers & Subscribers Only', 'wsp-elementor-product' ); ?></option>
					<option value="with_points" <?php selected( $filter, 'with_points' ); ?>><?php esc_html_e( 'With Points Balance (> 0)', 'wsp-elementor-product' ); ?></option>
					<option value="zero_points" <?php selected( $filter, 'zero_points' ); ?>><?php esc_html_e( 'Zero Balance (0 pts)', 'wsp-elementor-product' ); ?></option>
					<option value="veltron_auth" <?php selected( $filter, 'veltron_auth' ); ?>><?php esc_html_e( 'Veltron Auth Studio (OTP / Google)', 'wsp-elementor-product' ); ?></option>
					<option value="woodmart_social" <?php selected( $filter, 'woodmart_social' ); ?>><?php esc_html_e( 'Theme Login / Social', 'wsp-elementor-product' ); ?></option>
				</select>
				<select name="lang_f">
					<option value="" <?php selected( $lang_f, '' ); ?>><?php esc_html_e( 'All Languages', 'wsp-elementor-product' ); ?></option>
					<?php foreach ( $langs as $lc ) : ?>
						<option value="<?php echo esc_attr( $lc ); ?>" <?php selected( $lang_f, $lc ); ?>><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="sort">
					<option value="registered" <?php selected( $orderby, 'registered' ); ?>><?php esc_html_e( 'Sort: Newest Registered', 'wsp-elementor-product' ); ?></option>
					<option value="balance" <?php selected( $orderby, 'balance' ); ?>><?php esc_html_e( 'Sort: Highest Points Balance', 'wsp-elementor-product' ); ?></option>
					<option value="lifetime" <?php selected( $orderby, 'lifetime' ); ?>><?php esc_html_e( 'Sort: Highest Lifetime Points', 'wsp-elementor-product' ); ?></option>
					<option value="name" <?php selected( $orderby, 'name' ); ?>><?php esc_html_e( 'Sort: Name A–Z', 'wsp-elementor-product' ); ?></option>
				</select>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'wsp-elementor-product' ); ?></button>
				<?php if ( '' !== $search || 'all' !== $filter || '' !== $lang_f ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=customers' ) ); ?>" class="button"><?php esc_html_e( 'Reset', 'wsp-elementor-product' ); ?></a>
				<?php endif; ?>
				<span class="wsp-cust-count-note">
					<?php
					printf(
						/* translators: %s: matching user count */
						esc_html__( 'Showing %s matching members', 'wsp-elementor-product' ),
						esc_html( number_format_i18n( $total_found ) )
					);
					?>
				</span>
			</form>

			<div class="wsp-i18n-matrix-scroll">
				<table class="widefat striped wsp-cust-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Customer / Member', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Language & Contact', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Sign-Up Source', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Orders & Spend', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'VIP Tier & Lifetime', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Current Balance', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Registered', 'wsp-elementor-product' ); ?></th>
							<th style="text-align:end;"><?php esc_html_e( 'Manage', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $users ) ) : ?>
							<tr>
								<td colspan="8"><?php esc_html_e( 'No matching users or customers found.', 'wsp-elementor-product' ); ?></td>
							</tr>
						<?php else : ?>
							<?php foreach ( $users as $u ) : ?>
								<?php
								if ( ! $u instanceof \WP_User ) {
									continue;
								}
								$uid         = (int) $u->ID;
								$bal         = self::get_user_balance( $uid );
								$worth       = self::points_to_currency( $bal );
								$life        = self::get_user_lifetime_points( $uid );
								$tier        = self::get_user_tier_info( $uid );
								$src         = self::detect_user_auth_source( $u );
								$user_lang   = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_lang( $uid ) : 'en';
								$user_phone  = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_phone( $uid ) : '';
								$lang_src    = (string) get_user_meta( $uid, '_wsp_user_lang_source', true );
								$order_count = function_exists( 'wc_get_customer_order_count' ) ? (int) wc_get_customer_order_count( $uid ) : 0;
								$total_spent = function_exists( 'wc_get_customer_total_spent' ) ? (float) wc_get_customer_total_spent( $uid ) : 0.0;
								$has_signup  = self::user_has_type( $uid, 'signup_bonus' );
								$is_open     = ( $expanded === $uid );
								$roles_list  = ! empty( $u->roles ) ? implode( ', ', $u->roles ) : '—';
								?>
								<tr class="wsp-cust-main-row <?php echo $is_open ? 'is-expanded' : ''; ?>">
									<td>
										<div class="wsp-cust-identity">
											<?php echo get_avatar( $uid, 34, '', '', array( 'class' => 'wsp-cust-avatar' ) ); ?>
											<div>
												<strong><?php echo esc_html( $u->display_name ?: $u->user_login ); ?></strong>
												<span class="wsp-cust-id-tag">#<?php echo absint( $uid ); ?> · <?php echo esc_html( $roles_list ); ?></span>
												<div class="wsp-cust-email"><?php echo esc_html( $u->user_email ); ?></div>
											</div>
										</div>
									</td>
									<td>
										<span class="wsp-lang-pill" data-lang="<?php echo esc_attr( $user_lang ); ?>">
											<?php echo esc_html( strtoupper( $user_lang ) . ' · ' . Polylang_Compat::get_language_display( $user_lang ) ); ?>
										</span>
										<?php if ( '' !== $user_phone ) : ?>
											<div class="wsp-cust-sub"><?php echo esc_html( $user_phone ); ?></div>
										<?php elseif ( '' !== $lang_src ) : ?>
											<div class="wsp-cust-sub"><?php echo esc_html( sprintf( __( 'via %s', 'wsp-elementor-product' ), str_replace( '_', ' ', $lang_src ) ) ); ?></div>
										<?php endif; ?>
									</td>
									<td>
										<span class="wsp-source-pill" style="--wsp-src-color: <?php echo esc_attr( $src['color'] ); ?>;">
											<?php echo esc_html( $src['label'] ); ?>
										</span>
									</td>
									<td>
										<strong><?php echo esc_html( sprintf( _n( '%s order', '%s orders', $order_count, 'wsp-elementor-product' ), number_format_i18n( $order_count ) ) ); ?></strong>
										<div class="wsp-cust-sub"><?php echo wp_kses_post( wc_price( $total_spent ) ); ?></div>
									</td>
									<td>
										<span class="wsp-tier-pill" style="--wsp-tier-color: <?php echo esc_attr( (string) ( $tier['color'] ?? '#ad8348' ) ); ?>;">
											★ <?php echo esc_html( (string) ( $tier['name'] ?? 'Member' ) ); ?>
										</span>
										<div class="wsp-cust-sub"><?php echo esc_html( sprintf( __( 'Lifetime: %s pts', 'wsp-elementor-product' ), number_format_i18n( $life ) ) ); ?></div>
									</td>
									<td>
										<strong class="wsp-cust-bal"><?php echo esc_html( number_format_i18n( $bal ) ); ?> <?php esc_html_e( 'pts', 'wsp-elementor-product' ); ?></strong>
										<div class="wsp-cust-sub">≈ <?php echo wp_kses_post( wc_price( $worth ) ); ?></div>
									</td>
									<td>
										<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $u->user_registered ) ) ); ?>
										<div class="wsp-cust-sub">
											<?php echo $has_signup ? '<span style="color:#15803d;">✓ ' . esc_html__( 'Sign-up bonus ok', 'wsp-elementor-product' ) . '</span>' : '<span style="color:#9a7038;">' . esc_html__( 'No sign-up bonus', 'wsp-elementor-product' ) . '</span>'; ?>
										</div>
									</td>
									<td style="text-align:end;white-space:nowrap;">
										<button type="button" class="button button-secondary button-small" data-wsp-toggle-cust-drawer="<?php echo absint( $uid ); ?>">
											<?php esc_html_e( 'Edit Points & History', 'wsp-elementor-product' ); ?>
										</button>
									</td>
								</tr>
								<tr class="wsp-cust-drawer-row" data-wsp-cust-drawer="<?php echo absint( $uid ); ?>" <?php echo $is_open ? '' : 'hidden'; ?>>
									<td colspan="8">
										<?php
										$u_history  = self::get_user_history( $uid, 12 );
										$u_vouchers = self::get_user_vouchers( $uid );
										?>
										<div class="wsp-cust-drawer-grid">
											<div class="wsp-cust-drawer-box">
												<h4><?php esc_html_e( 'Modify Customer Points Balance', 'wsp-elementor-product' ); ?></h4>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-cust-edit-form">
													<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADJUST ); ?>" />
													<input type="hidden" name="user_ident" value="<?php echo absint( $uid ); ?>" />
													<input type="hidden" name="return_tab" value="customers" />
													<?php wp_nonce_field( self::NONCE_ADJUST ); ?>
													<div class="wsp-cust-edit-controls">
														<select name="adjust_mode">
															<option value="add"><?php esc_html_e( '+ Add Points', 'wsp-elementor-product' ); ?></option>
															<option value="subtract"><?php esc_html_e( '- Subtract Points', 'wsp-elementor-product' ); ?></option>
															<option value="set"><?php esc_html_e( '= Set Exact Balance', 'wsp-elementor-product' ); ?></option>
														</select>
														<input type="number" min="0" name="points_delta" required placeholder="50" />
														<input type="text" name="reason" placeholder="<?php esc_attr_e( 'Reason note (shown in history)...', 'wsp-elementor-product' ); ?>" />
														<button type="submit" class="button button-primary"><?php esc_html_e( 'Update Balance', 'wsp-elementor-product' ); ?></button>
													</div>
													<label class="wsp-cust-notify-check">
														<input type="checkbox" name="notify_customer" value="1" checked />
														<?php
														printf(
															/* translators: %s: language name */
															esc_html__( 'Send Email & SMS notification to customer in %s', 'wsp-elementor-product' ),
															esc_html( Polylang_Compat::get_language_display( $user_lang ) )
														);
														?>
													</label>
												</form>

												<?php if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) : ?>
													<h4 style="margin-top:16px;"><?php esc_html_e( 'Tracked Language & SMS Mobile Override', 'wsp-elementor-product' ); ?></h4>
													<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-cust-lang-form">
														<input type="hidden" name="action" value="<?php echo esc_attr( Loyalty_Notifications::NONCE_USER_LANG ); ?>" />
														<input type="hidden" name="user_id" value="<?php echo absint( $uid ); ?>" />
														<?php wp_nonce_field( Loyalty_Notifications::NONCE_USER_LANG ); ?>
														<select name="user_lang">
															<?php foreach ( $langs as $lc ) : ?>
																<option value="<?php echo esc_attr( $lc ); ?>" <?php selected( $user_lang, $lc ); ?>><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></option>
															<?php endforeach; ?>
														</select>
														<input type="text" name="user_phone" value="<?php echo esc_attr( $user_phone ); ?>" placeholder="<?php esc_attr_e( 'Mobile phone (+...)', 'wsp-elementor-product' ); ?>" />
														<button type="submit" class="button button-secondary button-small"><?php esc_html_e( 'Save Language / Phone', 'wsp-elementor-product' ); ?></button>
													</form>
												<?php endif; ?>
												<div class="wsp-cust-quick-links">
													<?php if ( ! $has_signup && $signup_pts > 0 ) : ?>
														<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
															<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_BULK ); ?>" />
															<input type="hidden" name="bulk_op" value="award_single_signup" />
															<input type="hidden" name="user_id" value="<?php echo absint( $uid ); ?>" />
															<?php wp_nonce_field( self::NONCE_BULK ); ?>
															<button type="submit" class="button button-small">
																★ <?php echo esc_html( sprintf( __( 'Award Sign-Up Bonus (+%d)', 'wsp-elementor-product' ), $signup_pts ) ); ?>
															</button>
														</form>
													<?php endif; ?>
													<a href="<?php echo esc_url( get_edit_user_link( $uid ) ); ?>" class="button button-small" target="_blank">
														<?php esc_html_e( 'Open WP Profile ↗', 'wsp-elementor-product' ); ?>
													</a>
													<?php if ( $order_count > 0 ) : ?>
														<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=shop_order&_customer_user=' . $uid ) ); ?>" class="button button-small" target="_blank">
															<?php esc_html_e( 'View Orders ↗', 'wsp-elementor-product' ); ?>
														</a>
													<?php endif; ?>
												</div>

												<h4 style="margin-top:16px;"><?php esc_html_e( 'Active Reward Vouchers', 'wsp-elementor-product' ); ?></h4>
												<?php if ( empty( $u_vouchers ) ) : ?>
													<p class="wsp-cust-sub"><?php esc_html_e( 'No active unredeemed vouchers for this customer.', 'wsp-elementor-product' ); ?></p>
												<?php else : ?>
													<ul class="wsp-cust-vouchers-list">
														<?php foreach ( $u_vouchers as $uv ) : ?>
															<li>
																<code><?php echo esc_html( (string) $uv['code'] ); ?></code>
																<strong><?php echo wp_kses_post( wc_price( (float) $uv['amount'] ) ); ?></strong>
																<?php if ( '' !== (string) $uv['expires'] ) : ?>
																	<span>(<?php echo esc_html( sprintf( __( 'exp %s', 'wsp-elementor-product' ), $uv['expires'] ) ); ?>)</span>
																<?php endif; ?>
																<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Revoke and trash this customer voucher?', 'wsp-elementor-product' ) ); ?>');">
																	<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_BULK ); ?>" />
																	<input type="hidden" name="bulk_op" value="revoke_voucher" />
																	<input type="hidden" name="coupon_id" value="<?php echo absint( $uv['id'] ); ?>" />
																	<input type="hidden" name="user_id" value="<?php echo absint( $uid ); ?>" />
																	<?php wp_nonce_field( self::NONCE_BULK ); ?>
																	<button type="submit" class="button-link-delete"><?php esc_html_e( 'Revoke', 'wsp-elementor-product' ); ?></button>
																</form>
															</li>
														<?php endforeach; ?>
													</ul>
												<?php endif; ?>
											</div>

											<div class="wsp-cust-drawer-box">
												<h4><?php esc_html_e( 'Recent Points History (Last 12 Entries)', 'wsp-elementor-product' ); ?></h4>
												<?php if ( empty( $u_history ) ) : ?>
													<p class="wsp-cust-sub"><?php esc_html_e( 'No points ledger entries recorded yet for this user.', 'wsp-elementor-product' ); ?></p>
												<?php else : ?>
													<table class="widefat striped">
														<thead>
															<tr>
																<th><?php esc_html_e( 'Date', 'wsp-elementor-product' ); ?></th>
																<th><?php esc_html_e( 'Delta', 'wsp-elementor-product' ); ?></th>
																<th><?php esc_html_e( 'Balance', 'wsp-elementor-product' ); ?></th>
																<th><?php esc_html_e( 'Note', 'wsp-elementor-product' ); ?></th>
															</tr>
														</thead>
														<tbody>
															<?php foreach ( $u_history as $uh ) : ?>
																<?php $d = (int) ( $uh['points'] ?? 0 ); ?>
																<tr>
																	<td><?php echo esc_html( (string) $uh['created_at'] ); ?></td>
																	<td style="font-weight:700;color:<?php echo $d >= 0 ? '#15803d' : '#b91c1c'; ?>;">
																		<?php echo esc_html( ( $d >= 0 ? '+' : '' ) . number_format_i18n( $d ) ); ?>
																	</td>
																	<td><?php echo esc_html( number_format_i18n( (int) ( $uh['balance_after'] ?? 0 ) ) ); ?></td>
																	<td><?php echo '' !== trim( (string) ( $uh['note'] ?? '' ) ) ? esc_html( (string) $uh['note'] ) : '—'; ?></td>
																</tr>
															<?php endforeach; ?>
														</tbody>
													</table>
												<?php endif; ?>
											</div>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg(
										array(
											'page'   => self::MENU_SLUG,
											'tab'    => 'customers',
											's'      => $search,
											'f'      => $filter,
											'lang_f' => $lang_f,
											'sort'   => $orderby,
											'paged'  => '%#%',
										),
										admin_url( 'admin.php' )
									),
									'format'    => '',
									'current'   => $paged,
									'total'     => $total_pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render Tab 3: Full Points Ledger & Manual Quick Adjuster.
	 */
	private static function render_ledger_tab(): void {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent_ledger = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY id DESC LIMIT 100", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<div class="wsp-hub-two-col">
			<section class="wsp-hub-card">
				<h2><?php esc_html_e( 'Quick Adjust Customer Points', 'wsp-elementor-product' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADJUST ); ?>" />
					<input type="hidden" name="return_tab" value="ledger" />
					<?php wp_nonce_field( self::NONCE_ADJUST ); ?>
					<p>
						<label><?php esc_html_e( 'Customer Email, Username or User ID', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="user_ident" class="regular-text" required placeholder="customer@example.com" style="width:100%;" />
					</p>
					<p>
						<label><?php esc_html_e( 'Mode', 'wsp-elementor-product' ); ?></label>
						<select name="adjust_mode" style="width:100%;">
							<option value="delta"><?php esc_html_e( 'Add / Subtract (+/- Points)', 'wsp-elementor-product' ); ?></option>
							<option value="set"><?php esc_html_e( 'Set Exact Balance', 'wsp-elementor-product' ); ?></option>
						</select>
					</p>
					<p>
						<label><?php esc_html_e( 'Points Amount (e.g. 100 or -50)', 'wsp-elementor-product' ); ?></label>
						<input type="number" name="points_delta" required placeholder="100 or -50" style="width:100%;" />
					</p>
					<p>
						<label><?php esc_html_e( 'Reason Note', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="reason" placeholder="<?php esc_attr_e( 'VIP goodwill bonus', 'wsp-elementor-product' ); ?>" style="width:100%;" />
					</p>
					<p>
						<label><input type="checkbox" name="notify_customer" value="1" checked /> <?php esc_html_e( 'Notify customer via Email / SMS in their language', 'wsp-elementor-product' ); ?></label>
					</p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply Points Adjustment', 'wsp-elementor-product' ); ?></button>
				</form>
			</section>

			<section class="wsp-hub-card">
				<h2><?php esc_html_e( 'Latest 100 Points Ledger Entries', 'wsp-elementor-product' ); ?></h2>
				<?php if ( empty( $recent_ledger ) ) : ?>
					<p><?php esc_html_e( 'No transactions recorded yet.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<div class="wsp-i18n-matrix-scroll">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Customer', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Delta', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Balance', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Type', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Note', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Date', 'wsp-elementor-product' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $recent_ledger as $r ) : ?>
									<?php
									$u   = get_user_by( 'id', (int) $r['user_id'] );
									$pts = (int) $r['points'];
									?>
									<tr>
										<td>
											<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=awarded&expanded=' . (int) $r['user_id'] . '&s=' . (int) $r['user_id'] ) ); ?>">
												<?php echo esc_html( $u ? $u->user_email : '#' . (int) $r['user_id'] ); ?>
											</a>
										</td>
										<td style="font-weight:700;color:<?php echo $pts >= 0 ? '#15803d' : '#b91c1c'; ?>;">
											<?php echo esc_html( ( $pts >= 0 ? '+' : '' ) . $pts ); ?>
										</td>
										<td><?php echo esc_html( number_format_i18n( (int) $r['balance_after'] ) ); ?></td>
										<td><code><?php echo esc_html( (string) $r['type'] ); ?></code></td>
										<td><?php echo '' !== trim( (string) $r['note'] ) ? esc_html( (string) $r['note'] ) : '—'; ?></td>
										<td><?php echo esc_html( (string) $r['created_at'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Aggregate fast KPI stats for Points Holders (Awarded Members).
	 *
	 * @return array{holders_count: int, active_balance: int, total_redeemed: int, lang_counts: array<string, int>}
	 */
	public static function get_awarded_kpi_summary(): array {
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();

		// Distinct users who appear in ledger OR hold > 0 balance / lifetime points.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$holders = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT uid) FROM (
					SELECT user_id AS uid FROM {$table}
					UNION
					SELECT user_id AS uid FROM {$wpdb->usermeta} WHERE meta_key IN (%s, %s) AND CAST(meta_value AS SIGNED) > 0
				) AS t INNER JOIN {$wpdb->users} u ON u.ID = t.uid", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::META_BALANCE,
				self::META_LIFETIME
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$active_bal = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(CAST(um.meta_value AS SIGNED)), 0)
				FROM {$wpdb->usermeta} um
				INNER JOIN {$wpdb->users} u ON u.ID = um.user_id
				WHERE um.meta_key = %s AND CAST(um.meta_value AS SIGNED) > 0",
				self::META_BALANCE
			)
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$redeemed = (int) $wpdb->get_var(
			"SELECT COALESCE(SUM(ABS(points)), 0) FROM {$table} WHERE type = 'redeem_coupon'" // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		return array(
			'holders_count'  => $holders,
			'active_balance' => $active_bal,
			'total_redeemed' => $redeemed,
			'lang_counts'    => class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_language_distribution_stats() : array(),
		);
	}

	/**
	 * Query Points Holders (exclusively users who have received or hold loyalty points),
	 * enriched with per-source ledger totals, last activity, and language metadata.
	 *
	 * @param array<string, mixed> $args Query parameters (search, source, lang, sort, page, per_page).
	 * @return array{rows: array<int, array<string, mixed>>, total: int}
	 */
	private static function query_awarded_members( array $args ): array {
		self::maybe_install_schema();
		global $wpdb;
		$table   = self::table_name();
		$search  = trim( (string) ( $args['search'] ?? '' ) );
		$source  = sanitize_key( (string) ( $args['source'] ?? 'all' ) );
		$lang_f  = sanitize_key( (string) ( $args['lang'] ?? '' ) );
		$sort    = sanitize_key( (string) ( $args['sort'] ?? 'balance' ) );
		$page    = max( 1, (int) ( $args['page'] ?? 1 ) );
		$per     = max( 1, (int) ( $args['per_page'] ?? 25 ) );
		$offset  = ( $page - 1 ) * $per;

		$agg_sql = "SELECT
				l.user_id,
				SUM(CASE WHEN l.type = 'order_earn' THEN l.points ELSE 0 END) AS pts_orders,
				SUM(CASE WHEN l.type = 'first_order' THEN l.points ELSE 0 END) AS pts_first_order,
				SUM(CASE WHEN l.type = 'signup_bonus' THEN l.points ELSE 0 END) AS pts_signup,
				SUM(CASE WHEN l.type IN ('review_bonus','review_media_bonus') THEN l.points ELSE 0 END) AS pts_reviews,
				SUM(CASE WHEN l.type = 'referral_bonus' THEN l.points ELSE 0 END) AS pts_referral,
				SUM(CASE WHEN l.type = 'birthday_bonus' THEN l.points ELSE 0 END) AS pts_birthday,
				SUM(CASE WHEN l.type = 'admin_adjust' THEN l.points ELSE 0 END) AS pts_admin,
				SUM(CASE WHEN l.type = 'redeem_coupon' THEN ABS(l.points) ELSE 0 END) AS pts_redeemed,
				SUM(CASE WHEN l.type IN ('order_clawback','points_expired') THEN l.points ELSE 0 END) AS pts_deducted,
				COUNT(*) AS tx_count,
				MAX(l.created_at) AS last_tx_at
			FROM {$table} l
			GROUP BY l.user_id";

		$where   = array( '(agg.user_id IS NOT NULL OR COALESCE(CAST(mb.meta_value AS SIGNED), 0) > 0 OR COALESCE(CAST(ml.meta_value AS SIGNED), 0) > 0)' );
		$params  = array( self::META_BALANCE, self::META_LIFETIME, Loyalty_Notifications::META_USER_LANG );

		if ( '' !== $search ) {
			$like = '%' . $wpdb->esc_like( $search ) . '%';
			if ( is_numeric( $search ) ) {
				$where[]  = '(u.ID = %d OR u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s)';
				$params[] = absint( $search );
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			} else {
				$where[]  = '(u.user_login LIKE %s OR u.user_email LIKE %s OR u.display_name LIKE %s)';
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}
		}

		if ( '' !== $lang_f ) {
			$where[]  = "LOWER(COALESCE(mlang.meta_value, '')) = %s";
			$params[] = strtolower( $lang_f );
		}

		if ( 'positive_balance' === $source ) {
			$where[] = 'COALESCE(CAST(mb.meta_value AS SIGNED), 0) > 0';
		} elseif ( 'orders' === $source ) {
			$where[] = '(COALESCE(agg.pts_orders, 0) > 0 OR COALESCE(agg.pts_first_order, 0) > 0)';
		} elseif ( 'admin_adjust' === $source ) {
			$where[] = 'COALESCE(agg.pts_admin, 0) != 0';
		} elseif ( 'signup_bonus' === $source ) {
			$where[] = 'COALESCE(agg.pts_signup, 0) > 0';
		} elseif ( 'reviews' === $source ) {
			$where[] = 'COALESCE(agg.pts_reviews, 0) > 0';
		} elseif ( 'referral_bonus' === $source ) {
			$where[] = 'COALESCE(agg.pts_referral, 0) > 0';
		} elseif ( 'birthday_bonus' === $source ) {
			$where[] = 'COALESCE(agg.pts_birthday, 0) > 0';
		} elseif ( 'redeemed' === $source ) {
			$where[] = 'COALESCE(agg.pts_redeemed, 0) > 0';
		}

		$order_sql = 'balance DESC, lifetime DESC';
		if ( 'lifetime' === $sort ) {
			$order_sql = 'lifetime DESC, balance DESC';
		} elseif ( 'recent' === $sort ) {
			$order_sql = 'COALESCE(agg.last_tx_at, u.user_registered) DESC';
		} elseif ( 'name' === $sort ) {
			$order_sql = 'u.display_name ASC';
		}

		$base_from = "FROM {$wpdb->users} u
			LEFT JOIN ({$agg_sql}) agg ON agg.user_id = u.ID
			LEFT JOIN {$wpdb->usermeta} mb ON mb.user_id = u.ID AND mb.meta_key = %s
			LEFT JOIN {$wpdb->usermeta} ml ON ml.user_id = u.ID AND ml.meta_key = %s
			LEFT JOIN {$wpdb->usermeta} mlang ON mlang.user_id = u.ID AND mlang.meta_key = %s
			WHERE " . implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) {$base_from}", $params ) );

		$select_sql = "SELECT
				u.ID AS user_id,
				COALESCE(CAST(mb.meta_value AS SIGNED), 0) AS balance,
				COALESCE(CAST(ml.meta_value AS SIGNED), 0) AS lifetime,
				COALESCE(mlang.meta_value, '') AS tracked_lang,
				COALESCE(agg.pts_orders, 0) AS pts_orders,
				COALESCE(agg.pts_first_order, 0) AS pts_first_order,
				COALESCE(agg.pts_signup, 0) AS pts_signup,
				COALESCE(agg.pts_reviews, 0) AS pts_reviews,
				COALESCE(agg.pts_referral, 0) AS pts_referral,
				COALESCE(agg.pts_birthday, 0) AS pts_birthday,
				COALESCE(agg.pts_admin, 0) AS pts_admin,
				COALESCE(agg.pts_redeemed, 0) AS pts_redeemed,
				COALESCE(agg.pts_deducted, 0) AS pts_deducted,
				COALESCE(agg.tx_count, 0) AS tx_count,
				COALESCE(agg.last_tx_at, u.user_registered) AS last_tx_at
			{$base_from}
			ORDER BY {$order_sql}
			LIMIT %d OFFSET %d";

		$query_params   = $params;
		$query_params[] = $per;
		$query_params[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$rows = $wpdb->get_results( $wpdb->prepare( $select_sql, $query_params ), ARRAY_A );

		return array(
			'rows'  => is_array( $rows ) ? $rows : array(),
			'total' => $total,
		);
	}

	/**
	 * Export Rewarded Members (Points Holders) as clean UTF-8 CSV.
	 */
	public static function handle_export_awarded_csv(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_EXPORT_AWARDED );

		$res = self::query_awarded_members(
			array(
				'search'   => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '',
				'source'   => isset( $_REQUEST['src'] ) ? sanitize_key( wp_unslash( $_REQUEST['src'] ) ) : 'all',
				'lang'     => isset( $_REQUEST['lang_f'] ) ? sanitize_key( wp_unslash( $_REQUEST['lang_f'] ) ) : '',
				'sort'     => isset( $_REQUEST['sort'] ) ? sanitize_key( wp_unslash( $_REQUEST['sort'] ) ) : 'balance',
				'page'     => 1,
				'per_page' => 5000,
			)
		);

		$filename = 'veltron-points-holders-' . gmdate( 'Y-m-d' ) . '.csv';
		nocache_headers();
		header( 'Content-Type: text/csv; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		// UTF-8 BOM for clean Persian / German / French Excel import.
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv(
			$out,
			array(
				'User ID',
				'Name',
				'Email',
				'Phone',
				'Language',
				'VIP Tier',
				'Current Balance',
				'Lifetime Earned',
				'Orders Pts',
				'First Order Pts',
				'Sign-Up Pts',
				'Review Pts',
				'Referral Pts',
				'Birthday Pts',
				'Admin Adjust Pts',
				'Redeemed Pts',
				'Transactions',
				'Last Activity',
			)
		);

		foreach ( $res['rows'] as $row ) {
			$uid  = (int) $row['user_id'];
			$user = get_userdata( $uid );
			if ( ! $user instanceof \WP_User ) {
				continue;
			}
			$tier  = self::get_user_tier_info( $uid );
			$lang  = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_lang( $uid ) : 'en';
			$phone = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_phone( $uid ) : '';
			fputcsv(
				$out,
				array(
					$uid,
					wsp_csv_safe( $user->display_name ?: $user->user_login ),
					wsp_csv_safe( $user->user_email ),
					wsp_csv_safe( $phone ),
					strtoupper( $lang ),
					(string) ( $tier['name'] ?? '' ),
					(int) $row['balance'],
					(int) $row['lifetime'],
					(int) $row['pts_orders'],
					(int) $row['pts_first_order'],
					(int) $row['pts_signup'],
					(int) $row['pts_reviews'],
					(int) $row['pts_referral'],
					(int) $row['pts_birthday'],
					(int) $row['pts_admin'],
					(int) $row['pts_redeemed'],
					(int) $row['tx_count'],
					(string) $row['last_tx_at'],
				)
			);
		}
		fclose( $out );
		exit;
	}

	/**
	 * Render Dedicated Section: Rewarded Members (Points Holders Only — Separated from 0-Point General Users).
	 *
	 * @param array<string, mixed> $cfg           Plugin loyalty config.
	 * @param string               $cur_sym       Store currency symbol.
	 * @param array<string, mixed> $awarded_stats Precomputed summary stats.
	 */
	private static function render_awarded_members_tab( array $cfg, string $cur_sym, array $awarded_stats ): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$search   = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$source   = isset( $_GET['src'] ) ? sanitize_key( wp_unslash( $_GET['src'] ) ) : 'all';
		$lang_f   = isset( $_GET['lang_f'] ) ? sanitize_key( wp_unslash( $_GET['lang_f'] ) ) : '';
		$sort     = isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'balance';
		$paged    = max( 1, absint( $_GET['paged'] ?? 1 ) );
		$expanded = absint( $_GET['expanded'] ?? 0 );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$per_page    = 25;
		$langs       = Polylang_Compat::get_active_languages();
		$res         = self::query_awarded_members(
			array(
				'search'   => $search,
				'source'   => $source,
				'lang'     => $lang_f,
				'sort'     => $sort,
				'page'     => $paged,
				'per_page' => $per_page,
			)
		);
		$rows        = $res['rows'];
		$total_found = (int) $res['total'];
		$total_pages = max( 1, (int) ceil( $total_found / $per_page ) );
		$lang_counts = isset( $awarded_stats['lang_counts'] ) && is_array( $awarded_stats['lang_counts'] ) ? $awarded_stats['lang_counts'] : array();
		$export_url  = wp_nonce_url(
			add_query_arg(
				array(
					'action' => self::NONCE_EXPORT_AWARDED,
					's'      => $search,
					'src'    => $source,
					'lang_f' => $lang_f,
					'sort'   => $sort,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE_EXPORT_AWARDED
		);
		$unseen_cnt  = self::get_unseen_awarded_count();
		$unseen_rows = $unseen_cnt > 0 ? self::get_unseen_awarded_entries( 5 ) : array();
		$seen_nonce  = wp_create_nonce( self::AJAX_MARK_SEEN );
		?>
		<?php if ( $unseen_cnt > 0 ) : ?>
			<div id="wsp-lp-unseen-banner" class="wsp-hub-notice is-warn" style="display:flex;justify-content:space-between;align-items:center;gap:14px;flex-wrap:wrap;margin-bottom:16px;border-inline-start:4px solid #dc2626;background:#fff7ed;">
				<div>
					<strong style="color:#9a3412;">
						<?php
						printf(
							/* translators: %d: newly awarded points count */
							esc_html__( '%d new loyalty points grant(s) awarded since your last check:', 'wsp-elementor-product' ),
							$unseen_cnt
						);
						?>
					</strong>
					<div style="margin-top:6px;display:flex;gap:8px;flex-wrap:wrap;font-size:12.5px;">
						<?php foreach ( $unseen_rows as $ur ) : ?>
							<?php
							$uu = get_userdata( (int) $ur['user_id'] );
							$ul = $uu ? $uu->display_name : ( '#' . (int) $ur['user_id'] );
							?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=awarded&expanded=' . (int) $ur['user_id'] . '&s=' . (int) $ur['user_id'] ) ); ?>" style="display:inline-flex;align-items:center;gap:5px;padding:3px 9px;background:#ffffff;border:1px solid #fed7aa;border-radius:999px;text-decoration:none;color:#1e293b;">
								<strong><?php echo esc_html( $ul ); ?></strong>
								<span style="color:#15803d;font-weight:700;">+<?php echo esc_html( number_format_i18n( (int) $ur['points'] ) ); ?></span>
								<small style="color:#64748b;">(<?php echo esc_html( (string) $ur['type'] ); ?>)</small>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
				<button type="button" class="button button-primary" onclick="wspLpMarkAlertsSeen(this);">
					<?php esc_html_e( 'Mark Points Alerts Reviewed', 'wsp-elementor-product' ); ?>
				</button>
			</div>
			<script>
			function wspLpMarkAlertsSeen(btn) {
				if (btn) btn.disabled = true;
				var fd = new FormData();
				fd.append('action', '<?php echo esc_js( self::AJAX_MARK_SEEN ); ?>');
				fd.append('nonce', '<?php echo esc_js( $seen_nonce ); ?>');
				fetch('<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>', { method: 'POST', credentials: 'same-origin', body: fd })
					.then(function(r){ return r.json(); })
					.then(function(res){
						if (res && res.success) {
							window.location.reload();
						} else if (btn) {
							btn.disabled = false;
						}
					});
			}
			</script>
		<?php endif; ?>
		<section class="wsp-hub-card">
			<div class="wsp-hub-card-head">
				<div>
					<h2><?php esc_html_e( 'Rewarded Members — Points Holders Directory', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Dedicated view exclusively for customers and members who hold or have been awarded Loyalty Points (separated from general 0-point WordPress users). Inspect full source breakdown, tracked language, vouchers, and full transaction ledger.', 'wsp-elementor-product' ); ?></p>
				</div>
				<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
					<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary">
						<span class="dashicons dashicons-download" style="vertical-align:text-bottom;"></span>
						<?php esc_html_e( 'Export CSV', 'wsp-elementor-product' ); ?>
					</a>
				</div>
			</div>

			<div class="wsp-awarded-summary-strip">
				<div class="wsp-awarded-stat-chip">
					<span><?php esc_html_e( 'Total Rewarded Accounts', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $awarded_stats['holders_count'] ) ); ?></strong>
				</div>
				<div class="wsp-awarded-stat-chip">
					<span><?php esc_html_e( 'Outstanding Balance Liability', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $awarded_stats['active_balance'] ) ); ?> pts (<?php echo wp_kses_post( wc_price( self::points_to_currency( (int) $awarded_stats['active_balance'] ) ) ); ?>)</strong>
				</div>
				<div class="wsp-awarded-stat-chip">
					<span><?php esc_html_e( 'Total Points Redeemed', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (int) $awarded_stats['total_redeemed'] ) ); ?> pts</strong>
				</div>
				<?php if ( ! empty( $lang_counts ) ) : ?>
					<div class="wsp-awarded-stat-chip">
						<span><?php esc_html_e( 'Tracked Languages', 'wsp-elementor-product' ); ?></span>
						<strong>
							<?php
							$l_parts = array();
							foreach ( $lang_counts as $lc => $cnt ) {
								$l_parts[] = strtoupper( (string) $lc ) . ': ' . number_format_i18n( (int) $cnt );
							}
							echo esc_html( implode( ' · ', $l_parts ) );
							?>
						</strong>
					</div>
				<?php endif; ?>
			</div>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wsp-cust-filterbar">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
				<input type="hidden" name="tab" value="awarded" />
				<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search rewarded member (name, email or ID)...', 'wsp-elementor-product' ); ?>" class="regular-text" />
				<select name="src">
					<option value="all" <?php selected( $source, 'all' ); ?>><?php esc_html_e( 'All Points Holders', 'wsp-elementor-product' ); ?></option>
					<option value="positive_balance" <?php selected( $source, 'positive_balance' ); ?>><?php esc_html_e( 'Active Balance Only (> 0 pts)', 'wsp-elementor-product' ); ?></option>
					<option value="orders" <?php selected( $source, 'orders' ); ?>><?php esc_html_e( 'Order / First-Purchase Earners', 'wsp-elementor-product' ); ?></option>
					<option value="admin_adjust" <?php selected( $source, 'admin_adjust' ); ?>><?php esc_html_e( 'Admin Manual Grants', 'wsp-elementor-product' ); ?></option>
					<option value="signup_bonus" <?php selected( $source, 'signup_bonus' ); ?>><?php esc_html_e( 'Sign-Up Bonus Recipients', 'wsp-elementor-product' ); ?></option>
					<option value="reviews" <?php selected( $source, 'reviews' ); ?>><?php esc_html_e( 'Review / Media Earners', 'wsp-elementor-product' ); ?></option>
					<option value="referral_bonus" <?php selected( $source, 'referral_bonus' ); ?>><?php esc_html_e( 'Referral Earners', 'wsp-elementor-product' ); ?></option>
					<option value="birthday_bonus" <?php selected( $source, 'birthday_bonus' ); ?>><?php esc_html_e( 'Birthday Bonus Recipients', 'wsp-elementor-product' ); ?></option>
					<option value="redeemed" <?php selected( $source, 'redeemed' ); ?>><?php esc_html_e( 'Voucher Redeemers', 'wsp-elementor-product' ); ?></option>
				</select>
				<select name="lang_f">
					<option value="" <?php selected( $lang_f, '' ); ?>><?php esc_html_e( 'All Languages', 'wsp-elementor-product' ); ?></option>
					<?php foreach ( $langs as $lc ) : ?>
						<option value="<?php echo esc_attr( $lc ); ?>" <?php selected( $lang_f, $lc ); ?>><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></option>
					<?php endforeach; ?>
				</select>
				<select name="sort">
					<option value="balance" <?php selected( $sort, 'balance' ); ?>><?php esc_html_e( 'Sort: Highest Current Balance', 'wsp-elementor-product' ); ?></option>
					<option value="lifetime" <?php selected( $sort, 'lifetime' ); ?>><?php esc_html_e( 'Sort: Highest Lifetime Earned', 'wsp-elementor-product' ); ?></option>
					<option value="recent" <?php selected( $sort, 'recent' ); ?>><?php esc_html_e( 'Sort: Most Recent Points Activity', 'wsp-elementor-product' ); ?></option>
					<option value="name" <?php selected( $sort, 'name' ); ?>><?php esc_html_e( 'Sort: Name A–Z', 'wsp-elementor-product' ); ?></option>
				</select>
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Filter', 'wsp-elementor-product' ); ?></button>
				<?php if ( '' !== $search || 'all' !== $source || '' !== $lang_f ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=awarded' ) ); ?>" class="button"><?php esc_html_e( 'Reset', 'wsp-elementor-product' ); ?></a>
				<?php endif; ?>
				<span class="wsp-cust-count-note">
					<?php
					printf(
						/* translators: %s: matching holders count */
						esc_html__( '%s rewarded accounts', 'wsp-elementor-product' ),
						esc_html( number_format_i18n( $total_found ) )
					);
					?>
				</span>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-holders-bulk-form" class="wsp-holder-bulk-bar" onsubmit="return wspLpConfirmBulkDelete();">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_BULK ); ?>" />
				<input type="hidden" name="bulk_op" value="delete_selected_holders" />
				<input type="hidden" name="return_tab" value="awarded" />
				<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>" />
				<input type="hidden" name="src" value="<?php echo esc_attr( $source ); ?>" />
				<input type="hidden" name="lang_f" value="<?php echo esc_attr( $lang_f ); ?>" />
				<input type="hidden" name="sort" value="<?php echo esc_attr( $sort ); ?>" />
				<?php wp_nonce_field( self::NONCE_BULK ); ?>
				<span class="wsp-holder-bulk-count" id="wsp-holder-bulk-count">
					<?php esc_html_e( 'Select accounts below to clear their loyalty points, history & vouchers (WordPress user accounts remain intact).', 'wsp-elementor-product' ); ?>
				</span>
				<button type="submit" class="button wsp-btn-danger-outline" id="wsp-holder-bulk-btn" disabled>
					<span class="dashicons dashicons-trash" style="vertical-align:text-bottom;"></span>
					<?php esc_html_e( 'Delete Selected Holders Data', 'wsp-elementor-product' ); ?>
				</button>
			</form>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-holder-single-del-form" style="display:none;">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_BULK ); ?>" />
				<input type="hidden" name="bulk_op" value="delete_single_holder" />
				<input type="hidden" name="return_tab" value="awarded" />
				<input type="hidden" name="s" value="<?php echo esc_attr( $search ); ?>" />
				<input type="hidden" name="src" value="<?php echo esc_attr( $source ); ?>" />
				<input type="hidden" name="lang_f" value="<?php echo esc_attr( $lang_f ); ?>" />
				<input type="hidden" name="sort" value="<?php echo esc_attr( $sort ); ?>" />
				<input type="hidden" name="user_id" id="wsp-holder-single-del-uid" value="" />
				<?php wp_nonce_field( self::NONCE_BULK ); ?>
			</form>

			<div class="wsp-i18n-matrix-scroll">
				<table class="widefat striped wsp-cust-table">
					<thead>
						<tr>
							<th class="check-column" style="width:32px;padding-inline:10px;">
								<input type="checkbox" id="wsp-holders-select-all" aria-label="<?php esc_attr_e( 'Select all visible holders', 'wsp-elementor-product' ); ?>" />
							</th>
							<th><?php esc_html_e( 'Rewarded Customer', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Language & Contact', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Points Breakdown by Source', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'VIP Tier & Lifetime', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Current Balance', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Vouchers & Last Activity', 'wsp-elementor-product' ); ?></th>
							<th style="text-align:end;"><?php esc_html_e( 'Details & Actions', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php if ( empty( $rows ) ) : ?>
							<tr>
								<td colspan="8"><?php esc_html_e( 'No rewarded members match the selected filter yet.', 'wsp-elementor-product' ); ?></td>
							</tr>
						<?php else : ?>
							<?php foreach ( $rows as $row ) : ?>
								<?php
								$uid = (int) $row['user_id'];
								$u   = get_userdata( $uid );
								if ( ! $u instanceof \WP_User ) {
									continue;
								}
								$bal        = (int) $row['balance'];
								$worth      = self::points_to_currency( $bal );
								$life       = (int) $row['lifetime'];
								$tier       = self::get_user_tier_info( $uid );
								$user_lang  = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_lang( $uid ) : 'en';
								$user_phone = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_user_phone( $uid ) : '';
								$u_vouchers = self::get_user_vouchers( $uid );
								$is_open    = ( $expanded === $uid );
								$ord_pts    = (int) $row['pts_orders'] + (int) $row['pts_first_order'];
								$order_cnt  = function_exists( 'wc_get_customer_order_count' ) ? (int) wc_get_customer_order_count( $uid ) : 0;
								$spent      = function_exists( 'wc_get_customer_total_spent' ) ? (float) wc_get_customer_total_spent( $uid ) : 0.0;
								$disp_name  = $u->display_name ?: $u->user_login;
								?>
								<tr class="wsp-cust-main-row <?php echo $is_open ? 'is-expanded' : ''; ?>">
									<th scope="row" class="check-column" style="padding-inline:10px;">
										<input
											type="checkbox"
											form="wsp-holders-bulk-form"
											name="holder_ids[]"
											value="<?php echo absint( $uid ); ?>"
											class="wsp-holder-cb"
											aria-label="<?php echo esc_attr( sprintf( __( 'Select %s', 'wsp-elementor-product' ), $disp_name ) ); ?>"
										/>
									</th>
									<td>
										<div class="wsp-cust-identity">
											<?php echo get_avatar( $uid, 36, '', '', array( 'class' => 'wsp-cust-avatar' ) ); ?>
											<div>
												<strong><?php echo esc_html( $disp_name ); ?></strong>
												<span class="wsp-cust-id-tag">#<?php echo absint( $uid ); ?> · <?php echo esc_html( sprintf( _n( '%s order', '%s orders', $order_cnt, 'wsp-elementor-product' ), number_format_i18n( $order_cnt ) ) ); ?> (<?php echo wp_kses_post( wc_price( $spent ) ); ?>)</span>
												<div class="wsp-cust-email"><?php echo esc_html( $u->user_email ); ?></div>
											</div>
										</div>
									</td>
									<td>
										<span class="wsp-lang-pill" data-lang="<?php echo esc_attr( $user_lang ); ?>">
											<?php echo esc_html( strtoupper( $user_lang ) . ' · ' . Polylang_Compat::get_language_display( $user_lang ) ); ?>
										</span>
										<?php if ( '' !== $user_phone ) : ?>
											<div class="wsp-cust-sub"><?php echo esc_html( $user_phone ); ?></div>
										<?php endif; ?>
									</td>
									<td>
										<div class="wsp-awarded-sources">
											<?php if ( $ord_pts > 0 ) : ?>
												<span class="wsp-src-chip is-orders"><?php echo esc_html( sprintf( __( 'Orders: +%s', 'wsp-elementor-product' ), number_format_i18n( $ord_pts ) ) ); ?></span>
											<?php endif; ?>
											<?php if ( (int) $row['pts_signup'] > 0 ) : ?>
												<span class="wsp-src-chip is-signup"><?php echo esc_html( sprintf( __( 'Sign-Up: +%s', 'wsp-elementor-product' ), number_format_i18n( (int) $row['pts_signup'] ) ) ); ?></span>
											<?php endif; ?>
											<?php if ( (int) $row['pts_reviews'] > 0 ) : ?>
												<span class="wsp-src-chip is-reviews"><?php echo esc_html( sprintf( __( 'Reviews: +%s', 'wsp-elementor-product' ), number_format_i18n( (int) $row['pts_reviews'] ) ) ); ?></span>
											<?php endif; ?>
											<?php if ( (int) $row['pts_referral'] > 0 ) : ?>
												<span class="wsp-src-chip is-ref"><?php echo esc_html( sprintf( __( 'Referrals: +%s', 'wsp-elementor-product' ), number_format_i18n( (int) $row['pts_referral'] ) ) ); ?></span>
											<?php endif; ?>
											<?php if ( (int) $row['pts_birthday'] > 0 ) : ?>
												<span class="wsp-src-chip is-bday"><?php echo esc_html( sprintf( __( 'Birthday: +%s', 'wsp-elementor-product' ), number_format_i18n( (int) $row['pts_birthday'] ) ) ); ?></span>
											<?php endif; ?>
											<?php if ( 0 !== (int) $row['pts_admin'] ) : ?>
												<span class="wsp-src-chip is-admin"><?php echo esc_html( sprintf( __( 'Admin: %1$s%2$s', 'wsp-elementor-product' ), (int) $row['pts_admin'] > 0 ? '+' : '', number_format_i18n( (int) $row['pts_admin'] ) ) ); ?></span>
											<?php endif; ?>
											<?php if ( (int) $row['pts_redeemed'] > 0 ) : ?>
												<span class="wsp-src-chip is-redeem"><?php echo esc_html( sprintf( __( 'Redeemed: -%s', 'wsp-elementor-product' ), number_format_i18n( (int) $row['pts_redeemed'] ) ) ); ?></span>
											<?php endif; ?>
										</div>
									</td>
									<td>
										<span class="wsp-tier-pill" style="--wsp-tier-color: <?php echo esc_attr( (string) ( $tier['color'] ?? '#ad8348' ) ); ?>;">
											★ <?php echo esc_html( (string) ( $tier['name'] ?? 'Member' ) ); ?> (<?php echo esc_html( (string) ( $tier['multiplier'] ?? 1 ) ); ?>x)
										</span>
										<div class="wsp-cust-sub"><?php echo esc_html( sprintf( __( 'Lifetime: %s pts', 'wsp-elementor-product' ), number_format_i18n( $life ) ) ); ?></div>
									</td>
									<td>
										<strong class="wsp-cust-bal"><?php echo esc_html( number_format_i18n( $bal ) ); ?> <?php esc_html_e( 'pts', 'wsp-elementor-product' ); ?></strong>
										<div class="wsp-cust-sub">≈ <?php echo wp_kses_post( wc_price( $worth ) ); ?></div>
									</td>
									<td>
										<strong><?php echo esc_html( sprintf( _n( '%s active voucher', '%s active vouchers', count( $u_vouchers ), 'wsp-elementor-product' ), number_format_i18n( count( $u_vouchers ) ) ) ); ?></strong>
										<div class="wsp-cust-sub"><?php echo esc_html( sprintf( __( '%1$s tx · %2$s', 'wsp-elementor-product' ), number_format_i18n( (int) $row['tx_count'] ), date_i18n( get_option( 'date_format' ), strtotime( (string) $row['last_tx_at'] ) ) ) ); ?></div>
									</td>
									<td style="text-align:end;white-space:nowrap;">
										<button type="button" class="button button-secondary button-small" data-wsp-toggle-cust-drawer="<?php echo absint( $uid ); ?>">
											<?php esc_html_e( 'Full Details & Adjust', 'wsp-elementor-product' ); ?>
										</button>
										<button
											type="button"
											class="button button-small wsp-btn-danger-outline"
											data-wsp-delete-holder="<?php echo absint( $uid ); ?>"
											data-wsp-holder-name="<?php echo esc_attr( $disp_name ); ?>"
											title="<?php esc_attr_e( 'Clear all loyalty points, history & vouchers for this member (keeps WP account)', 'wsp-elementor-product' ); ?>"
										>
											<span class="dashicons dashicons-trash" style="font-size:14px;width:14px;height:14px;vertical-align:text-bottom;"></span>
											<?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?>
										</button>
									</td>
								</tr>
								<tr class="wsp-cust-drawer-row" data-wsp-cust-drawer="<?php echo absint( $uid ); ?>" <?php echo $is_open ? '' : 'hidden'; ?>>
									<td colspan="8">
										<?php
										$u_history  = self::get_user_history( $uid, 20 );
										$ref_stats  = self::get_user_referral_stats( $uid );
										$bday_saved = (string) get_user_meta( $uid, self::META_BIRTHDAY, true );
										$src_badge  = self::detect_user_auth_source( $u );
										?>
										<div class="wsp-cust-drawer-grid">
											<div class="wsp-cust-drawer-box">
												<h4><?php esc_html_e( 'Account Profile & Points Summary', 'wsp-elementor-product' ); ?></h4>
												<div class="wsp-awarded-meta-list">
													<div><span><?php esc_html_e( 'Sign-Up Source:', 'wsp-elementor-product' ); ?></span> <strong><?php echo esc_html( $src_badge['label'] ); ?></strong></div>
													<div><span><?php esc_html_e( 'Registered:', 'wsp-elementor-product' ); ?></span> <strong><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $u->user_registered ) ) ); ?></strong></div>
													<div><span><?php esc_html_e( 'Orders / Spend:', 'wsp-elementor-product' ); ?></span> <strong><?php echo esc_html( number_format_i18n( $order_cnt ) ); ?> · <?php echo wp_kses_post( wc_price( $spent ) ); ?></strong></div>
													<div><span><?php esc_html_e( 'Referrals:', 'wsp-elementor-product' ); ?></span> <strong><?php echo esc_html( sprintf( __( '%1$d invited (+%2$d pts)', 'wsp-elementor-product' ), $ref_stats['invited'], $ref_stats['points'] ) ); ?></strong></div>
													<?php if ( '' !== $bday_saved ) : ?>
														<div><span><?php esc_html_e( 'Birthday Saved:', 'wsp-elementor-product' ); ?></span> <strong><?php echo esc_html( $bday_saved ); ?></strong></div>
													<?php endif; ?>
												</div>

												<h4 style="margin-top:16px;"><?php esc_html_e( 'Adjust Points Balance', 'wsp-elementor-product' ); ?></h4>
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-cust-edit-form">
													<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADJUST ); ?>" />
													<input type="hidden" name="user_ident" value="<?php echo absint( $uid ); ?>" />
													<input type="hidden" name="return_tab" value="awarded" />
													<?php wp_nonce_field( self::NONCE_ADJUST ); ?>
													<div class="wsp-cust-edit-controls">
														<select name="adjust_mode">
															<option value="add"><?php esc_html_e( '+ Add Points', 'wsp-elementor-product' ); ?></option>
															<option value="subtract"><?php esc_html_e( '- Subtract Points', 'wsp-elementor-product' ); ?></option>
															<option value="set"><?php esc_html_e( '= Set Exact Balance', 'wsp-elementor-product' ); ?></option>
														</select>
														<input type="number" min="0" name="points_delta" required placeholder="50" />
														<input type="text" name="reason" placeholder="<?php esc_attr_e( 'Reason note (optional — left blank = omitted)...', 'wsp-elementor-product' ); ?>" />
														<button type="submit" class="button button-primary"><?php esc_html_e( 'Update Balance', 'wsp-elementor-product' ); ?></button>
													</div>
													<label class="wsp-cust-notify-check">
														<input type="checkbox" name="notify_customer" value="1" checked />
														<?php
														printf(
															/* translators: %s: language name */
															esc_html__( 'Send Email & SMS notification to customer in %s', 'wsp-elementor-product' ),
															esc_html( Polylang_Compat::get_language_display( $user_lang ) )
														);
														?>
													</label>
												</form>

												<?php if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) : ?>
													<h4 style="margin-top:16px;"><?php esc_html_e( 'Tracked Language & SMS Mobile Override', 'wsp-elementor-product' ); ?></h4>
													<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-cust-lang-form">
														<input type="hidden" name="action" value="<?php echo esc_attr( Loyalty_Notifications::NONCE_USER_LANG ); ?>" />
														<input type="hidden" name="user_id" value="<?php echo absint( $uid ); ?>" />
														<input type="hidden" name="return_tab" value="awarded" />
														<?php wp_nonce_field( Loyalty_Notifications::NONCE_USER_LANG ); ?>
														<select name="user_lang">
															<?php foreach ( $langs as $lc ) : ?>
																<option value="<?php echo esc_attr( $lc ); ?>" <?php selected( $user_lang, $lc ); ?>><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></option>
															<?php endforeach; ?>
														</select>
														<input type="text" name="user_phone" value="<?php echo esc_attr( $user_phone ); ?>" placeholder="<?php esc_attr_e( 'Mobile phone (+...)', 'wsp-elementor-product' ); ?>" />
														<button type="submit" class="button button-secondary button-small"><?php esc_html_e( 'Save Language / Phone', 'wsp-elementor-product' ); ?></button>
													</form>
												<?php endif; ?>

												<div class="wsp-cust-quick-links">
													<a href="<?php echo esc_url( get_edit_user_link( $uid ) ); ?>" class="button button-small" target="_blank">
														<?php esc_html_e( 'Open WP Profile ↗', 'wsp-elementor-product' ); ?>
													</a>
													<?php if ( $order_cnt > 0 ) : ?>
														<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=shop_order&_customer_user=' . $uid ) ); ?>" class="button button-small" target="_blank">
															<?php esc_html_e( 'View Orders ↗', 'wsp-elementor-product' ); ?>
														</a>
													<?php endif; ?>
												</div>

												<h4 style="margin-top:16px;"><?php esc_html_e( 'Active Reward Vouchers', 'wsp-elementor-product' ); ?></h4>
												<?php if ( empty( $u_vouchers ) ) : ?>
													<p class="wsp-cust-sub"><?php esc_html_e( 'No active unredeemed vouchers for this customer.', 'wsp-elementor-product' ); ?></p>
												<?php else : ?>
													<ul class="wsp-cust-vouchers-list">
														<?php foreach ( $u_vouchers as $uv ) : ?>
															<li>
																<code><?php echo esc_html( (string) $uv['code'] ); ?></code>
																<strong><?php echo wp_kses_post( wc_price( (float) $uv['amount'] ) ); ?></strong>
																<?php if ( '' !== (string) $uv['expires'] ) : ?>
																	<span>(<?php echo esc_html( sprintf( __( 'exp %s', 'wsp-elementor-product' ), $uv['expires'] ) ); ?>)</span>
																<?php endif; ?>
																<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;" onsubmit="return confirm('<?php echo esc_js( __( 'Revoke and trash this customer voucher?', 'wsp-elementor-product' ) ); ?>');">
																	<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_BULK ); ?>" />
																	<input type="hidden" name="bulk_op" value="revoke_voucher" />
																	<input type="hidden" name="coupon_id" value="<?php echo absint( $uv['id'] ); ?>" />
																	<input type="hidden" name="user_id" value="<?php echo absint( $uid ); ?>" />
																	<input type="hidden" name="return_tab" value="awarded" />
																	<?php wp_nonce_field( self::NONCE_BULK ); ?>
																	<button type="submit" class="button-link-delete"><?php esc_html_e( 'Revoke', 'wsp-elementor-product' ); ?></button>
																</form>
															</li>
														<?php endforeach; ?>
													</ul>
												<?php endif; ?>
											</div>

											<div class="wsp-cust-drawer-box">
												<h4><?php esc_html_e( 'Full Points Transaction Ledger (Last 20 Entries)', 'wsp-elementor-product' ); ?></h4>
												<?php if ( empty( $u_history ) ) : ?>
													<p class="wsp-cust-sub"><?php esc_html_e( 'No ledger entries recorded.', 'wsp-elementor-product' ); ?></p>
												<?php else : ?>
													<table class="widefat striped">
														<thead>
															<tr>
																<th><?php esc_html_e( 'Date', 'wsp-elementor-product' ); ?></th>
																<th><?php esc_html_e( 'Type', 'wsp-elementor-product' ); ?></th>
																<th><?php esc_html_e( 'Delta', 'wsp-elementor-product' ); ?></th>
																<th><?php esc_html_e( 'Balance', 'wsp-elementor-product' ); ?></th>
																<th><?php esc_html_e( 'Note', 'wsp-elementor-product' ); ?></th>
															</tr>
														</thead>
														<tbody>
															<?php foreach ( $u_history as $uh ) : ?>
																<?php $d = (int) ( $uh['points'] ?? 0 ); ?>
																<tr>
																	<td><?php echo esc_html( (string) $uh['created_at'] ); ?></td>
																	<td><code><?php echo esc_html( (string) ( $uh['type'] ?? '' ) ); ?></code></td>
																	<td style="font-weight:700;color:<?php echo $d >= 0 ? '#15803d' : '#b91c1c'; ?>;">
																		<?php echo esc_html( ( $d >= 0 ? '+' : '' ) . number_format_i18n( $d ) ); ?>
																	</td>
																	<td><?php echo esc_html( number_format_i18n( (int) ( $uh['balance_after'] ?? 0 ) ) ); ?></td>
																	<td><?php echo '' !== trim( (string) ( $uh['note'] ?? '' ) ) ? esc_html( (string) $uh['note'] ) : '—'; ?></td>
																</tr>
															<?php endforeach; ?>
														</tbody>
													</table>
												<?php endif; ?>
											</div>
										</div>
									</td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</div>

			<?php if ( $total_pages > 1 ) : ?>
				<div class="tablenav bottom">
					<div class="tablenav-pages">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg(
										array(
											'page'   => self::MENU_SLUG,
											'tab'    => 'awarded',
											's'      => $search,
											'src'    => $source,
											'lang_f' => $lang_f,
											'sort'   => $sort,
											'paged'  => '%#%',
										),
										admin_url( 'admin.php' )
									),
									'format'    => '',
									'current'   => $paged,
									'total'     => $total_pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div>
				</div>
			<?php endif; ?>

			<script>
			(function(){
				var selectAll = document.getElementById('wsp-holders-select-all');
				var bulkBtn   = document.getElementById('wsp-holder-bulk-btn');
				var countEl   = document.getElementById('wsp-holder-bulk-count');
				var defaultMsg = <?php echo wp_json_encode( __( 'Select accounts below to clear their loyalty points, history & vouchers (WordPress user accounts remain intact).', 'wsp-elementor-product' ) ); ?>;
				var selTpl     = <?php echo wp_json_encode( __( '%d holder account(s) selected for loyalty data deletion.', 'wsp-elementor-product' ) ); ?>;
				var confirmOne = <?php echo wp_json_encode( __( 'Clear ALL loyalty points, ledger history, and unredeemed reward vouchers for %s? (Their WordPress account will NOT be deleted.)', 'wsp-elementor-product' ) ); ?>;
				var confirmBulk = <?php echo wp_json_encode( __( 'Clear ALL loyalty points, ledger history, and unredeemed reward vouchers for the %d selected account(s)? (Their WordPress accounts will NOT be deleted.)', 'wsp-elementor-product' ) ); ?>;

				function getChecked() {
					return Array.prototype.slice.call(document.querySelectorAll('.wsp-holder-cb:checked'));
				}
				function syncBar() {
					var cbs = document.querySelectorAll('.wsp-holder-cb');
					var ch  = getChecked();
					if (bulkBtn) bulkBtn.disabled = (ch.length === 0);
					if (countEl) {
						countEl.textContent = ch.length > 0 ? selTpl.replace('%d', String(ch.length)) : defaultMsg;
					}
					if (selectAll && cbs.length > 0) {
						selectAll.checked = (ch.length === cbs.length);
						selectAll.indeterminate = (ch.length > 0 && ch.length < cbs.length);
					}
				}
				if (selectAll) {
					selectAll.addEventListener('change', function(){
						var checked = !!selectAll.checked;
						document.querySelectorAll('.wsp-holder-cb').forEach(function(cb){ cb.checked = checked; });
						syncBar();
					});
				}
				document.addEventListener('change', function(e){
					if (e.target && e.target.classList && e.target.classList.contains('wsp-holder-cb')) {
						syncBar();
					}
				});
				document.addEventListener('click', function(e){
					var btn = e.target && e.target.closest ? e.target.closest('[data-wsp-delete-holder]') : null;
					if (!btn) return;
					var uid  = btn.getAttribute('data-wsp-delete-holder');
					var name = btn.getAttribute('data-wsp-holder-name') || ('#' + uid);
					if (!uid) return;
					if (!window.confirm(confirmOne.replace('%s', name))) return;
					var inp  = document.getElementById('wsp-holder-single-del-uid');
					var form = document.getElementById('wsp-holder-single-del-form');
					if (inp && form) {
						inp.value = uid;
						form.submit();
					}
				});
				window.wspLpConfirmBulkDelete = function(){
					var ch = getChecked();
					if (ch.length === 0) return false;
					return window.confirm(confirmBulk.replace('%d', String(ch.length)));
				};
				syncBar();
			})();
			</script>
		</section>
		<?php
	}
}
