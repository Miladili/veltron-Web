<?php
/**
 * A/B testing engine (B4).
 *
 * Experiments are sticky per visitor (cookie + logged-in user), weighted by
 * traffic split, and measured against real orders rather than guesses: every
 * order records the variant the shopper saw, so revenue per visitor, conversion
 * rate and lift are computed from actual WooCommerce data. A two-proportion
 * z-test gives a confidence figure and a winner can be declared.
 *
 * Supported targets:
 *  • product price override      (`_wsp_ab_price`)
 *  • add-to-cart button label    (`_wsp_ab_cta`)
 *  • free-shipping threshold     (`_wsp_ab_ship`)
 *  • headline copy on product    (`_wsp_ab_headline`)
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AB_Testing {

	const MENU_SLUG  = 'wsp-ab-testing';
	const OPTION     = 'wsp_ab_tests';
	const NONCE      = 'wsp_ab_nonce';
	const COOKIE     = 'wsp_ab';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 37 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_ab_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_ab_toggle', array( __CLASS__, 'handle_toggle' ) );
			add_action( 'admin_post_wsp_ab_delete', array( __CLASS__, 'handle_delete' ) );
			add_action( 'admin_post_wsp_ab_winner', array( __CLASS__, 'handle_winner' ) );
			return; // Everything below is storefront-only.
		}

		add_action( 'template_redirect', array( __CLASS__, 'assign_visitor' ), 1 );
		add_filter( 'woocommerce_product_get_price', array( __CLASS__, 'filter_price' ), 30, 2 );
		add_filter( 'woocommerce_product_get_regular_price', array( __CLASS__, 'filter_price' ), 30, 2 );
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( __CLASS__, 'filter_cta' ), 30, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'filter_cta' ), 30, 2 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'filter_headline' ), 40, 2 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'stamp_order' ), 20, 2 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'filter_shipping' ), 30, 2 );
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
			__( 'A/B Testing', 'wsp-elementor-product' ),
			__( 'A/B Testing', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * All experiments.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function tests(): array {
		$tests = get_option( self::OPTION, array() );
		return is_array( $tests ) ? $tests : array();
	}

	/**
	 * Experiment kinds.
	 *
	 * @return array<string, string>
	 */
	public static function kinds(): array {
		return array(
			'price'     => __( 'Product price override', 'wsp-elementor-product' ),
			'cta'       => __( 'Add-to-cart button label', 'wsp-elementor-product' ),
			'shipping'  => __( 'Free-shipping threshold', 'wsp-elementor-product' ),
			'headline'  => __( 'Product price headline badge', 'wsp-elementor-product' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Assignment
	 * ------------------------------------------------------------------ */

	/**
	 * Sticky per-visitor variant map: [ test_id => 'a'|'b' ].
	 *
	 * @return array<string, string>
	 */
	public static function assignments(): array {
		static $map = null;
		if ( null !== $map ) {
			return $map;
		}
		$map  = array();
		$user = get_current_user_id();
		if ( $user > 0 ) {
			$stored = get_user_meta( $user, '_wsp_ab_map', true );
			if ( is_array( $stored ) ) {
				$map = $stored;
			}
		}
		if ( empty( $map ) && ! empty( $_COOKIE[ self::COOKIE ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$raw = json_decode( wp_unslash( (string) $_COOKIE[ self::COOKIE ] ), true ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			if ( is_array( $raw ) ) {
				$map = $raw;
			}
		}
		return $map;
	}

	/**
	 * Variant for one test ('a' when nobody is assigned yet).
	 *
	 * @param string $test_id Test id.
	 */
	public static function variant( string $test_id ): string {
		$map = self::assignments();
		if ( ! isset( $map[ $test_id ] ) ) {
			// Assign deterministically for the same visitor + test.
			$seed  = (string) ( $_COOKIE['wsp_ab_uid'] ?? ( isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : 'anon' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$hash  = crc32( $seed . '|' . $test_id );
			$split = (int) ( self::tests()[ $test_id ]['split'] ?? 50 );
			$map[ $test_id ] = ( $hash % 100 ) < max( 1, min( 99, $split ) ) ? 'a' : 'b';
			if ( ! headers_sent() ) {
				setcookie( self::COOKIE, wp_json_encode( $map ), time() + 60 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
				setcookie( 'wsp_ab_uid', (string) ( $_COOKIE['wsp_ab_uid'] ?? wp_generate_password( 12, false ) ), time() + 90 * DAY_IN_SECONDS, COOKIEPATH ? COOKIEPATH : '/', COOKIE_DOMAIN, is_ssl(), true );
			}
			$user = get_current_user_id();
			if ( $user > 0 ) {
				update_user_meta( $user, '_wsp_ab_map', $map );
			}
		}
		return $map[ $test_id ];
	}

	/**
	 * Ensure every enabled, running test is assigned at first page view, and log
	 * an impression so denominators are real page views, not conversions.
	 */
	public static function assign_visitor(): void {
		if ( is_admin() || wp_doing_ajax() || ! is_singular( 'product' ) && ! is_shop() && ! is_product_category() ) {
			return;
		}
		foreach ( self::tests() as $id => $test ) {
			if ( ! self::is_running( $test ) ) {
				continue;
			}
			$product_id = (int) ( $test['product_id'] ?? 0 );
			if ( $product_id > 0 && function_exists( 'is_product' ) && is_product() && (int) get_queried_object_id() !== $product_id ) {
				continue;
			}
			$variant = self::variant( (string) $id );
			Suite_Util::track(
				'ab_impression_' . $variant,
				array( 'test' => (string) $id, 'kind' => (string) ( $test['kind'] ?? 'price' ) ),
				(int) ( $product_id > 0 ? $product_id : get_queried_object_id() )
			);
		}
	}

	/**
	 * Is the test running (enabled, inside window)?
	 *
	 * @param array<string, mixed> $test Test.
	 */
	public static function is_running( array $test ): bool {
		if ( 'yes' !== (string) ( $test['enabled'] ?? 'no' ) ) {
			return false;
		}
		if ( ! empty( $test['winner'] ) ) {
			return false;
		}
		$now   = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$start = ! empty( $test['starts'] ) ? strtotime( (string) $test['starts'] ) : 0;
		if ( $start > 0 && $now < $start ) {
			return false;
		}
		if ( ! empty( $test['ends'] ) && $now > strtotime( (string) $test['ends'] ) + DAY_IN_SECONDS ) {
			return false;
		}
		return true;
	}

	/* ---------------------------------------------------------------------
	 * Storefront filters
	 * ------------------------------------------------------------------ */

	/**
	 * Variant A gets the control, variant B gets the challenge value.
	 *
	 * @param mixed $value Value to filter.
	 * @param int   $id    Test id.
	 * @param bool  $is_b  Compare variant.
	 * @return mixed
	 */
	private static function pick( $value, string $id, bool $is_b ) {
		$test = self::tests()[ $id ] ?? null;
		if ( ! $test || ! self::is_running( $test ) || ! $is_b ) {
			return $value;
		}
		return $test['value_b'] ?? $value;
	}

	/**
	 * Product price override.
	 *
	 * @param mixed       $price   Price.
	 * @param \WC_Product $product Product.
	 * @return mixed
	 */
	public static function filter_price( $price, $product ) {
		if ( ! $product instanceof \WC_Product || '' === (string) $price ) {
			return $price;
		}
		foreach ( self::tests() as $id => $test ) {
			if ( 'price' !== (string) ( $test['kind'] ?? '' ) || ! self::is_running( $test ) ) {
				continue;
			}
			if ( (int) ( $test['product_id'] ?? 0 ) !== (int) $product->get_id() ) {
				continue;
			}
			$value = (float) ( $test['value_b'] ?? 0 );
			if ( $value <= 0 ) {
				continue;
			}
			return self::variant( (string) $id ) === 'b' ? wc_format_decimal( $value, wc_get_price_decimals() ) : $price;
		}
		return $price;
	}

	/**
	 * CTA label.
	 *
	 * @param string      $text    Label.
	 * @param \WC_Product $product Product.
	 */
	public static function filter_cta( $text, $product = null ) {
		foreach ( self::tests() as $id => $test ) {
			if ( 'cta' !== (string) ( $test['kind'] ?? '' ) || ! self::is_running( $test ) ) {
				continue;
			}
			if ( $product instanceof \WC_Product && (int) ( $test['product_id'] ?? 0 ) > 0 && (int) $test['product_id'] !== (int) $product->get_id() ) {
				continue;
			}
			return self::variant( (string) $id ) === 'b' ? (string) ( $test['value_b'] ?? $text ) : $text;
		}
		return $text;
	}

	/**
	 * Headline badge under the price.
	 *
	 * @param string      $html    Price html.
	 * @param \WC_Product $product Product.
	 */
	public static function filter_headline( $html, $product ) {
		if ( ! $product instanceof \WC_Product || ! is_product() ) {
			return $html;
		}
		foreach ( self::tests() as $id => $test ) {
			if ( 'headline' !== (string) ( $test['kind'] ?? '' ) || ! self::is_running( $test ) ) {
				continue;
			}
			if ( (int) ( $test['product_id'] ?? 0 ) !== (int) $product->get_id() ) {
				continue;
			}
			if ( self::variant( (string) $id ) !== 'b' ) {
				continue;
			}
			$copy = (string) ( $test['value_b'] ?? '' );
			if ( '' !== $copy ) {
				$html .= '<span class="wsp-ab-badge">' . esc_html( $copy ) . '</span>';
			}
		}
		return $html;
	}

	/**
	 * Free-shipping threshold experiment.
	 *
	 * @param array<string, mixed> $rates Rates.
	 * @param array<string, mixed> $package Package.
	 * @return array<string, mixed>
	 */
	public static function filter_shipping( $rates, $package ) {
		foreach ( self::tests() as $id => $test ) {
			if ( 'shipping' !== (string) ( $test['kind'] ?? '' ) || ! self::is_running( $test ) ) {
				continue;
			}
			if ( self::variant( (string) $id ) !== 'b' ) {
				continue;
			}
			$threshold = (float) ( $test['value_b'] ?? 0 );
			$free      = WC()->cart ? (float) WC()->cart->get_subtotal() : 0;
			if ( $threshold <= 0 || $free < $threshold ) {
				continue;
			}
			foreach ( $rates as $rate_id => $rate ) {
				$rates[ $rate_id ]->cost = 0;
			}
		}
		return $rates;
	}

	/**
	 * Stamp the visitor's variants on the order so revenue is attributable.
	 *
	 * @param \WC_Order $order Order.
	 * @param array<string, mixed> $data Checkout data.
	 */
	public static function stamp_order( $order, $data = array() ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$map = self::assignments();
		$hit = array();
		foreach ( self::tests() as $id => $test ) {
			if ( ! self::is_running( $test ) || ! isset( $map[ $id ] ) ) {
				continue;
			}
			$hit[ $id ] = $map[ $id ];
			Suite_Util::track(
				'ab_order_' . $map[ $id ],
				array( 'test' => (string) $id, 'kind' => (string) ( $test['kind'] ?? '' ), 'total' => (float) $order->get_total() ),
				(int) $order->get_id()
			);
		}
		if ( ! empty( $hit ) ) {
			$order->update_meta_data( '_wsp_ab', $hit );
		}
	}

	/* ---------------------------------------------------------------------
	 * Statistics
	 * ------------------------------------------------------------------ */

	/**
	 * Results for one test computed from the event store.
	 *
	 * @param string $test_id Test id.
	 * @return array<string, mixed>
	 */
	public static function results( string $test_id ): array {
		global $wpdb;
		$table = Suite_Util::events_table();
		$rows  = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT event, COUNT(*) AS c FROM ' . $table . ' WHERE event IN (%s, %s, %s, %s) AND props LIKE %s GROUP BY event',
				'ab_impression_a',
				'ab_order_a',
				'ab_impression_b',
				'ab_order_b',
				'%"test":"' . $wpdb->esc_like( $test_id ) . '"%'
			),
			ARRAY_A
		);
		$map = array(
			'ab_impression_a' => 0,
			'ab_order_a'      => 0,
			'ab_impression_b' => 0,
			'ab_order_b'      => 0,
		);
		foreach ( (array) $rows as $row ) {
			$map[ (string) $row['event'] ] = (int) $row['c'];
		}

		// Revenue per variant.
		$rev = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT event, SUM(value) AS v FROM ' . $table . ' WHERE event IN (%s, %s) AND props LIKE %s GROUP BY event',
				'ab_order_a',
				'ab_order_b',
				'%"test":"' . $wpdb->esc_like( $test_id ) . '"%'
			),
			ARRAY_A
		);
		$revenue = array( 'ab_order_a' => 0.0, 'ab_order_b' => 0.0 );
		foreach ( (array) $rev as $row ) {
			$revenue[ (string) $row['event'] ] = (float) $row['v'];
		}

		$views_a = max( 1, $map['ab_impression_a'] );
		$views_b = max( 1, $map['ab_impression_b'] );
		$conv_a  = $map['ab_order_a'] / $views_a;
		$conv_b  = $map['ab_order_b'] / $views_b;
		$z       = self::z_score( $map['ab_order_a'], $views_a, $map['ab_order_b'], $views_b );
		// Two-tailed confidence from the normal CDF approximation.
		$confidence = min( 99.9, round( ( 1 - 2 * ( 1 - self::normal_cdf( abs( $z ) ) ) ) * 100, 1 ) );

		return array(
			'views_a'      => $map['ab_impression_a'],
			'views_b'      => $map['ab_impression_b'],
			'orders_a'     => $map['ab_order_a'],
			'orders_b'     => $map['ab_order_b'],
			'revenue_a'    => $revenue['ab_order_a'],
			'revenue_b'    => $revenue['ab_order_b'],
			'conv_a'       => $conv_a * 100,
			'conv_b'       => $conv_b * 100,
			'rpv_a'        => $revenue['ab_order_a'] / $views_a,
			'rpv_b'        => $revenue['ab_order_b'] / $views_b,
			'lift'         => $conv_a > 0 ? ( ( $conv_b - $conv_a ) / $conv_a ) * 100 : 0.0,
			'confidence'   => $confidence,
			'z'            => $z,
			'leader'       => $conv_b > $conv_a ? 'b' : ( $conv_a > $conv_b ? 'a' : 'tie' ),
			'significant'  => $confidence >= 95 && ( $map['ab_order_a'] + $map['ab_order_b'] ) >= 30,
		);
	}

	/**
	 * Two-proportion z score.
	 *
	 * @param int $c1 Conversions A.
	 * @param int $n1 Views A.
	 * @param int $c2 Conversions B.
	 * @param int $n2 Views B.
	 */
	private static function z_score( int $c1, int $n1, int $c2, int $n2 ): float {
		$p1 = $c1 / max( 1, $n1 );
		$p2 = $c2 / max( 1, $n2 );
		$p  = ( $c1 + $c2 ) / max( 1, $n1 + $n2 );
		$se = sqrt( max( 1e-9, $p * ( 1 - $p ) * ( 1 / max( 1, $n1 ) + 1 / max( 1, $n2 ) ) ) );
		return ( $p2 - $p1 ) / $se;
	}

	/**
	 * Standard normal CDF (Abramowitz & Stegun 7.1.26).
	 *
	 * @param float $x Value.
	 */
	private static function normal_cdf( float $x ): float {
		$t = 1 / ( 1 + 0.2316419 * abs( $x ) );
		$d = 0.3989423 * exp( -$x * $x / 2 );
		$p = $d * $t * ( 0.3193815 + $t * ( -0.3565638 + $t * ( 1.781478 + $t * ( -1.821256 + $t * 1.330274 ) ) ) );
		return $x > 0 ? 1 - $p : $p;
	}

	/* ---------------------------------------------------------------------
	 * Admin handlers
	 * ------------------------------------------------------------------ */

	/**
	 * Create / update a test.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$tests = self::tests();
		$id    = Suite_Util::post_string( 'test_id' );
		$kind  = Suite_Util::post_string( 'kind', 'price' );
		if ( ! array_key_exists( $kind, self::kinds() ) ) {
			$kind = 'price';
		}
		$test = array(
			'id'         => '' !== $id ? $id : 'ab_' . substr( md5( microtime( true ) . wp_rand() ), 0, 8 ),
			'name'       => Suite_Util::post_string( 'name', __( 'Untitled test', 'wsp-elementor-product' ) ),
			'kind'       => $kind,
			'product_id' => Suite_Util::post_int( 'product_id' ),
			'value_b'    => Suite_Util::post_string( 'value_b' ),
			'split'      => max( 1, min( 99, Suite_Util::post_int( 'split', 50 ) ) ),
			'starts'     => Suite_Util::post_string( 'starts' ),
			'ends'       => Suite_Util::post_string( 'ends' ),
			'enabled'    => empty( $_POST['enabled'] ) ? 'no' : 'yes', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'winner'     => (string) ( $tests[ $id ]['winner'] ?? '' ),
			'created'    => (int) ( $tests[ $id ]['created'] ?? time() ),
		);
		$tests[ $test['id'] ] = $test;
		update_option( self::OPTION, $tests, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Start / pause a test.
	 */
	public static function handle_toggle(): void {
		Suite_Util::guard_post( self::NONCE );
		$id    = Suite_Util::post_string( 'test_id' );
		$tests = self::tests();
		if ( isset( $tests[ $id ] ) ) {
			$tests[ $id ]['enabled'] = 'yes' === ( $tests[ $id ]['enabled'] ?? 'no' ) ? 'no' : 'yes';
			update_option( self::OPTION, $tests, false );
		}
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Delete a test (and its stats stay in the event log).
	 */
	public static function handle_delete(): void {
		Suite_Util::guard_post( self::NONCE );
		$id    = Suite_Util::post_string( 'test_id' );
		$tests = self::tests();
		unset( $tests[ $id ] );
		update_option( self::OPTION, $tests, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Declare a winner: stops the test and keeps the winning value.
	 */
	public static function handle_winner(): void {
		Suite_Util::guard_post( self::NONCE );
		$id    = Suite_Util::post_string( 'test_id' );
		$which = 'b' === Suite_Util::post_string( 'variant' ) ? 'b' : 'a';
		$tests = self::tests();
		if ( ! isset( $tests[ $id ] ) ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}
		$tests[ $id ]['winner']  = $which;
		$tests[ $id ]['enabled'] = 'no';
		update_option( self::OPTION, $tests, false );

		// Persist the winning value as the real product setting.
		$test = $tests[ $id ];
		if ( 'b' === $which && 'price' === $test['kind'] && ! empty( $test['product_id'] ) && function_exists( 'wc_get_product' ) ) {
			$product = wc_get_product( (int) $test['product_id'] );
			if ( $product && (float) $test['value_b'] > 0 ) {
				$product->set_regular_price( (float) $test['value_b'] );
				$product->set_price( (float) $test['value_b'] );
				$product->save();
			}
		}
		if ( 'b' === $which && 'shipping' === $test['kind'] ) {
			update_option( 'wsp_ab_free_ship_threshold', (float) $test['value_b'] );
		}
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/* ---------------------------------------------------------------------
	 * Admin UI
	 * ------------------------------------------------------------------ */

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$tests   = self::tests();
		$edit_id = isset( $_GET['test'] ) ? sanitize_key( wp_unslash( (string) $_GET['test'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing = '' !== $edit_id && isset( $tests[ $edit_id ] ) ? $tests[ $edit_id ] : null;
		$ver     = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-ab-testing', WSP_PLUGIN_URL . 'assets/css/wsp-ab-testing.css', array( 'wsp-suite' ), $ver );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'A/B Testing', 'wsp-elementor-product' ),
			__( 'Split traffic between two variants and let revenue decide. Conversions, revenue per visitor and statistical confidence are computed from real orders.', 'wsp-elementor-product' ),
			__( 'Growth automation', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-grid is-side">
			<div>
				<?php if ( empty( $tests ) ) : ?>
					<div class="wsp-suite-card"><div class="wsp-suite-empty"><?php esc_html_e( 'No experiments yet. Create one on the right — impressions start counting on the next product view.', 'wsp-elementor-product' ); ?></div></div>
				<?php endif; ?>

				<?php
				foreach ( $tests as $id => $test ) :
					$res = self::results( (string) $id );
					?>
					<div class="wsp-suite-card wsp-ab-card">
						<div class="wsp-ab-head">
							<div>
								<h2><?php echo esc_html( (string) $test['name'] ); ?></h2>
								<p class="wsp-suite-hint">
									<?php echo esc_html( self::kinds()[ $test['kind'] ] ?? '' ); ?>
									<?php if ( ! empty( $test['product_id'] ) ) : ?>
										· <?php echo esc_html( get_the_title( (int) $test['product_id'] ) ); ?>
									<?php endif; ?>
								</p>
							</div>
							<div class="wsp-ab-head-meta">
								<?php if ( ! empty( $test['winner'] ) ) : ?>
									<span class="wsp-suite-pill is-on"><?php echo esc_html( sprintf( /* translators: %s: variant */ __( 'Winner: %s', 'wsp-elementor-product' ), strtoupper( (string) $test['winner'] ) ) ); ?></span>
								<?php elseif ( self::is_running( $test ) ) : ?>
									<span class="wsp-suite-pill is-info"><?php esc_html_e( 'Running', 'wsp-elementor-product' ); ?></span>
								<?php else : ?>
									<span class="wsp-suite-pill is-off"><?php esc_html_e( 'Paused', 'wsp-elementor-product' ); ?></span>
								<?php endif; ?>
								<?php if ( $res['significant'] ) : ?>
									<span class="wsp-suite-pill is-gold"><?php echo esc_html( sprintf( /* translators: %s: percent */ __( '%s%% confidence', 'wsp-elementor-product' ), number_format_i18n( $res['confidence'], 1 ) ) ); ?></span>
								<?php endif; ?>
							</div>
						</div>

						<div class="wsp-ab-grid">
							<div class="wsp-ab-arm <?php echo 'a' === $res['leader'] ? 'is-leading' : ''; ?>">
								<span class="wsp-ab-tag">A · <?php esc_html_e( 'Control', 'wsp-elementor-product' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $res['conv_a'], 2 ) ); ?>%</strong>
								<em><?php echo esc_html( sprintf( /* translators: 1: orders 2: views */ __( '%1$d orders / %2$d views', 'wsp-elementor-product' ), $res['orders_a'], $res['views_a'] ) ); ?></em>
								<span class="wsp-ab-rpv"><?php echo esc_html( sprintf( /* translators: %s: amount */ __( '%s / visitor', 'wsp-elementor-product' ), Suite_Util::money( (float) $res['rpv_a'] ) ) ); ?></span>
								<div class="wsp-suite-bar"><i style="width:<?php echo esc_attr( (string) min( 100, $res['conv_a'] * 8 ) ); ?>%"></i></div>
							</div>
							<div class="wsp-ab-arm <?php echo 'b' === $res['leader'] ? 'is-leading' : ''; ?>">
								<span class="wsp-ab-tag">B · <?php esc_html_e( 'Variant', 'wsp-elementor-product' ); ?></span>
								<strong><?php echo esc_html( number_format_i18n( $res['conv_b'], 2 ) ); ?>%</strong>
								<em><?php echo esc_html( sprintf( /* translators: 1: orders 2: views */ __( '%1$d orders / %2$d views', 'wsp-elementor-product' ), $res['orders_b'], $res['views_b'] ) ); ?></em>
								<span class="wsp-ab-rpv"><?php echo esc_html( sprintf( /* translators: %s: amount */ __( '%s / visitor', 'wsp-elementor-product' ), Suite_Util::money( (float) $res['rpv_b'] ) ) ); ?></span>
								<div class="wsp-suite-bar"><i style="width:<?php echo esc_attr( (string) min( 100, $res['conv_b'] * 8 ) ); ?>%"></i></div>
							</div>
							<div class="wsp-ab-lift">
								<span><?php esc_html_e( 'Lift', 'wsp-elementor-product' ); ?></span>
								<strong class="<?php echo $res['lift'] >= 0 ? 'is-up' : 'is-down'; ?>">
									<?php echo esc_html( ( $res['lift'] >= 0 ? '+' : '' ) . number_format_i18n( (float) $res['lift'], 1 ) . '%' ); ?>
								</strong>
								<em><?php echo esc_html( sprintf( /* translators: %d: views */ __( 'min. 30 orders to decide · z = %s', 'wsp-elementor-product' ), number_format_i18n( (float) $res['z'], 2 ) ) ); ?></em>
							</div>
						</div>

						<div class="wsp-suite-actions">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="wsp_ab_toggle" />
								<input type="hidden" name="test_id" value="<?php echo esc_attr( (string) $id ); ?>" />
								<?php wp_nonce_field( self::NONCE ); ?>
								<button type="submit" class="wsp-suite-btn <?php echo 'yes' === ( $test['enabled'] ?? 'no' ) ? 'is-danger' : 'is-primary'; ?>">
									<?php echo 'yes' === ( $test['enabled'] ?? 'no' ) ? esc_html__( 'Pause', 'wsp-elementor-product' ) : esc_html__( 'Start', 'wsp-elementor-product' ); ?>
								</button>
							</form>
							<?php if ( empty( $test['winner'] ) && $res['significant'] ) : ?>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="wsp_ab_winner" />
									<input type="hidden" name="test_id" value="<?php echo esc_attr( (string) $id ); ?>" />
									<input type="hidden" name="variant" value="<?php echo esc_attr( $res['leader'] ); ?>" />
									<?php wp_nonce_field( self::NONCE ); ?>
									<button type="submit" class="wsp-suite-btn is-primary"><?php echo esc_html( sprintf( /* translators: %s: variant */ __( 'Apply winner %s', 'wsp-elementor-product' ), strtoupper( $res['leader'] ) ) ); ?></button>
								</form>
							<?php endif; ?>
							<a class="wsp-suite-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&test=' . rawurlencode( (string) $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'wsp-elementor-product' ); ?></a>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this experiment?', 'wsp-elementor-product' ) ); ?>');">
								<input type="hidden" name="action" value="wsp_ab_delete" />
								<input type="hidden" name="test_id" value="<?php echo esc_attr( (string) $id ); ?>" />
								<?php wp_nonce_field( self::NONCE ); ?>
								<button type="submit" class="wsp-suite-btn is-danger"><?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?></button>
							</form>
						</div>
					</div>
				<?php endforeach; ?>
			</div>

			<aside>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_ab_save" />
					<input type="hidden" name="test_id" value="<?php echo esc_attr( (string) ( $editing['id'] ?? '' ) ); ?>" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h2><?php echo $editing ? esc_html__( 'Edit experiment', 'wsp-elementor-product' ) : esc_html__( 'New experiment', 'wsp-elementor-product' ); ?></h2>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr">
						<?php
						Suite_Util::field( __( 'Name', 'wsp-elementor-product' ), 'name', $editing['name'] ?? '', array( 'placeholder' => __( 'e.g. Higher price on bestseller', 'wsp-elementor-product' ) ) );
						Suite_Util::field(
							__( 'What to test', 'wsp-elementor-product' ),
							'kind',
							$editing['kind'] ?? 'price',
							array(
								'type'    => 'select',
								'options' => self::kinds(),
							)
						);
						?>
						<label class="wsp-suite-field">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?></span>
							<select name="product_id">
								<option value="0"><?php esc_html_e( 'Any / all products', 'wsp-elementor-product' ); ?></option>
								<?php
								$current = (int) ( $editing['product_id'] ?? 0 );
								$list    = Suite_Util::search_products( '', 60 );
								foreach ( $list as $item ) :
									?>
									<option value="<?php echo (int) $item['id']; ?>" <?php selected( $current, (int) $item['id'] ); ?>><?php echo esc_html( (string) $item['title'] ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
						<?php
						// One unlabelled "value" box was the vagueness people complained
						// about: it could mean a price, a button label or a threshold and
						// nothing on screen said which. Each kind now states exactly what
						// it wants, what A will show, and gives a filled example.
						$ab_kind = (string) ( $editing['kind'] ?? 'price' );
						$ab_specs = array(
							'price'    => array(
								'label'   => __( 'Variant B price', 'wsp-elementor-product' ),
								'type'    => 'number',
								'hint'    => __( 'A shows the product’s normal price; B shows this number instead. Do not include the currency symbol.', 'wsp-elementor-product' ),
								'example' => '39.90',
								'control' => __( 'normal price', 'wsp-elementor-product' ),
							),
							'cta'      => array(
								'label'   => __( 'Variant B button label', 'wsp-elementor-product' ),
								'type'    => 'text',
								'hint'    => __( 'A keeps the theme’s add-to-cart label; B replaces it with this text. Keep it short enough for a button.', 'wsp-elementor-product' ),
								'example' => __( 'Add to bag', 'wsp-elementor-product' ),
								'control' => __( 'theme button label', 'wsp-elementor-product' ),
							),
							'shipping' => array(
								'label'   => __( 'Variant B free-shipping threshold', 'wsp-elementor-product' ),
								'type'    => 'number',
								'hint'    => __( 'Cart total above which shipping is free. A uses the store default; B uses this amount.', 'wsp-elementor-product' ),
								'example' => '75',
								'control' => __( 'store threshold', 'wsp-elementor-product' ),
							),
							'headline' => array(
								'label'   => __( 'Variant B badge text', 'wsp-elementor-product' ),
								'type'    => 'text',
								'hint'    => __( 'Text shown beside the product price. Placeholders {price} and {percent} are replaced automatically.', 'wsp-elementor-product' ),
								'example' => __( 'Only {price} today', 'wsp-elementor-product' ),
								'control' => __( 'no badge', 'wsp-elementor-product' ),
							),
						);
						$spec = $ab_specs[ $ab_kind ] ?? $ab_specs['price'];
						?>
						<div class="wsp-ab-variant-box">
							<table class="wsp-ab-variant-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Arm', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'What the visitor sees', 'wsp-elementor-product' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<tr>
										<td><span class="wsp-ab-tag">A · <?php esc_html_e( 'Control', 'wsp-elementor-product' ); ?></span></td>
										<td><?php echo esc_html( $spec['control'] ); ?></td>
									</tr>
									<tr>
										<td><span class="wsp-ab-tag is-b">B · <?php esc_html_e( 'Variant', 'wsp-elementor-product' ); ?></span></td>
										<td><?php echo esc_html( $spec['label'] ); ?> — <?php esc_html_e( 'the value you enter below', 'wsp-elementor-product' ); ?></td>
									</tr>
								</tbody>
							</table>
						</div>
						<?php
						Suite_Util::field(
							$spec['label'],
							'value_b',
							$editing['value_b'] ?? '',
							array(
								'type'        => $spec['type'],
								'step'        => 'number' === $spec['type'] ? '0.01' : '',
								'placeholder' => $spec['example'],
								'hint'        => $spec['hint'] . ' ' . sprintf( /* translators: %s: example */ __( 'Example: %s', 'wsp-elementor-product' ), $spec['example'] ),
							)
						);
						Suite_Util::field( __( 'Traffic to A (%)', 'wsp-elementor-product' ), 'split', $editing['split'] ?? 50, array( 'type' => 'number', 'min' => 1, 'max' => 99, 'hint' => __( 'Remaining traffic sees variant B.', 'wsp-elementor-product' ) ) );
						Suite_Util::field( __( 'Starts', 'wsp-elementor-product' ), 'starts', $editing['starts'] ?? '', array( 'type' => 'date' ) );
						Suite_Util::field( __( 'Ends', 'wsp-elementor-product' ), 'ends', $editing['ends'] ?? '', array( 'type' => 'date' ) );
						?>
					</div>
					<div class="wsp-suite-actions" style="flex-direction:column;align-items:flex-start;gap:10px">
						<?php Suite_Util::toggle( 'enabled', 'yes' === (string) ( $editing['enabled'] ?? 'yes' ), __( 'Start immediately', 'wsp-elementor-product' ) ); ?>
						<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Update experiment', 'wsp-elementor-product' ) : esc_html__( 'Create experiment', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>

				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'How a decision is reached', 'wsp-elementor-product' ); ?></h3>
					<ol class="wsp-suite-hint wsp-ab-steps">
						<li><?php esc_html_e( 'A visitor lands on a product page. They are assigned to A or B by the split you chose, and the cookie keeps them there.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Each relevant page view counts as one impression for that arm.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Orders placed are stamped with the arm the visitor saw, so the revenue is real money, not an estimate.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Once both arms have at least 30 orders, the panel reports a confidence figure and names a leader.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Press “Apply winner” and the store permanently keeps that variant. Nothing changes for shoppers until you do.', 'wsp-elementor-product' ); ?></li>
					</ol>
					<h3 style="margin-block-start:16px"><?php esc_html_e( 'What each test type changes', 'wsp-elementor-product' ); ?></h3>
					<ul class="wsp-suite-hint" style="padding-inline-start:16px">
						<li><?php esc_html_e( 'Product price override — the price shown on the product page and added to the cart.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Add-to-cart button label — the button text only; the product and price are unchanged.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Free-shipping threshold — the cart total that unlocks free shipping.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Product price headline badge — extra text beside the price, e.g. “Only €39 today”.', 'wsp-elementor-product' ); ?></li>
					</ul>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Leave the product field on “Any / all products” to test the whole catalogue, or pick one product to keep the test narrow and the result quick.', 'wsp-elementor-product' ); ?></p>
				</div>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
