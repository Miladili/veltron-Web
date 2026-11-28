<?php
/**
 * Integrated Luxury Account Dashboard, Coupon Wallet, Gift & Loyalty Portal.
 *
 * Replaces the legacy Account Dashboard snippet natively inside Veltron Commerce with:
 *  - Modern responsive Atelier Bento / Minimal Editorial / Obsidian Gold styles (Desktop, Tablet, Mobile)
 *  - Full RTL + Multilingual DE / FR / FA / EN support via Polylang_Compat
 *  - Native SSR + AJAX integration with Loyalty_Points (stat tile, overview card, Points & Rewards tab)
 *  - Native SSR + AJAX integration with Gift_Wrapping (Gift Orders badges, Gift Studio tab & preview card)
 *  - Luxury Coupon & Reward Voucher Wallet with 1-Click Copy + 1-Click Apply to Cart
 *  - Easy Return (`widerruf`) WooCommerce endpoint + Challan Pro Invoice compatibility
 *  - Conflict-safe migration guard if the legacy Code Snippet is still active
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Account_Dashboard {

	const OPTION_KEY       = 'wsp_account_dashboard_config';
	const MENU_SLUG        = 'wsp-account-dashboard';
	const NONCE_SAVE       = 'wsp_acc_save_config';
	const NONCE_FLUSH_CPN  = 'wsp_acc_flush_cpn';
	const AJAX_APPLY_CPN   = 'wsp_acc_apply_coupon';
	const GIFTS_ENDPOINT   = 'wsp-gifts';
	const ALERTS_ENDPOINT  = 'wsp-price-alerts';
	const WIDERRUF_EP      = 'widerruf';

	/**
	 * Cached configuration.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Whether dashboard rendered on this request.
	 *
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * Whether legacy standalone Code Snippet is already loaded.
	 *
	 * @var bool
	 */
	private static $snippet_conflict = false;

	/**
	 * Track rendered flag getters.
	 */
	public static function mark_rendered(): void {
		self::$rendered                      = true;
		$GLOBALS['likadeo_dashboard_rendered'] = true;
	}

	public static function was_rendered(): bool {
		return self::$rendered || ! empty( $GLOBALS['likadeo_dashboard_rendered'] );
	}

	public static function has_snippet_conflict(): bool {
		return self::$snippet_conflict;
	}

	public static function is_tab_ajax_request(): bool {
		return isset( $_GET['wsp_acc_ajax'] ) || isset( $_GET['likadeo_tab_ajax'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Check whether Account Dashboard module is enabled in Admin_Hub & settings.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'account_dashboard' ) ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Default module configuration.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_defaults(): array {
		return array(
			'enabled'              => 'yes',
			'enforce_global'       => 'no',
			'style_preset'         => 'atelier', // 'atelier' | 'editorial' | 'obsidian' | 'rose_pearl' | 'emerald_gold'
			'mobile_nav_style'     => 'pills_wrap', // 'pills_wrap' | 'pills_scroll'
			'brand_gold'           => '#ad8348',
			'brand_ink'            => '#282624',
			'card_radius'          => 16,
			'show_header_stats'    => 'yes',
			'show_coupons_wallet'  => 'yes',
			'show_vip_banner'      => 'yes',
			'show_recent_orders'   => 'yes',
			'show_addresses'       => 'yes',
			'enable_widerruf'      => 'yes',
			'return_shortcode'     => '[withbuea_form]',
			'return_custom_url'    => '',
			'vip_title'            => '',
			'vip_desc'             => '',
			'hide_info_notices'    => 'yes',
		);
	}

	/**
	 * Load merged configuration.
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
		self::$config_cache = array_merge( $defs, $saved );
		return self::$config_cache;
	}

	/**
	 * Persist configuration cleanly.
	 *
	 * @param array<string, mixed> $config Configuration array.
	 */
	public static function save_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$config_cache = null;
	}

	/**
	 * Bootstrap hooks safely.
	 */
	public static function init(): void {
		// Detect legacy standalone Code Snippet BEFORE defining globals or overriding hooks.
		if ( function_exists( 'likadeo_render_dashboard_markup' ) || function_exists( 'likadeo_acc_i18n' ) ) {
			self::$snippet_conflict = true;
			if ( is_admin() ) {
				add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 56 );
				add_action( 'admin_notices', array( __CLASS__, 'render_snippet_conflict_notice' ) );
			}
			return;
		}

		// Load global helper functions safely for third-party compatibility.
		require_once WSP_PLUGIN_DIR . 'includes/class-account-dashboard-compat.php';

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 56 );
			add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_FLUSH_CPN, array( __CLASS__, 'handle_admin_flush_cache' ) );
			add_action( 'woocommerce_coupon_options', array( __CLASS__, 'render_coupon_badge_fields' ) );
			add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'save_coupon_badge_fields' ) );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		// Gift Studio endpoint + Easy Return (`widerruf`) endpoint.
		add_action( 'init', array( __CLASS__, 'register_endpoints' ), 2 );
		add_filter( 'query_vars', array( __CLASS__, 'register_query_vars' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'register_wc_query_vars' ), 10 );
		add_action( 'wp_loaded', array( __CLASS__, 'maybe_flush_rewrite_rules' ), 20 );
		add_action( 'parse_request', array( __CLASS__, 'rescue_account_subpage_request' ), 1 );
		add_action( 'template_redirect', array( __CLASS__, 'rescue_account_subpage_404' ), 1 );

		// Endpoint menu & rendering.
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'filter_account_menu_items' ), 40 );
		add_action( 'woocommerce_account_' . self::GIFTS_ENDPOINT . '_endpoint', array( __CLASS__, 'render_gifts_endpoint' ) );
		add_action( 'woocommerce_account_' . self::WIDERRUF_EP . '_endpoint', array( __CLASS__, 'render_widerruf_endpoint' ) );
		add_filter( 'woocommerce_my_account_my_orders_actions', array( __CLASS__, 'add_widerruf_order_action' ), 20, 2 );

		// AJAX tab loader & Coupon Apply.
		add_action( 'template_redirect', array( __CLASS__, 'handle_account_tab_ajax' ), 5 );
		add_action( 'template_redirect', array( __CLASS__, 'maybe_suppress_account_notices' ), 2 );
		add_action( 'wp_ajax_' . self::AJAX_APPLY_CPN, array( __CLASS__, 'ajax_apply_coupon' ) );

		// Coupon wallet cache invalidation.
		add_action( 'woocommerce_applied_coupon', array( __CLASS__, 'flush_coupon_cache_hook' ) );
		add_action( 'woocommerce_removed_coupon', array( __CLASS__, 'flush_coupon_cache_hook' ) );
		add_action( 'woocommerce_new_order', array( __CLASS__, 'flush_coupon_cache_hook' ) );
		add_action( 'save_post_shop_coupon', array( __CLASS__, 'flush_coupon_cache_hook' ) );

		// Shortcodes (Veltron aliases + backward-compatible legacy tags).
		add_shortcode( 'veltron_dashboard', array( __CLASS__, 'shortcode_dashboard' ) );
		add_shortcode( 'veltron_account', array( __CLASS__, 'shortcode_dashboard' ) );
		add_shortcode( 'likadeo_dashboard', array( __CLASS__, 'shortcode_dashboard' ) );
		add_shortcode( 'wsp_account_dashboard', array( __CLASS__, 'shortcode_dashboard' ) );
	}

	/**
	 * Register WooCommerce endpoints (`wsp-gifts` and optional `widerruf`).
	 */
	public static function register_endpoints(): void {
		$cfg    = self::get_config();
		$gw_cfg = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_config() : array();
		if ( class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled() && 'yes' === ( $gw_cfg['show_account_tab'] ?? 'yes' ) ) {
			add_rewrite_endpoint( self::GIFTS_ENDPOINT, EP_ROOT | EP_PAGES );
		}
		if ( class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && Price_Drop_Wishlist::is_enabled() ) {
			add_rewrite_endpoint( self::ALERTS_ENDPOINT, EP_ROOT | EP_PAGES );
		}
		if ( 'yes' === ( $cfg['enable_widerruf'] ?? 'yes' ) ) {
			add_rewrite_endpoint( self::WIDERRUF_EP, EP_ROOT | EP_PAGES );
		}
	}

	/**
	 * Add custom query vars to WordPress.
	 *
	 * @param string[] $vars Existing vars.
	 * @return string[]
	 */
	public static function register_query_vars( array $vars ): array {
		foreach ( array( self::GIFTS_ENDPOINT, self::ALERTS_ENDPOINT, self::WIDERRUF_EP ) as $ep ) {
			if ( ! in_array( $ep, $vars, true ) ) {
				$vars[] = $ep;
			}
		}
		return $vars;
	}

	/**
	 * Add custom query vars to WooCommerce query handler.
	 *
	 * @param array<string, string> $vars WC query vars.
	 * @return array<string, string>
	 */
	public static function register_wc_query_vars( array $vars ): array {
		$cfg    = self::get_config();
		$gw_cfg = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_config() : array();
		if ( class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled() && 'yes' === ( $gw_cfg['show_account_tab'] ?? 'yes' ) ) {
			$vars[ self::GIFTS_ENDPOINT ] = self::GIFTS_ENDPOINT;
		}
		if ( class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && Price_Drop_Wishlist::is_enabled() ) {
			$vars[ self::ALERTS_ENDPOINT ] = self::ALERTS_ENDPOINT;
		}
		if ( 'yes' === ( $cfg['enable_widerruf'] ?? 'yes' ) ) {
			$vars[ self::WIDERRUF_EP ] = self::WIDERRUF_EP;
		}
		return $vars;
	}

	/**
	 * Flush rewrite rules automatically if needed when endpoints are missing or plugin upgrades.
	 */
	public static function maybe_flush_rewrite_rules(): void {
		$rules      = get_option( 'rewrite_rules' );
		$needs      = get_option( 'wsp_acc_rewrite_ver', '' ) !== WSP_VERSION;
		$cfg        = self::get_config();
		$gw_on      = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled();
		$wider_on   = ( 'yes' === ( $cfg['enable_widerruf'] ?? 'yes' ) );

		if ( ! $needs && is_array( $rules ) ) {
			$has_gifts = ! $gw_on;
			$has_wider = ! $wider_on;
			foreach ( array_keys( $rules ) as $rk ) {
				if ( false !== strpos( (string) $rk, self::GIFTS_ENDPOINT ) ) {
					$has_gifts = true;
				}
				if ( false !== strpos( (string) $rk, self::WIDERRUF_EP ) ) {
					$has_wider = true;
				}
			}
			if ( ! $has_gifts || ! $has_wider ) {
				$needs = true;
			}
		}

		if ( $needs ) {
			self::register_endpoints();
			flush_rewrite_rules( false );
			update_option( 'wsp_acc_rewrite_ver', WSP_VERSION, false );
		}
	}

	/**
	 * Polylang-safe URL rescue when visiting `/de/mein-konto/wsp-gifts/` or `/fr/mon-compte/wsp-gifts/`.
	 *
	 * @param \WP $wp WordPress request instance.
	 */
	public static function rescue_account_subpage_request( $wp ): void {
		if ( is_admin() || ! is_object( $wp ) || ! function_exists( 'wc_get_page_id' ) ) {
			return;
		}
		$req_path = trim( (string) parse_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		if ( '' === $req_path ) {
			return;
		}
		$matched_ep = '';
		foreach ( array( self::GIFTS_ENDPOINT, self::ALERTS_ENDPOINT, self::WIDERRUF_EP ) as $ep ) {
			if ( $req_path === $ep || substr( $req_path, -strlen( '/' . $ep ) ) === '/' . $ep ) {
				$matched_ep = $ep;
				break;
			}
		}
		if ( '' === $matched_ep ) {
			return;
		}
		$acc_id = (int) wc_get_page_id( 'myaccount' );
		if ( $acc_id > 0 && function_exists( 'pll_get_post' ) ) {
			$tr = (int) pll_get_post( $acc_id );
			if ( $tr > 0 ) {
				$acc_id = $tr;
			}
		}
		if ( $acc_id > 0 ) {
			$wp->query_vars['page_id']     = $acc_id;
			$wp->query_vars[ $matched_ep ] = '';
			unset( $wp->query_vars['error'], $wp->query_vars['pagename'], $wp->query_vars['name'], $wp->query_vars['attachment'] );
		}
	}

	/**
	 * Template-redirect 404 rescue for `wsp-gifts` / `widerruf` URLs.
	 */
	public static function rescue_account_subpage_404(): void {
		if ( is_admin() || ! is_404() || ! function_exists( 'wc_get_page_id' ) ) {
			return;
		}
		$req_path = trim( (string) parse_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' );
		$matched  = '';
		foreach ( array( self::GIFTS_ENDPOINT, self::ALERTS_ENDPOINT, self::WIDERRUF_EP ) as $ep ) {
			if ( $req_path === $ep || substr( $req_path, -strlen( '/' . $ep ) ) === '/' . $ep ) {
				$matched = $ep;
				break;
			}
		}
		if ( '' === $matched ) {
			return;
		}
		$acc_id = (int) wc_get_page_id( 'myaccount' );
		if ( $acc_id > 0 && function_exists( 'pll_get_post' ) ) {
			$tr = (int) pll_get_post( $acc_id );
			if ( $tr > 0 ) {
				$acc_id = $tr;
			}
		}
		if ( $acc_id <= 0 ) {
			return;
		}
		global $wp_query, $wp;
		status_header( 200 );
		$wp_query->is_404      = false;
		$wp_query->is_page     = true;
		$wp_query->is_singular = true;
		$wp_query->set( 'page_id', $acc_id );
		$wp_query->set( $matched, '' );
		$wp_query->queried_object    = get_post( $acc_id );
		$wp_query->queried_object_id = $acc_id;
		$wp_query->posts             = $wp_query->queried_object ? array( $wp_query->queried_object ) : array();
		$wp_query->post_count        = count( $wp_query->posts );
		if ( is_object( $wp ) ) {
			$wp->query_vars[ $matched ] = '';
		}
		set_query_var( $matched, '' );
	}

	/**
	 * Inject `wsp-gifts` and `widerruf` cleanly into WooCommerce My Account menu items.
	 *
	 * @param array<string, string> $items Existing items.
	 * @return array<string, string>
	 */
	public static function filter_account_menu_items( array $items ): array {
		$cfg    = self::get_config();
		$gw_cfg = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_config() : array();
		$lang   = Polylang_Compat::current_lang();

		$add_gifts    = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled() && 'yes' === ( $gw_cfg['show_account_tab'] ?? 'yes' );
		$add_alerts   = class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && Price_Drop_Wishlist::is_enabled();
		$add_widerruf = 'yes' === ( $cfg['enable_widerruf'] ?? 'yes' );

		$logout = $items['customer-logout'] ?? null;
		unset( $items[ self::GIFTS_ENDPOINT ], $items[ self::ALERTS_ENDPOINT ], $items[ self::WIDERRUF_EP ], $items['customer-logout'] );

		if ( $add_gifts ) {
			$items[ self::GIFTS_ENDPOINT ] = self::i18n( 'tab_gifts', $lang );
		}
		if ( $add_alerts ) {
			$items[ self::ALERTS_ENDPOINT ] = self::i18n( 'tab_price_alerts', $lang );
		}
		if ( $add_widerruf ) {
			$items[ self::WIDERRUF_EP ] = self::i18n( 'tab_widerruf', $lang );
		}
		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}
		return $items;
	}

	/**
	 * Suppress green/blue notices on My Account page (errors remain visible).
	 */
	public static function maybe_suppress_account_notices(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['hide_info_notices'] ?? 'yes' ) ) {
			return;
		}
		if ( function_exists( 'is_account_page' ) && is_account_page() ) {
			add_filter(
				'woocommerce_notice_types',
				static function ( $types ) {
					return array_values( array_diff( (array) $types, array( 'success', 'notice' ) ) );
				}
			);
		}
	}

	/**
	 * Multilingual UI dictionary (DE / FR / FA / EN) integrated with Polylang.
	 *
	 * @param string      $key  Translation key.
	 * @param string|null $lang Optional short language code.
	 */
	public static function i18n( string $key, ?string $lang = null ): string {
		$l = $lang ? strtolower( substr( $lang, 0, 2 ) ) : Polylang_Compat::current_lang();
		if ( ! in_array( $l, array( 'de', 'fr', 'fa', 'en' ), true ) ) {
			$l = 'en';
		}

		static $dict = array(
			'welcome'             => array( 'de' => 'Willkommen zurück', 'fr' => 'Bienvenue', 'fa' => 'خوش آمدید', 'en' => 'Welcome back' ),
			'customer'            => array( 'de' => 'Exklusivkunde', 'fr' => 'Client Privilège', 'fa' => 'مشتری ویژه', 'en' => 'Privilege Member' ),
			'total_orders'        => array( 'de' => 'Bestellungen', 'fr' => 'Commandes', 'fa' => 'کل سفارش‌ها', 'en' => 'Orders' ),
			'pending_orders'      => array( 'de' => 'In Bearbeitung', 'fr' => 'En cours', 'fa' => 'در حال پردازش', 'en' => 'In Progress' ),
			'wishlist_items'      => array( 'de' => 'Wunschliste', 'fr' => 'Favoris', 'fa' => 'علاقه‌مندی‌ها', 'en' => 'Wishlist' ),
			'loyalty_points'      => array( 'de' => 'Treuepunkte', 'fr' => 'Points Fidélité', 'fa' => 'امتیاز وفاداری', 'en' => 'Loyalty Points' ),
			'tab_dashboard'       => array( 'de' => 'Übersicht', 'fr' => 'Tableau de bord', 'fa' => 'پیشخوان', 'en' => 'Dashboard' ),
			'tab_orders'          => array( 'de' => 'Bestellungen', 'fr' => 'Commandes', 'fa' => 'سفارش‌ها', 'en' => 'Orders' ),
			'tab_gifts'           => array( 'de' => 'Geschenke & Boxen', 'fr' => 'Cadeaux & Coffrets', 'fa' => 'هدیه و بسته‌بندی', 'en' => 'Gifts & Wrapping' ),
			'tab_price_alerts'    => array( 'de' => 'Preisalarme & Favoriten', 'fr' => 'Alertes prix & Favoris', 'fa' => 'هشدار قیمت و علاقه‌مندی‌ها', 'en' => 'Price Alerts & Wishlist' ),
			'tab_downloads'       => array( 'de' => 'Downloads', 'fr' => 'Téléchargements', 'fa' => 'دانلودها', 'en' => 'Downloads' ),
			'tab_addresses'       => array( 'de' => 'Adressen', 'fr' => 'Adresses', 'fa' => 'آدرس‌ها', 'en' => 'Addresses' ),
			'tab_account'         => array( 'de' => 'Kontodetails', 'fr' => 'Détails du compte', 'fa' => 'جزئیات حساب', 'en' => 'Account Details' ),
			'tab_wishlist'        => array( 'de' => 'Wunschliste', 'fr' => 'Liste d\'envies', 'fa' => 'علاقه‌مندی‌ها', 'en' => 'Wishlist' ),
			'tab_widerruf'        => array( 'de' => 'Widerruf / Rückgabe', 'fr' => 'Rétractation / Retours', 'fa' => 'مرجوعی و انصراف', 'en' => 'Returns & Withdrawal' ),
			'tab_logout'          => array( 'de' => 'Abmelden', 'fr' => 'Déconnexion', 'fa' => 'خروج', 'en' => 'Log out' ),
			'nav_menu'            => array( 'de' => 'Kontomenü', 'fr' => 'Menu du compte', 'fa' => 'منوی حساب کاربری', 'en' => 'Account Menu' ),
			'recent_orders'       => array( 'de' => 'Letzte Bestellungen', 'fr' => 'Commandes récentes', 'fa' => 'سفارش‌های اخیر', 'en' => 'Recent Orders' ),
			'view_all_orders'     => array( 'de' => 'Alle anzeigen', 'fr' => 'Tout voir', 'fa' => 'مشاهده همه', 'en' => 'View all' ),
			'no_orders'           => array( 'de' => 'Sie haben bisher noch keine Bestellung aufgegeben.', 'fr' => 'Vous n\'avez pas encore passé de commande.', 'fa' => 'شما هنوز سفارشی ثبت نکرده‌اید.', 'en' => 'You have not placed any orders yet.' ),
			'billing_address'     => array( 'de' => 'Rechnungsadresse', 'fr' => 'Adresse de facturation', 'fa' => 'آدرس صورتحساب', 'en' => 'Billing Address' ),
			'shipping_address'    => array( 'de' => 'Lieferadresse', 'fr' => 'Adresse de livraison', 'fa' => 'آدرس ارسال', 'en' => 'Shipping Address' ),
			'edit_address'        => array( 'de' => 'Bearbeiten', 'fr' => 'Modifier', 'fa' => 'ویرایش', 'en' => 'Edit' ),
			'not_set'             => array( 'de' => 'Noch keine Adresse hinterlegt.', 'fr' => 'Aucune adresse enregistrée.', 'fa' => 'آدرسی ثبت نشده است.', 'en' => 'No address saved yet.' ),
			'vip_badge'           => array( 'de' => 'Privilege Atelier Club', 'fr' => 'Club Privilège Atelier', 'fa' => 'باشگاه مشتریان ویژه', 'en' => 'Privilege Atelier Club' ),
			'vip_desc'            => array(
				'de' => 'Genießen Sie exklusiven VIP-Service, exklusive Gutscheine & priorisierte Lieferung.',
				'fr' => 'Profitez d\'un service VIP exclusif, de codes privilèges et d\'une expédition prioritaire.',
				'fa' => 'از خدمات VIP، امتیاز وفاداری، بسته‌بندی هدیه اختصاصی و ارسال اولویت‌دار بهره‌مند شوید.',
				'en' => 'Enjoy exclusive VIP service, reward vouchers, and prioritized shipping on every piece.',
			),
			'back_to_orders'      => array( 'de' => 'Zurück zu den Bestellungen', 'fr' => 'Retour aux commandes', 'fa' => 'بازگشت به سفارش‌ها', 'en' => 'Back to Orders' ),
			'order_title'         => array( 'de' => 'Bestelldetails', 'fr' => 'Détails de la commande', 'fa' => 'جزئیات سفارش', 'en' => 'Order Details' ),
			'col_order'           => array( 'de' => 'Bestellung', 'fr' => 'Commande', 'fa' => 'سفارش', 'en' => 'Order' ),
			'col_date'            => array( 'de' => 'Datum', 'fr' => 'Date', 'fa' => 'تاریخ', 'en' => 'Date' ),
			'col_status'          => array( 'de' => 'Status', 'fr' => 'Statut', 'fa' => 'وضعیت', 'en' => 'Status' ),
			'col_total'           => array( 'de' => 'Gesamtsumme', 'fr' => 'Total', 'fa' => 'مبلغ کل', 'en' => 'Total' ),
			'col_actions'         => array( 'de' => 'Aktionen', 'fr' => 'Actions', 'fa' => 'عملیات', 'en' => 'Actions' ),
			'order_error'         => array( 'de' => 'Bestellung nicht gefunden oder Zugriff verweigert.', 'fr' => 'Commande introuvable ou accès refusé.', 'fa' => 'سفارش یافت نشد یا دسترسی مجاز نیست.', 'en' => 'Order not found or access denied.' ),
			'gift_badge'          => array( 'de' => 'Geschenk', 'fr' => 'Cadeau', 'fa' => 'هدیه', 'en' => 'Gift' ),
			'coupons_title'       => array( 'de' => 'Ihre Gutscheine & Prämien', 'fr' => 'Vos codes promo & bons', 'fa' => 'کدهای تخفیف و بن‌های شما', 'en' => 'Your Coupons & Vouchers' ),
			'coupons_sub'         => array( 'de' => 'Code kopieren oder mit einem Klick im Warenkorb anwenden.', 'fr' => 'Copiez le code ou appliquez-le au panier en un clic.', 'fa' => 'کد را کپی کنید یا با یک کلیک روی سبد خرید اعمال نمایید.', 'en' => 'Copy a code or apply it straight to your cart in one click.' ),
			'coupon_active'       => array( 'de' => '%d aktiv', 'fr' => '%d actif(s)', 'fa' => '%d فعال', 'en' => '%d active' ),
			'coupon_used_count'   => array( 'de' => '%d eingelöst', 'fr' => '%d utilisé(s)', 'fa' => '%d مصرف‌شده', 'en' => '%d used' ),
			'coupon_copy'         => array( 'de' => 'Kopieren', 'fr' => 'Copier', 'fa' => 'کپی', 'en' => 'Copy' ),
				'coupon_copied'       => array( 'de' => 'Kopiert', 'fr' => 'Copié', 'fa' => 'کپی شد', 'en' => 'Copied' ),
			'coupon_apply'        => array( 'de' => 'Im Warenkorb einlösen', 'fr' => 'Appliquer au panier', 'fa' => 'اعمال به سبد خرید', 'en' => 'Apply to Cart' ),
			'coupon_shop'         => array( 'de' => 'Zum Shop', 'fr' => 'Boutique', 'fa' => 'فروشگاه', 'en' => 'Shop Now' ),
			'coupon_discount'     => array( 'de' => 'Rabatt', 'fr' => 'Remise', 'fa' => 'تخفیف', 'en' => 'Off' ),
			'coupon_free'         => array( 'de' => 'Gratis', 'fr' => 'Offert', 'fa' => 'رایگان', 'en' => 'Free' ),
			'coupon_free_sub'     => array( 'de' => 'Versand', 'fr' => 'Livraison', 'fa' => 'ارسال', 'en' => 'Shipping' ),
			'coupon_free_chip'    => array( 'de' => 'Inkl. Gratisversand', 'fr' => 'Livraison offerte', 'fa' => 'ارسال رایگان', 'en' => 'Free shipping incl.' ),
			'coupon_valid_until'  => array( 'de' => 'Gültig bis %s', 'fr' => 'Valable jusqu\'au %s', 'fa' => 'معتبر تا %s', 'en' => 'Valid until %s' ),
			'coupon_expires_soon' => array( 'de' => 'Läuft bald ab', 'fr' => 'Expire bientôt', 'fa' => 'نزدیک به انقضا', 'en' => 'Expires soon' ),
			'coupon_min'          => array( 'de' => 'Ab %s', 'fr' => 'Dès %s', 'fa' => 'حداقل خرید %s', 'en' => 'Min. %s' ),
			'coupon_single'       => array( 'de' => 'Einmalig', 'fr' => 'Usage unique', 'fa' => 'یک‌بار مصرف', 'en' => 'Single use' ),
			'coupon_uses_left'    => array( 'de' => 'Noch %d×', 'fr' => '%d restants', 'fa' => '%d بار مانده', 'en' => '%d left' ),
			'coupon_only_left'    => array( 'de' => 'Nur noch %d', 'fr' => 'Plus que %d', 'fa' => 'فقط %d عدد مانده', 'en' => 'Only %d left' ),
			'coupon_products'     => array( 'de' => 'Ausgewählte Artikel', 'fr' => 'Articles sélectionnés', 'fa' => 'محصولات منتخب', 'en' => 'Selected items' ),
			'coupon_used_title'   => array( 'de' => 'Bereits eingelöste Codes', 'fr' => 'Codes déjà utilisés', 'fa' => 'کدهای استفاده‌شده', 'en' => 'Previously Used Coupons' ),
			'coupon_redeemed'     => array( 'de' => 'Eingelöst', 'fr' => 'Utilisé', 'fa' => 'استفاده شده', 'en' => 'Redeemed' ),
			'coupon_used_hint'    => array( 'de' => 'Dieser Code wurde bereits eingelöst.', 'fr' => 'Ce code a déjà été utilisé.', 'fa' => 'این کد قبلاً استفاده شده است.', 'en' => 'This code has already been redeemed.' ),
			'coupon_no_active'    => array( 'de' => 'Aktuell sind keine aktiven Gutscheine verfügbar.', 'fr' => 'Aucun code promo actif pour le moment.', 'fa' => 'در حال حاضر کد تخفیف فعالی موجود نیست.', 'en' => 'No active coupons available right now.' ),
			'widerruf_heading'    => array( 'de' => 'Widerruf und Rückgabe', 'fr' => 'Rétractation et retours', 'fa' => 'درخواست مرجوعی و انصراف', 'en' => 'Returns & Withdrawal' ),
			'widerruf_desc'       => array( 'de' => 'Verwenden Sie das folgende Formular, um Ihren Widerruf oder Ihre Rückgabe einzureichen.', 'fr' => 'Utilisez le formulaire ci-dessous pour envoyer votre demande de rétractation ou de retour.', 'fa' => 'برای ثبت درخواست مرجوعی یا انصراف از فرم زیر استفاده کنید.', 'en' => 'Use the form below to submit your return or withdrawal request.' ),
			'widerruf_action'     => array( 'de' => 'Widerruf', 'fr' => 'Rétractation', 'fa' => 'مرجوعی', 'en' => 'Return' ),
		);

		return $dict[ $key ][ $l ] ?? ( $dict[ $key ]['en'] ?? '' );
	}

	/**
	 * Inline crisp SVG icon library.
	 */
	public static function icon( string $name ): string {
		switch ( $name ) {
			case 'dashboard':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="3" width="7" height="7" rx="1.5"></rect><rect x="14" y="14" width="7" height="7" rx="1.5"></rect><rect x="3" y="14" width="7" height="7" rx="1.5"></rect></svg>';
			case 'orders':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"></path><path d="M3 6h18"></path><path d="M16 10a4 4 0 0 1-8 0"></path></svg>';
			case 'loyalty':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
			case 'gifts':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5" rx="1"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>';
			case 'downloads':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>';
			case 'addresses':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"></path><circle cx="12" cy="10" r="3"></circle></svg>';
			case 'account':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>';
			case 'wishlist':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>';
			case 'withdraw':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>';
			case 'extra':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>';
			case 'logout':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>';
			case 'gem':
				return '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><polygon points="6 3 18 3 22 9 12 22 2 9"></polygon><line x1="12" y1="22" x2="6" y2="9"></line><line x1="12" y1="22" x2="18" y2="9"></line><line x1="2" y1="9" x2="22" y2="9"></line></svg>';
			case 'back':
				return '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>';
			case 'copy':
				return '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg>';
			case 'ticket':
				return '<svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2Z"></path><path d="M13 5v2"></path><path d="M13 17v2"></path><path d="M13 11v2"></path></svg>';
			case 'check':
				return '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="8 12.5 11 15.5 16 9"></polyline></svg>';
			case 'sparkle':
				return '<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2l2.4 6.6L21 11l-6.6 2.4L12 20l-2.4-6.6L3 11l6.6-2.4z"></path></svg>';
			case 'clock':
				return '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>';
			case 'bell':
				return '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>';
			default:
				return '';
		}
	}

	/**
	 * Collect extra plugin endpoints from WooCommerce My Account menu (excluding built-in & loyalty/gifts tabs).
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_extra_account_items(): array {
		if ( ! function_exists( 'wc_get_account_menu_items' ) ) {
			return array();
		}

		$known = array(
			'dashboard',
			'orders',
			'view-order',
			'downloads',
			'edit-address',
			'edit-account',
			'customer-logout',
			'wishlist',
			'loyalty-points',
			self::GIFTS_ENDPOINT,
			self::ALERTS_ENDPOINT,
		);
		$qvars = ( function_exists( 'WC' ) && WC()->query ) ? WC()->query->get_query_vars() : array();
		$extra = array();

		foreach ( wc_get_account_menu_items() as $endpoint => $label ) {
			if ( in_array( $endpoint, $known, true ) || false !== strpos( (string) $endpoint, 'wishlist' ) ) {
				continue;
			}
			$icon    = preg_match( '/withdraw|widerruf|retract|return/i', (string) $endpoint ) ? 'withdraw' : 'extra';
			$extra[] = array(
				'endpoint' => $endpoint,
				'label'    => wp_strip_all_tags( (string) $label ),
				'url'      => wc_get_account_endpoint_url( $endpoint ),
				'icon'     => $icon,
				'ajax'     => isset( $qvars[ $endpoint ] ) && self::WIDERRUF_EP !== $endpoint,
			);
		}

		return apply_filters( 'likadeo_extra_account_items', $extra );
	}

	/**
	 * Render Gift Studio endpoint inside My Account (`wsp-gifts`).
	 */
	public static function render_gifts_endpoint(): void {
		if ( ! is_user_logged_in() ) {
			echo '<p>' . esc_html__( 'Please sign in to view your Gift Orders & Luxury Gift Boxes.', 'wsp-elementor-product' ) . '</p>';
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ) {
			Gift_Wrapping::render_account_gifts_portal( get_current_user_id() );
		}
	}

	/**
	 * Render Easy Return (`widerruf`) endpoint inside My Account.
	 */
	public static function render_widerruf_endpoint(): void {
		$lang = Polylang_Compat::current_lang();
		$cfg  = self::get_config();
		?>
		<section class="wsp-acc-widerruf">
			<div class="wsp-acc-pane-head">
				<div>
					<h2><?php echo esc_html( self::i18n( 'widerruf_heading', $lang ) ); ?></h2>
					<p><?php echo esc_html( self::i18n( 'widerruf_desc', $lang ) ); ?></p>
				</div>
			</div>
			<?php
			$sc_raw = trim( (string) ( $cfg['return_shortcode'] ?? '[withbuea_form]' ) );
			$sc_tag = '';
			if ( preg_match( '/^\[([a-zA-Z0-9_-]+)/', $sc_raw, $m ) ) {
				$sc_tag = $m[1];
			}
			if ( '' !== $sc_tag && shortcode_exists( $sc_tag ) ) {
				echo do_shortcode( $sc_raw ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			} else {
				$custom_url = trim( (string) ( $cfg['return_custom_url'] ?? '' ) );
				$policy_url = $custom_url;
				if ( '' === $policy_url && class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ) {
					$sp         = Environment_Detector::get_store_pages();
					$policy_url = ! empty( $sp['terms']['url'] ) ? $sp['terms']['url'] : ( $sp['privacy']['url'] ?? '' );
				}
				$support_email = sanitize_email( (string) get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ) );
				$store_name    = class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ? Environment_Detector::get_store_name() : get_bloginfo( 'name' );
				?>
				<div class="wsp-acc-section-card" style="padding:20px 24px;">
					<p style="margin:0 0 12px;">
						<?php
						printf(
							/* translators: 1: store name, 2: support email */
							esc_html__( 'Need to request a return or exchange with %1$s? Contact our customer care team at %2$s with your order number.', 'wsp-elementor-product' ),
							esc_html( $store_name ),
							'<a href="mailto:' . esc_attr( $support_email ) . '">' . esc_html( $support_email ) . '</a>'
						);
						?>
					</p>
					<div style="display:flex;gap:10px;flex-wrap:wrap;">
						<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>" class="wsp-acc-pill-btn wsp-acc-tab-trigger" data-endpoint="orders"><?php echo esc_html( self::i18n( 'tab_orders', $lang ) ); ?></a>
						<?php if ( '' !== $policy_url ) : ?>
							<a href="<?php echo esc_url( $policy_url ); ?>" target="_blank" class="wsp-acc-pill-btn is-outline"><?php esc_html_e( 'View Return Policy', 'wsp-elementor-product' ); ?></a>
						<?php endif; ?>
					</div>
				</div>
				<?php
			}
			?>
		</section>
		<?php
	}

	/**
	 * Add Widerruf order-row action.
	 *
	 * @param array<string, array<string, string>> $actions Order actions.
	 * @param \WC_Order                            $order   Order object.
	 * @return array<string, array<string, string>>
	 */
	public static function add_widerruf_order_action( array $actions, $order ): array {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_widerruf'] ?? 'yes' ) || ! ( $order instanceof \WC_Order ) ) {
			return $actions;
		}
		$actions['likadeo-widerruf'] = array(
			'url'  => $order->get_view_order_url(),
			'name' => self::i18n( 'widerruf_action' ),
		);
		return $actions;
	}

	/**
	 * Active languages for coupon badge translation fields.
	 *
	 * @return array<string, string>
	 */
	private static function get_coupon_badge_langs(): array {
		$site_def = strtolower( substr( (string) get_locale(), 0, 2 ) );
		$def      = function_exists( 'pll_default_language' ) ? strtolower( (string) pll_default_language( 'slug' ) ) : ( '' !== $site_def ? $site_def : 'en' );
		$langs    = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$slugs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
			$names = (array) pll_languages_list( array( 'fields' => 'name' ) );
			foreach ( $slugs as $i => $slug ) {
				$slug = strtolower( (string) $slug );
				if ( $slug !== $def ) {
					$langs[ $slug ] = $names[ $i ] ?? strtoupper( $slug );
				}
			}
		}
		if ( empty( $langs ) ) {
			$langs = array(
				'en' => 'English',
				'de' => 'Deutsch',
				'fr' => 'Français',
				'fa' => 'فارسی',
			);
			unset( $langs[ $def ] );
		}
		return $langs;
	}

	/**
	 * Render per-language badge translation inputs on WooCommerce Coupon edit screen.
	 */
	public static function render_coupon_badge_fields(): void {
		echo '<div class="options_group">';
		foreach ( self::get_coupon_badge_langs() as $slug => $name ) {
			if ( function_exists( 'woocommerce_wp_text_input' ) ) {
				woocommerce_wp_text_input(
					array(
						'id'          => '_likadeo_badge_' . $slug,
						'label'       => sprintf( 'Account Badge (%s)', $name ),
						'description' => __( 'Optional translated label shown on this coupon inside the customer Account Wallet.', 'wsp-elementor-product' ),
						'desc_tip'    => true,
						'placeholder' => 'e.g. Pour votre premier achat',
					)
				);
			}
		}
		echo '</div>';
	}

	/**
	 * Save coupon badge translation meta.
	 *
	 * @param int $post_id Coupon post ID.
	 */
	public static function save_coupon_badge_fields( int $post_id ): void {
		foreach ( array_keys( self::get_coupon_badge_langs() ) as $slug ) {
			$key = '_likadeo_badge_' . $slug;
			if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				update_post_meta( $post_id, $key, sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			}
		}
		self::flush_coupon_cache();
	}

	/**
	 * Normalize text for glossary lookup.
	 */
	private static function normalize_badge_text( string $s ): string {
		$s = wp_strip_all_tags( $s );
		$s = function_exists( 'mb_strtolower' ) ? mb_strtolower( $s, 'UTF-8' ) : strtolower( $s );
		$s = (string) preg_replace( '/[\-_\x{2013}\x{2014}]+/u', ' ', $s );
		$s = (string) preg_replace( '/[^\p{L}\p{N}\s]+/u', '', $s );
		return trim( (string) preg_replace( '/\s+/u', ' ', $s ) );
	}

	/**
	 * Built-in coupon badge glossary across DE -> FR / FA / EN.
	 *
	 * @return array<string, string>
	 */
	private static function badge_glossary( string $lang ): array {
		static $maps = array();
		if ( isset( $maps[ $lang ] ) ) {
			return $maps[ $lang ];
		}
		$raw = array(
			'fr' => array(
				'Erstkauf'                  => 'Premier achat',
				'Erster Einkauf'            => 'Premier achat',
				'Für Ihren ersten Einkauf'  => 'Pour votre premier achat',
				'Erste Bestellung'          => 'Première commande',
				'Willkommen'                => 'Bienvenue',
				'Willkommensrabatt'         => 'Offre de bienvenue',
				'Treuebonus'                => 'Bonus fidélité',
				'Treuerabatt'               => 'Remise fidélité',
				'Treue-Gutschein'           => 'Bon Fidélité',
				'VIP'                       => 'VIP',
				'VIP Rabatt'                => 'Remise VIP',
				'Gratisversand'             => 'Livraison offerte',
				'Versandkostenfrei'         => 'Livraison offerte',
				'Geburtstag'                => 'Anniversaire',
				'Sonderangebot'             => 'Offre spéciale',
			),
			'fa' => array(
				'Erstkauf'                  => 'خرید اول',
				'Erster Einkauf'            => 'خرید اول',
				'Willkommen'                => 'خوش‌آمدید',
				'Willkommensrabatt'         => 'تخفیف خوش‌آمدگویی',
				'Treuebonus'                => 'پاداش وفاداری',
				'Treue-Gutschein'           => 'کد تخفیف وفاداری',
				'VIP'                       => 'مشتری VIP',
				'Gratisversand'             => 'ارسال رایگان',
				'Geburtstag'                => 'هدیه تولد',
				'Sonderangebot'             => 'پیشنهاد ویژه',
			),
			'en' => array(
				'Erstkauf'                  => 'First Purchase',
				'Erster Einkauf'            => 'First Purchase',
				'Willkommen'                => 'Welcome Gift',
				'Willkommensrabatt'         => 'Welcome Offer',
				'Treuebonus'                => 'Loyalty Bonus',
				'Treue-Gutschein'           => 'Loyalty Voucher',
				'Gratisversand'             => 'Free Shipping',
				'Geburtstag'                => 'Birthday Gift',
				'Sonderangebot'             => 'Special Offer',
			),
		);
		$raw = apply_filters( 'likadeo_badge_glossary', $raw );
		$map = array();
		if ( ! empty( $raw[ $lang ] ) && is_array( $raw[ $lang ] ) ) {
			foreach ( $raw[ $lang ] as $src => $tr ) {
				$map[ self::normalize_badge_text( (string) $src ) ] = (string) $tr;
			}
		}
		$maps[ $lang ] = $map;
		return $map;
	}

	/**
	 * Resolve localized coupon badge label.
	 */
	private static function coupon_badge_text( int $coupon_id, string $text, string $lang ): string {
		$text = trim( $text );
		if ( '' === $text ) {
			return '';
		}
		$lang     = strtolower( substr( $lang, 0, 2 ) );
		$site_def = strtolower( substr( (string) get_locale(), 0, 2 ) );
		$def      = function_exists( 'pll_default_language' ) ? strtolower( (string) pll_default_language( 'slug' ) ) : ( '' !== $site_def ? $site_def : 'en' );

		$manual = trim( (string) get_post_meta( $coupon_id, '_likadeo_badge_' . $lang, true ) );
		if ( '' !== $manual ) {
			return (string) apply_filters( 'likadeo_coupon_badge_text', $manual, $coupon_id, $lang );
		}

		if ( $lang !== $def ) {
			$pre = apply_filters( 'likadeo_coupon_badge_translate', null, $text, $lang );
			if ( is_string( $pre ) && '' !== trim( $pre ) ) {
				$text = trim( $pre );
			} else {
				$map  = self::badge_glossary( $lang );
				$norm = self::normalize_badge_text( $text );
				if ( isset( $map[ $norm ] ) ) {
					$text = $map[ $norm ];
				}
			}
		}
		return (string) apply_filters( 'likadeo_coupon_badge_text', $text, $coupon_id, $lang );
	}

	/**
	 * Check email restriction wildcard patterns.
	 *
	 * @param string[] $user_emails  User billing/account emails.
	 * @param string[] $restrictions Coupon email restrictions.
	 */
	private static function email_allowed( array $user_emails, array $restrictions ): bool {
		foreach ( $restrictions as $r ) {
			$r = strtolower( trim( (string) $r ) );
			if ( '' === $r ) {
				continue;
			}
			$rx = '/^' . str_replace( '\*', '.*', preg_quote( $r, '/' ) ) . '$/';
			foreach ( $user_emails as $email ) {
				if ( preg_match( $rx, $email ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Collect active & used WooCommerce coupons/vouchers visible to this customer.
	 *
	 * @return array{active: array<int, array<string, mixed>>, used: array<int, array<string, mixed>>}
	 */
	public static function get_customer_coupons( int $user_id, string $lang = 'de' ): array {
		$result    = array( 'active' => array(), 'used' => array() );
		$cache_ttl = (int) apply_filters( 'likadeo_coupon_cache_ttl', 60 );
		$cache_key = 'lkd_cpn_' . md5( $user_id . '|' . $lang );

		if ( $cache_ttl > 0 ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) && isset( $cached['active'], $cached['used'] ) ) {
				return $cached;
			}
		}

		$user = get_userdata( $user_id );
		if ( ! $user || ! class_exists( 'WC_Coupon' ) ) {
			return $result;
		}

		$emails = array_values(
			array_filter(
				array_unique(
					array(
						strtolower( (string) $user->user_email ),
						strtolower( (string) get_user_meta( $user_id, 'billing_email', true ) ),
					)
				)
			)
		);

		$coupon_ids = get_posts(
			array(
				'post_type'      => 'shop_coupon',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
				'no_found_rows'  => true,
			)
		);

		$now     = time();
		$hide_rx = '/\[(hidden|verstecken|cache)\]/i';

		foreach ( $coupon_ids as $cid ) {
			try {
				$c = new \WC_Coupon( $cid );
				if ( ! $c->get_id() ) {
					continue;
				}
				$desc = (string) $c->get_description();
				if ( preg_match( $hide_rx, $desc ) ) {
					continue;
				}
				if ( ! apply_filters( 'likadeo_coupon_visible', true, $c, $user_id ) ) {
					continue;
				}
				$restr = array_filter( (array) $c->get_email_restrictions() );
				if ( $restr && ! self::email_allowed( $emails, $restr ) ) {
					continue;
				}

				$exp     = $c->get_date_expires();
				$exp_ts  = $exp ? $exp->getTimestamp() : 0;
				$expired = $exp_ts && $exp_ts < $now;

				$limit    = (int) $c->get_usage_limit();
				$count    = (int) $c->get_usage_count();
				$per_user = (int) $c->get_usage_limit_per_user();
				$my_uses  = 0;

				foreach ( (array) $c->get_used_by() as $u ) {
					$u = (string) $u;
					if ( $u === (string) $user_id || in_array( strtolower( $u ), $emails, true ) ) {
						$my_uses++;
					}
				}

				$exhausted = ( $limit > 0 && $count >= $limit );
				$user_done = ( $per_user > 0 && $my_uses >= $per_user );

				$item = array(
					'code'          => strtoupper( (string) $c->get_code() ),
					'badge'         => self::coupon_badge_text( $c->get_id(), trim( (string) preg_replace( $hide_rx, '', $desc ) ), $lang ),
					'type'          => (string) $c->get_discount_type(),
					'amount'        => (float) $c->get_amount(),
					'free_shipping' => (bool) $c->get_free_shipping(),
					'min'           => (float) $c->get_minimum_amount(),
					'expires'       => $exp_ts,
					'single'        => ( 1 === $per_user ) || ( 1 === $limit ),
					'uses_left'     => ( $per_user > 1 ) ? max( 0, $per_user - $my_uses ) : 0,
					'global_left'   => ( $limit > 0 ) ? max( 0, $limit - $count ) : 0,
					'restricted'    => ( ! empty( $c->get_product_ids() ) || ! empty( $c->get_product_categories() ) ),
					'is_loyalty'    => ( (int) $c->get_meta( '_wsp_loyalty_user_id', true ) === $user_id ),
				);

				if ( $my_uses > 0 && ( $user_done || $exhausted ) ) {
					$result['used'][] = $item;
				} elseif ( $expired || $exhausted || $user_done ) {
					continue;
				} else {
					$result['active'][] = $item;
				}
			} catch ( \Throwable $e ) {
				continue;
			}
		}

		usort(
			$result['active'],
			static function ( $a, $b ) {
				$ea = $a['expires'] ? $a['expires'] : PHP_INT_MAX;
				$eb = $b['expires'] ? $b['expires'] : PHP_INT_MAX;
				return $ea <=> $eb;
			}
		);

		if ( $cache_ttl > 0 ) {
			set_transient( $cache_key, $result, $cache_ttl );
		}

		return $result;
	}

	/**
	 * Hook callback wrapper to flush coupon cache.
	 */
	public static function flush_coupon_cache_hook(): void {
		self::flush_coupon_cache();
	}

	/**
	 * Delete cached coupon wallet transients.
	 */
	public static function flush_coupon_cache( int $user_id = 0 ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->esc_like( '_transient_lkd_cpn_' ) . '%',
				$wpdb->esc_like( '_transient_timeout_lkd_cpn_' ) . '%'
			)
		);
		foreach ( (array) $rows as $name ) {
			delete_option( (string) $name );
		}
		unset( $user_id );
	}

	/**
	 * AJAX: Apply any eligible coupon from Account Wallet directly to customer's cart.
	 */
	public static function ajax_apply_coupon(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		Polylang_Compat::maybe_reload_domain();

		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Please sign in first.', 'wsp-elementor-product' ) ), 401 );
		}

		$code = isset( $_POST['code'] ) ? sanitize_text_field( wp_unslash( $_POST['code'] ) ) : '';
		if ( '' === $code || ! function_exists( 'wc_get_coupon_id_by_code' ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid coupon code.', 'wsp-elementor-product' ) ), 400 );
		}

		$cid = wc_get_coupon_id_by_code( $code );
		if ( ! $cid ) {
			wp_send_json_error( array( 'message' => __( 'Coupon code not found.', 'wsp-elementor-product' ) ), 404 );
		}

		$user_id = get_current_user_id();
		$coupon  = new \WC_Coupon( $cid );
		$restr   = array_filter( (array) $coupon->get_email_restrictions() );
		if ( ! empty( $restr ) ) {
			$user   = get_userdata( $user_id );
			$emails = $user ? array_values(
				array_filter(
					array_unique(
						array(
							strtolower( (string) $user->user_email ),
							strtolower( (string) get_user_meta( $user_id, 'billing_email', true ) ),
						)
					)
				)
			) : array();
			if ( ! self::email_allowed( $emails, $restr ) ) {
				wp_send_json_error( array( 'message' => __( 'This coupon is restricted to another email account.', 'wsp-elementor-product' ) ), 403 );
			}
		}

		if ( function_exists( 'wc_load_cart' ) && ! WC()->cart ) {
			wc_load_cart();
		}
		if ( ! WC()->cart || WC()->cart->is_empty() ) {
			wp_send_json_error(
				array(
					'message' => __( 'Your cart is empty — code copied! Add an item to cart and paste at checkout.', 'wsp-elementor-product' ),
				),
				400
			);
		}

		$applied = WC()->cart->apply_coupon( $code );
		if ( ! $applied ) {
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$err = ! empty( $notices[0]['notice'] ) ? wp_strip_all_tags( (string) $notices[0]['notice'] ) : __( 'Coupon could not be applied to your current cart.', 'wsp-elementor-product' );
			wp_send_json_error( array( 'message' => $err ), 400 );
		}

		WC()->cart->calculate_totals();
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %s: coupon code */
					__( 'Coupon %s applied to your cart!', 'wsp-elementor-product' ),
					strtoupper( $code )
				),
				'cartUrl' => wc_get_cart_url(),
			)
		);
	}

	/**
	 * Render modern responsive Coupons & Vouchers Wallet.
	 */
	private static function render_coupons_section( string $lang ): void {
		if ( ! is_user_logged_in() || ! function_exists( 'wc_get_page_permalink' ) ) {
			return;
		}
		$data   = self::get_customer_coupons( get_current_user_id(), $lang );
		$active = $data['active'];
		$used   = $data['used'];
		if ( empty( $active ) && empty( $used ) ) {
			return;
		}

		$shop_url = wc_get_page_permalink( 'shop' );
		$soon_ts  = time() + 3 * DAY_IN_SECONDS;
		$date_fmt = get_option( 'date_format' );
		$copy_lbl = self::i18n( 'coupon_copy', $lang );
		$done_lbl = self::i18n( 'coupon_copied', $lang );
		?>
		<section class="wsp-cp-wallet" aria-label="<?php echo esc_attr( self::i18n( 'coupons_title', $lang ) ); ?>">
			<div class="wsp-cp-head">
				<div class="wsp-cp-head-left">
					<span class="wsp-cp-head-ico" aria-hidden="true"><?php echo self::icon( 'ticket' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div>
						<h3><?php echo esc_html( self::i18n( 'coupons_title', $lang ) ); ?></h3>
						<?php if ( ! empty( $active ) ) : ?>
							<p><?php echo esc_html( self::i18n( 'coupons_sub', $lang ) ); ?></p>
						<?php endif; ?>
					</div>
				</div>
				<div class="wsp-cp-pills">
					<?php if ( ! empty( $active ) ) : ?>
						<span class="wsp-cp-pill"><?php echo esc_html( sprintf( self::i18n( 'coupon_active', $lang ), count( $active ) ) ); ?></span>
					<?php endif; ?>
					<?php if ( ! empty( $used ) ) : ?>
						<span class="wsp-cp-pill is-muted"><?php echo esc_html( sprintf( self::i18n( 'coupon_used_count', $lang ), count( $used ) ) ); ?></span>
					<?php endif; ?>
				</div>
			</div>

			<div class="wsp-cp-feedback" data-wsp-acc-wallet-msg hidden></div>

			<?php if ( empty( $active ) ) : ?>
				<p class="wsp-cp-empty"><?php echo esc_html( self::i18n( 'coupon_no_active', $lang ) ); ?></p>
			<?php else : ?>
				<div class="wsp-cp-grid <?php echo 1 === count( $active ) ? 'is-single' : ''; ?>">
					<?php foreach ( $active as $cp ) : ?>
						<?php
						if ( $cp['amount'] > 0 ) {
							$val_num = 'percent' === $cp['type']
								? rtrim( rtrim( number_format( $cp['amount'], 2, '.', '' ), '0' ), '.' ) . '%'
								: html_entity_decode( wp_strip_all_tags( wc_price( $cp['amount'] ) ), ENT_QUOTES, 'UTF-8' );
							$val_sub = self::i18n( 'coupon_discount', $lang );
						} else {
							$val_num = self::i18n( 'coupon_free', $lang );
							$val_sub = self::i18n( 'coupon_free_sub', $lang );
						}
						$chips = array();
						if ( $cp['single'] ) {
							$chips[] = array( 'is-gold', self::i18n( 'coupon_single', $lang ), '' );
						}
						if ( $cp['uses_left'] > 0 ) {
							$chips[] = array( 'is-gold', sprintf( self::i18n( 'coupon_uses_left', $lang ), $cp['uses_left'] ), '' );
						}
						if ( $cp['global_left'] > 0 && $cp['global_left'] <= 10 ) {
							$chips[] = array( 'is-warn', sprintf( self::i18n( 'coupon_only_left', $lang ), $cp['global_left'] ), '' );
						}
						if ( $cp['expires'] ) {
							$date_txt = wp_date( $date_fmt, $cp['expires'] );
							if ( $cp['expires'] <= $soon_ts ) {
								$chips[] = array( 'is-warn', self::i18n( 'coupon_expires_soon', $lang ) . ' · ' . $date_txt, 'clock' );
							} else {
								$chips[] = array( '', sprintf( self::i18n( 'coupon_valid_until', $lang ), $date_txt ), '' );
							}
						}
						if ( $cp['min'] > 0 ) {
							$min_txt = html_entity_decode( wp_strip_all_tags( wc_price( $cp['min'] ) ), ENT_QUOTES, 'UTF-8' );
							$chips[] = array( '', sprintf( self::i18n( 'coupon_min', $lang ), $min_txt ), '' );
						}
						if ( $cp['free_shipping'] && $cp['amount'] > 0 ) {
							$chips[] = array( '', self::i18n( 'coupon_free_chip', $lang ), '' );
						}
						if ( $cp['restricted'] ) {
							$chips[] = array( '', self::i18n( 'coupon_products', $lang ), '' );
						}
						?>
						<article class="wsp-cp-card <?php echo ! empty( $cp['is_loyalty'] ) ? 'is-loyalty' : ''; ?>">
							<div class="wsp-cp-stub">
								<strong class="wsp-cp-val-num <?php echo strlen( $val_num ) > 6 ? 'is-long' : ''; ?>"><?php echo esc_html( $val_num ); ?></strong>
								<span class="wsp-cp-val-sub"><?php echo esc_html( $val_sub ); ?></span>
							</div>
							<div class="wsp-cp-body">
								<?php if ( ! empty( $cp['badge'] ) ) : ?>
									<span class="wsp-cp-badge" title="<?php echo esc_attr( $cp['badge'] ); ?>">
										<?php echo self::icon( 'sparkle' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( $cp['badge'] ); ?></span>
									</span>
								<?php endif; ?>

								<?php if ( ! empty( $chips ) ) : ?>
									<div class="wsp-cp-chips">
										<?php foreach ( $chips as $chip ) : ?>
											<span class="wsp-cp-chip <?php echo esc_attr( $chip[0] ); ?>">
												<?php echo $chip[2] ? self::icon( $chip[2] ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
												<?php echo esc_html( $chip[1] ); ?>
											</span>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>

								<button type="button" class="wsp-cp-code-btn" data-code="<?php echo esc_attr( $cp['code'] ); ?>" data-copied="<?php echo esc_attr( $done_lbl ); ?>">
									<span class="wsp-cp-code-txt"><?php echo esc_html( $cp['code'] ); ?></span>
									<span class="wsp-cp-copy-lbl"><?php echo self::icon( 'copy' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><em><?php echo esc_html( $copy_lbl ); ?></em></span>
								</button>

								<div class="wsp-cp-actions">
									<button type="button" class="wsp-cp-apply-btn" data-wsp-acc-apply-coupon="<?php echo esc_attr( $cp['code'] ); ?>">
										<?php echo esc_html( self::i18n( 'coupon_apply', $lang ) ); ?>
									</button>
									<a class="wsp-cp-shop-link" href="<?php echo esc_url( $shop_url ); ?>">
										<?php echo esc_html( self::i18n( 'coupon_shop', $lang ) ); ?> →
									</a>
								</div>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $used ) ) : ?>
				<details class="wsp-cp-used">
					<summary><?php echo esc_html( self::i18n( 'coupon_used_title', $lang ) ); ?> (<?php echo absint( count( $used ) ); ?>)</summary>
					<div class="wsp-cp-grid <?php echo 1 === count( $used ) ? 'is-single' : ''; ?>">
						<?php foreach ( $used as $cp ) : ?>
							<article class="wsp-cp-card is-used">
								<div class="wsp-cp-stub">
									<?php echo self::icon( 'check' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span class="wsp-cp-val-sub"><?php echo esc_html( self::i18n( 'coupon_redeemed', $lang ) ); ?></span>
								</div>
								<div class="wsp-cp-body">
									<span class="wsp-cp-used-pill"><?php echo esc_html( self::i18n( 'coupon_redeemed', $lang ) ); ?></span>
									<?php if ( ! empty( $cp['badge'] ) ) : ?>
										<span class="wsp-cp-badge"><?php echo esc_html( $cp['badge'] ); ?></span>
									<?php endif; ?>
									<div class="wsp-cp-code-static"><?php echo esc_html( $cp['code'] ); ?></div>
									<p class="wsp-cp-used-hint"><?php echo esc_html( self::i18n( 'coupon_used_hint', $lang ) ); ?></p>
								</div>
							</article>
						<?php endforeach; ?>
					</div>
				</details>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render View Order screen inside the Account Dashboard pane.
	 */
	public static function render_view_order_content( int $order_id, string $lang = '' ): void {
		if ( '' === $lang ) {
			$lang = Polylang_Compat::current_lang();
		}
		$order = wc_get_order( $order_id );
		if ( ! $order || ( $order->get_customer_id() !== get_current_user_id() && ! current_user_can( 'manage_woocommerce' ) ) ) {
			echo '<p class="woocommerce-error">' . esc_html( self::i18n( 'order_error', $lang ) ) . '</p>';
			return;
		}

		$orders_url   = wc_get_account_endpoint_url( 'orders' );
		$actions      = wc_get_account_orders_actions( $order );
		$pts_awarded  = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ? (int) $order->get_meta( Loyalty_Points::ORDER_AWARDED, true ) : 0;
		?>
		<div class="wsp-acc-view-order">
			<div class="wsp-acc-vo-topbar">
				<a href="<?php echo esc_url( $orders_url ); ?>" class="wsp-acc-back-btn wsp-acc-tab-trigger" data-endpoint="orders">
					<?php echo self::icon( 'back' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<span><?php echo esc_html( self::i18n( 'back_to_orders', $lang ) ); ?></span>
				</a>
				<?php if ( ! empty( $actions['invoice'] ) ) : ?>
					<a href="<?php echo esc_url( $actions['invoice']['url'] ); ?>" class="woocommerce-button button invoice wsp-acc-pill-btn" target="_blank" download>
						<?php echo esc_html( $actions['invoice']['name'] ); ?>
					</a>
				<?php endif; ?>
			</div>

			<div class="wsp-acc-vo-banner">
				<div>
					<span class="wsp-acc-vo-id">#<?php echo esc_html( $order->get_order_number() ); ?></span>
					<h3><?php echo esc_html( self::i18n( 'order_title', $lang ) ); ?></h3>
					<span class="wsp-acc-vo-date"><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></span>
				</div>
				<div class="wsp-acc-vo-badges">
					<?php if ( $pts_awarded > 0 ) : ?>
						<span class="wsp-acc-pts-chip"><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-1px;margin-inline-end:3px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>+<?php echo esc_html( number_format_i18n( $pts_awarded ) ); ?> <?php echo esc_html( self::i18n( 'loyalty_points', $lang ) ); ?></span>
					<?php endif; ?>
					<mark class="order-status status-<?php echo esc_attr( $order->get_status() ); ?>">
						<?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?>
					</mark>
				</div>
			</div>

			<?php
			if ( class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ) {
				Gift_Wrapping::render_order_gift_summary_box( $order );
			}
			?>

			<div class="wsp-acc-vo-details">
				<?php
				if ( has_action( 'woocommerce_account_view-order_endpoint' ) ) {
					do_action( 'woocommerce_account_view-order_endpoint', $order_id );
				} else {
					do_action( 'woocommerce_view_order', $order_id );
				}
				?>
			</div>
		</div>
		<?php
	}

	/**
	 * Render Dashboard Overview pane (`dashboard` tab).
	 *
	 * @param array<string, mixed> $opts Display toggles merged from Admin + Elementor.
	 */
	public static function render_overview_content( string $lang, array $opts = array() ): void {
		$user_id       = get_current_user_id();
		$lp_enabled    = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		$lp_cfg        = $lp_enabled ? Loyalty_Points::get_config() : array();
		$show_lp_card  = $lp_enabled && ( 'yes' === ( $lp_cfg['show_dashboard_card'] ?? 'yes' ) );

		$gw_enabled    = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled();
		$show_gift_box = $gw_enabled && ( 'yes' === ( $opts['show_gift_showcase'] ?? 'yes' ) );
		$show_coupons  = ( 'yes' === ( $opts['show_coupons_wallet'] ?? 'yes' ) );
		$show_vip      = ( 'yes' === ( $opts['show_vip_banner'] ?? 'yes' ) );
		$show_orders   = ( 'yes' === ( $opts['show_recent_orders'] ?? 'yes' ) );
		$show_addrs    = ( 'yes' === ( $opts['show_addresses'] ?? 'yes' ) );

		$recent_orders = $show_orders ? wc_get_orders(
			array(
				'customer' => $user_id,
				'limit'    => 3,
				'orderby'  => 'date',
				'order'    => 'DESC',
			)
		) : array();

		$billing_addr  = $show_addrs ? wc_get_account_formatted_address( 'billing' ) : '';
		$shipping_addr = $show_addrs ? wc_get_account_formatted_address( 'shipping' ) : '';
		$orders_url    = wc_get_account_endpoint_url( 'orders' );
		?>
		<div class="wsp-acc-overview">
			<?php if ( $show_lp_card ) : ?>
				<?php echo Loyalty_Points::get_dashboard_card_html( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>

			<?php
			if ( class_exists( __NAMESPACE__ . '\\Second_Purchase_Engine' ) && Second_Purchase_Engine::is_enabled() ) {
				echo Second_Purchase_Engine::render_account_second_purchase_card( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>

			<?php if ( $show_coupons ) : ?>
				<?php self::render_coupons_section( $lang ); ?>
			<?php endif; ?>

			<?php if ( $show_gift_box ) : ?>
				<?php echo Gift_Wrapping::get_account_gift_showcase_card( $user_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<?php endif; ?>

			<?php if ( $show_vip ) : ?>
				<?php
				$cfg_vip   = self::get_config();
				$vip_title = trim( (string) ( $opts['vip_title'] ?? $cfg_vip['vip_title'] ?? '' ) );
				$vip_desc  = trim( (string) ( $opts['vip_desc'] ?? $cfg_vip['vip_desc'] ?? '' ) );
				if ( '' === $vip_title ) {
					$vip_title = self::i18n( 'vip_badge', $lang );
				}
				if ( '' === $vip_desc ) {
					$vip_desc = self::i18n( 'vip_desc', $lang );
				}
				?>
				<div class="wsp-acc-vip-strip">
					<span class="wsp-acc-vip-ico" aria-hidden="true"><?php echo self::icon( 'gem' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
					<div>
						<h4><?php echo esc_html( $vip_title ); ?></h4>
						<p><?php echo esc_html( $vip_desc ); ?></p>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( $show_orders ) : ?>
				<section class="wsp-acc-section-card">
					<div class="wsp-acc-card-head">
						<h3><?php echo esc_html( self::i18n( 'recent_orders', $lang ) ); ?></h3>
						<a href="<?php echo esc_url( $orders_url ); ?>" class="wsp-acc-text-link wsp-acc-tab-trigger" data-endpoint="orders">
							<?php echo esc_html( self::i18n( 'view_all_orders', $lang ) ); ?> →
						</a>
					</div>

					<?php if ( ! empty( $recent_orders ) ) : ?>
						<?php
						$l_order   = self::i18n( 'col_order', $lang );
						$l_date    = self::i18n( 'col_date', $lang );
						$l_status  = self::i18n( 'col_status', $lang );
						$l_total   = self::i18n( 'col_total', $lang );
						$l_actions = self::i18n( 'col_actions', $lang );
						?>
						<div class="wsp-acc-table-wrap">
							<table class="woocommerce-orders-table shop_table my_account_orders wsp-acc-orders-table">
								<thead>
									<tr>
										<th><?php echo esc_html( $l_order ); ?></th>
										<th><?php echo esc_html( $l_date ); ?></th>
										<th><?php echo esc_html( $l_status ); ?></th>
										<th><?php echo esc_html( $l_total ); ?></th>
										<th><?php echo esc_html( $l_actions ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $recent_orders as $order ) : ?>
										<?php
										$oid      = $order->get_id();
										$actions  = wc_get_account_orders_actions( $order );
										$has_gift = $gw_enabled && Gift_Wrapping::order_has_gift_wrapping( $order );
										$pts_ord  = $lp_enabled ? (int) $order->get_meta( Loyalty_Points::ORDER_AWARDED, true ) : 0;
										?>
										<tr>
											<td data-title="<?php echo esc_attr( $l_order ); ?>">
												<div class="wsp-acc-ord-cell">
													<a href="<?php echo esc_url( $order->get_view_order_url() ); ?>" class="wsp-acc-order-link wsp-acc-order-trigger" data-order-id="<?php echo esc_attr( (string) $oid ); ?>">
														#<?php echo esc_html( $order->get_order_number() ); ?>
													</a>
													<?php if ( $has_gift ) : ?>
														<span class="wsp-acc-mini-tag is-gift"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="vertical-align:-1.5px;margin-inline-end:3px;"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg><?php echo esc_html( self::i18n( 'gift_badge', $lang ) ); ?></span>
													<?php endif; ?>
													<?php if ( $pts_ord > 0 ) : ?>
														<span class="wsp-acc-mini-tag is-pts"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-1px;margin-inline-end:3px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>+<?php echo esc_html( number_format_i18n( $pts_ord ) ); ?></span>
													<?php endif; ?>
												</div>
											</td>
											<td data-title="<?php echo esc_attr( $l_date ); ?>"><?php echo esc_html( wc_format_datetime( $order->get_date_created() ) ); ?></td>
											<td data-title="<?php echo esc_attr( $l_status ); ?>">
												<mark class="order-status status-<?php echo esc_attr( $order->get_status() ); ?>"><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></mark>
											</td>
											<td data-title="<?php echo esc_attr( $l_total ); ?>"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
											<td class="woocommerce-orders-table__cell-order-actions" data-title="<?php echo esc_attr( $l_actions ); ?>">
												<?php
												foreach ( (array) $actions as $k => $act ) {
													$cls = in_array( $k, array( 'view', 'likadeo-widerruf' ), true ) ? 'wsp-acc-view-btn' : '';
													echo '<a href="' . esc_url( $act['url'] ) . '" class="woocommerce-button button ' . sanitize_html_class( $k ) . ' ' . esc_attr( $cls ) . '" data-order-id="' . esc_attr( (string) $oid ) . '">' . esc_html( $act['name'] ) . '</a>';
												}
												?>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php else : ?>
						<p class="wsp-acc-muted-note"><?php echo esc_html( self::i18n( 'no_orders', $lang ) ); ?></p>
					<?php endif; ?>
				</section>
			<?php endif; ?>

			<?php if ( $show_addrs ) : ?>
				<div class="wsp-acc-addr-grid">
					<div class="wsp-acc-addr-card">
						<div class="wsp-acc-card-head">
							<h4><?php echo esc_html( self::i18n( 'billing_address', $lang ) ); ?></h4>
							<a href="<?php echo esc_url( wc_get_endpoint_url( 'edit-address', 'billing' ) ); ?>" class="wsp-acc-text-link wsp-acc-tab-trigger" data-endpoint="edit-address">
								<?php echo esc_html( self::i18n( 'edit_address', $lang ) ); ?>
							</a>
						</div>
						<div class="wsp-acc-addr-body">
							<?php echo $billing_addr ? wp_kses_post( $billing_addr ) : esc_html( self::i18n( 'not_set', $lang ) ); ?>
						</div>
					</div>
					<div class="wsp-acc-addr-card">
						<div class="wsp-acc-card-head">
							<h4><?php echo esc_html( self::i18n( 'shipping_address', $lang ) ); ?></h4>
							<a href="<?php echo esc_url( wc_get_endpoint_url( 'edit-address', 'shipping' ) ); ?>" class="wsp-acc-text-link wsp-acc-tab-trigger" data-endpoint="edit-address">
								<?php echo esc_html( self::i18n( 'edit_address', $lang ) ); ?>
							</a>
						</div>
						<div class="wsp-acc-addr-body">
							<?php echo $shipping_addr ? wp_kses_post( $shipping_addr ) : esc_html( self::i18n( 'not_set', $lang ) ); ?>
						</div>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * AJAX Tab Switch Handler (serves both `wsp_acc_ajax` and legacy `likadeo_tab_ajax`).
	 */
	public static function handle_account_tab_ajax(): void {
		if ( ! self::is_tab_ajax_request() || ! is_user_logged_in() ) {
			return;
		}
		if ( apply_filters( 'likadeo_tab_ajax_require_nonce', true ) ) {
			$nonce = '';
			if ( isset( $_GET['wsp_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$nonce = sanitize_text_field( wp_unslash( $_GET['wsp_nonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			} elseif ( isset( $_GET['likadeo_nonce'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$nonce = sanitize_text_field( wp_unslash( $_GET['likadeo_nonce'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			if ( ! $nonce || ( ! wp_verify_nonce( $nonce, 'wsp_account_tab' ) && ! wp_verify_nonce( $nonce, 'likadeo_account_tab' ) ) ) {
				wp_send_json_error( array( 'message' => 'nonce_failed' ), 403 );
				exit;
			}
		}

		$endpoint = isset( $_GET['endpoint'] ) ? sanitize_key( wp_unslash( $_GET['endpoint'] ) ) : 'dashboard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lang     = isset( $_GET['lang'] ) ? sanitize_key( wp_unslash( $_GET['lang'] ) ) : Polylang_Compat::current_lang(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$lang     = in_array( $lang, array( 'de', 'fr', 'fa', 'en' ), true ) ? $lang : 'en';

		$allowed = array( 'dashboard', 'view-order', 'loyalty-points', self::GIFTS_ENDPOINT, self::ALERTS_ENDPOINT, self::WIDERRUF_EP );
		if ( function_exists( 'WC' ) && WC()->query ) {
			$allowed = array_merge( $allowed, array_keys( WC()->query->get_query_vars() ) );
		}
		if ( function_exists( 'wc_get_account_menu_items' ) ) {
			$allowed = array_merge( $allowed, array_keys( wc_get_account_menu_items() ) );
		}
		if ( ! in_array( $endpoint, $allowed, true ) ) {
			$endpoint = 'dashboard';
		}

		if ( ! headers_sent() ) {
			header( 'X-WSP-Account-Ajax: 1' );
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
		}

		$opts = array(
			'show_coupons_wallet' => isset( $_GET['show_coupons_wallet'] ) ? sanitize_key( wp_unslash( $_GET['show_coupons_wallet'] ) ) : ( self::get_config()['show_coupons_wallet'] ?? 'yes' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'show_gift_showcase'  => isset( $_GET['show_gift_showcase'] ) ? sanitize_key( wp_unslash( $_GET['show_gift_showcase'] ) ) : 'yes', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'show_vip_banner'     => isset( $_GET['show_vip_banner'] ) ? sanitize_key( wp_unslash( $_GET['show_vip_banner'] ) ) : ( self::get_config()['show_vip_banner'] ?? 'yes' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'show_recent_orders'  => isset( $_GET['show_recent_orders'] ) ? sanitize_key( wp_unslash( $_GET['show_recent_orders'] ) ) : ( self::get_config()['show_recent_orders'] ?? 'yes' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'show_addresses'      => isset( $_GET['show_addresses'] ) ? sanitize_key( wp_unslash( $_GET['show_addresses'] ) ) : ( self::get_config()['show_addresses'] ?? 'yes' ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		);

		ob_start();
		if ( 'view-order' === $endpoint || is_wc_endpoint_url( 'view-order' ) ) {
			$order_id = function_exists( 'get_query_var' ) ? absint( get_query_var( 'view-order' ) ) : 0;
			if ( ! $order_id && isset( $_GET['order_id'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$order_id = absint( $_GET['order_id'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			}
			if ( ! $order_id ) {
				$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
				if ( preg_match( '/view-order\/(\d+)/', $uri, $m ) ) {
					$order_id = absint( $m[1] );
				}
			}
			self::render_view_order_content( $order_id, $lang );
		} elseif ( 'dashboard' === $endpoint || '' === $endpoint ) {
			self::render_overview_content( $lang, $opts );
		} elseif ( 'loyalty-points' === $endpoint && class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ) {
			Loyalty_Points::render_account_endpoint();
		} elseif ( self::GIFTS_ENDPOINT === $endpoint ) {
			self::render_gifts_endpoint();
		} elseif ( self::ALERTS_ENDPOINT === $endpoint && class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) ) {
			Price_Drop_Wishlist::render_account_endpoint();
		} else {
			if ( function_exists( 'woocommerce_output_all_notices' ) ) {
				woocommerce_output_all_notices();
			}
			do_action( 'woocommerce_account_' . $endpoint . '_endpoint' );
			if ( ! did_action( 'woocommerce_account_' . $endpoint . '_endpoint' ) ) {
				do_action( 'woocommerce_account_content' );
			}
		}
		$html = (string) ob_get_clean();

		wp_send_json_success(
			array(
				'html'     => $html,
				'endpoint' => $endpoint,
			)
		);
		exit;
	}

	/**
	 * Main Frontend Dashboard Markup Renderer.
	 *
	 * @param array<string, mixed> $settings Elementor / shortcode overrides.
	 */
	public static function render_dashboard( array $settings = array() ): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		self::mark_rendered();

		if ( ! is_user_logged_in() ) {
			if ( class_exists( __NAMESPACE__ . '\\Auth_Studio' ) && Auth_Studio::is_enabled() ) {
				Auth_Studio::render_wc_login_replacement();
				return;
			}
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
				Plugin::enqueue_widget_assets();
				Plugin::print_inline_css_once();
			}
			echo '<div class="wsp-acc-login-wrap">';
			if ( function_exists( 'woocommerce_login_form' ) ) {
				woocommerce_login_form();
			}
			echo '</div>';
			return;
		}

		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
			Plugin::enqueue_widget_assets();
			Plugin::print_inline_css_once();
		}
		if ( class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::enqueue_assets();
		}

		$cfg     = self::get_config();
		$enforce = ( 'yes' === ( $cfg['enforce_global'] ?? 'no' ) );
		$pick    = static function ( string $key, $fallback ) use ( $cfg, $settings, $enforce ) {
			if ( $enforce ) {
				return $cfg[ $key ] ?? $fallback;
			}
			$v = $settings[ $key ] ?? 'inherit';
			if ( 'inherit' === $v || '' === $v ) {
				return $cfg[ $key ] ?? $fallback;
			}
			return $v;
		};

		$opts = array(
			'enforce_global'      => (string) ( $cfg['enforce_global'] ?? 'no' ),
			'style_preset'        => sanitize_key( (string) $pick( 'style_preset', 'atelier' ) ),
			'mobile_nav_style'    => sanitize_key( (string) $pick( 'mobile_nav_style', 'pills_wrap' ) ),
			'show_header_stats'   => (string) $pick( 'show_header_stats', 'yes' ),
			'show_coupons_wallet' => (string) $pick( 'show_coupons_wallet', 'yes' ),
			'show_vip_banner'     => (string) $pick( 'show_vip_banner', 'yes' ),
			'vip_title'           => (string) ( $enforce ? ( $cfg['vip_title'] ?? '' ) : ( ! empty( $settings['vip_title'] ) ? $settings['vip_title'] : ( $cfg['vip_title'] ?? '' ) ) ),
			'vip_desc'            => (string) ( $enforce ? ( $cfg['vip_desc'] ?? '' ) : ( ! empty( $settings['vip_desc'] ) ? $settings['vip_desc'] : ( $cfg['vip_desc'] ?? '' ) ) ),
			'show_gift_showcase'  => (string) ( $settings['show_gift_showcase'] ?? 'yes' ),
			'show_recent_orders'  => (string) $pick( 'show_recent_orders', 'yes' ),
			'show_addresses'      => (string) $pick( 'show_addresses', 'yes' ),
			'brand_gold'          => sanitize_hex_color( (string) ( $enforce ? ( $cfg['brand_gold'] ?? '' ) : ( ! empty( $settings['brand_gold_color'] ) ? $settings['brand_gold_color'] : ( $cfg['brand_gold'] ?? '' ) ) ) ) ?: '',
			'brand_ink'           => sanitize_hex_color( (string) ( $enforce ? ( $cfg['brand_ink'] ?? '' ) : ( ! empty( $settings['brand_ink_color'] ) ? $settings['brand_ink_color'] : ( $cfg['brand_ink'] ?? '' ) ) ) ) ?: '',
			'card_radius'         => absint( $enforce ? ( $cfg['card_radius'] ?? 16 ) : ( $settings['card_radius']['size'] ?? $settings['card_radius'] ?? $cfg['card_radius'] ?? 16 ) ),
		);
		if ( ! in_array( $opts['style_preset'], array( 'atelier', 'editorial', 'obsidian', 'rose_pearl', 'emerald_gold' ), true ) ) {
			$opts['style_preset'] = 'atelier';
		}

		$user = wp_get_current_user();
		$uid  = (int) $user->ID;
		$lang = Polylang_Compat::current_lang();
		$rtl  = is_rtl() || in_array( $lang, array( 'fa', 'ar', 'he' ), true );

		// Lightweight paginated counts.
		$all_q  = wc_get_orders( array( 'customer' => $uid, 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) );
		$proc_q = wc_get_orders( array( 'customer' => $uid, 'status' => array( 'wc-processing', 'wc-on-hold' ), 'limit' => 1, 'paginate' => true, 'return' => 'ids' ) );
		$total_orders = isset( $all_q->total ) ? (int) $all_q->total : 0;
		$proc_orders  = isset( $proc_q->total ) ? (int) $proc_q->total : 0;

		$wl_info      = class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ? Environment_Detector::get_wishlist_info() : array( 'active' => false, 'count' => 0, 'url' => '' );
		$wl_active    = ! empty( $wl_info['active'] ) && ! empty( $wl_info['url'] );
		$wishlist_cnt = (int) ( $wl_info['count'] ?? 0 );
		$wishlist_url = (string) ( $wl_info['url'] ?? '' );

		// Loyalty & Gift integrations (respecting Loyalty_Points & Gift_Wrapping visibility controls!).
		$lp_enabled   = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		$lp_cfg       = $lp_enabled ? Loyalty_Points::get_config() : array();
		$lp_show_stat = $lp_enabled && ( 'yes' === ( $lp_cfg['show_likadeo_stat'] ?? 'yes' ) );
		$lp_show_tab  = $lp_enabled && ( 'yes' === ( $lp_cfg['show_account_tab'] ?? 'yes' ) );
		$lp_balance   = $lp_enabled ? Loyalty_Points::get_user_balance( $uid ) : 0;
		$lp_bal_fmt   = number_format_i18n( $lp_balance );
		$lp_tier      = $lp_enabled ? Loyalty_Points::get_user_tier_info( $uid ) : array();
		$lp_unit      = $lp_enabled ? Loyalty_Points::get_ui_text( 'points_unit' ) : self::i18n( 'loyalty_points', $lang );
		$lp_label     = $lp_enabled ? Loyalty_Points::get_endpoint_label( $lang ) : self::i18n( 'loyalty_points', $lang );

		$gw_enabled   = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled();
		$gw_cfg       = $gw_enabled ? Gift_Wrapping::get_config() : array();
		$gw_show_tab  = $gw_enabled && ( 'yes' === ( $gw_cfg['show_account_tab'] ?? 'yes' ) );
		$gw_orders    = $gw_show_tab ? Gift_Wrapping::get_customer_gift_orders( $uid, 12 ) : array();
		$gw_ord_cnt   = count( $gw_orders );

		$pda_enabled  = class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && Price_Drop_Wishlist::is_enabled();
		$pda_sigs     = $pda_enabled ? Price_Drop_Wishlist::get_user_dashboard_signals( $uid ) : array( 'alerts' => array(), 'wishlist' => array() );
		$pda_cnt      = count( (array) ( $pda_sigs['alerts'] ?? array() ) ) + count( (array) ( $pda_sigs['wishlist'] ?? array() ) );

		// Resolve active endpoint cleanly.
		global $wp;
		$active_ep = 'dashboard';
		if ( is_wc_endpoint_url( 'view-order' ) || isset( $wp->query_vars['view-order'] ) ) {
			$active_ep = 'view-order';
		} elseif ( is_wc_endpoint_url( 'orders' ) || isset( $wp->query_vars['orders'] ) ) {
			$active_ep = 'orders';
		} elseif ( is_wc_endpoint_url( 'loyalty-points' ) || isset( $wp->query_vars['loyalty-points'] ) ) {
			$active_ep = 'loyalty-points';
		} elseif ( is_wc_endpoint_url( self::GIFTS_ENDPOINT ) || isset( $wp->query_vars[ self::GIFTS_ENDPOINT ] ) ) {
			$active_ep = self::GIFTS_ENDPOINT;
		} elseif ( is_wc_endpoint_url( self::ALERTS_ENDPOINT ) || isset( $wp->query_vars[ self::ALERTS_ENDPOINT ] ) ) {
			$active_ep = self::ALERTS_ENDPOINT;
		} elseif ( is_wc_endpoint_url( 'downloads' ) || isset( $wp->query_vars['downloads'] ) ) {
			$active_ep = 'downloads';
		} elseif ( is_wc_endpoint_url( 'edit-address' ) || isset( $wp->query_vars['edit-address'] ) ) {
			$active_ep = 'edit-address';
		} elseif ( is_wc_endpoint_url( 'edit-account' ) || isset( $wp->query_vars['edit-account'] ) ) {
			$active_ep = 'edit-account';
		}

		$extra_items = self::get_extra_account_items();
		if ( 'dashboard' === $active_ep ) {
			foreach ( $extra_items as $x ) {
				if ( is_wc_endpoint_url( $x['endpoint'] ) || isset( $wp->query_vars[ $x['endpoint'] ] ) ) {
					$active_ep = $x['endpoint'];
					break;
				}
			}
		}

		$active_label = self::i18n( 'tab_dashboard', $lang );
		if ( in_array( $active_ep, array( 'orders', 'view-order' ), true ) ) {
			$active_label = self::i18n( 'tab_orders', $lang );
		} elseif ( 'loyalty-points' === $active_ep ) {
			$active_label = $lp_label;
		} elseif ( self::GIFTS_ENDPOINT === $active_ep ) {
			$active_label = self::i18n( 'tab_gifts', $lang );
		} elseif ( self::ALERTS_ENDPOINT === $active_ep ) {
			$active_label = self::i18n( 'tab_price_alerts', $lang );
		} elseif ( 'downloads' === $active_ep ) {
			$active_label = self::i18n( 'tab_downloads', $lang );
		} elseif ( 'edit-address' === $active_ep ) {
			$active_label = self::i18n( 'tab_addresses', $lang );
		} elseif ( 'edit-account' === $active_ep ) {
			$active_label = self::i18n( 'tab_account', $lang );
		} else {
			foreach ( $extra_items as $x ) {
				if ( $active_ep === $x['endpoint'] ) {
					$active_label = (string) $x['label'];
					break;
				}
			}
		}

		$is_orders_active = in_array( $active_ep, array( 'orders', 'view-order' ), true );
		$tab_nonce        = wp_create_nonce( 'wsp_account_tab' );
		$style_vars = '--wsp-acc-radius:' . absint( $opts['card_radius'] ) . 'px;';
		$acc_pal    = class_exists( __NAMESPACE__ . '\\Industry_Presets' )
			? Industry_Presets::resolve_palette_for_preset( 'my_account', (string) $opts['style_preset'] )
			: array();
		if ( 'yes' === ( $opts['enforce_global'] ?? 'no' ) && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) && ! empty( $acc_pal ) ) {
			$style_vars .= '--wsp-acc-gold:' . esc_attr( '' !== $opts['brand_gold'] ? $opts['brand_gold'] : (string) ( $acc_pal['secondary'] ?? '#ad8348' ) ) . ';';
			$style_vars .= '--wsp-acc-ink:' . esc_attr( '' !== $opts['brand_ink'] ? $opts['brand_ink'] : (string) ( $acc_pal['text'] ?? '#282624' ) ) . ';';
			$style_vars .= '--wsp-acc-canvas:' . esc_attr( (string) ( $acc_pal['surface'] ?? '#FAF8F4' ) ) . ';';
			$style_vars .= '--wsp-acc-surface:' . esc_attr( (string) ( $acc_pal['card_bg'] ?? '#FFFFFF' ) ) . ';';
			$style_vars .= '--wsp-acc-border:' . esc_attr( (string) ( $acc_pal['border'] ?? '#E8E1D5' ) ) . ';';
			$style_vars .= '--wsp-acc-muted:' . esc_attr( (string) ( $acc_pal['muted'] ?? '#6E6459' ) ) . ';';
		} else {
			if ( '' !== $opts['brand_gold'] && ( '#ad8348' !== strtolower( $opts['brand_gold'] ) || in_array( $opts['style_preset'], array( 'atelier', 'editorial', 'obsidian' ), true ) ) ) {
				$style_vars .= '--wsp-acc-gold:' . esc_attr( $opts['brand_gold'] ) . ';';
			} elseif ( ! empty( $acc_pal['secondary'] ) ) {
				$style_vars .= '--wsp-acc-gold:' . esc_attr( (string) $acc_pal['secondary'] ) . ';';
			}
			if ( '' !== $opts['brand_ink'] && ( '#282624' !== strtolower( $opts['brand_ink'] ) || in_array( $opts['style_preset'], array( 'atelier', 'editorial', 'obsidian' ), true ) ) ) {
				$style_vars .= '--wsp-acc-ink:' . esc_attr( $opts['brand_ink'] ) . ';';
			} elseif ( ! empty( $acc_pal['text'] ) ) {
				$style_vars .= '--wsp-acc-ink:' . esc_attr( (string) $acc_pal['text'] ) . ';';
			}
			if ( ! empty( $acc_pal ) && in_array( $opts['style_preset'], array( 'rose_pearl', 'emerald_gold', 'obsidian' ), true ) ) {
				$style_vars .= '--wsp-acc-canvas:' . esc_attr( (string) ( $acc_pal['surface'] ?? '#FAF8F4' ) ) . ';';
				$style_vars .= '--wsp-acc-surface:' . esc_attr( (string) ( $acc_pal['card_bg'] ?? '#FFFFFF' ) ) . ';';
				$style_vars .= '--wsp-acc-border:' . esc_attr( (string) ( $acc_pal['border'] ?? '#E8E1D5' ) ) . ';';
				$style_vars .= '--wsp-acc-muted:' . esc_attr( (string) ( $acc_pal['muted'] ?? '#6E6459' ) ) . ';';
			}
		}
		$req_opts = array(
			'show_coupons_wallet' => $opts['show_coupons_wallet'],
			'show_gift_showcase'  => $opts['show_gift_showcase'],
			'show_vip_banner'     => $opts['show_vip_banner'],
			'vip_title'           => $opts['vip_title'],
			'vip_desc'            => $opts['vip_desc'],
			'show_recent_orders'  => $opts['show_recent_orders'],
			'show_addresses'      => $opts['show_addresses'],
		);
		$acc_uid  = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'wsp-acc-' ) : 'wsp-acc-' . wp_rand( 1000, 999999 );
		if ( '' !== trim( $style_vars ) ) {
			echo '<style>:where(#' . esc_attr( $acc_uid ) . '){' . str_replace( array( '<', '>' ), '', wp_strip_all_tags( $style_vars ) ) . '}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
		<div
			id="<?php echo esc_attr( $acc_uid ); ?>"
			class="wsp-acc-shell likadeo-dashboard-wrapper wsp-acc-style-<?php echo esc_attr( $opts['style_preset'] ); ?> wsp-acc-mob-<?php echo esc_attr( $opts['mobile_nav_style'] ); ?> <?php echo $rtl ? 'is-rtl' : 'is-ltr'; ?>"
			dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>"
			data-wsp-account-dashboard
			data-lang="<?php echo esc_attr( $lang ); ?>"
			data-nonce="<?php echo esc_attr( $tab_nonce ); ?>"
			data-opts="<?php echo esc_attr( wp_json_encode( $req_opts ) ); ?>"
		>
			<header class="wsp-acc-hero likadeo-acc-header-card">
				<div class="wsp-acc-user likadeo-acc-user-profile">
					<div class="wsp-acc-avatar likadeo-acc-avatar">
						<?php echo get_avatar( $uid, 84 ); ?>
					</div>
					<div class="wsp-acc-user-meta">
						<div class="wsp-acc-badges-row">
							<span class="wsp-acc-role-badge"><?php echo esc_html( self::i18n( 'customer', $lang ) ); ?></span>
							<?php if ( ! empty( $lp_tier['enabled'] ) ) : ?>
								<span class="wsp-acc-tier-badge" style="--wsp-tier-color: <?php echo esc_attr( (string) ( $lp_tier['color'] ?? '#ad8348' ) ); ?>;">
									<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-1px;margin-inline-end:3px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><?php echo esc_html( (string) $lp_tier['name'] ); ?> (<?php echo esc_html( (string) $lp_tier['multiplier'] ); ?>×)
								</span>
							<?php endif; ?>
						</div>
						<h2 class="wsp-acc-name">
							<?php echo esc_html( self::i18n( 'welcome', $lang ) ); ?>,
							<strong><?php echo esc_html( $user->display_name ); ?></strong>
						</h2>
						<span class="wsp-acc-email"><?php echo esc_html( $user->user_email ); ?></span>
					</div>
				</div>

				<?php if ( 'yes' === $opts['show_header_stats'] ) : ?>
					<div class="wsp-acc-kpis likadeo-acc-stats-row">
						<button type="button" class="wsp-acc-kpi likadeo-acc-stat-box wsp-acc-tab-trigger" data-endpoint="orders" data-href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>">
							<strong class="wsp-acc-kpi-val"><?php echo esc_html( number_format_i18n( $total_orders ) ); ?></strong>
							<span class="wsp-acc-kpi-lbl"><?php echo esc_html( self::i18n( 'total_orders', $lang ) ); ?></span>
						</button>
						<button type="button" class="wsp-acc-kpi likadeo-acc-stat-box wsp-acc-tab-trigger" data-endpoint="orders" data-href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>">
							<strong class="wsp-acc-kpi-val"><?php echo esc_html( number_format_i18n( $proc_orders ) ); ?></strong>
							<span class="wsp-acc-kpi-lbl"><?php echo esc_html( self::i18n( 'pending_orders', $lang ) ); ?></span>
						</button>
						<?php if ( $wl_active ) : ?>
							<a class="wsp-acc-kpi likadeo-acc-stat-box" href="<?php echo esc_url( $wishlist_url ); ?>">
								<strong class="wsp-acc-kpi-val"><?php echo esc_html( number_format_i18n( $wishlist_cnt ) ); ?></strong>
								<span class="wsp-acc-kpi-lbl"><?php echo esc_html( self::i18n( 'wishlist_items', $lang ) ); ?></span>
							</a>
						<?php endif; ?>
						<?php if ( $lp_show_stat ) : ?>
							<button type="button" class="wsp-acc-kpi is-accent likadeo-acc-stat-box wsp-acc-tab-trigger" data-endpoint="loyalty-points" data-href="<?php echo esc_url( wc_get_account_endpoint_url( 'loyalty-points' ) ); ?>">
								<strong class="wsp-acc-kpi-val" data-wsp-loyalty-balance><?php echo esc_html( $lp_bal_fmt ); ?></strong>
								<span class="wsp-acc-kpi-lbl"><?php echo esc_html( $lp_unit ); ?></span>
							</button>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</header>

			<div class="wsp-acc-grid">
				<aside class="wsp-acc-sidebar">
					<button type="button" class="wsp-acc-mob-toggle" data-wsp-acc-mob-toggle aria-expanded="false">
						<span class="wsp-acc-mob-toggle-left">
							<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
							<span class="wsp-acc-mob-toggle-lbl"><?php echo esc_html( self::i18n( 'nav_menu', $lang ) ); ?>:</span>
							<strong class="wsp-acc-mob-toggle-cur" data-wsp-acc-mob-cur><?php echo esc_html( $active_label ); ?></strong>
						</span>
						<span class="wsp-acc-mob-toggle-chev" aria-hidden="true">▾</span>
					</button>
					<nav class="wsp-acc-nav" aria-label="<?php echo esc_attr( self::i18n( 'tab_account', $lang ) ); ?>">
						<ul class="wsp-acc-menu">
							<li class="wsp-acc-nav-item <?php echo 'dashboard' === $active_ep ? 'is-active' : ''; ?>">
								<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'dashboard' ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="dashboard"<?php echo 'dashboard' === $active_ep ? ' aria-current="page"' : ''; ?>>
									<?php echo self::icon( 'dashboard' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( self::i18n( 'tab_dashboard', $lang ) ); ?></span>
								</a>
							</li>
							<li class="wsp-acc-nav-item <?php echo $is_orders_active ? 'is-active' : ''; ?>">
								<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'orders' ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="orders"<?php echo $is_orders_active ? ' aria-current="page"' : ''; ?>>
									<?php echo self::icon( 'orders' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( self::i18n( 'tab_orders', $lang ) ); ?></span>
									<?php if ( $total_orders > 0 ) : ?>
										<em class="wsp-acc-nav-pill"><?php echo esc_html( number_format_i18n( $total_orders ) ); ?></em>
									<?php endif; ?>
								</a>
							</li>

							<?php if ( $lp_show_tab ) : ?>
								<li class="wsp-acc-nav-item <?php echo 'loyalty-points' === $active_ep ? 'is-active' : ''; ?>">
									<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'loyalty-points' ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="loyalty-points"<?php echo 'loyalty-points' === $active_ep ? ' aria-current="page"' : ''; ?>>
										<?php echo self::icon( 'loyalty' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( $lp_label ); ?></span>
										<em class="wsp-acc-nav-pill is-gold" data-wsp-loyalty-balance><?php echo esc_html( $lp_bal_fmt ); ?></em>
									</a>
								</li>
							<?php endif; ?>

							<?php if ( $gw_show_tab ) : ?>
								<li class="wsp-acc-nav-item <?php echo self::GIFTS_ENDPOINT === $active_ep ? 'is-active' : ''; ?>">
									<a href="<?php echo esc_url( wc_get_account_endpoint_url( self::GIFTS_ENDPOINT ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="<?php echo esc_attr( self::GIFTS_ENDPOINT ); ?>"<?php echo self::GIFTS_ENDPOINT === $active_ep ? ' aria-current="page"' : ''; ?>>
										<?php echo self::icon( 'gifts' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( self::i18n( 'tab_gifts', $lang ) ); ?></span>
										<?php if ( $gw_ord_cnt > 0 ) : ?>
											<em class="wsp-acc-nav-pill"><?php echo esc_html( number_format_i18n( $gw_ord_cnt ) ); ?></em>
										<?php endif; ?>
									</a>
								</li>
							<?php endif; ?>

							<?php if ( $pda_enabled ) : ?>
								<li class="wsp-acc-nav-item <?php echo self::ALERTS_ENDPOINT === $active_ep ? 'is-active' : ''; ?>">
									<a href="<?php echo esc_url( wc_get_account_endpoint_url( self::ALERTS_ENDPOINT ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="<?php echo esc_attr( self::ALERTS_ENDPOINT ); ?>"<?php echo self::ALERTS_ENDPOINT === $active_ep ? ' aria-current="page"' : ''; ?>>
										<?php echo self::icon( 'bell' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( self::i18n( 'tab_price_alerts', $lang ) ); ?></span>
										<?php if ( $pda_cnt > 0 ) : ?>
											<em class="wsp-acc-nav-pill"><?php echo esc_html( number_format_i18n( $pda_cnt ) ); ?></em>
										<?php endif; ?>
									</a>
								</li>
							<?php endif; ?>

							<li class="wsp-acc-nav-item <?php echo 'downloads' === $active_ep ? 'is-active' : ''; ?>">
								<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'downloads' ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="downloads"<?php echo 'downloads' === $active_ep ? ' aria-current="page"' : ''; ?>>
									<?php echo self::icon( 'downloads' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( self::i18n( 'tab_downloads', $lang ) ); ?></span>
								</a>
							</li>
							<li class="wsp-acc-nav-item <?php echo 'edit-address' === $active_ep ? 'is-active' : ''; ?>">
								<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-address' ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="edit-address"<?php echo 'edit-address' === $active_ep ? ' aria-current="page"' : ''; ?>>
									<?php echo self::icon( 'addresses' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( self::i18n( 'tab_addresses', $lang ) ); ?></span>
								</a>
							</li>
							<li class="wsp-acc-nav-item <?php echo 'edit-account' === $active_ep ? 'is-active' : ''; ?>">
								<a href="<?php echo esc_url( wc_get_account_endpoint_url( 'edit-account' ) ); ?>" class="wsp-acc-tab-trigger" data-endpoint="edit-account"<?php echo 'edit-account' === $active_ep ? ' aria-current="page"' : ''; ?>>
									<?php echo self::icon( 'account' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( self::i18n( 'tab_account', $lang ) ); ?></span>
								</a>
							</li>

							<?php foreach ( $extra_items as $x ) : ?>
								<?php $is_on = ( $active_ep === $x['endpoint'] ); ?>
								<li class="wsp-acc-nav-item <?php echo $is_on ? 'is-active' : ''; ?>">
									<a href="<?php echo esc_url( (string) $x['url'] ); ?>" <?php echo ! empty( $x['ajax'] ) ? 'class="wsp-acc-tab-trigger" data-endpoint="' . esc_attr( (string) $x['endpoint'] ) . '"' : ''; ?><?php echo $is_on ? ' aria-current="page"' : ''; ?>>
										<?php echo self::icon( (string) $x['icon'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( (string) $x['label'] ); ?></span>
									</a>
								</li>
							<?php endforeach; ?>

							<?php if ( $wl_active ) : ?>
								<li class="wsp-acc-nav-item">
									<a href="<?php echo esc_url( $wishlist_url ); ?>">
										<?php echo self::icon( 'wishlist' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										<span><?php echo esc_html( self::i18n( 'tab_wishlist', $lang ) ); ?></span>
									</a>
								</li>
							<?php endif; ?>
							<li class="wsp-acc-nav-item is-logout">
								<a href="<?php echo esc_url( wc_logout_url() ); ?>">
									<?php echo self::icon( 'logout' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( self::i18n( 'tab_logout', $lang ) ); ?></span>
								</a>
							</li>
						</ul>
					</nav>
				</aside>

				<main class="wsp-acc-stage">
					<div class="wsp-acc-loader-bar" aria-hidden="true"></div>
					<div class="wsp-acc-stage-inner" id="wsp-acc-ajax-pane">
						<?php
						if ( 'view-order' === $active_ep ) {
							self::render_view_order_content( absint( get_query_var( 'view-order' ) ), $lang );
						} elseif ( 'dashboard' === $active_ep ) {
							self::render_overview_content( $lang, $opts );
						} elseif ( 'loyalty-points' === $active_ep && $lp_enabled ) {
							Loyalty_Points::render_account_endpoint();
						} elseif ( self::GIFTS_ENDPOINT === $active_ep ) {
							self::render_gifts_endpoint();
						} elseif ( self::ALERTS_ENDPOINT === $active_ep && $pda_enabled ) {
							Price_Drop_Wishlist::render_account_endpoint();
						} else {
							if ( function_exists( 'woocommerce_output_all_notices' ) ) {
								woocommerce_output_all_notices();
							}
							do_action( 'woocommerce_account_content' );
						}
						?>
					</div>
				</main>
			</div>
		</div>
		<script>
		(function(){
			var s = document.currentScript && document.currentScript.previousElementSibling;
			if (!s || !s.classList || !s.classList.contains('wsp-acc-shell')) return;
			function sync(){
				var w = s.clientWidth || window.innerWidth || 1200;
				s.classList.toggle('is-compact', w > 0 && w <= 980);
				s.classList.toggle('is-mobile', w > 0 && w <= 700);
			}
			sync();
			if (window.ResizeObserver) {
				try { new ResizeObserver(sync).observe(s); } catch(e){}
			} else {
				window.addEventListener('resize', sync);
			}
		})();
		</script>
		<?php
	}

	/**
	 * Shortcode renderer (`[likadeo_dashboard]` / `[wsp_account_dashboard]`).
	 */
	public static function shortcode_dashboard( $atts = array() ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		ob_start();
		self::render_dashboard( is_array( $atts ) ? $atts : array() );
		return (string) ob_get_clean();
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
			__( 'Account Builder', 'wsp-elementor-product' ),
			__( 'Account Builder', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Admin warning if legacy standalone dashboard snippet is still active.
	 */
	public static function render_snippet_conflict_notice(): void {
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
				<strong><?php esc_html_e( 'Veltron Commerce Account Dashboard Notice:', 'wsp-elementor-product' ); ?></strong>
				<?php
				esc_html_e(
					'A legacy standalone Account Dashboard Code Snippet is still active and handling the My Account dashboard. Deactivate that Code Snippet so Veltron Commerce automatically activates the upgraded responsive Account Dashboard, Loyalty Points & Gift Studio seamlessly on your existing Elementor pages.',
					'wsp-elementor-product'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save Account Dashboard settings + sync Loyalty & Gift Wrapping My Account toggles cleanly.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$prev   = self::get_config();
		$preset = isset( $_POST['style_preset'] ) ? sanitize_key( wp_unslash( $_POST['style_preset'] ) ) : 'atelier';
		if ( ! in_array( $preset, array( 'atelier', 'editorial', 'obsidian', 'rose_pearl', 'emerald_gold' ), true ) ) {
			$preset = 'atelier';
		}
		$mob_nav = isset( $_POST['mobile_nav_style'] ) ? sanitize_key( wp_unslash( $_POST['mobile_nav_style'] ) ) : 'pills_wrap';
		if ( ! in_array( $mob_nav, array( 'pills_wrap', 'pills_scroll' ), true ) ) {
			$mob_nav = 'pills_wrap';
		}

		$auto_sync        = ! isset( $_POST['auto_sync_palette'] ) || ! empty( $_POST['auto_sync_palette'] );
		$acc_style_id     = sanitize_key( (string) wp_unslash( $_POST['acc_page_style'] ?? '' ) );
		$in_gold          = sanitize_hex_color( (string) wp_unslash( $_POST['brand_gold'] ?? '' ) ) ?: '';
		$in_ink           = sanitize_hex_color( (string) wp_unslash( $_POST['brand_ink'] ?? '' ) ) ?: '';
		$in_radius        = max( 0, min( 32, absint( $_POST['card_radius'] ?? 16 ) ) );
		$colors_unchanged = (
			( $in_gold === (string) ( $prev['brand_gold'] ?? '#ad8348' ) || '' === $in_gold )
			&& ( $in_ink === (string) ( $prev['brand_ink'] ?? '#282624' ) || '' === $in_ink )
		);

		$pal = array();
		if ( '' !== $acc_style_id && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$sp_def = Industry_Presets::get_surface_page_style( 'my_account', $acc_style_id );
			if ( ! empty( $sp_def['account_preset'] ) ) {
				$preset = (string) $sp_def['account_preset'];
			}
			if ( $auto_sync && ! empty( $sp_def['palette'] ) ) {
				$pal = Industry_Presets::derive_palette_tokens( (array) $sp_def['palette'] );
			}
		} elseif ( $auto_sync && $preset !== (string) ( $prev['style_preset'] ?? 'atelier' ) && $colors_unchanged && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$pal = Industry_Presets::resolve_palette_for_preset( 'my_account', $preset );
		}

		if ( ! empty( $pal ) ) {
			$in_gold = (string) ( $pal['secondary'] ?? $pal['accent'] ?? '#ad8348' );
			$in_ink  = (string) ( $pal['text'] ?? $pal['accent'] ?? '#282624' );
			if ( isset( $pal['radius'] ) ) {
				$in_radius = max( 0, min( 32, (int) $pal['radius'] ) );
			}
		}
		if ( '' === $in_gold ) {
			$in_gold = '#ad8348';
		}
		if ( '' === $in_ink ) {
			$in_ink = '#282624';
		}

		self::save_config(
			array(
				'enabled'             => ! empty( $_POST['enabled'] ) ? 'yes' : 'no',
				'enforce_global'      => ! empty( $_POST['enforce_global'] ) ? 'yes' : 'no',
				'style_preset'        => $preset,
				'mobile_nav_style'    => $mob_nav,
				'brand_gold'          => $in_gold,
				'brand_ink'           => $in_ink,
				'card_radius'         => $in_radius,
				'show_header_stats'   => ! empty( $_POST['show_header_stats'] ) ? 'yes' : 'no',
				'show_coupons_wallet' => ! empty( $_POST['show_coupons_wallet'] ) ? 'yes' : 'no',
				'show_vip_banner'     => ! empty( $_POST['show_vip_banner'] ) ? 'yes' : 'no',
				'vip_title'           => sanitize_text_field( (string) wp_unslash( $_POST['vip_title'] ?? '' ) ),
				'vip_desc'            => sanitize_textarea_field( (string) wp_unslash( $_POST['vip_desc'] ?? '' ) ),
				'show_recent_orders'  => ! empty( $_POST['show_recent_orders'] ) ? 'yes' : 'no',
				'show_addresses'      => ! empty( $_POST['show_addresses'] ) ? 'yes' : 'no',
				'enable_widerruf'     => ! empty( $_POST['enable_widerruf'] ) ? 'yes' : 'no',
				'return_shortcode'    => sanitize_text_field( (string) wp_unslash( $_POST['return_shortcode'] ?? '[withbuea_form]' ) ),
				'return_custom_url'   => esc_url_raw( (string) wp_unslash( $_POST['return_custom_url'] ?? '' ) ),
				'hide_info_notices'   => ! empty( $_POST['hide_info_notices'] ) ? 'yes' : 'no',
			)
		);

		// Two-way sync with Loyalty_Points account visibility toggles.
		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ) {
			$lp_cfg                        = Loyalty_Points::get_config();
			$lp_cfg['show_account_tab']    = ! empty( $_POST['lp_show_account_tab'] ) ? 'yes' : 'no';
			$lp_cfg['show_dashboard_card'] = ! empty( $_POST['lp_show_dashboard_card'] ) ? 'yes' : 'no';
			$lp_cfg['show_likadeo_stat']   = ! empty( $_POST['lp_show_likadeo_stat'] ) ? 'yes' : 'no';
			Loyalty_Points::save_config( $lp_cfg );
		}

		// Two-way sync with Gift_Wrapping account visibility toggles.
		if ( class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ) {
			$gw_cfg                          = Gift_Wrapping::get_config();
			$gw_cfg['show_account_showcase'] = ! empty( $_POST['gw_show_account_showcase'] ) ? 'yes' : 'no';
			$gw_cfg['show_account_tab']      = ! empty( $_POST['gw_show_account_tab'] ) ? 'yes' : 'no';
			Gift_Wrapping::save_config( $gw_cfg );
		}

		delete_option( 'wsp_acc_rewrite_ver' );

		if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$sync_key = '' !== $acc_style_id ? $acc_style_id : $preset;
			Industry_Presets::apply_surface_palette_sync(
				'my_account',
				$sync_key,
				false,
				array_filter(
					array(
						'secondary'     => $in_gold,
						'text'          => $in_ink,
						'border_radius' => $in_radius,
					),
					static function ( $v ) {
						return '' !== $v && null !== $v;
					}
				)
			);
		}

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_acc_saved=1' )
		);
		exit;
	}

	/**
	 * Flush Coupon Wallet cache from admin screen.
	 */
	public static function handle_admin_flush_cache(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_FLUSH_CPN );
		self::flush_coupon_cache();
		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_acc_flushed=1' )
		);
		exit;
	}

	/**
	 * Render Veltron Commerce -> Account Dashboard admin management screen.
	 */
	public static function render_admin_page(): void {
		$cfg    = self::get_config();
		$lp_cfg = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ? Loyalty_Points::get_config() : array();
		$gw_cfg = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_config() : array();
		$lp_on  = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		$gw_on  = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) && Gift_Wrapping::is_enabled();
		$tab    = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'account'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'account', 'auth' ), true ) ) {
			$tab = 'account';
		}
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<?php Admin_Hub::render_surface_builder_bar( 'my_account', self::MENU_SLUG ); ?>

			<div class="wsp-hub-subnav" style="display:flex;gap:8px;flex-wrap:wrap;margin:14px 0 18px;padding:6px;background:#fff;border:1px solid #e5dfd5;border-radius:12px;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=account' ) ); ?>" class="button <?php echo 'account' === $tab ? 'button-primary' : 'button-secondary'; ?>">
					<?php esc_html_e( 'Account Portal & Dashboard Builder', 'wsp-elementor-product' ); ?>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=auth' ) ); ?>" class="button <?php echo 'auth' === $tab ? 'button-primary' : 'button-secondary'; ?>">
					<?php esc_html_e( 'Login, Register & OTP Auth Studio', 'wsp-elementor-product' ); ?>
					<?php if ( class_exists( __NAMESPACE__ . '\\Auth_Studio' ) && Auth_Studio::is_enabled() ) : ?>
						<span class="wsp-hub-badge is-emerald" style="margin-inline-start:6px;"><?php esc_html_e( 'ON', 'wsp-elementor-product' ); ?></span>
					<?php endif; ?>
				</a>
			</div>

			<?php if ( 'auth' === $tab && class_exists( __NAMESPACE__ . '\\Auth_Studio' ) ) : ?>
				<?php Auth_Studio::render_admin_panel(); ?>
				<?php
				Admin_Hub::render_surface_widgets_card(
					'my_account',
					array( 'likadeo_account_dashboard', 'wsp_auth_studio' ),
					array(
						array(
							'code' => '[veltron_auth]',
							'desc' => __( 'Embed the full Login, Register, SMS/Email OTP & Google Auth box on any page.', 'wsp-elementor-product' ),
						),
						array(
							'code' => '[veltron_auth_trigger]',
							'desc' => __( 'Theme-agnostic Header Sign-In Button that opens the Auth Studio modal anywhere.', 'wsp-elementor-product' ),
						),
						array(
							'code' => '[veltron_account_dashboard]',
							'desc' => __( 'Embed the full Customer Account Portal with Loyalty & Gift Studio.', 'wsp-elementor-product' ),
						),
						array(
							'code' => '[likadeo_dashboard]',
							'desc' => __( 'Legacy-compatible Customer Account shortcode alias.', 'wsp-elementor-product' ),
						),
					)
				);
				?>
				</div>
				<?php
				return;
			endif; ?>

			<?php if ( self::$snippet_conflict ) : ?>
				<div class="wsp-hub-notice is-error">
					<strong><?php esc_html_e( 'Legacy Code Snippet Still Active:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Deactivate your standalone legacy Account Dashboard snippet in Code Snippets so Veltron Commerce manages the responsive Account Dashboard, Loyalty Points & Gift Studio directly.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['wsp_acc_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Account Dashboard, Loyalty visibility, and Gift Showcase settings saved & synced.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_acc_flushed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Customer Coupon Wallet cache cleared.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Loyalty Account Integration', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">
						<?php echo $lp_on ? esc_html__( 'Connected & Synced', 'wsp-elementor-product' ) : esc_html__( 'Loyalty Disabled', 'wsp-elementor-product' ); ?>
					</strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Synced with Loyalty & Points settings', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Gift Studio & Orders', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">
						<?php echo $gw_on ? esc_html__( 'Connected & Synced', 'wsp-elementor-product' ) : esc_html__( 'Gift Wrap Disabled', 'wsp-elementor-product' ); ?>
					</strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Synced with Gift Wrapping settings', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Elementor Widget & Shortcodes', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:14px;"><code>likadeo_account_dashboard</code></strong>
					<span class="wsp-hub-kpi-sub"><code>[likadeo_dashboard]</code> · <code>[wsp_account_dashboard]</code></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Languages & RTL', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">DE · FR · FA · EN</strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Auto Polylang + Full Logical RTL', 'wsp-elementor-product' ); ?></span>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
				<?php wp_nonce_field( self::NONCE_SAVE ); ?>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '1. Account Dashboard Master & Loyalty / Gift Visibility Sync', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Control every section shown inside My Account. Loyalty & Gift Wrapping checkboxes stay 100% synchronized with their main module pages.', 'wsp-elementor-product' ); ?></p>
						</div>
						<label class="wsp-toggle">
							<input type="checkbox" name="enabled" value="1" <?php checked( 'yes' === ( $cfg['enabled'] ?? 'yes' ) ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>

					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row" style="grid-column:1 / -1;background:#fffbf2;border-color:#e8d7b8;">
							<span>
								<strong><?php esc_html_e( 'Enforce Dashboard Settings Across All Elementor Account Widgets & Shortcodes', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'When ON, presets, colors, radius, and section toggles configured here override pre-saved Elementor Account Dashboard widgets across your store.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="enforce_global" value="1" <?php checked( 'yes' === ( $cfg['enforce_global'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Loyalty: Header Points Stat Tile', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Clickable customer balance box inside Account top KPI strip (synced with Loyalty Engine).', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="lp_show_likadeo_stat" value="1" <?php checked( 'yes' === ( $lp_cfg['show_likadeo_stat'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Loyalty: Overview Summary & VIP Tier Card', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Displays points balance, cash worth & VIP tier progress bar on Dashboard Overview.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="lp_show_dashboard_card" value="1" <?php checked( 'yes' === ( $lp_cfg['show_dashboard_card'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Loyalty: "Points & Rewards" Account Tab', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Full AJAX portal for redeeming vouchers, Invite & Earn referrals, Birthday Club & ledger.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="lp_show_account_tab" value="1" <?php checked( 'yes' === ( $lp_cfg['show_account_tab'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Gift Wrapping: Overview Gift Orders & Studio Card', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Shows customer\'s gift-wrapped orders & available luxury Gift Boxes on Overview.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="gw_show_account_showcase" value="1" <?php checked( 'yes' === ( $gw_cfg['show_account_showcase'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Gift Wrapping: "Gifts & Wrapping" Account Tab', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Adds a dedicated Gifts & Wrapping tab with full wrapped-order history & box/card gallery.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="gw_show_account_tab" value="1" <?php checked( 'yes' === ( $gw_cfg['show_account_tab'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Exclusive Coupons & Vouchers Wallet', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Displays active/redeemed coupon tickets with 1-Click Copy and 1-Click Apply to Cart.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_coupons_wallet" value="1" <?php checked( 'yes' === ( $cfg['show_coupons_wallet'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Header KPI Stats Strip', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Show Orders, In Progress, Wishlist & Loyalty Points tiles in header.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_header_stats" value="1" <?php checked( 'yes' === ( $cfg['show_header_stats'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'VIP Atelier Welcome Banner', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Highlight VIP service & priority shipping perks on Overview.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_vip_banner" value="1" <?php checked( 'yes' === ( $cfg['show_vip_banner'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Recent Orders & Addresses Cards', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Include latest orders table (with Gift & Points badges) on Overview.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_recent_orders" value="1" <?php checked( 'yes' === ( $cfg['show_recent_orders'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Billing & Shipping Address Cards', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( '2-column responsive address cards with instant AJAX edit links.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="show_addresses" value="1" <?php checked( 'yes' === ( $cfg['show_addresses'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Returns & Withdrawal Tab Integration', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Adds a Returns/Withdrawal tab (supports optional shortcode, custom URL, Terms/Privacy page, or store support fallback) & order-row action.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="enable_widerruf" value="1" <?php checked( 'yes' === ( $cfg['enable_widerruf'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Suppress Green/Blue Info Notices on Account', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Keeps My Account clutter-free while always keeping error messages visible.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="hide_info_notices" value="1" <?php checked( 'yes' === ( $cfg['hide_info_notices'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '2. Default Design System & Mobile Layout', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Select a Ready-Made Account Portal Style (or customize preset & brand colors) to automatically sync your My Account page & Elementor widgets.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<?php
					$acc_styles = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_surface_page_styles( 'my_account' ) : array();
					$acc_pals   = array();
					if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
						foreach ( array( 'atelier', 'editorial', 'obsidian', 'rose_pearl', 'emerald_gold' ) as $ak ) {
							$acc_pals[ $ak ] = Industry_Presets::resolve_palette_for_preset( 'my_account', $ak );
						}
					}
					if ( ! empty( $acc_styles ) ) :
						?>
						<div style="margin-bottom:16px;padding:14px;border-radius:12px;background:#faf8f4;border:1px solid #e6ddd0;">
							<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap;">
								<strong style="font-size:13px;color:#1c1917;"><?php esc_html_e( 'Ready-Made Account Lounge Styles (1-Click Auto-Colors + Layout)', 'wsp-elementor-product' ); ?></strong>
								<label style="font-size:12px;font-weight:600;color:#475569;">
									<input type="checkbox" id="wsp_acc_auto_sync" name="auto_sync_palette" value="1" checked />
									<?php esc_html_e( 'Auto-sync color palette when changing style', 'wsp-elementor-product' ); ?>
								</label>
							</div>
							<input type="hidden" id="wsp_acc_page_style" name="acc_page_style" value="" />
							<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(215px,1fr));gap:10px;">
								<?php foreach ( $acc_styles as $sid => $st ) : ?>
									<?php
									$sp     = (array) ( $st['palette'] ?? array() );
									$is_cur = ( ( $cfg['style_preset'] ?? 'atelier' ) === ( $st['account_preset'] ?? '' ) );
									?>
									<button type="button"
										class="wsp-acc-style-pick"
										data-style-id="<?php echo esc_attr( $sid ); ?>"
										data-preset="<?php echo esc_attr( (string) ( $st['account_preset'] ?? 'atelier' ) ); ?>"
										data-gold="<?php echo esc_attr( (string) ( $sp['secondary'] ?? '#ad8348' ) ); ?>"
										data-ink="<?php echo esc_attr( (string) ( $sp['text'] ?? '#282624' ) ); ?>"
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
						<script>
						(function(){
							var accPal = <?php echo wp_json_encode( $acc_pals ); ?>;
							var btns = document.querySelectorAll('.wsp-acc-style-pick');
							var hid = document.getElementById('wsp_acc_page_style');
							var syncCb = document.getElementById('wsp_acc_auto_sync');
							var preSel = document.getElementById('wsp_acc_preset');
							var gIn = document.getElementById('wsp_acc_gold');
							var iIn = document.getElementById('wsp_acc_ink');
							var rIn = document.getElementById('wsp_acc_rad');
							btns.forEach(function(b){
								b.addEventListener('click', function(){
									btns.forEach(function(x){ x.style.borderColor = '#e2e8f0'; });
									b.style.borderColor = '#b8965a';
									if(hid) hid.value = b.getAttribute('data-style-id') || '';
									if(preSel) preSel.value = b.getAttribute('data-preset') || 'atelier';
									if(!syncCb || syncCb.checked){
										if(gIn) gIn.value = b.getAttribute('data-gold') || '#ad8348';
										if(iIn) iIn.value = b.getAttribute('data-ink') || '#282624';
										if(rIn && b.getAttribute('data-radius')) rIn.value = b.getAttribute('data-radius');
									}
								});
							});
							if(preSel){
								preSel.addEventListener('change', function(){
									if(hid) hid.value = '';
									var p = accPal[this.value];
									if(p && (!syncCb || syncCb.checked)){
										if(gIn) gIn.value = p.secondary || p.accent || '#ad8348';
										if(iIn) iIn.value = p.text || p.accent || '#282624';
										if(rIn && typeof p.radius !== 'undefined') rIn.value = String(p.radius);
									}
								});
							}
						})();
						</script>
					<?php endif; ?>
					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label for="wsp_acc_preset"><?php esc_html_e( 'Visual Preset', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_acc_preset" name="style_preset">
								<option value="atelier" <?php selected( $cfg['style_preset'] ?? 'atelier', 'atelier' ); ?>><?php esc_html_e( 'Atelier Bento Studio (Warm Ivory & Champagne Gold)', 'wsp-elementor-product' ); ?></option>
								<option value="editorial" <?php selected( $cfg['style_preset'] ?? 'atelier', 'editorial' ); ?>><?php esc_html_e( 'Minimal Editorial (Crisp White & Hairlines)', 'wsp-elementor-product' ); ?></option>
								<option value="obsidian" <?php selected( $cfg['style_preset'] ?? 'atelier', 'obsidian' ); ?>><?php esc_html_e( 'Obsidian Gold (Dark Charcoal Header + Gold)', 'wsp-elementor-product' ); ?></option>
								<option value="rose_pearl" <?php selected( $cfg['style_preset'] ?? 'atelier', 'rose_pearl' ); ?>><?php esc_html_e( 'Champagne Rose & Pearl', 'wsp-elementor-product' ); ?></option>
								<option value="emerald_gold" <?php selected( $cfg['style_preset'] ?? 'atelier', 'emerald_gold' ); ?>><?php esc_html_e( 'Royal Emerald & Gold', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_mobnav"><?php esc_html_e( 'Mobile Tab Bar Behavior', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_acc_mobnav" name="mobile_nav_style">
								<option value="pills_wrap" <?php selected( $cfg['mobile_nav_style'] ?? 'pills_wrap', 'pills_wrap' ); ?>><?php esc_html_e( 'Responsive Pill Grid (All tabs visible, zero clipping)', 'wsp-elementor-product' ); ?></option>
								<option value="pills_scroll" <?php selected( $cfg['mobile_nav_style'] ?? 'pills_wrap', 'pills_scroll' ); ?>><?php esc_html_e( 'Horizontal Snap Strip (Compact 1-row)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_gold"><?php esc_html_e( 'Primary Accent Color (Gold)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_acc_gold" type="text" name="brand_gold" value="<?php echo esc_attr( (string) ( $cfg['brand_gold'] ?? '#ad8348' ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_ink"><?php esc_html_e( 'Primary Ink / Charcoal Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_acc_ink" type="text" name="brand_ink" value="<?php echo esc_attr( (string) ( $cfg['brand_ink'] ?? '#282624' ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_rad"><?php esc_html_e( 'Card Border Radius (px)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_acc_rad" type="number" min="0" max="32" name="card_radius" value="<?php echo absint( $cfg['card_radius'] ?? 16 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_vip_title"><?php esc_html_e( 'VIP Banner Title Override (Optional)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_acc_vip_title" type="text" name="vip_title" value="<?php echo esc_attr( (string) ( $cfg['vip_title'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Leave blank for multilingual default', 'wsp-elementor-product' ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_vip_desc"><?php esc_html_e( 'VIP Banner Subtitle Override (Optional)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_acc_vip_desc" type="text" name="vip_desc" value="<?php echo esc_attr( (string) ( $cfg['vip_desc'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Leave blank for multilingual default', 'wsp-elementor-product' ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_ret_sc"><?php esc_html_e( 'Returns Form Shortcode (Optional)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_acc_ret_sc" type="text" name="return_shortcode" value="<?php echo esc_attr( (string) ( $cfg['return_shortcode'] ?? '[withbuea_form]' ) ); ?>" placeholder="[withbuea_form]" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_acc_ret_url"><?php esc_html_e( 'Fallback Returns Page URL (Optional)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_acc_ret_url" type="url" name="return_custom_url" value="<?php echo esc_attr( (string) ( $cfg['return_custom_url'] ?? '' ) ); ?>" placeholder="https://example.com/returns" />
						</div>
					</div>
					<div class="wsp-hub-save-bar">
						<button type="submit" class="button button-primary button-hero">
							<?php esc_html_e( 'Save Account Dashboard & Sync Settings', 'wsp-elementor-product' ); ?>
						</button>
					</div>
				</section>
			</form>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Coupon Wallet Cache Maintenance', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Coupons inside customer wallets refresh automatically on coupon edits or orders; click below to flush all wallet caches immediately.', 'wsp-elementor-product' ); ?></p>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_FLUSH_CPN ); ?>" />
						<?php wp_nonce_field( self::NONCE_FLUSH_CPN ); ?>
						<button type="submit" class="button button-secondary">
							<span class="dashicons dashicons-update" style="vertical-align:text-bottom;"></span>
							<?php esc_html_e( 'Flush Coupon Wallet Cache', 'wsp-elementor-product' ); ?>
						</button>
					</form>
				</div>
			</section>

			<?php
			Admin_Hub::render_surface_widgets_card(
				'my_account',
				array( 'likadeo_account_dashboard', 'wsp_auth_studio' ),
				array(
					array(
						'code' => '[veltron_account_dashboard]',
						'desc' => __( 'Embed the full Customer Account Portal with Loyalty & Gift Studio.', 'wsp-elementor-product' ),
					),
					array(
						'code' => '[likadeo_dashboard]',
						'desc' => __( 'Legacy-compatible Customer Account shortcode alias.', 'wsp-elementor-product' ),
					),
					array(
						'code' => '[veltron_auth]',
						'desc' => __( 'Embed the Login, Register, SMS/Email OTP & Google Auth box on any page.', 'wsp-elementor-product' ),
					),
					array(
						'code' => '[veltron_auth_trigger]',
						'desc' => __( 'Header Sign-In Button opening the Auth Studio modal (works with every theme).', 'wsp-elementor-product' ),
					),
				)
			);
			?>
		</div>
		<?php
	}
}
