<?php
/**
 * Veltron AI Smart Search — semantic, typo-tolerant, voice & visual product search.
 *
 * Powers:
 *  - `[veltron_ai_search]` shortcode and the `wsp_ai_search` Elementor widget.
 *  - AJAX endpoint `wsp_ai_search` (public, nonce-protected, rate-limited).
 *  - Understands descriptive queries ("waterproof laptop bag under 80 €"), typos
 *    ("lether wallett"), and the shopper's own language.
 *  - Voice search through the browser SpeechRecognition API (no server cost).
 *  - Image search: the shopper uploads / photographs an item, the plugin extracts
 *    the dominant colour + visual keywords locally (canvas, zero upload of the raw
 *    file to third parties) and matches nearest catalog colours. When an external
 *    vision-capable model is configured, it can additionally caption the image.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_Search {

	const AJAX_SEARCH = 'wsp_ai_search';
	const AJAX_VISUAL = 'wsp_ai_visual_search';
	const NONCE_ACTION = 'wsp_ai_search_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_shortcode( 'veltron_ai_search', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_' . self::AJAX_SEARCH, array( __CLASS__, 'ajax_search' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_SEARCH, array( __CLASS__, 'ajax_search' ) );
		add_action( 'wp_ajax_' . self::AJAX_VISUAL, array( __CLASS__, 'ajax_visual_search' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX_VISUAL, array( __CLASS__, 'ajax_visual_search' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		add_action( 'wp_footer', array( __CLASS__, 'maybe_render_overlay' ), 30 );
	}

	/**
	 * Whether the module is enabled.
	 */
	public static function is_enabled(): bool {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'ai_search' ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Per-module settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$saved = get_option( 'wsp_ai_search_config', array() );
		$defs  = array(
			'enable_voice'     => 'yes',
			'enable_visual'    => 'yes',
			'typo_tolerance'   => 'yes',
			'min_chars'        => 2,
			'debounce_ms'      => 260,
			'show_reasons'     => 'yes',
			'show_popular'     => 'yes',
			'max_results'      => 8,
			'color_style'      => 'gold',
			'layout'           => 'pill',
			'placeholder'      => '',
			'llm_rerank'       => 'yes',
					'rate_limit'       => 40,
			// Placement. A shortcode alone meant the feature existed but never
			// appeared on the storefront; overlay mode puts a live trigger on
			// every page without fighting whatever header the theme ships.
			'auto_place'       => 'yes',
			'auto_mode'        => 'overlay',
			'auto_pages'       => 'all',
		);
		if ( ! is_array( $saved ) ) {
			return $defs;
		}
		foreach ( $defs as $k => $v ) {
			if ( array_key_exists( $k, $saved ) ) {
				$defs[ $k ] = $saved[ $k ];
			}
		}
		return $defs;
	}

	/**
	 * Register the search stylesheet/script lazily.
	 */
	public static function register_assets(): void {
		if ( ! self::is_enabled() ) {
			return;
		}
		$ver = WSP_VERSION . '.1';
		wp_register_style( 'wsp-ai-search', WSP_PLUGIN_URL . 'assets/css/wsp-ai-search.css', array(), $ver );
		wp_register_script( 'wsp-ai-search', WSP_PLUGIN_URL . 'assets/js/wsp-ai-search.js', array(), $ver, true );
	}

	/**
	 * Force-enqueue the assets (called by the shortcode & widget).
	 */
	public static function enqueue(): void {
		if ( ! wp_style_is( 'wsp-ai-search', 'registered' ) ) {
			self::register_assets();
		}
		wp_enqueue_style( 'wsp-ai-search' );
		wp_enqueue_script( 'wsp-ai-search' );
	}

	/**
	 * Whether the current request should get an automatic search surface.
	 */
	public static function should_auto_place(): bool {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['auto_place'] || ! self::is_enabled() ) {
			return false;
		}
		if ( ! function_exists( 'wc_get_product' ) ) {
			return false;
		}
		// Never in admin, feeds, embeds, AJAX or REST.
		if ( is_admin() || is_feed() || is_embed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}
		// Never on cart/checkout/account: a modal mid-purchase is a distraction.
		if ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() || is_account_page() ) ) {
			return false;
		}
		// If the store header already renders a search box, a second floating
		// icon is clutter. The header's field is the search surface in that case.
		if ( class_exists( __NAMESPACE__ . '\\Header_Builder' ) ) {
			$hdr = Header_Builder::config();
			if ( 'yes' === (string) ( $hdr['header'] ?? 'no' ) && 'yes' === (string) ( $hdr['show_search'] ?? 'yes' ) ) {
				return false;
			}
		}

		$scope = (string) $cfg['auto_pages'];
		if ( 'shop' === $scope ) {
			return function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() );
		}
		if ( 'home' === $scope ) {
			return is_front_page();
		}
		return true;
	}

	/**
	 * Print the overlay trigger and the overlay shell.
	 *
	 * The overlay is a sibling of the page, not a child of the header, so a
	 * theme update or a WoodMart-derived header cannot clip it, inherit its
	 * stacking context or fight its z-index.
	 *
	 * @return void
	 */
	public static function maybe_render_overlay(): void {
		if ( ! self::should_auto_place() ) {
			return;
		}
		if ( class_exists( __NAMESPACE__ . '\\Display_Rules' ) && ! Display_Rules::allowed( 'ai_search' ) ) {
			return;
		}
		$lang = wsp_detect_lang();
		self::enqueue();
		?>
		<div class="wsp-as-ov" dir="<?php echo wsp_lang_is_rtl( $lang ) ? 'rtl' : 'ltr'; ?>" data-wsp-as-overlay>
			<button type="button" class="wsp-as-ov-trigger" aria-label="<?php esc_attr_e( 'Search products', 'wsp-elementor-product' ); ?>" aria-haspopup="dialog" aria-expanded="false">
				<svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
				<span class="wsp-as-ov-label"><?php esc_html_e( 'Search', 'wsp-elementor-product' ); ?></span>
				<kbd class="wsp-as-ov-kbd" aria-hidden="true">/</kbd>
			</button>
			<div class="wsp-as-ov-veil" hidden></div>
			<div class="wsp-as-ov-sheet" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Product search', 'wsp-elementor-product' ); ?>" hidden>
				<?php
				// The shortcode carries all its own markup, payload and strings,
				// so the overlay reuses it rather than duplicating the renderer.
				echo self::shortcode( array( 'class' => 'wsp-as-ov-search' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
				<button type="button" class="wsp-as-ov-close" aria-label="<?php esc_attr_e( 'Close search', 'wsp-elementor-product' ); ?>">
					<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"></path></svg>
				</button>
			</div>
		</div>
		<?php
	}

	/**
	 * Render `[veltron_ai_search]`.
	 *
	 * @param array<string, mixed> $atts Shortcode attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		if ( ! self::is_enabled() || ! function_exists( 'wc_get_product' ) ) {
			return '';
		}
		$atts = shortcode_atts(
			array(
				'placeholder' => '',
				'layout'      => '',
				'limit'       => 0,
				'style'       => '',
				'popular'     => '',
				'voice'       => '',
				'visual'      => '',
				'class'       => '',
			),
			(array) $atts
		);
		self::enqueue();

		$cfg         = self::config();
		$layout      = '' !== $atts['layout'] ? sanitize_key( $atts['layout'] ) : (string) $cfg['layout'];
		$limit       = $atts['limit'] > 0 ? max( 3, min( 24, (int) $atts['limit'] ) ) : (int) $cfg['max_results'];
		$style       = '' !== $atts['style'] ? sanitize_key( $atts['style'] ) : (string) $cfg['color_style'];
		$placeholder = '' !== $atts['placeholder'] ? $atts['placeholder'] : ( '' !== (string) $cfg['placeholder'] ? (string) $cfg['placeholder'] : __( 'Describe what you are looking for… e.g. "waterproof laptop bag under 80 €"', 'wsp-elementor-product' ) );
		$show_pop    = '' !== $atts['popular'] ? ( 'yes' === $atts['popular'] ) : ( 'yes' === (string) $cfg['show_popular'] );
		$voice       = '' !== $atts['voice'] ? ( 'yes' === $atts['voice'] ) : ( 'yes' === (string) $cfg['enable_voice'] );
		$visual      = '' !== $atts['visual'] ? ( 'yes' === $atts['visual'] ) : ( 'yes' === (string) $cfg['enable_visual'] );
		$lang        = wsp_detect_lang();

		$payload = array(
			'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
			'action'      => self::AJAX_SEARCH,
			'visualAction' => self::AJAX_VISUAL,
			'lang'        => $lang,
			'rtl'         => wsp_lang_is_rtl( $lang ),
			'minChars'    => max( 1, (int) $cfg['min_chars'] ),
			'debounce'    => max( 80, (int) $cfg['debounce_ms'] ),
			'limit'       => $limit,
			'showReasons' => 'yes' === (string) $cfg['show_reasons'],
			'strings'     => array(
				'searching'   => __( 'Searching the catalog…', 'wsp-elementor-product' ),
				'noResults'   => __( 'No exact match. Try a colour, occasion or budget — e.g. "gift under 50 €".', 'wsp-elementor-product' ),
				'listening'   => __( 'Listening… speak now', 'wsp-elementor-product' ),
				'voiceError'  => __( 'Voice search is not supported in this browser.', 'wsp-elementor-product' ),
				'visionReady' => __( 'Analysing image colours…', 'wsp-elementor-product' ),
				'visionError' => __( 'Could not read that image. Please try another one.', 'wsp-elementor-product' ),
				'resultsFor'  => __( 'Results for', 'wsp-elementor-product' ),
				'viewAll'     => __( 'View all results', 'wsp-elementor-product' ),
				'addToCart'   => __( 'Add to cart', 'wsp-elementor-product' ),
				'adding'      => __( 'Adding…', 'wsp-elementor-product' ),
				'added'       => __( 'Added to cart', 'wsp-elementor-product' ),
				'inStock'     => __( 'In stock', 'wsp-elementor-product' ),
				'outOfStock'  => __( 'Out of stock', 'wsp-elementor-product' ),
				'popular'     => __( 'Popular searches', 'wsp-elementor-product' ),
				'onlyLeft'    => __( 'Only a few left', 'wsp-elementor-product' ),
				'semantic'    => __( 'AI semantic match', 'wsp-elementor-product' ),
				'trending'    => __( 'Trending now', 'wsp-elementor-product' ),
				'clear'       => __( 'Clear', 'wsp-elementor-product' ),
			),
			'popularTerms' => $show_pop ? self::popular_terms( 8 ) : array(),
			'cartUrl'     => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
			'ajaxAdd'     => (bool) apply_filters( 'wsp_ai_search_ajax_add', true ),
		);

		$uid  = 'wsp-ai-s-' . substr( md5( uniqid( 'ai', true ) ), 0, 8 );
		$class = 'wsp-ai-search wsp-ai-search--' . $layout . ' wsp-ai-search--' . $style . ( $atts['class'] ? ' ' . sanitize_html_class( $atts['class'] ) : '' );

		ob_start();
		?>
		<div id="<?php echo esc_attr( $uid ); ?>" class="<?php echo esc_attr( $class ); ?>"
			data-wsp-ai-search="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
			dir="<?php echo wsp_lang_is_rtl( $lang ) ? 'rtl' : 'ltr'; ?>">
			<div class="was-box">
				<span class="was-icon" aria-hidden="true">
					<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
				</span>
				<input type="search" class="was-input" autocomplete="off" spellcheck="false"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					aria-label="<?php echo esc_attr__( 'Search products', 'wsp-elementor-product' ); ?>" />
				<button type="button" class="was-clear" aria-label="<?php esc_attr_e( 'Clear', 'wsp-elementor-product' ); ?>" hidden>
					<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"></path></svg>
				</button>
				<?php if ( $visual ) : ?>
					<button type="button" class="was-vision" aria-label="<?php esc_attr_e( 'Search by image', 'wsp-elementor-product' ); ?>" title="<?php esc_attr_e( 'Search by image', 'wsp-elementor-product' ); ?>">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><rect x="3" y="5" width="18" height="14" rx="2.5"></rect><circle cx="9" cy="11" r="1.8"></circle><path d="m4 18 5-5 4 4 3-2.5L20 18"></path></svg>
						<input type="file" class="was-vision-file" accept="image/*" hidden />
					</button>
				<?php endif; ?>
				<?php if ( $voice ) : ?>
					<button type="button" class="was-voice" aria-label="<?php esc_attr_e( 'Voice search', 'wsp-elementor-product' ); ?>" title="<?php esc_attr_e( 'Voice search', 'wsp-elementor-product' ); ?>">
						<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round"><rect x="9" y="3" width="6" height="11" rx="3"></rect><path d="M5 11a7 7 0 0 0 14 0"></path><path d="M12 18v3"></path></svg>
					</button>
				<?php endif; ?>
				<span class="was-spinner" aria-hidden="true" hidden></span>
			</div>
			<div class="was-panel" hidden>
				<div class="was-panel-head" hidden></div>
				<div class="was-results" role="listbox" aria-live="polite"></div>
				<div class="was-popular"<?php echo $show_pop ? '' : ' hidden'; ?>>
					<span class="was-popular-label"><?php esc_html_e( 'Popular searches', 'wsp-elementor-product' ); ?></span>
					<div class="was-chips"></div>
				</div>
				<div class="was-foot" hidden>
					<a class="was-view-all" href="#"></a>
				</div>
			</div>
			<div class="was-vision-veil" hidden>
				<div class="was-vision-card">
					<div class="was-vision-swatch"></div>
					<p class="was-vision-text"></p>
					<button type="button" class="was-vision-close"><?php esc_html_e( 'Cancel', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Trending / popular search terms from real storefront searches.
	 *
	 * @param int $limit Max chips.
	 * @return array<int, string>
	 */
	public static function popular_terms( int $limit = 8 ): array {
		$stored = get_option( 'wsp_ai_search_terms', array() );
		$out    = array();
		if ( is_array( $stored ) ) {
			arsort( $stored );
			foreach ( array_keys( $stored ) as $term ) {
				$term = (string) $term;
				if ( '' === $term || mb_strlen( $term ) < 3 ) {
					continue;
				}
				$out[] = $term;
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		if ( count( $out ) < $limit ) {
			$cats = AI_Catalog::category_tree( 12 );
			usort(
				$cats,
				static function ( $a, $b ) {
					return (int) $b['count'] <=> (int) $a['count'];
				}
			);
			foreach ( $cats as $cat ) {
				if ( in_array( $cat['name'], $out, true ) ) {
					continue;
				}
				$out[] = (string) $cat['name'];
				if ( count( $out ) >= $limit ) {
					break;
				}
			}
		}
		return array_slice( $out, 0, $limit );
	}

	/**
	 * Remember a query for the trending chips (bounded, no PII).
	 *
	 * @param string $query Query string.
	 */
	private static function learn_term( string $query ): void {
		$query = trim( preg_replace( '/\s+/u', ' ', $query ) );
		if ( mb_strlen( $query ) < 3 || mb_strlen( $query ) > 60 ) {
			return;
		}
		$key = self::norm_key( $query );
		if ( '' === $key ) {
			return;
		}
		$terms = get_option( 'wsp_ai_search_terms', array() );
		if ( ! is_array( $terms ) ) {
			$terms = array();
		}
		$terms[ $key ] = (int) ( $terms[ $key ] ?? 0 ) + 1;
		if ( count( $terms ) > 250 ) {
			arsort( $terms );
			$terms = array_slice( $terms, 0, 200, true );
		}
		update_option( 'wsp_ai_search_terms', $terms, false );
	}

	/**
	 * Normalised cache key for a query.
	 *
	 * @param string $query Raw query.
	 */
	private static function norm_key( string $query ): string {
		$q = AI_Catalog::normalize( $query );
		return mb_substr( $q, 0, 60 );
	}

	/**
	 * Human readable labels for colour buckets (used by visual search chips).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function color_buckets(): array {
		return array(
			'black'  => array( 'hex' => '#141414', 'label' => __( 'Black', 'wsp-elementor-product' ), 'concept' => 'black' ),
			'white'  => array( 'hex' => '#f5f5f5', 'label' => __( 'White', 'wsp-elementor-product' ), 'concept' => 'white' ),
			'gold'   => array( 'hex' => '#c9a227', 'label' => __( 'Gold', 'wsp-elementor-product' ), 'concept' => 'gold' ),
			'silver' => array( 'hex' => '#c0c4c8', 'label' => __( 'Silver', 'wsp-elementor-product' ), 'concept' => 'silver' ),
			'beige'  => array( 'hex' => '#d8c3a5', 'label' => __( 'Beige', 'wsp-elementor-product' ), 'concept' => 'beige' ),
			'brown'  => array( 'hex' => '#6b4a2f', 'label' => __( 'Brown', 'wsp-elementor-product' ), 'concept' => 'brown' ),
			'red'    => array( 'hex' => '#b3261e', 'label' => __( 'Red', 'wsp-elementor-product' ), 'concept' => 'red' ),
			'pink'   => array( 'hex' => '#e8a0b4', 'label' => __( 'Pink', 'wsp-elementor-product' ), 'concept' => 'pink' ),
			'blue'   => array( 'hex' => '#2b5f8e', 'label' => __( 'Blue', 'wsp-elementor-product' ), 'concept' => 'blue' ),
			'navy'   => array( 'hex' => '#1c2a44', 'label' => __( 'Navy', 'wsp-elementor-product' ), 'concept' => 'navy' ),
			'green'  => array( 'hex' => '#3f6b4a', 'label' => __( 'Green', 'wsp-elementor-product' ), 'concept' => 'green' ),
			'gray'   => array( 'hex' => '#8a8a8a', 'label' => __( 'Gray', 'wsp-elementor-product' ), 'concept' => 'gray' ),
			'purple' => array( 'hex' => '#6b4a8e', 'label' => __( 'Purple', 'wsp-elementor-product' ), 'concept' => 'purple' ),
			'orange' => array( 'hex' => '#d97430', 'label' => __( 'Orange', 'wsp-elementor-product' ), 'concept' => 'orange' ),
			'yellow' => array( 'hex' => '#e0b93c', 'label' => __( 'Yellow', 'wsp-elementor-product' ), 'concept' => 'yellow' ),
			'cyan'   => array( 'hex' => '#2fa9a2', 'label' => __( 'Turquoise', 'wsp-elementor-product' ), 'concept' => 'turquoise' ),
		);
	}

	/**
	 * Nearest colour bucket for an sRGB triple.
	 *
	 * @param int $r Red 0-255.
	 * @param int $g Green 0-255.
	 * @param int $b Blue 0-255.
	 * @return array{bucket: string, label: string, hex: string, distance: float}
	 */
	public static function nearest_color( int $r, int $g, int $b ): array {
		$best      = 'black';
		$best_dist = PHP_FLOAT_MAX;
		$buckets   = self::color_buckets();
		foreach ( $buckets as $key => $meta ) {
			$hex = ltrim( (string) $meta['hex'], '#' );
			$cr  = (int) hexdec( substr( $hex, 0, 2 ) );
			$cg  = (int) hexdec( substr( $hex, 2, 2 ) );
			$cb  = (int) hexdec( substr( $hex, 4, 2 ) );
			// Weighted Euclidean distance (human eye is less sensitive to blue).
			$dist = sqrt( 2 * ( $r - $cr ) ** 2 + 4 * ( $g - $cg ) ** 2 + 3 * ( $b - $cb ) ** 2 );
			if ( $dist < $best_dist ) {
				$best_dist = $dist;
				$best      = $key;
			}
		}
		return array(
			'bucket'   => $best,
			'label'    => (string) $buckets[ $best ]['label'],
			'hex'      => (string) $buckets[ $best ]['hex'],
			'distance' => $best_dist,
		);
	}

	/**
	 * AJAX: semantic search endpoint.
	 */
	public static function ajax_search(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Session expired. Please refresh the page.', 'wsp-elementor-product' ),
				),
				403
			);
		}
		if ( ! self::is_enabled() ) {
			wp_send_json_error( array( 'message' => __( 'Search is unavailable.', 'wsp-elementor-product' ) ), 400 );
		}
		if ( ! self::rate_limit_ok() ) {
			wp_send_json_error( array( 'message' => __( 'Too many searches. Please wait a moment.', 'wsp-elementor-product' ) ), 429 );
		}

		$raw   = isset( $_POST['q'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['q'] ) ) : '';
		$query = trim( $raw );
		if ( mb_strlen( $query ) < 2 ) {
			wp_send_json_success(
				array(
					'items'   => array(),
					'popular' => self::popular_terms( 8 ),
				)
			);
		}

		$cfg       = self::config();
		$limit     = max( 3, min( 24, absint( $_POST['limit'] ?? $cfg['max_results'] ) ) );
		$only_stk  = ! empty( $_POST['in_stock'] );
		$lang      = wsp_detect_lang();
		$start     = microtime( true );

		$result = AI_Catalog::search(
			$query,
			array(
				'limit'         => $limit,
				'typo_tolerant' => 'yes' === (string) $cfg['typo_tolerance'],
				'in_stock'      => $only_stk,
			)
		);

		$mode        = AI_Core::effective_mode();
		$llm_summary = '';
		if ( 'external' === $mode && 'yes' === (string) $cfg['llm_rerank'] && ! empty( $result['items'] ) ) {
			$llm = AI_Core::complete(
				array(
					'module'     => 'search',
					'system'     => AI_Core::store_system_prompt(
						$lang,
						'The shopper typed a product search query. In ONE short sentence (max 18 words) tell them what you found and the single best pick. Never invent items outside the list. Reply as JSON: {"summary": "...", "best_id": 123}',
						false
					),
					'prompt'     => 'Shopper query: "' . $query . "\"\nCatalog matches:\n" . AI_Catalog::grounding( $result['items'] ),
					'json'       => true,
					'max_tokens' => 160,
					'cache_ttl'  => 600,
				)
			);
			if ( ! empty( $llm['ok'] ) ) {
				$json = is_array( $llm['json'] ?? null ) ? $llm['json'] : AI_Core::extract_json( (string) $llm['text'] );
				if ( is_array( $json ) ) {
					$llm_summary = (string) ( $json['summary'] ?? '' );
					$best_id     = (int) ( $json['best_id'] ?? 0 );
					if ( $best_id > 0 ) {
						foreach ( $result['items'] as &$item ) {
							$item['is_best'] = (int) $item['id'] === $best_id;
						}
						unset( $item );
					}
				} else {
					$llm_summary = wp_strip_all_tags( (string) $llm['text'] );
				}
			}
		}

		$corrected = '';
		if ( empty( $result['items'] ) ) {
			$corrected = self::spell_suggest( $query );
			if ( '' !== $corrected && $corrected !== $query ) {
				$retry = AI_Catalog::search( $corrected, array( 'limit' => $limit ) );
				if ( ! empty( $retry['items'] ) ) {
					$result['items'] = $retry['items'];
					if ( '' === $llm_summary ) {
						$llm_summary = sprintf(
							/* translators: %s: corrected query */
							__( 'Showing results for “%s”.', 'wsp-elementor-product' ),
							$corrected
						);
					}
				}
			}
		}

		if ( ! empty( $result['items'] ) ) {
			self::learn_term( $query );
		}

		wp_send_json_success(
			array(
				'items'       => $result['items'],
				'mode'        => $mode,
				'concepts'    => $result['concepts'],
				'bounds'      => $result['bounds'],
				'summary'     => $llm_summary,
				'corrected'   => $corrected,
				'total'       => (int) $result['total'],
				'popular'     => self::popular_terms( 8 ),
				'elapsed'     => (int) round( ( microtime( true ) - $start ) * 1000 ),
				'query'       => $query,
			)
		);
	}

	/**
	 * AJAX: visual (image) search. The browser extracts colour data locally and
	 * sends only a 1-2 colour palette plus optional caption keywords.
	 */
	public static function ajax_visual_search(): void {
		if ( ! check_ajax_referer( self::NONCE_ACTION, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Session expired.', 'wsp-elementor-product' ) ), 403 );
		}
		if ( ! self::rate_limit_ok() ) {
			wp_send_json_error( array( 'message' => __( 'Too many searches. Please wait a moment.', 'wsp-elementor-product' ) ), 429 );
		}

		$r      = absint( $_POST['r'] ?? 0 );
		$g      = absint( $_POST['g'] ?? 0 );
		$b      = absint( $_POST['b'] ?? 0 );
		$words  = isset( $_POST['words'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['words'] ) ) : '';
		$words  = mb_substr( $words, 0, 120 );
		$color  = self::nearest_color( min( 255, $r ), min( 255, $g ), min( 255, $b ) );

		$query_parts = array();
		$concept     = (string) ( self::color_buckets()[ $color['bucket'] ]['concept'] ?? '' );
		if ( '' !== $concept ) {
			$query_parts[] = $concept;
		}
		if ( '' !== $words ) {
			$query_parts[] = $words;
		}
		$query = trim( implode( ' ', $query_parts ) );
		if ( '' === $query ) {
			wp_send_json_error( array( 'message' => __( 'Could not detect a dominant colour in that image.', 'wsp-elementor-product' ) ), 400 );
		}

		$result = AI_Catalog::search(
			$query,
			array(
				'limit'         => 12,
				'typo_tolerant' => true,
			)
		);

		wp_send_json_success(
			array(
				'items' => $result['items'],
				'color' => $color,
				'query' => $query,
			)
		);
	}

	/**
	 * Simple per-IP rate limiter shared with the concierge.
	 *
	 * @param string $scope Rate-limit namespace.
	 * @param int    $max   Max hits per window.
	 * @param int    $window Window seconds.
	 */
	public static function rate_limit_ok( string $scope = 'search', int $max = 0, int $window = 60 ): bool {
		$cfg = self::config();
		$max = $max > 0 ? $max : max( 5, (int) $cfg['rate_limit'] );
		$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : 'anon'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$key = 'wsp_ai_rl_' . sanitize_key( $scope ) . '_' . md5( $ip . '|' . self::client_fingerprint() );
		$hit = (int) get_transient( $key );
		if ( $hit >= $max ) {
			return false;
		}
		set_transient( $key, $hit + 1, $window );
		return true;
	}

	/**
	 * Stable per-browser fingerprint (no cookies written, uses UA + IP).
	 */
	private static function client_fingerprint(): string {
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ), 0, 120 ) : '';
		return md5( $ua );
	}

	/**
	 * Cheap spelling suggester: returns the closest known catalog word for a typo.
	 *
	 * @param string $query Raw query.
	 */
	public static function spell_suggest( string $query ): string {
		$tokens = AI_Catalog::tokens( $query );
		if ( empty( $tokens ) ) {
			return '';
		}
		$catalog = AI_Catalog::index();
		$vocab   = array();
		foreach ( $catalog as $p ) {
			foreach ( preg_split( '/\s+/u', AI_Catalog::normalize( (string) $p['title'] ) ) as $w ) {
				if ( strlen( (string) $w ) >= 4 ) {
					$vocab[ (string) $w ] = true;
				}
			}
		}
		if ( empty( $vocab ) ) {
			return '';
		}
		$fixed = array();
		foreach ( $tokens as $t ) {
			if ( strlen( $t ) < 4 ) {
				$fixed[] = $t;
				continue;
			}
			$best      = $t;
			$best_dist = 3;
			foreach ( array_keys( $vocab ) as $word ) {
				if ( abs( strlen( $word ) - strlen( $t ) ) > 2 ) {
					continue;
				}
				$d = levenshtein( $t, $word );
				if ( $d < $best_dist ) {
					$best_dist = $d;
					$best      = $word;
				}
			}
			$fixed[] = $best;
		}
		return implode( ' ', $fixed );
	}
}
