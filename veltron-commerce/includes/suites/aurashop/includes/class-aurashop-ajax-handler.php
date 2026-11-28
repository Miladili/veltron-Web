<?php
/**
 * High-Speed AJAX & REST Handler for Smart Filtering & Quick View v3.0.
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_AJAX_Handler {

	/**
	 * Singleton instance.
	 *
	 * @var AuraShop_AJAX_Handler|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return AuraShop_AJAX_Handler
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_action( 'wp_ajax_aurashop_filter', array( $this, 'handle_ajax_filter' ) );
		add_action( 'wp_ajax_nopriv_aurashop_filter', array( $this, 'handle_ajax_filter' ) );

		add_action( 'wp_ajax_aurashop_quick_view', array( $this, 'handle_ajax_quick_view' ) );
		add_action( 'wp_ajax_nopriv_aurashop_quick_view', array( $this, 'handle_ajax_quick_view' ) );

		// v3.6.1 universal add-to-cart (WoodMart / plain WooCommerce / Elementor / any theme)
		add_action( 'wp_ajax_aurashop_add_to_cart', array( $this, 'handle_ajax_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_aurashop_add_to_cart', array( $this, 'handle_ajax_add_to_cart' ) );

		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	/**
	 * Register REST API endpoint `/wp-json/aurashop/v1/filter`.
	 */
	public function register_rest_routes() {
		register_rest_route(
			'aurashop/v1',
			'/filter',
			array(
				'methods'             => array( 'POST', 'GET' ),
				'callback'            => array( $this, 'handle_rest_filter' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Handle `admin-ajax.php?action=aurashop_filter`.
	 */
	public function handle_ajax_filter() {
		$ob_level = ob_get_level();
		ob_start();
		$raw = wp_unslash( $_REQUEST );
		$res = $this->process_filter_payload( $raw );
		while ( ob_get_level() > $ob_level ) {
			ob_end_clean();
		}
		wp_send_json_success( $res );
	}

	/**
	 * Handle REST `/wp-json/aurashop/v1/filter`.
	 *
	 * @param WP_REST_Request $request REST request.
	 * @return WP_REST_Response
	 */
	public function handle_rest_filter( $request ) {
		$params = $request->get_params();
		$res    = $this->process_filter_payload( $params );
		return rest_ensure_response(
			array(
				'success' => true,
				'data'    => $res,
			)
		);
	}

	/**
	 * Core filter processor shared by admin-ajax and REST API.
	 *
	 * @param array $payload Request payload.
	 * @return array
	 */
	private function process_filter_payload( $payload ) {
		$i18n     = AuraShop_I18n::instance();
		$engine   = AuraShop_Query_Engine::instance();
		$renderer = AuraShop_Card_Renderer::instance();

		// 1. Switch active language BEFORE running any term/product queries!
		$lang = ! empty( $payload['lang'] ) ? sanitize_text_field( $payload['lang'] ) : '';
		if ( ! empty( $lang ) ) {
			$i18n->switch_language_context( $lang );
		}

		// 2. Parse serialized JSON payloads
		$explicit_ctx = array();
		if ( ! empty( $payload['context'] ) ) {
			$explicit_ctx = is_string( $payload['context'] ) ? json_decode( $payload['context'], true ) : (array) $payload['context'];
		}
		if ( ! is_array( $explicit_ctx ) ) {
			$explicit_ctx = array();
		}
		if ( ! empty( $lang ) && empty( $explicit_ctx['lang'] ) ) {
			$explicit_ctx['lang'] = $lang;
		}

		$filter_params = array();
		if ( isset( $payload['filters'] ) ) {
			$filter_params = is_string( $payload['filters'] ) ? json_decode( $payload['filters'], true ) : (array) $payload['filters'];
		} else {
			$filter_params = $payload;
		}

		$archive_raw = array();
		if ( ! empty( $payload['archive_settings'] ) ) {
			$archive_raw = is_string( $payload['archive_settings'] ) ? json_decode( $payload['archive_settings'], true ) : (array) $payload['archive_settings'];
		}

		$filter_settings = array();
		if ( ! empty( $payload['filter_settings'] ) ) {
			$filter_settings = is_string( $payload['filter_settings'] ) ? json_decode( $payload['filter_settings'], true ) : (array) $payload['filter_settings'];
		}

		$context          = $engine->detect_page_context( $explicit_ctx );
		$active_filters   = $engine->parse_filters_from_request( is_array( $filter_params ) ? $filter_params : array() );
		$archive_in = is_array( $archive_raw ) ? $archive_raw : array();
		if ( class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' ) ) {
			$archive_in = \WSP_Elementor_Product\Suites\AuraShop_Module::apply_dashboard_overrides( $archive_in, 'archive', $archive_in );
		}
		$archive_settings = $renderer->normalize_settings( $archive_in );
		$facets_only      = ! empty( $payload['facets_only'] ) && '1' === (string) $payload['facets_only'];

		// 3. Compute dynamic facets & live counts
		$facets = $engine->build_smart_facets( $context, $active_filters, is_array( $filter_settings ) ? $filter_settings : array() );

		// Build flat key => formatted_count map matching `data-as-term-count` DOM attributes!
		$term_counts = array();
		foreach ( $facets['categories'] as $it ) {
			$term_counts[ 'as_cat:' . $it['slug'] ] = (int) $it['count'];
		}
		foreach ( $facets['brands'] as $it ) {
			$term_counts[ 'as_brand:' . $it['slug'] ] = (int) $it['count'];
		}
		foreach ( $facets['attributes'] as $grp ) {
			$p_name = ! empty( $grp['param_name'] ) ? $grp['param_name'] : 'filter_' . $grp['short_slug'];
			foreach ( $grp['items'] as $it ) {
				$term_counts[ $p_name . ':' . $it['slug'] ] = (int) $it['count'];
			}
		}
		$term_counts['status:in_stock'] = (int) $facets['status']['in_stock']['count'];
		$term_counts['status:on_sale']  = (int) $facets['status']['on_sale']['count'];
		$term_counts['status:featured'] = isset( $facets['status']['featured']['count'] ) ? (int) $facets['status']['featured']['count'] : 0;
		foreach ( $facets['ratings'] as $rt ) {
			$term_counts[ 'rating:' . $rt['stars'] ] = (int) $rt['count'];
		}
		if ( ! empty( $facets['custom_groups'] ) && is_array( $facets['custom_groups'] ) ) {
			foreach ( $facets['custom_groups'] as $cg ) {
				$cg_param = ! empty( $cg['param_name'] ) ? $cg['param_name'] : '';
				if ( '' === $cg_param ) {
					continue;
				}
				foreach ( (array) ( $cg['items'] ?? array() ) as $it ) {
					$term_counts[ $cg_param . ':' . $it['slug'] ] = (int) $it['count'];
				}
			}
		}

		// Render sidebar compact chips HTML
		$sidebar_chips_html = '';
		if ( ! empty( $facets['active_chips'] ) ) {
			ob_start();
			?>
			<div class="as-fp-chips">
				<?php foreach ( $facets['active_chips'] as $chip ) : ?>
					<button type="button"
						class="as-btn-reset as-filter-chip"
						data-as-remove-key="<?php echo esc_attr( $chip['key'] ); ?>"
						data-as-remove-val="<?php echo esc_attr( $chip['value'] ); ?>">
						<?php if ( ! empty( $chip['color'] ) ) : ?>
							<span class="as-chip-dot" style="background-color:<?php echo esc_attr( $chip['color'] ); ?>"></span>
						<?php endif; ?>
						<span><?php echo esc_html( $chip['label'] ); ?></span>
						<span class="as-chip-x">&times;</span>
					</button>
				<?php endforeach; ?>
			</div>
			<?php
			$sidebar_chips_html = ob_get_clean();
		}

		$response = array(
			'facets'             => $facets,
			'term_counts'        => $term_counts,
			'sidebar_chips_html' => $sidebar_chips_html,
			'active_chips_html'  => $renderer->render_active_chips_bar( $facets['active_chips'] ),
			'active_count'       => count( $facets['active_chips'] ),
			'total_filtered'     => (int) $facets['total_filtered'],
			'total_formatted'    => $i18n->format_number( $facets['total_filtered'] ),
		);

		// 4. Render AuraShop Archive Widget HTML if requested
		if ( ! $facets_only ) {
			$query_args = $engine->build_product_query_args( $context, $active_filters, $archive_settings );
			$query      = new WP_Query( $query_args );
			$cur_page   = max( 1, (int) $query->get( 'paged' ) );

			$response['toolbar_html']    = $renderer->render_toolbar( $query, $active_filters, $archive_settings, $context );
			$response['products_html']   = $renderer->render_products_grid_items( $query, $archive_settings );
			$response['pagination_html'] = $renderer->render_pagination( $query, $archive_settings, $cur_page );
			$response['found_posts']     = (int) $query->found_posts;
			$response['max_pages']       = (int) $query->max_num_pages;
			$response['current_page']    = $cur_page;
		}

		return $response;
	}

	/**
	 * Universal AJAX add-to-cart (v3.6.1).
	 *
	 * Why this exists: some setups (WoodMart with a custom archive, Elementor loops,
	 * multilingual rewrites, security plugins) break the raw `?wc-ajax=add_to_cart`
	 * request. This endpoint runs the exact same WooCommerce core API on the server,
	 * so it works with WooCommerce, WoodMart, Elementor and any other theme.
	 *
	 * Accepts:
	 *  - product_id : a SIMPLE product id **or** a VARIATION id (WooCommerce resolves
	 *                 the parent product and the variation attributes itself).
	 *  - quantity   : amount to add (default 1).
	 *  - nonce      : optional `aurashop_atc` nonce (skipped when absent so cached
	 *                 pages keep working).
	 *
	 * Returns the standard cart fragments (including WoodMart's own mini-cart
	 * fragments) plus the cart hash and count.
	 */
	public function handle_ajax_add_to_cart() {
		// The nonce is OPTIONAL on purpose: a page cached before the nonce was created
		// must still be able to add products to the cart.
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( '' !== $nonce && ! wp_verify_nonce( $nonce, 'aurashop_atc' ) ) {
			wp_send_json_error( array( 'message' => 'invalid_nonce' ), 403 );
		}

		$product_id = isset( $_POST['product_id'] ) ? absint( wp_unslash( $_POST['product_id'] ) ) : 0;
		$raw_qty    = isset( $_POST['quantity'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['quantity'] ) ) : '1';
		$raw_qty    = strtr( $raw_qty, array( '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4', '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9', '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9' ) );
		$quantity   = wc_stock_amount( $raw_qty );
		if ( $quantity < 1 ) {
			$quantity = 1;
		}
		$atc_token = isset( $_POST['wsp_atc_token'] ) ? sanitize_key( wp_unslash( (string) $_POST['wsp_atc_token'] ) ) : '';

		if ( $product_id <= 0 || ! function_exists( 'WC' ) ) {
			wp_send_json_error( array( 'message' => 'invalid_product', 'final' => true ), 400 );
		}

		// Make sure the cart + session exist inside admin-ajax.php
		if ( ! WC()->cart ) {
			if ( function_exists( 'wc_load_cart' ) ) {
				wc_load_cart();
			} else {
				WC()->initialize_cart();
			}
		}
		if ( ! headers_sent() ) {
			wc_maybe_define_constant( 'WOOCOMMERCE_CART', true );
		}

		if ( '' !== $atc_token ) {
			$sess_key = ( WC()->session && method_exists( WC()->session, 'get_customer_id' ) ) ? (string) WC()->session->get_customer_id() : (string) get_current_user_id();
			$tok_key  = 'as_atc_tok_' . md5( $sess_key . ':' . $atc_token );
			$cached   = get_transient( $tok_key );
			if ( is_array( $cached ) ) {
				wp_send_json_success( $cached );
			}
		}

		$lang = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		if ( '' !== $lang ) {
			AuraShop_I18n::instance()->switch_language_context( $lang );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error( array( 'message' => 'product_not_found', 'final' => true ), 404 );
		}

		// A variation id behaves exactly like WooCommerce core's own AJAX handler:
		// variation_id = the given id, product_id = its parent, attributes from the variation.
		$variation_id = 0;
		$variation    = array();
		if ( 'variation' === $product->get_type() ) {
			$variation_id = $product_id;
			$product_id   = $product->get_parent_id();
			$variation    = $product->get_variation_attributes();
		}

		$product_status = get_post_status( $product_id );
		if ( 'publish' !== $product_status || post_password_required( $product_id ) ) {
			wp_send_json_error(
				array( 'message' => 'product_unavailable', 'final' => true ),
				403
			);
		}
		$passed = apply_filters( 'woocommerce_add_to_cart_validation', true, $product_id, $quantity, $variation_id, $variation );

		if ( ! $passed ) {
			wp_send_json_error(
				array( 'message' => $this->first_woocommerce_error(), 'final' => true ),
				400
			);
		}

		// Isolate third-party stdout noise so JSON never corrupts and forces client retries.
		ob_start();
		$cart_item_key = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation );
		if ( false === $cart_item_key ) {
			ob_end_clean();
			wp_send_json_error(
				array( 'message' => $this->first_woocommerce_error(), 'final' => true ),
				400
			);
		}

		do_action( 'woocommerce_ajax_added_to_cart', $product_id );

		// Standard WooCommerce fragments — WoodMart, Elementor and WC core all hook
		// `woocommerce_add_to_cart_fragments`, so every mini-cart stays in sync.
		$fragments = apply_filters( 'woocommerce_add_to_cart_fragments', array() );

		// Consume any notices so they do not pop up on the next full page load.
		$notice = $this->first_woocommerce_notice();
		wc_clear_notices();
		ob_end_clean();

		$payload = array(
			'cart_item_key' => $cart_item_key,
			'fragments'     => $fragments,
			'cart_hash'     => WC()->cart->get_cart_hash(),
			'cart_count'    => WC()->cart->get_cart_contents_count(),
			'added_qty'     => $quantity,
			'notice'        => $notice,
		);
		if ( ! empty( $tok_key ) ) {
			set_transient( $tok_key, $payload, 15 );
		}

		wp_send_json_success( $payload );
	}

	/**
	 * First WooCommerce error notice text (already translated by WooCommerce).
	 *
	 * @return string
	 */
	private function first_woocommerce_error() {
		if ( ! function_exists( 'wc_get_notices' ) ) {
			return '';
		}
		$notices = wc_get_notices( 'error' );
		foreach ( (array) $notices as $n ) {
			if ( ! empty( $n['notice'] ) ) {
				return wp_strip_all_tags( (string) $n['notice'] );
			}
		}
		return '';
	}

	/**
	 * First WooCommerce success/info notice text.
	 *
	 * @return string
	 */
	private function first_woocommerce_notice() {
		if ( ! function_exists( 'wc_get_notices' ) ) {
			return '';
		}
		foreach ( array( 'success', 'notice' ) as $type ) {
			foreach ( (array) wc_get_notices( $type ) as $n ) {
				if ( ! empty( $n['notice'] ) ) {
					return wp_strip_all_tags( (string) $n['notice'] );
				}
			}
		}
		return '';
	}

	/**
	 * Handle Quick View Modal AJAX request.
	 */
	public function handle_ajax_quick_view() {
		$ob_level = ob_get_level();
		ob_start();
		$product_id = isset( $_REQUEST['product_id'] ) ? absint( $_REQUEST['product_id'] ) : 0;
		$lang       = isset( $_REQUEST['lang'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['lang'] ) ) : '';

		if ( ! empty( $lang ) ) {
			AuraShop_I18n::instance()->switch_language_context( $lang );
		}

		if ( $product_id <= 0 ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			wp_send_json_error( array( 'message' => 'Invalid product ID' ) );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== get_post_status( $product_id ) || post_password_required( $product_id ) || ! $product->is_visible() ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			wp_send_json_error( array( 'message' => 'Product not found' ), 404 );
		}

		$html = AuraShop_Card_Renderer::instance()->render_quick_view_content( $product );
		while ( ob_get_level() > $ob_level ) {
			ob_end_clean();
		}
		wp_send_json_success( array( 'html' => $html ) );
	}
}
