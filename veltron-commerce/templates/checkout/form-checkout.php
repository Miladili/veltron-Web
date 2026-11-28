<?php
/**
 * Veltron Commerce — Zero-FOUC CheckoutWC Lite Form Template.
 *
 * Replaces theme-injected WooCommerce checkout wrappers (e.g. WoodMart `.row`/`.checkout-order-review`)
 * with an independent 2-column split grid so left-column Payment methods always sit directly beneath
 * the Address Recap bar regardless of Order Summary height, while keeping every standard WC hook intact.
 *
 * @package Veltron_Commerce
 */

defined( 'ABSPATH' ) || exit;

$wsp_has_cart = function_exists( 'WC' ) && WC()->cart instanceof \WC_Cart;
if ( ! $wsp_has_cart ) {
	return;
}

$co_cls    = '\\WSP_Elementor_Product\\Checkout_Conversion';
$has_co    = class_exists( $co_cls );
$cfg       = $has_co ? $co_cls::get_config() : array();
$mode      = $has_co ? $co_cls::normalize_layout_mode( (string) ( $cfg['layout_mode'] ?? 'step_2_express' ) ) : 'step_2_express';
$preset    = sanitize_html_class( (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ) );
$lang      = $has_co ? $co_cls::current_lang() : 'en';
$dict      = $has_co ? $co_cls::get_localized_ui_defaults( $lang ) : array();
$vars      = $has_co ? $co_cls::get_css_vars_string( $cfg ) : '';
$is_rtl    = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
$sep       = $is_rtl ? '‹' : '›';
$multistep = in_array( $mode, array( 'step_2_express', 'step_3_luxury' ), true );

$show_coupon = ( 'yes' === ( $cfg['show_coupon_toggle'] ?? 'yes' ) ) && function_exists( 'wc_coupons_enabled' ) && wc_coupons_enabled();
$cart_url    = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/cart/' );
if ( class_exists( '\\WSP_Elementor_Product\\Abandoned_Cart' ) && method_exists( '\\WSP_Elementor_Product\\Abandoned_Cart', 'get_localized_cart_url' ) ) {
	$cart_url = \WSP_Elementor_Product\Abandoned_Cart::get_localized_cart_url( $lang );
}

$total_clean = '';
$cart_count  = 0;
if ( function_exists( 'WC' ) && WC() && WC()->cart ) {
	$raw_num     = WC()->cart->get_total( 'edit' );
	$raw_tot     = is_numeric( $raw_num ) ? wc_price( (float) $raw_num ) : (string) WC()->cart->get_total();
	$total_clean = trim( wp_strip_all_tags( html_entity_decode( (string) $raw_tot, ENT_QUOTES, 'UTF-8' ) ) );
	$cart_count  = max( 0, (int) WC()->cart->get_cart_contents_count() );
}

$summary_title   = $has_co ? $co_cls::resolve_ui_text( 'order_summary', $cfg, $lang ) : __( 'Order Summary', 'wsp-elementor-product' );
$show_sum_lbl    = $dict['show_summary'] ?? __( 'Show Order Summary', 'wsp-elementor-product' );
$coupon_ph       = $dict['coupon_placeholder'] ?? __( 'Discount code', 'wsp-elementor-product' );
$apply_lbl       = $dict['apply_coupon'] ?? __( 'Apply', 'wsp-elementor-product' );
$count_lbl       = ( 1 === $cart_count )
	? ( $dict['items_singular'] ?? '1 item' )
	: sprintf( (string) ( $dict['items_plural'] ?? '%d items' ), $cart_count );
$edit_cart_lbl   = $dict['edit_cart_link'] ?? ( $dict['step_back_label'] ?? __( 'Edit', 'wsp-elementor-product' ) );
$own_shell       = ! ( $has_co && $co_cls::is_rendering_shell() );
$shell_classes   = array(
	'wsp-co-shell',
	'wsp-cwc-native-tpl',
	'wsp-co-mode-' . sanitize_html_class( $mode ),
	'wsp-co-preset-' . $preset,
);
if ( $is_rtl ) {
	$shell_classes[] = 'is-rtl';
}
if ( $show_coupon ) {
	$shell_classes[] = 'wsp-cwc-has-coupon';
}

