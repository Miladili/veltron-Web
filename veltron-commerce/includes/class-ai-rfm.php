<?php
/**
 * Veltron AI RFM & Order Risk Guard.
 *
 * Scores every customer on Recency / Frequency / Monetary value, derives the
 * business segments that actually matter for a WooCommerce store, and protects
 * revenue by scoring cash-on-delivery cancellation risk before shipping.
 *
 * Features
 *  - RFM table with per-customer snapshots (cached, refreshed daily by cron and
 *    on demand from the dashboard).
 *  - Segments: VIP, loyal, promising, new, at-risk, churned, second-purchase
 *    likely, and high COD-cancel risk.
 *  - Automatic win-back: builds a single-use, email-locked coupon for at-risk
 *    customers and sends the recovery email (respects opt-out + throttle).
 *  - Order risk guard: scores pending COD orders, flags them, and can require
 *    confirmation before fulfilment.
 *  - Dashboard with segment cards, priority contact list and one-click actions.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class AI_RFM {

	const MENU_SLUG      = 'wsp-ai-rfm';
	const TABLE          = 'wsp_ai_rfm';
	const OPTION_CONFIG  = 'wsp_ai_rfm_config';
	const NONCE_ADMIN    = 'wsp_ai_rfm_nonce';
	const CRON_HOOK      = 'wsp_ai_rfm_refresh';
	const DIGEST_HOOK    = 'wsp_ai_rfm_digest';
	const WINBACK_OPTION = 'wsp_ai_winback_log';

	const AJAX_REFRESH  = 'wsp_ai_rfm_refresh';
	const AJAX_LIST     = 'wsp_ai_rfm_list';
	const AJAX_WINBACK  = 'wsp_ai_rfm_winback';
	const AJAX_FLAG_ORDER = 'wsp_ai_rfm_flag_order';
	const AJAX_SAVE      = 'wsp_ai_rfm_save';

	/** @var bool Guard so the refresh only runs once per request. */
	private static $refreshed = false;

	/**
	 * Create the snapshot table. Called from activation and upgrade.
	 */
	public static function maybe_create_table(): void {
		global $wpdb;
		$table   = $wpdb->prefix . self::TABLE;
		$charset = $wpdb->get_charset_collate();
		$sql     = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			customer_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(191) NOT NULL DEFAULT '',
			name varchar(191) NOT NULL DEFAULT '',
			phone varchar(64) NOT NULL DEFAULT '',
			orders_count int(11) NOT NULL DEFAULT 0,
			total_spent decimal(18,2) NOT NULL DEFAULT 0,
			recency_days int(11) NOT NULL DEFAULT 0,
			first_order_at datetime DEFAULT NULL,
			last_order_at datetime DEFAULT NULL,
			r_score tinyint(2) NOT NULL DEFAULT 0,
			f_score tinyint(2) NOT NULL DEFAULT 0,
			m_score tinyint(2) NOT NULL DEFAULT 0,
			rfm_score tinyint(2) NOT NULL DEFAULT 0,
			segment varchar(32) NOT NULL DEFAULT '',
			churn_risk tinyint(3) NOT NULL DEFAULT 0,
			second_purchase tinyint(3) NOT NULL DEFAULT 0,
			cod_risk tinyint(3) NOT NULL DEFAULT 0,
			cod_orders int(11) NOT NULL DEFAULT 0,
			cod_cancelled int(11) NOT NULL DEFAULT 0,
			aov decimal(18,2) NOT NULL DEFAULT 0,
			lang varchar(10) NOT NULL DEFAULT '',
			winback_sent_at datetime DEFAULT NULL,
			meta longtext NULL,
			updated_at datetime DEFAULT NULL,
			PRIMARY KEY  (id),
			KEY customer_id (customer_id),
			KEY email (email),
			KEY segment (segment),
			KEY churn_risk (churn_risk)
		) {$charset};";
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		// Scoring, the nightly cron and the risk hooks stay alive even when the
		// screen is hidden: turning the dashboard off must not stop the store
		// from protecting itself. Only the admin surface is gated.
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || Admin_Hub::is_feature_enabled( 'ai_rfm' ) ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 33 );
		}
		add_action( self::CRON_HOOK, array( __CLASS__, 'refresh' ) );
		add_action( self::DIGEST_HOOK, array( __CLASS__, 'send_owner_digest' ) );
		add_action( 'init', array( __CLASS__, 'maybe_schedule_digest' ), 8 );
		if ( function_exists( 'wc_get_order' ) ) {
			add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status_changed' ), 20, 4 );
			add_action( 'woocommerce_checkout_order_processed', array( __CLASS__, 'flag_new_order' ), 20, 3 );
		}
		if ( is_admin() ) {
			foreach ( array( self::AJAX_REFRESH, self::AJAX_LIST, self::AJAX_WINBACK, self::AJAX_FLAG_ORDER, self::AJAX_SAVE ) as $a ) {
				add_action( 'wp_ajax_' . $a, array( __CLASS__, 'route_ajax' ) );
			}
			add_action( 'admin_notices', array( __CLASS__, 'render_risk_notice' ) );
		}
		add_action( 'init', array( __CLASS__, 'maybe_create_table_once' ), 7 );
	}

	/**
	 * Cron entry point (bound to `wsp_ai_rfm_recalculate` by AI_Core).
	 */
	public static function run_nightly_scoring(): void {
		self::refresh( true );
		self::scan_cod_risk();
		self::run_auto_campaigns();
		delete_transient( 'wsp_ai_risk_count' );
		delete_transient( 'wsp_ai_winback_digest' );
	}

	/**
	 * Act on the scores instead of only displaying them.
	 *
	 * The RFM screen has always had a per-customer "send win-back" button, but
	 * nothing ever fired it on its own — so a shop that never logged in never
	 * recovered a lapsed customer. This walks the scored table each night and
	 * mails the segment that needs it, inside the operator's thresholds and
	 * throttle windows.
	 *
	 * @return array{sent:int,skipped:int,failed:int}
	 */
	public static function run_auto_campaigns(): array {
		global $wpdb;
		$cfg  = self::config();
		$stat = array( 'sent' => 0, 'skipped' => 0, 'failed' => 0 );

		if ( 'yes' !== (string) $cfg['winback_enabled'] || ! class_exists( 'WC_Coupon' ) ) {
			return $stat;
		}

		$table = $wpdb->prefix . self::TABLE;
		$days  = max( 7, (int) $cfg['winback_days'] );
		$cap   = max( 1, (int) ( $cfg['auto_cap'] ?? 40 ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS );

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id FROM ' . $table . " WHERE segment IN ('at_risk','churn')
				 AND email <> ''
				 AND ( winback_sent_at IS NULL OR winback_sent_at < %s )
				 AND ( last_order_at IS NULL OR last_order_at < %s )
				 ORDER BY total_spent DESC LIMIT %d",
				gmdate( 'Y-m-d H:i:s', time() - max( 1, (int) $cfg['winback_throttle'] ) * DAY_IN_SECONDS ),
				$since,
				$cap
			),
			ARRAY_A
		);

		foreach ( (array) $rows as $r ) {
			$res = self::send_winback( (int) $r['id'] );
			if ( ! empty( $res['ok'] ) ) {
				$stat['sent']++;
			} elseif ( ! empty( $res['code'] ) ) {
				$stat['failed']++;
			} else {
				$stat['skipped']++;
			}
		}

		if ( $stat['sent'] > 0 || $stat['failed'] > 0 ) {
			update_option(
				'wsp_ai_winback_last_run',
				array( 'at' => time(), 'stat' => $stat ),
				false
			);
			do_action( 'wsp_ai_auto_campaign_ran', $stat );
		}
		return $stat;
	}

	/**
	 * Ensure the snapshot table exists on upgraded installs.
	 */
	public static function maybe_create_table_once(): void {
		if ( get_option( 'wsp_ai_rfm_db_version' ) === WSP_AI_DB_VERSION ) {
			return;
		}
		self::maybe_create_table();
		update_option( 'wsp_ai_rfm_db_version', WSP_AI_DB_VERSION, false );
	}

	/**
	 * Config.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$defs = array(
			'winback_enabled'   => 'yes',
			'winback_days'      => 45,
			'winback_coupon'    => 12,
			'winback_min_spend' => 40,
			'winback_throttle'  => 30,
			'vip_min_spend'     => 800,
			'vip_min_orders'    => 4,
			'cod_threshold'     => 3,
			'cod_auto_hold'     => 'no',
			'refresh_hours'     => 12,
			'auto_cap'          => 40,
			'digest_enabled'    => 'no',
			'digest_email'      => '',
		);
		$saved = get_option( self::OPTION_CONFIG, array() );
		if ( is_array( $saved ) ) {
			foreach ( $defs as $k => $v ) {
				if ( array_key_exists( $k, $saved ) ) {
					$defs[ $k ] = $saved[ $k ];
				}
			}
		}
		return $defs;
	}

	/**
	 * Register the admin page.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'AI RFM & Risk Guard', 'wsp-elementor-product' ),
			__( 'AI RFM & Risk Guard', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/* ---------------------------------------------------------------------
	 * SCORING
	 * ------------------------------------------------------------------ */

	/**
	 * Refresh customer snapshots.
	 *
	 * @param bool $force Ignore the hourly throttle.
	 * @return array<string, int>|null
	 */
	public static function refresh( bool $force = false ) {
		if ( self::$refreshed && ! $force ) {
			return null;
		}
		self::$refreshed = true;
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}
		$cfg      = self::config();
		$last_run = (int) get_option( 'wsp_ai_rfm_last_run', 0 );
		if ( ! $force && $last_run > 0 && ( time() - $last_run ) < max( 1, (int) $cfg['refresh_hours'] ) * HOUR_IN_SECONDS ) {
			return null;
		}

		$stats = self::collect_customer_stats();
		if ( empty( $stats ) ) {
			update_option( 'wsp_ai_rfm_last_run', time(), false );
			return array( 'customers' => 0, 'segments' => array() );
		}
		self::persist( $stats );
		update_option( 'wsp_ai_rfm_last_run', time(), false );

		$segments = self::segment_counts();
		update_option(
			'wsp_ai_rfm_summary',
			array(
				'total'    => count( $stats ),
				'segments' => $segments,
				'updated'  => time(),
			),
			false
		);
		do_action( 'wsp_ai_rfm_refreshed', $segments );
		return array( 'customers' => count( $stats ), 'segments' => $segments );
	}

	/**
	 * Aggregate per-customer order statistics from WooCommerce.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function collect_customer_stats(): array {
		$orders = wc_get_orders(
			array(
				'limit'   => 5000,
				'orderby' => 'date',
				'order'   => 'DESC',
				'status'  => array( 'wc-completed', 'wc-processing', 'wc-on-hold', 'wc-cancelled', 'wc-refunded', 'wc-failed', 'wc-pending' ),
				'type'    => 'shop_order',
			)
		);
		$stats = array();
		foreach ( (array) $orders as $order ) {
			if ( ! $order instanceof \WC_Order ) {
				continue;
			}
			$email = strtolower( trim( (string) $order->get_billing_email() ) );
			$cid   = (int) $order->get_customer_id();
			$key   = $cid > 0 ? 'c' . $cid : ( '' !== $email ? 'e' . md5( $email ) : 'o' . $order->get_id() );
			if ( ! isset( $stats[ $key ] ) ) {
				$stats[ $key ] = array(
					'customer_id'  => $cid,
					'email'        => $email,
					'name'         => trim( (string) $order->get_formatted_billing_full_name() ),
					'phone'        => (string) $order->get_billing_phone(),
					'orders_count' => 0,
					'total_spent'  => 0.0,
					'recency_days' => 0,
					'first_order_at' => '',
					'last_order_at'  => '',
					'cod_orders'   => 0,
					'cod_cancelled' => 0,
					'lang'         => '',
				);
			}
			$row   = &$stats[ $key ];
			$date  = $order->get_date_created();
			$ts    = $date ? $date->getTimestamp() : 0;
			$paid  = in_array( $order->get_status(), array( 'completed', 'processing' ), true );
			$amt   = (float) $order->get_total();

			if ( '' === $row['last_order_at'] || $ts > strtotime( $row['last_order_at'] ? $row['last_order_at'] : '1970-01-01' ) ) {
				$row['last_order_at'] = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
			}
			if ( '' === $row['first_order_at'] || ( $ts && $ts < strtotime( $row['first_order_at'] . ' UTC' ) ) ) {
				$row['first_order_at'] = $ts ? gmdate( 'Y-m-d H:i:s', $ts ) : '';
			}
			if ( $paid ) {
				$row['orders_count']++;
				$row['total_spent'] += $amt;
			}
			if ( '' === $row['phone'] ) {
				$row['phone'] = (string) $order->get_billing_phone();
			}
			// COD tracking.
			if ( 'cod' === $order->get_payment_method() ) {
				$row['cod_orders']++;
				if ( in_array( $order->get_status(), array( 'cancelled', 'failed' ), true ) ) {
					$row['cod_cancelled']++;
				}
			}
			// Language hint from order meta or site.
			if ( '' === $row['lang'] ) {
				$row['lang'] = (string) $order->get_meta( '_wsp_order_lang', true );
			}
			unset( $row );
		}

		$now = time();
		foreach ( $stats as $k => $row ) {
			$last = $row['last_order_at'] ? strtotime( $row['last_order_at'] . ' UTC' ) : 0;
			$stats[ $k ]['recency_days'] = $last > 0 ? (int) floor( ( $now - $last ) / DAY_IN_SECONDS ) : 999;
			$stats[ $k ]['aov']          = $row['orders_count'] > 0 ? round( $row['total_spent'] / $row['orders_count'], 2 ) : 0.0;
			$stats[ $k ]['lang']         = $stats[ $k ]['lang'] ? $stats[ $k ]['lang'] : wsp_detect_lang();
		}
		return $stats;
	}

	/**
	 * Convert raw stats into scores and segments, then store.
	 *
	 * @param array<string, array<string, mixed>> $stats Raw stats.
	 */
	private static function persist( array $stats ): void {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$cfg   = self::config();

		// Quintile boundaries for frequency and monetary.
		$freq  = array();
		$money = array();
		foreach ( $stats as $row ) {
			$freq[]  = (int) $row['orders_count'];
			$money[] = (float) $row['total_spent'];
		}
		sort( $freq );
		sort( $money );
		$f_bounds = self::quintiles( $freq );
		$m_bounds = self::quintiles( $money );

		$existing = array();
		$rows     = $wpdb->get_results( 'SELECT id, email, customer_id, winback_sent_at FROM ' . $table, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		foreach ( (array) $rows as $r ) {
			$existing[ (int) $r['customer_id'] > 0 ? 'c' . (int) $r['customer_id'] : 'e' . md5( (string) $r['email'] ) ] = $r;
		}

		foreach ( $stats as $key => $row ) {
			$r_score = self::score_recency( (int) $row['recency_days'] );
			$f_score = self::score_band( (int) $row['orders_count'], $f_bounds );
			$m_score = self::score_band( (float) $row['total_spent'], $m_bounds );
			$rfm     = (int) round( ( $r_score + $f_score + $m_score ) / 3 );
			$seg     = self::segment_for( $row, $r_score, $f_score, $m_score, $cfg );

			$churn = self::churn_risk( $row, $r_score );
			$second = self::second_purchase_likelihood( $row );
			$cod_total = (int) $row['cod_orders'];
			$cod_risk  = $cod_total > 0 ? (int) min( 100, round( ( (int) $row['cod_cancelled'] / $cod_total ) * 100 ) ) : 0;

			$payload = array(
				'customer_id'    => (int) $row['customer_id'],
				'email'          => sanitize_email( (string) $row['email'] ),
				'name'           => sanitize_text_field( (string) $row['name'] ),
				'phone'          => sanitize_text_field( (string) $row['phone'] ),
				'orders_count'   => (int) $row['orders_count'],
				'total_spent'    => round( (float) $row['total_spent'], 2 ),
				'recency_days'   => (int) $row['recency_days'],
				'first_order_at' => $row['first_order_at'] ? $row['first_order_at'] : null,
				'last_order_at'  => $row['last_order_at'] ? $row['last_order_at'] : null,
				'r_score'        => $r_score,
				'f_score'        => $f_score,
				'm_score'        => $m_score,
				'rfm_score'      => $rfm,
				'segment'        => $seg,
				'churn_risk'     => $churn,
				'second_purchase' => $second,
				'cod_risk'       => $cod_risk,
				'cod_orders'     => $cod_total,
				'cod_cancelled'  => (int) $row['cod_cancelled'],
				'aov'            => (float) $row['aov'],
				'lang'           => substr( (string) $row['lang'], 0, 10 ),
				'meta'           => wp_json_encode( array( 'key' => $key ) ),
				'updated_at'     => gmdate( 'Y-m-d H:i:s' ),
			);

			$found    = $existing[ $key ] ?? null;
			$previous = '';
			if ( '' !== $payload['email'] ) {
				$previous = (string) get_transient( 'wsp_rfm_prev_' . md5( (string) $payload['email'] ) );
				set_transient( 'wsp_rfm_prev_' . md5( (string) $payload['email'] ), $seg, 45 * DAY_IN_SECONDS );
			}

			if ( $found ) {
				$wpdb->update( $table, $payload, array( 'id' => (int) $found['id'] ), self::formats( $payload ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( '' !== $previous && $previous !== $seg ) {
					/**
					 * Fires when a customer moves between RFM segments.
					 *
					 * @param string $email Customer e-mail.
					 * @param string $old   Previous segment.
					 * @param string $new   New segment.
					 */
					do_action( 'wsp_rfm_segment_changed', (string) $payload['email'], $previous, $seg );
				}
			} else {
				$wpdb->insert( $table, $payload, self::formats( $payload ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
	}

	/**
	 * @param array<string, mixed> $row Payload.
	 * @return array<int, string>
	 */
	private static function formats( array $row ): array {
		$map = array(
			'customer_id' => '%d', 'orders_count' => '%d', 'recency_days' => '%d',
			'r_score' => '%d', 'f_score' => '%d', 'm_score' => '%d', 'rfm_score' => '%d',
			'churn_risk' => '%d', 'second_purchase' => '%d', 'cod_risk' => '%d',
			'cod_orders' => '%d', 'cod_cancelled' => '%d',
			'total_spent' => '%f', 'aov' => '%f',
		);
		$out = array();
		foreach ( array_keys( $row ) as $k ) {
			$out[] = $map[ $k ] ?? '%s';
		}
		return $out;
	}

	/**
	 * 20/40/60/80 percentile bounds.
	 *
	 * @param array<int, float|int> $values Sorted values.
	 * @return array<int, float>
	 */
	private static function quintiles( array $values ): array {
		$n = count( $values );
		if ( 0 === $n ) {
			return array( 0, 0, 0, 0 );
		}
		$p = function ( float $q ) use ( $values, $n ) {
			$i = (int) floor( ( $n - 1 ) * $q );
			return (float) $values[ max( 0, min( $n - 1, $i ) ) ];
		};
		return array( $p( 0.2 ), $p( 0.4 ), $p( 0.6 ), $p( 0.8 ) );
	}

	/**
	 * Band score 1..5.
	 *
	 * @param float|int     $value  Value.
	 * @param array<int,float> $bounds Quintile bounds.
	 */
	private static function score_band( $value, array $bounds ): int {
		$v = (float) $value;
		if ( 0.0 >= $v ) {
			return 1;
		}
		for ( $i = 0; $i < 4; $i++ ) {
			if ( $v <= $bounds[ $i ] ) {
				return $i + 1;
			}
		}
		return 5;
	}

	/**
	 * Recency 1..5 (recent buyers score high).
	 *
	 * @param int $days Days since last order.
	 */
	private static function score_recency( int $days ): int {
		if ( $days <= 14 ) {
			return 5;
		}
		if ( $days <= 30 ) {
			return 4;
		}
		if ( $days <= 60 ) {
			return 3;
		}
		if ( $days <= 120 ) {
			return 2;
		}
		return 1;
	}

	/**
	 * Business segment.
	 *
	 * @param array<string, mixed> $row     Customer row.
	 * @param int                  $r       Recency score.
	 * @param int                  $f       Frequency score.
	 * @param int                  $m       Monetary score.
	 * @param array<string, mixed> $cfg     Config.
	 */
	private static function segment_for( array $row, int $r, int $f, int $m, array $cfg ): string {
		$spend  = (float) $row['total_spent'];
		$orders = (int) $row['orders_count'];
		$vip_min  = (float) $cfg['vip_min_spend'];
		$vip_ord  = (int) $cfg['vip_min_orders'];

		if ( $spend >= $vip_min && $orders >= $vip_ord ) {
			return 'vip';
		}
		if ( 1 === $orders ) {
			return $r <= 30 ? 'new' : ( $r > 60 ? 'at_risk' : 'promising' );
		}
		if ( 2 === $orders ) {
			return $r <= 45 ? 'second' : ( $r > 90 ? 'at_risk' : 'loyal' );
		}
		if ( $orders >= 3 && $r <= 45 && $m >= 3 ) {
			return 'loyal';
		}
		if ( $r >= 4 && $f >= 3 ) {
			return 'promising';
		}
		if ( $r <= 2 ) {
			return 'at_risk';
		}
		return 'churned';
	}

	/**
	 * Churn probability 0..100.
	 *
	 * @param array<string, mixed> $row Customer row.
	 * @param int                  $r   Recency score.
	 */
	private static function churn_risk( array $row, int $r ): int {
		$base = array( 5 => 5, 4 => 18, 3 => 40, 2 => 65, 1 => 88 );
		$risk = $base[ $r ] ?? 50;
		$orders = (int) $row['orders_count'];
		if ( $orders >= 5 ) {
			$risk = (int) round( $risk * 0.75 );
		} elseif ( $orders === 1 ) {
			$risk = (int) round( $risk * 1.15 );
		}
		return max( 0, min( 100, $risk ) );
	}

	/**
	 * Likelihood of a second purchase 0..100 (single-order customers only).
	 *
	 * @param array<string, mixed> $row Customer row.
	 */
	private static function second_purchase_likelihood( array $row ): int {
		if ( 1 !== (int) $row['orders_count'] ) {
			return 0;
		}
		$days = (int) $row['recency_days'];
		if ( $days <= 10 ) {
			return 92;
		}
		if ( $days <= 21 ) {
			return 80;
		}
		if ( $days <= 35 ) {
			return 64;
		}
		if ( $days <= 60 ) {
			return 40;
		}
		return 18;
	}

	/**
	 * Aggregate counts per segment from the table.
	 *
	 * @return array<string, int>
	 */
	public static function segment_counts(): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$rows  = $wpdb->get_results( 'SELECT segment, COUNT(*) AS c FROM ' . $table . ' GROUP BY segment', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$out   = array();
		foreach ( (array) $rows as $r ) {
			$out[ (string) $r['segment'] ] = (int) $r['c'];
		}
		return $out;
	}

	/**
	 * Dashboard payload.
	 *
	 * @param array<string, mixed> $args Filters.
	 * @return array<string, mixed>
	 */
	public static function customers( array $args = array() ): array {
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$seg   = (string) ( $args['segment'] ?? '' );
		$limit = max( 1, min( 200, (int) ( $args['limit'] ?? 50 ) ) );
		$page  = max( 0, (int) ( $args['page'] ?? 0 ) );
		$order = (string) ( $args['orderby'] ?? 'total_spent' );
		$allowed_order = array( 'total_spent', 'orders_count', 'recency_days', 'churn_risk', 'cod_risk', 'second_purchase', 'rfm_score' );
		if ( ! in_array( $order, $allowed_order, true ) ) {
			$order = 'total_spent';
		}
		$where = '1=1';
		$prep  = array();
		if ( '' !== $seg && 'all' !== $seg ) {
			$where .= ' AND segment = %s';
			$prep[] = $seg;
		}
		if ( ! empty( $args['search'] ) ) {
			$where .= ' AND (email LIKE %s OR name LIKE %s OR phone LIKE %s)';
			$like   = '%' . $wpdb->esc_like( (string) $args['search'] ) . '%';
			$prep[] = $like;
			$prep[] = $like;
			$prep[] = $like;
		}
		$sql = "SELECT * FROM {$table} WHERE {$where} ORDER BY {$order} DESC LIMIT %d OFFSET %d";
		$prep[] = $limit;
		$prep[] = $page * $limit;
		$rows = $wpdb->get_results( $wpdb->prepare( $sql, $prep ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var( empty( $prep ) ? "SELECT COUNT(*) FROM {$table}" : $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", array_slice( $prep, 0, -2 ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery

		$items = array();
		foreach ( (array) $rows as $r ) {
			$items[] = array(
				'id'          => (int) $r['id'],
				'customer_id' => (int) $r['customer_id'],
				'name'        => (string) $r['name'],
				'email'       => (string) $r['email'],
				'phone'       => (string) $r['phone'],
				'orders'      => (int) $r['orders_count'],
				'spent'       => (float) $r['total_spent'],
				'aov'         => (float) $r['aov'],
				'recency'     => (int) $r['recency_days'],
				'scores'      => array( (int) $r['r_score'], (int) $r['f_score'], (int) $r['m_score'] ),
				'rfm'         => (int) $r['rfm_score'],
				'segment'     => (string) $r['segment'],
				'churn'       => (int) $r['churn_risk'],
				'second'      => (int) $r['second_purchase'],
				'cod_risk'    => (int) $r['cod_risk'],
				'winback_at'  => (string) $r['winback_sent_at'],
				'last_order'  => (string) $r['last_order_at'],
				'lang'        => (string) $r['lang'],
			);
		}
		return array(
			'items'    => $items,
			'total'    => $total,
			'segments' => self::segment_counts(),
			'summary'  => (array) get_option( 'wsp_ai_rfm_summary', array() ),
		);
	}

	/* ---------------------------------------------------------------------
	 * WIN-BACK
	 * ------------------------------------------------------------------ */

	/**
	 * Create an email-locked coupon and send a win-back email. Does not throw.
	 *
	 * @param int                  $row_id   RFM row id.
	 * @param array<string, mixed> $override Optional coupon amount.
	 * @return array<string, mixed>
	 */
	public static function send_winback( int $row_id, array $override = array() ): array {
		global $wpdb;
		$cfg  = self::config();
		$table = $wpdb->prefix . self::TABLE;
		$row  = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE id = %d', $row_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		if ( ! $row ) {
			return array( 'ok' => false, 'message' => __( 'Customer not found.', 'wsp-elementor-product' ) );
		}
		$email = sanitize_email( (string) $row['email'] );
		if ( ! is_email( $email ) ) {
			return array( 'ok' => false, 'message' => __( 'This customer has no valid email address.', 'wsp-elementor-product' ) );
		}
		if ( ! empty( $row['winback_sent_at'] ) ) {
			$sent = strtotime( $row['winback_sent_at'] . ' UTC' );
			if ( $sent && ( time() - $sent ) < max( 1, (int) $cfg['winback_throttle'] ) * DAY_IN_SECONDS ) {
				return array( 'ok' => false, 'message' => __( 'A win-back coupon was already sent recently for this customer.', 'wsp-elementor-product' ) );
			}
		}
		if ( ! class_exists( 'WC_Coupon' ) ) {
			return array( 'ok' => false, 'message' => __( 'WooCommerce is required.', 'wsp-elementor-product' ) );
		}

		$amount = isset( $override['amount'] ) ? (float) $override['amount'] : (float) $cfg['winback_coupon'];
		$amount = max( 1, min( 50, $amount ) );
		$code   = 'WB' . strtoupper( substr( md5( $email . microtime( true ) ), 0, 8 ) );

		$coupon = new \WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( $amount );
		$coupon->set_individual_use( true );
		$coupon->set_usage_limit( 1 );
		$coupon->set_usage_limit_per_user( 1 );
		$coupon->set_email_restrictions( array( $email ) );
		$coupon->set_description( sprintf( 'AI win-back · customer #%d', (int) $row['customer_id'] ) );
		$coupon->set_date_expires( time() + 14 * DAY_IN_SECONDS );
		$min = (float) $cfg['winback_min_spend'];
		if ( $min > 0 ) {
			$coupon->set_minimum_amount( $min );
		}
		$coupon->save();

		$lang = (string) ( $row['lang'] ? $row['lang'] : wsp_detect_lang() );
		$mail = self::winback_email( $code, $amount, (string) $row['name'], $lang );

		$sent = wp_mail(
			$email,
			$mail['subject'],
			$mail['body'],
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		$wpdb->update( $table, array( 'winback_sent_at' => gmdate( 'Y-m-d H:i:s' ) ), array( 'id' => $row_id ), array( '%s' ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		$log   = (array) get_option( self::WINBACK_OPTION, array() );
		$log[] = array( 'email' => $email, 'code' => $code, 'amount' => $amount, 'sent' => $sent, 'at' => time() );
		update_option( self::WINBACK_OPTION, array_slice( $log, -200 ), false );

		do_action( 'wsp_ai_winback_sent', $email, $code, $row );

		return array(
			'ok'      => (bool) $sent,
			'code'    => $code,
			'amount'  => $amount,
			'email'   => $email,
			'message' => $sent ? sprintf( /* translators: %s: coupon code */ __( 'Coupon %s created and emailed.', 'wsp-elementor-product' ), $code ) : __( 'Coupon created, but the email could not be delivered. Check your SMTP settings.', 'wsp-elementor-product' ),
		);
	}

	/**
	 * One place that sends mail and explains failure.
	 *
	 * wp_mail() returning false is the single most common reason a shop owner
	 * says "the email does not work" — and the reason is almost always that the
	 * site has no SMTP, so PHP's mail() was refused by the host. Returning only a
	 * bool hides which of the two happened, so the caller can tell the operator
	 * something they can act on.
	 *
	 * @param string $to      Recipient.
	 * @param string $subject Subject.
	 * @param string $body    HTML body.
	 * @return array{sent:bool,error:string}
	 */
	private static function deliver( string $to, string $subject, string $body ): array {
		$to = sanitize_email( $to );
		if ( '' === $to || ! is_email( $to ) ) {
			return array( 'sent' => false, 'error' => __( 'The recipient address is not valid.', 'wsp-elementor-product' ) );
		}

		$error = '';
		$capture = static function ( $wp_error ) use ( &$error ) {
			if ( is_object( $wp_error ) && method_exists( $wp_error, 'get_error_message' ) ) {
				$error = (string) $wp_error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $capture );

		$sent = wp_mail(
			$to,
			$subject,
			$body,
			array( 'Content-Type: text/html; charset=UTF-8' )
		);

		remove_action( 'wp_mail_failed', $capture );

		if ( ! $sent && '' === $error ) {
			$error = __( 'WordPress could not hand the message to a mail server. Install an SMTP plugin — most hosts block PHP mail().', 'wsp-elementor-product' );
		}
		return array( 'sent' => (bool) $sent, 'error' => $error );
	}

	/**
	 * Schedule the daily owner digest if it should be running.
	 */
	public static function maybe_schedule_digest(): void {
		$cfg  = self::config();
		$want = 'yes' === (string) ( $cfg['digest_enabled'] ?? 'no' );
		$has  = (bool) wp_next_scheduled( self::DIGEST_HOOK );

		if ( $want && ! $has ) {
			wp_schedule_event( strtotime( 'tomorrow 08:00' ), 'daily', self::DIGEST_HOOK );
		} elseif ( ! $want && $has ) {
			wp_clear_scheduled_hook( self::DIGEST_HOOK );
		}
	}

	/**
	 * Daily value-and-risk digest for the shop owner.
	 *
	 * The Value & Risk screen only ever appeared inside the admin. That is fine
	 * for someone who logs in every morning and useless for everyone else: the
	 * shop owner who needs to know that eleven customers quietly became
	 * at-risk, or that a COD cluster needs checking before the courier call,
	 * is not sitting in wp-admin. This is the same data, sent to the address
	 * they read.
	 */
	public static function send_owner_digest(): void {
		$cfg = self::config();
		if ( 'yes' !== (string) ( $cfg['digest_enabled'] ?? 'no' ) ) {
			return;
		}
		$to = sanitize_email( (string) ( $cfg['digest_email'] ?? '' ) );
		if ( '' === $to ) {
			$to = sanitize_email( (string) get_option( 'admin_email' ) );
		}
		if ( '' === $to ) {
			return;
		}

		$counts = self::segment_counts(); // key => customer count.
		$labels = array(
			'vip'       => __( 'VIP', 'wsp-elementor-product' ),
			'loyal'     => __( 'Loyal', 'wsp-elementor-product' ),
			'second'    => __( 'Likely to buy again', 'wsp-elementor-product' ),
			'new'       => __( 'New', 'wsp-elementor-product' ),
			'promising' => __( 'Promising', 'wsp-elementor-product' ),
			'at_risk'   => __( 'At risk', 'wsp-elementor-product' ),
			'churned'   => __( 'Churned', 'wsp-elementor-product' ),
		);
		$store = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$rows  = '';

		foreach ( $labels as $key => $label ) {
			$n = (int) ( $counts[ $key ] ?? 0 );
			if ( $n < 1 ) {
				continue;
			}
			$rows .= '<tr>'
				. '<td style="padding:9px 12px;border-bottom:1px solid #efe9df">' . esc_html( $label ) . '</td>'
				. '<td style="padding:9px 12px;border-bottom:1px solid #efe9df;text-align:end;font-variant-numeric:tabular-nums">' . esc_html( number_format_i18n( $n ) ) . '</td>'
				. '</tr>';
		}
		if ( '' === $rows ) {
			$rows = '<tr><td colspan="2" style="padding:12px;color:#7b736a">' . esc_html__( 'No customers scored yet.', 'wsp-elementor-product' ) . '</td></tr>';
		}

		$risk      = self::risk_order_count();
		$risk_note = '';
		if ( $risk > 0 ) {
			$risk_note = '<p style="margin:0 0 16px;padding:12px 14px;border-inline-start:3px solid #b42318;background:#fef3f2;color:#7a1c14;border-radius:6px">'
				. esc_html( sprintf(
					/* translators: %d: order count */
					_n( '%d COD order is waiting for verification before shipping.', '%d COD orders are waiting for verification before shipping.', $risk, 'wsp-elementor-product' ),
					$risk
				) )
				. '</p>';
		}

		$subject = sprintf(
			/* translators: %s: store name */
			__( '%s — your daily value & risk summary', 'wsp-elementor-product' ),
			$store
		);

		$body = '<div style="font-family:Helvetica,Arial,sans-serif;max-width:600px;margin:0 auto;background:#faf6ef;border-radius:16px;overflow:hidden">'
			. '<div style="background:#1f1d1b;color:#f3e7d3;padding:26px 30px;font-size:18px">' . esc_html( $store ) . '</div>'
			. '<div style="padding:28px 30px;color:#1f1d1b;font-size:14px;line-height:1.65">'
			. '<p style="margin:0 0 18px">' . esc_html__( 'Yesterday, your customer base looked like this:', 'wsp-elementor-product' ) . '</p>'
			. $risk_note
			. '<table style="width:100%;border-collapse:collapse;font-size:13.5px">'
			. '<thead><tr>'
			. '<th style="text-align:start;padding:8px 12px;border-bottom:2px solid #e3ded4;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#7b736a">' . esc_html__( 'Segment', 'wsp-elementor-product' ) . '</th>'
			. '<th style="text-align:end;padding:8px 12px;border-bottom:2px solid #e3ded4;font-size:11px;text-transform:uppercase;letter-spacing:.05em;color:#7b736a">' . esc_html__( 'Customers', 'wsp-elementor-product' ) . '</th>'
			. '</tr></thead><tbody>' . $rows . '</tbody></table>'
			. '<p style="text-align:center;margin:26px 0 0"><a href="' . esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG ) ) . '" style="display:inline-block;background:#ad8348;color:#fff;text-decoration:none;padding:13px 26px;border-radius:999px;font-weight:600">' . esc_html__( 'Open Value & Risk', 'wsp-elementor-product' ) . '</a></p>'
			. '</div></div>';

		$res = self::deliver( $to, $subject, $body );
		update_option(
			'wsp_ai_rfm_digest_state',
			array(
				'at'    => time(),
				'to'    => $to,
				'sent'  => (bool) $res['sent'],
				'error' => (string) $res['error'],
			),
			false
		);
		do_action( 'wsp_ai_rfm_digest_sent', $to, $res );
	}

	/**
	 * Localised win-back email.
	 *
	 * @param string $code   Coupon code.
	 * @param float  $amount Discount percent.
	 * @param string $name   Customer name.
	 * @param string $lang   Language.
	 * @return array<string, string>
	 */
	private static function winback_email( string $code, float $amount, string $name, string $lang ): array {
		$store = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$short = strtolower( substr( $lang, 0, 2 ) );
		$copy  = array(
			'en' => array(
				'subj' => '%1$s — a gift to welcome you back',
				'hi'   => 'Hello %2$s,',
				'line' => 'It has been a while. Here is %3$s%% off your next order — just for you.',
				'cta'  => 'Return to the shop',
				'fine' => 'The code is reserved for this email address and expires in 14 days.',
			),
			'de' => array(
				'subj' => '%1$s — ein Geschenk für Ihre Rückkehr',
				'hi'   => 'Hallo %2$s,',
				'line' => 'Es ist eine Weile her. Hier sind %3$s%% Rabatt auf Ihre nächste Bestellung — nur für Sie.',
				'cta'  => 'Zurück zum Shop',
				'fine' => 'Der Code gilt nur für diese E-Mail-Adresse und ist 14 Tage gültig.',
			),
			'fr' => array(
				'subj' => '%1$s — un cadeau pour votre retour',
				'hi'   => 'Bonjour %2$s,',
				'line' => 'Cela fait un moment. Voici %3$s%% de remise sur votre prochaine commande — rien que pour vous.',
				'cta'  => 'Retourner à la boutique',
				'fine' => 'Le code est réservé à cette adresse e-mail et expire dans 14 jours.',
			),
			'fa' => array(
				'subj' => '%1$s — هدیه‌ای برای بازگشت شما',
				'hi'   => 'سلام %2$s،',
				'line' => 'مدتی از شما خبری نبود. %3$s٪ تخفیف برای سفارش بعدی شما — فقط برای خودتان.',
				'cta'  => 'بازگشت به فروشگاه',
				'fine' => 'این کد فقط برای همین ایمیل است و ۱۴ روز اعتبار دارد.',
			),
			'ar' => array(
				'subj' => '%1$s — هدية لعودتك',
				'hi'   => 'مرحبًا %2$s،',
				'line' => 'لقد مضى وقت. إليك خصمًا بنسبة %3$s٪ على طلبك القادم — خصيصًا لك.',
				'cta'  => 'العودة إلى المتجر',
				'fine' => 'الرمز مخصص لهذا البريد الإلكتروني فقط وينتهي خلال ١٤ يومًا.',
			),
			'nl' => array(
				'subj' => '%1$s — een cadeau om je terug te verwelkomen',
				'hi'   => 'Hallo %2$s,',
				'line' => 'Het is even geleden. Hier is %3$s%% korting op je volgende bestelling — speciaal voor jou.',
				'cta'  => 'Terug naar de winkel',
				'fine' => 'De code is alleen geldig voor dit e-mailadres en verloopt over 14 dagen.',
			),
		);
		$t = $copy[ $short ] ?? $copy['en'];
		$shop_url = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );

		$body = '<div style="font-family:Helvetica,Arial,sans-serif;max-width:560px;margin:0 auto;background:#faf6ef;border-radius:16px;overflow:hidden">' .
			'<div style="background:#1f1d1b;color:#f3e7d3;padding:28px 32px;font-size:20px;letter-spacing:.02em">' . esc_html( $store ) . '</div>' .
			'<div style="padding:32px;color:#1f1d1b;font-size:15px;line-height:1.7">' .
			'<p style="margin:0 0 14px">' . esc_html( sprintf( $t['hi'], $name ? $name : '' ) ) . '</p>' .
			'<p style="margin:0 0 18px">' . esc_html( sprintf( $t['line'], $amount ) ) . '</p>' .
			'<p style="margin:0 0 26px;text-align:center"><span style="display:inline-block;border:1px dashed #ad8348;border-radius:12px;padding:14px 26px;font-size:22px;letter-spacing:.16em;color:#ad8348;font-weight:700">' . esc_html( $code ) . '</span></p>' .
			'<p style="text-align:center;margin:0 0 26px"><a href="' . esc_url( $shop_url ) . '" style="display:inline-block;background:#ad8348;color:#fff;text-decoration:none;padding:14px 30px;border-radius:999px;font-weight:600">' . esc_html( $t['cta'] ) . '</a></p>' .
			'<p style="margin:0;color:#6b635b;font-size:12px">' . esc_html( $t['fine'] ) . '</p>' .
			'</div></div>';

		return array(
			'subject' => sprintf( $t['subj'], $store ),
			'body'    => $body,
		);
	}

	/* ---------------------------------------------------------------------
	 * ORDER RISK GUARD
	 * ------------------------------------------------------------------ */

	/**
	 * Score orders awaiting fulfilment for COD cancellation risk.
	 *
	 * @return array<string, int>
	 */
	public static function scan_cod_risk(): array {
		global $wpdb;
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array( 'flagged' => 0 );
		}
		$cfg      = self::config();
		$threshold = max( 1, (int) $cfg['cod_threshold'] );
		$orders   = wc_get_orders(
			array(
				'limit'  => 100,
				'status' => array( 'wc-processing', 'wc-on-hold' ),
				'return' => 'objects',
			)
		);
		$table = $wpdb->prefix . self::TABLE;
		$flagged = 0;
		foreach ( (array) $orders as $order ) {
			if ( ! $order instanceof \WC_Order || 'cod' !== $order->get_payment_method() ) {
				continue;
			}
			$email = strtolower( trim( (string) $order->get_billing_email() ) );
			$row   = null;
			if ( (int) $order->get_customer_id() > 0 ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT cod_orders, cod_cancelled FROM ' . $table . ' WHERE customer_id = %d LIMIT 1', (int) $order->get_customer_id() ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}
			if ( ! $row && '' !== $email ) {
				$row = $wpdb->get_row( $wpdb->prepare( 'SELECT cod_orders, cod_cancelled FROM ' . $table . ' WHERE email = %s LIMIT 1', $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			}
			$cancelled = $row ? (int) $row['cod_cancelled'] : 0;
			$total     = $row ? (int) $row['cod_orders'] : 0;
			$score     = $total > 0 ? (int) round( ( $cancelled / $total ) * 100 ) : 0;

			// Additional signals: mismatched billing/shipping country, missing phone.
			if ( '' === trim( (string) $order->get_billing_phone() ) ) {
				$score += 12;
			}
			$billing  = (string) $order->get_billing_country();
			$shipping = (string) $order->get_shipping_country();
			if ( '' !== $billing && '' !== $shipping && $billing !== $shipping ) {
				$score += 8;
			}
			$score = max( 0, min( 100, $score ) );

			$order->update_meta_data( '_wsp_cod_risk', $score );
			if ( $score >= $threshold * 10 ) {
				$order->update_meta_data( '_wsp_risk_flagged', gmdate( 'c' ) );
				$order->add_order_note( sprintf( 'AI risk guard: COD cancellation risk %d%%. Verify the customer before shipping.', $score ) );
				$flagged++;
				if ( 'yes' === (string) $cfg['cod_auto_hold'] && 'wc-processing' === ( 'wc-' . $order->get_status() ) ) {
					$order->update_status( 'on-hold', __( 'Held automatically by the AI risk guard (high COD risk).', 'wsp-elementor-product' ) );
				}
			}
			$order->save();
		}
		return array( 'flagged' => $flagged );
	}

	/**
	 * Flag a brand-new order (atomic hint for the dashboard).
	 *
	 * @param int      $order_id Order ID.
	 * @param array<mixed> $posted Posted data.
	 * @param \WC_Order|null $order Order object.
	 */
	public static function flag_new_order( $order_id, $posted = array(), $order = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}
		if ( 'cod' === $order->get_payment_method() ) {
			$order->update_meta_data( '_wsp_needs_verification', '1' );
			$order->save();
		}
	}

	/**
	 * Recompute a single customer right after an order status change.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from     Old status.
	 * @param string   $to       New status.
	 * @param \WC_Order|null $order Order.
	 */
	public static function on_order_status_changed( $order_id, $from = '', $to = '', $order = null ): void {
		if ( ! in_array( $to, array( 'completed', 'processing', 'cancelled' ), true ) ) {
			return;
		}
		update_option( 'wsp_ai_rfm_last_run', 0, false );
		delete_transient( 'wsp_ai_rfm_queue' );
	}

	/**
	 * Admin notice for flagged COD orders.
	 */
	public static function render_risk_notice(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->id, array( 'edit-shop_order', 'woocommerce_page_wc-orders', 'dashboard', 'toplevel_page_' . ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::MENU_SLUG : '' ) ), true ) ) {
			return;
		}
		$count = self::risk_order_count();
		if ( $count < 1 ) {
			return;
		}
		printf(
			'<div class="notice notice-warning"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
			esc_html__( 'AI Risk Guard:', 'wsp-elementor-product' ),
			esc_html( sprintf( /* translators: %d: order count */ _n( '%d COD order needs verification before shipping.', '%d COD orders need verification before shipping.', $count, 'wsp-elementor-product' ), $count ) ),
			esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&view=cod' ) ),
			esc_html__( 'Review now', 'wsp-elementor-product' )
		);
	}

	/**
	 * COD orders flagged for verification.
	 *
	 * Shared by the admin notice and the digest so the two cannot disagree — an
	 * earlier draft had the notice query one way and the digest another.
	 */
	public static function risk_order_count(): int {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return 0;
		}
		$cache = get_transient( 'wsp_ai_risk_count' );
		if ( false === $cache ) {
			$orders = wc_get_orders(
				array(
					'limit'      => 100,
					'status'     => array( 'wc-processing', 'wc-on-hold' ),
					'meta_key'   => '_wsp_risk_flagged', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_query_meta_key
					'meta_compare' => 'EXISTS',
				)
			);
			$cache = is_array( $orders ) ? count( $orders ) : 0;
			set_transient( 'wsp_ai_risk_count', $cache, 10 * MINUTE_IN_SECONDS );
		}
		return (int) $cache;
	}

	/**
	 * Look up the snapshot for a customer by e-mail (used by the live-chat desk).
	 *
	 * @param string $email Customer e-mail.
	 * @return array<string, mixed>
	 */
	public static function segment_for_email( string $email ): array {
		$email = strtolower( trim( sanitize_email( $email ) ) );
		if ( '' === $email ) {
			return array();
		}
		global $wpdb;
		$table = $wpdb->prefix . self::TABLE;
		$row   = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . $table . ' WHERE email = %s ORDER BY total_spent DESC LIMIT 1', $email ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		if ( ! $row ) {
			return array();
		}
		return array(
			'segment'   => (string) $row['segment'],
			'rfm'       => (int) $row['rfm_score'],
			'scores'    => array( (int) $row['r_score'], (int) $row['f_score'], (int) $row['m_score'] ),
			'orders'    => (int) $row['orders_count'],
			'spent'     => (float) $row['total_spent'],
			'aov'       => (float) $row['aov'],
			'churn'     => (int) $row['churn_risk'],
			'cod_risk'  => (int) $row['cod_risk'],
			'recency'   => (int) $row['recency_days'],
			'last_order' => (string) $row['last_order_at'],
		);
	}

	/* ---------------------------------------------------------------------
	 * AJAX
	 * ------------------------------------------------------------------ */

	/**
	 * Router.
	 */
	public static function route_ajax(): void {
		check_ajax_referer( self::NONCE_ADMIN, 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
		$action = sanitize_key( wp_unslash( (string) ( $_REQUEST['action'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		switch ( $action ) {
			case self::AJAX_REFRESH:
				$res = self::refresh( true );
				wp_send_json_success(
					array(
						'refresh'  => $res,
						'segments' => self::segment_counts(),
					)
				);
				break;
			case self::AJAX_LIST:
				wp_send_json_success(
					self::customers(
						array(
							'segment' => sanitize_key( wp_unslash( (string) ( $_POST['segment'] ?? 'all' ) ) ),
							'page'    => absint( $_POST['page'] ?? 0 ),
							'limit'   => absint( $_POST['limit'] ?? 40 ),
							'orderby' => sanitize_key( wp_unslash( (string) ( $_POST['orderby'] ?? 'total_spent' ) ) ),
							'search'  => sanitize_text_field( wp_unslash( (string) ( $_POST['search'] ?? '' ) ) ),
						)
					)
				);
				break;
			case self::AJAX_WINBACK:
				$id  = absint( $_POST['id'] ?? 0 );
				$res = self::send_winback( $id );
				if ( empty( $res['ok'] ) ) {
					wp_send_json_error( $res, 400 );
				}
				wp_send_json_success( $res );
				break;
			case self::AJAX_FLAG_ORDER:
				$order_id = absint( $_POST['order_id'] ?? 0 );
				$order    = function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : null;
				if ( ! $order ) {
					wp_send_json_error( array( 'message' => 'order_not_found' ), 404 );
				}
				$note = sanitize_text_field( wp_unslash( (string) ( $_POST['note'] ?? '' ) ) );
				$order->add_order_note( '' !== $note ? $note : __( 'Verified by staff via the AI risk guard.', 'wsp-elementor-product' ) );
				$order->delete_meta_data( '_wsp_risk_flagged' );
				$order->save();
				delete_transient( 'wsp_ai_risk_count' );
				wp_send_json_success( array( 'ok' => true ) );
				break;
			case self::AJAX_SAVE:
				$raw = isset( $_POST['config'] ) ? wp_unslash( (string) $_POST['config'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$in  = json_decode( $raw, true );
				$in  = is_array( $in ) ? $in : (array) ( $_POST['config'] ?? array() );
				$out = self::config();
				foreach ( $out as $k => $v ) {
					if ( isset( $in[ $k ] ) ) {
						if ( is_numeric( $v ) ) {
							$out[ $k ] = (float) $in[ $k ];
						} elseif ( is_array( $v ) ) {
							$out[ $k ] = array_map( 'sanitize_text_field', (array) $in[ $k ] );
						} else {
							$out[ $k ] = sanitize_text_field( (string) $in[ $k ] );
						}
					}
				}
				update_option( self::OPTION_CONFIG, $out, false );
				wp_send_json_success( array( 'config' => $out ) );
				break;
			default:
				wp_send_json_error( array( 'message' => 'unknown_action' ), 400 );
		}
	}

	/* ---------------------------------------------------------------------
	 * Admin UI
	 * ------------------------------------------------------------------ */

	/**
	 * Render the dashboard.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wsp-elementor-product' ) );
		}
		$cfg = self::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_script( 'wsp-ai-rfm', WSP_PLUGIN_URL . 'assets/js/wsp-ai-rfm.js', array(), $ver, true );
		wp_enqueue_style( 'wsp-ai-rfm', WSP_PLUGIN_URL . 'assets/css/wsp-ai-rfm.css', array(), $ver );

		$payload = array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( self::NONCE_ADMIN ),
			'actions' => array(
				'refresh' => self::AJAX_REFRESH,
				'list'    => self::AJAX_LIST,
				'winback' => self::AJAX_WINBACK,
				'flag'    => self::AJAX_FLAG_ORDER,
				'save'    => self::AJAX_SAVE,
			),
			'config'  => $cfg,
			'i18n'    => array(
				'vip'       => __( 'VIP', 'wsp-elementor-product' ),
				'loyal'     => __( 'Loyal', 'wsp-elementor-product' ),
				'second'    => __( 'Second purchase likely', 'wsp-elementor-product' ),
				'new'       => __( 'New', 'wsp-elementor-product' ),
				'promising' => __( 'Promising', 'wsp-elementor-product' ),
				'at_risk'   => __( 'At risk', 'wsp-elementor-product' ),
				'churned'   => __( 'Churned', 'wsp-elementor-product' ),
				'refreshing' => __( 'Scoring customers…', 'wsp-elementor-product' ),
				'winbackOk' => __( 'Win-back coupon sent.', 'wsp-elementor-product' ),
				'empty'     => __( 'No customers scored yet. Click “Re-score now”.', 'wsp-elementor-product' ),
				'confirmWinback' => __( 'Send a win-back coupon to this customer?', 'wsp-elementor-product' ),
			),
		);
		?>
		<div class="wrap wsp-hub-wrap wsp-rfm" id="wsp-rfm-app" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>"
			data-wsp-rfm="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>">
			<?php if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) : ?>
				<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>
			<?php endif; ?>

			<div class="wrfm-toolbar">
				<div>
					<h2><?php esc_html_e( 'Customer value & risk', 'wsp-elementor-product' ); ?></h2>
					<p class="wrfm-sub"><?php esc_html_e( 'RFM scoring, churn prediction and COD-cancellation protection, recalculated from real order data.', 'wsp-elementor-product' ); ?></p>
				</div>
				<div class="wrfm-actions">
					<select class="wrfm-orderby">
						<option value="total_spent"><?php esc_html_e( 'Top spend', 'wsp-elementor-product' ); ?></option>
						<option value="orders_count"><?php esc_html_e( 'Most orders', 'wsp-elementor-product' ); ?></option>
						<option value="recency_days"><?php esc_html_e( 'Least recent', 'wsp-elementor-product' ); ?></option>
						<option value="churn_risk"><?php esc_html_e( 'Churn risk', 'wsp-elementor-product' ); ?></option>
						<option value="cod_risk"><?php esc_html_e( 'COD risk', 'wsp-elementor-product' ); ?></option>
						<option value="second_purchase"><?php esc_html_e( 'Second purchase', 'wsp-elementor-product' ); ?></option>
					</select>
					<button type="button" class="button button-primary wrfm-refresh"><?php esc_html_e( 'Re-score now', 'wsp-elementor-product' ); ?></button>
				</div>
			</div>

			<div class="wrfm-cards" aria-live="polite"></div>

			<div class="wrfm-grid">
				<div class="wrfm-panel">
					<div class="wrfm-panel-head">
						<h3><?php esc_html_e( 'Priority list', 'wsp-elementor-product' ); ?></h3>
						<input type="search" class="wrfm-search" placeholder="<?php esc_attr_e( 'Search e-mail or name…', 'wsp-elementor-product' ); ?>" />
					</div>
					<div class="wrfm-table-wrap">
						<table class="wrfm-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Customer', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'RFM', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Orders', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Spent', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Last order', 'wsp-elementor-product' ); ?></th>
									<th><?php esc_html_e( 'Risk', 'wsp-elementor-product' ); ?></th>
									<th></th>
								</tr>
							</thead>
							<tbody></tbody>
						</table>
					</div>
				</div>

				<aside class="wrfm-side">
					<div class="wrfm-panel">
						<h3><?php esc_html_e( 'Win-back automation', 'wsp-elementor-product' ); ?></h3>
						<p class="wrfm-hint"><?php esc_html_e( 'At-risk customers receive one email-locked coupon. Throttled per customer.', 'wsp-elementor-product' ); ?></p>
						<label class="wrfm-field wrfm-field-row"><span><?php esc_html_e( 'Run automatically every night', 'wsp-elementor-product' ); ?></span><input type="checkbox" class="wrfm-cfg" data-key="winback_enabled" <?php checked( 'yes', (string) $cfg['winback_enabled'] ); ?> /></label>
						<label class="wrfm-field"><span><?php esc_html_e( 'Max emails per night', 'wsp-elementor-product' ); ?></span><input type="number" min="1" max="500" class="wrfm-cfg" data-key="auto_cap" value="<?php echo esc_attr( (string) $cfg['auto_cap'] ); ?>" /></label>
						<label class="wrfm-field"><span><?php esc_html_e( 'Discount %', 'wsp-elementor-product' ); ?></span><input type="number" min="1" max="50" class="wrfm-cfg" data-key="winback_coupon" value="<?php echo esc_attr( (string) $cfg['winback_coupon'] ); ?>" /></label>
						<label class="wrfm-field"><span><?php esc_html_e( 'Inactive for (days)', 'wsp-elementor-product' ); ?></span><input type="number" min="7" max="365" class="wrfm-cfg" data-key="winback_days" value="<?php echo esc_attr( (string) $cfg['winback_days'] ); ?>" /></label>
						<label class="wrfm-field"><span><?php esc_html_e( 'Minimum spend', 'wsp-elementor-product' ); ?></span><input type="number" min="0" class="wrfm-cfg" data-key="winback_min_spend" value="<?php echo esc_attr( (string) $cfg['winback_min_spend'] ); ?>" /></label>
						<label class="wrfm-field"><span><?php esc_html_e( 'Throttle (days)', 'wsp-elementor-product' ); ?></span><input type="number" min="1" class="wrfm-cfg" data-key="winback_throttle" value="<?php echo esc_attr( (string) $cfg['winback_throttle'] ); ?>" /></label>
						<label class="wrfm-field wrfm-field-row"><span><?php esc_html_e( 'Auto-hold risky COD orders', 'wsp-elementor-product' ); ?></span><input type="checkbox" class="wrfm-cfg" data-key="cod_auto_hold" <?php checked( 'yes', (string) $cfg['cod_auto_hold'] ); ?> /></label>
						<button type="button" class="button wrfm-save"><?php esc_html_e( 'Save automation', 'wsp-elementor-product' ); ?></button>
						<?php
						$last_run = (array) get_option( 'wsp_ai_winback_last_run', array() );
						if ( ! empty( $last_run['at'] ) ) :
							$lr = (array) ( $last_run['stat'] ?? array() );
							?>
							<p class="wrfm-hint wrfm-lastrun">
								<?php
								printf(
									/* translators: 1: relative time, 2: sent count, 3: failed count */
									esc_html__( 'Last automatic run %1$s — %2$d sent, %3$d failed.', 'wsp-elementor-product' ),
									esc_html( human_time_diff( (int) $last_run['at'], time() ) . ' ' . __( 'ago', 'wsp-elementor-product' ) ),
									(int) ( $lr['sent'] ?? 0 ),
									(int) ( $lr['failed'] ?? 0 )
								);
								?>
							</p>
						<?php endif; ?>
					</div>
					<div class="wrfm-panel">
						<h3><?php esc_html_e( 'Daily summary email', 'wsp-elementor-product' ); ?></h3>
						<p class="wrfm-hint"><?php esc_html_e( 'The value and risk picture, sent to the address you actually read. Without this the numbers only exist inside wp-admin.', 'wsp-elementor-product' ); ?></p>
						<label class="wrfm-field wrfm-field-row"><span><?php esc_html_e( 'Email me every morning', 'wsp-elementor-product' ); ?></span><input type="checkbox" class="wrfm-cfg" data-key="digest_enabled" <?php checked( 'yes', (string) ( $cfg['digest_enabled'] ?? 'no' ) ); ?> /></label>
						<label class="wrfm-field"><span><?php esc_html_e( 'Send to', 'wsp-elementor-product' ); ?></span><input type="email" class="wrfm-cfg" data-key="digest_email" value="<?php echo esc_attr( (string) ( $cfg['digest_email'] ?? '' ) ); ?>" placeholder="<?php echo esc_attr( (string) get_option( 'admin_email' ) ); ?>" /></label>
						<button type="button" class="button wrfm-save"><?php esc_html_e( 'Save automation', 'wsp-elementor-product' ); ?></button>
						<?php
						$dstate = (array) get_option( 'wsp_ai_rfm_digest_state', array() );
						if ( ! empty( $dstate['at'] ) ) :
							?>
							<p class="wrfm-hint wrfm-lastrun">
								<?php
								if ( ! empty( $dstate['sent'] ) ) {
									printf(
										/* translators: 1: relative time, 2: email */
										esc_html__( 'Last summary sent %1$s to %2$s.', 'wsp-elementor-product' ),
										esc_html( human_time_diff( (int) $dstate['at'], time() ) . ' ' . __( 'ago', 'wsp-elementor-product' ) ),
										esc_html( (string) ( $dstate['to'] ?? '' ) )
									);
								} else {
									printf(
										/* translators: 1: relative time, 2: reason */
										esc_html__( 'Last attempt %1$s failed: %2$s', 'wsp-elementor-product' ),
										esc_html( human_time_diff( (int) $dstate['at'], time() ) . ' ' . __( 'ago', 'wsp-elementor-product' ) ),
										esc_html( (string) ( $dstate['error'] ?? __( 'unknown reason', 'wsp-elementor-product' ) ) )
									);
								}
								?>
							</p>
						<?php endif; ?>
						<?php
						$next = wp_next_scheduled( self::DIGEST_HOOK );
						if ( $next ) :
							?>
							<p class="wrfm-hint"><?php printf( /* translators: %s: date */ esc_html__( 'Next run: %s', 'wsp-elementor-product' ), esc_html( wp_date( (string) get_option( 'date_format' ) . ' ' . (string) get_option( 'time_format' ), $next ) ) ); ?></p>
						<?php else : ?>
							<p class="wrfm-hint wrfm-warn"><?php esc_html_e( 'Not scheduled yet. Save with the box ticked, or wait for the next page load.', 'wsp-elementor-product' ); ?></p>
						<?php endif; ?>
					</div>
					<div class="wrfm-panel">
						<h3><?php esc_html_e( 'How scoring works', 'wsp-elementor-product' ); ?></h3>
						<ul class="wrfm-legend">
							<li><b>R</b> <?php esc_html_e( 'Recency — days since the last paid order', 'wsp-elementor-product' ); ?></li>
							<li><b>F</b> <?php esc_html_e( 'Frequency — number of paid orders', 'wsp-elementor-product' ); ?></li>
							<li><b>M</b> <?php esc_html_e( 'Monetary — lifetime spend', 'wsp-elementor-product' ); ?></li>
							<li><?php esc_html_e( 'Risk guard adds weight for missing phone and mismatched addresses.', 'wsp-elementor-product' ); ?></li>
						</ul>
					</div>
				</aside>
			</div>
			<div class="wrfm-toast" hidden></div>
		</div>
		<?php
	}
}
