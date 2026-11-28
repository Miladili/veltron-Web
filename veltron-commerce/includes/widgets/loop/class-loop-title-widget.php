<?php
/**
 * Loop Card: Product Title Widget (Free).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Title_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_title';
	}

	public function get_title(): string {
		return __( 'Loop Product Title', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-title';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'title', 'heading', 'product' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_title',
			array(
				'label' => __( 'Title Settings', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'html_tag',
			array(
				'label'   => __( 'HTML Tag', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'h3',
				'options' => array(
					'h2'   => 'H2',
					'h3'   => 'H3',
					'h4'   => 'H4',
					'div'  => 'div',
					'span' => 'span',
				),
			)
		);

		$this->add_control(
			'line_clamp',
			array(
				'label'   => __( 'Max Lines (Clamp)', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '2',
				'options' => array(
					'1' => __( '1 Line', 'wsp-elementor-product' ),
					'2' => __( '2 Lines', 'wsp-elementor-product' ),
					'3' => __( '3 Lines', 'wsp-elementor-product' ),
					'0' => __( 'Unlimited', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'link_product',
			array(
				'label'        => __( 'Link to Product Page', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_title_style',
			array(
				'label' => __( 'Typography & Color', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .wsp-loop-title',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#0f172a',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-title, {{WRAPPER}} .wsp-loop-title a' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'title_hover_color',
			array(
				'label'     => __( 'Hover Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#b8965a',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-title a:hover' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		Plugin::print_inline_css_once();
		$s       = $this->get_settings_for_display();
		$product = Loop_Card_Helper::resolve_loop_product( $s );
		if ( ! $product ) {
			Loop_Card_Helper::render_editor_placeholder( __( 'Loop Product Title', 'wsp-elementor-product' ) );
			return;
		}

		$allowed = array( 'h2', 'h3', 'h4', 'div', 'span' );
		$tag     = in_array( $s['html_tag'] ?? 'h3', $allowed, true ) ? (string) $s['html_tag'] : 'h3';
		$clamp   = absint( $s['line_clamp'] ?? 2 );
		$style   = $clamp > 0 ? sprintf( 'display:-webkit-box;-webkit-line-clamp:%d;-webkit-box-orient:vertical;overflow:hidden;', $clamp ) : '';

		echo '<' . $tag . ' class="wsp-loop-title" style="' . esc_attr( $style ) . '">'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		if ( 'yes' === ( $s['link_product'] ?? 'yes' ) ) {
			echo '<a href="' . esc_url( $product->get_permalink() ) . '">' . esc_html( $product->get_name() ) . '</a>';
		} else {
			echo esc_html( $product->get_name() );
		}
		echo '</' . $tag . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