if ( $own_shell ) :
	?>
	<div class="<?php echo esc_attr( implode( ' ', $shell_classes ) ); ?>" dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>" style="<?php echo esc_attr( $vars ); ?>" data-co-mode="<?php echo esc_attr( $mode ); ?>" data-active-step="1">
		<?php if ( $multistep ) : ?>
			<nav class="wsp-co-steps-bar" data-wsp-co-steps aria-label="<?php esc_attr_e( 'Checkout steps', 'wsp-elementor-product' ); ?>">
				<a class="wsp-co-step-crumb wsp-co-crumb-link" href="<?php echo esc_url( $cart_url ); ?>"><?php echo esc_html( $dict['cart_crumb'] ?? __( 'Cart', 'wsp-elementor-product' ) ); ?></a>
				<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
				<button type="button" class="wsp-co-step-pill is-active" data-co-step="1">
					<span class="wsp-co-step-num">1</span>
					<span><?php echo esc_html( $dict['step_1_title'] ?? __( 'Customer & Shipping', 'wsp-elementor-product' ) ); ?></span>
				</button>
				<?php if ( 'step_3_luxury' === $mode ) : ?>
					<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
					<button type="button" class="wsp-co-step-pill" data-co-step="2">
						<span class="wsp-co-step-num">2</span>
						<span><?php echo esc_html( $dict['step_2_delivery'] ?? __( 'Delivery & Notes', 'wsp-elementor-product' ) ); ?></span>
					</button>
					<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
					<button type="button" class="wsp-co-step-pill" data-co-step="3">
						<span class="wsp-co-step-num">3</span>
						<span><?php echo esc_html( $dict['step_3_payment'] ?? __( 'Payment', 'wsp-elementor-product' ) ); ?></span>
					</button>
				<?php else : ?>
					<span class="wsp-co-crumb-sep" aria-hidden="true"><?php echo esc_html( $sep ); ?></span>
					<button type="button" class="wsp-co-step-pill" data-co-step="2">
						<span class="wsp-co-step-num">2</span>
						<span><?php echo esc_html( $dict['step_2_payment'] ?? __( 'Payment & Finish', 'wsp-elementor-product' ) ); ?></span>
					</button>
				<?php endif; ?>
			</nav>
		<?php endif; ?>
	<?php
endif;

do_action( 'woocommerce_before_checkout_form', $checkout );

// If checkout registration is disabled and not logged in, the user cannot checkout.
if ( ! $checkout->is_registration_enabled() && $checkout->is_registration_required() && ! is_user_logged_in() ) {
	echo esc_html( apply_filters( 'woocommerce_checkout_must_be_logged_in_message', __( 'You must be logged in to checkout.', 'woocommerce' ) ) );
	if ( $own_shell ) {
		echo '</div>';
	}
	return;
}
?>

