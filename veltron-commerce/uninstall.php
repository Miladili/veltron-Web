<?php
/**
 * Uninstall routine for Veltron Commerce.
 *
 * By default, uninstalling clears ephemeral transients and scheduled cron hooks
 * while preserving store configuration, loyalty ledger records, and analytics tables.
 * Set option `wsp_delete_data_on_uninstall` to `'yes'` (or define `VELTRON_REMOVE_ALL_DATA`
 * as `true`) to also remove plugin options and custom tables on uninstall.
 *
 * @package WSP_Elementor_Product
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Clear scheduled cron hooks unconditionally.
if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'wsp_loyalty_daily_maintenance' );
	wp_clear_scheduled_hook( 'wsp_price_drop_hourly_audit' );
	wp_clear_scheduled_hook( 'wsp_price_drop_dispatch_product' );
	wp_clear_scheduled_hook( 'wsp_restock_dispatch_product' );
	wp_clear_scheduled_hook( 'wsp_abandoned_cart_sweep' );
	wp_clear_scheduled_hook( 'wsp_abandoned_cart_admin_report' );
	wp_clear_scheduled_hook( 'wsp_daily_license_check' );
	wp_clear_scheduled_hook( 'wsp_ai_rfm_recalculate' );
	wp_clear_scheduled_hook( 'wsp_ai_session_cleanup' );
	wp_clear_scheduled_hook( 'wsp_flows_tick' );
	wp_clear_scheduled_hook( 'wsp_preorder_release' );
}

// Clear ephemeral plugin transients.
global $wpdb;
if ( isset( $wpdb ) && $wpdb instanceof wpdb ) {
	$like_transient = $wpdb->esc_like( '_transient_wsp_' ) . '%';
	$like_timeout   = $wpdb->esc_like( '_transient_timeout_wsp_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$like_transient,
			$like_timeout
		)
	);
}

$remove_all = ( defined( 'VELTRON_REMOVE_ALL_DATA' ) && VELTRON_REMOVE_ALL_DATA )
	|| ( 'yes' === get_option( 'wsp_delete_data_on_uninstall', 'no' ) );

if ( ! $remove_all ) {
	return;
}

$option_keys = array(
	'wsp_admin_hub_settings',
	'wsp_global_product_defaults',
	'wsp_store_brand_name',
	'wsp_template_manager_config',
	'wsp_gift_wrapping_config',
	'wsp_loyalty_points_config',
	'wsp_loyalty_notifications_config',
	'wsp_loyalty_notifications_log',
	'wsp_loyalty_rewrite_ver',
	'wsp_acc_rewrite_ver',
	'wsp_account_dashboard_config',
	'wsp_luxury_cart_config',
	'wsp_luxury_showcase_config',
	'wsp_aurashop_settings',
	'wsp_price_drop_wishlist_config',
	'wsp_price_drop_db_ver',
	'wsp_pda_seen_max_signal_id',
	'wsp_smart_recommendations_config',
	'wsp_second_purchase_config',
	'wsp_contacts_messaging_config',
	'wsp_contacts_db_ver',
	'wsp_abandoned_cart_settings',
	'wsp_abandoned_db_ver',
	'wsp_abandoned_cart_last_report_ts',
	'wsp_attr_db_ver',
	'wsp_dynamic_bundles_settings',
	'wsp_checkout_conversion_settings',
	'wsp_setup_wizard_config',
	'wsp_license_state',
	'wsp_donation_config',
	'wsp_update_channel',
	'wsp_delete_data_on_uninstall',
	'wsp_ai_settings',
	'wsp_ai_db_version',
	'wsp_ai_usage_rollup',
	'wsp_ai_concierge_config',
	'wsp_ai_search_config',
	'wsp_ai_livechat_config',
	'wsp_ai_copywriter_config',
	'wsp_ai_rfm_config',
	'wsp_ai_chat_widget_config',
	'wsp_ai_rfm_last_run',
	// v7.9.0 — smart suite.
	'wsp_suite_db_version',
	'wsp_flows',
	'wsp_upsell_config',
	'wsp_pricing_rules',
	'wsp_ab_tests',
	'wsp_webhooks',
	'wsp_webhook_log',
	'wsp_webhook_token',
	'wsp_header_config',
	'wsp_quizzes',
	'wsp_spin_config',
	'wsp_size_guides',
	'wsp_size_guides_cfg',
	'wsp_social_proof',
	'wsp_promo_config',
	'wsp_credit_config',
	'wsp_credit_db',
	'wsp_customizer_config',
	'wsp_preorder_config',
	'wsp_wholesale_config',
	'wsp_tracking_config',
	'wsp_funnel_config',
	'wsp_asset_config',
	'wsp_seo_config',
);

foreach ( $option_keys as $opt_key ) {
	delete_option( $opt_key );
}

if ( isset( $wpdb ) && $wpdb instanceof wpdb ) {
	$custom_tables = array(
		$wpdb->prefix . 'wsp_points_ledger',
		$wpdb->prefix . 'wsp_loyalty_ledger',
		$wpdb->prefix . 'wsp_product_signals',
		$wpdb->prefix . 'wsp_contacts_messages',
		$wpdb->prefix . 'wsp_abandoned_carts',
		$wpdb->prefix . 'wsp_attribution_ledger',
		$wpdb->prefix . 'wsp_ad_spend_ledger',
		$wpdb->prefix . 'wsp_ai_chat_messages',
		$wpdb->prefix . 'wsp_ai_chat_sessions',
		$wpdb->prefix . 'wsp_ai_usage_log',
		$wpdb->prefix . 'aurashop_smart_index',
		$wpdb->prefix . 'wsp_credit_ledger',
		$wpdb->prefix . 'wsp_ai_rfm',
		$wpdb->prefix . 'wsp_events',
		$wpdb->prefix . 'wsp_flow_runs',
	);
	foreach ( $custom_tables as $tbl ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( "DROP TABLE IF EXISTS `{$tbl}`" );
	}

	// Prefix-based options (quizzes leads, spin replays, A/B assignments).
	$prefixes = array(
		$wpdb->esc_like( 'wsp_quiz_lead_' ) . '%',
		$wpdb->esc_like( 'wsp_spin_' ) . '%',
		$wpdb->esc_like( 'wsp_feed_cache_' ) . '%',
	);
	foreach ( $prefixes as $prefix ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $prefix ) );
	}
}

// Wholesale role added by the suite.
if ( function_exists( 'remove_role' ) ) {
	remove_role( 'wsp_wholesale' );
}
