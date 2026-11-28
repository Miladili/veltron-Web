<?php
/**
 * Veltron Commerce — Intelligent Auth & Login/Register Studio
 *
 * Theme-agnostic, Elementor-editable login, registration, SMS OTP, Email OTP,
 * toggleable Email Verification, Password Reset, and Google OAuth 2.0 suite.
 * Auto-detects the active theme & companion gateways out of the box while remaining
 * 100% configurable with independent toggles for every authentication channel.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Auth_Studio {

	public const OPTION_KEY       = 'wsp_auth_studio_config';
	public const MENU_SLUG        = 'wsp-auth-studio';
	public const NONCE_SAVE       = 'wsp_auth_save';
	public const NONCE_CREATE_PG  = 'wsp_auth_create_page';
	public const NONCE_AJAX       = 'wsp_auth_ajax_nonce';
	public const BUILT_META_KEY   = '_wsp_auth_page';

	public const META_PHONE       = '_wsp_phone';
	public const META_VERIFIED    = '_wsp_email_verified';
	public const META_VERIFY_HASH = '_wsp_email_verify_hash';
	public const META_VERIFY_EXP  = '_wsp_email_verify_exp';
	public const META_GOOGLE_SUB  = '_wsp_google_sub';

	private static ?array $cfg_cache         = null;
	private static bool $assets_queued        = false;
	private static bool $modal_needed         = false;
	private static bool $wc_replaced          = false;
	private static ?string $minified_css_cache = null;
	private static bool $inline_css_printed   = false;
	private static ?bool $preload_needed      = null;

	/**
	 * Bootstrap Auth Studio hooks cleanly.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_redirect_submenu' ), 95 );
		add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
		add_action( 'admin_post_' . self::NONCE_CREATE_PG, array( __CLASS__, 'handle_create_page' ) );

		// Admin live test endpoints.
		add_action( 'wp_ajax_wsp_auth_test_sms', array( __CLASS__, 'ajax_admin_test_sms' ) );
		add_action( 'wp_ajax_wsp_auth_test_email', array( __CLASS__, 'ajax_admin_test_email' ) );

		// Shortcodes (always registered so pages don't print raw tags even if temporarily disabled).
		add_shortcode( 'veltron_auth', array( __CLASS__, 'shortcode_auth' ) );
		add_shortcode( 'veltron_login_register', array( __CLASS__, 'shortcode_auth' ) );
		add_shortcode( 'wsp_auth', array( __CLASS__, 'shortcode_auth' ) );
		add_shortcode( 'veltron_auth_trigger', array( __CLASS__, 'shortcode_trigger' ) );

		if ( ! self::is_enabled() ) {
			return;
		}

		// Public frontend AJAX authentication endpoints.
		foreach (
			array(
				'wsp_auth_password_login',
				'wsp_auth_password_register',
				'wsp_auth_send_otp',
				'wsp_auth_verify_otp',
				'wsp_auth_forgot_password',
				'wsp_auth_resend_verification',
			) as $act
		) {
			$method = 'ajax_' . substr( $act, strlen( 'wsp_auth_' ) );
			add_action( 'wp_ajax_nopriv_' . $act, array( __CLASS__, $method ) );
			add_action( 'wp_ajax_' . $act, array( __CLASS__, $method ) );
		}

		// Enforce verified email on classic password logins when required.
		add_filter( 'authenticate', array( __CLASS__, 'filter_authenticate_verified' ), 40, 3 );

		// Handle Google OAuth callback, email verification links, and optional wp-login.php redirect.
		add_action( 'template_redirect', array( __CLASS__, 'handle_public_callbacks' ), 2 );
		add_action( 'login_init', array( __CLASS__, 'maybe_redirect_wp_login' ), 1 );

		// Automatically override WooCommerce guest login template (`myaccount/form-login.php`) in any theme.
		add_filter( 'woocommerce_locate_template', array( __CLASS__, 'filter_wc_login_template' ), 999999, 3 );
		add_filter( 'wc_get_template', array( __CLASS__, 'filter_wc_get_login_template' ), 999999, 5 );

		// Redirect destinations after login/register/logout.
		add_filter( 'woocommerce_login_redirect', array( __CLASS__, 'filter_wc_login_redirect' ), 50, 2 );
		add_filter( 'woocommerce_registration_redirect', array( __CLASS__, 'filter_wc_register_redirect' ), 50 );
		add_filter( 'logout_redirect', array( __CLASS__, 'filter_logout_redirect' ), 50, 3 );

		// Assets, Zero-FOUC <head> CSS injection & modal integration across any theme.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_frontend_assets' ), 15 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_early_assets' ), 25 );
		add_action( 'wp_head', array( __CLASS__, 'maybe_print_head_css' ), 98 );
		add_action( 'elementor/frontend/after_register_scripts', array( __CLASS__, 'register_frontend_assets' ), 15 );
		add_action( 'elementor/frontend/after_register_styles', array( __CLASS__, 'register_frontend_assets' ), 15 );
		add_action( 'wp_footer', array( __CLASS__, 'render_footer_modal_and_toasts' ), 90 );

		// Theme-aware non-destructive header integration (WoodMart drawer bridge only when requested).
		if ( ! is_admin() ) {
			add_action( 'wp', array( __CLASS__, 'setup_theme_header_integration' ), 12 );
		}
	}

	/**
	 * Whether Auth Studio master feature & module switch are both ON.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'auth_studio' ) ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Whether Auth Studio should replace WooCommerce's guest My Account login/register template (`myaccount/form-login.php`).
	 */
	public static function should_takeover_wc_login(): bool {
		if ( ! self::is_enabled() ) {
			return false;
		}
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['replace_wc_myaccount_login'] ?? 'yes' );
	}

	/**
	 * Smart country dialing code detection based on site locale & store base country/currency.
	 */
	public static function get_smart_default_country_code(): string {
		$country = '';
		if ( function_exists( 'WC' ) && WC()->countries ) {
			$country = strtoupper( (string) WC()->countries->get_base_country() );
		}
		$map = array(
			'US' => '+1',
			'CA' => '+1',
			'GB' => '+44',
			'IE' => '+353',
			'DE' => '+49',
			'AT' => '+43',
			'CH' => '+41',
			'FR' => '+33',
			'BE' => '+32',
			'NL' => '+31',
			'ES' => '+34',
			'IT' => '+39',
			'PT' => '+351',
			'PL' => '+48',
			'SE' => '+46',
			'NO' => '+47',
			'DK' => '+45',
			'AU' => '+61',
			'TR' => '+90',
			'IR' => '+98',
			'AE' => '+971',
			'SA' => '+966',
			'QA' => '+974',
			'KW' => '+965',
			'OM' => '+968',
			'BH' => '+973',
			'EG' => '+20',
			'JO' => '+962',
			'IQ' => '+964',
			'PK' => '+92',
			'IN' => '+91',
		);
		if ( '' !== $country && isset( $map[ $country ] ) ) {
			return $map[ $country ];
		}
		$loc = strtolower( (string) get_locale() );
		if ( 0 === strpos( $loc, 'fa' ) ) {
			return '+98';
		}
		if ( 0 === strpos( $loc, 'de' ) ) {
			return '+49';
		}
		if ( 0 === strpos( $loc, 'fr' ) ) {
			return '+33';
		}
		if ( 0 === strpos( $loc, 'en_gb' ) ) {
			return '+44';
		}
		if ( 0 === strpos( $loc, 'tr' ) ) {
			return '+90';
		}
		if ( 0 === strpos( $loc, 'es' ) ) {
			return '+34';
		}
		if ( 0 === strpos( $loc, 'it' ) ) {
			return '+39';
		}
		if ( 0 === strpos( $loc, 'nl' ) ) {
			return '+31';
		}
		if ( 0 === strpos( $loc, 'pl' ) ) {
			return '+48';
		}
		if ( 0 === strpos( $loc, 'pt' ) ) {
			return '+351';
		}
		if ( 0 === strpos( $loc, 'ar_sa' ) ) {
			return '+966';
		}
		if ( 0 === strpos( $loc, 'ar' ) ) {
			return '+971';
		}
		return '+1';
	}

	/**
	 * Default configuration — intentionally smart out of the box and independent of any specific theme.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'enabled'                     => 'yes',
			'replace_wc_myaccount_login'  => 'yes',
			'theme_header_integration'    => 'smart_modal', // 'smart_modal' | 'redirect_page' | 'keep_theme_drawer'
			'suppress_theme_login_layout' => 'yes',
			'redirect_wp_login'           => 'no',
			'dedicated_page_id'           => 0,

			// Redirect rules.
			'redirect_after_login'        => 'same_or_account', // 'same_or_account' | 'myaccount' | 'shop' | 'home' | 'custom'
			'redirect_after_login_url'    => '',
			'redirect_after_register'     => 'myaccount',
			'redirect_after_register_url' => '',
			'redirect_after_logout'       => 'home',
			'redirect_after_logout_url'   => '',

			// Individual toggles for every auth capability.
			'enable_password_login'       => 'yes',
			'enable_password_register'    => 'yes',
			'enable_password_reset'       => 'yes',
			'enable_sms_auth'             => 'yes',
			'sms_auto_hide_unconfigured'  => 'yes',
			'enable_email_otp'            => 'yes',
			'require_email_verification'  => 'no',
			'enable_google_auth'          => 'yes',

			// UX & OTP behavior.
			'default_tab'                 => 'auto', // 'auto' | 'login' | 'register' | 'sms_otp' | 'email_otp'
			'otp_length'                  => 6,
			'otp_ttl_minutes'             => 10,
			'otp_resend_cooldown'         => 60,
			'sms_allow_registration'      => 'yes',
			'sms_ask_name_on_register'    => 'optional', // 'off' | 'optional' | 'required'
			'default_country_code'        => self::get_smart_default_country_code(),
			'show_country_selector'       => 'yes',
			'register_ask_name'           => 'yes',
			'register_ask_phone'          => 'optional', // 'no' | 'optional' | 'required'
			'show_terms_checkbox'         => 'yes',
			'enable_honeypot'             => 'yes',

			// SMS provider configuration (inherits Loyalty_Notifications by default, or uses custom gateway/pattern).
			'sms_mode'                    => 'inherit_notifications', // 'inherit_notifications' | 'custom'
			'sms_use_pattern'             => 'no',
			'sms_pattern_code'            => '',
			'sms_pattern_var'             => 'code',
			'sms_driver'                  => 'auto_plugin', // 'auto_plugin' | 'kavenegar' | 'ippanel' | 'melipayamak' | 'twilio' | 'webhook'
			'sms_api_key'                 => '',
			'sms_sender'                  => '',
			'sms_username'                => '',
			'sms_password'                => '',
			'sms_twilio_sid'              => '',
			'sms_twilio_token'            => '',
			'sms_webhook_url'             => '',

			// Google OAuth 2.0.
			'google_client_id'            => '',
			'google_client_secret'        => '',
			'google_button_theme'         => 'outline_light', // 'outline_light' | 'filled_dark' | 'gold_accent'

			// Visual Design & Colors.
			'preset'                      => 'atelier_split', // 'atelier_split' | 'noir_card' | 'glass_minimal' | 'editorial_tabs'
			'accent_color'                => '#b8860b',
			'ink_color'                   => '#1c1917',
			'surface_bg'                  => '#ffffff',
			'card_radius'                 => 20,
			'show_showcase_panel'         => 'yes',
			'showcase_bg_image'           => '',
			'enforce_global'              => 'no',

			// Multilingual copy overrides (blank = rich built-in translations for fa/en/de/fr).
			'copy'                        => array(),
		);
	}

	/**
	 * Load merged configuration cleanly.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config(): array {
		if ( null !== self::$cfg_cache ) {
			return self::$cfg_cache;
		}
		$defs  = self::get_defaults();
		$saved = get_option( self::OPTION_KEY, array() );
		if ( is_array( $saved ) ) {
			$defs = array_replace_recursive( $defs, $saved );
		}
		self::$cfg_cache = $defs;
		return self::$cfg_cache;
	}

	/**
	 * Save configuration and keep Admin Hub module toggle synchronized.
	 *
	 * @param array<string, mixed> $cfg Config payload.
	 */
	public static function save_config( array $cfg ): void {
		update_option( self::OPTION_KEY, $cfg, false );
		self::$cfg_cache = null;
	}

	/**
	 * Resolve current UI 2-letter language code.
	 */
	public static function current_lang(): string {
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			return Polylang_Compat::current_lang();
		}
		$loc = strtolower( (string) get_locale() );
		if ( 0 === strpos( $loc, 'fa' ) ) {
			return 'fa';
		}
		if ( 0 === strpos( $loc, 'de' ) ) {
			return 'de';
		}
		if ( 0 === strpos( $loc, 'fr' ) ) {
			return 'fr';
		}
		return 'en';
	}

	/**
	 * Rich 4-language built-in copy dictionary (`fa`, `en`, `de`, `fr`) with admin overrides.
	 *
	 * @return array<string, string>
	 */
	public static function get_i18n( string $lang = '' ): array {
		$lang = '' !== $lang ? strtolower( substr( $lang, 0, 2 ) ) : self::current_lang();
		$all  = array(
			'en' => array(
				'badge'            => 'Member Access',
				'showcase_title'   => 'Welcome Back to Your Storefront Account',
				'showcase_sub'     => 'Sign in in seconds with SMS code, one-time email pass, Google, or your password.',
				'perk_1'           => 'Instant order tracking & fast checkout',
				'perk_2'           => 'Automatic loyalty points & VIP rewards',
				'perk_3'           => 'Saved addresses, wishlist & price drop alerts',
				'heading'          => 'Sign In or Create Account',
				'subheading'       => 'Choose your preferred authentication method below.',
				'tab_login'        => 'Password',
				'tab_register'     => 'Register',
				'tab_sms'          => 'SMS Code',
				'tab_email_otp'    => 'Email Code',
				'email_or_user'    => 'Email or Username',
				'password'         => 'Password',
				'remember_me'      => 'Keep me signed in',
				'forgot_pw'        => 'Forgot password?',
				'login_btn'        => 'Sign In',
				'full_name'        => 'Full Name',
				'email'            => 'Email Address',
				'phone'            => 'Mobile Number',
				'phone_opt'        => 'Mobile Number (optional)',
				'terms_label'      => 'I agree to the Terms & Privacy Policy.',
				'register_btn'     => 'Create Account',
				'sms_intro'        => 'Enter your mobile number to receive a one-time verification code.',
				'send_code'        => 'Send Verification Code',
				'otp_sent_to'      => 'Enter the %d-digit code sent to',
				'change_target'    => 'Change',
				'resend_code'      => 'Resend Code',
				'verify_btn'       => 'Verify & Continue',
				'email_otp_intro'  => 'Receive a 1-click sign-in code in your inbox — no password needed.',
				'forgot_intro'     => 'Enter your email or username and we will send a password reset link.',
				'reset_btn'        => 'Send Reset Link',
				'back_to_login'    => 'Back to Sign In',
				'verify_heading'   => 'Verify Your Email Address',
				'verify_desc'      => 'Enter the code emailed to you or click the confirmation link in your inbox.',
				'resend_verify'    => 'Resend Verification Email',
				'or_continue'      => 'Or continue with',
				'google_btn'       => 'Continue with Google',
				'trigger_login'    => 'Sign In / Register',
				'trigger_account'  => 'My Account',
				'trust_foot'       => '256-Bit Encrypted · Instant Account Access',
			),
			'fa' => array(
				'badge'            => 'حساب مشتریان ویژه',
				'showcase_title'   => 'خوش آمدید — ورود و عضویت سریع',
				'showcase_sub'     => 'در چند ثانیه با کد پیامکی، کد یکبار مصرف ایمیل، حساب گوگل یا رمز عبور وارد شوید.',
				'perk_1'           => 'پیگیری لحظه‌ای سفارش‌ها و خرید سریع‌تر',
				'perk_2'           => 'دریافت خودکار امتیاز باشگاه مشتریان و کد تخفیف',
				'perk_3'           => 'مدیریت آدرس‌ها، علاقه‌مندی‌ها و هشدار کاهش قیمت',
				'heading'          => 'ورود یا ساخت حساب کاربری',
				'subheading'       => 'روش دلخواه خود را برای ورود یا ثبت‌نام انتخاب کنید.',
				'tab_login'        => 'ورود با رمز',
				'tab_register'     => 'ثبت‌نام',
				'tab_sms'          => 'کد پیامکی',
				'tab_email_otp'    => 'کد ایمیل',
				'email_or_user'    => 'ایمیل یا نام کاربری',
				'password'         => 'رمز عبور',
				'remember_me'      => 'مرا به خاطر بسپار',
				'forgot_pw'        => 'فراموشی رمز عبور؟',
				'login_btn'        => 'ورود به حساب',
				'full_name'        => 'نام و نام خانوادگی',
				'email'            => 'نشانی ایمیل',
				'phone'            => 'شماره موبایل',
				'phone_opt'        => 'شماره موبایل (اختیاری)',
				'terms_label'      => 'قوانین و حریم خصوصی فروشگاه را می‌پذیرم.',
				'register_btn'     => 'ایجاد حساب کاربری',
				'sms_intro'        => 'شماره موبایل خود را وارد کنید تا کد تأیید پیامکی برایتان ارسال شود.',
				'send_code'        => 'ارسال کد تأیید',
				'otp_sent_to'      => 'کد %d رقمی ارسال‌شده را وارد کنید:',
				'change_target'    => 'تغییر شماره/ایمیل',
				'resend_code'      => 'ارسال مجدد کد',
				'verify_btn'       => 'تأیید و ورود',
				'email_otp_intro'  => 'بدون نیاز به رمز عبور، یک کد ورود سریع به ایمیل خود دریافت کنید.',
				'forgot_intro'     => 'ایمیل یا نام کاربری خود را وارد کنید تا لینک بازیابی رمز برایتان ارسال شود.',
				'reset_btn'        => 'ارسال لینک بازیابی',
				'back_to_login'    => 'بازگشت به فرم ورود',
				'verify_heading'   => 'تأیید نشانی ایمیل',
				'verify_desc'      => 'کد ارسال‌شده به ایمیلتان را وارد کنید یا روی دکمه تأیید داخل ایمیل کلیک نمایید.',
				'resend_verify'    => 'ارسال مجدد ایمیل تأیید',
				'or_continue'      => 'یا ادامه دهید با',
				'google_btn'       => 'ادامه با حساب گوگل',
				'trigger_login'    => 'ورود / ثبت‌نام',
				'trigger_account'  => 'حساب کاربری',
				'trust_foot'       => 'اتصال امن و رمزنگاری‌شده SSL · دسترسی فوری',
			),
			'de' => array(
				'badge'            => 'Kundenkonto',
				'showcase_title'   => 'Willkommen in Ihrem Kundenkonto',
				'showcase_sub'     => 'Schnell anmelden per SMS-Code, E-Mail-Einmalcode, Google oder Passwort.',
				'perk_1'           => 'Sendungsverfolgung & Express-Checkout',
				'perk_2'           => 'Treuepunkte & exklusive VIP-Gutscheine',
				'perk_3'           => 'Gespeicherte Adressen & Preisalarme',
				'heading'          => 'Anmelden oder Konto erstellen',
				'subheading'       => 'Wählen Sie unten Ihre bevorzugte Anmeldeart.',
				'tab_login'        => 'Passwort',
				'tab_register'     => 'Registrieren',
				'tab_sms'          => 'SMS-Code',
				'tab_email_otp'    => 'E-Mail-Code',
				'email_or_user'    => 'E-Mail oder Benutzername',
				'password'         => 'Passwort',
				'remember_me'      => 'Angemeldet bleiben',
				'forgot_pw'        => 'Passwort vergessen?',
				'login_btn'        => 'Anmelden',
				'full_name'        => 'Vollständiger Name',
				'email'            => 'E-Mail-Adresse',
				'phone'            => 'Mobilnummer',
				'phone_opt'        => 'Mobilnummer (optional)',
				'terms_label'      => 'Ich akzeptiere die AGB & Datenschutzerklärung.',
				'register_btn'     => 'Konto erstellen',
				'sms_intro'        => 'Geben Sie Ihre Mobilnummer ein, um einen Einmalcode per SMS zu erhalten.',
				'send_code'        => 'Bestätigungscode senden',
				'otp_sent_to'      => 'Geben Sie den %d-stelligen Code ein an',
				'change_target'    => 'Ändern',
				'resend_code'      => 'Code erneut senden',
				'verify_btn'       => 'Bestätigen & Fortfahren',
				'email_otp_intro'  => 'Erhalten Sie einen schnellen Einmalcode per E-Mail — ganz ohne Passwort.',
				'forgot_intro'     => 'Geben Sie Ihre E-Mail-Adresse ein, um einen Reset-Link zu erhalten.',
				'reset_btn'        => 'Link zum Zurücksetzen senden',
				'back_to_login'    => 'Zurück zur Anmeldung',
				'verify_heading'   => 'E-Mail-Adresse bestätigen',
				'verify_desc'      => 'Geben Sie den Code aus Ihrer E-Mail ein oder klicken Sie auf den Bestätigungslink.',
				'resend_verify'    => 'Bestätigungs-E-Mail erneut senden',
				'or_continue'      => 'Oder fortfahren mit',
				'google_btn'       => 'Mit Google fortfahren',
				'trigger_login'    => 'Anmelden / Registrieren',
				'trigger_account'  => 'Mein Konto',
				'trust_foot'       => 'SSL-verschlüsselt · Sofortiger Kontozugriff',
			),
			'fr' => array(
				'badge'            => 'Espace Client',
				'showcase_title'   => 'Bienvenue dans Votre Espace',
				'showcase_sub'     => 'Connectez-vous en quelques secondes par SMS, code e-mail, Google ou mot de passe.',
				'perk_1'           => 'Suivi instantané des commandes',
				'perk_2'           => 'Points de fidélité & récompenses VIP',
				'perk_3'           => 'Adresses enregistrées & alertes de prix',
				'heading'          => 'Connexion ou Inscription',
				'subheading'       => 'Choisissez votre méthode de connexion préférée.',
				'tab_login'        => 'Mot de passe',
				'tab_register'     => 'Créer un compte',
				'tab_sms'          => 'Code SMS',
				'tab_email_otp'    => 'Code E-mail',
				'email_or_user'    => 'E-mail ou identifiant',
				'password'         => 'Mot de passe',
				'remember_me'      => 'Rester connecté',
				'forgot_pw'        => 'Mot de passe oublié ?',
				'login_btn'        => 'Se connecter',
				'full_name'        => 'Nom complet',
				'email'            => 'Adresse e-mail',
				'phone'            => 'Numéro de mobile',
				'phone_opt'        => 'Numéro de mobile (facultatif)',
				'terms_label'      => 'J’accepte les Conditions & la Politique de confidentialité.',
				'register_btn'     => 'Créer mon compte',
				'sms_intro'        => 'Saisissez votre numéro pour recevoir un code de vérification par SMS.',
				'send_code'        => 'Envoyer le code',
				'otp_sent_to'      => 'Saisissez le code à %d chiffres envoyé à',
				'change_target'    => 'Modifier',
				'resend_code'      => 'Renvoyer le code',
				'verify_btn'       => 'Vérifier et continuer',
				'email_otp_intro'  => 'Recevez un code de connexion rapide par e-mail, sans mot de passe.',
				'forgot_intro'     => 'Saisissez votre e-mail pour recevoir un lien de réinitialisation.',
				'reset_btn'        => 'Envoyer le lien',
				'back_to_login'    => 'Retour à la connexion',
				'verify_heading'   => 'Vérifiez votre adresse e-mail',
				'verify_desc'      => 'Saisissez le code reçu par e-mail ou cliquez sur le lien de confirmation.',
				'resend_verify'    => 'Renvoyer l’e-mail de confirmation',
				'or_continue'      => 'Ou continuer avec',
				'google_btn'       => 'Continuer avec Google',
				'trigger_login'    => 'Connexion / Inscription',
				'trigger_account'  => 'Mon compte',
				'trust_foot'       => 'Chiffrement SSL · Accès immédiat',
			),
		);

		$dict = $all[ $lang ] ?? $all['en'];
		$cfg  = self::get_config();
		if ( ! empty( $cfg['copy'][ $lang ] ) && is_array( $cfg['copy'][ $lang ] ) ) {
			foreach ( $cfg['copy'][ $lang ] as $k => $v ) {
				if ( is_string( $v ) && '' !== trim( $v ) ) {
					$dict[ $k ] = trim( $v );
				}
			}
		}
		return $dict;
	}

	/**
	 * Detect whether an SMS gateway is ready for Auth OTP.
	 *
	 * @return array{ready: bool, label: string, source: string}
	 */
	public static function detect_sms_gateway_status(): array {
		$cfg = self::get_config();
		if ( 'custom' === ( $cfg['sms_mode'] ?? 'inherit_notifications' ) ) {
			$drv = sanitize_key( (string) ( $cfg['sms_driver'] ?? 'auto_plugin' ) );
			if ( 'auto_plugin' === $drv ) {
				$has_plg = function_exists( 'wp_sms_send' ) || function_exists( 'PWooSMS' ) || class_exists( '\WoocommerceIR_SMS_Helper' ) || function_exists( 'digits_send_sms' ) || has_action( 'wsp_loyalty_send_sms' );
				return array(
					'ready'  => $has_plg,
					'label'  => $has_plg ? __( 'Custom Auth Mode: WP SMS Plugin Active', 'wsp-elementor-product' ) : __( 'Custom Auth Mode: No WP SMS Plugin Detected', 'wsp-elementor-product' ),
					'source' => 'custom',
				);
			}
			$ok = false;
			if ( 'kavenegar' === $drv || 'ippanel' === $drv ) {
				$ok = '' !== trim( (string) ( $cfg['sms_api_key'] ?? '' ) );
			} elseif ( 'melipayamak' === $drv ) {
				$ok = '' !== trim( (string) ( $cfg['sms_username'] ?? '' ) ) && '' !== trim( (string) ( $cfg['sms_password'] ?? '' ) );
			} elseif ( 'twilio' === $drv ) {
				$ok = '' !== trim( (string) ( $cfg['sms_twilio_sid'] ?? '' ) ) && '' !== trim( (string) ( $cfg['sms_twilio_token'] ?? '' ) );
			} elseif ( 'webhook' === $drv ) {
				$ok = '' !== trim( (string) ( $cfg['sms_webhook_url'] ?? '' ) );
			}
			return array(
				'ready'  => $ok,
				'label'  => $ok ? sprintf( __( 'Custom Auth Gateway: %s Ready', 'wsp-elementor-product' ), strtoupper( $drv ) ) : sprintf( __( 'Custom Auth Gateway (%s): Missing Credentials', 'wsp-elementor-product' ), strtoupper( $drv ) ),
				'source' => 'custom',
			);
		}

		// Inherit from Loyalty_Notifications.
		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			$ln  = Loyalty_Notifications::get_config();
			$drv = sanitize_key( (string) ( $ln['sms_driver'] ?? 'auto_plugin' ) );
			if ( 'auto_plugin' === $drv ) {
				$has_plg = function_exists( 'wp_sms_send' ) || function_exists( 'PWooSMS' ) || class_exists( '\WoocommerceIR_SMS_Helper' ) || function_exists( 'digits_send_sms' ) || has_action( 'wsp_loyalty_send_sms' );
				return array(
					'ready'  => $has_plg,
					'label'  => $has_plg ? __( 'Synced with Notifications: WP SMS Plugin Ready', 'wsp-elementor-product' ) : __( 'Synced with Notifications: Waiting for SMS Gateway / Plugin', 'wsp-elementor-product' ),
					'source' => 'inherit',
				);
			}
			$ready = false;
			if ( 'twilio' === $drv ) {
				$ready = '' !== trim( (string) ( $ln['twilio_sid'] ?? '' ) ) && '' !== trim( (string) ( $ln['twilio_token'] ?? '' ) );
			} elseif ( 'kavenegar' === $drv ) {
				$ready = '' !== trim( (string) ( $ln['kavenegar_key'] ?? '' ) );
			} elseif ( 'ippanel' === $drv ) {
				$ready = '' !== trim( (string) ( $ln['ippanel_key'] ?? '' ) );
			} elseif ( 'melipayamak' === $drv ) {
				$ready = '' !== trim( (string) ( $ln['melli_user'] ?? '' ) ) && '' !== trim( (string) ( $ln['melli_pass'] ?? '' ) );
			} elseif ( 'webhook' === $drv ) {
				$ready = '' !== trim( (string) ( $ln['webhook_url'] ?? '' ) );
			}
			return array(
				'ready'  => $ready,
				'label'  => $ready ? sprintf( __( 'Synced with Notifications: %s Ready', 'wsp-elementor-product' ), strtoupper( $drv ) ) : sprintf( __( 'Synced with Notifications (%s): Incomplete Credentials', 'wsp-elementor-product' ), strtoupper( $drv ) ),
				'source' => 'inherit',
			);
		}

		return array(
			'ready'  => false,
			'label'  => __( 'No SMS Gateway Configured', 'wsp-elementor-product' ),
			'source' => 'none',
		);
	}

	/**
	 * Whether SMS OTP tab should be rendered on the frontend.
	 */
	public static function is_sms_visible(): bool {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_sms_auth'] ?? 'yes' ) ) {
			return false;
		}
		if ( 'yes' !== ( $cfg['sms_auto_hide_unconfigured'] ?? 'yes' ) ) {
			return true;
		}
		$st = self::detect_sms_gateway_status();
		return ! empty( $st['ready'] );
	}

	/**
	 * Whether Google OAuth 2.0 Sign-In is configured & enabled.
	 */
	/**
	 * Strip whitespace, quotes, and invisible/RTL control characters from OAuth credentials.
	 */
	private static function sanitize_google_cred( string $raw ): string {
		$clean = preg_replace( '/[\s"\'\x{200B}-\x{200F}\x{202A}-\x{202E}\x{FEFF}]+/u', '', $raw );
		return is_string( $clean ) ? trim( $clean ) : trim( $raw );
	}

	/**
	 * Check whether a stored Google Client ID looks like a valid OAuth 2.0 Web Client ID (`...apps.googleusercontent.com`).
	 */
	public static function is_valid_google_client_id( string $client_id = '' ): bool {
		if ( '' === $client_id ) {
			$cfg       = self::get_config();
			$client_id = self::sanitize_google_cred( (string) ( $cfg['google_client_id'] ?? '' ) );
		} else {
			$client_id = self::sanitize_google_cred( $client_id );
		}
		return '' !== $client_id && (bool) preg_match( '/^[0-9A-Za-z._-]+\.apps\.googleusercontent\.com$/i', $client_id );
	}

	public static function is_google_visible(): bool {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_google_auth'] ?? 'yes' ) ) {
			return false;
		}
		return '' !== self::sanitize_google_cred( (string) ( $cfg['google_client_id'] ?? '' ) )
			&& '' !== self::sanitize_google_cred( (string) ( $cfg['google_client_secret'] ?? '' ) );
	}

	/**
	 * Get canonical language-neutral Google OAuth callback URI (`https://example.com/?wsp_auth_cb=google`).
	 * Avoids Polylang/WPML language prefixes (`/fa/`, `/de/`) so one Redirect URI works across all languages.
	 */
	public static function get_google_redirect_uri(): string {
		$raw_home = (string) get_option( 'home' );
		if ( '' === $raw_home ) {
			$raw_home = home_url( '/' );
		}
		$parts = wp_parse_url( $raw_home );
		$base  = ( is_array( $parts ) && ! empty( $parts['host'] ) )
			? ( ( is_ssl() ? 'https' : ( $parts['scheme'] ?? 'https' ) ) . '://' . $parts['host'] . ( ! empty( $parts['port'] ) ? ':' . (int) $parts['port'] : '' ) . trailingslashit( (string) ( $parts['path'] ?? '/' ) ) )
			: trailingslashit( set_url_scheme( $raw_home ) );
		return add_query_arg( 'wsp_auth_cb', 'google', $base );
	}

	/**
	 * Return uncached frontend launch endpoint (`/?wsp_auth_go=google`) so page caches (WP Rocket, LiteSpeed,
	 * Cloudflare) or browser Back navigation can never serve a stale or already-consumed OAuth `state` token.
	 */
	public static function get_google_launch_url( string $redirect_to = '' ): string {
		$args = array( 'wsp_auth_go' => 'google' );
		$dest = $redirect_to ?: self::get_primary_account_url();
		if ( '' !== $dest ) {
			$args['redirect'] = $dest;
		}
		return add_query_arg( $args, self::get_canonical_home_url() );
	}

	/**
	 * Language-neutral home root URL without Polylang/WPML path rewrite.
	 */
	private static function get_canonical_home_url(): string {
		$raw_home = (string) get_option( 'home' );
		if ( '' === $raw_home ) {
			return home_url( '/' );
		}
		return trailingslashit( set_url_scheme( $raw_home ) );
	}

	/**
	 * Build fresh authenticated Google authorization URL with CSRF state token (executed live on click).
	 */
	public static function get_google_auth_url( string $redirect_to = '' ): string {
		$cfg       = self::get_config();
		$client_id = self::sanitize_google_cred( (string) ( $cfg['google_client_id'] ?? '' ) );
		if ( '' === $client_id || ! self::is_valid_google_client_id( $client_id ) ) {
			return '#';
		}
		$state = wp_generate_password( 28, false, false );
		set_transient(
			'wsp_auth_gstate_' . $state,
			array(
				'redirect' => $redirect_to ?: self::get_primary_account_url(),
				'lang'     => self::current_lang(),
			),
			15 * MINUTE_IN_SECONDS
		);

		$params = array(
			'client_id'     => $client_id,
			'redirect_uri'  => self::get_google_redirect_uri(),
			'response_type' => 'code',
			'scope'         => 'openid email profile',
			'access_type'   => 'online',
			'prompt'        => 'select_account',
			'state'         => $state,
		);
		return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Get active login/account destination URL across Polylang/WPML.
	 */
	public static function get_primary_account_url(): string {
		$cfg    = self::get_config();
		$ded_id = absint( $cfg['dedicated_page_id'] ?? 0 );
		if ( $ded_id > 0 && 'publish' === get_post_status( $ded_id ) ) {
			if ( function_exists( 'pll_get_post' ) && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
				$tr = (int) pll_get_post( $ded_id, Polylang_Compat::current_lang() );
				if ( $tr > 0 && 'publish' === get_post_status( $tr ) ) {
					$ded_id = $tr;
				}
			}
			return (string) get_permalink( $ded_id );
		}
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$url = (string) wc_get_page_permalink( 'myaccount' );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Setup theme-agnostic header integration without breaking header icons.
	 */
	public static function setup_theme_header_integration(): void {
		if ( is_user_logged_in() ) {
			return;
		}
		$cfg   = self::get_config();
		$mode  = (string) ( $cfg['theme_header_integration'] ?? 'smart_modal' );
		if ( 'keep_theme_drawer' === $mode ) {
			return;
		}
		if ( 'smart_modal' === $mode ) {
			self::$modal_needed = true;
		}
		// Only adjust WoodMart drawer option when WoodMart is actively running and admin opted for redirect/modal override.
		if ( function_exists( 'woodmart_get_opt' ) || defined( 'WOODMART_THEME_DIR' ) ) {
			if ( 'redirect_page' === $mode ) {
				add_filter( 'woodmart_option', array( __CLASS__, 'filter_woodmart_header_login_opt' ), 999, 2 );
				add_filter( 'woodmart_get_opt', array( __CLASS__, 'filter_woodmart_header_login_opt' ), 999, 2 );
				add_filter( 'xts_get_opt', array( __CLASS__, 'filter_woodmart_header_login_opt' ), 999, 2 );
			}
		}
	}

	/**
	 * When merchant selects `redirect_page`, keep WoodMart's header icon visible while linking directly to the Auth page instead of its legacy side drawer.
	 *
	 * @param mixed  $val  Option value.
	 * @param string $slug Option key.
	 * @return mixed
	 */
	public static function filter_woodmart_header_login_opt( $val, string $slug = '' ) {
		if ( 'login_sidebar' === $slug || 'header_login_sidebar' === $slug ) {
			return false;
		}
		return $val;
	}

	/**
	 * Override WooCommerce's `myaccount/form-login.php` cleanly when Auth Studio guest replacement is enabled.
	 *
	 * @param string $template      Located template path.
	 * @param string $template_name Relative WooCommerce template name.
	 * @param string $template_path Template path prefix.
	 */
	public static function filter_wc_login_template( string $template, string $template_name, string $template_path = '' ): string {
		unset( $template_path );
		if ( is_admin() || 'myaccount/form-login.php' !== $template_name ) {
			return $template;
		}
		if ( ! self::should_takeover_wc_login() ) {
			return $template;
		}
		$veltron_login = WSP_PLUGIN_DIR . 'templates/myaccount/form-login.php';
		return file_exists( $veltron_login ) ? $veltron_login : $template;
	}

	/**
	 * Mirror `filter_wc_login_template` on `wc_get_template` for themes that resolve templates early.
	 *
	 * @param string               $template      Located template path.
	 * @param string               $template_name Relative WooCommerce template name.
	 * @param array<string, mixed> $args          Template arguments.
	 * @param string               $template_path Template path prefix.
	 * @param string               $default_path  Default path fallback.
	 */
	public static function filter_wc_get_login_template( string $template, string $template_name, $args = array(), string $template_path = '', string $default_path = '' ): string {
		unset( $args, $default_path );
		return self::filter_wc_login_template( $template, $template_name, $template_path );
	}

	/**
	 * Register frontend CSS & JS assets cleanly (with non-blocking defer strategy on WP 6.3+).
	 */
	public static function register_frontend_assets(): void {
		$css_path = WSP_PLUGIN_DIR . 'assets/css/wsp-auth-studio.css';
		$js_path  = WSP_PLUGIN_DIR . 'assets/js/wsp-auth-studio.js';
		$css_ver  = file_exists( $css_path ) ? WSP_VERSION . '.' . (string) filemtime( $css_path ) : WSP_VERSION;
		$js_ver   = file_exists( $js_path ) ? WSP_VERSION . '.' . (string) filemtime( $js_path ) : WSP_VERSION;

		if ( file_exists( $css_path ) && ! wp_style_is( 'wsp-auth-studio', 'registered' ) ) {
			wp_register_style( 'wsp-auth-studio', WSP_PLUGIN_URL . 'assets/css/wsp-auth-studio.css', array(), $css_ver );
		}
		if ( file_exists( $js_path ) && ! wp_script_is( 'wsp-auth-studio', 'registered' ) ) {
			$js_args = ( isset( $GLOBALS['wp_version'] ) && version_compare( (string) $GLOBALS['wp_version'], '6.3', '>=' ) )
				? array( 'strategy' => 'defer', 'in_footer' => true )
				: true;
			wp_register_script( 'wsp-auth-studio', WSP_PLUGIN_URL . 'assets/js/wsp-auth-studio.js', array(), $js_ver, $js_args );
		}
	}

	/**
	 * Determine whether the current page will display Auth Studio or its modal trigger so CSS prints in <head> with zero FOUC.
	 */
	public static function should_preload_auth_assets(): bool {
		if ( null !== self::$preload_needed ) {
			return self::$preload_needed;
		}
		if ( is_admin() || ! self::is_enabled() ) {
			self::$preload_needed = false;
			return false;
		}
		$is_editor = ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() );
		if ( $is_editor ) {
			self::$preload_needed = true;
			return true;
		}
		if ( ! is_user_logged_in() && ( self::$modal_needed || ( function_exists( 'is_account_page' ) && is_account_page() ) ) ) {
			self::$preload_needed = true;
			return true;
		}

		$cfg    = self::get_config();
		$ded_id = absint( $cfg['dedicated_page_id'] ?? 0 );
		if ( $ded_id > 0 ) {
			$ded_ids = array( $ded_id );
			if ( function_exists( 'pll_get_post_translations' ) ) {
				$trs = pll_get_post_translations( $ded_id );
				if ( is_array( $trs ) ) {
					$ded_ids = array_merge( $ded_ids, array_values( array_map( 'absint', $trs ) ) );
				}
			}
			$ded_ids = array_values( array_unique( array_filter( $ded_ids ) ) );
			if ( ! empty( $ded_ids ) && is_page( $ded_ids ) ) {
				self::$preload_needed = true;
				return true;
			}
		}

		if ( class_exists( __NAMESPACE__ . '\\Template_Manager' ) && Template_Manager::is_active() ) {
			if ( 'my_account' === Template_Manager::get_active_surface() && ! is_user_logged_in() ) {
				self::$preload_needed = true;
				return true;
			}
			$tpl_id = Template_Manager::get_active_template_id();
			if ( $tpl_id > 0 ) {
				$tpl_el = (string) get_post_meta( $tpl_id, '_elementor_data', true );
				if ( false !== strpos( $tpl_el, 'wsp_auth_studio' ) || false !== strpos( $tpl_el, 'likadeo_account_dashboard' ) ) {
					self::$preload_needed = true;
					return true;
				}
			}
		}

		$qid = get_queried_object_id();
		if ( $qid > 0 ) {
			$el_data = (string) get_post_meta( $qid, '_elementor_data', true );
			if ( '' !== $el_data && ( false !== strpos( $el_data, 'wsp_auth_studio' ) || false !== strpos( $el_data, 'likadeo_account_dashboard' ) ) ) {
				self::$preload_needed = true;
				return true;
			}
			$content = (string) get_post_field( 'post_content', $qid );
			if ( '' !== $content ) {
				foreach ( array( 'veltron_auth', 'veltron_login_register', 'wsp_auth', 'veltron_auth_trigger', 'veltron_dashboard', 'veltron_account', 'likadeo_dashboard', 'wsp_account_dashboard', 'woocommerce_my_account' ) as $sc ) {
					if ( false !== strpos( $content, '[' . $sc ) ) {
						self::$preload_needed = true;
						return true;
					}
				}
			}
		}

		self::$preload_needed = false;
		return false;
	}

	/**
	 * Minify & transient-cache `wsp-auth-studio.css` for instantaneous inline injection in <head> (Zero FOUC).
	 */
	public static function get_minified_css(): string {
		if ( null !== self::$minified_css_cache ) {
			return self::$minified_css_cache;
		}
		$css_path = WSP_PLUGIN_DIR . 'assets/css/wsp-auth-studio.css';
		if ( ! file_exists( $css_path ) ) {
			self::$minified_css_cache = '';
			return '';
		}
		$mtime     = (string) @filemtime( $css_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$cache_key = 'wsp_auth_css_' . md5( WSP_VERSION . '@' . $mtime );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			self::$minified_css_cache = $cached;
			return $cached;
		}
		$raw = file_get_contents( $css_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $raw ) || '' === $raw ) {
			self::$minified_css_cache = '';
			return '';
		}
		$min = (string) preg_replace( '!/\*.*?\*/!s', '', $raw );
		$min = (string) preg_replace( '/\s+/', ' ', $min );
		$min = (string) preg_replace( '/\s*([{};,])\s*/', '$1', $min );
		$min = str_ireplace( '</style', '', trim( $min ) );
		self::$minified_css_cache = $min;
		set_transient( $cache_key, $min, 12 * HOUR_IN_SECONDS );
		return $min;
	}

	/**
	 * Print Auth Studio inline stylesheet once (inside <head> or immediately before markup fallback).
	 */
	public static function print_inline_css_once(): void {
		if ( self::$inline_css_printed ) {
			return;
		}
		$css = self::get_minified_css();
		if ( '' === $css ) {
			return;
		}
		self::$inline_css_printed = true;
		echo "\n<style id=\"wsp-auth-studio-inline-css\">" . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Enqueue JS early on `wp_enqueue_scripts` when Auth Studio or Smart Modal is expected on the page.
	 */
	public static function maybe_enqueue_early_assets(): void {
		if ( self::should_preload_auth_assets() ) {
			self::enqueue_assets( true );
		}
	}

	/**
	 * Print minified Auth Studio CSS directly inside <head> (priority 98, after theme styles) so zero unstyled flash occurs.
	 */
	public static function maybe_print_head_css(): void {
		if ( self::should_preload_auth_assets() && ! ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) ) {
			self::print_inline_css_once();
		}
	}

	/**
	 * Enqueue Auth Studio CSS (unless already inlined in <head>) & JS + localize config once per request.
	 */
	public static function enqueue_assets( bool $from_head_preload = false ): void {
		self::register_frontend_assets();

		$is_editor = ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() );
		if ( $is_editor ) {
			wp_enqueue_style( 'wsp-auth-studio' );
		} elseif ( ! $from_head_preload && ! self::$inline_css_printed ) {
			// Fallback when a dynamic/widget area renders outside <head> detection: inject inline before markup to prevent unstyled flash.
			self::print_inline_css_once();
		}

		wp_enqueue_script( 'wsp-auth-studio' );

		if ( self::$assets_queued ) {
			return;
		}
		self::$assets_queued = true;

		$cfg      = self::get_config();
		$ajax_url = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_ajax_url() : admin_url( 'admin-ajax.php' );

		wp_localize_script(
			'wsp-auth-studio',
			'WSPAuthConfig',
			array(
				'ajaxUrl'         => $ajax_url,
				'nonce'           => wp_create_nonce( self::NONCE_AJAX ),
				'isLoggedIn'      => is_user_logged_in(),
				'headerMode'      => (string) ( $cfg['theme_header_integration'] ?? 'smart_modal' ),
				'cooldown'        => max( 20, min( 180, absint( $cfg['otp_resend_cooldown'] ?? 60 ) ) ),
				'defaultRedirect' => self::resolve_redirect_target( 'login' ),
				'i18n'            => array(
					'working'          => __( 'Please wait...', 'wsp-elementor-product' ),
					'success_redirect' => __( 'Success! Redirecting...', 'wsp-elementor-product' ),
					'verify_required'  => __( 'Please verify your email address before signing in.', 'wsp-elementor-product' ),
					'error_generic'    => __( 'Something went wrong. Please check your details.', 'wsp-elementor-product' ),
					'network_error'    => __( 'Network connection issue. Please try again.', 'wsp-elementor-product' ),
					'otp_sent'         => __( 'Verification code sent.', 'wsp-elementor-product' ),
					'invalid_code'     => __( 'The code is incorrect or expired.', 'wsp-elementor-product' ),
					'reset_sent'       => __( 'Password reset instructions sent to your email.', 'wsp-elementor-product' ),
				),
			)
		);
	}

	/**
	 * Enqueue early when smart modal is enabled for guests so header icon opens Auth Studio instantaneously.
	 */
	public static function render_footer_modal_and_toasts(): void {
		if ( ! is_user_logged_in() && self::$modal_needed && ! ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() ) ) {
			// Skip full-screen modal markup on the page that already displays the inline form unless explicitly triggered.
			self::enqueue_assets();
			$cfg = self::get_config();
			echo '<div id="wsp-auth-modal" class="wsp-auth-modal" hidden role="dialog" aria-modal="true" aria-label="' . esc_attr__( 'Sign In or Register', 'wsp-elementor-product' ) . '">';
			echo '<div class="wsp-auth-modal-dialog">';
			echo '<button type="button" class="wsp-auth-modal-close" data-wsp-auth-close aria-label="' . esc_attr__( 'Close', 'wsp-elementor-product' ) . '">&times;</button>';
			echo self::render_auth_box( array( 'context' => 'modal', 'preset' => (string) ( $cfg['preset'] ?? 'atelier_split' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '</div></div>';
		}

		// Friendly toast after 1-click email verification or Google callback error.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['wsp_verified'] ) || isset( $_GET['wsp_auth_msg'] ) ) {
			$is_ok = isset( $_GET['wsp_verified'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$txt   = $is_ok
				? __( 'Your email address has been verified and your account is now active!', 'wsp-elementor-product' )
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				: sanitize_text_field( wp_unslash( (string) $_GET['wsp_auth_msg'] ) );
			if ( '' !== $txt ) {
				echo '<div class="wsp-auth-alert ' . ( $is_ok ? 'is-success' : 'is-error' ) . '" style="position:fixed;bottom:24px;inset-inline-end:24px;z-index:100001;max-width:420px;box-shadow:0 16px 40px rgba(0,0,0,.18);"><span>' . esc_html( $txt ) . '</span><button type="button" onclick="this.parentNode.remove()" style="background:none;border:0;font-weight:700;cursor:pointer;font-size:16px;line-height:1;">&times;</button></div>';
			}
		}
	}

	/**
	 * Render WooCommerce login/register replacement once (called by `templates/myaccount/form-login.php` or `Account_Dashboard`).
	 */
	public static function render_wc_login_replacement(): void {
		if ( self::$wc_replaced ) {
			return;
		}
		self::$wc_replaced = true;
		echo self::render_auth_box( array( 'context' => 'myaccount' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Shortcode `[veltron_auth]` / `[veltron_login_register]` / `[wsp_auth]`.
	 *
	 * @param array<string, mixed>|string $atts Shortcode attributes.
	 */
	public static function shortcode_auth( $atts = array() ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'preset'        => 'global',
				'default_tab'   => 'auto',
				'show_showcase' => '',
				'mode'          => 'inline', // 'inline' | 'trigger'
				'trigger_label' => '',
			),
			is_array( $atts ) ? $atts : array(),
			'veltron_auth'
		);
		if ( 'trigger' === $atts['mode'] ) {
			return self::shortcode_trigger( $atts );
		}
		return self::render_auth_box(
			array(
				'preset'        => sanitize_key( (string) $atts['preset'] ),
				'default_tab'   => sanitize_key( (string) $atts['default_tab'] ),
				'show_showcase' => (string) $atts['show_showcase'],
			)
		);
	}

	/**
	 * Shortcode `[veltron_auth_trigger]` — universal header/menu Sign In / My Account pill button for ANY theme.
	 *
	 * @param array<string, mixed>|string $atts Attributes.
	 */
	public static function shortcode_trigger( $atts = array() ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		self::enqueue_assets();
		self::$modal_needed = true;
		$atts = shortcode_atts(
			array(
				'trigger_label' => '',
				'label'         => '',
				'default_tab'   => 'login',
			),
			is_array( $atts ) ? $atts : array(),
			'veltron_auth_trigger'
		);
		$dict  = self::get_i18n();
		$custom = trim( (string) ( $atts['trigger_label'] ?: $atts['label'] ) );
		if ( is_user_logged_in() ) {
			$u   = wp_get_current_user();
			$lbl = '' !== $custom ? $custom : ( $u->display_name ?: $dict['trigger_account'] );
			$url = function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : home_url( '/' );
			return '<a class="wsp-auth-trigger-btn is-logged-in" href="' . esc_url( $url ) . '">'
				. '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>'
				. '<span>' . esc_html( $lbl ) . '</span></a>';
		}
		$lbl = '' !== $custom ? $custom : $dict['trigger_login'];
		return '<button type="button" class="wsp-auth-trigger-btn wsp-open-auth-modal" data-wsp-auth-open="' . esc_attr( sanitize_key( (string) $atts['default_tab'] ) ) . '">'
			. '<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" y1="12" x2="3" y2="12"/></svg>'
			. '<span>' . esc_html( $lbl ) . '</span></button>';
	}

	/**
	 * Render complete interactive Auth Studio interface.
	 *
	 * @param array<string, mixed> $opts Instance overrides (e.g. from Elementor widget or shortcode).
	 */
	public static function render_auth_box( array $opts = array() ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$is_editor = ( class_exists( __NAMESPACE__ . '\\Plugin' ) && Plugin::is_elementor_editor() );
		if ( is_user_logged_in() && ! $is_editor && 'modal' === ( $opts['context'] ?? '' ) ) {
			return '';
		}

		self::enqueue_assets();

		$cfg  = self::get_config();
		$lang = self::current_lang();
		$dict = self::get_i18n( $lang );

		$preset = sanitize_key( (string) ( $opts['preset'] ?? 'global' ) );
		if ( '' === $preset || 'global' === $preset || 'inherit' === $preset ) {
			$preset = sanitize_key( (string) ( $cfg['preset'] ?? 'atelier_split' ) );
		}
		if ( ! in_array( $preset, array( 'atelier_split', 'noir_card', 'glass_minimal', 'editorial_tabs' ), true ) ) {
			$preset = 'atelier_split';
		}

		$show_showcase = $opts['show_showcase'] ?? '';
		if ( '' === $show_showcase || 'inherit' === $show_showcase ) {
			$show_showcase = ( 'yes' === ( $cfg['show_showcase_panel'] ?? 'yes' ) ) ? 'yes' : 'no';
		}
		if ( in_array( $preset, array( 'glass_minimal', 'editorial_tabs' ), true ) && empty( $opts['force_showcase'] ) ) {
			$show_showcase = 'no';
		}
		$has_showcase = ( 'yes' === $show_showcase );

		$has_pw_login  = 'yes' === ( $cfg['enable_password_login'] ?? 'yes' );
		$has_pw_reg    = 'yes' === ( $cfg['enable_password_register'] ?? 'yes' );
		$has_pw_reset  = 'yes' === ( $cfg['enable_password_reset'] ?? 'yes' );
		$has_sms       = self::is_sms_visible();
		$has_email_otp = 'yes' === ( $cfg['enable_email_otp'] ?? 'yes' );
		$has_google    = self::is_google_visible();

		$tabs = array();
		if ( $has_pw_login ) {
			$tabs['login'] = $dict['tab_login'];
		}
		if ( $has_pw_reg ) {
			$tabs['register'] = $dict['tab_register'];
		}
		if ( $has_sms ) {
			$tabs['sms_otp'] = $dict['tab_sms'];
		}
		if ( $has_email_otp ) {
			$tabs['email_otp'] = $dict['tab_email_otp'];
		}

		// Ensure at least one method exists even if toggles were misconfigured.
		if ( empty( $tabs ) ) {
			$has_pw_login  = true;
			$tabs['login'] = $dict['tab_login'];
		}

		$def_tab = sanitize_key( (string) ( $opts['default_tab'] ?? 'auto' ) );
		if ( '' === $def_tab || 'auto' === $def_tab ) {
			$def_tab = sanitize_key( (string) ( $cfg['default_tab'] ?? 'auto' ) );
		}
		if ( 'auto' === $def_tab || ! isset( $tabs[ $def_tab ] ) ) {
			$def_tab = array_key_first( $tabs );
		}

		$otp_len      = max( 4, min( 6, absint( $cfg['otp_length'] ?? 6 ) ) );
		$default_cc   = trim( (string) ( $cfg['default_country_code'] ?? '+98' ) );
		$show_cc_sel  = 'yes' === ( $cfg['show_country_selector'] ?? 'yes' );
		$use_hp       = 'yes' === ( $cfg['enable_honeypot'] ?? 'yes' );
		$ask_name_reg = 'yes' === ( $cfg['register_ask_name'] ?? 'yes' );
		$ask_ph_reg   = (string) ( $cfg['register_ask_phone'] ?? 'optional' );
		$show_terms   = 'yes' === ( $cfg['show_terms_checkbox'] ?? 'yes' );
		$sms_prof     = (string) ( $cfg['sms_ask_name_on_register'] ?? 'optional' );
		$is_rtl       = in_array( $lang, array( 'fa', 'ar', 'he', 'ur' ), true ) || is_rtl();

		$accent = sanitize_hex_color( (string) ( $opts['accent_color'] ?? ( $cfg['accent_color'] ?? '#b8860b' ) ) ) ?: '#b8860b';
		$ink    = sanitize_hex_color( (string) ( $opts['ink_color'] ?? ( $cfg['ink_color'] ?? '#1c1917' ) ) ) ?: '#1c1917';
		$bg     = sanitize_hex_color( (string) ( $opts['surface_bg'] ?? ( $cfg['surface_bg'] ?? '#ffffff' ) ) ) ?: '#ffffff';
		$rad    = absint( $opts['card_radius'] ?? ( $cfg['card_radius'] ?? 20 ) );
		$sc_img = esc_url_raw( (string) ( $opts['showcase_bg_image'] ?? ( $cfg['showcase_bg_image'] ?? '' ) ) );

		$heading    = trim( (string) ( $opts['heading'] ?? '' ) ) ?: $dict['heading'];
		$subheading = trim( (string) ( $opts['subheading'] ?? '' ) ) ?: $dict['subheading'];
		$sc_title   = trim( (string) ( $opts['showcase_title'] ?? '' ) ) ?: $dict['showcase_title'];
		$sc_sub     = trim( (string) ( $opts['showcase_sub'] ?? '' ) ) ?: $dict['showcase_sub'];
		$g_theme    = sanitize_key( (string) ( $cfg['google_button_theme'] ?? 'outline_light' ) );
		$g_cls      = 'filled_dark' === $g_theme ? 'is-dark' : ( 'gold_accent' === $g_theme ? 'is-gold' : '' );

		$privacy_url = function_exists( 'get_privacy_policy_url' ) ? (string) get_privacy_policy_url() : '';
		$inline_vars = sprintf(
			'--wsp-auth-accent:%s;--wsp-auth-ink:%s;--wsp-auth-bg:%s;--wsp-auth-radius:%dpx;',
			esc_attr( $accent ),
			esc_attr( $ink ),
			esc_attr( $bg ),
			$rad
		);

		$eye_svg = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7z"/><circle cx="12" cy="12" r="3"/></svg>';
		$tab_icons = array(
			'login'     => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>',
			'register'  => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="8.5" cy="7" r="4"/><line x1="20" y1="8" x2="20" y2="14"/><line x1="23" y1="11" x2="17" y2="11"/></svg>',
			'sms_otp'   => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="6" y="2" width="12" height="20" rx="2.5"/><line x1="12" y1="18" x2="12.01" y2="18"/></svg>',
			'email_otp' => '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg>',
		);
		$trust_txt = (string) ( $dict['trust_foot'] ?? '256-Bit Encrypted · Instant Member Access' );

		$countries = array(
			'+98'  => 'IR +98',
			'+971' => 'AE +971',
			'+49'  => 'DE +49',
			'+33'  => 'FR +33',
			'+44'  => 'UK +44',
			'+1'   => 'US +1',
			'+90'  => 'TR +90',
			'+966' => 'SA +966',
			'+31'  => 'NL +31',
			'+41'  => 'CH +41',
			'+43'  => 'AT +43',
			'+39'  => 'IT +39',
			'+34'  => 'ES +34',
		);

		$auth_uid = function_exists( 'wp_unique_id' ) ? wp_unique_id( 'wsp-auth-' ) : 'wsp-auth-' . wp_rand( 1000, 999999 );
		ob_start();
		?>
		<style>:where(#<?php echo esc_attr( $auth_uid ); ?>){<?php echo str_replace( array( '<', '>' ), '', wp_strip_all_tags( $inline_vars ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>}</style>
		<div id="<?php echo esc_attr( $auth_uid ); ?>" class="wsp-auth-wrap wsp-auth-preset-<?php echo esc_attr( $preset ); ?>" dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>">
			<div class="wsp-auth-card <?php echo $has_showcase ? 'has-showcase' : ''; ?>">
				<?php if ( $has_showcase ) : ?>
					<aside class="wsp-auth-showcase"<?php echo '' !== $sc_img ? ' style="background-image:url(\'' . esc_url( $sc_img ) . '\');"' : ''; ?>>
						<div class="wsp-auth-showcase-top">
							<span class="wsp-auth-badge"><svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-1px;margin-inline-end:4px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg><?php echo esc_html( $dict['badge'] ); ?></span>
							<h2 class="wsp-auth-showcase-title"><?php echo esc_html( $sc_title ); ?></h2>
							<p class="wsp-auth-showcase-sub"><?php echo esc_html( $sc_sub ); ?></p>
							<span class="wsp-auth-showcase-rule" aria-hidden="true"></span>
						</div>
						<ul class="wsp-auth-perks">
							<li>
								<span class="wsp-auth-perk-dot" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
								<span class="wsp-auth-perk-txt"><?php echo esc_html( $dict['perk_1'] ); ?></span>
							</li>
							<li>
								<span class="wsp-auth-perk-dot" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
								<span class="wsp-auth-perk-txt"><?php echo esc_html( $dict['perk_2'] ); ?></span>
							</li>
							<li>
								<span class="wsp-auth-perk-dot" aria-hidden="true"><svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
								<span class="wsp-auth-perk-txt"><?php echo esc_html( $dict['perk_3'] ); ?></span>
							</li>
						</ul>
						<div class="wsp-auth-showcase-foot">
							<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>
							<span><?php echo esc_html( $trust_txt ); ?></span>
						</div>
					</aside>
				<?php endif; ?>

				<div class="wsp-auth-main">
					<div class="wsp-auth-head">
						<h2 class="wsp-auth-heading"><?php echo esc_html( $heading ); ?></h2>
						<p class="wsp-auth-subheading"><?php echo esc_html( $subheading ); ?></p>
					</div>

					<?php if ( count( $tabs ) > 1 ) : ?>
						<div class="wsp-auth-tabs" role="tablist">
							<?php foreach ( $tabs as $t_key => $t_lbl ) : ?>
								<button
									type="button"
									class="wsp-auth-tab-btn <?php echo $def_tab === $t_key ? 'is-active' : ''; ?>"
									data-wsp-auth-tab="<?php echo esc_attr( $t_key ); ?>"
									role="tab"
									aria-selected="<?php echo $def_tab === $t_key ? 'true' : 'false'; ?>"
								>
									<?php echo isset( $tab_icons[ $t_key ] ) ? $tab_icons[ $t_key ] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									<span><?php echo esc_html( $t_lbl ); ?></span>
								</button>
							<?php endforeach; ?>
						</div>
					<?php endif; ?>

					<div class="wsp-auth-alert" data-wsp-auth-alert hidden role="status" aria-live="polite"></div>

					<?php if ( $has_pw_login ) : ?>
						<div class="wsp-auth-panel" data-wsp-auth-panel="login" <?php echo 'login' !== $def_tab ? 'hidden' : ''; ?>>
							<form class="wsp-auth-form" data-wsp-auth-form="password_login">
								<?php if ( $use_hp ) : ?>
									<div class="wsp-auth-hp" aria-hidden="true"><input type="text" name="wsp_hp_guard" tabindex="-1" readonly autocomplete="nope" data-lpignore="true" data-1p-ignore="true" value="" /></div>
								<?php endif; ?>
								<div class="wsp-auth-field">
									<label><?php echo esc_html( $dict['email_or_user'] ); ?></label>
									<input type="text" name="ident" class="wsp-auth-input is-ltr" required autocomplete="username" />
								</div>
								<div class="wsp-auth-field">
									<label><?php echo esc_html( $dict['password'] ); ?></label>
									<div class="wsp-auth-input-wrap">
										<input type="password" name="password" class="wsp-auth-input is-ltr has-pw-btn" required autocomplete="current-password" />
										<button type="button" class="wsp-auth-pw-toggle" data-wsp-pw-toggle aria-label="Toggle password"><?php echo $eye_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
									</div>
								</div>
								<div class="wsp-auth-row-between">
									<label class="wsp-auth-check-label">
										<input type="checkbox" name="remember" value="1" checked />
										<span><?php echo esc_html( $dict['remember_me'] ); ?></span>
									</label>
									<?php if ( $has_pw_reset ) : ?>
										<button type="button" class="wsp-auth-link-btn" data-wsp-auth-jump="forgot"><?php echo esc_html( $dict['forgot_pw'] ); ?></button>
									<?php endif; ?>
								</div>
								<button type="submit" class="wsp-auth-submit"><?php echo esc_html( $dict['login_btn'] ); ?></button>
							</form>
						</div>
					<?php endif; ?>

					<?php if ( $has_pw_reg ) : ?>
						<div class="wsp-auth-panel" data-wsp-auth-panel="register" <?php echo 'register' !== $def_tab ? 'hidden' : ''; ?>>
							<form class="wsp-auth-form" data-wsp-auth-form="password_register">
								<?php if ( $use_hp ) : ?>
									<div class="wsp-auth-hp" aria-hidden="true"><input type="text" name="wsp_hp_guard" tabindex="-1" readonly autocomplete="nope" data-lpignore="true" data-1p-ignore="true" value="" /></div>
								<?php endif; ?>
								<?php if ( $ask_name_reg && 'no' !== $ask_ph_reg ) : ?>
									<div class="wsp-auth-grid-2">
										<div class="wsp-auth-field">
											<label><?php echo esc_html( $dict['full_name'] ); ?></label>
											<input type="text" name="full_name" class="wsp-auth-input" autocomplete="name" />
										</div>
										<div class="wsp-auth-field">
											<label><?php echo esc_html( 'required' === $ask_ph_reg ? $dict['phone'] . ' *' : $dict['phone_opt'] ); ?></label>
											<input type="tel" name="phone" class="wsp-auth-input is-ltr" data-wsp-normalize-digits <?php echo 'required' === $ask_ph_reg ? 'required' : ''; ?> autocomplete="tel" />
										</div>
									</div>
								<?php else : ?>
									<?php if ( $ask_name_reg ) : ?>
										<div class="wsp-auth-field">
											<label><?php echo esc_html( $dict['full_name'] ); ?></label>
											<input type="text" name="full_name" class="wsp-auth-input" autocomplete="name" />
										</div>
									<?php endif; ?>
									<?php if ( 'no' !== $ask_ph_reg ) : ?>
										<div class="wsp-auth-field">
											<label><?php echo esc_html( 'required' === $ask_ph_reg ? $dict['phone'] . ' *' : $dict['phone_opt'] ); ?></label>
											<input type="tel" name="phone" class="wsp-auth-input is-ltr" data-wsp-normalize-digits <?php echo 'required' === $ask_ph_reg ? 'required' : ''; ?> autocomplete="tel" />
										</div>
									<?php endif; ?>
								<?php endif; ?>
								<div class="wsp-auth-field">
									<label><?php echo esc_html( $dict['email'] ); ?> *</label>
									<input type="email" name="email" class="wsp-auth-input is-ltr" required autocomplete="email" />
								</div>
								<div class="wsp-auth-field">
									<label><?php echo esc_html( $dict['password'] ); ?> *</label>
									<div class="wsp-auth-input-wrap">
										<input type="password" name="password" class="wsp-auth-input is-ltr has-pw-btn" required minlength="6" data-wsp-pw-strength autocomplete="new-password" />
										<button type="button" class="wsp-auth-pw-toggle" data-wsp-pw-toggle aria-label="Toggle password"><?php echo $eye_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></button>
									</div>
									<div class="wsp-auth-pw-meter"><div class="wsp-auth-pw-meter-bar"></div></div>
								</div>
								<?php if ( $show_terms ) : ?>
									<label class="wsp-auth-check-label">
										<input type="checkbox" name="accept_terms" value="1" required />
										<span>
											<?php echo esc_html( $dict['terms_label'] ); ?>
											<?php if ( '' !== $privacy_url ) : ?>
												<a href="<?php echo esc_url( $privacy_url ); ?>" target="_blank" rel="noopener" style="color:var(--wsp-auth-accent);">↗</a>
											<?php endif; ?>
										</span>
									</label>
								<?php endif; ?>
								<button type="submit" class="wsp-auth-submit is-accent"><?php echo esc_html( $dict['register_btn'] ); ?></button>
							</form>
						</div>
					<?php endif; ?>

					<?php if ( $has_sms ) : ?>
						<div class="wsp-auth-panel" data-wsp-auth-panel="sms_otp" <?php echo 'sms_otp' !== $def_tab ? 'hidden' : ''; ?>>
							<div class="wsp-auth-otp-step" data-wsp-otp-step="1">
								<form class="wsp-auth-form" data-wsp-auth-form="send_otp">
									<?php if ( $use_hp ) : ?>
										<div class="wsp-auth-hp" aria-hidden="true"><input type="text" name="wsp_hp_guard" tabindex="-1" readonly autocomplete="nope" data-lpignore="true" data-1p-ignore="true" value="" /></div>
									<?php endif; ?>
									<input type="hidden" name="channel" value="sms" />
									<p class="wsp-auth-subheading"><?php echo esc_html( $dict['sms_intro'] ); ?></p>
									<div class="wsp-auth-field">
										<label><?php echo esc_html( $dict['phone'] ); ?></label>
										<div class="wsp-auth-phone-group">
											<?php if ( $show_cc_sel ) : ?>
												<select name="country_code" class="wsp-auth-cc">
													<?php foreach ( $countries as $cc_val => $cc_lbl ) : ?>
														<option value="<?php echo esc_attr( $cc_val ); ?>" <?php selected( $default_cc, $cc_val ); ?>><?php echo esc_html( $cc_lbl ); ?></option>
													<?php endforeach; ?>
												</select>
											<?php else : ?>
												<input type="hidden" name="country_code" value="<?php echo esc_attr( $default_cc ); ?>" />
											<?php endif; ?>
											<input type="tel" name="target" class="wsp-auth-input is-ltr" required placeholder="09123456789" data-wsp-normalize-digits autocomplete="tel" />
										</div>
									</div>
									<button type="submit" class="wsp-auth-submit is-accent"><?php echo esc_html( $dict['send_code'] ); ?></button>
								</form>
							</div>
							<div class="wsp-auth-otp-step" data-wsp-otp-step="2" hidden>
								<form class="wsp-auth-form" data-wsp-auth-form="verify_otp">
									<input type="hidden" name="channel" value="sms" />
									<input type="hidden" name="target" value="" />
									<input type="hidden" name="code" value="" data-wsp-otp-code />
									<div class="wsp-auth-otp-meta">
										<span><?php echo esc_html( sprintf( $dict['otp_sent_to'], $otp_len ) ); ?> <strong dir="ltr" data-wsp-otp-target></strong></span>
										<button type="button" class="wsp-auth-link-btn" data-wsp-otp-back><?php echo esc_html( $dict['change_target'] ); ?></button>
									</div>
									<div class="wsp-auth-otp-boxes">
										<?php for ( $d = 0; $d < $otp_len; $d++ ) : ?>
											<input type="text" inputmode="numeric" maxlength="1" class="wsp-auth-otp-digit" <?php echo 0 === $d ? 'autocomplete="one-time-code"' : 'autocomplete="off"'; ?> />
										<?php endfor; ?>
									</div>
									<?php if ( 'off' !== $sms_prof ) : ?>
										<div class="wsp-auth-otp-reg-fields" data-wsp-otp-reg-fields hidden>
											<div class="wsp-auth-field">
												<label><?php echo esc_html( $dict['full_name'] ); ?></label>
												<input type="text" name="full_name" class="wsp-auth-input" <?php echo 'required' === $sms_prof ? 'required' : ''; ?> />
											</div>
											<div class="wsp-auth-field">
												<label><?php echo esc_html( $dict['email'] ); ?></label>
												<input type="email" name="email" class="wsp-auth-input is-ltr" />
											</div>
										</div>
									<?php endif; ?>
									<div class="wsp-auth-otp-meta">
										<span></span>
										<button type="button" class="wsp-auth-link-btn" data-wsp-otp-resend><?php echo esc_html( $dict['resend_code'] ); ?></button>
									</div>
									<button type="submit" class="wsp-auth-submit is-accent"><?php echo esc_html( $dict['verify_btn'] ); ?></button>
								</form>
							</div>
						</div>
					<?php endif; ?>

					<?php if ( $has_email_otp ) : ?>
						<div class="wsp-auth-panel" data-wsp-auth-panel="email_otp" <?php echo 'email_otp' !== $def_tab ? 'hidden' : ''; ?>>
							<div class="wsp-auth-otp-step" data-wsp-otp-step="1">
								<form class="wsp-auth-form" data-wsp-auth-form="send_otp">
									<?php if ( $use_hp ) : ?>
										<div class="wsp-auth-hp" aria-hidden="true"><input type="text" name="wsp_hp_guard" tabindex="-1" readonly autocomplete="nope" data-lpignore="true" data-1p-ignore="true" value="" /></div>
									<?php endif; ?>
									<input type="hidden" name="channel" value="email" />
									<p class="wsp-auth-subheading"><?php echo esc_html( $dict['email_otp_intro'] ); ?></p>
									<div class="wsp-auth-field">
										<label><?php echo esc_html( $dict['email'] ); ?></label>
										<input type="email" name="target" class="wsp-auth-input is-ltr" required placeholder="you@example.com" autocomplete="email" />
									</div>
									<button type="submit" class="wsp-auth-submit is-accent"><?php echo esc_html( $dict['send_code'] ); ?></button>
								</form>
							</div>
							<div class="wsp-auth-otp-step" data-wsp-otp-step="2" hidden>
								<form class="wsp-auth-form" data-wsp-auth-form="verify_otp">
									<input type="hidden" name="channel" value="email" />
									<input type="hidden" name="target" value="" />
									<input type="hidden" name="code" value="" data-wsp-otp-code />
									<div class="wsp-auth-otp-meta">
										<span><?php echo esc_html( sprintf( $dict['otp_sent_to'], $otp_len ) ); ?> <strong dir="ltr" data-wsp-otp-target></strong></span>
										<button type="button" class="wsp-auth-link-btn" data-wsp-otp-back><?php echo esc_html( $dict['change_target'] ); ?></button>
									</div>
									<div class="wsp-auth-otp-boxes">
										<?php for ( $d = 0; $d < $otp_len; $d++ ) : ?>
											<input type="text" inputmode="numeric" maxlength="1" class="wsp-auth-otp-digit" <?php echo 0 === $d ? 'autocomplete="one-time-code"' : 'autocomplete="off"'; ?> />
										<?php endfor; ?>
									</div>
									<div class="wsp-auth-otp-meta">
										<span></span>
										<button type="button" class="wsp-auth-link-btn" data-wsp-otp-resend><?php echo esc_html( $dict['resend_code'] ); ?></button>
									</div>
									<button type="submit" class="wsp-auth-submit is-accent"><?php echo esc_html( $dict['verify_btn'] ); ?></button>
								</form>
							</div>
						</div>
					<?php endif; ?>

					<?php if ( $has_pw_reset ) : ?>
						<div class="wsp-auth-panel" data-wsp-auth-panel="forgot" hidden>
							<form class="wsp-auth-form" data-wsp-auth-form="forgot_password">
								<p class="wsp-auth-subheading"><?php echo esc_html( $dict['forgot_intro'] ); ?></p>
								<div class="wsp-auth-field">
									<label><?php echo esc_html( $dict['email_or_user'] ); ?></label>
									<input type="text" name="ident" class="wsp-auth-input is-ltr" required />
								</div>
								<button type="submit" class="wsp-auth-submit"><?php echo esc_html( $dict['reset_btn'] ); ?></button>
								<button type="button" class="wsp-auth-link-btn" data-wsp-auth-jump="login"><?php echo esc_html( $dict['back_to_login'] ); ?></button>
							</form>
						</div>
					<?php endif; ?>

					<!-- Email Verification Panel (shown automatically after signup or unverified login attempt) -->
					<div class="wsp-auth-panel" data-wsp-auth-panel="verify_email" hidden>
						<div class="wsp-auth-otp-step" data-wsp-otp-step="2">
							<form class="wsp-auth-form" data-wsp-auth-form="verify_otp">
								<input type="hidden" name="channel" value="verify_email" />
								<input type="hidden" name="target" value="" data-wsp-otp-target-hidden />
								<input type="hidden" name="email" value="" />
								<input type="hidden" name="code" value="" data-wsp-otp-code />
								<h3 style="margin:0;font-size:17px;"><?php echo esc_html( $dict['verify_heading'] ); ?></h3>
								<p class="wsp-auth-subheading"><?php echo esc_html( $dict['verify_desc'] ); ?> <strong dir="ltr" data-wsp-otp-target></strong></p>
								<div class="wsp-auth-otp-boxes">
									<?php for ( $d = 0; $d < $otp_len; $d++ ) : ?>
										<input type="text" inputmode="numeric" maxlength="1" class="wsp-auth-otp-digit" autocomplete="off" />
									<?php endfor; ?>
								</div>
								<button type="submit" class="wsp-auth-submit is-accent"><?php echo esc_html( $dict['verify_btn'] ); ?></button>
							</form>
							<form class="wsp-auth-form" data-wsp-auth-form="resend_verification" style="margin-top:10px;">
								<input type="hidden" name="email" value="" />
								<div class="wsp-auth-row-between">
									<button type="submit" class="wsp-auth-link-btn"><?php echo esc_html( $dict['resend_verify'] ); ?></button>
									<button type="button" class="wsp-auth-link-btn" data-wsp-auth-jump="login"><?php echo esc_html( $dict['back_to_login'] ); ?></button>
								</div>
							</form>
						</div>
					</div>

					<?php if ( $has_google ) : ?>
						<div class="wsp-auth-divider"><span><?php echo esc_html( $dict['or_continue'] ); ?></span></div>
						<a href="<?php echo esc_url( self::get_google_launch_url() ); ?>" class="wsp-auth-google-btn <?php echo esc_attr( $g_cls ); ?>">
							<svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true">
								<path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/>
								<path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24z"/>
								<path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14z"/>
								<path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96z"/>
							</svg>
							<span><?php echo esc_html( $dict['google_btn'] ); ?></span>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* =====================================================================
	 * SECURITY HELPERS, NORMALIZATION & RATE LIMITING
	 * ===================================================================== */

	private static function normalize_digits( string $raw ): string {
		$fa = array( '۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹' );
		$ar = array( '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩' );
		$en = array( '0', '1', '2', '3', '4', '5', '6', '7', '8', '9' );
		return str_replace( array_merge( $fa, $ar ), array_merge( $en, $en ), $raw );
	}

	/**
	 * Normalize international mobile phone number cleanly (supports local `09...` with country dialing code).
	 */
	public static function normalize_phone( string $raw_phone, string $country_code = '' ): string {
		$s = self::normalize_digits( trim( $raw_phone ) );
		$s = preg_replace( '/[^\d\+]/', '', $s );
		if ( '' === $s ) {
			return '';
		}
		if ( 0 === strpos( $s, '00' ) ) {
			$s = '+' . substr( $s, 2 );
		}
		if ( '+' === $s[0] ) {
			return $s;
		}
		$cc = preg_replace( '/[^\d\+]/', '', '' !== $country_code ? $country_code : (string) ( self::get_config()['default_country_code'] ?? '+98' ) );
		if ( '' !== $cc && '+' !== $cc[0] ) {
			$cc = '+' . $cc;
		}
		if ( 0 === strpos( $s, '0' ) ) {
			$s = ltrim( $s, '0' );
		}
		return '' !== $s ? ( $cc . $s ) : '';
	}

	/**
	 * Find existing user by normalized phone across Auth Studio, WooCommerce billing_phone & Digits meta.
	 */
	public static function find_user_by_phone( string $normalized_phone ): ?\WP_User {
		$norm = self::normalize_phone( $normalized_phone );
		if ( '' === $norm ) {
			return null;
		}
		$digits_only = preg_replace( '/\D/', '', $norm );
		$candidates  = array( $norm, $digits_only );
		if ( 0 === strpos( $digits_only, '98' ) && strlen( $digits_only ) >= 11 ) {
			$candidates[] = '0' . substr( $digits_only, 2 );
		} elseif ( strlen( $digits_only ) > 9 ) {
			$candidates[] = '0' . substr( $digits_only, -10 );
		}
		$candidates = array_values( array_unique( array_filter( $candidates ) ) );

		foreach ( array( self::META_PHONE, 'billing_phone', 'digits_phone' ) as $mkey ) {
			$users = get_users(
				array(
					'meta_key'     => $mkey,
					'meta_value'   => $candidates,
					'meta_compare' => 'IN',
					'number'       => 1,
				)
			);
			if ( ! empty( $users ) && $users[0] instanceof \WP_User ) {
				return $users[0];
			}
		}

		// Also check if username equals normalized digits (common in legacy mobile plugins).
		foreach ( $candidates as $cand ) {
			$u = get_user_by( 'login', $cand );
			if ( $u instanceof \WP_User ) {
				return $u;
			}
		}
		return null;
	}

	private static function check_honeypot(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_honeypot'] ?? 'yes' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$hp = isset( $_POST['wsp_hp_guard'] ) ? trim( (string) wp_unslash( $_POST['wsp_hp_guard'] ) ) : '';
		if ( '' !== $hp ) {
			wp_send_json_error( array( 'message' => __( 'Request blocked by spam protection.', 'wsp-elementor-product' ) ), 403 );
		}
	}

	private static function otp_transient_key( string $channel, string $target ): string {
		return 'wsp_otp_' . md5( strtolower( $channel . '|' . trim( $target ) ) );
	}

	private static function rate_limit_ok( string $scope, int $max_per_hour = 8 ): bool {
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : 'cli';
		$key = 'wsp_rl_' . md5( $scope . '|' . $ip );
		$cnt = (int) get_transient( $key );
		if ( $cnt >= $max_per_hour ) {
			return false;
		}
		set_transient( $key, $cnt + 1, HOUR_IN_SECONDS );
		return true;
	}

	private static function mask_target( string $channel, string $target ): string {
		if ( 'sms' === $channel ) {
			$len = strlen( $target );
			if ( $len <= 6 ) {
				return $target;
			}
			return substr( $target, 0, 4 ) . '****' . substr( $target, -4 );
		}
		$parts = explode( '@', $target );
		if ( count( $parts ) !== 2 ) {
			return $target;
		}
		$local = $parts[0];
		$mask  = strlen( $local ) > 2 ? substr( $local, 0, 2 ) . str_repeat( '*', max( 2, strlen( $local ) - 2 ) ) : substr( $local, 0, 1 ) . '*';
		return $mask . '@' . $parts[1];
	}

	/**
	 * Resolve effective redirect URL after login/register/logout.
	 */
	public static function resolve_redirect_target( string $type = 'login', string $requested = '' ): string {
		$cfg = self::get_config();
		if ( '' !== $requested ) {
			$safe = wp_validate_redirect( $requested, '' );
			if ( '' !== $safe ) {
				return $safe;
			}
		}
		$rule = (string) ( $cfg[ 'redirect_after_' . $type ] ?? 'myaccount' );
		if ( 'custom' === $rule ) {
			$custom = esc_url_raw( (string) ( $cfg[ 'redirect_after_' . $type . '_url' ] ?? '' ) );
			if ( '' !== $custom ) {
				return $custom;
			}
		}
		if ( 'shop' === $rule && function_exists( 'wc_get_page_permalink' ) ) {
			return (string) wc_get_page_permalink( 'shop' );
		}
		if ( 'home' === $rule ) {
			return home_url( '/' );
		}
		if ( 'same_or_account' === $rule && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$ref = wp_validate_redirect( esc_url_raw( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ), '' );
			if ( '' !== $ref && false === strpos( $ref, 'wp-login.php' ) ) {
				return $ref;
			}
		}
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$acc = (string) wc_get_page_permalink( 'myaccount' );
			if ( '' !== $acc ) {
				return $acc;
			}
		}
		return home_url( '/' );
	}

	public static function filter_wc_login_redirect( $redirect, $user ) {
		unset( $user );
		if ( ! self::is_enabled() ) {
			return $redirect;
		}
		return self::resolve_redirect_target( 'login', (string) $redirect );
	}

	public static function filter_wc_register_redirect( $redirect ) {
		if ( ! self::is_enabled() ) {
			return $redirect;
		}
		return self::resolve_redirect_target( 'register', (string) $redirect );
	}

	public static function filter_logout_redirect( $redirect_to, $requested_redirect_to, $user ) {
		unset( $requested_redirect_to, $user );
		if ( ! self::is_enabled() ) {
			return $redirect_to;
		}
		return self::resolve_redirect_target( 'logout' );
	}

	/**
	 * Block standard password login when `require_email_verification` is ON and account is explicitly unverified (`_wsp_email_verified === '0'`).
	 * Legacy accounts (empty meta) and administrators are never locked out.
	 *
	 * @param \WP_User|\WP_Error|null $user     Auth result.
	 * @param string                  $username Username or email.
	 * @param string                  $password Password.
	 * @return \WP_User|\WP_Error|null
	 */
	public static function filter_authenticate_verified( $user, string $username, string $password ) {
		unset( $username, $password );
		if ( ! ( $user instanceof \WP_User ) ) {
			return $user;
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['require_email_verification'] ?? 'no' ) ) {
			return $user;
		}
		if ( user_can( $user, 'manage_options' ) ) {
			return $user;
		}
		if ( '0' === (string) get_user_meta( $user->ID, self::META_VERIFIED, true ) ) {
			return new \WP_Error(
				'wsp_email_not_verified',
				__( 'Please verify your email address before signing in.', 'wsp-elementor-product' )
			);
		}
		return $user;
	}

	/**
	 * Log user in cleanly with WordPress + WooCommerce session compatibility.
	 */
	private static function login_user_cleanly( \WP_User $user, bool $remember = true ): void {
		wp_clear_auth_cookie();
		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, $remember, is_ssl() );
		do_action( 'wp_login', $user->user_login, $user );
	}

	/**
	 * Create a new WooCommerce customer safely and trigger Loyalty / Polylang hooks.
	 *
	 * @return \WP_User|\WP_Error
	 */
	private static function create_customer_account( string $email, string $password, string $full_name = '', string $phone = '', string $reg_source = 'veltron_auth' ) {
		$email = sanitize_email( $email );
		if ( '' === $email ) {
			$clean_ph = preg_replace( '/\D/', '', $phone );
			$host     = wp_parse_url( home_url(), PHP_URL_HOST ) ?: 'store.local';
			$host     = preg_replace( '/^www\./', '', (string) $host );
			$email    = 'user_' . $clean_ph . '@' . $host;
		}
		$base_login = sanitize_user( current( explode( '@', $email ) ), true );
		if ( '' === $base_login ) {
			$base_login = 'member_' . wp_rand( 1000, 9999 );
		}
		$username = $base_login;
		$suffix   = 1;
		while ( username_exists( $username ) ) {
			$username = $base_login . '_' . $suffix;
			$suffix++;
		}

		$pw = '' !== $password ? $password : wp_generate_password( 18, true, true );
		if ( function_exists( 'wc_create_new_customer' ) ) {
			$uid = wc_create_new_customer( $email, $username, $pw );
		} else {
			$uid = wp_create_user( $username, $pw, $email );
		}
		if ( is_wp_error( $uid ) ) {
			return $uid;
		}
		$uid = (int) $uid;
		$u   = get_user_by( 'id', $uid );
		if ( ! $u instanceof \WP_User ) {
			return new \WP_Error( 'create_failed', __( 'Could not load newly created user.', 'wsp-elementor-product' ) );
		}

		if ( '' !== trim( $full_name ) ) {
			$parts = preg_split( '/\s+/', trim( $full_name ), 2 );
			$first = (string) ( $parts[0] ?? '' );
			$last  = (string) ( $parts[1] ?? '' );
			wp_update_user(
				array(
					'ID'           => $uid,
					'display_name' => sanitize_text_field( $full_name ),
					'first_name'   => sanitize_text_field( $first ),
					'last_name'    => sanitize_text_field( $last ),
				)
			);
			update_user_meta( $uid, 'billing_first_name', sanitize_text_field( $first ) );
			update_user_meta( $uid, 'billing_last_name', sanitize_text_field( $last ) );
		}

		if ( '' !== $phone ) {
			update_user_meta( $uid, self::META_PHONE, $phone );
			update_user_meta( $uid, 'billing_phone', $phone );
		}

		update_user_meta( $uid, '_wsp_reg_source', sanitize_key( $reg_source ) );
		update_user_meta( $uid, 'wsp_auth_source', sanitize_key( $reg_source ) );

		if ( class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			$norm_lang = Loyalty_Notifications::normalize_lang( self::current_lang() );
			update_user_meta( $uid, Loyalty_Notifications::META_USER_LANG, $norm_lang );
			update_user_meta( $uid, Loyalty_Notifications::META_LANG_SRC, 'auth_studio' );
		}

		return $u;
	}

	/* =====================================================================
	 * SMS & HTML EMAIL DELIVERY
	 * ===================================================================== */

	/**
	 * Send OTP SMS (supports Kavenegar Lookup, IPPanel Pattern, MelliPayamak Shared Pattern, and full Loyalty_Notifications drivers).
	 *
	 * @return array{ok: bool, message: string}
	 */
	public static function send_otp_sms( string $phone, string $code, string $lang = 'en' ): array {
		$cfg   = self::get_config();
		$ttl   = max( 2, min( 30, absint( $cfg['otp_ttl_minutes'] ?? 10 ) ) );
		$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$phone = self::normalize_phone( $phone );

		$templates = array(
			'fa' => '{site}: کد تأیید ورود شما: {code} (اعتبار {ttl} دقیقه)',
			'de' => '{site}: Ihr Bestätigungscode lautet {code}. Gültig für {ttl} Minuten.',
			'fr' => '{site} : Votre code de vérification est {code}. Valable {ttl} min.',
			'en' => '{site}: Your verification code is {code}. Valid for {ttl} minutes.',
		);
		$msg_tpl = $templates[ $lang ] ?? $templates['en'];
		$message = strtr(
			$msg_tpl,
			array(
				'{site}' => $site,
				'{code}' => $code,
				'{ttl}'  => (string) $ttl,
			)
		);

		$use_pattern  = 'yes' === ( $cfg['sms_use_pattern'] ?? 'no' );
		$pattern_code = trim( (string) ( $cfg['sms_pattern_code'] ?? '' ) );
		$pattern_var  = trim( (string) ( $cfg['sms_pattern_var'] ?? 'code' ) ) ?: 'code';

		$mode   = (string) ( $cfg['sms_mode'] ?? 'inherit_notifications' );
		$ln_cfg = ( 'inherit_notifications' === $mode && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) ? Loyalty_Notifications::get_config() : array();
		$driver = ( 'custom' === $mode )
			? sanitize_key( (string) ( $cfg['sms_driver'] ?? 'auto_plugin' ) )
			: sanitize_key( (string) ( $ln_cfg['sms_driver'] ?? 'auto_plugin' ) );

		// Pattern / Lookup API dispatch when enabled.
		if ( $use_pattern && '' !== $pattern_code ) {
			$api_key = ( 'custom' === $mode )
				? trim( (string) ( $cfg['sms_api_key'] ?? '' ) )
				: trim( (string) ( 'kavenegar' === $driver ? ( $ln_cfg['kavenegar_key'] ?? '' ) : ( $ln_cfg['ippanel_key'] ?? '' ) ) );
			$sender = ( 'custom' === $mode )
				? trim( (string) ( $cfg['sms_sender'] ?? '' ) )
				: trim( (string) ( $ln_cfg['ippanel_sender'] ?? ( $ln_cfg['kavenegar_sender'] ?? '' ) ) );

			if ( 'kavenegar' === $driver && '' !== $api_key ) {
				$resp = wp_remote_get(
					add_query_arg(
						array(
							'receptor' => $phone,
							'token'    => $code,
							'template' => $pattern_code,
						),
						'https://api.kavenegar.com/v1/' . rawurlencode( $api_key ) . '/verify/lookup.json'
					),
					array( 'timeout' => 15 )
				);
				$hc = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
				return array(
					'ok'      => ( $hc >= 200 && $hc < 300 ),
					'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'Kavenegar Pattern HTTP ' . $hc,
				);
			}

			if ( 'ippanel' === $driver && '' !== $api_key && '' !== $sender ) {
				$resp = wp_remote_post(
					'https://api2.ippanel.com/api/v1/sms/pattern/normal/send',
					array(
						'timeout' => 15,
						'headers' => array(
							'Content-Type' => 'application/json',
							'apikey'       => $api_key,
						),
						'body'    => wp_json_encode(
							array(
								'code'      => $pattern_code,
								'sender'    => $sender,
								'recipient' => $phone,
								'variable'  => array( $pattern_var => $code ),
							)
						),
					)
				);
				$hc = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
				return array(
					'ok'      => ( $hc >= 200 && $hc < 300 ),
					'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'IPPanel Pattern HTTP ' . $hc,
				);
			}

			if ( 'melipayamak' === $driver ) {
				$mu = ( 'custom' === $mode ) ? trim( (string) ( $cfg['sms_username'] ?? '' ) ) : trim( (string) ( $ln_cfg['melli_user'] ?? '' ) );
				$mp = ( 'custom' === $mode ) ? trim( (string) ( $cfg['sms_password'] ?? '' ) ) : trim( (string) ( $ln_cfg['melli_pass'] ?? '' ) );
				if ( '' !== $mu && '' !== $mp ) {
					$resp = wp_remote_post(
						'https://rest.payamak-panel.com/api/SendSMS/BaseServiceNumber',
						array(
							'timeout' => 15,
							'headers' => array( 'Content-Type' => 'application/json' ),
							'body'    => wp_json_encode(
								array(
									'username' => $mu,
									'password' => $mp,
									'text'     => $code,
									'to'       => $phone,
									'bodyId'   => (int) $pattern_code,
								)
							),
						)
					);
					$hc = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
					return array(
						'ok'      => ( $hc >= 200 && $hc < 300 ),
						'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'MelliPayamak Shared HTTP ' . $hc,
					);
				}
			}
		}

		// Plain SMS dispatch: reuse Loyalty_Notifications in inherited mode, or dispatch custom credentials.
		if ( 'inherit_notifications' === $mode && class_exists( __NAMESPACE__ . '\\Loyalty_Notifications' ) ) {
			return Loyalty_Notifications::send_sms( $phone, $message, $lang, array( 'type' => 'auth_otp' ) );
		}

		// Custom driver plain SMS.
		if ( 'auto_plugin' === $driver ) {
			if ( function_exists( 'wp_sms_send' ) ) {
				$res = wp_sms_send( array( $phone ), $message );
				return array( 'ok' => ! is_wp_error( $res ) && false !== $res, 'message' => 'WP SMS' );
			}
			if ( class_exists( '\WoocommerceIR_SMS_Helper' ) && method_exists( '\WoocommerceIR_SMS_Helper', 'send_sms' ) ) {
				$res = \WoocommerceIR_SMS_Helper::send_sms( array( 'post_id' => 0, 'type' => 1, 'mobile' => $phone, 'message' => $message ) );
				return array( 'ok' => ! empty( $res ), 'message' => 'PWooSMS' );
			}
			if ( function_exists( 'digits_send_sms' ) ) {
				return array( 'ok' => (bool) digits_send_sms( $phone, $message ), 'message' => 'Digits SMS' );
			}
			return array( 'ok' => false, 'message' => __( 'No supported WordPress SMS plugin active.', 'wsp-elementor-product' ) );
		}
		if ( 'kavenegar' === $driver ) {
			$key = trim( (string) ( $cfg['sms_api_key'] ?? '' ) );
			if ( '' === $key ) {
				return array( 'ok' => false, 'message' => __( 'Kavenegar API Key missing.', 'wsp-elementor-product' ) );
			}
			$params = array( 'receptor' => $phone, 'message' => $message );
			if ( '' !== trim( (string) ( $cfg['sms_sender'] ?? '' ) ) ) {
				$params['sender'] = trim( (string) $cfg['sms_sender'] );
			}
			$resp = wp_remote_post( 'https://api.kavenegar.com/v1/' . rawurlencode( $key ) . '/sms/send.json', array( 'timeout' => 15, 'body' => $params ) );
			$hc   = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			return array( 'ok' => ( $hc >= 200 && $hc < 300 ), 'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'Kavenegar HTTP ' . $hc );
		}
		if ( 'ippanel' === $driver ) {
			$key    = trim( (string) ( $cfg['sms_api_key'] ?? '' ) );
			$sender = trim( (string) ( $cfg['sms_sender'] ?? '' ) );
			if ( '' === $key || '' === $sender ) {
				return array( 'ok' => false, 'message' => __( 'IPPanel credentials missing.', 'wsp-elementor-product' ) );
			}
			$resp = wp_remote_post(
				'https://api2.ippanel.com/api/v1/sms/send/webservice/single',
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json', 'apikey' => $key ),
					'body'    => wp_json_encode( array( 'recipient' => array( $phone ), 'sender' => $sender, 'message' => $message ) ),
				)
			);
			$hc = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			return array( 'ok' => ( $hc >= 200 && $hc < 300 ), 'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'IPPanel HTTP ' . $hc );
		}
		if ( 'melipayamak' === $driver ) {
			$mu = trim( (string) ( $cfg['sms_username'] ?? '' ) );
			$mp = trim( (string) ( $cfg['sms_password'] ?? '' ) );
			$mf = trim( (string) ( $cfg['sms_sender'] ?? '' ) );
			if ( '' === $mu || '' === $mp || '' === $mf ) {
				return array( 'ok' => false, 'message' => __( 'Melipayamak credentials missing.', 'wsp-elementor-product' ) );
			}
			$resp = wp_remote_post(
				'https://rest.payamak-panel.com/api/SendSMS/SendSMS',
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( array( 'username' => $mu, 'password' => $mp, 'to' => $phone, 'from' => $mf, 'text' => $message, 'isFlash' => false ) ),
				)
			);
			$hc = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			return array( 'ok' => ( $hc >= 200 && $hc < 300 ), 'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'Melipayamak HTTP ' . $hc );
		}
		if ( 'twilio' === $driver ) {
			$sid = trim( (string) ( $cfg['sms_twilio_sid'] ?? '' ) );
			$tok = trim( (string) ( $cfg['sms_twilio_token'] ?? '' ) );
			$frm = trim( (string) ( $cfg['sms_sender'] ?? '' ) );
			if ( '' === $sid || '' === $tok || '' === $frm ) {
				return array( 'ok' => false, 'message' => __( 'Twilio credentials missing.', 'wsp-elementor-product' ) );
			}
			$resp = wp_remote_post(
				'https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode( $sid ) . '/Messages.json',
				array(
					'timeout' => 15,
					'headers' => array( 'Authorization' => 'Basic ' . base64_encode( $sid . ':' . $tok ) ),
					'body'    => array( 'From' => $frm, 'To' => $phone, 'Body' => $message ),
				)
			);
			$hc = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			return array( 'ok' => ( $hc >= 200 && $hc < 300 ), 'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'Twilio HTTP ' . $hc );
		}
		if ( 'webhook' === $driver ) {
			$url = esc_url_raw( (string) ( $cfg['sms_webhook_url'] ?? '' ) );
			if ( '' === $url ) {
				return array( 'ok' => false, 'message' => __( 'Webhook URL missing.', 'wsp-elementor-product' ) );
			}
			$resp = wp_remote_post(
				$url,
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( array( 'to' => $phone, 'code' => $code, 'message' => $message, 'lang' => $lang ) ),
				)
			);
			$hc = is_wp_error( $resp ) ? 0 : (int) wp_remote_retrieve_response_code( $resp );
			return array( 'ok' => ( $hc >= 200 && $hc < 300 ), 'message' => is_wp_error( $resp ) ? $resp->get_error_message() : 'Webhook HTTP ' . $hc );
		}

		return array( 'ok' => false, 'message' => __( 'Unsupported SMS driver.', 'wsp-elementor-product' ) );
	}

	/**
	 * Send styled multilingual HTML Email for OTP Sign-In or Account Email Verification.
	 */
	public static function send_auth_email( string $to_email, string $code, string $verify_url = '', string $kind = 'otp', string $lang = '' ): bool {
		$lang = '' !== $lang ? $lang : self::current_lang();
		$site = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$ttl  = max( 2, min( 30, absint( self::get_config()['otp_ttl_minutes'] ?? 10 ) ) );
		$rtl  = in_array( $lang, array( 'fa', 'ar' ), true );

		$titles = array(
			'fa' => array(
				'otp_subj' => sprintf( '[%s] کد ورود یکبار مصرف شما: %s', $site, $code ),
				'ver_subj' => sprintf( '[%s] تأیید نشانی ایمیل شما', $site ),
				'otp_head' => 'کد ورود یکبار مصرف شما',
				'ver_head' => 'تأیید حساب کاربری و نشانی ایمیل',
				'otp_body' => 'برای ورود فوری به حساب کاربری خود، کد زیر را در فرم ورود وارد کنید:',
				'ver_body' => 'برای فعال‌سازی کامل حساب کاربری خود، کد زیر را وارد کنید یا روی دکمه تأیید کلیک نمایید:',
				'cta'      => 'تأیید فوری ایمیل',
				'valid'    => sprintf( 'این کد تا %d دقیقه معتبر است.', $ttl ),
			),
			'de' => array(
				'otp_subj' => sprintf( '[%s] Ihr Anmeldecode: %s', $site, $code ),
				'ver_subj' => sprintf( '[%s] E-Mail-Adresse bestätigen', $site ),
				'otp_head' => 'Ihr Einmal-Anmeldecode',
				'ver_head' => 'E-Mail-Adresse bestätigen',
				'otp_body' => 'Geben Sie den folgenden Code ein, um sich sofort anzumelden:',
				'ver_body' => 'Bitte bestätigen Sie Ihre E-Mail-Adresse mit diesem Code oder über den Button:',
				'cta'      => 'E-Mail jetzt bestätigen',
				'valid'    => sprintf( 'Dieser Code ist %d Minuten gültig.', $ttl ),
			),
			'fr' => array(
				'otp_subj' => sprintf( '[%s] Votre code de connexion : %s', $site, $code ),
				'ver_subj' => sprintf( '[%s] Confirmez votre adresse e-mail', $site ),
				'otp_head' => 'Votre code de connexion rapide',
				'ver_head' => 'Confirmez votre adresse e-mail',
				'otp_body' => 'Saisissez le code ci-dessous pour vous connecter immédiatement :',
				'ver_body' => 'Veuillez confirmer votre e-mail avec ce code ou via le bouton ci-dessous :',
				'cta'      => 'Confirmer mon e-mail',
				'valid'    => sprintf( 'Ce code est valable pendant %d minutes.', $ttl ),
			),
			'en' => array(
				'otp_subj' => sprintf( '[%s] Your Sign-In Code: %s', $site, $code ),
				'ver_subj' => sprintf( '[%s] Verify Your Email Address', $site ),
				'otp_head' => 'Your One-Time Sign-In Code',
				'ver_head' => 'Confirm Your Email Address',
				'otp_body' => 'Enter the verification code below to sign in instantly:',
				'ver_body' => 'Confirm your email address by entering this code or clicking the button below:',
				'cta'      => 'Verify Email Address',
				'valid'    => sprintf( 'This code expires in %d minutes.', $ttl ),
			),
		);
		$t    = $titles[ $lang ] ?? $titles['en'];
		$subj = 'verify' === $kind ? $t['ver_subj'] : $t['otp_subj'];
		$head = 'verify' === $kind ? $t['ver_head'] : $t['otp_head'];
		$body = 'verify' === $kind ? $t['ver_body'] : $t['otp_body'];

		$dir_attr = $rtl ? 'rtl' : 'ltr';
		$cta_html = '' !== $verify_url
			? '<p style="margin:24px 0 8px;"><a href="' . esc_url( $verify_url ) . '" style="display:inline-block;padding:12px 26px;background:#b8860b;color:#ffffff;text-decoration:none;border-radius:10px;font-weight:700;font-size:15px;">' . esc_html( $t['cta'] ) . '</a></p>'
			: '';

		$html = '<div dir="' . $dir_attr . '" style="font-family:Tahoma,Arial,sans-serif;background:#f8fafc;padding:30px 16px;">'
			. '<div style="max-width:520px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:16px;padding:32px;text-align:center;">'
			. '<p style="margin:0 0 8px;color:#b8860b;font-weight:700;font-size:13px;letter-spacing:.04em;">' . esc_html( $site ) . '</p>'
			. '<h2 style="margin:0 0 12px;color:#1c1917;font-size:21px;">' . esc_html( $head ) . '</h2>'
			. '<p style="margin:0 0 22px;color:#57534e;font-size:14px;line-height:1.6;">' . esc_html( $body ) . '</p>'
			. '<div style="display:inline-block;padding:14px 28px;background:#fafaf9;border:2px dashed #d4af37;border-radius:12px;font-size:28px;font-weight:800;letter-spacing:6px;color:#1c1917;direction:ltr;">' . esc_html( $code ) . '</div>'
			. $cta_html
			. '<p style="margin:18px 0 0;color:#78716c;font-size:12px;">' . esc_html( $t['valid'] ) . '</p>'
			. '</div></div>';

		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		return (bool) wp_mail( $to_email, $subj, $html, $headers );
	}

	/**
	 * Issue fresh email verification token + 6-digit code and dispatch email.
	 */
	private static function dispatch_email_verification( \WP_User $user ): void {
		$cfg  = self::get_config();
		$len  = max( 4, min( 6, absint( $cfg['otp_length'] ?? 6 ) ) );
		$code = str_pad( (string) wp_rand( 0, (int) pow( 10, $len ) - 1 ), $len, '0', STR_PAD_LEFT );
		$raw_tok = wp_generate_password( 32, false, false );
		$ttl  = max( 10, absint( $cfg['otp_ttl_minutes'] ?? 10 ) );

		update_user_meta( $user->ID, self::META_VERIFIED, '0' );
		update_user_meta( $user->ID, self::META_VERIFY_HASH, wp_hash_password( $raw_tok ) );
		update_user_meta( $user->ID, self::META_VERIFY_EXP, time() + ( $ttl * 60 ) );

		set_transient(
			self::otp_transient_key( 'verify_email', (string) $user->user_email ),
			array(
				'hash'      => wp_hash_password( $code ),
				'attempts'  => 0,
				'user_id'   => $user->ID,
				'last_sent' => time(),
			),
			$ttl * MINUTE_IN_SECONDS
		);

		$url = add_query_arg(
			array(
				'wsp_auth_verify_email' => '1',
				'uid'                   => $user->ID,
				'token'                 => rawurlencode( $raw_tok ),
			),
			home_url( '/' )
		);
		self::send_auth_email( (string) $user->user_email, $code, $url, 'verify' );
	}

	/* =====================================================================
	 * PUBLIC AJAX ENDPOINTS
	 * ===================================================================== */

	private static function verify_frontend_nonce(): void {
		if ( ! check_ajax_referer( self::NONCE_AJAX, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security token expired. Refresh the page and try again.', 'wsp-elementor-product' ) ), 403 );
		}
		self::check_honeypot();
	}

	public static function ajax_password_login(): void {
		self::verify_frontend_nonce();
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_password_login'] ?? 'yes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Password login is disabled.', 'wsp-elementor-product' ) ), 403 );
		}
		if ( ! self::rate_limit_ok( 'pw_login', 20 ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many sign-in attempts. Please try again later.', 'wsp-elementor-product' ) ), 429 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ident = sanitize_text_field( wp_unslash( (string) ( $_POST['ident'] ?? '' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$pass = (string) wp_unslash( $_POST['password'] ?? '' );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$rem = ! empty( $_POST['remember'] );

		if ( '' === $ident || '' === $pass ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your username/email and password.', 'wsp-elementor-product' ) ) );
		}

		$user_obj = is_email( $ident ) ? get_user_by( 'email', $ident ) : get_user_by( 'login', $ident );
		$creds    = array(
			'user_login'    => $user_obj ? $user_obj->user_login : $ident,
			'user_password' => $pass,
			'remember'      => $rem,
		);
		$signed = wp_signon( $creds, is_ssl() );
		if ( is_wp_error( $signed ) ) {
			if ( 'wsp_email_not_verified' === $signed->get_error_code() && $user_obj instanceof \WP_User ) {
				wp_send_json_error(
					array(
						'needs_verification' => true,
						'email'              => $user_obj->user_email,
						'message'            => $signed->get_error_message(),
					)
				);
			}
			wp_send_json_error( array( 'message' => __( 'Invalid username/email or password.', 'wsp-elementor-product' ) ) );
		}

		wp_send_json_success(
			array(
				'message'  => __( 'Signed in successfully! Redirecting...', 'wsp-elementor-product' ),
				'redirect' => self::resolve_redirect_target( 'login' ),
			)
		);
	}

	public static function ajax_password_register(): void {
		self::verify_frontend_nonce();
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_password_register'] ?? 'yes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Registration is currently disabled.', 'wsp-elementor-product' ) ), 403 );
		}
		if ( ! self::rate_limit_ok( 'pw_reg', 10 ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many registration attempts. Please try again later.', 'wsp-elementor-product' ) ), 429 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$name = sanitize_text_field( wp_unslash( (string) ( $_POST['full_name'] ?? '' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_phone = sanitize_text_field( wp_unslash( (string) ( $_POST['phone'] ?? '' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$pass = (string) wp_unslash( $_POST['password'] ?? '' );

		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'wsp-elementor-product' ) ) );
		}
		if ( email_exists( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'An account with this email already exists. Please sign in instead.', 'wsp-elementor-product' ) ) );
		}
		if ( strlen( $pass ) < 6 ) {
			wp_send_json_error( array( 'message' => __( 'Password must be at least 6 characters long.', 'wsp-elementor-product' ) ) );
		}
		$phone = '' !== $raw_phone ? self::normalize_phone( $raw_phone ) : '';
		if ( 'required' === ( $cfg['register_ask_phone'] ?? 'optional' ) && '' === $phone ) {
			wp_send_json_error( array( 'message' => __( 'Mobile phone number is required.', 'wsp-elementor-product' ) ) );
		}
		if ( 'yes' === ( $cfg['show_terms_checkbox'] ?? 'yes' ) && empty( $_POST['accept_terms'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			wp_send_json_error( array( 'message' => __( 'Please accept the Terms & Privacy Policy.', 'wsp-elementor-product' ) ) );
		}

		$user = self::create_customer_account( $email, $pass, $name, $phone, 'veltron_auth' );
		if ( is_wp_error( $user ) ) {
			wp_send_json_error( array( 'message' => $user->get_error_message() ) );
		}

		if ( 'yes' === ( $cfg['require_email_verification'] ?? 'no' ) ) {
			self::dispatch_email_verification( $user );
			wp_send_json_success(
				array(
					'needs_verification' => true,
					'email'              => $user->user_email,
					'message'            => __( 'Account created! Please check your email and enter the verification code or click the link.', 'wsp-elementor-product' ),
				)
			);
		}

		update_user_meta( $user->ID, self::META_VERIFIED, '1' );
		self::login_user_cleanly( $user, true );
		wp_send_json_success(
			array(
				'message'  => __( 'Welcome! Your account has been created.', 'wsp-elementor-product' ),
				'redirect' => self::resolve_redirect_target( 'register' ),
			)
		);
	}

	public static function ajax_send_otp(): void {
		self::verify_frontend_nonce();
		$cfg = self::get_config();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$channel = sanitize_key( wp_unslash( (string) ( $_POST['channel'] ?? 'sms' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_target = sanitize_text_field( wp_unslash( (string) ( $_POST['target'] ?? '' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cc = sanitize_text_field( wp_unslash( (string) ( $_POST['country_code'] ?? '' ) ) );

		if ( 'sms' === $channel ) {
			if ( ! self::is_sms_visible() ) {
				wp_send_json_error( array( 'message' => __( 'SMS sign-in is disabled or not configured.', 'wsp-elementor-product' ) ), 403 );
			}
			$target = self::normalize_phone( $raw_target, $cc );
			if ( strlen( preg_replace( '/\D/', '', $target ) ) < 8 ) {
				wp_send_json_error( array( 'message' => __( 'Please enter a valid mobile number.', 'wsp-elementor-product' ) ) );
			}
			$existing = self::find_user_by_phone( $target );
			if ( ! $existing && 'yes' !== ( $cfg['sms_allow_registration'] ?? 'yes' ) ) {
				wp_send_json_error( array( 'message' => __( 'No account is registered with this mobile number.', 'wsp-elementor-product' ) ) );
			}
		} elseif ( 'email' === $channel ) {
			if ( 'yes' !== ( $cfg['enable_email_otp'] ?? 'yes' ) ) {
				wp_send_json_error( array( 'message' => __( 'Email OTP sign-in is disabled.', 'wsp-elementor-product' ) ), 403 );
			}
			$target = sanitize_email( $raw_target );
			if ( ! is_email( $target ) ) {
				wp_send_json_error( array( 'message' => __( 'Please enter a valid email address.', 'wsp-elementor-product' ) ) );
			}
			$existing = get_user_by( 'email', $target );
		} else {
			wp_send_json_error( array( 'message' => __( 'Invalid OTP channel.', 'wsp-elementor-product' ) ) );
			return;
		}

		$tkey     = self::otp_transient_key( $channel, $target );
		$prev     = get_transient( $tkey );
		$cooldown = max( 20, min( 180, absint( $cfg['otp_resend_cooldown'] ?? 60 ) ) );
		if ( is_array( $prev ) && ! empty( $prev['last_sent'] ) && ( time() - (int) $prev['last_sent'] ) < $cooldown ) {
			$wait = $cooldown - ( time() - (int) $prev['last_sent'] );
			wp_send_json_error( array( 'message' => sprintf( __( 'Please wait %d seconds before requesting another code.', 'wsp-elementor-product' ), $wait ) ) );
		}
		if ( ! self::rate_limit_ok( 'otp_' . $channel . '_' . md5( $target ), 8 ) ) {
			wp_send_json_error( array( 'message' => __( 'Hourly verification limit reached. Please try again later.', 'wsp-elementor-product' ) ), 429 );
		}

		$len  = max( 4, min( 6, absint( $cfg['otp_length'] ?? 6 ) ) );
		$code = str_pad( (string) wp_rand( 0, (int) pow( 10, $len ) - 1 ), $len, '0', STR_PAD_LEFT );
		$ttl  = max( 2, min( 30, absint( $cfg['otp_ttl_minutes'] ?? 10 ) ) );

		if ( 'sms' === $channel ) {
			$res = self::send_otp_sms( $target, $code, self::current_lang() );
			if ( empty( $res['ok'] ) ) {
				wp_send_json_error( array( 'message' => __( 'SMS delivery failed: ', 'wsp-elementor-product' ) . (string) ( $res['message'] ?? '' ) ) );
			}
		} else {
			$sent = self::send_auth_email( $target, $code, '', 'otp', self::current_lang() );
			if ( ! $sent ) {
				wp_send_json_error( array( 'message' => __( 'Failed to send verification email. Please verify your site email/SMTP settings.', 'wsp-elementor-product' ) ) );
			}
		}

		set_transient(
			$tkey,
			array(
				'hash'      => wp_hash_password( $code ),
				'attempts'  => 0,
				'last_sent' => time(),
			),
			$ttl * MINUTE_IN_SECONDS
		);

		wp_send_json_success(
			array(
				'normalized_target' => $target,
				'masked_target'     => self::mask_target( $channel, $target ),
				'cooldown'          => $cooldown,
				'needs_profile'     => ( 'sms' === $channel && ! $existing && 'off' !== ( $cfg['sms_ask_name_on_register'] ?? 'optional' ) ),
				'message'           => __( 'Verification code sent!', 'wsp-elementor-product' ),
			)
		);
	}

	public static function ajax_verify_otp(): void {
		self::verify_frontend_nonce();
		$cfg = self::get_config();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$channel = sanitize_key( wp_unslash( (string) ( $_POST['channel'] ?? 'sms' ) ) );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$target = sanitize_text_field( wp_unslash( (string) ( $_POST['target'] ?? '' ) ) );
		if ( 'verify_email' === $channel && '' === $target && ! empty( $_POST['email'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$target = sanitize_email( wp_unslash( (string) $_POST['email'] ) );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$code = preg_replace( '/\D/', '', self::normalize_digits( wp_unslash( (string) ( $_POST['code'] ?? '' ) ) ) );

		if ( 'sms' === $channel ) {
			$target = self::normalize_phone( $target );
		} else {
			$target = sanitize_email( $target );
		}

		if ( '' === $target || '' === $code ) {
			wp_send_json_error( array( 'message' => __( 'Please enter the verification code.', 'wsp-elementor-product' ) ) );
		}

		$tkey = self::otp_transient_key( $channel, $target );
		$rec  = get_transient( $tkey );
		if ( ! is_array( $rec ) || empty( $rec['hash'] ) ) {
			wp_send_json_error( array( 'message' => __( 'Your verification code has expired. Please request a new one.', 'wsp-elementor-product' ) ) );
		}

		$attempts = (int) ( $rec['attempts'] ?? 0 );
		if ( $attempts >= 5 ) {
			delete_transient( $tkey );
			wp_send_json_error( array( 'message' => __( 'Too many incorrect attempts. Please request a new code.', 'wsp-elementor-product' ) ) );
		}

		if ( ! wp_check_password( $code, (string) $rec['hash'] ) ) {
			$rec['attempts'] = $attempts + 1;
			set_transient( $tkey, $rec, 10 * MINUTE_IN_SECONDS );
			wp_send_json_error( array( 'message' => __( 'Incorrect verification code. Please check and try again.', 'wsp-elementor-product' ) ) );
		}

		delete_transient( $tkey );

		if ( 'verify_email' === $channel ) {
			$user = get_user_by( 'email', $target );
			if ( ! $user instanceof \WP_User ) {
				wp_send_json_error( array( 'message' => __( 'Account not found.', 'wsp-elementor-product' ) ) );
			}
			update_user_meta( $user->ID, self::META_VERIFIED, '1' );
			delete_user_meta( $user->ID, self::META_VERIFY_HASH );
			delete_user_meta( $user->ID, self::META_VERIFY_EXP );
			self::login_user_cleanly( $user, true );
			wp_send_json_success(
				array(
					'message'  => __( 'Email verified! Signing you in...', 'wsp-elementor-product' ),
					'redirect' => self::resolve_redirect_target( 'register' ),
				)
			);
		}

		if ( 'sms' === $channel ) {
			$user   = self::find_user_by_phone( $target );
			$is_new = false;
			if ( ! $user ) {
				if ( 'yes' !== ( $cfg['sms_allow_registration'] ?? 'yes' ) ) {
					wp_send_json_error( array( 'message' => __( 'Account not found.', 'wsp-elementor-product' ) ) );
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$fname = sanitize_text_field( wp_unslash( (string) ( $_POST['full_name'] ?? '' ) ) );
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$uemail = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
				if ( 'required' === ( $cfg['sms_ask_name_on_register'] ?? 'optional' ) && '' === $fname ) {
					wp_send_json_error( array( 'message' => __( 'Please enter your full name to finish registering.', 'wsp-elementor-product' ) ) );
				}
				if ( '' !== $uemail && email_exists( $uemail ) ) {
					$uemail = '';
				}
				$res = self::create_customer_account( $uemail, '', $fname, $target, 'veltron_sms_otp' );
				if ( is_wp_error( $res ) ) {
					wp_send_json_error( array( 'message' => $res->get_error_message() ) );
				}
				$user   = $res;
				$is_new = true;
			}
			update_user_meta( $user->ID, self::META_PHONE, $target );
			if ( '' === (string) get_user_meta( $user->ID, 'billing_phone', true ) ) {
				update_user_meta( $user->ID, 'billing_phone', $target );
			}
			self::login_user_cleanly( $user, true );
			wp_send_json_success(
				array(
					'message'  => $is_new ? __( 'Account created & signed in!', 'wsp-elementor-product' ) : __( 'Signed in via SMS!', 'wsp-elementor-product' ),
					'redirect' => self::resolve_redirect_target( $is_new ? 'register' : 'login' ),
				)
			);
		}

		// Email OTP sign-in or auto-create.
		$user   = get_user_by( 'email', $target );
		$is_new = false;
		if ( ! $user ) {
			$res = self::create_customer_account( $target, '', '', '', 'veltron_email_otp' );
			if ( is_wp_error( $res ) ) {
				wp_send_json_error( array( 'message' => $res->get_error_message() ) );
			}
			$user   = $res;
			$is_new = true;
		}
		update_user_meta( $user->ID, self::META_VERIFIED, '1' );
		self::login_user_cleanly( $user, true );
		wp_send_json_success(
			array(
				'message'  => $is_new ? __( 'Account created & signed in!', 'wsp-elementor-product' ) : __( 'Signed in via email code!', 'wsp-elementor-product' ),
				'redirect' => self::resolve_redirect_target( $is_new ? 'register' : 'login' ),
			)
		);
	}

	public static function ajax_resend_verification(): void {
		self::verify_frontend_nonce();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Valid email required.', 'wsp-elementor-product' ) ) );
		}
		if ( ! self::rate_limit_ok( 'resend_ver_' . md5( $email ), 5 ) ) {
			wp_send_json_error( array( 'message' => __( 'Please wait before requesting another verification email.', 'wsp-elementor-product' ) ), 429 );
		}
		$user = get_user_by( 'email', $email );
		if ( $user instanceof \WP_User && '1' !== (string) get_user_meta( $user->ID, self::META_VERIFIED, true ) ) {
			self::dispatch_email_verification( $user );
		}
		wp_send_json_success( array( 'message' => __( 'If your account awaits verification, a fresh email has been sent.', 'wsp-elementor-product' ) ) );
	}

	public static function ajax_forgot_password(): void {
		self::verify_frontend_nonce();
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_password_reset'] ?? 'yes' ) ) {
			wp_send_json_error( array( 'message' => __( 'Password reset is disabled.', 'wsp-elementor-product' ) ), 403 );
		}
		if ( ! self::rate_limit_ok( 'forgot_pw', 8 ) ) {
			wp_send_json_error( array( 'message' => __( 'Too many reset requests. Please try again later.', 'wsp-elementor-product' ) ), 429 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$ident = sanitize_text_field( wp_unslash( (string) ( $_POST['ident'] ?? '' ) ) );
		if ( '' === $ident ) {
			wp_send_json_error( array( 'message' => __( 'Please enter your email or username.', 'wsp-elementor-product' ) ) );
		}
		$res = retrieve_password( $ident );
		if ( is_wp_error( $res ) ) {
			// Always avoid leaking user enumeration details on invalid input, unless WordPress mail failed.
			if ( 'retrieve_password_email_failure' === $res->get_error_code() ) {
				wp_send_json_error( array( 'message' => $res->get_error_message() ) );
			}
		}
		wp_send_json_success( array( 'message' => __( 'If that account exists, a password reset link has been sent to its email address.', 'wsp-elementor-product' ) ) );
	}

	/* =====================================================================
	 * GOOGLE OAUTH 2.0 CALLBACK, 1-CLICK EMAIL VERIFY & OPTIONAL WP-LOGIN
	 * ===================================================================== */

	public static function maybe_redirect_wp_login(): void {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['redirect_wp_login'] ?? 'no' ) || is_user_logged_in() ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$act = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : 'login';
		if ( in_array( $act, array( 'logout', 'lostpassword', 'retrievepassword', 'resetpass', 'rp', 'confirmaction' ), true ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_REQUEST['interim-login'] ) || isset( $_POST['log'] ) ) {
			return;
		}
		$target = self::get_primary_account_url();
		if ( '' !== $target && false === strpos( $target, 'wp-login.php' ) ) {
			wp_safe_redirect( $target );
			exit;
		}
	}

	public static function handle_public_callbacks(): void {
		// 1. One-click Email Verification callback.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['wsp_auth_verify_email'], $_GET['uid'], $_GET['token'] ) ) {
			$uid   = absint( $_GET['uid'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$token = sanitize_text_field( wp_unslash( (string) $_GET['token'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$user  = $uid > 0 ? get_user_by( 'id', $uid ) : null;
			$hash  = $user ? (string) get_user_meta( $uid, self::META_VERIFY_HASH, true ) : '';
			$exp   = $user ? (int) get_user_meta( $uid, self::META_VERIFY_EXP, true ) : 0;

			if ( $user instanceof \WP_User && '' !== $hash && $exp >= time() && wp_check_password( $token, $hash ) ) {
				update_user_meta( $uid, self::META_VERIFIED, '1' );
				delete_user_meta( $uid, self::META_VERIFY_HASH );
				delete_user_meta( $uid, self::META_VERIFY_EXP );
				self::login_user_cleanly( $user, true );
				wp_safe_redirect( add_query_arg( 'wsp_verified', '1', self::resolve_redirect_target( 'register' ) ) );
				exit;
			}
			wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( __( 'This email verification link is invalid or expired.', 'wsp-elementor-product' ) ), self::get_primary_account_url() ) );
			exit;
		}

		// 2. Live Google OAuth 2.0 launch endpoint (`/?wsp_auth_go=google`) — generates fresh state on click so page caches never break OAuth.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['wsp_auth_go'] ) && 'google' === sanitize_key( wp_unslash( (string) $_GET['wsp_auth_go'] ) ) ) {
			nocache_headers();
			$req_redir = isset( $_GET['redirect'] ) ? esc_url_raw( wp_unslash( (string) $_GET['redirect'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$auth_url  = self::get_google_auth_url( $req_redir );
			if ( '#' === $auth_url ) {
				$cfg_g   = self::get_config();
				$raw_cid = self::sanitize_google_cred( (string) ( $cfg_g['google_client_id'] ?? '' ) );
				$msg_g   = ( '' !== $raw_cid && ! self::is_valid_google_client_id( $raw_cid ) )
					? __( 'Google sign-in Client ID is invalid or incomplete (must end with .apps.googleusercontent.com). Please check Auth Studio -> Google OAuth settings.', 'wsp-elementor-product' )
					: __( 'Google sign-in is not configured.', 'wsp-elementor-product' );
				wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( $msg_g ), self::get_primary_account_url() ) );
				exit;
			}
			// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
			wp_redirect( $auth_url );
			exit;
		}

		// 3. Google OAuth 2.0 callback (`/?wsp_auth_cb=google`).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['wsp_auth_cb'] ) && 'google' === sanitize_key( wp_unslash( (string) $_GET['wsp_auth_cb'] ) ) ) {
			nocache_headers();
			self::process_google_callback();
		}
	}

	private static function process_google_callback(): void {
		$cfg           = self::get_config();
		$client_id     = self::sanitize_google_cred( (string) ( $cfg['google_client_id'] ?? '' ) );
		$client_secret = self::sanitize_google_cred( (string) ( $cfg['google_client_secret'] ?? '' ) );
		$fallback_url  = self::get_primary_account_url();

		if ( 'yes' !== ( $cfg['enable_google_auth'] ?? 'yes' ) || '' === $client_id || '' === $client_secret ) {
			wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( __( 'Google sign-in is not configured.', 'wsp-elementor-product' ) ), $fallback_url ) );
			exit;
		}

		// Surface explicit Google OAuth error details if Google returned `error=...` (e.g. Testing app access_denied).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! empty( $_GET['error'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$g_err  = sanitize_text_field( wp_unslash( (string) $_GET['error'] ) );
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$g_desc = isset( $_GET['error_description'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['error_description'] ) ) : '';
			$msg    = ( 'access_denied' === $g_err )
				? __( 'Google blocked sign-in for this account (if your Google Cloud OAuth Consent Screen is in Testing mode, publish the app or add this email under Test Users).', 'wsp-elementor-product' )
				: ( '' !== $g_desc ? $g_desc : __( 'Google authorization canceled or expired.', 'wsp-elementor-product' ) );
			wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( $msg ), $fallback_url ) );
			exit;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$code = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['state'] ) ) : '';
		$saved_state = '' !== $state ? get_transient( 'wsp_auth_gstate_' . $state ) : false;
		if ( '' !== $state ) {
			delete_transient( 'wsp_auth_gstate_' . $state );
		}

		if ( '' === $code || ! is_array( $saved_state ) ) {
			wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( __( 'Google authorization session expired (please try clicking Continue with Google again).', 'wsp-elementor-product' ) ), $fallback_url ) );
			exit;
		}

		$tok_resp = wp_remote_post(
			'https://oauth2.googleapis.com/token',
			array(
				'timeout' => 15,
				'body'    => array(
					'code'          => $code,
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'redirect_uri'  => self::get_google_redirect_uri(),
					'grant_type'    => 'authorization_code',
				),
			)
		);
		$tok_body = is_wp_error( $tok_resp ) ? array() : json_decode( (string) wp_remote_retrieve_body( $tok_resp ), true );
		$access   = is_array( $tok_body ) ? (string) ( $tok_body['access_token'] ?? '' ) : '';
		if ( '' === $access ) {
			$g_tok_err = is_array( $tok_body ) ? (string) ( $tok_body['error_description'] ?? ( $tok_body['error'] ?? '' ) ) : '';
			$err_msg   = '' !== $g_tok_err
				? __( 'Google token error: ', 'wsp-elementor-product' ) . sanitize_text_field( $g_tok_err )
				: __( 'Could not exchange Google authorization token.', 'wsp-elementor-product' );
			wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( $err_msg ), $fallback_url ) );
			exit;
		}

		$info_resp = wp_remote_get(
			'https://www.googleapis.com/oauth2/v3/userinfo',
			array(
				'timeout' => 15,
				'headers' => array( 'Authorization' => 'Bearer ' . $access ),
			)
		);
		$info        = is_wp_error( $info_resp ) ? array() : json_decode( (string) wp_remote_retrieve_body( $info_resp ), true );
		$is_verified = is_array( $info ) && ( ! empty( $info['email_verified'] ) || ! empty( $info['verified_email'] ) );
		if ( ! is_array( $info ) || empty( $info['email'] ) || ! $is_verified ) {
			wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( __( 'Google did not provide a verified email address.', 'wsp-elementor-product' ) ), $fallback_url ) );
			exit;
		}

		$email = sanitize_email( (string) $info['email'] );
		$name  = sanitize_text_field( (string) ( $info['name'] ?? '' ) );
		$sub   = sanitize_text_field( (string) ( $info['sub'] ?? '' ) );

		$user = get_user_by( 'email', $email );
		if ( ! $user ) {
			$res = self::create_customer_account( $email, '', $name, '', 'veltron_google' );
			if ( is_wp_error( $res ) ) {
				wp_safe_redirect( add_query_arg( 'wsp_auth_msg', rawurlencode( $res->get_error_message() ), $fallback_url ) );
				exit;
			}
			$user = $res;
		}
		update_user_meta( $user->ID, self::META_VERIFIED, '1' );
		if ( '' !== $sub ) {
			update_user_meta( $user->ID, self::META_GOOGLE_SUB, $sub );
		}

		self::login_user_cleanly( $user, true );
		$dest = ! empty( $saved_state['redirect'] ) ? wp_validate_redirect( (string) $saved_state['redirect'], $fallback_url ) : $fallback_url;
		wp_safe_redirect( $dest );
		exit;
	}

	/* =====================================================================
	 * ADMIN MENU COMPATIBILITY, SAVE, PAGE CREATION & LIVE TESTS
	 * ===================================================================== */

	public static function register_redirect_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// Hidden compatibility slug forwarding cleanly into Account & Auth Builder -> Login & Auth tab.
		add_submenu_page(
			null,
			__( 'Login & Auth Studio — Veltron Commerce', 'wsp-elementor-product' ),
			__( 'Login & Auth Studio', 'wsp-elementor-product' ),
			current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options',
			self::MENU_SLUG,
			array( __CLASS__, 'render_standalone_redirect' )
		);
	}

	public static function render_standalone_redirect(): void {
		if ( class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) ) {
			$_GET['tab'] = 'auth'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			Account_Dashboard::render_admin_page();
		}
	}

	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$cur = self::get_config();
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$in  = isset( $_POST['wsp_auth'] ) && is_array( $_POST['wsp_auth'] ) ? wp_unslash( $_POST['wsp_auth'] ) : array();

		$bools = array(
			'enabled',
			'replace_wc_myaccount_login',
			'suppress_theme_login_layout',
			'redirect_wp_login',
			'enable_password_login',
			'enable_password_register',
			'enable_password_reset',
			'enable_sms_auth',
			'sms_auto_hide_unconfigured',
			'enable_email_otp',
			'require_email_verification',
			'enable_google_auth',
			'sms_allow_registration',
			'show_country_selector',
			'register_ask_name',
			'show_terms_checkbox',
			'enable_honeypot',
			'sms_use_pattern',
			'show_showcase_panel',
			'enforce_global',
		);
		foreach ( $bools as $bk ) {
			$cur[ $bk ] = ! empty( $in[ $bk ] ) ? 'yes' : 'no';
		}

		$cur['theme_header_integration'] = in_array( $in['theme_header_integration'] ?? '', array( 'smart_modal', 'redirect_page', 'keep_theme_drawer' ), true ) ? (string) $in['theme_header_integration'] : 'smart_modal';
		$cur['dedicated_page_id']        = absint( $in['dedicated_page_id'] ?? 0 );

		foreach ( array( 'login', 'register', 'logout' ) as $rk ) {
			$cur[ 'redirect_after_' . $rk ]        = sanitize_key( (string) ( $in[ 'redirect_after_' . $rk ] ?? 'myaccount' ) );
			$cur[ 'redirect_after_' . $rk . '_url' ] = esc_url_raw( (string) ( $in[ 'redirect_after_' . $rk . '_url' ] ?? '' ) );
		}

		$cur['default_tab']              = in_array( $in['default_tab'] ?? '', array( 'auto', 'login', 'register', 'sms_otp', 'email_otp' ), true ) ? (string) $in['default_tab'] : 'auto';
		$cur['otp_length']               = max( 4, min( 6, absint( $in['otp_length'] ?? 6 ) ) );
		$cur['otp_ttl_minutes']          = max( 2, min( 30, absint( $in['otp_ttl_minutes'] ?? 10 ) ) );
		$cur['otp_resend_cooldown']      = max( 20, min( 180, absint( $in['otp_resend_cooldown'] ?? 60 ) ) );
		$cur['sms_ask_name_on_register'] = in_array( $in['sms_ask_name_on_register'] ?? '', array( 'off', 'optional', 'required' ), true ) ? (string) $in['sms_ask_name_on_register'] : 'optional';
		$cur['default_country_code']     = sanitize_text_field( (string) ( $in['default_country_code'] ?? '+98' ) );
		$cur['register_ask_phone']       = in_array( $in['register_ask_phone'] ?? '', array( 'no', 'optional', 'required' ), true ) ? (string) $in['register_ask_phone'] : 'optional';

		$cur['sms_mode']         = in_array( $in['sms_mode'] ?? '', array( 'inherit_notifications', 'custom' ), true ) ? (string) $in['sms_mode'] : 'inherit_notifications';
		$cur['sms_pattern_code'] = sanitize_text_field( (string) ( $in['sms_pattern_code'] ?? '' ) );
		$cur['sms_pattern_var']  = sanitize_text_field( (string) ( $in['sms_pattern_var'] ?? 'code' ) );
		$cur['sms_driver']       = sanitize_key( (string) ( $in['sms_driver'] ?? 'auto_plugin' ) );
		$cur['sms_api_key']      = sanitize_text_field( (string) ( $in['sms_api_key'] ?? '' ) );
		$cur['sms_sender']       = sanitize_text_field( (string) ( $in['sms_sender'] ?? '' ) );
		$cur['sms_username']     = sanitize_text_field( (string) ( $in['sms_username'] ?? '' ) );
		$cur['sms_password']     = sanitize_text_field( (string) ( $in['sms_password'] ?? '' ) );
		$cur['sms_twilio_sid']   = sanitize_text_field( (string) ( $in['sms_twilio_sid'] ?? '' ) );
		$cur['sms_twilio_token'] = sanitize_text_field( (string) ( $in['sms_twilio_token'] ?? '' ) );
		$cur['sms_webhook_url']  = esc_url_raw( (string) ( $in['sms_webhook_url'] ?? '' ) );

		$cur['google_client_id']     = self::sanitize_google_cred( sanitize_text_field( (string) ( $in['google_client_id'] ?? '' ) ) );
		$cur['google_client_secret'] = self::sanitize_google_cred( sanitize_text_field( (string) ( $in['google_client_secret'] ?? '' ) ) );
		$cur['google_button_theme']  = in_array( $in['google_button_theme'] ?? '', array( 'outline_light', 'filled_dark', 'gold_accent' ), true ) ? (string) $in['google_button_theme'] : 'outline_light';

		$cur['preset']            = in_array( $in['preset'] ?? '', array( 'atelier_split', 'noir_card', 'glass_minimal', 'editorial_tabs' ), true ) ? (string) $in['preset'] : 'atelier_split';
		$cur['accent_color']      = sanitize_hex_color( (string) ( $in['accent_color'] ?? '#b8860b' ) ) ?: '#b8860b';
		$cur['ink_color']         = sanitize_hex_color( (string) ( $in['ink_color'] ?? '#1c1917' ) ) ?: '#1c1917';
		$cur['surface_bg']        = sanitize_hex_color( (string) ( $in['surface_bg'] ?? '#ffffff' ) ) ?: '#ffffff';
		$cur['card_radius']       = max( 0, min( 40, absint( $in['card_radius'] ?? 20 ) ) );
		$cur['showcase_bg_image'] = esc_url_raw( (string) ( $in['showcase_bg_image'] ?? '' ) );

		if ( isset( $in['copy'] ) && is_array( $in['copy'] ) ) {
			$clean_copy = array();
			foreach ( $in['copy'] as $lc => $fields ) {
				$lc = sanitize_key( (string) $lc );
				if ( '' === $lc || ! is_array( $fields ) ) {
					continue;
				}
				foreach ( $fields as $fk => $fv ) {
					$clean_copy[ $lc ][ sanitize_key( (string) $fk ) ] = sanitize_text_field( (string) $fv );
				}
			}
			$cur['copy'] = $clean_copy;
		}

		self::save_config( $cur );

		// Sync with Admin Hub module toggle.
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$hub = get_option( Admin_Hub::OPTION_KEY, array() );
			if ( ! is_array( $hub ) ) {
				$hub = array();
			}
			$hub['features']['auth_studio'] = ( 'yes' === $cur['enabled'] );
			update_option( Admin_Hub::OPTION_KEY, $hub, false );
		}

		$subtab = sanitize_key( (string) ( $_POST['subtab'] ?? 'general' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => 'wsp-account-dashboard',
					'tab'            => 'auth',
					'sub'            => $subtab,
					'wsp_auth_saved' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Create a dedicated WordPress/Elementor Login & Register page (plus Polylang translations if active).
	 */
	public static function handle_create_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_CREATE_PG );

		$cfg = self::get_config();
		$pid = absint( $cfg['dedicated_page_id'] ?? 0 );
		if ( $pid <= 0 || ! get_post( $pid ) || 'trash' === get_post_status( $pid ) ) {
			$pid = (int) wp_insert_post(
				array(
					'post_type'    => 'page',
					'post_status'  => 'publish',
					'post_title'   => __( 'Sign In & Register', 'wsp-elementor-product' ),
					'post_name'    => 'sign-in',
					'post_content' => '[veltron_auth]',
				)
			);
		}
		if ( $pid > 0 ) {
			if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) && Storefront_Builder::is_elementor_active() ) {
				$el_data = array(
					array(
						'id'       => 'wsp-auth-sec-' . wp_rand( 100, 999 ),
						'elType'   => 'section',
						'settings' => array( 'layout' => 'boxed' ),
						'elements' => array(
							array(
								'id'       => 'wsp-auth-col-' . wp_rand( 100, 999 ),
								'elType'   => 'column',
								'settings' => array( '_column_size' => 100 ),
								'elements' => array(
									array(
										'id'         => 'wsp-auth-wid-' . wp_rand( 100, 999 ),
										'elType'     => 'widget',
										'widgetType' => 'wsp_auth_studio',
										'settings'   => array( 'preset' => 'global' ),
									),
								),
							),
						),
					),
				);
				update_post_meta( $pid, '_elementor_edit_mode', 'builder' );
				update_post_meta( $pid, '_elementor_template_type', 'wp-page' );
				update_post_meta( $pid, '_wp_page_template', 'elementor_header_footer' );
				update_post_meta( $pid, '_elementor_data', wp_slash( (string) wp_json_encode( $el_data ) ) );
				update_post_meta( $pid, self::BUILT_META_KEY, '1' );
			}
			$cfg['dedicated_page_id'] = $pid;
			self::save_config( $cfg );
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'wsp-account-dashboard',
					'tab'              => 'auth',
					'sub'              => 'widgets',
					'wsp_auth_pg_made' => '1',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	public static function ajax_admin_test_sms(): void {
		check_ajax_referer( self::NONCE_SAVE, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$phone = sanitize_text_field( wp_unslash( (string) ( $_POST['phone'] ?? '' ) ) );
		if ( '' === $phone ) {
			wp_send_json_error( array( 'message' => __( 'Enter a mobile number to test.', 'wsp-elementor-product' ) ) );
		}
		$res = self::send_otp_sms( $phone, '482910', self::current_lang() );
		if ( ! empty( $res['ok'] ) ) {
			wp_send_json_success( array( 'message' => __( 'Test OTP SMS sent! ', 'wsp-elementor-product' ) . (string) $res['message'] ) );
		}
		wp_send_json_error( array( 'message' => (string) ( $res['message'] ?? __( 'SMS dispatch failed.', 'wsp-elementor-product' ) ) ) );
	}

	public static function ajax_admin_test_email(): void {
		check_ajax_referer( self::NONCE_SAVE, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'wsp-elementor-product' ) ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid email address.', 'wsp-elementor-product' ) ) );
		}
		$ok = self::send_auth_email( $email, '482910', home_url( '/' ), 'verify', self::current_lang() );
		if ( $ok ) {
			wp_send_json_success( array( 'message' => __( 'Test verification email dispatched via WordPress wp_mail().', 'wsp-elementor-product' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'wp_mail() returned false. Check your SMTP plugin settings.', 'wsp-elementor-product' ) ) );
	}

	/* =====================================================================
	 * ADMIN STUDIO PANEL (EMBEDDED INSIDE ACCOUNT & AUTH BUILDER)
	 * ===================================================================== */

	/**
	 * Render complete Auth Studio management workspace inside Account Builder (`tab=auth`).
	 */
	public static function render_admin_panel(): void {
		$cfg        = self::get_config();
		$sub        = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( (string) $_GET['sub'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $sub, array( 'general', 'methods', 'sms', 'design', 'widgets' ), true ) ) {
			$sub = 'general';
		}
		$sms_status = self::detect_sms_gateway_status();
		$google_ok  = self::is_google_visible();
		$env_theme  = class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ? Environment_Detector::get_theme_info() : array();
		$theme_lbl  = (string) ( $env_theme['name'] ?? wp_get_theme()->get( 'Name' ) );
		$ded_id     = absint( $cfg['dedicated_page_id'] ?? 0 );
		$ded_ok     = $ded_id > 0 && 'publish' === get_post_status( $ded_id );
		$ajax_nonce = wp_create_nonce( self::NONCE_SAVE );
		$langs      = array( 'fa' => 'فارسی (FA)', 'en' => 'English (EN)', 'de' => 'Deutsch (DE)', 'fr' => 'Français (FR)' );
		?>
		<?php if ( isset( $_GET['wsp_auth_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Auth Studio settings saved and synced.', 'wsp-elementor-product' ); ?></div>
		<?php endif; ?>
		<?php if ( isset( $_GET['wsp_auth_pg_made'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
			<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Dedicated Login & Registration page created and ready for Elementor!', 'wsp-elementor-product' ); ?></div>
		<?php endif; ?>

		<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));margin-bottom:16px;">
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Active Theme Compatibility', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-hub-kpi-val" style="font-size:15px;"><?php echo esc_html( $theme_lbl ); ?></strong>
				<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Theme-agnostic smart takeover & modal', 'wsp-elementor-product' ); ?></span>
			</div>
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'SMS OTP Gateway', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-hub-kpi-val" style="font-size:14px;color:<?php echo ! empty( $sms_status['ready'] ) ? '#047857' : '#b45309'; ?>;">
					<?php echo ! empty( $sms_status['ready'] ) ? esc_html__( 'Connected ✓', 'wsp-elementor-product' ) : esc_html__( 'Setup Needed', 'wsp-elementor-product' ); ?>
				</strong>
				<span class="wsp-hub-kpi-sub"><?php echo esc_html( $sms_status['label'] ); ?></span>
			</div>
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Google Sign-In & Email OTP', 'wsp-elementor-product' ); ?></span>
				<?php
				$raw_cid_kpi   = self::sanitize_google_cred( (string) ( $cfg['google_client_id'] ?? '' ) );
				$bad_cid_kpi   = '' !== $raw_cid_kpi && ! self::is_valid_google_client_id( $raw_cid_kpi );
				$kpi_g_color   = $bad_cid_kpi ? '#b91c1c' : ( $google_ok ? '#047857' : '#334155' );
				?>
				<strong class="wsp-hub-kpi-val" style="font-size:14px;color:<?php echo esc_attr( $kpi_g_color ); ?>;">
					<?php
					if ( $bad_cid_kpi ) {
						esc_html_e( 'Google Client ID Invalid ⚠', 'wsp-elementor-product' );
					} elseif ( $google_ok ) {
						esc_html_e( 'Google ON · Email ON', 'wsp-elementor-product' );
					} else {
						esc_html_e( 'Email OTP ON · Google Keys Empty', 'wsp-elementor-product' );
					}
					?>
				</strong>
				<span class="wsp-hub-kpi-sub">
					<?php
					echo $bad_cid_kpi
						? esc_html__( 'Must end with .apps.googleusercontent.com (open Tab 2)', 'wsp-elementor-product' )
						: ( 'yes' === ( $cfg['require_email_verification'] ?? 'no' ) ? esc_html__( 'Email verification required on signup', 'wsp-elementor-product' ) : esc_html__( 'Instant signup (email verify optional)', 'wsp-elementor-product' ) );
					?>
				</span>
			</div>
			<div class="wsp-hub-kpi">
				<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Elementor Widget & Shortcodes', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-hub-kpi-val" style="font-size:14px;"><code>wsp_auth_studio</code></strong>
				<span class="wsp-hub-kpi-sub"><code>[veltron_auth]</code> · <code>[veltron_auth_trigger]</code></span>
			</div>
		</div>

		<div class="wsp-builder-tabs" style="margin-bottom:18px;">
			<?php
			$subtabs = array(
				'general' => __( '1. Smart Takeover & Redirects', 'wsp-elementor-product' ),
				'methods' => __( '2. Auth Methods (SMS, Email, Verify, Google)', 'wsp-elementor-product' ),
				'sms'     => __( '3. SMS Gateway, Pattern & Live Tests', 'wsp-elementor-product' ),
				'design'  => __( '4. Visual Presets & Multilingual Copy', 'wsp-elementor-product' ),
				'widgets' => __( '5. Dedicated Page, Widgets & Shortcodes', 'wsp-elementor-product' ),
			);
			foreach ( $subtabs as $sk => $slbl ) :
				$surl = add_query_arg( array( 'page' => 'wsp-account-dashboard', 'tab' => 'auth', 'sub' => $sk ), admin_url( 'admin.php' ) );
				?>
				<a class="wsp-builder-tab <?php echo $sub === $sk ? 'is-active' : ''; ?>" href="<?php echo esc_url( $surl ); ?>"><?php echo esc_html( $slbl ); ?></a>
			<?php endforeach; ?>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-auth-admin-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
			<input type="hidden" name="subtab" id="wsp-auth-active-sub" value="<?php echo esc_attr( $sub ); ?>" />
			<?php wp_nonce_field( self::NONCE_SAVE ); ?>

			<!-- SUB-TAB 1: GENERAL & SMART THEME INTEGRATION -->
			<div data-wsp-auth-sub="general" <?php echo 'general' !== $sub ? 'hidden' : ''; ?>>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Master Auth Studio Switch & Automatic Replacement', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Automatically replaces the default WooCommerce & active theme guest login screen out of the box without depending on any specific theme.', 'wsp-elementor-product' ); ?></p>
						</div>
						<label class="wsp-toggle">
							<input type="checkbox" name="wsp_auth[enabled]" value="1" <?php checked( 'yes', $cfg['enabled'] ?? 'yes' ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>
					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Replace WooCommerce Guest My Account Login Screen', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Automatically replaces `myaccount/form-login.php` & guest Account widgets across every theme and language.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[replace_wc_myaccount_login]" value="1" <?php checked( 'yes', $cfg['replace_wc_myaccount_login'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Prevent Competing Theme Login Templates on My Account', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Prevents theme login-register layout builders from duplicating forms over Auth Studio.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[suppress_theme_login_layout]" value="1" <?php checked( 'yes', $cfg['suppress_theme_login_layout'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Redirect Default WordPress `/wp-login.php` to Storefront Auth', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Optional: redirects standard guest wp-login visits while preserving password-reset and logout links.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[redirect_wp_login]" value="1" <?php checked( 'yes', $cfg['redirect_wp_login'] ?? 'no' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Built-In Anti-Bot Honeypot Protection', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Zero-friction bot shield plus hourly rate-limiting without third-party CAPTCHA clutter.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enable_honeypot]" value="1" <?php checked( 'yes', $cfg['enable_honeypot'] ?? 'yes' ); ?> />
						</label>
					</div>

					<div class="wsp-hub-form-grid" style="margin-top:16px;">
						<div class="wsp-hub-field">
							<label for="wsp_auth_header_mode"><?php esc_html_e( 'Active Theme Header Login Icon Behavior', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_auth_header_mode" name="wsp_auth[theme_header_integration]">
								<option value="smart_modal" <?php selected( $cfg['theme_header_integration'] ?? 'smart_modal', 'smart_modal' ); ?>><?php esc_html_e( 'Smart Modal Bridge (Keep theme header icon & open Auth Studio popup)', 'wsp-elementor-product' ); ?></option>
								<option value="redirect_page" <?php selected( $cfg['theme_header_integration'] ?? 'smart_modal', 'redirect_page' ); ?>><?php esc_html_e( 'Direct Page Link (Disable theme drawer & open My Account / Auth page)', 'wsp-elementor-product' ); ?></option>
								<option value="keep_theme_drawer" <?php selected( $cfg['theme_header_integration'] ?? 'smart_modal', 'keep_theme_drawer' ); ?>><?php esc_html_e( 'Keep Theme Header Drawer Untouched (Replace Login Page Only)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_auth_red_login"><?php esc_html_e( 'Redirect After Sign In', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_auth_red_login" name="wsp_auth[redirect_after_login]">
								<option value="same_or_account" <?php selected( $cfg['redirect_after_login'] ?? 'same_or_account', 'same_or_account' ); ?>><?php esc_html_e( 'Stay on Current Page / My Account (Smart)', 'wsp-elementor-product' ); ?></option>
								<option value="myaccount" <?php selected( $cfg['redirect_after_login'] ?? 'same_or_account', 'myaccount' ); ?>><?php esc_html_e( 'My Account Dashboard', 'wsp-elementor-product' ); ?></option>
								<option value="shop" <?php selected( $cfg['redirect_after_login'] ?? 'same_or_account', 'shop' ); ?>><?php esc_html_e( 'Shop Page', 'wsp-elementor-product' ); ?></option>
								<option value="home" <?php selected( $cfg['redirect_after_login'] ?? 'same_or_account', 'home' ); ?>><?php esc_html_e( 'Homepage', 'wsp-elementor-product' ); ?></option>
								<option value="custom" <?php selected( $cfg['redirect_after_login'] ?? 'same_or_account', 'custom' ); ?>><?php esc_html_e( 'Custom URL', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_auth_red_reg"><?php esc_html_e( 'Redirect After Registration', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_auth_red_reg" name="wsp_auth[redirect_after_register]">
								<option value="myaccount" <?php selected( $cfg['redirect_after_register'] ?? 'myaccount', 'myaccount' ); ?>><?php esc_html_e( 'My Account Dashboard', 'wsp-elementor-product' ); ?></option>
								<option value="same_or_account" <?php selected( $cfg['redirect_after_register'] ?? 'myaccount', 'same_or_account' ); ?>><?php esc_html_e( 'Stay on Current Page / My Account', 'wsp-elementor-product' ); ?></option>
								<option value="shop" <?php selected( $cfg['redirect_after_register'] ?? 'myaccount', 'shop' ); ?>><?php esc_html_e( 'Shop Page', 'wsp-elementor-product' ); ?></option>
								<option value="home" <?php selected( $cfg['redirect_after_register'] ?? 'myaccount', 'home' ); ?>><?php esc_html_e( 'Homepage', 'wsp-elementor-product' ); ?></option>
								<option value="custom" <?php selected( $cfg['redirect_after_register'] ?? 'myaccount', 'custom' ); ?>><?php esc_html_e( 'Custom URL', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_auth_red_out"><?php esc_html_e( 'Redirect After Sign Out', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_auth_red_out" name="wsp_auth[redirect_after_logout]">
								<option value="home" <?php selected( $cfg['redirect_after_logout'] ?? 'home', 'home' ); ?>><?php esc_html_e( 'Homepage', 'wsp-elementor-product' ); ?></option>
								<option value="myaccount" <?php selected( $cfg['redirect_after_logout'] ?? 'home', 'myaccount' ); ?>><?php esc_html_e( 'My Account / Login Page', 'wsp-elementor-product' ); ?></option>
								<option value="shop" <?php selected( $cfg['redirect_after_logout'] ?? 'home', 'shop' ); ?>><?php esc_html_e( 'Shop Page', 'wsp-elementor-product' ); ?></option>
								<option value="custom" <?php selected( $cfg['redirect_after_logout'] ?? 'home', 'custom' ); ?>><?php esc_html_e( 'Custom URL', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
					</div>
				</section>
			</div>

			<!-- SUB-TAB 2: AUTH METHODS & INDEPENDENT TOGGLES -->
			<div data-wsp-auth-sub="methods" <?php echo 'methods' !== $sub ? 'hidden' : ''; ?>>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Authentication Methods — Independent On/Off Toggles', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Enable or disable any login, registration, SMS OTP, Email OTP, Email Verification, or Google Sign-In flow independently.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Password Sign-In (Email / Username)', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Standard email/username + password login tab.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enable_password_login]" value="1" <?php checked( 'yes', $cfg['enable_password_login'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Email & Password Registration', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Account creation tab with strength meter & phone field.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enable_password_register]" value="1" <?php checked( 'yes', $cfg['enable_password_register'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Inline AJAX Password Reset', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Send reset email directly inside the form without wp-login.php.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enable_password_reset]" value="1" <?php checked( 'yes', $cfg['enable_password_reset'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row" style="background:#f0fdf4;border-color:#bbf7d0;">
							<span>
								<strong><?php esc_html_e( 'SMS OTP Login & Registration', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Passwordless mobile code login & registration.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enable_sms_auth]" value="1" <?php checked( 'yes', $cfg['enable_sms_auth'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Smart Auto-Hide SMS Tab Until Gateway Ready', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Prevents broken SMS buttons until an SMS plugin or API key is configured.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[sms_auto_hide_unconfigured]" value="1" <?php checked( 'yes', $cfg['sms_auto_hide_unconfigured'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row" style="background:#eff6ff;border-color:#bfdbfe;">
							<span>
								<strong><?php esc_html_e( 'Passwordless Email OTP Sign-In', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Sign in or create account instantly with a 6-digit email code.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enable_email_otp]" value="1" <?php checked( 'yes', $cfg['enable_email_otp'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row" style="background:#fffbeb;border-color:#fde68a;">
							<span>
								<strong><?php esc_html_e( 'Require Email Verification on New Signups', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Sends 1-click verification link + 6-digit code before first login.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[require_email_verification]" value="1" <?php checked( 'yes', $cfg['require_email_verification'] ?? 'no' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Google Sign-In (OAuth 2.0)', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Shows "Continue with Google" once Client ID & Secret are entered below.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enable_google_auth]" value="1" <?php checked( 'yes', $cfg['enable_google_auth'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Allow New Account Creation via SMS OTP', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'When OFF, only users with an existing phone number can sign in via SMS.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[sms_allow_registration]" value="1" <?php checked( 'yes', $cfg['sms_allow_registration'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Show Country Dialing Code Selector', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Lets shoppers choose international country codes on SMS login.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[show_country_selector]" value="1" <?php checked( 'yes', $cfg['show_country_selector'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Ask Full Name on Email Registration', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Saves First & Last Name onto WooCommerce customer profile.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[register_ask_name]" value="1" <?php checked( 'yes', $cfg['register_ask_name'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Show Terms & Privacy Policy Checkbox', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Automatically links to your site Privacy Policy page.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[show_terms_checkbox]" value="1" <?php checked( 'yes', $cfg['show_terms_checkbox'] ?? 'yes' ); ?> />
						</label>
					</div>

					<div class="wsp-hub-form-grid" style="margin-top:16px;">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Default Active Tab', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[default_tab]">
								<option value="auto" <?php selected( $cfg['default_tab'] ?? 'auto', 'auto' ); ?>><?php esc_html_e( 'Smart Auto (First Enabled Method)', 'wsp-elementor-product' ); ?></option>
								<option value="login" <?php selected( $cfg['default_tab'] ?? 'auto', 'login' ); ?>><?php esc_html_e( 'Password Sign-In', 'wsp-elementor-product' ); ?></option>
								<option value="register" <?php selected( $cfg['default_tab'] ?? 'auto', 'register' ); ?>><?php esc_html_e( 'Register', 'wsp-elementor-product' ); ?></option>
								<option value="sms_otp" <?php selected( $cfg['default_tab'] ?? 'auto', 'sms_otp' ); ?>><?php esc_html_e( 'SMS OTP Code', 'wsp-elementor-product' ); ?></option>
								<option value="email_otp" <?php selected( $cfg['default_tab'] ?? 'auto', 'email_otp' ); ?>><?php esc_html_e( 'Email OTP Code', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'OTP Digit Length', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[otp_length]">
								<option value="4" <?php selected( (int) ( $cfg['otp_length'] ?? 6 ), 4 ); ?>>4 <?php esc_html_e( 'Digits', 'wsp-elementor-product' ); ?></option>
								<option value="5" <?php selected( (int) ( $cfg['otp_length'] ?? 6 ), 5 ); ?>>5 <?php esc_html_e( 'Digits', 'wsp-elementor-product' ); ?></option>
								<option value="6" <?php selected( (int) ( $cfg['otp_length'] ?? 6 ), 6 ); ?>>6 <?php esc_html_e( 'Digits (Recommended)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Default Country Code', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[default_country_code]" value="<?php echo esc_attr( (string) ( $cfg['default_country_code'] ?? '+98' ) ); ?>" placeholder="+98" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Resend Cooldown (Seconds)', 'wsp-elementor-product' ); ?></label>
							<input type="number" min="20" max="180" name="wsp_auth[otp_resend_cooldown]" value="<?php echo absint( $cfg['otp_resend_cooldown'] ?? 60 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Mobile Field on Email Registration', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[register_ask_phone]">
								<option value="no" <?php selected( $cfg['register_ask_phone'] ?? 'optional', 'no' ); ?>><?php esc_html_e( 'Hidden', 'wsp-elementor-product' ); ?></option>
								<option value="optional" <?php selected( $cfg['register_ask_phone'] ?? 'optional', 'optional' ); ?>><?php esc_html_e( 'Optional', 'wsp-elementor-product' ); ?></option>
								<option value="required" <?php selected( $cfg['register_ask_phone'] ?? 'optional', 'required' ); ?>><?php esc_html_e( 'Required', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Profile Completion on New SMS Signup', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[sms_ask_name_on_register]">
								<option value="off" <?php selected( $cfg['sms_ask_name_on_register'] ?? 'optional', 'off' ); ?>><?php esc_html_e( 'Instant Signup (Ask Nothing Extra)', 'wsp-elementor-product' ); ?></option>
								<option value="optional" <?php selected( $cfg['sms_ask_name_on_register'] ?? 'optional', 'optional' ); ?>><?php esc_html_e( 'Optional Name & Email', 'wsp-elementor-product' ); ?></option>
								<option value="required" <?php selected( $cfg['sms_ask_name_on_register'] ?? 'optional', 'required' ); ?>><?php esc_html_e( 'Require Name', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Google OAuth 2.0 Credentials', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Paste your Google Cloud OAuth 2.0 Client ID & Secret and copy the Authorized Redirect URI below into Google Cloud Console.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div style="padding:12px 14px;background:#f8fafc;border:1px solid #cbd5e1;border-radius:10px;margin-bottom:14px;">
						<strong style="font-size:12px;display:block;margin-bottom:6px;"><?php esc_html_e( 'Authorized Redirect URI (copy into Google Cloud Console -> Google Auth Platform -> Clients -> Authorized redirect URIs):', 'wsp-elementor-product' ); ?></strong>
						<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">
							<code id="wsp-auth-redirect-uri-code" dir="ltr" style="user-select:all;font-size:13px;padding:4px 8px;background:#fff;border:1px solid #e2e8f0;border-radius:6px;"><?php echo esc_html( self::get_google_redirect_uri() ); ?></code>
							<button type="button" class="button button-secondary" id="wsp-auth-copy-redirect-uri"><?php esc_html_e( 'Copy URI', 'wsp-elementor-product' ); ?></button>
						</div>
						<p style="margin:8px 0 0;font-size:12px;color:#475569;line-height:1.6;">
							<?php esc_html_e( 'Checklist to avoid "Access blocked" errors: (1) In Google Auth Platform -> Clients -> Authorized redirect URIs, click "+ Add URI", paste the exact URI above, and Save. (2) In Google Auth Platform -> Audience, click "Publish App" so status is "In production" (not Testing).', 'wsp-elementor-product' ); ?>
						</p>
					</div>
					<?php
					$stored_cid = self::sanitize_google_cred( (string) ( $cfg['google_client_id'] ?? '' ) );
					$bad_cid    = '' !== $stored_cid && ! self::is_valid_google_client_id( $stored_cid );
					if ( $bad_cid ) :
						?>
						<div class="wsp-hub-notice is-error" style="margin-bottom:14px;">
							<strong><?php esc_html_e( 'Invalid Google Client ID Detected (Causes Error 401: invalid_client):', 'wsp-elementor-product' ); ?></strong>
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: stored client id snippet */
									__( 'Current stored value ("%s") does not end with ".apps.googleusercontent.com" (often caused by browser autofill or copying a Secret/Project ID instead of a Web Client ID). Clear this field and paste the exact OAuth 2.0 Web Client ID from Google Cloud Console -> APIs & Services -> Credentials.', 'wsp-elementor-product' ),
									substr( $stored_cid, 0, 48 )
								)
							);
							?>
						</div>
					<?php endif; ?>
					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Google Client ID', 'wsp-elementor-product' ); ?></label>
							<input type="text" dir="ltr" id="wsp_auth_google_client_id" name="wsp_auth[google_client_id]" value="<?php echo esc_attr( $stored_cid ); ?>" placeholder="1234567890-xxxx.apps.googleusercontent.com" style="font-family:ui-monospace,SFMono-Regular,Menlo,monospace;<?php echo $bad_cid ? 'border-color:#dc2626;background:#fef2f2;' : ''; ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Google Client Secret', 'wsp-elementor-product' ); ?></label>
							<input type="text" dir="ltr" id="wsp_auth_google_client_secret" name="wsp_auth[google_client_secret]" value="<?php echo esc_attr( self::sanitize_google_cred( (string) ( $cfg['google_client_secret'] ?? '' ) ) ); ?>" style="-webkit-text-security:disc;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Google Button Theme', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[google_button_theme]">
								<option value="outline_light" <?php selected( $cfg['google_button_theme'] ?? 'outline_light', 'outline_light' ); ?>><?php esc_html_e( 'Crisp White Outline (Standard)', 'wsp-elementor-product' ); ?></option>
								<option value="filled_dark" <?php selected( $cfg['google_button_theme'] ?? 'outline_light', 'filled_dark' ); ?>><?php esc_html_e( 'Obsidian Dark', 'wsp-elementor-product' ); ?></option>
								<option value="gold_accent" <?php selected( $cfg['google_button_theme'] ?? 'outline_light', 'gold_accent' ); ?>><?php esc_html_e( 'Champagne Gold Tint', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
					</div>
					<div style="margin-top:14px;padding:12px 14px;background:#fefce8;border:1px dashed #ca8a04;border-radius:10px;">
						<strong style="font-size:12.5px;display:block;margin-bottom:6px;"><?php esc_html_e( 'Quick Import from Google Cloud JSON (client_secret_*.json)', 'wsp-elementor-product' ); ?></strong>
						<div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;">
							<input type="file" id="wsp-auth-google-json-file" accept=".json,application/json" style="font-size:12.5px;" />
							<span id="wsp-auth-google-json-status" style="font-size:12.5px;font-weight:600;"></span>
						</div>
					</div>
				</section>
			</div>

			<!-- SUB-TAB 3: SMS GATEWAY, PATTERN & LIVE TESTS -->
			<div data-wsp-auth-sub="sms" <?php echo 'sms' !== $sub ? 'hidden' : ''; ?>>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'SMS OTP Gateway & Fast Service Pattern Support', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Reuse your configured Loyalty Notifications SMS gateway automatically or configure an independent Auth OTP gateway with Lookup/Pattern support.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'SMS Gateway Source', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[sms_mode]">
								<option value="inherit_notifications" <?php selected( $cfg['sms_mode'] ?? 'inherit_notifications', 'inherit_notifications' ); ?>><?php esc_html_e( 'Inherit from Veltron Notifications (Recommended)', 'wsp-elementor-product' ); ?></option>
								<option value="custom" <?php selected( $cfg['sms_mode'] ?? 'inherit_notifications', 'custom' ); ?>><?php esc_html_e( 'Use Dedicated Auth SMS Credentials Below', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Dedicated Auth Driver (when Custom selected)', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[sms_driver]">
								<option value="auto_plugin" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'auto_plugin' ); ?>><?php esc_html_e( 'Auto-Detect WP SMS / PWooSMS / Digits', 'wsp-elementor-product' ); ?></option>
								<option value="kavenegar" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'kavenegar' ); ?>>Kavenegar</option>
								<option value="ippanel" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'ippanel' ); ?>>IPPanel / FarazSMS</option>
								<option value="melipayamak" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'melipayamak' ); ?>>MelliPayamak</option>
								<option value="twilio" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'twilio' ); ?>>Twilio</option>
								<option value="webhook" <?php selected( $cfg['sms_driver'] ?? 'auto_plugin', 'webhook' ); ?>>Custom JSON Webhook</option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'API Key (Kavenegar / IPPanel)', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_api_key]" value="<?php echo esc_attr( (string) ( $cfg['sms_api_key'] ?? '' ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Sender Number / Line', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_sender]" value="<?php echo esc_attr( (string) ( $cfg['sms_sender'] ?? '' ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Username (MelliPayamak)', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_username]" value="<?php echo esc_attr( (string) ( $cfg['sms_username'] ?? '' ) ); ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Password (MelliPayamak)', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_password]" value="<?php echo esc_attr( (string) ( $cfg['sms_password'] ?? '' ) ); ?>" style="-webkit-text-security:disc;" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Twilio Account SID', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_twilio_sid]" value="<?php echo esc_attr( (string) ( $cfg['sms_twilio_sid'] ?? '' ) ); ?>" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Twilio Auth Token', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_twilio_token]" value="<?php echo esc_attr( (string) ( $cfg['sms_twilio_token'] ?? '' ) ); ?>" style="-webkit-text-security:disc;" autocomplete="off" data-lpignore="true" data-1p-ignore="true" data-form-type="other" />
						</div>
						<div class="wsp-hub-field" style="grid-column:1 / -1;">
							<label><?php esc_html_e( 'Custom Webhook URL (when Webhook selected)', 'wsp-elementor-product' ); ?></label>
							<input type="url" name="wsp_auth[sms_webhook_url]" value="<?php echo esc_attr( (string) ( $cfg['sms_webhook_url'] ?? '' ) ); ?>" placeholder="https://api.example.com/send-otp" />
						</div>
					</div>

					<hr style="margin:18px 0;" />
					<div class="wsp-lp-toggles-grid">
						<label class="wsp-lp-switch-row" style="grid-column:1 / -1;">
							<span>
								<strong><?php esc_html_e( 'Use Fast Service OTP Pattern / Lookup Template (Kavenegar Verify / IPPanel Pattern / MelliPayamak Shared)', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Recommended for instant delivery bypassing promotional SMS blacklists.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[sms_use_pattern]" value="1" <?php checked( 'yes', $cfg['sms_use_pattern'] ?? 'no' ); ?> />
						</label>
					</div>
					<div class="wsp-hub-form-grid" style="margin-top:12px;">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Pattern Code / Template Name / BodyId', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_pattern_code]" value="<?php echo esc_attr( (string) ( $cfg['sms_pattern_code'] ?? '' ) ); ?>" placeholder="verify-otp" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Pattern Variable Key (IPPanel)', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[sms_pattern_var]" value="<?php echo esc_attr( (string) ( $cfg['sms_pattern_var'] ?? 'code' ) ); ?>" placeholder="code" />
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Live Delivery Test (SMS & Email)', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Save your settings above first, then test instant OTP delivery right here before going live.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label for="wsp_auth_test_phone"><?php esc_html_e( 'Test Mobile Number', 'wsp-elementor-product' ); ?></label>
							<div style="display:flex;gap:8px;">
								<input id="wsp_auth_test_phone" type="text" value="" placeholder="+989123456789" />
								<button type="button" class="button button-secondary" id="wsp-auth-btn-test-sms"><?php esc_html_e( 'Send Test SMS', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_auth_test_email"><?php esc_html_e( 'Test Email Address', 'wsp-elementor-product' ); ?></label>
							<div style="display:flex;gap:8px;">
								<input id="wsp_auth_test_email" type="email" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" />
								<button type="button" class="button button-secondary" id="wsp-auth-btn-test-email"><?php esc_html_e( 'Send Test Email', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
					</div>
					<p id="wsp-auth-test-status" style="margin:10px 0 0;font-weight:600;"></p>
				</section>
			</div>

			<!-- SUB-TAB 4: DESIGN PRESETS & MULTILINGUAL COPY -->
			<div data-wsp-auth-sub="design" <?php echo 'design' !== $sub ? 'hidden' : ''; ?>>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Visual Preset, Brand Palette & Card Geometry', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Applies globally to WooCommerce My Account, Smart Modal, and widgets set to Follow Dashboard.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div class="wsp-lp-toggles-grid" style="margin-bottom:14px;">
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Show Brand Showcase & Member Perks Column', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Displays a luxury side panel with loyalty/order benefits in Split layout.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[show_showcase_panel]" value="1" <?php checked( 'yes', $cfg['show_showcase_panel'] ?? 'yes' ); ?> />
						</label>
						<label class="wsp-lp-switch-row">
							<span>
								<strong><?php esc_html_e( 'Force Dashboard Preset Over Custom Elementor Auth Widgets', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Recommended OFF so Elementor widget edits always appear live.', 'wsp-elementor-product' ); ?></small>
							</span>
							<input type="checkbox" name="wsp_auth[enforce_global]" value="1" <?php checked( 'yes', $cfg['enforce_global'] ?? 'no' ); ?> />
						</label>
					</div>
					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Design Preset', 'wsp-elementor-product' ); ?></label>
							<select name="wsp_auth[preset]">
								<option value="atelier_split" <?php selected( $cfg['preset'] ?? 'atelier_split', 'atelier_split' ); ?>><?php esc_html_e( 'Atelier Split Showcase (2-Column Brand + Form)', 'wsp-elementor-product' ); ?></option>
								<option value="noir_card" <?php selected( $cfg['preset'] ?? 'atelier_split', 'noir_card' ); ?>><?php esc_html_e( 'Noir & Champagne Gold (Dark Luxury)', 'wsp-elementor-product' ); ?></option>
								<option value="glass_minimal" <?php selected( $cfg['preset'] ?? 'atelier_split', 'glass_minimal' ); ?>><?php esc_html_e( 'Frosted Glass Minimal (Focused Card)', 'wsp-elementor-product' ); ?></option>
								<option value="editorial_tabs" <?php selected( $cfg['preset'] ?? 'atelier_split', 'editorial_tabs' ); ?>><?php esc_html_e( 'Editorial Hairline Tabs (Crisp Classic)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Accent Color', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[accent_color]" value="<?php echo esc_attr( (string) ( $cfg['accent_color'] ?? '#b8860b' ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Ink / Primary Text Color', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[ink_color]" value="<?php echo esc_attr( (string) ( $cfg['ink_color'] ?? '#1c1917' ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Card Surface Background', 'wsp-elementor-product' ); ?></label>
							<input type="text" name="wsp_auth[surface_bg]" value="<?php echo esc_attr( (string) ( $cfg['surface_bg'] ?? '#ffffff' ) ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Border Radius (px)', 'wsp-elementor-product' ); ?></label>
							<input type="number" min="0" max="40" name="wsp_auth[card_radius]" value="<?php echo absint( $cfg['card_radius'] ?? 20 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Showcase Background Image URL (Optional)', 'wsp-elementor-product' ); ?></label>
							<input type="url" name="wsp_auth[showcase_bg_image]" value="<?php echo esc_attr( (string) ( $cfg['showcase_bg_image'] ?? '' ) ); ?>" placeholder="https://..." />
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Multilingual Headings & Copy Overrides (Leave Blank for Built-in Defaults)', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Customize titles and benefits per language cleanly across Persian, English, German, and French.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:14px;">
						<?php foreach ( $langs as $lc => $l_name ) : ?>
							<?php $c = is_array( $cfg['copy'][ $lc ] ?? null ) ? $cfg['copy'][ $lc ] : array(); ?>
							<div style="padding:14px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;">
								<strong style="display:block;margin-bottom:8px;"><?php echo esc_html( $l_name ); ?></strong>
								<div class="wsp-hub-field" style="margin-bottom:8px;">
									<label><?php esc_html_e( 'Form Heading', 'wsp-elementor-product' ); ?></label>
									<input type="text" name="wsp_auth[copy][<?php echo esc_attr( $lc ); ?>][heading]" value="<?php echo esc_attr( (string) ( $c['heading'] ?? '' ) ); ?>" />
								</div>
								<div class="wsp-hub-field" style="margin-bottom:8px;">
									<label><?php esc_html_e( 'Showcase Title', 'wsp-elementor-product' ); ?></label>
									<input type="text" name="wsp_auth[copy][<?php echo esc_attr( $lc ); ?>][showcase_title]" value="<?php echo esc_attr( (string) ( $c['showcase_title'] ?? '' ) ); ?>" />
								</div>
								<div class="wsp-hub-field">
									<label><?php esc_html_e( 'Showcase Subtitle', 'wsp-elementor-product' ); ?></label>
									<input type="text" name="wsp_auth[copy][<?php echo esc_attr( $lc ); ?>][showcase_sub]" value="<?php echo esc_attr( (string) ( $c['showcase_sub'] ?? '' ) ); ?>" />
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</section>
			</div>

			<!-- SUB-TAB 5: DEDICATED PAGE & WIDGETS -->
			<div data-wsp-auth-sub="widgets" <?php echo 'widgets' !== $sub ? 'hidden' : ''; ?>>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Dedicated Elementor Login & Registration Page (Optional)', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'WooCommerce My Account automatically displays Auth Studio to guests. You can also bind or auto-create a dedicated /sign-in/ page editable in Elementor.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Selected Dedicated Login Page (Optional)', 'wsp-elementor-product' ); ?></label>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => 'wsp_auth[dedicated_page_id]',
									'selected'          => $ded_id,
									'show_option_none'  => __( 'Use WooCommerce My Account Page (Default)', 'wsp-elementor-product' ),
									'option_none_value' => '0',
								)
							);
							?>
						</div>
						<div class="wsp-hub-field" style="justify-content:flex-end;">
							<?php if ( $ded_ok ) : ?>
								<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
									<a class="button button-primary" target="_blank" href="<?php echo esc_url( admin_url( 'post.php?post=' . $ded_id . '&action=elementor' ) ); ?>"><?php esc_html_e( 'Edit Dedicated Page in Elementor ↗', 'wsp-elementor-product' ); ?></a>
									<a class="button" target="_blank" href="<?php echo esc_url( (string) get_permalink( $ded_id ) ); ?>"><?php esc_html_e( 'View Live ↗', 'wsp-elementor-product' ); ?></a>
								</div>
							<?php else : ?>
								<button type="submit" form="wsp-auth-create-page-form" class="button button-secondary">
									✨ <?php esc_html_e( 'Auto-Create Elementor Sign-In Page', 'wsp-elementor-product' ); ?>
								</button>
							<?php endif; ?>
						</div>
					</div>
				</section>
			</div>

			<div class="wsp-hub-save-bar">
				<button type="submit" class="button button-primary button-hero">
					<?php esc_html_e( 'Save Auth Studio Settings', 'wsp-elementor-product' ); ?>
				</button>
			</div>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-auth-create-page-form" style="display:none;">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_CREATE_PG ); ?>" />
			<?php wp_nonce_field( self::NONCE_CREATE_PG ); ?>
		</form>

		<script>
		(function(){
			var nonce = <?php echo wp_json_encode( $ajax_nonce ); ?>;
			var statusEl = document.getElementById('wsp-auth-test-status');
			function runTest(action, key, val) {
				if (!statusEl) return;
				statusEl.style.color = '#475569';
				statusEl.textContent = <?php echo wp_json_encode( __( 'Sending test...', 'wsp-elementor-product' ) ); ?>;
				var fd = new FormData();
				fd.append('action', action);
				fd.append('nonce', nonce);
				fd.append(key, val);
				fetch(ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(res){
						statusEl.style.color = (res && res.success) ? '#047857' : '#b91c1c';
						statusEl.textContent = (res && res.data && res.data.message) ? res.data.message : 'Done.';
					})
					.catch(function(){
						statusEl.style.color = '#b91c1c';
						statusEl.textContent = 'Request failed.';
					});
			}
			var smsBtn = document.getElementById('wsp-auth-btn-test-sms');
			if (smsBtn) {
				smsBtn.addEventListener('click', function(){
					var inp = document.getElementById('wsp_auth_test_phone');
					runTest('wsp_auth_test_sms', 'phone', inp ? inp.value : '');
				});
			}
			var emBtn = document.getElementById('wsp-auth-btn-test-email');
			if (emBtn) {
				emBtn.addEventListener('click', function(){
					var inp = document.getElementById('wsp_auth_test_email');
					runTest('wsp_auth_test_email', 'email', inp ? inp.value : '');
				});
			}
			var copyUriBtn = document.getElementById('wsp-auth-copy-redirect-uri');
			var uriCodeEl  = document.getElementById('wsp-auth-redirect-uri-code');
			if (copyUriBtn && uriCodeEl) {
				copyUriBtn.addEventListener('click', function(){
					var txt = (uriCodeEl.textContent || '').trim();
					if (navigator.clipboard && txt) {
						navigator.clipboard.writeText(txt).then(function(){
							var orig = copyUriBtn.textContent;
							copyUriBtn.textContent = <?php echo wp_json_encode( __( 'Copied ✓', 'wsp-elementor-product' ) ); ?>;
							setTimeout(function(){ copyUriBtn.textContent = orig; }, 1600);
						});
					}
				});
			}
			var jsonFileEl   = document.getElementById('wsp-auth-google-json-file');
			var jsonStatusEl = document.getElementById('wsp-auth-google-json-status');
			if (jsonFileEl && jsonStatusEl) {
				jsonFileEl.addEventListener('change', function(){
					var file = jsonFileEl.files && jsonFileEl.files[0];
					if (!file) return;
					var reader = new FileReader();
					reader.onload = function(){
						try {
							var parsed = JSON.parse(String(reader.result || '{}'));
							var node = parsed.web || parsed.installed || parsed;
							var cid = (node.client_id || '').trim();
							var sec = (node.client_secret || '').trim();
							var cidInp = document.getElementById('wsp_auth_google_client_id');
							var secInp = document.getElementById('wsp_auth_google_client_secret');
							if (!cid || cid.indexOf('.apps.googleusercontent.com') === -1) {
								jsonStatusEl.style.color = '#b91c1c';
								jsonStatusEl.textContent = <?php echo wp_json_encode( __( 'Invalid Google JSON: missing Web Client ID.', 'wsp-elementor-product' ) ); ?>;
								return;
							}
							if (cidInp) { cidInp.value = cid; cidInp.style.borderColor = '#047857'; cidInp.style.background = '#ecfdf5'; }
							if (secInp && sec) { secInp.value = sec; }
							var expectedUri = uriCodeEl ? (uriCodeEl.textContent || '').trim() : '';
							var uris = Array.isArray(node.redirect_uris) ? node.redirect_uris : [];
							if (expectedUri && uris.indexOf(expectedUri) === -1) {
								jsonStatusEl.style.color = '#b91c1c';
								jsonStatusEl.textContent = <?php echo wp_json_encode( __( 'Credentials loaded! Warning: your JSON redirect_uris is missing the site Authorized Redirect URI shown above — add it in Google Auth Platform -> Clients, Save, then click Save Auth Studio Settings below.', 'wsp-elementor-product' ) ); ?>;
							} else if (!sec) {
								jsonStatusEl.style.color = '#b45309';
								jsonStatusEl.textContent = <?php echo wp_json_encode( __( 'Client ID loaded! Google JSON no longer includes old secrets — paste Client Secret manually, then Save.', 'wsp-elementor-product' ) ); ?>;
							} else {
								jsonStatusEl.style.color = '#047857';
								jsonStatusEl.textContent = <?php echo wp_json_encode( __( 'Client ID, Secret & Redirect URI verified! Click Save Auth Studio Settings below.', 'wsp-elementor-product' ) ); ?>;
							}
						} catch (err) {
							jsonStatusEl.style.color = '#b91c1c';
							jsonStatusEl.textContent = <?php echo wp_json_encode( __( 'Could not parse JSON file.', 'wsp-elementor-product' ) ); ?>;
						}
					};
					reader.readAsText(file);
				});
			}
		})();
		</script>
		<?php
	}
}
