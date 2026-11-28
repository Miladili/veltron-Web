<?php
/**
 * Veltron Commerce — Redesigned Order-Pay Template (Smart Payment Return & Transparent Totals).
 *
 * Replaces cluttered theme/WoodMart `order-pay` wrappers with a clean 2-column checkout layout
 * while preserving WooCommerce core `#order_review` form structure, payment gateway fields/scripts,
 * terms checkbox, and `woocommerce-pay` nonce required by Stripe, Klarna, PayPal, Mollie, etc.
 *
 * @package Veltron_Commerce
 * @var \WC_Order $order
 * @var array     $available_gateways
 * @var string    $order_button_text
 */

defined( 'ABSPATH' ) || exit;

use WSP_Elementor_Product\Checkout_Conversion;
use WSP_Elementor_Product\Loyalty_Points;
use WSP_Elementor_Product\Plugin;

if ( class_exists( Plugin::class ) ) {
	Plugin::enqueue_widget_assets();
	if ( ! wp_style_is( 'wsp-frontend', 'enqueued' ) ) {
		wp_enqueue_style( 'wsp-frontend' );
	}
	if ( ! did_action( 'wp_head' ) ) {
		add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
	}
}

$has_co  = class_exists( Checkout_Conversion::class );
$cfg     = $has_co ? Checkout_Conversion::get_config() : array();
$preset  = sanitize_html_class( (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ) );
$vars    = $has_co ? Checkout_Conversion::get_css_vars_string( $cfg ) : '';
$lang    = $has_co ? Checkout_Conversion::current_lang() : 'en';
$dict    = $has_co ? Checkout_Conversion::get_localized_ui_defaults( $lang ) : array();
$pui     = $has_co ? Checkout_Conversion::get_pay_ui_strings( $lang ) : array();
$is_rtl  = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
$sep     = $is_rtl ? '‹' : '›';

if ( $has_co ) {
	Checkout_Conversion::print_dynamic_vars_once();
}

$cart_url = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
if ( class_exists( '\\WSP_Elementor_Product\\Abandoned_Cart' ) && method_exists( '\\WSP_Elementor_Product\\Abandoned_Cart', 'get_localized_cart_url' ) ) {
	$cart_url = \WSP_Elementor_Product\Abandoned_Cart::get_localized_cart_url( $lang );
}

$shell_classes = array(
	'wsp-pay-shell',
	'wsp-co-shell',
	'wsp-co-mode-step_2_express',
	'wsp-co-preset-' . $preset,
);
if ( $is_rtl ) {
	$shell_classes[] = 'is-rtl';
}

if ( ! isset( $order ) || ! $order instanceof \WC_Order ) :
	?>
	<div class="<?php echo esc_attr( implode( ' ', $shell_classes ) ); ?>" dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>" style="<?php echo esc_attr( $vars ); ?>">
		<?php wc_print_notices(); ?>
	</div>
	<?php
	return;
endif;

$order_id     = (int) $order->get_id();
$order_num    = (string) $order->get_order_number();
$order_key    = (string) $order->get_order_key();
$currency     = (string) $order->get_currency();
$incl_tax     = (bool) $order->get_prices_include_tax();
$co_url = ( class_exists( '\\WSP_Elementor_Product\\Abandoned_Cart' ) && method_exists( '\\WSP_Elementor_Product\\Abandoned_Cart', 'get_localized_checkout_url' ) )
	? \WSP_Elementor_Product\Abandoned_Cart::get_localized_checkout_url( $lang )
	: wc_get_checkout_url();
