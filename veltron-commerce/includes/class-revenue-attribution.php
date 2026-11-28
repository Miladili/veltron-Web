<?php
/**
 * Profit Intelligence, Cost of Goods (COGS), Ad Spend / ROAS & Funnel ROI Studio
 * for Veltron Commerce.
 *
 * Full-stack WooCommerce financial analytics (HPOS & Legacy compatible):
 * - Product & Variation Cost of Goods (`_veltron_cogs`) with automatic migration fallback
 *   (`_wc_cog_cost`, `_alg_wc_cog_cost`) & historical order-item cost snapshots
 * - True Store P&L Engine (Gross Sales, Discounts, Refunds, Taxes, Net Revenue, COGS,
 *   Shipping Margin, Payment Gateway Fees, Packaging Overhead, Ad Spend, Gross & Net Profit)
 * - Marketing Channel Ad Spend Ledger (`wsp_ad_spend_ledger`) computing MER, ROAS, POAS, CAC, Break-Even ROAS
 * - Inline AJAX Bulk COGS Editor, Category % Cost Rules, CSV Import/Export & 1-Click Historical Order Backfill
 * - Inventory Capital Valuation, Category & Coupon Margin Matrix, Customer CLV / RFM Segmentation
 * - Order List Profit Columns (HPOS + Legacy) & Single-Order Profit Meta Box
 * - Veltron Growth Module Attribution SQL Ledger (`wsp_attribution_ledger`)
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Revenue_Attribution {

	const DB_VER_OPT           = 'wsp_attr_db_ver';
	const DB_VERSION           = '2.0.0';
	const COOKIE_NAME          = 'wsp_veltron_src';
	const SESSION_KEY          = 'wsp_attr_events';
	const MENU_SLUG            = 'wsp-roi-analytics';
	const OPTION_FINANCE_CFG   = 'wsp_profit_finance_config';
	const META_COGS            = '_veltron_cogs';
	const ITEM_META_COGS       = '_veltron_item_cogs';
	const ORDER_META_COGS      = '_veltron_order_cogs_total';
	const ORDER_META_PROFIT    = '_veltron_order_net_profit';
	const ORDER_META_MARGIN    = '_veltron_order_margin_pct';

	/**
	 * Guard against repeated session/order sync inside one request.
	 *
	 * @var array<int, bool>
	 */
	private static $recorded_orders = array();

	/**
	 * Cached finance configuration.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $finance_cfg_cache = null;

	/**
	 * Allowed attribution source identifiers and human labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_source_labels(): array {
		return array(
			'abandoned_cart'       => __( 'Abandoned Cart Recovery', 'wsp-elementor-product' ),
			'order_bump'           => __( 'Checkout Order Bump', 'wsp-elementor-product' ),
			'fbt_bundle'           => __( 'Frequently Bought Together', 'wsp-elementor-product' ),
			'tiered_pricing'       => __( 'Tiered Bulk Pricing', 'wsp-elementor-product' ),
			'smart_cart_pairing'   => __( 'Smart Cart Pairings', 'wsp-elementor-product' ),
			'smart_cart_milestone' => __( 'Smart Cart Milestones', 'wsp-elementor-product' ),
			'price_drop_alert'     => __( 'Price Drop Alerts', 'wsp-elementor-product' ),
			'restock_waitlist'     => __( 'Back-in-Stock Waitlist', 'wsp-elementor-product' ),
			'second_purchase'      => __( 'Second-Purchase Engine', 'wsp-elementor-product' ),
			'smart_recommendation' => __( 'Smart Recommendations', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Supported marketing ad spend channels.
	 *
	 * @return array<string, string>
	 */
	public static function get_ad_channels(): array {
		return array(
			'google_ads' => __( 'Google Ads (Search / Shopping / PMax)', 'wsp-elementor-product' ),
			'meta_ads'   => __( 'Meta Ads (Instagram & Facebook)', 'wsp-elementor-product' ),
			'tiktok_ads' => __( 'TikTok Ads', 'wsp-elementor-product' ),
			'pinterest'  => __( 'Pinterest / Visual Ads', 'wsp-elementor-product' ),
			'influencer' => __( 'Influencer / Creator Partnerships', 'wsp-elementor-product' ),
			'email_sms'  => __( 'Email & SMS Marketing', 'wsp-elementor-product' ),
			'seo_pr'     => __( 'SEO / Content / PR', 'wsp-elementor-product' ),
			'other'      => __( 'Other Paid Acquisition', 'wsp-elementor-product' ),
		);
	}

	/**
	 * SQL attribution ledger table name.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_attribution_ledger';
	}

	/**
	 * SQL ad spend ledger table name.
	 */
	public static function ad_spend_table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_ad_spend_ledger';
	}

	/**
	 * Default accounting & overhead configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_finance_defaults(): array {
		return array(
			'default_cogs_pct'        => 0.0,
			'gateway_fee_pct'         => 2.9,
			'gateway_fee_fixed'       => 0.30,
			'packaging_cost_order'    => 0.0,
			'shipping_cost_mode'      => 'charged',
			'shipping_fixed_cost'     => 0.0,
			'shipping_pct_of_charged' => 100.0,
			'exclude_tax_from_rev'    => 'yes',
			'counted_statuses'        => array( 'wc-processing', 'wc-completed' ),
			'auto_snapshot_cogs'      => 'yes',
		);
	}

	/**
	 * Read persisted financial configuration merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_finance_config(): array {
		if ( null !== self::$finance_cfg_cache ) {
			return self::$finance_cfg_cache;
		}
		$saved = get_option( self::OPTION_FINANCE_CFG, array() );
		$defs  = self::get_finance_defaults();
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$cfg = array_merge( $defs, $saved );
		if ( empty( $cfg['counted_statuses'] ) || ! is_array( $cfg['counted_statuses'] ) ) {
			$cfg['counted_statuses'] = $defs['counted_statuses'];
		}
		self::$finance_cfg_cache = $cfg;
		return $cfg;
	}

	/**
	 * Register lifecycle hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install_schema' ), 8 );
		add_action( 'template_redirect', array( __CLASS__, 'capture_url_source' ), 8 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'on_order_created' ), 20, 1 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( __CLASS__, 'on_order_created' ), 20, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_order_paid' ), 20, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_order_paid' ), 20, 1 );
		add_action( 'woocommerce_order_refunded', array( __CLASS__, 'invalidate_analytics_caches' ), 20 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 32 );

			// Product & Variation COGS Fields in WooCommerce Product Editor.
			add_action( 'woocommerce_product_options_pricing', array( __CLASS__, 'render_product_cogs_field' ) );
			add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_cogs_field' ), 20 );
			add_action( 'woocommerce_variation_options_pricing', array( __CLASS__, 'render_variation_cogs_field' ), 10, 3 );
			add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'save_variation_cogs_field' ), 20, 2 );

			// Orders List Net Profit Column (Legacy + HPOS) & Single-Order Profit Breakdown Meta Box.
			add_filter( 'manage_edit-shop_order_columns', array( __CLASS__, 'add_order_profit_column' ), 25 );
			add_action( 'manage_shop_order_posts_custom_column', array( __CLASS__, 'render_order_profit_column_legacy' ), 25, 2 );
			add_filter( 'woocommerce_shop_order_list_table_columns', array( __CLASS__, 'add_order_profit_column' ), 25 );
			add_action( 'woocommerce_shop_order_list_table_custom_column', array( __CLASS__, 'render_order_profit_column_hpos' ), 25, 2 );
			add_action( 'add_meta_boxes', array( __CLASS__, 'register_order_profit_metabox' ) );

			// Studio AJAX & Admin-Post Handlers.
			add_action( 'wp_ajax_wsp_roi_save_product_cogs', array( __CLASS__, 'ajax_save_product_cogs' ) );
			add_action( 'admin_post_wsp_roi_save_finance_settings', array( __CLASS__, 'handle_save_finance_settings' ) );
			add_action( 'admin_post_wsp_roi_add_ad_spend', array( __CLASS__, 'handle_add_ad_spend' ) );
			add_action( 'admin_post_wsp_roi_delete_ad_spend', array( __CLASS__, 'handle_delete_ad_spend' ) );
			add_action( 'admin_post_wsp_roi_bulk_cogs_rule', array( __CLASS__, 'handle_bulk_cogs_rule' ) );
			add_action( 'admin_post_wsp_roi_backfill_orders', array( __CLASS__, 'handle_backfill_orders' ) );
			add_action( 'admin_post_wsp_roi_export_csv', array( __CLASS__, 'handle_export_csv' ) );
			add_action( 'admin_post_wsp_roi_import_cogs_csv', array( __CLASS__, 'handle_import_cogs_csv' ) );
		}
	}

	/**
	 * Register ROI Analytics submenu under Veltron Commerce.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Profit, COGS & ROI Analytics Studio', 'wsp-elementor-product' ),
			__( 'Profit, COGS & ROI', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Install or upgrade both attribution ledger & ad spend ledger SQL tables cleanly.
	 */
	public static function maybe_install_schema(): void {
		if ( self::DB_VERSION === (string) get_option( self::DB_VER_OPT, '' ) ) {
			return;
		}
		global $wpdb;
		$attr_table = self::table_name();
		$ad_table   = self::ad_spend_table_name();
		$charset    = $wpdb->get_charset_collate();
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$sql_attr = "CREATE TABLE {$attr_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			order_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			source VARCHAR(40) NOT NULL DEFAULT '',
			product_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			amount DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
			currency VARCHAR(10) NOT NULL DEFAULT 'USD',
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_order_src_prod (order_id, source, product_id),
			KEY idx_source_created (source, created_at),
			KEY idx_created (created_at)
		) {$charset};";

		$sql_ads = "CREATE TABLE {$ad_table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			channel VARCHAR(40) NOT NULL DEFAULT 'other',
			campaign_name VARCHAR(160) NOT NULL DEFAULT '',
			spend_amount DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
			clicks INT(11) UNSIGNED NOT NULL DEFAULT 0,
			impressions INT(11) UNSIGNED NOT NULL DEFAULT 0,
			spend_date DATE NOT NULL,
			notes VARCHAR(255) NOT NULL DEFAULT '',
			created_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			KEY idx_date_channel (spend_date, channel)
		) {$charset};";

		$prev_sup = $wpdb->suppress_errors( true );
		ob_start();
		dbDelta( $sql_attr );
		dbDelta( $sql_ads );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $attr_table ) ) !== $attr_table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( str_replace( "CREATE TABLE {$attr_table}", "CREATE TABLE IF NOT EXISTS {$attr_table}", $sql_attr ) );
		}
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ad_table ) ) !== $ad_table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( str_replace( "CREATE TABLE {$ad_table}", "CREATE TABLE IF NOT EXISTS {$ad_table}", $sql_ads ) );
		}
		ob_end_clean();
		$wpdb->suppress_errors( $prev_sup );

		$ok1 = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $attr_table ) ) === $attr_table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$ok2 = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $ad_table ) ) === $ad_table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $ok1 && $ok2 ) {
			update_option( self::DB_VER_OPT, self::DB_VERSION, true );
		}
	}

	/**
	 * Flush cached ROI & P&L transients cleanly.
	 */
	public static function invalidate_analytics_caches(): void {
		delete_transient( 'wsp_roi_summary_cache_30' );
		delete_transient( 'wsp_roi_summary_cache_7' );
		delete_transient( 'wsp_roi_summary_cache_90' );
		delete_transient( 'wsp_roi_summary_cache_0' );
		delete_transient( 'wsp_inventory_valuation_cache' );
		$ver = (int) get_option( 'wsp_pnl_cache_ver', 1 );
		update_option( 'wsp_pnl_cache_ver', $ver + 1, false );
	}

	/* =========================================================================
	   ATTRIBUTION TRACKING (URL, SESSION, COOKIE, CHECKOUT, PAID)
	   ========================================================================= */

	/**
	 * Capture attribution source query parameter (?wsp_src=...) into WC session + signed cookie.
	 */
	public static function capture_url_source(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		$src = isset( $_GET['wsp_src'] ) ? sanitize_key( wp_unslash( (string) $_GET['wsp_src'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' === $src ) {
			return;
		}
		$allowed = self::get_source_labels();
		if ( ! isset( $allowed[ $src ] ) ) {
			return;
		}
		$pid = isset( $_GET['wsp_pid'] ) ? absint( wp_unslash( $_GET['wsp_pid'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $pid <= 0 && function_exists( 'is_product' ) && is_product() ) {
			$pid = (int) get_queried_object_id();
		}
		self::track_source_event( $src, $pid, 0.0 );
	}

	/**
	 * Compute HMAC signature for attribution cookie so client values cannot be spoofed.
	 */
	private static function sign_payload( string $encoded ): string {
		$secret = function_exists( 'wp_salt' ) ? wp_salt( 'auth' ) : 'veltron-attr-salt';
		return hash_hmac( 'sha256', 'veltron_attr:' . $encoded, $secret );
	}

	/**
	 * Record an interaction source for the current shopper session.
	 */
	public static function track_source_event( string $source, int $product_id = 0, float $amount = 0.0 ): void {
		$allowed = self::get_source_labels();
		$source  = sanitize_key( $source );
		if ( ! isset( $allowed[ $source ] ) ) {
			return;
		}
		$product_id = max( 0, $product_id );
		$amount     = max( 0.0, round( $amount, 4 ) );

		$events         = self::read_session_events();
		$key            = $source . ':' . $product_id;
		$events[ $key ] = array(
			'source'     => $source,
			'product_id' => $product_id,
			'amount'     => $amount,
			'ts'         => time(),
		);
		if ( count( $events ) > 25 ) {
			$events = array_slice( $events, -25, 25, true );
		}

		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, $events );
		}
		if ( ! headers_sent() && function_exists( 'setcookie' ) ) {
			$json = wp_json_encode( $events );
			if ( is_string( $json ) ) {
				$b64 = base64_encode( $json ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
				$val = $b64 . '.' . self::sign_payload( $b64 );
				setcookie(
					self::COOKIE_NAME,
					$val,
					time() + ( 14 * DAY_IN_SECONDS ),
					defined( 'COOKIEPATH' ) ? COOKIEPATH : '/',
					defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '',
					is_ssl(),
					true
				);
				$_COOKIE[ self::COOKIE_NAME ] = $val;
			}
		}
	}

	/**
	 * Read touchpoints from WC session or verified cookie.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function read_session_events(): array {
		$events = array();
		if ( function_exists( 'WC' ) && WC()->session ) {
			$sess = WC()->session->get( self::SESSION_KEY );
			if ( is_array( $sess ) ) {
				$events = $sess;
			}
		}
		if ( empty( $events ) && ! empty( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			$raw   = sanitize_text_field( wp_unslash( (string) $_COOKIE[ self::COOKIE_NAME ] ) );
			$parts = explode( '.', $raw, 2 );
			if ( 2 === count( $parts ) && hash_equals( self::sign_payload( $parts[0] ), $parts[1] ) ) {
				$decoded = json_decode( (string) base64_decode( $parts[0], true ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
				if ( is_array( $decoded ) ) {
					$events = $decoded;
				}
			}
		}
		$cutoff = time() - ( 14 * DAY_IN_SECONDS );
		foreach ( $events as $k => $ev ) {
			if ( ! is_array( $ev ) || (int) ( $ev['ts'] ?? 0 ) < $cutoff ) {
				unset( $events[ $k ] );
			}
		}
		return $events;
	}

	/**
	 * Persist order-level attribution & historical COGS snapshot when order is created.
	 *
	 * @param \WC_Order|int $order_or_id WooCommerce order or ID.
	 */
	public static function on_order_created( $order_or_id ): void {
		try {
			self::on_order_created_inner( $order_or_id );
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Revenue_Attribution::on_order_created' );
			}
		}
	}

	/**
	 * Internal handler for order-level attribution & COGS persistence.
	 *
	 * @param \WC_Order|int $order_or_id WooCommerce order or ID.
	 */
	private static function on_order_created_inner( $order_or_id ): void {
		$order = $order_or_id instanceof \WC_Order ? $order_or_id : wc_get_order( absint( $order_or_id ) );
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		$order_id = (int) $order->get_id();
		if ( $order_id <= 0 || isset( self::$recorded_orders[ $order_id ] ) ) {
			return;
		}
		self::$recorded_orders[ $order_id ] = true;

		// Snapshot COGS onto order items & order meta immediately.
		$fcfg = self::get_finance_config();
		if ( 'yes' === ( $fcfg['auto_snapshot_cogs'] ?? 'yes' ) ) {
			self::snapshot_order_cogs_and_profit( $order, false );
		}

		$events     = self::read_session_events();
		$items_attr = array();
		$cart_map   = array();

		if ( function_exists( 'WC' ) && WC()->cart ) {
			foreach ( WC()->cart->get_cart() as $citem ) {
				$pid = absint( $citem['product_id'] ?? 0 );
				if ( $pid <= 0 ) {
					continue;
				}
				if ( ! empty( $citem['_wsp_order_bump'] ) ) {
					$cart_map[ 'order_bump:' . $pid ] = array(
						'source'     => 'order_bump',
						'product_id' => $pid,
						'amount'     => (float) ( $citem['line_total'] ?? 0 ),
					);
				}
				if ( ! empty( $citem['_wsp_fbt_bundle'] ) ) {
					$cart_map[ 'fbt_bundle:' . $pid ] = array(
						'source'     => 'fbt_bundle',
						'product_id' => $pid,
						'amount'     => (float) ( $citem['line_total'] ?? 0 ),
					);
				}
				if ( ! empty( $citem['_wsp_tiered_applied'] ) ) {
					$cart_map[ 'tiered_pricing:' . $pid ] = array(
						'source'     => 'tiered_pricing',
						'product_id' => $pid,
						'amount'     => (float) ( $citem['line_total'] ?? 0 ),
					);
				}
				if ( ! empty( $citem['_wsp_smart_pair'] ) ) {
					$cart_map[ 'smart_cart_pairing:' . $pid ] = array(
						'source'     => 'smart_cart_pairing',
						'product_id' => $pid,
						'amount'     => (float) ( $citem['line_total'] ?? 0 ),
					);
				}
			}
		}

		$order_total = (float) $order->get_total();
		foreach ( $order->get_items() as $item ) {
			if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
				continue;
			}
			$pid   = (int) $item->get_product_id();
			$total = max( 0.0, (float) $item->get_total() );
			if ( $pid <= 0 || $total <= 0 ) {
				continue;
			}
			foreach ( $events as $ev ) {
				$src    = (string) ( $ev['source'] ?? '' );
				$ev_pid = (int) ( $ev['product_id'] ?? 0 );
				if ( $ev_pid === $pid && '' !== $src ) {
					$items_attr[ $src . ':' . $pid ] = array(
						'source'     => $src,
						'product_id' => $pid,
						'amount'     => $total,
					);
				}
			}
		}

		foreach ( $cart_map as $ck => $cv ) {
			$items_attr[ $ck ] = $cv;
		}

		if ( ! empty( $events ) && $order_total > 0 ) {
			foreach ( array( 'abandoned_cart', 'smart_cart_milestone', 'second_purchase' ) as $order_src ) {
				foreach ( $events as $ev ) {
					if ( $order_src === ( $ev['source'] ?? '' ) ) {
						$key = $order_src . ':0';
						if ( 'abandoned_cart' === $order_src ) {
							$items_attr = array(
								$key => array(
									'source'     => 'abandoned_cart',
									'product_id' => 0,
									'amount'     => $order_total,
								),
							);
							break 2;
						} elseif ( empty( $items_attr ) ) {
							$items_attr[ $key ] = array(
								'source'     => $order_src,
								'product_id' => 0,
								'amount'     => $order_total,
							);
						}
					}
				}
			}
		}

		self::invalidate_analytics_caches();

		if ( empty( $items_attr ) ) {
			return;
		}

		$order->update_meta_data( '_veltron_attribution', array_values( $items_attr ) );
		$order->save_meta_data();

		self::flush_order_to_ledger( $order, array_values( $items_attr ) );

		if ( function_exists( 'WC' ) && WC()->session ) {
			WC()->session->set( self::SESSION_KEY, array() );
		}
		if ( ! headers_sent() && function_exists( 'setcookie' ) ) {
			setcookie( self::COOKIE_NAME, '', time() - 3600, defined( 'COOKIEPATH' ) ? COOKIEPATH : '/', defined( 'COOKIE_DOMAIN' ) ? COOKIE_DOMAIN : '', is_ssl(), true );
		}
	}

	/**
	 * Ensure paid/completed orders capture COGS snapshot & write to attribution SQL ledger.
	 */
	public static function on_order_paid( int $order_id ): void {
		try {
			$order = wc_get_order( $order_id );
			if ( ! ( $order instanceof \WC_Order ) ) {
				return;
			}
			$fcfg = self::get_finance_config();
			if ( 'yes' === ( $fcfg['auto_snapshot_cogs'] ?? 'yes' ) ) {
				self::snapshot_order_cogs_and_profit( $order, false );
			}
			$meta = $order->get_meta( '_veltron_attribution', true );
			if ( is_array( $meta ) && ! empty( $meta ) ) {
				self::flush_order_to_ledger( $order, $meta );
			}
			self::invalidate_analytics_caches();
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Revenue_Attribution::on_order_paid' );
			}
		}
	}

	/**
	 * Directly attribute an order to a Veltron conversion module (e.g. Abandoned Cart Recovery).
	 *
	 * @param \WC_Order $order      WooCommerce order.
	 * @param string    $source     Module source key from get_source_labels().
	 * @param float     $amount     Optional override amount (defaults to order total).
	 * @param int       $product_id Optional product ID.
	 */
	public static function attribute_order( \WC_Order $order, string $source, float $amount = 0.0, int $product_id = 0 ): void {
		$allowed = self::get_source_labels();
		$src     = sanitize_key( $source );
		if ( ! isset( $allowed[ $src ] ) ) {
			return;
		}
		$amt = $amount > 0 ? $amount : (float) $order->get_total();
		if ( $amt <= 0 ) {
			return;
		}
		$row    = array(
			'source'     => $src,
			'product_id' => max( 0, $product_id ),
			'amount'     => round( $amt, 4 ),
		);
		$meta   = $order->get_meta( '_veltron_attribution', true );
		$meta   = is_array( $meta ) ? $meta : array();
		$meta[] = $row;
		$order->update_meta_data( '_veltron_attribution', $meta );
		$order->save();
		self::flush_order_to_ledger( $order, array( $row ) );
	}

	/**
	 * Persist order attribution entries directly into indexed SQL ledger.
	 *
	 * @param \WC_Order                        $order Order object.
	 * @param array<int, array<string, mixed>> $rows  Attribution items.
	 */
	public static function flush_order_to_ledger( \WC_Order $order, array $rows ): void {
		self::maybe_install_schema();
		global $wpdb;
		$table    = self::table_name();
		$order_id = (int) $order->get_id();
		$currency = (string) $order->get_currency();
		$user_id  = (int) $order->get_user_id();
		$created  = current_time( 'mysql' );
		$allowed  = self::get_source_labels();

		foreach ( $rows as $row ) {
			$src = sanitize_key( (string) ( $row['source'] ?? '' ) );
			if ( ! isset( $allowed[ $src ] ) ) {
				continue;
			}
			$pid = absint( $row['product_id'] ?? 0 );
			$amt = max( 0.0, round( (float) ( $row['amount'] ?? 0 ), 4 ) );
			if ( $amt <= 0 ) {
				continue;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					"INSERT INTO {$table} (order_id, source, product_id, amount, currency, user_id, created_at)
					VALUES (%d, %s, %d, %f, %s, %d, %s)
					ON DUPLICATE KEY UPDATE amount = VALUES(amount), currency = VALUES(currency)",
					$order_id,
					$src,
					$pid,
					$amt,
					$currency,
					$user_id,
					$created
				)
			);
		}
		self::invalidate_analytics_caches();
	}

	/* =========================================================================
	   COST OF GOODS (COGS) RESOLUTION, EDITOR FIELDS & ORDER SNAPSHOTS
	   ========================================================================= */

	/**
	 * Resolve unit Cost of Goods (COGS) for a product or variation with seamless migration fallbacks.
	 *
	 * Priority:
	 * 1. `_veltron_cogs` on exact variation/product
	 * 2. Legacy plugin meta (`_wc_cog_cost`, `_alg_wc_cog_cost`, `_cogs_value`) on exact product
	 * 3. Parent variable product `_veltron_cogs` or legacy meta (when variation is blank)
	 * 4. Optional `default_cogs_pct` fallback (strictly marked `source = 'estimated'`)
	 *
	 * @param \WC_Product $product       WooCommerce product or variation.
	 * @param float|null  $sale_unit_ref Optional actual sold unit price (ex tax) for estimated % fallback.
	 * @return array{cost:float,source:string}
	 */
	public static function resolve_product_cogs( \WC_Product $product, ?float $sale_unit_ref = null ): array {
		$pid = (int) $product->get_id();
		$raw = get_post_meta( $pid, self::META_COGS, true );
		if ( '' !== $raw && is_numeric( $raw ) && (float) $raw >= 0 ) {
			return array( 'cost' => round( (float) $raw, 4 ), 'source' => 'exact' );
		}

		foreach ( array( '_wc_cog_cost', '_alg_wc_cog_cost', '_cogs_value' ) as $legacy_k ) {
			$lv = get_post_meta( $pid, $legacy_k, true );
			if ( '' !== $lv && is_numeric( $lv ) && (float) $lv >= 0 ) {
				return array( 'cost' => round( (float) $lv, 4 ), 'source' => 'migrated' );
			}
		}

		if ( $product->is_type( 'variation' ) ) {
			$parent_id = (int) $product->get_parent_id();
			if ( $parent_id > 0 ) {
				$pv = get_post_meta( $parent_id, self::META_COGS, true );
				if ( '' !== $pv && is_numeric( $pv ) && (float) $pv >= 0 ) {
					return array( 'cost' => round( (float) $pv, 4 ), 'source' => 'parent' );
				}
				foreach ( array( '_wc_cog_cost', '_alg_wc_cog_cost', '_cogs_value' ) as $legacy_k ) {
					$plv = get_post_meta( $parent_id, $legacy_k, true );
					if ( '' !== $plv && is_numeric( $plv ) && (float) $plv >= 0 ) {
						return array( 'cost' => round( (float) $plv, 4 ), 'source' => 'migrated' );
					}
				}
			}
		}

		$fcfg    = self::get_finance_config();
		$def_pct = max( 0.0, min( 100.0, (float) ( $fcfg['default_cogs_pct'] ?? 0.0 ) ) );
		if ( $def_pct > 0 ) {
			$ref_price = null !== $sale_unit_ref ? $sale_unit_ref : (float) $product->get_price();
			if ( $ref_price > 0 ) {
				return array(
					'cost'   => round( $ref_price * ( $def_pct / 100.0 ), 4 ),
					'source' => 'estimated',
				);
			}
		}

		return array( 'cost' => 0.0, 'source' => 'missing' );
	}

	/**
	 * Calculate comprehensive order-level financial P&L metrics without modifying DB state.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 * @return array<string, mixed>
	 */
	public static function calculate_order_financials( \WC_Order $order ): array {
		$fcfg             = self::get_finance_config();
		$ex_tax           = 'yes' === ( $fcfg['exclude_tax_from_rev'] ?? 'yes' );
		$gw_pct           = max( 0.0, (float) ( $fcfg['gateway_fee_pct'] ?? 0.0 ) );
		$gw_fix           = max( 0.0, (float) ( $fcfg['gateway_fee_fixed'] ?? 0.0 ) );
		$pack_cost        = max( 0.0, (float) ( $fcfg['packaging_cost_order'] ?? 0.0 ) );
		$ship_mode        = (string) ( $fcfg['shipping_cost_mode'] ?? 'charged' );
		$ship_fixed       = max( 0.0, (float) ( $fcfg['shipping_fixed_cost'] ?? 0.0 ) );
		$ship_pct_charged = max( 0.0, (float) ( $fcfg['shipping_pct_of_charged'] ?? 100.0 ) );

		$gross_items   = 0.0; // Subtotal before coupons.
		$net_items     = 0.0; // Line totals after item discounts (ex tax).
		$item_discounts = 0.0;
		$total_cogs    = 0.0;
		$exact_cogs    = 0.0;
		$est_cogs      = 0.0;
		$missing_items = 0;
		$units_sold    = 0;
		$items_detail  = array();

		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
				continue;
			}
			$qty = max( 1, (int) $item->get_quantity() );
			$ref_qty = abs( (int) $order->get_qty_refunded_for_item( $item_id ) );
			$net_qty = max( 0, $qty - $ref_qty );

			$line_sub   = max( 0.0, (float) $item->get_subtotal() );
			$line_tot   = max( 0.0, (float) $item->get_total() );
			$line_ref   = max( 0.0, (float) $order->get_total_refunded_for_item( $item_id ) );
			$line_net_after_ref = max( 0.0, $line_tot - $line_ref );

			$gross_items    += $line_sub;
			$item_discounts += max( 0.0, $line_sub - $line_tot );
			$net_items      += $line_net_after_ref;
			$units_sold     += $net_qty;

			$unit_cogs = 0.0;
			$src       = 'missing';

			// Prefer locked historical COGS snapshot on the order item.
			$snap = $item->get_meta( self::ITEM_META_COGS, true );
			if ( '' !== $snap && is_numeric( $snap ) && (float) $snap >= 0 ) {
				$unit_cogs = (float) $snap;
				$src       = 'exact';
			} else {
				$prod = $item->get_product();
				if ( $prod instanceof \WC_Product ) {
					$unit_sale = $qty > 0 ? ( $line_tot / $qty ) : 0.0;
					$res       = self::resolve_product_cogs( $prod, $unit_sale );
					$unit_cogs = $res['cost'];
					$src       = $res['source'];
				}
			}

			$line_cogs = round( $unit_cogs * $net_qty, 4 );
			$total_cogs += $line_cogs;
			if ( 'exact' === $src || 'parent' === $src || 'migrated' === $src ) {
				$exact_cogs += $line_cogs;
			} elseif ( 'estimated' === $src ) {
				$est_cogs += $line_cogs;
			} else {
				$missing_items++;
			}

			$items_detail[] = array(
				'item_id'    => (int) $item_id,
				'product_id' => (int) $item->get_product_id(),
				'var_id'     => (int) $item->get_variation_id(),
				'name'       => (string) $item->get_name(),
				'qty'        => $qty,
				'net_qty'    => $net_qty,
				'gross'      => $line_sub,
				'discount'   => max( 0.0, $line_sub - $line_tot ),
				'refunded'   => $line_ref,
				'net_rev'    => $line_net_after_ref,
				'unit_cogs'  => $unit_cogs,
				'cogs'       => $line_cogs,
				'cogs_src'   => $src,
				'profit'     => $line_net_after_ref - $line_cogs,
			);
		}

		$order_total    = max( 0.0, (float) $order->get_total() );
		$order_refunded = max( 0.0, (float) $order->get_total_refunded() );
		$taxes_total    = max( 0.0, (float) $order->get_total_tax() - (float) $order->get_total_tax_refunded() );
		$ship_charged   = max( 0.0, (float) $order->get_shipping_total() - (float) $order->get_total_shipping_refunded() );
		$fees_charged   = max( 0.0, (float) $order->get_total_fees() );

		$gross_sales  = $gross_items + $ship_charged + $fees_charged + ( $ex_tax ? 0.0 : $taxes_total );
		$net_revenue  = max( 0.0, $order_total - $order_refunded - ( $ex_tax ? $taxes_total : 0.0 ) );

		// Actual Shipping Outflow.
		if ( 'fixed' === $ship_mode ) {
			$ship_actual = $ship_charged > 0 || $units_sold > 0 ? $ship_fixed : 0.0;
		} elseif ( 'pct_of_charged' === $ship_mode ) {
			$ship_actual = round( $ship_charged * ( $ship_pct_charged / 100.0 ), 4 );
		} else {
			$ship_actual = $ship_charged;
		}

		// Payment Gateway Fee based on captured gross charge (after refund adjustment).
		$captured_gross = max( 0.0, $order_total - $order_refunded );
		$gateway_fee    = $captured_gross > 0 ? round( ( $captured_gross * ( $gw_pct / 100.0 ) ) + $gw_fix, 4 ) : 0.0;
		$packaging_fee  = $units_sold > 0 ? $pack_cost : 0.0;

		// Product Gross Profit = Product & Fee revenue (excluding shipping charged) minus COGS.
		$product_net_rev = max( 0.0, $net_revenue - $ship_charged );
		$gross_profit    = $product_net_rev - $total_cogs;
		$gross_margin    = $product_net_rev > 0 ? round( ( $gross_profit / $product_net_rev ) * 100, 1 ) : 0.0;

		// True Net Profit = Net Revenue (incl shipping charged) - COGS - Actual Shipping Cost - Gateway Fee - Packaging.
		$net_profit = $net_revenue - $total_cogs - $ship_actual - $gateway_fee - $packaging_fee;
		$net_margin = $net_revenue > 0 ? round( ( $net_profit / $net_revenue ) * 100, 1 ) : 0.0;

		return array(
			'order_id'       => (int) $order->get_id(),
			'units_sold'     => $units_sold,
			'gross_sales'    => round( $gross_sales, 2 ),
			'discounts'      => round( $item_discounts, 2 ),
			'refunded'       => round( $order_refunded, 2 ),
			'taxes'          => round( $taxes_total, 2 ),
			'ship_charged'   => round( $ship_charged, 2 ),
			'ship_actual'    => round( $ship_actual, 2 ),
			'net_revenue'    => round( $net_revenue, 2 ),
			'product_net'    => round( $product_net_rev, 2 ),
			'total_cogs'     => round( $total_cogs, 2 ),
			'exact_cogs'     => round( $exact_cogs, 2 ),
			'est_cogs'       => round( $est_cogs, 2 ),
			'missing_items'  => $missing_items,
			'gateway_fee'    => round( $gateway_fee, 2 ),
			'packaging_fee'  => round( $packaging_fee, 2 ),
			'gross_profit'   => round( $gross_profit, 2 ),
			'gross_margin'   => $gross_margin,
			'net_profit'     => round( $net_profit, 2 ),
			'net_margin'     => $net_margin,
			'items'          => $items_detail,
		);
	}

	/**
	 * Snapshot exact product COGS onto each order item and cache summary profit meta on the order.
	 */
	public static function snapshot_order_cogs_and_profit( \WC_Order $order, bool $overwrite = false ): array {
		$changed = false;
		foreach ( $order->get_items() as $item ) {
			if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
				continue;
			}
			$existing = $item->get_meta( self::ITEM_META_COGS, true );
			if ( ! $overwrite && '' !== $existing && is_numeric( $existing ) ) {
				continue;
			}
			$prod = $item->get_product();
			if ( ! ( $prod instanceof \WC_Product ) ) {
				continue;
			}
			$qty       = max( 1, (int) $item->get_quantity() );
			$unit_sale = (float) $item->get_total() / $qty;
			$res       = self::resolve_product_cogs( $prod, $unit_sale );
			if ( 'missing' !== $res['source'] ) {
				$item->update_meta_data( self::ITEM_META_COGS, (string) round( (float) $res['cost'], 4 ) );
				$item->save_meta_data();
				$changed = true;
			}
		}

		$fin = self::calculate_order_financials( $order );
		$order->update_meta_data( self::ORDER_META_COGS, (string) $fin['total_cogs'] );
		$order->update_meta_data( self::ORDER_META_PROFIT, (string) $fin['net_profit'] );
		$order->update_meta_data( self::ORDER_META_MARGIN, (string) $fin['net_margin'] );
		if ( $changed || $overwrite || '' === (string) $order->get_meta( self::ORDER_META_PROFIT, true ) ) {
			$order->save_meta_data();
		}
		return $fin;
	}

	/**
	 * WooCommerce Product Pricing Panel: COGS Field + Live Margin Calculator.
	 */
	public static function render_product_cogs_field(): void {
		global $post;
		if ( ! $post ) {
			return;
		}
		$val = get_post_meta( $post->ID, self::META_COGS, true );
		if ( '' === $val ) {
			foreach ( array( '_wc_cog_cost', '_alg_wc_cog_cost' ) as $lk ) {
				$lv = get_post_meta( $post->ID, $lk, true );
				if ( '' !== $lv && is_numeric( $lv ) ) {
					$val = $lv;
					break;
				}
			}
		}
		$cur_sym = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';
		echo '<div class="options_group wsp-cogs-editor-group">';
		woocommerce_wp_text_input(
			array(
				'id'                => self::META_COGS,
				'value'             => is_numeric( $val ) ? wc_format_localized_price( $val ) : '',
				'label'             => sprintf(
					/* translators: %s: currency symbol */
					__( 'Cost of Goods / COGS (%s)', 'wsp-elementor-product' ),
					$cur_sym
				),
				'data_type'         => 'price',
				'desc_tip'          => true,
				'description'       => __( 'Your unit purchase/manufacturing cost for this product. Used by Veltron Profit & ROI Studio to compute true Net Profit, Gross Margin%, and Inventory Valuation.', 'wsp-elementor-product' ),
				'custom_attributes' => array( 'data-wsp-cogs-input' => '1' ),
			)
		);
		echo '<p class="form-field wsp-cogs-live-readout" id="wsp_cogs_live_readout" style="margin-top:-6px;color:#0f766e;font-size:12px;font-weight:600;"></p>';
		?>
		<script>
		(function(){
			var cInp = document.getElementById('<?php echo esc_js( self::META_COGS ); ?>');
			var out  = document.getElementById('wsp_cogs_live_readout');
			if (!cInp || !out) return;
			function parseP(v){ return parseFloat(String(v || '').replace(',', '.')) || 0; }
			function refresh(){
				var reg  = parseP((document.getElementById('_regular_price') || {}).value);
				var sale = parseP((document.getElementById('_sale_price') || {}).value);
				var price = sale > 0 ? sale : reg;
				var cost  = parseP(cInp.value);
				if (price > 0 && cost > 0) {
					var profit = price - cost;
					var margin = (profit / price) * 100;
					var markup = (profit / cost) * 100;
					out.style.color = profit >= 0 ? '#047857' : '#b91c1c';
					out.textContent = 'Veltron Live Margin: ' + profit.toFixed(2) + ' <?php echo esc_js( $cur_sym ); ?> | Margin: ' + margin.toFixed(1) + '% | Markup: ' + markup.toFixed(1) + '% | Max Break-Even Discount: ' + Math.max(0, margin).toFixed(1) + '%';
				} else {
					out.textContent = '';
				}
			}
			['input', 'change'].forEach(function(ev){
				cInp.addEventListener(ev, refresh);
				var rp = document.getElementById('_regular_price');
				var sp = document.getElementById('_sale_price');
				if (rp) rp.addEventListener(ev, refresh);
				if (sp) sp.addEventListener(ev, refresh);
			});
			refresh();
		})();
		</script>
		<?php
		echo '</div>';
	}

	/**
	 * Save Product COGS meta field cleanly.
	 */
	public static function save_product_cogs_field( int $post_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST[ self::META_COGS ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = trim( sanitize_text_field( wp_unslash( (string) $_POST[ self::META_COGS ] ) ) );
		if ( '' === $raw ) {
			delete_post_meta( $post_id, self::META_COGS );
		} else {
			$num = (float) wc_format_decimal( $raw );
			update_post_meta( $post_id, self::META_COGS, (string) max( 0.0, round( $num, 4 ) ) );
		}
		self::invalidate_analytics_caches();
	}

	/**
	 * WooCommerce Variation Pricing Field: Per-Variation Cost of Goods (COGS).
	 *
	 * @param int                  $loop           Loop index.
	 * @param array<string, mixed> $variation_data Variation meta data.
	 * @param \WP_Post             $variation      Variation post object.
	 */
	public static function render_variation_cogs_field( int $loop, array $variation_data, \WP_Post $variation ): void {
		unset( $variation_data );
		$val       = get_post_meta( $variation->ID, self::META_COGS, true );
		$parent_id = (int) $variation->post_parent;
		$par_val   = $parent_id > 0 ? get_post_meta( $parent_id, self::META_COGS, true ) : '';
		$cur_sym   = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '$';
		woocommerce_wp_text_input(
			array(
				'id'            => self::META_COGS . '[' . $loop . ']',
				'name'          => 'wsp_var_cogs[' . $loop . ']',
				'value'         => is_numeric( $val ) ? wc_format_localized_price( $val ) : '',
				'label'         => sprintf( __( 'Cost of Goods (%s)', 'wsp-elementor-product' ), $cur_sym ),
				'placeholder'   => is_numeric( $par_val ) ? sprintf( __( 'Parent: %s', 'wsp-elementor-product' ), wc_format_localized_price( $par_val ) ) : '',
				'data_type'     => 'price',
				'wrapper_class' => 'form-row form-row-first',
			)
		);
	}

	/**
	 * Save Variation COGS meta field.
	 */
	public static function save_variation_cogs_field( int $variation_id, int $loop ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! isset( $_POST['wsp_var_cogs'][ $loop ] ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = trim( sanitize_text_field( wp_unslash( (string) $_POST['wsp_var_cogs'][ $loop ] ) ) );
		if ( '' === $raw ) {
			delete_post_meta( $variation_id, self::META_COGS );
		} else {
			$num = (float) wc_format_decimal( $raw );
			update_post_meta( $variation_id, self::META_COGS, (string) max( 0.0, round( $num, 4 ) ) );
		}
		self::invalidate_analytics_caches();
	}

	/* =========================================================================
	   ORDERS TABLE NET PROFIT COLUMN (HPOS + LEGACY) & SINGLE ORDER META BOX
	   ========================================================================= */

	/**
	 * Add Net Profit column to WooCommerce Orders list table.
	 *
	 * @param array<string, string> $columns Columns map.
	 * @return array<string, string>
	 */
	public static function add_order_profit_column( array $columns ): array {
		$out = array();
		$ins = false;
		foreach ( $columns as $k => $v ) {
			$out[ $k ] = $v;
			if ( 'order_total' === $k ) {
				$out['wsp_net_profit'] = __( 'Net Profit / Margin', 'wsp-elementor-product' );
				$ins = true;
			}
		}
		if ( ! $ins ) {
			$out['wsp_net_profit'] = __( 'Net Profit / Margin', 'wsp-elementor-product' );
		}
		return $out;
	}

	/**
	 * Render Net Profit cell in Legacy Orders table.
	 */
	public static function render_order_profit_column_legacy( string $column, int $post_id ): void {
		if ( 'wsp_net_profit' !== $column ) {
			return;
		}
		$order = wc_get_order( $post_id );
		if ( $order instanceof \WC_Order ) {
			self::echo_order_profit_pill( $order );
		}
	}

	/**
	 * Render Net Profit cell in HPOS Orders table.
	 *
	 * @param string    $column Column key.
	 * @param \WC_Order $order  Order object.
	 */
	public static function render_order_profit_column_hpos( string $column, $order ): void {
		if ( 'wsp_net_profit' !== $column ) {
			return;
		}
		if ( $order instanceof \WC_Order ) {
			self::echo_order_profit_pill( $order );
		}
	}

	/**
	 * Output formatted profit & margin pill for an order row.
	 */
	private static function echo_order_profit_pill( \WC_Order $order ): void {
		$fin    = self::calculate_order_financials( $order );
		$profit = (float) $fin['net_profit'];
		$margin = (float) $fin['net_margin'];
		$bg     = $profit > 0 ? '#ecfdf5' : ( $profit < 0 ? '#fef2f2' : '#f1f5f9' );
		$fg     = $profit > 0 ? '#065f46' : ( $profit < 0 ? '#991b1b' : '#475569' );
		$sign   = $profit > 0 ? '+' : '';
		echo '<span style="display:inline-flex;align-items:center;gap:5px;padding:3px 8px;border-radius:999px;background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . ';font-weight:700;font-size:12px;white-space:nowrap;">';
		echo esc_html( $sign ) . wp_kses_post( wc_price( $profit, array( 'currency' => $order->get_currency() ) ) );
		echo ' <small style="opacity:.8;">(' . esc_html( number_format_i18n( $margin, 1 ) ) . '%)</small>';
		echo '</span>';
		if ( (int) $fin['missing_items'] > 0 && (float) $fin['total_cogs'] <= 0 ) {
			echo '<div style="font-size:10.5px;color:#b45309;margin-top:2px;">' . esc_html__( 'COGS missing', 'wsp-elementor-product' ) . '</div>';
		}
	}

	/**
	 * Register Order Profit Breakdown Meta Box for both Legacy & HPOS Order Screens.
	 */
	public static function register_order_profit_metabox(): void {
		$screens = array( 'shop_order' );
		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$hpos_id = wc_get_page_screen_id( 'shop-order' );
			if ( is_string( $hpos_id ) && '' !== $hpos_id ) {
				$screens[] = $hpos_id;
			}
		}
		foreach ( array_unique( $screens ) as $scr ) {
			add_meta_box(
				'wsp-order-profit-box',
				__( 'Veltron Profit, COGS & Margin Breakdown', 'wsp-elementor-product' ),
				array( __CLASS__, 'render_order_profit_metabox' ),
				$scr,
				'side',
				'high'
			);
		}
	}

	/**
	 * Render Order Profit Meta Box content.
	 *
	 * @param \WP_Post|\WC_Order $post_or_order Post or Order object.
	 */
	public static function render_order_profit_metabox( $post_or_order ): void {
		$order = $post_or_order instanceof \WC_Order ? $post_or_order : wc_get_order( is_object( $post_or_order ) ? (int) $post_or_order->ID : 0 );
		if ( ! ( $order instanceof \WC_Order ) ) {
			return;
		}
		$fin = self::calculate_order_financials( $order );
		$cur = $order->get_currency();
		?>
		<div style="font-size:12.5px;line-height:1.6;">
			<div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid #f1f5f9;">
				<span><?php esc_html_e( 'Net Revenue (ex tax)', 'wsp-elementor-product' ); ?></span>
				<strong><?php echo wp_kses_post( wc_price( $fin['net_revenue'], array( 'currency' => $cur ) ) ); ?></strong>
			</div>
			<div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid #f1f5f9;color:#b91c1c;">
				<span><?php esc_html_e( 'Product COGS', 'wsp-elementor-product' ); ?></span>
				<strong>-<?php echo wp_kses_post( wc_price( $fin['total_cogs'], array( 'currency' => $cur ) ) ); ?></strong>
			</div>
			<div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid #f1f5f9;color:#64748b;">
				<span><?php esc_html_e( 'Shipping Cost', 'wsp-elementor-product' ); ?></span>
				<span>-<?php echo wp_kses_post( wc_price( $fin['ship_actual'], array( 'currency' => $cur ) ) ); ?></span>
			</div>
			<div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid #f1f5f9;color:#64748b;">
				<span><?php esc_html_e( 'Gateway Fee', 'wsp-elementor-product' ); ?></span>
				<span>-<?php echo wp_kses_post( wc_price( $fin['gateway_fee'], array( 'currency' => $cur ) ) ); ?></span>
			</div>
			<?php if ( $fin['packaging_fee'] > 0 ) : ?>
				<div style="display:flex;justify-content:space-between;padding:4px 0;border-bottom:1px solid #f1f5f9;color:#64748b;">
					<span><?php esc_html_e( 'Packaging Overhead', 'wsp-elementor-product' ); ?></span>
					<span>-<?php echo wp_kses_post( wc_price( $fin['packaging_fee'], array( 'currency' => $cur ) ) ); ?></span>
				</div>
			<?php endif; ?>
			<div style="display:flex;justify-content:space-between;padding:8px 0 4px;font-size:14px;color:<?php echo $fin['net_profit'] >= 0 ? '#047857' : '#b91c1c'; ?>;">
				<strong><?php esc_html_e( 'True Net Profit', 'wsp-elementor-product' ); ?></strong>
				<strong><?php echo wp_kses_post( wc_price( $fin['net_profit'], array( 'currency' => $cur ) ) ); ?> (<?php echo esc_html( (string) $fin['net_margin'] ); ?>%)</strong>
			</div>
			<?php if ( (int) $fin['missing_items'] > 0 ) : ?>
				<p style="margin:6px 0 0;color:#b45309;font-size:11.5px;">
					<?php
					printf(
						/* translators: %d: items count missing cost */
						esc_html__( '%d item(s) in this order have no COGS set yet.', 'wsp-elementor-product' ),
						(int) $fin['missing_items']
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	/* =========================================================================
	   FULL STORE P&L, PRODUCT/CATEGORY/COUPON/CUSTOMER & AD SPEND ANALYTICS
	   ========================================================================= */

	/**
	 * Resolve normalized date bounds from range preset or custom dates.
	 *
	 * @return array{range:string,from:string,to:string,days:int,prev_from:string,prev_to:string}
	 */
	public static function resolve_date_window( string $range = '30d', string $custom_from = '', string $custom_to = '' ): array {
		$today = current_time( 'Y-m-d' );
		$range = sanitize_key( $range );
		if ( ! in_array( $range, array( 'today', '7d', '30d', '90d', 'ytd', 'all', 'custom' ), true ) ) {
			$range = '30d';
		}

		$to = $today;
		if ( 'today' === $range ) {
			$from = $today;
		} elseif ( '7d' === $range ) {
			$from = gmdate( 'Y-m-d', strtotime( $today . ' -6 days' ) );
		} elseif ( '90d' === $range ) {
			$from = gmdate( 'Y-m-d', strtotime( $today . ' -89 days' ) );
		} elseif ( 'ytd' === $range ) {
			$from = substr( $today, 0, 4 ) . '-01-01';
		} elseif ( 'all' === $range ) {
			$from = '2000-01-01';
		} elseif ( 'custom' === $range && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_from ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $custom_to ) ) {
			$from = $custom_from <= $custom_to ? $custom_from : $custom_to;
			$to   = $custom_from <= $custom_to ? $custom_to : $custom_from;
		} else {
			$range = '30d';
			$from  = gmdate( 'Y-m-d', strtotime( $today . ' -29 days' ) );
		}

		$ts_from = strtotime( $from . ' 00:00:00' );
		$ts_to   = strtotime( $to . ' 23:59:59' );
		$days    = max( 1, (int) round( ( $ts_to - $ts_from ) / DAY_IN_SECONDS ) );

		$prev_to   = 'all' === $range ? '' : gmdate( 'Y-m-d', $ts_from - DAY_IN_SECONDS );
		$prev_from = 'all' === $range ? '' : gmdate( 'Y-m-d', strtotime( $prev_to . ' -' . ( $days - 1 ) . ' days' ) );

		return array(
			'range'     => $range,
			'from'      => $from,
			'to'        => $to,
			'days'      => $days,
			'prev_from' => $prev_from,
			'prev_to'   => $prev_to,
		);
	}

	/**
	 * Query Ad Spend ledger totals grouped by channel & daily for a date window.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_ad_spend_window( string $from_ymd, string $to_ymd ): array {
		self::maybe_install_schema();
		global $wpdb;
		$table = self::ad_spend_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, channel, campaign_name, spend_amount, clicks, impressions, spend_date, notes
				FROM {$table}
				WHERE spend_date >= %s AND spend_date <= %s
				ORDER BY spend_date DESC, id DESC",
				$from_ymd,
				$to_ymd
			),
			ARRAY_A
		);

		$total_spend = 0.0;
		$by_channel  = array();
		$by_day      = array();
		$channels    = self::get_ad_channels();

		foreach ( (array) $rows as $r ) {
			$ch   = (string) ( $r['channel'] ?? 'other' );
			$amt  = (float) ( $r['spend_amount'] ?? 0 );
			$clk  = (int) ( $r['clicks'] ?? 0 );
			$imp  = (int) ( $r['impressions'] ?? 0 );
			$dt   = (string) ( $r['spend_date'] ?? '' );
			$total_spend += $amt;

			if ( ! isset( $by_channel[ $ch ] ) ) {
				$by_channel[ $ch ] = array(
					'channel'     => $ch,
					'label'       => $channels[ $ch ] ?? $ch,
					'spend'       => 0.0,
					'clicks'      => 0,
					'impressions' => 0,
					'campaigns'   => 0,
				);
			}
			$by_channel[ $ch ]['spend']       += $amt;
			$by_channel[ $ch ]['clicks']      += $clk;
			$by_channel[ $ch ]['impressions'] += $imp;
			$by_channel[ $ch ]['campaigns']++;

			if ( '' !== $dt ) {
				$by_day[ $dt ] = ( $by_day[ $dt ] ?? 0.0 ) + $amt;
			}
		}

		uasort(
			$by_channel,
			static function ( $a, $b ): int {
				return $b['spend'] <=> $a['spend'];
			}
		);

		return array(
			'total_spend' => round( $total_spend, 2 ),
			'by_channel'  => array_values( $by_channel ),
			'by_day'      => $by_day,
			'entries'     => is_array( $rows ) ? $rows : array(),
		);
	}

	/**
	 * Aggregate full WooCommerce P&L, Products, Categories, Coupons, Daily Series & Customers
	 * for a date window (HPOS + Legacy safe, cached).
	 *
	 * @return array<string, mixed>
	 */
	public static function compute_period_analytics( string $from_ymd, string $to_ymd, bool $include_details = true ): array {
		$ver       = (int) get_option( 'wsp_pnl_cache_ver', 1 );
		$cache_key = 'wsp_pnl_v' . $ver . '_' . md5( $from_ymd . ':' . $to_ymd . ':' . ( $include_details ? '1' : '0' ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$fcfg     = self::get_finance_config();
		$statuses = array_values( array_filter( array_map( 'sanitize_key', (array) ( $fcfg['counted_statuses'] ?? array( 'wc-processing', 'wc-completed' ) ) ) ) );
		if ( empty( $statuses ) ) {
			$statuses = array( 'wc-processing', 'wc-completed' );
		}

		$orders = array();
		if ( function_exists( 'wc_get_orders' ) ) {
			$args = array(
				'type'         => 'shop_order',
				'status'       => $statuses,
				'limit'        => -1,
				'date_created' => $from_ymd . '...' . $to_ymd,
				'orderby'      => 'date',
				'order'        => 'ASC',
			);
			$orders = wc_get_orders( $args );
		}

		$ad_data     = self::get_ad_spend_window( $from_ymd, $to_ymd );
		$total_ads   = (float) $ad_data['total_spend'];

		$pnl = array(
			'orders_count'       => 0,
			'units_sold'         => 0,
			'gross_sales'        => 0.0,
			'discounts'          => 0.0,
			'refunds'            => 0.0,
			'refund_orders'      => 0,
			'taxes'              => 0.0,
			'shipping_charged'   => 0.0,
			'shipping_actual'    => 0.0,
			'net_revenue'        => 0.0,
			'product_net'        => 0.0,
			'total_cogs'         => 0.0,
			'exact_cogs'         => 0.0,
			'est_cogs'           => 0.0,
			'missing_cogs_lines' => 0,
			'gateway_fees'       => 0.0,
			'packaging_cost'     => 0.0,
			'ad_spend'           => $total_ads,
			'gross_profit'       => 0.0,
			'gross_margin_pct'   => 0.0,
			'net_profit'         => 0.0,
			'net_margin_pct'     => 0.0,
			'aov'                => 0.0,
			'profit_per_order'   => 0.0,
			'cogs_coverage_pct'  => 100.0,
			'break_even_roas'    => 0.0,
			'mer'                => 0.0,
			'blended_roas'       => 0.0,
			'poas'               => 0.0,
			'new_cust_orders'    => 0,
			'ret_cust_orders'    => 0,
			'new_cust_rev'       => 0.0,
			'ret_cust_rev'       => 0.0,
			'cac'                => 0.0,
		);

		$daily      = array();
		$products   = array();
		$categories = array();
		$coupons    = array();
		$customers  = array();
		$seen_cust_prior = array();
		$now_ts     = current_time( 'timestamp' );

		foreach ( (array) $orders as $order ) {
			if ( ! ( $order instanceof \WC_Order ) ) {
				continue;
			}
			$fin = self::calculate_order_financials( $order );
			$pnl['orders_count']++;
			$pnl['units_sold']         += (int) $fin['units_sold'];
			$pnl['gross_sales']        += (float) $fin['gross_sales'];
			$pnl['discounts']          += (float) $fin['discounts'];
			$pnl['refunds']            += (float) $fin['refunded'];
			if ( (float) $fin['refunded'] > 0 ) {
				$pnl['refund_orders']++;
			}
			$pnl['taxes']              += (float) $fin['taxes'];
			$pnl['shipping_charged']   += (float) $fin['ship_charged'];
			$pnl['shipping_actual']    += (float) $fin['ship_actual'];
			$pnl['net_revenue']        += (float) $fin['net_revenue'];
			$pnl['product_net']        += (float) $fin['product_net'];
			$pnl['total_cogs']         += (float) $fin['total_cogs'];
			$pnl['exact_cogs']         += (float) $fin['exact_cogs'];
			$pnl['est_cogs']           += (float) $fin['est_cogs'];
			$pnl['missing_cogs_lines'] += (int) $fin['missing_items'];
			$pnl['gateway_fees']       += (float) $fin['gateway_fee'];
			$pnl['packaging_cost']     += (float) $fin['packaging_fee'];
			$pnl['gross_profit']       += (float) $fin['gross_profit'];

			// Customer New vs Returning & CLV tracking.
			$email_key = strtolower( trim( (string) $order->get_billing_email() ) );
			$uid_key   = (int) $order->get_user_id();
			$c_key     = '' !== $email_key ? $email_key : ( $uid_key > 0 ? 'uid:' . $uid_key : 'order:' . $order->get_id() );
			$is_returning = false;
			if ( isset( $seen_cust_prior[ $c_key ] ) ) {
				$is_returning = true;
			} else {
				// Check if customer had an order before $from_ymd.
				if ( '' !== $email_key && function_exists( 'wc_get_orders' ) ) {
					$prior = wc_get_orders(
						array(
							'type'         => 'shop_order',
							'status'       => $statuses,
							'billing_email'=> $email_key,
							'date_created' => '<' . $from_ymd,
							'limit'        => 1,
							'return'       => 'ids',
						)
					);
					$is_returning = ! empty( $prior );
				}
				$seen_cust_prior[ $c_key ] = true;
			}

			if ( $is_returning ) {
				$pnl['ret_cust_orders']++;
				$pnl['ret_cust_rev'] += (float) $fin['net_revenue'];
			} else {
				$pnl['new_cust_orders']++;
				$pnl['new_cust_rev'] += (float) $fin['net_revenue'];
			}

			if ( ! $include_details ) {
				continue;
			}

			$d_obj = $order->get_date_created();
			$d_ymd = $d_obj ? $d_obj->date_i18n( 'Y-m-d' ) : substr( (string) $order->get_date_created(), 0, 10 );
			if ( '' !== $d_ymd ) {
				if ( ! isset( $daily[ $d_ymd ] ) ) {
					$daily[ $d_ymd ] = array(
						'date'       => $d_ymd,
						'orders'     => 0,
						'net_rev'    => 0.0,
						'cogs'       => 0.0,
						'net_profit' => 0.0,
					);
				}
				$daily[ $d_ymd ]['orders']++;
				$daily[ $d_ymd ]['net_rev']    += (float) $fin['net_revenue'];
				$daily[ $d_ymd ]['cogs']       += (float) $fin['total_cogs'];
				$daily[ $d_ymd ]['net_profit'] += (float) $fin['net_profit'];
			}

			// Aggregate Customer Ledger for CLV & RFM.
			if ( ! isset( $customers[ $c_key ] ) ) {
				$cname = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
				$customers[ $c_key ] = array(
					'key'         => $c_key,
					'name'        => '' !== $cname ? $cname : ( '' !== $email_key ? $email_key : __( 'Guest', 'wsp-elementor-product' ) ),
					'email'       => $email_key,
					'user_id'     => $uid_key,
					'orders'      => 0,
					'units'       => 0,
					'revenue'     => 0.0,
					'net_profit'  => 0.0,
					'last_ts'     => 0,
					'last_date'   => '',
				);
			}
			$o_ts = $d_obj ? $d_obj->getTimestamp() : $now_ts;
			$customers[ $c_key ]['orders']++;
			$customers[ $c_key ]['units']      += (int) $fin['units_sold'];
			$customers[ $c_key ]['revenue']    += (float) $fin['net_revenue'];
			$customers[ $c_key ]['net_profit'] += (float) $fin['net_profit'];
			if ( $o_ts >= $customers[ $c_key ]['last_ts'] ) {
				$customers[ $c_key ]['last_ts']   = $o_ts;
				$customers[ $c_key ]['last_date'] = $d_ymd;
			}

			// Per-Product & Per-Category Aggregation.
			foreach ( $fin['items'] as $it ) {
				$pid = (int) $it['product_id'];
				if ( $pid <= 0 ) {
					continue;
				}
				if ( ! isset( $products[ $pid ] ) ) {
					$p_obj = wc_get_product( $pid );
					$products[ $pid ] = array(
						'product_id'  => $pid,
						'name'        => $p_obj ? $p_obj->get_name() : (string) $it['name'],
						'sku'         => $p_obj ? (string) $p_obj->get_sku() : '',
						'units_sold'  => 0,
						'orders_cnt'  => 0,
						'gross_sales' => 0.0,
						'discounts'   => 0.0,
						'refunded'    => 0.0,
						'net_revenue' => 0.0,
						'cogs'        => 0.0,
						'gross_profit'=> 0.0,
						'margin_pct'  => 0.0,
						'cogs_src'    => (string) $it['cogs_src'],
						'_order_seen' => array(),
					);
				}
				$products[ $pid ]['units_sold']   += (int) $it['net_qty'];
				$products[ $pid ]['gross_sales']  += (float) $it['gross'];
				$products[ $pid ]['discounts']    += (float) $it['discount'];
				$products[ $pid ]['refunded']     += (float) $it['refunded'];
				$products[ $pid ]['net_revenue']  += (float) $it['net_rev'];
				$products[ $pid ]['cogs']         += (float) $it['cogs'];
				$products[ $pid ]['gross_profit'] += (float) $it['profit'];
				if ( empty( $products[ $pid ]['_order_seen'][ $order->get_id() ] ) ) {
					$products[ $pid ]['_order_seen'][ $order->get_id() ] = true;
					$products[ $pid ]['orders_cnt']++;
				}
				if ( 'missing' === $it['cogs_src'] ) {
					$products[ $pid ]['cogs_src'] = 'missing';
				}

				$terms = get_the_terms( $pid, 'product_cat' );
				if ( is_array( $terms ) && ! empty( $terms ) ) {
					$primary_term = reset( $terms );
					if ( $primary_term instanceof \WP_Term ) {
						$tid = (int) $primary_term->term_id;
						if ( ! isset( $categories[ $tid ] ) ) {
							$categories[ $tid ] = array(
								'term_id'      => $tid,
								'name'         => $primary_term->name,
								'units_sold'   => 0,
								'net_revenue'  => 0.0,
								'cogs'         => 0.0,
								'gross_profit' => 0.0,
							);
						}
						$categories[ $tid ]['units_sold']   += (int) $it['net_qty'];
						$categories[ $tid ]['net_revenue']  += (float) $it['net_rev'];
						$categories[ $tid ]['cogs']         += (float) $it['cogs'];
						$categories[ $tid ]['gross_profit'] += (float) $it['profit'];
					}
				}
			}

			// Coupon Net Profit Impact.
			foreach ( $order->get_items( 'coupon' ) as $c_item ) {
				if ( ! ( $c_item instanceof \WC_Order_Item_Coupon ) ) {
					continue;
				}
				$code = strtoupper( (string) $c_item->get_code() );
				if ( '' === $code ) {
					continue;
				}
				if ( ! isset( $coupons[ $code ] ) ) {
					$coupons[ $code ] = array(
						'code'       => $code,
						'uses'       => 0,
						'discount'   => 0.0,
						'net_rev'    => 0.0,
						'net_profit' => 0.0,
					);
				}
				$coupons[ $code ]['uses']++;
				$coupons[ $code ]['discount']   += (float) $c_item->get_discount();
				$coupons[ $code ]['net_rev']    += (float) $fin['net_revenue'];
				$coupons[ $code ]['net_profit'] += (float) $fin['net_profit'];
			}
		}

		// Finalize P&L aggregate margins, overhead & marketing ratios.
		$pnl['net_profit'] = ( $pnl['net_revenue'] - $pnl['total_cogs'] - $pnl['shipping_actual'] - $pnl['gateway_fees'] - $pnl['packaging_cost'] - $total_ads );
		$pnl['gross_margin_pct'] = $pnl['product_net'] > 0 ? round( ( $pnl['gross_profit'] / $pnl['product_net'] ) * 100, 1 ) : 0.0;
		$pnl['net_margin_pct']   = $pnl['net_revenue'] > 0 ? round( ( $pnl['net_profit'] / $pnl['net_revenue'] ) * 100, 1 ) : 0.0;
		$pnl['aov']              = $pnl['orders_count'] > 0 ? round( $pnl['net_revenue'] / $pnl['orders_count'], 2 ) : 0.0;
		$pnl['profit_per_order'] = $pnl['orders_count'] > 0 ? round( $pnl['net_profit'] / $pnl['orders_count'], 2 ) : 0.0;
		$pnl['cogs_coverage_pct'] = $pnl['total_cogs'] > 0
			? round( ( $pnl['exact_cogs'] / $pnl['total_cogs'] ) * 100, 1 )
			: ( 0 === (int) $pnl['missing_cogs_lines'] ? 100.0 : 0.0 );

		// Contribution Margin before Ad Spend for Break-Even ROAS.
		$pre_ad_profit = $pnl['net_profit'] + $total_ads;
		$pre_ad_margin = $pnl['net_revenue'] > 0 ? ( $pre_ad_profit / $pnl['net_revenue'] ) : 0.0;
		$pnl['break_even_roas'] = $pre_ad_margin > 0.01 ? round( 1.0 / $pre_ad_margin, 2 ) : 0.0;

		if ( $total_ads > 0 ) {
			$pnl['mer']          = round( $pnl['net_revenue'] / $total_ads, 2 );
			$pnl['blended_roas'] = round( $pnl['gross_sales'] / $total_ads, 2 );
			$pnl['poas']         = round( $pre_ad_profit / $total_ads, 2 );
		}
		if ( $pnl['new_cust_orders'] > 0 && $total_ads > 0 ) {
			$pnl['cac'] = round( $total_ads / $pnl['new_cust_orders'], 2 );
		}

		// Clean & sort product rows.
		foreach ( $products as &$pr ) {
			unset( $pr['_order_seen'] );
			$pr['margin_pct'] = $pr['net_revenue'] > 0 ? round( ( $pr['gross_profit'] / $pr['net_revenue'] ) * 100, 1 ) : 0.0;
		}
		unset( $pr );
		uasort(
			$products,
			static function ( $a, $b ): int {
				return $b['gross_profit'] <=> $a['gross_profit'];
			}
		);

		foreach ( $categories as &$cat ) {
			$cat['margin_pct'] = $cat['net_revenue'] > 0 ? round( ( $cat['gross_profit'] / $cat['net_revenue'] ) * 100, 1 ) : 0.0;
		}
		unset( $cat );
		uasort(
			$categories,
			static function ( $a, $b ): int {
				return $b['gross_profit'] <=> $a['gross_profit'];
			}
		);

		uasort(
			$coupons,
			static function ( $a, $b ): int {
				return $b['net_rev'] <=> $a['net_rev'];
			}
		);

		// Compute RFM segment tags & repeat purchase rate.
		$rfm_counts = array(
			'vip'       => 0,
			'loyal'     => 0,
			'new'       => 0,
			'at_risk'   => 0,
		);
		$repeat_cust_cnt = 0;
		$total_clv_sum   = 0.0;
		foreach ( $customers as &$cust ) {
			$days_ago = max( 0, (int) floor( ( $now_ts - $cust['last_ts'] ) / DAY_IN_SECONDS ) );
			$cust['days_since'] = $days_ago;
			$total_clv_sum += $cust['revenue'];
			if ( $cust['orders'] >= 2 ) {
				$repeat_cust_cnt++;
			}
			if ( $cust['orders'] >= 3 && $days_ago <= 45 ) {
				$cust['segment'] = 'vip';
				$rfm_counts['vip']++;
			} elseif ( $cust['orders'] >= 2 && $days_ago <= 90 ) {
				$cust['segment'] = 'loyal';
				$rfm_counts['loyal']++;
			} elseif ( $days_ago > 75 ) {
				$cust['segment'] = 'at_risk';
				$rfm_counts['at_risk']++;
			} else {
				$cust['segment'] = 'new';
				$rfm_counts['new']++;
			}
		}
		unset( $cust );
		uasort(
			$customers,
			static function ( $a, $b ): int {
				return $b['revenue'] <=> $a['revenue'];
			}
		);

		// Subtract proportional daily ad spend on chart series.
		foreach ( $daily as $dy => &$drow ) {
			$d_ad = (float) ( $ad_data['by_day'][ $dy ] ?? 0.0 );
			$drow['ad_spend']    = round( $d_ad, 2 );
			$drow['net_profit']  = round( $drow['net_profit'] - $d_ad, 2 );
			$drow['net_rev']     = round( $drow['net_rev'], 2 );
			$drow['cogs']        = round( $drow['cogs'], 2 );
		}
		unset( $drow );
		ksort( $daily );

		$cust_total = count( $customers );
		$result = array(
			'from'          => $from_ymd,
			'to'            => $to_ymd,
			'pnl'           => $pnl,
			'ad_spend'      => $ad_data,
			'daily_series'  => array_values( $daily ),
			'products'      => array_values( $products ),
			'categories'    => array_values( $categories ),
			'coupons'       => array_values( $coupons ),
			'customers'     => array_values( array_slice( $customers, 0, 50 ) ),
			'customer_kpis' => array(
				'unique_customers' => $cust_total,
				'repeat_customers' => $repeat_cust_cnt,
				'repeat_rate_pct'  => $cust_total > 0 ? round( ( $repeat_cust_cnt / $cust_total ) * 100, 1 ) : 0.0,
				'avg_clv'          => $cust_total > 0 ? round( $total_clv_sum / $cust_total, 2 ) : 0.0,
				'rfm'              => $rfm_counts,
			),
		);

		set_transient( $cache_key, $result, 5 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Compute live Inventory Capital Valuation (Stock Units x COGS vs Retail Potential).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_inventory_valuation(): array {
		$cached = get_transient( 'wsp_inventory_valuation_cache' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$val = array(
			'managed_skus'    => 0,
			'total_units'     => 0,
			'cost_value'      => 0.0,
			'retail_value'    => 0.0,
			'potential_profit'=> 0.0,
			'avg_margin_pct'  => 0.0,
			'missing_cogs'    => 0,
			'total_catalog'   => 0,
		);
		if ( ! function_exists( 'wc_get_products' ) ) {
			return $val;
		}
		$pids = wc_get_products(
			array(
				'status' => 'publish',
				'limit'  => 500,
				'return' => 'ids',
			)
		);
		foreach ( (array) $pids as $pid ) {
			$p = wc_get_product( (int) $pid );
			if ( ! ( $p instanceof \WC_Product ) ) {
				continue;
			}
			$items = $p->is_type( 'variable' ) ? $p->get_children() : array( (int) $pid );
			foreach ( $items as $item_id ) {
				$obj = ( (int) $item_id === (int) $pid ) ? $p : wc_get_product( (int) $item_id );
				if ( ! ( $obj instanceof \WC_Product ) ) {
					continue;
				}
				$val['total_catalog']++;
				$res = self::resolve_product_cogs( $obj );
				if ( 'missing' === $res['source'] ) {
					$val['missing_cogs']++;
				}
				$qty = $obj->managing_stock() ? max( 0, (int) $obj->get_stock_quantity() ) : ( $obj->is_in_stock() ? 1 : 0 );
				if ( $obj->managing_stock() && $qty > 0 ) {
					$val['managed_skus']++;
					$val['total_units'] += $qty;
					$retail_u = max( 0.0, (float) $obj->get_price() );
					$cost_u   = max( 0.0, (float) $res['cost'] );
					$val['retail_value'] += ( $retail_u * $qty );
					$val['cost_value']   += ( $cost_u * $qty );
				}
			}
		}
		$val['cost_value']       = round( $val['cost_value'], 2 );
		$val['retail_value']     = round( $val['retail_value'], 2 );
		$val['potential_profit'] = round( max( 0.0, $val['retail_value'] - $val['cost_value'] ), 2 );
		$val['avg_margin_pct']   = $val['retail_value'] > 0 ? round( ( $val['potential_profit'] / $val['retail_value'] ) * 100, 1 ) : 0.0;

		set_transient( 'wsp_inventory_valuation_cache', $val, 10 * MINUTE_IN_SECONDS );
		return $val;
	}

	/**
	 * Aggregate attributed revenue, orders count, and source breakdown for Admin Hub KPIs.
	 *
	 * @param int         $days     Lookback window in days (0 = all time).
	 * @param string|null $from_ymd Optional explicit start date YYYY-MM-DD.
	 * @param string|null $to_ymd   Optional explicit end date YYYY-MM-DD.
	 * @return array<string, mixed>
	 */
	public static function get_roi_summary( int $days = 30, ?string $from_ymd = null, ?string $to_ymd = null ): array {
		$days      = max( 0, min( 3650, $days ) );
		$use_range = ( is_string( $from_ymd ) && '' !== $from_ymd && is_string( $to_ymd ) && '' !== $to_ymd );
		$cache_key = $use_range ? '' : 'wsp_roi_summary_cache_' . $days;
		if ( '' !== $cache_key ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		self::maybe_install_schema();
		global $wpdb;
		$table  = self::table_name();
		$labels = self::get_source_labels();

		$where = '1=1';
		$args  = array();
		if ( $use_range ) {
			$where .= ' AND created_at >= %s AND created_at <= %s';
			$args[] = $from_ymd . ' 00:00:00';
			$args[] = $to_ymd . ' 23:59:59';
		} elseif ( $days > 0 ) {
			$since  = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
			$where .= ' AND created_at >= %s';
			$args[] = $since;
		}

		$sql = "SELECT source, COUNT(DISTINCT order_id) AS orders_cnt, COALESCE(SUM(amount), 0) AS total_amt
				FROM {$table}
				WHERE {$where}
				GROUP BY source
				ORDER BY total_amt DESC";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$by_source_rows = empty( $args ) ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A );

		$tot_sql = "SELECT COUNT(DISTINCT order_id) AS orders_cnt, COALESCE(SUM(amount), 0) AS total_amt FROM {$table} WHERE {$where}";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$totals = empty( $args ) ? $wpdb->get_row( $tot_sql, ARRAY_A ) : $wpdb->get_row( $wpdb->prepare( $tot_sql, $args ), ARRAY_A );

		$total_revenue = (float) ( $totals['total_amt'] ?? 0 );
		$total_orders  = (int) ( $totals['orders_cnt'] ?? 0 );

		$breakdown = array();
		foreach ( (array) $by_source_rows as $r ) {
			$src = (string) ( $r['source'] ?? '' );
			$amt = (float) ( $r['total_amt'] ?? 0 );
			$breakdown[] = array(
				'source'     => $src,
				'label'      => $labels[ $src ] ?? $src,
				'orders_cnt' => (int) ( $r['orders_cnt'] ?? 0 ),
				'amount'     => $amt,
				'share_pct'  => $total_revenue > 0 ? round( ( $amt / $total_revenue ) * 100, 1 ) : 0.0,
			);
		}

		$recent_sql = "SELECT l.*, l.order_id, l.source, l.amount, l.currency, l.created_at FROM {$table} l WHERE {$where} ORDER BY l.id DESC LIMIT 25";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$recent = empty( $args ) ? $wpdb->get_results( $recent_sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $recent_sql, $args ), ARRAY_A );

		$res = array(
			'days'          => $days,
			'total_revenue' => $total_revenue,
			'total_orders'  => $total_orders,
			'avg_order'     => $total_orders > 0 ? round( $total_revenue / $total_orders, 2 ) : 0.0,
			'breakdown'     => $breakdown,
			'recent'        => is_array( $recent ) ? $recent : array(),
		);
		if ( '' !== $cache_key ) {
			set_transient( $cache_key, $res, 3 * MINUTE_IN_SECONDS );
		}
		return $res;
	}

	/* =========================================================================
	   ADMIN AJAX & ACTION HANDLERS (COGS EDITOR, BULK RULES, AD SPEND, CSV)
	   ========================================================================= */

	/**
	 * Verify admin permission for financial actions.
	 */
	private static function check_admin_cap(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ), 403 );
		}
	}

	/**
	 * AJAX: Save a single product/variation COGS inline from the Studio COGS table.
	 */
	public static function ajax_save_product_cogs(): void {
		check_ajax_referer( 'wsp_roi_studio_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$pid = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw = isset( $_POST['cogs'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['cogs'] ) ) ) : '';

		$prod = $pid > 0 ? wc_get_product( $pid ) : null;
		if ( ! ( $prod instanceof \WC_Product ) ) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'wsp-elementor-product' ) ), 404 );
		}

		if ( '' === $raw ) {
			delete_post_meta( $pid, self::META_COGS );
			$cost = 0.0;
			$has_exact = false;
		} else {
			$cost = max( 0.0, round( (float) str_replace( ',', '.', $raw ), 4 ) );
			update_post_meta( $pid, self::META_COGS, (string) $cost );
			$has_exact = true;
		}
		self::invalidate_analytics_caches();

		$price  = (float) $prod->get_price();
		$profit = $price > 0 && $has_exact ? ( $price - $cost ) : 0.0;
		$margin = $price > 0 && $has_exact ? round( ( $profit / $price ) * 100, 1 ) : 0.0;
		$markup = $cost > 0 && $has_exact ? round( ( $profit / $cost ) * 100, 1 ) : 0.0;

		wp_send_json_success(
			array(
				'product_id' => $pid,
				'cogs'       => $has_exact ? $cost : '',
				'profit_html'=> $has_exact && $price > 0 ? wc_price( $profit ) : '—',
				'profit_num' => $profit,
				'margin_pct' => $has_exact && $price > 0 ? $margin . '%' : '—',
				'markup_pct' => $has_exact && $cost > 0 ? $markup . '%' : '—',
				'is_pos'     => $profit >= 0,
			)
		);
	}

	/**
	 * Save store finance settings (gateway fees, packaging, shipping cost mode, VAT exclusion).
	 */
	public static function handle_save_finance_settings(): void {
		check_admin_referer( 'wsp_roi_save_finance_settings' );
		self::check_admin_cap();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_st   = isset( $_POST['counted_statuses'] ) && is_array( $_POST['counted_statuses'] ) ? array_map( 'sanitize_key', wp_unslash( $_POST['counted_statuses'] ) ) : array( 'wc-processing', 'wc-completed' );
		$allowed_st = function_exists( 'wc_get_order_statuses' ) ? array_keys( wc_get_order_statuses() ) : array( 'wc-processing', 'wc-completed' );
		$statuses = array_values( array_intersect( $raw_st, $allowed_st ) );
		if ( empty( $statuses ) ) {
			$statuses = array( 'wc-processing', 'wc-completed' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$mode = isset( $_POST['shipping_cost_mode'] ) ? sanitize_key( wp_unslash( (string) $_POST['shipping_cost_mode'] ) ) : 'charged';
		if ( ! in_array( $mode, array( 'charged', 'fixed', 'pct_of_charged' ), true ) ) {
			$mode = 'charged';
		}

		$cfg = array(
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'default_cogs_pct'        => max( 0.0, min( 100.0, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) ( $_POST['default_cogs_pct'] ?? '0' ) ) ) ) ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'gateway_fee_pct'         => max( 0.0, min( 30.0, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) ( $_POST['gateway_fee_pct'] ?? '0' ) ) ) ) ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'gateway_fee_fixed'       => max( 0.0, min( 500.0, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) ( $_POST['gateway_fee_fixed'] ?? '0' ) ) ) ) ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'packaging_cost_order'    => max( 0.0, min( 1000.0, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) ( $_POST['packaging_cost_order'] ?? '0' ) ) ) ) ) ),
			'shipping_cost_mode'      => $mode,
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'shipping_fixed_cost'     => max( 0.0, min( 5000.0, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) ( $_POST['shipping_fixed_cost'] ?? '0' ) ) ) ) ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'shipping_pct_of_charged' => max( 0.0, min( 500.0, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) ( $_POST['shipping_pct_of_charged'] ?? '100' ) ) ) ) ) ),
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'exclude_tax_from_rev'    => ! empty( $_POST['exclude_tax_from_rev'] ) ? 'yes' : 'no',
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			'auto_snapshot_cogs'      => ! empty( $_POST['auto_snapshot_cogs'] ) ? 'yes' : 'no',
			'counted_statuses'        => $statuses,
		);

		update_option( self::OPTION_FINANCE_CFG, $cfg, false );
		self::$finance_cfg_cache = null;
		self::invalidate_analytics_caches();

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=marketing&wsp_notice=finance_saved' ) );
		exit;
	}

	/**
	 * Add a paid marketing campaign spend entry.
	 */
	public static function handle_add_ad_spend(): void {
		check_admin_referer( 'wsp_roi_add_ad_spend' );
		self::check_admin_cap();
		self::maybe_install_schema();

		$channels = self::get_ad_channels();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ch = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( (string) $_POST['channel'] ) ) : 'other';
		if ( ! isset( $channels[ $ch ] ) ) {
			$ch = 'other';
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$campaign = isset( $_POST['campaign_name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['campaign_name'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$amount   = isset( $_POST['spend_amount'] ) ? max( 0.0, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) $_POST['spend_amount'] ) ) ) ) : 0.0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$clicks   = isset( $_POST['clicks'] ) ? absint( wp_unslash( $_POST['clicks'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$impr     = isset( $_POST['impressions'] ) ? absint( wp_unslash( $_POST['impressions'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$dt       = isset( $_POST['spend_date'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['spend_date'] ) ) : current_time( 'Y-m-d' );
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $dt ) ) {
			$dt = current_time( 'Y-m-d' );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$notes = isset( $_POST['notes'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['notes'] ) ) : '';

		if ( $amount > 0 ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				self::ad_spend_table_name(),
				array(
					'channel'       => $ch,
					'campaign_name' => mb_substr( $campaign, 0, 160 ),
					'spend_amount'  => round( $amount, 4 ),
					'clicks'        => $clicks,
					'impressions'   => $impr,
					'spend_date'    => $dt,
					'notes'         => mb_substr( $notes, 0, 255 ),
					'created_at'    => current_time( 'mysql' ),
				),
				array( '%s', '%s', '%f', '%d', '%d', '%s', '%s', '%s' )
			);
			self::invalidate_analytics_caches();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=marketing&wsp_notice=ad_added' ) );
		exit;
	}

	/**
	 * Delete an ad spend entry.
	 */
	public static function handle_delete_ad_spend(): void {
		check_admin_referer( 'wsp_roi_delete_ad_spend' );
		self::check_admin_cap();
		self::maybe_install_schema();

		$id = isset( $_GET['id'] ) ? absint( wp_unslash( $_GET['id'] ) ) : 0;
		if ( $id > 0 ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( self::ad_spend_table_name(), array( 'id' => $id ), array( '%d' ) );
			self::invalidate_analytics_caches();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=marketing&wsp_notice=ad_deleted' ) );
		exit;
	}

	/**
	 * Apply a bulk Cost % of Price rule across all products or a specific category.
	 */
	public static function handle_bulk_cogs_rule(): void {
		check_admin_referer( 'wsp_roi_bulk_cogs_rule' );
		self::check_admin_cap();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$pct     = isset( $_POST['cost_pct'] ) ? max( 1.0, min( 99.9, (float) str_replace( ',', '.', sanitize_text_field( wp_unslash( (string) $_POST['cost_pct'] ) ) ) ) ) : 0.0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cat_id  = isset( $_POST['cat_id'] ) ? absint( wp_unslash( $_POST['cat_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$only_empty = ! empty( $_POST['only_missing'] );

		if ( $pct > 0 && function_exists( 'wc_get_products' ) ) {
			$args = array(
				'status' => array( 'publish', 'private', 'draft' ),
				'limit'  => -1,
				'return' => 'ids',
			);
			if ( $cat_id > 0 ) {
				$term = get_term( $cat_id, 'product_cat' );
				if ( $term instanceof \WP_Term ) {
					$args['category'] = array( $term->slug );
				}
			}
			$pids = wc_get_products( $args );
			foreach ( (array) $pids as $pid ) {
				$p = wc_get_product( (int) $pid );
				if ( ! ( $p instanceof \WC_Product ) ) {
					continue;
				}
				$targets = $p->is_type( 'variable' ) ? $p->get_children() : array( (int) $pid );
				foreach ( $targets as $tid ) {
					if ( $only_empty ) {
						$cur = get_post_meta( (int) $tid, self::META_COGS, true );
						if ( '' !== $cur && is_numeric( $cur ) ) {
							continue;
						}
					}
					$tobj = ( (int) $tid === (int) $pid ) ? $p : wc_get_product( (int) $tid );
					if ( ! ( $tobj instanceof \WC_Product ) ) {
						continue;
					}
					$price = (float) $tobj->get_regular_price();
					if ( $price <= 0 ) {
						$price = (float) $tobj->get_price();
					}
					if ( $price > 0 ) {
						update_post_meta( (int) $tid, self::META_COGS, (string) round( $price * ( $pct / 100.0 ), 4 ) );
					}
				}
			}
			self::invalidate_analytics_caches();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=cogs&wsp_notice=bulk_applied' ) );
		exit;
	}

	/**
	 * Backfill historical WooCommerce orders with current product COGS snapshots.
	 */
	public static function handle_backfill_orders(): void {
		check_admin_referer( 'wsp_roi_backfill_orders' );
		self::check_admin_cap();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$overwrite = ! empty( $_POST['overwrite_existing'] );
		$updated   = 0;

		if ( function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'type'  => 'shop_order',
					'limit' => 500,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);
			foreach ( (array) $orders as $order ) {
				if ( $order instanceof \WC_Order ) {
					self::snapshot_order_cogs_and_profit( $order, $overwrite );
					$updated++;
				}
			}
			self::invalidate_analytics_caches();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=cogs&wsp_notice=backfilled&cnt=' . $updated ) );
		exit;
	}

	/**
	 * Escape CSV cell against spreadsheet formula injection.
	 */
	private static function csv_cell( string $v ): string {
		if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) ) {
			return "'" . $v;
		}
		return $v;
	}

	/**
	 * Export Product COGS sheet or Full Orders P&L Accounting CSV.
	 */
	public static function handle_export_csv(): void {
		check_admin_referer( 'wsp_roi_export_csv' );
		self::check_admin_cap();

		$mode = isset( $_GET['mode'] ) ? sanitize_key( wp_unslash( (string) $_GET['mode'] ) ) : 'cogs';
		$from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : gmdate( 'Y-m-d', strtotime( '-29 days' ) );
		$to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : current_time( 'Y-m-d' );

		if ( 'pnl_orders' === $mode ) {
			$filename = 'veltron-orders-pnl-' . $from . '-to-' . $to . '.csv';
			header( 'Content-Type: text/csv; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
			$out = fopen( 'php://output', 'w' );
			if ( ! $out ) {
				exit;
			}
			fwrite( $out, "\xEF\xBB\xBF" );
			fputcsv( $out, array( 'Order ID', 'Date', 'Status', 'Customer', 'Gross Sales', 'Discounts', 'Refunds', 'Taxes', 'Shipping Charged', 'Net Revenue', 'COGS', 'Actual Shipping', 'Gateway Fee', 'Packaging', 'Net Profit', 'Net Margin %' ) );
			if ( function_exists( 'wc_get_orders' ) ) {
				$fcfg     = self::get_finance_config();
				$statuses = (array) ( $fcfg['counted_statuses'] ?? array( 'wc-processing', 'wc-completed' ) );
				$orders   = wc_get_orders(
					array(
						'type'         => 'shop_order',
						'status'       => $statuses,
						'limit'        => -1,
						'date_created' => $from . '...' . $to,
						'orderby'      => 'date',
						'order'        => 'DESC',
					)
				);
				foreach ( (array) $orders as $order ) {
					if ( ! ( $order instanceof \WC_Order ) ) {
						continue;
					}
					$fin = self::calculate_order_financials( $order );
					$dt  = $order->get_date_created();
					fputcsv(
						$out,
						array(
							(string) $order->get_id(),
							$dt ? $dt->date_i18n( 'Y-m-d H:i' ) : '',
							$order->get_status(),
							self::csv_cell( trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ) ),
							(string) $fin['gross_sales'],
							(string) $fin['discounts'],
							(string) $fin['refunded'],
							(string) $fin['taxes'],
							(string) $fin['ship_charged'],
							(string) $fin['net_revenue'],
							(string) $fin['total_cogs'],
							(string) $fin['ship_actual'],
							(string) $fin['gateway_fee'],
							(string) $fin['packaging_fee'],
							(string) $fin['net_profit'],
							(string) $fin['net_margin'],
						)
					);
				}
			}
			fclose( $out );
			exit;
		}

		// Default: Export Catalog COGS & Margins CSV (ready to edit in Excel & re-import).
		$filename = 'veltron-product-cogs-' . current_time( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			exit;
		}
		fwrite( $out, "\xEF\xBB\xBF" );
		fputcsv( $out, array( 'product_id', 'sku', 'name', 'type', 'stock_qty', 'regular_price', 'sale_price', 'cogs', 'unit_profit', 'margin_pct' ) );
		if ( function_exists( 'wc_get_products' ) ) {
			$pids = wc_get_products( array( 'status' => array( 'publish', 'private', 'draft' ), 'limit' => -1, 'return' => 'ids' ) );
			foreach ( (array) $pids as $pid ) {
				$p = wc_get_product( (int) $pid );
				if ( ! ( $p instanceof \WC_Product ) ) {
					continue;
				}
				$targets = $p->is_type( 'variable' ) ? array_merge( array( (int) $pid ), $p->get_children() ) : array( (int) $pid );
				foreach ( $targets as $tid ) {
					$obj = ( (int) $tid === (int) $pid ) ? $p : wc_get_product( (int) $tid );
					if ( ! ( $obj instanceof \WC_Product ) ) {
						continue;
					}
					$res   = self::resolve_product_cogs( $obj );
					$cogs  = ( 'exact' === $res['source'] || 'migrated' === $res['source'] ) ? $res['cost'] : '';
					$price = (float) $obj->get_price();
					$prof  = ( '' !== $cogs && $price > 0 ) ? round( $price - (float) $cogs, 2 ) : '';
					$marg  = ( '' !== $cogs && $price > 0 ) ? round( ( ( $price - (float) $cogs ) / $price ) * 100, 1 ) : '';
					fputcsv(
						$out,
						array(
							(string) $obj->get_id(),
							self::csv_cell( (string) $obj->get_sku() ),
							self::csv_cell( (string) $obj->get_name() ),
							$obj->get_type(),
							$obj->managing_stock() ? (string) $obj->get_stock_quantity() : '',
							(string) $obj->get_regular_price(),
							(string) $obj->get_sale_price(),
							(string) $cogs,
							(string) $prof,
							(string) $marg,
						)
					);
				}
			}
		}
		fclose( $out );
		exit;
	}

	/**
	 * Import bulk Product/Variation COGS from uploaded CSV (product_id or sku + cogs column).
	 */
	public static function handle_import_cogs_csv(): void {
		check_admin_referer( 'wsp_roi_import_cogs_csv' );
		self::check_admin_cap();

		$updated = 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( ! empty( $_FILES['cogs_csv']['tmp_name'] ) && is_uploaded_file( $_FILES['cogs_csv']['tmp_name'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$size = isset( $_FILES['cogs_csv']['size'] ) ? absint( $_FILES['cogs_csv']['size'] ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$tmp  = sanitize_text_field( (string) $_FILES['cogs_csv']['tmp_name'] );
			if ( $size > 0 && $size <= 5 * 1024 * 1024 ) {
				$fh = fopen( $tmp, 'r' );
				if ( $fh ) {
					$header = fgetcsv( $fh );
					if ( is_array( $header ) ) {
						$cols = array();
						foreach ( $header as $idx => $h ) {
							$cols[ strtolower( trim( ltrim( (string) $h, "\xEF\xBB\xBF" ) ) ) ] = $idx;
						}
						$id_idx   = $cols['product_id'] ?? ( $cols['id'] ?? -1 );
						$sku_idx  = $cols['sku'] ?? -1;
						$cogs_idx = $cols['cogs'] ?? ( $cols['cost'] ?? -1 );
						if ( $cogs_idx >= 0 && ( $id_idx >= 0 || $sku_idx >= 0 ) ) {
							while ( false !== ( $row = fgetcsv( $fh ) ) ) {
								if ( ! is_array( $row ) ) {
									continue;
								}
								$target_id = $id_idx >= 0 && isset( $row[ $id_idx ] ) ? absint( $row[ $id_idx ] ) : 0;
								if ( $target_id <= 0 && $sku_idx >= 0 && ! empty( $row[ $sku_idx ] ) && function_exists( 'wc_get_product_id_by_sku' ) ) {
									$target_id = (int) wc_get_product_id_by_sku( sanitize_text_field( (string) $row[ $sku_idx ] ) );
								}
								$raw_c = isset( $row[ $cogs_idx ] ) ? trim( sanitize_text_field( (string) $row[ $cogs_idx ] ) ) : '';
								if ( $target_id > 0 && '' !== $raw_c && is_numeric( str_replace( ',', '.', $raw_c ) ) ) {
									$num = max( 0.0, round( (float) str_replace( ',', '.', $raw_c ), 4 ) );
									update_post_meta( $target_id, self::META_COGS, (string) $num );
									$updated++;
								}
							}
							self::invalidate_analytics_caches();
						}
					}
					fclose( $fh );
				}
			}
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=cogs&wsp_notice=csv_imported&cnt=' . $updated ) );
		exit;
	}

	/* =========================================================================
	   ADMIN HUB BANNER & FULL PROFIT / COGS / ROI STUDIO UI
	   ========================================================================= */

	/**
	 * Render high-impact Executive Profit & ROI Banner for the main Admin Hub Dashboard.
	 */
	public static function render_dashboard_roi_banner(): string {
		$win      = self::resolve_date_window( '30d' );
		$data     = self::compute_period_analytics( $win['from'], $win['to'], false );
		$pnl      = $data['pnl'];
		$attr_sum = self::get_roi_summary( 30 );
		$top_src  = ! empty( $attr_sum['breakdown'][0] ) ? $attr_sum['breakdown'][0] : null;
		$fmt      = static function ( float $v ): string {
			return function_exists( 'wc_price' ) ? (string) wc_price( $v ) : number_format_i18n( $v, 2 );
		};
		ob_start();
		?>
		<div class="wsp-hub-card wsp-roi-hero-card" style="background:linear-gradient(135deg,#111827 0%,#1f2937 60%,#292524 100%);color:#f8fafc;border:1px solid rgba(229,182,108,0.42);margin-bottom:18px;border-radius:14px;padding:20px 24px;">
			<div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:20px;">
				<div style="flex:1 1 340px;min-width:0;">
					<span style="display:inline-block;padding:3px 10px;border-radius:999px;background:rgba(229,182,108,0.2);color:#fde68a;font-size:11px;font-weight:700;letter-spacing:.4px;">
						<?php esc_html_e( 'STORE PROFIT, COGS & MARKETING ROI (LAST 30 DAYS)', 'wsp-elementor-product' ); ?>
					</span>
					<div style="display:flex;flex-wrap:wrap;align-items:baseline;gap:20px;margin:10px 0 6px;">
						<div>
							<div style="font-size:11px;color:#94a3b8;text-transform:uppercase;"><?php esc_html_e( 'True Net Profit', 'wsp-elementor-product' ); ?></div>
							<strong style="font-size:24px;color:<?php echo (float) $pnl['net_profit'] >= 0 ? '#6ee7b7' : '#fca5a5'; ?>;"><?php echo wp_kses_post( $fmt( (float) $pnl['net_profit'] ) ); ?></strong>
							<span style="font-size:12px;color:#cbd5e1;">(<?php echo esc_html( (string) $pnl['net_margin_pct'] ); ?>%)</span>
						</div>
						<div>
							<div style="font-size:11px;color:#94a3b8;text-transform:uppercase;"><?php esc_html_e( 'Net Revenue', 'wsp-elementor-product' ); ?></div>
							<strong style="font-size:18px;color:#fff;"><?php echo wp_kses_post( $fmt( (float) $pnl['net_revenue'] ) ); ?></strong>
						</div>
						<div>
							<div style="font-size:11px;color:#94a3b8;text-transform:uppercase;"><?php esc_html_e( 'Veltron Attributed', 'wsp-elementor-product' ); ?></div>
							<strong style="font-size:18px;color:#fde68a;"><?php echo wp_kses_post( $fmt( (float) $attr_sum['total_revenue'] ) ); ?></strong>
						</div>
					</div>
					<p style="margin:0;color:#cbd5e1;font-size:12.5px;">
						<?php if ( $top_src ) : ?>
							<?php
							printf(
								/* translators: 1: top driver name, 2: percentage share */
								esc_html__( 'Top Veltron conversion engine: %1$s (%2$s%%) · %3$d total orders analyzed.', 'wsp-elementor-product' ),
								'<strong>' . esc_html( (string) $top_src['label'] ) . '</strong>',
								esc_html( (string) $top_src['share_pct'] ),
								(int) $pnl['orders_count']
							);
							?>
						<?php else : ?>
							<?php esc_html_e( 'Full COGS accounting, per-product margin intelligence, Ad Spend ROAS/POAS & Veltron conversion attribution.', 'wsp-elementor-product' ); ?>
						<?php endif; ?>
					</p>
				</div>
				<div style="display:flex;flex-wrap:wrap;gap:10px;">
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=cogs' ) ); ?>" class="button" style="background:rgba(255,255,255,0.1);border-color:rgba(255,255,255,0.22);color:#fff;font-weight:600;">
						<?php esc_html_e( 'Manage COGS', 'wsp-elementor-product' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>" class="button button-primary" style="background:#e5b66c;border-color:#d49e4b;color:#111827;font-weight:700;">
						<?php esc_html_e( 'Open Profit & ROI Studio →', 'wsp-elementor-product' ); ?>
					</a>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Format currency safely.
	 */
	private static function money( float $amount ): string {
		if ( function_exists( 'wc_price' ) ) {
			return (string) wc_price( $amount );
		}
		return number_format_i18n( $amount, 2 );
	}

	/**
	 * Render delta badge comparing current value vs previous equal-length period.
	 */
	private static function render_delta_badge( float $curr, float $prev, bool $invert_bad = false ): string {
		if ( abs( $prev ) < 0.0001 ) {
			return '';
		}
		$pct    = round( ( ( $curr - $prev ) / abs( $prev ) ) * 100, 1 );
		$is_up  = $pct >= 0;
		$is_ok  = $invert_bad ? ! $is_up : $is_up;
		$bg     = $is_ok ? '#ecfdf5' : '#fef2f2';
		$fg     = $is_ok ? '#047857' : '#b91c1c';
		$arrow  = $is_up ? '↑' : '↓';
		return '<span class="wsp-roi-delta" style="background:' . esc_attr( $bg ) . ';color:' . esc_attr( $fg ) . ';">' . esc_html( $arrow . ' ' . abs( $pct ) . '%' ) . '</span>';
	}

	/**
	 * Render inline interactive SVG multi-series chart (Net Revenue vs COGS vs Net Profit).
	 *
	 * @param array<int, array<string, mixed>> $series Daily rows.
	 */
	private static function render_pnl_svg_chart( array $series ): void {
		if ( empty( $series ) ) {
			echo '<div class="wsp-roi-empty-chart">' . esc_html__( 'No order revenue data recorded in this date window yet.', 'wsp-elementor-product' ) . '</div>';
			return;
		}
		$max_v = 10.0;
		$min_v = 0.0;
		foreach ( $series as $row ) {
			$max_v = max( $max_v, (float) $row['net_rev'], (float) $row['cogs'], (float) $row['net_profit'] );
			$min_v = min( $min_v, (float) $row['net_profit'] );
		}
		$span  = max( 1.0, $max_v - $min_v );
		$w     = 880;
		$h     = 250;
		$pad_l = 52;
		$pad_r = 18;
		$pad_t = 18;
		$pad_b = 32;
		$cw    = $w - $pad_l - $pad_r;
		$ch    = $h - $pad_t - $pad_b;
		$n     = count( $series );

		$to_y = static function ( float $val ) use ( $pad_t, $ch, $max_v, $span ): float {
			return round( $pad_t + ( ( $max_v - $val ) / $span ) * $ch, 2 );
		};

		$rev_pts    = array();
		$cogs_pts   = array();
		$profit_pts = array();
		$bars       = array();

		foreach ( $series as $idx => $row ) {
			$x = $n > 1 ? round( $pad_l + ( $idx / ( $n - 1 ) ) * $cw, 2 ) : round( $pad_l + $cw / 2, 2 );
			$rev_pts[]    = $x . ',' . $to_y( (float) $row['net_rev'] );
			$cogs_pts[]   = $x . ',' . $to_y( (float) $row['cogs'] );
			$profit_pts[] = $x . ',' . $to_y( (float) $row['net_profit'] );
			$bars[]       = array(
				'x'          => $x,
				'date'       => (string) $row['date'],
				'orders'     => (int) $row['orders'],
				'net_rev'    => (float) $row['net_rev'],
				'cogs'       => (float) $row['cogs'],
				'net_profit' => (float) $row['net_profit'],
				'y_rev'      => $to_y( (float) $row['net_rev'] ),
				'y_prof'     => $to_y( (float) $row['net_profit'] ),
			);
		}
		$zero_y = $to_y( 0.0 );
		?>
		<div class="wsp-roi-chart-wrap">
			<div class="wsp-roi-chart-legend">
				<span><i style="background:#0f172a;"></i> <?php esc_html_e( 'Net Revenue', 'wsp-elementor-product' ); ?></span>
				<span><i style="background:#d97706;"></i> <?php esc_html_e( 'COGS', 'wsp-elementor-product' ); ?></span>
				<span><i style="background:#059669;"></i> <?php esc_html_e( 'True Net Profit', 'wsp-elementor-product' ); ?></span>
			</div>
			<svg viewBox="0 0 <?php echo esc_attr( (string) $w ); ?> <?php echo esc_attr( (string) $h ); ?>" class="wsp-roi-svg" role="img" aria-label="<?php esc_attr_e( 'Daily Revenue, COGS & Net Profit Chart', 'wsp-elementor-product' ); ?>">
				<?php for ( $g = 0; $g <= 4; $g++ ) :
					$gy   = round( $pad_t + ( $g / 4 ) * $ch, 2 );
					$gval = round( $max_v - ( $g / 4 ) * $span, 0 );
					?>
					<line x1="<?php echo esc_attr( (string) $pad_l ); ?>" y1="<?php echo esc_attr( (string) $gy ); ?>" x2="<?php echo esc_attr( (string) ( $w - $pad_r ) ); ?>" y2="<?php echo esc_attr( (string) $gy ); ?>" stroke="#e2e8f0" stroke-dasharray="3,3" />
					<text x="<?php echo esc_attr( (string) ( $pad_l - 8 ) ); ?>" y="<?php echo esc_attr( (string) ( $gy + 4 ) ); ?>" text-anchor="end" font-size="10" fill="#64748b"><?php echo esc_html( number_format_i18n( $gval ) ); ?></text>
				<?php endfor; ?>
				<?php if ( $min_v < 0 ) : ?>
					<line x1="<?php echo esc_attr( (string) $pad_l ); ?>" y1="<?php echo esc_attr( (string) $zero_y ); ?>" x2="<?php echo esc_attr( (string) ( $w - $pad_r ) ); ?>" y2="<?php echo esc_attr( (string) $zero_y ); ?>" stroke="#94a3b8" stroke-width="1" />
				<?php endif; ?>
				<?php if ( $n > 1 ) : ?>
					<polyline fill="none" stroke="#0f172a" stroke-width="2.5" stroke-linejoin="round" points="<?php echo esc_attr( implode( ' ', $rev_pts ) ); ?>" />
					<polyline fill="none" stroke="#d97706" stroke-width="2" stroke-dasharray="5,4" stroke-linejoin="round" points="<?php echo esc_attr( implode( ' ', $cogs_pts ) ); ?>" />
					<polyline fill="none" stroke="#059669" stroke-width="2.7" stroke-linejoin="round" points="<?php echo esc_attr( implode( ' ', $profit_pts ) ); ?>" />
				<?php endif; ?>
				<?php
				$step_lbl = max( 1, (int) ceil( $n / 7 ) );
				foreach ( $bars as $i => $pt ) :
					?>
					<circle cx="<?php echo esc_attr( (string) $pt['x'] ); ?>" cy="<?php echo esc_attr( (string) $pt['y_rev'] ); ?>" r="3.2" fill="#0f172a">
						<title><?php echo esc_attr( $pt['date'] . ' | Orders: ' . $pt['orders'] . ' | Rev: ' . round( $pt['net_rev'], 2 ) . ' | COGS: ' . round( $pt['cogs'], 2 ) . ' | Net Profit: ' . round( $pt['net_profit'], 2 ) ); ?></title>
					</circle>
					<circle cx="<?php echo esc_attr( (string) $pt['x'] ); ?>" cy="<?php echo esc_attr( (string) $pt['y_prof'] ); ?>" r="3.5" fill="<?php echo $pt['net_profit'] >= 0 ? '#059669' : '#dc2626'; ?>">
						<title><?php echo esc_attr( $pt['date'] . ' | Net Profit: ' . round( $pt['net_profit'], 2 ) ); ?></title>
					</circle>
					<?php if ( 0 === $i % $step_lbl || $i === $n - 1 ) : ?>
						<text x="<?php echo esc_attr( (string) $pt['x'] ); ?>" y="<?php echo esc_attr( (string) ( $h - 8 ) ); ?>" text-anchor="middle" font-size="10" fill="#64748b"><?php echo esc_html( substr( $pt['date'], 5 ) ); ?></text>
					<?php endif; ?>
				<?php endforeach; ?>
			</svg>
		</div>
		<?php
	}

	/**
	 * Render dedicated Profit Intelligence, COGS & ROI Analytics Studio page.
	 */
	public static function render_admin_page(): void {
		self::check_admin_cap();

		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $tab, array( 'overview', 'products', 'cogs', 'customers', 'marketing' ), true ) ) {
			$tab = 'overview';
		}

		$range_in = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( (string) $_GET['range'] ) ) : '30d'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['days'] ) && ! isset( $_GET['range'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$d_legacy = absint( wp_unslash( $_GET['days'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$range_in = 0 === $d_legacy ? 'all' : ( $d_legacy . 'd' );
		}
		$c_from = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$c_to   = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$win    = self::resolve_date_window( $range_in, $c_from, $c_to );

		$notice = isset( $_GET['wsp_notice'] ) ? sanitize_key( wp_unslash( (string) $_GET['wsp_notice'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$n_cnt  = isset( $_GET['cnt'] ) ? absint( wp_unslash( $_GET['cnt'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$curr = self::compute_period_analytics( $win['from'], $win['to'], in_array( $tab, array( 'overview', 'products', 'customers', 'marketing' ), true ) );
		$prev = ( '' !== $win['prev_from'] && 'overview' === $tab )
			? self::compute_period_analytics( $win['prev_from'], $win['prev_to'], false )
			: array( 'pnl' => array() );
		$pnl  = $curr['pnl'];
		$ppnl = $prev['pnl'] ?? array();

		$attr_summary = self::get_roi_summary( 0, $win['from'], $win['to'] );
		$inv_val      = in_array( $tab, array( 'overview', 'products', 'cogs' ), true ) ? self::get_inventory_valuation() : array();
		$fcfg         = self::get_finance_config();
		$base_url     = admin_url( 'admin.php?page=' . self::MENU_SLUG . '&range=' . $win['range'] . ( 'custom' === $win['range'] ? '&from=' . rawurlencode( $win['from'] ) . '&to=' . rawurlencode( $win['to'] ) : '' ) );
		?>
		<div class="wrap wsp-hub-wrap wsp-roi-studio">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<style>
				.wsp-roi-studio .wsp-roi-topbar{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:14px;background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:14px 18px;margin-bottom:16px}
				.wsp-roi-studio .wsp-roi-tabs{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
				.wsp-roi-studio .wsp-roi-tab{display:inline-flex;align-items:center;gap:7px;padding:9px 16px;border-radius:10px;border:1px solid #e2e8f0;background:#fff;color:#334155;font-weight:600;font-size:13px;text-decoration:none;transition:all .15s}
				.wsp-roi-studio .wsp-roi-tab:hover{border-color:#c28d40;color:#0f172a}
				.wsp-roi-studio .wsp-roi-tab.is-active{background:#0f172a;border-color:#0f172a;color:#fff}
				.wsp-roi-studio .wsp-roi-kpi-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-bottom:18px}
				@media(max-width:1180px){.wsp-roi-studio .wsp-roi-kpi-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
				@media(max-width:640px){.wsp-roi-studio .wsp-roi-kpi-grid{grid-template-columns:minmax(0,1fr)}}
				.wsp-roi-studio .wsp-roi-kpi{background:#fff;border:1px solid #e2e8f0;border-radius:13px;padding:16px 18px;display:flex;flex-direction:column;gap:5px}
				.wsp-roi-studio .wsp-roi-kpi.is-highlight{background:linear-gradient(135deg,#064e3b 0%,#065f46 100%);border-color:#047857;color:#fff}
				.wsp-roi-studio .wsp-roi-kpi.is-highlight .wsp-roi-kpi-lbl,.wsp-roi-studio .wsp-roi-kpi.is-highlight .wsp-roi-kpi-sub{color:#d1fae5}
				.wsp-roi-studio .wsp-roi-kpi-head{display:flex;align-items:center;justify-content:space-between;gap:8px}
				.wsp-roi-studio .wsp-roi-kpi-lbl{font-size:11.5px;font-weight:700;text-transform:uppercase;letter-spacing:.03em;color:#64748b}
				.wsp-roi-studio .wsp-roi-kpi-val{font-size:23px;font-weight:800;line-height:1.2}
				.wsp-roi-studio .wsp-roi-kpi-sub{font-size:12px;color:#64748b}
				.wsp-roi-studio .wsp-roi-delta{display:inline-flex;padding:2px 7px;border-radius:999px;font-size:11px;font-weight:700}
				.wsp-roi-studio .wsp-roi-split{display:grid;grid-template-columns:minmax(0,1.65fr) minmax(300px,1fr);gap:16px;margin-bottom:18px}
				@media(max-width:1080px){.wsp-roi-studio .wsp-roi-split{grid-template-columns:minmax(0,1fr)}}
				.wsp-roi-studio .wsp-roi-chart-wrap{background:#fff;border:1px solid #e2e8f0;border-radius:14px;padding:16px 18px}
				.wsp-roi-studio .wsp-roi-chart-legend{display:flex;flex-wrap:wrap;gap:16px;font-size:12px;font-weight:600;color:#475569;margin-bottom:8px}
				.wsp-roi-studio .wsp-roi-chart-legend i{display:inline-block;width:11px;height:11px;border-radius:3px;vertical-align:middle;margin-inline-end:4px}
				.wsp-roi-studio .wsp-roi-svg{width:100%;height:auto;display:block}
				.wsp-roi-studio .wsp-roi-waterfall{display:flex;flex-direction:column;gap:7px;font-size:13px}
				.wsp-roi-studio .wsp-wf-row{display:flex;justify-content:space-between;align-items:center;padding:6px 0;border-bottom:1px dashed #e2e8f0}
				.wsp-roi-studio .wsp-wf-row.is-total{border-top:2px solid #0f172a;border-bottom:none;padding-top:10px;font-size:15px;font-weight:800}
				.wsp-roi-studio .wsp-badge{display:inline-flex;align-items:center;padding:2px 8px;border-radius:999px;font-size:11px;font-weight:700}
				.wsp-roi-studio .wsp-badge.is-green{background:#ecfdf5;color:#065f46}
				.wsp-roi-studio .wsp-badge.is-gold{background:#fef3c7;color:#92400e}
				.wsp-roi-studio .wsp-badge.is-red{background:#fef2f2;color:#991b1b}
				.wsp-roi-studio .wsp-badge.is-slate{background:#f1f5f9;color:#475569}
				.wsp-roi-studio .wsp-cogs-inp{width:92px;padding:5px 8px;border-radius:7px;border:1px solid #cbd5e1;font-weight:700}
				.wsp-roi-studio .wsp-roi-empty-chart{padding:44px 16px;text-align:center;color:#64748b;background:#f8fafc;border-radius:10px}
			</style>

			<?php if ( '' !== $notice ) : ?>
				<div class="wsp-hub-notice is-success" style="margin-bottom:14px;">
					<?php
					if ( 'finance_saved' === $notice ) {
						esc_html_e( 'Accounting fees, shipping overhead & margin configuration saved.', 'wsp-elementor-product' );
					} elseif ( 'ad_added' === $notice ) {
						esc_html_e( 'Marketing Ad Spend entry recorded and ROAS/POAS recalculated.', 'wsp-elementor-product' );
					} elseif ( 'ad_deleted' === $notice ) {
						esc_html_e( 'Ad Spend entry removed.', 'wsp-elementor-product' );
					} elseif ( 'bulk_applied' === $notice ) {
						esc_html_e( 'Bulk Cost % rule applied across selected catalog items.', 'wsp-elementor-product' );
					} elseif ( 'backfilled' === $notice ) {
						printf( esc_html__( 'Historical order COGS & Net Profit snapshots synchronized for %d orders.', 'wsp-elementor-product' ), $n_cnt );
					} elseif ( 'csv_imported' === $notice ) {
						printf( esc_html__( 'CSV COGS import completed — updated %d product/variation records.', 'wsp-elementor-product' ), $n_cnt );
					}
					?>
				</div>
			<?php endif; ?>

			<!-- Top Window Selector & Exports -->
			<div class="wsp-roi-topbar">
				<div class="wsp-lp-subtabs" style="margin:0;">
					<?php
					$presets = array(
						'today' => __( 'Today', 'wsp-elementor-product' ),
						'7d'    => __( '7 Days', 'wsp-elementor-product' ),
						'30d'   => __( '30 Days', 'wsp-elementor-product' ),
						'90d'   => __( '90 Days', 'wsp-elementor-product' ),
						'ytd'   => __( 'Year to Date', 'wsp-elementor-product' ),
						'all'   => __( 'All Time', 'wsp-elementor-product' ),
					);
					foreach ( $presets as $rk => $rlbl ) :
						?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=' . $tab . '&range=' . $rk ) ); ?>" class="wsp-lp-subtab <?php echo $win['range'] === $rk ? 'is-active' : ''; ?>">
							<?php echo esc_html( $rlbl ); ?>
						</a>
					<?php endforeach; ?>
				</div>

				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
					<input type="hidden" name="tab" value="<?php echo esc_attr( $tab ); ?>" />
					<input type="hidden" name="range" value="custom" />
					<input type="date" name="from" value="<?php echo esc_attr( $win['from'] ); ?>" style="height:32px;" />
					<span>→</span>
					<input type="date" name="to" value="<?php echo esc_attr( $win['to'] ); ?>" style="height:32px;" />
					<button type="submit" class="button"><?php esc_html_e( 'Apply Range', 'wsp-elementor-product' ); ?></button>
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wsp_roi_export_csv&mode=pnl_orders&from=' . rawurlencode( $win['from'] ) . '&to=' . rawurlencode( $win['to'] ) ), 'wsp_roi_export_csv' ) ); ?>" class="button">
						<?php esc_html_e( 'Export Orders P&L CSV', 'wsp-elementor-product' ); ?>
					</a>
				</form>
			</div>

			<!-- 5 Studio Navigation Tabs -->
			<nav class="wsp-roi-tabs" aria-label="<?php esc_attr_e( 'Profit & ROI Studio Sections', 'wsp-elementor-product' ); ?>">
				<?php
				$tabs_nav = array(
					'overview'  => __( '1. Executive P&L & Funnel ROI', 'wsp-elementor-product' ),
					'products'  => __( '2. Products, Categories, Coupons & Stock Value', 'wsp-elementor-product' ),
					'cogs'      => __( '3. COGS Manager & Bulk Cost Rules', 'wsp-elementor-product' ),
					'customers' => __( '4. Customers, CLV & RFM Segments', 'wsp-elementor-product' ),
					'marketing' => __( '5. Ad Spend ROAS/POAS & Accounting Rules', 'wsp-elementor-product' ),
				);
				foreach ( $tabs_nav as $tk => $tlbl ) :
					?>
					<a href="<?php echo esc_url( $base_url . '&tab=' . $tk ); ?>" class="wsp-roi-tab <?php echo $tab === $tk ? 'is-active' : ''; ?>">
						<?php echo esc_html( $tlbl ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( 'overview' === $tab ) {
				self::render_tab_overview( $win, $curr, $ppnl, $attr_summary, $inv_val );
			} elseif ( 'products' === $tab ) {
				self::render_tab_products( $curr, $inv_val );
			} elseif ( 'cogs' === $tab ) {
				self::render_tab_cogs( $inv_val );
			} elseif ( 'customers' === $tab ) {
				self::render_tab_customers( $curr );
			} else {
				self::render_tab_marketing( $win, $curr, $fcfg );
			}
			?>
		</div>
		<?php
	}

	/**
	 * Tab 1: Executive P&L Overview, Daily SVG Chart, Accounting Waterfall & Veltron Attribution ROI.
	 */
	private static function render_tab_overview( array $win, array $curr, array $ppnl, array $attr_summary, array $inv_val ): void {
		$pnl = $curr['pnl'];
		?>
		<div class="wsp-roi-kpi-grid">
			<div class="wsp-roi-kpi is-highlight">
				<div class="wsp-roi-kpi-head">
					<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'True Net Profit', 'wsp-elementor-product' ); ?></span>
					<?php echo self::render_delta_badge( (float) $pnl['net_profit'], (float) ( $ppnl['net_profit'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) $pnl['net_profit'] ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Net Margin: %1$s%% · Profit/Order: %2$s', 'wsp-elementor-product' ), esc_html( (string) $pnl['net_margin_pct'] ), wp_kses_post( self::money( (float) $pnl['profit_per_order'] ) ) ); ?></span>
			</div>

			<div class="wsp-roi-kpi">
				<div class="wsp-roi-kpi-head">
					<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Net Revenue (Ex Tax)', 'wsp-elementor-product' ); ?></span>
					<?php echo self::render_delta_badge( (float) $pnl['net_revenue'], (float) ( $ppnl['net_revenue'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) $pnl['net_revenue'] ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( '%1$s orders · AOV: %2$s', 'wsp-elementor-product' ), esc_html( number_format_i18n( (int) $pnl['orders_count'] ) ), wp_kses_post( self::money( (float) $pnl['aov'] ) ) ); ?></span>
			</div>

			<div class="wsp-roi-kpi">
				<div class="wsp-roi-kpi-head">
					<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Gross Profit & COGS', 'wsp-elementor-product' ); ?></span>
					<?php echo self::render_delta_badge( (float) $pnl['gross_profit'], (float) ( $ppnl['gross_profit'] ?? 0 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) $pnl['gross_profit'] ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Gross Margin: %1$s%% · COGS: %2$s', 'wsp-elementor-product' ), esc_html( (string) $pnl['gross_margin_pct'] ), wp_kses_post( self::money( (float) $pnl['total_cogs'] ) ) ); ?></span>
			</div>

			<div class="wsp-roi-kpi">
				<div class="wsp-roi-kpi-head">
					<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Ad Spend, MER & POAS', 'wsp-elementor-product' ); ?></span>
				</div>
				<strong class="wsp-roi-kpi-val"><?php echo (float) $pnl['ad_spend'] > 0 ? esc_html( $pnl['poas'] . 'x POAS' ) : wp_kses_post( self::money( 0.0 ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Spend: %1$s · Break-Even ROAS: %2$sx', 'wsp-elementor-product' ), wp_kses_post( self::money( (float) $pnl['ad_spend'] ) ), esc_html( (string) $pnl['break_even_roas'] ) ); ?></span>
			</div>

			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Gross Sales', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) $pnl['gross_sales'] ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( '%s units sold across catalog', 'wsp-elementor-product' ), esc_html( number_format_i18n( (int) $pnl['units_sold'] ) ) ); ?></span>
			</div>

			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Discounts & Refunds', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val" style="color:#b91c1c;">-<?php echo wp_kses_post( self::money( (float) $pnl['discounts'] + (float) $pnl['refunds'] ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Coupons: %1$s · Refunds: %2$s (%3$d)', 'wsp-elementor-product' ), wp_kses_post( self::money( (float) $pnl['discounts'] ) ), wp_kses_post( self::money( (float) $pnl['refunds'] ) ), (int) $pnl['refund_orders'] ); ?></span>
			</div>

			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Inventory Capital & Potential', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) ( $inv_val['cost_value'] ?? 0 ) ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Potential Retail: %1$s (+%2$s)', 'wsp-elementor-product' ), wp_kses_post( self::money( (float) ( $inv_val['retail_value'] ?? 0 ) ) ), wp_kses_post( self::money( (float) ( $inv_val['potential_profit'] ?? 0 ) ) ) ); ?></span>
			</div>

			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Veltron Growth Attribution', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val" style="color:#b45309;"><?php echo wp_kses_post( self::money( (float) $attr_summary['total_revenue'] ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Across %d module-attributed order(s)', 'wsp-elementor-product' ), (int) $attr_summary['total_orders'] ); ?></span>
			</div>
		</div>

		<?php if ( (int) $pnl['missing_cogs_lines'] > 0 ) : ?>
			<div class="wsp-hub-notice is-warn" style="margin-bottom:16px;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">
				<span>
					<?php
					printf(
						/* translators: %d: missing COGS lines count */
						esc_html__( '%d order item line(s) in this period had no Cost of Goods (COGS) recorded. Set product COGS or apply a category % rule for 100%% precise profit reporting.', 'wsp-elementor-product' ),
						(int) $pnl['missing_cogs_lines']
					);
					?>
				</span>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=cogs&missing=1' ) ); ?>" class="button button-primary">
					<?php esc_html_e( 'Fill Missing COGS Now →', 'wsp-elementor-product' ); ?>
				</a>
			</div>
		<?php endif; ?>

		<div class="wsp-roi-split">
			<div>
				<?php self::render_pnl_svg_chart( (array) $curr['daily_series'] ); ?>
			</div>
			<div class="wsp-hub-card" style="margin:0;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'P&L Waterfall (Gross → True Net)', 'wsp-elementor-product' ); ?></h3>
				<div class="wsp-roi-waterfall">
					<div class="wsp-wf-row"><span><?php esc_html_e( 'Gross Product & Shipping Sales', 'wsp-elementor-product' ); ?></span><strong><?php echo wp_kses_post( self::money( (float) $pnl['gross_sales'] ) ); ?></strong></div>
					<div class="wsp-wf-row" style="color:#b91c1c;"><span><?php esc_html_e( '− Discounts & Coupons', 'wsp-elementor-product' ); ?></span><span>-<?php echo wp_kses_post( self::money( (float) $pnl['discounts'] ) ); ?></span></div>
					<div class="wsp-wf-row" style="color:#b91c1c;"><span><?php esc_html_e( '− Refunds & Returns', 'wsp-elementor-product' ); ?></span><span>-<?php echo wp_kses_post( self::money( (float) $pnl['refunds'] ) ); ?></span></div>
					<div class="wsp-wf-row"><span><strong><?php esc_html_e( '= Net Revenue (Ex Tax)', 'wsp-elementor-product' ); ?></strong> <small style="color:#64748b;">(<?php printf( esc_html__( 'VAT/Tax: %s', 'wsp-elementor-product' ), wp_kses_post( self::money( (float) $pnl['taxes'] ) ) ); ?>)</small></span><strong><?php echo wp_kses_post( self::money( (float) $pnl['net_revenue'] ) ); ?></strong></div>
					<div class="wsp-wf-row" style="color:#b91c1c;"><span><?php esc_html_e( '− Cost of Goods Sold (COGS)', 'wsp-elementor-product' ); ?></span><span>-<?php echo wp_kses_post( self::money( (float) $pnl['total_cogs'] ) ); ?></span></div>
					<div class="wsp-wf-row" style="color:#64748b;"><span><?php esc_html_e( '− Actual Shipping Cost', 'wsp-elementor-product' ); ?></span><span>-<?php echo wp_kses_post( self::money( (float) $pnl['shipping_actual'] ) ); ?></span></div>
					<div class="wsp-wf-row" style="color:#64748b;"><span><?php esc_html_e( '− Payment Gateway Fees', 'wsp-elementor-product' ); ?></span><span>-<?php echo wp_kses_post( self::money( (float) $pnl['gateway_fees'] ) ); ?></span></div>
					<div class="wsp-wf-row" style="color:#64748b;"><span><?php esc_html_e( '− Packaging & Fulfillment', 'wsp-elementor-product' ); ?></span><span>-<?php echo wp_kses_post( self::money( (float) $pnl['packaging_cost'] ) ); ?></span></div>
					<div class="wsp-wf-row" style="color:#64748b;"><span><?php esc_html_e( '− Paid Marketing Ad Spend', 'wsp-elementor-product' ); ?></span><span>-<?php echo wp_kses_post( self::money( (float) $pnl['ad_spend'] ) ); ?></span></div>
					<div class="wsp-wf-row is-total" style="color:<?php echo (float) $pnl['net_profit'] >= 0 ? '#047857' : '#b91c1c'; ?>;">
						<span><?php esc_html_e( '= True Net Profit', 'wsp-elementor-product' ); ?></span>
						<span><?php echo wp_kses_post( self::money( (float) $pnl['net_profit'] ) ); ?> (<?php echo esc_html( (string) $pnl['net_margin_pct'] ); ?>%)</span>
					</div>
				</div>
			</div>
		</div>

		<!-- Veltron Conversion Attribution Ledger -->
		<div class="wsp-hub-card">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Veltron Commerce Module Attribution ROI', 'wsp-elementor-product' ); ?></h3>
			<?php if ( empty( $attr_summary['breakdown'] ) ) : ?>
				<p style="color:#64748b;margin:0;"><?php esc_html_e( 'No Veltron module-attributed conversions recorded in this window yet (Smart Cart Pairings, Order Bumps, FBT Bundles, Bulk Tiers, Abandoned Cart Recovery, Price Alerts & Second-Purchase).', 'wsp-elementor-product' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Growth Engine Module', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Orders', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Attributed Revenue', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Share of Attributed', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $attr_summary['breakdown'] as $b ) : ?>
							<tr>
								<td><strong><?php echo esc_html( (string) $b['label'] ); ?></strong></td>
								<td><?php echo esc_html( number_format_i18n( (int) $b['orders_cnt'] ) ); ?></td>
								<td><?php echo wp_kses_post( self::money( (float) $b['amount'] ) ); ?></td>
								<td>
									<div style="display:flex;align-items:center;gap:8px;">
										<div style="flex:1;max-width:140px;height:8px;background:#e2e8f0;border-radius:999px;overflow:hidden;">
											<div style="width:<?php echo esc_attr( (string) min( 100, max( 2, (float) $b['share_pct'] ) ) ); ?>%;height:100%;background:#c28d40;"></div>
										</div>
										<span><?php echo esc_html( (string) $b['share_pct'] ); ?>%</span>
									</div>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Tab 2: Products, Categories, Coupons & Stock Valuation Matrix.
	 */
	private static function render_tab_products( array $curr, array $inv_val ): void {
		$products   = (array) ( $curr['products'] ?? array() );
		$categories = (array) ( $curr['categories'] ?? array() );
		$coupons    = (array) ( $curr['coupons'] ?? array() );
		?>
		<div class="wsp-roi-kpi-grid">
			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Managed Stock Units', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $inv_val['total_units'] ?? 0 ) ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Across %d managed SKUs', 'wsp-elementor-product' ), (int) ( $inv_val['managed_skus'] ?? 0 ) ); ?></span>
			</div>
			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Inventory Cost Value (COGS)', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) ( $inv_val['cost_value'] ?? 0 ) ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php esc_html_e( 'Capital currently held in stock', 'wsp-elementor-product' ); ?></span>
			</div>
			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Inventory Retail Value', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) ( $inv_val['retail_value'] ?? 0 ) ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php esc_html_e( 'Potential gross sales if sold out', 'wsp-elementor-product' ); ?></span>
			</div>
			<div class="wsp-roi-kpi is-highlight">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Potential Inventory Profit', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo wp_kses_post( self::money( (float) ( $inv_val['potential_profit'] ?? 0 ) ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Avg Stock Margin: %s%%', 'wsp-elementor-product' ), esc_html( (string) ( $inv_val['avg_margin_pct'] ?? 0 ) ) ); ?></span>
			</div>
		</div>

		<div class="wsp-hub-card" style="margin-bottom:18px;">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Product Profitability & Margin Matrix', 'wsp-elementor-product' ); ?></h3>
			<?php if ( empty( $products ) ) : ?>
				<p style="color:#64748b;"><?php esc_html_e( 'No product sales recorded in this date window.', 'wsp-elementor-product' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Units', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Net Revenue', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'COGS', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Gross Profit', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Margin', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Signal', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( array_slice( $products, 0, 50 ) as $pr ) :
							$m = (float) $pr['margin_pct'];
							$g = (float) $pr['gross_profit'];
							if ( 'missing' === $pr['cogs_src'] && (float) $pr['cogs'] <= 0 ) {
								$sig_cls = 'is-slate';
								$sig_lbl = __( 'Missing COGS', 'wsp-elementor-product' );
							} elseif ( $g < 0 || $m < 0 ) {
								$sig_cls = 'is-red';
								$sig_lbl = __( 'Loss Maker', 'wsp-elementor-product' );
							} elseif ( $m >= 45 && (int) $pr['units_sold'] >= 3 ) {
								$sig_cls = 'is-green';
								$sig_lbl = __( 'Star / Cash Cow', 'wsp-elementor-product' );
							} elseif ( $m >= 35 ) {
								$sig_cls = 'is-green';
								$sig_lbl = __( 'Healthy Margin', 'wsp-elementor-product' );
							} else {
								$sig_cls = 'is-gold';
								$sig_lbl = __( 'Thin Margin', 'wsp-elementor-product' );
							}
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $pr['name'] ); ?></strong>
									<?php if ( '' !== $pr['sku'] ) : ?><div style="font-size:11px;color:#64748b;">SKU: <?php echo esc_html( (string) $pr['sku'] ); ?></div><?php endif; ?>
								</td>
								<td><?php echo esc_html( number_format_i18n( (int) $pr['units_sold'] ) ); ?></td>
								<td><?php echo wp_kses_post( self::money( (float) $pr['net_revenue'] ) ); ?></td>
								<td><?php echo wp_kses_post( self::money( (float) $pr['cogs'] ) ); ?></td>
								<td style="font-weight:700;color:<?php echo $g >= 0 ? '#047857' : '#b91c1c'; ?>;"><?php echo wp_kses_post( self::money( $g ) ); ?></td>
								<td><strong><?php echo esc_html( (string) $m ); ?>%</strong></td>
								<td><span class="wsp-badge <?php echo esc_attr( $sig_cls ); ?>"><?php echo esc_html( $sig_lbl ); ?></span></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>

		<div class="wsp-roi-split">
			<div class="wsp-hub-card" style="margin:0;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Category Profit Breakdown', 'wsp-elementor-product' ); ?></h3>
				<?php if ( empty( $categories ) ) : ?>
					<p style="color:#64748b;"><?php esc_html_e( 'No category data in this period.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Category', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Units', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Net Rev', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Profit', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Margin', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $categories as $cat ) : ?>
								<tr>
									<td><strong><?php echo esc_html( (string) $cat['name'] ); ?></strong></td>
									<td><?php echo esc_html( number_format_i18n( (int) $cat['units_sold'] ) ); ?></td>
									<td><?php echo wp_kses_post( self::money( (float) $cat['net_revenue'] ) ); ?></td>
									<td style="font-weight:700;color:#047857;"><?php echo wp_kses_post( self::money( (float) $cat['gross_profit'] ) ); ?></td>
									<td><?php echo esc_html( (string) $cat['margin_pct'] ); ?>%</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="wsp-hub-card" style="margin:0;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Coupons & Promo Margin Impact', 'wsp-elementor-product' ); ?></h3>
				<?php if ( empty( $coupons ) ) : ?>
					<p style="color:#64748b;"><?php esc_html_e( 'No coupons redeemed in this window.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Code', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Uses', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Discount', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Order Net Profit', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $coupons as $cp ) : ?>
								<tr>
									<td><code><?php echo esc_html( (string) $cp['code'] ); ?></code></td>
									<td><?php echo esc_html( number_format_i18n( (int) $cp['uses'] ) ); ?></td>
									<td style="color:#b91c1c;">-<?php echo wp_kses_post( self::money( (float) $cp['discount'] ) ); ?></td>
									<td style="font-weight:700;color:<?php echo (float) $cp['net_profit'] >= 0 ? '#047857' : '#b91c1c'; ?>;"><?php echo wp_kses_post( self::money( (float) $cp['net_profit'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Tab 3: Live Inline COGS Editor, Category % Cost Rules, CSV Import/Export & Order Backfill.
	 */
	private static function render_tab_cogs( array $inv_val ): void {
		$search   = isset( $_GET['s_cogs'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s_cogs'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$only_miss = ! empty( $_GET['missing'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$paged    = isset( $_GET['paged_cogs'] ) ? max( 1, absint( wp_unslash( $_GET['paged_cogs'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$per_page = 30;
		$nonce    = wp_create_nonce( 'wsp_roi_studio_nonce' );
		$ajax_url = admin_url( 'admin-ajax.php' );

		$q_args = array(
			'post_type'      => array( 'product', 'product_variation' ),
			'post_status'    => array( 'publish', 'private' ),
			'posts_per_page' => $per_page,
			'paged'          => $paged,
			'orderby'        => 'ID',
			'order'          => 'DESC',
		);
		if ( '' !== $search ) {
			$q_args['s'] = $search;
		}
		if ( $only_miss ) {
			$q_args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
				'relation' => 'OR',
				array(
					'key'     => self::META_COGS,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::META_COGS,
					'value'   => '',
					'compare' => '=',
				),
			);
		}
		$query   = new \WP_Query( $q_args );
		$cats    = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		?>
		<div class="wsp-roi-split">
			<div class="wsp-hub-card" style="margin:0;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Bulk Cost Rule (% of Regular Price)', 'wsp-elementor-product' ); ?></h3>
				<p style="margin-top:0;color:#64748b;font-size:12.5px;"><?php esc_html_e( 'Instantly populate COGS for an entire category or all products missing costs (e.g. set COGS to 45% of regular retail price).', 'wsp-elementor-product' ); ?></p>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
					<?php wp_nonce_field( 'wsp_roi_bulk_cogs_rule' ); ?>
					<input type="hidden" name="action" value="wsp_roi_bulk_cogs_rule" />
					<select name="cat_id">
						<option value="0"><?php esc_html_e( 'All Categories', 'wsp-elementor-product' ); ?></option>
						<?php if ( is_array( $cats ) ) : foreach ( $cats as $c ) : ?>
							<option value="<?php echo esc_attr( (string) $c->term_id ); ?>"><?php echo esc_html( $c->name ); ?></option>
						<?php endforeach; endif; ?>
					</select>
					<label style="display:inline-flex;align-items:center;gap:4px;">
						<span><?php esc_html_e( 'Cost %:', 'wsp-elementor-product' ); ?></span>
						<input type="number" step="0.1" min="1" max="99.9" name="cost_pct" value="45" style="width:74px;" required />
					</label>
					<label style="display:inline-flex;align-items:center;gap:4px;">
						<input type="checkbox" name="only_missing" value="1" checked />
						<span><?php esc_html_e( 'Only Missing COGS', 'wsp-elementor-product' ); ?></span>
					</label>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Apply Bulk Rule', 'wsp-elementor-product' ); ?></button>
				</form>
			</div>

			<div class="wsp-hub-card" style="margin:0;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'CSV Export / Import & Order Cost Backfill', 'wsp-elementor-product' ); ?></h3>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:10px;">
					<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wsp_roi_export_csv&mode=cogs' ), 'wsp_roi_export_csv' ) ); ?>" class="button">
						<?php esc_html_e( 'Download Catalog COGS CSV', 'wsp-elementor-product' ); ?>
					</a>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;gap:6px;align-items:center;">
						<?php wp_nonce_field( 'wsp_roi_backfill_orders' ); ?>
						<input type="hidden" name="action" value="wsp_roi_backfill_orders" />
						<button type="submit" class="button"><?php esc_html_e( 'Backfill Order Costs (500 Recent)', 'wsp-elementor-product' ); ?></button>
					</form>
				</div>
				<form method="post" enctype="multipart/form-data" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
					<?php wp_nonce_field( 'wsp_roi_import_cogs_csv' ); ?>
					<input type="hidden" name="action" value="wsp_roi_import_cogs_csv" />
					<input type="file" name="cogs_csv" accept=".csv,text/csv" required />
					<button type="submit" class="button button-secondary"><?php esc_html_e( 'Import COGS CSV', 'wsp-elementor-product' ); ?></button>
				</form>
			</div>
		</div>

		<div class="wsp-hub-card">
			<div style="display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px;margin-bottom:14px;">
				<div>
					<h3 style="margin:0;"><?php esc_html_e( 'Live Inline Cost of Goods (COGS) & Margin Editor', 'wsp-elementor-product' ); ?></h3>
					<span style="font-size:12px;color:#64748b;">
						<?php
						printf(
							/* translators: 1: missing count, 2: total catalog count */
							esc_html__( '%1$d of %2$d catalog SKUs currently missing exact COGS.', 'wsp-elementor-product' ),
							(int) ( $inv_val['missing_cogs'] ?? 0 ),
							(int) ( $inv_val['total_catalog'] ?? 0 )
						);
						?>
					</span>
				</div>
				<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
					<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
					<input type="hidden" name="tab" value="cogs" />
					<input type="search" name="s_cogs" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search product or variation...', 'wsp-elementor-product' ); ?>" />
					<label style="display:inline-flex;align-items:center;gap:4px;">
						<input type="checkbox" name="missing" value="1" <?php checked( $only_miss ); ?> />
						<span><?php esc_html_e( 'Missing COGS Only', 'wsp-elementor-product' ); ?></span>
					</label>
					<button type="submit" class="button"><?php esc_html_e( 'Filter', 'wsp-elementor-product' ); ?></button>
				</form>
			</div>

			<table class="widefat striped" id="wsp_cogs_editor_table">
				<thead>
					<tr>
						<th><?php esc_html_e( 'ID / SKU', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Product / Variation', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Price', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Unit Cost (COGS)', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Unit Profit', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Margin %', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Markup %', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'Save', 'wsp-elementor-product' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $query->posts as $p_post ) :
						$prod = wc_get_product( $p_post->ID );
						if ( ! ( $prod instanceof \WC_Product ) ) {
							continue;
						}
						$res   = self::resolve_product_cogs( $prod );
						$exact = get_post_meta( $prod->get_id(), self::META_COGS, true );
						$price = (float) $prod->get_price();
						$cost  = '' !== $exact && is_numeric( $exact ) ? (float) $exact : ( 'migrated' === $res['source'] ? (float) $res['cost'] : null );
						$prof  = ( null !== $cost && $price > 0 ) ? ( $price - $cost ) : null;
						$marg  = ( null !== $cost && $price > 0 ) ? round( ( ( $price - $cost ) / $price ) * 100, 1 ) : null;
						$mark  = ( null !== $cost && $cost > 0 && $price > 0 ) ? round( ( ( $price - $cost ) / $cost ) * 100, 1 ) : null;
						?>
						<tr data-pid="<?php echo esc_attr( (string) $prod->get_id() ); ?>">
							<td>
								<strong>#<?php echo esc_html( (string) $prod->get_id() ); ?></strong>
								<?php if ( '' !== (string) $prod->get_sku() ) : ?><div style="font-size:11px;color:#64748b;"><?php echo esc_html( (string) $prod->get_sku() ); ?></div><?php endif; ?>
							</td>
							<td>
								<a href="<?php echo esc_url( (string) get_edit_post_link( $prod->is_type( 'variation' ) ? $prod->get_parent_id() : $prod->get_id() ) ); ?>"><?php echo esc_html( $prod->get_name() ); ?></a>
								<span class="wsp-badge is-slate" style="margin-inline-start:4px;"><?php echo esc_html( $prod->get_type() ); ?></span>
							</td>
							<td><?php echo $price > 0 ? wp_kses_post( self::money( $price ) ) : '—'; ?></td>
							<td>
								<input type="number" step="0.01" min="0" class="wsp-cogs-inp" data-wsp-cogs-val value="<?php echo null !== $cost ? esc_attr( (string) round( $cost, 2 ) ) : ''; ?>" placeholder="0.00" />
							</td>
							<td class="wsp-c-profit" style="font-weight:700;color:<?php echo ( null !== $prof && $prof >= 0 ) ? '#047857' : '#b91c1c'; ?>;">
								<?php echo null !== $prof ? wp_kses_post( self::money( $prof ) ) : '—'; ?>
							</td>
							<td class="wsp-c-margin"><strong><?php echo null !== $marg ? esc_html( $marg . '%' ) : '—'; ?></strong></td>
							<td class="wsp-c-markup"><?php echo null !== $mark ? esc_html( $mark . '%' ) : '—'; ?></td>
							<td>
								<button type="button" class="button button-small button-primary" data-wsp-save-cogs><?php esc_html_e( 'Save', 'wsp-elementor-product' ); ?></button>
								<span class="wsp-c-stat" style="font-size:11px;margin-inline-start:4px;"></span>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<?php if ( $query->max_num_pages > 1 ) : ?>
				<div style="margin-top:14px;display:flex;gap:6px;flex-wrap:wrap;">
					<?php for ( $i = 1; $i <= min( 20, (int) $query->max_num_pages ); $i++ ) : ?>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=cogs&paged_cogs=' . $i . ( '' !== $search ? '&s_cogs=' . rawurlencode( $search ) : '' ) . ( $only_miss ? '&missing=1' : '' ) ) ); ?>" class="button <?php echo $paged === $i ? 'button-primary' : ''; ?>">
							<?php echo esc_html( (string) $i ); ?>
						</a>
					<?php endfor; ?>
				</div>
			<?php endif; ?>
		</div>

		<script>
		(function(){
			var tbl = document.getElementById('wsp_cogs_editor_table');
			if (!tbl) return;
			var ajaxUrl = <?php echo wp_json_encode( $ajax_url ); ?>;
			var nonce   = <?php echo wp_json_encode( $nonce ); ?>;
			function saveRow(tr){
				var pid  = tr.getAttribute('data-pid');
				var inp  = tr.querySelector('[data-wsp-cogs-val]');
				var btn  = tr.querySelector('[data-wsp-save-cogs]');
				var stat = tr.querySelector('.wsp-c-stat');
				if (!pid || !inp || !btn) return;
				btn.disabled = true;
				var fd = new FormData();
				fd.append('action', 'wsp_roi_save_product_cogs');
				fd.append('nonce', nonce);
				fd.append('product_id', pid);
				fd.append('cogs', inp.value);
				fetch(ajaxUrl, { method:'POST', body:fd, credentials:'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(res){
						btn.disabled = false;
						if (res && res.success && res.data) {
							var d = res.data;
							var pCell = tr.querySelector('.wsp-c-profit');
							var mCell = tr.querySelector('.wsp-c-margin');
							var kCell = tr.querySelector('.wsp-c-markup');
							if (pCell) {
								pCell.innerHTML = d.profit_html || '—';
								pCell.style.color = d.is_pos ? '#047857' : '#b91c1c';
							}
							if (mCell) mCell.innerHTML = '<strong>' + (d.margin_pct || '—') + '</strong>';
							if (kCell) kCell.textContent = d.markup_pct || '—';
							if (stat) { stat.textContent = '✓'; stat.style.color = '#059669'; }
						} else if (stat) {
							stat.textContent = '!'; stat.style.color = '#dc2626';
						}
					})
					.catch(function(){ btn.disabled = false; });
			}
			tbl.addEventListener('click', function(ev){
				var btn = ev.target && ev.target.closest ? ev.target.closest('[data-wsp-save-cogs]') : null;
				if (!btn) return;
				saveRow(btn.closest('tr'));
			});
			tbl.addEventListener('keydown', function(ev){
				if (ev.key === 'Enter' && ev.target && ev.target.matches('[data-wsp-cogs-val]')) {
					ev.preventDefault();
					saveRow(ev.target.closest('tr'));
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Tab 4: Customer Intelligence, New vs Returning, LTV & RFM Segmentation.
	 */
	private static function render_tab_customers( array $curr ): void {
		$pnl  = $curr['pnl'];
		$ck   = (array) ( $curr['customer_kpis'] ?? array() );
		$rfm  = (array) ( $ck['rfm'] ?? array() );
		$list = (array) ( $curr['customers'] ?? array() );
		?>
		<div class="wsp-roi-kpi-grid">
			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Unique Buyers', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo esc_html( number_format_i18n( (int) ( $ck['unique_customers'] ?? 0 ) ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Mean Period LTV: %s', 'wsp-elementor-product' ), wp_kses_post( self::money( (float) ( $ck['avg_clv'] ?? 0 ) ) ) ); ?></span>
			</div>
			<div class="wsp-roi-kpi is-highlight">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Repeat Purchase Rate', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo esc_html( (string) ( $ck['repeat_rate_pct'] ?? 0 ) ); ?>%</strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( '%d multi-order customers in window', 'wsp-elementor-product' ), (int) ( $ck['repeat_customers'] ?? 0 ) ); ?></span>
			</div>
			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'New vs. Returning Orders', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo esc_html( number_format_i18n( (int) $pnl['new_cust_orders'] ) ); ?> / <?php echo esc_html( number_format_i18n( (int) $pnl['ret_cust_orders'] ) ); ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'Returning Rev: %s', 'wsp-elementor-product' ), wp_kses_post( self::money( (float) $pnl['ret_cust_rev'] ) ) ); ?></span>
			</div>
			<div class="wsp-roi-kpi">
				<span class="wsp-roi-kpi-lbl"><?php esc_html_e( 'Customer Acquisition Cost (CAC)', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-roi-kpi-val"><?php echo (float) $pnl['cac'] > 0 ? wp_kses_post( self::money( (float) $pnl['cac'] ) ) : '—'; ?></strong>
				<span class="wsp-roi-kpi-sub"><?php printf( esc_html__( 'VIP: %1$d · Loyal: %2$d · At-Risk: %3$d', 'wsp-elementor-product' ), (int) ( $rfm['vip'] ?? 0 ), (int) ( $rfm['loyal'] ?? 0 ), (int) ( $rfm['at_risk'] ?? 0 ) ); ?></span>
			</div>
		</div>

		<div class="wsp-hub-card">
			<h3 style="margin-top:0;"><?php esc_html_e( 'Top Customers by Revenue, Net Profit & RFM Segment', 'wsp-elementor-product' ); ?></h3>
			<?php if ( empty( $list ) ) : ?>
				<p style="color:#64748b;"><?php esc_html_e( 'No customer purchases recorded in this period.', 'wsp-elementor-product' ); ?></p>
			<?php else : ?>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Customer', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'RFM Segment', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Orders', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Units', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Net Spent (CLV)', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Net Profit Generated', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Last Order', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php
						$seg_map = array(
							'vip'     => array( __( 'VIP Champion', 'wsp-elementor-product' ), 'is-green' ),
							'loyal'   => array( __( 'Loyal Repeater', 'wsp-elementor-product' ), 'is-gold' ),
							'new'     => array( __( 'Recent Buyer', 'wsp-elementor-product' ), 'is-slate' ),
							'at_risk' => array( __( 'At-Risk (>75d)', 'wsp-elementor-product' ), 'is-red' ),
						);
						foreach ( $list as $c ) :
							$sm = $seg_map[ $c['segment'] ?? 'new' ] ?? $seg_map['new'];
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( (string) $c['name'] ); ?></strong>
									<?php if ( '' !== (string) $c['email'] ) : ?><div style="font-size:11px;color:#64748b;"><?php echo esc_html( (string) $c['email'] ); ?></div><?php endif; ?>
								</td>
								<td><span class="wsp-badge <?php echo esc_attr( $sm[1] ); ?>"><?php echo esc_html( $sm[0] ); ?></span></td>
								<td><?php echo esc_html( number_format_i18n( (int) $c['orders'] ) ); ?></td>
								<td><?php echo esc_html( number_format_i18n( (int) $c['units'] ) ); ?></td>
								<td><strong><?php echo wp_kses_post( self::money( (float) $c['revenue'] ) ); ?></strong></td>
								<td style="font-weight:700;color:<?php echo (float) $c['net_profit'] >= 0 ? '#047857' : '#b91c1c'; ?>;"><?php echo wp_kses_post( self::money( (float) $c['net_profit'] ) ); ?></td>
								<td><?php echo esc_html( (string) $c['last_date'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Tab 5: Marketing Ad Spend Ledger (ROAS/POAS) & Accounting Overhead Settings.
	 */
	private static function render_tab_marketing( array $win, array $curr, array $fcfg ): void {
		$ad_data  = (array) ( $curr['ad_spend'] ?? array() );
		$pnl      = $curr['pnl'];
		$channels = self::get_ad_channels();
		$all_st   = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array( 'wc-processing' => 'Processing', 'wc-completed' => 'Completed' );
		$cur_st   = (array) ( $fcfg['counted_statuses'] ?? array( 'wc-processing', 'wc-completed' ) );
		?>
		<div class="wsp-roi-split">
			<div class="wsp-hub-card" style="margin:0;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Log Marketing / Ad Spend (For MER, POAS & CAC)', 'wsp-elementor-product' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:10px;">
					<?php wp_nonce_field( 'wsp_roi_add_ad_spend' ); ?>
					<input type="hidden" name="action" value="wsp_roi_add_ad_spend" />
					<div>
						<label><strong><?php esc_html_e( 'Channel', 'wsp-elementor-product' ); ?></strong></label><br/>
						<select name="channel" style="width:100%;">
							<?php foreach ( $channels as $ck => $clbl ) : ?>
								<option value="<?php echo esc_attr( $ck ); ?>"><?php echo esc_html( $clbl ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<div>
						<label><strong><?php esc_html_e( 'Date', 'wsp-elementor-product' ); ?></strong></label><br/>
						<input type="date" name="spend_date" value="<?php echo esc_attr( current_time( 'Y-m-d' ) ); ?>" style="width:100%;" required />
					</div>
					<div>
						<label><strong><?php esc_html_e( 'Campaign Name', 'wsp-elementor-product' ); ?></strong></label><br/>
						<input type="text" name="campaign_name" placeholder="e.g. Jewelry PMax DE" style="width:100%;" />
					</div>
					<div>
						<label><strong><?php esc_html_e( 'Spend Amount', 'wsp-elementor-product' ); ?></strong></label><br/>
						<input type="number" step="0.01" min="0.01" name="spend_amount" placeholder="150.00" style="width:100%;" required />
					</div>
					<div>
						<label><strong><?php esc_html_e( 'Clicks (Optional)', 'wsp-elementor-product' ); ?></strong></label><br/>
						<input type="number" min="0" name="clicks" value="0" style="width:100%;" />
					</div>
					<div>
						<label><strong><?php esc_html_e( 'Impressions (Optional)', 'wsp-elementor-product' ); ?></strong></label><br/>
						<input type="number" min="0" name="impressions" value="0" style="width:100%;" />
					</div>
					<div style="grid-column:1 / -1;">
						<button type="submit" class="button button-primary"><?php esc_html_e( '+ Add Ad Spend Entry', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>

				<hr style="margin:18px 0;" />
				<h4><?php esc_html_e( 'Channel Spend Summary (Current Date Window)', 'wsp-elementor-product' ); ?></h4>
				<?php if ( empty( $ad_data['by_channel'] ) ) : ?>
					<p style="color:#64748b;"><?php esc_html_e( 'No ad spend logged for this window yet.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Channel', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Spend', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Clicks', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'CPC', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $ad_data['by_channel'] as $ch_r ) :
								$cpc = (int) $ch_r['clicks'] > 0 ? ( (float) $ch_r['spend'] / (int) $ch_r['clicks'] ) : 0.0;
								?>
								<tr>
									<td><strong><?php echo esc_html( (string) $ch_r['label'] ); ?></strong></td>
									<td><?php echo wp_kses_post( self::money( (float) $ch_r['spend'] ) ); ?></td>
									<td><?php echo esc_html( number_format_i18n( (int) $ch_r['clicks'] ) ); ?></td>
									<td><?php echo $cpc > 0 ? wp_kses_post( self::money( $cpc ) ) : '—'; ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<div class="wsp-hub-card" style="margin:0;">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Store Accounting, Gateway Fees & Overhead Rules', 'wsp-elementor-product' ); ?></h3>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;flex-direction:column;gap:10px;">
					<?php wp_nonce_field( 'wsp_roi_save_finance_settings' ); ?>
					<input type="hidden" name="action" value="wsp_roi_save_finance_settings" />
					<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
						<div>
							<label><strong><?php esc_html_e( 'Gateway Fee %', 'wsp-elementor-product' ); ?></strong></label><br/>
							<input type="number" step="0.01" min="0" name="gateway_fee_pct" value="<?php echo esc_attr( (string) $fcfg['gateway_fee_pct'] ); ?>" style="width:100%;" />
						</div>
						<div>
							<label><strong><?php esc_html_e( 'Gateway Fixed Fee / Order', 'wsp-elementor-product' ); ?></strong></label><br/>
							<input type="number" step="0.01" min="0" name="gateway_fee_fixed" value="<?php echo esc_attr( (string) $fcfg['gateway_fee_fixed'] ); ?>" style="width:100%;" />
						</div>
						<div>
							<label><strong><?php esc_html_e( 'Packaging / Gift Box Cost / Order', 'wsp-elementor-product' ); ?></strong></label><br/>
							<input type="number" step="0.01" min="0" name="packaging_cost_order" value="<?php echo esc_attr( (string) $fcfg['packaging_cost_order'] ); ?>" style="width:100%;" />
						</div>
						<div>
							<label><strong><?php esc_html_e( 'Fallback COGS % (If Product Cost Blank)', 'wsp-elementor-product' ); ?></strong></label><br/>
							<input type="number" step="0.1" min="0" max="100" name="default_cogs_pct" value="<?php echo esc_attr( (string) $fcfg['default_cogs_pct'] ); ?>" style="width:100%;" />
						</div>
						<div>
							<label><strong><?php esc_html_e( 'Actual Shipping Cost Mode', 'wsp-elementor-product' ); ?></strong></label><br/>
							<select name="shipping_cost_mode" style="width:100%;">
								<option value="charged" <?php selected( $fcfg['shipping_cost_mode'], 'charged' ); ?>><?php esc_html_e( 'Equal to Shipping Charged (Break-even)', 'wsp-elementor-product' ); ?></option>
								<option value="fixed" <?php selected( $fcfg['shipping_cost_mode'], 'fixed' ); ?>><?php esc_html_e( 'Fixed Cost Paid per Order', 'wsp-elementor-product' ); ?></option>
								<option value="pct_of_charged" <?php selected( $fcfg['shipping_cost_mode'], 'pct_of_charged' ); ?>><?php esc_html_e( '% of Charged Shipping', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div>
							<label><strong><?php esc_html_e( 'Fixed Shipping Cost / Order', 'wsp-elementor-product' ); ?></strong></label><br/>
							<input type="number" step="0.01" min="0" name="shipping_fixed_cost" value="<?php echo esc_attr( (string) $fcfg['shipping_fixed_cost'] ); ?>" style="width:100%;" />
						</div>
						<div>
							<label><strong><?php esc_html_e( '% of Charged Shipping (if % Mode)', 'wsp-elementor-product' ); ?></strong></label><br/>
							<input type="number" step="0.1" min="0" max="500" name="shipping_pct_of_charged" value="<?php echo esc_attr( (string) $fcfg['shipping_pct_of_charged'] ); ?>" style="width:100%;" />
						</div>
						<div>
							<label><strong><?php esc_html_e( 'MER / Blended ROAS Status', 'wsp-elementor-product' ); ?></strong></label><br/>
							<div style="padding:6px 10px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:6px;font-size:12px;">
								<?php
								printf(
									/* translators: 1: MER, 2: Break-even ROAS */
									esc_html__( 'MER: %1$sx · Break-Even ROAS: %2$sx', 'wsp-elementor-product' ),
									esc_html( (string) $pnl['mer'] ),
									esc_html( (string) $pnl['break_even_roas'] )
								);
								?>
							</div>
						</div>
					</div>
					<div>
						<label>
							<input type="checkbox" name="exclude_tax_from_rev" value="1" <?php checked( $fcfg['exclude_tax_from_rev'], 'yes' ); ?> />
							<strong><?php esc_html_e( 'Exclude Taxes (VAT / MwSt) from Net Revenue & Profit Margins (Recommended)', 'wsp-elementor-product' ); ?></strong>
						</label>
					</div>
					<div>
						<label>
							<input type="checkbox" name="auto_snapshot_cogs" value="1" <?php checked( $fcfg['auto_snapshot_cogs'], 'yes' ); ?> />
							<strong><?php esc_html_e( 'Lock historical product COGS on order items at checkout', 'wsp-elementor-product' ); ?></strong>
						</label>
					</div>
					<div>
						<strong><?php esc_html_e( 'Order Statuses Counted in P&L:', 'wsp-elementor-product' ); ?></strong>
						<div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:4px;">
							<?php foreach ( $all_st as $st_k => $st_lbl ) : ?>
								<label style="display:inline-flex;align-items:center;gap:4px;">
									<input type="checkbox" name="counted_statuses[]" value="<?php echo esc_attr( $st_k ); ?>" <?php checked( in_array( $st_k, $cur_st, true ) ); ?> />
									<span><?php echo esc_html( $st_lbl ); ?></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
					<div>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Accounting Rules', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>
			</div>
		</div>

		<?php if ( ! empty( $ad_data['entries'] ) ) : ?>
			<div class="wsp-hub-card">
				<h3 style="margin-top:0;"><?php esc_html_e( 'Logged Ad Spend Entries', 'wsp-elementor-product' ); ?></h3>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Date', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Channel', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Campaign', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Spend', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Clicks / Impr.', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Action', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $ad_data['entries'] as $ent ) : ?>
							<tr>
								<td><?php echo esc_html( (string) $ent['spend_date'] ); ?></td>
								<td><?php echo esc_html( $channels[ $ent['channel'] ?? 'other' ] ?? (string) $ent['channel'] ); ?></td>
								<td><?php echo esc_html( (string) ( $ent['campaign_name'] ?: '—' ) ); ?></td>
								<td><strong><?php echo wp_kses_post( self::money( (float) $ent['spend_amount'] ) ); ?></strong></td>
								<td><?php echo esc_html( number_format_i18n( (int) $ent['clicks'] ) . ' / ' . number_format_i18n( (int) $ent['impressions'] ) ); ?></td>
								<td>
									<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=wsp_roi_delete_ad_spend&id=' . absint( $ent['id'] ) ), 'wsp_roi_delete_ad_spend' ) ); ?>" style="color:#b91c1c;" onclick="return confirm('<?php echo esc_js( __( 'Delete this ad spend entry?', 'wsp-elementor-product' ) ); ?>');">
										<?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?>
									</a>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		<?php endif; ?>
		<?php
	}
}
