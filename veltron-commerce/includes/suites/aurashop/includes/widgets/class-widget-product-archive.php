<?php
/**
 * Elementor Widget 2: AuraShop Complete Luxury Product Archive v3.0.
 *
 * Features:
 * - Two Elevated Luxury Card Designs:
 *   1. `likadeo_minimal`: Atelier Boutique Showcase (Upgraded Likadeo.com Jewelry & Watch Luxury Frame)
 *   2. `modern_editorial`: Prestige Framed Gallery with Persistent Price + Action Footer
 * - Smart White-Background Photo Studio Blend (`mix-blend-mode: multiply` + Ivory/Alabaster/Pure-White Stage)
 * - Smart Variation Photo Swatches with Live Card Hover Image Swap
 * - Synchronized Toolbar with Zero Duplicate Filter Buttons!
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Elementor\Widget_Base;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;

class AuraShop_Widget_Product_Archive extends Widget_Base {

	public function get_name() {
		return 'aurashop_product_archive';
	}

	public function get_title() {
		return AuraShop_I18n::t( 'archive_widget_title' );
	}

	public function get_icon() {
		return 'eicon-products-archive';
	}

	public function get_categories() {
		$cats = array( 'aurashop-suite', 'woocommerce-elements-archive', 'general' );
		return class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' )
			? \WSP_Elementor_Product\Suites\AuraShop_Module::filter_widget_categories( $cats )
			: $cats;
	}

	public function get_keywords() {
		return array( 'archive', 'shop', 'products', 'grid', 'woocommerce', 'woodmart', 'likadeo', 'aurashop', 'آرشیو', 'فروشگاه', 'محصولات' );
	}

	public function get_style_depends() {
		return array( 'aurashop-frontend' );
	}

	public function get_script_depends() {
		return array( 'aurashop-frontend' );
	}

	protected function register_controls() {

		/* -------------------------------------------------------
		 * SECTION 1: Design & Grid Layout (2 Luxury Designs)
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_layout',
			array(
				'label' => __( 'Card Design & Grid Layout', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'card_design',
			array(
				'label'   => __( 'Product Card Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'           => __( '— Follow Veltron Dashboard Preset —', 'wsp-elementor-product' ),
					'likadeo_minimal'   => __( 'Simple — Atelier Minimal (Luxury Frame + Hover CTA)', 'wsp-elementor-product' ),
					'chic_boutique'     => __( 'Chic — Parisian Boutique (Soft Shadow + Floating Quick-Buy)', 'wsp-elementor-product' ),
					'jewelry_crown'     => __( 'High-Luxury — Jewelry Crown (Fine Gold Hairline + Sheen)', 'wsp-elementor-product' ),
					'obsidian_atelier'  => __( 'Vault Dark — Obsidian Diamond Atelier (Black & Champagne)', 'wsp-elementor-product' ),
					'glass_modern'      => __( 'Modern — Frosted Glass Showcase (Contemporary Luxury)', 'wsp-elementor-product' ),
					'modern_editorial'  => __( 'Editorial — Architectural Prestige (Persistent Footer Bar)', 'wsp-elementor-product' ),
					'perfume_atelier'   => __( 'Fragrance — Perfume Atelier (Olfactive Pills + Flacon 4:5)', 'wsp-elementor-product' ),
					'grocery_fresh'     => __( 'Market — Fresh Grocery (Quick +/- Stepper + Dietary Pills)', 'wsp-elementor-product' ),
					'restaurant_bistro' => __( 'Bistro — Restaurant & Cafe (Appetizing Frame + Order CTA)', 'wsp-elementor-product' ),
					'menu_row'          => __( 'Menu Row — Bistro Digital Horizontal List', 'wsp-elementor-product' ),
					'custom_template'   => __( 'Custom Elementor Loop Card Template (100% Visual Builder)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'card_hover_effect',
			array(
				'label'   => __( 'Card Hover Animation', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'           => __( 'Auto (Matched to Card Preset)', 'wsp-elementor-product' ),
					'glint_sweep'    => __( 'Couture Gold Sheen Sweep + Lift', 'wsp-elementor-product' ),
					'lift_gold'      => __( 'Soft Lift + Gold Hairline Border', 'wsp-elementor-product' ),
					'elevate_shadow' => __( 'Deep Floating Shadow', 'wsp-elementor-product' ),
					'subtle_border'  => __( 'Minimal Crisp Border Highlight', 'wsp-elementor-product' ),
					'zoom_soft'      => __( 'Gentle Card Scale', 'wsp-elementor-product' ),
					'none'           => __( 'None (Static)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'card_align',
			array(
				'label'   => __( 'Card Content Alignment', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => __( 'Auto (Matched to Card Preset)', 'wsp-elementor-product' ),
					'start'  => __( 'Start (Editorial Left / RTL Right)', 'wsp-elementor-product' ),
					'center' => __( 'Centered (Boutique Showcase)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'cta_style',
			array(
				'label'   => __( 'Add-to-Cart Button Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'             => __( 'Auto (Matched to Card Preset)', 'wsp-elementor-product' ),
					'solid_accent'     => __( 'Solid Brand Accent', 'wsp-elementor-product' ),
					'gold_foil'        => __( 'Brushed Gold Gradient + High Contrast', 'wsp-elementor-product' ),
					'outline_hairline' => __( 'Hairline Luxury Outline', 'wsp-elementor-product' ),
					'pill_glass'       => __( 'Frosted Pill Capsule', 'wsp-elementor-product' ),
					'icon_circle'      => __( 'Compact Atelier Circle Icon', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'badge_style',
			array(
				'label'   => __( 'Discount & New Badge Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'            => __( 'Auto (Matched to Card Preset)', 'wsp-elementor-product' ),
					'gold_crest'      => __( 'Luxury Gold Crest Tag', 'wsp-elementor-product' ),
					'minimal_outline' => __( 'Minimal Hairline Outline', 'wsp-elementor-product' ),
					'pill'            => __( 'Soft Modern Pill', 'wsp-elementor-product' ),
					'sharp_ribbon'    => __( 'Architectural Sharp Ribbon', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'custom_template_id',
			array(
				'label'       => __( 'Select Elementor Loop Card Template', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => '',
				'options'     => self::get_loop_template_options(),
				'condition'   => array( 'card_design' => 'custom_template' ),
				'description' => __( 'Build any custom card using Loop Builder widgets in Templates -> Saved Templates (or the Store Setup Wizard) and select it here.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'custom_template_hint',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<div style="padding:10px 12px;border-radius:8px;background:#faf8f4;border:1px solid #e6dcc8;font-size:12px;line-height:1.5;color:#181715;">' . esc_html__( 'Tip: If no loop template appears above, create one under Templates -> Saved Templates using Veltron Loop Builder widgets, or run the Store Setup Wizard with "Create Starter Loop Template" checked.', 'wsp-elementor-product' ) . '</div>',
				'condition'       => array( 'card_design' => 'custom_template', 'custom_template_id' => '' ),
			)
		);

		$this->add_control(
			'simple_qty_stepper',
			array(
				'label'        => __( 'Show + / - Quantity Stepper on Cards', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'When enabled, cards show a compact inline +/- quantity selector beside Add to Cart (on simple products and after choosing a variation).', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'show_domain_pills',
			array(
				'label'        => __( 'Smart Industry Pills (Dietary, Spice/Calories, Olfactive Notes)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'columns_desktop',
			array(
				'label'   => __( 'Desktop Columns', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '4',
				'options' => array(
					'2' => __( '2 Columns (Large Gallery)', 'wsp-elementor-product' ),
					'3' => __( '3 Columns (Boutique Standard)', 'wsp-elementor-product' ),
					'4' => __( '4 Columns (Recommended)', 'wsp-elementor-product' ),
					'5' => __( '5 Columns', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'columns_tablet',
			array(
				'label'   => __( 'Tablet Columns', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '3',
				'options' => array(
					'2' => __( '2 Columns', 'wsp-elementor-product' ),
					'3' => __( '3 Columns', 'wsp-elementor-product' ),
					'4' => __( '4 Columns', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'columns_mobile',
			array(
				'label'   => __( 'Mobile Columns', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '2',
				'options' => array(
					'1' => __( '1 Column', 'wsp-elementor-product' ),
					'2' => __( '2 Columns (Recommended)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'per_page',
			array(
				'label'   => __( 'Products Per Page', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 12,
				'min'     => 2,
				'max'     => 60,
			)
		);

		$this->add_control(
			'image_ratio',
			array(
				'label'   => __( 'Product Image Aspect Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1/1',
				'options' => array(
					'1/1' => __( '1:1 Square (Jewelry & Watches)', 'wsp-elementor-product' ),
					'4/5' => __( '4:5 Portrait (Boutique & Fashion)', 'wsp-elementor-product' ),
					'3/4' => __( '3:4 Tall Gallery', 'wsp-elementor-product' ),
					'4/3' => __( '4:3 Landscape', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'image_fit',
			array(
				'label'   => __( 'Image Fit Inside Stage', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'contain',
				'options' => array(
					'contain' => __( 'Contain Full Product (Ideal for Jewelry & Watches)', 'wsp-elementor-product' ),
					'cover'   => __( 'Cover Full Frame (Ideal for Fashion & Lifestyle)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'white_bg_blend',
			array(
				'label'        => __( 'Smart Studio White-Background Blend', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'On', 'wsp-elementor-product' ),
				'label_off'    => __( 'Off', 'wsp-elementor-product' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Seamlessly blends white studio backgrounds into the card stage without rectangular edges.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'stage_tone',
			array(
				'label'   => __( 'Image Stage Backdrop', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'pure_white',
				'options' => array(
					'pure_white'         => __( 'Pure Studio White (Seamless)', 'wsp-elementor-product' ),
					'transparent'        => __( 'Transparent (Match Card Background)', 'wsp-elementor-product' ),
					'ivory'              => __( 'Warm Atelier Ivory', 'wsp-elementor-product' ),
					'champagne_glow'     => __( 'Champagne Atelier Glow', 'wsp-elementor-product' ),
					'alabaster'          => __( 'Soft Silver Alabaster', 'wsp-elementor-product' ),
					'obsidian_spotlight' => __( 'Obsidian Velvet Spotlight (Dark)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 2: Query Source
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_query',
			array(
				'label' => __( 'Product Query & Source', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'query_source',
			array(
				'label'   => __( 'Query Source', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'current_query',
				'options' => array(
					'current_query' => __( 'Auto-Detect Current Context (Shop / Category / Brand / Search)', 'wsp-elementor-product' ),
					'custom'        => __( 'Custom Manual Query (Landing Pages & Home)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'include_cats_csv',
			array(
				'label'       => __( 'Category Slugs (Comma-Separated)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'rings,necklaces,watches',
				'condition'   => array( 'query_source' => 'custom' ),
			)
		);

		$this->add_control(
			'only_onsale',
			array(
				'label'        => __( 'On-Sale Products Only', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'query_source' => 'custom' ),
			)
		);

		$this->add_control(
			'only_featured',
			array(
				'label'        => __( 'Featured Products Only', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'condition'    => array( 'query_source' => 'custom' ),
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => __( 'Default Sorting', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '',
				'options' => array(
					''           => __( 'WooCommerce Default', 'wsp-elementor-product' ),
					'date'       => __( 'Newest Arrivals', 'wsp-elementor-product' ),
					'popularity' => __( 'Popularity (Best Selling)', 'wsp-elementor-product' ),
					'rating'     => __( 'Top Rated', 'wsp-elementor-product' ),
					'price'      => __( 'Price: Low to High', 'wsp-elementor-product' ),
					'price-desc' => __( 'Price: High to Low', 'wsp-elementor-product' ),
				),
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 3: Shop Header, Subcategories & Toolbar
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_toolbar',
			array(
				'label' => __( 'Subcategories & Archive Toolbar', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_subcategories',
			array(
				'label'        => __( 'Show Subcategory Cards Bar', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'subcategories_mode',
			array(
				'label'     => __( 'Subcategories Display Mode', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'children_only',
				'options'   => array(
					'children_only' => __( 'Smart — Category Pages Only (Prevents Duplicate Header Menu)', 'wsp-elementor-product' ),
					'always'        => __( 'Always (Include Top Categories on Main Shop Page)', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_subcategories' => 'yes' ),
			)
		);

		$this->add_control(
			'show_toolbar',
			array(
				'label'        => __( 'Show Archive Top Toolbar', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_active_chips',
			array(
				'label'        => __( 'Show Active Filter Chips Above Grid', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_filter_toggle',
			array(
				'label'        => __( 'Filter Drawer Trigger Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_toolbar' => 'yes' ),
			)
		);

		$this->add_control(
			'show_per_page',
			array(
				'label'        => __( 'Products-Per-Page Selector', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_toolbar' => 'yes' ),
			)
		);

		$this->add_control(
			'per_page_options',
			array(
				'label'     => __( 'Per-Page Options', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '9,12,18,24',
				'condition' => array(
					'show_toolbar'  => 'yes',
					'show_per_page' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_grid_switcher',
			array(
				'label'        => __( 'Live Grid Column Switcher (2 / 3 / 4)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_toolbar' => 'yes' ),
			)
		);

		$this->add_control(
			'show_result_count',
			array(
				'label'        => __( 'Result Counter', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_toolbar' => 'yes' ),
			)
		);

		$this->add_control(
			'show_ordering',
			array(
				'label'        => __( 'AJAX Sorting Dropdown', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_toolbar' => 'yes' ),
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 4: Product Card Elements & Actions
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_card_elements',
			array(
				'label' => __( 'Card Elements, Swatches & Actions', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'hover_second_image',
			array(
				'label'        => __( 'Swap to Secondary Gallery Image on Hover', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_badges',
			array(
				'label'        => __( 'Show Product Badges (Sale %, New, Featured)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'new_days_threshold',
			array(
				'label'     => __( '"New" Badge Window (Days)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 30,
				'min'       => 0,
				'max'       => 365,
				'condition' => array( 'show_badges' => 'yes' ),
			)
		);

		$this->add_control(
			'show_category',
			array(
				'label'        => __( 'Show Category Above Title', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_brand',
			array(
				'label'        => __( 'Show Brand Above Title', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_sku',
			array(
				'label'        => __( 'Show Product Reference / SKU (e.g. REF. 18K-04)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_stock_label',
			array(
				'label'        => __( 'Show Availability / Limited Stock Label', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'swatch_style',
			array(
				'label'   => __( 'Swatch Shape Override', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'    => __( 'Auto (Matched to Card Preset)', 'wsp-elementor-product' ),
					'rounded' => __( 'Soft Rounded Square', 'wsp-elementor-product' ),
					'circle'  => __( 'Luxury Circle Dots', 'wsp-elementor-product' ),
					'pill'    => __( 'Slim Boutique Pills', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'title_lines',
			array(
				'label'   => __( 'Product Title Line Limit', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '2',
				'options' => array(
					'1' => __( '1 Line (Ultra Minimal)', 'wsp-elementor-product' ),
					'2' => __( '2 Lines (Balanced Grid)', 'wsp-elementor-product' ),
					'3' => __( '3 Lines', 'wsp-elementor-product' ),
					'0' => __( 'Full Unclipped Title', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'show_swatches',
			array(
				'label'        => __( 'Show Variation Swatches on Card', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'swatch_display_mode',
			array(
				'label'     => __( 'Swatch Display Mode', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'both',
				'options'   => array(
					'both'       => __( 'Both Image/Color & Size Swatches', 'wsp-elementor-product' ),
					'image_only' => __( 'Image / Color Swatches Only (Fallback to Size)', 'wsp-elementor-product' ),
					'size_only'  => __( 'Size / Text Swatches Only', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_swatches' => 'yes' ),
			)
		);

		$this->add_control(
			'max_swatches',
			array(
				'label'       => __( 'Visible Swatches Count (+N Overflow)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'default'     => 4,
				'min'         => 1,
				'max'         => 15,
				'description' => __( 'Maximum visible swatches per card before displaying +N.', 'wsp-elementor-product' ),
				'condition'   => array( 'show_swatches' => 'yes' ),
			)
		);

		$this->add_control(
			'variable_price_from',
			array(
				'label'        => __( 'Show "From ..." Prefix on Variable Price Ranges', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_rating',
			array(
				'label'        => __( 'Show Star Rating', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => __( 'Show Short Excerpt', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_quick_view',
			array(
				'label'        => __( 'Quick View Popup Trigger', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_wishlist',
			array(
				'label'        => __( 'Wishlist Toggle Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_compare',
			array(
				'label'        => __( 'Compare Toggle Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_add_to_cart',
			array(
				'label'        => __( 'AJAX Add-to-Cart & Variant Purchase', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 5: Pagination Mode
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_pagination',
			array(
				'label' => __( 'Pagination', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'pagination_type',
			array(
				'label'   => __( 'Pagination Type', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'numbers',
				'options' => array(
					'numbers'   => __( 'AJAX Page Numbers (1, 2, 3...)', 'wsp-elementor-product' ),
					'load_more' => __( 'AJAX Load More Button', 'wsp-elementor-product' ),
					'infinite'  => __( 'Infinite Scroll', 'wsp-elementor-product' ),
					'none'      => __( 'None', 'wsp-elementor-product' ),
				),
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 6: Style Controls
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_style',
			array(
				'label' => __( 'Grid, Card Surfaces, Colors & Typography', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'grid_gap_col',
			array(
				'label'      => __( 'Columns Horizontal Gap', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 48 ) ),
				'default'    => array( 'size' => 22, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .as-products-grid' => 'column-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'grid_gap_row',
			array(
				'label'      => __( 'Rows Vertical Gap', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 12, 'max' => 64 ) ),
				'default'    => array( 'size' => 28, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .as-products-grid' => 'row-gap: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'media_bg',
			array(
				'label'     => __( 'Image Stage Custom Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-stage-bg: {{VALUE}};',
					'{{WRAPPER}} .as-archive-widget .as-card-media' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_radius',
			array(
				'label'      => __( 'Card & Media Corner Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 28 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-card-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Primary Accent & CTA Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_text_color',
			array(
				'label'     => __( 'CTA Button Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-btn-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'gold_color',
			array(
				'label'     => __( 'Secondary Gold / Luxury Hairline Accent', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-gold: {{VALUE}}; --as-gold-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_bg_color',
			array(
				'label'     => __( 'Card Surface Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-surface: {{VALUE}}; --as-card-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_border_color',
			array(
				'label'     => __( 'Card Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_hover_border_color',
			array(
				'label'     => __( 'Card Hover Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-card-hover-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_title_color',
			array(
				'label'     => __( 'Product Title Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_price_color',
			array(
				'label'     => __( 'Price Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-price-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_muted_color',
			array(
				'label'     => __( 'Category / SKU / Muted Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-text-muted: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'toolbar_bg',
			array(
				'label'     => __( 'Archive Toolbar Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'separator' => 'before',
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-toolbar-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'badge_bg_color',
			array(
				'label'     => __( 'Badge Background Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-badge-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'badge_text_color',
			array(
				'label'     => __( 'Badge Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-badge-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_shadow',
			array(
				'label'   => __( 'Card Elevation Shadow', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'         => __( 'Auto (Matched to Card Preset)', 'wsp-elementor-product' ),
					'none'         => __( 'Flat (No Shadow)', 'wsp-elementor-product' ),
					'whisper'      => __( 'Whisper Soft Glow', 'wsp-elementor-product' ),
					'boutique'     => __( 'Boutique Elevated Shadow', 'wsp-elementor-product' ),
					'atelier_deep' => __( 'Deep Luxury Studio Shadow', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_responsive_control(
			'card_padding',
			array(
				'label'      => __( 'Card Inner Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 32 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-card-pad: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'image_padding',
			array(
				'label'      => __( 'Image Stage Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 36 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .as-archive-widget .as-card-img-link' => 'padding: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'cta_radius',
			array(
				'label'      => __( 'CTA Button Roundness', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 50 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .as-archive-widget' => '--as-cta-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typo',
				'label'    => __( 'Product Title Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .as-card-title',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'price_typo',
				'label'    => __( 'Product Price Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .as-card-price',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'eyebrow_typo',
				'label'    => __( 'Category / Brand Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .as-card-eyebrow, {{WRAPPER}} .as-card-sku',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'cta_typo',
				'label'    => __( 'Add-to-Cart Button Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .as-card-atc-btn, {{WRAPPER}} .as-ed-atc-btn',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Fetch available Elementor library templates for custom Loop Card selection.
	 * Prioritizes Veltron Loop Card templates while keeping all library templates selectable.
	 *
	 * @return array<string, string>
	 */
	private static function get_loop_template_options() {
		if ( class_exists( '\WSP_Elementor_Product\Loop_Card_Helper' ) && method_exists( '\WSP_Elementor_Product\Loop_Card_Helper', 'get_loop_templates_options' ) ) {
			return \WSP_Elementor_Product\Loop_Card_Helper::get_loop_templates_options();
		}
		$opts  = array( '' => __( '— Select Template —', 'wsp-elementor-product' ) );
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 60,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		foreach ( $posts as $p ) {
			$opts[ (string) $p->ID ] = $p->post_title ? $p->post_title : ( '#' . $p->ID );
		}
		return $opts;
	}

	private function extract_normalized_settings( $s ) {
		$cats = array();
		if ( ! empty( $s['include_cats_csv'] ) ) {
			$cats = array_filter( array_map( 'sanitize_title', explode( ',', (string) $s['include_cats_csv'] ) ) );
		}

		$raw = array(
			'card_design'        => isset( $s['card_design'] ) && 'inherit' !== $s['card_design'] ? $s['card_design'] : 'likadeo_minimal',
			'custom_template_id' => isset( $s['custom_template_id'] ) ? (int) $s['custom_template_id'] : 0,
			'card_hover_effect'  => isset( $s['card_hover_effect'] ) ? $s['card_hover_effect'] : 'auto',
			'card_align'         => isset( $s['card_align'] ) ? $s['card_align'] : 'auto',
			'cta_style'          => isset( $s['cta_style'] ) ? $s['cta_style'] : 'auto',
			'badge_style'        => isset( $s['badge_style'] ) ? $s['badge_style'] : 'auto',
			'card_shadow'        => isset( $s['card_shadow'] ) ? $s['card_shadow'] : 'auto',
			'swatch_style'       => isset( $s['swatch_style'] ) ? $s['swatch_style'] : 'auto',
			'show_sku'           => isset( $s['show_sku'] ) && 'yes' === $s['show_sku'],
			'show_stock_label'   => isset( $s['show_stock_label'] ) && 'yes' === $s['show_stock_label'],
			'title_lines'        => isset( $s['title_lines'] ) ? (int) $s['title_lines'] : 2,
			'simple_qty_stepper' => isset( $s['simple_qty_stepper'] ) && 'yes' === $s['simple_qty_stepper'],
			'show_domain_pills'  => isset( $s['show_domain_pills'] ) && 'yes' === $s['show_domain_pills'],
			'query_source'       => isset( $s['query_source'] ) ? $s['query_source'] : 'current_query',
			'include_cats'       => $cats,
			'only_onsale'        => isset( $s['only_onsale'] ) && 'yes' === $s['only_onsale'],
			'only_featured'      => isset( $s['only_featured'] ) && 'yes' === $s['only_featured'],
			'per_page'           => isset( $s['per_page'] ) ? (int) $s['per_page'] : 12,
			'columns_desktop'    => isset( $s['columns_desktop'] ) ? (int) $s['columns_desktop'] : 4,
			'columns_tablet'     => isset( $s['columns_tablet'] ) ? (int) $s['columns_tablet'] : 3,
			'columns_mobile'     => isset( $s['columns_mobile'] ) ? (int) $s['columns_mobile'] : 2,
			'orderby'            => isset( $s['orderby'] ) ? $s['orderby'] : '',
			'image_ratio'        => isset( $s['image_ratio'] ) ? $s['image_ratio'] : '1/1',
			'image_fit'          => isset( $s['image_fit'] ) ? $s['image_fit'] : 'contain',
			'white_bg_blend'     => ! isset( $s['white_bg_blend'] ) || 'yes' === $s['white_bg_blend'],
			'stage_tone'         => isset( $s['stage_tone'] ) ? $s['stage_tone'] : 'pure_white',
			'hover_second_image' => ! isset( $s['hover_second_image'] ) || 'yes' === $s['hover_second_image'],
			'show_subcategories' => ! isset( $s['show_subcategories'] ) || 'yes' === $s['show_subcategories'],
			'subcategories_mode' => isset( $s['subcategories_mode'] ) ? $s['subcategories_mode'] : 'children_only',
			'show_toolbar'       => ! isset( $s['show_toolbar'] ) || 'yes' === $s['show_toolbar'],
			'show_active_chips'  => ! isset( $s['show_active_chips'] ) || 'yes' === $s['show_active_chips'],
			'show_per_page'      => ! isset( $s['show_per_page'] ) || 'yes' === $s['show_per_page'],
			'per_page_options'   => isset( $s['per_page_options'] ) ? $s['per_page_options'] : '9,12,18,24',
			'show_grid_switcher' => ! isset( $s['show_grid_switcher'] ) || 'yes' === $s['show_grid_switcher'],
			'show_filter_toggle' => ! isset( $s['show_filter_toggle'] ) || 'yes' === $s['show_filter_toggle'],
			'show_result_count'  => ! isset( $s['show_result_count'] ) || 'yes' === $s['show_result_count'],
			'show_ordering'      => ! isset( $s['show_ordering'] ) || 'yes' === $s['show_ordering'],
			'show_badges'        => ! isset( $s['show_badges'] ) || 'yes' === $s['show_badges'],
			'new_days_threshold' => isset( $s['new_days_threshold'] ) ? (int) $s['new_days_threshold'] : 30,
			'show_category'      => ! isset( $s['show_category'] ) || 'yes' === $s['show_category'],
			'show_brand'         => isset( $s['show_brand'] ) && 'yes' === $s['show_brand'],
			'show_rating'        => ! isset( $s['show_rating'] ) || 'yes' === $s['show_rating'],
			'show_excerpt'       => isset( $s['show_excerpt'] ) && 'yes' === $s['show_excerpt'],
			'show_swatches'       => ! isset( $s['show_swatches'] ) || 'yes' === $s['show_swatches'],
			'swatch_display_mode' => isset( $s['swatch_display_mode'] ) ? $s['swatch_display_mode'] : 'both',
			'max_swatches'        => isset( $s['max_swatches'] ) ? (int) $s['max_swatches'] : 4,
			'variable_price_from' => ! isset( $s['variable_price_from'] ) || 'yes' === $s['variable_price_from'],
			'show_quick_view'     => ! isset( $s['show_quick_view'] ) || 'yes' === $s['show_quick_view'],
			'show_wishlist'      => ! isset( $s['show_wishlist'] ) || 'yes' === $s['show_wishlist'],
			'show_compare'       => ! isset( $s['show_compare'] ) || 'yes' === $s['show_compare'],
			'show_add_to_cart'   => ! isset( $s['show_add_to_cart'] ) || 'yes' === $s['show_add_to_cart'],
			'pagination_type'    => isset( $s['pagination_type'] ) ? $s['pagination_type'] : 'numbers',
		);

		return AuraShop_Card_Renderer::instance()->normalize_settings( $raw );
	}

	protected function render() {
		if ( class_exists( '\WSP_Elementor_Product\Admin_Hub' ) && ( ! \WSP_Elementor_Product\Admin_Hub::is_feature_enabled( 'aurashop_suite' ) || ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'aurashop_product_archive' ) ) ) {
			return;
		}
		\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->mark_assets_active();

		$ob_level  = ob_get_level();
		$prev_post = isset( $GLOBALS['post'] ) ? $GLOBALS['post'] : null;
		ob_start();
		try {
			$s            = $this->get_settings_for_display();
			$raw_data     = method_exists( $this, 'get_raw_data' ) ? $this->get_raw_data() : array();
			$explicit_raw = is_array( $raw_data['settings'] ?? null ) ? $raw_data['settings'] : array();
			$s            = \WSP_Elementor_Product\Suites\AuraShop_Module::apply_dashboard_overrides( is_array( $s ) ? $s : array(), 'archive', $explicit_raw );
			$settings     = $this->extract_normalized_settings( $s );
			$widget_id    = $this->get_id();
			$i18n         = AuraShop_I18n::instance();
			$engine       = AuraShop_Query_Engine::instance();
			$renderer     = AuraShop_Card_Renderer::instance();

			$context = $engine->detect_page_context();
			$filters = $engine->parse_filters_from_request( $_GET );

			$query_args = $engine->build_product_query_args( $context, $filters, $settings );
			$query      = new WP_Query( $query_args );

			$active_cols  = ! empty( $filters['per_row'] ) ? (int) $filters['per_row'] : (int) $settings['columns_desktop'];
			$active_chips = array();
			if ( ! empty( $settings['show_active_chips'] ) && $engine->has_any_filter_active( $filters ) ) {
				$facets       = $engine->build_smart_facets( $context, $filters );
				$active_chips = isset( $facets['active_chips'] ) ? $facets['active_chips'] : array();
			}
			$dir         = $i18n->is_rtl() ? 'rtl' : 'ltr';
			$col_vars    = array(
				'--as-cols-desktop:' . (int) $active_cols,
				'--as-cols-tablet:' . (int) $settings['columns_tablet'],
				'--as-cols-mobile:' . (int) $settings['columns_mobile'],
			);
			$fallback_css = \WSP_Elementor_Product\Suites\AuraShop_Module::get_scoped_fallback_style_tag(
				'[data-as-archive-widget="' . sanitize_html_class( $widget_id ) . '"]',
				$col_vars
			);
			?>
		<?php echo $fallback_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="as-archive-widget as-archive-<?php echo esc_attr( $settings['card_design'] ); ?>"
			dir="<?php echo esc_attr( $dir ); ?>"
			data-as-archive-widget="<?php echo esc_attr( $widget_id ); ?>"
			data-as-endpoint="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-as-rest="<?php echo esc_url( esc_url_raw( rest_url( 'aurashop/v1/' ) ) ); ?>"
			data-as-nonce="<?php echo esc_attr( wp_create_nonce( 'aurashop_nonce' ) ); ?>"
			data-as-context="<?php echo esc_attr( wp_json_encode( $context ) ); ?>"
			data-as-archive-settings="<?php echo esc_attr( wp_json_encode( $settings ) ); ?>">

			<div class="as-filter-progress-bar" aria-hidden="true"><span></span></div>
			<div class="as-filter-error-banner" data-as-archive-error hidden role="alert"></div>

			<?php
			if ( 'custom_template' === $settings['card_design'] && empty( $settings['custom_template_id'] ) && class_exists( '\WSP_Elementor_Product\Plugin' ) && \WSP_Elementor_Product\Plugin::is_elementor_editor() ) :
				?>
				<div class="wsp-editor-notice" style="margin-bottom:14px;padding:11px 15px;border-radius:10px;background:#faf8f4;border:1px solid #d4bc8c;color:#181715;font-size:12.5px;line-height:1.5;">
					<strong><?php esc_html_e( 'Custom Elementor Loop Card selected:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Please select a Loop Card template under Content -> Card Design -> Select Elementor Loop Card Template (or create one in Templates -> Saved Templates). Previewing with Atelier Minimal fallback.', 'wsp-elementor-product' ); ?>
				</div>
				<?php
			endif;

			echo $renderer->render_subcategories_bar( $context, $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			?>

			<div data-as-toolbar-slot>
				<?php echo $renderer->render_toolbar( $query, $filters, $settings, $context ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>

			<?php if ( ! empty( $settings['show_active_chips'] ) ) : ?>
				<div data-as-chips-slot>
					<?php echo $renderer->render_active_chips_bar( $active_chips ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			<?php endif; ?>

			<div class="as-grid-stage">
				<div class="as-loading-overlay" aria-hidden="true">
					<span class="as-luxury-spinner"></span>
				</div>

				<div class="as-products-grid" data-as-grid>
					<?php echo $renderer->render_products_grid_items( $query, $settings ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				</div>
			</div>

			<div data-as-pagination-slot>
				<?php echo $renderer->render_pagination( $query, $settings, max( 1, (int) $query->get( 'paged' ) ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>

		</div>
		<?php
			echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			if ( class_exists( '\WSP_Elementor_Product\Plugin' ) ) {
				\WSP_Elementor_Product\Plugin::record_diagnostic_error( $e, 'aurashop_product_archive::render' );
				if ( \WSP_Elementor_Product\Plugin::can_show_admin_diagnostic() ) {
					echo \WSP_Elementor_Product\Plugin::render_admin_diagnostic_box( $e, 'Product Archive Grid' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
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
