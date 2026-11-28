<?php
/**
 * Product Summary & Modular Luxury Purchase Stack Template.
 *
 * @var string      $instance_id
 * @var array       $settings
 * @var \WC_Product $product
 * @var array|null  $size_guide_data
 * @var bool        $is_editor
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;
use WSP_Elementor_Product\Gift_Wrapping;
use WSP_Elementor_Product\Loyalty_Points;

defined( 'ABSPATH' ) || exit;

$product_id       = $product->get_id();
$show_brand       = 'yes' === ( $settings['show_brand'] ?? 'yes' );
$show_stock_badge = 'yes' === ( $settings['show_stock_badge'] ?? 'yes' );
$stock_position   = $settings['stock_position'] ?? 'price_row';
$cat_position     = $settings['category_position'] ?? 'meta_bar';
$show_rating      = 'yes' === ( $settings['show_rating'] ?? 'yes' );
$show_short_desc  = 'yes' === ( $settings['show_short_desc'] ?? 'yes' );
$show_highlights  = 'yes' === ( $settings['show_highlights'] ?? 'yes' );
$show_meta        = 'yes' === ( $settings['show_meta'] ?? 'yes' );
$show_qty_stepper = 'yes' === ( $settings['show_qty_stepper'] ?? 'yes' );
$show_buy_now     = 'yes' === ( $settings['show_buy_now'] ?? 'yes' );
$show_wishlist    = 'yes' === ( $settings['show_wishlist'] ?? 'yes' );
$show_share       = 'yes' === ( $settings['show_share'] ?? 'yes' );
$show_ship_bar    = 'yes' === ( $settings['show_free_shipping_bar'] ?? 'yes' ) && $product->is_purchasable();
$ship_pos         = (string) ( $settings['free_shipping_position'] ?? 'below_atc' );

$initial_variation = ( isset( $initial_variation ) && $initial_variation instanceof \WC_Product_Variation ) ? $initial_variation : null;
$preselected_attrs = ( isset( $preselected_attrs ) && is_array( $preselected_attrs ) ) ? $preselected_attrs : array();

$parent_sku = $product->get_sku() ? $product->get_sku() : __( 'N/A', 'wsp-elementor-product' );
$active_sku = ( $initial_variation && $initial_variation->get_sku() ) ? $initial_variation->get_sku() : $parent_sku;

$atc_label        = Plugin::get_label( $settings, 'label_add_to_cart', $product->single_add_to_cart_text() );
$buy_now_label    = Plugin::get_label( $settings, 'label_buy_now', __( 'Buy Now', 'wsp-elementor-product' ) );
$highlights_title = Plugin::get_label( $settings, 'label_highlights', __( 'Key Features', 'wsp-elementor-product' ) );

$brands     = $show_brand ? Woodmart_Compat::get_product_brands( $product ) : array();
$categories = wc_get_product_terms( $product_id, 'product_cat', array( 'fields' => 'all' ) );
$list_sep   = Plugin::list_sep();

$compute_stock_meta = static function ( \WC_Product $target ): array {
	$in_stock  = $target->is_in_stock();
	$is_parent = $target->is_type( 'variable' );
	// Never display a parent-level stock count on a variable product when no specific variation is selected.
	$qty       = ( ! $is_parent && $target->managing_stock() ) ? $target->get_stock_quantity() : null;
	$cls       = $in_stock ? ( null !== $qty && $qty > 0 && $qty <= 5 ? 'is-low' : 'is-in' ) : 'is-out';
	if ( ! $in_stock ) {
		$txt = __( 'Out of Stock', 'wsp-elementor-product' );
	} elseif ( null !== $qty && $qty > 0 ) {
		/* translators: %d: stock quantity */
		$txt = sprintf( __( '%d in stock', 'wsp-elementor-product' ), (int) $qty );
	} else {
		$txt = __( 'In Stock & Ready to Ship', 'wsp-elementor-product' );
	}
	return array(
		'class' => $cls,
		'text'  => $txt,
	);
};

