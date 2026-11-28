<?php
/**
 * Full WooCommerce Single Product Main Template.
 *
 * @var string      $widget_id
 * @var array       $settings
 * @var \WC_Product $product
 * @var bool        $is_editor
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Admin_Hub;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Polylang_Compat;
use WSP_Elementor_Product\Woodmart_Compat;

defined( 'ABSPATH' ) || exit;

if ( class_exists( Admin_Hub::class ) ) {
	$settings = Admin_Hub::apply_global_product_settings( is_array( $settings ) ? $settings : array() );
}
if ( ! $is_editor && function_exists( 'is_product' ) && is_product() && class_exists( Woodmart_Compat::class ) ) {
	Woodmart_Compat::suppress_takeover_sidebar_chrome( 'single_product' );
}

$product_id   = $product->get_id();
$default_imgs = Woodmart_Compat::get_default_gallery_images( $product );
$first_img    = ! empty( $default_imgs ) ? $default_imgs[0] : null;
$video_url    = '';
if ( 'yes' === ( $settings['show_video_button'] ?? 'yes' ) ) {
	$video_url = ! empty( $settings['custom_video_url'] ) ? esc_url_raw( (string) $settings['custom_video_url'] ) : Woodmart_Compat::get_product_video_url( $product );
}

$gallery_payload = array(
	'defaultGallery'     => $default_imgs,
	'variationGalleries' => array(),
	'variationsMap'      => array(),
);

$auto_select_var   = 'yes' === ( $settings['auto_select_first_variation'] ?? 'yes' );
$initial_variation = null;
$preselected_attrs = array();

if ( $product->is_type( 'variable' ) ) {
	/** @var \WC_Product_Variable $product */
	$var_payload                         = Woodmart_Compat::get_variations_gallery_payload( $product );
	$gallery_payload['variationGalleries'] = $var_payload['variationGalleries'];
	$gallery_payload['variationsMap']      = $var_payload['variationsMap'];

	$initial_selection = Woodmart_Compat::get_initial_variation_selection( $product, $auto_select_var );
	$initial_variation = $initial_selection['variation'];
	$preselected_attrs = $initial_selection['attributes'];
}

// Size guide data (WoodMart or Custom).
$size_guide_data = null;
if ( 'yes' === ( $settings['show_size_guide'] ?? 'yes' ) ) {
	$sg_source = $settings['size_guide_source'] ?? 'auto_woodmart';
	if ( 'auto_woodmart' === $sg_source ) {
		$size_guide_data = Woodmart_Compat::get_woodmart_size_guide( $product );
	}
	if ( ! $size_guide_data && ! empty( $settings['size_guide_content'] ) ) {
		$size_guide_data = array(
			'title' => Plugin::get_label( $settings, 'label_size_guide', __( 'Size Guide', 'wsp-elementor-product' ) ),
			'html'  => wp_kses_post( $settings['size_guide_content'] ),
		);
	}
}

$prev_next_style = $settings['prev_next_style'] ?? 'compact_hover';
$rel_card_ratio  = $settings['related_card_ratio'] ?? '1-1';

$wrapper_classes = array(
	'wsp-product-page',
	'wsp-preset-' . ( $settings['design_preset'] ?? 'classic' ),
	'wsp-gallery-pos-' . ( $settings['gallery_position'] ?? 'start' ),
	'wsp-thumbs-pos-' . ( $settings['thumbs_position'] ?? 'bottom' ),
	'wsp-ratio-' . ( $settings['gallery_aspect_ratio'] ?? '1-1' ),
	'wsp-swatch-layout-' . ( $settings['swatch_layout'] ?? 'stacked' ),
	'wsp-prevnext-' . $prev_next_style,
	'wsp-rel-ratio-' . $rel_card_ratio,
);

