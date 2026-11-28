<?php
/**
 * Elementor multi-product autocomplete control.
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_Control_Product_Select extends \Elementor\Base_Data_Control {

	public function get_type() {
		return 'aurashop_product_select';
	}

	public function enqueue() {
		$js_url = class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' )
			? \WSP_Elementor_Product\Suites\AuraShop_Module::asset_url( 'assets/js/aurashop-showcase-editor.js' )
			: AURASHOP_URL . 'assets/js/aurashop-showcase-editor.js';
		wp_enqueue_script(
			'aurashop-showcase-editor',
			$js_url,
			array( 'elementor-editor', 'jquery' ),
			AURASHOP_VERSION,
			true
		);
		wp_localize_script( 'aurashop-showcase-editor', 'AuraShopShowcaseEditor', array(
			'ajaxUrl' => admin_url( 'admin-ajax.php' ),
			'nonce'   => wp_create_nonce( 'aurashop_showcase_admin' ),
			'action'  => 'aurashop_showcase_product_search',
			'placeholder' => __( 'Search products by name, ID or SKU…', 'aurashop-smart-suite' ),
		) );
	}

	public function content_template() {
		?>
		<# var controlUID = 'elementor-control-' + data.name + '-' + data._cid; #>
		<div class="elementor-control-field">
			<# if ( data.label ) { #>
				<label for="{{ controlUID }}" class="elementor-control-title">{{{ data.label }}}</label>
			<# } #>
			<div class="elementor-control-input-wrapper">
				<select id="{{ controlUID }}" class="aurashop-product-select" multiple="multiple" data-setting="{{ data.name }}" style="width:100%;"></select>
			</div>
			<# if ( data.description ) { #>
				<div class="elementor-control-field-description">{{{ data.description }}}</div>
			<# } #>
		</div>
		<?php
	}
}
