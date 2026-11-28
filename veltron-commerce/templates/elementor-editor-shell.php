<?php
/**
 * Theme-Independent Elementor Editor & Preview Shell.
 *
 * Guarantees `the_content()` is always invoked cleanly inside WordPress's main loop
 * across Classic Themes (WoodMart, Hello Elementor, Astra, Kadence, Storefront, etc.)
 * and FSE Block Themes when editing Storefront pages (Cart, Checkout, Shop, My Account)
 * or Elementor Library templates.
 *
 * @package WSP_Elementor_Product
 */

defined( 'ABSPATH' ) || exit;

$wsp_preview_id = ( ! is_admin() && isset( $_GET['elementor-preview'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	? absint( wp_unslash( $_GET['elementor-preview'] ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	: (int) get_queried_object_id();
if ( $wsp_preview_id <= 0 ) {
	$wsp_preview_id = (int) get_queried_object_id();
}

$wsp_restore_preview_loop = static function () use ( $wsp_preview_id ): void {
	if ( $wsp_preview_id <= 0 ) {
		return;
	}
	$preview_post = get_post( $wsp_preview_id );
	if ( ! ( $preview_post instanceof \WP_Post ) ) {
		return;
	}
	global $wp_query;
	if ( $wp_query instanceof \WP_Query ) {
		$ptype                          = (string) $preview_post->post_type;
		$wp_query->is_404               = false;
		$wp_query->is_archive           = false;
		$wp_query->is_post_type_archive = false;
		$wp_query->is_tax               = false;
		$wp_query->is_home              = false;
		$wp_query->is_search            = false;
		$wp_query->is_page              = ( 'page' === $ptype );
		$wp_query->is_singular          = true;
		$wp_query->queried_object       = $preview_post;
		$wp_query->queried_object_id    = $wsp_preview_id;
		$wp_query->posts                = array( $preview_post );
		$wp_query->post                 = $preview_post;
		$wp_query->post_count           = 1;
		$wp_query->found_posts          = 1;
		$wp_query->max_num_pages        = 1;
		$wp_query->current_post         = -1;
		$GLOBALS['wp_the_query']        = $wp_query;
	}
	$GLOBALS['post'] = $preview_post;
	setup_postdata( $preview_post );
};

$wsp_restore_preview_loop();

$wp_tpl   = (string) get_post_meta( $wsp_preview_id, '_wp_page_template', true );
$is_blank = ( 'elementor_canvas' === $wp_tpl );
$is_block = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && function_exists( 'block_template_part' );

if ( $is_blank ) :
	?><!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>" />
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<?php wp_head(); ?>
	</head>
	<body <?php body_class( 'elementor-template-canvas wsp-el-editor-shell' ); ?>>
		<?php wp_body_open(); ?>
		<main id="wsp-el-editor-main" class="wsp-el-editor-main wsp-takeover-container" role="main">
			<?php
			$wsp_restore_preview_loop();
			while ( have_posts() ) :
				the_post();
				the_content();
			endwhile;
			?>
		</main>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
elseif ( $is_block ) :
	$block_header_html = '';
	$block_footer_html = '';
	ob_start();
	block_template_part( 'header' );
	$block_header_html = (string) ob_get_clean();

	ob_start();
	block_template_part( 'footer' );
	$block_footer_html = (string) ob_get_clean();
	$wsp_restore_preview_loop();
	?><!DOCTYPE html>
	<html <?php language_attributes(); ?>>
	<head>
		<meta charset="<?php bloginfo( 'charset' ); ?>" />
		<meta name="viewport" content="width=device-width, initial-scale=1.0" />
		<?php wp_head(); ?>
	</head>
	<body <?php body_class( 'wsp-takeover-block-theme wsp-el-editor-shell' ); ?>>
		<?php wp_body_open(); ?>
		<div class="wp-site-blocks">
			<?php echo $block_header_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			<main id="wsp-el-editor-main" class="wsp-el-editor-main wsp-takeover-container" role="main">
				<?php
				$wsp_restore_preview_loop();
				while ( have_posts() ) :
					the_post();
					the_content();
				endwhile;
				?>
			</main>
			<?php echo $block_footer_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</div>
		<?php wp_footer(); ?>
	</body>
	</html>
	<?php
else :
	get_header();
	// Theme headers (e.g. WoodMart Header Builder, mega menus, mini-carts) often invoke secondary WP_Query/wp_reset_query();
	// lock the main query back onto `$wsp_preview_id` so Elementor's `builder_wrapper` always matches `get_the_ID() === $this->post_id`.
	$wsp_restore_preview_loop();
	$is_woodmart_classic = defined( 'WOODMART_THEME_DIR' ) || function_exists( 'woodmart_get_page_layout' );
	$classic_wrap_class  = $is_woodmart_classic ? 'site-content col-lg-12 col-md-12 col-12' : 'wsp-takeover-classic-wrap';
	?>
	<div class="<?php echo esc_attr( $classic_wrap_class ); ?>" role="main">
		<main id="wsp-el-editor-main" class="wsp-el-editor-main wsp-takeover-container">
			<?php
			while ( have_posts() ) :
				the_post();
				the_content();
			endwhile;
			?>
		</main>
	</div>
	<?php
	get_footer();
endif;
