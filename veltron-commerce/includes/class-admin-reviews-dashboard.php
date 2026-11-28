<?php
/**
 * Lightweight Admin-Only Reviews & Customer Media Moderation Dashboard.
 *
 * Loaded strictly inside wp-admin (zero frontend overhead). Integrates directly with
 * native WordPress Comments, WordPress Discussion rules, and WooCommerce Product Reviews.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Admin_Reviews_Dashboard {

	/**
	 * Admin page slug.
	 */
	public const MENU_SLUG = 'wsp-reviews-media';

	/**
	 * Per-page pagination limit.
	 */
	public const PER_PAGE = 20;

	/**
	 * Registered screen hook suffix.
	 *
	 * @var string
	 */
	private static $screen_hook = '';

	/**
	 * Guard against recursive delete_comment cleanup.
	 *
	 * @var array<int, bool>
	 */
	private static $cleaning_comments = array();

	/**
	 * Known comment meta keys holding customer review attachments.
	 *
	 * @var string[]
	 */
	private static $media_meta_keys = array(
		'wsp_review_media_ids',
		'_woodmart_comment_images',
		'reviews-images',
		'wd_comment_images',
	);

	/**
	 * Register admin-only hooks.
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}

		// Menu & dashboard assets (loaded exclusively on our screen or comments screens).
		add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ), 58 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );

		// Lightweight AJAX moderation endpoints.
		add_action( 'wp_ajax_wsp_admin_review_action', array( __CLASS__, 'ajax_review_action' ) );
		add_action( 'admin_post_wsp_toggle_review_approval', array( __CLASS__, 'handle_toggle_review_approval' ) );

		// Cascade delete attached review media & keep WooCommerce rating transients synced across ALL WP/WC screens.
		add_action( 'delete_comment', array( __CLASS__, 'on_delete_comment' ), 10, 2 );
		add_action( 'transition_comment_status', array( __CLASS__, 'on_transition_comment_status' ), 10, 3 );
		add_action( 'edit_comment', array( __CLASS__, 'on_edit_or_status_change' ), 10, 1 );
		add_action( 'trashed_comment', array( __CLASS__, 'on_edit_or_status_change' ), 10, 1 );
		add_action( 'untrashed_comment', array( __CLASS__, 'on_edit_or_status_change' ), 10, 1 );
		add_action( 'spammed_comment', array( __CLASS__, 'on_edit_or_status_change' ), 10, 1 );
		add_action( 'unspammed_comment', array( __CLASS__, 'on_edit_or_status_change' ), 10, 1 );

		// Native WordPress Comments & WooCommerce Reviews columns + Edit Comment meta box.
		add_filter( 'manage_edit-comments_columns', array( __CLASS__, 'add_comments_media_column' ) );
		add_action( 'manage_comments_custom_column', array( __CLASS__, 'render_comments_media_column' ), 10, 2 );
		add_filter( 'woocommerce_product_reviews_table_columns', array( __CLASS__, 'add_comments_media_column' ) );
		add_filter( 'woocommerce_product_reviews_table_column_wsp_media', array( __CLASS__, 'render_wc_reviews_media_column' ), 10, 2 );
		add_action( 'add_meta_boxes_comment', array( __CLASS__, 'register_comment_meta_box' ) );
		add_action( 'edit_comment', array( __CLASS__, 'save_comment_meta_box' ), 20, 1 );
	}

	/**
	 * Register top-level admin menu with live pending product review badge.
	 */
	public static function register_admin_menu(): void {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			return;
		}

		$can_hub = class_exists( __NAMESPACE__ . '\\Admin_Hub' )
			&& ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) );

		$pending_count = self::get_pending_product_review_count();
		$menu_label    = __( 'Reviews & Media', 'wsp-elementor-product' );
		if ( ! $can_hub && $pending_count > 0 ) {
			$menu_label .= sprintf(
				' <span class="awaiting-mod count-%1$d"><span class="pending-count">%2$s</span></span>',
				$pending_count,
				esc_html( number_format_i18n( $pending_count ) )
			);
		}

		if ( $can_hub ) {
			self::$screen_hook = (string) add_submenu_page(
				Admin_Hub::MENU_SLUG,
				__( 'Product Reviews & Media Moderation', 'wsp-elementor-product' ),
				$menu_label,
				'moderate_comments',
				self::MENU_SLUG,
				array( __CLASS__, 'render_dashboard_page' )
			);
		} else {
			self::$screen_hook = (string) add_menu_page(
				__( 'Product Reviews & Media Moderation', 'wsp-elementor-product' ),
				$menu_label,
				'moderate_comments',
				self::MENU_SLUG,
				array( __CLASS__, 'render_dashboard_page' ),
				'dashicons-format-gallery',
				57
			);
		}
	}

	/**
	 * Enqueue dashboard CSS & JS strictly on our admin screen (or tiny helper CSS on native comments edit screens).
	 *
	 * @param string $hook_suffix Current wp-admin screen hook.
	 */
	public static function enqueue_admin_assets( string $hook_suffix ): void {
		$page        = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$is_our_page = ( self::MENU_SLUG === $page ) || ( '' !== self::$screen_hook && $hook_suffix === self::$screen_hook );
		$is_comments = in_array( $hook_suffix, array( 'edit-comments.php', 'comment.php', 'product_page_product-reviews' ), true );

		if ( ! $is_our_page && ! $is_comments ) {
			return;
		}

		if ( $is_our_page && class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			wp_enqueue_style(
				'wsp-admin-hub',
				WSP_PLUGIN_URL . 'assets/css/wsp-admin-hub.css',
				array(),
				WSP_VERSION
			);
		}

		wp_enqueue_style(
			'wsp-admin-reviews',
			WSP_PLUGIN_URL . 'assets/css/wsp-admin-reviews.css',
			array(),
			WSP_VERSION
		);

		if ( ! $is_our_page && 'comment.php' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script(
			'wsp-admin-reviews',
			WSP_PLUGIN_URL . 'assets/js/wsp-admin-reviews.js',
			array( 'jquery' ),
			WSP_VERSION,
			true
		);

		wp_localize_script(
			'wsp-admin-reviews',
			'wspAdminReviewsData',
			array(
				'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'wsp_admin_reviews_nonce' ),
				'dashboardUrl' => admin_url( 'admin.php?page=' . self::MENU_SLUG ),
				'i18n'         => array(
					'confirmDeleteMedia'       => __( 'Permanently delete this photo/video from the Media Library and the entire website? This cannot be undone.', 'wsp-elementor-product' ),
					'confirmDeleteReview'      => __( 'Permanently delete this review AND all of its attached photos/videos from the entire website? This cannot be undone.', 'wsp-elementor-product' ),
					'confirmBulkDeleteReviews' => __( 'Permanently delete the selected reviews AND all of their attached photos/videos from the entire website? This cannot be undone.', 'wsp-elementor-product' ),
					'confirmBulkDeleteMedia'   => __( 'Permanently delete all attached photos/videos from the selected reviews while keeping the review text?', 'wsp-elementor-product' ),
					'selectItemsFirst'         => __( 'Please select at least one review first.', 'wsp-elementor-product' ),
					'processing'               => __( 'Processing...', 'wsp-elementor-product' ),
					'saving'                   => __( 'Saving changes...', 'wsp-elementor-product' ),
					'saved'                    => __( 'Changes saved.', 'wsp-elementor-product' ),
					'errorGeneric'             => __( 'Something went wrong. Please try again.', 'wsp-elementor-product' ),
					'approvedLabel'            => __( 'Approved', 'wsp-elementor-product' ),
					'pendingLabel'             => __( 'Pending', 'wsp-elementor-product' ),
					'spamLabel'                => __( 'Spam', 'wsp-elementor-product' ),
					'trashLabel'               => __( 'Trash', 'wsp-elementor-product' ),
					'approveBtn'               => __( 'Approve', 'wsp-elementor-product' ),
					'unapproveBtn'             => __( 'Unapprove', 'wsp-elementor-product' ),
					'noMediaLeft'              => __( 'No media attachments on this review.', 'wsp-elementor-product' ),
					'deleteThisMedia'          => __( 'Delete This Media', 'wsp-elementor-product' ),
				),
			)
		);
	}

	/**
	 * Lightweight cached count of pending product reviews for the sidebar badge.
	 */
	public static function get_pending_product_review_count(): int {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(c.comment_ID)
				FROM {$wpdb->comments} c
				INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
				WHERE p.post_type = %s
				AND c.comment_approved = %s
				AND c.comment_type NOT IN ('order_note', 'webhook_delivery', 'action_log')",
				'product',
				'0'
			)
		);

		return max( 0, (int) $count );
	}

	/**
	 * Retrieve all attachment IDs linked to a review comment across primary & compat meta keys.
	 *
	 * @param int $comment_id Comment ID.
	 * @return int[]
	 */
	public static function get_comment_media_ids( int $comment_id ): array {
		if ( $comment_id <= 0 ) {
			return array();
		}

		$ids = array();
		foreach ( self::$media_meta_keys as $meta_key ) {
			$raw = get_comment_meta( $comment_id, $meta_key, true );
			if ( empty( $raw ) ) {
				continue;
			}
			$list = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
			foreach ( $list as $item ) {
				$aid = absint( trim( (string) $item ) );
				if ( $aid > 0 && ! in_array( $aid, $ids, true ) ) {
					$ids[] = $aid;
				}
			}
		}

		return $ids;
	}

	/**
	 * Verify that an attachment is safe to delete (not used as a product's featured image or gallery image).
	 *
	 * @param int $attachment_id Attachment ID.
	 */
	private static function is_safe_to_delete_attachment( int $attachment_id ): bool {
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return false;
		}

		global $wpdb;

		// Never delete if used as any post's featured image.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$thumb_used = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s",
				(string) $attachment_id
			)
		);
		if ( $thumb_used > 0 ) {
			return false;
		}

		// Never delete if referenced in any WooCommerce product gallery.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$galleries = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_product_image_gallery' AND meta_value LIKE %s",
				'%' . $wpdb->esc_like( (string) $attachment_id ) . '%'
			)
		);
		foreach ( (array) $galleries as $gal_csv ) {
			$parts = array_map( 'absint', explode( ',', (string) $gal_csv ) );
			if ( in_array( $attachment_id, $parts, true ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Permanently delete one photo/video attachment from a review + Media Library + disk + comment meta.
	 *
	 * @param int $comment_id    Comment ID.
	 * @param int $attachment_id Attachment ID.
	 */
	public static function delete_single_review_media( int $comment_id, int $attachment_id ): bool {
		if ( $comment_id <= 0 || $attachment_id <= 0 ) {
			return false;
		}

		$linked_comment_id = (int) get_post_meta( $attachment_id, '_wsp_review_comment_id', true );
		$comment_media_ids = self::get_comment_media_ids( $comment_id );

		if ( $linked_comment_id !== $comment_id && ! in_array( $attachment_id, $comment_media_ids, true ) ) {
			return false;
		}

		// Strip ID from every media comment meta key on the comment.
		foreach ( self::$media_meta_keys as $meta_key ) {
			$raw = get_comment_meta( $comment_id, $meta_key, true );
			if ( empty( $raw ) ) {
				continue;
			}
			$was_array = is_array( $raw );
			$items     = $was_array ? $raw : explode( ',', (string) $raw );
			$filtered  = array();
			foreach ( $items as $val ) {
				$aid = absint( trim( (string) $val ) );
				if ( $aid > 0 && $aid !== $attachment_id && ! in_array( $aid, $filtered, true ) ) {
					$filtered[] = $aid;
				}
			}
			if ( empty( $filtered ) ) {
				delete_comment_meta( $comment_id, $meta_key );
			} else {
				update_comment_meta( $comment_id, $meta_key, $was_array ? $filtered : implode( ',', $filtered ) );
			}
		}

		// Delete attachment from Media Library + physical files on disk if not shared by a product.
		if ( self::is_safe_to_delete_attachment( $attachment_id ) ) {
			// Check if any OTHER comment still references this attachment ID before deleting file.
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$other_refs = (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$wpdb->commentmeta}
					WHERE comment_id != %d
					AND meta_key IN ('wsp_review_media_ids', '_woodmart_comment_images', 'reviews-images', 'wd_comment_images')
					AND meta_value LIKE %s",
					$comment_id,
					'%' . $wpdb->esc_like( (string) $attachment_id ) . '%'
				)
			);
			if ( 0 === $other_refs ) {
				wp_delete_attachment( $attachment_id, true );
			}
		}

		$comment = get_comment( $comment_id );
		if ( $comment instanceof \WP_Comment ) {
			self::clear_product_transients( (int) $comment->comment_post_ID );
		}

		return true;
	}

	/**
	 * Permanently delete ALL media attachments belonging to a review comment.
	 *
	 * @param int $comment_id Comment ID.
	 * @return int Number of attachments deleted.
	 */
	public static function delete_all_review_media( int $comment_id ): int {
		$ids = self::get_comment_media_ids( $comment_id );

		// Also find any attachments tagged directly with _wsp_review_comment_id.
		$tagged = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'any',
				'posts_per_page' => 25,
				'fields'         => 'ids',
				'meta_key'       => '_wsp_review_comment_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => $comment_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'no_found_rows'  => true,
			)
		);
		if ( is_array( $tagged ) ) {
			foreach ( $tagged as $tid ) {
				$tid = (int) $tid;
				if ( $tid > 0 && ! in_array( $tid, $ids, true ) ) {
					$ids[] = $tid;
				}
			}
		}

		$deleted = 0;
		foreach ( $ids as $att_id ) {
			if ( self::delete_single_review_media( $comment_id, $att_id ) ) {
				++$deleted;
			}
		}

		return $deleted;
	}

	/**
	 * Toggle global strict product review approval setting from the Reviews & Media dashboard.
	 */
	public static function handle_toggle_review_approval(): void {
		if ( ! current_user_can( 'moderate_comments' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( 'wsp_toggle_review_approval' );

		$cur  = Plugin::is_review_moderation_required();
		$next = $cur ? 'no' : 'yes';
		update_option( Plugin::OPTION_REQUIRE_REVIEW_APPROVAL, $next, false );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'           => self::MENU_SLUG,
					'wsp_mod_toggle' => $next,
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Clear WooCommerce product rating & review caches cleanly.
	 *
	 * @param int $product_id Product ID.
	 */
	private static function clear_product_transients( int $product_id ): void {
		if ( $product_id <= 0 ) {
			return;
		}
		if ( class_exists( '\WC_Comments' ) ) {
			try {
				\WC_Comments::clear_transients( $product_id );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Non-fatal.
			}
		}
		if ( function_exists( 'wc_delete_product_transients' ) ) {
			wc_delete_product_transients( $product_id );
		}
		clean_post_cache( $product_id );
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( __NAMESPACE__ . '\\Admin_Hub', 'invalidate_action_counts_cache' ) ) {
			Admin_Hub::invalidate_action_counts_cache();
		}
	}

	/**
	 * Cascade delete review media whenever a product review comment is permanently deleted ANYWHERE in WordPress.
	 *
	 * @param int         $comment_id Comment ID.
	 * @param \WP_Comment $comment    Comment object (WP 5.5+).
	 */
	public static function on_delete_comment( $comment_id, $comment = null ): void {
		$comment_id = (int) $comment_id;
		if ( $comment_id <= 0 || isset( self::$cleaning_comments[ $comment_id ] ) ) {
			return;
		}

		if ( ! $comment instanceof \WP_Comment ) {
			$comment = get_comment( $comment_id );
		}
		if ( ! $comment instanceof \WP_Comment || 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
			return;
		}

		self::$cleaning_comments[ $comment_id ] = true;
		try {
			self::delete_all_review_media( $comment_id );
			self::clear_product_transients( (int) $comment->comment_post_ID );
		} finally {
			unset( self::$cleaning_comments[ $comment_id ] );
		}
	}

	/**
	 * Sync WooCommerce rating caches when a product review status changes in WordPress Comments or WooCommerce Reviews.
	 *
	 * @param string      $new_status New comment status.
	 * @param string      $old_status Old comment status.
	 * @param \WP_Comment $comment    Comment object.
	 */
	public static function on_transition_comment_status( $new_status, $old_status, $comment ): void {
		if ( $comment instanceof \WP_Comment && 'product' === get_post_type( (int) $comment->comment_post_ID ) ) {
			self::clear_product_transients( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Sync WooCommerce rating caches when a product review is edited, trashed, or spammed.
	 *
	 * @param int $comment_id Comment ID.
	 */
	public static function on_edit_or_status_change( $comment_id ): void {
		$comment = get_comment( (int) $comment_id );
		if ( $comment instanceof \WP_Comment && 'product' === get_post_type( (int) $comment->comment_post_ID ) ) {
			self::clear_product_transients( (int) $comment->comment_post_ID );
		}
	}

	/**
	 * Add "Review Media" column to native WordPress Comments & WooCommerce Reviews tables.
	 *
	 * @param array<string, string> $columns Columns map.
	 * @return array<string, string>
	 */
	public static function add_comments_media_column( array $columns ): array {
		$columns['wsp_media'] = __( 'Review Media', 'wsp-elementor-product' );
		return $columns;
	}

	/**
	 * Render "Review Media" column inside native WordPress Comments list table.
	 *
	 * @param string $column_name Column key.
	 * @param string $comment_id  Comment ID.
	 */
	public static function render_comments_media_column( string $column_name, string $comment_id ): void {
		if ( 'wsp_media' !== $column_name ) {
			return;
		}
		$comment = get_comment( (int) $comment_id );
		if ( ! $comment instanceof \WP_Comment || 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
			echo '&mdash;';
			return;
		}
		echo self::get_compact_media_strip_html( $comment ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Render "Review Media" column inside WooCommerce Products -> Reviews table.
	 *
	 * @param string      $output Existing column HTML.
	 * @param \WP_Comment $item   Review comment.
	 */
	public static function render_wc_reviews_media_column( string $output, $item ): string {
		if ( ! $item instanceof \WP_Comment ) {
			return $output;
		}
		return self::get_compact_media_strip_html( $item );
	}

	/**
	 * Render tiny clickable thumbnail strip for WP Comments / WC Reviews tables.
	 *
	 * @param \WP_Comment $comment Review comment.
	 */
	private static function get_compact_media_strip_html( \WP_Comment $comment ): string {
		$items = Plugin::get_review_media_items( $comment );
		if ( empty( $items ) ) {
			return '<span class="wsp-col-none">&mdash;</span>';
		}

		$dash_url = add_query_arg(
			array(
				'page' => self::MENU_SLUG,
				's'    => '#' . (int) $comment->comment_ID,
			),
			admin_url( 'admin.php' )
		);

		$html = '<div class="wsp-wp-col-media">';
		foreach ( array_slice( $items, 0, 4 ) as $item ) {
			if ( 'video' === $item['type'] ) {
				$html .= '<a class="wsp-wp-col-thumb is-video" href="' . esc_url( $dash_url ) . '" title="' . esc_attr__( 'Manage review video in dashboard', 'wsp-elementor-product' ) . '"><span class="dashicons dashicons-video-alt3"></span></a>';
			} else {
				$html .= '<a class="wsp-wp-col-thumb" href="' . esc_url( $dash_url ) . '" title="' . esc_attr__( 'Manage review photo in dashboard', 'wsp-elementor-product' ) . '"><img src="' . esc_url( $item['thumb'] ) . '" alt="" loading="lazy" /></a>';
			}
		}
		if ( count( $items ) > 4 ) {
			$html .= '<span class="wsp-wp-col-more">+' . esc_html( (string) ( count( $items ) - 4 ) ) . '</span>';
		}
		$html .= '</div>';

		return $html;
	}

	/**
	 * Register meta box on native WordPress Edit Comment screen for product reviews.
	 *
	 * @param \WP_Comment $comment Comment being edited.
	 */
	public static function register_comment_meta_box( $comment ): void {
		if ( ! $comment instanceof \WP_Comment || 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
			return;
		}
		add_meta_box(
			'wsp-comment-review-media',
			__( 'Veltron Commerce — Star Rating & Customer Media', 'wsp-elementor-product' ),
			array( __CLASS__, 'render_comment_meta_box' ),
			'comment',
			'normal',
			'high'
		);
	}

	/**
	 * Render native Edit Comment meta box allowing rating edits and individual media removal.
	 *
	 * @param \WP_Comment $comment Comment object.
	 */
	public static function render_comment_meta_box( \WP_Comment $comment ): void {
		$rating = (int) get_comment_meta( $comment->comment_ID, 'rating', true );
		$items  = Plugin::get_review_media_items( $comment );
		wp_nonce_field( 'wsp_edit_comment_meta_' . $comment->comment_ID, 'wsp_edit_comment_nonce' );
		?>
		<div class="wsp-wp-metabox">
			<p class="wsp-wp-mb-row">
				<label for="wsp_comment_rating"><strong><?php esc_html_e( 'Star Rating:', 'wsp-elementor-product' ); ?></strong></label>
				<select id="wsp_comment_rating" name="wsp_comment_rating">
					<option value="0"><?php esc_html_e( 'No Rating', 'wsp-elementor-product' ); ?></option>
					<?php for ( $s = 5; $s >= 1; $s-- ) : ?>
						<option value="<?php echo esc_attr( (string) $s ); ?>" <?php selected( $rating, $s ); ?>>
							<?php echo esc_html( sprintf( _n( '%d Star', '%d Stars', $s, 'wsp-elementor-product' ), $s ) ); ?>
						</option>
					<?php endfor; ?>
				</select>
			</p>

			<div class="wsp-wp-mb-media" data-comment-id="<?php echo esc_attr( (string) $comment->comment_ID ); ?>">
				<strong><?php esc_html_e( 'Attached Customer Photos & Videos:', 'wsp-elementor-product' ); ?></strong>
				<?php if ( empty( $items ) ) : ?>
					<p class="description"><?php esc_html_e( 'No photos or videos attached to this review.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<div class="wsp-wp-mb-grid">
						<?php foreach ( $items as $item ) : ?>
							<div class="wsp-wp-mb-card" data-media-id="<?php echo esc_attr( (string) $item['id'] ); ?>">
								<?php if ( 'video' === $item['type'] ) : ?>
									<video src="<?php echo esc_url( $item['url'] ); ?>" controls preload="metadata"></video>
								<?php else : ?>
									<a href="<?php echo esc_url( $item['full'] ); ?>" target="_blank" rel="noopener noreferrer">
										<img src="<?php echo esc_url( $item['thumb'] ); ?>" alt="" />
									</a>
								<?php endif; ?>
								<button type="button" class="button button-link-delete wsp-mb-delete-media" data-comment-id="<?php echo esc_attr( (string) $comment->comment_ID ); ?>" data-media-id="<?php echo esc_attr( (string) $item['id'] ); ?>">
									<?php esc_html_e( 'Delete from Website', 'wsp-elementor-product' ); ?>
								</button>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Save star rating changes made inside WordPress's native Edit Comment screen.
	 *
	 * @param int $comment_id Comment ID.
	 */
	public static function save_comment_meta_box( int $comment_id ): void {
		if ( empty( $_POST['wsp_edit_comment_nonce'] ) ) {
			return;
		}
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wsp_edit_comment_nonce'] ) ), 'wsp_edit_comment_meta_' . $comment_id ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_comment', $comment_id ) ) {
			return;
		}
		if ( isset( $_POST['wsp_comment_rating'] ) ) {
			$rating = absint( $_POST['wsp_comment_rating'] );
			if ( $rating >= 1 && $rating <= 5 ) {
				update_comment_meta( $comment_id, 'rating', $rating );
			} else {
				delete_comment_meta( $comment_id, 'rating' );
			}
			$comment = get_comment( $comment_id );
			if ( $comment instanceof \WP_Comment ) {
				self::clear_product_transients( (int) $comment->comment_post_ID );
			}
		}
	}

	/**
	 * Fetch aggregate status & media tab counts in one lightweight SQL query.
	 *
	 * @return array<string, int>
	 */
	private static function get_dashboard_counts(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT
					SUM(CASE WHEN c.comment_approved IN ('0','1') THEN 1 ELSE 0 END) AS total_active,
					SUM(CASE WHEN c.comment_approved = '0' THEN 1 ELSE 0 END) AS pending_cnt,
					SUM(CASE WHEN c.comment_approved = '1' THEN 1 ELSE 0 END) AS approved_cnt,
					SUM(CASE WHEN c.comment_approved = 'spam' THEN 1 ELSE 0 END) AS spam_cnt,
					SUM(CASE WHEN c.comment_approved = 'trash' THEN 1 ELSE 0 END) AS trash_cnt,
					SUM(CASE WHEN c.comment_approved IN ('0','1') AND EXISTS (
						SELECT 1 FROM {$wpdb->commentmeta} cm
						WHERE cm.comment_id = c.comment_ID
						AND cm.meta_key IN ('wsp_review_media_ids','_woodmart_comment_images','reviews-images','wd_comment_images')
						AND cm.meta_value != ''
						AND cm.meta_value != 'a:0:{}'
					) THEN 1 ELSE 0 END) AS with_media_cnt
				FROM {$wpdb->comments} c
				INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
				WHERE p.post_type = %s
				AND c.comment_type NOT IN ('order_note','webhook_delivery','action_log')",
				'product'
			),
			ARRAY_A
		);

		return array(
			'all'        => (int) ( $row['total_active'] ?? 0 ),
			'pending'    => (int) ( $row['pending_cnt'] ?? 0 ),
			'approved'   => (int) ( $row['approved_cnt'] ?? 0 ),
			'with_media' => (int) ( $row['with_media_cnt'] ?? 0 ),
			'spam'       => (int) ( $row['spam_cnt'] ?? 0 ),
			'trash'      => (int) ( $row['trash_cnt'] ?? 0 ),
		);
	}

	/**
	 * Fetch paginated product reviews matching active filters cleanly with indexed SQL.
	 *
	 * @param array<string, mixed> $filters Active filters.
	 * @return array{items: \WP_Comment[], total: int, pages: int}
	 */
	private static function query_dashboard_reviews( array $filters ): array {
		global $wpdb;

		$tab        = (string) ( $filters['tab'] ?? 'all' );
		$product_id = absint( $filters['product_id'] ?? 0 );
		$rating     = absint( $filters['rating'] ?? 0 );
		$media_type = (string) ( $filters['media_type'] ?? 'all' );
		$search     = trim( (string) ( $filters['search'] ?? '' ) );
		$paged      = max( 1, absint( $filters['paged'] ?? 1 ) );
		$offset     = ( $paged - 1 ) * self::PER_PAGE;

		$where  = array(
			$wpdb->prepare( 'p.post_type = %s', 'product' ),
			"c.comment_type NOT IN ('order_note','webhook_delivery','action_log')",
		);

		if ( 'pending' === $tab ) {
			$where[] = "c.comment_approved = '0'";
		} elseif ( 'approved' === $tab ) {
			$where[] = "c.comment_approved = '1'";
		} elseif ( 'spam' === $tab ) {
			$where[] = "c.comment_approved = 'spam'";
		} elseif ( 'trash' === $tab ) {
			$where[] = "c.comment_approved = 'trash'";
		} else {
			$where[] = "c.comment_approved IN ('0','1')";
		}

		if ( $product_id > 0 ) {
			$where[] = $wpdb->prepare( 'c.comment_post_ID = %d', $product_id );
		}

		if ( $rating >= 1 && $rating <= 5 ) {
			$where[] = $wpdb->prepare(
				"EXISTS (SELECT 1 FROM {$wpdb->commentmeta} rcm WHERE rcm.comment_id = c.comment_ID AND rcm.meta_key = 'rating' AND rcm.meta_value = %s)",
				(string) $rating
			);
		}

		if ( 'with_media' === $tab || 'has_media' === $media_type ) {
			$where[] = "EXISTS (
				SELECT 1 FROM {$wpdb->commentmeta} mcm
				WHERE mcm.comment_id = c.comment_ID
				AND mcm.meta_key IN ('wsp_review_media_ids','_woodmart_comment_images','reviews-images','wd_comment_images')
				AND mcm.meta_value != ''
				AND mcm.meta_value != 'a:0:{}'
			)";
		} elseif ( 'no_media' === $media_type ) {
			$where[] = "NOT EXISTS (
				SELECT 1 FROM {$wpdb->commentmeta} mcm
				WHERE mcm.comment_id = c.comment_ID
				AND mcm.meta_key IN ('wsp_review_media_ids','_woodmart_comment_images','reviews-images','wd_comment_images')
				AND mcm.meta_value != ''
				AND mcm.meta_value != 'a:0:{}'
			)";
		} elseif ( 'videos' === $media_type ) {
			$where[] = "EXISTS (
				SELECT 1 FROM {$wpdb->posts} att
				INNER JOIN {$wpdb->postmeta} apm ON apm.post_id = att.ID AND apm.meta_key = '_wsp_review_comment_id'
				WHERE apm.meta_value = CAST(c.comment_ID AS CHAR)
				AND att.post_type = 'attachment'
				AND att.post_mime_type LIKE 'video/%'
			)";
		} elseif ( 'photos' === $media_type ) {
			$where[] = "(
				EXISTS (
					SELECT 1 FROM {$wpdb->posts} att
					INNER JOIN {$wpdb->postmeta} apm ON apm.post_id = att.ID AND apm.meta_key = '_wsp_review_comment_id'
					WHERE apm.meta_value = CAST(c.comment_ID AS CHAR)
					AND att.post_type = 'attachment'
					AND att.post_mime_type LIKE 'image/%'
				)
				OR EXISTS (
					SELECT 1 FROM {$wpdb->commentmeta} mcm
					WHERE mcm.comment_id = c.comment_ID
					AND mcm.meta_key IN ('_woodmart_comment_images','reviews-images','wd_comment_images')
					AND mcm.meta_value != ''
				)
			)";
		}

		if ( '' !== $search ) {
			if ( 0 === strpos( $search, '#' ) && is_numeric( substr( $search, 1 ) ) ) {
				$where[] = $wpdb->prepare( 'c.comment_ID = %d', absint( substr( $search, 1 ) ) );
			} else {
				$like    = '%' . $wpdb->esc_like( $search ) . '%';
				$where[] = $wpdb->prepare(
					'(c.comment_author LIKE %s OR c.comment_author_email LIKE %s OR c.comment_content LIKE %s OR p.post_title LIKE %s)',
					$like,
					$like,
					$like,
					$like
				);
			}
		}

		$where_sql = implode( ' AND ', $where );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$total = (int) $wpdb->get_var(
			"SELECT COUNT(c.comment_ID)
			FROM {$wpdb->comments} c
			INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
			WHERE {$where_sql}"
		);

		if ( $total <= 0 ) {
			return array(
				'items' => array(),
				'total' => 0,
				'pages' => 1,
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$comment_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT c.comment_ID
				FROM {$wpdb->comments} c
				INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID
				WHERE {$where_sql}
				ORDER BY c.comment_date_gmt DESC, c.comment_ID DESC
				LIMIT %d OFFSET %d",
				self::PER_PAGE,
				$offset
			)
		);

		$items = array();
		if ( ! empty( $comment_ids ) ) {
			$items = get_comments(
				array(
					'comment__in' => array_map( 'absint', $comment_ids ),
					'orderby'     => 'comment__in',
					'status'      => 'any',
					'lang'        => '',
				)
			);
		}

		return array(
			'items' => is_array( $items ) ? $items : array(),
			'total' => $total,
			'pages' => max( 1, (int) ceil( $total / self::PER_PAGE ) ),
		);
	}

	/**
	 * Fetch compact list of products that actually have reviews for the filter dropdown.
	 *
	 * @return array<int, string> Map of product_id => product_title.
	 */
	private static function get_reviewed_products_list(): array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DISTINCT p.ID, p.post_title
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->comments} c ON c.comment_post_ID = p.ID
				WHERE p.post_type = %s
				AND c.comment_type NOT IN ('order_note','webhook_delivery','action_log')
				ORDER BY p.post_title ASC
				LIMIT 200",
				'product'
			)
		);

		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (int) $row->ID ] = (string) $row->post_title;
		}
		return $map;
	}

	/**
	 * Handle AJAX moderation requests (approve, unapprove, spam, trash, restore, edit, delete media, delete forever, bulk).
	 */
	public static function ajax_review_action(): void {
		check_ajax_referer( 'wsp_admin_reviews_nonce', 'nonce' );

		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'You do not have permission to moderate reviews.', 'wsp-elementor-product' ),
				),
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( (string) $_POST['task'] ) ) : '';

		switch ( $task ) {
			case 'set_status':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$new_status = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : '';
				if ( $comment_id <= 0 || ! in_array( $new_status, array( 'approve', 'hold', 'spam', 'trash' ), true ) ) {
					wp_send_json_error( array( 'message' => __( 'Invalid review or status.', 'wsp-elementor-product' ) ) );
				}
				if ( ! current_user_can( 'edit_comment', $comment_id ) ) {
					wp_send_json_error( array( 'message' => __( 'Permission denied for this review.', 'wsp-elementor-product' ) ), 403 );
				}

				$comment = get_comment( $comment_id );
				if ( ! $comment instanceof \WP_Comment ) {
					wp_send_json_error( array( 'message' => __( 'Review not found.', 'wsp-elementor-product' ) ) );
				}

				$res = wp_set_comment_status( $comment_id, $new_status );
				if ( ! $res ) {
					wp_send_json_error( array( 'message' => __( 'Could not update review status.', 'wsp-elementor-product' ) ) );
				}

				self::clear_product_transients( (int) $comment->comment_post_ID );
				$updated = get_comment( $comment_id );
				$status  = $updated instanceof \WP_Comment ? (string) $updated->comment_approved : '0';

				wp_send_json_success(
					array(
						'comment_id'    => $comment_id,
						'status'        => $status,
						'counts'        => self::get_dashboard_counts(),
						'pending_count' => self::get_pending_product_review_count(),
					)
				);
				break;

			case 'edit_review':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
				if ( $comment_id <= 0 || ! current_user_can( 'edit_comment', $comment_id ) ) {
					wp_send_json_error( array( 'message' => __( 'Permission denied for editing this review.', 'wsp-elementor-product' ) ), 403 );
				}
				$comment = get_comment( $comment_id );
				if ( ! $comment instanceof \WP_Comment || 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
					wp_send_json_error( array( 'message' => __( 'Review not found.', 'wsp-elementor-product' ) ) );
				}

				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$author  = isset( $_POST['author'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['author'] ) ) : $comment->comment_author;
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$email   = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( (string) $_POST['email'] ) ) : $comment->comment_author_email;
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$content = isset( $_POST['content'] ) ? wp_kses_post( wp_unslash( (string) $_POST['content'] ) ) : $comment->comment_content;
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$rating  = isset( $_POST['rating'] ) ? absint( $_POST['rating'] ) : (int) get_comment_meta( $comment_id, 'rating', true );
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$status  = isset( $_POST['status'] ) ? sanitize_key( wp_unslash( (string) $_POST['status'] ) ) : (string) $comment->comment_approved;

				if ( '' === trim( $content ) ) {
					wp_send_json_error( array( 'message' => __( 'Review text cannot be empty.', 'wsp-elementor-product' ) ) );
				}

				$status_map = array(
					'1'        => '1',
					'approve'  => '1',
					'approved' => '1',
					'0'        => '0',
					'hold'     => '0',
					'pending'  => '0',
					'spam'     => 'spam',
					'trash'    => 'trash',
				);
				$final_status = $status_map[ $status ] ?? (string) $comment->comment_approved;

				$updated = wp_update_comment(
					array(
						'comment_ID'           => $comment_id,
						'comment_author'       => $author,
						'comment_author_email' => $email,
						'comment_content'      => $content,
						'comment_approved'     => $final_status,
					),
					true
				);

				if ( is_wp_error( $updated ) ) {
					wp_send_json_error( array( 'message' => wp_strip_all_tags( $updated->get_error_message() ) ) );
				}

				if ( $rating >= 1 && $rating <= 5 ) {
					update_comment_meta( $comment_id, 'rating', $rating );
				} elseif ( 0 === $rating ) {
					delete_comment_meta( $comment_id, 'rating' );
				}

				self::clear_product_transients( (int) $comment->comment_post_ID );
				$fresh = get_comment( $comment_id );

				wp_send_json_success(
					array(
						'comment_id'    => $comment_id,
						'author'        => $fresh ? $fresh->comment_author : $author,
						'email'         => $fresh ? $fresh->comment_author_email : $email,
						'raw_content'   => $fresh ? $fresh->comment_content : $content,
						'content_html'  => wp_kses_post( wpautop( $fresh ? $fresh->comment_content : $content ) ),
						'rating'        => $rating,
						'status'        => $fresh ? (string) $fresh->comment_approved : $final_status,
						'counts'        => self::get_dashboard_counts(),
						'pending_count' => self::get_pending_product_review_count(),
					)
				);
				break;

			case 'delete_media':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$comment_id    = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$attachment_id = isset( $_POST['media_id'] ) ? absint( $_POST['media_id'] ) : 0;
				if ( $comment_id <= 0 || $attachment_id <= 0 || ! current_user_can( 'edit_comment', $comment_id ) ) {
					wp_send_json_error( array( 'message' => __( 'Invalid attachment or permission denied.', 'wsp-elementor-product' ) ), 403 );
				}

				$ok = self::delete_single_review_media( $comment_id, $attachment_id );
				if ( ! $ok ) {
					wp_send_json_error( array( 'message' => __( 'Attachment was not found on this review.', 'wsp-elementor-product' ) ) );
				}

				wp_send_json_success(
					array(
						'comment_id' => $comment_id,
						'media_id'   => $attachment_id,
						'remaining'  => count( self::get_comment_media_ids( $comment_id ) ),
						'counts'     => self::get_dashboard_counts(),
					)
				);
				break;

			case 'delete_review':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$comment_id = isset( $_POST['comment_id'] ) ? absint( $_POST['comment_id'] ) : 0;
				if ( $comment_id <= 0 || ! current_user_can( 'edit_comment', $comment_id ) ) {
					wp_send_json_error( array( 'message' => __( 'Permission denied for deleting this review.', 'wsp-elementor-product' ) ), 403 );
				}
				$comment = get_comment( $comment_id );
				if ( ! $comment instanceof \WP_Comment || 'product' !== get_post_type( (int) $comment->comment_post_ID ) ) {
					wp_send_json_error( array( 'message' => __( 'Review not found.', 'wsp-elementor-product' ) ) );
				}

				$product_id = (int) $comment->comment_post_ID;
				self::delete_all_review_media( $comment_id );
				$deleted = wp_delete_comment( $comment_id, true );
				if ( ! $deleted ) {
					wp_send_json_error( array( 'message' => __( 'Failed to delete review.', 'wsp-elementor-product' ) ) );
				}
				self::clear_product_transients( $product_id );

				wp_send_json_success(
					array(
						'comment_id'    => $comment_id,
						'counts'        => self::get_dashboard_counts(),
						'pending_count' => self::get_pending_product_review_count(),
					)
				);
				break;

			case 'bulk':
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$bulk_action = isset( $_POST['bulk_action'] ) ? sanitize_key( wp_unslash( (string) $_POST['bulk_action'] ) ) : '';
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$raw_ids     = isset( $_POST['comment_ids'] ) && is_array( $_POST['comment_ids'] ) ? wp_unslash( $_POST['comment_ids'] ) : array();
				$comment_ids = array_values( array_unique( array_filter( array_map( 'absint', $raw_ids ) ) ) );

				if ( empty( $comment_ids ) || '' === $bulk_action ) {
					wp_send_json_error( array( 'message' => __( 'Please choose reviews and a bulk action.', 'wsp-elementor-product' ) ) );
				}

				$processed        = 0;
				$touched_products = array();

				foreach ( $comment_ids as $cid ) {
					if ( ! current_user_can( 'edit_comment', $cid ) ) {
						continue;
					}
					$c = get_comment( $cid );
					if ( ! $c instanceof \WP_Comment || 'product' !== get_post_type( (int) $c->comment_post_ID ) ) {
						continue;
					}
					$pid = (int) $c->comment_post_ID;

					if ( in_array( $bulk_action, array( 'approve', 'hold', 'spam', 'trash' ), true ) ) {
						if ( wp_set_comment_status( $cid, $bulk_action ) ) {
							++$processed;
							$touched_products[ $pid ] = true;
						}
					} elseif ( 'delete_media' === $bulk_action ) {
						self::delete_all_review_media( $cid );
						++$processed;
						$touched_products[ $pid ] = true;
					} elseif ( 'delete_forever' === $bulk_action ) {
						self::delete_all_review_media( $cid );
						if ( wp_delete_comment( $cid, true ) ) {
							++$processed;
							$touched_products[ $pid ] = true;
						}
					}
				}

				foreach ( array_keys( $touched_products ) as $pid ) {
					self::clear_product_transients( (int) $pid );
				}

				wp_send_json_success(
					array(
						'processed'     => $processed,
						'bulk_action'   => $bulk_action,
						'counts'        => self::get_dashboard_counts(),
						'pending_count' => self::get_pending_product_review_count(),
					)
				);
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Unknown moderation task.', 'wsp-elementor-product' ) ) );
		}
	}

	/**
	 * Render the Reviews & Media Moderation Dashboard admin screen.
	 */
	public static function render_dashboard_page(): void {
		if ( ! current_user_can( 'moderate_comments' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'wsp-elementor-product' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		$filters = array(
			'tab'        => isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'all',
			'product_id' => isset( $_GET['product_id'] ) ? absint( $_GET['product_id'] ) : 0,
			'rating'     => isset( $_GET['rating'] ) ? absint( $_GET['rating'] ) : 0,
			'media_type' => isset( $_GET['media_type'] ) ? sanitize_key( wp_unslash( (string) $_GET['media_type'] ) ) : 'all',
			'search'     => isset( $_GET['s'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET['s'] ) ) ) : '',
			'paged'      => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$counts          = self::get_dashboard_counts();
		$query           = self::query_dashboard_reviews( $filters );
		$reviews         = $query['items'];
		$total_items     = $query['total'];
		$total_pages     = $query['pages'];
		$products_filter = self::get_reviewed_products_list();
		$base_url        = admin_url( 'admin.php?page=' . self::MENU_SLUG );

		$strict_mod      = Plugin::is_review_moderation_required();
		$manual_mod      = ( '1' === (string) get_option( 'comment_moderation', '0' ) );
		$prev_approved   = ( '1' === (string) get_option( 'comment_previously_approved', '1' ) );
		$login_required  = (bool) get_option( 'comment_registration' );
		$verified_only   = ( 'yes' === (string) get_option( 'woocommerce_review_rating_verification_required', 'no' ) );

		$tabs = array(
			'all'        => array( 'label' => __( 'All Reviews', 'wsp-elementor-product' ), 'count' => $counts['all'] ),
			'pending'    => array( 'label' => __( 'Pending Approval', 'wsp-elementor-product' ), 'count' => $counts['pending'] ),
			'approved'   => array( 'label' => __( 'Approved', 'wsp-elementor-product' ), 'count' => $counts['approved'] ),
			'with_media' => array( 'label' => __( 'With Photos / Videos', 'wsp-elementor-product' ), 'count' => $counts['with_media'] ),
			'spam'       => array( 'label' => __( 'Spam', 'wsp-elementor-product' ), 'count' => $counts['spam'] ),
			'trash'      => array( 'label' => __( 'Trash', 'wsp-elementor-product' ), 'count' => $counts['trash'] ),
		);
		?>
		<div class="wrap wsp-adm-wrap">
			<?php
			if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ( current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' ) ) ) {
				echo '<div class="wsp-hub-wrap" style="margin:0 0 18px;padding:0;">';
				Admin_Hub::render_hub_header( self::MENU_SLUG );
				echo '</div>';
			}
			?>
			<div class="wsp-adm-header">
				<div>
					<h1 class="wsp-adm-title"><?php esc_html_e( 'Product Reviews & Media Moderation', 'wsp-elementor-product' ); ?></h1>
					<p class="wsp-adm-subtitle"><?php esc_html_e( 'Approve, edit, or permanently remove customer reviews and their uploaded photos & videos across your entire store.', 'wsp-elementor-product' ); ?></p>
				</div>
				<div class="wsp-adm-header-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-flex;align-items:center;">
						<?php wp_nonce_field( 'wsp_toggle_review_approval' ); ?>
						<input type="hidden" name="action" value="wsp_toggle_review_approval" />
						<button type="submit" class="button <?php echo $strict_mod ? 'button-primary' : ''; ?>">
							<span class="dashicons dashicons-<?php echo $strict_mod ? 'lock' : 'unlock'; ?>"></span>
							<?php echo $strict_mod ? esc_html__( 'Strict Pre-Approval: ON (Hide Until Approved)', 'wsp-elementor-product' ) : esc_html__( 'Strict Pre-Approval: OFF', 'wsp-elementor-product' ); ?>
						</button>
					</form>
					<a class="button" href="<?php echo esc_url( admin_url( 'edit-comments.php' ) ); ?>">
						<span class="dashicons dashicons-admin-comments"></span>
						<?php esc_html_e( 'WP Comments', 'wsp-elementor-product' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( admin_url( 'options-discussion.php' ) ); ?>">
						<span class="dashicons dashicons-admin-settings"></span>
						<?php esc_html_e( 'Discussion Rules', 'wsp-elementor-product' ); ?>
					</a>
					<a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=wc-settings&tab=products' ) ); ?>">
						<span class="dashicons dashicons-products"></span>
						<?php esc_html_e( 'WooCommerce Settings', 'wsp-elementor-product' ); ?>
					</a>
				</div>
			</div>

			<div class="wsp-adm-rules-bar">
				<span class="wsp-adm-rules-label"><?php esc_html_e( 'Active Review Moderation Rules:', 'wsp-elementor-product' ); ?></span>
				<span class="wsp-rule-pill <?php echo $strict_mod ? 'is-on' : 'is-off'; ?>">
					<?php echo $strict_mod ? esc_html__( 'Require Admin Approval (All Reviews): ON', 'wsp-elementor-product' ) : esc_html__( 'Require Admin Approval (All Reviews): OFF', 'wsp-elementor-product' ); ?>
				</span>
				<span class="wsp-rule-pill <?php echo $manual_mod ? 'is-on' : 'is-off'; ?>">
					<?php echo $manual_mod ? esc_html__( 'Manual Approval Required: ON', 'wsp-elementor-product' ) : esc_html__( 'Manual Approval Required: OFF', 'wsp-elementor-product' ); ?>
				</span>
				<span class="wsp-rule-pill <?php echo $prev_approved ? 'is-on' : 'is-off'; ?>">
					<?php echo $prev_approved ? esc_html__( 'Previously Approved Author: ON', 'wsp-elementor-product' ) : esc_html__( 'Previously Approved Author: OFF', 'wsp-elementor-product' ); ?>
				</span>
				<span class="wsp-rule-pill <?php echo $login_required ? 'is-on' : 'is-off'; ?>">
					<?php echo $login_required ? esc_html__( 'Login to Review: ON', 'wsp-elementor-product' ) : esc_html__( 'Login to Review: OFF', 'wsp-elementor-product' ); ?>
				</span>
				<span class="wsp-rule-pill <?php echo $verified_only ? 'is-on' : 'is-off'; ?>">
					<?php echo $verified_only ? esc_html__( 'Verified Buyers Only: ON', 'wsp-elementor-product' ) : esc_html__( 'Verified Buyers Only: OFF', 'wsp-elementor-product' ); ?>
				</span>
			</div>

			<div class="wsp-adm-notice" role="status" aria-live="polite" hidden></div>

			<?php
			$wp_cmt_counts = function_exists( 'wp_count_comments' ) ? wp_count_comments() : null;
			$wp_mod_total  = ( is_object( $wp_cmt_counts ) && isset( $wp_cmt_counts->moderated ) ) ? (int) $wp_cmt_counts->moderated : 0;
			$other_pending = max( 0, $wp_mod_total - (int) $counts['pending'] );
			if ( $other_pending > 0 ) :
				?>
				<div class="wsp-hub-notice is-warn" style="margin-bottom:14px;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;border-inline-start:4px solid #dc2626;background:#fef2f2;padding:10px 14px;border-radius:8px;">
					<span style="color:#991b1b;font-weight:600;">
						<?php
						printf(
							/* translators: %d: non-product pending comment count */
							esc_html__( '%d WordPress post/page comment(s) are also awaiting approval.', 'wsp-elementor-product' ),
							$other_pending
						);
						?>
					</span>
					<a href="<?php echo esc_url( admin_url( 'edit-comments.php?comment_status=moderated' ) ); ?>" class="button button-primary button-small">
						<?php esc_html_e( 'Moderate WP Comments', 'wsp-elementor-product' ); ?>
					</a>
				</div>
			<?php endif; ?>

			<nav class="wsp-adm-tabs" aria-label="<?php esc_attr_e( 'Review status filters', 'wsp-elementor-product' ); ?>">
				<?php foreach ( $tabs as $t_key => $t_info ) : ?>
					<?php
					$t_url     = add_query_arg(
						array(
							'page' => self::MENU_SLUG,
							'tab'  => $t_key,
						),
						admin_url( 'admin.php' )
					);
					$is_active = ( $filters['tab'] === $t_key );
					?>
					<a href="<?php echo esc_url( $t_url ); ?>" class="wsp-adm-tab <?php echo $is_active ? 'is-active' : ''; ?>" data-tab-key="<?php echo esc_attr( $t_key ); ?>">
						<span><?php echo esc_html( $t_info['label'] ); ?></span>
						<span class="wsp-adm-tab-count <?php echo ( 'pending' === $t_key && $t_info['count'] > 0 ) ? 'is-pending' : ''; ?>" data-count-key="<?php echo esc_attr( $t_key ); ?>">
							<?php echo esc_html( number_format_i18n( $t_info['count'] ) ); ?>
						</span>
					</a>
				<?php endforeach; ?>
			</nav>

			<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wsp-adm-filter-bar">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
				<input type="hidden" name="tab" value="<?php echo esc_attr( $filters['tab'] ); ?>" />

				<input type="search" name="s" value="<?php echo esc_attr( $filters['search'] ); ?>" class="wsp-adm-search" placeholder="<?php esc_attr_e( 'Search reviewer, email, text, or product...', 'wsp-elementor-product' ); ?>" />

				<select name="product_id" aria-label="<?php esc_attr_e( 'Filter by product', 'wsp-elementor-product' ); ?>">
					<option value="0"><?php esc_html_e( 'All Products', 'wsp-elementor-product' ); ?></option>
					<?php foreach ( $products_filter as $pid => $ptitle ) : ?>
						<option value="<?php echo esc_attr( (string) $pid ); ?>" <?php selected( $filters['product_id'], $pid ); ?>>
							<?php echo esc_html( $ptitle ); ?>
						</option>
					<?php endforeach; ?>
				</select>

				<select name="media_type" aria-label="<?php esc_attr_e( 'Filter by media type', 'wsp-elementor-product' ); ?>">
					<option value="all" <?php selected( $filters['media_type'], 'all' ); ?>><?php esc_html_e( 'All Media Types', 'wsp-elementor-product' ); ?></option>
					<option value="has_media" <?php selected( $filters['media_type'], 'has_media' ); ?>><?php esc_html_e( 'Has Photos or Videos', 'wsp-elementor-product' ); ?></option>
					<option value="photos" <?php selected( $filters['media_type'], 'photos' ); ?>><?php esc_html_e( 'Photos Only', 'wsp-elementor-product' ); ?></option>
					<option value="videos" <?php selected( $filters['media_type'], 'videos' ); ?>><?php esc_html_e( 'Videos Only', 'wsp-elementor-product' ); ?></option>
					<option value="no_media" <?php selected( $filters['media_type'], 'no_media' ); ?>><?php esc_html_e( 'Text Only (No Media)', 'wsp-elementor-product' ); ?></option>
				</select>

				<select name="rating" aria-label="<?php esc_attr_e( 'Filter by rating', 'wsp-elementor-product' ); ?>">
					<option value="0" <?php selected( $filters['rating'], 0 ); ?>><?php esc_html_e( 'All Ratings', 'wsp-elementor-product' ); ?></option>
					<?php for ( $r = 5; $r >= 1; $r-- ) : ?>
						<option value="<?php echo esc_attr( (string) $r ); ?>" <?php selected( $filters['rating'], $r ); ?>>
							<?php echo esc_html( sprintf( _n( '%d Star', '%d Stars', $r, 'wsp-elementor-product' ), $r ) ); ?>
						</option>
					<?php endfor; ?>
				</select>

				<button type="submit" class="button button-secondary"><?php esc_html_e( 'Filter', 'wsp-elementor-product' ); ?></button>
				<?php if ( $filters['product_id'] > 0 || $filters['rating'] > 0 || 'all' !== $filters['media_type'] || '' !== $filters['search'] ) : ?>
					<a class="button" href="<?php echo esc_url( add_query_arg( 'tab', $filters['tab'], $base_url ) ); ?>"><?php esc_html_e( 'Reset', 'wsp-elementor-product' ); ?></a>
				<?php endif; ?>
			</form>

			<div class="wsp-adm-bulk-bar">
				<label class="wsp-adm-select-all-label">
					<input type="checkbox" class="wsp-adm-select-all" />
					<span><?php esc_html_e( 'Select all on page', 'wsp-elementor-product' ); ?></span>
				</label>

				<div class="wsp-adm-bulk-controls">
					<select class="wsp-adm-bulk-select" aria-label="<?php esc_attr_e( 'Bulk actions', 'wsp-elementor-product' ); ?>">
						<option value=""><?php esc_html_e( 'Bulk Actions', 'wsp-elementor-product' ); ?></option>
						<option value="approve"><?php esc_html_e( 'Approve Selected', 'wsp-elementor-product' ); ?></option>
						<option value="hold"><?php esc_html_e( 'Unapprove (Hold) Selected', 'wsp-elementor-product' ); ?></option>
						<option value="spam"><?php esc_html_e( 'Mark as Spam', 'wsp-elementor-product' ); ?></option>
						<option value="trash"><?php esc_html_e( 'Move to Trash', 'wsp-elementor-product' ); ?></option>
						<option value="delete_media"><?php esc_html_e( 'Delete Attached Media Only (Keep Reviews)', 'wsp-elementor-product' ); ?></option>
						<option value="delete_forever"><?php esc_html_e( 'Delete Permanently (Reviews + All Media)', 'wsp-elementor-product' ); ?></option>
					</select>
					<button type="button" class="button button-primary wsp-adm-bulk-apply"><?php esc_html_e( 'Apply', 'wsp-elementor-product' ); ?></button>
				</div>

				<div class="wsp-adm-total-label">
					<?php
					echo esc_html(
						sprintf(
							/* translators: %s: total reviews count */
							_n( '%s review', '%s reviews', $total_items, 'wsp-elementor-product' ),
							number_format_i18n( $total_items )
						)
					);
					?>
				</div>
			</div>

			<?php if ( empty( $reviews ) ) : ?>
				<div class="wsp-adm-empty">
					<span class="dashicons dashicons-format-gallery"></span>
					<h3><?php esc_html_e( 'No matching product reviews found.', 'wsp-elementor-product' ); ?></h3>
					<p><?php esc_html_e( 'Try switching the status tab or resetting the active filters.', 'wsp-elementor-product' ); ?></p>
				</div>
			<?php else : ?>
				<div class="wsp-adm-list">
					<?php foreach ( $reviews as $rev ) : ?>
						<?php
						$cid          = (int) $rev->comment_ID;
						$pid          = (int) $rev->comment_post_ID;
						$status_raw   = (string) $rev->comment_approved;
						$rating       = (int) get_comment_meta( $cid, 'rating', true );
						$is_verified  = function_exists( 'wc_review_is_from_verified_owner' ) && wc_review_is_from_verified_owner( $cid );
						$media_items  = Plugin::get_review_media_items( $rev );
						$product_obj  = wc_get_product( $pid );
						$prod_title   = $product_obj instanceof \WC_Product ? $product_obj->get_name() : get_the_title( $pid );
						$prod_url     = get_permalink( $pid );
						$prod_edit    = get_edit_post_link( $pid );
						$prod_img     = $product_obj instanceof \WC_Product ? wp_get_attachment_image_url( $product_obj->get_image_id(), 'thumbnail' ) : '';
						$date_local   = ( ! empty( $rev->comment_date ) && '0000-00-00 00:00:00' !== $rev->comment_date ) ? $rev->comment_date : current_time( 'mysql' );
						$date_display = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $date_local ) );

						$status_class = 'is-pending';
						$status_text  = __( 'Pending', 'wsp-elementor-product' );
						if ( '1' === $status_raw ) {
							$status_class = 'is-approved';
							$status_text  = __( 'Approved', 'wsp-elementor-product' );
						} elseif ( 'spam' === $status_raw ) {
							$status_class = 'is-spam';
							$status_text  = __( 'Spam', 'wsp-elementor-product' );
						} elseif ( 'trash' === $status_raw ) {
							$status_class = 'is-trash';
							$status_text  = __( 'Trash', 'wsp-elementor-product' );
						}
						?>
						<article class="wsp-adm-card <?php echo esc_attr( $status_class ); ?>"
							data-comment-id="<?php echo esc_attr( (string) $cid ); ?>"
							data-status="<?php echo esc_attr( $status_raw ); ?>"
							data-author="<?php echo esc_attr( $rev->comment_author ); ?>"
							data-email="<?php echo esc_attr( $rev->comment_author_email ); ?>"
							data-rating="<?php echo esc_attr( (string) $rating ); ?>"
							data-content="<?php echo esc_attr( $rev->comment_content ); ?>">

							<div class="wsp-adm-card-check">
								<input type="checkbox" class="wsp-adm-row-check" value="<?php echo esc_attr( (string) $cid ); ?>" aria-label="<?php esc_attr_e( 'Select review', 'wsp-elementor-product' ); ?>" />
							</div>

							<div class="wsp-adm-card-main">
								<div class="wsp-adm-card-top">
									<div class="wsp-adm-author-block">
										<?php echo get_avatar( $rev, 42 ); ?>
										<div class="wsp-adm-author-meta">
											<div class="wsp-adm-author-line">
												<strong class="wsp-adm-author-name"><?php echo esc_html( $rev->comment_author ); ?></strong>
												<span class="wsp-adm-status-pill <?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_text ); ?></span>
												<?php if ( $is_verified ) : ?>
													<span class="wsp-adm-verified"><?php esc_html_e( 'Verified Buyer', 'wsp-elementor-product' ); ?></span>
												<?php endif; ?>
												<span class="wsp-adm-id-tag">#<?php echo esc_html( (string) $cid ); ?></span>
											</div>
											<div class="wsp-adm-subline">
												<span class="wsp-adm-email"><?php echo esc_html( $rev->comment_author_email ); ?></span>
												<span aria-hidden="true">&middot;</span>
												<time><?php echo esc_html( $date_display ); ?></time>
												<?php if ( ! empty( $rev->comment_author_IP ) ) : ?>
													<span aria-hidden="true">&middot;</span>
													<span><?php echo esc_html( $rev->comment_author_IP ); ?></span>
												<?php endif; ?>
											</div>
										</div>
									</div>

									<div class="wsp-adm-product-pill">
										<?php if ( $prod_img ) : ?>
											<img src="<?php echo esc_url( $prod_img ); ?>" alt="" />
										<?php endif; ?>
										<div>
											<a href="<?php echo esc_url( $prod_url ? $prod_url : '#' ); ?>" target="_blank" rel="noopener noreferrer" class="wsp-adm-prod-link">
												<?php echo esc_html( $prod_title ? $prod_title : '#' . $pid ); ?>
											</a>
											<?php if ( $prod_edit ) : ?>
												<div class="wsp-adm-prod-sub">
													<a href="<?php echo esc_url( $prod_edit ); ?>"><?php esc_html_e( 'Edit Product', 'wsp-elementor-product' ); ?></a>
												</div>
											<?php endif; ?>
										</div>
									</div>
								</div>

								<div class="wsp-adm-rating-row" data-rating-display="<?php echo esc_attr( (string) $rating ); ?>">
									<?php if ( $rating > 0 ) : ?>
										<span class="wsp-adm-stars" aria-label="<?php echo esc_attr( sprintf( _n( '%d star', '%d stars', $rating, 'wsp-elementor-product' ), $rating ) ); ?>">
											<?php for ( $s = 1; $s <= 5; $s++ ) : ?>
												<span class="dashicons <?php echo $s <= $rating ? 'dashicons-star-filled is-on' : 'dashicons-star-empty'; ?>"></span>
											<?php endfor; ?>
										</span>
									<?php endif; ?>
								</div>

								<div class="wsp-adm-content">
									<?php echo wp_kses_post( wpautop( $rev->comment_content ) ); ?>
								</div>

								<?php if ( ! empty( $media_items ) ) : ?>
									<div class="wsp-adm-media-grid">
										<?php foreach ( $media_items as $m_item ) : ?>
											<?php
											$m_payload = array(
												'id'         => $m_item['id'],
												'comment_id' => $cid,
												'type'       => $m_item['type'],
												'url'        => $m_item['full'],
												'mime'       => $m_item['mime'],
												'author'     => $rev->comment_author,
												'product'    => $prod_title,
											);
											?>
											<div class="wsp-adm-media-tile <?php echo 'video' === $m_item['type'] ? 'is-video' : 'is-image'; ?>" data-media-id="<?php echo esc_attr( (string) $m_item['id'] ); ?>">
												<button type="button"
													class="wsp-adm-media-preview"
													data-media-json="<?php echo esc_attr( (string) wp_json_encode( $m_payload ) ); ?>"
													aria-label="<?php esc_attr_e( 'Preview media', 'wsp-elementor-product' ); ?>">
													<?php if ( 'video' === $m_item['type'] ) : ?>
														<span class="wsp-adm-vid-thumb">
															<span class="dashicons dashicons-video-alt3"></span>
															<span><?php echo esc_html( strtoupper( pathinfo( $m_item['url'], PATHINFO_EXTENSION ) ?: 'VIDEO' ) ); ?></span>
														</span>
													<?php else : ?>
														<img src="<?php echo esc_url( $m_item['thumb'] ); ?>" alt="" loading="lazy" />
													<?php endif; ?>
												</button>
												<button type="button"
													class="wsp-adm-media-del"
													data-comment-id="<?php echo esc_attr( (string) $cid ); ?>"
													data-media-id="<?php echo esc_attr( (string) $m_item['id'] ); ?>"
													title="<?php esc_attr_e( 'Delete this photo/video from entire website', 'wsp-elementor-product' ); ?>"
													aria-label="<?php esc_attr_e( 'Delete this media', 'wsp-elementor-product' ); ?>">
													&times;
												</button>
											</div>
										<?php endforeach; ?>
									</div>
								<?php endif; ?>

								<div class="wsp-adm-actions">
									<?php if ( '1' === $status_raw ) : ?>
										<button type="button" class="button wsp-act-status" data-target-status="hold">
											<span class="dashicons dashicons-hidden"></span>
											<?php esc_html_e( 'Unapprove', 'wsp-elementor-product' ); ?>
										</button>
									<?php else : ?>
										<button type="button" class="button button-primary wsp-act-status" data-target-status="approve">
											<span class="dashicons dashicons-yes-alt"></span>
											<?php esc_html_e( 'Approve', 'wsp-elementor-product' ); ?>
										</button>
									<?php endif; ?>

									<button type="button" class="button wsp-act-edit">
										<span class="dashicons dashicons-edit"></span>
										<?php esc_html_e( 'Edit Review', 'wsp-elementor-product' ); ?>
									</button>

									<a class="button" href="<?php echo esc_url( get_edit_comment_link( $cid ) ?: admin_url( 'comment.php?action=editcomment&c=' . $cid ) ); ?>">
										<?php esc_html_e( 'WP Edit', 'wsp-elementor-product' ); ?>
									</a>

									<?php if ( 'spam' !== $status_raw ) : ?>
										<button type="button" class="button wsp-act-status" data-target-status="spam"><?php esc_html_e( 'Spam', 'wsp-elementor-product' ); ?></button>
									<?php endif; ?>

									<?php if ( 'trash' !== $status_raw ) : ?>
										<button type="button" class="button wsp-act-status" data-target-status="trash"><?php esc_html_e( 'Trash', 'wsp-elementor-product' ); ?></button>
									<?php endif; ?>

									<button type="button" class="button button-link-delete wsp-act-delete">
										<span class="dashicons dashicons-trash"></span>
										<?php esc_html_e( 'Delete Forever (+ Media)', 'wsp-elementor-product' ); ?>
									</button>
								</div>
							</div>
						</article>
					<?php endforeach; ?>
				</div>

				<?php if ( $total_pages > 1 ) : ?>
					<div class="wsp-adm-pagination">
						<?php
						echo wp_kses_post(
							paginate_links(
								array(
									'base'      => add_query_arg(
										array(
											'page'       => self::MENU_SLUG,
											'tab'        => $filters['tab'],
											'product_id' => $filters['product_id'] ?: false,
											'rating'     => $filters['rating'] ?: false,
											'media_type' => 'all' !== $filters['media_type'] ? $filters['media_type'] : false,
											's'          => '' !== $filters['search'] ? $filters['search'] : false,
											'paged'      => '%#%',
										),
										admin_url( 'admin.php' )
									),
									'format'    => '',
									'current'   => $filters['paged'],
									'total'     => $total_pages,
									'prev_text' => '&laquo;',
									'next_text' => '&raquo;',
								)
							)
						);
						?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>

		<!-- Edit Review Modal -->
		<div class="wsp-adm-modal wsp-adm-edit-modal" hidden role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Edit Review', 'wsp-elementor-product' ); ?>">
			<div class="wsp-adm-modal-backdrop" data-adm-close></div>
			<div class="wsp-adm-modal-card">
				<div class="wsp-adm-modal-head">
					<h2><?php esc_html_e( 'Edit Customer Review', 'wsp-elementor-product' ); ?></h2>
					<button type="button" class="wsp-adm-modal-close" data-adm-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">&times;</button>
				</div>
				<form class="wsp-adm-edit-form">
					<input type="hidden" name="comment_id" class="wsp-ed-cid" value="" />
					<div class="wsp-ed-grid">
						<p>
							<label for="wsp-ed-author"><?php esc_html_e( 'Author Name', 'wsp-elementor-product' ); ?></label>
							<input id="wsp-ed-author" type="text" name="author" class="regular-text wsp-ed-author" required />
						</p>
						<p>
							<label for="wsp-ed-email"><?php esc_html_e( 'Author Email', 'wsp-elementor-product' ); ?></label>
							<input id="wsp-ed-email" type="email" name="email" class="regular-text wsp-ed-email" />
						</p>
						<p>
							<label for="wsp-ed-rating"><?php esc_html_e( 'Star Rating', 'wsp-elementor-product' ); ?></label>
							<select id="wsp-ed-rating" name="rating" class="wsp-ed-rating">
								<option value="0"><?php esc_html_e( 'No Rating', 'wsp-elementor-product' ); ?></option>
								<?php for ( $sr = 5; $sr >= 1; $sr-- ) : ?>
									<option value="<?php echo esc_attr( (string) $sr ); ?>"><?php echo esc_html( sprintf( _n( '%d Star', '%d Stars', $sr, 'wsp-elementor-product' ), $sr ) ); ?></option>
								<?php endfor; ?>
							</select>
						</p>
						<p>
							<label for="wsp-ed-status"><?php esc_html_e( 'Moderation Status', 'wsp-elementor-product' ); ?></label>
							<select id="wsp-ed-status" name="status" class="wsp-ed-status">
								<option value="1"><?php esc_html_e( 'Approved', 'wsp-elementor-product' ); ?></option>
								<option value="0"><?php esc_html_e( 'Pending', 'wsp-elementor-product' ); ?></option>
								<option value="spam"><?php esc_html_e( 'Spam', 'wsp-elementor-product' ); ?></option>
								<option value="trash"><?php esc_html_e( 'Trash', 'wsp-elementor-product' ); ?></option>
							</select>
						</p>
					</div>
					<p>
						<label for="wsp-ed-content"><?php esc_html_e( 'Review Text', 'wsp-elementor-product' ); ?></label>
						<textarea id="wsp-ed-content" name="content" rows="5" class="large-text wsp-ed-content" required></textarea>
					</p>
					<div class="wsp-ed-media-wrap" hidden>
						<label><?php esc_html_e( 'Attached Media (Click × to delete permanently)', 'wsp-elementor-product' ); ?></label>
						<div class="wsp-ed-media-list"></div>
					</div>
					<div class="wsp-adm-modal-foot">
						<button type="button" class="button" data-adm-close><?php esc_html_e( 'Cancel', 'wsp-elementor-product' ); ?></button>
						<button type="submit" class="button button-primary wsp-ed-save"><?php esc_html_e( 'Save Changes', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>
			</div>
		</div>

		<!-- Media Preview Lightbox Modal -->
		<div class="wsp-adm-modal wsp-adm-lightbox" hidden role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Media Preview', 'wsp-elementor-product' ); ?>">
			<div class="wsp-adm-modal-backdrop" data-adm-close></div>
			<div class="wsp-adm-lb-card">
				<button type="button" class="wsp-adm-modal-close" data-adm-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">&times;</button>
				<div class="wsp-adm-lb-stage"></div>
				<div class="wsp-adm-lb-bar">
					<div class="wsp-adm-lb-meta">
						<strong class="wsp-adm-lb-author"></strong>
						<span class="wsp-adm-lb-prod"></span>
					</div>
					<button type="button" class="button button-link-delete wsp-adm-lb-delete">
						<span class="dashicons dashicons-trash"></span>
						<?php esc_html_e( 'Delete This Media Permanently', 'wsp-elementor-product' ); ?>
					</button>
				</div>
			</div>
		</div>
		<?php
	}
}
