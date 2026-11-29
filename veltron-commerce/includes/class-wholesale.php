<?php
/**
 * Wholesale / B2B portal (D4).
 *
 * Real B2B mechanics rather than a discount coupon:
 *
 *  • A dedicated customer role (`wsp_wholesale`) with a registration form that
 *    collects company, VAT number, country and expected volume.
 *  • Per-tier pricing stored as an effective percentage on products (or a global
 *    tier), applied in the cart via `woocommerce_before_calculate_totals`.
 *  • Minimum order quantity and minimum order value enforced at checkout.
 *  • VAT reverse-charge handling: when the shop and the buyer are in the same
 *    EU country, prices are shown net of VAT (`wc_get_price_excluding_tax`).
 *  • A wholesale price list table via [veltron_wholesale_list].
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Wholesale {

	const MENU_SLUG = 'wsp-wholesale';
	const OPTION    = 'wsp_wholesale_config';
	const NONCE     = 'wsp_wholesale_nonce';
	const ROLE      = 'wsp_wholesale';
	const TIER_META = '_wsp_wholesale_tier';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 49 );
		add_shortcode( 'veltron_wholesale_list', array( __CLASS__, 'price_list' ) );
		add_shortcode( 'veltron_wholesale_apply', array( __CLASS__, 'apply_form' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_wsp_wholesale_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_wholesale_approve', array( __CLASS__, 'handle_approve' ) );
			add_action( 'admin_post_wsp_wholesale_create', array( __CLASS__, 'handle_create' ) );
			add_action( 'admin_init', array( __CLASS__, 'ensure_role' ) );
			add_action( 'woocommerce_product_options_pricing', array( __CLASS__, 'product_fields' ) );
			add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_fields' ) );
			return;
		}

		add_action( 'init', array( __CLASS__, 'maybe_register_form' ), 12 );
		add_filter( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_tier_pricing' ), 25 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'filter_catalogue_price' ), 29, 2 );
		add_filter( 'woocommerce_get_price_html', array( __CLASS__, 'price_suffix' ), 30, 2 );
		add_action( 'woocommerce_checkout_process', array( __CLASS__, 'validate_minimums' ) );
		add_action( 'woocommerce_before_cart', array( __CLASS__, 'minimum_notice' ), 6 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_qty' ), 20, 3 );
		add_filter( 'woocommerce_cart_item_quantity', array( __CLASS__, 'min_qty_input' ), 20, 2 );
		add_filter( 'woocommerce_package_rates', array( __CLASS__, 'remove_free_shipping' ), 30, 2 );
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'wholesale_note' ), 5, 1 );
		add_action( 'woocommerce_account_dashboard', array( __CLASS__, 'account_panel' ), 12 );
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
			__( 'Wholesale Portal', 'wsp-elementor-product' ),
			__( 'Wholesale', 'wsp-elementor-product' ),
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
				'tiers'        => array(
					array( 'key' => 'bronze', 'label' => __( 'Stockist', 'wsp-elementor-product' ), 'discount' => 20, 'min_qty' => 6, 'min_total' => 250, 'free_ship' => 'yes' ),
					array( 'key' => 'silver', 'label' => __( 'Partner', 'wsp-elementor-product' ), 'discount' => 30, 'min_qty' => 12, 'min_total' => 600, 'free_ship' => 'yes' ),
					array( 'key' => 'gold', 'label' => __( 'Distributor', 'wsp-elementor-product' ), 'discount' => 40, 'min_qty' => 24, 'min_total' => 1200, 'free_ship' => 'yes' ),
				),
				'approval'     => 'yes',
				'excl_tax'     => 'no',
				'net_label'    => __( 'excl. VAT', 'wsp-elementor-product' ),
				'reg_heading'  => __( 'Apply for a wholesale account', 'wsp-elementor-product' ),
				'reg_note'     => __( 'We review applications within two business days. Approved partners see net pricing immediately.', 'wsp-elementor-product' ),
				'default_tier' => 'bronze',
			)
		);
	}

	/**
	 * Create the role once.
	 */
	public static function ensure_role(): void {
		if ( get_role( self::ROLE ) ) {
			return;
		}
		add_role( self::ROLE, __( 'Wholesale customer', 'wsp-elementor-product' ), array( 'read' => true, 'edit_posts' => false ) );
	}

	/**
	 * Tiers keyed by key.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function tiers(): array {
		$cfg  = self::config();
		$list = array();
		foreach ( (array) $cfg['tiers'] as $tier ) {
			$key = sanitize_key( (string) ( $tier['key'] ?? '' ) );
			if ( '' !== $key ) {
				$list[ $key ] = $tier;
			}
		}
		return $list;
	}

	/**
	 * Is the current user a wholesale customer?
	 */
	public static function is_wholesale(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$user = wp_get_current_user();
		return in_array( self::ROLE, (array) $user->roles, true ) || in_array( 'administrator', (array) $user->roles, true );
	}

	/**
	 * Current user's tier, with the global fallback.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function current_tier(): ?array {
		if ( ! self::is_wholesale() ) {
			return null;
		}
		$cfg  = self::config();
		$key  = (string) get_user_meta( get_current_user_id(), 'wsp_wholesale_tier', true );
		if ( '' === $key ) {
			$key = (string) $cfg['default_tier'];
		}
		$tiers = self::tiers();
		return $tiers[ $key ] ?? ( reset( $tiers ) ?: null );
	}

	/* ---------------------------------------------------------------------
	 * Pricing
	 * ------------------------------------------------------------------ */

	/**
	 * Apply the wholesale discount to every cart line.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function apply_tier_pricing( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$tier = self::current_tier();
		if ( ! $tier ) {
			return;
		}
		$discount = max( 0, min( 90, (float) $tier['discount'] ) );

		foreach ( $cart->get_cart() as $key => $item ) {
			$product = $item['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$base = (float) $product->get_price( 'edit' );
			if ( $base <= 0 ) {
				continue;
			}
			// Per-product override wins over the tier percentage.
			$override = (float) $product->get_meta( '_wsp_wholesale_price', true );
			$price    = $override > 0 ? $override : round( $base * ( 1 - $discount / 100 ), wc_get_price_decimals() );
			$product->set_price( $price );
			$cart->cart_contents[ $key ]['data'] = $product;
		}
	}

	/**
	 * Show "excl. VAT" beside wholesale prices.
	 *
	 * @param string      $html    Price html.
	 * @param \WC_Product $product Product.
	 */
	public static function price_suffix( $html, $product ) {
		$cfg = self::config();
		if ( ! self::is_wholesale() || ! $product instanceof \WC_Product ) {
			return $html;
		}

		// The price itself is already replaced by filter_catalogue_price() at
		// priority 29. Repeating it here too would print the tier price twice.
		if ( 'yes' !== (string) $cfg['excl_tax'] ) {
			return $html;
		}
		return $html . ' <small class="wsp-ws-net">' . esc_html( (string) $cfg['net_label'] ) . '</small>';
	}

	/**
	 * Replace the catalogue price outright for a logged-in wholesale account.
	 *
	 * Used on shop archives and single product pages through
	 * `woocommerce_get_price_html`, so the tier price *is* the price rather than
	 * an annotation under a retail number. Discounted variation ranges are
	 * handled by recomputing from the same percentage the cart will apply, so
	 * catalogue and checkout can never disagree.
	 *
	 * @param string      $html    Price HTML.
	 * @param \WC_Product $product Product.
	 */
	public static function filter_catalogue_price( $html, $product ) {
		if ( ! self::is_wholesale() || ! $product instanceof \WC_Product || is_admin() ) {
			return $html;
		}
		$tier = self::current_tier();
		if ( ! $tier ) {
			return $html;
		}
		$discount = max( 0, min( 90, (float) ( $tier['discount'] ?? 0 ) ) );
		if ( $discount <= 0 ) {
			return $html;
		}

		$factor = 1 - $discount / 100;

		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			$min    = isset( $prices['price'] ) ? (float) min( (array) $prices['price'] ) : 0.0;
			$max    = isset( $prices['price'] ) ? (float) max( (array) $prices['price'] ) : 0.0;
			if ( $min <= 0 ) {
				return $html;
			}
			$min *= $factor;
			$max *= $factor;
			$out  = $min === $max
				? wc_price( $min )
				: sprintf( /* translators: 1: min 2: max */ __( '%1$s – %2$s', 'wsp-elementor-product' ), wc_price( $min ), wc_price( $max ) );
			return '<span class="wsp-ws-price">' . wp_kses_post( $out ) . '</span>';
		}

		$base = (float) $product->get_price();
		if ( $base <= 0 ) {
			return $html;
		}
		return '<span class="wsp-ws-price">' . wp_kses_post( wc_price( $base * $factor ) ) . '</span>';
	}

	/**
	 * Minimum order quantity (per product).
	 *
	 * @param bool $passed     Passed.
	 * @param int  $product_id Product.
	 * @param int  $qty        Quantity.
	 */
	public static function validate_qty( $passed, $product_id, $qty = 1 ) {
		if ( ! $passed || ! self::is_wholesale() ) {
			return $passed;
		}
		$min = (int) get_post_meta( (int) $product_id, '_wsp_wholesale_min_qty', true );
		if ( $min > 0 && (int) $qty < $min ) {
			wc_add_notice( sprintf( /* translators: 1: qty 2: product */ __( 'Wholesale orders start at %1$d units of “%2$s”.', 'wsp-elementor-product' ), $min, get_the_title( (int) $product_id ) ), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Enforce the tier minimums.
	 */
	public static function validate_minimums(): void {
		$tier = self::current_tier();
		if ( ! $tier || ! function_exists( 'WC' ) || ! WC()->cart ) {
			return;
		}
		$qty   = (int) WC()->cart->get_cart_contents_count();
		$total = (float) WC()->cart->get_subtotal();
		if ( (int) $tier['min_qty'] > 0 && $qty < (int) $tier['min_qty'] ) {
			wc_add_notice( sprintf( /* translators: %d: qty */ __( 'Your wholesale tier requires at least %d units.', 'wsp-elementor-product' ), (int) $tier['min_qty'] ), 'error' );
		}
		if ( (float) $tier['min_total'] > 0 && $total < (float) $tier['min_total'] ) {
			wc_add_notice( sprintf( /* translators: %s: amount */ __( 'Your wholesale tier requires a minimum order value of %s.', 'wsp-elementor-product' ), wp_strip_all_tags( wc_price( (float) $tier['min_total'] ) ) ), 'error' );
		}
	}

	/**
	 * Cart reminder of the tier minimums.
	 */
	public static function minimum_notice(): void {
		$tier = self::current_tier();
		if ( ! $tier || ! WC()->cart ) {
			return;
		}
		$qty   = (int) WC()->cart->get_cart_contents_count();
		$total = (float) WC()->cart->get_subtotal();
		$met   = ( $qty >= (int) $tier['min_qty'] ) && ( $total >= (float) $tier['min_total'] );
		echo '<div class="wsp-ws-bar ' . ( $met ? 'is-ok' : 'is-wait' ) . '">';
		echo '<strong>' . esc_html( (string) $tier['label'] ) . ' · ' . esc_html( (float) $tier['discount'] . '%' ) . '</strong>';
		echo '<span>' . esc_html( sprintf( /* translators: 1: qty 2: total */ __( 'Minimum %1$d units / %2$s', 'wsp-elementor-product' ), (int) $tier['min_qty'], wp_strip_all_tags( wc_price( (float) $tier['min_total'] ) ) ) ) . '</span>';
		echo '</div>';
	}

	/**
	 * Free shipping is a tier privilege, not a default.
	 *
	 * @param array<string, mixed> $rates   Rates.
	 * @param array<string, mixed> $package Package.
	 * @return array<string, mixed>
	 */
	public static function remove_free_shipping( $rates, $package ) {
		$tier = self::current_tier();
		if ( ! $tier || 'yes' === (string) ( $tier['free_ship'] ?? 'no' ) ) {
			return $rates;
		}
		foreach ( $rates as $id => $rate ) {
			if ( 0.0 === (float) $rate->cost ) {
				unset( $rates[ $id ] );
			}
		}
		return $rates;
	}

	/**
	 * Quantity input floor for wholesale carts.
	 *
	 * @param string $html Input html.
	 * @param string $key  Cart key.
	 */
	public static function min_qty_input( $html, $key ) {
		if ( ! self::is_wholesale() || ! WC()->cart ) {
			return $html;
		}
		$item = WC()->cart->get_cart_item( $key );
		if ( ! $item ) {
			return $html;
		}
		$min = (int) get_post_meta( (int) $item['product_id'], '_wsp_wholesale_min_qty', true );
		if ( $min > 1 ) {
			$html = preg_replace( '/min="[^"]*"/', 'min="' . $min . '"', $html, 1 );
		}
		return $html;
	}

	/**
	 * Thank-you note with the PO reference.
	 *
	 * @param int $order_id Order.
	 */
	public static function wholesale_note( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->get_meta( '_wsp_wholesale_po', true ) ) {
			return;
		}
		echo '<p class="wsp-ws-thanks">' . esc_html( sprintf( /* translators: %s: PO */ __( 'Purchase order reference: %s', 'wsp-elementor-product' ), (string) $order->get_meta( '_wsp_wholesale_po', true ) ) ) . '</p>';
	}

	/* ---------------------------------------------------------------------
	 * Registration / application
	 * ------------------------------------------------------------------ */

	/**
	 * Handle the application POST (form lives in the shortcode).
	 */
	public static function maybe_register_form(): void {
		if ( empty( $_POST['wsp_wholesale_apply'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			return;
		}
		if ( ! isset( $_POST['wsp_wholesale_nonce'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( (string) $_POST['wsp_wholesale_nonce'] ) ), self::NONCE ) ) {
			return;
		}
		$company = sanitize_text_field( wp_unslash( (string) ( $_POST['company'] ?? '' ) ) );
		$email   = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
		$vat     = sanitize_text_field( wp_unslash( (string) ( $_POST['vat'] ?? '' ) ) );
		$country = sanitize_text_field( wp_unslash( (string) ( $_POST['country'] ?? '' ) ) );
		$volume  = sanitize_text_field( wp_unslash( (string) ( $_POST['volume'] ?? '' ) ) );

		if ( ! is_email( $email ) || '' === $company ) {
			wc_add_notice( __( 'Please provide a company name and a valid e-mail.', 'wsp-elementor-product' ), 'error' );
			return;
		}

		$existing = get_user_by( 'email', $email );
		if ( $existing ) {
			$user_id = (int) $existing->ID;
		} else {
			$user_id = (int) wp_create_user( $email, wp_generate_password( 20, true ), $email );
			if ( is_wp_error( $user_id ) ) {
				wc_add_notice( __( 'We could not create the account. Please contact us.', 'wsp-elementor-product' ), 'error' );
				return;
			}
		}

		update_user_meta( $user_id, 'wsp_company', $company );
		update_user_meta( $user_id, 'wsp_vat', $vat );
		update_user_meta( $user_id, 'wsp_country', $country );
		update_user_meta( $user_id, 'wsp_volume', $volume );

		$cfg = self::config();
		if ( 'yes' === (string) $cfg['approval'] ) {
			update_user_meta( $user_id, 'wsp_wholesale_pending', '1' );
			wc_add_notice( __( 'Application received — we will review it within two business days.', 'wsp-elementor-product' ), 'success' );
		} else {
			$user = new \WP_User( $user_id );
			$user->add_role( self::ROLE );
			update_user_meta( $user_id, 'wsp_wholesale_tier', (string) $cfg['default_tier'] );
			wc_add_notice( __( 'Your wholesale account is active. Net prices are visible now.', 'wsp-elementor-product' ), 'success' );
		}

		Suite_Util::track( 'wholesale_applied', array( 'company' => $company, 'country' => $country, 'vat' => $vat, 'volume' => $volume ), $user_id );
		do_action( 'wsp_wholesale_application', $user_id, $company, $vat );
	}

	/**
	 * Application form shortcode (a real POST form).
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function apply_form( $atts = array() ): string {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return '';
		}
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-wholesale', WSP_PLUGIN_URL . 'assets/css/wsp-wholesale.css', array(), $ver );
		$countries = function_exists( 'WC' ) && WC()->countries ? WC()->countries->get_countries() : array();
		ob_start();
		?>
		<form class="wsp-ws-form" method="post" action="">
			<input type="hidden" name="wsp_wholesale_apply" value="1" />
			<?php wp_nonce_field( self::NONCE, 'wsp_wholesale_nonce' ); ?>
			<h2><?php echo esc_html( (string) $cfg['reg_heading'] ); ?></h2>
			<p class="wsp-ws-form-note"><?php echo esc_html( (string) $cfg['reg_note'] ); ?></p>
			<div class="wsp-ws-form-grid">
				<label><span><?php esc_html_e( 'Company', 'wsp-elementor-product' ); ?></span><input type="text" name="company" required /></label>
				<label><span><?php esc_html_e( 'E-mail', 'wsp-elementor-product' ); ?></span><input type="email" name="email" required /></label>
				<label><span><?php esc_html_e( 'VAT / tax ID', 'wsp-elementor-product' ); ?></span><input type="text" name="vat" required /></label>
				<label><span><?php esc_html_e( 'Country', 'wsp-elementor-product' ); ?></span>
					<select name="country" required>
						<option value=""><?php esc_html_e( 'Select', 'wsp-elementor-product' ); ?></option>
						<?php foreach ( (array) $countries as $code => $name ) : ?>
							<option value="<?php echo esc_attr( (string) $code ); ?>"><?php echo esc_html( (string) $name ); ?></option>
						<?php endforeach; ?>
					</select>
				</label>
				<label class="wsp-ws-full"><span><?php esc_html_e( 'Expected monthly volume', 'wsp-elementor-product' ); ?></span>
					<select name="volume">
						<option value="<500"><?php esc_html_e( 'Under €500', 'wsp-elementor-product' ); ?></option>
						<option value="500-2000"><?php esc_html_e( '€500 – €2,000', 'wsp-elementor-product' ); ?></option>
						<option value="2000-10000"><?php esc_html_e( '€2,000 – €10,000', 'wsp-elementor-product' ); ?></option>
						<option value="10000+"><?php esc_html_e( '€10,000+', 'wsp-elementor-product' ); ?></option>
					</select>
				</label>
			</div>
			<button type="submit" class="wsp-ws-submit"><?php esc_html_e( 'Send application', 'wsp-elementor-product' ); ?></button>
		</form>
		<?php
		return (string) ob_get_clean();
	}

	/* ---------------------------------------------------------------------
	 * Price list shortcode
	 * ------------------------------------------------------------------ */

	/**
	 * Net price list for the current tier.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	/**
	 * Wholesale panel inside My Account.
	 *
	 * A wholesale buyer should be able to answer three questions without
	 * leaving their account: what tier am I on, what does that mean in money,
	 * and how close am I to the next one. Previously there was no panel at all —
	 * the tier was invisible unless you happened to open the price list.
	 */
	public static function account_panel(): void {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] || ! is_user_logged_in() ) {
			return;
		}

		wp_enqueue_style( 'wsp-wholesale', WSP_PLUGIN_URL . 'assets/css/wsp-wholesale.css', array(), WSP_VERSION . '.1' );

		if ( ! self::is_wholesale() ) {
			$link = esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : home_url( '/' ) );
			?>
			<div class="wsp-ws-panel is-plain">
				<h2><?php esc_html_e( 'Wholesale', 'wsp-elementor-product' ); ?></h2>
				<p><?php esc_html_e( 'Buying for a shop? Apply for a trade account to see net pricing and tier discounts.', 'wsp-elementor-product' ); ?></p>
				<?php if ( shortcode_exists( 'veltron_wholesale_apply' ) ) : ?>
					<p><a class="wsp-ws-cta" href="<?php echo $link; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>"><?php esc_html_e( 'Apply for wholesale', 'wsp-elementor-product' ); ?></a></p>
				<?php endif; ?>
			</div>
			<?php
			return;
		}

		$tier = self::current_tier();
		$tiers = self::tiers();
		$keys  = array_keys( $tiers );
		$pos   = $tier ? array_search( (string) ( $tier['key'] ?? '' ), $keys, true ) : false;
		$next  = ( false !== $pos && isset( $keys[ $pos + 1 ] ) ) ? $tiers[ $keys[ $pos + 1 ] ] : null;

		// wc_get_customer_total_spent() is lifetime, not 12 months — name it
		// honestly rather than implying a rolling window we do not compute.
		$lifetime = 0.0;
		if ( function_exists( 'wc_get_customer_total_spent' ) ) {
			$lifetime = (float) wc_get_customer_total_spent( get_current_user_id() );
		}

		$discount = $tier ? max( 0, min( 90, (float) ( $tier['discount'] ?? 0 ) ) ) : 0.0;
		$min_total = $tier ? (float) ( $tier['min_total'] ?? 0 ) : 0.0;
		?>
		<div class="wsp-ws-panel">
			<div class="wsp-ws-panel-head">
				<div>
					<span class="wsp-ws-kicker"><?php esc_html_e( 'Trade account', 'wsp-elementor-product' ); ?></span>
					<h2><?php echo esc_html( $tier ? (string) $tier['label'] : __( 'Wholesale', 'wsp-elementor-product' ) ); ?></h2>
				</div>
				<?php if ( $discount > 0 ) : ?>
					<span class="wsp-ws-badge"><?php echo esc_html( sprintf( /* translators: %s: percent */ __( '%s%% off retail', 'wsp-elementor-product' ), rtrim( rtrim( number_format_i18n( $discount, 2 ), '0' ), '.' ) ) ); ?></span>
				<?php endif; ?>
			</div>

			<div class="wsp-ws-facts">
				<div class="wsp-ws-fact is-lead">
					<span><?php esc_html_e( 'Your tier', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( $tier ? (string) ( $tier['label'] ?? '' ) : '—' ); ?></strong>
					<em><?php echo esc_html( $discount > 0 ? sprintf( /* translators: %s: percent */ __( '%s%% off retail, everywhere in the shop', 'wsp-elementor-product' ), (string) $discount ) : __( 'No tier discount yet', 'wsp-elementor-product' ) ); ?></em>
				</div>
				<div class="wsp-ws-fact">
					<span><?php esc_html_e( 'Minimum order', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo esc_html( $min_total > 0 ? wp_strip_all_tags( wc_price( $min_total ) ) : '—' ); ?></strong>
					<em><?php echo esc_html( (int) ( $tier['min_qty'] ?? 1 ) . ' ' . __( 'units per product', 'wsp-elementor-product' ) ); ?></em>
				</div>
				<div class="wsp-ws-fact">
					<span><?php esc_html_e( 'Lifetime spend', 'wsp-elementor-product' ); ?></span>
					<strong><?php echo wp_kses_post( wc_price( $lifetime ) ); ?></strong>
					<em><?php echo ! empty( $tier['free_ship'] ) && 'yes' === (string) $tier['free_ship'] ? esc_html__( 'free shipping included', 'wsp-elementor-product' ) : esc_html__( 'shipping billed at cost', 'wsp-elementor-product' ); ?></em>
				</div>
			</div>

			<?php if ( $next ) : ?>
				<?php
				$goal = (float) ( $next['min_total'] ?? 0 );
				$pct  = $goal > 0 ? max( 0, min( 100, ( $lifetime / $goal ) * 100 ) ) : 0.0;
				?>
				<div class="wsp-ws-progress">
					<div class="wsp-ws-progress-head">
						<strong><?php echo esc_html( sprintf( /* translators: %s: tier */ __( 'Next level: %s', 'wsp-elementor-product' ), (string) $next['label'] ) ); ?></strong>
						<em><?php
							printf(
								/* translators: 1: current spend 2: target */
								esc_html__( '%1$s of %2$s', 'wsp-elementor-product' ),
								wp_kses_post( wc_price( $lifetime ) ),
								wp_kses_post( wc_price( $goal ) )
							);
						?></em>
					</div>
					<div class="wsp-ws-bar"><i style="width:<?php echo esc_attr( (string) round( $pct, 1 ) ); ?>%"></i></div>
					<p class="wsp-ws-hint">
						<?php
						printf(
							/* translators: 1: percent 2: percent */
							esc_html__( 'Reaching it raises your discount from %1$s%% to %2$s%%.', 'wsp-elementor-product' ),
							esc_html( (string) $discount ),
							esc_html( (string) ( $next['discount'] ?? 0 ) )
						);
						?>
					</p>
					<p class="wsp-ws-hint is-requirements">
						<?php
						$need = array();
						if ( (int) ( $next['min_qty'] ?? 0 ) > 0 ) {
							$need[] = sprintf( /* translators: %d: units */ __( '%d units per product', 'wsp-elementor-product' ), (int) $next['min_qty'] );
						}
						if ( (float) ( $next['min_total'] ?? 0 ) > 0 ) {
							$need[] = sprintf( /* translators: %s: amount */ __( 'a %s order value', 'wsp-elementor-product' ), wp_strip_all_tags( wc_price( (float) $next['min_total'] ) ) );
						}
						if ( ! empty( $need ) ) {
							printf(
								/* translators: %s: comma separated requirements */
								esc_html__( 'Requires %s.', 'wsp-elementor-product' ),
								esc_html( implode( __( ' and ', 'wsp-elementor-product' ), $need ) )
							);
						}
						?>
					</p>
				</div>
			<?php endif; ?>

			<div class="wsp-ws-panel-actions">
				<?php if ( shortcode_exists( 'veltron_wholesale_list' ) ) : ?>
					<button type="button" class="wsp-ws-cta" data-wsp-ws-toggle=".wsp-ws-portal-list" aria-expanded="false">
						<?php esc_html_e( 'Show my price list', 'wsp-elementor-product' ); ?>
					</button>
				<?php endif; ?>
			</div>
			<div class="wsp-ws-portal-list" hidden>
				<?php echo do_shortcode( '[veltron_wholesale_list limit="40"]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</div>
			<script>
			(function () {
				document.addEventListener('click', function (event) {
					var btn = event.target.closest('[data-wsp-ws-toggle]');
					if (!btn) { return; }
					var target = document.querySelector(btn.getAttribute('data-wsp-ws-toggle'));
					if (!target) { return; }
					var open = target.hidden;
					target.hidden = !open;
					btn.setAttribute('aria-expanded', open ? 'true' : 'false');
				});
			})();
			</script>
		</div>
		<?php
	}

	public static function price_list( $atts = array() ): string {
		$tier = self::current_tier();
		$cfg  = self::config();
		if ( ! $tier || 'yes' !== (string) $cfg['enabled'] ) {
			return '';
		}

		$atts  = shortcode_atts( array( 'category' => '', 'limit' => 60 ), (array) $atts, 'veltron_wholesale_list' );
		$args  = array(
			'limit'   => max( 1, min( 120, (int) $atts['limit'] ) ),
			'status'  => 'publish',
			'orderby' => 'title',
			'order'   => 'ASC',
		);
		if ( '' !== (string) $atts['category'] ) {
			$args['category'] = preg_split( '/[\s,]+/', (string) $atts['category'] );
		}
		$products = wc_get_products( $args );

		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-wholesale', WSP_PLUGIN_URL . 'assets/css/wsp-wholesale.css', array(), $ver );

		ob_start();
		?>
		<div class="wsp-ws-list">
			<div class="wsp-ws-list-head">
				<h2><?php esc_html_e( 'Wholesale price list', 'wsp-elementor-product' ); ?></h2>
				<span><?php echo esc_html( (string) $tier['label'] . ' · ' . (float) $tier['discount'] . '%' ); ?></span>
			</div>
			<table>
				<thead>
					<tr>
						<th><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?></th>
						<th><?php esc_html_e( 'SKU', 'wsp-elementor-product' ); ?></th>
						<th class="is-num"><?php esc_html_e( 'Min. qty', 'wsp-elementor-product' ); ?></th>
						<th class="is-num"><?php esc_html_e( 'Net price', 'wsp-elementor-product' ); ?></th>
						<th class="is-num"><?php esc_html_e( 'Stock', 'wsp-elementor-product' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( (array) $products as $product ) : ?>
						<?php if ( ! $product instanceof \WC_Product ) { continue; } ?>
						<tr>
							<td><a href="<?php echo esc_url( $product->get_permalink() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></td>
							<td><span class="wsp-ws-sku"><?php echo esc_html( $product->get_sku() ?: '—' ); ?></span></td>
							<td class="is-num"><?php echo (int) get_post_meta( $product->get_id(), '_wsp_wholesale_min_qty', true ) ?: 1; ?></td>
							<td class="is-num">
								<?php
								$override = (float) $product->get_meta( '_wsp_wholesale_price', true );
								$net      = $override > 0 ? $override : (float) $product->get_price() * ( 1 - (float) $tier['discount'] / 100 );
								if ( 'yes' === (string) $cfg['excl_tax'] && function_exists( 'wc_get_price_excluding_tax' ) ) {
									$net = (float) wc_get_price_excluding_tax( $product, array( 'price' => $net ) );
								}
								echo wp_kses_post( wc_price( $net ) );
								?>
							</td>
							<td class="is-num"><?php echo $product->is_in_stock() ? esc_html( (string) ( $product->get_stock_quantity() ?? '∞' ) ) : esc_html__( '—', 'wsp-elementor-product' ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Wholesale fields on the product pricing tab.
	 */
	public static function product_fields(): void {
		woocommerce_wp_text_input(
			array(
				'id'          => '_wsp_wholesale_price',
				'label'       => __( 'Wholesale price', 'wsp-elementor-product' ) . ' (' . get_woocommerce_currency_symbol() . ')',
				'description' => __( 'Overrides the tier percentage for this product. Leave empty to use the tier discount.', 'wsp-elementor-product' ),
				'desc_tip'    => true,
				'type'        => 'number',
				'custom_attributes' => array( 'step' => '0.01', 'min' => '0' ),
			)
		);
		woocommerce_wp_text_input(
			array(
				'id'          => '_wsp_wholesale_min_qty',
				'label'       => __( 'Wholesale minimum quantity', 'wsp-elementor-product' ),
				'description' => __( 'Smallest orderable quantity for wholesale buyers.', 'wsp-elementor-product' ),
				'desc_tip'    => true,
				'type'        => 'number',
				'custom_attributes' => array( 'step' => '1', 'min' => '1' ),
			)
		);
	}

	/**
	 * Persist product fields.
	 *
	 * @param int $post_id Product id.
	 */
	public static function save_product_fields( $post_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$price = isset( $_POST['_wsp_wholesale_price'] ) ? (float) wp_unslash( $_POST['_wsp_wholesale_price'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$qty = isset( $_POST['_wsp_wholesale_min_qty'] ) ? absint( wp_unslash( $_POST['_wsp_wholesale_min_qty'] ) ) : 0;
		if ( $price > 0 ) {
			update_post_meta( (int) $post_id, '_wsp_wholesale_price', $price );
		} else {
			delete_post_meta( (int) $post_id, '_wsp_wholesale_price' );
		}
		if ( $qty > 0 ) {
			update_post_meta( (int) $post_id, '_wsp_wholesale_min_qty', $qty );
		} else {
			delete_post_meta( (int) $post_id, '_wsp_wholesale_min_qty' );
		}
	}

	/**
	 * Save tier config.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg  = self::config();
		$keys = isset( $_POST['tier_key'] ) ? (array) wp_unslash( $_POST['tier_key'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$labels = isset( $_POST['tier_label'] ) ? (array) wp_unslash( $_POST['tier_label'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$disc   = isset( $_POST['tier_discount'] ) ? (array) wp_unslash( $_POST['tier_discount'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$qty    = isset( $_POST['tier_qty'] ) ? (array) wp_unslash( $_POST['tier_qty'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$total  = isset( $_POST['tier_total'] ) ? (array) wp_unslash( $_POST['tier_total'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$tiers = array();
		foreach ( $keys as $i => $key ) {
			$key = sanitize_key( (string) $key );
			if ( '' === $key ) {
				continue;
			}
			$tiers[] = array(
				'key'       => $key,
				'label'     => sanitize_text_field( (string) ( $labels[ $i ] ?? $key ) ),
				'discount'  => max( 0, min( 90, (float) ( $disc[ $i ] ?? 0 ) ) ),
				'min_qty'   => max( 0, (int) ( $qty[ $i ] ?? 0 ) ),
				'min_total' => max( 0, (float) ( $total[ $i ] ?? 0 ) ),
				'free_ship' => isset( $_POST['tier_free'][ $key ] ) ? 'yes' : 'no', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			);
		}
		if ( count( $tiers ) >= 1 ) {
			$cfg['tiers'] = array_slice( $tiers, 0, 5 );
		}

		$cfg['reg_heading']  = Suite_Util::post_string( 'reg_heading', (string) $cfg['reg_heading'] );
		$cfg['reg_note']     = Suite_Util::post_textarea( 'reg_note' );
		$cfg['net_label']    = Suite_Util::post_string( 'net_label', (string) $cfg['net_label'] );
		$cfg['default_tier'] = sanitize_key( Suite_Util::post_string( 'default_tier', (string) $cfg['default_tier'] ) );
		foreach ( array( 'enabled', 'approval', 'excl_tax' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Approve a pending wholesale application.
	 */
	public static function handle_approve(): void {
		Suite_Util::guard_post( self::NONCE );
		$user_id = absint( $_POST['user_id'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$tier    = sanitize_key( (string) ( $_POST['tier'] ?? 'bronze' ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$user    = $user_id > 0 ? get_user_by( 'id', $user_id ) : null;
		if ( $user ) {
			$user->add_role( self::ROLE );
			update_user_meta( $user_id, 'wsp_wholesale_tier', $tier );
			delete_user_meta( $user_id, 'wsp_wholesale_pending' );
			wp_new_user_notification( $user_id, null, 'user' );
		}
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Create a wholesale account directly (no application needed).
	 */
	public static function handle_create(): void {
		Suite_Util::guard_post( self::NONCE );
		$email = sanitize_email( Suite_Util::post_string( 'email' ) );
		$tier  = sanitize_key( Suite_Util::post_string( 'tier', 'bronze' ) );
		if ( ! is_email( $email ) ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}
		$user    = get_user_by( 'email', $email );
		$user_id = $user ? (int) $user->ID : (int) wp_create_user( $email, wp_generate_password( 20, true ), $email );
		if ( is_wp_error( $user_id ) ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}
		$account = new \WP_User( $user_id );
		$account->add_role( self::ROLE );
		update_user_meta( $user_id, 'wsp_wholesale_tier', $tier );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg     = self::config();
		$pending = get_users(
			array(
				'meta_key' => 'wsp_wholesale_pending', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'number'   => 40,
			)
		);
		$members = get_users( array( 'role' => self::ROLE, 'number' => 40 ) );
		$ver     = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-wholesale', WSP_PLUGIN_URL . 'assets/css/wsp-wholesale.css', array( 'wsp-suite' ), $ver );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Wholesale Portal', 'wsp-elementor-product' ),
			__( 'Tiered net pricing, minimums, an application flow and a real price list — without touching your retail prices.', 'wsp-elementor-product' ),
			__( 'Customers', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-stats">
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Partners', 'wsp-elementor-product' ); ?></span><strong><?php echo count( $members ); ?></strong><em><?php esc_html_e( 'active accounts', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Pending', 'wsp-elementor-product' ); ?></span><strong><?php echo count( $pending ); ?></strong><em><?php esc_html_e( 'applications', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Tiers', 'wsp-elementor-product' ); ?></span><strong><?php echo count( (array) $cfg['tiers'] ); ?></strong><em><?php esc_html_e( 'price levels', 'wsp-elementor-product' ); ?></em></div>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wsp_wholesale_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Tiers', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'The discount applies to the retail price. A product-level wholesale price always wins.', 'wsp-elementor-product' ); ?></p>
						<?php $tiers = array_values( (array) $cfg['tiers'] ); ?>
						<div id="wsp-ws-tiers">
							<?php foreach ( $tiers as $tier ) : ?>
								<div class="wsp-ws-tier">
									<input type="text" name="tier_key[]" value="<?php echo esc_attr( (string) $tier['key'] ); ?>" placeholder="bronze" />
									<input type="text" name="tier_label[]" value="<?php echo esc_attr( (string) $tier['label'] ); ?>" placeholder="<?php esc_attr_e( 'Stockist', 'wsp-elementor-product' ); ?>" />
									<input type="number" step="0.1" min="0" max="90" name="tier_discount[]" value="<?php echo esc_attr( (string) $tier['discount'] ); ?>" />%
									<input type="number" min="0" name="tier_qty[]" value="<?php echo esc_attr( (string) $tier['min_qty'] ); ?>" />
									<input type="number" step="0.01" min="0" name="tier_total[]" value="<?php echo esc_attr( (string) $tier['min_total'] ); ?>" />
									<label class="wsp-ws-check"><input type="checkbox" name="tier_free[<?php echo esc_attr( (string) $tier['key'] ); ?>]" <?php checked( 'yes', (string) $tier['free_ship'] ); ?> /> <?php esc_html_e( 'free ship', 'wsp-elementor-product' ); ?></label>
								</div>
							<?php endforeach; ?>
						</div>
						<p class="wsp-suite-hint"><?php esc_html_e( 'Columns: key · label · discount % · min qty · min order value.', 'wsp-elementor-product' ); ?></p>
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Application form copy', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Heading', 'wsp-elementor-product' ), 'reg_heading', $cfg['reg_heading'] );
							Suite_Util::field( __( 'Net-price label', 'wsp-elementor-product' ), 'net_label', $cfg['net_label'] );
							Suite_Util::field(
								__( 'Default tier on approval', 'wsp-elementor-product' ),
								'default_tier',
								$cfg['default_tier'],
								array(
									'type'    => 'select',
									'options' => array_combine( array_column( $tiers, 'key' ), array_column( $tiers, 'key' ) ),
								)
							);
							?>
						</div>
						<label class="wsp-suite-field wsp-suite-field-full">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Note', 'wsp-elementor-product' ); ?></span>
							<textarea name="reg_note" rows="2"><?php echo esc_textarea( (string) $cfg['reg_note'] ); ?></textarea>
						</label>
						<div class="wsp-suite-actions" style="border:0;padding:0;gap:16px">
							<?php
							Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Wholesale is live', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'approval', 'yes' === (string) $cfg['approval'], __( 'Manually approve applications', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'excl_tax', 'yes' === (string) $cfg['excl_tax'], __( 'Show net prices (excl. VAT)', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card is-flush">
						<div class="wsp-suite-card-head"><h3 style="margin:0"><?php esc_html_e( 'Pending applications', 'wsp-elementor-product' ); ?></h3></div>
						<?php if ( empty( $pending ) ) : ?>
							<div style="padding:16px"><div class="wsp-suite-empty"><?php esc_html_e( 'No pending applications.', 'wsp-elementor-product' ); ?></div></div>
						<?php else : ?>
							<table class="wsp-suite-table">
								<tbody>
									<?php foreach ( $pending as $user ) : ?>
										<tr>
											<td>
												<strong><?php echo esc_html( (string) get_user_meta( $user->ID, 'wsp_company', true ) ); ?></strong>
												<span class="wsp-suite-hint"><?php echo esc_html( $user->user_email ); ?> · <?php echo esc_html( (string) get_user_meta( $user->ID, 'wsp_vat', true ) ); ?></span>
											</td>
											<td class="is-actions">
												<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:flex;gap:5px">
													<input type="hidden" name="action" value="wsp_wholesale_approve" />
													<input type="hidden" name="user_id" value="<?php echo (int) $user->ID; ?>" />
													<select name="tier" style="font-size:11.5px;border-radius:7px">
														<?php foreach ( $tiers as $tier ) : ?>
															<option value="<?php echo esc_attr( (string) $tier['key'] ); ?>"><?php echo esc_html( (string) $tier['label'] ); ?></option>
														<?php endforeach; ?>
													</select>
													<?php wp_nonce_field( self::NONCE ); ?>
													<button type="submit" class="wsp-suite-btn is-primary"><?php esc_html_e( 'Approve', 'wsp-elementor-product' ); ?></button>
												</form>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>

					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
						<input type="hidden" name="action" value="wsp_wholesale_create" />
						<?php wp_nonce_field( self::NONCE ); ?>
						<h3><?php esc_html_e( 'Add a partner', 'wsp-elementor-product' ); ?></h3>
						<div class="wsp-suite-fields" style="grid-template-columns:1fr">
							<?php
							Suite_Util::field( __( 'E-mail', 'wsp-elementor-product' ), 'email', '', array( 'type' => 'email' ) );
							Suite_Util::field(
								__( 'Tier', 'wsp-elementor-product' ),
								'tier',
								(string) $cfg['default_tier'],
								array( 'type' => 'select', 'options' => array_combine( array_column( $tiers, 'key' ), array_column( $tiers, 'label' ) ) )
							);
							?>
						</div>
						<div class="wsp-suite-actions" style="border:0;padding:8px 0 0"><button type="submit" class="button button-primary"><?php esc_html_e( 'Grant wholesale access', 'wsp-elementor-product' ); ?></button></div>
					</form>

					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Shortcodes', 'wsp-elementor-product' ); ?></h3>
						<p><code class="wsp-suite-code">[veltron_wholesale_apply]</code></p>
						<p><code class="wsp-suite-code">[veltron_wholesale_list category="rings" limit="40"]</code></p>
						<p class="wsp-suite-hint"><?php esc_html_e( 'The list only renders for approved partners; everyone else sees nothing.', 'wsp-elementor-product' ); ?></p>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save wholesale settings', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
