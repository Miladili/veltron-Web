<?php
/**
 * Emergency recovery screen.
 *
 * The one page that must keep working when something else does not. It sits on
 * its own top-level menu, outside the Veltron hub, so it stays reachable even if
 * a hub screen or a storefront module is what broke.
 *
 * It can, in one click:
 *   • turn off every v7.9.0 storefront module (header bar, promo bar, social
 *     proof, asset optimizer …) without losing any settings,
 *   • restore the safe default of the Asset Optimizer (defer off),
 *   • empty the plugin's transients and caches,
 *   • download the settings as JSON before changing anything,
 *   • show the last captured PHP fatal, if any.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Recovery {

	const SLUG  = 'wsp-recovery';
	const NONCE = 'wsp_recovery_nonce';

	/**
	 * Config options that switch a storefront module off.
	 *
	 * @return array<string, string>
	 */
	public static function module_options(): array {
		return array(
			'wsp_asset_config'        => __( 'Asset Optimizer (defer, fragments, LCP)', 'wsp-elementor-product' ),
			'wsp_header_config'       => __( 'Header Builder (announcement bar, sticky)', 'wsp-elementor-product' ),
			'wsp_promo_config'        => __( 'Promo Bar', 'wsp-elementor-product' ),
			'wsp_social_proof'        => __( 'Live Social Proof', 'wsp-elementor-product' ),
			'wsp_preorder_config'     => __( 'Pre-Order & ETA', 'wsp-elementor-product' ),
			'wsp_customizer_config'   => __( 'Product Customizer', 'wsp-elementor-product' ),
			'wsp_credit_config'       => __( 'Store Credit', 'wsp-elementor-product' ),
			'wsp_wholesale_config'    => __( 'Wholesale', 'wsp-elementor-product' ),
			'wsp_tracking_config'     => __( 'Order Tracking', 'wsp-elementor-product' ),
			'wsp_funnel_config'       => __( 'Funnel Analytics', 'wsp-elementor-product' ),
			'wsp_seo_config'          => __( 'SEO & Feeds', 'wsp-elementor-product' ),
			'wsp_spin_config'         => __( 'Spin & Win', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Register the screen.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 99 );
		add_action( 'admin_post_wsp_recovery_disable', array( __CLASS__, 'handle_disable' ) );
		add_action( 'admin_post_wsp_recovery_export', array( __CLASS__, 'handle_export' ) );
		add_action( 'admin_post_wsp_recovery_clear', array( __CLASS__, 'handle_clear' ) );
	}

	/**
	 * Top-level menu, deliberately independent of the hub.
	 */
	public static function register_menu(): void {
		add_menu_page(
			__( 'Veltron Recovery', 'wsp-elementor-product' ),
			__( 'Veltron Recovery', 'wsp-elementor-product' ),
			'manage_options',
			self::SLUG,
			array( __CLASS__, 'render' ),
			'dashicons-sos',
			3
		);
	}

	/**
	 * URL of this screen.
	 */
	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/**
	 * Turn off every storefront module.
	 */
	public static function handle_disable(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE );

		$touched = 0;
		foreach ( array_keys( self::module_options() ) as $option ) {
			$current = get_option( $option );
			if ( ! is_array( $current ) ) {
				continue;
			}
			foreach ( array( 'enabled', 'bar_enabled', 'sticky', 'mobile_bar', 'defer', 'no_fragments', 'lcp', 'schema', 'breadcrumbs', 'robots' ) as $flag ) {
				if ( array_key_exists( $flag, $current ) ) {
					$current[ $flag ] = 'no';
				}
			}
			update_option( $option, $current );
			$touched++;
		}

		// Hub feature gates.
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$settings = Admin_Hub::get_settings();
			foreach ( array( 'stories', 'quiz_finder', 'spin_win', 'size_guide', 'social_proof', 'promo_bar', 'header_builder', 'store_credit', 'product_customizer', 'preorder_eta', 'wholesale', 'order_tracking', 'funnel_analytics', 'asset_optimizer', 'seo_feeds' ) as $key ) {
				$settings['features'][ $key ] = false;
			}
			Admin_Hub::save_settings( $settings );
		}

		self::flush_caches();
		wp_safe_redirect( add_query_arg( 'wsp_recovered', (string) $touched, self::url() ) );
		exit;
	}

	/**
	 * Download the current settings as JSON.
	 */
	public static function handle_export(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE );

		$snapshot = array();
		foreach ( array_merge( array( 'wsp_ai_settings', 'wsp_admin_hub_settings' ), array_keys( self::module_options() ) ) as $option ) {
			$snapshot[ $option ] = get_option( $option );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="veltron-settings-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo wp_json_encode( $snapshot, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Clear plugin caches only — never touches settings or content.
	 */
	public static function handle_clear(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE );
		self::flush_caches();
		if ( function_exists( 'opcache_reset' ) ) {
			@opcache_reset(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		wp_safe_redirect( add_query_arg( 'wsp_cleared', '1', self::url() ) );
		exit;
	}

	/**
	 * Drop every transient and cache this plugin owns.
	 */
	public static function flush_caches(): void {
		global $wpdb;
		if ( ! isset( $wpdb ) || ! $wpdb instanceof \wpdb ) {
			return;
		}
		foreach ( array( '_transient_wsp_', '_transient_timeout_wsp_', '_site_transient_wsp_', '_site_transient_timeout_wsp_' ) as $prefix ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) );
		}
		wp_cache_flush();
	}

	/**
	 * Render.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$last_error = get_transient( 'wsp_last_runtime_error' );
		$safe_mode  = defined( 'WSP_SAFE_MODE' ) && WSP_SAFE_MODE;
		$recovered  = isset( $_GET['wsp_recovered'] ) ? absint( $_GET['wsp_recovered'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$cleared    = ! empty( $_GET['wsp_cleared'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Veltron Recovery', 'wsp-elementor-product' ); ?></h1>
			<p style="max-width:760px;font-size:14px">
				<?php esc_html_e( 'Use this screen when the storefront looks broken after updating Veltron Commerce. It turns modules off without deleting any settings, so you can switch them back on one at a time to find the cause.', 'wsp-elementor-product' ); ?>
			</p>

			<?php if ( $recovered ) : ?>
				<div class="notice notice-success"><p>
					<?php
					/* translators: %d: number of modules */
					echo esc_html( sprintf( __( 'Done — %d module settings were switched off.', 'wsp-elementor-product' ), $recovered ) );
					?>
					<a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open the storefront', 'wsp-elementor-product' ); ?></a>
				</p></div>
			<?php endif; ?>
			<?php if ( $cleared ) : ?>
				<div class="notice notice-success"><p><?php esc_html_e( 'Caches cleared.', 'wsp-elementor-product' ); ?></p></div>
			<?php endif; ?>

			<?php if ( $safe_mode ) : ?>
				<div class="notice notice-warning"><p>
					<strong><?php esc_html_e( 'Safe mode is ON.', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'Every storefront module of this plugin is currently skipped. Remove the WSP_SAFE_MODE definition from wp-config.php (or drop ?wsp_safe_mode=1 from the URL) when you are ready.', 'wsp-elementor-product' ); ?>
				</p></div>
			<?php endif; ?>

			<?php if ( is_array( $last_error ) && ! empty( $last_error['message'] ) ) : ?>
				<h2><?php esc_html_e( 'Last captured PHP error', 'wsp-elementor-product' ); ?></h2>
				<table class="widefat striped" style="max-width:900px">
					<tbody>
						<?php foreach ( array( 'type' => __( 'Type', 'wsp-elementor-product' ), 'message' => __( 'Message', 'wsp-elementor-product' ), 'file' => __( 'File', 'wsp-elementor-product' ), 'line' => __( 'Line', 'wsp-elementor-product' ), 'time' => __( 'Time', 'wsp-elementor-product' ), 'url' => __( 'URL', 'wsp-elementor-product' ) ) as $key => $label ) : ?>
							<?php if ( ! empty( $last_error[ $key ] ) ) : ?>
								<tr><td style="width:110px"><strong><?php echo esc_html( $label ); ?></strong></td><td><code style="word-break:break-all"><?php echo esc_html( (string) $last_error[ $key ] ); ?></code></td></tr>
							<?php endif; ?>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php else : ?>
				<p><em><?php esc_html_e( 'No PHP fatal has been captured from this plugin. If pages are broken without an error, it is almost always a storefront module — use the button below.', 'wsp-elementor-product' ); ?></em></p>
			<?php endif; ?>

			<hr />

			<h2><?php esc_html_e( '1. Turn off storefront modules', 'wsp-elementor-product' ); ?></h2>
			<p><?php esc_html_e( 'Settings are preserved — nothing is deleted, and every module can be switched back on from its own screen.', 'wsp-elementor-product' ); ?></p>
			<ul style="columns:2;max-width:760px;font-size:13px">
				<?php foreach ( self::module_options() as $label ) : ?>
					<li><?php echo esc_html( $label ); ?></li>
				<?php endforeach; ?>
			</ul>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="wsp_recovery_disable" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<p>
					<button type="submit" class="button button-primary button-hero" onclick="return confirm('<?php echo esc_js( __( 'Switch all storefront modules off?', 'wsp-elementor-product' ) ); ?>');">
						<?php esc_html_e( 'Turn off all storefront modules', 'wsp-elementor-product' ); ?>
					</button>
				</p>
			</form>

			<h2><?php esc_html_e( '2. Clear plugin caches', 'wsp-elementor-product' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block;margin-right:8px">
				<input type="hidden" name="action" value="wsp_recovery_clear" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Clear Veltron caches', 'wsp-elementor-product' ); ?></button>
			</form>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline-block">
				<input type="hidden" name="action" value="wsp_recovery_export" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<button type="submit" class="button"><?php esc_html_e( 'Download settings (JSON)', 'wsp-elementor-product' ); ?></button>
			</form>

			<h2 style="margin-top:28px"><?php esc_html_e( '3. Still broken?', 'wsp-elementor-product' ); ?></h2>
			<ol style="max-width:760px;font-size:13px;line-height:1.8">
				<li><?php esc_html_e( 'Add define( \'WSP_SAFE_MODE\', true ); to wp-config.php — the plugin then loads with every storefront module skipped, which proves whether this plugin is the cause.', 'wsp-elementor-product' ); ?></li>
				<li><?php esc_html_e( 'Rename the veltron-commerce folder in wp-content/plugins/ — WordPress deactivates the plugin automatically.', 'wsp-elementor-product' ); ?></li>
				<li><?php esc_html_e( 'If pages were already broken before this update, the cause is elsewhere: switch your theme briefly to a default one to confirm.', 'wsp-elementor-product' ); ?></li>
			</ol>
		</div>
		<?php
	}
}
