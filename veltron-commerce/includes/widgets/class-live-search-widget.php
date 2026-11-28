<?php
/**
 * Elementor Widget: Veltron Instant Live Search.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Live_Search_Compare;

defined( 'ABSPATH' ) || exit;

final class Live_Search_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_live_search';
	}

	public function get_title(): string {
		return __( 'Veltron Instant Live Search', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-search';
	}

	public function get_categories(): array {
		return array( 'wsp-product-pro' );
	}

	public function get_keywords(): array {
		return array( 'search', 'live search', 'sku', 'ajax', 'woocommerce', 'veltron' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_ls_content',
			array(
				'label' => __( 'Live Search Settings', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'placeholder',
			array(
				'label'   => __( 'Placeholder', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Search products, brands, or SKU...', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Max Results', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 3,
				'max'     => 20,
				'default' => 8,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Button Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-ls-submit' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		if ( class_exists( Live_Search_Compare::class ) ) {
			echo Live_Search_Compare::shortcode_live_search(
				array(
					'placeholder' => (string) ( $s['placeholder'] ?? '' ),
					'limit'       => (int) ( $s['limit'] ?? 8 ),
				)
			); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}
}
