<?php
/**
 * Veltron Commerce v7.3.0 — Standalone Automated PHP Test Suite.
 *
 * Usage:
 *   php tests/run-tests.php
 *
 * Works standalone (using clean in-memory WordPress shims) OR inside an active WordPress install.
 *
 * @package WSP_Elementor_Product
 */

if ( 'cli' !== php_sapi_name() ) {
	exit( "CLI execution only.\n" );
}

$plugin_root = dirname( __DIR__ );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', $plugin_root . '/' );
	define( 'WSP_VERSION', '7.3.0' );
	define( 'WSP_PLUGIN_DIR', $plugin_root . '/' );
	define( 'WSP_PLUGIN_URL', 'https://example.com/wp-content/plugins/veltron-commerce/' );
	define( 'WSP_MIN_PHP_VERSION', '7.4' );
	define( 'HOUR_IN_SECONDS', 3600 );
	define( 'DAY_IN_SECONDS', 86400 );

	$GLOBALS['wsp_test_options']    = array();
	$GLOBALS['wsp_test_transients'] = array();
	$GLOBALS['wsp_test_filters']    = array();

	function add_action( $tag, $fn, $prio = 10, $args = 1 ) {}
	function add_filter( $tag, $fn, $prio = 10, $args = 1 ) {
		$GLOBALS['wsp_test_filters'][ $tag ][] = $fn;
	}
	function remove_filter( $tag, $fn, $prio = 10 ) {}
	function apply_filters( $tag, $val ) {
		return $val;
	}
	function is_admin() { return false; }
	function is_ssl() { return true; }
	function __( $text, $domain = 'default' ) { return (string) $text; }
	function esc_html__( $text, $domain = 'default' ) { return (string) $text; }
	function esc_attr__( $text, $domain = 'default' ) { return (string) $text; }
	function esc_html( $text ) { return (string) $text; }
	function esc_attr( $text ) { return (string) $text; }
	function esc_url( $url ) { return (string) $url; }
	function esc_url_raw( $url ) { return filter_var( (string) $url, FILTER_SANITIZE_URL ) ?: ''; }
	function sanitize_text_field( $s ) { return trim( strip_tags( (string) $s ) ); }
	function sanitize_key( $k ) { return strtolower( preg_replace( '/[^a-zA-Z0-9_-]/', '', (string) $k ) ); }
	function sanitize_hex_color( $color ) {
		$color = trim( (string) $color );
		return preg_match( '/^#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})$/', $color ) ? strtolower( $color ) : '';
	}
	function wp_strip_all_tags( $text, $remove_breaks = false ) {
		$text = strip_tags( (string) $text );
		return $remove_breaks ? trim( preg_replace( '/[\r\n\t ]+/', ' ', $text ) ) : trim( $text );
	}
	function remove_action( $tag, $fn, $prio = 10 ) { return true; }
	function absint( $maybeint ) { return abs( (int) $maybeint ); }
	function wp_parse_args( $args, $defaults = array() ) { return array_merge( (array) $defaults, (array) $args ); }
	function wp_json_encode( $data, $options = 0, $depth = 512 ) { return json_encode( $data, $options, $depth ); }
	function wp_salt( $scheme = 'auth' ) { return 'wsp-cli-test-salt-' . $scheme; }
	function wp_kses_post( $s ) { return strip_tags( (string) $s, '<p><b><strong><i><em><ul><ol><li><a><br><code>' ); }
	function wp_parse_url( $url, $comp = -1 ) { return parse_url( (string) $url, $comp ); }
	function home_url( $path = '' ) { return ( $GLOBALS['wsp_test_home_url'] ?? 'https://store.example.com' ) . $path; }
	function get_option( $k, $default = false ) { return $GLOBALS['wsp_test_options'][ $k ] ?? $default; }
	function update_option( $k, $v, $autoload = null ) { $GLOBALS['wsp_test_options'][ $k ] = $v; return true; }
	function delete_option( $k ) { unset( $GLOBALS['wsp_test_options'][ $k ] ); return true; }
	function get_transient( $k ) { return $GLOBALS['wsp_test_transients'][ $k ] ?? false; }
	function set_transient( $k, $v, $exp = 0 ) { $GLOBALS['wsp_test_transients'][ $k ] = $v; return true; }
	function delete_transient( $k ) { unset( $GLOBALS['wsp_test_transients'][ $k ] ); return true; }
	function get_site_transient( $k ) { return $GLOBALS['wsp_test_transients'][ $k ] ?? false; }
	function set_site_transient( $k, $v, $exp = 0 ) { $GLOBALS['wsp_test_transients'][ $k ] = $v; return true; }
	function delete_site_transient( $k ) { unset( $GLOBALS['wsp_test_transients'][ $k ] ); return true; }
	function add_query_arg( $args, $url = '' ) {
		$sep = ( false !== strpos( $url, '?' ) ) ? '&' : '?';
		return $url . $sep . http_build_query( $args );
	}
	function current_user_can( $cap ) { return true; }
	function get_locale() { return 'en_US'; }
	function determine_locale() { return 'en_US'; }
	function is_rtl() { return false; }
	function wc_get_price_decimals() { return 2; }
	function wc_price( $price ) { return '$' . number_format( (float) $price, 2 ); }
	class WP_Error {
		public $code;
		public $message;
		public function __construct( $code = '', $message = '' ) {
			$this->code    = $code;
			$this->message = $message;
		}
		public function get_error_code() { return $this->code; }
		public function get_error_message() { return $this->message; }
	}
	function is_wp_error( $thing ) { return $thing instanceof WP_Error; }
}

