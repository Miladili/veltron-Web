<?php
/**
 * Backward-compatibility global helper wrapper for Likadeo Luxury Product Showcase.
 *
 * Loaded ONLY when the standalone showcase snippet is inactive.
 *
 * @package WSP_Elementor_Product
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'likadeo_ajax_add_to_cart' ) ) {
	function likadeo_ajax_add_to_cart() {
		\WSP_Elementor_Product\Luxury_Showcase::handle_ajax_add_to_cart();
	}
}
