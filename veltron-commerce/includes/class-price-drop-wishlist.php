<?php
/**
 * Smart Price Drop Alerts & Wishlist Analytics Engine.
 *
 * Provides:
 *  - Ultra-lightweight indexed SQL table (`wsp_product_signals`) for Price Drop Alerts & Wishlist signals
 *  - Single-product Price Drop Alert trigger & modal/inline UI (supports Simple & Variable products)
 *  - Zero-false-positive price drop detector (hooked to WC product/variation saves, meta updates & hourly cron audit)
 *  - Async batched multilingual HTML price-drop email notifications with HMAC unsubscribe links
 *  - Customer My Account Dashboard section ("Price Alerts & Wishlist")
 *  - Admin Hub analytics page showing which customers watch which products & top wishlisted/watched items
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Price_Drop_Wishlist {

	const OPTION_KEY        = 'wsp_price_drop_settings';
	const DB_VER_OPT        = 'wsp_signals_db_ver';
	const DB_VERSION        = '1.0.3';
	const DB_ERR_OPT        = 'wsp_signals_last_sql_err';
	const MENU_SLUG         = 'wsp-price-alerts';
	const NONCE_ADMIN       = 'wsp_pda_admin_save';
	const NONCE_ACTION      = 'wsp_pda_row_action';
	const NONCE_EXPORT      = 'wsp_pda_export_csv';
	const AJAX_SUBSCRIBE    = 'wsp_price_alert_subscribe';
	const AJAX_TOGGLE       = 'wsp_price_alert_toggle';
	const AJAX_REMOVE       = 'wsp_price_alert_remove';
	const AJAX_WISHLIST     = 'wsp_track_product_signal';
	const AJAX_GET_DRAFT    = 'wsp_pda_get_draft';
	const AJAX_SEND_EMAIL   = 'wsp_pda_send_email';
	const AJAX_SEND_ALL     = 'wsp_pda_send_all_dropped';
	const AJAX_MARK_SEEN    = 'wsp_pda_mark_requests_seen';
	const SEEN_SIGNAL_OPT   = 'wsp_pda_seen_max_signal_id';
	const CRON_HOURLY       = 'wsp_price_drop_hourly_audit';
	const CRON_DISPATCH     = 'wsp_price_drop_dispatch_product';
	const CRON_RESTOCK      = 'wsp_restock_dispatch_product';
	const ACCOUNT_ENDPOINT  = 'wsp-price-alerts';

	/**
	 * Cached config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Guard against duplicate checks within the same PHP request.
	 *
	 * @var array<int, bool>
	 */
	private static $checked_products = array();

	/**
	 * Track if price drop box already rendered on current product page.
	 *
	 * @var array<int, bool>
	 */
	private static $rendered_products = array();

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 26 );
			add_action( 'admin_post_' . self::NONCE_ADMIN, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_ACTION, array( __CLASS__, 'handle_admin_row_action' ) );
			add_action( 'admin_post_' . self::NONCE_EXPORT, array( __CLASS__, 'handle_export_csv' ) );
			add_action( 'wp_ajax_' . self::AJAX_GET_DRAFT, array( __CLASS__, 'ajax_get_watcher_draft' ) );
			add_action( 'wp_ajax_' . self::AJAX_SEND_EMAIL, array( __CLASS__, 'ajax_send_watcher_email' ) );
			add_action( 'wp_ajax_' . self::AJAX_SEND_ALL, array( __CLASS__, 'ajax_send_all_dropped_emails' ) );
			add_action( 'wp_ajax_' . self::AJAX_MARK_SEEN, array( __CLASS__, 'ajax_mark_requests_seen' ) );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'init', array( __CLASS__, 'maybe_install_schema' ), 6 );
		add_action( 'init', array( __CLASS__, 'register_account_endpoint' ), 0 );
		add_filter( 'query_vars', array( __CLASS__, 'add_query_vars' ) );
		add_filter( 'woocommerce_get_query_vars', array( __CLASS__, 'add_wc_query_vars' ) );
		add_action( 'woocommerce_account_' . self::ACCOUNT_ENDPOINT . '_endpoint', array( __CLASS__, 'render_account_endpoint' ) );
		add_action( 'init', array( __CLASS__, 'handle_unsubscribe_request' ), 12 );

		// Lightweight hourly audit + async product price-drop & restock waitlist dispatchers.
		add_action( 'wp', array( __CLASS__, 'maybe_schedule_cron' ) );
		add_action( self::CRON_HOURLY, array( __CLASS__, 'run_hourly_price_audit' ) );
		add_action( self::CRON_DISPATCH, array( __CLASS__, 'dispatch_price_drop_for_product' ), 10, 1 );
		add_action( self::CRON_RESTOCK, array( __CLASS__, 'dispatch_restock_for_product' ), 10, 1 );

		// Zero-false-positive WooCommerce price & stock status detectors.
		add_action( 'woocommerce_update_product', array( __CLASS__, 'schedule_product_price_check' ), 25, 1 );
		add_action( 'woocommerce_update_product_variation', array( __CLASS__, 'schedule_variation_price_check' ), 25, 1 );
		add_action( 'woocommerce_save_product_variation', array( __CLASS__, 'schedule_variation_price_check' ), 25, 1 );
		add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'schedule_product_price_check' ), 45, 1 );
		add_action( 'updated_post_meta', array( __CLASS__, 'on_post_meta_price_updated' ), 20, 4 );
		add_action( 'woocommerce_product_set_stock_status', array( __CLASS__, 'on_stock_status_changed' ), 20, 3 );
		add_action( 'woocommerce_variation_set_stock_status', array( __CLASS__, 'on_variation_stock_status_changed' ), 20, 3 );

		// Independent storefront asset assurance (does not depend on Smart_Recommendations being enabled).
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'ensure_frontend_assets' ), 96 );

		// Single-product hooks covering classic WooCommerce, Elementor, and WoodMart Layout Builder.
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_standard_product_hook' ), 28 );
		add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'render_standard_product_hook' ), 12 );
		add_shortcode( 'wsp_price_alert_button', array( __CLASS__, 'shortcode_price_alert_button' ) );

		// Lightweight AJAX endpoints (logged-in + guest price alerts & wishlist tracking).
		add_action( 'wp_ajax_' . self::AJAX_SUBSCRIBE, array( __CLASS__, 'ajax_subscribe' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_SUBSCRIBE, array( __CLASS__, 'ajax_subscribe' ) );
		add_action( 'wp_ajax_' . self::AJAX_TOGGLE, array( __CLASS__, 'ajax_toggle_price_alert' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_TOGGLE, array( __CLASS__, 'ajax_toggle_price_alert' ) );
		add_action( 'wp_ajax_' . self::AJAX_REMOVE, array( __CLASS__, 'ajax_remove' ) );
		add_action( 'wp_ajax_' . self::AJAX_WISHLIST, array( __CLASS__, 'ajax_track_wishlist' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_WISHLIST, array( __CLASS__, 'ajax_track_wishlist' ) );

		// Native integration with WoodMart, YITH, WPC Wishlist, and WooCommerce behavior hooks.
		add_action( 'wp_ajax_woodmart_add_to_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_nopriv_woodmart_add_to_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_woodmart_remove_from_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_nopriv_woodmart_remove_from_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'woodmart_added_to_wishlist', array( __CLASS__, 'hook_woodmart_action_added' ), 10, 3 );
		add_action( 'woodmart_removed_from_wishlist', array( __CLASS__, 'hook_woodmart_action_removed' ), 10, 3 );
		add_action( 'yith_wcwl_added_to_wishlist', array( __CLASS__, 'hook_yith_action_added' ), 10, 3 );
		add_action( 'yith_wcwl_removed_from_wishlist', array( __CLASS__, 'hook_yith_action_removed' ), 10, 3 );
		add_action( 'wp_ajax_add_to_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_nopriv_add_to_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_remove_from_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_nopriv_remove_from_wishlist', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_woosw_add', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_nopriv_woosw_add', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_woosw_remove', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'wp_ajax_nopriv_woosw_remove', array( __CLASS__, 'hook_external_wishlist_ajax' ), 1 );
		add_action( 'tinvwl_wishlist_add_product', array( __CLASS__, 'hook_tinvwl_added' ), 10, 2 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'hook_wc_add_to_cart' ), 25, 6 );
		add_action( 'template_redirect', array( __CLASS__, 'hook_track_product_page_visit' ), 30 );
	}

	/**
	 * Table name for compact signals (`price_alert` & `wishlist`).
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_product_signals';
	}

	/**
	 * Check if Price Drop & Wishlist Analytics Engine is enabled and licensed.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'price_drop_wishlist' ) ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Default module settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'enabled'                  => 'yes',
			'show_on_product_page'     => 'yes',
			'button_position'          => 'below_price',
			'allow_guest_email'        => 'yes',
			'allow_target_price'       => 'no',
			'min_drop_percent'         => 1.0,
			'only_instock'             => 'yes',
			'hourly_cron_audit'        => 'yes',
			'batch_size'               => 25,
			'track_wishlist_analytics' => 'yes',
			'enable_restock_waitlist'  => 'yes',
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
		self::$config_cache = array_merge( self::get_defaults(), $saved );
		return self::$config_cache;
	}

	/**
	 * Persist updated config.
	 *
	 * @param array<string, mixed> $config Config array.
	 */
	public static function save_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$config_cache = null;
	}

	/**
	 * Ensure frontend JS/CSS assets are loaded whenever Price Drop or Wishlist tracking applies,
	 * even if Smart_Recommendations is disabled or a custom WoodMart/Elementor layout is used.
	 */
	public static function ensure_frontend_assets(): void {
		if ( is_admin() || ! function_exists( 'is_woocommerce' ) ) {
			return;
		}
		if ( is_checkout() ) {
			return;
		}
		$is_ctx = is_woocommerce() || is_cart() || is_account_page() || is_front_page() || is_home();
		if ( ! $is_ctx ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::enqueue_assets();
		}
	}

	/**
	 * Create compact indexed table lazily once per version or whenever missing.
	 * Uses ASCII encoding on `email_hash` so `uniq_user_signal` never triggers InnoDB 767-byte key-length errors.
	 *
	 * @param bool $force Force schema creation check.
	 */
	public static function maybe_install_schema( bool $force = false ): void {
		global $wpdb;
		$table   = self::table_name();
		$prev    = (string) get_option( self::DB_VER_OPT, '' );
		$missing = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		if ( ! $force && ! $missing && $prev === self::DB_VERSION ) {
			return;
		}

		$charset = $wpdb->get_charset_collate();

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$sql = "CREATE TABLE {$table} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			signal_type VARCHAR(16) NOT NULL DEFAULT 'price_alert',
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			email_hash VARCHAR(80) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT '',
			contact_email VARCHAR(190) NOT NULL DEFAULT '',
			lang VARCHAR(8) NOT NULL DEFAULT 'en',
			product_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			variation_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			registered_price DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
			target_price DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
			last_notified_price DECIMAL(14,4) NOT NULL DEFAULT 0.0000,
			status VARCHAR(20) NOT NULL DEFAULT 'active',
			notify_count INT(10) UNSIGNED NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			last_notified_at DATETIME NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uniq_user_signal (signal_type, user_id, product_id, variation_id, email_hash(40)),
			KEY idx_prod_status (product_id, signal_type, status),
			KEY idx_type_created (signal_type, status, created_at),
			KEY idx_user (user_id, signal_type, status)
		) {$charset};";

		dbDelta( $sql );

		// Direct fallback if dbDelta silently skipped table creation (e.g. legacy InnoDB prefix limits).
		$still_missing = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $still_missing ) {
			$prev_err = $wpdb->last_error;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$wpdb->query( str_replace( "CREATE TABLE {$table}", "CREATE TABLE IF NOT EXISTS {$table}", $sql ) );
			if ( '' !== (string) $wpdb->last_error ) {
				update_option( self::DB_ERR_OPT, (string) $wpdb->last_error, false );
			} elseif ( '' !== $prev_err ) {
				update_option( self::DB_ERR_OPT, $prev_err, false );
			}
		} else {
			// Ensure existing tables safely widen `email_hash` and drop oversized legacy indexes.
			if ( '' !== $prev && version_compare( $prev, '1.0.3', '<' ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				@$wpdb->query( "ALTER TABLE {$table} MODIFY email_hash VARCHAR(80) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT ''" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
			delete_option( self::DB_ERR_OPT );
		}

		// One-time migration on 1.0.0 -> 1.0.1: ensure optional target price input stays off by default.
		if ( '' !== $prev && version_compare( $prev, '1.0.1', '<' ) ) {
			$saved = get_option( self::OPTION_KEY, array() );
			if ( is_array( $saved ) && isset( $saved['allow_target_price'] ) ) {
				$saved['allow_target_price'] = 'no';
				self::save_config( $saved );
			}
		}

		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			update_option( self::DB_VER_OPT, self::DB_VERSION, true );
		}
	}

	/**
	 * Schedule lightweight hourly audit cron.
	 */
	public static function maybe_schedule_cron(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['hourly_cron_audit'] ?? 'yes' ) ) {
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_HOURLY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'hourly', self::CRON_HOURLY );
		}
	}

	/**
	 * Unschedule crons and Action Scheduler jobs on plugin deactivation.
	 */
	public static function unschedule_cron(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::CRON_DISPATCH, array(), 'veltron-commerce' );
			as_unschedule_all_actions( self::CRON_RESTOCK, array(), 'veltron-commerce' );
		}
		if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
			wp_clear_scheduled_hook( self::CRON_HOURLY );
			wp_clear_scheduled_hook( self::CRON_DISPATCH );
			wp_clear_scheduled_hook( self::CRON_RESTOCK );
		}
	}

	/**
	 * Register WooCommerce My Account endpoint for Price Alerts & Wishlist.
	 */
	public static function register_account_endpoint(): void {
		add_rewrite_endpoint( self::ACCOUNT_ENDPOINT, EP_ROOT | EP_PAGES );
	}

	/**
	 * Add query var.
	 *
	 * @param array<int, string> $vars Query vars.
	 * @return array<int, string>
	 */
	public static function add_query_vars( array $vars ): array {
		if ( ! in_array( self::ACCOUNT_ENDPOINT, $vars, true ) ) {
			$vars[] = self::ACCOUNT_ENDPOINT;
		}
		return $vars;
	}

	/**
	 * Register endpoint in WooCommerce query vars.
	 *
	 * @param array<string, string> $vars WC query vars.
	 * @return array<string, string>
	 */
	public static function add_wc_query_vars( array $vars ): array {
		$vars[ self::ACCOUNT_ENDPOINT ] = self::ACCOUNT_ENDPOINT;
		return $vars;
	}

	/**
	 * Compute canonical numeric price for a product or variation.
	 * Consistent single source used both on subscription and on price drop comparison to avoid tax/rounding false positives.
	 */
	public static function get_canonical_product_price( \WC_Product $product, int $variation_id = 0 ): float {
		$target = $product;
		if ( $variation_id > 0 && $product->is_type( 'variable' ) ) {
			$var = wc_get_product( $variation_id );
			if ( $var instanceof \WC_Product && (int) $var->get_parent_id() === (int) $product->get_id() ) {
				$target = $var;
			}
		}

		$raw = $target->get_price( 'edit' );
		if ( '' === (string) $raw || (float) $raw <= 0 ) {
			$raw = $target->get_price();
		}
		if ( ( '' === (string) $raw || (float) $raw <= 0 ) && $target->is_type( 'variable' ) && method_exists( $target, 'get_variation_price' ) ) {
			$raw = $target->get_variation_price( 'min', true );
			if ( '' === (string) $raw || (float) $raw <= 0 ) {
				$raw = $target->get_variation_price( 'min', false );
			}
		}
		if ( ( '' === (string) $raw || (float) $raw <= 0 ) ) {
			$raw = $target->get_sale_price() ?: $target->get_regular_price();
		}
		if ( ( '' === (string) $raw || (float) $raw <= 0 ) && $target->is_type( 'variable' ) ) {
			foreach ( (array) $target->get_children() as $cid ) {
				$child = wc_get_product( (int) $cid );
				if ( $child instanceof \WC_Product && (float) $child->get_price() > 0 ) {
					$raw = $child->get_price();
					break;
				}
			}
		}
		if ( ( '' === (string) $raw || (float) $raw <= 0 ) && function_exists( 'wc_get_price_to_display' ) ) {
			$raw = wc_get_price_to_display( $target );
		}

		return max( 0.0, round( (float) $raw, 4 ) );
	}

	/**
	 * Normalize guest or customer email hash for deduping (strictly 64-char hex SHA-256).
	 */
	private static function hash_identifier( int $user_id, string $email = '', string $guest_token = '' ): string {
		if ( $user_id > 0 ) {
			return hash( 'sha256', 'uid:' . (string) $user_id );
		}
		$clean = strtolower( trim( $email ) );
		if ( '' !== $clean ) {
			return hash( 'sha256', 'email:' . $clean );
		}
		$tok = preg_replace( '/[^a-zA-Z0-9_-]/', '', $guest_token );
		return '' !== $tok ? hash( 'sha256', 'tok:' . $tok ) : '';
	}

	/**
	 * Build HMAC signature for secure 1-click email unsubscribe links.
	 */
	private static function make_unsub_token( int $signal_id, string $email ): string {
		$secret = defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : (string) wp_salt( 'auth' );
		return substr( hash_hmac( 'sha256', $signal_id . '|' . strtolower( trim( $email ) ), $secret ), 0, 24 );
	}

	/**
	 * Handle 1-click unsubscribe links from price drop emails.
	 */
	public static function handle_unsubscribe_request(): void {
		if ( empty( $_GET['wsp_pda_unsub'] ) || empty( $_GET['sig'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$signal_id = absint( wp_unslash( $_GET['wsp_pda_unsub'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig       = sanitize_text_field( wp_unslash( (string) $_GET['sig'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $signal_id <= 0 || '' === $sig ) {
			return;
		}
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT id, contact_email, user_id FROM {$table} WHERE id = %d AND signal_type = 'price_alert' LIMIT 1", $signal_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return;
		}
		$email = (string) ( $row['contact_email'] ?? '' );
		if ( '' === $email && ! empty( $row['user_id'] ) ) {
			$u = get_userdata( (int) $row['user_id'] );
			if ( $u ) {
				$email = (string) $u->user_email;
			}
		}
		$expected = self::make_unsub_token( $signal_id, $email );
		if ( ! hash_equals( $expected, $sig ) ) {
			return;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			$table,
			array(
				'status'     => 'removed',
				'updated_at' => current_time( 'mysql' ),
			),
			array( 'id' => $signal_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		wp_die(
			esc_html__( 'You have been unsubscribed from this product price drop alert.', 'wsp-elementor-product' ),
			esc_html__( 'Price Alert Unsubscribed', 'wsp-elementor-product' ),
			array( 'response' => 200, 'back_link' => true )
		);
	}

	/**
	 * Resolve a WooCommerce product by exact ID first, falling back to Polylang translation only if needed.
	 */
	private static function resolve_direct_product( int $product_id ): ?\WC_Product {
		if ( $product_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
			return null;
		}
		$p = wc_get_product( $product_id );
		if ( $p instanceof \WC_Product && 'trash' !== $p->get_status() ) {
			return $p;
		}
		$tr = Polylang_Compat::translate_post_id( $product_id );
		if ( $tr > 0 && $tr !== $product_id ) {
			$tp = wc_get_product( $tr );
			if ( $tp instanceof \WC_Product && 'trash' !== $tp->get_status() ) {
				return $tp;
			}
		}
		return null;
	}

	/**
	 * Subscribe or update a customer's Price Drop Alert for a product/variation.
	 *
	 * @return array{ok: bool, message: string, registered_price?: float, status?: string, signal_id?: int}
	 */
	public static function subscribe_price_alert( int $product_id, int $variation_id, int $user_id, string $email = '', float $target_price = 0.0, string $lang = '' ): array {
		self::maybe_install_schema();

		$product = self::resolve_direct_product( $product_id );
		if ( ! ( $product instanceof \WC_Product ) ) {
			return array( 'ok' => false, 'message' => __( 'Product is unavailable.', 'wsp-elementor-product' ) );
		}
		$product_id = (int) $product->get_id();

		$cfg = self::get_config();
		if ( $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user && '' === $email ) {
				$email = (string) $user->user_email;
			}
		} elseif ( 'yes' !== ( $cfg['allow_guest_email'] ?? 'yes' ) ) {
			return array( 'ok' => false, 'message' => __( 'Please sign in to set a price drop alert.', 'wsp-elementor-product' ) );
		}

		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return array( 'ok' => false, 'message' => __( 'Please enter a valid email address.', 'wsp-elementor-product' ) );
		}

		if ( $variation_id > 0 ) {
			$var_obj = wc_get_product( $variation_id );
			if ( ! ( $var_obj instanceof \WC_Product ) || (int) $var_obj->get_parent_id() !== $product_id ) {
				$variation_id = 0;
			}
		}

		$current_price = self::get_canonical_product_price( $product, $variation_id );
		if ( $current_price <= 0 ) {
			return array( 'ok' => false, 'message' => __( 'Price alert is not available for zero-priced items.', 'wsp-elementor-product' ) );
		}

		$target_clean = ( 'yes' === ( $cfg['allow_target_price'] ?? 'no' ) && $target_price > 0 && $target_price < $current_price )
			? round( $target_price, 4 )
			: 0.0;

		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$lang       = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::clamp_customer_lang( $lang ) : ( sanitize_key( substr( $lang, 0, 2 ) ) ?: 'en' );
		$email_hash = self::hash_identifier( $user_id, $email );
		$now        = current_time( 'mysql' );

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = (int) ( $user_id > 0
			? $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE signal_type = 'price_alert' AND user_id = %d AND product_id = %d AND variation_id = %d LIMIT 1",
					$user_id,
					$product_id,
					$variation_id
				)
			)
			: $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE signal_type = 'price_alert' AND user_id = 0 AND product_id = %d AND variation_id = %d AND email_hash = %s LIMIT 1",
					$product_id,
					$variation_id,
					$email_hash
				)
			) );

		$db_ok = false;
		$saved_id = $existing_id;
		if ( $existing_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$upd   = $wpdb->update(
				$table,
				array(
					'email_hash'          => $email_hash,
					'contact_email'       => $email,
					'lang'                => $lang,
					'registered_price'    => $current_price,
					'target_price'        => $target_clean,
					'last_notified_price' => 0.0,
					'status'              => 'active',
					'updated_at'          => $now,
				),
				array( 'id' => $existing_id ),
				array( '%s', '%s', '%s', '%f', '%f', '%f', '%s', '%s' ),
				array( '%d' )
			);
			$db_ok = ( false !== $upd );
		} else {
			$row_data = array(
				'signal_type'         => 'price_alert',
				'user_id'             => $user_id,
				'email_hash'          => $email_hash,
				'contact_email'       => $email,
				'lang'                => $lang,
				'product_id'          => $product_id,
				'variation_id'        => $variation_id,
				'registered_price'    => $current_price,
				'target_price'        => $target_clean,
				'last_notified_price' => 0.0,
				'status'              => 'active',
				'notify_count'        => 0,
				'created_at'          => $now,
				'updated_at'          => $now,
			);
			$row_fmt  = array( '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%f', '%s', '%d', '%s', '%s' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ins = $wpdb->insert( $table, $row_data, $row_fmt );
			if ( false === $ins ) {
				self::maybe_install_schema( true );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				@$wpdb->query( "ALTER TABLE {$table} MODIFY email_hash VARCHAR(80) CHARACTER SET ascii COLLATE ascii_general_ci NOT NULL DEFAULT ''" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$ins = $wpdb->insert( $table, $row_data, $row_fmt );
				if ( false === $ins ) {
					// If an oversized legacy unique index or duplicate legacy hash collides, normalize index and retry once.
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					@$wpdb->query( "ALTER TABLE {$table} DROP INDEX uniq_user_signal" ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$ins = $wpdb->insert( $table, $row_data, $row_fmt );
				}
			}
			$db_ok    = ( false !== $ins );
			$saved_id = $db_ok ? (int) $wpdb->insert_id : 0;
		}

		if ( ! $db_ok ) {
			if ( '' !== (string) $wpdb->last_error ) {
				update_option( self::DB_ERR_OPT, (string) $wpdb->last_error, false );
			}
			return array(
				'ok'      => false,
				'message' => __( 'Could not save your price drop alert to the database. Please try again.', 'wsp-elementor-product' ),
			);
		}

		delete_option( self::DB_ERR_OPT );
		if ( $user_id > 0 && class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::invalidate_user_profile( $user_id );
		}
		delete_transient( 'wsp_pda_top_stats_v1' );
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}

		return array(
			'ok'               => true,
			'status'           => 'active',
			'signal_id'        => $saved_id,
			'registered_price' => $current_price,
			'message'          => __( 'Price drop alert saved! We will notify you immediately when the price drops.', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Subscribe a customer or guest to a Back-in-Stock Waitlist alert for an out-of-stock product or variation.
	 *
	 * @return array<string, mixed>
	 */
	public static function subscribe_restock_alert( int $product_id, int $variation_id, int $user_id, string $email = '', string $lang = '' ): array {
		self::maybe_install_schema();

		$product = self::resolve_direct_product( $product_id );
		if ( ! ( $product instanceof \WC_Product ) ) {
			return array( 'ok' => false, 'message' => __( 'Product is unavailable.', 'wsp-elementor-product' ) );
		}
		$product_id = (int) $product->get_id();

		$cfg = self::get_config();
		if ( $user_id > 0 ) {
			$user = get_userdata( $user_id );
			if ( $user && '' === $email ) {
				$email = (string) $user->user_email;
			}
		} elseif ( 'yes' !== ( $cfg['allow_guest_email'] ?? 'yes' ) ) {
			return array( 'ok' => false, 'message' => __( 'Please sign in to join the restock waitlist.', 'wsp-elementor-product' ) );
		}

		$email = sanitize_email( $email );
		if ( ! is_email( $email ) ) {
			return array( 'ok' => false, 'message' => __( 'Please enter a valid email address.', 'wsp-elementor-product' ) );
		}

		if ( $variation_id > 0 ) {
			$var_obj = wc_get_product( $variation_id );
			if ( ! ( $var_obj instanceof \WC_Product ) || (int) $var_obj->get_parent_id() !== $product_id ) {
				$variation_id = 0;
			}
		}

		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$lang       = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::clamp_customer_lang( $lang ) : ( sanitize_key( substr( $lang, 0, 2 ) ) ?: 'en' );
		$email_hash = self::hash_identifier( $user_id, $email );
		$cur_price  = self::get_canonical_product_price( $product, $variation_id );
		$now        = current_time( 'mysql' );

		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = (int) ( $user_id > 0
			? $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE signal_type = 'restock' AND user_id = %d AND product_id = %d AND variation_id = %d LIMIT 1",
					$user_id,
					$product_id,
					$variation_id
				)
			)
			: $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE signal_type = 'restock' AND user_id = 0 AND product_id = %d AND variation_id = %d AND email_hash = %s LIMIT 1",
					$product_id,
					$variation_id,
					$email_hash
				)
			) );

		$db_ok    = false;
		$saved_id = $existing_id;
		if ( $existing_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$upd   = $wpdb->update(
				$table,
				array(
					'email_hash'       => $email_hash,
					'contact_email'    => $email,
					'lang'             => $lang,
					'registered_price' => $cur_price,
					'status'           => 'active',
					'updated_at'       => $now,
				),
				array( 'id' => $existing_id ),
				array( '%s', '%s', '%s', '%f', '%s', '%s' ),
				array( '%d' )
			);
			$db_ok = ( false !== $upd );
		} else {
			$ins = $wpdb->insert(
				$table,
				array(
					'signal_type'         => 'restock',
					'user_id'             => $user_id,
					'email_hash'          => $email_hash,
					'contact_email'       => $email,
					'lang'                => $lang,
					'product_id'          => $product_id,
					'variation_id'        => $variation_id,
					'registered_price'    => $cur_price,
					'target_price'        => 0.0,
					'last_notified_price' => 0.0,
					'status'              => 'active',
					'notify_count'        => 0,
					'created_at'          => $now,
					'updated_at'          => $now,
				),
				array( '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%f', '%s', '%d', '%s', '%s' )
			);
			$db_ok    = ( false !== $ins );
			$saved_id = $db_ok ? (int) $wpdb->insert_id : 0;
		}

		if ( ! $db_ok ) {
			return array(
				'ok'      => false,
				'message' => __( 'Could not add you to the restock waitlist. Please try again.', 'wsp-elementor-product' ),
			);
		}

		delete_transient( 'wsp_pda_top_stats_v1' );
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}

		return array(
			'ok'          => true,
			'signal_type' => 'restock',
			'status'      => 'active',
			'signal_id'   => $saved_id,
			'message'     => __( 'Added to Back-in-Stock Waitlist! We will notify you as soon as it is back.', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Track or toggle a lightweight Wishlist signal in SQL for admin analytics & personalized recommendations.
	 *
	 * @return array{ok: bool, active: bool}
	 */
	public static function track_wishlist_signal( int $product_id, int $user_id, string $guest_token = '', string $lang = '', string $force_state = '' ): array {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['track_wishlist_analytics'] ?? 'yes' ) ) {
			return array( 'ok' => true, 'active' => true );
		}
		self::maybe_install_schema();

		$product = self::resolve_direct_product( $product_id );
		if ( ! ( $product instanceof \WC_Product ) ) {
			return array( 'ok' => false, 'active' => false );
		}
		$product_id = (int) $product->get_id();

		$email_hash = self::hash_identifier( $user_id, '', $guest_token );
		if ( '' === $email_hash ) {
			return array( 'ok' => false, 'active' => false );
		}

		$email = '';
		if ( $user_id > 0 ) {
			$u = get_userdata( $user_id );
			if ( $u ) {
				$email = sanitize_email( (string) $u->user_email );
			}
		}

		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$lang  = sanitize_key( substr( $lang, 0, 2 ) ) ?: 'en';
		$price = self::get_canonical_product_price( $product, 0 );
		$now   = current_time( 'mysql' );

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, status FROM {$table} WHERE signal_type = 'wishlist' AND user_id = %d AND product_id = %d AND variation_id = 0 AND email_hash = %s LIMIT 1",
				$user_id,
				$product_id,
				$email_hash
			),
			ARRAY_A
		);

		$is_currently_active = is_array( $existing ) && 'active' === ( $existing['status'] ?? '' );
		if ( in_array( $force_state, array( 'add', 'active' ), true ) ) {
			$next_active = true;
		} elseif ( in_array( $force_state, array( 'remove', 'removed' ), true ) ) {
			$next_active = false;
		} else {
			$next_active = ! $is_currently_active;
		}
		$next_status = $next_active ? 'active' : 'removed';

		if ( is_array( $existing ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = $wpdb->update(
				$table,
				array(
					'status'           => $next_status,
					'registered_price' => $price,
					'lang'             => $lang,
					'contact_email'    => $email,
					'updated_at'       => $now,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%s', '%f', '%s', '%s', '%s' ),
				array( '%d' )
			);
			if ( false === $ok ) {
				self::maybe_install_schema( true );
			}
		} elseif ( $next_active ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ins = $wpdb->insert(
				$table,
				array(
					'signal_type'         => 'wishlist',
					'user_id'             => $user_id,
					'email_hash'          => $email_hash,
					'contact_email'       => $email,
					'lang'                => $lang,
					'product_id'          => $product_id,
					'variation_id'        => 0,
					'registered_price'    => $price,
					'target_price'        => 0.0,
					'last_notified_price' => 0.0,
					'status'              => 'active',
					'notify_count'        => 0,
					'created_at'          => $now,
					'updated_at'          => $now,
				),
				array( '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%f', '%s', '%d', '%s', '%s' )
			);
			if ( false === $ins ) {
				self::maybe_install_schema( true );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert(
					$table,
					array(
						'signal_type'         => 'wishlist',
						'user_id'             => $user_id,
						'email_hash'          => $email_hash,
						'contact_email'       => $email,
						'lang'                => $lang,
						'product_id'          => $product_id,
						'variation_id'        => 0,
						'registered_price'    => $price,
						'target_price'        => 0.0,
						'last_notified_price' => 0.0,
						'status'              => 'active',
						'notify_count'        => 0,
						'created_at'          => $now,
						'updated_at'          => $now,
					),
					array( '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%f', '%s', '%d', '%s', '%s' )
				);
			}
		}

		if ( $user_id > 0 && class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::invalidate_user_profile( $user_id );
		}
		delete_transient( 'wsp_pda_top_stats_v1' );
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}

		return array(
			'ok'     => true,
			'active' => $next_active,
		);
	}

	/**
	 * Build a stable guest token during server-side external wishlist AJAX (WoodMart / WPC / YITH).
	 */
	private static function resolve_external_guest_token(): string {
		foreach ( array( 'woodmart_wishlist_id', 'yith_wcwl_session', 'woosw_key' ) as $ck ) {
			if ( ! empty( $_COOKIE[ $ck ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				return 'ext_' . sanitize_text_field( wp_unslash( (string) $_COOKIE[ $ck ] ) );
			}
		}
		$ip = (string) ( $_SERVER['REMOTE_ADDR'] ?? '0' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$ua = (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return 'ext_' . substr( md5( $ip . '|' . $ua ), 0, 20 );
	}

	/**
	 * Intercept native WoodMart & WPC AJAX wishlist actions (priority 1 before theme wp_send_json exits).
	 */
	public static function hook_external_wishlist_ajax(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['track_wishlist_analytics'] ?? 'yes' ) ) {
			return;
		}
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pid    = 0;
		foreach ( array( 'product_id', 'add_to_wishlist', 'pid', 'id' ) as $k ) {
			if ( ! empty( $_REQUEST[ $k ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$pid = absint( wp_unslash( $_REQUEST[ $k ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
				if ( $pid > 0 ) {
					break;
				}
			}
		}
		if ( $pid <= 0 ) {
			return;
		}
		$state = ( false !== strpos( $action, 'remove' ) ) ? 'remove' : 'add';
		$uid   = is_user_logged_in() ? get_current_user_id() : 0;
		$tok   = 0 === $uid ? self::resolve_external_guest_token() : '';
		self::track_wishlist_signal( $pid, $uid, $tok, '', $state );
	}

	/**
	 * Hook into WoodMart added_to_wishlist action when fired.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function hook_woodmart_action_added( $product_id = 0 ): void {
		$pid = absint( $product_id );
		if ( $pid <= 0 ) {
			return;
		}
		$uid = is_user_logged_in() ? get_current_user_id() : 0;
		$tok = 0 === $uid ? self::resolve_external_guest_token() : '';
		self::track_wishlist_signal( $pid, $uid, $tok, '', 'add' );
	}

	/**
	 * Hook into WoodMart removed_from_wishlist action when fired.
	 *
	 * @param int $product_id Product ID.
	 */
	public static function hook_woodmart_action_removed( $product_id = 0 ): void {
		$pid = absint( $product_id );
		if ( $pid <= 0 ) {
			return;
		}
		$uid = is_user_logged_in() ? get_current_user_id() : 0;
		$tok = 0 === $uid ? self::resolve_external_guest_token() : '';
		self::track_wishlist_signal( $pid, $uid, $tok, '', 'remove' );
	}

	/**
	 * Hook into YITH WooCommerce Wishlist added action.
	 *
	 * @param int $prod_id     Product ID.
	 * @param int $wishlist_id Wishlist ID.
	 * @param int $user_id     User ID.
	 */
	public static function hook_yith_action_added( $prod_id = 0, $wishlist_id = 0, $user_id = 0 ): void {
		unset( $wishlist_id );
		$pid = absint( $prod_id );
		if ( $pid <= 0 ) {
			return;
		}
		$uid = absint( $user_id ) ?: ( is_user_logged_in() ? get_current_user_id() : 0 );
		$tok = 0 === $uid ? self::resolve_external_guest_token() : '';
		self::track_wishlist_signal( $pid, $uid, $tok, '', 'add' );
	}

	/**
	 * Hook into YITH WooCommerce Wishlist removed action.
	 *
	 * @param int $prod_id     Product ID.
	 * @param int $wishlist_id Wishlist ID.
	 * @param int $user_id     User ID.
	 */
	public static function hook_yith_action_removed( $prod_id = 0, $wishlist_id = 0, $user_id = 0 ): void {
		unset( $wishlist_id );
		$pid = absint( $prod_id );
		if ( $pid <= 0 ) {
			return;
		}
		$uid = absint( $user_id ) ?: ( is_user_logged_in() ? get_current_user_id() : 0 );
		$tok = 0 === $uid ? self::resolve_external_guest_token() : '';
		self::track_wishlist_signal( $pid, $uid, $tok, '', 'remove' );
	}

	/**
	 * Sync native WoodMart / YITH wishlist tables into `wsp_product_signals` when opening analytics or account dashboard.
	 * Ensures historical & theme-native wishlist hearts are reflected cleanly with zero frontend overhead.
	 */
	public static function sync_external_wishlists( int $only_user_id = 0 ): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['track_wishlist_analytics'] ?? 'yes' ) ) {
			return;
		}
		$lock_key = $only_user_id > 0 ? 'wsp_ext_wl_u_' . $only_user_id : 'wsp_ext_wl_all';
		if ( get_transient( $lock_key ) ) {
			return;
		}
		set_transient( $lock_key, 1, 45 );

		self::maybe_install_schema();
		global $wpdb;

		// 1. WoodMart native wishlist tables (`woodmart_wishlists` + `woodmart_wishlist_products`).
		$wd_lists = $wpdb->prefix . 'woodmart_wishlists';
		$wd_prods = $wpdb->prefix . 'woodmart_wishlist_products';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_wd = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wd_lists ) ) === $wd_lists )
			&& ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wd_prods ) ) === $wd_prods );

		if ( $has_wd ) {
			if ( $only_user_id > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT p.product_id, l.user_id, l.ID AS wl_id
						 FROM {$wd_prods} p
						 INNER JOIN {$wd_lists} l ON p.wishlist_id = l.ID
						 WHERE l.user_id = %d
						 ORDER BY p.ID DESC LIMIT 60",
						$only_user_id
					),
					ARRAY_A
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$rows = $wpdb->get_results(
					"SELECT p.product_id, l.user_id, l.ID AS wl_id
					 FROM {$wd_prods} p
					 INNER JOIN {$wd_lists} l ON p.wishlist_id = l.ID
					 ORDER BY p.ID DESC LIMIT 150",
					ARRAY_A
				);
			}
			foreach ( (array) $rows as $r ) {
				$pid = absint( $r['product_id'] ?? 0 );
				$uid = absint( $r['user_id'] ?? 0 );
				if ( $pid <= 0 ) {
					continue;
				}
				$tok = 0 === $uid ? 'wdwl_' . absint( $r['wl_id'] ?? 0 ) : '';
				self::track_wishlist_signal( $pid, $uid, $tok, '', 'add' );
			}
		}

		// 2. YITH WooCommerce Wishlist (`yith_wcwl`).
		$yith_tbl = $wpdb->prefix . 'yith_wcwl';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $yith_tbl ) ) === $yith_tbl ) {
			if ( $only_user_id > 0 ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$yrows = $wpdb->get_results(
					$wpdb->prepare( "SELECT prod_id AS product_id, user_id, wishlist_id FROM {$yith_tbl} WHERE user_id = %d ORDER BY ID DESC LIMIT 60", $only_user_id ),
					ARRAY_A
				);
			} else {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$yrows = $wpdb->get_results(
					"SELECT prod_id AS product_id, user_id, wishlist_id FROM {$yith_tbl} ORDER BY ID DESC LIMIT 150",
					ARRAY_A
				);
			}
			foreach ( (array) $yrows as $yr ) {
				$pid = absint( $yr['product_id'] ?? 0 );
				$uid = absint( $yr['user_id'] ?? 0 );
				if ( $pid <= 0 ) {
					continue;
				}
				$tok = 0 === $uid ? 'yith_' . absint( $yr['wishlist_id'] ?? 0 ) : '';
				self::track_wishlist_signal( $pid, $uid, $tok, '', 'add' );
			}
		}
	}

	/**
	 * Record a lightweight customer behavior interaction (`view` | `add_to_cart` | `wishlist`) in SQL
	 * so admin analytics & archive category recommendations reflect real user behavior across WooCommerce & themes.
	 *
	 * @return array{ok: bool, count: int}
	 */
	public static function record_behavior_signal( int $product_id, int $user_id, string $guest_token = '', string $source = 'view', string $lang = '' ): array {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['track_wishlist_analytics'] ?? 'yes' ) ) {
			return array( 'ok' => true, 'count' => 0 );
		}
		self::maybe_install_schema();

		$product = self::resolve_direct_product( $product_id );
		if ( ! ( $product instanceof \WC_Product ) ) {
			return array( 'ok' => false, 'count' => 0 );
		}
		$product_id = (int) $product->get_id();

		$email_hash = self::hash_identifier( $user_id, '', $guest_token ?: self::resolve_external_guest_token() );
		if ( '' === $email_hash ) {
			return array( 'ok' => false, 'count' => 0 );
		}

		$source = sanitize_key( $source ) ?: 'view';
		$email  = '';
		if ( $user_id > 0 ) {
			$u = get_userdata( $user_id );
			if ( $u ) {
				$email = sanitize_email( (string) $u->user_email );
			}
		}
		if ( '' === $email ) {
			$email = 'behavior:' . $source;
		}
		if ( '' === $lang ) {
			$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en';
		}
		$lang  = sanitize_key( substr( $lang, 0, 2 ) ) ?: 'en';
		$price = self::get_canonical_product_price( $product, 0 );
		$now   = current_time( 'mysql' );

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, notify_count, contact_email FROM {$table} WHERE signal_type = 'behavior' AND user_id = %d AND product_id = %d AND variation_id = 0 AND email_hash = %s LIMIT 1",
				$user_id,
				$product_id,
				$email_hash
			),
			ARRAY_A
		);

		$weight = ( 'add_to_cart' === $source ) ? 3 : ( 'wishlist' === $source ? 2 : 1 );

		if ( is_array( $existing ) ) {
			$next_count = max( 1, (int) $existing['notify_count'] ) + $weight;
			$lbl_email  = ( $user_id > 0 && is_email( $email ) ) ? $email : ( 'behavior:' . $source );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'notify_count'     => $next_count,
					'registered_price' => $price,
					'contact_email'    => $lbl_email,
					'lang'             => $lang,
					'status'           => 'active',
					'updated_at'       => $now,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%d', '%f', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			$next_count = $weight;
			$row_data   = array(
				'signal_type'         => 'behavior',
				'user_id'             => $user_id,
				'email_hash'          => $email_hash,
				'contact_email'       => $email,
				'lang'                => $lang,
				'product_id'          => $product_id,
				'variation_id'        => 0,
				'registered_price'    => $price,
				'target_price'        => 0.0,
				'last_notified_price' => 0.0,
				'status'              => 'active',
				'notify_count'        => $next_count,
				'created_at'          => $now,
				'updated_at'          => $now,
			);
			$row_fmt    = array( '%s', '%d', '%s', '%s', '%s', '%d', '%d', '%f', '%f', '%f', '%s', '%d', '%s', '%s' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ins = $wpdb->insert( $table, $row_data, $row_fmt );
			if ( false === $ins ) {
				self::maybe_install_schema( true );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->insert( $table, $row_data, $row_fmt );
			}
		}

		if ( $user_id > 0 && class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::invalidate_user_profile( $user_id );
		}
		delete_transient( 'wsp_pda_top_stats_v1' );

		return array(
			'ok'    => true,
			'count' => $next_count,
		);
	}

	/**
	 * Hook into TI WooCommerce Wishlist added product action.
	 *
	 * @param array<string, mixed> $data Added product payload.
	 */
	public static function hook_tinvwl_added( $data = array() ): void {
		$pid = is_array( $data ) ? absint( $data['product_id'] ?? 0 ) : absint( $data );
		if ( $pid <= 0 ) {
			return;
		}
		$uid = is_user_logged_in() ? get_current_user_id() : 0;
		$tok = 0 === $uid ? self::resolve_external_guest_token() : '';
		self::track_wishlist_signal( $pid, $uid, $tok, '', 'add' );
	}

	/**
	 * Track WooCommerce Add-to-Cart behavior cleanly in SQL + affinity cache.
	 *
	 * @param string $cart_item_key Cart key.
	 * @param int    $product_id    Product ID.
	 */
	public static function hook_wc_add_to_cart( $cart_item_key = '', $product_id = 0 ): void {
		unset( $cart_item_key );
		$pid = absint( $product_id );
		if ( $pid <= 0 ) {
			return;
		}
		$uid = is_user_logged_in() ? get_current_user_id() : 0;
		$tok = 0 === $uid ? self::resolve_external_guest_token() : '';
		self::record_behavior_signal( $pid, $uid, $tok, 'add_to_cart' );
	}

	/**
	 * Track direct single-product view for logged-in shoppers without adding extra AJAX round-trips.
	 */
	public static function hook_track_product_page_visit(): void {
		if ( is_admin() || wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		$pid = (int) get_queried_object_id();
		$uid = get_current_user_id();
		if ( $pid <= 0 || $uid <= 0 ) {
			return;
		}
		// Dedupe within 2 minutes per user+product to keep DB ultra-light.
		$dedupe_key = 'wsp_beh_v_' . $uid . '_' . $pid;
		if ( get_transient( $dedupe_key ) ) {
			return;
		}
		set_transient( $dedupe_key, 1, 2 * MINUTE_IN_SECONDS );
		self::record_behavior_signal( $pid, $uid, '', 'view' );
	}

	/**
	 * Schedule a non-blocking price check when a product is saved/updated.
	 *
	 * @param int|\WC_Product $product_or_id Product ID or object.
	 */
	public static function schedule_product_price_check( $product_or_id ): void {
		$pid = $product_or_id instanceof \WC_Product ? $product_or_id->get_id() : absint( $product_or_id );
		if ( $pid <= 0 || isset( self::$checked_products[ $pid ] ) ) {
			return;
		}
		self::$checked_products[ $pid ] = true;

		if ( ! self::product_has_active_alerts( $pid ) ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}
		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_next_scheduled_action' ) ) {
			if ( false === as_next_scheduled_action( self::CRON_DISPATCH, array( $pid ), 'veltron-commerce' ) ) {
				as_schedule_single_action( time() + 10, self::CRON_DISPATCH, array( $pid ), 'veltron-commerce' );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_DISPATCH, array( $pid ) ) ) {
			wp_schedule_single_event( time() + 10, self::CRON_DISPATCH, array( $pid ) );
		}
	}

	/**
	 * Detect product restock transitions (`instock`) and schedule Back-in-Stock Waitlist notifications.
	 *
	 * @param int         $product_id   Product ID.
	 * @param string      $stock_status New stock status.
	 * @param \WC_Product $product      Product object.
	 */
	public static function on_stock_status_changed( $product_id, $stock_status = '', $product = null ): void {
		unset( $product );
		if ( 'instock' !== (string) $stock_status ) {
			return;
		}
		self::schedule_product_restock_check( absint( $product_id ) );
	}

	/**
	 * Detect variation restock transitions (`instock`) and schedule Waitlist notifications on parent.
	 *
	 * @param int         $variation_id Variation ID.
	 * @param string      $stock_status New stock status.
	 * @param \WC_Product $variation    Variation object.
	 */
	public static function on_variation_stock_status_changed( $variation_id, $stock_status = '', $variation = null ): void {
		if ( 'instock' !== (string) $stock_status ) {
			return;
		}
		$var = $variation instanceof \WC_Product ? $variation : wc_get_product( absint( $variation_id ) );
		if ( $var instanceof \WC_Product ) {
			$parent_id = (int) $var->get_parent_id();
			if ( $parent_id > 0 ) {
				self::schedule_product_restock_check( $parent_id );
			}
		}
	}

	/**
	 * Queue non-blocking restock alert dispatch via Action Scheduler or WP-Cron.
	 */
	public static function schedule_product_restock_check( int $product_id ): void {
		if ( $product_id <= 0 ) {
			return;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_restock_waitlist'] ?? 'yes' ) ) {
			return;
		}
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_waitlist = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$table} WHERE product_id = %d AND signal_type = 'restock' AND status = 'active' LIMIT 1",
				$product_id
			)
		);
		if ( '1' !== (string) $has_waitlist ) {
			return;
		}
		if ( function_exists( 'as_schedule_single_action' ) && function_exists( 'as_next_scheduled_action' ) ) {
			if ( false === as_next_scheduled_action( self::CRON_RESTOCK, array( $product_id ), 'veltron-commerce' ) ) {
				as_schedule_single_action( time() + 8, self::CRON_RESTOCK, array( $product_id ), 'veltron-commerce' );
			}
			return;
		}
		if ( ! wp_next_scheduled( self::CRON_RESTOCK, array( $product_id ) ) ) {
			wp_schedule_single_event( time() + 8, self::CRON_RESTOCK, array( $product_id ) );
		}
	}

	/**
	 * Dispatch localized Back-in-Stock Waitlist notifications for an in-stock product or variation.
	 */
	public static function dispatch_restock_for_product( int $product_id ): int {
		if ( $product_id <= 0 || ! self::is_enabled() ) {
			return 0;
		}
		$product = wc_get_product( $product_id );
		if ( ! ( $product instanceof \WC_Product ) || 'publish' !== $product->get_status() ) {
			return 0;
		}
		$cfg         = self::get_config();
		$batch_limit = max( 5, min( 100, (int) ( $cfg['batch_size'] ?? 25 ) ) );

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE product_id = %d AND signal_type = 'restock' AND status = 'active' ORDER BY id ASC LIMIT %d",
				$product_id,
				$batch_limit
			),
			ARRAY_A
		);
		if ( empty( $rows ) ) {
			return 0;
		}

		$sent_count = 0;
		$now        = current_time( 'mysql' );
		foreach ( $rows as $row ) {
			$row_id     = (int) $row['id'];
			$var_id     = (int) ( $row['variation_id'] ?? 0 );
			$target_obj = ( $var_id > 0 && $product->is_type( 'variable' ) ) ? wc_get_product( $var_id ) : $product;
			if ( ! ( $target_obj instanceof \WC_Product ) || ! $target_obj->is_in_stock() ) {
				continue;
			}
			$to_email = sanitize_email( (string) ( $row['contact_email'] ?? '' ) );
			if ( ! is_email( $to_email ) ) {
				continue;
			}
			$ok = self::send_restock_email(
				$to_email,
				$product,
				$var_id,
				(string) ( $row['lang'] ?? 'en' ),
				$row_id,
				(int) ( $row['user_id'] ?? 0 )
			);
			if ( $ok ) {
				$sent_count++;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'status'           => 'notified',
						'notify_count'     => (int) $row['notify_count'] + 1,
						'last_notified_at' => $now,
						'updated_at'       => $now,
					),
					array( 'id' => $row_id ),
					array( '%s', '%d', '%s', '%s' ),
					array( '%d' )
				);
			}
		}

		if ( $sent_count > 0 ) {
			delete_transient( 'wsp_pda_top_stats_v1' );
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
				Admin_Hub::invalidate_action_counts_cache();
			}
		}
		return $sent_count;
	}

	/**
	 * Send localized HTML Back-in-Stock Waitlist notification email.
	 */
	public static function send_restock_email( string $to_email, \WC_Product $product, int $variation_id, string $lang, int $signal_id, int $user_id = 0 ): bool {
		$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( $lang )
			: ( sanitize_key( substr( $lang, 0, 2 ) ) ?: 'en' );
		if ( ! in_array( $lang, array( 'de', 'fr', 'fa', 'en' ), true ) ) {
			$lang = 'en';
		}
		$switched   = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::switch_email_locale( $lang ) : false;
		$ln_cfg     = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_config() : array();
		$accent     = sanitize_hex_color( (string) ( $ln_cfg['brand_accent'] ?? '#ad8348' ) ) ?: '#ad8348';
		$dark       = sanitize_hex_color( (string) ( $ln_cfg['brand_dark'] ?? '#282624' ) ) ?: '#282624';
		$site_name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$is_rtl     = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$dir        = $is_rtl ? 'rtl' : 'ltr';
		$align      = $is_rtl ? 'right' : 'left';
		$target     = ( $variation_id > 0 ) ? ( wc_get_product( $variation_id ) ?: $product ) : $product;
		$prod_name  = wp_strip_all_tags( $target->get_name() );
		$prod_url   = add_query_arg( array( 'wsp_src' => 'restock_waitlist', 'wsp_pid' => (int) $product->get_id() ), $target->get_permalink() );
		$price_fmt  = Plugin::clean_price_text( (string) wc_price( self::get_canonical_product_price( $product, $variation_id ) ) );
		$img_id     = $target->get_image_id() ?: $product->get_image_id();
		$img_url    = $img_id ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : '';

		$i18n = array(
			'fa' => array(
				'subj'  => sprintf( 'موجود شد: %1$s — %2$s', $prod_name, $site_name ),
				'badge' => 'اطلاع‌رسانی موجود شدن کالا',
				'lead'  => 'خبر خوب! محصولی که در لیست انتظار آن بودید هم‌اکنون دوباره موجود شده است:',
				'cta'   => 'خرید فوری قبل از اتمام موجودی',
			),
			'de' => array(
				'subj'  => sprintf( 'Wieder verfügbar: %1$s — %2$s', $prod_name, $site_name ),
				'badge' => 'Lagerbenachrichtigung',
				'lead'  => 'Gute Nachrichten! Ein Produkt auf Ihrer Warteliste ist wieder auf Lager:',
				'cta'   => 'Jetzt bestellen',
			),
			'fr' => array(
				'subj'  => sprintf( 'De retour en stock : %1$s — %2$s', $prod_name, $site_name ),
				'badge' => 'Alerte Retour en Stock',
				'lead'  => 'Bonne nouvelle ! Un produit que vous attendiez est de nouveau disponible :',
				'cta'   => 'Commander maintenant',
			),
			'en' => array(
				'subj'  => sprintf( 'Back in Stock: %1$s — %2$s', $prod_name, $site_name ),
				'badge' => 'Back-in-Stock Waitlist',
				'lead'  => 'Good news! An item from your waitlist is back in stock and ready to order:',
				'cta'   => 'Shop Now While Available',
			),
		);
		$t         = $i18n[ $lang ] ?? $i18n['en'];
		$unsub_url = add_query_arg( array( 'wsp_pda_unsub' => $signal_id, 'sig' => self::make_unsub_token( $signal_id, $to_email ) ), home_url( '/' ) );
		$img_html  = '' !== $img_url ? '<div style="margin-bottom:14px;"><img src="' . esc_url( $img_url ) . '" alt="' . esc_attr( $prod_name ) . '" style="max-width:160px;height:auto;border-radius:10px;border:1px solid #e7dfd1;" /></div>' : '';

		$html = '<div dir="' . esc_attr( $dir ) . '" style="text-align:' . esc_attr( $align ) . ';max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Tahoma,Arial,sans-serif;color:#1e293b;">'
			. '<div style="background:' . esc_attr( $dark ) . ';color:#fff;padding:22px 26px;border-radius:14px 14px 0 0;">'
			. '<div style="font-size:11px;text-transform:uppercase;letter-spacing:1.2px;color:#e6c697;font-weight:700;">' . esc_html( $site_name ) . ' · ' . esc_html( $t['badge'] ) . '</div>'
			. '<div style="font-size:20px;font-weight:800;margin-top:6px;">' . esc_html( $prod_name ) . '</div>'
			. '</div><div style="background:#fff;border:1px solid #e7dfd1;border-top:none;border-radius:0 0 14px 14px;padding:24px 26px;">'
			. '<p style="margin:0 0 16px;font-size:14.5px;line-height:1.65;color:#475569;">' . esc_html( $t['lead'] ) . '</p>'
			. '<div style="padding:16px;border-radius:12px;background:#faf8f5;border:1px solid #ede5d8;margin-bottom:20px;">' . $img_html
			. '<div style="font-size:17px;font-weight:700;color:' . esc_attr( $dark ) . ';margin-bottom:6px;">' . esc_html( $prod_name ) . '</div>'
			. '<div style="font-size:16px;font-weight:800;color:#15803d;">' . esc_html( $price_fmt ) . '</div></div>'
			. '<div style="margin:20px 0;"><a href="' . esc_url( $prod_url ) . '" style="display:inline-block;padding:12px 24px;background:' . esc_attr( $accent ) . ';color:#fff;text-decoration:none;border-radius:999px;font-weight:700;font-size:14px;">' . esc_html( $t['cta'] ) . '</a></div>'
			. '<p style="margin:18px 0 0;padding-top:14px;border-top:1px solid #efeae1;font-size:12px;color:#94a3b8;"><a href="' . esc_url( $unsub_url ) . '" style="color:#64748b;">Unsubscribe</a></p>'
			. '</div></div>';

		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Notifications', 'deliver_custom_email' ) ) {
			$res  = Loyalty_Notifications::deliver_custom_email( $to_email, $t['subj'], $html, $lang, 'restock_waitlist' );
			$sent = ! empty( $res['ok'] ) || ! empty( $res['sent'] );
		} else {
			$sent = self::send_branded_mail( $to_email, $t['subj'], $html, $ln_cfg );
		}
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			Polylang_Compat::restore_email_locale( $switched );
		}
		unset( $user_id );
		return $sent;
	}

	/**
	 * Schedule check on variation save (maps back to parent product).
	 *
	 * @param int $variation_id Variation ID.
	 */
	public static function schedule_variation_price_check( int $variation_id ): void {
		$var = wc_get_product( $variation_id );
		if ( $var instanceof \WC_Product ) {
			$parent_id = (int) $var->get_parent_id();
			if ( $parent_id > 0 ) {
				self::schedule_product_price_check( $parent_id );
			}
		}
	}

	/**
	 * Catch direct post_meta price updates (e.g. bulk edits, CSV import, REST).
	 *
	 * @param int    $meta_id    Meta ID.
	 * @param int    $object_id  Post ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 */
	public static function on_post_meta_price_updated( $meta_id, $object_id, $meta_key, $meta_value ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed
		if ( ! in_array( (string) $meta_key, array( '_price', '_sale_price', '_regular_price' ), true ) ) {
			return;
		}
		$post_type = get_post_type( (int) $object_id );
		if ( 'product' === $post_type ) {
			self::schedule_product_price_check( (int) $object_id );
		} elseif ( 'product_variation' === $post_type ) {
			self::schedule_variation_price_check( (int) $object_id );
		}
	}

	/**
	 * Ultra-fast existence check so products without subscribers add zero overhead on save.
	 */
	public static function product_has_active_alerts( int $product_id ): bool {
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT 1 FROM {$table} WHERE product_id = %d AND signal_type = 'price_alert' AND status = 'active' LIMIT 1",
				$product_id
			)
		);
		return '1' === (string) $exists;
	}

	/**
	 * Hourly cron audit catches WooCommerce scheduled sales or direct DB updates cleanly.
	 */
	public static function run_hourly_price_audit(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$product_ids = $wpdb->get_col(
			"SELECT DISTINCT product_id FROM {$table} WHERE signal_type = 'price_alert' AND status = 'active' LIMIT 80"
		);
		if ( empty( $product_ids ) ) {
			return;
		}
		foreach ( $product_ids as $pid ) {
			self::dispatch_price_drop_for_product( (int) $pid );
		}
	}

	/**
	 * Zero-false-positive verification & batched email dispatch for a specific product.
	 */
	public static function dispatch_price_drop_for_product( int $product_id ): int {
		if ( $product_id <= 0 || ! self::is_enabled() ) {
			return 0;
		}
		$product = wc_get_product( $product_id );
		if ( ! ( $product instanceof \WC_Product ) || 'publish' !== $product->get_status() ) {
			return 0;
		}

		$cfg          = self::get_config();
		$only_instock = ( 'yes' === ( $cfg['only_instock'] ?? 'yes' ) );
		if ( $only_instock && ! $product->is_in_stock() ) {
			return 0;
		}

		$min_drop_pct = max( 0.1, (float) ( $cfg['min_drop_percent'] ?? 1.0 ) );
		$batch_limit  = max( 5, min( 100, (int) ( $cfg['batch_size'] ?? 25 ) ) );

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$alerts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE product_id = %d AND signal_type = 'price_alert' AND status = 'active' ORDER BY id ASC LIMIT %d",
				$product_id,
				$batch_limit
			),
			ARRAY_A
		);
		if ( empty( $alerts ) ) {
			return 0;
		}

		$sent_count = 0;
		$now        = current_time( 'mysql' );

		foreach ( $alerts as $row ) {
			$row_id      = (int) $row['id'];
			$var_id      = (int) ( $row['variation_id'] ?? 0 );
			$target_obj  = ( $var_id > 0 && $product->is_type( 'variable' ) ) ? wc_get_product( $var_id ) : $product;
			if ( ! ( $target_obj instanceof \WC_Product ) ) {
				continue;
			}
			if ( $only_instock && ! $target_obj->is_in_stock() ) {
				continue;
			}

			$new_price = self::get_canonical_product_price( $product, $var_id );
			if ( $new_price <= 0 ) {
				continue;
			}

			$registered_price = (float) $row['registered_price'];
			$last_notified    = (float) $row['last_notified_price'];
			$baseline         = $last_notified > 0 ? min( $last_notified, $registered_price ) : $registered_price;

			if ( $baseline <= 0 || $new_price >= $baseline ) {
				continue;
			}

			$drop_pct = ( ( $baseline - $new_price ) / $baseline ) * 100.0;
			if ( $drop_pct < $min_drop_pct ) {
				continue;
			}

			$target_price = (float) ( $row['target_price'] ?? 0 );
			if ( $target_price > 0 && $new_price > $target_price ) {
				continue;
			}

			$recipient = sanitize_email( (string) ( $row['contact_email'] ?? '' ) );
			if ( '' === $recipient && ! empty( $row['user_id'] ) ) {
				$u = get_userdata( (int) $row['user_id'] );
				if ( $u ) {
					$recipient = sanitize_email( (string) $u->user_email );
				}
			}
			if ( ! is_email( $recipient ) ) {
				continue;
			}

			$sent = self::send_price_drop_email(
				$recipient,
				$product,
				$var_id,
				$baseline,
				$new_price,
				$drop_pct,
				(string) ( $row['lang'] ?? 'en' ),
				$row_id,
				(int) ( $row['user_id'] ?? 0 )
			);

			if ( $sent ) {
				++$sent_count;
				$next_status = ( $target_price > 0 ) ? 'notified' : 'active';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->update(
					$table,
					array(
						'last_notified_price' => $new_price,
						'status'              => $next_status,
						'notify_count'        => (int) $row['notify_count'] + 1,
						'last_notified_at'    => $now,
						'updated_at'          => $now,
					),
					array( 'id' => $row_id ),
					array( '%f', '%s', '%d', '%s', '%s' ),
					array( '%d' )
				);
			}
		}

		if ( $sent_count > 0 ) {
			delete_transient( 'wsp_pda_top_stats_v1' );
		}

		return $sent_count;
	}

	/**
	 * Send localized HTML Price Drop Alert email using Loyalty_Notifications SMTP/brand transport when configured.
	 */
	public static function send_price_drop_email(
		string $to_email,
		\WC_Product $product,
		int $variation_id,
		float $old_price,
		float $new_price,
		float $drop_pct,
		string $lang,
		int $signal_id,
		int $user_id = 0
	): bool {
		$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( $lang )
			: ( sanitize_key( substr( $lang, 0, 2 ) ) ?: 'en' );
		if ( ! in_array( $lang, array( 'de', 'fr', 'fa', 'en' ), true ) ) {
			$lang = 'en';
		}

		$switched = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::switch_email_locale( $lang ) : false;

		$ln_cfg     = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_config() : array();
		$accent     = sanitize_hex_color( (string) ( $ln_cfg['brand_accent'] ?? '#ad8348' ) ) ?: '#ad8348';
		$dark       = sanitize_hex_color( (string) ( $ln_cfg['brand_dark'] ?? '#282624' ) ) ?: '#282624';
		$site_name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$is_rtl     = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$dir        = $is_rtl ? 'rtl' : 'ltr';
		$align      = $is_rtl ? 'right' : 'left';
		$user_obj   = $user_id > 0 ? get_userdata( $user_id ) : null;
		$cust_name  = $user_obj ? ( trim( (string) $user_obj->first_name ) ?: (string) $user_obj->display_name ) : '';

		$target_prod = ( $variation_id > 0 ) ? ( wc_get_product( $variation_id ) ?: $product ) : $product;
		$prod_name   = wp_strip_all_tags( $target_prod->get_name() );
		$prod_url    = add_query_arg(
			array(
				'wsp_src' => 'price_drop_alert',
				'wsp_pid' => (int) $product->get_id(),
			),
			$target_prod->get_permalink()
		);
		$img_id      = $target_prod->get_image_id() ?: $product->get_image_id();
		$img_url     = $img_id ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : '';
		$old_fmt     = Plugin::clean_price_text( (string) wc_price( $old_price ) );
		$new_fmt     = Plugin::clean_price_text( (string) wc_price( $new_price ) );
		$pct_fmt     = number_format_i18n( round( $drop_pct, 0 ) ) . '%';

		$i18n = array(
			'fa' => array(
				'subj'  => sprintf( 'کاهش قیمت %1$s (%2$s تخفیف) — %3$s', $prod_name, $pct_fmt, $site_name ),
				'badge' => 'اطلاع‌رسانی کاهش قیمت',
				'hi'    => $cust_name ? sprintf( 'سلام %s عزیز،', $cust_name ) : 'سلام دوست گرامی،',
				'lead'  => 'خبر خوب! محصولی که منتظر کاهش قیمت آن بودید هم‌اکنون با قیمت جدید و ارزان‌تر در دسترس است:',
				'was'   => 'قیمت قبلی:',
				'now'   => 'قیمت جدید:',
				'save'  => 'کاهش قیمت:',
				'cta'   => 'مشاهده و خرید محصول',
				'unsub' => 'لغو اطلاع‌رسانی این محصول',
			),
			'de' => array(
				'subj'  => sprintf( 'Preissenkung: %1$s (%2$s günstiger) — %3$s', $prod_name, $pct_fmt, $site_name ),
				'badge' => 'Preisalarm-Benachrichtigung',
				'hi'    => $cust_name ? sprintf( 'Hallo %s,', $cust_name ) : 'Guten Tag,',
				'lead'  => 'Gute Nachrichten! Ein Produkt auf Ihrer Preisalarm-Liste ist jetzt günstiger erhältlich:',
				'was'   => 'Vorher:',
				'now'   => 'Neuer Preis:',
				'save'  => 'Ersparnis:',
				'cta'   => 'Jetzt ansehen & bestellen',
				'unsub' => 'Diesen Preisalarm abbestellen',
			),
			'fr' => array(
				'subj'  => sprintf( 'Baisse de prix : %1$s (-%2$s) — %3$s', $prod_name, $pct_fmt, $site_name ),
				'badge' => 'Alerte Baisse de Prix',
				'hi'    => $cust_name ? sprintf( 'Bonjour %s,', $cust_name ) : 'Bonjour,',
				'lead'  => 'Bonne nouvelle ! Un produit que vous suivez vient de baisser de prix :',
				'was'   => 'Ancien prix :',
				'now'   => 'Nouveau prix :',
				'save'  => 'Réduction :',
				'cta'   => 'Voir le produit et commander',
				'unsub' => 'Se désinscrire de cette alerte',
			),
			'en' => array(
				'subj'  => sprintf( 'Price Drop Alert: %1$s (%2$s off) — %3$s', $prod_name, $pct_fmt, $site_name ),
				'badge' => 'Price Drop Alert',
				'hi'    => $cust_name ? sprintf( 'Hello %s,', $cust_name ) : 'Hello,',
				'lead'  => 'Good news! A product you have been watching has just dropped in price:',
				'was'   => 'Previous Price:',
				'now'   => 'New Price:',
				'save'  => 'Price Drop:',
				'cta'   => 'Shop Now Before It Sells Out',
				'unsub' => 'Unsubscribe from this price alert',
			),
		);
		$t         = $i18n[ $lang ] ?? $i18n['en'];
		$unsub_url = add_query_arg(
			array(
				'wsp_pda_unsub' => $signal_id,
				'sig'           => self::make_unsub_token( $signal_id, $to_email ),
			),
			home_url( '/' )
		);

		$img_html = '' !== $img_url
			? '<div style="margin-bottom:14px;"><img src="' . esc_url( $img_url ) . '" alt="' . esc_attr( $prod_name ) . '" style="max-width:160px;height:auto;border-radius:10px;border:1px solid #e7dfd1;" /></div>'
			: '';

		$html = '<div dir="' . esc_attr( $dir ) . '" style="text-align:' . esc_attr( $align ) . ';max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Tahoma,Arial,sans-serif;color:#1e293b;">'
			. '<div style="background:' . esc_attr( $dark ) . ';color:#ffffff;padding:22px 26px;border-radius:14px 14px 0 0;">'
			. '<div style="font-size:11px;text-transform:uppercase;letter-spacing:1.2px;color:#e6c697;font-weight:700;">' . esc_html( $site_name ) . ' · ' . esc_html( $t['badge'] ) . '</div>'
			. '<div style="font-size:24px;font-weight:800;margin-top:6px;">-' . esc_html( $pct_fmt ) . ' · ' . esc_html( $new_fmt ) . '</div>'
			. '</div>'
			. '<div style="background:#ffffff;border:1px solid #e7dfd1;border-top:none;border-radius:0 0 14px 14px;padding:24px 26px;">'
			. '<p style="margin:0 0 10px;font-size:16px;font-weight:700;">' . esc_html( $t['hi'] ) . '</p>'
			. '<p style="margin:0 0 18px;font-size:14.5px;line-height:1.65;color:#475569;">' . esc_html( $t['lead'] ) . '</p>'
			. '<div style="padding:16px;border-radius:12px;background:#faf8f5;border:1px solid #ede5d8;margin-bottom:20px;">'
			. $img_html
			. '<div style="font-size:17px;font-weight:700;color:' . esc_attr( $dark ) . ';margin-bottom:8px;">' . esc_html( $prod_name ) . '</div>'
			. '<div style="font-size:13.5px;color:#64748b;margin-bottom:4px;">' . esc_html( $t['was'] ) . ' <del>' . esc_html( $old_fmt ) . '</del></div>'
			. '<div style="font-size:18px;font-weight:800;color:#15803d;margin-bottom:4px;">' . esc_html( $t['now'] ) . ' ' . esc_html( $new_fmt ) . '</div>'
			. '<div style="font-size:12.5px;font-weight:700;color:' . esc_attr( $accent ) . ';">' . esc_html( $t['save'] ) . ' ' . esc_html( $pct_fmt ) . '</div>'
			. '</div>'
			. '<div style="margin:20px 0;"><a href="' . esc_url( $prod_url ) . '" style="display:inline-block;padding:12px 24px;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;border-radius:999px;font-weight:700;font-size:14px;">' . esc_html( $t['cta'] ) . '</a></div>'
			. '<p style="margin:18px 0 0;padding-top:14px;border-top:1px solid #efeae1;font-size:12px;color:#94a3b8;"><a href="' . esc_url( $unsub_url ) . '" style="color:#64748b;">' . esc_html( $t['unsub'] ) . '</a></p>'
			. '</div></div>';

		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Notifications', 'deliver_custom_email' ) ) {
			$res  = Loyalty_Notifications::deliver_custom_email( $to_email, $t['subj'], $html, $lang, 'price_drop_alert' );
			$sent = ! empty( $res['ok'] ) || ! empty( $res['sent'] );
		} else {
			$full = '<!DOCTYPE html><html dir="' . esc_attr( $dir ) . '" lang="' . esc_attr( $lang ) . '"><head><meta charset="UTF-8"></head><body dir="' . esc_attr( $dir ) . '" style="margin:0;padding:24px 14px;background:#f4efe6;text-align:' . esc_attr( $align ) . ';">' . $html . '</body></html>';
			$sent = self::send_branded_mail( $to_email, $t['subj'], $full, $ln_cfg );
		}

		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			Polylang_Compat::restore_email_locale( $switched );
		}

		return $sent;
	}

	/**
	 * Shared mail sender that respects Loyalty_Notifications SMTP settings cleanly.
	 *
	 * @param array<string, mixed> $ln_cfg Optional Loyalty_Notifications config.
	 */
	public static function send_branded_mail( string $to_email, string $subject, string $html, array $ln_cfg = array() ): bool {
		if ( empty( $ln_cfg ) && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			$ln_cfg = Loyalty_Notifications::get_config();
		}
		$from_name  = trim( (string) ( $ln_cfg['from_name'] ?? get_bloginfo( 'name' ) ) );
		$from_email = sanitize_email( (string) ( $ln_cfg['from_email'] ?? '' ) );
		$headers    = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( '' !== $from_email ) {
			$headers[] = 'From: ' . ( '' !== $from_name ? $from_name : get_bloginfo( 'name' ) ) . ' <' . $from_email . '>';
		}

		$email_mode = (string) ( $ln_cfg['email_mode'] ?? 'wsp_html' );
		$smtp_cb    = null;
		if ( 'custom_smtp' === $email_mode && '' !== trim( (string) ( $ln_cfg['smtp_host'] ?? '' ) ) ) {
			$smtp_cb = static function ( $phpmailer ) use ( $ln_cfg, $from_email, $from_name ) {
				$phpmailer->isSMTP();
				$phpmailer->Host       = trim( (string) $ln_cfg['smtp_host'] );
				$phpmailer->Port       = max( 1, (int) ( $ln_cfg['smtp_port'] ?? 587 ) );
				$enc                   = (string) ( $ln_cfg['smtp_enc'] ?? 'tls' );
				$phpmailer->SMTPSecure = in_array( $enc, array( 'tls', 'ssl' ), true ) ? $enc : '';
				$s_user                = trim( (string) ( $ln_cfg['smtp_user'] ?? '' ) );
				$s_pass                = (string) ( $ln_cfg['smtp_pass'] ?? '' );
				$phpmailer->SMTPAuth   = ( '' !== $s_user );
				if ( $phpmailer->SMTPAuth ) {
					$phpmailer->Username = $s_user;
					$phpmailer->Password = $s_pass;
				}
				if ( '' !== $from_email ) {
					$phpmailer->setFrom( $from_email, $from_name ?: get_bloginfo( 'name' ), false );
				}
			};
			add_action( 'phpmailer_init', $smtp_cb, 999 );
		}

		$sent = (bool) wp_mail( $to_email, wp_strip_all_tags( $subject ), $html, $headers );

		if ( $smtp_cb ) {
			remove_action( 'phpmailer_init', $smtp_cb, 999 );
		}
		return $sent;
	}

	/**
	 * Collect price-alert watcher rows whose product price has genuinely dropped and awaits notification.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_pending_dropped_alerts( int $limit = 120 ): array {
		if ( ! self::is_enabled() ) {
			return array();
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE signal_type = 'price_alert' AND status IN ('active','notified') AND contact_email <> '' ORDER BY updated_at DESC LIMIT %d",
				max( 10, min( 400, $limit ) )
			),
			ARRAY_A
		);
		if ( empty( $rows ) ) {
			return array();
		}

		$price_cache = array();
		$dropped     = array();
		foreach ( $rows as $row ) {
			$pid = (int) ( $row['product_id'] ?? 0 );
			$vid = (int) ( $row['variation_id'] ?? 0 );
			if ( $pid <= 0 ) {
				continue;
			}
			$cache_key = $pid . ':' . $vid;
			if ( ! isset( $price_cache[ $cache_key ] ) ) {
				$prod                      = wc_get_product( $pid );
				$price_cache[ $cache_key ] = ( $prod instanceof \WC_Product ) ? self::get_canonical_product_price( $prod, $vid ) : 0.0;
			}
			$cur_price = (float) $price_cache[ $cache_key ];
			$reg_price = (float) ( $row['registered_price'] ?? 0 );
			$last_ntf  = (float) ( $row['last_notified_price'] ?? 0 );
			$baseline  = $last_ntf > 0 ? min( $last_ntf, $reg_price ) : $reg_price;

			if ( $cur_price > 0 && $baseline > 0 && $cur_price < $baseline ) {
				$row['current_price'] = $cur_price;
				$row['drop_pct']      = round( ( ( $reg_price - $cur_price ) / max( 0.01, $reg_price ) ) * 100, 1 );
				$dropped[]            = $row;
			}
		}
		return $dropped;
	}

	/**
	 * Count how many price-drop alert watchers currently have a lower price ready for notification.
	 */
	public static function get_pending_dropped_count(): int {
		return count( self::get_pending_dropped_alerts( 150 ) );
	}

	/**
	 * Highest signal ID already acknowledged by an admin.
	 */
	public static function get_seen_max_signal_id(): int {
		$seen = get_option( self::SEEN_SIGNAL_OPT, false );
		return ( false === $seen || '' === $seen ) ? 0 : absint( $seen );
	}

	/**
	 * Count newly submitted Price Drop Alert requests not yet reviewed by admin.
	 */
	public static function get_unseen_alert_requests_count(): int {
		if ( ! self::is_enabled() ) {
			return 0;
		}
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) {
			return 0;
		}
		$seen_id = self::get_seen_max_signal_id();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE signal_type = 'price_alert' AND status = 'active' AND id > %d",
				$seen_id
			)
		);
	}

	/**
	 * Mark all current Price Drop Alert requests as reviewed by admin.
	 */
	public static function mark_alert_requests_seen(): int {
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$max_id = (int) $wpdb->get_var( "SELECT COALESCE(MAX(id), 0) FROM {$table} WHERE signal_type = 'price_alert'" );
		update_option( self::SEEN_SIGNAL_OPT, $max_id, false );
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}
		return $max_id;
	}

	/**
	 * Admin AJAX: Acknowledge new price alert requests and clear notification counter.
	 */
	public static function ajax_mark_requests_seen(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );
		$max_id = self::mark_alert_requests_seen();
		wp_send_json_success(
			array(
				'max_id'  => $max_id,
				'message' => __( 'New price-alert requests marked as reviewed.', 'wsp-elementor-product' ),
			)
		);
	}

	/**
	 * Build a ready-to-send localized Price Drop email draft for a specific watcher row.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_watcher_email_draft( int $signal_id, string $lang_override = '' ): array {
		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $signal_id ), ARRAY_A );
		if ( ! is_array( $row ) ) {
			return array();
		}

		$pid  = (int) ( $row['product_id'] ?? 0 );
		$vid  = (int) ( $row['variation_id'] ?? 0 );
		$prod = wc_get_product( $pid );
		if ( ! ( $prod instanceof \WC_Product ) ) {
			return array();
		}
		$target_prod = ( $vid > 0 ) ? ( wc_get_product( $vid ) ?: $prod ) : $prod;
		$uid         = (int) ( $row['user_id'] ?? 0 );
		$uobj        = $uid > 0 ? get_userdata( $uid ) : null;
		$email       = sanitize_email( (string) ( $row['contact_email'] ?? ( $uobj ? $uobj->user_email : '' ) ) );
		$cust_name   = $uobj ? ( trim( (string) $uobj->first_name ) ?: (string) $uobj->display_name ) : '';

		$raw_lang = $lang_override ?: (string) ( $row['lang'] ?? '' );
		$lang     = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( $raw_lang )
			: ( sanitize_key( substr( $raw_lang, 0, 2 ) ) ?: 'en' );
		if ( ! in_array( $lang, array( 'fa', 'de', 'fr', 'en' ), true ) ) {
			$lang = 'en';
		}

		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$t_pid = Polylang_Compat::translate_post_id( $pid, $lang );
			if ( $t_pid > 0 && $t_pid !== $pid ) {
				$t_prod = wc_get_product( $t_pid );
				if ( $t_prod instanceof \WC_Product ) {
					$prod        = $t_prod;
					$target_prod = ( $vid > 0 ) ? ( wc_get_product( $vid ) ?: $prod ) : $prod;
				}
			}
		}

		$switched   = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::switch_email_locale( $lang ) : false;
		$reg_price  = (float) ( $row['registered_price'] ?? 0 );
		$cur_price  = self::get_canonical_product_price( $prod, $vid );
		$is_dropped = ( $reg_price > 0 && $cur_price > 0 && $cur_price < $reg_price );
		$drop_pct   = $is_dropped ? round( ( ( $reg_price - $cur_price ) / $reg_price ) * 100, 0 ) : 0.0;
		$site_name  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$prod_name  = wp_strip_all_tags( $target_prod->get_name() );
		$old_fmt    = wp_strip_all_tags( html_entity_decode( (string) wc_price( $reg_price ), ENT_QUOTES, 'UTF-8' ) );
		$new_fmt    = wp_strip_all_tags( html_entity_decode( (string) wc_price( $cur_price ), ENT_QUOTES, 'UTF-8' ) );
		$pct_fmt    = number_format_i18n( $drop_pct ) . '%';
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			Polylang_Compat::restore_email_locale( $switched );
		}

		if ( $is_dropped ) {
			$tpl = array(
				'fa' => array(
					'subj' => sprintf( 'کاهش قیمت %1$s (%2$s تخفیف) — %3$s', $prod_name, $pct_fmt, $site_name ),
					'body' => sprintf(
						"%1\$s\n\nخبر خوب! قیمت محصول «%2\$s» که در لیست اطلاع‌رسانی کاهش قیمت شما بود، از %3\$s به %4\$s (%5\$s کمتر) کاهش پیدا کرد.\n\nمی‌توانید هم‌اکنون از طریق دکمه زیر محصول را سفارش دهید.",
						$cust_name ? sprintf( 'سلام %s عزیز،', $cust_name ) : 'سلام دوست گرامی،',
						$prod_name,
						$old_fmt,
						$new_fmt,
						$pct_fmt
					),
					'cta'  => 'مشاهده و خرید محصول',
				),
				'de' => array(
					'subj' => sprintf( 'Preissenkung: %1$s (%2$s günstiger) — %3$s', $prod_name, $pct_fmt, $site_name ),
					'body' => sprintf(
						"%1\$s\n\ngute Nachrichten! Der Preis für \"%2\$s\" auf Ihrer Merkliste ist von %3\$s auf %4\$s (%5\$s Ersparnis) gesunken.\n\nSichern Sie sich das Produkt direkt über den Button unten.",
						$cust_name ? sprintf( 'Hallo %s,', $cust_name ) : 'Guten Tag,',
						$prod_name,
						$old_fmt,
						$new_fmt,
						$pct_fmt
					),
					'cta'  => 'Jetzt ansehen & bestellen',
				),
				'fr' => array(
					'subj' => sprintf( 'Baisse de prix : %1$s (-%2$s) — %3$s', $prod_name, $pct_fmt, $site_name ),
					'body' => sprintf(
						"%1\$s\n\nbonne nouvelle ! Le prix du produit « %2\$s » que vous suivez vient de passer de %3\$s à %4\$s (-%5\$s).\n\nProfitez-en dès maintenant avant rupture de stock.",
						$cust_name ? sprintf( 'Bonjour %s,', $cust_name ) : 'Bonjour,',
						$prod_name,
						$old_fmt,
						$new_fmt,
						$pct_fmt
					),
					'cta'  => 'Voir le produit et commander',
				),
				'en' => array(
					'subj' => sprintf( 'Price Drop Alert: %1$s (%2$s off) — %3$s', $prod_name, $pct_fmt, $site_name ),
					'body' => sprintf(
						"%1\$s\n\ngood news! A product you have been watching — \"%2\$s\" — has dropped in price from %3\$s to %4\$s (%5\$s off).\n\nShop now using the button below before it sells out.",
						$cust_name ? sprintf( 'Hello %s,', $cust_name ) : 'Hello,',
						$prod_name,
						$old_fmt,
						$new_fmt,
						$pct_fmt
					),
					'cta'  => 'Shop Now Before It Sells Out',
				),
			);
		} else {
			$tpl = array(
				'fa' => array(
					'subj' => sprintf( 'اطلاع‌رسانی درباره %1$s — %2$s', $prod_name, $site_name ),
					'body' => sprintf(
						"%1\$s\n\nمحصول «%2\$s» که به لیست پیگیری شما اضافه شده بود هم‌اکنون با قیمت %3\$s موجود است و برای شما پیام ویژه‌ای آماده کرده‌ایم.",
						$cust_name ? sprintf( 'سلام %s عزیز،', $cust_name ) : 'سلام دوست گرامی،',
						$prod_name,
						$new_fmt
					),
					'cta'  => 'مشاهده محصول',
				),
				'de' => array(
					'subj' => sprintf( 'Preis-Update zu %1$s — %2$s', $prod_name, $site_name ),
					'body' => sprintf(
						"%1\$s\n\nIhr beobachtetes Produkt \"%2\$s\" ist aktuell zum Preis von %3\$s verfügbar.",
						$cust_name ? sprintf( 'Hallo %s,', $cust_name ) : 'Guten Tag,',
						$prod_name,
						$new_fmt
					),
					'cta'  => 'Produkt ansehen',
				),
				'fr' => array(
					'subj' => sprintf( 'Mise à jour pour %1$s — %2$s', $prod_name, $site_name ),
					'body' => sprintf(
						"%1\$s\n\nle produit « %2\$s » que vous suivez est actuellement disponible au prix de %3\$s.",
						$cust_name ? sprintf( 'Bonjour %s,', $cust_name ) : 'Bonjour,',
						$prod_name,
						$new_fmt
					),
					'cta'  => 'Voir le produit',
				),
				'en' => array(
					'subj' => sprintf( 'Update on %1$s — %2$s', $prod_name, $site_name ),
					'body' => sprintf(
						"%1\$s\n\nthe product you saved on your watchlist — \"%2\$s\" — is currently available at %3\$s.",
						$cust_name ? sprintf( 'Hello %s,', $cust_name ) : 'Hello,',
						$prod_name,
						$new_fmt
					),
					'cta'  => 'View Product',
				),
			);
		}

		$t = $tpl[ $lang ] ?? $tpl['en'];
		return array(
			'signal_id'        => $signal_id,
			'user_id'          => $uid,
			'email'            => $email,
			'customer_name'    => $cust_name,
			'lang'             => $lang,
			'product_id'       => $pid,
			'variation_id'     => $vid,
			'product_name'     => $prod_name,
			'product_url'      => add_query_arg( 'wsp_src', 'price_drop', $target_prod->get_permalink() ),
			'product_image'    => ( $target_prod->get_image_id() ?: $prod->get_image_id() ) ? (string) wp_get_attachment_image_url( $target_prod->get_image_id() ?: $prod->get_image_id(), 'medium' ) : '',
			'registered_price' => $reg_price,
			'current_price'    => $cur_price,
			'old_fmt'          => $old_fmt,
			'new_fmt'          => $new_fmt,
			'drop_pct'         => $drop_pct,
			'pct_fmt'          => $pct_fmt,
			'is_dropped'       => $is_dropped,
			'subject'          => $t['subj'],
			'body'             => $t['body'],
			'cta_label'        => $t['cta'],
		);
	}

	/**
	 * Dispatch a ready-made or admin-edited Price Drop email for a single watcher row via Loyalty_Notifications.
	 *
	 * @param array<string, mixed> $overrides Optional edited fields (`subject`, `body`, `cta_label`, `lang`, `coupon_code`).
	 * @return array<string, mixed>
	 */
	public static function send_manual_watcher_email( int $signal_id, array $overrides = array() ): array {
		$lang_ov = isset( $overrides['lang'] ) ? sanitize_key( (string) $overrides['lang'] ) : '';
		$draft   = self::get_watcher_email_draft( $signal_id, $lang_ov );
		if ( empty( $draft ) || ! is_email( (string) ( $draft['email'] ?? '' ) ) ) {
			return array( 'sent' => false, 'error' => __( 'Watcher record or recipient email is unavailable.', 'wsp-elementor-product' ) );
		}

		$lang      = (string) $draft['lang'];
		$subject   = isset( $overrides['subject'] ) && '' !== trim( (string) $overrides['subject'] ) ? sanitize_text_field( (string) $overrides['subject'] ) : (string) $draft['subject'];
		$body_text = isset( $overrides['body'] ) && '' !== trim( (string) $overrides['body'] ) ? wp_kses_post( (string) $overrides['body'] ) : (string) $draft['body'];
		$cta_label = isset( $overrides['cta_label'] ) && '' !== trim( (string) $overrides['cta_label'] ) ? sanitize_text_field( (string) $overrides['cta_label'] ) : (string) $draft['cta_label'];
		$coupon    = isset( $overrides['coupon_code'] ) ? sanitize_text_field( (string) $overrides['coupon_code'] ) : '';

		if ( '' !== $coupon ) {
			$subject   = str_replace( '{coupon_code}', $coupon, $subject );
			$body_text = str_replace( '{coupon_code}', $coupon, $body_text );
		}

		$ln_cfg    = class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ? Loyalty_Notifications::get_config() : array();
		$accent    = sanitize_hex_color( (string) ( $ln_cfg['brand_accent'] ?? '#ad8348' ) ) ?: '#ad8348';
		$dark      = sanitize_hex_color( (string) ( $ln_cfg['brand_dark'] ?? '#282624' ) ) ?: '#282624';
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$is_rtl    = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$dir       = $is_rtl ? 'rtl' : 'ltr';
		$align     = $is_rtl ? 'right' : 'left';
		$unsub_url = add_query_arg(
			array(
				'wsp_pda_unsub' => $signal_id,
				'sig'           => self::make_unsub_token( $signal_id, (string) $draft['email'] ),
			),
			home_url( '/' )
		);

		$labels = array(
			'fa' => array(
				'badge' => 'اطلاع‌رسانی کاهش قیمت',
				'was'   => 'قیمت قبلی:',
				'now'   => 'قیمت جدید:',
				'save'  => 'کاهش قیمت:',
				'cpn'   => 'کد تخفیف اختصاصی:',
				'unsub' => 'لغو اطلاع‌رسانی این محصول',
			),
			'de' => array(
				'badge' => 'Preisalarm-Benachrichtigung',
				'was'   => 'Vorher:',
				'now'   => 'Neuer Preis:',
				'save'  => 'Ersparnis:',
				'cpn'   => 'Ihr Gutscheincode:',
				'unsub' => 'Diesen Preisalarm abbestellen',
			),
			'fr' => array(
				'badge' => 'Alerte Baisse de Prix',
				'was'   => 'Ancien prix :',
				'now'   => 'Nouveau prix :',
				'save'  => 'Réduction :',
				'cpn'   => 'Votre code promo :',
				'unsub' => 'Se désinscrire de cette alerte',
			),
			'en' => array(
				'badge' => 'Price Drop Alert',
				'was'   => 'Previous Price:',
				'now'   => 'New Price:',
				'save'  => 'Price Drop:',
				'cpn'   => 'Extra Discount Code:',
				'unsub' => 'Unsubscribe from this price alert',
			),
		);
		$lbl = $labels[ $lang ] ?? $labels['en'];

		$img_html = '' !== $draft['product_image']
			? '<div style="margin-bottom:14px;"><img src="' . esc_url( (string) $draft['product_image'] ) . '" alt="' . esc_attr( (string) $draft['product_name'] ) . '" style="max-width:160px;height:auto;border-radius:10px;border:1px solid #e7dfd1;" /></div>'
			: '';

		$price_box = '<div style="padding:16px;border-radius:12px;background:#faf8f5;border:1px solid #ede5d8;margin:18px 0;">'
			. $img_html
			. '<div style="font-size:17px;font-weight:700;color:' . esc_attr( $dark ) . ';margin-bottom:8px;">' . esc_html( (string) $draft['product_name'] ) . '</div>';
		if ( ! empty( $draft['is_dropped'] ) ) {
			$price_box .= '<div style="font-size:13.5px;color:#64748b;margin-bottom:4px;">' . esc_html( $lbl['was'] ) . ' <del>' . esc_html( (string) $draft['old_fmt'] ) . '</del></div>'
				. '<div style="font-size:18px;font-weight:800;color:#15803d;margin-bottom:4px;">' . esc_html( $lbl['now'] ) . ' ' . esc_html( (string) $draft['new_fmt'] ) . '</div>'
				. '<div style="font-size:12.5px;font-weight:700;color:' . esc_attr( $accent ) . ';">' . esc_html( $lbl['save'] ) . ' ' . esc_html( (string) $draft['pct_fmt'] ) . '</div>';
		} else {
			$price_box .= '<div style="font-size:18px;font-weight:800;color:' . esc_attr( $dark ) . ';">' . esc_html( $lbl['now'] ) . ' ' . esc_html( (string) $draft['new_fmt'] ) . '</div>';
		}
		$price_box .= '</div>';

		$coupon_box = '';
		if ( '' !== $coupon ) {
			$coupon_box = '<div style="margin:14px 0;padding:12px 16px;background:#fffbf2;border:1.5px dashed ' . esc_attr( $accent ) . ';border-radius:10px;">'
				. '<div style="font-size:12px;color:#64748b;margin-bottom:4px;">' . esc_html( $lbl['cpn'] ) . '</div>'
				. '<div style="font-size:18px;font-weight:800;letter-spacing:1.2px;color:' . esc_attr( $dark ) . ';">' . esc_html( $coupon ) . '</div>'
				. '</div>';
		}

		$banner_title = ! empty( $draft['is_dropped'] )
			? ( '-' . $draft['pct_fmt'] . ' · ' . $draft['new_fmt'] )
			: (string) $draft['product_name'];

		$html = '<div dir="' . esc_attr( $dir ) . '" style="text-align:' . esc_attr( $align ) . ';max-width:600px;margin:0 auto;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Tahoma,Arial,sans-serif;color:#1e293b;">'
			. '<div style="background:' . esc_attr( $dark ) . ';color:#ffffff;padding:22px 26px;border-radius:14px 14px 0 0;">'
			. '<div style="font-size:11px;text-transform:uppercase;letter-spacing:1.2px;color:#e6c697;font-weight:700;">' . esc_html( $site_name ) . ' · ' . esc_html( $lbl['badge'] ) . '</div>'
			. '<div style="font-size:22px;font-weight:800;margin-top:6px;">' . esc_html( $banner_title ) . '</div>'
			. '</div>'
			. '<div style="background:#ffffff;border:1px solid #e7dfd1;border-top:none;border-radius:0 0 14px 14px;padding:24px 26px;">'
			. '<div style="font-size:14.5px;line-height:1.75;color:#334155;">' . wpautop( $body_text ) . '</div>'
			. $price_box
			. $coupon_box
			. '<div style="margin:20px 0;"><a href="' . esc_url( (string) $draft['product_url'] ) . '" style="display:inline-block;padding:12px 24px;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;border-radius:999px;font-weight:700;font-size:14px;">' . esc_html( $cta_label ) . '</a></div>'
			. '<p style="margin:18px 0 0;padding-top:14px;border-top:1px solid #efeae1;font-size:12px;color:#94a3b8;"><a href="' . esc_url( $unsub_url ) . '" style="color:#64748b;">' . esc_html( $lbl['unsub'] ) . '</a></p>'
			. '</div></div>';

		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Notifications', 'deliver_custom_email' ) ) {
			$res     = Loyalty_Notifications::deliver_custom_email( (string) $draft['email'], $subject, $html, $lang, 'price_drop_alert' );
			$sent    = ! empty( $res['ok'] ) || ! empty( $res['sent'] );
			$err_txt = ! empty( $res['message'] ) ? (string) $res['message'] : (string) ( $res['detail'] ?? '' );
			$err     = ! $sent && '' !== $err_txt ? $err_txt : '';
		} else {
			$switched = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::switch_email_locale( $lang ) : false;
			$full     = '<!DOCTYPE html><html dir="' . esc_attr( $dir ) . '" lang="' . esc_attr( $lang ) . '"><head><meta charset="UTF-8"></head><body dir="' . esc_attr( $dir ) . '" style="margin:0;padding:24px 14px;background:#f4efe6;text-align:' . esc_attr( $align ) . ';">' . $html . '</body></html>';
			$sent     = self::send_branded_mail( (string) $draft['email'], $subject, $full, $ln_cfg );
			if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
				Polylang_Compat::restore_email_locale( $switched );
			}
			$err      = $sent ? '' : __( 'Mail transport failed.', 'wsp-elementor-product' );
		}

		if ( $sent ) {
			global $wpdb;
			$table = self::table_name();
			$now   = current_time( 'mysql' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$cur_cnt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT notify_count FROM {$table} WHERE id = %d", $signal_id ) );
			$rec_p   = (float) $draft['current_price'] > 0 ? (float) $draft['current_price'] : (float) $draft['registered_price'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'last_notified_price' => $rec_p,
					'status'              => 'notified',
					'notify_count'        => $cur_cnt + 1,
					'last_notified_at'    => $now,
					'updated_at'          => $now,
				),
				array( 'id' => $signal_id ),
				array( '%f', '%s', '%d', '%s', '%s' ),
				array( '%d' )
			);
			delete_transient( 'wsp_pda_top_stats_v1' );
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
				Admin_Hub::invalidate_action_counts_cache();
			}
		}

		return array(
			'sent'  => $sent,
			'email' => (string) $draft['email'],
			'error' => $err,
		);
	}

	/**
	 * Admin AJAX: Return localized ready-made Price Drop email draft for Edit & Send modal.
	 */
	public static function ajax_get_watcher_draft(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$signal_id = isset( $_POST['signal_id'] ) ? absint( $_POST['signal_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$lang      = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$draft     = self::get_watcher_email_draft( $signal_id, $lang );
		if ( empty( $draft ) ) {
			wp_send_json_error( array( 'message' => __( 'Watcher record or product no longer exists.', 'wsp-elementor-product' ) ), 404 );
		}
		wp_send_json_success( $draft );
	}

	/**
	 * Admin AJAX: Send a ready-made or custom Price Drop email to a watcher.
	 */
	public static function ajax_send_watcher_email(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$signal_id = isset( $_POST['signal_id'] ) ? absint( $_POST['signal_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$overrides = array();
		if ( isset( $_POST['subject'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$overrides['subject'] = sanitize_text_field( wp_unslash( (string) $_POST['subject'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST['body'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$overrides['body'] = wp_kses_post( wp_unslash( (string) $_POST['body'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST['cta_label'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$overrides['cta_label'] = sanitize_text_field( wp_unslash( (string) $_POST['cta_label'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$overrides['lang'] = sanitize_key( wp_unslash( (string) $_POST['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		if ( isset( $_POST['coupon_code'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$overrides['coupon_code'] = sanitize_text_field( wp_unslash( (string) $_POST['coupon_code'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		$res = self::send_manual_watcher_email( $signal_id, $overrides );
		if ( empty( $res['sent'] ) ) {
			wp_send_json_error( array( 'message' => $res['error'] ?: __( 'Could not deliver email.', 'wsp-elementor-product' ) ), 400 );
		}
		wp_send_json_success(
			array(
				'message' => sprintf(
					/* translators: %s: recipient email */
					__( 'Price drop email sent successfully to %s.', 'wsp-elementor-product' ),
					(string) $res['email']
				),
			)
		);
	}

	/**
	 * Admin AJAX: Bulk-send ready Price Drop emails to all watchers whose product price dropped.
	 */
	public static function ajax_send_all_dropped_emails(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		$pending = self::get_pending_dropped_alerts( 60 );
		$sent    = 0;
		foreach ( $pending as $row ) {
			$res = self::send_manual_watcher_email( (int) $row['id'] );
			if ( ! empty( $res['sent'] ) ) {
				++$sent;
			}
		}
		wp_send_json_success(
			array(
				'sent'    => $sent,
				'message' => sprintf(
					/* translators: %d: emails sent */
					__( 'Ready price drop emails delivered to %d waiting customer(s).', 'wsp-elementor-product' ),
					$sent
				),
			)
		);
	}

	/**
	 * Render standard WooCommerce single-product hook fallback if WSP widgets were not used.
	 */
	public static function render_standard_product_hook(): void {
		global $product;
		if ( ! ( $product instanceof \WC_Product ) ) {
			return;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_on_product_page'] ?? 'yes' ) ) {
			return;
		}
		echo self::render_price_alert_box( $product, 'hook' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Shortcode `[wsp_price_alert_button]` for custom Elementor or WoodMart Layout placements.
	 */
	public static function shortcode_price_alert_button(): string {
		global $product;
		if ( ! ( $product instanceof \WC_Product ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( get_the_ID() );
		}
		if ( ! ( $product instanceof \WC_Product ) ) {
			return '';
		}
		return self::render_price_alert_box( $product, 'shortcode' );
	}

	/**
	 * Render lightweight Price Drop Alert widget/trigger on Single Product page.
	 * Uses direct 1-click subscribe/toggle for logged-in shoppers (no target price form!)
	 * and a single-input email popover for guests.
	 */
	public static function render_price_alert_box( \WC_Product $product, string $context = 'summary' ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_on_product_page'] ?? 'yes' ) ) {
			return '';
		}
		$pid = (int) $product->get_id();
		if ( $pid <= 0 || isset( self::$rendered_products[ $pid ] ) ) {
			return '';
		}
		$is_in_stock   = $product->is_in_stock();
		$restock_ok    = ( 'yes' === ( $cfg['enable_restock_waitlist'] ?? 'yes' ) );
		$signal_type   = ( ! $is_in_stock && $restock_ok ) ? 'restock' : 'price_alert';
		$cur_price     = self::get_canonical_product_price( $product, 0 );
		if ( 'price_alert' === $signal_type && $cur_price <= 0 ) {
			return '';
		}

		self::$rendered_products[ $pid ] = true;
		self::maybe_install_schema();

		if ( class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::enqueue_assets();
		}

		$uid         = is_user_logged_in() ? get_current_user_id() : 0;
		$user_email  = '';
		$is_watching = false;
		if ( $uid > 0 ) {
			$u = get_userdata( $uid );
			if ( $u ) {
				$user_email = (string) $u->user_email;
			}
			global $wpdb;
			$table = self::table_name();
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$is_watching = (bool) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE signal_type = %s AND user_id = %d AND product_id = %d AND status = 'active' LIMIT 1",
					$signal_type,
					$uid,
					$pid
				)
			);
		} elseif ( 'yes' !== ( $cfg['allow_guest_email'] ?? 'yes' ) ) {
			$user_email = '';
		}

		$allow_guest  = ( 'yes' === ( $cfg['allow_guest_email'] ?? 'yes' ) );
		$allow_target = ( 'yes' === ( $cfg['allow_target_price'] ?? 'no' ) && 'price_alert' === $signal_type );
		$oneclick     = ( $uid > 0 && ! $allow_target );
		$btn_idle     = ( 'restock' === $signal_type ) ? __( 'Notify Me When Back in Stock', 'wsp-elementor-product' ) : __( 'Notify Me on Price Drop', 'wsp-elementor-product' );
		$btn_active   = ( 'restock' === $signal_type ) ? __( 'On Restock Waitlist', 'wsp-elementor-product' ) : __( 'Watching Price Drops', 'wsp-elementor-product' );
		$pill_idle    = ( 'restock' === $signal_type ) ? __( 'Waitlist', 'wsp-elementor-product' ) : __( 'Price Alert', 'wsp-elementor-product' );
		$pop_title    = ( 'restock' === $signal_type ) ? __( 'Back-in-Stock Waitlist', 'wsp-elementor-product' ) : __( 'Price Drop Alert', 'wsp-elementor-product' );
		$pop_desc     = ( 'restock' === $signal_type ) ? __( 'Enter your email and we will notify you as soon as this item is back in stock.', 'wsp-elementor-product' ) : __( 'Receive an instant notification when this product drops in price.', 'wsp-elementor-product' );

		ob_start();
		?>
		<div class="wsp-pda-box<?php echo $is_watching ? ' is-watching' : ''; ?><?php echo 'restock' === $signal_type ? ' is-restock' : ''; ?>"
			data-wsp-pda-box
			data-product-id="<?php echo esc_attr( (string) $pid ); ?>"
			data-variation-id="0"
			data-signal-type="<?php echo esc_attr( $signal_type ); ?>"
			data-restock-allowed="<?php echo $restock_ok ? '1' : '0'; ?>"
			data-current-price="<?php echo esc_attr( (string) $cur_price ); ?>"
			data-logged-in="<?php echo $uid > 0 ? '1' : '0'; ?>"
			data-oneclick="<?php echo $oneclick ? '1' : '0'; ?>"
			data-context="<?php echo esc_attr( $context ); ?>">
			<button type="button" class="wsp-pda-trigger" aria-expanded="false">
				<span class="wsp-pda-trigger-left">
					<span class="wsp-pda-ico" aria-hidden="true">
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
					</span>
					<span class="wsp-pda-btn-text">
						<?php echo $is_watching ? esc_html( $btn_active ) : esc_html( $btn_idle ); ?>
					</span>
				</span>
				<span class="wsp-pda-pill"><?php echo $is_watching ? esc_html__( 'Active', 'wsp-elementor-product' ) : esc_html( $pill_idle ); ?></span>
			</button>

			<?php if ( $oneclick ) : ?>
				<div class="wsp-pda-msg" aria-live="polite"></div>
			<?php else : ?>
				<div class="wsp-pda-popover" hidden>
					<div class="wsp-pda-pop-head">
						<strong><?php echo esc_html( $pop_title ); ?></strong>
						<button type="button" class="wsp-pda-close" aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">&times;</button>
					</div>
					<p class="wsp-pda-pop-desc"><?php echo esc_html( $pop_desc ); ?></p>
					<?php if ( 0 === $uid && ! $allow_guest ) : ?>
						<p class="wsp-pda-login-note">
							<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>"><?php esc_html_e( 'Sign in to activate alert', 'wsp-elementor-product' ); ?></a>
						</p>
					<?php else : ?>
						<div class="wsp-pda-fields">
							<?php if ( 0 === $uid ) : ?>
								<input type="email" class="wsp-pda-email" placeholder="<?php esc_attr_e( 'Your email address...', 'wsp-elementor-product' ); ?>" value="<?php echo esc_attr( $user_email ); ?>" required />
							<?php endif; ?>
							<?php if ( $allow_target ) : ?>
								<input type="number" step="0.01" min="0" max="<?php echo esc_attr( (string) $cur_price ); ?>" class="wsp-pda-target" placeholder="<?php esc_attr_e( 'Optional target price (empty = any drop)', 'wsp-elementor-product' ); ?>" />
							<?php endif; ?>
							<button type="button" class="wsp-pda-submit">
								<?php echo 'restock' === $signal_type ? esc_html__( 'Join Waitlist', 'wsp-elementor-product' ) : esc_html__( 'Activate Alert', 'wsp-elementor-product' ); ?>
							</button>
						</div>
					<?php endif; ?>
					<div class="wsp-pda-msg" aria-live="polite"></div>
				</div>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: Instant 1-click toggle for Price Drop Alert or Restock Waitlist.
	 */
	public static function ajax_toggle_price_alert(): void {
		Polylang_Compat::maybe_reload_domain();
		$pid         = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$vid         = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email       = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$lang        = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$signal_type = isset( $_POST['signal_type'] ) && 'restock' === sanitize_key( wp_unslash( (string) $_POST['signal_type'] ) ) ? 'restock' : 'price_alert'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$uid         = is_user_logged_in() ? get_current_user_id() : 0;

		if ( $pid <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'wsp-elementor-product' ) ), 400 );
		}
		if ( 0 === $uid && ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'wsp-elementor-product' ) ), 400 );
		}

		self::maybe_install_schema();
		if ( $uid > 0 && '' === $email ) {
			$u = get_userdata( $uid );
			if ( $u ) {
				$email = (string) $u->user_email;
			}
		}

		$eh          = self::hash_identifier( $uid, $email );
		$direct_prod = self::resolve_direct_product( $pid );
		$target_pid  = $direct_prod ? (int) $direct_prod->get_id() : $pid;
		global $wpdb;
		$table       = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing_id = (int) ( $uid > 0
			? $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE signal_type = %s AND user_id = %d AND product_id = %d AND variation_id = %d AND status = 'active' LIMIT 1",
					$signal_type,
					$uid,
					$target_pid,
					$vid
				)
			)
			: $wpdb->get_var(
				$wpdb->prepare(
					"SELECT id FROM {$table} WHERE signal_type = %s AND user_id = 0 AND product_id = %d AND variation_id = %d AND email_hash = %s AND status = 'active' LIMIT 1",
					$signal_type,
					$target_pid,
					$vid,
					$eh
				)
			) );

		if ( $existing_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'status'     => 'removed',
					'updated_at' => current_time( 'mysql' ),
				),
				array( 'id' => $existing_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			if ( $uid > 0 && class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
				Smart_Recommendations::invalidate_user_profile( $uid );
			}
			delete_transient( 'wsp_pda_top_stats_v1' );
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
				Admin_Hub::invalidate_action_counts_cache();
			}
			wp_send_json_success(
				array(
					'ok'          => true,
					'signal_type' => $signal_type,
					'status'      => 'removed',
					'message'     => 'restock' === $signal_type ? __( 'Removed from restock waitlist.', 'wsp-elementor-product' ) : __( 'Price drop alert removed.', 'wsp-elementor-product' ),
				)
			);
		}

		$res = 'restock' === $signal_type
			? self::subscribe_restock_alert( $target_pid, $vid, $uid, $email, $lang )
			: self::subscribe_price_alert( $target_pid, $vid, $uid, $email, 0.0, $lang );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( $res, 400 );
		}
		wp_send_json_success( $res );
	}

	/**
	 * AJAX: Subscribe to Price Drop Alert or Back-in-Stock Waitlist.
	 */
	public static function ajax_subscribe(): void {
		Polylang_Compat::maybe_reload_domain();
		$pid         = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$vid         = isset( $_POST['variation_id'] ) ? absint( wp_unslash( $_POST['variation_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email       = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$target      = isset( $_POST['target_price'] ) ? (float) wp_unslash( $_POST['target_price'] ) : 0.0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$lang        = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$signal_type = isset( $_POST['signal_type'] ) && 'restock' === sanitize_key( wp_unslash( (string) $_POST['signal_type'] ) ) ? 'restock' : 'price_alert'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$uid         = is_user_logged_in() ? get_current_user_id() : 0;

		if ( $pid <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid product.', 'wsp-elementor-product' ) ), 400 );
		}

		// Simple per-IP / user rate-limit to keep endpoints abuse-proof without blocking cached guest views.
		$ip_key = 'wsp_pda_rl_' . md5( (string) ( $_SERVER['REMOTE_ADDR'] ?? '0' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$hits   = (int) get_transient( $ip_key );
		if ( $hits >= 20 ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Please wait a moment.', 'wsp-elementor-product' ) ), 429 );
		}
		set_transient( $ip_key, $hits + 1, MINUTE_IN_SECONDS );

		$res = 'restock' === $signal_type
			? self::subscribe_restock_alert( $pid, $vid, $uid, $email, $lang )
			: self::subscribe_price_alert( $pid, $vid, $uid, $email, $target, $lang );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( $res, 400 );
		}
		wp_send_json_success( $res );
	}

	/**
	 * AJAX: Remove alert or wishlist signal for logged-in customer.
	 */
	public static function ajax_remove(): void {
		if ( ! is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Sign in required.', 'wsp-elementor-product' ) ), 401 );
		}
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );

		$sig_id = isset( $_POST['signal_id'] ) ? absint( wp_unslash( $_POST['signal_id'] ) ) : 0;
		$uid    = get_current_user_id();
		if ( $sig_id <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid record.', 'wsp-elementor-product' ) ), 400 );
		}

		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$updated = $wpdb->update(
			$table,
			array(
				'status'     => 'removed',
				'updated_at' => current_time( 'mysql' ),
			),
			array(
				'id'      => $sig_id,
				'user_id' => $uid,
			),
			array( '%s', '%s' ),
			array( '%d', '%d' )
		);

		if ( false === $updated ) {
			wp_send_json_error( array( 'message' => __( 'Could not remove item.', 'wsp-elementor-product' ) ), 500 );
		}
		if ( class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::invalidate_user_profile( $uid );
		}
		delete_transient( 'wsp_pda_top_stats_v1' );
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}
		wp_send_json_success( array( 'removed' => true ) );
	}

	/**
	 * AJAX: Track Wishlist heart clicks & behavioral interactions cleanly in SQL.
	 */
	public static function ajax_track_wishlist(): void {
		$pid         = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$guest_token = isset( $_POST['guest_token'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['guest_token'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$lang        = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$force       = isset( $_POST['state'] ) ? sanitize_key( wp_unslash( (string) $_POST['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$sig_type    = isset( $_POST['signal_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['signal_type'] ) ) : 'wishlist'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$source      = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( (string) $_POST['source'] ) ) : 'view'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$uid         = is_user_logged_in() ? get_current_user_id() : 0;

		if ( $pid <= 0 ) {
			wp_send_json_error( array( 'message' => 'invalid_product' ), 400 );
		}
		if ( 'behavior' === $sig_type ) {
			$res = self::record_behavior_signal( $pid, $uid, $guest_token, $source, $lang );
			wp_send_json_success( $res );
		}
		$res = self::track_wishlist_signal( $pid, $uid, $guest_token, $lang, $force );
		if ( ! empty( $res['ok'] ) && ! empty( $res['active'] ) ) {
			self::record_behavior_signal( $pid, $uid, $guest_token, 'wishlist', $lang );
		}
		wp_send_json_success( $res );
	}

	/**
	 * Fetch user's active price alerts and wishlist items for Customer My Account Dashboard.
	 *
	 * @return array{alerts: array<int, array<string, mixed>>, wishlist: array<int, array<string, mixed>>}
	 */
	public static function get_user_dashboard_signals( int $user_id ): array {
		if ( $user_id <= 0 ) {
			return array( 'alerts' => array(), 'wishlist' => array() );
		}
		self::maybe_install_schema();
		self::sync_external_wishlists( $user_id );
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE user_id = %d AND status IN ('active','notified') ORDER BY updated_at DESC LIMIT 80",
				$user_id
			),
			ARRAY_A
		);

		$alerts   = array();
		$restock  = array();
		$wishlist = array();
		foreach ( (array) $rows as $r ) {
			if ( 'price_alert' === (string) $r['signal_type'] ) {
				$alerts[] = $r;
			} elseif ( 'restock' === (string) $r['signal_type'] ) {
				$restock[] = $r;
			} elseif ( 'wishlist' === (string) $r['signal_type'] ) {
				$wishlist[] = $r;
			}
		}
		return array( 'alerts' => $alerts, 'restock' => $restock, 'wishlist' => $wishlist );
	}

	/**
	 * Render Customer My Account Endpoint ("Price Alerts & Wishlist").
	 */
	public static function render_account_endpoint(): void {
		if ( ! is_user_logged_in() ) {
			echo '<p>' . esc_html__( 'Please sign in to view your Price Drop Alerts and Wishlist.', 'wsp-elementor-product' ) . '</p>';
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::enqueue_assets();
		}

		$uid   = get_current_user_id();
		$data  = self::get_user_dashboard_signals( $uid );
		$nonce = wp_create_nonce( 'wsp_ajax_nonce' );
		?>
		<div class="wsp-acc-pda-portal" data-wsp-acc-pda data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<div class="wsp-acc-pane-head">
				<div>
					<h2><?php esc_html_e( 'Price Drop Watchlist & Wishlist', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Track your watched products, monitor live price drops, and jump straight to items you saved.', 'wsp-elementor-product' ); ?></p>
				</div>
			</div>

			<h3 class="wsp-acc-subhead"><?php esc_html_e( 'Active Price Drop Alerts', 'wsp-elementor-product' ); ?> (<?php echo esc_html( (string) count( $data['alerts'] ) ); ?>)</h3>
			<?php if ( empty( $data['alerts'] ) ) : ?>
				<div class="wsp-acc-empty-box">
					<p><?php esc_html_e( 'You have not added any products to your Price Drop Watchlist yet. Visit any product page and click "Notify Me on Price Drop".', 'wsp-elementor-product' ); ?></p>
				</div>
			<?php else : ?>
				<div class="wsp-acc-pda-grid">
					<?php foreach ( $data['alerts'] as $row ) : ?>
						<?php
						$pid    = Polylang_Compat::translate_post_id( (int) $row['product_id'] );
						$vid    = (int) ( $row['variation_id'] ?? 0 );
						$prod   = wc_get_product( $pid );
						if ( ! ( $prod instanceof \WC_Product ) ) {
							continue;
						}
						$target_obj = ( $vid > 0 ) ? ( wc_get_product( $vid ) ?: $prod ) : $prod;
						$cur_price  = self::get_canonical_product_price( $prod, $vid );
						$reg_price  = (float) $row['registered_price'];
						$dropped    = ( $reg_price > 0 && $cur_price > 0 && $cur_price < $reg_price );
						$drop_pct   = $dropped ? round( ( ( $reg_price - $cur_price ) / $reg_price ) * 100, 0 ) : 0;
						$img_id     = $target_obj->get_image_id() ?: $prod->get_image_id();
						?>
						<article class="wsp-acc-pda-card" data-signal-card="<?php echo esc_attr( (string) $row['id'] ); ?>">
							<a href="<?php echo esc_url( $target_obj->get_permalink() ); ?>" class="wsp-acc-pda-thumb">
								<?php echo $img_id ? wp_get_attachment_image( $img_id, 'medium', false, array( 'loading' => 'lazy' ) ) : wc_placeholder_img( 'medium' ); ?>
								<?php if ( $dropped && $drop_pct >= 1 ) : ?>
									<span class="wsp-acc-pda-drop-badge">-<?php echo esc_html( (string) $drop_pct ); ?>%</span>
								<?php endif; ?>
							</a>
							<div class="wsp-acc-pda-info">
								<a href="<?php echo esc_url( $target_obj->get_permalink() ); ?>" class="wsp-acc-pda-title"><?php echo esc_html( $target_obj->get_name() ); ?></a>
								<div class="wsp-acc-pda-prices">
									<span><?php esc_html_e( 'Saved at:', 'wsp-elementor-product' ); ?> <strong><?php echo wp_kses_post( wc_price( $reg_price ) ); ?></strong></span>
									<span><?php esc_html_e( 'Now:', 'wsp-elementor-product' ); ?> <strong class="<?php echo $dropped ? 'is-dropped' : ''; ?>"><?php echo wp_kses_post( wc_price( $cur_price ) ); ?></strong></span>
									<?php if ( (float) $row['target_price'] > 0 ) : ?>
										<span><?php esc_html_e( 'Target:', 'wsp-elementor-product' ); ?> <strong><?php echo wp_kses_post( wc_price( (float) $row['target_price'] ) ); ?></strong></span>
									<?php endif; ?>
								</div>
								<div class="wsp-acc-pda-actions">
									<a href="<?php echo esc_url( $target_obj->get_permalink() ); ?>" class="wsp-acc-btn-sm is-primary"><?php esc_html_e( 'View Product', 'wsp-elementor-product' ); ?></a>
									<button type="button" class="wsp-acc-btn-sm is-ghost wsp-acc-pda-remove" data-signal-id="<?php echo esc_attr( (string) $row['id'] ); ?>"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></button>
								</div>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<h3 class="wsp-acc-subhead" style="margin-top:26px;"><?php esc_html_e( 'Back-in-Stock Waitlist', 'wsp-elementor-product' ); ?> (<?php echo esc_html( (string) count( $data['restock'] ?? array() ) ); ?>)</h3>
			<?php if ( empty( $data['restock'] ) ) : ?>
				<div class="wsp-acc-empty-box">
					<p><?php esc_html_e( 'No out-of-stock products on your waitlist yet. When an item is out of stock, click "Notify Me When Back in Stock" to receive an instant alert.', 'wsp-elementor-product' ); ?></p>
				</div>
			<?php else : ?>
				<div class="wsp-acc-pda-grid">
					<?php foreach ( $data['restock'] as $rrow ) : ?>
						<?php
						$pid  = Polylang_Compat::translate_post_id( (int) $rrow['product_id'] );
						$vid  = (int) ( $rrow['variation_id'] ?? 0 );
						$prod = wc_get_product( $pid );
						if ( ! ( $prod instanceof \WC_Product ) ) {
							continue;
						}
						$target_obj = ( $vid > 0 ) ? ( wc_get_product( $vid ) ?: $prod ) : $prod;
						$img_id     = $target_obj->get_image_id() ?: $prod->get_image_id();
						$in_stk     = $target_obj->is_in_stock();
						?>
						<article class="wsp-acc-pda-card" data-signal-card="<?php echo esc_attr( (string) $rrow['id'] ); ?>">
							<a href="<?php echo esc_url( $target_obj->get_permalink() ); ?>" class="wsp-acc-pda-thumb">
								<?php echo $img_id ? wp_get_attachment_image( $img_id, 'medium', false, array( 'loading' => 'lazy' ) ) : wc_placeholder_img( 'medium' ); ?>
							</a>
							<div class="wsp-acc-pda-info">
								<a href="<?php echo esc_url( $target_obj->get_permalink() ); ?>" class="wsp-acc-pda-title"><?php echo esc_html( $target_obj->get_name() ); ?></a>
								<div class="wsp-acc-pda-prices">
									<span><?php echo $in_stk ? esc_html__( 'Back in Stock', 'wsp-elementor-product' ) : esc_html__( 'Waiting for Restock', 'wsp-elementor-product' ); ?></span>
									<strong><?php echo wp_kses_post( $target_obj->get_price_html() ); ?></strong>
								</div>
								<div class="wsp-acc-pda-actions">
									<a href="<?php echo esc_url( $target_obj->get_permalink() ); ?>" class="wsp-acc-btn-sm is-primary"><?php esc_html_e( 'View Product', 'wsp-elementor-product' ); ?></a>
									<button type="button" class="wsp-acc-btn-sm is-ghost wsp-acc-pda-remove" data-signal-id="<?php echo esc_attr( (string) $rrow['id'] ); ?>"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></button>
								</div>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<h3 class="wsp-acc-subhead" style="margin-top:26px;"><?php esc_html_e( 'Saved Wishlist Items', 'wsp-elementor-product' ); ?> (<?php echo esc_html( (string) count( $data['wishlist'] ) ); ?>)</h3>
			<?php if ( empty( $data['wishlist'] ) ) : ?>
				<div class="wsp-acc-empty-box">
					<p><?php esc_html_e( 'No wishlist items recorded yet. Tap the heart icon on any product card to save it here.', 'wsp-elementor-product' ); ?></p>
				</div>
			<?php else : ?>
				<div class="wsp-acc-pda-grid">
					<?php foreach ( $data['wishlist'] as $wrow ) : ?>
						<?php
						$pid  = Polylang_Compat::translate_post_id( (int) $wrow['product_id'] );
						$prod = wc_get_product( $pid );
						if ( ! ( $prod instanceof \WC_Product ) ) {
							continue;
						}
						$img_id = $prod->get_image_id();
						?>
						<article class="wsp-acc-pda-card" data-signal-card="<?php echo esc_attr( (string) $wrow['id'] ); ?>">
							<a href="<?php echo esc_url( $prod->get_permalink() ); ?>" class="wsp-acc-pda-thumb">
								<?php echo $img_id ? wp_get_attachment_image( $img_id, 'medium', false, array( 'loading' => 'lazy' ) ) : wc_placeholder_img( 'medium' ); ?>
							</a>
							<div class="wsp-acc-pda-info">
								<a href="<?php echo esc_url( $prod->get_permalink() ); ?>" class="wsp-acc-pda-title"><?php echo esc_html( $prod->get_name() ); ?></a>
								<div class="wsp-acc-pda-prices">
									<strong><?php echo wp_kses_post( $prod->get_price_html() ); ?></strong>
								</div>
								<div class="wsp-acc-pda-actions">
									<a href="<?php echo esc_url( $prod->get_permalink() ); ?>" class="wsp-acc-btn-sm is-primary"><?php esc_html_e( 'View Product', 'wsp-elementor-product' ); ?></a>
									<button type="button" class="wsp-acc-btn-sm is-ghost wsp-acc-pda-remove" data-signal-id="<?php echo esc_attr( (string) $wrow['id'] ); ?>"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></button>
								</div>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Cached admin aggregate statistics: top wishlisted, behavior-tracked, and price-watched products.
	 *
	 * @param bool $force_fresh Bypass transient cache when viewing admin analytics.
	 * @return array<string, mixed>
	 */
	public static function get_admin_analytics_summary( bool $force_fresh = false ): array {
		if ( ! $force_fresh ) {
			$cached = get_transient( 'wsp_pda_top_stats_v1' );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}
		self::maybe_install_schema();
		self::sync_external_wishlists( 0 );
		global $wpdb;
		$table = self::table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$kpi = $wpdb->get_row(
			"SELECT
				SUM(CASE WHEN signal_type = 'price_alert' AND status != 'removed' THEN 1 ELSE 0 END) AS active_alerts,
				SUM(CASE WHEN signal_type = 'restock' AND status != 'removed' THEN 1 ELSE 0 END) AS active_restock,
				SUM(CASE WHEN signal_type IN ('price_alert','restock') THEN notify_count ELSE 0 END) AS total_sent,
				SUM(CASE WHEN signal_type = 'wishlist' AND status = 'active' THEN 1 ELSE 0 END) AS active_wishlists,
				SUM(CASE WHEN signal_type = 'behavior' AND status = 'active' THEN 1 ELSE 0 END) AS behavior_signals,
				COUNT(DISTINCT CASE WHEN status != 'removed' THEN product_id END) AS watched_products
			FROM {$table}",
			ARRAY_A
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$top_products = $wpdb->get_results(
			"SELECT
				product_id,
				SUM(CASE WHEN signal_type = 'price_alert' AND status != 'removed' THEN 1 ELSE 0 END) AS alert_count,
				SUM(CASE WHEN signal_type = 'restock' AND status != 'removed' THEN 1 ELSE 0 END) AS restock_count,
				SUM(CASE WHEN signal_type = 'wishlist' AND status = 'active' THEN 1 ELSE 0 END) AS wish_count,
				SUM(CASE WHEN signal_type = 'behavior' AND status = 'active' THEN notify_count ELSE 0 END) AS behavior_score,
				AVG(CASE WHEN signal_type = 'price_alert' AND status = 'active' AND target_price > 0 THEN target_price ELSE NULL END) AS avg_target_price,
				MAX(updated_at) AS last_signal_at
			FROM {$table}
			WHERE status != 'removed'
			GROUP BY product_id
			ORDER BY (alert_count * 3 + restock_count * 3 + wish_count * 2 + behavior_score) DESC, last_signal_at DESC
			LIMIT 40",
			ARRAY_A
		);

		$summary = array(
			'active_alerts'    => (int) ( $kpi['active_alerts'] ?? 0 ),
			'active_restock'   => (int) ( $kpi['active_restock'] ?? 0 ),
			'total_sent'       => (int) ( $kpi['total_sent'] ?? 0 ),
			'active_wishlists' => (int) ( $kpi['active_wishlists'] ?? 0 ),
			'behavior_signals' => (int) ( $kpi['behavior_signals'] ?? 0 ),
			'watched_products' => (int) ( $kpi['watched_products'] ?? 0 ),
			'top_products'     => is_array( $top_products ) ? $top_products : array(),
		);
		set_transient( 'wsp_pda_top_stats_v1', $summary, 60 );
		return $summary;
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
			__( 'Price Drop Alerts & Wishlist Insights', 'wsp-elementor-product' ),
			__( 'Price Alerts & Wishlist', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Handle admin settings save.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );

		$cfg = self::get_config();
		$cfg['enabled']                  = isset( $_POST['enabled'] ) ? 'yes' : 'no';
		$cfg['show_on_product_page']     = isset( $_POST['show_on_product_page'] ) ? 'yes' : 'no';
		$cfg['allow_guest_email']        = isset( $_POST['allow_guest_email'] ) ? 'yes' : 'no';
		$cfg['allow_target_price']       = isset( $_POST['allow_target_price'] ) ? 'yes' : 'no';
		$cfg['only_instock']             = isset( $_POST['only_instock'] ) ? 'yes' : 'no';
		$cfg['hourly_cron_audit']        = isset( $_POST['hourly_cron_audit'] ) ? 'yes' : 'no';
		$cfg['track_wishlist_analytics'] = isset( $_POST['track_wishlist_analytics'] ) ? 'yes' : 'no';
		$cfg['enable_restock_waitlist']  = isset( $_POST['enable_restock_waitlist'] ) ? 'yes' : 'no';
		$pos                             = sanitize_key( wp_unslash( (string) ( $_POST['button_position'] ?? 'below_price' ) ) );
		$cfg['button_position']          = in_array( $pos, array( 'below_price', 'below_atc', 'secondary_actions' ), true ) ? $pos : 'below_price';
		$cfg['min_drop_percent']         = max( 0.1, min( 95.0, (float) ( $_POST['min_drop_percent'] ?? 1.0 ) ) );
		$cfg['batch_size']               = max( 5, min( 100, absint( $_POST['batch_size'] ?? 25 ) ) );

		self::save_config( $cfg );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings&pda_saved=1' ) );
		exit;
	}

	/**
	 * Handle row actions (manual price-check trigger or delete alert).
	 */
	public static function handle_admin_row_action(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ACTION );

		$act    = sanitize_key( wp_unslash( (string) ( $_REQUEST['pda_act'] ?? '' ) ) );
		$sig_id = absint( $_REQUEST['signal_id'] ?? 0 );
		$pid    = absint( $_REQUEST['product_id'] ?? 0 );

		global $wpdb;
		$table = self::table_name();

		if ( 'remove' === $act && $sig_id > 0 ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( $table, array( 'status' => 'removed', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $sig_id ), array( '%s', '%s' ), array( '%d' ) );
			delete_transient( 'wsp_pda_top_stats_v1' );
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
				Admin_Hub::invalidate_action_counts_cache();
			}
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&pda_msg=removed' ) );
			exit;
		}
		if ( 'check_product' === $act && $pid > 0 ) {
			$sent = self::dispatch_price_drop_for_product( $pid );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=products&pda_checked=' . $sent ) );
			exit;
		}
		if ( 'check_restock' === $act ) {
			$restock_pids = $wpdb->get_col( "SELECT DISTINCT product_id FROM {$table} WHERE signal_type = 'restock' AND status = 'active' LIMIT 80" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$sent         = 0;
			foreach ( (array) $restock_pids as $rpid ) {
				$sent += self::dispatch_restock_for_product( (int) $rpid );
			}
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=waitlist&pda_checked=' . $sent ) );
			exit;
		}
		if ( 'run_audit' === $act ) {
			self::run_hourly_price_audit();
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&pda_msg=audited' ) );
			exit;
		}
		if ( 'repair_db' === $act ) {
			self::maybe_install_schema( true );
			delete_transient( 'wsp_ext_wl_all' );
			delete_transient( 'wsp_pda_top_stats_v1' );
			self::sync_external_wishlists( 0 );
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&pda_msg=repaired' ) );
			exit;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG ) );
		exit;
	}

	/**
	 * Export active Price Drop Alert requests to UTF-8 CSV.
	 */
	public static function handle_export_csv(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_EXPORT );

		self::maybe_install_schema();
		global $wpdb;
		$table = self::table_name();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results( "SELECT * FROM {$table} WHERE signal_type = 'price_alert' AND status != 'removed' ORDER BY updated_at DESC LIMIT 1000", ARRAY_A );

		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="price-drop-alerts-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$out = fopen( 'php://output', 'w' );
		if ( $out ) {
			fwrite( $out, "\xEF\xBB\xBF" );
			fputcsv( $out, array( 'ID', 'Product ID', 'Variation ID', 'Product Name', 'Customer Email', 'User ID', 'Lang', 'Registered Price', 'Target Price', 'Last Notified Price', 'Status', 'Notify Count', 'Created At' ) );
			foreach ( (array) $rows as $r ) {
				$p = wc_get_product( (int) $r['product_id'] );
				fputcsv(
					$out,
					array(
						$r['id'],
						$r['product_id'],
						$r['variation_id'],
						wsp_csv_safe( $p ? $p->get_name() : '#' . $r['product_id'] ),
						wsp_csv_safe( $r['contact_email'] ),
						$r['user_id'],
						wsp_csv_safe( $r['lang'] ),
						$r['registered_price'],
						$r['target_price'],
						$r['last_notified_price'],
						$r['status'],
						$r['notify_count'],
						$r['created_at'],
					)
				);
			}
			fclose( $out );
		}
		exit;
	}

	/**
	 * Render Admin Hub page: Watchers List, Wishlists & User Behavior, Top Products Analytics, and Settings.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}

		self::maybe_install_schema();
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'watchers'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$filter  = isset( $_GET['filter'] ) ? sanitize_key( wp_unslash( (string) $_GET['filter'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search  = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cfg     = self::get_config();
		$summary = self::get_admin_analytics_summary( true );

		global $wpdb;
		$table        = self::table_name();
		$table_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$last_sql_err = (string) get_option( self::DB_ERR_OPT, '' );

		$where = "signal_type = 'price_alert' AND status != 'removed'";
		$args  = array();
		if ( '' !== $search ) {
			$like   = '%' . $wpdb->esc_like( $search ) . '%';
			$where .= ' AND (contact_email LIKE %s OR CAST(product_id AS CHAR) = %s)';
			$args[] = $like;
			$args[] = $search;
		}
		$sql = "SELECT * FROM {$table} WHERE {$where} ORDER BY updated_at DESC LIMIT 140";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$watchers = $table_exists ? ( empty( $args ) ? $wpdb->get_results( $sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $sql, $args ), ARRAY_A ) ) : array();

		$dropped_pending = $table_exists ? self::get_pending_dropped_alerts( 150 ) : array();
		$dropped_ids     = array();
		foreach ( $dropped_pending as $dp ) {
			$dropped_ids[ (int) $dp['id'] ] = true;
		}
		$dropped_count = count( $dropped_pending );
		if ( 'dropped' === $filter && ! empty( $watchers ) ) {
			$watchers = array_values(
				array_filter(
					$watchers,
					static function ( $w ) use ( $dropped_ids ) {
						$prod = wc_get_product( (int) ( $w['product_id'] ?? 0 ) );
						$cur  = $prod ? self::get_canonical_product_price( $prod, (int) ( $w['variation_id'] ?? 0 ) ) : 0.0;
						$reg  = (float) ( $w['registered_price'] ?? 0 );
						return ! empty( $dropped_ids[ (int) $w['id'] ] ) || ( $cur > 0 && $reg > 0 && $cur < $reg );
					}
				)
			);
		}
		$ajax_nonce = wp_create_nonce( self::NONCE_ACTION );

		// Fetch recent wishlist & customer behavior records for the Behavior tab.
		$beh_where = "signal_type IN ('wishlist','behavior') AND status = 'active'";
		$beh_args  = array();
		if ( '' !== $search && 'behavior' === $tab ) {
			$like       = '%' . $wpdb->esc_like( $search ) . '%';
			$beh_where .= ' AND (contact_email LIKE %s OR CAST(product_id AS CHAR) = %s)';
			$beh_args[] = $like;
			$beh_args[] = $search;
		}
		$beh_sql = "SELECT * FROM {$table} WHERE {$beh_where} ORDER BY updated_at DESC LIMIT 120";
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
		$behavior_rows = $table_exists ? ( empty( $beh_args ) ? $wpdb->get_results( $beh_sql, ARRAY_A ) : $wpdb->get_results( $wpdb->prepare( $beh_sql, $beh_args ), ARRAY_A ) ) : array();

		$audit_url  = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&pda_act=run_audit' ), self::NONCE_ACTION );
		$repair_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&pda_act=repair_db' ), self::NONCE_ACTION );
		$export_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_EXPORT ), self::NONCE_EXPORT );
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<?php if ( ! $table_exists || '' !== $last_sql_err ) : ?>
				<div class="wsp-hub-notice is-warn">
					<strong><?php esc_html_e( 'Signals Database Notice:', 'wsp-elementor-product' ); ?></strong>
					<?php echo esc_html( '' !== $last_sql_err ? $last_sql_err : __( 'Database table missing or needs repair.', 'wsp-elementor-product' ) ); ?>
					<a href="<?php echo esc_url( $repair_url ); ?>" class="button button-small" style="margin-inline-start:10px;"><?php esc_html_e( 'Verify & Repair SQL Table', 'wsp-elementor-product' ); ?></a>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['pda_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Price Drop & Wishlist settings saved.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['pda_msg'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Price alert & database sync action completed.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['pda_checked'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php
					printf(
						/* translators: %d: emails dispatched */
						esc_html__( 'Product price check finished. %d notification email(s) sent.', 'wsp-elementor-product' ),
						absint( $_GET['pda_checked'] ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					);
					?>
				</div>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Active Price Alert Watchers', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( (int) $summary['active_alerts'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Customers waiting for a drop', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Wishlisted Products (Active)', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( (int) $summary['active_wishlists'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Tracked across WooCommerce & themes', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'User Behavior Interactions', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( (int) $summary['behavior_signals'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Views, cart adds & wishlist saves', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Price Drop Emails Sent', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( (int) $summary['total_sent'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Zero-duplicate verified alerts', 'wsp-elementor-product' ); ?></span>
				</div>
			</div>

			<div class="wsp-lp-subtabs">
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=watchers' ) ); ?>" class="wsp-lp-subtab <?php echo 'watchers' === $tab && 'dropped' !== $filter ? 'is-active' : ''; ?>">
					<?php esc_html_e( 'Customer Watchers', 'wsp-elementor-product' ); ?>
					<span class="wsp-lp-subtab-badge"><?php echo esc_html( (string) $summary['active_alerts'] ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=watchers&filter=dropped' ) ); ?>" class="wsp-lp-subtab <?php echo 'watchers' === $tab && 'dropped' === $filter ? 'is-active' : ''; ?>">
					<?php esc_html_e( 'Price Dropped — Ready to Send', 'wsp-elementor-product' ); ?>
					<span class="wsp-lp-subtab-badge <?php echo $dropped_count > 0 ? 'wsp-menu-badge-red' : ''; ?>"><?php echo esc_html( (string) $dropped_count ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=waitlist' ) ); ?>" class="wsp-lp-subtab <?php echo 'waitlist' === $tab ? 'is-active' : ''; ?>">
					<?php esc_html_e( 'Restock Waitlist', 'wsp-elementor-product' ); ?>
					<span class="wsp-lp-subtab-badge"><?php echo esc_html( (string) ( $summary['active_restock'] ?? 0 ) ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=behavior' ) ); ?>" class="wsp-lp-subtab <?php echo 'behavior' === $tab ? 'is-active' : ''; ?>">
					<?php esc_html_e( 'Wishlists & User Behavior', 'wsp-elementor-product' ); ?>
					<span class="wsp-lp-subtab-badge"><?php echo esc_html( (string) ( $summary['active_wishlists'] + $summary['behavior_signals'] ) ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=products' ) ); ?>" class="wsp-lp-subtab <?php echo 'products' === $tab ? 'is-active' : ''; ?>">
					<?php esc_html_e( 'Top Wishlisted & Watched Products', 'wsp-elementor-product' ); ?>
					<span class="wsp-lp-subtab-badge"><?php echo esc_html( (string) count( $summary['top_products'] ) ); ?></span>
				</a>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=settings' ) ); ?>" class="wsp-lp-subtab <?php echo 'settings' === $tab ? 'is-active' : ''; ?>">
					<?php esc_html_e( 'Engine Settings', 'wsp-elementor-product' ); ?>
				</a>
			</div>

			<?php if ( 'watchers' === $tab ) : ?>
				<section class="wsp-hub-card" data-wsp-pda-watchers data-nonce="<?php echo esc_attr( $ajax_nonce ); ?>">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Who Requested a Price Drop Alert & For Which Product', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Send ready-made localized price-drop emails in one click or open Edit & Send to customize text and attach a coupon before delivering.', 'wsp-elementor-product' ); ?></p>
						</div>
						<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
							<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" style="display:flex;gap:6px;">
								<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
								<input type="hidden" name="tab" value="watchers" />
								<?php if ( 'dropped' === $filter ) : ?>
									<input type="hidden" name="filter" value="dropped" />
								<?php endif; ?>
								<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Email or Product ID...', 'wsp-elementor-product' ); ?>" />
								<button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'wsp-elementor-product' ); ?></button>
							</form>
							<?php if ( $dropped_count > 0 ) : ?>
								<button type="button" class="button button-primary" id="wsp-pda-send-all-btn" onclick="wspPdaSendAllDropped(this);">
									<?php echo esc_html( sprintf( __( 'Send Ready Emails to All Dropped (%d)', 'wsp-elementor-product' ), $dropped_count ) ); ?>
								</button>
							<?php endif; ?>
							<a href="<?php echo esc_url( $repair_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Sync / Verify DB', 'wsp-elementor-product' ); ?></a>
							<a href="<?php echo esc_url( $audit_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Run Price Check Now', 'wsp-elementor-product' ); ?></a>
							<a href="<?php echo esc_url( $export_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Export CSV', 'wsp-elementor-product' ); ?></a>
						</div>
					</div>
					<div id="wsp-pda-action-toast" style="display:none;margin-bottom:12px;" class="wsp-hub-notice is-success"></div>
					<?php
					$seen_max_id    = self::get_seen_max_signal_id();
					$unseen_req_cnt = self::get_unseen_alert_requests_count();
					if ( $unseen_req_cnt > 0 ) :
						?>
						<div id="wsp-pda-unseen-banner" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:10px 14px;margin-bottom:14px;background:#fef2f2;border:1px solid #fecaca;border-inline-start:4px solid #dc2626;border-radius:10px;">
							<div>
								<strong style="color:#991b1b;">
									<?php
									printf(
										/* translators: %d: number of newly submitted alert requests */
										esc_html__( 'You have %d new Price Drop Alert request(s) submitted by customers.', 'wsp-elementor-product' ),
										(int) $unseen_req_cnt
									);
									?>
								</strong>
							</div>
							<button type="button" class="button button-secondary" onclick="wspPdaMarkRequestsSeen(this);">
								<?php esc_html_e( 'Mark Requests Reviewed', 'wsp-elementor-product' ); ?>
							</button>
						</div>
					<?php endif; ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Customer / Email', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Saved Price', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Current Price', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Target Price', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Status / Sent', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Actions (Ready & Custom Email)', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $watchers ) ) : ?>
								<tr><td colspan="7"><?php esc_html_e( 'No price drop requests match this view.', 'wsp-elementor-product' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $watchers as $w ) : ?>
									<?php
									$sig_id     = (int) $w['id'];
									$prod       = wc_get_product( (int) $w['product_id'] );
									$cur        = $prod ? self::get_canonical_product_price( $prod, (int) ( $w['variation_id'] ?? 0 ) ) : 0.0;
									$reg        = (float) $w['registered_price'];
									$is_dropped = ( $cur > 0 && $reg > 0 && $cur < $reg );
									$drop_pct   = $is_dropped ? round( ( ( $reg - $cur ) / $reg ) * 100, 0 ) : 0;
									$is_ready   = ! empty( $dropped_ids[ $sig_id ] );
									$uobj       = ! empty( $w['user_id'] ) ? get_userdata( (int) $w['user_id'] ) : null;
									$rm         = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&pda_act=remove&signal_id=' . $sig_id ), self::NONCE_ACTION );
									?>
									<tr data-pda-row="<?php echo absint( $sig_id ); ?>" style="<?php echo $is_ready ? 'background:#f0fdf4;' : ''; ?>">
										<td>
											<strong><?php echo esc_html( $uobj ? $uobj->display_name : __( 'Guest Visitor', 'wsp-elementor-product' ) ); ?></strong>
											<?php if ( $sig_id > $seen_max_id && 'active' === (string) ( $w['status'] ?? '' ) ) : ?>
												<span class="wsp-menu-badge-red" style="margin:0;"><?php esc_html_e( 'New', 'wsp-elementor-product' ); ?></span>
											<?php endif; ?>
											<br>
											<code><?php echo esc_html( (string) $w['contact_email'] ); ?></code>
											<small>(<?php echo esc_html( strtoupper( (string) $w['lang'] ) ); ?>)</small>
										</td>
										<td>
											<?php if ( $prod ) : ?>
												<a href="<?php echo esc_url( get_edit_post_link( $prod->get_id() ) ?: $prod->get_permalink() ); ?>"><?php echo esc_html( $prod->get_name() ); ?></a>
											<?php else : ?>
												#<?php echo esc_html( (string) $w['product_id'] ); ?>
											<?php endif; ?>
										</td>
										<td><?php echo wp_kses_post( wc_price( $reg ) ); ?></td>
										<td>
											<strong style="color:<?php echo $is_dropped ? '#15803d' : '#0f172a'; ?>;"><?php echo wp_kses_post( wc_price( $cur ) ); ?></strong>
											<?php if ( $is_dropped && $drop_pct >= 1 ) : ?>
												<span class="wsp-notif-badge is-ok">-<?php echo esc_html( (string) $drop_pct ); ?>%</span>
											<?php endif; ?>
										</td>
										<td><?php echo (float) $w['target_price'] > 0 ? wp_kses_post( wc_price( (float) $w['target_price'] ) ) : esc_html__( 'Any drop', 'wsp-elementor-product' ); ?></td>
										<td>
											<?php if ( $is_ready ) : ?>
												<span class="wsp-menu-badge-red" style="margin:0;"><?php esc_html_e( 'Price Dropped · Ready', 'wsp-elementor-product' ); ?></span>
											<?php else : ?>
												<span class="wsp-dep-badge <?php echo 'active' === $w['status'] ? 'is-ok' : 'is-warn'; ?>"><?php echo esc_html( ucfirst( (string) $w['status'] ) ); ?></span>
											<?php endif; ?>
											<small>(<?php echo esc_html( (string) (int) $w['notify_count'] ); ?>×)</small>
										</td>
										<td>
											<div style="display:flex;gap:5px;flex-wrap:wrap;align-items:center;">
												<?php if ( $prod && is_email( (string) $w['contact_email'] ) ) : ?>
													<button type="button" class="button button-small <?php echo $is_ready ? 'button-primary' : 'button-secondary'; ?>" onclick="wspPdaSendReady(<?php echo absint( $sig_id ); ?>, this);">
														<?php esc_html_e( 'Send Ready Email', 'wsp-elementor-product' ); ?>
													</button>
													<button type="button" class="button button-small button-secondary" onclick="wspPdaOpenModal(<?php echo absint( $sig_id ); ?>, this);">
														<?php esc_html_e( 'Edit & Send', 'wsp-elementor-product' ); ?>
													</button>
												<?php endif; ?>
												<a href="<?php echo esc_url( $rm ); ?>" class="button button-small"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></a>
											</div>
										</td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</section>
			<?php elseif ( 'waitlist' === $tab ) : ?>
				<?php
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$restock_rows = $table_exists ? $wpdb->get_results( "SELECT * FROM {$table} WHERE signal_type = 'restock' AND status != 'removed' ORDER BY updated_at DESC LIMIT 120", ARRAY_A ) : array();
				$restock_run_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&pda_act=check_restock' ), self::NONCE_ACTION );
				?>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Back-in-Stock Waitlist Subscribers', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Customers waiting for out-of-stock products or variations to return. Notifications fire automatically via Action Scheduler when stock is restored.', 'wsp-elementor-product' ); ?></p>
						</div>
						<a href="<?php echo esc_url( $restock_run_url ); ?>" class="button button-primary"><?php esc_html_e( 'Dispatch Restock Alerts Now', 'wsp-elementor-product' ); ?></a>
					</div>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Customer / Email', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Product / Variation', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Current Stock', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Status / Sent', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Actions', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $restock_rows ) ) : ?>
								<tr><td colspan="5"><?php esc_html_e( 'No active Back-in-Stock Waitlist subscribers yet.', 'wsp-elementor-product' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $restock_rows as $rw ) : ?>
									<?php
									$r_id    = (int) $rw['id'];
									$r_pid   = (int) $rw['product_id'];
									$r_vid   = (int) ( $rw['variation_id'] ?? 0 );
									$r_prod  = wc_get_product( $r_vid > 0 ? $r_vid : $r_pid );
									$in_stk  = $r_prod instanceof \WC_Product ? $r_prod->is_in_stock() : false;
									$rm_url  = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&pda_act=remove&signal_id=' . $r_id ), self::NONCE_ACTION );
									?>
									<tr>
										<td><code><?php echo esc_html( (string) $rw['contact_email'] ); ?></code> <small>(<?php echo esc_html( strtoupper( (string) $rw['lang'] ) ); ?>)</small></td>
										<td>
											<?php if ( $r_prod instanceof \WC_Product ) : ?>
												<a href="<?php echo esc_url( get_edit_post_link( $r_pid ) ?: $r_prod->get_permalink() ); ?>"><?php echo esc_html( $r_prod->get_name() ); ?></a>
											<?php else : ?>
												#<?php echo esc_html( (string) $r_pid ); ?>
											<?php endif; ?>
										</td>
										<td><span class="wsp-notif-badge <?php echo $in_stk ? 'is-ok' : ''; ?>"><?php echo $in_stk ? esc_html__( 'In Stock', 'wsp-elementor-product' ) : esc_html__( 'Out of Stock', 'wsp-elementor-product' ); ?></span></td>
										<td><?php echo esc_html( strtoupper( (string) $rw['status'] ) ); ?> (<?php echo esc_html( (string) (int) $rw['notify_count'] ); ?>)</td>
										<td><a href="<?php echo esc_url( $rm_url ); ?>" class="button button-small"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></a></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</section>
			<?php elseif ( 'behavior' === $tab ) : ?>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Customer Wishlists & Tracked Storefront Behavior', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Live feed of products added to wishlists (WooCommerce, WoodMart, YITH, TI, WPC, Veltron Smart Filter) and customer behavioral affinity signals (views & add-to-cart).', 'wsp-elementor-product' ); ?></p>
						</div>
						<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
							<a href="<?php echo esc_url( $repair_url ); ?>" class="button button-secondary"><?php esc_html_e( 'Sync External Wishlists Now', 'wsp-elementor-product' ); ?></a>
						</div>
					</div>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Signal Type', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Customer / Visitor', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Product & Categories', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Engagement Weight', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Last Activity', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $behavior_rows ) ) : ?>
								<tr><td colspan="5"><?php esc_html_e( 'No wishlist saves or customer behavior recorded yet.', 'wsp-elementor-product' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $behavior_rows as $br ) : ?>
									<?php
									$prod   = wc_get_product( (int) $br['product_id'] );
									$uobj   = ! empty( $br['user_id'] ) ? get_userdata( (int) $br['user_id'] ) : null;
									$is_wl  = 'wishlist' === (string) $br['signal_type'];
									$cats   = $prod ? wp_get_post_terms( $prod->get_id(), 'product_cat', array( 'fields' => 'names' ) ) : array();
									$c_list = is_array( $cats ) ? implode( ', ', array_slice( $cats, 0, 3 ) ) : '';
									?>
									<tr>
										<td>
											<span class="wsp-dep-badge <?php echo $is_wl ? 'is-ok' : 'is-warn'; ?>">
												<?php echo $is_wl ? esc_html__( 'Wishlist', 'wsp-elementor-product' ) : esc_html__( 'Behavior', 'wsp-elementor-product' ); ?>
											</span>
										</td>
										<td>
											<strong><?php echo esc_html( $uobj ? $uobj->display_name : __( 'Guest Visitor', 'wsp-elementor-product' ) ); ?></strong><br>
											<code><?php echo esc_html( (string) ( $br['contact_email'] ?: substr( (string) $br['email_hash'], 0, 12 ) ) ); ?></code>
										</td>
										<td>
											<?php if ( $prod ) : ?>
												<a href="<?php echo esc_url( get_edit_post_link( $prod->get_id() ) ?: $prod->get_permalink() ); ?>"><strong><?php echo esc_html( $prod->get_name() ); ?></strong></a>
											<?php else : ?>
												#<?php echo esc_html( (string) $br['product_id'] ); ?>
											<?php endif; ?>
											<?php if ( '' !== $c_list ) : ?>
												<br><small style="color:#64748b;"><?php echo esc_html( $c_list ); ?></small>
											<?php endif; ?>
										</td>
										<td><strong><?php echo esc_html( (string) max( 1, (int) $br['notify_count'] ) ); ?>×</strong></td>
										<td><?php echo esc_html( (string) $br['updated_at'] ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</section>
			<?php elseif ( 'products' === $tab ) : ?>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Most Wishlisted & Price-Watched Products', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'See exactly which products customers love most in Wishlists and where price-drop demand is concentrated.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Price Alert Requests', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Wishlist Saves', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Behavior Score', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Current Price', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Avg Target Price', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Action', 'wsp-elementor-product' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php if ( empty( $summary['top_products'] ) ) : ?>
								<tr><td colspan="7"><?php esc_html_e( 'No product demand signals recorded yet.', 'wsp-elementor-product' ); ?></td></tr>
							<?php else : ?>
								<?php foreach ( $summary['top_products'] as $tp ) : ?>
									<?php
									$prod = wc_get_product( (int) $tp['product_id'] );
									if ( ! ( $prod instanceof \WC_Product ) ) {
										continue;
									}
									$chk_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&pda_act=check_product&product_id=' . absint( $prod->get_id() ) ), self::NONCE_ACTION );
									?>
									<tr>
										<td><strong><a href="<?php echo esc_url( get_edit_post_link( $prod->get_id() ) ?: $prod->get_permalink() ); ?>"><?php echo esc_html( $prod->get_name() ); ?></a></strong></td>
										<td><strong><?php echo esc_html( (string) (int) $tp['alert_count'] ); ?></strong></td>
										<td><strong><?php echo esc_html( (string) (int) $tp['wish_count'] ); ?></strong></td>
										<td><strong><?php echo esc_html( (string) (int) ( $tp['behavior_score'] ?? 0 ) ); ?></strong></td>
										<td><?php echo wp_kses_post( wc_price( self::get_canonical_product_price( $prod ) ) ); ?></td>
										<td><?php echo ! empty( $tp['avg_target_price'] ) ? wp_kses_post( wc_price( (float) $tp['avg_target_price'] ) ) : '—'; ?></td>
										<td><a href="<?php echo esc_url( $chk_url ); ?>" class="button button-small"><?php esc_html_e( 'Check & Notify Now', 'wsp-elementor-product' ); ?></a></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>
						</tbody>
					</table>
				</section>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADMIN ); ?>" />
					<?php wp_nonce_field( self::NONCE_ADMIN ); ?>
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Price Drop & Wishlist Tracking Engine Settings', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Configure accuracy thresholds, batched cron verification, and product page button behavior.', 'wsp-elementor-product' ); ?></p>
						</div>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'wsp-elementor-product' ); ?></button>
					</div>
					<div class="wsp-hub-form-grid">
						<label class="wsp-hub-check"><input type="checkbox" name="enabled" value="1" <?php checked( 'yes', $cfg['enabled'] ); ?> /> <span><?php esc_html_e( 'Enable Price Drop Alerts Engine', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-check"><input type="checkbox" name="show_on_product_page" value="1" <?php checked( 'yes', $cfg['show_on_product_page'] ); ?> /> <span><?php esc_html_e( 'Display Price Alert Trigger on Single Product Pages', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-check"><input type="checkbox" name="allow_guest_email" value="1" <?php checked( 'yes', $cfg['allow_guest_email'] ); ?> /> <span><?php esc_html_e( 'Allow Guest Visitors to Enter Email for Price Drops', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-check"><input type="checkbox" name="allow_target_price" value="1" <?php checked( 'yes', $cfg['allow_target_price'] ); ?> /> <span><?php esc_html_e( 'Allow Customers to Specify Optional Target Price', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-check"><input type="checkbox" name="only_instock" value="1" <?php checked( 'yes', $cfg['only_instock'] ); ?> /> <span><?php esc_html_e( 'Notify Only When Product Is In Stock', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-check"><input type="checkbox" name="hourly_cron_audit" value="1" <?php checked( 'yes', $cfg['hourly_cron_audit'] ); ?> /> <span><?php esc_html_e( 'Enable Lightweight Hourly Scheduled-Sale Audit', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-check"><input type="checkbox" name="track_wishlist_analytics" value="1" <?php checked( 'yes', $cfg['track_wishlist_analytics'] ); ?> /> <span><?php esc_html_e( 'Record Customer Wishlist Saves in Demand Analytics', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-check"><input type="checkbox" name="enable_restock_waitlist" value="1" <?php checked( 'yes', $cfg['enable_restock_waitlist'] ?? 'yes' ); ?> /> <span><?php esc_html_e( 'Enable Back-in-Stock Waitlist on Out-of-Stock Products & Variations', 'wsp-elementor-product' ); ?></span></label>
						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Minimum Price Drop Threshold (%)', 'wsp-elementor-product' ); ?></span>
							<input type="number" step="0.1" min="0.1" max="95" name="min_drop_percent" value="<?php echo esc_attr( (string) $cfg['min_drop_percent'] ); ?>" />
						</label>
						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Emails Per Background Batch', 'wsp-elementor-product' ); ?></span>
							<input type="number" min="5" max="100" name="batch_size" value="<?php echo esc_attr( (string) $cfg['batch_size'] ); ?>" />
						</label>
						<label class="wsp-hub-field">
							<span><?php esc_html_e( 'Product Page Placement', 'wsp-elementor-product' ); ?></span>
							<select name="button_position">
								<option value="below_price" <?php selected( 'below_price', $cfg['button_position'] ); ?>><?php esc_html_e( 'Compact Link Next to Actions / Price', 'wsp-elementor-product' ); ?></option>
								<option value="below_atc" <?php selected( 'below_atc', $cfg['button_position'] ); ?>><?php esc_html_e( 'Below Add-to-Cart Button', 'wsp-elementor-product' ); ?></option>
								<option value="secondary_actions" <?php selected( 'secondary_actions', $cfg['button_position'] ); ?>><?php esc_html_e( 'Inside Wishlist & Share Row', 'wsp-elementor-product' ); ?></option>
							</select>
						</label>
					</div>
				</form>
			<?php endif; ?>

			<!-- Ready / Custom Price Drop Email Modal -->
			<div id="wsp-pda-email-modal" style="display:none;position:fixed;inset:0;z-index:100050;background:rgba(15,23,42,.58);align-items:center;justify-content:center;padding:18px;">
				<div style="background:#fff;border-radius:14px;max-width:640px;width:100%;padding:22px;box-shadow:0 24px 60px rgba(0,0,0,.28);">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;">
						<h3 style="margin:0;font-size:17px;"><?php esc_html_e( 'Customize & Send Price Drop Email', 'wsp-elementor-product' ); ?></h3>
						<button type="button" class="button" onclick="document.getElementById('wsp-pda-email-modal').style.display='none';">✕</button>
					</div>
					<div id="wsp-pda-modal-meta" style="padding:10px 12px;border-radius:10px;background:#faf8f5;border:1px solid #ede5d8;margin-bottom:12px;font-size:12.5px;"></div>
					<form id="wsp-pda-modal-form" onsubmit="return wspPdaSubmitModal(this);" style="display:grid;gap:10px;">
						<input type="hidden" name="signal_id" id="wsp-pda-m-id" value="0" />
						<?php $pda_site_langs = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_frontend_languages() : array( 'en' ); ?>
						<div style="display:grid;grid-template-columns:150px 1fr;gap:10px;">
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Language', 'wsp-elementor-product' ); ?></label>
								<select name="lang" id="wsp-pda-m-lang" style="width:100%;" onchange="wspPdaReloadDraftLang();">
									<?php foreach ( $pda_site_langs as $plc ) : ?>
										<option value="<?php echo esc_attr( $plc ); ?>"><?php echo esc_html( Polylang_Compat::get_language_display( $plc ) ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Email Subject', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="subject" id="wsp-pda-m-subject" style="width:100%;" required />
							</div>
						</div>
						<div>
							<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Email Body', 'wsp-elementor-product' ); ?></label>
							<textarea name="body" id="wsp-pda-m-body" rows="6" style="width:100%;" required></textarea>
						</div>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Button CTA Label', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="cta_label" id="wsp-pda-m-cta" style="width:100%;" required />
							</div>
							<div>
								<label style="display:block;font-size:12px;font-weight:600;margin-bottom:3px;"><?php esc_html_e( 'Extra Coupon Code (Optional)', 'wsp-elementor-product' ); ?></label>
								<input type="text" name="coupon_code" id="wsp-pda-m-coupon" style="width:100%;" placeholder="DROP10" />
							</div>
						</div>
						<div id="wsp-pda-m-status" style="font-size:12.5px;font-weight:600;"></div>
						<div style="display:flex;justify-content:flex-end;gap:8px;">
							<button type="button" class="button" onclick="document.getElementById('wsp-pda-email-modal').style.display='none';"><?php esc_html_e( 'Cancel', 'wsp-elementor-product' ); ?></button>
							<button type="submit" class="button button-primary"><?php esc_html_e( 'Send Email Now', 'wsp-elementor-product' ); ?></button>
						</div>
					</form>
				</div>
			</div>
		</div>
		<script>
		(function(){
			var wrapEl  = document.querySelector('[data-wsp-pda-watchers]');
			var nonce   = wrapEl ? wrapEl.getAttribute('data-nonce') : '<?php echo esc_js( $ajax_nonce ); ?>';
			var ajaxUrl = '<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>';

			function pdaPost(action, fd) {
				fd.append('action', action);
				fd.append('nonce', nonce);
				return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', body: fd }).then(function(r){ return r.json(); });
			}

			function showToast(msg, ok) {
				var el = document.getElementById('wsp-pda-action-toast');
				if (!el) { alert(msg); return; }
				el.className = 'wsp-hub-notice ' + (ok ? 'is-success' : 'is-error');
				el.textContent = msg;
				el.style.display = 'block';
			}

			window.wspPdaSendReady = function(sigId, btn) {
				if (btn) { btn.disabled = true; btn.textContent = '<?php echo esc_js( __( 'Sending...', 'wsp-elementor-product' ) ); ?>'; }
				var fd = new FormData();
				fd.append('signal_id', sigId);
				pdaPost('<?php echo esc_js( self::AJAX_SEND_EMAIL ); ?>', fd).then(function(res){
					if (res && res.success) {
						showToast(res.data.message, true);
						setTimeout(function(){ window.location.reload(); }, 800);
					} else {
						if (btn) { btn.disabled = false; btn.textContent = '<?php echo esc_js( __( 'Send Ready Email', 'wsp-elementor-product' ) ); ?>'; }
						showToast((res && res.data && res.data.message) ? res.data.message : 'Error', false);
					}
				});
			};

			window.wspPdaMarkRequestsSeen = function(btn) {
				if (btn) btn.disabled = true;
				pdaPost('<?php echo esc_js( self::AJAX_MARK_SEEN ); ?>', new FormData()).then(function(res){
					if (res && res.success) {
						var b = document.getElementById('wsp-pda-unseen-banner');
						if (b) b.remove();
						showToast(res.data.message, true);
					} else if (btn) {
						btn.disabled = false;
					}
				});
			};

			window.wspPdaSendAllDropped = function(btn) {
				if (btn) { btn.disabled = true; btn.textContent = '<?php echo esc_js( __( 'Sending Ready Emails...', 'wsp-elementor-product' ) ); ?>'; }
				pdaPost('<?php echo esc_js( self::AJAX_SEND_ALL ); ?>', new FormData()).then(function(res){
					if (res && res.success) {
						showToast(res.data.message, true);
						setTimeout(function(){ window.location.reload(); }, 900);
					} else {
						if (btn) btn.disabled = false;
						showToast((res && res.data && res.data.message) ? res.data.message : 'Error', false);
					}
				});
			};

			function loadDraftIntoModal(sigId, lang) {
				var fd = new FormData();
				fd.append('signal_id', sigId);
				if (lang) fd.append('lang', lang);
				pdaPost('<?php echo esc_js( self::AJAX_GET_DRAFT ); ?>', fd).then(function(res){
					if (!res || !res.success || !res.data) {
						showToast((res && res.data && res.data.message) ? res.data.message : 'Error', false);
						return;
					}
					var d = res.data;
					document.getElementById('wsp-pda-m-id').value = d.signal_id;
					document.getElementById('wsp-pda-m-lang').value = d.lang || 'en';
					document.getElementById('wsp-pda-m-subject').value = d.subject || '';
					document.getElementById('wsp-pda-m-body').value = d.body || '';
					document.getElementById('wsp-pda-m-cta').value = d.cta_label || '';
					document.getElementById('wsp-pda-m-status').textContent = '';
					var metaEl = document.getElementById('wsp-pda-modal-meta');
					metaEl.innerHTML = '<strong>' + (d.email || '') + '</strong> — ' + (d.product_name || '') +
						(d.is_dropped ? (' · <span style="color:#15803d;font-weight:700;">' + d.old_fmt + ' → ' + d.new_fmt + ' (-' + d.pct_fmt + ')</span>') : (' · ' + d.new_fmt));
					document.getElementById('wsp-pda-email-modal').style.display = 'flex';
				});
			}

			window.wspPdaOpenModal = function(sigId) {
				loadDraftIntoModal(sigId, '');
			};

			window.wspPdaReloadDraftLang = function() {
				var sigId = parseInt(document.getElementById('wsp-pda-m-id').value || '0', 10);
				var lang  = document.getElementById('wsp-pda-m-lang').value || 'en';
				if (sigId > 0) loadDraftIntoModal(sigId, lang);
			};

			window.wspPdaSubmitModal = function(form) {
				var st = document.getElementById('wsp-pda-m-status');
				st.style.color = '#475569';
				st.textContent = '<?php echo esc_js( __( 'Sending...', 'wsp-elementor-product' ) ); ?>';
				pdaPost('<?php echo esc_js( self::AJAX_SEND_EMAIL ); ?>', new FormData(form)).then(function(res){
					if (res && res.success) {
						st.style.color = '#15803d';
						st.textContent = res.data.message;
						setTimeout(function(){ window.location.reload(); }, 800);
					} else {
						st.style.color = '#b91c1c';
						st.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error';
					}
				});
				return false;
			};
		})();
		</script>
		<?php
	}
}
