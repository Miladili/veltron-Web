<?php
/**
 * Full WooCommerce Single Product Elementor Widget.
 * Minimalist Luxury Editorial Design (Likadeo / WoodMart / WCBoost Compatible).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;

defined( 'ABSPATH' ) || exit;

class Full_Product_Widget extends Widget_Base {

	/**
	 * Widget name slug.
	 */
	public function get_name(): string {
		return 'wsp_full_product';
	}

	/**
	 * Widget title in Elementor panel.
	 */
	public function get_title(): string {
		return __( 'Veltron Full WooCommerce Product', 'wsp-elementor-product' );
	}

	/**
	 * Widget icon.
	 */
	public function get_icon(): string {
		return 'eicon-single-product';
	}

	/**
	 * Widget categories.
	 *
	 * @return array<int, string>
	 */
	public function get_categories(): array {
		return array( 'wsp-product-pro', 'woocommerce-elements', 'general' );
	}

	/**
	 * Search keywords in Elementor.
	 *
	 * @return array<int, string>
	 */
	public function get_keywords(): array {
		return array(
			'woocommerce',
			'product',
			'single product',
			'variable',
			'swatches',
			'wcboost',
			'woodmart',
			'luxury',
			'minimal',
			'محصول',
			'ووکامرس',
			'وودمارت',
		);
	}

	/**
	 * Style dependencies (widget core CSS is printed inline in <head> / pre-render for zero-FOUC).
	 *
	 * @return array<int, string>
	 */
	public function get_style_depends(): array {
		$deps = array();
		if ( Woodmart_Compat::is_wcboost_active() && wp_style_is( 'wcboost-variation-swatches', 'registered' ) ) {
			$deps[] = 'wcboost-variation-swatches';
		}
		return $deps;
	}

	/**
	 * Disable Elementor static element caching so product, stock, and Polylang language stay dynamic.
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Script dependencies.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		$deps = array( 'wsp-frontend' );
		if ( wp_script_is( 'wc-add-to-cart-variation', 'registered' ) ) {
			$deps[] = 'wc-add-to-cart-variation';
		}
		if ( Woodmart_Compat::is_wcboost_active() && wp_script_is( 'wcboost-variation-swatches', 'registered' ) ) {
			$deps[] = 'wcboost-variation-swatches';
		}
		return $deps;
	}

	/**
	 * Fetch published WooCommerce products for Elementor select control (editor only).
	 *
	 * @return array<string, string>
	 */
	private function get_products_select_options(): array {
		$options = array( '' => __( '— Auto (Latest Variable Product) —', 'wsp-elementor-product' ) );

		if ( ! is_admin() && ! Plugin::is_elementor_editor() ) {
			return $options;
		}

		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 80,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		foreach ( $products as $prod ) {
			if ( ! $prod instanceof \WC_Product ) {
				continue;
			}
			$type_label                          = ucfirst( $prod->get_type() );
			$options[ (string) $prod->get_id() ] = sprintf(
				'#%d — %s (%s)',
				$prod->get_id(),
				$prod->get_name(),
				$type_label
			);
		}

		return $options;
	}

	/**
	 * Register widget controls.
	 */
	protected function register_controls(): void {
		$this->register_content_source_controls();
		$this->register_content_layout_controls();
		$this->register_content_gallery_controls();
		$this->register_content_swatches_atc_controls();
		$this->register_content_shipping_bar_controls();
		$this->register_content_notices_controls();
		$this->register_content_highlights_trust_controls();
		$this->register_content_tabs_controls();
		$this->register_content_related_controls();
		$this->register_content_labels_controls();

		$this->register_style_global_controls();
		$this->register_style_gallery_controls();
		$this->register_style_summary_controls();
		$this->register_style_swatches_controls();
		$this->register_style_buttons_controls();
		$this->register_style_shipping_bar_controls();
		$this->register_style_notices_controls();
		$this->register_style_tabs_controls();
		$this->register_style_related_controls();
	}

	/**
	 * Content: Product Source.
	 */
	private function register_content_source_controls(): void {
		$this->start_controls_section(
			'section_product_source',
			array(
				'label' => __( 'Product Source & Preview', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'product_source',
			array(
				'label'   => __( 'Product Source', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'current',
				'options' => array(
					'current' => __( 'Current Product (Single Product / Theme Layout)', 'wsp-elementor-product' ),
					'custom'  => __( 'Specific Product (Landing / Custom Page)', 'wsp-elementor-product' ),
				),
			)
		);

		$product_options = $this->get_products_select_options();

		$this->add_control(
			'custom_product_id',
			array(
				'label'     => __( 'Select Target Product', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT2,
				'options'   => $product_options,
				'default'   => '',
				'condition' => array(
					'product_source' => 'custom',
				),
			)
		);

		$this->add_control(
			'preview_product_id',
			array(
				'label'       => __( 'Editor Preview Product', 'wsp-elementor-product' ),
				'description' => __( 'Used only inside Elementor Editor / Theme Layout Builder preview.', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $product_options,
				'default'     => '',
				'condition'   => array(
					'product_source' => 'current',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Layout & Section Visibility.
	 */
	private function register_content_layout_controls(): void {
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => __( 'Layout & Page Sections', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'design_preset',
			array(
				'label'       => __( 'Design Preset', 'wsp-elementor-product' ),
				'description' => __( 'Choose a built-in layout & surface theme for your single product page. When Global Override is enabled in Dashboard & Modules, the Dashboard preset takes priority.', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'bento',
				'options'     => array(
					'bento'           => __( 'Modern Bento Studio', 'wsp-elementor-product' ),
					'editorial'       => __( 'Minimalist Editorial', 'wsp-elementor-product' ),
					'classic'         => __( 'Classic Sharp Heritage', 'wsp-elementor-product' ),
					'obsidian_luxe'   => __( 'Obsidian Velvet Dark', 'wsp-elementor-product' ),
					'nordic_glass'    => __( 'Nordic Frost Minimal', 'wsp-elementor-product' ),
					'grocery_fresh'   => __( 'Fresh Market & Grocery (Industry)', 'wsp-elementor-product' ),
					'bistro_warm'     => __( 'Bistro, Restaurant & Cafe (Industry)', 'wsp-elementor-product' ),
					'perfume_atelier' => __( 'Perfume & Fragrance Atelier (Industry)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'gallery_position',
			array(
				'label'   => __( 'Gallery Side', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::CHOOSE,
				'default' => 'start',
				'toggle'  => false,
				'options' => array(
					'start' => array(
						'title' => __( 'Start (Right in RTL / Left in LTR)', 'wsp-elementor-product' ),
						'icon'  => 'eicon-h-align-right',
					),
					'end'   => array(
						'title' => __( 'End (Left in RTL / Right in LTR)', 'wsp-elementor-product' ),
						'icon'  => 'eicon-h-align-left',
					),
				),
			)
		);

		$this->add_responsive_control(
			'gallery_width',
			array(
				'label'      => __( 'Gallery Column Width (%)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( '%' ),
				'range'      => array(
					'%' => array(
						'min' => 35,
						'max' => 65,
					),
				),
				'default'    => array(
					'unit' => '%',
					'size' => 50,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-gallery-col-width: {{SIZE}}%;',
				),
			)
		);

		$this->add_responsive_control(
			'column_gap',
			array(
				'label'      => __( 'Columns Gap', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 16,
						'max' => 84,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 48,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-hero-gap: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'sticky_gallery',
			array(
				'label'        => __( 'Sticky Gallery on Scroll', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'heading_sections_toggle',
			array(
				'label'     => __( 'Visible Sections', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$toggles = array(
			'show_breadcrumbs'         => array( __( 'Breadcrumbs', 'wsp-elementor-product' ), 'yes' ),
			'show_prev_next'           => array( __( 'Prev / Next Product Links', 'wsp-elementor-product' ), 'yes' ),
			'show_brand'               => array( __( 'Brand / Primary Category Eyebrow', 'wsp-elementor-product' ), 'yes' ),
			'show_rating'              => array( __( 'Star Rating & Review Count', 'wsp-elementor-product' ), 'yes' ),
			'show_stock_badge'         => array( __( 'Stock Status Indicator', 'wsp-elementor-product' ), 'yes' ),
			'show_short_desc'          => array( __( 'Short Description', 'wsp-elementor-product' ), 'yes' ),
			'show_highlights'          => array( __( 'Key Specs / Highlights', 'wsp-elementor-product' ), 'yes' ),
			'show_meta'                => array( __( 'SKU, Categories & Tags', 'wsp-elementor-product' ), 'yes' ),
			'show_sticky_atc'          => array( __( 'Sticky Add-to-Cart Floating Bar', 'wsp-elementor-product' ), 'yes' ),
			'hide_geolocation_notices' => array( __( 'Hide Geolocation & Theme Location Boxes', 'wsp-elementor-product' ), 'yes' ),
		);

		foreach ( $toggles as $key => $cfg ) {
			$this->add_control(
				$key,
				array(
					'label'        => $cfg[0],
					'type'         => Controls_Manager::SWITCHER,
					'default'      => $cfg[1],
					'return_value' => 'yes',
				)
			);
		}

		$this->add_control(
			'prev_next_style',
			array(
				'label'     => __( 'Prev / Next Navigation Style', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'compact_hover',
				'options'   => array(
					'compact_hover' => __( 'Luxury Segmented Pill + Hover Card Preview', 'wsp-elementor-product' ),
					'inline_cards'  => __( 'Compact Mini Product Cards (Always Visible)', 'wsp-elementor-product' ),
					'arrows_only'   => __( 'Minimal Prev / Next Arrows', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_prev_next' => 'yes',
				),
				'separator' => 'before',
			)
		);

		$this->add_control(
			'stock_position',
			array(
				'label'     => __( 'Stock Badge Placement', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'price_row',
				'options'   => array(
					'price_row' => __( 'Inline Next to Price (Recommended)', 'wsp-elementor-product' ),
					'above_atc' => __( 'Inside Purchase Card Above Add-to-Cart', 'wsp-elementor-product' ),
					'top'       => __( 'Top Summary Header', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_stock_badge' => 'yes',
				),
			)
		);

		$this->add_control(
			'category_position',
			array(
				'label'   => __( 'Category Placement', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'meta_bar',
				'options' => array(
					'meta_bar'    => __( 'Compact Meta Bar & Breadcrumbs (Clean)', 'wsp-elementor-product' ),
					'above_title' => __( 'Eyebrow Above Title + Meta Bar', 'wsp-elementor-product' ),
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Gallery & Badges.
	 */
	private function register_content_gallery_controls(): void {
		$this->start_controls_section(
			'section_gallery',
			array(
				'label' => __( 'Gallery, Zoom & Badges', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'thumbs_position',
			array(
				'label'   => __( 'Thumbnails Position', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'bottom',
				'options' => array(
					'bottom' => __( 'Bottom Strip', 'wsp-elementor-product' ),
					'start'  => __( 'Side (Start)', 'wsp-elementor-product' ),
					'end'    => __( 'Side (End)', 'wsp-elementor-product' ),
					'none'   => __( 'Hide Thumbnails', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'gallery_aspect_ratio',
			array(
				'label'   => __( 'Main Image Aspect Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1-1',
				'options' => array(
					'auto' => __( 'Original / Natural', 'wsp-elementor-product' ),
					'1-1'  => __( '1:1 Square', 'wsp-elementor-product' ),
					'4-5'  => __( '4:5 Fashion / Portrait', 'wsp-elementor-product' ),
					'3-4'  => __( '3:4 Tall Portrait', 'wsp-elementor-product' ),
					'4-3'  => __( '4:3 Landscape', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'gallery_image_fit',
			array(
				'label'     => __( 'Image Fit', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'contain',
				'options'   => array(
					'contain' => __( 'Contain (Show full product)', 'wsp-elementor-product' ),
					'cover'   => __( 'Cover (Fill frame)', 'wsp-elementor-product' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .wsp-gallery-slide img' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'blend_white_bg',
			array(
				'label'        => __( 'Studio Cutout Mode (Remove White Photo Backgrounds)', 'wsp-elementor-product' ),
				'description'  => __( 'Seamlessly blends plain white JPEG product backgrounds onto the soft studio gradient.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enable_zoom',
			array(
				'label'        => __( 'Hover Image Zoom', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enable_lightbox',
			array(
				'label'        => __( 'Lightbox Popup Modal', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enable_variation_gallery_swap',
			array(
				'label'        => __( 'Dynamic Variation Gallery Swap', 'wsp-elementor-product' ),
				'description'  => __( 'Automatically switches gallery images & variation galleries when a variation is selected.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'instant_attribute_image_preview',
			array(
				'label'        => __( 'Instant Image Preview on Single Swatch Click', 'wsp-elementor-product' ),
				'description'  => __( 'When a user clicks a color/image swatch before choosing a size, preview that option image right away.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_sale_badge',
			array(
				'label'        => __( 'Show Discount / Sale Badge', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'sale_badge_mode',
			array(
				'label'     => __( 'Sale Badge Format', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'percent',
				'options'   => array(
					'percent' => __( 'Percentage (e.g. 25%)', 'wsp-elementor-product' ),
					'text'    => __( 'Text Only (Sale)', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_sale_badge' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_new_badge',
			array(
				'label'        => __( 'Show "New" Badge', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'new_badge_days',
			array(
				'label'     => __( 'Days Considered New', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 180,
				'default'   => 14,
				'condition' => array(
					'show_new_badge' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_video_button',
			array(
				'label'        => __( 'Show Product Video Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'custom_video_url',
			array(
				'label'       => __( 'Product Video URL (Optional)', 'wsp-elementor-product' ),
				'description' => __( 'Supports YouTube, Vimeo, Aparat, or MP4 URL. Leaves empty to auto-read product video meta.', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'https://www.youtube.com/watch?v=...',
				'condition'   => array(
					'show_video_button' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: WCBoost Swatches, Size Guide & Add to Cart.
	 */
	private function register_content_swatches_atc_controls(): void {
		$this->start_controls_section(
			'section_swatches_atc',
			array(
				'label' => __( 'WCBoost Swatches, Size Guide & Cart', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'auto_select_first_variation',
			array(
				'label'        => __( 'Auto-Select First In-Stock Variation', 'wsp-elementor-product' ),
				'description'  => __( 'Automatically selects the first available in-stock variation and displays its live stock, price, and SKU on load.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'swatch_layout',
			array(
				'label'   => __( 'Attributes Row Layout', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'stacked',
				'options' => array(
					'stacked' => __( 'Minimal Stacked (Label Top, Swatches Below)', 'wsp-elementor-product' ),
					'inline'  => __( 'Side-by-Side (Label + Swatches)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'image_swatch_fit',
			array(
				'label'     => __( 'Image Swatch Fit', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cover',
				'options'   => array(
					'cover'   => __( 'Cover (Fill Swatch Box)', 'wsp-elementor-product' ),
					'contain' => __( 'Contain (Best for Cutout Jewelry & Watches)', 'wsp-elementor-product' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page .wcboost-variation-swatches--image .wcboost-variation-swatches__item img' => 'object-fit: {{VALUE}} !important;',
				),
			)
		);

		$this->add_responsive_control(
			'image_swatch_width',
			array(
				'label'      => __( 'Image Swatch Width (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 100,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 60,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-img-swatch-w: {{SIZE}}px;',
				),
			)
		);

		$this->add_responsive_control(
			'image_swatch_height',
			array(
				'label'      => __( 'Image Swatch Height (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 30,
						'max' => 110,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 60,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-img-swatch-h: {{SIZE}}px;',
				),
			)
		);

		$this->add_responsive_control(
			'color_swatch_size',
			array(
				'label'      => __( 'Color Swatch Size (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 20,
						'max' => 56,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 32,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-color-swatch-size: {{SIZE}}px;',
				),
			)
		);

		$this->add_responsive_control(
			'button_swatch_height',
			array(
				'label'      => __( 'Size / Button Swatch Height (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 28,
						'max' => 56,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 40,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-btn-swatch-h: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'swatch_radius',
			array(
				'label'      => __( 'Swatch Border Radius (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-swatch-radius: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'swatch_gap',
			array(
				'label'      => __( 'Swatches Gap (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 4,
						'max' => 24,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 10,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-swatch-gap: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'swatch_active_checkmark',
			array(
				'label'        => __( 'Show Active Checkmark on Image/Color Swatches', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'mark_out_of_stock_swatches',
			array(
				'label'        => __( 'Mark Out-of-Stock Swatches', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enhance_fallback_selects',
			array(
				'label'        => __( 'Fallback Swatches for Non-WCBoost Selects', 'wsp-elementor-product' ),
				'description'  => __( 'Renders minimal pill buttons for any attribute dropdown not already converted by WCBoost.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'heading_size_guide',
			array(
				'label'     => __( 'Size Guide Modal', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'show_size_guide',
			array(
				'label'        => __( 'Show Size Guide Link', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'size_guide_source',
			array(
				'label'     => __( 'Size Guide Source', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto_woodmart',
				'options'   => array(
					'auto_woodmart' => __( 'Theme Product/Category Size Guide (Fallback to Custom)', 'wsp-elementor-product' ),
					'custom'        => __( 'Always Use Custom Content Below', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_size_guide' => 'yes',
				),
			)
		);

		$this->add_control(
			'size_guide_content',
			array(
				'label'     => __( 'Custom Size Guide Content / Table', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => '',
				'condition' => array(
					'show_size_guide' => 'yes',
				),
			)
		);

		$this->add_control(
			'heading_atc_controls',
			array(
				'label'     => __( 'Cart & Action Buttons', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'enable_ajax_atc',
			array(
				'label'        => __( 'Enable AJAX Add to Cart (No Page Reload)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'open_side_cart_on_atc',
			array(
				'label'        => __( 'Open Side Cart Drawer After Adding', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'enable_ajax_atc' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_qty_stepper',
			array(
				'label'        => __( 'Show +/- Quantity Stepper', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_buy_now',
			array(
				'label'        => __( 'Show Direct Checkout (Buy Now) Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_gift_wrap',
			array(
				'label'        => __( 'Show Category-Aware Gift Wrapping & Cards', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'gift_wrap_position',
			array(
				'label'     => __( 'Gift Wrapping Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'global',
				'options'   => array(
					'global'    => __( 'Follow Veltron Commerce Global Setting', 'wsp-elementor-product' ),
					'above_atc' => __( 'Above Add to Cart Button', 'wsp-elementor-product' ),
					'below_atc' => __( 'Below Add to Cart Button', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_gift_wrap' => 'yes' ),
			)
		);

		$this->add_control(
			'show_loyalty_earn_badge',
			array(
				'label'        => __( 'Show Loyalty Points Earn Badge', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_wishlist',
			array(
				'label'        => __( 'Show Wishlist Button (Built-in)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_share',
			array(
				'label'        => __( 'Show Share / Copy Link', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Advanced Free Shipping Progress Bar.
	 */
	private function register_content_shipping_bar_controls(): void {
		$this->start_controls_section(
			'section_shipping_bar',
			array(
				'label' => __( 'Free Shipping Progress Bar', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_free_shipping_bar',
			array(
				'label'        => __( 'Show Free Shipping Progress Bar', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'free_shipping_position',
			array(
				'label'     => __( 'Placement', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'below_atc',
				'options'   => array(
					'below_atc'   => __( 'Below Add-to-Cart Button (Recommended)', 'wsp-elementor-product' ),
					'above_atc'   => __( 'Inside Purchase Card Above Options', 'wsp-elementor-product' ),
					'below_price' => __( 'Inside Price Card', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_free_shipping_bar' => 'yes',
				),
			)
		);

		$this->add_control(
			'free_shipping_source',
			array(
				'label'     => __( 'Threshold Source', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto_wc',
				'options'   => array(
					'auto_wc' => __( 'Auto from WooCommerce Shipping Zones (With Fallback)', 'wsp-elementor-product' ),
					'custom'  => __( 'Custom Amount Below', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_free_shipping_bar' => 'yes',
				),
			)
		);

		$this->add_control(
			'free_shipping_threshold',
			array(
				'label'       => __( 'Free Shipping Threshold / Fallback Amount', 'wsp-elementor-product' ),
				'description' => __( 'Used directly in Custom mode, or as fallback if WooCommerce Shipping Zones have no Free Shipping minimum set.', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'step'        => 0.5,
				'default'     => 50,
				'condition'   => array(
					'show_free_shipping_bar' => 'yes',
				),
			)
		);

		$this->add_control(
			'free_shipping_include_tax',
			array(
				'label'        => __( 'Calculate Cart Subtotal Including Tax', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_free_shipping_bar' => 'yes',
				),
			)
		);

		$this->add_control(
			'free_shipping_preview_product',
			array(
				'label'        => __( 'Live Preview With Selected Product & Qty', 'wsp-elementor-product' ),
				'description'  => __( 'Displays a dashed preview bar and live estimator as the shopper changes quantity or variations.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_free_shipping_bar' => 'yes',
				),
			)
		);

		$this->add_control(
			'free_shipping_hide_empty',
			array(
				'label'        => __( 'Hide When Cart Is Empty', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'condition'    => array(
					'show_free_shipping_bar' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Key Highlights & Trust Badges.
	 */
	private function register_content_highlights_trust_controls(): void {
		$this->start_controls_section(
			'section_highlights_trust',
			array(
				'label' => __( 'Product Highlights & Trust Strip', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'highlights_source',
			array(
				'label'     => __( 'Key Highlights Source', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto_attributes',
				'options'   => array(
					'auto_attributes' => __( 'Auto from Product Attributes', 'wsp-elementor-product' ),
					'custom'          => __( 'Custom Items Only', 'wsp-elementor-product' ),
					'both'            => __( 'Both Product Attributes + Custom', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_highlights' => 'yes',
				),
			)
		);

		$this->add_control(
			'highlights_max_auto',
			array(
				'label'     => __( 'Max Auto Attributes Shown', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 12,
				'default'   => 4,
				'condition' => array(
					'show_highlights'   => 'yes',
					'highlights_source' => array( 'auto_attributes', 'both' ),
				),
			)
		);

		$highlights_rep = new Repeater();
		$highlights_rep->add_control(
			'label',
			array(
				'label'   => __( 'Feature Label', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Material', 'wsp-elementor-product' ),
			)
		);
		$highlights_rep->add_control(
			'value',
			array(
				'label'   => __( 'Feature Value', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( '100% Organic Cotton', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'custom_highlights',
			array(
				'label'       => __( 'Custom Highlights', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $highlights_rep->get_controls(),
				'title_field' => '{{{ label }}}: {{{ value }}}',
				'condition'   => array(
					'show_highlights'   => 'yes',
					'highlights_source' => array( 'custom', 'both' ),
				),
			)
		);

		$this->add_control(
			'show_trust_badges',
			array(
				'label'        => __( 'Show Minimalist Trust Strip', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$trust_rep = new Repeater();
		$trust_rep->add_control(
			'icon_type',
			array(
				'label'   => __( 'Badge Icon', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'shield',
				'options' => array(
					'shield'  => __( 'Authenticity Shield', 'wsp-elementor-product' ),
					'truck'   => __( 'Fast Delivery Truck', 'wsp-elementor-product' ),
					'refresh' => __( 'Return Guarantee', 'wsp-elementor-product' ),
					'card'    => __( 'Secure Payment', 'wsp-elementor-product' ),
					'support' => __( '24/7 Support', 'wsp-elementor-product' ),
				),
			)
		);
		$trust_rep->add_control(
			'title',
			array(
				'label'   => __( 'Title', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Original Guarantee', 'wsp-elementor-product' ),
			)
		);
		$trust_rep->add_control(
			'subtitle',
			array(
				'label'   => __( 'Subtitle', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( '100% Authentic', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'trust_badges',
			array(
				'label'       => __( 'Trust Badges List', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $trust_rep->get_controls(),
				'title_field' => '{{{ title }}}',
				'default'     => array(
					array(
						'icon_type' => 'shield',
						'title'     => __( 'Authenticity Guarantee', 'wsp-elementor-product' ),
						'subtitle'  => __( '100% Genuine Quality', 'wsp-elementor-product' ),
					),
					array(
						'icon_type' => 'truck',
						'title'     => __( 'Express Shipping', 'wsp-elementor-product' ),
						'subtitle'  => __( 'Nationwide Delivery', 'wsp-elementor-product' ),
					),
					array(
						'icon_type' => 'refresh',
						'title'     => __( '7-Day Return Policy', 'wsp-elementor-product' ),
						'subtitle'  => __( 'Easy Size Exchange', 'wsp-elementor-product' ),
					),
					array(
						'icon_type' => 'card',
						'title'     => __( 'Secure Payment', 'wsp-elementor-product' ),
						'subtitle'  => __( 'Encrypted Checkout', 'wsp-elementor-product' ),
					),
				),
				'condition'   => array(
					'show_trust_badges' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Product Tabs / Accordion.
	 */
	private function register_content_tabs_controls(): void {
		$this->start_controls_section(
			'section_tabs',
			array(
				'label' => __( 'Product Details Tabs & Reviews', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_tabs',
			array(
				'label'        => __( 'Show Details Tabs Section', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'tabs_layout',
			array(
				'label'     => __( 'Tabs Layout Mode', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'tabs',
				'options'   => array(
					'tabs'      => __( 'Architectural Underline (Compact)', 'wsp-elementor-product' ),
					'side_tabs' => __( 'Side-by-Side Split Rail (Ultra Compact)', 'wsp-elementor-product' ),
					'pills'     => __( 'Segmented Studio Pills', 'wsp-elementor-product' ),
					'accordion' => __( 'Accordion Collapsible Panels', 'wsp-elementor-product' ),
					'stacked'   => __( 'Stacked Open Sections', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_tabs' => 'yes',
				),
			)
		);

		$this->add_control(
			'mobile_accordion',
			array(
				'label'        => __( 'Convert Tabs to Accordion on Mobile', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_tabs'   => 'yes',
					'tabs_layout' => array( 'tabs', 'side_tabs', 'pills' ),
				),
			)
		);

		$this->add_control(
			'enable_desc_collapse',
			array(
				'label'        => __( 'Compact Long Description ("Read More" Toggle)', 'wsp-elementor-product' ),
				'description'  => __( 'Keeps tabs compact on load and expands smoothly when clicked.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_tabs'     => 'yes',
					'show_desc_tab' => 'yes',
				),
			)
		);

		$this->add_control(
			'reviews_form_collapsed',
			array(
				'label'        => __( 'Compact Review Form Behind Button', 'wsp-elementor-product' ),
				'description'  => __( 'Opens the review form cleanly on click instead of occupying vertical space.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_tabs'        => 'yes',
					'show_reviews_tab' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_desc_tab',
			array(
				'label'        => __( 'Description Tab', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_tabs' => 'yes' ),
			)
		);

		$this->add_control(
			'show_specs_tab',
			array(
				'label'        => __( 'Additional Information / Specs Tab', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_tabs' => 'yes' ),
			)
		);

		$this->add_control(
			'show_reviews_tab',
			array(
				'label'        => __( 'Customer Reviews Tab', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_tabs' => 'yes' ),
			)
		);

		$this->add_control(
			'review_allow_media',
			array(
				'label'        => __( 'Allow Photos & Videos in Reviews', 'wsp-elementor-product' ),
				'description'  => __( 'Lets customers attach photos and short videos directly inside the review form.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_tabs'        => 'yes',
					'show_reviews_tab' => 'yes',
				),
			)
		);

		$this->add_control(
			'review_show_emoji',
			array(
				'label'        => __( 'Show Emoji Picker in Review Form', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_tabs'        => 'yes',
					'show_reviews_tab' => 'yes',
				),
			)
		);

		$this->add_control(
			'review_moderation_mode',
			array(
				'label'       => __( 'Review Approval Rule', 'wsp-elementor-product' ),
				'description' => __( 'By default all new customer reviews stay hidden until approved in Veltron Commerce -> Reviews & Media.', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'always_moderate',
				'options'     => array(
					'always_moderate' => __( 'Require Admin Approval Before Publishing (Recommended)', 'wsp-elementor-product' ),
					'wordpress'       => __( 'Follow WordPress & WooCommerce Rules', 'wsp-elementor-product' ),
				),
				'condition'   => array(
					'show_tabs'        => 'yes',
					'show_reviews_tab' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_customer_media_gallery',
			array(
				'label'        => __( 'Show Customer Photos & Videos Showcase', 'wsp-elementor-product' ),
				'description'  => __( 'Automatically aggregates and displays every photo & video uploaded by customers.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'customer_media_position',
			array(
				'label'     => __( 'Customer Media Showcase Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'above_tabs',
				'options'   => array(
					'above_tabs' => __( 'Above Product Details Tabs (Recommended)', 'wsp-elementor-product' ),
					'below_tabs' => __( 'Below Product Details Tabs', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_customer_media_gallery' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_extra_tab',
			array(
				'label'        => __( 'Add Extra Custom Tab (e.g. Shipping & Care)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'condition'    => array( 'show_tabs' => 'yes' ),
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'extra_tab_title',
			array(
				'label'     => __( 'Extra Tab Title', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Shipping & Care', 'wsp-elementor-product' ),
				'condition' => array(
					'show_tabs'      => 'yes',
					'show_extra_tab' => 'yes',
				),
			)
		);

		$this->add_control(
			'extra_tab_content',
			array(
				'label'     => __( 'Extra Tab Content', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => '',
				'condition' => array(
					'show_tabs'      => 'yes',
					'show_extra_tab' => 'yes',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Upsells & Related Products.
	 */
	private function register_content_related_controls(): void {
		$this->start_controls_section(
			'section_related_upsells',
			array(
				'label' => __( 'Upsells & Related Carousel', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_upsells',
			array(
				'label'        => __( 'Show Upsell Products', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'upsells_limit',
			array(
				'label'     => __( 'Upsells Count', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 16,
				'default'   => 8,
				'condition' => array( 'show_upsells' => 'yes' ),
			)
		);

		$this->add_control(
			'show_related',
			array(
				'label'        => __( 'Show Related Products (2 Price Tiers)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'description'  => __( 'Configure Row 1 (Lower-Priced) and Row 2 (Higher-Priced) individually in the two sections directly below.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'related_layout_mode',
			array(
				'label'     => __( 'Display Layout', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'carousel',
				'options'   => array(
					'carousel' => __( 'Interactive Luxury Carousel', 'wsp-elementor-product' ),
					'grid'     => __( 'Static Grid', 'wsp-elementor-product' ),
				),
				'separator' => 'before',
			)
		);

		$this->add_responsive_control(
			'related_columns',
			array(
				'label'          => __( 'Slides / Columns Per View', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '4',
				'tablet_default' => '3',
				'mobile_default' => '2',
				'options'        => array(
					'1' => '1',
					'2' => '2',
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
				'selectors'      => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-rel-cols: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'related_gap',
			array(
				'label'      => __( 'Cards Gap (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 8,
						'max' => 40,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 18,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-rel-gap: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'related_arrows',
			array(
				'label'        => __( 'Carousel Prev / Next Arrows', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'related_layout_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'related_arrows_pos',
			array(
				'label'     => __( 'Arrows Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'header',
				'options'   => array(
					'header'  => __( 'Header Bar (Top End)', 'wsp-elementor-product' ),
					'overlay' => __( 'Floating Over Edges', 'wsp-elementor-product' ),
					'both'    => __( 'Both Header & Edges', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'related_layout_mode' => 'carousel',
					'related_arrows'      => 'yes',
				),
			)
		);

		$this->add_control(
			'related_dots',
			array(
				'label'        => __( 'Pagination Dots', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'related_layout_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'related_loop',
			array(
				'label'        => __( 'Infinite Loop', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'related_layout_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'related_autoplay',
			array(
				'label'        => __( 'Autoplay', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'condition'    => array( 'related_layout_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'related_autoplay_speed',
			array(
				'label'     => __( 'Autoplay Interval (ms)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1500,
				'max'       => 12000,
				'step'      => 250,
				'default'   => 4500,
				'condition' => array(
					'related_layout_mode' => 'carousel',
					'related_autoplay'    => 'yes',
				),
			)
		);

		$this->add_control(
			'heading_related_card_parts',
			array(
				'label'     => __( 'Card Elements', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'related_card_ratio',
			array(
				'label'   => __( 'Card Image Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1-1',
				'options' => array(
					'1-1' => __( '1:1 Square', 'wsp-elementor-product' ),
					'4-5' => __( '4:5 Portrait', 'wsp-elementor-product' ),
					'3-4' => __( '3:4 Tall', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'related_show_cat',
			array(
				'label'        => __( 'Show Product Category on Card', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'related_show_rating',
			array(
				'label'        => __( 'Show Star Rating on Card', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'related_show_wishlist',
			array(
				'label'        => __( 'Show Quick Wishlist Icon', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'related_show_atc',
			array(
				'label'        => __( 'Show Quick Add / Options Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();

		// Dedicated Row 1: Lower-Priced Related Products
		$this->start_controls_section(
			'section_related_low',
			array(
				'label'     => __( 'Related Row 1: Lower-Priced', 'wsp-elementor-product' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'show_related' => 'yes' ),
			)
		);

		$this->add_control(
			'show_related_low',
			array(
				'label'        => __( 'Enable Lower-Priced Row', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'related_low_title',
			array(
				'label'       => __( 'Row 1 Section Title', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'More Affordable Options', 'wsp-elementor-product' ),
				'condition'   => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_control(
			'related_low_subtitle',
			array(
				'label'       => __( 'Row 1 Badge / Subtitle', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Budget-Friendly', 'wsp-elementor-product' ),
				'condition'   => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_control(
			'related_low_rule',
			array(
				'label'     => __( 'Price Filter Rule', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'below_current',
				'options'   => array(
					'below_current'  => __( 'Lower Than Current Product Price', 'wsp-elementor-product' ),
					'custom_max'     => __( 'Up to Custom Max Price', 'wsp-elementor-product' ),
					'cheapest_split' => __( 'Cheaper Half of Related Pool', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_control(
			'related_low_max_price',
			array(
				'label'     => __( 'Custom Maximum Price', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 0,
				'step'      => 1,
				'default'   => 100,
				'condition' => array(
					'show_related_low' => 'yes',
					'related_low_rule' => 'custom_max',
				),
			)
		);

		$this->add_control(
			'related_low_limit',
			array(
				'label'     => __( 'Max Products in Row 1', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 16,
				'default'   => 8,
				'condition' => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_control(
			'related_low_sort',
			array(
				'label'     => __( 'Row 1 Sort Order', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'price_desc',
				'options'   => array(
					'price_desc' => __( 'Closest Below Current Price First', 'wsp-elementor-product' ),
					'price_asc'  => __( 'Lowest Price First', 'wsp-elementor-product' ),
					'rand'       => __( 'Random Order', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_control(
			'related_low_fallback',
			array(
				'label'        => __( 'Fallback if None Strictly Lower', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'description'  => __( 'Show same-priced or next cheapest alternatives when this product is already the lowest priced.', 'wsp-elementor-product' ),
				'condition'    => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_control(
			'related_low_layout',
			array(
				'label'     => __( 'Row 1 Layout Override', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'inherit',
				'options'   => array(
					'inherit'  => __( 'Inherit Shared Layout', 'wsp-elementor-product' ),
					'carousel' => __( 'Interactive Carousel', 'wsp-elementor-product' ),
					'grid'     => __( 'Static Grid', 'wsp-elementor-product' ),
				),
				'separator' => 'before',
				'condition' => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'related_low_columns',
			array(
				'label'          => __( 'Row 1 Columns Override', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => 'inherit',
				'tablet_default' => 'inherit',
				'mobile_default' => 'inherit',
				'options'        => array(
					'inherit' => __( 'Inherit Shared', 'wsp-elementor-product' ),
					'1'       => '1',
					'2'       => '2',
					'3'       => '3',
					'4'       => '4',
					'5'       => '5',
					'6'       => '6',
				),
				'condition'      => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->add_control(
			'related_low_accent',
			array(
				'label'     => __( 'Row 1 Badge Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-related-section--low' => '--wsp-row-pill-accent: {{VALUE}};',
				),
				'condition' => array( 'show_related_low' => 'yes' ),
			)
		);

		$this->end_controls_section();

		// Dedicated Row 2: Higher-Priced Related Products
		$this->start_controls_section(
			'section_related_high',
			array(
				'label'     => __( 'Related Row 2: Higher-Priced', 'wsp-elementor-product' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'show_related' => 'yes' ),
			)
		);

		$this->add_control(
			'show_related_high',
			array(
				'label'        => __( 'Enable Higher-Priced Row', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'related_high_title',
			array(
				'label'       => __( 'Row 2 Section Title', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Premium & Higher-Tier Picks', 'wsp-elementor-product' ),
				'condition'   => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_control(
			'related_high_subtitle',
			array(
				'label'       => __( 'Row 2 Badge / Subtitle', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Luxury Tier', 'wsp-elementor-product' ),
				'condition'   => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_control(
			'related_high_rule',
			array(
				'label'     => __( 'Price Filter Rule', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'above_current',
				'options'   => array(
					'above_current'   => __( 'Higher Than Current Product Price', 'wsp-elementor-product' ),
					'custom_min'      => __( 'From Custom Minimum Price', 'wsp-elementor-product' ),
					'expensive_split' => __( 'Higher-Priced Half of Related Pool', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_control(
			'related_high_min_price',
			array(
				'label'     => __( 'Custom Minimum Price', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 0,
				'step'      => 1,
				'default'   => 100,
				'condition' => array(
					'show_related_high' => 'yes',
					'related_high_rule' => 'custom_min',
				),
			)
		);

		$this->add_control(
			'related_high_limit',
			array(
				'label'     => __( 'Max Products in Row 2', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'max'       => 16,
				'default'   => 8,
				'condition' => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_control(
			'related_high_sort',
			array(
				'label'     => __( 'Row 2 Sort Order', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'price_asc',
				'options'   => array(
					'price_asc'  => __( 'Closest Above Current Price First', 'wsp-elementor-product' ),
					'price_desc' => __( 'Highest Price First', 'wsp-elementor-product' ),
					'rand'       => __( 'Random Order', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_control(
			'related_high_fallback',
			array(
				'label'        => __( 'Fallback if None Strictly Higher', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'description'  => __( 'Show remaining top-priced alternatives when this product is already the highest priced.', 'wsp-elementor-product' ),
				'condition'    => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_control(
			'related_high_layout',
			array(
				'label'     => __( 'Row 2 Layout Override', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'inherit',
				'options'   => array(
					'inherit'  => __( 'Inherit Shared Layout', 'wsp-elementor-product' ),
					'carousel' => __( 'Interactive Carousel', 'wsp-elementor-product' ),
					'grid'     => __( 'Static Grid', 'wsp-elementor-product' ),
				),
				'separator' => 'before',
				'condition' => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'related_high_columns',
			array(
				'label'          => __( 'Row 2 Columns Override', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => 'inherit',
				'tablet_default' => 'inherit',
				'mobile_default' => 'inherit',
				'options'        => array(
					'inherit' => __( 'Inherit Shared', 'wsp-elementor-product' ),
					'1'       => '1',
					'2'       => '2',
					'3'       => '3',
					'4'       => '4',
					'5'       => '5',
					'6'       => '6',
				),
				'condition'      => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->add_control(
			'related_high_accent',
			array(
				'label'     => __( 'Row 2 Badge Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-related-section--high' => '--wsp-row-pill-accent: {{VALUE}};',
				),
				'condition' => array( 'show_related_high' => 'yes' ),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Custom Labels (Optional Override).
	 */
	private function register_content_labels_controls(): void {
		$this->start_controls_section(
			'section_labels',
			array(
				'label' => __( 'Custom UI Texts (Optional)', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$labels = array(
			'label_add_to_cart'        => array( __( 'Add to Cart Button Text', 'wsp-elementor-product' ), __( 'Leave blank for default localized text', 'wsp-elementor-product' ) ),
			'label_buy_now'            => array( __( 'Buy Now Button Text', 'wsp-elementor-product' ), '' ),
			'label_size_guide'         => array( __( 'Size Guide Link Text', 'wsp-elementor-product' ), '' ),
			'label_clear_swatch'       => array( __( 'Clear Options Text', 'wsp-elementor-product' ), '' ),
			'label_highlights'         => array( __( 'Key Highlights Heading', 'wsp-elementor-product' ), '' ),
			'label_upsells'            => array( __( 'Upsells Section Title', 'wsp-elementor-product' ), '' ),
			'label_related'            => array( __( 'Related Products Section Title', 'wsp-elementor-product' ), '' ),
			'label_free_shipping_msg'  => array( __( 'Free Shipping Remaining Text', 'wsp-elementor-product' ), __( 'Use {remaining} placeholder, e.g. Add {remaining} more!', 'wsp-elementor-product' ) ),
			'label_free_shipping_done' => array( __( 'Free Shipping Unlocked Text', 'wsp-elementor-product' ), '' ),
			'label_customer_media'     => array( __( 'Customer Media Gallery Heading', 'wsp-elementor-product' ), '' ),
			'label_share_media'        => array( __( 'Share Photo / Video Button Text', 'wsp-elementor-product' ), '' ),
		);

		foreach ( $labels as $key => $meta ) {
			$this->add_control(
				$key,
				array(
					'label'       => $meta[0],
					'type'        => Controls_Manager::TEXT,
					'default'     => '',
					'placeholder' => $meta[1],
				)
			);
		}

		$this->end_controls_section();
	}

	/**
	 * Style: Global Colors & Surfaces (Likadeo Warm Champagne & Espresso Palette).
	 */
	private function register_style_global_controls(): void {
		$this->start_controls_section(
			'style_global',
			array(
				'label' => __( 'Theme Palette & Surfaces', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Primary Accent (Champagne Gold)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#c3935b',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'accent_hover_color',
			array(
				'label'     => __( 'Accent Hover Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#a97f4f',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-accent-hover: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'text_primary_color',
			array(
				'label'     => __( 'Primary Text (Deep Charcoal)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1f1b18',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'text_muted_color',
			array(
				'label'     => __( 'Muted Text (Warm Taupe)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#706a64',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-muted: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'surface_bg_color',
			array(
				'label'     => __( 'Soft Surface (Warm Ivory)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#faf7f2',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-surface: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'border_color',
			array(
				'label'     => __( 'Hairline Borders Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#e8e0d5',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'container_radius',
			array(
				'label'      => __( 'Cards Border Radius (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 28,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 16,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-radius: {{SIZE}}px;',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: Gallery & Badges.
	 */
	private function register_style_gallery_controls(): void {
		$this->start_controls_section(
			'style_gallery',
			array(
				'label' => __( 'Gallery & Badges', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'gallery_stage_bg',
			array(
				'label'     => __( 'Custom Gallery Studio Color (Optional)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} .wsp-gallery-stage, {{WRAPPER}} .wsp-rel-thumb' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'gallery_stage_border',
				'selector' => '{{WRAPPER}} .wsp-gallery-stage',
			)
		);

		$this->add_control(
			'gallery_stage_radius',
			array(
				'label'      => __( 'Gallery Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 32,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 16,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-gallery-stage' => 'border-radius: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'sale_badge_bg',
			array(
				'label'     => __( 'Sale Badge Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1f1b18',
				'selectors' => array(
					'{{WRAPPER}} .wsp-badge--sale' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'new_badge_bg',
			array(
				'label'     => __( 'New Badge Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#c3935b',
				'selectors' => array(
					'{{WRAPPER}} .wsp-badge--new' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: Title, Price & Summary Typography.
	 */
	private function register_style_summary_controls(): void {
		$this->start_controls_section(
			'style_summary',
			array(
				'label' => __( 'Title, Price & Description', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'label'    => __( 'Title Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-product-title',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Title Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'price_typography',
				'label'    => __( 'Price Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-price-wrap .price, {{WRAPPER}} .wsp-hero-price .price',
			)
		);

		$this->add_control(
			'price_color',
			array(
				'label'     => __( 'Price Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-price-wrap .price, {{WRAPPER}} .wsp-price-wrap .price ins, {{WRAPPER}} .wsp-hero-price .price' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'price_banner_bg',
			array(
				'label'     => __( 'Price Banner Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-bento-price-card' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'short_desc_typography',
				'label'    => __( 'Short Description Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-short-desc',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: WCBoost Swatches Style.
	 */
	private function register_style_swatches_controls(): void {
		$this->start_controls_section(
			'style_swatches',
			array(
				'label' => __( 'WCBoost Variation Swatches', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'attr_label_typography',
				'label'    => __( 'Attribute Label Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-variations-form table.variations th.label label',
			)
		);

		$this->add_control(
			'swatch_active_border_color',
			array(
				'label'     => __( 'Active Swatch Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#c3935b',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-swatch-active-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_swatch_active_bg',
			array(
				'label'     => __( 'Active Size/Button Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1f1b18',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-swatch-btn-active-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'button_swatch_active_text',
			array(
				'label'     => __( 'Active Size/Button Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-swatch-btn-active-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'tooltip_bg_color',
			array(
				'label'     => __( 'Swatch Tooltip Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1f1b18',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wcboost-swatches-color-tooltip: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: Add to Cart & Buy Now Buttons.
	 */
	private function register_style_buttons_controls(): void {
		$this->start_controls_section(
			'style_buttons',
			array(
				'label' => __( 'Add to Cart & Buy Now Buttons', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'atc_typography',
				'label'    => __( 'Buttons Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-atc-btn, {{WRAPPER}} .wsp-buy-now-btn',
			)
		);

		$this->add_control(
			'atc_bg_color',
			array(
				'label'     => __( 'Add to Cart Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-atc-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'atc_hover_bg_color',
			array(
				'label'     => __( 'Add to Cart Hover Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-atc-hover-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'atc_text_color',
			array(
				'label'     => __( 'Add to Cart Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-atc-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'buy_now_bg_color',
			array(
				'label'     => __( 'Buy Now Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-buy-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'buy_now_hover_bg_color',
			array(
				'label'     => __( 'Buy Now Hover Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-buy-hover-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'buy_now_text_color',
			array(
				'label'     => __( 'Buy Now Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-buy-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'buttons_radius',
			array(
				'label'      => __( 'Buttons Border Radius (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 50,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 35,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-btn-radius: {{SIZE}}px;',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: Free Shipping Progress Bar.
	 */
	private function register_style_shipping_bar_controls(): void {
		$this->start_controls_section(
			'style_shipping_bar',
			array(
				'label'     => __( 'Free Shipping Progress Bar', 'wsp-elementor-product' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array(
					'show_free_shipping_bar' => 'yes',
				),
			)
		);

		$this->add_control(
			'shipping_bar_bg',
			array(
				'label'     => __( 'Card Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-shipping-bar' => '--wsp-ship-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'shipping_bar_border_color',
			array(
				'label'     => __( 'Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-shipping-bar' => '--wsp-ship-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'shipping_bar_track_bg',
			array(
				'label'     => __( 'Progress Track Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-shipping-bar' => '--wsp-ship-track: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'shipping_bar_fill_color',
			array(
				'label'     => __( 'Progress Fill Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-shipping-bar' => '--wsp-ship-fill: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'shipping_bar_done_color',
			array(
				'label'     => __( 'Unlocked Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-shipping-bar' => '--wsp-ship-done: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: Tabs & Reviews.
	 */
	private function register_style_tabs_controls(): void {
		$this->start_controls_section(
			'style_tabs',
			array(
				'label' => __( 'Tabs, Specs & Reviews', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'tabs_nav_typography',
				'label'    => __( 'Tab Titles Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-tab-btn, {{WRAPPER}} .wsp-accordion-trigger',
			)
		);

		$this->add_control(
			'rating_star_color',
			array(
				'label'     => __( 'Star Rating Fill Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f59e0b',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-star-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'tabs_panel_bg',
			array(
				'label'     => __( 'Tabs Area Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => 'transparent',
				'selectors' => array(
					'{{WRAPPER}} .wsp-tabs-container' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: Related & Upsells Cards.
	 */
	private function register_style_related_controls(): void {
		$this->start_controls_section(
			'style_related_cards',
			array(
				'label' => __( 'Related Carousel & Cards', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'related_card_bg',
			array(
				'label'     => __( 'Card Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .wsp-rel-card' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'related_card_radius',
			array(
				'label'      => __( 'Card Border Radius (px)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 28,
					),
				),
				'default'    => array(
					'unit' => 'px',
					'size' => 14,
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-product-page' => '--wsp-rel-radius: {{SIZE}}px;',
				),
			)
		);

		$this->add_control(
			'related_arrow_color',
			array(
				'label'     => __( 'Carousel Arrow Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-car-arrow' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'related_dot_active_color',
			array(
				'label'     => __( 'Active Pagination Dot Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-car-dot.is-active' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'related_card_shadow',
				'selector' => '{{WRAPPER}} .wsp-rel-card',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Content: Info Notices & Smart WooCommerce Coupon Promo.
	 */
	private function register_content_notices_controls(): void {
		$icon_options = array(
			'tag'      => __( 'Discount Tag', 'wsp-elementor-product' ),
			'info'     => __( 'Info Circle', 'wsp-elementor-product' ),
			'sparkles' => __( 'Sparkles', 'wsp-elementor-product' ),
			'shield'   => __( 'Verified Shield', 'wsp-elementor-product' ),
			'truck'    => __( 'Fast Delivery', 'wsp-elementor-product' ),
			'clock'    => __( 'Limited Time', 'wsp-elementor-product' ),
			'none'     => __( 'No Icon', 'wsp-elementor-product' ),
		);

		$this->start_controls_section(
			'section_notices_coupon',
			array(
				'label' => __( 'Info Notices & Smart Coupon Promo', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'heading_smart_coupon_promo',
			array(
				'label' => __( 'Smart WooCommerce Coupon Notice', 'wsp-elementor-product' ),
				'type'  => Controls_Manager::HEADING,
			)
		);

		$this->add_control(
			'show_coupon_promo',
			array(
				'label'        => __( 'Auto-Show Eligible Coupon Notice', 'wsp-elementor-product' ),
				'description'  => __( 'On by default. Automatically checks active WooCommerce Coupon rules (included/excluded products & categories, sale exclusions, expiry) plus per-product overrides in the Product Editor.', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'coupon_promo_position',
			array(
				'label'     => __( 'Coupon Notice Placement', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'after_price',
				'options'   => array(
					'after_price'  => __( 'Directly Below Price', 'wsp-elementor-product' ),
					'inline_price' => __( 'Inline Next to Price', 'wsp-elementor-product' ),
					'before_price' => __( 'Above Price', 'wsp-elementor-product' ),
					'below_title'  => __( 'Below Title & Rating', 'wsp-elementor-product' ),
					'above_atc'    => __( 'Above Add to Cart', 'wsp-elementor-product' ),
					'below_atc'    => __( 'Below Add to Cart', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'show_coupon_promo' => 'yes',
				),
			)
		);

		$this->add_control(
			'coupon_promo_template',
			array(
				'label'       => __( 'Coupon Message Template', 'wsp-elementor-product' ),
				'description' => __( 'Placeholders: {amount} (e.g. 10%) and {code} (coupon code).', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Get {amount} off with code {code}', 'wsp-elementor-product' ),
				'condition'   => array(
					'show_coupon_promo' => 'yes',
				),
			)
		);

		$this->add_control(
			'coupon_promo_auto_copy',
			array(
				'label'        => __( 'Click Code Chip to Copy', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'show_coupon_promo' => 'yes',
				),
			)
		);

		$this->add_control(
			'heading_custom_info_notices',
			array(
				'label'     => __( 'Strategic Custom Info Notice Slots', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::HEADING,
				'separator' => 'before',
			)
		);

		$this->add_control(
			'info_notice_style',
			array(
				'label'   => __( 'Notice Visual Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'pill',
				'options' => array(
					'pill'            => __( 'Soft Luxury Pill', 'wsp-elementor-product' ),
					'soft_bar'        => __( 'Editorial Full Bar', 'wsp-elementor-product' ),
					'glass_tag'       => __( 'Frosted Glass Tag', 'wsp-elementor-product' ),
					'bordered_accent' => __( 'Left Accent Bordered Strip', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'notice_inline_price',
			array(
				'label'       => __( 'Inline Price Notice (Same Line as Price)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. VAT included · Best price guarantee', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_inline_price_pos',
			array(
				'label'     => __( 'Inline Price Alignment', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'after',
				'options'   => array(
					'before' => __( 'Before Price', 'wsp-elementor-product' ),
					'after'  => __( 'After Price', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'notice_inline_price!' => '',
				),
			)
		);

		$this->add_control(
			'notice_inline_price_icon',
			array(
				'label'     => __( 'Inline Price Notice Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'tag',
				'options'   => $icon_options,
				'condition' => array(
					'notice_inline_price!' => '',
				),
			)
		);

		$this->add_control(
			'notice_below_title',
			array(
				'label'       => __( 'Below Title & Rating Notice', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Official Warranty · Authentic Collection', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_below_title_icon',
			array(
				'label'     => __( 'Below Title Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'sparkles',
				'options'   => $icon_options,
				'condition' => array(
					'notice_below_title!' => '',
				),
			)
		);

		$this->add_control(
			'notice_before_price',
			array(
				'label'       => __( 'Above Price Notice', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Limited-Batch Member Pricing', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_before_price_icon',
			array(
				'label'     => __( 'Above Price Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'clock',
				'options'   => $icon_options,
				'condition' => array(
					'notice_before_price!' => '',
				),
			)
		);

		$this->add_control(
			'notice_after_price',
			array(
				'label'       => __( 'Below Price Notice', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Ready to ship within 24 hours', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_after_price_icon',
			array(
				'label'     => __( 'Below Price Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'info',
				'options'   => $icon_options,
				'condition' => array(
					'notice_after_price!' => '',
				),
			)
		);

		$this->add_control(
			'notice_above_atc',
			array(
				'label'       => __( 'Above Add to Cart Notice', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Order before 4 PM for same-day dispatch', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_above_atc_icon',
			array(
				'label'     => __( 'Above Add to Cart Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'truck',
				'options'   => $icon_options,
				'condition' => array(
					'notice_above_atc!' => '',
				),
			)
		);

		$this->add_control(
			'notice_below_atc',
			array(
				'label'       => __( 'Below Add to Cart Notice', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. 30-day complimentary returns & exchanges', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_below_atc_icon',
			array(
				'label'     => __( 'Below Add to Cart Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'shield',
				'options'   => $icon_options,
				'condition' => array(
					'notice_below_atc!' => '',
				),
			)
		);

		$this->add_control(
			'notice_below_gallery',
			array(
				'label'       => __( 'Below Product Gallery Notice', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Studio-calibrated color accuracy · Hand-inspected', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_below_gallery_icon',
			array(
				'label'     => __( 'Below Gallery Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'info',
				'options'   => $icon_options,
				'condition' => array(
					'notice_below_gallery!' => '',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Style: Custom Info Notices & Smart Coupon Promo.
	 */
	private function register_style_notices_controls(): void {
		$this->start_controls_section(
			'style_notices_coupon',
			array(
				'label' => __( 'Info Notices & Coupon Promo', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'info_notice_typography',
				'label'    => __( 'Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-info-notice, {{WRAPPER}} .wsp-coupon-promo',
			)
		);

		$this->add_control(
			'info_notice_bg',
			array(
				'label'     => __( 'Info Notice Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'info_notice_border',
			array(
				'label'     => __( 'Info Notice Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'info_notice_color',
			array(
				'label'     => __( 'Info Notice Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'info_notice_icon_color',
			array(
				'label'     => __( 'Info Notice Icon Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-icon: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'coupon_promo_bg',
			array(
				'label'     => __( 'Coupon Promo Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'separator' => 'before',
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-coupon-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'coupon_promo_border',
			array(
				'label'     => __( 'Coupon Promo Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-coupon-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'coupon_promo_text',
			array(
				'label'     => __( 'Coupon Promo Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-coupon-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'coupon_chip_bg',
			array(
				'label'     => __( 'Coupon Code Chip Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-coupon-chip-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'coupon_chip_color',
			array(
				'label'     => __( 'Coupon Code Chip Text', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-page, {{WRAPPER}} .wsp-modular-widget' => '--wsp-coupon-chip-text: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'notice_border_radius',
			array(
				'label'      => __( 'Notice Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 32,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-info-notice, {{WRAPPER}} .wsp-coupon-promo' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'notice_padding',
			array(
				'label'      => __( 'Notice Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-info-notice, {{WRAPPER}} .wsp-coupon-promo' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Render the Full Single Product Widget.
	 */
	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();
		if ( class_exists( \WSP_Elementor_Product\Admin_Hub::class ) ) {
			if ( ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'wsp_full_product' ) ) {
				if ( Plugin::is_elementor_editor() ) {
					echo '<div class="wsp-editor-notice">' . esc_html__( 'This widget is disabled in Veltron Commerce -> Dashboard & Widgets.', 'wsp-elementor-product' ) . '</div>';
				}
				return;
			}
			$settings = \WSP_Elementor_Product\Admin_Hub::apply_global_product_settings( $settings );
		}

		if ( 'yes' === ( $settings['hide_geolocation_notices'] ?? 'yes' ) ) {
			Woodmart_Compat::suppress_single_product_geo_notices();
		}

		Plugin::print_inline_css_once();
		Plugin::enqueue_widget_assets();

		$target_product = Plugin::resolve_product( $settings );

		if ( ! $target_product instanceof \WC_Product ) {
			if ( Plugin::is_elementor_editor() ) {
				echo '<div class="wsp-editor-notice">' . esc_html__( 'No WooCommerce product found. Please create a published product or select one in Product Source settings.', 'wsp-elementor-product' ) . '</div>';
			}
			return;
		}

		// Preserve globals and bind current product safely for all WooCommerce / WCBoost / WoodMart functions.
		global $product, $post;
		$prev_product = $product;
		$prev_post    = $post;

		$product     = $target_product;
		$target_post = get_post( $target_product->get_id() );

		if ( $target_post instanceof \WP_Post ) {
			$post = $target_post;
			setup_postdata( $post );
		}

		$ob_level = ob_get_level();
		try {
			Plugin::load_template(
				'single-product/full-product.php',
				array(
					'widget_id' => $this->get_id(),
					'settings'  => $settings,
					'product'   => $target_product,
					'is_editor' => Plugin::is_elementor_editor(),
				)
			);
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			Plugin::record_diagnostic_error( $e, 'Full_Product_Widget::render' );
			if ( Plugin::can_show_admin_diagnostic() ) {
				echo Plugin::render_admin_diagnostic_box( $e, 'Full_Product_Widget::render' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		} finally {
			$product = $prev_product;
			$post    = $prev_post;
			if ( $prev_post instanceof \WP_Post ) {
				setup_postdata( $prev_post );
			} else {
				wp_reset_postdata();
			}
		}
	}
}
