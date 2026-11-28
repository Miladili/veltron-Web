<?php
/**
 * Dynamic pricing engine (B3).
 *
 * One rule table drives five pricing behaviours computed on the live cart:
 *
 *  • Bulk / tiered   — "buy 3, save 10% · buy 6, save 18%"
 *  • Role pricing    — wholesalers and VIP customers see their own price
 *  • BOGO            — buy N, get M at a discount (or free)
 *  • Cart discount   — spend ≥ X, save Y (percent or fixed)
 *  • Scheduled sale  — scoped category/product sale between two dates
 *
 * Every adjustment is applied on `woocommerce_before_calculate_totals` so
 * taxes, coupons, shipping thresholds and reports all stay consistent, and the
 * original price is preserved on each line so the shopper sees the strike-through.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Dynamic_Pricing {

	const MENU_SLUG = 'wsp-dynamic-pricing';
	const OPTION    = 'wsp_pricing_rules';
	const NONCE     = 'wsp_pricing_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 36 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_pricing_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_pricing_delete', array( __CLASS__, 'handle_delete' ) );
		}
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_to_cart' ), 22 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_html' ), 20, 2 );
		add_action( 'woocommerce_before_single_product', array( __CLASS__, 'print_bulk_table' ), 12 );
		add_action( 'woocommerce_after_shop_loop_item_title', array( __CLASS__, 'loop_badge' ), 14 );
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
			__( 'Dynamic Pricing', 'wsp-elementor-product' ),
			__( 'Dynamic Pricing', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * All rules.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function rules(): array {
		$rules = get_option( self::OPTION, array() );
		return is_array( $rules ) ? array_values( $rules ) : array();
	}

	/**
	 * Rule types for the UI.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		return array(
			'bulk'         => __( 'Bulk / tiered discount', 'wsp-elementor-product' ),
			'role'         => __( 'Role-based price', 'wsp-elementor-product' ),
			'bogo'         => __( 'Buy X get Y', 'wsp-elementor-product' ),
			'cart'         => __( 'Cart spend discount', 'wsp-elementor-product' ),
			'scheduled'    => __( 'Scheduled sale', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Is the rule inside its active window?
	 *
	 * @param array<string, mixed> $rule Rule.
	 */
	public static function is_active( array $rule ): bool {
		if ( 'yes' !== (string) ( $rule['enabled'] ?? 'yes' ) ) {
			return false;
		}
		$now   = current_time( 'timestamp' ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
		$start = ! empty( $rule['starts'] ) ? strtotime( (string) $rule['starts'] ) : 0;
		$end   = ! empty( $rule['ends'] ) ? strtotime( (string) $rule['ends'] ) + DAY_IN_SECONDS : 0;
		if ( $start > 0 && $now < $start ) {
			return false;
		}
		if ( $end > 0 && $now > $end ) {
			return false;
		}
		return true;
	}

	/**
	 * Does the rule target this product?
	 *
	 * @param array<string, mixed> $rule    Rule.
	 * @param int                  $product_id Product id.
	 */
	public static function targets( array $rule, int $product_id ): bool {
		$scope = (string) ( $rule['scope'] ?? 'all' );
		if ( 'all' === $scope ) {
			return true;
		}
		if ( 'products' === $scope ) {
			return in_array( $product_id, array_map( 'intval', (array) ( $rule['product_ids'] ?? array() ) ), true );
		}
		if ( 'categories' === $scope ) {
			$cats = array_map( 'intval', (array) ( $rule['category_ids'] ?? array() ) );
			if ( empty( $cats ) ) {
				return false;
			}
			return (bool) array_intersect( $cats, wc_get_product_term_ids( $product_id, 'product_cat' ) );
		}
		return false;
	}

	/**
	 * Tiered unit price for a quantity.
	 *
	 * @param array<string, mixed> $rule Rule.
	 * @param float                $base Base unit price.
	 * @param int                  $qty  Quantity in the cart.
	 * @return array{price: float, tier: array<string, mixed>|null}
	 */
	public static function tier_price( array $rule, float $base, int $qty ): array {
		$tiers = (array) ( $rule['tiers'] ?? array() );
		usort(
			$tiers,
			static function ( $a, $b ) {
				return (int) ( $b['min'] ?? 0 ) <=> (int) ( $a['min'] ?? 0 );
			}
		);
		foreach ( $tiers as $tier ) {
			$min = max( 1, (int) ( $tier['min'] ?? 1 ) );
			if ( $qty >= $min ) {
				$kind  = (string) ( $tier['type'] ?? 'percent' );
				$value = (float) ( $tier['value'] ?? 0 );
				$price = 'percent' === $kind ? $base * ( 1 - $value / 100 ) : max( 0, $base - $value );
				return array( 'price' => round( max( 0, $price ), wc_get_price_decimals() ), 'tier' => $tier );
			}
		}
		return array( 'price' => $base, 'tier' => null );
	}

	/**
	 * Apply every active rule to the cart.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function apply_to_cart( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( did_action( 'wsp_pricing_applied_' . spl_object_id( $cart ) ) ) {
			return;
		}
		do_action( 'wsp_pricing_applied_' . spl_object_id( $cart ) );

		$rules = array_values( array_filter( self::rules(), array( __CLASS__, 'is_active' ) ) );

		// ---- Quantity of each target product across the cart.
		$qty_by_product = array();
		foreach ( $cart->get_cart() as $item ) {
			$pid = (int) ( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			$qty_by_product[ $pid ] = ( $qty_by_product[ $pid ] ?? 0 ) + (int) $item['quantity'];
		}

		$total_discount = 0.0;

		foreach ( $cart->get_cart() as $key => $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$pid  = (int) ( $item['variation_id'] ? $item['variation_id'] : $item['product_id'] );
			$base = (float) $product->get_price( 'edit' );
			if ( $base <= 0 ) {
				continue;
			}
			$qty   = (int) $qty_by_product[ $pid ];
			$price = $base;

			foreach ( $rules as $rule ) {
				if ( ! self::targets( $rule, (int) $item['product_id'] ) && ! self::targets( $rule, $pid ) ) {
					continue;
				}
				$type = (string) ( $rule['type'] ?? 'bulk' );

				if ( 'bulk' === $type ) {
					$result = self::tier_price( $rule, $base, $qty );
					if ( $result['price'] < $price ) {
						$price = $result['price'];
					}
				} elseif ( 'role' === $type && is_user_logged_in() ) {
					$roles = (array) ( $rule['roles'] ?? array() );
					$user  = wp_get_current_user();
					if ( ! empty( $roles ) && array_intersect( $roles, (array) $user->roles ) ) {
						$value = (float) ( $rule['value'] ?? 0 );
						$role_price = 'percent' === (string) ( $rule['value_type'] ?? 'percent' )
							? $base * ( 1 - $value / 100 )
							: max( 0, $base - $value );
						if ( $role_price < $price ) {
							$price = round( $role_price, wc_get_price_decimals() );
						}
					}
				} elseif ( 'scheduled' === $type ) {
					$value = (float) ( $rule['value'] ?? 15 );
					$sale  = 'percent' === (string) ( $rule['value_type'] ?? 'percent' )
						? $base * ( 1 - $value / 100 )
						: max( 0, $base - $value );
					if ( $sale < $price ) {
						$price = round( $sale, wc_get_price_decimals() );
					}
				} elseif ( 'bogo' === $type ) {
					$buy  = max( 1, (int) ( $rule['buy_qty'] ?? 2 ) );
					$get  = max( 1, (int) ( $rule['get_qty'] ?? 1 ) );
					$pct  = min( 100, max( 0, (float) ( $rule['get_discount'] ?? 100 ) ) );
					if ( $qty >= $buy ) {
						$bundles = intdiv( $qty, $buy + $get );
						$free    = min( $qty, $bundles * $get );
						if ( $free > 0 ) {
							// Spread the free units over the line as a blended price.
							$blended = ( ( $qty - $free ) * $base + $free * $base * ( 1 - $pct / 100 ) ) / $qty;
							if ( $blended < $price ) {
								$price = round( $blended, wc_get_price_decimals() );
							}
						}
					}
				}
			}

			if ( $price < $base ) {
				$total_discount += ( $base - $price ) * (int) $item['quantity'];
				// Keep the original price so the UI can show it struck through.
				if ( ! $product->get_meta( '_wsp_base_price' ) ) {
					$product->add_meta_data( '_wsp_base_price', $base, true );
				}
				$item['data']->set_price( $price );
				WC()->cart->cart_contents[ $key ]['data'] = $item['data'];
				WC()->cart->cart_contents[ $key ]['wsp_pricing'] = array( 'base' => $base, 'price' => $price );
			}
		}

		// ---- Cart-level spend discounts (applied as a negative fee).
		$subtotal = 0.0;
		foreach ( $cart->get_cart() as $item ) {
			$subtotal += (float) $item['data']->get_price() * (int) $item['quantity'];
		}
		foreach ( $rules as $rule ) {
			if ( 'cart' !== (string) ( $rule['type'] ?? '' ) ) {
				continue;
			}
			$min = (float) ( $rule['min_spend'] ?? 0 );
			if ( $subtotal < $min || $min <= 0 ) {
				continue;
			}
			$value = (float) ( $rule['value'] ?? 0 );
			$off   = 'percent' === (string) ( $rule['value_type'] ?? 'percent' )
				? $subtotal * $value / 100
				: min( $value, $subtotal );
			$off   = round( $off, wc_get_price_decimals() );
			if ( $off <= 0 ) {
				continue;
			}
			$label = (string) ( $rule['label'] ?? __( 'Volume discount', 'wsp-elementor-product' ) );
			$cart->add_fee( $label, -$off, false );
			$total_discount += $off;
			break; // Only the best-matching cart rule to avoid stacking.
		}

		if ( $total_discount > 0 ) {
			Suite_Util::track( 'pricing_discount', array( 'amount' => $total_discount, 'rules' => count( $rules ) ), (int) WC()->session->get_customer_id() );
		}
	}

	/**
	 * Show "from" price with the tier hint on product pages.
	 *
	 * @param string      $html Price HTML.
	 * @param \WC_Product $product Product.
	 */
	public static function price_html( $html, $product ) {
		if ( ! $product instanceof \WC_Product || ! is_product() ) {
			return $html;
		}
		$best = null;
		foreach ( self::rules() as $rule ) {
			if ( 'bulk' !== (string) ( $rule['type'] ?? '' ) || ! self::is_active( $rule ) || ! self::targets( $rule, $product->get_id() ) ) {
				continue;
			}
			$tiers = (array) ( $rule['tiers'] ?? array() );
			foreach ( $tiers as $tier ) {
				$value = (float) ( $tier['value'] ?? 0 );
				$price = 'percent' === (string) ( $tier['type'] ?? 'percent' )
					? (float) $product->get_price() * ( 1 - $value / 100 )
					: (float) $product->get_price() - $value;
				if ( $price > 0 && ( null === $best || $price < $best['price'] ) ) {
					$best = array( 'price' => $price, 'min' => (int) $tier['min'], 'value' => $value, 'type' => (string) $tier['type'] );
				}
			}
		}
		if ( $best ) {
			$html .= '<span class="wsp-dyp-from">' . sprintf( /* translators: %d: quantity */ esc_html__( 'from %d pcs', 'wsp-elementor-product' ), $best['min'] ) . '</span>';
		}
		return $html;
	}

	/**
	 * Bulk tier table under the add-to-cart form.
	 */
	public static function print_bulk_table(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$rows = array();
		foreach ( self::rules() as $rule ) {
			if ( 'bulk' !== (string) ( $rule['type'] ?? '' ) || ! self::is_active( $rule ) || ! self::targets( $rule, $product->get_id() ) ) {
				continue;
			}
			foreach ( (array) ( $rule['tiers'] ?? array() ) as $tier ) {
				$value = (float) ( $tier['value'] ?? 0 );
				$price = 'percent' === (string) ( $tier['type'] ?? 'percent' )
					? (float) $product->get_price() * ( 1 - $value / 100 )
					: (float) $product->get_price() - $value;
				$rows[] = array( 'min' => (int) ( $tier['min'] ?? 1 ), 'price' => $price, 'value' => $value, 'type' => (string) ( $tier['type'] ?? 'percent' ) );
			}
		}
		if ( empty( $rows ) ) {
			return;
		}
		usort(
			$rows,
			static function ( $a, $b ) {
				return $a['min'] <=> $b['min'];
			}
		);
		echo '<div class="wsp-dyp-tiers"><table><thead><tr><th>' . esc_html__( 'Quantity', 'wsp-elementor-product' ) . '</th><th>' . esc_html__( 'Unit price', 'wsp-elementor-product' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td>' . esc_html( sprintf( /* translators: %d: quantity */ __( '%d+', 'wsp-elementor-product' ), $row['min'] ) ) . '</td><td>' . wp_kses_post( wc_price( max( 0, $row['price'] ) ) ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	/**
	 * Small "save up to X%" badge on the loop.
	 */
	public static function loop_badge(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$max = 0.0;
		foreach ( self::rules() as $rule ) {
			if ( 'bulk' !== (string) ( $rule['type'] ?? '' ) || ! self::is_active( $rule ) || ! self::targets( $rule, $product->get_id() ) ) {
				continue;
			}
			foreach ( (array) ( $rule['tiers'] ?? array() ) as $tier ) {
				if ( 'percent' === (string) ( $tier['type'] ?? 'percent' ) ) {
					$max = max( $max, (float) ( $tier['value'] ?? 0 ) );
				}
			}
		}
		if ( $max > 0 ) {
			echo '<span class="wsp-dyp-badge">' . esc_html( sprintf( /* translators: %s: percent */ __( 'Up to %s%% off in bulk', 'wsp-elementor-product' ), rtrim( rtrim( number_format_i18n( $max, 1 ), '0' ), '.' ) ) ) . '</span>';
		}
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Save / edit a rule.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$rules = self::rules();
		$id    = Suite_Util::post_string( 'rule_id' );

		$tiers = array();
		if ( isset( $_POST['tier_min'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$mins   = (array) wp_unslash( $_POST['tier_min'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$values = (array) wp_unslash( $_POST['tier_value'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			$kinds  = (array) wp_unslash( $_POST['tier_type'] ?? array() ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			foreach ( $mins as $i => $min ) {
				$min = absint( $min );
				if ( $min < 1 ) {
					continue;
				}
				$tiers[] = array(
					'min'   => $min,
					'value' => (float) ( $values[ $i ] ?? 0 ),
					'type'  => 'fixed' === ( $kinds[ $i ] ?? 'percent' ) ? 'fixed' : 'percent',
				);
			}
		}

		$rule = array(
			'id'           => '' !== $id ? $id : 'rule_' . substr( md5( wp_json_encode( $tiers ) . microtime( true ) ), 0, 8 ),
			'name'         => Suite_Util::post_string( 'name', __( 'Untitled rule', 'wsp-elementor-product' ) ),
			'type'         => array_key_exists( Suite_Util::post_string( 'type' ), self::types() ) ? Suite_Util::post_string( 'type' ) : 'bulk',
			'enabled'      => empty( $_POST['enabled'] ) ? 'no' : 'yes', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'scope'        => in_array( Suite_Util::post_string( 'scope', 'all' ), array( 'all', 'products', 'categories' ), true ) ? Suite_Util::post_string( 'scope', 'all' ) : 'all',
			'product_ids'  => isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['product_ids'] ) ) : array(), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'category_ids' => isset( $_POST['category_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['category_ids'] ) ) : array(), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'tiers'        => $tiers,
			'roles'        => isset( $_POST['roles'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['roles'] ) ) : array(), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			'value'        => (float) ( $_POST['value'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'value_type'   => 'fixed' === Suite_Util::post_string( 'value_type' ) ? 'fixed' : 'percent',
			'min_spend'    => (float) ( $_POST['min_spend'] ?? 0 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'buy_qty'      => absint( $_POST['buy_qty'] ?? 2 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'get_qty'      => absint( $_POST['get_qty'] ?? 1 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'get_discount' => max( 0, min( 100, (float) ( $_POST['get_discount'] ?? 100 ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'label'        => Suite_Util::post_string( 'label' ),
			'starts'       => Suite_Util::post_string( 'starts' ),
			'ends'         => Suite_Util::post_string( 'ends' ),
		);

		$replaced = false;
		foreach ( $rules as $index => $existing ) {
			if ( ( $existing['id'] ?? '' ) === $rule['id'] ) {
				$rules[ $index ] = $rule;
				$replaced        = true;
				break;
			}
		}
		if ( ! $replaced ) {
			$rules[] = $rule;
		}

		update_option( self::OPTION, array_values( $rules ), false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Delete a rule.
	 */
	public static function handle_delete(): void {
		Suite_Util::guard_post( self::NONCE );
		$id    = Suite_Util::post_string( 'rule_id' );
		$rules = array_filter(
			self::rules(),
			static function ( $rule ) use ( $id ) {
				return (string) ( $rule['id'] ?? '' ) !== $id;
			}
		);
		update_option( self::OPTION, array_values( $rules ), false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$rules     = self::rules();
		$edit_id   = isset( $_GET['rule'] ) ? sanitize_key( wp_unslash( (string) $_GET['rule'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing   = null;
		foreach ( $rules as $rule ) {
			if ( ( $rule['id'] ?? '' ) === $edit_id ) {
				$editing = $rule;
				break;
			}
		}
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-dynamic-pricing', WSP_PLUGIN_URL . 'assets/css/wsp-dynamic-pricing.css', array( 'wsp-suite' ), $ver );
		wp_enqueue_script( 'wsp-dynamic-pricing', WSP_PLUGIN_URL . 'assets/js/wsp-dynamic-pricing.js', array(), $ver, true );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Dynamic Pricing', 'wsp-elementor-product' ),
			__( 'Tiered volume discounts, role pricing, BOGO, cart thresholds and scheduled sales — computed on the live cart, never hard-coded into products.', 'wsp-elementor-product' ),
			__( 'Growth automation', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-grid is-side">
			<div>
				<div class="wsp-suite-card is-flush">
					<div class="wsp-suite-card-head">
						<h2 style="margin:0"><?php esc_html_e( 'Pricing rules', 'wsp-elementor-product' ); ?></h2>
						<span class="wsp-suite-pill is-gold"><?php echo count( $rules ); ?> <?php esc_html_e( 'rules', 'wsp-elementor-product' ); ?></span>
					</div>
					<?php if ( empty( $rules ) ) : ?>
						<div style="padding:22px">
							<div class="wsp-suite-empty"><?php esc_html_e( 'No rules yet. Add your first rule on the right — it activates immediately.', 'wsp-elementor-product' ); ?></div>
						</div>
					<?php else : ?>
						<table class="wsp-suite-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Rule', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Type', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Scope', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Value', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'State', 'wsp-elementor-product' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $rules as $rule ) : ?>
									<tr>
										<td><strong><?php echo esc_html( (string) ( $rule['name'] ?? '—' ) ); ?></strong></td>
										<td><?php echo esc_html( self::types()[ $rule['type'] ?? 'bulk' ] ?? '' ); ?></td>
										<td>
											<?php
											$scope = (string) ( $rule['scope'] ?? 'all' );
											if ( 'all' === $scope ) {
												esc_html_e( 'All products', 'wsp-elementor-product' );
											} elseif ( 'products' === $scope ) {
												echo esc_html( sprintf( /* translators: %d: count */ __( '%d products', 'wsp-elementor-product' ), count( (array) ( $rule['product_ids'] ?? array() ) ) ) );
											} else {
												echo esc_html( sprintf( /* translators: %d: count */ __( '%d categories', 'wsp-elementor-product' ), count( (array) ( $rule['category_ids'] ?? array() ) ) ) );
											}
											?>
										</td>
										<td>
											<?php
											if ( 'bulk' === $rule['type'] ) {
												echo esc_html( sprintf( '%d tiers', count( (array) ( $rule['tiers'] ?? array() ) ) ) );
											} elseif ( 'cart' === $rule['type'] ) {
												echo esc_html( sprintf( '≥ %s → %s', Suite_Util::money( (float) ( $rule['min_spend'] ?? 0 ) ), 'percent' === ( $rule['value_type'] ?? 'percent' ) ? (float) $rule['value'] . '%' : Suite_Util::money( (float) $rule['value'] ) ) );
											} elseif ( 'bogo' === $rule['type'] ) {
												echo esc_html( sprintf( 'Buy %d get %d (−%s%%)', (int) ( $rule['buy_qty'] ?? 2 ), (int) ( $rule['get_qty'] ?? 1 ), (float) ( $rule['get_discount'] ?? 100 ) ) );
											} else {
												echo esc_html( 'percent' === ( $rule['value_type'] ?? 'percent' ) ? (float) ( $rule['value'] ?? 0 ) . '%' : Suite_Util::money( (float) ( $rule['value'] ?? 0 ) ) );
											}
											?>
										</td>
										<td>
											<?php if ( 'yes' === ( $rule['enabled'] ?? 'yes' ) && self::is_active( $rule ) ) : ?>
												<span class="wsp-suite-pill is-on"><?php esc_html_e( 'Live', 'wsp-elementor-product' ); ?></span>
											<?php elseif ( 'yes' === ( $rule['enabled'] ?? 'yes' ) ) : ?>
												<span class="wsp-suite-pill is-warn"><?php esc_html_e( 'Scheduled', 'wsp-elementor-product' ); ?></span>
											<?php else : ?>
												<span class="wsp-suite-pill is-off"><?php esc_html_e( 'Off', 'wsp-elementor-product' ); ?></span>
											<?php endif; ?>
										</td>
										<td class="is-actions">
											<a class="wsp-suite-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&rule=' . rawurlencode( (string) $rule['id'] ) ) ); ?>"><?php esc_html_e( 'Edit', 'wsp-elementor-product' ); ?></a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this rule?', 'wsp-elementor-product' ) ); ?>');">
												<input type="hidden" name="action" value="wsp_pricing_delete" />
												<input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) $rule['id'] ); ?>" />
												<?php wp_nonce_field( self::NONCE ); ?>
												<button type="submit" class="wsp-suite-btn is-danger"><?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?></button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<div class="wsp-suite-card">
					<h2><?php esc_html_e( 'Precedence & stacking', 'wsp-elementor-product' ); ?></h2>
					<ul class="wsp-suite-hint" style="padding-inline-start:18px">
						<li><?php esc_html_e( 'Per-item rules (bulk, role, scheduled, BOGO) take the lowest price that applies — they never stack on top of each other.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'One cart rule may apply on top, as a discount fee, so shipping thresholds and coupons still see the full subtotal.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Existing product sale prices still win when they are lower than the rule.', 'wsp-elementor-product' ); ?></li>
					</ul>
				</div>
			</div>

			<aside>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card" id="wsp-dyp-form" data-wsp-rule-type="<?php echo esc_attr( (string) ( $editing['type'] ?? 'bulk' ) ); ?>">
					<input type="hidden" name="action" value="wsp_pricing_save" />
					<input type="hidden" name="rule_id" value="<?php echo esc_attr( (string) ( $editing['id'] ?? '' ) ); ?>" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h2><?php echo $editing ? esc_html__( 'Edit rule', 'wsp-elementor-product' ) : esc_html__( 'New rule', 'wsp-elementor-product' ); ?></h2>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr">
						<?php
						Suite_Util::field( __( 'Rule name', 'wsp-elementor-product' ), 'name', $editing['name'] ?? '' );
						Suite_Util::field(
							__( 'Type', 'wsp-elementor-product' ),
							'type',
							$editing['type'] ?? 'bulk',
							array(
								'type'    => 'select',
								'options' => self::types(),
							)
						);
						?>
					</div>

					<div class="wsp-dyp-section" data-for="bulk">
						<h3><?php esc_html_e( 'Tiers', 'wsp-elementor-product' ); ?></h3>
						<div id="wsp-dyp-tiers">
							<?php
							$tiers = (array) ( $editing['tiers'] ?? array( array( 'min' => 3, 'value' => 10, 'type' => 'percent' ), array( 'min' => 6, 'value' => 18, 'type' => 'percent' ) ) );
							foreach ( $tiers as $tier ) :
								?>
								<div class="wsp-dyp-tier">
									<input type="number" min="1" name="tier_min[]" value="<?php echo esc_attr( (string) $tier['min'] ); ?>" placeholder="3" />
									<select name="tier_type[]">
										<option value="percent" <?php selected( 'percent', $tier['type'] ); ?>><?php esc_html_e( '% off', 'wsp-elementor-product' ); ?></option>
										<option value="fixed" <?php selected( 'fixed', $tier['type'] ); ?>><?php esc_html_e( 'fixed off', 'wsp-elementor-product' ); ?></option>
									</select>
									<input type="number" step="0.01" min="0" name="tier_value[]" value="<?php echo esc_attr( (string) $tier['value'] ); ?>" placeholder="10" />
									<button type="button" class="wsp-dyp-drop" aria-label="<?php esc_attr_e( 'Remove tier', 'wsp-elementor-product' ); ?>">×</button>
								</div>
							<?php endforeach; ?>
						</div>
						<button type="button" class="wsp-suite-btn" id="wsp-dyp-add-tier"><?php esc_html_e( '+ Add tier', 'wsp-elementor-product' ); ?></button>
					</div>

					<div class="wsp-dyp-section" data-for="role">
						<h3><?php esc_html_e( 'Role price', 'wsp-elementor-product' ); ?></h3>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Discount value', 'wsp-elementor-product' ), 'value', $editing['value'] ?? 15, array( 'type' => 'number', 'step' => '0.01', 'min' => 0 ) );
							Suite_Util::field(
								__( 'Value type', 'wsp-elementor-product' ),
								'value_type',
								$editing['value_type'] ?? 'percent',
								array(
									'type'    => 'select',
									'options' => array(
										'percent' => __( 'Percent', 'wsp-elementor-product' ),
										'fixed'   => __( 'Fixed amount', 'wsp-elementor-product' ),
									),
								)
							);
							?>
						</div>
						<p class="wsp-suite-hint"><?php esc_html_e( 'Roles', 'wsp-elementor-product' ); ?></p>
						<div class="wsp-dyp-roles">
							<?php
							$roles = wp_roles()->get_names();
							foreach ( $roles as $role_key => $role_label ) :
								$checked = in_array( $role_key, (array) ( $editing['roles'] ?? array() ), true );
								?>
								<label><input type="checkbox" name="roles[]" value="<?php echo esc_attr( $role_key ); ?>" <?php checked( $checked ); ?> /> <?php echo esc_html( translate_user_role( $role_label ) ); ?></label>
							<?php endforeach; ?>
						</div>
					</div>

					<div class="wsp-dyp-section" data-for="bogo">
						<h3><?php esc_html_e( 'Buy X get Y', 'wsp-elementor-product' ); ?></h3>
						<div class="wsp-suite-fields" style="grid-template-columns:1fr 1fr">
							<?php
							Suite_Util::field( __( 'Buy quantity', 'wsp-elementor-product' ), 'buy_qty', $editing['buy_qty'] ?? 2, array( 'type' => 'number', 'min' => 1 ) );
							Suite_Util::field( __( 'Get quantity', 'wsp-elementor-product' ), 'get_qty', $editing['get_qty'] ?? 1, array( 'type' => 'number', 'min' => 1 ) );
							Suite_Util::field( __( 'Discount on “get” units %', 'wsp-elementor-product' ), 'get_discount', $editing['get_discount'] ?? 100, array( 'type' => 'number', 'min' => 0, 'max' => 100 ) );
							?>
						</div>
					</div>

					<div class="wsp-dyp-section" data-for="cart">
						<h3><?php esc_html_e( 'Cart threshold', 'wsp-elementor-product' ); ?></h3>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Minimum spend', 'wsp-elementor-product' ), 'min_spend', $editing['min_spend'] ?? 100, array( 'type' => 'number', 'step' => '0.01', 'min' => 0 ) );
							Suite_Util::field( __( 'Discount value', 'wsp-elementor-product' ), 'value', $editing['value'] ?? 10, array( 'type' => 'number', 'step' => '0.01', 'min' => 0 ) );
							Suite_Util::field( __( 'Label on cart', 'wsp-elementor-product' ), 'label', $editing['label'] ?? '' );
							?>
						</div>
					</div>

					<div class="wsp-dyp-section" data-for="scheduled">
						<h3><?php esc_html_e( 'Scheduled sale', 'wsp-elementor-product' ); ?></h3>
						<div class="wsp-suite-fields">
							<?php Suite_Util::field( __( 'Discount value', 'wsp-elementor-product' ), 'value', $editing['value'] ?? 20, array( 'type' => 'number', 'step' => '0.01', 'min' => 0 ) ); ?>
						</div>
					</div>

					<div class="wsp-suite-fields">
						<?php
						Suite_Util::field(
							__( 'Applies to', 'wsp-elementor-product' ),
							'scope',
							$editing['scope'] ?? 'all',
							array(
								'type'    => 'select',
								'options' => array(
									'all'       => __( 'Every product', 'wsp-elementor-product' ),
									'products'  => __( 'Specific products', 'wsp-elementor-product' ),
									'categories' => __( 'Specific categories', 'wsp-elementor-product' ),
								),
							)
						);
						Suite_Util::field( __( 'Starts', 'wsp-elementor-product' ), 'starts', $editing['starts'] ?? '', array( 'type' => 'date' ) );
						Suite_Util::field( __( 'Ends', 'wsp-elementor-product' ), 'ends', $editing['ends'] ?? '', array( 'type' => 'date' ) );
						?>
					</div>

					<div class="wsp-dyp-products">
						<?php Suite_Util::product_picker( 'product_ids', (array) ( $editing['product_ids'] ?? array() ) ); ?>
					</div>
					<div class="wsp-dyp-cats">
						<?php
						$terms = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 60 ) );
						if ( ! is_wp_error( $terms ) ) :
							foreach ( $terms as $term ) :
								$checked = in_array( (int) $term->term_id, array_map( 'intval', (array) ( $editing['category_ids'] ?? array() ) ), true );
								?>
								<label class="wsp-suite-pick <?php echo $checked ? 'is-on' : ''; ?>" style="display:flex">
									<input type="checkbox" name="category_ids[]" value="<?php echo (int) $term->term_id; ?>" <?php checked( $checked ); ?> />
									<span><strong><?php echo esc_html( $term->name ); ?></strong><em><?php echo (int) $term->count; ?> <?php esc_html_e( 'products', 'wsp-elementor-product' ); ?></em></span>
								</label>
							<?php endforeach; ?>
						<?php endif; ?>
					</div>

					<div class="wsp-suite-actions" style="flex-direction:column;align-items:flex-start;gap:10px">
						<?php Suite_Util::toggle( 'enabled', 'yes' === (string) ( $editing['enabled'] ?? 'yes' ), __( 'Rule is enabled', 'wsp-elementor-product' ) ); ?>
						<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Update rule', 'wsp-elementor-product' ) : esc_html__( 'Create rule', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
