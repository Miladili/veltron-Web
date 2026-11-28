<?php
/**
 * Universal Storefront Takeover Template Runner.
 *
 * Works cleanly with Classic Themes (WoodMart, Hello Elementor, Astra, Storefront, Kadence, etc.),
 * WordPress Block/FSE Themes (`wp_is_block_theme()`), and Full-Width Blank Canvas mode.
 *
 * @package WSP_Elementor_Product
 */

use WSP_Elementor_Product\Template_Manager;

defined( 'ABSPATH' ) || exit;

$surface = Template_Manager::get_active_surface();
$cfg     = Template_Manager::get_config();
$s_cfg   = $cfg[ $surface ] ?? array();
$wrapper = (string) ( $s_cfg['wrapper'] ?? 'theme_header_footer' );

$takeover_css = '<style id="wsp-takeover-layout-css">'
	. '#wsp-takeover-main{display:block;width:100%;max-width:100%;box-sizing:border-box;clear:both;float:none;margin:0 auto;}'
	. '.wsp-takeover-active .main-page-wrapper .site-content,.wsp-takeover-active .content-layout-wrapper>.site-content,.wsp-takeover-active .wd-content-area,.wsp-takeover-active #primary.content-area,.wsp-takeover-active .ast-container>#primary,.wsp-takeover-active .site-container>#primary,.wsp-takeover-active .col-full>#primary,.wsp-takeover-active #content-wrap>#primary,.wsp-takeover-active .grid-container>#primary,.wsp-takeover-active .wp-site-blocks>main{width:100%!important;max-width:100%!important;flex:0 0 100%!important;float:none!important;margin-left:0!important;margin-right:0!important;}'
	. '.wsp-takeover-active .content-layout-wrapper>.sidebar-container,.wsp-takeover-active .main-page-wrapper .sidebar-container,.wsp-takeover-active #secondary.widget-area,.wsp-takeover-active .widget-area.sidebar,.wsp-takeover-active aside.sidebar,.wsp-takeover-active .wd-sidebar-opener:not(.wd-in-header),.wsp-takeover-active .wd-sticky-sidebar-opener,.wsp-takeover-active .woodmart-sticky-sidebar-opener,.wsp-takeover-active .wd-show-sidebar-btn,.wsp-takeover-active .woodmart-show-sidebar-btn,.wsp-takeover-active .wd-btn-show-sidebar,.wsp-takeover-active .wd-toolbar-item.wd-sidebar-opener,.wsp-takeover-active .wd-toolbar-item.wd-show-sidebar-btn{display:none!important;visibility:hidden!important;pointer-events:none!important;}'
	. '.wsp-takeover-active .whb-header .wd-sidebar-opener{display:inline-flex!important;visibility:visible!important;pointer-events:auto!important;}'
	. '.wsp-takeover-classic-wrap{display:block;width:100%;max-width:100%;box-sizing:border-box;clear:both;}'
	. '.wsp-takeover-active .wsp-takeover-container{display:block;width:100%!important;max-width:100%!important;box-sizing:border-box;}'
	. '.wsp-takeover-checkout .woocommerce,.wsp-takeover-checkout .woocommerce form.woocommerce-checkout,.wsp-takeover-checkout .elementor-widget-woocommerce-checkout-page{width:100%!important;max-width:100%!important;box-sizing:border-box;}'
	. '.wsp-takeover-checkout .col2-set,.wsp-takeover-checkout #customer_details,.wsp-takeover-checkout .col2-set .col-1,.wsp-takeover-checkout .col2-set .col-2{width:100%!important;max-width:100%!important;flex:none!important;float:none!important;}'
	. '.wsp-takeover-notices{max-width:1280px;margin:16px auto 0;padding:0 20px;}'
	. '.wsp-takeover-notices:empty{display:none!important;}'
	. '</style>';

// Pre-capture block theme header/footer before wp_head() so block styles enqueue properly.
$is_block          = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'block_template_part' );
$block_header_html = '';
$block_footer_html = '';

if ( 'canvas' !== $wrapper && $is_block ) {
	ob_start();
	block_template_part( 'header' );
	$block_header_html = (string) ob_get_clean();

	ob_start();
	block_template_part( 'footer' );
	$block_footer_html = (string) ob_get_clean();
}

if ( 'canvas' === $wrapper ) :
	?><!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>" />
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<?php wp_head(); ?>
		<?php echo $takeover_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</head>
	<body <?php body_class( 'elementor-template-canvas wsp-takeover-canvas' ); ?>>
		<?php wp_body_open(); ?>
		<main id="wsp-takeover-main" class="wsp-takeover-main wsp-is-canvas">
			<?php Template_Manager::render_active_surface(); ?>
		</main>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
elseif ( $is_block ) :
	?><!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>" />
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<?php wp_head(); ?>
		<?php echo $takeover_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
	</head>
	<body <?php body_class( 'wsp-takeover-block-theme' ); ?>>
		<?php wp_body_open(); ?>
		<div class="wp-site-blocks">
			<?php echo $block_header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<main id="wsp-takeover-main" class="wsp-takeover-main wsp-is-block-main">
				<?php Template_Manager::render_active_surface(); ?>
			</main>
			<?php echo $block_footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
else :
	// Inject layout CSS strictly inside <head> before get_header(), never in the middle of <body>.
	add_action(
		'wp_head',
		static function () use ( $takeover_css ): void {
			echo $takeover_css; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		},
		98
	);
	get_header();
	$is_woodmart_classic = defined( 'WOODMART_THEME_DIR' ) || function_exists( 'woodmart_get_page_layout' );
	$classic_wrap_class  = $is_woodmart_classic ? 'site-content col-lg-12 col-md-12 col-12' : 'wsp-takeover-classic-wrap';
	?>
	<div class="<?php echo esc_attr( $classic_wrap_class ); ?>" role="main">
		<main id="wsp-takeover-main" class="wsp-takeover-main wsp-is-classic-main">
			<?php Template_Manager::render_active_surface(); ?>
		</main>
	</div>
	<?php
	get_footer();
endif;
