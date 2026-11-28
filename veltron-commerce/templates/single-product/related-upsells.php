<?php
/**
 * Upsells & Dual-Tier Related Products (Lower-Priced & Higher-Priced Rows) Template.
 *
 * Supports independent Elementor controls for Lower-Priced and Higher-Priced related rows,
 * responsive interactive carousels & static grids, quick AJAX Add-to-Cart, quick wishlist,
 * hover 2nd image swap, and automatic Polylang language filtering.
 *
 * @var array       $settings
 * @var \WC_Product $product
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Polylang_Compat;

defined( 'ABSPATH' ) || exit;

$show_upsells = 'yes' === ( $settings['show_upsells'] ?? 'yes' );
$show_related = 'yes' === ( $settings['show_related'] ?? 'yes' );

$global_layout = (string) ( $settings['related_layout_mode'] ?? 'carousel' );
$show_arrows   = 'yes' === ( $settings['related_arrows'] ?? 'yes' );
$arrows_pos    = (string) ( $settings['related_arrows_pos'] ?? 'header' );
$show_dots     = 'yes' === ( $settings['related_dots'] ?? 'yes' );
$loop_enabled  = 'yes' === ( $settings['related_loop'] ?? 'yes' );
$autoplay_on   = 'yes' === ( $settings['related_autoplay'] ?? '' );
$autoplay_ms   = max( 1500, absint( $settings['related_autoplay_speed'] ?? 4500 ) );
$show_cat      = 'yes' === ( $settings['related_show_cat'] ?? 'yes' );
$show_rating   = 'yes' === ( $settings['related_show_rating'] ?? 'yes' );
$show_wishlist = 'yes' === ( $settings['related_show_wishlist'] ?? 'yes' );
$show_atc      = 'yes' === ( $settings['related_show_atc'] ?? 'yes' );

$build_row_col_style = static function ( array $s, string $prefix ): string {
	$styles = array();
	$d      = (string) ( $s[ $prefix . '_columns' ] ?? 'inherit' );
	$t      = (string) ( $s[ $prefix . '_columns_tablet' ] ?? 'inherit' );
	$m      = (string) ( $s[ $prefix . '_columns_mobile' ] ?? 'inherit' );
	if ( 'inherit' !== $d && (int) $d >= 1 ) {
		$styles[] = '--wsp-rel-cols-d:' . max( 1, min( 6, (int) $d ) );
	}
	if ( 'inherit' !== $t && (int) $t >= 1 ) {
		$styles[] = '--wsp-rel-cols-t:' . max( 1, min( 6, (int) $t ) );
	}
	if ( 'inherit' !== $m && (int) $m >= 1 ) {
		$styles[] = '--wsp-rel-cols-m:' . max( 1, min( 6, (int) $m ) );
	}
	return implode( ';', $styles );
};

$get_product_numeric_price = static function ( \WC_Product $p ): float {
	$price = (float) $p->get_price();
	if ( $price <= 0 && $p->is_type( 'variable' ) && method_exists( $p, 'get_variation_price' ) ) {
		$price = (float) $p->get_variation_price( 'min', true );
	}
	return max( 0.0, $price );
};

$sort_tier_items = static function ( array $items, string $sort_mode ): array {
	if ( count( $items ) <= 1 ) {
		return $items;
	}
	if ( 'rand' === $sort_mode ) {
		shuffle( $items );
		return $items;
	}
	usort(
		$items,
		static function ( array $a, array $b ) use ( $sort_mode ): int {
			if ( 'price_desc' === $sort_mode ) {
				return $b['price'] <=> $a['price'];
			}
			return $a['price'] <=> $b['price'];
		}
	);
	return $items;
};

$sections = array();

if ( $show_upsells ) {
	$upsell_limit = max( 1, absint( $settings['upsells_limit'] ?? 8 ) );
	$upsell_ids   = array_filter( array_map( 'absint', (array) $product->get_upsell_ids() ) );
	$upsell_cards = array();
	$seen_up      = array();
	foreach ( $upsell_ids as $up_id ) {
		$tr_id = Polylang_Compat::translate_post_id( (int) $up_id );
		if ( $tr_id <= 0 || $tr_id === $product->get_id() || isset( $seen_up[ $tr_id ] ) ) {
			continue;
		}
		$seen_up[ $tr_id ] = true;
		$up_prod           = wc_get_product( $tr_id );
		if ( $up_prod instanceof \WC_Product && $up_prod->is_visible() ) {
			$upsell_cards[] = $up_prod;
			if ( count( $upsell_cards ) >= $upsell_limit ) {
				break;
			}
		}
	}
	if ( ! empty( $upsell_cards ) ) {
		$sections[] = array(
			'key'         => 'upsells',
			'extra_class' => '',
			'title'       => Plugin::get_label( $settings, 'label_upsells', __( 'You May Also Like', 'wsp-elementor-product' ) ),
			'subtitle'    => '',
			'layout'      => $global_layout,
			'style'       => '',
			'cards'       => $upsell_cards,
		);
	}
}

if ( $show_related ) {
	$show_low  = 'yes' === ( $settings['show_related_low'] ?? 'yes' );
	$show_high = 'yes' === ( $settings['show_related_high'] ?? 'yes' );

	if ( $show_low || $show_high ) {
		$product_id    = $product->get_id();
		$upsell_ex     = array_filter( array_map( 'absint', (array) $product->get_upsell_ids() ) );
		$current_price = $get_product_numeric_price( $product );

		$raw_pool = class_exists( '\WSP_Elementor_Product\Smart_Recommendations' ) && \WSP_Elementor_Product\Smart_Recommendations::is_enabled()
			? \WSP_Elementor_Product\Smart_Recommendations::get_smart_related_ids( $product_id, 48, $upsell_ex )
			: wc_get_related_products( $product_id, 48, $upsell_ex );
		$pool_items = array();
		$seen_pool  = array();

		$add_to_pool = static function ( $item ) use ( &$pool_items, &$seen_pool, $product_id, $upsell_ex, $get_product_numeric_price ): void {
			$raw_id = $item instanceof \WC_Product ? $item->get_id() : (int) $item;
			$tr_id  = Polylang_Compat::translate_post_id( $raw_id );
			if ( $tr_id <= 0 || $tr_id === $product_id || isset( $seen_pool[ $tr_id ] ) || in_array( $tr_id, $upsell_ex, true ) ) {
				return;
			}
			$seen_pool[ $tr_id ] = true;
			$prod                = ( $item instanceof \WC_Product && $item->get_id() === $tr_id ) ? $item : wc_get_product( $tr_id );
			if ( ! ( $prod instanceof \WC_Product ) || ! $prod->is_visible() ) {
				return;
			}
			$pool_items[] = array(
				'id'      => $tr_id,
				'product' => $prod,
				'price'   => $get_product_numeric_price( $prod ),
			);
		};

		foreach ( (array) $raw_pool as $rid ) {
			$add_to_pool( $rid );
		}

		// Supplement from same categories if WooCommerce's random related pool lacks enough price diversity.
		if ( count( $pool_items ) < 24 && function_exists( 'wc_get_products' ) ) {
			$cat_terms = wc_get_product_terms( $product_id, 'product_cat', array( 'fields' => 'slugs' ) );
			if ( ! empty( $cat_terms ) && ! is_wp_error( $cat_terms ) ) {
				$extra_prods = wc_get_products(
					array(
						'limit'      => 36,
						'status'     => 'publish',
						'visibility' => 'catalog',
						'category'   => array_slice( (array) $cat_terms, 0, 3 ),
						'exclude'    => array_merge( array( $product_id ), $upsell_ex ),
						'orderby'    => 'meta_value_num',
						'meta_key'   => '_price',
						'order'      => 'ASC',
						'return'     => 'objects',
					)
				);
				foreach ( (array) $extra_prods as $ep ) {
					$add_to_pool( $ep );
				}
			}
		}

		$used_low_ids = array();

		// Row 1: Lower-Priced Related Products.
		if ( $show_low && ! empty( $pool_items ) ) {
			$low_rule     = (string) ( $settings['related_low_rule'] ?? 'below_current' );
			$low_max      = max( 0.0, (float) ( $settings['related_low_max_price'] ?? 100 ) );
			$low_limit    = max( 1, absint( $settings['related_low_limit'] ?? 8 ) );
			$low_sort     = (string) ( $settings['related_low_sort'] ?? 'price_desc' );
			$low_fallback = 'yes' === ( $settings['related_low_fallback'] ?? '' );
			$low_layout   = (string) ( $settings['related_low_layout'] ?? 'inherit' );
			$low_title    = trim( (string) ( $settings['related_low_title'] ?? '' ) );
			$low_sub      = trim( (string) ( $settings['related_low_subtitle'] ?? '' ) );

			if ( '' === $low_title ) {
				$low_title = __( 'More Affordable Options', 'wsp-elementor-product' );
			}

			$low_candidates = array();
			if ( 'custom_max' === $low_rule ) {
				foreach ( $pool_items as $pi ) {
					if ( $pi['price'] > 0 && $pi['price'] <= $low_max ) {
						$low_candidates[] = $pi;
					}
				}
			} elseif ( 'cheapest_split' === $low_rule ) {
				$sorted_asc     = $sort_tier_items( $pool_items, 'price_asc' );
				$half_cnt       = max( 1, (int) ceil( count( $sorted_asc ) / 2 ) );
				$low_candidates = array_slice( $sorted_asc, 0, $half_cnt );
			} else {
				foreach ( $pool_items as $pi ) {
					if ( $pi['price'] > 0 && $pi['price'] < $current_price ) {
						$low_candidates[] = $pi;
					}
				}
				if ( empty( $low_candidates ) && $low_fallback ) {
					foreach ( $pool_items as $pi ) {
						if ( $pi['price'] <= $current_price ) {
							$low_candidates[] = $pi;
						}
					}
					if ( empty( $low_candidates ) ) {
						$sorted_asc     = $sort_tier_items( $pool_items, 'price_asc' );
						$low_candidates = array_slice( $sorted_asc, 0, $low_limit );
					}
				}
			}

			$low_sorted = array_slice( $sort_tier_items( $low_candidates, $low_sort ), 0, $low_limit );
			$low_cards  = array();
			foreach ( $low_sorted as $li ) {
				$used_low_ids[ $li['id'] ] = true;
				$low_cards[]               = $li['product'];
			}

			if ( ! empty( $low_cards ) ) {
				$sections[] = array(
					'key'         => 'related-low',
					'extra_class' => 'wsp-related-section--low',
					'title'       => $low_title,
					'subtitle'    => $low_sub,
					'layout'      => 'inherit' !== $low_layout ? $low_layout : $global_layout,
					'style'       => $build_row_col_style( $settings, 'related_low' ),
					'cards'       => $low_cards,
				);
			}
		}

		// Row 2: Higher-Priced Related Products.
		if ( $show_high && ! empty( $pool_items ) ) {
			$high_rule     = (string) ( $settings['related_high_rule'] ?? 'above_current' );
			$high_min      = max( 0.0, (float) ( $settings['related_high_min_price'] ?? 100 ) );
			$high_limit    = max( 1, absint( $settings['related_high_limit'] ?? 8 ) );
			$high_sort     = (string) ( $settings['related_high_sort'] ?? 'price_asc' );
			$high_fallback = 'yes' === ( $settings['related_high_fallback'] ?? '' );
			$high_layout   = (string) ( $settings['related_high_layout'] ?? 'inherit' );
			$high_title    = trim( (string) ( $settings['related_high_title'] ?? '' ) );
			$high_sub      = trim( (string) ( $settings['related_high_subtitle'] ?? '' ) );

			if ( '' === $high_title ) {
				$high_title = __( 'Premium & Higher-Tier Picks', 'wsp-elementor-product' );
			}

			$remaining_pool = array();
			foreach ( $pool_items as $pi ) {
				if ( ! isset( $used_low_ids[ $pi['id'] ] ) ) {
					$remaining_pool[] = $pi;
				}
			}

			$high_candidates = array();
			if ( 'custom_min' === $high_rule ) {
				foreach ( $remaining_pool as $pi ) {
					if ( $pi['price'] >= $high_min ) {
						$high_candidates[] = $pi;
					}
				}
			} elseif ( 'expensive_split' === $high_rule ) {
				$sorted_desc     = $sort_tier_items( $remaining_pool, 'price_desc' );
				$half_cnt        = max( 1, (int) ceil( count( $sorted_desc ) / 2 ) );
				$high_candidates = array_slice( $sorted_desc, 0, $half_cnt );
			} else {
				foreach ( $remaining_pool as $pi ) {
					if ( $pi['price'] > $current_price ) {
						$high_candidates[] = $pi;
					}
				}
				if ( empty( $high_candidates ) && $high_fallback && ! empty( $remaining_pool ) ) {
					$sorted_desc     = $sort_tier_items( $remaining_pool, 'price_desc' );
					$high_candidates = array_slice( $sorted_desc, 0, $high_limit );
				}
			}

			$high_sorted = array_slice( $sort_tier_items( $high_candidates, $high_sort ), 0, $high_limit );
			$high_cards  = array();
			foreach ( $high_sorted as $hi ) {
				$high_cards[] = $hi['product'];
			}

			if ( ! empty( $high_cards ) ) {
				$sections[] = array(
					'key'         => 'related-high',
					'extra_class' => 'wsp-related-section--high',
					'title'       => $high_title,
					'subtitle'    => $high_sub,
					'layout'      => 'inherit' !== $high_layout ? $high_layout : $global_layout,
					'style'       => $build_row_col_style( $settings, 'related_high' ),
					'cards'       => $high_cards,
				);
			}
		}
	}
}

if ( empty( $sections ) ) {
	return;
}

foreach ( $sections as $section ) :
	$cards              = $section['cards'];
	$is_carousel        = 'carousel' === $section['layout'];
	$sec_arrows         = $is_carousel && $show_arrows;
	$sec_dots           = $is_carousel && $show_dots;
	$has_header_arrows  = $sec_arrows && in_array( $arrows_pos, array( 'header', 'both' ), true );
	$has_overlay_arrows = $sec_arrows && in_array( $arrows_pos, array( 'overlay', 'both' ), true );
	?>
	<section
		class="wsp-related-section wsp-section-<?php echo esc_attr( $section['key'] ); ?> <?php echo esc_attr( $section['extra_class'] ); ?> <?php echo $is_carousel ? 'wsp-is-carousel' : 'wsp-is-grid'; ?>"
		<?php echo '' !== $section['style'] ? 'style="' . esc_attr( $section['style'] ) . '"' : ''; ?>
		data-loop="<?php echo $loop_enabled ? '1' : '0'; ?>"
		data-autoplay="<?php echo $autoplay_on ? '1' : '0'; ?>"
		data-autoplay-speed="<?php echo esc_attr( (string) $autoplay_ms ); ?>"
		data-show-dots="<?php echo $sec_dots ? '1' : '0'; ?>">

		<div class="wsp-section-header <?php echo $has_header_arrows ? 'has-controls' : ''; ?>">
			<div class="wsp-section-title-wrap">
				<h2 class="wsp-section-title"><?php echo esc_html( $section['title'] ); ?></h2>
				<?php if ( '' !== $section['subtitle'] ) : ?>
					<span class="wsp-section-sub-pill"><?php echo esc_html( $section['subtitle'] ); ?></span>
				<?php endif; ?>
			</div>

			<?php if ( $has_header_arrows ) : ?>
				<div class="wsp-car-header-nav">
					<button type="button" class="wsp-car-arrow wsp-car-prev" aria-label="<?php esc_attr_e( 'Previous products', 'wsp-elementor-product' ); ?>">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
					</button>
					<button type="button" class="wsp-car-arrow wsp-car-next" aria-label="<?php esc_attr_e( 'Next products', 'wsp-elementor-product' ); ?>">
						<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
					</button>
				</div>
			<?php endif; ?>
		</div>

		<div class="<?php echo $is_carousel ? 'wsp-carousel-viewport' : 'wsp-grid-viewport'; ?>">
			<?php if ( $has_overlay_arrows ) : ?>
				<button type="button" class="wsp-car-arrow wsp-car-arrow--overlay wsp-car-prev" aria-label="<?php esc_attr_e( 'Previous products', 'wsp-elementor-product' ); ?>">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
				</button>
				<button type="button" class="wsp-car-arrow wsp-car-arrow--overlay wsp-car-next" aria-label="<?php esc_attr_e( 'Next products', 'wsp-elementor-product' ); ?>">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
				</button>
			<?php endif; ?>

			<div class="<?php echo $is_carousel ? 'wsp-carousel-track' : 'wsp-products-grid'; ?>">
				<?php foreach ( $cards as $card_prod ) : ?>
					<?php
					$card_id      = $card_prod->get_id();
					$card_link    = $card_prod->get_permalink();
					$main_img_id  = $card_prod->get_image_id();
					$gallery_ids  = $card_prod->get_gallery_image_ids();
					$hover_img_id = ! empty( $gallery_ids ) ? (int) $gallery_ids[0] : 0;
					$main_src     = $main_img_id ? wp_get_attachment_image_url( $main_img_id, 'woocommerce_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_thumbnail' );
					$hover_src    = $hover_img_id ? wp_get_attachment_image_url( $hover_img_id, 'woocommerce_thumbnail' ) : '';
					$avg_rating   = (float) $card_prod->get_average_rating();
					$card_cats    = $show_cat ? wc_get_product_terms( $card_id, 'product_cat', array( 'fields' => 'names' ) ) : array();
					$card_cat     = ( ! empty( $card_cats ) && ! is_wp_error( $card_cats ) ) ? $card_cats[0] : '';

					$sale_pct = 0;
					if ( $card_prod->is_on_sale() && ! $card_prod->is_type( 'variable' ) ) {
						$r = (float) $card_prod->get_regular_price();
						$s = (float) $card_prod->get_sale_price();
						if ( $r > 0 && $s > 0 && $s < $r ) {
							$sale_pct = (int) round( ( ( $r - $s ) / $r ) * 100 );
						}
					}

					$is_simple_buyable = $card_prod->is_type( 'simple' ) && $card_prod->is_purchasable() && $card_prod->is_in_stock();
					?>
					<article class="wsp-rel-card">
						<div class="wsp-rel-media">
							<a class="wsp-rel-thumb <?php echo $hover_src ? 'has-hover-img' : ''; ?>" href="<?php echo esc_url( $card_link ); ?>">
								<img class="wsp-rel-img-main" src="<?php echo esc_url( (string) $main_src ); ?>" alt="<?php echo esc_attr( $card_prod->get_name() ); ?>" loading="lazy">
								<?php if ( $hover_src ) : ?>
									<img class="wsp-rel-img-hover" src="<?php echo esc_url( (string) $hover_src ); ?>" alt="" loading="lazy">
								<?php endif; ?>

								<?php if ( ! $card_prod->is_in_stock() ) : ?>
									<span class="wsp-rel-badge is-oos"><?php esc_html_e( 'Out of Stock', 'wsp-elementor-product' ); ?></span>
								<?php elseif ( $card_prod->is_on_sale() ) : ?>
									<span class="wsp-rel-badge is-sale">
										<?php echo $sale_pct > 0 ? esc_html( '-' . $sale_pct . '%' ) : esc_html__( 'Sale', 'wsp-elementor-product' ); ?>
									</span>
								<?php endif; ?>
							</a>

							<?php if ( $show_wishlist ) : ?>
								<button type="button" class="wsp-rel-wish-btn" data-product-id="<?php echo esc_attr( (string) $card_id ); ?>" aria-label="<?php esc_attr_e( 'Add to Wishlist', 'wsp-elementor-product' ); ?>" aria-pressed="false">
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
								</button>
							<?php endif; ?>

							<?php if ( $show_atc ) : ?>
								<div class="wsp-rel-quick-bar">
									<?php if ( $is_simple_buyable ) : ?>
										<button type="button" class="wsp-rel-atc-btn wsp-rel-quick-add" data-product-id="<?php echo esc_attr( (string) $card_id ); ?>">
											<span class="wsp-btn-spinner" aria-hidden="true"></span>
											<svg class="wsp-btn-icon" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
											<span class="wsp-rel-atc-label"><?php echo esc_html( $card_prod->single_add_to_cart_text() ); ?></span>
										</button>
									<?php else : ?>
										<a class="wsp-rel-atc-btn" href="<?php echo esc_url( $card_link ); ?>">
											<span><?php esc_html_e( 'Select Options', 'wsp-elementor-product' ); ?></span>
										</a>
									<?php endif; ?>
								</div>
							<?php endif; ?>
						</div>

						<div class="wsp-rel-body">
							<?php if ( '' !== $card_cat ) : ?>
								<span class="wsp-rel-cat"><?php echo esc_html( $card_cat ); ?></span>
							<?php endif; ?>

							<h3 class="wsp-rel-title">
								<a href="<?php echo esc_url( $card_link ); ?>"><?php echo esc_html( $card_prod->get_name() ); ?></a>
							</h3>

							<?php if ( $show_rating && $avg_rating > 0 ) : ?>
								<div class="wsp-rel-rating">
									<?php echo Plugin::render_svg_stars( $avg_rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</div>
							<?php endif; ?>

							<div class="wsp-rel-price"><?php echo wp_kses_post( $card_prod->get_price_html() ); ?></div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
		</div>

		<?php if ( $sec_dots ) : ?>
			<div class="wsp-car-dots" aria-label="<?php esc_attr_e( 'Carousel pagination', 'wsp-elementor-product' ); ?>"></div>
		<?php endif; ?>
	</section>
	<?php
endforeach;