require_once $plugin_root . '/includes/class-license-manager.php';
require_once $plugin_root . '/includes/class-industry-presets.php';
require_once $plugin_root . '/includes/class-admin-hub.php';
require_once $plugin_root . '/includes/class-setup-wizard.php';
require_once $plugin_root . '/includes/class-updater.php';
require_once $plugin_root . '/includes/class-batch-processor.php';
require_once $plugin_root . '/includes/class-docs-center.php';
require_once $plugin_root . '/includes/class-template-manager.php';
require_once $plugin_root . '/includes/class-loop-card-helper.php';
require_once $plugin_root . '/includes/class-woodmart-compat.php';
require_once $plugin_root . '/includes/class-luxury-cart.php';
require_once $plugin_root . '/includes/class-cart-smart-engine.php';

use WSP_Elementor_Product\Admin_Hub;
use WSP_Elementor_Product\Industry_Presets;
use WSP_Elementor_Product\License_Manager;
use WSP_Elementor_Product\Updater;
use WSP_Elementor_Product\Batch_Processor;
use WSP_Elementor_Product\Docs_Center;
use WSP_Elementor_Product\Template_Manager;
use WSP_Elementor_Product\Luxury_Cart;
use WSP_Elementor_Product\Cart_Smart_Engine;

$passed = 0;
$failed = 0;

function wsp_assert( bool $cond, string $label ): void {
	global $passed, $failed;
	if ( $cond ) {
		$passed++;
		echo "  [PASS] {$label}\n";
	} else {
		$failed++;
		echo "  [FAIL] {$label}\n";
	}
}

echo "Veltron Commerce v7.3.0 — Automated PHP Suite\n";
echo "=============================================\n";

// 1. Commercial Unlocked Compatibility Stubs.
$GLOBALS['wsp_test_options'] = array();
wsp_assert( 'commercial' === License_Manager::get_tier_level(), 'Commercial build reports commercial tier level out of the box' );
wsp_assert( License_Manager::can_use_feature( 'template_takeover' ) && License_Manager::can_use_feature( 'loyalty_points' ) && License_Manager::can_use_feature( 'aurashop_suite' ), 'All features are unlocked out of the box' );
wsp_assert( License_Manager::can_receive_updates(), 'Standard WordPress/marketplace updates are permitted' );
wsp_assert( true === Updater::check_now(), 'Updater compatibility stub returns cleanly' );

// 2. Batch Processor Chunk Slicing Math.
$ids    = range( 1, 95 );
$chunk1 = Batch_Processor::compute_chunk( $ids, 0, 40 );
$chunk3 = Batch_Processor::compute_chunk( $ids, 80, 40 );
$empty  = Batch_Processor::compute_chunk( array(), 0, 40 );
wsp_assert( 40 === count( $chunk1['slice'] ) && ! $chunk1['done'] && 42 === $chunk1['percent'], 'Batch chunk 1 slices 40 items accurately' );
wsp_assert( 15 === count( $chunk3['slice'] ) && true === $chunk3['done'] && 100 === $chunk3['percent'], 'Batch final chunk slices remaining 15 items and marks done=true' );
wsp_assert( true === $empty['done'] && 100 === $empty['percent'], 'Empty batch queue completes cleanly at 100%' );

