<?php
/**
 * Variable Product Add to Cart & WCBoost Variation Swatches Template (100% Independent Markup).
 *
 * Keeps core WooCommerce & WCBoost Variation Swatches DOM structure intact
 * (.variations_form, table.variations, th.label > label, td.value > select)
 * while isolating from WoodMart theme hooks and button classes.
 *
 * @var array                 $settings
 * @var \WC_Product_Variable  $product
 * @var array|null            $size_guide_data
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;
use WSP_Elementor_Product\Gift_Wrapping;

defined( 'ABSPATH' ) || exit;

$get_variations       = count( $product->get_children() ) <= apply_filters( 'woocommerce_ajax_variation_threshold', 30, $product );
$available_variations = $get_variations ? $product->get_available_variations() : false;
$attributes           = $product->get_variation_attributes();

$attribute_keys  = array_keys( $attributes );
$variations_json = wp_json_encode( $available_variations );
$variations_attr = function_exists( 'wc_esc_json' ) ? wc_esc_json( $variations_json ) : _wp_specialchars( $variations_json, ENT_QUOTES, 'UTF-8', true );

$atc_label        = Plugin::get_label( $settings, 'label_add_to_cart', $product->single_add_to_cart_text() );
$buy_now_label    = Plugin::get_label( $settings, 'label_buy_now', __( 'Buy Now', 'wsp-elementor-product' ) );
$clear_label      = Plugin::get_label( $settings, 'label_clear_swatch', __( 'Clear selection', 'wsp-elementor-product' ) );
$size_guide_label = Plugin::get_label( $settings, 'label_size_guide', __( 'Size Guide', 'wsp-elementor-product' ) );
$show_qty_stepper = 'yes' === ( $settings['show_qty_stepper'] ?? 'yes' );
$show_buy_now     = 'yes' === ( $settings['show_buy_now'] ?? 'yes' );
$auto_select_var  = 'yes' === ( $settings['auto_select_first_variation'] ?? 'yes' );

if ( ! isset( $initial_variation ) || ! isset( $preselected_attrs ) ) {
	$init_sel          = Woodmart_Compat::get_initial_variation_selection( $product, $auto_select_var );
	$initial_variation = $init_sel['variation'];
	$preselected_attrs = $init_sel['attributes'];
}
$initial_variation = ( $initial_variation instanceof \WC_Product_Variation ) ? $initial_variation : null;
$preselected_attrs = is_array( $preselected_attrs ) ? $preselected_attrs : array();

// Determine which attribute should display the Size Guide trigger next to its label.
$size_guide_attr_key = '';
if ( $size_guide_data && ! empty( $attribute_keys ) ) {
	foreach ( $attribute_keys as $attr_key ) {
		$lower = strtolower( (string) $attr_key );
		if ( false !== strpos( $lower, 'size' ) || false !== strpos( $lower, 'سایز' ) || false !== strpos( $lower, 'اندازه' ) ) {
			$size_guide_attr_key = $attr_key;
			break;
		}
	}
	if ( '' === $size_guide_attr_key ) {
		$size_guide_attr_key = (string) end( $attribute_keys );
	}
}

do_action( 'wsp_before_add_to_cart_form', $product );
?>

<form class="variations_form cart wsp-variations-form"
	action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>"
	method="post"
	enctype="multipart/form-data"
	data-product_id="<?php echo absint( $product->get_id() ); ?>"
	data-product_variations="<?php echo $variations_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>">

	<?php if ( empty( $attributes ) && false !== $available_variations ) : ?>
		<p class="wsp-oos-notice">
			<?php echo esc_html( apply_filters( 'woocommerce_out_of_stock_message', __( 'This product is currently out of stock and unavailable.', 'wsp-elementor-product' ) ) ); ?>
		</p>
	<?php else : ?>
		<table class="variations wsp-variations-table" cellspacing="0" role="presentation">
			<tbody>
				<?php foreach ( $attributes as $attribute_name => $options ) : ?>
					<?php
					$sanitized_attr   = sanitize_title( $attribute_name );
					$attr_request_key = 'attribute_' . $sanitized_attr;
					if ( isset( $preselected_attrs[ $attribute_name ] ) && '' !== $preselected_attrs[ $attribute_name ] ) {
						$selected_val = (string) $preselected_attrs[ $attribute_name ];
					} else {
						// phpcs:ignore WordPress.Security.NonceVerification.Recommended
						$selected_val = isset( $_REQUEST[ $attr_request_key ] ) ? wc_clean( wp_unslash( $_REQUEST[ $attr_request_key ] ) ) : $product->get_variation_default_attribute( $attribute_name );
					}
					?>
					<tr class="wsp-variation-row" data-attribute="<?php echo esc_attr( wc_variation_attribute_name( $attribute_name ) ); ?>">
						<th class="label">
							<label for="<?php echo esc_attr( $sanitized_attr ); ?>">
								<?php echo wc_attribute_label( $attribute_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</label>
							<?php if ( $size_guide_data && $attribute_name === $size_guide_attr_key ) : ?>
								<button type="button" class="wsp-size-guide-trigger">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 6H3a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h18a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2z"></path><line x1="7" y1="6" x2="7" y2="11"></line><line x1="12" y1="6" x2="12" y2="10"></line><line x1="17" y1="6" x2="17" y2="11"></line></svg>
									<span><?php echo esc_html( $size_guide_label ); ?></span>
								</button>
							<?php endif; ?>
						</th>
						<td class="value">
							<?php
							ob_start();
							wc_dropdown_variation_attribute_options(
								array(
									'options'   => $options,
									'attribute' => $attribute_name,
									'product'   => $product,
									'selected'  => $selected_val,
								)
							);
							$dropdown_html = (string) ob_get_clean();

							if ( 'yes' === ( $settings['enhance_fallback_selects'] ?? 'yes' ) ) {
								$dropdown_html = Woodmart_Compat::enhance_dropdown_html(
									$dropdown_html,
									$product,
									(string) $attribute_name,
									is_array( $options ) ? $options : array(),
									(string) $selected_val
								);
							}

							echo $dropdown_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

							if ( end( $attribute_keys ) === $attribute_name ) {
								echo wp_kses_post(
									'<a class="reset_variations wsp-reset-variations" href="#" aria-label="' . esc_attr( $clear_label ) . '">' . esc_html( $clear_label ) . '</a>'
								);
							}
							?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<div class="single_variation_wrap wsp-single-variation-wrap">
			<div class="woocommerce-variation single_variation"></div>

			<div class="woocommerce-variation-add-to-cart variations_button wsp-atc-controls-wrap">
				<?php
				do_action( 'wsp_before_add_to_cart_button', $product );
				$gw_cfg  = class_exists( Gift_Wrapping::class ) ? Gift_Wrapping::get_config() : array();
				$gw_pos  = (string) ( $settings['gift_wrap_position'] ?? 'global' );
				$gw_eff  = 'global' === $gw_pos ? (string) ( $gw_cfg['position'] ?? 'above_atc' ) : $gw_pos;
				$show_gw = class_exists( Gift_Wrapping::class ) && 'yes' === ( $settings['show_gift_wrap'] ?? 'yes' ) && 'manual' !== $gw_eff;
				if ( $show_gw && 'above_atc' === $gw_eff ) {
					Gift_Wrapping::render_product_selector( $product );
				}
				?>

				<div class="wsp-atc-row">
					<?php if ( ! $product->is_sold_individually() ) : ?>
						<?php
						$default_pool_max = -1;
						if ( $product->managing_stock() ) {
							$parent_max = (int) $product->get_max_purchase_quantity();
							if ( $parent_max > 0 ) {
								$default_pool_max = $parent_max;
							}
						} elseif ( is_array( $available_variations ) && ! empty( $available_variations ) ) {
							$has_instock   = false;
							$all_finite    = true;
							$highest_stock = 0;
							foreach ( $available_variations as $av ) {
								if ( empty( $av['is_in_stock'] ) ) {
									continue;
								}
								$has_instock = true;
								$av_max      = ( isset( $av['max_qty'] ) && '' !== $av['max_qty'] ) ? (int) $av['max_qty'] : -1;
								if ( $av_max <= 0 ) {
									$all_finite = false;
									break;
								}
								if ( $av_max > $highest_stock ) {
									$highest_stock = $av_max;
								}
							}
							if ( $has_instock && $all_finite && $highest_stock > 0 ) {
								$default_pool_max = $highest_stock;
							}
						}

						$min_qty = $initial_variation
							? max( 1, (int) apply_filters( 'woocommerce_quantity_input_min', $initial_variation->get_min_purchase_quantity(), $initial_variation ) )
							: 1;
						$max_qty = $initial_variation
							? (int) apply_filters( 'woocommerce_quantity_input_max', $initial_variation->get_max_purchase_quantity(), $initial_variation )
							: $default_pool_max;
						// phpcs:ignore WordPress.Security.NonceVerification.Missing
						$cur_qty = max( $min_qty, isset( $_POST['quantity'] ) ? (int) wc_stock_amount( wp_unslash( $_POST['quantity'] ) ) : $min_qty );
						if ( $max_qty > 0 && $cur_qty > $max_qty ) {
							$cur_qty = $max_qty;
						}
						$at_min = $cur_qty <= $min_qty;
						$at_max = $max_qty > 0 && $cur_qty >= $max_qty;
						?>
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
									data-default-max="<?php echo $default_pool_max > 0 ? esc_attr( (string) $default_pool_max ) : ''; ?>"
									<?php if ( $max_qty > 0 ) : ?>
										max="<?php echo esc_attr( (string) $max_qty ); ?>"
									<?php endif; ?>
									name="quantity"
									value="<?php echo esc_attr( (string) $cur_qty ); ?>"
									aria-label="<?php esc_attr_e( 'Product quantity', 'wsp-elementor-product' ); ?>"
									inputmode="numeric"
								/>
							</div>
							<?php if ( $show_qty_stepper ) : ?>
								<button type="button" class="wsp-qty-btn wsp-qty-plus<?php echo $at_max ? ' is-limit' : ''; ?>" aria-label="<?php esc_attr_e( 'Increase quantity', 'wsp-elementor-product' ); ?>">+</button>
							<?php endif; ?>
						</div>
					<?php endif; ?>

					<button type="submit" class="single_add_to_cart_button wsp-atc-btn">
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
					Gift_Wrapping::render_product_selector( $product );
				}
				do_action( 'wsp_after_add_to_cart_button', $product );
				?>

				<input type="hidden" name="add-to-cart" value="<?php echo absint( $product->get_id() ); ?>" />
				<input type="hidden" name="product_id" value="<?php echo absint( $product->get_id() ); ?>" />
				<input type="hidden" name="variation_id" class="variation_id" value="<?php echo $initial_variation ? absint( $initial_variation->get_id() ) : 0; ?>" />
			</div>
		</div>
	<?php endif; ?>
</form>

<?php do_action( 'wsp_after_add_to_cart_form', $product ); ?>
