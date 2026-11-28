<?php
/**
 * Veltron Commerce Independent Luxury Thank-You Page (Order Received Template).
 * Replaces theme/WoodMart default order-received markup cleanly with full multilingual support,
 * payment-aware next-step guidance, Loyalty VIP rewards, promo code, concierge support & smart pairings.
 *
 * @package WSP_Elementor_Product
 * @var \WC_Order|false $order
 */

defined( 'ABSPATH' ) || exit;

use WSP_Elementor_Product\Checkout_Conversion;
use WSP_Elementor_Product\Loyalty_Points;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Polylang_Compat;
use WSP_Elementor_Product\Smart_Recommendations;

if ( class_exists( Plugin::class ) ) {
	Plugin::enqueue_widget_assets();
	if ( ! did_action( 'wp_head' ) ) {
		add_action( 'wp_head', array( Plugin::class, 'print_inline_css_once' ), 99 );
	}
}

$cfg          = class_exists( Checkout_Conversion::class ) ? Checkout_Conversion::get_config() : array();
$preset       = sanitize_html_class( (string) ( $cfg['style_preset'] ?? 'likadeo_noir' ) );
$vars         = class_exists( Checkout_Conversion::class ) ? Checkout_Conversion::get_css_vars_string( $cfg ) : '';
$ty_layout    = sanitize_html_class( (string) ( $cfg['ty_layout'] ?? 'luxury_split' ) );
$lang         = class_exists( Checkout_Conversion::class ) ? Checkout_Conversion::current_lang() : 'en';
$is_rtl       = in_array( $lang, array( 'fa', 'ar', 'he' ), true );
$site_name    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
$shop_url     = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
$orders_url   = function_exists( 'wc_get_account_endpoint_url' ) ? wc_get_account_endpoint_url( 'orders' ) : home_url( '/my-account/orders/' );

if ( class_exists( Polylang_Compat::class ) ) {
	$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
	if ( $shop_id > 0 ) {
		$tr_shop = Polylang_Compat::translate_post_id( $shop_id, $lang );
		if ( $tr_shop > 0 && 'publish' === get_post_status( $tr_shop ) ) {
			$shop_url = (string) get_permalink( $tr_shop );
		}
	}
}