// Pre-render live stock pill HTML so it can sit neatly beside Price, above ATC, or at top.
$stock_pill_html = '';
if ( $show_stock_badge ) {
	$default_stock = $compute_stock_meta( $product );
	$active_stock  = $initial_variation ? $compute_stock_meta( $initial_variation ) : $default_stock;

	ob_start();
	?>
	<span class="wsp-stock-pill <?php echo esc_attr( $active_stock['class'] ); ?>"
		data-default-class="<?php echo esc_attr( $default_stock['class'] ); ?>"
		data-default-text="<?php echo esc_attr( $default_stock['text'] ); ?>">
		<span class="wsp-stock-dot" aria-hidden="true"></span>
		<span class="wsp-stock-text"><?php echo esc_html( $active_stock['text'] ); ?></span>
	</span>
	<?php
	$stock_pill_html = (string) ob_get_clean();
}

$show_top_eyebrow = ! empty( $brands ) || ( 'above_title' === $cat_position && $show_brand && ! empty( $categories ) && ! is_wp_error( $categories ) );
$show_top_row     = $show_top_eyebrow || ( $show_stock_badge && 'top' === $stock_position );

$notice_style      = (string) ( $settings['info_notice_style'] ?? 'pill' );
$coupon_pos        = (string) ( $settings['coupon_promo_position'] ?? 'after_price' );
$coupon_badge_html = Plugin::render_coupon_promo_badge( $product, $settings );
$show_info_slots   = 'yes' === ( $settings['show_info_notice'] ?? 'yes' );
$inline_notice_pos = (string) ( $settings['notice_inline_price_pos'] ?? 'after' );
$notice_inline_html = $show_info_slots ? Plugin::render_info_notice(
	(string) ( $settings['notice_inline_price'] ?? '' ),
	array(
		'style' => $notice_style,
		'icon'  => (string) ( $settings['notice_inline_price_icon'] ?? 'tag' ),
		'class' => 'wsp-notice-inline-price',
	)
) : '';
$notice_below_title_html  = $show_info_slots ? Plugin::render_info_notice( (string) ( $settings['notice_below_title'] ?? '' ), array( 'style' => $notice_style, 'icon' => (string) ( $settings['notice_below_title_icon'] ?? 'sparkles' ), 'class' => 'wsp-notice-slot wsp-notice-below-title' ) ) : '';
$notice_before_price_html = $show_info_slots ? Plugin::render_info_notice( (string) ( $settings['notice_before_price'] ?? '' ), array( 'style' => $notice_style, 'icon' => (string) ( $settings['notice_before_price_icon'] ?? 'clock' ), 'class' => 'wsp-notice-slot wsp-notice-before-price' ) ) : '';
$notice_after_price_html  = $show_info_slots ? Plugin::render_info_notice( (string) ( $settings['notice_after_price'] ?? '' ), array( 'style' => $notice_style, 'icon' => (string) ( $settings['notice_after_price_icon'] ?? 'info' ), 'class' => 'wsp-notice-slot wsp-notice-after-price' ) ) : '';
$notice_above_atc_html    = $show_info_slots ? Plugin::render_info_notice( (string) ( $settings['notice_above_atc'] ?? '' ), array( 'style' => $notice_style, 'icon' => (string) ( $settings['notice_above_atc_icon'] ?? 'truck' ), 'class' => 'wsp-notice-slot wsp-notice-above-atc' ) ) : '';
$notice_below_atc_html    = $show_info_slots ? Plugin::render_info_notice( (string) ( $settings['notice_below_atc'] ?? '' ), array( 'style' => $notice_style, 'icon' => (string) ( $settings['notice_below_atc_icon'] ?? 'shield' ), 'class' => 'wsp-notice-slot wsp-notice-below-atc' ) ) : '';
?>

