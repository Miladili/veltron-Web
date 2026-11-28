<?php
/**
 * Abandoned Cart Recovery & Winback Engine:
 *  - Tracks active cart sessions (logged-in & guest checkout) in `{prefix}wsp_abandoned_carts`
 *  - Accurate Polylang language detection with strict non-Persian locale enforcement for DE/EN/FR/etc.
 *  - Editable Per-Language Smart Email Templates (Stage 1 Reminder + Stage 2 Dynamic Coupon)
 *  - Live Email HTML Preview, Per-Language Test Email Sender, and Post-Send Language Audit Columns
 *  - Automated & On-Demand Admin Summary / Recovery Reports sent to the Site Administrator Email
 *  - Secure HMAC recovery links + single-use WooCommerce recovery coupon generator
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Abandoned_Cart {

	const OPTION_KEY        = 'wsp_abandoned_cart_settings';
	const DB_VER_OPTION     = 'wsp_abandoned_cart_db_ver';
	const DB_VERSION        = '1.1.0';
	const TABLE_SLUG        = 'wsp_abandoned_carts';
	const MENU_SLUG         = 'wsp-abandoned-carts';
	const CRON_HOOK         = 'wsp_abandoned_cart_sweep';
	const ADMIN_REPORT_HOOK = 'wsp_abandoned_cart_admin_report';
	const AJAX_CAPTURE      = 'wsp_capture_abandoned_cart';
	const NONCE_ADMIN       = 'wsp_ac_admin_save';
	const NONCE_ACTION      = 'wsp_ac_row_action';
	const NONCE_TEST        = 'wsp_ac_send_test';
	const NONCE_REPORT      = 'wsp_ac_send_report';

	/**
	 * Cached settings.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Check if module is enabled.
	 */
	public static function is_enabled(): bool {
		return ! class_exists( Admin_Hub::class ) || Admin_Hub::is_feature_enabled( 'abandoned_cart' );
	}

	/**
	 * Return full table name.
	 */
	public static function table_name(): string {
		global $wpdb;
		return $wpdb->prefix . self::TABLE_SLUG;
	}

	/**
	 * Built-in localized email template defaults (strictly separated per language, zero cross-locale leakage).
	 *
	 * @param string $lang 2-letter language code.
	 * @return array<string, string>
	 */
	public static function get_localized_email_defaults( string $lang = 'en' ): array {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) ?: 'en';
		$dicts = array(
			'en' => array(
				'subject_1'      => 'You left something special in your cart at {site_name}',
				'heading_1'      => 'Your handpicked items are still waiting',
				'intro_1'        => 'Hello {customer_name}, we safely saved your shopping bag ({items_count} items, total {cart_total}) so you can finish whenever you are ready.',
				'cta_1'          => 'Return to My Cart',
				'subject_2'      => 'A gift for you: {discount}% off your saved cart at {site_name}',
				'heading_2'      => 'Enjoy {discount}% off to complete your order',
				'intro_2'        => 'Hello {customer_name}, your items are still reserved! Use your personal single-use privilege code below to save {discount}% today.',
				'cta_2'          => 'Apply {discount}% Off & Checkout',
				'coupon_label'   => 'Personal Privilege Code ({discount}% OFF)',
				'greeting_named' => 'Dear {customer_name},',
				'greeting_anon'  => 'Valued Shopper,',
				'qty_label'      => 'Qty',
				'total_label'    => 'Saved Cart Total',
				'footer_note'    => 'You are receiving this reminder because you started checkout on {site_name}.',
			),
			'de' => array(
				'subject_1'      => 'Sie haben noch Artikel in Ihrem Warenkorb bei {site_name}',
				'heading_1'      => 'Ihre ausgewählten Stücke warten noch auf Sie',
				'intro_1'        => 'Hallo {customer_name}, wir haben Ihren Warenkorb ({items_count} Artikel, Gesamt {cart_total}) sicher für Sie reserviert.',
				'cta_1'          => 'Zurück zum Warenkorb',
				'subject_2'      => 'Ihr exklusiver Vorteil: {discount}% Rabatt bei {site_name}',
				'heading_2'      => 'Sichern Sie sich {discount}% Rabatt auf Ihre Auswahl',
				'intro_2'        => 'Hallo {customer_name}, Ihre ausgewählten Artikel liegen noch bereit. Nutzen Sie diesen persönlichen Einmal-Gutschein für {discount}% Nachlass.',
				'cta_2'          => 'Jetzt {discount}% sparen & bestellen',
				'coupon_label'   => 'Ihr persönlicher Gutscheincode ({discount}% RABATT)',
				'greeting_named' => 'Guten Tag {customer_name},',
				'greeting_anon'  => 'Sehr geehrte Kundin, sehr geehrter Kunde,',
				'qty_label'      => 'Menge',
				'total_label'    => 'Zwischensumme',
				'footer_note'    => 'Sie erhalten diese Erinnerung, da Sie bei {site_name} einen Bestellvorgang begonnen haben.',
			),
			'fr' => array(
				'subject_1'      => 'Vous avez laissé des articles dans votre panier sur {site_name}',
				'heading_1'      => 'Votre sélection vous attend toujours',
				'intro_1'        => 'Bonjour {customer_name}, nous avons conservé votre panier ({items_count} articles, total {cart_total}) pour que vous puissiez finaliser votre commande en un clic.',
				'cta_1'          => 'Reprendre mon panier',
				'subject_2'      => 'Votre privilège exclusif : -{discount}% sur {site_name}',
				'heading_2'      => 'Profitez de -{discount}% pour finaliser votre commande',
				'intro_2'        => 'Bonjour {customer_name}, vos pièces sont toujours réservées. Utilisez votre code personnel à usage unique ci-dessous.',
				'cta_2'          => 'Appliquer -{discount}% & Commander',
				'coupon_label'   => 'Code privilège personnel (-{discount}%)',
				'greeting_named' => 'Bonjour {customer_name},',
				'greeting_anon'  => 'Cher client,',
				'qty_label'      => 'Qté',
				'total_label'    => 'Total du panier',
				'footer_note'    => 'Vous recevez ce message suite à votre visite sur {site_name}.',
			),
			'es' => array(
				'subject_1'      => 'Dejaste artículos en tu carrito en {site_name}',
				'heading_1'      => 'Tu selección todavía te está esperando',
				'intro_1'        => 'Hola {customer_name}, hemos guardado tu carrito ({items_count} artículos, total {cart_total}) para que puedas completar tu compra cuando quieras.',
				'cta_1'          => 'Volver a mi carrito',
				'subject_2'      => 'Regalo exclusivo: {discount}% de descuento en {site_name}',
				'heading_2'      => 'Disfruta de un {discount}% de descuento en tu pedido',
				'intro_2'        => 'Hola {customer_name}, tus artículos siguen reservados. Usa tu código personal único para ahorrar un {discount}% hoy.',
				'cta_2'          => 'Aplicar {discount}% y finalizar',
				'coupon_label'   => 'Código personal ({discount}% DTO.)',
				'greeting_named' => 'Hola {customer_name},',
				'greeting_anon'  => 'Estimado cliente,',
				'qty_label'      => 'Cant.',
				'total_label'    => 'Total guardado',
				'footer_note'    => 'Recibes este recordatorio porque iniciaste un pedido en {site_name}.',
			),
			'it' => array(
				'subject_1'      => 'Hai lasciato qualcosa nel tuo carrello su {site_name}',
				'heading_1'      => 'I tuoi articoli scelti ti stanno ancora aspettando',
				'intro_1'        => 'Ciao {customer_name}, abbiamo salvato il tuo carrello ({items_count} articoli, totale {cart_total}) per permetterti di completare l’acquisto quando desideri.',
				'cta_1'          => 'Torna al carrello',
				'subject_2'      => 'Un regalo per te: {discount}% di sconto su {site_name}',
				'heading_2'      => 'Approfitta del {discount}% di sconto sul tuo ordine',
				'intro_2'        => 'Ciao {customer_name}, i tuoi articoli sono ancora riservati. Usa il codice personale monouso qui sotto.',
				'cta_2'          => 'Applica {discount}% e acquista',
				'coupon_label'   => 'Codice personale ({discount}% SCONTO)',
				'greeting_named' => 'Gentile {customer_name},',
				'greeting_anon'  => 'Gentile cliente,',
				'qty_label'      => 'Qtà',
				'total_label'    => 'Totale carrello',
				'footer_note'    => 'Ricevi questo promemoria perché hai iniziato un ordine su {site_name}.',
			),
			'nl' => array(
				'subject_1'      => 'Je hebt artikelen in je winkelwagen laten staan bij {site_name}',
				'heading_1'      => 'Je geselecteerde items wachten nog op je',
				'intro_1'        => 'Hallo {customer_name}, we hebben je winkelwagen ({items_count} items, totaal {cart_total}) voor je bewaard.',
				'cta_1'          => 'Terug naar winkelwagen',
				'subject_2'      => 'Exclusief voor jou: {discount}% korting bij {site_name}',
				'heading_2'      => 'Ontvang {discount}% korting op je bestelling',
				'intro_2'        => 'Hallo {customer_name}, je artikelen zijn nog gereserveerd. Gebruik je eenmalige kortingscode hieronder.',
				'cta_2'          => 'Claim {discount}% korting',
				'coupon_label'   => 'Persoonlijke kortingscode ({discount}% KORTING)',
				'greeting_named' => 'Beste {customer_name},',
				'greeting_anon'  => 'Beste klant,',
				'qty_label'      => 'Aantal',
				'total_label'    => 'Winkelwagentotaal',
				'footer_note'    => 'Je ontvangt deze herinnering omdat je een bestelling bent gestart op {site_name}.',
			),
			'ar' => array(
				'subject_1'      => 'تركت منتجات مميزة في سلتك لدى {site_name}',
				'heading_1'      => 'مختاراتك ما زالت بانتظارك',
				'intro_1'        => 'مرحباً {customer_name}، قمنا بحفظ سلة التسوق الخاصة بك ({items_count} منتجات، الإجمالي {cart_total}) لإتمام الطلب بسهولة.',
				'cta_1'          => 'العودة إلى السلة',
				'subject_2'      => 'هدية خاصة لك: خصم {discount}% في {site_name}',
				'heading_2'      => 'استمتع بخصم {discount}% لإكمال طلبك',
				'intro_2'        => 'مرحباً {customer_name}، ما زالت منتجاتك محجوزة. استخدم الرمز الشخصي أدناه للحصول على خصم {discount}%.',
				'cta_2'          => 'تطبيق خصم {discount}% والدفع',
				'coupon_label'   => 'رمز الخصم الشخصي ({discount}%)',
				'greeting_named' => 'عزيزي {customer_name}،',
				'greeting_anon'  => 'عميلنا العزيز،',
				'qty_label'      => 'الكمية',
				'total_label'    => 'إجمالي السلة',
				'footer_note'    => 'تلقيت هذا التذكير لأنك بدأت عملية شراء في {site_name}.',
			),
			'fa' => array(
				'subject_1'      => 'سبد خرید شما در {site_name} منتظر تکمیل است',
				'heading_1'      => 'انتخاب‌های زیبای شما همچنان رزرو مانده‌اند',
				'intro_1'        => 'سلام {customer_name} عزیز، سبد خرید شما ({items_count} کالا به ارزش {cart_total}) را برایتان ذخیره کردیم تا هر زمان مایل بودید خرید را تکمیل کنید.',
				'cta_1'          => 'بازگشت به سبد خرید',
				'subject_2'      => 'هدیه ویژه برای شما: {discount}٪ تخفیف در {site_name}',
				'heading_2'      => 'با {discount}٪ تخفیف اختصاصی سفارش را تکمیل کنید',
				'intro_2'        => 'سلام {customer_name} عزیز، کالاهای سبد شما هنوز موجود است! کد تخفیف تک‌بارمصرف زیر فقط برای شما آماده شده است.',
				'cta_2'          => 'اعمال {discount}٪ تخفیف و پرداخت',
				'coupon_label'   => 'کد تخفیف اختصاصی شما ({discount}٪)',
				'greeting_named' => '{customer_name} گرامی،',
				'greeting_anon'  => 'مشتری گرامی،',
				'qty_label'      => 'تعداد',
				'total_label'    => 'جمع سبد ذخیره شده',
				'footer_note'    => 'این یادآوری به دلیل ثبت سبد خرید در {site_name} برای شما ارسال شده است.',
			),
		);
		return $dicts[ $short ] ?? $dicts['en'];
	}

	/**
	 * Default configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		$admin_email = function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '';
		return array(
			'enabled'                   => 'yes',
			'abandon_delay_mins'        => 30,
			'second_email_hours'        => 24,
			'coupon_discount_pct'       => 10,
			'coupon_expiry_days'        => 3,
			'retention_days'            => 30,
			'templates'                 => array(),
			'admin_report_enabled'      => 'yes',
			'admin_report_email'        => $admin_email,
			'admin_report_frequency'    => 'daily', // off | daily | weekly.
			'admin_report_on_recovery'  => 'yes',
			'last_admin_report_at'      => '',
		);
	}

	/**
	 * Read merged config.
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
		$cfg = wp_parse_args( $saved, self::get_defaults() );
		if ( ! isset( $cfg['templates'] ) || ! is_array( $cfg['templates'] ) ) {
			$cfg['templates'] = array();
		}
		self::$config_cache = $cfg;
		return self::$config_cache;
	}

	/**
	 * Save config.
	 *
	 * @param array<string, mixed> $cfg Settings array.
	 */
	public static function save_config( array $cfg ): void {
		update_option( self::OPTION_KEY, $cfg, false );
		self::$config_cache = null;
	}

	/**
	 * Register runtime hooks, cron sweeps, and checkout capture.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install_schema' ), 5 );
		add_action( 'init', array( __CLASS__, 'ensure_cron_scheduled' ), 20 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 29 );
			add_action( 'admin_post_' . self::NONCE_ADMIN, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_ACTION, array( __CLASS__, 'handle_row_action' ) );
			add_action( 'admin_post_' . self::NONCE_TEST, array( __CLASS__, 'handle_send_test_email' ) );
			add_action( 'admin_post_' . self::NONCE_REPORT, array( __CLASS__, 'handle_send_admin_report_now' ) );
		}

		add_action( self::CRON_HOOK, array( __CLASS__, 'sweep_abandoned_carts' ) );
		add_action( self::ADMIN_REPORT_HOOK, array( __CLASS__, 'dispatch_scheduled_admin_report' ) );

		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'hook_capture_cart' ), 30 );
		add_action( 'woocommerce_cart_item_set_quantity', array( __CLASS__, 'hook_capture_cart' ), 30 );
		add_action( 'woocommerce_cart_item_removed', array( __CLASS__, 'hook_capture_cart' ), 30 );
		add_action( 'woocommerce_after_calculate_totals', array( __CLASS__, 'hook_capture_cart_from_totals' ), 99 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'mark_cart_recovered_from_order' ), 20, 1 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'mark_cart_recovered_from_order' ), 5, 1 );

		add_action( 'template_redirect', array( __CLASS__, 'handle_recovery_link' ), 5 );
		add_action( 'wp_footer', array( __CLASS__, 'render_checkout_capture_script' ), 90 );
		add_action( 'wp_ajax_' . self::AJAX_CAPTURE, array( __CLASS__, 'ajax_capture_checkout_contact' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_CAPTURE, array( __CLASS__, 'ajax_capture_checkout_contact' ) );
	}

	/**
	 * Install / upgrade table schema safely.
	 */
	public static function maybe_install_schema(): void {
		if ( get_option( self::DB_VER_OPTION ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		$table           = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			session_key varchar(64) NOT NULL DEFAULT '',
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(190) NOT NULL DEFAULT '',
			customer_name varchar(160) NOT NULL DEFAULT '',
			lang varchar(12) NOT NULL DEFAULT 'en',
			sent_lang varchar(12) NOT NULL DEFAULT '',
			currency varchar(12) NOT NULL DEFAULT 'USD',
			cart_total decimal(14,2) NOT NULL DEFAULT 0.00,
			cart_json longtext NOT NULL,
			coupon_code varchar(64) NOT NULL DEFAULT '',
			status varchar(24) NOT NULL DEFAULT 'active',
			emails_sent tinyint(3) unsigned NOT NULL DEFAULT 0,
			last_email_at datetime NULL DEFAULT NULL,
			last_error varchar(255) NOT NULL DEFAULT '',
			order_id bigint(20) unsigned NOT NULL DEFAULT 0,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY (id),
			UNIQUE KEY session_key (session_key),
			KEY status_updated (status, updated_at),
			KEY email (email),
			KEY lang (lang)
		) {$charset_collate};";

		$prev_sup = $wpdb->suppress_errors( true );
		ob_start();
		dbDelta( $sql );
		ob_end_clean();
		$wpdb->suppress_errors( $prev_sup );
		update_option( self::DB_VER_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Schedule Action Scheduler + WP-Cron sweep and admin report schedule.
	 */
	public static function ensure_cron_scheduled(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enabled'] ?? 'yes' ) || ! self::is_enabled() ) {
			self::unschedule_cron();
			return;
		}
		if ( function_exists( 'as_next_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) ) {
			if ( ! as_next_scheduled_action( self::CRON_HOOK ) ) {
				as_schedule_recurring_action( time() + 600, 900, self::CRON_HOOK, array(), 'veltron-commerce' );
			}
		} elseif ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::CRON_HOOK );
		}

		// Schedule Admin Summary Report daily / weekly cron when active.
		$freq = sanitize_key( (string) ( $cfg['admin_report_frequency'] ?? 'daily' ) );
		if ( 'yes' === ( $cfg['admin_report_enabled'] ?? 'yes' ) && in_array( $freq, array( 'daily', 'weekly' ), true ) ) {
			if ( ! wp_next_scheduled( self::ADMIN_REPORT_HOOK ) ) {
				wp_schedule_event( time() + HOUR_IN_SECONDS, $freq, self::ADMIN_REPORT_HOOK );
			}
		} else {
			wp_clear_scheduled_hook( self::ADMIN_REPORT_HOOK );
		}
	}

	/**
	 * Unschedule cron hooks cleanly on deactivation.
	 */
	public static function unschedule_cron(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
		wp_clear_scheduled_hook( self::ADMIN_REPORT_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::CRON_HOOK );
		}
	}

	/**
	 * Register submenu under Veltron Commerce.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Abandoned Cart Recovery', 'wsp-elementor-product' ),
			__( 'Abandoned Carts', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Detect active customer language strictly clamped to published storefront Polylang languages.
	 */
	private static function detect_customer_lang( string $posted_lang = '' ): string {
		$candidate = '';
		if ( '' !== trim( $posted_lang ) ) {
			$candidate = sanitize_key( $posted_lang );
		} elseif ( ! empty( $_REQUEST['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$candidate = sanitize_key( wp_unslash( (string) $_REQUEST['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		} elseif ( ! empty( $_COOKIE['pll_language'] ) ) {
			$candidate = sanitize_key( wp_unslash( (string) $_COOKIE['pll_language'] ) );
		}

		// Try extracting Polylang URL prefix from HTTP_REFERER during guest AJAX calls.
		if ( '' === $candidate && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$ref_path = (string) wp_parse_url( esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ), PHP_URL_PATH );
			if ( preg_match( '#^/([a-z]{2})(?:/|$)#i', $ref_path, $m ) ) {
				$candidate = strtolower( $m[1] );
			}
		}

		if ( '' === $candidate && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$candidate = Polylang_Compat::current_lang();
		}
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			return Polylang_Compat::clamp_customer_lang( $candidate );
		}
		return strtolower( substr( $candidate ?: get_locale(), 0, 2 ) ) ?: 'en';
	}

	/**
	 * Determine current stable cart session key.
	 */
	private static function get_session_key(): string {
		if ( function_exists( 'WC' ) && WC()->session ) {
			$cid = (string) WC()->session->get_customer_id();
			if ( '' !== $cid ) {
				return substr( hash( 'sha256', 'wsp_ac_' . $cid ), 0, 48 );
			}
		}
		if ( is_user_logged_in() ) {
			return 'u_' . get_current_user_id();
		}
		if ( ! empty( $_COOKIE['wsp_ac_sid'] ) ) {
			return sanitize_key( wp_unslash( (string) $_COOKIE['wsp_ac_sid'] ) );
		}
		$sid = wp_generate_password( 24, false );
		if ( ! headers_sent() ) {
			setcookie( 'wsp_ac_sid', $sid, time() + ( 14 * DAY_IN_SECONDS ), COOKIEPATH ?: '/', COOKIE_DOMAIN ?: '', is_ssl(), true );
		}
		$_COOKIE['wsp_ac_sid'] = $sid;
		return $sid;
	}

	/**
	 * Hook wrapper so WooCommerce action arguments never leak into `capture_current_cart()` parameters.
	 */
	public static function hook_capture_cart(): void {
		self::capture_current_cart();
	}

	/**
	 * Capture cart once WooCommerce finishes calculating exact totals & taxes.
	 */
	public static function hook_capture_cart_from_totals(): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart || WC()->cart->is_empty() ) {
			return;
		}
		static $did = false;
		if ( $did ) {
			return;
		}
		$did = true;
		self::capture_current_cart();
	}

	/**
	 * Capture current cart items into DB whenever cart changes.
	 */
	public static function capture_current_cart( string $override_email = '', string $override_name = '', string $override_lang = '' ): void {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enabled'] ?? 'yes' ) || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}

		global $wpdb;
		$table = self::table_name();
		$skey  = self::get_session_key();
		$now   = current_time( 'mysql' );

		$items             = array();
		$computed_subtotal = 0.0;
		foreach ( WC()->cart->get_cart() as $item ) {
			if ( ! empty( $item['_wsp_auto_free_gift'] ) ) {
				continue;
			}
			$pid = absint( $item['product_id'] ?? 0 );
			$vid = absint( $item['variation_id'] ?? 0 );
			$qty = max( 1, absint( $item['quantity'] ?? 1 ) );
			if ( $pid > 0 ) {
				$line_val = (float) ( $item['line_total'] ?? 0 ) + (float) ( $item['line_tax'] ?? 0 );
				if ( $line_val <= 0 && ! empty( $item['data'] ) && $item['data'] instanceof \WC_Product ) {
					$line_val = function_exists( 'wc_get_price_to_display' )
						? (float) wc_get_price_to_display( $item['data'], array( 'qty' => $qty ) )
						: ( (float) $item['data']->get_price() * $qty );
				}
				if ( $line_val <= 0 ) {
					$p_lookup = wc_get_product( $vid > 0 ? $vid : $pid );
					if ( $p_lookup instanceof \WC_Product ) {
						$line_val = function_exists( 'wc_get_price_to_display' )
							? (float) wc_get_price_to_display( $p_lookup, array( 'qty' => $qty ) )
							: ( (float) $p_lookup->get_price() * $qty );
					}
				}
				$computed_subtotal += max( 0.0, $line_val );
				$var_attrs          = array();
				if ( ! empty( $item['variation'] ) && is_array( $item['variation'] ) ) {
					foreach ( $item['variation'] as $ak => $av ) {
						$var_attrs[ sanitize_key( (string) $ak ) ] = sanitize_text_field( (string) $av );
					}
				}
				$items[] = array(
					'product_id'   => $pid,
					'variation_id' => $vid,
					'variation'    => $var_attrs,
					'quantity'     => $qty,
					'line_total'   => round( max( 0.0, $line_val ), 2 ),
				);
			}
		}

		if ( empty( $items ) ) {
			$wpdb->delete( $table, array( 'session_key' => $skey, 'status' => 'active' ), array( '%s', '%s' ) );
			return;
		}

		$user_id = get_current_user_id();
		$email   = sanitize_email( $override_email );
		$name    = sanitize_text_field( $override_name );
		if ( '' === $email && $user_id > 0 ) {
			$u = get_userdata( $user_id );
			if ( $u instanceof \WP_User ) {
				$email = sanitize_email( $u->user_email );
				if ( '' === $name ) {
					$name = trim( $u->first_name . ' ' . $u->last_name ) ?: $u->display_name;
				}
			}
		}

		$lang      = self::detect_customer_lang( $override_lang );
		$curr      = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$wc_total  = (float) WC()->cart->get_total( 'edit' );
		$wc_subtax = (float) WC()->cart->get_subtotal() + (float) WC()->cart->get_subtotal_tax();
		$total     = $wc_total > 0 ? $wc_total : ( $wc_subtax > 0 ? $wc_subtax : $computed_subtotal );

		$existing = $wpdb->get_row( $wpdb->prepare( "SELECT id, email, customer_name, lang, status FROM {$table} WHERE session_key = %s LIMIT 1", $skey ), ARRAY_A );

		if ( $existing ) {
			$final_email = '' !== $email ? $email : (string) $existing['email'];
			$final_name  = '' !== $name ? $name : (string) $existing['customer_name'];
			// Update language to the active frontend language so switching language on checkout stays accurate.
			$final_lang  = '' !== $lang ? $lang : (string) ( $existing['lang'] ?: 'en' );
			$wpdb->update(
				$table,
				array(
					'user_id'       => $user_id,
					'email'         => $final_email,
					'customer_name' => $final_name,
					'lang'          => $final_lang,
					'currency'      => $curr,
					'cart_total'    => round( $total, 2 ),
					'cart_json'     => wp_json_encode( $items ),
					'status'        => ( 'recovered' === $existing['status'] ) ? 'active' : $existing['status'],
					'updated_at'    => $now,
				),
				array( 'id' => (int) $existing['id'] ),
				array( '%d', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->insert(
				$table,
				array(
					'session_key'   => $skey,
					'user_id'       => $user_id,
					'email'         => $email,
					'customer_name' => $name,
					'lang'          => $lang,
					'sent_lang'     => '',
					'currency'      => $curr,
					'cart_total'    => round( $total, 2 ),
					'cart_json'     => wp_json_encode( $items ),
					'status'        => 'active',
					'created_at'    => $now,
					'updated_at'    => $now,
				),
				array( '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%f', '%s', '%s', '%s', '%s' )
			);
		}
	}

	/**
	 * Print lightweight guest email/name/language capture listener on Checkout page.
	 */
	public static function render_checkout_capture_script(): void {
		if ( is_admin() || ! function_exists( 'is_checkout' ) || ! is_checkout() || ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url() ) ) {
			return;
		}
		$ajax_url   = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_ajax_url() : admin_url( 'admin-ajax.php' );
		$front_lang = self::detect_customer_lang();
		$nonce      = wp_create_nonce( 'wsp_ajax_nonce' );
		?>
		<script>
		(function(){
			if (window.__wspAcBound) return;
			window.__wspAcBound = true;
			var timer = null;
			var lastEmail = '';
			var FRONT_LANG = '<?php echo esc_js( $front_lang ); ?>';
			function pushCapture(){
				var em = document.querySelector('#billing_email, input[name="billing_email"], input[type="email"]');
				if (!em) return;
				var v = String(em.value || '').trim();
				if (v.length < 5 || v.indexOf('@') === -1 || v === lastEmail) return;
				lastEmail = v;
				var fn = document.querySelector('#billing_first_name, input[name="billing_first_name"]');
				var ln = document.querySelector('#billing_last_name, input[name="billing_last_name"]');
				var nm = ((fn ? fn.value : '') + ' ' + (ln ? ln.value : '')).trim();
				var fd = new FormData();
				fd.append('action', '<?php echo esc_js( self::AJAX_CAPTURE ); ?>');
				fd.append('nonce', '<?php echo esc_js( $nonce ); ?>');
				fd.append('email', v);
				fd.append('name', nm);
				fd.append('lang', FRONT_LANG);
				fetch('<?php echo esc_url_raw( $ajax_url ); ?>', { method:'POST', body:fd, credentials:'same-origin' }).catch(function(){});
			}
			document.addEventListener('blur', function(ev){
				if (ev.target && (ev.target.id === 'billing_email' || ev.target.name === 'billing_email' || ev.target.type === 'email')) {
					pushCapture();
				}
			}, true);
			document.addEventListener('input', function(ev){
				if (ev.target && (ev.target.id === 'billing_email' || ev.target.name === 'billing_email')) {
					clearTimeout(timer);
					timer = setTimeout(pushCapture, 900);
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * AJAX: Store guest email + detected storefront language immediately.
	 */
	public static function ajax_capture_checkout_contact(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : '';
		$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['name'] ) ) : '';
		$lang  = isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['lang'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid email.', 'wsp-elementor-product' ) ), 400 );
		}
		self::capture_current_cart( $email, $name, $lang );
		wp_send_json_success( array( 'captured' => true, 'lang' => self::detect_customer_lang( $lang ) ) );
	}

	/**
	 * Mark cart as recovered when customer places an order, and optionally notify site admin immediately.
	 */
	public static function mark_cart_recovered_from_order( int $order_id ): void {
		if ( $order_id <= 0 ) {
			return;
		}
		try {
			$order = wc_get_order( $order_id );
			if ( ! ( $order instanceof \WC_Order ) ) {
				return;
			}

			global $wpdb;
			$table = self::table_name();
			$skey  = self::get_session_key();
			$email = sanitize_email( $order->get_billing_email() );
			$now   = current_time( 'mysql' );

			$prior = $wpdb->get_row(
				$wpdb->prepare(
					"SELECT id, emails_sent, status, lang, sent_lang FROM {$table} WHERE (session_key = %s OR (email <> '' AND email = %s)) AND status IN ('active','abandoned') ORDER BY id DESC LIMIT 1",
					$skey,
					$email
				),
				ARRAY_A
			);

			if ( ! $prior ) {
				return;
			}

			$was_emailed = (int) ( $prior['emails_sent'] ?? 0 ) > 0;
			$wpdb->update(
				$table,
				array(
					'status'     => 'recovered',
					'order_id'   => $order_id,
					'updated_at' => $now,
				),
				array( 'id' => (int) $prior['id'] ),
				array( '%s', '%d', '%s' ),
				array( '%d' )
			);

			if ( $was_emailed ) {
				if ( class_exists( __NAMESPACE__ . '\\Revenue_Attribution' ) ) {
					Revenue_Attribution::attribute_order( $order, 'abandoned_cart' );
				}
				$cfg = self::get_config();
				if ( 'yes' === ( $cfg['admin_report_on_recovery'] ?? 'yes' ) ) {
					self::send_instant_recovery_alert_to_admin( $order, $prior );
				}
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Abandoned_Cart::mark_cart_recovered_from_order' );
			}
		}
	}

	/**
	 * Handle HMAC-signed `?wsp_recover_cart=` URL: safely restores purchasable cart items & redirects cleanly to Cart.
	 */
	public static function handle_recovery_link(): void {
		if ( empty( $_GET['wsp_recover_cart'] ) || empty( $_GET['sig'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		if ( ! function_exists( 'WC' ) ) {
			return;
		}
		if ( null === WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart ) {
			return;
		}
		$id  = absint( wp_unslash( $_GET['wsp_recover_cart'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$sig = sanitize_text_field( wp_unslash( (string) $_GET['sig'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $id <= 0 || ! hash_equals( self::make_signature( $id ), $sig ) ) {
			return;
		}

		global $wpdb;
		$table = self::table_name();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
		if ( ! $row ) {
			return;
		}

		$items = json_decode( (string) $row['cart_json'], true );
		if ( ! is_array( $items ) || empty( $items ) ) {
			return;
		}

		if ( WC()->session && method_exists( WC()->session, 'set_customer_session_cookie' ) ) {
			WC()->session->set_customer_session_cookie( true );
		}
		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}

		$target_lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( (string) ( $row['lang'] ?? 'en' ) )
			: strtolower( substr( (string) ( $row['lang'] ?? 'en' ), 0, 2 ) );

		WC()->cart->empty_cart();
		$added_count   = 0;
		$skipped_names = array();

		foreach ( $items as $it ) {
			$pid = absint( $it['product_id'] ?? 0 );
			$vid = absint( $it['variation_id'] ?? 0 );
			$qty = max( 1, absint( $it['quantity'] ?? 1 ) );
			if ( $pid <= 0 ) {
				continue;
			}

			// Translate product ID to customer's active Polylang language when applicable.
			$tr_pid = ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) )
				? Polylang_Compat::translate_post_id( $pid, $target_lang )
				: $pid;
			$tr_vid = ( $vid > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) )
				? Polylang_Compat::translate_post_id( $vid, $target_lang )
				: $vid;

			$product_obj = $tr_vid > 0 ? wc_get_product( $tr_vid ) : wc_get_product( $tr_pid );
			if ( ! ( $product_obj instanceof \WC_Product ) && $vid > 0 ) {
				$product_obj = wc_get_product( $vid );
				$tr_vid      = $vid;
				$tr_pid      = $pid;
			}
			if ( ! ( $product_obj instanceof \WC_Product ) ) {
				$product_obj = wc_get_product( $pid );
				$tr_pid      = $pid;
				$tr_vid      = 0;
			}
			if ( ! ( $product_obj instanceof \WC_Product ) ) {
				continue;
			}

			// If parent variable product stored without variation_id, try finding first purchasable in-stock variation.
			if ( $product_obj->is_type( 'variable' ) && $tr_vid <= 0 && method_exists( $product_obj, 'get_available_variations' ) ) {
				foreach ( (array) $product_obj->get_children() as $child_vid ) {
					$child_obj = wc_get_product( (int) $child_vid );
					if ( $child_obj instanceof \WC_Product && 'publish' === $child_obj->get_status() && $child_obj->is_purchasable() && $child_obj->is_in_stock() ) {
						$product_obj = $child_obj;
						$tr_vid      = (int) $child_vid;
						break;
					}
				}
			}

			if ( 'publish' !== $product_obj->get_status() || ! $product_obj->is_purchasable() || ! $product_obj->is_in_stock() ) {
				$skipped_names[] = $product_obj->get_name();
				continue;
			}

			if ( $product_obj->managing_stock() && ! $product_obj->backorders_allowed() ) {
				$stock_qty = $product_obj->get_stock_quantity();
				if ( null !== $stock_qty ) {
					if ( (int) $stock_qty <= 0 ) {
						$skipped_names[] = $product_obj->get_name();
						continue;
					}
					$qty = min( $qty, (int) $stock_qty );
				}
			}

			$parent_id = $tr_vid > 0 ? ( $product_obj->get_parent_id() ?: $tr_pid ) : (int) $product_obj->get_id();
			$var_attrs = array();
			if ( $tr_vid > 0 ) {
				if ( ! empty( $it['variation'] ) && is_array( $it['variation'] ) ) {
					$var_attrs = $it['variation'];
				}
				if ( empty( $var_attrs ) && method_exists( $product_obj, 'get_variation_attributes' ) ) {
					$var_attrs = (array) $product_obj->get_variation_attributes();
				}
			}

			try {
				$cart_key = WC()->cart->add_to_cart( $parent_id, $qty, $tr_vid, $var_attrs );
				if ( $cart_key ) {
					++$added_count;
				} else {
					$skipped_names[] = $product_obj->get_name();
				}
			} catch ( \Throwable $e ) {
				$skipped_names[] = $product_obj->get_name();
			}
		}

		// Clear harsh WooCommerce add_to_cart error notices generated during recovery and emit gentle info if needed.
		if ( function_exists( 'wc_clear_notices' ) ) {
			wc_clear_notices();
		}

		$coupon = sanitize_text_field( (string) ( $row['coupon_code'] ?? '' ) );
		if ( '' !== $coupon && $added_count > 0 && ! WC()->cart->has_discount( $coupon ) ) {
			if ( class_exists( '\\WC_Coupon' ) ) {
				$cpn_obj = new \WC_Coupon( $coupon );
				if ( $cpn_obj->get_id() > 0 ) {
					WC()->cart->apply_coupon( $coupon );
				}
			} else {
				WC()->cart->apply_coupon( $coupon );
			}
		}

		WC()->cart->calculate_totals();
		if ( method_exists( WC()->cart, 'set_session' ) ) {
			WC()->cart->set_session();
		}

		if ( ! empty( $skipped_names ) && function_exists( 'wc_add_notice' ) ) {
			wc_add_notice(
				sprintf(
					/* translators: %s: product names */
					__( 'Some previously saved items are no longer available and were skipped: %s', 'wsp-elementor-product' ),
					esc_html( implode( ', ', $skipped_names ) )
				),
				'notice'
			);
		}

		$cart_url = self::get_localized_cart_url( $target_lang );
		wp_safe_redirect( $cart_url );
		exit;
	}

	/**
	 * Build Polylang-aware cart URL for a specific customer language.
	 */
	public static function get_localized_cart_url( string $lang = '' ): string {
		if ( '' === $lang ) {
			$lang = self::detect_active_lang();
		}
		$cart_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'cart' ) : 0;
		if ( $cart_id > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$tr_id = Polylang_Compat::translate_post_id( $cart_id, $lang );
			if ( $tr_id > 0 ) {
				$url = get_permalink( $tr_id );
				if ( is_string( $url ) && '' !== $url ) {
					return $url;
				}
			}
		}
		$base = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
		if ( '' !== $lang && function_exists( 'pll_home_url' ) ) {
			return add_query_arg( 'lang', $lang, $base );
		}
		return $base;
	}

	/**
	 * Build Polylang-aware checkout URL for a specific customer language.
	 */
	public static function get_localized_checkout_url( string $lang = '' ): string {
		if ( '' === $lang ) {
			$lang = self::detect_active_lang();
		}
		$checkout_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'checkout' ) : 0;
		if ( $checkout_id > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$tr_id = Polylang_Compat::translate_post_id( $checkout_id, $lang );
			if ( $tr_id > 0 ) {
				$url = get_permalink( $tr_id );
				if ( is_string( $url ) && '' !== $url ) {
					return $url;
				}
			}
		}
		$base = function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/checkout/' );
		if ( '' !== $lang && function_exists( 'pll_home_url' ) ) {
			return add_query_arg( 'lang', $lang, $base );
		}
		return $base;
	}

	/**
	 * Generate HMAC signature for recovery link.
	 */
	private static function make_signature( int $id ): string {
		return hash_hmac( 'sha256', 'wsp_ac_rec_' . $id, wp_salt( 'auth' ) );
	}

	/**
	 * Build signed recovery URL pointing cleanly to the customer's localized Cart page.
	 */
	public static function get_recovery_url( int $id, string $lang = '' ): string {
		$base = '' !== $lang ? self::get_localized_cart_url( $lang ) : ( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' ) );
		return add_query_arg(
			array(
				'wsp_recover_cart' => $id,
				'sig'              => self::make_signature( $id ),
			),
			$base
		);
	}

	/**
	 * Cron sweep: abandon stale carts, dispatch Stage 1 & Stage 2 localized emails, prune old rows.
	 */
	public static function sweep_abandoned_carts(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enabled'] ?? 'yes' ) || ! self::is_enabled() ) {
			return;
		}
		global $wpdb;
		$table = self::table_name();
		$now   = current_time( 'timestamp' );

		$delay_mins  = max( 15, (int) ( $cfg['abandon_delay_mins'] ?? 30 ) );
		$second_hrs  = max( 2, (int) ( $cfg['second_email_hours'] ?? 24 ) );
		$cutoff_1    = gmdate( 'Y-m-d H:i:s', $now - ( $delay_mins * MINUTE_IN_SECONDS ) );
		$cutoff_2    = gmdate( 'Y-m-d H:i:s', $now - ( $second_hrs * HOUR_IN_SECONDS ) );

		$wpdb->query(
			$wpdb->prepare(
				"UPDATE {$table} SET status = 'abandoned' WHERE status = 'active' AND email <> '' AND updated_at <= %s",
				$cutoff_1
			)
		);

		$batch_1 = $wpdb->get_results(
			"SELECT * FROM {$table} WHERE status = 'abandoned' AND email <> '' AND emails_sent = 0 ORDER BY updated_at ASC LIMIT 25",
			ARRAY_A
		);
		foreach ( (array) $batch_1 as $row ) {
			self::send_reminder_email( $row, 1 );
		}

		$batch_2 = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} WHERE status = 'abandoned' AND email <> '' AND emails_sent = 1 AND last_email_at IS NOT NULL AND last_email_at <= %s ORDER BY last_email_at ASC LIMIT 25",
				$cutoff_2
			),
			ARRAY_A
		);
		foreach ( (array) $batch_2 as $row ) {
			self::send_reminder_email( $row, 2 );
		}

		$ret_days = max( 7, (int) ( $cfg['retention_days'] ?? 30 ) );
		$prune    = gmdate( 'Y-m-d H:i:s', $now - ( $ret_days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE status IN ('active','abandoned') AND updated_at < %s", $prune ) );
	}

	/**
	 * Create a personal single-use recovery coupon inside WooCommerce.
	 */
	private static function create_recovery_coupon( int $cart_id, string $customer_email, float $discount_pct, int $expiry_days ): string {
		if ( ! class_exists( '\WC_Coupon' ) || $discount_pct <= 0 ) {
			return '';
		}
		$code   = 'VELTRON-' . strtoupper( substr( md5( $cart_id . '_' . wp_generate_password( 8, false ) ), 0, 8 ) );
		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( $discount_pct );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_individual_use( true );
		$coupon->set_email_restrictions( array( sanitize_email( $customer_email ) ) );
		$coupon->set_date_expires( time() + ( max( 1, $expiry_days ) * DAY_IN_SECONDS ) );
		$coupon->set_description( 'Veltron Commerce Abandoned Cart Recovery #' . $cart_id );
		$coupon->save();
		return $code;
	}

	/**
	 * Guard against Persian/Arabic characters appearing inside non-Persian/non-Arabic customer emails.
	 */
	private static function enforce_non_persian_text( string $text, string $lang, string $native_fallback ): string {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) );
		if ( in_array( $short, array( 'fa', 'ar' ), true ) ) {
			return $text;
		}
		if ( preg_match( '/[\x{0600}-\x{06FF}]/u', $text ) ) {
			return $native_fallback;
		}
		return $text;
	}

	/**
	 * Resolve a template field for a given stage & language with strict fallback & anti-Persian-leakage shield.
	 *
	 * @param array<string, mixed>  $cfg   Saved Abandoned Cart config.
	 * @param string                $lang  2-letter customer language.
	 * @param string                $field Key like `subject_1`, `heading_1`, `intro_1`, `cta_1`.
	 * @param array<string, string> $vars  Placeholder tokens map (`{customer_name}` etc.).
	 */
	public static function resolve_email_template_field( array $cfg, string $lang, string $field, array $vars = array() ): string {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) ?: 'en';
		$defs  = self::get_localized_email_defaults( $short );
		$nat   = $defs[ $field ] ?? '';
		$raw   = '';

		if ( isset( $cfg['templates'][ $short ][ $field ] ) && '' !== trim( (string) $cfg['templates'][ $short ][ $field ] ) ) {
			$raw = (string) $cfg['templates'][ $short ][ $field ];
		}
		if ( '' === $raw ) {
			$raw = $nat;
		}

		$raw = self::enforce_non_persian_text( $raw, $short, $nat );
		return ! empty( $vars ) ? strtr( $raw, $vars ) : $raw;
	}

	/**
	 * Build localized HTML email content & subject for Stage 1 or Stage 2 (also used for Live Preview & Test Email).
	 *
	 * @param array<string, mixed> $row   Cart DB row (or sample array for preview/test).
	 * @param int                  $stage Stage 1 or 2.
	 * @param array<string, mixed> $cfg   Config array.
	 * @return array{subject: string, html: string, lang: string, coupon_code: string}
	 */
	public static function build_email_payload( array $row, int $stage, array $cfg = array(), string $coupon_override = '' ): array {
		if ( empty( $cfg ) ) {
			$cfg = self::get_config();
		}
		$raw_lang = (string) ( $row['lang'] ?? 'en' );
		$lang     = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::clamp_customer_lang( $raw_lang )
			: ( strtolower( substr( $raw_lang, 0, 2 ) ) ?: 'en' );

		$switched = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::switch_email_locale( $lang )
			: false;

		$subject = '';
		$html    = '';
		$coupon  = $coupon_override;

		try {
			$defs      = self::get_localized_email_defaults( $lang );
			$is_rtl    = in_array( $lang, array( 'fa', 'ar' ), true );
			$dir       = $is_rtl ? 'rtl' : 'ltr';
			$align     = $is_rtl ? 'right' : 'left';
			$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
			$disc_pct  = max( 0, min( 60, (float) ( $cfg['coupon_discount_pct'] ?? 10 ) ) );
			$disc_str  = rtrim( rtrim( number_format( $disc_pct, 1 ), '0' ), '.' );

			$items = is_array( $row['items_override'] ?? null )
				? $row['items_override']
				: json_decode( (string) ( $row['cart_json'] ?? '[]' ), true );
			$items_count = 0;
			foreach ( (array) $items as $it ) {
				$items_count += max( 1, (int) ( $it['quantity'] ?? 1 ) );
			}
			$items_count = max( 1, $items_count );

			$raw_total  = (float) ( $row['cart_total'] ?? 0 );
			$curr       = (string) ( $row['currency'] ?? '' );

			$rec_url = ! empty( $row['id'] )
				? self::get_recovery_url( (int) $row['id'], $lang )
				: self::get_localized_cart_url( $lang );

			// Render localized product rows first so we can reliably recompute subtotal if saved cart_total was 0.00.
			$rows_html            = '';
			$computed_email_total = 0.0;
			foreach ( (array) $items as $it ) {
				$pid = absint( $it['product_id'] ?? 0 );
				$vid = absint( $it['variation_id'] ?? 0 );
				$qty = max( 1, absint( $it['quantity'] ?? 1 ) );
				$tr_pid = ( $pid > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) )
					? Polylang_Compat::translate_post_id( $pid, $lang )
					: $pid;
				$tr_vid = ( $vid > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) )
					? Polylang_Compat::translate_post_id( $vid, $lang )
					: $vid;
				$p_obj = $tr_vid > 0 ? wc_get_product( $tr_vid ) : ( $tr_pid > 0 ? wc_get_product( $tr_pid ) : null );
				if ( ! ( $p_obj instanceof \WC_Product ) && $vid > 0 ) {
					$p_obj = wc_get_product( $vid );
				}

				if ( $p_obj instanceof \WC_Product ) {
					$pname      = self::enforce_non_persian_text( $p_obj->get_name(), $lang, 'Selected Item #' . $pid );
					$img        = $p_obj->get_image_id() ? wp_get_attachment_image_url( $p_obj->get_image_id(), 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
					$line_price = function_exists( 'wc_get_price_to_display' )
						? (float) wc_get_price_to_display( $p_obj, array( 'qty' => $qty ) )
						: ( (float) $p_obj->get_price() * $qty );
					if ( $line_price <= 0 && ! empty( $it['line_total'] ) ) {
						$line_price = (float) $it['line_total'];
					}
					$computed_email_total += max( 0.0, $line_price );
					$price = Plugin::clean_price_text( (string) wc_price( $line_price, $curr ? array( 'currency' => $curr ) : array() ) );
				} else {
					$pname = (string) ( $it['sample_name'] ?? 'Handcrafted Luxury Item' );
					$img   = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'thumbnail' ) : '';
					$line_fallback = ! empty( $it['line_total'] ) ? (float) $it['line_total'] : $raw_total;
					$computed_email_total += max( 0.0, $line_fallback );
					$price = function_exists( 'wc_price' )
						? Plugin::clean_price_text( (string) wc_price( $line_fallback, $curr ? array( 'currency' => $curr ) : array() ) )
						: number_format( $line_fallback, 2 ) . ' ' . $curr;
				}

				$img_tag = '' !== $img
					? '<img src="' . esc_url( (string) $img ) . '" width="56" height="56" style="border-radius:8px;object-fit:contain;background:#fff;border:1px solid #e2e8f0;display:block;" alt="' . esc_attr( $pname ) . '" />'
					: '';

				$rows_html .= '<tr>'
					. '<td style="padding:10px 0;border-bottom:1px solid #ede6da;width:68px;">' . $img_tag . '</td>'
					. '<td style="padding:10px 10px;border-bottom:1px solid #ede6da;font-family:Arial,sans-serif;font-size:14px;color:#111827;text-align:' . esc_attr( $align ) . ';">'
					. '<strong>' . esc_html( $pname ) . '</strong><br><span style="color:#64748b;font-size:12px;">' . esc_html( $defs['qty_label'] ) . ': ' . $qty . '</span></td>'
					. '<td style="padding:10px 0;border-bottom:1px solid #ede6da;font-family:Arial,sans-serif;font-size:14px;font-weight:700;color:#111827;text-align:' . ( $is_rtl ? 'left' : 'right' ) . ';white-space:nowrap;">' . esc_html( $price ) . '</td>'
					. '</tr>';
			}

			if ( $raw_total <= 0 && $computed_email_total > 0 ) {
				$raw_total = $computed_email_total;
			}
			$total_text = function_exists( 'wc_price' )
				? Plugin::clean_price_text( (string) wc_price( $raw_total, $curr ? array( 'currency' => $curr ) : array() ) )
				: number_format( $raw_total, 2 ) . ' ' . $curr;

			$cust_name = trim( (string) ( $row['customer_name'] ?? '' ) );
			$greeting  = '' !== $cust_name
				? strtr( $defs['greeting_named'], array( '{customer_name}' => $cust_name ) )
				: $defs['greeting_anon'];
			$greeting  = self::enforce_non_persian_text( $greeting, $lang, $defs['greeting_anon'] );

			$tokens = array(
				'{customer_name}' => '' !== $cust_name ? $cust_name : trim( str_replace( array( ',', '،', ':' ), '', $defs['greeting_anon'] ) ),
				'{site_name}'     => $site_name,
				'{cart_total}'    => $total_text,
				'{items_count}'   => (string) $items_count,
				'{discount}'      => $disc_str,
				'{coupon_code}'   => $coupon,
			);

			$sf      = 2 === $stage ? '2' : '1';
			$subject = self::resolve_email_template_field( $cfg, $lang, 'subject_' . $sf, $tokens );
			$heading = self::resolve_email_template_field( $cfg, $lang, 'heading_' . $sf, $tokens );
			$intro   = self::resolve_email_template_field( $cfg, $lang, 'intro_' . $sf, $tokens );
			$cta_lbl = self::resolve_email_template_field( $cfg, $lang, 'cta_' . $sf, $tokens );
			$cpn_lbl = self::resolve_email_template_field( $cfg, $lang, 'coupon_label', $tokens );
			$ftr_lbl = self::resolve_email_template_field( $cfg, $lang, 'footer_note', $tokens );

			$coupon_box = '';
			if ( 2 === $stage && '' !== $coupon ) {
				$coupon_box = '<div style="margin:20px 0;padding:16px;border:2px dashed #b99156;border-radius:12px;background:#fffbeb;text-align:center;">'
					. '<div style="font-size:12px;color:#92400e;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;">' . esc_html( $cpn_lbl ) . '</div>'
					. '<div style="font-size:22px;font-weight:800;letter-spacing:2px;color:#111827;margin-top:6px;">' . esc_html( $coupon ) . '</div>'
					. '</div>';
			}

			$html = '<div dir="' . esc_attr( $dir ) . '" style="background:#ffffff;border-radius:16px;padding:30px 26px;border:1px solid #e6ddd0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,Arial,sans-serif;color:#1f1b18;text-align:' . esc_attr( $align ) . ';">'
				. '<div style="text-align:center;margin-bottom:20px;padding-bottom:16px;border-bottom:1px solid #f1ebe0;">'
				. '<div style="font-size:11px;font-weight:800;letter-spacing:0.12em;text-transform:uppercase;color:#b99156;">' . esc_html( $site_name ) . '</div>'
				. '<h2 style="margin:8px 0 0;font-size:22px;color:#111827;">' . esc_html( $heading ) . '</h2>'
				. '</div>'
				. '<p style="font-size:14px;font-weight:700;color:#111827;margin:0 0 10px;">' . esc_html( $greeting ) . '</p>'
				. '<p style="font-size:14px;line-height:1.65;color:#334155;margin:0 0 18px;">' . esc_html( $intro ) . '</p>'
				. '<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:14px 0;">'
				. $rows_html
				. '<tr><td colspan="2" style="padding:12px 0;font-size:14px;font-weight:700;color:#111827;text-align:' . esc_attr( $align ) . ';">' . esc_html( $defs['total_label'] ) . '</td>'
				. '<td style="padding:12px 0;font-size:16px;font-weight:800;color:#111827;text-align:' . ( $is_rtl ? 'left' : 'right' ) . ';">' . esc_html( $total_text ) . '</td></tr>'
				. '</table>'
				. $coupon_box
				. '<div style="text-align:center;margin:26px 0 18px;">'
				. '<a href="' . esc_url( $rec_url ) . '" style="display:inline-block;background:#111827;color:#fde6b6;text-decoration:none;font-weight:700;font-size:15px;padding:14px 28px;border-radius:10px;">' . esc_html( $cta_lbl ) . '</a>'
				. '</div>'
				. '<p style="font-size:11.5px;color:#64748b;text-align:center;margin:0;padding-top:14px;border-top:1px solid #f1ebe0;">' . esc_html( $ftr_lbl ) . '</p>'
				. '</div>';
		} finally {
			if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
				Polylang_Compat::restore_email_locale( $switched );
			}
		}

		return array(
			'subject'     => $subject,
			'html'        => $html,
			'lang'        => $lang,
			'coupon_code' => $coupon,
		);
	}

	/**
	 * Send localized Stage 1 or Stage 2 abandoned cart reminder email and record exact sent language.
	 *
	 * @param array<string, mixed> $row   Cart DB row.
	 * @param int                  $stage Stage 1 or 2.
	 */
	public static function send_reminder_email( array $row, int $stage = 1 ): bool {
		$email = sanitize_email( (string) ( $row['email'] ?? '' ) );
		$id    = absint( $row['id'] ?? 0 );
		if ( ! is_email( $email ) || $id <= 0 ) {
			return false;
		}
		$items = json_decode( (string) ( $row['cart_json'] ?? '' ), true );
		if ( ! is_array( $items ) || empty( $items ) ) {
			return false;
		}

		$cfg    = self::get_config();
		$coupon = sanitize_text_field( (string) ( $row['coupon_code'] ?? '' ) );
		if ( 2 === $stage && '' === $coupon && (float) ( $cfg['coupon_discount_pct'] ?? 10 ) > 0 ) {
			$coupon = self::create_recovery_coupon(
				$id,
				$email,
				(float) ( $cfg['coupon_discount_pct'] ?? 10 ),
				(int) ( $cfg['coupon_expiry_days'] ?? 3 )
			);
		}

		$payload = self::build_email_payload( $row, $stage, $cfg, $coupon );
		$lang    = $payload['lang'];
		$subject = $payload['subject'];
		$html    = $payload['html'];

		$ok  = false;
		$err = '';
		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( Loyalty_Notifications::class, 'deliver_custom_email' ) ) {
			$res = Loyalty_Notifications::deliver_custom_email( $email, $subject, $html, $lang, 'abandoned_cart_s' . $stage );
			$ok  = ! empty( $res['ok'] );
			$err = $ok ? '' : sanitize_text_field( (string) ( $res['message'] ?? 'Mail delivery error' ) );
		} else {
			$switched = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::switch_email_locale( $lang ) : false;
			try {
				$ok = (bool) wp_mail( $email, wp_strip_all_tags( $subject ), $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
			} finally {
				if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
					Polylang_Compat::restore_email_locale( $switched );
				}
			}
		}

		global $wpdb;
		$table = self::table_name();
		if ( $ok ) {
			$wpdb->update(
				$table,
				array(
					'emails_sent'   => $stage,
					'sent_lang'     => $lang,
					'coupon_code'   => $coupon,
					'last_email_at' => current_time( 'mysql' ),
					'last_error'    => '',
				),
				array( 'id' => $id ),
				array( '%d', '%s', '%s', '%s', '%s' ),
				array( '%d' )
			);
		} else {
			$wpdb->update(
				$table,
				array( 'last_error' => substr( $err ?: 'Delivery failed', 0, 240 ) ),
				array( 'id' => $id ),
				array( '%s' ),
				array( '%d' )
			);
		}
		return $ok;
	}

	/**
	 * Summary stats + per-language sent breakdown for Admin Hub, KPI cards, and Admin Report emails.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_summary_stats(): array {
		global $wpdb;
		$table = self::table_name();
		$found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $found !== $table ) {
			return array(
				'abandoned_count' => 0,
				'abandoned_value' => 0.0,
				'recovered_count' => 0,
				'recovered_value' => 0.0,
				'recovery_rate'   => 0.0,
				'emails_sent_tot' => 0,
				'by_language'     => array(),
			);
		}
		$row = $wpdb->get_row(
			"SELECT
				SUM(CASE WHEN status = 'abandoned' THEN 1 ELSE 0 END) AS ab_cnt,
				SUM(CASE WHEN status = 'abandoned' THEN cart_total ELSE 0 END) AS ab_val,
				SUM(CASE WHEN status = 'recovered' THEN 1 ELSE 0 END) AS rec_cnt,
				SUM(CASE WHEN status = 'recovered' THEN cart_total ELSE 0 END) AS rec_val,
				SUM(CASE WHEN emails_sent > 0 THEN 1 ELSE 0 END) AS sent_cnt
			FROM {$table}",
			ARRAY_A
		);
		$lang_rows = $wpdb->get_results(
			"SELECT
				COALESCE(NULLIF(sent_lang, ''), NULLIF(lang, ''), 'en') AS code,
				COUNT(*) AS total_carts,
				SUM(CASE WHEN emails_sent > 0 THEN 1 ELSE 0 END) AS sent_emails,
				SUM(CASE WHEN status = 'abandoned' THEN 1 ELSE 0 END) AS abandoned,
				SUM(CASE WHEN status = 'recovered' THEN 1 ELSE 0 END) AS recovered,
				SUM(CASE WHEN status = 'recovered' THEN cart_total ELSE 0 END) AS rec_value
			FROM {$table}
			GROUP BY code
			ORDER BY total_carts DESC",
			ARRAY_A
		);
		$by_lang = array();
		foreach ( (array) $lang_rows as $lr ) {
			$code = strtolower( substr( sanitize_key( (string) ( $lr['code'] ?? 'en' ) ), 0, 2 ) ) ?: 'en';
			if ( ! isset( $by_lang[ $code ] ) ) {
				$by_lang[ $code ] = array(
					'total_carts' => 0,
					'sent_emails' => 0,
					'abandoned'   => 0,
					'recovered'   => 0,
					'rec_value'   => 0.0,
				);
			}
			$by_lang[ $code ]['total_carts'] += (int) ( $lr['total_carts'] ?? 0 );
			$by_lang[ $code ]['sent_emails'] += (int) ( $lr['sent_emails'] ?? 0 );
			$by_lang[ $code ]['abandoned']   += (int) ( $lr['abandoned'] ?? 0 );
			$by_lang[ $code ]['recovered']   += (int) ( $lr['recovered'] ?? 0 );
			$by_lang[ $code ]['rec_value']   += (float) ( $lr['rec_value'] ?? 0 );
		}

		$ab   = (int) ( $row['ab_cnt'] ?? 0 );
		$rec  = (int) ( $row['rec_cnt'] ?? 0 );
		$rate = ( $ab + $rec ) > 0 ? round( ( $rec / ( $ab + $rec ) ) * 100, 1 ) : 0.0;

		return array(
			'abandoned_count' => $ab,
			'abandoned_value' => (float) ( $row['ab_val'] ?? 0 ),
			'recovered_count' => $rec,
			'recovered_value' => (float) ( $row['rec_val'] ?? 0 ),
			'recovery_rate'   => $rate,
			'emails_sent_tot' => (int) ( $row['sent_cnt'] ?? 0 ),
			'by_language'     => $by_lang,
		);
	}

	/**
	 * Send scheduled or manual HTML summary report to the Website Administrator Email.
	 */
	public static function send_admin_summary_report(): array {
		$cfg        = self::get_config();
		$raw_emails = (string) ( $cfg['admin_report_email'] ?? get_option( 'admin_email', '' ) );
		$recipients = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $raw_emails ) ) ), 'is_email' );
		if ( empty( $recipients ) ) {
			$fallback = sanitize_email( (string) get_option( 'admin_email', '' ) );
			if ( is_email( $fallback ) ) {
				$recipients = array( $fallback );
			}
		}
		if ( empty( $recipients ) ) {
			return array( 'ok' => false, 'message' => __( 'No valid administrator email configured.', 'wsp-elementor-product' ) );
		}

		global $wpdb;
		$table     = self::table_name();
		$stats     = self::get_summary_stats();
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$recent    = $wpdb->get_results( "SELECT * FROM {$table} WHERE email <> '' ORDER BY updated_at DESC LIMIT 15", ARRAY_A );
		$curr_fmt  = static function ( float $amt ): string {
			return function_exists( 'wc_price' ) ? Plugin::clean_price_text( (string) wc_price( $amt ) ) : number_format( $amt, 2 );
		};

		$lang_rows_html = '';
		foreach ( (array) ( $stats['by_language'] ?? array() ) as $lcode => $lstat ) {
			$ldisp = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_language_display( $lcode ) : strtoupper( $lcode );
			$lang_rows_html .= '<tr>'
				. '<td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;"><strong>' . esc_html( $ldisp ) . '</strong></td>'
				. '<td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:center;">' . (int) $lstat['total_carts'] . '</td>'
				. '<td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:center;">' . (int) $lstat['sent_emails'] . '</td>'
				. '<td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:center;">' . (int) $lstat['recovered'] . '</td>'
				. '<td style="padding:8px 10px;border-bottom:1px solid #e2e8f0;text-align:right;font-weight:700;">' . esc_html( $curr_fmt( (float) $lstat['rec_value'] ) ) . '</td>'
				. '</tr>';
		}

		$recent_rows_html = '';
		foreach ( (array) $recent as $rr ) {
			$lang_disp = strtoupper( (string) ( $rr['sent_lang'] ?: $rr['lang'] ?: 'en' ) );
			$recent_rows_html .= '<tr>'
				. '<td style="padding:7px 8px;border-bottom:1px solid #f1f5f9;">' . esc_html( (string) $rr['email'] ) . '</td>'
				. '<td style="padding:7px 8px;border-bottom:1px solid #f1f5f9;text-align:center;"><code>' . esc_html( $lang_disp ) . '</code></td>'
				. '<td style="padding:7px 8px;border-bottom:1px solid #f1f5f9;text-align:right;">' . esc_html( $curr_fmt( (float) $rr['cart_total'] ) ) . '</td>'
				. '<td style="padding:7px 8px;border-bottom:1px solid #f1f5f9;text-align:center;">' . esc_html( ucfirst( (string) $rr['status'] ) ) . ' (' . (int) $rr['emails_sent'] . '/2)</td>'
				. '</tr>';
		}

		$subject = sprintf( '[%s] Abandoned Cart & Recovery Report — %s Recovered (%s%%)', $site_name, $curr_fmt( (float) $stats['recovered_value'] ), (string) $stats['recovery_rate'] );
		$html    = '<div style="background:#ffffff;border-radius:16px;padding:28px;border:1px solid #e2e8f0;font-family:Arial,sans-serif;color:#0f172a;">'
			. '<h2 style="margin:0 0 6px;color:#111827;">Veltron Abandoned Cart Executive Report</h2>'
			. '<p style="margin:0 0 18px;color:#64748b;font-size:13px;">Site: <strong>' . esc_html( $site_name ) . '</strong> &bull; Generated: ' . esc_html( current_time( 'Y-m-d H:i' ) ) . '</p>'
			. '<table role="presentation" width="100%" cellspacing="0" cellpadding="8" style="border-collapse:separate;border-spacing:8px 0;margin:0 -8px 20px;"><tr>'
			. '<td style="background:#fffbeb;border:1px solid #fde68a;border-radius:10px;text-align:center;"><div style="font-size:11px;color:#92400e;">Abandoned Carts</div><div style="font-size:20px;font-weight:800;">' . (int) $stats['abandoned_count'] . '</div><div style="font-size:12px;color:#78350f;">' . esc_html( $curr_fmt( (float) $stats['abandoned_value'] ) ) . '</div></td>'
			. '<td style="background:#ecfdf5;border:1px solid #a7f3d0;border-radius:10px;text-align:center;"><div style="font-size:11px;color:#065f46;">Recovered Revenue</div><div style="font-size:20px;font-weight:800;">' . esc_html( $curr_fmt( (float) $stats['recovered_value'] ) ) . '</div><div style="font-size:12px;color:#047857;">' . (int) $stats['recovered_count'] . ' orders</div></td>'
			. '<td style="background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;text-align:center;"><div style="font-size:11px;color:#475569;">Recovery Rate</div><div style="font-size:20px;font-weight:800;">' . esc_html( (string) $stats['recovery_rate'] ) . '%</div><div style="font-size:12px;color:#64748b;">' . (int) $stats['emails_sent_tot'] . ' emailed</div></td>'
			. '</tr></table>'
			. '<h3 style="margin:16px 0 8px;font-size:15px;">Performance &amp; Language Breakdown</h3>'
			. '<table width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:13px;margin-bottom:20px;">'
			. '<thead><tr style="background:#f1f5f9;"><th style="padding:8px 10px;text-align:left;">Language</th><th style="padding:8px 10px;">Carts</th><th style="padding:8px 10px;">Sent Emails</th><th style="padding:8px 10px;">Recovered</th><th style="padding:8px 10px;text-align:right;">Revenue</th></tr></thead>'
			. '<tbody>' . ( $lang_rows_html ?: '<tr><td colspan="5" style="padding:10px;text-align:center;color:#64748b;">No language records yet.</td></tr>' ) . '</tbody></table>'
			. '<h3 style="margin:16px 0 8px;font-size:15px;">Latest Captured &amp; Sent Queue</h3>'
			. '<table width="100%" cellspacing="0" cellpadding="0" style="border-collapse:collapse;font-size:12.5px;">'
			. '<thead><tr style="background:#f1f5f9;"><th style="padding:7px 8px;text-align:left;">Customer</th><th style="padding:7px 8px;">Detected Lang</th><th style="padding:7px 8px;text-align:right;">Total</th><th style="padding:7px 8px;">Status</th></tr></thead>'
			. '<tbody>' . ( $recent_rows_html ?: '<tr><td colspan="4" style="padding:10px;text-align:center;color:#64748b;">No recent carts.</td></tr>' ) . '</tbody></table>'
			. '<p style="margin:20px 0 0;text-align:center;"><a href="' . esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) . '" style="display:inline-block;background:#111827;color:#fde6b6;text-decoration:none;font-weight:700;padding:10px 20px;border-radius:8px;font-size:13px;">Open Abandoned Carts Dashboard</a></p>'
			. '</div>';

		$sent_any = false;
		$last_err = '';
		$rep_lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
		foreach ( $recipients as $to ) {
			if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( Loyalty_Notifications::class, 'deliver_custom_email' ) ) {
				$res = Loyalty_Notifications::deliver_custom_email( $to, $subject, $html, $rep_lang, 'admin_ac_report' );
				if ( ! empty( $res['ok'] ) ) {
					$sent_any = true;
				} else {
					$last_err = (string) ( $res['message'] ?? '' );
				}
			} elseif ( wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) ) ) {
				$sent_any = true;
			}
		}

		if ( $sent_any ) {
			$cfg['last_admin_report_at'] = current_time( 'mysql' );
			self::save_config( $cfg );
		}
		return array(
			'ok'      => $sent_any,
			'message' => $sent_any ? __( 'Admin report email sent successfully.', 'wsp-elementor-product' ) : ( $last_err ?: __( 'Failed to deliver admin report email.', 'wsp-elementor-product' ) ),
		);
	}

	/**
	 * Send instant alert email to site admin whenever an emailed abandoned cart is recovered!
	 *
	 * @param \WC_Order            $order Order object.
	 * @param array<string, mixed> $prior Cart DB row.
	 */
	private static function send_instant_recovery_alert_to_admin( \WC_Order $order, array $prior ): void {
		$cfg        = self::get_config();
		$raw_emails = (string) ( $cfg['admin_report_email'] ?? get_option( 'admin_email', '' ) );
		$recipients = array_filter( array_map( 'sanitize_email', array_map( 'trim', explode( ',', $raw_emails ) ) ), 'is_email' );
		if ( empty( $recipients ) ) {
			return;
		}
		$site_name = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$lang_code = strtoupper( (string) ( $prior['sent_lang'] ?: $prior['lang'] ?: 'en' ) );
		$total_str = Plugin::clean_price_text( (string) wc_price( (float) $order->get_total(), array( 'currency' => $order->get_currency() ) ) );
		$subject   = sprintf( '[%s] Cart Recovered! Order #%s (%s) — %s', $site_name, $order->get_order_number(), $lang_code, $total_str );
		$html      = '<div style="background:#ffffff;border-radius:14px;padding:24px;border:1px solid #a7f3d0;font-family:Arial,sans-serif;color:#0f172a;">'
			. '<h3 style="margin:0 0 10px;color:#065f46;">Abandoned Cart Recovered!</h3>'
			. '<p style="margin:0 0 12px;font-size:14px;">Customer <strong>' . esc_html( $order->get_billing_email() ) . '</strong> completed Order <strong>#' . esc_html( $order->get_order_number() ) . '</strong> after receiving reminder email(s).</p>'
			. '<ul style="margin:0 0 16px;padding-left:18px;font-size:13px;line-height:1.8;">'
			. '<li><strong>Order Value:</strong> ' . esc_html( $total_str ) . '</li>'
			. '<li><strong>Detected / Emailed Language:</strong> ' . esc_html( $lang_code ) . '</li>'
			. '<li><strong>Reminders Sent:</strong> ' . (int) ( $prior['emails_sent'] ?? 1 ) . '</li>'
			. '</ul>'
			. '<a href="' . esc_url( $order->get_edit_order_url() ) . '" style="display:inline-block;background:#065f46;color:#ffffff;text-decoration:none;padding:9px 16px;border-radius:8px;font-weight:700;font-size:13px;">View Order in WooCommerce</a>'
			. '</div>';

		$rep_lang = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
		foreach ( $recipients as $to ) {
			if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( Loyalty_Notifications::class, 'deliver_custom_email' ) ) {
				Loyalty_Notifications::deliver_custom_email( $to, $subject, $html, $rep_lang, 'admin_ac_recovered' );
			} else {
				wp_mail( $to, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
			}
		}
	}

	/**
	 * Cron handler for scheduled admin summary report.
	 */
	public static function dispatch_scheduled_admin_report(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enabled'] ?? 'yes' ) || 'yes' !== ( $cfg['admin_report_enabled'] ?? 'yes' ) || 'off' === ( $cfg['admin_report_frequency'] ?? 'daily' ) ) {
			return;
		}
		self::send_admin_summary_report();
	}

	/**
	 * Handle Admin settings + Per-Language Email Templates save.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );

		$raw  = isset( $_POST['wsp_ac'] ) && is_array( $_POST['wsp_ac'] ) ? wp_unslash( $_POST['wsp_ac'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$prev = self::get_config();

		$clean_tpls = is_array( $prev['templates'] ?? null ) ? $prev['templates'] : array();
		if ( isset( $raw['templates'] ) && is_array( $raw['templates'] ) ) {
			foreach ( $raw['templates'] as $l_slug => $t_fields ) {
				$ls = strtolower( substr( sanitize_key( (string) $l_slug ), 0, 2 ) );
				if ( '' === $ls || ! is_array( $t_fields ) ) {
					continue;
				}
				$allowed = array( 'subject_1', 'heading_1', 'intro_1', 'cta_1', 'subject_2', 'heading_2', 'intro_2', 'cta_2', 'coupon_label', 'footer_note' );
				foreach ( $allowed as $fk ) {
					if ( isset( $t_fields[ $fk ] ) ) {
						$clean_tpls[ $ls ][ $fk ] = ( false !== strpos( $fk, 'intro' ) )
							? sanitize_textarea_field( (string) $t_fields[ $fk ] )
							: sanitize_text_field( (string) $t_fields[ $fk ] );
					}
				}
			}
		}

		$freq = sanitize_key( (string) ( $raw['admin_report_frequency'] ?? 'daily' ) );
		if ( ! in_array( $freq, array( 'off', 'daily', 'weekly' ), true ) ) {
			$freq = 'daily';
		}

		$new = array(
			'enabled'                  => ! empty( $raw['enabled'] ) ? 'yes' : 'no',
			'abandon_delay_mins'       => max( 15, min( 1440, absint( $raw['abandon_delay_mins'] ?? 30 ) ) ),
			'second_email_hours'       => max( 2, min( 168, absint( $raw['second_email_hours'] ?? 24 ) ) ),
			'coupon_discount_pct'      => max( 0, min( 60, (float) ( $raw['coupon_discount_pct'] ?? 10 ) ) ),
			'coupon_expiry_days'       => max( 1, min( 30, absint( $raw['coupon_expiry_days'] ?? 3 ) ) ),
			'retention_days'           => max( 7, min( 180, absint( $raw['retention_days'] ?? 30 ) ) ),
			'templates'                => $clean_tpls,
			'admin_report_enabled'     => ! empty( $raw['admin_report_enabled'] ) ? 'yes' : 'no',
			'admin_report_email'       => sanitize_text_field( (string) ( $raw['admin_report_email'] ?? get_option( 'admin_email', '' ) ) ),
			'admin_report_frequency'   => $freq,
			'admin_report_on_recovery' => ! empty( $raw['admin_report_on_recovery'] ) ? 'yes' : 'no',
			'last_admin_report_at'     => (string) ( $prev['last_admin_report_at'] ?? '' ),
		);
		self::save_config( $new );
		wp_clear_scheduled_hook( self::ADMIN_REPORT_HOOK );
		self::ensure_cron_scheduled();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&ac_saved=1' ) );
		exit;
	}

	/**
	 * Handle admin send test email for a specific language & stage.
	 */
	public static function handle_send_test_email(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_TEST );

		$to    = isset( $_POST['test_email'] ) ? sanitize_email( wp_unslash( (string) $_POST['test_email'] ) ) : '';
		$lang  = isset( $_POST['test_lang'] ) ? sanitize_key( wp_unslash( (string) $_POST['test_lang'] ) ) : 'en';
		$stage = ( isset( $_POST['test_stage'] ) && 2 === (int) $_POST['test_stage'] ) ? 2 : 1;
		if ( ! is_email( $to ) ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&ac_test=err' ) );
			exit;
		}

		$sample_row = array(
			'id'             => 0,
			'lang'           => $lang,
			'customer_name'  => 'Alex',
			'currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR',
			'cart_total'     => 189.00,
			'items_override' => array(
				array(
					'product_id'  => 0,
					'quantity'    => 1,
					'sample_name' => 'Signature Atelier Piece',
				),
			),
		);
		$payload = self::build_email_payload( $sample_row, $stage, self::get_config(), 2 === $stage ? 'VELTRON-TEST10' : '' );
		$ok      = false;
		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) && method_exists( Loyalty_Notifications::class, 'deliver_custom_email' ) ) {
			$res = Loyalty_Notifications::deliver_custom_email( $to, '[TEST ' . strtoupper( $payload['lang'] ) . '] ' . $payload['subject'], $payload['html'], $payload['lang'], 'abandoned_cart_test' );
			$ok  = ! empty( $res['ok'] );
		} else {
			$ok = (bool) wp_mail( $to, '[TEST] ' . $payload['subject'], $payload['html'], array( 'Content-Type: text/html; charset=UTF-8' ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&ac_test=' . ( $ok ? 'ok' : 'err' ) ) );
		exit;
	}

	/**
	 * Handle on-demand Send Admin Report Now button.
	 */
	public static function handle_send_admin_report_now(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_REPORT );
		$res = self::send_admin_summary_report();
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&ac_rep=' . ( ! empty( $res['ok'] ) ? 'ok' : 'err' ) ) );
		exit;
	}

	/**
	 * Handle manual row action (send reminder / delete / sweep now).
	 */
	public static function handle_row_action(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ACTION );
		global $wpdb;
		$table = self::table_name();
		$act   = sanitize_key( (string) ( $_GET['do'] ?? '' ) );
		$id    = absint( $_GET['id'] ?? 0 );

		if ( 'send' === $act && $id > 0 ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d LIMIT 1", $id ), ARRAY_A );
			if ( $row ) {
				$next_stage = ( (int) $row['emails_sent'] >= 1 ) ? 2 : 1;
				self::send_reminder_email( $row, $next_stage );
			}
		} elseif ( 'delete' === $act && $id > 0 ) {
			$wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );
		} elseif ( 'sweep_now' === $act ) {
			self::sweep_abandoned_carts();
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&ac_acted=1' ) );
		exit;
	}

	/**
	 * Render Admin Hub page with Email Template Studio, Language Audit, Admin Reporting & Recovery Queue.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		global $wpdb;
		self::maybe_install_schema();
		$cfg   = self::get_config();
		$stats = self::get_summary_stats();
		$table = self::table_name();

		$filter_lang = isset( $_GET['filter_lang'] ) ? strtolower( substr( sanitize_key( wp_unslash( (string) $_GET['filter_lang'] ) ), 0, 2 ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $filter_lang ) {
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE lang = %s ORDER BY updated_at DESC LIMIT 60", $filter_lang ), ARRAY_A );
		} else {
			$rows = $wpdb->get_results( "SELECT * FROM {$table} ORDER BY updated_at DESC LIMIT 60", ARRAY_A );
		}

		$site_langs = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::get_site_frontend_languages()
			: array( strtolower( substr( get_locale(), 0, 2 ) ) ?: 'en' );
		if ( empty( $site_langs ) ) {
			$site_langs = array( 'en' );
		}
		$first_lang = (string) reset( $site_langs );

		$preview_samples = array();
		foreach ( $site_langs as $sl ) {
			$s_row = array(
				'id'             => 0,
				'lang'           => $sl,
				'customer_name'  => 'Alex',
				'currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'EUR',
				'cart_total'     => 189.00,
				'items_override' => array(
					array(
						'product_id'  => 0,
						'quantity'    => 1,
						'sample_name' => 'Signature Atelier Piece',
					),
				),
			);
			$p1 = self::build_email_payload( $s_row, 1, $cfg, '' );
			$p2 = self::build_email_payload( $s_row, 2, $cfg, 'VELTRON-VIP10' );
			$preview_samples[ $sl ] = array(
				's1_sub'  => $p1['subject'],
				's1_html' => $p1['html'],
				's2_sub'  => $p2['subject'],
				's2_html' => $p2['html'],
			);
		}

		$sweep_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&do=sweep_now' ), self::NONCE_ACTION );
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<?php if ( isset( $_GET['ac_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Abandoned Cart settings, email templates & admin reporting saved.', 'wsp-elementor-product' ); ?></div>
			<?php elseif ( isset( $_GET['ac_acted'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Action executed and queue updated.', 'wsp-elementor-product' ); ?></div>
			<?php elseif ( isset( $_GET['ac_test'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice <?php echo 'ok' === sanitize_key( wp_unslash( $_GET['ac_test'] ) ) ? 'is-success' : 'is-error'; ?>"><?php echo 'ok' === sanitize_key( wp_unslash( $_GET['ac_test'] ) ) ? esc_html__( 'Test email sent in the selected storefront language (zero Persian leakage).', 'wsp-elementor-product' ) : esc_html__( 'Could not send test email. Please check email address or SMTP settings.', 'wsp-elementor-product' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></div>
			<?php elseif ( isset( $_GET['ac_rep'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice <?php echo 'ok' === sanitize_key( wp_unslash( $_GET['ac_rep'] ) ) ? 'is-success' : 'is-error'; ?>"><?php echo 'ok' === sanitize_key( wp_unslash( $_GET['ac_rep'] ) ) ? esc_html__( 'Executive summary report sent to the administrator email.', 'wsp-elementor-product' ) : esc_html__( 'Failed to send administrator report email.', 'wsp-elementor-product' ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?></div>
			<?php endif; ?>

			<div class="wsp-hub-kpis">
				<div class="wsp-hub-kpi">
					<span class="wsp-kpi-lbl"><?php esc_html_e( 'Abandoned Carts', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-kpi-val"><?php echo esc_html( number_format_i18n( $stats['abandoned_count'] ) ); ?></strong>
					<small><?php echo wp_kses_post( function_exists( 'wc_price' ) ? wc_price( $stats['abandoned_value'] ) : number_format( $stats['abandoned_value'], 2 ) ); ?> <?php esc_html_e( 'pending', 'wsp-elementor-product' ); ?></small>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-kpi-lbl"><?php esc_html_e( 'Recovered Revenue', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-kpi-val"><?php echo wp_kses_post( function_exists( 'wc_price' ) ? wc_price( $stats['recovered_value'] ) : number_format( $stats['recovered_value'], 2 ) ); ?></strong>
					<small><?php echo esc_html( number_format_i18n( $stats['recovered_count'] ) ); ?> <?php esc_html_e( 'orders recovered', 'wsp-elementor-product' ); ?></small>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-kpi-lbl"><?php esc_html_e( 'Recovery Rate', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-kpi-val"><?php echo esc_html( $stats['recovery_rate'] ); ?>%</strong>
					<small><?php echo esc_html( number_format_i18n( $stats['emails_sent_tot'] ) ); ?> <?php esc_html_e( 'carts emailed', 'wsp-elementor-product' ); ?></small>
				</div>
			</div>

			<?php if ( ! empty( $stats['by_language'] ) ) : ?>
				<div class="wsp-hub-card" style="padding:14px 18px;margin-bottom:16px;display:flex;flex-wrap:wrap;align-items:center;gap:10px;justify-content:space-between;">
					<div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;">
						<strong style="font-size:13px;"><?php esc_html_e( 'Detected Languages & Sent Emails:', 'wsp-elementor-product' ); ?></strong>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ); ?>" class="button button-small <?php echo '' === $filter_lang ? 'button-primary' : ''; ?>"><?php esc_html_e( 'All', 'wsp-elementor-product' ); ?></a>
						<?php foreach ( $stats['by_language'] as $lc => $lstat ) : ?>
							<?php $ldisp = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_language_display( $lc ) : strtoupper( $lc ); ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&filter_lang=' . rawurlencode( $lc ) ) ); ?>" class="button button-small <?php echo $filter_lang === $lc ? 'button-primary' : ''; ?>">
								<?php echo esc_html( $ldisp ); ?>: <?php echo (int) $lstat['sent_emails']; ?> <?php esc_html_e( 'sent', 'wsp-elementor-product' ); ?> / <?php echo (int) $lstat['total_carts']; ?> <?php esc_html_e( 'carts', 'wsp-elementor-product' ); ?>
							</a>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADMIN ); ?>" />
				<?php wp_nonce_field( self::NONCE_ADMIN ); ?>

				<h2><?php esc_html_e( '1. Automation Rules & Recovery Incentives', 'wsp-elementor-product' ); ?></h2>
				<div class="wsp-hub-form-grid">
					<label>
						<input type="checkbox" name="wsp_ac[enabled]" value="1" <?php checked( 'yes', $cfg['enabled'] ?? 'yes' ); ?> />
						<strong><?php esc_html_e( 'Enable Automatic Abandoned Cart Capture & Recovery Emails', 'wsp-elementor-product' ); ?></strong>
					</label>
					<label>
						<span><?php esc_html_e( 'Abandonment Delay (minutes after inactivity)', 'wsp-elementor-product' ); ?></span>
						<input type="number" name="wsp_ac[abandon_delay_mins]" min="15" max="1440" value="<?php echo esc_attr( (string) ( $cfg['abandon_delay_mins'] ?? 30 ) ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( '2nd Incentive Email Delay (hours)', 'wsp-elementor-product' ); ?></span>
						<input type="number" name="wsp_ac[second_email_hours]" min="2" max="168" value="<?php echo esc_attr( (string) ( $cfg['second_email_hours'] ?? 24 ) ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Stage 2 Recovery Coupon Discount (%)', 'wsp-elementor-product' ); ?></span>
						<input type="number" step="0.5" name="wsp_ac[coupon_discount_pct]" min="0" max="60" value="<?php echo esc_attr( (string) ( $cfg['coupon_discount_pct'] ?? 10 ) ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Coupon Expiry (days)', 'wsp-elementor-product' ); ?></span>
						<input type="number" name="wsp_ac[coupon_expiry_days]" min="1" max="30" value="<?php echo esc_attr( (string) ( $cfg['coupon_expiry_days'] ?? 3 ) ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Auto-Clean Abandoned Rows After (days)', 'wsp-elementor-product' ); ?></span>
						<input type="number" name="wsp_ac[retention_days]" min="7" max="180" value="<?php echo esc_attr( (string) ( $cfg['retention_days'] ?? 30 ) ); ?>" />
					</label>
				</div>

				<hr style="margin:22px 0;" />
				<h2><?php esc_html_e( '2. Smart Editable Email Templates (Per Polylang Language)', 'wsp-elementor-product' ); ?></h2>
				<p style="font-size:12.5px;color:#475569;margin-top:0;">
					<?php esc_html_e( 'Each customer receives emails strictly in the language detected on their cart/checkout page — never leaking admin dashboard language. Available tokens:', 'wsp-elementor-product' ); ?>
					<code>{customer_name}</code> <code>{site_name}</code> <code>{cart_total}</code> <code>{items_count}</code> <code>{discount}</code> <code>{coupon_code}</code>
				</p>

				<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:12px;">
					<?php foreach ( $site_langs as $sl ) : ?>
						<?php $ldisp = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_language_display( $sl ) : strtoupper( $sl ); ?>
						<button type="button" class="button <?php echo $sl === $first_lang ? 'button-primary' : ''; ?>" data-ac-lang-tab="<?php echo esc_attr( $sl ); ?>"><?php echo esc_html( $ldisp ); ?></button>
					<?php endforeach; ?>
				</div>

				<?php foreach ( $site_langs as $sl ) : ?>
					<?php
					$defs = self::get_localized_email_defaults( $sl );
					$tval = static function ( string $fk ) use ( $cfg, $sl, $defs ): string {
						$raw = isset( $cfg['templates'][ $sl ][ $fk ] ) ? trim( (string) $cfg['templates'][ $sl ][ $fk ] ) : '';
						return '' !== $raw ? self::enforce_non_persian_text( $raw, $sl, $defs[ $fk ] ?? '' ) : ( $defs[ $fk ] ?? '' );
					};
					?>
					<div data-ac-lang-pane="<?php echo esc_attr( $sl ); ?>" <?php echo $sl !== $first_lang ? 'hidden' : ''; ?> style="border:1px solid #e2e8f0;border-radius:12px;padding:16px;background:#f8fafc;">
						<div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
							<div>
								<h4 style="margin:0 0 10px;color:#0f172a;"><?php esc_html_e( 'Stage 1: Gentle Reminder Email', 'wsp-elementor-product' ); ?></h4>
								<label style="display:block;margin-bottom:8px;"><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'Subject', 'wsp-elementor-product' ); ?></span><input type="text" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][subject_1]" value="<?php echo esc_attr( $tval( 'subject_1' ) ); ?>" /></label>
								<label style="display:block;margin-bottom:8px;"><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'Email Heading', 'wsp-elementor-product' ); ?></span><input type="text" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][heading_1]" value="<?php echo esc_attr( $tval( 'heading_1' ) ); ?>" /></label>
								<label style="display:block;margin-bottom:8px;"><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'Body Message', 'wsp-elementor-product' ); ?></span><textarea rows="3" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][intro_1]"><?php echo esc_textarea( $tval( 'intro_1' ) ); ?></textarea></label>
								<label style="display:block;margin-bottom:8px;"><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'CTA Button Label', 'wsp-elementor-product' ); ?></span><input type="text" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][cta_1]" value="<?php echo esc_attr( $tval( 'cta_1' ) ); ?>" /></label>
								<button type="button" class="button button-secondary" data-ac-preview="<?php echo esc_attr( $sl ); ?>:1"><?php esc_html_e( 'Preview Stage 1 Email', 'wsp-elementor-product' ); ?></button>
							</div>
							<div>
								<h4 style="margin:0 0 10px;color:#0f172a;"><?php esc_html_e( 'Stage 2: Discount Coupon Winback Email', 'wsp-elementor-product' ); ?></h4>
								<label style="display:block;margin-bottom:8px;"><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'Subject', 'wsp-elementor-product' ); ?></span><input type="text" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][subject_2]" value="<?php echo esc_attr( $tval( 'subject_2' ) ); ?>" /></label>
								<label style="display:block;margin-bottom:8px;"><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'Email Heading', 'wsp-elementor-product' ); ?></span><input type="text" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][heading_2]" value="<?php echo esc_attr( $tval( 'heading_2' ) ); ?>" /></label>
								<label style="display:block;margin-bottom:8px;"><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'Body Message', 'wsp-elementor-product' ); ?></span><textarea rows="3" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][intro_2]"><?php echo esc_textarea( $tval( 'intro_2' ) ); ?></textarea></label>
								<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-bottom:8px;">
									<label><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'Coupon Box Title', 'wsp-elementor-product' ); ?></span><input type="text" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][coupon_label]" value="<?php echo esc_attr( $tval( 'coupon_label' ) ); ?>" /></label>
									<label><span style="display:block;font-size:12px;font-weight:600;"><?php esc_html_e( 'CTA Button Label', 'wsp-elementor-product' ); ?></span><input type="text" style="width:100%;" name="wsp_ac[templates][<?php echo esc_attr( $sl ); ?>][cta_2]" value="<?php echo esc_attr( $tval( 'cta_2' ) ); ?>" /></label>
								</div>
								<button type="button" class="button button-secondary" data-ac-preview="<?php echo esc_attr( $sl ); ?>:2"><?php esc_html_e( 'Preview Stage 2 Email', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
					</div>
				<?php endforeach; ?>

				<hr style="margin:22px 0;" />
				<h2><?php esc_html_e( '3. Automated Administrator Email Reports', 'wsp-elementor-product' ); ?></h2>
				<div class="wsp-hub-form-grid">
					<label>
						<input type="checkbox" name="wsp_ac[admin_report_enabled]" value="1" <?php checked( 'yes', $cfg['admin_report_enabled'] ?? 'yes' ); ?> />
						<strong><?php esc_html_e( 'Send Automated Summary Reports to Site Admin Email', 'wsp-elementor-product' ); ?></strong>
					</label>
					<label>
						<span><?php esc_html_e( 'Administrator Email(s) (comma-separated)', 'wsp-elementor-product' ); ?></span>
						<input type="text" name="wsp_ac[admin_report_email]" value="<?php echo esc_attr( (string) ( $cfg['admin_report_email'] ?? get_option( 'admin_email', '' ) ) ); ?>" />
					</label>
					<label>
						<span><?php esc_html_e( 'Report Schedule Frequency', 'wsp-elementor-product' ); ?></span>
						<select name="wsp_ac[admin_report_frequency]">
							<option value="daily" <?php selected( 'daily', $cfg['admin_report_frequency'] ?? 'daily' ); ?>><?php esc_html_e( 'Daily Digest (Once every 24 hours)', 'wsp-elementor-product' ); ?></option>
							<option value="weekly" <?php selected( 'weekly', $cfg['admin_report_frequency'] ?? 'daily' ); ?>><?php esc_html_e( 'Weekly Digest (Once every 7 days)', 'wsp-elementor-product' ); ?></option>
							<option value="off" <?php selected( 'off', $cfg['admin_report_frequency'] ?? 'daily' ); ?>><?php esc_html_e( 'Manual Only (On-Demand)', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>
					<label>
						<input type="checkbox" name="wsp_ac[admin_report_on_recovery]" value="1" <?php checked( 'yes', $cfg['admin_report_on_recovery'] ?? 'yes' ); ?> />
						<span><?php esc_html_e( 'Send Immediate Admin Email Alert When an Abandoned Cart is Recovered', 'wsp-elementor-product' ); ?></span>
					</label>
				</div>

				<p style="margin-top:16px;display:flex;gap:10px;flex-wrap:wrap;align-items:center;">
					<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save All Settings & Email Templates', 'wsp-elementor-product' ); ?></button>
					<a href="<?php echo esc_url( $sweep_url ); ?>" class="button"><?php esc_html_e( 'Run Sweep & Send Due Emails Now', 'wsp-elementor-product' ); ?></a>
					<?php if ( ! empty( $cfg['last_admin_report_at'] ) ) : ?>
						<span style="font-size:12px;color:#64748b;"><?php echo esc_html( sprintf( __( 'Last Admin Report Sent: %s', 'wsp-elementor-product' ), (string) $cfg['last_admin_report_at'] ) ); ?></span>
					<?php endif; ?>
				</p>
			</form>

			<!-- Quick Test Email + Instant Admin Report Bar -->
			<div style="display:grid;grid-template-columns:1.2fr 0.8fr;gap:16px;margin-top:16px;">
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card" style="margin:0;">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_TEST ); ?>" />
					<?php wp_nonce_field( self::NONCE_TEST ); ?>
					<h3 style="margin-top:0;"><?php esc_html_e( 'Send Test Customer Email (Verify Language & Zero Persian Text)', 'wsp-elementor-product' ); ?></h3>
					<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
						<input type="email" name="test_email" required value="<?php echo esc_attr( (string) wp_get_current_user()->user_email ); ?>" placeholder="you@example.com" style="flex:1;min-width:190px;" />
						<select name="test_lang">
							<?php foreach ( $site_langs as $sl ) : ?>
								<option value="<?php echo esc_attr( $sl ); ?>"><?php echo esc_html( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_language_display( $sl ) : strtoupper( $sl ) ); ?></option>
							<?php endforeach; ?>
						</select>
						<select name="test_stage">
							<option value="1"><?php esc_html_e( 'Stage 1 Reminder', 'wsp-elementor-product' ); ?></option>
							<option value="2"><?php esc_html_e( 'Stage 2 + Coupon', 'wsp-elementor-product' ); ?></option>
						</select>
						<button type="submit" class="button button-secondary"><?php esc_html_e( 'Send Test Email', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card" style="margin:0;">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_REPORT ); ?>" />
					<?php wp_nonce_field( self::NONCE_REPORT ); ?>
					<h3 style="margin-top:0;"><?php esc_html_e( 'Administrator Summary Report', 'wsp-elementor-product' ); ?></h3>
					<p style="font-size:12px;color:#475569;margin:0 0 10px;"><?php esc_html_e( 'Email a full summary with recovery rates & language breakdown right now.', 'wsp-elementor-product' ); ?></p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Send Admin Report Now ✉', 'wsp-elementor-product' ); ?></button>
				</form>
			</div>

			<div class="wsp-hub-card" style="margin-top:16px;">
				<h3><?php esc_html_e( 'Captured Carts, Language Detection & Send Audit Queue', 'wsp-elementor-product' ); ?></h3>
				<table class="widefat striped">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Customer', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Detected Lang', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Cart Total', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Status & Sent Audit', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Coupon', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Updated', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Actions', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="7"><?php esc_html_e( 'No carts tracked yet. Carts are captured automatically as shoppers add items or enter checkout.', 'wsp-elementor-product' ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $rows as $r ) : ?>
							<?php
							$rid       = (int) $r['id'];
							$send_url  = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&do=send&id=' . $rid ), self::NONCE_ACTION );
							$del_url   = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_ACTION . '&do=delete&id=' . $rid ), self::NONCE_ACTION );
							$cart_lang = strtolower( substr( (string) ( $r['lang'] ?: 'en' ), 0, 2 ) );
							$sent_lang = strtolower( substr( (string) ( $r['sent_lang'] ?? '' ), 0, 2 ) );
							$l_badge   = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_language_display( $cart_lang ) : strtoupper( $cart_lang );
							?>
							<tr>
								<td>
									<strong><?php echo esc_html( $r['email'] ?: __( '(Anonymous Cart)', 'wsp-elementor-product' ) ); ?></strong><br>
									<small><?php echo esc_html( (string) $r['customer_name'] ); ?></small>
								</td>
								<td>
									<span class="wsp-hub-badge is-gold"><?php echo esc_html( $l_badge ); ?></span>
								</td>
								<td><?php echo wp_kses_post( function_exists( 'wc_price' ) ? wc_price( (float) $r['cart_total'] ) : number_format( (float) $r['cart_total'], 2 ) ); ?></td>
								<td>
									<span class="wsp-hub-badge status-<?php echo esc_attr( (string) $r['status'] ); ?>"><?php echo esc_html( ucfirst( (string) $r['status'] ) ); ?></span>
									<small style="display:block;margin-top:3px;">
										<?php echo (int) $r['emails_sent']; ?>/2 <?php esc_html_e( 'sent', 'wsp-elementor-product' ); ?>
										<?php if ( '' !== $sent_lang ) : ?>
											&bull; <strong><?php echo esc_html( sprintf( __( 'Sent in: %s', 'wsp-elementor-product' ), strtoupper( $sent_lang ) ) ); ?></strong>
										<?php endif; ?>
									</small>
									<?php if ( ! empty( $r['last_error'] ) ) : ?>
										<small style="color:#dc2626;display:block;"><?php echo esc_html( (string) $r['last_error'] ); ?></small>
									<?php endif; ?>
								</td>
								<td><code><?php echo esc_html( (string) ( $r['coupon_code'] ?: '—' ) ); ?></code></td>
								<td><?php echo esc_html( (string) $r['updated_at'] ); ?></td>
								<td>
									<?php if ( is_email( (string) $r['email'] ) && 'recovered' !== $r['status'] ) : ?>
										<a href="<?php echo esc_url( $send_url ); ?>" class="button button-small"><?php esc_html_e( 'Send Reminder', 'wsp-elementor-product' ); ?></a>
									<?php endif; ?>
									<a href="<?php echo esc_url( $del_url ); ?>" class="button button-small"><?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?></a>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
					</tbody>
				</table>
			</div>
		</div>

		<!-- Email Live Preview Modal -->
		<style>#wsp-ac-preview-modal[hidden]{display:none!important;}</style>
		<div id="wsp-ac-preview-modal" hidden style="position:fixed;inset:0;z-index:99999;background:rgba(15,23,42,0.62);display:flex;align-items:center;justify-content:center;padding:24px;">
			<div style="background:#f8fafc;border-radius:16px;max-width:680px;width:100%;max-height:88vh;display:flex;flex-direction:column;overflow:hidden;box-shadow:0 24px 60px rgba(0,0,0,0.3);">
				<div style="display:flex;justify-content:space-between;align-items:center;padding:14px 18px;background:#fff;border-bottom:1px solid #e2e8f0;">
					<div>
						<strong id="wsp-ac-pv-sub" style="font-size:14px;display:block;"></strong>
						<small id="wsp-ac-pv-lang" style="color:#64748b;"></small>
					</div>
					<button type="button" class="button" id="wsp-ac-pv-close">&times; <?php esc_html_e( 'Close', 'wsp-elementor-product' ); ?></button>
				</div>
				<div id="wsp-ac-pv-body" style="padding:20px;overflow-y:auto;"></div>
			</div>
		</div>
		<script>
		(function(){
			var SAMPLES = <?php echo wp_json_encode( $preview_samples ); ?>;
			document.querySelectorAll('[data-ac-lang-tab]').forEach(function(btn){
				btn.addEventListener('click', function(){
					var l = btn.getAttribute('data-ac-lang-tab');
					document.querySelectorAll('[data-ac-lang-tab]').forEach(function(b){
						b.classList.toggle('button-primary', b === btn);
					});
					document.querySelectorAll('[data-ac-lang-pane]').forEach(function(p){
						p.hidden = p.getAttribute('data-ac-lang-pane') !== l;
					});
				});
			});
			var modal = document.getElementById('wsp-ac-preview-modal');
			document.querySelectorAll('[data-ac-preview]').forEach(function(btn){
				btn.addEventListener('click', function(){
					var parts = (btn.getAttribute('data-ac-preview') || 'en:1').split(':');
					var l = parts[0], st = parts[1] === '2' ? 2 : 1;
					var s = SAMPLES[l];
					if (!s || !modal) return;
					document.getElementById('wsp-ac-pv-sub').textContent = (st === 2 ? s.s2_sub : s.s1_sub);
					document.getElementById('wsp-ac-pv-lang').textContent = 'Rendered Customer Language: ' + l.toUpperCase() + ' (Stage ' + st + ')';
					document.getElementById('wsp-ac-pv-body').innerHTML = (st === 2 ? s.s2_html : s.s1_html);
					modal.hidden = false;
				});
			});
			var closeBtn = document.getElementById('wsp-ac-pv-close');
			if (closeBtn && modal) {
				closeBtn.addEventListener('click', function(){ modal.hidden = true; });
				modal.addEventListener('click', function(ev){ if (ev.target === modal) modal.hidden = true; });
			}
		})();
		</script>
		<?php
	}
}
