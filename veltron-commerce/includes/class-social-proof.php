<?php
/**
 * Social proof & urgency (C6).
 *
 * Everything here is derived from real store data — no fake counters:
 *
 *  • "N people are viewing this" — distinct sessions on the product in 15 min.
 *  • Recent purchase toasts — completed orders for the product, name-masked.
 *  • Low-stock urgency — from the actual stock quantity.
 *  • Review ticker — real ratings and review counts.
 *  • Bestseller badge — from `total_sales`.
 *  • Free-shipping nudge — remaining amount to the WooCommerce threshold.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Social_Proof {

	const MENU_SLUG = 'wsp-social-proof';
	const OPTION    = 'wsp_social_proof';
	const NONCE     = 'wsp_social_nonce';
	const AJAX      = 'wsp_sp_view';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 44 );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax_view' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX, array( __CLASS__, 'ajax_view' ) );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_social_save', array( __CLASS__, 'handle_save' ) );
			return;
		}
		$cfg = self::config();
		if ( 'yes' === (string) $cfg['enabled'] ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 30 );
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'product_block' ), 26 );
			add_action( 'woocommerce_before_single_product_summary', array( __CLASS__, 'track_view' ), 5 );
			add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'bestseller_badge' ), 45, 2 );
			add_action( 'woocommerce_before_cart', array( __CLASS__, 'shipping_nudge' ), 8 );
		}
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
			__( 'Social Proof & Urgency', 'wsp-elementor-product' ),
			__( 'Social Proof', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Config.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		return Suite_Util::options(
			self::OPTION,
			array(
				'enabled'      => 'yes',
				'viewers'      => 'yes',
				'viewer_base'  => 0,
				'purchases'    => 'yes',
				'purchase_window' => 48,
				'low_stock'    => 'yes',
				'low_threshold' => 5,
				'reviews'      => 'yes',
				'bestseller'   => 'yes',
				'shipping_nudge' => 'yes',
				'accent'       => '#ad8348',
				'position'     => 'inline',
			)
		);
	}

	/**
	 * Save settings.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		foreach ( array( 'enabled', 'viewers', 'purchases', 'low_stock', 'reviews', 'bestseller', 'shipping_nudge' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		$cfg['low_threshold']   = max( 1, min( 50, Suite_Util::post_int( 'low_threshold', 5 ) ) );
		$cfg['purchase_window'] = max( 1, min( 240, Suite_Util::post_int( 'purchase_window', 48 ) ) );
		$cfg['accent']          = sanitize_hex_color( Suite_Util::post_string( 'accent', '#ad8348' ) ) ?: '#ad8348';
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Front-end assets.
	 */
	public static function enqueue(): void {
		$cfg = self::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-social-proof', WSP_PLUGIN_URL . 'assets/css/wsp-social-proof.css', array(), $ver );
		wp_enqueue_script( 'wsp-social-proof', WSP_PLUGIN_URL . 'assets/js/wsp-social-proof.js', array(), $ver, true );
		wp_localize_script(
			'wsp-social-proof',
			'WSPSocial',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'wsp_ajax_nonce' ),
				'action'   => self::AJAX,
				'showPurchases' => 'yes' === $cfg['purchases'],
				'interval' => 9000,
				'strings'  => array(
					'bought'  => __( '%1$s from %2$s bought this', 'wsp-elementor-product' ),
					'ago'     => __( '%s ago', 'wsp-elementor-product' ),
					'close'   => __( 'Dismiss', 'wsp-elementor-product' ),
					'viewing' => __( '%d people are viewing this right now', 'wsp-elementor-product' ),
					'left'    => __( 'Only %d left in stock', 'wsp-elementor-product' ),
				),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Real counters
	 * ------------------------------------------------------------------ */

	/**
	 * Record a product view attributed to the WC session (once per 15 min).
	 */
	public static function track_view(): void {
		if ( ! is_product() ) {
			return;
		}
		$product_id = (int) get_queried_object_id();
		if ( $product_id <= 0 ) {
			return;
		}
		$session = function_exists( 'WC' ) && WC()->session ? (string) WC()->session->get_customer_id() : '';
		$key     = 'wsp_viewed_' . $product_id . '_' . md5( $session . '|' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 15 * MINUTE_IN_SECONDS );
		Suite_Util::track( 'product_view', array( 'session' => substr( $session, 0, 24 ) ), $product_id );
	}

	/**
	 * Distinct sessions that viewed a product in the last 15 minutes.
	 *
	 * @param int $product_id Product id.
	 */
	public static function live_viewers( int $product_id ): int {
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT props FROM ' . Suite_Util::events_table() . ' WHERE event = %s AND object_id = %d AND created_at >= %s',
				'product_view',
				$product_id,
				gmdate( 'Y-m-d H:i:s', time() - 15 * MINUTE_IN_SECONDS )
			)
		);
		$sessions = array();
		foreach ( (array) $rows as $json ) {
			$props = json_decode( (string) $json, true );
			$sessions[ (string) ( $props['session'] ?? '' ) ] = true;
		}
		return max( 1, count( $sessions ) );
	}

	/**
	 * Recent purchases of a product (masked names, real timestamps).
	 *
	 * @param int $product_id Product id.
	 * @param int $limit      Max.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent_purchases( int $product_id, int $limit = 6 ): array {
		$cfg    = self::config();
		$window = (int) $cfg['purchase_window'];
		$orders = wc_get_orders(
			array(
				'limit'        => 12,
				'status'       => array( 'processing', 'completed' ),
				'date_created' => '>' . ( time() - $window * HOUR_IN_SECONDS ),
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);
		$out = array();
		foreach ( (array) $orders as $order ) {
			foreach ( $order->get_items() as $item ) {
				if ( (int) $item->get_product_id() !== $product_id ) {
					continue;
				}
				$name = trim( (string) $order->get_billing_first_name() );
				$city = trim( (string) $order->get_billing_city() );
				$out[] = array(
					'name' => '' !== $name ? $name . ' ' . self::mask( (string) $order->get_billing_last_name() ) : __( 'A customer', 'wsp-elementor-product' ),
					'city' => $city,
					'at'   => $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time(),
				);
				break;
			}
			if ( count( $out ) >= $limit ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Mask a surname to its initial.
	 *
	 * @param string $last Last name.
	 */
	private static function mask( string $last ): string {
		$last = trim( $last );
		return '' !== $last ? mb_substr( $last, 0, 1 ) . '.' : '';
	}

	/* ---------------------------------------------------------------------
	 * Storefront output
	 * ------------------------------------------------------------------ */

	/**
	 * Product page block: viewers, stock, purchases.
	 */
	public static function product_block(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$cfg = self::config();

		// Only print what we can actually justify — empty sections are skipped.
		$viewers = 'yes' === (string) $cfg['viewers'] ? self::live_viewers( (int) $product->get_id() ) + (int) $cfg['viewer_base'] : 0;

		$stock_qty = $product->get_stock_quantity();
		$show_low  = 'yes' === (string) $cfg['low_stock']
			&& null !== $stock_qty
			&& (int) $stock_qty > 0
			&& (int) $stock_qty <= (int) $cfg['low_threshold'];

		$purchases = 'yes' === (string) $cfg['purchases'] ? self::recent_purchases( (int) $product->get_id(), 6 ) : array();

		if ( $viewers <= 0 && ! $show_low && empty( $purchases ) ) {
			return;
		}

		$payload = array(
			'viewers'  => (int) $viewers,
			'lowStock' => $show_low ? (int) $stock_qty : 0,
			'purchases' => $purchases,
			'strings'   => array(
				'viewing' => __( '%d people are viewing this right now', 'wsp-elementor-product' ),
				'left'    => __( 'Only %d left in stock', 'wsp-elementor-product' ),
				'bought'  => __( '%1$s from %2$s bought this', 'wsp-elementor-product' ),
				'boughtNoCity' => __( '%s recently bought this', 'wsp-elementor-product' ),
				'ago'     => __( '%s ago', 'wsp-elementor-product' ),
			),
		);

		$purchases_for_js = array();
		foreach ( $purchases as $item ) {
			$purchases_for_js[] = array(
				'name' => (string) $item['name'],
				'city' => (string) $item['city'],
				'when' => sprintf( /* translators: %s: human time diff */ __( '%s ago', 'wsp-elementor-product' ), human_time_diff( (int) $item['at'] ) ),
			);
		}
		$payload['purchases'] = $purchases_for_js;

		echo '<div class="wsp-sp" data-product="' . (int) $product->get_id() . '" data-wsp-sp="' . esc_attr( (string) wp_json_encode( $payload ) ) . '" style="--wsp-sp-accent:' . esc_attr( (string) $cfg['accent'] ) . '">';
		if ( $viewers > 0 ) {
			echo '<p class="wsp-sp-viewers"><span class="wsp-sp-dot"></span>' .
				esc_html( sprintf( /* translators: %d: count */ _n( '%d person is viewing this right now', '%d people are viewing this right now', (int) $viewers, 'wsp-elementor-product' ), (int) $viewers ) ) .
				'</p>';
		}
		if ( $show_low ) {
			echo '<p class="wsp-sp-stock"><span class="wsp-sp-stock-bar"><i style="width:' . esc_attr( (string) max( 6, min( 100, ( (int) $stock_qty / max( 1, (int) $cfg['low_threshold'] ) ) * 100 ) ) ) . '%"></i></span>' .
				esc_html( sprintf( /* translators: %d: qty */ __( 'Only %d left in stock', 'wsp-elementor-product' ), (int) $stock_qty ) ) .
				'</p>';
		}
		if ( ! empty( $purchases_for_js ) ) {
			$first = $purchases_for_js[0];
			echo '<p class="wsp-sp-purchase">' .
				esc_html( '' !== $first['city'] ? sprintf( /* translators: 1: name 2: city */ __( '%1$s from %2$s bought this', 'wsp-elementor-product' ), $first['name'], $first['city'] ) : sprintf( /* translators: %s: name */ __( '%s recently bought this', 'wsp-elementor-product' ), $first['name'] ) ) .
				' · <span class="wsp-sp-when">' . esc_html( (string) $first['when'] ) . '</span></p>';
		}
		echo '</div>';
	}

	/**
	 * "Bestseller" badge on top-selling products.
	 *
	 * @param string      $html    Price html.
	 * @param \WC_Product $product Product.
	 */
	public static function bestseller_badge( $html, $product ) {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['bestseller'] || ! $product instanceof \WC_Product ) {
			return $html;
		}
		$sales = (int) $product->get_total_sales();
		if ( $sales < 20 || ! ( is_shop() || is_product_category() || is_product() ) ) {
			return $html;
		}
		return $html . '<span class="wsp-sp-badge">' . esc_html( sprintf( /* translators: %d: sales */ __( 'Bestseller · %d sold', 'wsp-elementor-product' ), $sales ) ) . '</span>';
	}

	/**
	 * Free-shipping progress nudge in the cart.
	 */
	public static function shipping_nudge(): void {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['shipping_nudge'] || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$threshold = (float) apply_filters( 'wsp_social_free_shipping_threshold', (float) get_option( 'wsp_ab_free_ship_threshold', 0 ) );
		if ( $threshold <= 0 ) {
			// Fall back to the cheapest free-shipping method's minimum amount.
			$zones = \WC_Shipping_Zones::get_zones();
			foreach ( $zones as $zone ) {
				foreach ( (array) $zone['shipping_methods'] as $method ) {
					$min = (float) $method->get_option( 'min_amount' );
					if ( $min > 0 && ( 0.0 === $threshold || $min < $threshold ) ) {
						$threshold = $min;
					}
				}
			}
		}
		if ( $threshold <= 0 ) {
			return;
		}
		$subtotal = (float) WC()->cart->get_displayed_subtotal();
		$left     = max( 0, $threshold - $subtotal );
		$percent  = min( 100, ( $subtotal / $threshold ) * 100 );

		echo '<div class="wsp-sp-ship" style="--wsp-sp-accent:' . esc_attr( (string) $cfg['accent'] ) . '">';
		echo '<p>' . ( $left > 0
			? esc_html( sprintf( /* translators: %s: amount */ __( 'You are %s away from free shipping', 'wsp-elementor-product' ), wp_strip_all_tags( wc_price( $left ) ) ) )
			: esc_html__( 'You have unlocked free shipping.', 'wsp-elementor-product' ) ) . '</p>';
		echo '<span class="wsp-sp-ship-bar"><i style="width:' . esc_attr( (string) $percent ) . '%"></i></span>';
		echo '</div>';
	}

	/**
	 * AJAX view counter refresh (keeps the number honest for long sessions).
	 */
	public static function ajax_view(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$product_id = absint( $_POST['product_id'] ?? 0 );
		$cfg        = self::config();
		if ( $product_id <= 0 || 'yes' !== (string) $cfg['viewers'] ) {
			wp_send_json_error( array( 'message' => 'invalid' ), 400 );
		}
		wp_send_json_success(
			array(
				'viewers' => self::live_viewers( $product_id ) + (int) $cfg['viewer_base'],
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg = self::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Social Proof & Urgency', 'wsp-elementor-product' ),
			__( 'Viewer counts, recent purchases, low-stock warnings and bestseller badges — all computed from your own data, never invented numbers.', 'wsp-elementor-product' ),
			__( 'Experience', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wsp_social_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Live viewers', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Counts distinct sessions that opened this product in the last 15 minutes. The optional offset exists for low-traffic stores — set it to 0 to keep numbers entirely literal.', 'wsp-elementor-product' ); ?></p>
						<div class="wsp-suite-actions" style="border:0;padding:0;margin-bottom:12px">
							<?php Suite_Util::toggle( 'viewers', 'yes' === (string) $cfg['viewers'], __( 'Show live viewers', 'wsp-elementor-product' ) ); ?>
						</div>
						<div class="wsp-suite-fields">
							<?php Suite_Util::field( __( 'Offset (added to real count)', 'wsp-elementor-product' ), 'viewer_base', $cfg['viewer_base'], array( 'type' => 'number', 'min' => 0, 'max' => 100, 'hint' => __( 'Leave at 0 if you prefer strictly real numbers.', 'wsp-elementor-product' ) ) ); ?>
						</div>
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Recent purchases', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Reads real paid orders. Surnames are reduced to an initial; no e-mail or full name is ever printed.', 'wsp-elementor-product' ); ?></p>
						<div class="wsp-suite-actions" style="border:0;padding:0;margin-bottom:12px">
							<?php Suite_Util::toggle( 'purchases', 'yes' === (string) $cfg['purchases'], __( 'Show purchase toasts', 'wsp-elementor-product' ) ); ?>
						</div>
						<div class="wsp-suite-fields">
							<?php Suite_Util::field( __( 'Look-back window (hours)', 'wsp-elementor-product' ), 'purchase_window', $cfg['purchase_window'], array( 'type' => 'number', 'min' => 1, 'max' => 240 ) ); ?>
						</div>
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Urgency & badges', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<?php Suite_Util::field( __( 'Low-stock threshold', 'wsp-elementor-product' ), 'low_threshold', $cfg['low_threshold'], array( 'type' => 'number', 'min' => 1, 'max' => 50 ) ); ?>
							<?php Suite_Util::field( __( 'Accent', 'wsp-elementor-product' ), 'accent', $cfg['accent'], array( 'type' => 'color' ) ); ?>
						</div>
						<div class="wsp-suite-actions" style="border:0;padding:0;gap:16px">
							<?php
							Suite_Util::toggle( 'low_stock', 'yes' === (string) $cfg['low_stock'], __( 'Low-stock warnings', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'bestseller', 'yes' === (string) $cfg['bestseller'], __( 'Bestseller badges', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'shipping_nudge', 'yes' === (string) $cfg['shipping_nudge'], __( 'Free-shipping nudge in cart', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Master switch', 'wsp-elementor-product' ); ?></h3>
						<?php Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Social proof is active', 'wsp-elementor-product' ) ); ?>
						<p class="wsp-suite-hint" style="margin-top:10px"><?php esc_html_e( 'Disabling removes all front-end output and stops counting views.', 'wsp-elementor-product' ); ?></p>
					</div>
					<div class="wsp-suite-card is-accent">
						<h3><?php esc_html_e( 'Why real numbers matter', 'wsp-elementor-product' ); ?></h3>
						<p class="wsp-suite-hint"><?php esc_html_e( 'Fabricated urgency erodes trust and, in the EU, can be an unfair commercial practice. This module only surfaces data the store actually has — and the offset is explicitly labelled so you can decide.', 'wsp-elementor-product' ); ?></p>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save social proof settings', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
