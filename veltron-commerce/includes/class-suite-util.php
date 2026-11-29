<?php
/**
 * Shared utilities for the Veltron growth suite (Sections B–E).
 *
 * One event store, one admin look, one settings sanitiser — so twenty modules
 * stay consistent and none of them re-invents capability checks or logging.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Suite_Util {

	const DB_OPTION = 'wsp_suite_db_version';
	const DB_VERSION = '1.0.0';

	/**
	 * Register the shared schema installer.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'maybe_install_schema' ), 5 );
	}

	/* ---------------------------------------------------------------------
	 * Schema & event store
	 * ------------------------------------------------------------------ */

	/**
	 * Events table name.
	 */
	public static function events_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_events';
	}

	/**
	 * Flow runs table name.
	 */
	public static function runs_table(): string {
		global $wpdb;
		return $wpdb->prefix . 'wsp_flow_runs';
	}

	/**
	 * Create the shared tables once per DB version.
	 */
	public static function maybe_install_schema(): void {
		if ( get_option( self::DB_OPTION ) === self::DB_VERSION ) {
			return;
		}
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		$events  = self::events_table();
		$runs    = self::runs_table();

		$sql_events = "CREATE TABLE {$events} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			event varchar(48) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			session_id varchar(64) NOT NULL DEFAULT '',
			value decimal(18,2) NOT NULL DEFAULT 0,
			props longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY event (event),
			KEY object_id (object_id),
			KEY created_at (created_at)
		) {$charset};";

		$sql_runs = "CREATE TABLE {$runs} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			flow_id varchar(64) NOT NULL DEFAULT '',
			subject_id bigint(20) unsigned NOT NULL DEFAULT 0,
			email varchar(190) NOT NULL DEFAULT '',
			status varchar(16) NOT NULL DEFAULT 'running',
			node_index int(11) NOT NULL DEFAULT 0,
			run_at datetime NULL DEFAULT NULL,
			context longtext NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY flow_id (flow_id),
			KEY status (status),
			KEY run_at (run_at)
		) {$charset};";

		dbDelta( $sql_events );
		dbDelta( $sql_runs );

		update_option( self::DB_OPTION, self::DB_VERSION, false );
	}

	/**
	 * Record an analytics event. Cheap, non-blocking in spirit (single insert).
	 *
	 * @param string               $event     Snake_case event name.
	 * @param array<string, mixed> $props     Extra properties (JSON encoded).
	 * @param int                  $object_id Related product/order id.
	 */
	public static function track( string $event, array $props = array(), int $object_id = 0 ): void {
		global $wpdb;
		$event = substr( preg_replace( '/[^a-z0-9_]/', '', strtolower( $event ) ), 0, 48 );
		if ( '' === $event ) {
			return;
		}
		$session = '';
		if ( function_exists( 'WC' ) && WC()->session ) {
			$session = (string) WC()->session->get_customer_id();
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::events_table(),
			array(
				'event'      => $event,
				'object_id'  => absint( $object_id ),
				'user_id'    => get_current_user_id(),
				'session_id' => substr( $session, 0, 64 ),
				'value'      => (float) ( $props['value'] ?? 0 ),
				'props'      => wp_json_encode( $props ),
				'created_at' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%d', '%d', '%s', '%f', '%s', '%s' )
		);
	}

	/**
	 * Count distinct events between two dates.
	 *
	 * @param array<int, string> $events Event names.
	 * @param string             $from   Y-m-d (UTC).
	 * @param string             $to     Y-m-d (UTC).
	 * @return array<string, int>
	 */
	public static function counts( array $events, string $from, string $to ): array {
		global $wpdb;
		if ( empty( $events ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $events ), '%s' ) );
		$params       = array_merge( $events, array( $from . ' 00:00:00', $to . ' 23:59:59' ) );
		$sql          = 'SELECT event, COUNT(*) AS c FROM ' . self::events_table() . " WHERE event IN ({$placeholders}) AND created_at BETWEEN %s AND %s GROUP BY event";
		$rows         = $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$out          = array_fill_keys( $events, 0 );
		foreach ( (array) $rows as $row ) {
			$out[ (string) $row['event'] ] = (int) $row['c'];
		}
		return $out;
	}

	/**
	 * Daily series for one event.
	 *
	 * @param string $event Event.
	 * @param int    $days  Number of days.
	 * @return array<int, array<string, mixed>>
	 */
	public static function daily_series( string $event, int $days = 14 ): array {
		global $wpdb;
		$days = max( 1, min( 90, $days ) );
		$from = gmdate( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT DATE(created_at) AS d, COUNT(*) AS c FROM ' . self::events_table() . ' WHERE event = %s AND created_at >= %s GROUP BY DATE(created_at)',
				$event,
				$from . ' 00:00:00'
			),
			ARRAY_A
		);
		$map = array();
		foreach ( (array) $rows as $row ) {
			$map[ (string) $row['d'] ] = (int) $row['c'];
		}
		$out = array();
		for ( $i = $days - 1; $i >= 0; $i-- ) {
			$day   = gmdate( 'Y-m-d', time() - $i * DAY_IN_SECONDS );
			$out[] = array(
				'day'   => $day,
				'label' => gmdate( 'D', strtotime( $day . ' UTC' ) ),
				'count' => $map[ $day ] ?? 0,
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Guard helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Can the current user manage store modules?
	 */
	public static function can_manage(): bool {
		return current_user_can( 'manage_woocommerce' ) || current_user_can( 'manage_options' );
	}

	/**
	 * Die politely when the current user may not manage modules.
	 */
	public static function require_cap(): void {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to manage this module.', 'wsp-elementor-product' ) );
		}
	}

	/**
	 * Validate an admin POST: capability + nonce.
	 *
	 * @param string $action Nonce action.
	 */
	public static function guard_post( string $action ): void {
		self::require_cap();
		check_admin_referer( $action );
	}

	/**
	 * Validate an AJAX call: capability + nonce, then return.
	 *
	 * @param string $action Nonce action.
	 */
	public static function guard_ajax( string $action ): void {
		check_ajax_referer( $action, 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => 'forbidden' ), 403 );
		}
	}

	/**
	 * Sanitised POST string.
	 *
	 * @param string $key     Field.
	 * @param string $default Default.
	 */
	public static function post_string( string $key, string $default = '' ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( (string) $_POST[ $key ] ) ) : $default;
	}

	/**
	 * Sanitised POST textarea.
	 *
	 * @param string $key Field.
	 */
	public static function post_textarea( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST[ $key ] ) ) : '';
	}

	/**
	 * Sanitised POST int.
	 *
	 * @param string $key     Field.
	 * @param int    $default Default.
	 */
	public static function post_int( string $key, int $default = 0 ): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		return isset( $_POST[ $key ] ) ? absint( $_POST[ $key ] ) : $default;
	}

	/**
	 * Purge the page cache after Veltron changes something a cached page shows.
	 *
	 * A promo bar, popup, story rail or spin wheel is baked into the cached
	 * HTML. Saving a change and then seeing the old bar is not "a LiteSpeed
	 * conflict" from the customer's point of view — it is the plugin not
	 * working. Every module that mutates front-end output calls this.
	 *
	 * Covers the caches actually seen in the wild; each check is a no-op when
	 * that plugin is absent.
	 *
	 * @param string $reason Human-readable note for cache logs.
	 * @return void
	 */
	public static function purge_caches( string $reason = '' ): void {
		do_action( 'wsp_purge_caches', $reason );

		// LiteSpeed Cache
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all', $reason );
		}
		// WP Rocket
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		// W3 Total Cache
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		// WP Super Cache
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		// WP Fastest Cache
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache( true );
		}
		// Autoptimize
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			\autoptimizeCache::clearall();
		}
		// Hosting-level object cache
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
	}

	/**
	 * Feature toggle check (Admin Hub).
	 *
	 * @param string $feature Feature key.
	 * @param bool   $default Default when the hub is absent.
	 */
	public static function feature( string $feature, bool $default = true ): bool {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			return $default;
		}
		return Admin_Hub::is_feature_enabled( $feature );
	}

	/* ---------------------------------------------------------------------
	 * Settings helpers
	 * ------------------------------------------------------------------ */

	/**
	 * Read a settings array merged with defaults.
	 *
	 * @param string               $option   Option name.
	 * @param array<string, mixed> $defaults Defaults.
	 * @return array<string, mixed>
	 */
	public static function options( string $option, array $defaults ): array {
		$saved = get_option( $option, array() );
		if ( ! is_array( $saved ) ) {
			return $defaults;
		}
		foreach ( $defaults as $key => $value ) {
			if ( array_key_exists( $key, $saved ) ) {
				$defaults[ $key ] = $saved[ $key ];
			}
		}
		return $defaults;
	}

	/**
	 * Sanitise submitted settings against the shape of the defaults.
	 *
	 * Rules are inferred from the default's type; `<key>_rule` overrides accept
	 * `enum:a,b,c`, `int:min,max`, `csv`, `html`, `lines` and `url`.
	 *
	 * @param array<string, mixed> $defaults Defaults.
	 * @param array<string, mixed> $input    Raw submitted data.
	 * @param array<string, string> $rules   Optional explicit rules.
	 * @return array<string, mixed>
	 */
	public static function sanitize( array $defaults, array $input, array $rules = array() ): array {
		$out = $defaults;
		foreach ( $defaults as $key => $current ) {
			$rule = $rules[ $key ] ?? ( is_string( $current ) && 'enum' === $current ? 'enum' : '' );

			// Booleans stored as yes/no.
			if ( in_array( $current, array( 'yes', 'no' ), true ) ) {
				$out[ $key ] = empty( $input[ $key ] ) ? 'no' : 'yes';
				continue;
			}
			if ( is_int( $current ) ) {
				$out[ $key ] = isset( $input[ $key ] ) ? (int) $input[ $key ] : $current;
				continue;
			}
			if ( is_float( $current ) ) {
				$out[ $key ] = isset( $input[ $key ] ) ? (float) $input[ $key ] : $current;
				continue;
			}
			if ( is_array( $current ) ) {
				$raw         = isset( $input[ $key ] ) ? (array) $input[ $key ] : array();
				$out[ $key ] = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'strval', $raw ) ) ) );
				continue;
			}

			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$value = $input[ $key ];

			if ( 0 === strpos( $rule, 'enum:' ) ) {
				$allowed     = explode( ',', substr( $rule, 5 ) );
				$out[ $key ] = in_array( (string) $value, $allowed, true ) ? (string) $value : $current;
			} elseif ( 0 === strpos( $rule, 'int:' ) ) {
				list( $min, $max ) = array_pad( array_map( 'intval', explode( ',', substr( $rule, 4 ) ) ), 2, PHP_INT_MAX );
				$out[ $key ]       = max( $min, min( $max, (int) $value ) );
			} elseif ( 'csv' === $rule ) {
				$parts       = preg_split( '/[\s,]+/', (string) $value );
				$out[ $key ] = implode( ',', array_filter( array_map( 'sanitize_key', (array) $parts ) ) );
			} elseif ( 'lines' === $rule ) {
				$parts       = preg_split( '/\r\n|\r|\n/', (string) $value );
				$out[ $key ] = implode( "\n", array_filter( array_map( 'sanitize_text_field', (array) $parts ) ) );
			} elseif ( 'url' === $rule ) {
				$out[ $key ] = esc_url_raw( (string) $value );
			} elseif ( 'html' === $rule ) {
				$out[ $key ] = wp_kses_post( (string) $value );
			} elseif ( 'textarea' === $rule ) {
				$out[ $key ] = sanitize_textarea_field( (string) $value );
			} else {
				$out[ $key ] = sanitize_text_field( (string) $value );
			}
		}
		return $out;
	}

	/**
	 * Persist a settings array.
	 *
	 * @param string               $option   Option name.
	 * @param array<string, mixed> $settings Settings.
	 */
	public static function store( string $option, array $settings ): void {
		update_option( $option, $settings, false );
	}

	/**
	 * Redirect back to an admin page with a status flag.
	 *
	 * @param string $slug  Page slug.
	 * @param string $state Status flag.
	 */
	public static function redirect( string $slug, string $state = 'saved' ): void {
		wp_safe_redirect( add_query_arg( 'wsp_state', $state, admin_url( 'admin.php?page=' . $slug ) ) );
		exit;
	}

	/* ---------------------------------------------------------------------
	 * Admin chrome
	 * ------------------------------------------------------------------ */

	/**
	 * Standard page header: hub nav + title block + status notice.
	 *
	 * @param string $slug  Active page slug.
	 * @param string $title Page title.
	 * @param string $desc  One-line description.
	 * @param string $kicker Optional eyebrow.
	 */
	public static function header( string $slug, string $title, string $desc = '', string $kicker = '' ): void {
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			Admin_Hub::render_hub_header( $slug );
		}
		// Admin_Hub::render_hub_header() needs a `.wsp-hub-wrap` ancestor: that is
		// the element its CSS targets and the node its inline dir script writes
		// to. Without it the whole header renders unstyled. Opening the wrapper
		// here (and closing it in footer()) also fixes an unclosed container
		// that pushed every following block out of the page.
		echo '<div class="wrap wsp-hub-wrap">';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$state = isset( $_GET['wsp_state'] ) ? sanitize_key( wp_unslash( (string) $_GET['wsp_state'] ) ) : '';
		if ( 'saved' === $state ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Settings saved.', 'wsp-elementor-product' ) . '</p></div>';
		} elseif ( 'error' === $state ) {
			echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__( 'Something went wrong. Please try again.', 'wsp-elementor-product' ) . '</p></div>';
		}
		?>
		<div class="wsp-suite-page" dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<div class="wsp-suite-hero">
				<div>
					<?php if ( '' !== $kicker ) : ?>
						<span class="wsp-suite-kicker"><?php echo esc_html( $kicker ); ?></span>
					<?php endif; ?>
					<h1><?php echo esc_html( $title ); ?></h1>
					<?php if ( '' !== $desc ) : ?>
						<p><?php echo esc_html( $desc ); ?></p>
					<?php endif; ?>
				</div>
				<div class="wsp-suite-hero-meta">
					<span class="wsp-suite-version">v<?php echo esc_html( WSP_VERSION ); ?></span>
				</div>
			</div>
		<?php
	}

	/**
	 * Close the page wrapper.
	 */
	public static function footer(): void {
		echo '</div>'; // Closes .wsp-suite-page.
		echo '</div>'; // Closes .wsp-hub-wrap opened by header().
	}

	/**
	 * Enable/disable switch markup.
	 *
	 * @param string $name    Input name.
	 * @param bool   $checked Current state.
	 * @param string $label   Label.
	 */
	public static function toggle( string $name, bool $checked, string $label ): void {
		?>
		<label class="wsp-suite-switch">
			<input type="checkbox" name="<?php echo esc_attr( $name ); ?>" value="yes" <?php checked( $checked ); ?> />
			<span class="wsp-suite-switch-track" aria-hidden="true"></span>
			<span class="wsp-suite-switch-label"><?php echo esc_html( $label ); ?></span>
		</label>
		<?php
	}

	/**
	 * A labelled text/number/select field.
	 *
	 * @param string               $label Label.
	 * @param string               $name  Input name.
	 * @param mixed                $value Value.
	 * @param array<string, mixed> $args  type, placeholder, options, min, max, step, hint.
	 */
	public static function field( string $label, string $name, $value, array $args = array() ): void {
		$type        = $args['type'] ?? 'text';
		$placeholder = $args['placeholder'] ?? '';
		$hint        = $args['hint'] ?? '';
		?>
		<label class="wsp-suite-field">
			<span class="wsp-suite-field-label"><?php echo esc_html( $label ); ?></span>
			<?php if ( 'select' === $type ) : ?>
				<select name="<?php echo esc_attr( $name ); ?>">
					<?php foreach ( (array) ( $args['options'] ?? array() ) as $opt_value => $opt_label ) : ?>
						<option value="<?php echo esc_attr( (string) $opt_value ); ?>" <?php selected( (string) $value, (string) $opt_value ); ?>><?php echo esc_html( (string) $opt_label ); ?></option>
					<?php endforeach; ?>
				</select>
			<?php elseif ( 'textarea' === $type ) : ?>
				<textarea name="<?php echo esc_attr( $name ); ?>" rows="<?php echo (int) ( $args['rows'] ?? 4 ); ?>" placeholder="<?php echo esc_attr( $placeholder ); ?>"><?php echo esc_textarea( (string) $value ); ?></textarea>
			<?php else : ?>
				<input type="<?php echo esc_attr( $type ); ?>"
					name="<?php echo esc_attr( $name ); ?>"
					value="<?php echo esc_attr( (string) $value ); ?>"
					placeholder="<?php echo esc_attr( $placeholder ); ?>"
					<?php echo isset( $args['min'] ) ? 'min="' . esc_attr( (string) $args['min'] ) . '"' : ''; ?>
					<?php echo isset( $args['max'] ) ? 'max="' . esc_attr( (string) $args['max'] ) . '"' : ''; ?>
					<?php echo ( isset( $args['step'] ) && '' !== (string) $args['step'] ) ? 'step="' . esc_attr( (string) $args['step'] ) . '"' : ''; ?>
				/>
			<?php endif; ?>
			<?php if ( '' !== $hint ) : ?>
				<em class="wsp-suite-hint"><?php echo esc_html( $hint ); ?></em>
			<?php endif; ?>
		</label>
		<?php
	}

	/**
	 * Product search used by admin pickers (id => label).
	 *
	 * @param string $term Search term.
	 * @param int    $limit Max results.
	 * @return array<int, array<string, mixed>>
	 */
	public static function search_products( string $term = '', int $limit = 20 ): array {
		if ( ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$args = array(
			'limit'   => max( 1, min( 50, $limit ) ),
			'status'  => 'publish',
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		);
		if ( '' !== $term ) {
			$args['s'] = $term;
		}
		$products = wc_get_products( $args );
		$out      = array();
		foreach ( (array) $products as $product ) {
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$out[] = array(
				'id'    => $product->get_id(),
				'title' => $product->get_name(),
				'sku'   => $product->get_sku(),
				'price' => (float) $product->get_price(),
				'image' => wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ),
				'stock' => $product->is_in_stock(),
			);
		}
		return $out;
	}

	/**
	 * Render a product multi-select as a checkbox grid.
	 *
	 * @param string             $name     Input name (array).
	 * @param array<int, int>    $selected Selected ids.
	 * @param string             $search   Pre-filter.
	 */
	public static function product_picker( string $name, array $selected, string $search = '' ): void {
		$selected = array_map( 'intval', $selected );
		$cats     = self::picker_categories();

		// Every selected product must be visible even when it is not in the first
		// page of its category — otherwise saving the form silently drops it.
		$known = array();
		foreach ( $cats as $cat ) {
			foreach ( $cat['products'] as $p ) {
				$known[ (int) $p['id'] ] = $p;
			}
		}
		$orphans = array();
		foreach ( $selected as $sid ) {
			if ( $sid > 0 && ! isset( $known[ $sid ] ) ) {
				$product = function_exists( 'wc_get_product' ) ? wc_get_product( $sid ) : null;
				if ( $product instanceof \WC_Product ) {
					$orphans[] = array(
						'id'    => $product->get_id(),
						'title' => $product->get_name(),
						'price' => (float) $product->get_price(),
						'image' => wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ),
					);
				}
			}
		}
		$uid = 'wsp-pick-' . substr( md5( $name . uniqid( '', true ) ), 0, 7 );
		?>
		<div class="wsp-picker" id="<?php echo esc_attr( $uid ); ?>" data-wsp-picker>
			<div class="wsp-picker-bar">
				<span class="wsp-picker-icon" aria-hidden="true">
					<svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="11" cy="11" r="7"></circle><path d="m20 20-3.5-3.5"></path></svg>
				</span>
				<input type="search" class="wsp-picker-search" placeholder="<?php esc_attr_e( 'Search this category by name or SKU…', 'wsp-elementor-product' ); ?>" autocomplete="off" />
				<span class="wsp-picker-count" data-count><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d selected', 'wsp-elementor-product' ), count( array_filter( $selected ) ) ) ); ?></span>
			</div>

			<div class="wsp-picker-body">
				<nav class="wsp-picker-cats" role="tablist" aria-label="<?php esc_attr_e( 'Product categories', 'wsp-elementor-product' ); ?>">
					<button type="button" class="wsp-picker-cat is-active" role="tab" data-cat="all" aria-selected="true">
						<?php esc_html_e( 'All products', 'wsp-elementor-product' ); ?>
						<em data-total="<?php echo esc_attr( (string) array_sum( array_column( $cats, 'count' ) ) ); ?>"><?php echo esc_html( (string) array_sum( array_column( $cats, 'count' ) ) ); ?></em>
					</button>
					<?php foreach ( $cats as $cat ) : ?>
						<button type="button" class="wsp-picker-cat" role="tab" data-cat="<?php echo esc_attr( (string) $cat['slug'] ); ?>" aria-selected="false">
							<?php echo esc_html( (string) $cat['name'] ); ?>
							<em data-total="<?php echo esc_attr( (string) $cat['count'] ); ?>"><?php echo esc_html( (string) $cat['count'] ); ?></em>
						</button>
					<?php endforeach; ?>
					<?php if ( ! empty( $orphans ) ) : ?>
						<button type="button" class="wsp-picker-cat" role="tab" data-cat="selected" aria-selected="false">
							<?php esc_html_e( 'Selected only', 'wsp-elementor-product' ); ?>
							<em><?php echo esc_html( (string) count( $orphans ) ); ?></em>
						</button>
					<?php endif; ?>
				</nav>

				<div class="wsp-picker-panes">
					<?php
					// "All products" needs a pane of its own: it used to be a tab with
					// no matching panel, so clicking it showed an empty area.
					$all_products = self::search_products( '', 200 );
					$panes        = array_merge(
						array(
							array(
								'slug'     => 'all',
								'name'     => __( 'All products', 'wsp-elementor-product' ),
								'count'    => count( $all_products ),
								'products' => $all_products,
							),
						),
						$cats
					);
					if ( ! empty( $orphans ) ) {
						$panes[] = array( 'slug' => 'selected', 'name' => __( 'Selected only', 'wsp-elementor-product' ), 'count' => count( $orphans ), 'products' => $orphans );
					}
					foreach ( $panes as $cat ) :
						?>
						<div class="wsp-picker-pane<?php echo 'all' === $cat['slug'] ? ' is-active' : ''; ?>" data-pane="<?php echo esc_attr( (string) $cat['slug'] ); ?>" role="tabpanel"<?php echo 'all' === $cat['slug'] ? '' : ' hidden'; ?>>
							<?php if ( empty( $cat['products'] ) ) : ?>
								<p class="wsp-picker-empty"><?php esc_html_e( 'No products in this category yet.', 'wsp-elementor-product' ); ?></p>
							<?php else : ?>
								<div class="wsp-picker-grid">
									<?php foreach ( $cat['products'] as $item ) : ?>
										<?php $checked = in_array( (int) $item['id'], $selected, true ); ?>
										<label class="wsp-picker-item<?php echo $checked ? ' is-on' : ''; ?>" data-search="<?php echo esc_attr( mb_strtolower( (string) $item['title'] . ' ' . (string) ( $item['sku'] ?? '' ) ) ); ?>">
											<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[]" value="<?php echo (int) $item['id']; ?>" <?php checked( $checked ); ?> />
											<span class="wsp-picker-thumb">
												<?php if ( ! empty( $item['image'] ) ) : ?>
													<img src="<?php echo esc_url( (string) $item['image'] ); ?>" alt="" loading="lazy" />
												<?php endif; ?>
												<i class="wsp-picker-tick" aria-hidden="true">✓</i>
											</span>
											<span class="wsp-picker-meta">
												<strong><?php echo esc_html( (string) $item['title'] ); ?></strong>
												<em><?php echo wp_kses_post( wc_price( (float) $item['price'] ) ); ?></em>
											</span>
										</label>
									<?php endforeach; ?>
								</div>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>

					<?php if ( array_sum( array_column( $cats, 'count' ) ) > 220 ) : ?>
						<p class="wsp-picker-empty wsp-picker-trunc"><?php
							printf(
								/* translators: %d: per-category cap */
								esc_html__( 'Showing up to %d products per category. Use the search box to reach the rest — the picker searches the whole catalogue, not just what is on screen.', 'wsp-elementor-product' ),
								200
							);
						?></p>
					<?php endif; ?>
				</div>
			</div>
			<p class="wsp-picker-hint"><?php esc_html_e( 'Pick a category on the left, then tick the products it should apply to. Ctrl/⌘-click to select several categories at once.', 'wsp-elementor-product' ); ?></p>
		</div>
		<script>
		(function () {
			var root = document.getElementById(<?php echo wp_json_encode( $uid ); ?>);
			if (!root || root.dataset.wspPickBound === '1') { return; }
			root.dataset.wspPickBound = '1';

			var cats = root.querySelectorAll('.wsp-picker-cat');
			var panes = root.querySelectorAll('.wsp-picker-pane');
			var search = root.querySelector('.wsp-picker-search');
			var countEl = root.querySelector('[data-count]');
			var active = 'all';

			function syncCount() {
				var n = root.querySelectorAll('input[type="checkbox"]:checked').length;
				if (countEl) {
					countEl.textContent = n + ' <?php echo esc_js( __( 'selected', 'wsp-elementor-product' ) ); ?>';
				}
			}

			function filter() {
				var term = (search && search.value ? search.value : '').trim().toLowerCase();
				Array.prototype.forEach.call(panes, function (pane) {
					var visible = 0;
					Array.prototype.forEach.call(pane.querySelectorAll('.wsp-picker-item'), function (item) {
						var hay = item.getAttribute('data-search') || '';
						var show = !term || hay.indexOf(term) !== -1;
						item.hidden = !show;
						if (show) { visible++; }
					});
					var empty = pane.querySelector('.wsp-picker-empty');
					// When searching, every pane may show a hit, so reveal panes
					// that contain matches even if they are not the active tab.
					if (term) {
						pane.classList.toggle('is-active', visible > 0);
						pane.hidden = visible === 0;
					} else {
						var on = pane.getAttribute('data-pane') === active;
						pane.classList.toggle('is-active', on);
						pane.hidden = !on;
					}
					if (empty && empty.classList.contains('wsp-picker-trunc')) {
						empty.hidden = !!term;
					}
				});
			}

			Array.prototype.forEach.call(cats, function (btn) {
				btn.addEventListener('click', function () {
					active = btn.getAttribute('data-cat');
					Array.prototype.forEach.call(cats, function (b) {
						var on = b === btn;
						b.classList.toggle('is-active', on);
						b.setAttribute('aria-selected', on ? 'true' : 'false');
					});
					Array.prototype.forEach.call(panes, function (pane) {
						var on = pane.getAttribute('data-pane') === active;
						pane.classList.toggle('is-active', on);
						pane.hidden = !on;
					});
					search.value = '';
					filter();
				});
			});

			if (search) {
				search.addEventListener('input', filter);
			}

			root.addEventListener('change', function (event) {
				var box = event.target;
				if (box && box.type === 'checkbox') {
					var label = box.closest('.wsp-picker-item');
					if (label) { label.classList.toggle('is-on', box.checked); }
					syncCount();
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Products grouped by category, for the picker.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function picker_categories(): array {
		if ( ! function_exists( 'get_terms' ) || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => 0,
			)
		);
		$out = array();
		if ( is_wp_error( $terms ) ) {
			return $out;
		}
		foreach ( (array) $terms as $term ) {
			$products = self::products_in_category( (string) $term->slug, 200 );
			$out[]    = array(
				'slug'     => (string) $term->slug,
				'name'     => (string) $term->name,
				'count'    => (int) $term->count,
				'products' => $products,
			);
		}
		return $out;
	}

	/**
	 * Published products in one category, newest first.
	 *
	 * @param string $slug  Category slug.
	 * @param int    $limit Cap.
	 * @return array<int, array<string, mixed>>
	 */
	public static function products_in_category( string $slug, int $limit = 60 ): array {
		if ( ! function_exists( 'wc_get_products' ) || '' === $slug ) {
			return array();
		}
		$products = wc_get_products(
			array(
				'limit'    => max( 1, min( 200, $limit ) ),
				'status'   => 'publish',
				'orderby'  => 'date',
				'order'    => 'DESC',
				'category' => array( $slug ),
				'return'   => 'objects',
			)
		);
		$out = array();
		foreach ( (array) $products as $product ) {
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$out[] = array(
				'id'    => $product->get_id(),
				'title' => $product->get_name(),
				'sku'   => $product->get_sku(),
				'price' => (float) $product->get_price(),
				'image' => wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' ),
			);
		}
		return $out;
	}

	/**
	 * Format a money amount for display.
	 *
	 * @param float $amount Amount.
	 */
	public static function money( float $amount ): string {
		if ( function_exists( 'wc_price' ) ) {
			return wp_strip_all_tags( wc_price( $amount ) );
		}
		return number_format_i18n( $amount, 2 );
	}

	/**
	 * Frontend labels in every supported language.
	 *
	 * @param string $key  Label key.
	 * @param string $lang Language code.
	 */
	public static function t( string $key, string $lang = '' ): string {
		$short = '' !== $lang ? strtolower( substr( $lang, 0, 2 ) ) : wsp_detect_lang();
		$dict  = array(
			'addToCart'   => array( 'en' => 'Add to cart', 'de' => 'In den Warenkorb', 'fr' => 'Ajouter au panier', 'fa' => 'افزودن به سبد', 'ar' => 'أضف إلى السلة', 'nl' => 'In winkelwagen', 'es' => 'Añadir al carrito', 'it' => 'Aggiungi al carrello', 'tr' => 'Sepete ekle' ),
			'viewCart'    => array( 'en' => 'View cart', 'de' => 'Warenkorb ansehen', 'fr' => 'Voir le panier', 'fa' => 'مشاهده سبد', 'ar' => 'عرض السلة', 'nl' => 'Bekijk winkelwagen', 'es' => 'Ver carrito', 'it' => 'Vedi carrello', 'tr' => 'Sepeti gör' ),
			'checkout'    => array( 'en' => 'Checkout', 'de' => 'Zur Kasse', 'fr' => 'Commander', 'fa' => 'پرداخت', 'ar' => 'إتمام الشراء', 'nl' => 'Afrekenen', 'es' => 'Finalizar compra', 'it' => 'Procedi', 'tr' => 'Ödeme' ),
			'freeShip'    => array( 'en' => 'Free shipping', 'de' => 'Kostenloser Versand', 'fr' => 'Livraison offerte', 'fa' => 'ارسال رایگان', 'ar' => 'شحن مجاني', 'nl' => 'Gratis verzending', 'es' => 'Envío gratis', 'it' => 'Spedizione gratis', 'tr' => 'Ücretsiz kargo' ),
			'awayFrom'    => array( 'en' => 'away from free shipping', 'de' => 'bis zum Gratisversand', 'fr' => 'avant la livraison offerte', 'fa' => 'تا ارسال رایگان', 'ar' => 'حتى الشحن المجاني', 'nl' => 'tot gratis verzending', 'es' => 'para envío gratis', 'it' => 'per la spedizione gratis', 'tr' => 'ücretsiz kargoya' ),
			'copied'      => array( 'en' => 'Coupon copied', 'de' => 'Gutschein kopiert', 'fr' => 'Code copié', 'fa' => 'کد کپی شد', 'ar' => 'تم نسخ الكود', 'nl' => 'Code gekopieerd', 'es' => 'Cupón copiado', 'it' => 'Codice copiato', 'tr' => 'Kupon kopyalandı' ),
			'close'       => array( 'en' => 'Close', 'de' => 'Schließen', 'fr' => 'Fermer', 'fa' => 'بستن', 'ar' => 'إغلاق', 'nl' => 'Sluiten', 'es' => 'Cerrar', 'it' => 'Chiudi', 'tr' => 'Kapat' ),
			'next'        => array( 'en' => 'Next', 'de' => 'Weiter', 'fr' => 'Suivant', 'fa' => 'بعدی', 'ar' => 'التالي', 'nl' => 'Volgende', 'es' => 'Siguiente', 'it' => 'Avanti', 'tr' => 'İleri' ),
			'back'        => array( 'en' => 'Back', 'de' => 'Zurück', 'fr' => 'Retour', 'fa' => 'بازگشت', 'ar' => 'رجوع', 'nl' => 'Terug', 'es' => 'Atrás', 'it' => 'Indietro', 'tr' => 'Geri' ),
			'result'      => array( 'en' => 'Your match', 'de' => 'Ihr Ergebnis', 'fr' => 'Votre sélection', 'fa' => 'انتخاب شما', 'ar' => 'اختيارك', 'nl' => 'Jouw match', 'es' => 'Tu selección', 'it' => 'La tua scelta', 'tr' => 'Senin seçimin' ),
			'addAll'      => array( 'en' => 'Add the whole look', 'de' => 'Ganze Kollektion hinzufügen', 'fr' => 'Ajouter toute la sélection', 'fa' => 'افزودن کل ست', 'ar' => 'أضف المجموعة كاملة', 'nl' => 'Hele set toevoegen', 'es' => 'Añadir todo el conjunto', 'it' => 'Aggiungi il set', 'tr' => 'Tüm seti ekle' ),
			'spin'        => array( 'en' => 'Spin to win', 'de' => 'Drehen und gewinnen', 'fr' => 'Tournez pour gagner', 'fa' => 'بچرخانید و ببرید', 'ar' => 'أدر واربح', 'nl' => 'Draai en win', 'es' => 'Gira y gana', 'it' => 'Gira e vinci', 'tr' => 'Çevir kazan' ),
			'noThanks'    => array( 'en' => 'No thanks', 'de' => 'Nein danke', 'fr' => 'Non merci', 'fa' => 'نه ممنون', 'ar' => 'لا شكرًا', 'nl' => 'Nee bedankt', 'es' => 'No, gracias', 'it' => 'No grazie', 'tr' => 'Hayır teşekkürler' ),
			'yesAdd'      => array( 'en' => 'Yes, add it', 'de' => 'Ja, hinzufügen', 'fr' => 'Oui, ajouter', 'fa' => 'بله، اضافه کن', 'ar' => 'نعم، أضفه', 'nl' => 'Ja, toevoegen', 'es' => 'Sí, añádelo', 'it' => 'Sì, aggiungi', 'tr' => 'Evet, ekle' ),
		);
		$row = $dict[ $key ] ?? array();
		return (string) ( $row[ $short ] ?? ( $row['en'] ?? '' ) );
	}
}
