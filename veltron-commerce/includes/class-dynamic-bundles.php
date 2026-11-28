<?php
/**
 * Dynamic Bundles & Tiered Bulk Quantity Pricing Engine:
 *  - Part A: Tiered Bulk Quantity Pricing ("Buy More & Save": e.g., 2+ pcs 10% OFF, 4+ pcs 15% OFF)
 *  - Part B: Frequently Bought Together (FBT) Product Bundles (1-Click Upsell Combo with Package Discount)
 *  - Supports Per-Product Rules, Category-Level Rules, and Storewide Defaults
 *  - Polylang Multilingual UI & Automatic Translated Product Resolution
 *  - Visual Admin Builder (Searchable Product Pickers, Category Rule Matrix, Active Rules Directory & Live Preview)
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Dynamic_Bundles {

	const OPTION_KEY    = 'wsp_dynamic_bundles_settings';
	const MENU_SLUG     = 'wsp-bundles-pricing';
	const NONCE_ADMIN   = 'wsp_db_admin_save';
	const NONCE_PRODUCT = 'wsp_db_product_save';
	const NONCE_CAT     = 'wsp_db_cat_save';
	const NONCE_METABOX = 'wsp_db_metabox_nonce';
	const AJAX_ADD_FBT  = 'wsp_add_fbt_bundle';

	/**
	 * Cached config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Per-request render guard.
	 *
	 * @var array<string, bool>
	 */
	private static $rendered = array();

	/**
	 * Check if module is enabled.
	 */
	public static function is_enabled(): bool {
		return ! class_exists( Admin_Hub::class ) || Admin_Hub::is_feature_enabled( 'dynamic_bundles' );
	}

	/**
	 * Resolve current storefront 2-letter language.
	 */
	private static function current_lang(): string {
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			return Polylang_Compat::clamp_customer_lang( Polylang_Compat::current_lang() );
		}
		return strtolower( substr( get_locale(), 0, 2 ) ) ?: 'en';
	}

	/**
	 * Native localized dictionary for Bulk Tiers & FBT Bundles (prevents Persian leakage into DE/EN/FR).
	 *
	 * @param string $lang 2-letter language code.
	 * @return array<string, string>
	 */
	public static function get_localized_defaults( string $lang = 'en' ): array {
		$short = strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) ?: 'en';
		$dicts = array(
			'en' => array(
				'tiered_heading' => 'Buy More & Save (Bulk Quantity Pricing)',
				'tiered_hint'    => 'Click a tier to apply',
				'pcs_suffix'     => 'pcs',
				'each_suffix'    => 'ea',
				'best_value'     => 'Best Value',
				'fbt_heading'    => 'Frequently Bought Together',
				'bundle_save'    => 'Bundle Save {pct}%',
				'this_item'      => 'This item:',
				'bundle_price'   => 'Bundle Total:',
				'you_save'       => 'You save',
				'add_bundle'     => 'Add Selected Bundle to Cart',
				'added_ok'       => 'Bundle added to your cart with bundle savings!',
				'select_opt'     => 'Please select product options for the main item first.',
				'bulk_badge'     => 'Bulk Tier Discount',
				'fbt_badge'      => 'Bundle Savings',
			),
			'de' => array(
				'tiered_heading' => 'Mengenrabatt — Mehr kaufen & sparen',
				'tiered_hint'    => 'Staffel wählen',
				'pcs_suffix'     => 'Stk.',
				'each_suffix'    => 'Stück',
				'best_value'     => 'Bester Preis',
				'fbt_heading'    => 'Oft zusammen gekauft (Paket-Vorteil)',
				'bundle_save'    => 'Paket-Rabatt {pct}%',
				'this_item'      => 'Dieser Artikel:',
				'bundle_price'   => 'Paketpreis:',
				'you_save'       => 'Sie sparen',
				'add_bundle'     => 'Ausgewähltes Paket in den Warenkorb',
				'added_ok'       => 'Paket mit Rabatt in den Warenkorb gelegt!',
				'select_opt'     => 'Bitte wählen Sie zuerst eine Variante für diesen Artikel.',
				'bulk_badge'     => 'Mengenrabatt',
				'fbt_badge'      => 'Paket-Ersparnis',
			),
			'fr' => array(
				'tiered_heading' => 'Achetez plus & économisez (Tarif dégressif)',
				'tiered_hint'    => 'Choisir une quantité',
				'pcs_suffix'     => 'pcs',
				'each_suffix'    => 'u.',
				'best_value'     => 'Meilleur choix',
				'fbt_heading'    => 'Fréquemment achetés ensemble',
				'bundle_save'    => 'Pack -{pct}%',
				'this_item'      => 'Cet article :',
				'bundle_price'   => 'Prix du pack :',
				'you_save'       => 'Économie',
				'add_bundle'     => 'Ajouter le pack au panier',
				'added_ok'       => 'Pack ajouté au panier avec réduction !',
				'select_opt'     => 'Veuillez d’abord sélectionner les options du produit principal.',
				'bulk_badge'     => 'Remise quantité',
				'fbt_badge'      => 'Économie pack',
			),
			'es' => array(
				'tiered_heading' => 'Compra más y ahorra (Descuento por cantidad)',
				'tiered_hint'    => 'Elige un nivel',
				'pcs_suffix'     => 'uds.',
				'each_suffix'    => 'c/u',
				'best_value'     => 'Mejor valor',
				'fbt_heading'    => 'Comprados juntos habitualmente',
				'bundle_save'    => 'Ahorro Pack {pct}%',
				'this_item'      => 'Este artículo:',
				'bundle_price'   => 'Precio del pack:',
				'you_save'       => 'Ahorras',
				'add_bundle'     => 'Añadir pack al carrito',
				'added_ok'       => '¡Pack añadido con descuento!',
				'select_opt'     => 'Por favor, selecciona las opciones del producto principal primero.',
				'bulk_badge'     => 'Descuento por cantidad',
				'fbt_badge'      => 'Ahorro de pack',
			),
			'it' => array(
				'tiered_heading' => 'Acquista di più e risparmia (Sconto quantità)',
				'tiered_hint'    => 'Seleziona quantità',
				'pcs_suffix'     => 'pz',
				'each_suffix'    => 'cad.',
				'best_value'     => 'Miglior valore',
				'fbt_heading'    => 'Acquistati spesso insieme',
				'bundle_save'    => 'Risparmio Bundle {pct}%',
				'this_item'      => 'Questo articolo:',
				'bundle_price'   => 'Totale Bundle:',
				'you_save'       => 'Risparmi',
				'add_bundle'     => 'Aggiungi bundle al carrello',
				'added_ok'       => 'Bundle aggiunto al carrello con sconto!',
				'select_opt'     => 'Seleziona prima le opzioni per l’articolo principale.',
				'bulk_badge'     => 'Sconto quantità',
				'fbt_badge'      => 'Risparmio bundle',
			),
			'nl' => array(
				'tiered_heading' => 'Koop meer & bespaar (Staffelkorting)',
				'tiered_hint'    => 'Kies aantal',
				'pcs_suffix'     => 'st.',
				'each_suffix'    => 'p.st.',
				'best_value'     => 'Beste deal',
				'fbt_heading'    => 'Vaak samen gekocht',
				'bundle_save'    => 'Bundelkorting {pct}%',
				'this_item'      => 'Dit artikel:',
				'bundle_price'   => 'Bundelprijs:',
				'you_save'       => 'Je bespaart',
				'add_bundle'     => 'Bundel toevoegen aan winkelwagen',
				'added_ok'       => 'Bundel met korting toegevoegd!',
				'select_opt'     => 'Kies eerst de opties van het hoofdproduct.',
				'bulk_badge'     => 'Staffelkorting',
				'fbt_badge'      => 'Bundelvoordeel',
			),
			'ar' => array(
				'tiered_heading' => 'اشترِ أكثر ووفّر أكثر (خصم الجملة)',
				'tiered_hint'    => 'اختر الكمية',
				'pcs_suffix'     => 'قطعة',
				'each_suffix'    => 'للقطعة',
				'best_value'     => 'أفضل قيمة',
				'fbt_heading'    => 'يتم شراؤها معاً عادةً',
				'bundle_save'    => 'خصم الباقة {pct}%',
				'this_item'      => 'هذا المنتج:',
				'bundle_price'   => 'سعر الباقة:',
				'you_save'       => 'وفّرت',
				'add_bundle'     => 'أضف الباقة كاملة للسلة',
				'added_ok'       => 'تمت إضافة الباقة مع الخصم بنجاح!',
				'select_opt'     => 'يرجى تحديد خيارات المنتج الرئيسي أولاً.',
				'bulk_badge'     => 'خصم الكمية',
				'fbt_badge'      => 'توفير الباقة',
			),
			'fa' => array(
				'tiered_heading' => 'خرید بیشتر، قیمت کمتر (تخفیف پلکانی عمده)',
				'tiered_hint'    => 'انتخاب تعداد',
				'pcs_suffix'     => 'عدد',
				'each_suffix'    => 'هر عدد',
				'best_value'     => 'به‌صرفه‌ترین',
				'fbt_heading'    => 'پکیج پیشنهادی همراه (معمولاً با هم خریداری می‌شوند)',
				'bundle_save'    => '{pct}٪ تخفیف پکیج',
				'this_item'      => 'این محصول:',
				'bundle_price'   => 'قیمت کل پکیج:',
				'you_save'       => 'سود شما از پکیج',
				'add_bundle'     => 'افزودن کل پکیج به سبد خرید',
				'added_ok'       => 'پکیج با تخفیف ویژه به سبد خرید اضافه شد!',
				'select_opt'     => 'لطفاً ابتدا رنگ یا سایز محصول اصلی را انتخاب کنید.',
				'bulk_badge'     => 'تخفیف خرید عمده',
				'fbt_badge'      => 'تخفیف پکیج',
			),
		);
		return $dicts[ $short ] ?? $dicts['en'];
	}

	/**
	 * Resolve UI heading/text strictly respecting active Polylang language & anti-Persian shield.
	 */
	public static function resolve_ui_text( string $key, array $cfg = array(), string $lang = '' ): string {
		if ( empty( $cfg ) ) {
			$cfg = self::get_config();
		}
		$short = '' !== $lang ? strtolower( substr( sanitize_key( $lang ), 0, 2 ) ) : self::current_lang();
		$dict  = self::get_localized_defaults( $short );
		$en_d  = self::get_localized_defaults( 'en' );

		if ( isset( $cfg['i18n'][ $short ][ $key ] ) && '' !== trim( (string) $cfg['i18n'][ $short ][ $key ] ) ) {
			return (string) $cfg['i18n'][ $short ][ $key ];
		}
		$flat = trim( (string) ( $cfg[ $key ] ?? '' ) );
		if ( function_exists( 'pll__' ) && isset( $en_d[ $key ] ) ) {
			$tr = pll__( $en_d[ $key ] );
			if ( is_string( $tr ) && '' !== $tr && $tr !== $en_d[ $key ] ) {
				return $tr;
			}
		}
		$is_rtl_lang = in_array( $short, array( 'fa', 'ar', 'he' ), true );
		if ( '' !== $flat ) {
			if ( ! $is_rtl_lang && preg_match( '/[\x{0600}-\x{06FF}]/u', $flat ) ) {
				return $dict[ $key ] ?? ( $en_d[ $key ] ?? $flat );
			}
			foreach ( array( 'en', 'de', 'fr', 'fa', 'ar', 'es', 'it', 'nl' ) as $other ) {
				if ( $other !== $short ) {
					$od = self::get_localized_defaults( $other );
					if ( isset( $od[ $key ] ) && $flat === $od[ $key ] ) {
						return $dict[ $key ] ?? ( $en_d[ $key ] ?? $flat );
					}
				}
			}
			$site_def = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
			if ( $short === $site_def || 'en' === $short ) {
				return $flat;
			}
		}
		return $dict[ $key ] ?? ( $en_d[ $key ] ?? $flat );
	}

	/**
	 * Default module settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_defaults(): array {
		return array(
			'enable_tiered'             => 'yes',
			'tiered_scope'              => 'per_product_only', // all_products | per_product_only.
			'default_tiers_raw'         => "2:10\n4:15\n8:22",
			'tiered_heading'            => 'Buy More & Save (Bulk Quantity Pricing)',
			'enable_fbt'                => 'yes',
			'fbt_auto_fallback'         => 'yes',
			'fbt_preselect_companions'  => 'no',
			'fbt_limit'                 => 3,
			'fbt_default_discount' => 10,
			'fbt_heading'          => 'Frequently Bought Together',
			'category_rules'       => array(), // [term_id => ['tiers_raw' => '2:10', 'fbt_ids' => [101, 204], 'fbt_discount' => 12]]
			'i18n'                 => array(),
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
		if ( ! isset( $cfg['category_rules'] ) || ! is_array( $cfg['category_rules'] ) ) {
			$cfg['category_rules'] = array();
		}
		if ( ! isset( $cfg['i18n'] ) || ! is_array( $cfg['i18n'] ) ) {
			$cfg['i18n'] = array();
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
	 * Register WooCommerce, Elementor-shortcodes, AJAX & Admin hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 28 );
			add_action( 'admin_post_' . self::NONCE_ADMIN, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_PRODUCT, array( __CLASS__, 'handle_product_quick_save' ) );
			add_action( 'admin_post_' . self::NONCE_CAT, array( __CLASS__, 'handle_category_rules_save' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'register_product_metabox' ) );
			add_action( 'save_post_product', array( __CLASS__, 'save_product_metabox' ), 20, 1 );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_standard_tiered_hook' ), 18 );
		add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'render_standard_fbt_hook' ), 22 );
		add_action( 'wsp_before_add_to_cart_button', array( __CLASS__, 'render_standard_tiered_hook' ), 18 );
		add_action( 'wsp_after_add_to_cart_form', array( __CLASS__, 'render_standard_fbt_hook' ), 22 );

		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_cart_pricing_rules' ), 18, 1 );
		add_filter( 'woocommerce_cart_item_price', array( __CLASS__, 'format_discounted_cart_item_price' ), 20, 3 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_cart_item_badge' ), 15, 2 );

		add_action( 'wp_ajax_' . self::AJAX_ADD_FBT, array( __CLASS__, 'ajax_add_fbt_bundle' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_ADD_FBT, array( __CLASS__, 'ajax_add_fbt_bundle' ) );

		add_shortcode( 'veltron_tiered_pricing', array( __CLASS__, 'shortcode_tiered' ) );
		add_shortcode( 'veltron_fbt', array( __CLASS__, 'shortcode_fbt' ) );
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
			__( 'Bundles & Bulk Pricing', 'wsp-elementor-product' ),
			__( 'Bundles & Bulk Pricing', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Parse compact tier definition lines (`3:10`, `5:15`, `10:22`).
	 *
	 * @return array<int, array{min_qty: int, discount_pct: float}>
	 */
	public static function parse_tiers( string $raw ): array {
		$tiers = array();
		foreach ( preg_split( '/[\r\n,;]+/', $raw ) as $line ) {
			$line = trim( (string) $line );
			if ( '' === $line || false === strpos( $line, ':' ) ) {
				continue;
			}
			list( $q, $p ) = array_map( 'trim', explode( ':', $line, 2 ) );
			$qty = max( 2, absint( $q ) );
			$pct = max( 0.5, min( 80.0, (float) $p ) );
			if ( $qty >= 2 && $pct > 0 ) {
				$tiers[ $qty ] = array(
					'min_qty'      => $qty,
					'discount_pct' => $pct,
				);
			}
		}
		ksort( $tiers );
		return array_values( $tiers );
	}

	/**
	 * Find Polylang original/sibling product ID if current product is a translation without direct meta.
	 */
	private static function get_meta_with_polylang_fallback( int $pid, string $meta_key ): string {
		$val = trim( (string) get_post_meta( $pid, $meta_key, true ) );
		if ( '' !== $val ) {
			return $val;
		}
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$tr_map = pll_get_post_translations( $pid );
			if ( is_array( $tr_map ) ) {
				$def = function_exists( 'pll_default_language' ) ? (string) pll_default_language( 'slug' ) : '';
				if ( '' !== $def && ! empty( $tr_map[ $def ] ) && (int) $tr_map[ $def ] !== $pid ) {
					$def_val = trim( (string) get_post_meta( (int) $tr_map[ $def ], $meta_key, true ) );
					if ( '' !== $def_val ) {
						return $def_val;
					}
				}
				foreach ( $tr_map as $sib_id ) {
					$sib_id = (int) $sib_id;
					if ( $sib_id > 0 && $sib_id !== $pid ) {
						$sv = trim( (string) get_post_meta( $sib_id, $meta_key, true ) );
						if ( '' !== $sv ) {
							return $sv;
						}
					}
				}
			}
		}
		return '';
	}

	/**
	 * Find matching Category Rule (supports parent categories & Polylang translated terms).
	 *
	 * @return array<string, mixed>|null
	 */
	private static function get_matching_category_rule( int $pid ): ?array {
		$cfg   = self::get_config();
		$rules = isset( $cfg['category_rules'] ) && is_array( $cfg['category_rules'] ) ? $cfg['category_rules'] : array();
		if ( empty( $rules ) ) {
			return null;
		}
		$term_ids = wp_get_post_terms( $pid, 'product_cat', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $term_ids ) || empty( $term_ids ) ) {
			return null;
		}
		foreach ( $term_ids as $tid ) {
			$tid = (int) $tid;
			if ( isset( $rules[ $tid ] ) && is_array( $rules[ $tid ] ) ) {
				return $rules[ $tid ];
			}
			// Check Polylang default-language equivalent of this category term.
			if ( function_exists( 'pll_get_term' ) && function_exists( 'pll_default_language' ) ) {
				$def_tid = (int) pll_get_term( $tid, (string) pll_default_language( 'slug' ) );
				if ( $def_tid > 0 && isset( $rules[ $def_tid ] ) && is_array( $rules[ $def_tid ] ) ) {
					return $rules[ $def_tid ];
				}
			}
		}
		return null;
	}

	/**
	 * Resolve effective quantity tiers for a given product ID (Product > Category > Global Storewide).
	 *
	 * @return array<int, array{min_qty: int, discount_pct: float}>
	 */
	public static function get_product_tiers( int $product_id ): array {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_tiered'] ?? 'yes' ) || $product_id <= 0 ) {
			return array();
		}
		if ( 'yes' === get_post_meta( $product_id, '_wsp_tiered_disabled', true ) ) {
			return array();
		}

		// 1. Per-product rule (with Polylang sibling fallback).
		$raw = self::get_meta_with_polylang_fallback( $product_id, '_wsp_tiered_rules' );
		if ( '' !== $raw ) {
			return self::parse_tiers( $raw );
		}

		// 2. Category-level rule.
		$cat_rule = self::get_matching_category_rule( $product_id );
		if ( $cat_rule && ! empty( $cat_rule['tiers_raw'] ) ) {
			return self::parse_tiers( (string) $cat_rule['tiers_raw'] );
		}

		// 3. Global storewide fallback.
		if ( 'all_products' === ( $cfg['tiered_scope'] ?? 'per_product_only' ) ) {
			return self::parse_tiers( (string) ( $cfg['default_tiers_raw'] ?? '' ) );
		}

		return array();
	}

	/**
	 * Resolve FBT bundle products & discount for a given main product (Product > Category > Cross-sells / Smart Auto).
	 *
	 * @return array{discount_pct: float, items: array<int, \WC_Product>}
	 */
	public static function get_product_fbt_bundle( \WC_Product $product ): array {
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['enable_fbt'] ?? 'yes' ) ) {
			return array( 'discount_pct' => 0.0, 'items' => array() );
		}
		$pid = (int) $product->get_id();
		if ( $pid <= 0 || $product->is_type( 'grouped' ) || $product->is_type( 'external' ) ) {
			return array( 'discount_pct' => 0.0, 'items' => array() );
		}

		$lang     = self::current_lang();
		$limit    = max( 1, min( 5, (int) ( $cfg['fbt_limit'] ?? 3 ) ) );
		$meta_pct = self::get_meta_with_polylang_fallback( $pid, '_wsp_fbt_discount_pct' );
		$raw_ids  = self::get_meta_with_polylang_fallback( $pid, '_wsp_fbt_product_ids' );
		$cat_rule = self::get_matching_category_rule( $pid );

		if ( '' !== $meta_pct ) {
			$disc_pct = max( 0.0, min( 80.0, (float) $meta_pct ) );
		} elseif ( $cat_rule && isset( $cat_rule['fbt_discount'] ) && '' !== (string) $cat_rule['fbt_discount'] ) {
			$disc_pct = max( 0.0, min( 80.0, (float) $cat_rule['fbt_discount'] ) );
		} else {
			$disc_pct = max( 0.0, min( 80.0, (float) ( $cfg['fbt_default_discount'] ?? 10 ) ) );
		}

		$cand_ids = array();
		if ( '' !== $raw_ids ) {
			foreach ( preg_split( '/[\s,;]+/', $raw_ids ) as $rid ) {
				$cid = absint( $rid );
				if ( $cid > 0 ) {
					$cand_ids[] = $cid;
				}
			}
		} elseif ( $cat_rule && ! empty( $cat_rule['fbt_ids'] ) && is_array( $cat_rule['fbt_ids'] ) ) {
			$cand_ids = array_map( 'absint', $cat_rule['fbt_ids'] );
		} elseif ( 'yes' === ( $cfg['fbt_auto_fallback'] ?? 'yes' ) ) {
			$cand_ids = array_map( 'absint', (array) $product->get_cross_sell_ids() );
			if ( empty( $cand_ids ) && class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
				$cand_ids = Smart_Recommendations::get_smart_related_ids( $pid, $limit + 2 );
			}
		}

		$excluded_main = array( $pid => true );
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$tr_sibs = pll_get_post_translations( $pid );
			if ( is_array( $tr_sibs ) ) {
				foreach ( $tr_sibs as $sib_id ) {
					$excluded_main[ (int) $sib_id ] = true;
				}
			}
		}

		$items = array();
		$seen  = array();
		foreach ( array_unique( $cand_ids ) as $cid ) {
			$cid = (int) $cid;
			if ( isset( $excluded_main[ $cid ] ) ) {
				continue;
			}
			if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
				$cid = Polylang_Compat::translate_post_id( $cid, $lang );
			}
			if ( $cid <= 0 || isset( $excluded_main[ $cid ] ) || isset( $seen[ $cid ] ) ) {
				continue;
			}
			$seen[ $cid ] = true;
			$cp           = wc_get_product( $cid );
			if (
				$cp instanceof \WC_Product
				&& 'publish' === $cp->get_status()
				&& ! post_password_required( $cid )
				&& $cp->is_purchasable()
				&& $cp->is_in_stock()
				&& $cp->is_type( 'simple' )
				&& (float) $cp->get_price() > 0
			) {
				$items[] = $cp;
				if ( count( $items ) >= $limit ) {
					break;
				}
			}
		}

		return array(
			'discount_pct' => $disc_pct,
			'items'        => $items,
		);
	}

	/**
	 * Hook into WooCommerce Single Product add-to-cart form for Tiered Bulk Pricing.
	 *
	 * @param \WC_Product|null $passed_product Optional product passed from custom wsp_* hook.
	 */
	public static function render_standard_tiered_hook( $passed_product = null ): void {
		global $product;
		$target = ( $passed_product instanceof \WC_Product ) ? $passed_product : $product;
		if ( $target instanceof \WC_Product ) {
			echo self::render_tiered_pricing_box( $target ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Hook after WooCommerce add-to-cart form for Frequently Bought Together.
	 *
	 * @param \WC_Product|null $passed_product Optional product passed from custom wsp_* hook.
	 */
	public static function render_standard_fbt_hook( $passed_product = null ): void {
		global $product;
		$target = ( $passed_product instanceof \WC_Product ) ? $passed_product : $product;
		if ( $target instanceof \WC_Product ) {
			echo self::render_fbt_box( $target ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/**
	 * Shortcode [veltron_tiered_pricing].
	 */
	public static function shortcode_tiered(): string {
		global $product;
		return ( $product instanceof \WC_Product ) ? self::render_tiered_pricing_box( $product ) : '';
	}

	/**
	 * Shortcode [veltron_fbt].
	 */
	public static function shortcode_fbt(): string {
		global $product;
		return ( $product instanceof \WC_Product ) ? self::render_fbt_box( $product ) : '';
	}

	/**
	 * Render interactive Tiered Bulk Pricing cards (Variable-product & Polylang aware).
	 */
	public static function render_tiered_pricing_box( \WC_Product $product ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$pid = (int) $product->get_id();
		if ( $pid <= 0 || isset( self::$rendered[ 'tier_' . $pid ] ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return '';
		}
		$tiers = self::get_product_tiers( $pid );
		if ( empty( $tiers ) ) {
			return '';
		}
		$base_price = (float) $product->get_price();
		if ( $base_price <= 0 ) {
			return '';
		}
		self::$rendered[ 'tier_' . $pid ] = true;
		$cfg     = self::get_config();
		$lang    = self::current_lang();
		$dict    = self::get_localized_defaults( $lang );
		$heading = self::resolve_ui_text( 'tiered_heading', $cfg, $lang );
		$sym     = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		$pos     = get_option( 'woocommerce_currency_pos', 'left' );
		$decs    = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$last_i  = count( $tiers ) - 1;

		ob_start();
		?>
		<div class="wsp-tiered-box" data-wsp-tiered-box data-base-price="<?php echo esc_attr( (string) $base_price ); ?>" data-cur-sym="<?php echo esc_attr( $sym ); ?>" data-cur-pos="<?php echo esc_attr( (string) $pos ); ?>" data-cur-decs="<?php echo esc_attr( (string) $decs ); ?>" data-each="<?php echo esc_attr( $dict['each_suffix'] ); ?>">
			<div class="wsp-tiered-head">
				<strong><?php echo esc_html( $heading ); ?></strong>
				<span class="wsp-tiered-hint"><?php echo esc_html( $dict['tiered_hint'] ); ?></span>
			</div>
			<div class="wsp-tiered-grid">
				<?php foreach ( $tiers as $t_idx => $t ) : ?>
					<?php
					$q       = (int) $t['min_qty'];
					$pct     = (float) $t['discount_pct'];
					$unit    = round( $base_price * ( 1 - ( $pct / 100 ) ), $decs );
					$is_best = ( $last_i > 0 && $t_idx === $last_i );
					?>
					<button type="button" class="wsp-tier-card<?php echo $is_best ? ' is-best-value' : ''; ?>" data-wsp-tier-qty="<?php echo esc_attr( (string) $q ); ?>" data-wsp-tier-pct="<?php echo esc_attr( (string) $pct ); ?>">
						<?php if ( $is_best ) : ?>
							<span class="wsp-tier-best-tag"><?php echo esc_html( $dict['best_value'] ); ?></span>
						<?php endif; ?>
						<span class="wsp-tier-qty"><?php echo esc_html( $q . '+ ' . $dict['pcs_suffix'] ); ?></span>
						<span class="wsp-tier-badge">-<?php echo esc_html( rtrim( rtrim( number_format( $pct, 1 ), '0' ), '.' ) ); ?>%</span>
						<span class="wsp-tier-unit" data-wsp-tier-unit><?php echo wp_kses_post( wc_price( $unit ) ); ?><small>/<?php echo esc_html( $dict['each_suffix'] ); ?></small></span>
					</button>
				<?php endforeach; ?>
			</div>
		</div>
		<script>
		(function(){
			if (window.__wspTieredBound) return;
			window.__wspTieredBound = true;
			function formatCur(val, box){
				var sym  = (box && box.getAttribute('data-cur-sym')) || '$';
				var pos  = (box && box.getAttribute('data-cur-pos')) || 'left';
				var decs = parseInt((box && box.getAttribute('data-cur-decs')) || '2', 10);
				var num  = Number(val || 0).toFixed(decs);
				if (pos === 'right') return num + sym;
				if (pos === 'right_space') return num + ' ' + sym;
				if (pos === 'left_space') return sym + ' ' + num;
				return sym + num;
			}
			document.addEventListener('click', function(ev){
				var card = ev.target && ev.target.closest ? ev.target.closest('[data-wsp-tier-qty]') : null;
				if (!card) return;
				ev.preventDefault();
				var box = card.closest('[data-wsp-tiered-box]');
				var qty = parseInt(card.getAttribute('data-wsp-tier-qty') || '1', 10);
				var form = (box && box.closest('form.cart')) || document.querySelector('form.cart');
				if (form) {
					var inp = form.querySelector('input.qty, input[name="quantity"]');
					if (inp) {
						inp.value = String(qty);
						inp.dispatchEvent(new Event('change', { bubbles: true }));
					}
				}
				if (box) {
					box.querySelectorAll('.wsp-tier-card').forEach(function(c){ c.classList.remove('is-selected'); });
					card.classList.add('is-selected');
				}
			});
			// Automatically highlight matching tier when quantity changes & recalculate variable prices.
			document.addEventListener('change', function(ev){
				var qInp = ev.target && ev.target.matches ? (ev.target.matches('form.cart input.qty, form.cart input[name="quantity"]') ? ev.target : null) : null;
				if (!qInp) return;
				var q = parseInt(qInp.value || '1', 10);
				document.querySelectorAll('[data-wsp-tiered-box]').forEach(function(box){
					var bestCard = null;
					box.querySelectorAll('.wsp-tier-card').forEach(function(c){
						c.classList.remove('is-selected');
						var minQ = parseInt(c.getAttribute('data-wsp-tier-qty') || '0', 10);
						if (q >= minQ) bestCard = c;
					});
					if (bestCard) bestCard.classList.add('is-selected');
				});
			});
			if (window.jQuery) {
				window.jQuery('form.variations_form').on('found_variation', function(ev, variation){
					if (!variation || !variation.display_price) return;
					var vp = parseFloat(variation.display_price);
					if (!(vp > 0)) return;
					var form = this;
					form.querySelectorAll('[data-wsp-tiered-box]').forEach(function(box){
						var ea = box.getAttribute('data-each') || 'ea';
						box.setAttribute('data-base-price', String(vp));
						box.querySelectorAll('[data-wsp-tier-qty]').forEach(function(c){
							var pct = parseFloat(c.getAttribute('data-wsp-tier-pct') || '0');
							var uEl = c.querySelector('[data-wsp-tier-unit]');
							if (uEl) {
								uEl.innerHTML = '<span>' + formatCur(vp * (1 - pct / 100), box) + '</span><small>/' + ea + '</small>';
							}
						});
					});
				});
			}
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render interactive Frequently Bought Together (FBT) Bundle Box with synchronized CSS & Polylang support.
	 */
	public static function render_fbt_box( \WC_Product $product ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$pid = (int) $product->get_id();
		if ( $pid <= 0 || isset( self::$rendered[ 'fbt_' . $pid ] ) || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			return '';
		}
		$bundle = self::get_product_fbt_bundle( $product );
		if ( empty( $bundle['items'] ) ) {
			return '';
		}
		$main_price = (float) $product->get_price();
		if ( $main_price <= 0 ) {
			return '';
		}
		self::$rendered[ 'fbt_' . $pid ] = true;
		$cfg       = self::get_config();
		$lang      = self::current_lang();
		$dict      = self::get_localized_defaults( $lang );
		$heading   = self::resolve_ui_text( 'fbt_heading', $cfg, $lang );
		$disc_pct  = (float) $bundle['discount_pct'];
		$disc_str  = rtrim( rtrim( number_format( $disc_pct, 1 ), '0' ), '.' );
		$all_prods = array_merge( array( $product ), $bundle['items'] );
		$ajax_url  = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_ajax_url() : admin_url( 'admin-ajax.php' );
		$nonce     = wp_create_nonce( 'wsp_ajax_nonce' );
		$sym       = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		$pos       = get_option( 'woocommerce_currency_pos', 'left' );
		$decs      = function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 2;
		$preselect = ( 'yes' === ( $cfg['fbt_preselect_companions'] ?? 'no' ) );
		$total_raw = 0.0;
		$sel_count = 0;
		foreach ( $all_prods as $idx => $p_it ) {
			if ( 0 === $idx || $preselect ) {
				$total_raw += (float) $p_it->get_price();
				$sel_count++;
			}
		}
		$has_bundle = ( $sel_count >= 2 && $disc_pct > 0 );
		$total_net  = $has_bundle ? round( $total_raw * ( 1 - ( $disc_pct / 100 ) ), $decs ) : round( $total_raw, $decs );
		$you_save   = $has_bundle ? max( 0.0, round( $total_raw - $total_net, $decs ) ) : 0.0;

		ob_start();
		?>
		<section class="wsp-fbt-box" data-wsp-fbt-box data-main-id="<?php echo esc_attr( (string) $pid ); ?>" data-is-variable="<?php echo $product->is_type( 'variable' ) ? '1' : '0'; ?>" data-select-opt="<?php echo esc_attr( $dict['select_opt'] ); ?>" data-discount-pct="<?php echo esc_attr( (string) $disc_pct ); ?>" data-cur-sym="<?php echo esc_attr( $sym ); ?>" data-cur-pos="<?php echo esc_attr( (string) $pos ); ?>" data-cur-decs="<?php echo esc_attr( (string) $decs ); ?>">
			<div class="wsp-fbt-head">
				<h3><?php echo esc_html( $heading ); ?></h3>
				<?php if ( $disc_pct > 0 ) : ?>
					<span class="wsp-fbt-pill"><?php echo esc_html( str_replace( '{pct}', $disc_str, $dict['bundle_save'] ) ); ?></span>
				<?php endif; ?>
			</div>
			<div class="wsp-fbt-items">
				<?php foreach ( $all_prods as $idx => $p_it ) : ?>
					<?php
					$ipid    = (int) $p_it->get_id();
					$iprc    = (float) $p_it->get_price();
					$img     = $p_it->get_image_id() ? wp_get_attachment_image_url( $p_it->get_image_id(), 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
					$is_m    = ( 0 === $idx );
					$checked = $is_m || $preselect;
					?>
					<label class="wsp-fbt-item<?php echo $checked ? ' is-selected' : ''; ?><?php echo $is_m ? ' is-main' : ''; ?>">
						<input type="checkbox" class="wsp-fbt-check" value="<?php echo esc_attr( (string) $ipid ); ?>" data-price="<?php echo esc_attr( (string) $iprc ); ?>" <?php echo $checked ? 'checked ' : ''; ?><?php echo $is_m ? 'disabled data-locked="1"' : ''; ?> />
						<img src="<?php echo esc_url( (string) $img ); ?>" alt="<?php echo esc_attr( $p_it->get_name() ); ?>" loading="lazy" />
						<span class="wsp-fbt-info">
							<span class="wsp-fbt-name"><?php echo $is_m ? esc_html( $dict['this_item'] ) . ' ' : ''; ?><?php echo esc_html( $p_it->get_name() ); ?></span>
							<span class="wsp-fbt-price"><?php echo wp_kses_post( wc_price( $iprc ) ); ?></span>
						</span>
					</label>
				<?php endforeach; ?>
			</div>
			<div class="wsp-fbt-footer">
				<div class="wsp-fbt-total">
					<span class="wsp-fbt-total-lbl"><?php echo esc_html( $dict['bundle_price'] ); ?></span>
					<?php if ( $disc_pct > 0 ) : ?>
						<del class="wsp-fbt-raw" <?php echo ! $has_bundle ? 'hidden' : ''; ?>><?php echo wp_kses_post( wc_price( $total_raw ) ); ?></del>
					<?php endif; ?>
					<strong class="wsp-fbt-net"><?php echo wp_kses_post( wc_price( $total_net ) ); ?></strong>
					<?php if ( $disc_pct > 0 ) : ?>
						<span class="wsp-fbt-save-tag" data-wsp-fbt-save <?php echo $you_save <= 0 ? 'hidden' : ''; ?>>(<?php echo esc_html( $dict['you_save'] ); ?> <span data-wsp-fbt-save-amt><?php echo wp_kses_post( wc_price( $you_save ) ); ?></span>)</span>
					<?php endif; ?>
				</div>
				<button type="button" class="wsp-fbt-btn" data-wsp-fbt-add <?php echo $sel_count < 2 ? 'disabled' : ''; ?>><?php echo esc_html( $dict['add_bundle'] ); ?></button>
			</div>
			<div class="wsp-fbt-msg" aria-live="polite"></div>
		</section>
		<script>
		(function(){
			if (window.__wspFbtBound) return;
			window.__wspFbtBound = true;
			function formatCur(val, box){
				var sym  = (box && box.getAttribute('data-cur-sym')) || '$';
				var pos  = (box && box.getAttribute('data-cur-pos')) || 'left';
				var decs = parseInt((box && box.getAttribute('data-cur-decs')) || '2', 10);
				var num  = Number(val || 0).toFixed(decs);
				if (pos === 'right') return num + sym;
				if (pos === 'right_space') return num + ' ' + sym;
				if (pos === 'left_space') return sym + ' ' + num;
				return sym + num;
			}
			function recalcFbtBox(box){
				if (!box) return;
				var pct = parseFloat(box.getAttribute('data-discount-pct') || '0');
				var raw = 0;
				var cnt = 0;
				box.querySelectorAll('.wsp-fbt-check:checked').forEach(function(c){
					raw += parseFloat(c.getAttribute('data-price') || '0');
					cnt++;
				});
				var hasBundle = (cnt >= 2 && pct > 0);
				var net = hasBundle ? raw * (1 - (pct / 100)) : raw;
				var save = hasBundle ? Math.max(0, raw - net) : 0;
				var rawEl    = box.querySelector('.wsp-fbt-raw');
				var netEl    = box.querySelector('.wsp-fbt-net');
				var saveWrap = box.querySelector('[data-wsp-fbt-save]');
				var saveEl   = box.querySelector('[data-wsp-fbt-save-amt]');
				var btn      = box.querySelector('[data-wsp-fbt-add]');
				if (rawEl) {
					rawEl.textContent = formatCur(raw, box);
					rawEl.hidden = !hasBundle;
				}
				if (netEl) netEl.textContent = formatCur(net, box);
				if (saveEl) saveEl.textContent = formatCur(save, box);
				if (saveWrap) saveWrap.hidden = (!hasBundle || save <= 0);
				if (btn) btn.disabled = (cnt < 2 || '1' === box.getAttribute('data-busy'));
			}
			function applyFbtFragments(fragments){
				if (!fragments || typeof fragments !== 'object') return;
				Object.keys(fragments).forEach(function(selector){
					var html = fragments[selector];
					if (typeof html !== 'string') return;
					document.querySelectorAll(selector).forEach(function(node){
						var tmp = document.createElement('div');
						tmp.innerHTML = html;
						if (tmp.children.length === 1 && tmp.firstElementChild) {
							node.replaceWith(tmp.firstElementChild);
						} else {
							node.innerHTML = html;
						}
					});
				});
			}
			document.addEventListener('change', function(ev){
				var cb = ev.target && ev.target.closest ? ev.target.closest('.wsp-fbt-check') : null;
				if (!cb) return;
				var itemLbl = cb.closest('.wsp-fbt-item');
				if (itemLbl) itemLbl.classList.toggle('is-selected', !!cb.checked);
				recalcFbtBox(cb.closest('[data-wsp-fbt-box]'));
			});
			if (window.jQuery) {
				window.jQuery(document).on('found_variation', 'form.variations_form', function(ev, variation){
					if (!variation || !variation.display_price) return;
					var vp = parseFloat(variation.display_price);
					if (!(vp > 0)) return;
					var scope = this.closest('.wsp-product-page, .summary, .elementor-widget-container') || document;
					var boxes = scope.querySelectorAll ? scope.querySelectorAll('[data-wsp-fbt-box][data-is-variable="1"]') : [];
					if (!boxes.length) boxes = document.querySelectorAll('[data-wsp-fbt-box][data-is-variable="1"]');
					boxes.forEach(function(box){
						var mainCb = box.querySelector('.wsp-fbt-item.is-main .wsp-fbt-check');
						var mainPr = box.querySelector('.wsp-fbt-item.is-main .wsp-fbt-price');
						if (mainCb) mainCb.setAttribute('data-price', String(vp));
						if (mainPr) mainPr.textContent = formatCur(vp, box);
						recalcFbtBox(box);
					});
				});
			}
			document.addEventListener('click', function(ev){
				var btn = ev.target && ev.target.closest ? ev.target.closest('[data-wsp-fbt-add]') : null;
				if (!btn || btn.disabled) return;
				ev.preventDefault();
				ev.stopPropagation();
				var box = btn.closest('[data-wsp-fbt-box]');
				if (!box || '1' === box.getAttribute('data-busy')) return;
				var ids = [];
				box.querySelectorAll('.wsp-fbt-check:checked').forEach(function(c){
					if (c.value) ids.push(String(c.value));
				});
				if (ids.length < 2) {
					recalcFbtBox(box);
					return;
				}
				var msgEl = box.querySelector('.wsp-fbt-msg');
				var mainId = box.getAttribute('data-main-id') || '0';
				var isVar  = ('1' === box.getAttribute('data-is-variable'));
				var fd = new FormData();
				if (isVar) {
					var scope = box.closest('.wsp-product-page, .summary') || document;
					var vForm = scope.querySelector('form.variations_form') || document.querySelector('form.variations_form');
					var vInp  = vForm ? vForm.querySelector('input.variation_id') : null;
					var varId = vInp ? parseInt(vInp.value || '0', 10) : 0;
					if (!(varId > 0)) {
						if (msgEl) {
							msgEl.textContent = box.getAttribute('data-select-opt') || 'Please select product options first.';
							msgEl.className = 'wsp-fbt-msg is-err';
						}
						return;
					}
					fd.append('main_variation_id', String(varId));
					if (vForm) {
						vForm.querySelectorAll('[name^="attribute_"]').forEach(function(el){
							if (el.name) fd.append(el.name, el.value || '');
						});
					}
				}
				box.setAttribute('data-busy', '1');
				btn.disabled = true;
				var tok = 'fbt_' + Date.now().toString(36) + '_' + Math.random().toString(36).slice(2, 9);
				fd.append('action', '<?php echo esc_js( self::AJAX_ADD_FBT ); ?>');
				fd.append('nonce', '<?php echo esc_js( $nonce ); ?>');
				fd.append('main_id', mainId);
				fd.append('product_ids', ids.join(','));
				fd.append('wsp_fbt_token', tok);
				fd.append('lang', '<?php echo esc_js( $lang ); ?>');
				fetch('<?php echo esc_url_raw( $ajax_url ); ?>', { method:'POST', body:fd, credentials:'same-origin' })
					.then(function(r){ return r.json(); })
					.then(function(res){
						box.removeAttribute('data-busy');
						recalcFbtBox(box);
						if (res && res.success) {
							var d = res.data || {};
							if (msgEl) { msgEl.textContent = d.message || 'Bundle added!'; msgEl.className = 'wsp-fbt-msg is-ok'; }
							if (d.fragments) {
								applyFbtFragments(d.fragments);
							}
							if (window.jQuery) {
								var $b = window.jQuery(document.body);
								if (d.fragments) {
									$b.trigger('added_to_cart', [d.fragments, d.cart_hash || '', window.jQuery(btn)]);
								} else {
									$b.trigger('wc_fragment_refresh').trigger('added_to_cart');
								}
							}
							document.dispatchEvent(new CustomEvent('wsp_cart_updated', { detail: d }));
						} else if (msgEl) {
							msgEl.textContent = (res && res.data && res.data.message) || 'Could not add bundle';
							msgEl.className = 'wsp-fbt-msg is-err';
						}
					})
					.catch(function(){
						box.removeAttribute('data-busy');
						recalcFbtBox(box);
					});
			});
		})();
		</script>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: Add selected FBT bundle products to WooCommerce cart with strict validation,
	 * main-item deduplication (upgrades existing main cart item instead of creating duplicates),
	 * variable main product support, and fresh WooCommerce mini-cart fragments.
	 */
	public static function ajax_add_fbt_bundle(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		if ( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			Polylang_Compat::maybe_reload_domain();
		}
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => __( 'Cart is unavailable.', 'wsp-elementor-product' ) ), 400 );
		}

		// Idempotency guard against duplicate FBT submission within 25s.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$fbt_tok   = isset( $_POST['wsp_fbt_token'] ) ? sanitize_key( wp_unslash( (string) $_POST['wsp_fbt_token'] ) ) : '';
		$tok_key   = '';
		if ( '' !== $fbt_tok ) {
			$sess_id = ( WC()->session && method_exists( WC()->session, 'get_customer_id' ) ) ? (string) WC()->session->get_customer_id() : (string) get_current_user_id();
			$tok_key = 'wsp_fbt_tok_' . md5( $sess_id . ':' . $fbt_tok );
			$cached  = get_transient( $tok_key );
			if ( is_array( $cached ) ) {
				wp_send_json_success( $cached );
			}
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$main_id = isset( $_POST['main_id'] ) ? absint( wp_unslash( $_POST['main_id'] ) ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_ids = isset( $_POST['product_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['product_ids'] ) ) : '';
		$req_ids = array_values( array_unique( array_filter( array_map( 'absint', explode( ',', $raw_ids ) ) ) ) );

		$main_prod = $main_id > 0 ? wc_get_product( $main_id ) : null;
		if ( ! ( $main_prod instanceof \WC_Product ) || 'publish' !== $main_prod->get_status() || post_password_required( $main_id ) || ! $main_prod->is_purchasable() || ! $main_prod->is_in_stock() ) {
			wp_send_json_error( array( 'message' => __( 'Main product is unavailable.', 'wsp-elementor-product' ) ), 400 );
		}

		$lang   = self::current_lang();
		$dict   = self::get_localized_defaults( $lang );
		$bundle = self::get_product_fbt_bundle( $main_prod );

		// Build strict whitelist of allowed companion IDs belonging ONLY to this main product's FBT box.
		$allowed_companion_ids = array();
		foreach ( (array) ( $bundle['items'] ?? array() ) as $b_item ) {
			if ( $b_item instanceof \WC_Product ) {
				$allowed_companion_ids[] = (int) $b_item->get_id();
			}
		}

		$companion_ids = array();
		foreach ( $req_ids as $rid ) {
			if ( $rid !== $main_id && in_array( $rid, $allowed_companion_ids, true ) ) {
				$companion_ids[] = $rid;
			}
		}

		if ( ! in_array( $main_id, $req_ids, true ) || empty( $companion_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'Please select at least 2 products for the bundle.', 'wsp-elementor-product' ) ), 400 );
		}

		// Validate variable main product variation selection if applicable.
		$main_var_id    = 0;
		$main_var_attrs = array();
		if ( $main_prod->is_type( 'variable' ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$main_var_id = isset( $_POST['main_variation_id'] ) ? absint( wp_unslash( $_POST['main_variation_id'] ) ) : 0;
			$var_obj     = $main_var_id > 0 ? wc_get_product( $main_var_id ) : null;
			if ( ! ( $var_obj instanceof \WC_Product_Variation ) || (int) $var_obj->get_parent_id() !== $main_id || ! $var_obj->is_purchasable() || ! $var_obj->is_in_stock() ) {
				wp_send_json_error( array( 'message' => $dict['select_opt'] ), 400 );
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			foreach ( $_POST as $pk => $pv ) {
				$ck = sanitize_text_field( wp_unslash( (string) $pk ) );
				if ( 0 === strpos( $ck, 'attribute_' ) ) {
					$main_var_attrs[ $ck ] = sanitize_text_field( wp_unslash( (string) $pv ) );
				}
			}
			if ( empty( $main_var_attrs ) && method_exists( $var_obj, 'get_variation_attributes' ) ) {
				$main_var_attrs = (array) $var_obj->get_variation_attributes();
			}
		}

		$disc_pct = (float) ( $bundle['discount_pct'] ?? 0.0 );
		$group_id = substr( md5( $main_id . ':' . $main_var_id . ':' . implode( '-', $companion_ids ) . ':' . microtime( true ) ), 0, 10 );

		// Pre-validate all selected companion products before mutating the cart.
		$valid_companions = array();
		foreach ( $companion_ids as $cid ) {
			$cp = wc_get_product( $cid );
			if ( $cp instanceof \WC_Product && 'publish' === $cp->get_status() && ! post_password_required( $cid ) && $cp->is_purchasable() && $cp->is_in_stock() && $cp->is_type( 'simple' ) ) {
				$valid_companions[] = $cp;
			}
		}
		if ( empty( $valid_companions ) ) {
			wp_send_json_error( array( 'message' => __( 'Selected bundle products could not be added.', 'wsp-elementor-product' ) ), 400 );
		}

		$added = 0;

		// Smart Deduplication: if the shopper already added the main product to the cart moments ago via standard ATC,
		// upgrade 1 unit of that existing line into this FBT bundle rather than adding an unwanted duplicate main product!
		$upgraded_main = false;
		$main_unit_src = $main_var_id > 0 ? wc_get_product( $main_var_id ) : $main_prod;
		$main_base_p   = $main_unit_src ? (float) $main_unit_src->get_price() : (float) $main_prod->get_price();

		foreach ( WC()->cart->get_cart() as $ckey => $citem ) {
			if (
				(int) ( $citem['product_id'] ?? 0 ) === $main_id
				&& (int) ( $citem['variation_id'] ?? 0 ) === $main_var_id
				&& empty( $citem['_wsp_fbt_bundle'] )
				&& empty( $citem['_wsp_auto_free_gift'] )
				&& empty( $citem['_wsp_order_bump'] )
			) {
				$cur_q = max( 1, (int) ( $citem['quantity'] ?? 1 ) );
				if ( 1 === $cur_q ) {
					WC()->cart->remove_cart_item( $ckey );
				} else {
					WC()->cart->set_quantity( $ckey, $cur_q - 1, false );
				}
				$mkey = WC()->cart->add_to_cart(
					$main_id,
					1,
					$main_var_id,
					$main_var_attrs,
					array(
						'_wsp_fbt_bundle'       => $group_id,
						'_wsp_fbt_discount_pct' => $disc_pct,
						'_wsp_base_unit_price'  => $main_base_p,
					)
				);
				if ( $mkey ) {
					$upgraded_main = true;
					$added++;
				}
				break;
			}
		}

		if ( ! $upgraded_main ) {
			$mkey = WC()->cart->add_to_cart(
				$main_id,
				1,
				$main_var_id,
				$main_var_attrs,
				array(
					'_wsp_fbt_bundle'       => $group_id,
					'_wsp_fbt_discount_pct' => $disc_pct,
					'_wsp_base_unit_price'  => $main_base_p,
				)
			);
			if ( ! $mkey ) {
				wp_send_json_error( array( 'message' => __( 'Main product could not be added to cart.', 'wsp-elementor-product' ) ), 400 );
			}
			$added++;
			if ( class_exists( __NAMESPACE__ . '\\Revenue_Attribution' ) ) {
				Revenue_Attribution::track_source_event( 'fbt_bundle', $main_id, $main_base_p );
			}
		}

		foreach ( $valid_companions as $cp ) {
			$cid = (int) $cp->get_id();
			$key = WC()->cart->add_to_cart(
				$cid,
				1,
				0,
				array(),
				array(
					'_wsp_fbt_bundle'       => $group_id,
					'_wsp_fbt_discount_pct' => $disc_pct,
					'_wsp_base_unit_price'  => (float) $cp->get_price(),
				)
			);
			if ( $key ) {
				$added++;
				if ( class_exists( __NAMESPACE__ . '\\Revenue_Attribution' ) ) {
					Revenue_Attribution::track_source_event( 'fbt_bundle', $cid, (float) $cp->get_price() );
				}
			}
		}

		if ( $added < 2 ) {
			wp_send_json_error( array( 'message' => __( 'Selected bundle products could not be added.', 'wsp-elementor-product' ) ), 400 );
		}

		if ( method_exists( WC()->cart, 'maybe_set_cart_cookies' ) ) {
			WC()->cart->maybe_set_cart_cookies();
		}
		WC()->cart->calculate_totals();

		ob_start();
		woocommerce_mini_cart();
		$mini_cart = ob_get_clean();

		$fragments = apply_filters(
			'woocommerce_add_to_cart_fragments',
			array(
				'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
			)
		);

		$payload = array(
			'added'      => $added,
			'message'    => $dict['added_ok'],
			'fragments'  => $fragments,
			'cart_hash'  => WC()->cart->get_cart_hash(),
			'cart_count' => WC()->cart->get_cart_contents_count(),
		);
		if ( '' !== $tok_key ) {
			set_transient( $tok_key, $payload, 25 );
		}

		wp_send_json_success( $payload );
	}

	/**
	 * Format discounted unit price in Cart & Mini-Cart rows so shoppers clearly see bundle/tier savings.
	 *
	 * @param mixed $price_html    Default unit price HTML.
	 * @param mixed $cart_item     Cart item array.
	 * @param mixed $cart_item_key Cart item key.
	 */
	public static function format_discounted_cart_item_price( $price_html, $cart_item = array(), $cart_item_key = '' ): string {
		unset( $cart_item_key );
		$price_str = is_string( $price_html ) ? $price_html : '';
		if ( ! is_array( $cart_item ) ) {
			return $price_str;
		}
		$pct  = (float) ( $cart_item['_wsp_active_discount_pct'] ?? 0 );
		$base = (float) ( $cart_item['_wsp_base_unit_price'] ?? 0 );
		$p    = $cart_item['data'] ?? null;
		if ( $pct <= 0 || $base <= 0 || ! ( $p instanceof \WC_Product ) ) {
			return $price_str;
		}
		$cur = (float) $p->get_price();
		if ( $cur >= $base || $cur <= 0 ) {
			return $price_str;
		}
		return (string) wc_format_sale_price( wc_price( $base ), wc_price( $cur ) );
	}

	/**
	 * Apply FBT bundle & Tiered quantity pricing idempotently on cart calculation.
	 *
	 * @param \WC_Cart $cart WooCommerce cart object.
	 */
	public static function apply_cart_pricing_rules( $cart ): void {
		if ( ! ( $cart instanceof \WC_Cart ) || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}
		if ( did_action( 'woocommerce_before_calculate_totals' ) > 20 ) {
			return;
		}

		// Verify active FBT bundle group sizes (>=2 items present in cart).
		$fbt_counts = array();
		foreach ( $cart->get_cart() as $item ) {
			if ( ! empty( $item['_wsp_fbt_bundle'] ) ) {
				$gid                = (string) $item['_wsp_fbt_bundle'];
				$fbt_counts[ $gid ] = ( $fbt_counts[ $gid ] ?? 0 ) + 1;
			}
		}

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( ! empty( $item['_wsp_auto_free_gift'] ) || ! empty( $item['_wsp_order_bump'] ) ) {
				continue;
			}
			$p = $item['data'] ?? null;
			if ( ! ( $p instanceof \WC_Product ) ) {
				continue;
			}
			$pid  = absint( $item['product_id'] ?? 0 );
			$qty  = max( 1, (int) ( $item['quantity'] ?? 1 ) );
			$base = isset( $item['_wsp_base_unit_price'] )
				? (float) $item['_wsp_base_unit_price']
				: (float) $p->get_price( 'edit' );
			if ( $base <= 0 ) {
				continue;
			}
			// Store immutable base price once so repeated recalculations never compound discounts.
			if ( ! isset( $item['_wsp_base_unit_price'] ) ) {
				$cart->cart_contents[ $key ]['_wsp_base_unit_price'] = $base;
			}

			$applied_pct = 0.0;
			$gid         = (string) ( $item['_wsp_fbt_bundle'] ?? '' );
			if ( '' !== $gid && ( $fbt_counts[ $gid ] ?? 0 ) >= 2 ) {
				$applied_pct = max( $applied_pct, (float) ( $item['_wsp_fbt_discount_pct'] ?? 0 ) );
			}

			$tiers    = self::get_product_tiers( $pid );
			$tier_pct = 0.0;
			foreach ( $tiers as $t ) {
				if ( $qty >= (int) $t['min_qty'] ) {
					$tier_pct = max( $tier_pct, (float) $t['discount_pct'] );
				}
			}

			$best_pct = max( $applied_pct, $tier_pct );
			if ( $best_pct > 0 ) {
				$new_unit = max( 0.01, round( $base * ( 1 - ( $best_pct / 100 ) ), wc_get_price_decimals() ) );
				$p->set_price( $new_unit );
				$cart->cart_contents[ $key ]['_wsp_active_discount_pct'] = $best_pct;
				if ( $tier_pct >= $applied_pct && $tier_pct > 0 ) {
					$cart->cart_contents[ $key ]['_wsp_tiered_applied'] = 1;
				}
			}
		}
	}

	/**
	 * Show applied Bundle / Bulk discount badge cleanly in Cart & Checkout line items.
	 *
	 * @param array<int, array<string, string>> $item_data Existing item meta rows.
	 * @param array<string, mixed>              $cart_item Cart line item.
	 * @return array<int, array<string, string>>
	 */
	public static function display_cart_item_badge( array $item_data, array $cart_item ): array {
		$pct = (float) ( $cart_item['_wsp_active_discount_pct'] ?? 0 );
		if ( $pct > 0 ) {
			$dict        = self::get_localized_defaults( self::current_lang() );
			$label       = ! empty( $cart_item['_wsp_tiered_applied'] ) ? $dict['bulk_badge'] : $dict['fbt_badge'];
			$item_data[] = array(
				'key'   => $label,
				'value' => '-' . rtrim( rtrim( number_format( $pct, 1 ), '0' ), '.' ) . '%',
			);
		}
		return $item_data;
	}

	/**
	 * Register WooCommerce product edit metabox for per-product Bulk Tiers & FBT items.
	 */
	public static function register_product_metabox(): void {
		add_meta_box(
			'wsp_dynamic_bundles_meta',
			__( 'Veltron Bulk Pricing & FBT Bundle', 'wsp-elementor-product' ),
			array( __CLASS__, 'render_product_metabox' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render product metabox.
	 *
	 * @param \WP_Post $post Product post object.
	 */
	public static function render_product_metabox( \WP_Post $post ): void {
		wp_nonce_field( self::NONCE_METABOX, self::NONCE_METABOX . '_field' );
		$tiers_raw = (string) get_post_meta( $post->ID, '_wsp_tiered_rules', true );
		$tier_dis  = (string) get_post_meta( $post->ID, '_wsp_tiered_disabled', true );
		$fbt_ids   = (string) get_post_meta( $post->ID, '_wsp_fbt_product_ids', true );
		$fbt_pct   = (string) get_post_meta( $post->ID, '_wsp_fbt_discount_pct', true );
		?>
		<p>
			<label style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'Bulk Tiers (qty:percent per line)', 'wsp-elementor-product' ); ?></label>
			<textarea name="wsp_tiered_rules" rows="3" style="width:100%;" placeholder="2:10&#10;4:15&#10;8:22"><?php echo esc_textarea( $tiers_raw ); ?></textarea>
		</p>
		<p>
			<label><input type="checkbox" name="wsp_tiered_disabled" value="yes" <?php checked( 'yes', $tier_dis ); ?> /> <?php esc_html_e( 'Disable bulk tiers on this product', 'wsp-elementor-product' ); ?></label>
		</p>
		<hr />
		<p>
			<label style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'FBT Product IDs (comma separated)', 'wsp-elementor-product' ); ?></label>
			<input type="text" name="wsp_fbt_product_ids" value="<?php echo esc_attr( $fbt_ids ); ?>" style="width:100%;" placeholder="101, 204, 309" />
		</p>
		<p>
			<label style="display:block;font-weight:600;margin-bottom:4px;"><?php esc_html_e( 'FBT Bundle Discount (%)', 'wsp-elementor-product' ); ?></label>
			<input type="number" step="0.5" min="0" max="80" name="wsp_fbt_discount_pct" value="<?php echo esc_attr( $fbt_pct ); ?>" style="width:100%;" placeholder="10" />
		</p>
		<?php
	}

	/**
	 * Save product metabox fields safely.
	 */
	public static function save_product_metabox( int $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE_METABOX . '_field' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( (string) $_POST[ self::NONCE_METABOX . '_field' ] ) ), self::NONCE_METABOX ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$tiers_raw = isset( $_POST['wsp_tiered_rules'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['wsp_tiered_rules'] ) ) : '';
		update_post_meta( $post_id, '_wsp_tiered_rules', $tiers_raw );
		update_post_meta( $post_id, '_wsp_tiered_disabled', ! empty( $_POST['wsp_tiered_disabled'] ) ? 'yes' : 'no' );

		$fbt_ids = isset( $_POST['wsp_fbt_product_ids'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['wsp_fbt_product_ids'] ) ) : '';
		update_post_meta( $post_id, '_wsp_fbt_product_ids', $fbt_ids );

		$fbt_pct = isset( $_POST['wsp_fbt_discount_pct'] ) && '' !== trim( (string) $_POST['wsp_fbt_discount_pct'] )
			? (string) max( 0.0, min( 80.0, (float) wp_unslash( $_POST['wsp_fbt_discount_pct'] ) ) )
			: '';
		update_post_meta( $post_id, '_wsp_fbt_discount_pct', $fbt_pct );
	}

	/**
	 * Handle global settings & Polylang multilingual labels save.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_ADMIN );

		$raw   = isset( $_POST['wsp_db'] ) && is_array( $_POST['wsp_db'] ) ? wp_unslash( $_POST['wsp_db'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$prev  = self::get_config();
		$scope = sanitize_key( (string) ( $raw['tiered_scope'] ?? 'per_product_only' ) );

		$clean_i18n = is_array( $prev['i18n'] ?? null ) ? $prev['i18n'] : array();
		if ( isset( $raw['i18n'] ) && is_array( $raw['i18n'] ) ) {
			foreach ( $raw['i18n'] as $l_slug => $l_map ) {
				$ls = strtolower( substr( sanitize_key( (string) $l_slug ), 0, 2 ) );
				if ( '' === $ls || ! is_array( $l_map ) ) {
					continue;
				}
				foreach ( array( 'tiered_heading', 'fbt_heading' ) as $k ) {
					if ( isset( $l_map[ $k ] ) ) {
						$clean_i18n[ $ls ][ $k ] = sanitize_text_field( (string) $l_map[ $k ] );
					}
				}
			}
		}

		$site_def = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_site_default_lang() : 'en';
		$def_map  = $clean_i18n[ $site_def ] ?? ( reset( $clean_i18n ) ?: array() );

		$new = array(
			'enable_tiered'        => ! empty( $raw['enable_tiered'] ) ? 'yes' : 'no',
			'tiered_scope'         => in_array( $scope, array( 'all_products', 'per_product_only' ), true ) ? $scope : 'per_product_only',
			'default_tiers_raw'    => sanitize_textarea_field( (string) ( $raw['default_tiers_raw'] ?? '' ) ),
			'tiered_heading'       => sanitize_text_field( (string) ( $def_map['tiered_heading'] ?? ( $raw['tiered_heading'] ?? '' ) ) ),
			'enable_fbt'               => ! empty( $raw['enable_fbt'] ) ? 'yes' : 'no',
			'fbt_auto_fallback'        => ! empty( $raw['fbt_auto_fallback'] ) ? 'yes' : 'no',
			'fbt_preselect_companions' => ! empty( $raw['fbt_preselect_companions'] ) ? 'yes' : 'no',
			'fbt_limit'                => max( 1, min( 5, absint( $raw['fbt_limit'] ?? 3 ) ) ),
			'fbt_default_discount' => max( 0, min( 80, (float) ( $raw['fbt_default_discount'] ?? 10 ) ) ),
			'fbt_heading'          => sanitize_text_field( (string) ( $def_map['fbt_heading'] ?? ( $raw['fbt_heading'] ?? '' ) ) ),
			'category_rules'       => $prev['category_rules'] ?? array(),
			'i18n'                 => $clean_i18n,
		);
		self::save_config( $new );
		$ret_page = isset( $_REQUEST['wsp_return_page'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['wsp_return_page'] ) ) : '';
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && Admin_Hub::PROD_DESIGN_SLUG === $ret_page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . Admin_Hub::PROD_DESIGN_SLUG . '&tab=bundles&subtab=global&db_saved=1' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&db_saved=1' ) );
		}
		exit;
	}

	/**
	 * Handle saving / deleting a Category-Level Bulk & FBT Bundle rule from the dashboard.
	 */
	public static function handle_category_rules_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_CAT );

		$cfg   = self::get_config();
		$rules = is_array( $cfg['category_rules'] ?? null ) ? $cfg['category_rules'] : array();
		$act   = sanitize_key( (string) ( $_REQUEST['cat_do'] ?? 'save' ) );

		if ( 'delete' === $act ) {
			$del_tid = absint( $_REQUEST['cat_id'] ?? 0 );
			unset( $rules[ $del_tid ] );
		} else {
			$tid       = absint( $_POST['cat_id'] ?? 0 );
			$tiers_raw = sanitize_textarea_field( wp_unslash( (string) ( $_POST['cat_tiers_raw'] ?? '' ) ) );
			$fbt_ids   = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['cat_fbt_ids'] ?? array() ) ) ) ) );
			$fbt_disc  = isset( $_POST['cat_fbt_discount'] ) && '' !== trim( (string) $_POST['cat_fbt_discount'] )
				? max( 0.0, min( 80.0, (float) wp_unslash( $_POST['cat_fbt_discount'] ) ) )
				: '';

			if ( $tid > 0 ) {
				if ( '' === trim( $tiers_raw ) && empty( $fbt_ids ) ) {
					unset( $rules[ $tid ] );
				} else {
					$rules[ $tid ] = array(
						'tiers_raw'    => $tiers_raw,
						'fbt_ids'      => $fbt_ids,
						'fbt_discount' => $fbt_disc,
					);
				}
			}
		}

		$cfg['category_rules'] = $rules;
		self::save_config( $cfg );
		$ret_page = isset( $_REQUEST['wsp_return_page'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['wsp_return_page'] ) ) : '';
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && Admin_Hub::PROD_DESIGN_SLUG === $ret_page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . Admin_Hub::PROD_DESIGN_SLUG . '&tab=bundles&subtab=categories&db_saved=1' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=categories&db_saved=1' ) );
		}
		exit;
	}

	/**
	 * Handle Quick Assign / Remove Product Bulk Tiers & FBT Bundle directly from Admin Hub.
	 */
	public static function handle_product_quick_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_PRODUCT );

		$act = sanitize_key( (string) ( $_REQUEST['prod_do'] ?? 'save' ) );
		$pid = absint( $_REQUEST['prod_id'] ?? 0 );

		if ( $pid > 0 && 'product' === get_post_type( $pid ) ) {
			if ( 'clear' === $act ) {
				delete_post_meta( $pid, '_wsp_tiered_rules' );
				delete_post_meta( $pid, '_wsp_tiered_disabled' );
				delete_post_meta( $pid, '_wsp_fbt_product_ids' );
				delete_post_meta( $pid, '_wsp_fbt_discount_pct' );
			} else {
				$tiers_raw = sanitize_textarea_field( wp_unslash( (string) ( $_POST['prod_tiers_raw'] ?? '' ) ) );
				$fbt_ids   = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['prod_fbt_ids'] ?? array() ) ) ) ) );
				$fbt_ids   = array_values( array_diff( $fbt_ids, array( $pid ) ) );
				$fbt_pct   = isset( $_POST['prod_fbt_discount'] ) && '' !== trim( (string) $_POST['prod_fbt_discount'] )
					? (string) max( 0.0, min( 80.0, (float) wp_unslash( $_POST['prod_fbt_discount'] ) ) )
					: '';

				update_post_meta( $pid, '_wsp_tiered_rules', $tiers_raw );
				update_post_meta( $pid, '_wsp_tiered_disabled', ! empty( $_POST['prod_tiered_disabled'] ) ? 'yes' : 'no' );
				update_post_meta( $pid, '_wsp_fbt_product_ids', implode( ', ', $fbt_ids ) );
				update_post_meta( $pid, '_wsp_fbt_discount_pct', $fbt_pct );
			}
		}

		$ret_page = isset( $_REQUEST['wsp_return_page'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['wsp_return_page'] ) ) : '';
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && Admin_Hub::PROD_DESIGN_SLUG === $ret_page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . Admin_Hub::PROD_DESIGN_SLUG . '&tab=bundles&subtab=products&db_saved=1' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&tab=products&db_saved=1' ) );
		}
		exit;
	}

	/**
	 * Fetch published simple/variable products for visual searchable pickers.
	 *
	 * @return array<int, array{id: int, name: string, price: string, simple: bool}>
	 */
	private static function get_store_products_catalog(): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$objs = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 200,
				'orderby' => 'title',
				'order'   => 'ASC',
			)
		);
		$list = array();
		foreach ( (array) $objs as $p ) {
			if ( ! ( $p instanceof \WC_Product ) ) {
				continue;
			}
			$list[] = array(
				'id'     => (int) $p->get_id(),
				'name'   => $p->get_name(),
				'price'  => Plugin::clean_price_text( (string) wc_price( (float) $p->get_price() ) ),
				'simple' => $p->is_type( 'simple' ),
			);
		}
		return $list;
	}

	/**
	 * Render standalone Bundles & Bulk Pricing page (also embedded inside Single Product Builder).
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>
			<?php self::render_embedded_panel( self::MENU_SLUG ); ?>
		</div>
		<?php
	}

	/**
	 * Render embeddable Visual Bundles & Bulk Pricing Hub with Live Preview, Category Rules, and Product Builder.
	 */
	public static function render_embedded_panel( string $host_page = self::MENU_SLUG ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		$cfg        = self::get_config();
		$is_emb     = ( self::MENU_SLUG !== $host_page );
		$tab_param  = $is_emb ? 'subtab' : 'tab';
		$active_tab = isset( $_GET[ $tab_param ] ) ? sanitize_key( wp_unslash( (string) $_GET[ $tab_param ] ) ) : 'global'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $active_tab, array( 'global', 'categories', 'products' ), true ) ) {
			$active_tab = 'global';
		}

		$site_langs = class_exists( __NAMESPACE__ . '\\Polylang_Compat' )
			? Polylang_Compat::get_site_frontend_languages()
			: array( strtolower( substr( get_locale(), 0, 2 ) ) ?: 'en' );
		if ( empty( $site_langs ) ) {
			$site_langs = array( 'en' );
		}
		$first_lang = (string) reset( $site_langs );
		$products   = self::get_store_products_catalog();
		$cats       = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false ) );
		if ( is_wp_error( $cats ) ) {
			$cats = array();
		}

		// Fetch products that currently have custom per-product bulk/FBT rules.
		$custom_prod_posts = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 60,
				'meta_query'     => array(
					'relation' => 'OR',
					array( 'key' => '_wsp_tiered_rules', 'value' => '', 'compare' => '!=' ),
					array( 'key' => '_wsp_fbt_product_ids', 'value' => '', 'compare' => '!=' ),
				),
			)
		);
		$sym = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		?>
			<?php if ( isset( $_GET['db_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Bundles & Bulk Pricing rules saved and immediately live on your store.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<!-- Clear Visual Explanation Banner -->
			<div style="display:grid;grid-template-columns:1fr 1fr;gap:14px;margin-bottom:18px;">
				<div class="wsp-hub-card" style="margin:0;border-left:4px solid #0f766e;">
					<div style="font-size:11px;font-weight:800;text-transform:uppercase;color:#0f766e;"><?php esc_html_e( 'Feature 1: Tiered Bulk Quantity Pricing', 'wsp-elementor-product' ); ?></div>
					<h3 style="margin:4px 0 6px;font-size:15px;"><?php esc_html_e( 'Buy More of One Product → Automatic Unit Discount', 'wsp-elementor-product' ); ?></h3>
					<p style="margin:0;font-size:12.5px;color:#475569;line-height:1.55;">
						<?php esc_html_e( 'Displays clickable discount cards right above the "Add to Cart" button (e.g. Buy 2+ Save 10%, Buy 4+ Save 15%). Clicking a card sets the quantity and automatically reduces unit price in Cart & Checkout.', 'wsp-elementor-product' ); ?>
					</p>
				</div>
				<div class="wsp-hub-card" style="margin:0;border-left:4px solid #b99156;">
					<div style="font-size:11px;font-weight:800;text-transform:uppercase;color:#92400e;"><?php esc_html_e( 'Feature 2: Frequently Bought Together (FBT Bundles)', 'wsp-elementor-product' ); ?></div>
					<h3 style="margin:4px 0 6px;font-size:15px;"><?php esc_html_e( '1-Click Complementary Product Bundle Box', 'wsp-elementor-product' ); ?></h3>
					<p style="margin:0;font-size:12.5px;color:#475569;line-height:1.55;">
						<?php esc_html_e( 'Displays a bundle box below the product form pairing the main product with matching accessories (e.g. Ring + Matching Chain + Care Kit) at a bundle discount, adding all checked items to cart in 1 click.', 'wsp-elementor-product' ); ?>
					</p>
				</div>
			</div>

			<!-- Navigation Sub-tabs -->
			<div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px;">
				<button type="button" class="button <?php echo 'global' === $active_tab ? 'button-primary' : ''; ?>" data-db-tab="global"><?php esc_html_e( '1. Global Settings, Polylang & Live Preview', 'wsp-elementor-product' ); ?></button>
				<button type="button" class="button <?php echo 'categories' === $active_tab ? 'button-primary' : ''; ?>" data-db-tab="categories"><?php esc_html_e( '2. Category Rules (Bulk & Bundles by Category)', 'wsp-elementor-product' ); ?> (<?php echo count( (array) ( $cfg['category_rules'] ?? array() ) ); ?>)</button>
				<button type="button" class="button <?php echo 'products' === $active_tab ? 'button-primary' : ''; ?>" data-db-tab="products"><?php esc_html_e( '3. Product Bundle & Tier Builder', 'wsp-elementor-product' ); ?> (<?php echo count( $custom_prod_posts ); ?>)</button>
			</div>

			<!-- TAB 1: GLOBAL SETTINGS & LIVE PREVIEW -->
			<div data-db-pane="global" <?php echo 'global' !== $active_tab ? 'hidden' : ''; ?>>
				<div style="display:grid;grid-template-columns:1.1fr 0.9fr;gap:20px;align-items:start;">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card" style="margin:0;" id="wsp-db-global-form">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_ADMIN ); ?>" />
						<input type="hidden" name="wsp_return_page" value="<?php echo esc_attr( $host_page ); ?>" />
						<?php wp_nonce_field( self::NONCE_ADMIN ); ?>

						<h2 style="margin-top:0;"><?php esc_html_e( 'Global Bulk Pricing & FBT Bundle Configuration', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-hub-form-grid">
							<label>
								<input type="checkbox" name="wsp_db[enable_tiered]" id="wsp-db-en-tiered" value="1" <?php checked( 'yes', $cfg['enable_tiered'] ?? 'yes' ); ?> />
								<strong><?php esc_html_e( 'Enable Tiered Bulk Quantity Pricing', 'wsp-elementor-product' ); ?></strong>
							</label>
							<label>
								<span><?php esc_html_e( 'Where Should Bulk Tiers Apply?', 'wsp-elementor-product' ); ?></span>
								<select name="wsp_db[tiered_scope]">
									<option value="all_products" <?php selected( 'all_products', $cfg['tiered_scope'] ?? 'per_product_only' ); ?>><?php esc_html_e( 'Storewide on all products (unless overridden per category/product)', 'wsp-elementor-product' ); ?></option>
									<option value="per_product_only" <?php selected( 'per_product_only', $cfg['tiered_scope'] ?? 'per_product_only' ); ?>><?php esc_html_e( 'Only on Categories & Products configured in Tabs 2 & 3', 'wsp-elementor-product' ); ?></option>
								</select>
							</label>
						</div>

						<div style="margin:12px 0;padding:12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;">
							<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:8px;">
								<strong style="font-size:12.5px;"><?php esc_html_e( 'Visual Default Bulk Tiers Builder', 'wsp-elementor-product' ); ?></strong>
								<button type="button" class="button button-small" id="wsp-db-add-tier">+ <?php esc_html_e( 'Add Tier Row', 'wsp-elementor-product' ); ?></button>
							</div>
							<div id="wsp-db-tier-rows" style="display:flex;flex-direction:column;gap:6px;"></div>
							<input type="hidden" name="wsp_db[default_tiers_raw]" id="wsp-db-tiers-raw" value="<?php echo esc_attr( (string) ( $cfg['default_tiers_raw'] ?? "2:10\n4:15\n8:22" ) ); ?>" />
						</div>

						<hr style="margin:16px 0;" />
						<div class="wsp-hub-form-grid">
							<label>
								<input type="checkbox" name="wsp_db[enable_fbt]" id="wsp-db-en-fbt" value="1" <?php checked( 'yes', $cfg['enable_fbt'] ?? 'yes' ); ?> />
								<strong><?php esc_html_e( 'Enable Frequently Bought Together (FBT) Bundle Box', 'wsp-elementor-product' ); ?></strong>
							</label>
							<label>
								<input type="checkbox" name="wsp_db[fbt_auto_fallback]" value="1" <?php checked( 'yes', $cfg['fbt_auto_fallback'] ?? 'yes' ); ?> />
								<span><?php esc_html_e( 'Smart Auto-Fill: Automatically suggest complementary items if product has no manual bundle', 'wsp-elementor-product' ); ?></span>
							</label>
							<label>
								<input type="checkbox" name="wsp_db[fbt_preselect_companions]" value="1" <?php checked( 'yes', $cfg['fbt_preselect_companions'] ?? 'no' ); ?> />
								<span><?php esc_html_e( 'Pre-select Suggested Companion Products by Default (Recommended OFF)', 'wsp-elementor-product' ); ?></span>
							</label>
							<label>
								<span><?php esc_html_e( 'Max Complementary Products in Bundle', 'wsp-elementor-product' ); ?></span>
								<input type="number" name="wsp_db[fbt_limit]" min="1" max="5" value="<?php echo esc_attr( (string) ( $cfg['fbt_limit'] ?? 3 ) ); ?>" />
							</label>
							<label>
								<span><?php esc_html_e( 'Default Bundle Discount (%)', 'wsp-elementor-product' ); ?></span>
								<input type="number" step="0.5" name="wsp_db[fbt_default_discount]" id="wsp-db-fbt-pct" min="0" max="80" value="<?php echo esc_attr( (string) ( $cfg['fbt_default_discount'] ?? 10 ) ); ?>" />
							</label>
						</div>

						<hr style="margin:16px 0;" />
						<strong style="display:block;margin-bottom:8px;font-size:13px;"><?php esc_html_e( 'Polylang Multilingual Section Headings', 'wsp-elementor-product' ); ?></strong>
						<div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:10px;">
							<?php foreach ( $site_langs as $sl ) : ?>
								<button type="button" class="button button-small <?php echo $sl === $first_lang ? 'button-primary' : ''; ?>" data-db-lang-tab="<?php echo esc_attr( $sl ); ?>"><?php echo esc_html( class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::get_language_display( $sl ) : strtoupper( $sl ) ); ?></button>
							<?php endforeach; ?>
						</div>
						<?php foreach ( $site_langs as $sl ) : ?>
							<div data-db-lang-pane="<?php echo esc_attr( $sl ); ?>" <?php echo $sl !== $first_lang ? 'hidden' : ''; ?> class="wsp-hub-form-grid">
								<label><span><?php esc_html_e( 'Bulk Tiers Heading', 'wsp-elementor-product' ); ?> (<?php echo esc_html( strtoupper( $sl ) ); ?>)</span><input type="text" name="wsp_db[i18n][<?php echo esc_attr( $sl ); ?>][tiered_heading]" data-db-pv-lbl="tiered" data-db-pv-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( self::resolve_ui_text( 'tiered_heading', $cfg, $sl ) ); ?>" /></label>
								<label><span><?php esc_html_e( 'FBT Bundle Heading', 'wsp-elementor-product' ); ?> (<?php echo esc_html( strtoupper( $sl ) ); ?>)</span><input type="text" name="wsp_db[i18n][<?php echo esc_attr( $sl ); ?>][fbt_heading]" data-db-pv-lbl="fbt" data-db-pv-lang="<?php echo esc_attr( $sl ); ?>" value="<?php echo esc_attr( self::resolve_ui_text( 'fbt_heading', $cfg, $sl ) ); ?>" /></label>
							</div>
						<?php endforeach; ?>

						<p style="margin-top:16px;">
							<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save Global Bundles & Pricing Settings', 'wsp-elementor-product' ); ?></button>
						</p>
					</form>

					<!-- Live Visual Product Preview -->
					<div class="wsp-hub-card" style="margin:0;position:sticky;top:40px;background:#faf8f4;">
						<strong style="display:block;font-size:14px;margin-bottom:4px;"><?php esc_html_e( 'Live Storefront Preview (Product Page)', 'wsp-elementor-product' ); ?></strong>
						<small style="color:#64748b;display:block;margin-bottom:12px;"><?php esc_html_e( 'This is exactly how customers see and click your bulk tiers & product bundle.', 'wsp-elementor-product' ); ?></small>

						<div id="wsp-db-pv-tiered" style="padding:14px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;margin-bottom:14px;">
							<div style="display:flex;justify-content:space-between;font-size:12.5px;font-weight:700;margin-bottom:8px;">
								<span id="wsp-db-pv-tiered-title"></span>
								<span style="color:#64748b;font-size:11px;"><?php esc_html_e( 'Click a tier', 'wsp-elementor-product' ); ?></span>
							</div>
							<div id="wsp-db-pv-tier-cards" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(95px,1fr));gap:8px;"></div>
						</div>

						<div id="wsp-db-pv-fbt" style="padding:14px;background:#fff;border:1px solid #e2e8f0;border-radius:12px;">
							<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:10px;">
								<strong id="wsp-db-pv-fbt-title" style="font-size:13.5px;"></strong>
								<span id="wsp-db-pv-fbt-badge" style="background:#fef3c7;color:#92400e;font-size:11px;font-weight:700;padding:3px 9px;border-radius:999px;"></span>
							</div>
							<div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:12px;margin-bottom:10px;">
								<div style="padding:8px;border:1px solid #111827;border-radius:9px;background:#fff;">☑ <strong>Main Product</strong><br><small><?php echo esc_html( $sym ); ?>100.00</small></div>
								<div style="padding:8px;border:1px solid #e2e8f0;border-radius:9px;background:#f8fafc;">☑ Matching Add-on<br><small><?php echo esc_html( $sym ); ?>40.00</small></div>
							</div>
							<div style="display:flex;justify-content:space-between;align-items:center;padding-top:8px;border-top:1px solid #e2e8f0;font-size:12.5px;">
								<div><del style="color:#94a3b8;"><?php echo esc_html( $sym ); ?>140.00</del> <strong id="wsp-db-pv-fbt-net"></strong></div>
								<span style="background:#111827;color:#fde6b6;padding:6px 12px;border-radius:8px;font-weight:700;font-size:11.5px;"><?php esc_html_e( 'Add Bundle to Cart', 'wsp-elementor-product' ); ?></span>
							</div>
						</div>
					</div>
				</div>
			</div>

			<!-- TAB 2: CATEGORY-LEVEL BULK & BUNDLE RULES -->
			<div data-db-pane="categories" <?php echo 'categories' !== $active_tab ? 'hidden' : ''; ?>>
				<div style="display:grid;grid-template-columns:0.95fr 1.05fr;gap:20px;align-items:start;">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card" style="margin:0;">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_CAT ); ?>" />
						<input type="hidden" name="wsp_return_page" value="<?php echo esc_attr( $host_page ); ?>" />
						<?php wp_nonce_field( self::NONCE_CAT ); ?>
						<h3 style="margin-top:0;"><?php esc_html_e( 'Create / Update Category Rule', 'wsp-elementor-product' ); ?></h3>
						<p style="font-size:12px;color:#475569;margin-top:0;"><?php esc_html_e( 'Apply bulk quantity discounts and/or complementary bundle products automatically to every product in a WooCommerce category.', 'wsp-elementor-product' ); ?></p>

						<label style="display:block;margin-bottom:10px;">
							<span style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Select Category', 'wsp-elementor-product' ); ?></span>
							<select name="cat_id" required style="width:100%;">
								<option value=""><?php esc_html_e( '-- Choose Product Category --', 'wsp-elementor-product' ); ?></option>
								<?php foreach ( $cats as $c ) : ?>
									<option value="<?php echo esc_attr( (string) $c->term_id ); ?>"><?php echo esc_html( $c->name . ' (' . $c->count . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>

						<label style="display:block;margin-bottom:10px;">
							<span style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Bulk Tiers for this Category (qty:percent per line, e.g. 2:10)', 'wsp-elementor-product' ); ?></span>
							<textarea name="cat_tiers_raw" rows="3" style="width:100%;" placeholder="2:10&#10;4:15"></textarea>
						</label>

						<label style="display:block;margin-bottom:10px;">
							<span style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'FBT Complementary Products for this Category (Hold Ctrl/Cmd to pick multiple)', 'wsp-elementor-product' ); ?></span>
							<select name="cat_fbt_ids[]" multiple size="6" style="width:100%;">
								<?php foreach ( $products as $pr ) : ?>
									<?php if ( ! $pr['simple'] ) continue; ?>
									<option value="<?php echo esc_attr( (string) $pr['id'] ); ?>"><?php echo esc_html( $pr['name'] . ' — ' . $pr['price'] . ' (#' . $pr['id'] . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>

						<label style="display:block;margin-bottom:14px;">
							<span style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Category Bundle Discount (%)', 'wsp-elementor-product' ); ?></span>
							<input type="number" step="0.5" min="0" max="80" name="cat_fbt_discount" placeholder="12" style="width:140px;" />
						</label>

						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Category Rule', 'wsp-elementor-product' ); ?></button>
					</form>

					<div class="wsp-hub-card" style="margin:0;">
						<h3 style="margin-top:0;"><?php esc_html_e( 'Active Category Rules', 'wsp-elementor-product' ); ?></h3>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Category', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Bulk Tiers', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Bundle Products', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Action', 'wsp-elementor-product' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $cfg['category_rules'] ) ) : ?>
									<tr><td colspan="4"><?php esc_html_e( 'No category rules added yet.', 'wsp-elementor-product' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $cfg['category_rules'] as $tid => $cr ) : ?>
										<?php
										$term    = get_term( (int) $tid, 'product_cat' );
										$del_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_CAT . '&cat_do=delete&cat_id=' . (int) $tid . '&wsp_return_page=' . rawurlencode( $host_page ) ), self::NONCE_CAT );
										$f_names = array();
										foreach ( (array) ( $cr['fbt_ids'] ?? array() ) as $fid ) {
											$fp = wc_get_product( (int) $fid );
											$f_names[] = $fp ? $fp->get_name() : '#' . $fid;
										}
										?>
										<tr>
											<td><strong><?php echo esc_html( ( $term && ! is_wp_error( $term ) ) ? $term->name : 'Category #' . $tid ); ?></strong></td>
											<td><code><?php echo esc_html( str_replace( array( "\r\n", "\n" ), ' | ', (string) ( $cr['tiers_raw'] ?? '—' ) ) ); ?></code></td>
											<td>
												<?php echo esc_html( ! empty( $f_names ) ? implode( ', ', $f_names ) : '—' ); ?>
												<?php if ( '' !== (string) ( $cr['fbt_discount'] ?? '' ) ) : ?>
													<span class="wsp-hub-badge" style="margin-left:4px;">-<?php echo esc_html( (string) $cr['fbt_discount'] ); ?>%</span>
												<?php endif; ?>
											</td>
											<td><a href="<?php echo esc_url( $del_url ); ?>" class="button button-small"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></a></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>

			<!-- TAB 3: PRODUCT BUNDLE & TIER BUILDER -->
			<div data-db-pane="products" <?php echo 'products' !== $active_tab ? 'hidden' : ''; ?>>
				<div style="display:grid;grid-template-columns:0.95fr 1.05fr;gap:20px;align-items:start;">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-card" style="margin:0;">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_PRODUCT ); ?>" />
						<input type="hidden" name="wsp_return_page" value="<?php echo esc_attr( $host_page ); ?>" />
						<?php wp_nonce_field( self::NONCE_PRODUCT ); ?>
						<h3 style="margin-top:0;"><?php esc_html_e( 'Assign Bulk Tiers & Bundle to Any Product', 'wsp-elementor-product' ); ?></h3>

						<label style="display:block;margin-bottom:10px;">
							<span style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Target Main Product', 'wsp-elementor-product' ); ?></span>
							<select name="prod_id" required style="width:100%;">
								<option value=""><?php esc_html_e( '-- Choose a Product --', 'wsp-elementor-product' ); ?></option>
								<?php foreach ( $products as $pr ) : ?>
									<option value="<?php echo esc_attr( (string) $pr['id'] ); ?>"><?php echo esc_html( $pr['name'] . ' — ' . $pr['price'] . ' (#' . $pr['id'] . ')' ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>

						<label style="display:block;margin-bottom:10px;">
							<span style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Product Bulk Tiers (qty:percent per line, e.g. 2:10)', 'wsp-elementor-product' ); ?></span>
							<textarea name="prod_tiers_raw" rows="3" style="width:100%;" placeholder="2:10&#10;5:18"></textarea>
						</label>

						<label style="display:block;margin-bottom:6px;">
							<span style="display:block;font-weight:700;font-size:12px;margin-bottom:4px;"><?php esc_html_e( 'Pick Bundle Companion Products (FBT)', 'wsp-elementor-product' ); ?></span>
							<input type="search" id="wsp-db-prod-filter" placeholder="<?php esc_attr_e( 'Filter products by name...', 'wsp-elementor-product' ); ?>" style="width:100%;margin-bottom:6px;" />
						</label>
						<div id="wsp-db-fbt-checklist" style="max-height:175px;overflow-y:auto;border:1px solid #cbd5e1;border-radius:8px;padding:8px;background:#fff;margin-bottom:10px;">
							<?php foreach ( $products as $pr ) : ?>
								<?php if ( ! $pr['simple'] ) continue; ?>
								<label style="display:block;font-size:12px;padding:3px 0;" data-prod-search="<?php echo esc_attr( strtolower( $pr['name'] ) ); ?>">
									<input type="checkbox" name="prod_fbt_ids[]" value="<?php echo esc_attr( (string) $pr['id'] ); ?>" />
									<?php echo esc_html( $pr['name'] . ' — ' . $pr['price'] ); ?>
								</label>
							<?php endforeach; ?>
						</div>

						<div style="display:flex;gap:14px;align-items:center;margin-bottom:14px;flex-wrap:wrap;">
							<label>
								<span style="display:block;font-weight:700;font-size:12px;"><?php esc_html_e( 'Bundle Discount (%)', 'wsp-elementor-product' ); ?></span>
								<input type="number" step="0.5" min="0" max="80" name="prod_fbt_discount" placeholder="10" style="width:120px;" />
							</label>
							<label style="margin-top:16px;">
								<input type="checkbox" name="prod_tiered_disabled" value="1" />
								<?php esc_html_e( 'Disable global/category tiers on this product', 'wsp-elementor-product' ); ?>
							</label>
						</div>

						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save Product Bundle & Tiers', 'wsp-elementor-product' ); ?></button>
					</form>

					<div class="wsp-hub-card" style="margin:0;">
						<h3 style="margin-top:0;"><?php esc_html_e( 'Products with Custom Rules', 'wsp-elementor-product' ); ?></h3>
						<table class="widefat striped">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Bulk Tiers', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'FBT Bundle', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'wsp-elementor-product' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $custom_prod_posts ) ) : ?>
									<tr><td colspan="4"><?php esc_html_e( 'No custom per-product rules assigned yet. Use the builder on the left or Category Rules tab.', 'wsp-elementor-product' ); ?></td></tr>
								<?php else : ?>
									<?php foreach ( $custom_prod_posts as $cp ) : ?>
										<?php
										$cpid    = (int) $cp->ID;
										$traw    = (string) get_post_meta( $cpid, '_wsp_tiered_rules', true );
										$fraw    = (string) get_post_meta( $cpid, '_wsp_fbt_product_ids', true );
										$fpct    = (string) get_post_meta( $cpid, '_wsp_fbt_discount_pct', true );
										$clr_url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NONCE_PRODUCT . '&prod_do=clear&prod_id=' . $cpid . '&wsp_return_page=' . rawurlencode( $host_page ) ), self::NONCE_PRODUCT );
										$f_titles = array();
										foreach ( preg_split( '/[\s,;]+/', $fraw ) as $fid ) {
											$fid = absint( $fid );
											if ( $fid > 0 ) {
												$fp_obj     = wc_get_product( $fid );
												$f_titles[] = $fp_obj ? $fp_obj->get_name() : '#' . $fid;
											}
										}
										?>
										<tr>
											<td><a href="<?php echo esc_url( (string) get_edit_post_link( $cpid ) ); ?>" target="_blank"><strong><?php echo esc_html( $cp->post_title ); ?></strong></a></td>
											<td><code><?php echo esc_html( str_replace( array( "\r\n", "\n" ), ' | ', $traw ?: '—' ) ); ?></code></td>
											<td>
												<?php echo esc_html( ! empty( $f_titles ) ? implode( ', ', $f_titles ) : '—' ); ?>
												<?php if ( '' !== $fpct ) : ?>
													<span class="wsp-hub-badge">-<?php echo esc_html( $fpct ); ?>%</span>
												<?php endif; ?>
											</td>
											<td>
												<a href="<?php echo esc_url( (string) get_permalink( $cpid ) ); ?>" target="_blank" class="button button-small"><?php esc_html_e( 'View', 'wsp-elementor-product' ); ?></a>
												<a href="<?php echo esc_url( $clr_url ); ?>" class="button button-small"><?php esc_html_e( 'Clear', 'wsp-elementor-product' ); ?></a>
											</td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</div>
			</div>
		<script>
		(function(){
			var SYM = <?php echo wp_json_encode( $sym ); ?>;
			var activeLang = <?php echo wp_json_encode( $first_lang ); ?>;

			// Top tabs
			document.querySelectorAll('[data-db-tab]').forEach(function(b){
				b.addEventListener('click', function(){
					var t = b.getAttribute('data-db-tab');
					document.querySelectorAll('[data-db-tab]').forEach(function(x){ x.classList.toggle('button-primary', x === b); });
					document.querySelectorAll('[data-db-pane]').forEach(function(p){ p.hidden = p.getAttribute('data-db-pane') !== t; });
				});
			});

			// Language tabs
			document.querySelectorAll('[data-db-lang-tab]').forEach(function(b){
				b.addEventListener('click', function(){
					activeLang = b.getAttribute('data-db-lang-tab') || 'en';
					document.querySelectorAll('[data-db-lang-tab]').forEach(function(x){ x.classList.toggle('button-primary', x === b); });
					document.querySelectorAll('[data-db-lang-pane]').forEach(function(p){ p.hidden = p.getAttribute('data-db-lang-pane') !== activeLang; });
					renderPreview();
				});
			});

			// Visual Tier Rows Builder
			var tiersRawInp = document.getElementById('wsp-db-tiers-raw');
			var rowsBox     = document.getElementById('wsp-db-tier-rows');
			var tiers = [];
			function parseInitial(){
				tiers = [];
				(tiersRawInp.value || '').split(/[\r\n,;]+/).forEach(function(line){
					var pts = line.trim().split(':');
					if (pts.length === 2) {
						var q = parseInt(pts[0], 10), p = parseFloat(pts[1]);
						if (q >= 2 && p > 0) tiers.push({ q: q, p: p });
					}
				});
				if (!tiers.length) tiers = [{ q: 2, p: 10 }, { q: 4, p: 15 }];
			}
			function syncTiers(){
				tiersRawInp.value = tiers.map(function(t){ return t.q + ':' + t.p; }).join('\n');
				renderPreview();
			}
			function renderTierRows(){
				rowsBox.innerHTML = tiers.map(function(t, idx){
					return '<div style="display:flex;gap:8px;align-items:center;" data-tr-idx="' + idx + '">' +
						'<label style="font-size:12px;">Min Qty: <input type="number" min="2" style="width:70px;" data-tr-prop="q" value="' + t.q + '" /></label>' +
						'<label style="font-size:12px;">Discount %: <input type="number" step="0.5" min="0.5" max="80" style="width:75px;" data-tr-prop="p" value="' + t.p + '" /></label>' +
						'<button type="button" class="button button-small" data-tr-del="1">×</button>' +
					'</div>';
				}).join('');
			}
			function renderPreview(){
				var tOn = document.getElementById('wsp-db-en-tiered').checked;
				var fOn = document.getElementById('wsp-db-en-fbt').checked;
				document.getElementById('wsp-db-pv-tiered').style.display = tOn ? 'block' : 'none';
				document.getElementById('wsp-db-pv-fbt').style.display    = fOn ? 'block' : 'none';

				var tLbl = document.querySelector('[data-db-pv-lbl="tiered"][data-db-pv-lang="' + activeLang + '"]');
				var fLbl = document.querySelector('[data-db-pv-lbl="fbt"][data-db-pv-lang="' + activeLang + '"]');
				document.getElementById('wsp-db-pv-tiered-title').textContent = tLbl ? tLbl.value : 'Buy More & Save';
				document.getElementById('wsp-db-pv-fbt-title').textContent    = fLbl ? fLbl.value : 'Frequently Bought Together';

				document.getElementById('wsp-db-pv-tier-cards').innerHTML = tiers.map(function(t){
					var unit = (100 * (1 - t.p / 100)).toFixed(2);
					return '<div style="border:1px solid #cbd5e1;border-radius:10px;padding:9px;text-align:center;">' +
						'<div style="font-size:12px;font-weight:700;">' + t.q + '+ pcs</div>' +
						'<div style="display:inline-block;margin:4px 0;font-size:11px;font-weight:700;background:#d1fae5;color:#065f46;padding:2px 7px;border-radius:999px;">-' + t.p + '%</div>' +
						'<div style="font-size:13px;font-weight:800;">' + SYM + unit + '/ea</div>' +
					'</div>';
				}).join('');

				var fpct = parseFloat(document.getElementById('wsp-db-fbt-pct').value || '10');
				document.getElementById('wsp-db-pv-fbt-badge').textContent = 'Save ' + fpct + '%';
				document.getElementById('wsp-db-pv-fbt-net').textContent   = SYM + (140 * (1 - fpct / 100)).toFixed(2);
			}

			if (rowsBox && tiersRawInp) {
				parseInitial();
				renderTierRows();
				renderPreview();
				document.getElementById('wsp-db-add-tier').addEventListener('click', function(){
					var lastQ = tiers.length ? tiers[tiers.length - 1].q + 2 : 2;
					var lastP = tiers.length ? Math.min(75, tiers[tiers.length - 1].p + 5) : 10;
					tiers.push({ q: lastQ, p: lastP });
					renderTierRows();
					syncTiers();
				});
				rowsBox.addEventListener('input', function(ev){
					var r = ev.target.closest('[data-tr-idx]');
					if (!r) return;
					var idx = parseInt(r.getAttribute('data-tr-idx'), 10);
					var prop = ev.target.getAttribute('data-tr-prop');
					if (tiers[idx] && prop) {
						tiers[idx][prop] = parseFloat(ev.target.value || '0');
						syncTiers();
					}
				});
				rowsBox.addEventListener('click', function(ev){
					if (!ev.target.getAttribute('data-tr-del')) return;
					var r = ev.target.closest('[data-tr-idx]');
					if (!r) return;
					tiers.splice(parseInt(r.getAttribute('data-tr-idx'), 10), 1);
					renderTierRows();
					syncTiers();
				});
			}
			var gForm = document.getElementById('wsp-db-global-form');
			if (gForm) {
				gForm.addEventListener('input', renderPreview);
				gForm.addEventListener('change', renderPreview);
			}

			// Search filter inside Product FBT picker
			var filterInp = document.getElementById('wsp-db-prod-filter');
			if (filterInp) {
				filterInp.addEventListener('input', function(){
					var q = filterInp.value.toLowerCase().trim();
					document.querySelectorAll('#wsp-db-fbt-checklist [data-prod-search]').forEach(function(lbl){
						lbl.style.display = (!q || lbl.getAttribute('data-prod-search').indexOf(q) !== -1) ? 'block' : 'none';
					});
				});
			}
		})();
		</script>
		<?php
	}
}