<div class="wsp-summary">
	<?php if ( $show_top_row ) : ?>
		<div class="wsp-summary-top-meta">
			<?php if ( $show_top_eyebrow ) : ?>
				<div class="wsp-brand-pills">
					<?php if ( ! empty( $brands ) ) : ?>
						<?php foreach ( $brands as $brand ) : ?>
							<?php if ( ! empty( $brand['url'] ) ) : ?>
								<a class="wsp-brand-eyebrow" href="<?php echo esc_url( $brand['url'] ); ?>"><?php echo esc_html( $brand['name'] ); ?></a>
							<?php else : ?>
								<span class="wsp-brand-eyebrow"><?php echo esc_html( $brand['name'] ); ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
					<?php elseif ( 'above_title' === $cat_position && ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
						<?php
						$primary_cat = $categories[0];
						$cat_link    = get_term_link( $primary_cat );
						?>
						<?php if ( ! is_wp_error( $cat_link ) ) : ?>
							<a class="wsp-brand-eyebrow" href="<?php echo esc_url( $cat_link ); ?>"><?php echo esc_html( $primary_cat->name ); ?></a>
						<?php endif; ?>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<?php
			if ( 'top' === $stock_position && '' !== $stock_pill_html ) {
				echo $stock_pill_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>
	<?php endif; ?>

	<h1 class="wsp-product-title">
		<?php echo esc_html( $product->get_name() ); ?>
	</h1>

	<?php if ( $show_rating || ( $show_meta && wc_product_sku_enabled() && ( $product->get_sku() || $product->is_type( 'variable' ) ) ) ) : ?>
		<div class="wsp-rating-sku-row">
			<?php if ( $show_rating && wc_review_ratings_enabled() ) : ?>
				<?php
				$rating_summary = ( isset( $reviews_data ) && is_array( $reviews_data ) )
					? $reviews_data
					: Plugin::get_product_reviews_data( $product );
				$review_count   = (int) ( $rating_summary['review_count'] ?? $product->get_review_count() );
				$average        = (float) ( $rating_summary['avg_rating'] ?? $product->get_average_rating() );
				$has_ratings    = ( $review_count > 0 || $average > 0 );
				?>
				<a href="#<?php echo esc_attr( $instance_id ); ?>-reviews" class="wsp-rating-link" data-wsp-open-tab="reviews">
					<?php echo Plugin::render_svg_stars( $average ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<?php if ( $has_ratings ) : ?>
						<span class="wsp-rating-avg"><?php echo esc_html( number_format_i18n( $average, 1 ) ); ?></span>
						<span class="wsp-rating-count">(<?php echo esc_html( sprintf( _n( '%s review', '%s reviews', max( 1, $review_count ), 'wsp-elementor-product' ), number_format_i18n( max( 1, $review_count ) ) ) ); ?>)</span>
					<?php else : ?>
						<span class="wsp-rating-count"><?php esc_html_e( 'Be the first to review', 'wsp-elementor-product' ); ?></span>
					<?php endif; ?>
				</a>
			<?php endif; ?>

			<?php if ( $show_meta && wc_product_sku_enabled() && ( $product->get_sku() || $product->is_type( 'variable' ) ) ) : ?>
				<div class="wsp-sku-inline">
					<span class="wsp-sku-label"><?php esc_html_e( 'SKU:', 'wsp-elementor-product' ); ?></span>
					<span class="wsp-sku-val" data-default-sku="<?php echo esc_attr( $parent_sku ); ?>">
						<?php echo esc_html( $active_sku ); ?>
					</span>
				</div>
			<?php endif; ?>

			<?php if ( $show_meta && ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
				<?php
				$inline_cat  = $categories[0];
				$inline_link = get_term_link( $inline_cat );
				if ( ! is_wp_error( $inline_link ) ) :
					?>
					<div class="wsp-cat-inline">
						<span class="wsp-cat-inline-label"><?php esc_html_e( 'Category:', 'wsp-elementor-product' ); ?></span>
						<a href="<?php echo esc_url( $inline_link ); ?>"><?php echo esc_html( $inline_cat->name ); ?></a>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php
	if ( '' !== $notice_below_title_html ) {
		echo $notice_below_title_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	if ( 'below_title' === $coupon_pos && '' !== $coupon_badge_html ) {
		echo $coupon_badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}
	?>

	<?php
	$default_price_html = (string) $product->get_price_html();
	$active_price_html  = ( $initial_variation && '' !== (string) $initial_variation->get_price_html() )
		? (string) $initial_variation->get_price_html()
		: $default_price_html;
	$sale_target        = $initial_variation ? $initial_variation : ( ! $product->is_type( 'variable' ) ? $product : null );
	?>
	<div class="wsp-bento-price-card">
		<?php
		if ( '' !== $notice_before_price_html ) {
			echo $notice_before_price_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( 'before_price' === $coupon_pos && '' !== $coupon_badge_html ) {
			echo $coupon_badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
		<div class="wsp-price-stock-row">
			<div class="wsp-price-wrap wsp-hero-price">
				<?php
				if ( 'before' === $inline_notice_pos && '' !== $notice_inline_html ) {
					echo $notice_inline_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>
				<div class="price wsp-price-html" data-default-price="<?php echo esc_attr( $default_price_html ); ?>"><?php echo wp_kses_post( $active_price_html ); ?></div>
				<?php if ( $sale_target && $sale_target->is_on_sale() ) : ?>
					<?php
					$reg  = (float) $sale_target->get_regular_price();
					$sale = (float) $sale_target->get_sale_price();
					if ( $reg > $sale && $sale > 0 ) :
						$save     = $reg - $sale;
						$save_pct = (int) round( ( $save / $reg ) * 100 );
						?>
						<span class="wsp-save-pill">
							<?php
							if ( $save_pct > 0 ) {
								echo esc_html( '-' . $save_pct . '% · ' );
							}
							printf(
								/* translators: %s: formatted savings price */
								esc_html__( 'You save %s', 'wsp-elementor-product' ),
								wp_kses_post( wc_price( $save ) )
							);
							?>
						</span>
					<?php endif; ?>
				<?php endif; ?>
				<?php
				if ( 'after' === $inline_notice_pos && '' !== $notice_inline_html ) {
					echo $notice_inline_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				if ( 'inline_price' === $coupon_pos && '' !== $coupon_badge_html ) {
					echo $coupon_badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>
			</div>

			<?php
			if ( 'price_row' === $stock_position && '' !== $stock_pill_html ) {
				echo '<div class="wsp-price-stock-slot">' . $stock_pill_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
			?>
		</div>

		<?php
		if ( '' !== $notice_after_price_html ) {
			echo $notice_after_price_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( 'after_price' === $coupon_pos && '' !== $coupon_badge_html ) {
			echo $coupon_badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( 'yes' === ( $settings['show_loyalty_earn_badge'] ?? 'yes' ) && class_exists( Loyalty_Points::class ) ) {
			echo Loyalty_Points::render_product_earn_badge( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>

		<?php if ( $show_short_desc && $product->get_short_description() ) : ?>
			<div class="wsp-short-desc">
				<?php echo wp_kses_post( wpautop( $product->get_short_description() ) ); ?>
			</div>
		<?php endif; ?>

		<?php
		if ( $show_ship_bar && 'below_price' === $ship_pos ) {
			Plugin::load_template(
				'single-product/free-shipping-bar.php',
				array(
					'settings'          => $settings,
					'product'           => $product,
					'initial_variation' => $initial_variation,
					'is_editor'         => $is_editor,
				)
			);
		}
		?>
	</div>

	<div class="wsp-purchase-box wsp-bento-purchase-card">
		<?php
		if ( '' !== $notice_above_atc_html ) {
			echo $notice_above_atc_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( 'above_atc' === $coupon_pos && '' !== $coupon_badge_html ) {
			echo $coupon_badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( 'above_atc' === $stock_position && '' !== $stock_pill_html ) {
			echo '<div class="wsp-purchase-stock-bar">' . $stock_pill_html . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( $show_ship_bar && 'above_atc' === $ship_pos ) {
			Plugin::load_template(
				'single-product/free-shipping-bar.php',
				array(
					'settings'          => $settings,
					'product'           => $product,
					'initial_variation' => $initial_variation,
					'is_editor'         => $is_editor,
				)
			);
		}
		?>

		<?php
		if ( $product->is_type( 'variable' ) ) {
			Plugin::load_template(
				'single-product/add-to-cart-variable.php',
				array(
					'settings'          => $settings,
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
					do_action( 'wsp_before_add_to_cart_form', $product );
					?>
					<form class="cart wsp-simple-form" action="<?php echo esc_url( apply_filters( 'woocommerce_add_to_cart_form_action', $product->get_permalink() ) ); ?>" method="post" enctype="multipart/form-data">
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
								$min_qty = max( 1, (int) apply_filters( 'woocommerce_quantity_input_min', $product->get_min_purchase_quantity(), $product ) );
								$max_qty = (int) apply_filters( 'woocommerce_quantity_input_max', $product->get_max_purchase_quantity(), $product );
								$at_min  = true;
								$at_max  = $max_qty > 0 && $min_qty >= $max_qty;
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
							Gift_Wrapping::render_product_selector( $product );
						}
						?>
						<input type="hidden" name="product_id" value="<?php echo absint( $product_id ); ?>" />
						<?php do_action( 'wsp_after_add_to_cart_button', $product ); ?>
					</form>
					<?php
					do_action( 'wsp_after_add_to_cart_form', $product );
				endif;
			endif;
		} elseif ( $product->is_type( 'grouped' ) && function_exists( 'woocommerce_grouped_add_to_cart' ) ) {
			woocommerce_grouped_add_to_cart();
		} elseif ( $product->is_type( 'external' ) && function_exists( 'woocommerce_external_add_to_cart' ) ) {
			woocommerce_external_add_to_cart();
		}
		?>

		<?php
		if ( $show_ship_bar && 'below_atc' === $ship_pos ) {
			Plugin::load_template(
				'single-product/free-shipping-bar.php',
				array(
					'settings'          => $settings,
					'product'           => $product,
					'initial_variation' => $initial_variation,
					'is_editor'         => $is_editor,
				)
			);
		}
		if ( '' !== $notice_below_atc_html ) {
			echo $notice_below_atc_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( 'below_atc' === $coupon_pos && '' !== $coupon_badge_html ) {
			echo $coupon_badge_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>

		<?php if ( $show_wishlist || $show_share || ( $size_guide_data && ! $product->is_type( 'variable' ) ) ) : ?>
			<div class="wsp-secondary-actions">
				<div class="wsp-sec-left">
					<?php if ( $show_wishlist ) : ?>
						<button type="button" class="wsp-wishlist-btn" data-product-id="<?php echo esc_attr( (string) $product_id ); ?>" aria-pressed="false">
							<svg class="wsp-heart-svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
							<span class="wsp-wishlist-text"><?php esc_html_e( 'Add to Wishlist', 'wsp-elementor-product' ); ?></span>
						</button>
					<?php endif; ?>

					<?php if ( $size_guide_data && ! $product->is_type( 'variable' ) ) : ?>
						<button type="button" class="wsp-size-guide-trigger">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 6H3a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h18a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2z"></path><line x1="7" y1="6" x2="7" y2="11"></line><line x1="12" y1="6" x2="12" y2="10"></line><line x1="17" y1="6" x2="17" y2="11"></line></svg>
							<span><?php echo esc_html( Plugin::get_label( $settings, 'label_size_guide', __( 'Size Guide', 'wsp-elementor-product' ) ) ); ?></span>
						</button>
					<?php endif; ?>
				</div>

				<?php if ( $show_share ) : ?>
					<div class="wsp-share-wrap">
						<button type="button" class="wsp-share-btn wsp-copy-link-btn" data-url="<?php echo esc_url( $product->get_permalink() ); ?>" data-title="<?php echo esc_attr( $product->get_name() ); ?>">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>
							<span><?php esc_html_e( 'Share', 'wsp-elementor-product' ); ?></span>
						</button>
						<a class="wsp-share-social" target="_blank" rel="noopener noreferrer" title="Telegram" href="<?php echo esc_url( 'https://t.me/share/url?url=' . rawurlencode( $product->get_permalink() ) . '&text=' . rawurlencode( $product->get_name() ) ); ?>" aria-label="Telegram">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
						</a>
						<a class="wsp-share-social" target="_blank" rel="noopener noreferrer" title="WhatsApp" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( $product->get_name() . ' - ' . $product->get_permalink() ) ); ?>" aria-label="WhatsApp">
							<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
						</a>
					</div>
				<?php endif; ?>
			</div>
		<?php endif; ?>

		<?php
		if ( class_exists( '\WSP_Elementor_Product\Price_Drop_Wishlist' ) ) {
			echo \WSP_Elementor_Product\Price_Drop_Wishlist::render_price_alert_box( $product, 'summary' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
	</div>

	<?php
	if ( $show_highlights ) :
		$highlights_items  = array();
		$highlights_source = $settings['highlights_source'] ?? 'auto_attributes';
		$max_auto          = max( 1, absint( $settings['highlights_max_auto'] ?? 4 ) );

		if ( in_array( $highlights_source, array( 'auto_attributes', 'both' ), true ) ) {
			$attrs = $product->get_attributes();
			foreach ( $attrs as $attr ) {
				if ( count( $highlights_items ) >= $max_auto ) {
					break;
				}
				if ( ! $attr instanceof \WC_Product_Attribute || ! $attr->get_visible() ) {
					continue;
				}
				$attr_name = wc_attribute_label( $attr->get_name(), $product );
				$values    = array();
				if ( $attr->is_taxonomy() ) {
					$attr_terms = wc_get_product_terms( $product_id, $attr->get_name(), array( 'fields' => 'names' ) );
					if ( ! empty( $attr_terms ) && ! is_wp_error( $attr_terms ) ) {
						$values = $attr_terms;
					}
				} else {
					$values = $attr->get_options();
				}
				if ( ! empty( $values ) ) {
					$highlights_items[] = array(
						'label' => $attr_name,
						'value' => implode( $list_sep, array_slice( $values, 0, 4 ) ) . ( count( $values ) > 4 ? ' ...' : '' ),
					);
				}
			}
		}

		if ( in_array( $highlights_source, array( 'custom', 'both' ), true ) && ! empty( $settings['custom_highlights'] ) ) {
			foreach ( $settings['custom_highlights'] as $item ) {
				if ( ! empty( $item['label'] ) || ! empty( $item['value'] ) ) {
					$highlights_items[] = array(
						'label' => \WSP_Elementor_Product\Polylang_Compat::translate_ui_text( (string) ( $item['label'] ?? '' ) ),
						'value' => \WSP_Elementor_Product\Polylang_Compat::translate_ui_text( (string) ( $item['value'] ?? '' ) ),
					);
				}
			}
		}

		if ( ! empty( $highlights_items ) ) :
			?>
			<div class="wsp-highlights-box">
				<div class="wsp-highlights-title"><?php echo esc_html( $highlights_title ); ?></div>
				<div class="wsp-highlights-bento">
					<?php foreach ( $highlights_items as $hi ) : ?>
						<div class="wsp-hi-chip">
							<?php if ( '' !== $hi['label'] ) : ?>
								<span class="wsp-hi-label"><?php echo esc_html( $hi['label'] ); ?></span>
							<?php endif; ?>
							<span class="wsp-hi-val"><?php echo esc_html( $hi['value'] ); ?></span>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
			<?php
		endif;
	endif;
	?>

	<?php if ( $show_meta ) : ?>
		<div class="wsp-product-meta">
			<?php if ( wc_product_sku_enabled() && ( $product->get_sku() || $product->is_type( 'variable' ) ) ) : ?>
				<span class="wsp-meta-item">
					<strong><?php esc_html_e( 'SKU:', 'wsp-elementor-product' ); ?></strong>
					<span class="wsp-meta-sku" data-default-sku="<?php echo esc_attr( $parent_sku ); ?>"><?php echo esc_html( $active_sku ); ?></span>
				</span>
			<?php endif; ?>

			<?php echo wc_get_product_category_list( $product_id, $list_sep, '<span class="wsp-meta-item"><strong>' . esc_html( _n( 'Category:', 'Categories:', count( $product->get_category_ids() ), 'wsp-elementor-product' ) ) . '</strong> ', '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

			<?php echo wc_get_product_tag_list( $product_id, $list_sep, '<span class="wsp-meta-item"><strong>' . esc_html( _n( 'Tag:', 'Tags:', count( $product->get_tag_ids() ), 'wsp-elementor-product' ) ) . '</strong> ', '</span>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
	<?php endif; ?>
</div>
