<?php
/**
 * Shoppable stories (C2).
 *
 * Instagram-style "stories" for products and collections: an avatar rail that
 * opens a full-screen, swipeable viewer with timed slides, progress segments,
 * per-slide product cards and an add-to-cart action. Seen state is tracked in
 * localStorage so returning shoppers only see what is new.
 *
 * Shortcodes:
 *   [veltron_stories]                      — all published story sets
 *   [veltron_stories id="12,15"]           — specific sets
 *   [veltron_stories product="true"]       — stories attached to the current product
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Stories {

	const MENU_SLUG = 'wsp-stories';
	const CPT       = 'wsp_story';
	const OPTION      = 'wsp_stories_cfg';
	const NONCE     = 'wsp_stories_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_cpt' ), 6 );
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 40 );
		add_shortcode( 'veltron_stories', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wsp_stories', array( __CLASS__, 'shortcode' ) );

		add_action( 'wp_ajax_wsp_story_add_to_cart', array( __CLASS__, 'ajax_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_wsp_story_add_to_cart', array( __CLASS__, 'ajax_add_to_cart' ) );

		if ( is_admin() ) {
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
			add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save_story' ), 10, 2 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'admin_post_wsp_stories_save_cfg', array( __CLASS__, 'handle_save_cfg' ) );
		add_action( 'woocommerce_before_main_content', array( __CLASS__, 'maybe_auto_render' ), 8 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'maybe_auto_render' ), 45 );
	}

	/**
	 * Story settings.
	 *
	 * Auto-placement is off by default: a plugin must never quietly insert a
	 * block into a shop that was already designed without one.
	 *
	 * @return array<string, string>
	 */
	public static function config(): array {
		$defaults = array(
			'auto_place' => 'no',
			'auto_where' => 'shop',
		);
		$saved = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Persist the automatic-placement settings.
	 *
	 * @return void
	 */
	public static function handle_save_cfg(): void {
		Suite_Util::require_cap();
		check_admin_referer( self::OPTION );

		$cfg = array(
			'auto_place' => empty( $_POST['auto_place'] ) ? 'no' : 'yes',
			'auto_where' => isset( $_POST['auto_where'] ) ? sanitize_key( wp_unslash( (string) $_POST['auto_where'] ) ) : 'shop',
		);
		if ( ! in_array( $cfg['auto_where'], array( 'shop', 'product', 'both' ), true ) ) {
			$cfg['auto_where'] = 'shop';
		}
		update_option( self::OPTION, $cfg, false );
		Suite_Util::purge_caches( 'Veltron stories placement updated' );

		wp_safe_redirect( add_query_arg( 'wsp_state', 'saved', admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) );
		exit;
	}


	/**
	 * Story set CPT (public so it can be queried, but not independently browsable).
	 */
	public static function register_cpt(): void {
		register_post_type(
			self::CPT,
			array(
				'labels'       => array(
					'name'          => __( 'Stories', 'wsp-elementor-product' ),
					'singular_name' => __( 'Story set', 'wsp-elementor-product' ),
					'add_new_item'  => __( 'Add story set', 'wsp-elementor-product' ),
					'edit_item'     => __( 'Edit story set', 'wsp-elementor-product' ),
				),
				'public'       => false,
				'show_ui'      => true,
				'show_in_menu' => false,
				'supports'     => array( 'title', 'thumbnail' ),
				'capability_type' => 'post',
				'map_meta_cap' => true,
			)
		);
	}

	/**
	 * Register admin page.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Shoppable Stories', 'wsp-elementor-product' ),
			__( 'Stories', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * All story sets with their slides.
	 *
	 * @param array<int, int> $ids Optional explicit ids.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sets( array $ids = array() ): array {
		$args = array(
			'post_type'      => self::CPT,
			'post_status'    => 'publish',
			'posts_per_page' => 12,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);
		if ( ! empty( $ids ) ) {
			$args['post__in'] = array_map( 'intval', $ids );
			$args['orderby']  = 'post__in';
		}
		$posts = get_posts( $args );
		$out   = array();
		foreach ( $posts as $post ) {
			$slides = self::slides( (int) $post->ID );
			if ( empty( $slides ) ) {
				continue;
			}
			$cover = get_the_post_thumbnail_url( $post, 'thumbnail' );
			if ( ! $cover && ! empty( $slides[0]['image'] ) ) {
				$cover = (string) $slides[0]['image'];
			}
			$out[] = array(
				'id'     => (int) $post->ID,
				'title'  => get_the_title( $post ),
				'cover'  => (string) $cover,
				'slides' => $slides,
			);
		}
		return $out;
	}

	/**
	 * Slides stored on a story set.
	 *
	 * @param int $post_id Post id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function slides( int $post_id ): array {
		$raw = get_post_meta( $post_id, '_wsp_slides', true );
		$raw = is_array( $raw ) ? $raw : array();
		$out = array();
		foreach ( $raw as $slide ) {
			if ( ! is_array( $slide ) || empty( $slide['image'] ) ) {
				continue;
			}
			$product_id = (int) ( $slide['product_id'] ?? 0 );
			$card       = $product_id > 0 && class_exists( __NAMESPACE__ . '\\AI_Catalog' ) ? AI_Catalog::card( $product_id, '' ) : null;
			$out[]      = array(
				'image'      => (string) $slide['image'],
				'caption'    => (string) ( $slide['caption'] ?? '' ),
				'cta'        => (string) ( $slide['cta'] ?? __( 'Shop now', 'wsp-elementor-product' ) ),
				'link'       => (string) ( $slide['link'] ?? '' ),
				'duration'   => max( 2, min( 20, (int) ( $slide['duration'] ?? 5 ) ) ),
				'product_id' => $product_id,
				'product'    => $card,
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Front-end markup
	 * ------------------------------------------------------------------ */

	/**
	 * Auto-placement: draw the story rail on the shop and product pages.
	 *
	 * The shortcode works, but a story set that nobody pasted a shortcode for
	 * is invisible — which is exactly what happens after "Add story set". This
	 * renders a compact rail automatically when the shop owner has switched
	 * auto-placement on (default off, so an existing layout never changes
	 * under them).
	 *
	 * @return void
	 */
	public static function maybe_auto_render(): void {
		$cfg = self::config();
		if ( 'yes' !== (string) ( $cfg['auto_place'] ?? 'no' ) ) {
			return;
		}
		if ( is_admin() || is_feed() || wp_doing_ajax() || is_embed() ) {
			return;
		}

		$where = (string) ( $cfg['auto_where'] ?? 'shop' );
		$show  = false;
		if ( 'shop' === $where && function_exists( 'is_shop' ) && ( is_shop() || is_product_category() ) ) {
			$show = true;
		} elseif ( 'product' === $where && function_exists( 'is_product' ) && is_product() ) {
			$show = true;
		} elseif ( 'both' === $where ) {
			$show = ( function_exists( 'is_shop' ) && ( is_shop() || is_product_category() ) )
				|| ( function_exists( 'is_product' ) && is_product() );
		}

		if ( ! $show ) {
			return;
		}

		$sets = self::sets();
		if ( empty( $sets ) ) {
			return;
		}

		echo '<div class="wsp-stories-auto">';
		// The shortcode already handles escaping and asset loading.
		echo self::shortcode( array( 'limit' => 10 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</div>';
	}

	/**
	 * Register (not enqueue) assets so shortcode/CSS-only pages stay light.
	 */
	public static function register_assets(): void {
		$ver = WSP_VERSION . '.1';
		wp_register_style( 'wsp-stories', WSP_PLUGIN_URL . 'assets/css/wsp-stories.css', array(), $ver );
		wp_register_script( 'wsp-stories', WSP_PLUGIN_URL . 'assets/js/wsp-stories.js', array(), $ver, true );
	}

	/**
	 * Shortcode renderer.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'id'      => '',
				'product' => 'no',
				'label'   => __( 'Stories', 'wsp-elementor-product' ),
				'limit'   => 8,
			),
			(array) $atts,
			'veltron_stories'
		);

		$ids = array();
		if ( '' !== (string) $atts['id'] ) {
			$ids = array_map( 'absint', preg_split( '/[\s,]+/', (string) $atts['id'] ) );
		}
		$sets = self::sets( $ids );

		if ( 'yes' === $atts['product'] ) {
			$pid = (int) get_queried_object_id();
			$sets = array_values(
				array_filter(
					$sets,
					static function ( $set ) use ( $pid ) {
						foreach ( $set['slides'] as $slide ) {
							if ( (int) $slide['product_id'] === $pid ) {
								return true;
							}
						}
						return false;
					}
				)
			);
		}

		$sets = array_slice( $sets, 0, max( 1, (int) $atts['limit'] ) );
		if ( empty( $sets ) ) {
			return '';
		}

		wp_enqueue_style( 'wsp-stories' );
		wp_enqueue_script( 'wsp-stories' );

		$payload = array(
			'sets'    => $sets,
			'i18n'    => array(
				'close'    => __( 'Close', 'wsp-elementor-product' ),
				'next'     => __( 'Next story', 'wsp-elementor-product' ),
				'prev'     => __( 'Previous story', 'wsp-elementor-product' ),
				'seen'     => __( 'Seen', 'wsp-elementor-product' ),
				'addToCart' => __( 'Add to cart', 'wsp-elementor-product' ),
				'mute'     => __( 'Mute', 'wsp-elementor-product' ),
			),
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'wsp_ajax_nonce' ),
			'rtl'     => is_rtl(),
		);

		ob_start();
		?>
		<section class="wsp-stories" data-wsp-stories="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>" aria-label="<?php esc_attr_e( 'Product stories', 'wsp-elementor-product' ); ?>">
			<?php if ( '' !== (string) $atts['label'] ) : ?>
				<h2 class="wsp-stories-label"><?php echo esc_html( (string) $atts['label'] ); ?></h2>
			<?php endif; ?>
			<div class="wsp-stories-rail" role="list">
				<?php foreach ( $sets as $index => $set ) : ?>
					<button type="button" class="wsp-story-item" role="listitem" data-set="<?php echo (int) $index; ?>" aria-label="<?php echo esc_attr( (string) $set['title'] ); ?>">
						<span class="wsp-story-ring">
							<?php if ( ! empty( $set['cover'] ) ) : ?>
								<img src="<?php echo esc_url( (string) $set['cover'] ); ?>" alt="" loading="lazy" />
							<?php else : ?>
								<span class="wsp-story-dot"></span>
							<?php endif; ?>
						</span>
						<span class="wsp-story-name"><?php echo esc_html( wp_trim_words( (string) $set['title'], 4, '…' ) ); ?></span>
					</button>
				<?php endforeach; ?>
			</div>

			<div class="wsp-story-viewer" hidden>
				<div class="wsp-story-backdrop" data-wsp-close></div>
				<div class="wsp-story-frame" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Story viewer', 'wsp-elementor-product' ); ?>">
					<div class="wsp-story-progress" aria-hidden="true"></div>
					<button type="button" class="wsp-story-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close stories', 'wsp-elementor-product' ); ?>">×</button>
					<button type="button" class="wsp-story-nav is-prev" data-wsp-prev aria-label="<?php esc_attr_e( 'Previous story', 'wsp-elementor-product' ); ?>"></button>
					<button type="button" class="wsp-story-nav is-next" data-wsp-next aria-label="<?php esc_attr_e( 'Next story', 'wsp-elementor-product' ); ?>"></button>
					<div class="wsp-story-stage"></div>
				</div>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: add a story product to the cart.
	 */
	public static function ajax_add_to_cart(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$product_id = absint( $_POST['product_id'] ?? 0 );
		$product    = $product_id > 0 ? wc_get_product( $product_id ) : null;
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			wp_send_json_error( array( 'message' => 'unavailable' ), 400 );
		}
		if ( ! $product->is_type( 'simple' ) ) {
			wp_send_json_success(
				array(
					'redirect' => $product->get_permalink(),
					'message'  => __( 'Choose your options on the product page.', 'wsp-elementor-product' ),
				)
			);
		}
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->add_to_cart( $product_id, 1 );
			WC()->cart->calculate_totals();
			wp_send_json_success(
				array(
					'cart_url' => wc_get_cart_url(),
					'count'    => WC()->cart->get_cart_contents_count(),
					'total'    => wp_strip_all_tags( WC()->cart->get_cart_subtotal() ),
				)
			);
		}
		wp_send_json_error( array( 'message' => 'cart_unavailable' ), 500 );
	}

	/* ---------------------------------------------------------------------
	 * Admin: meta box on the story CPT
	 * ------------------------------------------------------------------ */

	/**
	 * Asset loader for the CPT editor screen.
	 *
	 * @param string $hook Admin hook.
	 */
	public static function admin_assets( $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || self::CPT !== $screen->post_type ) {
			return;
		}
		wp_enqueue_media();
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), WSP_VERSION . '.1' );
		wp_enqueue_style( 'wsp-stories-admin', WSP_PLUGIN_URL . 'assets/css/wsp-stories-admin.css', array( 'wsp-suite' ), WSP_VERSION . '.1' );
		wp_enqueue_script( 'wsp-stories-admin', WSP_PLUGIN_URL . 'assets/js/wsp-stories-admin.js', array( 'jquery' ), WSP_VERSION . '.1', true );
	}

	/**
	 * Meta box for slides.
	 */
	public static function add_meta_box(): void {
		add_meta_box(
			'wsp_story_slides',
			__( 'Story slides', 'wsp-elementor-product' ),
			array( __CLASS__, 'render_meta_box' ),
			self::CPT,
			'normal',
			'high'
		);
	}

	/**
	 * Meta box markup.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_meta_box( $post ): void {
		wp_nonce_field( self::NONCE, 'wsp_stories_nonce_field' );
		$slides = get_post_meta( (int) $post->ID, '_wsp_slides', true );
		$slides = is_array( $slides ) ? $slides : array();
		if ( empty( $slides ) ) {
			$slides = array( array( 'image' => '', 'caption' => '', 'cta' => '', 'link' => '', 'duration' => 5, 'product_id' => 0 ) );
		}
		$products = class_exists( __NAMESPACE__ . '\\Suite_Util' ) ? Suite_Util::search_products( '', 80 ) : array();
		?>
		<div class="wsp-slides" id="wsp-slides" data-next-index="<?php echo count( $slides ); ?>">
			<p class="description"><?php esc_html_e( 'Each slide: image (9:16 works best), optional caption, a product card and a call-to-action. Slides advance automatically.', 'wsp-elementor-product' ); ?></p>
			<?php foreach ( $slides as $i => $slide ) : ?>
				<div class="wsp-slide" data-index="<?php echo (int) $i; ?>">
					<div class="wsp-slide-image">
						<input type="hidden" name="slides[<?php echo (int) $i; ?>][image]" class="wsp-slide-image-input" value="<?php echo esc_attr( (string) ( $slide['image'] ?? '' ) ); ?>" />
						<button type="button" class="button wsp-slide-image-pick"><?php esc_html_e( 'Choose image', 'wsp-elementor-product' ); ?></button>
						<button type="button" class="button-link-delete wsp-slide-image-clear"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></button>
						<img class="wsp-slide-preview" src="<?php echo esc_url( (string) ( $slide['image'] ?? '' ) ); ?>" alt="" <?php echo empty( $slide['image'] ) ? 'hidden' : ''; ?> />
					</div>
					<div class="wsp-slide-fields">
						<p>
							<label><?php esc_html_e( 'Caption', 'wsp-elementor-product' ); ?>
								<input type="text" name="slides[<?php echo (int) $i; ?>][caption]" value="<?php echo esc_attr( (string) ( $slide['caption'] ?? '' ) ); ?>" />
							</label>
						</p>
						<p>
							<label><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?>
								<select name="slides[<?php echo (int) $i; ?>][product_id]">
									<option value="0"><?php esc_html_e( '— none —', 'wsp-elementor-product' ); ?></option>
									<?php foreach ( $products as $product ) : ?>
										<option value="<?php echo (int) $product['id']; ?>" <?php selected( (int) ( $slide['product_id'] ?? 0 ), (int) $product['id'] ); ?>><?php echo esc_html( (string) $product['title'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</label>
						</p>
						<p>
							<label><?php esc_html_e( 'CTA label', 'wsp-elementor-product' ); ?>
								<input type="text" name="slides[<?php echo (int) $i; ?>][cta]" value="<?php echo esc_attr( (string) ( $slide['cta'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Shop now', 'wsp-elementor-product' ); ?>" />
							</label>
						</p>
						<p>
							<label><?php esc_html_e( 'Link (if no product)', 'wsp-elementor-product' ); ?>
								<input type="url" name="slides[<?php echo (int) $i; ?>][link]" value="<?php echo esc_attr( (string) ( $slide['link'] ?? '' ) ); ?>" />
							</label>
						</p>
						<p>
							<label><?php esc_html_e( 'Duration (seconds)', 'wsp-elementor-product' ); ?>
								<input type="number" min="2" max="20" name="slides[<?php echo (int) $i; ?>][duration]" value="<?php echo esc_attr( (string) ( $slide['duration'] ?? 5 ) ); ?>" />
							</label>
						</p>
					</div>
					<button type="button" class="button-link-delete wsp-slide-remove"><?php esc_html_e( 'Delete slide', 'wsp-elementor-product' ); ?></button>
				</div>
			<?php endforeach; ?>
			<p><button type="button" class="button" id="wsp-slide-add"><?php esc_html_e( '+ Add slide', 'wsp-elementor-product' ); ?></button></p>
			<template id="wsp-slide-template">
				<div class="wsp-slide" data-index="__i__">
					<div class="wsp-slide-image">
						<input type="hidden" name="slides[__i__][image]" class="wsp-slide-image-input" value="" />
						<button type="button" class="button wsp-slide-image-pick"><?php esc_html_e( 'Choose image', 'wsp-elementor-product' ); ?></button>
						<button type="button" class="button-link-delete wsp-slide-image-clear"><?php esc_html_e( 'Remove', 'wsp-elementor-product' ); ?></button>
						<img class="wsp-slide-preview" src="" alt="" hidden />
					</div>
					<div class="wsp-slide-fields">
						<p><label><?php esc_html_e( 'Caption', 'wsp-elementor-product' ); ?><input type="text" name="slides[__i__][caption]" value="" /></label></p>
						<p><label><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?>
							<select name="slides[__i__][product_id]"><option value="0">—</option>
							<?php foreach ( $products as $product ) : ?>
								<option value="<?php echo (int) $product['id']; ?>"><?php echo esc_html( (string) $product['title'] ); ?></option>
							<?php endforeach; ?>
							</select></label></p>
						<p><label><?php esc_html_e( 'CTA label', 'wsp-elementor-product' ); ?><input type="text" name="slides[__i__][cta]" value="" /></label></p>
						<p><label><?php esc_html_e( 'Link (if no product)', 'wsp-elementor-product' ); ?><input type="url" name="slides[__i__][link]" value="" /></label></p>
						<p><label><?php esc_html_e( 'Duration (seconds)', 'wsp-elementor-product' ); ?><input type="number" min="2" max="20" name="slides[__i__][duration]" value="5" /></label></p>
					</div>
					<button type="button" class="button-link-delete wsp-slide-remove"><?php esc_html_e( 'Delete slide', 'wsp-elementor-product' ); ?></button>
				</div>
			</template>
		</div>
		<?php
	}

	/**
	 * Persist slides on save.
	 *
	 * @param int      $post_id Post id.
	 * @param \WP_Post $post    Post.
	 */
	public static function save_story( $post_id, $post = null ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['wsp_stories_nonce_field'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( (string) $_POST['wsp_stories_nonce_field'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}
		$raw    = isset( $_POST['slides'] ) ? (array) wp_unslash( $_POST['slides'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$slides = array();
		foreach ( $raw as $slide ) {
			if ( ! is_array( $slide ) ) {
				continue;
			}
			$image = esc_url_raw( (string) ( $slide['image'] ?? '' ) );
			if ( '' === $image ) {
				continue;
			}
			$slides[] = array(
				'image'      => $image,
				'caption'    => sanitize_text_field( (string) ( $slide['caption'] ?? '' ) ),
				'cta'        => sanitize_text_field( (string) ( $slide['cta'] ?? '' ) ),
				'link'       => esc_url_raw( (string) ( $slide['link'] ?? '' ) ),
				'duration'   => max( 2, min( 20, (int) ( $slide['duration'] ?? 5 ) ) ),
				'product_id' => absint( $slide['product_id'] ?? 0 ),
			);
		}
		update_post_meta( (int) $post_id, '_wsp_slides', array_slice( $slides, 0, 12 ) );
	}

	/* ---------------------------------------------------------------------
	 * Admin page: list + quick create
	 * ------------------------------------------------------------------ */

	/**
	 * Admin page.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$sets = get_posts(
			array(
				'post_type'      => self::CPT,
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 60,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		$cfg = self::config();

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Shoppable Stories', 'wsp-elementor-product' ),
			__( 'Full-screen, timed story slides with product cards. Place [veltron_stories] anywhere, or let the plugin place them for you below.', 'wsp-elementor-product' ),
			__( 'Experience', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card" style="margin-bottom:18px">
			<input type="hidden" name="action" value="wsp_stories_save_cfg" />
			<?php wp_nonce_field( self::OPTION ); ?>
			<h2 style="margin-top:0"><?php esc_html_e( 'Automatic placement', 'wsp-elementor-product' ); ?></h2>
			<p class="wsp-suite-hint"><?php esc_html_e( 'Turn this on and the story rail appears on the shop and/or product pages without any shortcode. It stays off until you ask for it, so an existing layout is never changed underneath you.', 'wsp-elementor-product' ); ?></p>
			<div class="wsp-suite-fields">
				<label class="wsp-suite-field">
					<span class="wsp-suite-field-label"><?php esc_html_e( 'Show stories automatically', 'wsp-elementor-product' ); ?></span>
					<span class="wsp-toggle"><input type="checkbox" name="auto_place" value="yes" <?php checked( 'yes', (string) $cfg['auto_place'] ); ?> /><span class="wsp-toggle-track"></span></span>
				</label>
				<label class="wsp-suite-field">
					<span class="wsp-suite-field-label"><?php esc_html_e( 'Where', 'wsp-elementor-product' ); ?></span>
					<select name="auto_where">
						<option value="shop" <?php selected( 'shop', (string) $cfg['auto_where'] ); ?>><?php esc_html_e( 'Shop & category pages', 'wsp-elementor-product' ); ?></option>
						<option value="product" <?php selected( 'product', (string) $cfg['auto_where'] ); ?>><?php esc_html_e( 'Product pages', 'wsp-elementor-product' ); ?></option>
						<option value="both" <?php selected( 'both', (string) $cfg['auto_where'] ); ?>><?php esc_html_e( 'Both', 'wsp-elementor-product' ); ?></option>
					</select>
				</label>
			</div>
			<p><button type="submit" class="button button-primary"><?php esc_html_e( 'Save placement', 'wsp-elementor-product' ); ?></button></p>
		</form>
		<div class="wsp-suite-grid is-2">
			<div class="wsp-suite-card is-flush">
				<div class="wsp-suite-card-head">
					<h2 style="margin:0"><?php esc_html_e( 'Story sets', 'wsp-elementor-product' ); ?></h2>
					<a class="wsp-suite-btn is-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . self::CPT ) ); ?>"><?php esc_html_e( '+ New story set', 'wsp-elementor-product' ); ?></a>
				</div>
				<?php if ( empty( $sets ) ) : ?>
					<div style="padding:20px">
						<div class="wsp-suite-empty">
							<p><?php esc_html_e( 'No story sets yet. Create one, add 3–6 slides, then place the shortcode where shoppers should see it.', 'wsp-elementor-product' ); ?></p>
						</div>
					</div>
				<?php else : ?>
					<table class="wsp-suite-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Story set', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'Slides', 'wsp-elementor-product' ); ?></th>
								<th><?php esc_html_e( 'State', 'wsp-elementor-product' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $sets as $set ) : ?>
								<?php $slides = self::slides( (int) $set->ID ); ?>
								<tr>
									<td>
										<div style="display:flex;align-items:center;gap:9px">
											<?php if ( has_post_thumbnail( $set ) ) : ?>
												<?php echo get_the_post_thumbnail( $set, array( 34, 34 ), array( 'style' => 'border-radius:8px;object-fit:cover' ) ); ?>
											<?php endif; ?>
											<strong><?php echo esc_html( get_the_title( $set ) ); ?></strong>
										</div>
									</td>
									<td class="is-num"><?php echo count( $slides ); ?></td>
									<td>
										<span class="wsp-suite-pill <?php echo 'publish' === $set->post_status ? 'is-on' : 'is-off'; ?>">
											<?php echo 'publish' === $set->post_status ? esc_html__( 'Live', 'wsp-elementor-product' ) : esc_html__( 'Draft', 'wsp-elementor-product' ); ?>
										</span>
									</td>
									<td class="is-actions">
										<a class="wsp-suite-btn" href="<?php echo esc_url( get_edit_post_link( (int) $set->ID ) ); ?>"><?php esc_html_e( 'Edit slides', 'wsp-elementor-product' ); ?></a>
										<a class="wsp-suite-btn" href="<?php echo esc_url( (string) get_permalink( (int) $set->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'View', 'wsp-elementor-product' ); ?></a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<aside>
				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'Place it', 'wsp-elementor-product' ); ?></h3>
					<p class="wsp-suite-desc"><?php esc_html_e( 'Shortcodes and Elementor-friendly HTML:', 'wsp-elementor-product' ); ?></p>
					<table class="wsp-suite-table">
						<tbody>
							<tr><td><code class="wsp-suite-code">[veltron_stories]</code></td><td class="wsp-suite-hint"><?php esc_html_e( 'All live sets', 'wsp-elementor-product' ); ?></td></tr>
							<tr><td><code class="wsp-suite-code">[veltron_stories id="12,15"]</code></td><td class="wsp-suite-hint"><?php esc_html_e( 'Specific sets', 'wsp-elementor-product' ); ?></td></tr>
							<tr><td><code class="wsp-suite-code">[veltron_stories product="yes"]</code></td><td class="wsp-suite-hint"><?php esc_html_e( 'Stories for the current product', 'wsp-elementor-product' ); ?></td></tr>
						</tbody>
					</table>
				</div>
				<div class="wsp-suite-card is-accent">
					<h3><?php esc_html_e( 'Craft notes', 'wsp-elementor-product' ); ?></h3>
					<ul class="wsp-suite-hint" style="padding-inline-start:16px">
						<li><?php esc_html_e( 'Use 9:16 images at least 1080 px wide.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( '3–6 slides per set; 5 seconds each reads naturally.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Attach a product to make the last slide a one-tap add-to-cart.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Seen stories dim automatically for returning shoppers.', 'wsp-elementor-product' ); ?></li>
					</ul>
				</div>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
