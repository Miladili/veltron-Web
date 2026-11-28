<?php
/**
 * Deep WoodMart Theme & WooCommerce Archive Compatibility Bridge.
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_WoodMart_Bridge {

	/**
	 * Singleton instance.
	 *
	 * @var AuraShop_WoodMart_Bridge|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return AuraShop_WoodMart_Bridge
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		// Filter WoodMart's Elementor Products / Archive widget query when AuraShop URL filters are active.
		add_filter( 'woodmart_shortcode_products_query', array( $this, 'filter_woodmart_products_query' ), 20, 3 );
		// Ensure WoodMart doesn't strip AuraShop query vars during its own shop tools links.
		add_filter( 'woodmart_Synchronize_shop_url', array( $this, 'preserve_query_args' ) );
	}

	/**
	 * Check whether WoodMart (or WoodMart Child) is the active theme.
	 *
	 * @return bool
	 */
	public function is_woodmart_active() {
		return defined( 'WOODMART_THEME_DIR' )
			|| function_exists( 'woodmart_get_opt' )
			|| 'woodmart' === strtolower( (string) get_template() );
	}

	/**
	 * Detect active brand taxonomy across WoodMart & WooCommerce brand plugins.
	 *
	 * @return string Taxonomy slug or empty string.
	 */
	public function get_brand_taxonomy() {
		// 1. WoodMart configured brand attribute (e.g. 'pa_brand')
		if ( function_exists( 'woodmart_get_opt' ) ) {
			$wm_brand = woodmart_get_opt( 'brands_attribute' );
			if ( ! empty( $wm_brand ) && taxonomy_exists( $wm_brand ) ) {
				return $wm_brand;
			}
		}

		// 2. WooCommerce Core Brands (WC 9.4+) / WooCommerce Brands / Perfect Brands / YITH
		$candidates = array( 'product_brand', 'pwb-brand', 'yith_product_brand', 'berocket_brand', 'pa_brand', 'pa_brands' );
		foreach ( $candidates as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				return $tax;
			}
		}

		return '';
	}

	/**
	 * Check if WoodMart's built-in Wishlist module is enabled.
	 *
	 * @return bool
	 */
	public function has_woodmart_wishlist() {
		return $this->is_woodmart_active()
			&& function_exists( 'woodmart_get_opt' )
			&& (bool) woodmart_get_opt( 'wishlist', true );
	}

	/**
	 * Check if WoodMart's built-in Compare module is enabled.
	 *
	 * @return bool
	 */
	public function has_woodmart_compare() {
		return $this->is_woodmart_active()
			&& function_exists( 'woodmart_get_opt' )
			&& (bool) woodmart_get_opt( 'compare', true );
	}

	/**
	 * Check if WoodMart's Quick View is enabled.
	 *
	 * @return bool
	 */
	public function has_woodmart_quick_view() {
		return $this->is_woodmart_active()
			&& function_exists( 'woodmart_get_opt' )
			&& (bool) woodmart_get_opt( 'quick_view', true );
	}

	/**
	 * Read WoodMart's configured action after Add-to-Cart ('widget', 'popup', 'nothing').
	 *
	 * @return string
	 */
	public function get_add_to_cart_action() {
		if ( $this->is_woodmart_active() && function_exists( 'woodmart_get_opt' ) ) {
			$action = (string) woodmart_get_opt( 'add_to_cart_action', 'widget' );
			if ( in_array( $action, array( 'widget', 'popup', 'nothing' ), true ) ) {
				return $action;
			}
		}
		return 'widget';
	}

	/**
	 * Ensure WoodMart's lightweight side mini-cart opener script is available on custom archive pages.
	 */
	public function ensure_mini_cart_scripts() {
		if ( ! $this->is_woodmart_active() ) {
			return;
		}
		$action = $this->get_add_to_cart_action();
		if ( 'widget' === $action && function_exists( 'woodmart_enqueue_js_script' ) ) {
			woodmart_enqueue_js_script( 'cart-widget' );
		}
	}

	/**
	 * Inject AuraShop active URL filter params into WoodMart's Elementor Products / Shop Loop query.
	 *
	 * @param array $query_args WP_Query arguments built by WoodMart.
	 * @param array $atts       Elementor/Shortcode attributes.
	 * @return array
	 */
	public function filter_woodmart_products_query( $query_args, $atts = array() ) {
		// Only apply to main archive product loops or when AuraShop filter params exist in URL
		$engine = AuraShop_Query_Engine::instance();
		if ( ! $engine->has_active_request_filters() ) {
			return $query_args;
		}

		// Avoid altering unrelated mini-carousels (e.g. upsells/header widgets) unless it's main archive element or PJAX
		$is_pjax = ! empty( $_SERVER['HTTP_X_AURASHOP_PJAX'] );
		$is_archive_el = ! empty( $atts['element_title'] ) ? false : true;
		if ( isset( $atts['post_type'] ) && ! in_array( $atts['post_type'], array( 'product', 'ids', '' ), true ) && ! $is_pjax ) {
			return $query_args;
		}

		$filters = $engine->parse_filters_from_request( $_GET );
		return $engine->apply_filters_to_query_args( $query_args, $filters );
	}

	/**
	 * Preserve query args helper.
	 *
	 * @param string $url URL.
	 * @return string
	 */
	public function preserve_query_args( $url ) {
		return $url;
	}

	/**
	 * Export WoodMart & WooCommerce DOM selectors for Frontend PJAX Synchronization.
	 *
	 * @return array<string, mixed>
	 */
	public function get_js_config() {
		return array(
			'active'            => $this->is_woodmart_active(),
			'hasWishlist'       => $this->has_woodmart_wishlist(),
			'hasCompare'        => $this->has_woodmart_compare(),
			'hasQuickView'      => $this->has_woodmart_quick_view(),
			'addToCartAction'   => $this->get_add_to_cart_action(),
			'selectors'         => array(
				// Priority-ordered selectors from WoodMart 7/8 Layout Builder down to standard WooCommerce, Elementor & Veltron Loop Grids
				'archiveContainers' => array(
					'.wd-products-element',
					'.elementor-widget-wc-archive-products .elementor-widget-container',
					'.elementor-widget-woocommerce-products .elementor-widget-container',
					'.elementor-widget-loop-grid .elementor-widget-container',
					'.wsp-loop-collection',
					'.elementor-loop-container',
					'.wc-block-product-template',
					'.wd-shop-product',
					'.site-content .products',
					'ul.products',
				),
				'productsGrid'      => '.products.wd-products, ul.products, .products',
				'pagination'        => '.wd-loop-footer, .woocommerce-pagination, nav.wd-pagination',
				'resultCount'       => '.woocommerce-result-count',
				'ordering'          => '.woocommerce-ordering',
				'perPageLinks'      => '.wd-products-per-page a',
				'shopViewLinks'     => '.wd-products-shop-view a',
				'activeFilters'     => '.wd-shop-active-filters',
			),
		);
	}
}
