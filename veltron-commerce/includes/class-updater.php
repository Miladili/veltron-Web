<?php
/**
 * WordPress Upgrade Lifecycle Maintenance for Veltron Commerce.
 *
 * Updates are delivered via WordPress plugin upload / marketplace package updates
 * with zero external phone-home requests or custom manifest URLs.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Updater {

	/**
	 * Register post-upgrade cache and rewrite cleanup hooks.
	 */
	public static function init(): void {
		add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrade_complete' ), 10, 2 );
	}

	/**
	 * Flush transients and rewrite rules cleanly after a WordPress ZIP/package update.
	 *
	 * @param mixed                $upgrader WP_Upgrader instance.
	 * @param array<string, mixed> $options  Upgrade context.
	 */
	public static function on_upgrade_complete( $upgrader, $options ): void {
		unset( $upgrader );
		if ( ! is_array( $options ) || 'update' !== ( $options['action'] ?? '' ) || 'plugin' !== ( $options['type'] ?? '' ) ) {
			return;
		}
		$plugins = isset( $options['plugins'] ) && is_array( $options['plugins'] ) ? $options['plugins'] : array();
		if ( in_array( WSP_PLUGIN_BASENAME, $plugins, true ) ) {
			delete_transient( 'wsp_admin_action_counts_v1' );
			flush_rewrite_rules( false );
		}
	}
}
