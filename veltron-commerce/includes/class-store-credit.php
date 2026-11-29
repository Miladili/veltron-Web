<?php
/**
 * Store credit wallet (D1).
 *
 * A real double-entry ledger: every credit/debit row is immutable and the
 * balance is the sum, so refunds, returns and goodwill can be audited. Credit is
 * spendable at checkout as a WooCommerce coupon-like fee (negative fee) that is
 * applied automatically when the customer opts in, and can be issued by refunds,
 * loyalty conversions, flows and inbound webhooks.
 *
 * Table: {prefix}wsp_credit_ledger
 *   id, customer_key (email hash), email, amount (±), reason, reference, admin_id,
 *   balance_after, created_at
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Store_Credit {

	const MENU_SLUG = 'wsp-store-credit';
	const OPTION    = 'wsp_credit_config';
	const NONCE     = 'wsp_credit_nonce';
	const DB_OPTION = 'wsp_credit_db';
	const DB_VER    = '1.0.0';
	const SESSION   = 'wsp_credit_use';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 46 );
		add_action( 'init', array( __CLASS__, 'maybe_install' ), 4 );
		add_shortcode( 'veltron_store_credit', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wsp_store_credit', array( __CLASS__, 'shortcode' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_wsp_credit_adjust', array( __CLASS__, 'handle_adjust' ) );
			add_action( 'admin_post_wsp_credit_save', array( __CLASS__, 'handle_save' ) );
			return;
		}

		add_action( 'woocommerce_cart_totals_before_order_total', array( __CLASS__, 'render_cart_toggle' ) );
		add_action( 'woocommerce_review_order_before_order_total', array( __CLASS__, 'render_cart_toggle' ) );
		add_action( 'woocommerce_cart_calculate_fees', array( __CLASS__, 'apply_credit' ), 30 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'spend_on_order' ), 30, 1 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'credit_refund' ), 30, 1 );
		add_action( 'woocommerce_order_status_cancelled', array( __CLASS__, 'credit_refund' ), 30, 1 );
		add_action( 'wp_ajax_wsp_credit_toggle', array( __CLASS__, 'ajax_toggle' ) );
		add_action( 'wp_ajax_nopriv_wsp_credit_toggle', array( __CLASS__, 'ajax_toggle' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'account_menu' ), 20 );
		add_action( 'woocommerce_account_wsp-credit_endpoint', array( __CLASS__, 'account_page' ) );
		add_action( 'init', array( __CLASS__, 'add_endpoint' ) );

		// Self-service top-up: form → real order → gateway → wallet credited once.
		add_action( 'admin_post_wsp_credit_topup', array( __CLASS__, 'handle_topup' ) );
		add_action( 'admin_post_nopriv_wsp_credit_topup', array( __CLASS__, 'handle_topup' ) );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'fulfil_topup' ), 12, 1 );
		add_action( 'woocommerce_order_status_processing', array( __CLASS__, 'fulfil_topup' ), 12, 1 );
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
			/* translators: %s: store credit balance */
			__( 'Store Credit Wallet', 'wsp-elementor-product' ),
			__( 'Store Credit', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Ledger table name.
	 */
	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_credit_ledger';
	}

	/**
	 * Create the ledger table once.
	 */
	public static function maybe_install(): void {
		if ( self::DB_VER === get_option( self::DB_OPTION ) ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta(
			'CREATE TABLE ' . self::table() . " (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				customer_key varchar(64) NOT NULL,
				email varchar(190) NOT NULL,
				amount decimal(14,2) NOT NULL DEFAULT 0,
				reason varchar(190) NOT NULL DEFAULT '',
				reference varchar(64) NOT NULL DEFAULT '',
				admin_id bigint(20) unsigned NOT NULL DEFAULT 0,
				balance_after decimal(14,2) NOT NULL DEFAULT 0,
				created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
				PRIMARY KEY  (id),
				KEY customer_key (customer_key),
				KEY email (email)
			) {$charset};"
		);
		update_option( self::DB_OPTION, self::DB_VER, false );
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
				'enabled'        => 'yes',
				'refund_credit'  => 'yes',
				'refund_percent' => 100,
				'min_spend'      => 0,
				'max_percent'    => 100,
				'expiry_days'    => 0,
				'redeem_label'   => __( 'Use store credit', 'wsp-elementor-product' ),
				// Self-service top-up.
				'topup'          => 'yes',
				'topup_min'      => 10,
				'topup_max'      => 500,
				'topup_presets'  => '25,50,100,200',
			)
		);
	}

	/**
	 * Email → stable customer key.
	 *
	 * @param string $email Email.
	 */
	public static function customer_key( string $email ): string {
		return substr( hash_hmac( 'sha256', strtolower( trim( $email ) ), wp_salt( 'auth' ) ), 0, 64 );
	}

	/**
	 * Current balance for an e-mail.
	 *
	 * @param string $email Email.
	 */
	public static function balance( string $email ): float {
		if ( ! is_email( $email ) ) {
			return 0.0;
		}
		global $wpdb;
		$sum = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( 'SELECT SUM(amount) FROM ' . self::table() . ' WHERE customer_key = %s', self::customer_key( $email ) )
		);
		return max( 0.0, (float) $sum );
	}

	/**
	 * Ledger rows for an e-mail.
	 *
	 * @param string $email Email.
	 * @param int    $limit Rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function history( string $email, int $limit = 40 ): array {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT * FROM ' . self::table() . ' WHERE customer_key = %s ORDER BY id DESC LIMIT %d',
				self::customer_key( $email ),
				max( 1, min( 200, $limit ) )
			),
			ARRAY_A
		);
		return (array) $rows;
	}

	/**
	 * Mutate the balance atomically and record who did it.
	 *
	 * @param string $email     Customer e-mail.
	 * @param float  $amount    Positive to credit, negative to debit.
	 * @param string $reason    Human-readable reason.
	 * @param string $reference Order id, coupon or external id.
	 * @return array<string, mixed>
	 */
	public static function adjust( string $email, float $amount, string $reason, string $reference = '' ): array {
		if ( ! is_email( $email ) ) {
			return array( 'ok' => false, 'reason' => 'invalid_email' );
		}
		$amount = round( $amount, wc_get_price_decimals() );
		if ( 0.0 === $amount ) {
			return array( 'ok' => false, 'reason' => 'zero' );
		}
		if ( $amount < 0 ) {
			$available = self::balance( $email );
			if ( $available + $amount < 0 ) {
				return array( 'ok' => false, 'reason' => 'insufficient', 'balance' => $available );
			}
		}

		global $wpdb;
		$balance = self::balance( $email ) + $amount;
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'customer_key'  => self::customer_key( $email ),
				'email'         => substr( $email, 0, 190 ),
				'amount'        => $amount,
				'reason'        => substr( sanitize_text_field( $reason ), 0, 190 ),
				'reference'     => substr( sanitize_text_field( $reference ), 0, 64 ),
				'admin_id'      => get_current_user_id(),
				'balance_after' => $balance,
				'created_at'    => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%f', '%s', '%s', '%d', '%f', '%s' )
		);

		$user = get_user_by( 'email', $email );
		if ( $user ) {
			update_user_meta( (int) $user->ID, 'wsp_credit_balance', $balance );
		}

		Suite_Util::track(
			$amount > 0 ? 'credit_issued' : 'credit_spent',
			array( 'amount' => abs( $amount ), 'reason' => $reason, 'balance' => $balance ),
			(int) ( $reference ?: 0 )
		);

		do_action( 'wsp_store_credit_adjusted', $email, $amount, $balance, $reason, $reference );

		return array( 'ok' => true, 'balance' => $balance );
	}

	/**
	 * Convenience: credit an e-mail.
	 *
	 * @param string $email  Email.
	 * @param float  $amount Amount.
	 * @param string $reason Reason.
	 */
	public static function credit( string $email, float $amount, string $reason = '' ): array {
		return self::adjust( $email, abs( $amount ), '' !== $reason ? $reason : __( 'Store credit', 'wsp-elementor-product' ) );
	}

	/**
	 * Convenience: debit an e-mail.
	 *
	 * @param string $email  Email.
	 * @param float  $amount Amount.
	 * @param string $reason Reason.
	 * @param string $reference Reference.
	 */
	public static function debit( string $email, float $amount, string $reason = '', string $reference = '' ): array {
		return self::adjust( $email, -abs( $amount ), '' !== $reason ? $reason : __( 'Credit redeemed', 'wsp-elementor-product' ), $reference );
	}

	/* ---------------------------------------------------------------------
	 * Checkout integration
	 * ------------------------------------------------------------------ */

	/**
	 * Customer e-mail for the current session.
	 */
	private static function current_email(): string {
		if ( ! function_exists( 'WC' ) || ! WC()->customer ) {
			return '';
		}
		$email = (string) WC()->customer->get_billing_email();
		if ( '' === $email && is_user_logged_in() ) {
			$email = (string) wp_get_current_user()->user_email;
		}
		return $email;
	}

	/**
	 * Checkbox to use the wallet on cart / checkout totals.
	 */
	public static function render_cart_toggle(): void {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return;
		}
		$email = self::current_email();
		$bal   = self::balance( $email );
		if ( $bal <= 0 ) {
			return;
		}
		$on = function_exists( 'WC' ) && WC()->session ? (bool) WC()->session->get( self::SESSION ) : false;
		?>
		<tr class="wsp-credit-row">
			<th><?php echo esc_html( (string) $cfg['redeem_label'] ); ?></th>
			<td>
				<label class="wsp-credit-toggle">
					<input type="checkbox" id="wsp-credit-use" <?php checked( $on ); ?> data-nonce="<?php echo esc_attr( wp_create_nonce( 'wsp_ajax_nonce' ) ); ?>" />
					<span><?php echo wp_kses_post( sprintf( /* translators: %s: balance */ __( 'Apply %s from your wallet', 'wsp-elementor-product' ), wc_price( $bal ) ) ); ?></span>
				</label>
			</td>
		</tr>
		<?php
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-store-credit', WSP_PLUGIN_URL . 'assets/css/wsp-store-credit.css', array(), $ver );
		wp_enqueue_script( 'wsp-store-credit', WSP_PLUGIN_URL . 'assets/js/wsp-store-credit.js', array( 'jquery' ), $ver, true );
		wp_localize_script(
			'wsp-store-credit',
			'WSPCredit',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'wsp_ajax_nonce' ),
				'action'  => 'wsp_credit_toggle',
			)
		);
	}

	/**
	 * AJAX: flip the "use credit" flag and refresh totals.
	 */
	public static function ajax_toggle(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		if ( function_exists( 'WC' ) && WC()->session ) {
			$on = ! empty( $_POST['on'] );
			WC()->session->set( self::SESSION, $on );
			WC()->cart->calculate_totals();
		}
		wp_send_json_success( array( 'on' => ! empty( $_POST['on'] ) ) );
	}

	/**
	 * Apply the wallet as a fee (capped by the cart total and config max %).
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function apply_credit( $cart ): void {
		if ( ! $cart instanceof \WC_Cart || is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] || ! WC()->session || ! WC()->session->get( self::SESSION ) ) {
			return;
		}
		$email = self::current_email();
		$bal   = self::balance( $email );
		if ( $bal <= 0 ) {
			return;
		}
		$subtotal = (float) $cart->get_subtotal();
		if ( $subtotal < (float) $cfg['min_spend'] ) {
			return;
		}
		$cap  = $subtotal * min( 100, max( 1, (float) $cfg['max_percent'] ) ) / 100;
		$use  = min( $bal, $cap, (float) $cart->get_total( 'edit' ) );
		if ( $use <= 0 ) {
			return;
		}
		$cart->add_fee( __( 'Store credit', 'wsp-elementor-product' ), -$use, false );
		WC()->session->set( 'wsp_credit_applied', $use );
	}

	/**
	 * Debit the wallet after a successful checkout.
	 *
	 * @param int $order_id Order id.
	 */
	public static function spend_on_order( $order_id ): void {
		$applied = WC()->session ? (float) WC()->session->get( 'wsp_credit_applied' ) : 0.0;
		if ( $applied <= 0 ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		self::debit( (string) $order->get_billing_email(), $applied, __( 'Redeemed at checkout', 'wsp-elementor-product' ), 'order:' . $order_id );
		$order->update_meta_data( '_wsp_credit_used', $applied );
		$order->save();
		WC()->session->set( self::SESSION, false );
		WC()->session->set( 'wsp_credit_applied', 0 );
	}

	/**
	 * Refunds are converted into store credit at the configured percentage.
	 *
	 * @param int $order_id Order id.
	 */
	public static function credit_refund( $order_id ): void {
		$cfg   = self::config();
		$order = wc_get_order( $order_id );
		if ( ! $order || 'yes' !== (string) $cfg['refund_credit'] ) {
			return;
		}
		if ( $order->get_meta( '_wsp_refund_credited', true ) ) {
			return;
		}
		// A top-up that is cancelled or refunded reverses the payment. Paying it
		// out as refund credit as well would hand back the money twice.
		if ( $order->get_meta( '_wsp_topup_amount', true ) ) {
			return;
		}
		$percent = max( 0, min( 100, (float) $cfg['refund_percent'] ) );
		$amount  = round( (float) $order->get_total() * $percent / 100, wc_get_price_decimals() );
		if ( $amount <= 0 ) {
			return;
		}
		self::credit(
			(string) $order->get_billing_email(),
			$amount,
			sprintf( /* translators: 1: percent 2: order */ __( '%1$s%% refund credit for order %2$s', 'wsp-elementor-product' ), (string) $percent, $order->get_order_number() )
		);
		$order->update_meta_data( '_wsp_refund_credited', $amount );
		$order->save();
	}

	/* ---------------------------------------------------------------------
	 * Customer-facing wallet
	 * ------------------------------------------------------------------ */

	/**
	 * Submit a top-up: create a real order and send the shopper to checkout.
	 *
	 * Top-ups must go through the payment gateway, not a bespoke form — that
	 * way the money actually moves, the shop keeps one set of tax and gateway
	 * settings, and a failed payment cannot leave a phantom balance behind.
	 *
	 * Flow: form → hidden product line in the cart → normal WooCommerce
	 * checkout → `woocommerce_order_status_completed/processing` credits the
	 * wallet exactly once (guarded by order meta).
	 *
	 * @return void
	 */
	public static function handle_topup(): void {
		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wc_get_page_permalink( 'myaccount' ) );
			exit;
		}
		check_admin_referer( 'wsp_credit_topup' );

		$amount = isset( $_POST['wsp_topup_amount'] ) ? (float) wc_format_decimal( wp_unslash( (string) $_POST['wsp_topup_amount'] ) ) : 0.0;
		$cfg    = self::config();
		$min    = (float) ( $cfg['topup_min'] ?? 10 );
		$max    = (float) ( $cfg['topup_max'] ?? 500 );

		// The endpoint is registered as `wsp-credit` in add_endpoint(). Using a
		// guessed slug here sent the customer to a 404 after a failed top-up.
		$redirect = wc_get_account_endpoint_url( 'wsp-credit' );
		if ( $amount < $min || $amount > $max ) {
			wc_add_notice(
				sprintf(
					/* translators: 1: min 2: max */
					__( 'Enter an amount between %1$s and %2$s.', 'wsp-elementor-product' ),
					wp_strip_all_tags( wc_price( $min ) ),
					wp_strip_all_tags( wc_price( $max ) )
				),
				'error'
			);
			wp_safe_redirect( $redirect );
			exit;
		}

		wc_clear_notices();

		// No cart involved: the order is built directly and paid on the order-pay
		// screen. Emptying the cart here would silently destroy whatever the
		// shopper was already buying.
		$order = wc_create_order( array( 'customer_id' => get_current_user_id() ) );
		if ( is_wp_error( $order ) ) {
			wc_add_notice( __( 'Could not start the top-up. Please try again.', 'wsp-elementor-product' ), 'error' );
			wp_safe_redirect( $redirect );
			exit;
		}
		$fee = new \WC_Order_Item_Fee();
		$fee->set_name( __( 'Store credit top-up', 'wsp-elementor-product' ) );
		$fee->set_amount( $amount );
		$fee->set_total( $amount );
		$order->add_item( $fee );
		$order->set_created_via( 'veltron-topup' );
		// The wallet is keyed on email, so the order must always carry one —
		// a gateway-paid order with a blank billing email would credit nobody.
		if ( '' === (string) $order->get_billing_email() ) {
			$order->set_billing_email( (string) wp_get_current_user()->user_email );
			$order->set_billing_first_name( (string) wp_get_current_user()->first_name );
			$order->set_billing_last_name( (string) wp_get_current_user()->last_name );
		}
		$order->update_meta_data( '_wsp_topup_amount', $amount );
		$order->calculate_totals();
		$order->save();

		wp_safe_redirect( $order->get_checkout_payment_url( true ) );
		exit;
	}

	/**
	 * Credit the wallet once the top-up order is paid.
	 *
	 * @param int $order_id Order id.
	 * @return void
	 */
	public static function fulfil_topup( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$amount = (float) $order->get_meta( '_wsp_topup_amount', true );
		if ( $amount <= 0 || $order->get_meta( '_wsp_topup_done', true ) ) {
			return;
		}
		$email = (string) $order->get_billing_email();
		if ( '' === $email ) {
			return;
		}
		self::credit(
			$email,
			$amount,
			sprintf( /* translators: %s: order number */
				__( 'Wallet top-up — order %s', 'wsp-elementor-product' ),
				$order->get_order_number()
			),
			'topup:' . $order_id
		);
		$order->update_meta_data( '_wsp_topup_done', gmdate( 'c' ) );
		$order->save();
	}

	/**
	 * Register the My Account endpoint.
	 */
	public static function add_endpoint(): void {
		add_rewrite_endpoint( 'wsp-credit', EP_ROOT | EP_PAGES );
	}

	/**
	 * Add the wallet tab to My Account.
	 *
	 * @param array<string, string> $items Menu items.
	 * @return array<string, string>
	 */
	public static function account_menu( $items ) {
		$items['wsp-credit'] = __( 'Store credit', 'wsp-elementor-product' );
		return $items;
	}

	/**
	 * Wallet page in My Account.
	 */
	public static function account_page(): void {
		$email = is_user_logged_in() ? (string) wp_get_current_user()->user_email : '';
		$bal   = self::balance( $email );
		$rows  = self::history( $email, 25 );
		$cfg   = self::config();
		$presets = array_filter( array_map( 'floatval', explode( ',', (string) ( $cfg['topup_presets'] ?? '' ) ) ) );
		wp_enqueue_style( 'wsp-store-credit', WSP_PLUGIN_URL . 'assets/css/wsp-store-credit.css', array(), WSP_VERSION . '.1' );
		?>
		<div class="wsp-wallet" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<div class="wsp-wallet-card">
				<span class="wsp-wallet-label"><?php esc_html_e( 'Available balance', 'wsp-elementor-product' ); ?></span>
				<strong class="wsp-wallet-amount"><?php echo wp_kses_post( wc_price( $bal ) ); ?></strong>
				<p class="wsp-wallet-note"><?php esc_html_e( 'Spend it at checkout, one click, on any order.', 'wsp-elementor-product' ); ?></p>
				<a class="wsp-wallet-shop" href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ) ); ?>"><?php esc_html_e( 'Start shopping', 'wsp-elementor-product' ); ?> &rarr;</a>
			</div>

			<?php if ( 'yes' === (string) ( $cfg['topup'] ?? 'yes' ) ) : ?>
				<div class="wsp-wallet-topup">
					<h3><?php esc_html_e( 'Add money', 'wsp-elementor-product' ); ?></h3>
					<p class="wsp-wallet-hint">
						<?php
						printf(
							/* translators: 1: min 2: max */
							esc_html__( 'Top up between %1$s and %2$s. Your balance is added the moment the payment clears.', 'wsp-elementor-product' ),
							wp_kses_post( wc_price( (float) ( $cfg['topup_min'] ?? 10 ) ) ),
							wp_kses_post( wc_price( (float) ( $cfg['topup_max'] ?? 500 ) ) )
						);
						?>
					</p>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-wallet-form">
						<input type="hidden" name="action" value="wsp_credit_topup" />
						<?php wp_nonce_field( 'wsp_credit_topup' ); ?>
						<?php if ( ! empty( $presets ) ) : ?>
							<div class="wsp-wallet-presets">
								<?php foreach ( $presets as $preset ) : ?>
									<button type="button" class="wsp-wallet-preset" data-amount="<?php echo esc_attr( (string) $preset ); ?>">
										<?php echo wp_kses_post( wc_price( (float) $preset ) ); ?>
									</button>
								<?php endforeach; ?>
							</div>
						<?php endif; ?>
						<label class="wsp-wallet-field">
							<span><?php esc_html_e( 'Amount', 'wsp-elementor-product' ); ?></span>
							<input type="number" name="wsp_topup_amount" min="<?php echo esc_attr( (string) ( $cfg['topup_min'] ?? 10 ) ); ?>"
								max="<?php echo esc_attr( (string) ( $cfg['topup_max'] ?? 500 ) ); ?>" step="0.01"
								value="<?php echo esc_attr( (string) ( $cfg['topup_min'] ?? 10 ) ); ?>" required />
						</label>
						<button type="submit" class="wsp-wallet-submit"><?php esc_html_e( 'Continue to payment', 'wsp-elementor-product' ); ?></button>
					</form>
				</div>
			<?php endif; ?>

			<div class="wsp-wallet-history">
				<h3><?php esc_html_e( 'Activity', 'wsp-elementor-product' ); ?></h3>
				<?php if ( empty( $rows ) ) : ?>
					<p class="wsp-wallet-empty"><?php esc_html_e( 'No credit yet. Refunds, top-ups and loyalty rewards will appear here.', 'wsp-elementor-product' ); ?></p>
				<?php else : ?>
					<table class="wsp-wallet-table">
						<thead><tr>
							<th><?php esc_html_e( 'Date', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Reason', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Amount', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Balance', 'wsp-elementor-product' ); ?></th>
						</tr></thead>
						<tbody>
							<?php foreach ( $rows as $row ) : ?>
								<tr>
									<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( (string) $row['created_at'] . ' UTC' ) ) ); ?></td>
									<td><?php echo esc_html( (string) $row['reason'] ); ?></td>
									<td class="<?php echo (float) $row['amount'] < 0 ? 'is-out' : 'is-in'; ?>"><?php echo wp_kses_post( wc_price( (float) $row['amount'] ) ); ?></td>
									<td><?php echo wp_kses_post( wc_price( (float) $row['balance_after'] ) ); ?></td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>
		</div>
		<script>
		(function () {
			var presets = document.querySelectorAll('.wsp-wallet-preset');
			var input = document.querySelector('.wsp-wallet-form input[name="wsp_topup_amount"]');
			if (!input) { return; }
			Array.prototype.forEach.call(presets, function (btn) {
				btn.addEventListener('click', function () {
					input.value = btn.getAttribute('data-amount');
					Array.prototype.forEach.call(presets, function (b) { b.classList.remove('is-active'); });
					btn.classList.add('is-active');
					input.focus();
				});
			});
		})();
		</script>
		<?php
	}

	/**
	 * Shortcode: a self-contained wallet card.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts( array( 'title' => __( 'Your credit', 'wsp-elementor-product' ) ), (array) $atts, 'veltron_store_credit' );
		$email = is_user_logged_in() ? (string) wp_get_current_user()->user_email : '';
		$bal   = self::balance( $email );
		$ver   = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-store-credit', WSP_PLUGIN_URL . 'assets/css/wsp-store-credit.css', array(), $ver );

		ob_start();
		?>
		<div class="wsp-wallet">
			<span class="wsp-wallet-kicker"><?php echo esc_html( (string) $atts['title'] ); ?></span>
			<strong class="wsp-wallet-amount"><?php echo wp_kses_post( wc_price( $bal ) ); ?></strong>
			<p class="wsp-wallet-note"><?php esc_html_e( 'Applied automatically when you tick “use store credit” at checkout.', 'wsp-elementor-product' ); ?></p>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Manual credit adjustment.
	 */
	public static function handle_adjust(): void {
		Suite_Util::guard_post( self::NONCE );
		$email  = sanitize_email( Suite_Util::post_string( 'email' ) );
		$amount = (float) ( $_POST['amount'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$reason = Suite_Util::post_string( 'reason', __( 'Manual adjustment', 'wsp-elementor-product' ) );
		if ( ! is_email( $email ) || 0.0 === $amount ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}
		$result = self::adjust( $email, $amount, $reason );
		Suite_Util::redirect( self::MENU_SLUG, $result['ok'] ? 'saved' : 'error' );
	}

	/**
	 * Save config.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		$cfg['refund_percent'] = max( 0, min( 100, (float) ( $_POST['refund_percent'] ?? 100 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['min_spend']      = max( 0, (float) ( $_POST['min_spend'] ?? 0 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['max_percent']    = max( 1, min( 100, (float) ( $_POST['max_percent'] ?? 100 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['redeem_label']   = Suite_Util::post_string( 'redeem_label', (string) $cfg['redeem_label'] );
		$cfg['enabled']        = empty( $_POST['enabled'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['refund_credit']  = empty( $_POST['refund_credit'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['topup']          = empty( $_POST['topup'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['topup_min']      = max( 1, (float) ( $_POST['topup_min'] ?? 10 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['topup_max']      = max( (float) $cfg['topup_min'] + 1, (float) ( $_POST['topup_max'] ?? 500 ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['topup_presets']  = Suite_Util::post_string( 'topup_presets', (string) ( $cfg['topup_presets'] ?? '25,50,100,200' ) );
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg   = self::config();
		$email = isset( $_GET['email'] ) ? sanitize_email( wp_unslash( (string) $_GET['email'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows  = '' !== $email ? self::history( $email, 40 ) : array();
		$bal   = '' !== $email ? self::balance( $email ) : 0;
		$ver   = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-store-credit', WSP_PLUGIN_URL . 'assets/css/wsp-store-credit.css', array( 'wsp-suite' ), $ver );

		global $wpdb;
		$total = (float) $wpdb->get_var( 'SELECT SUM(amount) FROM ' . self::table() . ' WHERE amount > 0' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$open  = (float) $wpdb->get_var( 'SELECT SUM(amount) FROM ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$wallets = (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT customer_key) FROM ' . self::table() . ' WHERE amount > 0' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Store Credit Wallet', 'wsp-elementor-product' ),
			__( 'An auditable ledger, spendable at checkout, issued by refunds, loyalty conversions and automations.', 'wsp-elementor-product' ),
			__( 'Customers', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-stats">
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Issued', 'wsp-elementor-product' ); ?></span><strong><?php echo wp_kses_post( Suite_Util::money( $total ) ); ?></strong><em><?php esc_html_e( 'lifetime credits', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Outstanding', 'wsp-elementor-product' ); ?></span><strong><?php echo wp_kses_post( Suite_Util::money( $open ) ); ?></strong><em><?php esc_html_e( 'still spendable', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Wallets', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $wallets; ?></strong><em><?php esc_html_e( 'customers', 'wsp-elementor-product' ); ?></em></div>
		</div>

		<div class="wsp-suite-grid is-side">
			<div>
				<div class="wsp-suite-card">
					<h2><?php esc_html_e( 'Look up a customer', 'wsp-elementor-product' ); ?></h2>
					<form method="get" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" class="wsp-suite-actions" style="border:0;padding:0;margin:0">
						<input type="hidden" name="page" value="<?php echo esc_attr( self::MENU_SLUG ); ?>" />
						<input type="email" name="email" value="<?php echo esc_attr( $email ); ?>" placeholder="<?php esc_attr_e( 'customer@example.com', 'wsp-elementor-product' ); ?>" style="min-width:280px;border:1px solid #e7e0d5;border-radius:9px;padding:7px 11px" />
						<button type="submit" class="wsp-suite-btn"><?php esc_html_e( 'Open ledger', 'wsp-elementor-product' ); ?></button>
					</form>
				</div>

				<?php if ( '' !== $email ) : ?>
					<div class="wsp-suite-card is-flush">
						<div class="wsp-suite-card-head">
							<h2 style="margin:0"><?php echo esc_html( $email ); ?></h2>
							<span class="wsp-suite-pill is-gold"><?php echo wp_kses_post( wc_price( $bal ) ); ?></span>
						</div>
						<?php if ( empty( $rows ) ) : ?>
							<div style="padding:20px"><div class="wsp-suite-empty"><?php esc_html_e( 'No ledger entries for this customer yet.', 'wsp-elementor-product' ); ?></div></div>
						<?php else : ?>
							<table class="wsp-suite-table">
								<thead><tr>
									<th><?php esc_html_e( 'When', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Reason', 'wsp-elementor-product' ); ?></th>
									<th class="is-num"><?php esc_html_e( 'Amount', 'wsp-elementor-product' ); ?></th>
									<th class="is-num"><?php esc_html_e( 'Balance', 'wsp-elementor-product' ); ?></th>
								</tr></thead>
								<tbody>
									<?php foreach ( $rows as $row ) : ?>
										<tr>
											<td><span class="wsp-suite-hint"><?php echo esc_html( date_i18n( 'Y-m-d H:i', strtotime( (string) $row['created_at'] . ' UTC' ) ) ); ?></span></td>
											<td><?php echo esc_html( (string) $row['reason'] ); ?><?php if ( $row['reference'] ) : ?><span class="wsp-suite-hint"><?php echo esc_html( (string) $row['reference'] ); ?></span><?php endif; ?></td>
											<td class="is-num" style="color:<?php echo (float) $row['amount'] >= 0 ? '#2f7d54' : '#b4453f'; ?>"><?php echo ( (float) $row['amount'] >= 0 ? '+' : '' ) . wp_kses_post( wc_price( (float) $row['amount'] ) ); ?></td>
											<td class="is-num"><?php echo wp_kses_post( wc_price( (float) $row['balance_after'] ) ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<aside>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_credit_adjust" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h2><?php esc_html_e( 'Adjust a wallet', 'wsp-elementor-product' ); ?></h2>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr">
						<?php
						Suite_Util::field( __( 'Customer e-mail', 'wsp-elementor-product' ), 'email', $email, array( 'type' => 'email' ) );
						Suite_Util::field( __( 'Amount (negative to debit)', 'wsp-elementor-product' ), 'amount', '25', array( 'type' => 'number', 'step' => '0.01' ) );
						Suite_Util::field( __( 'Reason', 'wsp-elementor-product' ), 'reason', __( 'Goodwill credit', 'wsp-elementor-product' ) );
						?>
					</div>
					<div class="wsp-suite-actions"><button type="submit" class="button button-primary"><?php esc_html_e( 'Apply', 'wsp-elementor-product' ); ?></button></div>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_credit_save" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h3><?php esc_html_e( 'Redemption rules', 'wsp-elementor-product' ); ?></h3>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr 1fr">
						<?php
						Suite_Util::field( __( 'Refund credit %', 'wsp-elementor-product' ), 'refund_percent', $cfg['refund_percent'], array( 'type' => 'number', 'min' => 0, 'max' => 100 ) );
						Suite_Util::field( __( 'Min cart spend', 'wsp-elementor-product' ), 'min_spend', $cfg['min_spend'], array( 'type' => 'number', 'step' => '0.01', 'min' => 0 ) );
						Suite_Util::field( __( 'Max % of cart', 'wsp-elementor-product' ), 'max_percent', $cfg['max_percent'], array( 'type' => 'number', 'min' => 1, 'max' => 100 ) );
						Suite_Util::field( __( 'Checkout label', 'wsp-elementor-product' ), 'redeem_label', $cfg['redeem_label'] );
						?>
					</div>
					<h3><?php esc_html_e( 'Self-service top-up', 'wsp-elementor-product' ); ?></h3>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Lets customers add money in My Account. The amount is charged through the shop payment gateways as a real order, and credited once that order is paid.', 'wsp-elementor-product' ); ?></p>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr 1fr 1fr">
						<?php
						Suite_Util::field( __( 'Minimum', 'wsp-elementor-product' ), 'topup_min', $cfg['topup_min'], array( 'type' => 'number', 'step' => '0.01', 'min' => 1, 'hint' => __( 'Smallest amount a customer may add.', 'wsp-elementor-product' ) ) );
						Suite_Util::field( __( 'Maximum', 'wsp-elementor-product' ), 'topup_max', $cfg['topup_max'], array( 'type' => 'number', 'step' => '0.01', 'min' => 2, 'hint' => __( 'Caps accidental large top-ups.', 'wsp-elementor-product' ) ) );
						Suite_Util::field( __( 'Quick amounts', 'wsp-elementor-product' ), 'topup_presets', $cfg['topup_presets'], array( 'hint' => __( 'Comma separated, e.g. 25,50,100,200', 'wsp-elementor-product' ) ) );
						?>
					</div>
					<?php Suite_Util::toggle( 'topup', 'yes' === (string) $cfg['topup'], __( 'Customers can top up their wallet', 'wsp-elementor-product' ) ); ?>
					<div class="wsp-suite-actions" style="flex-direction:column;align-items:flex-start;gap:10px">
						<?php
						Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Wallet is spendable', 'wsp-elementor-product' ) );
						Suite_Util::toggle( 'refund_credit', 'yes' === (string) $cfg['refund_credit'], __( 'Convert refunds into credit', 'wsp-elementor-product' ) );
						?>
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Save rules', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
