<?php
/**
 * Order tracking & shipment timeline (D5).
 *
 * A public, privacy-safe tracking page: the shopper enters an order number plus
 * the billing e-mail (or just uses the signed link from their e-mail), and sees a
 * step timeline computed from real order status and shipment metadata. Carriers
 * are stored per order item, so multi-parcel orders render correctly.
 *
 * Shortcode: [veltron_order_tracking] — also available at
 * /?wsp_track=1&order=123&key=wc_order_key
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Order_Tracking {

	const MENU_SLUG = 'wsp-order-tracking';
	const OPTION    = 'wsp_tracking_config';
	const NONCE     = 'wsp_tracking_nonce';
	const QV        = 'wsp_track';
	const META      = '_wsp_shipments';

	/**
	 * Carriers with public tracking URL templates.
	 *
	 * @return array<string, array<string, string>>
	 */
	public static function carriers(): array {
		return array(
			'postnl'   => array( 'label' => 'PostNL', 'url' => 'https://postnl.nl/tracktrace/?B=%s' ),
			'dhl'      => array( 'label' => 'DHL', 'url' => 'https://www.dhl.com/nl-en/home/tracking.html?tracking-id=%s' ),
			'ups'      => array( 'label' => 'UPS', 'url' => 'https://www.ups.com/track?tracknum=%s' ),
			'fedex'    => array( 'label' => 'FedEx', 'url' => 'https://www.fedex.com/fedextrack/?trknbr=%s' ),
			'dpd'      => array( 'label' => 'DPD', 'url' => 'https://tracking.dpd.de/status/nl_NL/parcel/%s' ),
			'gls'      => array( 'label' => 'GLS', 'url' => 'https://gls-group.eu/EU/en/parcel-tracking?match=%s' ),
			'custom'   => array( 'label' => __( 'Other / direct link', 'wsp-elementor-product' ), 'url' => '%s' ),
		);
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 50 );
		add_shortcode( 'veltron_order_tracking', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wsp_order_tracking', array( __CLASS__, 'shortcode' ) );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_tracking_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_box' ) );
			add_action( 'woocommerce_process_shop_order_meta', array( __CLASS__, 'save_order_shipments' ), 40, 1 );
			add_action( 'admin_enqueue_scripts', array( __CLASS__, 'admin_assets' ) );
			return;
		}
		add_action( 'init', array( __CLASS__, 'maybe_render_direct' ), 6 );
		add_action( 'woocommerce_order_details_after_order_table', array( __CLASS__, 'account_link' ), 20, 1 );
		add_filter( 'woocommerce_email_after_order_table', array( __CLASS__, 'email_tracking' ), 30, 4 );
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
			__( 'Order Tracking', 'wsp-elementor-product' ),
			__( 'Order Tracking', 'wsp-elementor-product' ),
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
				'enabled'     => 'yes',
				'require_email' => 'yes',
				'title'       => __( 'Track your order', 'wsp-elementor-product' ),
				'steps'       => "Order confirmed|Being prepared|Shipped|Out for delivery|Delivered",
				'help'        => __( 'Enter the order number from your confirmation e-mail, and the e-mail address you ordered with.', 'wsp-elementor-product' ),
				'accent'      => '#ad8348',
			)
		);
	}

	/**
	 * Steps as an array.
	 *
	 * @param array<string, mixed> $cfg Config.
	 * @return array<int, string>
	 */
	public static function steps( array $cfg ): array {
		$steps = array_filter( array_map( 'trim', explode( '|', (string) $cfg['steps'] ) ) );
		return array_values( $steps );
	}

	/**
	 * Shipments stored on an order.
	 *
	 * @param \WC_Order $order Order.
	 * @return array<int, array<string, string>>
	 */
	public static function shipments( \WC_Order $order ): array {
		$raw = $order->get_meta( self::META, true );
		return is_array( $raw ) ? $raw : array();
	}

	/**
	 * Tracking URL for a carrier + number.
	 *
	 * @param string $carrier Carrier key.
	 * @param string $number  Tracking number.
	 */
	public static function tracking_url( string $carrier, string $number ): string {
		$carriers = self::carriers();
		if ( ! isset( $carriers[ $carrier ] ) ) {
			return '';
		}
		$template = (string) $carriers[ $carrier ]['url'];
		return false !== strpos( $template, '%s' ) ? sprintf( $template, rawurlencode( $number ) ) : $template;
	}

	/**
	 * Compute the current step index from the order state.
	 *
	 * @param \WC_Order $order Order.
	 * @return int 0-based index.
	 */
	public static function current_step( \WC_Order $order ): int {
		if ( $order->get_date_completed() || $order->has_status( 'completed' ) ) {
			return 4;
		}
		$shipments = self::shipments( $order );
		$has_track = false;
		foreach ( $shipments as $shipment ) {
			if ( ! empty( $shipment['number'] ) ) {
				$has_track = true;
			}
		}
		if ( $order->has_status( array( 'shipped' ) ) || $has_track ) {
			return 2;
		}
		if ( $order->has_status( array( 'processing' ) ) ) {
			return 1;
		}
		if ( $order->has_status( array( 'on-hold', 'wsp-preordered', 'pending' ) ) ) {
			return 0;
		}
		if ( $order->has_status( array( 'cancelled', 'refunded', 'failed' ) ) ) {
			return -1;
		}
		return 1;
	}

	/**
	 * Direct link handler (?wsp_track=1&order=…&key=…).
	 */
	public static function maybe_render_direct(): void {
		if ( empty( $_GET[ self::QV ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$order_id = absint( $_GET['order'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$key      = sanitize_text_field( wp_unslash( (string) ( $_GET['key'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order    = $order_id > 0 ? wc_get_order( $order_id ) : null;

		if ( ! $order || ! hash_equals( (string) $order->get_order_key(), $key ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}
		$html = self::render_timeline( $order );
		wp_die( // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			$html,
			esc_html__( 'Order tracking', 'wsp-elementor-product' ),
			array( 'response' => 200 )
		);
	}

	/**
	 * Build the timeline markup.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function render_timeline( \WC_Order $order ): string {
		$cfg   = self::config();
		$steps = self::steps( $cfg );
		$index = self::current_step( $order );
		$ver   = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-order-tracking', WSP_PLUGIN_URL . 'assets/css/wsp-order-tracking.css', array(), $ver );

		ob_start();
		?>
		<div class="wsp-track" style="--wsp-track-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>">
			<header class="wsp-track-head">
				<span class="wsp-track-kicker"><?php esc_html_e( 'Order', 'wsp-elementor-product' ); ?></span>
				<h1>#<?php echo esc_html( $order->get_order_number() ); ?></h1>
				<p>
					<?php
					echo esc_html( sprintf( /* translators: %s: date */ __( 'Placed %s', 'wsp-elementor-product' ), $order->get_date_created() ? date_i18n( get_option( 'date_format' ), $order->get_date_created()->getTimestamp() ) : '—' ) );
					echo ' · ' . wp_kses_post( $order->get_formatted_order_total() );
					?>
				</p>
			</header>

			<?php if ( $index < 0 ) : ?>
				<p class="wsp-track-cancelled"><?php echo esc_html( sprintf( /* translators: %s: status */ __( 'This order is %s.', 'wsp-elementor-product' ), wc_get_order_status_name( $order->get_status() ) ) ); ?></p>
			<?php else : ?>
				<ol class="wsp-track-steps">
					<?php foreach ( $steps as $i => $step ) : ?>
						<li class="<?php echo $i < $index ? 'is-done' : ( $i === $index ? 'is-current' : '' ); ?>">
							<span class="wsp-track-dot"><?php echo $i < $index ? '✓' : ( $i + 1 ); ?></span>
							<span class="wsp-track-label"><?php echo esc_html( $step ); ?></span>
						</li>
					<?php endforeach; ?>
				</ol>
			<?php endif; ?>

			<?php $shipments = self::shipments( $order ); ?>
			<?php if ( ! empty( $shipments ) ) : ?>
				<div class="wsp-track-shipments">
					<h2><?php esc_html_e( 'Parcels', 'wsp-elementor-product' ); ?></h2>
					<?php foreach ( $shipments as $shipment ) : ?>
						<?php $carrier = (string) ( $shipment['carrier'] ?? 'postnl' ); ?>
						<div class="wsp-track-parcel">
							<div>
								<strong><?php echo esc_html( self::carriers()[ $carrier ]['label'] ?? $carrier ); ?></strong>
								<span><?php echo esc_html( (string) ( $shipment['number'] ?? '' ) ); ?></span>
							</div>
							<?php $url = self::tracking_url( $carrier, (string) ( $shipment['number'] ?? '' ) ); ?>
							<?php if ( '' !== $url ) : ?>
								<a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer" class="wsp-track-link"><?php esc_html_e( 'Track parcel', 'wsp-elementor-product' ); ?> →</a>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>

			<div class="wsp-track-items">
				<h2><?php esc_html_e( 'What is in the box', 'wsp-elementor-product' ); ?></h2>
				<?php foreach ( $order->get_items() as $item ) : ?>
					<div class="wsp-track-item">
						<span><?php echo esc_html( $item->get_name() ); ?> × <?php echo (int) $item->get_quantity(); ?></span>
						<strong><?php echo wp_kses_post( wc_price( (float) $item->get_total(), array( 'currency' => $order->get_currency() ) ) ); ?></strong>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Public tracking form + result.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return '';
		}
		$atts = shortcode_atts( array( 'order' => '' ), (array) $atts, 'veltron_order_tracking' );

		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-order-tracking', WSP_PLUGIN_URL . 'assets/css/wsp-order-tracking.css', array(), $ver );
		wp_enqueue_script( 'wsp-order-tracking', WSP_PLUGIN_URL . 'assets/js/wsp-order-tracking.js', array(), $ver, true );

		$order_id = '' !== (string) $atts['order'] ? absint( $atts['order'] ) : absint( $_GET['order'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$email    = sanitize_email( wp_unslash( (string) ( $_GET['email'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$order    = null;

		if ( $order_id > 0 ) {
			$candidate = wc_get_order( $order_id );
			$owns      = $candidate && (
				( is_user_logged_in() && (int) $candidate->get_customer_id() === get_current_user_id() )
				|| ( '' !== $email && strtolower( $email ) === strtolower( (string) $candidate->get_billing_email() ) )
				|| ( ! empty( $_GET['key'] ) && hash_equals( (string) $candidate->get_order_key(), sanitize_text_field( wp_unslash( (string) $_GET['key'] ) ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			);
			if ( $owns ) {
				$order = $candidate;
			}
		}

		ob_start();
		if ( $order ) {
			echo self::render_timeline( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} else {
			?>
			<div class="wsp-track is-form" style="--wsp-track-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>">
				<h2><?php echo esc_html( (string) $cfg['title'] ); ?></h2>
				<p><?php echo esc_html( (string) $cfg['help'] ); ?></p>
				<form class="wsp-track-form" method="get" action="">
					<label>
						<span><?php esc_html_e( 'Order number', 'wsp-elementor-product' ); ?></span>
						<input type="text" name="order" value="<?php echo esc_attr( $order_id > 0 ? (string) $order_id : '' ); ?>" placeholder="1234" required />
					</label>
					<?php if ( 'yes' === (string) $cfg['require_email'] ) : ?>
						<label>
							<span><?php esc_html_e( 'Billing e-mail', 'wsp-elementor-product' ); ?></span>
							<input type="email" name="email" value="<?php echo esc_attr( $email ); ?>" placeholder="you@example.com" required />
						</label>
					<?php endif; ?>
					<button type="submit"><?php esc_html_e( 'Track', 'wsp-elementor-product' ); ?></button>
				</form>
				<?php if ( $order_id > 0 ) : ?>
					<p class="wsp-track-error"><?php esc_html_e( 'We could not match that order and e-mail. Please check the confirmation e-mail.', 'wsp-elementor-product' ); ?></p>
				<?php endif; ?>
			</div>
			<?php
		}
		return (string) ob_get_clean();
	}

	/**
	 * "Track this order" link on the account order view.
	 *
	 * @param \WC_Order $order Order.
	 */
	public static function account_link( $order ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$url = add_query_arg(
			array(
				self::QV   => 1,
				'order'    => $order->get_id(),
				'key'      => $order->get_order_key(),
			),
			home_url( '/' )
		);
		echo '<p class="wsp-track-account"><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Track this order', 'wsp-elementor-product' ) . '</a></p>';
	}

	/**
	 * Tracking link in transactional e-mails.
	 *
	 * @param \WC_Order $order Order.
	 * @param bool      $sent_to_admin Sent to admin.
	 * @param bool      $plain_text    Plain.
	 * @param mixed     $email         Email.
	 */
	public static function email_tracking( $order, $sent_to_admin = false, $plain_text = false, $email = null ) {
		if ( ! $order instanceof \WC_Order || $sent_to_admin ) {
			return;
		}
		$url = add_query_arg(
			array(
				self::QV => 1,
				'order'  => $order->get_id(),
				'key'    => $order->get_order_key(),
			),
			home_url( '/' )
		);
		if ( $plain_text ) {
			echo "\n" . esc_url( $url ) . "\n";
			return;
		}
		echo '<p style="margin:18px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#1f1d1b;color:#fff;border-radius:999px;padding:11px 22px;text-decoration:none;font-size:14px">' .
			esc_html__( 'Track your order', 'wsp-elementor-product' ) . '</a></p>';
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Assets for the order edit screen.
	 *
	 * @param string $hook Hook.
	 */
	public static function admin_assets( $hook ): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		wp_enqueue_script( 'wsp-tracking-admin', WSP_PLUGIN_URL . 'assets/js/wsp-tracking-admin.js', array( 'jquery' ), WSP_VERSION . '.1', true );
	}

	/**
	 * Meta box on the order screen.
	 */
	public static function add_meta_box(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true ) ) {
			return;
		}
		add_meta_box(
			'wsp_tracking_shipments',
			__( 'Parcels & tracking', 'wsp-elementor-product' ),
			array( __CLASS__, 'render_meta_box' ),
			$screen->id,
			'side',
			'high'
		);
	}

	/**
	 * Meta box markup.
	 *
	 * @param \WP_Post $post Post.
	 */
	public static function render_meta_box( $post ): void {
		$order = wc_get_order( $post instanceof \WP_Post ? $post->ID : (int) $post );
		if ( ! $order ) {
			return;
		}
		wp_nonce_field( self::NONCE, 'wsp_tracking_nonce_field' );
		$shipments = self::shipments( $order );
		?>
		<div class="wsp-trk-admin">
			<p class="description"><?php esc_html_e( 'Add one row per parcel. The customer sees these on the tracking page.', 'wsp-elementor-product' ); ?></p>
			<div id="wsp-trk-rows">
				<?php
				$rows = ! empty( $shipments ) ? $shipments : array( array( 'carrier' => 'postnl', 'number' => '' ) );
				foreach ( $rows as $i => $shipment ) :
					?>
					<p class="wsp-trk-row">
						<select name="wsp_shipment[<?php echo (int) $i; ?>][carrier]">
							<?php foreach ( self::carriers() as $key => $carrier ) : ?>
								<option value="<?php echo esc_attr( $key ); ?>" <?php selected( (string) ( $shipment['carrier'] ?? 'postnl' ), $key ); ?>><?php echo esc_html( $carrier['label'] ); ?></option>
							<?php endforeach; ?>
						</select>
						<input type="text" name="wsp_shipment[<?php echo (int) $i; ?>][number]" value="<?php echo esc_attr( (string) ( $shipment['number'] ?? '' ) ); ?>" placeholder="<?php esc_attr_e( 'Tracking number or URL', 'wsp-elementor-product' ); ?>" />
					</p>
				<?php endforeach; ?>
			</div>
			<p><button type="button" class="button" id="wsp-trk-add"><?php esc_html_e( '+ Add parcel', 'wsp-elementor-product' ); ?></button></p>
		</div>
		<?php
	}

	/**
	 * Persist shipments.
	 *
	 * @param int $order_id Order id.
	 */
	public static function save_order_shipments( $order_id ): void {
		if ( ! isset( $_POST['wsp_tracking_nonce_field'] ) || ! wp_verify_nonce( sanitize_key( wp_unslash( (string) $_POST['wsp_tracking_nonce_field'] ) ), self::NONCE ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_shop_orders' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$raw   = isset( $_POST['wsp_shipment'] ) ? (array) wp_unslash( $_POST['wsp_shipment'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$clean = array();
		foreach ( $raw as $row ) {
			$number = trim( sanitize_text_field( (string) ( $row['number'] ?? '' ) ) );
			if ( '' === $number ) {
				continue;
			}
			$carrier = sanitize_key( (string) ( $row['carrier'] ?? 'postnl' ) );
			if ( ! isset( self::carriers()[ $carrier ] ) ) {
				$carrier = 'custom';
			}
			$clean[] = array( 'carrier' => $carrier, 'number' => $number );
		}
		$order->update_meta_data( self::META, array_slice( $clean, 0, 6 ) );
		$order->save();
		if ( ! empty( $clean ) && $order->has_status( 'processing' ) ) {
			$order->add_order_note( __( 'Tracking added — the customer can now follow the parcel.', 'wsp-elementor-product' ) );
		}
	}

	/**
	 * Save config.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		$cfg['title']    = Suite_Util::post_string( 'title', (string) $cfg['title'] );
		$cfg['help']     = Suite_Util::post_textarea( 'help' );
		$cfg['steps']    = Suite_Util::post_string( 'steps', (string) $cfg['steps'] );
		$cfg['accent']   = sanitize_hex_color( Suite_Util::post_string( 'accent', '#ad8348' ) ) ?: '#ad8348';
		foreach ( array( 'enabled', 'require_email' ) as $flag ) {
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
		wp_enqueue_style( 'wsp-order-tracking', WSP_PLUGIN_URL . 'assets/css/wsp-order-tracking.css', array( 'wsp-suite' ), $ver );

		$with_tracking = array();
		$orders = wc_get_orders( array( 'limit' => 60, 'status' => array( 'processing', 'completed' ), 'orderby' => 'date', 'order' => 'DESC' ) );
		foreach ( (array) $orders as $order ) {
			if ( ! empty( self::shipments( $order ) ) ) {
				$with_tracking[] = $order;
			}
			if ( count( $with_tracking ) >= 12 ) {
				break;
			}
		}

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Order Tracking', 'wsp-elementor-product' ),
			__( 'A public tracking page with a real step timeline plus per-parcel carrier links, linked from e-mails and the account area.', 'wsp-elementor-product' ),
			__( 'Customers', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wsp_tracking_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Page copy', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Title', 'wsp-elementor-product' ), 'title', $cfg['title'] );
							Suite_Util::field( __( 'Accent', 'wsp-elementor-product' ), 'accent', $cfg['accent'], array( 'type' => 'color' ) );
							?>
						</div>
						<label class="wsp-suite-field wsp-suite-field-full">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Help text', 'wsp-elementor-product' ); ?></span>
							<textarea name="help" rows="2"><?php echo esc_textarea( (string) $cfg['help'] ); ?></textarea>
						</label>
						<label class="wsp-suite-field wsp-suite-field-full" style="margin-top:10px">
							<span class="wsp-suite-field-label"><?php esc_html_e( 'Timeline steps (pipe separated)', 'wsp-elementor-product' ); ?></span>
							<input type="text" name="steps" value="<?php echo esc_attr( (string) $cfg['steps'] ); ?>" />
						</label>
						<div class="wsp-suite-actions" style="border:0;padding:0;gap:16px">
							<?php
							Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Tracking page enabled', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'require_email', 'yes' === (string) $cfg['require_email'], __( 'Require the billing e-mail', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>

					<div class="wsp-suite-card is-flush">
						<div class="wsp-suite-card-head"><h2 style="margin:0"><?php esc_html_e( 'Orders with parcels', 'wsp-elementor-product' ); ?></h2></div>
						<?php if ( empty( $with_tracking ) ) : ?>
							<div style="padding:20px"><div class="wsp-suite-empty"><?php esc_html_e( 'No tracking numbers added yet. Open an order and use the “Parcels & tracking” box.', 'wsp-elementor-product' ); ?></div></div>
						<?php else : ?>
							<table class="wsp-suite-table">
								<thead><tr><th><?php esc_html_e( 'Order', 'wsp-elementor-product' ); ?></th><th><?php esc_html_e( 'Parcels', 'wsp-elementor-product' ); ?></th><th></th></tr></thead>
								<tbody>
									<?php foreach ( $with_tracking as $order ) : ?>
										<tr>
											<td><strong>#<?php echo esc_html( $order->get_order_number() ); ?></strong><span class="wsp-suite-hint"><?php echo esc_html( $order->get_billing_email() ); ?></span></td>
											<td class="is-num"><?php echo count( self::shipments( $order ) ); ?></td>
											<td class="is-actions">
												<a class="wsp-suite-btn" href="<?php echo esc_url( $order->get_edit_order_url() ); ?>"><?php esc_html_e( 'Open order', 'wsp-elementor-product' ); ?></a>
												<a class="wsp-suite-btn" target="_blank" rel="noopener" href="<?php echo esc_url( add_query_arg( array( self::QV => 1, 'order' => $order->get_id(), 'key' => $order->get_order_key() ), home_url( '/' ) ) ); ?>"><?php esc_html_e( 'Preview', 'wsp-elementor-product' ); ?></a>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						<?php endif; ?>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Place it', 'wsp-elementor-product' ); ?></h3>
						<p><code class="wsp-suite-code">[veltron_order_tracking]</code></p>
						<p class="wsp-suite-hint"><?php esc_html_e( 'Also works as a direct link from any e-mail:', 'wsp-elementor-product' ); ?></p>
						<p><code class="wsp-suite-code" style="word-break:break-all"><?php echo esc_html( add_query_arg( array( self::QV => 1, 'order' => '123', 'key' => 'wc_order_…' ), home_url( '/' ) ) ); ?></code></p>
					</div>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Carriers', 'wsp-elementor-product' ); ?></h3>
						<p class="wsp-suite-hint"><?php echo esc_html( implode( ' · ', array_map( static function ( $carrier ) { return (string) $carrier['label']; }, self::carriers() ) ) ); ?></p>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save tracking settings', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
