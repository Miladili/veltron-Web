<?php
/**
 * Smart Storefront & Elementor Template Takeover Engine.
 *
 * Disabled (OFF) on all surfaces by default so installing Veltron Commerce never alters
 * an existing store unexpectedly. When explicitly turned ON for Single Product, Shop/Archive,
 * Cart, or My Account, Veltron Commerce takes clean priority over WoodMart Layouts, Elementor Pro
 * Theme Builder, Block/FSE themes, and classic themes — rendering either the merchant's own
 * Elementor template (Free or Pro) or Veltron Commerce's built-in responsive suite layouts.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Template_Manager {

	const OPTION_KEY  = 'wsp_template_manager_config';
	const MENU_SLUG   = 'wsp-template-takeover';
	const NONCE_SAVE  = 'wsp_tm_save_config';
	const NONCE_QUICK = 'wsp_tm_quick_action';

	/**
	 * Cached configuration.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Cached active WoodMart published layout post map.
	 *
	 * @var array<string, array<int, array<string, mixed>>>|null
	 */
	private static $woodmart_layouts_cache = null;

	/**
	 * Active takeover surface resolved on wp hook ('', 'single_product', 'shop_archive', 'cart', 'checkout', 'my_account').
	 *
	 * @var string
	 */
	private static $active_surface = '';

	/**
	 * Active template ID resolved for Elementor asset preloading.
	 *
	 * @var int
	 */
	private static $active_template_id = 0;

	/**
	 * Output buffer level opened during `template_include` guard to discard stray pre-template echoes.
	 *
	 * @var int
	 */
	private static $guard_ob_level = 0;

	/**
	 * Whether inline takeover container CSS was already printed in <head>.
	 *
	 * @var bool
	 */
	private static $layout_css_printed = false;

	/**
	 * Guard against re-entrant `get_post_metadata` filtering.
	 *
	 * @var bool
	 */
	private static $filtering_post_meta = false;

	/**
	 * Temporarily detached Elementor Frontend `apply_builder_in_content` priority during inline slot replacement.
	 *
	 * @var int|null
	 */
	private static $suspended_el_content_prio = null;

	/**
	 * Whether we are actively protecting an Elementor editor/preview screen from theme/WooCommerce hijacks.
	 *
	 * @var bool
	 */
	private static $protecting_elementor = false;

	/**
	 * Re-entrancy flag when Veltron intentionally queries `woodmart_layout` posts for admin inspection.
	 *
	 * @var bool
	 */
	private static $allowing_layout_lookup = false;

	/**
	 * Supported WooCommerce storefront surfaces.
	 *
	 * @return string[]
	 */
	public static function surfaces(): array {
		return array( 'single_product', 'shop_archive', 'cart', 'checkout', 'my_account' );
	}

	/**
	 * Default configuration — every surface starts strictly OFF!
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'single_product' => array(
				'mode'            => 'off', // off | elementor_template | builtin_suite.
				'template_id'     => 0,
				'lang_templates'  => array(),
				'wrapper'         => 'theme_header_footer', // theme_header_footer | canvas.
				'builtin_preset'  => 'bento',
				'page_style'      => '',
				'product_cats'    => array(), // Empty = all products.
				'override_woodmart' => 'yes',
			),
			'shop_archive' => array(
				'mode'              => 'off',
				'template_id'       => 0,
				'lang_templates'    => array(),
				'wrapper'           => 'theme_header_footer',
				'shop_scope'        => 'all', // all | shop_only | tax_only.
				'builtin_card'      => 'likadeo_minimal',
				'builtin_cols'      => '4',
				'builtin_sidebar'   => 'yes',
				'page_style'        => '',
				'override_woodmart' => 'yes',
			),
			'cart' => array(
				'mode'              => 'off',
				'template_id'       => 0,
				'lang_templates'    => array(),
				'wrapper'           => 'theme_header_footer',
				'builtin_preset'    => 'atelier_classic',
				'page_style'        => '',
				'override_woodmart' => 'yes',
			),
			'checkout' => array(
				'mode'              => 'off',
				'template_id'       => 0,
				'lang_templates'    => array(),
				'wrapper'           => 'theme_header_footer',
				'builtin_layout'    => 'step_2_express',
				'page_style'        => '',
				'override_woodmart' => 'yes',
			),
			'my_account' => array(
				'mode'              => 'off',
				'template_id'       => 0,
				'lang_templates'    => array(),
				'wrapper'           => 'theme_header_footer',
				'builtin_preset'    => 'atelier',
				'page_style'        => '',
				'logged_out_mode'   => 'wc_login', // wc_login | use_template.
				'override_woodmart' => 'yes',
			),
		);
	}

	/**
	 * Read merged configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config(): array {
		if ( null !== self::$config_cache ) {
			return self::$config_cache;
		}
		$saved = get_option( self::OPTION_KEY, null );
		$defs  = self::get_defaults();
		if ( ! is_array( $saved ) ) {
			self::$config_cache = $defs;
			return self::$config_cache;
		}
		$merged = array();
		foreach ( self::surfaces() as $surf ) {
			$merged[ $surf ] = wp_parse_args(
				isset( $saved[ $surf ] ) && is_array( $saved[ $surf ] ) ? $saved[ $surf ] : array(),
				$defs[ $surf ]
			);
			if ( ! is_array( $merged[ $surf ]['lang_templates'] ?? null ) ) {
				$merged[ $surf ]['lang_templates'] = array();
			}
		}
		self::$config_cache = $merged;
		return self::$config_cache;
	}

	/**
	 * Persist configuration cleanly.
	 *
	 * @param array<string, mixed> $cfg Config array.
	 */
	public static function save_config( array $cfg ): void {
		update_option( self::OPTION_KEY, $cfg, false );
		self::$config_cache = null;
	}

	/**
	 * Bootstrap runtime + admin hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 62 );
			add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_QUICK, array( __CLASS__, 'handle_admin_quick_action' ) );
		}

		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}

		// Rewrite `/shop/?elementor-preview=SHOP_ID` (and `elementor_library`) at `request` BEFORE `WP_Query::parse_query()`,
		// `Polylang`, and `WC_Query::pre_get_posts()` attach product-archive clauses or trigger 404.
		add_filter( 'request', array( __CLASS__, 'filter_elementor_preview_request' ), PHP_INT_MAX );
		add_filter( 'pre_handle_404', array( __CLASS__, 'prevent_elementor_preview_404' ), PHP_INT_MAX, 2 );
		// Detect active takeover surface BEFORE WoodMart/Elementor modules evaluate on `wp` (usually priority 10).
		add_action( 'wp', array( __CLASS__, 'resolve_active_surface' ), -999 );
		// Suppress competing theme custom-layout post queries (e.g. WoodMart `woodmart_layout`) and WC Shop archive rewrites during Takeover / Elementor Editor.
		add_action( 'pre_get_posts', array( __CLASS__, 'maybe_suppress_competing_layout_queries' ), PHP_INT_MAX );
		// Strip competing WoodMart Layouts / Elementor hooks registered during `wp` right after `wp` finishes.
		add_action( 'wp', array( __CLASS__, 'strip_competing_template_hooks' ), PHP_INT_MAX );
		// Guard Elementor preview BEFORE Elementor\Preview::init() (template_redirect:0) and WooCommerce/canonical redirects run.
		add_action( 'template_redirect', array( __CLASS__, 'protect_elementor_editor_preview' ), -999 );
		// Re-verify competing builder hooks right after all template_redirect callbacks (e.g. WoodMart/ElementorPro/WC_Template_Loader late hooks).
		add_action( 'template_redirect', array( __CLASS__, 'strip_competing_template_hooks' ), PHP_INT_MAX );
		// Add takeover & clean theme body classes reliably on every active surface.
		add_filter( 'body_class', array( __CLASS__, 'filter_body_classes' ), 999 );
		// Force clean full-width page metadata on taken-over WC pages (bypass saved WoodMart sidebar meta).
		add_filter( 'get_post_metadata', array( __CLASS__, 'filter_woodmart_page_meta' ), 999, 4 );
		// Bypass theme overrides of structural WooCommerce Cart/Checkout/Account templates when Veltron controls rendering.
		add_filter( 'woocommerce_locate_template', array( __CLASS__, 'filter_woocommerce_locate_template' ), PHP_INT_MAX, 3 );
		add_filter( 'wc_get_template', array( __CLASS__, 'filter_wc_get_template' ), PHP_INT_MAX, 5 );
		// Enqueue Elementor template CSS + Veltron styles early before wp_head.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_takeover_assets' ), 30 );
		// Short-circuit old page content / WC blocks before do_blocks & do_shortcode when replacing inline surfaces.
		add_filter( 'the_content', array( __CLASS__, 'pre_inline_surface_content' ), -999 );
		// Inline content takeover for page-based surfaces (Cart, Checkout, My Account) & empty-cart safety recovery.
		add_filter( 'the_content', array( __CLASS__, 'maybe_replace_inline_surface_content' ), PHP_INT_MAX );

		// Override WoodMart Layouts (v6/v7/v8+) cleanly when a Veltron Commerce surface takeover is explicitly active!
		add_filter( 'option_wd_layouts_conditions', array( __CLASS__, 'maybe_filter_woodmart_conditions' ), 99999 );
		add_filter( 'woodmart_layout_id', array( __CLASS__, 'maybe_clear_woodmart_layout_id' ), 99999, 2 );
		add_filter( 'xts_layout_id', array( __CLASS__, 'maybe_clear_woodmart_layout_id' ), 99999, 2 );
		add_filter( 'woodmart_use_custom_layout', array( __CLASS__, 'maybe_disable_woodmart_layout' ), 99999 );
		add_filter( 'woodmart_is_active_layout', array( __CLASS__, 'maybe_disable_woodmart_layout' ), 99999 );
		add_filter( 'woodmart_has_custom_layout', array( __CLASS__, 'maybe_disable_woodmart_layout' ), 99999 );
		add_filter( 'woodmart_is_custom_layout', array( __CLASS__, 'maybe_disable_woodmart_layout' ), 99999 );
		add_filter( 'xts_use_custom_layout', array( __CLASS__, 'maybe_disable_woodmart_layout' ), 99999 );
		add_filter( 'xts_is_active_layout', array( __CLASS__, 'maybe_disable_woodmart_layout' ), 99999 );
		add_filter( 'xts_has_custom_layout', array( __CLASS__, 'maybe_disable_woodmart_layout' ), 99999 );
		add_filter( 'woodmart_get_active_layout', array( __CLASS__, 'maybe_clear_woodmart_layout_id' ), 99999 );
		add_filter( 'woodmart_main_layout_id', array( __CLASS__, 'maybe_clear_woodmart_layout_id' ), 99999 );
		add_filter( 'woodmart_get_layout_id', array( __CLASS__, 'maybe_clear_woodmart_layout_id' ), 99999 );
		add_filter( 'woodmart_custom_layout_id', array( __CLASS__, 'maybe_clear_woodmart_layout_id' ), 99999 );
		add_filter( 'woodmart_get_sidebar_class', array( __CLASS__, 'maybe_fullwidth_woodmart_sidebar' ), 99999 );
		add_filter( 'woodmart_get_content_class', array( __CLASS__, 'maybe_fullwidth_woodmart_sidebar' ), 99999 );
		add_filter( 'woodmart_get_main_content_class', array( __CLASS__, 'maybe_fullwidth_woodmart_sidebar' ), 99999 );
		add_filter( 'woodmart_get_page_layout', array( __CLASS__, 'maybe_fullwidth_woodmart_sidebar' ), 99999 );
		add_filter( 'woodmart_page_title', array( __CLASS__, 'maybe_hide_woodmart_checkout_title' ), 99999 );
		add_filter( 'woodmart_is_shop_archive', array( __CLASS__, 'maybe_disable_woodmart_shop_flag_for_elementor' ), 99999 );
		add_filter( 'woodmart_get_opt', array( __CLASS__, 'filter_woodmart_opt_for_elementor_preview' ), 99999, 2 );
		add_filter( 'xts_get_opt', array( __CLASS__, 'filter_woodmart_opt_for_elementor_preview' ), 99999, 2 );
		add_filter( 'woodmart_option', array( __CLASS__, 'filter_woodmart_opt_for_elementor_preview' ), 99999, 2 );

		// Suppress Elementor Pro Theme Builder single/archive (and header/footer in canvas mode) so old layouts never double-render.
		add_filter( 'elementor/theme/need_override_location', array( __CLASS__, 'maybe_block_elementor_pro_location' ), PHP_INT_MAX, 2 );
		add_filter( 'elementor/theme/get_location_templates', array( __CLASS__, 'maybe_empty_elementor_pro_location_templates' ), PHP_INT_MAX, 2 );

		// Guard `template_include` output buffer against rogue callbacks and take over cleanly at PHP_INT_MAX.
		add_filter( 'template_include', array( __CLASS__, 'begin_template_include_guard' ), defined( 'PHP_INT_MIN' ) ? PHP_INT_MIN : -2147483647 );
		add_filter( 'template_include', array( __CLASS__, 'maybe_override_template' ), PHP_INT_MAX );
	}

	/**
	 * Whether current request is a WooCommerce Checkout endpoint actively managed by Veltron Studio
	 * (`order-received` Luxury Thank-You Page or `order-pay` Checkout Studio).
	 */
	public static function is_active_checkout_endpoint_studio(): bool {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ! function_exists( 'is_wc_endpoint_url' ) ) {
			return false;
		}
		if ( is_wc_endpoint_url( 'order-received' ) ) {
			return class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && Checkout_Conversion::is_thankyou_page_enabled();
		}
		if ( is_wc_endpoint_url( 'order-pay' ) ) {
			return class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && Checkout_Conversion::is_enabled();
		}
		return false;
	}

	/**
	 * Whether active takeover should swap the page content inside the theme's native page template
	 * (used for Cart, Checkout & My Account in theme_header_footer mode so headers/footers/containers stay 100% intact).
	 */
	public static function is_inline_content_takeover(): bool {
		if ( ! in_array( self::$active_surface, array( 'cart', 'checkout', 'my_account' ), true ) ) {
			return false;
		}
		if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
			return false;
		}
		// Order-Received & Order-Pay endpoints always keep theme header/footer intact, even if Checkout mode is 'off' or 'canvas'.
		if ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() ) {
			return true;
		}
		$cfg   = self::get_config();
		$s_cfg = $cfg[ self::$active_surface ] ?? array();
		return 'off' !== ( $s_cfg['mode'] ?? 'off' ) && 'canvas' !== ( $s_cfg['wrapper'] ?? 'theme_header_footer' );
	}

	/**
	 * Resolve target preview/editor post ID when Elementor is active.
	 */
	private static function get_elementor_preview_post_id(): int {
		if ( ! is_admin() && isset( $_GET['elementor-preview'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$pid = absint( wp_unslash( $_GET['elementor-preview'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $pid > 0 ) {
				return $pid;
			}
		}
		if ( is_admin() && isset( $_GET['post'], $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( (string) $_GET['action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return absint( wp_unslash( $_GET['post'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		return (int) get_queried_object_id();
	}

	/**
	 * Collect all core WooCommerce page IDs (Shop, Cart, Checkout, My Account) across all active languages (Polylang / WPML).
	 *
	 * @return int[]
	 */
	public static function get_all_wc_page_ids_multilingual(): array {
		static $cached = null;
		if ( null !== $cached ) {
			return $cached;
		}
		$ids = array();
		if ( function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' ) as $wc_key ) {
				$pid = (int) wc_get_page_id( $wc_key );
				if ( $pid > 0 ) {
					$ids[] = $pid;
					if ( function_exists( 'pll_get_post_translations' ) ) {
						$trs = pll_get_post_translations( $pid );
						if ( is_array( $trs ) ) {
							foreach ( $trs as $tr_id ) {
								$tr_id = absint( $tr_id );
								if ( $tr_id > 0 ) {
									$ids[] = $tr_id;
								}
							}
						}
					}
					if ( has_filter( 'wpml_active_languages' ) && has_filter( 'wpml_object_id' ) ) {
						$langs = apply_filters( 'wpml_active_languages', null, array() );
						if ( is_array( $langs ) ) {
							foreach ( array_keys( $langs ) as $lc ) {
								$tr_id = absint( apply_filters( 'wpml_object_id', $pid, 'page', false, (string) $lc ) );
								if ( $tr_id > 0 ) {
									$ids[] = $tr_id;
								}
							}
						}
					}
				}
			}
		}
		$cached = array_values( array_unique( array_filter( array_map( 'absint', $ids ) ) ) );
		return $cached;
	}

	/**
	 * Check whether a post ID is a valid Elementor-editable page, library template, or Elementor-built product.
	 */
	private static function is_elementor_editable_preview_id( int $post_id ): bool {
		if ( $post_id <= 0 ) {
			return false;
		}
		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) || 'woodmart_layout' === (string) $post->post_type ) {
			return false;
		}
		if ( in_array( (string) $post->post_type, array( 'page', 'elementor_library' ), true ) ) {
			return true;
		}
		return 'product' === (string) $post->post_type
			&& 'builder' === (string) get_post_meta( $post_id, '_elementor_edit_mode', true );
	}

	/**
	 * Intercept `/shop/?elementor-preview=SHOP_ID` (and `elementor_library`) at `request` BEFORE
	 * `WP_Query::parse_query()`, `Polylang`, and `WC_Query::pre_get_posts()` turn the request into
	 * a `product` archive query with `posts_clauses` / taxonomy filters.
	 *
	 * @param array<string, mixed> $query_vars Parsed WordPress request variables.
	 * @return array<string, mixed>
	 */
	public static function filter_elementor_preview_request( array $query_vars ): array {
		if ( is_admin() || wp_doing_ajax() ) {
			return $query_vars;
		}
		$preview_id = isset( $_GET['elementor-preview'] ) ? absint( wp_unslash( $_GET['elementor-preview'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! self::is_elementor_editable_preview_id( $preview_id ) ) {
			return $query_vars;
		}
		$post = get_post( $preview_id );
		if ( ! ( $post instanceof \WP_Post ) ) {
			return $query_vars;
		}
		$ptype = (string) $post->post_type;
		self::$protecting_elementor = true;

		$clean_qv = array(
			'post_type'         => $ptype,
			'elementor-preview' => (string) $preview_id,
		);
		if ( 'page' === $ptype ) {
			$clean_qv['page_id'] = $preview_id;
			if ( ! empty( $query_vars['lang'] ) && is_string( $query_vars['lang'] ) ) {
				$clean_qv['lang'] = sanitize_text_field( $query_vars['lang'] );
			}
		} elseif ( 'elementor_library' === $ptype ) {
			$clean_qv['p']                 = $preview_id;
			$clean_qv['elementor_library'] = (string) $post->post_name;
		} else {
			$clean_qv['p'] = $preview_id;
			if ( ! empty( $query_vars['lang'] ) && is_string( $query_vars['lang'] ) ) {
				$clean_qv['lang'] = sanitize_text_field( $query_vars['lang'] );
			}
		}

		return $clean_qv;
	}

	/**
	 * Never let `WP::handle_404()` mark a valid Elementor preview frame (`/shop/?elementor-preview=...`) as 404.
	 *
	 * @param bool      $preempt  Existing short-circuit boolean.
	 * @param \WP_Query $wp_query Global WP_Query instance.
	 * @return bool
	 */
	public static function prevent_elementor_preview_404( $preempt, $wp_query ) {
		unset( $wp_query );
		if ( is_admin() || wp_doing_ajax() ) {
			return $preempt;
		}
		$is_el = self::$protecting_elementor || ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() );
		if ( ! $is_el ) {
			return $preempt;
		}
		$preview_id = self::get_elementor_preview_post_id();
		if ( self::is_elementor_editable_preview_id( $preview_id ) ) {
			return true;
		}
		return $preempt;
	}

	/**
	 * Neutralize WoodMart Shop archive flag when protecting Elementor editor previews.
	 *
	 * @param mixed $flag Original boolean.
	 * @return mixed
	 */
	public static function maybe_disable_woodmart_shop_flag_for_elementor( $flag ) {
		if ( self::$protecting_elementor ) {
			return false;
		}
		return $flag;
	}

	/**
	 * Override WoodMart Shop PJAX, sidebar & page-title options during Elementor preview so
	 * editing the Shop page or `elementor_library` never triggers WoodMart archive PJAX or sidebars.
	 *
	 * @param mixed  $value Option value.
	 * @param string $slug  Option key.
	 * @return mixed
	 */
	public static function filter_woodmart_opt_for_elementor_preview( $value, string $slug = '' ) {
		if ( ! self::$protecting_elementor || '' === $slug ) {
			return $value;
		}
		static $false_keys = array(
			'ajax_shop',
			'shop_ajax',
			'shop_filters',
			'shop_widgets_collapse',
			'shop_page_title',
			'shop_hide_sidebar_desktop',
			'shop_hide_sidebar_tablet',
			'shop_hide_sidebar_mobile',
			'sticky_sidebar_btn',
			'sticky_sidebar',
		);
		if ( in_array( $slug, $false_keys, true ) ) {
			return false;
		}
		if ( 'shop_layout' === $slug ) {
			return 'full-width';
		}
		if ( 'page_layout' === $slug ) {
			return 'without';
		}
		return $value;
	}

	/**
	 * Suppress theme custom-layout post queries (such as WoodMart `woodmart_layout`) while Veltron Takeover
	 * or Elementor Editor protection is active, and stop WooCommerce `WC_Query` from turning Shop (`?elementor-preview=SHOP_ID`)
	 * into a `product` archive query ahead of `WP::handle_404()` and `Elementor\Preview::init()`.
	 */
	public static function maybe_suppress_competing_layout_queries( \WP_Query $query ): void {
		if ( self::$allowing_layout_lookup ) {
			return;
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		$is_el_ctx  = self::$protecting_elementor || ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() );
		$preview_id = $is_el_ctx ? self::get_elementor_preview_post_id() : 0;

		if ( $is_el_ctx && ! wp_doing_ajax() && $query->is_main_query() && $preview_id > 0 ) {
			$ptype = (string) get_post_type( $preview_id );
			if ( in_array( $ptype, array( 'page', 'elementor_library' ), true ) ) {
				$q_pt         = $query->get( 'post_type' );
				$is_prod_arch = ( 'product' === $q_pt )
					|| ( is_array( $q_pt ) && in_array( 'product', $q_pt, true ) )
					|| 'product_query' === (string) $query->get( 'wc_query' )
					|| $query->is_post_type_archive( 'product' )
					|| $query->is_archive;
				$wc_page_ids  = self::get_all_wc_page_ids_multilingual();
				$is_wc_page   = in_array( $preview_id, $wc_page_ids, true );
				$target_q_id  = 'page' === $ptype ? (int) $query->get( 'page_id' ) : (int) $query->get( 'p' );

				if ( $is_prod_arch || $is_wc_page || $target_q_id !== $preview_id || 'elementor_library' === $ptype ) {
					$query->set( 'post_type', $ptype );
					if ( 'page' === $ptype ) {
						$query->set( 'page_id', $preview_id );
						$query->set( 'p', 0 );
					} else {
						$query->set( 'p', $preview_id );
						$query->set( 'page_id', 0 );
						$query->set( 'lang', '' );
					}
					$query->set( 'wc_query', '' );
					$query->set( 'posts_per_page', 1 );
					$query->set( 'paged', 0 );
					$query->set( 'error', '' );
					foreach ( array( 'post_parent', 'name', 'pagename', 'category_name', 'tag', 'taxonomy', 'term', 'product_cat', 'product_tag', 's', 'orderby', 'order', 'meta_query', 'tax_query' ) as $qv_clear ) {
						$query->set( $qv_clear, '' );
					}
					$query->is_archive           = false;
					$query->is_post_type_archive = false;
					$query->is_tax               = false;
					$query->is_home              = false;
					$query->is_404               = false;
					$query->is_search            = false;
					$query->is_page              = ( 'page' === $ptype );
					$query->is_singular          = true;
					return;
				}
			}
		}

		$pt           = $query->get( 'post_type' );
		$is_wm_layout = ( 'woodmart_layout' === $pt ) || ( is_array( $pt ) && in_array( 'woodmart_layout', $pt, true ) );
		if ( ! $is_wm_layout ) {
			return;
		}
		if ( is_singular( 'woodmart_layout' ) ) {
			return;
		}
		if ( $preview_id > 0 && 'woodmart_layout' === (string) get_post_type( $preview_id ) ) {
			return;
		}

		$should_block = $is_el_ctx;
		if ( ! $should_block && '' !== self::$active_surface ) {
			$cfg               = self::get_config();
			$force_ep_override = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );
			$should_block      = $force_ep_override || 'yes' === ( $cfg[ self::$active_surface ]['override_woodmart'] ?? 'yes' );
		}
		if ( ! $should_block ) {
			return;
		}

		$query->set( 'post__in', array( 0 ) );
	}

	/**
	 * Print clean full-width CSS inside `<head>` during Elementor editor preview so no theme sidebar squeezes `the_content()`.
	 */
	public static function print_elementor_editor_shell_css(): void {
		if ( ! self::$protecting_elementor ) {
			return;
		}
		?>
		<style id="wsp-elementor-editor-shell-css">
			.wsp-el-editor-main,
			.wsp-el-editor-shell .wsp-takeover-container,
			.wsp-takeover-classic-wrap { display: block; width: 100% !important; max-width: 100% !important; box-sizing: border-box; float: none !important; margin-left: 0 !important; margin-right: 0 !important; }
			.wsp-el-editor-shell .sidebar-container,
			.wsp-el-editor-shell #secondary.widget-area,
			.wsp-el-editor-shell .widget-area.sidebar { display: none !important; }
			.wsp-el-editor-shell .site-content,
			.wsp-el-editor-shell #primary.content-area,
			.wsp-el-editor-shell .ast-container > #primary,
			.wsp-el-editor-shell .site-container > #primary,
			.wsp-el-editor-shell .col-full > #primary,
			.wsp-el-editor-shell #content-wrap > #primary { width: 100% !important; max-width: 100% !important; flex: 0 0 100% !important; }
		</style>
		<?php
	}

	/**
	 * Protect Elementor editor & preview frames on Shop, Single Product, Cart, Checkout, My Account,
	 * and `elementor_library` templates against WooCommerce empty-cart redirects, 404/archive Shop rewrites,
	 * canonical/Polylang redirects, theme Layouts hijacks, and missing `the_content()` area errors across ANY theme.
	 */
	public static function protect_elementor_editor_preview(): void {
		$is_el_ctx = ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() )
			|| is_singular( 'elementor_library' );

		if ( ! $is_el_ctx ) {
			return;
		}

		$preview_id = self::get_elementor_preview_post_id();
		$ptype      = $preview_id > 0 ? (string) get_post_type( $preview_id ) : '';

		// Never interfere when the merchant is intentionally editing a WoodMart Layout post itself.
		if ( 'woodmart_layout' === $ptype || is_singular( 'woodmart_layout' ) ) {
			return;
		}

		self::$protecting_elementor = true;

		// 1. Prevent WooCommerce, WordPress canonical & Polylang from redirecting preview iframes (e.g. `/shop/?elementor-preview=...`).
		remove_action( 'template_redirect', 'redirect_canonical' );
		add_filter( 'redirect_canonical', '__return_false', PHP_INT_MAX );
		add_filter( 'pll_check_canonical_url', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_redirect_single_search_result', '__return_false', PHP_INT_MAX );
		add_filter( 'woodmart_redirect_empty_search', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_checkout_redirect_empty_cart', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_checkout_update_order_review_expired', '__return_false', PHP_INT_MAX );
		add_filter( 'woocommerce_cart_redirect_after_error', '__return_false', PHP_INT_MAX );
		add_filter( 'body_class', static function ( array $classes ): array {
			$classes[] = 'wsp-el-editor-shell';
			return array_values( array_unique( $classes ) );
		}, 999 );
		add_action( 'wp_head', array( __CLASS__, 'print_elementor_editor_shell_css' ), 97 );

		// Suppress theme Shop sidebars & WoodMart sticky sidebar openers in Elementor preview too.
		remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
		add_filter( 'is_active_sidebar', array( __CLASS__, 'maybe_suppress_shop_sidebar' ), 999, 2 );
		if ( class_exists( __NAMESPACE__ . '\\Woodmart_Compat' ) ) {
			Woodmart_Compat::suppress_takeover_sidebar_chrome( 'shop_archive' );
		}

		// 2. Restore singular WP_Query + $wp_the_query across ALL WooCommerce storefront pages (and Polylang/WPML translations)
		// and Elementor Library templates if WooCommerce or theme hooks turned Shop into a product archive or 404.
		$wc_page_ids = self::get_all_wc_page_ids_multilingual();
		if ( $preview_id > 0 && in_array( $ptype, array( 'page', 'elementor_library' ), true ) ) {
			global $wp_query;
			$is_wc_page = in_array( $preview_id, $wc_page_ids, true );
			if ( $wp_query instanceof \WP_Query && (
				$is_wc_page
				|| 'elementor_library' === $ptype
				|| $wp_query->is_404
				|| $wp_query->is_archive
				|| $wp_query->is_post_type_archive( 'product' )
				|| ( function_exists( 'is_shop' ) && is_shop() )
				|| (int) $wp_query->get_queried_object_id() !== $preview_id
				|| ! $wp_query->have_posts()
			) ) {
				$preview_post = get_post( $preview_id );
				if ( $preview_post instanceof \WP_Post ) {
					$wp_query->is_404               = false;
					$wp_query->is_archive           = false;
					$wp_query->is_post_type_archive = false;
					$wp_query->is_tax               = false;
					$wp_query->is_home              = false;
					$wp_query->is_search            = false;
					$wp_query->is_feed              = false;
					$wp_query->is_page              = ( 'page' === $ptype );
					$wp_query->is_singular          = true;
					$wp_query->query_vars['post_type'] = $ptype;
					if ( 'page' === $ptype ) {
						$wp_query->query_vars['page_id'] = $preview_id;
					} else {
						$wp_query->query_vars['p'] = $preview_id;
					}
					unset( $wp_query->query_vars['wc_query'], $wp_query->query_vars['error'] );
					$wp_query->queried_object       = $preview_post;
					$wp_query->queried_object_id    = $preview_id;
					$wp_query->posts                = array( $preview_post );
					$wp_query->post                 = $preview_post;
					$wp_query->post_count           = 1;
					$wp_query->found_posts          = 1;
					$wp_query->max_num_pages        = 1;
					$wp_query->current_post         = -1;
					$GLOBALS['wp_the_query']        = $wp_query;
					$GLOBALS['post']                = $preview_post;
					status_header( 200 );
					setup_postdata( $preview_post );
				}
			}
		}

		// 3. Strip competing theme layouts, WC template loader & Elementor Pro single/archive wrappers so `the_content()` always renders inside Elementor.
		self::strip_competing_template_hooks();
	}

	/**
	 * Determine whether the current frontend request matches an enabled takeover surface.
	 */
	public static function resolve_active_surface(): void {
		self::$active_surface       = '';
		self::$active_template_id   = 0;
		self::$protecting_elementor = false;

		if ( is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		// Protect Elementor editor / preview screens instead of bailing out blindly to WoodMart/WC overrides.
		if ( ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) || is_singular( 'elementor_library' ) ) {
			self::protect_elementor_editor_preview();
			return;
		}
		if ( is_singular( 'woodmart_layout' ) ) {
			return;
		}

		// Suppress WooCommerce / theme geolocation & shipping-zone debug notices globally on storefront views when enabled
		// — regardless of whether Page Takeover is ON or OFF and regardless of active theme.
		$gp_geo = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::get_global_product_defaults() : array();
		if ( 'yes' === ( $gp_geo['hide_geolocation_notices'] ?? 'yes' ) && class_exists( __NAMESPACE__ . '\\Woodmart_Compat' ) ) {
			$on_shop_view  = ( function_exists( 'is_shop' ) && is_shop() )
				|| ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() )
				|| is_post_type_archive( 'product' );
			$on_store_view = $on_shop_view
				|| ( function_exists( 'is_product' ) && is_product() )
				|| ( function_exists( 'is_cart' ) && is_cart() )
				|| ( function_exists( 'is_checkout' ) && is_checkout() )
				|| ( function_exists( 'is_account_page' ) && is_account_page() );
			if ( $on_store_view ) {
				Woodmart_Compat::suppress_geo_debug_notices();
				if ( function_exists( 'is_product' ) && is_product() ) {
					Woodmart_Compat::suppress_single_product_geo_notices();
				}
			}
		}

		$cfg                         = self::get_config();
		$surface                     = '';
		$is_checkout_endpoint_studio = false;

		if ( function_exists( 'is_product' ) && is_product() ) {
			$s = $cfg['single_product'];
			if ( 'off' !== ( $s['mode'] ?? 'off' ) ) {
				$allowed_cats = array_filter( array_map( 'absint', (array) ( $s['product_cats'] ?? array() ) ) );
				if ( empty( $allowed_cats ) || has_term( $allowed_cats, 'product_cat', get_queried_object_id() ) ) {
					$surface = 'single_product';
				}
			}
		} elseif ( ( function_exists( 'is_shop' ) && is_shop() ) || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) || is_post_type_archive( 'product' ) ) {
			$s = $cfg['shop_archive'];
			if ( 'off' !== ( $s['mode'] ?? 'off' ) ) {
				$scope   = (string) ( $s['shop_scope'] ?? 'all' );
				$is_tax  = function_exists( 'is_product_taxonomy' ) && is_product_taxonomy();
				$is_shop = ( function_exists( 'is_shop' ) && is_shop() ) || ( is_post_type_archive( 'product' ) && ! $is_tax );
				if ( 'all' === $scope || ( 'shop_only' === $scope && $is_shop ) || ( 'tax_only' === $scope && $is_tax ) ) {
					$surface = 'shop_archive';
				}
			}
		} elseif ( function_exists( 'is_cart' ) && is_cart() ) {
			if ( 'off' !== ( $cfg['cart']['mode'] ?? 'off' ) ) {
				$surface = 'cart';
			}
		} elseif ( function_exists( 'is_checkout' ) && is_checkout() ) {
			$is_endpoint       = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url();
			$is_order_received = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' );
			$is_order_pay      = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
			$is_ty_studio      = $is_order_received && class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && Checkout_Conversion::is_thankyou_page_enabled();
			$is_pay_studio     = $is_order_pay && class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && Checkout_Conversion::is_enabled();
			if ( $is_ty_studio || $is_pay_studio ) {
				$surface                     = 'checkout';
				$is_checkout_endpoint_studio = true;
			} elseif ( ! $is_endpoint && 'off' !== ( $cfg['checkout']['mode'] ?? 'off' ) ) {
				$surface = 'checkout';
			}
		} elseif ( function_exists( 'is_account_page' ) && is_account_page() ) {
			$s = $cfg['my_account'];
			if ( 'off' !== ( $s['mode'] ?? 'off' ) ) {
				$surface = 'my_account';
			}
		}

		if ( '' === $surface ) {
			return;
		}

		$s_cfg = $cfg[ $surface ];
		if ( ! $is_checkout_endpoint_studio && 'elementor_template' === ( $s_cfg['mode'] ?? 'off' ) ) {
			$tmpl_id = self::resolve_template_id( $surface );
			if ( $tmpl_id <= 0 || 'publish' !== get_post_status( $tmpl_id ) ) {
				// Invalid or deleted template: fail open safely to theme default!
				return;
			}
			self::$active_template_id = $tmpl_id;
		}

		self::$active_surface = $surface;

		// Suppress competing theme/builder template hooks & sidebars immediately.
		self::strip_competing_template_hooks();

		// Suppress geolocation / shipping zone debug notices when enabled globally.
		if ( in_array( $surface, array( 'single_product', 'shop_archive', 'cart', 'checkout', 'my_account' ), true ) ) {
			$gp = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::get_global_product_defaults() : array();
			if ( 'yes' === ( $gp['hide_geolocation_notices'] ?? 'yes' ) ) {
				Woodmart_Compat::suppress_single_product_geo_notices();
			}
		}

		// Suppress theme sidebar widgets & WoodMart sticky off-canvas sidebar opener cleanly on taken-over views.
		if ( in_array( $surface, array( 'single_product', 'shop_archive', 'cart', 'checkout', 'my_account' ), true ) ) {
			remove_action( 'woocommerce_sidebar', 'woocommerce_get_sidebar', 10 );
			add_filter( 'is_active_sidebar', array( __CLASS__, 'maybe_suppress_shop_sidebar' ), 999, 2 );
			if ( class_exists( __NAMESPACE__ . '\\Woodmart_Compat' ) ) {
				Woodmart_Compat::suppress_takeover_sidebar_chrome( $surface );
			}
		}
	}

	/**
	 * Strip competing WoodMart Layout, Elementor Pro Theme Builder, and WooCommerce hooks on taken-over views.
	 * Intentionally idempotent (no sticky lock) so late `template_redirect` / `template_include` calls clean late hooks too.
	 */
	public static function strip_competing_template_hooks(): void {
		if ( '' === self::$active_surface && ! self::$protecting_elementor ) {
			return;
		}

		$cfg               = self::get_config();
		$s_cfg             = '' !== self::$active_surface ? ( $cfg[ self::$active_surface ] ?? array() ) : array();
		$force_ep_override = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );
		$override_woodmart = self::$protecting_elementor || $force_ep_override || 'yes' === ( $s_cfg['override_woodmart'] ?? 'yes' );
		$is_canvas         = ! self::$protecting_elementor && ! $force_ep_override && 'canvas' === ( $s_cfg['wrapper'] ?? 'theme_header_footer' );
		$is_inline         = ! self::$protecting_elementor && self::is_inline_content_takeover();

		// Helper to check if a WP hook callback belongs to one of the given class/namespace prefixes.
		$matches_prefix = static function ( $callback, array $prefixes ): bool {
			$target = '';
			if ( is_array( $callback ) && isset( $callback[0] ) ) {
				$target = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
			} elseif ( is_string( $callback ) ) {
				$target = $callback;
			}
			if ( '' === $target ) {
				return false;
			}
			foreach ( $prefixes as $prefix ) {
				if ( false !== stripos( $target, $prefix ) ) {
					return true;
				}
			}
			return false;
		};

		// Remove competing `template_include` callbacks EVEN in inline mode so theme custom layouts
		// (`XTS\Modules\Layouts`, `WC_Template_Loader`, etc.) cannot hijack `template_include` ahead of our template.
		if ( isset( $GLOBALS['wp_filter']['template_include'] ) && is_object( $GLOBALS['wp_filter']['template_include'] ) ) {
			$prefixes = array(
				'ElementorPro\\Modules\\ThemeBuilder',
				'ElementorPro\\Modules\\Woocommerce',
			);
			if ( ! self::$protecting_elementor ) {
				$prefixes[] = 'Elementor\\Modules\\PageTemplates';
			} else {
				$prefixes[] = 'WC_Template_Loader';
			}
			if ( $override_woodmart ) {
				$prefixes[] = 'XTS\\Modules\\Layouts';
				if ( ! $is_inline ) {
					$prefixes[] = 'woodmart_';
				}
			}
			$hook_obj = $GLOBALS['wp_filter']['template_include'];
			if ( isset( $hook_obj->callbacks ) && is_array( $hook_obj->callbacks ) ) {
				foreach ( $hook_obj->callbacks as $prio => $items ) {
					if ( ! is_array( $items ) ) {
						continue;
					}
					foreach ( $items as $cb ) {
						if ( isset( $cb['function'] ) && $matches_prefix( $cb['function'], $prefixes ) ) {
							remove_filter( 'template_include', $cb['function'], (int) $prio );
						}
					}
				}
			}
		}

		// In Elementor preview mode, also strip `WC_Template_Loader::unsupported_theme_init` (template_redirect:10),
		// `WC_Template_Loader::unsupported_theme_shop_content_filter` (the_content:10), WoodMart Layouts & ElementorPro WC
		// so WooCommerce's `is_shop()` content replacement NEVER discards Elementor's `builder_wrapper` on Shop pages.
		if ( self::$protecting_elementor ) {
			$tr_prefixes = array(
				'WC_Template_Loader',
				'XTS\\Modules\\Layouts',
				'ElementorPro\\Modules\\Woocommerce',
			);
			foreach ( array( 'template_redirect', 'the_content' ) as $el_guard_hook ) {
				if ( empty( $GLOBALS['wp_filter'][ $el_guard_hook ] ) || ! is_object( $GLOBALS['wp_filter'][ $el_guard_hook ] ) ) {
					continue;
				}
				$h_obj = $GLOBALS['wp_filter'][ $el_guard_hook ];
				if ( isset( $h_obj->callbacks ) && is_array( $h_obj->callbacks ) ) {
					foreach ( $h_obj->callbacks as $prio => $items ) {
						foreach ( (array) $items as $cb ) {
							if ( isset( $cb['function'] ) && $matches_prefix( $cb['function'], $tr_prefixes ) ) {
								remove_filter( $el_guard_hook, $cb['function'], (int) $prio );
							}
						}
					}
				}
			}
		}

		// Strip WoodMart Layout hooks (`XTS\Modules\Layouts\*`) while keeping native theme header/wrapper hooks intact.
		if ( $override_woodmart ) {
			$wm_hooks = array(
				'woodmart_single_product_layout',
				'woodmart_shop_archive_layout',
				'woodmart_cart_layout',
				'woodmart_checkout_layout',
				'woodmart_thank_you_page_layout',
				'woodmart_my_account_layout',
				'woodmart_after_header',
				'woodmart_before_main_content',
				'woodmart_before_content',
				'woodmart_after_content',
				'woodmart_before_shop_loop',
				'woodmart_after_shop_loop',
				'woodmart_shop_page_title',
				'woodmart_before_wp_footer',
				'woocommerce_before_main_content',
				'woocommerce_after_main_content',
				'woocommerce_before_shop_loop',
				'woocommerce_after_shop_loop',
				'woocommerce_archive_description',
				'woocommerce_locate_template',
				'wc_get_template',
			);
			foreach ( $wm_hooks as $h_name ) {
				if ( empty( $GLOBALS['wp_filter'][ $h_name ] ) || ! is_object( $GLOBALS['wp_filter'][ $h_name ] ) ) {
					continue;
				}
				$h_obj = $GLOBALS['wp_filter'][ $h_name ];
				if ( isset( $h_obj->callbacks ) && is_array( $h_obj->callbacks ) ) {
					foreach ( $h_obj->callbacks as $prio => $items ) {
						foreach ( (array) $items as $cb ) {
							if ( isset( $cb['function'] ) && $matches_prefix( $cb['function'], array( 'XTS\\Modules\\Layouts' ) ) ) {
								remove_filter( $h_name, $cb['function'], (int) $prio );
							}
						}
					}
				}
			}
		}

		// Also strip late WoodMart sticky off-canvas sidebar opener hooks registered during `wp` / `template_redirect`.
		if ( ( '' !== self::$active_surface || self::$protecting_elementor ) && class_exists( __NAMESPACE__ . '\\Woodmart_Compat' ) ) {
			Woodmart_Compat::suppress_takeover_sidebar_chrome( '' !== self::$active_surface ? self::$active_surface : 'shop_archive' );
		}

		// In blank canvas mode, prevent Elementor Pro Theme_Support from hijacking get_header/get_footer.
		if ( $is_canvas ) {
			foreach ( array( 'get_header', 'get_footer' ) as $hf_hook ) {
				if ( empty( $GLOBALS['wp_filter'][ $hf_hook ] ) || ! is_object( $GLOBALS['wp_filter'][ $hf_hook ] ) ) {
					continue;
				}
				$hf_obj = $GLOBALS['wp_filter'][ $hf_hook ];
				if ( isset( $hf_obj->callbacks ) && is_array( $hf_obj->callbacks ) ) {
					foreach ( $hf_obj->callbacks as $prio => $items ) {
						foreach ( (array) $items as $cb ) {
							if ( isset( $cb['function'] ) && $matches_prefix( $cb['function'], array( 'ElementorPro\\Modules\\ThemeBuilder' ) ) ) {
								remove_action( $hf_hook, $cb['function'], (int) $prio );
							}
						}
					}
				}
			}
		}

		// Strip WoodMart Checkout Order Table module filters (`XTS\Modules\Checkout_Order_Table`) on taken-over Checkout
		// so theme remove/image/qty markup never duplicates Veltron Checkout Studio's compact product summary & steppers.
		if ( 'checkout' === self::$active_surface && class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && ! Checkout_Conversion::is_user_elementor_checkout() ) {
			Checkout_Conversion::strip_competing_order_table_filters();
		}
	}

	/**
	 * Block Elementor Pro Theme Builder from overriding Single / Archive (or Header/Footer in canvas mode).
	 *
	 * @param mixed  $need_override Original boolean.
	 * @param string $location      Theme Builder location slug.
	 * @return mixed
	 */
	public static function maybe_block_elementor_pro_location( $need_override, string $location = '' ) {
		if ( self::$protecting_elementor ) {
			if ( in_array( $location, array( 'single', 'archive', 'single_product', 'product_archive', 'single_page', 'single_post' ), true ) ) {
				return false;
			}
			return $need_override;
		}
		if ( '' === self::$active_surface ) {
			return $need_override;
		}
		$cfg       = self::get_config();
		$is_canvas = 'canvas' === ( $cfg[ self::$active_surface ]['wrapper'] ?? 'theme_header_footer' );
		if ( $is_canvas ) {
			return false;
		}
		if ( in_array( $location, array( 'single', 'archive', 'single_product', 'product_archive' ), true ) ) {
			return false;
		}
		return $need_override;
	}

	/**
	 * Empty Elementor Pro Theme Builder templates for Single / Archive (or all in canvas mode) during Takeover.
	 *
	 * @param mixed  $templates Templates array.
	 * @param string $location  Theme Builder location slug.
	 * @return mixed
	 */
	public static function maybe_empty_elementor_pro_location_templates( $templates, string $location = '' ) {
		if ( self::$protecting_elementor ) {
			if ( in_array( $location, array( 'single', 'archive', 'single_product', 'product_archive', 'single_page', 'single_post' ), true ) ) {
				return array();
			}
			return $templates;
		}
		if ( '' === self::$active_surface ) {
			return $templates;
		}
		$cfg       = self::get_config();
		$is_canvas = 'canvas' === ( $cfg[ self::$active_surface ]['wrapper'] ?? 'theme_header_footer' );
		if ( $is_canvas || in_array( $location, array( 'single', 'archive', 'single_product', 'product_archive' ), true ) ) {
			return array();
		}
		return $templates;
	}

	/**
	 * Start a lightweight output buffer at the start of `template_include` so rogue callbacks cannot echo a prior template.
	 */
	public static function begin_template_include_guard( string $template ): string {
		if ( '' !== self::$active_surface && ! self::is_inline_content_takeover() && 0 === self::$guard_ob_level ) {
			ob_start();
			self::$guard_ob_level = ob_get_level();
		}
		return $template;
	}

	/**
	 * Resolve Elementor template ID for a surface honoring Polylang language overrides.
	 */
	public static function resolve_template_id( string $surface ): int {
		$cfg   = self::get_config();
		$s_cfg = $cfg[ $surface ] ?? array();
		$lang  = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : '';

		if ( '' !== $lang && ! empty( $s_cfg['lang_templates'][ $lang ] ) ) {
			$over = absint( $s_cfg['lang_templates'][ $lang ] );
			if ( $over > 0 && 'publish' === get_post_status( $over ) ) {
				return $over;
			}
		}

		$id = absint( $s_cfg['template_id'] ?? 0 );
		if ( $id > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$tr = Polylang_Compat::translate_post_id( $id );
			if ( $tr > 0 && 'publish' === get_post_status( $tr ) ) {
				return $tr;
			}
		}
		return $id;
	}

	/**
	 * Whether current request is taken over by Template_Manager (optionally check specific surface).
	 */
	public static function is_active( string $surface = '' ): bool {
		if ( '' === self::$active_surface ) {
			return false;
		}
		return '' === $surface || self::$active_surface === $surface;
	}

	public static function get_active_surface(): string {
		return self::$active_surface;
	}

	public static function get_active_template_id(): int {
		return self::$active_template_id;
	}

	/**
	 * Filter WoodMart `wd_layouts_conditions` option on the fly so active Veltron surfaces cleanly win.
	 *
	 * @param mixed $conditions Saved WoodMart layout conditions.
	 * @return mixed
	 */
	public static function maybe_filter_woodmart_conditions( $conditions ) {
		if ( ! is_array( $conditions ) ) {
			return $conditions;
		}
		if ( self::$protecting_elementor ) {
			foreach ( array( 'single_product', 'shop_archive', 'cart', 'empty_cart', 'checkout_form', 'checkout_content', 'checkout', 'thank_you_page', 'my_account', 'login_register', 'lost_password' ) as $k ) {
				unset( $conditions[ $k ] );
			}
			return $conditions;
		}
		if ( '' === self::$active_surface ) {
			return $conditions;
		}
		$cfg = self::get_config();
		$force_ep_override = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );
		if ( ! $force_ep_override && 'yes' !== ( $cfg[ self::$active_surface ]['override_woodmart'] ?? 'yes' ) ) {
			return $conditions;
		}
		$map = array(
			'single_product' => array( 'single_product' ),
			'shop_archive'   => array( 'shop_archive' ),
			'cart'           => array( 'cart', 'empty_cart' ),
			'checkout'       => array( 'checkout_form', 'checkout_content', 'checkout', 'thank_you_page' ),
			'my_account'     => array( 'my_account', 'login_register', 'lost_password' ),
		);
		foreach ( $map[ self::$active_surface ] ?? array() as $k ) {
			unset( $conditions[ $k ] );
		}
		return $conditions;
	}

	/**
	 * Disable WoodMart custom layout builder when Veltron Commerce takeover is active & configured to win.
	 *
	 * @param mixed $val Original filter value.
	 * @return mixed
	 */
	public static function maybe_disable_woodmart_layout( $val ) {
		if ( self::$protecting_elementor ) {
			return false;
		}
		if ( '' === self::$active_surface ) {
			return $val;
		}
		$cfg               = self::get_config();
		$force_ep_override = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );
		if ( $force_ep_override || 'yes' === ( $cfg[ self::$active_surface ]['override_woodmart'] ?? 'yes' ) ) {
			return false;
		}
		return $val;
	}

	/**
	 * Clear WoodMart active layout ID (`woodmart_layout_id` & legacy hooks) when Veltron takeover is active.
	 *
	 * @param mixed  $layout_id Original layout ID.
	 * @param string $type      Optional layout type passed by WoodMart.
	 * @return mixed
	 */
	public static function maybe_clear_woodmart_layout_id( $layout_id, string $type = '' ) {
		unset( $type );
		if ( self::$protecting_elementor ) {
			return 0;
		}
		if ( '' === self::$active_surface ) {
			return $layout_id;
		}
		$cfg               = self::get_config();
		$force_ep_override = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );
		if ( $force_ep_override || 'yes' === ( $cfg[ self::$active_surface ]['override_woodmart'] ?? 'yes' ) ) {
			return 0;
		}
		return $layout_id;
	}

	/**
	 * Force full-width WoodMart container when Veltron Commerce takes over a page.
	 * Note: WoodMart `woodmart_get_page_layout()` expects `'without'` (not `'full-width'`).
	 */
	public static function maybe_fullwidth_woodmart_sidebar( string $cls ): string {
		if ( '' === self::$active_surface && ! self::$protecting_elementor ) {
			return $cls;
		}
		if ( 'woodmart_get_page_layout' === current_filter() ) {
			return 'without';
		}
		if ( 'woodmart_get_sidebar_class' === current_filter() ) {
			return 'col-lg-12 col-12 d-none';
		}
		if ( self::is_inline_content_takeover() || self::$protecting_elementor ) {
			return 'col-lg-12 col-md-12 col-12';
		}
		return 'col-lg-12 col-md-12 col-12 site-content';
	}

	/**
	 * Add consistent takeover body classes across every rendering mode & disable WoodMart Shop PJAX when AuraShop owns Archive.
	 *
	 * @param string[] $classes Existing body classes.
	 * @return string[]
	 */
	public static function filter_body_classes( array $classes ): array {
		if ( '' === self::$active_surface && ! self::$protecting_elementor ) {
			return $classes;
		}
		if ( '' !== self::$active_surface ) {
			$classes[] = 'wsp-takeover-active';
			$classes[] = 'wsp-takeover-' . sanitize_html_class( self::$active_surface );
		}

		// Strip WoodMart off-canvas / sticky sidebar opener body classes on taken-over views & Elementor previews
		// so theme CSS never spawns floating sidebar toggles or PJAX conflicts on Product, Shop, Cart, Checkout, or Account.
		$blocked_body = array(
			'wd-off-canvas-sidebar-desktop',
			'wd-off-canvas-sidebar-tablet',
			'wd-off-canvas-sidebar-mobile',
			'woodmart-off-canvas-sidebar',
			'offcanvas-sidebar-desktop',
			'offcanvas-sidebar-tablet',
			'offcanvas-sidebar-mobile',
			'wd-sidebar-hidden-desktop',
			'wd-sidebar-hidden-tablet',
			'wd-sidebar-hidden-mobile',
			'wd-sticky-sidebar-opener',
			'sticky-sidebar-opener',
		);
		if ( 'shop_archive' === self::$active_surface || self::$protecting_elementor ) {
			// Prevent WoodMart PJAX handler from hijacking AuraShop or Elementor preview DOM inside Shop/Archive.
			$blocked_body[] = 'woodmart-ajax-shop-on';
			$blocked_body[] = 'wd-ajax-shop-on';
		}
		$classes = array_values(
			array_filter(
				$classes,
				static function ( string $c ) use ( $blocked_body ): bool {
					return ! in_array( $c, $blocked_body, true );
				}
			)
		);
		return array_values( array_unique( $classes ) );
	}

	/**
	 * Force clean full-width WoodMart per-page metadata on taken-over WooCommerce pages & Elementor previews
	 * so saved theme sidebar/title metabox values cannot constrain Shop, Cart, Checkout, or My Account.
	 *
	 * @param mixed  $value     Existing short-circuit value.
	 * @param int    $object_id Post ID.
	 * @param string $meta_key  Meta key.
	 * @param bool   $single    Single meta flag.
	 * @return mixed
	 */
	public static function filter_woodmart_page_meta( $value, int $object_id, string $meta_key, bool $single ) {
		if ( self::$filtering_post_meta || ( '' === self::$active_surface && ! self::$protecting_elementor ) ) {
			return $value;
		}
		if ( ! in_array( $meta_key, array( '_woodmart_main_layout', '_woodmart_title_off', '_woodmart_sidebar_width', '_woodmart_custom_sidebar' ), true ) ) {
			return $value;
		}
		$target_id = (int) get_queried_object_id();
		if ( self::$protecting_elementor ) {
			$el_pid = self::get_elementor_preview_post_id();
			if ( $el_pid > 0 ) {
				$target_id = $el_pid;
			}
		}
		if ( $object_id <= 0 || $object_id !== $target_id ) {
			return $value;
		}
		if ( '_woodmart_main_layout' === $meta_key ) {
			return $single ? 'without' : array( 'without' );
		}
		if ( '_woodmart_title_off' === $meta_key ) {
			return $single ? 'on' : array( 'on' );
		}
		if ( '_woodmart_sidebar_width' === $meta_key ) {
			return $single ? '0' : array( '0' );
		}
		if ( '_woodmart_custom_sidebar' === $meta_key ) {
			return $single ? 'none' : array( 'none' );
		}
		return $value;
	}

	/**
	 * Mirror `filter_woocommerce_locate_template()` on `wc_get_template` (priority PHP_INT_MAX) so modules such as
	 * WoodMart `XTS\Modules\Checkout_Order_Table` or `Thank_You_Page` cannot override Veltron templates via `wc_get_template`.
	 *
	 * @param string               $template      Located template file path.
	 * @param string               $template_name Relative WooCommerce template name.
	 * @param array<string, mixed> $args          Template arguments.
	 * @param string               $template_path Template path prefix.
	 * @param string               $default_path  Default path fallback.
	 */
	public static function filter_wc_get_template( string $template, string $template_name, $args = array(), string $template_path = '', string $default_path = '' ): string {
		unset( $args, $default_path );
		return self::filter_woocommerce_locate_template( $template, $template_name, $template_path );
	}

	/**
	 * Bypass theme-specific WooCommerce template overrides (e.g. `woodmart/woocommerce/checkout/form-checkout.php`
	 * or `woodmart/woocommerce/cart/cart.php`) when Veltron Commerce controls Cart, Checkout, or My Account
	 * — preventing theme grid wrappers and custom markup from breaking Veltron's layout & step flow.
	 *
	 * Plugin overrides (payment gateways, shipping plugins, etc.) are preserved; only active theme overrides are reverted to WC Core.
	 *
	 * @param string $template      Located template file path.
	 * @param string $template_name Relative WooCommerce template name.
	 * @param string $template_path Template path prefix.
	 */
	public static function filter_woocommerce_locate_template( string $template, string $template_name, string $template_path ): string {
		unset( $template_path );
		if ( is_admin() ) {
			return $template;
		}
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) {
			return $template;
		}

		$wc_ajax           = isset( $_GET['wc-ajax'] ) ? sanitize_key( wp_unslash( (string) $_GET['wc-ajax'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_checkout_ajax  = in_array( $wc_ajax, array( 'update_order_review', 'checkout', 'apply_coupon', 'remove_coupon', 'update_shipping_method' ), true );
		$tm_cfg            = $is_checkout_ajax ? self::get_config() : array();
		$is_tm_co_ajax     = $is_checkout_ajax && 'off' !== ( $tm_cfg['checkout']['mode'] ?? 'off' );
		$is_co_enhanced    = class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && Checkout_Conversion::is_enabled() && ! Checkout_Conversion::is_user_elementor_checkout() && ( ( function_exists( 'is_checkout' ) && is_checkout() && ( ! function_exists( 'is_wc_endpoint_url' ) || ! is_wc_endpoint_url() ) ) || $is_checkout_ajax );
		$is_checkout_shell = class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && ( Checkout_Conversion::is_rendering_shell() || $is_co_enhanced );
		$is_active_surface = in_array( self::$active_surface, array( 'cart', 'checkout', 'my_account' ), true ) || $is_tm_co_ajax;
		$is_order_pay      = function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-pay' );
		if (
			'checkout/thankyou.php' === $template_name
			&& class_exists( __NAMESPACE__ . '\\Checkout_Conversion' )
			&& Checkout_Conversion::is_thankyou_page_enabled()
		) {
			$veltron_ty = str_replace( '\\', '/', WSP_PLUGIN_DIR . 'templates/checkout/thankyou.php' );
			if ( file_exists( $veltron_ty ) ) {
				return $veltron_ty;
			}
		}
		if (
			'myaccount/form-login.php' === $template_name
			&& class_exists( __NAMESPACE__ . '\\Auth_Studio' )
			&& Auth_Studio::should_takeover_wc_login()
		) {
			$veltron_login = str_replace( '\\', '/', WSP_PLUGIN_DIR . 'templates/myaccount/form-login.php' );
			if ( file_exists( $veltron_login ) ) {
				return $veltron_login;
			}
		}
		if (
			'checkout/form-pay.php' === $template_name
			&& class_exists( __NAMESPACE__ . '\\Checkout_Conversion' )
			&& Checkout_Conversion::is_enabled()
		) {
			$veltron_pay = str_replace( '\\', '/', WSP_PLUGIN_DIR . 'templates/checkout/form-pay.php' );
			if ( file_exists( $veltron_pay ) ) {
				return $veltron_pay;
			}
		}
		if ( ! $is_active_surface && ! $is_checkout_shell && ! ( $is_order_pay && class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && Checkout_Conversion::is_enabled() ) ) {
			return $template;
		}

		// Preserve order-received and add-payment-method endpoints unless explicitly styled; allow order-pay cleanup.
		if ( 'checkout' === self::$active_surface && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() && ! $is_checkout_shell && ! $is_order_pay ) {
			return $template;
		}

		$structural = array(
			'checkout/form-checkout.php',
			'checkout/form-pay.php',
			'checkout/review-order.php',
			'checkout/thankyou.php',
			'checkout/payment.php',
			'checkout/payment-method.php',
			'checkout/form-billing.php',
			'checkout/form-shipping.php',
			'checkout/form-coupon.php',
			'checkout/form-login.php',
			'cart/cart.php',
			'cart/cart-empty.php',
			'cart/cart-totals.php',
			'myaccount/my-account.php',
			'myaccount/form-login.php',
			'myaccount/navigation.php',
		);
		if ( ! in_array( $template_name, $structural, true ) ) {
			return $template;
		}

		// Use Veltron's clean Zero-FOUC CheckoutWC templates whenever Checkout Studio controls the page.
		if ( $is_checkout_shell && in_array( $template_name, array( 'checkout/form-checkout.php', 'checkout/review-order.php' ), true ) ) {
			$co_cfg  = Checkout_Conversion::get_config();
			$co_mode = Checkout_Conversion::normalize_layout_mode( (string) ( $co_cfg['layout_mode'] ?? 'step_2_express' ) );
			if ( 'standard' !== $co_mode ) {
				$veltron_tpl = str_replace( '\\', '/', WSP_PLUGIN_DIR . 'templates/' . $template_name );
				if ( file_exists( $veltron_tpl ) ) {
					return $veltron_tpl;
				}
			}
		}

		$norm        = str_replace( '\\', '/', $template );
		$theme_dir   = str_replace( '\\', '/', (string) get_template_directory() );
		$child_dir   = str_replace( '\\', '/', (string) get_stylesheet_directory() );
		$from_theme  = ( '' !== $theme_dir && false !== strpos( $norm, $theme_dir ) )
			|| ( '' !== $child_dir && false !== strpos( $norm, $child_dir ) )
			|| false !== strpos( $norm, '/themes/' );

		if ( ! $from_theme ) {
			return $template;
		}

		if ( function_exists( 'WC' ) && WC() ) {
			$core_file = str_replace( '\\', '/', WC()->plugin_path() . '/templates/' . ltrim( $template_name, '/' ) );
			if ( file_exists( $core_file ) ) {
				return $core_file;
			}
		}

		return $template;
	}

	/**
	 * Hide WoodMart duplicate page title banner on taken-over Checkout/Cart if requested.
	 *
	 * @param mixed $show Original flag.
	 * @return mixed
	 */
	public static function maybe_hide_woodmart_checkout_title( $show ) {
		if ( self::$protecting_elementor ) {
			return false;
		}
		if ( in_array( self::$active_surface, array( 'checkout', 'cart', 'single_product' ), true ) ) {
			return false;
		}
		return $show;
	}

	/**
	 * Check whether the active surface is taken over specifically by a custom Elementor template.
	 */
	public static function is_custom_elementor_surface( string $surface ): bool {
		if ( self::$active_surface !== $surface ) {
			return false;
		}
		$cfg = self::get_config();
		return 'elementor_template' === ( $cfg[ $surface ]['mode'] ?? '' );
	}

	/**
	 * Inspect published WoodMart Builder Layout posts (`woodmart_layout`) mapped by storefront surface.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	public static function get_active_woodmart_layouts(): array {
		if ( null !== self::$woodmart_layouts_cache ) {
			return self::$woodmart_layouts_cache;
		}
		$out = array();
		if ( ! post_type_exists( 'woodmart_layout' ) ) {
			self::$woodmart_layouts_cache = $out;
			return $out;
		}
		self::$allowing_layout_lookup = true;
		$posts = get_posts(
			array(
				'post_type'      => 'woodmart_layout',
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'no_found_rows'  => true,
			)
		);
		self::$allowing_layout_lookup = false;
		$type_map = array(
			'single_product'   => 'single_product',
			'shop_archive'     => 'shop_archive',
			'cart'             => 'cart',
			'empty_cart'       => 'cart',
			'checkout_form'    => 'checkout',
			'checkout_content' => 'checkout',
			'checkout'         => 'checkout',
			'thank_you_page'   => 'checkout',
			'my_account'       => 'my_account',
			'login_register'   => 'my_account',
			'lost_password'    => 'my_account',
		);
		foreach ( (array) $posts as $p ) {
			if ( ! $p instanceof \WP_Post ) {
				continue;
			}
			$ltype   = sanitize_key( (string) get_post_meta( $p->ID, 'wd_layout_type', true ) );
			$surface = $type_map[ $ltype ] ?? '';
			if ( '' === $surface ) {
				continue;
			}
			$out[ $surface ][] = array(
				'id'    => (int) $p->ID,
				'title' => (string) $p->post_title,
				'type'  => $ltype,
			);
		}
		self::$woodmart_layouts_cache = $out;
		return $out;
	}

	/**
	 * Check whether WoodMart currently has at least one published layout active for a given surface.
	 */
	public static function has_active_woodmart_layout( string $surface = '' ): bool {
		$all = self::get_active_woodmart_layouts();
		if ( '' === $surface ) {
			return ! empty( $all );
		}
		return ! empty( $all[ $surface ] );
	}

	/**
	 * Suppress theme WooCommerce shop/product sidebar widgets during full takeover.
	 */
	public static function maybe_suppress_shop_sidebar( bool $is_active, $index ): bool {
		if ( '' === self::$active_surface && ! self::$protecting_elementor ) {
			return $is_active;
		}
		$idx = strtolower( (string) $index );
		if ( false !== strpos( $idx, 'shop' ) || false !== strpos( $idx, 'product' ) || false !== strpos( $idx, 'sidebar' ) ) {
			return false;
		}
		return $is_active;
	}

	/**
	 * Print clean full-width container protection CSS inside <head> once for inline & classic takeover surfaces.
	 */
	public static function print_takeover_layout_css_once(): void {
		if ( self::$layout_css_printed || '' === self::$active_surface ) {
			return;
		}
		self::$layout_css_printed = true;
		?>
		<style id="wsp-takeover-inline-layout-css">
			.wsp-takeover-active .main-page-wrapper .site-content,
			.wsp-takeover-active .content-layout-wrapper > .site-content,
			.wsp-takeover-active .wd-content-area,
			.wsp-takeover-active #primary.content-area,
			.wsp-takeover-active .ast-container > #primary,
			.wsp-takeover-active .site-container > #primary,
			.wsp-takeover-active .col-full > #primary,
			.wsp-takeover-active #content-wrap > #primary,
			.wsp-takeover-active .grid-container > #primary,
			.wsp-takeover-active .wp-site-blocks > main,
			.wsp-takeover-active .site-main > .entry-content { width: 100% !important; max-width: 100% !important; flex: 0 0 100% !important; float: none !important; margin-left: 0 !important; margin-right: 0 !important; }
			.wsp-takeover-active .content-layout-wrapper > .sidebar-container,
			.wsp-takeover-active .main-page-wrapper .sidebar-container,
			.wsp-takeover-active #secondary.widget-area,
			.wsp-takeover-active .widget-area.sidebar,
			.wsp-takeover-active aside.sidebar,
			body.wsp-takeover-active .wd-sidebar-opener:not(.wd-in-header),
			body.wsp-takeover-active .wd-sticky-sidebar-opener,
			body.wsp-takeover-active .woodmart-sticky-sidebar-opener,
			body.wsp-takeover-active .wd-show-sidebar-btn,
			body.wsp-takeover-active .woodmart-show-sidebar-btn,
			body.wsp-takeover-active .wd-btn-show-sidebar,
			body.wsp-takeover-active .wd-toolbar-item.wd-sidebar-opener,
			body.wsp-takeover-active .wd-toolbar-item.wd-show-sidebar-btn { display: none !important; visibility: hidden !important; pointer-events: none !important; }
			body.wsp-takeover-active .whb-header .wd-sidebar-opener { display: inline-flex !important; visibility: visible !important; pointer-events: auto !important; }
			.wsp-takeover-active .wsp-takeover-container { display: block; width: 100% !important; max-width: 100% !important; box-sizing: border-box; }
			.wsp-takeover-active .entry-content { width: 100% !important; max-width: 100% !important; }
			.wsp-takeover-notices { max-width: 1280px; margin: 16px auto 0; padding: 0 20px; }
			.wsp-takeover-notices:empty { display: none !important; }
		</style>
		<?php
	}

	/**
	 * Enqueue Elementor post CSS + Veltron Commerce assets early for taken-over pages.
	 */
	public static function enqueue_takeover_assets(): void {
		if ( '' === self::$active_surface ) {
			// Still pre-register Luxury Cart assets on empty Cart fallback when WoodMart Cart layout is off.
			if ( function_exists( 'is_cart' ) && is_cart() && ! self::has_active_woodmart_layout( 'cart' ) && class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) && Luxury_Cart::is_enabled() ) {
				Luxury_Cart::register_assets();
				wp_enqueue_style( 'likadeo-cart' );
				wp_enqueue_script( 'likadeo-cart' );
				add_action( 'wp_head', array( Luxury_Cart::class, 'print_head_css_once' ), 98 );
			}
			return;
		}

		$cfg          = self::get_config();
		$s_cfg        = $cfg[ self::$active_surface ] ?? array();
		$is_ep_studio = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );

		add_action( 'wp_head', array( __CLASS__, 'print_takeover_layout_css_once' ), 97 );

		if ( $is_ep_studio && class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			if ( ! wp_style_is( 'wsp-frontend', 'enqueued' ) ) {
				wp_enqueue_style( 'wsp-frontend' );
			}
			add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
			return;
		}

		if ( 'elementor_template' === ( $s_cfg['mode'] ?? '' ) && self::$active_template_id > 0 && did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) ) {
			$el = \Elementor\Plugin::instance();
			if ( isset( $el->frontend ) ) {
				$el->frontend->enqueue_styles();
				$el->frontend->enqueue_scripts();
			}
			if ( class_exists( '\Elementor\Core\Files\CSS\Post' ) ) {
				$css_file = \Elementor\Core\Files\CSS\Post::create( self::$active_template_id );
				if ( $css_file && method_exists( $css_file, 'enqueue' ) ) {
					$css_file->enqueue();
				}
			}
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
				Plugin::enqueue_widget_assets();
				add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
			}
			if ( 'cart' === self::$active_surface && class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ) {
				Luxury_Cart::register_assets();
				wp_enqueue_style( 'likadeo-cart' );
				wp_enqueue_script( 'likadeo-cart' );
				add_action( 'wp_head', array( Luxury_Cart::class, 'print_head_css_once' ), 98 );
			} elseif ( 'shop_archive' === self::$active_surface ) {
				if ( class_exists( '\\WSP_Elementor_Product\\Suites\\AuraShop_Module' ) ) {
					\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->enqueue_frontend_assets();
				} else {
					if ( wp_style_is( 'aurashop-frontend', 'registered' ) ) {
						wp_enqueue_style( 'aurashop-frontend' );
					}
					if ( wp_script_is( 'aurashop-frontend', 'registered' ) ) {
						wp_enqueue_script( 'aurashop-frontend' );
					}
				}
			}
		}

		if ( 'builtin_suite' === ( $s_cfg['mode'] ?? '' ) ) {
			if ( 'cart' === self::$active_surface && class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ) {
				Luxury_Cart::register_assets();
				wp_enqueue_style( 'likadeo-cart' );
				wp_enqueue_script( 'likadeo-cart' );
				add_action( 'wp_head', array( Luxury_Cart::class, 'print_head_css_once' ), 98 );
				if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
					Plugin::enqueue_widget_assets();
					add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
				}
			} elseif ( 'checkout' === self::$active_surface && class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
				Plugin::enqueue_widget_assets();
				if ( ! wp_style_is( 'wsp-frontend', 'enqueued' ) ) {
					wp_enqueue_style( 'wsp-frontend' );
				}
				// Print minified CSS cleanly inside <head> via wp_head (never echo inside wp_enqueue_scripts).
				add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
			} elseif ( 'my_account' === self::$active_surface && class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
				Plugin::enqueue_widget_assets();
				add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
			} elseif ( 'shop_archive' === self::$active_surface ) {
				if ( class_exists( '\\WSP_Elementor_Product\\Suites\\AuraShop_Module' ) ) {
					\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->enqueue_frontend_assets();
				} else {
					if ( wp_style_is( 'aurashop-frontend', 'registered' ) ) {
						wp_enqueue_style( 'aurashop-frontend' );
					}
					if ( wp_script_is( 'aurashop-frontend', 'registered' ) ) {
						wp_enqueue_script( 'aurashop-frontend' );
					}
				}
			}
		}
	}

	/**
	 * Short-circuit legacy page content (WooCommerce Gutenberg Blocks, `[woocommerce_checkout]`, `[veltron_checkout]`,
	 * or old page builder markup) BEFORE `do_blocks` / `do_shortcode` / Elementor run on `the_content`, whenever
	 * Veltron is replacing an inline surface from Built-in Suite or a separate `elementor_library` template.
	 *
	 * When the merchant intentionally edits the active WooCommerce page itself (`active_template_id === $q_id`)
	 * in Elementor, let Elementor render that page once cleanly so `Checkout_Conversion::$shell_rendered` never collides.
	 */
	public static function pre_inline_surface_content( string $content ): string {
		if ( self::$protecting_elementor || ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) ) {
			return $content;
		}
		if ( is_admin() || ! is_main_query() || ! in_the_loop() ) {
			return $content;
		}
		if ( doing_action( 'get_header' ) || doing_action( 'get_footer' ) || doing_action( 'woodmart_before_wp_footer' ) ) {
			return $content;
		}
		$cur_id = (int) get_the_ID();
		$q_id   = (int) get_queried_object_id();
		if ( $cur_id > 0 && $q_id > 0 && $cur_id !== $q_id ) {
			return $content;
		}
		if ( ! self::is_inline_content_takeover() ) {
			return $content;
		}
		$is_ep_studio = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );
		if ( 'checkout' === self::$active_surface && ! $is_ep_studio && ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ) ) {
			return $content;
		}
		if ( 'cart' === self::$active_surface && ( ! function_exists( 'is_cart' ) || ! is_cart() ) ) {
			return $content;
		}
		if ( 'my_account' === self::$active_surface && ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) ) {
			return $content;
		}

		$cfg   = self::get_config();
		$s_cfg = $cfg[ self::$active_surface ] ?? array();
		$mode  = (string) ( $s_cfg['mode'] ?? 'off' );

		// Logged-out My Account guest shell uses clean WooCommerce login unless forced to custom template.
		$guest_wc_login = ( 'my_account' === self::$active_surface && ! is_user_logged_in() && ( 'builtin_suite' === $mode || 'wc_login' === ( $s_cfg['logged_out_mode'] ?? 'wc_login' ) ) );

		// If the merchant is using Elementor directly on this exact WooCommerce page, let Elementor run once naturally
		// — EXCEPT on order-received / order-pay where duplicate or Elementor checkout widgets would clash with Studio templates.
		if (
			! $is_ep_studio &&
			! $guest_wc_login &&
			'elementor_template' === $mode &&
			self::$active_template_id > 0 &&
			self::$active_template_id === $q_id &&
			did_action( 'elementor/loaded' ) &&
			'builder' === get_post_meta( $q_id, '_elementor_edit_mode', true )
		) {
			return $content;
		}

		// Suspend Elementor's `apply_builder_in_content` on `the_content` while our inline placeholder is in flight,
		// otherwise Elementor ignores `<!--WSP_TAKEOVER_INLINE_SLOT-->` and renders the page's stale `_elementor_data`.
		if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::instance()->frontend ) ) {
			$el_fe = \Elementor\Plugin::instance()->frontend;
			$prio  = has_filter( 'the_content', array( $el_fe, 'apply_builder_in_content' ) );
			if ( false !== $prio ) {
				remove_filter( 'the_content', array( $el_fe, 'apply_builder_in_content' ), (int) $prio );
				self::$suspended_el_content_prio = (int) $prio;
			}
		}

		return '<!--WSP_TAKEOVER_INLINE_SLOT-->';
	}

	/**
	 * Replace page body content cleanly inside the theme's native `page.php` loop for Cart, Checkout & My Account
	 * while leaving headers, footers, menus & containers 100% intact (plus safe empty-Cart recovery when WoodMart
	 * Cart layout was disabled on an empty WC Cart page).
	 *
	 * @param string $content Page post content.
	 */
	public static function maybe_replace_inline_surface_content( string $content ): string {
		if ( self::$protecting_elementor || ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) ) {
			return $content;
		}
		$cur_id = (int) get_the_ID();
		$q_id   = (int) get_queried_object_id();

		// Always restore suspended Elementor `apply_builder_in_content` once our main-query `the_content` pass completes.
		if ( null !== self::$suspended_el_content_prio && is_main_query() && in_the_loop() && ( $cur_id <= 0 || $q_id <= 0 || $cur_id === $q_id ) ) {
			if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::instance()->frontend ) ) {
				add_filter( 'the_content', array( \Elementor\Plugin::instance()->frontend, 'apply_builder_in_content' ), self::$suspended_el_content_prio );
			}
			self::$suspended_el_content_prio = null;
		}

		if ( is_admin() || ! is_main_query() || ! in_the_loop() ) {
			return $content;
		}
		if ( doing_action( 'get_header' ) || doing_action( 'get_footer' ) || doing_action( 'woodmart_before_wp_footer' ) ) {
			return $content;
		}
		if ( $cur_id > 0 && $q_id > 0 && $cur_id !== $q_id ) {
			// Skip secondary blocks, headers, footers & popups that run their own `the_content` filter.
			return $content;
		}

		// Empty-Cart safety fallback: if Cart Takeover is OFF and theme Cart layout was disabled leaving
		// a completely blank WooCommerce Cart page (never inside Elementor Editor), render Veltron Smart Cart.
		if ( '' === self::$active_surface ) {
			if (
				! self::$protecting_elementor
				&& ( ! class_exists( __NAMESPACE__ . '\\Plugin' ) || ! Plugin::is_elementor_editor() )
				&& function_exists( 'is_cart' )
				&& is_cart()
				&& ! self::has_active_woodmart_layout( 'cart' )
				&& '' === trim( wp_strip_all_tags( strip_shortcodes( $content ) ) )
				&& false === strpos( $content, '[' )
				&& false === strpos( $content, 'woocommerce/cart' )
			) {
				if ( class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) && Luxury_Cart::is_enabled() ) {
					static $fallback_cart_done = false;
					if ( ! $fallback_cart_done ) {
						$fallback_cart_done = true;
						$cfg = self::get_config();
						ob_start();
						self::render_builtin_cart( $cfg['cart'] ?? array() );
						return (string) ob_get_clean();
					}
				}
			}
			return $content;
		}

		if ( ! self::is_inline_content_takeover() ) {
			return $content;
		}

		$is_ep_studio = ( 'checkout' === self::$active_surface && self::is_active_checkout_endpoint_studio() );
		if ( 'checkout' === self::$active_surface && ! $is_ep_studio && ( ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ) ) {
			return $content;
		}
		if ( 'cart' === self::$active_surface && ( ! function_exists( 'is_cart' ) || ! is_cart() ) ) {
			return $content;
		}
		if ( 'my_account' === self::$active_surface && ( ! function_exists( 'is_account_page' ) || ! is_account_page() ) ) {
			return $content;
		}

		static $replaced = false;
		if ( $replaced ) {
			return $content;
		}
		$replaced = true;

		// Case 1: Placeholder token set by `pre_inline_surface_content` (or active endpoint studio) -> render cleanly once.
		if ( false !== strpos( $content, '<!--WSP_TAKEOVER_INLINE_SLOT-->' ) || $is_ep_studio ) {
			ob_start();
			self::render_active_surface();
			return (string) ob_get_clean();
		}

		// Case 2: Active page itself was edited in Elementor (`active_template_id === $q_id`) and Elementor already rendered it.
		if ( '' === trim( wp_strip_all_tags( $content ) ) && false === strpos( $content, 'wsp-' ) && false === strpos( $content, 'likadeo-' ) ) {
			ob_start();
			self::render_active_surface();
			return (string) ob_get_clean();
		}

		ob_start();
		self::print_clean_notices();
		$notices_html = (string) ob_get_clean();

		return $notices_html . '<div class="wsp-takeover-container wsp-takeover-el wsp-takeover-' . esc_attr( self::$active_surface ) . '">' . $content . '</div>';
	}

	/**
	 * Take over `template_include` at priority PHP_INT_MAX when an active takeover applies.
	 */
	public static function maybe_override_template( string $template ): string {
		if ( ! self::$protecting_elementor && ( ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) || is_singular( 'elementor_library' ) ) ) {
			self::protect_elementor_editor_preview();
		}
		if ( self::$protecting_elementor ) {
			$preview_id = self::get_elementor_preview_post_id();
			$ptype      = $preview_id > 0 ? (string) get_post_type( $preview_id ) : '';
			$el_edit_on = $preview_id > 0 && 'builder' === (string) get_post_meta( $preview_id, '_elementor_edit_mode', true );
			if ( in_array( $ptype, array( 'page', 'elementor_library' ), true ) || ( 'product' === $ptype && $el_edit_on ) ) {
				$wp_tpl      = (string) get_post_meta( $preview_id, '_wp_page_template', true );
				$norm        = str_replace( '\\', '/', $template );
				$wc_page_ids = self::get_all_wc_page_ids_multilingual();
				$is_wc_page  = in_array( $preview_id, $wc_page_ids, true )
					|| '' !== (string) get_post_meta( $preview_id, '_wsp_built_surface', true )
					|| ( function_exists( 'is_cart' ) && is_cart() )
					|| ( function_exists( 'is_checkout' ) && is_checkout() )
					|| ( function_exists( 'is_account_page' ) && is_account_page() )
					|| ( function_exists( 'is_shop' ) && is_shop() );
				$is_block    = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

				if ( 'elementor_canvas' === $wp_tpl ) {
					if ( defined( 'ELEMENTOR_PATH' ) ) {
						$canvas = ELEMENTOR_PATH . 'modules/page-templates/templates/canvas.php';
						if ( file_exists( $canvas ) ) {
							return $canvas;
						}
					}
					$shell = WSP_PLUGIN_DIR . 'templates/elementor-editor-shell.php';
					if ( file_exists( $shell ) ) {
						return $shell;
					}
				}

				$tpl_lacks_content = false;
				if ( '' !== $template && file_exists( $template ) && is_readable( $template ) ) {
					$head_src = (string) file_get_contents( $template, false, null, 0, 16000 );
					if (
						false === strpos( $head_src, 'the_content' )
						&& false === strpos( $head_src, 'print_content' )
						&& false === strpos( $head_src, 'post-content' )
					) {
						$tpl_lacks_content = true;
					}
				}

				if (
					$is_wc_page
					|| $is_block
					|| $tpl_lacks_content
					|| 'elementor_library' === $ptype
					|| 'elementor_header_footer' === $wp_tpl
					|| false !== strpos( $norm, '/inc/modules/layouts' )
					|| false !== strpos( $norm, '/woocommerce/templates/' )
					|| false !== strpos( $norm, '/woocommerce/' )
					|| false !== strpos( $norm, 'archive-product.php' )
					|| false !== strpos( $norm, 'single-product.php' )
					|| false !== strpos( $norm, 'woocommerce.php' )
					|| false !== strpos( $norm, 'woodmart_layout' )
				) {
					$shell = WSP_PLUGIN_DIR . 'templates/elementor-editor-shell.php';
					if ( file_exists( $shell ) ) {
						return $shell;
					}
					if ( defined( 'ELEMENTOR_PATH' ) ) {
						$hf = ELEMENTOR_PATH . 'modules/page-templates/templates/header-footer.php';
						if ( file_exists( $hf ) ) {
							return $hf;
						}
					}
					$native = locate_template( array( 'page.php', 'singular.php', 'index.php' ) );
					if ( '' !== $native ) {
						return $native;
					}
				}
			}
			return $template;
		}

		if ( '' === self::$active_surface ) {
			return $template;
		}

		// Inline page-based mode keeps the theme's native `page.php` header & footer intact — and blocks
		// any stray theme custom layout or Elementor page-template file from hijacking `page.php`.
		if ( self::is_inline_content_takeover() ) {
			$norm = str_replace( '\\', '/', $template );
			if (
				false !== strpos( $norm, '/inc/modules/layouts' ) ||
				false !== strpos( $norm, 'elementor/modules/page-templates' ) ||
				false !== strpos( $norm, 'elementor-pro/' ) ||
				false !== strpos( $norm, '/woocommerce/templates/' ) ||
				false !== strpos( $norm, 'woodmart_layout' )
			) {
				$native = locate_template( array( 'page.php', 'singular.php', 'index.php' ) );
				if ( '' !== $native ) {
					return $native;
				}
				$runner = WSP_PLUGIN_DIR . 'templates/takeover-canvas.php';
				if ( file_exists( $runner ) ) {
					return $runner;
				}
			}
			return $template;
		}

		// Discard any accidental HTML echoed inside competing `template_include` filter callbacks.
		if ( self::$guard_ob_level > 0 ) {
			while ( ob_get_level() >= self::$guard_ob_level ) {
				ob_end_clean();
			}
			self::$guard_ob_level = 0;
		}

		// Ensure competing hooks stayed stripped right before loading our runner.
		self::strip_competing_template_hooks();

		$runner = WSP_PLUGIN_DIR . 'templates/takeover-canvas.php';
		if ( file_exists( $runner ) ) {
			return $runner;
		}
		return $template;
	}

	/**
	 * Print filtered WooCommerce notices safely (excluding geo/shipping-zone debug notices when suppressed).
	 */
	private static function print_clean_notices(): void {
		if ( ! function_exists( 'wc_print_notices' ) ) {
			return;
		}
		$gp = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::get_global_product_defaults() : array();
		if ( 'yes' === ( $gp['hide_geolocation_notices'] ?? 'yes' ) ) {
			Woodmart_Compat::suppress_single_product_geo_notices();
			Woodmart_Compat::purge_stored_geo_debug_notices();
		}
		ob_start();
		wc_print_notices();
		$html = trim( (string) ob_get_clean() );
		if ( '' !== $html ) {
			echo '<div class="wsp-takeover-notices">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Render the taken-over surface content inside `templates/takeover-canvas.php`.
	 */
	public static function render_active_surface(): void {
		$surface = self::$active_surface;
		if ( '' === $surface ) {
			return;
		}

		if ( 'checkout' === $surface && self::is_active_checkout_endpoint_studio() ) {
			self::render_checkout_endpoint_studio();
			return;
		}

		$cfg   = self::get_config();
		$s_cfg = $cfg[ $surface ] ?? array();
		$mode  = (string) ( $s_cfg['mode'] ?? 'off' );

		// Special case: Logged-out My Account always stays usable with WooCommerce login/lost-password UI!
		if ( 'my_account' === $surface && ! is_user_logged_in() ) {
			$logged_out_mode = (string) ( $s_cfg['logged_out_mode'] ?? 'wc_login' );
			if ( 'builtin_suite' === $mode || 'wc_login' === $logged_out_mode ) {
				self::render_my_account_guest_shell();
				return;
			}
		}

		// Case A: Custom Elementor Template connected by merchant.
		if ( 'elementor_template' === $mode && self::$active_template_id > 0 ) {
			if ( 'single_product' === $surface ) {
				self::prepare_single_product_context();
			} elseif ( in_array( $surface, array( 'cart', 'checkout', 'my_account', 'shop_archive' ), true ) ) {
				self::print_clean_notices();
			}

			echo '<div class="wsp-takeover-container wsp-takeover-el wsp-takeover-' . esc_attr( $surface ) . '">';
			if ( did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) ) {
				echo \Elementor\Plugin::instance()->frontend->get_builder_content_for_display( self::$active_template_id, true ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				echo apply_filters( 'the_content', (string) get_post_field( 'post_content', self::$active_template_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div>';
			return;
		}

		// Case B: Veltron Commerce Built-in Smart Suite Layouts.
		if ( 'single_product' === $surface ) {
			self::render_builtin_single_product( $s_cfg );
		} elseif ( 'shop_archive' === $surface ) {
			self::render_builtin_shop_archive( $s_cfg );
		} elseif ( 'cart' === $surface ) {
			self::render_builtin_cart( $s_cfg );
		} elseif ( 'checkout' === $surface ) {
			self::render_builtin_checkout( $s_cfg );
		} elseif ( 'my_account' === $surface ) {
			self::render_builtin_my_account( $s_cfg );
		}
	}

	/**
	 * Ensure WooCommerce $product global & structured schema are initialized for Elementor Single Product templates.
	 */
	private static function prepare_single_product_context(): void {
		global $post, $product;
		$pid = get_queried_object_id();
		if ( $pid > 0 && ( ! ( $product instanceof \WC_Product ) || $product->get_id() !== $pid ) ) {
			$post    = get_post( $pid ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
			$product = wc_get_product( $pid );
			if ( function_exists( 'wc_setup_product_data' ) && $post instanceof \WP_Post ) {
				wc_setup_product_data( $post );
			}
		}
		self::print_clean_notices();
		if ( function_exists( 'WC' ) && WC()->structured_data && method_exists( WC()->structured_data, 'generate_product_data' ) ) {
			WC()->structured_data->generate_product_data();
		}
	}

	/**
	 * Render built-in Single Product Full Studio layout cleanly without requiring Elementor.
	 *
	 * @param array<string, mixed> $s_cfg Surface settings.
	 */
	private static function render_builtin_single_product( array $s_cfg ): void {
		self::prepare_single_product_context();
		global $product;
		if ( ! ( $product instanceof \WC_Product ) ) {
			$product = wc_get_product( get_queried_object_id() );
		}
		if ( ! ( $product instanceof \WC_Product ) ) {
			return;
		}

		Plugin::print_inline_css_once();
		Plugin::enqueue_widget_assets();

		$preset    = sanitize_key( (string) ( $s_cfg['builtin_preset'] ?? 'bento' ) );
		$widget_id = 'wsp-auto-product-' . $product->get_id();
		$is_editor = false;
		$settings  = array(
			'design_preset'                   => $preset,
			'gallery_position'                => 'start',
			'thumbs_position'                 => 'bottom',
			'gallery_aspect_ratio'            => '1-1',
			'swatch_layout'                   => 'stacked',
			'prev_next_style'                 => 'compact_hover',
			'related_card_ratio'              => '1-1',
			'blend_white_bg'                  => 'yes',
			'sticky_gallery'                  => 'yes',
			'enable_zoom'                     => 'yes',
			'enable_lightbox'                 => 'yes',
			'swatch_active_checkmark'         => 'yes',
			'mark_out_of_stock_swatches'      => 'yes',
			'enable_ajax_atc'                 => 'yes',
			'open_side_cart_on_atc'           => 'yes',
			'enable_variation_gallery_swap'   => 'yes',
			'instant_attribute_image_preview' => 'yes',
			'enhance_fallback_selects'        => 'yes',
			'hide_geolocation_notices'        => 'yes',
			'show_breadcrumbs'                => 'yes',
			'show_prev_next'                  => 'yes',
			'show_brand'                      => 'yes',
			'show_rating'                     => 'yes',
			'show_stock_badge'                => 'yes',
			'show_short_desc'                 => 'yes',
			'show_highlights'                 => 'yes',
			'show_meta'                       => 'yes',
			'show_free_shipping_bar'          => 'yes',
			'show_shipping_bar'               => 'yes',
			'show_coupon_promo'               => 'yes',
			'show_loyalty_earn_badge'         => 'yes',
			'show_gift_wrap'                  => 'yes',
			'show_buy_now'                    => 'yes',
			'show_size_guide'                 => 'yes',
			'show_wishlist'                   => 'yes',
			'show_share'                      => 'yes',
			'show_trust_badges'               => 'yes',
			'trust_badges'                    => array(
				array(
					'icon_type' => 'shield',
					'title'     => __( 'Authenticity Guaranteed', 'wsp-elementor-product' ),
					'subtitle'  => __( '100% Genuine & Verified', 'wsp-elementor-product' ),
				),
				array(
					'icon_type' => 'truck',
					'title'     => __( 'Express Dispatch', 'wsp-elementor-product' ),
					'subtitle'  => __( 'Fast Insured Delivery', 'wsp-elementor-product' ),
				),
				array(
					'icon_type' => 'refresh',
					'title'     => __( 'Easy Returns', 'wsp-elementor-product' ),
					'subtitle'  => __( 'Hassle-Free Guarantee', 'wsp-elementor-product' ),
				),
				array(
					'icon_type' => 'card',
					'title'     => __( 'Secure Checkout', 'wsp-elementor-product' ),
					'subtitle'  => __( 'Encrypted SSL Payment', 'wsp-elementor-product' ),
				),
			),
			'show_tabs'                       => 'yes',
			'show_related'                    => 'yes',
			'show_upsells'                    => 'yes',
			'show_customer_media_gallery'     => 'yes',
			'show_sticky_atc'                 => 'yes',
			'show_video_button'               => 'yes',
			'auto_select_first_variation'     => 'yes',
		);

		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$settings = Admin_Hub::apply_global_product_settings( $settings );
		}

		$tpl = WSP_PLUGIN_DIR . 'templates/single-product/full-product.php';
		if ( file_exists( $tpl ) ) {
			echo '<div class="wsp-takeover-container wsp-takeover-single-product">';
			include $tpl;
			echo '</div>';
		}
	}

	/**
	 * Render built-in Shop & Category Archive layout using AuraShop Smart Filter + Smart Archive Grid.
	 *
	 * @param array<string, mixed> $s_cfg Surface settings.
	 */
	private static function render_builtin_shop_archive( array $s_cfg ): void {
		$has_aurashop = class_exists( '\AuraShop_Query_Engine', false ) && class_exists( '\AuraShop_Card_Renderer', false );
		$cols         = max( 2, min( 6, absint( $s_cfg['builtin_cols'] ?? 4 ) ) );
		$card_design  = sanitize_key( (string) ( $s_cfg['builtin_card'] ?? 'likadeo_minimal' ) );
		$show_sidebar = 'yes' === ( $s_cfg['builtin_sidebar'] ?? 'yes' );

		echo '<div class="wsp-takeover-container wsp-takeover-shop-archive">';

		// Shop / Category Banner Header.
		$archive_title = woocommerce_page_title( false );
		echo '<header class="wsp-shop-hero-header">';
		if ( function_exists( 'woocommerce_breadcrumb' ) ) {
			woocommerce_breadcrumb();
		}
		if ( '' !== (string) $archive_title ) {
			echo '<h1 class="wsp-shop-hero-title">' . esc_html( $archive_title ) . '</h1>';
		}
		ob_start();
		do_action( 'woocommerce_archive_description' );
		$desc = trim( (string) ob_get_clean() );
		if ( '' !== $desc ) {
			echo '<div class="wsp-shop-hero-desc">' . $desc . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</header>';

		self::print_clean_notices();

		if ( $has_aurashop && did_action( 'elementor/loaded' ) && class_exists( '\Elementor\Plugin' ) ) {
			$el_mgr        = \Elementor\Plugin::instance();
			$filter_type   = $show_sidebar ? $el_mgr->widgets_manager->get_widget_types( 'aurashop_smart_filter' ) : null;
			$archive_type  = $el_mgr->widgets_manager->get_widget_types( 'aurashop_product_archive' );
			$has_sidebar   = $show_sidebar && ! empty( $filter_type );

			echo '<div class="wsp-shop-takeover-grid ' . ( $has_sidebar ? 'has-sidebar' : 'no-sidebar' ) . '">';
			if ( $has_sidebar ) {
				echo '<aside class="wsp-shop-takeover-sidebar">';
				try {
					$el_filter = $el_mgr->elements_manager->create_element_instance(
						array(
							'elType'     => 'widget',
							'widgetType' => 'aurashop_smart_filter',
							'id'         => 'wsp-auto-filter',
							'settings'   => array(),
						)
					);
					if ( $el_filter && method_exists( $el_filter, 'print_element' ) ) {
						$el_filter->print_element();
					}
				} catch ( \Throwable $e ) {
					// Fail open gracefully.
				}
				echo '</aside>';
			}
			echo '<div class="wsp-shop-takeover-main">';
			$rendered_archive = false;
			if ( $archive_type ) {
				try {
					$el_archive = $el_mgr->elements_manager->create_element_instance(
						array(
							'elType'     => 'widget',
							'widgetType' => 'aurashop_product_archive',
							'id'         => 'wsp-auto-archive',
							'settings'   => array(
								'card_design'     => $card_design,
								'columns_desktop' => (string) $cols,
							),
						)
					);
					if ( $el_archive && method_exists( $el_archive, 'print_element' ) ) {
						$el_archive->print_element();
						$rendered_archive = true;
					}
				} catch ( \Throwable $e ) {
					$rendered_archive = false;
				}
			}
			if ( ! $rendered_archive ) {
				echo do_shortcode( '[products columns="' . $cols . '" paginate="true"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			echo '</div></div>';
		} else {
			// Universal WooCommerce Archive fallback even when AuraShop or Elementor is disabled!
			if ( woocommerce_product_loop() ) {
				do_action( 'woocommerce_before_shop_loop' );
				woocommerce_product_loop_start();
				if ( wc_get_loop_prop( 'total' ) ) {
					while ( have_posts() ) {
						the_post();
						do_action( 'woocommerce_shop_loop' );
						wc_get_template_part( 'content', 'product' );
					}
				}
				woocommerce_product_loop_end();
				do_action( 'woocommerce_after_shop_loop' );
			} else {
				do_action( 'woocommerce_no_products_found' );
			}
		}

		echo '</div>';
	}

	/**
	 * Render built-in Luxury Cart layout.
	 *
	 * @param array<string, mixed> $s_cfg Surface settings.
	 */
	private static function render_builtin_cart( array $s_cfg ): void {
		echo '<div class="wsp-takeover-container wsp-takeover-cart">';
		self::print_clean_notices();
		if ( class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) && Luxury_Cart::is_enabled() ) {
			$preset = sanitize_key( (string) ( $s_cfg['builtin_preset'] ?? 'atelier_classic' ) );
			echo do_shortcode( '[likadeo_cart preset="' . esc_attr( $preset ) . '"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo do_shortcode( '[woocommerce_cart]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
	}

	/**
	 * Render built-in Veltron Checkout Studio layout (overrides WooCommerce Blocks Checkout cleanly).
	 *
	 * @param array<string, mixed> $s_cfg Surface settings.
	 */
	private static function render_builtin_checkout( array $s_cfg ): void {
		echo '<div class="wsp-takeover-container wsp-takeover-checkout">';
		self::print_clean_notices();
		if ( class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) && Checkout_Conversion::is_enabled() ) {
			$layout = sanitize_key( (string) ( $s_cfg['builtin_layout'] ?? '' ) );
			$att    = '' !== $layout ? ' layout="' . esc_attr( $layout ) . '"' : '';
			echo do_shortcode( '[veltron_checkout' . $att . ']' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			echo do_shortcode( '[woocommerce_checkout]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
	}

	/**
	 * Render WooCommerce endpoint pages (`order-received` Luxury Thank-You / `order-pay` Studio) cleanly once
	 * so duplicate Elementor/WoodMart checkout blocks on the base Checkout page can never double-render order details.
	 */
	private static function render_checkout_endpoint_studio(): void {
		$ep_cls = ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) )
			? 'wsp-takeover-thankyou'
			: 'wsp-takeover-order-pay';
		echo '<div class="wsp-takeover-container wsp-takeover-checkout ' . esc_attr( $ep_cls ) . '">';
		echo do_shortcode( '[woocommerce_checkout]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}

	/**
	 * Helper allowing Checkout_Conversion Studio to toggle checkout takeover mode in one click.
	 */
	public static function set_checkout_takeover( bool $enable, string $layout_mode = '' ): void {
		$cfg = self::get_config();
		if ( $enable ) {
			if ( 'off' === ( $cfg['checkout']['mode'] ?? 'off' ) ) {
				$cfg['checkout']['mode'] = 'builtin_suite';
			}
			$cfg['checkout']['override_woodmart'] = 'yes';
			if ( '' !== $layout_mode ) {
				$cfg['checkout']['builtin_layout'] = sanitize_key( $layout_mode );
			}
		} else {
			$cfg['checkout']['mode'] = 'off';
		}
		self::save_config( $cfg );
	}

	/**
	 * Helper allowing Luxury Cart settings to toggle Cart Page Takeover in one click.
	 */
	public static function set_cart_takeover( bool $enable, string $preset = '' ): void {
		$cfg = self::get_config();
		if ( $enable ) {
			if ( 'off' === ( $cfg['cart']['mode'] ?? 'off' ) ) {
				$cfg['cart']['mode'] = 'builtin_suite';
			}
			$cfg['cart']['override_woodmart'] = 'yes';
			if ( '' !== $preset ) {
				$cfg['cart']['builtin_preset'] = sanitize_key( $preset );
			}
		} else {
			$cfg['cart']['mode'] = 'off';
		}
		self::save_config( $cfg );
	}

	/**
	 * Enable Veltron Built-in Smart Layouts across all 5 storefront surfaces & auto-override WoodMart Layouts.
	 */
	public static function enable_all_builtin_surfaces(): int {
		$cfg     = self::get_config();
		$enabled = 0;
		foreach ( self::surfaces() as $surf ) {
			if ( 'off' === ( $cfg[ $surf ]['mode'] ?? 'off' ) ) {
				$cfg[ $surf ]['mode'] = 'builtin_suite';
				$enabled++;
			}
			if ( 'canvas' !== ( $cfg[ $surf ]['wrapper'] ?? 'theme_header_footer' ) ) {
				$cfg[ $surf ]['wrapper'] = 'theme_header_footer';
			}
			$cfg[ $surf ]['override_woodmart'] = 'yes';
		}
		self::save_config( $cfg );
		return $enabled;
	}

	/**
	 * Handle quick 1-click admin actions (Auto-Build All / Per-Surface Elementor / Built-in / Restore / Cart / Checkout).
	 */
	public static function handle_admin_quick_action(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_QUICK );

		$task    = isset( $_REQUEST['wsp_tm_task'] ) ? sanitize_key( wp_unslash( $_REQUEST['wsp_tm_task'] ) ) : 'enable_all';
		$surface = isset( $_REQUEST['wsp_tm_surface'] ) ? sanitize_key( wp_unslash( $_REQUEST['wsp_tm_surface'] ) ) : '';
		$return  = isset( $_REQUEST['wsp_tm_return'] ) ? sanitize_key( wp_unslash( $_REQUEST['wsp_tm_return'] ) ) : self::MENU_SLUG;
		$style   = isset( $_REQUEST['wsp_tm_style'] ) ? sanitize_key( wp_unslash( $_REQUEST['wsp_tm_style'] ) ) : '';
		$force   = ! empty( $_REQUEST['wsp_tm_force'] );

		if ( 'open_surface_el' === $task && in_array( $surface, self::surfaces(), true ) ) {
			$post_id = isset( $_REQUEST['wsp_tm_post'] ) ? absint( wp_unslash( $_REQUEST['wsp_tm_post'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $post_id > 0 && current_user_can( 'edit_post', $post_id ) && class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				$edit_url = Storefront_Builder::ensure_page_ready_for_elementor_edit( $post_id, $surface );
				if ( '' !== $edit_url ) {
					wp_safe_redirect( $edit_url );
					exit;
				}
			}
		}

		$prov_opts = array( 'force_rebuild' => $force );
		if ( '' !== $style ) {
			$prov_opts['page_style'] = $style;
		}

		if ( 'build_all_auto' === $task ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				Storefront_Builder::provision_all_surfaces( 'auto', array(), $prov_opts );
			} else {
				self::enable_all_builtin_surfaces();
			}
		} elseif ( 'enable_all' === $task ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				Storefront_Builder::provision_all_surfaces( 'builtin', array(), $prov_opts );
			} else {
				self::enable_all_builtin_surfaces();
			}
		} elseif ( 'build_surface_el' === $task && in_array( $surface, self::surfaces(), true ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				Storefront_Builder::provision_surface( $surface, 'elementor', $prov_opts );
			}
		} elseif ( 'rebuild_surface_el' === $task && in_array( $surface, self::surfaces(), true ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				$prov_opts['force_rebuild'] = true;
				Storefront_Builder::provision_surface( $surface, 'elementor', $prov_opts );
			}
		} elseif ( 'enable_surface_builtin' === $task && in_array( $surface, self::surfaces(), true ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				Storefront_Builder::provision_surface( $surface, 'builtin', $prov_opts );
			}
		} elseif ( 'disable_surface' === $task && in_array( $surface, self::surfaces(), true ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				Storefront_Builder::provision_surface( $surface, 'off' );
			}
		} elseif ( 'restore_surface_backup' === $task && in_array( $surface, self::surfaces(), true ) ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				$wc_map = Storefront_Builder::surface_to_wc_key();
				$wc_id  = isset( $wc_map[ $surface ] ) && function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $wc_map[ $surface ] ) : 0;
				if ( $wc_id > 0 ) {
					Storefront_Builder::restore_page_backup( $wc_id );
				}
				Storefront_Builder::provision_surface( $surface, 'off' );
			}
		} elseif ( 'enable_cart' === $task ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				Storefront_Builder::ensure_wc_page( 'cart' );
			}
			self::set_cart_takeover( true );
		} elseif ( 'disable_cart' === $task ) {
			self::set_cart_takeover( false );
		} elseif ( 'enable_checkout' === $task ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
				Storefront_Builder::ensure_wc_page( 'checkout' );
			}
			self::set_checkout_takeover( true );
		}

		$allowed_pages = array( self::MENU_SLUG, Admin_Hub::MENU_SLUG, 'wsp-luxury-cart', 'wsp-checkout-bump', 'wsp-setup-wizard' );
		$target_page   = in_array( $return, $allowed_pages, true ) ? $return : self::MENU_SLUG;
		wp_safe_redirect( admin_url( 'admin.php?page=' . $target_page . '&wsp_tm_saved=1' ) );
		exit;
	}

	/**
	 * Build a nonce-protected quick action URL for Template Takeover cards.
	 *
	 * @param array<string, mixed> $extra_args Optional extra query arguments (e.g. `wsp_tm_post`).
	 */
	public static function quick_action_url( string $task, string $surface = '', string $return_page = '', array $extra_args = array() ): string {
		$args = array(
			'action'        => self::NONCE_QUICK,
			'wsp_tm_task'   => sanitize_key( $task ),
			'wsp_tm_return' => '' !== $return_page ? sanitize_key( $return_page ) : self::MENU_SLUG,
		);
		if ( '' !== $surface ) {
			$args['wsp_tm_surface'] = sanitize_key( $surface );
		}
		foreach ( $extra_args as $ek => $ev ) {
			$k = sanitize_key( (string) $ek );
			if ( '' !== $k ) {
				$args[ $k ] = is_scalar( $ev ) ? (string) $ev : '';
			}
		}
		return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), self::NONCE_QUICK );
	}

	/**
	 * Render built-in Luxury My Account Dashboard (logged in).
	 *
	 * @param array<string, mixed> $s_cfg Surface settings.
	 */
	private static function render_builtin_my_account( array $s_cfg ): void {
		echo '<div class="wsp-takeover-container wsp-takeover-account">';
		if ( class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) && Account_Dashboard::is_enabled() ) {
			$preset = sanitize_key( (string) ( $s_cfg['builtin_preset'] ?? 'atelier' ) );
			Account_Dashboard::render_dashboard( array( 'style_preset' => $preset ) );
		} else {
			echo do_shortcode( '[woocommerce_my_account]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
	}

	/**
	 * Render clean WooCommerce Login / Register / Lost-Password shell (or Veltron Auth Studio when enabled)
	 * for logged-out Account visitors.
	 */
	private static function render_my_account_guest_shell(): void {
		echo '<div class="wsp-takeover-container wsp-takeover-account-guest">';
		self::print_clean_notices();
		if ( class_exists( __NAMESPACE__ . '\\Auth_Studio' ) && Auth_Studio::is_enabled() ) {
			Auth_Studio::render_wc_login_replacement();
		} else {
			echo do_shortcode( '[woocommerce_my_account]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</div>';
	}

	/* =====================================================================
	 * ADMIN SUBMENU & SETTINGS UI (`Veltron Commerce -> Template Takeover`)
	 * ===================================================================== */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Store Pages & Template Takeover — Veltron Commerce', 'wsp-elementor-product' ),
			__( 'Store Pages & Takeover', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$raw  = isset( $_POST['wsp_tm'] ) && is_array( $_POST['wsp_tm'] ) ? wp_unslash( $_POST['wsp_tm'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$defs = self::get_defaults();
		$out  = array();

		$prev = self::get_config();
		foreach ( self::surfaces() as $surf ) {
			$in  = isset( $raw[ $surf ] ) && is_array( $raw[ $surf ] ) ? $raw[ $surf ] : array();
			$def = $defs[ $surf ];

			$mode = sanitize_key( (string) ( $in['mode'] ?? 'off' ) );
			if ( ! in_array( $mode, array( 'off', 'elementor_template', 'builtin_suite' ), true ) ) {
				$mode = 'off';
			}
			$wrapper = sanitize_key( (string) ( $in['wrapper'] ?? 'theme_header_footer' ) );
			if ( ! in_array( $wrapper, array( 'theme_header_footer', 'canvas' ), true ) ) {
				$wrapper = 'theme_header_footer';
			}

			$lang_tmpls = array();
			if ( ! empty( $in['lang_templates'] ) && is_array( $in['lang_templates'] ) ) {
				foreach ( $in['lang_templates'] as $lc => $tid ) {
					$lc  = sanitize_key( (string) $lc );
					$tid = absint( $tid );
					if ( '' !== $lc && $tid > 0 ) {
						$lang_tmpls[ $lc ] = $tid;
					}
				}
			}

			$clean = array(
				'mode'              => $mode,
				'template_id'       => absint( $in['template_id'] ?? 0 ),
				'lang_templates'    => $lang_tmpls,
				'wrapper'           => $wrapper,
				'page_style'        => sanitize_key( (string) ( $in['page_style'] ?? '' ) ),
				'override_woodmart' => ! empty( $in['override_woodmart'] ) ? 'yes' : 'no',
			);

			if ( 'single_product' === $surf ) {
				$clean['builtin_preset'] = sanitize_key( (string) ( $in['builtin_preset'] ?? 'bento' ) );
				$clean['product_cats']   = array_values( array_filter( array_map( 'absint', (array) ( $in['product_cats'] ?? array() ) ) ) );
			} elseif ( 'shop_archive' === $surf ) {
				$scope = sanitize_key( (string) ( $in['shop_scope'] ?? 'all' ) );
				$clean['shop_scope']      = in_array( $scope, array( 'all', 'shop_only', 'tax_only' ), true ) ? $scope : 'all';
				$clean['builtin_card']    = sanitize_key( (string) ( $in['builtin_card'] ?? 'likadeo_minimal' ) );
				$clean['builtin_cols']    = (string) max( 2, min( 6, absint( $in['builtin_cols'] ?? 4 ) ) );
				$clean['builtin_sidebar'] = ! empty( $in['builtin_sidebar'] ) ? 'yes' : 'no';
			} elseif ( 'cart' === $surf ) {
				$clean['builtin_preset'] = sanitize_key( (string) ( $in['builtin_preset'] ?? 'atelier_classic' ) );
			} elseif ( 'checkout' === $surf ) {
				$clean['builtin_layout'] = sanitize_key( (string) ( $in['builtin_layout'] ?? 'step_2_express' ) );
			} elseif ( 'my_account' === $surf ) {
				$clean['builtin_preset']  = sanitize_key( (string) ( $in['builtin_preset'] ?? 'atelier' ) );
				$lm                       = sanitize_key( (string) ( $in['logged_out_mode'] ?? 'wc_login' ) );
				$clean['logged_out_mode'] = in_array( $lm, array( 'wc_login', 'use_template' ), true ) ? $lm : 'wc_login';
			}

			$out[ $surf ] = wp_parse_args( $clean, $def );
		}

		self::save_config( $out );

		// Auto-sync page style palettes & Elementor widgets whenever a surface's style changes in Takeover.
		if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			foreach ( self::surfaces() as $surf ) {
				$new_ps  = (string) ( $out[ $surf ]['page_style'] ?? '' );
				$prev_ps = (string) ( $prev[ $surf ]['page_style'] ?? '' );
				if ( '' !== $new_ps && $new_ps !== $prev_ps ) {
					Industry_Presets::apply_surface_palette_sync( $surf, $new_ps, true );
				} else {
					// Also check if built-in preset selector changed for this surface.
					$preset_key = ( 'shop_archive' === $surf ) ? 'builtin_card' : ( 'checkout' === $surf ? 'builtin_layout' : 'builtin_preset' );
					$new_bp     = (string) ( $out[ $surf ][ $preset_key ] ?? '' );
					$prev_bp    = (string) ( $prev[ $surf ][ $preset_key ] ?? '' );
					if ( '' !== $new_bp && $new_bp !== $prev_bp && 'checkout' !== $surf ) {
						Industry_Presets::apply_surface_palette_sync( $surf, $new_bp, true );
					}
				}
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_tm_saved=1' ) );
		exit;
	}

	/**
	 * Render admin page for connecting Elementor templates or built-in layouts per WooCommerce page.
	 */
	public static function render_admin_page(): void {
		$cfg       = self::get_config();
		$env       = Environment_Detector::get_environment_summary();
		$templates = Environment_Detector::get_elementor_templates();
		$theme     = $env['theme'];
		$pages     = $env['pages'];
		$pll_langs = (array) $env['polylang_langs'];
		$cats      = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );

		$surface_meta = array(
			'single_product' => array(
				'title' => __( 'Single Product Page', 'wsp-elementor-product' ),
				'desc'  => __( 'Override WooCommerce Single Product layout (all products or chosen categories) with your Elementor design or Veltron Commerce Full Product Studio.', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-products',
				'url'   => '',
			),
			'shop_archive' => array(
				'title' => __( 'Shop & Category Archive Pages', 'wsp-elementor-product' ),
				'desc'  => __( 'Take over main Shop, Category, Tag & Brand archive pages with your Elementor template or Veltron Commerce Smart Filter + Archive Grid.', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-store',
				'url'   => $pages['shop']['url'] ?? '',
			),
			'cart' => array(
				'title' => __( 'Cart Page', 'wsp-elementor-product' ),
				'desc'  => __( 'Replace default theme or Gutenberg Cart Block with your custom Elementor Cart template or Veltron Commerce Smart Cart + Loyalty Banner.', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-cart',
				'url'   => $pages['cart']['url'] ?? '',
			),
			'checkout' => array(
				'title' => __( 'Checkout Page', 'wsp-elementor-product' ),
				'desc'  => __( 'Replace WooCommerce Checkout Block or default checkout with your custom Elementor template or Veltron Luxury Step-by-Step Checkout Studio.', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-yes-alt',
				'url'   => $pages['checkout']['url'] ?? '',
			),
			'my_account' => array(
				'title' => __( 'My Account / Dashboard Page', 'wsp-elementor-product' ),
				'desc'  => __( 'Replace default My Account layout with your Elementor template or Veltron Commerce Account Dashboard (keeping Login/Lost-Password always safe for guests).', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-admin-users',
				'url'   => $pages['myaccount']['url'] ?? '',
			),
		);
		$wm_layouts = self::get_active_woodmart_layouts();
		$has_el     = class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) && Storefront_Builder::is_elementor_active();
		$any_off    = false;
		foreach ( self::surfaces() as $sf ) {
			if ( 'off' === ( $cfg[ $sf ]['mode'] ?? 'off' ) ) {
				$any_off = true;
				break;
			}
		}
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<?php if ( isset( $_GET['wsp_tm_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php esc_html_e( 'Store Pages & Template Takeover updated and synced successfully.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<div class="wsp-hub-card" style="margin-bottom:20px;">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Store Pages Auto-Builder & Theme Takeover Engine', 'wsp-elementor-product' ); ?></h2>
						<p>
							<?php esc_html_e( 'Automatically create missing WooCommerce pages (Shop, Cart, Checkout, My Account), generate ready-to-edit Elementor layouts with Veltron widgets, or run Built-in Smart Layouts ahead of your theme', 'wsp-elementor-product' ); ?>
							(<strong><?php echo esc_html( $theme['name'] ); ?></strong><?php echo $theme['is_woodmart'] ? ' — ' . esc_html__( 'WoodMart Layout Engine auto-bypass active', 'wsp-elementor-product' ) : ''; ?><?php echo $theme['is_block'] ? ' — ' . esc_html__( 'Block/FSE theme compatible', 'wsp-elementor-product' ) : ''; ?>).
						</p>
					</div>
					<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
						<?php if ( $has_el ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( self::quick_action_url( 'build_all_auto' ) ); ?>">
								✨ <?php esc_html_e( 'Auto-Build Editable Elementor Layouts & Activate All 5 Pages', 'wsp-elementor-product' ); ?>
							</a>
							<a class="button button-secondary" href="<?php echo esc_url( self::quick_action_url( 'build_all_auto', '', '', array( 'wsp_tm_force' => '1' ) ) ); ?>">
								↻ <?php esc_html_e( 'Force Rebuild All 5 Pages (Multi-Section Blueprint)', 'wsp-elementor-product' ); ?>
							</a>
						<?php endif; ?>
						<a class="button <?php echo $has_el ? 'button-secondary' : 'button-primary'; ?>" href="<?php echo esc_url( self::quick_action_url( 'enable_all' ) ); ?>">
							⚡ <?php esc_html_e( 'Activate Built-in Smart Layouts (All 5 Pages)', 'wsp-elementor-product' ); ?>
						</a>
						<a class="button button-secondary" href="<?php echo esc_url( admin_url( 'edit.php?post_type=elementor_library' ) ); ?>" target="_blank">
							<?php esc_html_e( 'Elementor Templates →', 'wsp-elementor-product' ); ?>
						</a>
					</div>
				</div>

				<?php if ( $any_off ) : ?>
					<div style="margin-top:12px;padding:10px 14px;border-radius:10px;background:#fffbeb;border:1px solid #fde68a;color:#92400e;font-size:13px;">
						<strong><?php esc_html_e( 'Ready for Takeover:', 'wsp-elementor-product' ); ?></strong>
						<?php esc_html_e( 'One or more store pages are still handled by the default theme. Click "Auto-Build Editable Elementor Layouts" above (or configure any surface below) to take full control in one click.', 'wsp-elementor-product' ); ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $wm_layouts ) ) : ?>
					<div style="margin-top:14px;padding:12px 14px;border-radius:10px;background:#faf8f4;border:1px solid #e6ddd0;display:flex;flex-wrap:wrap;gap:10px;align-items:center;">
						<strong style="font-size:12.5px;color:#1f1b18;">
							<?php esc_html_e( 'Published WoodMart Layouts Detected:', 'wsp-elementor-product' ); ?>
						</strong>
						<?php foreach ( $surface_meta as $w_surf => $w_meta ) : ?>
							<?php
							if ( empty( $wm_layouts[ $w_surf ] ) ) {
								continue;
							}
							$w_on = 'off' !== ( $cfg[ $w_surf ]['mode'] ?? 'off' ) && 'yes' === ( $cfg[ $w_surf ]['override_woodmart'] ?? 'yes' );
							$w_titles = implode( ', ', wp_list_pluck( $wm_layouts[ $w_surf ], 'title' ) );
							?>
							<span style="display:inline-flex;align-items:center;gap:6px;padding:4px 10px;border-radius:999px;font-size:12px;font-weight:600;border:1px solid <?php echo $w_on ? '#a7f3d0' : '#fde68a'; ?>;background:<?php echo $w_on ? '#ecfdf5' : '#fffbeb'; ?>;color:<?php echo $w_on ? '#065f46' : '#92400e'; ?>;">
								<?php echo esc_html( $w_meta['title'] . ' (' . $w_titles . ')' ); ?>:
								<?php echo $w_on ? esc_html__( 'Overridden by Veltron ✓', 'wsp-elementor-product' ) : esc_html__( 'WoodMart Active (Takeover OFF)', 'wsp-elementor-product' ); ?>
							</span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
				<?php wp_nonce_field( self::NONCE_SAVE ); ?>

				<div class="wsp-hub-feature-grid" style="grid-template-columns:repeat(auto-fit,minmax(460px,1fr));">
					<?php foreach ( $surface_meta as $surf => $meta ) : ?>
						<?php
						$s      = $cfg[ $surf ];
						$mode   = (string) ( $s['mode'] ?? 'off' );
						$status = class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ? Storefront_Builder::get_surface_status( $surf ) : array();
						$live   = ! empty( $status['live_url'] ) ? (string) $status['live_url'] : (string) $meta['url'];
						?>
						<section class="wsp-hub-card" style="margin-bottom:0;">
							<div class="wsp-hub-card-head" style="margin-bottom:12px;">
								<div>
									<h2 style="display:flex;align-items:center;gap:8px;">
										<span class="dashicons <?php echo esc_attr( $meta['icon'] ); ?>" style="color:#ad8348;"></span>
										<?php echo esc_html( $meta['title'] ); ?>
									</h2>
									<p><?php echo esc_html( $meta['desc'] ); ?></p>
								</div>
								<span class="wsp-hub-status-pill <?php echo 'off' === $mode ? '' : 'is-ready'; ?>">
									<?php echo 'off' === $mode ? esc_html__( 'OFF (Theme Default)', 'wsp-elementor-product' ) : ( 'elementor_template' === $mode ? esc_html__( 'Elementor Template Active', 'wsp-elementor-product' ) : esc_html__( 'Built-in Suite Active', 'wsp-elementor-product' ) ); ?>
								</span>
							</div>

							<?php if ( ! empty( $status ) ) : ?>
								<div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:12px;padding:10px 12px;border-radius:10px;background:#f8fafc;border:1px solid #e2e8f0;align-items:center;font-size:12px;">
									<?php if ( '' !== (string) ( $status['wc_key'] ?? '' ) ) : ?>
										<span style="padding:2px 8px;border-radius:999px;font-weight:600;<?php echo ! empty( $status['wc_page_exists'] ) ? 'background:#ecfdf5;color:#065f46;' : 'background:#fef2f2;color:#991b1b;'; ?>">
											<?php
											echo ! empty( $status['wc_page_exists'] )
												? esc_html( sprintf( __( 'WC Page #%d Published ✓', 'wsp-elementor-product' ), (int) $status['wc_page_id'] ) )
												: esc_html__( 'Missing WooCommerce Page!', 'wsp-elementor-product' );
											?>
										</span>
									<?php endif; ?>
									<?php if ( ! empty( $status['wc_has_block'] ) ) : ?>
										<span style="padding:2px 8px;border-radius:999px;font-weight:600;background:#fffbeb;color:#92400e;">
											<?php esc_html_e( 'WooCommerce Block Detected (Auto-Bypassed when Active)', 'wsp-elementor-product' ); ?>
										</span>
									<?php endif; ?>
									<?php if ( $has_el ) : ?>
										<a class="button button-small button-primary" href="<?php echo esc_url( self::quick_action_url( 'build_surface_el', $surf ) ); ?>">
											<?php
											echo ! empty( $status['editable_el_id'] )
												? esc_html__( 'Activate Elementor Layout', 'wsp-elementor-product' )
												: esc_html__( 'Build & Activate Editable Elementor Layout', 'wsp-elementor-product' );
											?>
										</a>
										<?php if ( ! empty( $status['editable_el_id'] ) ) : ?>
											<a class="button button-small" href="<?php echo esc_url( self::quick_action_url( 'rebuild_surface_el', $surf ) ); ?>">
												↻ <?php esc_html_e( 'Reset / Rebuild Elementor', 'wsp-elementor-product' ); ?>
											</a>
										<?php endif; ?>
									<?php endif; ?>
									<a class="button button-small" href="<?php echo esc_url( self::quick_action_url( 'enable_surface_builtin', $surf ) ); ?>">
										⚡ <?php esc_html_e( 'Use Built-in Layout', 'wsp-elementor-product' ); ?>
									</a>
									<?php if ( 'off' !== $mode ) : ?>
										<a class="button button-small" href="<?php echo esc_url( self::quick_action_url( 'disable_surface', $surf ) ); ?>">
											<?php esc_html_e( 'Turn OFF', 'wsp-elementor-product' ); ?>
										</a>
									<?php endif; ?>
								</div>
							<?php endif; ?>

							<table class="form-table" style="margin-top:0;">
								<tr>
									<th scope="row"><?php esc_html_e( 'Takeover Mode', 'wsp-elementor-product' ); ?></th>
									<td>
										<select name="wsp_tm[<?php echo esc_attr( $surf ); ?>][mode]" style="width:100%;">
											<option value="off" <?php selected( $mode, 'off' ); ?>><?php esc_html_e( 'OFF — Let Theme / WooCommerce Handle This Page (Default)', 'wsp-elementor-product' ); ?></option>
											<option value="elementor_template" <?php selected( $mode, 'elementor_template' ); ?>><?php esc_html_e( 'Custom Elementor Template / Page (Built by You)', 'wsp-elementor-product' ); ?></option>
											<option value="builtin_suite" <?php selected( $mode, 'builtin_suite' ); ?>><?php esc_html_e( 'Veltron Commerce Built-in Smart Layout (Zero Setup)', 'wsp-elementor-product' ); ?></option>
										</select>
									</td>
								</tr>
								<tr>
									<th scope="row"><?php esc_html_e( 'Connected Elementor Template', 'wsp-elementor-product' ); ?></th>
									<td>
										<?php
										$lib_templates  = array();
										$page_templates = array();
										$selected_tid   = (int) ( $s['template_id'] ?? 0 );
										$selected_meta  = null;
										foreach ( $templates as $t ) {
											if ( (int) $t['id'] === $selected_tid ) {
												$selected_meta = $t;
											}
											if ( 'elementor_library' === ( $t['post_type'] ?? '' ) ) {
												$lib_templates[] = $t;
											} else {
												$page_templates[] = $t;
											}
										}
										?>
										<select name="wsp_tm[<?php echo esc_attr( $surf ); ?>][template_id]" style="width:100%;">
											<option value="0"><?php esc_html_e( '— Select an Elementor Template or Page —', 'wsp-elementor-product' ); ?></option>
											<?php if ( ! empty( $lib_templates ) ) : ?>
												<optgroup label="<?php esc_attr_e( 'Elementor Library Templates (Recommended)', 'wsp-elementor-product' ); ?>">
													<?php foreach ( $lib_templates as $t ) : ?>
														<option value="<?php echo esc_attr( (string) $t['id'] ); ?>" <?php selected( $selected_tid, (int) $t['id'] ); ?>>
															<?php echo esc_html( sprintf( '%s [%s — #%d]', $t['title'], strtoupper( $t['type'] ), $t['id'] ) ); ?>
														</option>
													<?php endforeach; ?>
												</optgroup>
											<?php endif; ?>
											<?php if ( ! empty( $page_templates ) ) : ?>
												<optgroup label="<?php esc_attr_e( 'WordPress Pages (Built with Elementor)', 'wsp-elementor-product' ); ?>">
													<?php foreach ( $page_templates as $t ) : ?>
														<option value="<?php echo esc_attr( (string) $t['id'] ); ?>" <?php selected( $selected_tid, (int) $t['id'] ); ?>>
															<?php echo esc_html( sprintf( '%s [WP_PAGE — #%d]', $t['title'], $t['id'] ) ); ?>
														</option>
													<?php endforeach; ?>
												</optgroup>
											<?php endif; ?>
										</select>
										<p class="description"><?php esc_html_e( 'Used when Takeover Mode is set to Custom Elementor Template. Polylang translations resolve automatically.', 'wsp-elementor-product' ); ?></p>
										<?php if ( 'elementor_template' === $mode && $selected_tid <= 0 ) : ?>
											<p class="description" style="color:#b45309;font-weight:600;margin-top:4px;">
												⚠ <?php esc_html_e( 'No template selected yet — please choose an Elementor template above or switch to Built-in Smart Layout.', 'wsp-elementor-product' ); ?>
											</p>
										<?php elseif ( 'elementor_template' === $mode && $selected_meta && 'elementor_library' !== ( $selected_meta['post_type'] ?? '' ) ) : ?>
											<p class="description" style="color:#475569;margin-top:4px;">
												ℹ <?php esc_html_e( 'Note: You connected a regular WordPress Page instead of an Elementor Library template. Make sure this page is intentionally designed for this WooCommerce surface.', 'wsp-elementor-product' ); ?>
											</p>
										<?php endif; ?>
									</td>
								</tr>
								<?php if ( count( $pll_langs ) > 1 ) : ?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Per-Language Overrides (Optional)', 'wsp-elementor-product' ); ?></th>
										<td>
											<?php foreach ( $pll_langs as $lc ) : ?>
												<?php $lc = sanitize_key( (string) $lc ); ?>
												<div style="display:flex;gap:8px;align-items:center;margin-bottom:6px;">
													<span style="min-width:34px;font-weight:700;"><?php echo esc_html( strtoupper( $lc ) ); ?></span>
													<select name="wsp_tm[<?php echo esc_attr( $surf ); ?>][lang_templates][<?php echo esc_attr( $lc ); ?>]" style="flex:1;">
														<option value="0"><?php esc_html_e( '— Auto via Polylang —', 'wsp-elementor-product' ); ?></option>
														<?php foreach ( $templates as $t ) : ?>
															<option value="<?php echo esc_attr( (string) $t['id'] ); ?>" <?php selected( (int) ( $s['lang_templates'][ $lc ] ?? 0 ), (int) $t['id'] ); ?>>
																<?php echo esc_html( $t['title'] . ' (#' . $t['id'] . ')' ); ?>
															</option>
														<?php endforeach; ?>
													</select>
												</div>
											<?php endforeach; ?>
										</td>
									</tr>
								<?php endif; ?>
								<tr>
									<th scope="row"><?php esc_html_e( 'Page Wrapper', 'wsp-elementor-product' ); ?></th>
									<td>
										<select name="wsp_tm[<?php echo esc_attr( $surf ); ?>][wrapper]" style="width:100%;">
											<option value="theme_header_footer" <?php selected( (string) ( $s['wrapper'] ?? 'theme_header_footer' ), 'theme_header_footer' ); ?>><?php esc_html_e( 'Keep Theme Header & Footer (Full-Width Content)', 'wsp-elementor-product' ); ?></option>
											<option value="canvas" <?php selected( (string) ( $s['wrapper'] ?? 'theme_header_footer' ), 'canvas' ); ?>><?php esc_html_e( 'Blank Canvas (No Header / No Footer)', 'wsp-elementor-product' ); ?></option>
										</select>
									</td>
								</tr>
								<?php if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) : ?>
									<?php
									$surface_styles  = Industry_Presets::get_surface_page_styles( $surf );
									$all_page_styles = Industry_Presets::get_page_style_presets();
									?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Luxury & Industry Page Style', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[<?php echo esc_attr( $surf ); ?>][page_style]" style="width:100%;">
												<option value=""><?php esc_html_e( '— Auto (Match Active Industry & Palette) —', 'wsp-elementor-product' ); ?></option>
												<?php if ( ! empty( $surface_styles ) ) : ?>
													<optgroup label="<?php esc_attr_e( 'Dedicated Styles for This Page (Auto-Syncs Colors & Layout)', 'wsp-elementor-product' ); ?>">
														<?php foreach ( $surface_styles as $sp_id => $sp_info ) : ?>
															<option value="<?php echo esc_attr( $sp_id ); ?>" <?php selected( (string) ( $s['page_style'] ?? '' ), $sp_id ); ?>>
																<?php echo esc_html( (string) ( $sp_info['title'] ?? $sp_id ) . ( ! empty( $sp_info['badge'] ) ? ' · [' . $sp_info['badge'] . ']' : '' ) ); ?>
															</option>
														<?php endforeach; ?>
													</optgroup>
												<?php endif; ?>
												<optgroup label="<?php esc_attr_e( 'Full Storefront Multi-Section Blueprints', 'wsp-elementor-product' ); ?>">
													<?php foreach ( $all_page_styles as $ps_id => $ps_info ) : ?>
														<option value="<?php echo esc_attr( $ps_id ); ?>" <?php selected( (string) ( $s['page_style'] ?? '' ), $ps_id ); ?>>
															<?php echo esc_html( (string) ( $ps_info['title'] ?? ( $ps_info['label'] ?? $ps_id ) ) ); ?>
														</option>
													<?php endforeach; ?>
												</optgroup>
											</select>
											<p class="description"><?php esc_html_e( 'Selecting a page style automatically synchronizes matching color palettes, dashboard presets & Elementor layouts on save.', 'wsp-elementor-product' ); ?></p>
										</td>
									</tr>
								<?php endif; ?>
								<?php if ( 'single_product' === $surf ) : ?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Built-in Product Preset', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[single_product][builtin_preset]" style="width:100%;">
												<option value="bento" <?php selected( (string) ( $s['builtin_preset'] ?? 'bento' ), 'bento' ); ?>><?php esc_html_e( 'Modern Bento Studio (Default)', 'wsp-elementor-product' ); ?></option>
												<option value="editorial" <?php selected( (string) ( $s['builtin_preset'] ?? 'bento' ), 'editorial' ); ?>><?php esc_html_e( 'Minimalist Editorial', 'wsp-elementor-product' ); ?></option>
												<option value="classic" <?php selected( (string) ( $s['builtin_preset'] ?? 'bento' ), 'classic' ); ?>><?php esc_html_e( 'Classic Sharp Heritage', 'wsp-elementor-product' ); ?></option>
												<option value="obsidian_luxe" <?php selected( (string) ( $s['builtin_preset'] ?? 'bento' ), 'obsidian_luxe' ); ?>><?php esc_html_e( 'Obsidian Gold Luxury', 'wsp-elementor-product' ); ?></option>
												<option value="nordic_glass" <?php selected( (string) ( $s['builtin_preset'] ?? 'bento' ), 'nordic_glass' ); ?>><?php esc_html_e( 'Nordic Soft Glass', 'wsp-elementor-product' ); ?></option>
											</select>
										</td>
									</tr>
									<?php if ( ! empty( $cats ) && ! is_wp_error( $cats ) ) : ?>
										<tr>
											<th scope="row"><?php esc_html_e( 'Limit to Categories', 'wsp-elementor-product' ); ?></th>
											<td>
												<select name="wsp_tm[single_product][product_cats][]" multiple style="width:100%;min-height:84px;">
													<?php foreach ( $cats as $c ) : ?>
														<option value="<?php echo esc_attr( (string) $c->term_id ); ?>" <?php selected( in_array( (int) $c->term_id, (array) ( $s['product_cats'] ?? array() ), true ) ); ?>>
															<?php echo esc_html( $c->name ); ?>
														</option>
													<?php endforeach; ?>
												</select>
												<p class="description"><?php esc_html_e( 'Leave unselected to apply across all products.', 'wsp-elementor-product' ); ?></p>
											</td>
										</tr>
									<?php endif; ?>
								<?php elseif ( 'shop_archive' === $surf ) : ?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Archive Scope', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[shop_archive][shop_scope]" style="width:100%;">
												<option value="all" <?php selected( (string) ( $s['shop_scope'] ?? 'all' ), 'all' ); ?>><?php esc_html_e( 'Shop Page + All Category / Tag / Brand Archives', 'wsp-elementor-product' ); ?></option>
												<option value="shop_only" <?php selected( (string) ( $s['shop_scope'] ?? 'all' ), 'shop_only' ); ?>><?php esc_html_e( 'Main Shop Page Only', 'wsp-elementor-product' ); ?></option>
												<option value="tax_only" <?php selected( (string) ( $s['shop_scope'] ?? 'all' ), 'tax_only' ); ?>><?php esc_html_e( 'Category / Tag / Brand Archives Only', 'wsp-elementor-product' ); ?></option>
											</select>
										</td>
									</tr>
									<tr>
										<th scope="row"><?php esc_html_e( 'Built-in Archive Options', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[shop_archive][builtin_card]" style="margin-bottom:6px;width:100%;">
												<option value="likadeo_minimal" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'likadeo_minimal' ); ?>><?php esc_html_e( 'Simple — Atelier Minimal Cards', 'wsp-elementor-product' ); ?></option>
												<option value="chic_boutique" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'chic_boutique' ); ?>><?php esc_html_e( 'Chic — Parisian Boutique Cards', 'wsp-elementor-product' ); ?></option>
												<option value="jewelry_crown" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'jewelry_crown' ); ?>><?php esc_html_e( 'High-Luxury — Jewelry Crown (Gold Double Border)', 'wsp-elementor-product' ); ?></option>
												<option value="obsidian_atelier" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'obsidian_atelier' ); ?>><?php esc_html_e( 'Vault Dark — Obsidian Diamond Atelier', 'wsp-elementor-product' ); ?></option>
												<option value="glass_modern" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'glass_modern' ); ?>><?php esc_html_e( 'Modern — Frosted Glass Cards', 'wsp-elementor-product' ); ?></option>
												<option value="modern_editorial" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'modern_editorial' ); ?>><?php esc_html_e( 'Editorial — Modern Prestige Cards', 'wsp-elementor-product' ); ?></option>
												<option value="perfume_atelier" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'perfume_atelier' ); ?>><?php esc_html_e( 'Fragrance — Perfume Atelier Cards', 'wsp-elementor-product' ); ?></option>
												<option value="grocery_fresh" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'grocery_fresh' ); ?>><?php esc_html_e( 'Market — Fresh Grocery Cards', 'wsp-elementor-product' ); ?></option>
												<option value="restaurant_bistro" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'restaurant_bistro' ); ?>><?php esc_html_e( 'Bistro — Restaurant & Cafe Cards', 'wsp-elementor-product' ); ?></option>
												<option value="menu_row" <?php selected( (string) ( $s['builtin_card'] ?? 'likadeo_minimal' ), 'menu_row' ); ?>><?php esc_html_e( 'Menu Row — Digital Food List', 'wsp-elementor-product' ); ?></option>
											</select>
											<div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap;">
												<label><?php esc_html_e( 'Columns:', 'wsp-elementor-product' ); ?>
													<input type="number" name="wsp_tm[shop_archive][builtin_cols]" min="2" max="6" value="<?php echo esc_attr( (string) ( $s['builtin_cols'] ?? '4' ) ); ?>" style="width:70px;" />
												</label>
												<label>
													<input type="checkbox" name="wsp_tm[shop_archive][builtin_sidebar]" value="yes" <?php checked( (string) ( $s['builtin_sidebar'] ?? 'yes' ), 'yes' ); ?> />
													<?php esc_html_e( 'Include Smart Filter Sidebar', 'wsp-elementor-product' ); ?>
												</label>
											</div>
										</td>
									</tr>
								<?php elseif ( 'cart' === $surf ) : ?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Built-in Cart Preset', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[cart][builtin_preset]" style="width:100%;">
												<option value="atelier_classic" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'atelier_classic' ); ?>><?php esc_html_e( 'Atelier Luxury (Default)', 'wsp-elementor-product' ); ?></option>
												<option value="aurora_glass" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'aurora_glass' ); ?>><?php esc_html_e( 'Aurora Nordic Glass & Teal (Modern)', 'wsp-elementor-product' ); ?></option>
												<option value="minimal_pure" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'minimal_pure' ); ?>><?php esc_html_e( 'Minimal Pure White', 'wsp-elementor-product' ); ?></option>
												<option value="obsidian_vip" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'obsidian_vip' ); ?>><?php esc_html_e( 'Obsidian Dark Luxury', 'wsp-elementor-product' ); ?></option>
												<option value="warm_sand" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'warm_sand' ); ?>><?php esc_html_e( 'Warm Sand & Bronze', 'wsp-elementor-product' ); ?></option>
												<option value="grocery_market" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'grocery_market' ); ?>><?php esc_html_e( 'Fresh Market & Grocery', 'wsp-elementor-product' ); ?></option>
												<option value="bistro_warm" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'bistro_warm' ); ?>><?php esc_html_e( 'Bistro & Cafe Order', 'wsp-elementor-product' ); ?></option>
												<option value="perfume_noir" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier_classic' ), 'perfume_noir' ); ?>><?php esc_html_e( 'Perfume & Fragrance Atelier', 'wsp-elementor-product' ); ?></option>
											</select>
										</td>
									</tr>
								<?php elseif ( 'checkout' === $surf ) : ?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Built-in Checkout Flow', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[checkout][builtin_layout]" style="width:100%;margin-bottom:6px;">
												<option value="step_2_express" <?php selected( (string) ( $s['builtin_layout'] ?? 'step_2_express' ), 'step_2_express' ); ?>><?php esc_html_e( 'Fast 2-Step Express Checkout (Recommended)', 'wsp-elementor-product' ); ?></option>
												<option value="step_3_luxury" <?php selected( (string) ( $s['builtin_layout'] ?? 'step_2_express' ), 'step_3_luxury' ); ?>><?php esc_html_e( 'Luxury 3-Step Guided Checkout', 'wsp-elementor-product' ); ?></option>
												<option value="modern_split" <?php selected( (string) ( $s['builtin_layout'] ?? 'step_2_express' ), 'modern_split' ); ?>><?php esc_html_e( '1-Page Modern Split Checkout', 'wsp-elementor-product' ); ?></option>
											</select>
											<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-checkout-bump' ) ); ?>"><?php esc_html_e( 'Open Live Checkout Designer & Field Editor →', 'wsp-elementor-product' ); ?></a>
										</td>
									</tr>
								<?php elseif ( 'my_account' === $surf ) : ?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Built-in Account Preset', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[my_account][builtin_preset]" style="width:100%;">
												<option value="atelier" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier' ), 'atelier' ); ?>><?php esc_html_e( 'Atelier Bento Studio (Default)', 'wsp-elementor-product' ); ?></option>
												<option value="editorial" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier' ), 'editorial' ); ?>><?php esc_html_e( 'Minimal Editorial', 'wsp-elementor-product' ); ?></option>
												<option value="obsidian" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier' ), 'obsidian' ); ?>><?php esc_html_e( 'Obsidian Gold', 'wsp-elementor-product' ); ?></option>
												<option value="rose_pearl" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier' ), 'rose_pearl' ); ?>><?php esc_html_e( 'Champagne Rose & Pearl', 'wsp-elementor-product' ); ?></option>
												<option value="emerald_gold" <?php selected( (string) ( $s['builtin_preset'] ?? 'atelier' ), 'emerald_gold' ); ?>><?php esc_html_e( 'Royal Emerald & Gold', 'wsp-elementor-product' ); ?></option>
											</select>
										</td>
									</tr>
									<tr>
										<th scope="row"><?php esc_html_e( 'Guest / Logged-Out Visitors', 'wsp-elementor-product' ); ?></th>
										<td>
											<select name="wsp_tm[my_account][logged_out_mode]" style="width:100%;">
												<option value="wc_login" <?php selected( (string) ( $s['logged_out_mode'] ?? 'wc_login' ), 'wc_login' ); ?>><?php esc_html_e( 'Show WooCommerce Login / Register / Lost-Password Form (Recommended)', 'wsp-elementor-product' ); ?></option>
												<option value="use_template" <?php selected( (string) ( $s['logged_out_mode'] ?? 'wc_login' ), 'use_template' ); ?>><?php esc_html_e( 'Use Selected Custom Elementor Template Even When Logged Out', 'wsp-elementor-product' ); ?></option>
											</select>
										</td>
									</tr>
								<?php endif; ?>
								<?php if ( ! empty( $theme['is_woodmart'] ) ) : ?>
									<tr>
										<th scope="row"><?php esc_html_e( 'Override WoodMart Layouts', 'wsp-elementor-product' ); ?></th>
										<td>
											<label>
												<input type="checkbox" name="wsp_tm[<?php echo esc_attr( $surf ); ?>][override_woodmart]" value="yes" <?php checked( (string) ( $s['override_woodmart'] ?? 'yes' ), 'yes' ); ?> />
												<?php esc_html_e( 'Take priority ahead of WoodMart Theme Builder Layouts when this takeover is ON', 'wsp-elementor-product' ); ?>
											</label>
										</td>
									</tr>
								<?php else : ?>
									<tr style="display:none;"><td colspan="2"><input type="hidden" name="wsp_tm[<?php echo esc_attr( $surf ); ?>][override_woodmart]" value="yes" /></td></tr>
								<?php endif; ?>
							</table>
							<div style="margin-top:10px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
								<?php if ( ! empty( $status['edit_elementor_url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $status['edit_elementor_url'] ); ?>" target="_blank" class="button button-small button-primary">
										<?php esc_html_e( 'Edit with Elementor ↗', 'wsp-elementor-product' ); ?>
									</a>
								<?php endif; ?>
								<?php if ( ! empty( $status['edit_wp_url'] ) ) : ?>
									<a href="<?php echo esc_url( (string) $status['edit_wp_url'] ); ?>" target="_blank" class="button button-small">
										<?php esc_html_e( 'Edit Page in WordPress ↗', 'wsp-elementor-product' ); ?>
									</a>
								<?php endif; ?>
								<?php if ( '' !== $live ) : ?>
									<a href="<?php echo esc_url( $live ); ?>" target="_blank" class="button button-small">
										<?php esc_html_e( 'Preview Live ↗', 'wsp-elementor-product' ); ?>
									</a>
								<?php endif; ?>
								<?php if ( ! empty( $status['has_backup'] ) ) : ?>
									<a href="<?php echo esc_url( self::quick_action_url( 'restore_surface_backup', $surf ) ); ?>" class="button button-small">
										<?php esc_html_e( 'Restore Original Page Backup', 'wsp-elementor-product' ); ?>
									</a>
								<?php endif; ?>
							</div>
						</section>
					<?php endforeach; ?>
				</div>

				<div class="wsp-hub-save-bar">
					<button type="submit" class="button button-primary button-hero">
						<?php esc_html_e( 'Save Template & Page Takeover Settings', 'wsp-elementor-product' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}
}
