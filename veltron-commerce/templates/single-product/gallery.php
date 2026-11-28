<?php
/**
 * Product Interactive Gallery Template.
 *
 * @var string      $instance_id
 * @var array       $settings
 * @var \WC_Product $product
 * @var array       $default_imgs
 * @var string      $video_url
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

$thumbs_pos    = $settings['thumbs_position'] ?? 'bottom';
$show_sale     = 'yes' === ( $settings['show_sale_badge'] ?? 'yes' );
$sale_mode     = $settings['sale_badge_mode'] ?? 'percent';
$show_new      = 'yes' === ( $settings['show_new_badge'] ?? 'yes' );
$new_days      = max( 1, absint( $settings['new_badge_days'] ?? 14 ) );
$show_lightbox = 'yes' === ( $settings['enable_lightbox'] ?? 'yes' );
$blend_studio  = 'yes' === ( $settings['blend_white_bg'] ?? 'yes' );

// Compute discount badge percentage (handles variable & simple products).
$discount_percent = 0;
if ( $show_sale && $product->is_on_sale() ) {
	if ( $product->is_type( 'variable' ) ) {
		/** @var \WC_Product_Variable $product */
		$prices = $product->get_variation_prices( true );
		if ( ! empty( $prices['regular_price'] ) && ! empty( $prices['sale_price'] ) ) {
			foreach ( $prices['regular_price'] as $var_id => $reg ) {
				$reg_f  = (float) $reg;
				$sale_f = isset( $prices['sale_price'][ $var_id ] ) ? (float) $prices['sale_price'][ $var_id ] : $reg_f;
				if ( $reg_f > 0 && $sale_f < $reg_f ) {
					$pct = (int) round( ( ( $reg_f - $sale_f ) / $reg_f ) * 100 );
					if ( $pct > $discount_percent ) {
						$discount_percent = $pct;
					}
				}
			}
		}
	} else {
		$reg_f  = (float) $product->get_regular_price();
		$sale_f = (float) $product->get_sale_price();
		if ( $reg_f > 0 && $sale_f > 0 && $sale_f < $reg_f ) {
			$discount_percent = (int) round( ( ( $reg_f - $sale_f ) / $reg_f ) * 100 );
		}
	}
}

// Check if product is newly published.
$is_new      = false;
$date_create = $product->get_date_created();
if ( $show_new && $date_create ) {
	$days_since = ( time() - $date_create->getTimestamp() ) / DAY_IN_SECONDS;
	$is_new     = $days_since <= $new_days;
}
?>

