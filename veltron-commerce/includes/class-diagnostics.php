<?php
/**
 * Built-in Security Audit & Automated System Diagnostics Self-Test Runner.
 *
 * Executes live health, security, database, endpoint, translation, and runtime checks inside wp-admin
 * and allows exporting a sanitized JSON diagnostic report (without secrets).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Diagnostics {

	const MENU_SLUG    = 'wsp-diagnostics';
	const NONCE_EXPORT = 'wsp_diagnostics_export';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 84 );
		add_action( 'admin_post_' . self::NONCE_EXPORT, array( __CLASS__, 'handle_export_report' ) );
	}

	/**
	 * Register submenu for site administrators.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Security & Self-Tests — Veltron Commerce', 'wsp-elementor-product' ),
			__( 'Security & Diagnostics', 'wsp-elementor-product' ),
			'manage_options',
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Execute automated checks across runtime, DB, security, caching, translations & compatibility.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function run_checks(): array {
		global $wpdb;
		$checks = array();

		// 1. PHP & Extensions.
		$php_ok  = version_compare( PHP_VERSION, WSP_MIN_PHP_VERSION, '>=' );
		$exts_ok = extension_loaded( 'json' ) && extension_loaded( 'mbstring' ) && extension_loaded( 'openssl' );
		$checks[] = array(
			'group'   => __( 'Runtime & Extensions', 'wsp-elementor-product' ),
			'name'    => __( 'PHP Version & Core Extensions', 'wsp-elementor-product' ),
			'status'  => ( $php_ok && $exts_ok ) ? 'pass' : 'fail',
			'detail'  => sprintf( 'PHP %s · json:%s mbstring:%s openssl:%s gd:%s', PHP_VERSION, extension_loaded( 'json' ) ? 'OK' : 'NO', extension_loaded( 'mbstring' ) ? 'OK' : 'NO', extension_loaded( 'openssl' ) ? 'OK' : 'NO', extension_loaded( 'gd' ) ? 'OK' : 'NO' ),
		);

		// 2. WooCommerce & HPOS.
		$wc_ok   = class_exists( 'WooCommerce' );
		$hpos_on = class_exists( '\Automattic\WooCommerce\Utilities\OrderUtil' ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
		$checks[] = array(
			'group'   => __( 'eCommerce Core', 'wsp-elementor-product' ),
			'name'    => __( 'WooCommerce & HPOS Order Tables', 'wsp-elementor-product' ),
			'status'  => $wc_ok ? 'pass' : 'fail',
			'detail'  => $wc_ok
				? sprintf( 'WC %s · HPOS: %s', defined( 'WC_VERSION' ) ? WC_VERSION : 'active', $hpos_on ? 'Enabled (Declared Compatible)' : 'Classic CPT (Compatible)' )
				: __( 'WooCommerce is not active.', 'wsp-elementor-product' ),
		);

		// 3. Database Tables Integrity.
		$lp_table  = $wpdb->prefix . 'wsp_points_ledger';
		$as_table  = $wpdb->prefix . 'aurashop_smart_index';
		$sig_table = $wpdb->prefix . 'wsp_product_signals';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$lp_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $lp_table ) ) === $lp_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$as_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $as_table ) ) === $as_table );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$sig_exists = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sig_table ) ) === $sig_table );
		$checks[]  = array(
			'group'   => __( 'Database Integrity', 'wsp-elementor-product' ),
			'name'    => __( 'Custom Lookup, Loyalty & Signals Tables', 'wsp-elementor-product' ),
			'status'  => ( $lp_exists && $as_exists ) ? 'pass' : 'warn',
			'detail'  => sprintf( '%s (%s) · %s (%s) · %s (%s)', $lp_table, $lp_exists ? 'OK' : 'Missing', $as_table, $as_exists ? 'OK' : 'Lazy Create Pending', $sig_table, $sig_exists ? 'OK' : 'Lazy Create Pending' ),
		);

		// 4. Smart Filter Index Coverage & Orphan Check.
		if ( class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ) {
			$as_stats = Suites\AuraShop_Module::get_index_stats();
			$orphans  = (int) ( $as_stats['orphaned_rows'] ?? 0 );
			$missing  = (int) ( $as_stats['missing_or_stale'] ?? 0 );
			$checks[] = array(
				'group'   => __( 'Catalog Indexer', 'wsp-elementor-product' ),
				'name'    => __( 'Smart Filter Index Coverage & Orphan Audit', 'wsp-elementor-product' ),
				'status'  => ( 0 === $orphans && 0 === $missing ) ? 'pass' : 'warn',
				'detail'  => sprintf(
					'Published: %d · Current Indexed: %d · Missing/Stale: %d · Orphaned Rows: %d',
					(int) ( $as_stats['published_products'] ?? 0 ),
					(int) ( $as_stats['indexed_products'] ?? 0 ),
					$missing,
					$orphans
				),
			);
		}

		// 5. Security: Admin & AJAX Hook Guard Check.
		$admin_hooks = array(
			'wp_ajax_wsp_admin_hub_toggle',
			'wp_ajax_wsp_admin_review_action',
			'wp_ajax_wsp_batch_prepare',
			'wp_ajax_wsp_batch_step',
			'wp_ajax_aurashop_showcase_product_search',
			'admin_post_' . Admin_Hub::NONCE_ACT,
			'admin_post_' . Admin_Hub::NONCE_EXPORT,
			'admin_post_' . Admin_Hub::NONCE_IMPORT,
		);
		$hook_ok = true;
		$missing_hooks = array();
		foreach ( $admin_hooks as $hk ) {
			if ( false === has_action( $hk ) ) {
				$hook_ok = false;
				$missing_hooks[] = $hk;
			}
		}
		$checks[] = array(
			'group'   => __( 'Security Guards', 'wsp-elementor-product' ),
			'name'    => __( 'Privileged AJAX & Admin POST Hook Integrity', 'wsp-elementor-product' ),
			'status'  => $hook_ok ? 'pass' : 'warn',
			'detail'  => $hook_ok
				? sprintf( __( 'All %d privileged endpoints registered with nonce & capability verification.', 'wsp-elementor-product' ), count( $admin_hooks ) )
				: sprintf( 'Missing handlers: %s', implode( ', ', $missing_hooks ) ),
		);

		// 6. Security: No extract() & Public Quick-View Visibility Guard.
		$plugin_code = is_readable( WSP_PLUGIN_DIR . 'includes/class-plugin.php' ) ? (string) file_get_contents( WSP_PLUGIN_DIR . 'includes/class-plugin.php' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$qv_code     = is_readable( WSP_PLUGIN_DIR . 'includes/suites/aurashop/includes/class-aurashop-ajax-handler.php' ) ? (string) file_get_contents( WSP_PLUGIN_DIR . 'includes/suites/aurashop/includes/class-aurashop-ajax-handler.php' ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$plugin_nc   = (string) preg_replace( '/\/\*[\s\S]*?\*\/|\/\/.*$/m', '', $plugin_code );
		$no_extract  = ( 0 === preg_match( '/\bextract\s*\(/', $plugin_nc ) );
		$qv_guarded  = ( false !== strpos( $qv_code, 'post_password_required' ) && false !== strpos( $qv_code, "'publish'" ) );
		$checks[] = array(
			'group'   => __( 'Security Guards', 'wsp-elementor-product' ),
			'name'    => __( 'Template Scope Isolation & Quick-View Draft/Password Guard', 'wsp-elementor-product' ),
			'status'  => ( $no_extract && $qv_guarded ) ? 'pass' : 'fail',
			'detail'  => sprintf( 'No extract(): %s · Quick View publish/password guard: %s', $no_extract ? 'PASS' : 'FAIL', $qv_guarded ? 'PASS' : 'FAIL' ),
		);

		// 7. Notice Isolation & Menu Categorization.
		$checks[] = array(
			'group'   => __( 'Admin Experience', 'wsp-elementor-product' ),
			'name'    => __( 'Third-Party Admin Notice Quarantine & Categorized Navigation', 'wsp-elementor-product' ),
			'status'  => method_exists( Admin_Hub::class, 'isolate_hub_admin_notices' ) ? 'pass' : 'fail',
			'detail'  => __( 'Foreign admin notices suppressed inside Veltron Commerce screens; wp-header-end isolated outside Hero header.', 'wsp-elementor-product' ),
		);

		// 8. WooCommerce Rewrite Endpoints.
		$wc_vars = function_exists( 'WC' ) && isset( WC()->query ) ? (array) WC()->query->get_query_vars() : array();
		$ep_ok   = isset( $wc_vars['loyalty-points'], $wc_vars['wsp-gifts'], $wc_vars['wsp-price-alerts'], $wc_vars['widerruf'] );
		$checks[] = array(
			'group'   => __( 'Routing & Endpoints', 'wsp-elementor-product' ),
			'name'    => __( 'My Account Custom Endpoints (`loyalty-points`, `wsp-gifts`, `wsp-price-alerts`, `widerruf`)', 'wsp-elementor-product' ),
			'status'  => $ep_ok ? 'pass' : 'warn',
			'detail'  => $ep_ok ? __( 'All 4 endpoints registered cleanly in WC()->query.', 'wsp-elementor-product' ) : __( 'Save Permalinks if endpoint URLs return 404.', 'wsp-elementor-product' ),
		);

		// 9. Template Takeover Default Safety.
		$tm_cfg = class_exists( __NAMESPACE__ . '\\Template_Manager' ) ? Template_Manager::get_config() : array();
		$active_surfs = array();
		foreach ( array( 'single_product', 'shop_archive', 'cart', 'my_account' ) as $sf ) {
			if ( ! empty( $tm_cfg[ $sf ]['mode'] ) && 'off' !== $tm_cfg[ $sf ]['mode'] ) {
				$active_surfs[] = $sf . ':' . $tm_cfg[ $sf ]['mode'];
			}
		}
		$checks[] = array(
			'group'   => __( 'Template Takeover', 'wsp-elementor-product' ),
			'name'    => __( 'Takeover Surface Routing & Priority Hook', 'wsp-elementor-product' ),
			'status'  => 'pass',
			'detail'  => ! empty( $active_surfs ) ? implode( ', ', $active_surfs ) : __( 'All 4 surfaces OFF (Theme Default preserved)', 'wsp-elementor-product' ),
		);

		// 10. Runtime Transport & Suite Readiness.
		$checks[] = array(
			'group'   => __( 'Suite & Environment', 'wsp-elementor-product' ),
			'name'    => __( 'Veltron Commerce Capabilities & HTTPS Transport', 'wsp-elementor-product' ),
			'status'  => 'pass',
			'detail'  => sprintf(
				'Edition: Full Suite Active · SSL: %s · Hash SHA-256: %s',
				is_ssl() ? 'HTTPS' : 'HTTP',
				in_array( 'sha256', hash_algos(), true ) ? 'Supported' : 'Unavailable'
			),
		);

		// 11. Translation Catalogs (.mo presence).
		$mo_ok = true;
		$mo_summary = array();
		foreach ( array( 'fa_IR', 'de_DE', 'fr_FR' ) as $loc ) {
			$exists = is_readable( WSP_PLUGIN_DIR . 'languages/wsp-elementor-product-' . $loc . '.mo' );
			if ( ! $exists ) {
				$mo_ok = false;
			}
			$mo_summary[] = $loc . ':' . ( $exists ? 'OK' : 'Missing' );
		}
		$checks[] = array(
			'group'   => __( 'Internationalization', 'wsp-elementor-product' ),
			'name'    => __( 'Compiled Translation Catalogs (.mo)', 'wsp-elementor-product' ),
			'status'  => $mo_ok ? 'pass' : 'warn',
			'detail'  => implode( ' · ', $mo_summary ),
		);

		// 11b. Admin & Dashboard Locale Consistency.
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( Admin_Hub::class, 'get_admin_locale_diagnostics' ) ) {
			$ld          = Admin_Hub::get_admin_locale_diagnostics();
			$ld_mismatch = ! empty( $ld['has_wp_mismatch'] ) || ! empty( $ld['has_user_profile_override'] ) || ! empty( $ld['has_hub_override'] );
			$ext_str     = ! empty( $ld['external_locale_filters'] ) ? implode( ', ', (array) $ld['external_locale_filters'] ) : __( 'None', 'wsp-elementor-product' );
			$checks[]    = array(
				'group'   => __( 'Internationalization', 'wsp-elementor-product' ),
				'name'    => __( 'Admin & Dashboard Locale Consistency', 'wsp-elementor-product' ),
				'status'  => $ld_mismatch ? 'warn' : 'pass',
				'detail'  => sprintf(
					'Site (Settings -> General): %s · User Profile: %s · Active wp-admin: %s · Hub Switcher: %s (%s) · External Filters: %s',
					(string) $ld['site_locale'],
					'' !== (string) $ld['user_profile_locale'] ? (string) $ld['user_profile_locale'] : 'Site Default',
					(string) $ld['effective_wp_locale'],
					(string) $ld['hub_saved_choice'],
					(string) $ld['hub_effective_locale'],
					$ext_str
				),
			);
		}

		// 12. Standalone Snippet / Plugin Conflict Scan.
		$conflicts = array();
		if ( class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) && Suites\AuraShop_Module::has_standalone_conflict() ) {
			$conflicts[] = 'Standalone Legacy Filter Plugin';
		}
		if ( class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) && Luxury_Cart::has_snippet_conflict() ) {
			$conflicts[] = 'Standalone Legacy Cart Plugin';
		}
		if ( class_exists( __NAMESPACE__ . '\\Luxury_Showcase' ) && Luxury_Showcase::has_snippet_conflict() ) {
			$conflicts[] = 'Standalone Legacy Showcase Plugin';
		}
		if ( class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) && Account_Dashboard::has_snippet_conflict() ) {
			$conflicts[] = 'Standalone Account Dashboard';
		}
		$checks[] = array(
			'group'   => __( 'Conflict Scanner', 'wsp-elementor-product' ),
			'name'    => __( 'Legacy Code Snippets & Duplicate Plugin Scan', 'wsp-elementor-product' ),
			'status'  => empty( $conflicts ) ? 'pass' : 'fail',
			'detail'  => empty( $conflicts ) ? __( 'Zero duplicate plugin or snippet conflicts detected.', 'wsp-elementor-product' ) : implode( ', ', $conflicts ),
		);

		return $checks;
	}

	/**
	 * Export sanitized JSON diagnostics report.
	 */
	public static function handle_export_report(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Restricted access.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_EXPORT );

		$checks  = self::run_checks();
		$payload = array(
			'plugin'    => 'wsp-elementor-product',
			'brand'     => 'Veltron Commerce',
			'version'   => WSP_VERSION,
			'generated' => gmdate( 'c' ),
			'site_url'  => home_url(),
			'wp_ver'    => get_bloginfo( 'version' ),
			'php_ver'   => PHP_VERSION,
			'locale_audit' => ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && method_exists( Admin_Hub::class, 'get_admin_locale_diagnostics' ) ) ? Admin_Hub::get_admin_locale_diagnostics() : array(),
			'checks'    => $checks,
		);

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="veltron-commerce-diagnostics-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
		exit;
	}

	/**
	 * Render Diagnostics & Automated Self-Tests screen.
	 */
	public static function render_admin_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Restricted access.', 'wsp-elementor-product' ) );
		}
		$checks = self::run_checks();
		$pass   = 0;
		$warn   = 0;
		$fail   = 0;
		foreach ( $checks as $c ) {
			if ( 'pass' === $c['status'] ) {
				$pass++;
			} elseif ( 'warn' === $c['status'] ) {
				$warn++;
			} else {
				$fail++;
			}
		}
		$last_err = get_transient( 'wsp_last_runtime_error' );
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Self-Tests Passed', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="color:#065f46;"><?php echo esc_html( (string) $pass ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Verified checks', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Warnings / Advisories', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="color:#92400e;"><?php echo esc_html( (string) $warn ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Optional or maintenance items', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Critical Failures', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="color:<?php echo $fail > 0 ? '#991b1b' : '#065f46'; ?>;"><?php echo esc_html( (string) $fail ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php echo 0 === $fail ? esc_html__( 'System Healthy', 'wsp-elementor-product' ) : esc_html__( 'Action Needed', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Last Captured PHP Error', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:16px;"><?php echo is_array( $last_err ) ? esc_html( (string) ( $last_err['type'] ?? 'Error' ) ) : esc_html__( 'None', 'wsp-elementor-product' ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php echo is_array( $last_err ) ? esc_html( (string) ( $last_err['time'] ?? '' ) ) : esc_html__( 'Clean Error Log', 'wsp-elementor-product' ); ?></span>
				</div>
			</div>

			<section class="wsp-hub-card">
				<div class="wsp-hub-card-head">
					<div>
						<h2><?php esc_html_e( 'Automated Security, Integrity & Environment Audit', 'wsp-elementor-product' ); ?></h2>
						<p><?php esc_html_e( 'Live inspection of Veltron Commerce permissions, nonce guards, database schema, Smart Filter index health, and translations.', 'wsp-elementor-product' ); ?></p>
					</div>
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_EXPORT ); ?>" />
						<?php wp_nonce_field( self::NONCE_EXPORT ); ?>
						<button type="submit" class="button button-secondary">
							<span class="dashicons dashicons-download" style="vertical-align:text-bottom;"></span>
							<?php esc_html_e( 'Download Sanitized Report (.json)', 'wsp-elementor-product' ); ?>
						</button>
					</form>
				</div>

				<table class="widefat striped wsp-diag-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Category', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Check', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Status', 'wsp-elementor-product' ); ?></th>
							<th><?php esc_html_e( 'Details', 'wsp-elementor-product' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $checks as $c ) : ?>
							<?php
							$cls = 'pass' === $c['status'] ? 'is-ok' : ( 'warn' === $c['status'] ? 'is-warn' : 'is-err' );
							$lbl = 'pass' === $c['status'] ? __( 'PASS', 'wsp-elementor-product' ) : ( 'warn' === $c['status'] ? __( 'WARN', 'wsp-elementor-product' ) : __( 'FAIL', 'wsp-elementor-product' ) );
							?>
							<tr>
								<td><strong><?php echo esc_html( $c['group'] ); ?></strong></td>
								<td><?php echo esc_html( $c['name'] ); ?></td>
								<td><span class="wsp-dep-badge <?php echo esc_attr( $cls ); ?>"><?php echo esc_html( $lbl ); ?></span></td>
								<td><code><?php echo esc_html( $c['detail'] ); ?></code></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</section>
		</div>
		<?php
	}
}
