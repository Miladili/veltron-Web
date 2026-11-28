<?php
/**
 * Automatic Customer Photos & Videos Showcase Section.
 *
 * Automatically collects and displays every customer-uploaded photo and video
 * from approved product reviews in a luxury interactive showcase with filter pills,
 * carousel controls, and a unified dual-pane lightbox.
 *
 * @var string      $instance_id
 * @var array       $settings
 * @var \WC_Product $product
 * @var array       $reviews_data
 * @var bool        $is_editor
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

$media_items = isset( $reviews_data['media_items'] ) && is_array( $reviews_data['media_items'] ) ? $reviews_data['media_items'] : array();
$total_count = count( $media_items );
$photo_count = 0;
$video_count = 0;

foreach ( $media_items as $item ) {
	if ( 'video' === ( $item['type'] ?? 'image' ) ) {
		++$video_count;
	} else {
		++$photo_count;
	}
}

$heading_text = Plugin::get_label( $settings, 'label_customer_media', __( 'Customer Photos & Videos', 'wsp-elementor-product' ) );
$share_label  = Plugin::get_label( $settings, 'label_share_media', __( 'Share Photo / Video', 'wsp-elementor-product' ) );
$allow_upload = 'yes' === ( $settings['review_allow_media'] ?? 'yes' );
$is_hidden    = ( 0 === $total_count && ! $is_editor );
?>

<section id="<?php echo esc_attr( $instance_id ); ?>-customer-media"
	class="wsp-cmg-section<?php echo 0 === $total_count ? ' is-empty' : ''; ?>"
	data-all-media="<?php echo esc_attr( (string) wp_json_encode( array_values( $media_items ) ) ); ?>"
	<?php echo $is_hidden ? 'hidden' : ''; ?>>

	<div class="wsp-cmg-card">
		<div class="wsp-cmg-header">
			<div class="wsp-cmg-heading-group">
				<span class="wsp-cmg-badge-icon" aria-hidden="true">
					<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="3" y="3" width="18" height="18" rx="3" ry="3"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
				</span>
				<div>
					<div class="wsp-cmg-title-row">
						<h3 class="wsp-cmg-title"><?php echo esc_html( $heading_text ); ?></h3>
						<span class="wsp-cmg-count-pill"><?php echo esc_html( number_format_i18n( $total_count ) ); ?></span>
					</div>
					<p class="wsp-cmg-subtitle"><?php esc_html_e( 'Real photos & videos shared by verified shoppers', 'wsp-elementor-product' ); ?></p>
				</div>
			</div>

			<div class="wsp-cmg-actions">
				<div class="wsp-cmg-filters" role="tablist" aria-label="<?php esc_attr_e( 'Filter customer media', 'wsp-elementor-product' ); ?>" <?php echo ( $photo_count > 0 && $video_count > 0 ) ? '' : 'hidden'; ?>>
					<button type="button" class="wsp-cmg-filter is-active" data-filter="all">
						<span><?php esc_html_e( 'All', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-cmg-fcount" data-count-type="all"><?php echo esc_html( (string) $total_count ); ?></span>
					</button>
					<button type="button" class="wsp-cmg-filter" data-filter="image">
						<span><?php esc_html_e( 'Photos', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-cmg-fcount" data-count-type="image"><?php echo esc_html( (string) $photo_count ); ?></span>
					</button>
					<button type="button" class="wsp-cmg-filter" data-filter="video">
						<span><?php esc_html_e( 'Videos', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-cmg-fcount" data-count-type="video"><?php echo esc_html( (string) $video_count ); ?></span>
					</button>
				</div>

				<?php if ( $allow_upload && comments_open( $product->get_id() ) ) : ?>
					<button type="button" class="wsp-cmg-share-btn" data-wsp-open-review-form>
						<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
						<span><?php echo esc_html( $share_label ); ?></span>
					</button>
				<?php endif; ?>

				<div class="wsp-cmg-nav-btns" <?php echo $total_count <= 1 ? 'hidden' : ''; ?>>
					<button type="button" class="wsp-cmg-nav wsp-cmg-prev" aria-label="<?php esc_attr_e( 'Previous', 'wsp-elementor-product' ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="15 18 9 12 15 6"></polyline></svg>
					</button>
					<button type="button" class="wsp-cmg-nav wsp-cmg-next" aria-label="<?php esc_attr_e( 'Next', 'wsp-elementor-product' ); ?>">
						<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="9 18 15 12 9 6"></polyline></svg>
					</button>
				</div>
			</div>
		</div>

		<?php if ( 0 === $total_count && $is_editor ) : ?>
			<div class="wsp-cmg-editor-placeholder">
				<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="3" ry="3"></rect><circle cx="8.5" cy="8.5" r="1.5"></circle><polyline points="21 15 16 10 5 21"></polyline></svg>
				<span><?php esc_html_e( 'Customer photos & videos submitted in reviews will automatically appear here.', 'wsp-elementor-product' ); ?></span>
			</div>
		<?php endif; ?>

		<div class="wsp-cmg-track" <?php echo 0 === $total_count ? 'hidden' : ''; ?>>
			<?php foreach ( $media_items as $m_item ) : ?>
				<?php
				$is_video = 'video' === ( $m_item['type'] ?? 'image' );
				$m_rating = (float) ( $m_item['rating'] ?? 0 );
				?>
				<button type="button"
					class="wsp-cmg-tile <?php echo $is_video ? 'is-video' : 'is-image'; ?>"
					data-media-id="<?php echo esc_attr( (string) $m_item['id'] ); ?>"
					data-media-type="<?php echo esc_attr( (string) $m_item['type'] ); ?>"
					data-media-json="<?php echo esc_attr( (string) wp_json_encode( $m_item ) ); ?>"
					aria-label="<?php echo esc_attr( sprintf( '%s — %s', (string) $m_item['author'], $is_video ? __( 'Play customer video', 'wsp-elementor-product' ) : __( 'View customer photo', 'wsp-elementor-product' ) ) ); ?>">
					<span class="wsp-cmg-media-box">
						<?php if ( $is_video ) : ?>
							<video class="wsp-cmg-video-thumb" src="<?php echo esc_url( $m_item['url'] . '#t=0.1' ); ?>" muted playsinline preload="metadata"></video>
							<span class="wsp-cmg-video-pill">
								<svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="6 4 20 12 6 20 6 4"></polygon></svg>
								<span><?php esc_html_e( 'Video', 'wsp-elementor-product' ); ?></span>
							</span>
							<span class="wsp-cmg-play-circle" aria-hidden="true">
								<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><polygon points="7 4 21 12 7 20 7 4"></polygon></svg>
							</span>
						<?php else : ?>
							<img class="wsp-cmg-img-thumb" src="<?php echo esc_url( (string) $m_item['thumb'] ); ?>" alt="<?php echo esc_attr( (string) $m_item['alt'] ); ?>" loading="lazy" />
						<?php endif; ?>
						<span class="wsp-cmg-tile-overlay">
							<span class="wsp-cmg-tile-author"><?php echo esc_html( (string) $m_item['author'] ); ?></span>
							<?php if ( $m_rating > 0 ) : ?>
								<span class="wsp-cmg-tile-star">
									<svg width="11" height="11" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
									<?php echo esc_html( number_format_i18n( $m_rating, 0 ) ); ?>
								</span>
							<?php endif; ?>
						</span>
					</span>
				</button>
			<?php endforeach; ?>
		</div>
	</div>
</section>
