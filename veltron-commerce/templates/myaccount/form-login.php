<?php
/**
 * Veltron Commerce Login & Registration Template Override (`myaccount/form-login.php`).
 *
 * Replaces the default theme/WooCommerce login & registration screen when Auth Studio
 * is enabled while preserving standard WooCommerce hooks (`woocommerce_before_customer_login_form`
 * and `woocommerce_after_customer_login_form`) for 100% plugin compatibility across any theme.
 *
 * @package WSP_Elementor_Product
 */

defined( 'ABSPATH' ) || exit;

do_action( 'woocommerce_before_customer_login_form' );

if ( class_exists( '\WSP_Elementor_Product\Auth_Studio' ) ) {
	\WSP_Elementor_Product\Auth_Studio::render_wc_login_replacement();
}

do_action( 'woocommerce_after_customer_login_form' );
