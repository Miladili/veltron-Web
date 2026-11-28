<?php
/**
 * Modular Elementor Widget: Dynamic Free Shipping Progress Bar.
 *
 * Syncs in real time with WoodMart / WooCommerce side-cart AJAX events and
 * re-runs celebration confetti whenever scrolled back into view at 100%.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Dynamic Free Shipping Progress Bar Widget.
 */
class Shipping_Bar_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_shipping_bar';
	}

	public function get_title(): string {
		return __( 'Free Shipping Progress Bar', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-progress-tracker wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'free shipping', 'progress', 'bar', 'cart', 'threshold', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_shipping_bar_content',
			array(
				'label' => __( 'Free Shipping Threshold & Copy', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'free_shipping_source',
			array(
				'label'   => __( 'Threshold Source', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto_wc',
				'options' => array(
					'auto_wc' => __( 'Auto From WooCommerce Shipping Zones', 'wsp-elementor-product' ),
					'custom'  => __( 'Custom Amount', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'free_shipping_custom_threshold',
			array(
				'label'     => __( 'Custom Threshold Amount', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 100,
				'min'       => 1,
				'condition' => array( 'free_shipping_source' => 'custom' ),
			)
		);

		$this->add_control(
			'free_shipping_include_tax',
			array(
				'label'        => __( 'Include Tax in Cart Subtotal', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'free_shipping_preview_product',
			array(
				'label'        => __( 'Preview Progress Adding This Product + Qty', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'free_shipping_hide_empty',
			array(
				'label'        => __( 'Hide When Cart Is Empty', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'label_free_shipping_msg',
			array(
				'label'       => __( 'Remaining Message Override', 'wsp-elementor-product' ),
				'description' => __( 'Use {remaining} placeholder for formatted remaining price.', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Add {remaining} more for Free Shipping', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'label_free_shipping_done',
			array(
				'label'       => __( 'Unlocked Message Override', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Free shipping unlocked!', 'wsp-elementor-product' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'luxury_pill'    => __( 'Luxury Rounded Card', 'wsp-elementor-product' ),
				'minimal_slim'   => __( 'Slim Minimal Strip', 'wsp-elementor-product' ),
				'emerald_glow'   => __( 'Vibrant Celebration Card', 'wsp-elementor-product' ),
				'bordered_clean' => __( 'Crisp Bordered Frame', 'wsp-elementor-product' ),
			),
			'luxury_pill'
		);

		$this->start_controls_section(
			'section_shipping_bar_style',
			array(
				'label' => __( 'Progress Bar Colors & Sizes', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'shipping_typography',
				'selector' => '{{WRAPPER}} .wsp-ship-head, {{WRAPPER}} .wsp-ship-sub',
			)
		);

		$this->add_control(
			'shipping_bar_track_color',
			array(
				'label'     => __( 'Track Background Color', 'wsp-elementor-product' ),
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

		$this->add_responsive_control(
			'shipping_track_height',
			array(
				'label'      => __( 'Progress Track Height', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 4, 'max' => 18 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-ship-track' => 'height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product, bool $is_editor ): void {
				$initial_selection = $product->is_type( 'variable' ) ? Woodmart_Compat::get_initial_variation_selection( $product, true ) : array( 'variation' => null );
				$initial_variation = ( $initial_selection['variation'] instanceof \WC_Product_Variation ) ? $initial_selection['variation'] : null;

				Plugin::load_template(
					'single-product/free-shipping-bar.php',
					array(
						'settings'          => $settings,
						'product'           => $product,
						'initial_variation' => $initial_variation,
						'is_editor'         => $is_editor,
					)
				);
			}
		);
	}
}
