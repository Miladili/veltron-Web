<?php
/**
 * Backward-compatibility global helpers for legacy Likadeo Luxury Cart callers.
 *
 * Loaded ONLY when the standalone Likadeo Luxury Cart snippet/plugin is inactive.
 *
 * @package WSP_Elementor_Product
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'likadeo_ensure_cart' ) ) {
	function likadeo_ensure_cart() {
		return \WSP_Elementor_Product\Luxury_Cart::ensure_cart();
	}
}

if ( ! function_exists( 'likadeo_supported_langs' ) ) {
	function likadeo_supported_langs() {
		return \WSP_Elementor_Product\Luxury_Cart::supported_langs();
	}
}

if ( ! function_exists( 'likadeo_current_lang' ) ) {
	function likadeo_current_lang() {
		return \WSP_Elementor_Product\Luxury_Cart::current_lang();
	}
}

if ( ! function_exists( 'likadeo_sanitize_lang' ) ) {
	function likadeo_sanitize_lang( $lang ) {
		return \WSP_Elementor_Product\Luxury_Cart::sanitize_lang( (string) $lang );
	}
}

if ( ! function_exists( 'likadeo_override_keys' ) ) {
	function likadeo_override_keys() {
		return \WSP_Elementor_Product\Luxury_Cart::override_keys();
	}
}

if ( ! function_exists( 'likadeo_default_cfg' ) ) {
	function likadeo_default_cfg() {
		return \WSP_Elementor_Product\Luxury_Cart::default_cfg();
	}
}

if ( ! function_exists( 'likadeo_cfg' ) ) {
	function likadeo_cfg( $set = null ) {
		return \WSP_Elementor_Product\Luxury_Cart::active_cfg( is_array( $set ) ? $set : null );
	}
}

if ( ! function_exists( 'likadeo_cfg_from_settings' ) ) {
	function likadeo_cfg_from_settings( $s ) {
		return \WSP_Elementor_Product\Luxury_Cart::cfg_from_settings( is_array( $s ) ? $s : array() );
	}
}

if ( ! function_exists( 'likadeo_strings' ) ) {
	function likadeo_strings() {
		return \WSP_Elementor_Product\Luxury_Cart::strings();
	}
}

if ( ! function_exists( 'likadeo_i18n' ) ) {
	function likadeo_i18n( $key, $lang = null ) {
		return \WSP_Elementor_Product\Luxury_Cart::i18n( (string) $key, null !== $lang ? (string) $lang : null );
	}
}

if ( ! function_exists( 'likadeo_render_cart_markup' ) ) {
	function likadeo_render_cart_markup( $cfg = null, $force_lang = null, $extra = array(), $demo = false ) {
		\WSP_Elementor_Product\Luxury_Cart::render_cart_markup(
			is_array( $cfg ) ? $cfg : null,
			null !== $force_lang ? (string) $force_lang : null,
			is_array( $extra ) ? $extra : array(),
			(bool) $demo
		);
	}
}

if ( ! function_exists( 'likadeo_get_css' ) ) {
	function likadeo_get_css() {
		return \WSP_Elementor_Product\Luxury_Cart::get_css();
	}
}

if ( ! function_exists( 'likadeo_get_js' ) ) {
	function likadeo_get_js() {
		return \WSP_Elementor_Product\Luxury_Cart::get_js();
	}
}
