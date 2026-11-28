<?php
/**
 * Elementor Widget: Veltron AI Concierge.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\AI_Concierge;

defined( 'ABSPATH' ) || exit;

final class AI_Concierge_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_ai_concierge';
	}

	public function get_title(): string {
		return __( 'Veltron AI Concierge', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-chat-bubble-ellipsis';
	}

	public function get_categories(): array {
		return array( 'wsp-product-pro' );
	}

	public function get_keywords(): array {
		return array( 'ai', 'chat', 'concierge', 'assistant', 'shopping', 'veltron' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_concierge',
			array(
				'label' => __( 'Concierge', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'mode',
			array(
				'label'   => __( 'Presentation', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'inline'  => __( 'Inline chat panel', 'wsp-elementor-product' ),
					'launcher' => __( 'Button that opens the floating bubble', 'wsp-elementor-product' ),
				),
				'default' => 'inline',
			)
		);

		$this->add_control(
			'height',
			array(
				'label'      => __( 'Panel height', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'range'      => array( 'px' => array( 'min' => 380, 'max' => 760 ) ),
				'default'    => array( 'size' => 560 ),
				'size_units' => array( 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-aic-inline' => '--wsp-aic-height: {{SIZE}}{{UNIT}};',
				),
				'condition'  => array( 'mode' => 'inline' ),
			)
		);

		$this->add_control(
			'heading_text',
			array(
				'label'     => __( 'Heading (optional)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'mode' => 'inline' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_concierge_style',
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
					'{{WRAPPER}} .wsp-aic' => '--wsp-aic-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'radius',
			array(
				'label'     => __( 'Corner radius', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array( 'px' => array( 'min' => 0, 'max' => 36 ) ),
				'selectors' => array(
					'{{WRAPPER}} .wsp-aic' => '--wsp-aic-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$s = $this->get_settings_for_display();
		if ( ! class_exists( AI_Concierge::class ) ) {
			return;
		}
		echo AI_Concierge::shortcode( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in the renderer.
			array(
				'mode'    => (string) ( $s['mode'] ?? 'inline' ),
				'heading' => (string) ( $s['heading_text'] ?? '' ),
			)
		);
	}
}
