<?php
/**
 * Elementor Widget: Veltron Login, Register & OTP Auth Studio (`wsp_auth_studio`).
 *
 * Theme-agnostic widget supporting both full inline Auth Forms (Password, SMS OTP,
 * Email OTP, Google Sign-In, Email Verification) and Header Trigger Buttons that open
 * the Auth Studio modal from anywhere on the site.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Admin_Hub;
use WSP_Elementor_Product\Auth_Studio;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

class Auth_Studio_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_auth_studio';
	}

	public function get_title(): string {
		return __( 'Veltron Login, Register & OTP Studio', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-lock-user';
	}

	public function get_categories(): array {
		return array( 'wsp-product-pro', 'likadeo_luxury_category', 'woocommerce-elements', 'general' );
	}

	public function get_keywords(): array {
		return array( 'login', 'register', 'auth', 'otp', 'sms', 'google', 'account', 'signin', 'veltron' );
	}

	public function get_style_depends(): array {
		return array( 'wsp-auth-studio' );
	}

	public function get_script_depends(): array {
		return array( 'wsp-auth-studio' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_layout',
			array(
				'label' => __( 'Display Mode & Preset', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'display_mode',
			array(
				'label'   => __( 'Widget Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inline',
				'options' => array(
					'inline'  => __( 'Full Login / Registration Form (Inline Card)', 'wsp-elementor-product' ),
					'trigger' => __( 'Header Sign-In Button (Opens Auth Modal)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'preset',
			array(
				'label'     => __( 'Visual Design Preset', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'global',
				'condition' => array( 'display_mode' => 'inline' ),
				'options'   => array(
					'global'         => __( 'Follow Auth Studio Dashboard', 'wsp-elementor-product' ),
					'atelier_split'  => __( 'Atelier Split Showcase (2-Column)', 'wsp-elementor-product' ),
					'noir_card'      => __( 'Noir & Champagne Gold (Dark)', 'wsp-elementor-product' ),
					'glass_minimal'  => __( 'Frosted Glass Minimal', 'wsp-elementor-product' ),
					'editorial_tabs' => __( 'Editorial Hairline Tabs', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'default_tab',
			array(
				'label'   => __( 'Initial Active Tab', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto',
				'options' => array(
					'auto'      => __( 'Follow Dashboard Default', 'wsp-elementor-product' ),
					'login'     => __( 'Password Sign-In', 'wsp-elementor-product' ),
					'register'  => __( 'Registration', 'wsp-elementor-product' ),
					'sms_otp'   => __( 'SMS OTP Code', 'wsp-elementor-product' ),
					'email_otp' => __( 'Email OTP Code', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'show_showcase',
			array(
				'label'     => __( 'Show Brand Showcase Side Panel', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'inherit',
				'condition' => array( 'display_mode' => 'inline' ),
				'options'   => array(
					'inherit' => __( 'Follow Dashboard', 'wsp-elementor-product' ),
					'yes'     => __( 'Show', 'wsp-elementor-product' ),
					'no'      => __( 'Hide (Form Only)', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'trigger_label',
			array(
				'label'       => __( 'Button Label (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Leave blank for multilingual default', 'wsp-elementor-product' ),
				'condition'   => array( 'display_mode' => 'trigger' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_copy',
			array(
				'label'     => __( 'Headings & Showcase Banner', 'wsp-elementor-product' ),
				'tab'       => Controls_Manager::TAB_CONTENT,
				'condition' => array( 'display_mode' => 'inline' ),
			)
		);

		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Form Heading (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Multilingual default', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'subheading',
			array(
				'label'       => __( 'Form Subtitle (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Multilingual default', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'showcase_title',
			array(
				'label'       => __( 'Showcase Title (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Multilingual default', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'showcase_sub',
			array(
				'label'       => __( 'Showcase Subtitle (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => '',
				'placeholder' => __( 'Multilingual default', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'showcase_bg_image',
			array(
				'label'   => __( 'Showcase Background Image', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::MEDIA,
				'default' => array( 'url' => '' ),
			)
		);

		$this->end_controls_section();

		/* ---------------- STYLE TAB ---------------- */
		$this->start_controls_section(
			'sec_style',
			array(
				'label' => __( 'Colors, Geometry & Typography', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label'     => __( 'Primary Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-auth-wrap, {{WRAPPER}} .wsp-auth-trigger-btn' => '--wsp-auth-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'ink_color',
			array(
				'label'     => __( 'Ink / Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-auth-wrap, {{WRAPPER}} .wsp-auth-trigger-btn' => '--wsp-auth-ink: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'surface_bg',
			array(
				'label'     => __( 'Card Background Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-auth-wrap, {{WRAPPER}} .wsp-auth-trigger-btn' => '--wsp-auth-bg: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_radius',
			array(
				'label'      => __( 'Card Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 40 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-auth-wrap' => '--wsp-auth-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'label'    => __( 'Card Box Shadow', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-auth-card',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_heading',
				'label'    => __( 'Heading Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-auth-heading',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_button',
				'label'    => __( 'Submit Button Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-auth-submit',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		if ( ! Auth_Studio::is_enabled() ) {
			if ( Plugin::is_elementor_editor() ) {
				echo '<div class="wsp-editor-notice">' . esc_html__( 'Auth Studio is currently turned OFF in Veltron Commerce -> Account & Auth Builder.', 'wsp-elementor-product' ) . '</div>';
			}
			return;
		}
		if ( class_exists( Admin_Hub::class ) && ! Admin_Hub::is_widget_enabled( 'wsp_auth_studio' ) ) {
			if ( Plugin::is_elementor_editor() ) {
				echo '<div class="wsp-editor-notice">' . esc_html__( 'This widget is disabled in Veltron Commerce -> Dashboard & Widgets.', 'wsp-elementor-product' ) . '</div>';
			}
			return;
		}

		$s = $this->get_settings_for_display();
		if ( 'trigger' === ( $s['display_mode'] ?? 'inline' ) ) {
			echo Auth_Studio::shortcode_trigger( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				array(
					'trigger_label' => (string) ( $s['trigger_label'] ?? '' ),
					'default_tab'   => (string) ( $s['default_tab'] ?? 'login' ),
				)
			);
			return;
		}

		$cfg     = Auth_Studio::get_config();
		$enforce = 'yes' === ( $cfg['enforce_global'] ?? 'no' );

		$opts = array(
			'context'        => 'elementor_widget',
			'preset'         => $enforce ? 'global' : (string) ( $s['preset'] ?? 'global' ),
			'default_tab'    => (string) ( $s['default_tab'] ?? 'auto' ),
			'show_showcase'  => $enforce ? 'inherit' : (string) ( $s['show_showcase'] ?? 'inherit' ),
			'force_showcase' => ! $enforce && 'yes' === ( $s['show_showcase'] ?? '' ),
			'heading'        => (string) ( $s['heading'] ?? '' ),
			'subheading'     => (string) ( $s['subheading'] ?? '' ),
			'showcase_title' => (string) ( $s['showcase_title'] ?? '' ),
			'showcase_sub'   => (string) ( $s['showcase_sub'] ?? '' ),
		);
		if ( ! $enforce ) {
			if ( ! empty( $s['accent_color'] ) ) {
				$opts['accent_color'] = (string) $s['accent_color'];
			}
			if ( ! empty( $s['ink_color'] ) ) {
				$opts['ink_color'] = (string) $s['ink_color'];
			}
			if ( ! empty( $s['surface_bg'] ) ) {
				$opts['surface_bg'] = (string) $s['surface_bg'];
			}
			if ( isset( $s['card_radius']['size'] ) && '' !== (string) $s['card_radius']['size'] ) {
				$opts['card_radius'] = (int) $s['card_radius']['size'];
			}
			if ( ! empty( $s['showcase_bg_image']['url'] ) ) {
				$opts['showcase_bg_image'] = (string) $s['showcase_bg_image']['url'];
			}
		}

		echo Auth_Studio::render_auth_box( $opts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