// 3. Template Takeover Safety Defaults & Builder Conflict Suppression.
$tm_def  = Template_Manager::get_defaults();
$all_off = true;
foreach ( array( 'single_product', 'shop_archive', 'cart', 'my_account' ) as $sf ) {
	if ( 'off' !== ( $tm_def[ $sf ]['mode'] ?? '' ) ) {
		$all_off = false;
	}
}
wsp_assert( $all_off, 'Template Takeover defaults strictly to OFF on all 4 surfaces' );
wsp_assert( true === \WSP_Elementor_Product\Woodmart_Compat::is_geo_debug_notice( 'Keine Versandart für Kunde „Deutschland“ gefunden.' ), 'Geo debug filter catches shipping-zone notice' );
wsp_assert( false === \WSP_Elementor_Product\Woodmart_Compat::is_geo_debug_notice( 'Product added to your cart.' ), 'Geo debug filter preserves genuine cart notices' );

// 4. Global Dashboard Sync (Widgets, Threshold, Inline CSS & Disabled Widget Propagation).
$prev_gp  = Admin_Hub::get_global_product_defaults();
$prev_hub = Admin_Hub::get_settings();
Admin_Hub::save_global_product_defaults(
	array_merge(
		$prev_gp,
		array(
			'enforce_global'          => 'yes',
			'accent_color'            => '#123456',
			'border_radius'           => 8,
			'free_shipping_threshold' => 75,
			'show_tabs'               => 'no',
			'show_coupon_promo'       => 'no',
			'gallery_position'        => 'end',
		)
	)
);
$merged_w = Admin_Hub::apply_global_product_settings(
	array(
		'show_tabs'                      => 'yes',
		'show_coupon_promo'              => 'yes',
		'gallery_position'               => 'start',
		'free_shipping_custom_threshold' => 100,
	)
);
wsp_assert( 75.0 === (float) ( $merged_w['free_shipping_custom_threshold'] ?? 0 ), 'Global shipping threshold updates free_shipping_custom_threshold' );
wsp_assert( '' === ( $merged_w['show_tabs'] ?? 'yes' ) && '' === ( $merged_w['show_coupon_promo'] ?? 'yes' ), 'Global toggles override pre-saved Elementor widget sections' );
wsp_assert( 'end' === ( $merged_w['gallery_position'] ?? '' ), 'Global layout dropdowns override widget layout' );
$inline_css_attr = Admin_Hub::get_global_inline_style_attr();
wsp_assert( false !== strpos( $inline_css_attr, '--wsp-accent:#123456' ) && false !== strpos( $inline_css_attr, '--wsp-radius:8px' ), 'Global inline style builds CSS variable overrides for widget wrappers' );
Admin_Hub::save_settings(
	array(
		'features'         => $prev_hub['features'],
		'disabled_widgets' => array( 'wsp_shipping_bar' ),
	)
);
$disabled_check = Admin_Hub::apply_global_product_settings( array( 'show_shipping_bar' => 'yes', 'show_free_shipping_bar' => 'yes' ) );
wsp_assert( '' === ( $disabled_check['show_free_shipping_bar'] ?? 'yes' ), 'Disabling a widget in Dashboard Widget Manager turns off its section inside All-in-One template' );
Admin_Hub::save_global_product_defaults( $prev_gp );
Admin_Hub::save_settings( $prev_hub );

// 5. Documentation Coverage.
$guides = Docs_Center::get_module_guides();
wsp_assert( count( $guides ) >= 10 && isset( $guides['smart_suite'], $guides['template_takeover'], $guides['global_product_sync'], $guides['diagnostics_security'] ), 'Documentation Center includes comprehensive guides for all Veltron Commerce modules' );

// 6. Smart Cart Engine: Unlimited Queue, 7-Layer Pairing Scoring, Diversity & Multi-Tier Milestones.
$tokens = Cart_Smart_Engine::extract_title_tokens( 'Aurora 18K Gold Solitaire Ring Edition' );
wsp_assert( in_array( 'aurora', $tokens, true ) && in_array( 'gold', $tokens, true ) && ! in_array( 'edition', $tokens, true ), 'Smart pairing tokenizer extracts meaningful brand/material tokens and drops stopwords' );

