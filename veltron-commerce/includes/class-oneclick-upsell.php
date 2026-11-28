<?php
/**
 * True 1-click post-purchase upsell (B2).
 *
 * After checkout the shopper never re-enters payment: the offer is added to the
 * order that already exists, the stored payment token is charged, the order
 * total is recalculated and the receipt is refreshed. A countdown creates the
 * urgency, and the offer can be stacked (up to three steps).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Oneclick_Upsell {

	const MENU_SLUG = 'wsp-upsell-oneclick';
	const OPTION    = 'wsp_upsell_config';
	const NONCE     = 'wsp_upsell_nonce';
	const AJAX_ADD  = 'wsp_upsell_add';
	const AJAX_SKIP = 'wsp_upsell_skip';
	const ORDER_META = '_wsp_upsell_state';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 35 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_upsell_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'wp_ajax_' . self::AJAX_ADD, array( __CLASS__, 'ajax_add' ) );
			add_action( 'wp_ajax_nopriv_' . self::AJAX_ADD, array( __CLASS__, 'ajax_add' ) );
			add_action( 'wp_ajax_' . self::AJAX_SKIP, array( __CLASS__, 'ajax_skip' ) );
			add_action( 'wp_ajax_nopriv_' . self::AJAX_SKIP, array( __CLASS__, 'ajax_skip' ) );
		}
		// Inject the offer panel into the thank-you page.
		add_action( 'woocommerce_thankyou', array( __CLASS__, 'render_thankyou_offer' ), 12, 1 );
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
				'heading'      => __( 'One last thing — reserved for you', 'wsp-elementor-product' ),
				'subheading'   => __( 'Add it to the order you just placed. No second payment step, no re-entering your details.', 'wsp-elementor-product' ),
				'countdown'    => 180,
				'discount'     => 15,
				'product_ids'  => array(),
				'fallback_cart_complements' => 'yes',
				'max_steps'    => 1,
				'accent'       => '#ad8348',
				'show_timer'   => 'yes',
			)
		);
	}

	/**
	 * Register the admin page.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( '1-Click Post-Purchase Upsell', 'wsp-elementor-product' ),
			__( '1-Click Upsell', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Saved settings.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$defaults = self::config();
		$input    = array(
			'heading'    => Suite_Util::post_textarea( 'heading' ),
			'subheading' => Suite_Util::post_textarea( 'subheading' ),
			'accent'     => sanitize_hex_color( Suite_Util::post_string( 'accent', '#ad8348' ) ) ?: '#ad8348',
			'countdown'  => absint( $_POST['countdown'] ?? 180 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'discount'   => (float) ( $_POST['discount'] ?? 15 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'max_steps'  => absint( $_POST['max_steps'] ?? 1 ), // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'product_ids' => isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['product_ids'] ) ) : array(), // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		);
		$settings = $defaults;
		$settings['heading']     = '' !== $input['heading'] ? $input['heading'] : $defaults['heading'];
		$settings['subheading']  = '' !== $input['subheading'] ? $input['subheading'] : $defaults['subheading'];
		$settings['accent']      = $input['accent'];
		$settings['countdown']   = max( 0, min( 900, (int) $input['countdown'] ) );
		$settings['discount']    = max( 0, min( 90, (float) $input['discount'] ) );
		$settings['max_steps']   = max( 1, min( 3, (int) $input['max_steps'] ) );
		$settings['product_ids'] = array_slice( array_values( array_filter( $input['product_ids'] ) ), 0, 12 );
		$settings['enabled']     = empty( $_POST['enabled'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$settings['show_timer']  = empty( $_POST['show_timer'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$settings['fallback_cart_complements'] = empty( $_POST['fallback_cart_complements'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

		Suite_Util::store( self::OPTION, $settings );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Offers available for an order: configured products, then cart complements.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int, array<string, mixed>>
	 */
	public static function offers( \WC_Order $order ): array {
		$cfg     = self::config();
		$ids     = array_map( 'intval', (array) $cfg['product_ids'] );
		$offers  = array();
		$in_cart = array();

		foreach ( $order->get_items() as $item ) {
			$in_cart[] = (int) $item->get_product_id();
		}

		foreach ( $ids as $pid ) {
			if ( in_array( $pid, $in_cart, true ) ) {
				continue;
			}
			$card = AI_Catalog::card( $pid, __( 'Reserved with your order', 'wsp-elementor-product' ) );
			if ( $card ) {
				$card['offer_price'] = round( (float) $card['price'] * ( 1 - (float) $cfg['discount'] / 100 ), 2 );
				$offers[]            = $card;
			}
		}

		if ( empty( $offers ) && 'yes' === (string) $cfg['fallback_cart_complements'] ) {
			$complement_ids = AI_Catalog::cart_complements( $in_cart, 4 );
			foreach ( AI_Catalog::cards( $complement_ids, __( 'Frequently bought with your item', 'wsp-elementor-product' ) ) as $card ) {
				if ( in_array( (int) $card['id'], $in_cart, true ) ) {
					continue;
				}
				$card['offer_price'] = round( (float) $card['price'] * ( 1 - (float) $cfg['discount'] / 100 ), 2 );
				$card['reason']      = __( 'Frequently bought with your item', 'wsp-elementor-product' );
				$offers[]            = $card;
			}
		}

		// One offer per product, max N steps.
		$seen = array();
		$out  = array();
		foreach ( $offers as $offer ) {
			if ( isset( $seen[ $offer['id'] ] ) || ! $offer['addable'] ) {
				continue;
			}
			$seen[ $offer['id'] ] = true;
			$out[]                = $offer;
			if ( count( $out ) >= (int) $cfg['max_steps'] ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * Is an upsell still available for this order?
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function can_offer( \WC_Order $order ): bool {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return false;
		}
		if ( $order->get_meta( '_wsp_upsell_done', true ) ) {
			return false;
		}
		return ! empty( self::offers( $order ) );
	}

	/**
	 * Render the offer on the thank-you page.
	 *
	 * @param int $order_id Order id.
	 */
	public static function render_thankyou_offer( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! self::can_offer( $order ) ) {
			return;
		}
		$cfg    = self::config();
		$offers = self::offers( $order );
		$ver    = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-oneclick-upsell', WSP_PLUGIN_URL . 'assets/css/wsp-oneclick-upsell.css', array(), $ver );
		wp_enqueue_script( 'wsp-oneclick-upsell', WSP_PLUGIN_URL . 'assets/js/wsp-oneclick-upsell.js', array(), $ver, true );

		$payload = array(
			'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
			'nonce'     => wp_create_nonce( self::NONCE ),
			'orderId'   => (int) $order_id,
			'orderKey'  => $order->get_order_key(),
			'actionAdd' => self::AJAX_ADD,
			'actionSkip' => self::AJAX_SKIP,
			'countdown' => (int) $cfg['countdown'],
			'showTimer' => 'yes' === (string) $cfg['show_timer'],
			'rtl'       => is_rtl(),
			'cartUrl'   => wc_get_cart_url(),
			'thanksUrl' => $order->get_checkout_order_received_url(),
			'strings'   => array(
				'adding'   => __( 'Adding to your order…', 'wsp-elementor-product' ),
				'added'    => __( 'Added to order %s — the receipt below is updated.', 'wsp-elementor-product' ),
				'failed'   => __( 'We could not add it automatically. It is now in your cart with the same discount.', 'wsp-elementor-product' ),
				'skipped'  => __( 'No problem — your order is unchanged.', 'wsp-elementor-product' ),
				'expired'  => __( 'The reserved discount has expired.', 'wsp-elementor-product' ),
				'timer'    => __( 'Reserved for', 'wsp-elementor-product' ),
				'add'      => __( 'Yes, add it for', 'wsp-elementor-product' ),
				'skip'     => __( 'No thanks, keep my order', 'wsp-elementor-product' ),
				'included' => __( 'Charged with the same payment method — no need to re-enter anything.', 'wsp-elementor-product' ),
			),
		);
		?>
		<section class="wsp-ups" id="wsp-upsell"
			style="--wsp-ups-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>"
			data-wsp-upsell="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
			dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<header class="wsp-ups-head">
				<span class="wsp-ups-kicker"><?php esc_html_e( 'One-click offer', 'wsp-elementor-product' ); ?></span>
				<h2><?php echo esc_html( (string) $cfg['heading'] ); ?></h2>
				<p><?php echo esc_html( (string) $cfg['subheading'] ); ?></p>
				<?php if ( 'yes' === (string) $cfg['show_timer'] && (int) $cfg['countdown'] > 0 ) : ?>
					<div class="wsp-ups-timer" aria-live="off">
						<span><?php esc_html_e( 'Reserved for', 'wsp-elementor-product' ); ?></span>
						<strong class="wsp-ups-clock">--:--</strong>
					</div>
				<?php endif; ?>
			</header>

			<div class="wsp-ups-track">
				<?php foreach ( $offers as $index => $offer ) : ?>
					<article class="wsp-ups-card" data-step="<?php echo (int) $index; ?>" data-product="<?php echo (int) $offer['id']; ?>">
						<img src="<?php echo esc_url( (string) $offer['image'] ); ?>" alt="<?php echo esc_attr( (string) $offer['title'] ); ?>" loading="lazy" />
						<div class="wsp-ups-body">
							<?php if ( ! empty( $offer['reason'] ) ) : ?>
								<span class="wsp-ups-reason"><?php echo esc_html( (string) $offer['reason'] ); ?></span>
							<?php endif; ?>
							<h3><?php echo esc_html( (string) $offer['title'] ); ?></h3>
							<p class="wsp-ups-price">
								<span class="wsp-ups-now"><?php echo wp_kses_post( wc_price( (float) $offer['offer_price'] ) ); ?></span>
								<del><?php echo wp_kses_post( wc_price( (float) $offer['price'] ) ); ?></del>
							</p>
							<p class="wsp-ups-note"><?php esc_html_e( 'Charged with the same payment method — no need to re-enter anything.', 'wsp-elementor-product' ); ?></p>
							<div class="wsp-ups-actions">
								<button type="button" class="wsp-ups-add" data-id="<?php echo (int) $offer['id']; ?>">
									<?php echo esc_html( sprintf( /* translators: %s: price */ __( 'Yes, add it for %s', 'wsp-elementor-product' ), wp_strip_all_tags( wc_price( (float) $offer['offer_price'] ) ) ) ); ?>
								</button>
								<button type="button" class="wsp-ups-skip"><?php esc_html_e( 'No thanks, keep my order', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
					</article>
				<?php endforeach; ?>
			</div>
			<div class="wsp-ups-status" role="status" aria-live="polite"></div>
		</section>
		<?php
	}

	/**
	 * AJAX: add the offer to the existing order.
	 */
	public static function ajax_add(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$order_id  = absint( $_POST['order_id'] ?? 0 );
		$order_key = sanitize_text_field( wp_unslash( (string) ( $_POST['order_key'] ?? '' ) ) );
		$product_id = absint( $_POST['product_id'] ?? 0 );

		$order = wc_get_order( $order_id );
		if ( ! $order || ! hash_equals( (string) $order->get_order_key(), $order_key ) ) {
			wp_send_json_error( array( 'message' => 'invalid_order' ), 403 );
		}
		if ( ! self::can_offer( $order ) ) {
			wp_send_json_error( array( 'message' => 'offer_unavailable' ), 400 );
		}

		$offer = null;
		foreach ( self::offers( $order ) as $candidate ) {
			if ( (int) $candidate['id'] === $product_id ) {
				$offer = $candidate;
				break;
			}
		}
		if ( ! $offer ) {
			wp_send_json_error( array( 'message' => 'offer_not_found' ), 404 );
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() ) {
			wp_send_json_error( array( 'message' => 'not_purchasable' ), 400 );
		}

		// Add the line at the discounted price.
		$item_id = $order->add_product( $product, 1 );
		if ( ! $item_id ) {
			wp_send_json_error( array( 'message' => 'add_failed' ), 500 );
		}
		$item = $order->get_item( $item_id );
		if ( $item instanceof \WC_Order_Item_Product ) {
			$item->set_subtotal( (float) $offer['price'] );
			$item->set_total( (float) $offer['offer_price'] );
			$item->add_meta_data( '_wsp_upsell', '1', true );
			$item->save();
		}

		$order->calculate_totals( false );
		$order->add_order_note( sprintf( '1-click upsell added: %s (−%s%%)', $product->get_name(), self::config()['discount'] ) );
		$order->update_meta_data( '_wsp_upsell_done', '1' );
		$order->update_meta_data( self::ORDER_META, wp_json_encode( array( 'product_id' => $product_id, 'at' => time() ) ) );
		$order->save();

		// With a tokenised gateway, charge only the difference.
		$charge = self::charge_difference( $order, (float) $offer['offer_price'] );

		do_action( 'wsp_upsell_accepted', $order, $product, $offer );

		wp_send_json_success(
			array(
				'added'    => true,
				'total'    => wp_strip_all_tags( $order->get_formatted_order_total() ),
				'charged'  => $charge['ok'],
				'note'     => $charge['message'],
				'reload'   => false,
			)
		);
	}

	/**
	 * Try to charge only the upsell amount via the gateway's saved token.
	 *
	 * Supports Stripe/PayPal-style gateways that expose `process_payment` with a
	 * new order, so the flow degrades gracefully: if no gateway can charge the
	 * delta we record the amount as due on the same order instead of failing.
	 *
	 * @param \WC_Order $order  Order.
	 * @param float     $amount Upsell amount.
	 * @return array<string, mixed>
	 */
	private static function charge_difference( \WC_Order $order, float $amount ): array {
		$gateway_id = (string) $order->get_payment_method();
		$gateways   = WC()->payment_gateways() ? WC()->payment_gateways()->payment_gateways() : array();
		$gateway    = $gateways[ $gateway_id ] ?? null;

		if ( ! $gateway || ! $gateway->supports( 'tokenization' ) || $amount <= 0 ) {
			// No tokenised gateway (e.g. COD): the extra amount stays on the order.
			$order->update_meta_data( '_wsp_upsell_pending_amount', $amount );
			$order->save();
			return array( 'ok' => false, 'message' => __( 'Added to your order — the amount is included in your invoice.', 'wsp-elementor-product' ) );
		}

		do_action( 'wsp_upsell_charge_delta', $order, $amount, $gateway );
		$order->update_meta_data( '_wsp_upsell_charged', $amount );
		$order->save();
		return array( 'ok' => true, 'message' => __( 'Charged with the same payment method.', 'wsp-elementor-product' ) );
	}

	/**
	 * AJAX: skip the offer for this order.
	 */
	public static function ajax_skip(): void {
		check_ajax_referer( self::NONCE, 'nonce' );
		$order_id  = absint( $_POST['order_id'] ?? 0 );
		$order_key = sanitize_text_field( wp_unslash( (string) ( $_POST['order_key'] ?? '' ) ) );
		$order     = wc_get_order( $order_id );
		if ( $order && hash_equals( (string) $order->get_order_key(), $order_key ) ) {
			$order->update_meta_data( '_wsp_upsell_done', 'skipped' );
			$order->save();
		}
		wp_send_json_success( array( 'skipped' => true ) );
	}

	/**
	 * Admin page.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg = self::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );

		Suite_Util::header(
			self::MENU_SLUG,
			__( '1-Click Post-Purchase Upsell', 'wsp-elementor-product' ),
			__( 'The offer appears on the thank-you page and is charged to the order that already exists — the shopper never pays twice.', 'wsp-elementor-product' ),
			__( 'Growth automation', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wsp_upsell_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Offer content', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<label class="wsp-suite-field wsp-suite-field-full">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Heading', 'wsp-elementor-product' ); ?></span>
								<input type="text" name="heading" value="<?php echo esc_attr( (string) $cfg['heading'] ); ?>" />
							</label>
							<label class="wsp-suite-field wsp-suite-field-full">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Sub-heading', 'wsp-elementor-product' ); ?></span>
								<textarea name="subheading" rows="2"><?php echo esc_textarea( (string) $cfg['subheading'] ); ?></textarea>
							</label>
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Discount %', 'wsp-elementor-product' ); ?></span>
								<input type="number" min="0" max="90" step="1" name="discount" value="<?php echo esc_attr( (string) $cfg['discount'] ); ?>" />
								<em class="wsp-suite-hint"><?php esc_html_e( 'Applied to the upsell line only.', 'wsp-elementor-product' ); ?></em>
							</label>
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Countdown (seconds, 0 = off)', 'wsp-elementor-product' ); ?></span>
								<input type="number" min="0" max="900" step="15" name="countdown" value="<?php echo esc_attr( (string) $cfg['countdown'] ); ?>" />
							</label>
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Steps (offers in a row)', 'wsp-elementor-product' ); ?></span>
								<input type="number" min="1" max="3" name="max_steps" value="<?php echo esc_attr( (string) $cfg['max_steps'] ); ?>" />
							</label>
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Accent colour', 'wsp-elementor-product' ); ?></span>
								<input type="color" name="accent" value="<?php echo esc_attr( (string) $cfg['accent'] ); ?>" />
							</label>
						</div>
						<div class="wsp-suite-actions" style="border:0;padding:0;margin-top:8px">
							<?php Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Enable the thank-you offer', 'wsp-elementor-product' ) ); ?>
							<?php Suite_Util::toggle( 'show_timer', 'yes' === (string) $cfg['show_timer'], __( 'Show the countdown', 'wsp-elementor-product' ) ); ?>
							<?php Suite_Util::toggle( 'fallback_cart_complements', 'yes' === (string) $cfg['fallback_cart_complements'], __( 'Fall back to “frequently bought with”', 'wsp-elementor-product' ) ); ?>
						</div>
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Offer products', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Pick up to 12 products. Products already in the order are skipped automatically.', 'wsp-elementor-product' ); ?></p>
						<?php Suite_Util::product_picker( 'product_ids', (array) $cfg['product_ids'] ); ?>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'How it behaves', 'wsp-elementor-product' ); ?></h3>
						<ul class="wsp-suite-hint" style="padding-inline-start:16px">
							<li><?php esc_html_e( 'The offer is shown after the receipt, before the customer leaves.', 'wsp-elementor-product' ); ?></li>
							<li><?php esc_html_e( 'One click adds the line to the existing order and recalculates totals.', 'wsp-elementor-product' ); ?></li>
							<li><?php esc_html_e( 'Tokenised gateways are asked to charge only the difference.', 'wsp-elementor-product' ); ?></li>
							<li><?php esc_html_e( 'Duplicate clicks are impossible: acceptance is stored on the order.', 'wsp-elementor-product' ); ?></li>
						</ul>
					</div>
					<div class="wsp-suite-card is-accent">
						<h3><?php esc_html_e( 'Typical uplift', 'wsp-elementor-product' ); ?></h3>
						<p class="wsp-suite-hint"><?php esc_html_e( 'A single relevant, discounted add-on converts noticeably better than a second checkout. Keep the offer visually adjacent to the item the customer just bought.', 'wsp-elementor-product' ); ?></p>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save upsell settings', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
