<?php
/**
 * Second-Purchase Recommendation Engine, Dedicated Per-Buyer WooCommerce Coupons & Ready/Editable Emails.
 *
 * Works seamlessly alongside `Loyalty_Points` & `Loyalty_Notifications`:
 *  - Analyzes each buyer's complete purchase history (account ID + matching billing email)
 *    to surface every bought item with paid price & product link AND pick the single
 *    highest-converting "Best Next / Second Product" (`_wsp_second_purchase_pick_v1`)
 *  - Extends WooCommerce Coupons natively (`Usage restriction` UI + cart/checkout enforcement)
 *    with strict Single-Customer Security Locks (User ID + Email + Normalized Phone Number)
 *    so exclusive coupons can NEVER be redeemed by any other shopper
 *  - Provides a full, unrestricted WooCommerce Coupon Builder directly inside the Second-Purchase
 *    email modal so admins can generate & attach dedicated single-buyer coupons on the fly
 *  - Routes localized emails through `Loyalty_Notifications::deliver_custom_email()`
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Second_Purchase_Engine {

	const OPTION_KEY           = 'wsp_second_purchase_settings';
	const MENU_SLUG            = 'wsp-second-purchase';
	const NONCE_ADMIN          = 'wsp_sp_save_settings';
	const META_PICK_CACHE      = '_wsp_second_purchase_pick_v1';
	const META_EMAIL_STATE     = '_wsp_sp_email_state_v1';
	const AJAX_ACTION_SEND     = 'wsp_sp_send_email';
	const AJAX_ACTION_DRAFT    = 'wsp_sp_save_draft';
	const AJAX_ACTION_PICK     = 'wsp_sp_get_draft_preview';
	const AJAX_ACTION_COUPON   = 'wsp_sp_save_coupon';
	const PICK_CACHE_VERSION   = 3;

	// WooCommerce Coupon Security Lock meta keys.
	const META_COUPON_LOCK_REQ   = '_wsp_require_user_match';
	const META_COUPON_LOCK_UID   = '_wsp_locked_user_id';
	const META_COUPON_LOCK_EMAIL = '_wsp_locked_email';
	const META_COUPON_LOCK_PHONE = '_wsp_locked_phone';
	const META_COUPON_LOCK_MODE  = '_wsp_lock_match_mode';

	/**
	 * Cached settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		// Always register WooCommerce coupon security lock admin fields & storefront enforcement
		// so previously generated per-buyer coupons remain strictly protected at all times.
		add_action( 'woocommerce_coupon_options_usage_restriction', array( __CLASS__, 'render_wc_coupon_security_fields' ), 20, 2 );
		add_action( 'woocommerce_coupon_options_save', array( __CLASS__, 'save_wc_coupon_security_fields' ), 20, 2 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'validate_locked_coupon_on_apply' ), 20, 3 );
		add_action( 'woocommerce_after_checkout_validation', array( __CLASS__, 'validate_locked_coupons_on_checkout' ), 20, 2 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 26 );
			add_action( 'admin_post_' . self::NONCE_ADMIN, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'wp_ajax_' . self::AJAX_ACTION_SEND, array( __CLASS__, 'ajax_send_email' ) );
			add_action( 'wp_ajax_' . self::AJAX_ACTION_DRAFT, array( __CLASS__, 'ajax_save_draft' ) );
			add_action( 'wp_ajax_' . self::AJAX_ACTION_PICK, array( __CLASS__, 'ajax_get_draft_preview' ) );
			add_action( 'wp_ajax_' . self::AJAX_ACTION_COUPON, array( __CLASS__, 'ajax_save_coupon' ) );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		// Invalidate cached recommendation when a customer buys again.
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_order_completed' ), 25, 2 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'on_order_completed' ), 25, 2 );

		// Shortcode for custom placement.
		add_shortcode( 'wsp_second_purchase', array( __CLASS__, 'shortcode_second_purchase' ) );
	}

	/**
	 * Check whether Second-Purchase Engine is enabled & licensed.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'second_purchase_engine' ) ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Default settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'enabled'              => 'yes',
			'show_in_account'      => 'yes',
			'default_coupon'       => '',
			'default_subject'      => '',
			'default_body'         => '',
			'default_cta_label'    => '',
			'show_loyalty_balance' => 'yes',
			'auto_coupon_on_send'  => 'no',
			'auto_coupon_type'     => 'percent',
			'auto_coupon_amount'   => '10',
			'auto_coupon_days'     => '14',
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
	 * Save config.
	 *
	 * @param array<string, mixed> $config Settings.
	 */
	public static function save_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$config_cache = null;
	}

	/**
	 * Invalidate pick cache on new purchase.
	 *
	 * @param int       $order_id Order ID.
	 * @param \WC_Order $order    Order object.
	 */
	public static function on_order_completed( int $order_id, $order = null ): void {
		try {
			if ( ! ( $order instanceof \WC_Order ) ) {
				$order = wc_get_order( $order_id );
			}
			if ( ! ( $order instanceof \WC_Order ) ) {
				return;
			}
			$uid = (int) $order->get_customer_id();
			if ( $uid > 0 ) {
				delete_user_meta( $uid, self::META_PICK_CACHE );
			}
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
				Admin_Hub::invalidate_action_counts_cache();
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Second_Purchase_Engine::on_order_completed' );
			}
		}
	}

	/* =========================================================================
	   WOOCOMMERCE NATIVE PER-USER COUPON SECURITY LOCK (USER ID + EMAIL + PHONE)
	   ========================================================================= */

	/**
	 * Normalize phone numbers across Persian/Arabic/Latin digits and punctuation for strict comparison.
	 */
	public static function normalize_phone( string $raw ): string {
		$persian = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		$arabic  = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$latin   = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		$norm    = str_replace( array_merge( $persian, $arabic ), array_merge( $latin, $latin ), trim( $raw ) );
		$digits  = preg_replace( '/\D+/', '', $norm );
		if ( ! is_string( $digits ) ) {
			return '';
		}
		if ( 0 === strpos( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}
		return $digits;
	}

	/**
	 * Check whether two phone numbers belong to the exact same buyer.
	 * Compares exact digits and, for numbers >= 9 digits, compares trailing 9 digits so +98/0/0098 match cleanly.
	 */
	public static function phones_match( string $expected_raw, string $actual_raw ): bool {
		$exp = self::normalize_phone( $expected_raw );
		$act = self::normalize_phone( $actual_raw );
		if ( '' === $exp || '' === $act ) {
			return false;
		}
		if ( $exp === $act ) {
			return true;
		}
		$exp_trimmed = ltrim( $exp, '0' );
		$act_trimmed = ltrim( $act, '0' );
		if ( '' !== $exp_trimmed && $exp_trimmed === $act_trimmed ) {
			return true;
		}
		if ( strlen( $exp ) >= 9 && strlen( $act ) >= 9 ) {
			return substr( $exp, -9 ) === substr( $act, -9 );
		}
		return false;
	}

	/**
	 * Add Single-Customer Security Lock fields inside WooCommerce -> Coupons -> Usage restriction tab.
	 *
	 * @param int        $coupon_id Coupon post ID.
	 * @param \WC_Coupon $coupon    Coupon object.
	 */
	public static function render_wc_coupon_security_fields( int $coupon_id, $coupon = null ): void {
		if ( ! ( $coupon instanceof \WC_Coupon ) ) {
			$coupon = new \WC_Coupon( $coupon_id );
		}
		$req   = (string) $coupon->get_meta( self::META_COUPON_LOCK_REQ, true );
		$uid   = (int) $coupon->get_meta( self::META_COUPON_LOCK_UID, true );
		$email = (string) $coupon->get_meta( self::META_COUPON_LOCK_EMAIL, true );
		$phone = (string) $coupon->get_meta( self::META_COUPON_LOCK_PHONE, true );
		$mode  = (string) $coupon->get_meta( self::META_COUPON_LOCK_MODE, true ) ?: 'strict_all';

		$user_hint = '';
		if ( $uid > 0 ) {
			$u = get_userdata( $uid );
			if ( $u ) {
				$user_hint = ' — ' . esc_html( $u->display_name . ' (' . $u->user_email . ')' );
			}
		}

		echo '<div class="options_group" style="border-top:2px solid #EAE2D3;background:#FAF8F4;">';
		echo '<p class="form-field" style="font-weight:700;color:#1C1917;margin-bottom:4px;">' . esc_html__( 'Single-Customer Security Lock (Veltron Commerce)', 'wsp-elementor-product' ) . '</p>';

		if ( function_exists( 'woocommerce_wp_checkbox' ) ) {
			woocommerce_wp_checkbox(
				array(
					'id'          => self::META_COUPON_LOCK_REQ,
					'value'       => 'yes' === $req ? 'yes' : 'no',
					'label'       => __( 'Lock to Single Customer', 'wsp-elementor-product' ),
					'description' => __( 'Strictly restrict this coupon to the single customer identified below (User ID, Email, and Phone). Other shoppers cannot redeem it.', 'wsp-elementor-product' ),
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'                => self::META_COUPON_LOCK_UID,
					'value'             => $uid > 0 ? (string) $uid : '',
					'label'             => __( 'Locked User ID', 'wsp-elementor-product' ),
					'placeholder'       => __( 'e.g. 42 (0 = allow matching by email/phone only)', 'wsp-elementor-product' ),
					'type'              => 'number',
					'custom_attributes' => array( 'min' => '0', 'step' => '1' ),
					'description'       => __( 'Require the shopper to be signed into this exact WordPress User ID.', 'wsp-elementor-product' ) . $user_hint,
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'          => self::META_COUPON_LOCK_EMAIL,
					'value'       => $email,
					'label'       => __( 'Locked Customer Email', 'wsp-elementor-product' ),
					'placeholder' => 'customer@example.com',
					'type'        => 'email',
					'description' => __( 'Exact billing or account email required to redeem this coupon.', 'wsp-elementor-product' ),
				)
			);
			woocommerce_wp_text_input(
				array(
					'id'          => self::META_COUPON_LOCK_PHONE,
					'value'       => $phone,
					'label'       => __( 'Locked Billing Phone', 'wsp-elementor-product' ),
					'placeholder' => '+98912... or 0912...',
					'type'        => 'text',
					'description' => __( 'Exact phone number required at checkout (Persian/Arabic/Latin digits & international prefixes normalized automatically).', 'wsp-elementor-product' ),
				)
			);
			woocommerce_wp_select(
				array(
					'id'      => self::META_COUPON_LOCK_MODE,
					'value'   => $mode,
					'label'   => __( 'Security Match Mode', 'wsp-elementor-product' ),
					'options' => array(
						'strict_all'          => __( 'Strict: All configured fields must match (User ID + Email + Phone)', 'wsp-elementor-product' ),
						'account_and_contact' => __( 'Account + Email or Phone: User ID required + Email OR Phone match', 'wsp-elementor-product' ),
					),
				)
			);
		}
		echo '</div>';
	}

	/**
	 * Save Single-Customer Security Lock fields when a WooCommerce coupon is saved in wp-admin.
	 *
	 * @param int        $post_id Coupon ID.
	 * @param \WC_Coupon $coupon  Coupon object.
	 */
	public static function save_wc_coupon_security_fields( int $post_id, $coupon = null ): void {
		if ( ! ( $coupon instanceof \WC_Coupon ) ) {
			$coupon = new \WC_Coupon( $post_id );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce saves coupon fields after verifying woocommerce_meta_nonce.
		$req   = isset( $_POST[ self::META_COUPON_LOCK_REQ ] ) ? 'yes' : 'no';
		$uid   = isset( $_POST[ self::META_COUPON_LOCK_UID ] ) ? absint( wp_unslash( $_POST[ self::META_COUPON_LOCK_UID ] ) ) : 0;
		$email = isset( $_POST[ self::META_COUPON_LOCK_EMAIL ] ) ? sanitize_email( wp_unslash( (string) $_POST[ self::META_COUPON_LOCK_EMAIL ] ) ) : '';
		$phone = isset( $_POST[ self::META_COUPON_LOCK_PHONE ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::META_COUPON_LOCK_PHONE ] ) ) : '';
		$mode  = isset( $_POST[ self::META_COUPON_LOCK_MODE ] ) ? sanitize_key( wp_unslash( (string) $_POST[ self::META_COUPON_LOCK_MODE ] ) ) : 'strict_all';
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( ! in_array( $mode, array( 'strict_all', 'account_and_contact' ), true ) ) {
			$mode = 'strict_all';
		}

		$coupon->update_meta_data( self::META_COUPON_LOCK_REQ, $req );
		$coupon->update_meta_data( self::META_COUPON_LOCK_UID, $uid );
		$coupon->update_meta_data( self::META_COUPON_LOCK_EMAIL, strtolower( $email ) );
		$coupon->update_meta_data( self::META_COUPON_LOCK_PHONE, $phone );
		$coupon->update_meta_data( self::META_COUPON_LOCK_MODE, $mode );
		$coupon->save_meta_data();
	}

	/**
	 * Evaluate whether the current shopper matches a locked WooCommerce coupon.
	 *
	 * @param \WC_Coupon           $coupon Coupon object.
	 * @param array<string, mixed> $posted Optional checkout posted fields.
	 * @throws \Exception When the shopper is not authorized to use this coupon.
	 */
	private static function assert_coupon_lock_matches( \WC_Coupon $coupon, array $posted = array(), bool $is_checkout_submit = false ): void {
		$req = (string) $coupon->get_meta( self::META_COUPON_LOCK_REQ, true );
		if ( 'yes' !== $req ) {
			return;
		}

		$locked_uid   = (int) $coupon->get_meta( self::META_COUPON_LOCK_UID, true );
		$locked_email = strtolower( trim( (string) $coupon->get_meta( self::META_COUPON_LOCK_EMAIL, true ) ) );
		$locked_phone = trim( (string) $coupon->get_meta( self::META_COUPON_LOCK_PHONE, true ) );
		$mode         = (string) $coupon->get_meta( self::META_COUPON_LOCK_MODE, true ) ?: 'strict_all';

		$cur_uid = is_user_logged_in() ? get_current_user_id() : 0;

		// 1. User ID enforcement.
		if ( $locked_uid > 0 ) {
			if ( $cur_uid <= 0 ) {
				throw new \Exception( esc_html__( 'This personal coupon is locked to a specific customer account. Please sign in with that account to use it.', 'wsp-elementor-product' ) );
			}
			if ( $cur_uid !== $locked_uid ) {
				throw new \Exception( esc_html__( 'This personal coupon belongs to another customer account and cannot be used.', 'wsp-elementor-product' ) );
			}
		}

		// Collect current shopper email & phone from checkout submission, WC session customer, and WP user profile.
		$posted_email  = isset( $posted['billing_email'] ) ? strtolower( trim( sanitize_email( (string) $posted['billing_email'] ) ) ) : '';
		$posted_phone  = isset( $posted['billing_phone'] ) ? trim( sanitize_text_field( (string) $posted['billing_phone'] ) ) : '';
		$session_email = ( function_exists( 'WC' ) && WC()->customer ) ? strtolower( trim( (string) WC()->customer->get_billing_email() ) ) : '';
		$session_phone = ( function_exists( 'WC' ) && WC()->customer ) ? trim( (string) WC()->customer->get_billing_phone() ) : '';
		$acct_email    = '';
		$acct_phone    = '';
		if ( $cur_uid > 0 ) {
			$u = get_userdata( $cur_uid );
			if ( $u ) {
				$acct_email = strtolower( trim( (string) $u->user_email ) );
			}
			$acct_phone = trim( (string) get_user_meta( $cur_uid, 'billing_phone', true ) );
		}

		$active_email = $posted_email ?: ( $session_email ?: $acct_email );
		$active_phone = $posted_phone ?: ( $session_phone ?: $acct_phone );

		$email_ok = true;
		if ( '' !== $locked_email ) {
			if ( '' !== $posted_email ) {
				$email_ok = ( $posted_email === $locked_email );
			} elseif ( '' !== $active_email ) {
				$email_ok = ( $active_email === $locked_email );
			} elseif ( $is_checkout_submit ) {
				$email_ok = false;
			}
		}

		$phone_ok = true;
		if ( '' !== $locked_phone ) {
			if ( '' !== $posted_phone ) {
				$phone_ok = self::phones_match( $locked_phone, $posted_phone );
			} elseif ( '' !== $active_phone ) {
				$phone_ok = self::phones_match( $locked_phone, $active_phone );
			} elseif ( $is_checkout_submit ) {
				$phone_ok = false;
			}
		}

		if ( 'account_and_contact' === $mode ) {
			$has_contact_lock = ( '' !== $locked_email || '' !== $locked_phone );
			if ( $has_contact_lock ) {
				$matched_either = ( '' !== $locked_email && $email_ok && '' !== $active_email ) || ( '' !== $locked_phone && $phone_ok && '' !== $active_phone );
				// Reject explicit contact mismatch on checkout fields too.
				if ( '' !== $posted_email && '' !== $locked_email && ! $email_ok && '' !== $posted_phone && '' !== $locked_phone && ! $phone_ok ) {
					$matched_either = false;
				}
				if ( $is_checkout_submit && ! $matched_either ) {
					throw new \Exception( esc_html__( 'This personal coupon does not match your billing email or phone number.', 'wsp-elementor-product' ) );
				}
				if ( ! $is_checkout_submit && '' !== $active_email && '' !== $active_phone && ! $matched_either ) {
					throw new \Exception( esc_html__( 'This personal coupon does not match your account email or phone number.', 'wsp-elementor-product' ) );
				}
			}
			return;
		}

		// Strict all mode: every configured lock field must match.
		if ( '' !== $locked_email && ! $email_ok ) {
			throw new \Exception( esc_html__( 'This personal coupon is strictly locked to a specific customer email address.', 'wsp-elementor-product' ) );
		}
		if ( '' !== $locked_phone && ! $phone_ok ) {
			throw new \Exception( esc_html__( 'This personal coupon is strictly locked to a specific customer phone number.', 'wsp-elementor-product' ) );
		}
	}

	/**
	 * Filter `woocommerce_coupon_is_valid`: enforce User ID / Email / Phone locks when coupon is applied in cart/checkout.
	 *
	 * @param bool           $valid     Current validity.
	 * @param \WC_Coupon     $coupon    Coupon object.
	 * @param \WC_Discounts  $discounts Discounts context.
	 * @throws \Exception Re-thrown with clear localized message for WooCommerce notices.
	 */
	public static function validate_locked_coupon_on_apply( bool $valid, $coupon, $discounts = null ): bool {
		unset( $discounts );
		if ( ! $valid || ! ( $coupon instanceof \WC_Coupon ) ) {
			return $valid;
		}
		$posted = array();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Read-only checkout validation fallback during WooCommerce AJAX update_order_review.
		if ( isset( $_POST['billing_email'] ) ) {
			$posted['billing_email'] = sanitize_email( wp_unslash( (string) $_POST['billing_email'] ) );
		}
		if ( isset( $_POST['billing_phone'] ) ) {
			$posted['billing_phone'] = sanitize_text_field( wp_unslash( (string) $_POST['billing_phone'] ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		self::assert_coupon_lock_matches( $coupon, $posted, false );
		return true;
	}

	/**
	 * Action `woocommerce_after_checkout_validation`: final airtight check against submitted billing_email & billing_phone.
	 *
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param \WP_Error            $errors Checkout validation errors object.
	 */
	public static function validate_locked_coupons_on_checkout( array $data, \WP_Error $errors ): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$applied = WC()->cart->get_applied_coupons();
		if ( empty( $applied ) ) {
			return;
		}
		foreach ( $applied as $code ) {
			$coupon = new \WC_Coupon( (string) $code );
			if ( $coupon->get_id() <= 0 ) {
				continue;
			}
			try {
				self::assert_coupon_lock_matches( $coupon, $data, true );
			} catch ( \Exception $ex ) {
				WC()->cart->remove_coupon( (string) $code );
				$errors->add( 'wsp_locked_coupon_' . sanitize_key( (string) $code ), $ex->getMessage() );
			}
		}
	}

	/**
	 * Read full WooCommerce Coupon metadata (every WooCommerce option + security lock) for an existing coupon code.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_coupon_details_by_code( string $code ): array {
		$code = trim( $code );
		if ( '' === $code || ! class_exists( '\\WC_Coupon' ) ) {
			return array();
		}
		$coupon = new \WC_Coupon( $code );
		if ( $coupon->get_id() <= 0 ) {
			return array();
		}
		$exp = $coupon->get_date_expires();
		return array(
			'coupon_id'                  => (int) $coupon->get_id(),
			'coupon_code'                => (string) $coupon->get_code(),
			'edit_url'                   => admin_url( 'post.php?post=' . (int) $coupon->get_id() . '&action=edit' ),
			'discount_type'              => (string) $coupon->get_discount_type(),
			'coupon_amount'              => (string) $coupon->get_amount(),
			'description'                => (string) $coupon->get_description(),
			'date_expires'               => $exp ? $exp->date( 'Y-m-d' ) : '',
			'free_shipping'              => $coupon->get_free_shipping() ? 'yes' : 'no',
			'minimum_amount'             => (string) $coupon->get_minimum_amount(),
			'maximum_amount'             => (string) $coupon->get_maximum_amount(),
			'individual_use'             => $coupon->get_individual_use() ? 'yes' : 'no',
			'exclude_sale_items'         => $coupon->get_exclude_sale_items() ? 'yes' : 'no',
			'usage_limit'                => $coupon->get_usage_limit() ? (string) $coupon->get_usage_limit() : '',
			'limit_usage_to_x_items'     => $coupon->get_limit_usage_to_x_items() ? (string) $coupon->get_limit_usage_to_x_items() : '',
			'usage_limit_per_user'       => $coupon->get_usage_limit_per_user() ? (string) $coupon->get_usage_limit_per_user() : '',
			'product_ids'                => array_map( 'intval', (array) $coupon->get_product_ids() ),
			'exclude_product_ids'        => array_map( 'intval', (array) $coupon->get_excluded_product_ids() ),
			'product_categories'         => array_map( 'intval', (array) $coupon->get_product_categories() ),
			'exclude_product_categories' => array_map( 'intval', (array) $coupon->get_excluded_product_categories() ),
			'email_restrictions'         => implode( ', ', (array) $coupon->get_email_restrictions() ),
			'require_user_match'         => 'no' === (string) $coupon->get_meta( self::META_COUPON_LOCK_REQ, true ) ? 'no' : 'yes',
			'locked_user_id'             => (int) $coupon->get_meta( self::META_COUPON_LOCK_UID, true ),
			'locked_email'               => (string) $coupon->get_meta( self::META_COUPON_LOCK_EMAIL, true ),
			'locked_phone'               => (string) $coupon->get_meta( self::META_COUPON_LOCK_PHONE, true ),
			'lock_match_mode'            => (string) ( $coupon->get_meta( self::META_COUPON_LOCK_MODE, true ) ?: 'strict_all' ),
			'usage_count'                => (int) $coupon->get_usage_count(),
		);
	}

	/**
	 * Create or update a real WooCommerce Coupon with full unrestricted WooCommerce settings & single-customer lock.
	 *
	 * @param array<string, mixed> $params Coupon configuration payload.
	 * @return array<string, mixed>
	 */
	public static function create_or_update_customer_coupon( int $user_id, array $params ): array {
		if ( ! class_exists( '\\WC_Coupon' ) ) {
			return array( 'ok' => false, 'message' => __( 'WooCommerce coupon engine is unavailable.', 'wsp-elementor-product' ) );
		}

		$user  = $user_id > 0 ? get_userdata( $user_id ) : null;
		$code  = sanitize_text_field( (string) ( $params['coupon_code'] ?? '' ) );
		$code  = function_exists( 'wc_format_coupon_code' ) ? wc_format_coupon_code( $code ) : strtolower( trim( $code ) );
		if ( '' === $code ) {
			$code = 'wsp-' . ( $user_id > 0 ? $user_id . '-' : '' ) . strtolower( wp_generate_password( 6, false, false ) );
		}

		$coupon_id = function_exists( 'wc_get_coupon_id_by_code' ) ? (int) wc_get_coupon_id_by_code( $code ) : 0;
		$coupon    = new \WC_Coupon( $coupon_id > 0 ? $coupon_id : 0 );
		$coupon->set_code( $code );

		$dtype = sanitize_key( (string) ( $params['discount_type'] ?? 'percent' ) );
		if ( ! in_array( $dtype, array( 'percent', 'fixed_cart', 'fixed_product' ), true ) ) {
			$dtype = 'percent';
		}
		$coupon->set_discount_type( $dtype );

		$amount = isset( $params['coupon_amount'] ) ? wc_format_decimal( (string) $params['coupon_amount'] ) : '10';
		if ( '' === $amount || (float) $amount < 0 ) {
			$amount = '0';
		}
		$coupon->set_amount( $amount );

		if ( isset( $params['description'] ) ) {
			$coupon->set_description( sanitize_textarea_field( (string) $params['description'] ) );
		} elseif ( 0 === $coupon->get_id() && $user ) {
			$coupon->set_description( sprintf( 'Dedicated Second-Purchase Coupon for %s (#%d)', $user->display_name, $user_id ) );
		}

		$exp_raw = trim( sanitize_text_field( (string) ( $params['date_expires'] ?? '' ) ) );
		if ( '' !== $exp_raw ) {
			$coupon->set_date_expires( $exp_raw );
		} else {
			$coupon->set_date_expires( null );
		}

		$coupon->set_free_shipping( ! empty( $params['free_shipping'] ) && 'no' !== (string) $params['free_shipping'] );
		$coupon->set_individual_use( ! empty( $params['individual_use'] ) && 'no' !== (string) $params['individual_use'] );
		$coupon->set_exclude_sale_items( ! empty( $params['exclude_sale_items'] ) && 'no' !== (string) $params['exclude_sale_items'] );

		$min_amt = trim( (string) ( $params['minimum_amount'] ?? '' ) );
		$max_amt = trim( (string) ( $params['maximum_amount'] ?? '' ) );
		$coupon->set_minimum_amount( '' !== $min_amt ? wc_format_decimal( $min_amt ) : '' );
		$coupon->set_maximum_amount( '' !== $max_amt ? wc_format_decimal( $max_amt ) : '' );

		$u_limit   = isset( $params['usage_limit'] ) && '' !== trim( (string) $params['usage_limit'] ) ? absint( $params['usage_limit'] ) : 0;
		$x_limit   = isset( $params['limit_usage_to_x_items'] ) && '' !== trim( (string) $params['limit_usage_to_x_items'] ) ? absint( $params['limit_usage_to_x_items'] ) : 0;
		$per_u_lim = isset( $params['usage_limit_per_user'] ) && '' !== trim( (string) $params['usage_limit_per_user'] ) ? absint( $params['usage_limit_per_user'] ) : 0;
		$coupon->set_usage_limit( $u_limit );
		$coupon->set_limit_usage_to_x_items( $x_limit > 0 ? $x_limit : null );
		$coupon->set_usage_limit_per_user( $per_u_lim );

		$parse_id_list = static function ( $raw ): array {
			if ( is_array( $raw ) ) {
				return array_values( array_unique( array_filter( array_map( 'absint', $raw ) ) ) );
			}
			return array_values( array_unique( array_filter( array_map( 'absint', explode( ',', (string) $raw ) ) ) ) );
		};

		$coupon->set_product_ids( $parse_id_list( $params['product_ids'] ?? array() ) );
		$coupon->set_excluded_product_ids( $parse_id_list( $params['exclude_product_ids'] ?? array() ) );
		$coupon->set_product_categories( $parse_id_list( $params['product_categories'] ?? array() ) );
		$coupon->set_excluded_product_categories( $parse_id_list( $params['exclude_product_categories'] ?? array() ) );

		$emails_raw   = (string) ( $params['email_restrictions'] ?? '' );
		$locked_email = sanitize_email( (string) ( $params['locked_email'] ?? ( $user ? $user->user_email : '' ) ) );
		$email_list   = array_values(
			array_unique(
				array_filter(
					array_map(
						'sanitize_email',
						preg_split( '/[\s,;]+/', $emails_raw ) ?: array()
					)
				)
			)
		);
		$req_lock = ! isset( $params['require_user_match'] ) || ( ! empty( $params['require_user_match'] ) && 'no' !== (string) $params['require_user_match'] );
		if ( $req_lock && '' !== $locked_email && ! in_array( $locked_email, $email_list, true ) ) {
			$email_list[] = $locked_email;
		}
		$coupon->set_email_restrictions( $email_list );

		$locked_uid   = isset( $params['locked_user_id'] ) ? absint( $params['locked_user_id'] ) : $user_id;
		$locked_phone = sanitize_text_field( (string) ( $params['locked_phone'] ?? '' ) );
		$lock_mode    = sanitize_key( (string) ( $params['lock_match_mode'] ?? 'strict_all' ) );
		if ( ! in_array( $lock_mode, array( 'strict_all', 'account_and_contact' ), true ) ) {
			$lock_mode = 'strict_all';
		}

		$coupon->update_meta_data( self::META_COUPON_LOCK_REQ, $req_lock ? 'yes' : 'no' );
		$coupon->update_meta_data( self::META_COUPON_LOCK_UID, $locked_uid );
		$coupon->update_meta_data( self::META_COUPON_LOCK_EMAIL, strtolower( $locked_email ) );
		$coupon->update_meta_data( self::META_COUPON_LOCK_PHONE, $locked_phone );
		$coupon->update_meta_data( self::META_COUPON_LOCK_MODE, $lock_mode );

		$saved_id = (int) $coupon->save();
		if ( $saved_id <= 0 ) {
			return array( 'ok' => false, 'message' => __( 'Failed to save WooCommerce coupon.', 'wsp-elementor-product' ) );
		}

		if ( $user_id > 0 ) {
			$state = get_user_meta( $user_id, self::META_EMAIL_STATE, true );
			if ( ! is_array( $state ) ) {
				$state = array();
			}
			$state['coupon_code'] = (string) $coupon->get_code();
			$state['coupon_id']   = $saved_id;
			update_user_meta( $user_id, self::META_EMAIL_STATE, $state );
		}

		return array(
			'ok'      => true,
			'coupon'  => self::get_coupon_details_by_code( (string) $coupon->get_code() ),
			'message' => sprintf(
				/* translators: %s: coupon code */
				__( 'WooCommerce coupon "%s" saved and locked to this buyer.', 'wsp-elementor-product' ),
				strtoupper( (string) $coupon->get_code() )
			),
		);
	}

	/**
	 * Localized strings across EN / DE / FR / FA.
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
			'card_badge'     => array( 'de' => 'Empfohlener nächster Kauf', 'fr' => 'Votre prochain achat idéal', 'fa' => 'بهترین انتخاب بعدی برای شما', 'en' => 'Recommended Next Purchase' ),
			'card_subtitle'  => array( 'de' => 'Passend zu Ihrem bisherigen Einkauf — nutzen Sie Ihre Treuepunkte!', 'fr' => 'Parfaitement assorti à votre dernier achat — utilisez vos points !', 'fa' => 'مکمل خرید قبلی شما — می‌توانید از امتیاز وفاداری خود هم استفاده کنید!', 'en' => 'Tailored to complement your previous order — redeem your points!' ),
			'points_avail'   => array( 'de' => 'Ihr Punktestand', 'fr' => 'Vos points disponibles', 'fa' => 'امتیاز فعلی شما', 'en' => 'Your Points Balance' ),
			'shop_next'      => array( 'de' => 'Produkt ansehen', 'fr' => 'Découvrir l’article', 'fa' => 'مشاهده و خرید محصول دوم', 'en' => 'View Next Pick' ),
			'reason_copurch' => array( 'de' => 'Häufig zusammen mit Ihrem letzten Kauf gewählt', 'fr' => 'Souvent acheté avec votre dernier article', 'fa' => 'پرتکرارترین محصول مکمل همراه با خرید قبلی شما', 'en' => 'Frequently paired with your recent purchase' ),
			'reason_upsell'  => array( 'de' => 'Perfekte Ergänzung zu Ihrem vorherigen Produkt', 'fr' => 'Complément idéal de votre précédent produit', 'fa' => 'مکمل پیشنهادی مستقیم برای محصول قبلی شما', 'en' => 'Designed to pair with your previous purchase' ),
			'reason_cat'     => array( 'de' => 'Top-Empfehlung in Ihrer bevorzugten Kategorie', 'fr' => 'Meilleure sélection dans votre catégorie préférée', 'fa' => 'محبوب‌ترین گزینه در دسته‌بندی مورد علاقه شما', 'en' => 'Top-rated pick in your favorite category' ),
			'stock_qty'      => array( 'de' => '%d Stück auf Lager', 'fr' => '%d en stock', 'fa' => '%d عدد موجود در انبار', 'en' => '%d in stock' ),
			'stock_in'       => array( 'de' => 'Sofort lieferbar', 'fr' => 'En stock', 'fa' => 'موجود و آماده ارسال', 'en' => 'In stock' ),
			'stock_out'      => array( 'de' => 'Derzeit vergriffen', 'fr' => 'Rupture de stock', 'fa' => 'ناموجود', 'en' => 'Out of stock' ),
			'prev_label'     => array( 'de' => 'Ihr vorheriger Kauf', 'fr' => 'Votre achat précédent', 'fa' => 'خرید قبلی شما', 'en' => 'Your previous purchase' ),
			'stock_label'    => array( 'de' => 'Verfügbarkeit', 'fr' => 'Disponibilité', 'fa' => 'موجودی فعلی', 'en' => 'Availability' ),
			'coupon_label'   => array( 'de' => 'Ihr persönlicher Gutscheincode:', 'fr' => 'Votre code promo personnel :', 'fa' => 'کد تخفیف اختصاصی شما:', 'en' => 'Exclusive Personal Coupon Code:' ),
			'email_subj'     => array(
				'de' => '{customer_name}, unsere persönliche Empfehlung für Sie: {product_name}',
				'fr' => '{customer_name}, notre sélection personnalisée pour vous : {product_name}',
				'fa' => '{customer_name} عزیز، پیشنهاد ویژه بعدی برای شما: {product_name}',
				'en' => '{customer_name}, our personal pick for you: {product_name}',
			),
			'email_body'     => array(
				'de' => "Hallo {customer_name},\n\nals Dankeschön für Ihr Vertrauen haben wir eine passende Empfehlung für Sie ausgewählt: **{product_name}** für {product_price} (aktueller Lagerbestand: {product_stock}).\n\nSie haben aktuell {loyalty_points} Treuepunkte auf Ihrem Konto, die Sie direkt beim Kauf einlösen können.",
				'fr' => "Bonjour {customer_name},\n\npour vous remercier de votre confiance, nous avons sélectionné pour vous : **{product_name}** à {product_price} (stock actuel : {product_stock}).\n\nVous disposez actuellement de {loyalty_points} points de fidélité utilisables dès maintenant.",
				'fa' => "سلام {customer_name} عزیز،\n\nاز همراهی شما سپاسگزاریم. پیشنهاد ویژه بعدی که برای شما انتخاب کرده‌ایم **{product_name}** با قیمت {product_price} است (موجودی فعلی: {product_stock}).\n\nهمچنین {loyalty_points} امتیاز وفاداری در حساب شما فعال است که می‌توانید در همین خرید استفاده کنید.",
				'en' => "Hi {customer_name},\n\nas a thank you for shopping with us, we hand-picked a recommendation just for you: **{product_name}** at {product_price} (current stock: {product_stock}).\n\nYou also have {loyalty_points} loyalty points ready in your account to redeem right away.",
			),
			'email_cta'      => array( 'de' => 'Jetzt ansehen & Punkte einlösen', 'fr' => 'Découvrir & utiliser mes points', 'fa' => 'مشاهده محصول و استفاده از امتیاز', 'en' => 'Shop Your Next Pick' ),
		);

		return $dict[ $key ][ $l ] ?? ( $dict[ $key ]['en'] ?? '' );
	}

	/**
	 * Resolve exact customer order language strictly clamped to languages active on the storefront website.
	 * Never falls back to admin profile language (e.g. Persian wp-admin on a DE/FR store).
	 */
	public static function resolve_buyer_order_language( int $user_id, int $order_id = 0, int $fallback_product_id = 0 ): string {
		$is_valid = static function ( string $raw ): string {
			$c = strtolower( substr( trim( $raw ), 0, 2 ) );
			if ( '' === $c || ! in_array( $c, array( 'de', 'fr', 'fa', 'en' ), true ) ) {
				return '';
			}
			if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) && ! Polylang_Compat::is_lang_active_on_site( $c ) ) {
				return '';
			}
			return $c;
		};

		if ( $order_id <= 0 && $user_id > 0 && function_exists( 'wc_get_orders' ) ) {
			$rec = wc_get_orders(
				array(
					'customer_id' => $user_id,
					'status'      => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
					'limit'       => 1,
					'orderby'     => 'date',
					'order'       => 'DESC',
					'return'      => 'ids',
				)
			);
			if ( ! empty( $rec[0] ) ) {
				$order_id = (int) $rec[0];
			}
		}

		if ( $order_id > 0 ) {
			$order = wc_get_order( $order_id );
			if ( $order instanceof \WC_Order ) {
				foreach ( array( '_wsp_order_lang', 'wpml_language', '_lang', 'pll_language' ) as $mk ) {
					$v = $is_valid( (string) $order->get_meta( $mk, true ) );
					if ( '' !== $v ) {
						return $v;
					}
				}
			}
			if ( function_exists( 'pll_get_post_language' ) ) {
				$pl = $is_valid( (string) pll_get_post_language( $order_id, 'slug' ) );
				if ( '' !== $pl ) {
					return $pl;
				}
			}
			$terms = wp_get_post_terms( $order_id, 'language', array( 'fields' => 'slugs' ) );
			if ( is_array( $terms ) && ! empty( $terms[0] ) ) {
				$tl = $is_valid( (string) $terms[0] );
				if ( '' !== $tl ) {
					return $tl;
				}
			}
		}

		if ( $user_id > 0 && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			$ln = $is_valid( Loyalty_Notifications::get_user_lang( $user_id, $order_id ) );
			if ( '' !== $ln ) {
				return $ln;
			}
		}

		if ( $fallback_product_id > 0 && function_exists( 'pll_get_post_language' ) ) {
			$plp = $is_valid( (string) pll_get_post_language( $fallback_product_id, 'slug' ) );
			if ( '' !== $plp ) {
				return $plp;
			}
		}

		if ( ! is_admin() && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$cur = $is_valid( Polylang_Compat::current_lang() );
			if ( '' !== $cur ) {
				return $cur;
			}
		}

		return class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
	}

	/**
	 * Inspect buyer's purchase history (by customer_id AND billing email so guest/linked orders are never missed)
	 * and extract EVERY purchased item with direct product link, paid price, order link, and customer phone.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_buyer_purchase_context( int $user_id ): array {
		$ctx = array(
			'order_id'      => 0,
			'product_id'    => 0,
			'product_name'  => '',
			'paid_price'    => '',
			'currency'      => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR',
			'purchased_ids' => array(),
			'cat_ids'       => array(),
			'order_lang'    => '',
			'buyer_phone'   => '',
			'items'         => array(),
		);
		if ( $user_id <= 0 || ! function_exists( 'wc_get_orders' ) ) {
			return $ctx;
		}

		$user        = get_userdata( $user_id );
		$user_email  = $user ? sanitize_email( (string) $user->user_email ) : '';
		$acct_phone  = trim( (string) get_user_meta( $user_id, 'billing_phone', true ) );
		$statuses    = array( 'wc-completed', 'wc-processing', 'wc-on-hold' );

		$orders_by_id = array();
		$by_uid       = wc_get_orders(
			array(
				'customer_id' => $user_id,
				'status'      => $statuses,
				'limit'       => 15,
				'orderby'     => 'date',
				'order'       => 'DESC',
				'return'      => 'objects',
			)
		);
		foreach ( (array) $by_uid as $o ) {
			if ( $o instanceof \WC_Order ) {
				$orders_by_id[ (int) $o->get_id() ] = $o;
			}
		}

		if ( '' !== $user_email && is_email( $user_email ) ) {
			$by_email = wc_get_orders(
				array(
					'customer' => $user_email,
					'status'   => $statuses,
					'limit'    => 15,
					'orderby'  => 'date',
					'order'    => 'DESC',
					'return'   => 'objects',
				)
			);
			foreach ( (array) $by_email as $o ) {
				if ( $o instanceof \WC_Order ) {
					$orders_by_id[ (int) $o->get_id() ] = $o;
				}
			}
		}

		if ( ! empty( $orders_by_id ) ) {
			uasort(
				$orders_by_id,
				static function ( \WC_Order $a, \WC_Order $b ): int {
					$ta = $a->get_date_created() ? $a->get_date_created()->getTimestamp() : 0;
					$tb = $b->get_date_created() ? $b->get_date_created()->getTimestamp() : 0;
					return $tb <=> $ta;
				}
			);
		}

		foreach ( $orders_by_id as $order ) {
			if ( 0 === $ctx['order_id'] ) {
				$ctx['order_id'] = (int) $order->get_id();
				$ctx['currency'] = (string) $order->get_currency();
			}
			if ( '' === $ctx['buyer_phone'] ) {
				$op = trim( (string) $order->get_billing_phone() );
				if ( '' !== $op ) {
					$ctx['buyer_phone'] = $op;
				}
			}

			$oid       = (int) $order->get_id();
			$odate_obj = $order->get_date_created();
			$odate     = $odate_obj ? $odate_obj->date_i18n( get_option( 'date_format' ) ) : '';
			$order_url = method_exists( $order, 'get_edit_order_url' ) ? (string) $order->get_edit_order_url() : admin_url( 'post.php?post=' . $oid . '&action=edit' );

			foreach ( $order->get_items() as $item ) {
				if ( ! ( $item instanceof \WC_Order_Item_Product ) ) {
					continue;
				}
				$pid       = (int) $item->get_product_id();
				$vid       = (int) $item->get_variation_id();
				$item_name = trim( (string) $item->get_name() );
				$prod_obj  = $item->get_product();
				if ( ! ( $prod_obj instanceof \WC_Product ) && $pid > 0 ) {
					$prod_obj = wc_get_product( $pid );
				}
				if ( '' === $item_name && $prod_obj instanceof \WC_Product ) {
					$item_name = $prod_obj->get_name();
				}
				if ( '' === $item_name ) {
					continue;
				}

				$qty        = max( 1, (int) $item->get_quantity() );
				$line_total = (float) $item->get_total() + (float) $item->get_total_tax();
				if ( $line_total <= 0 ) {
					$line_total = (float) $item->get_subtotal() + (float) $item->get_subtotal_tax();
				}
				$unit_paid = $line_total > 0 ? ( $line_total / $qty ) : 0.0;
				if ( $unit_paid <= 0 && $prod_obj instanceof \WC_Product ) {
					$unit_paid = (float) $prod_obj->get_price();
				}
				$paid_str = '';
				if ( $unit_paid > 0 && function_exists( 'wc_price' ) ) {
					$paid_str = wp_strip_all_tags( html_entity_decode( (string) wc_price( $unit_paid, array( 'currency' => $order->get_currency() ) ), ENT_QUOTES, 'UTF-8' ) );
				}

				$prod_url = '';
				if ( $prod_obj instanceof \WC_Product ) {
					$prod_url = (string) $prod_obj->get_permalink();
				} elseif ( $pid > 0 ) {
					$perm = get_permalink( $pid );
					if ( is_string( $perm ) ) {
						$prod_url = $perm;
					}
				}

				$ctx['items'][] = array(
					'product_id'     => $pid,
					'variation_id'   => $vid,
					'name'           => $item_name,
					'qty'            => $qty,
					'paid_price'     => $paid_str,
					'order_id'       => $oid,
					'order_date'     => $odate,
					'product_url'    => $prod_url,
					'edit_order_url' => $order_url,
				);

				if ( 0 === $ctx['product_id'] ) {
					$ctx['product_id']   = $pid;
					$ctx['product_name'] = $item_name;
					$ctx['paid_price']   = $paid_str;
				}
				if ( $pid > 0 ) {
					$ctx['purchased_ids'][] = $pid;
					$terms                  = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
					if ( is_array( $terms ) ) {
						$ctx['cat_ids'] = array_merge( $ctx['cat_ids'], array_map( 'absint', $terms ) );
					}
				}
			}
		}

		if ( '' === $ctx['buyer_phone'] && '' !== $acct_phone ) {
			$ctx['buyer_phone'] = $acct_phone;
		}
		$ctx['purchased_ids'] = array_values( array_unique( $ctx['purchased_ids'] ) );
		$ctx['order_lang']    = self::resolve_buyer_order_language( $user_id, $ctx['order_id'], $ctx['product_id'] );
		return $ctx;
	}

	/**
	 * Format live stock quantity & availability string in the target customer language.
	 */
	public static function format_product_stock( \WC_Product $prod, string $lang ): string {
		if ( ! $prod->is_in_stock() ) {
			return self::i18n( 'stock_out', $lang );
		}
		if ( $prod->managing_stock() ) {
			$qty = $prod->get_stock_quantity();
			if ( null !== $qty && $qty >= 0 ) {
				return sprintf( self::i18n( 'stock_qty', $lang ), (int) $qty );
			}
		}
		if ( $prod->is_type( 'variable' ) ) {
			$total_qty = 0;
			$has_qty   = false;
			foreach ( (array) $prod->get_children() as $cid ) {
				$var = wc_get_product( (int) $cid );
				if ( $var instanceof \WC_Product && $var->managing_stock() && null !== $var->get_stock_quantity() ) {
					$total_qty += max( 0, (int) $var->get_stock_quantity() );
					$has_qty    = true;
				}
			}
			if ( $has_qty ) {
				return sprintf( self::i18n( 'stock_qty', $lang ), $total_qty );
			}
		}
		return self::i18n( 'stock_in', $lang );
	}

	/**
	 * Translate product ID to a target language if Polylang is active.
	 */
	private static function translate_product_to_lang( int $product_id, string $lang ): int {
		if ( $product_id > 0 && '' !== $lang && function_exists( 'pll_get_post' ) ) {
			$tr = (int) pll_get_post( $product_id, $lang );
			if ( $tr > 0 ) {
				return $tr;
			}
		}
		return $product_id;
	}

	/**
	 * Determine the single best Second-Purchase Product for a customer (cached 6h in user_meta).
	 *
	 * @return array<string, mixed>
	 */
	public static function determine_second_purchase( int $user_id, bool $force_refresh = false ): array {
		if ( $user_id <= 0 || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}

		$ctx = self::get_buyer_purchase_context( $user_id );

		// Respect admin manual override if saved inside email state.
		$saved_state = get_user_meta( $user_id, self::META_EMAIL_STATE, true );
		if ( is_array( $saved_state ) && ! empty( $saved_state['override_product_id'] ) ) {
			$ov_id = (int) $saved_state['override_product_id'];
			$ov_p  = wc_get_product( $ov_id );
			if ( $ov_p instanceof \WC_Product && $ov_p->is_visible() ) {
				return array(
					'cache_v'           => self::PICK_CACHE_VERSION,
					'product_id'        => $ov_id,
					'source_product_id' => $ctx['product_id'] ?: (int) ( $saved_state['source_product_id'] ?? 0 ),
					'source_order_id'   => $ctx['order_id'],
					'source_name'       => $ctx['product_name'],
					'source_price'      => $ctx['paid_price'],
					'purchased_items'   => $ctx['items'],
					'buyer_phone'       => $ctx['buyer_phone'],
					'order_lang'        => $ctx['order_lang'],
					'reason'            => 'admin_curated',
					'reason_text'       => self::i18n( 'reason_upsell', $ctx['order_lang'] ),
					'computed_at'       => time(),
				);
			}
		}

		if ( ! $force_refresh ) {
			$cached = get_user_meta( $user_id, self::META_PICK_CACHE, true );
			if (
				is_array( $cached )
				&& (int) ( $cached['cache_v'] ?? 0 ) >= self::PICK_CACHE_VERSION
				&& ! empty( $cached['product_id'] )
				&& ! empty( $cached['computed_at'] )
				&& ( time() - (int) $cached['computed_at'] ) < ( 6 * HOUR_IN_SECONDS )
			) {
				$cached['source_order_id'] = $ctx['order_id'];
				$cached['source_name']     = $ctx['product_name'] ?: ( $cached['source_name'] ?? '' );
				$cached['source_price']    = $ctx['paid_price'] ?: ( $cached['source_price'] ?? '' );
				$cached['purchased_items'] = $ctx['items'];
				$cached['buyer_phone']     = $ctx['buyer_phone'];
				$cached['order_lang']      = $ctx['order_lang'] ?: ( $cached['order_lang'] ?? 'en' );
				return $cached;
			}
		}

		$purchased_ids = $ctx['purchased_ids'];
		$last_prod_id  = $ctx['product_id'];
		$cat_ids       = $ctx['cat_ids'];
		$lang          = $ctx['order_lang'];
		$pick_id       = 0;
		$reason        = 'cat';

		// 1. Co-purchased match from store orders via Smart_Recommendations.
		if ( $last_prod_id > 0 && class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			foreach ( Smart_Recommendations::get_copurchased_product_ids( $last_prod_id, 8 ) as $cand ) {
				$cand_tr = self::translate_product_to_lang( (int) $cand, $lang );
				if ( ! in_array( $cand_tr, $purchased_ids, true ) && self::is_purchasable_visible( $cand_tr ) ) {
					$pick_id = $cand_tr;
					$reason  = 'copurch';
					break;
				}
			}
		}

		// 2. Direct WooCommerce upsells or cross-sells from the customer's latest purchased item.
		if ( 0 === $pick_id && $last_prod_id > 0 ) {
			$last_prod = wc_get_product( $last_prod_id );
			if ( $last_prod instanceof \WC_Product ) {
				$linked = array_merge( $last_prod->get_upsell_ids(), $last_prod->get_cross_sell_ids() );
				foreach ( $linked as $lid ) {
					$lid = self::translate_product_to_lang( (int) $lid, $lang );
					if ( $lid > 0 && ! in_array( $lid, $purchased_ids, true ) && self::is_purchasable_visible( $lid ) ) {
						$pick_id = $lid;
						$reason  = 'upsell';
						break;
					}
				}
			}
		}

		// 3. Top-rated/popular unpurchased item in customer's top category.
		if ( 0 === $pick_id && ! empty( $cat_ids ) && function_exists( 'wc_get_products' ) ) {
			$cat_cands = (array) wc_get_products(
				array(
					'limit'        => 8,
					'status'       => 'publish',
					'visibility'   => 'catalog',
					'stock_status' => 'instock',
					'orderby'      => 'popularity',
					'order'        => 'DESC',
					'exclude'      => $purchased_ids,
					'tax_query'    => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
						array(
							'taxonomy' => 'product_cat',
							'field'    => 'term_id',
							'terms'    => array_slice( array_unique( $cat_ids ), 0, 3 ),
						),
					),
					'return'       => 'ids',
				)
			);
			foreach ( $cat_cands as $cid ) {
				$cid_tr = self::translate_product_to_lang( (int) $cid, $lang );
				if ( self::is_purchasable_visible( $cid_tr ) ) {
					$pick_id = $cid_tr;
					$reason  = 'cat';
					break;
				}
			}
		}

		// 4. Fallback store bestseller not yet purchased.
		if ( 0 === $pick_id && function_exists( 'wc_get_products' ) ) {
			$pop = (array) wc_get_products(
				array(
					'limit'        => 6,
					'status'       => 'publish',
					'visibility'   => 'catalog',
					'stock_status' => 'instock',
					'orderby'      => 'popularity',
					'order'        => 'DESC',
					'exclude'      => $purchased_ids,
					'return'       => 'ids',
				)
			);
			foreach ( $pop as $pid ) {
				$pid_tr = self::translate_product_to_lang( (int) $pid, $lang );
				if ( self::is_purchasable_visible( $pid_tr ) ) {
					$pick_id = $pid_tr;
					$reason  = 'cat';
					break;
				}
			}
		}

		if ( $pick_id <= 0 ) {
			return array();
		}

		$result = array(
			'cache_v'           => self::PICK_CACHE_VERSION,
			'product_id'        => $pick_id,
			'source_product_id' => $last_prod_id,
			'source_order_id'   => $ctx['order_id'],
			'source_name'       => $ctx['product_name'],
			'source_price'      => $ctx['paid_price'],
			'purchased_items'   => $ctx['items'],
			'buyer_phone'       => $ctx['buyer_phone'],
			'order_lang'        => $lang,
			'reason'            => $reason,
			'reason_text'       => self::i18n( 'reason_' . $reason, $lang ),
			'computed_at'       => time(),
		);
		update_user_meta( $user_id, self::META_PICK_CACHE, $result );
		return $result;
	}

	/**
	 * Quick check that a product is published, visible, in stock, and purchasable.
	 */
	private static function is_purchasable_visible( int $product_id ): bool {
		$p = wc_get_product( $product_id );
		return ( $p instanceof \WC_Product ) && 'publish' === $p->get_status() && $p->is_visible() && $p->is_in_stock() && $p->is_purchasable();
	}

	/**
	 * Resolve user's preferred locale from purchase order first, then user profile.
	 */
	public static function get_user_locale_lang( int $user_id, int $order_id = 0 ): string {
		return self::resolve_buyer_order_language( $user_id, $order_id );
	}

	/**
	 * Build a ready-to-send OR admin-edited email draft for a specific customer in their order language.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_customer_email_draft( int $user_id, int $override_product_id = 0, string $lang_override = '' ): array {
		$user = get_userdata( $user_id );
		if ( ! $user ) {
			return array();
		}

		$cfg   = self::get_config();
		$pick  = self::determine_second_purchase( $user_id );
		$state = get_user_meta( $user_id, self::META_EMAIL_STATE, true );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		$raw_lang = '' !== trim( $lang_override )
			? sanitize_key( $lang_override )
			: ( ! empty( $state['lang'] ) && ! empty( $state['customized'] ) ? (string) $state['lang'] : ( ! empty( $pick['order_lang'] ) ? (string) $pick['order_lang'] : self::resolve_buyer_order_language( $user_id, (int) ( $pick['source_order_id'] ?? 0 ) ) ) );
		$lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( $raw_lang )
			: ( in_array( substr( $raw_lang, 0, 2 ), array( 'de', 'fr', 'fa', 'en' ), true ) ? substr( $raw_lang, 0, 2 ) : 'en' );

		$raw_prod_id = $override_product_id > 0 ? $override_product_id : (int) ( $state['override_product_id'] ?? ( $pick['product_id'] ?? 0 ) );
		$prod_id     = ( $override_product_id > 0 ) ? $raw_prod_id : self::translate_product_to_lang( $raw_prod_id, $lang );
		$prod        = $prod_id > 0 ? wc_get_product( $prod_id ) : null;
		if ( ! ( $prod instanceof \WC_Product ) && $raw_prod_id > 0 ) {
			$prod = wc_get_product( $raw_prod_id );
		}
		if ( ! ( $prod instanceof \WC_Product ) ) {
			return array();
		}

		$items      = is_array( $pick['purchased_items'] ?? null ) ? $pick['purchased_items'] : array();
		$src_id     = (int) ( $pick['source_product_id'] ?? ( $items[0]['product_id'] ?? 0 ) );
		$src_tr_id  = self::translate_product_to_lang( $src_id, $lang );
		$src_prod   = $src_tr_id > 0 ? wc_get_product( $src_tr_id ) : ( $src_id > 0 ? wc_get_product( $src_id ) : null );
		$prev_str   = ( $src_prod instanceof \WC_Product )
			? $src_prod->get_name()
			: ( ! empty( $pick['source_name'] ) ? (string) $pick['source_name'] : (string) ( $items[0]['name'] ?? '' ) );
		if ( '' === trim( $prev_str ) ) {
			$prev_str = '—';
		}
		$prev_price = ! empty( $pick['source_price'] )
			? (string) $pick['source_price']
			: ( ! empty( $items[0]['paid_price'] ) ? (string) $items[0]['paid_price'] : ( $src_prod instanceof \WC_Product ? wp_strip_all_tags( html_entity_decode( (string) $src_prod->get_price_html(), ENT_QUOTES, 'UTF-8' ) ) : '—' ) );

		$switched = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::switch_email_locale( $lang ) : false;

		$points      = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ? (int) Loyalty_Points::get_user_balance( $user_id ) : 0;
		$name        = trim( (string) ( $user->first_name ?: $user->display_name ) );
		if ( '' === $name ) {
			$name = $user->user_login;
		}
		$clean_price = wp_strip_all_tags( html_entity_decode( (string) $prod->get_price_html(), ENT_QUOTES, 'UTF-8' ) );
		$stock_str   = self::format_product_stock( $prod, $lang );
		$coupon      = array_key_exists( 'coupon_code', $state ) ? (string) $state['coupon_code'] : (string) ( $cfg['default_coupon'] ?? '' );

		$tokens = array(
			'{customer_name}'    => $name,
			'{product_name}'     => $prod->get_name(),
			'{product_price}'    => $clean_price,
			'{product_stock}'    => $stock_str,
			'{previous_product}' => $prev_str,
			'{previous_price}'   => $prev_price,
			'{loyalty_points}'   => number_format_i18n( $points ),
			'{coupon_code}'      => $coupon,
			'{store_name}'       => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
		);

		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			Polylang_Compat::restore_email_locale( $switched );
		}

		$has_rtl_chars = static function ( string $txt ): bool {
			return 1 === preg_match( '/[\x{0600}-\x{06FF}]/u', $txt );
		};

		// Only honor global template overrides when they do not contain stray Persian text on a non-Persian target language.
		$cfg_subj = (string) ( $cfg['default_subject'] ?? '' );
		$cfg_body = (string) ( $cfg['default_body'] ?? '' );
		$cfg_cta  = (string) ( $cfg['default_cta_label'] ?? '' );
		if ( 'fa' !== $lang ) {
			if ( $has_rtl_chars( $cfg_subj ) ) {
				$cfg_subj = '';
			}
			if ( $has_rtl_chars( $cfg_body ) ) {
				$cfg_body = '';
			}
			if ( $has_rtl_chars( $cfg_cta ) ) {
				$cfg_cta = '';
			}
		}

		$tpl_subj = '' !== trim( $cfg_subj ) ? $cfg_subj : self::i18n( 'email_subj', $lang );
		$tpl_body = '' !== trim( $cfg_body ) ? $cfg_body : self::i18n( 'email_body', $lang );
		$tpl_cta  = '' !== trim( $cfg_cta ) ? $cfg_cta : self::i18n( 'email_cta', $lang );

		$is_override_only = ( '' !== trim( $lang_override ) ) || ( $override_product_id > 0 && $override_product_id !== (int) ( $state['override_product_id'] ?? 0 ) );
		$use_saved        = ! $is_override_only && ! empty( $state['customized'] );
		if ( $use_saved && 'fa' !== $lang ) {
			if ( $has_rtl_chars( (string) ( $state['subject'] ?? '' ) ) || $has_rtl_chars( (string) ( $state['body'] ?? '' ) ) ) {
				$use_saved = false;
			}
		}

		$subject = ( $use_saved && ! empty( $state['subject'] ) ) ? (string) $state['subject'] : strtr( $tpl_subj, $tokens );
		$body    = ( $use_saved && ! empty( $state['body'] ) ) ? (string) $state['body'] : strtr( $tpl_body, $tokens );
		$cta     = ( $use_saved && ! empty( $state['cta_label'] ) ) ? (string) $state['cta_label'] : $tpl_cta;

		$buyer_phone = (string) ( $pick['buyer_phone'] ?? get_user_meta( $user_id, 'billing_phone', true ) );
		$coupon_data = '' !== trim( $coupon ) ? self::get_coupon_details_by_code( $coupon ) : array();

		return array(
			'user_id'           => $user_id,
			'email'             => $user->user_email,
			'buyer_phone'       => $buyer_phone,
			'customer_name'     => $name,
			'lang'              => $lang,
			'loyalty_points'    => $points,
			'product_id'        => $prod->get_id(),
			'product_name'      => $prod->get_name(),
			'product_price'     => $clean_price,
			'product_stock'     => $stock_str,
			'product_url'       => $prod->get_permalink(),
			'product_image'     => $prod->get_image_id() ? (string) wp_get_attachment_image_url( $prod->get_image_id(), 'medium' ) : '',
			'source_product_id' => $src_id,
			'source_name'       => $prev_str,
			'source_price'      => $prev_price,
			'purchased_items'   => $items,
			'subject'           => $subject,
			'body'              => $body,
			'cta_label'         => $cta,
			'coupon_code'       => $coupon,
			'coupon_data'       => $coupon_data,
			'customized'        => ! empty( $state['customized'] ),
			'draft_saved_at'    => (int) ( $state['draft_saved_at'] ?? 0 ),
			'sent_at'           => (int) ( $state['sent_at'] ?? 0 ),
			'sent_count'        => (int) ( $state['sent_count'] ?? 0 ),
		);
	}

	/**
	 * Send the ready-to-send or customized Second-Purchase recommendation email through Loyalty_Notifications
	 * (sharing the exact SMTP, WooCommerce Mailer / Branded HTML service, sender settings, and logs).
	 * Optionally auto-generates a single-buyer locked WooCommerce coupon when configured.
	 *
	 * @param array<string, mixed> $overrides Optional edited subject/body/product_id/cta_label/coupon_code.
	 * @return array<string, mixed>
	 */
	public static function send_customer_email( int $user_id, array $overrides = array() ): array {
		$lang_ov = isset( $overrides['lang'] ) ? sanitize_key( (string) $overrides['lang'] ) : '';
		$draft   = self::get_customer_email_draft( $user_id, (int) ( $overrides['product_id'] ?? 0 ), $lang_ov );
		if ( empty( $draft ) || empty( $draft['email'] ) || ! is_email( $draft['email'] ) ) {
			return array( 'sent' => false, 'error' => __( 'Customer email or product is unavailable.', 'wsp-elementor-product' ) );
		}

		$cfg    = self::get_config();
		$coupon = array_key_exists( 'coupon_code', $overrides ) ? sanitize_text_field( (string) $overrides['coupon_code'] ) : (string) $draft['coupon_code'];

		// Auto-generate a single-buyer locked WC coupon on 1-click Send if enabled and no coupon is attached yet.
		if ( '' === trim( $coupon ) && 'yes' === ( $cfg['auto_coupon_on_send'] ?? 'no' ) ) {
			$days    = max( 1, absint( $cfg['auto_coupon_days'] ?? 14 ) );
			$created = self::create_or_update_customer_coupon(
				$user_id,
				array(
					'coupon_code'          => 'wsp-' . $user_id . '-' . strtolower( wp_generate_password( 5, false, false ) ),
					'discount_type'        => (string) ( $cfg['auto_coupon_type'] ?? 'percent' ),
					'coupon_amount'        => (string) ( $cfg['auto_coupon_amount'] ?? '10' ),
					'date_expires'         => gmdate( 'Y-m-d', time() + ( $days * DAY_IN_SECONDS ) ),
					'usage_limit'          => 1,
					'usage_limit_per_user' => 1,
					'require_user_match'   => 'yes',
					'locked_user_id'       => $user_id,
					'locked_email'         => (string) $draft['email'],
					'locked_phone'         => (string) $draft['buyer_phone'],
					'lock_match_mode'      => 'strict_all',
				)
			);
			if ( ! empty( $created['ok'] ) && ! empty( $created['coupon']['coupon_code'] ) ) {
				$coupon = (string) $created['coupon']['coupon_code'];
			}
		}

		$subject   = isset( $overrides['subject'] ) && '' !== trim( (string) $overrides['subject'] ) ? sanitize_text_field( (string) $overrides['subject'] ) : $draft['subject'];
		$body_text = isset( $overrides['body'] ) && '' !== trim( (string) $overrides['body'] ) ? wp_kses_post( (string) $overrides['body'] ) : $draft['body'];
		$cta_label = isset( $overrides['cta_label'] ) && '' !== trim( (string) $overrides['cta_label'] ) ? sanitize_text_field( (string) $overrides['cta_label'] ) : $draft['cta_label'];

		if ( '' !== trim( $coupon ) ) {
			$subject   = str_replace( '{coupon_code}', $coupon, $subject );
			$body_text = str_replace( '{coupon_code}', $coupon, $body_text );
		}

		$lang_code = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( (string) ( $draft['lang'] ?? 'en' ) )
			: (string) ( $draft['lang'] ?? 'en' );
		$rtl       = in_array( $lang_code, array( 'fa', 'ar', 'he' ), true );
		$dir       = $rtl ? 'rtl' : 'ltr';
		$align     = $rtl ? 'right' : 'left';
		$prod_url  = add_query_arg( 'wsp_src', 'second_purchase', $draft['product_url'] );

		$prof       = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_active_profile() : array();
		$em_accent  = sanitize_hex_color( (string) ( $prof['accent'] ?? '#1C1917' ) ) ?: '#1C1917';
		$em_gold    = sanitize_hex_color( (string) ( $prof['secondary'] ?? '#B8965A' ) ) ?: '#B8965A';
		$em_surface = sanitize_hex_color( (string) ( $prof['surface'] ?? '#FAF8F4' ) ) ?: '#FAF8F4';
		$em_border  = '#EAE2D3';
		$em_ink     = sanitize_hex_color( (string) ( $prof['text'] ?? '#1C1917' ) ) ?: '#1C1917';

		$inner_html  = '<div dir="' . esc_attr( $dir ) . '" style="text-align:' . esc_attr( $align ) . ';font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Tahoma,Arial,sans-serif;background:#ffffff;border:1px solid ' . esc_attr( $em_border ) . ';border-radius:14px;overflow:hidden;">';
		$inner_html .= '<div style="background:linear-gradient(135deg,' . esc_attr( $em_ink ) . ',' . esc_attr( $em_accent ) . ');padding:22px 26px;color:#ffffff;">';
		$inner_html .= '<div style="font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#e8d4ad;margin-bottom:6px;">' . esc_html( get_bloginfo( 'name' ) ) . '</div>';
		$inner_html .= '<h2 style="margin:0;font-size:18px;font-weight:700;color:#ffffff;">' . esc_html( $subject ) . '</h2></div>';
		$inner_html .= '<div style="padding:24px 26px;color:#334155;font-size:14px;line-height:1.7;">';
		$inner_html .= wpautop( wp_kses_post( preg_replace( '/\*\*(.*?)\*\*/', '<strong>$1</strong>', $body_text ) ) );

		// Featured Second Product Card inside email (including price + live stock + loyalty balance).
		$inner_html .= '<div style="margin:16px 0 20px;padding:16px;background:' . esc_attr( $em_surface ) . ';border:1px solid ' . esc_attr( $em_border ) . ';border-radius:12px;display:flex;gap:14px;align-items:center;">';
		if ( ! empty( $draft['product_image'] ) ) {
			$inner_html .= '<img src="' . esc_url( $draft['product_image'] ) . '" alt="" width="84" height="84" style="border-radius:10px;object-fit:contain;background:#fff;flex-shrink:0;" />';
		}
		$inner_html .= '<div><div style="font-size:15px;font-weight:700;color:' . esc_attr( $em_ink ) . ';margin-bottom:4px;">' . esc_html( $draft['product_name'] ) . '</div>';
		$inner_html .= '<div style="font-size:15px;font-weight:700;color:' . esc_attr( $em_gold ) . ';">' . esc_html( $draft['product_price'] ) . '</div>';
		$inner_html .= '<div style="font-size:12px;color:#0f766e;margin-top:3px;">' . esc_html( self::i18n( 'stock_label', $lang_code ) ) . ': <strong>' . esc_html( $draft['product_stock'] ) . '</strong></div>';
		if ( $draft['loyalty_points'] > 0 ) {
			$inner_html .= '<div style="font-size:12px;color:#059669;margin-top:3px;">' . esc_html( self::i18n( 'points_avail', $lang_code ) . ': ' . number_format_i18n( $draft['loyalty_points'] ) ) . '</div>';
		}
		$inner_html .= '</div></div>';

		if ( '' !== trim( $coupon ) ) {
			$inner_html .= '<div style="margin:14px 0;padding:10px 14px;background:' . esc_attr( $em_surface ) . ';border:1px dashed ' . esc_attr( $em_gold ) . ';border-radius:8px;text-align:center;font-size:13px;color:' . esc_attr( $em_ink ) . ';">';
			$inner_html .= esc_html( self::i18n( 'coupon_label', $lang_code ) ) . ' <strong style="font-size:15px;letter-spacing:.06em;">' . esc_html( strtoupper( $coupon ) ) . '</strong></div>';
		}

		$inner_html .= '<p style="text-align:center;margin:22px 0 8px;"><a href="' . esc_url( $prod_url ) . '" style="display:inline-block;padding:12px 26px;background:' . esc_attr( $em_accent ) . ';color:#ffffff;text-decoration:none;border-radius:10px;font-weight:700;">' . esc_html( $cta_label ) . '</a></p>';
		$inner_html .= '</div></div>';

		$sent     = false;
		$mail_msg = '';
		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( __NAMESPACE__ . '\\Loyalty_Notifications', 'deliver_custom_email' ) ) {
			$res      = Loyalty_Notifications::deliver_custom_email( $draft['email'], $subject, $inner_html, $lang_code, 'second_purchase' );
			$sent     = ! empty( $res['ok'] );
			$mail_msg = (string) ( $res['message'] ?? '' );
		} else {
			$full_fb  = '<!DOCTYPE html><html dir="' . esc_attr( $dir ) . '" lang="' . esc_attr( $lang_code ) . '"><head><meta charset="UTF-8"></head><body dir="' . esc_attr( $dir ) . '" style="margin:0;padding:24px 14px;background:#f4efe6;text-align:' . esc_attr( $align ) . ';"><div style="max-width:600px;margin:0 auto;">' . $inner_html . '</div></body></html>';
			$sent     = (bool) wp_mail( $draft['email'], $subject, $full_fb, array( 'Content-Type: text/html; charset=UTF-8' ) );
			$mail_msg = $sent ? __( 'Sent', 'wsp-elementor-product' ) : __( 'wp_mail failed.', 'wsp-elementor-product' );
		}

		$state = get_user_meta( $user_id, self::META_EMAIL_STATE, true );
		if ( ! is_array( $state ) ) {
			$state = array();
		}
		$state['override_product_id'] = (int) $draft['product_id'];
		$state['source_product_id']   = (int) $draft['source_product_id'];
		$state['coupon_code']         = $coupon;
		if ( ! empty( $overrides['edited'] ) ) {
			$state['customized'] = 1;
			$state['lang']       = $lang_code;
			$state['subject']    = $subject;
			$state['body']       = $body_text;
			$state['cta_label']  = $cta_label;
		} else {
			unset( $state['customized'], $state['subject'], $state['body'], $state['cta_label'], $state['lang'] );
		}
		if ( $sent ) {
			$state['sent_at']    = time();
			$state['sent_count'] = (int) ( $state['sent_count'] ?? 0 ) + 1;
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
				Admin_Hub::invalidate_action_counts_cache();
			}
		}
		update_user_meta( $user_id, self::META_EMAIL_STATE, $state );

		return array(
			'sent'       => $sent,
			'sent_at'    => (int) ( $state['sent_at'] ?? 0 ),
			'sent_count' => (int) ( $state['sent_count'] ?? 0 ),
			'email'      => $draft['email'],
			'error'      => $sent ? '' : ( $mail_msg ?: __( 'Email delivery failed. Check your SMTP settings in Loyalty Notifications.', 'wsp-elementor-product' ) ),
		);
	}

	/**
	 * Count unique registered customers from the past 30 days whose ready Second-Purchase email is unsent.
	 */
	public static function get_recent_pending_count(): int {
		if ( ! self::is_enabled() || ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$orders = wc_get_orders(
			array(
				'status'       => array( 'wc-completed', 'wc-processing', 'wc-on-hold' ),
				'date_created' => '>' . gmdate( 'Y-m-d H:i:s', time() - ( 30 * DAY_IN_SECONDS ) ),
				'limit'        => 50,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		$seen = array();
		$cnt  = 0;
		foreach ( (array) $orders as $order ) {
			if ( ! ( $order instanceof \WC_Order ) ) {
				continue;
			}
			$uid = (int) $order->get_customer_id();
			if ( $uid <= 0 || isset( $seen[ $uid ] ) ) {
				continue;
			}
			$seen[ $uid ] = true;
			$state        = get_user_meta( $uid, self::META_EMAIL_STATE, true );
			if ( empty( $state['sent_at'] ) ) {
				++$cnt;
			}
		}
		return $cnt;
	}

	/**
	 * Shortcode `[wsp_second_purchase]` for rendering the next-purchase spotlight card.
	 */
	public static function shortcode_second_purchase(): string {
		if ( ! is_user_logged_in() || ! self::is_enabled() ) {
			return '';
		}
		return self::render_account_second_purchase_card( get_current_user_id() );
	}

	/**
	 * Render Customer Account Spotlight Card (right beside loyalty points in Overview & Loyalty tabs).
	 */
	public static function render_account_second_purchase_card( int $user_id ): string {
		if ( $user_id <= 0 || ! self::is_enabled() ) {
			return '';
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_in_account'] ?? 'yes' ) ) {
			return '';
		}

		$pick = self::determine_second_purchase( $user_id );
		if ( empty( $pick['product_id'] ) ) {
			return '';
		}
		$prod = wc_get_product( (int) $pick['product_id'] );
		if ( ! ( $prod instanceof \WC_Product ) || ! $prod->is_visible() ) {
			return '';
		}

		if ( class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			Smart_Recommendations::enqueue_assets();
		}

		$lang     = ! empty( $pick['order_lang'] ) ? (string) $pick['order_lang'] : ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : 'en' );
		$rtl      = is_rtl() || in_array( $lang, array( 'fa', 'ar', 'he' ), true );
		$points   = ( 'yes' === ( $cfg['show_loyalty_balance'] ?? 'yes' ) && class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) )
			? (int) Loyalty_Points::get_user_balance( $user_id )
			: 0;
		$img_id   = $prod->get_image_id();
		$reason   = ! empty( $pick['reason'] ) ? self::i18n( 'reason_' . $pick['reason'], $lang ) : self::i18n( 'card_subtitle', $lang );
		$stock    = self::format_product_stock( $prod, $lang );
		$in_stock = $prod->is_in_stock();
		$reg_p    = (float) $prod->get_regular_price();
		$sale_p   = (float) $prod->get_sale_price();
		$save_pct = ( $prod->is_on_sale() && $reg_p > 0 && $sale_p > 0 && $sale_p < $reg_p )
			? (int) round( ( ( $reg_p - $sale_p ) / $reg_p ) * 100 )
			: 0;
		$cats     = wp_get_post_terms( $prod->get_id(), 'product_cat', array( 'fields' => 'names' ) );
		$cat_name = ( ! is_wp_error( $cats ) && ! empty( $cats ) ) ? (string) $cats[0] : '';

		ob_start();
		?>
		<section class="wsp-sp-card wsp-sp-spotlight <?php echo $rtl ? 'is-rtl' : 'is-ltr'; ?>" dir="<?php echo $rtl ? 'rtl' : 'ltr'; ?>">
			<div class="wsp-sp-spotlight-glow" aria-hidden="true"></div>
			<div class="wsp-sp-card-media">
				<?php if ( $save_pct > 0 ) : ?>
					<span class="wsp-sp-sale-tag">-<?php echo esc_html( (string) $save_pct ); ?>%</span>
				<?php endif; ?>
				<a href="<?php echo esc_url( $prod->get_permalink() ); ?>">
					<?php
					echo $img_id
						? wp_get_attachment_image(
							$img_id,
							'woocommerce_thumbnail',
							false,
							array(
								'loading' => 'lazy',
								'style'   => 'width:100%;height:100%;object-fit:contain;object-position:center;',
							)
						)
						: wc_placeholder_img( 'woocommerce_thumbnail' );
					?>
				</a>
			</div>
			<div class="wsp-sp-card-info">
				<div class="wsp-sp-card-top">
					<span class="wsp-sp-badge"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-1px;margin-inline-end:4px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><?php echo esc_html( self::i18n( 'card_badge', $lang ) ); ?></span>
					<?php if ( $points > 0 ) : ?>
						<span class="wsp-sp-pts"><?php echo esc_html( self::i18n( 'points_avail', $lang ) . ': ' . number_format_i18n( $points ) ); ?></span>
					<?php endif; ?>
					<span class="wsp-sp-stock-pill <?php echo $in_stock ? 'is-in' : 'is-out'; ?>">
						<i aria-hidden="true"></i><?php echo esc_html( $stock ); ?>
					</span>
				</div>
				<?php if ( '' !== $cat_name ) : ?>
					<div class="wsp-sp-cat-eyebrow"><?php echo esc_html( $cat_name ); ?></div>
				<?php endif; ?>
				<h4 class="wsp-sp-title"><a href="<?php echo esc_url( $prod->get_permalink() ); ?>"><?php echo esc_html( $prod->get_name() ); ?></a></h4>
				<p class="wsp-sp-reason"><?php echo esc_html( $reason ); ?></p>
				<div class="wsp-sp-foot">
					<div class="wsp-sp-price-wrap">
						<span class="wsp-sp-price"><?php echo wp_kses_post( $prod->get_price_html() ); ?></span>
					</div>
					<a href="<?php echo esc_url( $prod->get_permalink() ); ?>" class="wsp-sp-btn">
						<span><?php echo esc_html( self::i18n( 'shop_next', $lang ) ); ?></span>
						<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m12 5 7 7-7 7"/></svg>
					</a>
				</div>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Query buyers who have completed/processing/on-hold orders (paginated lightweight query).
	 *
	 * @return array<string, mixed>
	 */
	private static function get_eligible_buyers( int $page = 1, int $per_page = 15, string $search = '' ): array {
		global $wpdb;
		$offset = max( 0, ( $page - 1 ) * $per_page );

		$args = array(
			'number'  => $per_page,
			'offset'  => $offset,
			'orderby' => 'registered',
			'order'   => 'DESC',
			'fields'  => 'ID',
		);
		if ( '' !== $search ) {
			$args['search']         = '*' . $search . '*';
			$args['search_columns'] = array( 'user_login', 'user_email', 'display_name' );
		}

		$lookup = $wpdb->prefix . 'wc_customer_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$has_lookup = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lookup ) ) === $lookup );

		$user_ids = array();
		$total    = 0;

		if ( $has_lookup ) {
			$orders_tbl = $wpdb->prefix . 'wc_order_stats';
			$where      = 'c.user_id > 0';
			$params     = array();
			if ( '' !== $search ) {
				$like     = '%' . $wpdb->esc_like( $search ) . '%';
				$where   .= ' AND (c.email LIKE %s OR c.first_name LIKE %s OR c.last_name LIKE %s)';
				$params[] = $like;
				$params[] = $like;
				$params[] = $like;
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$has_orders_tbl = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $orders_tbl ) ) === $orders_tbl );
			if ( $has_orders_tbl ) {
				$sql_cnt = "SELECT COUNT(DISTINCT c.user_id) FROM {$lookup} c INNER JOIN {$orders_tbl} o ON o.customer_id = c.customer_id WHERE {$where} AND o.status IN ('wc-completed','wc-processing','wc-on-hold')";
				$sql_ids = "SELECT DISTINCT c.user_id FROM {$lookup} c INNER JOIN {$orders_tbl} o ON o.customer_id = c.customer_id WHERE {$where} AND o.status IN ('wc-completed','wc-processing','wc-on-hold') ORDER BY o.date_created DESC LIMIT %d OFFSET %d";
			} else {
				$sql_cnt = "SELECT COUNT(DISTINCT c.user_id) FROM {$lookup} c WHERE {$where}";
				$sql_ids = "SELECT DISTINCT c.user_id FROM {$lookup} c WHERE {$where} ORDER BY c.customer_id DESC LIMIT %d OFFSET %d";
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$total = (int) ( ! empty( $params ) ? $wpdb->get_var( $wpdb->prepare( $sql_cnt, $params ) ) : $wpdb->get_var( $sql_cnt ) );
			$p_ids = array_merge( $params, array( $per_page, $offset ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
			$user_ids = array_map( 'absint', (array) $wpdb->get_col( $wpdb->prepare( $sql_ids, $p_ids ) ) );
		} else {
			$uq       = new \WP_User_Query( $args );
			$user_ids = array_map( 'absint', (array) $uq->get_results() );
			$total    = (int) $uq->get_total();
		}

		return array(
			'user_ids' => array_values( array_filter( $user_ids ) ),
			'total'    => $total,
			'pages'    => max( 1, (int) ceil( $total / $per_page ) ),
		);
	}

	/**
	 * AJAX: Get fresh email draft (optionally after changing recommended product ID).
	 */
	public static function ajax_get_draft_preview(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );
		$uid     = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$prod_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$lang    = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : '';
		$draft   = self::get_customer_email_draft( $uid, $prod_id, $lang );
		if ( empty( $draft ) ) {
			wp_send_json_error( array( 'message' => __( 'Could not generate draft.', 'wsp-elementor-product' ) ) );
		}
		wp_send_json_success( $draft );
	}

	/**
	 * AJAX: Save admin edits as a draft reliably (returns updated draft payload so UI updates instantaneously).
	 */
	public static function ajax_save_draft(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );

		$uid = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		if ( $uid <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid buyer ID.', 'wsp-elementor-product' ) ) );
		}

		$state = get_user_meta( $uid, self::META_EMAIL_STATE, true );
		if ( ! is_array( $state ) ) {
			$state = array();
		}

		$prod_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		if ( $prod_id > 0 ) {
			$state['override_product_id'] = $prod_id;
		}
		$lang_raw = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : '';
		if ( '' !== $lang_raw ) {
			$state['lang'] = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::clamp_customer_lang( $lang_raw ) : $lang_raw;
		}
		$state['subject']        = sanitize_text_field( wp_unslash( (string) ( $_POST['subject'] ?? '' ) ) );
		$state['body']           = wp_kses_post( wp_unslash( (string) ( $_POST['body'] ?? '' ) ) );
		$state['cta_label']      = sanitize_text_field( wp_unslash( (string) ( $_POST['cta_label'] ?? '' ) ) );
		$state['coupon_code']    = sanitize_text_field( wp_unslash( (string) ( $_POST['coupon_code'] ?? '' ) ) );
		$state['customized']     = 1;
		$state['draft_saved_at'] = time();

		update_user_meta( $uid, self::META_EMAIL_STATE, $state );
		delete_user_meta( $uid, self::META_PICK_CACHE );

		wp_send_json_success(
			array(
				'saved'   => true,
				'draft'   => self::get_customer_email_draft( $uid ),
				'message' => __( 'Draft saved successfully.', 'wsp-elementor-product' ),
			)
		);
	}

	/**
	 * AJAX: Create or update a dedicated, full-featured, single-buyer WooCommerce Coupon from the Second-Purchase modal.
	 */
	public static function ajax_save_coupon(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );

		$uid = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		if ( $uid <= 0 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid buyer ID.', 'wsp-elementor-product' ) ) );
		}

		$params = array(
			'coupon_code'                => sanitize_text_field( wp_unslash( (string) ( $_POST['coupon_code'] ?? '' ) ) ),
			'discount_type'              => sanitize_key( wp_unslash( (string) ( $_POST['discount_type'] ?? 'percent' ) ) ),
			'coupon_amount'              => sanitize_text_field( wp_unslash( (string) ( $_POST['coupon_amount'] ?? '10' ) ) ),
			'description'                => sanitize_textarea_field( wp_unslash( (string) ( $_POST['description'] ?? '' ) ) ),
			'date_expires'               => sanitize_text_field( wp_unslash( (string) ( $_POST['date_expires'] ?? '' ) ) ),
			'free_shipping'              => ! empty( $_POST['free_shipping'] ) ? 'yes' : 'no',
			'individual_use'             => ! empty( $_POST['individual_use'] ) ? 'yes' : 'no',
			'exclude_sale_items'         => ! empty( $_POST['exclude_sale_items'] ) ? 'yes' : 'no',
			'minimum_amount'             => sanitize_text_field( wp_unslash( (string) ( $_POST['minimum_amount'] ?? '' ) ) ),
			'maximum_amount'             => sanitize_text_field( wp_unslash( (string) ( $_POST['maximum_amount'] ?? '' ) ) ),
			'usage_limit'                => sanitize_text_field( wp_unslash( (string) ( $_POST['usage_limit'] ?? '' ) ) ),
			'limit_usage_to_x_items'     => sanitize_text_field( wp_unslash( (string) ( $_POST['limit_usage_to_x_items'] ?? '' ) ) ),
			'usage_limit_per_user'       => sanitize_text_field( wp_unslash( (string) ( $_POST['usage_limit_per_user'] ?? '' ) ) ),
			'product_ids'                => sanitize_text_field( wp_unslash( (string) ( $_POST['product_ids'] ?? '' ) ) ),
			'exclude_product_ids'        => sanitize_text_field( wp_unslash( (string) ( $_POST['exclude_product_ids'] ?? '' ) ) ),
			'product_categories'         => sanitize_text_field( wp_unslash( (string) ( $_POST['product_categories'] ?? '' ) ) ),
			'exclude_product_categories' => sanitize_text_field( wp_unslash( (string) ( $_POST['exclude_product_categories'] ?? '' ) ) ),
			'email_restrictions'         => sanitize_text_field( wp_unslash( (string) ( $_POST['email_restrictions'] ?? '' ) ) ),
			'require_user_match'         => ! empty( $_POST['require_user_match'] ) ? 'yes' : 'no',
			'locked_user_id'             => isset( $_POST['locked_user_id'] ) ? absint( wp_unslash( $_POST['locked_user_id'] ) ) : $uid,
			'locked_email'               => sanitize_email( wp_unslash( (string) ( $_POST['locked_email'] ?? '' ) ) ),
			'locked_phone'               => sanitize_text_field( wp_unslash( (string) ( $_POST['locked_phone'] ?? '' ) ) ),
			'lock_match_mode'            => sanitize_key( wp_unslash( (string) ( $_POST['lock_match_mode'] ?? 'strict_all' ) ) ),
		);

		$res = self::create_or_update_customer_coupon( $uid, $params );
		if ( empty( $res['ok'] ) ) {
			wp_send_json_error( array( 'message' => (string) ( $res['message'] ?? __( 'Coupon save failed.', 'wsp-elementor-product' ) ) ) );
		}
		$res['draft'] = self::get_customer_email_draft( $uid );
		wp_send_json_success( $res );
	}

	/**
	 * AJAX: Send ready-to-send OR customized email immediately via Loyalty_Notifications mailer.
	 */
	public static function ajax_send_email(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );

		$uid       = isset( $_POST['user_id'] ) ? absint( wp_unslash( $_POST['user_id'] ) ) : 0;
		$overrides = array(
			'product_id' => isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0,
			'lang'       => isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : '',
			'subject'    => isset( $_POST['subject'] ) ? wp_unslash( (string) $_POST['subject'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'body'       => isset( $_POST['body'] ) ? wp_unslash( (string) $_POST['body'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'cta_label'  => isset( $_POST['cta_label'] ) ? wp_unslash( (string) $_POST['cta_label'] ) : '', // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'edited'     => ! empty( $_POST['edited'] ) ? 1 : 0,
		);
		if ( isset( $_POST['coupon_code'] ) ) {
			$overrides['coupon_code'] = wp_unslash( (string) $_POST['coupon_code'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		$res = self::send_customer_email( $uid, $overrides );
		if ( ! empty( $res['sent'] ) ) {
			$res['draft'] = self::get_customer_email_draft( $uid );
			wp_send_json_success( $res );
		}
		wp_send_json_error( array( 'message' => (string) ( $res['error'] ?? __( 'Delivery failed.', 'wsp-elementor-product' ) ) ) );
	}

	/**
	 * Register Hub submenu.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Second Purchase Recommendations & Ready Emails', 'wsp-elementor-product' ),
			__( 'Second Purchase', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Handle settings save.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );

		$cfg                         = self::get_config();
		$cfg['enabled']              = isset( $_POST['enabled'] ) ? 'yes' : 'no';
		$cfg['show_in_account']      = isset( $_POST['show_in_account'] ) ? 'yes' : 'no';
		$cfg['show_loyalty_balance'] = isset( $_POST['show_loyalty_balance'] ) ? 'yes' : 'no';
		$cfg['default_coupon']       = sanitize_text_field( wp_unslash( (string) ( $_POST['default_coupon'] ?? '' ) ) );
		$cfg['default_subject']      = sanitize_text_field( wp_unslash( (string) ( $_POST['default_subject'] ?? '' ) ) );
		$cfg['default_body']         = wp_kses_post( wp_unslash( (string) ( $_POST['default_body'] ?? '' ) ) );
		$cfg['default_cta_label']    = sanitize_text_field( wp_unslash( (string) ( $_POST['default_cta_label'] ?? '' ) ) );
		$cfg['auto_coupon_on_send']  = isset( $_POST['auto_coupon_on_send'] ) ? 'yes' : 'no';
		$cfg['auto_coupon_type']     = sanitize_key( wp_unslash( (string) ( $_POST['auto_coupon_type'] ?? 'percent' ) ) );
		$cfg['auto_coupon_amount']   = sanitize_text_field( wp_unslash( (string) ( $_POST['auto_coupon_amount'] ?? '10' ) ) );
		$cfg['auto_coupon_days']     = (string) max( 1, absint( wp_unslash( $_POST['auto_coupon_days'] ?? 14 ) ) );

		self::save_config( $cfg );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&sp_saved=1' ) );
		exit;
	}

	/**
	 * Render Admin Hub page for Second Purchase Recommendations, Purchased Items Dropdown & Full Dedicated WC Coupons.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}

		$cfg    = self::get_config();
		$paged  = isset( $_GET['paged'] ) ? max( 1, absint( wp_unslash( $_GET['paged'] ) ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$buyers = self::get_eligible_buyers( $paged, 15, $search );
		$nonce  = wp_create_nonce( self::NONCE_ADMIN );

		$prod_choices = function_exists( 'wc_get_products' ) ? (array) wc_get_products(
			array(
				'limit'   => 300,
				'status'  => 'publish',
				'orderby' => 'title',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		) : array();

		$cat_choices = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'number'     => 100,
			)
		);
		if ( ! is_array( $cat_choices ) ) {
			$cat_choices = array();
		}
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<?php if ( isset( $_GET['sp_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Second-Purchase settings & default email template saved.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Ready-to-Send & Editable Second-Purchase Email Queue', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Inspect every buyer’s purchased products via dropdown with direct product/order links, attach dedicated WooCommerce coupons locked strictly to their User ID, Email & Phone, and send localized emails through Loyalty Notifications.', 'wsp-elementor-product' ); ?></p>
					</div>
					<form method="get" style="display:flex;gap:8px;">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
						<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>" placeholder="<?php esc_attr_e( 'Search buyer name or email...', 'wsp-elementor-product' ); ?>" />
						<button type="submit" class="button"><?php esc_html_e( 'Filter', 'wsp-elementor-product' ); ?></button>
					</form>
				</div>

				<?php if ( empty( $buyers['user_ids'] ) ) : ?>
					<p class="wsp-hub-muted"><?php esc_html_e( 'No registered buyers with completed/processing orders found yet.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<div style="overflow-x:auto;">
						<table class="widefat striped" style="border-radius:8px;overflow:hidden;">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Customer & Order Lang', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Loyalty Points', 'wsp-elementor-product' ); ?></th>
									<th style="min-width:250px;"><?php esc_html_e( 'Previous Purchase & Paid Price', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Recommended 2nd Product & Stock', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Email Status', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'wsp-elementor-product' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $buyers['user_ids'] as $uid ) :
									$draft = self::get_customer_email_draft( (int) $uid );
									if ( empty( $draft ) ) {
										continue;
									}
									$p_items    = is_array( $draft['purchased_items'] ?? null ) ? $draft['purchased_items'] : array();
									$first_item = $p_items[0] ?? null;
									?>
									<tr data-sp-row="<?php echo esc_attr( (string) $uid ); ?>">
										<td>
											<strong><?php echo esc_html( (string) $draft['customer_name'] ); ?></strong>
											<span class="wsp-dep-badge is-ok" style="font-size:10px;padding:1px 6px;"><?php echo esc_html( strtoupper( (string) $draft['lang'] ) ); ?></span>
											<span class="wsp-hub-muted" style="font-size:11px;">#<?php echo esc_html( (string) $uid ); ?></span><br>
											<span class="wsp-hub-muted"><?php echo esc_html( (string) $draft['email'] ); ?></span>
											<?php if ( ! empty( $draft['buyer_phone'] ) ) : ?>
												<br><span class="wsp-hub-muted" style="font-size:11px;">☎ <?php echo esc_html( (string) $draft['buyer_phone'] ); ?></span>
											<?php endif; ?>
										</td>
										<td><strong>★ <?php echo esc_html( number_format_i18n( (int) $draft['loyalty_points'] ) ); ?></strong></td>
										<td class="wsp-sp-prev-cell">
											<?php if ( ! empty( $p_items ) ) : ?>
												<select class="wsp-sp-prev-select" style="width:100%;max-width:290px;font-size:12px;">
													<?php foreach ( $p_items as $idx => $pi ) :
														$lbl = (string) $pi['name'];
														if ( '' !== (string) ( $pi['paid_price'] ?? '' ) ) {
															$lbl .= ' — ' . (string) $pi['paid_price'];
														}
														if ( (int) ( $pi['qty'] ?? 1 ) > 1 ) {
															$lbl .= ' ×' . (int) $pi['qty'];
														}
														if ( ! empty( $pi['order_id'] ) ) {
															$lbl .= ' (#' . (int) $pi['order_id'] . ')';
														}
														?>
														<option value="<?php echo esc_attr( (string) $idx ); ?>" data-item="<?php echo esc_attr( wp_json_encode( $pi ) ); ?>">
															<?php echo esc_html( $lbl ); ?>
														</option>
													<?php endforeach; ?>
												</select>
												<div class="wsp-sp-prev-links" style="margin-top:5px;font-size:11.5px;display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
													<?php if ( ! empty( $first_item['product_url'] ) ) : ?>
														<a class="wsp-sp-prev-prod-link" href="<?php echo esc_url( (string) $first_item['product_url'] ); ?>" target="_blank" rel="noopener" style="font-weight:600;text-decoration:none;">↗ <?php esc_html_e( 'View Product', 'wsp-elementor-product' ); ?></a>
													<?php else : ?>
														<a class="wsp-sp-prev-prod-link" href="#" target="_blank" rel="noopener" style="display:none;font-weight:600;text-decoration:none;">↗ <?php esc_html_e( 'View Product', 'wsp-elementor-product' ); ?></a>
													<?php endif; ?>
													<?php if ( ! empty( $first_item['edit_order_url'] ) ) : ?>
														<a class="wsp-sp-prev-order-link wsp-hub-muted" href="<?php echo esc_url( (string) $first_item['edit_order_url'] ); ?>" target="_blank" rel="noopener">#<?php echo esc_html( (string) $first_item['order_id'] ); ?></a>
													<?php endif; ?>
													<span class="wsp-sp-prev-meta wsp-hub-muted">
														<?php echo esc_html( (string) ( $first_item['paid_price'] ?? '' ) ); ?>
														<?php if ( ! empty( $first_item['order_date'] ) ) : ?>
															· <?php echo esc_html( (string) $first_item['order_date'] ); ?>
														<?php endif; ?>
													</span>
												</div>
											<?php else : ?>
												<strong><?php echo esc_html( (string) $draft['source_name'] ); ?></strong>
												<?php if ( '' !== (string) $draft['source_price'] && '—' !== (string) $draft['source_price'] ) : ?>
													<br><span class="wsp-hub-muted"><?php esc_html_e( 'Paid:', 'wsp-elementor-product' ); ?> <?php echo esc_html( (string) $draft['source_price'] ); ?></span>
												<?php endif; ?>
											<?php endif; ?>
										</td>
										<td class="wsp-sp-rec-cell">
											<a href="<?php echo esc_url( (string) $draft['product_url'] ); ?>" target="_blank" rel="noopener"><strong><?php echo esc_html( (string) $draft['product_name'] ); ?></strong></a>
											<br><span class="wsp-hub-muted"><?php echo esc_html( (string) $draft['product_price'] ); ?> · <strong style="color:#0f766e;"><?php echo esc_html( (string) $draft['product_stock'] ); ?></strong></span>
											<?php if ( ! empty( $draft['coupon_code'] ) ) : ?>
												<br><span class="wsp-dep-badge is-ok" style="font-size:10.5px;">🎟 <?php echo esc_html( strtoupper( (string) $draft['coupon_code'] ) ); ?></span>
											<?php endif; ?>
											<?php if ( ! empty( $draft['customized'] ) ) : ?>
												<span class="wsp-dep-badge is-ok"><?php esc_html_e( 'Edited', 'wsp-elementor-product' ); ?></span>
											<?php endif; ?>
										</td>
										<td class="wsp-sp-status-cell">
											<?php if ( ! empty( $draft['sent_at'] ) ) : ?>
												<span class="wsp-dep-badge is-ok"><?php echo esc_html( sprintf( __( 'Sent (%dx)', 'wsp-elementor-product' ), (int) $draft['sent_count'] ) ); ?></span><br>
												<span class="wsp-hub-muted"><?php echo esc_html( wp_date( get_option( 'date_format' ), (int) $draft['sent_at'] ) ); ?></span>
											<?php elseif ( ! empty( $draft['draft_saved_at'] ) ) : ?>
												<span class="wsp-dep-badge is-ok"><?php esc_html_e( 'Draft Saved', 'wsp-elementor-product' ); ?></span>
											<?php else : ?>
												<span class="wsp-dep-badge is-warn"><?php esc_html_e( 'Ready to Send', 'wsp-elementor-product' ); ?></span>
											<?php endif; ?>
										</td>
										<td style="white-space:nowrap;">
											<button type="button" class="button button-primary wsp-sp-send-now" data-uid="<?php echo esc_attr( (string) $uid ); ?>">
												<?php esc_html_e( 'Send Ready Email', 'wsp-elementor-product' ); ?>
											</button>
											<button type="button" class="button wsp-sp-open-editor"
												data-uid="<?php echo esc_attr( (string) $uid ); ?>"
												data-draft="<?php echo esc_attr( wp_json_encode( $draft ) ); ?>">
												<?php esc_html_e( 'Edit & Send', 'wsp-elementor-product' ); ?>
											</button>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<?php if ( (int) $buyers['pages'] > 1 ) : ?>
						<div class="tablenav bottom">
							<div class="tablenav-pages">
								<?php
								echo wp_kses_post(
									paginate_links(
										array(
											'base'      => add_query_arg( 'paged', '%#%' ),
											'format'    => '',
											'prev_text' => '&laquo;',
											'next_text' => '&raquo;',
											'total'     => (int) $buyers['pages'],
											'current'   => $paged,
										)
									)
								);
								?>
							</div>
						</div>
					<?php endif; ?>
				<?php endif; ?>
			</section>

			<!-- Inline Email Editor + Full WooCommerce Per-Buyer Coupon Builder Modal -->
			<div id="wsp-sp-editor-modal" style="display:none;position:fixed;inset:0;background:rgba(15,23,42,.55);z-index:100100;align-items:center;justify-content:center;padding:20px;">
				<div style="background:#fff;border-radius:14px;max-width:860px;width:100%;max-height:92vh;overflow:auto;padding:24px;box-shadow:0 25px 60px rgba(0,0,0,.32);">
					<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:14px;border-bottom:1px solid #e2e8f0;padding-bottom:10px;">
						<div>
							<h3 style="margin:0;"><?php esc_html_e( 'Customize Second-Purchase Email & Dedicated WooCommerce Coupon', 'wsp-elementor-product' ); ?></h3>
							<small id="wsp-sp-ed-meta" style="color:#64748b;"></small>
						</div>
						<button type="button" class="button" id="wsp-sp-modal-close">&times;</button>
					</div>
					<input type="hidden" id="wsp-sp-ed-uid" value="0" />
					<?php $sp_site_langs = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_frontend_languages() : array( 'en' ); ?>
					<div style="display:grid;gap:12px;">
						<div style="display:grid;grid-template-columns:2fr 1fr;gap:12px;">
							<label>
								<strong><?php esc_html_e( 'Recommended 2nd Product', 'wsp-elementor-product' ); ?></strong><br>
								<select id="wsp-sp-ed-product" style="width:100%;margin-top:4px;">
									<?php foreach ( $prod_choices as $pc ) : ?>
										<option value="<?php echo esc_attr( (string) $pc->get_id() ); ?>">
											<?php echo esc_html( $pc->get_name() . ' — ' . wp_strip_all_tags( html_entity_decode( (string) $pc->get_price_html(), ENT_QUOTES, 'UTF-8' ) ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</label>
							<label>
								<strong><?php esc_html_e( 'Email Language (Active Site Languages)', 'wsp-elementor-product' ); ?></strong><br>
								<select id="wsp-sp-ed-lang" style="width:100%;margin-top:4px;">
									<?php foreach ( $sp_site_langs as $slc ) : ?>
										<option value="<?php echo esc_attr( $slc ); ?>">
											<?php echo esc_html( Polylang_Compat::get_language_display( $slc ) ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</label>
						</div>
						<label>
							<strong><?php esc_html_e( 'Email Subject', 'wsp-elementor-product' ); ?></strong><br>
							<input type="text" id="wsp-sp-ed-subject" style="width:100%;margin-top:4px;" />
						</label>
						<label>
							<strong><?php esc_html_e( 'Email Message Body', 'wsp-elementor-product' ); ?></strong><br>
							<textarea id="wsp-sp-ed-body" rows="5" style="width:100%;margin-top:4px;"></textarea>
						</label>
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:12px;">
							<label>
								<strong><?php esc_html_e( 'Button CTA Text', 'wsp-elementor-product' ); ?></strong><br>
								<input type="text" id="wsp-sp-ed-cta" style="width:100%;margin-top:4px;" />
							</label>
							<label>
								<strong><?php esc_html_e( 'Attached Coupon Code (Optional)', 'wsp-elementor-product' ); ?></strong><br>
								<div style="display:flex;gap:6px;margin-top:4px;">
									<input type="text" id="wsp-sp-ed-coupon" style="flex:1;" placeholder="WSP-..." />
									<button type="button" class="button" id="wsp-sp-cpn-gen"><?php esc_html_e( 'Generate', 'wsp-elementor-product' ); ?></button>
								</div>
							</label>
						</div>

						<!-- Full Unrestricted WooCommerce Coupon Builder (Locked Strictly to Buyer) -->
						<details id="wsp-sp-coupon-builder" open style="background:#FAF8F4;border:1px solid #EAE2D3;border-radius:10px;padding:14px;">
							<summary style="cursor:pointer;font-weight:700;color:#1C1917;font-size:13.5px;display:flex;justify-content:space-between;align-items:center;">
								<span>🎟 <?php esc_html_e( 'Dedicated WooCommerce Coupon Builder (Full Controls & Single-Buyer Lock)', 'wsp-elementor-product' ); ?></span>
								<a id="wsp-sp-cpn-wc-link" href="#" target="_blank" rel="noopener" style="display:none;font-size:12px;font-weight:600;">↗ <?php esc_html_e( 'Edit in WooCommerce', 'wsp-elementor-product' ); ?></a>
							</summary>

							<div style="margin-top:12px;display:grid;gap:10px;">
								<div style="display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;">
									<label>
										<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Discount Type', 'wsp-elementor-product' ); ?></span><br>
										<select id="wsp-sp-cpn-type" style="width:100%;margin-top:3px;">
											<option value="percent"><?php esc_html_e( 'Percentage discount (%)', 'wsp-elementor-product' ); ?></option>
											<option value="fixed_cart"><?php esc_html_e( 'Fixed cart discount', 'wsp-elementor-product' ); ?></option>
											<option value="fixed_product"><?php esc_html_e( 'Fixed product discount', 'wsp-elementor-product' ); ?></option>
										</select>
									</label>
									<label>
										<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Coupon Amount', 'wsp-elementor-product' ); ?></span><br>
										<input type="number" step="0.01" min="0" id="wsp-sp-cpn-amount" value="10" style="width:100%;margin-top:3px;" />
									</label>
									<label>
										<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Expiry Date (Optional)', 'wsp-elementor-product' ); ?></span><br>
										<div style="display:flex;gap:4px;margin-top:3px;">
											<input type="date" id="wsp-sp-cpn-expiry" style="flex:1;" />
											<button type="button" class="button button-small wsp-sp-exp-quick" data-days="7">+7d</button>
											<button type="button" class="button button-small wsp-sp-exp-quick" data-days="30">+30d</button>
										</div>
									</label>
								</div>

								<label>
									<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Coupon Description', 'wsp-elementor-product' ); ?></span><br>
									<input type="text" id="wsp-sp-cpn-desc" style="width:100%;margin-top:3px;" placeholder="<?php esc_attr_e( 'Internal WooCommerce coupon note...', 'wsp-elementor-product' ); ?>" />
								</label>

								<div style="display:flex;gap:16px;flex-wrap:wrap;padding:6px 0;">
									<label><input type="checkbox" id="wsp-sp-cpn-freeship" /> <?php esc_html_e( 'Allow free shipping', 'wsp-elementor-product' ); ?></label>
									<label><input type="checkbox" id="wsp-sp-cpn-indiv" checked /> <?php esc_html_e( 'Individual use only (cannot combine with other coupons)', 'wsp-elementor-product' ); ?></label>
									<label><input type="checkbox" id="wsp-sp-cpn-exsale" /> <?php esc_html_e( 'Exclude sale items', 'wsp-elementor-product' ); ?></label>
								</div>

								<div style="display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;">
									<label>
										<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Min Spend', 'wsp-elementor-product' ); ?></span><br>
										<input type="number" step="0.01" min="0" id="wsp-sp-cpn-min" placeholder="—" style="width:100%;margin-top:3px;" />
									</label>
									<label>
										<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Max Spend', 'wsp-elementor-product' ); ?></span><br>
										<input type="number" step="0.01" min="0" id="wsp-sp-cpn-max" placeholder="—" style="width:100%;margin-top:3px;" />
									</label>
									<label>
										<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Usage Limit (Total)', 'wsp-elementor-product' ); ?></span><br>
										<input type="number" min="0" id="wsp-sp-cpn-ulim" value="1" style="width:100%;margin-top:3px;" />
									</label>
									<label>
										<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Limit X Items', 'wsp-elementor-product' ); ?></span><br>
										<input type="number" min="0" id="wsp-sp-cpn-xlim" placeholder="∞" style="width:100%;margin-top:3px;" />
									</label>
									<label>
										<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Limit Per User', 'wsp-elementor-product' ); ?></span><br>
										<input type="number" min="0" id="wsp-sp-cpn-plim" value="1" style="width:100%;margin-top:3px;" />
									</label>
								</div>

								<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
									<div>
										<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Allowed Products', 'wsp-elementor-product' ); ?> <button type="button" class="button-link" id="wsp-sp-pick-rec-prod" style="font-size:11px;"><?php esc_html_e( '(+ Only 2nd Pick)', 'wsp-elementor-product' ); ?></button></span>
										<input type="search" class="wsp-sp-select-filter" data-target="wsp-sp-cpn-prods" placeholder="<?php esc_attr_e( 'Search products...', 'wsp-elementor-product' ); ?>" style="width:100%;margin-top:3px;font-size:11.5px;min-height:26px;" />
										<select id="wsp-sp-cpn-prods" multiple size="3" style="width:100%;margin-top:3px;">
											<?php foreach ( $prod_choices as $pc ) : ?>
												<option value="<?php echo esc_attr( (string) $pc->get_id() ); ?>"><?php echo esc_html( $pc->get_name() ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<div>
										<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Excluded Products', 'wsp-elementor-product' ); ?></span>
										<input type="search" class="wsp-sp-select-filter" data-target="wsp-sp-cpn-exprods" placeholder="<?php esc_attr_e( 'Search products...', 'wsp-elementor-product' ); ?>" style="width:100%;margin-top:3px;font-size:11.5px;min-height:26px;" />
										<select id="wsp-sp-cpn-exprods" multiple size="3" style="width:100%;margin-top:3px;">
											<?php foreach ( $prod_choices as $pc ) : ?>
												<option value="<?php echo esc_attr( (string) $pc->get_id() ); ?>"><?php echo esc_html( $pc->get_name() ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
								</div>

								<div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
									<label>
										<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Allowed Product Categories', 'wsp-elementor-product' ); ?></span><br>
										<select id="wsp-sp-cpn-cats" multiple size="3" style="width:100%;margin-top:3px;">
											<?php foreach ( $cat_choices as $cc ) : ?>
												<option value="<?php echo esc_attr( (string) $cc->term_id ); ?>"><?php echo esc_html( $cc->name ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
									<label>
										<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'Excluded Product Categories', 'wsp-elementor-product' ); ?></span><br>
										<select id="wsp-sp-cpn-excats" multiple size="3" style="width:100%;margin-top:3px;">
											<?php foreach ( $cat_choices as $cc ) : ?>
												<option value="<?php echo esc_attr( (string) $cc->term_id ); ?>"><?php echo esc_html( $cc->name ); ?></option>
											<?php endforeach; ?>
										</select>
									</label>
								</div>

								<label>
									<span style="font-size:12px;font-weight:600;"><?php esc_html_e( 'WooCommerce Allowed Emails (Comma-separated)', 'wsp-elementor-product' ); ?></span><br>
									<input type="text" id="wsp-sp-cpn-emails" style="width:100%;margin-top:3px;" />
								</label>

								<!-- Strict Single-Buyer Lock Section -->
								<div style="background:#FAF8F4;border:1px solid #EAE2D3;border-radius:8px;padding:10px 12px;">
									<label style="font-weight:700;color:#1C1917;display:block;margin-bottom:8px;">
										<input type="checkbox" id="wsp-sp-cpn-lock-req" checked />
										<?php esc_html_e( 'Enforce Strict Single-Buyer Security Lock (User ID + Email + Phone)', 'wsp-elementor-product' ); ?>
									</label>
									<div style="display:grid;grid-template-columns:100px 1fr 1fr 1fr;gap:8px;">
										<label>
											<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'User ID', 'wsp-elementor-product' ); ?></span><br>
											<input type="number" min="0" id="wsp-sp-cpn-lock-uid" style="width:100%;margin-top:2px;" />
										</label>
										<label>
											<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Locked Email', 'wsp-elementor-product' ); ?></span><br>
											<input type="email" id="wsp-sp-cpn-lock-email" style="width:100%;margin-top:2px;" />
										</label>
										<label>
											<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Locked Phone', 'wsp-elementor-product' ); ?></span><br>
											<input type="text" id="wsp-sp-cpn-lock-phone" style="width:100%;margin-top:2px;" />
										</label>
										<label>
											<span style="font-size:11.5px;font-weight:600;"><?php esc_html_e( 'Match Mode', 'wsp-elementor-product' ); ?></span><br>
											<select id="wsp-sp-cpn-lock-mode" style="width:100%;margin-top:2px;">
												<option value="strict_all"><?php esc_html_e( 'Strict (ID + Email + Phone)', 'wsp-elementor-product' ); ?></option>
												<option value="account_and_contact"><?php esc_html_e( 'Account + Email/Phone', 'wsp-elementor-product' ); ?></option>
											</select>
										</label>
									</div>
								</div>

								<div style="display:flex;justify-content:space-between;align-items:center;gap:10px;">
									<span id="wsp-sp-cpn-feedback" style="font-size:12px;font-weight:600;"></span>
									<button type="button" class="button button-secondary" id="wsp-sp-cpn-save-btn">
										🎟 <?php esc_html_e( 'Create / Update Dedicated WC Coupon', 'wsp-elementor-product' ); ?>
									</button>
								</div>
							</div>
						</details>

						<div style="display:flex;gap:10px;justify-content:flex-end;margin-top:4px;">
							<button type="button" class="button" id="wsp-sp-ed-save"><?php esc_html_e( 'Save Draft Only', 'wsp-elementor-product' ); ?></button>
							<button type="button" class="button button-primary" id="wsp-sp-ed-send"><?php esc_html_e( 'Send Customized Email', 'wsp-elementor-product' ); ?></button>
						</div>
						<div id="wsp-sp-ed-feedback" style="font-weight:600;"></div>
					</div>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADMIN ); ?>" />
				<?php wp_nonce_field( self::NONCE_ADMIN ); ?>
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Default Template, Storefront Spotlight & Auto-Coupon Settings', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Leave template fields blank to automatically use localized ready-to-send copy in the customer’s exact order language (English, German, French, or Persian).', 'wsp-elementor-product' ); ?></p>
					</div>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Settings', 'wsp-elementor-product' ); ?></button>
				</div>
				<div class="wsp-hub-form-grid">
					<label class="wsp-hub-check"><input type="checkbox" name="enabled" value="1" <?php checked( 'yes', $cfg['enabled'] ); ?> /> <span><?php esc_html_e( 'Enable Second-Purchase Recommendation Engine', 'wsp-elementor-product' ); ?></span></label>
					<label class="wsp-hub-check"><input type="checkbox" name="show_in_account" value="1" <?php checked( 'yes', $cfg['show_in_account'] ); ?> /> <span><?php esc_html_e( 'Display Best Next Purchase Beside Loyalty Points in My Account', 'wsp-elementor-product' ); ?></span></label>
					<label class="wsp-hub-check"><input type="checkbox" name="show_loyalty_balance" value="1" <?php checked( 'yes', $cfg['show_loyalty_balance'] ); ?> /> <span><?php esc_html_e( 'Include Customer Loyalty Points Balance in Card & Email', 'wsp-elementor-product' ); ?></span></label>
					<label class="wsp-hub-check"><input type="checkbox" name="auto_coupon_on_send" value="1" <?php checked( 'yes', $cfg['auto_coupon_on_send'] ?? 'no' ); ?> /> <span><?php esc_html_e( 'Auto-Generate Single-Buyer Locked WC Coupon on "Send Ready Email" (When No Coupon Attached)', 'wsp-elementor-product' ); ?></span></label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Auto-Coupon Discount Type', 'wsp-elementor-product' ); ?></span>
						<select name="auto_coupon_type">
							<option value="percent" <?php selected( 'percent', $cfg['auto_coupon_type'] ?? 'percent' ); ?>><?php esc_html_e( 'Percentage (%)', 'wsp-elementor-product' ); ?></option>
							<option value="fixed_cart" <?php selected( 'fixed_cart', $cfg['auto_coupon_type'] ?? 'percent' ); ?>><?php esc_html_e( 'Fixed Cart', 'wsp-elementor-product' ); ?></option>
							<option value="fixed_product" <?php selected( 'fixed_product', $cfg['auto_coupon_type'] ?? 'percent' ); ?>><?php esc_html_e( 'Fixed Product', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>
					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Auto-Coupon Amount & Valid Days', 'wsp-elementor-product' ); ?></span>
						<div style="display:flex;gap:8px;">
							<input type="number" step="0.01" min="0" name="auto_coupon_amount" value="<?php echo esc_attr( (string) ( $cfg['auto_coupon_amount'] ?? '10' ) ); ?>" style="width:50%;" />
							<input type="number" min="1" name="auto_coupon_days" value="<?php echo esc_attr( (string) ( $cfg['auto_coupon_days'] ?? '14' ) ); ?>" style="width:50%;" title="<?php esc_attr_e( 'Expiry Days', 'wsp-elementor-product' ); ?>" />
						</div>
					</label>

					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Default Second-Purchase Coupon Code (Optional)', 'wsp-elementor-product' ); ?></span>
						<input type="text" name="default_coupon" value="<?php echo esc_attr( (string) $cfg['default_coupon'] ); ?>" placeholder="WELCOMEBACK10" />
					</label>
					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Default Email Subject Override', 'wsp-elementor-product' ); ?></span>
						<input type="text" name="default_subject" value="<?php echo esc_attr( (string) $cfg['default_subject'] ); ?>" placeholder="{customer_name}, ..." />
					</label>
					<label class="wsp-hub-field">
						<span><?php esc_html_e( 'Default CTA Label Override', 'wsp-elementor-product' ); ?></span>
						<input type="text" name="default_cta_label" value="<?php echo esc_attr( (string) $cfg['default_cta_label'] ); ?>" />
					</label>
					<label class="wsp-hub-field" style="grid-column:1/-1;">
						<span><?php esc_html_e( 'Default Email Body Override (Placeholders: {customer_name}, {product_name}, {product_price}, {product_stock}, {loyalty_points}, {coupon_code})', 'wsp-elementor-product' ); ?></span>
						<textarea name="default_body" rows="4"><?php echo esc_textarea( (string) $cfg['default_body'] ); ?></textarea>
					</label>
				</div>
			</form>
		</div>

		<script>
		(function(){
			var modal = document.getElementById('wsp-sp-editor-modal');
			var ajaxUrl = <?php echo wp_json_encode( admin_url( 'admin-ajax.php' ) ); ?>;
			var nonce = <?php echo wp_json_encode( $nonce ); ?>;
			var uidEl = document.getElementById('wsp-sp-ed-uid');
			var metaEl = document.getElementById('wsp-sp-ed-meta');
			var prodEl = document.getElementById('wsp-sp-ed-product');
			var langEl = document.getElementById('wsp-sp-ed-lang');
			var subjEl = document.getElementById('wsp-sp-ed-subject');
			var bodyEl = document.getElementById('wsp-sp-ed-body');
			var ctaEl = document.getElementById('wsp-sp-ed-cta');
			var cpnEl = document.getElementById('wsp-sp-ed-coupon');
			var fbEl = document.getElementById('wsp-sp-ed-feedback');

			// Coupon Builder Controls
			var cpnWcLink = document.getElementById('wsp-sp-cpn-wc-link');
			var cpnType = document.getElementById('wsp-sp-cpn-type');
			var cpnAmt = document.getElementById('wsp-sp-cpn-amount');
			var cpnExp = document.getElementById('wsp-sp-cpn-expiry');
			var cpnDesc = document.getElementById('wsp-sp-cpn-desc');
			var cpnFreeShip = document.getElementById('wsp-sp-cpn-freeship');
			var cpnIndiv = document.getElementById('wsp-sp-cpn-indiv');
			var cpnExSale = document.getElementById('wsp-sp-cpn-exsale');
			var cpnMin = document.getElementById('wsp-sp-cpn-min');
			var cpnMax = document.getElementById('wsp-sp-cpn-max');
			var cpnUlim = document.getElementById('wsp-sp-cpn-ulim');
			var cpnXlim = document.getElementById('wsp-sp-cpn-xlim');
			var cpnPlim = document.getElementById('wsp-sp-cpn-plim');
			var cpnProds = document.getElementById('wsp-sp-cpn-prods');
			var cpnExProds = document.getElementById('wsp-sp-cpn-exprods');
			var cpnCats = document.getElementById('wsp-sp-cpn-cats');
			var cpnExCats = document.getElementById('wsp-sp-cpn-excats');
			var cpnEmails = document.getElementById('wsp-sp-cpn-emails');
			var cpnLockReq = document.getElementById('wsp-sp-cpn-lock-req');
			var cpnLockUid = document.getElementById('wsp-sp-cpn-lock-uid');
			var cpnLockEmail = document.getElementById('wsp-sp-cpn-lock-email');
			var cpnLockPhone = document.getElementById('wsp-sp-cpn-lock-phone');
			var cpnLockMode = document.getElementById('wsp-sp-cpn-lock-mode');
			var cpnFb = document.getElementById('wsp-sp-cpn-feedback');

			function post(action, data, cb) {
				var fd = new FormData();
				fd.append('action', action);
				fd.append('nonce', nonce);
				Object.keys(data).forEach(function(k){ fd.append(k, data[k]); });
				fetch(ajaxUrl, { method:'POST', body:fd, credentials:'same-origin' })
					.then(function(r){ return r.json(); })
					.then(cb)
					.catch(function(){ cb({ success:false, data:{ message:'Network error' } }); });
			}

			function setMultiSelect(sel, ids) {
				if (!sel) return;
				var idSet = (ids || []).map(function(v){ return String(v); });
				Array.prototype.forEach.call(sel.options, function(opt){
					opt.selected = idSet.indexOf(opt.value) !== -1;
				});
			}

			function getMultiSelectCsv(sel) {
				if (!sel) return '';
				return Array.prototype.filter.call(sel.options, function(o){ return o.selected; }).map(function(o){ return o.value; }).join(',');
			}

			function populateCouponFields(d) {
				var c = (d && d.coupon_data && d.coupon_data.coupon_id) ? d.coupon_data : null;
				if (cpnFb) cpnFb.textContent = '';
				if (c) {
					cpnEl.value = c.coupon_code || d.coupon_code || '';
					cpnType.value = c.discount_type || 'percent';
					cpnAmt.value = c.coupon_amount || '10';
					cpnExp.value = c.date_expires || '';
					cpnDesc.value = c.description || '';
					cpnFreeShip.checked = (c.free_shipping === 'yes');
					cpnIndiv.checked = (c.individual_use === 'yes');
					cpnExSale.checked = (c.exclude_sale_items === 'yes');
					cpnMin.value = c.minimum_amount || '';
					cpnMax.value = c.maximum_amount || '';
					cpnUlim.value = c.usage_limit || '';
					cpnXlim.value = c.limit_usage_to_x_items || '';
					cpnPlim.value = c.usage_limit_per_user || '';
					setMultiSelect(cpnProds, c.product_ids || []);
					setMultiSelect(cpnExProds, c.exclude_product_ids || []);
					setMultiSelect(cpnCats, c.product_categories || []);
					setMultiSelect(cpnExCats, c.exclude_product_categories || []);
					cpnEmails.value = c.email_restrictions || (d.email || '');
					cpnLockReq.checked = (c.require_user_match !== 'no');
					cpnLockUid.value = c.locked_user_id || d.user_id || 0;
					cpnLockEmail.value = c.locked_email || d.email || '';
					cpnLockPhone.value = c.locked_phone || d.buyer_phone || '';
					cpnLockMode.value = c.lock_match_mode || 'strict_all';
					if (cpnWcLink && c.edit_url) {
						cpnWcLink.href = c.edit_url;
						cpnWcLink.style.display = 'inline';
					}
				} else {
					cpnType.value = 'percent';
					cpnAmt.value = '10';
					cpnExp.value = '';
					cpnDesc.value = '';
					cpnFreeShip.checked = false;
					cpnIndiv.checked = true;
					cpnExSale.checked = false;
					cpnMin.value = '';
					cpnMax.value = '';
					cpnUlim.value = '1';
					cpnXlim.value = '';
					cpnPlim.value = '1';
					setMultiSelect(cpnProds, []);
					setMultiSelect(cpnExProds, []);
					setMultiSelect(cpnCats, []);
					setMultiSelect(cpnExCats, []);
					cpnEmails.value = (d && d.email) ? d.email : '';
					cpnLockReq.checked = true;
					cpnLockUid.value = (d && d.user_id) ? d.user_id : 0;
					cpnLockEmail.value = (d && d.email) ? d.email : '';
					cpnLockPhone.value = (d && d.buyer_phone) ? d.buyer_phone : '';
					cpnLockMode.value = 'strict_all';
					if (cpnWcLink) cpnWcLink.style.display = 'none';
				}
			}

			function syncRowWithDraft(uid, draft, badgeText) {
				var row = document.querySelector('tr[data-sp-row="' + uid + '"]');
				if (!row) return;
				if (draft) {
					var edBtn = row.querySelector('.wsp-sp-open-editor');
					if (edBtn) edBtn.setAttribute('data-draft', JSON.stringify(draft));
					var recCell = row.querySelector('.wsp-sp-rec-cell');
					if (recCell && draft.product_name) {
						var cpnHtml = draft.coupon_code ? '<br><span class="wsp-dep-badge is-ok" style="font-size:10.5px;">🎟 ' + String(draft.coupon_code).toUpperCase() + '</span>' : '';
						recCell.innerHTML = '<a href="' + (draft.product_url || '#') + '" target="_blank" rel="noopener"><strong>' + draft.product_name + '</strong></a>' +
							'<br><span class="wsp-hub-muted">' + (draft.product_price || '') + ' · <strong style="color:#0f766e;">' + (draft.product_stock || '') + '</strong></span>' +
							cpnHtml + ' <span class="wsp-dep-badge is-ok">Edited</span>';
					}
				}
				var stCell = row.querySelector('.wsp-sp-status-cell');
				if (stCell && badgeText) {
					stCell.innerHTML = '<span class="wsp-dep-badge is-ok">' + badgeText + '</span>';
				}
			}

			// Previous Purchase Dropdown change -> update View Product link, Order link & Paid Price instantly.
			document.querySelectorAll('.wsp-sp-prev-select').forEach(function(sel){
				sel.addEventListener('change', function(){
					var opt = sel.options[sel.selectedIndex];
					if (!opt) return;
					try {
						var item = JSON.parse(opt.getAttribute('data-item') || '{}');
						var cell = sel.closest('.wsp-sp-prev-cell');
						if (!cell) return;
						var prodA = cell.querySelector('.wsp-sp-prev-prod-link');
						var ordA = cell.querySelector('.wsp-sp-prev-order-link');
						var meta = cell.querySelector('.wsp-sp-prev-meta');
						if (prodA) {
							if (item.product_url) {
								prodA.href = item.product_url;
								prodA.style.display = 'inline';
							} else {
								prodA.style.display = 'none';
							}
						}
						if (ordA && item.edit_order_url) {
							ordA.href = item.edit_order_url;
							ordA.textContent = '#' + (item.order_id || '');
						}
						if (meta) {
							meta.textContent = (item.paid_price || '') + (item.order_date ? (' · ' + item.order_date) : '');
						}
					} catch(e){}
				});
			});

			document.querySelectorAll('.wsp-sp-send-now').forEach(function(btn){
				btn.addEventListener('click', function(){
					var uid = btn.getAttribute('data-uid');
					btn.disabled = true;
					var orig = btn.textContent;
					btn.textContent = '...';
					post(<?php echo wp_json_encode( self::AJAX_ACTION_SEND ); ?>, { user_id: uid }, function(res){
						btn.disabled = false;
						btn.textContent = orig;
						if (res && res.success) {
							syncRowWithDraft(uid, res.data && res.data.draft, 'Sent ✓');
						} else {
							alert((res && res.data && res.data.message) ? res.data.message : 'Send failed');
						}
					});
				});
			});

			document.querySelectorAll('.wsp-sp-open-editor').forEach(function(btn){
				btn.addEventListener('click', function(){
					var d = JSON.parse(btn.getAttribute('data-draft') || '{}');
					uidEl.value = d.user_id || 0;
					if (metaEl) {
						metaEl.textContent = (d.customer_name || '') + ' (#' + (d.user_id || 0) + ') · ' + String(d.lang || 'en').toUpperCase() +
							(d.buyer_phone ? (' · ☎ ' + d.buyer_phone) : '');
					}
					if (langEl && d.lang) {
						if (langEl.querySelector('option[value="' + d.lang + '"]')) {
							langEl.value = String(d.lang);
						}
					}
					if (prodEl && d.product_id) {
						if (!prodEl.querySelector('option[value="' + d.product_id + '"]')) {
							var opt = document.createElement('option');
							opt.value = d.product_id;
							opt.textContent = d.product_name + ' — ' + d.product_price;
							prodEl.appendChild(opt);
						}
						prodEl.value = String(d.product_id);
					}
					subjEl.value = d.subject || '';
					bodyEl.value = d.body || '';
					ctaEl.value = d.cta_label || '';
					cpnEl.value = d.coupon_code || '';
					couponDirty = false;
					document.querySelectorAll('.wsp-sp-select-filter').forEach(function(inp){
						inp.value = '';
						var t = document.getElementById(inp.getAttribute('data-target'));
						if (t) Array.prototype.forEach.call(t.options, function(o){ o.hidden = false; });
					});
					populateCouponFields(d);
					fbEl.textContent = '';
					modal.style.display = 'flex';
				});
			});

			var genBtn = document.getElementById('wsp-sp-cpn-gen');
			if (genBtn) {
				genBtn.addEventListener('click', function(){
					var uid = parseInt(uidEl.value || '0', 10) || 1;
					var rnd = Math.random().toString(36).slice(2, 7).toUpperCase();
					cpnEl.value = 'WSP' + uid + '-' + rnd;
					couponDirty = true;
				});
			}

			document.querySelectorAll('.wsp-sp-exp-quick').forEach(function(b){
				b.addEventListener('click', function(){
					var days = parseInt(b.getAttribute('data-days') || '14', 10);
					var d = new Date(Date.now() + days * 86400000);
					cpnExp.value = d.toISOString().slice(0, 10);
				});
			});

			var pickRecBtn = document.getElementById('wsp-sp-pick-rec-prod');
			if (pickRecBtn) {
				pickRecBtn.addEventListener('click', function(ev){
					ev.preventDefault();
					if (prodEl && prodEl.value) {
						setMultiSelect(cpnProds, [prodEl.value]);
					}
				});
			}

			document.querySelectorAll('.wsp-sp-select-filter').forEach(function(inp){
				inp.addEventListener('input', function(){
					var target = document.getElementById(inp.getAttribute('data-target'));
					if (!target) return;
					var q = String(inp.value || '').toLowerCase().trim();
					Array.prototype.forEach.call(target.options, function(opt){
						if (!q || opt.selected) {
							opt.hidden = false;
						} else {
							opt.hidden = opt.textContent.toLowerCase().indexOf(q) === -1;
						}
					});
				});
			});

			var couponDirty = false;
			var builderEl = document.getElementById('wsp-sp-coupon-builder');
			if (builderEl) {
				builderEl.addEventListener('change', function(){ couponDirty = true; });
				builderEl.addEventListener('input', function(){ couponDirty = true; });
			}
			if (cpnEl) {
				cpnEl.addEventListener('input', function(){ couponDirty = true; });
			}

			function saveDedicatedCoupon(cb) {
				if (!cpnEl.value.trim() && genBtn) genBtn.click();
				cpnFb.style.color = '#64748b';
				cpnFb.textContent = '...';
				post(<?php echo wp_json_encode( self::AJAX_ACTION_COUPON ); ?>, {
					user_id: uidEl.value,
					coupon_code: cpnEl.value.trim(),
					discount_type: cpnType.value,
					coupon_amount: cpnAmt.value,
					description: cpnDesc.value,
					date_expires: cpnExp.value,
					free_shipping: cpnFreeShip.checked ? 1 : 0,
					individual_use: cpnIndiv.checked ? 1 : 0,
					exclude_sale_items: cpnExSale.checked ? 1 : 0,
					minimum_amount: cpnMin.value,
					maximum_amount: cpnMax.value,
					usage_limit: cpnUlim.value,
					limit_usage_to_x_items: cpnXlim.value,
					usage_limit_per_user: cpnPlim.value,
					product_ids: getMultiSelectCsv(cpnProds),
					exclude_product_ids: getMultiSelectCsv(cpnExProds),
					product_categories: getMultiSelectCsv(cpnCats),
					exclude_product_categories: getMultiSelectCsv(cpnExCats),
					email_restrictions: cpnEmails.value,
					require_user_match: cpnLockReq.checked ? 1 : 0,
					locked_user_id: cpnLockUid.value,
					locked_email: cpnLockEmail.value,
					locked_phone: cpnLockPhone.value,
					lock_match_mode: cpnLockMode.value
				}, function(res){
					if (res && res.success && res.data && res.data.coupon) {
						couponDirty = false;
						cpnFb.style.color = '#059669';
						cpnFb.textContent = res.data.message || 'Coupon saved ✓';
						cpnEl.value = res.data.coupon.coupon_code || cpnEl.value;
						if (cpnWcLink && res.data.coupon.edit_url) {
							cpnWcLink.href = res.data.coupon.edit_url;
							cpnWcLink.style.display = 'inline';
						}
						if (res.data.draft) {
							syncRowWithDraft(uidEl.value, res.data.draft, '');
						}
						if (cb) cb(true);
					} else {
						cpnFb.style.color = '#dc2626';
						cpnFb.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error saving coupon';
						if (cb) cb(false);
					}
				});
			}

			var cpnSaveBtn = document.getElementById('wsp-sp-cpn-save-btn');
			if (cpnSaveBtn) {
				cpnSaveBtn.addEventListener('click', function(){
					cpnSaveBtn.disabled = true;
					saveDedicatedCoupon(function(){ cpnSaveBtn.disabled = false; });
				});
			}

			function refreshPreviewDraft() {
				fbEl.style.color = '#64748b';
				fbEl.textContent = '...';
				post(<?php echo wp_json_encode( self::AJAX_ACTION_PICK ); ?>, { user_id: uidEl.value, product_id: prodEl.value, lang: langEl ? langEl.value : '' }, function(res){
					fbEl.textContent = '';
					if (res && res.success && res.data) {
						subjEl.value = res.data.subject || '';
						bodyEl.value = res.data.body || '';
						if (res.data.cta_label) ctaEl.value = res.data.cta_label;
					}
				});
			}
			if (prodEl) prodEl.addEventListener('change', refreshPreviewDraft);
			if (langEl) langEl.addEventListener('change', refreshPreviewDraft);

			document.getElementById('wsp-sp-modal-close').addEventListener('click', function(){ modal.style.display = 'none'; });

			function ensureCouponReadyThen(nextFn, errFn) {
				var codeVal = cpnEl.value.trim();
				if (codeVal !== '' && (couponDirty || !cpnWcLink || cpnWcLink.style.display === 'none')) {
					saveDedicatedCoupon(function(ok){
						if (ok) {
							nextFn();
						} else if (errFn) {
							errFn();
						}
					});
				} else {
					nextFn();
				}
			}

			var saveBtn = document.getElementById('wsp-sp-ed-save');
			saveBtn.addEventListener('click', function(){
				saveBtn.disabled = true;
				fbEl.style.color = '#64748b';
				fbEl.textContent = '...';
				ensureCouponReadyThen(function(){
					post(<?php echo wp_json_encode( self::AJAX_ACTION_DRAFT ); ?>, {
						user_id: uidEl.value, product_id: prodEl.value, lang: langEl ? langEl.value : '', subject: subjEl.value,
						body: bodyEl.value, cta_label: ctaEl.value, coupon_code: cpnEl.value
					}, function(res){
						saveBtn.disabled = false;
						fbEl.style.color = (res && res.success) ? '#059669' : '#dc2626';
						fbEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Done';
						if (res && res.success && res.data && res.data.draft) {
							syncRowWithDraft(uidEl.value, res.data.draft, 'Draft Saved ✓');
						}
					});
				}, function(){
					saveBtn.disabled = false;
					fbEl.style.color = '#dc2626';
					fbEl.textContent = cpnFb.textContent || 'Coupon error';
				});
			});

			var sendEdBtn = document.getElementById('wsp-sp-ed-send');
			sendEdBtn.addEventListener('click', function(){
				sendEdBtn.disabled = true;
				fbEl.style.color = '#64748b';
				fbEl.textContent = '...';
				ensureCouponReadyThen(function(){
					post(<?php echo wp_json_encode( self::AJAX_ACTION_SEND ); ?>, {
						user_id: uidEl.value, product_id: prodEl.value, lang: langEl ? langEl.value : '', subject: subjEl.value,
						body: bodyEl.value, cta_label: ctaEl.value, coupon_code: cpnEl.value, edited: 1
					}, function(res){
						sendEdBtn.disabled = false;
						if (res && res.success) {
							fbEl.style.color = '#059669';
							fbEl.textContent = 'Sent ✓';
							syncRowWithDraft(uidEl.value, res.data && res.data.draft, 'Sent ✓');
						} else {
							fbEl.style.color = '#dc2626';
							fbEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Error';
						}
					});
				}, function(){
					sendEdBtn.disabled = false;
					fbEl.style.color = '#dc2626';
					fbEl.textContent = cpnFb.textContent || 'Coupon error';
				});
			});
		})();
		</script>
		<?php
	}
}
