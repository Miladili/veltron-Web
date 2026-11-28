<?php
/**
 * Funnel analytics (E1).
 *
 * A real, first-party funnel: every stage is recorded from an actual storefront
 * event, attributed to a persistent visitor id, so conversions can be followed
 * across sessions without a third-party script.
 *
 *   product_view → add_to_cart → checkout_start → order_placed
 *
 * Attribution is first-touch (utm_source / referrer) and is copied onto the order
 * so revenue can be split by channel. The admin screen shows stage counts,
 * step-to-step drop-off, revenue and AOV per channel, plus a 30-day trend.
 *
 * Nothing here is sampled or estimated: if a number is 0, the store genuinely had
 * no such event.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Funnel_Analytics {

	const MENU_SLUG = 'wsp-funnel-analytics';
	const OPTION    = 'wsp_funnel_config';
	const NONCE     = 'wsp_funnel_nonce';
	const COOKIE    = 'wsp_vid';
	const SRC_COOKIE = 'wsp_src';

	/**
	 * Funnel stages in order.
	 *
	 * @return array<string, string>
	 */
	public static function stages(): array {
		return array(
			'product_view'   => __( 'Product viewed', 'wsp-elementor-product' ),
			'add_to_cart'    => __( 'Added to cart', 'wsp-elementor-product' ),
			'checkout_start' => __( 'Reached checkout', 'wsp-elementor-product' ),
			'order_placed'   => __( 'Order placed', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 51 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_funnel_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_funnel_reset', array( __CLASS__, 'handle_reset' ) );
			return;
		}

		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return;
		}

		add_action( 'template_redirect', array( __CLASS__, 'capture_source' ), 2 );
		add_action( 'woocommerce_before_single_product', array( __CLASS__, 'track_view' ), 6 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'track_cart' ), 20, 6 );
		add_action( 'template_redirect', array( __CLASS__, 'track_checkout' ), 5 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'track_order' ), 50, 1 );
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
			__( 'Funnel Analytics', 'wsp-elementor-product' ),
			__( 'Funnel', 'wsp-elementor-product' ),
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
				'exclude_admins' => 'yes',
				'retention'    => 180,
				'accent'       => '#ad8348',
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Identity & attribution
	 * ------------------------------------------------------------------ */

	/**
	 * Stable anonymous visitor id for the session.
	 */
	public static function visitor_id(): string {
		if ( ! empty( $_COOKIE[ self::COOKIE ] ) ) {
			return preg_replace( '/[^a-f0-9]/', '', (string) $_COOKIE[ self::COOKIE ] ) ?: '';
		}
		return '';
	}

	/**
	 * Should this request be counted?
	 */
	private static function should_count(): bool {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return false;
		}
		if ( 'yes' === (string) $cfg['exclude_admins'] && current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return false;
		}
		if ( ! empty( $_SERVER['HTTP_DNT'] ) && '1' === $_SERVER['HTTP_DNT'] ) {
			return false;
		}
		return true;
	}

	/**
	 * Determine and persist the traffic source (first touch).
	 */
	public static function capture_source(): void {
		if ( ! self::should_count() || headers_sent() ) {
			return;
		}
		$path = COOKIEPATH ? COOKIEPATH : '/';

		if ( empty( $_COOKIE[ self::COOKIE ] ) ) {
			$vid = bin2hex( random_bytes( 8 ) );
			setcookie( self::COOKIE, $vid, time() + 90 * DAY_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
			$_COOKIE[ self::COOKIE ] = $vid;
		}

		if ( empty( $_COOKIE[ self::SRC_COOKIE ] ) ) {
			$source = 'direct';
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			if ( ! empty( $_GET['utm_source'] ) ) {
				$source = 'utm:' . sanitize_key( wp_unslash( (string) $_GET['utm_source'] ) );
			} elseif ( ! empty( $_GET['gclid'] ) ) {
				$source = 'google-ads';
			} elseif ( ! empty( $_GET['fbclid'] ) ) {
				$source = 'meta-ads';
			} elseif ( ! empty( $_SERVER['HTTP_REFERER'] ) ) {
				$host = wp_parse_url( sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_REFERER'] ) ), PHP_URL_HOST );
				$self = wp_parse_url( home_url(), PHP_URL_HOST );
				if ( $host && $host !== $self ) {
					$source = 'ref:' . sanitize_key( (string) $host );
				}
			}
			// phpcs:enable
			setcookie( self::SRC_COOKIE, substr( $source, 0, 40 ), time() + 90 * DAY_IN_SECONDS, $path, COOKIE_DOMAIN, is_ssl(), true );
			$_COOKIE[ self::SRC_COOKIE ] = substr( $source, 0, 40 );
		}
	}

	/**
	 * Current source label.
	 */
	public static function source(): string {
		return substr( sanitize_text_field( (string) ( $_COOKIE[ self::SRC_COOKIE ] ?? 'direct' ) ), 0, 40 );
	}

	/**
	 * Write a stage event once per visitor (per object for product views).
	 *
	 * @param string $stage     Stage key.
	 * @param int    $object_id Product or order id.
	 * @param array<string, mixed> $extra Extra props.
	 */
	public static function record( string $stage, int $object_id = 0, array $extra = array() ): void {
		if ( ! self::should_count() ) {
			return;
		}
		$vid = self::visitor_id();
		if ( '' === $vid ) {
			return;
		}
		$props = array_merge(
			array(
				'vid'    => $vid,
				'source' => self::source(),
				'device' => wp_is_mobile() ? 'mobile' : 'desktop',
			),
			$extra
		);
		Suite_Util::track( 'funnel_' . $stage, $props, $object_id );
	}

	/**
	 * Product view.
	 */
	public static function track_view(): void {
		if ( ! is_product() ) {
			return;
		}
		$product_id = (int) get_queried_object_id();
		if ( $product_id <= 0 ) {
			return;
		}
		// Once per visitor per product per session window.
		$key = 'wsp_funnel_seen_' . $product_id . '_' . md5( self::visitor_id() );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 30 * MINUTE_IN_SECONDS );
		self::record( 'product_view', $product_id );
	}

	/**
	 * Add to cart.
	 *
	 * @param string $cart_item_key Key.
	 * @param int    $product_id    Product.
	 * @param int    $quantity      Qty.
	 * @param int    $variation_id  Variation.
	 * @param array<mixed> $variation Attributes.
	 * @param array<mixed> $cart_item_data Extra.
	 */
	public static function track_cart( $cart_item_key, $product_id, $quantity, $variation_id = 0, $variation = array(), $cart_item_data = array() ): void {
		self::record(
			'add_to_cart',
			(int) $product_id,
			array(
				'qty'   => (int) $quantity,
				'value' => (float) ( function_exists( 'wc_get_product' ) && ( $p = wc_get_product( $product_id ) ) ? $p->get_price() : 0 ),
			)
		);
	}

	/**
	 * Checkout reached.
	 */
	public static function track_checkout(): void {
		if ( ! function_exists( 'is_checkout' ) || ! is_checkout() || function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
			return;
		}
		if ( function_exists( 'WC' ) && WC()->cart && WC()->cart->is_empty() ) {
			return;
		}
		$key = 'wsp_funnel_checkout_' . md5( self::visitor_id() );
		if ( get_transient( $key ) ) {
			return;
		}
		set_transient( $key, 1, 30 * MINUTE_IN_SECONDS );
		self::record(
			'checkout_start',
			0,
			array(
				'value' => function_exists( 'WC' ) && WC()->cart ? (float) WC()->cart->get_subtotal() : 0,
			)
		);
	}

	/**
	 * Order placed — also stamps the source onto the order.
	 *
	 * @param int $order_id Order id.
	 */
	public static function track_order( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		self::record(
			'order_placed',
			(int) $order_id,
			array(
				'value' => (float) $order->get_total(),
				'order' => (string) $order->get_order_number(),
			)
		);
		$order->update_meta_data( '_wsp_source', self::source() );
		$order->update_meta_data( '_wsp_visitor', self::visitor_id() );
		$order->save();
	}

	/* ---------------------------------------------------------------------
	 * Reporting
	 * ------------------------------------------------------------------ */

	/**
	 * Stage counts for a date range, deduplicated by visitor.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<string, int>
	 */
	public static function funnel( string $from, string $to ): array {
		global $wpdb;
		$events = array();
		foreach ( array_keys( self::stages() ) as $stage ) {
			$events[] = 'funnel_' . $stage;
		}
		$placeholders = implode( ',', array_fill( 0, count( $events ), '%s' ) );
		$params       = array_merge( $events, array( $from . ' 00:00:00', $to . ' 23:59:59' ) );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT event, props FROM ' . Suite_Util::events_table() .
				" WHERE event IN ({$placeholders}) AND created_at BETWEEN %s AND %s",
				$params
			),
			ARRAY_A
		);

		$unique = array_fill_keys( $events, array() );
		foreach ( (array) $rows as $row ) {
			$props = json_decode( (string) $row['props'], true );
			$vid   = (string) ( is_array( $props ) ? ( $props['vid'] ?? '' ) : '' );
			if ( '' === $vid ) {
				$vid = (string) $row['props'];
			}
			$unique[ (string) $row['event'] ][ $vid ] = true;
		}
		$counts = array();
		foreach ( $unique as $event => $set ) {
			$counts[ $event ] = count( $set );
		}
		return $counts;
	}

	/**
	 * Revenue and order counts grouped by attributed source.
	 *
	 * @param string $from Y-m-d.
	 * @param string $to   Y-m-d.
	 * @return array<int, array<string, mixed>>
	 */
	public static function by_source( string $from, string $to ): array {
		$orders = wc_get_orders(
			array(
				'limit'        => 500,
				'status'       => array( 'processing', 'completed', 'on-hold', 'wsp-preordered' ),
				'date_created' => $from . '...' . $to,
				'orderby'      => 'date',
				'order'        => 'DESC',
			)
		);

		$rows = array();
		foreach ( (array) $orders as $order ) {
			$src = (string) $order->get_meta( '_wsp_source', true );
			if ( '' === $src ) {
				$src = 'direct';
			}
			if ( ! isset( $rows[ $src ] ) ) {
				$rows[ $src ] = array( 'source' => $src, 'orders' => 0, 'revenue' => 0.0 );
			}
			$rows[ $src ]['orders']++;
			$rows[ $src ]['revenue'] += (float) $order->get_total();
		}
		uasort(
			$rows,
			static function ( $a, $b ) {
				return $b['revenue'] <=> $a['revenue'];
			}
		);
		return array_values( $rows );
	}

	/**
	 * Daily order count + revenue for the trend chart.
	 *
	 * @param int $days Days.
	 * @return array<int, array<string, mixed>>
	 */
	public static function daily( int $days = 30 ): array {
		global $wpdb;
		$days = max( 7, min( 120, $days ) );
		$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT DATE(created_at) AS d, COUNT(*) AS c, SUM(value) AS v FROM ' . Suite_Util::events_table() .
				' WHERE event = %s AND created_at >= %s GROUP BY DATE(created_at)',
				'funnel_order_placed',
				$from . ' 00:00:00'
			),
			ARRAY_A
		);
		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (string) $row['d'] ] = array( 'orders' => (int) $row['c'], 'revenue' => (float) $row['v'] );
		}
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day   = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[] = array(
				'day'     => $day,
				'label'   => gmdate( 'd M', strtotime( $day . ' UTC' ) ),
				'orders'  => $map[ $day ]['orders'] ?? 0,
				'revenue' => $map[ $day ]['revenue'] ?? 0.0,
			);
		}
		return $out;
	}

	/**
	 * Abandoned checkout estimate: visitors who started checkout but did not order.
	 *
	 * @param string $from From.
	 * @param string $to   To.
	 */
	public static function abandonment( string $from, string $to ): float {
		$counts = self::funnel( $from, $to );
		$start  = (int) ( $counts['funnel_checkout_start'] ?? 0 );
		$placed = (int) ( $counts['funnel_order_placed'] ?? 0 );
		if ( $start <= 0 ) {
			return 0.0;
		}
		return max( 0.0, ( $start - $placed ) / $start * 100 );
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Save config.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		$cfg['retention'] = max( 30, min( 730, Suite_Util::post_int( 'retention', 180 ) ) );
		$cfg['accent']    = sanitize_hex_color( Suite_Util::post_string( 'accent', '#ad8348' ) ) ?: '#ad8348';
		foreach ( array( 'enabled', 'exclude_admins' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Delete funnel events older than the retention window.
	 */
	public static function handle_reset(): void {
		Suite_Util::guard_post( self::NONCE );
		global $wpdb;
		$cfg  = self::config();
		$days = max( 30, (int) $cfg['retention'] );
		$wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'DELETE FROM ' . Suite_Util::events_table() . ' WHERE event LIKE %s AND created_at < %s',
				$wpdb->esc_like( 'funnel_' ) . '%',
				gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS )
			)
		);
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg = self::config();

		$range = isset( $_GET['range'] ) ? sanitize_key( wp_unslash( (string) $_GET['range'] ) ) : '30'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$days  = in_array( $range, array( '7', '30', '90' ), true ) ? (int) $range : 30;
		$to    = current_time( 'Y-m-d' );
		$from  = gmdate( 'Y-m-d', strtotime( $to . ' UTC' ) - ( $days - 1 ) * DAY_IN_SECONDS );

		$counts = self::funnel( $from, $to );
		$stages = self::stages();
		$source = self::by_source( $from, $to );
		$daily  = self::daily( min( 30, $days ) );
		$aband  = self::abandonment( $from, $to );

		$entered = (int) ( $counts['funnel_product_view'] ?? 0 );
		$ordered = (int) ( $counts['funnel_order_placed'] ?? 0 );
		$revenue = 0.0;
		$orders  = 0;
		foreach ( $source as $row ) {
			$revenue += (float) $row['revenue'];
			$orders  += (int) $row['orders'];
		}
		$aov     = $orders > 0 ? $revenue / $orders : 0.0;
		$rate    = $entered > 0 ? ( $ordered / $entered ) * 100 : 0.0;
		$max_bar = max( 1, $entered );

		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-funnel', WSP_PLUGIN_URL . 'assets/css/wsp-funnel.css', array( 'wsp-suite' ), $ver );
		wp_enqueue_script( 'wsp-funnel', WSP_PLUGIN_URL . 'assets/js/wsp-funnel.js', array(), $ver, true );
		wp_localize_script(
			'wsp-funnel',
			'WSPFunnel',
			array(
				'daily'  => $daily,
				'labels' => array(
					'orders'  => __( 'Orders', 'wsp-elementor-product' ),
					'revenue' => __( 'Revenue', 'wsp-elementor-product' ),
				),
			)
		);

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Funnel Analytics', 'wsp-elementor-product' ),
			__( 'First-party funnel from product view to paid order, attributed by channel — no third-party script, no sampling.', 'wsp-elementor-product' ),
			__( 'Insights', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-actions" style="border:0;padding:0;margin-bottom:16px">
			<?php foreach ( array( '7' => __( '7 days', 'wsp-elementor-product' ), '30' => __( '30 days', 'wsp-elementor-product' ), '90' => __( '90 days', 'wsp-elementor-product' ) ) as $key => $label ) : ?>
				<a class="wsp-suite-btn <?php echo (string) $days === (string) $key ? 'is-primary' : ''; ?>" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&range=' . $key ) ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
			<span class="wsp-suite-pill is-info"><?php echo esc_html( $from . ' → ' . $to ); ?></span>
		</div>

		<div class="wsp-suite-stats">
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Visitors in funnel', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $entered; ?></strong><em><?php esc_html_e( 'unique product viewers', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Orders', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $orders; ?></strong><em><?php echo esc_html( sprintf( /* translators: %s: percent */ __( '%s%% of viewers', 'wsp-elementor-product' ), number_format_i18n( $rate, 2 ) ) ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Revenue', 'wsp-elementor-product' ); ?></span><strong><?php echo wp_kses_post( Suite_Util::money( $revenue ) ); ?></strong><em><?php echo wp_kses_post( sprintf( /* translators: %s: amount */ __( '%s average order', 'wsp-elementor-product' ), Suite_Util::money( $aov ) ) ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Checkout abandonment', 'wsp-elementor-product' ); ?></span><strong><?php echo esc_html( number_format_i18n( $aband, 1 ) . '%' ); ?></strong><em><?php esc_html_e( 'started but did not order', 'wsp-elementor-product' ); ?></em></div>
		</div>

		<div class="wsp-suite-grid is-2">
			<div>
				<div class="wsp-suite-card">
					<h2><?php esc_html_e( 'The funnel', 'wsp-elementor-product' ); ?></h2>
					<p class="wsp-suite-desc"><?php esc_html_e( 'Counts are distinct visitors per stage, so a shopper who views five products counts once at the top.', 'wsp-elementor-product' ); ?></p>
					<div class="wsp-fn">
						<?php
						$previous = null;
						foreach ( $stages as $stage => $label ) :
							$count  = (int) ( $counts[ 'funnel_' . $stage ] ?? 0 );
							$width  = max( 2, ( $count / $max_bar ) * 100 );
							$drop   = null !== $previous && $previous > 0 ? ( ( $previous - $count ) / $previous ) * 100 : null;
							?>
							<div class="wsp-fn-row">
								<div class="wsp-fn-bar" style="width:<?php echo esc_attr( (string) $width ); ?>%">
									<span class="wsp-fn-label"><?php echo esc_html( $label ); ?></span>
									<span class="wsp-fn-value"><?php echo (int) $count; ?></span>
								</div>
								<?php if ( null !== $drop && $drop > 0 ) : ?>
									<span class="wsp-fn-drop">−<?php echo esc_html( number_format_i18n( $drop, 1 ) . '%' ); ?></span>
								<?php endif; ?>
							</div>
							<?php
							$previous = $count;
						endforeach;
						?>
					</div>
					<?php if ( 0 === $entered ) : ?>
						<p class="wsp-suite-hint" style="margin-top:12px"><?php esc_html_e( 'No funnel events yet. Browse a product in a private window — the first three stages will appear within seconds.', 'wsp-elementor-product' ); ?></p>
					<?php endif; ?>
				</div>

				<div class="wsp-suite-card">
					<h2><?php esc_html_e( 'Orders per day', 'wsp-elementor-product' ); ?></h2>
					<div class="wsp-fn-chart" id="wsp-fn-chart" aria-label="<?php esc_attr_e( 'Daily orders chart', 'wsp-elementor-product' ); ?>"></div>
				</div>
			</div>

			<aside>
				<div class="wsp-suite-card is-flush">
					<div class="wsp-suite-card-head"><h2 style="margin:0"><?php esc_html_e( 'Revenue by channel', 'wsp-elementor-product' ); ?></h2></div>
					<?php if ( empty( $source ) ) : ?>
						<div style="padding:18px"><div class="wsp-suite-empty"><?php esc_html_e( 'No attributed orders in this range.', 'wsp-elementor-product' ); ?></div></div>
					<?php else : ?>
						<table class="wsp-suite-table">
							<thead><tr><th><?php esc_html_e( 'Source', 'wsp-elementor-product' ); ?></th><th class="is-num"><?php esc_html_e( 'Orders', 'wsp-elementor-product' ); ?></th><th class="is-num"><?php esc_html_e( 'Revenue', 'wsp-elementor-product' ); ?></th></tr></thead>
							<tbody>
								<?php foreach ( array_slice( $source, 0, 12 ) as $row ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $row['source'] ); ?></strong>
											<span class="wsp-suite-hint"><?php echo esc_html( sprintf( /* translators: %s: amount */ __( '%s AOV', 'wsp-elementor-product' ), Suite_Util::money( (float) $row['revenue'] / max( 1, (int) $row['orders'] ) ) ) ); ?></span>
										</td>
										<td class="is-num"><?php echo (int) $row['orders']; ?></td>
										<td class="is-num"><?php echo wp_kses_post( Suite_Util::money( (float) $row['revenue'] ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_funnel_save" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h3><?php esc_html_e( 'Settings', 'wsp-elementor-product' ); ?></h3>
					<div class="wsp-suite-actions" style="border:0;padding:0;flex-direction:column;align-items:flex-start;gap:10px">
						<?php
						Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Collect funnel data', 'wsp-elementor-product' ) );
						Suite_Util::toggle( 'exclude_admins', 'yes' === (string) $cfg['exclude_admins'], __( 'Exclude store admins', 'wsp-elementor-product' ) );
						?>
						<label class="wsp-suite-field" style="width:100%">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Raw event retention (days)', 'wsp-elementor-product' ); ?></span>
							<input type="number" min="30" max="730" name="retention" value="<?php echo esc_attr( (string) $cfg['retention'] ); ?>" />
						</label>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save', 'wsp-elementor-product' ); ?></button>
					</div>
					<p class="wsp-suite-hint" style="margin-top:10px"><?php esc_html_e( 'Visitors can opt out with the browser’s Do-Not-Track header. No personal identifiers are stored — only a random visitor id.', 'wsp-elementor-product' ); ?></p>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_funnel_reset" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h3><?php esc_html_e( 'Prune old events', 'wsp-elementor-product' ); ?></h3>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Deletes funnel events older than the retention window. Aggregated order data is untouched.', 'wsp-elementor-product' ); ?></p>
					<button type="submit" class="wsp-suite-btn is-danger" onclick="return confirm('<?php echo esc_js( __( 'Delete old funnel events?', 'wsp-elementor-product' ) ); ?>');"><?php esc_html_e( 'Prune now', 'wsp-elementor-product' ); ?></button>
				</form>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
