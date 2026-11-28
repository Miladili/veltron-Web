<?php
/**
 * Elementor Widget: Veltron Home Merchandising Sections (Collections · Bestsellers · New Arrivals).
 *
 * Designed specifically for multilingual luxury homepages:
 *  - Ships ready out-of-the-box with 3 customizable sections (Featured Collections, Bestsellers, New Arrivals)
 *  - Auto-translates section headings, eyebrows, subtitles & links for every active site language (DE, EN, FR, FA, AR, IT, ES, NL, TR, PT, PL) + supports per-language custom overrides
 *  - Language-aware WooCommerce category detection (Polylang & WPML term translation, auto exclusion of Uncategorized, smart product-count ordering & product-image fallback)
 *  - Applies the refined LIKADEO homepage palette (#171717, #8A9298, #F5F0E8, #FFFFFF, #252525, #D5D0C7) strictly to section wrappers, headers, category tabs & slider controls while preserving existing AuraShop product card styling untouched
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Widget_Base;

class AuraShop_Widget_Home_Collections extends Widget_Base {

	public function get_name() {
		return 'aurashop_home_collections';
	}

	public function get_title() {
		return __( 'Veltron Home Sections (Collections · Bestsellers · New Arrivals)', 'wsp-elementor-product' );
	}

	public function get_icon() {
		return 'eicon-gallery-grid';
	}

	public function get_categories() {
		$cats = array( 'aurashop-suite', 'general' );
		return class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' )
			? \WSP_Elementor_Product\Suites\AuraShop_Module::filter_widget_categories( $cats )
			: $cats;
	}

	public function get_keywords() {
		return array(
			'home', 'homepage', 'bestseller', 'unsere bestseller', 'neu eingetroffen', 'new arrivals',
			'collections', 'categories', 'jewelry', 'likadeo', 'carousel', 'grid', 'aurashop', 'veltron',
			'صفحه اصلی', 'پرفروش', 'جدیدترین', 'دسته بندی',
		);
	}

	public function get_style_depends() {
		return array( 'aurashop-showcase' );
	}

	public function get_script_depends() {
		return array( 'aurashop-showcase' );
	}

	/**
	 * Detect active site languages from Polylang / WPML (fallback to core multilingual set).
	 *
	 * @return array<string, string> Map of 2-letter slug => Display label.
	 */
	private function get_site_active_languages() {
		$langs = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$pll_objs = pll_languages_list( array( 'fields' => '' ) );
			if ( is_array( $pll_objs ) ) {
				foreach ( $pll_objs as $lang_obj ) {
					if ( is_object( $lang_obj ) && ! empty( $lang_obj->slug ) ) {
						$slug           = strtolower( substr( (string) $lang_obj->slug, 0, 2 ) );
						$langs[ $slug ] = ! empty( $lang_obj->name ) ? (string) $lang_obj->name : strtoupper( $slug );
					}
				}
			}
		}
		if ( empty( $langs ) && defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$wpml_langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
			if ( is_array( $wpml_langs ) ) {
				foreach ( $wpml_langs as $code => $info ) {
					$slug           = strtolower( substr( (string) $code, 0, 2 ) );
					$langs[ $slug ] = ! empty( $info['native_name'] ) ? (string) $info['native_name'] : strtoupper( $slug );
				}
			}
		}
		if ( empty( $langs ) ) {
			$site_lang = substr( strtolower( (string) get_locale() ), 0, 2 );
			$defaults  = array(
				'de' => 'Deutsch',
				'en' => 'English',
				'fr' => 'Français',
				'fa' => 'فارسی',
			);
			if ( $site_lang && ! isset( $defaults[ $site_lang ] ) ) {
				$defaults[ $site_lang ] = strtoupper( $site_lang );
			}
			return $defaults;
		}
		return $langs;
	}

	protected function register_controls() {
		$this->register_sections_repeater_controls();
		$this->register_multilingual_category_controls();
		$this->register_layout_carousel_controls();
		$this->register_card_presentation_controls();
		$this->register_swatches_atc_controls();
		$this->register_badge_controls();
		$this->register_style_controls();
	}

	private function register_sections_repeater_controls() {
		$this->start_controls_section(
			'hc_sections',
			array(
				'label' => __( 'Homepage Sections (Collections · Bestsellers · New)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'hc_intro_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<div style="padding:10px 12px;border-radius:8px;background:#F5F0E8;border:1px solid #D5D0C7;font-size:12px;line-height:1.55;color:#252525;">' . esc_html__( 'Includes 3 ready-to-use homepage sections (Featured Collections, Bestsellers & New Arrivals). Titles, categories & links adapt automatically to each active site language while keeping your AuraShop product cards untouched.', 'wsp-elementor-product' ) . '</div>',
				'content_classes' => 'elementor-descriptor',
			)
		);

		$repeater = new Repeater();

		$repeater->add_control(
			'enabled',
			array(
				'label'        => __( 'Enable Section', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$repeater->add_control(
			'section_preset',
			array(
				'label'   => __( 'Section Purpose & Smart Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'curated_categories',
				'options' => array(
					'curated_categories' => __( '1. Featured Collections & Categories', 'wsp-elementor-product' ),
					'bestsellers'        => __( '2. Bestsellers (UNSERE BESTSELLER)', 'wsp-elementor-product' ),
					'new_arrivals'       => __( '3. New Arrivals (NEU EINGETROFFEN)', 'wsp-elementor-product' ),
					'featured'           => __( 'Featured Highlights', 'wsp-elementor-product' ),
					'on_sale'            => __( 'On-Sale Offers', 'wsp-elementor-product' ),
					'top_rated'          => __( 'Top Rated Pieces', 'wsp-elementor-product' ),
					'manual'             => __( 'Handpicked Products', 'wsp-elementor-product' ),
					'custom'             => __( 'Custom Query', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'layout',
			array(
				'label'   => __( 'Section Display Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'carousel',
				'options' => array(
					'carousel' => __( 'Carousel / Slider', 'wsp-elementor-product' ),
					'grid'     => __( 'Product Grid', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'surface_tone',
			array(
				'label'   => __( 'Section Backdrop Surface', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'        => __( 'Auto Alternating (White / Ivory #F5F0E8)', 'wsp-elementor-product' ),
					'white'       => __( 'Pure White (#FFFFFF)', 'wsp-elementor-product' ),
					'ivory'       => __( 'Warm Ivory Card (#F5F0E8)', 'wsp-elementor-product' ),
					'transparent' => __( 'Transparent', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'title_mode',
			array(
				'label'   => __( 'Heading & Copy Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => __( 'Smart Auto by Active Language (Recommended)', 'wsp-elementor-product' ),
					'custom' => __( 'Custom / Per-Language Titles', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'custom_eyebrow',
			array(
				'label'     => __( 'Eyebrow Label (Fallback / All Languages)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'title_mode' => 'custom' ),
			)
		);

		$repeater->add_control(
			'custom_title',
			array(
				'label'     => __( 'Section Heading (Fallback / All Languages)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'title_mode' => 'custom' ),
			)
		);

		$repeater->add_control(
			'custom_subtitle',
			array(
				'label'     => __( 'Section Subtitle (Fallback / All Languages)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXTAREA,
				'rows'      => 2,
				'default'   => '',
				'condition' => array( 'title_mode' => 'custom' ),
			)
		);

		$repeater->add_control(
			'custom_link_text',
			array(
				'label'     => __( 'View-All Button Text', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'title_mode' => 'custom' ),
			)
		);

		foreach ( $this->get_site_active_languages() as $lang_code => $lang_name ) {
			$repeater->add_control(
				'title_' . $lang_code,
				array(
					/* translators: 1: language name, 2: language code */
					'label'       => sprintf( __( 'Title (%1$s · %2$s)', 'wsp-elementor-product' ), $lang_name, strtoupper( $lang_code ) ),
					'type'        => Controls_Manager::TEXT,
					'default'     => '',
					'placeholder' => __( 'Leave blank for smart default', 'wsp-elementor-product' ),
					'condition'   => array( 'title_mode' => 'custom' ),
				)
			);
			$repeater->add_control(
				'subtitle_' . $lang_code,
				array(
					/* translators: 1: language name, 2: language code */
					'label'       => sprintf( __( 'Subtitle (%1$s · %2$s)', 'wsp-elementor-product' ), $lang_name, strtoupper( $lang_code ) ),
					'type'        => Controls_Manager::TEXT,
					'default'     => '',
					'placeholder' => __( 'Leave blank for smart default', 'wsp-elementor-product' ),
					'condition'   => array( 'title_mode' => 'custom' ),
				)
			);
		}

		$repeater->add_control(
			'heading_tag',
			array(
				'label'   => __( 'Title HTML Tag', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'h2',
				'options' => array( 'h2' => 'H2', 'h3' => 'H3', 'h4' => 'H4', 'div' => 'DIV' ),
			)
		);

		$repeater->add_control(
			'show_category_nav',
			array(
				'label'   => __( 'Smart Language Category Bar', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto' => __( 'Auto (Enabled on Collections Section)', 'wsp-elementor-product' ),
					'yes'  => __( 'Show Category Filter Bar', 'wsp-elementor-product' ),
					'no'   => __( 'Hide Category Bar', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'category_nav_style',
			array(
				'label'     => __( 'Category Bar Style', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cards',
				'options'   => array(
					'cards'   => __( 'Luxury Photo Cards + Counts', 'wsp-elementor-product' ),
					'pills'   => __( 'Clean Pill Tabs', 'wsp-elementor-product' ),
					'minimal' => __( 'Minimal Editorial Tabs', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_category_nav!' => 'no' ),
			)
		);

		$repeater->add_control(
			'include_categories',
			array(
				'label'       => __( 'Categories (Auto-Translated per Active Language)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => $this->get_term_options( 'product_cat', true ),
				'description' => __( 'Leave empty to automatically detect active categories for the visitor language.', 'wsp-elementor-product' ),
			)
		);

		$repeater->add_control(
			'exclude_categories',
			array(
				'label'       => __( 'Excluded Categories', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => $this->get_term_options( 'product_cat', true ),
			)
		);

		$repeater->add_control(
			'include_tags',
			array(
				'label'       => __( 'Included Tags', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'multiple'    => true,
				'label_block' => true,
				'options'     => $this->get_term_options( 'product_tag', false ),
			)
		);

		$repeater->add_control(
			'selected_products',
			array(
				'label'       => __( 'Handpicked Products', 'wsp-elementor-product' ),
				'type'        => 'aurashop_product_select',
				'label_block' => true,
				'condition'   => array( 'section_preset' => 'manual' ),
			)
		);

		$repeater->add_control(
			'selected_product_refs',
			array(
				'label'     => __( 'Add by ID / SKU / Slug', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXTAREA,
				'rows'      => 2,
				'condition' => array( 'section_preset' => 'manual' ),
			)
		);

		$repeater->add_control(
			'orderby',
			array(
				'label'   => __( 'Order By', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'       => __( 'Auto by Section Preset', 'wsp-elementor-product' ),
					'popularity' => __( 'Popularity (Best Selling)', 'wsp-elementor-product' ),
					'date'       => __( 'Newest First (Date)', 'wsp-elementor-product' ),
					'rating'     => __( 'Highest Rated', 'wsp-elementor-product' ),
					'menu_order' => __( 'Menu Order', 'wsp-elementor-product' ),
					'price'      => __( 'Price: Low to High', 'wsp-elementor-product' ),
					'price-desc' => __( 'Price: High to Low', 'wsp-elementor-product' ),
					'rand'       => __( 'Random', 'wsp-elementor-product' ),
					'title'      => __( 'Title', 'wsp-elementor-product' ),
					'post__in'   => __( 'Manual Selection Order', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'order',
			array(
				'label'   => __( 'Sort Direction', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => array( 'DESC' => __( 'Descending', 'wsp-elementor-product' ), 'ASC' => __( 'Ascending', 'wsp-elementor-product' ) ),
			)
		);

		$repeater->add_control(
			'posts_per_page',
			array(
				'label'   => __( 'Products Count', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 8,
				'min'     => 1,
				'max'     => 48,
			)
		);

		$repeater->add_control(
			'columns_desktop',
			array(
				'label'       => __( 'Grid Columns Override (0 = Inherit)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'max'         => 8,
				'condition'   => array( 'layout' => 'grid' ),
			)
		);

		$repeater->add_control(
			'slides_desktop',
			array(
				'label'       => __( 'Carousel Slides Override (0 = Inherit)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'max'         => 8,
				'step'        => 0.5,
				'condition'   => array( 'layout' => 'carousel' ),
			)
		);

		$repeater->add_control(
			'slides_tablet',
			array(
				'label'       => __( 'Carousel Tablet Slides Override (0 = Inherit)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'max'         => 6,
				'step'        => 0.5,
				'condition'   => array( 'layout' => 'carousel' ),
			)
		);

		$repeater->add_control(
			'slides_mobile',
			array(
				'label'       => __( 'Carousel Mobile Slides Override (0 = Inherit)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 0,
				'min'         => 0,
				'max'         => 4,
				'step'        => 0.1,
				'condition'   => array( 'layout' => 'carousel' ),
			)
		);

		$repeater->add_control(
			'only_onsale',
			array(
				'label'        => __( 'On-Sale Products Only', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$repeater->add_control(
			'only_featured',
			array(
				'label'        => __( 'Featured Products Only', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$repeater->add_control(
			'stock_status',
			array(
				'label'   => __( 'Stock Filter', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'woocommerce',
				'options' => array(
					'woocommerce' => __( 'WooCommerce Default', 'wsp-elementor-product' ),
					'instock'     => __( 'In Stock Only', 'wsp-elementor-product' ),
					'all'         => __( 'All Products', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'link_mode',
			array(
				'label'   => __( 'Header View-All Link', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => __( 'Smart Auto (Active Language Shop / Category)', 'wsp-elementor-product' ),
					'custom' => __( 'Custom URL', 'wsp-elementor-product' ),
					'none'   => __( 'Hide Link', 'wsp-elementor-product' ),
				),
			)
		);

		$repeater->add_control(
			'custom_link',
			array(
				'label'     => __( 'Custom Link URL', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::URL,
				'default'   => array( 'url' => '' ),
				'condition' => array( 'link_mode' => 'custom' ),
			)
		);

		$this->add_control(
			'sections',
			array(
				'label'       => __( 'Homepage Product Sections', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '<# var labels = {curated_categories:"Collections & Categories",bestsellers:"UNSERE BESTSELLER",new_arrivals:"NEU EINGETROFFEN",featured:"Featured Highlights",on_sale:"On-Sale",top_rated:"Top Rated",manual:"Handpicked",custom:"Custom"}; #>{{{ custom_title || labels[section_preset] || section_preset }}} ({{{ layout }}})',
				'default'     => array(
					array(
						'enabled'            => 'yes',
						'section_preset'     => 'curated_categories',
						'layout'             => 'carousel',
						'surface_tone'       => 'white',
						'title_mode'         => 'auto',
						'heading_tag'        => 'h2',
						'show_category_nav'  => 'yes',
						'category_nav_style' => 'cards',
						'orderby'            => 'auto',
						'order'              => 'DESC',
						'posts_per_page'     => 10,
						'link_mode'          => 'auto',
					),
					array(
						'enabled'            => 'yes',
						'section_preset'     => 'bestsellers',
						'layout'             => 'carousel',
						'surface_tone'       => 'ivory',
						'title_mode'         => 'auto',
						'heading_tag'        => 'h2',
						'show_category_nav'  => 'no',
						'category_nav_style' => 'pills',
						'orderby'            => 'auto',
						'order'              => 'DESC',
						'posts_per_page'     => 10,
						'slides_tablet'      => 2.5,
						'slides_mobile'      => 1.5,
						'link_mode'          => 'auto',
					),
					array(
						'enabled'            => 'yes',
						'section_preset'     => 'new_arrivals',
						'layout'             => 'grid',
						'surface_tone'       => 'white',
						'title_mode'         => 'auto',
						'heading_tag'        => 'h2',
						'show_category_nav'  => 'no',
						'category_nav_style' => 'pills',
						'orderby'            => 'auto',
						'order'              => 'DESC',
						'posts_per_page'     => 8,
						'link_mode'          => 'auto',
					),
				),
			)
		);

		$this->end_controls_section();
	}

	private function register_multilingual_category_controls() {
		$this->start_controls_section(
			'hc_multilingual_cats',
			array(
				'label' => __( 'Smart Language & Category Detection', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_switch( 'enforce_active_lang', __( 'Strict Active Language Filtering (Polylang / WPML)', 'wsp-elementor-product' ), 'yes' );
		$this->add_control(
			'category_nav_orderby',
			array(
				'label'   => __( 'Smart Category Ordering', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'smart_user_pick',
				'options' => array(
					'smart_user_pick' => __( 'Watches First + Sale + Most Popular by User Demand (Recommended)', 'wsp-elementor-product' ),
					'popular_first'   => __( 'Most Products First', 'wsp-elementor-product' ),
					'menu_order'      => __( 'WooCommerce Manual Order', 'wsp-elementor-product' ),
					'name'            => __( 'Alphabetical (A–Z)', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'category_nav_source',
			array(
				'label'   => __( 'Category Detection Scope', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'best_subcategories',
				'options' => array(
					'best_subcategories' => __( 'Smart: Watches First + Sale + Best Subcategories (Recommended)', 'wsp-elementor-product' ),
					'auto'               => __( 'Selected Categories or Top Roots in Active Language', 'wsp-elementor-product' ),
					'selected'           => __( 'Only Section Selected Categories', 'wsp-elementor-product' ),
					'roots'              => __( 'All Top-Level Categories in Active Language', 'wsp-elementor-product' ),
					'all'                => __( 'Full Category Tree in Active Language', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_switch( 'category_nav_watches_first', __( 'Pin Watches Category First', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'category_nav_inject_sale', __( 'Include Automatic "Sale" Discount Tab', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'category_nav_include_all', __( 'Show Optional "All Categories" Reset Tab', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'category_nav_children', __( 'Include Subcategories', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'category_nav_depth', array( 'label' => __( 'Subcategory Depth', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 1, 'min' => 0, 'condition' => array( 'category_nav_children' => 'yes' ) ) );
		$this->add_control( 'category_nav_max', array( 'label' => __( 'Max Category Tabs', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 10, 'min' => 0, 'description' => __( '0 = unlimited.', 'wsp-elementor-product' ) ) );
		$this->add_switch( 'category_nav_hide_empty', __( 'Hide Empty Categories', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'category_nav_show_count', __( 'Show Product Counts', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'category_nav_show_image', __( 'Show Category Thumbnails', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'category_fallback_product_img', __( 'Auto-Use First Product Image if Category Thumbnail Missing', 'wsp-elementor-product' ), 'yes', array( 'category_nav_show_image' => 'yes' ) );
		$this->add_control(
			'category_nav_action',
			array(
				'label'   => __( 'Category Click Action', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'ajax',
				'options' => array(
					'ajax'    => __( 'Instant AJAX Filter Inside Section', 'wsp-elementor-product' ),
					'archive' => __( 'Open Translated Category Page', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'bestseller_fallback',
			array(
				'label'       => __( 'Bestseller Empty-Sales Smart Fallback', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'featured_then_latest',
				'options'     => array(
					'featured_then_latest' => __( 'Featured Pieces -> Latest (Recommended)', 'wsp-elementor-product' ),
					'rating_then_latest'   => __( 'Highest Rated -> Latest', 'wsp-elementor-product' ),
					'none'                 => __( 'Strict Total Sales Only', 'wsp-elementor-product' ),
				),
				'description' => __( 'Ensures Bestseller sections stay richly populated in newly added languages before orders accrue.', 'wsp-elementor-product' ),
			)
		);
		$this->end_controls_section();
	}

	private function register_layout_carousel_controls() {
		$this->start_controls_section(
			'hc_layout_carousel',
			array(
				'label' => __( 'Default Grid & Carousel Behavior', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_responsive_control(
			'grid_gap',
			array(
				'label'      => __( 'Card Gap', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 64 ) ),
				'default'    => array( 'size' => 18, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .as-home-sections-widget .as-showcase-widget' => '--as-sc-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control( 'columns_desktop', array( 'label' => __( 'Default Grid Desktop Columns', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 1, 'max' => 8 ) );
		$this->add_control( 'columns_tablet', array( 'label' => __( 'Default Grid Tablet Columns', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 2, 'min' => 1, 'max' => 6 ) );
		$this->add_control( 'columns_mobile', array( 'label' => __( 'Default Grid Mobile Columns', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 2, 'min' => 1, 'max' => 4 ) );
		$this->add_switch( 'grid_auto', __( 'Fluid Auto-Fit Grid', 'wsp-elementor-product' ), '' );
		$this->add_control( 'min_card_width', array( 'label' => __( 'Min Fluid Card Width (px)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 240, 'min' => 120, 'condition' => array( 'grid_auto' => 'yes' ) ) );

		$this->add_control( 'slides_desktop', array( 'label' => __( 'Default Carousel Desktop Slides', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 1, 'max' => 10, 'step' => 0.5 ) );
		$this->add_control( 'slides_tablet', array( 'label' => __( 'Default Carousel Tablet Slides', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 2.5, 'min' => 1, 'max' => 8, 'step' => 0.25 ) );
		$this->add_control( 'slides_mobile', array( 'label' => __( 'Default Carousel Mobile Slides', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 1.5, 'min' => 1, 'max' => 4, 'step' => 0.1 ) );
		$this->add_switch( 'carousel_auto', __( 'Auto Slides by Container Width', 'wsp-elementor-product' ), '' );
		$this->add_control( 'carousel_min_card_width', array( 'label' => __( 'Min Auto Slide Width (px)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 250, 'min' => 120, 'condition' => array( 'carousel_auto' => 'yes' ) ) );

		$this->add_switch( 'show_arrows', __( 'Show Carousel Navigation Arrows', 'wsp-elementor-product' ), 'yes' );
		$this->add_control(
			'arrows_position',
			array(
				'label'     => __( 'Arrows Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'smart_hover',
				'options'   => array(
					'smart_hover'  => __( 'Desktop Edge Hover + Mobile Header Row (Recommended)', 'wsp-elementor-product' ),
					'hover'        => __( 'Reveal on Hover (Desktop & Mobile)', 'wsp-elementor-product' ),
					'header'       => __( 'Section Header Bar (Next to Title & View All)', 'wsp-elementor-product' ),
					'bottom_split' => __( 'Bottom Split Bar (Pagination + Twin Arrows)', 'wsp-elementor-product' ),
					'bottom'       => __( 'Centered Bottom with Pagination', 'wsp-elementor-product' ),
					'inside'       => __( 'Inside Edges', 'wsp-elementor-product' ),
					'outside'      => __( 'Floating Outside / Edge', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_arrows' => 'yes' ),
			)
		);
		$this->add_control(
			'pagination_type',
			array(
				'label'   => __( 'Carousel Pagination', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'dots',
				'options' => array(
					'dots'     => __( 'Dots', 'wsp-elementor-product' ),
					'progress' => __( 'Progress Bar', 'wsp-elementor-product' ),
					'fraction' => __( 'Fraction Counter', 'wsp-elementor-product' ),
					'none'     => __( 'None', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_switch( 'autoplay', __( 'Autoplay Carousels', 'wsp-elementor-product' ), '' );
		$this->add_control( 'autoplay_delay', array( 'label' => __( 'Autoplay Interval (ms)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4500, 'min' => 1000, 'condition' => array( 'autoplay' => 'yes' ) ) );
		$this->add_switch( 'autoplay_pause', __( 'Pause on Hover & Focus', 'wsp-elementor-product' ), 'yes', array( 'autoplay' => 'yes' ) );
		$this->add_switch( 'carousel_loop', __( 'Infinite Loop', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'scroll_speed', array( 'label' => __( 'Transition Speed (ms)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 680, 'min' => 0 ) );
		$this->add_control(
			'slide_step',
			array(
				'label'   => __( 'Arrow Step', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'smooth',
				'options' => array(
					'smooth' => __( 'Smart Gentle Step (1–2 Products — Recommended)', 'wsp-elementor-product' ),
					'item'   => __( 'One Product', 'wsp-elementor-product' ),
					'page'   => __( 'One Page', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control( 'snap_align', array( 'label' => __( 'Snap Alignment', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'start', 'options' => array( 'start' => __( 'Start', 'wsp-elementor-product' ), 'center' => __( 'Center', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'scroll_snap', array( 'label' => __( 'Touch Scroll Snap', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'proximity', 'options' => array( 'proximity' => __( 'Soft Proximity (Recommended)', 'wsp-elementor-product' ), 'mandatory' => __( 'Strict Snap', 'wsp-elementor-product' ), 'none' => __( 'Free Scroll', 'wsp-elementor-product' ) ) ) );
		$this->add_switch( 'mouse_drag', __( 'Mouse Drag', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'keyboard_nav', __( 'Keyboard Navigation', 'wsp-elementor-product' ), 'yes' );

		$this->end_controls_section();
	}

	private function register_card_presentation_controls() {
		$this->start_controls_section(
			'hc_card_presentation',
			array(
				'label' => __( 'Product Cards (Preserves AuraShop Design)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'showcase_style',
			array(
				'label'       => __( 'Product Card Style', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'inherit',
				'description' => __( 'Default "Follow Current AuraShop Card Design" keeps your exact product card look and colors untouched.', 'wsp-elementor-product' ),
				'options'     => array(
					'inherit'           => __( '— Follow Current AuraShop Card Design —', 'wsp-elementor-product' ),
					'archive'           => __( 'Aura Archive — Full Archive Feature Card', 'wsp-elementor-product' ),
					'jewelry_crown'     => __( 'High-Luxury — Jewelry Crown', 'wsp-elementor-product' ),
					'chic_boutique'     => __( 'Chic — Parisian Boutique', 'wsp-elementor-product' ),
					'aurum'             => __( 'Aurum — Atelier Minimal', 'wsp-elementor-product' ),
					'noir'              => __( 'Noir — Luxury Obsidian & Gold', 'wsp-elementor-product' ),
					'obsidian_atelier'  => __( 'Vault Dark — Obsidian Atelier', 'wsp-elementor-product' ),
					'glass_modern'      => __( 'Modern — Frosted Glass', 'wsp-elementor-product' ),
					'pearl'             => __( 'Pearl — Minimal Silver & Silk', 'wsp-elementor-product' ),
					'editorial'         => __( 'Editorial — Magazine Split Frame', 'wsp-elementor-product' ),
					'prism'             => __( 'Prism 3D — Interactive Tilt & Gloss', 'wsp-elementor-product' ),
					'grocery_fresh'     => __( 'Fresh Market', 'wsp-elementor-product' ),
					'restaurant_bistro' => __( 'Bistro & Cafe', 'wsp-elementor-product' ),
					'perfume_atelier'   => __( 'Perfume Atelier', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'original_card_design',
			array(
				'label'     => __( 'Archive Card Skin', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'inherit',
				'options'   => array(
					'inherit'           => __( '— Follow AuraShop Dashboard Card Skin —', 'wsp-elementor-product' ),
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
			)
		);

		$this->add_control(
			'content_layout',
			array(
				'label'   => __( 'Card Content Placement', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'    => __( 'Smart by Card Style', 'wsp-elementor-product' ),
					'below'   => __( 'Below Image', 'wsp-elementor-product' ),
					'overlay' => __( 'Overlay on Image', 'wsp-elementor-product' ),
					'split'   => __( 'Split Two-Column', 'wsp-elementor-product' ),
					'minimal' => __( 'Minimal Image-First', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'content_align',
			array(
				'label'   => __( 'Card Content Alignment', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::CHOOSE,
				'default' => 'start',
				'options' => array(
					'start'  => array( 'title' => __( 'Start', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => __( 'Center', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-center' ),
					'end'    => array( 'title' => __( 'End', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-right' ),
				),
			)
		);
		$this->add_control( 'image_ratio', array( 'label' => __( 'Image Aspect Ratio', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => '1/1', 'options' => array( '1/1' => '1:1', '4/5' => '4:5', '3/4' => '3:4', '2/3' => '2:3', '4/3' => '4:3', '3/2' => '3:2', '16/9' => '16:9', 'custom' => __( 'Custom', 'wsp-elementor-product' ) ) ) );
		$this->add_control( 'image_ratio_custom', array( 'label' => __( 'Custom Ratio', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '5/6', 'condition' => array( 'image_ratio' => 'custom' ) ) );
		$this->add_control( 'image_fit', array( 'label' => __( 'Image Fit', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'contain', 'options' => array( 'contain' => __( 'Contain (Full Product)', 'wsp-elementor-product' ), 'cover' => __( 'Cover (Fill Frame)', 'wsp-elementor-product' ) ) ) );
		$this->add_switch( 'white_bg_blend', __( 'Studio Blend White Photo Backdrops', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'stage_tone', array( 'label' => __( 'Image Stage Backdrop', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'pure_white', 'options' => array( 'pure_white' => __( 'Pure Studio White (#FFFFFF)', 'wsp-elementor-product' ), 'ivory' => __( 'Soft Ivory', 'wsp-elementor-product' ), 'alabaster' => __( 'Light Alabaster', 'wsp-elementor-product' ) ) ) );
		$this->add_switch( 'hover_second_image', __( 'Swap to 2nd Gallery Photo on Hover', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_category', __( 'Show Category Eyebrow', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'show_brand', __( 'Show Brand Name', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'show_rating', __( 'Show Star Rating', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'show_excerpt', __( 'Show Short Description', 'wsp-elementor-product' ), '' );
		$this->add_control( 'excerpt_length', array( 'label' => __( 'Excerpt Word Limit', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 12, 'min' => 1, 'condition' => array( 'show_excerpt' => 'yes' ) ) );
		$this->add_switch( 'show_sku', __( 'Show Reference / SKU', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'variable_price_from', __( 'Show "From" Price on Variable Products', 'wsp-elementor-product' ), 'yes' );
		$this->add_control(
			'card_hover_effect',
			array(
				'label'   => __( 'Card Hover Animation', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'           => __( 'Auto', 'wsp-elementor-product' ),
					'glint_sweep'    => __( 'Couture Gold Sheen Sweep', 'wsp-elementor-product' ),
					'lift_gold'      => __( 'Lift + Gold Hairline', 'wsp-elementor-product' ),
					'elevate_shadow' => __( 'Deep Floating Shadow', 'wsp-elementor-product' ),
					'subtle_border'  => __( 'Border Highlight', 'wsp-elementor-product' ),
					'none'           => __( 'None', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'cta_style',
			array(
				'label'   => __( 'CTA Button Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'             => __( 'Auto', 'wsp-elementor-product' ),
					'solid_accent'     => __( 'Solid Accent', 'wsp-elementor-product' ),
					'gold_foil'        => __( 'Brushed Gold Foil', 'wsp-elementor-product' ),
					'outline_hairline' => __( 'Hairline Outline', 'wsp-elementor-product' ),
					'pill_glass'       => __( 'Frosted Pill Capsule', 'wsp-elementor-product' ),
					'icon_circle'      => __( 'Circle Icon', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_switch( 'card_shadow', __( 'Card Drop Shadow', 'wsp-elementor-product' ), '' );

		$this->end_controls_section();
	}

	private function register_swatches_atc_controls() {
		$this->start_controls_section(
			'hc_swatches_atc',
			array(
				'label' => __( 'Swatches, Quick Purchase & Card Actions', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_switch( 'show_swatches', __( 'Show Variation Swatches', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'swatch_display_mode', array( 'label' => __( 'Swatch Display Mode', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'both', 'options' => array( 'both' => __( 'Images & Sizes', 'wsp-elementor-product' ), 'image_only' => __( 'Images (Fallback to Size)', 'wsp-elementor-product' ), 'size_only' => __( 'Sizes Only', 'wsp-elementor-product' ) ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'max_swatches', array( 'label' => __( 'Max Swatches per Row', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 4, 'min' => 0, 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'max_swatches_image', array( 'label' => __( 'Max Image Swatches', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => '', 'min' => 0, 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'max_swatches_size', array( 'label' => __( 'Max Size Swatches', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => '', 'min' => 0, 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_switch( 'swatch_scroll', __( 'Single-Line Swipeable Swatch Row', 'wsp-elementor-product' ), 'yes', array( 'show_swatches' => 'yes' ) );
		$this->add_control( 'swatch_position', array( 'label' => __( 'Swatch Position', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'body', 'options' => array( 'body' => __( 'Inside Card Body', 'wsp-elementor-product' ), 'media' => __( 'Floating Over Image Bottom', 'wsp-elementor-product' ) ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'swatch_style', array( 'label' => __( 'Swatch Visual Style', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'classic', 'options' => array( 'classic' => __( 'Classic (Default)', 'wsp-elementor-product' ), 'dots' => __( 'Simple Dots', 'wsp-elementor-product' ), 'ring' => __( 'Selection Ring', 'wsp-elementor-product' ), 'tile' => __( 'Rounded Square Tile', 'wsp-elementor-product' ), 'pill' => __( 'Labeled Pill', 'wsp-elementor-product' ), 'glass' => __( 'Liquid Glass', 'wsp-elementor-product' ), 'thumb' => __( 'Thumbnail with Label', 'wsp-elementor-product' ), 'minimal' => __( 'Minimal Dot & Underline', 'wsp-elementor-product' ) ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_switch( 'swatch_bg', __( 'Floating Swatch Backdrop Panel', 'wsp-elementor-product' ), 'yes', array( 'show_swatches' => 'yes', 'swatch_position' => 'media' ) );
		$this->add_responsive_control( 'swatch_size', array( 'label' => __( 'Swatch Size', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 16, 'max' => 64 ) ), 'selectors' => array( '{{WRAPPER}} .as-showcase-widget' => '--as-sw-user: {{SIZE}}{{UNIT}};' ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_control( 'swatch_align', array( 'label' => __( 'Swatch Alignment', 'wsp-elementor-product' ), 'type' => Controls_Manager::CHOOSE, 'default' => 'start', 'options' => array( 'start' => array( 'title' => __( 'Start', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-left' ), 'center' => array( 'title' => __( 'Center', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-center' ), 'end' => array( 'title' => __( 'End', 'wsp-elementor-product' ), 'icon' => 'eicon-text-align-right' ) ), 'condition' => array( 'show_swatches' => 'yes' ) ) );
		$this->add_switch( 'show_add_to_cart', __( 'AJAX Add to Cart & Card Variation Selection', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'qty_dock', __( 'Show Variable Quantity Stepper', 'wsp-elementor-product' ), 'yes', array( 'show_add_to_cart' => 'yes' ) );
		$this->add_control( 'qty_dock_mode', array( 'label' => __( 'Quantity Stepper Placement', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'glass', 'options' => array( 'glass' => __( 'Glass Capsule Over Image', 'wsp-elementor-product' ) ), 'condition' => array( 'show_add_to_cart' => 'yes', 'qty_dock' => 'yes' ) ) );
		$this->add_switch( 'simple_qty_stepper', __( 'Show + / - Stepper on Simple Cards', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'show_domain_pills', __( 'Show Industry / Specification Pills', 'wsp-elementor-product' ), '' );
		$this->add_switch( 'show_quick_view', __( 'Quick View Action', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_wishlist', __( 'Wishlist Action', 'wsp-elementor-product' ), 'yes' );
		$this->add_switch( 'show_compare', __( 'Compare Action', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'actions_position', array( 'label' => __( 'Action Buttons Position', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'side', 'options' => array( 'side' => __( 'Vertical Side Floating', 'wsp-elementor-product' ), 'bottom' => __( 'Bottom Row', 'wsp-elementor-product' ), 'top' => __( 'Top Row', 'wsp-elementor-product' ) ) ) );

		$this->end_controls_section();
	}

	private function register_badge_controls() {
		$this->start_controls_section(
			'hc_badges',
			array(
				'label' => __( 'Product Badges (Auto & Custom)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_switch( 'show_badges', __( 'Show Product Badges', 'wsp-elementor-product' ), 'yes' );
		$this->add_control( 'badge_mode', array( 'label' => __( 'Badge Source', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'both', 'options' => array( 'auto' => __( 'Automatic Only', 'wsp-elementor-product' ), 'manual' => __( 'Manual Only', 'wsp-elementor-product' ), 'both' => __( 'Automatic + Manual', 'wsp-elementor-product' ) ), 'condition' => array( 'show_badges' => 'yes' ) ) );
		$this->add_control( 'new_days_threshold', array( 'label' => __( '"New" Badge Window (Days)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 30, 'min' => 0, 'condition' => array( 'show_badges' => 'yes', 'badge_mode' => array( 'auto', 'both' ) ) ) );
		$this->add_control( 'badge_limit', array( 'label' => __( 'Max Badges per Card', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 3, 'min' => 0, 'condition' => array( 'show_badges' => 'yes' ) ) );
		$this->add_control( 'badge_position', array( 'label' => __( 'Badge Corner', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'top_start', 'options' => array( 'top_start' => __( 'Top Start', 'wsp-elementor-product' ), 'top_end' => __( 'Top End', 'wsp-elementor-product' ), 'bottom_start' => __( 'Bottom Start', 'wsp-elementor-product' ), 'bottom_end' => __( 'Bottom End', 'wsp-elementor-product' ) ), 'condition' => array( 'show_badges' => 'yes' ) ) );

		$repeater = new Repeater();
		$repeater->add_control( 'product_ref', array( 'label' => __( 'Target Product / Category', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '*', 'description' => __( '* = all; or comma-separated ID, SKU, Slug, or cat:slug.', 'wsp-elementor-product' ) ) );
		$repeater->add_control( 'text', array( 'label' => __( 'Badge Label', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => __( 'Featured', 'wsp-elementor-product' ) ) );
		$repeater->add_control( 'language', array( 'label' => __( 'Language', 'wsp-elementor-product' ), 'type' => Controls_Manager::SELECT, 'default' => 'all', 'options' => array( 'all' => __( 'All Languages', 'wsp-elementor-product' ), 'de' => 'Deutsch', 'en' => 'English', 'fr' => 'Français', 'fa' => 'فارسی', 'it' => 'Italiano', 'es' => 'Español', 'nl' => 'Nederlands', 'pl' => 'Polski', 'pt' => 'Português', 'ar' => 'العربية', 'tr' => 'Türkçe' ) ) );
		$repeater->add_control( 'bg', array( 'label' => __( 'Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#171717' ) );
		$repeater->add_control( 'color', array( 'label' => __( 'Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#FFFFFF' ) );
		$this->add_control(
			'manual_badges',
			array(
				'label'       => __( 'Custom Badges', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(),
				'title_field' => '{{{ text }}} — {{{ product_ref }}}',
				'condition'   => array( 'show_badges' => 'yes', 'badge_mode' => array( 'manual', 'both' ) ),
			)
		);

		$this->end_controls_section();
	}

	private function register_style_controls() {
		/* Section Wrapper & Website Palette (#171717, #8A9298, #F5F0E8, #FFFFFF, #252525, #D5D0C7) */
		$this->start_controls_section(
			'hc_style_palette',
			array(
				'label' => __( 'Site Palette & Section Surfaces', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'hc_palette_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<div style="display:flex;gap:6px;align-items:center;flex-wrap:wrap;padding:8px 10px;border-radius:8px;background:#F5F0E8;border:1px solid #D5D0C7;font-size:11.5px;color:#252525;">'
					. '<span style="width:14px;height:14px;border-radius:4px;background:#171717;display:inline-block;"></span>'
					. '<span style="width:14px;height:14px;border-radius:4px;background:#8A9298;display:inline-block;"></span>'
					. '<span style="width:14px;height:14px;border-radius:4px;background:#F5F0E8;border:1px solid #D5D0C7;display:inline-block;"></span>'
					. '<span style="width:14px;height:14px;border-radius:4px;background:#FFFFFF;border:1px solid #D5D0C7;display:inline-block;"></span>'
					. '<span style="width:14px;height:14px;border-radius:4px;background:#D5D0C7;display:inline-block;"></span>'
					. '<span>' . esc_html__( 'Atelier Charcoal & Ivory Palette active on sections, headers, tabs & slider UI. Product cards preserve AuraShop defaults.', 'wsp-elementor-product' ) . '</span></div>',
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->add_control( 'home_charcoal', array( 'label' => __( 'Charcoal Accent (#171717)', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#171717', 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-accent: {{VALUE}};' ) ) );
		$this->add_control( 'home_silver', array( 'label' => __( 'Muted Silver (#8A9298)', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#8A9298', 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-silver: {{VALUE}};' ) ) );
		$this->add_control( 'home_ivory', array( 'label' => __( 'Warm Ivory Surface (#F5F0E8)', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#F5F0E8', 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-ivory: {{VALUE}};' ) ) );
		$this->add_control( 'home_white', array( 'label' => __( 'Pure White Surface (#FFFFFF)', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#FFFFFF', 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-white: {{VALUE}};' ) ) );
		$this->add_control( 'home_text', array( 'label' => __( 'Charcoal Text (#252525)', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#252525', 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-text: {{VALUE}};' ) ) );
		$this->add_control( 'home_border', array( 'label' => __( 'Soft Beige Border (#D5D0C7)', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'default' => '#D5D0C7', 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-border: {{VALUE}};' ) ) );

		$this->add_responsive_control(
			'section_gap',
			array(
				'label'      => __( 'Gap Between Sections', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 96 ) ),
				'default'    => array( 'size' => 18, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-sec-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'section_padding',
			array(
				'label'      => __( 'Section Inner Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array( '{{WRAPPER}} .as-home-sections-widget .as-home-section' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);

		$this->add_responsive_control(
			'section_radius',
			array(
				'label'      => __( 'Ivory Section Corner Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 18, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-radius: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->add_control(
			'section_divider',
			array(
				'label'   => __( 'Section Divider Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'hairline',
				'options' => array(
					'hairline'         => __( 'Subtle Beige Hairline (#D5D0C7)', 'wsp-elementor-product' ),
					'gold_silver_rule' => __( 'Dual Silver / Charcoal Accent Rule', 'wsp-elementor-product' ),
					'none'             => __( 'None', 'wsp-elementor-product' ),
				),
			)
		);

		$this->end_controls_section();

		/* Section Headers & View-All Link */
		$this->start_controls_section(
			'hc_style_headers',
			array(
				'label' => __( 'Section Headers & View-All Link', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'header_layout',
			array(
				'label'   => __( 'Header Arrangement', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'split',
				'options' => array(
					'split'    => __( 'Editorial Split (Title Start · Link End)', 'wsp-elementor-product' ),
					'centered' => __( 'Centered Showcase Header', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_switch( 'header_line', __( 'Show Header Accent Divider', 'wsp-elementor-product' ), 'yes' );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'eyebrow_typography', 'label' => __( 'Eyebrow Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-home-eyebrow' ) );
		$this->add_control( 'eyebrow_color', array( 'label' => __( 'Eyebrow Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-eyebrow' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'title_typography', 'label' => __( 'Section Heading Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-home-title' ) );
		$this->add_control( 'title_color', array( 'label' => __( 'Section Heading Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-title' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'subtitle_typography', 'label' => __( 'Subtitle Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-home-subtitle' ) );
		$this->add_control( 'subtitle_color', array( 'label' => __( 'Subtitle Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-subtitle' => 'color: {{VALUE}};' ) ) );
		$this->add_control(
			'link_style',
			array(
				'label'   => __( 'View-All Link Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'pill_outline',
				'options' => array(
					'pill_outline' => __( 'Refined Outline Pill', 'wsp-elementor-product' ),
					'pill_dark'    => __( 'Solid Charcoal Pill', 'wsp-elementor-product' ),
					'underline'    => __( 'Minimal Editorial Underline', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'link_typography', 'label' => __( 'Link Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-home-viewall' ) );
		$this->add_control( 'link_color', array( 'label' => __( 'Link Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-link-color: {{VALUE}};' ) ) );
		$this->add_control( 'link_hover_color', array( 'label' => __( 'Link Hover Accent', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-link-hover: {{VALUE}};' ) ) );

		$this->end_controls_section();

		/* Category Filter Tabs */
		$this->start_controls_section(
			'hc_style_cat_tabs',
			array(
				'label' => __( 'Category Filter Tabs & Cards', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control( 'cat_tab_bg', array( 'label' => __( 'Tab Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-tab-bg: {{VALUE}};' ) ) );
		$this->add_control( 'cat_tab_color', array( 'label' => __( 'Tab Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-tab-text: {{VALUE}};' ) ) );
		$this->add_control( 'cat_tab_border', array( 'label' => __( 'Tab Border Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-tab-border: {{VALUE}};' ) ) );
		$this->add_control( 'cat_tab_active_bg', array( 'label' => __( 'Active Tab Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-tab-active-bg: {{VALUE}};' ) ) );
		$this->add_control( 'cat_tab_active_color', array( 'label' => __( 'Active Tab Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-tab-active-text: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'cat_tab_radius', array( 'label' => __( 'Tab Corner Radius', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 999 ) ), 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-tab-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'cat_tab_typography', 'label' => __( 'Tab Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-home-sections-widget .as-showcase-category' ) );

		$this->end_controls_section();

		/* Carousel Arrows & Pagination */
		$this->start_controls_section(
			'hc_style_nav',
			array(
				'label' => __( 'Carousel Arrows & Pagination', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control( 'arrow_size', array( 'label' => __( 'Arrow Button Size', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 28, 'max' => 68 ) ), 'default' => array( 'size' => 42, 'unit' => 'px' ), 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-showcase-widget' => '--as-sc-arrow-size: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'arrow_bg', array( 'label' => __( 'Arrow Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-showcase-widget' => '--as-sc-arrow-bg: {{VALUE}};' ) ) );
		$this->add_control( 'arrow_color', array( 'label' => __( 'Arrow Icon Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-showcase-widget' => '--as-sc-arrow-color: {{VALUE}};' ) ) );
		$this->add_control( 'arrow_border', array( 'label' => __( 'Arrow Border Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-arrow-border: {{VALUE}};' ) ) );
		$this->add_control( 'dot_color', array( 'label' => __( 'Pagination Dot Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-dot: {{VALUE}};' ) ) );
		$this->add_control( 'dot_active_color', array( 'label' => __( 'Active Pagination Dot Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget' => '--as-hm-dot-active: {{VALUE}};' ) ) );

		$this->end_controls_section();

		/* Optional Card Overrides (empty by default so existing AuraShop card design is 100% untouched) */
		$this->start_controls_section(
			'hc_style_cards_optional',
			array(
				'label' => __( 'Product Card Overrides (Optional)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'hc_cards_preserve_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<div style="padding:8px 10px;border-radius:8px;background:#FAF8F5;border:1px solid #EAE4D9;font-size:11.5px;color:#555;">' . esc_html__( 'Leave color pickers below empty to keep your existing AuraShop product card colors & design completely unchanged.', 'wsp-elementor-product' ) . '</div>',
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->add_control( 'card_accent_color', array( 'label' => __( 'Card CTA / Accent Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-accent: {{VALUE}};' ) ) );
		$this->add_control( 'card_btn_text_color', array( 'label' => __( 'Card CTA Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-btn-text: {{VALUE}};' ) ) );
		$this->add_control( 'card_gold_color', array( 'label' => __( 'Card Secondary / Gold Highlight', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-gold: {{VALUE}};' ) ) );
		$this->add_control( 'card_surface_color', array( 'label' => __( 'Card Surface Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-surface: {{VALUE}}; --as-card-bg: {{VALUE}};' ) ) );
		$this->add_control( 'card_border_color', array( 'label' => __( 'Card Border Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-border: {{VALUE}};' ) ) );
		$this->add_control( 'card_text_color', array( 'label' => __( 'Card Title / Price Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-text: {{VALUE}};' ) ) );
		$this->add_control( 'card_muted_color', array( 'label' => __( 'Card Muted Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-text-muted: {{VALUE}};' ) ) );
		$this->add_responsive_control( 'card_radius', array( 'label' => __( 'Card Corner Radius', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 48 ) ), 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-product-card' => '--as-card-radius: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'card_content_padding', array( 'label' => __( 'Card Content Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 48 ) ), 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-showcase-widget' => '--as-sc-content-padding: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_responsive_control( 'card_image_padding', array( 'label' => __( 'Card Image Padding', 'wsp-elementor-product' ), 'type' => Controls_Manager::SLIDER, 'size_units' => array( 'px' ), 'range' => array( 'px' => array( 'min' => 0, 'max' => 48 ) ), 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-showcase-widget' => '--as-sc-image-padding: {{SIZE}}{{UNIT}};' ) ) );
		$this->add_control( 'title_lines', array( 'label' => __( 'Max Product Title Lines', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'default' => 2, 'min' => 1, 'max' => 6, 'selectors' => array( '{{WRAPPER}} .as-home-sections-widget .as-showcase-widget' => '--as-sc-title-lines: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'product_title_typography', 'label' => __( 'Product Title Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-home-sections-widget .as-card-title' ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'product_price_typography', 'label' => __( 'Product Price Typography', 'wsp-elementor-product' ), 'selector' => '{{WRAPPER}} .as-home-sections-widget .as-card-price' ) );

		$this->end_controls_section();
	}

	private function add_switch( $id, $label, $default = '', $condition = array() ) {
		$args = array(
			'label'        => $label,
			'type'         => Controls_Manager::SWITCHER,
			'return_value' => 'yes',
			'default'      => $default,
		);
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
		foreach ( $terms as $term ) {
			$by_parent[ $term->parent ][] = $term;
		}
		$walk = function( $parent, $depth ) use ( &$walk, &$options, $by_parent ) {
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

	/**
	 * Built-in multilingual copy per section preset across active website languages.
	 *
	 * @param string $preset Section preset key.
	 * @param string $lang   2-letter language code.
	 * @return array<string, string>
	 */
	private static function get_preset_copy( $preset, $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		$dict = array(
			'curated_categories' => array(
				'de' => array( 'eyebrow' => 'KOLLEKTION', 'title' => 'AUSGEWÄHLTE KOLLEKTIONEN', 'subtitle' => 'Handverlesene Produkte & kuratierte Kategorien für Ihren Stil', 'link' => 'Alle Kategorien' ),
				'en' => array( 'eyebrow' => 'COLLECTIONS', 'title' => 'CURATED COLLECTIONS', 'subtitle' => 'Handpicked pieces across our signature categories', 'link' => 'Explore Categories' ),
				'fr' => array( 'eyebrow' => 'COLLECTIONS', 'title' => 'COLLECTIONS EXCLUSIVES', 'subtitle' => 'Créations sélectionnées et catégories phares de notre maison', 'link' => 'Voir les catégories' ),
				'fa' => array( 'eyebrow' => 'کلکسیون‌ها', 'title' => 'دسته‌بندی‌های ویژه', 'subtitle' => 'محصولات دست‌چین‌شده در محبوب‌ترین دسته‌بندی‌های فروشگاه', 'link' => 'مشاهده همه دسته‌ها' ),
				'ar' => array( 'eyebrow' => 'مجموعات', 'title' => 'تشكيلات مختارة', 'subtitle' => 'قطع منتقاة بعناية عبر أبرز تصنيفاتنا المميزة', 'link' => 'استكشف التصنيفات' ),
				'it' => array( 'eyebrow' => 'COLLEZIONI', 'title' => 'COLLEZIONI IN EVIDENZA', 'subtitle' => 'Creazioni selezionate tra le nostre categorie distintive', 'link' => 'Esplora categorie' ),
				'es' => array( 'eyebrow' => 'COLECCIONES', 'title' => 'COLECCIONES DESTACADAS', 'subtitle' => 'Piezas seleccionadas en nuestras categorías insignia', 'link' => 'Ver categorías' ),
				'nl' => array( 'eyebrow' => 'COLLECTIES', 'title' => 'UITGELICHTE COLLECTIES', 'subtitle' => 'Zorgvuldig gekozen items uit onze signatuurcategorieën', 'link' => 'Bekijk categorieën' ),
				'tr' => array( 'eyebrow' => 'KOLEKSİYONLAR', 'title' => 'ÖNE ÇIKAN KOLEKSİYONLAR', 'subtitle' => 'İmza kategorilerimizden özenle seçilmiş tasarımlar', 'link' => 'Kategorileri Keşfet' ),
				'pt' => array( 'eyebrow' => 'COLEÇÕES', 'title' => 'COLEÇÕES EM DESTAQUE', 'subtitle' => 'Peças selecionadas nas nossas categorias exclusivas', 'link' => 'Ver categorias' ),
				'pl' => array( 'eyebrow' => 'KOLEKCJE', 'title' => 'WYBRANE KOLEKCJE', 'subtitle' => 'Starannie wyselekcjonowane produkty z naszych głównych kategorii', 'link' => 'Zobacz kategorie' ),
			),
			'bestsellers' => array(
				'de' => array( 'eyebrow' => 'FAVORITEN', 'title' => 'UNSERE BESTSELLER', 'subtitle' => 'Die begehrtesten Favoriten unserer Kundinnen und Kunden', 'link' => 'Alle Bestseller' ),
				'en' => array( 'eyebrow' => 'MOST LOVED', 'title' => 'OUR BESTSELLERS', 'subtitle' => 'Most-loved signature pieces chosen by our clients', 'link' => 'View Bestsellers' ),
				'fr' => array( 'eyebrow' => 'INCONTOURNABLES', 'title' => 'NOS MEILLEURES VENTES', 'subtitle' => 'Les pièces les plus appréciées et commandées par nos clientes', 'link' => 'Voir les best-sellers' ),
				'fa' => array( 'eyebrow' => 'محبوب‌ترین‌ها', 'title' => 'پرفروش‌ترین‌های ما', 'subtitle' => 'محبوب‌ترین انتخاب‌های مشتریان در مجموعه ما', 'link' => 'مشاهده پرفروش‌ها' ),
				'ar' => array( 'eyebrow' => 'الأكثر طلباً', 'title' => 'الأكثر مبيعاً لدينا', 'subtitle' => 'التصاميم الأكثر إقبالاً وثقة من عملائنا', 'link' => 'عرض الأكثر مبيعاً' ),
				'it' => array( 'eyebrow' => 'I PIÙ AMATI', 'title' => 'I NOSTRI BESTSELLER', 'subtitle' => 'Le creazioni più amate e scelte dalle nostre clienti', 'link' => 'Vedi i bestseller' ),
				'es' => array( 'eyebrow' => 'FAVORITOS', 'title' => 'NUESTROS MÁS VENDIDOS', 'subtitle' => 'Las piezas favoritas y más elegidas por nuestros clientes', 'link' => 'Ver más vendidos' ),
				'nl' => array( 'eyebrow' => 'FAVORIETEN', 'title' => 'ONZE BESTSELLERS', 'subtitle' => 'De meest geliefde ontwerpen gekozen door onze klanten', 'link' => 'Bekijk bestsellers' ),
				'tr' => array( 'eyebrow' => 'FAVORİLER', 'title' => 'EN ÇOK SATANLARIMIZ', 'subtitle' => 'Müşterilerimizin en çok tercih ettiği özel tasarımlar', 'link' => 'Çok Satanları Gör' ),
				'pt' => array( 'eyebrow' => 'FAVORITOS', 'title' => 'OS NOSSOS BESTSELLERS', 'subtitle' => 'As criações mais procuradas e amadas pelos nossos clientes', 'link' => 'Ver bestsellers' ),
				'pl' => array( 'eyebrow' => 'ULUBIONE', 'title' => 'NASZE BESTSELLERY', 'subtitle' => 'Najchętniej wybierane modele przez naszych klientów', 'link' => 'Zobacz bestsellery' ),
			),
			'new_arrivals' => array(
				'de' => array( 'eyebrow' => 'NEUHEITEN', 'title' => 'NEU EINGETROFFEN', 'subtitle' => 'Frisch aus unserem Atelier — die neuesten Kreationen der Saison', 'link' => 'Alle Neuheiten' ),
				'en' => array( 'eyebrow' => 'JUST IN', 'title' => 'NEW ARRIVALS', 'subtitle' => 'Fresh from our atelier — the latest designs of the season', 'link' => 'View New Arrivals' ),
				'fr' => array( 'eyebrow' => 'NOUVEAUTÉS', 'title' => 'NOUVEAUTÉS', 'subtitle' => 'Fraîchement arrivées de notre atelier — nos dernières créations', 'link' => 'Toutes les nouveautés' ),
				'fa' => array( 'eyebrow' => 'تازه‌واردها', 'title' => 'جدیدترین محصولات', 'subtitle' => 'تازه‌ترین طراحی‌های رسیده از آتلیه در این فصل', 'link' => 'مشاهده جدیدترین‌ها' ),
				'ar' => array( 'eyebrow' => 'جديدنا', 'title' => 'وصل حديثاً', 'subtitle' => 'أحدث الإبداعات الواصلة للتو من مشغلنا هذا الموسم', 'link' => 'عرض الجديد' ),
				'it' => array( 'eyebrow' => 'NOVITÀ', 'title' => 'NUOVI ARRIVI', 'subtitle' => 'Appena arrivati dal nostro atelier — le ultime creazioni', 'link' => 'Vedi novità' ),
				'es' => array( 'eyebrow' => 'NOVEDADES', 'title' => 'RECIÉN LLEGADOS', 'subtitle' => 'Recién salidos de nuestro taller — los últimos diseños', 'link' => 'Ver novedades' ),
				'nl' => array( 'eyebrow' => 'NIEUW', 'title' => 'NIEUW BINNEN', 'subtitle' => 'Vers uit ons atelier — de nieuwste creaties van dit seizoen', 'link' => 'Bekijk nieuw' ),
				'tr' => array( 'eyebrow' => 'YENİ', 'title' => 'YENİ GELENLER', 'subtitle' => 'Atölyemizden yeni çıkan sezonun en güncel tasarımları', 'link' => 'Yenileri Gör' ),
				'pt' => array( 'eyebrow' => 'NOVIDADES', 'title' => 'NOVIDADES', 'subtitle' => 'Recém-chegados do nosso atelier — as criações da estação', 'link' => 'Ver novidades' ),
				'pl' => array( 'eyebrow' => 'NOWOŚCI', 'title' => 'NOWOŚCI', 'subtitle' => 'Świeżo z naszego atelier — najnowsze wzory sezonu', 'link' => 'Zobacz nowości' ),
			),
			'featured' => array(
				'de' => array( 'eyebrow' => 'KURATIERT', 'title' => 'UNSERE HIGHLIGHTS', 'subtitle' => 'Besondere Stücke empfohlen von unseren Produktexperten', 'link' => 'Highlights ansehen' ),
				'en' => array( 'eyebrow' => 'CURATED', 'title' => 'FEATURED HIGHLIGHTS', 'subtitle' => 'Signature pieces recommended by our curators', 'link' => 'View Highlights' ),
				'fr' => array( 'eyebrow' => 'SÉLECTION', 'title' => 'PIÈCES PHARES', 'subtitle' => 'Sélection d’exception recommandée par nos experts', 'link' => 'Voir la sélection' ),
				'fa' => array( 'eyebrow' => 'برگزیده', 'title' => 'پیشنهادهای ویژه', 'subtitle' => 'انتخاب‌های برجسته تیم طراحی ما', 'link' => 'مشاهده همه' ),
			),
			'on_sale' => array(
				'de' => array( 'eyebrow' => 'ANGEBOTE', 'title' => 'EXKLUSIVE ANGEBOTE', 'subtitle' => 'Ausgewählte Stücke zu besonderen Konditionen', 'link' => 'Alle Angebote' ),
				'en' => array( 'eyebrow' => 'PRIVILEGE', 'title' => 'EXCLUSIVE OFFERS', 'subtitle' => 'Selected creations at special seasonal privileges', 'link' => 'View Offers' ),
				'fr' => array( 'eyebrow' => 'PRIVILÈGES', 'title' => 'OFFRES EXCLUSIVES', 'subtitle' => 'Créations sélectionnées à prix privilégiés', 'link' => 'Voir les offres' ),
				'fa' => array( 'eyebrow' => 'پیشنهاد ویژه', 'title' => 'تخفیف‌های اختصاصی', 'subtitle' => 'قطعات منتخب با شرایط ویژه فصلی', 'link' => 'مشاهده تخفیف‌ها' ),
			),
			'top_rated' => array(
				'de' => array( 'eyebrow' => 'BEWERTET', 'title' => 'AM BESTEN BEWERTET', 'subtitle' => 'Kreationen mit den höchsten Kundenbewertungen', 'link' => 'Alle ansehen' ),
				'en' => array( 'eyebrow' => 'TOP RATED', 'title' => 'HIGHEST RATED', 'subtitle' => 'Creations with the finest verified client reviews', 'link' => 'View All' ),
				'fr' => array( 'eyebrow' => 'ÉTOILÉS', 'title' => 'LES MIEUX NOTÉS', 'subtitle' => 'Les pièces les mieux notées par nos clients', 'link' => 'Tout voir' ),
				'fa' => array( 'eyebrow' => 'امتیاز بالا', 'title' => 'محبوب‌ترین از نگاه مشتریان', 'subtitle' => 'بالاترین امتیازات ثبت‌شده توسط خریداران', 'link' => 'مشاهده همه' ),
			),
		);

		$group = isset( $dict[ $preset ] ) ? $dict[ $preset ] : $dict['curated_categories'];
		if ( isset( $group[ $lang ] ) ) {
			return $group[ $lang ];
		}
		return isset( $group['en'] ) ? $group['en'] : $group['de'];
	}

	private static function label( $key ) {
		$lang = AuraShop_I18n::instance()->get_current_language();
		$map  = array(
			'fa' => array( 'previous' => 'محصولات قبلی', 'next' => 'محصولات بعدی', 'products' => 'محصولات', 'view_all' => 'مشاهده همه', 'loading' => 'در حال بارگذاری…' ),
			'ar' => array( 'previous' => 'المنتجات السابقة', 'next' => 'المنتجات التالية', 'products' => 'المنتجات', 'view_all' => 'عرض الكل', 'loading' => 'جار التحميل…' ),
			'de' => array( 'previous' => 'Vorherige Produkte', 'next' => 'Nächste Produkte', 'products' => 'Produkte', 'view_all' => 'Alle ansehen', 'loading' => 'Wird geladen…' ),
			'fr' => array( 'previous' => 'Produits précédents', 'next' => 'Produits suivants', 'products' => 'Produits', 'view_all' => 'Tout voir', 'loading' => 'Chargement…' ),
			'it' => array( 'previous' => 'Prodotti precedenti', 'next' => 'Prodotti successivi', 'products' => 'Prodotti', 'view_all' => 'Vedi tutto', 'loading' => 'Caricamento…' ),
			'es' => array( 'previous' => 'Productos anteriores', 'next' => 'Siguientes productos', 'products' => 'Productos', 'view_all' => 'Ver todo', 'loading' => 'Cargando…' ),
			'nl' => array( 'previous' => 'Vorige producten', 'next' => 'Volgende producten', 'products' => 'Producten', 'view_all' => 'Alles bekijken', 'loading' => 'Laden…' ),
			'tr' => array( 'previous' => 'Önceki ürünler', 'next' => 'Sonraki ürünler', 'products' => 'Ürünler', 'view_all' => 'Tümünü gör', 'loading' => 'Yükleniyor…' ),
			'en' => array( 'previous' => 'Previous products', 'next' => 'Next products', 'products' => 'Products', 'view_all' => 'View all', 'loading' => 'Loading…' ),
		);
		$use = isset( $map[ $lang ] ) ? $map[ $lang ] : $map['en'];
		return isset( $use[ $key ] ) ? $use[ $key ] : $key;
	}

	/**
	 * Resolve text copy for a single section item honoring auto multilingual dict & custom per-language overrides.
	 *
	 * @param array<string, mixed> $sec    Section item settings.
	 * @param string               $preset Section preset.
	 * @param string               $lang   Active language code.
	 * @return array<string, string>
	 */
	private static function resolve_section_copy( array $sec, $preset, $lang ) {
		$auto = self::get_preset_copy( $preset, $lang );
		if ( 'custom' !== ( $sec['title_mode'] ?? 'auto' ) ) {
			return $auto;
		}
		$pick = static function( $lang_key, $fallback_key, $default_val ) use ( $sec ) {
			if ( isset( $sec[ $lang_key ] ) && '' !== trim( (string) $sec[ $lang_key ] ) ) {
				return trim( (string) $sec[ $lang_key ] );
			}
			if ( isset( $sec[ $fallback_key ] ) && '' !== trim( (string) $sec[ $fallback_key ] ) ) {
				$raw = trim( (string) $sec[ $fallback_key ] );
				return function_exists( 'pll__' ) ? (string) pll__( $raw ) : $raw;
			}
			return $default_val;
		};
		return array(
			'eyebrow'  => ! empty( $sec['custom_eyebrow'] ) ? trim( (string) $sec['custom_eyebrow'] ) : $auto['eyebrow'],
			'title'    => $pick( 'title_' . $lang, 'custom_title', $auto['title'] ),
			'subtitle' => $pick( 'subtitle_' . $lang, 'custom_subtitle', $auto['subtitle'] ),
			'link'     => ! empty( $sec['custom_link_text'] ) ? trim( (string) $sec['custom_link_text'] ) : $auto['link'],
		);
	}

	/**
	 * Resolve active-language Shop / Category destination URL for View-All link.
	 *
	 * @param array<string, mixed> $sec    Section item settings.
	 * @param string               $preset Section preset.
	 * @param string               $lang   Active 2-letter language code.
	 * @return array<string, mixed>
	 */
	private static function resolve_section_link( array $sec, $preset, $lang ) {
		$mode = (string) ( $sec['link_mode'] ?? 'auto' );
		if ( 'none' === $mode ) {
			return array( 'url' => '', 'is_external' => false, 'nofollow' => false );
		}
		if ( 'custom' === $mode ) {
			$c = isset( $sec['custom_link'] ) && is_array( $sec['custom_link'] ) ? $sec['custom_link'] : array();
			return array(
				'url'         => ! empty( $c['url'] ) ? (string) $c['url'] : '',
				'is_external' => ! empty( $c['is_external'] ),
				'nofollow'    => ! empty( $c['nofollow'] ),
			);
		}

		// Smart language-aware URL: single explicit translated category or translated Shop page.
		$cats = ! empty( $sec['include_categories'] ) && is_array( $sec['include_categories'] ) ? $sec['include_categories'] : array();
		if ( 1 === count( $cats ) ) {
			$tr_cat = AuraShop_I18n::instance()->translate_term_id( (int) reset( $cats ), 'product_cat' );
			if ( $tr_cat > 0 ) {
				$t_url = get_term_link( $tr_cat, 'product_cat' );
				if ( ! is_wp_error( $t_url ) && is_string( $t_url ) ) {
					return array( 'url' => $t_url, 'is_external' => false, 'nofollow' => false );
				}
			}
		}

		$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
		if ( $shop_id > 0 ) {
			if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
				$tr = apply_filters( 'wpml_object_id', $shop_id, 'page', true, $lang );
				if ( $tr ) {
					$shop_id = (int) $tr;
				}
			} elseif ( function_exists( 'pll_get_post' ) ) {
				$tr = pll_get_post( $shop_id, $lang );
				if ( $tr ) {
					$shop_id = (int) $tr;
				}
			}
			$base = get_permalink( $shop_id );
		} else {
			$base = function_exists( 'pll_home_url' ) ? (string) pll_home_url( $lang ) : home_url( '/' );
		}

		if ( ! is_string( $base ) || '' === $base ) {
			return array( 'url' => '', 'is_external' => false, 'nofollow' => false );
		}
		if ( 'bestsellers' === $preset ) {
			$base = add_query_arg( 'orderby', 'popularity', $base );
		} elseif ( 'new_arrivals' === $preset ) {
			$base = add_query_arg( 'orderby', 'date', $base );
		} elseif ( 'top_rated' === $preset ) {
			$base = add_query_arg( 'orderby', 'rating', $base );
		}
		return array( 'url' => $base, 'is_external' => false, 'nofollow' => false );
	}

	/**
	 * Preserve the user's exact existing AuraShop card design unless explicitly overridden in this widget.
	 *
	 * @param array<string, mixed> $widget_settings Widget display settings.
	 * @return array<string, mixed>
	 */
	private static function resolve_card_style_settings( array $widget_settings ) {
		$req_style = (string) ( $widget_settings['showcase_style'] ?? 'inherit' );
		if ( '' !== $req_style && 'inherit' !== $req_style ) {
			if ( 'archive' === $req_style && ( '' === ( $widget_settings['original_card_design'] ?? '' ) || 'inherit' === ( $widget_settings['original_card_design'] ?? '' ) ) ) {
				$dash_cfg                                 = class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' ) ? \WSP_Elementor_Product\Suites\AuraShop_Module::get_settings() : array();
				$dash_card                                = (string) ( $dash_cfg['card_design'] ?? 'likadeo_minimal' );
				$widget_settings['original_card_design'] = ( '' !== $dash_card && 'inherit' !== $dash_card && 'custom_template' !== $dash_card ) ? $dash_card : 'likadeo_minimal';
			}
			return $widget_settings;
		}

		$dash_cfg  = class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' ) ? \WSP_Elementor_Product\Suites\AuraShop_Module::get_settings() : array();
		$dash_card = sanitize_key( (string) ( $dash_cfg['card_design'] ?? '' ) );
		if ( '' !== $dash_card && ! in_array( $dash_card, array( 'inherit', 'custom_template' ), true ) ) {
			$widget_settings['showcase_style']       = 'archive';
			$widget_settings['original_card_design'] = $dash_card;
		} else {
			$dash_sc = sanitize_key( (string) ( $dash_cfg['showcase_style'] ?? '' ) );
			$widget_settings['showcase_style'] = ( '' !== $dash_sc && 'inherit' !== $dash_sc ) ? $dash_sc : 'archive';
			$widget_settings['original_card_design'] = 'likadeo_minimal';
		}
		return $widget_settings;
	}

	protected function render() {
		if ( class_exists( '\WSP_Elementor_Product\Admin_Hub' ) && ( ! \WSP_Elementor_Product\Admin_Hub::is_feature_enabled( 'aurashop_suite' ) || ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'aurashop_home_collections' ) ) ) {
			return;
		}

		\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->enqueue_showcase_assets();
		$ob_level  = ob_get_level();
		$prev_post = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		ob_start();
		try {
			$s = $this->get_settings_for_display();
			$s = is_array( $s ) ? $s : array();
			$sections = isset( $s['sections'] ) && is_array( $s['sections'] ) ? $s['sections'] : array();
			if ( empty( $sections ) ) {
				echo ob_get_clean();
				return;
			}

			$lang         = AuraShop_I18n::instance()->get_current_language();
			$dir          = AuraShop_I18n::instance()->is_rtl() ? 'rtl' : 'ltr';
			$root_uid     = 'as-home-' . sanitize_html_class( (string) $this->get_id() );
			$divider_cls  = 'as-home-div-' . sanitize_html_class( (string) ( $s['section_divider'] ?? 'hairline' ) );
			$head_cls     = 'as-home-head-' . sanitize_html_class( (string) ( $s['header_layout'] ?? 'split' ) );
			$link_cls     = 'as-home-link-' . sanitize_html_class( (string) ( $s['link_style'] ?? 'pill_outline' ) );
			$head_line    = self::is_yes( $s, 'header_line', true ) ? 'as-home-headline-on' : 'as-home-headline-off';

			// Scope the website LIKADEO palette strictly to --as-hm-* variables so existing AuraShop card colors stay untouched.
			$hm_vars = array(
				'--as-hm-accent:' . ( sanitize_hex_color( (string) ( $s['home_charcoal'] ?? '' ) ) ?: '#171717' ),
				'--as-hm-silver:' . ( sanitize_hex_color( (string) ( $s['home_silver'] ?? '' ) ) ?: '#8A9298' ),
				'--as-hm-ivory:' . ( sanitize_hex_color( (string) ( $s['home_ivory'] ?? '' ) ) ?: '#F5F0E8' ),
				'--as-hm-white:' . ( sanitize_hex_color( (string) ( $s['home_white'] ?? '' ) ) ?: '#FFFFFF' ),
				'--as-hm-text:' . ( sanitize_hex_color( (string) ( $s['home_text'] ?? '' ) ) ?: '#252525' ),
				'--as-hm-border:' . ( sanitize_hex_color( (string) ( $s['home_border'] ?? '' ) ) ?: '#D5D0C7' ),
			);
			$hm_safe = str_replace( array( '<', '>' ), '', wp_strip_all_tags( implode( ';', $hm_vars ) . ';' ) );
			echo '<style>:where(#' . esc_attr( $root_uid ) . '){' . $hm_safe . '}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>
			<div id="<?php echo esc_attr( $root_uid ); ?>" class="as-home-sections-widget <?php echo esc_attr( "$divider_cls $head_cls $link_cls $head_line" ); ?>" dir="<?php echo esc_attr( $dir ); ?>">
				<?php
				$active_idx = 0;
				$base_card_raw = self::resolve_card_style_settings( $s );

				foreach ( $sections as $idx => $sec ) :
					if ( ! is_array( $sec ) || ! self::is_yes( $sec, 'enabled', true ) ) {
						continue;
					}

					$preset = sanitize_key( (string) ( $sec['section_preset'] ?? 'curated_categories' ) );
					$layout = ( isset( $sec['layout'] ) && 'grid' === $sec['layout'] ) ? 'grid' : 'carousel';
					$tone   = sanitize_key( (string) ( $sec['surface_tone'] ?? 'auto' ) );
					if ( 'auto' === $tone || '' === $tone ) {
						$tone = ( 1 === ( $active_idx % 2 ) ) ? 'ivory' : 'white';
					}

					$copy = self::resolve_section_copy( $sec, $preset, $lang );
					$link = self::resolve_section_link( $sec, $preset, $lang );

					// Determine per-section query defaults based on preset while allowing full manual overrides.
					$sec_orderby = (string) ( $sec['orderby'] ?? 'auto' );
					$sec_order   = ( isset( $sec['order'] ) && 'ASC' === strtoupper( (string) $sec['order'] ) ) ? 'ASC' : 'DESC';
					$q_source    = 'custom';
					$only_feat   = self::is_yes( $sec, 'only_featured', false );
					$only_sale   = self::is_yes( $sec, 'only_onsale', false );

					if ( 'manual' === $preset ) {
						$q_source = 'manual';
					}
					if ( 'auto' === $sec_orderby || '' === $sec_orderby ) {
						if ( 'bestsellers' === $preset ) {
							$sec_orderby = 'popularity';
						} elseif ( 'new_arrivals' === $preset ) {
							$sec_orderby = 'date';
						} elseif ( 'top_rated' === $preset ) {
							$sec_orderby = 'rating';
						} elseif ( 'manual' === $preset ) {
							$sec_orderby = 'post__in';
						} else {
							$sec_orderby = 'menu_order';
							$sec_order   = 'ASC';
						}
					}
					if ( 'featured' === $preset ) {
						$only_feat = true;
					} elseif ( 'on_sale' === $preset ) {
						$only_sale = true;
					}

					$cat_nav_mode = (string) ( $sec['show_category_nav'] ?? 'auto' );
					$show_cat_nav = ( 'yes' === $cat_nav_mode ) || ( 'auto' === $cat_nav_mode && 'curated_categories' === $preset );
					$cat_style    = (string) ( $sec['category_nav_style'] ?? 'cards' );
					if ( 'inherit' === $cat_style || '' === $cat_style ) {
						$cat_style = 'curated_categories' === $preset ? 'cards' : 'pills';
					}

					$sec_cols_desktop   = ( ! empty( $sec['columns_desktop'] ) && (int) $sec['columns_desktop'] > 0 ) ? (int) $sec['columns_desktop'] : max( 1, (int) ( $s['columns_desktop'] ?? 4 ) );
					$sec_slides_desktop = ( ! empty( $sec['slides_desktop'] ) && (float) $sec['slides_desktop'] > 0 ) ? (float) $sec['slides_desktop'] : max( 1, (float) ( $s['slides_desktop'] ?? 4 ) );
					$sec_slides_tablet  = ( ! empty( $sec['slides_tablet'] ) && (float) $sec['slides_tablet'] > 0 ) ? (float) $sec['slides_tablet'] : max( 1, (float) ( $s['slides_tablet'] ?? 2.5 ) );
					$sec_slides_mobile  = ( ! empty( $sec['slides_mobile'] ) && (float) $sec['slides_mobile'] > 0 ) ? (float) $sec['slides_mobile'] : max( 1, (float) ( $s['slides_mobile'] ?? 1.5 ) );

					$sec_settings = array_merge(
						$base_card_raw,
						array(
							'layout'                        => $layout,
							'query_source'                  => $q_source,
							'selected_products'             => $sec['selected_products'] ?? array(),
							'selected_product_refs'         => $sec['selected_product_refs'] ?? '',
							'include_categories'            => $sec['include_categories'] ?? array(),
							'exclude_categories'            => $sec['exclude_categories'] ?? array(),
							'include_tags'                  => $sec['include_tags'] ?? array(),
							'orderby'                       => $sec_orderby,
							'order'                         => $sec_order,
							'posts_per_page'                => ! empty( $sec['posts_per_page'] ) ? (int) $sec['posts_per_page'] : 8,
							'only_onsale'                   => $only_sale ? 'yes' : '',
							'only_featured'                 => $only_feat ? 'yes' : '',
							'stock_status'                  => (string) ( $sec['stock_status'] ?? 'woocommerce' ),
							'columns_desktop'               => $sec_cols_desktop,
							'slides_desktop'                => $sec_slides_desktop,
							'show_category_nav'             => $show_cat_nav ? 'yes' : '',
							'category_nav_style'            => $cat_style,
							'category_nav_orderby'          => (string) ( $s['category_nav_orderby'] ?? 'smart_user_pick' ),
							'category_nav_source'           => (string) ( $s['category_nav_source'] ?? 'best_subcategories' ),
							'category_nav_watches_first'    => self::is_yes( $s, 'category_nav_watches_first', true ) ? 'yes' : 'no',
							'category_nav_inject_sale'      => self::is_yes( $s, 'category_nav_inject_sale', true ) ? 'yes' : '',
							'category_nav_children'         => self::is_yes( $s, 'category_nav_children', true ) ? 'yes' : '',
							'category_nav_depth'            => isset( $s['category_nav_depth'] ) ? (int) $s['category_nav_depth'] : 1,
							'category_nav_max'              => isset( $s['category_nav_max'] ) ? (int) $s['category_nav_max'] : 10,
							'category_nav_hide_empty'       => self::is_yes( $s, 'category_nav_hide_empty', true ) ? 'yes' : '',
							'category_nav_show_all'         => self::is_yes( $s, 'category_nav_include_all', false ) ? 'yes' : 'no',
							'category_nav_show_count'       => self::is_yes( $s, 'category_nav_show_count', true ) ? 'yes' : '',
							'category_nav_show_image'       => self::is_yes( $s, 'category_nav_show_image', true ) ? 'yes' : '',
							'category_fallback_product_img' => self::is_yes( $s, 'category_fallback_product_img', true ) ? 'yes' : '',
							'category_nav_action'           => (string) ( $s['category_nav_action'] ?? 'ajax' ),
							'enforce_active_lang'           => self::is_yes( $s, 'enforce_active_lang', true ) ? 'yes' : '',
							'bestseller_fallback'           => (string) ( $s['bestseller_fallback'] ?? 'featured_then_latest' ),
							'qty_dock_mode'                 => 'glass',
						)
					);

					// Honor Dashboard AuraShop defaults safely while preserving explicit per-section layout, card skin, and clean eyebrow/rating toggles.
					$explicit_card = array(
						'showcase_style' => $sec_settings['showcase_style'] ?? 'archive',
						'show_category'  => self::is_yes( $s, 'show_category', false ) ? 'yes' : '',
						'show_rating'    => self::is_yes( $s, 'show_rating', false ) ? 'yes' : '',
					);
					$sec_settings['show_category'] = $explicit_card['show_category'];
					$sec_settings['show_rating']   = $explicit_card['show_rating'];
					if ( ! empty( $sec['slides_desktop'] ) && (float) $sec['slides_desktop'] > 0 ) {
						$explicit_card['slides_desktop'] = $sec_slides_desktop;
					}
					if ( ! empty( $sec['columns_desktop'] ) && (int) $sec['columns_desktop'] > 0 ) {
						$explicit_card['columns_desktop'] = $sec_cols_desktop;
					}
					$sec_settings = \WSP_Elementor_Product\Suites\AuraShop_Module::apply_dashboard_overrides( $sec_settings, 'showcase', $explicit_card );

					$query_settings = AuraShop_Showcase_Query::instance()->normalize_settings( $sec_settings );
					$card_settings  = AuraShop_Showcase_Renderer::normalize_card_settings( $sec_settings );
					$ajax_settings  = AuraShop_Showcase_Renderer::get_ajax_settings( $sec_settings );
					$ajax_json      = wp_json_encode( $ajax_settings );
					$ajax_signature = hash_hmac( 'sha256', $ajax_json, wp_salt( 'nonce' ) );
					$initial_cat    = AuraShop_Showcase_Renderer::instance()->resolve_initial_category_override( $sec_settings );
					$query          = AuraShop_Showcase_Query::instance()->query( $query_settings, $initial_cat );

					$style          = $card_settings['showcase_style'];
					$content_layout = AuraShop_Showcase_Renderer::resolve_content_layout( $style, isset( $s['content_layout'] ) ? $s['content_layout'] : 'auto' );
					$sec_uid        = $root_uid . '-sec-' . (int) $idx;
					$arrows_pos     = isset( $s['arrows_position'] ) ? (string) $s['arrows_position'] : 'smart_hover';
					$show_arrows    = 'carousel' === $layout && self::is_yes( $s, 'show_arrows', true );
					$is_peek_init   = ( 'carousel' === $layout ) && (
						abs( $sec_slides_desktop - round( $sec_slides_desktop ) ) > 0.04
						|| abs( $sec_slides_tablet - round( $sec_slides_tablet ) ) > 0.04
						|| abs( $sec_slides_mobile - round( $sec_slides_mobile ) ) > 0.04
					);
					$arrows_cls = 'smart_hover' === $arrows_pos
						? 'as-showcase-arrows-outside as-showcase-arrows-hover as-showcase-arrows-smart'
						: 'as-showcase-arrows-' . sanitize_html_class( $arrows_pos );

					$sc_classes = array(
						'as-archive-widget',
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
						$arrows_cls,
						'as-showcase-snap-' . sanitize_html_class( isset( $s['snap_align'] ) ? $s['snap_align'] : 'start' ),
						self::is_yes( $s, 'grid_auto', false ) ? 'as-showcase-grid-auto' : '',
						self::is_yes( $s, 'carousel_auto', false ) ? 'as-showcase-carousel-auto' : '',
						$is_peek_init ? 'as-showcase-has-peek' : '',
					);

					$config = array(
						'layout'       => $layout,
						'slides'       => array(
							'desktop' => max( 1, (float) $sec_slides_desktop ),
							'tablet'  => max( 1, (float) $sec_slides_tablet ),
							'mobile'  => max( 1, (float) $sec_slides_mobile ),
						),
						'autoSlides'   => self::is_yes( $s, 'carousel_auto', false ),
						'minCardWidth' => max( 120, (int) ( isset( $s['carousel_min_card_width'] ) ? $s['carousel_min_card_width'] : 250 ) ),
						'autoplay'     => self::is_yes( $s, 'autoplay', false ),
						'delay'        => max( 1000, (int) ( isset( $s['autoplay_delay'] ) ? $s['autoplay_delay'] : 4500 ) ),
						'pauseOnHover' => self::is_yes( $s, 'autoplay_pause', true ),
						'loop'         => self::is_yes( $s, 'carousel_loop', true ),
						'speed'        => max( 0, (int) ( isset( $s['scroll_speed'] ) ? $s['scroll_speed'] : 680 ) ),
						'step'         => isset( $s['slide_step'] ) && in_array( $s['slide_step'], array( 'smooth', 'item', 'page' ), true ) ? $s['slide_step'] : 'smooth',
						'center'       => isset( $s['snap_align'] ) && 'center' === $s['snap_align'],
						'freeScroll'   => isset( $s['scroll_snap'] ) && 'none' === $s['scroll_snap'],
						'snap'         => isset( $s['scroll_snap'] ) && in_array( $s['scroll_snap'], array( 'mandatory', 'proximity', 'none' ), true ) ? $s['scroll_snap'] : 'proximity',
						'drag'         => self::is_yes( $s, 'mouse_drag', true ),
						'keyboard'     => self::is_yes( $s, 'keyboard_nav', true ),
						'pagination'   => isset( $s['pagination_type'] ) ? $s['pagination_type'] : 'dots',
						'tilt'         => false,
						'tiltStrength' => 7,
						'lang'         => $lang,
					);

					$columns_tablet  = max( 1, (int) ( isset( $s['columns_tablet'] ) ? $s['columns_tablet'] : 2 ) );
					$columns_mobile  = max( 1, (int) ( isset( $s['columns_mobile'] ) ? $s['columns_mobile'] : 2 ) );
					$min_grid_width  = max( 120, (int) ( isset( $s['min_card_width'] ) ? $s['min_card_width'] : 240 ) );
					$css_number      = static function( $number ) {
						return rtrim( rtrim( number_format( (float) $number, 6, '.', '' ), '0' ), '.' );
					};
					$slide_formulas = array();
					foreach ( $config['slides'] as $device => $visible ) {
						$slide_formulas[ $device ] = 'calc(' . $css_number( 100 / $visible ) . '% - var(--as-sc-gap) + (var(--as-sc-gap) / ' . $css_number( $visible ) . '))';
					}
					$layout_vars = array(
						'--as-sc-cols-desktop:' . $sec_cols_desktop,
						'--as-sc-cols-tablet:' . $columns_tablet,
						'--as-sc-cols-mobile:' . $columns_mobile,
						'--as-sc-grid-min:' . $min_grid_width . 'px',
						'--as-sc-slide-desktop:' . $slide_formulas['desktop'],
						'--as-sc-slide-tablet:' . $slide_formulas['tablet'],
						'--as-sc-slide-mobile:' . $slide_formulas['mobile'],
						'--as-sc-auto-min:' . $config['minCardWidth'] . 'px',
					);
					$fallback_css  = \WSP_Elementor_Product\Suites\AuraShop_Module::get_scoped_fallback_style_tag( '#' . $sec_uid, $layout_vars );
					$h_tag         = isset( $sec['heading_tag'] ) && in_array( $sec['heading_tag'], array( 'h2', 'h3', 'h4', 'div' ), true ) ? $sec['heading_tag'] : 'h2';
					$is_smart_nav  = $show_arrows && 'smart_hover' === $arrows_pos;
					$edge_arrows   = $show_arrows && in_array( $arrows_pos, array( 'smart_hover', 'inside', 'outside', 'hover' ), true );
					$header_arrows = $show_arrows && in_array( $arrows_pos, array( 'smart_hover', 'header' ), true );
					$bottom_arrows = $show_arrows && in_array( $arrows_pos, array( 'bottom', 'bottom_split' ), true );
					$has_viewall   = ! empty( $link['url'] ) && '' !== $copy['link'];
					?>
					<section class="as-home-section as-home-section--<?php echo esc_attr( $tone ); ?> as-home-preset--<?php echo esc_attr( $preset ); ?>">
						<?php echo $fallback_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<div id="<?php echo esc_attr( $sec_uid ); ?>" class="<?php echo esc_attr( implode( ' ', array_filter( $sc_classes ) ) ); ?>" dir="<?php echo esc_attr( $dir ); ?>" data-as-showcase-widget data-as-showcase-settings="<?php echo esc_attr( $ajax_json ); ?>" data-as-showcase-signature="<?php echo esc_attr( $ajax_signature ); ?>" data-as-showcase-config="<?php echo esc_attr( wp_json_encode( $config ) ); ?>">
							<header class="as-home-section-head">
								<div class="as-home-heading-copy">
									<?php if ( '' !== $copy['eyebrow'] ) : ?>
										<span class="as-home-eyebrow"><?php echo esc_html( $copy['eyebrow'] ); ?></span>
									<?php endif; ?>
									<?php if ( '' !== $copy['title'] ) : ?>
										<<?php echo esc_attr( $h_tag ); ?> class="as-home-title"><?php echo esc_html( $copy['title'] ); ?></<?php echo esc_attr( $h_tag ); ?>>
									<?php endif; ?>
									<?php if ( '' !== $copy['subtitle'] ) : ?>
										<p class="as-home-subtitle"><?php echo esc_html( $copy['subtitle'] ); ?></p>
									<?php endif; ?>
								</div>
								<?php if ( $has_viewall || $header_arrows ) : ?>
								<div class="as-home-head-actions<?php echo $is_smart_nav ? ' as-home-head-actions--smart' : ''; ?>">
									<?php if ( $has_viewall ) : ?>
										<?php
										$rel = array();
										if ( ! empty( $link['is_external'] ) ) {
											$rel = array( 'noopener', 'noreferrer' );
										}
										if ( ! empty( $link['nofollow'] ) ) {
											$rel[] = 'nofollow';
										}
										?>
										<a class="as-home-viewall" href="<?php echo esc_url( $link['url'] ); ?>"<?php echo ! empty( $link['is_external'] ) ? ' target="_blank"' : ''; ?><?php echo ! empty( $rel ) ? ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : ''; ?>>
											<span><?php echo esc_html( $copy['link'] ); ?></span>
											<span class="as-home-viewall-arrow" aria-hidden="true"><svg width="11" height="11" style="width:11px;height:11px;min-width:11px;min-height:11px;max-width:11px;max-height:11px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="7" y1="17" x2="17" y2="7"/><polyline points="8 7 17 7 17 16"/></svg></span>
										</a>
									<?php endif; ?>
									<?php if ( $header_arrows ) : ?>
										<div class="as-home-nav-cluster as-home-header-nav<?php echo $is_smart_nav ? ' as-home-nav-mobile-only' : ''; ?>">
											<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-arrow-inline as-showcase-prev" data-as-showcase-prev aria-label="<?php echo esc_attr( self::label( 'previous' ) ); ?>">
												<svg width="14" height="14" style="width:14px;height:14px;min-width:14px;min-height:14px;max-width:14px;max-height:14px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
											</button>
											<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-arrow-inline as-showcase-next" data-as-showcase-next aria-label="<?php echo esc_attr( self::label( 'next' ) ); ?>">
												<svg width="14" height="14" style="width:14px;height:14px;min-width:14px;min-height:14px;max-width:14px;max-height:14px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
											</button>
										</div>
									<?php endif; ?>
								</div>
								<?php endif; ?>
							</header>

							<?php echo AuraShop_Showcase_Renderer::instance()->render_category_nav( $sec_settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

							<div class="as-showcase-shell">
								<div class="as-showcase-viewport" data-as-showcase-viewport>
									<div class="as-showcase-track" data-as-showcase-track role="list" aria-label="<?php echo esc_attr( $copy['title'] ? $copy['title'] : self::label( 'products' ) ); ?>" <?php echo self::is_yes( $s, 'keyboard_nav', true ) ? 'tabindex="0"' : ''; ?>>
										<?php if ( 'carousel' === $layout ) : ?>
										<script data-cfasync="false" data-no-optimize="1" data-no-defer="1">(function(s){try{var t=s.parentElement,r=t.closest('.as-showcase-widget'),c=JSON.parse(r.getAttribute('data-as-showcase-config')||'{}'),g=parseFloat(getComputedStyle(t).columnGap)||0,v=r.clientWidth||window.innerWidth,d=v<=480?'mobile':v<=900?'tablet':'desktop',n=c.autoSlides?Math.max(1,Math.floor(((t.clientWidth||v)+g)/(Math.max(120,Number(c.minCardWidth)||250)+g))):Number(c.slides&&c.slides[d])||1;n=Math.max(1,n);r.classList.toggle('as-showcase-has-peek',Math.abs(n-Math.round(n))>0.04);var w=t.clientWidth;if(!w)return;t.style.setProperty('--as-sc-slide-size',Math.max(80,(w-(n-1)*g)/n).toFixed(3)+'px');}catch(e){}})(document.currentScript);</script>
										<?php endif; ?>
										<?php echo AuraShop_Showcase_Renderer::instance()->render_cards( $query, $card_settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</div>
								</div>

								<?php if ( $edge_arrows ) : ?>
									<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-prev<?php echo $is_smart_nav ? ' as-showcase-arrow-desktop' : ''; ?>" data-as-showcase-prev aria-label="<?php echo esc_attr( self::label( 'previous' ) ); ?>">
										<svg width="15" height="15" style="width:15px;height:15px;min-width:15px;min-height:15px;max-width:15px;max-height:15px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
									</button>
									<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-next<?php echo $is_smart_nav ? ' as-showcase-arrow-desktop' : ''; ?>" data-as-showcase-next aria-label="<?php echo esc_attr( self::label( 'next' ) ); ?>">
										<svg width="15" height="15" style="width:15px;height:15px;min-width:15px;min-height:15px;max-width:15px;max-height:15px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
									</button>
								<?php endif; ?>
							</div>

							<?php
							$pagination_type = isset( $s['pagination_type'] ) ? $s['pagination_type'] : 'dots';
							if ( 'carousel' === $layout && ( 'none' !== $pagination_type || $bottom_arrows ) ) :
								$is_split_bar  = ( 'bottom_split' === $arrows_pos && $bottom_arrows );
								$is_ivory_dock = ( 'ivory' === $tone );
								?>
								<div class="as-showcase-controls<?php echo $is_split_bar ? ' as-home-controls-split' : ''; ?><?php echo $is_ivory_dock ? ' as-home-controls-ivory-dock' : ''; ?>">
									<?php if ( $bottom_arrows && ! $is_split_bar ) : ?>
										<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-arrow-inline as-showcase-prev" data-as-showcase-prev aria-label="<?php echo esc_attr( self::label( 'previous' ) ); ?>">
											<svg width="14" height="14" style="width:14px;height:14px;min-width:14px;min-height:14px;max-width:14px;max-height:14px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
										</button>
									<?php endif; ?>

									<div class="as-home-pagination-slot">
										<?php if ( 'dots' === $pagination_type ) : ?>
											<div class="as-showcase-dots" data-as-showcase-pagination aria-label="<?php echo esc_attr( $copy['title'] ); ?>"></div>
										<?php elseif ( 'progress' === $pagination_type ) : ?>
											<div class="as-showcase-progress"><span class="as-showcase-progress-fill" data-as-showcase-progress></span></div>
										<?php elseif ( 'fraction' === $pagination_type ) : ?>
											<div class="as-showcase-fraction" data-as-showcase-fraction>1 / 1</div>
										<?php endif; ?>
									</div>

									<?php if ( $is_split_bar ) : ?>
										<div class="as-home-nav-cluster">
											<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-arrow-inline as-showcase-prev" data-as-showcase-prev aria-label="<?php echo esc_attr( self::label( 'previous' ) ); ?>">
												<svg width="14" height="14" style="width:14px;height:14px;min-width:14px;min-height:14px;max-width:14px;max-height:14px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="15 18 9 12 15 6"/></svg>
											</button>
											<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-arrow-inline as-showcase-next" data-as-showcase-next aria-label="<?php echo esc_attr( self::label( 'next' ) ); ?>">
												<svg width="14" height="14" style="width:14px;height:14px;min-width:14px;min-height:14px;max-width:14px;max-height:14px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
											</button>
										</div>
									<?php elseif ( $bottom_arrows ) : ?>
										<button type="button" class="as-btn-reset as-showcase-arrow as-showcase-arrow-inline as-showcase-next" data-as-showcase-next aria-label="<?php echo esc_attr( self::label( 'next' ) ); ?>">
											<svg width="14" height="14" style="width:14px;height:14px;min-width:14px;min-height:14px;max-width:14px;max-height:14px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.55" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="9 18 15 12 9 6"/></svg>
										</button>
									<?php endif; ?>
								</div>
							<?php endif; ?>

							<div class="as-showcase-sr-only" aria-live="polite" data-as-showcase-status></div>
						</div>
					</section>
					<?php
					$active_idx++;
				endforeach;
				?>
			</div>
			<?php
			echo ob_get_clean();
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			if ( class_exists( '\WSP_Elementor_Product\Plugin' ) ) {
				\WSP_Elementor_Product\Plugin::record_diagnostic_error( $e, 'aurashop_home_collections::render' );
				if ( \WSP_Elementor_Product\Plugin::can_show_admin_diagnostic() ) {
					echo \WSP_Elementor_Product\Plugin::render_admin_diagnostic_box( $e, 'aurashop_home_collections::render' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		} finally {
			if ( $prev_post instanceof \WP_Post ) {
				$GLOBALS['post'] = $prev_post;
				setup_postdata( $prev_post );
			} else {
				wp_reset_postdata();
			}
		}
	}
}