if ( 'yes' === ( $settings['blend_white_bg'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-blend-studio';
}
if ( 'yes' === ( $settings['sticky_gallery'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-sticky-gallery';
}
if ( 'yes' === ( $settings['enable_zoom'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-zoom-enabled';
}
if ( 'yes' === ( $settings['swatch_active_checkmark'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-swatch-checkmark';
}
if ( 'yes' === ( $settings['mark_out_of_stock_swatches'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-swatch-mark-oos';
}
if ( 'yes' === ( $settings['enable_ajax_atc'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-ajax-atc-enabled';
}
if ( 'yes' === ( $settings['open_side_cart_on_atc'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-open-side-cart';
}
if ( 'yes' === ( $settings['enable_variation_gallery_swap'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-variation-swap';
}
if ( 'yes' === ( $settings['instant_attribute_image_preview'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-instant-preview';
}
if ( 'yes' === ( $settings['enhance_fallback_selects'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-fallback-swatches';
}
if ( 'yes' === ( $settings['hide_geolocation_notices'] ?? 'yes' ) ) {
	$wrapper_classes[] = 'wsp-hide-geo-notices';
}
if ( is_rtl() ) {
	$wrapper_classes[] = 'wsp-is-rtl';
}

$instance_id = 'wsp-' . sanitize_html_class( $widget_id ) . '-' . $product_id;

$reviews_data = Plugin::get_product_reviews_data( $product );

$show_customer_media = 'yes' === ( $settings['show_customer_media_gallery'] ?? 'yes' );
$customer_media_pos  = (string) ( $settings['customer_media_position'] ?? 'above_tabs' );
$global_inline_style = class_exists( Admin_Hub::class ) ? Admin_Hub::get_global_inline_style_attr() : '';
if ( '' !== $global_inline_style ) {
	echo '<style>:where(#' . esc_attr( $instance_id ) . '){' . str_replace( array( '<', '>' ), '', wp_strip_all_tags( $global_inline_style ) ) . '}</style>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
?>

<div id="<?php echo esc_attr( $instance_id ); ?>"
	class="<?php echo esc_attr( implode( ' ', $wrapper_classes ) ); ?>"
	data-product-id="<?php echo esc_attr( (string) $product_id ); ?>"
	data-product-type="<?php echo esc_attr( $product->get_type() ); ?>"
	data-wsp-gallery="<?php echo esc_attr( wp_json_encode( $gallery_payload ) ); ?>">

	<?php if ( 'yes' === ( $settings['show_breadcrumbs'] ?? 'yes' ) || 'yes' === ( $settings['show_prev_next'] ?? 'yes' ) ) : ?>
		<?php
		$terms      = wc_get_product_terms( $product_id, 'product_cat', array( 'orderby' => 'parent', 'order' => 'DESC' ) );
		$main_term  = ( ! empty( $terms ) && ! is_wp_error( $terms ) ) ? $terms[0] : null;
		$shop_id    = Polylang_Compat::translate_post_id( (int) wc_get_page_id( 'shop' ) );
		$back_url   = ( $main_term && ! is_wp_error( get_term_link( $main_term ) ) ) ? get_term_link( $main_term ) : ( $shop_id > 0 ? get_permalink( $shop_id ) : Polylang_Compat::home_url() );
		$back_label = $main_term ? $main_term->name : __( 'Shop', 'wsp-elementor-product' );
		?>
		<div class="wsp-topbar">
			<?php if ( 'yes' === ( $settings['show_breadcrumbs'] ?? 'yes' ) ) : ?>
				<?php
				$bc_chevron = '<span class="wsp-bc-sep" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg></span>';
				?>
				<nav class="wsp-breadcrumbs" aria-label="<?php esc_attr_e( 'Breadcrumb', 'wsp-elementor-product' ); ?>">
					<a class="wsp-bc-home" href="<?php echo esc_url( Polylang_Compat::home_url() ); ?>">
						<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
						<span><?php esc_html_e( 'Home', 'wsp-elementor-product' ); ?></span>
					</a>
					<?php
					if ( $shop_id > 0 ) {
						echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
						echo '<a href="' . esc_url( get_permalink( $shop_id ) ) . '">' . esc_html( Polylang_Compat::translate_ui_text( (string) get_the_title( $shop_id ) ) ) . '</a>';
					}
					if ( $main_term ) {
						$ancestors = array_reverse( get_ancestors( $main_term->term_id, 'product_cat' ) );
						foreach ( $ancestors as $ancestor_id ) {
							$anc_term = get_term( $ancestor_id, 'product_cat' );
							if ( $anc_term && ! is_wp_error( $anc_term ) ) {
								$anc_link = get_term_link( $anc_term );
								if ( ! is_wp_error( $anc_link ) ) {
									echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									echo '<a href="' . esc_url( $anc_link ) . '">' . esc_html( $anc_term->name ) . '</a>';
								}
							}
						}
						$term_link = get_term_link( $main_term );
						if ( ! is_wp_error( $term_link ) ) {
							echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							echo '<a href="' . esc_url( $term_link ) . '">' . esc_html( $main_term->name ) . '</a>';
						}
					}
					echo $bc_chevron; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '<span class="wsp-bc-current">' . esc_html( $product->get_name() ) . '</span>';
					?>
				</nav>
			<?php endif; ?>

			<?php if ( 'yes' === ( $settings['show_prev_next'] ?? 'yes' ) ) : ?>
				<?php
				$prev_post = Polylang_Compat::get_adjacent_product( $product_id, true );
				$next_post = Polylang_Compat::get_adjacent_product( $product_id, false );
				$prev_prod = $prev_post ? wc_get_product( $prev_post->ID ) : null;
				$next_prod = $next_post ? wc_get_product( $next_post->ID ) : null;
				?>
				<?php if ( $prev_prod instanceof \WC_Product || $next_prod instanceof \WC_Product ) : ?>
					<nav class="wsp-prev-next" aria-label="<?php esc_attr_e( 'Product navigation', 'wsp-elementor-product' ); ?>">
						<?php if ( $prev_prod instanceof \WC_Product ) : ?>
							<?php
							$p_thumb = $prev_prod->get_image_id() ? wp_get_attachment_image_url( $prev_prod->get_image_id(), 'woocommerce_gallery_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );
							?>
							<div class="wsp-nav-slot wsp-nav-slot--prev">
								<a class="wsp-nav-product wsp-nav-prev" href="<?php echo esc_url( $prev_prod->get_permalink() ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Previous: %s', 'wsp-elementor-product' ), $prev_prod->get_name() ) ); ?>">
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
									<?php if ( 'inline_cards' === $prev_next_style ) : ?>
										<img class="wsp-nav-mini-img" src="<?php echo esc_url( (string) $p_thumb ); ?>" alt="">
										<span class="wsp-nav-mini-title"><?php echo esc_html( $prev_prod->get_name() ); ?></span>
									<?php elseif ( 'compact_hover' === $prev_next_style ) : ?>
										<span class="wsp-nav-pill-label"><?php esc_html_e( 'Prev', 'wsp-elementor-product' ); ?></span>
									<?php endif; ?>
								</a>
								<?php if ( 'compact_hover' === $prev_next_style ) : ?>
									<a class="wsp-nav-popover" href="<?php echo esc_url( $prev_prod->get_permalink() ); ?>" tabindex="-1">
										<span class="wsp-nav-pop-thumb"><img src="<?php echo esc_url( (string) $p_thumb ); ?>" alt=""></span>
										<span class="wsp-nav-pop-info">
											<span class="wsp-nav-pop-title"><?php echo esc_html( $prev_prod->get_name() ); ?></span>
											<span class="wsp-nav-pop-price"><?php echo wp_kses_post( $prev_prod->get_price_html() ); ?></span>
										</span>
									</a>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ( 'compact_hover' === $prev_next_style ) : ?>
							<a class="wsp-nav-grid-link" href="<?php echo esc_url( (string) $back_url ); ?>" title="<?php echo esc_attr( $back_label ); ?>" aria-label="<?php echo esc_attr( $back_label ); ?>">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="3" width="7" height="7" rx="1"></rect><rect x="14" y="14" width="7" height="7" rx="1"></rect><rect x="3" y="14" width="7" height="7" rx="1"></rect></svg>
							</a>
						<?php endif; ?>

						<?php if ( $next_prod instanceof \WC_Product ) : ?>
							<?php
							$n_thumb = $next_prod->get_image_id() ? wp_get_attachment_image_url( $next_prod->get_image_id(), 'woocommerce_gallery_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_gallery_thumbnail' );
							?>
							<div class="wsp-nav-slot wsp-nav-slot--next">
								<a class="wsp-nav-product wsp-nav-next" href="<?php echo esc_url( $next_prod->get_permalink() ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Next: %s', 'wsp-elementor-product' ), $next_prod->get_name() ) ); ?>">
									<?php if ( 'inline_cards' === $prev_next_style ) : ?>
										<span class="wsp-nav-mini-title"><?php echo esc_html( $next_prod->get_name() ); ?></span>
										<img class="wsp-nav-mini-img" src="<?php echo esc_url( (string) $n_thumb ); ?>" alt="">
									<?php elseif ( 'compact_hover' === $prev_next_style ) : ?>
										<span class="wsp-nav-pill-label"><?php esc_html_e( 'Next', 'wsp-elementor-product' ); ?></span>
									<?php endif; ?>
									<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
								</a>
								<?php if ( 'compact_hover' === $prev_next_style ) : ?>
									<a class="wsp-nav-popover" href="<?php echo esc_url( $next_prod->get_permalink() ); ?>" tabindex="-1">
										<span class="wsp-nav-pop-thumb"><img src="<?php echo esc_url( (string) $n_thumb ); ?>" alt=""></span>
										<span class="wsp-nav-pop-info">
											<span class="wsp-nav-pop-title"><?php echo esc_html( $next_prod->get_name() ); ?></span>
											<span class="wsp-nav-pop-price"><?php echo wp_kses_post( $next_prod->get_price_html() ); ?></span>
										</span>
									</a>
								<?php endif; ?>
							</div>
						<?php endif; ?>
					</nav>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php if ( ! $is_editor && 'yes' !== ( $settings['hide_geolocation_notices'] ?? 'yes' ) && function_exists( 'wc_print_notices' ) ) : ?>
		<div class="wsp-wc-notices">
			<?php wc_print_notices(); ?>
		</div>
	<?php endif; ?>

	<div class="wsp-ajax-notice" role="status" aria-live="polite" hidden></div>

	<div class="wsp-hero-grid">
		<div class="wsp-gallery-col">
			<?php
			Plugin::load_template(
				'single-product/gallery.php',
				array(
					'instance_id'  => $instance_id,
					'settings'     => $settings,
					'product'      => $product,
					'default_imgs' => $default_imgs,
					'video_url'    => $video_url,
				)
			);
			?>
		</div>

		<div class="wsp-summary-col">
			<?php
			Plugin::load_template(
				'single-product/summary.php',
				array(
					'instance_id'       => $instance_id,
					'settings'          => $settings,
					'product'           => $product,
					'size_guide_data'   => $size_guide_data,
					'initial_variation' => $initial_variation,
					'preselected_attrs' => $preselected_attrs,
					'reviews_data'      => $reviews_data,
					'is_editor'         => $is_editor,
				)
			);
			?>
		</div>

		<?php if ( 'yes' === ( $settings['show_trust_badges'] ?? 'yes' ) && ! empty( $settings['trust_badges'] ) ) : ?>
			<div class="wsp-trust-col">
				<div class="wsp-trust-strip">
					<?php foreach ( $settings['trust_badges'] as $badge ) : ?>
						<?php $icon_type = $badge['icon_type'] ?? 'shield'; ?>
						<div class="wsp-trust-item">
							<span class="wsp-trust-icon" aria-hidden="true">
								<?php if ( 'truck' === $icon_type ) : ?>
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
								<?php elseif ( 'refresh' === $icon_type ) : ?>
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
								<?php elseif ( 'card' === $icon_type ) : ?>
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
								<?php elseif ( 'support' === $icon_type ) : ?>
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path></svg>
								<?php else : ?>
									<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>
								<?php endif; ?>
							</span>
							<div class="wsp-trust-copy">
								<?php if ( ! empty( $badge['title'] ) ) : ?>
									<div class="wsp-trust-title"><?php echo esc_html( Polylang_Compat::translate_ui_text( (string) $badge['title'] ) ); ?></div>
								<?php endif; ?>
								<?php if ( ! empty( $badge['subtitle'] ) ) : ?>
									<div class="wsp-trust-sub"><?php echo esc_html( Polylang_Compat::translate_ui_text( (string) $badge['subtitle'] ) ); ?></div>
								<?php endif; ?>
							</div>
						</div>
					<?php endforeach; ?>
				</div>
			</div>
		<?php endif; ?>
	</div>

	<?php
	if ( $show_customer_media && 'above_tabs' === $customer_media_pos ) {
		Plugin::load_template(
			'single-product/customer-media-gallery.php',
			array(
				'instance_id'  => $instance_id,
				'settings'     => $settings,
				'product'      => $product,
				'reviews_data' => $reviews_data,
				'is_editor'    => $is_editor,
			)
		);
	}
	?>

	<?php if ( 'yes' === ( $settings['show_tabs'] ?? 'yes' ) ) : ?>
		<?php
		Plugin::load_template(
			'single-product/tabs.php',
			array(
				'instance_id'  => $instance_id,
				'settings'     => $settings,
				'product'      => $product,
				'reviews_data' => $reviews_data,
				'is_editor'    => $is_editor,
			)
		);
		?>
	<?php endif; ?>

	<?php
	if ( $show_customer_media && 'below_tabs' === $customer_media_pos ) {
		Plugin::load_template(
			'single-product/customer-media-gallery.php',
			array(
				'instance_id'  => $instance_id,
				'settings'     => $settings,
				'product'      => $product,
				'reviews_data' => $reviews_data,
				'is_editor'    => $is_editor,
			)
		);
	}
	?>

	<?php
	Plugin::load_template(
		'single-product/related-upsells.php',
		array(
			'settings' => $settings,
			'product'  => $product,
		)
	);
	?>

	<?php if ( 'yes' === ( $settings['show_sticky_atc'] ?? 'yes' ) && $product->is_purchasable() ) : ?>
		<?php
		$sticky_thumb_url = $first_img ? $first_img['thumb'] : '';
		$sticky_price     = $product->get_price_html();
		$sticky_var_label = $product->is_type( 'variable' )
			? __( 'Choose variation options', 'wsp-elementor-product' )
			: ( wc_get_stock_html( $product ) ? wp_strip_all_tags( wc_get_stock_html( $product ) ) : '' );

		if ( $initial_variation instanceof \WC_Product_Variation ) {
			if ( $initial_variation->get_image_id() ) {
				$v_thumb = wp_get_attachment_image_url( $initial_variation->get_image_id(), 'woocommerce_gallery_thumbnail' );
				if ( $v_thumb ) {
					$sticky_thumb_url = (string) $v_thumb;
				}
			}
			$v_price_html = $initial_variation->get_price_html();
			if ( '' !== $v_price_html ) {
				$sticky_price = $v_price_html;
			}
			if ( ! empty( $preselected_attrs ) ) {
				$lbl_parts = array();
				foreach ( $preselected_attrs as $a_name => $a_val ) {
					if ( '' === $a_val ) {
						continue;
					}
					$opt_label = $a_val;
					if ( taxonomy_exists( $a_name ) ) {
						$term_obj = get_term_by( 'slug', $a_val, $a_name );
						if ( $term_obj instanceof \WP_Term ) {
							$opt_label = $term_obj->name;
						}
					}
					$lbl_parts[] = wc_attribute_label( $a_name, $product ) . ': ' . $opt_label;
				}
				if ( ! empty( $lbl_parts ) ) {
					$sticky_var_label = implode( ' • ', $lbl_parts );
				}
			}
		}
		?>
		<div class="wsp-sticky-atc" aria-hidden="true">
			<div class="wsp-sticky-atc-inner">
				<div class="wsp-sticky-product">
					<?php if ( '' !== $sticky_thumb_url ) : ?>
						<img class="wsp-sticky-thumb" src="<?php echo esc_url( $sticky_thumb_url ); ?>" alt="<?php echo esc_attr( $product->get_name() ); ?>">
					<?php endif; ?>
					<div class="wsp-sticky-info">
						<div class="wsp-sticky-title"><?php echo esc_html( $product->get_name() ); ?></div>
						<div class="wsp-sticky-variant" data-default-label="<?php esc_attr_e( 'Select options', 'wsp-elementor-product' ); ?>">
							<?php echo esc_html( $sticky_var_label ); ?>
						</div>
					</div>
				</div>
				<div class="wsp-sticky-actions">
					<div class="wsp-sticky-price"><?php echo wp_kses_post( $sticky_price ); ?></div>
					<button type="button" class="wsp-sticky-atc-btn">
						<span class="wsp-btn-spinner" aria-hidden="true"></span>
						<span class="wsp-btn-text">
							<?php
							echo esc_html(
								Plugin::get_label(
									$settings,
									'label_add_to_cart',
									$product->single_add_to_cart_text()
								)
							);
							?>
						</span>
					</button>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( 'yes' === ( $settings['enable_lightbox'] ?? 'yes' ) ) : ?>
		<div class="wsp-modal wsp-lightbox-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Product Image Lightbox', 'wsp-elementor-product' ); ?>" hidden>
			<div class="wsp-modal-backdrop" data-wsp-close></div>
			<div class="wsp-lightbox-dialog">
				<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
				</button>
				<button type="button" class="wsp-lb-nav wsp-lb-prev" aria-label="<?php esc_attr_e( 'Previous', 'wsp-elementor-product' ); ?>">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
				</button>
				<div class="wsp-lb-media">
					<img src="" alt="">
				</div>
				<button type="button" class="wsp-lb-nav wsp-lb-next" aria-label="<?php esc_attr_e( 'Next', 'wsp-elementor-product' ); ?>">
					<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
				</button>
				<div class="wsp-lb-counter">1 / 1</div>
			</div>
		</div>
	<?php endif; ?>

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
				<div class="wsp-modal-body">
					<?php echo wp_kses_post( $size_guide_data['html'] ); ?>
				</div>
			</div>
		</div>
	<?php endif; ?>

	<?php if ( ! empty( $video_url ) ) : ?>
		<div class="wsp-modal wsp-video-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Product Video', 'wsp-elementor-product' ); ?>" hidden data-video-url="<?php echo esc_attr( $video_url ); ?>">
			<div class="wsp-modal-backdrop" data-wsp-close></div>
			<div class="wsp-modal-card wsp-modal-card--video">
				<div class="wsp-modal-header">
					<h3 class="wsp-modal-title"><?php esc_html_e( 'Product Video', 'wsp-elementor-product' ); ?></h3>
					<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
						<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
					</button>
				</div>
				<div class="wsp-modal-body wsp-video-container"></div>
			</div>
		</div>
	<?php endif; ?>

	<div class="wsp-modal wsp-rev-lightbox" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Customer Media Viewer', 'wsp-elementor-product' ); ?>" hidden>
		<div class="wsp-modal-backdrop" data-wsp-close></div>
		<div class="wsp-rlb-dialog">
			<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
				<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
			</button>
			<div class="wsp-rlb-stage">
				<button type="button" class="wsp-rlb-nav wsp-rlb-prev" aria-label="<?php esc_attr_e( 'Previous', 'wsp-elementor-product' ); ?>">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
				</button>
				<div class="wsp-rlb-media-slot"></div>
				<button type="button" class="wsp-rlb-nav wsp-rlb-next" aria-label="<?php esc_attr_e( 'Next', 'wsp-elementor-product' ); ?>">
					<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
				</button>
				<div class="wsp-rlb-counter">1 / 1</div>
			</div>
			<div class="wsp-rlb-sidebar">
				<div class="wsp-rlb-user">
					<img class="wsp-rlb-avatar" src="" alt="" hidden />
					<div>
						<div class="wsp-rlb-author-line">
							<strong class="wsp-rlb-author"></strong>
							<span class="wsp-verified-badge wsp-rlb-verified" hidden>
								<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
								<?php esc_html_e( 'Verified Buyer', 'wsp-elementor-product' ); ?>
							</span>
						</div>
						<div class="wsp-rlb-meta">
							<span class="wsp-rlb-stars"></span>
							<span class="wsp-rlb-date"></span>
						</div>
					</div>
				</div>
				<div class="wsp-rlb-excerpt"></div>
			</div>
		</div>
	</div>
</div>
