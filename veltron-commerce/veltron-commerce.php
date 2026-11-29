<?php
/**
 * Plugin Name:       Veltron Commerce
 * Plugin URI:        https://veltroncommerce.com/
 * Description:       Elementor + WooCommerce commerce suite (single product builder, cart, account, auth studio, filters, loyalty) compatible with every WordPress theme.
 * Compatibility:     Legacy wsp_*, likadeo_*, and aurashop_* shortcodes, widget slugs, options, meta keys, and DB tables are preserved.
 * Version:           8.0.0
 * Author:            Veltron Commerce
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wsp-elementor-product
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * WC requires at least: 7.0
 * WC tested up to:   9.9
 * Elementor tested up to: 3.30
 */

defined( 'ABSPATH' ) || exit;

define( 'WSP_VERSION', '8.0.0' );
define( 'WSP_PLUGIN_FILE', __FILE__ );
define( 'WSP_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'WSP_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WSP_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WSP_MIN_ELEMENTOR_VERSION', '3.5.0' );
define( 'WSP_MIN_PHP_VERSION', '7.4' );
define( 'WSP_AI_DB_VERSION', '1.0.0' );

/**
 * Emergency kill switch.
 *
 * Add this to wp-config.php to load the plugin with every storefront module
 * disabled, without losing settings or data:
 *
 *     define( 'WSP_SAFE_MODE', true );
 *
 * Also honoured: ?wsp_safe_mode=1 for a logged-in administrator, which is the
 * fastest way back into wp-admin when a front-end module breaks the theme.
 */
if ( ! defined( 'WSP_SAFE_MODE' ) ) {
	$wsp_safe_mode = false;
	if ( isset( $_GET['wsp_safe_mode'] ) && '1' === (string) $_GET['wsp_safe_mode'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$wsp_safe_mode = function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}
	define( 'WSP_SAFE_MODE', (bool) $wsp_safe_mode );
	unset( $wsp_safe_mode );
}

/**
 * Capture genuine fatal PHP errors occurring on product pages or inside Veltron Commerce
 * so administrators can view exact diagnostics directly without needing server FTP logs.
 */
add_filter(
	'wp_should_handle_php_error',
	static function ( $should_handle, $error ) {
		if ( ! $should_handle ) {
			return $should_handle;
		}
		if ( is_array( $error ) && ! empty( $error['message'] ) && function_exists( 'set_transient' ) ) {
			$file   = (string) ( $error['file'] ?? '' );
			$msg    = (string) ( $error['message'] ?? '' );
			$is_wsp = ( false !== strpos( $file, 'veltron-commerce' ) )
				|| ( false !== strpos( $file, 'wsp-elementor-product' ) )
				|| ( false !== strpos( $msg, 'WSP_Elementor_Product' ) );
			if ( $is_wsp ) {
				set_transient(
					'wsp_last_runtime_error',
					array(
						'type'    => 'PHP Fatal (' . (int) ( $error['type'] ?? 1 ) . ')',
						'message' => $msg,
						'file'    => $file,
						'line'    => (int) ( $error['line'] ?? 0 ),
						'context' => 'wp_fatal_error_handler',
						'url'     => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
						'time'    => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
						'trace'   => '',
					),
					15 * MINUTE_IN_SECONDS
				);
			}
		}
		return $should_handle;
	},
	10,
	2
);

/**
 * Append exact PHP error details inside WordPress critical-error screen for logged-in administrators only.
 */
add_filter(
	'wp_php_error_message',
	static function ( $message, $error ) {
		if ( ! is_array( $error ) || empty( $error['message'] ) ) {
			return $message;
		}
		$can_show = function_exists( 'is_user_logged_in' ) && is_user_logged_in()
			&& function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
		if ( ! $can_show ) {
			return $message;
		}
		$details = sprintf(
			"Message: %s\nFile: %s\nLine: %d",
			(string) ( $error['message'] ?? '' ),
			(string) ( $error['file'] ?? '' ),
			(int) ( $error['line'] ?? 0 )
		);
		$box = '<div style="margin-top:16px;padding:12px 14px;background:#fef2f2;border:1px solid #fecaca;border-radius:8px;color:#7f1d1d;font-size:13px;line-height:1.5;direction:ltr;text-align:left;">'
			. '<strong>' . esc_html__( 'Veltron Commerce Diagnostic (Admin Only):', 'wsp-elementor-product' ) . '</strong>'
			. '<pre style="white-space:pre-wrap;word-break:break-word;margin:8px 0 0;font-size:12px;color:#991b1b;">' . esc_html( $details ) . '</pre>'
			. '</div>';
		return $message . $box;
	},
	10,
	2
);

/**
 * Declare WooCommerce HPOS (Custom Order Tables) compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
		}
	}
);

/**
 * Guarantee WooCommerce discovers the Loyalty, Gift Studio & Easy Return endpoint query vars even if WC initializes early.
 */
add_filter(
	'woocommerce_get_query_vars',
	static function ( $vars ) {
		if ( is_array( $vars ) ) {
			foreach ( array( 'loyalty-points', 'wsp-gifts', 'wsp-price-alerts', 'widerruf' ) as $ep ) {
				if ( ! isset( $vars[ $ep ] ) ) {
					$vars[ $ep ] = $ep;
				}
			}
		}
		return $vars;
	},
	5
);

/**
 * Mark rewrite rules for refresh upon plugin activation or upgrade.
 */
register_activation_hook(
	__FILE__,
	static function () {
		delete_option( 'wsp_loyalty_rewrite_ver' );
		delete_option( 'wsp_acc_rewrite_ver' );
		update_option( 'wsp_show_setup_banner', '1', false );
		if ( false === get_option( 'wsp_auto_theme_palette', false ) ) {
			update_option( 'wsp_auto_theme_palette', 'on', false );
		}
		if ( file_exists( WSP_PLUGIN_DIR . 'includes/class-industry-presets.php' ) ) {
			require_once WSP_PLUGIN_DIR . 'includes/class-industry-presets.php';
		}
		if ( file_exists( WSP_PLUGIN_DIR . 'includes/class-environment-detector.php' ) ) {
			require_once WSP_PLUGIN_DIR . 'includes/class-wsp-helpers.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-environment-detector.php';
			\WSP_Elementor_Product\Environment_Detector::sync_site_theme_palette_option();
		}
		add_rewrite_endpoint( 'loyalty-points', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'wsp-gifts', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'wsp-price-alerts', EP_ROOT | EP_PAGES );
		add_rewrite_endpoint( 'widerruf', EP_ROOT | EP_PAGES );
		flush_rewrite_rules( false );
	}
);

/**
 * Load textdomain early.
 */
add_action(
	'init',
	static function () {
		load_plugin_textdomain(
			'wsp-elementor-product',
			false,
			dirname( plugin_basename( __FILE__ ) ) . '/languages'
		);
	},
	1
);

/**
 * Check requirements and bootstrap plugin.
 */
function wsp_bootstrap_plugin() {
	if ( version_compare( PHP_VERSION, WSP_MIN_PHP_VERSION, '<' ) ) {
		add_action(
			'admin_notices',
			static function () {
				printf(
					'<div class="notice notice-error"><p>%s</p></div>',
					esc_html(
						sprintf(
							/* translators: %s: Minimum PHP version */
							__( 'Veltron Commerce requires PHP version %s or higher.', 'wsp-elementor-product' ),
							WSP_MIN_PHP_VERSION
						)
					)
				);
			}
		);
		return;
	}

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				printf(
					'<div class="notice notice-error"><p><strong>%s</strong> %s</p></div>',
					esc_html__( 'Veltron Commerce — Required Dependency Inactive:', 'wsp-elementor-product' ),
					esc_html__( 'WooCommerce must be installed and activated for Single Product, Cart, Account Dashboard, Product Showcase, Shop Archive/Filter, Gift Wrapping, Loyalty Engine, and Template Takeover features to function.', 'wsp-elementor-product' )
				);
			}
		);
		return;
	}

	require_once WSP_PLUGIN_DIR . 'includes/class-wsp-helpers.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-environment-detector.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-license-manager.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-updater.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-industry-presets.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-core.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-hub.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-admin-hub.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-setup-wizard.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-loop-card-helper.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-polylang-compat.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-woodmart-compat.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-template-manager.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-storefront-builder.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-batch-processor.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-docs-center.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-diagnostics.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-product-coupon-promo.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-gift-wrapping.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-loyalty-points.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-loyalty-notifications.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-price-drop-wishlist.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-smart-recommendations.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-second-purchase-engine.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-contacts-messaging.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-account-dashboard.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-auth-studio.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-cart-smart-engine.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-luxury-cart.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-luxury-showcase.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-revenue-attribution.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-abandoned-cart.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-dynamic-bundles.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-checkout-conversion.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-live-search-compare.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-store-benefits.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-core.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-catalog.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-search.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-concierge.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-live-chat.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-copywriter.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-rfm.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ai-settings.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-recovery.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-suite-util.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-cache-compat.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-display-rules.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-display-rules-admin.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-flow-builder.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-oneclick-upsell.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-dynamic-pricing.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ab-testing.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-webhook-hub.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-header-builder.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-stories.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-spin-win.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-social-proof.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-promo-bar.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-store-credit.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-preorder-eta.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-wholesale.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-funnel-analytics.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-asset-optimizer.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-seo-feeds.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-ajax-handler.php';
	require_once WSP_PLUGIN_DIR . 'includes/class-plugin.php';
	require_once WSP_PLUGIN_DIR . 'includes/suites/aurashop/class-aurashop-module.php';

	\WSP_Elementor_Product\Admin_Hub::init();
	\WSP_Elementor_Product\Setup_Wizard::init();
	\WSP_Elementor_Product\Polylang_Compat::init();
	\WSP_Elementor_Product\Template_Manager::init();
	\WSP_Elementor_Product\Batch_Processor::init();
	\WSP_Elementor_Product\Docs_Center::init();
	\WSP_Elementor_Product\Diagnostics::init();
	\WSP_Elementor_Product\Product_Coupon_Promo::init();
	\WSP_Elementor_Product\Gift_Wrapping::init();
	\WSP_Elementor_Product\Loyalty_Notifications::init();
	\WSP_Elementor_Product\Loyalty_Points::init();
	\WSP_Elementor_Product\Price_Drop_Wishlist::init();
	\WSP_Elementor_Product\Smart_Recommendations::init();
	\WSP_Elementor_Product\Second_Purchase_Engine::init();
	\WSP_Elementor_Product\Contacts_Messaging::init();
	\WSP_Elementor_Product\Account_Dashboard::init();
	\WSP_Elementor_Product\Auth_Studio::init();
	\WSP_Elementor_Product\Cart_Smart_Engine::init();
	\WSP_Elementor_Product\Luxury_Cart::init();
	\WSP_Elementor_Product\Luxury_Showcase::init();
	\WSP_Elementor_Product\Revenue_Attribution::init();
	\WSP_Elementor_Product\Abandoned_Cart::init();
	\WSP_Elementor_Product\Dynamic_Bundles::init();
	\WSP_Elementor_Product\Checkout_Conversion::init();
	\WSP_Elementor_Product\Live_Search_Compare::init();
	\WSP_Elementor_Product\Store_Benefits::init();
	\WSP_Elementor_Product\AI_Core::init();
	\WSP_Elementor_Product\Admin_AI_Hub::init();
	\WSP_Elementor_Product\AI_Catalog::init();
	\WSP_Elementor_Product\AI_Search::init();
	\WSP_Elementor_Product\AI_Concierge::init();
	\WSP_Elementor_Product\AI_Live_Chat::init();
	\WSP_Elementor_Product\AI_Copywriter::init();
	\WSP_Elementor_Product\AI_RFM::init();
	\WSP_Elementor_Product\AI_Settings::init();
	\WSP_Elementor_Product\Recovery::init();
	// Admin screen, not a storefront module: it must be reachable in safe mode,
	// which is exactly when someone needs to switch a surface off.
	\WSP_Elementor_Product\Display_Rules_Admin::init();
		// ------------------------------------------------------------------
		// Storefront modules — the ones that can change what the theme renders.
		// They are skipped entirely in safe mode (WSP_SAFE_MODE, or
		// ?wsp_safe_mode=1 for a logged-in administrator) so a broken site can
		// always be recovered from wp-admin without touching files.
		// ------------------------------------------------------------------
		$wsp_storefront = ! defined( 'WSP_SAFE_MODE' ) || ! WSP_SAFE_MODE;

		if ( $wsp_storefront ) {
			\WSP_Elementor_Product\Suite_Util::init();
			// Cache compatibility must boot before any module prints a nonce, so it
			// runs first in the storefront block.
			\WSP_Elementor_Product\Cache_Compat::init();
			\WSP_Elementor_Product\Flow_Builder::init();
			\WSP_Elementor_Product\Oneclick_Upsell::init();
			\WSP_Elementor_Product\Dynamic_Pricing::init();
			\WSP_Elementor_Product\AB_Testing::init();
			\WSP_Elementor_Product\Webhook_Hub::init();
			\WSP_Elementor_Product\Header_Builder::init();
			\WSP_Elementor_Product\Stories::init();
			\WSP_Elementor_Product\Spin_Win::init();
			\WSP_Elementor_Product\Social_Proof::init();
			\WSP_Elementor_Product\Promo_Bar::init();
			\WSP_Elementor_Product\Store_Credit::init();
			\WSP_Elementor_Product\Preorder_ETA::init();
			\WSP_Elementor_Product\Wholesale::init();
			\WSP_Elementor_Product\Funnel_Analytics::init();
			\WSP_Elementor_Product\Asset_Optimizer::init();
			\WSP_Elementor_Product\SEO_Feeds::init();
		}
	\WSP_Elementor_Product\Plugin::instance();
	\WSP_Elementor_Product\Suites\AuraShop_Module::init();

	add_action( 'switch_theme', array( '\WSP_Elementor_Product\Environment_Detector', 'sync_site_theme_palette_option' ) );
	add_action( 'customize_save_after', array( '\WSP_Elementor_Product\Environment_Detector', 'sync_site_theme_palette_option' ) );
	add_action( 'elementor/core/files/clear_cache', array( '\WSP_Elementor_Product\Environment_Detector', 'sync_site_theme_palette_option' ) );

	if ( is_admin() && \WSP_Elementor_Product\Admin_Hub::is_feature_enabled( 'reviews_media' ) ) {
		require_once WSP_PLUGIN_DIR . 'includes/class-admin-reviews-dashboard.php';
		\WSP_Elementor_Product\Admin_Reviews_Dashboard::init();
	}
}
add_action( 'plugins_loaded', 'wsp_bootstrap_plugin', 20 );

register_deactivation_hook(
	__FILE__,
	static function () {
		if ( file_exists( WSP_PLUGIN_DIR . 'includes/class-price-drop-wishlist.php' ) ) {
			require_once WSP_PLUGIN_DIR . 'includes/class-price-drop-wishlist.php';
			\WSP_Elementor_Product\Price_Drop_Wishlist::unschedule_cron();
		}
		if ( file_exists( WSP_PLUGIN_DIR . 'includes/class-abandoned-cart.php' ) ) {
			require_once WSP_PLUGIN_DIR . 'includes/class-abandoned-cart.php';
			\WSP_Elementor_Product\Abandoned_Cart::unschedule_cron();
		}
	}
);