$resume_url   = add_query_arg(
	array(
		'wsp_resume_checkout' => $order_id,
		'key'                 => $order_key,
	),
	$co_url
);
$has_ret_flag = isset( $_GET['cancel_order'] ) || isset( $_GET['cancelled'] ) || isset( $_GET['canceled'] ) || isset( $_GET['payment_failed'] ) || ( isset( $_GET['redirect_status'] ) && 'failed' === sanitize_key( wp_unslash( (string) $_GET['redirect_status'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$is_retry     = $order->has_status( 'failed' ) || $has_ret_flag || ( function_exists( 'wc_notice_count' ) && wc_notice_count( 'error' ) > 0 );

$first_name   = trim( (string) $order->get_billing_first_name() );
$last_name    = trim( (string) $order->get_billing_last_name() );
$full_name    = trim( $first_name . ' ' . $last_name );
$addr_parts   = array_filter(
	array(
		$full_name,
		trim( (string) $order->get_billing_address_1() ),
		trim( (string) $order->get_billing_postcode() . ' ' . (string) $order->get_billing_city() ),
		(string) $order->get_billing_email(),
	)
);
$recap_line   = ! empty( $addr_parts ) ? implode( ' · ', $addr_parts ) : ( $dict['details_entered'] ?? '' );

// Transparent financial breakdown values from the WooCommerce order.
$sub_display  = $order->get_subtotal_to_display();
$disc_total   = (float) $order->get_discount_total() + ( $incl_tax ? (float) $order->get_discount_tax() : 0.0 );
$ship_total   = (float) $order->get_shipping_total() + ( $incl_tax ? (float) $order->get_shipping_tax() : 0.0 );
$tax_total    = (float) $order->get_total_tax();
$fees         = $order->get_fees();
$total_clean  = trim( wp_strip_all_tags( html_entity_decode( (string) wc_price( (float) $order->get_total(), array( 'currency' => $currency ) ), ENT_QUOTES, 'UTF-8' ) ) );
$item_count   = max( 0, (int) $order->get_item_count() );
$count_lbl    = ( 1 === $item_count )
	? ( $dict['items_singular'] ?? '1 item' )
	: sprintf( (string) ( $dict['items_plural'] ?? '%d items' ), $item_count );

$earn_pts = class_exists( Loyalty_Points::class ) ? Loyalty_Points::get_order_preview_earn_points( $order ) : 0;
$lp_html  = ( $earn_pts > 0 && class_exists( Loyalty_Points::class ) )
	? Loyalty_Points::get_checkout_points_callout_html( $earn_pts, $lang )
	: '';

$pay_btn_txt = ! empty( $order_button_text ) ? (string) $order_button_text : ( $pui['pay_now_btn'] ?? __( 'Pay for order', 'woocommerce' ) );
?>
<div class="<?php echo esc_attr( implode( ' ', $shell_classes ) ); ?>" dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>" style="<?php echo esc_attr( $vars ); ?>" data-co-mode="step_2_express" data-active-step="2">

	<nav class="wsp-co-steps-bar" aria-label="<?php esc_attr_e( 'Checkout steps', 'wsp-elementor-product' ); ?>">
		<a class="wsp-co-step-crumb wsp-co-crumb-link" href="<?php echo esc_url( $cart_url ); ?>"><?php echo esc_html( $dict['cart_crumb'] ?? __( 'Cart', 'wsp-elementor-product' ) ); ?></a>
		<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
		<a class="wsp-co-step-pill is-done" href="<?php echo esc_url( $resume_url ); ?>">
			<span class="wsp-co-step-num"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg></span>
			<span><?php echo esc_html( $dict['step_1_title'] ?? __( 'Customer & Shipping', 'wsp-elementor-product' ) ); ?></span>
		</a>
		<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
		<span class="wsp-co-step-pill is-active">
			<span class="wsp-co-step-num">2</span>
			<span><?php echo esc_html( $dict['step_2_payment'] ?? $pui['pay_title'] ?? __( 'Payment', 'wsp-elementor-product' ) ); ?></span>
		</span>
		<span class="wsp-pay-order-pill"><?php echo esc_html( sprintf( (string) ( $pui['pay_order_badge'] ?? 'Order #%s' ), $order_num ) ); ?></span>
	</nav>

	<div class="wsp-pay-status-banner <?php echo $is_retry ? 'is-retry' : 'is-ready'; ?>" role="status">
		<div class="wsp-pay-status-ico" aria-hidden="true"><?php echo $is_retry ? '!' : '<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
		<div class="wsp-pay-status-copy">
			<strong><?php echo esc_html( $is_retry ? ( $pui['pay_retry_title'] ?? '' ) : ( $pui['pay_pending_title'] ?? '' ) ); ?></strong>
			<p><?php echo esc_html( $is_retry ? ( $pui['pay_retry_desc'] ?? '' ) : ( $pui['pay_pending_desc'] ?? '' ) ); ?></p>
		</div>
	</div>

	<div class="wsp-pay-notices">
		<?php wc_print_notices(); ?>
	</div>

	<form id="order_review" method="post" class="wsp-pay-form">
		<div class="wsp-cwc-grid wsp-pay-grid">
			<div class="wsp-cwc-main-col">
				<div class="wsp-co-recap wsp-pay-recap">
					<div class="wsp-co-recap-info">
						<small><?php echo esc_html( $pui['pay_billing_heading'] ?? $dict['delivering_to'] ?? '' ); ?></small>
						<span><?php echo esc_html( $recap_line ); ?></span>
					</div>
					<a class="wsp-co-prev-btn" href="<?php echo esc_url( $resume_url ); ?>"><?php echo esc_html( $pui['pay_edit_btn'] ?? $dict['step_back_label'] ?? __( 'Edit', 'wsp-elementor-product' ) ); ?></a>
				</div>

				<div class="wsp-cwc-payment-wrap wsp-pay-methods-wrap">
					<h2 class="wsp-cwc-pay-heading"><?php echo esc_html( $pui['pay_title'] ?? __( 'Complete Payment', 'wsp-elementor-product' ) ); ?></h2>
					<div id="payment">
						<?php if ( $order->needs_payment() ) : ?>
							<ul class="wc_payment_methods payment_methods methods">
								<?php
								if ( ! empty( $available_gateways ) ) {
									foreach ( $available_gateways as $gateway ) {
										wc_get_template( 'checkout/payment-method.php', array( 'gateway' => $gateway ) );
									}
								} else {
									echo '<li class="woocommerce-notice woocommerce-notice--info woocommerce-info">' . esc_html( apply_filters( 'woocommerce_no_available_payment_methods_message', $pui['pay_empty_gateways'] ?? __( 'Sorry, it seems that there are no available payment methods for your location.', 'woocommerce' ) ) ) . '</li>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
								}
								?>
							</ul>
						<?php endif; ?>

						<div class="form-row wsp-pay-submit-row">
							<input type="hidden" name="woocommerce_pay" value="1" />

							<?php wc_get_template( 'checkout/terms.php' ); ?>

							<?php do_action( 'woocommerce_pay_order_before_submit' ); ?>

							<?php echo apply_filters( 'woocommerce_pay_order_button_html', '<button type="submit" class="button alt wsp-pay-submit-btn' . esc_attr( wc_wp_theme_get_element_class_name( 'button' ) ? ' ' . wc_wp_theme_get_element_class_name( 'button' ) : '' ) . '" id="place_order" value="' . esc_attr( $pay_btn_txt ) . '" data-value="' . esc_attr( $pay_btn_txt ) . '">' . esc_html( $pay_btn_txt ) . '</button>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

							<?php do_action( 'woocommerce_pay_order_after_submit' ); ?>

							<?php wp_nonce_field( 'woocommerce-pay', 'woocommerce-pay-nonce' ); ?>
						</div>
					</div>
				</div>
			</div>

			<aside class="wsp-cwc-aside-col" aria-label="<?php echo esc_attr( $pui['pay_items_heading'] ?? __( 'Order Summary', 'wsp-elementor-product' ) ); ?>">
				<div class="wsp-cwc-summary-card wsp-pay-summary-card">
					<div class="wsp-cwc-summary-head">
						<div class="wsp-cwc-summary-head-meta">
							<span class="wsp-cwc-summary-title"><?php echo esc_html( $pui['pay_items_heading'] ?? __( 'Order Summary', 'wsp-elementor-product' ) ); ?></span>
							<span class="wsp-cwc-summary-sub">
								<span><?php echo esc_html( $count_lbl ); ?></span>
								<span class="wsp-co-summary-dot" aria-hidden="true">·</span>
								<a class="wsp-cwc-summary-edit" href="<?php echo esc_url( $resume_url ); ?>"><?php echo esc_html( $dict['edit_cart_link'] ?? __( 'Edit', 'wsp-elementor-product' ) ); ?></a>
							</span>
						</div>
						<span class="wsp-cwc-summary-total"><?php echo esc_html( $total_clean ); ?></span>
					</div>

					<table class="shop_table woocommerce-checkout-review-order-table wsp-cwc-ro-table wsp-pay-totals-table">
						<tbody>
							<?php foreach ( $order->get_items() as $item_id => $item ) : ?>
								<?php
								if ( ! apply_filters( 'woocommerce_order_item_visible', true, $item ) ) {
									continue;
								}
								$prod      = $item instanceof \WC_Order_Item_Product ? $item->get_product() : false;
								$img_id    = $prod ? $prod->get_image_id() : 0;
								$img_url   = $img_id ? wp_get_attachment_image_url( $img_id, 'thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
								$qty       = max( 1, (int) $item->get_quantity() );
								$item_name = wp_strip_all_tags( html_entity_decode( (string) $item->get_name(), ENT_QUOTES, 'UTF-8' ) );
								$meta_html = function_exists( 'wc_display_item_meta' ) ? wc_display_item_meta( $item, array( 'echo' => false ) ) : '';
								?>
								<tr class="<?php echo esc_attr( apply_filters( 'woocommerce_order_item_class', 'cart_item order_item', $item, $order ) ); ?>">
									<td class="product-name">
										<div class="wsp-co-sum-row">
											<span class="wsp-co-sum-thumb">
												<img class="wsp-co-primary-thumb" src="<?php echo esc_url( (string) $img_url ); ?>" alt="<?php echo esc_attr( $item_name ); ?>" loading="lazy" />
												<span class="wsp-co-thumb-qty"><?php echo esc_html( (string) $qty ); ?></span>
											</span>
											<div class="wsp-co-sum-meta">
												<span class="wsp-co-sum-title"><?php echo esc_html( $item_name ); ?></span>
												<?php if ( '' !== trim( wp_strip_all_tags( (string) $meta_html ) ) ) : ?>
													<div class="wsp-co-sum-attrs"><?php echo wp_kses_post( $meta_html ); ?></div>
												<?php endif; ?>
											</div>
										</div>
									</td>
									<td class="product-total"><?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
						<tfoot>
							<tr class="cart-subtotal">
								<th><?php echo esc_html( $pui['pay_subtotal'] ?? __( 'Subtotal', 'woocommerce' ) ); ?></th>
								<td><?php echo wp_kses_post( $sub_display ); ?></td>
							</tr>

							<?php if ( $disc_total > 0 ) : ?>
								<tr class="cart-discount">
									<th><?php echo esc_html( $pui['pay_discount'] ?? __( 'Discount', 'woocommerce' ) ); ?></th>
									<td class="wsp-pay-disc-val">&minus;<?php echo wp_kses_post( wc_price( $disc_total, array( 'currency' => $currency ) ) ); ?></td>
								</tr>
							<?php endif; ?>

							<?php if ( $ship_total > 0 || '' !== trim( (string) $order->get_shipping_method() ) ) : ?>
								<tr class="shipping-summary">
									<th>
										<?php echo esc_html( $pui['pay_shipping'] ?? __( 'Shipping', 'woocommerce' ) ); ?>
										<?php if ( '' !== trim( (string) $order->get_shipping_method() ) ) : ?>
											<small class="wsp-pay-ship-name"><?php echo esc_html( $order->get_shipping_method() ); ?></small>
										<?php endif; ?>
									</th>
									<td>
										<?php echo $ship_total > 0 ? wp_kses_post( wc_price( $ship_total, array( 'currency' => $currency ) ) ) : wp_kses_post( $order->get_shipping_to_display() ); ?>
									</td>
								</tr>
							<?php endif; ?>

							<?php if ( ! empty( $fees ) ) : ?>
								<?php foreach ( $fees as $fee ) : ?>
									<?php
									$f_amt = (float) $fee->get_total() + ( $incl_tax ? (float) $fee->get_total_tax() : 0.0 );
									?>
									<tr class="fee">
										<th><?php echo esc_html( $fee->get_name() ); ?></th>
										<td><?php echo wp_kses_post( wc_price( $f_amt, array( 'currency' => $currency ) ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							<?php endif; ?>

							<?php if ( wc_tax_enabled() && $tax_total > 0 ) : ?>
								<tr class="tax-total <?php echo $incl_tax ? 'wsp-vat-included-row' : ''; ?>">
									<th><?php echo esc_html( $incl_tax ? ( $pui['pay_vat_included'] ?? 'Includes VAT' ) : ( $pui['pay_vat_label'] ?? 'VAT' ) ); ?></th>
									<td><?php echo wp_kses_post( wc_price( $tax_total, array( 'currency' => $currency ) ) ); ?></td>
								</tr>
							<?php endif; ?>

							<tr class="order-total">
								<th><?php echo esc_html( $pui['pay_total'] ?? __( 'Total', 'woocommerce' ) ); ?></th>
								<td><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
							</tr>

							<?php if ( '' !== $lp_html ) : ?>
								<tr class="wsp-co-loyalty-callout-row">
									<td colspan="2"><?php echo $lp_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></td>
								</tr>
							<?php endif; ?>
						</tfoot>
					</table>

					<?php
					if ( $has_co && method_exists( Checkout_Conversion::class, 'render_checkout_trust_strip' ) ) {
						Checkout_Conversion::render_checkout_trust_strip();
					}
					?>
				</div>
			</aside>
		</div>
	</form>
</div>
<?php
