<?php
/**
 * Modular Elementor Widget: Strategic Custom Info Notice & Smart Coupon Promo.
 *
 * Allows placing custom styled notices OR the rule-aware WooCommerce Coupon Promo
 * anywhere inside an Elementor template (inline next to price, above/below ATC, etc.).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Custom Info Notice & Smart Coupon Promo Widget.
 */
class Info_Notice_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_info_notice';
	}

	public function get_title(): string {
		return __( 'Product Info Notice / Coupon Promo', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-alert wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'notice', 'badge', 'coupon', 'discount', 'promo', 'alert', 'info', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_notice_content',
			array(
				'label' => __( 'Notice & Smart Coupon Settings', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'notice_mode',
			array(
				'label'   => __( 'Notice Content Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'coupon_auto',
				'options' => array(
					'coupon_auto' => __( 'Smart WooCommerce Coupon Promo (Auto Rules)', 'wsp-elementor-product' ),
					'custom'      => __( 'Custom Info Notice Only', 'wsp-elementor-product' ),
					'both'        => __( 'Both Smart Coupon Promo + Custom Notice', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'coupon_promo_template',
			array(
				'label'       => __( 'Coupon Message Template', 'wsp-elementor-product' ),
				'description' => __( 'Placeholders: {amount} and {code}. Also respects per-product overrides in Product Editor.', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Get {amount} off with code {code}', 'wsp-elementor-product' ),
				'condition'   => array(
					'notice_mode' => array( 'coupon_auto', 'both' ),
				),
			)
		);

		$this->add_control(
			'coupon_promo_auto_copy',
			array(
				'label'        => __( 'Click Coupon Code to Copy', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array(
					'notice_mode' => array( 'coupon_auto', 'both' ),
				),
			)
		);

		$this->add_control(
			'custom_notice_text',
			array(
				'label'       => __( 'Custom Info Notice Text', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => __( 'Official warranty & complimentary gift packaging included.', 'wsp-elementor-product' ),
				'placeholder' => __( 'Enter notice copy...', 'wsp-elementor-product' ),
				'condition'   => array(
					'notice_mode' => array( 'custom', 'both' ),
				),
			)
		);

		$this->add_control(
			'custom_notice_icon',
			array(
				'label'     => __( 'Notice Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'sparkles',
				'options'   => array(
					'tag'      => __( 'Discount Tag', 'wsp-elementor-product' ),
					'info'     => __( 'Info Circle', 'wsp-elementor-product' ),
					'sparkles' => __( 'Sparkles', 'wsp-elementor-product' ),
					'shield'   => __( 'Verified Shield', 'wsp-elementor-product' ),
					'truck'    => __( 'Fast Delivery', 'wsp-elementor-product' ),
					'clock'    => __( 'Limited Time', 'wsp-elementor-product' ),
					'none'     => __( 'No Icon', 'wsp-elementor-product' ),
				),
				'condition' => array(
					'notice_mode' => array( 'custom', 'both' ),
				),
			)
		);

		$this->add_responsive_control(
			'notice_align',
			array(
				'label'   => __( 'Alignment', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::CHOOSE,
				'options' => array(
					'flex-start' => array(
						'title' => __( 'Start', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => __( 'Center', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => __( 'End', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .wsp-mod-notice-stack' => 'align-items: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'pill'            => __( 'Soft Luxury Pill', 'wsp-elementor-product' ),
				'soft_bar'        => __( 'Editorial Full Bar', 'wsp-elementor-product' ),
				'glass_tag'       => __( 'Frosted Glass Tag', 'wsp-elementor-product' ),
				'bordered_accent' => __( 'Left Accent Bordered Strip', 'wsp-elementor-product' ),
			),
			'pill'
		);

		$this->start_controls_section(
			'section_notice_style',
			array(
				'label' => __( 'Notice & Coupon Chip Colors', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'notice_typography',
				'selector' => '{{WRAPPER}} .wsp-info-notice, {{WRAPPER}} .wsp-coupon-promo',
			)
		);

		$this->add_control(
			'notice_bg_color',
			array(
				'label'     => __( 'Notice Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-bg: {{VALUE}}; --wsp-coupon-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'notice_border_color',
			array(
				'label'     => __( 'Notice Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-border: {{VALUE}}; --wsp-coupon-border: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'notice_text_color',
			array(
				'label'     => __( 'Notice Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-text: {{VALUE}}; --wsp-coupon-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'notice_icon_color',
			array(
				'label'     => __( 'Icon & Chip Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-notice-icon: {{VALUE}}; --wsp-coupon-chip-bg: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				$mode         = (string) ( $settings['notice_mode'] ?? 'coupon_auto' );
				$style        = (string) ( $settings['visual_preset'] ?? 'pill' );
				$parts        = array();
				$allow_coupon = ! isset( $settings['show_coupon_promo'] ) || 'yes' === $settings['show_coupon_promo'];
				$allow_notice = ! isset( $settings['show_info_notice'] ) || 'yes' === $settings['show_info_notice'];

				if ( $allow_coupon && in_array( $mode, array( 'coupon_auto', 'both' ), true ) ) {
					$coupon_settings                      = $settings;
					$coupon_settings['show_coupon_promo'] = 'yes';
					$coupon_html                          = Plugin::render_coupon_promo_badge( $product, $coupon_settings );
					if ( '' !== $coupon_html ) {
						$parts[] = $coupon_html;
					}
				}

				if ( $allow_notice && in_array( $mode, array( 'custom', 'both' ), true ) ) {
					$notice_html = Plugin::render_info_notice(
						(string) ( $settings['custom_notice_text'] ?? '' ),
						array(
							'style' => $style,
							'icon'  => (string) ( $settings['custom_notice_icon'] ?? 'sparkles' ),
							'class' => 'wsp-notice-standalone',
						)
					);
					if ( '' !== $notice_html ) {
						$parts[] = $notice_html;
					}
				}

				if ( empty( $parts ) ) {
					if ( Plugin::is_elementor_editor() && 'coupon_auto' === $mode ) {
						echo '<div class="wsp-editor-hint">' . esc_html__( 'Smart Coupon Promo: Hidden for this product (no active eligible WooCommerce coupon matched or overridden to Hide).', 'wsp-elementor-product' ) . '</div>';
					}
					return;
				}

				echo '<div class="wsp-mod-notice-stack">' . implode( '', $parts ) . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		);
	}
}
