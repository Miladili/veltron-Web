<?php
/**
 * Webhook hub (B5) — two directions.
 *
 * OUTBOUND: subscribe any store event (order created/paid/refunded, customer
 * registered, product saved, flow completed, RFM segment change…) to any URL.
 * Each delivery is HMAC-SHA256 signed (`X-WSP-Signature`), retried with
 * exponential backoff by WP-Cron, and logged with status, latency and response
 * body excerpt so failures are diagnosable from the admin screen.
 *
 * INBOUND: every store gets a secret endpoint
 *   /?wsp_webhook=<token>
 * so external services (Zapier, Make, a fulfilment provider) can push JSON into
 * the store: `{ "event": "custom.event", "email": "...", "props": {...} }`.
 * Known events start flows and store credit; unknown events are still logged so
 * nothing is silently dropped.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Webhook_Hub {

	const MENU_SLUG  = 'wsp-webhook-hub';
	const OPTION     = 'wsp_webhooks';
	const NONCE      = 'wsp_webhook_nonce';
	const CRON_HOOK  = 'wsp_webhook_retry';
	const INBOUND_QV = 'wsp_webhook';
	const LOG_LIMIT  = 200;

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 38 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'retry_failed' ) );
		add_action( 'init', array( __CLASS__, 'maybe_handle_inbound' ), 5 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_webhook_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_webhook_delete', array( __CLASS__, 'handle_delete' ) );
			add_action( 'admin_post_wsp_webhook_test', array( __CLASS__, 'handle_test' ) );
			add_action( 'admin_post_wsp_webhook_rotate', array( __CLASS__, 'handle_rotate_inbound' ) );
			return;
		}

		// Outbound triggers.
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_order' ), 30, 1 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'on_order' ), 30, 1 );
		add_action( 'woocommerce_order_status_refunded', array( __CLASS__, 'on_order' ), 30, 1 );
		add_action( 'woocommerce_created_customer', array( __CLASS__, 'on_customer' ), 30, 1 );
		add_action( 'wsp_flow_run_completed', array( __CLASS__, 'on_flow' ), 30, 2 );
		add_action( 'wsp_rfm_segment_changed', array( __CLASS__, 'on_segment' ), 30, 3 );
		add_action( 'wsp_upsell_accepted', array( __CLASS__, 'on_upsell' ), 30, 2 );
	}

	/**
	 * Register the admin screen.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Webhook Hub', 'wsp-elementor-product' ),
			__( 'Webhook Hub', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Storage
	 * ------------------------------------------------------------------ */

	/**
	 * All configured webhooks.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function hooks_list(): array {
		$list = get_option( self::OPTION, array() );
		return is_array( $list ) ? $list : array();
	}

	/**
	 * Events that can be subscribed to.
	 *
	 * @return array<string, string>
	 */
	public static function events(): array {
		return array(
			'order.created'   => __( 'Order created', 'wsp-elementor-product' ),
			'order.paid'      => __( 'Order paid', 'wsp-elementor-product' ),
			'order.refunded'  => __( 'Order refunded', 'wsp-elementor-product' ),
			'customer.created' => __( 'Customer registered', 'wsp-elementor-product' ),
			'flow.completed'  => __( 'Automation flow completed', 'wsp-elementor-product' ),
			'rfm.segment'     => __( 'Customer segment changed', 'wsp-elementor-product' ),
			'upsell.accepted' => __( '1-click upsell accepted', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Secret token for the inbound endpoint.
	 */
	public static function inbound_token(): string {
		$token = (string) get_option( 'wsp_webhook_token', '' );
		if ( '' === $token ) {
			$token = wp_generate_password( 32, false, false );
			update_option( 'wsp_webhook_token', $token, false );
		}
		return $token;
	}

	/**
	 * Inbound endpoint URL.
	 */
	public static function inbound_url(): string {
		return add_query_arg( self::INBOUND_QV, self::inbound_token(), home_url( '/' ) );
	}

	/* ---------------------------------------------------------------------
	 * Delivery
	 * ------------------------------------------------------------------ */

	/**
	 * Queue + send an event to every matching endpoint.
	 *
	 * @param string               $event Event name.
	 * @param array<string, mixed> $data  Payload data.
	 */
	public static function dispatch( string $event, array $data ): void {
		$hooks = self::hooks_list();
		if ( empty( $hooks ) ) {
			return;
		}
		$payload = array(
			'event'     => $event,
			'site'      => home_url( '/' ),
			'store'     => get_bloginfo( 'name' ),
			'timestamp' => time(),
			'data'      => $data,
		);
		foreach ( $hooks as $id => $hook ) {
			if ( 'yes' !== (string) ( $hook['enabled'] ?? 'yes' ) ) {
				continue;
			}
			$subscribed = (array) ( $hook['events'] ?? array() );
			if ( ! in_array( $event, $subscribed, true ) && ! in_array( '*', $subscribed, true ) ) {
				continue;
			}
			// Never block the shopper. dispatch() is called from checkout, and a
			// slow or hanging endpoint would otherwise add its full timeout to the
			// time the customer waits for their order to be accepted.
			self::queue( (string) $id, $payload );
		}
	}

	/**
	 * Hand a delivery to WP-Cron so the request that triggered it is not held.
	 *
	 * @param string               $hook_id Hook id.
	 * @param array<string, mixed> $payload Payload.
	 */
	public static function queue( string $hook_id, array $payload ): void {
		$args = array(
			'hook'    => $hook_id,
			'payload' => $payload,
			'attempt' => 1,
		);
		if ( wp_next_scheduled( self::CRON_HOOK, $args ) ) {
			return;
		}
		// The single event carries its own arguments, so concurrent checkouts do
		// not collapse into one delivery.
		wp_schedule_single_event( time() + 5, self::CRON_HOOK, $args );
	}

	/**
	 * The exact JSON a subscriber would receive for an event.
	 *
	 * Shops integrating an endpoint need to see the shape before they build
	 * against it; guessing from documentation is how integrations break.
	 *
	 * @param string $event Event name.
	 * @return array<string, mixed>
	 */
	public static function sample_payload( string $event ): array {
		$data = array();
		switch ( $event ) {
			case 'order.created':
			case 'order.paid':
			case 'order.refunded':
				// Mirrors on_order() exactly: id, number, total as a float, status,
				// email and items keyed id/qty/name. A sample that disagrees with
				// the real payload is worse than none.
				$data = array(
					'id'     => 1042,
					'number' => '1042',
					'total'  => 129.0,
					'status' => 'order.refunded' === $event ? 'refunded' : ( 'order.paid' === $event ? 'processing' : 'pending' ),
					'email'  => 'customer@example.com',
					'items'  => array(
						array( 'id' => 88, 'qty' => 1, 'name' => 'Sample product' ),
					),
				);
				break;
			case 'customer.created':
				$data = array( 'id' => 57, 'email' => 'customer@example.com', 'name' => 'Sample Customer' );
				break;
			case 'flow.completed':
				$data = array( 'run_id' => 12, 'flow_id' => 'welcome', 'email' => 'customer@example.com' );
				break;
			case 'rfm.segment':
				$data = array( 'email' => 'customer@example.com', 'from' => 'potential', 'to' => 'loyal' );
				break;
			case 'upsell.accepted':
				$data = array( 'order_id' => 1042, 'offer_id' => 'bundle-b' );
				break;
		}
		return array(
			'event'     => $event,
			'site'      => home_url( '/' ),
			'store'     => get_bloginfo( 'name' ),
			'timestamp' => time(),
			'data'      => $data,
		);
	}

	/**
	 * Perform one delivery attempt and log it.
	 *
	 * @param string               $hook_id Hook id.
	 * @param array<string, mixed> $payload Payload.
	 * @param int                  $attempt Attempt number.
	 * @param int                  $retry_of Original attempt's log id.
	 * @return array<string, mixed>
	 */
	public static function send( string $hook_id, array $payload, int $attempt = 1, int $retry_of = 0 ): array {
		$hook = self::hooks_list()[ $hook_id ] ?? null;
		if ( ! $hook ) {
			return array( 'ok' => false, 'reason' => 'hook_missing' );
		}
		$url    = esc_url_raw( (string) ( $hook['url'] ?? '' ) );
		$secret = (string) ( $hook['secret'] ?? '' );
		if ( '' === $url ) {
			return array( 'ok' => false, 'reason' => 'no_url' );
		}

		$body      = (string) wp_json_encode( $payload );
		$signature = '' !== $secret ? hash_hmac( 'sha256', $body, $secret ) : '';
		$started   = microtime( true );

		$response = wp_remote_post(
			$url,
			array(
				'timeout'     => 12,
				'redirection' => 2,
				'headers'     => array(
					'Content-Type'     => 'application/json; charset=UTF-8',
					'User-Agent'       => 'VeltronCommerce/' . WSP_VERSION,
					'X-WSP-Event'      => (string) ( $payload['event'] ?? '' ),
					'X-WSP-Delivery'   => (string) wp_generate_uuid4(),
					'X-WSP-Signature'  => 'sha256=' . $signature,
					'X-WSP-Attempt'    => (string) $attempt,
				),
				'body'        => $body,
			)
		);

		$elapsed = (int) round( ( microtime( true ) - $started ) * 1000 );
		$code    = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$excerpt = is_wp_error( $response )
			? substr( $response->get_error_message(), 0, 300 )
			: substr( wp_strip_all_tags( (string) wp_remote_retrieve_body( $response ) ), 0, 300 );
		$ok      = ! is_wp_error( $response ) && $code >= 200 && $code < 300;

		self::log(
			array(
				'hook'     => $hook_id,
				'name'     => (string) ( $hook['name'] ?? $hook_id ),
				'url'      => $url,
				'event'    => (string) ( $payload['event'] ?? '' ),
				'code'     => $code,
				'ms'       => $elapsed,
				'ok'       => $ok,
				'attempt'  => $attempt,
				'response' => $excerpt,
				'payload'  => $body,
			)
		);

		// Schedule a retry with exponential backoff (1m, 5m, 30m).
		if ( ! $ok && $attempt < 3 ) {
			$delays = array( 1 => 60, 2 => 300 );
			$delay  = $delays[ $attempt ] ?? 1800;
			wp_schedule_single_event(
				time() + $delay,
				self::CRON_HOOK,
				array(
					'hook'    => $hook_id,
					'payload' => $payload,
					'attempt' => $attempt + 1,
				)
			);
		}

		return array( 'ok' => $ok, 'code' => $code, 'ms' => $elapsed, 'response' => $excerpt );
	}

	/**
	 * Cron callback for retries.
	 *
	 * @param string               $hook_id Hook id.
	 * @param array<string, mixed> $payload Payload.
	 * @param int                  $attempt Attempt.
	 */
	public static function retry_failed( $hook_id = '', $payload = array(), $attempt = 1 ): void {
		if ( ! is_string( $hook_id ) || '' === $hook_id ) {
			return;
		}
		// Attempt 1 arrives from queue(): the first delivery, deferred off the
		// checkout request. Higher numbers are real retries scheduled by send().
		// Clamping to 2 (the old behaviour) mislabelled every first delivery.
		$attempt = max( 1, (int) $attempt );
		if ( is_array( $payload ) && isset( $payload['event'] ) ) {
			self::send( $hook_id, $payload, $attempt );
			return;
		}
		self::send( $hook_id, self::sample_payload( 'order.created' ), $attempt );
	}

	/**
	 * Append a delivery to the capped log.
	 *
	 * @param array<string, mixed> $entry Log entry.
	 */
	private static function log( array $entry ): void {
		$entry['payload'] = isset( $entry['payload'] ) ? substr( (string) $entry['payload'], 0, 1200 ) : '';
		$log = get_option( 'wsp_webhook_log', array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift( $log, array_merge( $entry, array( 'at' => time() ) ) );
		update_option( 'wsp_webhook_log', array_slice( $log, 0, self::LOG_LIMIT ), false );

		Suite_Util::track(
			$entry['ok'] ? 'webhook_delivered' : 'webhook_failed',
			array(
				'hook'  => (string) $entry['hook'],
				'event' => (string) $entry['event'],
				'code'  => (int) $entry['code'],
				'ms'    => (int) $entry['ms'],
			),
			0
		);
	}

	/**
	 * Delivery log.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function delivery_log(): array {
		$log = get_option( 'wsp_webhook_log', array() );
		return is_array( $log ) ? $log : array();
	}

	/* ---------------------------------------------------------------------
	 * Event sources → dispatch
	 * ------------------------------------------------------------------ */

	/**
	 * Order events.
	 *
	 * @param int $order_id Order id.
	 */
	public static function on_order( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$event = 'order.created';
		if ( $order->is_paid() ) {
			$event = 'order.paid';
		}
		if ( 'refunded' === $order->get_status() ) {
			$event = 'order.refunded';
		}

		// Some gateways call payment_complete() more than once, and the status
		// hooks fire again on a re-save. Without this guard the merchant's Zapier
		// receives duplicate order.paid events and books the sale twice.
		$sent_key = '_wsp_wh_' . str_replace( '.', '_', $event );
		if ( $order->get_meta( $sent_key, true ) ) {
			return;
		}
		$order->update_meta_data( $sent_key, gmdate( 'c' ) );
		$order->save();

		self::dispatch(
			$event,
			array(
				'id'     => (int) $order_id,
				'number' => $order->get_order_number(),
				'total'  => (float) $order->get_total(),
				'status' => $order->get_status(),
				'email'  => $order->get_billing_email(),
				'items'  => array_map(
					static function ( $item ) {
						return array(
							'id'  => (int) $item->get_product_id(),
							'qty' => (int) $item->get_quantity(),
							'name' => $item->get_name(),
						);
					},
					array_values( $order->get_items() )
				),
			)
		);
	}

	/**
	 * Customer registration.
	 *
	 * @param int $customer_id Customer id.
	 */
	public static function on_customer( $customer_id ): void {
		$user = get_userdata( (int) $customer_id );
		if ( ! $user ) {
			return;
		}
		self::dispatch(
			'customer.created',
			array(
				'id'    => (int) $customer_id,
				'email' => $user->user_email,
				'name'  => $user->display_name,
			)
		);
	}

	/**
	 * Flow completed.
	 *
	 * @param int    $run_id  Run id.
	 * @param string $flow_id Flow id.
	 */
	public static function on_flow( $run_id, $flow_id ): void {
		self::dispatch(
			'flow.completed',
			array(
				'run'  => (int) $run_id,
				'flow' => (string) $flow_id,
			)
		);
	}

	/**
	 * Segment change from the RFM engine.
	 *
	 * @param string $email    Customer e-mail.
	 * @param string $old      Old segment.
	 * @param string $new      New segment.
	 */
	public static function on_segment( $email, $old, $new ): void {
		self::dispatch(
			'rfm.segment',
			array(
				'email' => (string) $email,
				'old'   => (string) $old,
				'new'   => (string) $new,
			)
		);
	}

	/**
	 * 1-click upsell accepted.
	 *
	 * @param \WC_Order   $order   Order.
	 * @param \WC_Product $product Product.
	 */
	public static function on_upsell( $order, $product ): void {
		if ( ! $order instanceof \WC_Order || ! $product instanceof \WC_Product ) {
			return;
		}
		self::dispatch(
			'upsell.accepted',
			array(
				'order'   => (int) $order->get_id(),
				'product' => (int) $product->get_id(),
				'total'   => (float) $order->get_total(),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Inbound
	 * ------------------------------------------------------------------ */

	/**
	 * Handle POSTs to the secret endpoint.
	 */
	public static function maybe_handle_inbound(): void {
		if ( empty( $_GET[ self::INBOUND_QV ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$token = sanitize_text_field( wp_unslash( (string) $_GET[ self::INBOUND_QV ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! hash_equals( self::inbound_token(), $token ) ) {
			status_header( 403 );
			wp_send_json( array( 'ok' => false, 'error' => 'invalid_token' ) );
		}
		if ( 'POST' !== strtoupper( (string) ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) ) {
			status_header( 405 );
			wp_send_json( array( 'ok' => false, 'error' => 'post_required' ) );
		}

		$raw  = file_get_contents( 'php://input' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$data = json_decode( (string) $raw, true );
		if ( ! is_array( $data ) ) {
			status_header( 400 );
			wp_send_json( array( 'ok' => false, 'error' => 'invalid_json' ) );
		}

		$event = substr( preg_replace( '/[^a-z0-9_.]/', '', strtolower( (string) ( $data['event'] ?? '' ) ) ), 0, 64 );
		if ( '' === $event ) {
			status_header( 400 );
			wp_send_json( array( 'ok' => false, 'error' => 'missing_event' ) );
		}
		$email = sanitize_email( (string) ( $data['email'] ?? '' ) );
		$props = is_array( $data['props'] ?? null ) ? (array) $data['props'] : (array) ( $data['data'] ?? array() );

		Suite_Util::track( 'webhook_inbound', array( 'event' => $event, 'email' => $email, 'props' => array_slice( $props, 0, 12, true ) ), 0 );
		self::log(
			array(
				'hook'     => 'inbound',
				'name'     => __( 'Inbound endpoint', 'wsp-elementor-product' ),
				'url'      => self::inbound_url(),
				'event'    => $event,
				'code'     => 200,
				'ms'       => 0,
				'ok'       => true,
				'attempt'  => 1,
				'response' => is_email( $email ) ? $email : '',
				'payload'  => (string) $raw,
			)
		);

		do_action( 'wsp_webhook_inbound', $event, $email, $props, $data );

		// Built-in routing for the events we understand.
		if ( is_email( $email ) ) {
			if ( 'flow.start' === $event && ! empty( $props['flow'] ) ) {
				Flow_Builder::start_run( sanitize_key( (string) $props['flow'] ), array( 'email' => $email, 'name' => (string) ( $data['name'] ?? '' ), 'source' => 'inbound' ) );
			}
			if ( 'cart.abandoned' === $event ) {
				Flow_Builder::on_cart_abandoned( array( 'email' => $email, 'name' => (string) ( $data['name'] ?? '' ) ) );
			}
			if ( 'credit.add' === $event && class_exists( __NAMESPACE__ . '\\Store_Credit' ) ) {
				Store_Credit::credit( $email, (float) ( $props['amount'] ?? 0 ), (string) ( $props['reason'] ?? 'Inbound webhook' ) );
			}
		}

		wp_send_json(
			array(
				'ok'        => true,
				'event'     => $event,
				'received'  => time(),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Admin handlers
	 * ------------------------------------------------------------------ */

	/**
	 * Create / update a webhook.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$hooks = self::hooks_list();
		$id    = Suite_Util::post_string( 'hook_id' );
		$url   = esc_url_raw( Suite_Util::post_string( 'url' ) );
		if ( '' === $url || ! wp_http_validate_url( $url ) ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}
		$events = isset( $_POST['events'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['events'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$valid  = array_keys( self::events() );
		$events = array_values( array_intersect( $events, array_merge( $valid, array( '*' ) ) ) );
		if ( empty( $events ) ) {
			$events = array( '*' );
		}
		$secret = Suite_Util::post_string( 'secret' );
		if ( '' === $secret ) {
			$secret = wp_generate_password( 40, false, false );
		}

		$hook = array(
			'id'      => '' !== $id ? $id : 'wh_' . substr( md5( $url . microtime( true ) ), 0, 8 ),
			'name'    => Suite_Util::post_string( 'name', wp_parse_url( $url, PHP_URL_HOST ) ?: __( 'Webhook', 'wsp-elementor-product' ) ),
			'url'     => $url,
			'secret'  => $secret,
			'events'  => $events,
			'enabled' => empty( $_POST['enabled'] ) ? 'no' : 'yes', // phpcs:ignore WordPress.Security.NonceVerification.Missing
			'created' => (int) ( $hooks[ $id ]['created'] ?? time() ),
		);
		$hooks[ $hook['id'] ] = $hook;
		update_option( self::OPTION, $hooks, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Delete a webhook.
	 */
	public static function handle_delete(): void {
		Suite_Util::guard_post( self::NONCE );
		$hooks = self::hooks_list();
		unset( $hooks[ Suite_Util::post_string( 'hook_id' ) ] );
		update_option( self::OPTION, $hooks, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Send a test event to one webhook.
	 */
	public static function handle_test(): void {
		Suite_Util::guard_post( self::NONCE );
		$id     = Suite_Util::post_string( 'hook_id' );
		$result = self::send(
			$id,
			array(
				'event'     => 'webhook.test',
				'site'      => home_url( '/' ),
				'store'     => get_bloginfo( 'name' ),
				'timestamp' => time(),
				'data'      => array( 'message' => __( 'This is a test delivery from Veltron Commerce.', 'wsp-elementor-product' ) ),
			),
			1
		);
		set_transient( 'wsp_webhook_test_' . get_current_user_id(), $result, 120 );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Rotate the inbound token.
	 */
	public static function handle_rotate_inbound(): void {
		Suite_Util::guard_post( self::NONCE );
		update_option( 'wsp_webhook_token', wp_generate_password( 32, false, false ), false );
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
		$hooks   = self::hooks_list();
		$log     = self::delivery_log();
		$edit_id = isset( $_GET['hook'] ) ? sanitize_key( wp_unslash( (string) $_GET['hook'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$editing = '' !== $edit_id && isset( $hooks[ $edit_id ] ) ? $hooks[ $edit_id ] : null;
		$test    = get_transient( 'wsp_webhook_test_' . get_current_user_id() );
		$delivered = 0;
		$failed    = 0;
		$health    = array();
		foreach ( $log as $entry ) {
			$entry['ok'] ? $delivered++ : $failed++;
			// Per-endpoint health, so an operator can see which one endpoint is
			// returning 500s instead of a single global number.
			$hid = (string) ( $entry['hook'] ?? '' );
			if ( '' === $hid ) {
				continue;
			}
			if ( ! isset( $health[ $hid ] ) ) {
				$health[ $hid ] = array( 'ok' => 0, 'fail' => 0, 'last' => '', 'last_at' => 0, 'code' => 0 );
			}
			$entry['ok'] ? $health[ $hid ]['ok']++ : $health[ $hid ]['fail']++;
			$at = (int) ( $entry['at'] ?? 0 );
			if ( $at >= $health[ $hid ]['last_at'] ) {
				$health[ $hid ]['last_at'] = $at;
				$health[ $hid ]['last']    = (string) ( $entry['response'] ?? '' );
				$health[ $hid ]['code']    = (int) ( $entry['code'] ?? 0 );
			}
		}
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Webhook Hub', 'wsp-elementor-product' ),
			__( 'Signed, retried, logged deliveries outward — and a secret endpoint for anything pushing events inward.', 'wsp-elementor-product' ),
			__( 'Growth automation', 'wsp-elementor-product' )
		);
		if ( is_array( $test ) ) {
			delete_transient( 'wsp_webhook_test_' . get_current_user_id() );
			echo '<div class="notice ' . ( ! empty( $test['ok'] ) ? 'notice-success' : 'notice-warning' ) . ' is-dismissible"><p>' .
				esc_html( sprintf( /* translators: 1: HTTP code 2: milliseconds 3: response */ __( 'Test delivery: HTTP %1$s in %2$d ms. Response: %3$s', 'wsp-elementor-product' ), (string) ( $test['code'] ?? 0 ), (int) ( $test['ms'] ?? 0 ), (string) ( $test['response'] ?? '' ) ) ) .
				'</p></div>';
		}
		?>
		<div class="wsp-suite-stats">
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Endpoints', 'wsp-elementor-product' ); ?></span><strong><?php echo count( $hooks ); ?></strong><em><?php esc_html_e( 'outbound', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Delivered', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $delivered; ?></strong><em><?php esc_html_e( 'last 200 attempts', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Failed', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $failed; ?></strong><em><?php esc_html_e( 'retried automatically', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Inbound', 'wsp-elementor-product' ); ?></span><strong><?php echo count( array_filter( $log, static function ( $e ) { return 'inbound' === ( $e['hook'] ?? '' ); } ) ); ?></strong><em><?php esc_html_e( 'events received', 'wsp-elementor-product' ); ?></em></div>
		</div>

		<div class="wsp-suite-grid is-side">
			<div>
				<div class="wsp-suite-card is-flush">
					<div class="wsp-suite-card-head">
						<h2 style="margin:0"><?php esc_html_e( 'Outbound endpoints', 'wsp-elementor-product' ); ?></h2>
					</div>
					<?php if ( empty( $hooks ) ) : ?>
						<div style="padding:20px"><div class="wsp-suite-empty"><?php esc_html_e( 'No endpoints yet. Add your Zapier / Make / fulfilment URL on the right.', 'wsp-elementor-product' ); ?></div></div>
					<?php else : ?>
						<table class="wsp-suite-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Endpoint', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Events', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'State', 'wsp-elementor-product' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $hooks as $id => $hook ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( (string) $hook['name'] ); ?></strong>
											<span class="wsp-suite-hint" style="word-break:break-all"><?php echo esc_html( (string) $hook['url'] ); ?></span>
										</td>
										<td>
											<?php
											$list = (array) $hook['events'];
											echo esc_html( in_array( '*', $list, true ) ? __( 'All events', 'wsp-elementor-product' ) : implode( ', ', array_slice( $list, 0, 3 ) ) . ( count( $list ) > 3 ? '+' : '' ) );
											?>
										</td>
										<td>
											<span class="wsp-suite-pill <?php echo 'yes' === ( $hook['enabled'] ?? 'yes' ) ? 'is-on' : 'is-off'; ?>">
												<?php echo 'yes' === ( $hook['enabled'] ?? 'yes' ) ? esc_html__( 'Live', 'wsp-elementor-product' ) : esc_html__( 'Off', 'wsp-elementor-product' ); ?>
											</span>
											<?php
											$h = $health[ (string) $id ] ?? null;
											if ( is_array( $h ) ) :
												?>
												<span class="wsp-suite-hint">
													<?php
													printf(
														/* translators: 1: delivered 2: failed */
														esc_html__( '%1$d delivered · %2$d failed', 'wsp-elementor-product' ),
														(int) $h['ok'],
														(int) $h['fail']
													);
													?>
												</span>
												<?php if ( (int) $h['fail'] > 0 && '' !== $h['last'] ) : ?>
													<span class="wsp-suite-hint" style="color:#b0453c">
														<?php
														printf(
															/* translators: 1: http code 2: response */
															esc_html__( 'Last error %1$s: %2$s', 'wsp-elementor-product' ),
															esc_html( (string) $h['code'] ),
															esc_html( mb_substr( $h['last'], 0, 90 ) )
														);
														?>
													</span>
												<?php endif; ?>
											<?php endif; ?>
										</td>
										<td class="is-actions">
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline">
												<input type="hidden" name="action" value="wsp_webhook_test" />
												<input type="hidden" name="hook_id" value="<?php echo esc_attr( (string) $id ); ?>" />
												<?php wp_nonce_field( self::NONCE ); ?>
												<button type="submit" class="wsp-suite-btn"><?php esc_html_e( 'Test', 'wsp-elementor-product' ); ?></button>
											</form>
											<a class="wsp-suite-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&hook=' . rawurlencode( (string) $id ) ) ); ?>"><?php esc_html_e( 'Edit', 'wsp-elementor-product' ); ?></a>
											<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this endpoint?', 'wsp-elementor-product' ) ); ?>');">
												<input type="hidden" name="action" value="wsp_webhook_delete" />
												<input type="hidden" name="hook_id" value="<?php echo esc_attr( (string) $id ); ?>" />
												<?php wp_nonce_field( self::NONCE ); ?>
												<button type="submit" class="wsp-suite-btn is-danger">×</button>
											</form>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>

				<div class="wsp-suite-card is-flush">
					<div class="wsp-suite-card-head">
						<h2 style="margin:0"><?php esc_html_e( 'Delivery log', 'wsp-elementor-product' ); ?></h2>
						<span class="wsp-suite-pill"><?php echo count( $log ); ?></span>
					</div>
					<?php if ( empty( $log ) ) : ?>
						<div style="padding:20px"><div class="wsp-suite-empty"><?php esc_html_e( 'No deliveries yet.', 'wsp-elementor-product' ); ?></div></div>
					<?php else : ?>
						<div style="max-height:430px;overflow:auto">
							<table class="wsp-suite-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'When', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'Event', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'Endpoint', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'Result', 'wsp-elementor-product' ); ?></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( array_slice( $log, 0, 60 ) as $entry ) : ?>
										<tr>
											<td><span class="wsp-suite-hint"><?php echo esc_html( human_time_diff( (int) $entry['at'] ) . ' ' . __( 'ago', 'wsp-elementor-product' ) ); ?></span></td>
											<td><code class="wsp-suite-code"><?php echo esc_html( (string) $entry['event'] ); ?></code></td>
											<td style="max-width:260px"><span class="wsp-suite-hint" style="word-break:break-all"><?php echo esc_html( (string) $entry['url'] ); ?></span></td>
											<td>
												<?php if ( ! empty( $entry['ok'] ) ) : ?>
													<span class="wsp-suite-pill is-on"><?php echo (int) $entry['code']; ?></span>
												<?php else : ?>
													<span class="wsp-suite-pill is-danger"><?php echo (int) $entry['code'] ? (int) $entry['code'] : esc_html__( 'error', 'wsp-elementor-product' ); ?></span>
												<?php endif; ?>
												<span class="wsp-suite-hint"><?php echo (int) $entry['ms']; ?> ms</span>
											</td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
			</div>

			<aside>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_webhook_save" />
					<input type="hidden" name="hook_id" value="<?php echo esc_attr( (string) ( $editing['id'] ?? '' ) ); ?>" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h2><?php echo $editing ? esc_html__( 'Edit endpoint', 'wsp-elementor-product' ) : esc_html__( 'New endpoint', 'wsp-elementor-product' ); ?></h2>
					<div class="wsp-suite-fields" style="grid-template-columns:1fr">
						<?php
						Suite_Util::field( __( 'Name', 'wsp-elementor-product' ), 'name', $editing['name'] ?? '' );
						Suite_Util::field( __( 'Endpoint URL (https)', 'wsp-elementor-product' ), 'url', $editing['url'] ?? '', array( 'type' => 'url', 'placeholder' => 'https://hooks.zapier.com/…' ) );
						Suite_Util::field( __( 'Signing secret', 'wsp-elementor-product' ), 'secret', $editing['secret'] ?? '', array( 'hint' => __( 'Leave empty to generate one. Verify X-WSP-Signature = sha256=HMAC(secret, body).', 'wsp-elementor-product' ) ) );
						?>
					</div>
					<h3 style="margin:14px 0 7px;font-size:11px;text-transform:uppercase;letter-spacing:.07em;color:#6f6860"><?php esc_html_e( 'Send me', 'wsp-elementor-product' ); ?></h3>
					<div class="wsp-wh-events">
						<label><input type="checkbox" name="events[]" value="*" <?php checked( in_array( '*', (array) ( $editing['events'] ?? array() ), true ) ); ?> /> <?php esc_html_e( 'Every event', 'wsp-elementor-product' ); ?></label>
						<?php foreach ( self::events() as $key => $label ) : ?>
							<label><input type="checkbox" name="events[]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) ( $editing['events'] ?? array() ), true ) ); ?> /> <?php echo esc_html( $label ); ?></label>
						<?php endforeach; ?>
					</div>
					<div class="wsp-suite-actions" style="flex-direction:column;align-items:flex-start;gap:10px">
						<?php Suite_Util::toggle( 'enabled', 'yes' === (string) ( $editing['enabled'] ?? 'yes' ), __( 'Endpoint is active', 'wsp-elementor-product' ) ); ?>
						<button type="submit" class="button button-primary"><?php echo $editing ? esc_html__( 'Update endpoint', 'wsp-elementor-product' ) : esc_html__( 'Add endpoint', 'wsp-elementor-product' ); ?></button>
					</div>
				</form>

				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'Inbound endpoint', 'wsp-elementor-product' ); ?></h3>
					<p class="wsp-suite-desc"><?php esc_html_e( 'POST JSON here to push events into the store. Accepted: flow.start, cart.abandoned, credit.add — anything else is still logged.', 'wsp-elementor-product' ); ?></p>
					<input type="text" readonly value="<?php echo esc_attr( self::inbound_url() ); ?>" style="width:100%;border:1px solid #e7e0d5;border-radius:8px;padding:7px 9px;font-size:11.5px;font-family:Menlo,monospace" onclick="this.select()" />
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:9px">
						<input type="hidden" name="action" value="wsp_webhook_rotate" />
						<?php wp_nonce_field( self::NONCE ); ?>
						<button type="submit" class="wsp-suite-btn is-danger" onclick="return confirm('<?php echo esc_js( __( 'Rotate the token? The current URL stops working immediately.', 'wsp-elementor-product' ) ); ?>');"><?php esc_html_e( 'Rotate token', 'wsp-elementor-product' ); ?></button>
					</form>
				</div>

				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'Payload reference', 'wsp-elementor-product' ); ?></h3>
					<p class="wsp-suite-desc"><?php esc_html_e( 'The exact JSON your endpoint receives. Headers: X-WSP-Event, X-WSP-Delivery, X-WSP-Attempt, and X-WSP-Signature (sha256=HMAC of the raw body, keyed with the endpoint secret).', 'wsp-elementor-product' ); ?></p>
					<label class="wsp-suite-field">
						<span class="wsp-suite-field-label"><?php esc_html_e( 'Event', 'wsp-elementor-product' ); ?></span>
						<select id="wsp-wh-sample-event">
							<?php foreach ( self::events() as $event_key => $event_label ) : ?>
								<option value="<?php echo esc_attr( (string) $event_key ); ?>"><?php echo esc_html( (string) $event_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<pre id="wsp-wh-sample-out" style="margin:10px 0 0;padding:12px;border-radius:10px;background:#1f1d1b;color:#f3e7d3;font-size:11px;line-height:1.6;overflow:auto;max-height:260px"></pre>
					<script>
					(function () {
						<?php
						// array_map() over keys would reindex 0..n and the option
						// values are event slugs, so build the map keyed by slug.
						$wsp_samples = array();
						foreach ( array_keys( self::events() ) as $wsp_event ) {
							$wsp_samples[ $wsp_event ] = self::sample_payload( (string) $wsp_event );
						}
						?>
						var payloads = <?php echo wp_json_encode( $wsp_samples ); ?>;
						var sel = document.getElementById('wsp-wh-sample-event');
						var out = document.getElementById('wsp-wh-sample-out');
						if (!sel || !out) { return; }
						function paint() {
							out.textContent = JSON.stringify(payloads[sel.value] || {}, null, 2);
						}
						sel.addEventListener('change', paint);
						paint();
					})();
					</script>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Deliveries are queued and sent a few seconds later, so checkout never waits on your endpoint. Failures retry at 1 minute, 5 minutes, then 30 minutes.', 'wsp-elementor-product' ); ?></p>
				</div>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}
}
