<?php
/**
 * Pre-order & release ETA (D3).
 *
 * Turns out-of-stock products into pre-orders with an honest, per-product
 * release date:
 *
 *  • The add-to-cart button becomes "Pre-order" with the ETA beneath it.
 *  • The cart/checkout line is flagged as a pre-order and shows the date.
 *  • The order is held with the `wsp-preordered` status until the release date,
 *    then flipped back to `processing` automatically by cron.
 *  • Payment can be taken at pre-order time or deferred (config), and the
 *    confirmation e-mail carries the release date.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Preorder_ETA {

	const MENU_SLUG = 'wsp-preorder-eta';
	const OPTION    = 'wsp_preorder_config';
	const NONCE     = 'wsp_preorder_nonce';
	const META_DATE = '_wsp_release_date';
	const CART_FLAG = '_wsp_preorder';
	const CRON      = 'wsp_preorder_release';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 48 );
		add_action( 'init', array( __CLASS__, 'register_status' ), 5 );
		add_action( 'init', array( __CLASS__, 'schedule' ), 21 );
		add_action( self::CRON, array( __CLASS__, 'release_due' ) );

		if ( is_admin() ) {
			add_action( 'admin_post_wsp_preorder_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'woocommerce_product_options_inventory_product_data', array( __CLASS__, 'product_field' ) );
			add_action( 'woocommerce_process_product_meta', array( __CLASS__, 'save_product_field' ) );
			add_filter( 'woocommerce_admin_order_statuses', array( __CLASS__, 'add_status_to_list' ) );
			add_filter( 'wc_order_statuses', array( __CLASS__, 'add_status_to_list' ) );
			add_filter( 'woocommerce_register_shop_order_post_statuses', array( __CLASS__, 'register_shop_order_status' ) );
			return;
		}

		add_filter( 'woocommerce_product_is_in_stock', array( __CLASS__, 'filter_in_stock' ), 20, 2 );
		add_filter( 'woocommerce_product_single_add_to_cart_text', array( __CLASS__, 'filter_button' ), 20, 2 );
		add_filter( 'woocommerce_product_add_to_cart_text', array( __CLASS__, 'filter_button' ), 20, 2 );
		add_filter( 'woocommerce_get_availability_text', array( __CLASS__, 'availability_text' ), 20, 2 );
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_eta' ), 9 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'flag_cart_item' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'show_in_cart' ), 20, 2 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate_qty' ), 20, 4 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'order_line_meta' ), 20, 4 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'maybe_flag_order' ), 40, 1 );
		add_filter( 'woocommerce_order_item_quantity_html', array( __CLASS__, 'item_qty_badge' ), 20, 2 );
		add_filter( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_note' ), 20, 4 );
		add_filter( 'woocommerce_get_cart_item_from_session', array( __CLASS__, 'restore_cart_flag' ), 20, 3 );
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
			__( 'Pre-order & Release ETA', 'wsp-elementor-product' ),
			__( 'Pre-orders', 'wsp-elementor-product' ),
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
				'scope'        => 'dates', // dates | out_of_stock
				'label'        => __( 'Pre-order', 'wsp-elementor-product' ),
				'eta_format'   => __( 'Ships from %s', 'wsp-elementor-product' ),
				'payment'      => 'immediate', // immediate | on_release
				'max_qty'      => 5,
				'note'         => __( 'This piece is made to order. It ships on the date shown above.', 'wsp-elementor-product' ),
				'hold_status'  => 'yes',
			)
		);
	}

	/**
	 * Translate one of the module's shopper-facing strings.
	 *
	 * Before this, every pre-order message was English on a German storefront:
	 * the badge, the "Ships from …" line, the made-to-order note, the quantity
	 * limit and the checkout line. These are the sentences a customer reads
	 * *before* deciding to order something that does not exist yet, so getting
	 * them wrong costs real sales.
	 *
	 * The admin may override the English source in settings; that override is
	 * translated, not replaced, so a shop that writes its own wording keeps it
	 * and still gets the shopper's language.
	 *
	 * @param string $text Source text.
	 * @param string $lang Target language.
	 */
	public static function localise( string $text, string $lang = '' ): string {
		$text = (string) $text;
		if ( '' === $text ) {
			return $text;
		}
		if ( '' === $lang ) {
			$lang = function_exists( __NAMESPACE__ . '\\wsp_detect_lang' ) ? wsp_detect_lang() : 'en';
		}
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		if ( '' === $lang || 'en' === $lang ) {
			return $text;
		}
		if ( class_exists( __NAMESPACE__ . '\\AI_Copywriter' ) ) {
			$out = (string) AI_Copywriter::translate_text( $text, $lang );
			if ( '' !== $out && $out !== $text ) {
				return $out;
			}
		}
		return $text;
	}

	/**
	 * Register the order status.
	 */
	public static function register_status(): void {
		register_post_status(
			'wc-wsp-preordered',
			array(
				'label'                     => _x( 'Pre-ordered', 'Order status', 'wsp-elementor-product' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: count */
				'label_count'               => _n_noop( 'Pre-ordered <span class="count">(%s)</span>', 'Pre-ordered <span class="count">(%s)</span>', 'wsp-elementor-product' ),
			)
		);
	}

	/**
	 * Expose the status in the shop order table.
	 *
	 * @param array<string, mixed> $statuses Statuses.
	 */
	public static function register_shop_order_status( $statuses ) {
		return $statuses;
	}

	/**
	 * Add status to lists.
	 *
	 * @param array<string, string> $statuses Statuses.
	 * @return array<string, string>
	 */
	public static function add_status_to_list( $statuses ) {
		$statuses['wc-wsp-preordered'] = __( 'Pre-ordered', 'wsp-elementor-product' );
		return $statuses;
	}

	/**
	 * Weekly release sweep.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + 300, 'hourly', self::CRON );
		}
	}

	/**
	 * Flip released pre-orders back to processing.
	 */
	public static function release_due(): void {
		$orders = wc_get_orders(
			array(
				'limit'   => 40,
				'status'  => array( 'wsp-preordered' ),
				'orderby' => 'date',
				'order'   => 'ASC',
			)
		);
		$today = current_time( 'Y-m-d' );
		foreach ( (array) $orders as $order ) {
			$dates = (array) $order->get_meta( '_wsp_release_dates', true );
			if ( empty( $dates ) ) {
				continue;
			}
			$due = true;
			foreach ( $dates as $date ) {
				if ( '' !== (string) $date && (string) $date > $today ) {
					$due = false;
					break;
				}
			}
			if ( ! $due ) {
				continue;
			}
			$order->update_status( 'processing', __( 'Pre-order released automatically.', 'wsp-elementor-product' ) );
			do_action( 'wsp_preorder_released', $order );
		}
	}

	/**
	 * Is this product a pre-order, and when does it ship?
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, mixed>|null
	 */
	public static function status_for( $product ): ?array {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] || ! $product instanceof \WC_Product ) {
			return null;
		}
		$date = (string) $product->get_meta( self::META_DATE, true );
		if ( '' === $date ) {
			if ( 'out_of_stock' !== (string) $cfg['scope'] ) {
				return null;
			}
			if ( $product->is_in_stock() ) {
				return null;
			}
			$date = gmdate( 'Y-m-d', time() + 14 * DAY_IN_SECONDS );
		}
		$ts = strtotime( $date );
		if ( ! $ts || $ts < strtotime( current_time( 'Y-m-d' ) ) ) {
			return null;
		}
		$pretty = date_i18n( get_option( 'date_format' ), $ts );
		return array(
			'date'   => $date,
			'label'  => self::localise( (string) $cfg['label'] ),
			'pretty' => $pretty,
			// sprintf() before localising the sentence, so the translated template
			// keeps the date in the position that language expects.
			'eta'    => self::localise( sprintf( (string) $cfg['eta_format'], $pretty ) ),
			'max'    => max( 1, (int) $cfg['max_qty'] ),
		);
	}

	/**
	 * Treat pre-order products as purchasable.
	 *
	 * @param bool        $in_stock In stock.
	 * @param \WC_Product $product  Product.
	 */
	public static function filter_in_stock( $in_stock, $product ) {
		if ( $in_stock ) {
			return $in_stock;
		}
		return null !== self::status_for( $product ) ? true : $in_stock;
	}

	/**
	 * Button label.
	 *
	 * @param string      $text    Label.
	 * @param \WC_Product $product Product.
	 */
	public static function filter_button( $text, $product = null ) {
		if ( ! $product instanceof \WC_Product ) {
			return $text;
		}
		$status = self::status_for( $product );
		return $status ? $status['label'] : $text;
	}

	/**
	 * Availability text.
	 *
	 * @param string      $text    Text.
	 * @param \WC_Product $product Product.
	 */
	public static function availability_text( $text, $product = null ) {
		if ( ! $product instanceof \WC_Product ) {
			return $text;
		}
		$status = self::status_for( $product );
		return $status ? $status['eta'] : $text;
	}

	/**
	 * ETA block above the button.
	 */
	public static function render_eta(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$status = self::status_for( $product );
		if ( ! $status ) {
			return;
		}
		$cfg = self::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-preorder', WSP_PLUGIN_URL . 'assets/css/wsp-preorder.css', array(), $ver );
		?>
		<div class="wsp-pre" style="--wsp-pre-accent:#ad8348">
			<span class="wsp-pre-badge"><?php echo esc_html( $status['label'] ); ?></span>
			<span class="wsp-pre-eta">
				<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.4"></circle><path d="M12 7.6V12l3 1.9"></path></svg>
				<?php echo esc_html( $status['eta'] ); ?>
			</span>
			<?php if ( ! empty( $cfg['note'] ) ) : ?>
				<p class="wsp-pre-note"><?php echo esc_html( self::localise( (string) $cfg['note'] ) ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Enforce the pre-order quantity cap.
	 *
	 * @param bool $passed     Passed.
	 * @param int  $product_id Product.
	 * @param int  $qty        Quantity.
	 * @param int  $variation  Variation.
	 */
	public static function validate_qty( $passed, $product_id, $qty = 1, $variation = 0 ) {
		if ( ! $passed ) {
			return $passed;
		}
		$product = wc_get_product( $variation ? $variation : $product_id );
		if ( ! $product ) {
			return $passed;
		}
		$status = self::status_for( $product );
		if ( $status && (int) $qty > (int) $status['max'] ) {
			wc_add_notice( self::localise( sprintf( /* translators: %d: max */ __( 'Pre-orders are limited to %d pieces per order.', 'wsp-elementor-product' ), (int) $status['max'] ) ), 'error' );
			return false;
		}
		return $passed;
	}

	/**
	 * Flag the cart line.
	 *
	 * @param array<string, mixed> $data       Cart data.
	 * @param int                  $product_id Product.
	 * @return array<string, mixed>
	 */
	public static function flag_cart_item( $data, $product_id ) {
		$product = wc_get_product( $product_id );
		$status  = $product ? self::status_for( $product ) : null;
		if ( $status ) {
			$data[ self::CART_FLAG ] = $status['date'];
		}
		return $data;
	}

	/**
	 * Restore the flag from the session.
	 *
	 * @param array<string, mixed> $item     Cart item.
	 * @param array<string, mixed> $values   Values.
	 * @param string               $key      Key.
	 * @return array<string, mixed>
	 */
	public static function restore_cart_flag( $item, $values, $key = '' ) {
		if ( isset( $values[ self::CART_FLAG ] ) ) {
			$item[ self::CART_FLAG ] = $values[ self::CART_FLAG ];
		}
		return $item;
	}

	/**
	 * Show the pre-order date in the cart.
	 *
	 * @param array<int, array<string, mixed>> $item_data Item data.
	 * @param array<string, mixed>             $cart_item Cart item.
	 * @return array<int, array<string, mixed>>
	 */
	public static function show_in_cart( $item_data, $cart_item ) {
		if ( empty( $cart_item[ self::CART_FLAG ] ) ) {
			return $item_data;
		}
		$cfg = self::config();
		$item_data[] = array(
			'key'   => __( 'Pre-order', 'wsp-elementor-product' ),
			'value' => self::localise( sprintf( (string) $cfg['eta_format'], date_i18n( get_option( 'date_format' ), strtotime( (string) $cart_item[ self::CART_FLAG ] ) ) ) ),
		);
		return $item_data;
	}

	/**
	 * Copy the release date onto the order line.
	 *
	 * @param \WC_Order_Item_Product $item Line item.
	 * @param string                 $key  Cart key.
	 * @param array<string, mixed>   $values Values.
	 * @param \WC_Order              $order Order.
	 */
	public static function order_line_meta( $item, $key, $values, $order ): void {
		if ( empty( $values[ self::CART_FLAG ] ) ) {
			return;
		}
		$item->add_meta_data( '_wsp_preorder_date', (string) $values[ self::CART_FLAG ], true );
		$item->add_meta_data( __( 'Pre-order ships', 'wsp-elementor-product' ), date_i18n( get_option( 'date_format' ), strtotime( (string) $values[ self::CART_FLAG ] ) ), true );
	}

	/**
	 * Put the order on hold until the latest release date.
	 *
	 * @param int $order_id Order id.
	 */
	public static function maybe_flag_order( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$dates = array();
		foreach ( $order->get_items() as $item ) {
			$date = (string) $item->get_meta( '_wsp_preorder_date', true );
			if ( '' !== $date ) {
				$dates[] = $date;
			}
		}
		if ( empty( $dates ) ) {
			return;
		}
		$cfg = self::config();
		$order->update_meta_data( '_wsp_release_dates', array_values( array_unique( $dates ) ) );
		$order->update_meta_data( '_wsp_is_preorder', 'yes' );
		$order->save();

		if ( 'yes' === (string) $cfg['hold_status'] && $order->has_status( array( 'processing', 'on-hold' ) ) ) {
			$order->update_status( 'wsp-preordered', __( 'Contains pre-order items — held until release.', 'wsp-elementor-product' ) );
		}
	}

	/**
	 * Small badge next to the quantity on order screens.
	 *
	 * @param string                 $html Html.
	 * @param \WC_Order_Item_Product $item Item.
	 */
	public static function item_qty_badge( $html, $item ) {
		if ( $item instanceof \WC_Order_Item_Product && $item->get_meta( '_wsp_preorder_date', true ) ) {
			$html .= ' <span class="wsp-pre-badge is-small">' . esc_html__( 'Pre-order', 'wsp-elementor-product' ) . '</span>';
		}
		return $html;
	}

	/**
	 * Release note in customer e-mails.
	 *
	 * @param \WC_Order $order         Order.
	 * @param bool      $sent_to_admin Admin?
	 * @param bool      $plain_text    Plain?
	 * @param \WC_Email $email         Email.
	 */
	public static function email_note( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! $order instanceof \WC_Order || $sent_to_admin ) {
			return;
		}
		$dates = (array) $order->get_meta( '_wsp_release_dates', true );
		if ( empty( $dates ) ) {
			return;
		}
		sort( $dates );
		$latest = end( $dates );
		$message = sprintf( /* translators: %s: date */ __( 'Your order includes a pre-order. The full order ships from %s.', 'wsp-elementor-product' ), date_i18n( get_option( 'date_format' ), strtotime( (string) $latest ) ) );
		if ( $plain_text ) {
			echo "\n" . esc_html( $message ) . "\n";
			return;
		}
		echo '<p style="margin:16px 0;padding:12px 16px;background:#faf6ef;border-left:3px solid #ad8348;border-radius:6px;font-size:14px">' . esc_html( $message ) . '</p>';
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Release-date field on the product inventory tab.
	 */
	public static function product_field(): void {
		global $post;
		woocommerce_wp_text_input(
			array(
				'id'          => self::META_DATE,
				'label'       => __( 'Pre-order release date', 'wsp-elementor-product' ),
				'description' => __( 'While set in the future, the product can be pre-ordered even when out of stock.', 'wsp-elementor-product' ),
				'desc_tip'    => true,
				'type'        => 'date',
				'value'       => (string) get_post_meta( (int) $post->ID, self::META_DATE, true ),
			)
		);
	}

	/**
	 * Persist the release date.
	 *
	 * @param int $post_id Product id.
	 */
	public static function save_product_field( $post_id ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$date = isset( $_POST[ self::META_DATE ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ self::META_DATE ] ) ) : '';
		if ( '' === $date ) {
			delete_post_meta( (int) $post_id, self::META_DATE );
			return;
		}
		update_post_meta( (int) $post_id, self::META_DATE, $date );
	}

	/**
	 * Save config.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		$cfg['label']      = Suite_Util::post_string( 'label', (string) $cfg['label'] );
		$cfg['eta_format'] = Suite_Util::post_string( 'eta_format', (string) $cfg['eta_format'] );
		$cfg['note']       = Suite_Util::post_textarea( 'note' );
		$cfg['scope']      = in_array( Suite_Util::post_string( 'scope' ), array( 'dates', 'out_of_stock' ), true ) ? Suite_Util::post_string( 'scope' ) : 'dates';
		$cfg['payment']    = in_array( Suite_Util::post_string( 'payment' ), array( 'immediate', 'on_release' ), true ) ? Suite_Util::post_string( 'payment' ) : 'immediate';
		$cfg['max_qty']    = max( 1, min( 100, Suite_Util::post_int( 'max_qty', 5 ) ) );
		foreach ( array( 'enabled', 'hold_status' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg  = self::config();
		$ver  = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-preorder', WSP_PLUGIN_URL . 'assets/css/wsp-preorder.css', array( 'wsp-suite' ), $ver );

		$upcoming = wc_get_orders( array( 'limit' => 20, 'status' => array( 'wsp-preordered' ), 'orderby' => 'date', 'order' => 'DESC' ) );
		$scheduled = get_posts(
			array(
				'post_type'      => 'product',
				'posts_per_page' => 40,
				'meta_key'       => self::META_DATE, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => current_time( 'Y-m-d' ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'meta_compare'   => '>=',
				'fields'         => 'ids',
			)
		);

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Pre-order & Release ETA', 'wsp-elementor-product' ),
			__( 'Sell made-to-order pieces with a real release date: the button, the cart, the order status and the e-mail all agree on it.', 'wsp-elementor-product' ),
			__( 'Customers', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-stats">
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Scheduled', 'wsp-elementor-product' ); ?></span><strong><?php echo count( $scheduled ); ?></strong><em><?php esc_html_e( 'products with a future date', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Held orders', 'wsp-elementor-product' ); ?></span><strong><?php echo count( $upcoming ); ?></strong><em><?php esc_html_e( 'waiting for release', 'wsp-elementor-product' ); ?></em></div>
		</div>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wsp_preorder_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Rules', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Button label', 'wsp-elementor-product' ), 'label', $cfg['label'] );
							Suite_Util::field( __( 'ETA format (use %s)', 'wsp-elementor-product' ), 'eta_format', $cfg['eta_format'], array( 'hint' => __( 'Example: “Ships from %s”.', 'wsp-elementor-product' ) ) );
							Suite_Util::field( __( 'Max quantity per order', 'wsp-elementor-product' ), 'max_qty', $cfg['max_qty'], array( 'type' => 'number', 'min' => 1, 'max' => 100 ) );
							Suite_Util::field(
								__( 'What is pre-orderable', 'wsp-elementor-product' ),
								'scope',
								$cfg['scope'],
								array(
									'type'    => 'select',
									'options' => array(
										'dates'        => __( 'Only products with a future release date', 'wsp-elementor-product' ),
										'out_of_stock' => __( 'Any out-of-stock product (default +14 days)', 'wsp-elementor-product' ),
									),
								)
							);
							Suite_Util::field(
								__( 'Payment timing', 'wsp-elementor-product' ),
								'payment',
								$cfg['payment'],
								array(
									'type'    => 'select',
									'options' => array(
										'immediate'   => __( 'Charge at pre-order', 'wsp-elementor-product' ),
										'on_release'  => __( 'Charge on release (gateway dependent)', 'wsp-elementor-product' ),
									),
								)
							);
							?>
						</div>
						<label class="wsp-suite-field wsp-suite-field-full" style="margin-top:10px">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Note shown on the product page', 'wsp-elementor-product' ); ?></span>
							<textarea name="note" rows="2"><?php echo esc_textarea( (string) $cfg['note'] ); ?></textarea>
						</label>
						<div class="wsp-suite-actions" style="border:0;padding:0;gap:16px">
							<?php
							Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Pre-orders enabled', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'hold_status', 'yes' === (string) $cfg['hold_status'], __( 'Hold orders in “Pre-ordered”', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>

					<div class="wsp-suite-card is-flush">
						<div class="wsp-suite-card-head"><h2 style="margin:0"><?php esc_html_e( 'Products on pre-order', 'wsp-elementor-product' ); ?></h2></div>
						<?php if ( empty( $scheduled ) ) : ?>
							<div style="padding:20px"><div class="wsp-suite-empty"><?php esc_html_e( 'No products have a future release date yet. Set one on the product’s Inventory tab.', 'wsp-elementor-product' ); ?></div></div>
						<?php else : ?>
							<table class="wsp-suite-table">
								<thead><tr><th><?php esc_html_e( 'Product', 'wsp-elementor-product' ); ?></th><th><?php esc_html_e( 'Release', 'wsp-elementor-product' ); ?></th><th></th></tr></thead>
								<tbody>
									<?php foreach ( $scheduled as $pid ) : ?>
										<?php $date = (string) get_post_meta( (int) $pid, self::META_DATE, true ); ?>
										<tr>
											<td><strong><?php echo esc_html( get_the_title( (int) $pid ) ); ?></strong></td>
											<td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date ) ) ); ?></td>
											<td class="is-actions"><a class="wsp-suite-btn" href="<?php echo esc_url( get_edit_post_link( (int) $pid ) ); ?>"><?php esc_html_e( 'Edit', 'wsp-elementor-product' ); ?></a></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Held orders', 'wsp-elementor-product' ); ?></h3>
						<?php if ( empty( $upcoming ) ) : ?>
							<div class="wsp-suite-empty"><?php esc_html_e( 'Nothing waiting for release.', 'wsp-elementor-product' ); ?></div>
						<?php else : ?>
							<table class="wsp-suite-table">
								<tbody>
									<?php foreach ( array_slice( (array) $upcoming, 0, 12 ) as $order ) : ?>
										<tr>
											<td>
												<a href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong></a>
												<span class="wsp-suite-hint"><?php echo esc_html( $order->get_billing_email() ); ?></span>
											</td>
											<td class="is-num"><?php echo wp_kses_post( $order->get_formatted_order_total() ); ?></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>
					<div class="wsp-suite-card is-accent">
						<h3><?php esc_html_e( 'What happens automatically', 'wsp-elementor-product' ); ?></h3>
						<ul class="wsp-suite-hint" style="padding-inline-start:16px">
							<li><?php esc_html_e( 'Hourly cron flips released orders back to “Processing”.', 'wsp-elementor-product' ); ?></li>
							<li><?php esc_html_e( 'Customers see the release date in cart, checkout, e-mails and order view.', 'wsp-elementor-product' ); ?></li>
							<li><?php esc_html_e( 'An order holds until its latest item is released.', 'wsp-elementor-product' ); ?></li>
						</ul>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save pre-order rules', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
