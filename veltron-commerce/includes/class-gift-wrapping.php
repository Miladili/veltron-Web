<?php
/**
 * Smart Category-Aware Gift Wrapping & Greeting Cards System.
 *
 * Features:
 *  - Admin CRUD for Gift Boxes & Greeting Cards with WordPress Media Library photos,
 *    per-item pricing, multilingual titles/descriptions (DE/FR/FA/EN), and WooCommerce
 *    product category assignments (including ancestor & Polylang translation inheritance).
 *  - Per-product metabox override (Default / Disabled / Custom Boxes).
 *  - Frontend category-aware visual box & card selector + custom message + live price sync.
 *  - Per-cart-item unique key, dynamic unit-price surcharge, Cart/Mini-Cart/Checkout display,
 *    and persistent Order Item metadata (visible in Admin Orders, Emails & Likadeo Account).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Gift_Wrapping {

	const OPTION_KEY       = 'wsp_gift_wrapping_config';
	const MENU_SLUG        = 'wsp-gift-wrapping';
	const NONCE_SAVE       = 'wsp_gw_save_config';
	const META_OVERRIDE    = '_wsp_gift_wrap_override';
	const META_BOX_IDS     = '_wsp_gift_wrap_custom_boxes';
	const CART_META_KEY    = '_wsp_gift_wrap';
	const ORDER_JSON_KEY   = '_wsp_gift_wrap_data';

	/**
	 * Cached configuration.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $config_cache = null;

	/**
	 * Track rendered product scopes on current request to avoid duplicate inline selectors
	 * inside the same purchase block when standalone widget isn't explicitly used.
	 *
	 * @var array<int, bool>
	 */
	private static $rendered_scopes = array();

	/**
	 * Guard against adding gift fee multiple times per product object instance.
	 *
	 * @var array<string, bool>
	 */
	private static $fee_applied_objects = array();

	/**
	 * Initialize hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 20 );
			add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'add_meta_boxes_product', array( __CLASS__, 'register_product_metabox' ) );
			add_action( 'save_post_product', array( __CLASS__, 'save_product_metabox' ), 10, 2 );
		}

		// Runtime cart/order hooks stay active when gift wrapping is enabled OR orders already contain gift data.
		add_action( 'woocommerce_order_item_meta_end', array( __CLASS__, 'render_order_item_visual_thumbs' ), 10, 4 );
		add_action( 'woocommerce_after_order_itemmeta', array( __CLASS__, 'render_admin_order_item_thumbs' ), 10, 3 );

		if ( ! self::is_enabled() ) {
			return;
		}

		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'capture_cart_item_data' ), 20, 4 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'restore_cart_item_from_session' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_cart_item_gift_fee' ), 25, 1 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_cart_item_data' ), 20, 2 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'save_order_item_meta' ), 20, 4 );
	}

	/**
	 * Check whether Gift Wrapping module is enabled.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'gift_wrapping' ) ) {
			return false;
		}
		$cfg = self::get_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Default starter boxes & cards seeded on first run (never overwrites user changes once saved).
	 *
	 * @return array<string, mixed>
	 */
	private static function get_defaults(): array {
		return array(
			'enabled'               => 'yes',
			'position'              => 'above_atc',
			'category_mode'         => 'matched_then_universal',
			'allow_boxes'           => 'yes',
			'allow_cards'           => 'yes',
			'allow_message'         => 'yes',
			'show_price_badge'      => 'yes',
			'default_expanded'      => 'no',
			'max_message_len'       => 250,
			'show_cart_thumbs'      => 'yes',
			'show_account_showcase' => 'yes',
			'show_account_tab'      => 'yes',
			'labels'                => array(),
			'ui_texts'           => array(),
			'boxes'              => array(
				array(
					'id'           => 'gw_box_velvet',
					'title'        => 'Signature Velvet Gift Box',
					'title_i18n'   => array(
						'de' => 'Signature Samt-Geschenkbox',
						'fr' => 'Coffret Cadeau Velours Signature',
						'fa' => 'جعبه هدیه مخملی لوکس',
					),
					'desc'         => 'Padded velvet presentation box with satin ribbon',
					'desc_i18n'    => array(
						'de' => 'Gepolsterte Samtbox mit Satinband',
						'fr' => 'Écrin velours doublé avec ruban satin',
						'fa' => 'جعبه مخملی آسترشده همراه با روبان ساتن',
					),
					'price'        => 4.90,
					'image_id'     => 0,
					'category_ids' => array(),
					'active'       => true,
				),
				array(
					'id'           => 'gw_box_classic',
					'title'        => 'Classic Gold Ribbon Gift Box',
					'title_i18n'   => array(
						'de' => 'Klassische Geschenkbox mit Goldband',
						'fr' => 'Boîte Cadeau Classique Ruban Doré',
						'fa' => 'جعبه هدیه کلاسیک با روبان طلایی',
					),
					'desc'         => 'Minimal ivory gift packaging with gold seal',
					'desc_i18n'    => array(
						'de' => 'Elegante elfenbeinfarbene Verpackung mit Goldsiegel',
						'fr' => 'Emballage ivoire élégant avec sceau doré',
						'fa' => 'بسته‌بندی کلاسیک کرم با مهر طلایی',
					),
					'price'        => 0.0,
					'image_id'     => 0,
					'category_ids' => array(),
					'active'       => true,
				),
			),
			'cards'              => array(
				array(
					'id'           => 'gw_card_gold',
					'title'        => 'Gold Foil Greeting Card',
					'title_i18n'   => array(
						'de' => 'Goldfolien-Grußkarte',
						'fr' => 'Carte de Vœux Dorure à Chaud',
						'fa' => 'کارت تبریک طلاکوب لوکس',
					),
					'desc'         => 'Heavy cotton card in matching envelope',
					'desc_i18n'    => array(
						'de' => 'Feine Baumwollkarte im passenden Umschlag',
						'fr' => 'Carte papier coton dans son enveloppe assortie',
						'fa' => 'کارت کتان ضخیم همراه با پاکت هماهنگ',
					),
					'price'        => 1.90,
					'image_id'     => 0,
					'category_ids' => array(),
					'active'       => true,
				),
				array(
					'id'           => 'gw_card_celebration',
					'title'        => 'Minimalist Note Card',
					'title_i18n'   => array(
						'de' => 'Minimalistische Grußkarte',
						'fr' => 'Carte Message Minimaliste',
						'fa' => 'کارت تبریک مینیمال اختصاصی',
					),
					'desc'         => 'Complimentary printed message card',
					'desc_i18n'    => array(
						'de' => 'Kostenlose gedruckte Grußkarte',
						'fr' => 'Carte message imprimée offerte',
						'fa' => 'کارت پیام چاپی رایگان',
					),
					'price'        => 0.0,
					'image_id'     => 0,
					'category_ids' => array(),
					'active'       => true,
				),
			),
		);
	}

	/**
	 * Load merged Gift Wrapping configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_config(): array {
		if ( null !== self::$config_cache ) {
			return self::$config_cache;
		}
		$saved    = get_option( self::OPTION_KEY, null );
		$defaults = self::get_defaults();

		if ( null === $saved || ! is_array( $saved ) ) {
			self::$config_cache = $defaults;
			return self::$config_cache;
		}

		$merged = array_merge( $defaults, $saved );
		if ( ! isset( $merged['boxes'] ) || ! is_array( $merged['boxes'] ) ) {
			$merged['boxes'] = array();
		}
		if ( ! isset( $merged['cards'] ) || ! is_array( $merged['cards'] ) ) {
			$merged['cards'] = array();
		}
		if ( ! isset( $merged['labels'] ) || ! is_array( $merged['labels'] ) ) {
			$merged['labels'] = array();
		}
		if ( ! isset( $merged['ui_texts'] ) || ! is_array( $merged['ui_texts'] ) ) {
			$merged['ui_texts'] = array();
		}

		// Migrate legacy labels[title_*] into ui_texts[toggle_title][lang] transparently.
		if ( ! empty( $merged['labels'] ) && empty( $merged['ui_texts']['toggle_title'] ) ) {
			$leg = array();
			if ( ! empty( $merged['labels']['title'] ) ) {
				$leg['en'] = (string) $merged['labels']['title'];
			}
			foreach ( array( 'de', 'fr', 'fa' ) as $lc ) {
				if ( ! empty( $merged['labels'][ 'title_' . $lc ] ) ) {
					$leg[ $lc ] = (string) $merged['labels'][ 'title_' . $lc ];
				}
			}
			if ( ! empty( $leg ) ) {
				$merged['ui_texts']['toggle_title'] = $leg;
			}
		}

		self::$config_cache = $merged;
		return self::$config_cache;
	}

	/**
	 * Schema of customizable frontend UI labels for Gift Wrapping (Polylang-aware).
	 *
	 * @return array<string, array{label: string, default: string, raw_en: string}>
	 */
	public static function get_editable_text_schema(): array {
		return array(
			'toggle_title'    => array(
				'label'   => __( 'Checkbox Toggle Label', 'wsp-elementor-product' ),
				'default' => __( 'Add Luxury Gift Wrapping & Greeting Card', 'wsp-elementor-product' ),
				'raw_en'  => 'Add Luxury Gift Wrapping & Greeting Card',
			),
			'complimentary'   => array(
				'label'   => __( 'Free / Complimentary Pill', 'wsp-elementor-product' ),
				'default' => __( 'Complimentary', 'wsp-elementor-product' ),
				'raw_en'  => 'Complimentary',
			),
			'step1_title'     => array(
				'label'   => __( 'Boxes Section Heading', 'wsp-elementor-product' ),
				'default' => __( '1. Choose Your Gift Box', 'wsp-elementor-product' ),
				'raw_en'  => '1. Choose Your Gift Box',
			),
			'matched_hint'    => array(
				'label'   => __( 'Category Match Hint', 'wsp-elementor-product' ),
				'default' => __( 'Matched for this item', 'wsp-elementor-product' ),
				'raw_en'  => 'Matched for this item',
			),
			'step2_title'     => array(
				'label'   => __( 'Greeting Card Section Heading', 'wsp-elementor-product' ),
				'default' => __( '2. Greeting Card (Optional)', 'wsp-elementor-product' ),
				'raw_en'  => '2. Greeting Card (Optional)',
			),
			'no_card_title'   => array(
				'label'   => __( '"No Card" Option Title', 'wsp-elementor-product' ),
				'default' => __( 'No Greeting Card', 'wsp-elementor-product' ),
				'raw_en'  => 'No Greeting Card',
			),
			'no_card_sub'     => array(
				'label'   => __( '"Box Only" Option Subtitle', 'wsp-elementor-product' ),
				'default' => __( 'Box only', 'wsp-elementor-product' ),
				'raw_en'  => 'Box only',
			),
			'msg_title'       => array(
				'label'   => __( 'Personal Message Heading', 'wsp-elementor-product' ),
				'default' => __( 'Personal Gift Message', 'wsp-elementor-product' ),
				'raw_en'  => 'Personal Gift Message',
			),
			'msg_placeholder' => array(
				'label'   => __( 'Message Textarea Placeholder', 'wsp-elementor-product' ),
				'default' => __( 'Write your heartfelt message to be printed with this item...', 'wsp-elementor-product' ),
				'raw_en'  => 'Write your heartfelt message to be printed with this item...',
			),
			'summary_label'   => array(
				'label'   => __( 'Gift Add-on Summary Label', 'wsp-elementor-product' ),
				'default' => __( 'Gift Packaging Add-on:', 'wsp-elementor-product' ),
				'raw_en'  => 'Gift Packaging Add-on:',
			),
		);
	}

	/**
	 * Resolve a customizable UI string in the active Polylang language with smart automatic fallback.
	 *
	 * @param string $key Text schema key.
	 */
	public static function get_ui_text( string $key ): string {
		$schema = self::get_editable_text_schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return '';
		}
		$cfg = self::get_config();
		$map = isset( $cfg['ui_texts'][ $key ] ) && is_array( $cfg['ui_texts'][ $key ] ) ? $cfg['ui_texts'][ $key ] : array();
		return Polylang_Compat::resolve_custom_label( $map, $schema[ $key ]['default'], $schema[ $key ]['raw_en'] );
	}

	/**
	 * Save config cleanly.
	 *
	 * @param array<string, mixed> $config Full configuration array.
	 */
	public static function save_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$config_cache = null;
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
			__( 'Gift Wrapping & Cards', 'wsp-elementor-product' ),
			__( 'Gift Wrapping & Cards', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Resolve image URL for a box or card (attachment ID -> real URL, else crisp inline SVG preview URI).
	 *
	 * @param array<string, mixed> $item Box or card array.
	 * @param string               $kind 'box' or 'card'.
	 */
	public static function get_item_image_url( array $item, string $kind = 'box' ): string {
		$image_id = isset( $item['image_id'] ) ? absint( $item['image_id'] ) : 0;
		if ( $image_id > 0 ) {
			$url = wp_get_attachment_image_url( $image_id, 'medium' );
			if ( ! $url ) {
				$url = wp_get_attachment_image_url( $image_id, 'full' );
			}
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		// Clean inline SVG fallback data URI when no custom photo has been uploaded yet.
		if ( 'card' === $kind ) {
			$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" rx="16" fill="#faf6ef"/><rect x="18" y="28" width="84" height="64" rx="8" fill="#ffffff" stroke="#ad8348" stroke-width="2.5"/><path d="M22 33l38 29 38-29" fill="none" stroke="#ad8348" stroke-width="2.5" stroke-linecap="round"/><circle cx="60" cy="63" r="6" fill="#ad8348" opacity="0.85"/></svg>';
		} else {
			$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 120"><rect width="120" height="120" rx="16" fill="#faf6ef"/><rect x="24" y="44" width="72" height="52" rx="6" fill="#282624"/><rect x="20" y="34" width="80" height="15" rx="4" fill="#3a3632"/><rect x="54" y="34" width="12" height="62" fill="#ad8348"/><rect x="24" y="59" width="72" height="8" fill="#ad8348" opacity="0.9"/><path d="M60 34c-8-14-24-12-22-3 2 7 22 3 22 3zm0 0c8-14 24-12 22-3-2 7-22 3-22 3z" fill="none" stroke="#ad8348" stroke-width="3" stroke-linecap="round"/></svg>';
		}
		return 'data:image/svg+xml;charset=UTF-8,' . rawurlencode( $svg );
	}

	/**
	 * Resolve localized title/description for the active site language.
	 *
	 * @param array<string, mixed> $item Item array.
	 * @param string               $field 'title' or 'desc'.
	 * @param string               $lang Two-letter language code.
	 */
	public static function get_localized_item_text( array $item, string $field = 'title', string $lang = '' ): string {
		if ( '' === $lang ) {
			$lang = Polylang_Compat::current_lang();
		}
		$short    = strtolower( substr( $lang, 0, 2 ) );
		$i18n_key = $field . '_i18n';
		if ( ! empty( $item[ $i18n_key ] ) && is_array( $item[ $i18n_key ] ) ) {
			if ( ! empty( $item[ $i18n_key ][ $short ] ) ) {
				return (string) $item[ $i18n_key ][ $short ];
			}
		}
		$base = isset( $item[ $field ] ) ? (string) $item[ $field ] : '';
		if ( '' !== $base && 'en' !== $short && function_exists( 'pll__' ) ) {
			$tr = (string) pll__( $base );
			if ( '' !== $tr && $tr !== $base ) {
				return $tr;
			}
		}
		return $base;
	}

	/**
	 * Collect all category IDs (plus ancestors & Polylang translations) for a product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return int[]
	 */
	public static function get_expanded_product_category_ids( \WC_Product $product ): array {
		$base_id = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		$cat_ids = function_exists( 'wc_get_product_cat_ids' )
			? wc_get_product_cat_ids( $base_id )
			: wp_get_post_terms( $base_id, 'product_cat', array( 'fields' => 'ids' ) );
		$cat_ids = is_array( $cat_ids ) ? array_map( 'absint', $cat_ids ) : array();

		$expanded = $cat_ids;
		foreach ( $cat_ids as $cid ) {
			$ancestors = get_ancestors( $cid, 'product_cat', 'taxonomy' );
			if ( is_array( $ancestors ) ) {
				foreach ( $ancestors as $aid ) {
					$expanded[] = absint( $aid );
				}
			}
		}
		$expanded = array_values( array_unique( array_filter( $expanded ) ) );

		if ( function_exists( 'pll_get_term_translations' ) ) {
			$with_trs = $expanded;
			foreach ( $expanded as $cid ) {
				$trs = pll_get_term_translations( $cid );
				if ( is_array( $trs ) ) {
					foreach ( $trs as $tr_cid ) {
						$tr_cid = absint( $tr_cid );
						if ( $tr_cid > 0 ) {
							$with_trs[] = $tr_cid;
						}
					}
				}
			}
			$expanded = array_values( array_unique( $with_trs ) );
		}

		return $expanded;
	}

	/**
	 * Expand assigned category IDs of a box/card with its Polylang translations & child categories?
	 * Note: product side already expands ancestors, so if admin assigns parent category "Jewelry",
	 * a product in child category "Rings" automatically has "Jewelry" in its ancestor list and matches!
	 * Plus expanding Polylang translations ensures DE/FR/FA categories match seamlessly.
	 *
	 * @param int[] $assigned_ids Category IDs saved on box/card.
	 * @return int[]
	 */
	private static function expand_assigned_category_ids( array $assigned_ids ): array {
		$ids = array_values( array_unique( array_filter( array_map( 'absint', $assigned_ids ) ) ) );
		if ( empty( $ids ) || ! function_exists( 'pll_get_term_translations' ) ) {
			return $ids;
		}
		$with_trs = $ids;
		foreach ( $ids as $cid ) {
			$trs = pll_get_term_translations( $cid );
			if ( is_array( $trs ) ) {
				foreach ( $trs as $tr_cid ) {
					$tr_cid = absint( $tr_cid );
					if ( $tr_cid > 0 ) {
						$with_trs[] = $tr_cid;
					}
				}
			}
		}
		return array_values( array_unique( $with_trs ) );
	}

	/**
	 * Filter & prioritize boxes or cards for a given WooCommerce product dynamically by its categories.
	 *
	 * @param \WC_Product $product Product object.
	 * @param string      $kind    'boxes' or 'cards'.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_items_for_product( \WC_Product $product, string $kind = 'boxes' ): array {
		$base_id  = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		$override = (string) get_post_meta( $base_id, self::META_OVERRIDE, true );
		if ( 'disabled' === $override ) {
			return array();
		}

		$config = self::get_config();
		$pool   = isset( $config[ $kind ] ) && is_array( $config[ $kind ] ) ? $config[ $kind ] : array();
		if ( empty( $pool ) ) {
			return array();
		}

		$custom_ids = array();
		if ( 'boxes' === $kind && 'custom' === $override ) {
			$raw_custom = get_post_meta( $base_id, self::META_BOX_IDS, true );
			$custom_ids = is_array( $raw_custom ) ? array_map( 'strval', $raw_custom ) : array();
		}

		$product_cats  = self::get_expanded_product_category_ids( $product );
		$category_mode = (string) ( $config['category_mode'] ?? 'matched_then_universal' );

		$matched   = array();
		$universal = array();

		foreach ( $pool as $item ) {
			if ( ! is_array( $item ) || empty( $item['active'] ) || empty( $item['id'] ) ) {
				continue;
			}
			if ( ! empty( $custom_ids ) ) {
				if ( in_array( (string) $item['id'], $custom_ids, true ) ) {
					$item['_wsp_cat_matched'] = true;
					$matched[]                = $item;
				}
				continue;
			}

			$assigned = isset( $item['category_ids'] ) && is_array( $item['category_ids'] )
				? self::expand_assigned_category_ids( $item['category_ids'] )
				: array();

			if ( empty( $assigned ) ) {
				$item['_wsp_cat_matched'] = false;
				$universal[]              = $item;
			} elseif ( ! empty( array_intersect( $product_cats, $assigned ) ) ) {
				$item['_wsp_cat_matched'] = true;
				$matched[]                = $item;
			}
		}

		if ( 'matched_only_if_found' === $category_mode && ! empty( $matched ) ) {
			return $matched;
		}
		return array_merge( $matched, $universal );
	}

	/**
	 * Lookup single active box or card by ID from config.
	 *
	 * @param string $id   Item ID.
	 * @param string $kind 'boxes' or 'cards'.
	 * @return array<string, mixed>|null
	 */
	public static function find_item_by_id( string $id, string $kind = 'boxes' ): ?array {
		if ( '' === $id ) {
			return null;
		}
		$config = self::get_config();
		$pool   = isset( $config[ $kind ] ) && is_array( $config[ $kind ] ) ? $config[ $kind ] : array();
		foreach ( $pool as $item ) {
			if ( is_array( $item ) && ! empty( $item['active'] ) && isset( $item['id'] ) && (string) $item['id'] === $id ) {
				return $item;
			}
		}
		return null;
	}

	/**
	 * Render the interactive Gift Wrapping & Greeting Card selector inside a single product form or modular widget.
	 *
	 * @param \WC_Product          $product Product object.
	 * @param array<string, mixed> $args    Optional render options (`standalone` => bool, `position` => string, `force` => bool).
	 */
	public static function render_product_selector( \WC_Product $product, array $args = array() ): void {
		if ( ! self::is_enabled() ) {
			return;
		}

		$base_id  = $product->get_parent_id() > 0 ? $product->get_parent_id() : $product->get_id();
		$override = (string) get_post_meta( $base_id, self::META_OVERRIDE, true );
		if ( 'disabled' === $override ) {
			return;
		}

		$standalone = ! empty( $args['standalone'] );
		if ( ! $standalone && ! empty( self::$rendered_scopes[ $base_id ] ) && empty( $args['force'] ) ) {
			// Still print lightweight hidden fields if inside a secondary form? No, let standalone sync,
			// and keep one selector per purchase block cleanly.
			return;
		}
		self::$rendered_scopes[ $base_id ] = true;

		$config        = self::get_config();
		$boxes         = ( 'yes' === ( $config['allow_boxes'] ?? 'yes' ) ) ? self::get_items_for_product( $product, 'boxes' ) : array();
		$cards         = ( 'yes' === ( $config['allow_cards'] ?? 'yes' ) ) ? self::get_items_for_product( $product, 'cards' ) : array();
		$allow_message = ( 'yes' === ( $config['allow_message'] ?? 'yes' ) );
		$show_badge    = ( 'yes' === ( $config['show_price_badge'] ?? 'yes' ) );
		$def_expanded  = ( 'yes' === ( $config['default_expanded'] ?? 'no' ) );
		$max_len       = max( 40, min( 1000, (int) ( $config['max_message_len'] ?? 250 ) ) );

		if ( empty( $boxes ) && empty( $cards ) && ! $allow_message ) {
			return;
		}

		$lang         = Polylang_Compat::current_lang();
		$toggle_label = self::get_ui_text( 'toggle_title' );

		$min_price = null;
		foreach ( $boxes as $b ) {
			$p = max( 0.0, (float) ( $b['price'] ?? 0 ) );
			if ( null === $min_price || $p < $min_price ) {
				$min_price = $p;
			}
		}

		$first_box_id = ! empty( $boxes[0]['id'] ) ? (string) $boxes[0]['id'] : '';
		?>
		<div
			class="wsp-gift-wrap-box <?php echo $standalone ? 'is-standalone' : 'is-inline'; ?> <?php echo $def_expanded ? 'is-active' : ''; ?>"
			data-wsp-gift-scope="<?php echo absint( $base_id ); ?>"
			data-wsp-gift-standalone="<?php echo $standalone ? '1' : '0'; ?>"
			data-default-expanded="<?php echo $def_expanded ? '1' : '0'; ?>"
		>
			<label class="wsp-gift-toggle-row">
				<span class="wsp-gift-toggle-left">
					<input
						type="checkbox"
						class="wsp-gift-enable-cb"
						name="wsp_gift_enabled"
						value="1"
						autocomplete="off"
						<?php checked( $def_expanded ); ?>
					/>
					<span class="wsp-gift-checkbox-ui" aria-hidden="true">
						<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
					</span>
					<span class="wsp-gift-icon" aria-hidden="true">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>
					</span>
					<span class="wsp-gift-toggle-title"><?php echo esc_html( $toggle_label ); ?></span>
				</span>
				<?php if ( $show_badge ) : ?>
					<span class="wsp-gift-price-hint">
						<?php
						if ( null === $min_price || $min_price <= 0 ) {
							echo esc_html( self::get_ui_text( 'complimentary' ) );
						} else {
							printf(
								/* translators: %s: formatted minimum gift price */
								esc_html__( 'From +%s', 'wsp-elementor-product' ),
								wp_kses_post( wc_price( $min_price ) )
							);
						}
						?>
					</span>
				<?php endif; ?>
			</label>

			<div class="wsp-gift-drawer" <?php echo $def_expanded ? '' : 'hidden'; ?>>
				<?php if ( ! empty( $boxes ) ) : ?>
					<div class="wsp-gift-section">
						<div class="wsp-gift-section-head">
							<span><?php echo esc_html( self::get_ui_text( 'step1_title' ) ); ?></span>
							<small><?php echo esc_html( self::get_ui_text( 'matched_hint' ) ); ?></small>
						</div>
						<div class="wsp-gift-grid">
							<?php foreach ( $boxes as $idx => $box ) : ?>
								<?php
								$bid       = (string) $box['id'];
								$bprice    = max( 0.0, (float) ( $box['price'] ?? 0 ) );
								$btitle    = self::get_localized_item_text( $box, 'title', $lang );
								$bdesc     = self::get_localized_item_text( $box, 'desc', $lang );
								$bimg      = self::get_item_image_url( $box, 'box' );
								$is_first  = ( 0 === $idx );
								$cat_match = ! empty( $box['_wsp_cat_matched'] );
								?>
								<label class="wsp-gift-card-option <?php echo $is_first ? 'is-selected' : ''; ?>">
									<input
										type="radio"
										class="wsp-gift-box-radio"
										name="wsp_gift_box_id"
										value="<?php echo esc_attr( $bid ); ?>"
										data-price="<?php echo esc_attr( (string) $bprice ); ?>"
										data-title="<?php echo esc_attr( $btitle ); ?>"
										<?php checked( $is_first ); ?>
									/>
									<span class="wsp-gift-thumb-wrap">
										<img src="<?php echo esc_url( $bimg ); ?>" alt="<?php echo esc_attr( $btitle ); ?>" loading="lazy" />
										<?php if ( $cat_match ) : ?>
											<span class="wsp-gift-match-dot" title="<?php esc_attr_e( 'Matched for this category', 'wsp-elementor-product' ); ?>"><svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
										<?php endif; ?>
									</span>
									<span class="wsp-gift-card-info">
										<strong class="wsp-gift-card-title"><?php echo esc_html( $btitle ); ?></strong>
										<?php if ( '' !== $bdesc ) : ?>
											<span class="wsp-gift-card-desc"><?php echo esc_html( $bdesc ); ?></span>
										<?php endif; ?>
										<span class="wsp-gift-card-price">
											<?php echo $bprice > 0 ? '+' . wp_kses_post( wc_price( $bprice ) ) : esc_html__( 'Free', 'wsp-elementor-product' ); ?>
										</span>
									</span>
									<span class="wsp-gift-check-mark" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
				<?php else : ?>
					<input type="hidden" name="wsp_gift_box_id" value="<?php echo esc_attr( $first_box_id ); ?>" />
				<?php endif; ?>

				<?php if ( ! empty( $cards ) ) : ?>
					<div class="wsp-gift-section">
						<div class="wsp-gift-section-head">
							<span><?php echo esc_html( self::get_ui_text( 'step2_title' ) ); ?></span>
						</div>
						<div class="wsp-gift-grid is-cards">
							<label class="wsp-gift-card-option is-none is-selected">
								<input
									type="radio"
									class="wsp-gift-card-radio"
									name="wsp_gift_card_id"
									value=""
									data-price="0"
									data-title=""
									checked
								/>
								<span class="wsp-gift-thumb-wrap is-empty-card" aria-hidden="true">—</span>
								<span class="wsp-gift-card-info">
									<strong class="wsp-gift-card-title"><?php echo esc_html( self::get_ui_text( 'no_card_title' ) ); ?></strong>
									<span class="wsp-gift-card-price"><?php echo esc_html( self::get_ui_text( 'no_card_sub' ) ); ?></span>
								</span>
								<span class="wsp-gift-check-mark" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
							</label>

							<?php foreach ( $cards as $card ) : ?>
								<?php
								$cid    = (string) $card['id'];
								$cprice = max( 0.0, (float) ( $card['price'] ?? 0 ) );
								$ctitle = self::get_localized_item_text( $card, 'title', $lang );
								$cdesc  = self::get_localized_item_text( $card, 'desc', $lang );
								$cimg   = self::get_item_image_url( $card, 'card' );
								?>
								<label class="wsp-gift-card-option">
									<input
										type="radio"
										class="wsp-gift-card-radio"
										name="wsp_gift_card_id"
										value="<?php echo esc_attr( $cid ); ?>"
										data-price="<?php echo esc_attr( (string) $cprice ); ?>"
										data-title="<?php echo esc_attr( $ctitle ); ?>"
									/>
									<span class="wsp-gift-thumb-wrap">
										<img src="<?php echo esc_url( $cimg ); ?>" alt="<?php echo esc_attr( $ctitle ); ?>" loading="lazy" />
									</span>
									<span class="wsp-gift-card-info">
										<strong class="wsp-gift-card-title"><?php echo esc_html( $ctitle ); ?></strong>
										<?php if ( '' !== $cdesc ) : ?>
											<span class="wsp-gift-card-desc"><?php echo esc_html( $cdesc ); ?></span>
										<?php endif; ?>
										<span class="wsp-gift-card-price">
											<?php echo $cprice > 0 ? '+' . wp_kses_post( wc_price( $cprice ) ) : esc_html__( 'Free', 'wsp-elementor-product' ); ?>
										</span>
									</span>
									<span class="wsp-gift-check-mark" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>
								</label>
							<?php endforeach; ?>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( $allow_message ) : ?>
					<div class="wsp-gift-section">
						<div class="wsp-gift-section-head">
							<label for="wsp-gift-msg-<?php echo absint( $base_id ); ?>">
								<?php echo esc_html( self::get_ui_text( 'msg_title' ) ); ?>
							</label>
							<span class="wsp-gift-char-count">0 / <?php echo absint( $max_len ); ?></span>
						</div>
						<textarea
							id="wsp-gift-msg-<?php echo absint( $base_id ); ?>"
							class="wsp-gift-message-input"
							name="wsp_gift_message"
							rows="2"
							maxlength="<?php echo absint( $max_len ); ?>"
							placeholder="<?php echo esc_attr( self::get_ui_text( 'msg_placeholder' ) ); ?>"
						></textarea>
					</div>
				<?php endif; ?>

				<div class="wsp-gift-summary-bar">
					<span class="wsp-gift-summary-text"><?php echo esc_html( self::get_ui_text( 'summary_label' ) ); ?></span>
					<strong class="wsp-gift-summary-total"><?php esc_html_e( 'Free', 'wsp-elementor-product' ); ?></strong>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Capture submitted gift wrapping options into WooCommerce cart item data.
	 * Works uniformly for normal form submit, variable products, AJAX Add to Cart & Buy Now.
	 * Always validates box/card prices server-side from saved config (never trusts client price).
	 *
	 * @param array<string, mixed> $cart_item_data Existing cart item data.
	 * @param int                  $product_id     Product ID.
	 * @param int                  $variation_id   Variation ID.
	 * @param int                  $quantity       Quantity.
	 * @return array<string, mixed>
	 */
	public static function capture_cart_item_data( array $cart_item_data, int $product_id, int $variation_id = 0, int $quantity = 1 ): array {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- WooCommerce add-to-cart hooks run inside verified WC & AJAX handlers.
		if ( empty( $_POST['wsp_gift_enabled'] ) || '0' === (string) $_POST['wsp_gift_enabled'] || 'false' === (string) $_POST['wsp_gift_enabled'] ) {
			return $cart_item_data;
		}

		$box_id  = isset( $_POST['wsp_gift_box_id'] ) ? sanitize_text_field( wp_unslash( $_POST['wsp_gift_box_id'] ) ) : '';
		$card_id = isset( $_POST['wsp_gift_card_id'] ) ? sanitize_text_field( wp_unslash( $_POST['wsp_gift_card_id'] ) ) : '';
		$message = isset( $_POST['wsp_gift_message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['wsp_gift_message'] ) ) : '';
		// phpcs:enable

		$config  = self::get_config();
		$max_len = max( 40, min( 1000, (int) ( $config['max_message_len'] ?? 250 ) ) );
		$msg_len = function_exists( 'mb_strlen' ) ? mb_strlen( $message ) : strlen( $message );
		if ( $msg_len > $max_len ) {
			$message = function_exists( 'mb_substr' ) ? mb_substr( $message, 0, $max_len ) : substr( $message, 0, $max_len );
		}

		$lang       = Polylang_Compat::current_lang();
		$box        = '' !== $box_id ? self::find_item_by_id( $box_id, 'boxes' ) : null;
		$card       = ( 'yes' === ( $config['allow_cards'] ?? 'yes' ) && '' !== $card_id ) ? self::find_item_by_id( $card_id, 'cards' ) : null;
		$box_price  = $box ? max( 0.0, (float) ( $box['price'] ?? 0 ) ) : 0.0;
		$card_price = $card ? max( 0.0, (float) ( $card['price'] ?? 0 ) ) : 0.0;
		$total_fee  = round( $box_price + $card_price, 2 );

		// If neither box, card, nor message exists, ignore empty enable flag.
		if ( ! $box && ! $card && '' === trim( $message ) ) {
			return $cart_item_data;
		}

		$gift_payload = array(
			'enabled'    => true,
			'box_id'     => $box ? (string) $box['id'] : '',
			'box_title'  => $box ? self::get_localized_item_text( $box, 'title', $lang ) : '',
			'box_price'  => $box_price,
			'box_image'  => $box ? self::get_item_image_url( $box, 'box' ) : '',
			'card_id'    => $card ? (string) $card['id'] : '',
			'card_title' => $card ? self::get_localized_item_text( $card, 'title', $lang ) : '',
			'card_price' => $card_price,
			'card_image' => $card ? self::get_item_image_url( $card, 'card' ) : '',
			'message'    => ( 'yes' === ( $config['allow_message'] ?? 'yes' ) ) ? trim( $message ) : '',
			'total_fee'  => $total_fee,
		);

		$cart_item_data[ self::CART_META_KEY ] = $gift_payload;
		// Guarantee per-item individuality when two identical items have different boxes/cards/messages.
		$cart_item_data['wsp_gift_unique'] = md5( wp_json_encode( $gift_payload ) );

		return $cart_item_data;
	}

	/**
	 * Restore gift wrap data cleanly when cart loads from session.
	 *
	 * @param array<string, mixed> $cart_item Cart item array.
	 * @param array<string, mixed> $values    Session values.
	 * @return array<string, mixed>
	 */
	public static function restore_cart_item_from_session( array $cart_item, array $values ): array {
		if ( isset( $values[ self::CART_META_KEY ] ) && is_array( $values[ self::CART_META_KEY ] ) ) {
			$cart_item[ self::CART_META_KEY ] = $values[ self::CART_META_KEY ];
		}
		if ( isset( $values['wsp_gift_unique'] ) ) {
			$cart_item['wsp_gift_unique'] = $values['wsp_gift_unique'];
		}
		return $cart_item;
	}

	/**
	 * Add gift wrap fee cleanly to each individual cart item's unit price.
	 * Guarded per cart-item-key + object instance ID so multiple calculate_totals() calls never double-charge.
	 *
	 * @param \WC_Cart $cart WooCommerce cart object.
	 */
	public static function apply_cart_item_gift_fee( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || $cart->is_empty() ) {
			return;
		}
		if ( is_admin() && ! defined( 'DOING_AJAX' ) ) {
			return;
		}

		foreach ( $cart->get_cart() as $cart_item_key => $cart_item ) {
			if ( empty( $cart_item[ self::CART_META_KEY ] ) || ! is_array( $cart_item[ self::CART_META_KEY ] ) ) {
				continue;
			}
			$gift_fee = max( 0.0, (float) ( $cart_item[ self::CART_META_KEY ]['total_fee'] ?? 0 ) );
			if ( $gift_fee <= 0 || empty( $cart_item['data'] ) || ! ( $cart_item['data'] instanceof \WC_Product ) ) {
				continue;
			}

			$product_obj = $cart_item['data'];
			$obj_sig     = $cart_item_key . ':' . spl_object_id( $product_obj );
			if ( isset( self::$fee_applied_objects[ $obj_sig ] ) ) {
				continue;
			}

			$base_price = (float) $product_obj->get_price( 'edit' );
			$product_obj->set_price( $base_price + $gift_fee );
			self::$fee_applied_objects[ $obj_sig ] = true;
		}
	}

	/**
	 * Display Gift Box, Greeting Card, Message & Fee on Cart, Mini-Cart, and Checkout items.
	 *
	 * @param array<int, array<string, mixed>> $item_data Existing item metadata rows.
	 * @param array<string, mixed>             $cart_item Cart item array.
	 * @return array<int, array<string, mixed>>
	 */
	public static function display_cart_item_data( array $item_data, array $cart_item ): array {
		if ( empty( $cart_item[ self::CART_META_KEY ] ) || ! is_array( $cart_item[ self::CART_META_KEY ] ) ) {
			return $item_data;
		}
		$g           = $cart_item[ self::CART_META_KEY ];
		$config      = self::get_config();
		$show_thumbs = ( 'yes' === ( $config['show_cart_thumbs'] ?? 'yes' ) );

		if ( ! empty( $g['box_title'] ) ) {
			$price_str = (float) $g['box_price'] > 0
				? ' (+' . Plugin::clean_price_text( (string) wc_price( (float) $g['box_price'] ) ) . ')'
				: ' (' . __( 'Free', 'wsp-elementor-product' ) . ')';
			$thumb_html = ( $show_thumbs && ! empty( $g['box_image'] ) )
				? '<img class="wsp-cart-gift-thumb" src="' . esc_url( $g['box_image'] ) . '" alt="" />'
				: '';

			$item_data[] = array(
				'key'     => __( 'Gift Box', 'wsp-elementor-product' ),
				'value'   => $g['box_title'] . $price_str,
				'display' => '<span class="wsp-cart-gift-val">' . $thumb_html . '<span>' . esc_html( $g['box_title'] . $price_str ) . '</span></span>',
			);
		}

		if ( ! empty( $g['card_title'] ) ) {
			$cprice_str = (float) $g['card_price'] > 0
				? ' (+' . Plugin::clean_price_text( (string) wc_price( (float) $g['card_price'] ) ) . ')'
				: ' (' . __( 'Free', 'wsp-elementor-product' ) . ')';
			$cthumb_html = ( $show_thumbs && ! empty( $g['card_image'] ) )
				? '<img class="wsp-cart-gift-thumb" src="' . esc_url( $g['card_image'] ) . '" alt="" />'
				: '';

			$item_data[] = array(
				'key'     => __( 'Greeting Card', 'wsp-elementor-product' ),
				'value'   => $g['card_title'] . $cprice_str,
				'display' => '<span class="wsp-cart-gift-val">' . $cthumb_html . '<span>' . esc_html( $g['card_title'] . $cprice_str ) . '</span></span>',
			);
		}

		if ( ! empty( $g['message'] ) ) {
			$item_data[] = array(
				'key'     => __( 'Gift Message', 'wsp-elementor-product' ),
				'value'   => $g['message'],
				'display' => '<span class="wsp-cart-gift-msg">&ldquo;' . esc_html( $g['message'] ) . '&rdquo;</span>',
			);
		}

		return $item_data;
	}

	/**
	 * Persist Gift Wrapping metadata permanently into WooCommerce Order Line Items.
	 * Visible metadata keys ensure native display in Admin Orders, Thank You, Emails, Invoices & Likadeo View Order.
	 *
	 * @param \WC_Order_Item_Product $item          Order item.
	 * @param string                 $cart_item_key Cart key.
	 * @param array<string, mixed>   $values        Cart values.
	 * @param \WC_Order              $order         Order object.
	 */
	public static function save_order_item_meta( $item, string $cart_item_key, array $values, $order ): void {
		if ( empty( $values[ self::CART_META_KEY ] ) || ! is_array( $values[ self::CART_META_KEY ] ) ) {
			return;
		}
		try {
			$g = $values[ self::CART_META_KEY ];

			if ( ! empty( $g['box_title'] ) ) {
				$bval = $g['box_title'];
				if ( (float) $g['box_price'] > 0 ) {
					$bval .= ' (+' . Plugin::clean_price_text( (string) wc_price( (float) $g['box_price'] ) ) . ')';
				}
				$item->add_meta_data( __( 'Gift Box', 'wsp-elementor-product' ), $bval, true );
			}

			if ( ! empty( $g['card_title'] ) ) {
				$cval = $g['card_title'];
				if ( (float) $g['card_price'] > 0 ) {
					$cval .= ' (+' . Plugin::clean_price_text( (string) wc_price( (float) $g['card_price'] ) ) . ')';
				}
				$item->add_meta_data( __( 'Greeting Card', 'wsp-elementor-product' ), $cval, true );
			}

			if ( ! empty( $g['message'] ) ) {
				$item->add_meta_data( __( 'Gift Message', 'wsp-elementor-product' ), $g['message'], true );
			}

			if ( (float) ( $g['total_fee'] ?? 0 ) > 0 ) {
				$item->add_meta_data( __( 'Gift Wrap Fee (per item)', 'wsp-elementor-product' ), Plugin::clean_price_text( (string) wc_price( (float) $g['total_fee'] ) ), true );
			}

			// Store structured payload for visual preview thumbnails inside order screens.
			$item->add_meta_data( self::ORDER_JSON_KEY, wp_json_encode( $g ), true );
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'record_diagnostic_error' ) ) {
				Plugin::record_diagnostic_error( $e, 'Gift_Wrapping::save_order_item_meta' );
			}
		}
	}

	/**
	 * Show tiny visual thumbnails for selected Box & Card on Customer Order Details / Emails.
	 *
	 * @param int            $item_id Order item ID.
	 * @param \WC_Order_Item $item    Order item object.
	 * @param \WC_Order      $order   Order object.
	 * @param bool           $plain   Plain text email flag.
	 */
	public static function render_order_item_visual_thumbs( int $item_id, $item, $order, bool $plain = false ): void {
		if ( $plain || ! ( $item instanceof \WC_Order_Item ) ) {
			return;
		}
		self::output_order_thumb_strip( $item );
	}

	/**
	 * Show tiny visual thumbnails for selected Box & Card in WooCommerce Admin Edit Order screen.
	 *
	 * @param int               $item_id Order item ID.
	 * @param \WC_Order_Item    $item    Order item object.
	 * @param \WC_Product|false $product Product object.
	 */
	public static function render_admin_order_item_thumbs( int $item_id, $item, $product ): void {
		if ( ! ( $item instanceof \WC_Order_Item ) ) {
			return;
		}
		self::output_order_thumb_strip( $item );
	}

	/**
	 * Output thumbnail strip from _wsp_gift_wrap_data order item meta.
	 *
	 * @param \WC_Order_Item $item Order item.
	 */
	private static function output_order_thumb_strip( \WC_Order_Item $item ): void {
		$raw = $item->get_meta( self::ORDER_JSON_KEY, true );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return;
		}
		$g = json_decode( $raw, true );
		if ( ! is_array( $g ) || ( empty( $g['box_image'] ) && empty( $g['card_image'] ) ) ) {
			return;
		}
		?>
		<div class="wsp-order-gift-thumbs">
			<?php if ( ! empty( $g['box_image'] ) ) : ?>
				<span class="wsp-order-gift-chip">
					<img src="<?php echo esc_url( (string) $g['box_image'] ); ?>" alt="<?php echo esc_attr( (string) ( $g['box_title'] ?? '' ) ); ?>" />
					<span><?php echo esc_html( (string) ( $g['box_title'] ?? '' ) ); ?></span>
				</span>
			<?php endif; ?>
			<?php if ( ! empty( $g['card_image'] ) ) : ?>
				<span class="wsp-order-gift-chip">
					<img src="<?php echo esc_url( (string) $g['card_image'] ); ?>" alt="<?php echo esc_attr( (string) ( $g['card_title'] ?? '' ) ); ?>" />
					<span><?php echo esc_html( (string) ( $g['card_title'] ?? '' ) ); ?></span>
				</span>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Check whether an order contains any Gift Wrapped items.
	 */
	public static function order_has_gift_wrapping( \WC_Order $order ): bool {
		foreach ( $order->get_items() as $item ) {
			$raw = $item->get_meta( self::ORDER_JSON_KEY, true );
			if ( is_string( $raw ) && '' !== $raw ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Collect customer's orders that include Gift Wrapping details.
	 *
	 * @param int $user_id Customer ID.
	 * @param int $limit   Max recent orders to inspect.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_customer_gift_orders( int $user_id, int $limit = 20 ): array {
		if ( $user_id <= 0 || ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'customer' => $user_id,
				'limit'    => max( 5, $limit ),
				'orderby'  => 'date',
				'order'    => 'DESC',
			)
		);
		$out = array();
		foreach ( (array) $orders as $order ) {
			if ( ! ( $order instanceof \WC_Order ) ) {
				continue;
			}
			$gift_items = array();
			foreach ( $order->get_items() as $item ) {
				$raw = $item->get_meta( self::ORDER_JSON_KEY, true );
				if ( ! is_string( $raw ) || '' === $raw ) {
					continue;
				}
				$g = json_decode( $raw, true );
				if ( ! is_array( $g ) ) {
					continue;
				}
				$gift_items[] = array(
					'product_name' => $item->get_name(),
					'box_title'    => (string) ( $g['box_title'] ?? '' ),
					'box_image'    => (string) ( $g['box_image'] ?? '' ),
					'card_title'   => (string) ( $g['card_title'] ?? '' ),
					'card_image'   => (string) ( $g['card_image'] ?? '' ),
					'message'      => (string) ( $g['message'] ?? '' ),
					'total_fee'    => (float) ( $g['total_fee'] ?? 0 ),
				);
			}
			if ( ! empty( $gift_items ) ) {
				$out[] = array(
					'order_id'     => $order->get_id(),
					'order_number' => $order->get_order_number(),
					'date'         => $order->get_date_created() ? wc_format_datetime( $order->get_date_created() ) : '',
					'status'       => $order->get_status(),
					'status_name'  => wc_get_order_status_name( $order->get_status() ),
					'view_url'     => $order->get_view_order_url(),
					'items'        => $gift_items,
				);
			}
		}
		return $out;
	}

	/**
	 * Render a clean Gift Summary Box on Customer View Order screen.
	 */
	public static function render_order_gift_summary_box( \WC_Order $order ): void {
		$items = array();
		foreach ( $order->get_items() as $item ) {
			$raw = $item->get_meta( self::ORDER_JSON_KEY, true );
			if ( ! is_string( $raw ) || '' === $raw ) {
				continue;
			}
			$g = json_decode( $raw, true );
			if ( is_array( $g ) ) {
				$items[] = array(
					'name' => $item->get_name(),
					'gift' => $g,
				);
			}
		}
		if ( empty( $items ) ) {
			return;
		}
		?>
		<div class="wsp-acc-order-gift-box">
			<div class="wsp-acc-order-gift-head">
				<span class="wsp-acc-gift-ico" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg></span>
				<strong><?php esc_html_e( 'Luxury Gift Packaging & Messages in This Order', 'wsp-elementor-product' ); ?></strong>
			</div>
			<div class="wsp-acc-order-gift-list">
				<?php foreach ( $items as $entry ) : ?>
					<?php $g = $entry['gift']; ?>
					<div class="wsp-acc-order-gift-row">
						<div class="wsp-acc-order-gift-prod"><?php echo esc_html( $entry['name'] ); ?></div>
						<div class="wsp-acc-order-gift-meta">
							<?php if ( ! empty( $g['box_title'] ) ) : ?>
								<span class="wsp-order-gift-chip">
									<?php if ( ! empty( $g['box_image'] ) ) : ?>
										<img src="<?php echo esc_url( (string) $g['box_image'] ); ?>" alt="" />
									<?php endif; ?>
									<span><?php echo esc_html( (string) $g['box_title'] ); ?></span>
								</span>
							<?php endif; ?>
							<?php if ( ! empty( $g['card_title'] ) ) : ?>
								<span class="wsp-order-gift-chip">
									<?php if ( ! empty( $g['card_image'] ) ) : ?>
										<img src="<?php echo esc_url( (string) $g['card_image'] ); ?>" alt="" />
									<?php endif; ?>
									<span><?php echo esc_html( (string) $g['card_title'] ); ?></span>
								</span>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $g['message'] ) ) : ?>
							<blockquote class="wsp-acc-gift-quote">&ldquo;<?php echo esc_html( (string) $g['message'] ); ?>&rdquo;</blockquote>
						<?php endif; ?>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Build the Account Dashboard Overview card showcasing Gift Wrapping & customer gift orders.
	 */
	public static function get_account_gift_showcase_card( int $user_id ): string {
		if ( ! self::is_enabled() ) {
			return '';
		}
		$cfg = self::get_config();
		if ( 'yes' !== ( $cfg['show_account_showcase'] ?? 'yes' ) ) {
			return '';
		}

		$lang        = Polylang_Compat::current_lang();
		$gift_orders = $user_id > 0 ? self::get_customer_gift_orders( $user_id, 12 ) : array();
		$boxes       = array();
		if ( 'yes' === ( $cfg['allow_boxes'] ?? 'yes' ) ) {
			foreach ( (array) ( $cfg['boxes'] ?? array() ) as $box ) {
				if ( ! empty( $box['active'] ) ) {
					$boxes[] = $box;
				}
			}
		}
		if ( empty( $gift_orders ) && empty( $boxes ) ) {
			return '';
		}

		$shop_url   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		$gifts_url  = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'wsp-gifts' ) : $shop_url;
		$has_tab    = ( 'yes' === ( $cfg['show_account_tab'] ?? 'yes' ) );

		ob_start();
		?>
		<section class="wsp-acc-gift-card" data-wsp-account-gift-card>
			<div class="wsp-acc-gift-head">
				<div class="wsp-acc-gift-head-main">
					<span class="wsp-acc-gift-badge">
						<?php esc_html_e( 'Gift Studio & Packaging', 'wsp-elementor-product' ); ?>
					</span>
					<h3>
						<?php
						echo ! empty( $gift_orders )
							? esc_html__( 'Your Gift-Wrapped Orders & Luxury Boxes', 'wsp-elementor-product' )
							: esc_html__( 'Complimentary & Bespoke Gift Presentation', 'wsp-elementor-product' );
						?>
					</h3>
				</div>
				<?php if ( $has_tab ) : ?>
					<a href="<?php echo esc_url( $gifts_url ); ?>" class="wsp-acc-gift-link wsp-acc-tab-link" data-endpoint="wsp-gifts">
						<?php esc_html_e( 'Explore Gift Studio →', 'wsp-elementor-product' ); ?>
					</a>
				<?php else : ?>
					<a href="<?php echo esc_url( $shop_url ); ?>" class="wsp-acc-gift-link">
						<?php esc_html_e( 'Shop Gifts →', 'wsp-elementor-product' ); ?>
					</a>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $gift_orders ) ) : ?>
				<div class="wsp-acc-gift-orders-strip">
					<?php foreach ( array_slice( $gift_orders, 0, 2 ) as $go ) : ?>
						<?php $first = $go['items'][0]; ?>
						<a href="<?php echo esc_url( (string) $go['view_url'] ); ?>" class="wsp-acc-gift-order-pill wsp-acc-order-trigger" data-order-id="<?php echo esc_attr( (string) $go['order_id'] ); ?>">
							<?php if ( ! empty( $first['box_image'] ) ) : ?>
								<img src="<?php echo esc_url( (string) $first['box_image'] ); ?>" alt="" class="wsp-acc-gift-thumb" />
							<?php else : ?>
								<span class="wsp-acc-gift-thumb is-fallback" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg></span>
							<?php endif; ?>
							<span class="wsp-acc-gift-order-meta">
								<strong>#<?php echo esc_html( (string) $go['order_number'] ); ?> · <?php echo esc_html( (string) $first['product_name'] ); ?></strong>
								<small>
									<?php echo esc_html( trim( implode( ' · ', array_filter( array( $first['box_title'], $first['card_title'] ) ) ) ) ); ?>
								</small>
							</span>
							<span class="wsp-acc-gift-order-cta"><?php esc_html_e( 'View', 'wsp-elementor-product' ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $boxes ) ) : ?>
				<div class="wsp-acc-gift-boxes-preview">
					<?php foreach ( array_slice( $boxes, 0, 3 ) as $box ) : ?>
						<?php
						$img_id  = absint( $box['image_id'] ?? 0 );
						$img_url = $img_id > 0 ? (string) wp_get_attachment_image_url( $img_id, 'thumbnail' ) : '';
						$b_title = self::get_localized_item_text( $box, 'title', $lang );
						$b_price = (float) ( $box['price'] ?? 0 );
						?>
						<div class="wsp-acc-gift-preview-item">
							<?php if ( '' !== $img_url ) : ?>
								<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $b_title ); ?>" />
							<?php else : ?>
								<span class="wsp-acc-gift-thumb is-fallback" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg></span>
							<?php endif; ?>
							<div class="wsp-acc-gift-preview-txt">
								<strong><?php echo esc_html( $b_title ); ?></strong>
								<span>
									<?php echo $b_price > 0 ? wp_kses_post( wc_price( $b_price ) ) : esc_html( self::get_ui_text( 'complimentary' ) ); ?>
								</span>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Render the full Gifts & Wrapping portal inside My Account (`wsp-gifts` tab).
	 */
	public static function render_account_gifts_portal( int $user_id ): void {
		if ( ! self::is_enabled() ) {
			echo '<p>' . esc_html__( 'Gift Wrapping is currently unavailable.', 'wsp-elementor-product' ) . '</p>';
			return;
		}
		$cfg         = self::get_config();
		$lang        = Polylang_Compat::current_lang();
		$gift_orders = $user_id > 0 ? self::get_customer_gift_orders( $user_id, 25 ) : array();
		$boxes       = array_values( array_filter( (array) ( $cfg['boxes'] ?? array() ), static function ( $b ) { return ! empty( $b['active'] ); } ) );
		$cards       = array_values( array_filter( (array) ( $cfg['cards'] ?? array() ), static function ( $c ) { return ! empty( $c['active'] ); } ) );
		$shop_url    = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
		?>
		<div class="wsp-acc-gifts-portal">
			<div class="wsp-acc-pane-head">
				<div>
					<h2><?php esc_html_e( 'Gift Studio & Wrapped Orders', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'View your previous gift-wrapped orders, personal greeting messages, and our bespoke gift boxes available on product pages.', 'wsp-elementor-product' ); ?></p>
				</div>
				<a href="<?php echo esc_url( $shop_url ); ?>" class="wsp-acc-pill-btn">
					<?php esc_html_e( 'Shop Gifts', 'wsp-elementor-product' ); ?> →
				</a>
			</div>

			<div class="wsp-acc-subpanel">
				<h3><?php esc_html_e( 'Your Gift-Wrapped Orders', 'wsp-elementor-product' ); ?></h3>
				<?php if ( empty( $gift_orders ) ) : ?>
					<p class="wsp-acc-muted-note">
						<?php esc_html_e( 'You have not placed a gift-wrapped order yet. Select any luxury Gift Box & Greeting Card directly on our product pages!', 'wsp-elementor-product' ); ?>
					</p>
				<?php else : ?>
					<div class="wsp-acc-gift-orders-grid">
						<?php foreach ( $gift_orders as $go ) : ?>
							<div class="wsp-acc-gift-order-card">
								<div class="wsp-acc-gift-order-top">
									<div>
										<strong>#<?php echo esc_html( (string) $go['order_number'] ); ?></strong>
										<span> · <?php echo esc_html( (string) $go['date'] ); ?></span>
									</div>
									<mark class="order-status status-<?php echo esc_attr( (string) $go['status'] ); ?>"><?php echo esc_html( (string) $go['status_name'] ); ?></mark>
								</div>
								<?php foreach ( $go['items'] as $item ) : ?>
									<div class="wsp-acc-gift-order-item">
										<div class="wsp-acc-gift-order-item-title"><?php echo esc_html( (string) $item['product_name'] ); ?></div>
										<div class="wsp-acc-order-gift-meta">
											<?php if ( '' !== $item['box_title'] ) : ?>
												<span class="wsp-order-gift-chip">
													<?php if ( '' !== $item['box_image'] ) : ?><img src="<?php echo esc_url( $item['box_image'] ); ?>" alt="" /><?php endif; ?>
													<span><?php echo esc_html( $item['box_title'] ); ?></span>
												</span>
											<?php endif; ?>
											<?php if ( '' !== $item['card_title'] ) : ?>
												<span class="wsp-order-gift-chip">
													<?php if ( '' !== $item['card_image'] ) : ?><img src="<?php echo esc_url( $item['card_image'] ); ?>" alt="" /><?php endif; ?>
													<span><?php echo esc_html( $item['card_title'] ); ?></span>
												</span>
											<?php endif; ?>
										</div>
										<?php if ( '' !== $item['message'] ) : ?>
											<blockquote class="wsp-acc-gift-quote">&ldquo;<?php echo esc_html( $item['message'] ); ?>&rdquo;</blockquote>
										<?php endif; ?>
									</div>
								<?php endforeach; ?>
								<div class="wsp-acc-gift-order-foot">
									<a href="<?php echo esc_url( (string) $go['view_url'] ); ?>" class="wsp-acc-outline-btn wsp-acc-order-trigger" data-order-id="<?php echo esc_attr( (string) $go['order_id'] ); ?>">
										<?php esc_html_e( 'Open Order Details', 'wsp-elementor-product' ); ?>
									</a>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<?php if ( ! empty( $boxes ) && 'yes' === ( $cfg['allow_boxes'] ?? 'yes' ) ) : ?>
				<div class="wsp-acc-subpanel">
					<h3><?php esc_html_e( 'Signature Gift Boxes', 'wsp-elementor-product' ); ?></h3>
					<div class="wsp-acc-catalog-grid">
						<?php foreach ( $boxes as $box ) : ?>
							<?php
							$img_id  = absint( $box['image_id'] ?? 0 );
							$img_url = $img_id > 0 ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : '';
							$b_title = self::get_localized_item_text( $box, 'title', $lang );
							$b_desc  = self::get_localized_item_text( $box, 'desc', $lang );
							$b_price = (float) ( $box['price'] ?? 0 );
							?>
							<div class="wsp-acc-catalog-card">
								<div class="wsp-acc-catalog-media">
									<?php if ( '' !== $img_url ) : ?>
										<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $b_title ); ?>" />
									<?php else : ?>
										<span class="wsp-acc-gift-thumb is-large is-fallback" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 12 20 22 4 22 4 12"/><rect x="2" y="7" width="20" height="5"/><line x1="12" y1="22" x2="12" y2="7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg></span>
									<?php endif; ?>
								</div>
								<div class="wsp-acc-catalog-body">
									<div class="wsp-acc-catalog-top">
										<strong><?php echo esc_html( $b_title ); ?></strong>
										<span class="wsp-acc-price-pill">
											<?php echo $b_price > 0 ? wp_kses_post( wc_price( $b_price ) ) : esc_html( self::get_ui_text( 'complimentary' ) ); ?>
										</span>
									</div>
									<?php if ( '' !== $b_desc ) : ?>
										<p><?php echo esc_html( $b_desc ); ?></p>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>

			<?php if ( ! empty( $cards ) && 'yes' === ( $cfg['allow_cards'] ?? 'yes' ) ) : ?>
				<div class="wsp-acc-subpanel">
					<h3><?php esc_html_e( 'Luxury Greeting Cards', 'wsp-elementor-product' ); ?></h3>
					<div class="wsp-acc-catalog-grid">
						<?php foreach ( $cards as $card ) : ?>
							<?php
							$img_id  = absint( $card['image_id'] ?? 0 );
							$img_url = $img_id > 0 ? (string) wp_get_attachment_image_url( $img_id, 'medium' ) : '';
							$c_title = self::get_localized_item_text( $card, 'title', $lang );
							$c_desc  = self::get_localized_item_text( $card, 'desc', $lang );
							$c_price = (float) ( $card['price'] ?? 0 );
							?>
							<div class="wsp-acc-catalog-card">
								<div class="wsp-acc-catalog-media">
									<?php if ( '' !== $img_url ) : ?>
										<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $c_title ); ?>" />
									<?php else : ?>
										<span class="wsp-acc-gift-thumb is-large is-fallback" aria-hidden="true"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22 6 12 13 2 6"/></svg></span>
									<?php endif; ?>
								</div>
								<div class="wsp-acc-catalog-body">
									<div class="wsp-acc-catalog-top">
										<strong><?php echo esc_html( $c_title ); ?></strong>
										<span class="wsp-acc-price-pill">
											<?php echo $c_price > 0 ? wp_kses_post( wc_price( $c_price ) ) : esc_html( self::get_ui_text( 'complimentary' ) ); ?>
										</span>
									</div>
									<?php if ( '' !== $c_desc ) : ?>
										<p><?php echo esc_html( $c_desc ); ?></p>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Register Per-Product Gift Wrapping override metabox in WooCommerce Product Editor.
	 */
	public static function register_product_metabox(): void {
		add_meta_box(
			'wsp_gift_wrap_override',
			__( 'Veltron Commerce: Gift Wrapping', 'wsp-elementor-product' ),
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
		wp_nonce_field( 'wsp_gw_product_meta', 'wsp_gw_product_nonce' );
		$override   = (string) get_post_meta( $post->ID, self::META_OVERRIDE, true );
		$override   = '' !== $override ? $override : 'default';
		$custom_ids = get_post_meta( $post->ID, self::META_BOX_IDS, true );
		$custom_ids = is_array( $custom_ids ) ? $custom_ids : array();
		$cfg        = self::get_config();
		$boxes      = isset( $cfg['boxes'] ) && is_array( $cfg['boxes'] ) ? $cfg['boxes'] : array();
		?>
		<p>
			<label for="wsp_gw_override"><strong><?php esc_html_e( 'Gift Wrapping Mode:', 'wsp-elementor-product' ); ?></strong></label>
			<select id="wsp_gw_override" name="wsp_gw_override" style="width:100%;margin-top:4px;">
				<option value="default" <?php selected( $override, 'default' ); ?>><?php esc_html_e( 'Default (Auto-Match Product Categories)', 'wsp-elementor-product' ); ?></option>
				<option value="disabled" <?php selected( $override, 'disabled' ); ?>><?php esc_html_e( 'Disable Gift Wrapping on This Product', 'wsp-elementor-product' ); ?></option>
				<option value="custom" <?php selected( $override, 'custom' ); ?>><?php esc_html_e( 'Use Specific Gift Boxes Only', 'wsp-elementor-product' ); ?></option>
			</select>
		</p>
		<?php if ( ! empty( $boxes ) ) : ?>
			<div style="margin-top:8px;padding:8px;border:1px solid #e5e7eb;border-radius:6px;background:#fafafa;">
				<strong style="display:block;margin-bottom:6px;font-size:12px;"><?php esc_html_e( 'Specific Boxes (when set above):', 'wsp-elementor-product' ); ?></strong>
				<?php foreach ( $boxes as $box ) : ?>
					<label style="display:flex;align-items:center;gap:6px;margin-bottom:4px;font-size:12px;">
						<input type="checkbox" name="wsp_gw_custom_boxes[]" value="<?php echo esc_attr( (string) ( $box['id'] ?? '' ) ); ?>" <?php checked( in_array( (string) ( $box['id'] ?? '' ), $custom_ids, true ) ); ?> />
						<span><?php echo esc_html( (string) ( $box['title'] ?? '' ) ); ?></span>
					</label>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * Save Per-Product Gift Wrapping metabox.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public static function save_product_metabox( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['wsp_gw_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wsp_gw_product_nonce'] ) ), 'wsp_gw_product_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$override = isset( $_POST['wsp_gw_override'] ) ? sanitize_key( wp_unslash( $_POST['wsp_gw_override'] ) ) : 'default';
		if ( ! in_array( $override, array( 'default', 'disabled', 'custom' ), true ) ) {
			$override = 'default';
		}
		update_post_meta( $post_id, self::META_OVERRIDE, $override );

		$custom = isset( $_POST['wsp_gw_custom_boxes'] ) && is_array( $_POST['wsp_gw_custom_boxes'] )
			? array_values( array_filter( array_map( 'sanitize_text_field', wp_unslash( $_POST['wsp_gw_custom_boxes'] ) ) ) )
			: array();
		update_post_meta( $post_id, self::META_BOX_IDS, $custom );
	}

	/**
	 * Handle saving Gift Wrapping settings, boxes & cards from Admin Dashboard.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$boxes = self::sanitize_submitted_items( isset( $_POST['boxes'] ) && is_array( $_POST['boxes'] ) ? wp_unslash( $_POST['boxes'] ) : array(), 'gw_box_' ); // phpcs:ignore WordPress.Security.InputNotSanitized
		$cards = self::sanitize_submitted_items( isset( $_POST['cards'] ) && is_array( $_POST['cards'] ) ? wp_unslash( $_POST['cards'] ) : array(), 'gw_card_' ); // phpcs:ignore WordPress.Security.InputNotSanitized

		$pos = isset( $_POST['position'] ) ? sanitize_key( wp_unslash( $_POST['position'] ) ) : 'above_atc';
		if ( ! in_array( $pos, array( 'above_atc', 'below_atc', 'manual' ), true ) ) {
			$pos = 'above_atc';
		}
		$cat_mode = isset( $_POST['category_mode'] ) ? sanitize_key( wp_unslash( $_POST['category_mode'] ) ) : 'matched_then_universal';
		if ( ! in_array( $cat_mode, array( 'matched_then_universal', 'matched_only_if_found' ), true ) ) {
			$cat_mode = 'matched_then_universal';
		}

		$ui_texts_in = isset( $_POST['ui_texts'] ) && is_array( $_POST['ui_texts'] ) ? wp_unslash( $_POST['ui_texts'] ) : array(); // phpcs:ignore WordPress.Security.InputNotSanitized
		$ui_texts    = array();
		foreach ( array_keys( self::get_editable_text_schema() ) as $tk ) {
			if ( isset( $ui_texts_in[ $tk ] ) && is_array( $ui_texts_in[ $tk ] ) ) {
				foreach ( $ui_texts_in[ $tk ] as $lc => $val ) {
					$ui_texts[ $tk ][ sanitize_key( (string) $lc ) ] = sanitize_text_field( (string) $val );
				}
			}
		}

		$new_cfg = array(
			'enabled'               => ! empty( $_POST['enabled'] ) ? 'yes' : 'no',
			'position'              => $pos,
			'category_mode'         => $cat_mode,
			'allow_boxes'           => ! empty( $_POST['allow_boxes'] ) ? 'yes' : 'no',
			'allow_cards'           => ! empty( $_POST['allow_cards'] ) ? 'yes' : 'no',
			'allow_message'         => ! empty( $_POST['allow_message'] ) ? 'yes' : 'no',
			'show_price_badge'      => ! empty( $_POST['show_price_badge'] ) ? 'yes' : 'no',
			'default_expanded'      => ! empty( $_POST['default_expanded'] ) ? 'yes' : 'no',
			'show_cart_thumbs'      => ! empty( $_POST['show_cart_thumbs'] ) ? 'yes' : 'no',
			'show_account_showcase' => ! empty( $_POST['show_account_showcase'] ) ? 'yes' : 'no',
			'show_account_tab'      => ! empty( $_POST['show_account_tab'] ) ? 'yes' : 'no',
			'max_message_len'       => max( 40, min( 1000, absint( $_POST['max_message_len'] ?? 250 ) ) ),
			'labels'                => array(),
			'ui_texts'              => $ui_texts,
			'boxes'                 => $boxes,
			'cards'                 => $cards,
		);

		self::save_config( $new_cfg );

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
	 * Sanitize posted box or card rows.
	 *
	 * @param array<mixed> $rows   Raw POST rows.
	 * @param string       $prefix ID prefix.
	 * @return array<int, array<string, mixed>>
	 */
	private static function sanitize_submitted_items( array $rows, string $prefix ): array {
		$clean = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$title = sanitize_text_field( (string) ( $row['title'] ?? '' ) );
			if ( '' === trim( $title ) ) {
				continue;
			}
			$id = sanitize_key( (string) ( $row['id'] ?? '' ) );
			if ( '' === $id ) {
				$id = $prefix . wp_generate_password( 6, false, false );
			}
			$cat_ids = isset( $row['category_ids'] ) && is_array( $row['category_ids'] )
				? array_values( array_unique( array_filter( array_map( 'absint', $row['category_ids'] ) ) ) )
				: array();

			$title_i18n = array();
			$desc_i18n  = array();
			foreach ( $row as $rk => $rv ) {
				if ( preg_match( '/^title_([a-z0-9_-]{2,8})$/i', (string) $rk, $m ) && '' !== trim( (string) $rv ) ) {
					$title_i18n[ sanitize_key( $m[1] ) ] = sanitize_text_field( (string) $rv );
				} elseif ( preg_match( '/^desc_([a-z0-9_-]{2,8})$/i', (string) $rk, $m ) && '' !== trim( (string) $rv ) ) {
					$desc_i18n[ sanitize_key( $m[1] ) ] = sanitize_text_field( (string) $rv );
				}
			}

			$clean[] = array(
				'id'           => $id,
				'title'        => $title,
				'title_i18n'   => $title_i18n,
				'desc'         => sanitize_text_field( (string) ( $row['desc'] ?? '' ) ),
				'desc_i18n'    => $desc_i18n,
				'price'        => max( 0.0, round( (float) str_replace( ',', '.', (string) ( $row['price'] ?? '0' ) ), 2 ) ),
				'image_id'     => absint( $row['image_id'] ?? 0 ),
				'category_ids' => $cat_ids,
				'active'       => ! empty( $row['active'] ),
			);
		}
		return $clean;
	}

	/**
	 * Build flat list of WooCommerce product_cat terms with hierarchy indentation for admin multi-select.
	 *
	 * @return array<int, array{term_id: int, label: string}>
	 */
	private static function get_product_categories_tree(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$by_parent = array();
		foreach ( $terms as $term ) {
			$by_parent[ (int) $term->parent ][] = $term;
		}

		$flat = array();
		$walk = static function ( int $parent_id, int $depth ) use ( &$walk, &$flat, $by_parent ): void {
			if ( empty( $by_parent[ $parent_id ] ) ) {
				return;
			}
			foreach ( $by_parent[ $parent_id ] as $t ) {
				$prefix = $depth > 0 ? str_repeat( '— ', $depth ) : '';
				$lang_tag = '';
				if ( function_exists( 'pll_get_term_language' ) ) {
					$tl = pll_get_term_language( $t->term_id );
					if ( $tl ) {
						$lang_tag = ' [' . strtoupper( (string) $tl ) . ']';
					}
				}
				$flat[] = array(
					'term_id' => (int) $t->term_id,
					'label'   => $prefix . $t->name . $lang_tag,
				);
				$walk( (int) $t->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );

		return $flat;
	}

	/**
	 * Render a single reusable box/card editor row (also used as JS clone template when $is_template = true).
	 *
	 * @param string                             $group       'boxes' or 'cards'.
	 * @param string|int                         $idx         Array index or '__INDEX__'.
	 * @param array<string, mixed>               $item        Item fields.
	 * @param array<int, array<string, mixed>>   $categories  Product categories list.
	 * @param bool                               $is_template True for hidden JS template.
	 */
	private static function render_item_editor_card( string $group, $idx, array $item, array $categories, bool $is_template = false ): void {
		$kind      = ( 'cards' === $group ) ? 'card' : 'box';
		$name_base = $group . '[' . $idx . ']';
		$img_id    = absint( $item['image_id'] ?? 0 );
		$img_url   = self::get_item_image_url( $item, $kind );
		$cat_ids   = isset( $item['category_ids'] ) && is_array( $item['category_ids'] ) ? array_map( 'absint', $item['category_ids'] ) : array();
		$title_i   = isset( $item['title_i18n'] ) && is_array( $item['title_i18n'] ) ? $item['title_i18n'] : array();
		$desc_i    = isset( $item['desc_i18n'] ) && is_array( $item['desc_i18n'] ) ? $item['desc_i18n'] : array();
		$is_active = isset( $item['active'] ) ? (bool) $item['active'] : true;
		$cur_sym   = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol() : '€';
		$langs     = array_values( array_diff( Polylang_Compat::get_active_languages(), array( 'en' ) ) );
		if ( empty( $langs ) ) {
			$langs = array( 'de', 'fr', 'fa' );
		}
		?>
		<div class="wsp-gw-editor-item" data-wsp-gw-item>
			<input type="hidden" name="<?php echo esc_attr( $name_base ); ?>[id]" value="<?php echo esc_attr( (string) ( $item['id'] ?? '' ) ); ?>" />
			<div class="wsp-gw-media-col">
				<div class="wsp-gw-thumb-preview">
					<img src="<?php echo esc_url( $img_url ); ?>" alt="" data-wsp-gw-preview />
				</div>
				<input type="hidden" name="<?php echo esc_attr( $name_base ); ?>[image_id]" value="<?php echo esc_attr( (string) $img_id ); ?>" data-wsp-gw-img-id />
				<div class="wsp-gw-media-btns">
					<button type="button" class="button button-small" data-wsp-gw-pick-img data-kind="<?php echo esc_attr( $kind ); ?>">
						<?php echo $img_id > 0 ? esc_html__( 'Change Image', 'wsp-elementor-product' ) : esc_html__( 'Upload / Pick Image', 'wsp-elementor-product' ); ?>
					</button>
					<button type="button" class="button button-link-delete button-small" data-wsp-gw-clear-img data-kind="<?php echo esc_attr( $kind ); ?>" <?php echo $img_id <= 0 ? 'hidden' : ''; ?>>
						<?php esc_html_e( 'Reset', 'wsp-elementor-product' ); ?>
					</button>
				</div>
			</div>

			<div class="wsp-gw-fields-col">
				<div class="wsp-gw-row-top">
					<div class="wsp-gw-field is-grow">
						<label><?php esc_html_e( 'Display Name (Default / EN)', 'wsp-elementor-product' ); ?></label>
						<input type="text" name="<?php echo esc_attr( $name_base ); ?>[title]" value="<?php echo esc_attr( (string) ( $item['title'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Signature Velvet Box', 'wsp-elementor-product' ); ?>" required />
					</div>
					<div class="wsp-gw-field is-price">
						<label><?php echo esc_html( sprintf( __( 'Extra Price (%s, 0 = Free)', 'wsp-elementor-product' ), $cur_sym ) ); ?></label>
						<div class="wsp-unit-input">
							<input type="number" step="0.01" min="0" name="<?php echo esc_attr( $name_base ); ?>[price]" value="<?php echo esc_attr( (string) ( $item['price'] ?? '0' ) ); ?>" />
							<span><?php echo esc_html( $cur_sym ); ?></span>
						</div>
					</div>
					<div class="wsp-gw-field is-active">
						<label><?php esc_html_e( 'Active', 'wsp-elementor-product' ); ?></label>
						<label class="wsp-toggle">
							<input type="checkbox" name="<?php echo esc_attr( $name_base ); ?>[active]" value="1" <?php checked( $is_active ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>
					<button type="button" class="button button-link-delete wsp-gw-delete-btn" data-wsp-gw-delete title="<?php esc_attr_e( 'Delete item', 'wsp-elementor-product' ); ?>">
						<span class="dashicons dashicons-trash"></span>
					</button>
				</div>

				<div class="wsp-gw-field">
					<label><?php esc_html_e( 'Short Subtitle / Description', 'wsp-elementor-product' ); ?></label>
					<input type="text" name="<?php echo esc_attr( $name_base ); ?>[desc]" value="<?php echo esc_attr( (string) ( $item['desc'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'e.g. Includes satin ribbon & protective pouch', 'wsp-elementor-product' ); ?>" />
				</div>

				<div class="wsp-gw-i18n-row">
					<?php foreach ( $langs as $lc ) : ?>
						<?php $is_rtl_lang = in_array( $lc, array( 'fa', 'ar', 'he' ), true ); ?>
						<div>
							<label><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></label>
							<input type="text" <?php echo $is_rtl_lang ? 'dir="rtl"' : ''; ?> name="<?php echo esc_attr( $name_base . '[title_' . $lc . ']' ); ?>" value="<?php echo esc_attr( (string) ( $title_i[ $lc ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( sprintf( __( '%s title...', 'wsp-elementor-product' ), strtoupper( $lc ) ) ); ?>" />
							<input type="text" <?php echo $is_rtl_lang ? 'dir="rtl"' : ''; ?> name="<?php echo esc_attr( $name_base . '[desc_' . $lc . ']' ); ?>" value="<?php echo esc_attr( (string) ( $desc_i[ $lc ] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( sprintf( __( '%s subtitle...', 'wsp-elementor-product' ), strtoupper( $lc ) ) ); ?>" />
						</div>
					<?php endforeach; ?>
				</div>

				<div class="wsp-gw-cats-wrap">
					<label>
						<?php esc_html_e( 'Assigned WooCommerce Categories', 'wsp-elementor-product' ); ?>
						<small><?php esc_html_e( '(Leave none selected = Universal fallback across ALL categories. Parent categories automatically match child categories & Polylang translations!)', 'wsp-elementor-product' ); ?></small>
					</label>
					<select name="<?php echo esc_attr( $name_base ); ?>[category_ids][]" multiple class="wsp-gw-cat-select">
						<?php foreach ( $categories as $cat ) : ?>
							<option value="<?php echo absint( $cat['term_id'] ); ?>" <?php selected( in_array( (int) $cat['term_id'], $cat_ids, true ) ); ?>>
								<?php echo esc_html( $cat['label'] ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Compute live Gift Wrapping orders, items, revenue & most popular box from WooCommerce order item meta.
	 *
	 * @return array{orders: int, items: int, revenue: float, top_box: string}
	 */
	public static function get_gift_order_stats(): array {
		global $wpdb;
		$oim_table = $wpdb->prefix . 'woocommerce_order_itemmeta';
		$oi_table  = $wpdb->prefix . 'woocommerce_order_items';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $oim_table ) ) !== $oim_table ) {
			return array( 'orders' => 0, 'items' => 0, 'revenue' => 0.0, 'top_box' => '—' );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT oi.order_id, oim.meta_value, COALESCE(CAST(oq.meta_value AS UNSIGNED), 1) AS qty
				FROM {$oim_table} oim
				INNER JOIN {$oi_table} oi ON oi.order_item_id = oim.order_item_id
				LEFT JOIN {$oim_table} oq ON oq.order_item_id = oim.order_item_id AND oq.meta_key = '_qty'
				WHERE oim.meta_key = %s
				ORDER BY oim.meta_id DESC
				LIMIT 500", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				self::ORDER_JSON_KEY
			),
			ARRAY_A
		);

		$order_ids = array();
		$items     = 0;
		$revenue   = 0.0;
		$box_freq  = array();
		foreach ( (array) $rows as $r ) {
			$data = json_decode( (string) ( $r['meta_value'] ?? '' ), true );
			if ( ! is_array( $data ) ) {
				continue;
			}
			$qty    = max( 1, (int) ( $r['qty'] ?? 1 ) );
			$items += $qty;
			$oid    = absint( $r['order_id'] ?? 0 );
			if ( $oid > 0 ) {
				$order_ids[ $oid ] = true;
			}
			$unit_fee = isset( $data['total_fee'] )
				? (float) $data['total_fee']
				: ( (float) ( $data['box_price'] ?? 0 ) + (float) ( $data['card_price'] ?? 0 ) );
			$revenue += $unit_fee * $qty;
			$bname    = trim( (string) ( $data['box_title'] ?? '' ) );
			if ( '' !== $bname ) {
				$box_freq[ $bname ] = ( $box_freq[ $bname ] ?? 0 ) + $qty;
			}
		}

		$top_box = '—';
		if ( ! empty( $box_freq ) ) {
			arsort( $box_freq );
			$top_box = (string) key( $box_freq );
		}

		return array(
			'orders'  => count( $order_ids ),
			'items'   => $items,
			'revenue' => round( $revenue, 2 ),
			'top_box' => $top_box,
		);
	}

	/**
	 * Render Gift Wrapping & Greeting Cards Admin Screen.
	 */
	public static function render_admin_page(): void {
		$cfg        = self::get_config();
		$categories = self::get_product_categories_tree();
		$boxes      = isset( $cfg['boxes'] ) && is_array( $cfg['boxes'] ) ? $cfg['boxes'] : array();
		$cards      = isset( $cfg['cards'] ) && is_array( $cfg['cards'] ) ? $cfg['cards'] : array();
		$ui_texts   = isset( $cfg['ui_texts'] ) && is_array( $cfg['ui_texts'] ) ? $cfg['ui_texts'] : array();
		$langs      = Polylang_Compat::get_active_languages();
		$text_rows  = self::get_editable_text_schema();
		$gw_stats   = self::get_gift_order_stats();
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Gift-Wrapped Orders', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( number_format_i18n( $gw_stats['orders'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php echo esc_html( sprintf( __( '%s wrapped line items', 'wsp-elementor-product' ), number_format_i18n( $gw_stats['items'] ) ) ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Gift Packaging Revenue', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo wp_kses_post( wc_price( $gw_stats['revenue'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Boxes & Greeting Cards total', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Most Popular Box', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:17px;"><?php echo esc_html( $gw_stats['top_box'] ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Top customer selection', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Active Boxes & Cards', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( count( $boxes ) . ' / ' . count( $cards ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Configured catalog options', 'wsp-elementor-product' ); ?></span>
				</div>
			</div>

			<?php if ( isset( $_GET['wsp_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php esc_html_e( 'Gift Wrapping boxes, greeting cards & category rules saved successfully.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-hub-form" id="wsp-gw-admin-form">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
				<?php wp_nonce_field( self::NONCE_SAVE ); ?>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Gift Wrapping Behavior & Display Controls', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Turn individual components on or off and control how category-matched gift boxes, greeting cards and messages work.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>

					<div class="wsp-hub-settings-grid">
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Enable Gift Wrapping System', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="enabled" value="1" <?php checked( 'yes' === ( $cfg['enabled'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gw_pos"><?php esc_html_e( 'Default Product Page Position', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_gw_pos" name="position">
								<option value="above_atc" <?php selected( $cfg['position'] ?? 'above_atc', 'above_atc' ); ?>><?php esc_html_e( 'Above Add to Cart Button', 'wsp-elementor-product' ); ?></option>
								<option value="below_atc" <?php selected( $cfg['position'] ?? 'above_atc', 'below_atc' ); ?>><?php esc_html_e( 'Below Add to Cart Button', 'wsp-elementor-product' ); ?></option>
								<option value="manual" <?php selected( $cfg['position'] ?? 'above_atc', 'manual' ); ?>><?php esc_html_e( 'Manual (Modular Gift Wrap Widget Only)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gw_catmode"><?php esc_html_e( 'Category Detection Rule', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_gw_catmode" name="category_mode">
								<option value="matched_then_universal" <?php selected( $cfg['category_mode'] ?? 'matched_then_universal', 'matched_then_universal' ); ?>><?php esc_html_e( 'Category-Matched First + Universal Boxes', 'wsp-elementor-product' ); ?></option>
								<option value="matched_only_if_found" <?php selected( $cfg['category_mode'] ?? 'matched_then_universal', 'matched_only_if_found' ); ?>><?php esc_html_e( 'Dedicated Category Boxes Only (Fallback to Universal)', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Enable Gift Boxes Selection', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="allow_boxes" value="1" <?php checked( 'yes' === ( $cfg['allow_boxes'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Allow Greeting Cards', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="allow_cards" value="1" <?php checked( 'yes' === ( $cfg['allow_cards'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Allow Custom Gift Message', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="allow_message" value="1" <?php checked( 'yes' === ( $cfg['allow_message'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Show Starting Price / Free Pill', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="show_price_badge" value="1" <?php checked( 'yes' === ( $cfg['show_price_badge'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Pre-Expand Gift Selector by Default', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="default_expanded" value="1" <?php checked( 'yes' === ( $cfg['default_expanded'] ?? 'no' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Show Box Thumbnails in Cart', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="show_cart_thumbs" value="1" <?php checked( 'yes' === ( $cfg['show_cart_thumbs'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Show Gift Showcase in Account Overview', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="show_account_showcase" value="1" <?php checked( 'yes' === ( $cfg['show_account_showcase'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label><?php esc_html_e( 'Show "Gifts & Wrapping" Tab in My Account', 'wsp-elementor-product' ); ?></label>
							<label class="wsp-toggle">
								<input type="checkbox" name="show_account_tab" value="1" <?php checked( 'yes' === ( $cfg['show_account_tab'] ?? 'yes' ) ); ?> />
								<span class="wsp-toggle-track"></span>
							</label>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_gw_maxlen"><?php esc_html_e( 'Max Message Length (Characters)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_gw_maxlen" type="number" min="40" max="1000" name="max_message_len" value="<?php echo absint( $cfg['max_message_len'] ?? 250 ); ?>" />
						</div>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Editable Frontend Texts & Polylang Languages', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Detected active languages automatically. Leave any box blank to use smart automatic Polylang / built-in translations, or write your own custom wording per language.', 'wsp-elementor-product' ); ?></p>
						</div>
						<span class="wsp-hub-status-pill is-ready">
							<?php echo Polylang_Compat::is_polylang_active() ? esc_html__( 'Polylang Active', 'wsp-elementor-product' ) : esc_html__( 'Multi-Language Ready', 'wsp-elementor-product' ); ?>
						</span>
					</div>
					<div class="wsp-i18n-matrix-scroll">
						<table class="widefat striped wsp-i18n-matrix-table">
							<thead>
								<tr>
									<th style="min-width:190px;"><?php esc_html_e( 'UI Label / Element', 'wsp-elementor-product' ); ?></th>
									<?php foreach ( $langs as $lc ) : ?>
										<th style="min-width:190px;"><?php echo esc_html( Polylang_Compat::get_language_display( $lc ) ); ?></th>
									<?php endforeach; ?>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $text_rows as $tkey => $tmeta ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $tmeta['label'] ); ?></strong>
											<div style="font-size:11px;color:#646970;"><?php echo esc_html( $tmeta['default'] ); ?></div>
										</td>
										<?php foreach ( $langs as $lc ) : ?>
											<?php $is_rtl_lang = in_array( $lc, array( 'fa', 'ar', 'he' ), true ); ?>
											<td>
												<input
													type="text"
													<?php echo $is_rtl_lang ? 'dir="rtl"' : ''; ?>
													name="ui_texts[<?php echo esc_attr( $tkey ); ?>][<?php echo esc_attr( $lc ); ?>]"
													value="<?php echo esc_attr( (string) ( $ui_texts[ $tkey ][ $lc ] ?? '' ) ); ?>"
													placeholder="<?php echo esc_attr__( 'Auto (Polylang)', 'wsp-elementor-product' ); ?>"
												/>
											</td>
										<?php endforeach; ?>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Gift Boxes (Category-Aware)', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Upload custom box photos from the Media Library, set prices, and map boxes to specific WooCommerce categories (e.g. Jewelry, Watches, Perfumes).', 'wsp-elementor-product' ); ?></p>
						</div>
						<button type="button" class="button button-primary" data-wsp-gw-add="boxes">
							+ <?php esc_html_e( 'Add New Gift Box', 'wsp-elementor-product' ); ?>
						</button>
					</div>

					<div class="wsp-gw-editor-list" data-wsp-gw-list="boxes" data-next-index="<?php echo absint( count( $boxes ) ); ?>">
						<?php
						foreach ( array_values( $boxes ) as $i => $box ) {
							self::render_item_editor_card( 'boxes', $i, $box, $categories );
						}
						?>
					</div>
					<template id="wsp-gw-tpl-boxes">
						<?php
						self::render_item_editor_card(
							'boxes',
							'__INDEX__',
							array(
								'id'           => '',
								'title'        => '',
								'desc'         => '',
								'price'        => 0,
								'image_id'     => 0,
								'category_ids' => array(),
								'active'       => true,
							),
							$categories,
							true
						);
						?>
					</template>
				</section>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Greeting Cards', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'Add, edit or delete greeting card designs. Cards can also be mapped to specific product categories or offered universally.', 'wsp-elementor-product' ); ?></p>
						</div>
						<button type="button" class="button button-primary" data-wsp-gw-add="cards">
							+ <?php esc_html_e( 'Add New Greeting Card', 'wsp-elementor-product' ); ?>
						</button>
					</div>

					<div class="wsp-gw-editor-list" data-wsp-gw-list="cards" data-next-index="<?php echo absint( count( $cards ) ); ?>">
						<?php
						foreach ( array_values( $cards ) as $i => $card ) {
							self::render_item_editor_card( 'cards', $i, $card, $categories );
						}
						?>
					</div>
					<template id="wsp-gw-tpl-cards">
						<?php
						self::render_item_editor_card(
							'cards',
							'__INDEX__',
							array(
								'id'           => '',
								'title'        => '',
								'desc'         => '',
								'price'        => 0,
								'image_id'     => 0,
								'category_ids' => array(),
								'active'       => true,
							),
							$categories,
							true
						);
						?>
					</template>
				</section>

				<div class="wsp-hub-save-bar">
					<button type="submit" class="button button-primary button-hero">
						<?php esc_html_e( 'Save Gift Boxes, Greeting Cards & Rules', 'wsp-elementor-product' ); ?>
					</button>
				</div>
			</form>
		</div>
		<?php
	}
}