if ( class_exists( Checkout_Conversion::class ) ) {
	Checkout_Conversion::mark_thankyou_template_rendered();
	Checkout_Conversion::print_dynamic_vars_once();
}
?>
<div class="woocommerce-order wsp-ty-shell wsp-ty-layout-<?php echo esc_attr( $ty_layout ); ?> wsp-co-preset-<?php echo esc_attr( $preset ); ?><?php echo $is_rtl ? ' is-rtl' : ''; ?>" dir="<?php echo $is_rtl ? 'rtl' : 'ltr'; ?>" style="<?php echo esc_attr( $vars ); ?>">
<?php if ( $order instanceof \WC_Order ) : ?>

	<?php do_action( 'woocommerce_before_thankyou', $order->get_id() ); ?>

	<?php if ( $order->has_status( 'failed' ) ) : ?>
		<div class="wsp-ty-failed-card">
			<div class="wsp-ty-failed-icon" aria-hidden="true">!</div>
			<h2><?php esc_html_e( 'Payment could not be completed', 'woocommerce' ); ?></h2>
			<p><?php esc_html_e( 'Unfortunately your order cannot be processed as the originating bank/merchant has declined your transaction. Please attempt your purchase again.', 'woocommerce' ); ?></p>
			<div class="wsp-ty-actions">
				<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>" class="wsp-ty-btn-primary"><?php esc_html_e( 'Pay', 'woocommerce' ); ?></a>
				<?php if ( is_user_logged_in() ) : ?>
					<a href="<?php echo esc_url( wc_get_page_permalink( 'myaccount' ) ); ?>" class="wsp-ty-btn-secondary"><?php esc_html_e( 'My account', 'woocommerce' ); ?></a>
				<?php endif; ?>
			</div>
		</div>
	<?php else : ?>
		<?php
		$first_name  = trim( (string) $order->get_billing_first_name() );
		$full_name   = trim( $first_name . ' ' . (string) $order->get_billing_last_name() );
		$email       = (string) $order->get_billing_email();
		$order_num   = (string) $order->get_order_number();
		$total_plain = wp_strip_all_tags( html_entity_decode( (string) $order->get_formatted_order_total(), ENT_QUOTES, 'UTF-8' ) );
		$gw_id       = sanitize_key( (string) $order->get_payment_method() );
		$gw_title    = (string) $order->get_payment_method_title();
		$status      = (string) $order->get_status();

		$vars_map = array(
			'{first_name}'   => '' !== $first_name ? $first_name : ( '' !== $full_name ? $full_name : $site_name ),
			'{full_name}'    => '' !== $full_name ? $full_name : $site_name,
			'{email}'        => $email,
			'{order_number}' => $order_num,
			'{total}'        => $total_plain,
			'{site_name}'    => $site_name,
		);

		$t = static function ( string $key ) use ( $cfg, $lang, $vars_map ): string {
			if ( class_exists( Checkout_Conversion::class ) ) {
				return Checkout_Conversion::resolve_thankyou_text( $key, $cfg, $lang, $vars_map );
			}
			return '';
		};

		// Payment-aware context next-step copy when smart adaptation is ON.
		$next_note_key = 'ty_next_note_default';
		if ( 'yes' === ( $cfg['ty_auto_copy'] ?? 'yes' ) ) {
			if ( 'cod' === $gw_id ) {
				$next_note_key = 'ty_next_note_cod';
			} elseif ( 'bacs' === $gw_id ) {
				$next_note_key = 'ty_next_note_bacs';
			} elseif ( $order->is_paid() || in_array( $status, array( 'processing', 'completed' ), true ) ) {
				$next_note_key = 'ty_next_note_paid';
			}
		}

		// Timeline active state based on live order status.
		$step_done = 1;
		if ( 'completed' === $status ) {
			$step_done = 3;
		} elseif ( 'processing' === $status ) {
			$step_done = 2;
		}

		// Loyalty points & referral resolution.
		$uid       = (int) $order->get_user_id();
		$earned    = 0;
		$ref_url   = '';
		$show_loy  = 'yes' === ( $cfg['enable_thankyou'] ?? 'yes' ) && class_exists( Loyalty_Points::class ) && Loyalty_Points::is_enabled();
		if ( $show_loy ) {
			$earned = (int) $order->get_meta( '_wsp_loyalty_points_awarded', true );
			if ( $earned <= 0 && method_exists( Loyalty_Points::class, 'calculate_points_for_amount' ) ) {
				$earned = (int) Loyalty_Points::calculate_points_for_amount( (float) $order->get_total() );
			}
			if ( $uid > 0 && 'yes' === ( $cfg['thankyou_show_ref'] ?? 'yes' ) && method_exists( Loyalty_Points::class, 'get_user_referral_url' ) ) {
				$ref_url = (string) Loyalty_Points::get_user_referral_url( $uid );
			}
		}

		$promo_code  = trim( (string) ( $cfg['ty_promo_coupon'] ?? '' ) );
		$support_url = trim( (string) ( $cfg['ty_support_url'] ?? '' ) );
		if ( '' === $support_url ) {
			$support_url = is_email( (string) get_option( 'admin_email' ) ) ? ( 'mailto:' . sanitize_email( (string) get_option( 'admin_email' ) ) ) : home_url( '/contact/' );
		}

		// Capture payment gateway hook output once so empty gateways never leave an empty box.
		ob_start();
		do_action( 'woocommerce_thankyou_' . $order->get_payment_method(), $order->get_id() );
		$gateway_extra_html = trim( (string) ob_get_clean() );

		$show_thumbs   = 'yes' === ( $cfg['ty_show_thumbs'] ?? 'yes' );
		$show_timeline = 'yes' === ( $cfg['ty_show_timeline'] ?? 'yes' );
		$show_support  = 'yes' === ( $cfg['ty_show_support'] ?? 'yes' );
		$show_print    = 'yes' === ( $cfg['ty_show_print'] ?? 'yes' );
		$show_recs     = 'yes' === ( $cfg['ty_show_recs'] ?? 'yes' );

		$date_created  = $order->get_date_created();
		$date_formatted = $date_created ? wc_format_datetime( $date_created ) : '';
		?>

		<!-- 1. HERO CONFIRMATION CARD -->
		<section class="wsp-ty-hero">
			<div class="wsp-ty-check-ring" aria-hidden="true">
				<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
			</div>
			<div class="wsp-ty-badge"><?php echo esc_html( $t( 'ty_badge' ) ); ?></div>
			<h1 class="wsp-ty-headline"><?php echo esc_html( $t( 'ty_headline' ) ); ?></h1>
			<p class="wsp-ty-subtitle"><?php echo esc_html( $t( 'ty_subtitle' ) ); ?></p>

			<div class="wsp-ty-meta-chips">
				<div class="wsp-ty-chip">
					<span><?php echo esc_html( $t( 'ty_order_num_lbl' ) ); ?></span>
					<strong>#<?php echo esc_html( $order_num ); ?></strong>
				</div>
				<?php if ( '' !== $date_formatted ) : ?>
					<div class="wsp-ty-chip">
						<span><?php echo esc_html( $t( 'ty_date_lbl' ) ); ?></span>
						<strong><?php echo esc_html( $date_formatted ); ?></strong>
					</div>
				<?php endif; ?>
				<div class="wsp-ty-chip">
					<span><?php echo esc_html( $t( 'ty_total_lbl' ) ); ?></span>
					<strong><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></strong>
				</div>
				<?php if ( '' !== $gw_title ) : ?>
					<div class="wsp-ty-chip">
						<span><?php echo esc_html( $t( 'ty_payment_lbl' ) ); ?></span>
						<strong><?php echo esc_html( $gw_title ); ?></strong>
					</div>
				<?php endif; ?>
			</div>
		</section>

		<!-- 2. ORDER PROGRESS TIMELINE -->
		<?php if ( $show_timeline && 'minimal_receipt' !== $ty_layout ) : ?>
			<section class="wsp-ty-timeline" aria-label="<?php echo esc_attr( $t( 'ty_steps_title' ) ); ?>">
				<?php
				$steps = array(
					1 => $t( 'ty_step_1' ),
					2 => $t( 'ty_step_2' ),
					3 => $t( 'ty_step_3' ),
				);
				foreach ( $steps as $idx => $label ) :
					$cls = $idx <= $step_done ? 'is-done' : ( ( $idx === $step_done + 1 ) ? 'is-current' : '' );
					?>
					<div class="wsp-ty-step <?php echo esc_attr( $cls ); ?>">
						<span class="wsp-ty-step-dot">
							<?php if ( $idx <= $step_done ) : ?>
								<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.8"><polyline points="20 6 9 17 4 12"></polyline></svg>
							<?php else : ?>
								<?php echo esc_html( (string) $idx ); ?>
							<?php endif; ?>
						</span>
						<span class="wsp-ty-step-lbl"><?php echo esc_html( $label ); ?></span>
					</div>
				<?php endforeach; ?>
			</section>
		<?php endif; ?>

		<!-- 3. TWO-COLUMN MAIN RECEIPT & CONCIERGE SIDEBAR -->
		<div class="wsp-ty-grid">
			<!-- MAIN COLUMN: Items + Totals + Payment Details + Addresses -->
			<div class="wsp-ty-main">
				<?php if ( '' !== $gateway_extra_html ) : ?>
					<div class="wsp-ty-card wsp-ty-gateway-box">
						<?php echo $gateway_extra_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</div>
				<?php endif; ?>

				<div class="wsp-ty-card">
					<h2 class="wsp-ty-card-title"><?php echo esc_html( $t( 'ty_items_title' ) ); ?></h2>
					<div class="wsp-ty-items">
						<?php
						$purchased_ids = array();
						foreach ( $order->get_items() as $item_id => $item ) :
							if ( ! $item instanceof \WC_Order_Item_Product || ! apply_filters( 'woocommerce_order_item_visible', true, $item ) ) {
								continue;
							}
							$product = $item->get_product();
							$pid     = (int) $item->get_product_id();
							if ( $pid > 0 ) {
								$purchased_ids[] = $pid;
							}
							$is_visible = $product && $product->is_visible();
							$p_link     = apply_filters( 'woocommerce_order_item_permalink', $is_visible ? $product->get_permalink( $item ) : '', $item, $order );
							$thumb_html = '';
							if ( $show_thumbs && $product ) {
								$img_id = (int) $product->get_image_id();
								if ( $img_id > 0 ) {
									$thumb_html = wp_get_attachment_image( $img_id, 'woocommerce_gallery_thumbnail', false, array( 'class' => 'wsp-ty-item-img', 'loading' => 'lazy' ) );
								}
							}
							?>
							<div class="wsp-ty-item-row">
								<?php if ( '' !== $thumb_html ) : ?>
									<div class="wsp-ty-item-thumb"><?php echo $thumb_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
								<?php endif; ?>
								<div class="wsp-ty-item-info">
									<div class="wsp-ty-item-name">
										<?php if ( $p_link ) : ?>
											<a href="<?php echo esc_url( $p_link ); ?>"><?php echo esc_html( $item->get_name() ); ?></a>
										<?php else : ?>
											<?php echo esc_html( $item->get_name() ); ?>
										<?php endif; ?>
										<span class="wsp-ty-item-qty">× <?php echo esc_html( (string) $item->get_quantity() ); ?></span>
									</div>
									<?php
									ob_start();
									wc_display_item_meta( $item );
									$meta_out = trim( (string) ob_get_clean() );
									if ( '' !== $meta_out ) :
										?>
										<div class="wsp-ty-item-meta"><?php echo wp_kses_post( $meta_out ); ?></div>
									<?php endif; ?>
								</div>
								<div class="wsp-ty-item-total">
									<?php echo wp_kses_post( $order->get_formatted_line_subtotal( $item ) ); ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>

					<div class="wsp-ty-totals">
						<?php foreach ( $order->get_order_item_totals() as $key => $total_row ) : ?>
							<?php
							$is_total_row = ( 'order_total' === $key );
							$row_val      = ( 'payment_method' === $key && '' !== $gw_title ) ? esc_html( $gw_title ) : wp_kses_post( (string) $total_row['value'] );
							?>
							<div class="wsp-ty-total-row<?php echo $is_total_row ? ' is-grand-total' : ''; ?>">
								<span><?php echo esc_html( rtrim( wp_strip_all_tags( (string) $total_row['label'] ), ':' ) ); ?></span>
								<strong><?php echo $row_val; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></strong>
							</div>
						<?php endforeach; ?>
						<?php if ( $order->get_customer_note() ) : ?>
							<div class="wsp-ty-customer-note">
								<strong><?php esc_html_e( 'Note:', 'woocommerce' ); ?></strong>
								<span><?php echo wp_kses_post( nl2br( wptexturize( $order->get_customer_note() ) ) ); ?></span>
							</div>
						<?php endif; ?>
					</div>
					<?php
					$had_order_again = has_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button' );
					if ( false !== $had_order_again ) {
						remove_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button', (int) $had_order_again );
					}
					ob_start();
					do_action( 'woocommerce_order_details_after_order_table', $order );
					$after_table_html = trim( (string) ob_get_clean() );
					if ( false !== $had_order_again ) {
						add_action( 'woocommerce_order_details_after_order_table', 'woocommerce_order_again_button', (int) $had_order_again );
					}
					if ( '' !== $after_table_html ) :
						?>
						<div class="wsp-ty-after-table">
							<?php echo $after_table_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</div>
					<?php endif; ?>
				</div>

				<!-- Billing & Shipping Addresses -->
				<?php
				$show_ship = ! wc_ship_to_billing_address_only() && $order->needs_shipping_address() && $order->has_shipping_address();
				$bill_html = $order->get_formatted_billing_address();
				$ship_html = $show_ship ? $order->get_formatted_shipping_address() : '';
				?>
				<div class="wsp-ty-addr-grid<?php echo '' === $ship_html ? ' is-single' : ''; ?>">
					<div class="wsp-ty-card">
						<h3 class="wsp-ty-card-sub"><?php echo esc_html( $t( 'ty_billing_title' ) ); ?></h3>
						<address class="wsp-ty-address">
							<?php echo wp_kses_post( $bill_html ?: esc_html( $full_name ) ); ?>
							<?php if ( $order->get_billing_phone() ) : ?>
								<span class="wsp-ty-addr-line"><?php echo esc_html( $order->get_billing_phone() ); ?></span>
							<?php endif; ?>
							<?php if ( $email ) : ?>
								<span class="wsp-ty-addr-line"><?php echo esc_html( $email ); ?></span>
							<?php endif; ?>
						</address>
					</div>
					<?php if ( '' !== $ship_html ) : ?>
						<div class="wsp-ty-card">
							<h3 class="wsp-ty-card-sub"><?php echo esc_html( $t( 'ty_shipping_title' ) ); ?></h3>
							<address class="wsp-ty-address">
								<?php echo wp_kses_post( $ship_html ); ?>
							</address>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<!-- SIDEBAR COLUMN: Next Steps, Loyalty/Referral, Next-Order Coupon, Concierge, Actions -->
			<aside class="wsp-ty-aside">
				<div class="wsp-ty-card wsp-ty-next-card">
					<h3 class="wsp-ty-card-sub"><?php echo esc_html( $t( 'ty_next_title' ) ); ?></h3>
					<p class="wsp-ty-next-body"><?php echo esc_html( $t( $next_note_key ) ); ?></p>
				</div>

				<?php if ( $show_loy && ( $earned > 0 || '' !== $ref_url ) ) : ?>
					<div class="wsp-ty-card wsp-ty-loyalty-card">
						<div class="wsp-ty-kicker"><?php echo esc_html( $t( 'ty_loyalty_kicker' ) ); ?></div>
						<?php if ( $earned > 0 ) : ?>
							<h3 class="wsp-ty-loy-head">
								<?php echo esc_html( str_replace( '{points}', number_format_i18n( $earned ), $t( 'ty_loyalty_title' ) ) ); ?>
							</h3>
							<p class="wsp-ty-loy-desc"><?php echo esc_html( $t( 'ty_loyalty_desc' ) ); ?></p>
						<?php endif; ?>
						<?php if ( '' !== $ref_url ) : ?>
							<div class="wsp-ty-copy-block">
								<label class="wsp-ty-copy-lbl"><?php echo esc_html( $t( 'ty_ref_label' ) ); ?></label>
								<div class="wsp-ty-copy-row">
									<input type="text" readonly value="<?php echo esc_attr( $ref_url ); ?>" onclick="this.select();" />
									<button type="button" class="wsp-ty-copy-btn" data-copy-txt="<?php echo esc_attr( $ref_url ); ?>" data-copied-lbl="<?php echo esc_attr( $t( 'ty_copied_btn' ) ); ?>"><?php echo esc_html( $t( 'ty_copy_btn' ) ); ?></button>
								</div>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( '' !== $promo_code ) : ?>
					<div class="wsp-ty-card wsp-ty-promo-card">
						<h3 class="wsp-ty-card-sub"><?php echo esc_html( $t( 'ty_promo_title' ) ); ?></h3>
						<p class="wsp-ty-promo-desc"><?php echo esc_html( $t( 'ty_promo_desc' ) ); ?></p>
						<div class="wsp-ty-coupon-pill">
							<code><?php echo esc_html( $promo_code ); ?></code>
							<button type="button" class="wsp-ty-copy-btn" data-copy-txt="<?php echo esc_attr( $promo_code ); ?>" data-copied-lbl="<?php echo esc_attr( $t( 'ty_copied_btn' ) ); ?>"><?php echo esc_html( $t( 'ty_copy_btn' ) ); ?></button>
						</div>
					</div>
				<?php endif; ?>

				<?php if ( $show_support && 'minimal_receipt' !== $ty_layout ) : ?>
					<div class="wsp-ty-card wsp-ty-support-card">
						<h3 class="wsp-ty-card-sub"><?php echo esc_html( $t( 'ty_support_title' ) ); ?></h3>
						<p class="wsp-ty-support-body"><?php echo esc_html( $t( 'ty_support_body' ) ); ?></p>
						<a href="<?php echo esc_url( $support_url ); ?>" class="wsp-ty-btn-outline"><?php echo esc_html( $t( 'ty_support_btn' ) ); ?></a>
					</div>
				<?php endif; ?>

				<div class="wsp-ty-actions-stack">
					<a href="<?php echo esc_url( $shop_url ); ?>" class="wsp-ty-btn-primary"><?php echo esc_html( $t( 'ty_shop_btn' ) ); ?></a>
					<div class="wsp-ty-actions-row">
						<?php if ( is_user_logged_in() ) : ?>
							<a href="<?php echo esc_url( $orders_url ); ?>" class="wsp-ty-btn-secondary"><?php echo esc_html( $t( 'ty_orders_btn' ) ); ?></a>
						<?php endif; ?>
						<?php if ( $show_print ) : ?>
							<button type="button" class="wsp-ty-btn-secondary" onclick="window.print();"><?php echo esc_html( $t( 'ty_print_btn' ) ); ?></button>
						<?php endif; ?>
					</div>
				</div>
			</aside>
		</div>

		<?php
		// 4. COMPLEMENTARY SMART RECOMMENDATIONS (optional, post-purchase)
		if ( $show_recs && 'minimal_receipt' !== $ty_layout && ! empty( $purchased_ids ) && class_exists( Smart_Recommendations::class ) && Smart_Recommendations::is_enabled() ) {
			$rec_ids = Smart_Recommendations::get_smart_related_ids( (int) $purchased_ids[0], 4, $purchased_ids );
			if ( ! empty( $rec_ids ) ) :
				?>
				<section class="wsp-ty-recs">
					<h2 class="wsp-ty-recs-title"><?php echo esc_html( $t( 'ty_recs_title' ) ); ?></h2>
					<div class="wsp-ty-recs-grid">
						<?php foreach ( array_slice( $rec_ids, 0, 4 ) as $rpid ) : ?>
							<?php
							$rp = wc_get_product( (int) $rpid );
							if ( ! $rp instanceof \WC_Product || ! $rp->is_visible() ) {
								continue;
							}
							$rimg = $rp->get_image_id() ? wp_get_attachment_image_url( $rp->get_image_id(), 'woocommerce_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_thumbnail' );
							?>
							<a href="<?php echo esc_url( $rp->get_permalink() ); ?>" class="wsp-ty-rec-card">
								<div class="wsp-ty-rec-thumb">
									<img src="<?php echo esc_url( (string) $rimg ); ?>" alt="<?php echo esc_attr( $rp->get_name() ); ?>" loading="lazy" />
								</div>
								<div class="wsp-ty-rec-meta">
									<strong><?php echo esc_html( $rp->get_name() ); ?></strong>
									<span><?php echo wp_kses_post( $rp->get_price_html() ); ?></span>
								</div>
							</a>
						<?php endforeach; ?>
					</div>
				</section>
			<?php endif; ?>
		<?php } ?>

	<?php endif; ?>

	<?php
	// Fire woocommerce_thankyou for tracking pixels, Loyalty Points, and gateway/legal plugins
	// without re-printing WooCommerce core's redundant order_details_table beneath our custom receipt.
	$had_wc_details = has_action( 'woocommerce_thankyou', 'woocommerce_order_details_table' );
	if ( false !== $had_wc_details ) {
		remove_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', (int) $had_wc_details );
	}
	ob_start();
	do_action( 'woocommerce_thankyou', $order->get_id() );
	$ty_hooks_html = trim( (string) ob_get_clean() );
	if ( false !== $had_wc_details ) {
		add_action( 'woocommerce_thankyou', 'woocommerce_order_details_table', (int) $had_wc_details );
	}
	if ( '' !== $ty_hooks_html ) :
		?>
		<div class="wsp-ty-hooks-extra">
			<?php echo $ty_hooks_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	<?php endif; ?>

