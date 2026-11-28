<?php
/**
 * Independent WooCommerce product carousel and grid for any Elementor page.
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;

class AuraShop_Widget_Product_Showcase extends Widget_Base {

	public function get_name() {
		return 'aurashop_product_showcase';
	}

	public function get_title() {
		return __( 'Veltron Smart Product Carousel & Grid', 'wsp-elementor-product' );
	}

	public function get_icon() {
		return 'eicon-slider-album';
	}

	public function get_categories() {
		$cats = array( 'aurashop-suite', 'general' );
		return class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' )
			? \WSP_Elementor_Product\Suites\AuraShop_Module::filter_widget_categories( $cats )
			: $cats;
	}

	public function get_keywords() {
		return array( 'products', 'carousel', 'slider', 'grid', 'related', 'jewelry', 'woocommerce', 'aurashop', 'کاروسل', 'محصولات', 'گرید', 'جواهرات', 'مرتبط' );
	}

	public function get_style_depends() {
		return array( 'aurashop-showcase' );
	}

	public function get_script_depends() {
		return array( 'aurashop-showcase' );
	}

	protected function register_controls() {
		$this->register_presentation_controls();
		$this->register_query_controls();
		$this->register_category_controls();
		$this->register_card_controls();
		$this->register_carousel_controls();
		$this->register_style_controls();
	}

	private function register_presentation_controls() {
		$this->start_controls_section( 'sc_presentation', array( 'label' => __( 'Layout & Card Style', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_control( 'layout', array(
			'label' => __( 'Display Mode', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'carousel',
			'options' => array( 'carousel' => __( 'Carousel / Slider', 'wsp-elementor-product' ), 'grid' => __( 'Product Grid', 'wsp-elementor-product' ) ),
		) );
		$this->add_control( 'showcase_style', array(
			'label' => __( 'Showcase Card Style', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'inherit',
			'options' => array(
				'inherit'           => __( '— Follow Veltron Dashboard Style —', 'wsp-elementor-product' ),
				'aurum'             => __( 'Aurum — Atelier Ivory & Champagne Gold', 'wsp-elementor-product' ),
				'noir'              => __( 'Noir — Luxury Obsidian & Gold', 'wsp-elementor-product' ),
				'jewelry_crown'     => __( 'High-Luxury — Jewelry Crown (Fine Gold Hairline + Sheen)', 'wsp-elementor-product' ),
				'chic_boutique'     => __( 'Chic — Parisian Boutique (Floating Quick-Buy)', 'wsp-elementor-product' ),
				'obsidian_atelier'  => __( 'Vault Dark — Obsidian Diamond Atelier', 'wsp-elementor-product' ),
				'glass_modern'      => __( 'Modern — Frosted Glass Luxury', 'wsp-elementor-product' ),
				'pearl'             => __( 'Pearl — Minimal Silver & Silk', 'wsp-elementor-product' ),
				'editorial'         => __( 'Editorial — Magazine Split Frame', 'wsp-elementor-product' ),
				'prism'             => __( 'Prism 3D — Interactive Tilt & Gloss', 'wsp-elementor-product' ),
				'archive'           => __( 'Aura Archive — Full Archive Feature Card', 'wsp-elementor-product' ),
				'grocery_fresh'     => __( 'Fresh Market — Quick +/- Stepper & Dietary Pills', 'wsp-elementor-product' ),
				'restaurant_bistro' => __( 'Bistro & Cafe — Appetizing Menu Card', 'wsp-elementor-product' ),
				'perfume_atelier'   => __( 'Perfume Atelier — Luxury Bottle & Scent Accords', 'wsp-elementor-product' ),
			),
		) );
		$this->add_control( 'original_card_design', array(
			'label' => __( 'Smart Base Card Style', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'likadeo_minimal',
			'options' => array(
				'likadeo_minimal'   => __( 'Simple — Atelier Minimal', 'wsp-elementor-product' ),
				'chic_boutique'     => __( 'Chic — Parisian Boutique', 'wsp-elementor-product' ),
				'jewelry_crown'     => __( 'High-Luxury — Jewelry Crown', 'wsp-elementor-product' ),
				'obsidian_atelier'  => __( 'Vault Dark — Obsidian Atelier', 'wsp-elementor-product' ),
				'glass_modern'      => __( 'Modern — Frosted Glass', 'wsp-elementor-product' ),
				'modern_editorial'  => __( 'Modern Editorial', 'wsp-elementor-product' ),
				'grocery_fresh'     => __( 'Fresh Market', 'wsp-elementor-product' ),
				'restaurant_bistro' => __( 'Bistro & Cafe', 'wsp-elementor-product' ),
				'perfume_atelier'   => __( 'Perfume Atelier', 'wsp-elementor-product' ),
			),
			'condition' => array( 'showcase_style' => 'archive' ),
		) );
		$this->add_control( 'content_layout', array(
			'label' => __( 'Card Content Placement', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'auto',
			'options' => array(
				'auto' => __( 'Smart by Card Style', 'wsp-elementor-product' ), 'below' => __( 'Below Image', 'wsp-elementor-product' ), 'overlay' => __( 'Overlay on Image', 'wsp-elementor-product' ),
				'split' => __( 'Split Two-Column', 'wsp-elementor-product' ), 'minimal' => __( 'Minimal Image-First', 'wsp-elementor-product' ),
			),
		) );
		$this->add_control( 'content_align', array(
			'label' => __( 'Card Content Alignment', 'wsp-elementor-product' ), 'type' => Controls_Manager::CHOOSE, 'default' => 'start',
			'options' => array(
				'start' => array( 'title' => __( 'Start', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-left' ),
				'center' => array( 'title' => __( 'Center', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-center' ),
				'end' => array( 'title' => __( 'End', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-right' ),
			),
		) );
		$this->add_responsive_control( 'grid_gap', array(
			'label' => __( 'Card Gap', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ),
			'range' => array( 'px' => array( 'min' => 0, 'max' => 80 ) ), 'default' => array( 'size' => 22, 'unit' => 'px' ),
			'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-gap: {{SIZE}}{{UNIT}};' ),
		) );
		$this->add_control( 'columns_desktop', array( 'label' => __( 'Desktop Columns', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 1, 'max' => 12, 'condition' => array( 'layout' => 'grid' ) ) );
		$this->add_control( 'columns_tablet', array( 'label' => __( 'Tablet Columns', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 3, 'min' => 1, 'max' => 12, 'condition' => array( 'layout' => 'grid' ) ) );
		$this->add_control( 'columns_mobile', array( 'label' => __( 'Mobile Columns', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 2, 'min' => 1, 'max' => 6, 'condition' => array( 'layout' => 'grid' ) ) );
		$this->add_switch( 'grid_auto', __( 'Fluid Auto-Fit Grid (Based on Container Width)', 'wsp-elementor-product' ), '', array( 'layout' => 'grid' ) );
		$this->add_control( 'min_card_width', array(
			'label' => __( 'Min Fluid Card Width (px)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 240, 'min' => 120,
			'description' => __( 'Automatically adjusts column count to fit the available widget container.', 'wsp-elementor-product' ),
			'condition' => array( 'grid_auto' => 'yes' ),
		) );
		$this->add_control( 'show_header', array( 'label' => __( 'Show Section Header', 'wsp-elementor-product' ), 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => 'yes' ) );
		$this->add_control( 'heading_title', array( 'label' => __( 'Heading Title', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'condition' => array( 'show_header' => 'yes' ) ) );
		$this->add_control( 'heading_subtitle', array( 'label' => __( 'Heading Subtitle', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2, 'default' => '', 'condition' => array( 'show_header' => 'yes' ) ) );
		$this->add_control( 'heading_tag', array( 'label' => __( 'Title HTML Tag', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'h2', 'options' => array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'h5' => 'H5', 'div' => 'DIV', 'p' => 'P' ), 'condition' => array( 'show_header' => 'yes' ) ) );
		$this->add_control( 'heading_link_text', array( 'label' => __( 'Header Link Label', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '', 'condition' => array( 'show_header' => 'yes' ) ) );
		$this->add_control( 'heading_link', array( 'label' => __( 'Header Link URL', 'wsp-elementor-product' ), 'type' => Controls_Manager::URL, 'default' => array( 'url' => '' ), 'condition' => array( 'show_header' => 'yes' ) ) );
		$this->end_controls_section();
	}

	private function register_query_controls() {
		$this->start_controls_section( 'sc_query', array( 'label' => __( 'Product Source & Query', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_control( 'query_source', array(
			'label' => __( 'Product Source', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'custom',
			'options' => array(
				'custom' => __( 'Custom Query / All Categories', 'wsp-elementor-product' ), 'manual' => __( 'Handpicked Products Only', 'wsp-elementor-product' ),
				'smart_related' => __( 'Smart Related to Current Product', 'wsp-elementor-product' ), 'related' => __( 'Standard WooCommerce Related', 'wsp-elementor-product' ),
				'upsells' => __( 'Current Product Upsells', 'wsp-elementor-product' ), 'cross_sells' => __( 'Current Product Cross-Sells', 'wsp-elementor-product' ), 'current_product' => __( 'Current Product Only', 'wsp-elementor-product' ),
			),
			'description' => __( 'Independent of the main Shop query. Related modes activate on product pages and fall back gracefully elsewhere.', 'wsp-elementor-product' ),
		) );
		$this->add_control( 'selected_products', array(
			'label' => __( 'Search & Select Products', 'wsp-elementor-product' ), 'type' => 'aurashop_product_select', 'label_block' => true,
			'description' => __( 'Search by name, ID, or SKU.', 'wsp-elementor-product' ), 'condition' => array( 'query_source' => 'manual' ),
		) );
		$this->add_control( 'selected_product_refs', array(
			'label' => __( 'Add by ID / SKU / Slug', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 3,
			'description' => __( 'Optional; separate entries with commas or new lines.', 'wsp-elementor-product' ),
			'condition' => array( 'query_source' => 'manual' ),
		) );
		$this->add_control( 'include_categories', array(
			'label' => __( 'Included Categories', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT2, 'multiple' => true, 'label_block' => true,
			'options' => $this->get_term_options( 'product_cat', true ),
			'description' => __( 'Leave empty to include all categories.', 'wsp-elementor-product' ),
		) );
		$this->add_switch( 'include_children', __( 'Include Subcategory Products', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'category_operator', array( 'label' => __( 'Category Match Logic', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'IN', 'options' => array( 'IN' => __( 'Match Any Selected Category (OR)', 'wsp-elementor-product' ), 'AND' => __( 'Match All Selected Categories (AND)', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'exclude_categories', array( 'label' => __( 'Excluded Categories', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT2, 'multiple' => true, 'label_block' => true, 'options' => $this->get_term_options( 'product_cat', true ) ) );
		$this->add_control( 'include_tags', array( 'label' => __( 'Included Product Tags', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT2, 'multiple' => true, 'label_block' => true, 'options' => $this->get_term_options( 'product_tag', false ) ) );
		$this->add_control( 'exclude_tags', array( 'label' => __( 'Excluded Product Tags', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT2, 'multiple' => true, 'label_block' => true, 'options' => $this->get_term_options( 'product_tag', false ) ) );
		$this->add_control( 'product_types', array( 'label' => __( 'Product Types', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT2, 'multiple' => true, 'label_block' => true, 'options' => function_exists( 'wc_get_product_types' ) ? wc_get_product_types() : array(), 'description' => __( 'Leave empty for all product types.', 'wsp-elementor-product' ) ) );
		$this->add_switch( 'only_onsale', __( 'On-Sale Products Only', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'only_featured', __( 'Featured Products Only', 'wsp-elementor-product' ), '' );
		$this->add_control( 'stock_status', array(
			'label' => __( 'Stock Filter', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'woocommerce',
			'options' => array( 'woocommerce' => __( 'WooCommerce Default', 'wsp-elementor-product' ), 'all' => __( 'All (Including Out of Stock)', 'wsp-elementor-product' ), 'instock' => __( 'In Stock Only', 'wsp-elementor-product' ), 'outofstock' => __( 'Out of Stock Only', 'wsp-elementor-product' ), 'onbackorder' => __( 'On Backorder Only', 'wsp-elementor-product' ) ),
		) );
		$this->add_control( 'exclude_products', array( 'label' => __( 'Exclude Specific Products', 'wsp-elementor-product' ), 'type' => 'aurashop_product_select', 'label_block' => true ) );
		$this->add_control( 'exclude_product_refs', array( 'label' => __( 'Exclude by ID / SKU / Slug', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 2 ) );
		$this->add_switch( 'exclude_current', __( 'Exclude Current Product from Results', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'search', array( 'label' => __( 'Search Keyword Filter', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$this->add_control( 'orderby', array(
			'label' => __( 'Order By', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'date',
			'options' => array( 'date' => __( 'Date', 'wsp-elementor-product' ), 'menu_order' => __( 'Menu Order', 'wsp-elementor-product' ), 'popularity' => __( 'Popularity (Best Selling)', 'wsp-elementor-product' ), 'rating' => __( 'Customer Rating', 'wsp-elementor-product' ), 'price' => __( 'Price: Low to High', 'wsp-elementor-product' ), 'price-desc' => __( 'Price: High to Low', 'wsp-elementor-product' ), 'rand' => __( 'Random', 'wsp-elementor-product' ), 'title' => __( 'Title', 'wsp-elementor-product' ), 'id' => __( 'Product ID', 'wsp-elementor-product' ), 'post__in' => __( 'Manual Selection Order', 'wsp-elementor-product' ) ),
		) );
		$this->add_control( 'order', array( 'label' => __( 'Order Direction', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'DESC', 'options' => array( 'DESC' => __( 'Descending', 'wsp-elementor-product' ), 'ASC' => __( 'Ascending', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'posts_per_page', array( 'label' => __( 'Products Limit', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 12, 'min' => -1, 'description' => __( 'Use -1 to display all matching products.', 'wsp-elementor-product' ) ) );
		$this->add_control( 'offset', array( 'label' => __( 'Offset', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 0, 'min' => 0 ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sc_smart_related', array( 'label' => __( 'Smart Related Scoring', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT, 'condition' => array( 'query_source' => array( 'smart_related', 'related', 'upsells', 'cross_sells' ) ) ) );
		$this->add_control( 'smart_pool_size', array( 'label' => __( 'Candidate Pool Size', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 250, 'min' => -1, 'description' => __( '-1 = scan all candidates; 250 recommended.', 'wsp-elementor-product' ) ) );
		$this->add_control( 'smart_fallback', array( 'label' => __( 'Fallback When No Match Found', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'latest', 'options' => array( 'latest' => __( 'Latest Products', 'wsp-elementor-product' ), 'bestselling' => __( 'Best Selling', 'wsp-elementor-product' ), 'none' => __( 'Show Nothing', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'smart_weight_category', array( 'label' => __( 'Shared Category Weight', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 14, 'min' => 0, 'condition' => array( 'query_source' => 'smart_related' ) ) );
		$this->add_control( 'smart_weight_tag', array( 'label' => __( 'Shared Tag Weight', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 5, 'min' => 0, 'condition' => array( 'query_source' => 'smart_related' ) ) );
		$this->add_control( 'smart_weight_brand', array( 'label' => __( 'Shared Brand Weight', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 12, 'min' => 0, 'condition' => array( 'query_source' => 'smart_related' ) ) );
		$this->add_control( 'smart_weight_attribute', array( 'label' => __( 'Shared Attribute Weight', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 0, 'condition' => array( 'query_source' => 'smart_related' ) ) );
		$this->add_control( 'smart_weight_price', array( 'label' => __( 'Price Proximity Weight', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 5, 'min' => 0, 'condition' => array( 'query_source' => 'smart_related' ) ) );
		$this->add_switch( 'smart_in_stock_boost', __( 'Prioritize In-Stock Products', 'wsp-elementor-product' ), 'yes', array( 'query_source' => 'smart_related' ) );
		$this->end_controls_section();
	}

	private function register_category_controls() {
		$this->start_controls_section( 'sc_categories', array( 'label' => __( 'Category & Subcategory Bar', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_switch( 'show_category_nav', __( 'Show Category Filter Bar', 'wsp-elementor-product' ), '' );
		$this->add_control( 'category_nav_source', array(
			'label' => __( 'Category Source', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'auto',
			'options' => array( 'auto' => __( 'Auto: Selected Categories or Top Roots', 'wsp-elementor-product' ), 'selected' => __( 'Selected Query Categories Only', 'wsp-elementor-product' ), 'roots' => __( 'All Top-Level Categories', 'wsp-elementor-product' ), 'all' => __( 'Full Category Tree', 'wsp-elementor-product' ), 'current' => __( 'Current Category Children', 'wsp-elementor-product' ) ),
			'condition' => array( 'show_category_nav' => 'yes' ),
		) );
		$this->add_switch( 'category_nav_watches_first', __( 'Pin Watches Category First', 'wsp-elementor-product' ), 'yes', array( 'show_category_nav' => 'yes' ) );
		$this->add_switch( 'category_nav_show_all', __( 'Show "All Categories" Tab', 'wsp-elementor-product' ), '', array( 'show_category_nav' => 'yes' ) );
		$this->add_switch( 'category_nav_children', __( 'Include Subcategories', 'wsp-elementor-product' ), 'yes', array( 'show_category_nav' => 'yes' ) );
		$this->add_control( 'category_nav_depth', array( 'label' => __( 'Subcategory Depth', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 1, 'min' => 0, 'description' => __( '0 = unlimited depth.', 'wsp-elementor-product' ), 'condition' => array( 'show_category_nav' => 'yes', 'category_nav_children' => 'yes' ) ) );
		$this->add_control( 'category_nav_max', array( 'label' => __( 'Max Category Items', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 0, 'min' => 0, 'description' => __( '0 = unlimited.', 'wsp-elementor-product' ), 'condition' => array( 'show_category_nav' => 'yes' ) ) );
		$this->add_switch( 'category_nav_hide_empty', __( 'Hide Empty Categories', 'wsp-elementor-product' ), 'yes', array( 'show_category_nav' => 'yes' ) );
		$this->add_switch( 'category_nav_show_count', __( 'Show Product Counts', 'wsp-elementor-product' ), 'yes', array( 'show_category_nav' => 'yes' ) );
		$this->add_switch( 'category_nav_show_image', __( 'Show Category Thumbnails', 'wsp-elementor-product' ), '', array( 'show_category_nav' => 'yes' ) );
		$this->add_control( 'category_nav_style', array( 'label' => __( 'Category Bar Style', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'pills', 'options' => array( 'pills' => __( 'Pill Tabs', 'wsp-elementor-product' ), 'cards' => __( 'Image Cards', 'wsp-elementor-product' ), 'minimal' => __( 'Minimal Text', 'wsp-elementor-product' ) ), 'condition' => array( 'show_category_nav' => 'yes' ) ) );
		$this->add_control( 'category_nav_action', array( 'label' => __( 'Category Click Action', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'ajax', 'options' => array( 'ajax' => __( 'AJAX Filter In-Place', 'wsp-elementor-product' ), 'archive' => __( 'Open Category Archive Page', 'wsp-elementor-product' ) ), 'condition' => array( 'show_category_nav' => 'yes' ) ) );
		$this->end_controls_section();
	}

	private function register_card_controls() {
		$this->start_controls_section( 'sc_card_content', array( 'label' => __( 'Card Media & Copy', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_control( 'image_ratio', array( 'label' => __( 'Image Aspect Ratio', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => '1/1', 'options' => array( '1/1' => '1:1', '4/5' => '4:5', '3/4' => '3:4', '2/3' => '2:3', '4/3' => '4:3', '3/2' => '3:2', '16/9' => '16:9', 'custom' => __( 'Custom', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'image_ratio_custom', array( 'label' => __( 'Custom Ratio', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '5/6', 'description' => __( 'Example: 5/6 or 1.4/1', 'wsp-elementor-product' ), 'condition' => array( 'image_ratio' => 'custom' ) ) );
		$this->add_control( 'image_fit', array( 'label' => __( 'Image Fit', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'contain', 'options' => array( 'contain' => __( 'Contain (Full Product)', 'wsp-elementor-product' ), 'cover' => __( 'Cover (Fill Frame)', 'wsp-elementor-product' ) ) ) );
		$this->add_switch( 'white_bg_blend', __( 'Studio Blend White Photo Backdrops', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'stage_tone', array( 'label' => __( 'Image Stage Backdrop', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'pure_white', 'options' => array( 'pure_white' => __( 'Pure Studio White (#FFFFFF)', 'wsp-elementor-product' ), 'ivory' => __( 'Soft Ivory', 'wsp-elementor-product' ), 'alabaster' => __( 'Light Alabaster', 'wsp-elementor-product' ) ) ) );
		$this->add_switch( 'hover_second_image', __( 'Swap to 2nd Gallery Photo on Hover', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_category', __( 'Show Category Eyebrow', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_brand', __( 'Show Brand Name', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'show_rating', __( 'Show Star Rating', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_excerpt', __( 'Show Short Description', 'wsp-elementor-product' ), '' );
		$this->add_control( 'excerpt_length', array( 'label' => __( 'Excerpt Word Limit', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 12, 'min' => 1, 'condition' => array( 'show_excerpt' => 'yes' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sc_manual_content', array( 'label' => __( 'Per-Product Custom Content Overrides', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$content_repeater = new Repeater();
		$content_repeater->add_control( 'product_ref', array( 'label' => __( 'Target Product / Category', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '*', 'description' => __( '* = all; or comma-separated ID, SKU, Slug, or cat:slug.', 'wsp-elementor-product' ) ) );
		$content_repeater->add_control( 'language', array( 'label' => __( 'Language', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'all', 'options' => array( 'all' => __( 'All Languages', 'wsp-elementor-product' ), 'fa' => 'فارسی', 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'it' => 'Italiano', 'es' => 'Español', 'nl' => 'Nederlands', 'pl' => 'Polski', 'pt' => 'Português', 'ar' => 'العربية', 'tr' => 'Türkçe' ) ) );
		$content_repeater->add_control( 'eyebrow', array( 'label' => __( 'Custom Eyebrow Text', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$content_repeater->add_control( 'title', array( 'label' => __( 'Custom Product Title', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$content_repeater->add_control( 'excerpt', array( 'label' => __( 'Custom Excerpt', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXTAREA, 'rows' => 3, 'default' => '' ) );
		$this->add_control( 'manual_content', array(
			'label' => __( 'Custom Content Rules', 'wsp-elementor-product' ), 'type' => Controls_Manager::REPEATER, 'fields' => $content_repeater->get_controls(), 'default' => array(),
			'title_field' => '{{{ title || eyebrow || excerpt || "Custom Copy" }}} — {{{ product_ref }}}',
			'description' => __( 'Override eyebrow, title, or excerpt per product or category.', 'wsp-elementor-product' ),
		) );
		$this->end_controls_section();

		$this->start_controls_section( 'sc_swatches', array( 'label' => __( 'Swatches & Quick Purchase', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_switch( 'show_swatches', __( 'Show Variation Swatches', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'swatch_display_mode', array( 'label' => __( 'Swatch Display Mode', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'both', 'options' => array( 'both' => __( 'Images & Sizes', 'wsp-elementor-product' ), 'image_only' => __( 'Images (Fallback to Size)', 'wsp-elementor-product' ), 'size_only' => __( 'Sizes Only', 'wsp-elementor-product' ) ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'max_swatches', array( 'label' => __( 'Max Swatches per Row', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 0, 'description' => __( '0 = show all swatches without +N.', 'wsp-elementor-product' ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'max_swatches_image', array( 'label' => __( 'Max Image Swatches', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => '', 'min' => 0, 'description' => __( 'Empty = inherit general limit; 0 = unlimited.', 'wsp-elementor-product' ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'max_swatches_size', array( 'label' => __( 'Max Size Swatches', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => '', 'min' => 0, 'description' => __( 'Empty = inherit general limit; 0 = unlimited.', 'wsp-elementor-product' ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_switch( 'swatch_scroll', __( 'Single-Line Swipeable Swatch Row', 'wsp-elementor-product' ), 'yes', array( 'show_swatches' => 'yes' ) );
		$this->add_control( 'swatch_scroll_note', array( 'type' => Controls_Manager::RAW_HTML, 'raw' => __( 'Keeps all swatches on a single horizontally scrollable row with no wrapping or +N truncation.', 'wsp-elementor-product' ), 'content_classes' => 'elementor-descriptor', 'condition' => array( 'show_swatches' => 'yes', 'swatch_scroll' => 'yes' ) ) );
		$this->add_control( 'swatch_position', array( 'label' => __( 'Swatch Position', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'body', 'options' => array( 'body' => __( 'Inside Card Body', 'wsp-elementor-product' ), 'media' => __( 'Floating Over Image Bottom', 'wsp-elementor-product' ) ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'swatch_style', array( 'label' => __( 'Swatch Visual Style', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'classic', 'options' => array(
			'classic' => __( 'Classic (Default)', 'wsp-elementor-product' ),
			'dots'    => __( 'Simple Dots', 'wsp-elementor-product' ),
			'ring'    => __( 'Selection Ring', 'wsp-elementor-product' ),
			'tile'    => __( 'Rounded Square Tile', 'wsp-elementor-product' ),
			'pill'    => __( 'Labeled Pill', 'wsp-elementor-product' ),
			'glass'   => __( 'Liquid Glass', 'wsp-elementor-product' ),
			'thumb'   => __( 'Thumbnail with Label', 'wsp-elementor-product' ),
			'minimal' => __( 'Minimal Dot & Underline', 'wsp-elementor-product' ),
		), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_switch( 'swatch_bg', __( 'Floating Swatch Backdrop Panel', 'wsp-elementor-product' ), 'yes', array( 'show_swatches' => 'yes', 'swatch_position' => 'media' ) );
		$this->add_responsive_control( 'swatch_size', array( 'label' => __( 'Swatch Size', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 16, 'max' => 64 ) ), 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sw-user: {{SIZE}}{{UNIT}};' ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'swatch_align', array( 'label' => __( 'Swatch Alignment', 'wsp-elementor-product' ), 'type' => Controls_Manager::CHOOSE, 'default' => 'start', 'options' => array( 'start' => array( 'title' => __( 'Start', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-left' ), 'center' => array( 'title' => __( 'Center', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-center' ), 'end' => array( 'title' => __( 'End', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-right' ) ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_switch( 'variable_price_from', __( 'Show "From" Price on Variable Products', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_add_to_cart', __( 'AJAX Add to Cart & Card Variation Selection', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'qty_dock', __( 'Show Variable Quantity Stepper', 'wsp-elementor-product' ), 'yes', array( 'show_add_to_cart' => 'yes' ) );
		$this->add_control( 'qty_dock_mode', array( 'label' => __( 'Quantity Stepper Placement', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'glass', 'options' => array( 'glass' => __( 'Glass Capsule Over Image', 'wsp-elementor-product' ) ), 'condition' => array( 'show_add_to_cart' => 'yes', 'qty_dock' => 'yes' ) ) );
		$this->add_switch( 'card_shadow', __( 'Card Shadow', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'show_quick_view', __( 'Quick View Action', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_wishlist', __( 'Wishlist Action', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_compare', __( 'Compare Action', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'actions_position', array( 'label' => __( 'Action Buttons Position', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'side', 'options' => array( 'side' => __( 'Vertical Side Floating', 'wsp-elementor-product' ), 'bottom' => __( 'Bottom Row', 'wsp-elementor-product' ), 'top' => __( 'Top Row', 'wsp-elementor-product' ) ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sc_badges', array( 'label' => __( 'Auto & Custom Badges', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT ) );
		$this->add_switch( 'show_badges', __( 'Show Product Badges', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'badge_mode', array( 'label' => __( 'Badge Source', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'both', 'options' => array( 'auto' => __( 'Automatic Only', 'wsp-elementor-product' ), 'manual' => __( 'Manual Only', 'wsp-elementor-product' ), 'both' => __( 'Automatic + Manual', 'wsp-elementor-product' ) ), 'condition' => array( 'show_badges' => 'yes' ) ) );
		$this->add_control( 'new_days_threshold', array( 'label' => __( '"New" Badge Window (Days)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 30, 'min' => 0, 'condition' => array( 'show_badges' => 'yes', 'badge_mode' => array( 'auto', 'both' ) ) ) );
		$this->add_control( 'badge_limit', array( 'label' => __( 'Max Badges per Card', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 3, 'min' => 0, 'description' => __( '0 = unlimited.', 'wsp-elementor-product' ), 'condition' => array( 'show_badges' => 'yes' ) ) );
		$this->add_control( 'badge_position', array( 'label' => __( 'Badge Corner', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'top_start', 'options' => array( 'top_start' => __( 'Top Start', 'wsp-elementor-product' ), 'top_end' => __( 'Top End', 'wsp-elementor-product' ), 'bottom_start' => __( 'Bottom Start', 'wsp-elementor-product' ), 'bottom_end' => __( 'Bottom End', 'wsp-elementor-product' ) ), 'condition' => array( 'show_badges' => 'yes' ) ) );
		$repeater = new Repeater();
		$repeater->add_control( 'product_ref', array( 'label' => __( 'Target Product / Category', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '*', 'description' => __( '* = all; or comma-separated ID, SKU, Slug, or cat:slug.', 'wsp-elementor-product' ) ) );
		$repeater->add_control( 'text', array( 'label' => __( 'Badge Label', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Featured', 'wsp-elementor-product' ) ) );
		$repeater->add_control( 'language', array( 'label' => __( 'Language', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'all', 'options' => array( 'all' => __( 'All Languages', 'wsp-elementor-product' ), 'fa' => 'فارسی', 'en' => 'English', 'de' => 'Deutsch', 'fr' => 'Français', 'it' => 'Italiano', 'es' => 'Español', 'nl' => 'Nederlands', 'pl' => 'Polski', 'pt' => 'Português', 'ar' => 'العربية', 'tr' => 'Türkçe' ) ) );
		$repeater->add_control( 'bg', array( 'label' => __( 'Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#181715' ) );
		$repeater->add_control( 'color', array( 'label' => __( 'Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#ffffff' ) );
		$this->add_control( 'manual_badges', array(
			'label' => __( 'Custom Badges', 'wsp-elementor-product' ), 'type' => Controls_Manager::REPEATER, 'fields' => $repeater->get_controls(), 'default' => array(),
			'title_field' => '{{{ text }}} — {{{ product_ref }}}', 'condition' => array( 'show_badges' => 'yes', 'badge_mode' => array( 'manual', 'both' ) ),
		) );
		$this->end_controls_section();
	}

	private function register_carousel_controls() {
		$this->start_controls_section( 'sc_carousel', array( 'label' => __( 'Responsive Carousel Settings', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT, 'condition' => array( 'layout' => 'carousel' ) ) );
		$this->add_control( 'slides_desktop', array( 'label' => __( 'Desktop Slides', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 1, 'max' => 12, 'step' => 0.1 ) );
		$this->add_control( 'slides_tablet', array( 'label' => __( 'Tablet Slides', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 2.5, 'min' => 1, 'max' => 12, 'step' => 0.1 ) );
		$this->add_control( 'slides_mobile', array( 'label' => __( 'Mobile Slides', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 1.25, 'min' => 1, 'max' => 6, 'step' => 0.05, 'description' => __( 'Fractional values like 1.25 peek the next slide.', 'wsp-elementor-product' ) ) );
		$this->add_switch( 'carousel_auto', __( 'Auto Slides by Container Width', 'wsp-elementor-product' ), '' );
		$this->add_control( 'carousel_min_card_width', array( 'label' => __( 'Min Auto Slide Width (px)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 250, 'min' => 120, 'condition' => array( 'carousel_auto' => 'yes' ) ) );
		$this->add_switch( 'show_arrows', __( 'Show Navigation Arrows', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'arrows_position', array( 'label' => __( 'Arrows Position', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'inside', 'options' => array( 'inside' => __( 'Inside Edges', 'wsp-elementor-product' ), 'outside' => __( 'Outside Edges', 'wsp-elementor-product' ), 'bottom' => __( 'Bottom with Pagination', 'wsp-elementor-product' ), 'hover' => __( 'Reveal on Hover', 'wsp-elementor-product' ) ), 'condition' => array( 'show_arrows' => 'yes' ) ) );
		$this->add_control( 'pagination_type', array( 'label' => __( 'Pagination', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'dots', 'options' => array( 'none' => __( 'None', 'wsp-elementor-product' ), 'dots' => __( 'Dots', 'wsp-elementor-product' ), 'progress' => __( 'Progress Bar', 'wsp-elementor-product' ), 'fraction' => __( 'Counter Fraction', 'wsp-elementor-product' ) ) ) );
		$this->add_switch( 'autoplay', __( 'Autoplay', 'wsp-elementor-product' ), '' );
		$this->add_control( 'autoplay_delay', array( 'label' => __( 'Autoplay Delay (ms)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4500, 'min' => 1000, 'condition' => array( 'autoplay' => 'yes' ) ) );
		$this->add_switch( 'autoplay_pause', __( 'Pause on Hover & Focus', 'wsp-elementor-product' ), 'yes', array( 'autoplay' => 'yes' ) );
		$this->add_switch( 'carousel_loop', __( 'Infinite Loop', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'scroll_speed', array( 'label' => __( 'Transition Speed (ms)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 550, 'min' => 0 ) );
		$this->add_control( 'slide_step', array( 'label' => __( 'Arrow Step Distance', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'page', 'options' => array( 'page' => __( 'One Page', 'wsp-elementor-product' ), 'item' => __( 'One Product', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'snap_align', array( 'label' => __( 'Slide Snap Alignment', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'start', 'options' => array( 'start' => __( 'Start', 'wsp-elementor-product' ), 'center' => __( 'Center', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'scroll_snap', array( 'label' => __( 'Touch Scroll Snap', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'mandatory', 'options' => array( 'mandatory' => __( 'Strict Snap', 'wsp-elementor-product' ), 'proximity' => __( 'Soft Proximity', 'wsp-elementor-product' ), 'none' => __( 'Free Scroll', 'wsp-elementor-product' ) ) ) );
		$this->add_switch( 'mouse_drag', __( 'Mouse Drag', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'keyboard_nav', __( 'Keyboard Navigation', 'wsp-elementor-product' ), 'yes' );
		$this->end_controls_section();

		$this->start_controls_section( 'sc_prism_3d', array( 'label' => __( 'Prism 3D Effect', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_CONTENT, 'condition' => array( 'showcase_style' => 'prism' ) ) );
		$this->add_switch( 'tilt_3d', __( '3D Mouse Tilt Effect', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'tilt_strength', array( 'label' => __( 'Tilt Intensity', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 7, 'min' => 1, 'max' => 20, 'condition' => array( 'tilt_3d' => 'yes' ) ) );
		$this->end_controls_section();
	}

	private function register_style_controls() {
		$this->start_controls_section( 'sc_style_card', array( 'label' => __( 'Card & Content Style', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_control( 'accent_color', array( 'label' => __( 'Accent Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-accent: {{VALUE}}; --as-sc-accent: {{VALUE}};' ) ) );
		$this->add_control( 'btn_text_color', array( 'label' => __( 'CTA Button Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-btn-text: {{VALUE}};' ) ) );
		$this->add_control( 'gold_color', array( 'label' => __( 'Gold / Secondary Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-gold: {{VALUE}}; --as-sc-gold: {{VALUE}}; --as-sc-card-accent: {{VALUE}};' ) ) );
		$this->add_control( 'surface_color', array( 'label' => __( 'Card Surface Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-surface: {{VALUE}}; --as-card-bg: {{VALUE}}; --as-sc-card-bg: {{VALUE}};' ) ) );
		$this->add_control( 'border_color', array( 'label' => __( 'Card Border Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-border: {{VALUE}};' ) ) );
		$this->add_control( 'text_color', array( 'label' => __( 'Primary Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-text: {{VALUE}}; --as-sc-title-text: {{VALUE}}; --as-sc-overlay-text: {{VALUE}};' ) ) );
		$this->add_control( 'muted_color', array( 'label' => __( 'Muted Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-text-muted: {{VALUE}}; --as-sc-overlay-muted: {{VALUE}};' ) ) );
		$this->add_control( 'card_hover_effect', array(
			'label' => __( 'Card Hover Animation', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'auto',
			'options' => array(
				'auto' => __( 'Auto', 'wsp-elementor-product' ), 'glint_sweep' => __( 'Couture Gold Sheen Sweep', 'wsp-elementor-product' ),
				'lift_gold' => __( 'Lift + Gold Hairline', 'wsp-elementor-product' ), 'elevate_shadow' => __( 'Deep Floating Shadow', 'wsp-elementor-product' ),
				'subtle_border' => __( 'Border Highlight', 'wsp-elementor-product' ), 'none' => __( 'None', 'wsp-elementor-product' ),
			),
		) );
		$this->add_control( 'cta_style', array(
			'label' => __( 'CTA Button Style', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'auto',
			'options' => array(
				'auto' => __( 'Auto', 'wsp-elementor-product' ), 'solid_accent' => __( 'Solid Accent', 'wsp-elementor-product' ),
				'gold_foil' => __( 'Brushed Gold Foil', 'wsp-elementor-product' ), 'outline_hairline' => __( 'Hairline Outline', 'wsp-elementor-product' ),
				'pill_glass' => __( 'Frosted Pill Capsule', 'wsp-elementor-product' ), 'icon_circle' => __( 'Circle Icon', 'wsp-elementor-product' ),
			),
		) );
		$this->add_switch( 'show_sku', __( 'Show Reference / SKU', 'wsp-elementor-product' ), '' );
		$this->add_responsive_control( 'card_radius', array( 'label' => __( 'Card Corner Radius', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 50 ) ), 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-card-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'content_padding', array( 'label' => __( 'Content Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 60 ) ), 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-content-padding: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'image_padding', array( 'label' => __( 'Image Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 60 ) ), 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-image-padding: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'title_lines', array( 'label' => __( 'Max Title Lines', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 2, 'min' => 1, 'max' => 6, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-title-lines: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'product_title_typography', 'label' => __( 'Product Title Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-showcase-widget .as-card-title' ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'product_price_typography', 'label' => __( 'Product Price Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-showcase-widget .as-card-price' ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'heading_typography', 'label' => __( 'Section Heading Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-showcase-heading-title' ) );
		$this->add_control( 'heading_color', array( 'label' => __( 'Section Heading Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-heading-title' => 'color: {{VALUE}};' ) ) );
		$this->end_controls_section();

		$this->start_controls_section( 'sc_style_navigation', array( 'label' => __( 'Navigation & Categories Style', 'wsp-elementor-product' ), 'tab' => Controls_Manager::TAB_STYLE ) );
		$this->add_responsive_control( 'arrow_size', array( 'label' => __( 'Arrow Size', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 28, 'max' => 72 ) ), 'default' => array( 'size' => 44, 'unit' => 'px' ), 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-arrow-size: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'arrow_bg', array( 'label' => __( 'Arrow Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-arrow-bg: {{VALUE}};' ) ) );
		$this->add_control( 'arrow_color', array( 'label' => __( 'Arrow Icon Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-arrow-color: {{VALUE}};' ) ) );
		$this->add_control( 'category_active_bg', array( 'label' => __( 'Active Category Pill Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-category-active: {{VALUE}};' ) ) );
		$this->add_control( 'category_active_color', array( 'label' => __( 'Active Category Pill Text', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sc-category-active-text: {{VALUE}};' ) ) );
		$this->end_controls_section();
	}

	private function add_switch( $id, $label, $default = '', $condition = array() ) {
		$args = array( 'label' => $label, 'type' => Controls_Manager::SWITCHER, 'return_value' => 'yes', 'default' => $default );
		if ( ! empty( $condition ) ) {
			$args['condition'] = $condition;
		}
		$this->add_control( $id, $args );
	}

	private function get_term_options( $taxonomy, $hierarchical = false ) {
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'hide_empty' => false, 'number' => 0, 'orderby' => 'name', 'order' => 'ASC' ) );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}
		$options = array();
		if ( ! $hierarchical ) {
			foreach ( $terms as $term ) {
				$options[ $term->term_id ] = $term->name . ' (#' . $term->term_id . ')';
			}
			return $options;
		}
		$by_parent = array();
		$ids = array();
		foreach ( $terms as $term ) {
			$by_parent[ $term->parent ][] = $term;
			$ids[] = $term->term_id;
		}
		$walk = function( $parent, $depth ) use ( &$walk, &$options, $by_parent, $ids ) {
			if ( empty( $by_parent[ $parent ] ) ) {
				return;
			}
			foreach ( $by_parent[ $parent ] as $term ) {
				$options[ $term->term_id ] = str_repeat( '— ', $depth ) . $term->name . ' (#' . $term->term_id . ')';
				$walk( $term->term_id, $depth + 1 );
			}
		};
		$walk( 0, 0 );
		foreach ( $terms as $term ) {
			if ( ! isset( $options[ $term->term_id ] ) ) {
				$options[ $term->term_id ] = $term->name . ' (#' . $term->term_id . ')';
			}
		}
		return $options;
	}

	private static function is_yes( $settings, $key, $default = false ) {
		if ( ! array_key_exists( $key, $settings ) ) {
			return $default;
		}
		return 'yes' === $settings[ $key ] || '1' === (string) $settings[ $key ] || true === $settings[ $key ];
	}

	private static function label( $key ) {
		$lang = AuraShop_I18n::instance()->get_current_language();
		$map = array(
			'fa' => array( 'previous' => 'محصولات قبلی', 'next' => 'محصولات بعدی', 'products' => 'نمایشگاه محصولات', 'view_all' => 'مشاهده همه', 'loading' => 'در حال بارگذاری…' ),
			'ar' => array( 'previous' => 'المنتجات السابقة', 'next' => 'المنتجات التالية', 'products' => 'معرض المنتجات', 'view_all' => 'عرض الكل', 'loading' => 'جار التحميل…' ),
			'de' => array( 'previous' => 'Vorherige Produkte', 'next' => 'Nächste Produkte', 'products' => 'Produktauswahl', 'view_all' => 'Alle ansehen', 'loading' => 'Wird geladen…' ),
			'fr' => array( 'previous' => 'Produits précédents', 'next' => 'Produits suivants', 'products' => 'Sélection de produits', 'view_all' => 'Tout voir', 'loading' => 'Chargement…' ),
			'en' => array( 'previous' => 'Previous products', 'next' => 'Next products', 'products' => 'Product showcase', 'view_all' => 'View all', 'loading' => 'Loading…' ),
		);
		$use = isset( $map[ $lang ] ) ? $map[ $lang ] : $map['en'];
		return isset( $use[ $key ] ) ? $use[ $key ] : $key;
	}

	protected function render() {
		if ( class_exists( '\WSP_Elementor_Product\Admin_Hub' ) && ( ! \WSP_Elementor_Product\Admin_Hub::is_feature_enabled( 'aurashop_suite' ) || ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'aurashop_product_showcase' ) ) ) {
			return;
		}
		\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->enqueue_showcase_assets();
		$ob_level  = ob_get_level();
		$prev_post = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		ob_start();
		try {
			$s            = $this->get_settings_for_display();
			$raw_data     = method_exists( $this, 'get_raw_data' ) ? $this->get_raw_data() : array();
			$explicit_raw = is_array( $raw_data['settings'] ?? null ) ? $raw_data['settings'] : array();
			$s            = \WSP_Elementor_Product\Suites\AuraShop_Module::apply_dashboard_overrides( is_array( $s ) ? $s : array(), 'showcase', $explicit_raw );
			$current_product_id = AuraShop_Showcase_Query::instance()->detect_current_product_id();
			$s['context_product_id'] = $current_product_id;
			$query_settings = AuraShop_Showcase_Query::instance()->normalize_settings( $s );
			$card_settings = AuraShop_Showcase_Renderer::normalize_card_settings( $s );
			$ajax_settings = AuraShop_Showcase_Renderer::get_ajax_settings( $s );
			$ajax_json = wp_json_encode( $ajax_settings );
			$ajax_signature = hash_hmac( 'sha256', $ajax_json, wp_salt( 'nonce' ) );
			$initial_cat = AuraShop_Showcase_Renderer::instance()->resolve_initial_category_override( $s );
			$query = AuraShop_Showcase_Query::instance()->query( $query_settings, $initial_cat );

		$style = $card_settings['showcase_style'];
		$layout = isset( $s['layout'] ) && 'grid' === $s['layout'] ? 'grid' : 'carousel';
		$content_layout = AuraShop_Showcase_Renderer::resolve_content_layout( $style, isset( $s['content_layout'] ) ? $s['content_layout'] : 'auto' );
		$dir = AuraShop_I18n::instance()->is_rtl() ? 'rtl' : 'ltr';
		$uid = 'as-showcase-' . $this->get_id();
		$classes = array(
			'as-archive-widget', // Deliberately reuses every original card rule; JS archive hooks require a separate data attribute.
			'as-showcase-widget',
			'as-showcase-style-' . $style,
			'as-showcase-layout-' . $layout,
			'as-showcase-content-' . $content_layout,
			'as-showcase-align-' . sanitize_html_class( isset( $s['content_align'] ) ? $s['content_align'] : 'start' ),
			'as-showcase-badges-' . sanitize_html_class( isset( $s['badge_position'] ) ? $s['badge_position'] : 'top_start' ),
			'as-showcase-actions-' . sanitize_html_class( isset( $s['actions_position'] ) ? $s['actions_position'] : 'side' ),
			'as-showcase-swatches-' . ( ! empty( $card_settings['swatch_position'] ) && 'media' === $card_settings['swatch_position'] ? 'media' : 'body' ),
			'as-showcase-swsty-' . sanitize_html_class( isset( $s['swatch_style'] ) ? $s['swatch_style'] : 'classic' ),
			'as-showcase-qty-glass',
			self::is_yes( $s, 'swatch_bg', true ) ? 'as-showcase-swbg-on' : 'as-showcase-swbg-off',
			self::is_yes( $s, 'card_shadow', false ) ? 'as-showcase-shadow-on' : 'as-showcase-shadow-off',
			'as-showcase-swatch-align-' . sanitize_html_class( isset( $s['swatch_align'] ) ? $s['swatch_align'] : 'start' ),
			'as-showcase-arrows-' . sanitize_html_class( isset( $s['arrows_position'] ) ? $s['arrows_position'] : 'inside' ),
			'as-showcase-snap-' . sanitize_html_class( isset( $s['snap_align'] ) ? $s['snap_align'] : 'start' ),
			self::is_yes( $s, 'grid_auto', false ) ? 'as-showcase-grid-auto' : '',
			self::is_yes( $s, 'carousel_auto', false ) ? 'as-showcase-carousel-auto' : '',
		);

		$config = array(
			'layout' => $layout,
			'slides' => array(
				'desktop' => max( 1, (float) ( isset( $s['slides_desktop'] ) ? $s['slides_desktop'] : 4 ) ),
				'tablet' => max( 1, (float) ( isset( $s['slides_tablet'] ) ? $s['slides_tablet'] : 2.5 ) ),
				'mobile' => max( 1, (float) ( isset( $s['slides_mobile'] ) ? $s['slides_mobile'] : 1.25 ) ),
			),
			'autoSlides' => self::is_yes( $s, 'carousel_auto', false ),
			'minCardWidth' => max( 120, (int) ( isset( $s['carousel_min_card_width'] ) ? $s['carousel_min_card_width'] : 250 ) ),
			'autoplay' => self::is_yes( $s, 'autoplay', false ),
			'delay' => max( 1000, (int) ( isset( $s['autoplay_delay'] ) ? $s['autoplay_delay'] : 4500 ) ),
			'pauseOnHover' => self::is_yes( $s, 'autoplay_pause', true ),
			'loop' => self::is_yes( $s, 'carousel_loop', true ),
			'speed' => max( 0, (int) ( isset( $s['scroll_speed'] ) ? $s['scroll_speed'] : 550 ) ),
			'step' => isset( $s['slide_step'] ) && 'item' === $s['slide_step'] ? 'item' : 'page',
			'center' => isset( $s['snap_align'] ) && 'center' === $s['snap_align'],
			'freeScroll' => isset( $s['scroll_snap'] ) && 'none' === $s['scroll_snap'],
			'snap' => isset( $s['scroll_snap'] ) && in_array( $s['scroll_snap'], array( 'mandatory', 'proximity', 'none' ), true ) ? $s['scroll_snap'] : 'mandatory',
			'drag' => self::is_yes( $s, 'mouse_drag', true ),
			'keyboard' => self::is_yes( $s, 'keyboard_nav', true ),
			'pagination' => isset( $s['pagination_type'] ) ? $s['pagination_type'] : 'dots',
			'tilt' => self::is_yes( $s, 'tilt_3d', true ) && 'prism' === $style,
			'tiltStrength' => max( 1, min( 20, (float) ( isset( $s['tilt_strength'] ) ? $s['tilt_strength'] : 7 ) ) ),
			'lang' => AuraShop_I18n::instance()->get_current_language(),
		);
		$columns_desktop = max( 1, (int) ( isset( $s['columns_desktop'] ) ? $s['columns_desktop'] : 4 ) );
		$columns_tablet = max( 1, (int) ( isset( $s['columns_tablet'] ) ? $s['columns_tablet'] : 3 ) );
		$columns_mobile = max( 1, (int) ( isset( $s['columns_mobile'] ) ? $s['columns_mobile'] : 2 ) );
		$min_grid_width = max( 120, (int) ( isset( $s['min_card_width'] ) ? $s['min_card_width'] : 240 ) );
		$css_number = static function( $number ) {
			return rtrim( rtrim( number_format( (float) $number, 6, '.', '' ), '0' ), '.' );
		};
		$slide_formulas = array();
		foreach ( $config['slides'] as $device => $visible ) {
			// width / visible - gap + gap / visible == (width - gaps) / visible.
			// Keeping this in CSS means the very first Elementor DOM insertion already
			// has the right slide width; JavaScript only refines it to exact pixels.
			$slide_formulas[ $device ] = 'calc(' . $css_number( 100 / $visible ) . '% - var(--as-sc-gap) + (var(--as-sc-gap) / ' . $css_number( $visible ) . '))';
		}
		$layout_vars = array(
			'--as-sc-cols-desktop:' . $columns_desktop,
			'--as-sc-cols-tablet:' . $columns_tablet,
			'--as-sc-cols-mobile:' . $columns_mobile,
			'--as-sc-grid-min:' . $min_grid_width . 'px',
			'--as-sc-slide-desktop:' . $slide_formulas['desktop'],
			'--as-sc-slide-tablet:' . $slide_formulas['tablet'],
			'--as-sc-slide-mobile:' . $slide_formulas['mobile'],
			'--as-sc-auto-min:' . $config['minCardWidth'] . 'px',
		);
		$fallback_css = \WSP_Elementor_Product\Suites\AuraShop_Module::get_scoped_fallback_style_tag( '#' . $uid, $layout_vars );
		?>
		<?php echo $fallback_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div id="<?php echo esc_attr( $uid ); ?>" class="<?php echo esc_attr( implode( ' ', array_filter( $classes ) ) ); ?>" dir="<?php echo esc_attr( $dir ); ?>" data-as-showcase-widget data-as-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-as-showcase-settings="<?php echo esc_attr( $ajax_json ); ?>" data-as-showcase-signature="<?php echo esc_attr( $ajax_signature ); ?>" data-as-showcase-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
			<?php if ( self::is_yes( $s, 'show_header', true ) ) :
				$title = isset( $s['heading_title'] ) ? trim( $s['heading_title'] ) : '';
				$subtitle = isset( $s['heading_subtitle'] ) ? trim( $s['heading_subtitle'] ) : '';
				$link = isset( $s['heading_link'] ) && is_array( $s['heading_link'] ) ? $s['heading_link'] : array();
				$link_text = isset( $s['heading_link_text'] ) && $s['heading_link_text'] ? $s['heading_link_text'] : self::label( 'view_all' );
				if ( $title || $subtitle || ! empty( $link['url'] ) ) :
					$tag = isset( $s['heading_tag'] ) && in_array( $s['heading_tag'], array( 'h2', 'h3', 'h4', 'h5', 'div', 'p' ), true ) ? $s['heading_tag'] : 'h2';
					?>
					<header class="as-showcase-header">
						<div class="as-showcase-heading-copy">
							<?php if ( $title ) : ?><<?php echo esc_attr( $tag ); ?> class="as-showcase-heading-title"><?php echo esc_html( $title ); ?></<?php echo esc_attr( $tag ); ?>><?php endif; ?>
							<?php if ( $subtitle ) : ?><div class="as-showcase-heading-subtitle"><?php echo esc_html( $subtitle ); ?></div><?php endif; ?>
						</div>
						<?php if ( ! empty( $link['url'] ) ) : ?>
							<?php
							$link_rel = array();
							if ( ! empty( $link['is_external'] ) ) {
								$link_rel = array( 'noopener', 'noreferrer' );
							}
							if ( ! empty( $link['nofollow'] ) ) {
								$link_rel[] = 'nofollow';
							}
							?>
							<a class="as-showcase-heading-link" href="<?php echo esc_url( $link['url'] ); ?>"<?php echo ! empty( $link['is_external'] ) ? ' target="_blank"' : ''; ?><?php echo ! empty( $link_rel ) ? ' rel="' . esc_attr( implode( ' ', $link_rel ) ) . '"' : ''; ?>>
								<span><?php echo esc_html( $link_text ); ?></span><span aria-hidden="true">↗</span>
							</a>
						<?php endif; ?>
					</header>
				<?php endif; ?>
			<?php endif; ?>

			<?php echo AuraShop_Showcase_Renderer::instance()->render_category_nav( $s ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<div class="as-showcase-shell">
				<div class="as-showcase-viewport" data-as-showcase-viewport>
					<div class="as-showcase-track" data-as-showcase-track role="list" aria-label="<?php echo esc_attr( self::label( 'products' ) ); ?>" <?php echo self::is_yes( $s, 'keyboard_nav', true ) ? 'tabindex="0"' : ''; ?>>
						<?php if ( 'carousel' === $layout ) : ?>
						<script data-cfasync="false" data-no-optimize="1" data-no-defer="1">(function(s){try{var t=s.parentElement,r=t.closest('.as-showcase-widget'),c=JSON.parse(r.getAttribute('data-as-showcase-config')||'{}'),w=t.clientWidth;if(!w)return;var g=parseFloat(getComputedStyle(t).columnGap)||0,v=r.clientWidth||window.innerWidth,d=v<=480?'mobile':v<=900?'tablet':'desktop',n=c.autoSlides?Math.max(1,Math.floor((w+g)/(Math.max(120,Number(c.minCardWidth)||250)+g))):Number(c.slides&&c.slides[d])||1;n=Math.max(1,n);t.style.setProperty('--as-sc-slide-size',Math.max(80,(w-(n-1)*g)/n).toFixed(3)+'px');}catch(e){}})(document.currentScript);</script>
						<?php endif; ?>
						<?php echo AuraShop_Showcase_Renderer::instance()->render_cards( $query, $card_settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				</div>
				<div class="as-showcase-loading" aria-hidden="true"><span></span></div>

				<?php if ( 'carousel' === $layout && self::is_yes( $s, 'show_arrows', true ) ) : ?>
					<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-prev" data-as-showcase-prev aria-label="<?php echo esc_attr( self::label( 'previous' ) ); ?>"><svg viewBox="0 0 24 24" width="15" height="15" style="width:15px;height:15px;min-width:15px;min-height:15px;max-width:15px;max-height:15px;display:block;flex-shrink:0;" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg></button>
					<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-next" data-as-showcase-next aria-label="<?php echo esc_attr( self::label( 'next' ) ); ?>"><svg viewBox="0 0 24 24" width="15" height="15" style="width:15px;height:15px;min-width:15px;min-height:15px;max-width:15px;max-height:15px;display:block;flex-shrink:0;" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m9 18 6-6-6-6"/></svg></button>
				<?php endif; ?>

				<?php if ( 'carousel' === $layout && isset( $s['pagination_type'] ) && 'none' !== $s['pagination_type'] ) : ?>
					<div class="as-showcase-pagination as-showcase-pagination-<?php echo esc_attr( $s['pagination_type'] ); ?>" data-as-showcase-pagination<?php echo 'fraction' === $s['pagination_type'] ? ' dir="ltr"' : ''; ?>>
						<?php if ( 'progress' === $s['pagination_type'] ) : ?><span class="as-showcase-progress-track"><span data-as-showcase-progress></span></span><?php endif; ?>
						<?php if ( 'fraction' === $s['pagination_type'] ) : ?><span data-as-showcase-fraction></span><?php endif; ?>
					</div>
				<?php endif; ?>
				<div class="as-showcase-sr-status" data-as-showcase-status aria-live="polite"></div>
			</div>
		</div>
		<?php
			echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			if ( class_exists( '\WSP_Elementor_Product\Plugin' ) ) {
				\WSP_Elementor_Product\Plugin::record_diagnostic_error( $e, 'aurashop_product_showcase::render' );
				if ( \WSP_Elementor_Product\Plugin::can_show_admin_diagnostic() ) {
					echo \WSP_Elementor_Product\Plugin::render_admin_diagnostic_box( $e, 'Product Showcase' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		} finally {
			wp_reset_postdata();
			if ( $prev_post instanceof WP_Post ) {
				$GLOBALS['post'] = $prev_post;
				setup_postdata( $prev_post );
			}
		}
	}
}