<div class="wsp-gallery-wrapper wsp-thumbs-<?php echo esc_attr( $thumbs_pos ); ?>">
	<div class="wsp-gallery-stage">
		<div class="wsp-badges">
			<?php if ( ! $product->is_in_stock() ) : ?>
				<span class="wsp-badge wsp-badge--oos"><?php esc_html_e( 'Out of Stock', 'wsp-elementor-product' ); ?></span>
			<?php else : ?>
				<?php if ( $show_sale && $product->is_on_sale() ) : ?>
					<span class="wsp-badge wsp-badge--sale">
						<?php
						if ( 'percent' === $sale_mode && $discount_percent > 0 ) {
							echo esc_html( sprintf( '-%d%%', $discount_percent ) );
						} else {
							esc_html_e( 'Sale!', 'wsp-elementor-product' );
						}
						?>
					</span>
				<?php endif; ?>

				<?php if ( $is_new ) : ?>
					<span class="wsp-badge wsp-badge--new"><?php esc_html_e( 'New', 'wsp-elementor-product' ); ?></span>
				<?php endif; ?>

				<?php if ( $product->is_featured() ) : ?>
					<span class="wsp-badge wsp-badge--featured"><?php esc_html_e( 'Hot', 'wsp-elementor-product' ); ?></span>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<div class="wsp-gallery-tools">
			<?php if ( $show_lightbox ) : ?>
				<button type="button" class="wsp-gal-tool-btn wsp-gal-lightbox-btn" title="<?php esc_attr_e( 'Zoom / Lightbox', 'wsp-elementor-product' ); ?>" aria-label="<?php esc_attr_e( 'Open Lightbox', 'wsp-elementor-product' ); ?>">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line><line x1="11" y1="8" x2="11" y2="14"></line><line x1="8" y1="11" x2="14" y2="11"></line></svg>
				</button>
			<?php endif; ?>

			<?php if ( ! empty( $video_url ) ) : ?>
				<button type="button" class="wsp-gal-tool-btn wsp-gal-video-btn" title="<?php esc_attr_e( 'Watch Product Video', 'wsp-elementor-product' ); ?>" aria-label="<?php esc_attr_e( 'Watch Product Video', 'wsp-elementor-product' ); ?>">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"></polygon></svg>
				</button>
			<?php endif; ?>
		</div>

		<button type="button" class="wsp-gal-reset-btn" hidden>
			<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path></svg>
			<span><?php esc_html_e( 'Main Gallery', 'wsp-elementor-product' ); ?></span>
		</button>

		<div class="wsp-gallery-track">
			<?php foreach ( $default_imgs as $index => $img ) : ?>
				<div class="wsp-gallery-slide <?php echo 0 === $index ? 'is-active' : ''; ?>" data-index="<?php echo esc_attr( (string) $index ); ?>" data-img-id="<?php echo esc_attr( (string) $img['id'] ); ?>">
					<img
						class="skip-lazy no-lazyload"
						src="<?php echo esc_url( $img['large'] ); ?>"
						data-full="<?php echo esc_url( $img['full'] ); ?>"
						<?php if ( ! empty( $img['srcset'] ) ) : ?>
							srcset="<?php echo esc_attr( $img['srcset'] ); ?>"
							sizes="<?php echo esc_attr( $img['sizes'] ); ?>"
						<?php endif; ?>
						alt="<?php echo esc_attr( $img['alt'] ); ?>"
						loading="eager"
						decoding="<?php echo 0 === $index ? 'sync' : 'async'; ?>"
						<?php if ( 0 === $index ) : ?>fetchpriority="high"<?php endif; ?>
						<?php if ( $blend_studio ) : ?>style="mix-blend-mode:multiply;background:transparent;"<?php endif; ?>
					>
				</div>
			<?php endforeach; ?>
		</div>

		<button type="button" class="wsp-gal-nav wsp-gal-prev" aria-label="<?php esc_attr_e( 'Previous image', 'wsp-elementor-product' ); ?>" <?php echo count( $default_imgs ) <= 1 ? 'hidden' : ''; ?>>
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
		</button>
		<button type="button" class="wsp-gal-nav wsp-gal-next" aria-label="<?php esc_attr_e( 'Next image', 'wsp-elementor-product' ); ?>" <?php echo count( $default_imgs ) <= 1 ? 'hidden' : ''; ?>>
			<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
		</button>

		<div class="wsp-gal-counter" <?php echo count( $default_imgs ) <= 1 ? 'hidden' : ''; ?>>
			1 / <?php echo esc_html( (string) count( $default_imgs ) ); ?>
		</div>
	</div>

	<?php if ( 'none' !== $thumbs_pos ) : ?>
		<div class="wsp-gallery-thumbs" <?php echo count( $default_imgs ) <= 1 ? 'hidden' : ''; ?>>
			<?php foreach ( $default_imgs as $index => $img ) : ?>
				<button type="button" class="wsp-thumb-item <?php echo 0 === $index ? 'is-active' : ''; ?>" data-index="<?php echo esc_attr( (string) $index ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Product image %d', 'wsp-elementor-product' ), $index + 1 ) ); ?>">
					<img class="skip-lazy no-lazyload" src="<?php echo esc_url( $img['thumb'] ); ?>" alt="<?php echo esc_attr( $img['alt'] ); ?>" <?php if ( $blend_studio ) : ?>style="mix-blend-mode:multiply;background:transparent;"<?php endif; ?>>
				</button>
			<?php endforeach; ?>
		</div>
	<?php endif; ?>
</div>
<?php
$notice_below_gallery = Plugin::render_info_notice(
	(string) ( $settings['notice_below_gallery'] ?? '' ),
	array(
		'style' => (string) ( $settings['info_notice_style'] ?? 'pill' ),
		'icon'  => (string) ( $settings['notice_below_gallery_icon'] ?? 'info' ),
		'class' => 'wsp-notice-slot wsp-notice-below-gallery',
	)
);
if ( '' !== $notice_below_gallery ) {
	echo $notice_below_gallery; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
