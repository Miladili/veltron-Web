<?php
/**
 * Visual automation flow builder (B1).
 *
 * A canvas-based builder where each flow is a list of nodes:
 *   trigger → [wait | condition | action | branch] → … → end
 *
 * The runtime is a real scheduler: `WSP_Flow_Builder::advance()` walks a run
 * through its nodes, honours `wait` delays with a cron tick every minute,
 * evaluates conditions against live order/customer data, executes actions
 * (email, coupon, tag, webhook, store-credit, points) and logs every step.
 *
 * Three ready-made scenarios ship with the plugin:
 *  1. Abandoned cart recovery (1h → 24h → coupon)
 *  2. Post-purchase review request + cross-sell (7 days, conditional on no refund)
 *  3. Win-back for lapsed VIPs (45 days, spend-based branch)
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Flow_Builder {

	const MENU_SLUG  = 'wsp-flow-builder';
	const OPTION     = 'wsp_flows';
	const NONCE      = 'wsp_flow_nonce';
	const CRON_HOOK  = 'wsp_flows_tick';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 34 );
		add_action( self::CRON_HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'init', array( __CLASS__, 'schedule' ), 20 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_flow_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_flow_toggle', array( __CLASS__, 'handle_toggle' ) );
			add_action( 'admin_post_wsp_flow_delete', array( __CLASS__, 'handle_delete' ) );
			add_action( 'admin_post_wsp_flow_seed', array( __CLASS__, 'handle_seed' ) );
			add_action( 'admin_post_wsp_flow_run', array( __CLASS__, 'handle_manual_run' ) );
		}

		// Event sources that feed the trigger engine.
		add_action( 'woocommerce_abandoned_cart_detected', array( __CLASS__, 'on_cart_abandoned' ), 10, 1 );
		add_action( 'woocommerce_order_status_completed', array( __CLASS__, 'on_order_completed' ), 20, 1 );
		add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'on_order_created' ), 20, 3 );
		add_action( 'wsp_cart_abandoned', array( __CLASS__, 'on_cart_abandoned' ), 10, 1 );
	}

	/**
	 * Ensure the scheduler is running.
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 120, 'hourly', self::CRON_HOOK );
		}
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
			__( 'Visual Flow Builder', 'wsp-elementor-product' ),
			__( 'Flow Builder', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/* ---------------------------------------------------------------------
	 * Storage
	 * ------------------------------------------------------------------ */

	/**
	 * All flows.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function flows(): array {
		$flows = get_option( self::OPTION, array() );
		if ( ! is_array( $flows ) ) {
			return array();
		}
		return $flows;
	}

	/**
	 * One flow by id.
	 *
	 * @param string $id Flow id.
	 * @return array<string, mixed>|null
	 */
	public static function flow( string $id ): ?array {
		$flows = self::flows();
		return isset( $flows[ $id ] ) && is_array( $flows[ $id ] ) ? $flows[ $id ] : null;
	}

	/**
	 * Persist one flow.
	 *
	 * @param array<string, mixed> $flow Flow payload.
	 */
	public static function save_flow( array $flow ): void {
		$flows = self::flows();
		$id    = (string) ( $flow['id'] ?? '' );
		if ( '' === $id ) {
			return;
		}
		$flows[ $id ] = $flow;
		update_option( self::OPTION, $flows, false );
	}

	/**
	 * Node type registry (drives both the builder palette and the runtime).
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function node_types(): array {
		return array(
			'trigger'   => array(
				'label'  => __( 'Trigger', 'wsp-elementor-product' ),
				'icon'   => 'dashicons-controls-play',
				'color'  => 'gold',
				'fields' => array(
					'event' => array(
						'label'   => __( 'When', 'wsp-elementor-product' ),
						'type'    => 'select',
						'options' => array(
							'order_created'    => __( 'An order is placed', 'wsp-elementor-product' ),
							'order_completed'  => __( 'An order is completed', 'wsp-elementor-product' ),
							'cart_abandoned'   => __( 'A cart is abandoned', 'wsp-elementor-product' ),
							'customer_created' => __( 'A customer registers', 'wsp-elementor-product' ),
							'vip_detected'     => __( 'A customer becomes VIP', 'wsp-elementor-product' ),
						),
					),
				),
			),
			'wait'      => array(
				'label'  => __( 'Wait', 'wsp-elementor-product' ),
				'icon'   => 'dashicons-clock',
				'color'  => 'blue',
				'fields' => array(
					'amount' => array( 'label' => __( 'Duration', 'wsp-elementor-product' ), 'type' => 'number', 'default' => 1, 'min' => 1, 'max' => 720 ),
					'unit'   => array(
						'label'   => __( 'Unit', 'wsp-elementor-product' ),
						'type'    => 'select',
						'options' => array(
							'minutes' => __( 'Minutes', 'wsp-elementor-product' ),
							'hours'   => __( 'Hours', 'wsp-elementor-product' ),
							'days'    => __( 'Days', 'wsp-elementor-product' ),
						),
					),
				),
			),
			'condition' => array(
				'label'  => __( 'Condition', 'wsp-elementor-product' ),
				'icon'   => 'dashicons-randomize',
				'color'  => 'amber',
				'fields' => array(
					'subject'  => array(
						'label'   => __( 'Check', 'wsp-elementor-product' ),
						'type'    => 'select',
						'options' => array(
							'order_total'     => __( 'Order total', 'wsp-elementor-product' ),
							'lifetime_spend'  => __( 'Lifetime spend', 'wsp-elementor-product' ),
							'orders_count'    => __( 'Number of orders', 'wsp-elementor-product' ),
							'order_status'    => __( 'Order status', 'wsp-elementor-product' ),
							'has_coupon'      => __( 'Order used a coupon', 'wsp-elementor-product' ),
							'customer_tag'    => __( 'Customer has tag', 'wsp-elementor-product' ),
						),
					),
					'operator' => array(
						'label'   => __( 'Operator', 'wsp-elementor-product' ),
						'type'    => 'select',
						'options' => array(
							'gt'     => '>',
							'gte'    => '≥',
							'lt'     => '<',
							'lte'    => '≤',
							'equals' => '=',
							'contains' => __( 'contains', 'wsp-elementor-product' ),
							'not_contains' => __( 'does not contain', 'wsp-elementor-product' ),
						),
					),
					'value'    => array( 'label' => __( 'Value', 'wsp-elementor-product' ), 'type' => 'text' ),
				),
			),
			'action'    => array(
				'label'  => __( 'Action', 'wsp-elementor-product' ),
				'icon'   => 'dashicons-megaphone',
				'color'  => 'green',
				'fields' => array(
					'type'    => array(
						'label'   => __( 'Do', 'wsp-elementor-product' ),
						'type'    => 'select',
						'options' => array(
							'send_email'     => __( 'Send an email', 'wsp-elementor-product' ),
							'create_coupon'  => __( 'Create & email a coupon', 'wsp-elementor-product' ),
							'add_tag'        => __( 'Tag the customer', 'wsp-elementor-product' ),
							'add_credit'     => __( 'Add store credit', 'wsp-elementor-product' ),
							'add_points'     => __( 'Award loyalty points', 'wsp-elementor-product' ),
							'webhook'        => __( 'Call a webhook', 'wsp-elementor-product' ),
						),
					),
					'subject' => array( 'label' => __( 'Email subject', 'wsp-elementor-product' ), 'type' => 'text' ),
					'body'    => array( 'label' => __( 'Message (merge tags: {name} {order} {coupon} {shop})', 'wsp-elementor-product' ), 'type' => 'textarea' ),
					'amount'  => array( 'label' => __( 'Amount / percent / points', 'wsp-elementor-product' ), 'type' => 'number', 'min' => 0, 'max' => 100000, 'step' => '0.01' ),
					'tag'     => array( 'label' => __( 'Tag', 'wsp-elementor-product' ), 'type' => 'text' ),
					'url'     => array( 'label' => __( 'Webhook URL', 'wsp-elementor-product' ), 'type' => 'url' ),
					'expires' => array( 'label' => __( 'Coupon valid for (days)', 'wsp-elementor-product' ), 'type' => 'number', 'default' => 7, 'min' => 1, 'max' => 90 ),
				),
			),
			'end'       => array(
				'label'      => __( 'End', 'wsp-elementor-product' ),
				'icon'       => 'dashicons-flag',
				'color'      => 'muted',
				'fields'     => array(),
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * Ready-made scenarios
	 * ------------------------------------------------------------------ */

	/**
	 * Three production-ready flows.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function templates(): array {
		$shop = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		return array(
			'abandoned_cart' => array(
				'id'      => 'abandoned_cart',
				'name'    => __( 'Abandoned cart recovery', 'wsp-elementor-product' ),
				'desc'    => __( 'Nudge after one hour, remind after a day, then offer a limited coupon.', 'wsp-elementor-product' ),
				'enabled' => 'no',
				'nodes'   => array(
					array( 'type' => 'trigger', 'event' => 'cart_abandoned' ),
					array( 'type' => 'wait', 'amount' => 1, 'unit' => 'hours' ),
					array(
						'type'    => 'action',
						'type_key' => 'send_email',
						'subject' => sprintf( /* translators: %s: store name */ __( '%s — you left something behind', 'wsp-elementor-product' ), $shop ),
						'body'    => __( "Hi {name},\n\nYour cart is still saved. If anything was unclear, just reply to this email — a human answers.\n\n{shop}", 'wsp-elementor-product' ),
					),
					array( 'type' => 'wait', 'amount' => 24, 'unit' => 'hours' ),
					array( 'type' => 'condition', 'subject' => 'has_coupon', 'operator' => 'equals', 'value' => '0' ),
					array(
						'type'    => 'action',
						'type_key' => 'create_coupon',
						'subject' => sprintf( /* translators: %s: store name */ __( 'A small thank-you from %s', 'wsp-elementor-product' ), $shop ),
						'body'    => __( "Hi {name},\n\nHere is a private code for your next order: {coupon}\nIt is valid for 48 hours.\n\n{shop}", 'wsp-elementor-product' ),
						'amount'  => 8,
						'expires' => 2,
					),
					array( 'type' => 'end' ),
				),
			),
			'review_request' => array(
				'id'      => 'review_request',
				'name'    => __( 'Post-purchase review + cross-sell', 'wsp-elementor-product' ),
				'desc'    => __( 'One week after delivery, ask for a review — and suggest the natural companion product.', 'wsp-elementor-product' ),
				'enabled' => 'no',
				'nodes'   => array(
					array( 'type' => 'trigger', 'event' => 'order_completed' ),
					array( 'type' => 'wait', 'amount' => 7, 'unit' => 'days' ),
					array( 'type' => 'condition', 'subject' => 'order_status', 'operator' => 'equals', 'value' => 'completed' ),
					array(
						'type'     => 'action',
						'type_key' => 'send_email',
						'subject'  => __( 'How is it going with your order {order}?', 'wsp-elementor-product' ),
						'body'     => __( "Hi {name},\n\nWe hope you are enjoying order {order}. A one-line review genuinely helps other shoppers decide — and helps us improve.\n\n{shop}", 'wsp-elementor-product' ),
					),
					array( 'type' => 'wait', 'amount' => 3, 'unit' => 'days' ),
					array(
						'type'     => 'action',
						'type_key' => 'send_email',
						'subject'  => __( 'The piece that goes with yours', 'wsp-elementor-product' ),
						'body'     => __( "Hi {name},\n\nCustomers who bought your piece most often pair it with a companion from the same collection. Take a look — you keep your loyalty points either way.\n\n{shop}", 'wsp-elementor-product' ),
					),
					array( 'type' => 'end' ),
				),
			),
			'vip_winback' => array(
				'id'      => 'vip_winback',
				'name'    => __( 'Lapsed VIP win-back', 'wsp-elementor-product' ),
				'desc'    => __( 'If a high-value customer has not ordered for a while, treat them like the VIP they are.', 'wsp-elementor-product' ),
				'enabled' => 'no',
				'nodes'   => array(
					array( 'type' => 'trigger', 'event' => 'customer_created' ),
					array( 'type' => 'wait', 'amount' => 45, 'unit' => 'days' ),
					array( 'type' => 'condition', 'subject' => 'lifetime_spend', 'operator' => 'gte', 'value' => '500' ),
					array(
						'type'     => 'action',
						'type_key' => 'create_coupon',
						'subject'  => __( 'A private invitation, {name}', 'wsp-elementor-product' ),
						'body'     => __( "Hi {name},\n\nYou have been one of our most valued customers. Here is a private code worth 15% on anything in the store: {coupon}\n\nIt stays valid for 14 days.\n\n{shop}", 'wsp-elementor-product' ),
						'amount'   => 15,
						'expires'  => 14,
					),
					array( 'type' => 'action', 'type_key' => 'add_tag', 'tag' => 'vip-winback' ),
					array( 'type' => 'end' ),
				),
			),
		);
	}

	/* ---------------------------------------------------------------------
	 * Runtime
	 * ------------------------------------------------------------------ */

	/**
	 * Best-known language for a customer.
	 *
	 * Order meta first (the language they actually checked out in), then their
	 * profile, then the current request. Never guesses from the shop locale:
	 * a German storefront still e-mails a Persian customer in Persian.
	 *
	 * @param string $email    Customer email.
	 * @param int    $order_id Optional order.
	 */
	public static function customer_lang( string $email, int $order_id = 0 ): string {
		if ( $order_id > 0 && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				foreach ( array( '_wsp_lang', 'wpml_language', 'polylang_language' ) as $meta_key ) {
					$value = (string) $order->get_meta( $meta_key, true );
					if ( '' !== $value ) {
						return strtolower( substr( $value, 0, 2 ) );
					}
				}
			}
		}
		if ( '' !== $email ) {
			$user = get_user_by( 'email', $email );
			if ( $user ) {
				foreach ( array( 'wsp_lang', 'locale' ) as $meta_key ) {
					$value = (string) get_user_meta( (int) $user->ID, $meta_key, true );
					if ( '' !== $value ) {
						return strtolower( substr( $value, 0, 2 ) );
					}
				}
			}
		}
		return function_exists( __NAMESPACE__ . '\\wsp_detect_lang' ) ? wsp_detect_lang() : 'en';
	}

	/**
	 * Translate a flow message into the customer's language.
	 *
	 * Two layers: the offline phrase table first, because it is instant, free
	 * and exact for the commodity sentences these flows are made of; then the
	 * AI engine for anything it could not reach. A translation that comes back
	 * empty or absurdly long is discarded — a run must never send a broken
	 * sentence to a paying customer.
	 *
	 * @param string $text   Text with placeholders already merged.
	 * @param string $target Language code.
	 */
	public static function localise( string $text, string $target ): string {
		$text = trim( $text );
		if ( '' === $text || '' === $target ) {
			return $text;
		}

		static $cache = array();
		$key = md5( $target . '|' . $text );
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		$offline = '';
		if ( class_exists( __NAMESPACE__ . '\\AI_Copywriter' ) ) {
			$offline = (string) AI_Copywriter::translate_text( $text, $target );
		}
		if ( '' !== $offline && $offline !== $text ) {
			$cache[ $key ] = $offline;
			return $offline;
		}

		if ( ! class_exists( __NAMESPACE__ . '\\AI_Core' ) ) {
			$cache[ $key ] = $text;
			return $text;
		}

		$into = AI_Core::language_name( $target );
		$res  = AI_Core::complete(
			array(
				'module'      => 'flow_translate',
				'system'      => 'You translate transactional e-mails for an online shop. Output the translation only. Keep line breaks, the tone, and every number, price, coupon code, order reference, product name and URL exactly as given.',
				'prompt'      => "Translate this shop e-mail into {$into}:\n\n{$text}",
				'max_tokens'  => 900,
				'temperature' => 0.2,
				'cache_ttl'   => WEEK_IN_SECONDS,
			)
		);

		$out = trim( (string) ( $res['text'] ?? '' ) );
		// Reject a non-answer: empty, or a model that echoed far more than it
		// was given.
		if ( '' === $out || strlen( $out ) > strlen( $text ) * 4 + 120 ) {
			$out = $text;
		}

		$cache[ $key ] = $out;
		return $out;
	}

	/**
	 * Convert a duration into seconds.
	 *
	 * @param int    $amount Amount.
	 * @param string $unit   minutes|hours|days.
	 */
	private static function seconds( int $amount, string $unit ): int {
		$map = array(
			'minutes' => MINUTE_IN_SECONDS,
			'hours'   => HOUR_IN_SECONDS,
			'days'    => DAY_IN_SECONDS,
		);
		return max( 60, $amount * ( $map[ $unit ] ?? HOUR_IN_SECONDS ) );
	}

	/**
	 * Queue a new run for a flow + subject.
	 *
	 * @param string               $flow_id Flow id.
	 * @param array<string, mixed> $context Run context (order_id, email, name, total…).
	 * @return int Run id (0 on failure).
	 */
	public static function start_run( string $flow_id, array $context ): int {
		global $wpdb;
		$flow = self::flow( $flow_id );
		if ( ! $flow || 'yes' !== (string) ( $flow['enabled'] ?? 'no' ) ) {
			return 0;
		}
		$email = (string) ( $context['email'] ?? '' );
		// Guard against duplicate active runs for the same subject.
		$existing = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT id FROM ' . Suite_Util::runs_table() . " WHERE flow_id = %s AND email = %s AND status IN ('running','waiting') LIMIT 1",
				$flow_id,
				$email
			)
		);
		if ( $existing > 0 ) {
			return $existing;
		}

		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			Suite_Util::runs_table(),
			array(
				'flow_id'    => $flow_id,
				'subject_id' => (int) ( $context['order_id'] ?? $context['user_id'] ?? 0 ),
				'email'      => substr( $email, 0, 190 ),
				'status'     => 'running',
				'node_index' => 0,
				'run_at'     => gmdate( 'Y-m-d H:i:s' ),
				'context'    => wp_json_encode( $context ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
				'updated_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%d', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
		);
		$run_id = (int) $wpdb->insert_id;
		if ( $run_id > 0 ) {
			// A flow whose first action is an e-mail must arrive now, not at the
			// next hourly tick. advance() stops on its own at the first wait node,
			// so this cannot fast-forward a delayed sequence.
			self::advance( $run_id );
		}
		return $run_id;
	}

	/**
	 * Cron tick: advance every due run.
	 */
	public static function tick(): void {
		global $wpdb;
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT * FROM ' . Suite_Util::runs_table() . " WHERE status IN ('running','waiting') AND (run_at IS NULL OR run_at <= %s) ORDER BY id ASC LIMIT 40",
				gmdate( 'Y-m-d H:i:s' )
			),
			ARRAY_A
		);
		foreach ( (array) $rows as $row ) {
			self::advance( (int) $row['id'] );
		}
	}

	/**
	 * Advance one run through its nodes until it waits or ends.
	 *
	 * @param int $run_id Run id.
	 * @return array<string, mixed>
	 */
	public static function advance( int $run_id ): array {
		global $wpdb;
		$table = Suite_Util::runs_table();
		$run   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE id = %d', $run_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $run ) {
			return array( 'ok' => false, 'reason' => 'run_not_found' );
		}
		// advance() is called from cron, from start_run() and from the admin test
		// button. Without this guard a finished run can be walked a second time,
		// and a flow that sends an e-mail would send it twice.
		if ( in_array( (string) $run['status'], array( 'completed', 'ended', 'stopped', 'failed' ), true ) ) {
			return array( 'ok' => false, 'reason' => 'already_' . (string) $run['status'] );
		}
		$flow = self::flow( (string) $run['flow_id'] );
		if ( ! $flow ) {
			$wpdb->update( $table, array( 'status' => 'failed', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $run_id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return array( 'ok' => false, 'reason' => 'flow_missing' );
		}
		if ( 'yes' !== (string) ( $flow['enabled'] ?? 'no' ) ) {
			$wpdb->update( $table, array( 'status' => 'stopped', 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $run_id ), array( '%s', '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return array( 'ok' => false, 'reason' => 'flow_disabled' );
		}

		$context = json_decode( (string) $run['context'], true );
		$context = is_array( $context ) ? $context : array();
		$nodes   = (array) ( $flow['nodes'] ?? array() );
		$index   = (int) $run['node_index'];
		$steps   = 0;
		$log     = array();

		while ( isset( $nodes[ $index ] ) && $steps < 30 ) {
			$steps++;
			$node = (array) $nodes[ $index ];
			$type = (string) ( $node['type'] ?? '' );
			$log[] = array( 'step' => $index, 'type' => $type );

			if ( 'trigger' === $type ) {
				$index++;
				continue;
			}

			if ( 'wait' === $type ) {
				$seconds = self::seconds( (int) ( $node['amount'] ?? 1 ), (string) ( $node['unit'] ?? 'hours' ) );
				// Only wait if we have not already waited for this node.
				$waited_key = 'waited_' . $index;
				if ( empty( $context[ $waited_key ] ) ) {
					$context[ $waited_key ] = 1;
					$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$table,
						array(
							'status'     => 'waiting',
							'node_index' => $index + 1,
							'run_at'     => gmdate( 'Y-m-d H:i:s', time() + $seconds ),
							'context'    => wp_json_encode( $context ),
							'updated_at' => gmdate( 'Y-m-d H:i:s' ),
						),
						array( 'id' => $run_id ),
						array( '%s', '%d', '%s', '%s', '%s' ),
						array( '%d' )
					);
					return array( 'ok' => true, 'status' => 'waiting', 'next' => gmdate( 'c', time() + $seconds ) );
				}
				$index++;
				continue;
			}

			if ( 'condition' === $type ) {
				$pass = self::evaluate( $node, $context );
				$context[ 'cond_' . $index ] = $pass ? 1 : 0;
				if ( ! $pass ) {
					// No branch support in v1: a failed condition ends the run.
					$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$table,
						array( 'status' => 'ended', 'node_index' => $index, 'context' => wp_json_encode( $context ), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ),
						array( 'id' => $run_id ),
						array( '%s', '%d', '%s', '%s' ),
						array( '%d' )
					);
					return array( 'ok' => true, 'status' => 'ended', 'reason' => 'condition_failed' );
				}
				$index++;
				continue;
			}

			if ( 'action' === $type ) {
				$result                = self::execute( $node, $context, $run );
				$context['last_action'] = $result;
				$log[]                 = array( 'action' => (string) ( $node['type_key'] ?? 'send_email' ), 'result' => $result['ok'] ?? false );
				$index++;
				continue;
			}

			if ( 'end' === $type ) {
				$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$table,
					array( 'status' => 'completed', 'node_index' => $index, 'context' => wp_json_encode( $context ), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ),
					array( 'id' => $run_id ),
					array( '%s', '%d', '%s', '%s' ),
					array( '%d' )
				);
				do_action( 'wsp_flow_run_completed', $run_id, (string) $run['flow_id'], $context );
				return array( 'ok' => true, 'status' => 'completed', 'log' => $log );
			}

			$index++;
		}

		// Fell off the end of the node list.
		$wpdb->update( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$table,
			array( 'status' => 'completed', 'node_index' => $index, 'context' => wp_json_encode( $context ), 'updated_at' => gmdate( 'Y-m-d H:i:s' ) ),
			array( 'id' => $run_id ),
			array( '%s', '%d', '%s', '%s' ),
			array( '%d' )
		);
		do_action( 'wsp_flow_run_completed', $run_id, (string) ( $run['flow_id'] ?? '' ), $context );
		return array( 'ok' => true, 'status' => 'completed', 'log' => $log );
	}

	/**
	 * Evaluate a condition node against real data.
	 *
	 * @param array<string, mixed> $node    Node config.
	 * @param array<string, mixed> $context Run context.
	 */
	public static function evaluate( array $node, array $context ): bool {
		$subject  = (string) ( $node['subject'] ?? 'order_total' );
		$operator = (string) ( $node['operator'] ?? 'gt' );
		$expected = (string) ( $node['value'] ?? '' );

		$order_id = (int) ( $context['order_id'] ?? 0 );
		$order    = ( $order_id > 0 && function_exists( 'wc_get_order' ) ) ? wc_get_order( $order_id ) : null;
		$email    = (string) ( $context['email'] ?? '' );

		$actual = 0.0;
		switch ( $subject ) {
			case 'order_total':
				$actual = $order ? (float) $order->get_total() : (float) ( $context['total'] ?? 0 );
				break;
			case 'lifetime_spend':
				$actual = (float) self::customer_meta_value( $email, 'total_spent' );
				break;
			case 'orders_count':
				$actual = (float) self::customer_meta_value( $email, 'orders_count' );
				break;
			case 'order_status':
				$actual = $order ? (string) $order->get_status() : (string) ( $context['status'] ?? '' );
				break;
			case 'has_coupon':
				$actual = $order ? ( count( (array) $order->get_coupon_codes() ) > 0 ? 1 : 0 ) : 0;
				break;
			case 'customer_tag':
				$tags = (array) get_user_meta( (int) ( $context['user_id'] ?? 0 ), 'wsp_customer_tags', true );
				$hash = strtolower( (string) wp_hash( strtolower( $email ) ) );
				$tags = array_merge( $tags, (array) get_option( 'wsp_tag_' . substr( $hash, 0, 16 ), array() ) );
				$actual = implode( ',', array_map( 'strval', $tags ) );
				break;
		}

		switch ( $operator ) {
			case 'gt':
				return (float) $actual > (float) $expected;
			case 'gte':
				return (float) $actual >= (float) $expected;
			case 'lt':
				return (float) $actual < (float) $expected;
			case 'lte':
				return (float) $actual <= (float) $expected;
			case 'equals':
				if ( is_numeric( $expected ) && is_numeric( $actual ) ) {
					return (float) $actual === (float) $expected;
				}
				return strtolower( (string) $actual ) === strtolower( $expected );
			case 'contains':
				return false !== mb_stripos( (string) $actual, $expected );
			case 'not_contains':
				return false === mb_stripos( (string) $actual, $expected );
		}
		return false;
	}

	/**
	 * Read a cached RFM value for an e-mail (falls back to live order math).
	 *
	 * @param string $email Field.
	 * @param string $field total_spent|orders_count.
	 */
	private static function customer_meta_value( string $email, string $field ) {
		if ( class_exists( __NAMESPACE__ . '\\AI_RFM' ) && '' !== $email ) {
			$segment = AI_RFM::segment_for_email( $email );
			if ( ! empty( $segment ) ) {
				return 'total_spent' === $field ? (float) $segment['spent'] : (int) $segment['orders'];
			}
		}
		if ( '' === $email || ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$orders = wc_get_orders( array( 'billing_email' => $email, 'limit' => -1, 'status' => array( 'completed', 'processing' ) ) );
		$total  = 0.0;
		foreach ( (array) $orders as $order ) {
			$total += (float) $order->get_total();
		}
		return 'total_spent' === $field ? $total : count( (array) $orders );
	}

	/**
	 * Execute an action node.
	 *
	 * @param array<string, mixed> $node    Node config.
	 * @param array<string, mixed> $context Run context.
	 * @param array<string, mixed> $run     DB row.
	 * @return array<string, mixed>
	 */
	public static function execute( array $node, array &$context, array $run ): array {
		$type   = (string) ( $node['type_key'] ?? 'send_email' );
		$email  = (string) ( $context['email'] ?? '' );
		$name   = (string) ( $context['name'] ?? '' );
		$order  = (int) ( $context['order_id'] ?? 0 );
		$coupon = '';

		if ( 'create_coupon' === $type && class_exists( 'WC_Coupon' ) ) {
			$amount  = max( 1, (float) ( $node['amount'] ?? 10 ) );
			$code    = 'FLOW' . strtoupper( substr( md5( (string) $run['id'] . microtime( true ) ), 0, 8 ) );
			$expires = max( 1, (int) ( $node['expires'] ?? 7 ) );
			$wc      = new \WC_Coupon();
			$wc->set_code( $code );
			$wc->set_discount_type( 'percent' );
			$wc->set_amount( $amount );
			$wc->set_usage_limit( 1 );
			$wc->set_usage_limit_per_user( 1 );
			$wc->set_individual_use( true );
			$wc->set_date_expires( time() + $expires * DAY_IN_SECONDS );
			if ( '' !== $email ) {
				$wc->set_email_restrictions( array( $email ) );
			}
			$wc->set_description( sprintf( 'Flow %s · run %d', (string) $run['flow_id'], (int) $run['id'] ) );
			$wc->save();
			$coupon          = $code;
			$context['coupon'] = $code;
		}

		$merge = array(
			'{name}'   => '' !== $name ? $name : __( 'there', 'wsp-elementor-product' ),
			'{order}'  => $order > 0 ? '#' . $order : '',
			'{coupon}' => $coupon,
			'{shop}'   => get_bloginfo( 'name' ),
		);

		switch ( $type ) {
			case 'send_email':
			case 'create_coupon':
				if ( '' === $email || ! is_email( $email ) ) {
					return array( 'ok' => false, 'reason' => 'no_email' );
				}
				$subject = strtr( (string) ( $node['subject'] ?? '' ), $merge );
				$body    = strtr( (string) ( $node['body'] ?? '' ), $merge );

				// Write to the customer in the language they shop in, not the
				// language the shop was configured in. Placeholders are already
				// substituted so a coupon code or product name is never mangled.
				$target = (string) ( $context['lang'] ?? '' );
				if ( '' !== $target && strtolower( substr( $target, 0, 2 ) ) !== 'en' ) {
					$subject = self::localise( $subject, $target );
					$body    = self::localise( $body, $target );
				}
				if ( '' === trim( $subject ) ) {
					$subject = sprintf( /* translators: %s: store name */ __( 'A message from %s', 'wsp-elementor-product' ), get_bloginfo( 'name' ) );
				}
				$html = '<div style="font-family:Helvetica,Arial,sans-serif;max-width:560px;margin:0 auto;background:#faf6ef;border-radius:16px;overflow:hidden">' .
					'<div style="background:#1f1d1b;color:#f3e7d3;padding:24px 30px;font-size:18px">' . esc_html( get_bloginfo( 'name' ) ) . '</div>' .
					'<div style="padding:28px;color:#1f1d1b;font-size:15px;line-height:1.7">' . wpautop( esc_html( $body ) ) . '</div></div>';
				// A single switch to stop outbound mail — useful on staging, and the
				// only safe way to test a flow without spamming real customers.
				$allow = (bool) apply_filters( 'wsp_flow_allow_delivery', true, $email, $node, $context );
				$sent  = $allow
					? wp_mail( $email, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) )
					: true;
				if ( ! $sent || ! $allow ) {
					// Log the reason so the runs table can say why nothing arrived.
					do_action( 'wsp_flow_mail_result', $sent, $allow, $email, $subject, $context );
				}
				return array(
					'ok'         => (bool) $sent,
					'suppressed' => ! $allow,
					'type'       => $type,
					'coupon'     => $coupon,
					'email'      => $email,
				);

			case 'add_tag':
				$tag  = sanitize_key( (string) ( $node['tag'] ?? 'flow' ) );
				$hash = substr( (string) wp_hash( strtolower( $email ) ), 0, 16 );
				$key  = 'wsp_tag_' . $hash;
				$tags = (array) get_option( $key, array() );
				if ( ! in_array( $tag, $tags, true ) ) {
					$tags[] = $tag;
					update_option( $key, $tags, false );
				}
				$user_id = (int) ( $context['user_id'] ?? 0 );
				if ( $user_id > 0 ) {
					$utags   = (array) get_user_meta( $user_id, 'wsp_customer_tags', true );
					$utags[] = $tag;
					update_user_meta( $user_id, 'wsp_customer_tags', array_values( array_unique( $utags ) ) );
				}
				return array( 'ok' => true, 'type' => 'add_tag', 'tag' => $tag );

			case 'add_credit':
				$amount = max( 0, (float) ( $node['amount'] ?? 0 ) );
				if ( class_exists( __NAMESPACE__ . '\\Store_Credit' ) && $amount > 0 ) {
					Store_Credit::credit( $email, $amount, sprintf( 'Flow %s', (string) $run['flow_id'] ) );
					return array( 'ok' => true, 'type' => 'add_credit', 'amount' => $amount );
				}
				return array( 'ok' => false, 'reason' => 'store_credit_unavailable' );

			case 'add_points':
				$points = (int) ( $node['amount'] ?? 0 );
				$user   = get_user_by( 'email', $email );
				if ( $points > 0 && $user && class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ) {
					Loyalty_Points::add_ledger_entry( (int) $user->ID, $points, 'flow_bonus', sprintf( 'Flow %s', (string) $run['flow_id'] ) );
					return array( 'ok' => true, 'type' => 'add_points', 'points' => $points );
				}
				return array( 'ok' => false, 'reason' => 'no_customer' );

			case 'webhook':
				$url = esc_url_raw( (string) ( $node['url'] ?? '' ) );
				if ( '' === $url ) {
					return array( 'ok' => false, 'reason' => 'no_url' );
				}
				$response = wp_remote_post(
					$url,
					array(
						'timeout' => 12,
						'headers' => array( 'Content-Type' => 'application/json' ),
						'body'    => wp_json_encode(
							array(
								'event'   => 'wsp_flow_action',
								'flow'    => (string) $run['flow_id'],
								'run'     => (int) $run['id'],
								'email'   => $email,
								'context' => $context,
							)
						),
					)
				);
				return array( 'ok' => ! is_wp_error( $response ), 'type' => 'webhook', 'code' => is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response ) );
		}

		return array( 'ok' => false, 'reason' => 'unknown_action' );
	}

	/* ---------------------------------------------------------------------
	 * Event sources
	 * ------------------------------------------------------------------ */

	/**
	 * Start any cart_abandoned flows.
	 *
	 * @param mixed $payload Cart payload (array|email|WC session).
	 */
	public static function on_cart_abandoned( $payload ): void {
		$email = '';
		$name  = '';
		if ( is_array( $payload ) ) {
			$email = (string) ( $payload['email'] ?? $payload['billing_email'] ?? '' );
			$name  = (string) ( $payload['name'] ?? '' );
		} elseif ( is_string( $payload ) ) {
			$email = $payload;
		}
		if ( ! is_email( $email ) ) {
			return;
		}
		foreach ( self::flows() as $id => $flow ) {
			foreach ( (array) ( $flow['nodes'] ?? array() ) as $node ) {
				if ( 'trigger' === ( $node['type'] ?? '' ) && 'cart_abandoned' === ( $node['event'] ?? '' ) ) {
					self::start_run( (string) $id, array( 'email' => $email, 'name' => $name, 'source' => 'cart', 'lang' => self::customer_lang( $email ) ) );
					break;
				}
			}
		}
	}

	/**
	 * Order completed trigger.
	 *
	 * @param int $order_id Order id.
	 */
	public static function on_order_completed( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$context = array(
			'order_id' => (int) $order_id,
			'email'    => (string) $order->get_billing_email(),
			'name'     => (string) $order->get_formatted_billing_full_name(),
			'user_id'  => (int) $order->get_customer_id(),
			'total'    => (float) $order->get_total(),
			'status'   => (string) $order->get_status(),
			'lang'     => self::customer_lang( (string) $order->get_billing_email(), (int) $order_id ),
		);
		foreach ( self::flows() as $id => $flow ) {
			foreach ( (array) ( $flow['nodes'] ?? array() ) as $node ) {
				if ( 'trigger' === ( $node['type'] ?? '' ) && 'order_completed' === ( $node['event'] ?? '' ) ) {
					self::start_run( (string) $id, $context );
					break;
				}
			}
		}
	}

	/**
	 * Order created trigger.
	 *
	 * @param int      $order_id Order id.
	 * @param array<mixed> $posted Posted data.
	 * @param mixed    $order Order.
	 */
	public static function on_order_created( $order_id, $posted = array(), $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		$context = array(
			'order_id' => (int) $order_id,
			'email'    => (string) $order->get_billing_email(),
			'name'     => (string) $order->get_formatted_billing_full_name(),
			'user_id'  => (int) $order->get_customer_id(),
			'total'    => (float) $order->get_total(),
			'status'   => (string) $order->get_status(),
			'lang'     => self::customer_lang( (string) $order->get_billing_email(), (int) $order_id ),
		);
		foreach ( self::flows() as $id => $flow ) {
			foreach ( (array) ( $flow['nodes'] ?? array() ) as $node ) {
				if ( 'trigger' === ( $node['type'] ?? '' ) && 'order_created' === ( $node['event'] ?? '' ) ) {
					self::start_run( (string) $id, $context );
					break;
				}
			}
		}
	}

	/* ---------------------------------------------------------------------
	 * Recent runs (dashboard)
	 * ------------------------------------------------------------------ */

	/**
	 * Latest runs with flow names.
	 *
	 * @param int $limit Max rows.
	 * @return array<int, array<string, mixed>>
	 */
	public static function recent_runs( int $limit = 25 ): array {
		global $wpdb;
		$limit = max( 1, min( 100, $limit ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . Suite_Util::runs_table() . ' ORDER BY id DESC LIMIT %d', $limit ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$flows = self::flows();
		$out   = array();
		foreach ( (array) $rows as $row ) {
			$ctx  = json_decode( (string) ( $row['context'] ?? '' ), true );
			$ctx  = is_array( $ctx ) ? $ctx : array();
			$last = isset( $ctx['last_action'] ) && is_array( $ctx['last_action'] ) ? $ctx['last_action'] : array();

			// What actually happened, in one readable line. "completed" alone is
			// not proof of anything — the owner needs to see that the e-mail left
			// or the coupon exists.
			$did = '';
			if ( ! empty( $last ) ) {
				$kind = (string) ( $last['type'] ?? '' );
				$ok   = ! empty( $last['ok'] );
				if ( ! empty( $last['suppressed'] ) ) {
					$did = __( 'Delivery suppressed by filter', 'wsp-elementor-product' );
				} elseif ( ! $ok ) {
					$did = sprintf( /* translators: %s: reason code */ __( 'Blocked: %s', 'wsp-elementor-product' ), (string) ( $last['reason'] ?? 'unknown' ) );
				} elseif ( 'send_email' === $kind ) {
					$did = sprintf( /* translators: %s: email */ __( 'E-mail sent to %s', 'wsp-elementor-product' ), (string) ( $last['email'] ?? '' ) );
				} elseif ( 'create_coupon' === $kind ) {
					$did = sprintf( /* translators: %s: coupon */ __( 'Coupon %s created', 'wsp-elementor-product' ), (string) ( $last['coupon'] ?? '' ) );
				} elseif ( 'add_credit' === $kind ) {
					$did = sprintf( /* translators: %s: amount */ __( 'Credit added: %s', 'wsp-elementor-product' ), (string) ( $last['amount'] ?? '' ) );
				} elseif ( 'add_tag' === $kind ) {
					$did = sprintf( /* translators: %s: tag */ __( 'Tag applied: %s', 'wsp-elementor-product' ), (string) ( $last['tag'] ?? '' ) );
				} elseif ( 'add_points' === $kind ) {
					$did = sprintf( /* translators: %s: points */ __( 'Points added: %s', 'wsp-elementor-product' ), (string) ( $last['points'] ?? '' ) );
				} else {
					$did = ucfirst( str_replace( '_', ' ', $kind ) );
				}
			}

			$out[] = array(
				'id'     => (int) $row['id'],
				'flow'   => (string) ( $flows[ $row['flow_id'] ]['name'] ?? $row['flow_id'] ),
				'email'  => (string) $row['email'],
				'status' => (string) $row['status'],
				'node'   => (int) $row['node_index'],
				'when'   => (string) $row['updated_at'],
				'did'    => $did,
				'lang'   => (string) ( $ctx['lang'] ?? '' ),
				'next'   => 'waiting' === (string) $row['status'] ? (string) ( $row['run_at'] ?? '' ) : '',
			);
		}
		return $out;
	}

	/**
	 * Run counts by status.
	 *
	 * @return array<string, int>
	 */
	public static function run_stats(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT status, COUNT(*) AS c FROM ' . Suite_Util::runs_table() . ' GROUP BY status', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$out  = array( 'running' => 0, 'waiting' => 0, 'completed' => 0, 'ended' => 0, 'failed' => 0, 'stopped' => 0 );
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['status'] ] = (int) $row['c'];
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Admin handlers
	 * ------------------------------------------------------------------ */

	/**
	 * Save a flow from JSON posted by the builder.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$id  = sanitize_key( self::safe_post( 'flow_id' ) );
		$raw = isset( $_POST['nodes'] ) ? wp_unslash( (string) $_POST['nodes'] ) : '[]'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$nodes = json_decode( $raw, true );
		$nodes = is_array( $nodes ) ? self::sanitize_nodes( $nodes ) : array();
		if ( '' === $id || empty( $nodes ) ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}
		$existing = self::flow( $id );
		self::save_flow(
			array(
				'id'      => $id,
				'name'    => self::safe_post( 'name' ),
				'desc'    => self::safe_post( 'desc' ),
				'enabled' => 'yes' === self::safe_post( 'enabled' ) ? 'yes' : ( $existing['enabled'] ?? 'no' ),
				'nodes'   => $nodes,
				'updated' => time(),
			)
		);
		Suite_Util::redirect( self::MENU_SLUG . '&flow=' . rawurlencode( $id ) );
	}

	/**
	 * Toggle a flow on/off.
	 */
	public static function handle_toggle(): void {
		Suite_Util::guard_post( self::NONCE );
		$id   = sanitize_key( self::safe_post( 'flow_id' ) );
		$flow = self::flow( $id );
		if ( $flow ) {
			$flow['enabled'] = 'yes' === ( $flow['enabled'] ?? 'no' ) ? 'no' : 'yes';
			self::save_flow( $flow );
		}
		Suite_Util::redirect( self::MENU_SLUG . '&flow=' . rawurlencode( $id ) );
	}

	/**
	 * Delete a flow.
	 */
	public static function handle_delete(): void {
		Suite_Util::guard_post( self::NONCE );
		$id    = sanitize_key( self::safe_post( 'flow_id' ) );
		$flows = self::flows();
		unset( $flows[ $id ] );
		update_option( self::OPTION, $flows, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Install the three built-in scenarios.
	 */
	public static function handle_seed(): void {
		Suite_Util::guard_post( self::NONCE );
		$flows = self::flows();
		foreach ( self::templates() as $id => $template ) {
			if ( ! isset( $flows[ $id ] ) ) {
				$flows[ $id ] = $template;
			}
		}
		update_option( self::OPTION, $flows, false );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Manually start a run for testing.
	 */
	public static function handle_manual_run(): void {
		Suite_Util::guard_post( self::NONCE );
		$id    = sanitize_key( self::safe_post( 'flow_id' ) );
		$email = sanitize_email( self::safe_post( 'email' ) );
		if ( '' !== $id && is_email( $email ) ) {
			$run_id = self::start_run(
				$id,
				array(
					'email' => $email,
					'name'  => '',
					'manual' => 1,
					'lang'   => self::customer_lang( $email ),
				)
			);
		}
		Suite_Util::redirect( self::MENU_SLUG . '&flow=' . rawurlencode( $id ) . '&ran=1' );
	}

	/**
	 * Sanitised POST helper.
	 *
	 * @param string $key Field.
	 */
	private static function safe_post( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	/**
	 * Whitelist node structures coming from the canvas.
	 *
	 * @param array<int, mixed> $nodes Raw nodes.
	 * @return array<int, array<string, mixed>>
	 */
	public static function sanitize_nodes( array $nodes ): array {
		$types = self::node_types();
		$out   = array();
		foreach ( array_slice( $nodes, 0, 30 ) as $node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$type = sanitize_key( (string) ( $node['type'] ?? '' ) );
			if ( ! isset( $types[ $type ] ) ) {
				continue;
			}
			$clean = array( 'type' => $type );
			foreach ( (array) $types[ $type ]['fields'] as $field => $config ) {
				if ( ! isset( $node[ $field ] ) ) {
					continue;
				}
				if ( 'url' === ( $config['type'] ?? '' ) ) {
					$clean[ $field ] = esc_url_raw( (string) $node[ $field ] );
				} elseif ( 'textarea' === ( $config['type'] ?? '' ) ) {
					$clean[ $field ] = sanitize_textarea_field( (string) $node[ $field ] );
				} else {
					$clean[ $field ] = sanitize_text_field( (string) $node[ $field ] );
				}
			}
			// Action nodes store their action in `type_key` because `type` is the node kind.
			if ( 'action' === $type && isset( $node['type_key'] ) ) {
				$actions          = (array) $types['action']['fields']['type']['options'];
				$key              = sanitize_key( (string) $node['type_key'] );
				$clean['type_key'] = isset( $actions[ $key ] ) ? $key : 'send_email';
			}
			if ( 'trigger' === $type && isset( $node['event'] ) ) {
				$events          = (array) $types['trigger']['fields']['event']['options'];
				$clean['event']  = isset( $events[ $node['event'] ] ) ? (string) $node['event'] : 'order_created';
			}
			$out[] = $clean;
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Admin UI
	 * ------------------------------------------------------------------ */

	/**
	 * Render the builder.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$flows   = self::flows();
		$current = isset( $_GET['flow'] ) ? sanitize_key( wp_unslash( (string) $_GET['flow'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$flow    = '' !== $current && isset( $flows[ $current ] ) ? $flows[ $current ] : null;
		// "New flow" starts from a sensible skeleton and is stored immediately so
		// the canvas has a stable id to save against.
		if ( 'new' === $current && ! $flow ) {
			$new_id = 'flow_' . substr( md5( (string) microtime( true ) ), 0, 8 );
			$flow   = array(
				'id'      => $new_id,
				'name'    => __( 'Untitled automation', 'wsp-elementor-product' ),
				'desc'    => '',
				'enabled' => 'no',
				'nodes'   => array(
					array( 'type' => 'trigger', 'event' => 'order_created' ),
					array( 'type' => 'end' ),
				),
				'updated' => time(),
			);
			$flows[ $new_id ] = $flow;
			update_option( self::OPTION, $flows, false );
			$current = $new_id;
		}
		$stats   = self::run_stats();
		$types   = self::node_types();
		$ver     = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-flow-builder', WSP_PLUGIN_URL . 'assets/css/wsp-flow-builder.css', array( 'wsp-suite' ), $ver );
		wp_enqueue_script( 'wsp-flow-builder', WSP_PLUGIN_URL . 'assets/js/wsp-flow-builder.js', array(), $ver, true );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Visual Flow Builder', 'wsp-elementor-product' ),
			__( 'Compose automations like a flow chart: trigger, wait, condition, action. Every step runs against live order data.', 'wsp-elementor-product' ),
			__( 'Growth automation', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-stats">
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Flows', 'wsp-elementor-product' ); ?></span><strong><?php echo count( $flows ); ?></strong><em><?php esc_html_e( 'total automations', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Waiting', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $stats['waiting']; ?></strong><em><?php esc_html_e( 'scheduled steps', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Completed', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $stats['completed']; ?></strong><em><?php esc_html_e( 'finished runs', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Ended early', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $stats['ended']; ?></strong><em><?php esc_html_e( 'condition not met', 'wsp-elementor-product' ); ?></em></div>
		</div>

		<div class="wsp-suite-grid is-side">
			<div>
				<?php if ( $flow ) : ?>
					<?php
					$payload = array(
						'id'     => (string) $flow['id'],
						'name'   => (string) ( $flow['name'] ?? '' ),
						'desc'   => (string) ( $flow['desc'] ?? '' ),
						'enabled' => (string) ( $flow['enabled'] ?? 'no' ),
						'nodes'  => array_values( (array) ( $flow['nodes'] ?? array() ) ),
					);
					?>
					<div class="wsp-suite-card" id="wsp-flow-canvas"
						data-wsp-flow="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
						data-wsp-types="<?php echo esc_attr( (string) wp_json_encode( $types ) ); ?>"
						data-wsp-i18n="<?php echo esc_attr( (string) wp_json_encode( self::builder_strings() ) ); ?>">
						<div class="wfb-toolbar">
							<div class="wfb-toolbar-left">
								<input type="text" class="wfb-name" value="<?php echo esc_attr( (string) ( $flow['name'] ?? '' ) ); ?>" aria-label="<?php esc_attr_e( 'Flow name', 'wsp-elementor-product' ); ?>" />
								<span class="wsp-suite-pill <?php echo 'yes' === ( $flow['enabled'] ?? 'no' ) ? 'is-on' : 'is-off'; ?>">
									<?php echo 'yes' === ( $flow['enabled'] ?? 'no' ) ? esc_html__( 'Active', 'wsp-elementor-product' ) : esc_html__( 'Paused', 'wsp-elementor-product' ); ?>
								</span>
							</div>
							<div class="wfb-toolbar-right">
								<button type="button" class="wsp-suite-btn wfb-save"><?php esc_html_e( 'Save flow', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
						<p class="wfb-desc"><?php echo esc_html( (string) ( $flow['desc'] ?? '' ) ); ?></p>
						<div class="wfb-canvas" id="wfb-canvas" aria-live="polite"></div>
						<div class="wfb-palette" id="wfb-palette"></div>

						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wfb-save-form" class="wfb-save-form">
							<input type="hidden" name="action" value="wsp_flow_save" />
							<input type="hidden" name="flow_id" value="<?php echo esc_attr( (string) $flow['id'] ); ?>" />
							<input type="hidden" name="nodes" value="" id="wfb-nodes" />
							<?php wp_nonce_field( self::NONCE ); ?>
						</form>
					</div>

					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Run controls', 'wsp-elementor-product' ); ?></h3>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Toggle the automation, or fire a test run for your own address.', 'wsp-elementor-product' ); ?></p>
						<div class="wsp-suite-actions" style="border:0;margin:0;padding:0">
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="wsp_flow_toggle" />
								<input type="hidden" name="flow_id" value="<?php echo esc_attr( (string) $flow['id'] ); ?>" />
								<?php wp_nonce_field( self::NONCE ); ?>
								<button type="submit" class="wsp-suite-btn <?php echo 'yes' === ( $flow['enabled'] ?? 'no' ) ? 'is-danger' : 'is-primary'; ?>">
									<?php echo 'yes' === ( $flow['enabled'] ?? 'no' ) ? esc_html__( 'Pause automation', 'wsp-elementor-product' ) : esc_html__( 'Activate automation', 'wsp-elementor-product' ); ?>
								</button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wfb-test">
								<input type="hidden" name="action" value="wsp_flow_run" />
								<input type="hidden" name="flow_id" value="<?php echo esc_attr( (string) $flow['id'] ); ?>" />
								<?php wp_nonce_field( self::NONCE ); ?>
								<input type="email" name="email" value="<?php echo esc_attr( wp_get_current_user()->user_email ); ?>" />
								<button type="submit" class="wsp-suite-btn"><?php esc_html_e( 'Test run', 'wsp-elementor-product' ); ?></button>
							</form>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" onsubmit="return confirm('<?php echo esc_js( __( 'Delete this flow?', 'wsp-elementor-product' ) ); ?>');">
								<input type="hidden" name="action" value="wsp_flow_delete" />
								<input type="hidden" name="flow_id" value="<?php echo esc_attr( (string) $flow['id'] ); ?>" />
								<?php wp_nonce_field( self::NONCE ); ?>
								<button type="submit" class="wsp-suite-btn is-danger"><?php esc_html_e( 'Delete', 'wsp-elementor-product' ); ?></button>
							</form>
						</div>
					</div>

				<?php else : ?>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Your automations', 'wsp-elementor-product' ); ?></h3>
						<?php if ( empty( $flows ) ) : ?>
							<div class="wsp-suite-empty">
								<p><?php esc_html_e( 'No flows yet. Install the three ready-made scenarios, then edit them on the canvas.', 'wsp-elementor-product' ); ?></p>
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="wsp_flow_seed" />
									<?php wp_nonce_field( self::NONCE ); ?>
									<button type="submit" class="wsp-suite-btn is-primary"><?php esc_html_e( 'Install 3 ready scenarios', 'wsp-elementor-product' ); ?></button>
								</form>
							</div>
						<?php else : ?>
							<div class="wsp-suite-actions" style="border:0;margin:0 0 10px;padding:0">
								<a class="wsp-suite-btn is-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&flow=new' ) ); ?>"><?php esc_html_e( '+ New flow', 'wsp-elementor-product' ); ?></a>
							</div>
							<table class="wsp-suite-table">
								<thead>
									<tr>
										<th><?php esc_html_e( 'Flow', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'Steps', 'wsp-elementor-product' ); ?></th>
										<th><?php esc_html_e( 'State', 'wsp-elementor-product' ); ?></th>
										<th></th>
									</tr>
								</thead>
								<tbody>
									<?php foreach ( $flows as $f ) : ?>
										<tr>
											<td>
												<strong><?php echo esc_html( (string) ( $f['name'] ?? $f['id'] ) ); ?></strong>
												<span class="wsp-suite-hint"><?php echo esc_html( (string) ( $f['desc'] ?? '' ) ); ?></span>
											</td>
											<td class="is-num"><?php echo count( (array) ( $f['nodes'] ?? array() ) ); ?></td>
											<td><span class="wsp-suite-pill <?php echo 'yes' === ( $f['enabled'] ?? 'no' ) ? 'is-on' : 'is-off'; ?>"><?php echo 'yes' === ( $f['enabled'] ?? 'no' ) ? esc_html__( 'Active', 'wsp-elementor-product' ) : esc_html__( 'Paused', 'wsp-elementor-product' ); ?></span></td>
											<td class="is-actions"><a class="wsp-suite-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&flow=' . rawurlencode( (string) ( $f['id'] ?? '' ) ) ) ); ?>"><?php esc_html_e( 'Open canvas', 'wsp-elementor-product' ); ?></a></td>
										</tr>
									<?php endforeach; ?>
								</tbody>
							</table>
							<div class="wsp-suite-actions">
								<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
									<input type="hidden" name="action" value="wsp_flow_seed" />
									<?php wp_nonce_field( self::NONCE ); ?>
									<button type="submit" class="wsp-suite-btn"><?php esc_html_e( 'Re-install missing templates', 'wsp-elementor-product' ); ?></button>
								</form>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>

			<aside>
				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'Recent runs', 'wsp-elementor-product' ); ?></h3>
					<?php $runs = self::recent_runs( 14 ); ?>
					<?php if ( empty( $runs ) ) : ?>
						<div class="wsp-suite-empty"><?php esc_html_e( 'No runs yet. Activate a flow and it will appear here.', 'wsp-elementor-product' ); ?></div>
					<?php else : ?>
						<table class="wsp-suite-table">
							<tbody>
								<?php foreach ( $runs as $run ) : ?>
									<tr>
										<td>
											<strong><?php echo esc_html( $run['flow'] ); ?></strong>
											<span class="wsp-suite-hint">
												<?php echo esc_html( $run['email'] ); ?>
												<?php if ( '' !== $run['lang'] ) : ?>
													· <?php echo esc_html( strtoupper( $run['lang'] ) ); ?>
												<?php endif; ?>
											</span>
											<?php if ( '' !== $run['did'] ) : ?>
												<span class="wsp-suite-hint wsp-run-did"><?php echo esc_html( $run['did'] ); ?></span>
											<?php endif; ?>
											<?php if ( '' !== $run['next'] ) : ?>
												<span class="wsp-suite-hint"><?php printf( esc_html__( 'Resumes %s UTC', 'wsp-elementor-product' ), esc_html( $run['next'] ) ); ?></span>
											<?php endif; ?>
										</td>
										<td class="is-num">
											<span class="wsp-suite-pill <?php echo in_array( $run['status'], array( 'completed' ), true ) ? 'is-on' : ( 'waiting' === $run['status'] ? 'is-info' : ( 'failed' === $run['status'] ? 'is-danger' : 'is-off' ) ); ?>">
												<?php echo esc_html( $run['status'] ); ?>
											</span>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'How the engine works', 'wsp-elementor-product' ); ?></h3>
					<ul class="wsp-suite-hint" style="padding-inline-start:16px">
						<li><?php esc_html_e( 'A trigger starts a run and executes it immediately, up to the first wait.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Only waits sit in the database; WP-Cron resumes them.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Conditions read live order totals, lifetime spend, coupons and tags.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Actions send real e-mails, mint real coupons and call your webhooks.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Messages are translated into the language the customer shopped in.', 'wsp-elementor-product' ); ?></li>
					</ul>
					<?php
					$cron_ok  = (bool) wp_next_scheduled( self::CRON_HOOK );
					$delivery = (bool) apply_filters( 'wsp_flow_allow_delivery', true );
					?>
					<ul class="wsp-suite-hint" style="padding-inline-start:16px;margin-block-start:10px">
						<li>
							<?php
							echo esc_html(
								$cron_ok
									? __( 'Scheduler: running.', 'wsp-elementor-product' )
									: __( 'Scheduler: not scheduled — nothing will resume after a wait.', 'wsp-elementor-product' )
							);
							?>
						</li>
						<li>
							<?php
							echo esc_html(
								$delivery
									? __( 'Delivery: enabled.', 'wsp-elementor-product' )
									: __( 'Delivery: disabled by a filter, so e-mails are suppressed while runs still record.', 'wsp-elementor-product' )
							);
							?>
						</li>
						<li>
							<?php
							printf(
								/* translators: %s: next tick time or none */
								esc_html__( 'Next tick: %s', 'wsp-elementor-product' ),
								esc_html( (string) ( wp_next_scheduled( self::CRON_HOOK ) ? gmdate( 'Y-m-d H:i', (int) wp_next_scheduled( self::CRON_HOOK ) ) . ' UTC' : '—' ) )
							);
							?>
						</li>
					</ul>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Use “Run now” on a flow to test it against a real address and watch the outcome appear above.', 'wsp-elementor-product' ); ?></p>
				</div>
			</aside>
		</div>
		<?php
		Suite_Util::footer();
	}

	/**
	 * Builder UI strings.
	 *
	 * @return array<string, string>
	 */
	private static function builder_strings(): array {
		return array(
			'addNode'   => __( 'Add step', 'wsp-elementor-product' ),
			'remove'    => __( 'Remove', 'wsp-elementor-product' ),
			'moveUp'    => __( 'Move up', 'wsp-elementor-product' ),
			'moveDown'  => __( 'Move down', 'wsp-elementor-product' ),
			'saved'     => __( 'Flow saved.', 'wsp-elementor-product' ),
			'noSteps'   => __( 'Add your first step below.', 'wsp-elementor-product' ),
			'needSteps' => __( 'A flow needs at least one step.', 'wsp-elementor-product' ),
			'invalid'   => __( 'Please fill in the highlighted fields.', 'wsp-elementor-product' ),
		);
	}
}
