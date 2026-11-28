<?php
/**
 * Smart Polylang & Locale Multilingual Compatibility Helper.
 *
 * Automatically resolves active Polylang languages (including DE, FR, FA, EN and regional
 * variants like de_DE_formal, de_CH, fr_CA, fr_BE), loads matching .mo files, registers
 * Elementor custom labels with Polylang String Translations, and translates adjacent/related IDs.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Polylang_Compat {

	/**
	 * Track whether Elementor strings were registered this request.
	 *
	 * @var bool
	 */
	private static $strings_registered = false;

	/**
	 * Initialize hooks for Polylang & locale resolution.
	 */
	public static function init(): void {
		add_filter( 'load_textdomain_mofile', array( __CLASS__, 'filter_mofile_for_locale' ), 10, 2 );
		add_action( 'init', array( __CLASS__, 'maybe_reload_domain' ), 5 );
		add_action( 'pll_language_defined', array( __CLASS__, 'maybe_reload_domain' ), 10 );
		add_action( 'wp', array( __CLASS__, 'maybe_reload_domain' ), 1 );
		add_action( 'init', array( __CLASS__, 'register_polylang_strings' ), 25 );
	}

	/**
	 * Check whether Polylang is installed and active.
	 */
	public static function is_polylang_active(): bool {
		return function_exists( 'pll_current_language' ) || function_exists( 'PLL' );
	}

	/**
	 * Resolve current 2-letter language slug (e.g. 'de', 'fr', 'fa', 'en').
	 */
	public static function current_lang(): string {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && Admin_Hub::is_hub_page_request() ) {
			$hub_lang = Admin_Hub::get_effective_hub_lang();
			if ( '' !== $hub_lang ) {
				return $hub_lang;
			}
		}
		// Never let frontend Polylang filters/cookies leak into non-WSP WordPress admin screens.
		if ( is_admin() && ! wp_doing_ajax() ) {
			$wp_loc = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';
			if ( '' === $wp_loc ) {
				$wp_loc = function_exists( 'get_user_locale' ) ? (string) get_user_locale() : (string) get_locale();
			}
			$short = strtolower( substr( $wp_loc, 0, 2 ) );
			return '' !== $short ? $short : 'en';
		}
		$slug = '';

		if ( function_exists( 'pll_current_language' ) ) {
			$pll_slug = pll_current_language( 'slug' );
			if ( is_string( $pll_slug ) && '' !== $pll_slug ) {
				$slug = strtolower( $pll_slug );
			}
		}

		// WPML support.
		if ( '' === $slug && defined( 'ICL_LANGUAGE_CODE' ) && is_string( ICL_LANGUAGE_CODE ) && '' !== ICL_LANGUAGE_CODE && 'all' !== ICL_LANGUAGE_CODE ) {
			$slug = strtolower( substr( sanitize_key( ICL_LANGUAGE_CODE ), 0, 2 ) );
		}

		// TranslatePress support.
		if ( '' === $slug && ! empty( $GLOBALS['TRP_LANGUAGE'] ) && is_string( $GLOBALS['TRP_LANGUAGE'] ) ) {
			$slug = strtolower( substr( sanitize_key( $GLOBALS['TRP_LANGUAGE'] ), 0, 2 ) );
		}

		// Weglot support.
		if ( '' === $slug && function_exists( 'weglot_get_current_language' ) ) {
			$wg = weglot_get_current_language();
			if ( is_string( $wg ) && '' !== $wg ) {
				$slug = strtolower( substr( sanitize_key( $wg ), 0, 2 ) );
			}
		}

		// Preserve language during AJAX requests.
		if ( '' === $slug && ! empty( $_REQUEST['lang'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$req_lang = sanitize_key( wp_unslash( $_REQUEST['lang'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( '' !== $req_lang ) {
				$slug = substr( $req_lang, 0, 2 );
			}
		}

		// Check Polylang/WPML cookie or HTTP Referer when running via admin-ajax.php / wc-ajax / OAuth social login.
		if ( '' === $slug && ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) ) {
			foreach ( array( 'pll_language', 'wp-wpml_current_language' ) as $ck_name ) {
				if ( ! empty( $_COOKIE[ $ck_name ] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
					$ck = sanitize_key( wp_unslash( $_COOKIE[ $ck_name ] ) );
					if ( '' !== $ck ) {
						$slug = substr( $ck, 0, 2 );
						break;
					}
				}
			}
			if ( '' === $slug && ! empty( $_SERVER['HTTP_REFERER'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$ref_path = (string) wp_parse_url( (string) wp_unslash( $_SERVER['HTTP_REFERER'] ), PHP_URL_PATH );
				if ( preg_match( '#^/([a-z]{2})(?:/|$)#i', $ref_path, $rm ) ) {
					$slug = strtolower( $rm[1] );
				}
			}
		}

		if ( '' === $slug ) {
			$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
			if ( is_string( $locale ) && '' !== $locale ) {
				$slug = strtolower( substr( $locale, 0, 2 ) );
			}
		}

		// URL prefix fallback for cached/edge routes (/de/..., /fr/..., /fa/..., /ar/..., etc.).
		if ( '' === $slug || 'en' === $slug ) {
			$req_uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( preg_match( '#^/(de|fr|fa|ar|es|it|nl|tr|pt|pl|ru)(?:/|$)#i', $req_uri, $m ) ) {
				$slug = strtolower( $m[1] );
			}
		}

		return '' !== $slug ? $slug : 'en';
	}

	/**
	 * Resolve current locale suitable for .mo matching (e.g. 'de_DE', 'fr_FR', 'fa_IR').
	 */
	public static function current_locale(): string {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && Admin_Hub::is_hub_page_request() ) {
			$hub_locale = Admin_Hub::get_effective_hub_locale();
			if ( '' !== $hub_locale ) {
				return $hub_locale;
			}
		}
		if ( is_admin() && ! wp_doing_ajax() ) {
			$wp_loc = function_exists( 'determine_locale' ) ? (string) determine_locale() : '';
			if ( '' === $wp_loc ) {
				$wp_loc = function_exists( 'get_user_locale' ) ? (string) get_user_locale() : '';
			}
			return '' !== $wp_loc ? $wp_loc : (string) get_locale();
		}
		if ( function_exists( 'pll_current_language' ) ) {
			$pll_locale = pll_current_language( 'locale' );
			if ( is_string( $pll_locale ) && '' !== $pll_locale ) {
				return $pll_locale;
			}
		}
		if ( ! empty( $GLOBALS['TRP_LANGUAGE'] ) && is_string( $GLOBALS['TRP_LANGUAGE'] ) ) {
			return (string) $GLOBALS['TRP_LANGUAGE'];
		}

		if ( function_exists( 'determine_locale' ) ) {
			$det = determine_locale();
			if ( is_string( $det ) && '' !== $det ) {
				return $det;
			}
		}

		return (string) get_locale();
	}

	/**
	 * Map regional/formal locales (de_DE_formal, de_CH, fr_CA, fr_BE, etc.) to bundled .mo files.
	 *
	 * @param string $mofile Existing .mo file path.
	 * @param string $domain Text domain.
	 */
	public static function filter_mofile_for_locale( string $mofile, string $domain ): string {
		if ( 'wsp-elementor-product' !== $domain ) {
			return $mofile;
		}

		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && Admin_Hub::is_hub_page_request() ) {
			$hub_lang = Admin_Hub::get_effective_hub_lang();
			if ( 'en' === $hub_lang ) {
				// Force English source strings when Dashboard language is switched to English inside Hub pages.
				return WSP_PLUGIN_DIR . 'languages/__wsp_force_en_none__.mo';
			}
		}

		if ( file_exists( $mofile ) ) {
			return $mofile;
		}

		$lang = self::current_lang();
		$map  = array(
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'fa' => 'fa_IR',
		);

		if ( isset( $map[ $lang ] ) ) {
			$candidate = WSP_PLUGIN_DIR . 'languages/wsp-elementor-product-' . $map[ $lang ] . '.mo';
			if ( file_exists( $candidate ) ) {
				return $candidate;
			}
		}

		return $mofile;
	}

	/**
	 * Ensure textdomain is reloaded if Polylang resolved the active language after plugins_loaded.
	 */
	public static function maybe_reload_domain(): void {
		$is_hub_req = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && Admin_Hub::is_hub_page_request();
		// Never run Polylang-driven domain reloads on regular wp-admin screens outside Veltron Commerce Hub.
		if ( is_admin() && ! wp_doing_ajax() && ! $is_hub_req ) {
			if ( doing_action( 'pll_language_defined' ) || is_textdomain_loaded( 'wsp-elementor-product' ) ) {
				return;
			}
		}

		$lang = self::current_lang();
		if ( 'en' === $lang ) {
			if ( is_textdomain_loaded( 'wsp-elementor-product' ) ) {
				unload_textdomain( 'wsp-elementor-product' );
			}
			return;
		}
		$map  = array(
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'fa' => 'fa_IR',
		);

		if ( ! isset( $map[ $lang ] ) ) {
			return;
		}

		$target_mo = WSP_PLUGIN_DIR . 'languages/wsp-elementor-product-' . $map[ $lang ] . '.mo';
		if ( ! file_exists( $target_mo ) ) {
			return;
		}

		if ( is_textdomain_loaded( 'wsp-elementor-product' ) ) {
			unload_textdomain( 'wsp-elementor-product' );
		}
		load_textdomain( 'wsp-elementor-product', $target_mo );
	}

	/**
	 * Force-load plugin textdomain specifically for a given 2-letter language (used during email rendering).
	 */
	public static function load_domain_for_lang( string $lang ): void {
		$short = strtolower( substr( trim( $lang ), 0, 2 ) );
		if ( 'en' === $short || '' === $short ) {
			if ( is_textdomain_loaded( 'wsp-elementor-product' ) ) {
				unload_textdomain( 'wsp-elementor-product' );
			}
			return;
		}
		$map = array(
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'fa' => 'fa_IR',
		);
		if ( ! isset( $map[ $short ] ) ) {
			return;
		}
		$target_mo = WSP_PLUGIN_DIR . 'languages/wsp-elementor-product-' . $map[ $short ] . '.mo';
		if ( ! file_exists( $target_mo ) ) {
			return;
		}
		if ( is_textdomain_loaded( 'wsp-elementor-product' ) ) {
			unload_textdomain( 'wsp-elementor-product' );
		}
		load_textdomain( 'wsp-elementor-product', $target_mo );
	}

	/**
	 * Temporarily switch WordPress & WooCommerce locale + plugin .mo domain for outbound customer emails
	 * so admin dashboard language (e.g. Persian wp-admin) NEVER leaks RTL/Persian text into DE/FR/EN emails.
	 */
	public static function switch_email_locale( string $lang ): bool {
		$short      = self::clamp_customer_lang( $lang );
		$locale_map = array(
			'de' => 'de_DE',
			'fr' => 'fr_FR',
			'fa' => 'fa_IR',
			'en' => 'en_US',
			'ar' => 'ar',
		);
		$target_loc = $locale_map[ $short ] ?? 'en_US';
		if ( function_exists( 'pll_languages_list' ) ) {
			$objs  = pll_languages_list( array( 'fields' => 'locale' ) );
			$slugs = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $objs ) && is_array( $slugs ) ) {
				foreach ( $slugs as $idx => $sl ) {
					if ( strtolower( substr( (string) $sl, 0, 2 ) ) === $short && ! empty( $objs[ $idx ] ) ) {
						$target_loc = (string) $objs[ $idx ];
						break;
					}
				}
			}
		}

		$switched = false;
		if ( function_exists( 'switch_to_locale' ) && $target_loc !== determine_locale() ) {
			$switched = switch_to_locale( $target_loc );
		}
		self::load_domain_for_lang( $short );
		return $switched;
	}

	/**
	 * Restore previous WordPress & plugin textdomain after sending a localized customer email.
	 */
	public static function restore_email_locale( bool $switched ): void {
		if ( $switched && function_exists( 'restore_previous_locale' ) ) {
			restore_previous_locale();
		}
		self::maybe_reload_domain();
	}

	/**
	 * Register common widget labels & default trust strip texts with Polylang String Translations.
	 */
	public static function register_polylang_strings(): void {
		if ( self::$strings_registered || ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		self::$strings_registered = true;

		$group   = 'Veltron Commerce';
		$strings = array(
			'wsp_trust_auth_title'    => 'Authenticity Guarantee',
			'wsp_trust_auth_sub'      => '100% Genuine Quality',
			'wsp_trust_ship_title'    => 'Express Shipping',
			'wsp_trust_ship_sub'      => 'Nationwide Delivery',
			'wsp_trust_ret_title'     => '7-Day Return Policy',
			'wsp_trust_ret_sub'       => 'Easy Size Exchange',
			'wsp_trust_pay_title'     => 'Secure Payment',
			'wsp_trust_pay_sub'       => 'Encrypted Checkout',
			'wsp_trust_orig_title'    => 'Original Guarantee',
			'wsp_trust_orig_sub'      => '100% Authentic',
			'wsp_label_buy_now'       => 'Buy Now',
			'wsp_label_size_guide'    => 'Size Guide',
			'wsp_label_highlights'    => 'Key Features',
			'wsp_label_upsells'       => 'You May Also Like',
			'wsp_label_related'       => 'Related Products',
			'wsp_extra_tab_title'     => 'Shipping & Care',
			'wsp_gw_toggle_label'     => 'Add Luxury Gift Wrapping & Greeting Card',
			'wsp_gw_complimentary'    => 'Complimentary',
			'wsp_gw_step1'            => '1. Choose Your Gift Box',
			'wsp_gw_matched'          => 'Matched for this item',
			'wsp_gw_step2'            => '2. Greeting Card (Optional)',
			'wsp_gw_no_card'          => 'No Greeting Card',
			'wsp_gw_box_only'         => 'Box only',
			'wsp_gw_msg_title'        => 'Personal Gift Message',
			'wsp_gw_msg_placeholder'  => 'Write your heartfelt message to be printed with this item...',
			'wsp_gw_summary_label'    => 'Gift Packaging Add-on:',
			'wsp_lp_menu_label'       => 'Points & Rewards',
			'wsp_lp_stat_label'       => 'Points',
			'wsp_lp_pts_short'        => 'pts',
			'wsp_lp_product_badge'       => 'Earn +{points} Loyalty Points with this purchase',
			'wsp_lp_cart_banner'         => 'Complete this order to earn +{points} Loyalty Points!',
			'wsp_lp_cart_progress_title' => 'You will earn +{points} Loyalty Points with this order!',
			'wsp_lp_cart_progress_ready' => 'Reward unlocked! Your balance reaches {total} pts ({reward} value)',
			'wsp_lp_checkout_row'        => 'Loyalty Points You Will Earn',
			'wsp_lp_portal_title'     => 'Loyalty & Rewards Balance',
			'wsp_lp_redeem_title'     => 'Redeem Points for a Discount Code',
			'wsp_lp_redeem_btn'       => 'Convert to Voucher',
			'wsp_lp_vouchers_title'   => 'Your Active Reward Vouchers',
			'wsp_lp_history_title'    => 'Points Activity History',
			'wsp_lp_earn_ways_title'  => 'How to Earn Points',
			'wsp_lp_dash_redeem_btn'  => 'Redeem Points →',
			'wsp_lp_dash_view_btn'    => 'View Rewards →',
			'wsp_benefits_title'      => 'Discover more, enjoy more',
			'wsp_benefits_cta'        => 'Explore all benefits',
		);

		foreach ( $strings as $name => $val ) {
			pll_register_string( $name, $val, $group );
		}

		// Also dynamically register Gift Boxes & Greeting Card titles/subtitles so Polylang String Translations sees them automatically.
		if ( class_exists( __NAMESPACE__ . '\\Gift_Wrapping' ) ) {
			$gw_cfg = Gift_Wrapping::get_config();
			foreach ( array( 'boxes', 'cards' ) as $gw_kind ) {
				if ( empty( $gw_cfg[ $gw_kind ] ) || ! is_array( $gw_cfg[ $gw_kind ] ) ) {
					continue;
				}
				foreach ( $gw_cfg[ $gw_kind ] as $idx => $item ) {
					if ( ! is_array( $item ) ) {
						continue;
					}
					$iid = sanitize_key( (string) ( $item['id'] ?? $idx ) );
					if ( ! empty( $item['title'] ) ) {
						pll_register_string( 'wsp_gw_' . $gw_kind . '_title_' . $iid, (string) $item['title'], $group );
					}
					if ( ! empty( $item['desc'] ) ) {
						pll_register_string( 'wsp_gw_' . $gw_kind . '_desc_' . $iid, (string) $item['desc'], $group );
					}
				}
			}
		}
	}

	/**
	 * Return active language codes (from Polylang / WPML if active, otherwise site WPLANG / EN/DE/FR/FA).
	 *
	 * @return string[]
	 */
	public static function get_active_languages(): array {
		$langs = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$pll = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $pll ) && ! empty( $pll ) ) {
				foreach ( $pll as $slug ) {
					$s = strtolower( substr( sanitize_key( (string) $slug ), 0, 2 ) );
					if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
						$langs[] = $s;
					}
				}
			}
		}
		if ( empty( $langs ) && defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wpml_langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $wpml_langs ) ) {
				foreach ( $wpml_langs as $wl ) {
					$code = is_array( $wl ) ? (string) ( $wl['language_code'] ?? $wl['code'] ?? '' ) : '';
					$s    = strtolower( substr( sanitize_key( $code ), 0, 2 ) );
					if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
						$langs[] = $s;
					}
				}
			}
		}
		if ( empty( $langs ) && function_exists( 'trp_get_languages' ) ) {
			$trp_langs = trp_get_languages();
			if ( is_array( $trp_langs ) ) {
				foreach ( array_keys( $trp_langs ) as $tl ) {
					$s = strtolower( substr( sanitize_key( (string) $tl ), 0, 2 ) );
					if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
						$langs[] = $s;
					}
				}
			}
		}
		if ( empty( $langs ) && function_exists( 'weglot_get_destination_languages' ) ) {
			if ( function_exists( 'weglot_get_original_language' ) ) {
				$orig = strtolower( substr( sanitize_key( (string) weglot_get_original_language() ), 0, 2 ) );
				if ( '' !== $orig ) {
					$langs[] = $orig;
				}
			}
			foreach ( (array) weglot_get_destination_languages() as $wl ) {
				$code = is_array( $wl ) ? (string) ( $wl['language_to'] ?? '' ) : ( is_object( $wl ) && method_exists( $wl, 'getExternalCode' ) ? (string) $wl->getExternalCode() : '' );
				$s    = strtolower( substr( sanitize_key( $code ), 0, 2 ) );
				if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
					$langs[] = $s;
				}
			}
		}
		if ( empty( $langs ) ) {
			$langs = array( 'en', 'de', 'fr', 'fa' );
		}
		return $langs;
	}

	/**
	 * Return ONLY languages genuinely active on the public storefront (strictly ignoring admin profile locale).
	 *
	 * @return string[]
	 */
	public static function get_site_frontend_languages(): array {
		$langs = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$pll = pll_languages_list( array( 'fields' => 'slug' ) );
			if ( is_array( $pll ) && ! empty( $pll ) ) {
				foreach ( $pll as $slug ) {
					$s = strtolower( substr( sanitize_key( (string) $slug ), 0, 2 ) );
					if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
						$langs[] = $s;
					}
				}
			}
		}
		if ( empty( $langs ) && defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wpml_langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $wpml_langs ) ) {
				foreach ( $wpml_langs as $wl ) {
					$code = is_array( $wl ) ? (string) ( $wl['language_code'] ?? $wl['code'] ?? '' ) : '';
					$s    = strtolower( substr( sanitize_key( $code ), 0, 2 ) );
					if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
						$langs[] = $s;
					}
				}
			}
		}
		if ( empty( $langs ) && function_exists( 'trp_get_languages' ) ) {
			$trp_langs = trp_get_languages();
			if ( is_array( $trp_langs ) ) {
				foreach ( array_keys( $trp_langs ) as $tl ) {
					$s = strtolower( substr( sanitize_key( (string) $tl ), 0, 2 ) );
					if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
						$langs[] = $s;
					}
				}
			}
		}
		if ( empty( $langs ) && function_exists( 'weglot_get_destination_languages' ) ) {
			if ( function_exists( 'weglot_get_original_language' ) ) {
				$orig = strtolower( substr( sanitize_key( (string) weglot_get_original_language() ), 0, 2 ) );
				if ( '' !== $orig ) {
					$langs[] = $orig;
				}
			}
			foreach ( (array) weglot_get_destination_languages() as $wl ) {
				$code = is_array( $wl ) ? (string) ( $wl['language_to'] ?? '' ) : ( is_object( $wl ) && method_exists( $wl, 'getExternalCode' ) ? (string) $wl->getExternalCode() : '' );
				$s    = strtolower( substr( sanitize_key( $code ), 0, 2 ) );
				if ( '' !== $s && ! in_array( $s, $langs, true ) ) {
					$langs[] = $s;
				}
			}
		}
		if ( empty( $langs ) ) {
			$wplang = function_exists( 'get_option' ) ? trim( (string) get_option( 'WPLANG', '' ) ) : '';
			$short  = '' !== $wplang ? strtolower( substr( $wplang, 0, 2 ) ) : 'en';
			if ( '' === $short ) {
				$short = 'en';
			}
			$langs[] = $short;
		}
		return $langs;
	}

	/**
	 * Resolve the true default language of the public storefront (ignoring wp-admin user profile locale).
	 */
	public static function get_site_default_lang(): string {
		if ( function_exists( 'pll_default_language' ) ) {
			$def = strtolower( substr( sanitize_key( (string) pll_default_language( 'slug' ) ), 0, 2 ) );
			if ( '' !== $def ) {
				return $def;
			}
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wdef = apply_filters( 'wpml_default_language', null );
			if ( is_string( $wdef ) && '' !== $wdef ) {
				return strtolower( substr( sanitize_key( $wdef ), 0, 2 ) );
			}
		}
		if ( function_exists( 'weglot_get_original_language' ) ) {
			$orig = strtolower( substr( sanitize_key( (string) weglot_get_original_language() ), 0, 2 ) );
			if ( '' !== $orig ) {
				return $orig;
			}
		}
		$trp_settings = get_option( 'trp_settings', array() );
		if ( is_array( $trp_settings ) && ! empty( $trp_settings['default-language'] ) ) {
			$td = strtolower( substr( sanitize_key( (string) $trp_settings['default-language'] ), 0, 2 ) );
			if ( '' !== $td ) {
				return $td;
			}
		}
		$wplang = function_exists( 'get_option' ) ? trim( (string) get_option( 'WPLANG', '' ) ) : '';
		if ( '' !== $wplang ) {
			return strtolower( substr( sanitize_key( $wplang ), 0, 2 ) ) ?: 'en';
		}
		$active = self::get_site_frontend_languages();
		return ! empty( $active[0] ) ? (string) $active[0] : 'en';
	}

	/**
	 * Check whether a 2-letter language code is actually enabled on the storefront website.
	 */
	public static function is_lang_active_on_site( string $lang ): bool {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) );
		if ( '' === $short ) {
			return false;
		}
		return in_array( $short, self::get_site_frontend_languages(), true );
	}

	/**
	 * Clamp any candidate customer/email language strictly to languages active on the website.
	 * Prevents inactive languages (such as an admin's Persian profile on a DE/FR store) from leaking into customer emails.
	 */
	public static function clamp_customer_lang( string $lang ): string {
		$short  = strtolower( substr( sanitize_key( $lang ), 0, 2 ) );
		$active = self::get_site_frontend_languages();
		if ( '' !== $short && in_array( $short, $active, true ) ) {
			return $short;
		}
		return self::get_site_default_lang();
	}

	/**
	 * Human-readable language badge for admin tables.
	 *
	 * @param string $slug 2-letter code.
	 */
	public static function get_language_display( string $slug ): string {
		$s   = strtolower( substr( $slug, 0, 2 ) );
		$map = array(
			'en' => 'EN (English)',
			'de' => 'DE (Deutsch)',
			'fr' => 'FR (Français)',
			'fa' => 'FA (فارسی)',
			'ar' => 'AR (العربية)',
			'es' => 'ES (Español)',
			'it' => 'IT (Italiano)',
			'nl' => 'NL (Nederlands)',
			'tr' => 'TR (Türkçe)',
			'pt' => 'PT (Português)',
			'pl' => 'PL (Polski)',
			'ru' => 'RU (Русский)',
		);
		return $map[ $s ] ?? strtoupper( $s );
	}

	/**
	 * Resolve a customizable per-language text map with seamless Polylang & .mo fallback.
	 *
	 * @param array<string, string> $lang_map           Map like ['en' => '...', 'de' => '...'].
	 * @param string                $default_translated Already translated fallback via __().
	 * @param string                $raw_en_source      English source string for pll__() lookup.
	 */
	public static function resolve_custom_label( array $lang_map, string $default_translated, string $raw_en_source = '' ): string {
		$short = strtolower( substr( self::current_lang(), 0, 2 ) );

		if ( isset( $lang_map[ $short ] ) && '' !== trim( (string) $lang_map[ $short ] ) ) {
			return (string) $lang_map[ $short ];
		}

		// If a single-language override or English default was provided, translate via Polylang String Translations if present.
		$src = '' !== $raw_en_source ? $raw_en_source : ( (string) ( $lang_map['en'] ?? '' ) );
		if ( '' !== trim( $src ) && function_exists( 'pll__' ) ) {
			$pll = pll__( $src );
			if ( is_string( $pll ) && '' !== $pll && $pll !== $src ) {
				return $pll;
			}
		}

		// If current lang has no override and admin didn't type in this lang, use .mo translated default.
		if ( 'en' === $short && isset( $lang_map['en'] ) && '' !== trim( (string) $lang_map['en'] ) ) {
			return (string) $lang_map['en'];
		}

		return $default_translated;
	}

	/**
	 * Smart translator for Elementor saved texts (Trust badges, Custom Labels, Tab titles).
	 *
	 * 1. If the site admin translated this exact string in Polylang -> Strings translations, use pll__().
	 * 2. Otherwise, translate matching built-in UI strings via the plugin's active locale .mo + DE/FR/FA dictionary.
	 *
	 * @param string $text Source string from widget settings or template.
	 */
	public static function translate_ui_text( string $text ): string {
		$trimmed = trim( $text );
		if ( '' === $trimmed ) {
			return $text;
		}

		// 1. Check Polylang String Translations first (admin override per language).
		if ( function_exists( 'pll__' ) ) {
			$pll_translated = pll__( $trimmed );
			if ( is_string( $pll_translated ) && '' !== $pll_translated && $pll_translated !== $trimmed ) {
				return $pll_translated;
			}
		}

		// 2. Try plugin Gettext domain (.mo file loaded for current Polylang language).
		$mo_translated = __( $trimmed, 'wsp-elementor-product' ); // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		if ( $mo_translated !== $trimmed ) {
			return $mo_translated;
		}

		// 3. Built-in smart dictionary fallback for saved English Elementor widget defaults.
		$lang = self::current_lang();
		if ( 'en' === $lang ) {
			return $text;
		}

		$dict = self::get_builtin_dictionary( $lang );
		if ( isset( $dict[ $trimmed ] ) ) {
			return $dict[ $trimmed ];
		}

		return $text;
	}

	/**
	 * Built-in dictionary for default Elementor control/repeater strings across DE, FR, and FA.
	 *
	 * @param string $lang 2-letter language code.
	 * @return array<string, string>
	 */
	private static function get_builtin_dictionary( string $lang ): array {
		$dicts = array(
			'de' => array(
				'Authenticity Guarantee' => 'Echtheitsgarantie',
				'Original Guarantee'     => 'Originalgarantie',
				'100% Genuine Quality'   => '100 % geprüfte Markenqualität',
				'100% Authentic'         => '100 % Originalware',
				'Express Shipping'       => 'Blitzversand',
				'Nationwide Delivery'    => 'Schnelle Lieferung',
				'7-Day Return Policy'    => 'Widerrufsrecht',
				'Easy Size Exchange'     => 'Einfacher Umtausch',
				'Secure Payment'         => 'Sichere Zahlung',
				'Encrypted Checkout'     => 'SSL-verschlüsselter Checkout',
				'Shipping & Care'        => 'Versand & Pflege',
				'Buy Now'                => 'Jetzt kaufen',
				'Size Guide'             => 'Größentabelle',
				'Key Features'           => 'Highlights & Details',
				'You May Also Like'      => 'Das könnte Ihnen auch gefallen',
				'Related Products'       => 'Ähnliche Produkte',
				'Material'               => 'Material',
			),
			'fr' => array(
				'Authenticity Guarantee' => 'Garantie d’authenticité',
				'Original Guarantee'     => 'Garantie d’origine',
				'100% Genuine Quality'   => 'Qualité 100 % certifiée',
				'100% Authentic'         => '100 % authentique',
				'Express Shipping'       => 'Livraison express',
				'Nationwide Delivery'    => 'Expédition rapide',
				'7-Day Return Policy'    => 'Retours faciles',
				'Easy Size Exchange'     => 'Échange simplifié',
				'Secure Payment'         => 'Paiement sécurisé',
				'Encrypted Checkout'     => 'Commande cryptée SSL',
				'Shipping & Care'        => 'Livraison & Entretien',
				'Buy Now'                => 'Acheter maintenant',
				'Size Guide'             => 'Guide des tailles',
				'Key Features'           => 'Points forts',
				'You May Also Like'      => 'Vous aimerez aussi',
				'Related Products'       => 'Produits similaires',
				'Material'               => 'Matière',
			),
			'fa' => array(
				'Authenticity Guarantee' => 'ضمانت اصالت کالا',
				'Original Guarantee'     => 'تضمین اصالت',
				'100% Genuine Quality'   => 'کیفیت ۱۰۰٪ اورجینال',
				'100% Authentic'         => '۱۰۰٪ اصلی و اورجینال',
				'Express Shipping'       => 'ارسال سریع',
				'Nationwide Delivery'    => 'تحویل اکسپرس سراسری',
				'7-Day Return Policy'    => 'ضمانت بازگشت ۷ روزه',
				'Easy Size Exchange'     => 'تعویض آسان سایز',
				'Secure Payment'         => 'پرداخت امن',
				'Encrypted Checkout'     => 'درگاه پرداخت رمزنگاری‌شده',
				'Shipping & Care'        => 'شرایط ارسال و نگهداری',
				'Buy Now'                => 'خرید مستقیم',
				'Size Guide'             => 'راهنمای سایز',
				'Key Features'           => 'ویژگی‌های کلیدی',
				'You May Also Like'      => 'پیشنهادهای مشابه',
				'Related Products'       => 'محصولات مرتبط',
				'Material'               => 'جنس',
			),
		);

		return $dicts[ $lang ] ?? array();
	}

	/**
	 * Translate a post/page/product ID to the given (or current Polylang) language when available.
	 *
	 * @param int    $post_id WordPress post ID.
	 * @param string $lang    Optional 2-letter target language.
	 */
	public static function translate_post_id( int $post_id, string $lang = '' ): int {
		if ( $post_id <= 0 ) {
			return 0;
		}
		$target = '' !== $lang ? strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) : self::current_lang();
		if ( function_exists( 'pll_get_post' ) ) {
			$translated = (int) pll_get_post( $post_id, $target );
			if ( $translated > 0 ) {
				return $translated;
			}
		}
		return $post_id;
	}

	/**
	 * Translate a taxonomy term ID to the current Polylang language when available.
	 *
	 * @param int    $term_id  WordPress term ID.
	 * @param string $taxonomy Taxonomy slug.
	 */
	public static function translate_term_id( int $term_id, string $taxonomy = 'product_cat' ): int {
		if ( $term_id <= 0 ) {
			return 0;
		}
		if ( function_exists( 'pll_get_term' ) ) {
			$translated = (int) pll_get_term( $term_id, self::current_lang() );
			if ( $translated > 0 ) {
				return $translated;
			}
		}
		unset( $taxonomy );
		return $term_id;
	}

	/**
	 * Return Polylang-aware home URL.
	 */
	public static function home_url(): string {
		if ( function_exists( 'pll_home_url' ) ) {
			$url = pll_home_url( self::current_lang() );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Return storefront home URL for an explicit 2-letter language (or site default when 'all'/empty).
	 */
	public static function home_url_for_lang( string $lang = '' ): string {
		$target = strtolower( trim( $lang ) );
		if ( '' === $target || 'all' === $target ) {
			$target = self::get_site_default_lang();
		} else {
			$target = substr( sanitize_key( $target ), 0, 2 );
		}
		if ( function_exists( 'pll_home_url' ) && '' !== $target ) {
			$url = pll_home_url( $target );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) && '' !== $target ) {
			$wpml_home = apply_filters( 'wpml_home_url', home_url( '/' ), $target );
			if ( is_string( $wpml_home ) && '' !== $wpml_home ) {
				return $wpml_home;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Return admin-ajax.php URL preserving Polylang language parameter.
	 */
	public static function get_ajax_url(): string {
		$url = admin_url( 'admin-ajax.php' );
		if ( self::is_polylang_active() ) {
			$url = add_query_arg( 'lang', self::current_lang(), $url );
		}
		return $url;
	}

	/**
	 * Get adjacent product in the same category and active Polylang language.
	 *
	 * @param int  $product_id Current product ID.
	 * @param bool $previous   Whether to look for previous (true) or next (false).
	 */
	public static function get_adjacent_product( int $product_id, bool $previous ): ?\WP_Post {
		$adj = get_adjacent_post( true, '', $previous, 'product_cat' );
		if ( ! $adj instanceof \WP_Post ) {
			$adj = get_adjacent_post( false, '', $previous );
		}
		if ( ! $adj instanceof \WP_Post || 'product' !== $adj->post_type || 'publish' !== $adj->post_status ) {
			return null;
		}
		if ( function_exists( 'pll_get_post_language' ) ) {
			$curr_lang = self::current_lang();
			$adj_lang  = (string) pll_get_post_language( $adj->ID, 'slug' );
			if ( '' !== $adj_lang && $adj_lang !== $curr_lang ) {
				$translated = self::translate_post_id( $adj->ID );
				if ( $translated > 0 && $translated !== $product_id ) {
					$t_post = get_post( $translated );
					return ( $t_post instanceof \WP_Post && 'publish' === $t_post->post_status ) ? $t_post : null;
				}
				return null;
			}
		}
		return $adj;
	}
}
