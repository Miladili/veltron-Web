<?php
/**
 * Elementor Widget: Veltron Product Showcase (Grid & Carousel).
 *
 * Absorbs `likadeo_ultimate_products` into Veltron Commerce (`WSP_Elementor_Product`) while
 * preserving 100% of existing Elementor control IDs, 5 style presets (`studio`, `maison`,
 * `arch`, `cameo`, `float`), swatch-to-variation resolution, photo-bottom qty dock, 3D tilt,
 * and carousel behavior.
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
use WSP_Elementor_Product\Loyalty_Points;
use WSP_Elementor_Product\Luxury_Showcase;
use WSP_Elementor_Product\Polylang_Compat;

defined( 'ABSPATH' ) || exit;

class Luxury_Showcase_Widget extends Widget_Base {

	/**
	 * Category options cache (used by query + label repeater).
	 *
	 * @var array<int, string>
	 */
	private $cat_options = array();

	public function get_name(): string {
		return 'likadeo_ultimate_products';
	}

	public function get_title(): string {
		return esc_html__( 'Veltron Product Showcase (Grid & Carousel)', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-gallery-grid';
	}

	public function get_categories(): array {
		return array( 'likadeo-elements', 'wsp-product-pro', 'likadeo_luxury_category' );
	}

	public function get_keywords(): array {
		return array( 'veltron', 'likadeo', 'products', 'grid', 'carousel', 'showcase', 'swatches', 'woocommerce', 'shop' );
	}

	public function get_style_depends(): array {
		return array( 'likadeo-showcase' );
	}

	public function get_script_depends(): array {
		return array( 'likadeo-showcase' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Style presets (what "Auto" means for every position).
	 *
	 * @return array<string, array<string, string>>
	 */
	private static function presets(): array {
		return array(
			'studio' => array( 'title' => 'info', 'price' => 'foot',       'cat' => 'info_head', 'btn' => 'foot',    'badge' => 'img_tl', 'shape' => 'rounded', 'stage' => 'ivory',      'divider' => 'yes' ),
			'maison' => array( 'title' => 'info', 'price' => 'info_title', 'cat' => 'info_head', 'btn' => 'foot',    'badge' => 'img_tl', 'shape' => 'pill',    'stage' => 'pure_white', 'divider' => 'no' ),
			'arch'   => array( 'title' => 'info', 'price' => 'info_title', 'cat' => 'info_head', 'btn' => 'overlay', 'badge' => 'img_tc', 'shape' => 'pill',    'stage' => 'blush',      'divider' => 'no' ),
			'cameo'  => array( 'title' => 'info', 'price' => 'info_title', 'cat' => 'info_head', 'btn' => 'overlay', 'badge' => 'img_tl', 'shape' => 'pill',    'stage' => 'champagne',  'divider' => 'no' ),
			'float'  => array( 'title' => 'info', 'price' => 'foot',       'cat' => 'info_head', 'btn' => 'foot',    'badge' => 'img_tl', 'shape' => 'pill',    'stage' => 'none',       'divider' => 'no' ),
		);
	}

	/**
	 * Image slot identifiers.
	 *
	 * @return string[]
	 */
	private static function img_slots(): array {
		return array( 'img_tl', 'img_tc', 'img_tr', 'img_bl', 'img_bc', 'img_br' );
	}

	/**
	 * Available custom label positions.
	 *
	 * @return array<string, string>
	 */
	private static function label_positions(): array {
		return array(
			'top'       => esc_html__( 'Above image', 'wsp-elementor-product' ),
			'img_tl'    => esc_html__( 'On image — top start', 'wsp-elementor-product' ),
			'img_tc'    => esc_html__( 'On image — top center', 'wsp-elementor-product' ),
			'img_tr'    => esc_html__( 'On image — top end', 'wsp-elementor-product' ),
			'img_bl'    => esc_html__( 'On image — bottom start', 'wsp-elementor-product' ),
			'img_bc'    => esc_html__( 'On image — bottom center', 'wsp-elementor-product' ),
			'img_br'    => esc_html__( 'On image — bottom end', 'wsp-elementor-product' ),
			'info_head' => esc_html__( 'Above title', 'wsp-elementor-product' ),
			'info_body' => esc_html__( 'Under title / price', 'wsp-elementor-product' ),
		);
	}

	/* =====================================================
	 * CONTROLS
	 * ===================================================== */
	protected function register_controls(): void {
		$adm  = Luxury_Showcase::get_admin_config();
		$wrap = '{{WRAPPER}} .likadeo-prod-showcase-wrap';

		/* ---------- Layout ---------- */
		$this->start_controls_section(
			'section_layout',
			array(
				'label' => esc_html__( 'Layout', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'layout_type',
			array(
				'label'   => esc_html__( 'Display Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['layout_type'] ?? 'grid' ),
				'options' => array(
					'grid'     => esc_html__( 'Grid', 'wsp-elementor-product' ),
					'carousel' => esc_html__( 'Carousel', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'card_style',
			array(
				'label'   => esc_html__( 'Card Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['card_style'] ?? 'studio' ),
				'options' => array(
					'studio' => esc_html__( 'Atelier Studio (Editorial Frame)', 'wsp-elementor-product' ),
					'maison' => esc_html__( 'Maison Luxe (Classic Card)', 'wsp-elementor-product' ),
					'arch'   => esc_html__( 'Arch Window (Framed Arch)', 'wsp-elementor-product' ),
					'cameo'  => esc_html__( 'Jewel Frame (Modern Cameo)', 'wsp-elementor-product' ),
					'float'  => esc_html__( 'Levitate 3D (Floating Cutout)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'card_hover',
			array(
				'label'   => esc_html__( 'Hover Effect', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['card_hover'] ?? 'lift' ),
				'options' => array(
					'lift' => esc_html__( 'Lift & Soft Shadow', 'wsp-elementor-product' ),
					'glow' => esc_html__( 'Gold Aura Glow', 'wsp-elementor-product' ),
					'zoom' => esc_html__( 'Image Zoom', 'wsp-elementor-product' ),
					'none' => esc_html__( 'None', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'accent_line',
			array(
				'label'     => esc_html__( 'Gold Accent Line on Hover', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes' === ( $adm['accent_line'] ?? 'yes' ) ? 'yes' : '',
				'condition' => array( 'card_style' => array( 'studio', 'maison' ) ),
			)
		);

		$this->add_responsive_control(
			'cols_grid',
			array(
				'label'          => esc_html__( 'Columns', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => (string) ( $adm['cols_grid'] ?? '4' ),
				'tablet_default' => '3',
				'mobile_default' => '2',
				'options'        => array( '1' => '1', '2' => '2', '3' => '3', '4' => '4', '5' => '5', '6' => '6' ),
				'selectors'      => array( $wrap => '--lk-cols: {{VALUE}};' ),
				'condition'      => array( 'layout_type' => 'grid' ),
			)
		);

		$this->add_responsive_control(
			'cols_carousel',
			array(
				'label'          => esc_html__( 'Visible Slides', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => (string) ( $adm['cols_carousel'] ?? '4' ),
				'tablet_default' => '2.5',
				'mobile_default' => '1.6',
				'options'        => array(
					'1'    => '1',
					'1.15' => '1.15 (peek)',
					'1.3'  => '1.3 (peek)',
					'1.6'  => '1.6 (peek)',
					'2'    => '2',
					'2.3'  => '2.3 (peek)',
					'2.5'  => '2.5 (peek)',
					'3'    => '3',
					'3.5'  => '3.5 (peek)',
					'4'    => '4',
					'5'    => '5',
					'6'    => '6',
				),
				'selectors'      => array( $wrap => '--lk-cols: {{VALUE}};' ),
				'condition'      => array( 'layout_type' => 'carousel' ),
			)
		);

		$this->add_responsive_control(
			'gap',
			array(
				'label'          => esc_html__( 'Gap', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SLIDER,
				'size_units'     => array( 'px' ),
				'range'          => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'default'        => array( 'size' => 18, 'unit' => 'px' ),
				'tablet_default' => array( 'size' => 14, 'unit' => 'px' ),
				'mobile_default' => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'      => array( $wrap => '--lk-gap: {{SIZE}}{{UNIT}};' ),
			)
		);

		$this->end_controls_section();

		/* ---------- Query ---------- */
		$this->start_controls_section(
			'section_query',
			array(
				'label' => esc_html__( 'Query', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$options  = array();
		$cat_args = array( 'taxonomy' => 'product_cat', 'hide_empty' => false );
		if ( function_exists( 'pll_current_language' ) ) {
			$pll_slug = pll_current_language( 'slug' );
			if ( $pll_slug ) {
				$cat_args['lang'] = $pll_slug;
			}
		}
		$terms = get_terms( $cat_args );
		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$options[ $term->term_id ] = ( $term->parent ? '— ' : '' ) . $term->name;
			}
		}
		$this->cat_options = $options;

		$this->add_control(
			'query_source',
			array(
				'label'   => esc_html__( 'Product Source', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'all',
				'options' => array(
					'all'          => esc_html__( 'All Products (Default)', 'wsp-elementor-product' ),
					'featured'     => esc_html__( 'Featured Products', 'wsp-elementor-product' ),
					'on_sale'      => esc_html__( 'On Sale Products', 'wsp-elementor-product' ),
					'best_selling' => esc_html__( 'Best Selling Products', 'wsp-elementor-product' ),
					'manual'       => esc_html__( 'Hand-Picked Product IDs', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'include_ids',
			array(
				'label'       => esc_html__( 'Product IDs (comma-separated)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '101, 204, 309',
				'label_block' => true,
				'condition'   => array( 'query_source' => 'manual' ),
			)
		);

		$tag_options = array();
		$tag_args    = array( 'taxonomy' => 'product_tag', 'hide_empty' => false );
		if ( function_exists( 'pll_current_language' ) ) {
			$pll_slug = pll_current_language( 'slug' );
			if ( $pll_slug ) {
				$tag_args['lang'] = $pll_slug;
			}
		}
		$tag_terms = get_terms( $tag_args );
		if ( ! empty( $tag_terms ) && ! is_wp_error( $tag_terms ) ) {
			foreach ( $tag_terms as $tt ) {
				$tag_options[ $tt->term_id ] = $tt->name;
			}
		}

		$this->add_control(
			'categories',
			array(
				'label'       => esc_html__( 'Categories', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $options,
				'multiple'    => true,
				'label_block' => true,
				'description' => esc_html__( 'Leave blank to include all categories.', 'wsp-elementor-product' ),
				'condition'   => array( 'query_source!' => 'manual' ),
			)
		);

		$this->add_control(
			'exclude_categories',
			array(
				'label'       => esc_html__( 'Exclude Categories', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $options,
				'multiple'    => true,
				'label_block' => true,
				'condition'   => array( 'query_source!' => 'manual' ),
			)
		);

		$this->add_control(
			'product_tags',
			array(
				'label'       => esc_html__( 'Product Tags', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $tag_options,
				'multiple'    => true,
				'label_block' => true,
				'condition'   => array( 'query_source!' => 'manual' ),
			)
		);

		$this->add_control(
			'product_types',
			array(
				'label'   => esc_html__( 'Product Type Filter', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'all',
				'options' => array(
					'all'      => esc_html__( 'All Product Types', 'wsp-elementor-product' ),
					'simple'   => esc_html__( 'Simple Products Only', 'wsp-elementor-product' ),
					'variable' => esc_html__( 'Variable Products Only', 'wsp-elementor-product' ),
					'grouped'  => esc_html__( 'Grouped Products Only', 'wsp-elementor-product' ),
					'external' => esc_html__( 'External / Affiliate Products', 'wsp-elementor-product' ),
				),
				'condition' => array( 'query_source!' => 'manual' ),
			)
		);

		$this->add_control(
			'exclude_ids',
			array(
				'label'       => esc_html__( 'Exclude Product IDs', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => '12, 45',
				'label_block' => true,
			)
		);

		$this->add_control(
			'posts_per_page',
			array(
				'label'   => esc_html__( 'Products Count', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => absint( $adm['posts_per_page'] ?? 8 ),
				'min'     => 1,
				'max'     => 60,
			)
		);

		$this->add_control(
			'orderby',
			array(
				'label'   => esc_html__( 'Order By', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['orderby'] ?? 'date' ),
				'options' => array(
					'date'       => esc_html__( 'Newest', 'wsp-elementor-product' ),
					'popularity' => esc_html__( 'Popularity', 'wsp-elementor-product' ),
					'price'      => esc_html__( 'Price: Low to High', 'wsp-elementor-product' ),
					'price-desc' => esc_html__( 'Price: High to Low', 'wsp-elementor-product' ),
					'rand'       => esc_html__( 'Random', 'wsp-elementor-product' ),
					'post__in'   => esc_html__( 'Manual IDs Order', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'hide_out_of_stock',
			array(
				'label'   => esc_html__( 'Hide Out of Stock', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['hide_out_of_stock'] ?? 'no' ) ? 'yes' : '',
			)
		);

		$this->end_controls_section();

		/* ---------- Card content ---------- */
		$this->start_controls_section(
			'section_card_features',
			array(
				'label' => esc_html__( 'Card Content', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'image_size',
			array(
				'label'   => esc_html__( 'Image Quality / Size', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['image_size'] ?? 'woocommerce_single' ),
				'options' => array(
					'woocommerce_single'    => esc_html__( 'WooCommerce Single (Uncropped — Recommended)', 'wsp-elementor-product' ),
					'large'                 => esc_html__( 'Large (768px+ Uncropped)', 'wsp-elementor-product' ),
					'woocommerce_thumbnail' => esc_html__( 'WooCommerce Thumbnail (Cropped)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'show_secondary_image',
			array(
				'label'   => esc_html__( 'Secondary Image on Hover', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['show_secondary_image'] ?? 'yes' ) ? 'yes' : '',
			)
		);
		$this->add_control(
			'show_title',
			array(
				'label'   => esc_html__( 'Show Title', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['show_title'] ?? 'yes' ) ? 'yes' : '',
			)
		);
		$this->add_control(
			'show_price',
			array(
				'label'   => esc_html__( 'Show Price', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['show_price'] ?? 'yes' ) ? 'yes' : '',
			)
		);
		$this->add_control(
			'show_category',
			array(
				'label'   => esc_html__( 'Show Category', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['show_category'] ?? 'yes' ) ? 'yes' : '',
			)
		);
		$this->add_control(
			'show_rating',
			array(
				'label'   => esc_html__( 'Show Rating', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['show_rating'] ?? 'no' ) ? 'yes' : '',
			)
		);
		$this->add_control(
			'show_excerpt',
			array(
				'label'   => esc_html__( 'Show Short Description', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['show_excerpt'] ?? 'no' ) ? 'yes' : '',
			)
		);

		$this->add_control(
			'show_swatches',
			array(
				'label'     => esc_html__( 'Show Swatches (In-Card Variation Picker)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes' === ( $adm['show_swatches'] ?? 'yes' ) ? 'yes' : '',
				'separator' => 'before',
			)
		);
		$this->add_control(
			'swatch_priority',
			array(
				'label'       => esc_html__( 'Swatch Attributes', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => (string) ( $adm['swatch_priority'] ?? 'auto' ),
				'options'     => array(
					'auto'  => esc_html__( 'Auto (all attributes, color first)', 'wsp-elementor-product' ),
					'color' => esc_html__( 'Color / Material only', 'wsp-elementor-product' ),
					'size'  => esc_html__( 'Size only', 'wsp-elementor-product' ),
				),
				'description' => esc_html__( 'If not all required attributes are shown on the card, the button links directly to the product page.', 'wsp-elementor-product' ),
				'condition'   => array( 'show_swatches' => 'yes' ),
			)
		);
		$this->add_control(
			'max_swatches',
			array(
				'label'     => esc_html__( 'Max Swatches per Row', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => absint( $adm['max_swatches'] ?? 5 ),
				'min'       => 1,
				'max'       => 12,
				'condition' => array( 'show_swatches' => 'yes' ),
			)
		);
		$this->add_control(
			'show_qty_dock',
			array(
				'label'       => esc_html__( 'Quantity Stepper (Dock Above Media)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SWITCHER,
				'default'     => 'yes' === ( $adm['show_qty_dock'] ?? 'yes' ) ? 'yes' : '',
				'description' => esc_html__( 'Slides up a compact quantity bar at the bottom of the product photo when a variation swatch is selected.', 'wsp-elementor-product' ),
				'condition'   => array( 'show_swatches' => 'yes' ),
			)
		);

		$this->end_controls_section();

		/* ---------- Positions ---------- */
		$this->start_controls_section(
			'section_positions',
			array(
				'label' => esc_html__( 'Element Positions', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'pos_note',
			array(
				'type'            => Controls_Manager::RAW_HTML,
				'raw'             => '<small>' . esc_html__( 'Auto uses the selected Card Style default placement. Override any element below.', 'wsp-elementor-product' ) . '</small>',
				'content_classes' => 'elementor-descriptor',
			)
		);

		$this->add_control(
			'title_pos',
			array(
				'label'   => esc_html__( 'Title Position', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => esc_html__( 'Auto', 'wsp-elementor-product' ),
					'info'   => esc_html__( 'Below image', 'wsp-elementor-product' ),
					'top'    => esc_html__( 'Above image', 'wsp-elementor-product' ),
					'img_bl' => esc_html__( 'On image — bottom start', 'wsp-elementor-product' ),
					'img_bc' => esc_html__( 'On image — bottom center', 'wsp-elementor-product' ),
					'img_br' => esc_html__( 'On image — bottom end', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'price_pos',
			array(
				'label'   => esc_html__( 'Price Position', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'       => esc_html__( 'Auto', 'wsp-elementor-product' ),
					'info_title' => esc_html__( 'Under title', 'wsp-elementor-product' ),
					'foot'       => esc_html__( 'Footer row', 'wsp-elementor-product' ),
					'top'        => esc_html__( 'Above image', 'wsp-elementor-product' ),
					'img_tl'     => esc_html__( 'On image — top start', 'wsp-elementor-product' ),
					'img_tc'     => esc_html__( 'On image — top center', 'wsp-elementor-product' ),
					'img_tr'     => esc_html__( 'On image — top end', 'wsp-elementor-product' ),
					'img_bl'     => esc_html__( 'On image — bottom start', 'wsp-elementor-product' ),
					'img_bc'     => esc_html__( 'On image — bottom center', 'wsp-elementor-product' ),
					'img_br'     => esc_html__( 'On image — bottom end', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'cat_pos',
			array(
				'label'     => esc_html__( 'Category Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto',
				'options'   => array(
					'auto'      => esc_html__( 'Auto', 'wsp-elementor-product' ),
					'info_head' => esc_html__( 'Above title', 'wsp-elementor-product' ),
					'top'       => esc_html__( 'Above image', 'wsp-elementor-product' ),
					'img_tl'    => esc_html__( 'On image — top start', 'wsp-elementor-product' ),
					'img_tr'    => esc_html__( 'On image — top end', 'wsp-elementor-product' ),
					'img_bl'    => esc_html__( 'On image — bottom start', 'wsp-elementor-product' ),
					'img_br'    => esc_html__( 'On image — bottom end', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_category' => 'yes' ),
			)
		);

		$this->add_control(
			'swatch_pos',
			array(
				'label'     => esc_html__( 'Swatches Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'below',
				'options'   => array(
					'below' => 'Under title',
					'above' => 'Above title',
				),
				'condition' => array( 'show_swatches' => 'yes' ),
			)
		);

		$this->add_control(
			'badge_pos',
			array(
				'label'   => esc_html__( 'Badges Position (Sale / New / Sold)', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'   => 'Auto',
					'img_tl' => 'Top start',
					'img_tc' => 'Top center',
					'img_tr' => 'Top end',
					'img_bl' => 'Bottom start',
					'img_bc' => 'Bottom center',
					'img_br' => 'Bottom end',
				),
			)
		);

		$this->add_control(
			'foot_divider',
			array(
				'label'   => esc_html__( 'Footer Divider Line', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array( 'auto' => 'Auto', 'yes' => 'Show', 'no' => 'Hide' ),
			)
		);

		$this->end_controls_section();

		/* ---------- Button ---------- */
		$this->start_controls_section(
			'section_button',
			array(
				'label' => esc_html__( 'Cart Button', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_button',
			array(
				'label'   => esc_html__( 'Show Action Button', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['show_button'] ?? 'yes' ) ? 'yes' : '',
			)
		);
		$this->add_control(
			'button_position',
			array(
				'label'     => esc_html__( 'Button Placement', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto',
				'options'   => array(
					'auto'    => esc_html__( 'Auto', 'wsp-elementor-product' ),
					'foot'    => esc_html__( 'Footer row, next to price', 'wsp-elementor-product' ),
					'overlay' => esc_html__( 'Glass bar on image', 'wsp-elementor-product' ),
					'corner'  => esc_html__( 'Round button in an image corner', 'wsp-elementor-product' ),
					'inline'  => esc_html__( 'Full-width inside card', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_button' => 'yes' ),
			)
		);
		$this->add_control(
			'button_corner',
			array(
				'label'     => esc_html__( 'Corner', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'br',
				'options'   => array( 'tl' => 'Top start', 'tr' => 'Top end', 'bl' => 'Bottom start', 'br' => 'Bottom end' ),
				'condition' => array( 'show_button' => 'yes', 'button_position' => 'corner' ),
			)
		);
		$this->add_control(
			'button_visibility',
			array(
				'label'     => esc_html__( 'Image Bar Visibility (Desktop)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'hover',
				'options'   => array(
					'hover'  => esc_html__( 'Show on hover', 'wsp-elementor-product' ),
					'always' => esc_html__( 'Always visible', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_button' => 'yes', 'button_position' => 'overlay' ),
			)
		);
		$this->add_control(
			'button_shape',
			array(
				'label'     => esc_html__( 'Button Shape', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto',
				'options'   => array(
					'auto'    => 'Auto',
					'pill'    => esc_html__( 'Pill / Circle', 'wsp-elementor-product' ),
					'rounded' => esc_html__( 'Rounded', 'wsp-elementor-product' ),
					'square'  => esc_html__( 'Square (boutique)', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_button' => 'yes' ),
			)
		);
		$this->add_control(
			'button_icon',
			array(
				'label'     => esc_html__( 'Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'cart',
				'options'   => array( 'cart' => esc_html__( 'Cart', 'wsp-elementor-product' ), 'bag' => esc_html__( 'Bag', 'wsp-elementor-product' ) ),
				'condition' => array( 'show_button' => 'yes' ),
			)
		);

		$this->end_controls_section();

		/* ---------- Badges ---------- */
		$this->start_controls_section(
			'section_badges',
			array(
				'label' => esc_html__( 'Badges', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'badge_sale',
			array(
				'label'   => esc_html__( 'Sale Badge', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes' === ( $adm['badge_sale'] ?? 'yes' ) ? 'yes' : '',
			)
		);
		$this->add_control(
			'badge_sale_type',
			array(
				'label'     => esc_html__( 'Sale Badge Content', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'percent',
				'options'   => array(
					'percent' => esc_html__( 'Percentage (-20%)', 'wsp-elementor-product' ),
					'text'    => esc_html__( 'Text only', 'wsp-elementor-product' ),
					'both'    => esc_html__( 'Text + Percentage', 'wsp-elementor-product' ),
				),
				'condition' => array( 'badge_sale' => 'yes' ),
			)
		);
		$this->add_control(
			'badge_sale_text',
			array(
				'label'       => esc_html__( 'Sale Text (override)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'Sale',
				'condition'   => array( 'badge_sale' => 'yes' ),
			)
		);

		$this->add_control(
			'badge_new',
			array(
				'label'     => esc_html__( 'New Badge', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes' === ( $adm['badge_new'] ?? 'yes' ) ? 'yes' : '',
				'separator' => 'before',
			)
		);
		$this->add_control(
			'badge_new_days',
			array(
				'label'     => esc_html__( 'New for (days)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => absint( $adm['badge_new_days'] ?? 21 ),
				'min'       => 1,
				'condition' => array( 'badge_new' => 'yes' ),
			)
		);
		$this->add_control(
			'badge_new_text',
			array(
				'label'       => esc_html__( 'New Text (override)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'placeholder' => 'Neu',
				'condition'   => array( 'badge_new' => 'yes' ),
			)
		);

		$this->add_control(
			'badge_soldout',
			array(
				'label'     => esc_html__( 'Sold Out Badge', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SWITCHER,
				'default'   => 'yes' === ( $adm['badge_soldout'] ?? 'yes' ) ? 'yes' : '',
				'separator' => 'before',
			)
		);
		$this->add_control(
			'badge_loyalty',
			array(
				'label'       => esc_html__( 'Loyalty Earn Points Badge', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SWITCHER,
				'default'     => 'yes' === ( $adm['badge_loyalty'] ?? 'no' ) ? 'yes' : '',
				'description' => esc_html__( 'Shows ★ +X pts earn badge when Loyalty & Points is active.', 'wsp-elementor-product' ),
			)
		);
		$this->add_control(
			'badge_shape',
			array(
				'label'     => esc_html__( 'Badge Shape', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'pill',
				'options'   => array(
					'pill'   => esc_html__( 'Pill', 'wsp-elementor-product' ),
					'square' => esc_html__( 'Square', 'wsp-elementor-product' ),
				),
				'separator' => 'before',
			)
		);
		$this->add_control(
			'badge_max',
			array(
				'label'   => esc_html__( 'Max Badges per Card', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 2,
				'min'     => 1,
				'max'     => 4,
			)
		);

		$this->end_controls_section();

		/* ---------- Custom Text Labels ---------- */
		$this->start_controls_section(
			'section_labels',
			array(
				'label' => esc_html__( 'Custom Text Labels & Badges', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$rep = new Repeater();
		$rep->add_control(
			'text',
			array(
				'label'   => esc_html__( 'Text', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => 'Handmade',
			)
		);
		$rep->add_control(
			'pos',
			array(
				'label'   => esc_html__( 'Position', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'img_bl',
				'options' => self::label_positions(),
			)
		);
		$rep->add_control(
			'style',
			array(
				'label'   => esc_html__( 'Look', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'pill',
				'options' => array(
					'pill'    => esc_html__( 'Pill (Solid)', 'wsp-elementor-product' ),
					'outline' => esc_html__( 'Outline (Frosted)', 'wsp-elementor-product' ),
					'ribbon'  => esc_html__( 'Ribbon', 'wsp-elementor-product' ),
					'plain'   => esc_html__( 'Plain Caps', 'wsp-elementor-product' ),
					'serif'   => esc_html__( 'Serif Italic', 'wsp-elementor-product' ),
				),
			)
		);
		$rep->add_control(
			'when',
			array(
				'label'   => esc_html__( 'Show When', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'always',
				'options' => array(
					'always'   => 'Always',
					'sale'     => 'Product is on sale',
					'featured' => 'Product is featured',
					'new'      => 'Product is new',
				),
			)
		);
		$rep->add_control(
			'only_cats',
			array(
				'label'       => esc_html__( 'Only in Categories', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $options,
				'multiple'    => true,
				'label_block' => true,
				'description' => esc_html__( 'Leave blank to apply to all products.', 'wsp-elementor-product' ),
			)
		);
		$rep->add_control(
			'bg',
			array(
				'label'     => esc_html__( 'Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} {{CURRENT_ITEM}}' => 'background: {{VALUE}};' ),
			)
		);
		$rep->add_control(
			'fg',
			array(
				'label'     => esc_html__( 'Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} {{CURRENT_ITEM}}' => 'color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'labels',
			array(
				'label'         => esc_html__( 'Labels', 'wsp-elementor-product' ),
				'type'          => Controls_Manager::REPEATER,
				'fields'        => $rep->get_controls(),
				'default'       => array(),
				'title_field'   => '{{{ text }}}',
				'prevent_empty' => false,
			)
		);

		$this->end_controls_section();

		/* ---------- Carousel Options ---------- */
		$this->start_controls_section(
			'section_carousel',
			array(
				'label'     => esc_html__( 'Carousel Options', 'wsp-elementor-product' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'layout_type' => 'carousel' ),
			)
		);
		$this->add_control( 'autoplay', array( 'label' => esc_html__( 'Autoplay', 'wsp-elementor-product' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->add_control(
			'autoplay_speed',
			array(
				'label'     => esc_html__( 'Interval (ms)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 4500,
				'condition' => array( 'autoplay' => 'yes' ),
			)
		);
		$this->add_control( 'show_arrows', array( 'label' => esc_html__( 'Arrows (desktop)', 'wsp-elementor-product' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->add_control( 'show_dots', array( 'label' => esc_html__( 'Dots', 'wsp-elementor-product' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->end_controls_section();

		/* =====================================================
		 * STYLE TAB
		 * ===================================================== */

		/* Card */
		$this->start_controls_section(
			'style_card',
			array(
				'label' => esc_html__( 'Card', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'color_mood',
			array(
				'label'   => esc_html__( 'Color Mood Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'default',
				'options' => array(
					'default'        => esc_html__( 'Atelier Ivory & Gold (Default)', 'wsp-elementor-product' ),
					'luxury_dark'    => esc_html__( 'Obsidian Velvet Dark', 'wsp-elementor-product' ),
					'minimal_pure'   => esc_html__( 'Minimal Pure White & Slate', 'wsp-elementor-product' ),
					'warm_sand'      => esc_html__( 'Warm Sand & Bronze', 'wsp-elementor-product' ),
					'botanical_sage' => esc_html__( 'Botanical Sage & Champagne', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'accent_color',
			array(
				'label'     => esc_html__( 'Accent / Gold Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array( $wrap => '--lk-accent: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'card_bg',
			array(
				'label'     => esc_html__( 'Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .likadeo-lux-card' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'card_radius',
			array(
				'label'     => esc_html__( 'Corner Radius', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'   => array( 'size' => 14, 'unit' => 'px' ),
				'selectors' => array( $wrap => '--lk-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'card_frame',
			array(
				'label'      => esc_html__( 'Frame Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 24 ) ),
				'default'    => array( 'size' => 10, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-frame: {{SIZE}}{{UNIT}};' ),
				'condition'  => array( 'card_style' => array( 'studio', 'maison' ) ),
			)
		);
		$this->add_responsive_control(
			'info_padding',
			array(
				'label'      => esc_html__( 'Content Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-info-box' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'text_align',
			array(
				'label'                => esc_html__( 'Content Alignment', 'wsp-elementor-product' ),
				'type'                 => Controls_Manager::CHOOSE,
				'options'              => array(
					'start'  => array( 'title' => 'Start', 'icon' => 'eicon-text-align-left' ),
					'center' => array( 'title' => 'Center', 'icon' => 'eicon-text-align-center' ),
					'end'    => array( 'title' => 'End', 'icon' => 'eicon-text-align-right' ),
				),
				'selectors_dictionary' => array(
					'start'  => 'start; --lk-just: flex-start',
					'center' => 'center; --lk-just: center',
					'end'    => 'end; --lk-just: flex-end',
				),
				'selectors'            => array( '{{WRAPPER}} .likadeo-info-box, {{WRAPPER}} .lk-top' => 'text-align: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'      => 'card_border',
				'selector'  => '{{WRAPPER}} .likadeo-lux-card',
				'separator' => 'before',
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .likadeo-lux-card',
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow_h',
				'label'    => esc_html__( 'Hover Shadow', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .likadeo-lux-card:hover',
			)
		);
		$this->end_controls_section();

		/* Image */
		$this->start_controls_section(
			'style_image',
			array(
				'label' => esc_html__( 'Image', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'image_ratio',
			array(
				'label'     => esc_html__( 'Aspect Ratio', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '',
				'options'   => array(
					''    => esc_html__( 'Style default', 'wsp-elementor-product' ),
					'1/1' => esc_html__( '1:1 (Square)', 'wsp-elementor-product' ),
					'5/6' => '5:6',
					'4/5' => esc_html__( '4:5 (Portrait)', 'wsp-elementor-product' ),
					'3/4' => '3:4',
					'2/3' => esc_html__( '2:3 (Tall)', 'wsp-elementor-product' ),
					'4/3' => esc_html__( '4:3 (Landscape)', 'wsp-elementor-product' ),
				),
				'selectors' => array( $wrap => '--lk-ratio: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'image_fit',
			array(
				'label'     => esc_html__( 'Image Fit', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'contain',
				'options'   => array(
					'contain' => esc_html__( 'Contain (Uncropped — Ideal for jewelry, watches, objects)', 'wsp-elementor-product' ),
					'cover'   => esc_html__( 'Cover (Fill frame — Ideal for fashion & lifestyle)', 'wsp-elementor-product' ),
				),
				'selectors' => array( $wrap => '--lk-fit: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'image_padding',
			array(
				'label'      => esc_html__( 'Image Inner Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 12, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-img-pad: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();

		/* Stage (studio engine) */
		$this->start_controls_section(
			'style_stage',
			array(
				'label' => esc_html__( 'Image Stage / Studio Backdrop', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'stage_tone',
			array(
				'label'   => esc_html__( 'Stage Background', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['stage_tone'] ?? 'auto' ),
				'options' => array(
					'auto'       => esc_html__( 'Auto (Based on card style)', 'wsp-elementor-product' ),
					'none'       => esc_html__( 'None (Transparent)', 'wsp-elementor-product' ),
					'ivory'      => esc_html__( 'Warm Champagne Ivory', 'wsp-elementor-product' ),
					'alabaster'  => esc_html__( 'Soft Silver Alabaster', 'wsp-elementor-product' ),
					'pure_white' => esc_html__( 'Pure Studio White', 'wsp-elementor-product' ),
					'blush'      => esc_html__( 'Blush Rosé', 'wsp-elementor-product' ),
					'champagne'  => esc_html__( 'Champagne Gold', 'wsp-elementor-product' ),
					'grocery'    => esc_html__( 'Fresh Market Mint', 'wsp-elementor-product' ),
					'bistro'     => esc_html__( 'Bistro Cream & Amber', 'wsp-elementor-product' ),
					'perfume'    => esc_html__( 'Perfume Atelier Stone', 'wsp-elementor-product' ),
					'custom'     => esc_html__( 'Custom Gradient', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'stage_color_a',
			array(
				'label'     => esc_html__( 'Gradient Start', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#faf8f4',
				'selectors' => array( $wrap => '--lk-stage-a: {{VALUE}};' ),
				'condition' => array( 'stage_tone' => 'custom' ),
			)
		);
		$this->add_control(
			'stage_color_b',
			array(
				'label'     => esc_html__( 'Gradient End', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f1ede4',
				'selectors' => array( $wrap => '--lk-stage-b: {{VALUE}};' ),
				'condition' => array( 'stage_tone' => 'custom' ),
			)
		);
		$this->add_control(
			'stage_angle',
			array(
				'label'      => esc_html__( 'Gradient Angle', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 360 ) ),
				'default'    => array( 'size' => 160, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-stage-angle: {{SIZE}}deg;' ),
			)
		);
		$this->add_control(
			'stage_border',
			array(
				'label'       => esc_html__( 'Thin Stage Border', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SWITCHER,
				'description' => esc_html__( 'Pure White studio always shows a hairline border.', 'wsp-elementor-product' ),
			)
		);
		$this->add_control(
			'blend_mode',
			array(
				'label'       => esc_html__( 'Smart Studio Blend (Auto White-Background Melt)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => (string) ( $adm['blend_mode'] ?? 'auto' ),
				'separator'   => 'before',
				'options'     => array(
					'auto' => esc_html__( 'Auto (Enabled)', 'wsp-elementor-product' ),
					'on'   => esc_html__( 'On (Multiply)', 'wsp-elementor-product' ),
					'off'  => esc_html__( 'Off', 'wsp-elementor-product' ),
				),
				'description' => esc_html__( 'Melts white rectangular backgrounds cleanly into studio card backdrops.', 'wsp-elementor-product' ),
			)
		);
		$this->add_control(
			'blend_brightness',
			array(
				'label'      => esc_html__( 'Brightness (desktop)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0.9, 'max' => 1.2, 'step' => 0.01 ) ),
				'default'    => array( 'size' => 1.03, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-bright: {{SIZE}};' ),
				'condition'  => array( 'blend_mode!' => 'off' ),
			)
		);
		$this->add_control(
			'blend_contrast',
			array(
				'label'      => esc_html__( 'Contrast (desktop)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0.9, 'max' => 1.2, 'step' => 0.01 ) ),
				'default'    => array( 'size' => 1.04, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-contrast: {{SIZE}};' ),
				'condition'  => array( 'blend_mode!' => 'off' ),
			)
		);
		$this->end_controls_section();

		/* Float 3D */
		$this->start_controls_section(
			'style_float',
			array(
				'label'     => esc_html__( '3D Levitate Settings', 'wsp-elementor-product' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'card_style' => 'float' ),
			)
		);
		$this->add_control( 'float_anim', array( 'label' => esc_html__( 'Idle Floating Animation', 'wsp-elementor-product' ), 'type' => Controls_Manager::SWITCHER, 'default' => 'yes' ) );
		$this->add_control(
			'float_height',
			array(
				'label'      => esc_html__( 'Float Height', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 2, 'max' => 24 ) ),
				'default'    => array( 'size' => 9, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-fh: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'float_speed',
			array(
				'label'      => esc_html__( 'Float Cycle (seconds)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 2, 'max' => 12, 'step' => 0.5 ) ),
				'default'    => array( 'size' => 5, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-fspeed: {{SIZE}}s;' ),
			)
		);
		$this->add_control(
			'float_tilt',
			array(
				'label'       => esc_html__( 'Pointer Tilt (deg)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SLIDER,
				'size_units'  => array( 'px' ),
				'range'       => array( 'px' => array( 'min' => 0, 'max' => 16 ) ),
				'default'     => array( 'size' => 7, 'unit' => 'px' ),
				'description' => esc_html__( '0 = No tilt. Applied on desktop hover only.', 'wsp-elementor-product' ),
			)
		);
		$this->add_control(
			'float_scale',
			array(
				'label'      => esc_html__( 'Hover Scale', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 1, 'max' => 1.25, 'step' => 0.01 ) ),
				'default'    => array( 'size' => 1.06, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-fscale: {{SIZE}};' ),
			)
		);
		$this->add_control(
			'float_shadow_color',
			array(
				'label'     => esc_html__( 'Ground Shadow Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#3c280a',
				'selectors' => array( $wrap => '--lk-fsh-color: {{VALUE}};' ),
			)
		);
		$this->add_control(
			'float_shadow_op',
			array(
				'label'      => esc_html__( 'Ground Shadow Strength', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 0.7, 'step' => 0.02 ) ),
				'default'    => array( 'size' => 0.3, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-fsh-op: {{SIZE}};' ),
			)
		);
		$this->add_control(
			'float_dropshadow',
			array(
				'label'       => esc_html__( 'Product Contour Shadow', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SWITCHER,
				'description' => esc_html__( 'Best for transparent PNG cutouts. Keep disabled for white-background images.', 'wsp-elementor-product' ),
			)
		);
		$this->end_controls_section();

		/* Typography */
		$this->start_controls_section(
			'style_text',
			array(
				'label' => esc_html__( 'Title & Price', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control(
			'title_lines',
			array(
				'label'     => esc_html__( 'Title Lines', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => '2',
				'options'   => array( '1' => '1', '2' => '2', '3' => '3' ),
				'selectors' => array( $wrap => '--lk-lines: {{VALUE}};' ),
			)
		);
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'title_typo', 'selector' => '{{WRAPPER}} .likadeo-prod-title' ) );
		$this->add_control( 'title_color', array( 'label' => esc_html__( 'Title Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-prod-title a' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'title_color_h', array( 'label' => esc_html__( 'Title Hover Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-lux-card:hover .likadeo-prod-title a, {{WRAPPER}} .likadeo-prod-title a:hover' => 'color: {{VALUE}};' ) ) );
		$this->add_group_control( Group_Control_Typography::get_type(), array( 'name' => 'price_typo', 'selector' => '{{WRAPPER}} .likadeo-prod-price', 'separator' => 'before' ) );
		$this->add_control( 'price_color', array( 'label' => esc_html__( 'Price Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-prod-price' => 'color: {{VALUE}};' ) ) );
		$this->add_control( 'cat_color', array( 'label' => esc_html__( 'Category / Meta Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-prod-cat, {{WRAPPER}} .likadeo-prod-excerpt' => 'color: {{VALUE}};' ) ) );
		$this->end_controls_section();

		/* Swatches */
		$this->start_controls_section(
			'style_swatches',
			array(
				'label'     => esc_html__( 'Swatches', 'wsp-elementor-product' ),
				'tab'       => Controls_Manager::TAB_STYLE,
				'condition' => array( 'show_swatches' => 'yes' ),
			)
		);
		$this->add_responsive_control(
			'swatch_size',
			array(
				'label'      => esc_html__( 'Swatch Size', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 16, 'max' => 40 ) ),
				'default'    => array( 'size' => 28, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-sw: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control( 'swatch_active', array( 'label' => esc_html__( 'Selected Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( $wrap => '--lk-sw-active: {{VALUE}};' ) ) );
		$this->end_controls_section();

		/* Badges style */
		$this->start_controls_section(
			'style_badges',
			array(
				'label' => esc_html__( 'Badges', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control( 'badge_sale_bg', array( 'label' => esc_html__( 'Sale Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-badge.is-sale' => 'background: {{VALUE}};' ) ) );
		$this->add_control( 'badge_new_bg', array( 'label' => esc_html__( 'New Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-badge.is-new' => 'background: {{VALUE}};' ) ) );
		$this->add_control( 'badge_soldout_bg', array( 'label' => esc_html__( 'Sold Out Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-badge.is-soldout' => 'background: {{VALUE}};' ) ) );
		$this->add_control( 'badge_loyalty_bg', array( 'label' => esc_html__( 'Loyalty Earn Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-badge.is-loyalty' => 'background: {{VALUE}};' ) ) );
		$this->add_control( 'badge_text_color', array( 'label' => esc_html__( 'Badge Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( '{{WRAPPER}} .likadeo-badge' => 'color: {{VALUE}};' ) ) );
		$this->end_controls_section();

		/* Buttons */
		$this->start_controls_section(
			'style_button',
			array(
				'label' => esc_html__( 'Button', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_control( 'btn_color', array( 'label' => esc_html__( 'Icon / Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( $wrap => '--lk-btn-fg: {{VALUE}};' ) ) );
		$this->add_control( 'btn_bg', array( 'label' => esc_html__( 'Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( $wrap => '--lk-btn-bg: {{VALUE}};' ) ) );
		$this->add_control( 'btn_color_h', array( 'label' => esc_html__( 'Hover Icon / Text Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( $wrap => '--lk-btn-fg-h: {{VALUE}};' ) ) );
		$this->add_control( 'btn_bg_h', array( 'label' => esc_html__( 'Hover Background', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( $wrap => '--lk-btn-bg-h: {{VALUE}};' ) ) );
		$this->add_control( 'btn_success', array( 'label' => esc_html__( 'Added (✓) Color', 'wsp-elementor-product' ), 'type' => Controls_Manager::COLOR, 'selectors' => array( $wrap => '--lk-success: {{VALUE}};' ) ) );
		$this->add_responsive_control(
			'btn_round_size',
			array(
				'label'      => esc_html__( 'Round Button Size', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 30, 'max' => 56 ) ),
				'default'    => array( 'size' => 38, 'unit' => 'px' ),
				'selectors'  => array( $wrap => '--lk-btn-round: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();
	}

	/* =====================================================
	 * HELPERS & TRANSLATIONS
	 * ===================================================== */
	private function t( string $key, string $lang ): string {
		$d = array(
			'sold'    => array( 'de' => 'Ausverkauft', 'fr' => 'Épuisé', 'en' => 'Sold out', 'fa' => 'ناموجود' ),
			'sale'    => array( 'de' => 'Sale', 'fr' => 'Promo', 'en' => 'Sale', 'fa' => 'حراج' ),
			'new'     => array( 'de' => 'Neu', 'fr' => 'Nouveau', 'en' => 'New', 'fa' => 'جدید' ),
			'pts'     => array( 'de' => 'Pkt', 'fr' => 'pts', 'en' => 'pts', 'fa' => 'امتیاز' ),
			'options' => array( 'de' => 'Optionen wählen', 'fr' => 'Choisir les options', 'en' => 'Select options', 'fa' => 'انتخاب گزینه‌ها' ),
			'cart'    => array( 'de' => 'In den Warenkorb', 'fr' => 'Ajouter au panier', 'en' => 'Add to cart', 'fa' => 'افزودن به سبد' ),
			'view'    => array( 'de' => 'Details ansehen', 'fr' => 'Voir le produit', 'en' => 'View product', 'fa' => 'مشاهده محصول' ),
			'more'    => array( 'de' => 'Alle Optionen ansehen', 'fr' => 'Voir toutes les options', 'en' => 'View all options', 'fa' => 'همه گزینه‌ها' ),
			'added'   => array( 'de' => 'Hinzugefügt', 'fr' => 'Ajouté', 'en' => 'Added', 'fa' => 'افزوده شد' ),
			'choose'  => array( 'de' => 'Bitte Option wählen', 'fr' => 'Choisissez une option', 'en' => 'Please choose an option', 'fa' => 'ابتدا یک گزینه انتخاب کنید' ),
			'variant' => array( 'de' => 'Modell ', 'fr' => 'Modèle ', 'en' => 'Variant ', 'fa' => 'مدل ' ),
			'fail'    => array( 'de' => 'Konnte nicht hinzugefügt werden', 'fr' => 'Impossible d’ajouter au panier', 'en' => 'Could not add to cart', 'fa' => 'افزودن به سبد انجام نشد' ),
		);
		return isset( $d[ $key ][ $lang ] ) ? $d[ $key ][ $lang ] : ( $d[ $key ]['en'] ?? '' );
	}

	private function pick( array $s, string $key, string $preset ): string {
		$v = isset( $s[ $key ] ) ? (string) $s[ $key ] : 'auto';
		return ( '' === $v || 'auto' === $v ) ? $preset : $v;
	}

	private function sale_percent( \WC_Product $product ): int {
		$percent = 0;
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices();
			if ( ! empty( $prices['regular_price'] ) ) {
				foreach ( $prices['regular_price'] as $id => $reg ) {
					$sale = isset( $prices['sale_price'][ $id ] ) ? (float) $prices['sale_price'][ $id ] : 0;
					$reg  = (float) $reg;
					if ( $reg > 0 && $sale > 0 && $sale < $reg ) {
						$percent = max( $percent, ( $reg - $sale ) / $reg * 100 );
					}
				}
			}
		} else {
			$reg  = (float) $product->get_regular_price();
			$sale = (float) $product->get_sale_price();
			if ( $reg > 0 && $sale > 0 && $sale < $reg ) {
				$percent = ( $reg - $sale ) / $reg * 100;
			}
		}
		return (int) round( $percent );
	}

	private function is_new_product( \WC_Product $product, int $days ): bool {
		$created = $product->get_date_created();
		return $created && ( time() - $created->getTimestamp() ) < max( 1, absint( $days ) ) * DAY_IN_SECONDS;
	}

	/**
	 * Resolve product corner badges.
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function get_badges( \WC_Product $product, array $s, string $lang ): array {
		$badges = array();

		if ( ! $product->is_in_stock() ) {
			if ( 'yes' === ( $s['badge_soldout'] ?? 'yes' ) ) {
				$badges[] = array( 'soldout', $this->t( 'sold', $lang ) );
			}
		} else {
			if ( 'yes' === ( $s['badge_sale'] ?? 'yes' ) && $product->is_on_sale() ) {
				$txt  = ! empty( $s['badge_sale_text'] ) ? (string) $s['badge_sale_text'] : $this->t( 'sale', $lang );
				$pct  = $this->sale_percent( $product );
				$type = (string) ( $s['badge_sale_type'] ?? 'percent' );
				if ( 'percent' === $type && $pct ) {
					$label = '-' . $pct . '%';
				} elseif ( 'both' === $type && $pct ) {
					$label = $txt . ' -' . $pct . '%';
				} else {
					$label = $txt;
				}
				$badges[] = array( 'sale', $label );
			}
			if ( 'yes' === ( $s['badge_new'] ?? 'yes' ) && $this->is_new_product( $product, absint( $s['badge_new_days'] ?? 21 ) ) ) {
				$badges[] = array( 'new', ! empty( $s['badge_new_text'] ) ? (string) $s['badge_new_text'] : $this->t( 'new', $lang ) );
			}
			if ( 'yes' === ( $s['badge_loyalty'] ?? 'no' ) && class_exists( Loyalty_Points::class ) && Loyalty_Points::is_enabled() ) {
				$pts = Loyalty_Points::get_product_earn_points( $product );
				if ( $pts > 0 ) {
					$badges[] = array( 'loyalty', '+' . $pts . ' ' . $this->t( 'pts', $lang ) );
				}
			}
		}
		return array_slice( $badges, 0, max( 1, absint( $s['badge_max'] ?? 2 ) ) );
	}

	/* =====================================================
	 * ICONS
	 * ===================================================== */
	private function icon_cart(): string {
		return '<svg class="lk-ico" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.3"/><circle cx="20" cy="21" r="1.3"/><path d="M1 1h4l2.6 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>';
	}

	private function icon_bag(): string {
		return '<svg class="lk-ico" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>';
	}

	private function icon_arrow(): string {
		return '<svg class="lk-ico" width="16" height="16" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/><path d="M13 6l6 6-6 6"/></svg>';
	}

	private function state_icons(): string {
		return '<span class="lk-atc-spinner" aria-hidden="true"><svg class="lk-spin-svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M12 2a10 10 0 0 1 10 10"/></svg></span>'
			. '<span class="lk-atc-check" aria-hidden="true"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg></span>';
	}

	/* =====================================================
	 * ELEMENT BUILDERS (return HTML strings)
	 * ===================================================== */
	private function el_title( \WC_Product $product, string $permalink ): string {
		return '<h3 class="likadeo-prod-title"><a href="' . esc_url( $permalink ) . '">' . esc_html( $product->get_name() ) . '</a></h3>';
	}

	private function el_price( \WC_Product $product ): string {
		return '<div class="likadeo-prod-price">' . wp_kses_post( $product->get_price_html() ) . '</div>';
	}

	private function el_cat( \WC_Product $product ): string {
		$cats = get_the_terms( $product->get_id(), 'product_cat' );
		if ( empty( $cats ) || is_wp_error( $cats ) ) {
			return '';
		}
		return '<div class="likadeo-prod-cat">' . esc_html( $cats[0]->name ) . '</div>';
	}

	private function el_rating( \WC_Product $product ): string {
		$avg = (float) $product->get_average_rating();
		if ( $avg <= 0 ) {
			return '';
		}
		return '<div class="likadeo-rating" aria-label="' . esc_attr( $avg . ' / 5' ) . '"><span class="lk-stars" style="--lk-rating:' . esc_attr( (string) ( ( $avg / 5 ) * 100 ) ) . '%">★★★★★</span>'
			. '<span class="lk-rating-num">(' . esc_html( (string) (int) $product->get_review_count() ) . ')</span></div>';
	}

	private function el_badges( array $badges ): string {
		if ( ! $badges ) {
			return '';
		}
		$h = '<div class="likadeo-badges">';
		foreach ( $badges as $b ) {
			$icon = ( 'loyalty' === $b[0] )
				? '<svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="margin-inline-end:4px;vertical-align:-1px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>'
				: '';
			$h .= '<span class="likadeo-badge is-' . esc_attr( $b[0] ) . '">' . $icon . esc_html( $b[1] ) . '</span>';
		}
		return $h . '</div>';
	}

	/**
	 * Custom labels -> array of array( slot, html ).
	 *
	 * @return array<int, array{0: string, 1: string}>
	 */
	private function el_labels( \WC_Product $product, array $s ): array {
		$out = array();
		if ( empty( $s['labels'] ) || ! is_array( $s['labels'] ) ) {
			return $out;
		}
		$valid = array_keys( self::label_positions() );
		foreach ( $s['labels'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$text = isset( $item['text'] ) ? trim( (string) $item['text'] ) : '';
			if ( '' === $text ) {
				continue;
			}

			$when = isset( $item['when'] ) ? (string) $item['when'] : 'always';
			if ( 'sale' === $when && ! $product->is_on_sale() ) {
				continue;
			}
			if ( 'featured' === $when && ! $product->is_featured() ) {
				continue;
			}
			if ( 'new' === $when && ! $this->is_new_product( $product, isset( $s['badge_new_days'] ) ? (int) $s['badge_new_days'] : 21 ) ) {
				continue;
			}

			if ( ! empty( $item['only_cats'] ) ) {
				$ids = array_map( 'absint', (array) $item['only_cats'] );
				if ( ! has_term( $ids, 'product_cat', $product->get_id() ) ) {
					continue;
				}
			}

			$pos     = isset( $item['pos'] ) && in_array( $item['pos'], $valid, true ) ? (string) $item['pos'] : 'img_bl';
			$st      = isset( $item['style'] ) ? sanitize_html_class( (string) $item['style'] ) : 'pill';
			$item_id = isset( $item['_id'] ) ? sanitize_html_class( (string) $item['_id'] ) : 'lbl';
			$cls     = 'lk-label lk-label-' . $st . ' elementor-repeater-item-' . $item_id;
			$out[]   = array( $pos, '<span class="' . esc_attr( $cls ) . '">' . esc_html( $text ) . '</span>' );
		}
		return $out;
	}

	/**
	 * Add-to-cart / options button.
	 */
	private function el_button( \WC_Product $product, string $permalink, bool $in_stock, string $lang, bool $buyable_var, string $mode, array $s ): string {
		$icon = ( isset( $s['button_icon'] ) && 'bag' === $s['button_icon'] ) ? $this->icon_bag() : $this->icon_cart();

		if ( $product->is_type( 'simple' ) && $product->is_purchasable() && $in_stock ) {
			$label = $this->t( 'cart', $lang );
			return '<button type="button" class="likadeo-action-btn lk-ajax-cart"'
				. ' data-product-id="' . esc_attr( (string) $product->get_id() ) . '" data-quantity="1"'
				. ' data-added="' . esc_attr( $this->t( 'added', $lang ) ) . '"'
				. ' data-error-msg="' . esc_attr( $this->t( 'fail', $lang ) ) . '"'
				. ' title="' . esc_attr( $label ) . '" aria-label="' . esc_attr( $label ) . '">'
				. '<span class="lk-atc-content">' . $icon . '<span class="lk-btn-txt">' . esc_html( $label ) . '</span></span>'
				. $this->state_icons() . '</button>';
		}

		if ( $product->is_type( 'variable' ) && $buyable_var && $in_stock ) {
			$choose = $this->t( 'choose', $lang );
			return '<button type="button" class="likadeo-action-btn lk-ajax-cart lk-var-btn is-disabled"'
				. ' data-product-id="' . esc_attr( (string) $product->get_id() ) . '" data-variation-id="0" data-needs-variation="1" data-quantity="1"'
				. ' data-add-msg="' . esc_attr( $this->t( 'cart', $lang ) ) . '"'
				. ' data-select-msg="' . esc_attr( $choose ) . '"'
				. ' data-oos-msg="' . esc_attr( $this->t( 'sold', $lang ) ) . '"'
				. ' data-added="' . esc_attr( $this->t( 'added', $lang ) ) . '"'
				. ' data-error-msg="' . esc_attr( $this->t( 'fail', $lang ) ) . '"'
				. ' title="' . esc_attr( $choose ) . '" aria-label="' . esc_attr( $choose ) . '">'
				. '<span class="lk-atc-content">' . $icon . '<span class="lk-btn-txt">' . esc_html( $choose ) . '</span></span>'
				. $this->state_icons() . '</button>';
		}

		$label = $product->is_type( 'variable' ) ? $this->t( 'options', $lang ) : $this->t( 'view', $lang );
		return '<a href="' . esc_url( $permalink ) . '" class="likadeo-action-btn is-link" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">'
			. '<span class="lk-atc-content">' . $this->icon_arrow() . '<span class="lk-btn-txt">' . esc_html( $label ) . '</span></span></a>';
	}

	/* =====================================================
	 * VARIATIONS + SWATCH ENGINE
	 * ===================================================== */
	private function term_color( int $term_id ): string {
		foreach ( array( 'color', 'woodmart_color', 'product_attribute_color', '_color' ) as $k ) {
			$v = get_term_meta( $term_id, $k, true );
			if ( is_array( $v ) ) {
				$v = isset( $v['color'] ) ? $v['color'] : ( isset( $v['value'] ) ? $v['value'] : reset( $v ) );
			}
			if ( is_string( $v ) && preg_match( '/^(#[0-9a-f]{3,8}|rgba?\([^)]+\)|hsla?\([^)]+\))$/i', trim( $v ) ) ) {
				return trim( $v );
			}
		}
		return '';
	}

	private function lc( string $v ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $v, 'UTF-8' ) : strtolower( $v );
	}

	private function abs_url( string $u ): string {
		$u = trim( $u );
		if ( 0 === strpos( $u, '//' ) ) {
			$u = ( is_ssl() ? 'https:' : 'http:' ) . $u;
		} elseif ( 0 === strpos( $u, '/' ) ) {
			$u = home_url( $u );
		}
		return esc_url_raw( $u );
	}

	/**
	 * Term image resolver (WoodMart + WCBoost + common swatch plugins).
	 *
	 * @param \WP_Term|false $term Attribute term.
	 */
	private function term_image_url( $term ): string {
		if ( ! $term || empty( $term->term_id ) ) {
			return '';
		}
		$keys = array( 'image', 'woodmart_image', 'product_attribute_image', 'wvs_product_attribute_image', 'swatch_image', 'thumbnail_id', 'cfvsw_image', 'vi_wpvs_terms_params' );
		foreach ( $keys as $key ) {
			$val = get_term_meta( $term->term_id, $key, true );
			if ( empty( $val ) ) {
				continue;
			}
			if ( is_array( $val ) ) {
				$att = ! empty( $val['id'] ) ? (int) $val['id'] : ( ! empty( $val['img_id'] ) ? (int) $val['img_id'] : 0 );
				if ( $att > 0 ) {
					$u = wp_get_attachment_image_url( $att, 'woocommerce_gallery_thumbnail' );
					if ( ! $u ) {
						$u = wp_get_attachment_image_url( $att, 'thumbnail' );
					}
					if ( $u ) {
						return $u;
					}
				}
				if ( ! empty( $val['url'] ) && is_string( $val['url'] ) ) {
					return $this->abs_url( $val['url'] );
				}
			} elseif ( is_numeric( $val ) && (int) $val > 0 ) {
				$u = wp_get_attachment_image_url( (int) $val, 'woocommerce_gallery_thumbnail' );
				if ( ! $u ) {
					$u = wp_get_attachment_image_url( (int) $val, 'thumbnail' );
				}
				if ( $u ) {
					return $u;
				}
			} elseif ( is_string( $val ) ) {
				$u = $this->abs_url( $val );
				if ( filter_var( $u, FILTER_VALIDATE_URL ) ) {
					return $u;
				}
			}
		}
		return '';
	}

	/**
	 * Compact variation matrix [ id, val0..valN, in_stock, stock_qty ] + variation mini/preview photos.
	 *
	 * @return array<string, mixed>|null
	 */
	private function build_variation_data( \WC_Product_Variable $product, string $img_size ): ?array {
		$attrs = $product->get_variation_attributes();
		if ( empty( $attrs ) ) {
			return null;
		}
		$keys = array();
		foreach ( array_keys( $attrs ) as $n ) {
			$keys[] = 'attribute_' . sanitize_title( $n );
		}

		$main_thumb = (int) $product->get_image_id();
		$rows       = array();
		$vt         = array();
		$vars       = array_slice( (array) $product->get_available_variations(), 0, 80 );
		foreach ( $vars as $v ) {
			$vid  = (int) $v['variation_id'];
			$own  = (int) get_post_thumbnail_id( $vid );
			$mini = '';
			$prev = '';
			if ( $own > 0 ) {
				$mini = (string) wp_get_attachment_image_url( $own, 'woocommerce_gallery_thumbnail' );
				if ( ! $mini ) {
					$mini = (string) wp_get_attachment_image_url( $own, 'thumbnail' );
				}
				$prev = (string) wp_get_attachment_image_url( $own, $img_size );
				if ( ! $prev ) {
					$prev = $mini;
				}
			}
			$row = array( $vid );
			foreach ( $keys as $k ) {
				$val   = isset( $v['attributes'][ $k ] ) ? (string) $v['attributes'][ $k ] : '';
				$row[] = $val;
				if ( '' !== $val && $own > 0 && $mini ) {
					$nk   = $this->lc( sanitize_title( $val ) );
					$diff = ( $own !== $main_thumb );
					if ( ! isset( $vt[ $k ][ $nk ] ) || ( $diff && empty( $vt[ $k ][ $nk ]['diff'] ) ) ) {
						$vt[ $k ][ $nk ] = array( 'mini' => $mini, 'prev' => $prev, 'diff' => $diff );
					}
				}
			}
			$row[] = ! empty( $v['is_in_stock'] ) ? 1 : 0;
			$q     = ( isset( $v['max_qty'] ) && is_numeric( $v['max_qty'] ) ) ? (int) $v['max_qty'] : 0;
			if ( ! empty( $v['is_sold_individually'] ) && 'yes' === $v['is_sold_individually'] ) {
				$q = 1;
			}
			$row[]  = $q;
			$rows[] = $row;
		}
		if ( empty( $rows ) ) {
			return null;
		}
		return array( 'k' => $keys, 'v' => $rows, 's' => 1, 'vt' => $vt, 'attrs' => $attrs );
	}

	/**
	 * Build swatch rows preserving exact visual structure and variation matrix JSON.
	 *
	 * @return array{html: string, buyable: bool, json: string}
	 */
	private function build_swatches( \WC_Product_Variable $product, string $default_img, string $permalink, string $priority, int $max, string $lang, string $img_size ): array {
		$vd = $this->build_variation_data( $product, $img_size );
		if ( ! $vd ) {
			return array( 'html' => '', 'buyable' => false, 'json' => '' );
		}
		$attrs   = $vd['attrs'];
		$sidx    = count( $vd['k'] ) + 1;
		$size_re = '/groesse|größe|size|laenge|länge|length|ring|umfang|weite|taille|longueur|misura|lunghezza|talla|longitud|maat|lengte|rozmiar|dlugosc|długość|tamanho|comprimento|سایز|طول|اندازه|beden|durchmesser|diam[eè]tre|pointure/iu';

		$main_thumb = (int) $product->get_image_id();
		$main_mini  = $main_thumb ? (string) wp_get_attachment_image_url( $main_thumb, 'woocommerce_gallery_thumbnail' ) : '';
		$main_prev  = $main_thumb ? (string) wp_get_attachment_image_url( $main_thumb, $img_size ) : '';

		$image_rows = array();
		$other_rows = array();

		foreach ( $attrs as $name => $opts ) {
			$key = 'attribute_' . sanitize_title( $name );
			$ci  = array_search( $key, $vd['k'], true );
			if ( false === $ci ) {
				continue;
			}
			$options = array_values( array_filter( (array) $opts, 'strlen' ) );
			if ( empty( $options ) ) {
				continue;
			}

			$is_size = (bool) preg_match( $size_re, $this->lc( $name . ' ' . wc_attribute_label( $name, $product ) ) );
			$is_tax  = taxonomy_exists( $name );

			$resolved  = array();
			$term_imgs = 0;
			$seen      = 0;
			$all_col   = true;

			foreach ( $options as $idx => $opt ) {
				$term = $is_tax ? get_term_by( 'slug', $opt, $name ) : false;
				if ( is_wp_error( $term ) ) {
					$term = false;
				}
				$disp = $term ? trim( $term->name ) : (string) $opt;
				$timg = $term ? $this->term_image_url( $term ) : '';
				if ( '' !== $timg ) {
					++$term_imgs;
				}
				$col = $term ? $this->term_color( (int) $term->term_id ) : '';
				if ( '' === $col ) {
					$all_col = false;
				}
				$nk = $this->lc( sanitize_title( (string) $opt ) );
				$vt = isset( $vd['vt'][ $key ][ $nk ] ) ? $vd['vt'][ $key ][ $nk ] : null;
				if ( $vt ) {
					++$seen;
				}

				$has_stock = false;
				foreach ( $vd['v'] as $r ) {
					$cell = (string) $r[ $ci + 1 ];
					if ( ( '' === $cell || 0 === strcasecmp( $cell, (string) $opt ) ) && 1 === (int) $r[ $sidx ] ) {
						$has_stock = true;
						break;
					}
				}
				$resolved[] = array(
					'idx'  => $idx,
					'raw'  => (string) $opt,
					'disp' => $disp,
					'timg' => $timg,
					'col'  => $col,
					'vt'   => $vt,
					'oos'  => ! $has_stock,
					'slug' => $term ? $term->slug : sanitize_title( (string) $opt ),
				);
			}

			$as_image = ( $term_imgs > 0 ) || ( ! $is_size && $seen > 0 );
			$as_color = ( ! $as_image && $all_col && ! $is_size );
			$items    = array();

			foreach ( $resolved as $ro ) {
				$is_numeric = (bool) preg_match( '/^0*\d{1,2}$/', $ro['disp'] );
				$vt         = $ro['vt'];
				if ( $as_image ) {
					$img  = '';
					$prev = '';
					if ( $vt && ! empty( $vt['mini'] ) ) {
						$img  = $vt['mini'];
						$prev = $vt['prev'];
					}
					if ( '' !== $ro['timg'] && ( '' === $img || ! $vt || empty( $vt['diff'] ) ) ) {
						$img = $ro['timg'];
					}
					if ( '' === $img && $main_mini ) {
						$img  = $main_mini;
						$prev = $main_prev;
					}
					if ( '' === $img ) {
						continue;
					}
					$items[] = array(
						'raw'  => $ro['raw'],
						'name' => $is_numeric ? ( $this->t( 'variant', $lang ) . ( $ro['idx'] + 1 ) ) : $ro['disp'],
						'img'  => $img,
						'prev' => $prev,
						'oos'  => $ro['oos'],
						'slug' => $ro['slug'],
						'col'  => '',
					);
				} elseif ( $as_color ) {
					$items[] = array(
						'raw'  => $ro['raw'],
						'name' => $ro['disp'],
						'img'  => '',
						'prev' => ( $vt && ! empty( $vt['diff'] ) ) ? $vt['prev'] : '',
						'oos'  => $ro['oos'],
						'slug' => $ro['slug'],
						'col'  => $ro['col'],
					);
				} else {
					if ( $is_numeric && (int) $ro['disp'] < 14 && ! $is_size ) {
						continue;
					}
					$items[] = array(
						'raw'  => $ro['raw'],
						'name' => $ro['disp'],
						'img'  => '',
						'prev' => ( $vt && ! empty( $vt['diff'] ) ) ? $vt['prev'] : '',
						'oos'  => $ro['oos'],
						'slug' => $ro['slug'],
						'col'  => '',
					);
				}
			}
			if ( empty( $items ) ) {
				continue;
			}

			$row = array( 'mode' => $as_image ? 'image' : ( $as_color ? 'color' : 'label' ), 'key' => $key, 'items' => $items, 'is_size' => $is_size );
			if ( $as_image || $as_color ) {
				$image_rows[] = $row;
			} else {
				$other_rows[] = $row;
			}
		}

		$all_rows = array_merge( $image_rows, $other_rows );
		if ( 'size' === $priority ) {
			$rows = array_slice( array_values( array_filter( $all_rows, static function ( $r ) { return $r['is_size']; } ) ), 0, 1 );
		} elseif ( 'color' === $priority ) {
			$rows = ! empty( $image_rows ) ? array( $image_rows[0] ) : array_slice( array_values( array_filter( $other_rows, static function ( $r ) { return ! $r['is_size']; } ) ), 0, 1 );
		} else {
			$rows = array_slice( $all_rows, 0, 3 );
		}
		if ( empty( $rows ) ) {
			return array( 'html' => '', 'buyable' => false, 'json' => '' );
		}

		$html = '<div class="lk-sw-stack">';
		foreach ( $rows as $row ) {
			$visible = array_slice( $row['items'], 0, max( 1, $max ) );
			$rest    = count( $row['items'] ) - count( $visible );
			$html   .= '<div class="lk-sw-row lk-sw-row-' . esc_attr( $row['mode'] ) . '" data-attr="' . esc_attr( $row['key'] ) . '">';
			foreach ( $visible as $it ) {
				$cls = 'lk-sw' . ( $it['oos'] ? ' is-oos' : '' );
				$at  = ' type="button" data-attr="' . esc_attr( $row['key'] ) . '" data-val="' . esc_attr( $it['raw'] ) . '" title="' . esc_attr( $it['name'] ) . '" aria-label="' . esc_attr( $it['name'] ) . '"'
					. ( $it['prev'] ? ' data-preview="' . esc_url( $it['prev'] ) . '"' : '' )
					. ( $it['oos'] ? ' data-oos="1"' : '' );
				if ( 'image' === $row['mode'] ) {
					$html .= '<button class="' . esc_attr( $cls . ' is-image' ) . '"' . $at . '><img src="' . esc_url( $it['img'] ) . '" alt="" width="28" height="28" loading="lazy" decoding="async"></button>';
				} elseif ( 'color' === $row['mode'] ) {
					$html .= '<button class="' . esc_attr( $cls . ' is-color' ) . '"' . $at . ' data-slug="' . esc_attr( $it['slug'] ) . '" style="background-color:' . esc_attr( $it['col'] ) . '"></button>';
				} else {
					$html .= '<button class="' . esc_attr( $cls . ' is-label' ) . '"' . $at . '>' . esc_html( $it['name'] ) . '</button>';
				}
			}
			if ( $rest > 0 ) {
				$html .= '<a href="' . esc_url( $permalink ) . '" class="lk-sw-more" title="' . esc_attr( $this->t( 'more', $lang ) ) . '">+' . esc_html( (string) $rest ) . '</a>';
			}
			$html .= '</div>';
		}
		$html .= '</div>';

		return array(
			'html'    => $html,
			'buyable' => ( count( $rows ) === count( $attrs ) ),
			'json'    => (string) wp_json_encode( array( 'k' => $vd['k'], 'v' => $vd['v'], 's' => 1 ) ),
		);
	}

	/* =====================================================
	 * RENDER
	 * ===================================================== */
	protected function render(): void {
		$s = $this->get_settings_for_display();
		$this->render_from_array( is_array( $s ) ? $s : array() );
	}

	/**
	 * Render showcase markup from either Elementor settings or `[likadeo_showcase]` shortcode.
	 *
	 * @param array<string, mixed> $raw_settings Showcase settings.
	 */
	public function render_from_array( array $raw_settings ): void {
		if ( ! Luxury_Showcase::is_enabled() || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		if ( empty( $raw_settings['_from_shortcode'] ) && class_exists( \WSP_Elementor_Product\Admin_Hub::class ) && ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'likadeo_ultimate_products' ) ) {
			if ( \WSP_Elementor_Product\Plugin::is_elementor_editor() ) {
				echo '<div class="wsp-editor-notice">' . esc_html__( 'This widget is disabled in Veltron Commerce -> Dashboard & Widgets.', 'wsp-elementor-product' ) . '</div>';
			}
			return;
		}

		$adm     = Luxury_Showcase::get_admin_config();
		$enforce = ( 'yes' === ( $adm['enforce_global'] ?? 'no' ) ) && empty( $raw_settings['_from_shortcode'] );

		if ( $enforce ) {
			$override_keys = array(
				'layout_type',
				'card_style',
				'card_hover',
				'accent_line',
				'cols_grid',
				'cols_carousel',
				'image_size',
				'stage_tone',
				'blend_mode',
				'show_secondary_image',
				'show_title',
				'show_price',
				'show_category',
				'show_rating',
				'show_excerpt',
				'show_swatches',
				'swatch_priority',
				'max_swatches',
				'show_qty_dock',
				'show_button',
				'badge_sale',
				'badge_new',
				'badge_new_days',
				'badge_soldout',
				'badge_loyalty',
				'accent_color',
			);
			foreach ( $override_keys as $ok ) {
				if ( isset( $adm[ $ok ] ) ) {
					$raw_settings[ $ok ] = ( 'no' === $adm[ $ok ] ) ? '' : $adm[ $ok ];
				}
			}
			$raw_settings['_global_enforced'] = true;
		}

		$s = wp_parse_args(
			$raw_settings,
			array(
				'layout_type'          => 'grid',
				'card_style'           => 'studio',
				'card_hover'           => 'lift',
				'accent_line'          => 'yes',
				'cols_grid'            => '4',
				'cols_carousel'        => '4',
				'query_source'         => 'all',
				'include_ids'          => '',
				'exclude_ids'          => '',
				'categories'           => array(),
				'exclude_categories'   => array(),
				'product_tags'         => array(),
				'product_types'        => 'all',
				'color_mood'           => 'default',
				'posts_per_page'       => 8,
				'orderby'              => 'date',
				'hide_out_of_stock'    => '',
				'image_size'           => 'woocommerce_single',
				'show_secondary_image' => 'yes',
				'show_title'           => 'yes',
				'show_price'           => 'yes',
				'show_category'        => 'yes',
				'show_rating'          => '',
				'show_excerpt'         => '',
				'show_swatches'        => 'yes',
				'swatch_priority'      => 'auto',
				'max_swatches'         => 5,
				'show_qty_dock'        => 'yes',
				'title_pos'            => 'auto',
				'price_pos'            => 'auto',
				'cat_pos'              => 'auto',
				'swatch_pos'           => 'below',
				'badge_pos'            => 'auto',
				'foot_divider'         => 'auto',
				'show_button'          => 'yes',
				'button_position'      => 'auto',
				'button_corner'        => 'br',
				'button_visibility'    => 'hover',
				'button_shape'         => 'auto',
				'button_icon'          => 'cart',
				'badge_sale'           => 'yes',
				'badge_sale_type'      => 'percent',
				'badge_sale_text'      => '',
				'badge_new'            => 'yes',
				'badge_new_days'       => 21,
				'badge_new_text'       => '',
				'badge_soldout'        => 'yes',
				'badge_loyalty'        => '',
				'badge_shape'          => 'pill',
				'badge_max'            => 2,
				'labels'               => array(),
				'autoplay'             => 'yes',
				'autoplay_speed'       => 4500,
				'show_arrows'          => 'yes',
				'show_dots'            => 'yes',
				'stage_tone'           => 'auto',
				'stage_border'         => '',
				'blend_mode'           => 'auto',
				'float_anim'           => 'yes',
				'float_dropshadow'     => '',
				'float_tilt'           => array( 'size' => 7 ),
			)
		);

		$lang = class_exists( Polylang_Compat::class ) ? Polylang_Compat::current_lang() : ( strtolower( substr( (string) get_locale(), 0, 2 ) ) ?: 'en' );

		$args = array(
			'post_type'      => 'product',
			'post_status'    => 'publish',
			'posts_per_page' => max( 1, min( 60, absint( $s['posts_per_page'] ) ) ),
		);
		if ( function_exists( 'pll_current_language' ) ) {
			$pll_slug = pll_current_language( 'slug' );
			if ( $pll_slug ) {
				$args['lang'] = $pll_slug;
			}
		}

		$tax_query = array();
		$source    = sanitize_key( (string) $s['query_source'] );
		if ( 'manual' !== $source && ! empty( $s['categories'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => array_filter( array_map( 'absint', (array) $s['categories'] ) ),
			);
		}
		if ( 'manual' !== $source && ! empty( $s['exclude_categories'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_cat',
				'field'    => 'term_id',
				'terms'    => array_filter( array_map( 'absint', (array) $s['exclude_categories'] ) ),
				'operator' => 'NOT IN',
			);
		}
		if ( 'manual' !== $source && ! empty( $s['product_tags'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'term_id',
				'terms'    => array_filter( array_map( 'absint', (array) $s['product_tags'] ) ),
			);
		}
		if ( 'manual' !== $source && ! empty( $s['product_types'] ) && 'all' !== $s['product_types'] ) {
			$tax_query[] = array(
				'taxonomy' => 'product_type',
				'field'    => 'slug',
				'terms'    => array( sanitize_key( (string) $s['product_types'] ) ),
			);
		}
		if ( 'featured' === $source ) {
			$tax_query[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'name',
				'terms'    => array( 'featured' ),
				'operator' => 'IN',
			);
		}
		if ( ! empty( $tax_query ) ) {
			if ( count( $tax_query ) > 1 ) {
				$tax_query['relation'] = 'AND';
			}
			$args['tax_query'] = $tax_query;
		}

		$parse_id_list = static function ( $raw ): array {
			$parts = preg_split( '/[\s,]+/', (string) $raw );
			return is_array( $parts ) ? array_values( array_unique( array_filter( array_map( 'absint', $parts ) ) ) ) : array();
		};
		$inc_ids = array();
		if ( 'manual' === $source ) {
			$inc_ids = $parse_id_list( $s['include_ids'] );
			if ( empty( $inc_ids ) ) {
				return;
			}
		} elseif ( 'on_sale' === $source ) {
			$inc_ids = function_exists( 'wc_get_product_ids_on_sale' ) ? array_values( array_unique( array_filter( array_map( 'absint', (array) wc_get_product_ids_on_sale() ) ) ) ) : array();
			if ( empty( $inc_ids ) ) {
				return;
			}
		}
		$exc_ids = $parse_id_list( $s['exclude_ids'] );
		if ( ! empty( $inc_ids ) ) {
			if ( ! empty( $exc_ids ) ) {
				$inc_ids = array_values( array_diff( $inc_ids, $exc_ids ) );
				if ( empty( $inc_ids ) ) {
					return;
				}
			}
			$args['post__in'] = $inc_ids;
		} elseif ( ! empty( $exc_ids ) ) {
			$args['post__not_in'] = $exc_ids; // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in
		}

		if ( 'yes' === $s['hide_out_of_stock'] ) {
			$args['meta_query'] = array( array( 'key' => '_stock_status', 'value' => 'instock' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		}

		$orderby = ( 'best_selling' === $source && 'date' === $s['orderby'] ) ? 'popularity' : (string) $s['orderby'];
		switch ( $orderby ) {
			case 'popularity':
				$args['meta_key'] = 'total_sales'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$args['orderby']  = 'meta_value_num';
				$args['order']    = 'DESC';
				break;
			case 'price':
				$args['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$args['orderby']  = 'meta_value_num';
				$args['order']    = 'ASC';
				break;
			case 'price-desc':
				$args['meta_key'] = '_price'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				$args['orderby']  = 'meta_value_num';
				$args['order']    = 'DESC';
				break;
			case 'rand':
				$args['orderby'] = 'rand';
				break;
			case 'post__in':
				if ( ! empty( $args['post__in'] ) ) {
					$args['orderby'] = 'post__in';
				} else {
					$args['orderby'] = 'date';
					$args['order']   = 'DESC';
				}
				break;
			default:
				$args['orderby'] = 'date';
				$args['order']   = 'DESC';
		}

		$query = new \WP_Query( $args );
		if ( ! $query->have_posts() ) {
			return;
		}

		Luxury_Showcase::mark_rendered();
		Luxury_Showcase::register_assets();
		wp_enqueue_style( 'likadeo-showcase' );
		wp_enqueue_script( 'likadeo-showcase' );

		$is_carousel = ( 'carousel' === $s['layout_type'] );
		$raw_id      = method_exists( $this, 'get_id' ) ? (string) $this->get_id() : '';
		if ( '' === $raw_id ) {
			static $sc_seq = 0;
			++$sc_seq;
			$raw_id = 'sc' . $sc_seq . '-' . wp_rand( 100, 999 );
		}
		$uid = 'lk-sc-' . $raw_id;

		/* ----- style -> resolved presets ----- */
		$presets = self::presets();
		$style   = isset( $presets[ $s['card_style'] ] ) ? (string) $s['card_style'] : 'studio';
		$P       = $presets[ $style ];

		$tone      = $this->pick( $s, 'stage_tone', $P['stage'] );
		$blend_opt = ! empty( $s['blend_mode'] ) ? (string) $s['blend_mode'] : 'auto';
		$blend     = ( 'off' !== $blend_opt );

		$pos_title = $this->pick( $s, 'title_pos', $P['title'] );
		$pos_price = $this->pick( $s, 'price_pos', $P['price'] );
		$pos_cat   = $this->pick( $s, 'cat_pos', $P['cat'] );
		$pos_badge = $this->pick( $s, 'badge_pos', $P['badge'] );
		$btn_mode  = $this->pick( $s, 'button_position', $P['btn'] );
		$shape     = $this->pick( $s, 'button_shape', $P['shape'] );
		$divider   = $this->pick( $s, 'foot_divider', $P['divider'] );
		$corner    = ! empty( $s['button_corner'] ) ? (string) $s['button_corner'] : 'br';
		$show_btn  = ( 'yes' === $s['show_button'] );

		$mood    = ! empty( $s['color_mood'] ) ? sanitize_html_class( (string) $s['color_mood'] ) : 'default';
		$classes = array(
			'likadeo-prod-showcase-wrap',
			$is_carousel ? 'is-carousel' : 'is-grid',
			'lk-card-' . sanitize_html_class( $style ),
			'lk-mood-' . $mood,
			'lk-stage-' . sanitize_html_class( $tone ),
			'lk-hover-' . sanitize_html_class( ! empty( $s['card_hover'] ) ? (string) $s['card_hover'] : 'lift' ),
			'lk-btn-' . sanitize_html_class( $shape ),
			'lk-badge-' . sanitize_html_class( ! empty( $s['badge_shape'] ) ? (string) $s['badge_shape'] : 'pill' ),
		);
		if ( $blend ) {
			$classes[] = 'lk-blend';
		}
		if ( 'yes' === $s['stage_border'] ) {
			$classes[] = 'lk-stage-border';
		}
		if ( 'yes' === $s['accent_line'] && in_array( $style, array( 'studio', 'maison' ), true ) ) {
			$classes[] = 'lk-accent-line';
		}
		if ( $show_btn && 'overlay' === $btn_mode && 'always' === $s['button_visibility'] ) {
			$classes[] = 'lk-btn-always';
		}
		$tilt = 0;
		if ( 'float' === $style ) {
			if ( 'yes' !== $s['float_anim'] ) {
				$classes[] = 'lk-float-still';
			}
			if ( 'yes' === $s['float_dropshadow'] ) {
				$classes[] = 'lk-fdrop';
			}
			$tilt = isset( $s['float_tilt']['size'] ) ? (float) $s['float_tilt']['size'] : 7;
		}

		$inline_style = '';
		if ( ! empty( $s['_from_shortcode'] ) || ! empty( $s['_global_enforced'] ) ) {
			$sc_cols      = $is_carousel ? (string) $s['cols_carousel'] : (string) $s['cols_grid'];
			$raw_accent   = ! empty( $s['custom_accent'] ) ? $s['custom_accent'] : ( $s['accent_color'] ?? '#b8965a' );
			$sc_accent    = sanitize_hex_color( (string) $raw_accent );
			$inline_style = '--lk-cols:' . esc_attr( $sc_cols ) . ';' . ( $sc_accent ? '--lk-accent:' . esc_attr( $sc_accent ) . ';' : '' );
		}

		$img_slots = self::img_slots();
		if ( '' !== $inline_style ) {
			echo '<style>:where(#' . esc_attr( $uid ) . '){' . wp_strip_all_tags( $inline_style ) . '}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
		<div id="<?php echo esc_attr( $uid ); ?>"
			class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>"
			data-autoplay="<?php echo esc_attr( $is_carousel ? (string) $s['autoplay'] : '' ); ?>"
			data-speed="<?php echo esc_attr( (string) $s['autoplay_speed'] ); ?>"
			data-tilt="<?php echo esc_attr( (string) $tilt ); ?>"
			data-lang="<?php echo esc_attr( $lang ); ?>"
			data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>"
			data-wc-ajax="<?php echo esc_attr( class_exists( 'WC_AJAX' ) ? \WC_AJAX::get_endpoint( 'add_to_cart' ) : '' ); ?>">

			<?php if ( $is_carousel && 'yes' === $s['show_arrows'] ) : ?>
				<button type="button" class="likadeo-nav-arrow lk-prev" aria-label="Previous">‹</button>
				<button type="button" class="likadeo-nav-arrow lk-next" aria-label="Next">›</button>
			<?php endif; ?>

			<div class="likadeo-track">
			<?php
			while ( $query->have_posts() ) :
				$query->the_post();
				$product = wc_get_product( get_the_ID() );
				if ( ! $product ) {
					continue;
				}

				$permalink  = $product->get_permalink();
				$img_id     = $product->get_image_id();
				$size       = (string) $s['image_size'];
				$main_url   = $img_id ? (string) wp_get_attachment_image_url( $img_id, $size ) : wc_placeholder_img_src();
				$second_url = '';
				if ( 'yes' === $s['show_secondary_image'] ) {
					$gallery = $product->get_gallery_image_ids();
					if ( ! empty( $gallery ) ) {
						$second_url = (string) wp_get_attachment_image_url( $gallery[0], $size );
					}
				}
				$in_stock = $product->is_in_stock();
				$badges   = $this->get_badges( $product, $s, $lang );

				/* ----- swatches / variations ----- */
				$sw = array( 'html' => '', 'buyable' => false, 'json' => '' );
				if ( 'yes' === $s['show_swatches'] && $product instanceof \WC_Product_Variable ) {
					$sw = $this->build_swatches( $product, $main_url, $permalink, (string) $s['swatch_priority'], absint( $s['max_swatches'] ), $lang, $size );
				}
				$is_var_buy = ( $product->is_type( 'variable' ) && '' !== $sw['json'] && $sw['buyable'] );

				/* ----- slot parts ----- */
				$parts = array();
				$add   = static function ( string $slot, string $html ) use ( &$parts ): void {
					if ( '' === $html ) {
						return;
					}
					$parts[ $slot ] = ( isset( $parts[ $slot ] ) ? $parts[ $slot ] : '' ) . $html;
				};

				if ( 'yes' === $s['show_title'] ) {
					$add( 'info' === $pos_title ? 'info_main' : $pos_title, $this->el_title( $product, $permalink ) );
				}
				if ( 'yes' === $s['show_price'] ) {
					$add( 'foot' === $pos_price ? 'foot_l' : $pos_price, $this->el_price( $product ) );
				}
				if ( 'yes' === $s['show_category'] ) {
					$add( $pos_cat, $this->el_cat( $product ) );
				}
				$add( $pos_badge, $this->el_badges( $badges ) );
				foreach ( $this->el_labels( $product, $s ) as $lb ) {
					$add( $lb[0], $lb[1] );
				}

				$qty_dock = '';
				if ( $is_var_buy && 'yes' === $s['show_qty_dock'] ) {
					$hard = (int) $product->get_max_purchase_quantity();
					if ( $hard <= 0 ) {
						$hard = 99;
					}
					$qty_dock = '<div class="lk-qty-dock" data-lk-dock data-hard-max="' . esc_attr( (string) $hard ) . '" data-max="' . esc_attr( (string) $hard ) . '">'
						. '<div class="lk-qty">'
						. '<button type="button" data-lk-minus aria-label="−">&minus;</button>'
						. '<input type="text" inputmode="numeric" pattern="[0-9]*" value="1" data-lk-qty aria-label="Quantity">'
						. '<button type="button" data-lk-plus aria-label="+">+</button>'
						. '</div></div>';
				}

				$overlay_btn = '';
				if ( $show_btn ) {
					$btn = $this->el_button( $product, $permalink, $in_stock, $lang, $is_var_buy, $btn_mode, $s );
					if ( 'foot' === $btn_mode ) {
						$add( 'foot_r', '<div class="likadeo-action-box is-foot">' . $btn . '</div>' );
					} elseif ( 'inline' === $btn_mode ) {
						$add( 'inline', '<div class="likadeo-action-box is-inline">' . $btn . '</div>' );
					} elseif ( 'corner' === $btn_mode ) {
						$overlay_btn = '<div class="likadeo-action-box is-corner pos-' . esc_attr( $corner ) . '">' . $btn . '</div>';
					} else {
						$overlay_btn = '<div class="likadeo-action-box is-overlay">' . $btn . '</div>';
					}
				}
				if ( $qty_dock ) {
					$overlay_btn = $qty_dock . $overlay_btn;
				}
				$sw_on_media = ( 'float' === $style && '' !== $sw['html'] );
				if ( $sw_on_media ) {
					$overlay_btn = '<div class="lk-sw-rail">' . $sw['html'] . '</div>' . $overlay_btn;
				}

				$card_cls = 'likadeo-lux-card' . ( $in_stock ? '' : ' is-oos-card' ) . ( $second_url ? ' has-second' : '' );
				?>
				<div class="likadeo-card-col">
					<div class="<?php echo esc_attr( $card_cls ); ?>"
						data-lk-orig="<?php echo esc_url( $main_url ); ?>"
						<?php if ( '' !== $sw['json'] ) : ?>data-lk-var="<?php echo esc_attr( $sw['json'] ); ?>"<?php endif; ?>>

						<?php if ( ! empty( $parts['top'] ) ) : ?>
							<div class="lk-top"><?php echo $parts['top']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
						<?php endif; ?>

						<!-- Photo / stage -->
						<div class="likadeo-media-box">
							<a href="<?php echo esc_url( $permalink ); ?>" class="likadeo-img-link" aria-label="<?php echo esc_attr( $product->get_name() ); ?>">
								<?php
								if ( $img_id ) {
									echo wp_get_attachment_image(
										$img_id,
										$size,
										false,
										array(
											'class'   => 'likadeo-main-thumb',
											'loading' => 'lazy',
											'alt'     => $product->get_name(),
										)
									);
								} else {
									echo '<img class="likadeo-main-thumb" loading="lazy" src="' . esc_url( $main_url ) . '" alt="' . esc_attr( $product->get_name() ) . '">';
								}
								if ( $second_url ) {
									echo '<img class="likadeo-hover-thumb" loading="lazy" src="' . esc_url( $second_url ) . '" alt="" aria-hidden="true">';
								}
								?>
							</a>

							<?php
							foreach ( $img_slots as $slot ) {
								if ( ! empty( $parts[ $slot ] ) ) {
									echo '<div class="lk-slot lk-slot-' . esc_attr( $slot ) . '">' . $parts[ $slot ] . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								}
							}
							echo $overlay_btn; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							?>
							<div class="lk-toast" data-lk-toast hidden></div>
						</div>

						<!-- Info -->
						<?php
						ob_start();
						$g = static function ( string $k ) use ( $parts ): string {
							return isset( $parts[ $k ] ) ? $parts[ $k ] : '';
						};

						echo $g( 'info_head' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						if ( empty( $sw_on_media ) && 'above' === $s['swatch_pos'] ) {
							echo $sw['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						echo $g( 'info_main' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo $g( 'info_title' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						if ( empty( $sw_on_media ) && 'above' !== $s['swatch_pos'] ) {
							echo $sw['html']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						if ( 'yes' === $s['show_rating'] ) {
							echo $this->el_rating( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						if ( 'yes' === $s['show_excerpt'] ) {
							$short = wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), 12 );
							if ( $short ) {
								echo '<p class="likadeo-prod-excerpt">' . esc_html( $short ) . '</p>';
							}
						}
						echo $g( 'info_body' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						$foot = $g( 'foot_l' ) . $g( 'foot_r' );
						if ( '' !== $foot ) {
							echo '<div class="lk-foot' . ( 'yes' === $divider ? ' has-divider' : '' ) . ( '' === $g( 'foot_l' ) ? ' only-btn' : '' ) . '">' . $foot . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						echo $g( 'inline' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

						$info = trim( (string) ob_get_clean() );
						if ( '' !== $info ) {
							echo '<div class="likadeo-info-box">' . $info . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						}
						?>
					</div>
				</div>
			<?php endwhile; ?>
			<?php wp_reset_postdata(); ?>
			</div>

			<?php if ( $is_carousel && 'yes' === $s['show_dots'] ) : ?>
				<div class="likadeo-carousel-dots"></div>
			<?php endif; ?>
		</div>
		<script>window.likadeoShowcaseInit && window.likadeoShowcaseInit(<?php echo wp_json_encode( $uid ); ?>);</script>
		<?php
	}
}
