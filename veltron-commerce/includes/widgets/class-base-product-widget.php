<?php
/**
 * Shared Base Class for Modular Veltron Commerce Elementor Widgets.
 *
 * Provides synchronized product scope resolution, responsive preset/surface
 * styling, and safe WooCommerce global post/product context binding so
 * independent modular widgets placed across an Elementor template work
 * together seamlessly (gallery, swatches, price, meta, shipping bar, sticky bar).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;

defined( 'ABSPATH' ) || exit;

/**
 * Abstract base widget for modular single-product blocks.
 */
abstract class Base_Product_Widget extends Widget_Base {

	/**
	 * Widget category: Veltron Commerce — Modular Blocks.
	 *
	 * @return array<int, string>
	 */
	public function get_categories(): array {
		return array( 'wsp-product-modular' );
	}

	/**
	 * Style dependencies.
	 *
	 * @return array<int, string>
	 */
	public function get_style_depends(): array {
		$deps = array();
		if ( Woodmart_Compat::is_wcboost_active() && wp_style_is( 'wcboost-variation-swatches', 'registered' ) ) {
			$deps[] = 'wcboost-variation-swatches';
		}
		return $deps;
	}

	/**
	 * Script dependencies.
	 *
	 * @return array<int, string>
	 */
	public function get_script_depends(): array {
		$deps = array( 'wsp-frontend' );
		if ( wp_script_is( 'wc-add-to-cart-variation', 'registered' ) ) {
			$deps[] = 'wc-add-to-cart-variation';
		}
		if ( Woodmart_Compat::is_wcboost_active() && wp_script_is( 'wcboost-variation-swatches', 'registered' ) ) {
			$deps[] = 'wcboost-variation-swatches';
		}
		return $deps;
	}

	/**
	 * Keep output dynamic per product, cart state, stock, and language.
	 */
	protected function is_dynamic_content(): bool {
		return true;
	}

	/**
	 * Shared product options for editor dropdowns.
	 *
	 * @return array<string, string>
	 */
	protected function get_products_select_options(): array {
		$options = array( '' => __( '— Auto (Latest Variable Product) —', 'wsp-elementor-product' ) );

		if ( ! is_admin() && ! Plugin::is_elementor_editor() ) {
			return $options;
		}

		$products = wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => 60,
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		foreach ( $products as $prod ) {
			if ( ! $prod instanceof \WC_Product ) {
				continue;
			}
			$options[ (string) $prod->get_id() ] = sprintf(
				'#%d — %s (%s)',
				$prod->get_id(),
				$prod->get_name(),
				ucfirst( $prod->get_type() )
			);
		}

		return $options;
	}

