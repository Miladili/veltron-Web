<?php
/**
 * Multilingual Loyalty Email & SMS Notification Engine + Per-Customer Language Tracker.
 *
 * Features:
 *  - Tracks every customer's active Polylang / WooCommerce language across signup (WoodMart,
 *    Social Login, WooCommerce, WP Core, 3rd-party plugins), login, checkout, and browsing.
 *  - Dispatches luxury RTL/LTR HTML emails in the customer's exact language with live points,
 *    balance, cash value, optional voucher code, and localized Shop & Account links.
 *  - Works natively with WP Mail SMTP, FluentSMTP, Post SMTP, WooCommerce Mailer, and includes
 *    an optional built-in SMTP fallback (phpmailer_init).
 *  - Real SMS integration supporting WP SMS, Persian WooCommerce SMS (PWooSMS), Digits,
 *    Twilio, Kavenegar, IPPanel/FarazSMS, Melipayamak, Custom HTTP/JSON Webhooks, and WP hooks.
 *  - Full Admin UI inside Loyalty & Points -> "Emails & SMS" tab with per-Polylang-language
 *    customizable templates, live Test Email / Test SMS sender, and delivery log.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Loyalty_Notifications {

	const OPTION_KEY      = 'wsp_loyalty_notifications_config';
	const LOG_OPTION      = 'wsp_loyalty_notif_log';
	const META_USER_LANG  = '_wsp_user_lang';
	const META_LANG_SRC   = '_wsp_user_lang_source';
	const META_ORDER_LNG  = '_wsp_order_lang';
	const NONCE_SAVE      = 'wsp_lp_notif_save';
	const NONCE_TEST      = 'wsp_lp_notif_test';
	const NONCE_USER_LANG = 'wsp_lp_user_lang_save';

	/**
	 * Cached config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Last PHPMailer error captured during mail attempt.
	 *
	 * @var string
	 */
	private static $last_mail_error = '';

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		// Language capture hooks run BEFORE Loyalty bonus hooks (priority 10 < 25).
		add_action( 'user_register', array( __CLASS__, 'capture_user_language_on_event' ), 10, 1 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'capture_user_language_on_event' ), 10, 1 );
		add_action( 'woodmart_after_social_login', array( __CLASS__, 'capture_user_language_on_event' ), 10, 1 );
		add_action( 'nsl_register_new_user', array( __CLASS__, 'capture_user_language_on_event' ), 10, 1 );
		add_action( 'wp_login', array( __CLASS__, 'capture_user_language_on_login' ), 10, 2 );
		add_action( 'wp', array( __CLASS__, 'maybe_sync_logged_in_user_language' ), 15 );
		add_action( 'woocommerce_checkout_update_order_meta', array( __CLASS__, 'capture_order_language' ), 15, 1 );
		add_action( 'woocommerce_store_api_checkout_update_order_meta', array( __CLASS__, 'capture_order_language_object' ), 15, 1 );

		// Inject hidden active storefront language field into WP & WooCommerce auth forms (WoodMart AJAX/Modal safe).
		add_action( 'woocommerce_register_form', array( __CLASS__, 'render_hidden_lang_field' ) );
		add_action( 'woocommerce_login_form', array( __CLASS__, 'render_hidden_lang_field' ) );
		add_action( 'register_form', array( __CLASS__, 'render_hidden_lang_field' ) );
		add_action( 'login_form', array( __CLASS__, 'render_hidden_lang_field' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_TEST, array( __CLASS__, 'handle_admin_test' ) );
			add_action( 'admin_post_' . self::NONCE_USER_LANG, array( __CLASS__, 'handle_admin_user_lang_save' ) );
		}

		add_action( 'wp_mail_failed', array( __CLASS__, 'capture_wp_mail_failed' ) );
	}

	/**
	 * Default notifications config.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_defaults(): array {
		return array(
			'enable_email'          => 'yes',
			'email_mode'            => 'wsp_html', // wsp_html | wc_mailer | custom_smtp.
			'from_name'             => get_bloginfo( 'name' ),
			'from_email'            => get_option( 'woocommerce_email_from_address', get_option( 'admin_email' ) ),
			'brand_accent'          => '#ad8348',
			'brand_dark'            => '#282624',
			// Independent email triggers.
			'email_on_order_earn'   => 'yes',
			'email_on_signup'       => 'yes',
			'email_on_review'       => 'yes',
			'email_on_admin_adjust' => 'yes',
			'email_on_redeem'       => 'yes',
			'email_on_clawback'     => 'yes',
			'email_on_tier_upgrade' => 'yes',
			'email_on_referral'     => 'yes',
			'email_on_birthday'     => 'yes',
			'email_on_expiry_warn'  => 'yes',
			// Optional built-in SMTP fallback (only used when email_mode === 'custom_smtp' and host is filled).
			'smtp_host'             => '',
			'smtp_port'             => 587,
			'smtp_enc'              => 'tls', // tls | ssl | none.
			'smtp_user'             => '',
			'smtp_pass'             => '',
			// Per-Polylang language customizable templates.
			'email_global'          => array(),
			'email_events'          => array(),
			// SMS subsystem.
			'enable_sms'            => 'no',
			'sms_driver'            => 'auto_plugin', // auto_plugin | twilio | kavenegar | ippanel | melipayamak | webhook.
			'sms_on_order_earn'     => 'yes',
			'sms_on_signup'         => 'yes',
			'sms_on_review'         => 'no',
			'sms_on_admin_adjust'   => 'yes',
			'sms_on_redeem'         => 'yes',
			'sms_on_clawback'       => 'no',
			'sms_on_tier_upgrade'   => 'yes',
			'sms_on_referral'       => 'yes',
			'sms_on_birthday'       => 'yes',
			'sms_on_expiry_warn'    => 'yes',
			// SMS gateway credentials.
			'twilio_sid'            => '',
			'twilio_token'          => '',
			'twilio_from'           => '',
			'kavenegar_key'         => '',
			'kavenegar_sender'      => '',
			'ippanel_key'           => '',
			'ippanel_sender'        => '',
			'melipayamak_user'      => '',
			'melipayamak_pass'      => '',
			'melipayamak_from'      => '',
			'webhook_url'           => '',
			'webhook_method'        => 'POST',
			'webhook_header_name'   => 'Authorization',
			'webhook_header_val'    => '',
			'webhook_body'          => '{"to":"{phone}","message":"{message}","lang":"{lang}"}',
			'sms_templates'         => array(),
		);
	}

	/**
	 * Retrieve merged notifications configuration.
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
		foreach ( array( 'email_global', 'email_events', 'sms_templates' ) as $arr_k ) {
			if ( empty( $merged[ $arr_k ] ) || ! is_array( $merged[ $arr_k ] ) ) {
				$merged[ $arr_k ] = array();
			}
		}
		self::$config_cache = $merged;
		return self::$config_cache;
	}

	/**
	 * Save configuration cleanly.
	 *
	 * @param array<string, mixed> $cfg New config.
	 */
	public static function save_config( array $cfg ): void {
		update_option( self::OPTION_KEY, $cfg, false );
		self::$config_cache = null;
	}

	/**
	 * Capture wp_mail failure reason for diagnostics & delivery log.
	 *
	 * @param \WP_Error $err WordPress mail error.
	 */
	public static function capture_wp_mail_failed( $err ): void {
		if ( is_wp_error( $err ) ) {
			self::$last_mail_error = $err->get_error_message();
		}
	}

	/**
	 * Normalize a language slug/locale to 2-letter code ('de', 'fr', 'fa', 'en', etc.).
	 *
	 * @param string $raw Raw language or locale string.
	 */
	public static function normalize_lang( string $raw ): string {
		$clean = strtolower( trim( $raw ) );
		if ( '' === $clean ) {
			return '';
		}
		$parts = preg_split( '/[-_]/', $clean );
		return ! empty( $parts[0] ) ? sanitize_key( substr( $parts[0], 0, 5 ) ) : '';
	}

	/**
	 * Render hidden storefront language field inside WP/WC registration & login forms.
	 */
	public static function render_hidden_lang_field(): void {
		$lang = self::detect_request_language();
		if ( '' !== $lang ) {
			echo '<input type="hidden" name="_wsp_lang" value="' . esc_attr( $lang ) . '" />';
		}
	}

	/**
	 * Robustly resolve the visitor's active storefront language across normal pages, AJAX, REST, and login forms.
	 */
	public static function detect_request_language(): string {
		$active = Polylang_Compat::get_active_languages();
		// 1. Explicit hidden auth form submission.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_POST['_wsp_lang'] ) ) {
			$c = self::normalize_lang( sanitize_key( wp_unslash( $_POST['_wsp_lang'] ) ) );
			if ( '' !== $c && ( empty( $active ) || in_array( $c, $active, true ) ) ) {
				return $c;
			}
		}
		if ( ! empty( $_REQUEST['lang'] ) ) {
			$c = self::normalize_lang( sanitize_key( wp_unslash( $_REQUEST['lang'] ) ) );
			if ( '' !== $c && ( empty( $active ) || in_array( $c, $active, true ) ) ) {
				return $c;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// 2. Polylang direct frontend resolution.
		if ( function_exists( 'pll_current_language' ) ) {
			$pl = self::normalize_lang( (string) pll_current_language( 'slug' ) );
			if ( '' !== $pl ) {
				return $pl;
			}
		}

		// 3. Referer URL language prefix / query fallback (for WoodMart AJAX / Social Login / wp-login.php).
		if ( ! empty( $_SERVER['HTTP_REFERER'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$ref_raw = (string) wp_unslash( $_SERVER['HTTP_REFERER'] );
			$ref_q   = (string) wp_parse_url( $ref_raw, PHP_URL_QUERY );
			if ( '' !== $ref_q ) {
				parse_str( $ref_q, $qp );
				if ( ! empty( $qp['lang'] ) ) {
					$ql = self::normalize_lang( sanitize_key( (string) $qp['lang'] ) );
					if ( '' !== $ql && ( empty( $active ) || in_array( $ql, $active, true ) ) ) {
						return $ql;
					}
				}
			}
			$ref_path = (string) wp_parse_url( $ref_raw, PHP_URL_PATH );
			if ( preg_match( '#^/([a-z]{2})(?:/|$)#i', $ref_path, $rm ) ) {
				$rl = strtolower( $rm[1] );
				if ( empty( $active ) || in_array( $rl, $active, true ) ) {
					return $rl;
				}
			}
		}

		// 4. Polylang cookie fallback.
		if ( ! empty( $_COOKIE['pll_language'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$ck = self::normalize_lang( sanitize_key( (string) wp_unslash( $_COOKIE['pll_language'] ) ) );
			if ( '' !== $ck && ( empty( $active ) || in_array( $ck, $active, true ) ) ) {
				return $ck;
			}
		}

		$fallback = Polylang_Compat::current_lang();
		return '' !== $fallback ? $fallback : 'en';
	}

	/**
	 * Capture user's registration/event language immediately.
	 *
	 * @param int|mixed $user_id WordPress User ID.
	 */
	public static function capture_user_language_on_event( $user_id ): void {
		$uid = absint( $user_id );
		if ( $uid <= 0 ) {
			return;
		}
		$lang = self::detect_request_language();
		update_user_meta( $uid, self::META_USER_LANG, sanitize_key( $lang ?: 'en' ) );
		update_user_meta( $uid, self::META_LANG_SRC, 'registration' );
	}

	/**
	 * Capture language on login if not already saved (or if logging in from a Polylang storefront).
	 *
	 * @param string   $user_login Username.
	 * @param \WP_User $user       User object.
	 */
	public static function capture_user_language_on_login( string $user_login, $user ): void {
		if ( ! $user instanceof \WP_User ) {
			return;
		}
		$uid      = (int) $user->ID;
		$existing = (string) get_user_meta( $uid, self::META_USER_LANG, true );
		$current  = self::detect_request_language();
		if ( '' === $existing || ( ! is_admin() && '' !== $current ) ) {
			update_user_meta( $uid, self::META_USER_LANG, sanitize_key( $current ?: 'en' ) );
			update_user_meta( $uid, self::META_LANG_SRC, 'login' );
		}
	}

	/**
	 * Sync logged-in user's active frontend language on normal storefront/account page visits.
	 */
	public static function maybe_sync_logged_in_user_language(): void {
		if ( is_admin() || wp_doing_ajax() || ! is_user_logged_in() ) {
			return;
		}
		$uid = get_current_user_id();
		if ( $uid <= 0 ) {
			return;
		}
		$current = self::detect_request_language();
		if ( '' === $current ) {
			return;
		}
		$saved = (string) get_user_meta( $uid, self::META_USER_LANG, true );
		if ( $saved !== $current ) {
			update_user_meta( $uid, self::META_USER_LANG, sanitize_key( $current ) );
			update_user_meta( $uid, self::META_LANG_SRC, 'storefront' );
		}
	}

	/**
	 * Save order language during classic checkout.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function capture_order_language( int $order_id ): void {
		if ( $order_id <= 0 ) {
			return;
		}
		try {
			$order = wc_get_order( $order_id );
			if ( ! $order instanceof \WC_Order ) {
				return;
			}
			self::capture_order_language_object( $order );
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Loyalty_Notifications::capture_order_language' );
			}
		}
	}

	/**
	 * Save order language on HPOS/Store API checkout order object.
	 *
	 * @param \WC_Order $order WooCommerce order.
	 */
	public static function capture_order_language_object( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		try {
			$lang = self::detect_request_language();
			$order->update_meta_data( self::META_ORDER_LNG, sanitize_key( $lang ?: 'en' ) );
			$order->save_meta_data();
			$cid = (int) $order->get_customer_id();
			if ( $cid > 0 ) {
				update_user_meta( $cid, self::META_USER_LANG, sanitize_key( $lang ?: 'en' ) );
				update_user_meta( $cid, self::META_LANG_SRC, 'checkout' );
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Loyalty_Notifications::capture_order_language_object' );
			}
		}
	}

	/**
	 * Resolve the exact preferred language slug for a user (Order -> Recent Order -> User Storefront Meta -> Site Default),
	 * strictly clamped to languages genuinely active on the public website.
	 *
	 * @param int $user_id  User ID.
	 * @param int $order_id Optional related order ID.
	 */
	public static function get_user_lang( int $user_id, int $order_id = 0 ): string {
		$is_valid_site_lang = static function ( string $candidate ): bool {
			return '' !== $candidate && Polylang_Compat::is_lang_active_on_site( $candidate );
		};

		if ( $order_id > 0 ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order ) {
				foreach ( array( self::META_ORDER_LNG, 'wpml_language', '_lang', 'pll_language' ) as $mk ) {
					$olang = self::normalize_lang( (string) $order->get_meta( $mk, true ) );
					if ( $is_valid_site_lang( $olang ) ) {
						return $olang;
					}
				}
			}
			if ( function_exists( 'pll_get_post_language' ) ) {
				$pl = self::normalize_lang( (string) pll_get_post_language( $order_id, 'slug' ) );
				if ( $is_valid_site_lang( $pl ) ) {
					return $pl;
				}
			}
		}

		if ( $user_id > 0 && function_exists( 'wc_get_orders' ) ) {
			$recent_orders = wc_get_orders(
				array(
					'customer_id' => $user_id,
					'limit'       => 1,
					'orderby'     => 'date',
					'order'       => 'DESC',
					'return'      => 'ids',
				)
			);
			if ( ! empty( $recent_orders[0] ) ) {
				$roid = (int) $recent_orders[0];
				$ro   = wc_get_order( $roid );
				if ( $ro instanceof \WC_Order ) {
					foreach ( array( self::META_ORDER_LNG, 'wpml_language', '_lang', 'pll_language' ) as $mk ) {
						$ol = self::normalize_lang( (string) $ro->get_meta( $mk, true ) );
						if ( $is_valid_site_lang( $ol ) ) {
							return $ol;
						}
					}
				}
				if ( function_exists( 'pll_get_post_language' ) ) {
					$ol = self::normalize_lang( (string) pll_get_post_language( $roid, 'slug' ) );
					if ( $is_valid_site_lang( $ol ) ) {
						return $ol;
					}
				}
			}
		}

		if ( $user_id > 0 ) {
			$meta_lang = self::normalize_lang( (string) get_user_meta( $user_id, self::META_USER_LANG, true ) );
			if ( $is_valid_site_lang( $meta_lang ) ) {
				return $meta_lang;
			}
			// Only consult WP profile locale if that language is actually active on the public storefront.
			$wp_locale = self::normalize_lang( (string) get_user_meta( $user_id, 'locale', true ) );
			if ( $is_valid_site_lang( $wp_locale ) ) {
				return $wp_locale;
			}
		}

		if ( ! is_admin() ) {
			$cur = Polylang_Compat::current_lang();
			if ( $is_valid_site_lang( $cur ) ) {
				return $cur;
			}
		}

		return Polylang_Compat::get_site_default_lang();
	}

	/**
	 * Map short language code to Polylang/WordPress locale for .mo switching during email composition.
	 *
	 * @param string $lang 2-letter code.
	 */
	private static function lang_to_locale( string $lang ): string {
		$short = self::normalize_lang( $lang );
		if ( function_exists( 'pll_languages_list' ) ) {
			$objs = pll_languages_list( array( 'fields' => 'locale' ) );
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $objs ) && is_array( $slugs ) ) {
				foreach ( $slugs as $idx => $sl ) {
					if ( strtolower( (string) $sl ) === $short && ! empty( $objs[ $idx ] ) ) {
						return (string) $objs[ $idx ];
					}
				}
			}
		}
		$map = array(
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'fa' => 'fa_IR',
			'en' => 'en_US',
			'ar' => 'ar',
		);
		return $map[ $short ] ?? get_locale();
	}

	/**
	 * Resolve localized Shop URL for a given language.
	 *
	 * @param string $lang Language code.
	 */
	public static function get_localized_shop_url( string $lang ): string {
		$short   = self::normalize_lang( $lang );
		$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		if ( $shop_id > 0 ) {
			if ( function_exists( 'pll_get_post' ) ) {
				$tr = (int) pll_get_post( $shop_id, $short );
				if ( $tr > 0 ) {
					$shop_id = $tr;
				}
			}
			$url = get_permalink( $shop_id );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		if ( function_exists( 'pll_home_url' ) ) {
			$home = pll_home_url( $short );
			if ( is_string( $home ) && '' !== $home ) {
				return $home;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Resolve localized My Account (or Loyalty endpoint) URL for a given language.
	 *
	 * @param string $lang     Language code.
	 * @param bool   $loyalty  Append loyalty-points endpoint.
	 */
	public static function get_localized_account_url( string $lang, bool $loyalty = true ): string {
		$short  = self::normalize_lang( $lang );
		$acc_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'myaccount' ) : 0;
		$base   = '';
		if ( $acc_id > 0 ) {
			if ( function_exists( 'pll_get_post' ) ) {
				$tr = (int) pll_get_post( $acc_id, $short );
				if ( $tr > 0 ) {
					$acc_id = $tr;
				}
			}
			$p = get_permalink( $acc_id );
			if ( is_string( $p ) && '' !== $p ) {
				$base = $p;
			}
		}
		if ( '' === $base ) {
			$base = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
		}
		if ( ! $loyalty ) {
			return (string) $base;
		}
		if ( function_exists( 'wc_get_endpoint_url' ) ) {
			return (string) wc_get_endpoint_url( Loyalty_Points::ENDPOINT, '', (string) $base );
		}
		return trailingslashit( (string) $base ) . Loyalty_Points::ENDPOINT . '/';
	}

	/**
	 * Resolve a customer's phone number from WooCommerce, Digits, WoodMart or WP meta.
	 *
	 * @param int $user_id  User ID.
	 * @param int $order_id Optional order ID.
	 */
	public static function get_user_phone( int $user_id, int $order_id = 0 ): string {
		if ( $order_id > 0 ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order ) {
				$op = trim( (string) $order->get_billing_phone() );
				if ( '' !== $op ) {
					return $op;
				}
			}
		}
		if ( $user_id <= 0 ) {
			return '';
		}
		foreach ( array( 'billing_phone', 'digits_phone', 'digits_phone_no', 'woodmart_phone', 'phone', 'mobile' ) as $mk ) {
			$val = trim( (string) get_user_meta( $user_id, $mk, true ) );
			if ( '' !== $val ) {
				return $val;
			}
		}
		return '';
	}

	/**
	 * Event keys catalog and labels.
	 *
	 * @return array<string, array{label: string, toggle: string, sms_toggle: string}>
	 */
	public static function get_event_catalog(): array {
		return array(
			'order_earn'     => array(
				'label'      => __( 'Order Purchase Points Awarded', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_order_earn',
				'sms_toggle' => 'sms_on_order_earn',
			),
			'signup_bonus'   => array(
				'label'      => __( 'Account Sign-Up Welcome Bonus', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_signup',
				'sms_toggle' => 'sms_on_signup',
			),
			'review_bonus'   => array(
				'label'      => __( 'Product Review / Media Bonus', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_review',
				'sms_toggle' => 'sms_on_review',
			),
			'admin_adjust'   => array(
				'label'      => __( 'Admin Manual Points Adjustment', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_admin_adjust',
				'sms_toggle' => 'sms_on_admin_adjust',
			),
			'redeem_coupon'  => array(
				'label'      => __( 'Points Redeemed into Discount Voucher', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_redeem',
				'sms_toggle' => 'sms_on_redeem',
			),
			'order_clawback' => array(
				'label'      => __( 'Order Cancelled / Refunded Reversal', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_clawback',
				'sms_toggle' => 'sms_on_clawback',
			),
			'tier_upgrade'   => array(
				'label'      => __( 'VIP Tier Level Upgrade Celebration', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_tier_upgrade',
				'sms_toggle' => 'sms_on_tier_upgrade',
			),
			'referral_bonus' => array(
				'label'      => __( 'Referral Friend Invitation Bonus', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_referral',
				'sms_toggle' => 'sms_on_referral',
			),
			'birthday_bonus' => array(
				'label'      => __( 'Customer Birthday Club Bonus', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_birthday',
				'sms_toggle' => 'sms_on_birthday',
			),
			'expiry_warning' => array(
				'label'      => __( 'Points Expiring Soon Reminder', 'wsp-elementor-product' ),
				'toggle'     => 'email_on_expiry_warn',
				'sms_toggle' => 'sms_on_expiry_warn',
			),
		);
	}

	/**
	 * Built-in localized defaults for email & SMS templates across DE, FR, FA, and EN.
	 *
	 * @param string $lang 2-letter language code.
	 * @return array<string, mixed>
	 */
	public static function get_builtin_templates( string $lang ): array {
		$short = self::normalize_lang( $lang );
		$all   = array(
			'de' => array(
				'global' => array(
					'greeting'    => 'Hallo {first_name},',
					'shop_btn'    => 'Zum Shop & Punkte einlösen',
					'account_btn' => 'Mein Punktekonto ansehen',
					'footer'      => 'Vielen Dank für Ihre Treue bei {site_name}.',
				),
				'events' => array(
					'order_earn'     => array(
						'subject' => 'Sie haben {points_delta} Treuepunkte bei {site_name} erhalten!',
						'body'    => "Vielen Dank für Ihre Bestellung! Ihnen wurden gerade {points_delta} Treuepunkte gutgeschrieben.\nIhr aktueller Punktestand beträgt {new_balance} Punkte (Wert: {worth_value}).",
					),
					'signup_bonus'   => array(
						'subject' => 'Willkommen bei {site_name}! Ihr Startbonus von {points_delta} Punkten',
						'body'    => "Schön, dass Sie bei uns sind! Als Willkommensgeschenk haben wir Ihrem Konto {points_delta} Treuepunkte gutgeschrieben.\nIhr aktueller Punktestand: {new_balance} Punkte ({worth_value}).",
					),
					'review_bonus'   => array(
						'subject' => 'Danke für Ihre Bewertung! +{points_abs} Treuepunkte gutgeschrieben',
						'body'    => "Ihre Produktbewertung wurde veröffentlicht! Als Dankeschön haben Sie {points_delta} Treuepunkte erhalten.\nIhr neuer Stand: {new_balance} Punkte ({worth_value}).",
					),
					'admin_adjust'   => array(
						'subject' => 'Aktualisierung Ihres Treuepunkte-Kontos bei {site_name} ({points_delta})',
						'body'    => "Ihr Treuepunkte-Konto wurde aktualisiert ({points_delta} Punkte).\nGrund: {reason}\nIhr aktueller Punktestand: {new_balance} Punkte ({worth_value}).",
					),
					'redeem_coupon'  => array(
						'subject' => 'Ihr persönlicher Treue-Gutschein {coupon_code} ist bereit!',
						'body'    => "Sie haben {points_abs} Punkte erfolgreich in einen persönlichen Rabattcode im Wert von {coupon_amount} umgewandelt!\nIhr Gutscheincode: {coupon_code}\nVerbleibender Punktestand: {new_balance} Punkte.",
					),
					'order_clawback' => array(
						'subject' => 'Korrektur Ihres Punktekontos nach Stornierung/Erstattung ({points_delta})',
						'body'    => "Für eine stornierte oder erstattete Bestellung wurden {points_delta} Punkte angepasst.\nGrund: {reason}\nAktueller Stand: {new_balance} Punkte.",
					),
					'tier_upgrade'   => array(
						'subject' => 'Herzlichen Glückwunsch! Sie haben das VIP-Level {tier_name} erreicht!',
						'body'    => "Fantastische Neuigkeiten! Sie sind in die VIP-Stufe {tier_name} aufgestiegen.\nAb sofort sammeln Sie bei jeder Bestellung {tier_multiplier}x Punkte! Aktueller Stand: {new_balance} Punkte ({worth_value}).",
					),
					'referral_bonus' => array(
						'subject' => 'Freundschafts-Bonus erhalten: {points_delta} Punkte bei {site_name}!',
						'body'    => "Eine Empfehlung war erfolgreich! Ihrem Konto wurden {points_delta} Treuepunkte gutgeschrieben.\nIhr aktueller Stand: {new_balance} Punkte ({worth_value}).",
					),
					'birthday_bonus' => array(
						'subject' => 'Alles Gute zum Geburtstag, {first_name}! {points_delta} Punkte geschenkt',
						'body'    => "Herzlichen Glückwunsch zum Geburtstag! Als kleines Geschenk haben wir Ihrem Konto {points_delta} Treuepunkte gutgeschrieben.\nGenießen Sie Ihren Tag! Ihr aktueller Stand: {new_balance} Punkte ({worth_value}).",
					),
					'expiry_warning' => array(
						'subject' => 'Erinnerung: Ihre {new_balance} Treuepunkte laufen am {expiry_date} ab',
						'body'    => "Lassen Sie Ihre Treuepunkte nicht verfallen! Sie besitzen derzeit {new_balance} Punkte im Wert von {worth_value}.\nLösen Sie Ihre Punkte bis zum {expiry_date} im Shop ein.",
					),
				),
				'sms'    => '{site_name}: Ihr Punktekonto wurde aktualisiert ({points_delta} Pkt.). Neuer Stand: {new_balance} Pkt. Shop: {shop_url}',
			),
			'fr' => array(
				'global' => array(
					'greeting'    => 'Bonjour {first_name},',
					'shop_btn'    => 'Visiter la boutique',
					'account_btn' => 'Voir mes points & récompenses',
					'footer'      => 'Merci pour votre fidélité envers {site_name}.',
				),
				'events' => array(
					'order_earn'     => array(
						'subject' => 'Vous avez gagné {points_delta} points de fidélité sur {site_name} !',
						'body'    => "Merci pour votre commande ! Nous venons de créditer {points_delta} points de fidélité sur votre compte.\nVotre solde actuel est de {new_balance} points (valeur : {worth_value}).",
					),
					'signup_bonus'   => array(
						'subject' => 'Bienvenue sur {site_name} ! {points_delta} points offerts',
						'body'    => "Merci pour votre inscription ! Pour vous souhaiter la bienvenue, nous avons ajouté {points_delta} points de fidélité à votre compte.\nVotre solde actuel : {new_balance} points ({worth_value}).",
					),
					'review_bonus'   => array(
						'subject' => 'Merci pour votre avis ! {points_delta} points crédités',
						'body'    => "Votre avis produit vient d’être approuvé ! Vous avez reçu {points_delta} points de fidélité.\nNouveau solde : {new_balance} points ({worth_value}).",
					),
					'admin_adjust'   => array(
						'subject' => 'Mise à jour de vos points de fidélité sur {site_name} ({points_delta})',
						'body'    => "Votre solde de points de fidélité a été mis à jour ({points_delta} points).\nMotif : {reason}\nSolde actuel : {new_balance} points ({worth_value}).",
					),
					'redeem_coupon'  => array(
						'subject' => 'Votre bon de réduction fidélité {coupon_code} est prêt !',
						'body'    => "Vous avez converti {points_abs} points en un bon de réduction personnel de {coupon_amount} !\nVotre code promo : {coupon_code}\nSolde restant : {new_balance} points.",
					),
					'order_clawback' => array(
						'subject' => 'Ajustement de vos points suite à une annulation/remboursement ({points_delta})',
						'body'    => "Suite à l’annulation ou au remboursement d’une commande, votre solde a été ajusté de {points_delta} points.\nMotif : {reason}\nSolde actuel : {new_balance} points.",
					),
					'tier_upgrade'   => array(
						'subject' => 'Félicitations ! Vous passez au niveau VIP {tier_name} !',
						'body'    => "Excellente nouvelle ! Vous venez d’atteindre le statut VIP {tier_name}.\nDésormais, vous gagnez {tier_multiplier}x points à chaque achat ! Solde actuel : {new_balance} points ({worth_value}).",
					),
					'referral_bonus' => array(
						'subject' => 'Bonus parrainage reçu : {points_delta} points sur {site_name} !',
						'body'    => "Votre parrainage a été validé ! {points_delta} points de fidélité ont été ajoutés à votre compte.\nSolde actuel : {new_balance} points ({worth_value}).",
					),
					'birthday_bonus' => array(
						'subject' => 'Joyeux anniversaire {first_name} ! {points_delta} points offerts',
						'body'    => "Toute l’équipe de {site_name} vous souhaite un joyeux anniversaire ! Profitez de votre cadeau de {points_delta} points.\nVotre solde actuel : {new_balance} points ({worth_value}).",
					),
					'expiry_warning' => array(
						'subject' => 'Rappel : vos {new_balance} points expirent le {expiry_date}',
						'body'    => "Ne perdez pas vos récompenses ! Vous disposez de {new_balance} points d’une valeur de {worth_value}.\nUtilisez vos points avant le {expiry_date} sur notre boutique.",
					),
				),
				'sms'    => '{site_name} : Votre solde fidélité a été mis à jour ({points_delta} pts). Nouveau solde : {new_balance} pts. Boutique : {shop_url}',
			),
			'fa' => array(
				'global' => array(
					'greeting'    => 'سلام {first_name} عزیز،',
					'shop_btn'    => 'ورود به فروشگاه و خرید',
					'account_btn' => 'مشاهده امتیازها و جوایز من',
					'footer'      => 'از همراهی و وفاداری شما با {site_name} سپاسگزاریم.',
				),
				'events' => array(
					'order_earn'     => array(
						'subject' => 'شما {points_delta} امتیاز وفاداری در {site_name} دریافت کردید!',
						'body'    => "از خرید شما سپاسگزاریم! {points_delta} امتیاز وفاداری به حساب شما اضافه شد.\nموجودی فعلی شما: {new_balance} امتیاز (معادل {worth_value}).",
					),
					'signup_bonus'   => array(
						'subject' => 'به {site_name} خوش آمدید! هدیه {points_delta} امتیاز عضویت',
						'body'    => "عضویت شما با موفقیت انجام شد و به عنوان هدیه خوش‌آمدگویی، {points_delta} امتیاز به حساب شما افزوده گردید.\nموجودی فعلی: {new_balance} امتیاز ({worth_value}).",
					),
					'review_bonus'   => array(
						'subject' => 'سپاس از دیدگاه ارزشمند شما! +{points_abs} امتیاز هدیه',
						'body'    => "دیدگاه شما روی محصول تایید شد و {points_delta} امتیاز پاداش دریافت کردید.\nموجودی جدید: {new_balance} امتیاز ({worth_value}).",
					),
					'admin_adjust'   => array(
						'subject' => 'به‌روزرسانی امتیاز وفاداری شما در {site_name} ({points_delta})',
						'body'    => "موجودی امتیاز وفاداری حساب شما به‌روزرسانی شد ({points_delta} امتیاز).\nعلت: {reason}\nموجودی فعلی: {new_balance} امتیاز ({worth_value}).",
					),
					'redeem_coupon'  => array(
						'subject' => 'کد تخفیف اختصاصی شما ({coupon_code}) آماده استفاده است!',
						'body'    => "شما با موفقیت {points_abs} امتیاز خود را به کد تخفیف اختصاصی به ارزش {coupon_amount} تبدیل کردید.\nکد تخفیف شما: {coupon_code}\nموجودی باقیمانده: {new_balance} امتیاز.",
					),
					'order_clawback' => array(
						'subject' => 'اصلاح موجودی امتیاز به دلیل لغو یا مرجوعی سفارش ({points_delta})',
						'body'    => "به دنبال لغو یا استرداد سفارش، مقدار {points_delta} امتیاز از حساب شما تعدیل گردید.\nعلت: {reason}\nموجودی فعلی: {new_balance} امتیاز.",
					),
					'tier_upgrade'   => array(
						'subject' => 'تبریک! سطح باشگاه مشتریان شما به {tier_name} ارتقا یافت!',
						'body'    => "خبر خوش! سطح کاربری شما اکنون به {tier_name} ارتقا پیدا کرد.\nاز این پس با هر خرید ضریب {tier_multiplier}x امتیاز دریافت می‌کنید! موجودی فعلی: {new_balance} امتیاز ({worth_value}).",
					),
					'referral_bonus' => array(
						'subject' => 'پاداش معرفی دوستان: {points_delta} امتیاز در {site_name} دریافت کردید!',
						'body'    => "دعوت شما با موفقیت ثبت شد و {points_delta} امتیاز پاداش معرفی به حساب شما اضافه گردید.\nموجودی فعلی: {new_balance} امتیاز ({worth_value}).",
					),
					'birthday_bonus' => array(
						'subject' => 'تولدت مبارک {first_name} عزیز! {points_delta} امتیاز هدیه تولد',
						'body'    => "زادروزتان فرخنده باد! به عنوان هدیه تولد، {points_delta} امتیاز وفاداری از طرف {site_name} به حساب شما افزوده شد.\nموجودی فعلی: {new_balance} امتیاز ({worth_value}).",
					),
					'expiry_warning' => array(
						'subject' => 'یادآوری: {new_balance} امتیاز شما تا تاریخ {expiry_date} اعتبار دارد',
						'body'    => "فرصت استفاده از امتیازهایتان را از دست ندهید! شما {new_balance} امتیاز به ارزش {worth_value} دارید.\nلطفا پیش از تاریخ {expiry_date} از امتیازهای خود در فروشگاه استفاده کنید.",
					),
				),
				'sms'    => '{site_name}: تغییر امتیاز وفاداری ({points_delta}). موجودی فعلی: {new_balance} امتیاز. فروشگاه: {shop_url}',
			),
			'en' => array(
				'global' => array(
					'greeting'    => 'Hello {first_name},',
					'shop_btn'    => 'Visit Shop & Redeem',
					'account_btn' => 'View My Points & Rewards',
					'footer'      => 'Thank you for shopping with {site_name}.',
				),
				'events' => array(
					'order_earn'     => array(
						'subject' => 'You earned {points_delta} Loyalty Points at {site_name}!',
						'body'    => "Thank you for your order! We have credited {points_delta} Loyalty Points to your account.\nYour current balance is {new_balance} points ({worth_value} reward value).",
					),
					'signup_bonus'   => array(
						'subject' => 'Welcome to {site_name}! Here is your {points_delta} Points Bonus',
						'body'    => "Welcome aboard! As a thank you for joining us, {points_delta} Loyalty Points have been added to your account.\nYour current balance: {new_balance} points ({worth_value}).",
					),
					'review_bonus'   => array(
						'subject' => 'Thanks for your review! You earned {points_delta} Points',
						'body'    => "Your product review has been approved! We have rewarded your account with {points_delta} Loyalty Points.\nNew balance: {new_balance} points ({worth_value}).",
					),
					'admin_adjust'   => array(
						'subject' => 'Your {site_name} Loyalty Points balance was updated ({points_delta})',
						'body'    => "Your Loyalty Points balance has been updated ({points_delta} points).\nReason: {reason}\nCurrent balance: {new_balance} points ({worth_value}).",
					),
					'redeem_coupon'  => array(
						'subject' => 'Your Personal Reward Voucher {coupon_code} is Ready!',
						'body'    => "You have successfully converted {points_abs} points into a personal {coupon_amount} discount voucher!\nYour Voucher Code: {coupon_code}\nRemaining balance: {new_balance} points.",
					),
					'order_clawback' => array(
						'subject' => 'Points balance adjusted for cancelled/refunded order ({points_delta})',
						'body'    => "Following a cancelled or refunded order, your Loyalty Points balance was adjusted by {points_delta} points.\nReason: {reason}\nCurrent balance: {new_balance} points.",
					),
					'tier_upgrade'   => array(
						'subject' => 'Congratulations! You Unlocked VIP Tier {tier_name}!',
						'body'    => "Exciting news! Your loyalty level just upgraded to {tier_name}.\nYou now earn {tier_multiplier}x points on every purchase! Current balance: {new_balance} points ({worth_value}).",
					),
					'referral_bonus' => array(
						'subject' => 'Referral Reward Unlocked: You earned {points_delta} Points!',
						'body'    => "Great news! Your referral reward of {points_delta} Loyalty Points has been added to your account.\nCurrent balance: {new_balance} points ({worth_value}).",
					),
					'birthday_bonus' => array(
						'subject' => 'Happy Birthday, {first_name}! Enjoy {points_delta} Gift Points',
						'body'    => "Wishing you a wonderful birthday from all of us at {site_name}! We added {points_delta} Birthday Bonus Points to your account.\nCurrent balance: {new_balance} points ({worth_value}).",
					),
					'expiry_warning' => array(
						'subject' => 'Reminder: Your {new_balance} Loyalty Points expire on {expiry_date}',
						'body'    => "Do not let your rewards go unused! You currently have {new_balance} points worth {worth_value}.\nVisit the shop to redeem them before {expiry_date}.",
					),
				),
				'sms'    => '{site_name}: Your loyalty points updated ({points_delta} pts). Balance: {new_balance} pts. Shop: {shop_url}',
			),
		);

		return $all[ $short ] ?? $all['en'];
	}

	/**
	 * Build placeholder replacement map for a user & event.
	 *
	 * @param \WP_User             $user  User object.
	 * @param array<string, mixed> $event Event details.
	 * @param string               $lang  Target language code.
	 * @return array<string, string>
	 */
	private static function build_placeholders( \WP_User $user, array $event, string $lang ): array {
		$delta       = (int) ( $event['points_delta'] ?? 0 );
		$delta_fmt   = ( $delta >= 0 ? '+' : '' ) . number_format_i18n( $delta );
		$abs_fmt     = number_format_i18n( abs( $delta ) );
		$new_bal     = isset( $event['new_balance'] ) ? max( 0, (int) $event['new_balance'] ) : Loyalty_Points::get_user_balance( (int) $user->ID );
		$life        = Loyalty_Points::get_user_lifetime_points( (int) $user->ID );
		$worth       = Plugin::clean_price_text( (string) wc_price( Loyalty_Points::points_to_currency( $new_bal ) ) );
		$tier        = Loyalty_Points::get_user_tier_info( (int) $user->ID );
		$tier_name   = ! empty( $event['tier_name'] ) ? (string) $event['tier_name'] : (string) ( $tier['name'] ?? '' );
		$tier_mult   = ! empty( $event['tier_multiplier'] ) ? (string) $event['tier_multiplier'] : (string) ( $tier['multiplier'] ?? '1' );
		$first_name  = trim( (string) get_user_meta( (int) $user->ID, 'first_name', true ) );
		if ( '' === $first_name ) {
			$first_name = $user->display_name ?: $user->user_login;
		}
		$cpn_amt     = isset( $event['coupon_amount'] ) ? Plugin::clean_price_text( (string) wc_price( (float) $event['coupon_amount'] ) ) : '';
		$reason_raw  = trim( (string) ( $event['reason'] ?? '' ) );

		return array(
			'{customer_name}'   => (string) ( $user->display_name ?: $user->user_login ),
			'{first_name}'      => $first_name,
			'{points_delta}'    => $delta_fmt,
			'{points_abs}'      => $abs_fmt,
			'{new_balance}'     => number_format_i18n( $new_bal ),
			'{lifetime_points}' => number_format_i18n( $life ),
			'{worth_value}'     => $worth,
			'{reason}'          => $reason_raw,
			'{tier_name}'       => $tier_name,
			'{tier_multiplier}' => $tier_mult,
			'{expiry_date}'     => trim( (string) ( $event['expiry_date'] ?? '' ) ),
			'{coupon_code}'     => (string) ( $event['coupon_code'] ?? '' ),
			'{coupon_amount}'   => $cpn_amt,
			'{shop_url}'        => self::get_localized_shop_url( $lang ),
			'{account_url}'     => self::get_localized_account_url( $lang, false ),
			'{loyalty_url}'     => self::get_localized_account_url( $lang, true ),
			'{site_name}'       => (string) get_bloginfo( 'name' ),
		);
	}

	/**
	 * Render a template string while completely omitting any line (or inline label) whose optional placeholder (e.g. {reason}) is empty.
	 *
	 * @param string                $template Raw template text.
	 * @param array<string, string> $vars     Placeholder replacements.
	 */
	private static function render_clean_template_text( string $template, array $vars ): string {
		$optional_keys = array( '{reason}', '{coupon_code}', '{tier_name}', '{expiry_date}' );
		$lines         = preg_split( "/\r\n|\r|\n/", $template );
		$kept          = array();

		foreach ( (array) $lines as $line ) {
			$line_str = (string) $line;
			foreach ( $optional_keys as $ok ) {
				if ( false === strpos( $line_str, $ok ) || '' !== trim( (string) ( $vars[ $ok ] ?? '' ) ) ) {
					continue;
				}
				$q_ok     = preg_quote( $ok, '/' );
				$stripped = preg_replace( '/\(\s*' . $q_ok . '\s*\)/u', '', $line_str );
				$stripped = preg_replace( '/\[\s*' . $q_ok . '\s*\]/u', '', (string) $stripped );
				// Strip optional label + empty placeholder segment cleanly (e.g. "Reason: {reason}", "علت: {reason}", "Grund: {reason}", "Motif : {reason}").
				$stripped = preg_replace( '/[^\r\n\|\:\.\!\?\؛\(\)\[\]]+\s*:\s*' . $q_ok . '/u', '', (string) $stripped );
				$stripped = preg_replace( '/(?:—|–|-)\s*' . $q_ok . '/u', '', (string) $stripped );
				$stripped = str_replace( $ok, '', (string) $stripped );
				$stripped = preg_replace( '/\s*\|\s*(?:\|\s*)+/', ' | ', (string) $stripped );
				$line_str = trim( (string) $stripped, " \t|-–—" );
				$line_str = preg_replace( '/\s+\|\s*$/', '', $line_str );
				$line_str = preg_replace( '/^\s*\|\s+/', '', (string) $line_str );
				$line_str = preg_replace( '/\s+([\.!\?])/', '$1', (string) $line_str );
				$line_str = preg_replace( '/\.{2,}/', '.', (string) $line_str );
			}
			if ( '' !== trim( $line_str ) ) {
				$kept[] = strtr( $line_str, $vars );
			}
		}

		$result = implode( "\n", $kept );
		$result = preg_replace( '/[ \t]{2,}/u', ' ', (string) $result );
		return trim( (string) $result );
	}

	/**
	 * Count tracked customer languages across WordPress users for dashboard analytics.
	 *
	 * @return array<string, int>
	 */
	public static function get_language_distribution_stats(): array {
		global $wpdb;
		$counts = array();
		foreach ( Polylang_Compat::get_active_languages() as $lc ) {
			$counts[ self::normalize_lang( $lc ) ] = 0;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT LOWER(meta_value) AS lang, COUNT(*) AS cnt FROM {$wpdb->usermeta} WHERE meta_key = %s AND meta_value != '' GROUP BY LOWER(meta_value)",
				self::META_USER_LANG
			),
			ARRAY_A
		);
		if ( is_array( $rows ) ) {
			foreach ( $rows as $r ) {
				$l = self::normalize_lang( (string) ( $r['lang'] ?? '' ) );
				if ( '' !== $l ) {
					$counts[ $l ] = ( $counts[ $l ] ?? 0 ) + (int) ( $r['cnt'] ?? 0 );
				}
			}
		}
		return $counts;
	}

	/**
	 * Resolve a customized template string for ($lang, $section, $key) falling back to built-in language default.
	 *
	 * @param string $lang      2-letter language code.
	 * @param string $type      Event type.
	 * @return array{subject: string, body: string, greeting: string, shop_btn: string, account_btn: string, footer: string, sms: string}
	 */
	private static function resolve_templates( string $lang, string $type ): array {
		$cfg     = self::get_config();
		$short   = self::normalize_lang( $lang );
		$builtin = self::get_builtin_templates( $short );

		$g_saved = isset( $cfg['email_global'][ $short ] ) && is_array( $cfg['email_global'][ $short ] ) ? $cfg['email_global'][ $short ] : array();
		$e_saved = isset( $cfg['email_events'][ $type ][ $short ] ) && is_array( $cfg['email_events'][ $type ][ $short ] ) ? $cfg['email_events'][ $type ][ $short ] : array();

		$g_def = $builtin['global'];
		$e_def = $builtin['events'][ $type ] ?? $builtin['events']['admin_adjust'];

		$pick = static function ( array $custom, array $def, string $k ): string {
			return ( isset( $custom[ $k ] ) && '' !== trim( (string) $custom[ $k ] ) ) ? (string) $custom[ $k ] : (string) ( $def[ $k ] ?? '' );
		};

		$sms_custom = isset( $cfg['sms_templates'][ $short ] ) ? trim( (string) $cfg['sms_templates'][ $short ] ) : '';

		return array(
			'greeting'    => $pick( $g_saved, $g_def, 'greeting' ),
			'shop_btn'    => $pick( $g_saved, $g_def, 'shop_btn' ),
			'account_btn' => $pick( $g_saved, $g_def, 'account_btn' ),
			'footer'      => $pick( $g_saved, $g_def, 'footer' ),
			'subject'     => $pick( $e_saved, $e_def, 'subject' ),
			'body'        => $pick( $e_saved, $e_def, 'body' ),
			'sms'         => '' !== $sms_custom ? $sms_custom : (string) $builtin['sms'],
		);
	}

	/**
	 * Main Entry Point: Dispatch Email & SMS notifications whenever a user receives/spends loyalty points.
	 *
	 * @param int                  $user_id WordPress User ID.
	 * @param array<string, mixed> $event   Event details.
	 */
	public static function notify_points_event( int $user_id, array $event ): void {
		if ( $user_id <= 0 ) {
			return;
		}
		try {
			$user = get_userdata( $user_id );
			if ( ! $user instanceof \WP_User ) {
				return;
			}

			$cfg     = self::get_config();
			$catalog = self::get_event_catalog();
			$type    = (string) ( $event['type'] ?? 'admin_adjust' );
			if ( ! isset( $catalog[ $type ] ) ) {
				$type = 'admin_adjust';
			}

			$order_id = absint( $event['order_id'] ?? 0 );
			if ( ! empty( $event['force_lang'] ) ) {
				$lang = Polylang_Compat::clamp_customer_lang( (string) $event['force_lang'] );
			} else {
				$lang = self::get_user_lang( $user_id, $order_id );
			}
			$lang = Polylang_Compat::clamp_customer_lang( '' !== $lang ? $lang : 'en' );

			$switched = Polylang_Compat::switch_email_locale( $lang );
			try {
				$vars = self::build_placeholders( $user, $event, $lang );
				$tpls = self::resolve_templates( $lang, $type );

				// 1. Send Email if enabled for this event & not skipped.
				$email_toggle = $catalog[ $type ]['toggle'];
				if ( empty( $event['skip_email'] ) && 'yes' === ( $cfg['enable_email'] ?? 'yes' ) && 'yes' === ( $cfg[ $email_toggle ] ?? 'yes' ) && is_email( $user->user_email ) ) {
					self::send_loyalty_email( $user, $event, $lang, $tpls, $vars );
				}

				// 2. Send SMS if enabled for this event & user has a phone number.
				$sms_toggle = $catalog[ $type ]['sms_toggle'];
				$phone      = ! empty( $event['force_phone'] ) ? (string) $event['force_phone'] : self::get_user_phone( $user_id, $order_id );
				if ( empty( $event['skip_sms'] ) && 'yes' === ( $cfg['enable_sms'] ?? 'no' ) && 'yes' === ( $cfg[ $sms_toggle ] ?? 'no' ) && '' !== trim( $phone ) ) {
					$sms_msg = self::render_clean_template_text( $tpls['sms'], $vars );
					self::send_sms( $phone, $sms_msg, $lang, $event );
				}
			} finally {
				Polylang_Compat::restore_email_locale( $switched );
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Loyalty_Notifications::notify_points_event' );
			}
		}
	}

	/**
	 * Render luxury responsive HTML email and send via configured Mail / SMTP / WooCommerce Mailer.
	 *
	 * @param \WP_User             $user  Recipient user.
	 * @param array<string, mixed> $event Event metadata.
	 * @param string               $lang  Customer language code.
	 * @param array<string,string> $tpls  Resolved template parts.
	 * @param array<string,string> $vars  Placeholder replacements.
	 * @return array{ok: bool, message: string}
	 */
	public static function send_loyalty_email( \WP_User $user, array $event, string $lang, array $tpls, array $vars ): array {
		$cfg        = self::get_config();
		$subject    = wp_strip_all_tags( self::render_clean_template_text( $tpls['subject'], $vars ) );
		$greeting   = self::render_clean_template_text( $tpls['greeting'], $vars );
		$body_text  = self::render_clean_template_text( $tpls['body'], $vars );
		$shop_btn   = self::render_clean_template_text( $tpls['shop_btn'], $vars );
		$acct_btn   = self::render_clean_template_text( $tpls['account_btn'], $vars );
		$footer     = self::render_clean_template_text( $tpls['footer'], $vars );
		$lang_short = Polylang_Compat::clamp_customer_lang( $lang );
		$is_rtl     = in_array( $lang_short, array( 'fa', 'ar', 'he' ), true );
		$dir        = $is_rtl ? 'rtl' : 'ltr';
		$align      = $is_rtl ? 'right' : 'left';
		$accent     = sanitize_hex_color( (string) ( $cfg['brand_accent'] ?? '#ad8348' ) ) ?: '#ad8348';
		$dark       = sanitize_hex_color( (string) ( $cfg['brand_dark'] ?? '#282624' ) ) ?: '#282624';

		$stat_labels_all = array(
			'de' => array( 'chg' => 'Punkteänderung', 'bal' => 'Aktueller Stand', 'val' => 'Einlösewert' ),
			'fr' => array( 'chg' => 'Variation', 'bal' => 'Solde actuel', 'val' => 'Valeur disponible' ),
			'fa' => array( 'chg' => 'تغییر امتیاز', 'bal' => 'موجودی فعلی', 'val' => 'ارزش تخفیف' ),
			'en' => array( 'chg' => 'Points Change', 'bal' => 'Current Balance', 'val' => 'Redeemable Value' ),
		);
		$slbl = $stat_labels_all[ $lang_short ] ?? $stat_labels_all['en'];

		$body_paragraphs = '';
		foreach ( preg_split( "/\r\n|\r|\n/", trim( $body_text ) ) as $line ) {
			$line = trim( (string) $line );
			if ( '' !== $line ) {
				$body_paragraphs .= '<p style="margin:0 0 12px;font-size:15px;line-height:1.65;color:#3f3a34;">' . esc_html( $line ) . '</p>';
			}
		}

		$coupon_block = '';
		if ( '' !== $vars['{coupon_code}'] ) {
			$coupon_block = '<div style="margin:18px 0;padding:16px;border:2px dashed ' . esc_attr( $accent ) . ';border-radius:10px;background:#faf6ef;text-align:center;">'
				. '<div style="font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#78716c;margin-bottom:6px;">' . esc_html( $vars['{coupon_amount}'] ) . '</div>'
				. '<div style="font-size:22px;font-weight:700;letter-spacing:2px;color:' . esc_attr( $dark ) . ';font-family:monospace;">' . esc_html( $vars['{coupon_code}'] ) . '</div>'
				. '</div>';
		}

		$delta_val   = (int) ( $event['points_delta'] ?? 0 );
		$badge_color = $delta_val >= 0 ? '#15803d' : '#b91c1c';
		$inner_html  = '<div dir="' . esc_attr( $dir ) . '" style="text-align:' . esc_attr( $align ) . ';font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Tahoma,Arial,sans-serif;color:#282624;">'
			. '<div style="background:' . esc_attr( $dark ) . ';color:#ffffff;padding:24px 28px;border-radius:14px 14px 0 0;">'
			. '<div style="font-size:12px;letter-spacing:1.2px;text-transform:uppercase;color:#e6c697;font-weight:700;margin-bottom:6px;">' . esc_html( $vars['{site_name}'] ) . '</div>'
			. '<div style="font-size:28px;font-weight:800;line-height:1.2;color:#ffffff;">' . esc_html( $vars['{points_delta}'] ) . ' <span style="font-size:16px;font-weight:500;color:#e6c697;">pts</span></div>'
			. '<div style="margin-top:8px;font-size:13px;color:rgba(255,255,255,0.82);">'
			. esc_html( $vars['{new_balance}'] ) . ' pts · ' . esc_html( $vars['{worth_value}'] )
			. ( '' !== $vars['{tier_name}'] ? ' · ' . esc_html( $vars['{tier_name}'] ) : '' )
			. '</div>'
			. '</div>'
			. '<div style="background:#ffffff;border:1px solid #e7dfd1;border-top:none;border-radius:0 0 14px 14px;padding:26px 28px;">'
			. '<p style="margin:0 0 14px;font-size:16px;font-weight:700;color:' . esc_attr( $dark ) . ';">' . esc_html( $greeting ) . '</p>'
			. $body_paragraphs
			. $coupon_block
			. '<div style="margin:18px 0;padding:14px 16px;background:#faf7f2;border-radius:10px;border:1px solid #ede5d8;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;">'
			. '<div><span style="font-size:12px;color:#78716c;display:block;">' . esc_html( $slbl['chg'] ) . '</span><strong style="font-size:17px;color:' . esc_attr( $badge_color ) . ';">' . esc_html( $vars['{points_delta}'] ) . '</strong></div>'
			. '<div><span style="font-size:12px;color:#78716c;display:block;">' . esc_html( $slbl['bal'] ) . '</span><strong style="font-size:17px;color:' . esc_attr( $dark ) . ';">' . esc_html( $vars['{new_balance}'] ) . ' pts</strong></div>'
			. '<div><span style="font-size:12px;color:#78716c;display:block;">' . esc_html( $slbl['val'] ) . '</span><strong style="font-size:17px;color:' . esc_attr( $accent ) . ';">' . esc_html( $vars['{worth_value}'] ) . '</strong></div>'
			. '</div>'
			. '<div style="margin:24px 0 8px;">'
			. '<a href="' . esc_url( $vars['{shop_url}'] ) . '" style="display:inline-block;padding:12px 22px;background:' . esc_attr( $accent ) . ';color:#ffffff;text-decoration:none;border-radius:999px;font-weight:700;font-size:14px;margin-' . ( $is_rtl ? 'left' : 'right' ) . ':10px;margin-bottom:8px;">' . esc_html( $shop_btn ) . '</a>'
			. '<a href="' . esc_url( $vars['{loyalty_url}'] ) . '" style="display:inline-block;padding:11px 20px;background:' . esc_attr( $dark ) . ';color:#ffffff;text-decoration:none;border-radius:999px;font-weight:600;font-size:13px;margin-bottom:8px;">' . esc_html( $acct_btn ) . '</a>'
			. '</div>'
			. '<p style="margin:20px 0 0;padding-top:16px;border-top:1px solid #efeae1;font-size:12px;color:#78716c;">' . esc_html( $footer ) . '</p>'
			. '</div></div>';

		$email_mode = (string) ( $cfg['email_mode'] ?? 'wsp_html' );
		$from_name  = trim( (string) ( $cfg['from_name'] ?? get_bloginfo( 'name' ) ) );
		$from_email = sanitize_email( (string) ( $cfg['from_email'] ?? '' ) );
		$headers    = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( '' !== $from_email ) {
			$headers[] = 'From: ' . ( '' !== $from_name ? $from_name : get_bloginfo( 'name' ) ) . ' <' . $from_email . '>';
		}

		self::$last_mail_error = '';
		$smtp_cb               = null;
		if ( 'custom_smtp' === $email_mode && '' !== trim( (string) ( $cfg['smtp_host'] ?? '' ) ) ) {
			$smtp_cb = static function ( $phpmailer ) use ( $cfg, $from_email, $from_name ) {
				$phpmailer->isSMTP();
				$phpmailer->Host       = trim( (string) $cfg['smtp_host'] );
				$phpmailer->Port       = max( 1, (int) ( $cfg['smtp_port'] ?? 587 ) );
				$enc                   = (string) ( $cfg['smtp_enc'] ?? 'tls' );
				$phpmailer->SMTPSecure = in_array( $enc, array( 'tls', 'ssl' ), true ) ? $enc : '';
				$s_user                = trim( (string) ( $cfg['smtp_user'] ?? '' ) );
				$s_pass                = (string) ( $cfg['smtp_pass'] ?? '' );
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

		$switched_email_loc = Polylang_Compat::switch_email_locale( $lang_short );
		$sent               = false;
		try {
			if ( 'wc_mailer' === $email_mode && function_exists( 'WC' ) && WC()->mailer() ) {
				$mailer  = WC()->mailer();
				$wrapped = $mailer->wrap_message( $subject, $inner_html );
				$sent    = (bool) $mailer->send( $user->user_email, $subject, $wrapped, $headers, array() );
			} else {
				$full_html = '<!DOCTYPE html><html dir="' . esc_attr( $dir ) . '" lang="' . esc_attr( $lang_short ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
					. '<body dir="' . esc_attr( $dir ) . '" style="margin:0;padding:24px 14px;background:#f4efe6;text-align:' . esc_attr( $align ) . ';">'
					. '<div dir="' . esc_attr( $dir ) . '" style="max-width:600px;margin:0 auto;text-align:' . esc_attr( $align ) . ';">' . $inner_html . '</div>'
					. '</body></html>';
				$sent      = (bool) wp_mail( $user->user_email, $subject, $full_html, $headers );
			}
		} catch ( \Throwable $e ) {
			self::$last_mail_error = $e->getMessage();
			$sent                  = false;
		} finally {
			Polylang_Compat::restore_email_locale( $switched_email_loc );
		}

		if ( null !== $smtp_cb ) {
			remove_action( 'phpmailer_init', $smtp_cb, 999 );
		}

		$status_msg = $sent ? __( 'Delivered to mailer', 'wsp-elementor-product' ) : ( self::$last_mail_error ?: __( 'Mail server rejected or failed', 'wsp-elementor-product' ) );
		self::append_log( 'email', $user->user_email, $lang, (string) ( $event['type'] ?? 'event' ), $sent, $status_msg );

		return array(
			'ok'      => $sent,
			'message' => $status_msg,
		);
	}

	/**
	 * Universal email dispatcher sharing Loyalty_Notifications SMTP, sender identity,
	 * WooCommerce Mailer / Branded HTML wrapper, and delivery log across Second Purchase & Price Drop Alerts.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public static function deliver_custom_email( string $to_email, string $subject, string $inner_html, string $lang = 'en', string $event_label = 'custom' ): array {
		$to_email = sanitize_email( $to_email );
		if ( ! is_email( $to_email ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Invalid recipient email address.', 'wsp-elementor-product' ),
			);
		}

		$cfg        = self::get_config();
		$email_mode = (string) ( $cfg['email_mode'] ?? 'wsp_html' );
		$from_name  = trim( (string) ( $cfg['from_name'] ?? get_bloginfo( 'name' ) ) );
		$from_email = sanitize_email( (string) ( $cfg['from_email'] ?? '' ) );
		$headers    = array( 'Content-Type: text/html; charset=UTF-8' );
		if ( '' !== $from_email ) {
			$headers[] = 'From: ' . ( '' !== $from_name ? $from_name : get_bloginfo( 'name' ) ) . ' <' . $from_email . '>';
		}

		self::$last_mail_error = '';
		$smtp_cb               = null;
		if ( 'custom_smtp' === $email_mode && '' !== trim( (string) ( $cfg['smtp_host'] ?? '' ) ) ) {
			$smtp_cb = static function ( $phpmailer ) use ( $cfg, $from_email, $from_name ) {
				$phpmailer->isSMTP();
				$phpmailer->Host       = trim( (string) $cfg['smtp_host'] );
				$phpmailer->Port       = max( 1, (int) ( $cfg['smtp_port'] ?? 587 ) );
				$enc                   = (string) ( $cfg['smtp_enc'] ?? 'tls' );
				$phpmailer->SMTPSecure = in_array( $enc, array( 'tls', 'ssl' ), true ) ? $enc : '';
				$s_user                = trim( (string) ( $cfg['smtp_user'] ?? '' ) );
				$s_pass                = (string) ( $cfg['smtp_pass'] ?? '' );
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

		$lang_short = Polylang_Compat::clamp_customer_lang( $lang );
		$is_rtl     = in_array( $lang_short, array( 'fa', 'ar', 'he' ), true );
		$dir        = $is_rtl ? 'rtl' : 'ltr';
		$align      = $is_rtl ? 'right' : 'left';
		$switched   = Polylang_Compat::switch_email_locale( $lang_short );

		$sent = false;
		try {
			if ( 'wc_mailer' === $email_mode && function_exists( 'WC' ) && WC()->mailer() ) {
				$mailer  = WC()->mailer();
				$wrapped = $mailer->wrap_message( $subject, $inner_html );
				$sent    = (bool) $mailer->send( $to_email, $subject, $wrapped, $headers, array() );
			} else {
				$full_html = '<!DOCTYPE html><html dir="' . esc_attr( $dir ) . '" lang="' . esc_attr( $lang_short ) . '"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1.0"></head>'
					. '<body dir="' . esc_attr( $dir ) . '" style="margin:0;padding:24px 14px;background:#f4efe6;text-align:' . esc_attr( $align ) . ';">'
					. '<div dir="' . esc_attr( $dir ) . '" style="max-width:600px;margin:0 auto;text-align:' . esc_attr( $align ) . ';">' . $inner_html . '</div>'
					. '</body></html>';
				$sent      = (bool) wp_mail( $to_email, wp_strip_all_tags( $subject ), $full_html, $headers );
			}
		} catch ( \Throwable $e ) {
			self::$last_mail_error = $e->getMessage();
			$sent                  = false;
		} finally {
			Polylang_Compat::restore_email_locale( $switched );
		}

		if ( null !== $smtp_cb ) {
			remove_action( 'phpmailer_init', $smtp_cb, 999 );
		}

		$status_msg = $sent ? __( 'Delivered to mailer', 'wsp-elementor-product' ) : ( self::$last_mail_error ?: __( 'Mail server rejected or failed', 'wsp-elementor-product' ) );
		self::append_log( 'email', $to_email, $lang_short ?: 'en', $event_label, $sent, $status_msg );

		return array(
			'ok'      => $sent,
			'message' => $status_msg,
		);
	}

	/**
	 * Send real SMS through active WordPress SMS plugins, built-in gateways, or Custom Webhook.
	 *
	 * @param string               $phone   Recipient phone number.
	 * @param string               $message SMS message body.
	 * @param string               $lang    Customer language code.
	 * @param array<string, mixed> $event   Event metadata.
	 * @return array{ok: bool, message: string}
	 */
	public static function send_sms( string $phone, string $message, string $lang = 'en', array $event = array() ): array {
		$cfg    = self::get_config();
		$driver = (string) ( $cfg['sms_driver'] ?? 'auto_plugin' );
		$phone  = trim( preg_replace( '/[^\d\+]/', '', $phone ) );
		$ok     = false;
		$detail = '';

		if ( '' === $phone || '' === trim( $message ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Missing recipient phone number or message.', 'wsp-elementor-product' ),
			);
		}

		try {
			// Always allow custom developer hook integration too.
			do_action( 'wsp_loyalty_before_send_sms', $phone, $message, $lang, $event );

			if ( 'auto_plugin' === $driver ) {
				if ( function_exists( 'wp_sms_send' ) ) {
					$res    = wp_sms_send( array( $phone ), $message );
					$ok     = ! is_wp_error( $res ) && false !== $res;
					$detail = is_wp_error( $res ) ? $res->get_error_message() : 'WP SMS plugin';
				} elseif ( function_exists( 'PWooSMS' ) || class_exists( '\WoocommerceIR_SMS_Helper' ) ) {
					if ( class_exists( '\WoocommerceIR_SMS_Helper' ) && method_exists( '\WoocommerceIR_SMS_Helper', 'send_sms' ) ) {
						$res    = \WoocommerceIR_SMS_Helper::send_sms( array( 'post_id' => 0, 'type' => 1, 'mobile' => $phone, 'message' => $message ) );
						$ok     = ! empty( $res );
						$detail = 'Persian WooCommerce SMS';
					}
				} elseif ( function_exists( 'digits_send_sms' ) ) {
					$res    = digits_send_sms( $phone, $message );
					$ok     = (bool) $res;
					$detail = 'Digits SMS';
				} elseif ( has_action( 'wsp_loyalty_send_sms' ) ) {
					do_action( 'wsp_loyalty_send_sms', $phone, $message, $lang, $event );
					$ok     = true;
					$detail = 'Custom WP Action (wsp_loyalty_send_sms)';
				} else {
					$detail = __( 'No supported WordPress SMS plugin (WP SMS / PWooSMS / Digits) detected.', 'wsp-elementor-product' );
				}
			} elseif ( 'twilio' === $driver ) {
				$sid   = trim( (string) ( $cfg['twilio_sid'] ?? '' ) );
				$token = trim( (string) ( $cfg['twilio_token'] ?? '' ) );
				$from  = trim( (string) ( $cfg['twilio_from'] ?? '' ) );
				if ( '' !== $sid && '' !== $token && '' !== $from ) {
					$resp = wp_remote_post(
						'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $sid ) . '/Messages.json',
						array(
							'timeout' => 15,
							'headers' => array(
								'Authorization' => 'Basic ' . base64_encode( $sid . ':' . $token ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
							),
							'body'    => array(
								'From' => $from,
								'To'   => $phone,
								'Body' => $message,
							),
						)
					);
					$code   = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
					$ok     = $code >= 200 && $code < 300;
					$detail = is_wp_error( $resp ) ? $resp->get_error_message() : 'HTTP ' . $code . ': ' . wp_remote_retrieve_body( $resp );
				} else {
					$detail = __( 'Twilio credentials incomplete.', 'wsp-elementor-product' );
				}
			} elseif ( 'kavenegar' === $driver ) {
				$key    = trim( (string) ( $cfg['kavenegar_key'] ?? '' ) );
				$sender = trim( (string) ( $cfg['kavenegar_sender'] ?? '' ) );
				if ( '' !== $key ) {
					$resp = wp_remote_post(
						'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/sms/send.json',
						array(
							'timeout' => 15,
							'body'    => array_filter(
								array(
									'receptor' => $phone,
									'sender'   => $sender,
									'message'  => $message,
								)
							),
						)
					);
					$code   = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
					$ok     = 200 === $code;
					$detail = is_wp_error( $resp ) ? $resp->get_error_message() : 'HTTP ' . $code;
				} else {
					$detail = __( 'Kavenegar API Key missing.', 'wsp-elementor-product' );
				}
			} elseif ( 'ippanel' === $driver ) {
				$key    = trim( (string) ( $cfg['ippanel_key'] ?? '' ) );
				$sender = trim( (string) ( $cfg['ippanel_sender'] ?? '' ) );
				if ( '' !== $key && '' !== $sender ) {
					$resp = wp_remote_post(
						'https://api2.ippanel.com/api/v1/sms/send/webservice/single',
						array(
							'timeout' => 15,
							'headers' => array(
								'apikey'       => $key,
								'Content-Type' => 'application/json',
							),
							'body'    => wp_json_encode(
								array(
									'recipient' => array( $phone ),
									'sender'    => $sender,
									'message'   => $message,
								)
							),
						)
					);
					$code   = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
					$ok     = $code >= 200 && $code < 300;
					$detail = is_wp_error( $resp ) ? $resp->get_error_message() : 'HTTP ' . $code;
				} else {
					$detail = __( 'IPPanel API Key or Sender missing.', 'wsp-elementor-product' );
				}
			} elseif ( 'melipayamak' === $driver ) {
				$mu = trim( (string) ( $cfg['melipayamak_user'] ?? '' ) );
				$mp = (string) ( $cfg['melipayamak_pass'] ?? '' );
				$mf = trim( (string) ( $cfg['melipayamak_from'] ?? '' ) );
				if ( '' !== $mu && '' !== $mp && '' !== $mf ) {
					$resp = wp_remote_post(
						'https://rest.payamak-panel.com/api/SendSMS/SendSMS',
						array(
							'timeout' => 15,
							'headers' => array( 'Content-Type' => 'application/json' ),
							'body'    => wp_json_encode(
								array(
									'username' => $mu,
									'password' => $mp,
									'to'       => $phone,
									'from'     => $mf,
									'text'     => $message,
									'isFlash'  => false,
								)
							),
						)
					);
					$code   = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
					$ok     = $code >= 200 && $code < 300;
					$detail = is_wp_error( $resp ) ? $resp->get_error_message() : 'HTTP ' . $code;
				} else {
					$detail = __( 'Melipayamak credentials incomplete.', 'wsp-elementor-product' );
				}
			} elseif ( 'webhook' === $driver ) {
				$url = esc_url_raw( (string) ( $cfg['webhook_url'] ?? '' ) );
				if ( '' !== $url ) {
					$method = strtoupper( (string) ( $cfg['webhook_method'] ?? 'POST' ) );
					$h_name = trim( (string) ( $cfg['webhook_header_name'] ?? '' ) );
					$h_val  = trim( (string) ( $cfg['webhook_header_val'] ?? '' ) );
					$rep    = array(
						'{phone}'   => $phone,
						'{message}' => $message,
						'{lang}'    => $lang,
						'{points}'  => (string) ( $event['points_delta'] ?? 0 ),
						'{balance}' => (string) ( $event['new_balance'] ?? 0 ),
					);
					$url_final = strtr( $url, array_map( 'rawurlencode', $rep ) );
					$req_args  = array(
						'timeout' => 15,
						'headers' => array( 'Content-Type' => 'application/json' ),
					);
					if ( '' !== $h_name && '' !== $h_val ) {
						$req_args['headers'][ $h_name ] = $h_val;
					}
					if ( 'GET' === $method ) {
						$resp = wp_remote_get( $url_final, $req_args );
					} else {
						$raw_body = (string) ( $cfg['webhook_body'] ?? '{"to":"{phone}","message":"{message}"}' );
						$json_rep = array();
						foreach ( $rep as $rk => $rv ) {
							$json_rep[ $rk ] = trim( (string) wp_json_encode( $rv ), '"' );
						}
						$req_args['body'] = strtr( $raw_body, $json_rep );
						$resp             = wp_remote_post( $url_final, $req_args );
					}
					$code   = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
					$ok     = $code >= 200 && $code < 300;
					$detail = is_wp_error( $resp ) ? $resp->get_error_message() : 'Webhook HTTP ' . $code;
				} else {
					$detail = __( 'Webhook URL missing.', 'wsp-elementor-product' );
				}
			}
		} catch ( \Throwable $e ) {
			$ok     = false;
			$detail = $e->getMessage();
		}

		$clean_detail = function_exists( 'mb_substr' ) ? mb_substr( wp_strip_all_tags( $detail ), 0, 140 ) : substr( wp_strip_all_tags( $detail ), 0, 140 );
		self::append_log( 'sms', $phone, $lang, (string) ( $event['type'] ?? 'event' ), $ok, $clean_detail );

		return array(
			'ok'      => $ok,
			'message' => $clean_detail,
		);
	}

	/**
	 * Append delivery status entry into non-autoloaded rolling log (last 40).
	 */
	private static function append_log( string $channel, string $recipient, string $lang, string $event, bool $ok, string $detail ): void {
		$log = get_option( self::LOG_OPTION, array() );
		if ( ! is_array( $log ) ) {
			$log = array();
		}
		array_unshift(
			$log,
			array(
				'time'      => current_time( 'mysql' ),
				'channel'   => $channel,
				'recipient' => $recipient,
				'lang'      => $lang,
				'event'     => $event,
				'ok'        => $ok,
				'detail'    => $detail,
			)
		);
		$log = array_slice( $log, 0, 40 );
		update_option( self::LOG_OPTION, $log, false );
	}

	/**
	 * Handle saving Admin Notification settings.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$old = self::get_config();

		$email_global_in = isset( $_POST['email_global'] ) && is_array( $_POST['email_global'] ) ? wp_unslash( $_POST['email_global'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$email_global    = array();
		foreach ( $email_global_in as $lc => $fields ) {
			if ( ! is_array( $fields ) ) {
				continue;
			}
			$sl = sanitize_key( (string) $lc );
			foreach ( array( 'greeting', 'shop_btn', 'account_btn', 'footer' ) as $fk ) {
				$email_global[ $sl ][ $fk ] = sanitize_text_field( (string) ( $fields[ $fk ] ?? '' ) );
			}
		}

		$email_events_in = isset( $_POST['email_events'] ) && is_array( $_POST['email_events'] ) ? wp_unslash( $_POST['email_events'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$email_events    = array();
		foreach ( array_keys( self::get_event_catalog() ) as $ev ) {
			if ( isset( $email_events_in[ $ev ] ) && is_array( $email_events_in[ $ev ] ) ) {
				foreach ( $email_events_in[ $ev ] as $lc => $fields ) {
					if ( ! is_array( $fields ) ) {
						continue;
					}
					$sl = sanitize_key( (string) $lc );
					$email_events[ $ev ][ $sl ] = array(
						'subject' => sanitize_text_field( (string) ( $fields['subject'] ?? '' ) ),
						'body'    => sanitize_textarea_field( (string) ( $fields['body'] ?? '' ) ),
					);
				}
			}
		}

		$sms_tpl_in = isset( $_POST['sms_templates'] ) && is_array( $_POST['sms_templates'] ) ? wp_unslash( $_POST['sms_templates'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$sms_tpl    = array();
		foreach ( $sms_tpl_in as $lc => $val ) {
			$sms_tpl[ sanitize_key( (string) $lc ) ] = sanitize_textarea_field( (string) $val );
		}

		$smtp_pass = isset( $_POST['smtp_pass'] ) ? (string) wp_unslash( $_POST['smtp_pass'] ) : ''; // phpcs:ignore WordPress.Security.InputNotSanitized
		if ( '__KEEP__' === $smtp_pass ) {
			$smtp_pass = (string) ( $old['smtp_pass'] ?? '' );
		}
		$m_pass = isset( $_POST['melipayamak_pass'] ) ? (string) wp_unslash( $_POST['melipayamak_pass'] ) : ''; // phpcs:ignore WordPress.Security.InputNotSanitized
		if ( '__KEEP__' === $m_pass ) {
			$m_pass = (string) ( $old['melipayamak_pass'] ?? '' );
		}

		$new_cfg = array(
			'enable_email'          => ! empty( $_POST['enable_email'] ) ? 'yes' : 'no',
			'email_mode'            => in_array( (string) ( $_POST['email_mode'] ?? 'wsp_html' ), array( 'wsp_html', 'wc_mailer', 'custom_smtp' ), true ) ? (string) wp_unslash( $_POST['email_mode'] ) : 'wsp_html',
			'from_name'             => sanitize_text_field( (string) wp_unslash( $_POST['from_name'] ?? get_bloginfo( 'name' ) ) ),
			'from_email'            => sanitize_email( (string) wp_unslash( $_POST['from_email'] ?? '' ) ),
			'brand_accent'          => sanitize_hex_color( (string) wp_unslash( $_POST['brand_accent'] ?? '#ad8348' ) ) ?: '#ad8348',
			'brand_dark'            => sanitize_hex_color( (string) wp_unslash( $_POST['brand_dark'] ?? '#282624' ) ) ?: '#282624',
			'email_on_order_earn'   => ! empty( $_POST['email_on_order_earn'] ) ? 'yes' : 'no',
			'email_on_signup'       => ! empty( $_POST['email_on_signup'] ) ? 'yes' : 'no',
			'email_on_review'       => ! empty( $_POST['email_on_review'] ) ? 'yes' : 'no',
			'email_on_admin_adjust' => ! empty( $_POST['email_on_admin_adjust'] ) ? 'yes' : 'no',
			'email_on_redeem'       => ! empty( $_POST['email_on_redeem'] ) ? 'yes' : 'no',
			'email_on_clawback'     => ! empty( $_POST['email_on_clawback'] ) ? 'yes' : 'no',
			'email_on_tier_upgrade' => ! empty( $_POST['email_on_tier_upgrade'] ) ? 'yes' : 'no',
			'email_on_referral'     => ! empty( $_POST['email_on_referral'] ) ? 'yes' : 'no',
			'email_on_birthday'     => ! empty( $_POST['email_on_birthday'] ) ? 'yes' : 'no',
			'email_on_expiry_warn'  => ! empty( $_POST['email_on_expiry_warn'] ) ? 'yes' : 'no',
			'smtp_host'             => sanitize_text_field( (string) wp_unslash( $_POST['smtp_host'] ?? '' ) ),
			'smtp_port'             => max( 1, absint( $_POST['smtp_port'] ?? 587 ) ),
			'smtp_enc'              => in_array( (string) ( $_POST['smtp_enc'] ?? 'tls' ), array( 'tls', 'ssl', 'none' ), true ) ? (string) wp_unslash( $_POST['smtp_enc'] ) : 'tls',
			'smtp_user'             => sanitize_text_field( (string) wp_unslash( $_POST['smtp_user'] ?? '' ) ),
			'smtp_pass'             => $smtp_pass,
			'email_global'          => $email_global,
			'email_events'          => $email_events,
			'enable_sms'            => ! empty( $_POST['enable_sms'] ) ? 'yes' : 'no',
			'sms_driver'            => sanitize_key( (string) wp_unslash( $_POST['sms_driver'] ?? 'auto_plugin' ) ),
			'sms_on_order_earn'     => ! empty( $_POST['sms_on_order_earn'] ) ? 'yes' : 'no',
			'sms_on_signup'         => ! empty( $_POST['sms_on_signup'] ) ? 'yes' : 'no',
			'sms_on_review'         => ! empty( $_POST['sms_on_review'] ) ? 'yes' : 'no',
			'sms_on_admin_adjust'   => ! empty( $_POST['sms_on_admin_adjust'] ) ? 'yes' : 'no',
			'sms_on_redeem'         => ! empty( $_POST['sms_on_redeem'] ) ? 'yes' : 'no',
			'sms_on_clawback'       => ! empty( $_POST['sms_on_clawback'] ) ? 'yes' : 'no',
			'sms_on_tier_upgrade'   => ! empty( $_POST['sms_on_tier_upgrade'] ) ? 'yes' : 'no',
			'sms_on_referral'       => ! empty( $_POST['sms_on_referral'] ) ? 'yes' : 'no',
			'sms_on_birthday'       => ! empty( $_POST['sms_on_birthday'] ) ? 'yes' : 'no',
			'sms_on_expiry_warn'    => ! empty( $_POST['sms_on_expiry_warn'] ) ? 'yes' : 'no',
			'twilio_sid'            => sanitize_text_field( (string) wp_unslash( $_POST['twilio_sid'] ?? '' ) ),
			'twilio_token'          => sanitize_text_field( (string) wp_unslash( $_POST['twilio_token'] ?? '' ) ),
			'twilio_from'           => sanitize_text_field( (string) wp_unslash( $_POST['twilio_from'] ?? '' ) ),
			'kavenegar_key'         => sanitize_text_field( (string) wp_unslash( $_POST['kavenegar_key'] ?? '' ) ),
			'kavenegar_sender'      => sanitize_text_field( (string) wp_unslash( $_POST['kavenegar_sender'] ?? '' ) ),
			'ippanel_key'           => sanitize_text_field( (string) wp_unslash( $_POST['ippanel_key'] ?? '' ) ),
			'ippanel_sender'        => sanitize_text_field( (string) wp_unslash( $_POST['ippanel_sender'] ?? '' ) ),
			'melipayamak_user'      => sanitize_text_field( (string) wp_unslash( $_POST['melipayamak_user'] ?? '' ) ),
			'melipayamak_pass'      => $m_pass,
			'melipayamak_from'      => sanitize_text_field( (string) wp_unslash( $_POST['melipayamak_from'] ?? '' ) ),
			'webhook_url'           => esc_url_raw( (string) wp_unslash( $_POST['webhook_url'] ?? '' ) ),
			'webhook_method'        => 'GET' === strtoupper( (string) ( $_POST['webhook_method'] ?? 'POST' ) ) ? 'GET' : 'POST',
			'webhook_header_name'   => sanitize_text_field( (string) wp_unslash( $_POST['webhook_header_name'] ?? '' ) ),
			'webhook_header_val'    => sanitize_text_field( (string) wp_unslash( $_POST['webhook_header_val'] ?? '' ) ),
			'webhook_body'          => sanitize_textarea_field( (string) wp_unslash( $_POST['webhook_body'] ?? '' ) ),
			'sms_templates'         => $sms_tpl,
		);

		self::save_config( $new_cfg );

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . Loyalty_Points::MENU_SLUG . '&tab=notifications&wsp_notif_saved=1' )
		);
		exit;
	}

	/**
	 * Handle sending a live Test Email or Test SMS in any active Polylang language.
	 */
	public static function handle_admin_test(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_TEST );

		$test_kind   = isset( $_POST['test_kind'] ) ? sanitize_key( wp_unslash( $_POST['test_kind'] ) ) : 'email';
		$test_lang   = isset( $_POST['test_lang'] ) ? self::normalize_lang( sanitize_key( wp_unslash( $_POST['test_lang'] ) ) ) : 'en';
		$test_event  = isset( $_POST['test_event'] ) ? sanitize_key( wp_unslash( $_POST['test_event'] ) ) : 'order_earn';
		$test_email  = isset( $_POST['test_email'] ) ? sanitize_email( wp_unslash( $_POST['test_email'] ) ) : '';
		$test_phone  = isset( $_POST['test_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['test_phone'] ) ) : '';
		$test_reason = isset( $_POST['test_reason'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['test_reason'] ) ) ) : '';

		$cur_user = wp_get_current_user();
		$fake_usr = clone $cur_user;
		if ( '' !== $test_email && is_email( $test_email ) ) {
			$fake_usr->user_email = $test_email;
		}
		$event = array(
			'type'            => $test_event,
			'points_delta'    => 150,
			'new_balance'     => 650,
			'reason'          => $test_reason,
			'coupon_code'     => 'LKD-PTS-TEST99',
			'coupon_amount'   => 15.0,
			'tier_name'       => 'Gold',
			'tier_multiplier' => '1.5',
			'expiry_date'     => date_i18n( get_option( 'date_format' ), strtotime( '+14 days' ) ),
		);

		$switched      = false;
		$target_locale = self::lang_to_locale( $test_lang );
		if ( function_exists( 'switch_to_locale' ) && $target_locale !== determine_locale() ) {
			$switched = switch_to_locale( $target_locale );
			Polylang_Compat::maybe_reload_domain();
		}

		$vars = self::build_placeholders( $fake_usr, $event, $test_lang );
		$tpls = self::resolve_templates( $test_lang, $test_event );

		if ( 'sms' === $test_kind ) {
			$res = self::send_sms( $test_phone, self::render_clean_template_text( $tpls['sms'], $vars ), $test_lang, $event );
		} else {
			$res = self::send_loyalty_email( $fake_usr, $event, $test_lang, $tpls, $vars );
		}

		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
			Polylang_Compat::maybe_reload_domain();
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'        => Loyalty_Points::MENU_SLUG,
					'tab'         => 'notifications',
					'wsp_test'    => $res['ok'] ? '1' : '0',
					'wsp_testmsg' => rawurlencode( (string) $res['message'] ),
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Handle admin override of a specific customer's preferred language from Customers Manager.
	 */
	public static function handle_admin_user_lang_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_USER_LANG );

		$uid        = absint( $_POST['user_id'] ?? 0 );
		$lang       = self::normalize_lang( sanitize_key( wp_unslash( $_POST['user_lang'] ?? '' ) ) );
		$ph         = isset( $_POST['user_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['user_phone'] ) ) : '';
		$return_tab = isset( $_POST['return_tab'] ) && in_array( sanitize_key( wp_unslash( $_POST['return_tab'] ) ), array( 'customers', 'awarded' ), true )
			? sanitize_key( wp_unslash( $_POST['return_tab'] ) )
			: 'customers';

		if ( $uid > 0 ) {
			if ( '' !== $lang ) {
				update_user_meta( $uid, self::META_USER_LANG, $lang );
				update_user_meta( $uid, self::META_LANG_SRC, 'admin' );
			}
			if ( isset( $_POST['user_phone'] ) ) {
				update_user_meta( $uid, 'billing_phone', $ph );
			}
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => Loyalty_Points::MENU_SLUG,
					'tab'            => $return_tab,
					'expanded'       => (string) $uid,
					'wsp_lang_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Detect active WordPress Mail & SMS plugins on the site so admin has live confirmation.
	 *
	 * @return array<string, array{label: string, active: bool}>
	 */
	public static function detect_site_plugins(): array {
		return array(
			'wpmailsmtp' => array(
				'label'  => 'WP Mail SMTP',
				'active' => defined( 'WPMS_PLUGIN_VER' ) || class_exists( 'WPMailSMTP\\Core' ),
			),
			'fluentsmtp' => array(
				'label'  => 'FluentSMTP',
				'active' => defined( 'FLUENTMAIL' ) || function_exists( 'fluentMailApi' ),
			),
			'postsmtp'   => array(
				'label'  => 'Post SMTP',
				'active' => class_exists( 'Postman' ) || defined( 'POST_SMTP_VER' ),
			),
			'wpsms'      => array(
				'label'  => 'WP SMS',
				'active' => function_exists( 'wp_sms_send' ) || defined( 'WP_SMS_VERSION' ),
			),
			'pwoosms'    => array(
				'label'  => 'Persian WooCommerce SMS',
				'active' => function_exists( 'PWooSMS' ) || class_exists( '\WoocommerceIR_SMS_Helper' ),
			),
			'digits'     => array(
				'label'  => 'Digits OTP / SMS',
				'active' => function_exists( 'digits_send_sms' ) || defined( 'DIGITS_VERSION' ),
			),
		);
	}

	/**
	 * Render Admin Tab 4: Emails & SMS Notifications Manager (Multilingual Polylang Templates).
	 */
	public static function render_notifications_tab(): void {
		$cfg      = self::get_config();
		$langs    = Polylang_Compat::get_active_languages();
		$events   = self::get_event_catalog();
		$detected = self::detect_site_plugins();
		$log      = get_option( self::LOG_OPTION, array() );
		$cur_user = wp_get_current_user();

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['wsp_test'] ) ) {
			$ok  = ( '1' === $_GET['wsp_test'] );
			$msg = isset( $_GET['wsp_testmsg'] ) ? sanitize_text_field( wp_unslash( $_GET['wsp_testmsg'] ) ) : '';
			echo '<div class="wsp-hub-notice ' . ( $ok ? 'is-success' : 'is-error' ) . '">'
				. esc_html( ( $ok ? __( 'Test notification sent successfully: ', 'wsp-elementor-product' ) : __( 'Test notification failed: ', 'wsp-elementor-product' ) ) . $msg )
				. '</div>';
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		?>
		<section class="wsp-hub-card">
			<div class="wsp-hub-card-head">
				<div>
					<h2><?php esc_html_e( 'Connected Site Mail, SMS & Multilingual Systems', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Every customer’s registration & checkout language is tracked automatically so emails and SMS messages always go out in the shopper’s exact Polylang language with localized Shop links.', 'wsp-elementor-product' ); ?></p>
				</div>
				<span class="wsp-hub-status-pill is-ready">
					<?php echo Polylang_Compat::is_polylang_active() ? esc_html__( 'Polylang Auto-Language Active', 'wsp-elementor-product' ) : esc_html__( 'Multi-Language Ready', 'wsp-elementor-product' ); ?>
				</span>
			</div>
			<div style="display:flex;gap:8px;flex-wrap:wrap;">
				<?php foreach ( $detected as $dp ) : ?>
					<span class="wsp-hub-badge <?php echo $dp['active'] ? 'is-gold' : ''; ?>" style="padding:5px 11px;font-size:12px;">
						<?php echo $dp['active'] ? '✓ ' : '○ '; ?><?php echo esc_html( $dp['label'] ); ?>
						<?php echo $dp['active'] ? esc_html__( '(Detected)', 'wsp-elementor-product' ) : esc_html__( '(Optional)', 'wsp-elementor-product' ); ?>
					</span>
				<?php endforeach; ?>
			</div>
		</section>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
			<?php wp_nonce_field( self::NONCE_SAVE ); ?>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( '1. Email Delivery Engine & Trigger Events', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Works natively with WP Mail SMTP, FluentSMTP, Post SMTP, WooCommerce Mailer, or built-in SMTP.', 'wsp-elementor-product' ); ?></p>
					</div>
					<label class="wsp-toggle">
						<input type="checkbox" name="enable_email" value="1" <?php checked( 'yes' === ( $cfg['enable_email'] ?? 'yes' ) ); ?> />
						<span class="wsp-toggle-track"></span>
					</label>
				</div>

				<div class="wsp-hub-settings-grid">
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'Email Delivery Method', 'wsp-elementor-product' ); ?></label>
						<select name="email_mode" data-wsp-notif-email-mode>
							<option value="wsp_html" <?php selected( $cfg['email_mode'] ?? 'wsp_html', 'wsp_html' ); ?>><?php esc_html_e( 'Luxury HTML Template via WordPress / Active SMTP Plugin (Recommended)', 'wsp-elementor-product' ); ?></option>
							<option value="wc_mailer" <?php selected( $cfg['email_mode'] ?? 'wsp_html', 'wc_mailer' ); ?>><?php esc_html_e( 'WooCommerce Native Email Template Wrapper (WC()->mailer)', 'wsp-elementor-product' ); ?></option>
							<option value="custom_smtp" <?php selected( $cfg['email_mode'] ?? 'wsp_html', 'custom_smtp' ); ?>><?php esc_html_e( 'Built-in SMTP Server Override (If no SMTP plugin installed)', 'wsp-elementor-product' ); ?></option>
						</select>
					</div>
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'From Name', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="from_name" value="<?php echo esc_attr( (string) ( $cfg['from_name'] ?? get_bloginfo( 'name' ) ) ); ?>" />
					</div>
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'From Email Address', 'wsp-elementor-product' ); ?></label>
						<input type="email" name="from_email" value="<?php echo esc_attr( (string) ( $cfg['from_email'] ?? '' ) ); ?>" />
					</div>
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'Email Brand Colors (Accent / Dark)', 'wsp-elementor-product' ); ?></label>
						<div style="display:flex;gap:10px;align-items:center;">
							<input type="color" name="brand_accent" value="<?php echo esc_attr( (string) ( $cfg['brand_accent'] ?? '#ad8348' ) ); ?>" />
							<input type="color" name="brand_dark" value="<?php echo esc_attr( (string) ( $cfg['brand_dark'] ?? '#282624' ) ); ?>" />
						</div>
					</div>
				</div>

				<div class="wsp-hub-settings-grid" style="margin-top:14px;padding:14px;background:#faf8f4;border:1px solid #e5dfd5;border-radius:10px;" data-wsp-smtp-box <?php echo 'custom_smtp' === ( $cfg['email_mode'] ?? '' ) ? '' : 'hidden'; ?>>
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'SMTP Host', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="smtp_host" value="<?php echo esc_attr( (string) ( $cfg['smtp_host'] ?? '' ) ); ?>" placeholder="smtp.example.com" />
					</div>
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'SMTP Port & Encryption', 'wsp-elementor-product' ); ?></label>
						<div style="display:flex;gap:8px;">
							<input type="number" name="smtp_port" value="<?php echo absint( $cfg['smtp_port'] ?? 587 ); ?>" style="max-width:90px;" />
							<select name="smtp_enc">
								<option value="tls" <?php selected( $cfg['smtp_enc'] ?? 'tls', 'tls' ); ?>>TLS</option>
								<option value="ssl" <?php selected( $cfg['smtp_enc'] ?? 'tls', 'ssl' ); ?>>SSL</option>
								<option value="none" <?php selected( $cfg['smtp_enc'] ?? 'tls', 'none' ); ?>>None</option>
							</select>
						</div>
					</div>
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'SMTP Username', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="smtp_user" value="<?php echo esc_attr( (string) ( $cfg['smtp_user'] ?? '' ) ); ?>" autocomplete="off" />
					</div>
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'SMTP Password', 'wsp-elementor-product' ); ?></label>
						<input type="password" name="smtp_pass" value="<?php echo '' !== (string) ( $cfg['smtp_pass'] ?? '' ) ? '__KEEP__' : ''; ?>" autocomplete="new-password" />
					</div>
				</div>

				<div class="wsp-lp-toggles-grid" style="margin-top:16px;">
					<?php foreach ( $events as $ev_k => $ev_meta ) : ?>
						<label class="wsp-lp-switch-row">
							<span><strong><?php echo esc_html( $ev_meta['label'] ); ?></strong></span>
							<span class="wsp-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $ev_meta['toggle'] ); ?>" value="1" <?php checked( 'yes' === ( $cfg[ $ev_meta['toggle'] ] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			</section>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( '2. Multilingual Email Texts per Active Polylang Language', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Customize subjects, messages, buttons & footers for every active Polylang language. Leave any field blank to use the smart built-in translation.', 'wsp-elementor-product' ); ?></p>
					</div>
				</div>

				<div style="margin-bottom:14px;padding:10px 14px;background:#faf6ef;border:1px solid #e5d2b2;border-radius:8px;font-size:12px;">
					<strong><?php esc_html_e( 'Available Smart Placeholders:', 'wsp-elementor-product' ); ?></strong>
					<code>{first_name}</code> <code>{customer_name}</code> <code>{points_delta}</code> <code>{points_abs}</code> <code>{new_balance}</code> <code>{worth_value}</code> <code>{reason}</code> <code>{tier_name}</code> <code>{tier_multiplier}</code> <code>{expiry_date}</code> <code>{coupon_code}</code> <code>{coupon_amount}</code> <code>{shop_url}</code> <code>{loyalty_url}</code> <code>{site_name}</code>
				</div>

				<div class="wsp-lp-subtabs" style="margin-top:0;" data-wsp-lang-tabs>
					<?php foreach ( $langs as $idx => $lc ) : ?>
						<button type="button" class="wsp-lp-subtab <?php echo 0 === $idx ? 'is-active' : ''; ?>" data-wsp-lang-tab="<?php echo esc_attr( $lc ); ?>">
							<?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?>
						</button>
					<?php endforeach; ?>
				</div>

				<?php foreach ( $langs as $idx => $lc ) : ?>
					<?php
					$is_rtl = in_array( $lc, array( 'fa', 'ar', 'he' ), true );
					$dir_at = $is_rtl ? 'dir="rtl"' : '';
					$def_l  = self::get_builtin_templates( $lc );
					$g_cur  = $cfg['email_global'][ $lc ] ?? array();
					?>
					<div class="wsp-notif-lang-pane" data-wsp-lang-pane="<?php echo esc_attr( $lc ); ?>" <?php echo 0 === $idx ? '' : 'hidden'; ?>>
						<div class="wsp-hub-settings-grid" style="margin-bottom:16px;">
							<div class="wsp-hub-field">
								<label><?php esc_html_e( 'Greeting Line', 'wsp-elementor-product' ); ?></label>
								<input type="text" <?php echo $dir_at; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> name="email_global[<?php echo esc_attr( $lc ); ?>][greeting]" value="<?php echo esc_attr( (string) ( $g_cur['greeting'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $def_l['global']['greeting'] ); ?>" />
							</div>
							<div class="wsp-hub-field">
								<label><?php esc_html_e( 'Shop Link Button Text ({shop_url})', 'wsp-elementor-product' ); ?></label>
								<input type="text" <?php echo $dir_at; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> name="email_global[<?php echo esc_attr( $lc ); ?>][shop_btn]" value="<?php echo esc_attr( (string) ( $g_cur['shop_btn'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $def_l['global']['shop_btn'] ); ?>" />
							</div>
							<div class="wsp-hub-field">
								<label><?php esc_html_e( 'My Points Button Text ({loyalty_url})', 'wsp-elementor-product' ); ?></label>
								<input type="text" <?php echo $dir_at; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> name="email_global[<?php echo esc_attr( $lc ); ?>][account_btn]" value="<?php echo esc_attr( (string) ( $g_cur['account_btn'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $def_l['global']['account_btn'] ); ?>" />
							</div>
							<div class="wsp-hub-field">
								<label><?php esc_html_e( 'Email Footer Text', 'wsp-elementor-product' ); ?></label>
								<input type="text" <?php echo $dir_at; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> name="email_global[<?php echo esc_attr( $lc ); ?>][footer]" value="<?php echo esc_attr( (string) ( $g_cur['footer'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $def_l['global']['footer'] ); ?>" />
							</div>
						</div>

						<div class="wsp-i18n-matrix-scroll">
							<table class="widefat striped wsp-i18n-matrix-table">
								<thead>
									<tr>
										<th style="width:220px;"><?php esc_html_e( 'Event Trigger', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'Email Subject', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'Email Message Body', 'wsp-elementor-product' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $events as $ev_k => $ev_meta ) : ?>
										<?php
										$ev_cur = $cfg['email_events'][ $ev_k ][ $lc ] ?? array();
										$ev_def = $def_l['events'][ $ev_k ] ?? array( 'subject' => '', 'body' => '' );
										?>
										<tr>
											<td><strong><?php echo esc_html( $ev_meta['label'] ); ?></strong></td>
											<td>
												<input type="text" <?php echo $dir_at; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> name="email_events[<?php echo esc_attr( $ev_k ); ?>][<?php echo esc_attr( $lc ); ?>][subject]" value="<?php echo esc_attr( (string) ( $ev_cur['subject'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $ev_def['subject'] ); ?>" />
											</td>
											<td>
												<textarea rows="3" style="width:100%;" <?php echo $dir_at; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> name="email_events[<?php echo esc_attr( $ev_k ); ?>][<?php echo esc_attr( $lc ); ?>][body]" placeholder="<?php echo esc_attr( $ev_def['body'] ); ?>"><?php echo esc_textarea( (string) ( $ev_cur['body'] ?? '' ) ); ?></textarea>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>

						<div class="wsp-hub-field" style="margin-top:14px;">
							<label><?php echo esc_html( sprintf( __( 'SMS Message Template (%s)', 'wsp-elementor-product' ), Polylang_Compat::get_language_display( $lc ) ) ); ?></label>
							<input type="text" <?php echo $dir_at; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?> name="sms_templates[<?php echo esc_attr( $lc ); ?>]" value="<?php echo esc_attr( (string) ( $cfg['sms_templates'][ $lc ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( $def_l['sms'] ); ?>" />
						</div>
					</div>
				<?php endforeach; ?>
			</section>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( '3. SMS Gateway & External Plugin Integration', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Connect automatically to your active WordPress SMS plugin (WP SMS, Persian WooCommerce SMS, Digits) OR connect directly to Twilio, Kavenegar, IPPanel/FarazSMS, Melipayamak, or any REST Webhook.', 'wsp-elementor-product' ); ?></p>
					</div>
					<label class="wsp-toggle">
						<input type="checkbox" name="enable_sms" value="1" <?php checked( 'yes' === ( $cfg['enable_sms'] ?? 'no' ) ); ?> />
						<span class="wsp-toggle-track"></span>
					</label>
				</div>

				<div class="wsp-hub-settings-grid">
					<div class="wsp-hub-field">
						<label><?php esc_html_e( 'SMS Provider / Mode', 'wsp-elementor-product' ); ?></label>
						<select name="sms_driver" data-wsp-sms-driver>
							<option value="auto_plugin" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'auto_plugin' ); ?>><?php esc_html_e( 'Auto-Connect Active WordPress SMS Plugin (WP SMS / PWooSMS / Digits)', 'wsp-elementor-product' ); ?></option>
							<option value="twilio" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'twilio' ); ?>><?php esc_html_e( 'Twilio REST API (International)', 'wsp-elementor-product' ); ?></option>
							<option value="kavenegar" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'kavenegar' ); ?>><?php esc_html_e( 'Kavenegar REST API (کاوه نگار)', 'wsp-elementor-product' ); ?></option>
							<option value="ippanel" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'ippanel' ); ?>><?php esc_html_e( 'IPPanel / FarazSMS REST API (فراز اس‌ام‌اس)', 'wsp-elementor-product' ); ?></option>
							<option value="melipayamak" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'melipayamak' ); ?>><?php esc_html_e( 'Melipayamak REST API (ملی پیامک)', 'wsp-elementor-product' ); ?></option>
							<option value="webhook" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'webhook' ); ?>><?php esc_html_e( 'Custom REST / JSON Webhook (Any SMS / WhatsApp / CRM API)', 'wsp-elementor-product' ); ?></option>
						</select>
					</div>
				</div>

				<div class="wsp-hub-settings-grid wsp-sms-cred-group" data-wsp-sms-fields="twilio" <?php echo 'twilio' === ( $cfg['sms_driver'] ?? '' ) ? '' : 'hidden'; ?> style="margin-top:12px;">
					<div class="wsp-hub-field"><label>Account SID</label><input type="text" name="twilio_sid" value="<?php echo esc_attr( (string) ( $cfg['twilio_sid'] ?? '' ) ); ?>" /></div>
					<div class="wsp-hub-field"><label>Auth Token</label><input type="password" name="twilio_token" value="<?php echo esc_attr( (string) ( $cfg['twilio_token'] ?? '' ) ); ?>" /></div>
					<div class="wsp-hub-field"><label>From Number</label><input type="text" name="twilio_from" value="<?php echo esc_attr( (string) ( $cfg['twilio_from'] ?? '' ) ); ?>" placeholder="+1..." /></div>
				</div>

				<div class="wsp-hub-settings-grid wsp-sms-cred-group" data-wsp-sms-fields="kavenegar" <?php echo 'kavenegar' === ( $cfg['sms_driver'] ?? '' ) ? '' : 'hidden'; ?> style="margin-top:12px;">
					<div class="wsp-hub-field"><label>Kavenegar API Key</label><input type="text" name="kavenegar_key" value="<?php echo esc_attr( (string) ( $cfg['kavenegar_key'] ?? '' ) ); ?>" /></div>
					<div class="wsp-hub-field"><label>Sender Line (Optional)</label><input type="text" name="kavenegar_sender" value="<?php echo esc_attr( (string) ( $cfg['kavenegar_sender'] ?? '' ) ); ?>" /></div>
				</div>

				<div class="wsp-hub-settings-grid wsp-sms-cred-group" data-wsp-sms-fields="ippanel" <?php echo 'ippanel' === ( $cfg['sms_driver'] ?? '' ) ? '' : 'hidden'; ?> style="margin-top:12px;">
					<div class="wsp-hub-field"><label>IPPanel API Key</label><input type="text" name="ippanel_key" value="<?php echo esc_attr( (string) ( $cfg['ippanel_key'] ?? '' ) ); ?>" /></div>
					<div class="wsp-hub-field"><label>Sender Number</label><input type="text" name="ippanel_sender" value="<?php echo esc_attr( (string) ( $cfg['ippanel_sender'] ?? '' ) ); ?>" placeholder="+983000..." /></div>
				</div>

				<div class="wsp-hub-settings-grid wsp-sms-cred-group" data-wsp-sms-fields="melipayamak" <?php echo 'melipayamak' === ( $cfg['sms_driver'] ?? '' ) ? '' : 'hidden'; ?> style="margin-top:12px;">
					<div class="wsp-hub-field"><label>Username</label><input type="text" name="melipayamak_user" value="<?php echo esc_attr( (string) ( $cfg['melipayamak_user'] ?? '' ) ); ?>" /></div>
					<div class="wsp-hub-field"><label>Password</label><input type="password" name="melipayamak_pass" value="<?php echo '' !== (string) ( $cfg['melipayamak_pass'] ?? '' ) ? '__KEEP__' : ''; ?>" /></div>
					<div class="wsp-hub-field"><label>From Number</label><input type="text" name="melipayamak_from" value="<?php echo esc_attr( (string) ( $cfg['melipayamak_from'] ?? '' ) ); ?>" /></div>
				</div>

				<div class="wsp-hub-settings-grid wsp-sms-cred-group" data-wsp-sms-fields="webhook" <?php echo 'webhook' === ( $cfg['sms_driver'] ?? '' ) ? '' : 'hidden'; ?> style="margin-top:12px;">
					<div class="wsp-hub-field"><label>Endpoint URL</label><input type="url" name="webhook_url" value="<?php echo esc_attr( (string) ( $cfg['webhook_url'] ?? '' ) ); ?>" placeholder="https://api.provider.com/sms" /></div>
					<div class="wsp-hub-field"><label>HTTP Method</label><select name="webhook_method"><option value="POST" <?php selected( $cfg['webhook_method'] ?? 'POST', 'POST' ); ?>>POST (JSON)</option><option value="GET" <?php selected( $cfg['webhook_method'] ?? 'POST', 'GET' ); ?>>GET (Query Params)</option></select></div>
					<div class="wsp-hub-field"><label>Auth Header Name</label><input type="text" name="webhook_header_name" value="<?php echo esc_attr( (string) ( $cfg['webhook_header_name'] ?? 'Authorization' ) ); ?>" /></div>
					<div class="wsp-hub-field"><label>Auth Header Value</label><input type="text" name="webhook_header_val" value="<?php echo esc_attr( (string) ( $cfg['webhook_header_val'] ?? '' ) ); ?>" placeholder="Bearer ..." /></div>
					<div class="wsp-hub-field" style="grid-column:1 / -1;"><label>JSON Body Template</label><textarea rows="2" style="width:100%;font-family:monospace;" name="webhook_body"><?php echo esc_textarea( (string) ( $cfg['webhook_body'] ?? '' ) ); ?></textarea></div>
				</div>

				<div class="wsp-lp-toggles-grid" style="margin-top:16px;">
					<?php foreach ( $events as $ev_k => $ev_meta ) : ?>
						<label class="wsp-lp-switch-row">
							<span><strong><?php echo esc_html( sprintf( __( 'SMS on: %s', 'wsp-elementor-product' ), $ev_meta['label'] ) ); ?></strong></span>
							<span class="wsp-toggle">
								<input type="checkbox" name="<?php echo esc_attr( $ev_meta['sms_toggle'] ); ?>" value="1" <?php checked( 'yes' === ( $cfg[ $ev_meta['sms_toggle'] ] ?? 'no' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</span>
						</label>
					<?php endforeach; ?>
				</div>
			</section>

			<div class="wsp-hub-save-bar">
				<button type="submit" class="button button-primary button-hero">
					<?php esc_html_e( 'Save All Email, SMS & Language Templates', 'wsp-elementor-product' ); ?>
				</button>
			</div>
		</form>

		<div class="wsp-hub-two-col">
			<section class="wsp-hub-card">
				<h2><?php esc_html_e( 'Send Live Test Email / SMS', 'wsp-elementor-product' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_TEST ); ?>" />
					<?php wp_nonce_field( self::NONCE_TEST ); ?>
					<p>
						<label><?php esc_html_e( 'Preview Language', 'wsp-elementor-product' ); ?></label>
						<select name="test_lang" style="width:100%;">
							<?php foreach ( $langs as $lc ) : ?>
								<option value="<?php echo esc_attr( $lc ); ?>"><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label><?php esc_html_e( 'Event Template', 'wsp-elementor-product' ); ?></label>
						<select name="test_event" style="width:100%;">
							<?php foreach ( $events as $ev_k => $ev_meta ) : ?>
								<option value="<?php echo esc_attr( $ev_k ); ?>"><?php echo esc_html( $ev_meta['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
					</p>
					<p>
						<label><?php esc_html_e( 'Test Email Address', 'wsp-elementor-product' ); ?></label>
						<input type="email" name="test_email" value="<?php echo esc_attr( (string) $cur_user->user_email ); ?>" style="width:100%;" />
					</p>
					<p>
						<label><?php esc_html_e( 'Test Phone Number (for SMS)', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="test_phone" value="" placeholder="+49170..." style="width:100%;" />
					</p>
					<p>
						<label><?php esc_html_e( 'Optional Reason Note (leave blank to verify empty reason is omitted)', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="test_reason" value="" placeholder="<?php esc_attr_e( 'Leave empty or type a test reason...', 'wsp-elementor-product' ); ?>" style="width:100%;" />
					</p>
					<div style="display:flex;gap:10px;flex-wrap:wrap;">
						<button type="submit" name="test_kind" value="email" class="button button-primary"><?php esc_html_e( 'Send Real Test Email', 'wsp-elementor-product' ); ?></button>
						<button type="submit" name="test_kind" value="sms" class="button button-secondary"><?php esc_html_e( 'Send Real Test SMS', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>
			</section>

			<section class="wsp-hub-card">
				<h2><?php esc_html_e( 'Recent Email & SMS Delivery Log', 'wsp-elementor-product' ); ?></h2>
				<?php if ( empty( $log ) || ! is_array( $log ) ) : ?>
					<p><?php esc_html_e( 'No notifications dispatched yet.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<div class="wsp-i18n-matrix-scroll" style="max-height:360px;">
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Channel', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Recipient', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Lang', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Status', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Time', 'wsp-elementor-product' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $log as $item ) : ?>
									<tr>
										<td><code><?php echo esc_html( strtoupper( (string) ( $item['channel'] ?? 'email' ) ) ); ?></code></td>
										<td><?php echo esc_html( (string) ( $item['recipient'] ?? '' ) ); ?></td>
										<td><strong><?php echo esc_html( strtoupper( (string) ( $item['lang'] ?? 'en' ) ) ); ?></strong></td>
										<td>
											<span style="font-weight:700;color:<?php echo ! empty( $item['ok'] ) ? '#15803d' : '#b91c1c'; ?>;">
												<?php echo ! empty( $item['ok'] ) ? '✓ OK' : '✕ ERR'; ?>
											</span>
											<div style="font-size:11px;color:#646970;"><?php echo esc_html( (string) ( $item['detail'] ?? '' ) ); ?></div>
										</td>
										<td style="font-size:11px;"><?php echo esc_html( (string) ( $item['time'] ?? '' ) ); ?></td>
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
}
