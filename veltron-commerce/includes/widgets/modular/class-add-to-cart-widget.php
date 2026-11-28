<?php
/**
 * Modular Elementor Widget: Variable Swatches, Quantity Stepper & Add-to-Cart / Buy Now.
 *
 * Syncs live variation selection (images, price, SKU, stock, shipping preview,
 * sticky bar) across all modular blocks sharing the same product scope.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Modular Swatches & Add to Cart Widget.
 */
class Add_To_Cart_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_add_to_cart';
	}

	public function get_title(): string {
		return __( 'Product Swatches & Add to Cart', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-add-to-cart wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'add to cart', 'buy now', 'swatches', 'variations', 'quantity', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_atc_content',
			array(
				'label' => __( 'Swatches, Quantity & Buttons', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'auto_select_first_variation',
			array(
				'label'        => __( 'Auto-Select First In-Stock Variation', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'swatch_layout',
			array(
				'label'   => __( 'Swatch Label Layout', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'stacked',
				'options' => array(
					'stacked' => __( 'Label Above Swatches', 'wsp-elementor-product' ),
					'inline'  => __( 'Inline Side-by-Side', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'swatch_active_checkmark',
			array(
				'label'        => __( 'Show Checkmark on Active Swatch', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'mark_out_of_stock_swatches',
			array(
				'label'        => __( 'Cross Out Unavailable Swatches', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_qty_stepper',
			array(
				'label'        => __( 'Show Quantity Stepper', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_buy_now',
			array(
				'label'        => __( 'Show "Buy Now" Express Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enable_ajax_atc',
			array(
				'label'        => __( 'AJAX Add to Cart (No Page Reload)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'open_side_cart_on_atc',
			array(
				'label'        => __( 'Open Theme Side Cart After Add (when supported)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'enable_ajax_atc' => 'yes' ),
			)
		);

		$this->add_control(
			'label_add_to_cart',
			array(
				'label'       => __( 'Add to Cart Label Override', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Add to Cart', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'label_buy_now',
			array(
				'label'       => __( 'Buy Now Label Override', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Buy Now', 'wsp-elementor-product' ),
				'condition'   => array( 'show_buy_now' => 'yes' ),
			)
		);

		$this->add_control(
			'show_size_guide',
			array(
				'label'        => __( 'Show Size Guide Trigger', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_gift_wrap',
			array(
				'label'        => __( 'Show Category-Aware Gift Wrapping & Cards', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'gift_wrap_position',
			array(
				'label'     => __( 'Gift Wrapping Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'global',
				'options'   => array(
					'global'    => __( 'Follow Veltron Commerce Global Setting', 'wsp-elementor-product' ),
					'above_atc' => __( 'Above Add to Cart Button', 'wsp-elementor-product' ),
					'below_atc' => __( 'Below Add to Cart Button', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_gift_wrap' => 'yes' ),
			)
		);

		$this->add_control(
			'notice_above_atc',
			array(
				'label'       => __( 'Custom Notice Above Add to Cart', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Same-day dispatch before 4 PM', 'wsp-elementor-product' ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'notice_below_atc',
			array(
				'label'       => __( 'Custom Notice Below Add to Cart', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. 30-day complimentary returns', 'wsp-elementor-product' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'bento_card'      => __( 'Bento Purchase Card', 'wsp-elementor-product' ),
				'clean_minimal'   => __( 'Frameless Clean Stack', 'wsp-elementor-product' ),
				'elevated_studio' => __( 'Elevated Studio Panel', 'wsp-elementor-product' ),
				'compact_inline'  => __( 'Compact Action Row', 'wsp-elementor-product' ),
			),
			'bento_card'
		);

		$this->start_controls_section(
			'section_atc_style',
			array(
				'label' => __( 'Swatches & CTA Button Styling', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_responsive_control(
			'color_swatch_size',
			array(
				'label'      => __( 'Color Swatch Size', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 24, 'max' => 60 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-swatch--color' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'atc_btn_typography',
				'label'    => __( 'Button Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-atc-btn, {{WRAPPER}} .wsp-buy-now-btn',
			)
		);

		$this->add_control(
			'atc_bg_color',
			array(
				'label'     => __( 'Add to Cart Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-atc-btn' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'atc_text_color',
			array(
				'label'     => __( 'Add to Cart Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-atc-btn' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'buy_now_bg_color',
			array(
				'label'     => __( 'Buy Now Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-buy-now-btn' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'btn_border_radius',
			array(
				'label'      => __( 'Button Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 40 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-atc-btn, {{WRAPPER}} .wsp-buy-now-btn, {{WRAPPER}} .wsp-qty-box' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings       = $this->get_settings_for_display();
		$target_product = Plugin::resolve_product( $settings );

		$extra_classes = array(
			'wsp-swatch-layout-' . sanitize_html_class( (string) ( $settings['swatch_layout'] ?? 'stacked' ) ),
			'wsp-variation-swap',
			'wsp-instant-preview',
			'wsp-fallback-swatches',
		);
		if ( 'yes' === ( $settings['swatch_active_checkmark'] ?? 'yes' ) ) {
			$extra_classes[] = 'wsp-swatch-checkmark';
		}
		if ( 'yes' === ( $settings['mark_out_of_stock_swatches'] ?? 'yes' ) ) {
			$extra_classes[] = 'wsp-swatch-mark-oos';
		}
		if ( 'yes' === ( $settings['enable_ajax_atc'] ?? 'yes' ) ) {
			$extra_classes[] = 'wsp-ajax-atc-enabled';
		}
		if ( 'yes' === ( $settings['open_side_cart_on_atc'] ?? 'yes' ) ) {
			$extra_classes[] = 'wsp-open-side-cart';
		}

		$extra_attrs = array();
		if ( $target_product instanceof \WC_Product && $target_product->is_type( 'variable' ) ) {
			/** @var \WC_Product_Variable $target_product */
			$var_payload = Woodmart_Compat::get_variations_gallery_payload( $target_product );
			$extra_attrs['data-wsp-variations'] = (string) wp_json_encode(
				array(
					'variationsMap'      => $var_payload['variationsMap'],
					'variationGalleries' => $var_payload['variationGalleries'],
				)
			);
		}

		$this->render_modular_widget(
			static function ( array $s, \WC_Product $product ): void {
				$auto_select_var   = 'yes' === ( $s['auto_select_first_variation'] ?? 'yes' );
				$initial_variation = null;
				$preselected_attrs = array();
				if ( $product->is_type( 'variable' ) ) {
					$init              = Woodmart_Compat::get_initial_variation_selection( $product, $auto_select_var );
					$initial_variation = $init['variation'];
					$preselected_attrs = $init['attributes'];
				}

				$size_guide_data = null;
				if ( 'yes' === ( $s['show_size_guide'] ?? 'yes' ) ) {
					$size_guide_data = Woodmart_Compat::get_woodmart_size_guide( $product );
				}

				$show_qty_stepper = 'yes' === ( $s['show_qty_stepper'] ?? 'yes' );
				$show_buy_now     = 'yes' === ( $s['show_buy_now'] ?? 'yes' );
				$atc_label        = Plugin::get_label( $s, 'label_add_to_cart', $product->single_add_to_cart_text() );
				$buy_now_label    = Plugin::get_label( $s, 'label_buy_now', __( 'Buy Now', 'wsp-elementor-product' ) );
				$notice_above     = Plugin::render_info_notice( (string) ( $s['notice_above_atc'] ?? '' ), array( 'style' => 'pill', 'icon' => 'truck', 'class' => 'wsp-notice-slot wsp-notice-above-atc' ) );
				$notice_below     = Plugin::render_info_notice( (string) ( $s['notice_below_atc'] ?? '' ), array( 'style' => 'pill', 'icon' => 'shield', 'class' => 'wsp-notice-slot wsp-notice-below-atc' ) );
				?>
				<div class="wsp-ajax-notice" role="status" aria-live="polite" hidden></div>

				<div class="wsp-purchase-box wsp-bento-purchase-card">
					<?php
					if ( '' !== $notice_above ) {
						echo $notice_above; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}

					if ( $product->is_type( 'variable' ) ) {
						Plugin::load_template(
							'single-product/add-to-cart-variable.php',
							array(
								'settings'          => $s,
								'product'           => $product,
								'size_guide_data'   => $size_guide_data,
								'initial_variation' => $initial_variation,
								'preselected_attrs' => $preselected_attrs,
							)
						);
					} elseif ( $product->is_type( 'simple' ) ) {
						if ( $product->is_purchasable() ) :
							if ( ! $product->is_in_stock() ) :
								?>
								<p class="wsp-oos-notice"><?php esc_html_e( 'This product is currently out of stock and unavailable.', 'wsp-elementor-product' ); ?></p>
								<?php
							else :
								$product_id = $product->get_id();
								$min_qty    = max( 1, (int) apply_filters( 'woocommerce_quantity_input_min', $product->get_min_purchase_quantity(), $product ) );
								$max_qty    = (int) apply_filters( 'woocommerce_quantity_input_max', $product->get_max_purchase_quantity(), $product );
								$at_min     = true;
								$at_max     = $max_qty > 0 && $min_qty >= $max_qty;
								?>
								<form class="cart wsp-simple-form" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype="multipart/form-data">
									<?php
									$gw_avail  = class_exists( '\WSP_Elementor_Product\Gift_Wrapping' );
									$gw_cfg    = $gw_avail ? \WSP_Elementor_Product\Gift_Wrapping::get_config() : array();
									$gw_pos    = (string) ( $s['gift_wrap_position'] ?? 'global' );
									$gw_eff    = 'global' === $gw_pos ? (string) ( $gw_cfg['position'] ?? 'above_atc' ) : $gw_pos;
									$show_gw   = $gw_avail && 'yes' === ( $s['show_gift_wrap'] ?? 'yes' ) && 'manual' !== $gw_eff;
									if ( $show_gw && 'above_atc' === $gw_eff ) {
										\WSP_Elementor_Product\Gift_Wrapping::render_product_selector( $product );
									}
									?>
									<div class="wsp-atc-row">
										<?php if ( ! $product->is_sold_individually() ) : ?>
											<div class="wsp-qty-wrap <?php echo $show_qty_stepper ? 'has-stepper' : ''; ?>">
												<?php if ( $show_qty_stepper ) : ?>
													<button type="button" class="wsp-qty-btn wsp-qty-minus<?php echo $at_min ? ' is-limit' : ''; ?>" aria-label="<?php esc_attr_e( 'Decrease quantity', 'wsp-elementor-product' ); ?>">−</button>
												<?php endif; ?>
												<div class="wsp-qty-input-box">
													<input
														type="number"
														class="input-text qty text wsp-qty-input"
														step="1"
														min="<?php echo esc_attr( (string) $min_qty ); ?>"
														<?php if ( $max_qty > 0 ) : ?>
															max="<?php echo esc_attr( (string) $max_qty ); ?>"
														<?php endif; ?>
														name="quantity"
														value="<?php echo esc_attr( (string) $min_qty ); ?>"
														aria-label="<?php esc_attr_e( 'Product quantity', 'wsp-elementor-product' ); ?>"
														inputmode="numeric"
													/>
												</div>
												<?php if ( $show_qty_stepper ) : ?>
													<button type="button" class="wsp-qty-btn wsp-qty-plus<?php echo $at_max ? ' is-limit' : ''; ?>" aria-label="<?php esc_attr_e( 'Increase quantity', 'wsp-elementor-product' ); ?>">+</button>
												<?php endif; ?>
											</div>
										<?php endif; ?>

										<button type="submit" name="add-to-cart" value="<?php echo esc_attr( (string) $product_id ); ?>" class="single_add_to_cart_button wsp-atc-btn">
											<span class="wsp-btn-spinner" aria-hidden="true"></span>
											<svg class="wsp-btn-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
											<span class="wsp-btn-text"><?php echo esc_html( $atc_label ); ?></span>
										</button>

										<?php if ( $show_buy_now ) : ?>
											<button type="button" class="wsp-buy-now-btn" data-buy-now="1">
												<span class="wsp-btn-spinner" aria-hidden="true"></span>
												<svg class="wsp-btn-icon" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
												<span class="wsp-btn-text"><?php echo esc_html( $buy_now_label ); ?></span>
											</button>
										<?php endif; ?>
									</div>
									<?php
									if ( $show_gw && 'below_atc' === $gw_eff ) {
										\WSP_Elementor_Product\Gift_Wrapping::render_product_selector( $product );
									}
									?>
									<input type="hidden" name="product_id" value="<?php echo absint( $product_id ); ?>" />
								</form>
								<?php
							endif;
						endif;
					} elseif ( $product->is_type( 'grouped' ) && function_exists( 'woocommerce_grouped_add_to_cart' ) ) {
						woocommerce_grouped_add_to_cart();
					} elseif ( $product->is_type( 'external' ) && function_exists( 'woocommerce_external_add_to_cart' ) ) {
						woocommerce_external_add_to_cart();
					} else {
						woocommerce_template_single_add_to_cart();
					}

					if ( '' !== $notice_below ) {
						echo $notice_below; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>
				</div>

				<?php if ( $size_guide_data ) : ?>
					<div class="wsp-modal wsp-sguide-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $size_guide_data['title'] ); ?>" hidden>
						<div class="wsp-modal-backdrop" data-wsp-close></div>
						<div class="wsp-modal-card">
							<div class="wsp-modal-header">
								<h3 class="wsp-modal-title"><?php echo esc_html( $size_guide_data['title'] ); ?></h3>
								<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
								</button>
							</div>
							<div class="wsp-modal-body"><?php echo wp_kses_post( $size_guide_data['html'] ); ?></div>
						</div>
					</div>
				<?php endif;
			},
			$extra_classes,
			$extra_attrs
		);
	}
}
