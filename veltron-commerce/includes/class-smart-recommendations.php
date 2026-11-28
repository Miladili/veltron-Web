<?php
/**
 * Personalized Product Recommendations, Minimal Archive Carousel, Multi-Mode Similar Nudges & Smart Related Engine.
 *
 * Designed for ultra-lightweight footprint & zero page-load bloat:
 *  - Cached customer purchase & wishlist affinity profile (`_wsp_affinity_profile_v1`, 6h TTL)
 *  - Compact numeric guest cookie / localStorage bridge compatible with full-page caches
 *  - Minimalist personalized category + product carousel row injected cleanly into Shop/AuraShop Archives,
 *    Account Overview, `[wsp_personalized_carousel]` shortcode, and `wsp_personalized_carousel` Elementor widget
 *  - Multi-mode lazy-loaded Similar Product Notifications (Smart Popup, Slide-In Drawer, Floating Dock Bar)
 *    triggered on Next Visit or behavioral intent with strict frequency cooldowns
 *  - Co-purchase & multi-signal Smart Related Products scoring (`get_smart_related_ids`)
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Smart_Recommendations {

	const OPTION_KEY        = 'wsp_smart_rec_settings';
	const MENU_SLUG         = 'wsp-recommendations';
	const NONCE_ADMIN       = 'wsp_smart_rec_save';
	const USER_META_PROFILE = '_wsp_affinity_profile_v1';
	const AJAX_NUDGE        = 'wsp_get_smart_nudge';
	const AJAX_CAROUSEL     = 'wsp_get_personalized_row';

	/**
	 * Cached config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Track if assets were enqueued this request.
	 *
	 * @var bool
	 */
	private static $assets_enqueued = false;

	/**
	 * Guard against duplicate archive carousel injection on the same page.
	 *
	 * @var bool
	 */
	private static $archive_rendered = false;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		$popup_studio_file = WSP_PLUGIN_DIR . 'includes/class-popup-studio.php';
		if ( file_exists( $popup_studio_file ) ) {
			require_once $popup_studio_file;
			Popup_Studio::init();
		}

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 25 );
			add_action( 'admin_post_' . self::NONCE_ADMIN, array( __CLASS__, 'handle_admin_save' ) );
		}

		$hub_enabled = ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || Admin_Hub::is_feature_enabled( 'smart_recommendations' );
		$has_popups  = class_exists( __NAMESPACE__ . '\\Popup_Studio' ) && ( Popup_Studio::has_active_campaigns() || Popup_Studio::should_load_storefront_runtime() );
		if ( $hub_enabled || $has_popups ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 15 );
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_global_nudge_assets' ), 95 );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		// Invalidate cached customer affinity profile whenever an order finishes or cart updates.
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_order_finished' ), 20, 2 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_order_finished' ), 20, 2 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'on_add_to_cart_affinity' ), 20, 2 );

		// Shop & category archive auto-injection intentionally removed so store archives only show Shop/Filter widgets placed by the store owner.
		// Place the upgraded Personalized Carousel anywhere via Elementor (`wsp_personalized_carousel` in the Shop/AuraShop category) or shortcode `[veltron_personalized_carousel]`.

		// Shortcodes for custom placement anywhere & inside custom Elementor Nudge Templates.
		add_shortcode( 'wsp_personalized_carousel', array( __CLASS__, 'shortcode_personalized_carousel' ) );
		add_shortcode( 'veltron_personalized_carousel', array( __CLASS__, 'shortcode_personalized_carousel' ) );
		add_shortcode( 'wsp_nudge_product_card', array( __CLASS__, 'shortcode_nudge_product_card' ) );
		add_shortcode( 'wsp_nudge_product_title', array( __CLASS__, 'shortcode_nudge_product_title' ) );
		add_shortcode( 'wsp_nudge_product_price', array( __CLASS__, 'shortcode_nudge_product_price' ) );
		add_shortcode( 'wsp_nudge_product_image', array( __CLASS__, 'shortcode_nudge_product_image' ) );
		add_shortcode( 'wsp_nudge_product_cta', array( __CLASS__, 'shortcode_nudge_product_cta' ) );

		// Lightweight deferred AJAX endpoints.
		add_action( 'wp_ajax_' . self::AJAX_NUDGE, array( __CLASS__, 'ajax_get_smart_nudge' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_NUDGE, array( __CLASS__, 'ajax_get_smart_nudge' ) );
		add_action( 'wp_ajax_' . self::AJAX_CAROUSEL, array( __CLASS__, 'ajax_get_personalized_row' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_CAROUSEL, array( __CLASS__, 'ajax_get_personalized_row' ) );
	}

	/**
	 * Check whether Personalized Recommendations Engine is enabled & licensed.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'smart_recommendations' ) ) {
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
	public static function get_defaults(): array {
		return array(
			'enabled'                     => 'yes',
			'archive_carousel_enabled'    => 'no',
			'archive_cats_enabled'        => 'yes',
			'max_carousel_items'          => 8,
			'smart_related_enabled'       => 'yes',
			'similar_nudge_enabled'       => 'yes',
			'nudge_design'                => 'minimal_card', // minimal_card | glass_spotlight | custom_elementor.
			'nudge_elementor_template_id' => 0,
			'nudge_style'                 => 'slide_in',     // slide_in | smart_popup | floating_dock | auto_rotate.
			'nudge_position'              => 'bottom_start', // bottom_start | bottom_end | bottom_center.
			'nudge_offset_bottom'         => 24,
			'nudge_offset_side'           => 24,
			'nudge_pages'                 => 'all_pages',    // all_pages | home_and_shop | shop_and_product | product_only.
			'nudge_trigger'               => 'both',         // both | next_visit | smart_intent | time_delay.
			'nudge_delay_sec'             => 3,
			'nudge_scroll_pct'            => 50,
			'nudge_cooldown_hours'        => 24,
			'nudge_max_items'             => 1,
			'custom_carousel_title'       => '',
			'custom_cats_title'           => '',
			'accent_color'                => '',
			'gold_color'                  => '',
			'surface_color'               => '',
			'border_color'                => '',
			'ink_color'                   => '',
			'muted_color'                 => '',
		);
	}

	/**
	 * Return merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config(): array {
		if ( null !== self::$config_cache ) {
			return self::$config_cache;
		}
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$cfg = array_merge( self::get_defaults(), $saved );
		// Migrate deprecated legacy indigo tokens persisted from earlier versions to active palette.
		$legacy_indigos = array( '#4f4' . '6e5', '#636' . '6f1', '#433' . '8ca', '#312' . 'e81' );
		foreach ( array( 'accent_color', 'gold_color', 'ink_color' ) as $ck ) {
			if ( ! empty( $cfg[ $ck ] ) && in_array( strtolower( trim( (string) $cfg[ $ck ] ) ), $legacy_indigos, true ) ) {
				$cfg[ $ck ] = '';
			}
		}
		self::$config_cache = $cfg;
		return self::$config_cache;
	}

	/**
	 * Persist config.
	 *
	 * @param array<string, mixed> $config Config array.
	 */
	public static function save_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$config_cache = null;
	}

	/**
	 * Localized UI dictionary across DE / FR / FA / EN.
	 */
	public static function i18n( string $key, string $lang = '' ): string {
		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$l = strtolower( substr( $lang, 0, 2 ) );
		if ( ! in_array( $l, array( 'de', 'fr', 'fa', 'en' ), true ) ) {
			$l = 'en';
		}

		$dict = array(
			'picked_for_you'     => array( 'de' => 'Für Sie ausgewählt', 'fr' => 'Sélectionné pour vous', 'fa' => 'پیشنهاد ویژه بر اساس سلیقه شما', 'en' => 'Picked For You' ),
			'picked_sub'         => array( 'de' => 'Basierend auf Ihren Bestellungen & Interessen', 'fr' => 'Basé sur vos achats et centres d’intérêt', 'fa' => 'چیدمان هوشمند بر اساس خریدها و علایق شما', 'en' => 'Personalized from your purchases & interests' ),
			'top_cats'           => array( 'de' => 'Ihre bevorzugten Kategorien', 'fr' => 'Vos catégories préférées', 'fa' => 'دسته‌بندی‌های محبوب شما', 'en' => 'Your Top Categories' ),
			'similar_title_next' => array( 'de' => 'Willkommen zurück — ähnliche Empfehlungen', 'fr' => 'Bon retour — articles similaires pour vous', 'fa' => 'خوش آمدید — محصولات مشابه علایق شما', 'en' => 'Welcome Back — Similar Finds' ),
			'similar_title_view' => array( 'de' => 'Ähnliche Produkte, die dazu passen', 'fr' => 'Produits similaires qui pourraient vous plaire', 'fa' => 'محصولات مشابه پیشنهادی برای شما', 'en' => 'Similar Products You Might Love' ),
			'similar_sub'        => array( 'de' => 'Passend zu Ihrem letzten Interesse zusammengestellt.', 'fr' => 'Sélectionnés selon vos derniers articles consultés.', 'fa' => 'انتخاب‌شده متناسب با آخرین محصولاتی که پسندیده‌اید.', 'en' => 'Curated to match items you recently explored.' ),
			'view_item'          => array( 'de' => 'Ansehen', 'fr' => 'Voir', 'fa' => 'مشاهده', 'en' => 'View' ),
			'not_now'            => array( 'de' => 'Später', 'fr' => 'Plus tard', 'fa' => 'الان نه', 'en' => 'Not now' ),
			'dock_label'         => array( 'de' => 'Ähnliche Empfehlungen', 'fr' => 'Suggestions similaires', 'fa' => 'پیشنهادهای مشابه شما', 'en' => 'Similar Picks' ),
			'all_products'       => array( 'de' => 'Alle', 'fr' => 'Tout', 'fa' => 'همه', 'en' => 'All' ),
			'last_viewed_badge'  => array( 'de' => 'Zuletzt angesehen', 'fr' => 'Vu récemment', 'fa' => 'آخرین بازدید شما', 'en' => 'Recently Viewed' ),
			'remove_cat_label'   => array( 'de' => 'Kategorie entfernen', 'fr' => 'Retirer la catégorie', 'fa' => 'حذف دسته‌بندی', 'en' => 'Remove category' ),
		);

		return $dict[ $key ][ $l ] ?? ( $dict[ $key ]['en'] ?? '' );
	}

	/**
	 * Register deferred lightweight CSS/JS for Growth Engine (Recommendations & Price Drop Alerts).
	 */
	public static function register_assets(): void {
		$ge_css_path = WSP_PLUGIN_DIR . 'assets/css/wsp-growth-engine.css';
		$ge_js_path  = WSP_PLUGIN_DIR . 'assets/js/wsp-growth-engine.js';
		$ge_css_ver  = file_exists( $ge_css_path ) ? WSP_VERSION . '.' . (string) filemtime( $ge_css_path ) : WSP_VERSION;
		$ge_js_ver   = file_exists( $ge_js_path ) ? WSP_VERSION . '.' . (string) filemtime( $ge_js_path ) : WSP_VERSION;

		if ( ! wp_style_is( 'wsp-growth-engine', 'registered' ) ) {
			wp_register_style(
				'wsp-growth-engine',
				WSP_PLUGIN_URL . 'assets/css/wsp-growth-engine.css',
				array(),
				$ge_css_ver
			);
		}
		if ( ! wp_script_is( 'wsp-growth-engine', 'registered' ) ) {
			wp_register_script(
				'wsp-growth-engine',
				WSP_PLUGIN_URL . 'assets/js/wsp-growth-engine.js',
				array(),
				$ge_js_ver,
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
	}

	/**
	 * Enqueue Growth Engine assets & lightweight config object cleanly once per request.
	 */
	public static function enqueue_assets(): void {
		if ( self::$assets_enqueued || is_admin() ) {
			return;
		}
		self::register_assets();
		self::$assets_enqueued = true;

		wp_enqueue_style( 'wsp-growth-engine' );
		wp_enqueue_script( 'wsp-growth-engine' );

		$cfg  = self::get_config();
		$prof = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_active_profile() : array();
		if ( empty( $prof['accent'] ) && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$prof = Industry_Presets::get_vertical( 'jewelry_luxury' );
		}
		$ge_accent  = sanitize_hex_color( (string) ( $cfg['accent_color'] ?: ( $prof['accent'] ?? '#1C1917' ) ) ) ?: '#1C1917';
		$ge_gold    = sanitize_hex_color( (string) ( $cfg['gold_color'] ?: ( $prof['secondary'] ?? '#B8965A' ) ) ) ?: '#B8965A';
		$ge_surface = sanitize_hex_color( (string) ( $cfg['surface_color'] ?: ( $prof['surface'] ?? '#FAF8F4' ) ) ) ?: '#FAF8F4';
		$ge_border  = sanitize_hex_color( (string) ( $cfg['border_color'] ?: ( $prof['border'] ?? '#EAE2D3' ) ) ) ?: '#EAE2D3';
		$ge_ink     = sanitize_hex_color( (string) ( $cfg['ink_color'] ?: ( $prof['text'] ?? '#1C1917' ) ) ) ?: '#1C1917';
		$ge_muted   = sanitize_hex_color( (string) ( $cfg['muted_color'] ?: ( $prof['muted'] ?? '#6E6459' ) ) ) ?: '#6E6459';
		$ge_css     = sprintf(
			':root,.wsp-pers-strip,.wsp-pda-box,.wsp-nudge-slide,.wsp-nudge-popup,.wsp-nudge-dock,.wsp-acc-pda-card,.wsp-sp-card{--wsp-ge-accent:%1$s;--wsp-ge-gold:%2$s;--wsp-ge-surface:%3$s;--wsp-ge-border:%4$s;--wsp-ge-ink:%5$s;--wsp-ge-muted:%6$s;}',
			esc_attr( $ge_accent ),
			esc_attr( $ge_gold ),
			esc_attr( $ge_surface ),
			esc_attr( $ge_border ),
			esc_attr( $ge_ink ),
			esc_attr( $ge_muted )
		);
		wp_add_inline_style( 'wsp-growth-engine', $ge_css );
		$is_prod = function_exists( 'is_product' ) && is_product();
		$is_cat  = function_exists( 'is_product_category' ) && is_product_category();
		$prod_id = 0;
		$cat_ids = array();

		if ( $is_prod ) {
			$prod_id = (int) get_queried_object_id();
			if ( $prod_id > 0 ) {
				$terms = wp_get_post_terms( $prod_id, 'product_cat', array( 'fields' => 'ids' ) );
				if ( is_array( $terms ) ) {
					$cat_ids = array_values( array_map( 'absint', $terms ) );
				}
			}
		} elseif ( $is_cat ) {
			$qobj = get_queried_object();
			if ( $qobj && ! empty( $qobj->term_id ) ) {
				$cat_ids = array( (int) $qobj->term_id );
			}
		}

		// Also detect active URL category filter params (e.g. ?as_cat=... or ?product_cat=...).
		foreach ( array( 'as_cat', 'product_cat', 'filter_cat' ) as $param ) {
			if ( ! empty( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$raw_val = sanitize_text_field( wp_unslash( (string) $_GET[ $param ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				foreach ( explode( ',', $raw_val ) as $piece ) {
					$piece = trim( $piece );
					if ( '' === $piece ) {
						continue;
					}
					if ( is_numeric( $piece ) ) {
						$cat_ids[] = absint( $piece );
					} else {
						$t = get_term_by( 'slug', $piece, 'product_cat' );
						if ( $t instanceof \WP_Term ) {
							$cat_ids[] = (int) $t->term_id;
						}
					}
				}
			}
		}
		$cat_ids = array_values( array_unique( array_filter( $cat_ids ) ) );

		// Lightweight slug -> term_id map so JS can also detect clicks on store/filter category links immediately.
		$cat_slug_map = array();
		$all_cats     = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'number'     => 60,
				'fields'     => 'all',
			)
		);
		if ( is_array( $all_cats ) ) {
			foreach ( $all_cats as $ct ) {
				if ( $ct instanceof \WP_Term && 'uncategorized' !== $ct->slug ) {
					$cat_slug_map[ $ct->slug ] = (int) $ct->term_id;
				}
			}
		}

		$pda_on     = class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && Price_Drop_Wishlist::is_enabled();
		$has_popups = class_exists( __NAMESPACE__ . '\\Popup_Studio' ) && ( Popup_Studio::has_active_campaigns() || Popup_Studio::should_load_storefront_runtime() );
		$is_front   = self::is_front_page_context();
		$is_shop    = function_exists( 'is_shop' ) && is_shop();
		$is_cart    = function_exists( 'is_cart' ) && is_cart();
		$is_chk     = function_exists( 'is_checkout' ) && is_checkout();
		$cart_count = ( function_exists( 'WC' ) && WC()->cart ) ? (int) WC()->cart->get_cart_contents_count() : 0;
		$cur_lang   = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		$preview_id = '';
		if ( ! empty( $_GET['wsp_preview_popup'] ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$preview_id = sanitize_key( wp_unslash( (string) $_GET['wsp_preview_popup'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		$popup_i18n = class_exists( __NAMESPACE__ . '\\Popup_Studio' ) ? Popup_Studio::get_frontend_i18n( $cur_lang ) : array();

		wp_localize_script(
			'wsp-growth-engine',
			'wspGrowthData',
			array(
				'ajaxUrl'           => class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_ajax_url() : admin_url( 'admin-ajax.php' ),
				'fallbackAjaxUrl'   => admin_url( 'admin-ajax.php' ),
				'nonce'             => wp_create_nonce( 'wsp_ajax_nonce' ),
				'lang'              => $cur_lang,
				'isRtl'             => is_rtl(),
				'isLoggedIn'        => is_user_logged_in() ? 1 : 0,
				'isFront'           => $is_front ? 1 : 0,
				'isShop'            => $is_shop ? 1 : 0,
				'isProduct'         => $is_prod ? 1 : 0,
				'isCategory'        => $is_cat ? 1 : 0,
				'isCart'            => $is_cart ? 1 : 0,
				'isCheckout'        => $is_chk ? 1 : 0,
				'cartCount'         => $cart_count,
				'hasPopups'         => $has_popups ? 1 : 0,
				'previewPopupId'    => $preview_id,
				'popupI18n'         => $popup_i18n,
				'productId'         => $prod_id,
				'catIds'            => $cat_ids,
				'catSlugMap'        => $cat_slug_map,
				'recEnabled'        => self::is_enabled() ? 1 : 0,
				'nudgeEnabled'      => ( self::is_enabled() && 'yes' === ( $cfg['similar_nudge_enabled'] ?? 'yes' ) ) ? 1 : 0,
				'nudgeDesign'       => (string) ( $cfg['nudge_design'] ?? 'minimal_card' ),
				'nudgeStyle'        => (string) ( $cfg['nudge_style'] ?? 'slide_in' ),
				'nudgePosition'     => (string) ( $cfg['nudge_position'] ?? 'bottom_start' ),
				'nudgeOffsetBottom' => max( 8, min( 180, (int) ( $cfg['nudge_offset_bottom'] ?? 24 ) ) ),
				'nudgeOffsetSide'   => max( 8, min( 180, (int) ( $cfg['nudge_offset_side'] ?? 24 ) ) ),
				'nudgeTrigger'      => (string) ( $cfg['nudge_trigger'] ?? 'both' ),
				'nudgeDelaySec'     => max( 1, min( 60, (int) ( $cfg['nudge_delay_sec'] ?? 3 ) ) ),
				'nudgeScrollPct'    => max( 15, min( 90, (int) ( $cfg['nudge_scroll_pct'] ?? 50 ) ) ),
				'cooldownHours'     => max( 1, (int) ( $cfg['nudge_cooldown_hours'] ?? 24 ) ),
				'pdaEnabled'        => $pda_on ? 1 : 0,
				'i18n'              => array(
					'watching'        => __( 'Watching Price Drops', 'wsp-elementor-product' ),
					'notify'          => __( 'Notify Me on Price Drop', 'wsp-elementor-product' ),
					'restockWatching' => __( 'On Restock Waitlist', 'wsp-elementor-product' ),
					'restockNotify'   => __( 'Notify Me When Back in Stock', 'wsp-elementor-product' ),
					'activeLbl'       => __( 'Active', 'wsp-elementor-product' ),
					'alertLbl'        => __( 'Price Alert', 'wsp-elementor-product' ),
					'waitlistLbl'     => __( 'Waitlist', 'wsp-elementor-product' ),
					'saving'          => __( 'Saving...', 'wsp-elementor-product' ),
					'err'             => __( 'Please check your input and try again.', 'wsp-elementor-product' ),
					'dockLbl'         => self::i18n( 'dock_label' ),
					'notNow'          => self::i18n( 'not_now' ),
					'view'            => self::i18n( 'view_item' ),
				),
			)
		);
	}

	/**
	 * Detect front page across standard WordPress, Elementor static home, and Polylang/WPML translated homepages.
	 */
	private static function is_front_page_context(): bool {
		if ( is_front_page() || is_home() ) {
			return true;
		}
		if ( is_page() ) {
			$front_id = (int) get_option( 'page_on_front' );
			$cur_pid  = (int) get_queried_object_id();
			if ( $front_id > 0 && $cur_pid > 0 ) {
				if ( $cur_pid === $front_id ) {
					return true;
				}
				if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) && Polylang_Compat::translate_post_id( $front_id ) === $cur_pid ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Load deferred growth script only on storefront pages where popups, nudges, product tracking, or carousels apply.
	 */
	public static function maybe_enqueue_global_nudge_assets(): void {
		if ( is_admin() ) {
			return;
		}
		$cfg        = self::get_config();
		$nudge_on   = self::is_enabled() && ( 'yes' === ( $cfg['similar_nudge_enabled'] ?? 'yes' ) );
		$has_popups = class_exists( __NAMESPACE__ . '\\Popup_Studio' ) && ( Popup_Studio::has_active_campaigns() || Popup_Studio::should_load_storefront_runtime() );
		$is_chk     = function_exists( 'is_checkout' ) && is_checkout();
		$is_cart    = function_exists( 'is_cart' ) && is_cart();
		$is_wc      = function_exists( 'is_woocommerce' ) && is_woocommerce();
		$is_prod    = function_exists( 'is_product' ) && is_product();
		$is_acc     = function_exists( 'is_account_page' ) && is_account_page();
		$is_front   = self::is_front_page_context();
		$nudge_ok   = false;

		if ( $nudge_on && ! $is_chk ) {
			$pages = (string) ( $cfg['nudge_pages'] ?? 'all_pages' );
			if ( 'all_pages' === $pages ) {
				$nudge_ok = ! $is_cart;
			} elseif ( 'home_and_shop' === $pages ) {
				$nudge_ok = $is_front || $is_wc;
			} elseif ( 'shop_and_product' === $pages ) {
				$nudge_ok = $is_wc;
			} elseif ( 'product_only' === $pages ) {
				$nudge_ok = $is_prod;
			}
		}

		$is_shop_ctx = $is_wc || $is_cart || $is_acc || $is_front;
		if ( ( $has_popups && ! $is_chk ) || $nudge_ok || ( $is_shop_ctx && class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && Price_Drop_Wishlist::is_enabled() ) ) {
			self::enqueue_assets();
		}
	}

	/**
	 * Invalidate cached user affinity profile cleanly.
	 */
	public static function invalidate_user_profile( int $user_id ): void {
		if ( $user_id > 0 ) {
			delete_user_meta( $user_id, self::USER_META_PROFILE );
		}
	}

	/**
	 * Hooked to completed/processing orders so customer affinity cache updates automatically.
	 *
	 * @param int       $order_id Order ID.
	 * @param \WC_Order $order    Order object.
	 */
	public static function on_order_finished( int $order_id, $order = null ): void {
		try {
			if ( ! ( $order instanceof \WC_Order ) ) {
				$order = wc_get_order( $order_id );
			}
			if ( ! ( $order instanceof \WC_Order ) ) {
				return;
			}
			$uid = (int) $order->get_customer_id();
			if ( $uid > 0 ) {
				self::invalidate_user_profile( $uid );
			}
			// Clear co-purchase caches for purchased items so smart related stays fresh.
			foreach ( $order->get_items() as $item ) {
				if ( $item instanceof \WC_Order_Item_Product ) {
					$pid = (int) $item->get_product_id();
					if ( $pid > 0 ) {
						delete_transient( 'wsp_copurch_' . $pid );
					}
				}
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Smart_Recommendations::on_order_finished' );
			}
		}
	}

	/**
	 * Analyze a customer's past purchases, price alerts, wishlist signals & recent browsing into a compact weighted profile.
	 * Cached in user_meta for 6h to eliminate repeated order/term queries on storefront loads.
	 *
	 * @param int                  $user_id        User ID (0 for guest).
	 * @param array<string, mixed> $client_signals Optional guest cat_ids/product_ids from lightweight cookie/localStorage.
	 * @return array<string, mixed>
	 */
	public static function get_customer_affinity_profile( int $user_id = 0, array $client_signals = array() ): array {
		if ( $user_id <= 0 && is_user_logged_in() ) {
			$user_id = get_current_user_id();
		}

		$profile = array(
			'cat_scores'    => array(),
			'purchased_ids' => array(),
			'seed_ids'      => array(),
			'avg_price'     => 0.0,
			'order_count'   => 0,
			'built_at'      => time(),
		);

		if ( $user_id > 0 ) {
			$cached = get_user_meta( $user_id, self::USER_META_PROFILE, true );
			if ( is_array( $cached ) && ! empty( $cached['built_at'] ) && ( time() - (int) $cached['built_at'] ) < ( 6 * HOUR_IN_SECONDS ) ) {
				$profile = $cached;
			} else {
				$profile = self::build_user_affinity_profile( $user_id );
				update_user_meta( $user_id, self::USER_META_PROFILE, $profile );
			}
		}

		// Merge weighted client category scores (`cat_weights` or cookie `wsp_aff_cat_weights`) so repeatedly viewed/used categories dominate.
		$raw_weights = array();
		if ( ! empty( $client_signals['cat_weights'] ) && is_array( $client_signals['cat_weights'] ) ) {
			$raw_weights = $client_signals['cat_weights'];
		} elseif ( ! empty( $_COOKIE['wsp_aff_cat_weights'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$pairs = explode( ',', sanitize_text_field( wp_unslash( (string) $_COOKIE['wsp_aff_cat_weights'] ) ) );
			foreach ( $pairs as $pair ) {
				if ( false !== strpos( $pair, ':' ) ) {
					list( $k, $v ) = array_pad( explode( ':', $pair, 2 ), 2, '0' );
					if ( absint( $k ) > 0 && absint( $v ) > 0 ) {
						$raw_weights[ absint( $k ) ] = absint( $v );
					}
				}
			}
		}
		foreach ( $raw_weights as $cid => $wt ) {
			$cid = absint( $cid );
			$wt  = max( 1, min( 200, absint( $wt ) ) );
			if ( $cid > 0 ) {
				$profile['cat_scores'][ $cid ] = (int) ( $profile['cat_scores'][ $cid ] ?? 0 ) + ( $wt * 2 );
			}
		}

		// Merge lightweight client browsing signals (cookie `wsp_aff_cats` / `wsp_aff_last` or AJAX payload).
		$guest_cats = array();
		if ( ! empty( $client_signals['cat_ids'] ) && is_array( $client_signals['cat_ids'] ) ) {
			$guest_cats = array_map( 'absint', $client_signals['cat_ids'] );
		} elseif ( ! empty( $_COOKIE['wsp_aff_cats'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_c      = sanitize_text_field( wp_unslash( (string) $_COOKIE['wsp_aff_cats'] ) );
			$guest_cats = array_filter( array_map( 'absint', explode( ',', $raw_c ) ) );
		}
		foreach ( array_slice( $guest_cats, 0, 12 ) as $idx => $cid ) {
			if ( $cid > 0 ) {
				$profile['cat_scores'][ $cid ] = (int) ( $profile['cat_scores'][ $cid ] ?? 0 ) + max( 2, 5 - (int) floor( $idx / 2 ) );
			}
		}

		$guest_prods = array();
		if ( ! empty( $client_signals['product_ids'] ) && is_array( $client_signals['product_ids'] ) ) {
			$guest_prods = array_map( 'absint', $client_signals['product_ids'] );
		} elseif ( ! empty( $_COOKIE['wsp_aff_last'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw_p       = sanitize_text_field( wp_unslash( (string) $_COOKIE['wsp_aff_last'] ) );
			$guest_prods = array_filter( array_map( 'absint', explode( ',', $raw_p ) ) );
		}
		// Place most recently viewed browser products FIRST so last_viewed_id accurately leads recommendations.
		$ordered_seeds = array();
		foreach ( array_slice( $guest_prods, 0, 10 ) as $gp ) {
			if ( $gp > 0 ) {
				$ordered_seeds[] = $gp;
				$g_terms         = wp_get_post_terms( $gp, 'product_cat', array( 'fields' => 'ids' ) );
				if ( is_array( $g_terms ) ) {
					foreach ( $g_terms as $gtid ) {
						$gtid = (int) $gtid;
						if ( $gtid > 0 ) {
							$profile['cat_scores'][ $gtid ] = (int) ( $profile['cat_scores'][ $gtid ] ?? 0 ) + 2;
						}
					}
				}
			}
		}
		foreach ( (array) ( $profile['seed_ids'] ?? array() ) as $existing_seed ) {
			$existing_seed = absint( $existing_seed );
			if ( $existing_seed > 0 && ! in_array( $existing_seed, $ordered_seeds, true ) ) {
				$ordered_seeds[] = $existing_seed;
			}
		}
		$profile['seed_ids']       = $ordered_seeds;
		$profile['last_viewed_id'] = (int) ( $ordered_seeds[0] ?? 0 );

		// Remove categories explicitly dismissed by the shopper (`×` button or `wsp_aff_excl_cats`).
		$excluded_cats = array();
		if ( ! empty( $client_signals['excluded_cats'] ) && is_array( $client_signals['excluded_cats'] ) ) {
			$excluded_cats = array_map( 'absint', $client_signals['excluded_cats'] );
		} elseif ( ! empty( $_COOKIE['wsp_aff_excl_cats'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$excluded_cats = array_filter( array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( (string) $_COOKIE['wsp_aff_excl_cats'] ) ) ) ) );
		}
		foreach ( $excluded_cats as $ex_cid ) {
			if ( $ex_cid > 0 ) {
				unset( $profile['cat_scores'][ $ex_cid ] );
				if ( function_exists( 'pll_get_term_translations' ) ) {
					foreach ( (array) pll_get_term_translations( $ex_cid ) as $tr_cid ) {
						unset( $profile['cat_scores'][ (int) $tr_cid ] );
					}
				}
			}
		}
		$profile['excluded_cats'] = array_values( array_unique( array_filter( $excluded_cats ) ) );

		if ( ! empty( $profile['cat_scores'] ) ) {
			arsort( $profile['cat_scores'] );
		}

		return $profile;
	}

	/**
	 * Track add-to-cart affinity for logged-in users so repeated or new category usage is reflected immediately.
	 *
	 * @param string $cart_item_key Cart key.
	 * @param int    $product_id    Product ID.
	 */
	public static function on_add_to_cart_affinity( $cart_item_key = '', $product_id = 0 ): void {
		unset( $cart_item_key );
		$uid = is_user_logged_in() ? get_current_user_id() : 0;
		if ( $uid > 0 && absint( $product_id ) > 0 ) {
			self::invalidate_user_profile( $uid );
		}
	}

	/**
	 * Build fresh weighted affinity profile from up to 15 recent completed/processing orders + SQL signals.
	 *
	 * @return array<string, mixed>
	 */
	private static function build_user_affinity_profile( int $user_id ): array {
		$cat_scores    = array();
		$purchased_ids = array();
		$seed_ids      = array();
		$price_sum     = 0.0;
		$price_cnt     = 0;
		$order_count   = 0;

		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'customer_id' => $user_id,
					'status'      => array( 'wc-completed', 'wc-processing' ),
					'limit'       => 15,
					'orderby'     => 'date',
					'order'       => 'DESC',
					'return'      => 'objects',
				)
			);
			foreach ( (array) $orders as $order ) {
				if ( ! ( $order instanceof \WC_Order ) ) {
					continue;
				}
				++$order_count;
				foreach ( $order->get_items() as $item ) {
					if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
						continue;
					}
					$pid = (int) $item->get_product_id();
					if ( $pid <= 0 ) {
						continue;
					}
					$purchased_ids[] = $pid;
					$seed_ids[]      = $pid;

					$qty   = max( 1, (int) $item->get_quantity() );
					$total = (float) $item->get_total();
					if ( $total > 0 ) {
						$price_sum += ( $total / $qty );
						++$price_cnt;
					}
					$terms = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
					if ( is_array( $terms ) ) {
						foreach ( $terms as $tid ) {
							$tid                = (int) $tid;
							$cat_scores[ $tid ] = (int) ( $cat_scores[ $tid ] ?? 0 ) + 5;
						}
					}
				}
			}
		}

		// Merge wishlist & price drop signals from ultra-light SQL table.
		if ( class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) ) {
			$sigs = Price_Drop_Wishlist::get_user_dashboard_signals( $user_id );
			foreach ( (array) ( $sigs['alerts'] ?? array() ) as $al ) {
				$apid = (int) ( $al['product_id'] ?? 0 );
				if ( $apid <= 0 ) {
					continue;
				}
				$seed_ids[] = $apid;
				$terms      = wp_get_post_terms( $apid, 'product_cat', array( 'fields' => 'ids' ) );
				if ( is_array( $terms ) ) {
					foreach ( $terms as $tid ) {
						$tid                = (int) $tid;
						$cat_scores[ $tid ] = (int) ( $cat_scores[ $tid ] ?? 0 ) + 4;
					}
				}
			}
			foreach ( (array) ( $sigs['wishlist'] ?? array() ) as $wl ) {
				$wpid = (int) ( $wl['product_id'] ?? 0 );
				if ( $wpid <= 0 ) {
					continue;
				}
				$seed_ids[] = $wpid;
				$terms      = wp_get_post_terms( $wpid, 'product_cat', array( 'fields' => 'ids' ) );
				if ( is_array( $terms ) ) {
					foreach ( $terms as $tid ) {
						$tid                = (int) $tid;
						$cat_scores[ $tid ] = (int) ( $cat_scores[ $tid ] ?? 0 ) + 3;
					}
				}
			}
		}

		arsort( $cat_scores );
		return array(
			'cat_scores'    => $cat_scores,
			'purchased_ids' => array_values( array_unique( $purchased_ids ) ),
			'seed_ids'      => array_values( array_unique( $seed_ids ) ),
			'avg_price'     => $price_cnt > 0 ? round( $price_sum / $price_cnt, 2 ) : 0.0,
			'order_count'   => $order_count,
			'built_at'      => time(),
		);
	}

	/**
	 * Rank store categories by customer affinity so Archive Category Carousels reflect personal tastes first.
	 *
	 * @param array<string, mixed> $profile Affinity profile.
	 * @param int                  $limit   Max categories.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_personalized_category_pills( array $profile, int $limit = 5 ): array {
		$limit         = max( 1, min( 8, $limit ) );
		$cat_scores    = (array) ( $profile['cat_scores'] ?? array() );
		$excluded_cats = array_map( 'absint', (array) ( $profile['excluded_cats'] ?? array() ) );

		// Show ONLY categories actually derived from customer views, orders, wishlist, or filter interactions.
		$affinity_ids = array_values( array_diff( array_filter( array_map( 'absint', array_keys( $cat_scores ) ) ), $excluded_cats ) );
		if ( empty( $affinity_ids ) ) {
			if ( function_exists( 'is_product_category' ) && is_product_category() ) {
				$qobj = get_queried_object();
				if ( $qobj instanceof \WP_Term && ! in_array( (int) $qobj->term_id, $excluded_cats, true ) ) {
					$affinity_ids = array( (int) $qobj->term_id );
				}
			}
		}
		if ( empty( $affinity_ids ) ) {
			return array();
		}

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'include'    => array_slice( $affinity_ids, 0, 12 ),
			)
		);
		if ( ! is_array( $terms ) || empty( $terms ) ) {
			return array();
		}

		$ranked = array();
		foreach ( $terms as $t ) {
			if ( ! ( $t instanceof \WP_Term ) || 'uncategorized' === $t->slug ) {
				continue;
			}
			$orig_tid = (int) $t->term_id;
			$tid      = $orig_tid;
			$tr_id    = ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) && method_exists( __NAMESPACE__ . '\\Polylang_Compat', 'translate_term_id' ) )
				? Polylang_Compat::translate_term_id( $tid, 'product_cat' )
				: ( function_exists( 'pll_get_term' ) ? ( (int) pll_get_term( $tid ) ?: $tid ) : $tid );
			if ( $tr_id > 0 && $tr_id !== $tid ) {
				$tr_term = get_term( $tr_id, 'product_cat' );
				if ( $tr_term instanceof \WP_Term ) {
					$t   = $tr_term;
					$tid = $tr_id;
				}
			}
			if ( isset( $ranked[ $tid ] ) || in_array( $tid, $excluded_cats, true ) ) {
				continue;
			}
			$matched_score  = max( (int) ( $cat_scores[ $tid ] ?? 0 ), (int) ( $cat_scores[ $orig_tid ] ?? 0 ), 1 );
			$affinity_boost = $matched_score * 100;
			$score          = $affinity_boost + min( 50, (int) $t->count );
			$link           = get_term_link( $t );
			if ( is_wp_error( $link ) ) {
				continue;
			}
			$thumb_id = (int) get_term_meta( $tid, 'thumbnail_id', true );
			$ranked[ $tid ] = array(
				'id'       => $tid,
				'orig_id'  => $orig_tid,
				'slug'     => $t->slug,
				'name'     => $t->name,
				'count'    => (int) $t->count,
				'url'      => (string) $link,
				'thumb'    => $thumb_id > 0 ? (string) wp_get_attachment_image_url( $thumb_id, 'thumbnail' ) : '',
				'matched'  => true,
				'score'    => $score,
			);
		}

		$list = array_values( $ranked );
		usort(
			$list,
			static function ( array $a, array $b ): int {
				return $b['score'] <=> $a['score'];
			}
		);
		return array_slice( $list, 0, $limit );
	}

	/**
	 * Fetch personalized product IDs:
	 * 1. Lead with the shopper's exact last-viewed product (if visible & in stock)
	 * 2. Place closely similar products from that exact item's category/related pool right beside it
	 * 3. Fill any remaining slots from weighted affinity categories / co-purchases (excluding dismissed categories).
	 *
	 * @param array<string, mixed> $profile     Affinity profile.
	 * @param int                  $limit       Max products.
	 * @param array<int, int>      $exclude_ids Extra exclusions.
	 * @return int[]
	 */
	public static function get_personalized_product_ids( array $profile, int $limit = 8, array $exclude_ids = array() ): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$limit          = max( 2, min( 16, $limit ) );
		$purchased      = array_map( 'absint', (array) ( $profile['purchased_ids'] ?? array() ) );
		$extra_excludes = array_map( 'absint', $exclude_ids );
		$lang           = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		$ids            = array();

		// 1. Lead with the customer's exact last-viewed product and its direct similar items.
		$last_viewed = (int) ( $profile['last_viewed_id'] ?? ( $profile['seed_ids'][0] ?? 0 ) );
		if ( $last_viewed > 0 ) {
			$lv_tr = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( $last_viewed ) : $last_viewed;
			$lv_p  = wc_get_product( $lv_tr ?: $last_viewed );
			if ( ! ( $lv_p instanceof \WC_Product ) || ! $lv_p->is_visible() ) {
				$lv_p = wc_get_product( $last_viewed );
			}
			if ( $lv_p instanceof \WC_Product && 'publish' === $lv_p->get_status() && $lv_p->is_visible() && ! in_array( (int) $lv_p->get_id(), $extra_excludes, true ) ) {
				$lv_id = (int) $lv_p->get_id();
				$ids[] = $lv_id;

				// 1a. Same-category / WooCommerce similar products right beside the last viewed item.
				$lv_cats = wp_get_post_terms( $lv_id, 'product_cat', array( 'fields' => 'ids' ) );
				$lv_cats = is_array( $lv_cats ) ? array_values( array_filter( array_map( 'absint', $lv_cats ) ) ) : array();
				if ( ! empty( $lv_cats ) ) {
					$sim_q = (array) wc_get_products(
						array(
							'limit'        => $limit * 2,
							'status'       => 'publish',
							'visibility'   => 'catalog',
							'stock_status' => 'instock',
							'orderby'      => 'popularity',
							'order'        => 'DESC',
							'exclude'      => array_merge( array( $lv_id ), $purchased, $extra_excludes ),
							'tax_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
								array(
									'taxonomy' => 'product_cat',
									'field'    => 'term_id',
									'terms'    => $lv_cats,
								),
							),
							'return'       => 'ids',
						)
					);
					foreach ( $sim_q as $sid ) {
						$tr = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( (int) $sid ) : (int) $sid;
						if ( $tr > 0 && ! in_array( $tr, $ids, true ) && ! in_array( $tr, $extra_excludes, true ) ) {
							$ids[] = $tr;
							if ( count( $ids ) >= $limit ) {
								return $ids;
							}
						}
					}
				}

				if ( function_exists( 'wc_get_related_products' ) ) {
					foreach ( (array) wc_get_related_products( $lv_id, $limit, array_merge( $ids, $purchased, $extra_excludes ) ) as $rel_id ) {
						$tr = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( (int) $rel_id ) : (int) $rel_id;
						if ( $tr > 0 && ! in_array( $tr, $ids, true ) && ! in_array( $tr, $extra_excludes, true ) ) {
							$ids[] = $tr;
							if ( count( $ids ) >= $limit ) {
								return $ids;
							}
						}
					}
				}
			}
		}

		$excludes = array_values( array_unique( array_merge( $purchased, $extra_excludes, $ids ) ) );
		$top_cats = array_slice( array_keys( (array) ( $profile['cat_scores'] ?? array() ) ), 0, 4 );

		// 2. Pull in-stock products from remaining affinity categories.
		if ( ! empty( $top_cats ) ) {
			$tax_args = array(
				array(
					'taxonomy' => 'product_cat',
					'field'    => 'term_id',
					'terms'    => $top_cats,
				),
			);
			$q_args   = array(
				'limit'        => $limit * 2,
				'status'       => 'publish',
				'visibility'   => 'catalog',
				'stock_status' => 'instock',
				'orderby'      => 'popularity',
				'order'        => 'DESC',
				'exclude'      => $excludes,
				'tax_query'    => $tax_args, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'return'       => 'ids',
			);
			$found    = (array) wc_get_products( $q_args );
			foreach ( $found as $fid ) {
				$tr = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( (int) $fid ) : (int) $fid;
				if ( $tr > 0 && ! in_array( $tr, $excludes, true ) && ! in_array( $tr, $ids, true ) ) {
					$ids[] = $tr;
					if ( count( $ids ) >= $limit ) {
						return $ids;
					}
				}
			}
		}

		// 3. Supplement from co-purchased items based on recent seed products.
		foreach ( array_slice( (array) ( $profile['seed_ids'] ?? array() ), 0, 2 ) as $seed_id ) {
			foreach ( self::get_copurchased_product_ids( (int) $seed_id, 6 ) as $cp_id ) {
				$tr = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( $cp_id ) : $cp_id;
				if ( $tr > 0 && ! in_array( $tr, $excludes, true ) && ! in_array( $tr, $ids, true ) ) {
					$ids[] = $tr;
					if ( count( $ids ) >= $limit ) {
						return $ids;
					}
				}
			}
		}

		// 4. Cached bestsellers fallback for brand-new guests with zero browsing history.
		$cache_key = 'wsp_rec_pop_' . $lang . '_' . $limit;
		$popular   = get_transient( $cache_key );
		if ( ! is_array( $popular ) ) {
			$popular = (array) wc_get_products(
				array(
					'limit'        => $limit + 6,
					'status'       => 'publish',
					'visibility'   => 'catalog',
					'stock_status' => 'instock',
					'orderby'      => 'popularity',
					'order'        => 'DESC',
					'return'       => 'ids',
				)
			);
			set_transient( $cache_key, $popular, 30 * MINUTE_IN_SECONDS );
		}

		foreach ( $popular as $pid ) {
			$tr = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( (int) $pid ) : (int) $pid;
			if ( $tr > 0 && ! in_array( $tr, $excludes, true ) && ! in_array( $tr, $ids, true ) ) {
				$ids[] = $tr;
				if ( count( $ids ) >= $limit ) {
					break;
				}
			}
		}

		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Lightweight cached co-purchase lookup via WooCommerce `wc_order_product_lookup` table.
	 *
	 * @return int[]
	 */
	public static function get_copurchased_product_ids( int $product_id, int $limit = 10 ): array {
		if ( $product_id <= 0 ) {
			return array();
		}
		$cache_key = 'wsp_copurch_' . $product_id;
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return array_slice( $cached, 0, $limit );
		}

		global $wpdb;
		$lookup_table = $wpdb->prefix . 'wc_order_product_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lookup_table ) ) === $lookup_table );
		if ( ! $exists ) {
			set_transient( $cache_key, array(), 2 * HOUR_IN_SECONDS );
			return array();
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT b.product_id
				FROM {$lookup_table} a
				INNER JOIN {$lookup_table} b ON a.order_id = b.order_id AND b.product_id != a.product_id
				WHERE a.product_id = %d
				GROUP BY b.product_id
				ORDER BY COUNT(*) DESC
				LIMIT 18",
				$product_id
			)
		);

		$ids = array_values( array_filter( array_map( 'absint', (array) $rows ) ) );
		set_transient( $cache_key, $ids, 2 * HOUR_IN_SECONDS );
		return array_slice( $ids, 0, $limit );
	}

	/**
	 * Smarter multi-signal Related Products ID resolver (Co-purchased + exact leaf category + customer affinity + rating).
	 *
	 * @param int             $product_id  Current product ID.
	 * @param int             $limit       Pool size to return.
	 * @param array<int, int> $exclude_ids Product IDs to exclude (e.g. current product & upsells).
	 * @return int[]
	 */
	public static function get_smart_related_ids( int $product_id, int $limit = 24, array $exclude_ids = array() ): array {
		$cfg = self::get_config();
		if ( ! self::is_enabled() || 'yes' !== ( $cfg['smart_related_enabled'] ?? 'yes' ) || $product_id <= 0 ) {
			return function_exists( 'wc_get_related_products' ) ? (array) wc_get_related_products( $product_id, $limit, $exclude_ids ) : array();
		}

		$lang      = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		$cache_key = 'wsp_srel_' . $product_id . '_' . $lang;
		$scored    = get_transient( $cache_key );

		if ( ! is_array( $scored ) ) {
			$scores    = array();
			$copurch   = self::get_copurchased_product_ids( $product_id, 14 );
			foreach ( $copurch as $idx => $cid ) {
				$scores[ $cid ] = (int) ( $scores[ $cid ] ?? 0 ) + max( 25, 45 - ( $idx * 2 ) );
			}

			// Leaf categories of current product.
			$cats = wp_get_post_terms( $product_id, 'product_cat', array( 'fields' => 'all' ) );
			$leaf_ids = array();
			if ( is_array( $cats ) ) {
				$parent_ids = array_map( static function ( $t ) { return (int) $t->parent; }, $cats );
				foreach ( $cats as $t ) {
					if ( ! in_array( (int) $t->term_id, $parent_ids, true ) ) {
						$leaf_ids[] = (int) $t->term_id;
					}
				}
				if ( empty( $leaf_ids ) ) {
					$leaf_ids = array_map( static function ( $t ) { return (int) $t->term_id; }, $cats );
				}
			}

			if ( ! empty( $leaf_ids ) && function_exists( 'wc_get_products' ) ) {
				$cat_prods = (array) wc_get_products(
					array(
						'limit'        => 32,
						'status'       => 'publish',
						'visibility'   => 'catalog',
						'stock_status' => 'instock',
						'orderby'      => 'rating',
						'order'        => 'DESC',
						'tax_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
							array(
								'taxonomy' => 'product_cat',
								'field'    => 'term_id',
								'terms'    => array_slice( $leaf_ids, 0, 3 ),
							),
						),
						'return'       => 'ids',
					)
				);
				foreach ( $cat_prods as $cpid ) {
					$cpid            = (int) $cpid;
					$scores[ $cpid ] = (int) ( $scores[ $cpid ] ?? 0 ) + 25;
				}
			}

			$wc_rel = function_exists( 'wc_get_related_products' ) ? (array) wc_get_related_products( $product_id, 28, $exclude_ids ) : array();
			foreach ( $wc_rel as $rid ) {
				$rid            = (int) $rid;
				$scores[ $rid ] = (int) ( $scores[ $rid ] ?? 0 ) + 12;
			}

			arsort( $scores );
			$scored = array_keys( $scores );
			set_transient( $cache_key, $scored, 2 * HOUR_IN_SECONDS );
		}

		$ex_map = array_flip( array_merge( array( $product_id ), array_map( 'absint', $exclude_ids ) ) );
		$out    = array();

		// Personalize ordering lightly if current visitor has an active affinity profile.
		$profile  = self::get_customer_affinity_profile();
		$top_cats = array_keys( (array) ( $profile['cat_scores'] ?? array() ) );
		$boosted  = array();
		$regular  = array();

		foreach ( (array) $scored as $cand_id ) {
			$cand_id = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( (int) $cand_id, $lang ) : (int) $cand_id;
			if ( $cand_id <= 0 || isset( $ex_map[ $cand_id ] ) ) {
				continue;
			}
			$ex_map[ $cand_id ] = true;
			if ( ! empty( $top_cats ) ) {
				$p_cats = wp_get_post_terms( $cand_id, 'product_cat', array( 'fields' => 'ids' ) );
				if ( is_array( $p_cats ) && array_intersect( $p_cats, array_slice( $top_cats, 0, 3 ) ) ) {
					$boosted[] = $cand_id;
					continue;
				}
			}
			$regular[] = $cand_id;
		}

		$out = array_merge( $boosted, $regular );
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Available design styles for the Shop Personalized Carousel widget.
	 *
	 * @return array<string, string>
	 */
	public static function get_carousel_design_styles(): array {
		return array(
			'luxury_atelier'    => __( 'Luxury Atelier (Champagne Gold & Editorial Serif)', 'wsp-elementor-product' ),
			'obsidian_vault'    => __( 'Obsidian Vault (Dark Noir & Gold Spotlight)', 'wsp-elementor-product' ),
			'modern_glass'      => __( 'Modern Glass (Frosted Translucent Cards)', 'wsp-elementor-product' ),
			'minimal_editorial' => __( 'Minimal Editorial (Clean Gallery Framing)', 'wsp-elementor-product' ),
			'gallery_showcase'  => __( 'Gallery Frame (Framed Shadow + Quick ATC)', 'wsp-elementor-product' ),
			'compact_boutique'  => __( 'Compact Boutique (Sleek Rounded Strip)', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Available curated color palettes for the Shop Personalized Carousel widget.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_carousel_palettes(): array {
		return array(
			'auto_sync'        => array(
				'label' => __( 'Auto-Sync With Active Shop Palette', 'wsp-elementor-product' ),
			),
			'champagne_gold'   => array(
				'label'   => __( 'Champagne Gold & Obsidian', 'wsp-elementor-product' ),
				'accent'  => '#1C1917',
				'gold'    => '#B8965A',
				'surface' => '#FAF8F4',
				'card_bg' => '#FFFFFF',
				'text'    => '#1C1917',
				'muted'   => '#78716C',
				'border'  => '#E8E1D5',
				'is_dark' => false,
			),
			'obsidian_noir'    => array(
				'label'   => __( 'Obsidian Noir & Warm Gold (Dark)', 'wsp-elementor-product' ),
				'accent'  => '#D4AF37',
				'gold'    => '#E6C667',
				'surface' => '#111115',
				'card_bg' => '#191920',
				'text'    => '#F5F1E8',
				'muted'   => '#A8A29E',
				'border'  => '#2B2B36',
				'is_dark' => true,
			),
			'emerald_salon'    => array(
				'label'   => __( 'Royal Emerald Salon', 'wsp-elementor-product' ),
				'accent'  => '#0F3D2E',
				'gold'    => '#C5A059',
				'surface' => '#F4F8F6',
				'card_bg' => '#FFFFFF',
				'text'    => '#122620',
				'muted'   => '#577067',
				'border'  => '#DAE6DF',
				'is_dark' => false,
			),
			'parisian_rose'    => array(
				'label'   => __( 'Parisian Rose Gold', 'wsp-elementor-product' ),
				'accent'  => '#4A252E',
				'gold'    => '#C9888C',
				'surface' => '#FDF8F9',
				'card_bg' => '#FFFFFF',
				'text'    => '#2E1A1E',
				'muted'   => '#82646A',
				'border'  => '#F0DDE1',
				'is_dark' => false,
			),
			'sapphire_atelier' => array(
				'label'   => __( 'Midnight Sapphire & Platinum', 'wsp-elementor-product' ),
				'accent'  => '#152A45',
				'gold'    => '#7A99BF',
				'surface' => '#F5F8FC',
				'card_bg' => '#FFFFFF',
				'text'    => '#0F1E33',
				'muted'   => '#5E728D',
				'border'  => '#DCE5F2',
				'is_dark' => false,
			),
			'warm_espresso'    => array(
				'label'   => __( 'Espresso & Warm Linen', 'wsp-elementor-product' ),
				'accent'  => '#3D2618',
				'gold'    => '#B88655',
				'surface' => '#FAF6F0',
				'card_bg' => '#FFFFFF',
				'text'    => '#2B1B12',
				'muted'   => '#7A6557',
				'border'  => '#E8DDD0',
				'is_dark' => false,
			),
			'ivory_pure'       => array(
				'label'   => __( 'Pure Monochrome Gallery', 'wsp-elementor-product' ),
				'accent'  => '#111827',
				'gold'    => '#64748B',
				'surface' => '#F8FAFC',
				'card_bg' => '#FFFFFF',
				'text'    => '#0F172A',
				'muted'   => '#64748B',
				'border'  => '#E2E8F0',
				'is_dark' => false,
			),
		);
	}

	/**
	 * Render helper for legacy call sites (never auto-injected into WooCommerce shop loops).
	 */
	public static function render_wc_archive_strip(): void {
		// Intentionally disabled on automatic WooCommerce shop hooks; place explicitly via Shop Widget or shortcode.
	}

	/**
	 * Shortcode `[wsp_personalized_carousel]` / `[veltron_personalized_carousel]`.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public static function shortcode_personalized_carousel( $atts = array() ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$a = shortcode_atts(
			array(
				'title'          => '',
				'show_cats'      => 'yes',
				'limit'          => 8,
				'context'        => 'shortcode',
				'style'          => 'luxury_atelier',
				'palette'        => 'auto_sync',
				'cols'           => 4,
				'aspect'         => '1/1',
				'show_badge'     => 'yes',
				'show_quick_atc' => 'yes',
				'show_rating'    => 'yes',
				'show_wishlist'  => 'yes',
				'accent_color'   => '',
				'gold_color'     => '',
				'surface_color'  => '',
				'card_bg_color'  => '',
				'text_color'     => '',
				'card_radius'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			'wsp_personalized_carousel'
		);
		return self::render_personalized_archive_strip(
			array(
				'title'          => (string) $a['title'],
				'show_cats'      => ( 'yes' === (string) $a['show_cats'] ),
				'limit'          => max( 2, min( 16, (int) $a['limit'] ) ),
				'context'        => (string) $a['context'],
				'style'          => (string) $a['style'],
				'palette'        => (string) $a['palette'],
				'cols_desktop'   => max( 2, min( 6, (int) $a['cols'] ) ),
				'aspect'         => (string) $a['aspect'],
				'show_badge'     => ( 'yes' === (string) $a['show_badge'] ),
				'show_quick_atc' => ( 'yes' === (string) $a['show_quick_atc'] ),
				'show_rating'    => ( 'yes' === (string) $a['show_rating'] ),
				'show_wishlist'  => ( 'yes' === (string) $a['show_wishlist'] ),
				'accent_color'   => (string) $a['accent_color'],
				'gold_color'     => (string) $a['gold_color'],
				'surface_color'  => (string) $a['surface_color'],
				'card_bg_color'  => (string) $a['card_bg_color'],
				'text_color'     => (string) $a['text_color'],
				'card_radius'    => ( '' !== (string) $a['card_radius'] ) ? (int) $a['card_radius'] : null,
				'force_show'     => true,
			)
		);
	}

	/**
	 * Render Minimalist Personalized Categories + Product Carousel Row.
	 *
	 * @param array<string, mixed> $args Display overrides.
	 */
	public static function render_personalized_archive_strip( array $args = array() ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$cfg        = self::get_config();
		$force_show = ! empty( $args['force_show'] ) || in_array( (string) ( $args['context'] ?? '' ), array( 'elementor', 'shortcode', 'account' ), true );
		if ( ! $force_show && self::$archive_rendered ) {
			return '';
		}
		if ( ! $force_show && 'yes' !== ( $cfg['archive_carousel_enabled'] ?? 'no' ) ) {
			return '';
		}

		self::$archive_rendered = true;
		self::enqueue_assets();

		$lang           = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		$rtl            = is_rtl() || in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$limit          = max( 3, min( 16, (int) ( $args['limit'] ?? ( $cfg['max_carousel_items'] ?? 8 ) ) ) );
		$show_cats      = isset( $args['show_cats'] ) ? (bool) $args['show_cats'] : ( 'yes' === ( $cfg['archive_cats_enabled'] ?? 'yes' ) );
		$title          = ! empty( $args['title'] ) ? (string) $args['title'] : ( (string) ( $cfg['custom_carousel_title'] ?? '' ) ?: self::i18n( 'picked_for_you', $lang ) );
		$cats_title     = ! empty( $args['cats_title'] ) ? (string) $args['cats_title'] : ( (string) ( $cfg['custom_cats_title'] ?? '' ) ?: self::i18n( 'top_cats', $lang ) );
		$context        = (string) ( $args['context'] ?? 'widget' );
		$style_key      = sanitize_key( (string) ( $args['style'] ?? 'luxury_atelier' ) );
		$valid_styles   = array_keys( self::get_carousel_design_styles() );
		if ( ! in_array( $style_key, $valid_styles, true ) ) {
			$style_key = 'luxury_atelier';
		}
		$palette_key    = sanitize_key( (string) ( $args['palette'] ?? 'auto_sync' ) );
		$cols_desktop   = max( 2, min( 6, (int) ( $args['cols_desktop'] ?? 4 ) ) );
		$cols_tablet    = max( 2, min( 4, (int) ( $args['cols_tablet'] ?? 3 ) ) );
		$cols_mobile    = max( 1, min( 3, (int) ( $args['cols_mobile'] ?? 2 ) ) );
		$aspect         = in_array( (string) ( $args['aspect'] ?? '1/1' ), array( '1/1', '4/5', '3/4', '4/3' ), true ) ? (string) $args['aspect'] : '1/1';
		$show_badge     = isset( $args['show_badge'] ) ? (bool) $args['show_badge'] : true;
		$show_quick_atc = isset( $args['show_quick_atc'] ) ? (bool) $args['show_quick_atc'] : true;
		$show_rating    = isset( $args['show_rating'] ) ? (bool) $args['show_rating'] : true;
		$show_wishlist  = isset( $args['show_wishlist'] ) ? (bool) $args['show_wishlist'] : true;

		// Build palette CSS custom properties.
		$palettes = self::get_carousel_palettes();
		$pal      = array();
		if ( 'obsidian_vault' === $style_key && 'auto_sync' === $palette_key ) {
			$pal = $palettes['obsidian_noir'];
		} elseif ( 'auto_sync' === $palette_key ) {
			$shop_cfg = class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ? Suites\AuraShop_Module::get_settings() : array();
			if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
				$t   = ( ! empty( $shop_cfg['card_design'] ) && 'inherit' !== $shop_cfg['card_design'] )
					? Industry_Presets::resolve_palette_for_preset( 'shop_archive', (string) $shop_cfg['card_design'] )
					: Industry_Presets::get_active_derived_tokens();
				$pal = array(
					'accent'  => ! empty( $shop_cfg['accent_color'] ) ? (string) $shop_cfg['accent_color'] : (string) ( $t['accent'] ?? '#1C1917' ),
					'gold'    => ! empty( $shop_cfg['gold_color'] ) ? (string) $shop_cfg['gold_color'] : (string) ( $t['secondary'] ?? '#B8965A' ),
					'surface' => (string) ( $t['surface'] ?? '#FAF8F4' ),
					'card_bg' => ! empty( $shop_cfg['surface_color'] ) ? (string) $shop_cfg['surface_color'] : (string) ( $t['card_bg'] ?? '#FFFFFF' ),
					'text'    => ! empty( $shop_cfg['text_color'] ) ? (string) $shop_cfg['text_color'] : (string) ( $t['text'] ?? '#1C1917' ),
					'muted'   => (string) ( $t['muted'] ?? '#78716C' ),
					'border'  => (string) ( $t['border'] ?? '#E8E1D5' ),
					'is_dark' => ! empty( $t['is_dark'] ),
				);
			}
		} elseif ( isset( $palettes[ $palette_key ] ) ) {
			$pal = $palettes[ $palette_key ];
		}
		if ( empty( $pal ) ) {
			$pal = $palettes['champagne_gold'];
		}
		if ( ! empty( $args['accent_color'] ) && sanitize_hex_color( (string) $args['accent_color'] ) ) {
			$pal['accent'] = sanitize_hex_color( (string) $args['accent_color'] );
		}
		if ( ! empty( $args['gold_color'] ) && sanitize_hex_color( (string) $args['gold_color'] ) ) {
			$pal['gold'] = sanitize_hex_color( (string) $args['gold_color'] );
		}
		if ( ! empty( $args['surface_color'] ) && sanitize_hex_color( (string) $args['surface_color'] ) ) {
			$pal['surface'] = sanitize_hex_color( (string) $args['surface_color'] );
		}
		if ( ! empty( $args['card_bg_color'] ) && sanitize_hex_color( (string) $args['card_bg_color'] ) ) {
			$pal['card_bg'] = sanitize_hex_color( (string) $args['card_bg_color'] );
		}
		if ( ! empty( $args['text_color'] ) && sanitize_hex_color( (string) $args['text_color'] ) ) {
			$pal['text'] = sanitize_hex_color( (string) $args['text_color'] );
		}

		$is_dark_pal = ! empty( $pal['is_dark'] ) || ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) && Industry_Presets::is_dark( (string) ( $pal['surface'] ?? '#FAF8F4' ) ) );
		$btn_text    = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::best_text_contrast( (string) ( $pal['accent'] ?? '#1C1917' ) ) : '#FFFFFF';
		$rad         = isset( $args['card_radius'] ) && null !== $args['card_radius'] ? max( 0, min( 32, (int) $args['card_radius'] ) ) : ( 'compact_boutique' === $style_key ? 18 : 14 );

		$style_vars = sprintf(
			'--wsp-ge-accent:%s;--wsp-ge-gold:%s;--wsp-ge-surface:%s;--wsp-ge-card-bg:%s;--wsp-ge-ink:%s;--wsp-ge-muted:%s;--wsp-ge-border:%s;--wsp-ge-btn-text:%s;--wsp-ge-radius:%dpx;--wsp-pers-cols:%d;--wsp-pers-cols-tab:%d;--wsp-pers-cols-mob:%d;--wsp-pers-aspect:%s;',
			esc_attr( (string) ( $pal['accent'] ?? '#1C1917' ) ),
			esc_attr( (string) ( $pal['gold'] ?? '#B8965A' ) ),
			esc_attr( (string) ( $pal['surface'] ?? '#FAF8F4' ) ),
			esc_attr( (string) ( $pal['card_bg'] ?? '#FFFFFF' ) ),
			esc_attr( (string) ( $pal['text'] ?? '#1C1917' ) ),
			esc_attr( (string) ( $pal['muted'] ?? '#78716C' ) ),
			esc_attr( (string) ( $pal['border'] ?? '#E8E1D5' ) ),
			esc_attr( $btn_text ),
			$rad,
			$cols_desktop,
			$cols_tablet,
			$cols_mobile,
			esc_attr( $aspect )
		);

		$profile     = self::get_customer_affinity_profile();
		$cat_pills   = $show_cats ? self::get_personalized_category_pills( $profile, 5 ) : array();
		$product_ids = self::get_personalized_product_ids( $profile, $limit );
		$last_id     = (int) ( $profile['last_viewed_id'] ?? 0 );

		if ( empty( $product_ids ) && empty( $cat_pills ) ) {
			return '';
		}

		// Always allow immediate lightweight client hydration so page caching & fresh local behavior update categories + products instantly.
		$hydrate = '1';

		$pers_uid = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'wsp-pers-' ) : 'wsp-pers-' . wp_rand( 1000, 999999 );
		ob_start();
		?>
		<style>:where(#<?php echo esc_attr( $pers_uid ); ?>){<?php echo str_replace( array( '<', '>' ), '', wp_strip_all_tags( $style_vars ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>}</style>
		<section id="<?php echo esc_attr( $pers_uid ); ?>" class="wsp-pers-strip <?php echo $rtl ? 'is-rtl' : 'is-ltr'; ?> is-ctx-<?php echo esc_attr( sanitize_html_class( $context ) ); ?> wsp-pers-style-<?php echo esc_attr( $style_key ); ?><?php echo $is_dark_pal ? ' is-dark-surface' : ''; ?>"
			dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>"
			data-wsp-personalized-carousel
			data-limit="<?php echo esc_attr( (string) $limit ); ?>"
			data-show-cats="<?php echo $show_cats ? '1' : '0'; ?>"
			data-show-badge="<?php echo $show_badge ? '1' : '0'; ?>"
			data-show-atc="<?php echo $show_quick_atc ? '1' : '0'; ?>"
			data-show-rating="<?php echo $show_rating ? '1' : '0'; ?>"
			data-show-wishlist="<?php echo $show_wishlist ? '1' : '0'; ?>"
			data-hydrate="<?php echo esc_attr( $hydrate ); ?>">

			<?php if ( $show_cats ) : ?>
				<div class="wsp-pers-cats-wrap" data-wsp-pers-cats<?php echo empty( $cat_pills ) ? ' hidden' : ''; ?>>
					<span class="wsp-pers-cats-label"><?php echo esc_html( $cats_title ); ?>:</span>
					<div class="wsp-pers-cats-track" data-wsp-pers-cats-track>
						<?php echo self::render_category_pills_html( $cat_pills, $lang ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $product_ids ) ) : ?>
				<div class="wsp-pers-head">
					<div class="wsp-pers-titles">
						<h3 class="wsp-pers-title"><?php echo esc_html( $title ); ?></h3>
						<p class="wsp-pers-sub"><?php echo esc_html( self::i18n( 'picked_sub', $lang ) ); ?></p>
					</div>
					<div class="wsp-pers-nav">
						<button type="button" class="wsp-pers-arrow" data-wsp-pers-dir="prev" aria-label="<?php esc_attr_e( 'Previous', 'wsp-elementor-product' ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
						</button>
						<button type="button" class="wsp-pers-arrow" data-wsp-pers-dir="next" aria-label="<?php esc_attr_e( 'Next', 'wsp-elementor-product' ); ?>">
							<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
						</button>
					</div>
				</div>

				<div class="wsp-pers-track" data-wsp-pers-track>
					<?php
					echo self::render_carousel_cards_html( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						$product_ids,
						$lang,
						$last_id,
						array(
							'show_badge'     => $show_badge,
							'show_quick_atc' => $show_quick_atc,
							'show_rating'    => $show_rating,
							'show_wishlist'  => $show_wishlist,
						)
					);
					?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render lightweight minimal product cards for the personalized carousel row.
	 *
	 * @param int[]                $product_ids    Product IDs.
	 * @param string               $lang           Active language.
	 * @param int                  $last_viewed_id Optional last-viewed product ID to highlight as lead item.
	 * @param array<string, mixed> $opts           Display flags.
	 */
	public static function render_carousel_cards_html( array $product_ids, string $lang = '', int $last_viewed_id = 0, array $opts = array() ): string {
		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$show_badge     = isset( $opts['show_badge'] ) ? (bool) $opts['show_badge'] : true;
		$show_quick_atc = isset( $opts['show_quick_atc'] ) ? (bool) $opts['show_quick_atc'] : true;
		$show_rating    = isset( $opts['show_rating'] ) ? (bool) $opts['show_rating'] : true;
		$show_wishlist  = isset( $opts['show_wishlist'] ) ? (bool) $opts['show_wishlist'] : true;

		ob_start();
		foreach ( $product_ids as $idx => $pid ) {
			$prod = wc_get_product( (int) $pid );
			if ( ! ( $prod instanceof \WC_Product ) || ! $prod->is_visible() ) {
				continue;
			}
			$img_id    = $prod->get_image_id();
			$is_last   = ( 0 === $idx && $last_viewed_id > 0 && ( (int) $prod->get_id() === $last_viewed_id || (int) $pid === $last_viewed_id ) );
			$is_sale   = $prod->is_on_sale();
			$disc_pct  = 0;
			if ( $is_sale && $prod->is_type( 'simple' ) ) {
				$reg = (float) $prod->get_regular_price();
				$sal = (float) $prod->get_sale_price();
				if ( $reg > 0 && $sal > 0 && $sal < $reg ) {
					$disc_pct = (int) round( ( ( $reg - $sal ) / $reg ) * 100 );
				}
			}
			$rating    = (float) $prod->get_average_rating();
			$can_quick = $show_quick_atc && $prod->is_type( 'simple' ) && $prod->is_purchasable() && $prod->is_in_stock();
			?>
			<article class="wsp-pers-card<?php echo $is_last ? ' is-last-viewed' : ''; ?>" data-product-id="<?php echo esc_attr( (string) $prod->get_id() ); ?>">
				<div class="wsp-pers-card-media">
					<a href="<?php echo esc_url( $prod->get_permalink() ); ?>" class="wsp-pers-card-link">
						<?php echo $img_id ? wp_get_attachment_image( $img_id, 'medium', false, array( 'loading' => 'lazy' ) ) : wc_placeholder_img( 'medium' ); ?>
					</a>
					<?php if ( $is_last ) : ?>
						<span class="wsp-pers-last-badge"><?php echo esc_html( self::i18n( 'last_viewed_badge', $lang ) ); ?></span>
					<?php elseif ( $show_badge && $is_sale ) : ?>
						<span class="wsp-pers-sale-badge"><?php echo $disc_pct > 0 ? esc_html( '-' . $disc_pct . '%' ) : esc_html__( 'Sale', 'wsp-elementor-product' ); ?></span>
					<?php endif; ?>
					<?php if ( $show_wishlist ) : ?>
						<button type="button" class="wsp-pers-wish" data-as-wishlist="<?php echo esc_attr( (string) $prod->get_id() ); ?>" aria-label="<?php esc_attr_e( 'Add to Wishlist', 'wsp-elementor-product' ); ?>">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
						</button>
					<?php endif; ?>
				</div>
				<div class="wsp-pers-card-body">
					<a href="<?php echo esc_url( $prod->get_permalink() ); ?>" class="wsp-pers-card-title"><?php echo esc_html( $prod->get_name() ); ?></a>
					<?php if ( $show_rating && $rating > 0 ) : ?>
						<div class="wsp-pers-card-rating" aria-label="<?php echo esc_attr( number_format( $rating, 1 ) ); ?>">
							<span class="wsp-pers-star" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
							<span><?php echo esc_html( number_format_i18n( $rating, 1 ) ); ?></span>
						</div>
					<?php endif; ?>
					<div class="wsp-pers-card-foot">
						<span class="wsp-pers-card-price"><?php echo wp_kses_post( $prod->get_price_html() ); ?></span>
						<?php if ( $can_quick ) : ?>
							<a href="<?php echo esc_url( $prod->add_to_cart_url() ); ?>"
								class="wsp-pers-card-cta wsp-pers-atc add_to_cart_button ajax_add_to_cart"
								data-quantity="1"
								data-product_id="<?php echo esc_attr( (string) $prod->get_id() ); ?>"
								data-product_sku="<?php echo esc_attr( (string) $prod->get_sku() ); ?>"
								rel="nofollow">
								<?php echo esc_html__( 'Add', 'wsp-elementor-product' ); ?>
							</a>
						<?php else : ?>
							<a href="<?php echo esc_url( $prod->get_permalink() ); ?>" class="wsp-pers-card-cta"><?php echo esc_html( self::i18n( 'view_item', $lang ) ); ?></a>
						<?php endif; ?>
					</div>
				</div>
			</article>
			<?php
		}
		return (string) ob_get_clean();
	}

	/**
	 * Render removable selected category chips for archive & live client hydration.
	 *
	 * @param array<int, array<string, mixed>> $cat_pills Category pills array.
	 * @param string                           $lang      Active language.
	 */
	public static function render_category_pills_html( array $cat_pills, string $lang = '' ): string {
		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$rm_lbl = self::i18n( 'remove_cat_label', $lang );
		ob_start();
		foreach ( $cat_pills as $cp ) {
			$cid     = (int) ( $cp['id'] ?? 0 );
			$orig_id = (int) ( $cp['orig_id'] ?? $cid );
			?>
			<span class="wsp-pers-cat-chip" data-wsp-cat-chip="<?php echo esc_attr( (string) $cid ); ?>">
				<a href="<?php echo esc_url( (string) $cp['url'] ); ?>" class="wsp-pers-cat-pill is-matched">
					<?php if ( ! empty( $cp['thumb'] ) ) : ?>
						<img src="<?php echo esc_url( (string) $cp['thumb'] ); ?>" alt="" width="18" height="18" loading="lazy" />
					<?php endif; ?>
					<span class="wsp-pers-cat-star" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
					<span><?php echo esc_html( (string) $cp['name'] ); ?></span>
				</a>
				<button type="button" class="wsp-pers-cat-remove" data-wsp-remove-cat="<?php echo esc_attr( (string) $cid ); ?>" data-wsp-remove-orig="<?php echo esc_attr( (string) $orig_id ); ?>" title="<?php echo esc_attr( $rm_lbl ); ?>" aria-label="<?php echo esc_attr( $rm_lbl ); ?>">&times;</button>
			</span>
			<?php
		}
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: Client hydration for cached views + fresh behavioral category weights + dismissed category support.
	 */
	public static function ajax_get_personalized_row(): void {
		Polylang_Compat::maybe_reload_domain();
		$limit     = isset( $_POST['limit'] ) ? max( 3, min( 16, absint( wp_unslash( $_POST['limit'] ) ) ) ) : 8; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$show_cats   = ! isset( $_POST['show_cats'] ) || '1' === (string) wp_unslash( $_POST['show_cats'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$show_badge  = ! isset( $_POST['show_badge'] ) || '1' === (string) wp_unslash( $_POST['show_badge'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$show_atc    = ! isset( $_POST['show_atc'] ) || '1' === (string) wp_unslash( $_POST['show_atc'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$show_rating = ! isset( $_POST['show_rating'] ) || '1' === (string) wp_unslash( $_POST['show_rating'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$show_wish   = ! isset( $_POST['show_wishlist'] ) || '1' === (string) wp_unslash( $_POST['show_wishlist'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cat_csv     = isset( $_POST['cat_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cat_ids'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$prod_csv  = isset( $_POST['product_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['product_ids'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$excl_csv  = isset( $_POST['excluded_cats'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['excluded_cats'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$wt_raw    = isset( $_POST['cat_weights'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cat_weights'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		$cat_weights = array();
		if ( '' !== $wt_raw ) {
			foreach ( explode( ',', $wt_raw ) as $pair ) {
				if ( false !== strpos( $pair, ':' ) ) {
					list( $k, $v ) = array_pad( explode( ':', $pair, 2 ), 2, '0' );
					if ( absint( $k ) > 0 && absint( $v ) > 0 ) {
						$cat_weights[ absint( $k ) ] = absint( $v );
					}
				}
			}
		}

		$signals = array(
			'cat_ids'       => array_filter( array_map( 'absint', explode( ',', $cat_csv ) ) ),
			'product_ids'   => array_filter( array_map( 'absint', explode( ',', $prod_csv ) ) ),
			'excluded_cats' => array_filter( array_map( 'absint', explode( ',', $excl_csv ) ) ),
			'cat_weights'   => $cat_weights,
		);
		$uid     = is_user_logged_in() ? get_current_user_id() : 0;
		$profile = self::get_customer_affinity_profile( $uid, $signals );
		$pids    = self::get_personalized_product_ids( $profile, $limit );
		$lang    = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		$cats    = $show_cats ? self::get_personalized_category_pills( $profile, 5 ) : array();
		$last_id = (int) ( $profile['last_viewed_id'] ?? 0 );

		wp_send_json_success(
			array(
				'cards_html' => self::render_carousel_cards_html(
					$pids,
					$lang,
					$last_id,
					array(
						'show_badge'     => $show_badge,
						'show_quick_atc' => $show_atc,
						'show_rating'    => $show_rating,
						'show_wishlist'  => $show_wish,
					)
				),
				'cats_html'  => $show_cats ? self::render_category_pills_html( $cats, $lang ) : '',
				'has_cats'   => ! empty( $cats ),
				'cats'       => $cats,
			)
		);
	}

	/**
	 * Resolve current product inside Elementor Nudge Template or fall back to a live store product during Elementor editing.
	 */
	private static function resolve_nudge_shortcode_product(): ?\WC_Product {
		if ( ! empty( $GLOBALS['wsp_nudge_product'] ) && ( $GLOBALS['wsp_nudge_product'] instanceof \WC_Product ) ) {
			return $GLOBALS['wsp_nudge_product'];
		}
		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}
		if ( function_exists( 'wc_get_products' ) ) {
			$sample = wc_get_products(
				array(
					'status' => 'publish',
					'limit'  => 1,
					'return' => 'objects',
				)
			);
			if ( ! empty( $sample[0] ) && ( $sample[0] instanceof \WC_Product ) ) {
				return $sample[0];
			}
		}
		return null;
	}

	/**
	 * Shortcode `[wsp_nudge_product_title]` for custom Elementor nudge templates.
	 */
	public static function shortcode_nudge_product_title(): string {
		$p = self::resolve_nudge_shortcode_product();
		if ( ! $p ) {
			return '';
		}
		return '<a class="wsp-nudge-el-title" href="' . esc_url( $p->get_permalink() ) . '">' . esc_html( $p->get_name() ) . '</a>';
	}

	/**
	 * Build clean current price & optional crossed-out regular price (stripping WooCommerce screen-reader spans).
	 *
	 * @return array{price: string, regular_price: string}
	 */
	private static function format_nudge_price_pair( \WC_Product $p ): array {
		if ( $p->is_type( 'variable' ) ) {
			$min_p = (float) $p->get_variation_price( 'min', true );
			$max_p = (float) $p->get_variation_price( 'max', true );
			$price = $min_p > 0
				? Plugin::clean_price_text( (string) wc_price( $min_p ) ) . ( $max_p > $min_p ? ' – ' . Plugin::clean_price_text( (string) wc_price( $max_p ) ) : '' )
				: Plugin::clean_price_text( (string) $p->get_price_html() );
			return array( 'price' => $price, 'regular_price' => '' );
		}

		$disp_cur = function_exists( 'wc_get_price_to_display' ) ? (float) wc_get_price_to_display( $p ) : (float) $p->get_price();
		$price    = $disp_cur > 0 ? Plugin::clean_price_text( (string) wc_price( $disp_cur ) ) : Plugin::clean_price_text( (string) $p->get_price_html() );
		$reg_str  = '';
		if ( $p->is_on_sale() && '' !== (string) $p->get_regular_price() ) {
			$disp_reg = function_exists( 'wc_get_price_to_display' )
				? (float) wc_get_price_to_display( $p, array( 'price' => $p->get_regular_price() ) )
				: (float) $p->get_regular_price();
			if ( $disp_reg > $disp_cur && $disp_cur > 0 ) {
				$reg_str = Plugin::clean_price_text( (string) wc_price( $disp_reg ) );
			}
		}
		return array( 'price' => $price, 'regular_price' => $reg_str );
	}

	/**
	 * Shortcode `[wsp_nudge_product_price]` for custom Elementor nudge templates.
	 */
	public static function shortcode_nudge_product_price(): string {
		$p = self::resolve_nudge_shortcode_product();
		if ( ! $p ) {
			return '';
		}
		$pair = self::format_nudge_price_pair( $p );
		if ( '' === $pair['price'] ) {
			return '';
		}
		$html = '';
		if ( '' !== $pair['regular_price'] ) {
			$html .= '<del class="wsp-nudge-reg-price">' . esc_html( $pair['regular_price'] ) . '</del> ';
		}
		$html .= '<span class="wsp-nudge-sale-price">' . esc_html( $pair['price'] ) . '</span>';
		return '<span class="wsp-nudge-el-price">' . $html . '</span>';
	}

	/**
	 * Shortcode `[wsp_nudge_product_image]` for custom Elementor nudge templates.
	 */
	public static function shortcode_nudge_product_image(): string {
		$p = self::resolve_nudge_shortcode_product();
		if ( ! $p ) {
			return '';
		}
		$img_id = $p->get_image_id();
		$src    = $img_id ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : (string) wc_placeholder_img_src( 'medium' );
		return '<a class="wsp-nudge-el-img" href="' . esc_url( $p->get_permalink() ) . '"><img src="' . esc_url( $src ) . '" alt="' . esc_attr( $p->get_name() ) . '" loading="lazy" /></a>';
	}

	/**
	 * Shortcode `[wsp_nudge_product_cta label="..."]` for custom Elementor nudge templates.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public static function shortcode_nudge_product_cta( $atts = array() ): string {
		$p = self::resolve_nudge_shortcode_product();
		if ( ! $p ) {
			return '';
		}
		$atts  = shortcode_atts( array( 'label' => self::i18n( 'view_item' ) ), (array) $atts );
		$label = trim( (string) $atts['label'] );
		if ( '' === $label ) {
			$label = self::i18n( 'view_item' );
		}
		return '<a class="wsp-nudge-el-cta" href="' . esc_url( $p->get_permalink() ) . '">' . esc_html( $label ) . '</a>';
	}

	/**
	 * Shortcode `[wsp_nudge_product_card]` for drop-in use inside a custom Elementor nudge template.
	 */
	public static function shortcode_nudge_product_card(): string {
		$p = self::resolve_nudge_shortcode_product();
		if ( ! $p ) {
			return '';
		}
		$img_id = $p->get_image_id();
		$src    = $img_id ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : (string) wc_placeholder_img_src( 'medium' );
		$pair   = self::format_nudge_price_pair( $p );
		ob_start();
		?>
		<div class="wsp-nudge-el-card">
			<a class="wsp-nudge-el-thumb" href="<?php echo esc_url( $p->get_permalink() ); ?>"><img src="<?php echo esc_url( $src ); ?>" alt="<?php echo esc_attr( $p->get_name() ); ?>" loading="lazy" /></a>
			<div class="wsp-nudge-el-meta">
				<a class="wsp-nudge-el-title" href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo esc_html( $p->get_name() ); ?></a>
				<?php if ( '' !== $pair['price'] ) : ?>
					<div class="wsp-nudge-el-price">
						<?php if ( '' !== $pair['regular_price'] ) : ?>
							<del class="wsp-nudge-reg-price"><?php echo esc_html( $pair['regular_price'] ); ?></del>
						<?php endif; ?>
						<span class="wsp-nudge-sale-price"><?php echo esc_html( $pair['price'] ); ?></span>
					</div>
				<?php endif; ?>
				<a class="wsp-nudge-el-cta" href="<?php echo esc_url( $p->get_permalink() ); ?>"><?php echo esc_html( self::i18n( 'view_item' ) ); ?></a>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: Lazy-loaded multi-mode Similar Product Recommendation Nudge (Popup / Slide-In / Floating Dock / Custom Elementor).
	 * Only fetched asynchronously when behavioral trigger fires (0 bytes on initial HTML load!).
	 */
	public static function ajax_get_smart_nudge(): void {
		Polylang_Compat::maybe_reload_domain();
		$cfg = self::get_config();
		if ( ! self::is_enabled() || 'yes' !== ( $cfg['similar_nudge_enabled'] ?? 'yes' ) ) {
			wp_send_json_success( array( 'show' => false ) );
		}

		$mode       = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['mode'] ) ) : 'next_visit'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cur_pid    = isset( $_POST['current_product_id'] ) ? absint( wp_unslash( $_POST['current_product_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cat_csv    = isset( $_POST['cat_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['cat_ids'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$prod_csv   = isset( $_POST['product_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['product_ids'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$max_items  = max( 1, min( 3, (int) ( $cfg['nudge_max_items'] ?? 1 ) ) );

		$signals = array(
			'cat_ids'     => array_filter( array_map( 'absint', explode( ',', $cat_csv ) ) ),
			'product_ids' => array_filter( array_map( 'absint', explode( ',', $prod_csv ) ) ),
		);
		$profile = self::get_customer_affinity_profile( 0, $signals );

		$seed_id = $cur_pid > 0 ? $cur_pid : (int) ( $signals['product_ids'][0] ?? ( $profile['seed_ids'][0] ?? 0 ) );
		$rec_ids = array();
		if ( $seed_id > 0 ) {
			$rec_ids = self::get_smart_related_ids( $seed_id, $max_items, $cur_pid > 0 ? array( $cur_pid ) : array() );
		}
		if ( count( $rec_ids ) < $max_items ) {
			$more    = self::get_personalized_product_ids( $profile, $max_items, $cur_pid > 0 ? array( $cur_pid ) : array() );
			$rec_ids = array_values( array_unique( array_merge( $rec_ids, $more ) ) );
		}
		$rec_ids = array_slice( $rec_ids, 0, $max_items );

		if ( empty( $rec_ids ) ) {
			wp_send_json_success( array( 'show' => false ) );
		}

		$lang          = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		$items         = array();
		$hero_product  = null;
		foreach ( $rec_ids as $rid ) {
			$p = wc_get_product( (int) $rid );
			if ( ! ( $p instanceof \WC_Product ) || ! $p->is_visible() ) {
				continue;
			}
			if ( null === $hero_product ) {
				$hero_product = $p;
			}
			$img_id = $p->get_image_id();
			$pair   = self::format_nudge_price_pair( $p );
			// Preserve clean html_entity_decode token cleanly in payload metadata.
			$price_txt = html_entity_decode( $pair['price'], ENT_QUOTES, 'UTF-8' );
			$items[]   = array(
				'id'           => (int) $p->get_id(),
				'title'        => $p->get_name(),
				'url'          => $p->get_permalink(),
				'price'        => $price_txt,
				'regularPrice' => $pair['regular_price'],
				'image'        => $img_id ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : (string) wc_placeholder_img_src( 'medium' ),
			);
		}

		if ( empty( $items ) ) {
			wp_send_json_success( array( 'show' => false ) );
		}

		$style = (string) ( $cfg['nudge_style'] ?? 'slide_in' );
		if ( 'auto_rotate' === $style ) {
			$style = ( 'next_visit' === $mode ) ? 'smart_popup' : 'slide_in';
		}

		$design      = (string) ( $cfg['nudge_design'] ?? 'minimal_card' );
		$custom_html = '';
		$tpl_css_url = '';
		$tpl_id      = absint( $cfg['nudge_elementor_template_id'] ?? 0 );

		if ( 'custom_elementor' === $design && $tpl_id > 0 && $hero_product instanceof \WC_Product ) {
			$translated_tpl = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::translate_post_id( $tpl_id ) : $tpl_id;
			$tpl_post       = get_post( $translated_tpl );
			if ( $tpl_post instanceof \WP_Post && 'elementor_library' === $tpl_post->post_type && 'publish' === $tpl_post->post_status ) {
				global $product, $post;
				$prev_product = $product;
				$prev_post    = $post;

				$GLOBALS['wsp_nudge_product'] = $hero_product;
				$product                      = $hero_product;
				$post                         = get_post( $hero_product->get_id() );
				if ( $post instanceof \WP_Post ) {
					setup_postdata( $post );
				}

				if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->frontend ) ) {
					$custom_html = (string) \Elementor\Plugin::$instance->frontend->get_builder_content_for_display( $translated_tpl, true );
					if ( class_exists( '\\Elementor\\Core\\Files\\CSS\\Post' ) ) {
						$css_file = \Elementor\Core\Files\CSS\Post::create( $translated_tpl );
						if ( $css_file && method_exists( $css_file, 'get_url' ) ) {
							$tpl_css_url = (string) $css_file->get_url();
						}
					}
				} else {
					$custom_html = apply_filters( 'the_content', $tpl_post->post_content );
				}

				$product = $prev_product;
				$post    = $prev_post;
				unset( $GLOBALS['wsp_nudge_product'] );
				wp_reset_postdata();
			}

			if ( '' === trim( $custom_html ) ) {
				$design = 'minimal_card';
			}
		} elseif ( 'custom_elementor' === $design ) {
			$design = 'minimal_card';
		}

		wp_send_json_success(
			array(
				'show'            => true,
				'style'           => $style,
				'design'          => $design,
				'position'        => (string) ( $cfg['nudge_position'] ?? 'bottom_start' ),
				'offsetBottom'    => max( 8, min( 180, (int) ( $cfg['nudge_offset_bottom'] ?? 24 ) ) ),
				'offsetSide'      => max( 8, min( 180, (int) ( $cfg['nudge_offset_side'] ?? 24 ) ) ),
				'title'           => ( 'next_visit' === $mode ) ? self::i18n( 'similar_title_next', $lang ) : self::i18n( 'similar_title_view', $lang ),
				'subtitle'        => self::i18n( 'similar_sub', $lang ),
				'items'           => $items,
				'customHtml'      => $custom_html,
				'templateCssUrl'  => $tpl_css_url,
			)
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
			__( 'Personalized Recommendations & Smart Carousel', 'wsp-elementor-product' ),
			__( 'Smart Recommendations', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Save admin settings.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );

		$cfg                             = self::get_config();
		$cfg['enabled']                  = isset( $_POST['enabled'] ) ? 'yes' : 'no';
		$cfg['archive_carousel_enabled'] = isset( $_POST['archive_carousel_enabled'] ) ? 'yes' : 'no';
		$cfg['archive_cats_enabled']     = isset( $_POST['archive_cats_enabled'] ) ? 'yes' : 'no';
		$cfg['smart_related_enabled']    = isset( $_POST['smart_related_enabled'] ) ? 'yes' : 'no';
		$cfg['similar_nudge_enabled']    = isset( $_POST['similar_nudge_enabled'] ) ? 'yes' : 'no';
		$cfg['max_carousel_items']       = max( 3, min( 16, absint( $_POST['max_carousel_items'] ?? 8 ) ) );
		$cfg['nudge_cooldown_hours']     = max( 1, min( 168, absint( $_POST['nudge_cooldown_hours'] ?? 24 ) ) );
		$cfg['nudge_max_items']          = max( 1, min( 3, absint( $_POST['nudge_max_items'] ?? 1 ) ) );

		$design                              = sanitize_key( wp_unslash( (string) ( $_POST['nudge_design'] ?? 'minimal_card' ) ) );
		$cfg['nudge_design']                 = in_array( $design, array( 'minimal_card', 'glass_spotlight', 'custom_elementor' ), true ) ? $design : 'minimal_card';
		$cfg['nudge_elementor_template_id']  = absint( $_POST['nudge_elementor_template_id'] ?? 0 );

		$style               = sanitize_key( wp_unslash( (string) ( $_POST['nudge_style'] ?? 'slide_in' ) ) );
		$cfg['nudge_style']  = in_array( $style, array( 'auto_rotate', 'smart_popup', 'slide_in', 'floating_dock' ), true ) ? $style : 'slide_in';

		$pos                   = sanitize_key( wp_unslash( (string) ( $_POST['nudge_position'] ?? 'bottom_start' ) ) );
		$cfg['nudge_position'] = in_array( $pos, array( 'bottom_start', 'bottom_end', 'bottom_center' ), true ) ? $pos : 'bottom_start';
		$cfg['nudge_offset_bottom'] = max( 8, min( 180, absint( $_POST['nudge_offset_bottom'] ?? 24 ) ) );
		$cfg['nudge_offset_side']   = max( 8, min( 180, absint( $_POST['nudge_offset_side'] ?? 24 ) ) );

		$pages               = sanitize_key( wp_unslash( (string) ( $_POST['nudge_pages'] ?? 'all_pages' ) ) );
		$cfg['nudge_pages']  = in_array( $pages, array( 'all_pages', 'home_and_shop', 'shop_and_product', 'product_only' ), true ) ? $pages : 'all_pages';

		$trig                 = sanitize_key( wp_unslash( (string) ( $_POST['nudge_trigger'] ?? 'both' ) ) );
		$cfg['nudge_trigger'] = in_array( $trig, array( 'next_visit', 'smart_intent', 'time_delay', 'both' ), true ) ? $trig : 'both';
		$cfg['nudge_delay_sec']  = max( 1, min( 60, absint( $_POST['nudge_delay_sec'] ?? 3 ) ) );
		$cfg['nudge_scroll_pct'] = max( 15, min( 90, absint( $_POST['nudge_scroll_pct'] ?? 50 ) ) );

		$cfg['custom_carousel_title'] = sanitize_text_field( wp_unslash( (string) ( $_POST['custom_carousel_title'] ?? '' ) ) );
		$cfg['custom_cats_title']     = sanitize_text_field( wp_unslash( (string) ( $_POST['custom_cats_title'] ?? '' ) ) );

		self::save_config( $cfg );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=recommendations&rec_saved=1' ) );
		exit;
	}

	/**
	 * Fetch published Elementor templates for selector dropdown.
	 *
	 * @return array<int, string>
	 */
	private static function get_elementor_templates_list(): array {
		$out   = array();
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $p ) {
			if ( $p instanceof \WP_Post ) {
				$out[ (int) $p->ID ] = $p->post_title . ' (#' . $p->ID . ')';
			}
		}
		return $out;
	}

	/**
	 * Render Admin Hub page for Personalized Recommendations.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}

		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : ( isset( $_GET['rec_saved'] ) ? 'recommendations' : 'studio' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $active_tab, array( 'studio', 'recommendations' ), true ) ) {
			$active_tab = 'studio';
		}

		$cfg        = self::get_config();
		$my_profile = self::get_customer_affinity_profile( get_current_user_id() );
		$top_cats   = self::get_personalized_category_pills( $my_profile, 6 );
		$el_tpls    = self::get_elementor_templates_list();
		$is_custom  = ( 'custom_elementor' === ( $cfg['nudge_design'] ?? 'minimal_card' ) );
		$studio_url = admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=studio' );
		$recs_url   = admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=recommendations' );
		$live_pops  = class_exists( __NAMESPACE__ . '\\Popup_Studio' ) ? Popup_Studio::count_active_campaigns() : 0;
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<div class="wsp-hub-subtabs" style="display:flex;gap:10px;flex-wrap:wrap;margin:10px 0 18px;">
				<a href="<?php echo esc_url( $studio_url ); ?>" class="button <?php echo 'studio' === $active_tab ? 'button-primary' : ''; ?>" style="border-radius:999px;padding:4px 16px;">
					<?php esc_html_e( 'Occasion, Poster & Product Popups Studio', 'wsp-elementor-product' ); ?>
					<?php if ( $live_pops > 0 ) : ?>
						<span style="margin-inline-start:6px;padding:1px 7px;border-radius:999px;background:rgba(255,255,255,.22);font-size:11px;"><?php echo esc_html( (string) $live_pops ); ?></span>
					<?php endif; ?>
				</a>
				<a href="<?php echo esc_url( $recs_url ); ?>" class="button <?php echo 'recommendations' === $active_tab ? 'button-primary' : ''; ?>" style="border-radius:999px;padding:4px 16px;">
					<?php esc_html_e( 'Personalized Carousel & Similar Product Nudge', 'wsp-elementor-product' ); ?>
				</a>
			</div>

			<?php if ( 'studio' === $active_tab && class_exists( __NAMESPACE__ . '\\Popup_Studio' ) ) : ?>
				<?php Popup_Studio::render_studio_view(); ?>
			<?php else : ?>
			<?php if ( isset( $_GET['rec_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Personalized Recommendations settings saved.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Personalization Engine', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo 'yes' === $cfg['enabled'] ? esc_html__( 'Active', 'wsp-elementor-product' ) : esc_html__( 'Off', 'wsp-elementor-product' ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( '6h cached profile + zero-bloat JS', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Shop Carousel Widget', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:16px;"><?php esc_html_e( '6 Luxury Styles', 'wsp-elementor-product' ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Place via Elementor Shop Widgets', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Similar Product Nudge Design', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:17px;"><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $cfg['nudge_design'] ) ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php echo esc_html( ucwords( str_replace( '_', ' ', (string) $cfg['nudge_style'] ) ) . ' · ' . (int) $cfg['nudge_max_items'] . ' ' . __( 'item(s)', 'wsp-elementor-product' ) ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Smart Related Products', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo 'yes' === $cfg['smart_related_enabled'] ? esc_html__( 'Active', 'wsp-elementor-product' ) : esc_html__( 'Standard', 'wsp-elementor-product' ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Co-purchase + affinity + category', 'wsp-elementor-product' ); ?></span>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADMIN ); ?>" />
				<?php wp_nonce_field( self::NONCE_ADMIN ); ?>
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Personalized Merchandising, Minimal Carousel & Similar-Product Nudge Logic', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Choose a minimal 1-product spotlight, switch between built-in themes or your own Elementor template, and configure exact placement so it never overlaps floating chat or translator bars.', 'wsp-elementor-product' ); ?></p>
					</div>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'wsp-elementor-product' ); ?></button>
				</div>

				<div class="wsp-hub-form-grid">
					<label class="wsp-hub-check"><input type="checkbox" name="enabled" value="1" <?php checked( 'yes', $cfg['enabled'] ); ?> /> <span><?php esc_html_e( 'Enable Personalized Recommendation Engine', 'wsp-elementor-product' ); ?></span></label>
					<label class="wsp-hub-check"><input type="checkbox" name="archive_carousel_enabled" value="1" <?php checked( 'yes', $cfg['archive_carousel_enabled'] ); ?> /> <span><?php esc_html_e( 'Include Recommendation Carousel in My Account Overview (Shop archives remain strictly under your Elementor widgets; place "Veltron Personalized Carousel" from the Shop Widgets panel where desired)', 'wsp-elementor-product' ); ?></span></label>
					<label class="wsp-hub-check"><input type="checkbox" name="archive_cats_enabled" value="1" <?php checked( 'yes', $cfg['archive_cats_enabled'] ); ?> /> <span><?php esc_html_e( 'Rank Minimal Category Strip by Customer Affinity & Purchase History', 'wsp-elementor-product' ); ?></span></label>
					<label class="wsp-hub-check"><input type="checkbox" name="smart_related_enabled" value="1" <?php checked( 'yes', $cfg['smart_related_enabled'] ); ?> /> <span><?php esc_html_e( 'Upgrade Single-Product Related Section with Co-Purchase & Affinity Scoring', 'wsp-elementor-product' ); ?></span></label>
					<label class="wsp-hub-check"><input type="checkbox" name="similar_nudge_enabled" value="1" <?php checked( 'yes', $cfg['similar_nudge_enabled'] ); ?> /> <span><?php esc_html_e( 'Enable Smart Similar Product Notifications (Popup / Slide-In / Dock)', 'wsp-elementor-product' ); ?></span></label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Nudge Design Style / Elementor Template', 'wsp-elementor-product' ); ?></span>
						<select name="nudge_design" id="wsp-nudge-design-select">
							<option value="minimal_card" <?php selected( 'minimal_card', $cfg['nudge_design'] ); ?>><?php esc_html_e( 'Style 1: Minimalist Luxury Card (Light, Clean & Compact)', 'wsp-elementor-product' ); ?></option>
							<option value="glass_spotlight" <?php selected( 'glass_spotlight', $cfg['nudge_design'] ); ?>><?php esc_html_e( 'Style 2: Frosted Glass Spotlight (Dark Modern Accent)', 'wsp-elementor-product' ); ?></option>
							<option value="custom_elementor" <?php selected( 'custom_elementor', $cfg['nudge_design'] ); ?>><?php esc_html_e( 'Custom Elementor Saved Template (Build Your Own Layout)', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>

					<label class="wsp-hub-field" id="wsp-nudge-tpl-wrap" style="<?php echo $is_custom ? '' : 'display:none;'; ?>">
						<span><?php esc_html_e( 'Saved Elementor Template for Nudge', 'wsp-elementor-product' ); ?></span>
						<select name="nudge_elementor_template_id">
							<option value="0"><?php esc_html_e( '— Select an Elementor Template —', 'wsp-elementor-product' ); ?></option>
							<?php foreach ( $el_tpls as $tid => $tlabel ) : ?>
								<option value="<?php echo esc_attr( (string) $tid ); ?>" <?php selected( (int) $cfg['nudge_elementor_template_id'], (int) $tid ); ?>><?php echo esc_html( $tlabel ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Container Presentation Mode', 'wsp-elementor-product' ); ?></span>
						<select name="nudge_style">
							<option value="slide_in" <?php selected( 'slide_in', $cfg['nudge_style'] ); ?>><?php esc_html_e( 'Minimal Floating Corner Card (Recommended)', 'wsp-elementor-product' ); ?></option>
							<option value="smart_popup" <?php selected( 'smart_popup', $cfg['nudge_style'] ); ?>><?php esc_html_e( 'Minimalist Center Popup Modal', 'wsp-elementor-product' ); ?></option>
							<option value="floating_dock" <?php selected( 'floating_dock', $cfg['nudge_style'] ); ?>><?php esc_html_e( 'Expandable Bottom Pill Dock', 'wsp-elementor-product' ); ?></option>
							<option value="auto_rotate" <?php selected( 'auto_rotate', $cfg['nudge_style'] ); ?>><?php esc_html_e( 'Smart Adaptive (Popup on Next Visit + Corner Card on Intent)', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Screen Position (Safe From Chat Widgets)', 'wsp-elementor-product' ); ?></span>
						<select name="nudge_position">
							<option value="bottom_start" <?php selected( 'bottom_start', $cfg['nudge_position'] ); ?>><?php esc_html_e( 'Bottom Left (LTR) / Right (RTL) — Avoids Right-Edge Live Chat', 'wsp-elementor-product' ); ?></option>
							<option value="bottom_end" <?php selected( 'bottom_end', $cfg['nudge_position'] ); ?>><?php esc_html_e( 'Bottom Right (LTR) / Left (RTL)', 'wsp-elementor-product' ); ?></option>
							<option value="bottom_center" <?php selected( 'bottom_center', $cfg['nudge_position'] ); ?>><?php esc_html_e( 'Bottom Center', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Safe Bottom Offset (px)', 'wsp-elementor-product' ); ?></span>
						<input type="number" min="8" max="180" name="nudge_offset_bottom" value="<?php echo esc_attr( (string) $cfg['nudge_offset_bottom'] ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Safe Side Offset (px)', 'wsp-elementor-product' ); ?></span>
						<input type="number" min="8" max="180" name="nudge_offset_side" value="<?php echo esc_attr( (string) $cfg['nudge_offset_side'] ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Display Pages (Targeting Rules)', 'wsp-elementor-product' ); ?></span>
						<select name="nudge_pages">
							<option value="all_pages" <?php selected( 'all_pages', $cfg['nudge_pages'] ); ?>><?php esc_html_e( 'All Storefront Pages (Excludes Cart & Checkout)', 'wsp-elementor-product' ); ?></option>
							<option value="home_and_shop" <?php selected( 'home_and_shop', $cfg['nudge_pages'] ); ?>><?php esc_html_e( 'Homepage, Shop, Categories & Product Pages', 'wsp-elementor-product' ); ?></option>
							<option value="shop_and_product" <?php selected( 'shop_and_product', $cfg['nudge_pages'] ); ?>><?php esc_html_e( 'Shop, Categories & Product Pages Only', 'wsp-elementor-product' ); ?></option>
							<option value="product_only" <?php selected( 'product_only', $cfg['nudge_pages'] ); ?>><?php esc_html_e( 'Single Product Pages Only', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Notification Trigger Timing', 'wsp-elementor-product' ); ?></span>
						<select name="nudge_trigger">
							<option value="both" <?php selected( 'both', $cfg['nudge_trigger'] ); ?>><?php esc_html_e( 'Next Return Visit + Smart Scroll/Exit Intent', 'wsp-elementor-product' ); ?></option>
							<option value="next_visit" <?php selected( 'next_visit', $cfg['nudge_trigger'] ); ?>><?php esc_html_e( 'Next Return Visit Only', 'wsp-elementor-product' ); ?></option>
							<option value="smart_intent" <?php selected( 'smart_intent', $cfg['nudge_trigger'] ); ?>><?php esc_html_e( 'In-Page Scroll / Exit Intent Only', 'wsp-elementor-product' ); ?></option>
							<option value="time_delay" <?php selected( 'time_delay', $cfg['nudge_trigger'] ); ?>><?php esc_html_e( 'After Page Time Delay (Seconds)', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Delay Before Display (Seconds)', 'wsp-elementor-product' ); ?></span>
						<input type="number" min="1" max="60" name="nudge_delay_sec" value="<?php echo esc_attr( (string) $cfg['nudge_delay_sec'] ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Scroll Depth Trigger (%)', 'wsp-elementor-product' ); ?></span>
						<input type="number" min="15" max="90" name="nudge_scroll_pct" value="<?php echo esc_attr( (string) $cfg['nudge_scroll_pct'] ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Cooldown Between Nudges (Hours)', 'wsp-elementor-product' ); ?></span>
						<input type="number" min="1" max="168" name="nudge_cooldown_hours" value="<?php echo esc_attr( (string) $cfg['nudge_cooldown_hours'] ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Recommended Products in Nudge (1 = Minimal Spotlight)', 'wsp-elementor-product' ); ?></span>
						<input type="number" min="1" max="3" name="nudge_max_items" value="<?php echo esc_attr( (string) $cfg['nudge_max_items'] ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Products in Personalized Carousel Row', 'wsp-elementor-product' ); ?></span>
						<input type="number" min="3" max="16" name="max_carousel_items" value="<?php echo esc_attr( (string) $cfg['max_carousel_items'] ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Custom Carousel Heading (Optional)', 'wsp-elementor-product' ); ?></span>
						<input type="text" name="custom_carousel_title" value="<?php echo esc_attr( (string) $cfg['custom_carousel_title'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty for automatic multilingual title', 'wsp-elementor-product' ); ?>" />
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Custom Categories Strip Heading (Optional)', 'wsp-elementor-product' ); ?></span>
						<input type="text" name="custom_cats_title" value="<?php echo esc_attr( (string) $cfg['custom_cats_title'] ); ?>" placeholder="<?php esc_attr_e( 'Leave empty for automatic multilingual title', 'wsp-elementor-product' ); ?>" />
					</label>
				</div>
			</form>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Elementor Custom Nudge Shortcodes & Live Category Affinity', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'When designing a custom Elementor Nudge template, use Loop Card Builder widgets (Loop Image, Loop Title, Loop Price, Loop ATC) or drop any of these dynamic shortcodes:', 'wsp-elementor-product' ); ?></p>
					</div>
					<code>[wsp_personalized_carousel limit="8" show_cats="yes"]</code>
				</div>
				<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:14px;">
					<code>[wsp_nudge_product_card]</code>
					<code>[wsp_nudge_product_image]</code>
					<code>[wsp_nudge_product_title]</code>
					<code>[wsp_nudge_product_price]</code>
					<code>[wsp_nudge_product_cta label="View Product"]</code>
				</div>
				<div style="display:flex;gap:8px;flex-wrap:wrap;">
					<?php foreach ( $top_cats as $tc ) : ?>
						<span class="wsp-dep-badge is-ok"><?php echo esc_html( (string) $tc['name'] ); ?> (<?php echo esc_html( (string) $tc['count'] ); ?>)</span>
					<?php endforeach; ?>
				</div>
			</section>
			<?php endif; ?>
		</div>
		<script>
		(function(){
			var sel = document.getElementById('wsp-nudge-design-select');
			var wrap = document.getElementById('wsp-nudge-tpl-wrap');
			if (sel && wrap) {
				sel.addEventListener('change', function(){
					wrap.style.display = (this.value === 'custom_elementor') ? '' : 'none';
				});
			}
		})();
		</script>
		<?php
	}
}
