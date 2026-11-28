<?php
/**
 * Backward-compatibility global helpers for legacy Likadeo Account Dashboard callers.
 *
 * Only loaded when the legacy standalone Code Snippet is inactive.
 *
 * @package WSP_Elementor_Product
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'likadeo_dashboard_mark_rendered' ) ) {
	function likadeo_dashboard_mark_rendered(): void {
		\WSP_Elementor_Product\Account_Dashboard::mark_rendered();
	}
}

if ( ! function_exists( 'likadeo_dashboard_was_rendered' ) ) {
	function likadeo_dashboard_was_rendered(): bool {
		return \WSP_Elementor_Product\Account_Dashboard::was_rendered();
	}
}

if ( ! function_exists( 'likadeo_dashboard_is_tab_ajax' ) ) {
	function likadeo_dashboard_is_tab_ajax(): bool {
		return \WSP_Elementor_Product\Account_Dashboard::is_tab_ajax_request();
	}
}

if ( ! function_exists( 'likadeo_flush_coupon_cache' ) ) {
	function likadeo_flush_coupon_cache( $user_id = 0 ): void {
		\WSP_Elementor_Product\Account_Dashboard::flush_coupon_cache( (int) $user_id );
	}
}

if ( ! function_exists( 'likadeo_render_dashboard_markup' ) ) {
	function likadeo_render_dashboard_markup( $settings = array() ): void {
		\WSP_Elementor_Product\Account_Dashboard::render_dashboard( is_array( $settings ) ? $settings : array() );
	}
}