<form name="checkout" method="post" class="checkout woocommerce-checkout wsp-cwc-form" action="<?php echo esc_url( wc_get_checkout_url() ); ?>" enctype="multipart/form-data">
	<input type="hidden" name="wsp_co_shell" value="1" />

	<button type="button" class="wsp-cwc-mob-accordion" data-wsp-cwc-accordion="1" aria-expanded="false">
		<span class="wsp-cwc-mob-left">
			<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" aria-hidden="true"><circle cx="9" cy="21" r="1"/><circle cx="20" cy="21" r="1"/><path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"/></svg>
			<span data-wsp-cwc-acc-lbl><?php echo esc_html( $show_sum_lbl ); ?></span>
			<span class="wsp-cwc-mob-chev" aria-hidden="true"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"/></svg></span>
		</span>
		<strong class="wsp-cwc-mob-price" data-wsp-cwc-mob-total><?php echo esc_html( $total_clean ); ?></strong>
	</button>

	<div class="wsp-cwc-grid">
		<div class="wsp-cwc-main-col">
			<?php if ( $checkout->get_checkout_fields() ) : ?>
				<?php do_action( 'woocommerce_checkout_before_customer_details' ); ?>

				<div class="col2-set" id="customer_details">
					<div class="col-1">
						<?php do_action( 'woocommerce_checkout_billing' ); ?>
					</div>
					<div class="col-2">
						<?php do_action( 'woocommerce_checkout_shipping' ); ?>
					</div>
				</div>

				<?php do_action( 'woocommerce_checkout_after_customer_details' ); ?>
			<?php endif; ?>

			<?php
			if ( $has_co && method_exists( $co_cls, 'render_recap_bar' ) ) {
				$co_cls::render_recap_bar();
			}
			?>

			<div class="wsp-cwc-payment-wrap">
				<h3 class="wsp-cwc-pay-heading"><?php echo esc_html( $dict['step_3_payment'] ?? __( 'Payment', 'woocommerce' ) ); ?></h3>
				<?php
				if ( function_exists( 'woocommerce_checkout_payment' ) ) {
					woocommerce_checkout_payment();
				}
				?>
			</div>
		</div>

		<aside class="wsp-cwc-aside-col" aria-label="<?php echo esc_attr( $summary_title ); ?>">
			<?php do_action( 'woocommerce_checkout_before_order_review_heading' ); ?>
			<h3 id="order_review_heading" class="screen-reader-text"><?php esc_html_e( 'Your order', 'woocommerce' ); ?></h3>
			<?php do_action( 'woocommerce_checkout_before_order_review' ); ?>

			<div id="order_review" class="woocommerce-checkout-review-order wsp-cwc-summary-card">
				<div class="wsp-cwc-summary-head">
					<div class="wsp-cwc-summary-head-meta">
						<span class="wsp-cwc-summary-title"><?php echo esc_html( $summary_title ); ?></span>
						<?php if ( $cart_count > 0 ) : ?>
							<span class="wsp-cwc-summary-sub">
								<span data-wsp-cwc-count><?php echo esc_html( $count_lbl ); ?></span>
								<span class="wsp-cwc-summary-dot" aria-hidden="true">·</span>
								<a class="wsp-cwc-summary-edit" href="<?php echo esc_url( $cart_url ); ?>"><?php echo esc_html( $edit_cart_lbl ); ?></a>
							</span>
						<?php endif; ?>
					</div>
					<span class="wsp-cwc-summary-total" data-wsp-cwc-total><?php echo esc_html( $total_clean ); ?></span>
				</div>

				<?php
				// Render summary table & any custom order-review hooks in the right column while keeping #payment cleanly in the left column.
				$pay_prio = has_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment' );
				if ( false !== $pay_prio ) {
					remove_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', (int) $pay_prio );
				}
				do_action( 'woocommerce_checkout_order_review' );
				if ( false !== $pay_prio ) {
					add_action( 'woocommerce_checkout_order_review', 'woocommerce_checkout_payment', (int) $pay_prio );
				}
				?>

				<?php if ( $show_coupon ) : ?>
					<div class="wsp-cwc-coupon-box">
						<div class="wsp-cwc-coupon-row">
							<input type="text" class="wsp-cwc-coupon-input" placeholder="<?php echo esc_attr( $coupon_ph ); ?>" autocomplete="off" />
							<button type="button" class="wsp-cwc-coupon-btn"><?php echo esc_html( $apply_lbl ); ?></button>
						</div>
					</div>
				<?php endif; ?>
			</div>

			<?php do_action( 'woocommerce_checkout_after_order_review' ); ?>
		</aside>
	</div>
</form>

<?php
do_action( 'woocommerce_after_checkout_form', $checkout );

if ( $own_shell ) {
	echo '</div>';
}
