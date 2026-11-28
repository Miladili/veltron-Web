<?php
/**
 * Elementor Widget: Luxury Account Dashboard (My Account + Loyalty + Gift Studio).
 *
 * Keeps the backward-compatible Elementor slug `likadeo_account_dashboard` so existing
 * Elementor My Account pages upgrade automatically with zero breakage, while exposing
 * 5 visual presets and comprehensive Elementor Style & Typography controls.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Account_Dashboard;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

class Account_Dashboard_Widget extends Widget_Base {

	public function get_name(): string {
		return 'likadeo_account_dashboard';
	}

	public function get_title(): string {
		return __( 'Veltron Account Dashboard (My Account & Loyalty)', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-user-circle-o';
	}

	public function get_categories(): array {
		return array( 'wsp-product-pro', 'likadeo_luxury_category', 'woocommerce-elements' );
	}

	public function get_keywords(): array {
		return array( 'account', 'dashboard', 'my account', 'mein konto', 'mon compte', 'loyalty', 'points', 'gift', 'orders', 'veltron' );
	}

	public function get_style_depends(): array {
		return array( 'wsp-frontend' );
	}

	public function get_script_depends(): array {
		return array( 'wsp-frontend' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$cfg = Account_Dashboard::get_config();

		/* =========================================================
		 * CONTENT: Layout, Preset & Sections
		 * ========================================================= */
		$this->start_controls_section(
			'sec_acc_layout',
			array(
				'label' => __( 'Layout, Presets & Sections', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'style_preset',
			array(
				'label'   => __( 'Visual Design Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'      => __( 'Follow Veltron Commerce Dashboard', 'wsp-elementor-product' ),
					'atelier'      => __( 'Atelier Bento Studio (Warm Ivory & Gold)', 'wsp-elementor-product' ),
					'editorial'    => __( 'Minimal Editorial (Crisp White)', 'wsp-elementor-product' ),
					'obsidian'     => __( 'Obsidian Gold (Dark Hero Header)', 'wsp-elementor-product' ),
					'rose_pearl'   => __( 'Champagne Rose & Pearl', 'wsp-elementor-product' ),
					'emerald_gold' => __( 'Royal Emerald & Gold', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'mobile_nav_style',
			array(
				'label'   => __( 'Mobile Navigation Layout', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'      => __( 'Follow Veltron Commerce Dashboard', 'wsp-elementor-product' ),
					'pills_wrap'   => __( 'Responsive Pill Grid (Wrap — All Tabs Visible)', 'wsp-elementor-product' ),
					'pills_scroll' => __( 'Compact Single-Row Scroll Strip', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'show_header_stats',
			array(
				'label'        => __( 'Show Header KPI Stats Row', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => (string) ( $cfg['show_header_stats'] ?? 'yes' ),
			)
		);

		$this->add_control(
			'show_coupons_wallet',
			array(
				'label'        => __( 'Show Coupons & Vouchers Wallet', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => (string) ( $cfg['show_coupons_wallet'] ?? 'yes' ),
			)
		);

		$this->add_control(
			'show_gift_showcase',
			array(
				'label'        => __( 'Show Gift Orders & Gift Boxes Showcase', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_vip_banner',
			array(
				'label'        => __( 'Show VIP Club Welcome Strip', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => (string) ( $cfg['show_vip_banner'] ?? 'yes' ),
			)
		);

		$this->add_control(
			'vip_title',
			array(
				'label'       => __( 'VIP Banner Title Override', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Auto multilingual VIP title', 'wsp-elementor-product' ),
				'label_block' => true,
				'condition'   => array( 'show_vip_banner' => 'yes' ),
			)
		);

		$this->add_control(
			'vip_desc',
			array(
				'label'       => __( 'VIP Banner Description Override', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXTAREA,
				'rows'        => 2,
				'default'     => '',
				'placeholder' => __( 'Auto multilingual VIP description', 'wsp-elementor-product' ),
				'condition'   => array( 'show_vip_banner' => 'yes' ),
			)
		);

		$this->add_control(
			'show_recent_orders',
			array(
				'label'        => __( 'Show Recent Orders Table', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => (string) ( $cfg['show_recent_orders'] ?? 'yes' ),
			)
		);

		$this->add_control(
			'show_addresses',
			array(
				'label'        => __( 'Show Billing & Shipping Addresses', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => (string) ( $cfg['show_addresses'] ?? 'yes' ),
			)
		);

		$this->end_controls_section();

		/* =========================================================
		 * STYLE: Brand Colors & Surfaces
		 * ========================================================= */
		$this->start_controls_section(
			'sec_acc_colors',
			array(
				'label' => __( 'Brand Colors & Surfaces', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'brand_gold_color',
			array(
				'label'     => __( 'Primary Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell' => '--wsp-acc-gold: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'brand_ink_color',
			array(
				'label'     => __( 'Primary Ink / Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '',
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell' => '--wsp-acc-ink: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'shell_bg_color',
			array(
				'label'     => __( 'Outer Container Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_surface_bg',
			array(
				'label'     => __( 'Content Cards Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-stage, {{WRAPPER}} .wsp-acc-shell .wsp-acc-section-card, {{WRAPPER}} .wsp-acc-shell .wsp-acc-nav' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_border_color',
			array(
				'label'     => __( 'Card Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-stage, {{WRAPPER}} .wsp-acc-shell .wsp-acc-section-card, {{WRAPPER}} .wsp-acc-shell .wsp-acc-nav, {{WRAPPER}} .wsp-acc-shell .wsp-acc-hero' => 'border-color: {{VALUE}};',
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
					'px' => array(
						'min' => 0,
						'max' => 32,
					),
				),
				'default'    => array(
					'size' => absint( $cfg['card_radius'] ?? 16 ),
					'unit' => 'px',
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-acc-shell' => '--wsp-acc-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'shell_max_width',
			array(
				'label'      => __( 'Max Container Width', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array( 'min' => 700, 'max' => 1600 ),
					'%'  => array( 'min' => 50, 'max' => 100 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-acc-shell' => 'max-width: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .wsp-acc-hero, {{WRAPPER}} .wsp-acc-nav, {{WRAPPER}} .wsp-acc-stage',
			)
		);

		$this->end_controls_section();

		/* =========================================================
		 * STYLE: Hero Header & KPI Tiles
		 * ========================================================= */
		$this->start_controls_section(
			'sec_acc_hero_style',
			array(
				'label' => __( 'Hero Header & KPI Tiles', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'hero_bg_color',
			array(
				'label'     => __( 'Hero Banner Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-hero' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'hero_text_color',
			array(
				'label'     => __( 'Hero Greeting Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-name, {{WRAPPER}} .wsp-acc-shell .wsp-acc-email' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'kpi_tile_bg',
			array(
				'label'     => __( 'KPI Tile Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-kpi' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'kpi_val_color',
			array(
				'label'     => __( 'KPI Number Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-kpi-val' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'hero_name_typography',
				'label'    => __( 'Greeting Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-acc-shell .wsp-acc-name',
			)
		);

		$this->end_controls_section();

		/* =========================================================
		 * STYLE: Navigation Tabs & Buttons
		 * ========================================================= */
		$this->start_controls_section(
			'sec_acc_nav_style',
			array(
				'label' => __( 'Navigation Tabs & Buttons', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'nav_item_color',
			array(
				'label'     => __( 'Tab Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-nav-item a' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'nav_active_bg',
			array(
				'label'     => __( 'Active Tab Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-nav-item.is-active > a' => 'background: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'nav_active_color',
			array(
				'label'     => __( 'Active Tab Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-nav-item.is-active > a' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_bg_color',
			array(
				'label'     => __( 'Action Buttons Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-pill-btn:not(.is-outline), {{WRAPPER}} .wsp-acc-shell .woocommerce-button.button' => 'background: {{VALUE}}; border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_text_color',
			array(
				'label'     => __( 'Action Buttons Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-acc-shell .wsp-acc-pill-btn:not(.is-outline), {{WRAPPER}} .wsp-acc-shell .woocommerce-button.button' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'nav_typography',
				'label'    => __( 'Navigation Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-acc-shell .wsp-acc-nav-item a',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'body_typography',
				'label'    => __( 'Dashboard Content Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-acc-shell .wsp-acc-stage',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		if ( ! Account_Dashboard::is_enabled() ) {
			return;
		}
		if ( class_exists( \WSP_Elementor_Product\Admin_Hub::class ) && ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'likadeo_account_dashboard' ) ) {
			if ( \WSP_Elementor_Product\Plugin::is_elementor_editor() ) {
				echo '<div class="wsp-editor-notice">' . esc_html__( 'This widget is disabled in Veltron Commerce -> Dashboard & Widgets.', 'wsp-elementor-product' ) . '</div>';
			}
			return;
		}
		$settings = $this->get_settings_for_display();

		if ( class_exists( Plugin::class ) ) {
			Plugin::enqueue_widget_assets();
			Plugin::print_inline_css_once();
		}

		Account_Dashboard::render_dashboard( is_array( $settings ) ? $settings : array() );
	}
}
