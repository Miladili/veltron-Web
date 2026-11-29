<?php
/**
 * Elementor Widget: Veltron Promo Bar.
 *
 * The bar has always been an automatic hook pinned to the top of every page.
 * That is convenient, but it means a merchant cannot put it where a design
 * needs it — inside a landing-page hero, under a heading, in a popup template.
 * This widget reuses the exact same markup and script, with per-placement
 * overrides, and leaves the automatic bar alone unless it is switched off.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Promo_Bar;

defined( 'ABSPATH' ) || exit;

final class Promo_Bar_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_promo_bar';
	}

	public function get_title(): string {
		return __( 'Veltron Promo Bar', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-price-list';
	}

	public function get_categories(): array {
		return array( 'wsp-product-pro' );
	}

	public function get_keywords(): array {
		return array( 'promo', 'bar', 'countdown', 'coupon', 'offer', 'sale', 'veltron' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_content',
			array(
				'label' => __( 'Bar content', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'source',
			array(
				'label'       => __( 'Content source', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT,
				'default'     => 'global',
				'options'     => array(
					'global'  => __( 'Use the global campaign bar', 'wsp-elementor-product' ),
					'custom'  => __( 'Write a separate message for this placement', 'wsp-elementor-product' ),
				),
				'description' => __( 'Global keeps one message everywhere. A separate message lets this placement say something else — useful on a landing page.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'text',
			array(
				'label'     => __( 'Message', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Launch week — 15% off everything', 'wsp-elementor-product' ),
				'condition' => array( 'source' => 'custom' ),
				'dynamic'   => array( 'active' => true ),
			)
		);

		$this->add_control(
			'code',
			array(
				'label'     => __( 'Coupon code', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'source' => 'custom' ),
				'description' => __( 'Leave empty to hide the copyable code chip.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'ends',
			array(
				'label'       => __( 'Countdown ends', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::DATE_TIME,
				'default'     => '',
				'condition'   => array( 'source' => 'custom' ),
				'description' => __( 'Leave empty for no countdown.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'cta',
			array(
				'label'     => __( 'Button label', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => '',
				'condition' => array( 'source' => 'custom' ),
			)
		);

		$this->add_control(
			'url',
			array(
				'label'     => __( 'Button link', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::URL,
				'default'   => array( 'url' => '' ),
				'condition' => array( 'source' => 'custom' ),
			)
		);

		$this->add_control(
			'force',
			array(
				'label'        => __( 'Show even when the schedule says no', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'label_off'    => __( 'Respect schedule', 'wsp-elementor-product' ),
				'label_on'     => __( 'Always show', 'wsp-elementor-product' ),
				'description'  => __( 'A bar you placed on purpose should normally render. Turn this off to have it disappear outside the global campaign window.', 'wsp-elementor-product' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_style',
			array(
				'label' => __( 'Colours', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'bg',
			array(
				'label'       => __( 'Background', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::COLOR,
				'default'     => '',
				'description' => __( 'Empty uses the campaign bar colours.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'fg',
			array(
				'label'   => __( 'Text', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::COLOR,
				'default' => '',
			)
		);

		$this->add_control(
			'accent',
			array(
				'label'   => __( 'Accent', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::COLOR,
				'default' => '',
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		if ( ! class_exists( Promo_Bar::class ) ) {
			return;
		}

		$s      = $this->get_settings_for_display();
		$custom = 'custom' === ( $s['source'] ?? 'global' );

		$overrides = array();
		if ( $custom ) {
			$overrides['bar_text'] = (string) ( $s['text'] ?? '' );
			$overrides['bar_code'] = strtoupper( preg_replace( '/[^A-Za-z0-9_-]/', '', (string) ( $s['code'] ?? '' ) ) );
			$overrides['bar_cta']  = (string) ( $s['cta'] ?? '' );
			$overrides['bar_url']  = (string) ( $s['url']['url'] ?? '' );
			$overrides['bar_ends'] = (string) ( $s['ends'] ?? '' );
		}
		foreach ( array( 'bg' => 'bar_bg', 'fg' => 'bar_fg', 'accent' => 'accent' ) as $field => $key ) {
			$value = (string) ( $s[ $field ] ?? '' );
			if ( '' !== $value ) {
				$overrides[ $key ] = $value;
			}
		}

		$html = Promo_Bar::bar_html( $overrides, 'yes' === (string) ( $s['force'] ?? 'yes' ) );
		if ( '' === $html ) {
			return;
		}

		echo '<div class="wsp-pb-embed">' . $html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
}
