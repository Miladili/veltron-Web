<?php
/**
 * Elementor Widget 1: AuraShop Smart AJAX Shop Filter v3.0.
 *
 * Features:
 * - Automatic Spec Extraction from Product Descriptions, Titles & Variations (`as_spec_*`)
 * - Smart Unification of Duplicate Attributes (`FARBEN` + `L_FARBEN` -> `Farbe`) & Resolution of `1, 2, 3`
 * - 3 Distinct Luxury Designs (Atelier Sidebar, Luxury Horizontal Bar + Drawer, Floating Glass Card)
 * - Hardened Button/Input/SVG Markup immune to WoodMart global CSS overrides
 * - Zero Duplicate Filter Buttons (Auto-syncs with Archive Toolbar!)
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

class AuraShop_Widget_Smart_Filter extends Widget_Base {

	public function get_name() {
		return 'aurashop_smart_filter';
	}

	public function get_title() {
		return AuraShop_I18n::t( 'filter_widget_title' );
	}

	public function get_icon() {
		return 'eicon-filter';
	}

	public function get_categories() {
		$cats = array( 'aurashop-suite', 'woocommerce-elements-archive', 'general' );
		return class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' )
			? \WSP_Elementor_Product\Suites\AuraShop_Module::filter_widget_categories( $cats )
			: $cats;
	}

	public function get_keywords() {
		return array( 'filter', 'shop', 'woocommerce', 'woodmart', 'ajax', 'facet', 'aurashop', 'فیلتر', 'فروشگاه' );
	}

	public function get_style_depends() {
		return array( 'aurashop-frontend' );
	}

	public function get_script_depends() {
		return array( 'aurashop-frontend' );
	}

	protected function register_controls() {

		/* -------------------------------------------------------
		 * SECTION 1: Design & Layout Preset
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_design',
			array(
				'label' => __( 'Filter Design & Layout', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'filter_design',
			array(
				'label'   => __( 'Filter Visual Design', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'  => __( '— Follow Veltron Dashboard Layout —', 'wsp-elementor-product' ),
					'design_1' => __( 'Design 1 — Atelier Boutique Sidebar', 'wsp-elementor-product' ),
					'design_2' => __( 'Design 2 — Pill Bar & Off-Canvas Drawer', 'wsp-elementor-product' ),
					'design_3' => __( 'Design 3 — Floating Luxury Glass Card', 'wsp-elementor-product' ),
					'design_4' => __( 'Design 4 — Fresh Market Horizontal Pill Chips', 'wsp-elementor-product' ),
					'design_5' => __( 'Design 5 — Bistro Category & Dietary Tabs', 'wsp-elementor-product' ),
					'design_6' => __( 'Design 6 — Perfume Accord & Concentration Matrix', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'target_mode',
			array(
				'label'   => __( 'Target Product Grid Connection', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'        => __( 'Smart Auto-Detect (Veltron Archive + WoodMart + WooCommerce)', 'wsp-elementor-product' ),
					'aurashop'    => __( 'Veltron Archive Grid Only', 'wsp-elementor-product' ),
					'woodmart_wc' => __( 'Theme / Default WooCommerce Archive Only', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'mobile_drawer',
			array(
				'label'        => __( 'Slide-Out Drawer on Mobile & Tablet', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Yes', 'wsp-elementor-product' ),
				'label_off'    => __( 'No', 'wsp-elementor-product' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Automatically syncs with the Archive Toolbar filter trigger so duplicate filter buttons are never shown.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'show_floating_mobile_btn',
			array(
				'label'        => __( 'Floating Mobile Filter Pill (When No Toolbar Exists)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'Auto', 'wsp-elementor-product' ),
				'label_off'    => __( 'Hide', 'wsp-elementor-product' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'mobile_drawer' => 'yes' ),
			)
		);

		$this->add_control(
			'collapsible_groups',
			array(
				'label'        => __( 'Collapsible Accordion Groups', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'default_open_groups',
			array(
				'label'     => __( 'Initially Expanded Groups', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 4,
				'min'       => 0,
				'max'       => 15,
				'condition' => array( 'collapsible_groups' => 'yes' ),
			)
		);

		$this->add_control(
			'sticky_sidebar',
			array(
				'label'        => __( 'Sticky Desktop Sidebar', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Keeps the filter panel anchored smoothly in view while scrolling the shop grid.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'quick_tabs_heading',
			array(
				'label'     => __( 'Quick Horizontal Filter Tabs', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'quick_tabs_enable',
			array(
				'label'   => __( 'Show Horizontal Quick Tabs Bar', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto' => __( 'Auto (Pill Bar, Market & Bistro Layouts)', 'wsp-elementor-product' ),
					'yes'  => __( 'Always Show Above Panel', 'wsp-elementor-product' ),
					'no'   => __( 'Hide Horizontal Tabs', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'quick_tabs_mode',
			array(
				'label'     => __( 'Category Tab Selection Mode', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'single',
				'options'   => array(
					'single' => __( 'Single-Select Tabs (With "All" Reset)', 'wsp-elementor-product' ),
					'multi'  => __( 'Multi-Select Toggle Pills', 'wsp-elementor-product' ),
				),
				'condition' => array( 'quick_tabs_enable!' => 'no' ),
			)
		);

		$this->add_control(
			'quick_tabs_limit',
			array(
				'label'     => __( 'Max Quick Category Tabs', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 10,
				'min'       => 3,
				'max'       => 24,
				'condition' => array( 'quick_tabs_enable!' => 'no' ),
			)
		);

		$this->add_control(
			'quick_tabs_show_counts',
			array(
				'label'        => __( 'Show Counts on Quick Tabs', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'quick_tabs_enable!' => 'no' ),
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 2: Smart Facet & Description Extraction Engine
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_facets',
			array(
				'label' => __( 'Smart Facets & Spec Extraction', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'smart_extract_descriptions',
			array(
				'label'        => __( 'Smart Extract Specs from Descriptions & Unify Attributes', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'On', 'wsp-elementor-product' ),
				'label_off'    => __( 'Off', 'wsp-elementor-product' ),
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Automatically extracts color, material, karat purity, gemstones, ring size, and chain length from product copy and unifies duplicate taxonomies.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'show_search',
			array(
				'label'        => __( 'Instant Live Search Input', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_active_chips',
			array(
				'label'        => __( 'Active Filter Chips & Clear Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_categories',
			array(
				'label'        => __( 'Hierarchical Categories Filter', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_price',
			array(
				'label'        => __( 'Dual-Handle Price Range Slider', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_attributes',
			array(
				'label'        => __( 'Smart Product Attributes (Color, Material, Karat, Size, Gemstones)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'hide_empty_attributes',
			array(
				'label'        => __( 'Hide Unrelated / Empty Attributes for Current Page', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'condition'    => array( 'show_attributes' => 'yes' ),
			)
		);

		$this->add_control(
			'include_attributes',
			array(
				'label'       => __( 'Include Only Specific Attribute Keys (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'color,material,purity,ring_size',
				'description' => __( 'Leave blank to display all automatically detected relevant facets.', 'wsp-elementor-product' ),
				'condition'   => array( 'show_attributes' => 'yes' ),
			)
		);

		$this->add_control(
			'exclude_attributes',
			array(
				'label'       => __( 'Exclude Attribute Keys (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'gender,water_resistance',
				'condition'   => array( 'show_attributes' => 'yes' ),
			)
		);

		$this->add_control(
			'show_brands',
			array(
				'label'        => __( 'Brands Filter', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_status',
			array(
				'label'        => __( 'Stock & Sale Status Switches (In Stock / On Sale)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_rating',
			array(
				'label'        => __( 'Customer Rating Filter', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_tags',
			array(
				'label'        => __( 'Product Tags Filter', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_counts',
			array(
				'label'        => __( 'Show Live Product Counts', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'zero_count_behavior',
			array(
				'label'   => __( 'Zero-Count Options Behavior', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'dim',
				'options' => array(
					'dim'  => __( 'Dim & Disable Unavailable Options', 'wsp-elementor-product' ),
					'hide' => __( 'Hide Unavailable Options Completely', 'wsp-elementor-product' ),
					'keep' => __( 'Keep All Options Clickable', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'show_quick_sort',
			array(
				'label'        => __( 'Include Quick Sort Dropdown in Filter', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
				'description'  => __( 'Helpful when pairing Smart Filter with custom product grids that do not have an Archive Toolbar.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'group_search_threshold',
			array(
				'label'   => __( 'Inline Search Threshold (Min Items)', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 8,
				'min'     => 4,
				'max'     => 50,
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 2B: Unlimited Custom User Filter Groups
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_custom_filters',
			array(
				'label' => __( 'Custom Filter Groups (Meta / Taxonomy)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$cf_rep = new Repeater();
		$cf_rep->add_control(
			'group_title',
			array(
				'label'       => __( 'Group Title', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Calories, Origin, Fragrance Accord', 'wsp-elementor-product' ),
			)
		);
		$cf_rep->add_control(
			'source_type',
			array(
				'label'   => __( 'Data Source', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'meta',
				'options' => array(
					'meta'     => __( 'Product Custom Meta Field (ACF / Custom Field)', 'wsp-elementor-product' ),
					'taxonomy' => __( 'Custom Product Taxonomy / Attribute', 'wsp-elementor-product' ),
				),
			)
		);
		$cf_rep->add_control(
			'source_key',
			array(
				'label'       => __( 'Meta Key or Taxonomy Slug', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => '_wsp_calories or pa_origin',
			)
		);
		$cf_rep->add_control(
			'display_type',
			array(
				'label'   => __( 'Filter UI Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'checkbox',
				'options' => array(
					'checkbox' => __( 'Checkbox List', 'wsp-elementor-product' ),
					'button'   => __( 'Button Pills', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'custom_filter_groups',
			array(
				'label'       => __( 'Add Unlimited Custom Filter Groups', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $cf_rep->get_controls(),
				'default'     => array(),
				'title_field' => '{{{ group_title || source_key || "Custom Filter" }}}',
			)
		);

		$this->end_controls_section();

		/* -------------------------------------------------------
		 * SECTION 3: Style Customization
		 * ----------------------------------------------------- */
		$this->start_controls_section(
			'sec_style',
			array(
				'label' => __( 'Panel Style, Colors & Typography', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Primary Brand / Active Accent', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'gold_color',
			array(
				'label'     => __( 'Secondary Gold / Trim Accent', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-gold: {{VALUE}}; --as-gold-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'surface_bg',
			array(
				'label'     => __( 'Filter Panel Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-surface: {{VALUE}}; --as-card-bg: {{VALUE}};',
					'{{WRAPPER}} .as-filter-panel'  => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'panel_border_color',
			array(
				'label'     => __( 'Panel & Group Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'header_bg',
			array(
				'label'     => __( 'Filter Header Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-fp-header-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'header_text_color',
			array(
				'label'     => __( 'Filter Header Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-fp-header-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'price_pill_bg',
			array(
				'label'     => __( 'Price Summary Tag Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-price-pill-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'price_pill_color',
			array(
				'label'     => __( 'Price Summary Tag Text', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-price-pill-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'heading_color',
			array(
				'label'     => __( 'Section Heading Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-fg-title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'item_color',
			array(
				'label'     => __( 'Filter Option Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'border_radius',
			array(
				'label'      => __( 'Panel & Controls Corner Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 32 ) ),
				'selectors'  => array(
					'{{WRAPPER}} .as-filter-widget' => '--as-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'heading_typo',
				'label'    => __( 'Section Heading Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .as-fg-title',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'item_typo',
				'label'    => __( 'Filter Option Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .as-fi-label',
			)
		);

		$this->end_controls_section();
	}

	protected function render() {
		if ( class_exists( '\WSP_Elementor_Product\Admin_Hub' ) && ( ! \WSP_Elementor_Product\Admin_Hub::is_feature_enabled( 'aurashop_suite' ) || ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'aurashop_smart_filter' ) ) ) {
			return;
		}
		\WSP_Elementor_Product\Suites\AuraShop_Module::instance()->mark_assets_active();

		$ob_level = ob_get_level();
		ob_start();
		try {
			$s            = $this->get_settings_for_display();
			$raw_data     = method_exists( $this, 'get_raw_data' ) ? $this->get_raw_data() : array();
			$explicit_raw = is_array( $raw_data['settings'] ?? null ) ? $raw_data['settings'] : array();
			$s            = \WSP_Elementor_Product\Suites\AuraShop_Module::apply_dashboard_overrides( is_array( $s ) ? $s : array(), 'filter', $explicit_raw );
			$widget_id    = $this->get_id();
			$fallback_css = \WSP_Elementor_Product\Suites\AuraShop_Module::get_scoped_fallback_style_tag(
				'[data-as-filter-widget="' . sanitize_html_class( $widget_id ) . '"]'
			);
			$i18n    = AuraShop_I18n::instance();
			$engine  = AuraShop_Query_Engine::instance();

			$context = $engine->detect_page_context();
			$filters = $engine->parse_filters_from_request( $_GET );

		$filter_cfg = array(
			'smart_extract_descriptions' => isset( $s['smart_extract_descriptions'] ) ? $s['smart_extract_descriptions'] : 'yes',
			'show_categories'            => isset( $s['show_categories'] ) ? $s['show_categories'] : 'yes',
			'show_brands'                => isset( $s['show_brands'] ) ? $s['show_brands'] : 'yes',
			'show_attributes'            => isset( $s['show_attributes'] ) ? $s['show_attributes'] : 'yes',
			'hide_empty_attributes'      => isset( $s['hide_empty_attributes'] ) ? $s['hide_empty_attributes'] : 'yes',
			'include_attributes'         => isset( $s['include_attributes'] ) ? $s['include_attributes'] : '',
			'exclude_attributes'         => isset( $s['exclude_attributes'] ) ? $s['exclude_attributes'] : '',
			'show_tags'                  => isset( $s['show_tags'] ) ? $s['show_tags'] : '',
			'show_rating'                => isset( $s['show_rating'] ) ? $s['show_rating'] : 'yes',
			'custom_filter_groups'       => ! empty( $s['custom_filter_groups'] ) && is_array( $s['custom_filter_groups'] ) ? $s['custom_filter_groups'] : array(),
		);

		$design            = ( ! empty( $s['filter_design'] ) && 'inherit' !== $s['filter_design'] ) ? $s['filter_design'] : 'design_1';
		$target_mode       = ! empty( $s['target_mode'] ) ? $s['target_mode'] : 'auto';
		$mobile_drawer     = ( ! isset( $s['mobile_drawer'] ) || 'yes' === $s['mobile_drawer'] );
		$show_float_m      = ( ! isset( $s['show_floating_mobile_btn'] ) || 'yes' === $s['show_floating_mobile_btn'] );
		$collapsible       = ( ! isset( $s['collapsible_groups'] ) || 'yes' === $s['collapsible_groups'] );
		$open_limit        = isset( $s['default_open_groups'] ) ? (int) $s['default_open_groups'] : 4;
		$show_counts       = ( ! isset( $s['show_counts'] ) || 'yes' === $s['show_counts'] );
		$zero_behavior     = isset( $s['zero_count_behavior'] ) && in_array( $s['zero_count_behavior'], array( 'dim', 'hide', 'keep' ), true ) ? $s['zero_count_behavior'] : 'dim';
		$sticky_sidebar    = ! empty( $s['sticky_sidebar'] ) && 'yes' === $s['sticky_sidebar'];
		$show_quick_sort   = ! empty( $s['show_quick_sort'] ) && 'yes' === $s['show_quick_sort'];
		$search_thresh     = isset( $s['group_search_threshold'] ) ? max( 4, (int) $s['group_search_threshold'] ) : 8;
		$dir               = $i18n->is_rtl() ? 'rtl' : 'ltr';
		$default_pillbar   = in_array( $design, array( 'design_2', 'design_4', 'design_5' ), true );
		$quick_tabs_pref   = ! empty( $s['quick_tabs_enable'] ) ? $s['quick_tabs_enable'] : 'auto';
		$is_pillbar        = ( 'yes' === $quick_tabs_pref ) || ( 'auto' === $quick_tabs_pref && $default_pillbar );
		$quick_tabs_mode   = ( isset( $s['quick_tabs_mode'] ) && 'multi' === $s['quick_tabs_mode'] ) ? 'multi' : 'single';
		$quick_tabs_limit  = isset( $s['quick_tabs_limit'] ) ? max( 3, min( 24, (int) $s['quick_tabs_limit'] ) ) : 10;
		$quick_tabs_counts = ( ! isset( $s['quick_tabs_show_counts'] ) || 'yes' === $s['quick_tabs_show_counts'] ) && $show_counts;
		$filter_cfg['want_quick_tabs'] = $is_pillbar ? 1 : 0;

		$facets = $engine->build_smart_facets( $context, $filters, $filter_cfg );

		$widget_classes = array(
			'as-filter-widget',
			'as-filter-' . $design,
			$mobile_drawer ? 'has-mobile-drawer' : '',
			$default_pillbar ? 'has-desktop-pillbar' : '',
			$is_pillbar ? 'has-quick-tabs' : '',
			$sticky_sidebar ? 'has-sticky-panel' : '',
			'as-zero-' . $zero_behavior,
		);

		$ajax_endpoint = admin_url( 'admin-ajax.php' );
		$rest_endpoint = esc_url_raw( rest_url( 'aurashop/v1/' ) );
		$nonce_val     = wp_create_nonce( 'aurashop_nonce' );

		$group_index = 0;
		?>
		<?php echo $fallback_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		<div class="<?php echo esc_attr( implode( ' ', array_filter( $widget_classes ) ) ); ?>"
			dir="<?php echo esc_attr( $dir ); ?>"
			data-as-filter-widget="<?php echo esc_attr( $widget_id ); ?>"
			data-as-filter-design="<?php echo esc_attr( $design ); ?>"
			data-as-target-mode="<?php echo esc_attr( $target_mode ); ?>"
			data-as-quick-mode="<?php echo esc_attr( $quick_tabs_mode ); ?>"
			data-as-zero-behavior="<?php echo esc_attr( $zero_behavior ); ?>"
			data-as-endpoint="<?php echo esc_url( $ajax_endpoint ); ?>"
			data-as-rest="<?php echo esc_url( $rest_endpoint ); ?>"
			data-as-nonce="<?php echo esc_attr( $nonce_val ); ?>"
			data-as-context="<?php echo esc_attr( wp_json_encode( $context ) ); ?>"
			data-as-filter-settings="<?php echo esc_attr( wp_json_encode( $filter_cfg ) ); ?>"
			data-as-show-counts="<?php echo $show_counts ? '1' : '0'; ?>">

			<div class="as-filter-progress-bar" aria-hidden="true"><span></span></div>

			<?php if ( $is_pillbar ) : ?>
				<!-- DESKTOP / UNIFIED HORIZONTAL QUICK-TABS BAR -->
				<div class="as-horiz-bar" data-as-quick-tabs-bar>
					<?php if ( $mobile_drawer || $default_pillbar ) : ?>
					<button type="button" class="as-btn-reset as-horiz-drawer-btn" data-as-open-drawer>
						<svg class="as-svg-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round">
							<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/>
							<circle cx="9" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/>
						</svg>
						<span><?php echo esc_html( AuraShop_I18n::t( 'all_filters' ) ); ?></span>
						<span class="as-active-badge <?php echo empty( $facets['active_chips'] ) ? 'is-hidden' : ''; ?>" data-as-active-count>
							<?php echo esc_html( $i18n->format_number( count( $facets['active_chips'] ) ) ); ?>
						</span>
					</button>
					<?php endif; ?>

					<div class="as-horiz-quick-pills" data-as-quick-pills>
						<?php if ( ! empty( $facets['categories'] ) ) : ?>
							<button type="button"
								class="as-btn-reset as-horiz-pill as-horiz-all-pill <?php echo empty( $filters['categories'] ) ? 'is-active' : ''; ?>"
								data-as-reset-cats>
								<span><?php echo esc_html( AuraShop_I18n::t( 'all_products' ) ); ?></span>
							</button>
							<?php foreach ( array_slice( $facets['categories'], 0, $quick_tabs_limit ) as $cat_item ) :
								$is_cat_zero = ( 0 === (int) $cat_item['count'] && empty( $cat_item['checked'] ) );
								?>
								<label class="as-horiz-pill <?php echo ! empty( $cat_item['checked'] ) ? 'is-active' : ''; ?> <?php echo $is_cat_zero ? 'is-disabled' : ''; ?>">
									<input type="checkbox" name="as_cat" value="<?php echo esc_attr( $cat_item['slug'] ); ?>" <?php checked( ! empty( $cat_item['checked'] ) ); ?> <?php disabled( $is_cat_zero && 'keep' !== $zero_behavior ); ?> data-as-filter-input data-as-quick-cat />
									<span><?php echo esc_html( $cat_item['name'] ); ?></span>
									<?php if ( $quick_tabs_counts ) : ?>
										<small class="as-horiz-cnt" data-as-term-count="as_cat:<?php echo esc_attr( $cat_item['slug'] ); ?>"><?php echo esc_html( $i18n->format_number( $cat_item['count'] ) ); ?></small>
									<?php endif; ?>
								</label>
							<?php endforeach; ?>
						<?php endif; ?>

						<?php if ( ! isset( $s['show_status'] ) || 'yes' === $s['show_status'] ) : ?>
							<label class="as-horiz-pill <?php echo ! empty( $facets['status']['in_stock']['checked'] ) ? 'is-active' : ''; ?>">
								<input type="checkbox" name="in_stock" value="1" <?php checked( ! empty( $facets['status']['in_stock']['checked'] ) ); ?> data-as-filter-input />
								<span class="as-pill-dot"></span>
								<span><?php echo esc_html( AuraShop_I18n::t( 'in_stock_only' ) ); ?></span>
								<?php if ( $quick_tabs_counts ) : ?>
									<small class="as-horiz-cnt" data-as-term-count="status:in_stock"><?php echo esc_html( $i18n->format_number( $facets['status']['in_stock']['count'] ) ); ?></small>
								<?php endif; ?>
							</label>
							<?php if ( $facets['status']['on_sale']['count'] > 0 || ! empty( $facets['status']['on_sale']['checked'] ) ) : ?>
								<label class="as-horiz-pill <?php echo ! empty( $facets['status']['on_sale']['checked'] ) ? 'is-active' : ''; ?>">
									<input type="checkbox" name="on_sale" value="1" <?php checked( ! empty( $facets['status']['on_sale']['checked'] ) ); ?> data-as-filter-input />
									<span class="as-pill-dot is-sale"></span>
									<span><?php echo esc_html( AuraShop_I18n::t( 'on_sale_only' ) ); ?></span>
									<?php if ( $quick_tabs_counts ) : ?>
										<small class="as-horiz-cnt" data-as-term-count="status:on_sale"><?php echo esc_html( $i18n->format_number( $facets['status']['on_sale']['count'] ) ); ?></small>
									<?php endif; ?>
								</label>
							<?php endif; ?>
							<?php if ( ! empty( $facets['status']['featured']['count'] ) || ! empty( $facets['status']['featured']['checked'] ) ) : ?>
								<label class="as-horiz-pill <?php echo ! empty( $facets['status']['featured']['checked'] ) ? 'is-active' : ''; ?>">
									<input type="checkbox" name="featured" value="1" <?php checked( ! empty( $facets['status']['featured']['checked'] ) ); ?> data-as-filter-input />
									<span class="as-pill-dot is-featured"></span>
									<span><?php echo esc_html( AuraShop_I18n::t( 'featured_only' ) ); ?></span>
									<?php if ( $quick_tabs_counts ) : ?>
										<small class="as-horiz-cnt" data-as-term-count="status:featured"><?php echo esc_html( $i18n->format_number( $facets['status']['featured']['count'] ) ); ?></small>
									<?php endif; ?>
								</label>
							<?php endif; ?>
						<?php endif; ?>

						<?php
						if ( 'design_4' === $design && isset( $facets['attributes']['smart_diet'] ) ) :
							foreach ( array_slice( $facets['attributes']['smart_diet']['items'], 0, 5 ) as $di ) :
								?>
								<label class="as-horiz-pill <?php echo ! empty( $di['checked'] ) ? 'is-active' : ''; ?>">
									<input type="checkbox" name="<?php echo esc_attr( $facets['attributes']['smart_diet']['param_name'] ); ?>" value="<?php echo esc_attr( $di['slug'] ); ?>" <?php checked( ! empty( $di['checked'] ) ); ?> data-as-filter-input />
									<span><?php echo esc_html( $di['name'] ); ?></span>
								</label>
								<?php
							endforeach;
						elseif ( isset( $facets['attributes']['smart_color'] ) && 'design_2' === $design ) :
							$color_grp = $facets['attributes']['smart_color'];
							?>
							<div class="as-horiz-color-strip">
								<span class="as-horiz-strip-lbl"><?php echo esc_html( $color_grp['label'] ); ?>:</span>
								<?php foreach ( array_slice( $color_grp['items'], 0, 8 ) as $ci ) :
									if ( empty( $ci['color'] ) ) {
										continue;
									}
									?>
									<label class="as-horiz-color-dot <?php echo ! empty( $ci['checked'] ) ? 'is-checked' : ''; ?> <?php echo ( 0 === $ci['count'] && empty( $ci['checked'] ) ) ? 'is-disabled' : ''; ?>"
										title="<?php echo esc_attr( $ci['name'] . ' (' . $ci['count'] . ')' ); ?>">
										<input type="checkbox"
											name="<?php echo esc_attr( $color_grp['param_name'] ); ?>"
											value="<?php echo esc_attr( $ci['slug'] ); ?>"
											<?php checked( ! empty( $ci['checked'] ) ); ?>
											data-as-filter-input />
										<span class="as-hdot-swatch <?php echo '#ffffff' === strtolower( $ci['color'] ) ? 'is-white' : ''; ?>" data-swatch-slug="<?php echo esc_attr( $ci['slug'] ); ?>" style="background-color:<?php echo esc_attr( $ci['color'] ); ?>;"></span>
									</label>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
					</div>

					<?php if ( $show_quick_sort ) :
						$cur_ord = ! empty( $filters['orderby'] ) ? $filters['orderby'] : 'menu_order';
						?>
						<select class="as-select-reset as-horiz-sort" data-as-orderby aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'sort_by' ) ); ?>">
							<option value="menu_order" <?php selected( $cur_ord, 'menu_order' ); ?>><?php echo esc_html( AuraShop_I18n::t( 'sort_default' ) ); ?></option>
							<option value="popularity" <?php selected( $cur_ord, 'popularity' ); ?>><?php echo esc_html( AuraShop_I18n::t( 'sort_popularity' ) ); ?></option>
							<option value="rating" <?php selected( $cur_ord, 'rating' ); ?>><?php echo esc_html( AuraShop_I18n::t( 'sort_rating' ) ); ?></option>
							<option value="date" <?php selected( $cur_ord, 'date' ); ?>><?php echo esc_html( AuraShop_I18n::t( 'sort_date' ) ); ?></option>
							<option value="price" <?php selected( $cur_ord, 'price' ); ?>><?php echo esc_html( AuraShop_I18n::t( 'sort_price_asc' ) ); ?></option>
							<option value="price-desc" <?php selected( $cur_ord, 'price-desc' ); ?>><?php echo esc_html( AuraShop_I18n::t( 'sort_price_desc' ) ); ?></option>
						</select>
					<?php endif; ?>

					<?php if ( ! empty( $s['show_search'] ) && 'yes' === $s['show_search'] ) : ?>
						<div class="as-horiz-search <?php echo '' !== $filters['search'] ? 'has-value' : ''; ?>">
							<svg class="as-svg-icon as-search-svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
							<input type="search"
								class="as-input-reset as-horiz-search-input"
								value="<?php echo esc_attr( $filters['search'] ); ?>"
								placeholder="<?php echo esc_attr( AuraShop_I18n::t( 'search_placeholder' ) ); ?>"
								data-as-search-input />
							<button type="button" class="as-btn-reset as-search-clear <?php echo '' === $filters['search'] ? 'is-hidden' : ''; ?>" data-as-clear-search aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'clear_search' ) ); ?>">&times;</button>
						</div>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<div class="as-filter-error-banner" data-as-filter-error hidden role="alert"></div>

			<?php if ( $mobile_drawer && $show_float_m ) : ?>
				<!-- Mobile Floating Trigger (Hidden by default with HTML `hidden`; JS only un-hides on mobile when NO Archive Toolbar button exists!) -->
				<button type="button" class="as-btn-reset as-mobile-float-trigger as-force-hidden" hidden data-as-open-drawer data-as-role="mobile-float-btn">
					<svg class="as-svg-icon" style="width:16px;height:16px;min-width:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
						<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/>
						<circle cx="9" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/>
					</svg>
					<span><?php echo esc_html( AuraShop_I18n::t( 'filter_products' ) ); ?></span>
					<span class="as-active-badge <?php echo empty( $facets['active_chips'] ) ? 'is-hidden' : ''; ?>" data-as-active-count>
						<?php echo esc_html( $i18n->format_number( count( $facets['active_chips'] ) ) ); ?>
					</span>
				</button>
			<?php endif; ?>

			<div class="as-drawer-backdrop" data-as-close-drawer></div>

			<!-- MAIN FILTER PANEL -->
			<aside class="as-filter-panel" aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'filter_heading' ) ); ?>">

				<div class="as-fp-header">
					<div class="as-fp-title-wrap">
						<svg class="as-svg-icon as-fp-title-icon" style="width:17px;height:17px;min-width:17px;flex-shrink:0;" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
							<polygon points="22 3 2 3 10 12.46 10 19 14 21 14 12.46 22 3"/>
						</svg>
						<span class="as-fp-title"><?php echo esc_html( AuraShop_I18n::t( 'filter_heading' ) ); ?></span>
						<span class="as-fp-total-pill" data-as-total-pill><?php echo esc_html( $i18n->format_number( $facets['total_filtered'] ) ); ?></span>
					</div>
					<div class="as-fp-header-actions">
						<button type="button"
							class="as-btn-reset as-fp-reset-btn <?php echo empty( $facets['active_chips'] ) ? 'is-hidden' : ''; ?>"
							data-as-clear-all>
							<?php echo esc_html( AuraShop_I18n::t( 'clear_all' ) ); ?>
						</button>
						<button type="button" class="as-btn-reset as-fp-close-btn" data-as-close-drawer aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'close' ) ); ?>">
							<svg class="as-svg-icon" style="width:18px;height:18px;min-width:18px;min-height:18px;flex-shrink:0;" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
						</button>
					</div>
				</div>

				<div class="as-fp-scroll-body">

					<?php if ( ! empty( $s['show_active_chips'] ) && 'yes' === $s['show_active_chips'] ) : ?>
						<div class="as-fp-chips-slot" data-as-sidebar-chips>
							<?php if ( ! empty( $facets['active_chips'] ) ) : ?>
								<div class="as-fp-chips">
									<?php foreach ( $facets['active_chips'] as $chip ) : ?>
										<button type="button"
											class="as-btn-reset as-filter-chip"
											data-as-remove-key="<?php echo esc_attr( $chip['key'] ); ?>"
											data-as-remove-val="<?php echo esc_attr( $chip['value'] ); ?>">
											<?php if ( ! empty( $chip['color'] ) ) : ?>
												<span class="as-chip-dot" style="background-color:<?php echo esc_attr( $chip['color'] ); ?>"></span>
											<?php endif; ?>
											<span><?php echo esc_html( $chip['label'] ); ?></span>
											<span class="as-chip-x">&times;</span>
										</button>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<?php if ( ! empty( $s['show_search'] ) && 'yes' === $s['show_search'] ) : ?>
						<div class="as-fg-search-box <?php echo '' !== $filters['search'] ? 'has-value' : ''; ?>">
							<svg class="as-svg-icon as-search-svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
							<input type="search"
								class="as-input-reset as-search-input"
								value="<?php echo esc_attr( $filters['search'] ); ?>"
								placeholder="<?php echo esc_attr( AuraShop_I18n::t( 'search_placeholder' ) ); ?>"
								data-as-search-input />
							<button type="button" class="as-btn-reset as-search-clear <?php echo '' === $filters['search'] ? 'is-hidden' : ''; ?>" data-as-clear-search aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'clear_search' ) ); ?>">&times;</button>
						</div>
					<?php endif; ?>

					<?php
					/* -------------------------------------------
					 * 1. CATEGORIES FACET (Hierarchical + Disambiguated)
					 * ----------------------------------------- */
					if ( ( ! isset( $s['show_categories'] ) || 'yes' === $s['show_categories'] ) && ! empty( $facets['categories'] ) ) :
						$group_index++;
						$is_open = ! $collapsible || $group_index <= $open_limit || ! empty( $filters['categories'] );
						?>
						<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="categories">
							<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
								<span class="as-fg-title"><?php echo esc_html( AuraShop_I18n::t( 'categories' ) ); ?></span>
								<?php if ( $collapsible ) : ?>
									<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
								<?php endif; ?>
							</button>
							<div class="as-fg-body">
								<?php if ( count( $facets['categories'] ) >= $search_thresh ) : ?>
									<div class="as-fi-search-wrap">
										<svg class="as-svg-icon as-fi-search-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
										<input type="text" class="as-input-reset as-fi-quick-search" placeholder="<?php echo esc_attr( AuraShop_I18n::t( 'search_in_group' ) ); ?>" data-as-group-filter />
									</div>
								<?php endif; ?>
								<ul class="as-fi-list as-fi-checkboxes">
									<?php foreach ( $facets['categories'] as $item ) :
										$depth_cls = ! empty( $item['depth'] ) ? 'as-fi-depth-' . min( 2, (int) $item['depth'] ) : '';
										?>
										<li class="as-fi-item <?php echo esc_attr( $depth_cls ); ?> <?php echo ( 0 === $item['count'] && ! $item['checked'] ) ? 'is-disabled' : ''; ?>"
											data-term-slug="<?php echo esc_attr( $item['slug'] ); ?>"
											data-search-text="<?php echo esc_attr( mb_strtolower( $item['name'], 'UTF-8' ) ); ?>">
											<label class="as-fi-row">
												<input type="checkbox"
													name="as_cat"
													value="<?php echo esc_attr( $item['slug'] ); ?>"
													<?php checked( $item['checked'] ); ?>
													<?php disabled( 0 === $item['count'] && ! $item['checked'] ); ?>
													data-as-filter-input />
												<span class="as-custom-check"></span>
												<span class="as-fi-label"><?php echo esc_html( $item['name'] ); ?></span>
												<?php if ( $show_counts ) : ?>
													<span class="as-fi-count" data-as-term-count="as_cat:<?php echo esc_attr( $item['slug'] ); ?>">
														<?php echo esc_html( $i18n->format_number( $item['count'] ) ); ?>
													</span>
												<?php endif; ?>
											</label>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						</section>
					<?php endif; ?>

					<?php
					/* -------------------------------------------
					 * 2. PRICE RANGE DUAL SLIDER
					 * ----------------------------------------- */
					if ( ( ! isset( $s['show_price'] ) || 'yes' === $s['show_price'] ) && $facets['price']['max_bound'] > $facets['price']['min_bound'] ) :
						$group_index++;
						$is_open = ! $collapsible || $group_index <= $open_limit || null !== $filters['min_price'] || null !== $filters['max_price'];
						$p_min   = $facets['price']['min_bound'];
						$p_max   = $facets['price']['max_bound'];
						$c_min   = max( $p_min, min( $p_max, $facets['price']['current_min'] ) );
						$c_max   = min( $p_max, max( $p_min, $facets['price']['current_max'] ) );
						?>
						<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="price">
							<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
								<span class="as-fg-title"><?php echo esc_html( AuraShop_I18n::t( 'price_range' ) ); ?></span>
								<?php if ( $collapsible ) : ?>
									<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
								<?php endif; ?>
							</button>
							<div class="as-fg-body">
								<div class="as-price-slider-wrap"
									data-as-price-wrap
									data-min-bound="<?php echo esc_attr( $p_min ); ?>"
									data-max-bound="<?php echo esc_attr( $p_max ); ?>">
									<div class="as-dual-range">
										<div class="as-range-track"></div>
										<div class="as-range-fill" data-as-range-fill></div>
										<input type="range" class="as-range-input as-range-min" min="<?php echo esc_attr( $p_min ); ?>" max="<?php echo esc_attr( $p_max ); ?>" value="<?php echo esc_attr( $c_min ); ?>" step="1" data-as-range-min aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'price_from' ) ); ?>" />
										<input type="range" class="as-range-input as-range-max" min="<?php echo esc_attr( $p_max > $p_min ? $p_min : 0 ); ?>" max="<?php echo esc_attr( $p_max ); ?>" value="<?php echo esc_attr( $c_max ); ?>" step="1" data-as-range-max aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'price_to' ) ); ?>" />
									</div>
									<div class="as-price-inputs">
										<div class="as-price-field">
											<span class="as-pf-lbl"><?php echo esc_html( AuraShop_I18n::t( 'price_from' ) ); ?></span>
											<input type="text" inputmode="numeric" pattern="[0-9]*" class="as-input-reset as-pf-num" value="<?php echo esc_attr( $c_min ); ?>" data-as-input-min />
										</div>
										<span class="as-pf-dash">—</span>
										<div class="as-price-field">
											<span class="as-pf-lbl"><?php echo esc_html( AuraShop_I18n::t( 'price_to' ) ); ?></span>
											<input type="text" inputmode="numeric" pattern="[0-9]*" class="as-input-reset as-pf-num" value="<?php echo esc_attr( $c_max ); ?>" data-as-input-max />
										</div>
									</div>
									<div class="as-price-summary-pill" data-as-price-label>
										<?php echo wp_kses_post( wc_price( $c_min ) . ' &ndash; ' . wc_price( $c_max ) ); ?>
									</div>
								</div>
							</div>
						</section>
					<?php endif; ?>

					<?php
					/* -------------------------------------------
					 * 3. SMART UNIFIED & DESCRIPTION-EXTRACTED FACETS
					 *    (Color Swatches, Material, Purity, Stone, Ring Size, Chain Length, etc.)
					 * ----------------------------------------- */
					if ( ! empty( $facets['attributes'] ) ) :
						foreach ( $facets['attributes'] as $taxonomy => $attr_group ) :
							if ( empty( $attr_group['items'] ) ) {
								continue;
							}
							$group_index++;
							$param_name    = ! empty( $attr_group['param_name'] ) ? $attr_group['param_name'] : 'filter_' . $attr_group['short_slug'];
							$has_selection = false;
							foreach ( $attr_group['items'] as $chk_i ) {
								if ( ! empty( $chk_i['checked'] ) ) {
									$has_selection = true;
									break;
								}
							}
							$is_open = ! $collapsible || $group_index <= $open_limit || $has_selection;
							$dtype   = $attr_group['display_type']; // 'color' | 'image' | 'button' | 'checkbox'
							?>
							<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="<?php echo esc_attr( $taxonomy ); ?>">
								<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
									<span class="as-fg-title"><?php echo esc_html( $attr_group['label'] ); ?></span>
									<?php if ( $collapsible ) : ?>
										<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
									<?php endif; ?>
								</button>
								<div class="as-fg-body">
									<?php if ( count( $attr_group['items'] ) >= $search_thresh && 'button' !== $dtype ) : ?>
										<div class="as-fi-search-wrap">
											<svg class="as-svg-icon as-fi-search-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
											<input type="text" class="as-input-reset as-fi-quick-search" placeholder="<?php echo esc_attr( AuraShop_I18n::t( 'search_in_group' ) ); ?>" data-as-group-filter />
										</div>
									<?php endif; ?>

									<?php if ( 'color' === $dtype ) : ?>
										<div class="as-fi-list as-fi-color-list">
											<?php foreach ( $attr_group['items'] as $item ) :
												$hex = ! empty( $item['color'] ) ? $item['color'] : '#d4d4d8';
												?>
												<label class="as-color-option <?php echo $item['checked'] ? 'is-checked' : ''; ?> <?php echo ( 0 === $item['count'] && ! $item['checked'] ) ? 'is-disabled' : ''; ?>"
													data-term-slug="<?php echo esc_attr( $item['slug'] ); ?>"
													data-search-text="<?php echo esc_attr( mb_strtolower( $item['name'], 'UTF-8' ) ); ?>">
													<input type="checkbox"
														name="<?php echo esc_attr( $param_name ); ?>"
														value="<?php echo esc_attr( $item['slug'] ); ?>"
														<?php checked( $item['checked'] ); ?>
														<?php disabled( 0 === $item['count'] && ! $item['checked'] ); ?>
														data-as-filter-input />
													<span class="as-swatch-circle <?php echo '#ffffff' === strtolower( $hex ) ? 'is-white' : ''; ?>" data-swatch-slug="<?php echo esc_attr( $item['slug'] ); ?>" style="background-color:<?php echo esc_attr( $hex ); ?>;"></span>
													<span class="as-fi-label"><?php echo esc_html( $item['name'] ); ?></span>
													<?php if ( $show_counts ) : ?>
														<span class="as-fi-count" data-as-term-count="<?php echo esc_attr( $param_name . ':' . $item['slug'] ); ?>">
															<?php echo esc_html( $i18n->format_number( $item['count'] ) ); ?>
														</span>
													<?php endif; ?>
												</label>
											<?php endforeach; ?>
										</div>

									<?php elseif ( 'button' === $dtype ) : ?>
										<div class="as-fi-list as-fi-buttons">
											<?php foreach ( $attr_group['items'] as $item ) : ?>
												<label class="as-btn-pill <?php echo $item['checked'] ? 'is-checked' : ''; ?> <?php echo ( 0 === $item['count'] && ! $item['checked'] ) ? 'is-disabled' : ''; ?>"
													data-term-slug="<?php echo esc_attr( $item['slug'] ); ?>"
													data-search-text="<?php echo esc_attr( mb_strtolower( $item['name'], 'UTF-8' ) ); ?>">
													<input type="checkbox"
														name="<?php echo esc_attr( $param_name ); ?>"
														value="<?php echo esc_attr( $item['slug'] ); ?>"
														<?php checked( $item['checked'] ); ?>
														<?php disabled( 0 === $item['count'] && ! $item['checked'] ); ?>
														data-as-filter-input />
													<span class="as-pill-txt"><?php echo esc_html( $item['name'] ); ?></span>
													<?php if ( $show_counts ) : ?>
														<small class="as-pill-cnt" data-as-term-count="<?php echo esc_attr( $param_name . ':' . $item['slug'] ); ?>">
															<?php echo esc_html( $i18n->format_number( $item['count'] ) ); ?>
														</small>
													<?php endif; ?>
												</label>
											<?php endforeach; ?>
										</div>

									<?php else : ?>
										<ul class="as-fi-list as-fi-checkboxes">
											<?php foreach ( $attr_group['items'] as $item ) : ?>
												<li class="as-fi-item <?php echo ( 0 === $item['count'] && ! $item['checked'] ) ? 'is-disabled' : ''; ?>"
													data-term-slug="<?php echo esc_attr( $item['slug'] ); ?>"
													data-search-text="<?php echo esc_attr( mb_strtolower( $item['name'], 'UTF-8' ) ); ?>">
													<label class="as-fi-row">
														<input type="checkbox"
															name="<?php echo esc_attr( $param_name ); ?>"
															value="<?php echo esc_attr( $item['slug'] ); ?>"
															<?php checked( $item['checked'] ); ?>
															<?php disabled( 0 === $item['count'] && ! $item['checked'] ); ?>
															data-as-filter-input />
														<span class="as-custom-check"></span>
														<?php if ( ! empty( $item['image'] ) ) : ?>
															<img src="<?php echo esc_url( $item['image'] ); ?>" alt="" class="as-fi-mini-img" />
														<?php endif; ?>
														<span class="as-fi-label"><?php echo esc_html( $item['name'] ); ?></span>
														<?php if ( $show_counts ) : ?>
															<span class="as-fi-count" data-as-term-count="<?php echo esc_attr( $param_name . ':' . $item['slug'] ); ?>">
																<?php echo esc_html( $i18n->format_number( $item['count'] ) ); ?>
															</span>
														<?php endif; ?>
													</label>
												</li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
								</div>
							</section>
							<?php
						endforeach;
					endif;
					?>

					<?php
					/* -------------------------------------------
					 * 4. BRANDS FACET
					 * ----------------------------------------- */
					if ( ! empty( $facets['brands'] ) ) :
						$group_index++;
						$is_open = ! $collapsible || $group_index <= $open_limit || ! empty( $filters['brands'] );
						?>
						<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="brands">
							<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
								<span class="as-fg-title"><?php echo esc_html( AuraShop_I18n::t( 'brands' ) ); ?></span>
								<?php if ( $collapsible ) : ?>
									<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
								<?php endif; ?>
							</button>
							<div class="as-fg-body">
								<?php if ( count( $facets['brands'] ) >= $search_thresh ) : ?>
									<div class="as-fi-search-wrap">
										<svg class="as-svg-icon as-fi-search-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
										<input type="text" class="as-input-reset as-fi-quick-search" placeholder="<?php echo esc_attr( AuraShop_I18n::t( 'search_in_group' ) ); ?>" data-as-group-filter />
									</div>
								<?php endif; ?>
								<ul class="as-fi-list as-fi-checkboxes">
									<?php foreach ( $facets['brands'] as $item ) : ?>
										<li class="as-fi-item <?php echo ( 0 === $item['count'] && ! $item['checked'] ) ? 'is-disabled' : ''; ?>"
											data-term-slug="<?php echo esc_attr( $item['slug'] ); ?>"
											data-search-text="<?php echo esc_attr( mb_strtolower( $item['name'], 'UTF-8' ) ); ?>">
											<label class="as-fi-row">
												<input type="checkbox"
													name="as_brand"
													value="<?php echo esc_attr( $item['slug'] ); ?>"
													<?php checked( $item['checked'] ); ?>
													<?php disabled( 0 === $item['count'] && ! $item['checked'] ); ?>
													data-as-filter-input />
												<span class="as-custom-check"></span>
												<?php if ( ! empty( $item['image'] ) ) : ?>
													<img src="<?php echo esc_url( $item['image'] ); ?>" alt="" class="as-fi-brand-logo" />
												<?php endif; ?>
												<span class="as-fi-label"><?php echo esc_html( $item['name'] ); ?></span>
												<?php if ( $show_counts ) : ?>
													<span class="as-fi-count" data-as-term-count="as_brand:<?php echo esc_attr( $item['slug'] ); ?>">
														<?php echo esc_html( $i18n->format_number( $item['count'] ) ); ?>
													</span>
												<?php endif; ?>
											</label>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						</section>
					<?php endif; ?>

					<?php
					/* -------------------------------------------
					 * 5. STOCK & SALE TOGGLES
					 * ----------------------------------------- */
					if ( ! isset( $s['show_status'] ) || 'yes' === $s['show_status'] ) :
						$group_index++;
						$is_open = ! $collapsible || $group_index <= $open_limit || ! empty( $filters['in_stock'] ) || ! empty( $filters['on_sale'] );
						?>
						<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="status">
							<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
								<span class="as-fg-title"><?php echo esc_html( AuraShop_I18n::t( 'stock_status' ) ); ?></span>
								<?php if ( $collapsible ) : ?>
									<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
								<?php endif; ?>
							</button>
							<div class="as-fg-body">
								<div class="as-switch-list">
									<label class="as-switch-row">
										<input type="checkbox" name="in_stock" value="1" <?php checked( $facets['status']['in_stock']['checked'] ); ?> data-as-filter-input />
										<span class="as-switch-ui"></span>
										<span class="as-fi-label"><?php echo esc_html( $facets['status']['in_stock']['label'] ); ?></span>
										<?php if ( $show_counts ) : ?>
											<span class="as-fi-count" data-as-term-count="status:in_stock">
												<?php echo esc_html( $i18n->format_number( $facets['status']['in_stock']['count'] ) ); ?>
											</span>
										<?php endif; ?>
									</label>

									<?php if ( $facets['status']['on_sale']['count'] > 0 || $facets['status']['on_sale']['checked'] ) : ?>
										<label class="as-switch-row">
											<input type="checkbox" name="on_sale" value="1" <?php checked( $facets['status']['on_sale']['checked'] ); ?> data-as-filter-input />
											<span class="as-switch-ui"></span>
											<span class="as-fi-label"><?php echo esc_html( $facets['status']['on_sale']['label'] ); ?></span>
											<?php if ( $show_counts ) : ?>
												<span class="as-fi-count" data-as-term-count="status:on_sale">
													<?php echo esc_html( $i18n->format_number( $facets['status']['on_sale']['count'] ) ); ?>
												</span>
											<?php endif; ?>
										</label>
									<?php endif; ?>
									<?php if ( ! empty( $facets['status']['featured']['count'] ) || ! empty( $facets['status']['featured']['checked'] ) ) : ?>
										<label class="as-switch-row">
											<input type="checkbox" name="featured" value="1" <?php checked( ! empty( $facets['status']['featured']['checked'] ) ); ?> data-as-filter-input />
											<span class="as-switch-ui"></span>
											<span class="as-fi-label"><?php echo esc_html( $facets['status']['featured']['label'] ); ?></span>
											<?php if ( $show_counts ) : ?>
												<span class="as-fi-count" data-as-term-count="status:featured">
													<?php echo esc_html( $i18n->format_number( $facets['status']['featured']['count'] ) ); ?>
												</span>
											<?php endif; ?>
										</label>
									<?php endif; ?>
								</div>
							</div>
						</section>
					<?php endif; ?>

					<?php
					/* -------------------------------------------
					 * 6. CUSTOMER RATING
					 * ----------------------------------------- */
					if ( ! empty( $facets['ratings'] ) ) :
						$group_index++;
						$is_open = ! $collapsible || $group_index <= $open_limit || ! empty( $filters['rating'] );
						?>
						<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="rating">
							<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
								<span class="as-fg-title"><?php echo esc_html( AuraShop_I18n::t( 'rating' ) ); ?></span>
								<?php if ( $collapsible ) : ?>
									<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
								<?php endif; ?>
							</button>
							<div class="as-fg-body">
								<ul class="as-fi-list as-fi-ratings">
									<?php foreach ( $facets['ratings'] as $r_item ) : ?>
										<li class="as-fi-item">
											<label class="as-fi-row">
												<input type="checkbox"
													name="rating_filter"
													value="<?php echo esc_attr( $r_item['stars'] ); ?>"
													<?php checked( $r_item['checked'] ); ?>
													data-as-filter-input />
												<span class="as-custom-check"></span>
												<span class="as-rating-stars" aria-hidden="true">
													<?php
													$filled_cnt = max( 0, min( 5, (int) $r_item['stars'] ) );
													for ( $si = 1; $si <= 5; $si++ ) {
														$fill_attr = ( $si <= $filled_cnt ) ? 'currentColor' : 'none';
														echo '<svg width="13" height="13" viewBox="0 0 24 24" fill="' . $fill_attr . '" stroke="currentColor" stroke-width="1.7" stroke-linejoin="round"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
													}
													?>
												</span>
												<span class="as-fi-label as-muted-sm"><?php echo esc_html( AuraShop_I18n::t( 'and_up' ) ); ?></span>
												<?php if ( $show_counts ) : ?>
													<span class="as-fi-count" data-as-term-count="rating:<?php echo esc_attr( $r_item['stars'] ); ?>">
														<?php echo esc_html( $i18n->format_number( $r_item['count'] ) ); ?>
													</span>
												<?php endif; ?>
											</label>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						</section>
					<?php endif; ?>

					<?php
					/* -------------------------------------------
					 * 7. TAGS
					 * ----------------------------------------- */
					if ( ! empty( $facets['tags'] ) ) :
						$group_index++;
						$is_open = ! $collapsible || $group_index <= $open_limit || ! empty( $filters['tags'] );
						?>
						<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="tags">
							<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
								<span class="as-fg-title"><?php echo esc_html( AuraShop_I18n::t( 'tags' ) ); ?></span>
								<?php if ( $collapsible ) : ?>
									<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
								<?php endif; ?>
							</button>
							<div class="as-fg-body">
								<div class="as-fi-list as-fi-buttons">
									<?php foreach ( $facets['tags'] as $item ) : ?>
										<label class="as-btn-pill <?php echo $item['checked'] ? 'is-checked' : ''; ?>">
											<input type="checkbox"
												name="as_tag"
												value="<?php echo esc_attr( $item['slug'] ); ?>"
												<?php checked( $item['checked'] ); ?>
												data-as-filter-input />
											<span class="as-pill-txt">#<?php echo esc_html( $item['name'] ); ?></span>
										</label>
									<?php endforeach; ?>
								</div>
							</div>
						</section>
					<?php endif; ?>

					<?php
					/* -------------------------------------------
					 * 7B. CUSTOM USER FILTER GROUPS (Meta / Custom Taxonomy)
					 * ----------------------------------------- */
					if ( ! empty( $facets['custom_groups'] ) ) :
						foreach ( $facets['custom_groups'] as $cg ) :
							if ( empty( $cg['items'] ) ) {
								continue;
							}
							$group_index++;
							$param_name    = $cg['param_name'];
							$has_selection = false;
							foreach ( $cg['items'] as $ci ) {
								if ( ! empty( $ci['checked'] ) ) {
									$has_selection = true;
									break;
								}
							}
							$is_open = ! $collapsible || $group_index <= $open_limit || $has_selection;
							$dtype   = $cg['display_type'];
							?>
							<section class="as-filter-group <?php echo $is_open ? 'is-open' : 'is-collapsed'; ?>" data-as-group="<?php echo esc_attr( $cg['id'] ); ?>">
								<button type="button" class="as-btn-reset as-fg-header" <?php echo $collapsible ? 'data-as-toggle-group' : ''; ?>>
									<span class="as-fg-title"><?php echo esc_html( $cg['label'] ); ?></span>
									<?php if ( $collapsible ) : ?>
										<svg class="as-svg-icon as-fg-chevron" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
									<?php endif; ?>
								</button>
								<div class="as-fg-body">
									<?php if ( 'button' === $dtype ) : ?>
										<div class="as-fi-list as-fi-buttons">
											<?php foreach ( $cg['items'] as $item ) : ?>
												<label class="as-btn-pill <?php echo ! empty( $item['checked'] ) ? 'is-checked' : ''; ?> <?php echo ( 0 === $item['count'] && empty( $item['checked'] ) ) ? 'is-disabled' : ''; ?>">
													<input type="checkbox" name="<?php echo esc_attr( $param_name ); ?>" value="<?php echo esc_attr( $item['slug'] ); ?>" <?php checked( ! empty( $item['checked'] ) ); ?> <?php disabled( 0 === $item['count'] && empty( $item['checked'] ) ); ?> data-as-filter-input />
													<span class="as-pill-txt"><?php echo esc_html( $item['name'] ); ?></span>
													<?php if ( $show_counts ) : ?>
														<small class="as-pill-cnt" data-as-term-count="<?php echo esc_attr( $param_name . ':' . $item['slug'] ); ?>"><?php echo esc_html( $i18n->format_number( $item['count'] ) ); ?></small>
													<?php endif; ?>
												</label>
											<?php endforeach; ?>
										</div>
									<?php else : ?>
										<ul class="as-fi-list as-fi-checkboxes">
											<?php foreach ( $cg['items'] as $item ) : ?>
												<li class="as-fi-item <?php echo ( 0 === $item['count'] && empty( $item['checked'] ) ) ? 'is-disabled' : ''; ?>">
													<label class="as-fi-row">
														<input type="checkbox" name="<?php echo esc_attr( $param_name ); ?>" value="<?php echo esc_attr( $item['slug'] ); ?>" <?php checked( ! empty( $item['checked'] ) ); ?> <?php disabled( 0 === $item['count'] && empty( $item['checked'] ) ); ?> data-as-filter-input />
														<span class="as-custom-check"></span>
														<span class="as-fi-label"><?php echo esc_html( $item['name'] ); ?></span>
														<?php if ( $show_counts ) : ?>
															<span class="as-fi-count" data-as-term-count="<?php echo esc_attr( $param_name . ':' . $item['slug'] ); ?>"><?php echo esc_html( $i18n->format_number( $item['count'] ) ); ?></span>
														<?php endif; ?>
													</label>
												</li>
											<?php endforeach; ?>
										</ul>
									<?php endif; ?>
								</div>
							</section>
							<?php
						endforeach;
					endif;
					?>

				</div>

				<!-- Drawer Sticky Footer -->
				<div class="as-fp-footer">
					<div class="as-fp-footer-row">
						<button type="button" class="as-btn-reset as-fp-footer-reset <?php echo empty( $facets['active_chips'] ) ? 'is-hidden' : ''; ?>" data-as-clear-all>
							<?php echo esc_html( AuraShop_I18n::t( 'clear_all' ) ); ?>
						</button>
						<button type="button" class="as-btn-reset as-fp-apply-btn" data-as-close-drawer>
							<span><?php echo esc_html( AuraShop_I18n::t( 'show_results' ) ); ?></span>
							<span class="as-apply-count">(<span data-as-total-pill><?php echo esc_html( $i18n->format_number( $facets['total_filtered'] ) ); ?></span>)</span>
						</button>
					</div>
				</div>

			</aside>
		</div>
		<?php
			echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			if ( class_exists( '\WSP_Elementor_Product\Plugin' ) ) {
				\WSP_Elementor_Product\Plugin::record_diagnostic_error( $e, 'aurashop_smart_filter::render' );
				if ( \WSP_Elementor_Product\Plugin::can_show_admin_diagnostic() ) {
					echo \WSP_Elementor_Product\Plugin::render_admin_diagnostic_box( $e, 'Smart Shop Filter' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		}
	}
}
