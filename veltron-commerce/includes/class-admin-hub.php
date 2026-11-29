<?php
/**
 * Unified Veltron Commerce Admin Hub & Elementor Widget/Module Manager.
 *
 * Provides one central control center in wp-admin for:
 *  - Enabling/disabling global plugin modules (Gift Wrapping, Loyalty Points, Coupon Promo, Reviews Hub)
 *  - Enabling/disabling individual Elementor widgets (All-in-One + 14 Modular widgets)
 *  - Quick stats & shortcuts to Gift Wrapping, Loyalty Points, and Reviews & Media moderation
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Admin_Hub {

	const OPTION_KEY            = 'wsp_pro_settings';
	const GLOBAL_PRODUCT_OPTION = 'wsp_global_product_defaults';
	const MENU_SLUG             = 'wsp-dashboard';
	const PROD_DESIGN_SLUG      = 'wsp-product-design';
	const NONCE_ACT             = 'wsp_admin_hub_save';
	const NONCE_PROD_DESIGN     = 'wsp_product_design_save';
	const NONCE_EXPORT          = 'wsp_admin_export_settings';
	const NONCE_IMPORT          = 'wsp_admin_import_settings';
	const NONCE_LANG                  = 'wsp_switch_hub_lang';
	const NONCE_SYNC_LOCALE           = 'wsp_sync_admin_locale';
	const NONCE_DISMISS_LOCALE_NOTICE = 'wsp_dismiss_locale_notice';
	const USER_META_ADMIN_LANG        = 'wsp_hub_admin_lang';
	const AJAX_ACTION                 = 'wsp_admin_hub_toggle';

	/**
	 * Cached merged settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $settings_cache = null;

	/**
	 * Cached global single-product defaults.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $global_prod_cache = null;

	/**
	 * Top-level page hook suffix.
	 *
	 * @var string
	 */
	private static $screen_hook = '';

	/**
	 * Guard against recursive locale loading when switching Hub textdomain.
	 *
	 * @var bool
	 */
	private static $loading_hub_locale = false;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		// Invalidate badge cache on frontend AND admin events so red badges appear immediately.
		add_action( 'woocommerce_new_order', array( __CLASS__, 'invalidate_action_counts_cache' ), 30 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'invalidate_action_counts_cache' ), 30 );
		add_action( 'woocommerce_update_product', array( __CLASS__, 'invalidate_action_counts_cache' ), 30 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'invalidate_action_counts_cache' ), 30 );
		add_action( 'wp_insert_comment', array( __CLASS__, 'invalidate_action_counts_cache' ), 30 );
		add_action( 'transition_comment_status', array( __CLASS__, 'invalidate_action_counts_cache' ), 30 );
		add_action( 'delete_comment', array( __CLASS__, 'invalidate_action_counts_cache' ), 30 );

		if ( ! is_admin() ) {
			return;
		}
		add_filter( 'plugin_locale', array( __CLASS__, 'filter_plugin_locale' ), 999, 2 );
		add_filter( 'override_load_textdomain', array( __CLASS__, 'filter_override_load_textdomain' ), 999, 3 );
		add_action( 'admin_init', array( __CLASS__, 'bootstrap_hub_textdomains' ), 1 );
		add_action( 'current_screen', array( __CLASS__, 'bootstrap_hub_textdomains' ), 1 );
		add_action( 'admin_post_' . self::NONCE_ACT, array( __CLASS__, 'bootstrap_hub_textdomains' ), 1 );
		add_action( 'admin_post_' . self::NONCE_PROD_DESIGN, array( __CLASS__, 'bootstrap_hub_textdomains' ), 1 );
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 5 );
		add_action( 'admin_menu', array( __CLASS__, 'organize_admin_submenu' ), 999 );
		add_action( 'admin_menu', array( __CLASS__, 'inject_admin_menu_badges' ), 1000 );
		add_action( 'admin_bar_menu', array( __CLASS__, 'register_admin_bar_badges' ), 90 );
		add_action( 'admin_head', array( __CLASS__, 'render_sidebar_menu_css' ) );
		add_action( 'in_admin_header', array( __CLASS__, 'isolate_hub_admin_notices' ), 99999 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_locale_mismatch_notice' ), 5 );
		add_action( 'admin_notices', array( __CLASS__, 'render_dependency_advisory_notice' ) );
		add_action( 'admin_notices', array( __CLASS__, 'render_onboarding_storefront_notice' ) );
		add_action( 'admin_post_' . self::NONCE_ACT, array( __CLASS__, 'handle_form_save' ) );
		add_action( 'admin_post_' . self::NONCE_PROD_DESIGN, array( __CLASS__, 'handle_product_design_save' ) );
		add_action( 'admin_post_' . self::NONCE_EXPORT, array( __CLASS__, 'handle_export_settings' ) );
		add_action( 'admin_post_' . self::NONCE_IMPORT, array( __CLASS__, 'handle_import_settings' ) );
		add_action( 'admin_post_' . self::NONCE_LANG, array( __CLASS__, 'handle_switch_hub_lang' ) );
		add_action( 'admin_post_' . self::NONCE_SYNC_LOCALE, array( __CLASS__, 'handle_sync_admin_locale' ) );
		add_action( 'admin_post_' . self::NONCE_DISMISS_LOCALE_NOTICE, array( __CLASS__, 'handle_dismiss_locale_notice' ) );
		add_action( 'admin_post_wsp_dismiss_dep_notice', array( __CLASS__, 'handle_dismiss_dependency_notice' ) );
		add_action( 'admin_post_wsp_dismiss_setup_banner', array( __CLASS__, 'handle_dismiss_setup_banner' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( __CLASS__, 'handle_ajax_toggle' ) );
	}

	/**
	 * Convert a locale or language tag to a canonical 2-letter code.
	 */
	public static function normalize_lang_short( string $raw ): string {
		$raw = strtolower( trim( $raw ) );
		if ( '' === $raw || 'all' === $raw || 'auto' === $raw ) {
			return '';
		}
		if ( preg_match( '/^([a-z]{2})(?:[-_]|$)/', $raw, $m ) ) {
			return 'nb' === $m[1] ? 'no' : $m[1];
		}
		return '';
	}

	/**
	 * Map a 2-letter language code to its standard WordPress locale.
	 */
	public static function lang_to_locale( string $code ): string {
		$code = self::normalize_lang_short( $code );
		$map  = array(
			'fa' => 'fa_IR',
			'en' => 'en_US',
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'ar' => 'ar',
			'es' => 'es_ES',
			'it' => 'it_IT',
			'nl' => 'nl_NL',
			'tr' => 'tr_TR',
			'ru' => 'ru_RU',
			'pt' => 'pt_PT',
			'pl' => 'pl_PL',
			'sv' => 'sv_SE',
			'da' => 'da_DK',
			'no' => 'nb_NO',
		);
		return $map[ $code ] ?? ( '' !== $code ? $code : 'en_US' );
	}

	/**
	 * Detect all active site languages (Polylang, WPML, WordPress) plus smart built-in Persian & English.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_available_dashboard_languages(): array {
		$known_labels = array(
			'fa' => array( 'native' => 'فارسی', 'rtl' => true ),
			'en' => array( 'native' => 'English', 'rtl' => false ),
			'de' => array( 'native' => 'Deutsch', 'rtl' => false ),
			'fr' => array( 'native' => 'Français', 'rtl' => false ),
			'ar' => array( 'native' => 'العربية', 'rtl' => true ),
			'es' => array( 'native' => 'Español', 'rtl' => false ),
			'it' => array( 'native' => 'Italiano', 'rtl' => false ),
			'nl' => array( 'native' => 'Nederlands', 'rtl' => false ),
			'tr' => array( 'native' => 'Türkçe', 'rtl' => false ),
			'ru' => array( 'native' => 'Русский', 'rtl' => false ),
			'pt' => array( 'native' => 'Português', 'rtl' => false ),
		);

		$langs = array();

		// 1. Always include smart built-in Persian and English defaults.
		$langs['fa'] = array(
			'code'   => 'fa',
			'locale' => 'fa_IR',
			'label'  => 'فارسی',
			'rtl'    => true,
			'source' => 'default',
		);
		$langs['en'] = array(
			'code'   => 'en',
			'locale' => 'en_US',
			'label'  => 'English',
			'rtl'    => false,
			'source' => 'default',
		);

		$add_lang = static function ( string $code, string $locale = '', string $name = '', bool $is_rtl = false ) use ( &$langs, $known_labels ): void {
			$short = self::normalize_lang_short( '' !== $code ? $code : $locale );
			if ( '' === $short ) {
				return;
			}
			$resolved_locale = '' !== $locale ? $locale : self::lang_to_locale( $short );
			$fallback_name   = $known_labels[ $short ]['native'] ?? strtoupper( $short );
			$resolved_rtl    = $is_rtl || ! empty( $known_labels[ $short ]['rtl'] ) || in_array( $short, array( 'fa', 'ar', 'he', 'ur', 'ku', 'ps' ), true );
			if ( isset( $langs[ $short ] ) ) {
				$langs[ $short ]['source'] = 'site';
				if ( '' !== $locale ) {
					$langs[ $short ]['locale'] = $locale;
				}
				return;
			}
			$langs[ $short ] = array(
				'code'   => $short,
				'locale' => $resolved_locale,
				'label'  => '' !== $name ? $name : $fallback_name,
				'rtl'    => $resolved_rtl,
				'source' => 'site',
			);
		};

		// 2. Polylang active languages.
		if ( function_exists( 'pll_languages_list' ) ) {
			$pll_langs = pll_languages_list( array( 'fields' => '' ) );
			if ( is_array( $pll_langs ) ) {
				foreach ( $pll_langs as $pl ) {
					if ( is_object( $pl ) ) {
						$add_lang( (string) ( $pl->slug ?? '' ), (string) ( $pl->locale ?? '' ), (string) ( $pl->name ?? '' ), ! empty( $pl->is_rtl ) );
					} elseif ( is_array( $pl ) ) {
						$add_lang( (string) ( $pl['slug'] ?? '' ), (string) ( $pl['locale'] ?? '' ), (string) ( $pl['name'] ?? '' ), ! empty( $pl['is_rtl'] ) );
					}
				}
			}
		}

		// 3. WPML active languages.
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wpml_langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $wpml_langs ) ) {
				foreach ( $wpml_langs as $wl ) {
					if ( is_array( $wl ) ) {
						$add_lang(
							(string) ( $wl['language_code'] ?? $wl['code'] ?? '' ),
							(string) ( $wl['default_locale'] ?? '' ),
							(string) ( $wl['native_name'] ?? $wl['translated_name'] ?? '' ),
							false
						);
					}
				}
			}
		}

		// 4. Current WordPress site locale & admin user locale.
		$site_loc = function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
		$user_loc = function_exists( 'get_user_locale' ) ? (string) get_user_locale() : $site_loc;
		$add_lang( '', $site_loc );
		$add_lang( '', $user_loc );

		return $langs;
	}

	/**
	 * Check if current wp-admin request is specifically inside a Veltron Commerce Hub page or Hub form save.
	 * Never touches the rest of the WordPress admin panel, menus, or frontend/Elementor AJAX requests.
	 */
	public static function is_hub_page_request(): bool {
		if ( ! is_admin() ) {
			return false;
		}
		if ( self::is_hub_admin_screen() ) {
			return true;
		}
		if ( ! wp_doing_ajax() ) {
			$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $action && ( 0 === strpos( $action, 'wsp_' ) || 0 === strpos( $action, 'aurashop_' ) || 0 === strpos( $action, 'likadeo_' ) ) ) {
				return true;
			}
		} else {
			$ajax_action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( in_array( $ajax_action, array( self::AJAX_ACTION, 'wsp_wizard_apply', 'wsp_batch_prepare', 'wsp_batch_step', 'wsp_diagnostics_run', 'wsp_sp_send_email', 'wsp_sp_save_draft', 'wsp_sp_get_draft_preview' ), true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Inspect current WordPress admin & Hub locale resolution to surface any profile/external-plugin overrides.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_admin_locale_diagnostics(): array {
		$uid          = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$site_locale  = function_exists( 'get_locale' ) ? (string) get_locale() : 'en_US';
		$user_meta    = ( $uid > 0 && function_exists( 'get_user_meta' ) ) ? trim( (string) get_user_meta( $uid, 'locale', true ) ) : '';
		$active_wp    = function_exists( 'determine_locale' )
			? (string) determine_locale()
			: ( function_exists( 'get_user_locale' ) ? (string) get_user_locale() : $site_locale );
		$hub_choice   = self::get_saved_hub_lang_choice();
		$hub_locale   = self::get_effective_hub_locale();

		$ext_filters = array();
		global $wp_filter;
		if ( is_array( $wp_filter ) ) {
			foreach ( array( 'locale', 'determine_locale', 'plugin_locale' ) as $hk ) {
				if ( empty( $wp_filter[ $hk ] ) || ! is_object( $wp_filter[ $hk ] ) || empty( $wp_filter[ $hk ]->callbacks ) ) {
					continue;
				}
				foreach ( $wp_filter[ $hk ]->callbacks as $callbacks ) {
					if ( ! is_array( $callbacks ) ) {
						continue;
					}
					foreach ( $callbacks as $cb ) {
						$fn = $cb['function'] ?? null;
						$label = '';
						if ( is_array( $fn ) && ! empty( $fn[0] ) ) {
							$cls = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
							if ( 0 === strpos( $cls, 'WSP_Elementor_Product\\' ) ) {
								continue;
							}
							$label = $cls . ( ! empty( $fn[1] ) ? '::' . (string) $fn[1] : '' );
						} elseif ( is_string( $fn ) ) {
							if ( 0 === strpos( $fn, 'wsp_' ) ) {
								continue;
							}
							$label = $fn;
						} elseif ( $fn instanceof \Closure ) {
							$label = 'Closure';
						}
						if ( '' !== $label ) {
							$ext_filters[] = $hk . ' -> ' . $label;
						}
					}
				}
			}
		}
		$ext_filters = array_values( array_unique( $ext_filters ) );

		$has_profile_override = ( '' !== $user_meta && $user_meta !== $site_locale );
		$has_wp_mismatch      = ( '' !== $site_locale && '' !== $active_wp && $site_locale !== $active_wp );
		$has_hub_override     = ( 'auto' !== $hub_choice && self::normalize_lang_short( $hub_locale ) !== self::normalize_lang_short( $site_locale ) );

		return array(
			'site_locale'               => $site_locale,
			'user_profile_locale'       => $user_meta,
			'effective_wp_locale'       => $active_wp,
			'hub_saved_choice'          => $hub_choice,
			'hub_effective_locale'      => $hub_locale,
			'external_locale_filters'   => $ext_filters,
			'has_user_profile_override' => $has_profile_override,
			'has_wp_mismatch'           => $has_wp_mismatch,
			'has_hub_override'          => $has_hub_override,
		);
	}

	/**
	 * Determine smart default locale for the plugin dashboard from the WordPress admin user/site locale.
	 * Intentionally ignores frontend Polylang language cookies/filters so the WP admin panel never switches unexpectedly.
	 */
	public static function get_smart_default_locale(): string {
		$det_loc = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';
		if ( '' !== $det_loc ) {
			return $det_loc;
		}
		$user_loc = function_exists( 'get_user_locale' ) ? (string) get_user_locale() : '';
		if ( '' !== $user_loc ) {
			return $user_loc;
		}
		$site_loc = function_exists( 'get_locale' ) ? (string) get_locale() : '';
		if ( '' !== $site_loc ) {
			return $site_loc;
		}
		return ( function_exists( 'is_rtl' ) && is_rtl() ) ? 'fa_IR' : 'en_US';
	}

	/**
	 * Return saved user preference ('auto' or language code like 'fa', 'en', 'de', 'fr').
	 */
	public static function get_saved_hub_lang_choice(): string {
		if ( ! function_exists( 'get_current_user_id' ) ) {
			return 'auto';
		}
		$uid = get_current_user_id();
		if ( $uid <= 0 ) {
			return 'auto';
		}
		$saved = sanitize_key( (string) get_user_meta( $uid, self::USER_META_ADMIN_LANG, true ) );
		if ( '' === $saved || 'auto' === $saved ) {
			return 'auto';
		}
		$avail = self::get_available_dashboard_languages();
		return isset( $avail[ $saved ] ) ? $saved : 'auto';
	}

	/**
	 * Effective WordPress locale active inside the Veltron Commerce Hub.
	 */
	public static function get_effective_hub_locale(): string {
		$choice = self::get_saved_hub_lang_choice();
		if ( 'auto' !== $choice ) {
			$avail = self::get_available_dashboard_languages();
			if ( ! empty( $avail[ $choice ]['locale'] ) ) {
				return (string) $avail[ $choice ]['locale'];
			}
			return self::lang_to_locale( $choice );
		}
		return self::get_smart_default_locale();
	}

	/**
	 * Effective 2-letter language code active inside the Veltron Commerce Hub.
	 */
	public static function get_effective_hub_lang(): string {
		$loc   = self::get_effective_hub_locale();
		$short = self::normalize_lang_short( $loc );
		return '' !== $short ? $short : 'en';
	}

	/**
	 * Whether the Veltron Commerce Hub UI should render in RTL mode.
	 */
	public static function is_hub_rtl(): bool {
		$lang = self::get_effective_hub_lang();
		if ( in_array( $lang, array( 'fa', 'ar', 'he', 'ur', 'ku', 'ps' ), true ) ) {
			return true;
		}
		if ( '' !== $lang ) {
			return false;
		}
		$choice = self::get_saved_hub_lang_choice();
		if ( 'auto' === $choice && function_exists( 'is_rtl' ) ) {
			return (bool) is_rtl();
		}
		return false;
	}

	/**
	 * Force plugin_locale ONLY for Veltron Commerce domains on Veltron Commerce Hub screens.
	 */
	public static function filter_plugin_locale( string $locale, string $domain ): string {
		if ( ! self::is_hub_page_request() || ! in_array( $domain, array( 'wsp-elementor-product', 'aurashop-smart-suite' ), true ) ) {
			return $locale;
		}
		$target = self::get_effective_hub_locale();
		return '' !== $target ? $target : $locale;
	}

	/**
	 * Prevent loading non-English .mo/.l10n.php files when Hub is explicitly set to English on Hub pages only.
	 */
	public static function filter_override_load_textdomain( bool $override, string $domain, string $mofile ): bool {
		if ( self::$loading_hub_locale || ! self::is_hub_page_request() ) {
			return $override;
		}
		if ( ! in_array( $domain, array( 'wsp-elementor-product', 'aurashop-smart-suite' ), true ) ) {
			return $override;
		}
		if ( 'en' === self::get_effective_hub_lang() ) {
			return true;
		}
		return $override;
	}

	/**
	 * Reload Veltron Commerce textdomains strictly inside Veltron Commerce Hub pages (after WP admin_menu renders)
	 * so the WordPress admin bar, sidebar & non-plugin admin screens remain untouched in the user's WP language.
	 */
	public static function bootstrap_hub_textdomains(): void {
		if ( ! self::is_hub_page_request() ) {
			return;
		}
		$lang   = self::get_effective_hub_lang();
		$locale = self::get_effective_hub_locale();

		self::$loading_hub_locale = true;
		if ( 'en' === $lang ) {
			if ( is_textdomain_loaded( 'wsp-elementor-product' ) ) {
				unload_textdomain( 'wsp-elementor-product' );
			}
			if ( is_textdomain_loaded( 'aurashop-smart-suite' ) ) {
				unload_textdomain( 'aurashop-smart-suite' );
			}
			self::$loading_hub_locale = false;
			return;
		}

		$candidates = array(
			WSP_PLUGIN_DIR . 'languages/wsp-elementor-product-' . $locale . '.mo',
			WSP_PLUGIN_DIR . 'languages/wsp-elementor-product-' . self::lang_to_locale( $lang ) . '.mo',
		);
		foreach ( $candidates as $mo_path ) {
			if ( file_exists( $mo_path ) ) {
				if ( is_textdomain_loaded( 'wsp-elementor-product' ) ) {
					unload_textdomain( 'wsp-elementor-product' );
				}
				load_textdomain( 'wsp-elementor-product', $mo_path );
				break;
			}
		}

		$as_candidates = array(
			WSP_PLUGIN_DIR . 'includes/suites/aurashop/languages/aurashop-smart-suite-' . $locale . '.mo',
			WSP_PLUGIN_DIR . 'includes/suites/aurashop/languages/aurashop-smart-suite-' . self::lang_to_locale( $lang ) . '.mo',
		);
		foreach ( $as_candidates as $as_mo ) {
			if ( file_exists( $as_mo ) ) {
				if ( is_textdomain_loaded( 'aurashop-smart-suite' ) ) {
					unload_textdomain( 'aurashop-smart-suite' );
				}
				load_textdomain( 'aurashop-smart-suite', $as_mo );
				break;
			}
		}
		self::$loading_hub_locale = false;
	}

	/**
	 * Handle Dashboard Language Switcher request from Hub Header.
	 */
	public static function handle_switch_hub_lang(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_LANG );

		$lang  = isset( $_REQUEST['wsp_lang'] ) ? sanitize_key( wp_unslash( $_REQUEST['wsp_lang'] ) ) : 'auto';
		$avail = self::get_available_dashboard_languages();
		$value = ( 'auto' === $lang || isset( $avail[ $lang ] ) ) ? $lang : 'auto';
		update_user_meta( get_current_user_id(), self::USER_META_ADMIN_LANG, $value );

		$redirect = isset( $_REQUEST['redirect_to'] ) ? wp_unslash( (string) $_REQUEST['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$redirect = $redirect ? wp_validate_redirect( esc_url_raw( $redirect ), admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) : ( wp_get_referer() ?: admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Full catalog of Elementor widgets bundled in Veltron Commerce.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_widget_catalog(): array {
		return array(
			'wsp_full_product'     => array(
				'title' => __( 'Full WooCommerce Product (All-in-One)', 'wsp-elementor-product' ),
				'desc'  => __( 'Complete high-converting luxury single-product builder in one widget.', 'wsp-elementor-product' ),
				'group' => 'full',
				'icon'  => 'dashicons-products',
			),
			'wsp_breadcrumbs'      => array(
				'title' => __( 'Breadcrumbs', 'wsp-elementor-product' ),
				'desc'  => __( 'Polylang-aware product breadcrumb trail.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-admin-links',
			),
			'wsp_gallery'          => array(
				'title' => __( 'Product Gallery & Video', 'wsp-elementor-product' ),
				'desc'  => __( 'Interactive lightbox, zoom, video badge & variation image swap.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-format-gallery',
			),
			'wsp_title'            => array(
				'title' => __( 'Product Title', 'wsp-elementor-product' ),
				'desc'  => __( 'Typography-customizable product H1 with badges.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-editor-textcolor',
			),
			'wsp_rating_meta'      => array(
				'title' => __( 'Rating, SKU & Category', 'wsp-elementor-product' ),
				'desc'  => __( 'Star summary link, dynamic variation SKU & category chip.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-star-filled',
			),
			'wsp_price'            => array(
				'title' => __( 'Price, Savings & Coupon Promo', 'wsp-elementor-product' ),
				'desc'  => __( 'Live variation price, savings pill, coupon promo & loyalty points badge.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-tag',
			),
			'wsp_short_highlights' => array(
				'title' => __( 'Short Highlights & Description', 'wsp-elementor-product' ),
				'desc'  => __( 'Short product highlights with clean collapsible formatting.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-editor-ul',
			),
			'wsp_add_to_cart'      => array(
				'title' => __( 'Add to Cart, Swatches & Gift Wrap', 'wsp-elementor-product' ),
				'desc'  => __( 'Variation swatches, AJAX Add to Cart, Buy Now, Size Guide & inline Gift Wrap.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-cart',
			),
			'wsp_gift_wrap'        => array(
				'title' => __( 'Gift Wrapping & Greeting Card', 'wsp-elementor-product' ),
				'desc'  => __( 'Standalone category-aware Gift Box, Greeting Card & Gift Message block.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-heart',
			),
			'wsp_shipping_bar'     => array(
				'title' => __( 'Free Shipping Progress Bar', 'wsp-elementor-product' ),
				'desc'  => __( 'Real-time cart + product threshold progress meter.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-car',
			),
			'wsp_info_notice'      => array(
				'title' => __( 'Info Notice Banner', 'wsp-elementor-product' ),
				'desc'  => __( 'Customizable urgency, warranty or shipping notice pill.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-megaphone',
			),
			'wsp_trust_actions'    => array(
				'title' => __( 'Trust Badges & Wishlist / Share', 'wsp-elementor-product' ),
				'desc'  => __( 'Wishlist toggle, copy-link share, payment badges & trust guarantees.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-shield-alt',
			),
			'wsp_tabs'             => array(
				'title' => __( 'Tabs, Reviews & Customer Media', 'wsp-elementor-product' ),
				'desc'  => __( 'Description, specifications, customer media carousel & photo/video reviews.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-index-card',
			),
			'wsp_related'          => array(
				'title' => __( 'Related & Upsell Products', 'wsp-elementor-product' ),
				'desc'  => __( 'Quick-add related & upsell product carousel/grid.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-grid-view',
			),
			'wsp_sticky_bar'       => array(
				'title' => __( 'Sticky Bottom Add-to-Cart Bar', 'wsp-elementor-product' ),
				'desc'  => __( 'Floating mobile & desktop sticky purchase bar synchronized with variations.', 'wsp-elementor-product' ),
				'group' => 'modular',
				'icon'  => 'dashicons-align-full-width',
			),
			'aurashop_smart_filter' => array(
				'title' => __( 'Smart Product Filter (AJAX)', 'wsp-elementor-product' ),
				'desc'  => __( 'Sidebar or top filter bar that filters products live by price, attributes, brand, and specs extracted from descriptions.', 'wsp-elementor-product' ),
				'group' => 'aurashop',
				'icon'  => 'dashicons-filter',
			),
			'aurashop_product_archive' => array(
				'title' => __( 'Shop & Category Product Grid', 'wsp-elementor-product' ),
				'desc'  => __( 'Modern shop & category grid with sorting toolbar, subcategories strip, live color previews, and Quick View.', 'wsp-elementor-product' ),
				'group' => 'aurashop',
				'icon'  => 'dashicons-screenoptions',
			),
			'aurashop_product_showcase' => array(
				'title' => __( 'Product Carousel & Showcase', 'wsp-elementor-product' ),
				'desc'  => __( 'Multi-style product slider and grid with category filter tabs, hover effects, and instant Add to Cart.', 'wsp-elementor-product' ),
				'group' => 'aurashop',
				'icon'  => 'dashicons-slides',
			),
			'aurashop_home_collections' => array(
				'title' => __( 'Veltron Home Sections (Collections · Bestsellers · New)', 'wsp-elementor-product' ),
				'desc'  => __( 'Drag-and-drop multilingual homepage sections with smart active-language category detection, carousel/grid switches, and Atelier Charcoal & Ivory section palette.', 'wsp-elementor-product' ),
				'group' => 'aurashop',
				'icon'  => 'dashicons-layout',
			),
			'wsp_personalized_carousel' => array(
				'title' => __( 'Veltron Personalized Recommendations Carousel', 'wsp-elementor-product' ),
				'desc'  => __( 'Shop & Archive personalized product carousel with 6 luxury/modern styles, 8 color palettes, category chips & instant Add to Cart.', 'wsp-elementor-product' ),
				'group' => 'aurashop',
				'icon'  => 'dashicons-heart',
			),
			'wsp_checkout_builder' => array(
				'title' => __( 'Veltron Checkout & Order Bump Builder', 'wsp-elementor-product' ),
				'desc'  => __( 'Split or 2-step high-converting WooCommerce checkout with one-click Order Bump and trust badges.', 'wsp-elementor-product' ),
				'group' => 'cart',
				'icon'  => 'dashicons-yes-alt',
			),
			'wsp_live_search' => array(
				'title' => __( 'Veltron Instant Live Search', 'wsp-elementor-product' ),
				'desc'  => __( 'Cached AJAX product & SKU live search dropdown with stock badges and theme-agnostic Compare drawer.', 'wsp-elementor-product' ),
				'group' => 'aurashop',
				'icon'  => 'dashicons-search',
			),
			'likadeo_account_dashboard' => array(
				'title' => __( 'Customer Account Dashboard & Loyalty Hub', 'wsp-elementor-product' ),
				'desc'  => __( 'Modern My Account portal with fast tab switching, Coupon Wallet, Loyalty Rewards, Gift Studio, and easy returns.', 'wsp-elementor-product' ),
				'group' => 'account',
				'icon'  => 'dashicons-admin-users',
			),
			'wsp_auth_studio' => array(
				'title' => __( 'Veltron Login, Register & OTP Studio', 'wsp-elementor-product' ),
				'desc'  => __( 'Theme-agnostic Login/Registration & Header Trigger widget with SMS OTP, Email OTP, Email Verification, and Google OAuth.', 'wsp-elementor-product' ),
				'group' => 'account',
				'icon'  => 'dashicons-lock',
			),
			'likadeo_luxury_cart' => array(
				'title' => __( 'Smart Cart & Loyalty Banner', 'wsp-elementor-product' ),
				'desc'  => __( 'Conversion-focused WooCommerce cart with 4 visual themes, free-shipping progress bar, quantity buttons, and instant point redemption.', 'wsp-elementor-product' ),
				'group' => 'cart',
				'icon'  => 'dashicons-cart',
			),
			'likadeo_ultimate_products' => array(
				'title' => __( 'Styled Product Showcase (Grid & Slider)', 'wsp-elementor-product' ),
				'desc'  => __( '5 curated product card designs with variation swatches, quick quantity controls, and one-click Add to Cart.', 'wsp-elementor-product' ),
				'group' => 'showcase',
				'icon'  => 'dashicons-images-alt2',
			),
			'wsp_store_benefits' => array(
				'title' => __( 'Veltron Store Benefits Showcase', 'wsp-elementor-product' ),
				'desc'  => __( 'Editorial 4-card benefits showcase synced with the Atelier Charcoal, Silver & Ivory site palette, smart DE/FR multilingual copy, verified URLs, and full Elementor overrides.', 'wsp-elementor-product' ),
				'group' => 'showcase',
				'icon'  => 'dashicons-awards',
			),
			'wsp_loop_grid_carousel' => array(
				'title' => __( 'Loop Grid & Carousel Builder', 'wsp-elementor-product' ),
				'desc'  => __( 'Render custom Elementor card templates in any Grid, List, or Responsive Carousel with Smart Filter & AJAX pagination.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-layout',
			),
			'wsp_loop_image' => array(
				'title' => __( 'Loop Card — Product Image & Badges', 'wsp-elementor-product' ),
				'desc'  => __( 'Custom loop card image with ratio control, second-image hover swap, and dynamic Sale/New/Sold-Out badges.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-format-image',
			),
			'wsp_loop_title' => array(
				'title' => __( 'Loop Card — Product Title', 'wsp-elementor-product' ),
				'desc'  => __( 'Dynamic linked product title with line clamping and hover accent styling.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-editor-textcolor',
			),
			'wsp_loop_price' => array(
				'title' => __( 'Loop Card — Product Price & Savings', 'wsp-elementor-product' ),
				'desc'  => __( 'Dynamic regular/sale price with optional discount percentage badge.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-tag',
			),
			'wsp_loop_swatches' => array(
				'title' => __( 'Loop Card — Variation Swatches', 'wsp-elementor-product' ),
				'desc'  => __( 'Interactive color, image, and size/volume swatches synced directly with Loop Card Image & ATC.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-art',
			),
			'wsp_loop_atc' => array(
				'title' => __( 'Loop Card — Quick ATC & +/- Stepper', 'wsp-elementor-product' ),
				'desc'  => __( 'AJAX Add-to-Cart button, icon cart action, or instant +/- quantity stepper for fast ordering.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-cart',
			),
			'wsp_loop_meta' => array(
				'title' => __( 'Loop Card — Dynamic Meta & Vertical Pills', 'wsp-elementor-product' ),
				'desc'  => __( 'Render categories, brand, weight, rating, stock, domain pills, or any custom meta/attribute key.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-info-outline',
			),
			'wsp_loop_actions' => array(
				'title' => __( 'Loop Card — Quick View & Actions', 'wsp-elementor-product' ),
				'desc'  => __( 'Floating or inline Quick View popup trigger and wishlist/compare action dock.', 'wsp-elementor-product' ),
				'group' => 'loop',
				'icon'  => 'dashicons-visibility',
			),
		);
	}

	/**
	 * Feature definitions.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function get_feature_catalog(): array {
		return array(
			'gift_wrapping'  => array(
				'title' => __( 'Gift Wrapping & Greeting Cards', 'wsp-elementor-product' ),
				'desc'  => __( 'Let shoppers pick gift boxes, greeting cards, and custom messages right on the product page, automatically carried through to Cart and Orders.', 'wsp-elementor-product' ),
				'page'  => 'wsp-gift-wrapping',
			),
			'loyalty_points' => array(
				'title' => __( 'Loyalty & Customer Rewards', 'wsp-elementor-product' ),
				'desc'  => __( 'Reward customers with points for purchases and reviews, VIP tiers, point history, and instant discount vouchers at checkout.', 'wsp-elementor-product' ),
				'page'  => 'wsp-loyalty-points',
			),
			'account_dashboard' => array(
				'title' => __( 'Customer Account Dashboard & Coupon Wallet', 'wsp-elementor-product' ),
				'desc'  => __( 'Upgrade the default WooCommerce My Account page with a clean modern hub, Coupon Wallet, Gift Studio, Loyalty Rewards, and easy returns.', 'wsp-elementor-product' ),
				'page'  => 'wsp-account-dashboard',
			),
			'luxury_cart' => array(
				'title' => __( 'Smart Cart & Loyalty Banner', 'wsp-elementor-product' ),
				'desc'  => __( 'Replace the standard cart with a conversion-ready layout featuring a free-shipping progress bar, fast quantity buttons, and instant point redemption.', 'wsp-elementor-product' ),
				'page'  => 'wsp-luxury-cart',
			),
			'luxury_showcase' => array(
				'title' => __( 'Product Showcase (Grid & Slider)', 'wsp-elementor-product' ),
				'desc'  => __( 'Display products in stylish grids and carousels with interactive color/size swatches, instant add-to-cart, and curated themes.', 'wsp-elementor-product' ),
				'page'  => 'wsp-luxury-showcase',
			),
			'coupon_promo'   => array(
				'title' => __( 'Automatic Product Coupon Badges', 'wsp-elementor-product' ),
				'desc'  => __( 'Automatically show eligible storewide or product discount coupons on product pages to boost checkout conversions.', 'wsp-elementor-product' ),
				'page'  => '',
			),
			'reviews_media'  => array(
				'title' => __( 'Customer Reviews & Photo/Video Hub', 'wsp-elementor-product' ),
				'desc'  => __( 'Review moderation center for managing verified buyer ratings and customer-uploaded product photos and videos.', 'wsp-elementor-product' ),
				'page'  => 'wsp-reviews-media',
			),
			'aurashop_suite' => array(
				'title' => __( 'Smart Product Filters & Store Archive Suite', 'wsp-elementor-product' ),
				'desc'  => __( 'Instant shop and category filtering by price, attributes, brand, and product details without page reloads, paired with custom shop grids.', 'wsp-elementor-product' ),
				'page'  => 'wsp-smart-suite',
			),
			'smart_recommendations' => array(
				'title' => __( 'Personalized Recommendations & Archive Carousel', 'wsp-elementor-product' ),
				'desc'  => __( 'Minimal personalized category/product carousel row in archives, co-purchase related scoring, and next-visit similar product nudges.', 'wsp-elementor-product' ),
				'page'  => 'wsp-recommendations',
			),
			'price_drop_wishlist' => array(
				'title' => __( 'Price Drop Alerts & Wishlist Analytics', 'wsp-elementor-product' ),
				'desc'  => __( 'Product-page price alert watch button, accurate async drop notifications, customer watchlist tab & admin wishlist/alert tracking.', 'wsp-elementor-product' ),
				'page'  => 'wsp-price-alerts',
			),
			'second_purchase_engine' => array(
				'title' => __( 'Second-Purchase Engine & Ready Emails', 'wsp-elementor-product' ),
				'desc'  => __( 'Highlights the best second purchase beside loyalty points and prepares ready-to-send or editable recommendation emails for admins.', 'wsp-elementor-product' ),
				'page'  => 'wsp-second-purchase',
			),
			'contacts_messaging' => array(
				'title' => __( 'Contacts & Direct Messaging', 'wsp-elementor-product' ),
				'desc'  => __( 'Collects customer inquiries, emails & phone numbers from forms, comments, orders & alerts and dispatches manual emails, SMS or WhatsApp replies.', 'wsp-elementor-product' ),
				'page'  => 'wsp-contacts-messaging',
			),
			'abandoned_cart' => array(
				'title' => __( 'Abandoned Cart Recovery & Winback', 'wsp-elementor-product' ),
				'desc'  => __( 'Action Scheduler / WP-Cron cart capture, multi-stage recovery emails, HMAC one-click restore links, and auto-generated single-use recovery coupons.', 'wsp-elementor-product' ),
				'page'  => 'wsp-abandoned-carts',
			),
			'dynamic_bundles' => array(
				'title' => __( 'Tiered Bulk Pricing & FBT Bundles', 'wsp-elementor-product' ),
				'desc'  => __( 'Quantity-based bulk discount tables and Frequently Bought Together bundle builder with instant cart pricing adjustments.', 'wsp-elementor-product' ),
				'page'  => 'wsp-bundles-pricing',
			),
			'checkout_conversion' => array(
				'title' => __( 'Checkout Studio, Field Builder & Order Bumps', 'wsp-elementor-product' ),
				'desc'  => __( 'Luxury 2-step / 3-step / 1-page split checkout designer with live preview, drag-reorder & custom checkout fields, Order Bump toggles, and thank-you cards.', 'wsp-elementor-product' ),
				'page'  => 'wsp-checkout-bump',
			),
			'live_search_compare' => array(
				'title' => __( 'Instant Live Search & Native Compare Drawer', 'wsp-elementor-product' ),
				'desc'  => __( 'SKU-aware AJAX live product search bar and theme-agnostic Compare dock & matrix with Differences Only filtering.', 'wsp-elementor-product' ),
				'page'  => 'wsp-roi-analytics',
			),
			'ai_hub' => array(
				'title' => __( 'Veltron AI Hub — Concierge, Smart Search', 'wsp-elementor-product' ),
				'desc'  => __( 'Dual-mode AI engine: your own API key or the built-in zero-cost engine grounded in your live catalog.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-hub',
			),
			'ai_concierge' => array(
				'title' => __( 'AI Shopping Concierge', 'wsp-elementor-product' ),
				'desc'  => __( 'Floating chat advisor + Elementor widget with real product cards, stock/price answers and add-to-cart in the chat.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-concierge-settings',
			),
			'ai_live_chat' => array(
				'title' => __( 'Live Chat Desk', 'wsp-elementor-product' ),
				'desc'  => __( 'Real-time agent inbox with sound alerts, product picker and AI reply drafting.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-live-chat',
			),
			'ai_search' => array(
				'title' => __( 'AI Smart Search', 'wsp-elementor-product' ),
				'desc'  => __( 'Typo-tolerant, descriptive, voice and colour/image search with a beautiful palette UI.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-search-settings',
			),
			'ai_copywriter' => array(
				'title' => __( 'AI Copywriter & Polylang Translator', 'wsp-elementor-product' ),
				'desc'  => __( 'Bulk descriptions, highlights, SEO meta and image ALT, plus Polylang-preserving product translation.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-copywriter',
			),
			'ai_rfm' => array(
				'title' => __( 'AI RFM & Order Risk Guard', 'wsp-elementor-product' ),
				'desc'  => __( 'VIP / second-purchase / churn / COD-cancel scoring with automatic win-back campaigns.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ai-rfm',
			),
			'flow_builder' => array(
				'title' => __( 'Visual Automation Flow Builder', 'wsp-elementor-product' ),
				'desc'  => __( 'Draw if / wait / condition / action flows with three ready-made commerce scenarios.', 'wsp-elementor-product' ),
				'page'  => 'wsp-flow-builder',
			),
			'oneclick_upsell' => array(
				'title' => __( '1-Click Post-Purchase Upsell', 'wsp-elementor-product' ),
				'desc'  => __( 'Thank-you page offer with countdown, added to the existing order without re-entering payment.', 'wsp-elementor-product' ),
				'page'  => 'wsp-upsell-oneclick',
			),
			'dynamic_pricing' => array(
				'title' => __( 'Dynamic Pricing, BOGO & Free Gifts', 'wsp-elementor-product' ),
				'desc'  => __( 'BOGO rules, loyalty-tier discounts, cart-threshold discounts and automatic physical gifts.', 'wsp-elementor-product' ),
				'page'  => 'wsp-dynamic-pricing',
			),
			'ab_testing' => array(
				'title' => __( 'A/B Testing with Auto Winner', 'wsp-elementor-product' ),
				'desc'  => __( 'Split-test popups, product titles, CTAs and checkout layouts, then roll out the winner automatically.', 'wsp-elementor-product' ),
				'page'  => 'wsp-ab-testing',
			),
			'webhook_hub' => array(
				'title' => __( 'Webhook Hub, Telegram Bot & WhatsApp', 'wsp-elementor-product' ),
				'desc'  => __( 'Order events to Telegram (with status control), WhatsApp Cloud API and n8n / Make / Zapier.', 'wsp-elementor-product' ),
				'page'  => 'wsp-webhook-hub',
			),
			'mini_cart_drawer' => array(
				'title' => __( 'Slide-out Cart Drawer & Free-Shipping Bar', 'wsp-elementor-product' ),
				'desc'  => __( 'Mini-cart drawer with floating trigger, free-shipping meter, smart pairings, coupon box and quick checkout.', 'wsp-elementor-product' ),
				'page'  => 'wsp-header-builder',
			),
			'mega_header' => array(
				'title' => __( 'Smart Header & Mega Menu Builder', 'wsp-elementor-product' ),
				'desc'  => __( 'Category images, bestsellers, live search, cart/wishlist counters, language switcher and RTL support.', 'wsp-elementor-product' ),
				'page'  => 'wsp-header-builder',
			),
			'shoppable_stories' => array(
				'title' => __( 'Shoppable Stories & Hotspot Lookbook', 'wsp-elementor-product' ),
				'desc'  => __( 'Instagram-style stories and image hotspots with “add the whole set to cart”.', 'wsp-elementor-product' ),
				'page'  => 'wsp-stories',
			),
			'spin_win' => array(
				'title' => __( 'Spin-to-Win & Scratch Cards', 'wsp-elementor-product' ),
				'desc'  => __( 'Landing widget + popup mode tied to locked single-use coupons.', 'wsp-elementor-product' ),
				'page'  => 'wsp-spin-win',
			),
			'compare_matrix' => array(
				'title' => __( 'Inline Comparison / Spec Matrix', 'wsp-elementor-product' ),
				'desc'  => __( 'Compare 2–4 products with tick/cross rows in a responsive matrix.', 'wsp-elementor-product' ),
				'page'  => 'wsp-smart-suite',
			),
			'social_proof' => array(
				'title' => __( 'Live Social Proof & Urgency Ticker', 'wsp-elementor-product' ),
				'desc'  => __( 'Real recent-order proof, live visitor count and true stock urgency.', 'wsp-elementor-product' ),
				'page'  => 'wsp-social-proof',
			),
			'promo_bar' => array(
				'title' => __( 'Smart Multilingual Promo Bar', 'wsp-elementor-product' ),
				'desc'  => __( 'Rotating multilingual messages, one-click coupon copy and page targeting.', 'wsp-elementor-product' ),
				'page'  => 'wsp-promo-bar',
			),
			'store_credit' => array(
				'title' => __( 'Store Credit Wallet', 'wsp-elementor-product' ),
				'desc'  => __( 'Top-ups, cashback, refund-to-credit and a checkout wallet checkbox.', 'wsp-elementor-product' ),
				'page'  => 'wsp-store-credit',
			),
			'preorder_eta' => array(
				'title' => __( 'Pre-Order, Deposit & Delivery ETA', 'wsp-elementor-product' ),
				'desc'  => __( 'Pre-order and deposit payments plus a cutoff-aware delivery estimator with holidays.', 'wsp-elementor-product' ),
				'page'  => 'wsp-preorder-eta',
			),
			'wholesale_b2b' => array(
				'title' => __( 'Wholesale & B2B Suite', 'wsp-elementor-product' ),
				'desc'  => __( 'Role-based prices, fast bulk order table and quote-to-PDF.', 'wsp-elementor-product' ),
				'page'  => 'wsp-wholesale',
			),
			'funnel_analytics' => array(
				'title' => __( 'Funnel Drop-off & Stock Forecast', 'wsp-elementor-product' ),
				'desc'  => __( 'Product → cart → checkout → payment drop-off plus days-of-stock-left alerts.', 'wsp-elementor-product' ),
				'page'  => 'wsp-funnel-analytics',
			),
			'asset_optimizer' => array(
				'title' => __( 'Conditional Asset Loader', 'wsp-elementor-product' ),
				'desc'  => __( 'Only loads the CSS/JS of widgets that actually render on the page.', 'wsp-elementor-product' ),
				'page'  => 'wsp-asset-optimizer',
			),
			'seo_feeds' => array(
				'title' => __( 'Structured Data & Shopping Feeds', 'wsp-elementor-product' ),
				'desc'  => __( 'Product/Offer/Review/FAQ JSON-LD plus per-language Google Shopping and Meta catalog XML.', 'wsp-elementor-product' ),
				'page'  => 'wsp-seo-feeds',
			),
		);
	}

	/**
	 * Get merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		if ( null !== self::$settings_cache ) {
			return self::$settings_cache;
		}
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$default_features = array(
			'gift_wrapping'          => true,
			'loyalty_points'         => true,
			'account_dashboard'      => true,
			'luxury_cart'            => true,
			'luxury_showcase'        => true,
			'coupon_promo'           => true,
			'reviews_media'          => true,
			'aurashop_suite'         => true,
			'smart_recommendations'  => true,
			'price_drop_wishlist'    => true,
			'second_purchase_engine' => true,
			'contacts_messaging'     => true,
			'abandoned_cart'         => true,
			'dynamic_bundles'        => true,
			'checkout_conversion'    => true,
			'live_search_compare'    => true,
			'ai_hub'                 => true,
			'ai_concierge'           => true,
			'ai_live_chat'           => true,
			'ai_search'              => true,
			'ai_copywriter'          => true,
			'ai_rfm'                 => true,
			'flow_builder'           => true,
			'oneclick_upsell'        => true,
			'dynamic_pricing'        => true,
			'ab_testing'             => true,
			'webhook_hub'            => true,
			'mini_cart_drawer'       => true,
			'mega_header'            => true,
			'shoppable_stories'      => true,
			'spin_win'               => true,
			'compare_matrix'         => true,
			'social_proof'           => true,
			'promo_bar'              => true,
			'store_credit'           => true,
			'preorder_eta'           => true,
			'wholesale_b2b'          => true,
			'funnel_analytics'       => true,
			'asset_optimizer'        => true,
			'seo_feeds'              => true,
			// Surfaces that carry Display Rules. Present in the defaults so a
			// site that never saves the rules screen still reports "on", and
			// saving the screen cannot create a phantom key.
			'ai_concierge'           => true,
			'ai_live_chat'           => true,
			'ai_search'              => true,
		);
		$features         = isset( $saved['features'] ) && is_array( $saved['features'] )
			? array_merge( $default_features, array_map( 'boolval', $saved['features'] ) )
			: $default_features;

		$disabled_widgets = isset( $saved['disabled_widgets'] ) && is_array( $saved['disabled_widgets'] )
			? array_values( array_unique( array_map( 'sanitize_key', $saved['disabled_widgets'] ) ) )
			: array();

		self::$settings_cache = array(
			'features'         => $features,
			'disabled_widgets' => $disabled_widgets,
		);
		return self::$settings_cache;
	}

	/**
	 * Persist a whole set of feature flags at once.
	 *
	 * The Display Rules screen submits one checkbox per surface, so an absent
	 * key means "unticked" rather than "untouched". Writing only the keys it
	 * owns keeps the dashboard's other switches intact.
	 *
	 * @param array<int, string> $enabled Keys that were ticked.
	 */
	public static function set_feature_flags( array $enabled ): void {
		$settings = self::get_settings();
		$known    = array_keys( self::default_feature_keys() );

		foreach ( $known as $key ) {
			$settings['features'][ $key ] = in_array( $key, $enabled, true );
		}
		self::save_settings( $settings );
	}

	/**
	 * Every feature key the plugin knows about.
	 *
	 * Reads the same array get_settings() uses rather than restating it. An
	 * earlier version of this method listed the keys by hand, and the hand list
	 * had drifted: thirteen real keys were missing, so saving the Display Rules
	 * screen would have written `false` for modules the shop owner never touched
	 * — silently switching off reviews, abandoned cart, the AI hub and more.
	 *
	 * @return array<string, bool>
	 */
	public static function default_feature_keys(): array {
		$settings = self::get_settings();
		return is_array( $settings['features'] ?? null ) ? $settings['features'] : array();
	}

	/**
	 * Persist updated settings.
	 *
	 * @param array<string, mixed> $settings New settings array.
	 */
	public static function save_settings( array $settings ): void {
		update_option( self::OPTION_KEY, $settings, true );
		self::$settings_cache = null;
	}

	/**
	 * Default Global Single Product & Storefront Theme Settings (managed in Dashboard).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_global_product_defaults(): array {
		if ( null !== self::$global_prod_cache ) {
			return self::$global_prod_cache;
		}
		$defs = array(
			'enforce_global'              => 'no',
			'design_preset'               => 'classic',
			'gallery_position'            => 'inherit',
			'thumbs_position'             => 'inherit',
			'gallery_aspect_ratio'        => 'inherit',
			'swatch_layout'               => 'inherit',
			'accent_color'                => '',
			'accent_hover_color'          => '',
			'surface_color'               => '',
			'text_color'                  => '',
			'border_radius'               => 16,
			'free_shipping_threshold'     => 0,
			'blend_white_bg'              => 'yes',
			'sticky_gallery'              => 'yes',
			'show_breadcrumbs'            => 'yes',
			'show_prev_next'              => 'yes',
			'show_brand'                  => 'yes',
			'show_rating'                 => 'yes',
			'show_stock_badge'            => 'yes',
			'show_short_desc'             => 'yes',
			'show_highlights'             => 'yes',
			'show_meta'                   => 'yes',
			'show_shipping_bar'           => 'yes',
			'show_coupon_promo'           => 'yes',
			'show_info_notice'            => 'yes',
			'show_loyalty_earn_badge'     => 'yes',
			'show_gift_wrap'              => 'yes',
			'show_buy_now'                => 'yes',
			'show_sticky_atc'             => 'yes',
			'enable_zoom'                 => 'yes',
			'enable_lightbox'             => 'yes',
			'show_trust_badges'           => 'yes',
			'show_wishlist'               => 'yes',
			'show_share'                  => 'yes',
			'show_size_guide'             => 'yes',
			'show_video_button'           => 'yes',
			'show_customer_media_gallery' => 'yes',
			'show_tabs'                   => 'yes',
			'show_related'                => 'yes',
			'show_upsells'                => 'yes',
			'related_limit'               => 4,
			'hide_geolocation_notices'    => 'yes',
			'enable_ajax_atc'             => 'yes',
			'open_side_cart_on_atc'       => 'yes',
		);
		$saved = get_option( self::GLOBAL_PRODUCT_OPTION, array() );
		if ( is_array( $saved ) ) {
			$defs = array_merge( $defs, $saved );
		}
		self::$global_prod_cache = $defs;
		return self::$global_prod_cache;
	}

	/**
	 * Persist Global Single Product defaults cleanly.
	 *
	 * @param array<string, mixed> $cfg Settings array.
	 */
	public static function save_global_product_defaults( array $cfg ): void {
		update_option( self::GLOBAL_PRODUCT_OPTION, $cfg, false );
		self::$global_prod_cache = null;
	}

	/**
	 * Build inline CSS variable string for the root product/modular wrapper so Dashboard theme overrides beat Elementor CSS.
	 */
	public static function get_global_inline_style_attr(): string {
		$gp = self::get_global_product_defaults();
		if ( 'yes' !== ( $gp['enforce_global'] ?? 'no' ) ) {
			return '';
		}

		$pal = class_exists( __NAMESPACE__ . '\\Industry_Presets' )
			? Industry_Presets::resolve_palette_for_preset( 'single_product', (string) ( $gp['design_preset'] ?? 'classic' ) )
			: array();

		$accent  = ! empty( $gp['accent_color'] ) ? sanitize_hex_color( (string) $gp['accent_color'] ) : sanitize_hex_color( (string) ( $pal['accent'] ?? '' ) );
		$accent_h = ! empty( $gp['accent_hover_color'] ) ? sanitize_hex_color( (string) $gp['accent_hover_color'] ) : sanitize_hex_color( (string) ( $pal['accent_hover'] ?? '' ) );
		$surface = ! empty( $gp['surface_color'] ) ? sanitize_hex_color( (string) $gp['surface_color'] ) : sanitize_hex_color( (string) ( $pal['surface'] ?? '' ) );
		$card_bg = ! empty( $gp['surface_color'] ) ? sanitize_hex_color( (string) $gp['surface_color'] ) : sanitize_hex_color( (string) ( $pal['card_bg'] ?? '' ) );
		$text    = ! empty( $gp['text_color'] ) ? sanitize_hex_color( (string) $gp['text_color'] ) : sanitize_hex_color( (string) ( $pal['text'] ?? '' ) );
		$muted   = sanitize_hex_color( (string) ( $pal['muted'] ?? '' ) );
		$border  = sanitize_hex_color( (string) ( $pal['border'] ?? '' ) );

		$parts = array();
		if ( $accent ) {
			$parts[] = '--wsp-accent:' . $accent;
			if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
				$parts[] = '--wsp-btn-text:' . Industry_Presets::best_text_contrast( $accent );
			}
		}
		if ( $accent_h ) {
			$parts[] = '--wsp-accent-hover:' . $accent_h;
		}
		if ( $surface ) {
			$parts[] = '--wsp-surface:' . $surface;
		}
		if ( $card_bg ) {
			$parts[] = '--wsp-card-bg:' . $card_bg;
		}
		if ( $text ) {
			$parts[] = '--wsp-text:' . $text;
		}
		if ( $muted ) {
			$parts[] = '--wsp-muted:' . $muted;
		}
		if ( $border ) {
			$parts[] = '--wsp-border:' . $border;
		}
		if ( isset( $gp['border_radius'] ) && '' !== (string) $gp['border_radius'] ) {
			$r       = max( 0, min( 32, (int) $gp['border_radius'] ) );
			$parts[] = '--wsp-radius:' . $r . 'px';
			$parts[] = '--wsp-inner-radius:' . max( 0, $r - 4 ) . 'px';
		}

		return empty( $parts ) ? '' : implode( ';', $parts ) . ';';
	}

	/**
	 * Apply Dashboard Global Product settings cleanly to widget settings.
	 *
	 * @param array<string, mixed> $settings Elementor widget settings.
	 * @return array<string, mixed>
	 */
	public static function apply_global_product_settings( array $settings ): array {
		$g       = self::get_global_product_defaults();
		$enforce = ( 'yes' === ( $g['enforce_global'] ?? 'no' ) );

		if ( $enforce ) {
			if ( ! empty( $g['design_preset'] ) ) {
				$settings['design_preset'] = (string) $g['design_preset'];
			}

			foreach (
				array(
					'gallery_position'     => array( 'start', 'end' ),
					'thumbs_position'      => array( 'bottom', 'start', 'end', 'none' ),
					'gallery_aspect_ratio' => array( 'auto', '1-1', '4-5', '3-4', '4-3' ),
					'swatch_layout'        => array( 'stacked', 'compact_grid' ),
				) as $layout_key => $valid_vals
			) {
				$val = (string) ( $g[ $layout_key ] ?? 'inherit' );
				if ( 'inherit' !== $val && in_array( $val, $valid_vals, true ) ) {
					$settings[ $layout_key ] = $val;
				}
			}

			$toggle_keys = array(
				'blend_white_bg',
				'sticky_gallery',
				'show_breadcrumbs',
				'show_prev_next',
				'show_brand',
				'show_rating',
				'show_stock_badge',
				'show_short_desc',
				'show_highlights',
				'show_meta',
				'show_shipping_bar',
				'show_coupon_promo',
				'show_info_notice',
				'show_loyalty_earn_badge',
				'show_gift_wrap',
				'show_buy_now',
				'show_sticky_atc',
				'enable_zoom',
				'enable_lightbox',
				'show_trust_badges',
				'show_wishlist',
				'show_share',
				'show_size_guide',
				'show_video_button',
				'show_customer_media_gallery',
				'show_tabs',
				'show_related',
				'show_upsells',
				'hide_geolocation_notices',
				'enable_ajax_atc',
				'open_side_cart_on_atc',
			);
			foreach ( $toggle_keys as $tk ) {
				if ( isset( $g[ $tk ] ) ) {
					$settings[ $tk ] = ( 'yes' === $g[ $tk ] ) ? 'yes' : '';
				}
			}
			$settings['show_free_shipping_bar'] = ( 'yes' === ( $g['show_shipping_bar'] ?? 'yes' ) ) ? 'yes' : '';
			$settings['show_sticky_bar']        = ( 'yes' === ( $g['show_sticky_atc'] ?? 'yes' ) ) ? 'yes' : '';
			$settings['show_secondary_actions'] = ( 'yes' === ( $settings['show_wishlist'] ?? '' ) || 'yes' === ( $settings['show_share'] ?? '' ) || 'yes' === ( $settings['show_size_guide'] ?? '' ) ) ? 'yes' : '';
			$rel_lim                            = max( 2, min( 12, (int) ( $g['related_limit'] ?? 4 ) ) );
			$settings['related_limit']          = $rel_lim;
			$settings['related_low_limit']      = $rel_lim;
			$settings['related_high_limit']     = $rel_lim;
			if ( isset( $g['free_shipping_threshold'] ) && (float) $g['free_shipping_threshold'] > 0 ) {
				$settings['free_shipping_source']           = 'custom';
				$settings['free_shipping_threshold']        = (float) $g['free_shipping_threshold'];
				$settings['free_shipping_custom_threshold'] = (float) $g['free_shipping_threshold'];
			}
		} else {
			// Still apply global settings when widget fields are explicitly empty / 'inherit'.
			if ( empty( $settings['design_preset'] ) || 'inherit' === $settings['design_preset'] ) {
				$settings['design_preset'] = (string) ( $g['design_preset'] ?? 'classic' );
			}
		}

		// Sync Dashboard Module Toggles & Elementor Widget Manager disabled widgets directly into All-in-One & Modular templates.
		if ( ! self::is_widget_enabled( 'wsp_breadcrumbs' ) ) {
			$settings['show_breadcrumbs'] = '';
			$settings['show_prev_next']   = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_rating_meta' ) ) {
			$settings['show_rating'] = '';
			$settings['show_meta']   = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_short_highlights' ) ) {
			$settings['show_short_desc'] = '';
			$settings['show_highlights'] = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_shipping_bar' ) ) {
			$settings['show_shipping_bar']      = '';
			$settings['show_free_shipping_bar'] = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_sticky_bar' ) ) {
			$settings['show_sticky_atc'] = '';
			$settings['show_sticky_bar'] = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_trust_actions' ) ) {
			$settings['show_trust_badges']      = '';
			$settings['show_wishlist']          = '';
			$settings['show_share']             = '';
			$settings['show_secondary_actions'] = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_related' ) ) {
			$settings['show_related'] = '';
			$settings['show_upsells'] = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_tabs' ) ) {
			$settings['show_tabs'] = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_info_notice' ) ) {
			$settings['show_info_notice']  = '';
			$settings['show_coupon_promo'] = '';
		}
		if ( ! self::is_widget_enabled( 'wsp_gift_wrap' ) || ! self::is_feature_enabled( 'gift_wrapping' ) ) {
			$settings['show_gift_wrap'] = '';
		}
		if ( ! self::is_feature_enabled( 'loyalty_points' ) ) {
			$settings['show_loyalty_earn_badge'] = '';
		}
		if ( ! self::is_feature_enabled( 'coupon_promo' ) ) {
			$settings['show_coupon_promo'] = '';
		}
		if ( ! self::is_feature_enabled( 'reviews_media' ) ) {
			$settings['review_allow_media']          = '';
			$settings['show_customer_media_gallery'] = '';
		}

		return $settings;
	}

	/**
	 * Check whether a top-level plugin module is enabled.
	 *
	 * @param string $feature Feature key.
	 */
	public static function is_feature_enabled( string $feature ): bool {
		$settings = self::get_settings();
		// A feature key added in a later release is absent on upgraded sites.
		// Absent must mean "on" — otherwise an upgrade silently switches the
		// module off for every existing customer.
		if ( ! isset( $settings['features'][ $feature ] ) ) {
			return true;
		}
		return ! empty( $settings['features'][ $feature ] );
	}

	/**
	 * Check whether an Elementor widget is enabled.
	 *
	 * @param string $widget_slug Widget slug (e.g. 'wsp_full_product').
	 */
	public static function is_widget_enabled( string $widget_slug ): bool {
		$settings = self::get_settings();
		if ( 'wsp_gift_wrap' === $widget_slug && ! self::is_feature_enabled( 'gift_wrapping' ) ) {
			return false;
		}
		if ( 'likadeo_account_dashboard' === $widget_slug && ! self::is_feature_enabled( 'account_dashboard' ) ) {
			return false;
		}
		if ( 'wsp_auth_studio' === $widget_slug && class_exists( __NAMESPACE__ . '\\Auth_Studio' ) && ! Auth_Studio::is_enabled() ) {
			return false;
		}
		if ( 'likadeo_luxury_cart' === $widget_slug && ! self::is_feature_enabled( 'luxury_cart' ) ) {
			return false;
		}
		if ( 'likadeo_ultimate_products' === $widget_slug && ! self::is_feature_enabled( 'luxury_showcase' ) ) {
			return false;
		}
		if ( 0 === strpos( $widget_slug, 'aurashop_' ) && ! self::is_feature_enabled( 'aurashop_suite' ) ) {
			return false;
		}
		return ! in_array( $widget_slug, (array) $settings['disabled_widgets'], true );
	}

	/**
	 * Register the unified Veltron Commerce admin menu & Dashboard submenu.
	 */
	public static function register_admin_menu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap        = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		$icon       = 'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none"><defs><linearGradient id="wspMenuGrad" x1="2" y1="2" x2="22" y2="22" gradientUnits="userSpaceOnUse"><stop offset="0%" stop-color="#fde6b6"/><stop offset="55%" stop-color="#e5b368"/><stop offset="100%" stop-color="#b9833a"/></linearGradient></defs><rect x="2.2" y="2.2" width="19.6" height="19.6" rx="5.5" fill="url(#wspMenuGrad)" fill-opacity="0.18" stroke="url(#wspMenuGrad)" stroke-width="1.7"/><path d="M6.8 8.4L12 17.2L17.2 8.4" stroke="url(#wspMenuGrad)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/><path d="M12 4.6L13.2 6.5L12 8.4L10.8 6.5L12 4.6Z" fill="#fde6b6"/></svg>' );
		$menu_title = '<span class="wsp-top-menu-inner"><span class="wsp-top-menu-text">' . esc_html__( 'Veltron Commerce', 'wsp-elementor-product' ) . '</span></span>';

		self::$screen_hook = add_menu_page(
			__( 'Veltron Commerce', 'wsp-elementor-product' ),
			$menu_title,
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_dashboard_page' ),
			$icon,
			55
		);

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Dashboard & Widgets', 'wsp-elementor-product' ),
			__( 'Dashboard & Modules', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_dashboard_page' )
		);

		// The plugin registers 48 submenu entries. Printing them all makes the
		// admin sidebar unusable (it scrolls past the fold), so after every
		// module has registered we keep only one entry per category and let
		// the hub header — which lists all 25 screens with icons and badges —
		// do the navigation. Nothing becomes unreachable: each screen keeps its
		// own URL and remains deep-linkable.
		add_action( 'admin_menu', array( __CLASS__, 'compact_admin_menu' ), 999 );

		add_submenu_page(
			self::MENU_SLUG,
			__( 'Single Product Builder & Global Defaults', 'wsp-elementor-product' ),
			__( 'Single Product Builder', 'wsp-elementor-product' ),
			$cap,
			self::PROD_DESIGN_SLUG,
			array( __CLASS__, 'render_product_design_page' )
		);
	}

	/**
	 * Categorized navigation structure shared across WP Sidebar and Hub Header.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_nav_categories(): array {
		$can_diag     = current_user_can( 'manage_options' );
		$system_items = array(
			'wsp-docs' => array(
				'label' => __( 'Module Guides & Docs', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-book-alt',
			),
		);
		if ( $can_diag ) {
			$system_items['wsp-diagnostics'] = array(
				'label' => __( 'Security & Self-Tests', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-shield-alt',
			);
		}
		return array(
			'overview'   => array(
				'label' => __( 'Overview & Setup', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-dashboard',
				'items' => array(
					self::MENU_SLUG         => array(
						'label' => __( 'Dashboard & Modules', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-dashboard',
					),
					'wsp-setup-wizard'      => array(
						'label' => __( 'Magic Setup Wizard', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-superhero-alt',
					),
					'wsp-template-takeover' => array(
						'label' => __( 'Template Takeover', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-layout',
					),
				),
			),
			'storefront' => array(
				'label' => __( 'Storefront Builders', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-store',
				'items' => array(
					self::PROD_DESIGN_SLUG  => array(
						'label' => __( 'Single Product Builder', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-products',
					),
					'wsp-smart-suite'       => array(
						'label' => __( 'Shop & Archive Builder', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-store',
					),
					'wsp-luxury-cart'       => array(
						'label' => __( 'Cart Page Builder', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-cart',
					),
					'wsp-checkout-bump'     => array(
						'label' => __( 'Checkout & Thank-You', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-yes-alt',
					),
					'wsp-account-dashboard' => array(
						'label' => __( 'Account Page Builder', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-admin-users',
					),
				),
			),
			'ai'         => array(
				'label' => __( 'Veltron AI', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-superhero',
				'items' => array(
					'wsp-ai-hub'                => array(
						'label' => __( 'AI Hub & Engine', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-superhero',
					),
					'wsp-ai-concierge-settings' => array(
						'label' => __( 'AI Concierge', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-format-chat',
					),
					'wsp-ai-search-settings'    => array(
						'label' => __( 'AI Smart Search', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-search',
					),
					'wsp-ai-copywriter'         => array(
						'label' => __( 'Copywriter & Translator', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-edit',
					),
					'wsp-ai-live-chat'          => array(
						'label' => __( 'Live Chat Desk', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-groups',
					),
					'wsp-ai-rfm'                => array(
						'label' => __( 'RFM & Risk Guard', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-chart-pie',
					),
				),
			),
			'retention'  => array(
				'label' => __( 'Loyalty & Customer', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-awards',
				'items' => array(
					'wsp-roi-analytics'          => array(
						'label' => __( 'Profit, COGS & ROI Studio', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-chart-bar',
					),
					'wsp-recommendations'        => array(
						'label' => __( 'Smart Popups & Recs', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-megaphone',
					),
					'wsp-abandoned-carts'        => array(
						'label' => __( 'Abandoned Carts', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-backup',
					),
					'wsp-loyalty-points'         => array(
						'label' => __( 'Loyalty & Points', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-awards',
					),
					'wsp-loyalty-points-awarded' => array(
						'label' => __( 'Points Holders', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-star-filled',
					),
					'wsp-second-purchase'        => array(
						'label' => __( 'Second Purchase', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-email-alt',
					),
					'wsp-price-alerts'           => array(
						'label' => __( 'Price Alerts & Wishlist', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-bell',
					),
					'wsp-contacts-messaging'     => array(
						'label' => __( 'Contacts & Messaging', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-megaphone',
					),
					'wsp-gift-wrapping'          => array(
						'label' => __( 'Gift Wrapping & Cards', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-heart',
					),
					'wsp-reviews-media'          => array(
						'label' => __( 'Reviews & Media', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-format-chat',
					),
				),
			),
			'growth'     => array(
				'label' => __( 'Growth Automation', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-randomize',
				'items' => array(
					'wsp-flow-builder'     => array(
						'label' => __( 'Visual Flow Builder', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-networking',
					),
					'wsp-upsell-oneclick'  => array(
						'label' => __( '1-Click Post-Purchase Upsell', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-plus-alt',
					),
					'wsp-dynamic-pricing'  => array(
						'label' => __( 'Dynamic Pricing & Gifts', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-tag',
					),
					'wsp-ab-testing'       => array(
						'label' => __( 'A/B Testing & Auto Winner', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-chart-line',
					),
					'wsp-webhook-hub'      => array(
						'label' => __( 'Webhook Hub & Telegram Bot', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-share',
					),
				),
			),
			'experience' => array(
				'label' => __( 'Store Experience', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-art',
				'items' => array(
					'wsp-header-builder'   => array(
						'label' => __( 'Smart Header & Mega Menu', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-align-full-width',
					),
					'wsp-stories'          => array(
						'label' => __( 'Shoppable Stories & Lookbook', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-images-alt2',
					),
					'wsp-spin-win'         => array(
						'label' => __( 'Spin & Win / Scratch Cards', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-star-filled',
					),
					'wsp-social-proof'     => array(
						'label' => __( 'Live Social Proof', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-visibility',
					),
					'wsp-promo-bar'        => array(
						'label' => __( 'Smart Promo Bar', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-megaphone',
					),
					'wsp-display-rules'      => array(
						'label' => __( 'Display Rules', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-visibility',
					),
				),
			),
			'customers'  => array(
				'label' => __( 'Customers & Orders', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-businessperson',
				'items' => array(
					'wsp-store-credit'       => array(
						'label' => __( 'Store Credit Wallet', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-money-alt',
					),
					'wsp-preorder-eta'       => array(
						'label' => __( 'Pre-Order & ETA', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-clock',
					),
					'wsp-wholesale'          => array(
						'label' => __( 'Wholesale Portal', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-building',
					),
				),
			),
			'insights'   => array(
				'label' => __( 'Performance & SEO', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-performance',
				'items' => array(
					'wsp-funnel-analytics' => array(
						'label' => __( 'Funnel Analytics', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-filter',
					),
					'wsp-asset-optimizer'  => array(
						'label' => __( 'Asset Optimizer', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-performance',
					),
					'wsp-seo-feeds'        => array(
						'label' => __( 'SEO & Merchant Feeds', 'wsp-elementor-product' ),
						'icon'  => 'dashicons-google',
					),
				),
			),
			'system'     => array(
				'label' => $can_diag ? __( 'Docs & Diagnostics', 'wsp-elementor-product' ) : __( 'Guides & Help', 'wsp-elementor-product' ),
				'icon'  => 'dashicons-book-alt',
				'items' => $system_items,
			),
		);
	}

	/**
	 * Sort and cleanly categorize WordPress sidebar submenu entries under Veltron Commerce.
	 */
	public static function organize_admin_submenu(): void {
		global $submenu;
		if ( empty( $submenu[ self::MENU_SLUG ] ) || ! is_array( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}
		$ordered_slugs = array();
		foreach ( self::get_nav_categories() as $cat ) {
			foreach ( array_keys( $cat['items'] ) as $slug ) {
				$ordered_slugs[] = $slug;
			}
		}

		$by_slug = array();
		$extras  = array();
		foreach ( $submenu[ self::MENU_SLUG ] as $row ) {
			$slug = (string) ( $row[2] ?? '' );
			if ( in_array( $slug, $ordered_slugs, true ) && ! isset( $by_slug[ $slug ] ) ) {
				$by_slug[ $slug ] = $row;
			} elseif ( ! isset( $by_slug[ $slug ] ) ) {
				$extras[] = $row;
			}
		}

		$sorted = array();
		foreach ( $ordered_slugs as $slug ) {
			if ( isset( $by_slug[ $slug ] ) ) {
				$sorted[] = $by_slug[ $slug ];
			}
		}
		foreach ( $extras as $ex ) {
			$sorted[] = $ex;
		}
		$submenu[ self::MENU_SLUG ] = $sorted; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Clear cached pending admin action counts whenever orders, reviews, points, price drops or contacts change.
	 */
	public static function invalidate_action_counts_cache(): void {
		delete_transient( 'wsp_admin_action_counts_v1' );
	}

	/**
	 * Resolve direct URL to WooCommerce Orders screen (HPOS & legacy compatible).
	 */
	public static function get_orders_review_url( string $status = '' ): string {
		$is_hpos = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' )
			&& method_exists( '\Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled' )
			&& \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();

		if ( $is_hpos ) {
			return '' !== $status
				? 'admin.php?page=wc-orders&status=' . rawurlencode( $status )
				: 'admin.php?page=wc-orders';
		}
		return '' !== $status
			? 'edit.php?post_type=shop_order&post_status=' . rawurlencode( $status )
			: 'edit.php?post_type=shop_order';
	}

	/**
	 * Compute live pending action counts across all plugin modules & WooCommerce store queues.
	 *
	 * @return array<string, int>
	 */
	public static function get_pending_action_counts( bool $force = false ): array {
		if ( ! $force ) {
			$cached = get_transient( 'wsp_admin_action_counts_v1' );
			if ( is_array( $cached ) && isset( $cached['total'] ) ) {
				return $cached;
			}
		}

		$orders_proc    = 0;
		$orders_hold    = 0;
		$wp_mod_total   = 0;
		$prod_rev_pend  = 0;
		$points_cnt     = 0;
		$drops_cnt      = 0;
		$price_req_cnt  = 0;
		$contacts_cnt   = 0;
		$second_cnt     = 0;

		try {
			if ( function_exists( 'wc_orders_count' ) ) {
				$orders_proc = max( 0, (int) wc_orders_count( 'processing' ) );
				$orders_hold = max( 0, (int) wc_orders_count( 'on-hold' ) );
			}
			$wp_cmt_obj    = function_exists( 'wp_count_comments' ) ? wp_count_comments() : null;
			$wp_mod_total  = ( is_object( $wp_cmt_obj ) && isset( $wp_cmt_obj->moderated ) ) ? max( 0, (int) $wp_cmt_obj->moderated ) : 0;
			$prod_rev_pend = ( class_exists( __NAMESPACE__ . '\\Admin_Reviews_Dashboard' ) && method_exists( __NAMESPACE__ . '\\Admin_Reviews_Dashboard', 'get_pending_product_review_count' ) )
				? Admin_Reviews_Dashboard::get_pending_product_review_count()
				: 0;
			$points_cnt    = ( class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Points', 'get_unseen_awarded_count' ) )
				? Loyalty_Points::get_unseen_awarded_count()
				: 0;
			$drops_cnt     = ( class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && method_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist', 'get_pending_dropped_count' ) )
				? Price_Drop_Wishlist::get_pending_dropped_count()
				: 0;
			$price_req_cnt = ( class_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist' ) && method_exists( __NAMESPACE__ . '\\Price_Drop_Wishlist', 'get_unseen_alert_requests_count' ) )
				? Price_Drop_Wishlist::get_unseen_alert_requests_count()
				: 0;
			$contacts_cnt  = ( class_exists( __NAMESPACE__ . '\\Contacts_Messaging' ) && method_exists( __NAMESPACE__ . '\\Contacts_Messaging', 'get_unread_count' ) )
				? Contacts_Messaging::get_unread_count()
				: 0;
			$second_cnt    = ( class_exists( __NAMESPACE__ . '\\Second_Purchase_Engine' ) && method_exists( __NAMESPACE__ . '\\Second_Purchase_Engine', 'get_recent_pending_count' ) )
				? Second_Purchase_Engine::get_recent_pending_count()
				: 0;
		} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			// Never interrupt wp-admin menu rendering on transient DB/WC hiccups.
		}

		$orders_cnt     = $orders_proc + $orders_hold;
		$reviews_cnt    = max( $wp_mod_total, $prod_rev_pend );
		$other_comments = max( 0, $wp_mod_total - $prod_rev_pend );
		$total          = $orders_cnt + $reviews_cnt + $points_cnt + $drops_cnt + $price_req_cnt + $contacts_cnt + $second_cnt;

		$counts = array(
			'orders'          => $orders_cnt,
			'orders_proc'     => $orders_proc,
			'orders_hold'     => $orders_hold,
			'reviews'         => $reviews_cnt,
			'product_reviews' => $prod_rev_pend,
			'other_comments'  => $other_comments,
			'loyalty_points'  => $points_cnt,
			'price_drops'     => $drops_cnt,
			'price_requests'  => $price_req_cnt,
			'contacts'        => $contacts_cnt,
			'second_purchase' => $second_cnt,
			'total'           => $total,
		);

		set_transient( 'wsp_admin_action_counts_v1', $counts, 30 );
		return $counts;
	}

	/**
	 * Map Hub submenu page slugs to their live pending badge counts.
	 *
	 * @return array<string, int>
	 */
	public static function get_slug_badge_map( array $counts = array() ): array {
		if ( empty( $counts ) ) {
			$counts = self::get_pending_action_counts();
		}
		return array(
			'wsp-reviews-media'          => (int) ( $counts['reviews'] ?? 0 ),
			'wsp-loyalty-points-awarded' => (int) ( $counts['loyalty_points'] ?? 0 ),
			'wsp-price-alerts'           => (int) ( $counts['price_drops'] ?? 0 ) + (int) ( $counts['price_requests'] ?? 0 ),
			'wsp-contacts-messaging'     => (int) ( $counts['contacts'] ?? 0 ),
			'wsp-second-purchase'        => (int) ( $counts['second_purchase'] ?? 0 ),
		);
	}

	/**
	 * Inject unified red notification badge onto the top-level Veltron Commerce sidebar menu
	 * and per-section red badges into hover submenus linking directly to each target section.
	 */
	public static function inject_admin_menu_badges(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $menu, $submenu;
		$counts = self::get_pending_action_counts();
		$total  = (int) ( $counts['total'] ?? 0 );

		// 1. Total pending counter badge right next to "Veltron Commerce" in the WP admin sidebar.
		if ( $total > 0 && is_array( $menu ) ) {
			$disp_total = $total > 99 ? '99+' : number_format_i18n( $total );
			foreach ( $menu as $idx => $m_item ) {
				if ( isset( $m_item[2] ) && self::MENU_SLUG === (string) $m_item[2] ) {
					if ( false === strpos( (string) $m_item[0], 'wsp-menu-total-badge' ) ) {
						$badge_html = sprintf(
							'<span class="wsp-menu-badge-red wsp-menu-total-badge" title="%s">%s</span>',
							esc_attr__( 'Items requiring your attention', 'wsp-elementor-product' ),
							esc_html( $disp_total )
						);
						if ( false !== strpos( (string) $m_item[0], '</span></span>' ) ) {
							$menu[ $idx ][0] = str_replace( '</span></span>', '</span>' . $badge_html . '</span>', (string) $m_item[0] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						} else {
							$menu[ $idx ][0] .= ' ' . $badge_html; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						}
					}
					break;
				}
			}
		}

		// 2. Per-section red notification badges in the hover submenu.
		if ( empty( $submenu[ self::MENU_SLUG ] ) || ! is_array( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}

		$cap       = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		$slug_map  = self::get_slug_badge_map( $counts );
		$orders_n  = (int) ( $counts['orders'] ?? 0 );
		$other_cmt = (int) ( $counts['other_comments'] ?? 0 );

		// Inject direct "Orders to Review" submenu entry at the top when active processing/on-hold orders exist.
		if ( $orders_n > 0 ) {
			$ord_status = ( (int) ( $counts['orders_proc'] ?? 0 ) > 0 ) ? 'wc-processing' : 'wc-on-hold';
			$ord_url    = self::get_orders_review_url( $ord_status );
			$ord_label  = __( 'Orders to Review', 'wsp-elementor-product' ) . sprintf(
				' <span class="wsp-menu-badge-red">%s</span>',
				esc_html( $orders_n > 99 ? '99+' : number_format_i18n( $orders_n ) )
			);
			$ord_row = array( $ord_label, $cap, $ord_url, __( 'Orders to Review', 'wsp-elementor-product' ) );
			array_splice( $submenu[ self::MENU_SLUG ], 1, 0, array( $ord_row ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		// Inject direct "WP Comments" shortcut if non-product comments await moderation.
		if ( $other_cmt > 0 ) {
			$cmt_label = __( 'Site Comments', 'wsp-elementor-product' ) . sprintf(
				' <span class="wsp-menu-badge-red">%s</span>',
				esc_html( $other_cmt > 99 ? '99+' : number_format_i18n( $other_cmt ) )
			);
			$cmt_row = array( $cmt_label, 'moderate_comments', 'edit-comments.php?comment_status=moderated', __( 'Site Comments', 'wsp-elementor-product' ) );
			$pos     = $orders_n > 0 ? 2 : 1;
			array_splice( $submenu[ self::MENU_SLUG ], $pos, 0, array( $cmt_row ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		}

		foreach ( $submenu[ self::MENU_SLUG ] as $s_idx => $s_row ) {
			$slug = (string) ( $s_row[2] ?? '' );
			if ( isset( $slug_map[ $slug ] ) && $slug_map[ $slug ] > 0 ) {
				$cnt = (int) $slug_map[ $slug ];
				if ( false === strpos( (string) $s_row[0], 'wsp-menu-badge-red' ) ) {
					$submenu[ self::MENU_SLUG ][ $s_idx ][0] .= sprintf( // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
						' <span class="wsp-menu-badge-red">%s</span>',
						esc_html( $cnt > 99 ? '99+' : number_format_i18n( $cnt ) )
					);
				}
			}
		}
	}

	/**
	 * Add quick Veltron Commerce Action Counter dropdown in the top WordPress Admin Bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar object.
	 */
	public static function register_admin_bar_badges( $wp_admin_bar ): void {
		if ( ! is_admin() || ! is_object( $wp_admin_bar ) || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
			return;
		}
		$counts = self::get_pending_action_counts();
		$total  = (int) ( $counts['total'] ?? 0 );
		if ( $total <= 0 ) {
			return;
		}
		$disp = $total > 99 ? '99+' : number_format_i18n( $total );
		$wp_admin_bar->add_node(
			array(
				'id'    => 'wsp-action-alerts',
				'title' => '<span class="ab-icon dashicons dashicons-bell" style="margin-top:2px;"></span>'
					. esc_html__( 'Veltron Commerce', 'wsp-elementor-product' )
					. ' <span class="wsp-menu-badge-red" style="vertical-align:baseline;">' . esc_html( $disp ) . '</span>',
				'href'  => admin_url( 'admin.php?page=' . self::MENU_SLUG ),
			)
		);
		$nodes = array(
			array( 'orders', __( 'Orders to Review', 'wsp-elementor-product' ), admin_url( self::get_orders_review_url( (int) ( $counts['orders_proc'] ?? 0 ) > 0 ? 'wc-processing' : 'wc-on-hold' ) ) ),
			array( 'reviews', __( 'Pending Reviews / Comments', 'wsp-elementor-product' ), admin_url( 'admin.php?page=wsp-reviews-media&tab=pending' ) ),
			array( 'loyalty_points', __( 'New Awarded Points', 'wsp-elementor-product' ), admin_url( 'admin.php?page=wsp-loyalty-points-awarded' ) ),
			array( 'price_requests', __( 'New Price Alert Requests', 'wsp-elementor-product' ), admin_url( 'admin.php?page=wsp-price-alerts&tab=watchers' ) ),
			array( 'price_drops', __( 'Ready Price Drop Emails', 'wsp-elementor-product' ), admin_url( 'admin.php?page=wsp-price-alerts&tab=watchers&filter=dropped' ) ),
			array( 'contacts', __( 'Unread Messages & Leads', 'wsp-elementor-product' ), admin_url( 'admin.php?page=wsp-contacts-messaging&filter=new' ) ),
			array( 'second_purchase', __( 'Second-Purchase Queue', 'wsp-elementor-product' ), admin_url( 'admin.php?page=wsp-second-purchase' ) ),
		);
		foreach ( $nodes as $n ) {
			$c = (int) ( $counts[ $n[0] ] ?? 0 );
			if ( $c <= 0 ) {
				continue;
			}
			$wp_admin_bar->add_node(
				array(
					'id'     => 'wsp-alert-' . $n[0],
					'parent' => 'wsp-action-alerts',
					'title'  => esc_html( $n[1] ) . ' <span class="wsp-menu-badge-red">' . esc_html( number_format_i18n( $c ) ) . '</span>',
					'href'   => $n[2],
				)
			);
		}
	}

	/**
	 * Add clean visual category dividers & red notification badge styles inside WP admin sidebar.
	 */
	public static function render_sidebar_menu_css(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$groups = array(
			self::PROD_DESIGN_SLUG => __( 'Storefront Builders', 'wsp-elementor-product' ),
			'wsp-loyalty-points'   => __( 'Loyalty & Customer', 'wsp-elementor-product' ),
			'wsp-docs'             => __( 'Docs & Diagnostics', 'wsp-elementor-product' ),
		);
		?>
		<style id="wsp-sidebar-menu-groups">
			.wsp-menu-badge-red {
				display: inline-flex;
				align-items: center;
				justify-content: center;
				flex-shrink: 0;
				white-space: nowrap;
				min-width: 18px;
				height: 18px;
				padding: 0 5px;
				margin-inline-start: 6px;
				border-radius: 999px;
				background: #dc2626 !important;
				color: #ffffff !important;
				font-size: 10.5px;
				font-weight: 700;
				line-height: 18px;
				box-shadow: 0 1px 4px rgba(220, 38, 38, 0.45);
				vertical-align: middle;
			}
			#toplevel_page_wsp-dashboard .wp-submenu li a[href*="page=wsp-"],
			#toplevel_page_wsp-dashboard .wp-submenu li a[href*="wc-orders"],
			#toplevel_page_wsp-dashboard .wp-submenu li a[href*="edit-comments"] {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 6px;
				padding-top: 5px;
				padding-bottom: 5px;
			}
			#toplevel_page_wsp-dashboard .wp-menu-name {
				display: block;
			}
			#toplevel_page_wsp-dashboard .wsp-top-menu-inner {
				display: flex;
				align-items: center;
				justify-content: space-between;
				gap: 5px;
				width: 100%;
				min-width: 0;
			}
			#toplevel_page_wsp-dashboard .wsp-top-menu-text {
				flex: 1 1 auto;
				min-width: 0;
				overflow: hidden;
				text-overflow: ellipsis;
				white-space: nowrap;
				font-size: 13px;
				line-height: 1.3;
			}
			#toplevel_page_wsp-dashboard .wsp-menu-total-badge {
				margin-inline-start: 0 !important;
			}
			#toplevel_page_wsp-dashboard .wp-menu-image.svg {
				background-size: 20px 20px !important;
				background-position: center !important;
				opacity: 1 !important;
			}
			#toplevel_page_wsp-dashboard .wp-menu-image img {
				opacity: 1 !important;
				width: 20px;
				height: 20px;
				padding-top: 7px !important;
			}
			.wsp-hub-action-strip {
				display: flex;
				align-items: center;
				flex-wrap: wrap;
				gap: 8px;
				margin: 0 0 14px;
				padding: 10px 14px;
				background: #fff5f5;
				border: 1px solid #fecaca;
				border-inline-start: 4px solid #dc2626;
				border-radius: 10px;
			}
			.wsp-hub-action-strip-title {
				font-size: 12.5px;
				font-weight: 700;
				color: #991b1b;
				margin-inline-end: 4px;
			}
			.wsp-hub-action-pill {
				display: inline-flex;
				align-items: center;
				gap: 6px;
				padding: 4px 11px;
				background: #ffffff;
				border: 1px solid #fca5a5;
				border-radius: 999px;
				color: #7f1d1d !important;
				font-size: 12px;
				font-weight: 600;
				text-decoration: none !important;
				transition: all 0.15s ease;
			}
			.wsp-hub-action-pill:hover {
				background: #dc2626;
				border-color: #dc2626;
				color: #ffffff !important;
			}
			.wsp-hub-action-pill:hover .wsp-menu-badge-red {
				background: #ffffff !important;
				color: #dc2626 !important;
			}
			<?php foreach ( $groups as $slug => $label ) : ?>
			#toplevel_page_wsp-dashboard .wp-submenu li:has(> a[href$="page=<?php echo esc_attr( $slug ); ?>"]) {
				margin-top: 6px;
				padding-top: 6px;
				border-top: 1px solid rgba(255, 255, 255, 0.1);
			}
			#toplevel_page_wsp-dashboard .wp-submenu li:has(> a[href$="page=<?php echo esc_attr( $slug ); ?>"])::before {
				content: "<?php echo esc_js( $label ); ?>";
				display: block;
				padding: 2px 12px 3px;
				font-size: 10px;
				font-weight: 700;
				text-transform: uppercase;
				letter-spacing: 0.05em;
				color: rgba(240, 199, 132, 0.78);
				pointer-events: none;
			}
			<?php endforeach; ?>
		</style>
		<?php
	}

	/**
	 * Quarantine third-party plugin notices on Veltron Commerce Hub screens so foreign promos/warnings
	 * never pollute or bleed into our workspace header.
	 */
	/**
	 * Never hide security / update / vulnerability notices belonging to other plugins.
	 *
	 * Notices that look like a security, update or maintenance alert are preserved on
	 * Veltron hub screens so administrators keep seeing critical third-party warnings.
	 *
	 * @param mixed $callback admin_notices callback.
	 */
	private static function is_safe_to_hide_notice( $callback ): bool {
		$sensitive = array( 'security', 'vulnerab', 'update', 'upgrade', 'critical', 'error', 'fatal', 'malware', 'backup' );
		$target    = '';
		if ( is_array( $callback ) && ! empty( $callback[0] ) ) {
			$target = is_object( $callback[0] ) ? get_class( $callback[0] ) : (string) $callback[0];
		} elseif ( is_string( $callback ) ) {
			$target = $callback;
		}
		if ( '' === $target ) {
			return true;
		}
		$low = strtolower( $target );
		foreach ( $sensitive as $needle ) {
			if ( false !== strpos( $low, $needle ) ) {
				return false;
			}
		}
		// Notices registered by WordPress core (WP_*) and WooCommerce (WC_*) stay visible.
		if ( 0 === strpos( $target, 'WP_' ) || 0 === strpos( $target, 'WC_' ) || 0 === strpos( $target, '\WP_' ) ) {
			return false;
		}
		return true;
	}

	public static function isolate_hub_admin_notices(): void {
		if ( ! self::is_hub_admin_screen() ) {
			return;
		}
		global $wp_filter;
		$hooks = array( 'admin_notices', 'all_admin_notices', 'user_admin_notices', 'network_admin_notices' );
		foreach ( $hooks as $hook_name ) {
			if ( empty( $wp_filter[ $hook_name ] ) || ! is_object( $wp_filter[ $hook_name ] ) || empty( $wp_filter[ $hook_name ]->callbacks ) ) {
				continue;
			}
			foreach ( $wp_filter[ $hook_name ]->callbacks as $priority => $callbacks ) {
				foreach ( $callbacks as $cb_id => $cb_data ) {
					$keep = false;
					$fn   = $cb_data['function'] ?? null;
					if ( is_array( $fn ) && ! empty( $fn[0] ) ) {
						$target = is_object( $fn[0] ) ? get_class( $fn[0] ) : (string) $fn[0];
						if ( 0 === strpos( $target, 'WSP_Elementor_Product\\' ) || 0 === strpos( $target, 'AuraShop_' ) ) {
							$keep = true;
						}
					} elseif ( is_string( $fn ) && ( 0 === strpos( $fn, 'wsp_' ) || 0 === strpos( $fn, 'aurashop_' ) ) ) {
						$keep = true;
					}
					if ( ! $keep && self::is_safe_to_hide_notice( $fn ) ) {
						remove_action( $hook_name, $fn, $priority );
					}
				}
			}
		}
	}

	/**
	 * Check if current admin page belongs to any Veltron Commerce Hub screen.
	 */
	public static function is_hub_admin_screen( string $hook_suffix = '' ): bool {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$all_pages = array(
			self::MENU_SLUG,
			self::PROD_DESIGN_SLUG,
			'wsp-setup-wizard',
			'wsp-template-takeover',
			'wsp-gift-wrapping',
			'wsp-loyalty-points',
			'wsp-loyalty-points-awarded',
			'wsp-account-dashboard',
			'wsp-luxury-cart',
			'wsp-luxury-showcase',
			'wsp-smart-suite',
			'wsp-recommendations',
			'wsp-price-alerts',
			'wsp-contacts-messaging',
			'wsp-second-purchase',
			'wsp-abandoned-carts',
			'wsp-bundles-pricing',
			'wsp-checkout-bump',
			'wsp-roi-analytics',
			'wsp-reviews-media',
			'wsp-docs',
			'wsp-diagnostics',
			'wsp-ai-hub',
			'wsp-ai-concierge-settings',
			'wsp-ai-search-settings',
			'wsp-ai-copywriter',
			'wsp-ai-live-chat',
			'wsp-ai-rfm',
			// Sections B–E modules.
			'wsp-flow-builder',
			'wsp-upsell-oneclick',
			'wsp-dynamic-pricing',
			'wsp-ab-testing',
			'wsp-webhook-hub',
			'wsp-header-builder',
			'wsp-stories',
			'wsp-spin-win',
			'wsp-social-proof',
			'wsp-promo-bar',
			'wsp-store-credit',
			'wsp-preorder-eta',
			'wsp-wholesale',
			'wsp-funnel-analytics',
			'wsp-asset-optimizer',
			'wsp-seo-feeds',
			'wsp-display-rules',
		);
		if ( in_array( $page, $all_pages, true ) ) {
			return true;
		}
		return '' !== $hook_suffix && '' !== self::$screen_hook && $hook_suffix === self::$screen_hook;
	}

	/**
	 * Enqueue admin CSS/JS on Veltron Commerce Hub screens.
	 *
	 * @param string $hook_suffix Current admin hook suffix.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		if ( ! self::is_hub_admin_screen( $hook_suffix ) ) {
			// The grouped sidebar entry renders on every admin screen, not only on
			// hub pages, so its styling has to load globally or the groups show up
			// as unstyled anchors.
			wp_enqueue_style(
				'wsp-admin-menu',
				WSP_PLUGIN_URL . 'assets/css/wsp-admin-menu.css',
				array(),
				WSP_VERSION
			);
			return;
		}

		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( in_array( $page, array( 'wsp-gift-wrapping', 'wsp-recommendations' ), true ) ) {
			wp_enqueue_media();
		}

		wp_enqueue_style(
			'wsp-admin-hub',
			WSP_PLUGIN_URL . 'assets/css/wsp-admin-hub.css',
			array(),
			WSP_VERSION
		);
		wp_enqueue_script(
			'wsp-admin-hub',
			WSP_PLUGIN_URL . 'assets/js/wsp-admin-hub.js',
			array( 'jquery' ),
			WSP_VERSION,
			true
		);
		wp_localize_script(
			'wsp-admin-hub',
			'wspAdminHub',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'nonce'          => wp_create_nonce( self::NONCE_ACT ),
				'chooseImg'      => __( 'Select Box / Card Image', 'wsp-elementor-product' ),
				'useImg'         => __( 'Use This Image', 'wsp-elementor-product' ),
				'changeImg'      => __( 'Change Image', 'wsp-elementor-product' ),
				'noImg'          => __( 'Default SVG', 'wsp-elementor-product' ),
				'savedNotice'    => __( 'Settings saved.', 'wsp-elementor-product' ),
				'confirmDel'     => __( 'Delete this item? This action cannot be undone.', 'wsp-elementor-product' ),
				'errorGeneric'   => __( 'Could not save changes. Please try again.', 'wsp-elementor-product' ),
				'batchPreparing' => __( 'Preparing product queue...', 'wsp-elementor-product' ),
				'batchDone'      => __( 'Batch operation completed successfully.', 'wsp-elementor-product' ),
				'batchFailed'    => __( 'Batch step failed. Check diagnostics or retry.', 'wsp-elementor-product' ),
				'copied'         => __( 'Copied!', 'wsp-elementor-product' ),
			)
		);
	}

	/**
	 * Handle standard form save from the Dashboard & Widgets page.
	 */
	public static function handle_form_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ACT );

		$feature_keys = array_keys( self::get_feature_catalog() );
		$widget_keys  = array_keys( self::get_widget_catalog() );

		$posted_features = isset( $_POST['wsp_features'] ) && is_array( $_POST['wsp_features'] ) ? wp_unslash( $_POST['wsp_features'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$posted_widgets  = isset( $_POST['wsp_widgets'] ) && is_array( $_POST['wsp_widgets'] ) ? wp_unslash( $_POST['wsp_widgets'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized

		$features = array();
		foreach ( $feature_keys as $fk ) {
			$features[ $fk ] = ! empty( $posted_features[ $fk ] );
		}

		$disabled_widgets = array();
		foreach ( $widget_keys as $wk ) {
			if ( empty( $posted_widgets[ $wk ] ) ) {
				$disabled_widgets[] = $wk;
			}
		}

		self::save_settings(
			array(
				'features'         => $features,
				'disabled_widgets' => $disabled_widgets,
			)
		);

		// Save Global Single Product & Storefront Defaults only when present in POST payload.
		if ( isset( $_POST['wsp_gp'] ) && is_array( $_POST['wsp_gp'] ) ) {
			self::save_global_product_defaults_from_post( wp_unslash( $_POST['wsp_gp'] ) ); // phpcs:ignore WordPress.Security.InputNotSanitized
		}

		if ( isset( $_POST['wsp_store_brand_name'] ) ) {
			$brand = sanitize_text_field( (string) wp_unslash( $_POST['wsp_store_brand_name'] ) );
			update_option( 'wsp_store_brand_name', $brand, false );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => self::MENU_SLUG,
					'wsp_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle form save from the dedicated Product Page Design screen.
	 */
	public static function handle_product_design_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to change these settings.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_PROD_DESIGN );

		$gp_post = isset( $_POST['wsp_gp'] ) && is_array( $_POST['wsp_gp'] ) ? wp_unslash( $_POST['wsp_gp'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		self::save_global_product_defaults_from_post( $gp_post );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => self::PROD_DESIGN_SLUG,
					'tab'       => 'design',
					'wsp_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Sanitize & persist Global Single Product Defaults from POST payload.
	 *
	 * @param array<string, mixed> $gp_post Raw submitted fields.
	 */
	public static function save_global_product_defaults_from_post( array $gp_post ): void {
		$cur_gp     = self::get_global_product_defaults();
		$preset_raw = sanitize_key( (string) ( $gp_post['design_preset'] ?? $cur_gp['design_preset'] ?? 'classic' ) );
		if ( ! in_array( $preset_raw, array( 'classic', 'bento', 'editorial', 'obsidian_luxe', 'nordic_glass', 'grocery_fresh', 'bistro_warm', 'perfume_atelier' ), true ) ) {
			$preset_raw = 'classic';
		}
		$auto_sync        = ! isset( $gp_post['auto_sync_palette'] ) || ! empty( $gp_post['auto_sync_palette'] );
		$sp_style_id      = sanitize_key( (string) ( $gp_post['sp_page_style'] ?? '' ) );
		$in_accent        = sanitize_hex_color( (string) ( $gp_post['accent_color'] ?? '' ) ) ?: '';
		$in_accent_hover  = sanitize_hex_color( (string) ( $gp_post['accent_hover_color'] ?? '' ) ) ?: '';
		$in_surface       = sanitize_hex_color( (string) ( $gp_post['surface_color'] ?? '' ) ) ?: '';
		$in_text          = sanitize_hex_color( (string) ( $gp_post['text_color'] ?? '' ) ) ?: '';
		$in_radius        = max( 0, min( 32, absint( $gp_post['border_radius'] ?? $cur_gp['border_radius'] ?? 16 ) ) );
		$colors_unchanged = (
			$in_accent === (string) ( $cur_gp['accent_color'] ?? '' )
			&& $in_accent_hover === (string) ( $cur_gp['accent_hover_color'] ?? '' )
			&& $in_surface === (string) ( $cur_gp['surface_color'] ?? '' )
			&& $in_text === (string) ( $cur_gp['text_color'] ?? '' )
		);

		$pal = array();
		if ( '' !== $sp_style_id && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$sp_def = Industry_Presets::get_surface_page_style( 'single_product', $sp_style_id );
			if ( ! empty( $sp_def['single_preset'] ) ) {
				$preset_raw = (string) $sp_def['single_preset'];
			}
			if ( $auto_sync && ! empty( $sp_def['palette'] ) ) {
				$pal = Industry_Presets::derive_palette_tokens( (array) $sp_def['palette'] );
			}
		} elseif ( $auto_sync && $preset_raw !== (string) ( $cur_gp['design_preset'] ?? 'classic' ) && $colors_unchanged && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$pal = Industry_Presets::resolve_palette_for_preset( 'single_product', $preset_raw );
		}

		if ( ! empty( $pal ) ) {
			$in_accent       = (string) ( $pal['accent'] ?? $in_accent );
			$in_accent_hover = (string) ( $pal['accent_hover'] ?? $in_accent_hover );
			$in_surface      = (string) ( $pal['surface'] ?? $in_surface );
			$in_text         = (string) ( $pal['text'] ?? $in_text );
			if ( isset( $pal['radius'] ) ) {
				$in_radius = max( 0, min( 32, (int) $pal['radius'] ) );
			}
		}

		$pick = static function ( string $key, array $allowed, string $fallback ) use ( $gp_post, $cur_gp ): string {
			$val = sanitize_key( (string) ( $gp_post[ $key ] ?? $cur_gp[ $key ] ?? $fallback ) );
			return in_array( $val, $allowed, true ) ? $val : $fallback;
		};

		$new_gp = array(
			'enforce_global'              => ! empty( $gp_post['enforce_global'] ) ? 'yes' : 'no',
			'design_preset'               => $preset_raw,
			'gallery_position'            => $pick( 'gallery_position', array( 'inherit', 'start', 'end' ), 'inherit' ),
			'thumbs_position'             => $pick( 'thumbs_position', array( 'inherit', 'bottom', 'start', 'end', 'none' ), 'inherit' ),
			'gallery_aspect_ratio'        => $pick( 'gallery_aspect_ratio', array( 'inherit', 'auto', '1-1', '4-5', '3-4', '4-3' ), 'inherit' ),
			'swatch_layout'               => $pick( 'swatch_layout', array( 'inherit', 'stacked', 'compact_grid' ), 'inherit' ),
			'accent_color'                => $in_accent,
			'accent_hover_color'          => $in_accent_hover,
			'surface_color'               => $in_surface,
			'text_color'                  => $in_text,
			'border_radius'               => $in_radius,
			'free_shipping_threshold'     => max( 0, (float) ( $gp_post['free_shipping_threshold'] ?? 0 ) ),
			'blend_white_bg'              => ! empty( $gp_post['blend_white_bg'] ) ? 'yes' : 'no',
			'sticky_gallery'              => ! empty( $gp_post['sticky_gallery'] ) ? 'yes' : 'no',
			'show_breadcrumbs'            => ! empty( $gp_post['show_breadcrumbs'] ) ? 'yes' : 'no',
			'show_prev_next'              => ! empty( $gp_post['show_prev_next'] ) ? 'yes' : 'no',
			'show_brand'                  => ! empty( $gp_post['show_brand'] ) ? 'yes' : 'no',
			'show_rating'                 => ! empty( $gp_post['show_rating'] ) ? 'yes' : 'no',
			'show_stock_badge'            => ! empty( $gp_post['show_stock_badge'] ) ? 'yes' : 'no',
			'show_short_desc'             => ! empty( $gp_post['show_short_desc'] ) ? 'yes' : 'no',
			'show_highlights'             => ! empty( $gp_post['show_highlights'] ) ? 'yes' : 'no',
			'show_meta'                   => ! empty( $gp_post['show_meta'] ) ? 'yes' : 'no',
			'show_shipping_bar'           => ! empty( $gp_post['show_shipping_bar'] ) ? 'yes' : 'no',
			'show_coupon_promo'           => ! empty( $gp_post['show_coupon_promo'] ) ? 'yes' : 'no',
			'show_info_notice'            => ! empty( $gp_post['show_info_notice'] ) ? 'yes' : 'no',
			'show_loyalty_earn_badge'     => ! empty( $gp_post['show_loyalty_earn_badge'] ) ? 'yes' : 'no',
			'show_gift_wrap'              => ! empty( $gp_post['show_gift_wrap'] ) ? 'yes' : 'no',
			'show_buy_now'                => ! empty( $gp_post['show_buy_now'] ) ? 'yes' : 'no',
			'show_sticky_atc'             => ! empty( $gp_post['show_sticky_atc'] ) ? 'yes' : 'no',
			'enable_zoom'                 => ! empty( $gp_post['enable_zoom'] ) ? 'yes' : 'no',
			'enable_lightbox'             => ! empty( $gp_post['enable_lightbox'] ) ? 'yes' : 'no',
			'show_trust_badges'           => ! empty( $gp_post['show_trust_badges'] ) ? 'yes' : 'no',
			'show_wishlist'               => ! empty( $gp_post['show_wishlist'] ) ? 'yes' : 'no',
			'show_share'                  => ! empty( $gp_post['show_share'] ) ? 'yes' : 'no',
			'show_size_guide'             => ! empty( $gp_post['show_size_guide'] ) ? 'yes' : 'no',
			'show_video_button'           => ! empty( $gp_post['show_video_button'] ) ? 'yes' : 'no',
			'show_customer_media_gallery' => ! empty( $gp_post['show_customer_media_gallery'] ) ? 'yes' : 'no',
			'show_tabs'                   => ! empty( $gp_post['show_tabs'] ) ? 'yes' : 'no',
			'show_related'                => ! empty( $gp_post['show_related'] ) ? 'yes' : 'no',
			'show_upsells'                => ! empty( $gp_post['show_upsells'] ) ? 'yes' : 'no',
			'related_limit'               => max( 2, min( 12, absint( $gp_post['related_limit'] ?? 4 ) ) ),
			'hide_geolocation_notices'    => ! empty( $gp_post['hide_geolocation_notices'] ) ? 'yes' : 'no',
			'enable_ajax_atc'             => ! empty( $gp_post['enable_ajax_atc'] ) ? 'yes' : 'no',
			'open_side_cart_on_atc'       => ! empty( $gp_post['open_side_cart_on_atc'] ) ? 'yes' : 'no',
		);
		self::save_global_product_defaults( $new_gp );

		if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$sync_key = '' !== $sp_style_id ? $sp_style_id : $preset_raw;
			Industry_Presets::apply_surface_palette_sync(
				'single_product',
				$sync_key,
				false,
				array_filter(
					array(
						'accent'        => $in_accent,
						'accent_hover'  => $in_accent_hover,
						'surface'       => $in_surface,
						'card_bg'       => $in_surface,
						'text'          => $in_text,
						'border_radius' => $in_radius,
					),
					static function ( $v ) {
						return null !== $v && '' !== $v;
					}
				)
			);
		}
	}

	/**
	 * Handle single AJAX toggle for instant widget/feature activation.
	 */
	public static function handle_ajax_toggle(): void {
		check_ajax_referer( self::NONCE_ACT, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}

		$kind    = isset( $_POST['kind'] ) ? sanitize_key( wp_unslash( $_POST['kind'] ) ) : '';
		$key     = isset( $_POST['key'] ) ? sanitize_key( wp_unslash( $_POST['key'] ) ) : '';
		$enabled = ! empty( $_POST['enabled'] ) && '0' !== (string) $_POST['enabled'] && 'false' !== (string) $_POST['enabled'];

		$settings = self::get_settings();

		if ( 'feature' === $kind && array_key_exists( $key, self::get_feature_catalog() ) ) {
			$settings['features'][ $key ] = $enabled;
		} elseif ( 'widget' === $kind && array_key_exists( $key, self::get_widget_catalog() ) ) {
			$disabled = array_values( array_diff( (array) $settings['disabled_widgets'], array( $key ) ) );
			if ( ! $enabled ) {
				$disabled[] = $key;
			}
			$settings['disabled_widgets'] = array_values( array_unique( $disabled ) );
		} elseif ( 'bulk_modular' === $kind || 'bulk_group' === $kind ) {
			$target_group = ( 'bulk_group' === $kind && '' !== $key ) ? $key : 'modular';
			$catalog      = self::get_widget_catalog();
			$disabled     = (array) $settings['disabled_widgets'];
			foreach ( $catalog as $slug => $meta ) {
				if ( $target_group !== $meta['group'] ) {
					continue;
				}
				if ( $enabled ) {
					$disabled = array_diff( $disabled, array( $slug ) );
				} else {
					$disabled[] = $slug;
				}
			}
			$settings['disabled_widgets'] = array_values( array_unique( $disabled ) );
		} else {
			wp_send_json_error( array( 'message' => __( 'Invalid toggle target.', 'wsp-elementor-product' ) ), 400 );
		}

		self::save_settings( $settings );
		wp_send_json_success(
			array(
				'settings' => self::get_settings(),
				'message'  => __( 'Saved!', 'wsp-elementor-product' ),
			)
		);
	}

	/**
	 * Collapse the Veltron sidebar to one entry per category.
	 *
	 * Every module calls add_submenu_page(), which is correct for routing but
	 * produces a 48-item sidebar that runs off the screen. The hub header
	 * already lists every screen, grouped and labelled, so the sidebar only
	 * needs to act as an entry point.
	 *
	 * The essentials are kept:
	 *  - the dashboard itself (always first),
	 *  - the screen the user is currently looking at, so its own sidebar entry
	 *    stays highlighted and the breadcrumb does not collapse,
	 *  - anything the current user cannot reach is left to core to hide.
	 *
	 * @return void
	 */
	public static function compact_admin_menu(): void {
		global $submenu;
		if ( empty( $submenu[ self::MENU_SLUG ] ) || ! is_array( $submenu[ self::MENU_SLUG ] ) ) {
			return;
		}

		// Opt-out: some shops run the full list on purpose.
		if ( 'yes' === (string) get_option( 'wsp_full_admin_menu', 'no' ) ) {
			return;
		}

		$current = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// Build slug -> parent-category index from the same taxonomy the hub
		// header uses, so the menu and the on-screen navigation cannot disagree.
		$cat_of = array();
		$cats   = self::get_nav_categories();
		foreach ( $cats as $cat_key => $cat ) {
			foreach ( (array) ( $cat['items'] ?? array() ) as $slug => $item ) {
				$cat_of[ (string) $slug ] = (string) $cat_key;
			}
		}

		// Only group what WordPress actually registered. The nav taxonomy also
		// lists tabs and aliases (ai-concierge-settings, smart-suite, …) that are
		// not pages; grouping by those would create headings with no children and
		// links that 404.
		$groups = array();
		$orphan = array();
		foreach ( (array) $submenu[ self::MENU_SLUG ] as $item ) {
			$slug = isset( $item[2] ) ? (string) $item[2] : '';
			if ( '' === $slug ) {
				continue;
			}
			$key = $cat_of[ $slug ] ?? '';
			if ( '' === $key ) {
				$orphan[] = $item;
				continue;
			}
			$groups[ $key ][] = $item;
		}

		// Drop headings whose category ended up with nothing in it.
		$groups = array_filter( $groups );

		// Keep the dashboard entry at the top, ungrouped, exactly as WordPress
		// itself renders the parent as its own first child.
		$out   = array();
		$first = array();
		foreach ( $groups as $key => $items ) {
			if ( self::MENU_SLUG === (string) ( $items[0][2] ?? '' ) ) {
				$first = $items;
				unset( $groups[ $key ] );
				break;
			}
		}

		foreach ( $first as $item ) {
			$out[] = $item;
		}

		// A group heading reuses its first child's slug and URL. A made-up slug
		// would be a WordPress admin route that does not exist — clicking it
		// would land on "Sorry, you are not allowed to access this page." Reusing
		// a real slug means the heading is a working link to the first screen in
		// the group, and it is visually marked as a heading by CSS.
		foreach ( $groups as $key => $items ) {
			if ( ! isset( $cats[ $key ] ) ) {
				foreach ( $items as $item ) {
					$out[] = $item;
				}
				continue;
			}
			$label  = (string) ( $cats[ $key ]['label'] ?? $key );
			$anchor = (array) reset( $items );
			$out[]  = array(
				$label,
				(string) ( $anchor[1] ?? 'read' ),
				(string) ( $anchor[2] ?? '' ),
				'wsp-menu-group',
			);
			foreach ( $items as $item ) {
				$item[4] = trim( (string) ( $item[4] ?? '' ) . ' wsp-menu-child' );
				$out[]   = $item;
			}
		}

		foreach ( $orphan as $item ) {
			$out[] = $item;
		}

		if ( empty( $out ) ) {
			return;
		}

		// Any screen reached from a bookmark keeps a visible entry.
		if ( '' !== $current ) {
			$found = false;
			foreach ( $out as $item ) {
				if ( (string) ( $item[2] ?? '' ) === $current ) {
					$found = true;
					break;
				}
			}
			if ( ! $found ) {
				foreach ( (array) $submenu[ self::MENU_SLUG ] as $item ) {
					if ( (string) ( $item[2] ?? '' ) === $current ) {
						$out[] = $item;
						break;
					}
				}
			}
		}

		$submenu[ self::MENU_SLUG ] = $out; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * Render clean 2-tier categorized navigation across all Veltron Commerce hub screens,
	 * plus clean `.wp-header-end` notice anchor & `.wsp-hub-alerts-slot` strictly OUTSIDE the Hero Header.
	 *
	 * @param string $active_slug Active admin page slug.
	 */
	public static function render_hub_header( string $active_slug ): void {
		$nav_aliases = array(
			'wsp-bundles-pricing' => self::PROD_DESIGN_SLUG,
			'wsp-luxury-showcase' => 'wsp-smart-suite',
		);
		$nav_slug    = $nav_aliases[ $active_slug ] ?? $active_slug;
		$categories  = self::get_nav_categories();
		$active_cat  = 'overview';
		foreach ( $categories as $cat_key => $cat_meta ) {
			if ( isset( $cat_meta['items'][ $nav_slug ] ) ) {
				$active_cat = $cat_key;
				break;
			}
		}
		$sub_items = $categories[ $active_cat ]['items'] ?? array();

		$hub_langs   = self::get_available_dashboard_languages();
		$saved_choice = self::get_saved_hub_lang_choice();
		$active_lang  = self::get_effective_hub_lang();
		$hub_rtl      = self::is_hub_rtl();
		$cur_page_url = admin_url( 'admin.php?page=' . rawurlencode( $active_slug ) );
		if ( ! empty( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$cur_page_url = add_query_arg( 'tab', sanitize_key( wp_unslash( $_GET['tab'] ) ), $cur_page_url ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}
		?>
		<script id="wsp-hub-dir-sync">
		(function(){
			var s = document.getElementById('wsp-hub-dir-sync');
			var w = s ? s.closest('.wsp-hub-wrap') : document.querySelector('.wsp-hub-wrap');
			if (w) {
				w.setAttribute('dir', '<?php echo $hub_rtl ? 'rtl' : 'ltr'; ?>');
				w.classList.add('<?php echo $hub_rtl ? 'is-hub-rtl' : 'is-hub-ltr'; ?>');
				w.classList.remove('<?php echo $hub_rtl ? 'is-hub-ltr' : 'is-hub-rtl'; ?>');
			}
		})();
		</script>
		<div class="wsp-hub-header">
			<div class="wsp-hub-header-top">
				<div class="wsp-hub-brand">
					<div class="wsp-hub-logo" aria-hidden="true">
						<svg width="34" height="34" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
							<defs>
								<linearGradient id="wspBrandGold" x1="4" y1="4" x2="36" y2="36" gradientUnits="userSpaceOnUse">
									<stop offset="0%" stop-color="#fff0cc"/>
									<stop offset="48%" stop-color="#e5b66c"/>
									<stop offset="100%" stop-color="#b47b33"/>
								</linearGradient>
								<linearGradient id="wspBrandGem" x1="20" y1="7" x2="20" y2="16" gradientUnits="userSpaceOnUse">
									<stop offset="0%" stop-color="#fff6dd"/>
									<stop offset="100%" stop-color="#e2ac5a"/>
								</linearGradient>
							</defs>
							<path d="M20 3L33.5 9.8V21.5C33.5 29.3 27.6 35.1 20 37C12.4 35.1 6.5 29.3 6.5 21.5V9.8L20 3Z" fill="url(#wspBrandGold)" fill-opacity="0.12" stroke="url(#wspBrandGold)" stroke-width="1.8" stroke-linejoin="round"/>
							<path d="M20 7.2L23.2 11.4L20 15.6L16.8 11.4L20 7.2Z" fill="url(#wspBrandGem)"/>
							<path d="M12.2 15.8L20 29.2L27.8 15.8" stroke="url(#wspBrandGold)" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round"/>
							<circle cx="31.5" cy="9.5" r="1.4" fill="#fff0cc"/>
						</svg>
					</div>
					<div class="wsp-hub-brand-text">
						<h1>
							<?php esc_html_e( 'Veltron Commerce', 'wsp-elementor-product' ); ?>
							<span class="wsp-hub-ver">v<?php echo esc_html( WSP_VERSION ); ?></span>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-docs' ) ); ?>" class="wsp-hub-lic-pill wsp-hub-tier-pill is-commercial is-ok">
								<?php esc_html_e( 'Full Suite', 'wsp-elementor-product' ); ?>
							</a>
						</h1>
						<p><?php esc_html_e( 'Elementor + WooCommerce commerce suite (single product builder, cart, account, filters, loyalty).', 'wsp-elementor-product' ); ?></p>
					</div>
				</div>

				<div class="wsp-hub-lang-bar" aria-label="<?php esc_attr_e( 'Dashboard Language Switcher', 'wsp-elementor-product' ); ?>">
					<span class="wsp-hub-lang-cap">
						<span class="dashicons dashicons-translation" aria-hidden="true"></span>
						<span><?php esc_html_e( 'Language:', 'wsp-elementor-product' ); ?></span>
					</span>
					<div class="wsp-hub-lang-pills">
						<?php
						$auto_short = strtoupper( self::normalize_lang_short( self::get_smart_default_locale() ) ?: 'EN' );
						$auto_url   = wp_nonce_url(
							add_query_arg(
								array(
									'action'      => self::NONCE_LANG,
									'wsp_lang'    => 'auto',
									'redirect_to' => $cur_page_url,
								),
								admin_url( 'admin-post.php' )
							),
							self::NONCE_LANG
						);
						?>
						<a href="<?php echo esc_url( $auto_url ); ?>" class="wsp-hub-lang-pill <?php echo 'auto' === $saved_choice ? 'is-active' : ''; ?>" title="<?php esc_attr_e( 'Automatically match active site or user language', 'wsp-elementor-product' ); ?>">
							<span><?php esc_html_e( 'Auto', 'wsp-elementor-product' ); ?></span>
							<small><?php echo esc_html( $auto_short ); ?></small>
						</a>
						<?php foreach ( $hub_langs as $lcode => $lmeta ) : ?>
							<?php
							$is_sel_lang = ( $saved_choice === $lcode ) || ( 'auto' === $saved_choice && $active_lang === $lcode );
							$l_url       = wp_nonce_url(
								add_query_arg(
									array(
										'action'      => self::NONCE_LANG,
										'wsp_lang'    => $lcode,
										'redirect_to' => $cur_page_url,
									),
									admin_url( 'admin-post.php' )
								),
								self::NONCE_LANG
							);
							?>
							<a href="<?php echo esc_url( $l_url ); ?>" class="wsp-hub-lang-pill <?php echo $is_sel_lang ? 'is-active' : ''; ?>" data-wsp-lang-code="<?php echo esc_attr( $lcode ); ?>">
								<span><?php echo esc_html( (string) $lmeta['label'] ); ?></span>
								<small><?php echo esc_html( strtoupper( $lcode ) ); ?></small>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
			</div>

			<nav class="wsp-hub-cat-nav" aria-label="<?php esc_attr_e( 'Veltron Commerce categories', 'wsp-elementor-product' ); ?>">
				<?php
				$action_counts = self::get_pending_action_counts();
				$slug_badges   = self::get_slug_badge_map( $action_counts );
				foreach ( $categories as $cat_key => $cat_meta ) :
					$first_slug = (string) key( $cat_meta['items'] );
					$cat_url    = admin_url( 'admin.php?page=' . $first_slug );
					$is_cat_on  = ( $active_cat === $cat_key );
					$has_multi  = count( $cat_meta['items'] ) > 1;
					$cat_badge  = 0;
					foreach ( array_keys( $cat_meta['items'] ) as $c_slug ) {
						$cat_badge += (int) ( $slug_badges[ $c_slug ] ?? 0 );
					}
					if ( 'overview' === $cat_key ) {
						$cat_badge += (int) ( $action_counts['orders'] ?? 0 );
					}
					?>
					<div class="wsp-hub-cat-group <?php echo $is_cat_on ? 'is-active' : ''; ?>">
						<a href="<?php echo esc_url( $cat_url ); ?>" class="wsp-hub-tab <?php echo $is_cat_on ? 'is-active' : ''; ?>">
							<span class="dashicons <?php echo esc_attr( $cat_meta['icon'] ); ?>"></span>
							<span><?php echo esc_html( $cat_meta['label'] ); ?></span>
							<?php if ( $cat_badge > 0 ) : ?>
								<span class="wsp-menu-badge-red"><?php echo esc_html( $cat_badge > 99 ? '99+' : number_format_i18n( $cat_badge ) ); ?></span>
							<?php endif; ?>
							<?php if ( $has_multi ) : ?>
								<span class="dashicons dashicons-arrow-down-alt2 wsp-cat-caret" aria-hidden="true"></span>
							<?php endif; ?>
						</a>
						<?php if ( $has_multi ) : ?>
							<div class="wsp-hub-dropdown">
								<?php foreach ( $cat_meta['items'] as $slug => $item ) : ?>
									<?php $sb = (int) ( $slug_badges[ $slug ] ?? 0 ); ?>
									<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="wsp-hub-dd-item <?php echo $nav_slug === $slug ? 'is-active' : ''; ?>">
										<span class="dashicons <?php echo esc_attr( $item['icon'] ); ?>"></span>
										<span><?php echo esc_html( $item['label'] ); ?></span>
										<?php if ( $sb > 0 ) : ?>
											<span class="wsp-menu-badge-red"><?php echo esc_html( $sb > 99 ? '99+' : number_format_i18n( $sb ) ); ?></span>
										<?php endif; ?>
									</a>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</nav>
		</div>

		<?php if ( count( $sub_items ) > 1 ) : ?>
			<nav class="wsp-hub-subnav" aria-label="<?php esc_attr_e( 'Category subsections', 'wsp-elementor-product' ); ?>">
				<span class="wsp-hub-subnav-cat"><?php echo esc_html( $categories[ $active_cat ]['label'] ); ?>:</span>
				<?php foreach ( $sub_items as $slug => $item ) : ?>
					<?php $sb = (int) ( $slug_badges[ $slug ] ?? 0 ); ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $slug ) ); ?>" class="wsp-hub-subpill <?php echo $nav_slug === $slug ? 'is-active' : ''; ?>">
						<span class="dashicons <?php echo esc_attr( $item['icon'] ); ?>"></span>
						<span><?php echo esc_html( $item['label'] ); ?></span>
						<?php if ( $sb > 0 ) : ?>
							<span class="wsp-menu-badge-red"><?php echo esc_html( $sb > 99 ? '99+' : number_format_i18n( $sb ) ); ?></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>

		<?php if ( (int) ( $action_counts['total'] ?? 0 ) > 0 ) : ?>
			<div class="wsp-hub-action-strip" role="region" aria-label="<?php esc_attr_e( 'Pending Actions', 'wsp-elementor-product' ); ?>">
				<span class="wsp-hub-action-strip-title">
					<?php
					printf(
						/* translators: %d: pending items total */
						esc_html__( 'Action Required (%d):', 'wsp-elementor-product' ),
						(int) $action_counts['total']
					);
					?>
				</span>
				<?php if ( (int) ( $action_counts['orders'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( self::get_orders_review_url( (int) ( $action_counts['orders_proc'] ?? 0 ) > 0 ? 'wc-processing' : 'wc-on-hold' ) ) ); ?>">
						<span><?php esc_html_e( 'Orders to Review', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['orders'] ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( (int) ( $action_counts['product_reviews'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-reviews-media&tab=pending' ) ); ?>">
						<span><?php esc_html_e( 'Product Reviews Pending', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['product_reviews'] ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( (int) ( $action_counts['other_comments'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( 'edit-comments.php?comment_status=moderated' ) ); ?>">
						<span><?php esc_html_e( 'Site Comments Pending', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['other_comments'] ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( (int) ( $action_counts['loyalty_points'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-loyalty-points-awarded' ) ); ?>">
						<span><?php esc_html_e( 'New Points Awarded', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['loyalty_points'] ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( (int) ( $action_counts['price_requests'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-price-alerts&tab=watchers' ) ); ?>">
						<span><?php esc_html_e( 'New Price Alert Requests', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['price_requests'] ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( (int) ( $action_counts['price_drops'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-price-alerts&tab=watchers&filter=dropped' ) ); ?>">
						<span><?php esc_html_e( 'Price Drops Ready', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['price_drops'] ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( (int) ( $action_counts['contacts'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-contacts-messaging&filter=new' ) ); ?>">
						<span><?php esc_html_e( 'Unread Messages', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['contacts'] ) ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( (int) ( $action_counts['second_purchase'] ?? 0 ) > 0 ) : ?>
					<a class="wsp-hub-action-pill" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-second-purchase' ) ); ?>">
						<span><?php esc_html_e( 'Second-Purchase Queue', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-menu-badge-red"><?php echo esc_html( number_format_i18n( (int) $action_counts['second_purchase'] ) ); ?></span>
					</a>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<hr class="wp-header-end" />
		<div class="wsp-hub-alerts-slot"></div>
		<?php
	}

	/**
	 * Sync current admin user's WordPress profile language & Hub switcher back to Site General Language.
	 */
	public static function handle_sync_admin_locale(): void {
		if ( ! is_user_logged_in() || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SYNC_LOCALE );

		$uid = get_current_user_id();
		if ( $uid > 0 ) {
			delete_user_meta( $uid, 'locale' );
			update_user_meta( $uid, self::USER_META_ADMIN_LANG, 'auto' );
			delete_user_meta( $uid, 'wsp_locale_notice_dismissed' );
		}

		$redirect = isset( $_REQUEST['redirect_to'] ) ? wp_unslash( (string) $_REQUEST['redirect_to'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$fallback = admin_url( 'admin.php?page=' . self::MENU_SLUG );
		$target   = $redirect ? wp_validate_redirect( esc_url_raw( $redirect ), $fallback ) : ( wp_get_referer() ?: $fallback );
		$target   = add_query_arg( 'wsp_locale_synced', '1', $target );
		wp_safe_redirect( $target );
		exit;
	}

	/**
	 * Dismiss the admin dashboard locale mismatch advisory notice.
	 */
	public static function handle_dismiss_locale_notice(): void {
		if ( ! is_user_logged_in() || ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_DISMISS_LOCALE_NOTICE );

		$diag = self::get_admin_locale_diagnostics();
		$sig  = md5( $diag['site_locale'] . '|' . $diag['effective_wp_locale'] . '|' . $diag['user_profile_locale'] );
		update_user_meta( get_current_user_id(), 'wsp_locale_notice_dismissed', $sig );
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'index.php' ) );
		exit;
	}

	/**
	 * Alert admin cleanly whenever Settings -> General locale differs from the active wp-admin / User Profile / Hub locale,
	 * and provide a one-click sync back to Settings -> General (Site Default).
	 */
	public static function render_locale_mismatch_notice(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen ? (string) $screen->id : '';
		$is_hub    = self::is_hub_admin_screen();

		if ( isset( $_GET['wsp_locale_synced'] ) && '1' === (string) $_GET['wsp_locale_synced'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			?>
			<div class="notice notice-success is-dismissible">
				<p><?php esc_html_e( 'Dashboard language preferences have been reset to match WordPress Settings -> General (Site Default).', 'wsp-elementor-product' ); ?></p>
			</div>
			<?php
			return;
		}

		$diag = self::get_admin_locale_diagnostics();
		$show_wp_alert  = $diag['has_wp_mismatch'] || $diag['has_user_profile_override'];
		$show_hub_alert = $is_hub && $diag['has_hub_override'];

		if ( ! $show_wp_alert && ! $show_hub_alert ) {
			return;
		}

		if ( ! $is_hub ) {
			if ( ! in_array( $screen_id, array( 'dashboard', 'options-general', 'profile', 'user-edit' ), true ) ) {
				return;
			}
			$sig = md5( $diag['site_locale'] . '|' . $diag['effective_wp_locale'] . '|' . $diag['user_profile_locale'] );
			if ( $sig === (string) get_user_meta( get_current_user_id(), 'wsp_locale_notice_dismissed', true ) ) {
				return;
			}
		}

		$raw_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : self::MENU_SLUG; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cur_url  = admin_url( $is_hub ? 'admin.php?page=' . rawurlencode( $raw_page ?: self::MENU_SLUG ) : ( 'options-general' === $screen_id ? 'options-general.php' : 'index.php' ) );
		$sync_url = wp_nonce_url(
			add_query_arg(
				array(
					'action'      => self::NONCE_SYNC_LOCALE,
					'redirect_to' => $cur_url,
				),
				admin_url( 'admin-post.php' )
			),
			self::NONCE_SYNC_LOCALE
		);
		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_DISMISS_LOCALE_NOTICE ), self::NONCE_DISMISS_LOCALE_NOTICE );
		?>
		<div class="notice notice-warning wsp-hub-locale-alert" style="padding:12px 16px;border-left-color:#d97706;">
			<p style="margin:0 0 6px;">
				<strong><?php esc_html_e( 'WordPress Dashboard Language Mismatch Detected:', 'wsp-elementor-product' ); ?></strong>
				<?php if ( $show_wp_alert ) : ?>
					<?php
					printf(
						/* translators: 1: WordPress Settings -> General locale, 2: active wp-admin locale */
						esc_html__( 'WordPress Settings -> General is set to %1$s, but the admin dashboard is currently rendering in %2$s.', 'wsp-elementor-product' ),
						'<code>' . esc_html( $diag['site_locale'] ) . '</code>',
						'<code>' . esc_html( $diag['effective_wp_locale'] ) . '</code>'
					);
					?>
				<?php else : ?>
					<?php
					printf(
						/* translators: 1: active Hub locale, 2: WordPress Settings -> General locale */
						esc_html__( 'Veltron Commerce Dashboard language is manually locked to %1$s while WordPress Settings -> General is %2$s.', 'wsp-elementor-product' ),
						'<code>' . esc_html( $diag['hub_effective_locale'] ) . '</code>',
						'<code>' . esc_html( $diag['site_locale'] ) . '</code>'
					);
					?>
				<?php endif; ?>
			</p>
			<p style="margin:0 0 8px;color:#475569;font-size:12.5px;">
				<?php if ( $diag['has_user_profile_override'] ) : ?>
					<span>
						<?php
						printf(
							/* translators: %s: user profile locale code */
							esc_html__( 'Cause: Your WordPress user profile (Users -> Profile -> Language) is set to %s, which overrides Settings -> General in wp-admin.', 'wsp-elementor-product' ),
							'<code>' . esc_html( $diag['user_profile_locale'] ) . '</code>'
						);
						?>
					</span>
				<?php elseif ( ! empty( $diag['external_locale_filters'] ) && $show_wp_alert ) : ?>
					<span>
						<?php
						printf(
							/* translators: %s: comma-separated filter hook callbacks */
							esc_html__( 'External locale filters active in wp-admin (not Veltron Commerce): %s', 'wsp-elementor-product' ),
							'<code>' . esc_html( implode( ', ', array_slice( $diag['external_locale_filters'], 0, 4 ) ) ) . '</code>'
						);
						?>
					</span>
				<?php else : ?>
					<span><?php esc_html_e( 'Veltron Commerce isolates its language switcher strictly inside plugin screens and never overrides core WordPress admin locales.', 'wsp-elementor-product' ); ?></span>
				<?php endif; ?>
			</p>
			<p style="margin:0;display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
				<a href="<?php echo esc_url( $sync_url ); ?>" class="button button-primary button-small">
					<?php
					printf(
						/* translators: %s: site locale code */
						esc_html__( 'Sync Dashboard to Site Language (%s)', 'wsp-elementor-product' ),
						esc_html( $diag['site_locale'] )
					);
					?>
				</a>
				<?php if ( function_exists( 'get_edit_profile_url' ) && $show_wp_alert ) : ?>
					<a href="<?php echo esc_url( get_edit_profile_url( get_current_user_id() ) ); ?>" class="button button-secondary button-small">
						<?php esc_html_e( 'Open WordPress User Profile', 'wsp-elementor-product' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( ! $is_hub ) : ?>
					<a href="<?php echo esc_url( $dismiss_url ); ?>" class="button-link">
						<?php esc_html_e( 'Dismiss Notice', 'wsp-elementor-product' ); ?>
					</a>
				<?php endif; ?>
			</p>
		</div>
		<?php
	}

	/**
	 * Dismiss optional dependency advisory notice for current user/site.
	 */
	public static function handle_dismiss_dependency_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( 'wsp_dismiss_dep_notice' );
		update_user_meta( get_current_user_id(), 'wsp_dep_notice_dismissed_v6', '1' );
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		exit;
	}

	/**
	 * Dismiss onboarding storefront setup banner.
	 */
	public static function handle_dismiss_setup_banner(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( 'wsp_dismiss_setup_banner' );
		delete_option( 'wsp_show_setup_banner' );
		wp_safe_redirect( wp_get_referer() ?: admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		exit;
	}

	/**
	 * Show helpful 1-click Storefront Setup onboarding notice on fresh activation until configured or dismissed.
	 */
	public static function render_onboarding_storefront_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( '1' !== (string) get_option( 'wsp_show_setup_banner', '' ) ) {
			return;
		}
		if ( ! class_exists( __NAMESPACE__ . '\\Template_Manager' ) || ! class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen ? (string) $screen->id : '';
		if ( ! in_array( $screen_id, array( 'plugins', 'dashboard' ), true ) ) {
			return;
		}
		$cfg        = Template_Manager::get_config();
		$any_active = false;
		foreach ( Template_Manager::surfaces() as $sf ) {
			if ( 'off' !== ( $cfg[ $sf ]['mode'] ?? 'off' ) ) {
				$any_active = true;
				break;
			}
		}
		if ( $any_active ) {
			delete_option( 'wsp_show_setup_banner' );
			return;
		}
		$build_url   = Template_Manager::quick_action_url( 'build_all_auto', '', Template_Manager::MENU_SLUG );
		$wizard_url  = admin_url( 'admin.php?page=wsp-setup-wizard' );
		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=wsp_dismiss_setup_banner' ), 'wsp_dismiss_setup_banner' );
		?>
		<div class="notice notice-info" style="padding:14px 18px;border-left-color:#ad8348;">
			<p style="margin:0 0 8px;font-size:13.5px;">
				<strong><?php esc_html_e( 'Veltron Commerce is active — Build & Take Over Your Store Pages in 1 Click', 'wsp-elementor-product' ); ?></strong>
			</p>
			<p style="margin:0 0 10px;">
				<?php esc_html_e( 'Automatically create any missing WooCommerce pages (Shop, Cart, Checkout, My Account), generate editable Elementor layouts with Veltron widgets, and cleanly override conflicting theme builders.', 'wsp-elementor-product' ); ?>
			</p>
			<p style="margin:0;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
				<a href="<?php echo esc_url( $build_url ); ?>" class="button button-primary">
					✨ <?php esc_html_e( 'Auto-Build & Activate All 5 Store Pages', 'wsp-elementor-product' ); ?>
				</a>
				<a href="<?php echo esc_url( $wizard_url ); ?>" class="button button-secondary">
					<?php esc_html_e( 'Launch Magic Setup Wizard', 'wsp-elementor-product' ); ?>
				</a>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" class="button-link">
					<?php esc_html_e( 'Dismiss', 'wsp-elementor-product' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Show smart dependency advisory admin notice when key companion plugins are inactive.
	 */
	public static function render_dependency_advisory_notice(): void {
		if ( ! current_user_can( 'manage_options' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		if ( ! class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen ? (string) $screen->id : '';
		if ( ! self::is_hub_admin_screen() && 'plugins' !== $screen_id && 'dashboard' !== $screen_id ) {
			return;
		}

		$report  = Environment_Detector::get_dependency_report();
		$missing = array();
		foreach ( $report as $item ) {
			$status = (string) ( $item['status'] ?? '' );
			$level  = (string) ( $item['level'] ?? '' );
			if ( 'error' === $status && in_array( $level, array( 'required', 'recommended' ), true ) ) {
				$missing[] = $item;
			}
		}
		if ( empty( $missing ) ) {
			return;
		}
		if ( '1' === get_user_meta( get_current_user_id(), 'wsp_dep_notice_dismissed_v6', true ) && ! self::is_hub_admin_screen() ) {
			return;
		}

		$dismiss_url = wp_nonce_url( admin_url( 'admin-post.php?action=wsp_dismiss_dep_notice' ), 'wsp_dismiss_dep_notice' );
		?>
		<div class="notice notice-info" style="position:relative;padding:12px 38px 12px 16px;border-left-color:#ad8348;">
			<p style="margin:0 0 6px;">
				<strong><?php esc_html_e( 'Veltron Commerce — Environment & Feature Dependency Advisory:', 'wsp-elementor-product' ); ?></strong>
			</p>
			<ul style="margin:0 0 8px 18px;list-style:disc;">
				<?php foreach ( $missing as $m ) : ?>
					<li>
						<strong><?php echo esc_html( (string) ( $m['name'] ?? '' ) ); ?></strong>
						(<?php echo esc_html( ucfirst( (string) ( $m['level'] ?? '' ) ) ); ?>) —
						<?php echo esc_html( (string) ( $m['advice'] ?? '' ) ); ?>
						<em><?php echo esc_html( sprintf( __( '[Affects: %s]', 'wsp-elementor-product' ), (string) ( $m['feature'] ?? '' ) ) ); ?></em>
					</li>
				<?php endforeach; ?>
			</ul>
			<p style="margin:0;">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '#wsp-env-advisor' ) ); ?>" class="button button-secondary button-small">
					<?php esc_html_e( 'View Full Readiness Report', 'wsp-elementor-product' ); ?>
				</a>
				<a href="<?php echo esc_url( $dismiss_url ); ?>" class="button-link" style="margin-inline-start:12px;">
					<?php esc_html_e( 'Dismiss Notice', 'wsp-elementor-product' ); ?>
				</a>
			</p>
		</div>
		<?php
	}

	/**
	 * Render Dashboard & Widgets page.
	 */
	public static function render_dashboard_page(): void {
		$settings       = self::get_settings();
		$features       = self::get_feature_catalog();
		$widgets        = self::get_widget_catalog();
		$disabled       = (array) $settings['disabled_widgets'];
		$enabled_count  = count( array_filter( array_keys( $widgets ), array( __CLASS__, 'is_widget_enabled' ) ) );
		$pending_review = class_exists( __NAMESPACE__ . '\\Admin_Reviews_Dashboard' )
			? (int) wp_count_comments()->moderated
			: 0;

		$gw_config = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_config() : array();
		$box_count = ! empty( $gw_config['boxes'] ) ? count( $gw_config['boxes'] ) : 0;
		$crd_count = ! empty( $gw_config['cards'] ) ? count( $gw_config['cards'] ) : 0;
		$gw_stats  = class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_gift_order_stats() : array( 'orders' => 0, 'revenue' => 0.0 );

		$lp_stats      = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ? Loyalty_Points::get_admin_summary_stats() : array( 'total_issued' => 0, 'members' => 0 );
		$awarded_stats = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ? Loyalty_Points::get_awarded_kpi_summary() : array( 'holders_count' => 0, 'active_balance' => 0, 'lang_counts' => array() );
		$as_stats      = class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ? Suites\AuraShop_Module::get_index_stats() : array( 'indexed_products' => 0, 'published_products' => 0 );
		$as_conflict   = class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) && Suites\AuraShop_Module::has_standalone_conflict();
		$sc_conflict   = class_exists( __NAMESPACE__ . '\\Luxury_Showcase' ) && Luxury_Showcase::has_snippet_conflict();
		$lc_conflict   = class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) && Luxury_Cart::has_snippet_conflict();
		?>
		<div class="wrap wsp-hub-wrap">
			<?php self::render_hub_header( self::MENU_SLUG ); ?>

			<?php if ( $as_conflict ) : ?>
				<div class="wsp-hub-notice is-error">
					<strong><?php esc_html_e( 'Standalone Legacy Filter Plugin Active:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Smart Filter & Archive Suite is now built directly into Veltron Commerce. Deactivate and delete the standalone legacy filter plugin from Plugins so Veltron Commerce takes full control.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>
			<?php if ( $lc_conflict ) : ?>
				<div class="wsp-hub-notice is-error">
					<strong><?php esc_html_e( 'Standalone Cart Snippet Active:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Deactivate your standalone legacy Cart Code Snippet so Veltron Commerce manages the cart widget and [veltron_cart] directly.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>
			<?php if ( $sc_conflict ) : ?>
				<div class="wsp-hub-notice is-error">
					<strong><?php esc_html_e( 'Standalone Product Showcase Snippet Active:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Deactivate your standalone legacy Product Showcase Code Snippet so Veltron Commerce manages the showcase widget and [veltron_showcase] directly.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['wsp_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php esc_html_e( 'Veltron Commerce configuration saved successfully.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_imported'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<?php if ( '1' === $_GET['wsp_imported'] ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
					<div class="wsp-hub-notice is-success">
						<?php esc_html_e( 'Backup settings imported and restored cleanly.', 'wsp-elementor-product' ); ?>
					</div>
				<?php else : ?>
					<div class="wsp-hub-notice is-error">
						<?php esc_html_e( 'Invalid backup JSON file. No settings were modified.', 'wsp-elementor-product' ); ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<?php
			if ( class_exists( __NAMESPACE__ . '\\Revenue_Attribution' ) ) {
				echo Revenue_Attribution::render_dashboard_roi_banner(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}

			if ( class_exists( __NAMESPACE__ . '\\Template_Manager' ) && class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) :
				$has_el_hub    = Storefront_Builder::is_elementor_active();
				$hub_surfaces  = array(
					'single_product' => __( 'Single Product', 'wsp-elementor-product' ),
					'shop_archive'   => __( 'Shop & Archives', 'wsp-elementor-product' ),
					'cart'           => __( 'Cart Page', 'wsp-elementor-product' ),
					'checkout'       => __( 'Checkout Page', 'wsp-elementor-product' ),
					'my_account'     => __( 'My Account', 'wsp-elementor-product' ),
				);
				$active_cnt = 0;
				$statuses   = array();
				foreach ( $hub_surfaces as $hs_k => $hs_lbl ) {
					$st              = Storefront_Builder::get_surface_status( $hs_k );
					$statuses[ $hs_k ] = $st;
					if ( ! empty( $st['is_active'] ) ) {
						$active_cnt++;
					}
				}
				?>
				<section class="wsp-hub-card" style="margin-bottom:20px;border:1px solid #e6ddd0;background:linear-gradient(135deg,#fffdfa 0%,#faf7f1 100%);">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Storefront Pages & Theme Takeover Control', 'wsp-elementor-product' ); ?></h2>
							<p>
								<?php
								echo esc_html(
									sprintf(
										/* translators: %d: number of active storefront surfaces out of 5 */
										__( '%d of 5 WooCommerce pages are currently managed by Veltron Commerce. Build all pages in 1 click or edit any layout visually in Elementor.', 'wsp-elementor-product' ),
										$active_cnt
									)
								);
								?>
							</p>
						</div>
						<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
							<?php if ( $has_el_hub ) : ?>
								<a href="<?php echo esc_url( Template_Manager::quick_action_url( 'build_all_auto', '', self::MENU_SLUG ) ); ?>" class="button button-primary">
									✨ <?php esc_html_e( 'Auto-Build Editable Elementor Layouts & Activate All 5 Pages', 'wsp-elementor-product' ); ?>
								</a>
							<?php endif; ?>
							<a href="<?php echo esc_url( Template_Manager::quick_action_url( 'enable_all', '', self::MENU_SLUG ) ); ?>" class="button <?php echo $has_el_hub ? 'button-secondary' : 'button-primary'; ?>">
								⚡ <?php esc_html_e( 'Activate Built-in Smart Layouts', 'wsp-elementor-product' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Template_Manager::MENU_SLUG ) ); ?>" class="button button-secondary">
								<?php esc_html_e( 'Manage Store Pages →', 'wsp-elementor-product' ); ?>
							</a>
						</div>
					</div>
					<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:10px;margin-top:14px;">
						<?php foreach ( $hub_surfaces as $hs_k => $hs_lbl ) : ?>
							<?php
							$st   = $statuses[ $hs_k ];
							$mode = (string) ( $st['mode'] ?? 'off' );
							?>
							<div style="padding:12px;border-radius:10px;background:#fff;border:1px solid <?php echo 'off' === $mode ? '#e2e8f0' : '#bbf7d0'; ?>;display:flex;flex-direction:column;gap:6px;">
								<div style="display:flex;justify-content:space-between;align-items:center;gap:6px;">
									<strong style="font-size:13px;color:#0f172a;"><?php echo esc_html( $hs_lbl ); ?></strong>
									<span style="font-size:11px;font-weight:700;padding:2px 8px;border-radius:999px;background:<?php echo 'off' === $mode ? '#f1f5f9' : '#ecfdf5'; ?>;color:<?php echo 'off' === $mode ? '#64748b' : '#065f46'; ?>;">
										<?php echo 'elementor_template' === $mode ? esc_html__( 'Elementor ✓', 'wsp-elementor-product' ) : ( 'builtin_suite' === $mode ? esc_html__( 'Built-in ✓', 'wsp-elementor-product' ) : esc_html__( 'Theme Default', 'wsp-elementor-product' ) ); ?>
									</span>
								</div>
								<div style="display:flex;gap:8px;flex-wrap:wrap;font-size:12px;">
									<?php if ( ! empty( $st['edit_elementor_url'] ) ) : ?>
										<a href="<?php echo esc_url( (string) $st['edit_elementor_url'] ); ?>" target="_blank" style="font-weight:600;color:#ad8348;text-decoration:none;">
											<?php esc_html_e( 'Edit with Elementor ↗', 'wsp-elementor-product' ); ?>
										</a>
									<?php elseif ( $has_el_hub ) : ?>
										<a href="<?php echo esc_url( Template_Manager::quick_action_url( 'build_surface_el', $hs_k, self::MENU_SLUG ) ); ?>" style="font-weight:600;color:#2563eb;text-decoration:none;">
											+ <?php esc_html_e( 'Build in Elementor', 'wsp-elementor-product' ); ?>
										</a>
									<?php endif; ?>
									<?php if ( ! empty( $st['live_url'] ) ) : ?>
										<a href="<?php echo esc_url( (string) $st['live_url'] ); ?>" target="_blank" style="color:#475569;text-decoration:none;">
											<?php esc_html_e( 'View ↗', 'wsp-elementor-product' ); ?>
										</a>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(3, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Active Elementor Widgets', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" data-wsp-active-widgets-count><?php echo esc_html( $enabled_count . ' / ' . count( $widgets ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Product, Loop, Filter, Cart & Account Builders', 'wsp-elementor-product' ); ?></span>
				</div>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-gift-wrapping' ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Gift Boxes & Orders', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( $box_count . ' / ' . $crd_count ); ?></strong>
					<span class="wsp-hub-kpi-sub">
						<?php
						printf(
							/* translators: 1: gift orders count, 2: formatted revenue */
							esc_html__( '%1$s gift orders (%2$s) →', 'wsp-elementor-product' ),
							esc_html( number_format_i18n( (int) ( $gw_stats['orders'] ?? 0 ) ) ),
							wp_kses_post( wc_price( (float) ( $gw_stats['revenue'] ?? 0 ) ) )
						);
						?>
					</span>
				</a>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-loyalty-points-awarded' ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Points Holders (Awarded)', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $awarded_stats['holders_count'] ?? 0 ) ) ); ?></strong>
					<span class="wsp-hub-kpi-sub">
						<?php
						printf(
							/* translators: %s: active points balance */
							esc_html__( '%s active pts held →', 'wsp-elementor-product' ),
							esc_html( number_format_i18n( (int) ( $awarded_stats['active_balance'] ?? 0 ) ) )
						);
						?>
					</span>
				</a>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-loyalty-points&tab=notifications' ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Customer Languages', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;line-height:1.4;">
						<?php
						$lc_parts = array();
						foreach ( (array) ( $awarded_stats['lang_counts'] ?? array() ) as $lc => $cnt ) {
							$lc_parts[] = strtoupper( (string) $lc ) . ':' . number_format_i18n( (int) $cnt );
						}
						echo esc_html( ! empty( $lc_parts ) ? implode( ' · ', $lc_parts ) : '—' );
						?>
					</strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Emails, SMS & Polylang →', 'wsp-elementor-product' ); ?></span>
				</a>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-reviews-media' ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Pending Reviews', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $pending_review ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Open Reviews & Media Hub →', 'wsp-elementor-product' ); ?></span>
				</a>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-smart-suite' ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Indexed Filter Products', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $as_stats['indexed_products'] ?? 0 ) ) . ' / ' . number_format_i18n( (int) ( $as_stats['published_products'] ?? 0 ) ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Manage Shop Filters & Product Grids →', 'wsp-elementor-product' ); ?></span>
				</a>
			</div>

			<div class="wsp-hub-quick-strip">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-setup-wizard' ) ); ?>" class="wsp-hub-quick-card is-wizard-cta">
					<span class="dashicons dashicons-superhero-alt"></span>
					<div>
						<strong><?php esc_html_e( 'Magic Store Setup Wizard', 'wsp-elementor-product' ); ?></strong>
						<span><?php esc_html_e( 'Step-by-step setup to match colors, cards & layouts to your store type', 'wsp-elementor-product' ); ?></span>
					</div>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::PROD_DESIGN_SLUG ) ); ?>" class="wsp-hub-quick-card">
					<span class="dashicons dashicons-art"></span>
					<div>
						<strong><?php esc_html_e( 'Product Page Design & Defaults', 'wsp-elementor-product' ); ?></strong>
						<span><?php esc_html_e( 'Customize gallery layout, brand colors, Buy Now, Sticky Bar & product sections', 'wsp-elementor-product' ); ?></span>
					</div>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-docs' ) ); ?>" class="wsp-hub-quick-card">
					<span class="dashicons dashicons-book-alt"></span>
					<div>
						<strong><?php esc_html_e( 'Module Documentation', 'wsp-elementor-product' ); ?></strong>
						<span><?php esc_html_e( 'Setup checklists, Loop Builder guides & shortcodes', 'wsp-elementor-product' ); ?></span>
					</div>
				</a>
				<?php if ( current_user_can( 'manage_options' ) ) : ?>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-diagnostics' ) ); ?>" class="wsp-hub-quick-card">
						<span class="dashicons dashicons-shield-alt"></span>
						<div>
							<strong><?php esc_html_e( 'Security & Self-Tests', 'wsp-elementor-product' ); ?></strong>
							<span><?php esc_html_e( 'Verify DB tables, security, index & AJAX readiness', 'wsp-elementor-product' ); ?></span>
						</div>
					</a>
				<?php endif; ?>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ACT ); ?>" />
				<?php wp_nonce_field( self::NONCE_ACT ); ?>

				<?php
				if ( class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ) :
					$env_theme  = Environment_Detector::get_theme_info();
					$env_deps   = Environment_Detector::get_dependency_report();
					$env_pages  = Environment_Detector::get_store_pages();
					$env_brand  = get_option( 'wsp_store_brand_name', '' );
					$tm_cfg     = class_exists( __NAMESPACE__ . '\\Template_Manager' ) ? Template_Manager::get_config() : array();
					$free_ship  = class_exists( __NAMESPACE__ . '\\Plugin' ) ? Plugin::get_wc_free_shipping_min_amount() : 0.0;
					?>
					<section class="wsp-hub-card" id="wsp-env-advisor">
						<div class="wsp-hub-card-head">
							<div>
								<h2><?php esc_html_e( 'Environment & Dependency Readiness Advisor', 'wsp-elementor-product' ); ?></h2>
								<p><?php esc_html_e( 'Automatic detection of your store theme, WooCommerce zones/currency/pages, swatch provider, multilingual plugins, and Template Takeover status.', 'wsp-elementor-product' ); ?></p>
							</div>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=wsp-template-takeover' ) ); ?>" class="button button-secondary">
								<span class="dashicons dashicons-layout" style="vertical-align:text-bottom;"></span>
								<?php esc_html_e( 'Configure Template Takeover →', 'wsp-elementor-product' ); ?>
							</a>
						</div>

						<div class="wsp-env-summary-strip">
							<div class="wsp-env-pill">
								<span><?php esc_html_e( 'Active Theme', 'wsp-elementor-product' ); ?></span>
								<strong>
									<?php echo esc_html( $env_theme['name'] ); ?>
									<?php if ( $env_theme['is_woodmart'] ) : ?>
										<em>(<?php esc_html_e( 'WoodMart Override Ready', 'wsp-elementor-product' ); ?>)</em>
									<?php elseif ( $env_theme['is_block'] ) : ?>
										<em>(<?php esc_html_e( 'FSE Block Theme', 'wsp-elementor-product' ); ?>)</em>
									<?php endif; ?>
								</strong>
							</div>
							<div class="wsp-env-pill">
								<span><?php esc_html_e( 'Store Currency & Shipping', 'wsp-elementor-product' ); ?></span>
								<strong>
									<?php echo esc_html( function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '—' ); ?> ·
									<?php
									if ( $free_ship > 0 && function_exists( 'wc_price' ) ) {
										echo wp_kses_post( sprintf( __( 'Free Shipping @ %s', 'wsp-elementor-product' ), wc_price( $free_ship ) ) );
									} else {
										esc_html_e( 'Manual Threshold Mode', 'wsp-elementor-product' );
									}
									?>
								</strong>
							</div>
							<div class="wsp-env-pill">
								<span><?php esc_html_e( 'Template Takeover', 'wsp-elementor-product' ); ?></span>
								<strong>
									<?php
									$on_surfaces = array();
									foreach ( array( 'single_product' => 'Product', 'shop_archive' => 'Shop', 'cart' => 'Cart', 'my_account' => 'Account' ) as $sk => $sl ) {
										if ( ! empty( $tm_cfg[ $sk ]['mode'] ) && 'off' !== $tm_cfg[ $sk ]['mode'] ) {
											$on_surfaces[] = $sl;
										}
									}
									echo ! empty( $on_surfaces )
										? esc_html( sprintf( __( 'Active (%s)', 'wsp-elementor-product' ), implode( ', ', $on_surfaces ) ) )
										: esc_html__( 'All OFF (Theme Default)', 'wsp-elementor-product' );
									?>
								</strong>
							</div>
							<div class="wsp-env-pill">
								<span><?php esc_html_e( 'WooCommerce Pages', 'wsp-elementor-product' ); ?></span>
								<strong>
									<?php
									$missing_pgs = array();
									foreach ( array( 'shop' => 'Shop', 'cart' => 'Cart', 'checkout' => 'Checkout', 'myaccount' => 'My Account' ) as $pk => $pl ) {
										if ( empty( $env_pages[ $pk ]['id'] ) ) {
											$missing_pgs[] = $pl;
										}
									}
									echo empty( $missing_pgs )
										? esc_html__( 'All 4 Core Pages Assigned', 'wsp-elementor-product' )
										: esc_html( sprintf( __( 'Missing: %s', 'wsp-elementor-product' ), implode( ', ', $missing_pgs ) ) );
									?>
								</strong>
							</div>
						</div>

						<div class="wsp-env-deps-grid">
							<?php foreach ( $env_deps as $dep ) : ?>
								<?php
								$st_cls = ! empty( $dep['active'] ) ? 'is-ok' : ( 'recommended' === $dep['severity'] ? 'is-warn' : ( 'required' === $dep['severity'] ? 'is-err' : 'is-opt' ) );
								$st_lbl = ! empty( $dep['active'] ) ? __( 'Active', 'wsp-elementor-product' ) : ( 'recommended' === $dep['severity'] ? __( 'Recommended (Inactive)', 'wsp-elementor-product' ) : ( 'required' === $dep['severity'] ? __( 'Required', 'wsp-elementor-product' ) : __( 'Optional', 'wsp-elementor-product' ) ) );
								?>
								<div class="wsp-env-dep-card <?php echo esc_attr( $st_cls ); ?>">
									<div class="wsp-env-dep-top">
										<strong><?php echo esc_html( $dep['name'] ); ?></strong>
										<span class="wsp-dep-badge <?php echo esc_attr( $st_cls ); ?>"><?php echo esc_html( $st_lbl ); ?></span>
									</div>
									<p class="wsp-env-dep-feat"><strong><?php esc_html_e( 'Powers:', 'wsp-elementor-product' ); ?></strong> <?php echo esc_html( $dep['feature'] ); ?></p>
									<p class="wsp-env-dep-desc"><?php echo esc_html( $dep['detail'] ); ?></p>
								</div>
							<?php endforeach; ?>
						</div>

						<div class="wsp-hub-form-grid" style="margin-top:16px;padding-top:14px;border-top:1px solid #eee7da;">
							<div class="wsp-hub-field">
								<label for="wsp_store_brand_name"><?php esc_html_e( 'Store Brand Display Name', 'wsp-elementor-product' ); ?></label>
								<input id="wsp_store_brand_name" type="text" name="wsp_store_brand_name" value="<?php echo esc_attr( (string) $env_brand ); ?>" placeholder="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>" />
								<p class="description"><?php esc_html_e( 'Used across Empty Cart, Account Support & Brand messages. Leave blank to auto-detect from WordPress Site Title.', 'wsp-elementor-product' ); ?></p>
							</div>
						</div>
					</section>
				<?php endif; ?>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Core Systems & Modules', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Toggle any major subsystem on or off cleanly.', 'wsp-elementor-product' ); ?></p>
						</div>
						<span class="wsp-hub-ajax-pill" hidden><?php esc_html_e( 'Saved', 'wsp-elementor-product' ); ?></span>
					</div>
					<div class="wsp-hub-feature-grid">
						<?php foreach ( $features as $fkey => $fmeta ) : ?>
							<?php $checked = ! empty( $settings['features'][ $fkey ] ); ?>
							<div class="wsp-hub-switch-card <?php echo $checked ? 'is-on' : 'is-off'; ?>">
								<div class="wsp-hub-switch-top">
									<div>
										<h3><?php echo esc_html( $fmeta['title'] ); ?></h3>
										<p><?php echo esc_html( $fmeta['desc'] ); ?></p>
									</div>
									<label class="wsp-toggle">
										<input
											type="checkbox"
											name="wsp_features[<?php echo esc_attr( $fkey ); ?>]"
											value="1"
											data-wsp-toggle-kind="feature"
											data-wsp-toggle-key="<?php echo esc_attr( $fkey ); ?>"
											<?php checked( $checked ); ?>
										/>
										<span class="wsp-toggle-track"></span>
									</label>
								</div>
								<?php if ( '' !== $fmeta['page'] ) : ?>
									<div class="wsp-hub-switch-foot">
										<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . $fmeta['page'] ) ); ?>" class="wsp-hub-mini-link">
											<?php esc_html_e( 'Open Settings & Manager →', 'wsp-elementor-product' ); ?>
										</a>
									</div>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Elementor Widget Manager', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Turn individual Elementor widgets on or off for Product Pages, Loop Cards, Shop Filters, Smart Cart, and Account Portal.', 'wsp-elementor-product' ); ?></p>
						</div>
						<div class="wsp-hub-toolbar">
							<input type="search" class="wsp-hub-search" placeholder="<?php esc_attr_e( 'Filter widgets...', 'wsp-elementor-product' ); ?>" data-wsp-widget-filter />
							<button type="button" class="button" data-wsp-bulk-group="modular" data-wsp-bulk-enable="1"><?php esc_html_e( 'Enable All Modular', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="button" data-wsp-bulk-group="modular" data-wsp-bulk-enable="0"><?php esc_html_e( 'Disable All Modular', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="button" data-wsp-bulk-group="aurashop" data-wsp-bulk-enable="1"><?php esc_html_e( 'Enable All Filter & Grid', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="button" data-wsp-bulk-group="aurashop" data-wsp-bulk-enable="0"><?php esc_html_e( 'Disable All Filter & Grid', 'wsp-elementor-product' ); ?></button>
						</div>
					</div>

					<div class="wsp-hub-group-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Filter widgets by suite', 'wsp-elementor-product' ); ?>">
						<button type="button" class="button button-secondary is-active" data-wsp-group-filter="all"><?php esc_html_e( 'All Widgets', 'wsp-elementor-product' ); ?></button>
						<button type="button" class="button button-secondary" data-wsp-group-filter="loop"><?php esc_html_e( 'Loop Card & Carousel', 'wsp-elementor-product' ); ?></button>
						<button type="button" class="button button-secondary" data-wsp-group-filter="full,modular"><?php esc_html_e( 'Single Product Builder', 'wsp-elementor-product' ); ?></button>
						<button type="button" class="button button-secondary" data-wsp-group-filter="aurashop"><?php esc_html_e( 'Shop Filter & Product Grid', 'wsp-elementor-product' ); ?></button>
						<button type="button" class="button button-secondary" data-wsp-group-filter="account,cart,showcase"><?php esc_html_e( 'Account, Cart & Showcase', 'wsp-elementor-product' ); ?></button>
					</div>

					<div class="wsp-hub-widget-grid">
						<?php foreach ( $widgets as $wslug => $wmeta ) : ?>
							<?php
							$w_on       = ! in_array( $wslug, $disabled, true );
							$badge_cls  = 'full' === $wmeta['group']
								? 'is-gold'
								: ( 'aurashop' === $wmeta['group'] ? 'is-indigo' : ( 'loop' === $wmeta['group'] ? 'is-emerald' : ( in_array( $wmeta['group'], array( 'account', 'cart', 'showcase' ), true ) ? 'is-emerald' : '' ) ) );
							$badge_lbl  = 'full' === $wmeta['group']
								? __( 'All-in-One', 'wsp-elementor-product' )
								: ( 'loop' === $wmeta['group']
									? __( 'Loop Builder', 'wsp-elementor-product' )
									: ( 'aurashop' === $wmeta['group']
										? __( 'Smart Filter Suite', 'wsp-elementor-product' )
										: ( 'account' === $wmeta['group']
											? __( 'Account Hub', 'wsp-elementor-product' )
											: ( 'cart' === $wmeta['group']
												? __( 'Cart Widget', 'wsp-elementor-product' )
												: ( 'showcase' === $wmeta['group'] ? __( 'Product Showcase', 'wsp-elementor-product' ) : __( 'Modular', 'wsp-elementor-product' ) ) ) ) ) );
							?>
							<div class="wsp-hub-widget-tile <?php echo $w_on ? 'is-on' : 'is-off'; ?>" data-wsp-widget-group="<?php echo esc_attr( $wmeta['group'] ); ?>" data-wsp-widget-search="<?php echo esc_attr( strtolower( $wmeta['title'] . ' ' . $wslug . ' ' . $wmeta['group'] ) ); ?>">
								<div class="wsp-hub-widget-icon">
									<span class="dashicons <?php echo esc_attr( $wmeta['icon'] ); ?>"></span>
								</div>
								<div class="wsp-hub-widget-meta">
									<div class="wsp-hub-widget-title">
										<strong><?php echo esc_html( $wmeta['title'] ); ?></strong>
										<span class="wsp-hub-badge <?php echo esc_attr( $badge_cls ); ?>">
											<?php echo esc_html( $badge_lbl ); ?>
										</span>
									</div>
									<p><?php echo esc_html( $wmeta['desc'] ); ?></p>
									<code><?php echo esc_html( $wslug ); ?></code>
								</div>
								<label class="wsp-toggle">
									<input
										type="checkbox"
										name="wsp_widgets[<?php echo esc_attr( $wslug ); ?>]"
										value="1"
										data-wsp-toggle-kind="widget"
										data-wsp-toggle-key="<?php echo esc_attr( $wslug ); ?>"
										<?php checked( $w_on ); ?>
									/>
									<span class="wsp-toggle-track"></span>
								</label>
							</div>
						<?php endforeach; ?>
					</div>

					<div class="wsp-hub-save-bar">
						<button type="submit" class="button button-primary button-hero">
							<?php esc_html_e( 'Save All Dashboard & Widget Settings', 'wsp-elementor-product' ); ?>
						</button>
					</div>
				</section>
			</form>

			<section class="wsp-hub-card wsp-hub-compat-card">
				<h2><?php esc_html_e( 'Shortcodes & Direct Page Embeds', 'wsp-elementor-product' ); ?></h2>
				<div class="wsp-hub-compat-grid">
					<div>
						<strong><?php esc_html_e( 'Built-in My Account & Storefront Shortcodes', 'wsp-elementor-product' ); ?></strong>
						<p><?php esc_html_e( 'Use these widgets directly inside Elementor, or paste any shortcode below into standard WordPress pages, blocks, or Gutenberg containers.', 'wsp-elementor-product' ); ?></p>
						<span class="wsp-hub-status-pill is-ready">
							<?php
							if ( class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) && Account_Dashboard::has_snippet_conflict() ) {
								esc_html_e( 'Legacy Snippet Conflict Detected', 'wsp-elementor-product' );
							} else {
								esc_html_e( 'Ready to Use', 'wsp-elementor-product' );
							}
							?>
						</span>
					</div>
					<div>
						<strong><?php esc_html_e( 'Available Shortcodes', 'wsp-elementor-product' ); ?></strong>
						<ul>
							<li><code>[veltron_showcase]</code> / <code>[veltron_products]</code> (<?php esc_html_e( 'legacy:', 'wsp-elementor-product' ); ?> <code>[likadeo_showcase]</code>) — <?php esc_html_e( 'Product Showcase (5 Styles, Swatches & AJAX Cart)', 'wsp-elementor-product' ); ?></li>
							<li><code>[veltron_cart]</code> / <code>[wsp_cart]</code> (<?php esc_html_e( 'legacy:', 'wsp-elementor-product' ); ?> <code>[likadeo_cart]</code>) — <?php esc_html_e( 'Smart Cart with Loyalty Banner & Instant Redeem', 'wsp-elementor-product' ); ?></li>
							<li><code>[veltron_account]</code> / <code>[veltron_dashboard]</code> (<?php esc_html_e( 'legacy:', 'wsp-elementor-product' ); ?> <code>[likadeo_dashboard]</code>) — <?php esc_html_e( 'Account Dashboard', 'wsp-elementor-product' ); ?></li>
							<li><code>[veltron_cart_loyalty_bar]</code> / <code>[wsp_cart_loyalty_bar]</code> — <?php esc_html_e( 'Cart Top Loyalty Progress Bar', 'wsp-elementor-product' ); ?></li>
							<li><code>[veltron_loyalty_account]</code> / <code>[wsp_loyalty_account]</code> — <?php esc_html_e( 'Full Loyalty & Points portal', 'wsp-elementor-product' ); ?></li>
							<li><code>[veltron_loyalty_card]</code> / <code>[wsp_loyalty_dashboard_card]</code> — <?php esc_html_e( 'Compact My Account dashboard card', 'wsp-elementor-product' ); ?></li>
						</ul>
					</div>
				</div>
			</section>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Database Update Safety & Settings Backup', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'All module toggles, Gift Boxes/Cards, Loyalty rules, custom texts, and customer points ledger rows are permanently stored in your WordPress database — uploading a new Veltron Commerce ZIP never erases or resets your saved configuration.', 'wsp-elementor-product' ); ?></p>
					</div>
					<span class="wsp-hub-status-pill is-ready"><?php esc_html_e( 'Update-Safe DB Storage', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-compat-grid">
					<div>
						<strong><?php esc_html_e( 'Export Complete Configuration Backup (.json)', 'wsp-elementor-product' ); ?></strong>
						<p><?php esc_html_e( 'Download a single portable backup containing Hub modules, Gift Wrapping boxes/cards/texts, and Loyalty engine rules/tiers/texts.', 'wsp-elementor-product' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_EXPORT ); ?>" />
							<?php wp_nonce_field( self::NONCE_EXPORT ); ?>
							<button type="submit" class="button button-secondary">
								<span class="dashicons dashicons-download" style="vertical-align:text-bottom;"></span>
								<?php esc_html_e( 'Download Settings Backup (.json)', 'wsp-elementor-product' ); ?>
							</button>
						</form>
					</div>
					<div>
						<strong><?php esc_html_e( 'Restore Configuration from Backup', 'wsp-elementor-product' ); ?></strong>
						<p><?php esc_html_e( 'Select a previously exported Veltron Commerce .json backup file to restore all plugin settings without affecting customer orders or points ledger.', 'wsp-elementor-product' ); ?></p>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
							<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_IMPORT ); ?>" />
							<?php wp_nonce_field( self::NONCE_IMPORT ); ?>
							<input type="file" name="wsp_backup_file" accept=".json,application/json" required />
							<button type="submit" class="button button-primary" onclick="return confirm('<?php echo esc_js( __( 'Restore all Veltron Commerce settings from this backup file?', 'wsp-elementor-product' ) ); ?>');">
								<?php esc_html_e( 'Import Backup', 'wsp-elementor-product' ); ?>
							</button>
						</form>
					</div>
				</div>
			</section>
		</div>
		<?php
	}

	/**
	 * Render unified Storefront Page Status & Elementor Takeover Bar at the top of any page-builder screen.
	 *
	 * @param string $surface     Storefront surface key (`single_product`, `shop_archive`, `cart`, `checkout`, `my_account`).
	 * @param string $return_page Admin page slug to return to after quick actions.
	 */
	public static function render_surface_builder_bar( string $surface, string $return_page ): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) || ! class_exists( __NAMESPACE__ . '\\Template_Manager' ) ) {
			return;
		}
		$status = Storefront_Builder::get_surface_status( $surface );
		if ( empty( $status ) ) {
			return;
		}
		$titles = array(
			'single_product' => __( 'Single Product Page Takeover & Elementor Builder', 'wsp-elementor-product' ),
			'shop_archive'   => __( 'Shop & Archive Takeover & Elementor Builder', 'wsp-elementor-product' ),
			'cart'           => __( 'Cart Page Takeover & Elementor Builder', 'wsp-elementor-product' ),
			'checkout'       => __( 'Checkout & Thank-You Takeover & Elementor Builder', 'wsp-elementor-product' ),
			'my_account'     => __( 'Account Page Takeover & Elementor Builder', 'wsp-elementor-product' ),
		);
		$mode     = (string) ( $status['mode'] ?? 'off' );
		$has_el   = ! empty( $status['elementor_active'] );
		$is_on    = ( 'off' !== $mode );
		$mode_lbl = 'elementor_template' === $mode
			? __( 'Active: Elementor Template', 'wsp-elementor-product' )
			: ( 'builtin_suite' === $mode ? __( 'Active: Built-in Smart Layout', 'wsp-elementor-product' ) : __( 'Theme Default (Takeover OFF)', 'wsp-elementor-product' ) );
		$lang_links = is_array( $status['lang_edit_links'] ?? null ) ? $status['lang_edit_links'] : array();
		?>
		<div class="wsp-surface-bar">
			<div class="wsp-surface-bar-meta">
				<span class="wsp-surface-bar-title">
					<span class="dashicons dashicons-admin-appearance" style="color:#ad8348;"></span>
					<?php echo esc_html( $titles[ $surface ] ?? ucfirst( $surface ) ); ?>
				</span>
				<span class="wsp-surface-pill <?php echo $is_on ? 'is-on' : 'is-warn'; ?>">
					<?php echo esc_html( $mode_lbl ); ?>
				</span>
				<?php if ( '' !== (string) ( $status['wc_key'] ?? '' ) ) : ?>
					<span class="wsp-surface-pill <?php echo ! empty( $status['wc_page_exists'] ) ? 'is-on' : 'is-warn'; ?>">
						<?php
						echo ! empty( $status['wc_page_exists'] )
							? esc_html( sprintf( __( 'WC Page #%d Ready ✓', 'wsp-elementor-product' ), (int) $status['wc_page_id'] ) )
							: esc_html__( 'WC Page Not Linked', 'wsp-elementor-product' );
						?>
					</span>
				<?php endif; ?>
				<?php if ( ! empty( $status['woodmart_overridden'] ) ) : ?>
					<span class="wsp-surface-pill is-on">
						<?php esc_html_e( 'Theme Builder Overridden ✓', 'wsp-elementor-product' ); ?>
					</span>
				<?php endif; ?>
			</div>
			<div class="wsp-surface-bar-actions">
				<?php if ( $has_el ) : ?>
					<a class="button button-small button-primary" href="<?php echo esc_url( Template_Manager::quick_action_url( 'build_surface_el', $surface, $return_page ) ); ?>">
						✨ <?php echo ! empty( $status['editable_el_id'] ) ? esc_html__( 'Activate Elementor Layout', 'wsp-elementor-product' ) : esc_html__( 'Build & Activate in Elementor', 'wsp-elementor-product' ); ?>
					</a>
					<?php if ( count( $lang_links ) > 1 ) : ?>
						<?php foreach ( $lang_links as $ll ) : ?>
							<a class="button button-small" target="_blank" href="<?php echo esc_url( (string) $ll['edit_el_url'] ); ?>">
								<?php
								echo esc_html(
									'' !== (string) $ll['lang']
										? sprintf( __( 'Edit %1$s (%2$s) ↗', 'wsp-elementor-product' ), (string) $ll['lang'], (string) $ll['title'] )
										: sprintf( __( 'Edit %s ↗', 'wsp-elementor-product' ), (string) $ll['title'] )
								);
								?>
							</a>
						<?php endforeach; ?>
					<?php elseif ( ! empty( $status['edit_elementor_url'] ) ) : ?>
						<a class="button button-small" target="_blank" href="<?php echo esc_url( (string) $status['edit_elementor_url'] ); ?>">
							<?php esc_html_e( 'Edit with Elementor ↗', 'wsp-elementor-product' ); ?>
						</a>
					<?php endif; ?>
				<?php endif; ?>
				<a class="button button-small" href="<?php echo esc_url( Template_Manager::quick_action_url( 'enable_surface_builtin', $surface, $return_page ) ); ?>">
					⚡ <?php esc_html_e( 'Use Built-in Layout', 'wsp-elementor-product' ); ?>
				</a>
				<?php if ( $is_on ) : ?>
					<a class="button button-small" href="<?php echo esc_url( Template_Manager::quick_action_url( 'disable_surface', $surface, $return_page ) ); ?>">
						<?php esc_html_e( 'Turn OFF', 'wsp-elementor-product' ); ?>
					</a>
				<?php endif; ?>
				<?php if ( ! empty( $status['live_url'] ) ) : ?>
					<a class="button button-small" target="_blank" href="<?php echo esc_url( (string) $status['live_url'] ); ?>">
						<?php esc_html_e( 'Preview Live ↗', 'wsp-elementor-product' ); ?>
					</a>
				<?php endif; ?>
				<a class="button button-small" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Template_Manager::MENU_SLUG ) ); ?>">
					<?php esc_html_e( 'Takeover Settings →', 'wsp-elementor-product' ); ?>
				</a>
			</div>
		</div>
		<?php
	}

	/**
	 * Render dedicated Elementor Widgets & Shortcodes management card inside any Storefront Builder section.
	 *
	 * @param string                         $surface      Surface key (`single_product`, `shop_archive`, `cart`, `checkout`, `my_account`).
	 * @param string[]                       $widget_slugs Ordered list of widget slugs belonging to this page.
	 * @param array<int, array<string,str>>  $shortcodes   Optional list of `['code' => '...', 'desc' => '...']`.
	 * @param string                         $heading      Optional custom heading.
	 * @param string                         $subtitle     Optional custom description.
	 */
	public static function render_surface_widgets_card( string $surface, array $widget_slugs, array $shortcodes = array(), string $heading = '', string $subtitle = '' ): void {
		$catalog  = self::get_widget_catalog();
		$settings = self::get_settings();
		$disabled = (array) ( $settings['disabled_widgets'] ?? array() );
		$items    = array();
		foreach ( $widget_slugs as $slug ) {
			if ( isset( $catalog[ $slug ] ) ) {
				$items[ $slug ] = $catalog[ $slug ];
			}
		}
		if ( empty( $items ) && empty( $shortcodes ) ) {
			return;
		}
		$default_titles = array(
			'single_product' => __( 'Single Product Elementor Widgets & Shortcodes', 'wsp-elementor-product' ),
			'shop_archive'   => __( 'Shop, Filter & Loop Builder Elementor Widgets', 'wsp-elementor-product' ),
			'cart'           => __( 'Cart Page Elementor Widget & Shortcodes', 'wsp-elementor-product' ),
			'checkout'       => __( 'Checkout Elementor Widget & Shortcodes', 'wsp-elementor-product' ),
			'my_account'     => __( 'My Account Elementor Widget & Shortcodes', 'wsp-elementor-product' ),
		);
		$heading_text = '' !== $heading ? $heading : ( $default_titles[ $surface ] ?? __( 'Elementor Widgets & Shortcodes', 'wsp-elementor-product' ) );
		$sub_text     = '' !== $subtitle ? $subtitle : __( 'Enable or disable the Elementor widgets for this page directly here (changes save instantly and sync with Dashboard & Modules).', 'wsp-elementor-product' );
		?>
		<section class="wsp-hub-card" id="wsp-surface-widgets-<?php echo esc_attr( $surface ); ?>">
			<div class="wsp-hub-card-head">
				<div>
					<h2><?php echo esc_html( $heading_text ); ?></h2>
					<p><?php echo esc_html( $sub_text ); ?></p>
				</div>
				<div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
					<span class="wsp-hub-ajax-pill" hidden><?php esc_html_e( 'Saved', 'wsp-elementor-product' ); ?></span>
					<span class="wsp-hub-status-pill is-ready">
						<?php
						printf(
							/* translators: %d: widget count */
							esc_html__( '%d Elementor Widgets', 'wsp-elementor-product' ),
							count( $items )
						);
						?>
					</span>
				</div>
			</div>

			<?php if ( ! empty( $items ) ) : ?>
				<div class="wsp-hub-widget-grid">
					<?php foreach ( $items as $wslug => $wmeta ) : ?>
						<?php
						$w_on      = self::is_widget_enabled( $wslug ) && ! in_array( $wslug, $disabled, true );
						$badge_cls = 'full' === $wmeta['group']
							? 'is-gold'
							: ( 'aurashop' === $wmeta['group'] ? 'is-indigo' : ( in_array( $wmeta['group'], array( 'loop', 'account', 'cart', 'showcase' ), true ) ? 'is-emerald' : '' ) );
						$badge_lbl = 'full' === $wmeta['group']
							? __( 'All-in-One', 'wsp-elementor-product' )
							: ( 'loop' === $wmeta['group']
								? __( 'Loop Builder', 'wsp-elementor-product' )
								: ( 'aurashop' === $wmeta['group']
									? __( 'Smart Filter Suite', 'wsp-elementor-product' )
									: ( 'account' === $wmeta['group']
										? __( 'Account Hub', 'wsp-elementor-product' )
										: ( 'cart' === $wmeta['group']
											? __( 'Cart / Checkout', 'wsp-elementor-product' )
											: ( 'showcase' === $wmeta['group'] ? __( 'Product Showcase', 'wsp-elementor-product' ) : __( 'Modular', 'wsp-elementor-product' ) ) ) ) ) );
						?>
						<div class="wsp-hub-widget-tile <?php echo $w_on ? 'is-on' : 'is-off'; ?>" data-wsp-widget-group="<?php echo esc_attr( $wmeta['group'] ); ?>">
							<div class="wsp-hub-widget-icon">
								<span class="dashicons <?php echo esc_attr( $wmeta['icon'] ); ?>"></span>
							</div>
							<div class="wsp-hub-widget-meta">
								<div class="wsp-hub-widget-title">
									<strong><?php echo esc_html( $wmeta['title'] ); ?></strong>
									<span class="wsp-hub-badge <?php echo esc_attr( $badge_cls ); ?>">
										<?php echo esc_html( $badge_lbl ); ?>
									</span>
								</div>
								<p><?php echo esc_html( $wmeta['desc'] ); ?></p>
								<div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
									<code><?php echo esc_html( $wslug ); ?></code>
									<button type="button" class="button button-small" data-wsp-copy="<?php echo esc_attr( $wslug ); ?>">
										<?php esc_html_e( 'Copy ID', 'wsp-elementor-product' ); ?>
									</button>
								</div>
							</div>
							<label class="wsp-toggle">
								<input
									type="checkbox"
									value="1"
									data-wsp-toggle-kind="widget"
									data-wsp-toggle-key="<?php echo esc_attr( $wslug ); ?>"
									<?php checked( $w_on ); ?>
								/>
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $shortcodes ) ) : ?>
				<div style="margin-top:18px;padding-top:16px;border-top:1px solid #e5e7eb;">
					<strong style="font-size:13px;color:#1f1b18;display:block;margin-bottom:4px;">
						<?php esc_html_e( 'Ready-to-Use Shortcodes for This Page', 'wsp-elementor-product' ); ?>
					</strong>
					<div class="wsp-surface-sc-grid">
						<?php foreach ( $shortcodes as $sc ) : ?>
							<div class="wsp-surface-sc-item">
								<div style="min-width:0;">
									<code style="display:inline-block;margin-bottom:4px;font-weight:700;"><?php echo esc_html( (string) ( $sc['code'] ?? '' ) ); ?></code>
									<div style="font-size:12px;color:#64748b;"><?php echo esc_html( (string) ( $sc['desc'] ?? '' ) ); ?></div>
								</div>
								<button type="button" class="button button-small" data-wsp-copy="<?php echo esc_attr( (string) ( $sc['code'] ?? '' ) ); ?>">
									<?php esc_html_e( 'Copy', 'wsp-elementor-product' ); ?>
								</button>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		</section>
		<?php
	}

	/**
	 * Render unified Single Product Builder screen under Storefront Builders (Design, Bundles & Bulk Pricing, Widgets).
	 */
	public static function render_product_design_page(): void {
		$gp         = self::get_global_product_defaults();
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'design'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $active_tab, array( 'design', 'bundles', 'widgets' ), true ) ) {
			$active_tab = 'design';
		}
		if ( isset( $_GET['db_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$active_tab = 'bundles';
		}
		$sp_widgets = array(
			'wsp_full_product',
			'wsp_breadcrumbs',
			'wsp_gallery',
			'wsp_title',
			'wsp_rating_meta',
			'wsp_price',
			'wsp_short_highlights',
			'wsp_add_to_cart',
			'wsp_gift_wrap',
			'wsp_shipping_bar',
			'wsp_info_notice',
			'wsp_trust_actions',
			'wsp_tabs',
			'wsp_related',
			'wsp_sticky_bar',
		);
		$base_url = admin_url( 'admin.php?page=' . self::PROD_DESIGN_SLUG );
		?>
		<div class="wrap wsp-hub-wrap">
			<?php self::render_hub_header( self::PROD_DESIGN_SLUG ); ?>

			<?php self::render_surface_builder_bar( 'single_product', self::PROD_DESIGN_SLUG ); ?>

			<nav class="wsp-builder-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Single Product Builder Sections', 'wsp-elementor-product' ); ?>">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'design', $base_url ) ); ?>" class="wsp-builder-tab <?php echo 'design' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-art"></span>
					<span><?php esc_html_e( '1. Product Page Design & Elements', 'wsp-elementor-product' ); ?></span>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'bundles', $base_url ) ); ?>" class="wsp-builder-tab <?php echo 'bundles' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-tickets-alt"></span>
					<span><?php esc_html_e( '2. Bulk Pricing & FBT Bundles', 'wsp-elementor-product' ); ?></span>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'widgets', $base_url ) ); ?>" class="wsp-builder-tab <?php echo 'widgets' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-screenoptions"></span>
					<span><?php esc_html_e( '3. Elementor Widgets & Shortcodes', 'wsp-elementor-product' ); ?></span>
					<span class="wsp-builder-tab-badge"><?php echo esc_html( (string) count( $sp_widgets ) ); ?></span>
				</a>
			</nav>

			<?php if ( isset( $_GET['wsp_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php esc_html_e( 'Product Page Design & Global Defaults saved successfully.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( 'bundles' === $active_tab && class_exists( __NAMESPACE__ . '\\Dynamic_Bundles' ) ) : ?>
				<?php Dynamic_Bundles::render_embedded_panel( self::PROD_DESIGN_SLUG ); ?>
			<?php elseif ( 'widgets' === $active_tab ) : ?>
				<?php
				self::render_surface_widgets_card(
					'single_product',
					$sp_widgets,
					array(
						array(
							'code' => '[veltron_product]',
							'desc' => __( 'Embed full Single Product Studio on any landing or product page.', 'wsp-elementor-product' ),
						),
						array(
							'code' => '[veltron_bulk_tiers]',
							'desc' => __( 'Render Tiered Bulk Quantity Pricing table inside custom layouts.', 'wsp-elementor-product' ),
						),
						array(
							'code' => '[veltron_fbt_bundle]',
							'desc' => __( 'Render Frequently Bought Together bundle builder box.', 'wsp-elementor-product' ),
						),
					)
				);
				?>
			<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_PROD_DESIGN ); ?>" />
				<?php wp_nonce_field( self::NONCE_PROD_DESIGN ); ?>

				<section class="wsp-hub-card" id="wsp-global-product-defaults">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Product Page Design & Global Defaults', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Pick a Ready-Made Single Product Style (or customize any preset & color below) to synchronize your product pages and Elementor templates instantly.', 'wsp-elementor-product' ); ?></p>
						</div>
						<label class="wsp-toggle-labeled" title="<?php esc_attr_e( 'Strict Override Mode: force Dashboard defaults over individual Elementor Product Widgets', 'wsp-elementor-product' ); ?>">
							<span><?php esc_html_e( 'Strict Override Mode (Lock Widgets)', 'wsp-elementor-product' ); ?></span>
							<span class="wsp-toggle">
								<input type="checkbox" name="wsp_gp[enforce_global]" value="1" <?php checked( 'yes' === ( $gp['enforce_global'] ?? 'no' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</span>
						</label>
					</div>

					<?php
					$sp_styles = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_surface_page_styles( 'single_product' ) : array();
					$sp_pals   = array();
					if ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
						foreach ( array( 'classic', 'bento', 'editorial', 'obsidian_luxe', 'nordic_glass', 'grocery_fresh', 'bistro_warm', 'perfume_atelier' ) as $pk ) {
							$sp_pals[ $pk ] = Industry_Presets::resolve_palette_for_preset( 'single_product', $pk );
						}
					}
					if ( ! empty( $sp_styles ) ) :
						?>
						<div style="margin-bottom:18px;padding:14px;border-radius:12px;background:#faf8f4;border:1px solid #e6ddd0;">
							<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap;">
								<strong style="font-size:13px;color:#1c1917;"><?php esc_html_e( 'Ready-Made Single Product Styles (1-Click Auto-Colors + Layout)', 'wsp-elementor-product' ); ?></strong>
								<label style="font-size:12px;font-weight:600;color:#475569;">
									<input type="checkbox" id="wsp_gp_auto_sync" name="wsp_gp[auto_sync_palette]" value="1" checked />
									<?php esc_html_e( 'Auto-sync color palette when changing style', 'wsp-elementor-product' ); ?>
								</label>
							</div>
							<input type="hidden" id="wsp_gp_sp_style" name="wsp_gp[sp_page_style]" value="" />
							<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(215px,1fr));gap:10px;">
								<?php foreach ( $sp_styles as $sid => $st ) : ?>
									<?php
									$sp = (array) ( $st['palette'] ?? array() );
									$is_cur = ( ( $gp['design_preset'] ?? '' ) === ( $st['single_preset'] ?? '' ) && strtoupper( (string) ( $gp['accent_color'] ?? '' ) ) === strtoupper( (string) ( $sp['accent'] ?? '' ) ) );
									?>
									<button type="button"
										class="wsp-gp-style-pick"
										data-style-id="<?php echo esc_attr( $sid ); ?>"
										data-preset="<?php echo esc_attr( (string) ( $st['single_preset'] ?? 'bento' ) ); ?>"
										data-accent="<?php echo esc_attr( (string) ( $sp['accent'] ?? '#1C1917' ) ); ?>"
										data-accent-h="<?php echo esc_attr( (string) ( $sp['secondary'] ?? '#B8965A' ) ); ?>"
										data-surface="<?php echo esc_attr( (string) ( $sp['surface'] ?? '#FAF8F4' ) ); ?>"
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
						<script>
						(function(){
							var spPalettes = <?php echo wp_json_encode( $sp_pals ); ?>;
							var btns = document.querySelectorAll('.wsp-gp-style-pick');
							var hid = document.getElementById('wsp_gp_sp_style');
							var syncCb = document.getElementById('wsp_gp_auto_sync');
							var preSel = document.getElementById('wsp_gp_preset');
							function setCol(id, val){
								var el = document.getElementById(id);
								if(el && typeof val !== 'undefined' && val !== null){ el.value = val; }
								var pk = document.querySelector('[data-wsp-color-picker="' + id + '"]');
								if(pk && val && /^#[0-9a-f]{6}$/i.test(val)){ pk.value = val; }
							}
							btns.forEach(function(b){
								b.addEventListener('click', function(){
									btns.forEach(function(x){ x.style.borderColor = '#e2e8f0'; });
									b.style.borderColor = '#b8965a';
									if(hid) hid.value = b.getAttribute('data-style-id') || '';
									if(preSel) preSel.value = b.getAttribute('data-preset') || 'bento';
									if(!syncCb || syncCb.checked){
										setCol('wsp_gp_accent', b.getAttribute('data-accent'));
										setCol('wsp_gp_accent_h', b.getAttribute('data-accent-h'));
										setCol('wsp_gp_surface', b.getAttribute('data-surface'));
										setCol('wsp_gp_text', b.getAttribute('data-text'));
										var radEl = document.getElementById('wsp_gp_radius');
										if(radEl && b.getAttribute('data-radius')) radEl.value = b.getAttribute('data-radius');
									}
								});
							});
							if(preSel){
								preSel.addEventListener('change', function(){
									if(hid) hid.value = '';
									var p = spPalettes[this.value];
									if(p && (!syncCb || syncCb.checked)){
										setCol('wsp_gp_accent', p.accent || '');
										setCol('wsp_gp_accent_h', p.accent_hover || p.secondary || '');
										setCol('wsp_gp_surface', p.surface || '');
										setCol('wsp_gp_text', p.text || '');
										var radEl = document.getElementById('wsp_gp_radius');
										if(radEl && typeof p.radius !== 'undefined') radEl.value = String(p.radius);
									}
								});
							}
						})();
						</script>
					<?php endif; ?>

					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label for="wsp_gp_preset"><?php esc_html_e( 'Product Page Design Style', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_gp_preset" name="wsp_gp[design_preset]">
								<option value="classic" <?php selected( $gp['design_preset'] ?? 'classic', 'classic' ); ?>><?php esc_html_e( 'Classic Sharp Heritage', 'wsp-elementor-product' ); ?></option>
								<option value="bento" <?php selected( $gp['design_preset'] ?? 'classic', 'bento' ); ?>><?php esc_html_e( 'Modern Bento Studio', 'wsp-elementor-product' ); ?></option>
								<option value="editorial" <?php selected( $gp['design_preset'] ?? 'classic', 'editorial' ); ?>><?php esc_html_e( 'Minimalist Editorial', 'wsp-elementor-product' ); ?></option>
								<option value="obsidian_luxe" <?php selected( $gp['design_preset'] ?? 'classic', 'obsidian_luxe' ); ?>><?php esc_html_e( 'Obsidian Velvet Dark', 'wsp-elementor-product' ); ?></option>
								<option value="nordic_glass" <?php selected( $gp['design_preset'] ?? 'classic', 'nordic_glass' ); ?>><?php esc_html_e( 'Nordic Frost Minimal', 'wsp-elementor-product' ); ?></option>
								<option value="grocery_fresh" <?php selected( $gp['design_preset'] ?? 'classic', 'grocery_fresh' ); ?>><?php esc_html_e( 'Fresh Grocery / Supermarket', 'wsp-elementor-product' ); ?></option>
								<option value="bistro_warm" <?php selected( $gp['design_preset'] ?? 'classic', 'bistro_warm' ); ?>><?php esc_html_e( 'Restaurant & Cafe Bistro Warm', 'wsp-elementor-product' ); ?></option>
								<option value="perfume_atelier" <?php selected( $gp['design_preset'] ?? 'classic', 'perfume_atelier' ); ?>><?php esc_html_e( 'Perfume & Cologne Atelier', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_gal_pos"><?php esc_html_e( 'Product Gallery Side', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_gp_gal_pos" name="wsp_gp[gallery_position]">
								<option value="inherit" <?php selected( $gp['gallery_position'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( 'Keep Per-Widget Setting (Default)', 'wsp-elementor-product' ); ?></option>
								<option value="start" <?php selected( $gp['gallery_position'] ?? 'inherit', 'start' ); ?>><?php esc_html_e( 'Start Side (Left LTR / Right RTL)', 'wsp-elementor-product' ); ?></option>
								<option value="end" <?php selected( $gp['gallery_position'] ?? 'inherit', 'end' ); ?>><?php esc_html_e( 'End Side (Right LTR / Left RTL)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_thumbs_pos"><?php esc_html_e( 'Thumbnails Strip Position', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_gp_thumbs_pos" name="wsp_gp[thumbs_position]">
								<option value="inherit" <?php selected( $gp['thumbs_position'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( 'Keep Per-Widget Setting (Default)', 'wsp-elementor-product' ); ?></option>
								<option value="bottom" <?php selected( $gp['thumbs_position'] ?? 'inherit', 'bottom' ); ?>><?php esc_html_e( 'Bottom Strip', 'wsp-elementor-product' ); ?></option>
								<option value="start" <?php selected( $gp['thumbs_position'] ?? 'inherit', 'start' ); ?>><?php esc_html_e( 'Vertical Side (Start)', 'wsp-elementor-product' ); ?></option>
								<option value="end" <?php selected( $gp['thumbs_position'] ?? 'inherit', 'end' ); ?>><?php esc_html_e( 'Vertical Side (End)', 'wsp-elementor-product' ); ?></option>
								<option value="none" <?php selected( $gp['thumbs_position'] ?? 'inherit', 'none' ); ?>><?php esc_html_e( 'Hide Thumbnails', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_ratio"><?php esc_html_e( 'Gallery Aspect Ratio', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_gp_ratio" name="wsp_gp[gallery_aspect_ratio]">
								<option value="inherit" <?php selected( $gp['gallery_aspect_ratio'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( 'Keep Per-Widget Setting (Default)', 'wsp-elementor-product' ); ?></option>
								<option value="1-1" <?php selected( $gp['gallery_aspect_ratio'] ?? 'inherit', '1-1' ); ?>><?php esc_html_e( '1:1 Square', 'wsp-elementor-product' ); ?></option>
								<option value="4-5" <?php selected( $gp['gallery_aspect_ratio'] ?? 'inherit', '4-5' ); ?>><?php esc_html_e( '4:5 Portrait', 'wsp-elementor-product' ); ?></option>
								<option value="3-4" <?php selected( $gp['gallery_aspect_ratio'] ?? 'inherit', '3-4' ); ?>><?php esc_html_e( '3:4 Tall', 'wsp-elementor-product' ); ?></option>
								<option value="4-3" <?php selected( $gp['gallery_aspect_ratio'] ?? 'inherit', '4-3' ); ?>><?php esc_html_e( '4:3 Landscape', 'wsp-elementor-product' ); ?></option>
								<option value="auto" <?php selected( $gp['gallery_aspect_ratio'] ?? 'inherit', 'auto' ); ?>><?php esc_html_e( 'Original / Auto', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_swatch"><?php esc_html_e( 'Variation Swatch Layout', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_gp_swatch" name="wsp_gp[swatch_layout]">
								<option value="inherit" <?php selected( $gp['swatch_layout'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( 'Keep Per-Widget Setting (Default)', 'wsp-elementor-product' ); ?></option>
								<option value="stacked" <?php selected( $gp['swatch_layout'] ?? 'inherit', 'stacked' ); ?>><?php esc_html_e( 'Stacked Clean Rows', 'wsp-elementor-product' ); ?></option>
								<option value="compact_grid" <?php selected( $gp['swatch_layout'] ?? 'inherit', 'compact_grid' ); ?>><?php esc_html_e( 'Compact Inline Grid', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_accent"><?php esc_html_e( 'Brand Accent Color (Empty = Theme Default)', 'wsp-elementor-product' ); ?></label>
							<div class="wsp-color-input-row">
								<input type="color" data-wsp-color-picker="wsp_gp_accent" value="<?php echo esc_attr( '' !== (string) ( $gp['accent_color'] ?? '' ) ? (string) $gp['accent_color'] : '#c3935b' ); ?>" />
								<input id="wsp_gp_accent" type="text" name="wsp_gp[accent_color]" value="<?php echo esc_attr( (string) ( $gp['accent_color'] ?? '' ) ); ?>" placeholder="#c3935b" />
								<button type="button" class="button button-small" data-wsp-color-clear="wsp_gp_accent" title="<?php esc_attr_e( 'Clear custom color', 'wsp-elementor-product' ); ?>">×</button>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_accent_h"><?php esc_html_e( 'Button Hover Accent Color', 'wsp-elementor-product' ); ?></label>
							<div class="wsp-color-input-row">
								<input type="color" data-wsp-color-picker="wsp_gp_accent_h" value="<?php echo esc_attr( '' !== (string) ( $gp['accent_hover_color'] ?? '' ) ? (string) $gp['accent_hover_color'] : '#a97f4f' ); ?>" />
								<input id="wsp_gp_accent_h" type="text" name="wsp_gp[accent_hover_color]" value="<?php echo esc_attr( (string) ( $gp['accent_hover_color'] ?? '' ) ); ?>" placeholder="#a97f4f" />
								<button type="button" class="button button-small" data-wsp-color-clear="wsp_gp_accent_h" title="<?php esc_attr_e( 'Clear custom color', 'wsp-elementor-product' ); ?>">×</button>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_surface"><?php esc_html_e( 'Card Surface Background', 'wsp-elementor-product' ); ?></label>
							<div class="wsp-color-input-row">
								<input type="color" data-wsp-color-picker="wsp_gp_surface" value="<?php echo esc_attr( '' !== (string) ( $gp['surface_color'] ?? '' ) ? (string) $gp['surface_color'] : '#f7f4ef' ); ?>" />
								<input id="wsp_gp_surface" type="text" name="wsp_gp[surface_color]" value="<?php echo esc_attr( (string) ( $gp['surface_color'] ?? '' ) ); ?>" placeholder="#f7f4ef" />
								<button type="button" class="button button-small" data-wsp-color-clear="wsp_gp_surface" title="<?php esc_attr_e( 'Clear custom color', 'wsp-elementor-product' ); ?>">×</button>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_text"><?php esc_html_e( 'Primary Text Color', 'wsp-elementor-product' ); ?></label>
							<div class="wsp-color-input-row">
								<input type="color" data-wsp-color-picker="wsp_gp_text" value="<?php echo esc_attr( '' !== (string) ( $gp['text_color'] ?? '' ) ? (string) $gp['text_color'] : '#1f1b18' ); ?>" />
								<input id="wsp_gp_text" type="text" name="wsp_gp[text_color]" value="<?php echo esc_attr( (string) ( $gp['text_color'] ?? '' ) ); ?>" placeholder="#1f1b18" />
								<button type="button" class="button button-small" data-wsp-color-clear="wsp_gp_text" title="<?php esc_attr_e( 'Clear custom color', 'wsp-elementor-product' ); ?>">×</button>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_radius"><?php esc_html_e( 'Card Corner Radius (px)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_gp_radius" type="number" min="0" max="32" name="wsp_gp[border_radius]" value="<?php echo absint( $gp['border_radius'] ?? 16 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_ship"><?php esc_html_e( 'Free Shipping Threshold (0 = Auto WC Zones)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_gp_ship" type="number" min="0" step="0.01" name="wsp_gp[free_shipping_threshold]" value="<?php echo esc_attr( (string) ( $gp['free_shipping_threshold'] ?? 0 ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gp_rel"><?php esc_html_e( 'Related Products Count', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_gp_rel" type="number" min="2" max="12" name="wsp_gp[related_limit]" value="<?php echo absint( $gp['related_limit'] ?? 4 ); ?>" />
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Product Page Elements & Conversion Features', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Choose which sections and conversion tools appear across your product pages.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>

					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'AJAX Add-to-Cart (No Reload)', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[enable_ajax_atc]" value="1" <?php checked( 'yes' === ( $gp['enable_ajax_atc'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Open Side Cart on Add', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[open_side_cart_on_atc]" value="1" <?php checked( 'yes' === ( $gp['open_side_cart_on_atc'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Studio Cutout White-Bg Blend', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[blend_white_bg]" value="1" <?php checked( 'yes' === ( $gp['blend_white_bg'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Sticky Gallery on Scroll', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[sticky_gallery]" value="1" <?php checked( 'yes' === ( $gp['sticky_gallery'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Breadcrumbs Trail', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_breadcrumbs]" value="1" <?php checked( 'yes' === ( $gp['show_breadcrumbs'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Prev / Next Product Links', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_prev_next]" value="1" <?php checked( 'yes' === ( $gp['show_prev_next'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Brand / Category Eyebrow', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_brand]" value="1" <?php checked( 'yes' === ( $gp['show_brand'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Star Rating Summary', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_rating]" value="1" <?php checked( 'yes' === ( $gp['show_rating'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Stock Status Pill', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_stock_badge]" value="1" <?php checked( 'yes' === ( $gp['show_stock_badge'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Short Description', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_short_desc]" value="1" <?php checked( 'yes' === ( $gp['show_short_desc'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Key Specs / Highlights', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_highlights]" value="1" <?php checked( 'yes' === ( $gp['show_highlights'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show SKU, Categories & Tags', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_meta]" value="1" <?php checked( 'yes' === ( $gp['show_meta'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Free Shipping Bar', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_shipping_bar]" value="1" <?php checked( 'yes' === ( $gp['show_shipping_bar'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Coupon Promo Banner', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_coupon_promo]" value="1" <?php checked( 'yes' === ( $gp['show_coupon_promo'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Info Notice Slots', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_info_notice]" value="1" <?php checked( 'yes' === ( $gp['show_info_notice'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Loyalty Earn Points Badge', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_loyalty_earn_badge]" value="1" <?php checked( 'yes' === ( $gp['show_loyalty_earn_badge'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Gift Wrapping Selector', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_gift_wrap]" value="1" <?php checked( 'yes' === ( $gp['show_gift_wrap'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Gallery Zoom', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[enable_zoom]" value="1" <?php checked( 'yes' === ( $gp['enable_zoom'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Gallery Lightbox', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[enable_lightbox]" value="1" <?php checked( 'yes' === ( $gp['enable_lightbox'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Trust Badges', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_trust_badges]" value="1" <?php checked( 'yes' === ( $gp['show_trust_badges'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Wishlist Button', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_wishlist]" value="1" <?php checked( 'yes' === ( $gp['show_wishlist'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Share Buttons', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_share]" value="1" <?php checked( 'yes' === ( $gp['show_share'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Size Guide Trigger', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_size_guide]" value="1" <?php checked( 'yes' === ( $gp['show_size_guide'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Product Video Button', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_video_button]" value="1" <?php checked( 'yes' === ( $gp['show_video_button'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Direct Buy Now', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_buy_now]" value="1" <?php checked( 'yes' === ( $gp['show_buy_now'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Sticky Bottom Bar', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_sticky_atc]" value="1" <?php checked( 'yes' === ( $gp['show_sticky_atc'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Customer Media Carousel', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_customer_media_gallery]" value="1" <?php checked( 'yes' === ( $gp['show_customer_media_gallery'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Tabs & Reviews Block', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_tabs]" value="1" <?php checked( 'yes' === ( $gp['show_tabs'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Related Products', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_related]" value="1" <?php checked( 'yes' === ( $gp['show_related'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Show Upsell Products', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[show_upsells]" value="1" <?php checked( 'yes' === ( $gp['show_upsells'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Suppress Theme Geo Notices', 'wsp-elementor-product' ); ?></strong></span>
							<span class="wsp-toggle"><input type="checkbox" name="wsp_gp[hide_geolocation_notices]" value="1" <?php checked( 'yes' === ( $gp['hide_geolocation_notices'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>

					<div class="wsp-hub-save-bar">
						<button type="submit" class="button button-primary button-hero">
							<?php esc_html_e( 'Save Product Page Design & Defaults', 'wsp-elementor-product' ); ?>
						</button>
					</div>
				</section>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Export all Veltron Commerce configuration options as a portable JSON file.
	 */
	public static function handle_export_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_EXPORT );

		$payload = array(
			'plugin'   => 'wsp-elementor-product',
			'version'  => WSP_VERSION,
			'exported' => gmdate( 'c' ),
			'options'  => array(
				self::OPTION_KEY                     => self::get_settings(),
				self::GLOBAL_PRODUCT_OPTION          => self::get_global_product_defaults(),
				'wsp_gift_wrapping_config'           => class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ? Gift_Wrapping::get_config() : get_option( 'wsp_gift_wrapping_config', array() ),
				'wsp_loyalty_points_config'          => class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ? Loyalty_Points::get_config() : get_option( 'wsp_loyalty_points_config', array() ),
				'wsp_loyalty_notifications_config'   => class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_config() : get_option( 'wsp_loyalty_notifications_config', array() ),
				'wsp_account_dashboard_config'       => class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) ? Account_Dashboard::get_config() : get_option( 'wsp_account_dashboard_config', array() ),
				'wsp_luxury_cart_config'             => class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ? Luxury_Cart::get_admin_config() : get_option( 'wsp_luxury_cart_config', array() ),
				'wsp_luxury_showcase_config'         => class_exists( __NAMESPACE__ . '\\Luxury_Showcase' ) ? Luxury_Showcase::get_admin_config() : get_option( 'wsp_luxury_showcase_config', array() ),
				'wsp_aurashop_settings'              => class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ? Suites\AuraShop_Module::get_settings() : get_option( 'wsp_aurashop_settings', array() ),
				'wsp_template_manager_config'        => class_exists( __NAMESPACE__ . '\\Template_Manager' ) ? Template_Manager::get_config() : get_option( 'wsp_template_manager_config', array() ),
				'wsp_checkout_conversion_settings'   => class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) ? Checkout_Conversion::get_config() : get_option( 'wsp_checkout_conversion_settings', array() ),
				'wsp_store_brand_name'               => get_option( 'wsp_store_brand_name', '' ),
			),
		);

		$filename = 'veltron-commerce-backup-' . gmdate( 'Y-m-d' ) . '.json';
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Import & restore Veltron Commerce options from an exported JSON backup file.
	 */
	public static function handle_import_settings(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_IMPORT );

		$ok = false;
		if ( ! empty( $_FILES['wsp_backup_file']['tmp_name'] ) && is_uploaded_file( $_FILES['wsp_backup_file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$raw = file_get_contents( $_FILES['wsp_backup_file']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$dec = is_string( $raw ) ? json_decode( $raw, true ) : null;
			if ( is_array( $dec ) && in_array( (string) ( $dec['plugin'] ?? '' ), array( 'wsp-elementor-product', 'veltron-commerce' ), true ) && ! empty( $dec['options'] ) && is_array( $dec['options'] ) ) {
				foreach ( array( self::OPTION_KEY, self::GLOBAL_PRODUCT_OPTION, 'wsp_gift_wrapping_config', 'wsp_loyalty_points_config', 'wsp_loyalty_notifications_config', 'wsp_account_dashboard_config', 'wsp_luxury_cart_config', 'wsp_luxury_showcase_config', 'wsp_aurashop_settings', 'wsp_template_manager_config', 'wsp_checkout_conversion_settings' ) as $opt_key ) {
					if ( isset( $dec['options'][ $opt_key ] ) && is_array( $dec['options'][ $opt_key ] ) ) {
						update_option( $opt_key, $dec['options'][ $opt_key ], false );
					}
				}
				if ( isset( $dec['options']['wsp_store_brand_name'] ) ) {
					update_option( 'wsp_store_brand_name', sanitize_text_field( (string) $dec['options']['wsp_store_brand_name'] ), false );
				}
				self::$settings_cache    = null;
				self::$global_prod_cache = null;
				$ok                      = true;
			}
		}

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_imported=' . ( $ok ? '1' : 'err' ) )
		);
		exit;
	}
}