<?php else : ?>
	<section class="wsp-ty-hero">
		<div class="wsp-ty-check-ring" aria-hidden="true">
			<svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
		</div>
		<p class="wsp-ty-subtitle"><?php echo esc_html( apply_filters( 'woocommerce_thankyou_order_received_text', __( 'Thank you. Your order has been received.', 'woocommerce' ), null ) ); ?></p>
		<div class="wsp-ty-actions">
			<a href="<?php echo esc_url( $shop_url ); ?>" class="wsp-ty-btn-primary">
				<?php echo esc_html( class_exists( Checkout_Conversion::class ) ? Checkout_Conversion::resolve_thankyou_text( 'ty_shop_btn', $cfg, $lang ) : __( 'Continue Shopping', 'wsp-elementor-product' ) ); ?>
			</a>
		</div>
	</section>
<?php endif; ?>
</div>
<script>
(function(){
	document.addEventListener('click', function(ev){
		var btn = ev.target && ev.target.closest ? ev.target.closest('.wsp-ty-copy-btn') : null;
		if (!btn) return;
		var txt = btn.getAttribute('data-copy-txt') || '';
		var okLbl = btn.getAttribute('data-copied-lbl') || 'Copied';
		if (!txt) return;
		try {
			if (navigator.clipboard && navigator.clipboard.writeText) {
				navigator.clipboard.writeText(txt);
			} else {
				var ta = document.createElement('textarea');
				ta.value = txt; document.body.appendChild(ta); ta.select();
				document.execCommand('copy'); document.body.removeChild(ta);
			}
		} catch (e) {}
		var orig = btn.textContent;
		btn.textContent = okLbl;
		setTimeout(function(){ btn.textContent = orig; }, 1800);
	});
})();
</script>
<?php
