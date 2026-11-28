<?php
/**
 * Advanced Dynamic Free Shipping Progress Bar Template.
 *
 * @var array                      $settings
 * @var \WC_Product                $product
 * @var \WC_Product_Variation|null $initial_variation
 * @var bool                       $is_editor
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Polylang_Compat;

defined( 'ABSPATH' ) || exit;

$snapshot  = Plugin::get_cart_shipping_snapshot( $settings );
$threshold = (float) ( $snapshot['threshold'] ?? 0 );

if ( $threshold <= 0 ) {
	return;
}

$subtotal         = (float) ( $snapshot['subtotal'] ?? 0 );
$remaining        = (float) ( $snapshot['remaining'] ?? 0 );
$percent          = (int) ( $snapshot['percent'] ?? 0 );
$unlocked         = ! empty( $snapshot['unlocked'] );
$is_empty         = ! empty( $snapshot['is_empty'] );
$hide_when_empty  = 'yes' === ( $settings['free_shipping_hide_empty'] ?? '' );
$show_preview     = 'yes' === ( $settings['free_shipping_preview_product'] ?? 'yes' );
$include_tax      = 'yes' === ( $settings['free_shipping_include_tax'] ?? 'yes' );

$price_source       = ( isset( $initial_variation ) && $initial_variation instanceof \WC_Product_Variation ) ? $initial_variation : $product;
$product_unit_price = ( $price_source instanceof \WC_Product && function_exists( 'wc_get_price_to_display' ) )
	? max( 0.0, (float) wc_get_price_to_display( $price_source ) )
	: 0.0;
$default_unit_price = ( $product instanceof \WC_Product && function_exists( 'wc_get_price_to_display' ) )
	? max( 0.0, (float) wc_get_price_to_display( $product ) )
	: 0.0;

$custom_msg  = trim( (string) ( $settings['label_free_shipping_msg'] ?? '' ) );
$custom_done = trim( (string) ( $settings['label_free_shipping_done'] ?? '' ) );
if ( '' !== $custom_msg ) {
	$custom_msg = Polylang_Compat::translate_ui_text( $custom_msg );
}
if ( '' !== $custom_done ) {
	$custom_done = Polylang_Compat::translate_ui_text( $custom_done );
}

$format_plain_price = static function ( float $amount ): string {
	if ( function_exists( 'wc_price' ) ) {
		return html_entity_decode( wp_strip_all_tags( (string) wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );
	}
	return number_format_i18n( $amount, 2 );
};

$remaining_str = $format_plain_price( $remaining );
$threshold_str = $format_plain_price( $threshold );

if ( $unlocked ) {
	$headline_html = '' !== $custom_done
		? esc_html( $custom_done )
		: esc_html__( 'Free shipping unlocked!', 'wsp-elementor-product' );
} elseif ( $is_empty ) {
	if ( '' !== $custom_msg ) {
		$headline_html = str_replace( '{remaining}', '<strong>' . esc_html( $remaining_str ) . '</strong>', esc_html( $custom_msg ) );
	} else {
		$headline_html = sprintf(
			/* translators: %s: formatted threshold price */
			esc_html__( 'Free shipping on orders over %s', 'wsp-elementor-product' ),
			'<strong>' . esc_html( $threshold_str ) . '</strong>'
		);
	}
} else {
	if ( '' !== $custom_msg ) {
		$headline_html = str_replace( '{remaining}', '<strong>' . esc_html( $remaining_str ) . '</strong>', esc_html( $custom_msg ) );
	} else {
		$headline_html = sprintf(
			/* translators: %s: formatted remaining price */
			esc_html__( 'Add %s more for Free Shipping', 'wsp-elementor-product' ),
			'<strong>' . esc_html( $remaining_str ) . '</strong>'
		);
	}
}

$preview_pct = 0;
$sub_text    = '';
$sub_ready   = false;