$cart_ctx = array(
	'product_ids'       => array( 101 ),
	'cross_sell_ids'    => array( 202 ),
	'upsell_ids'        => array(),
	'copurchase_scores' => array( 203 => 5 ),
	'cat_ids'           => array( 10, 12 ),
	'leaf_cat_ids'      => array( 12 ),
	'tag_ids'           => array( 40 ),
	'attrs'             => array( 'pa_material:5' ),
	'tokens'            => array( 'aurora', 'gold' ),
	'next_gap'          => 50.0,
	'next_gap_type'     => 'free_shipping',
	'rules'             => array(
		array( 'source_cat' => 12, 'target_cat' => 14, 'source_product' => 0, 'target_product' => 0, 'badge' => 'Atelier Duo', 'boost' => 130 ),
	),
);
$eval_cross = Cart_Smart_Engine::score_candidate( array( 'id' => 202, 'price' => 52, 'cats' => array( 14 ), 'leaf_cats' => array( 14 ), 'tags' => array(), 'attrs' => array(), 'tokens' => array( 'aurora' ), 'sales' => 15, 'on_sale' => false, 'featured' => true ), $cart_ctx );
$eval_weak  = Cart_Smart_Engine::score_candidate( array( 'id' => 299, 'price' => 300, 'cats' => array( 99 ), 'leaf_cats' => array( 99 ), 'tags' => array(), 'attrs' => array(), 'tokens' => array(), 'sales' => 0, 'on_sale' => false, 'featured' => false ), $cart_ctx );
wsp_assert( $eval_cross['score'] > $eval_weak['score'] && 'reason_cross' === $eval_cross['reason_key'] && in_array( 'reward', $eval_cross['categories'], true ), '7-layer Smart Pairing scorer boosts cross-sell + rule + shipping-gap candidate above unrelated product' );

$diverse = Cart_Smart_Engine::diversify_top_slots(
	array(
		array( 'id' => 1, 'primary_cat' => 10 ),
		array( 'id' => 2, 'primary_cat' => 10 ),
		array( 'id' => 3, 'primary_cat' => 10 ),
		array( 'id' => 4, 'primary_cat' => 20 ),
	),
	6
);
wsp_assert( 4 === $diverse[2]['id'] && 3 === $diverse[3]['id'], 'Smart diversity prevents top slots from being flooded by one leaf category' );

$GLOBALS['wsp_test_options'][ Luxury_Cart::OPTION_KEY ] = array_merge(
	Luxury_Cart::get_admin_defaults(),
	array(
		'enforce_global'        => 'yes',
		'pairing_visible_count' => 14,
		'cross_limit'           => 14,
		'milestones'            => array(
			array( 'amount' => 100, 'type' => 'free_shipping', 'value' => 0, 'gift_product_id' => 0, 'label' => 'Free Express' ),
			array( 'amount' => 200, 'type' => 'discount_percent', 'value' => 10, 'gift_product_id' => 0, 'label' => '10% Off' ),
			array( 'amount' => 350, 'type' => 'free_gift', 'value' => 0, 'gift_product_id' => 555, 'label' => 'Silk Pouch' ),
		),
	)
);
$cart_ref = new ReflectionClass( Luxury_Cart::class );
$cprop    = $cart_ref->getProperty( 'admin_cfg_cache' );
$cprop->setAccessible( true );
$cprop->setValue( null, null );
$cfg_unlim = Luxury_Cart::cfg_from_settings( array( 'cross_limit' => 3 ) );
wsp_assert( 14 === (int) $cfg_unlim['pairing_visible_count'] && 14 === (int) $cfg_unlim['cross_limit'], 'Luxury_Cart imposes no 8-item ceiling on cross_limit / visible smart pairing slots' );
$ms_eval = Cart_Smart_Engine::evaluate_milestones( 150.0, array(), 'en', false );
wsp_assert( ! empty( $ms_eval['enabled'] ) && 3 === count( $ms_eval['steps'] ) && 1 === count( $ms_eval['unlocked'] ) && 'ms_1' === $ms_eval['next']['id'], 'Multi-tier milestone evaluator tracks unlocked tiers and exact remaining gap to next tier' );

