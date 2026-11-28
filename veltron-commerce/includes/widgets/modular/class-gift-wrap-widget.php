<?php
/**
 * Modular Elementor Widget: Category-Aware Gift Wrapping & Greeting Card.
 *
 * Allows placing the interactive Gift Wrapping selector anywhere in a modular
 * Elementor single-product template while automatically syncing selected Gift Box,
 * Greeting Card & Gift Message into the product's Add-to-Cart / Buy-Now submission.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use WSP_Elementor_Product\Gift_Wrapping;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Modular Gift Wrapping & Greeting Card Widget.
 */
class Gift_Wrap_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_gift_wrap';
	}

	public function get_title(): string {
		return __( 'Gift Wrapping & Greeting Card', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-gift wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'gift', 'wrapping', 'box', 'greeting card', 'message', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_gw_info',
			array(
				'label' => __( 'Gift Wrapping Style & Display', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'gw_accent_color',
			array(
				'label'     => __( 'Active Selection Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-gift-wrap-box' => '--wsp-gift-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'gw_bg_color',
			array(
				'label'     => __( 'Card Background Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-gift-wrap-box' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'gw_border_radius',
			array(
				'label'      => __( 'Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 32 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-gift-wrap-box' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				Gift_Wrapping::render_product_selector(
					$product,
					array(
						'standalone' => true,
						'force'      => true,
					)
				);
			}
		);
	}
}
