<?php
/**
 * Loop Card: Meta, Categories, Rating, Excerpt & Smart Industry Pills Widget (Free).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Meta_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_meta';
	}

	public function get_title(): string {
		return __( 'Loop Meta & Industry Pills', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-meta';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'meta', 'category', 'rating', 'pills', 'diet', 'spice', 'notes', 'excerpt' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_meta',
			array(
				'label' => __( 'Data Source', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'meta_source',
			array(
				'label'   => __( 'Meta Content', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'domain_pills',
				'options' => array(
					'domain_pills' => __( 'Smart Industry Pills (Dietary, Spice, Olfactive)', 'wsp-elementor-product' ),
					'category'     => __( 'Primary Category', 'wsp-elementor-product' ),
					'rating'       => __( 'Star Rating & Reviews Count', 'wsp-elementor-product' ),
					'stock'        => __( 'Stock Availability Badge', 'wsp-elementor-product' ),
					'excerpt'      => __( 'Short Description / Dish Ingredients', 'wsp-elementor-product' ),
					'sku'          => __( 'SKU', 'wsp-elementor-product' ),
					'custom_meta'  => __( 'Custom WooCommerce Meta Key', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'custom_meta_key',
			array(
				'label'       => __( 'Custom Meta Key', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. _prep_time or _calories', 'wsp-elementor-product' ),
				'condition'   => array( 'meta_source' => 'custom_meta' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_meta_style',
			array(
				'label' => __( 'Badge & Text Style', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'pill_bg',
			array(
				'label'     => __( 'Pill Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f1f5f9',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-pill' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'pill_color',
			array(
				'label'     => __( 'Pill Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#334155',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-pill, {{WRAPPER}} .wsp-loop-meta-txt' => 'color: {{VALUE}};',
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
			Loop_Card_Helper::render_editor_placeholder( __( 'Loop Meta / Pills', 'wsp-elementor-product' ) );
			return;
		}

		$src = sanitize_key( (string) ( $s['meta_source'] ?? 'domain_pills' ) );

		if ( 'domain_pills' === $src ) {
			$pills = array();
			if ( class_exists( '\AuraShop_Smart_Extractor' ) ) {
				$pills = \AuraShop_Smart_Extractor::instance()->get_product_domain_pills( $product->get_id(), 'auto', 3 );
			}
			if ( ! empty( $pills ) ) {
				echo '<div class="wsp-loop-pills">';
				foreach ( $pills as $p ) {
					echo '<span class="wsp-loop-pill">' . esc_html( (string) ( $p['label'] ?? '' ) ) . '</span>';
				}
				echo '</div>';
				return;
			}
			// Graceful fallback to primary category when no vertical attributes exist on sample product.
			$src = 'category';
		}

		if ( 'category' === $src ) {
			$cats = get_the_terms( $product->get_id(), 'product_cat' );
			if ( is_array( $cats ) && ! empty( $cats ) ) {
				$first = reset( $cats );
				echo '<div class="wsp-loop-pills"><span class="wsp-loop-pill">' . esc_html( $first->name ) . '</span></div>';
			}
			return;
		}

		if ( 'rating' === $src ) {
			$avg = (float) $product->get_average_rating();
			$cnt = (int) $product->get_rating_count();
			if ( $avg > 0 ) {
				echo '<div class="wsp-loop-meta-txt wsp-loop-rating"><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-1px;margin-inline-end:4px;"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>' . esc_html( number_format( $avg, 1 ) ) . ' <span>(' . esc_html( (string) $cnt ) . ')</span></div>';
			}
			return;
		}

		if ( 'stock' === $src ) {
			$label = $product->is_in_stock() ? __( 'In Stock', 'wsp-elementor-product' ) : __( 'Out of Stock', 'wsp-elementor-product' );
			$cls   = $product->is_in_stock() ? 'is-instock' : 'is-outstock';
			echo '<div class="wsp-loop-pills"><span class="wsp-loop-pill ' . esc_attr( $cls ) . '">' . esc_html( $label ) . '</span></div>';
			return;
		}

		if ( 'excerpt' === $src ) {
			$txt = wp_strip_all_tags( (string) $product->get_short_description() );
			if ( '' !== $txt ) {
				echo '<p class="wsp-loop-meta-txt wsp-loop-excerpt">' . esc_html( wp_trim_words( $txt, 14 ) ) . '</p>';
			}
			return;
		}

		if ( 'sku' === $src && '' !== (string) $product->get_sku() ) {
			echo '<div class="wsp-loop-meta-txt wsp-loop-sku">SKU: ' . esc_html( $product->get_sku() ) . '</div>';
			return;
		}

		if ( 'custom_meta' === $src && ! empty( $s['custom_meta_key'] ) ) {
			$val = get_post_meta( $product->get_id(), sanitize_text_field( (string) $s['custom_meta_key'] ), true );
			if ( is_scalar( $val ) && '' !== (string) $val ) {
				echo '<div class="wsp-loop-pills"><span class="wsp-loop-pill">' . esc_html( (string) $val ) . '</span></div>';
			}
		}
	}
}
