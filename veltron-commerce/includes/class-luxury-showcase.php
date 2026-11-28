<?php
/**
 * Integrated Likadeo Luxury Product Showcase Engine (Grid & Carousel v8.0) & Admin_Hub Governance.
 *
 * Takes full plugin ownership of `likadeo_ultimate_products` (`Likadeo Luxury Products (Grid & Carousel)`)
 * while preserving every style preset (`studio`, `maison`, `arch`, `cameo`, `float`), swatch-to-variation
 * resolution, photo-bottom qty dock, 3D tilt, carousel engine, and `likadeo_add_to_cart` AJAX endpoint
 * without changing its visual design.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Luxury_Showcase {

	const OPTION_KEY = 'wsp_luxury_showcase_config';
	const MENU_SLUG  = 'wsp-luxury-showcase';
	const NONCE_SAVE = 'wsp_showcase_save_config';

	/**
	 * Cached admin config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $admin_cfg_cache = null;

	/**
	 * Track rendered flag for asset preloading.
	 *
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * Whether standalone showcase snippet/plugin is already active.
	 *
	 * @var bool
	 */
	private static $snippet_conflict = false;

	public static function was_rendered(): bool {
		return self::$rendered;
	}

	public static function mark_rendered(): void {
		self::$rendered = true;
	}

	public static function has_snippet_conflict(): bool {
		return self::$snippet_conflict;
	}

	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'luxury_showcase' ) ) {
			return false;
		}
		$cfg = self::get_admin_config();
		return 'yes' === ( $cfg['enabled'] ?? 'yes' );
	}

	/**
	 * Saved admin defaults for Elementor new widgets & shortcodes.
	 *
	 * @return array<string, mixed>
	 */
	private static function get_admin_defaults(): array {
		return array(
			'enabled'              => 'yes',
			'enforce_global'       => 'no',
			'layout_type'          => 'grid',
			'card_style'           => 'studio',
			'card_hover'           => 'lift',
			'accent_line'          => 'yes',
			'cols_grid'            => '4',
			'cols_carousel'        => '4',
			'posts_per_page'       => 8,
			'orderby'              => 'date',
			'hide_out_of_stock'    => 'no',
			'image_size'           => 'woocommerce_single',
			'stage_tone'           => 'auto',
			'blend_mode'           => 'auto',
			'show_secondary_image' => 'yes',
			'show_title'           => 'yes',
			'show_price'           => 'yes',
			'show_category'        => 'yes',
			'show_rating'          => 'no',
			'show_excerpt'         => 'no',
			'show_swatches'        => 'yes',
			'swatch_priority'      => 'auto',
			'max_swatches'         => 5,
			'show_qty_dock'        => 'yes',
			'show_button'          => 'yes',
			'badge_sale'           => 'yes',
			'badge_new'            => 'yes',
			'badge_new_days'       => 21,
			'badge_soldout'        => 'yes',
			'badge_loyalty'        => 'no',
			'accent_color'         => '#b8965a',
		);
	}

	/**
	 * Load merged saved admin configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_admin_config(): array {
		if ( null !== self::$admin_cfg_cache ) {
			return self::$admin_cfg_cache;
		}
		$saved = get_option( self::OPTION_KEY, null );
		$defs  = self::get_admin_defaults();
		if ( ! is_array( $saved ) ) {
			self::$admin_cfg_cache = $defs;
			return self::$admin_cfg_cache;
		}
		self::$admin_cfg_cache = array_merge( $defs, $saved );
		return self::$admin_cfg_cache;
	}

	public static function save_admin_config( array $config ): void {
		update_option( self::OPTION_KEY, $config, false );
		self::$admin_cfg_cache = null;
	}

	/**
	 * Initialize hooks cleanly with conflict protection.
	 */
	public static function init(): void {
		if (
			function_exists( 'likadeo_register_ultimate_product_widget' )
			|| class_exists( '\Likadeo_Ultimate_Product_Widget' )
			|| false !== has_action( 'wp_ajax_likadeo_add_to_cart', 'likadeo_ajax_add_to_cart' )
		) {
			self::$snippet_conflict = true;
			if ( is_admin() ) {
				add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 58 );
				add_action( 'admin_notices', array( __CLASS__, 'render_conflict_notice' ) );
			}
			return;
		}

		require_once WSP_PLUGIN_DIR . 'includes/class-luxury-showcase-compat.php';

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 58 );
			add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
		}

		if ( ! self::is_enabled() ) {
			return;
		}

		add_action( 'wp_ajax_likadeo_add_to_cart', array( __CLASS__, 'handle_ajax_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_likadeo_add_to_cart', array( __CLASS__, 'handle_ajax_add_to_cart' ) );

		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'elementor/frontend/after_register_scripts', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'elementor/preview/enqueue_styles', array( __CLASS__, 'register_assets' ), 5 );
		add_action( 'elementor/preview/enqueue_scripts', array( __CLASS__, 'register_assets' ), 5 );

		add_shortcode( 'veltron_showcase', array( __CLASS__, 'shortcode_showcase' ) );
		add_shortcode( 'veltron_products', array( __CLASS__, 'shortcode_showcase' ) );
		add_shortcode( 'likadeo_showcase', array( __CLASS__, 'shortcode_showcase' ) );
		add_shortcode( 'likadeo_products', array( __CLASS__, 'shortcode_showcase' ) );
	}

	/**
	 * Server-side AJAX add to cart (simple + variation) preserving exact response schema.
	 */
	public static function handle_ajax_add_to_cart(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error( array( 'message' => '' ) );
		}

		$pid = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$vid = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$qty = isset( $_POST['quantity'] ) ? wc_stock_amount( wp_unslash( $_POST['quantity'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( $qty < 1 ) {
			$qty = 1;
		}

		$product = $pid ? wc_get_product( $pid ) : false;
		if ( ! $product || 'publish' !== get_post_status( $pid ) || post_password_required( $pid ) ) {
			wp_send_json_error( array( 'message' => '' ) );
		}

		$variation = array();
		if ( $vid ) {
			$vp = wc_get_product( $vid );
			if ( ! $vp || (int) $vp->get_parent_id() !== $pid ) {
				wp_send_json_error( array( 'message' => '' ) );
			}
			if ( ! empty( $_POST['attributes'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
				$raw = json_decode( wp_unslash( $_POST['attributes'] ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				if ( is_array( $raw ) ) {
					foreach ( $raw as $k => $v ) {
						$k = sanitize_title( (string) $k );
						if ( 0 === strpos( $k, 'attribute_' ) ) {
							$variation[ $k ] = wc_clean( (string) $v );
						}
					}
				}
			}
		}

		wc_clear_notices();
		$passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $pid, $qty, $vid, $variation );
		$key    = $passed ? WC()->cart->add_to_cart( $pid, $qty, $vid, $variation ) : false;

		if ( ! $key ) {
			$msg    = '';
			$errors = wc_get_notices( 'error' );
			if ( ! empty( $errors ) ) {
				$first = reset( $errors );
				$msg   = is_array( $first ) && isset( $first['notice'] ) ? $first['notice'] : (string) $first;
			}
			wc_clear_notices();
			wp_send_json_error( array( 'message' => trim( wp_strip_all_tags( (string) $msg ) ) ) );
		}

		do_action( 'woocommerce_ajax_added_to_cart', $pid );
		wc_clear_notices();

		ob_start();
		woocommerce_mini_cart();
		$mini      = ob_get_clean();
		$fragments = apply_filters(
			'woocommerce_add_to_cart_fragments',
			array(
				'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini . '</div>',
			)
		);
		wp_send_json_success(
			array(
				'fragments' => $fragments,
				'cart_hash' => WC()->cart->get_cart_hash(),
			)
		);
	}

	/**
	 * Register showcase style & script handles cleanly.
	 */
	public static function register_assets(): void {
		if ( ! wp_style_is( 'likadeo-showcase', 'registered' ) ) {
			wp_register_style( 'likadeo-showcase', false, array(), WSP_VERSION );
			wp_add_inline_style( 'likadeo-showcase', self::get_css() );
		}
		if ( ! wp_script_is( 'likadeo-showcase', 'registered' ) ) {
			wp_register_script( 'likadeo-showcase', '', array(), WSP_VERSION, true );
			wp_add_inline_script( 'likadeo-showcase', self::get_js() );
		}
	}

	/**
	 * Shortcode `[likadeo_showcase]` / `[likadeo_products]`.
	 *
	 * @param array<string, mixed> $raw_atts Shortcode attributes.
	 */
	public static function shortcode_showcase( $raw_atts = array() ): string {
		if ( ! self::is_enabled() || ! class_exists( 'WooCommerce' ) ) {
			return '';
		}
		$raw_atts = is_array( $raw_atts ) ? $raw_atts : array();
		$adm      = self::get_admin_config();
		$atts     = shortcode_atts(
			array(
				'layout'   => (string) ( $adm['layout_type'] ?? 'grid' ),
				'style'    => (string) ( $adm['card_style'] ?? 'studio' ),
				'hover'    => (string) ( $adm['card_hover'] ?? 'lift' ),
				'cols'     => '',
				'count'    => (string) ( $adm['posts_per_page'] ?? 8 ),
				'cats'     => '',
				'source'   => 'all',
				'ids'      => '',
				'exclude'  => '',
				'orderby'  => (string) ( $adm['orderby'] ?? 'date' ),
				'swatches' => (string) ( $adm['show_swatches'] ?? 'yes' ),
				'qty_dock' => (string) ( $adm['show_qty_dock'] ?? 'yes' ),
				'stage'    => (string) ( $adm['stage_tone'] ?? 'auto' ),
				'mood'     => 'default',
				'loyalty'  => (string) ( $adm['badge_loyalty'] ?? 'no' ),
			),
			$raw_atts,
			'likadeo_showcase'
		);

		$cat_ids = array();
		if ( '' !== trim( (string) $atts['cats'] ) ) {
			foreach ( explode( ',', (string) $atts['cats'] ) as $piece ) {
				$piece = trim( $piece );
				if ( is_numeric( $piece ) ) {
					$cat_ids[] = absint( $piece );
				} elseif ( '' !== $piece ) {
					$term = get_term_by( 'slug', $piece, 'product_cat' );
					if ( $term && ! is_wp_error( $term ) ) {
						$cat_ids[] = (int) $term->term_id;
					}
				}
			}
		}

		$cols_override = trim( (string) $atts['cols'] );
		$cols_grid     = '' !== $cols_override ? (string) max( 1, min( 6, absint( $cols_override ) ) ) : (string) ( $adm['cols_grid'] ?? '4' );
		$cols_carousel = '' !== $cols_override && is_numeric( $cols_override ) ? (string) max( 1, min( 6, (float) $cols_override ) ) : (string) ( $adm['cols_carousel'] ?? '4' );

		$settings = array(
			'_from_shortcode'      => true,
			'accent_color'         => (string) ( $adm['accent_color'] ?? '#b8965a' ),
			'layout_type'          => in_array( $atts['layout'], array( 'grid', 'carousel' ), true ) ? $atts['layout'] : 'grid',
			'card_style'           => in_array( $atts['style'], array( 'studio', 'maison', 'arch', 'cameo', 'float' ), true ) ? $atts['style'] : 'studio',
			'card_hover'           => in_array( $atts['hover'], array( 'lift', 'glow', 'zoom', 'none' ), true ) ? $atts['hover'] : 'lift',
			'accent_line'          => (string) ( $adm['accent_line'] ?? 'yes' ),
			'cols_grid'            => $cols_grid,
			'cols_carousel'        => $cols_carousel,
			'categories'           => $cat_ids,
			'query_source'         => sanitize_key( (string) $atts['source'] ),
			'include_ids'          => (string) $atts['ids'],
			'exclude_ids'          => (string) $atts['exclude'],
			'posts_per_page'       => max( 1, min( 60, absint( $atts['count'] ) ) ),
			'orderby'              => sanitize_text_field( (string) $atts['orderby'] ),
			'hide_out_of_stock'    => 'yes' === ( $adm['hide_out_of_stock'] ?? 'no' ) ? 'yes' : '',
			'image_size'           => (string) ( $adm['image_size'] ?? 'woocommerce_single' ),
			'show_secondary_image' => 'yes' === ( $adm['show_secondary_image'] ?? 'yes' ) ? 'yes' : '',
			'show_title'           => 'yes' === ( $adm['show_title'] ?? 'yes' ) ? 'yes' : '',
			'show_price'           => 'yes' === ( $adm['show_price'] ?? 'yes' ) ? 'yes' : '',
			'show_category'        => 'yes' === ( $adm['show_category'] ?? 'yes' ) ? 'yes' : '',
			'show_rating'          => 'yes' === ( $adm['show_rating'] ?? 'no' ) ? 'yes' : '',
			'show_excerpt'         => 'yes' === ( $adm['show_excerpt'] ?? 'no' ) ? 'yes' : '',
			'show_swatches'        => 'yes' === $atts['swatches'] ? 'yes' : '',
			'swatch_priority'      => (string) ( $adm['swatch_priority'] ?? 'auto' ),
			'max_swatches'         => max( 1, min( 12, absint( $adm['max_swatches'] ?? 5 ) ) ),
			'show_qty_dock'        => 'yes' === $atts['qty_dock'] ? 'yes' : '',
			'title_pos'            => 'auto',
			'price_pos'            => 'auto',
			'cat_pos'              => 'auto',
			'swatch_pos'           => 'below',
			'badge_pos'            => 'auto',
			'foot_divider'         => 'auto',
			'show_button'          => 'yes' === ( $adm['show_button'] ?? 'yes' ) ? 'yes' : '',
			'button_position'      => 'auto',
			'button_corner'        => 'br',
			'button_visibility'    => 'hover',
			'button_shape'         => 'auto',
			'button_icon'          => 'cart',
			'badge_sale'           => 'yes' === ( $adm['badge_sale'] ?? 'yes' ) ? 'yes' : '',
			'badge_sale_type'      => 'percent',
			'badge_sale_text'      => '',
			'badge_new'            => 'yes' === ( $adm['badge_new'] ?? 'yes' ) ? 'yes' : '',
			'badge_new_days'       => max( 1, absint( $adm['badge_new_days'] ?? 21 ) ),
			'badge_new_text'       => '',
			'badge_soldout'        => 'yes' === ( $adm['badge_soldout'] ?? 'yes' ) ? 'yes' : '',
			'badge_loyalty'        => 'yes' === $atts['loyalty'] ? 'yes' : '',
			'badge_shape'          => 'pill',
			'badge_max'            => 2,
			'labels'               => array(),
			'autoplay'             => 'yes',
			'autoplay_speed'       => 4500,
			'show_arrows'          => 'yes',
			'show_dots'            => 'yes',
			'stage_tone'           => sanitize_key( (string) $atts['stage'] ),
			'color_mood'           => sanitize_key( (string) $atts['mood'] ),
			'stage_border'         => '',
			'blend_mode'           => (string) ( $adm['blend_mode'] ?? 'auto' ),
			'float_anim'           => 'yes',
			'float_dropshadow'     => '',
			'float_tilt'           => array( 'size' => 7 ),
		);

		require_once WSP_PLUGIN_DIR . 'includes/widgets/class-luxury-showcase-widget.php';
		if ( ! class_exists( Widgets\Luxury_Showcase_Widget::class ) ) {
			return '';
		}

		ob_start();
		$widget = new Widgets\Luxury_Showcase_Widget();
		$widget->render_from_array( $settings );
		return (string) ob_get_clean();
	}

	/**
	 * Exact preserved CSS of Likadeo Luxury Product Showcase v8.0 (zero design alterations).
	 */
	public static function get_css(): string {
		return <<<'CSS'
.likadeo-prod-showcase-wrap {
	--lk-accent: var(--wsp-pal-secondary, #b8965a);
	--lk-ink: var(--wsp-pal-accent, #141416);
	--lk-text: var(--wsp-pal-text, #18181b);
	--lk-muted: var(--wsp-pal-muted, #9a845c);
	--lk-line: var(--wsp-pal-secondary-line, rgba(184,150,90,.42));
	--lk-btn-bg-h: var(--wsp-pal-accent, #b8965a);
	--lk-btn-fg-h: var(--wsp-pal-btn-text, #ffffff);
	--lk-success: #15803d;
	--lk-radius: var(--wsp-pal-radius, 14px);
	--lk-cols: 4;
	--lk-gap: 16px;
	--lk-sw: 28px;
	--lk-ratio: 1/1;
	--lk-img-pad: 12px;
	--lk-fit: contain;
	--lk-lines: 2;
	--lk-frame: 10px;
	--lk-btn-r: 999px;
	--lk-btn-round: 38px;
	--lk-just: flex-start;
	--lk-stage-angle: 160deg;
	--lk-fh: 9px;
	--lk-fspeed: 5s;
	--lk-fscale: 1.06;
	--lk-fsh-color: #3c280a;
	--lk-fsh-op: .3;
	position: relative;
	width: 100%;
}
.likadeo-prod-showcase-wrap * { box-sizing: border-box; }

/* Color Mood Presets (Commercial Styling Modes) */
.likadeo-prod-showcase-wrap.lk-mood-luxury_dark {
	--lk-accent: #d4af6a;
	--lk-ink: #f8f5ef;
	--lk-text: #f3ede2;
	--lk-muted: #cbb484;
	--lk-line: rgba(212,175,106,.45);
	--lk-btn-bg: #d4af6a;
	--lk-btn-fg: #141210;
}
.likadeo-prod-showcase-wrap.lk-mood-luxury_dark .likadeo-lux-card {
	background: #171513;
	border-color: rgba(212,175,106,.22);
}
.likadeo-prod-showcase-wrap.lk-mood-luxury_dark .likadeo-prod-title a,
.likadeo-prod-showcase-wrap.lk-mood-luxury_dark .likadeo-prod-price { color: #f6f1e7; }
.likadeo-prod-showcase-wrap.lk-mood-minimal_pure {
	--lk-accent: #0f172a;
	--lk-ink: #0f172a;
	--lk-text: #1e293b;
	--lk-muted: #64748b;
	--lk-line: rgba(15,23,42,.22);
}
.likadeo-prod-showcase-wrap.lk-mood-warm_sand {
	--lk-accent: #9f6d3b;
	--lk-ink: #2c2119;
	--lk-text: #2c2119;
	--lk-muted: #8b684c;
	--lk-line: rgba(159,109,59,.35);
}
.likadeo-prod-showcase-wrap.lk-mood-warm_sand .likadeo-lux-card { background: #fdfaf5; }
.likadeo-prod-showcase-wrap.lk-mood-botanical_sage {
	--lk-accent: #2d5a43;
	--lk-ink: #1a2e24;
	--lk-text: #1e3328;
	--lk-muted: #5a7a68;
	--lk-line: rgba(45,90,67,.35);
}

/* per-style defaults */
.likadeo-prod-showcase-wrap.lk-card-studio { --lk-just: flex-start; }
.likadeo-prod-showcase-wrap.lk-card-maison,
.likadeo-prod-showcase-wrap.lk-card-arch,
.likadeo-prod-showcase-wrap.lk-card-cameo,
.likadeo-prod-showcase-wrap.lk-card-float { --lk-just: center; }
.likadeo-prod-showcase-wrap.lk-card-maison { --lk-ratio: 4/5; --lk-muted: #a8863e; }
.likadeo-prod-showcase-wrap.lk-card-arch,
.likadeo-prod-showcase-wrap.lk-card-cameo { --lk-ratio: 4/5; }

/* ---------- Layout ---------- */
.likadeo-track { display: grid; gap: var(--lk-gap); }
.is-grid .likadeo-track { grid-template-columns: repeat(var(--lk-cols), minmax(0, 1fr)); }
.is-carousel .likadeo-track {
	grid-auto-flow: column;
	grid-auto-columns: calc((100% - (var(--lk-cols) - 1) * var(--lk-gap)) / var(--lk-cols));
	overflow-x: auto;
	scroll-snap-type: x mandatory;
	scrollbar-width: none;
	overscroll-behavior-x: contain;
	-webkit-overflow-scrolling: touch;
	padding: 10px 6px 16px;
}
.is-carousel .likadeo-track::-webkit-scrollbar { display: none; }
.is-carousel .likadeo-card-col { scroll-snap-align: start; min-width: 0; }
.likadeo-card-col { min-width: 0; }

/* ---------- Card base ---------- */
.likadeo-lux-card {
	position: relative;
	display: flex;
	flex-direction: column;
	height: 100%;
	background: #ffffff;
	border: 1px solid rgba(20,20,22,.115);
	border-radius: var(--lk-radius);
	overflow: hidden;
	isolation: isolate;
	-webkit-mask-image: -webkit-radial-gradient(white, black);
	box-shadow: 0 8px 24px -6px rgba(20,20,22,.075);
	transition: transform .36s cubic-bezier(.22,1,.36,1), box-shadow .36s cubic-bezier(.22,1,.36,1), border-color .36s ease;
}

/* ---------- Hover effects ---------- */
@media (hover: hover) {
	.lk-hover-lift .likadeo-lux-card:hover {
		transform: translateY(-5px);
		border-color: rgba(184,150,90,.55);
		box-shadow: 0 22px 46px -12px rgba(20,20,22,.16);
	}
	.lk-hover-glow .likadeo-lux-card:hover {
		border-color: var(--lk-accent);
		box-shadow: 0 0 0 1px var(--lk-accent), 0 16px 36px -14px rgba(196,154,69,.55);
	}
	.likadeo-prod-showcase-wrap:not(.lk-card-float).lk-hover-zoom .likadeo-lux-card:hover .likadeo-media-box img { transform: scale(1.06) !important; }
}

/* Gold shimmer line */
.lk-accent-line .likadeo-lux-card::before {
	content: ""; position: absolute; top: 0; left: 0; right: 0; height: 2.5px;
	background: linear-gradient(90deg, transparent 0%, #c8a256 30%, #f1d99a 50%, #c8a256 70%, transparent 100%);
	opacity: 0; z-index: 6; pointer-events: none; transition: opacity .35s ease;
}
@media (hover: hover) { .lk-accent-line .likadeo-lux-card:hover::before { opacity: 1; } }

/* =========================================================
 * STYLE 1 — ATELIER STUDIO (plugin replica)
 * ========================================================= */
.lk-card-studio .likadeo-lux-card { padding: var(--lk-frame); }
.likadeo-prod-showcase-wrap.lk-card-studio .likadeo-media-box {
	border-radius: max(calc(var(--lk-radius) - 4px), 0px);
	border: 1px solid rgba(20,20,22,.05);
}
.lk-card-studio .likadeo-info-box { padding: 12px 6px 6px; gap: 6px; text-align: start; }

/* =========================================================
 * STYLE 2 — MAISON LUXE  (jewelry boutique card)
 * ========================================================= */
.lk-card-maison .likadeo-lux-card {
	background: #ffffff;
	border: 1px solid rgba(20,20,22,.08);
	padding: 0;
	border-radius: calc(var(--lk-radius) + 2px);
	box-shadow: 0 10px 28px -14px rgba(20,20,22,.12);
	overflow: hidden;
}
.likadeo-prod-showcase-wrap.lk-card-maison .likadeo-media-box {
	border-radius: 0;
	border: 0;
	box-shadow: none;
}
.lk-card-maison .likadeo-info-box {
	text-align: center;
	padding: 14px 14px 12px;
	gap: 6px;
	background: linear-gradient(180deg, #fffefb 0%, #faf7f1 100%);
}
.lk-card-maison .likadeo-prod-cat {
	letter-spacing: .28em; font-size: 9px; font-weight: 700;
	color: var(--lk-muted);
}
.lk-card-maison .likadeo-prod-title {
	font-family: 'Cormorant Garamond','Playfair Display',Georgia,'Times New Roman',serif;
	font-size: 17px; font-weight: 600; letter-spacing: .03em;
	min-height: 0;
}
.lk-card-maison .likadeo-prod-price {
	font-family: 'Cormorant Garamond','Playfair Display',Georgia,serif;
	font-weight: 600; font-size: 17px; color: var(--lk-accent);
	justify-content: center;
}
.lk-card-maison .likadeo-info-box .likadeo-prod-title + .likadeo-prod-price::before,
.lk-card-maison .likadeo-info-box .likadeo-prod-price:first-child::before {
	content: ""; display: block; width: 28px; height: 1px; margin: 6px auto 8px;
	background: linear-gradient(90deg, transparent, var(--lk-accent), transparent);
}
.lk-card-maison .lk-foot {
	justify-content: space-between; gap: 10px;
	padding-top: 10px; margin-top: 4px;
	border-top: 1px solid rgba(184,150,90,.18);
}
.lk-card-maison .lk-foot .likadeo-prod-price { justify-content: flex-start; font-size: 16px; }
.lk-card-maison .lk-btn-txt { display: none !important; }
html body .likadeo-prod-showcase-wrap.lk-card-maison .is-foot .likadeo-action-btn,
html body .likadeo-prod-showcase-wrap.lk-card-maison .is-inline .likadeo-action-btn {
	width: 36px !important; min-width: 36px !important; height: 36px !important;
	min-height: 36px !important; max-height: 36px; padding: 0 !important;
	border-radius: 50% !important;
	background: #fff !important;
	color: var(--lk-accent) !important;
	border: 1px solid rgba(184,150,90,.4) !important;
	box-shadow: 0 4px 12px -6px rgba(60,40,10,.25);
}
.lk-card-maison .is-inline { align-items: center; }
.lk-card-maison .is-inline .likadeo-action-btn { margin-inline: auto; }
@media (hover: hover) {
	.lk-card-maison .likadeo-lux-card:hover {
		border-color: rgba(184,150,90,.4);
		box-shadow: 0 18px 40px -16px rgba(60,40,10,.22);
		transform: translateY(-4px);
	}
	html body .likadeo-prod-showcase-wrap.lk-card-maison .is-foot .likadeo-action-btn:hover:not(.is-disabled):not(.is-added),
	html body .likadeo-prod-showcase-wrap.lk-card-maison .is-inline .likadeo-action-btn:hover:not(.is-disabled):not(.is-added) {
		background: var(--lk-accent) !important;
		color: #fff !important;
		border-color: var(--lk-accent) !important;
		transform: scale(1.08);
	}
}

/* =========================================================
 * STYLE 3 — ARCH WINDOW  (glam glass cart + qty on photo)
 * ========================================================= */
.lk-card-arch .likadeo-lux-card {
	background: transparent; border: 0; box-shadow: none; overflow: visible;
	-webkit-mask-image: none; padding: 10px 10px 6px;
}
.likadeo-prod-showcase-wrap.lk-card-arch .likadeo-media-box {
	border-radius: 50% 50% 18px 18px / 38% 38% 18px 18px;
	outline: 1.5px solid rgba(184,150,90,.32);
	outline-offset: 7px;
	box-shadow:
		0 18px 36px -20px rgba(60,40,10,.28),
		0 0 0 1px rgba(255,255,255,.4) inset;
	transition: outline-color .35s ease, outline-offset .35s ease, box-shadow .35s ease;
}
.lk-card-arch .likadeo-info-box { text-align: center; padding: 20px 6px 8px; gap: 5px; }
.lk-card-arch .likadeo-prod-cat { letter-spacing: .22em; }
.lk-card-arch .likadeo-prod-title { font-weight: 500; letter-spacing: .04em; }

@media (max-width: 767px) {
	.lk-card-arch .likadeo-action-box.is-overlay { inset-inline: auto 12px; bottom: 12px; width: auto; }
	html body .likadeo-prod-showcase-wrap.lk-card-arch .is-overlay .likadeo-action-btn {
		width: 40px !important; height: 40px !important; min-height: 40px !important;
		background: rgba(26,19,12,.88); color: #fff;
	}
}

/* =========================================================
 * STYLE 4 — JEWEL FRAME  (modern jewelry display)
 * ========================================================= */
.lk-card-cameo .likadeo-lux-card {
	background: transparent; border: 0; box-shadow: none; overflow: visible;
	-webkit-mask-image: none; padding: 12px 12px 4px;
}
.likadeo-prod-showcase-wrap.lk-card-cameo .likadeo-media-box {
	border-radius: 22px;
	overflow: hidden;
	outline: none;
	box-shadow:
		0 0 0 1.5px rgba(184,150,90,.42),
		0 0 0 6px #fffefb,
		0 0 0 7.5px rgba(184,150,90,.2),
		0 14px 32px -16px rgba(60,40,10,.28);
	transition: box-shadow .4s cubic-bezier(.22,1,.36,1), transform .4s cubic-bezier(.22,1,.36,1);
}
.lk-card-cameo .likadeo-info-box {
	text-align: center; padding: 18px 8px 8px; gap: 4px;
}
.lk-card-cameo .likadeo-prod-cat {
	letter-spacing: .22em; font-size: 9.5px; font-weight: 700;
	color: var(--lk-muted);
}
.lk-card-cameo .likadeo-prod-title {
	font-family: 'Cormorant Garamond','Playfair Display',Georgia,serif;
	font-weight: 600; font-size: 15.5px; letter-spacing: .02em;
	min-height: 0; color: var(--lk-ink);
}
.lk-card-cameo .likadeo-prod-price {
	font-family: 'Cormorant Garamond','Playfair Display',Georgia,serif;
	font-weight: 600; font-size: 16px; color: var(--lk-accent);
	justify-content: center;
}
.lk-card-cameo .lk-toast { left: 12%; right: 12%; bottom: 14%; }

.lk-card-cameo .likadeo-action-box.is-overlay {
	inset-inline: auto 12px; bottom: 12px; width: auto;
}
html body .likadeo-prod-showcase-wrap.lk-card-cameo .is-overlay .likadeo-action-btn {
	pointer-events: auto;
	width: 40px !important; min-width: 40px !important; height: 40px !important;
	min-height: 40px !important; padding: 0 !important;
	border-radius: 50% !important;
	background: rgba(255,253,248,.94) !important;
	color: var(--lk-accent) !important;
	-webkit-backdrop-filter: blur(12px);
	backdrop-filter: blur(12px);
	box-shadow:
		0 8px 20px -8px rgba(60,40,10,.35),
		inset 0 0 0 1.5px rgba(184,150,90,.45);
}
.lk-card-cameo .is-overlay .lk-btn-txt { display: none; }
@media (hover: hover) {
	.lk-card-cameo .likadeo-lux-card:hover .likadeo-media-box {
		transform: translateY(-3px);
		box-shadow:
			0 0 0 1.5px var(--lk-accent),
			0 0 0 7px #fffefb,
			0 0 0 9px rgba(184,150,90,.32),
			0 20px 44px -14px rgba(60,40,10,.36);
	}
	html body .likadeo-prod-showcase-wrap.lk-card-cameo .is-overlay .likadeo-action-btn:hover:not(.is-disabled):not(.is-added) {
		background: var(--lk-accent) !important;
		color: #fff !important;
		transform: scale(1.08);
		box-shadow: 0 10px 24px -6px rgba(196,154,69,.5);
	}
	.likadeo-prod-showcase-wrap.lk-card-cameo.lk-hover-lift .likadeo-lux-card:hover,
	.likadeo-prod-showcase-wrap.lk-card-cameo.lk-hover-glow .likadeo-lux-card:hover {
		box-shadow: none; border-color: transparent; transform: none;
	}
}
@media (max-width: 767px) {
	.lk-card-cameo .likadeo-action-box.is-overlay { inset-inline: auto 8px; bottom: 8px; }
	.likadeo-prod-showcase-wrap.lk-card-cameo .likadeo-media-box { border-radius: 16px; }
}

/* =========================================================
 * STYLE 5 — LEVITATE 3D (no background)
 * ========================================================= */
.likadeo-prod-showcase-wrap.lk-card-float .likadeo-lux-card {
	background: transparent; border: 0; box-shadow: none; overflow: visible;
	isolation: auto; -webkit-mask-image: none; padding: 6px 4px 2px;
	--lk-sc: 1; --lk-rx: 0deg; --lk-ry: 0deg; --lk-shx: 0px;
}
.likadeo-prod-showcase-wrap.lk-card-float .likadeo-media-box { overflow: visible; background: transparent !important; border: 0; box-shadow: none; }
.likadeo-prod-showcase-wrap.lk-card-float .likadeo-img-link { overflow: visible; }
.lk-card-float .likadeo-info-box { text-align: center; padding: 10px 4px 6px; gap: 4px; }
.lk-card-float .likadeo-prod-title { font-weight: 500; letter-spacing: .03em; }
.likadeo-prod-showcase-wrap.lk-card-float.lk-hover-lift .likadeo-lux-card:hover,
.likadeo-prod-showcase-wrap.lk-card-float.lk-hover-glow .likadeo-lux-card:hover,
.likadeo-prod-showcase-wrap.lk-card-float.lk-hover-zoom .likadeo-lux-card:hover {
	transform: none; box-shadow: none; border-color: transparent;
}
@media (hover: hover) {
	.lk-card-float.lk-hover-lift .likadeo-lux-card:hover { --lk-sc: var(--lk-fscale); }
	.lk-card-float.lk-hover-glow .likadeo-lux-card:hover { --lk-sc: var(--lk-fscale); --lk-fsh-color: #c49a45; }
	.lk-card-float.lk-hover-zoom .likadeo-lux-card:hover { --lk-sc: calc(var(--lk-fscale) + .06); }
}
.lk-card-float .likadeo-media-box::before {
	content: ""; position: absolute; z-index: 0; pointer-events: none;
	left: 20%; right: 20%; bottom: calc(var(--lk-img-pad) * .5); height: 8%;
	border-radius: 50%; filter: blur(5px);
	background: radial-gradient(ellipse at center, rgba(60,40,10,.3) 0%, transparent 70%);
	transform: translateX(var(--lk-shx)) scale(1);
	transition: transform .25s ease-out;
	animation: lk-shadow var(--lk-fspeed) ease-in-out infinite;
}
@supports (background: color-mix(in srgb, red 50%, transparent)) {
	.lk-card-float .likadeo-media-box::before {
		background: radial-gradient(ellipse at center, color-mix(in srgb, var(--lk-fsh-color) calc(var(--lk-fsh-op) * 100%), transparent) 0%, transparent 70%);
	}
}
.likadeo-prod-showcase-wrap.lk-card-float .likadeo-media-box img.likadeo-main-thumb,
.likadeo-prod-showcase-wrap.lk-card-float .likadeo-media-box img.likadeo-hover-thumb {
	transform: perspective(900px) rotateX(var(--lk-rx)) rotateY(var(--lk-ry)) scale(var(--lk-sc)) !important;
	transition: opacity .35s ease, transform .2s ease-out !important;
	animation: lk-bob var(--lk-fspeed) ease-in-out infinite;
	will-change: transform, translate;
}
.lk-card-float.lk-fdrop .likadeo-media-box img { filter: drop-shadow(0 12px 10px rgba(60,40,10,.28)); }
.lk-float-still .likadeo-media-box::before,
.lk-float-still .likadeo-media-box img { animation: none !important; }
@keyframes lk-bob { 0%, 100% { translate: 0 0; } 50% { translate: 0 calc(var(--lk-fh) * -1); } }
@keyframes lk-shadow { 0%, 100% { opacity: 1; scale: 1; } 50% { opacity: .65; scale: .82; } }

.lk-card-float .lk-sw-rail {
	position: absolute;
	z-index: 5;
	inset-inline-end: 8px;
	top: 50%;
	transform: translateY(-50%);
	pointer-events: none;
}
.lk-card-float .lk-sw-rail .lk-sw-stack {
	pointer-events: auto;
	margin: 0;
	padding: 10px 7px;
	display: flex;
	flex-direction: column;
	gap: 8px;
	align-items: center;
	background: rgba(255,253,248,.92);
	-webkit-backdrop-filter: blur(14px) saturate(170%);
	backdrop-filter: blur(14px) saturate(170%);
	border: 1.5px solid rgba(184,150,90,.35);
	border-radius: 999px;
	box-shadow:
		0 12px 28px -12px rgba(60,40,10,.32),
		inset 0 1px 0 rgba(255,255,255,.9);
}
.lk-card-float .lk-sw-rail .lk-sw-row {
	flex-direction: column;
	gap: 8px;
	justify-content: center;
	margin: 0;
}
.lk-card-float .lk-sw-rail .lk-sw-more { margin: 0; }
.lk-card-float .likadeo-media-box { position: relative; }
@media (max-width: 767px) {
	.lk-card-float .lk-sw-rail {
		position: static; transform: none; inset: auto;
		display: flex; justify-content: center;
		padding: 0; margin-top: 8px;
	}
	.lk-card-float .lk-sw-rail .lk-sw-stack {
		flex-direction: row; border-radius: 999px;
		padding: 6px 12px;
	}
	.lk-card-float .lk-sw-rail .lk-sw-row { flex-direction: row; }
}

@media (prefers-reduced-motion: reduce) {
	.lk-card-float .likadeo-media-box::before,
	.lk-card-float .likadeo-media-box img { animation: none !important; }
}

/* =========================================================
 * IMAGE STAGE (works with any style)
 * ========================================================= */
.likadeo-prod-showcase-wrap.lk-stage-ivory .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), #faf8f4 0%, #f1ede4 100%); }
.likadeo-prod-showcase-wrap.lk-stage-alabaster .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), #f8f9fa 0%, #eceef1 100%); }
.likadeo-prod-showcase-wrap.lk-stage-pure_white .likadeo-media-box { background: #ffffff; border: 1px solid rgba(20,20,22,.06); }
.likadeo-prod-showcase-wrap.lk-stage-blush .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), #fdf4f1 0%, #f3e2dc 100%); }
.likadeo-prod-showcase-wrap.lk-stage-champagne .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), #f9f1e1 0%, #ecdfc4 100%); }
.likadeo-prod-showcase-wrap.lk-stage-grocery .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), #f0fdf4 0%, #dcfce7 100%); }
.likadeo-prod-showcase-wrap.lk-stage-bistro .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), #fffbeb 0%, #fef3c7 100%); }
.likadeo-prod-showcase-wrap.lk-stage-perfume .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), #faf8f5 0%, #efe9de 100%); }
.likadeo-prod-showcase-wrap.lk-stage-custom .likadeo-media-box { background: linear-gradient(var(--lk-stage-angle), var(--lk-stage-a, #faf8f4), var(--lk-stage-b, #f1ede4)); }
.likadeo-prod-showcase-wrap.lk-stage-border .likadeo-media-box { border: 1px solid rgba(20,20,22,.06); }

.likadeo-prod-showcase-wrap.lk-blend .likadeo-media-box img.likadeo-main-thumb,
.likadeo-prod-showcase-wrap.lk-blend .likadeo-media-box img.likadeo-hover-thumb { mix-blend-mode: multiply !important; }
@media (hover: hover) and (min-width: 769px) {
	.likadeo-prod-showcase-wrap.lk-blend .likadeo-media-box img.likadeo-main-thumb,
	.likadeo-prod-showcase-wrap.lk-blend .likadeo-media-box img.likadeo-hover-thumb {
		filter: brightness(var(--lk-bright, 1.03)) contrast(var(--lk-contrast, 1.04));
	}
	.likadeo-prod-showcase-wrap.lk-blend.lk-fdrop .likadeo-media-box img.likadeo-main-thumb,
	.likadeo-prod-showcase-wrap.lk-blend.lk-fdrop .likadeo-media-box img.likadeo-hover-thumb {
		filter: brightness(var(--lk-bright, 1.03)) contrast(var(--lk-contrast, 1.04)) drop-shadow(0 12px 10px rgba(60,40,10,.28));
	}
}

/* =========================================================
 * Media box + images
 * ========================================================= */
.likadeo-prod-showcase-wrap .likadeo-media-box {
	position: relative;
	width: 100%;
	aspect-ratio: var(--lk-ratio, 1/1);
	overflow: hidden;
	background: transparent;
	display: flex;
	align-items: center;
	justify-content: center;
	border-top-left-radius: inherit;
	border-top-right-radius: inherit;
	flex-shrink: 0;
}
.likadeo-prod-showcase-wrap .likadeo-img-link {
	position: absolute;
	inset: 0;
	width: 100%;
	height: 100%;
	display: flex;
	align-items: center;
	justify-content: center;
	border-radius: inherit;
	overflow: hidden;
	text-decoration: none;
}
.likadeo-prod-showcase-wrap .likadeo-media-box img.likadeo-main-thumb,
.likadeo-prod-showcase-wrap .likadeo-media-box img.likadeo-hover-thumb,
.likadeo-prod-showcase-wrap .likadeo-img-link img {
	position: absolute !important;
	top: 0 !important;
	left: 0 !important;
	width: 100% !important;
	height: 100% !important;
	max-width: 100% !important;
	max-height: 100% !important;
	min-width: 0 !important;
	min-height: 0 !important;
	object-fit: var(--lk-fit, contain) !important;
	object-position: center center !important;
	padding: var(--lk-img-pad, 12px) !important;
	box-sizing: border-box !important;
	border-radius: inherit !important;
	transition: opacity .32s ease, transform .5s cubic-bezier(.2,.7,.2,1) !important;
}
.likadeo-hover-thumb { opacity: 0; z-index: 1; }
@media (hover: hover) {
	.likadeo-lux-card.has-second.lk-hover-ready:not(.lk-previewing):hover .likadeo-hover-thumb { opacity: 1; }
	.likadeo-lux-card.has-second.lk-hover-ready:not(.lk-previewing):hover .likadeo-main-thumb { opacity: 0 !important; }
}

/* =========================================================
 * Slots (positions)
 * ========================================================= */
.lk-slot { position: absolute; z-index: 4; display: flex; flex-direction: column; gap: 5px; max-width: calc(100% - 16px); pointer-events: none; }
.lk-slot > * { pointer-events: auto; }
.lk-slot-img_tl { top: 10px; inset-inline-start: 10px; align-items: flex-start; }
.lk-slot-img_tr { top: 10px; inset-inline-end: 10px; align-items: flex-end; }
.lk-slot-img_tc { top: 10px; left: 50%; transform: translateX(-50%); align-items: center; }
.lk-slot-img_bl { bottom: 10px; inset-inline-start: 10px; align-items: flex-start; flex-direction: column-reverse; }
.lk-slot-img_br { bottom: 10px; inset-inline-end: 10px; align-items: flex-end; flex-direction: column-reverse; }
.lk-slot-img_bc { bottom: 10px; left: 50%; transform: translateX(-50%); align-items: center; flex-direction: column-reverse; width: max-content; }
.lk-top { padding: 4px 8px 10px; text-align: center; position: relative; z-index: 2; }
.lk-card-studio .lk-top { text-align: start; }

.lk-slot .likadeo-prod-title,
.lk-slot .likadeo-prod-price,
.lk-slot .likadeo-prod-cat {
	margin: 0; min-height: 0; padding: 5px 11px; border-radius: 999px;
	background: rgba(255,255,255,.78);
	-webkit-backdrop-filter: blur(10px); backdrop-filter: blur(10px);
	box-shadow: 0 4px 14px -6px rgba(40,25,5,.25);
	-webkit-line-clamp: 1; line-height: 1.3;
}
.lk-slot .likadeo-prod-title { max-width: 100%; font-size: 12.5px; }
.lk-slot .likadeo-prod-price { font-size: 13px; }
.lk-top .likadeo-prod-title { min-height: 0; margin: 0; }

/* Custom text labels */
.lk-label {
	display: inline-block; font-size: 10px; font-weight: 700; letter-spacing: .1em; text-transform: uppercase;
	line-height: 1; padding: 5px 10px; border-radius: 999px; white-space: nowrap;
	background: var(--lk-accent); color: #fff;
}
.lk-label-outline {
	background: rgba(255,255,255,.7); color: var(--lk-text);
	box-shadow: inset 0 0 0 1px var(--lk-accent);
	-webkit-backdrop-filter: blur(8px); backdrop-filter: blur(8px);
}
.lk-label-ribbon { border-radius: 0 4px 4px 0; padding: 6px 12px 6px 10px; clip-path: polygon(0 0, 100% 0, calc(100% - 7px) 50%, 100% 100%, 0 100%); }
[dir="rtl"] .lk-label-ribbon { border-radius: 4px 0 0 4px; clip-path: polygon(0 0, 100% 0, 100% 100%, 0 100%, 7px 50%); }
.lk-label-plain { background: transparent; color: var(--lk-accent); padding: 0; letter-spacing: .16em; }
.lk-label-serif {
	background: transparent; color: var(--lk-accent); padding: 0; text-transform: none; letter-spacing: .02em;
	font-family: 'Cormorant Garamond','Playfair Display',Georgia,serif; font-style: italic; font-weight: 600; font-size: 14px;
}
.likadeo-info-box .lk-label, .lk-top .lk-label { align-self: var(--lk-self, auto); }

/* =========================================================
 * Badges
 * ========================================================= */
.likadeo-badges { display: flex; flex-direction: column; align-items: inherit; gap: 5px; pointer-events: none; }
.lk-slot-img_bc .likadeo-badges, .lk-slot-img_tc .likadeo-badges { align-items: center; }
.likadeo-info-box .likadeo-badges, .lk-top .likadeo-badges { flex-direction: row; justify-content: var(--lk-just); }
.likadeo-badge {
	display: inline-flex; align-items: center; padding: 3.5px 9px; border-radius: 999px;
	font-size: 10.5px; font-weight: 700; letter-spacing: .04em; line-height: 1.2; color: #fff;
	box-shadow: 0 3px 8px rgba(0,0,0,.08);
}
.lk-badge-square .likadeo-badge { border-radius: 2px; }
.likadeo-badge.is-sale { background: linear-gradient(135deg, #be123c 0%, #9f1239 100%); }
.likadeo-badge.is-new { background: #141416; border: 1px solid rgba(184,150,90,.45); }
.likadeo-badge.is-soldout { background: #71717a; }
.likadeo-badge.is-loyalty { background: linear-gradient(135deg, #b8965a 0%, #8e6c32 100%); color: #ffffff; }

/* =========================================================
 * Info box
 * ========================================================= */
.likadeo-info-box {
	display: flex;
	flex-direction: column;
	flex: 1 1 auto;
	gap: 6px;
	padding: 12px 6px 6px;
	text-align: center;
	position: relative;
	z-index: 2;
}
.likadeo-prod-cat { font-size: 10.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .07em; color: var(--lk-muted); }
.likadeo-prod-excerpt { margin: 0; font-size: 11.5px; line-height: 1.5; color: var(--lk-muted); }
.likadeo-prod-title {
	margin: 0;
	font-size: 14px;
	font-weight: 600;
	line-height: 1.42;
	display: -webkit-box;
	-webkit-line-clamp: var(--lk-lines, 2);
	-webkit-box-orient: vertical;
	overflow: hidden;
	min-height: calc(var(--lk-lines, 2) * 1.42em);
}
.likadeo-prod-title a { color: var(--lk-text); text-decoration: none !important; transition: color .2s; }
@media (hover: hover) { .likadeo-lux-card:hover .likadeo-prod-title a { color: var(--lk-accent); } }
.likadeo-prod-price { font-size: 16px; font-weight: 800; color: var(--lk-ink); letter-spacing: -.01em; display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px; justify-content: var(--lk-just); }
.likadeo-prod-price del { color: #a1a1aa; font-weight: 400; font-size: .78em; opacity: .9; }
.likadeo-prod-price ins { text-decoration: none; color: #be123c; font-weight: 800; background: transparent; }
.lk-foot .likadeo-prod-price { justify-content: flex-start; }

/* Rating */
.likadeo-rating { display: flex; align-items: center; gap: 5px; justify-content: var(--lk-just); }
.lk-stars { position: relative; display: inline-block; font-size: 12px; letter-spacing: 1px; color: #d4d4d8; line-height: 1; }
.lk-stars::before { content: "★★★★★"; position: absolute; top: 0; left: 0; width: var(--lk-rating, 100%); overflow: hidden; color: #eab308; }
[dir="rtl"] .lk-stars::before { left: auto; right: 0; }
.lk-rating-num { font-size: 11px; color: #a1a1aa; }

/* Footer row (price + button) */
.lk-foot { margin-top: auto; padding-top: 9px; display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.lk-foot.has-divider { border-top: 1px solid rgba(20,20,22,.075); }
.lk-foot.only-btn { justify-content: flex-end; }

/* =========================================================
 * Swatches (plugin look, real variation selection)
 * ========================================================= */
.lk-sw-stack { display: flex; flex-direction: column; gap: 5px; margin-top: 2px; }
.lk-sw-row { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; justify-content: var(--lk-just); }
html body .likadeo-prod-showcase-wrap button.lk-sw {
	-webkit-appearance: none; appearance: none; font-family: inherit; cursor: pointer; margin: 0 !important; box-shadow: none; min-width: 0 !important; min-height: 0 !important; line-height: 1; letter-spacing: 0; text-transform: none; float: none; text-shadow: none; outline-offset: 2px;
	flex: none; position: relative; transition: transform .2s ease, border-color .2s ease, box-shadow .2s ease, background .18s ease, color .18s ease;
}
html body .likadeo-prod-showcase-wrap button.lk-sw.is-image {
	width: var(--lk-sw) !important; height: var(--lk-sw) !important; padding: 2px !important; border-radius: 50% !important;
	background: linear-gradient(160deg, #faf8f4 0%, #f1ede4 100%) !important;
	border: 1.5px solid rgba(20,20,22,.16) !important; overflow: hidden; display: inline-block !important;
}
html body .likadeo-prod-showcase-wrap button.lk-sw.is-image img {
	width: 100% !important; height: 100% !important; border-radius: 50% !important; object-fit: cover !important;
	mix-blend-mode: multiply; display: block !important; padding: 0 !important; position: static !important; transform: none !important;
}
html body .likadeo-prod-showcase-wrap button.lk-sw.is-color {
	width: calc(var(--lk-sw) * .72) !important; height: calc(var(--lk-sw) * .72) !important; padding: 0 !important; border-radius: 50% !important;
	border: 1.5px solid rgba(20,20,22,.16) !important; background-size: cover;
}
.lk-sw.is-color[data-slug="gold"] { background: radial-gradient(circle at 32% 28%, #fbf0b9 0%, #dfc05a 45%, #a88324 100%) !important; }
.lk-sw.is-color[data-slug="silver"] { background: radial-gradient(circle at 32% 28%, #ffffff 0%, #d2d6dc 48%, #9399a3 100%) !important; }
.lk-sw.is-color[data-slug="rosegold"], .lk-sw.is-color[data-slug="rose-gold"] { background: radial-gradient(circle at 32% 28%, #fce4dc 0%, #df9f8c 48%, #a66957 100%) !important; }
.lk-sw.is-color[data-slug="bicolor"] { background: linear-gradient(135deg, #eccf6d 0%, #c8a245 48%, #e2e5ea 52%, #9fa5af 100%) !important; }
.lk-sw.is-color[data-slug="pearl_white"], .lk-sw.is-color[data-slug="pearl-white"] { background: radial-gradient(circle at 32% 28%, #ffffff 0%, #f5efe4 62%, #dfd4c2 100%) !important; }
html body .likadeo-prod-showcase-wrap button.lk-sw.is-label {
	display: inline-flex !important; align-items: center !important; justify-content: center !important;
	min-height: 23px !important; height: 23px !important; padding: 2px 8px !important; margin: 0 !important;
	font-size: 11px !important; font-weight: 600 !important; line-height: 1.15 !important;
	background: #faf9f6 !important; border: 1px solid rgba(20,20,22,.16) !important; border-radius: 6px !important; color: var(--lk-text) !important;
}
@media (hover: hover) {
	html body .likadeo-prod-showcase-wrap button.lk-sw.is-image:hover,
	html body .likadeo-prod-showcase-wrap button.lk-sw.is-color:hover { transform: scale(1.13); border-color: var(--lk-accent) !important; box-shadow: 0 0 0 1.5px var(--lk-accent) !important; }
	html body .likadeo-prod-showcase-wrap button.lk-sw.is-label:hover { background: var(--lk-sw-active, var(--lk-ink)) !important; border-color: var(--lk-sw-active, var(--lk-ink)) !important; color: #fff !important; }
}
html body .likadeo-prod-showcase-wrap button.lk-sw.is-selected { border-color: var(--lk-sw-active, var(--lk-accent)) !important; box-shadow: 0 0 0 1.5px var(--lk-sw-active, var(--lk-accent)) !important; transform: scale(1.08); }
html body .likadeo-prod-showcase-wrap button.lk-sw.is-label.is-selected { background: var(--lk-sw-active, var(--lk-ink)) !important; border-color: var(--lk-sw-active, var(--lk-ink)) !important; color: #fff !important; box-shadow: none !important; transform: none; }
html body .likadeo-prod-showcase-wrap button.lk-sw.is-oos { opacity: .4; cursor: not-allowed; filter: grayscale(1); pointer-events: none; }
html body .likadeo-prod-showcase-wrap button.lk-sw.is-label.is-oos { background: #f4f4f5 !important; border-style: dashed !important; text-decoration: line-through; color: #a1a1aa !important; }
html body .likadeo-prod-showcase-wrap button.lk-sw.is-image.is-oos { border-style: dashed !important; position: relative; overflow: visible; }
html body .likadeo-prod-showcase-wrap button.lk-sw.is-image.is-oos::after { content: ""; position: absolute; left: -2px; right: -2px; top: 50%; height: 1.5px; background: #a1a1aa; transform: rotate(-45deg); border-radius: 2px; }
.lk-sw-more {
	display: inline-flex; align-items: center; justify-content: center; min-width: 24px; height: 23px; padding: 0 7px;
	border-radius: 999px; background: #faf9f6; border: 1px solid rgba(184,150,90,.42);
	font-size: 11px; font-weight: 700; line-height: 1; color: var(--lk-ink); text-decoration: none !important; transition: all .2s;
}
.lk-sw-more:hover { background: var(--lk-accent); border-color: var(--lk-accent); color: #fff; }

/* =========================================================
 * Quantity DOCK — pinned to photo bottom (AuraShop style)
 * ========================================================= */
.likadeo-action-box { display: flex; align-items: center; gap: 0; }

.lk-qty-dock {
	position: absolute;
	left: 0; right: 0; bottom: 0;
	z-index: 6;
	display: flex; align-items: center; justify-content: center;
	width: 100%; margin: 0; padding: 9px 10px;
	box-sizing: border-box;
	background: linear-gradient(to top, rgba(255,255,255,.97) 0%, rgba(255,255,255,.92) 70%, rgba(255,255,255,.86) 100%);
	box-shadow: 0 -1px 0 rgba(20,20,22,.08);
	transform: translateY(101%);
	opacity: 0; visibility: hidden; pointer-events: none;
	transition: transform .3s cubic-bezier(.22,.61,.36,1), opacity .2s ease, visibility 0s linear .3s;
	will-change: transform;
}
.lk-qty-dock.is-open {
	transform: translateY(0);
	opacity: 1; visibility: visible; pointer-events: auto;
	transition: transform .3s cubic-bezier(.22,.61,.36,1), opacity .16s ease, visibility 0s linear 0s;
}
.lk-qty {
	display: inline-flex; align-items: center;
	flex: 0 0 84px; width: 84px; height: 34px;
	border: 1px solid rgba(20,20,22,.16); border-radius: 10px;
	overflow: hidden; background: #fff; box-sizing: border-box;
}
html body .likadeo-prod-showcase-wrap .lk-qty button {
	width: 26px !important; height: 32px !important; min-width: 26px !important; min-height: 0 !important;
	padding: 0 !important; margin: 0 !important; flex: 0 0 26px;
	display: flex !important; align-items: center; justify-content: center;
	font-size: 15px !important; font-weight: 700 !important; line-height: 1 !important;
	background: #faf9f6 !important; color: var(--lk-text) !important;
	border: 0 !important; box-shadow: none !important; cursor: pointer; border-radius: 0 !important;
}
html body .likadeo-prod-showcase-wrap .lk-qty button:hover { background: #f6f0e6 !important; }
html body .likadeo-prod-showcase-wrap .lk-qty input {
	flex: 1 1 auto; width: 100% !important; min-width: 0 !important; height: 32px !important;
	padding: 0 !important; margin: 0 !important; border: 0 !important; background: #fff !important;
	text-align: center !important; font-size: 13.5px !important; font-weight: 700 !important;
	color: var(--lk-text) !important; box-shadow: none !important; -moz-appearance: textfield;
}
.lk-qty input::-webkit-outer-spin-button, .lk-qty input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }

.lk-foot .likadeo-prod-price { flex: 0 1 auto; min-width: 0; }
.lk-card-maison .lk-foot, .lk-card-arch .lk-foot, .lk-card-cameo .lk-foot, .lk-card-float .lk-foot {
	justify-content: space-between; gap: 10px;
}

.lk-card-arch .lk-qty-dock, .lk-card-cameo .lk-qty-dock {
	background: linear-gradient(to top, rgba(255,253,248,.98) 0%, rgba(255,253,248,.9) 80%, transparent 100%);
	box-shadow: none; padding-bottom: 12px;
}
.lk-card-float .lk-qty-dock {
	background: linear-gradient(to top, rgba(255,255,255,.95) 0%, rgba(255,255,255,.7) 100%);
	border-radius: 12px 12px 0 0; left: 8%; right: 8%; width: auto;
}

.lk-toast {
	position: absolute; left: 8px; right: 8px; bottom: 8px; z-index: 8; display: block; padding: 8px 10px; border-radius: 9px;
	background: rgba(20,20,22,.92); color: #fff; font-size: 11.5px; font-weight: 600; line-height: 1.35; text-align: center;
	opacity: 0; transform: translateY(6px); pointer-events: none; transition: opacity .2s ease, transform .2s ease;
}
.lk-toast[hidden] { display: none; }
.lk-toast.is-visible { opacity: 1; transform: translateY(0); }

/* =========================================================
 * Action button (shared)
 * ========================================================= */
.lk-btn-pill { --lk-btn-r: 999px; }
.lk-btn-rounded { --lk-btn-r: 10px; }
.lk-btn-square { --lk-btn-r: 3px; }

html body .likadeo-prod-showcase-wrap .likadeo-action-btn {
	position: relative !important; overflow: hidden;
	display: flex !important; align-items: center !important; justify-content: center !important;
	gap: 0 !important; width: 100%; min-height: 40px; margin: 0 !important; padding: 0 18px !important;
	font-family: inherit; font-size: 11.5px; font-weight: 700; letter-spacing: .05em; line-height: 1; text-decoration: none !important;
	color: var(--lk-btn-fg, var(--lk-text)); background: var(--lk-btn-bg, transparent);
	border: 0 !important; border-radius: var(--lk-btn-r, 999px) !important; box-shadow: none;
	cursor: pointer; -webkit-appearance: none; appearance: none; -webkit-tap-highlight-color: transparent;
	transition: background-color .22s ease, color .22s ease, transform .2s ease, box-shadow .25s ease, opacity .22s ease;
}
.lk-atc-content { display: inline-flex; align-items: center; justify-content: center; gap: 8px; transition: opacity .18s ease, transform .2s ease; }
.likadeo-action-btn .lk-ico { width: 16px; height: 16px; flex-shrink: 0; display: block; }
.lk-atc-spinner, .lk-atc-check {
	position: absolute; inset: 0; display: flex; align-items: center; justify-content: center;
	opacity: 0; transform: scale(.65); pointer-events: none;
	transition: opacity .2s ease, transform .26s cubic-bezier(.34,1.56,.64,1);
}
.likadeo-action-btn.is-loading .lk-spin-svg { animation: lk-spin .68s linear infinite !important; transform-origin: center center !important; will-change: transform; }
.likadeo-action-btn.is-loading .lk-atc-content, .likadeo-action-btn.is-added .lk-atc-content { opacity: 0; transform: scale(.84); }
.likadeo-action-btn.is-loading .lk-atc-spinner { opacity: 1; transform: scale(1); }
.likadeo-action-btn.is-loading { pointer-events: none; }
html body .likadeo-prod-showcase-wrap .likadeo-action-btn.is-added { background: var(--lk-success) !important; color: #fff !important; }
.likadeo-action-btn.is-added .lk-atc-check { opacity: 1; transform: scale(1.06); }
html body .likadeo-prod-showcase-wrap .likadeo-action-btn.is-disabled { opacity: .42; filter: grayscale(.35); cursor: not-allowed; }
@keyframes lk-spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
.likadeo-action-box .added_to_cart { display: none !important; }

.likadeo-action-box.is-foot { flex: 0 0 auto; }
html body .likadeo-prod-showcase-wrap .is-foot .likadeo-action-btn {
	width: 36px; min-width: 36px; height: 32px !important; min-height: 32px !important; max-height: 32px; padding: 0 !important;
	background: var(--lk-btn-bg, var(--lk-ink)); color: var(--lk-btn-fg, var(--wsp-pal-btn-text, #fff));
}
.is-foot .lk-btn-txt, .is-corner .lk-btn-txt { display: none; }
@media (hover: hover) {
	html body .likadeo-prod-showcase-wrap .is-foot .likadeo-action-btn:hover:not(.is-disabled):not(.is-added),
	html body .likadeo-prod-showcase-wrap .is-corner .likadeo-action-btn:hover:not(.is-disabled):not(.is-added) { background: var(--lk-btn-bg-h, var(--lk-accent)); color: var(--lk-btn-fg-h, #fff); }
}

.likadeo-action-box.is-corner { position: absolute; z-index: 5; }
.likadeo-action-box.is-corner.pos-br { bottom: 10px; inset-inline-end: 10px; }
.likadeo-action-box.is-corner.pos-bl { bottom: 10px; inset-inline-start: 10px; }
.likadeo-action-box.is-corner.pos-tr { top: 10px; inset-inline-end: 10px; }
.likadeo-action-box.is-corner.pos-tl { top: 10px; inset-inline-start: 10px; }
html body .likadeo-prod-showcase-wrap .is-corner .likadeo-action-btn {
	width: var(--lk-btn-round); height: var(--lk-btn-round); min-height: var(--lk-btn-round); padding: 0 !important;
	border-radius: min(var(--lk-btn-r), 50%) !important;
	background: var(--lk-btn-bg, var(--lk-ink)); color: var(--lk-btn-fg, #fff);
	box-shadow: 0 8px 18px -6px rgba(20,20,22,.4);
}
.lk-card-cameo .likadeo-action-box.is-corner.pos-br { bottom: 4%; inset-inline-end: 6%; }

.likadeo-action-box.is-overlay { position: absolute; inset-inline: 10px; bottom: 10px; z-index: 5; pointer-events: none; transition: transform .35s cubic-bezier(.16,1,.3,1), opacity .25s ease; }
html body .likadeo-prod-showcase-wrap .is-overlay .likadeo-action-btn {
	pointer-events: auto;
	background: var(--lk-btn-bg, rgba(255,255,255,.78));
	color: var(--lk-btn-fg, var(--lk-text));
	-webkit-backdrop-filter: blur(14px) saturate(160%); backdrop-filter: blur(14px) saturate(160%);
	box-shadow: 0 8px 24px -8px rgba(40,25,5,.28), inset 0 0 0 1px rgba(255,255,255,.7);
}
@media (hover: hover) and (pointer: fine) and (min-width: 768px) {
	.likadeo-action-box.is-overlay { opacity: 0; transform: translateY(12px); }
	.likadeo-lux-card:hover .likadeo-action-box.is-overlay,
	.likadeo-lux-card:focus-within .likadeo-action-box.is-overlay,
	.lk-btn-always .likadeo-action-box.is-overlay { opacity: 1; transform: none; }
	html body .likadeo-prod-showcase-wrap .is-overlay .likadeo-action-btn:hover:not(.is-disabled):not(.is-added) {
		background: var(--lk-btn-bg-h, var(--lk-accent)); color: var(--lk-btn-fg-h, #fff);
		box-shadow: 0 10px 26px -8px rgba(196,154,69,.55);
	}
}
@media (hover: none), (pointer: coarse), (max-width: 767px) {
	.likadeo-action-box.is-overlay { inset-inline: auto 8px; bottom: 8px; width: auto; opacity: 1; transform: none; }
	html body .likadeo-prod-showcase-wrap .is-overlay .likadeo-action-btn {
		width: var(--lk-btn-round); height: var(--lk-btn-round); min-height: var(--lk-btn-round); padding: 0 !important;
		border-radius: min(var(--lk-btn-r), 50%) !important;
		background: var(--lk-btn-bg, rgba(26,19,12,.86)); color: var(--lk-btn-fg, #fff);
	}
	.is-overlay .lk-btn-txt { display: none; }
}

.likadeo-action-box.is-inline { margin-top: auto; padding-top: 8px; }
html body .likadeo-prod-showcase-wrap .is-inline .likadeo-action-btn { box-shadow: inset 0 0 0 1px var(--lk-line); }
@media (hover: hover) {
	html body .likadeo-prod-showcase-wrap .is-inline .likadeo-action-btn:hover:not(.is-disabled):not(.is-added) { background: var(--lk-btn-bg-h, var(--lk-accent)); color: var(--lk-btn-fg-h, #fff); }
}

/* Studio foot CTA — gold ring like AuraShop mini-cta */
html body .likadeo-prod-showcase-wrap.lk-card-studio .is-foot .likadeo-action-btn {
	width: 34px; min-width: 34px; height: 34px !important; min-height: 34px !important;
	max-height: 34px; padding: 0 !important; border-radius: 50% !important;
	background: #fffefb !important; color: var(--lk-accent) !important;
	box-shadow: inset 0 0 0 1px rgba(184,150,90,.4), 0 4px 12px -6px rgba(60,40,10,.2);
}
@media (hover: hover) {
	html body .likadeo-prod-showcase-wrap.lk-card-studio .is-foot .likadeo-action-btn:hover:not(.is-disabled):not(.is-added) {
		background: var(--lk-accent) !important; color: #fff !important;
		box-shadow: 0 6px 16px -6px rgba(196,154,69,.5);
	}
}

/* Carousel nav */
.likadeo-nav-arrow {
	position: absolute; top: calc(50% - 25px); width: 36px; height: 36px;
	display: flex; align-items: center; justify-content: center; padding: 0;
	font-size: 22px; line-height: 1; color: var(--lk-text);
	background: rgba(255,255,255,.96); border: 1px solid var(--lk-line); border-radius: 50%;
	box-shadow: 0 4px 14px rgba(0,0,0,.08); cursor: pointer; z-index: 10; transition: all .25s;
}
.likadeo-nav-arrow:hover { background: var(--lk-accent); color: #fff; border-color: var(--lk-accent); }
.lk-prev { inset-inline-start: 6px; }
.lk-next { inset-inline-end: 6px; }
.likadeo-carousel-dots { display: flex; align-items: center; justify-content: center; gap: 5px; margin-top: 4px; }
.likadeo-dot { width: 6px; height: 6px; border-radius: 99px; background: #ddd5c7; cursor: pointer; transition: all .3s ease; }
.likadeo-dot.active { width: 20px; background: var(--lk-accent); }

/* Mobile */
@media (max-width: 767px) {
	.likadeo-prod-title { font-size: 12.5px; }
	.likadeo-prod-price { font-size: 14px; }
	.lk-sw-row { gap: 4px; }
	.likadeo-nav-arrow { display: none; }
	.lk-qty { flex-basis: 78px; width: 78px; }
}
@media (hover: none) { .likadeo-prod-showcase-wrap .likadeo-media-box img { transition: none !important; } }
CSS;
	}

	/**
	 * Exact preserved JS of Likadeo Luxury Product Showcase v8.0 + safe Elementor live-reinit hook.
	 */
	public static function get_js(): string {
		return <<<'JS'
window.likadeoShowcaseInit = window.likadeoShowcaseInit || function (id) {
	var wrap = document.getElementById(id);
	if (!wrap || wrap.getAttribute('data-lk-init')) return;
	wrap.setAttribute('data-lk-init', '1');

	var endpoint = wrap.getAttribute('data-wc-ajax') || '';
	var ajaxUrl = wrap.getAttribute('data-ajax') || '';
	var lang = wrap.getAttribute('data-lang') || '';
	var fineHover = !!(window.matchMedia && window.matchMedia('(hover:hover) and (pointer:fine)').matches);

	function $$(sel, ctx) { return Array.prototype.slice.call((ctx || wrap).querySelectorAll(sel)); }

	/* ---------- hover photo: only swap once it has really loaded ---------- */
	$$('.likadeo-hover-thumb').forEach(function (h) {
		var card = h.closest('.likadeo-lux-card');
		if (!card) return;
		function ok() { card.classList.add('lk-hover-ready'); }
		if (h.complete && h.naturalWidth > 0) { ok(); }
		else {
			h.addEventListener('load', ok, { once: true });
			h.addEventListener('error', function () { card.classList.remove('has-second', 'lk-hover-ready'); }, { once: true });
		}
	});

	/* ---------- toast ---------- */
	var toastTimers = {};
	function toast(card, msg) {
		if (!card || !msg) return;
		var box = card.querySelector('[data-lk-toast]');
		if (!box) return;
		box.textContent = msg; box.hidden = false;
		void box.offsetWidth;
		box.classList.add('is-visible');
		var k = card.getAttribute('data-lk-tid') || (function () { var n = 't' + Math.random().toString(36).slice(2); card.setAttribute('data-lk-tid', n); return n; })();
		clearTimeout(toastTimers[k]);
		toastTimers[k] = setTimeout(function () { box.classList.remove('is-visible'); setTimeout(function () { box.hidden = true; }, 220); }, 3400);
	}

	/* ---------- variation engine (swatch -> real variation) ---------- */
	function readVar(card) {
		if (card._lkv !== undefined) return card._lkv;
		var raw = card.getAttribute('data-lk-var'), d = null;
		if (raw) { try { d = JSON.parse(raw); } catch (e) { d = null; } }
		card._lkv = (d && d.k && d.v && d.v.length) ? d : null;
		return card._lkv;
	}
	function collectSel(card) {
		var sel = {};
		$$('.lk-sw.is-selected', card).forEach(function (sw) { sel[sw.getAttribute('data-attr')] = sw.getAttribute('data-val'); });
		return sel;
	}
	function resolve(card) {
		var data = readVar(card); if (!data) return null;
		var keys = data.k, sel = collectSel(card);
		var stockIdx = keys.length + 1, qtyIdx = keys.length + 2, matches = [];
		data.v.forEach(function (row) {
			for (var j = 0; j < keys.length; j++) {
				if (Object.prototype.hasOwnProperty.call(sel, keys[j])) {
					var cell = String(row[j + 1]);
					if (cell !== '' && cell.toLowerCase() !== String(sel[keys[j]]).toLowerCase()) return;
				}
			}
			matches.push(row);
		});
		var avail = matches.filter(function (r) { return r[stockIdx] !== 0; });
		if (avail.length) matches = avail;
		var one = matches.length === 1 ? matches[0] : null;
		return {
			chosenAny: Object.keys(sel).length > 0,
			complete: !!one,
			inStock: one ? one[stockIdx] !== 0 : false,
			stockQty: one ? (parseInt(one[qtyIdx], 10) || 0) : 0,
			variation: one
		};
	}
	function optionHasStock(data, attr, val, sel) {
		var keys = data.k, stockIdx = keys.length + 1;
		for (var i = 0; i < data.v.length; i++) {
			var row = data.v[i]; if (row[stockIdx] === 0) continue;
			var ok = true;
			for (var j = 0; j < keys.length; j++) {
				var want = (keys[j] === attr) ? val : sel[keys[j]];
				if (want === undefined || want === null || want === '') continue;
				var cell = String(row[j + 1]);
				if (cell !== '' && cell.toLowerCase() !== String(want).toLowerCase()) { ok = false; break; }
			}
			if (ok) return true;
		}
		return false;
	}
	function refreshAvail(card) {
		var data = readVar(card); if (!data) return;
		var sel = collectSel(card);
		$$('.lk-sw', card).forEach(function (sw) {
			var hard = sw.hasAttribute('data-oos');
			var soft = !optionHasStock(data, sw.getAttribute('data-attr'), sw.getAttribute('data-val'), sel);
			var oos = hard || soft;
			sw.classList.toggle('is-oos', oos);
			if (oos) { sw.setAttribute('aria-disabled', 'true'); sw.classList.remove('is-selected'); }
			else { sw.removeAttribute('aria-disabled'); }
		});
	}
	function syncCard(card) {
		var btn = card.querySelector('.lk-var-btn');
		var dock = card.querySelector('[data-lk-dock]');
		var res = resolve(card);
		if (dock) dock.classList.toggle('is-open', !!(res && res.chosenAny));
		if (!btn) return;
		var txt = btn.querySelector('.lk-btn-txt'), msg;
		if (res && res.complete && res.variation && res.inStock) {
			btn.setAttribute('data-variation-id', String(res.variation[0]));
			btn.removeAttribute('data-needs-variation');
			btn.classList.remove('is-disabled');
			msg = btn.getAttribute('data-add-msg') || '';
		} else {
			btn.setAttribute('data-variation-id', '0');
			btn.setAttribute('data-needs-variation', '1');
			btn.classList.add('is-disabled');
			msg = (res && res.complete && !res.inStock) ? btn.getAttribute('data-oos-msg') : btn.getAttribute('data-select-msg');
		}
		if (msg) { btn.setAttribute('title', msg); btn.setAttribute('aria-label', msg); if (txt) txt.textContent = msg; }
		if (dock) {
			var hard = parseInt(dock.getAttribute('data-hard-max'), 10) || 99;
			var lim = (res && res.complete && res.stockQty) ? res.stockQty : 0;
			var eff = Math.max(1, lim > 0 ? Math.min(hard, lim) : hard);
			dock.setAttribute('data-max', String(eff));
			var q = dock.querySelector('[data-lk-qty]');
			if (q) {
				var cur = Math.max(1, parseInt(q.value, 10) || 1);
				if (cur > eff) { q.value = String(eff); toast(card, btn.getAttribute('data-oos-msg') || ''); } else { q.value = String(cur); }
			}
		}
	}

	/* ---------- photo preview ---------- */
	function setPhoto(card, url) {
		var img = card.querySelector('.likadeo-main-thumb');
		if (!img || !url || img.getAttribute('src') === url) return;
		img.removeAttribute('srcset'); img.removeAttribute('sizes');
		img.setAttribute('src', url);
	}
	function selPreview(card) {
		var s = card.querySelector('.lk-sw.is-selected[data-preview]');
		return s ? s.getAttribute('data-preview') : '';
	}
	function showPhoto(card) {
		var url = card._lkHover || selPreview(card);
		setPhoto(card, url || card.getAttribute('data-lk-orig'));
		card.classList.toggle('lk-previewing', !!url);
	}

	wrap.addEventListener('click', function (e) {
		var sw = e.target.closest ? e.target.closest('.lk-sw') : null;
		if (sw) {
			e.preventDefault(); e.stopPropagation();
			if (sw.classList.contains('is-oos') || sw.hasAttribute('data-oos')) return;
			var card = sw.closest('.likadeo-lux-card'), row = sw.closest('.lk-sw-row');
			var was = sw.classList.contains('is-selected');
			if (row) $$('.lk-sw', row).forEach(function (x) { x.classList.remove('is-selected'); });
			if (!was) sw.classList.add('is-selected');
			card._lkHover = '';
			refreshAvail(card); syncCard(card); showPhoto(card);
			return;
		}
		var m = e.target.closest ? e.target.closest('[data-lk-minus],[data-lk-plus]') : null;
		if (m) {
			e.preventDefault(); e.stopPropagation();
			var d = m.closest('[data-lk-dock]'), qi = d.querySelector('[data-lk-qty]');
			var mx = parseInt(d.getAttribute('data-max'), 10) || 99, v = Math.max(1, parseInt(qi.value, 10) || 1);
			v += m.hasAttribute('data-lk-plus') ? 1 : -1;
			if (v > mx) { v = mx; toast(d.closest('.likadeo-lux-card'), (d.closest('.likadeo-lux-card').querySelector('.lk-var-btn') || m).getAttribute('data-oos-msg') || ''); }
			qi.value = String(Math.max(1, v));
			return;
		}
		var btn = e.target.closest ? e.target.closest('.lk-ajax-cart') : null;
		if (btn) { e.preventDefault(); e.stopPropagation(); addToCart(btn); }
	}, true);
	wrap.addEventListener('input', function (e) {
		if (e.target && e.target.hasAttribute && e.target.hasAttribute('data-lk-qty')) {
			e.target.value = e.target.value.replace(/[^0-9]/g, '').slice(0, 4);
		}
	});
	if (fineHover) {
		wrap.addEventListener('mouseover', function (e) {
			var sw = e.target.closest ? e.target.closest('.lk-sw[data-preview]') : null;
			if (!sw || sw.classList.contains('is-oos')) return;
			var card = sw.closest('.likadeo-lux-card');
			card._lkHover = sw.getAttribute('data-preview'); showPhoto(card);
		});
		wrap.addEventListener('mouseout', function (e) {
			var sw = e.target.closest ? e.target.closest('.lk-sw[data-preview]') : null;
			if (!sw) return;
			var card = sw.closest('.likadeo-lux-card');
			card._lkHover = ''; showPhoto(card);
		});
	}

	/* ---------- add to cart ---------- */
	function applyFragments(fr) {
		if (!fr || typeof fr !== 'object') return;
		Object.keys(fr).forEach(function (sel) {
			var html = fr[sel]; if (typeof html !== 'string') return;
			try {
				if (window.jQuery) { window.jQuery(sel).replaceWith(html); }
				else { document.querySelectorAll(sel).forEach(function (el) { el.outerHTML = html; }); }
			} catch (err) {}
		});
		if (window.jQuery) window.jQuery(document.body).trigger('wc_fragments_refreshed');
	}
	function openThemeCart() {
		var st = window.woodmart_settings || {};
		if (st.add_to_cart_action === 'nothing') return;
		var side = document.querySelector('.cart-widget-side');
		if (!side || side.classList.contains('wd-opened') || !window.jQuery) return;
		var op = window.jQuery('.cart-widget-opener').first();
		if (op.length) op.trigger('wdOpenWidgetCart');
	}
	function addToCart(btn) {
		if (btn.classList.contains('is-loading') || btn.classList.contains('is-added')) return;
		var card = btn.closest('.likadeo-lux-card');
		if (btn.getAttribute('data-needs-variation') === '1') {
			toast(card, btn.getAttribute('data-select-msg')); return;
		}
		var parentId = btn.getAttribute('data-product-id');
		var vid = btn.getAttribute('data-variation-id');
		vid = (vid && vid !== '0') ? vid : '';
		var qty = 1, dock = card ? card.querySelector('[data-lk-dock]') : null;
		if (dock) {
			var qi = dock.querySelector('[data-lk-qty]'), mx = parseInt(dock.getAttribute('data-max'), 10) || 99;
			qty = Math.min(Math.max(1, parseInt(qi.value, 10) || 1), mx); qi.value = String(qty);
		} else { qty = parseInt(btn.getAttribute('data-quantity'), 10) || 1; }

		var attrs = {};
		if (vid) {
			var res0 = resolve(card), data0 = readVar(card);
			if (res0 && res0.variation && data0) {
				var sel0 = collectSel(card);
				data0.k.forEach(function (k, j) { var c = String(res0.variation[j + 1]); attrs[k] = c !== '' ? c : (sel0[k] || ''); });
			}
		}
		var fail = btn.getAttribute('data-error-msg');
		btn.classList.add('is-loading');

		function done(res) {
			btn.classList.remove('is-loading');
			btn.classList.add('is-added');
			var fr = res && res.fragments ? res.fragments : {};
			applyFragments(fr);
			if (window.jQuery) {
				window.jQuery(document.body).trigger('added_to_cart', [fr, (res && res.cart_hash) || '', window.jQuery()]);
				window.jQuery(document.body).trigger('wc_fragment_refresh');
			}
			if (dock) setTimeout(function () { dock.classList.remove('is-open'); var q2 = dock.querySelector('[data-lk-qty]'); if (q2) q2.value = '1'; }, 420);
			setTimeout(openThemeCart, 180);
			setTimeout(function () { btn.classList.remove('is-added'); }, 1550);
		}
		function failed(msg) { btn.classList.remove('is-loading'); toast(card, msg || fail); }

		function tier1() {
			var fd = new URLSearchParams();
			fd.append('action', 'likadeo_add_to_cart');
			fd.append('product_id', parentId); fd.append('variation_id', vid); fd.append('quantity', String(qty));
			fd.append('attributes', JSON.stringify(attrs)); fd.append('lang', lang);
			return fetch(ajaxUrl, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: fd.toString() })
				.then(function (r) { return r.json(); });
		}
		function tier2() {
			var fd = new URLSearchParams();
			fd.append('product_id', vid || parentId); fd.append('quantity', String(qty));
			var url = endpoint + (lang ? (endpoint.indexOf('?') > -1 ? '&' : '?') + 'lang=' + encodeURIComponent(lang) : '');
			return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' }, body: fd.toString() })
				.then(function (r) { return r.json(); })
				.then(function (r) { if (r && !r.error) return { success: true, data: r }; return { success: false, data: { message: '' } }; });
		}

		(ajaxUrl ? tier1() : Promise.reject())
			.catch(function () { return endpoint ? tier2() : { success: false, data: { message: '' } }; })
			.then(function (r) {
				if (r && r.success) { done(r.data); } else { failed(r && r.data && r.data.message); }
			})
			.catch(function () { failed(''); });
	}

	/* ---------- 3D tilt (Levitate style) ---------- */
	var tilt = parseFloat(wrap.getAttribute('data-tilt')) || 0;
	var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
	if (tilt > 0 && fineHover && !reduce && wrap.classList.contains('lk-card-float')) {
		$$('.likadeo-lux-card').forEach(function (card) {
			var raf = 0;
			card.addEventListener('pointermove', function (e) {
				if (raf) cancelAnimationFrame(raf);
				raf = requestAnimationFrame(function () {
					var r = card.getBoundingClientRect();
					var nx = ((e.clientX - r.left) / r.width) * 2 - 1;
					var ny = ((e.clientY - r.top) / r.height) * 2 - 1;
					card.style.setProperty('--lk-ry', (nx * tilt).toFixed(2) + 'deg');
					card.style.setProperty('--lk-rx', (-ny * tilt).toFixed(2) + 'deg');
					card.style.setProperty('--lk-shx', (-nx * 12).toFixed(1) + 'px');
				});
			});
			card.addEventListener('pointerleave', function () {
				if (raf) cancelAnimationFrame(raf);
				card.style.setProperty('--lk-ry', '0deg');
				card.style.setProperty('--lk-rx', '0deg');
				card.style.setProperty('--lk-shx', '0px');
			});
		});
	}

	/* ---------- Carousel ---------- */
	if (!wrap.classList.contains('is-carousel')) return;
	var track = wrap.querySelector('.likadeo-track');
	if (!track) return;
	var prev = wrap.querySelector('.lk-prev'), next = wrap.querySelector('.lk-next');
	var dotsEl = wrap.querySelector('.likadeo-carousel-dots');
	var sign = getComputedStyle(track).direction === 'rtl' ? -1 : 1;

	function maxScroll() { return Math.max(0, track.scrollWidth - track.clientWidth); }
	function pos() { return Math.abs(track.scrollLeft); }
	function pageCount() { return maxScroll() < 4 ? 1 : Math.ceil(track.scrollWidth / track.clientWidth - 0.05); }
	function stepPx() {
		var first = track.firstElementChild; if (!first) return track.clientWidth;
		var gap = parseFloat(getComputedStyle(track).columnGap) || 0;
		var cw = first.getBoundingClientRect().width + gap;
		return cw * Math.max(1, Math.floor(track.clientWidth / cw + 0.05));
	}
	function go(dir) {
		if (dir > 0 && pos() >= maxScroll() - 3) { track.scrollTo({ left: 0, behavior: 'smooth' }); return; }
		if (dir < 0 && pos() <= 3) { track.scrollTo({ left: sign * maxScroll(), behavior: 'smooth' }); return; }
		track.scrollBy({ left: sign * dir * stepPx(), behavior: 'smooth' });
	}
	function buildDots() {
		var n = pageCount();
		wrap.classList.toggle('lk-single', n <= 1);
		if (!dotsEl) return;
		dotsEl.innerHTML = '';
		for (var i = 0; i < n; i++) {
			(function (i) {
				var d = document.createElement('span');
				d.className = 'likadeo-dot';
				d.addEventListener('click', function () {
					track.scrollTo({ left: sign * (n > 1 ? i * maxScroll() / (n - 1) : 0), behavior: 'smooth' });
				});
				dotsEl.appendChild(d);
			})(i);
		}
		updateDots();
	}
	function updateDots() {
		if (!dotsEl) return;
		var dots = dotsEl.children, n = dots.length;
		var idx = n > 1 && maxScroll() ? Math.round(pos() / maxScroll() * (n - 1)) : 0;
		for (var i = 0; i < n; i++) dots[i].classList.toggle('active', i === idx);
	}
	var raf2;
	track.addEventListener('scroll', function () {
		if (raf2) cancelAnimationFrame(raf2);
		raf2 = requestAnimationFrame(updateDots);
	}, { passive: true });
	var rt;
	window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(buildDots, 150); });
	if (prev) prev.addEventListener('click', function () { go(-1); });
	if (next) next.addEventListener('click', function () { go(1); });
	buildDots();
	window.addEventListener('load', buildDots);

	if (wrap.getAttribute('data-autoplay') === 'yes') {
		var speed = parseInt(wrap.getAttribute('data-speed'), 10) || 4500, timer = null, paused = false;
		function stop() { if (timer) clearInterval(timer); timer = null; }
		function start() { stop(); timer = setInterval(function () { if (!paused && !document.hidden && pageCount() > 1) go(1); }, speed); }
		['mouseenter', 'focusin', 'touchstart'].forEach(function (ev) { wrap.addEventListener(ev, function () { paused = true; }, { passive: true }); });
		['mouseleave', 'focusout'].forEach(function (ev) { wrap.addEventListener(ev, function () { paused = false; }); });
		wrap.addEventListener('touchend', function () { setTimeout(function () { paused = false; }, 4000); }, { passive: true });
		start();
	}
};

(function () {
	function bootAll(scope) {
		var root = scope && scope.querySelectorAll ? scope : document;
		var list = root.querySelectorAll('.likadeo-prod-showcase-wrap[id]:not([data-lk-init])');
		for (var i = 0; i < list.length; i++) {
			window.likadeoShowcaseInit(list[i].id);
		}
	}
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', function () { bootAll(document); });
	} else {
		bootAll(document);
	}
	if (window.jQuery) {
		window.jQuery(window).on('elementor/frontend/init', function () {
			if (window.elementorFrontend && window.elementorFrontend.hooks) {
				window.elementorFrontend.hooks.addAction('frontend/element_ready/likadeo_ultimate_products.default', function ($el) {
					bootAll($el && $el[0] ? $el[0] : document);
				});
			}
		});
	}
})();
JS;
	}

	/**
	 * Register submenu under Veltron Commerce Hub.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Product Showcase', 'wsp-elementor-product' ),
			__( 'Product Showcase', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Warn if standalone Product Showcase snippet is still active.
	 */
	public static function render_conflict_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen ? (string) $screen->id : '';
		if ( ! Admin_Hub::is_hub_admin_screen() && false === strpos( $screen_id, 'snippets' ) && 'plugins' !== $screen_id ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Veltron Commerce Showcase Widget Notice:', 'wsp-elementor-product' ); ?></strong>
				<?php
				esc_html_e(
					'A standalone legacy Product Showcase Code Snippet is still active and managing the showcase widget. Deactivate it so Veltron Commerce manages all Product Showcase cards, defaults, Loyalty earn badges, and `[veltron_showcase]` shortcodes directly.',
					'wsp-elementor-product'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save Product Showcase global defaults from Admin Hub.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$style = sanitize_key( wp_unslash( $_POST['card_style'] ?? 'studio' ) );
		if ( ! in_array( $style, array( 'studio', 'maison', 'arch', 'cameo', 'float' ), true ) ) {
			$style = 'studio';
		}
		$layout = sanitize_key( wp_unslash( $_POST['layout_type'] ?? 'grid' ) );
		if ( ! in_array( $layout, array( 'grid', 'carousel' ), true ) ) {
			$layout = 'grid';
		}
		$hover = sanitize_key( wp_unslash( $_POST['card_hover'] ?? 'lift' ) );
		if ( ! in_array( $hover, array( 'lift', 'glow', 'zoom', 'none' ), true ) ) {
			$hover = 'lift';
		}
		$orderby = sanitize_key( wp_unslash( $_POST['orderby'] ?? 'date' ) );
		if ( ! in_array( $orderby, array( 'date', 'popularity', 'price', 'price-desc', 'rand' ), true ) ) {
			$orderby = 'date';
		}
		$img_size = sanitize_key( wp_unslash( $_POST['image_size'] ?? 'woocommerce_single' ) );
		if ( ! in_array( $img_size, array( 'woocommerce_single', 'large', 'woocommerce_thumbnail' ), true ) ) {
			$img_size = 'woocommerce_single';
		}
		$stage = sanitize_key( wp_unslash( $_POST['stage_tone'] ?? 'auto' ) );
		if ( ! in_array( $stage, array( 'auto', 'none', 'ivory', 'alabaster', 'pure_white', 'blush', 'champagne', 'custom' ), true ) ) {
			$stage = 'auto';
		}
		$blend = sanitize_key( wp_unslash( $_POST['blend_mode'] ?? 'auto' ) );
		if ( ! in_array( $blend, array( 'auto', 'on', 'off' ), true ) ) {
			$blend = 'auto';
		}
		$sw_prio = sanitize_key( wp_unslash( $_POST['swatch_priority'] ?? 'auto' ) );
		if ( ! in_array( $sw_prio, array( 'auto', 'color', 'size' ), true ) ) {
			$sw_prio = 'auto';
		}
		$accent = sanitize_hex_color( wp_unslash( $_POST['accent_color'] ?? '#b8965a' ) );

		self::save_admin_config(
			array(
				'enabled'              => ! empty( $_POST['enabled'] ) ? 'yes' : 'no',
				'enforce_global'       => ! empty( $_POST['enforce_global'] ) ? 'yes' : 'no',
				'layout_type'          => $layout,
				'card_style'           => $style,
				'card_hover'           => $hover,
				'accent_line'          => ! empty( $_POST['accent_line'] ) ? 'yes' : 'no',
				'cols_grid'            => (string) min( 6, max( 1, absint( $_POST['cols_grid'] ?? 4 ) ) ),
				'cols_carousel'        => sanitize_text_field( wp_unslash( $_POST['cols_carousel'] ?? '4' ) ),
				'posts_per_page'       => min( 60, max( 1, absint( $_POST['posts_per_page'] ?? 8 ) ) ),
				'orderby'              => $orderby,
				'hide_out_of_stock'    => ! empty( $_POST['hide_out_of_stock'] ) ? 'yes' : 'no',
				'image_size'           => $img_size,
				'stage_tone'           => $stage,
				'blend_mode'           => $blend,
				'show_secondary_image' => ! empty( $_POST['show_secondary_image'] ) ? 'yes' : 'no',
				'show_title'           => ! empty( $_POST['show_title'] ) ? 'yes' : 'no',
				'show_price'           => ! empty( $_POST['show_price'] ) ? 'yes' : 'no',
				'show_category'        => ! empty( $_POST['show_category'] ) ? 'yes' : 'no',
				'show_rating'          => ! empty( $_POST['show_rating'] ) ? 'yes' : 'no',
				'show_excerpt'         => ! empty( $_POST['show_excerpt'] ) ? 'yes' : 'no',
				'show_swatches'        => ! empty( $_POST['show_swatches'] ) ? 'yes' : 'no',
				'swatch_priority'      => $sw_prio,
				'max_swatches'         => min( 12, max( 1, absint( $_POST['max_swatches'] ?? 5 ) ) ),
				'show_qty_dock'        => ! empty( $_POST['show_qty_dock'] ) ? 'yes' : 'no',
				'show_button'          => ! empty( $_POST['show_button'] ) ? 'yes' : 'no',
				'badge_sale'           => ! empty( $_POST['badge_sale'] ) ? 'yes' : 'no',
				'badge_new'            => ! empty( $_POST['badge_new'] ) ? 'yes' : 'no',
				'badge_new_days'       => min( 180, max( 1, absint( $_POST['badge_new_days'] ?? 21 ) ) ),
				'badge_soldout'        => ! empty( $_POST['badge_soldout'] ) ? 'yes' : 'no',
				'badge_loyalty'        => ! empty( $_POST['badge_loyalty'] ) ? 'yes' : 'no',
				'accent_color'         => $accent ? $accent : '#b8965a',
			)
		);

		$ret_page = isset( $_REQUEST['wsp_return_page'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['wsp_return_page'] ) ) : '';
		if ( 'wsp-smart-suite' === $ret_page ) {
			wp_safe_redirect( admin_url( 'admin.php?page=wsp-smart-suite&tab=showcase&wsp_sc_saved=1' ) );
		} else {
			wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_sc_saved=1' ) );
		}
		exit;
	}

	/**
	 * Render standalone Product Showcase settings page (also accessible inside Shop & Archive Builder).
	 */
	public static function render_admin_page(): void {
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>
			<?php self::render_embedded_panel( self::MENU_SLUG ); ?>
		</div>
		<?php
	}

	/**
	 * Render embeddable Product Showcase settings & shortcode panel.
	 */
	public static function render_embedded_panel( string $host_page = self::MENU_SLUG ): void {
		$cfg   = self::get_admin_config();
		$lp_on = class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) && Loyalty_Points::is_enabled();
		?>
			<?php if ( self::$snippet_conflict ) : ?>
				<div class="wsp-hub-notice is-error">
					<strong><?php esc_html_e( 'Standalone Showcase Snippet Active:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Deactivate your standalone legacy Product Showcase Code Snippet so Veltron Commerce manages the widget and its defaults cleanly.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( self::MENU_SLUG === $host_page && isset( $_GET['wsp_sc_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Product Showcase defaults saved successfully.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Showcase Engine', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">
						<?php echo self::$snippet_conflict ? esc_html__( 'Legacy Snippet Active', 'wsp-elementor-product' ) : ( self::is_enabled() ? esc_html__( 'Managed by Veltron Commerce', 'wsp-elementor-product' ) : esc_html__( 'Disabled', 'wsp-elementor-product' ) ); ?>
					</strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( '5 Card Presets preserved 100%', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Elementor Widget', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:14px;"><code>likadeo_ultimate_products</code></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Category: Veltron Commerce Showcase Elements', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Shortcodes', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:14px;"><code>[veltron_showcase]</code></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Aliases: [veltron_products], [likadeo_showcase]', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Swatches & AJAX Cart', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;"><code>likadeo_add_to_cart</code></strong>
					<span class="wsp-hub-kpi-sub"><?php echo $lp_on ? esc_html__( 'Polylang DE/FR/FA/EN + Loyalty Badge ready', 'wsp-elementor-product' ) : esc_html__( 'Polylang DE/FR/FA/EN + Theme Side Cart', 'wsp-elementor-product' ); ?></span>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
				<input type="hidden" name="wsp_return_page" value="<?php echo esc_attr( $host_page ); ?>" />
				<?php wp_nonce_field( self::NONCE_SAVE ); ?>

				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( '1. Product Showcase Defaults & Global Controls', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'All 5 card styles (Atelier Studio, Maison Luxe, Arch Window, Jewel Frame, Levitate 3D), studio blend, swatch-to-variation picker & qty dock preserved identically. Set defaults for [veltron_showcase] & Elementor widgets.', 'wsp-elementor-product' ); ?></p>
						</div>
						<label class="wsp-toggle">
							<input type="checkbox" name="enabled" value="1" <?php checked( 'yes' === ( $cfg['enabled'] ?? 'yes' ) ); ?> />
							<span class="wsp-toggle-track"></span>
						</label>
					</div>

					<div class="wsp-lp-toggles-grid" style="margin-bottom:16px;">
						<label class="wsp-lp-switch-row" style="grid-column:1 / -1;background:#fffbf2;border-color:#e8d7b8;">
							<span>
								<strong><?php esc_html_e( 'Strict Override Mode (Lock Elementor Showcase Widgets)', 'wsp-elementor-product' ); ?></strong>
								<small><?php esc_html_e( 'Optional. By default Elementor widget settings & Style tab win (Elementor-first). Enable only to lock Showcase widgets to the defaults below.', 'wsp-elementor-product' ); ?></small>
							</span>
							<span class="wsp-toggle"><input type="checkbox" name="enforce_global" value="1" <?php checked( 'yes' === ( $cfg['enforce_global'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>

					<div class="wsp-hub-form-grid">
						<div class="wsp-hub-field">
							<label for="wsp_sc_style"><?php esc_html_e( 'Default Card Style', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_style" name="card_style">
								<option value="studio" <?php selected( $cfg['card_style'] ?? 'studio', 'studio' ); ?>><?php esc_html_e( 'Atelier Studio', 'wsp-elementor-product' ); ?></option>
								<option value="maison" <?php selected( $cfg['card_style'] ?? 'studio', 'maison' ); ?>><?php esc_html_e( 'Maison Luxe', 'wsp-elementor-product' ); ?></option>
								<option value="arch" <?php selected( $cfg['card_style'] ?? 'studio', 'arch' ); ?>><?php esc_html_e( 'Arch Window', 'wsp-elementor-product' ); ?></option>
								<option value="cameo" <?php selected( $cfg['card_style'] ?? 'studio', 'cameo' ); ?>><?php esc_html_e( 'Jewel Frame', 'wsp-elementor-product' ); ?></option>
								<option value="float" <?php selected( $cfg['card_style'] ?? 'studio', 'float' ); ?>><?php esc_html_e( 'Levitate 3D', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_layout"><?php esc_html_e( 'Default Layout Mode', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_layout" name="layout_type">
								<option value="grid" <?php selected( $cfg['layout_type'] ?? 'grid', 'grid' ); ?>><?php esc_html_e( 'Grid', 'wsp-elementor-product' ); ?></option>
								<option value="carousel" <?php selected( $cfg['layout_type'] ?? 'grid', 'carousel' ); ?>><?php esc_html_e( 'Carousel', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_hover"><?php esc_html_e( 'Default Hover Effect', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_hover" name="card_hover">
								<option value="lift" <?php selected( $cfg['card_hover'] ?? 'lift', 'lift' ); ?>><?php esc_html_e( 'Lift', 'wsp-elementor-product' ); ?></option>
								<option value="glow" <?php selected( $cfg['card_hover'] ?? 'lift', 'glow' ); ?>><?php esc_html_e( 'Gold Glow', 'wsp-elementor-product' ); ?></option>
								<option value="zoom" <?php selected( $cfg['card_hover'] ?? 'lift', 'zoom' ); ?>><?php esc_html_e( 'Image Zoom', 'wsp-elementor-product' ); ?></option>
								<option value="none" <?php selected( $cfg['card_hover'] ?? 'lift', 'none' ); ?>><?php esc_html_e( 'None', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_cols"><?php esc_html_e( 'Default Grid Columns', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_cols" name="cols_grid">
								<?php for ( $i = 1; $i <= 6; $i++ ) : ?>
									<option value="<?php echo esc_attr( (string) $i ); ?>" <?php selected( (string) ( $cfg['cols_grid'] ?? '4' ), (string) $i ); ?>><?php echo esc_html( (string) $i ); ?></option>
								<?php endfor; ?>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_cols_car"><?php esc_html_e( 'Default Carousel Visible Slides', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_cols_car" name="cols_carousel">
								<?php foreach ( array( '1', '2', '2.5', '3', '3.5', '4', '5', '6' ) as $opt_c ) : ?>
									<option value="<?php echo esc_attr( $opt_c ); ?>" <?php selected( (string) ( $cfg['cols_carousel'] ?? '4' ), $opt_c ); ?>><?php echo esc_html( $opt_c ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_count"><?php esc_html_e( 'Default Products Count', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sc_count" type="number" min="1" max="60" name="posts_per_page" value="<?php echo absint( $cfg['posts_per_page'] ?? 8 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_order"><?php esc_html_e( 'Default Order By', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_order" name="orderby">
								<option value="date" <?php selected( $cfg['orderby'] ?? 'date', 'date' ); ?>><?php esc_html_e( 'Newest', 'wsp-elementor-product' ); ?></option>
								<option value="popularity" <?php selected( $cfg['orderby'] ?? 'date', 'popularity' ); ?>><?php esc_html_e( 'Popularity', 'wsp-elementor-product' ); ?></option>
								<option value="price" <?php selected( $cfg['orderby'] ?? 'date', 'price' ); ?>><?php esc_html_e( 'Price: Low to High', 'wsp-elementor-product' ); ?></option>
								<option value="price-desc" <?php selected( $cfg['orderby'] ?? 'date', 'price-desc' ); ?>><?php esc_html_e( 'Price: High to Low', 'wsp-elementor-product' ); ?></option>
								<option value="rand" <?php selected( $cfg['orderby'] ?? 'date', 'rand' ); ?>><?php esc_html_e( 'Random', 'wsp-elementor-product' ); ?></option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_img"><?php esc_html_e( 'Default Image Size', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_img" name="image_size">
								<option value="woocommerce_single" <?php selected( $cfg['image_size'] ?? 'woocommerce_single', 'woocommerce_single' ); ?>>WooCommerce Single</option>
								<option value="large" <?php selected( $cfg['image_size'] ?? 'woocommerce_single', 'large' ); ?>>Large</option>
								<option value="woocommerce_thumbnail" <?php selected( $cfg['image_size'] ?? 'woocommerce_single', 'woocommerce_thumbnail' ); ?>>WooCommerce Thumbnail</option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_stage"><?php esc_html_e( 'Default Stage Tone', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_stage" name="stage_tone">
								<option value="auto" <?php selected( $cfg['stage_tone'] ?? 'auto', 'auto' ); ?>>Auto</option>
								<option value="ivory" <?php selected( $cfg['stage_tone'] ?? 'auto', 'ivory' ); ?>>Warm Champagne Ivory</option>
								<option value="alabaster" <?php selected( $cfg['stage_tone'] ?? 'auto', 'alabaster' ); ?>>Soft Alabaster</option>
								<option value="pure_white" <?php selected( $cfg['stage_tone'] ?? 'auto', 'pure_white' ); ?>>Pure Studio White</option>
								<option value="blush" <?php selected( $cfg['stage_tone'] ?? 'auto', 'blush' ); ?>>Blush Rosé</option>
								<option value="champagne" <?php selected( $cfg['stage_tone'] ?? 'auto', 'champagne' ); ?>>Champagne Gold</option>
								<option value="grocery" <?php selected( $cfg['stage_tone'] ?? 'auto', 'grocery' ); ?>>Fresh Market Mint</option>
								<option value="bistro" <?php selected( $cfg['stage_tone'] ?? 'auto', 'bistro' ); ?>>Bistro Cream &amp; Amber</option>
								<option value="perfume" <?php selected( $cfg['stage_tone'] ?? 'auto', 'perfume' ); ?>>Perfume Atelier Stone</option>
								<option value="none" <?php selected( $cfg['stage_tone'] ?? 'auto', 'none' ); ?>>None</option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_blend"><?php esc_html_e( 'Default Studio Blend', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_blend" name="blend_mode">
								<option value="auto" <?php selected( $cfg['blend_mode'] ?? 'auto', 'auto' ); ?>>Auto (On)</option>
								<option value="on" <?php selected( $cfg['blend_mode'] ?? 'auto', 'on' ); ?>>On (Multiply)</option>
								<option value="off" <?php selected( $cfg['blend_mode'] ?? 'auto', 'off' ); ?>>Off</option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_swprio"><?php esc_html_e( 'Default Swatch Attributes', 'wsp-elementor-product' ); ?></label>
							<select id="wsp_sc_swprio" name="swatch_priority">
								<option value="auto" <?php selected( $cfg['swatch_priority'] ?? 'auto', 'auto' ); ?>>Auto (All, Color first)</option>
								<option value="color" <?php selected( $cfg['swatch_priority'] ?? 'auto', 'color' ); ?>>Color / Material only</option>
								<option value="size" <?php selected( $cfg['swatch_priority'] ?? 'auto', 'size' ); ?>>Size only</option>
							</select>
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_maxsw"><?php esc_html_e( 'Default Max Swatches per Row', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sc_maxsw" type="number" min="1" max="12" name="max_swatches" value="<?php echo absint( $cfg['max_swatches'] ?? 5 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_newdays"><?php esc_html_e( 'Default "New" Badge Window (days)', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sc_newdays" type="number" min="1" max="180" name="badge_new_days" value="<?php echo absint( $cfg['badge_new_days'] ?? 21 ); ?>" />
						</div>
						<div class="wsp-hub-field">
							<label for="wsp_sc_accent"><?php esc_html_e( 'Default Gold Accent Color', 'wsp-elementor-product' ); ?></label>
							<input id="wsp_sc_accent" type="color" name="accent_color" value="<?php echo esc_attr( (string) ( $cfg['accent_color'] ?? '#b8965a' ) ); ?>" />
						</div>
					</div>

					<div class="wsp-lp-toggles-grid" style="margin-top:16px;">
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show Swatches on Card', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Interactive variation swatch selection directly on product cards.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_swatches" value="1" <?php checked( 'yes' === ( $cfg['show_swatches'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Slide-Up Quantity Dock', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Reveals qty stepper over photo bottom when selecting a swatch.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_qty_dock" value="1" <?php checked( 'yes' === ( $cfg['show_qty_dock'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Secondary Hover Photo', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Preloads & fades to second gallery photo on desktop hover.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_secondary_image" value="1" <?php checked( 'yes' === ( $cfg['show_secondary_image'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Gold Accent Line on Hover', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Shimmer gold top hairline on Studio & Maison cards.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="accent_line" value="1" <?php checked( 'yes' === ( $cfg['accent_line'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show Category', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Show primary category badge inside info area.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_category" value="1" <?php checked( 'yes' === ( $cfg['show_category'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show Product Title', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Display product title in configured slot.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_title" value="1" <?php checked( 'yes' === ( $cfg['show_title'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show Product Price', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Display formatted WooCommerce price.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_price" value="1" <?php checked( 'yes' === ( $cfg['show_price'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show Action Cart Button', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'AJAX Add-to-Cart / Option link button.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_button" value="1" <?php checked( 'yes' === ( $cfg['show_button'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show Star Rating', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Display product review rating summary.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_rating" value="1" <?php checked( 'yes' === ( $cfg['show_rating'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show Short Description', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Compact 12-word excerpt below swatches.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="show_excerpt" value="1" <?php checked( 'yes' === ( $cfg['show_excerpt'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Hide Out of Stock Products', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Filter query to in-stock products only.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="hide_out_of_stock" value="1" <?php checked( 'yes' === ( $cfg['hide_out_of_stock'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show "Sale" Badge', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Display discount percentage badge on sale products.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="badge_sale" value="1" <?php checked( 'yes' === ( $cfg['badge_sale'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show "New" Badge', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Show New pill for recently published products.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="badge_new" value="1" <?php checked( 'yes' === ( $cfg['badge_new'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Default: Show "Sold Out" Badge', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Highlight out-of-stock cards clearly.', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="badge_soldout" value="1" <?php checked( 'yes' === ( $cfg['badge_soldout'] ?? 'yes' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
						<label class="wsp-lp-switch-row">
							<span><strong><?php esc_html_e( 'Optional: Loyalty Earn Points Badge', 'wsp-elementor-product' ); ?></strong><small><?php esc_html_e( 'Shows ★ +X pts earn badge on cards (can also be toggled per Elementor widget).', 'wsp-elementor-product' ); ?></small></span>
							<span class="wsp-toggle"><input type="checkbox" name="badge_loyalty" value="1" <?php checked( 'yes' === ( $cfg['badge_loyalty'] ?? 'no' ) ); ?> /><span class="wsp-toggle-track"></span></span>
						</label>
					</div>

					<div class="wsp-hub-save-bar">
						<button type="submit" class="button button-primary button-hero">
							<?php esc_html_e( 'Save Product Showcase Defaults', 'wsp-elementor-product' ); ?>
						</button>
					</div>
				</section>
			</form>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Shortcode Examples', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Embed Product Showcases anywhere without Elementor, or drop the `Veltron Product Showcase (Grid & Carousel)` (`likadeo_ultimate_products`) widget in Elementor.', 'wsp-elementor-product' ); ?></p>
					</div>
				</div>
				<div class="wsp-hub-compat-grid">
					<div>
						<strong><?php esc_html_e( 'Standard Carousel / Grid Shortcode', 'wsp-elementor-product' ); ?></strong>
						<p><code>[veltron_showcase style="studio" layout="carousel" count="8" cols="4"]</code></p>
						<p><code>[veltron_showcase style="cameo" source="on_sale" count="4" loyalty="yes"]</code></p>
					</div>
					<div>
						<strong><?php esc_html_e( 'Available Parameters', 'wsp-elementor-product' ); ?></strong>
						<p><code>style="studio|maison|arch|cameo|float"</code> · <code>layout="grid|carousel"</code> · <code>source="all|featured|on_sale|best_selling|manual"</code> · <code>cats="rings,necklaces"</code> · <code>ids="12,34"</code> · <code>loyalty="yes|no"</code></p>
					</div>
				</div>
			</section>
		<?php
	}
}
