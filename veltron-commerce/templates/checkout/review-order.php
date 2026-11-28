<?php
/**
 * Veltron Commerce — Clean CheckoutWC Order Summary Table Template.
 *
 * Eliminates theme clutter (duplicate images, remove `×` buttons, noisy SKU rows, and ALL-CAPS headings)
 * while maintaining standard `.woocommerce-checkout-review-order-table` AJAX fragment replacement & WC hooks.
 *
 * @package Veltron_Commerce
 */

defined( 'ABSPATH' ) || exit;

$wsp_has_cart = function_exists( 'WC' ) && WC()->cart instanceof \WC_Cart;
if ( ! $wsp_has_cart ) {
	return;
}

$co_cls      = '\\WSP_Elementor_Product\\Checkout_Conversion';
$has_co      = class_exists( $co_cls );
$cfg         = $has_co ? $co_cls::get_config() : array();
$lang        = $has_co ? $co_cls::current_lang() : 'en';
$dict        = $has_co ? $co_cls::get_localized_ui_defaults( $lang ) : array();
$show_items  = 'yes' === ( $cfg['show_summary_items'] ?? 'yes' );
$show_thumbs = $show_items && ( 'yes' === ( $cfg['compact_summary'] ?? 'yes' ) );
$show_qty    = $show_items && ( 'yes' === ( $cfg['show_qty_in_checkout'] ?? 'yes' ) );
$pui         = $has_co ? $co_cls::get_pay_ui_strings( $lang ) : array();
$has_lp      = class_exists( '\\WSP_Elementor_Product\\Loyalty_Points' );
if ( $has_lp && method_exists( '\\WSP_Elementor_Product\\Loyalty_Points', 'set_checkout_row_suppressed' ) ) {
	\WSP_Elementor_Product\Loyalty_Points::set_checkout_row_suppressed( true );
}
?>
<table class="shop_table woocommerce-checkout-review-order-table wsp-cwc-ro-table<?php echo $show_items ? '' : ' is-totals-only'; ?>">
	<?php if ( $show_items ) : ?>
		<thead>
			<tr>
				<th class="product-name"><?php esc_html_e( 'Product', 'woocommerce' ); ?></th>
				<th class="product-total"><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
			</tr>
		</thead>
	<?php endif; ?>
	<tbody<?php echo $show_items ? '' : ' style="display:none" aria-hidden="true"'; ?>>
		<?php
		do_action( 'woocommerce_review_order_before_cart_contents' );

		if ( $show_items ) {
			foreach ( WC()->cart->get_cart() as $cart_item_key => $cart_item ) {
				$_product = apply_filters( 'woocommerce_cart_item_product', $cart_item['data'], $cart_item, $cart_item_key );

				if ( $_product && $_product->exists() && $cart_item['quantity'] > 0 && apply_filters( 'woocommerce_checkout_cart_item_visible', true, $cart_item, $cart_item_key ) ) {
					$qty       = max( 1, (int) $cart_item['quantity'] );
					$is_gift   = ! empty( $cart_item['_wsp_auto_free_gift'] );
					$img_id    = $show_thumbs ? $_product->get_image_id() : 0;
					$img_url   = $show_thumbs ? ( $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' ) ) : '';
					$raw_title  = wp_strip_all_tags( html_entity_decode( (string) $_product->get_name(), ENT_QUOTES, 'UTF-8' ) );
					$raw_title  = preg_replace( '#^\s*(?:&times;|×)\s*#u', '', $raw_title );
					$attrs      = wc_get_formatted_cart_item_data( $cart_item );
					$line_sub   = apply_filters( 'woocommerce_cart_item_subtotal', WC()->cart->get_product_subtotal( $_product, $cart_item['quantity'] ), $cart_item, $cart_item_key );
					$remove_lbl = $dict['remove_item'] ?? __( 'Remove', 'woocommerce' );
					$has_qty    = $show_qty && ! $is_gift && ! $_product->is_sold_individually();
					?>
					<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_cart_item_class', 'cart_item', $cart_item, $cart_item_key ) ); ?>">
						<td class="product-name">
							<div class="wsp-co-sum-row">
								<?php if ( $show_thumbs ) : ?>
									<span class="wsp-co-sum-thumb">
										<img class="wsp-co-primary-thumb" src="<?php echo esc_url( (string) $img_url ); ?>" alt="<?php echo esc_attr( $raw_title ); ?>" loading="lazy" />
										<span class="wsp-co-thumb-qty"><?php echo esc_html( (string) $qty ); ?></span>
									</span>
								<?php endif; ?>
								<div class="wsp-co-sum-meta">
									<span class="wsp-co-sum-title"><?php echo esc_html( (string) $raw_title ); ?><?php if ( ! $show_thumbs && ! $show_qty ) : ?> <span class="wsp-co-inline-qty">&times;&nbsp;<?php echo esc_html( (string) $qty ); ?></span><?php endif; ?></span>
									<?php if ( '' !== trim( wp_strip_all_tags( (string) $attrs ) ) ) : ?>
										<div class="wsp-co-sum-attrs"><?php echo wp_kses_post( $attrs ); ?></div>
									<?php endif; ?>
									<?php if ( ! $is_gift ) : ?>
										<div class="wsp-co-sum-actions">
											<?php if ( $has_qty ) : ?>
												<span class="wsp-co-qty-stepper" data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>">
													<button type="button" class="wsp-co-qty-btn" data-delta="-1" aria-label="<?php echo esc_attr( $dict['qty_dec'] ?? __( 'Decrease quantity', 'wsp-elementor-product' ) ); ?>">−</button>
													<span class="wsp-co-qty-val"><?php echo esc_html( (string) $qty ); ?></span>
													<button type="button" class="wsp-co-qty-btn" data-delta="1" aria-label="<?php echo esc_attr( $dict['qty_inc'] ?? __( 'Increase quantity', 'wsp-elementor-product' ) ); ?>">+</button>
												</span>
											<?php endif; ?>
											<button type="button" class="wsp-co-remove-btn" data-cart-key="<?php echo esc_attr( $cart_item_key ); ?>" aria-label="<?php echo esc_attr( $remove_lbl ); ?>" title="<?php echo esc_attr( $remove_lbl ); ?>">
												<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="3 6 5 6 21 6"/><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"/><line x1="10" y1="11" x2="10" y2="17"/><line x1="14" y1="11" x2="14" y2="17"/></svg>
												<span><?php echo esc_html( $remove_lbl ); ?></span>
											</button>
										</div>
									<?php endif; ?>
								</div>
							</div>
						</td>
						<td class="product-total">
							<?php echo wp_kses_post( $line_sub ); ?>
						</td>
					</tr>
					<?php
				}
			}
		}

		do_action( 'woocommerce_review_order_after_cart_contents' );
		?>
	</tbody>
	<tfoot>

		<tr class="cart-subtotal">
			<th><?php esc_html_e( 'Subtotal', 'woocommerce' ); ?></th>
			<td><?php wc_cart_totals_subtotal_html(); ?></td>
		</tr>

		<?php foreach ( WC()->cart->get_coupons() as $code => $coupon ) : ?>
			<tr class="cart-discount coupon-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
				<th><?php wc_cart_totals_coupon_label( $coupon ); ?></th>
				<td><?php wc_cart_totals_coupon_html( $coupon ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( WC()->cart->needs_shipping() && WC()->cart->show_shipping() ) : ?>
			<?php do_action( 'woocommerce_review_order_before_shipping' ); ?>
			<?php wc_cart_totals_shipping_html(); ?>
			<?php do_action( 'woocommerce_review_order_after_shipping' ); ?>
		<?php endif; ?>

		<?php foreach ( WC()->cart->get_fees() as $fee ) : ?>
			<tr class="fee">
				<th><?php echo esc_html( $fee->name ); ?></th>
				<td><?php wc_cart_totals_fee_html( $fee ); ?></td>
			</tr>
		<?php endforeach; ?>

		<?php if ( wc_tax_enabled() ) : ?>
			<?php if ( ! WC()->cart->display_prices_including_tax() ) : ?>
				<?php if ( 'itemized' === get_option( 'woocommerce_tax_total_display' ) ) : ?>
					<?php foreach ( WC()->cart->get_tax_totals() as $code => $tax ) : ?>
						<tr class="tax-rate tax-rate-<?php echo esc_attr( sanitize_title( $code ) ); ?>">
							<th><?php echo esc_html( $tax->label ); ?></th>
							<td><?php echo wp_kses_post( $tax->formatted_amount ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr class="tax-total">
						<th><?php echo esc_html( WC()->countries->tax_or_vat() ); ?></th>
						<td><?php wc_cart_totals_taxes_total_html(); ?></td>
					</tr>
				<?php endif; ?>
			<?php else : ?>
				<?php
				$total_tax = (float) WC()->cart->get_total_tax();
				if ( $total_tax > 0 ) :
					?>
					<tr class="tax-total wsp-vat-included-row">
						<th><?php echo esc_html( $pui['pay_vat_included'] ?? __( 'Includes VAT / Tax', 'wsp-elementor-product' ) ); ?></th>
						<td><?php echo wp_kses_post( wc_price( $total_tax ) ); ?></td>
					</tr>
				<?php endif; ?>
			<?php endif; ?>
		<?php endif; ?>

		<?php do_action( 'woocommerce_review_order_before_order_total' ); ?>

		<tr class="order-total">
			<th><?php esc_html_e( 'Total', 'woocommerce' ); ?></th>
			<td><?php wc_cart_totals_order_total_html(); ?></td>
		</tr>

		<?php do_action( 'woocommerce_review_order_after_order_total' ); ?>

		<?php
		if ( $has_lp && method_exists( '\\WSP_Elementor_Product\\Loyalty_Points', 'get_checkout_points_callout_html' ) ) :
			$lp_callout = \WSP_Elementor_Product\Loyalty_Points::get_checkout_points_callout_html( -1, $lang );
			if ( '' !== $lp_callout ) :
				?>
				<tr class="wsp-co-loyalty-callout-row">
					<td colspan="2"><?php echo $lp_callout; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
				</tr>
				<?php
			endif;
		endif;
		?>

	</tfoot>
</table>