// 7. Minimalist Carousel, Quick-View, Delivery Window & Full Elementor/Dashboard Parity.
$GLOBALS['wsp_test_options'][ Luxury_Cart::OPTION_KEY ]['enforce_global'] = 'no';
$cprop->setValue( null, null );
$w_cfg = Luxury_Cart::cfg_from_settings(
	array(
		'pairing_layout'        => 'carousel',
		'pairing_card_density'  => 'ultra_minimal',
		'pairing_cols_desktop'  => 5,
		'pairing_autoplay'      => 'yes',
		'enable_quick_view'     => 'yes',
		'qv_show_specs'         => 'yes',
		'show_share_bag'        => 'yes',
		'show_save_for_later'   => 'yes',
		'show_est_delivery'     => 'yes',
		'est_delivery_min'      => 3,
		'est_delivery_max'      => 6,
		'payment_methods'       => array( 'visa', 'applepay', 'shetab' ),
		'widget_milestones'     => array(
			array( 'amount' => 120, 'type' => 'free_shipping', 'value' => 0, 'gift_product_id' => 0, 'label' => 'VIP Free Ship' ),
		),
		'widget_pairing_rules'  => array(
			array( 'source_cat' => 12, 'target_cat' => 15, 'source_product' => 0, 'target_product' => 0, 'badge' => 'Curated Match', 'boost' => 140 ),
		),
	)
);
wsp_assert( 'carousel' === $w_cfg['pairing_layout'] && 'ultra_minimal' === $w_cfg['pairing_card_density'] && 5 === (int) $w_cfg['pairing_cols_desktop'], 'Widget-level carousel layout, ultra-minimal density & column overrides honored when enforce_global=no' );
wsp_assert( ! empty( $w_cfg['enable_quick_view'] ) && ! empty( $w_cfg['qv_show_specs'] ) && ! empty( $w_cfg['show_share_bag'] ) && ! empty( $w_cfg['show_save_for_later'] ), 'Quick-View & advanced cart capability flags propagate into cfg' );
wsp_assert( 1 === count( $w_cfg['widget_milestones'] ) && 1 === count( $w_cfg['widget_pairing_rules'] ), 'Widget-level milestone & pairing rule repeaters propagate cleanly' );
$w_ms = Cart_Smart_Engine::evaluate_milestones( 60.0, array(), 'en', false, $w_cfg );
wsp_assert( 1 === count( $w_ms['steps'] ) && 60.0 === (float) $w_ms['next']['remaining'], 'Cart_Smart_Engine evaluates widget-level milestone rules when passed cfg' );
$deliv_en = Cart_Smart_Engine::get_estimated_delivery_text( 2, 4, 'en' );
$deliv_fa = Cart_Smart_Engine::get_estimated_delivery_text( 2, 4, 'fa' );
wsp_assert( '' !== $deliv_en && false !== strpos( $deliv_en, '–' ) && '' !== $deliv_fa, 'Estimated delivery window formats localized date range cleanly' );

// 8. Live ID >= 9000 Safety, Aligned i18n Keys & Multi-Verticals.
wsp_assert( empty( Cart_Smart_Engine::get_quick_view_payload( 9001, 'fr', array(), '', 0, false ) ), 'Live product ID 9001 does not leak demo Quick-View payload when allow_demo=false' );
wsp_assert(
	'' !== Cart_Smart_Engine::t( 'est_delivery_label', 'fr' )
	&& '' !== Cart_Smart_Engine::t( 'ship_estimator_toggle', 'fr' )
	&& '' !== Cart_Smart_Engine::t( 'share_bag_btn', 'fr' )
	&& '' !== Cart_Smart_Engine::t( 'saved_later_heading', 'fr' )
	&& '' !== Cart_Smart_Engine::t( 'qv_specs_heading', 'fr' )
	&& '' !== Cart_Smart_Engine::t( 'qv_variant_oos', 'en' ),
	'All Smart Cart UI translation keys resolve cleanly across Cart_Smart_Engine::t()'
);

$verticals = Industry_Presets::get_verticals();
wsp_assert(
	isset( $verticals['grocery_fresh'], $verticals['restaurant_bistro'], $verticals['perfume_atelier'], $verticals['jewelry_luxury'], $verticals['modern_general'] ),
	'Industry_Presets defines all 5 multi-vertical store themes'
);

echo "-------------------------------------------\n";
echo "Summary: {$passed} passed, {$failed} failed.\n";
exit( $failed > 0 ? 1 : 0 );
