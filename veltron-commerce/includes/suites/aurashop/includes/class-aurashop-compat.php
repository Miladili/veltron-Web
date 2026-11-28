<?php
/**
 * Backward-compatibility alias for legacy AuraShop_Smart_Suite callers.
 * Loaded ONLY when the standalone aurashop-smart-suite plugin is inactive/removed.
 *
 * @package WSP_Elementor_Product
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'AuraShop_Smart_Suite', false ) ) {
	final class AuraShop_Smart_Suite {

		/**
		 * Compatibility instance.
		 *
		 * @var AuraShop_Smart_Suite|null
		 */
		private static $instance = null;

		/**
		 * Return wrapper delegating to WSP's integrated AuraShop_Module.
		 *
		 * @return self
		 */
		public static function instance() {
			if ( null === self::$instance ) {
				self::$instance = new self();
			}
			return self::$instance;
		}

		/**
		 * Proxy calls cleanly to AuraShop_Module::instance().
		 *
		 * @param string $name Method name.
		 * @param array  $args Method arguments.
		 * @return mixed
		 */
		public function __call( $name, $args ) {
			$target = \WSP_Elementor_Product\Suites\AuraShop_Module::instance();
			if ( method_exists( $target, $name ) ) {
				return call_user_func_array( array( $target, $name ), $args );
			}
			return null;
		}
	}
}
