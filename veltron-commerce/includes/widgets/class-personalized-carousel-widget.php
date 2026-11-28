<?php
/**
 * Elementor Widget: Personalized Luxury & Modern Product Carousel (Shop & Archive Suite).
 *
 * Lives inside the Shop / AuraShop Widgets section and renders a styled, conversion-focused
 * personalized product carousel + optional affinity category pills driven by customer history,
 * wishlist & browsing behavior — featuring 6 luxury/modern visual styles and 8 curated palettes.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Smart_Recommendations;

defined( 'ABSPATH' ) || exit;

class Personalized_Carousel_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_personalized_carousel';
	}

	public function get_title(): string {
		return __( 'Veltron Personalized Recommendations Carousel', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-media-carousel';
	}

	public function get_categories(): array {
		return array( 'aurashop-suite', 'veltron-commerce', 'wsp-product-pro', 'woocommerce-elements' );
	}

	public function get_keywords(): array {
		return array( 'personalized', 'recommendations', 'carousel', 'shop', 'archive', 'luxury', 'aurashop', 'veltron' );
	}

	public function get_style_depends(): array {
		return array( 'wsp-growth-engine' );
	}

	public function get_script_depends(): array {
		return array( 'wsp-growth-engine' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_content',
			array(
				'label' => __( 'Content & Layout', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'heading',
			array(
				'label'       => __( 'Carousel Heading (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Auto multilingual heading', 'wsp-elementor-product' ),
			)
		);

		$styles = class_exists( Smart_Recommendations::class )
			? Smart_Recommendations::get_carousel_design_styles()
			: array( 'luxury_atelier' => 'Luxury Atelier' );

		$this->add_control(
			'design_style',
			array(
				'label'   => __( 'Luxury / Modern Design Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'luxury_atelier',
				'options' => $styles,
			)
		);

		$pal_opts = array();
		if ( class_exists( Smart_Recommendations::class ) ) {
			foreach ( Smart_Recommendations::get_carousel_palettes() as $pk => $pv ) {
				$pal_opts[ $pk ] = (string) ( $pv['label'] ?? $pk );
			}
		}
		$pal_opts['custom'] = __( 'Custom Colors Below', 'wsp-elementor-product' );

		$this->add_control(
			'color_palette',
			array(
				'label'   => __( 'Color Palette Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'auto_sync',
				'options' => $pal_opts,
			)
		);

		$this->add_control(
			'show_cats',
			array(
				'label'        => __( 'Show Personalized Category Pills', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'limit',
			array(
				'label'   => __( 'Number of Products', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 3,
				'max'     => 16,
				'default' => 8,
			)
		);

		$this->add_control(
			'cols_desktop',
			array(
				'label'   => __( 'Visible Columns (Desktop)', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '4',
				'options' => array(
					'3' => '3',
					'4' => '4',
					'5' => '5',
					'6' => '6',
				),
			)
		);

		$this->add_control(
			'cols_tablet',
			array(
				'label'   => __( 'Visible Columns (Tablet)', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '3',
				'options' => array(
					'2' => '2',
					'3' => '3',
					'4' => '4',
				),
			)
		);

		$this->add_control(
			'cols_mobile',
			array(
				'label'   => __( 'Visible Columns (Mobile)', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '2',
				'options' => array(
					'1' => '1',
					'2' => '2',
				),
			)
		);

		$this->add_control(
			'image_aspect',
			array(
				'label'   => __( 'Product Image Aspect Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1/1',
				'options' => array(
					'1/1' => __( '1:1 Square (Jewelry / Boutique)', 'wsp-elementor-product' ),
					'4/5' => __( '4:5 Portrait (Editorial)', 'wsp-elementor-product' ),
					'3/4' => __( '3:4 Tall Gallery', 'wsp-elementor-product' ),
					'4/3' => __( '4:3 Landscape', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'show_badge',
			array(
				'label'        => __( 'Show Discount / Highlight Badges', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_rating',
			array(
				'label'        => __( 'Show Star Ratings', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_wishlist',
			array(
				'label'        => __( 'Show Wishlist Heart Toggle', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_quick_atc',
			array(
				'label'        => __( 'Show Instant Add-to-Cart Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_style',
			array(
				'label' => __( 'Colors & Fine-Tuning', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'accent_color',
			array(
				'label' => __( 'Primary / Accent Override', 'wsp-elementor-product' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'gold_color',
			array(
				'label' => __( 'Secondary / Gold Trim Override', 'wsp-elementor-product' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'surface_color',
			array(
				'label' => __( 'Container Background Override', 'wsp-elementor-product' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'card_bg_color',
			array(
				'label' => __( 'Card Background Override', 'wsp-elementor-product' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'text_color',
			array(
				'label' => __( 'Heading & Text Color Override', 'wsp-elementor-product' ),
				'type'  => Controls_Manager::COLOR,
			)
		);

		$this->add_control(
			'card_radius',
			array(
				'label'   => __( 'Card Corner Radius (px)', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'min'     => 0,
				'max'     => 32,
				'default' => 14,
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		if ( ! class_exists( Smart_Recommendations::class ) || ! Smart_Recommendations::is_enabled() ) {
			return;
		}
		$s = $this->get_settings_for_display();
		echo Smart_Recommendations::render_personalized_archive_strip( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			array(
				'title'          => (string) ( $s['heading'] ?? '' ),
				'show_cats'      => 'yes' === (string) ( $s['show_cats'] ?? 'yes' ),
				'limit'          => max( 3, min( 16, (int) ( $s['limit'] ?? 8 ) ) ),
				'style'          => (string) ( $s['design_style'] ?? 'luxury_atelier' ),
				'palette'        => (string) ( $s['color_palette'] ?? 'auto_sync' ),
				'cols_desktop'   => (int) ( $s['cols_desktop'] ?? 4 ),
				'cols_tablet'    => (int) ( $s['cols_tablet'] ?? 3 ),
				'cols_mobile'    => (int) ( $s['cols_mobile'] ?? 2 ),
				'aspect'         => (string) ( $s['image_aspect'] ?? '1/1' ),
				'show_badge'     => 'yes' === (string) ( $s['show_badge'] ?? 'yes' ),
				'show_rating'    => 'yes' === (string) ( $s['show_rating'] ?? 'yes' ),
				'show_wishlist'  => 'yes' === (string) ( $s['show_wishlist'] ?? 'yes' ),
				'show_quick_atc' => 'yes' === (string) ( $s['show_quick_atc'] ?? 'yes' ),
				'accent_color'   => (string) ( $s['accent_color'] ?? '' ),
				'gold_color'     => (string) ( $s['gold_color'] ?? '' ),
				'surface_color'  => (string) ( $s['surface_color'] ?? '' ),
				'card_bg_color'  => (string) ( $s['card_bg_color'] ?? '' ),
				'text_color'     => (string) ( $s['text_color'] ?? '' ),
				'card_radius'    => isset( $s['card_radius'] ) && '' !== (string) $s['card_radius'] ? (int) $s['card_radius'] : null,
				'context'        => 'elementor',
				'force_show'     => true,
			)
		);
	}
}
