<?php
/**
 * Product Details Compact Architectural Tabs / Side Rail / Accordion / Stacked Template.
 *
 * Designed for ultra-clean vertical efficiency: slim underline/side tabs, smart long-description
 * collapse fold, Swiss-watch architectural specs grid, and compact toggleable review drawer.
 *
 * @var string      $instance_id
 * @var array       $settings
 * @var \WC_Product $product
 * @var bool        $is_editor
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Polylang_Compat;

defined( 'ABSPATH' ) || exit;

$layout_mode        = $settings['tabs_layout'] ?? 'tabs';
$mobile_accordion   = 'yes' === ( $settings['mobile_accordion'] ?? 'yes' );
$collapse_desc      = 'yes' === ( $settings['enable_desc_collapse'] ?? 'yes' );
$collapse_rev_form  = 'yes' === ( $settings['reviews_form_collapsed'] ?? 'yes' );
$show_desc          = 'yes' === ( $settings['show_desc_tab'] ?? 'yes' );
$show_specs         = 'yes' === ( $settings['show_specs_tab'] ?? 'yes' );
$show_reviews       = 'yes' === ( $settings['show_reviews_tab'] ?? 'yes' );
$show_extra         = 'yes' === ( $settings['show_extra_tab'] ?? '' );
$allow_review_media = 'yes' === ( $settings['review_allow_media'] ?? 'yes' );
$show_review_emoji  = 'yes' === ( $settings['review_show_emoji'] ?? 'yes' );

$product_id   = $product->get_id();
$description  = $product->get_description();
$list_sep     = Plugin::list_sep();
$product_tabs = array();

// 1. Description Tab
if ( $show_desc && '' !== trim( (string) $description ) ) {
	$product_tabs['description'] = array(
		'title' => __( 'Description', 'wsp-elementor-product' ),
		'count' => null,
	);
}

// 2. Specifications Tab
$spec_rows = array();
if ( $show_specs ) {
	if ( $product->has_weight() ) {
		$spec_rows[] = array(
			'label' => __( 'Weight', 'wsp-elementor-product' ),
			'value' => wc_format_weight( $product->get_weight() ),
		);
	}
	if ( $product->has_dimensions() ) {
		$spec_rows[] = array(
			'label' => __( 'Dimensions', 'wsp-elementor-product' ),
			'value' => wc_format_dimensions( $product->get_dimensions( false ) ),
		);
	}
	foreach ( $product->get_attributes() as $attr ) {
		if ( ! $attr instanceof \WC_Product_Attribute || ! $attr->get_visible() ) {
			continue;
		}
		$values = array();
		if ( $attr->is_taxonomy() ) {
			$terms = wc_get_product_terms( $product_id, $attr->get_name(), array( 'fields' => 'all' ) );
			if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
				foreach ( $terms as $term ) {
					$values[] = esc_html( $term->name );
				}
			}
		} else {
			foreach ( (array) $attr->get_options() as $opt ) {
				$values[] = esc_html( (string) $opt );
			}
		}
		if ( ! empty( $values ) ) {
			$spec_rows[] = array(
				'label' => wc_attribute_label( $attr->get_name(), $product ),
				'value' => implode( $list_sep, $values ),
			);
		}
	}

	if ( ! empty( $spec_rows ) ) {
		$product_tabs['additional_information'] = array(
			'title' => __( 'Specifications', 'wsp-elementor-product' ),
			'count' => count( $spec_rows ),
		);
	}
}

// 3. Reviews Tab
$reviews_enabled = ( 'no' !== get_option( 'woocommerce_enable_reviews', 'yes' ) );
$reviews_data    = $show_reviews
	? ( ( isset( $reviews_data ) && is_array( $reviews_data ) ) ? $reviews_data : Plugin::get_product_reviews_data( $product ) )
	: array();
$visible_reviews = (int) ( $reviews_data['visible_total'] ?? 0 );
$rev_count       = (int) ( $reviews_data['review_count'] ?? 0 );
if ( $show_reviews && ( ( $reviews_enabled && comments_open( $product_id ) ) || $visible_reviews > 0 || $rev_count > 0 ) ) {
	$product_tabs['reviews'] = array(
		'title' => __( 'Reviews', 'wsp-elementor-product' ),
		'count' => $rev_count > 0 ? $rev_count : $visible_reviews,
	);
}

// 4. Optional Extra Custom Tab
if ( $show_extra && ( ! empty( $settings['extra_tab_title'] ) || ! empty( $settings['extra_tab_content'] ) ) ) {
	$raw_extra_title                = ! empty( $settings['extra_tab_title'] ) ? (string) $settings['extra_tab_title'] : __( 'Shipping & Care', 'wsp-elementor-product' );
	$product_tabs['wsp_custom_tab'] = array(
		'title' => Polylang_Compat::translate_ui_text( $raw_extra_title ),
		'count' => null,
	);
}

if ( empty( $product_tabs ) ) {
	return;
}

$container_classes = array(
	'wsp-tabs-section',
	'wsp-tabs-mode-' . $layout_mode,
);
if ( in_array( $layout_mode, array( 'tabs', 'side_tabs', 'pills' ), true ) && $mobile_accordion ) {
	$container_classes[] = 'wsp-mobile-accordion';
}

$tab_keys = array_keys( $product_tabs );
$first_k  = reset( $tab_keys );
$has_nav  = in_array( $layout_mode, array( 'tabs', 'side_tabs', 'pills' ), true );
?>

<section id="<?php echo esc_attr( $instance_id ); ?>-details" class="<?php echo esc_attr( implode( ' ', $container_classes ) ); ?>">
	<div class="wsp-tabs-container">
		<?php if ( $has_nav ) : ?>
			<div class="wsp-tabs-nav" role="tablist">
				<?php foreach ( $product_tabs as $key => $tab ) : ?>
					<?php $is_first = ( $key === $first_k ); ?>
					<button
						type="button"
						class="wsp-tab-btn <?php echo $is_first ? 'is-active' : ''; ?>"
						role="tab"
						id="<?php echo esc_attr( $instance_id . '-tab-' . $key ); ?>"
						aria-controls="<?php echo esc_attr( $instance_id . '-panel-' . $key ); ?>"
						aria-selected="<?php echo $is_first ? 'true' : 'false'; ?>"
						data-tab="<?php echo esc_attr( $key ); ?>">
						<span><?php echo esc_html( $tab['title'] ); ?></span>
						<?php if ( null !== $tab['count'] ) : ?>
							<span class="wsp-tab-count"><?php echo esc_html( (string) $tab['count'] ); ?></span>
						<?php endif; ?>
					</button>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<div class="wsp-tabs-panels">
			<?php foreach ( $product_tabs as $key => $tab ) : ?>
				<?php
				$is_first = ( $key === $first_k );
				$is_open  = ( 'stacked' === $layout_mode ) || $is_first;
				$panel_id = $instance_id . '-panel-' . $key;
				$anchor   = ( 'reviews' === $key ) ? $instance_id . '-reviews' : $panel_id;
				?>
				<div class="wsp-tab-item <?php echo $is_open ? 'is-open' : ''; ?>" data-tab="<?php echo esc_attr( $key ); ?>" id="<?php echo esc_attr( $anchor ); ?>">
					<?php if ( 'stacked' === $layout_mode ) : ?>
						<h3 class="wsp-stacked-heading">
							<span><?php echo esc_html( $tab['title'] ); ?></span>
							<?php if ( null !== $tab['count'] ) : ?>
								<span class="wsp-tab-count"><?php echo esc_html( (string) $tab['count'] ); ?></span>
							<?php endif; ?>
						</h3>
					<?php else : ?>
						<button
							type="button"
							class="wsp-accordion-trigger <?php echo $is_open ? 'is-open' : ''; ?>"
							aria-expanded="<?php echo $is_open ? 'true' : 'false'; ?>"
							aria-controls="<?php echo esc_attr( $panel_id ); ?>"
							data-tab="<?php echo esc_attr( $key ); ?>">
							<span class="wsp-acc-label">
								<span><?php echo esc_html( $tab['title'] ); ?></span>
								<?php if ( null !== $tab['count'] ) : ?>
									<span class="wsp-tab-count"><?php echo esc_html( (string) $tab['count'] ); ?></span>
								<?php endif; ?>
							</span>
							<span class="wsp-acc-chevron-wrap" aria-hidden="true">
								<svg class="wsp-acc-chevron" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
							</span>
						</button>
					<?php endif; ?>

					<div
						id="<?php echo esc_attr( $panel_id ); ?>"
						class="wsp-tab-panel <?php echo 'reviews' === $key ? 'wsp-tab-panel--reviews' : ''; ?>"
						role="tabpanel"
						<?php echo $is_open ? '' : 'hidden'; ?>>

						<?php if ( 'description' === $key ) : ?>
							<div class="wsp-description-content <?php echo $collapse_desc ? 'wsp-desc-collapsible' : ''; ?>">
								<div class="wsp-desc-inner">
									<?php echo wp_kses_post( wpautop( do_shortcode( $description ) ) ); ?>
								</div>
								<?php if ( $collapse_desc ) : ?>
									<button type="button" class="wsp-desc-toggle-btn" hidden aria-expanded="false">
										<span class="wsp-desc-toggle-text"><?php esc_html_e( 'Read full description', 'wsp-elementor-product' ); ?></span>
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><polyline points="6 9 12 15 18 9"></polyline></svg>
									</button>
								<?php endif; ?>
							</div>

						<?php elseif ( 'additional_information' === $key ) : ?>
							<div class="wsp-specs-compact-grid">
								<?php foreach ( $spec_rows as $row ) : ?>
									<div class="wsp-spec-row">
										<span class="wsp-spec-label"><?php echo esc_html( $row['label'] ); ?></span>
										<span class="wsp-spec-val"><?php echo wp_kses_post( $row['value'] ); ?></span>
									</div>
								<?php endforeach; ?>
							</div>

						<?php elseif ( 'wsp_custom_tab' === $key ) : ?>
							<div class="wsp-extra-tab-content">
								<?php echo wp_kses_post( wpautop( do_shortcode( (string) ( $settings['extra_tab_content'] ?? '' ) ) ) ); ?>
							</div>

						<?php elseif ( 'reviews' === $key ) : ?>
							<?php
							$avg_rating        = (float) ( $reviews_data['avg_rating'] ?? $product->get_average_rating() );
							$review_count      = (int) ( $reviews_data['review_count'] ?? $product->get_review_count() );
							$rating_counts     = (array) ( $reviews_data['rating_counts'] ?? $product->get_rating_counts() );
							$total_ratings     = array_sum( $rating_counts );
							$approved_reviews  = (array) ( $reviews_data['reviews'] ?? array() );
							$replies_by_parent = (array) ( $reviews_data['replies_by_parent'] ?? array() );
							$can_open_form     = ! $is_editor && $reviews_enabled && comments_open( $product_id );
							$requires_login    = (bool) get_option( 'comment_registration' );
							$require_name_mail = (bool) get_option( 'require_name_email', 1 );
							$requires_purchase = ( 'yes' === get_option( 'woocommerce_review_rating_verification_required' ) );
							$current_user      = wp_get_current_user();
							$user_bought       = is_user_logged_in() && wc_customer_bought_product( $current_user->user_email, get_current_user_id(), $product_id );
							$can_review        = $can_open_form
								&& ( ! $requires_login || is_user_logged_in() )
								&& ( ! $requires_purchase || $user_bought );
							$rating_required   = function_exists( 'wc_review_ratings_required' )
								? wc_review_ratings_required()
								: ( 'yes' === get_option( 'woocommerce_review_rating_required', 'yes' ) );
							?>
							<div class="wsp-reviews-compact-bar">
								<div class="wsp-rev-score-inline">
									<div class="wsp-rev-score-num"><?php echo esc_html( number_format_i18n( $avg_rating, 1 ) ); ?></div>
									<div>
										<div class="wsp-rev-stars-wrap">
											<?php echo Plugin::render_svg_stars( $avg_rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
										</div>
										<div class="wsp-rev-score-count">
											<?php
											if ( $review_count > 0 ) {
												echo esc_html( sprintf( _n( '%s customer review', '%s customer reviews', $review_count, 'wsp-elementor-product' ), number_format_i18n( $review_count ) ) );
											} else {
												esc_html_e( 'No reviews yet — be the first to share your thoughts.', 'wsp-elementor-product' );
											}
											?>
										</div>
									</div>
								</div>

								<div class="wsp-rev-bars-compact" <?php echo $total_ratings > 0 ? '' : 'hidden'; ?>>
									<?php echo Plugin::render_rating_bars_html( $rating_counts ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
								</div>

								<?php if ( $can_review ) : ?>
									<button type="button" class="wsp-write-review-toggle" aria-expanded="<?php echo $collapse_rev_form ? 'false' : 'true'; ?>">
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20h9"></path><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"></path></svg>
										<span><?php echo $collapse_rev_form ? esc_html__( 'Write a Review', 'wsp-elementor-product' ) : esc_html__( 'Close Review Form', 'wsp-elementor-product' ); ?></span>
									</button>
								<?php endif; ?>
							</div>

							<div class="wsp-review-feedback" role="status" aria-live="polite" hidden></div>

							<?php if ( $can_review ) : ?>
								<div class="wsp-review-form-col wsp-review-drawer" <?php echo $collapse_rev_form ? 'hidden' : ''; ?>>
									<h4 class="wsp-review-form-title"><?php esc_html_e( 'Write a Review', 'wsp-elementor-product' ); ?></h4>
									<form action="<?php echo esc_url( site_url( '/wp-comments-post.php' ) ); ?>" method="post" enctype="multipart/form-data" class="wsp-review-form" data-rating-required="<?php echo $rating_required ? '1' : '0'; ?>">
										<?php if ( wc_review_ratings_enabled() ) : ?>
											<div class="wsp-rf-field">
												<label class="wsp-rf-label"><?php esc_html_e( 'Your Rating', 'wsp-elementor-product' ); ?> <?php if ( $rating_required ) : ?><span class="wsp-req">*</span><?php endif; ?></label>
												<div class="wsp-star-picker" role="radiogroup" aria-label="<?php esc_attr_e( 'Star rating', 'wsp-elementor-product' ); ?>">
													<?php for ( $s = 1; $s <= 5; $s++ ) : ?>
														<button type="button" class="wsp-star-pick-btn" data-rating="<?php echo esc_attr( (string) $s ); ?>" aria-label="<?php echo esc_attr( sprintf( _n( '%d star', '%d stars', $s, 'wsp-elementor-product' ), $s ) ); ?>">
															<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
														</button>
													<?php endfor; ?>
													<input type="hidden" name="rating" class="wsp-rating-input" value="" />
												</div>
											</div>
										<?php endif; ?>

										<div class="wsp-rf-field">
											<label class="wsp-rf-label" for="<?php echo esc_attr( $instance_id ); ?>-comment"><?php esc_html_e( 'Your Review', 'wsp-elementor-product' ); ?> <span class="wsp-req">*</span></label>
											<?php if ( $show_review_emoji ) : ?>
												<?php
												$quick_emojis = array( '😍', '❤️', '🔥', '👏', '👍', '⭐', '✨', '💯', '👌', '😊', '🙌', '🎁' );
												$more_emojis  = array( '🥳', '🤩', '💖', '🌟', '💎', '🛍️', '📦', '⚡', '🥇', '✅', '💬', '🫶' );
												?>
												<div class="wsp-emoji-toolbar" aria-label="<?php esc_attr_e( 'Insert emoji', 'wsp-elementor-product' ); ?>">
													<div class="wsp-emoji-row">
														<?php foreach ( $quick_emojis as $em ) : ?>
															<button type="button" class="wsp-emoji-btn" data-emoji="<?php echo esc_attr( $em ); ?>" aria-label="<?php echo esc_attr( $em ); ?>"><?php echo esc_html( $em ); ?></button>
														<?php endforeach; ?>
														<button type="button" class="wsp-emoji-more-toggle" aria-expanded="false" title="<?php esc_attr_e( 'More emojis', 'wsp-elementor-product' ); ?>">+</button>
													</div>
													<div class="wsp-emoji-more-grid" hidden>
														<?php foreach ( $more_emojis as $em ) : ?>
															<button type="button" class="wsp-emoji-btn" data-emoji="<?php echo esc_attr( $em ); ?>" aria-label="<?php echo esc_attr( $em ); ?>"><?php echo esc_html( $em ); ?></button>
														<?php endforeach; ?>
													</div>
												</div>
											<?php endif; ?>
											<textarea id="<?php echo esc_attr( $instance_id ); ?>-comment" name="comment" rows="3" placeholder="<?php esc_attr_e( 'Share your experience with this product...', 'wsp-elementor-product' ); ?>" required></textarea>
										</div>

										<?php if ( $allow_review_media ) : ?>
											<div class="wsp-rf-field wsp-review-media-field">
												<label class="wsp-rf-label"><?php esc_html_e( 'Add Photos or Videos (Optional)', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-media-dropzone" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Upload photos or videos', 'wsp-elementor-product' ); ?>">
													<input type="file" class="wsp-media-file-input" name="wsp_review_media[]" accept="image/*,video/mp4,video/webm,video/quicktime,.jpg,.jpeg,.png,.webp,.gif,.mp4,.m4v,.webm,.mov" multiple />
													<span class="wsp-mdz-icon" aria-hidden="true">
														<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2z"></path><circle cx="12" cy="13" r="4"></circle></svg>
													</span>
													<span class="wsp-mdz-copy">
														<strong><?php esc_html_e( 'Click or drag photos & videos here', 'wsp-elementor-product' ); ?></strong>
														<span><?php esc_html_e( 'JPG, PNG, WebP, GIF, MP4, WebM — up to 6 files', 'wsp-elementor-product' ); ?></span>
													</span>
												</div>
												<div class="wsp-media-upload-previews" hidden></div>
											</div>
										<?php endif; ?>

										<?php if ( ! is_user_logged_in() ) : ?>
											<?php $commenter = wp_get_current_commenter(); ?>
											<div class="wsp-rf-row">
												<div class="wsp-rf-field">
													<label class="wsp-rf-label" for="<?php echo esc_attr( $instance_id ); ?>-author"><?php esc_html_e( 'Name', 'wsp-elementor-product' ); ?><?php if ( $require_name_mail ) : ?> <span class="wsp-req">*</span><?php endif; ?></label>
													<input id="<?php echo esc_attr( $instance_id ); ?>-author" name="author" type="text" value="<?php echo esc_attr( (string) ( $commenter['comment_author'] ?? '' ) ); ?>" <?php echo $require_name_mail ? 'required' : ''; ?> />
												</div>
												<div class="wsp-rf-field">
													<label class="wsp-rf-label" for="<?php echo esc_attr( $instance_id ); ?>-email"><?php esc_html_e( 'Email', 'wsp-elementor-product' ); ?><?php if ( $require_name_mail ) : ?> <span class="wsp-req">*</span><?php endif; ?></label>
													<input id="<?php echo esc_attr( $instance_id ); ?>-email" name="email" type="email" value="<?php echo esc_attr( (string) ( $commenter['comment_author_email'] ?? '' ) ); ?>" <?php echo $require_name_mail ? 'required' : ''; ?> />
												</div>
											</div>
										<?php endif; ?>

										<input type="hidden" name="comment_post_ID" value="<?php echo absint( $product_id ); ?>" />
										<input type="hidden" name="comment_parent" value="0" />
										<input type="hidden" name="wp-comment-cookies-consent" value="yes" />
										<input type="hidden" name="wsp_review_nonce" value="<?php echo esc_attr( wp_create_nonce( 'wsp_ajax_nonce' ) ); ?>" />
										<?php wp_nonce_field( 'unfiltered-html-comment_' . $product_id, '_wp_unfiltered_html_comment', false ); ?>

										<button type="submit" class="wsp-review-submit-btn">
											<span class="wsp-btn-spinner" aria-hidden="true"></span>
											<span class="wsp-btn-text"><?php esc_html_e( 'Submit Review', 'wsp-elementor-product' ); ?></span>
										</button>
									</form>
								</div>
							<?php elseif ( $can_open_form && ! $can_review ) : ?>
								<?php if ( $requires_login && ! is_user_logged_in() ) : ?>
									<?php
									$account_page = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : '';
									$login_url    = $account_page ? add_query_arg( 'redirect_to', rawurlencode( get_permalink( $product_id ) ), $account_page ) : wp_login_url( get_permalink( $product_id ) );
									?>
									<p class="wsp-muted-note wsp-rev-login-note">
										<?php
										echo wp_kses(
											sprintf(
												/* translators: %s: login URL */
												__( 'You must be <a href="%s">logged in</a> to post a review.', 'wsp-elementor-product' ),
												esc_url( $login_url )
											),
											array(
												'a' => array(
													'href' => array(),
												),
											)
										);
										?>
									</p>
								<?php else : ?>
									<p class="wsp-muted-note wsp-rev-login-note"><?php esc_html_e( 'Only logged in customers who have purchased this product may leave a review.', 'wsp-elementor-product' ); ?></p>
								<?php endif; ?>
							<?php endif; ?>

							<ul class="wsp-reviews-list wsp-reviews-grid-list" <?php echo empty( $approved_reviews ) ? 'hidden' : ''; ?>>
								<?php foreach ( $approved_reviews as $rev ) : ?>
									<?php
									$rev_replies = isset( $replies_by_parent[ (int) $rev->comment_ID ] ) ? $replies_by_parent[ (int) $rev->comment_ID ] : array();
									echo Plugin::render_review_item_html( $rev, $rev_replies ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									?>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					</div>
				</div>
			<?php endforeach; ?>
		</div>
	</div>
</section>