	/**
	 * Register shared Product Source & Cross-Widget Sync controls.
	 */
	protected function register_product_source_section(): void {
		$this->start_controls_section(
			'section_modular_source',
			array(
				'label' => __( 'Product Source & Sync', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'product_source',
			array(
				'label'   => __( 'Product Source', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'current',
				'options' => array(
					'current'  => __( 'Current Product (Single Product Template)', 'wsp-elementor-product' ),
					'specific' => __( 'Specific Product (Custom ID / Selector)', 'wsp-elementor-product' ),
					'latest'   => __( 'Latest Published Product', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'preview_product_id',
			array(
				'label'       => __( 'Preview / Specific Product', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::SELECT2,
				'options'     => $this->get_products_select_options(),
				'default'     => '',
				'label_block' => true,
				'description' => __( 'In Elementor editor on a Theme Builder template, automatically previews your selected or latest product.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'sync_scope',
			array(
				'label'       => __( 'Cross-Widget Sync Group', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'default (auto-syncs all blocks for this product)', 'wsp-elementor-product' ),
				'description' => __( 'Leave blank to automatically sync variation selection, gallery, price, stock, SKU, shipping bar, and sticky bar across all modular blocks of the same product.', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'hide_geolocation_notices',
			array(
				'label'        => __( 'Hide Geolocation Banner', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Register shared Style Preset & Surface Customization controls.
	 *
	 * @param array<string, string> $preset_options Style presets for this widget.
	 * @param string                $default_preset Default preset slug.
	 */
	protected function register_design_preset_section( array $preset_options, string $default_preset ): void {
		$this->start_controls_section(
			'section_modular_style_preset',
			array(
				'label' => __( 'Design Preset & Surface', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'visual_preset',
			array(
				'label'   => __( 'Style Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => $default_preset,
				'options' => $preset_options,
			)
		);

		$this->add_control(
			'accent_color_override',
			array(
				'label'     => __( 'Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-accent: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'card_bg_override',
			array(
				'label'     => __( 'Surface Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-surface: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'text_color_override',
			array(
				'label'     => __( 'Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-text: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'muted_color_override',
			array(
				'label'     => __( 'Muted Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-muted: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'border_color_override',
			array(
				'label'     => __( 'Border Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-border: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'modular_padding',
			array(
				'label'      => __( 'Container Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px', 'em' ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-modular-widget' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'modular_radius',
			array(
				'label'      => __( 'Container Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array(
						'min' => 0,
						'max' => 40,
					),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-modular-widget' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Execute modular widget rendering inside a safe synchronized wrapper and WC product context.
	 *
	 * @param callable(array<string, mixed>, \WC_Product, bool, string): void $callback Render callback.
	 * @param array<int, string>                                            $extra_classes Extra classes on `.wsp-modular-widget`.
	 * @param array<string, string>                                         $extra_attrs   Extra data-* attributes on `.wsp-modular-widget`.
	 */
	protected function render_modular_widget( callable $callback, array $extra_classes = array(), array $extra_attrs = array() ): void {
		$settings = $this->get_settings_for_display();
		$settings = is_array( $settings ) ? $settings : array();

		// Dashboard Widget Toggle + Global Override Sync.
		$global_inline_style = '';
		if ( class_exists( \WSP_Elementor_Product\Admin_Hub::class ) ) {
			if ( ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( $this->get_name() ) ) {
				if ( Plugin::is_elementor_editor() ) {
					echo '<div class="wsp-editor-notice">' . esc_html__( 'This widget is disabled in Veltron Commerce -> Dashboard & Widgets.', 'wsp-elementor-product' ) . '</div>';
				}
				return;
			}
			$settings            = \WSP_Elementor_Product\Admin_Hub::apply_global_product_settings( $settings );
			$global_inline_style = \WSP_Elementor_Product\Admin_Hub::get_global_inline_style_attr();
		}

		if ( 'yes' === ( $settings['hide_geolocation_notices'] ?? 'yes' ) ) {
			Woodmart_Compat::suppress_single_product_geo_notices();
		}

		Plugin::print_inline_css_once();
		Plugin::enqueue_widget_assets();

		$target_product = Plugin::resolve_product( $settings );

		if ( ! $target_product instanceof \WC_Product ) {
			if ( Plugin::is_elementor_editor() ) {
				echo '<div class="wsp-editor-notice">' . esc_html__( 'No WooCommerce product found. Please create a published product or select one in Product Source & Sync settings.', 'wsp-elementor-product' ) . '</div>';
			}
			return;
		}

		$is_editor  = Plugin::is_elementor_editor();
		$product_id = $target_product->get_id();
		$sync_raw   = trim( (string) ( $settings['sync_scope'] ?? '' ) );
		$scope_id   = 'wsp-scope-' . $product_id . ( '' !== $sync_raw ? '-' . sanitize_html_class( $sync_raw ) : '' );
		$preset     = sanitize_html_class( (string) ( $settings['visual_preset'] ?? 'default' ) );
		$instance_id = 'wsp-mod-' . sanitize_html_class( (string) $this->get_id() );

		$global_preset = sanitize_html_class( (string) ( $settings['design_preset'] ?? 'classic' ) );
		$classes       = array_merge(
			array(
				'wsp-modular-widget',
				'wsp-mod-' . sanitize_html_class( str_replace( 'wsp_', '', $this->get_name() ) ),
				'wsp-mod-preset-' . $preset,
				'wsp-preset-' . $global_preset,
				'wsp-dir-' . ( is_rtl() ? 'rtl' : 'ltr' ),
				is_rtl() ? 'rtl' : 'ltr',
			),
			$extra_classes
		);

		global $product, $post;
		$prev_product = $product;
		$prev_post    = $post;

		$product     = $target_product;
		$target_post = get_post( $product_id );
		if ( $target_post instanceof \WP_Post ) {
			$post = $target_post;
			setup_postdata( $post );
		}

		$global_style_tag = '';
		if ( '' !== $global_inline_style ) {
			$safe_vars        = str_replace( array( '<', '>' ), '', wp_strip_all_tags( $global_inline_style ) );
			$global_style_tag = '<style>:where(#' . esc_attr( $instance_id ) . '){' . $safe_vars . '}</style>';
		}
		$attrs_str = '';
		foreach ( $extra_attrs as $attr_name => $attr_val ) {
			$attrs_str .= sprintf( ' %s="%s"', esc_attr( $attr_name ), esc_attr( $attr_val ) );
		}

		$ob_level = ob_get_level();
		try {
			if ( '' !== $global_style_tag ) {
				echo $global_style_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			printf(
				'<div id="%s" class="%s" data-product-id="%s" data-product-type="%s" data-wsp-product-scope="%s"%s>',
				esc_attr( $instance_id ),
				esc_attr( implode( ' ', array_unique( array_filter( $classes ) ) ) ),
				esc_attr( (string) $product_id ),
				esc_attr( $target_product->get_type() ),
				esc_attr( $scope_id ),
				$attrs_str // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			);

			call_user_func( $callback, $settings, $target_product, $is_editor, $instance_id );

			echo '</div>';
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			Plugin::record_diagnostic_error( $e, 'modular_widget:' . $this->get_name() );
			if ( Plugin::can_show_admin_diagnostic() ) {
				echo Plugin::render_admin_diagnostic_box( $e, 'Widget: ' . $this->get_name() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		} finally {
			$product = $prev_product;
			$post    = $prev_post;
			if ( $prev_post instanceof \WP_Post ) {
				setup_postdata( $prev_post );
			} else {
				wp_reset_postdata();
			}
		}
	}
}
