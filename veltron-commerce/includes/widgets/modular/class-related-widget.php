<?php
/**
 * Modular Elementor Widget: Related & Upsells Dual-Tier Responsive Carousel.
 *
 * Supports independent Lower-Priced & Higher-Priced related rows, Upsells,
 * Desktop/Tablet/Mobile columns, Quick AJAX ATC, Wishlist, and hover image swap.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Related & Upsells Carousel Widget.
 */
class Related_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_related';
	}

	public function get_title(): string {
		return __( 'Related & Upsells Carousel', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-related wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'related', 'upsells', 'carousel', 'products', 'slider', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_related_content',
			array(
				'label' => __( 'Related Tiers, Upsells & Layout', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_upsells',
			array(
				'label'        => __( 'Show Upsells Row ("You May Also Like")', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'upsells_limit',
			array(
				'label'     => __( 'Max Upsell Products', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 8,
				'min'       => 1,
				'max'       => 16,
				'condition' => array( 'show_upsells' => 'yes' ),
			)
		);

		$this->add_control(
			'show_related',
			array(
				'label'        => __( 'Show Related Products Rows', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_related_low',
			array(
				'label'        => __( 'Show Lower-Priced Row (Budget Picks)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_related' => 'yes' ),
			)
		);

		$this->add_control(
			'label_related_low',
			array(
				'label'       => __( 'Lower-Priced Row Heading', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Great Value Alternatives', 'wsp-elementor-product' ),
				'condition'   => array(
					'show_related'     => 'yes',
					'show_related_low' => 'yes',
				),
			)
		);

		$this->add_control(
			'show_related_high',
			array(
				'label'        => __( 'Show Higher-Priced Row (Premium Upgrades)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_related' => 'yes' ),
			)
		);

		$this->add_control(
			'label_related_high',
			array(
				'label'       => __( 'Higher-Priced Row Heading', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Premium Upgrades', 'wsp-elementor-product' ),
				'condition'   => array(
					'show_related'      => 'yes',
					'show_related_high' => 'yes',
				),
			)
		);

		$this->add_control(
			'related_layout_mode',
			array(
				'label'   => __( 'Display Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'carousel',
				'options' => array(
					'carousel' => __( 'Interactive Carousel', 'wsp-elementor-product' ),
					'grid'     => __( 'Responsive Grid', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_responsive_control(
			'related_columns',
			array(
				'label'          => __( 'Columns Per Row', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '4',
				'tablet_default' => '2',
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
					'{{WRAPPER}} .wsp-related-section' => '--wsp-rel-cols-d: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'related_card_ratio',
			array(
				'label'   => __( 'Card Image Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1-1',
				'options' => array(
					'1-1' => '1:1 Square',
					'4-5' => '4:5 Portrait',
					'3-4' => '3:4 Tall',
				),
			)
		);

		$this->add_control(
			'related_show_atc',
			array(
				'label'        => __( 'Show Quick Add to Cart Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'related_show_wishlist',
			array(
				'label'        => __( 'Show Quick Wishlist Heart', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'related_arrows',
			array(
				'label'        => __( 'Show Carousel Arrows', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'related_layout_mode' => 'carousel' ),
			)
		);

		$this->add_control(
			'related_dots',
			array(
				'label'        => __( 'Show Carousel Dots', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'related_layout_mode' => 'carousel' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'luxury_cards'      => __( 'Elevated Luxury Cards', 'wsp-elementor-product' ),
				'minimal_editorial' => __( 'Minimal Editorial', 'wsp-elementor-product' ),
				'compact_tiles'     => __( 'Crisp Compact Tiles', 'wsp-elementor-product' ),
			),
			'luxury_cards'
		);

		$this->start_controls_section(
			'section_related_style',
			array(
				'label' => __( 'Related Card Typography & Surface', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'rel_heading_typography',
				'label'    => __( 'Section Heading Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-rel-heading',
			)
		);

		$this->add_control(
			'rel_card_bg',
			array(
				'label'     => __( 'Card Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-rel-card' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'rel_card_shadow',
				'selector' => '{{WRAPPER}} .wsp-rel-card',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings      = $this->get_settings_for_display();
		$extra_classes = array(
			'wsp-rel-ratio-' . sanitize_html_class( (string) ( $settings['related_card_ratio'] ?? '1-1' ) ),
		);

		$this->render_modular_widget(
			static function ( array $s, \WC_Product $product ): void {
				Plugin::load_template(
					'single-product/related-upsells.php',
					array(
						'settings' => $s,
						'product'  => $product,
					)
				);
			},
			$extra_classes
		);
	}
}
