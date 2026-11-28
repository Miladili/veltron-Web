<?php
/**
 * Elementor Widget: Veltron AI Smart Search.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\AI_Search;

defined( 'ABSPATH' ) || exit;

final class AI_Search_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_ai_search';
	}

	public function get_title(): string {
		return __( 'Veltron AI Smart Search', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-search-bold';
	}

	public function get_categories(): array {
		return array( 'wsp-product-pro' );
	}

	public function get_keywords(): array {
		return array( 'ai', 'search', 'voice', 'image', 'colour', 'smart', 'veltron', 'woocommerce' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_ai_search',
			array(
				'label' => __( 'Smart Search', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'placeholder',
			array(
				'label'   => __( 'Placeholder', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => '',
			)
		);

		$this->add_control(
			'layout',
			array(
				'label'   => __( 'Layout', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					''        => __( 'Default (from settings)', 'wsp-elementor-product' ),
					'pill'    => __( 'Pill', 'wsp-elementor-product' ),
					'panel'   => __( 'Panel', 'wsp-elementor-product' ),
					'minimal' => __( 'Minimal', 'wsp-elementor-product' ),
				),
				'default' => '',
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Results', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 3,
				'max'     => 24,
				'default' => 8,
			)
		);

		$this->add_control(
			'voice',
			array(
				'label'        => __( 'Voice search', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'On', 'wsp-elementor-product' ),
				'label_off'    => __( 'Off', 'wsp-elementor-product' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'visual',
			array(
				'label'        => __( 'Image / colour search', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'label_on'     => __( 'On', 'wsp-elementor-product' ),
				'label_off'    => __( 'Off', 'wsp-elementor-product' ),
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_ai_search_style',
			array(
				'label' => __( 'Style', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'accent',
			array(
				'label'     => __( 'Accent colour', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-ais' => '--wsp-ais-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'radius',
			array(
				'label'     => __( 'Corner radius', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'selectors' => array(
					'{{WRAPPER}} .wsp-ais' => '--wsp-ais-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		if ( ! class_exists( AI_Search::class ) ) {
			return;
		}
		echo AI_Search::shortcode( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
			array(
				'placeholder' => (string) ( $s['placeholder'] ?? '' ),
				'layout'      => (string) ( $s['layout'] ?? '' ),
				'limit'       => (int) ( $s['limit'] ?? 8 ),
				'voice'       => ( 'yes' === ( $s['voice'] ?? '' ) ) ? 'yes' : '',
				'visual'      => ( 'yes' === ( $s['visual'] ?? '' ) ) ? 'yes' : '',
			)
		);
	}
}