if ( $unlocked ) {
	$sub_text  = __( 'Your order qualifies for complimentary delivery.', 'wsp-elementor-product' );
	$sub_ready = true;
} elseif ( $show_preview && $product_unit_price > 0 && $threshold > 0 ) {
	$projected = $subtotal + $product_unit_price;
	if ( $projected >= $threshold ) {
		$preview_pct = 100;
		$sub_text    = __( 'Adding this item unlocks Free Shipping!', 'wsp-elementor-product' );
		$sub_ready   = true;
	} else {
		$preview_pct = min( 99, max( $percent, (int) floor( ( $projected / $threshold ) * 100 ) ) );
		$after_rem   = max( 0.0, $threshold - $projected );
		$sub_text    = sprintf(
			/* translators: %s: formatted remaining price after adding product */
			__( 'With this item: %s left for Free Shipping', 'wsp-elementor-product' ),
			$format_plain_price( $after_rem )
		);
	}
}

$has_preview = $show_preview && ! $unlocked && ( $preview_pct > $percent || ( isset( $projected ) && $projected >= $threshold ) );

$bar_classes = array( 'wsp-shipping-bar' );
if ( $unlocked ) {
	$bar_classes[] = 'is-unlocked';
}
if ( $is_empty ) {
	$bar_classes[] = 'is-empty';
}
if ( $has_preview ) {
	$bar_classes[] = 'has-preview';
}
if ( $sub_ready ) {
	$bar_classes[] = 'is-preview-ready';
}

$should_hide = $hide_when_empty && $is_empty && ! $is_editor;
?>

<div class="<?php echo esc_attr( implode( ' ', $bar_classes ) ); ?>"
	data-source="<?php echo esc_attr( (string) ( $settings['free_shipping_source'] ?? 'auto_wc' ) ); ?>"
	data-fallback="<?php echo esc_attr( (string) ( $settings['free_shipping_threshold'] ?? 50 ) ); ?>"
	data-threshold="<?php echo esc_attr( (string) $threshold ); ?>"
	data-subtotal="<?php echo esc_attr( (string) $subtotal ); ?>"
	data-include-tax="<?php echo $include_tax ? '1' : '0'; ?>"
	data-hide-empty="<?php echo $hide_when_empty ? '1' : '0'; ?>"
	data-preview-enabled="<?php echo $show_preview ? '1' : '0'; ?>"
	data-product-price="<?php echo esc_attr( (string) $product_unit_price ); ?>"
	data-default-price="<?php echo esc_attr( (string) $default_unit_price ); ?>"
	data-custom-msg="<?php echo esc_attr( $custom_msg ); ?>"
	data-custom-done="<?php echo esc_attr( $custom_done ); ?>"
	<?php echo $should_hide ? 'hidden' : ''; ?>>

	<div class="wsp-ship-head">
		<div class="wsp-ship-title-wrap">
			<span class="wsp-ship-icon" aria-hidden="true">
				<svg class="wsp-ship-svg-truck" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
				<svg class="wsp-ship-svg-check" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path><polyline points="22 4 12 14.01 9 11.01"></polyline></svg>
			</span>
			<span class="wsp-ship-title"><?php echo $headline_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></span>
		</div>
		<span class="wsp-ship-pct">
			<span class="wsp-ship-pct-cur"><?php echo esc_html( $percent . '%' ); ?></span>
			<span class="wsp-ship-pct-proj" <?php echo $has_preview ? '' : 'hidden'; ?>>
				<svg class="wsp-ship-pct-arrow" width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"></line><polyline points="12 5 19 12 12 19"></polyline></svg>
				<span class="wsp-ship-pct-proj-val"><?php echo esc_html( $preview_pct . '%' ); ?></span>
			</span>
		</span>
	</div>

	<div class="wsp-ship-track"
		role="progressbar"
		aria-valuemin="0"
		aria-valuemax="100"
		aria-valuenow="<?php echo esc_attr( (string) $percent ); ?>"
		aria-label="<?php esc_attr_e( 'Free shipping progress', 'wsp-elementor-product' ); ?>">
		<div class="wsp-ship-preview-fill" style="width: <?php echo esc_attr( (string) $preview_pct ); ?>%;"></div>
		<div class="wsp-ship-fill" style="width: <?php echo esc_attr( (string) $percent ); ?>%;"></div>
	</div>

	<div class="wsp-ship-sub" <?php echo '' === $sub_text ? 'hidden' : ''; ?>>
		<svg class="wsp-ship-sub-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
		<span class="wsp-ship-sub-text"><?php echo esc_html( $sub_text ); ?></span>
	</div>
</div>
<div class="wsp-shipping-cart-state" hidden data-state="<?php echo esc_attr( (string) wp_json_encode( $snapshot ) ); ?>"></div>
