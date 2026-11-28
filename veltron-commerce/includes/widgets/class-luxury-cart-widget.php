<?php
/**
 * Elementor Widget: Luxury Cart (with Style Presets & Integrated Loyalty Points Controls).
 *
 * Preserves the exact Elementor widget slug (`likadeo_luxury_cart`), control IDs,
 * CSS variables (`--lk-*`), and visual design while providing commercial-grade presets,
 * full i18n translatability, and native Loyalty Points Progress Bar + Summary Banner controls.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Luxury_Cart;

defined( 'ABSPATH' ) || exit;

class Luxury_Cart_Widget extends Widget_Base {

	public function get_name(): string {
		return 'likadeo_luxury_cart';
	}

	public function get_title(): string {
		return __( 'Veltron Smart Cart', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-cart-medium';
	}

	public function get_categories(): array {
		return array( 'wsp-product-pro', 'likadeo_luxury_category', 'woocommerce-elements', 'general' );
	}

	public function get_keywords(): array {
		return array( 'cart', 'warenkorb', 'panier', 'checkout', 'smart', 'loyalty', 'points', 'veltron' );
	}

	public function get_style_depends(): array {
		return array( 'likadeo-cart', 'wsp-frontend' );
	}

	public function get_script_depends(): array {
		return array( 'likadeo-cart', 'wsp-frontend' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	private function color_var( string $id, string $label, string $var, string $default ): void {
		$this->add_control(
			$id,
			array(
				'label'     => $label,
				'type'      => Controls_Manager::COLOR,
				'default'   => $default,
				'selectors' => array( '{{WRAPPER}} .likadeo-cart-root' => $var . ': {{VALUE}};' ),
			)
		);
	}

	private function switch_control( string $id, string $label, string $default = 'yes', string $desc = '' ): void {
		$args = array(
			'label'        => $label,
			'type'         => Controls_Manager::SWITCHER,
			'label_on'     => __( 'On', 'wsp-elementor-product' ),
			'label_off'    => __( 'Off', 'wsp-elementor-product' ),
			'return_value' => 'yes',
			'default'      => $default,
		);
		if ( '' !== $desc ) {
			$args['description'] = $desc;
		}
		$this->add_control( $id, $args );
	}

	protected function register_controls(): void {
		$adm = Luxury_Cart::get_admin_config();

		/* ---------------- CONTENT: design preset & elements ---------------- */
		$this->start_controls_section(
			'sec_elements',
			array(
				'label' => __( 'Preset & Elements', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'cart_style_preset',
			array(
				'label'   => __( 'Visual Design Preset', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'         => __( 'Follow Veltron Commerce Dashboard', 'wsp-elementor-product' ),
					'atelier_classic' => __( 'Atelier Luxury (Default)', 'wsp-elementor-product' ),
					'aurora_glass'    => __( 'Aurora Frosted Glass (Modern Teal)', 'wsp-elementor-product' ),
					'minimal_pure'    => __( 'Minimal Pure White', 'wsp-elementor-product' ),
					'obsidian_vip'    => __( 'Obsidian Dark Luxury', 'wsp-elementor-product' ),
					'warm_sand'       => __( 'Warm Sand & Bronze', 'wsp-elementor-product' ),
					'grocery_market'  => __( 'Fresh Market & Grocery', 'wsp-elementor-product' ),
					'bistro_warm'     => __( 'Bistro & Cafe Order', 'wsp-elementor-product' ),
					'perfume_noir'    => __( 'Perfume & Fragrance Atelier', 'wsp-elementor-product' ),
				),
			)
		);
		$this->switch_control( 'show_shipping_bar', __( 'Free Shipping Progress Bar', 'wsp-elementor-product' ), (string) ( $adm['show_shipping_bar'] ?? 'yes' ) );
		$this->switch_control( 'show_clear', __( '"Clear Cart" Button', 'wsp-elementor-product' ), (string) ( $adm['show_clear'] ?? 'yes' ) );
		$this->switch_control( 'show_share_bag', __( '"Share Bag" Copy Link Button', 'wsp-elementor-product' ), (string) ( $adm['show_share_bag'] ?? 'yes' ) );
		$this->switch_control( 'show_unit_price', __( 'Show Unit Price', 'wsp-elementor-product' ), (string) ( $adm['show_unit_price'] ?? 'yes' ) );
		$this->switch_control( 'show_sku', __( 'Show Product SKU', 'wsp-elementor-product' ), 'yes' === ( $adm['show_sku'] ?? 'no' ) ? 'yes' : '' );
		$this->switch_control( 'show_line_savings', __( 'Show Line Sale Savings Pill', 'wsp-elementor-product' ), (string) ( $adm['show_line_savings'] ?? 'yes' ) );
		$this->switch_control( 'show_item_loyalty_pts', __( 'Show Loyalty Earn Points per Item', 'wsp-elementor-product' ), (string) ( $adm['show_item_loyalty_pts'] ?? 'yes' ) );
		$this->switch_control( 'show_item_quick_view', __( 'Cart Item: Quick-View Popup Trigger', 'wsp-elementor-product' ), (string) ( $adm['show_item_quick_view'] ?? 'no' ) );
		$this->switch_control( 'show_item_variant_switch', __( 'Cart Item: Inline Variant Switcher', 'wsp-elementor-product' ), (string) ( $adm['show_item_variant_switch'] ?? 'yes' ) );
		$this->switch_control( 'show_save_for_later', __( 'Save for Later Drawer', 'wsp-elementor-product' ), (string) ( $adm['show_save_for_later'] ?? 'yes' ) );
		$this->switch_control( 'show_coupon', __( 'Promo / Coupon Field', 'wsp-elementor-product' ), (string) ( $adm['show_coupon'] ?? 'yes' ) );
		$this->switch_control( 'show_continue', __( '"Continue Shopping" Link', 'wsp-elementor-product' ), (string) ( $adm['show_continue'] ?? 'yes' ) );
		$this->switch_control( 'show_cross_sells', __( 'Cross-Sells ("You May Also Like")', 'wsp-elementor-product' ), (string) ( $adm['show_cross_sells'] ?? 'yes' ) );
		$this->switch_control( 'show_trust', __( 'Trust & Security Badges', 'wsp-elementor-product' ), (string) ( $adm['show_trust'] ?? 'yes' ) );
		$this->add_control(
			'badges',
			array(
				'label'     => __( 'Active Trust Badges', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT2,
				'multiple'  => true,
				'options'   => array(
					'1' => __( 'Authenticity Guarantee', 'wsp-elementor-product' ),
					'2' => __( 'Insured Express Shipping', 'wsp-elementor-product' ),
					'3' => __( '14-Day Return Policy', 'wsp-elementor-product' ),
					'4' => __( 'Secure SSL Payment', 'wsp-elementor-product' ),
				),
				'default'   => array( '1', '2', '3', '4' ),
				'condition' => array( 'show_trust' => 'yes' ),
			)
		);
		$this->switch_control( 'show_mobile_bar', __( 'Mobile Sticky Bottom Checkout Bar', 'wsp-elementor-product' ), (string) ( $adm['show_mobile_bar'] ?? 'yes' ) );
		$this->add_control(
			'sticky',
			array(
				'label'        => __( 'Sticky Order Summary (Desktop)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'sticky',
				'default'      => 'yes' === ( $adm['sticky'] ?? 'yes' ) ? 'sticky' : '',
			)
		);
		$this->end_controls_section();

		/* ---------------- CONTENT: Loyalty Points Banner & Notice ---------------- */
		$this->start_controls_section(
			'sec_loyalty',
			array(
				'label' => __( 'Loyalty Points & Rewards Banner', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->switch_control(
			'show_loyalty_bar',
			__( 'Show Loyalty Progress Bar (Earn + Instant Redeem)', 'wsp-elementor-product' ),
			(string) ( $adm['show_loyalty_bar'] ?? 'yes' ),
			__( 'Displays points earned on this cart, VIP/voucher progress bar & 1-click Instant Points Redemption.', 'wsp-elementor-product' )
		);
		$this->add_control(
			'loyalty_bar_position',
			array(
				'label'     => __( 'Loyalty Progress Bar Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => (string) ( $adm['loyalty_bar_position'] ?? 'top' ),
				'options'   => array(
					'top'         => __( 'Top of Cart (Full Width, Above Grid)', 'wsp-elementor-product' ),
					'inside_pane' => __( 'Inside Items Card (Below Cart Heading)', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_loyalty_bar' => 'yes' ),
			)
		);
		$this->switch_control(
			'show_loyalty_notice',
			__( 'Show Points Summary Banner (Above Checkout Button)', 'wsp-elementor-product' ),
			(string) ( $adm['show_loyalty_notice'] ?? 'yes' ),
			__( 'Displays total points to earn inside the Order Summary card right above Checkout.', 'wsp-elementor-product' )
		);
		$this->switch_control(
			'show_loyalty_demo',
			__( 'Preview Loyalty Banner with Demo Data in Editor', 'wsp-elementor-product' ),
			'yes'
		);
		$this->end_controls_section();

		/* ---------------- CONTENT: shipping / cross-sells / smart pairings ---------------- */
		$this->start_controls_section(
			'sec_logic',
			array(
				'label' => __( 'Smart Pairings & AOV Boosters', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'free_threshold',
			array(
				'label'       => __( 'Free Shipping Threshold (Manual)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'step'        => 1,
				'default'     => (float) ( $adm['free_threshold'] ?? 0 ),
				'description' => __( '0 = Auto-detect minimum order amount from active WooCommerce Shipping Zones.', 'wsp-elementor-product' ),
			)
		);
		$this->add_control(
			'pairing_mode',
			array(
				'label'   => __( 'Smart Pairing Scoring Strategy', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['pairing_mode'] ?? 'smart_auto' ),
				'options' => array(
					'smart_auto'         => __( 'Smart 7-Layer AI Pairing (Default)', 'wsp-elementor-product' ),
					'custom_rules_first' => __( 'Custom Rules Priority First', 'wsp-elementor-product' ),
					'cross_sell_only'    => __( 'WooCommerce Cross-Sells Only', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'cross_limit',
			array(
				'label'       => __( 'Visible Smart Pairing Slots / Carousel Pool', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'default'     => absint( $adm['pairing_visible_count'] ?? ( $adm['cross_limit'] ?? 10 ) ),
				'description' => __( 'No upper limit. Added items are instantly replaced from the smart replenishment queue.', 'wsp-elementor-product' ),
			)
		);
		$this->add_control(
			'pairing_placement',
			array(
				'label'   => __( 'Smart Pairings Placement', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['pairing_placement'] ?? 'below_items' ),
				'options' => array(
					'below_items'    => __( 'Below Cart Items + Summary Booster (Best Minimal Spot)', 'wsp-elementor-product' ),
					'inside_summary' => __( 'Compact Inside Order Summary Card', 'wsp-elementor-product' ),
					'both'           => __( 'Both Positions', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'pairing_pool_limit',
			array(
				'label'       => __( 'Replenishment Pool Depth (0 = Unlimited)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 0,
				'default'     => absint( $adm['pairing_pool_limit'] ?? 0 ),
			)
		);
		$this->switch_control( 'pairing_allow_variable', __( '1-Click Variant Picker on Variable Products', 'wsp-elementor-product' ), (string) ( $adm['pairing_allow_variable'] ?? 'yes' ) );
		$this->switch_control( 'show_pairing_tabs', __( 'Smart Pairing Filter Tabs (All / Set / Reward / Best)', 'wsp-elementor-product' ), (string) ( $adm['show_pairing_tabs'] ?? 'yes' ) );
		$this->switch_control( 'show_summary_booster', __( 'Summary Order Booster (Unlock Next Reward)', 'wsp-elementor-product' ), (string) ( $adm['show_summary_booster'] ?? 'yes' ) );
		$this->switch_control( 'enable_milestones', __( 'Multi-Tier Reward Milestones & Auto Gifts', 'wsp-elementor-product' ), (string) ( $adm['enable_milestones'] ?? 'yes' ) );
		$this->switch_control( 'show_available_coupons', __( '1-Click Available Store Coupons', 'wsp-elementor-product' ), (string) ( $adm['show_available_coupons'] ?? 'yes' ) );
		$this->switch_control( 'show_cart_gift_wrap', __( 'Cart-Level Gift Packaging & Card Drawer', 'wsp-elementor-product' ), (string) ( $adm['show_cart_gift_wrap'] ?? 'yes' ) );
		$this->switch_control( 'show_savings_banner', __( 'Total Savings Pill', 'wsp-elementor-product' ), (string) ( $adm['show_savings_banner'] ?? 'yes' ) );
		$this->switch_control( 'show_order_note', __( 'Order / Delivery Note Field', 'wsp-elementor-product' ), (string) ( $adm['show_order_note'] ?? 'yes' ) );
		$this->switch_control( 'show_low_stock_badge', __( 'Low-Stock Urgency Tag on Cart Items', 'wsp-elementor-product' ), (string) ( $adm['show_low_stock_badge'] ?? 'yes' ) );
		$this->add_control(
			'low_stock_threshold',
			array(
				'label'     => __( 'Low-Stock Threshold (Units)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'default'   => absint( $adm['low_stock_threshold'] ?? 5 ),
				'condition' => array( 'show_low_stock_badge' => 'yes' ),
			)
		);
		$this->switch_control( 'show_reservation_bar', __( 'Cart Reservation Countdown Timer', 'wsp-elementor-product' ), (string) ( $adm['show_reservation_bar'] ?? 'yes' ) );
		$this->add_control(
			'reservation_minutes',
			array(
				'label'     => __( 'Reservation Minutes', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1,
				'default'   => absint( $adm['reservation_minutes'] ?? 15 ),
				'condition' => array( 'show_reservation_bar' => 'yes' ),
			)
		);

		$rep_rules = new Repeater();
		$rep_rules->add_control( 'source_cat', array( 'label' => __( 'Source Category ID', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'default' => 0 ) );
		$rep_rules->add_control( 'source_product', array( 'label' => __( 'Or Source Product ID', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'default' => 0 ) );
		$rep_rules->add_control( 'target_cat', array( 'label' => __( 'Target Category ID', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'default' => 0 ) );
		$rep_rules->add_control( 'target_product', array( 'label' => __( 'Or Target Product ID', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'default' => 0 ) );
		$rep_rules->add_control( 'badge', array( 'label' => __( 'Custom Reason Badge', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '' ) );
		$rep_rules->add_control( 'boost', array( 'label' => __( 'Score Boost', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 20, 'max' => 300, 'default' => 125 ) );
		$this->add_control(
			'widget_pairing_rules',
			array(
				'label'       => __( 'Widget Pairing Rules (Active when Dashboard Enforce is OFF)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $rep_rules->get_controls(),
				'title_field' => '{{{ badge || ("Rule #" + source_cat + " -> " + target_cat) }}}',
			)
		);

		$rep_ms = new Repeater();
		$rep_ms->add_control( 'amount', array( 'label' => __( 'Min Subtotal', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 1, 'default' => 150 ) );
		$rep_ms->add_control(
			'type',
			array(
				'label'   => __( 'Reward Type', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'discount_percent',
				'options' => array(
					'free_shipping'    => __( 'Free Shipping', 'wsp-elementor-product' ),
					'discount_percent' => __( 'Auto % Discount', 'wsp-elementor-product' ),
					'discount_fixed'   => __( 'Auto Fixed Discount', 'wsp-elementor-product' ),
					'free_gift'        => __( 'Auto Free Gift Product', 'wsp-elementor-product' ),
					'badge_only'       => __( 'VIP Goal Label Only', 'wsp-elementor-product' ),
				),
			)
		);
		$rep_ms->add_control( 'value', array( 'label' => __( 'Discount Value', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'default' => 10 ) );
		$rep_ms->add_control( 'gift_product_id', array( 'label' => __( 'Gift Product ID', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'default' => 0 ) );
		$rep_ms->add_control( 'label', array( 'label' => __( 'Reward Label', 'wsp-elementor-product' ), 'type' => Controls_Manager::TEXT, 'default' => '10% VIP Off' ) );
		$this->add_control(
			'widget_milestones',
			array(
				'label'       => __( 'Widget Reward Milestones (Active when Dashboard Enforce is OFF)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $rep_ms->get_controls(),
				'title_field' => '{{{ label }}} ({{{ amount }}})',
			)
		);
		$this->end_controls_section();

		/* ---------------- CONTENT: Carousel & Ultra-Minimalist Display ---------------- */
		$this->start_controls_section(
			'sec_carousel',
			array(
				'label' => __( 'Minimalist Carousel & Display', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'pairing_layout',
			array(
				'label'   => __( 'Pairings Layout', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['pairing_layout'] ?? 'carousel' ),
				'options' => array(
					'carousel'     => __( 'Minimalist Horizontal Carousel', 'wsp-elementor-product' ),
					'grid'         => __( 'Clean Responsive Grid', 'wsp-elementor-product' ),
					'compact_list' => __( 'Compact Vertical List', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'pairing_card_density',
			array(
				'label'   => __( 'Card Visual Density', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['pairing_card_density'] ?? 'balanced' ),
				'options' => array(
					'ultra_minimal' => __( 'Ultra-Minimalist (Pure Image, Title, Price & Pill)', 'wsp-elementor-product' ),
					'balanced'      => __( 'Balanced (Badge, Points & Variant Dropdown)', 'wsp-elementor-product' ),
					'detailed'      => __( 'Detailed (Ratings, Subtitle & Full Meta)', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control( 'pairing_cols_desktop', array( 'label' => __( 'Columns (Desktop)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 1, 'max' => 8, 'default' => absint( $adm['pairing_cols_desktop'] ?? 4 ) ) );
		$this->add_control( 'pairing_cols_tablet', array( 'label' => __( 'Columns (Tablet)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 1, 'max' => 6, 'default' => absint( $adm['pairing_cols_tablet'] ?? 3 ) ) );
		$this->add_control( 'pairing_cols_mobile', array( 'label' => __( 'Columns (Mobile)', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 1, 'max' => 4, 'default' => absint( $adm['pairing_cols_mobile'] ?? 2 ) ) );
		$this->add_control(
			'pairing_img_ratio',
			array(
				'label'   => __( 'Image Aspect Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => (string) ( $adm['pairing_img_ratio'] ?? '1/1' ),
				'options' => array(
					'1/1' => '1:1',
					'4/5' => '4:5',
					'3/4' => '3:4',
				),
			)
		);
		$this->switch_control( 'pairing_arrows', __( 'Carousel Navigation Arrows', 'wsp-elementor-product' ), (string) ( $adm['pairing_arrows'] ?? 'yes' ) );
		$this->switch_control( 'pairing_dots', __( 'Carousel Pagination Dots', 'wsp-elementor-product' ), (string) ( $adm['pairing_dots'] ?? 'yes' ) );
		$this->switch_control( 'pairing_autoplay', __( 'Carousel Smooth Autoplay', 'wsp-elementor-product' ), 'yes' === ( $adm['pairing_autoplay'] ?? 'no' ) ? 'yes' : '' );
		$this->add_control(
			'pairing_autoplay_speed',
			array(
				'label'     => __( 'Autoplay Speed (ms)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'min'       => 1500,
				'max'       => 15000,
				'step'      => 250,
				'default'   => absint( $adm['pairing_autoplay_speed'] ?? 4500 ),
				'condition' => array( 'pairing_autoplay' => 'yes' ),
			)
		);
		$this->switch_control( 'pairing_hover_second_img', __( 'Hover 2nd Gallery Image Swap', 'wsp-elementor-product' ), (string) ( $adm['pairing_hover_second_img'] ?? 'yes' ) );
		$this->end_controls_section();

		/* ---------------- CONTENT: Rich Product Quick-View Popup ---------------- */
		$this->start_controls_section(
			'sec_quick_view',
			array(
				'label' => __( 'Product Quick-View Popup', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->switch_control( 'enable_quick_view', __( 'Enable Rich Product Quick-View Popup', 'wsp-elementor-product' ), (string) ( $adm['enable_quick_view'] ?? 'no' ) );
		$this->switch_control( 'qv_show_gallery', __( 'Show Image Gallery & Thumbnails', 'wsp-elementor-product' ), (string) ( $adm['qv_show_gallery'] ?? 'yes' ) );
		$this->switch_control( 'qv_show_rating', __( 'Show Rating & Reviews Count', 'wsp-elementor-product' ), (string) ( $adm['qv_show_rating'] ?? 'yes' ) );
		$this->switch_control( 'qv_show_sku', __( 'Show Product SKU', 'wsp-elementor-product' ), (string) ( $adm['qv_show_sku'] ?? 'yes' ) );
		$this->switch_control( 'qv_show_stock', __( 'Show Live Stock Badge', 'wsp-elementor-product' ), (string) ( $adm['qv_show_stock'] ?? 'yes' ) );
		$this->switch_control( 'qv_show_short_desc', __( 'Show Product Description', 'wsp-elementor-product' ), (string) ( $adm['qv_show_short_desc'] ?? 'yes' ) );
		$this->switch_control( 'qv_show_specs', __( 'Show Technical Specifications Table', 'wsp-elementor-product' ), (string) ( $adm['qv_show_specs'] ?? 'yes' ) );
		$this->switch_control( 'qv_show_full_link', __( 'Show "View Full Product" Link', 'wsp-elementor-product' ), (string) ( $adm['qv_show_full_link'] ?? 'yes' ) );
		$this->end_controls_section();

		/* ---------------- CONTENT: Delivery, Estimator & Payments ---------------- */
		$this->start_controls_section(
			'sec_delivery_payments',
			array(
				'label' => __( 'Delivery, Estimator & Payments', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->switch_control( 'show_est_delivery', __( 'Show Estimated Delivery Window', 'wsp-elementor-product' ), (string) ( $adm['show_est_delivery'] ?? 'yes' ) );
		$this->add_control( 'est_delivery_min', array( 'label' => __( 'Min Delivery Days', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'max' => 60, 'default' => absint( $adm['est_delivery_min'] ?? 2 ), 'condition' => array( 'show_est_delivery' => 'yes' ) ) );
		$this->add_control( 'est_delivery_max', array( 'label' => __( 'Max Delivery Days', 'wsp-elementor-product' ), 'type' => Controls_Manager::NUMBER, 'min' => 0, 'max' => 90, 'default' => absint( $adm['est_delivery_max'] ?? 4 ), 'condition' => array( 'show_est_delivery' => 'yes' ) ) );
		$this->switch_control( 'show_shipping_estimator', __( 'Show Collapsible Shipping Calculator', 'wsp-elementor-product' ), (string) ( $adm['show_shipping_estimator'] ?? 'yes' ) );
		$this->switch_control( 'show_payment_icons', __( 'Show Accepted Payment Badges', 'wsp-elementor-product' ), (string) ( $adm['show_payment_icons'] ?? 'yes' ) );
		$this->add_control(
			'payment_methods',
			array(
				'label'     => __( 'Payment Method Pills', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT2,
				'multiple'  => true,
				'options'   => array(
					'visa'       => 'VISA',
					'mastercard' => 'Mastercard',
					'applepay'   => 'Apple Pay',
					'paypal'     => 'PayPal',
					'amex'       => 'AMEX',
					'klarna'     => 'Klarna',
					'sepa'       => 'SEPA',
					'shetab'     => 'Shetab',
					'cod'        => 'Cash on Delivery',
					'ssl'        => '256-Bit SSL',
				),
				'default'   => (array) ( $adm['payment_methods'] ?? array( 'visa', 'mastercard', 'applepay', 'paypal', 'ssl' ) ),
				'condition' => array( 'show_payment_icons' => 'yes' ),
			)
		);
		$this->end_controls_section();

		/* ---------------- CONTENT: Multistep Guided Cart & Pre-Checkout Confirmation ---------------- */
		$this->start_controls_section(
			'sec_multistep',
			array(
				'label' => __( 'Multistep Guided Cart & Review Gate', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'cart_layout_mode',
			array(
				'label'   => __( 'Cart Layout Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'inherit',
				'options' => array(
					'inherit'     => __( 'Follow Veltron Commerce Dashboard (Recommended)', 'wsp-elementor-product' ),
					'single_page' => __( 'Instant 1-Page Boutique Cart', 'wsp-elementor-product' ),
					'fast_2step'  => __( 'Fast 2-Step Express Cart', 'wsp-elementor-product' ),
					'multistep'   => __( 'Full Guided Multi-Step Cart', 'wsp-elementor-product' ),
				),
			)
		);
		$this->add_control(
			'stepper_style',
			array(
				'label'     => __( 'Stepper Visual Style', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => (string) ( $adm['stepper_style'] ?? 'floating_pills' ),
				'options'   => array(
					'floating_pills' => __( 'Floating Glass Pills', 'wsp-elementor-product' ),
					'timeline_line'  => __( 'Connected Timeline Track', 'wsp-elementor-product' ),
					'compact_cards'  => __( 'Compact Stepper Cards', 'wsp-elementor-product' ),
				),
				'condition' => array( 'cart_layout_mode' => array( 'fast_2step', 'multistep' ) ),
			)
		);
		$this->add_control(
			'step_navigation_mode',
			array(
				'label'     => __( 'Step Navigation Mode', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => (string) ( $adm['step_navigation_mode'] ?? 'free_jump' ),
				'options'   => array(
					'free_jump'     => __( 'Free Clickable Steps', 'wsp-elementor-product' ),
					'guided_locked' => __( 'Sequential Guided Lock', 'wsp-elementor-product' ),
				),
				'condition' => array( 'cart_layout_mode' => array( 'fast_2step', 'multistep' ) ),
			)
		);
		$this->switch_control( 'show_step_progress_pct', __( 'Show Step Progress Percentage Bar', 'wsp-elementor-product' ), (string) ( $adm['show_step_progress_pct'] ?? 'yes' ) );
		$this->switch_control( 'enable_step_delivery', __( 'Step 2: Delivery, Gift & Notes', 'wsp-elementor-product' ), (string) ( $adm['enable_step_delivery'] ?? 'yes' ) );
		$this->switch_control( 'enable_step_rewards', __( 'Step 3: Coupons, Loyalty & Savings', 'wsp-elementor-product' ), (string) ( $adm['enable_step_rewards'] ?? 'yes' ) );
		$this->switch_control( 'show_quick_note_chips', __( '1-Click Quick Note Chips', 'wsp-elementor-product' ), (string) ( $adm['show_quick_note_chips'] ?? 'yes' ) );
		$this->switch_control( 'require_final_confirm', __( 'Mandatory Final Confirmation Checkbox', 'wsp-elementor-product' ), (string) ( $adm['require_final_confirm'] ?? 'yes' ) );
		$this->switch_control( 'auto_scroll_step', __( 'Auto-Scroll Smoothly Between Steps', 'wsp-elementor-product' ), (string) ( $adm['auto_scroll_step'] ?? 'yes' ) );
		$this->end_controls_section();

		/* ---------------- CONTENT: texts per language ---------------- */
		$langs    = array(
			'en' => __( 'Texts English (EN)', 'wsp-elementor-product' ),
			'de' => __( 'Texts German (DE)', 'wsp-elementor-product' ),
			'fr' => __( 'Texts French (FR)', 'wsp-elementor-product' ),
			'fa' => __( 'Texts Persian (FA)', 'wsp-elementor-product' ),
		);
		$defaults = Luxury_Cart::strings();
		foreach ( $langs as $lang => $title ) {
			$this->start_controls_section(
				'sec_texts_' . $lang,
				array(
					'label' => $title,
					'tab'   => Controls_Manager::TAB_CONTENT,
				)
			);
			$this->add_control(
				'note_' . $lang,
				array(
					'type'            => Controls_Manager::RAW_HTML,
					'raw'             => esc_html__( 'Leave blank to use the built-in default text. Applies automatically when viewing the cart in this language.', 'wsp-elementor-product' ),
					'content_classes' => 'elementor-descriptor',
				)
			);
			foreach ( Luxury_Cart::override_keys() as $key => $label ) {
				$this->add_control(
					$lang . '_' . $key,
					array(
						'label'       => $label,
						'type'        => ( 'empty_desc' === $key ) ? Controls_Manager::TEXTAREA : Controls_Manager::TEXT,
						'placeholder' => $defaults[ $key ][ $lang ] ?? '',
						'label_block' => true,
					)
				);
			}
			$this->end_controls_section();
		}

		/* ---------------- CONTENT: editor ---------------- */
		$this->start_controls_section(
			'sec_editor',
			array(
				'label' => __( 'Editor Preview', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);
		$this->add_control(
			'demo',
			array(
				'label'        => __( 'Show Demo Data in Editor', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
				'description'  => __( 'Displays sample cart items when your editor cart is empty. Live storefront always uses real cart data.', 'wsp-elementor-product' ),
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: colors ---------------- */
		$this->start_controls_section(
			'sec_colors',
			array(
				'label' => __( 'Colors & Surfaces', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->color_var( 'c_primary', __( 'Buttons & Primary Accent', 'wsp-elementor-product' ), '--lk-primary', '' );
		$this->color_var( 'c_primary_h', __( 'Buttons Hover', 'wsp-elementor-product' ), '--lk-primary-h', '' );
		$this->color_var( 'c_gold', __( 'Secondary Accent (Gold)', 'wsp-elementor-product' ), '--lk-gold', '' );
		$this->color_var( 'c_text', __( 'Text Color', 'wsp-elementor-product' ), '--lk-text', '' );
		$this->color_var( 'c_muted', __( 'Muted Text Color', 'wsp-elementor-product' ), '--lk-muted', '' );
		$this->color_var( 'c_bg', __( 'Outer Container Background', 'wsp-elementor-product' ), '--lk-bg', '' );
		$this->color_var( 'c_card', __( 'Cards Background', 'wsp-elementor-product' ), '--lk-card', '' );
		$this->color_var( 'c_soft', __( 'Inputs & Stepper Background', 'wsp-elementor-product' ), '--lk-soft', '' );
		$this->color_var( 'c_border', __( 'Border Color', 'wsp-elementor-product' ), '--lk-border', '' );
		$this->color_var( 'c_success', __( 'Success / Discount Color', 'wsp-elementor-product' ), '--lk-success', '' );
		$this->color_var( 'c_danger', __( 'Error / Remove Color', 'wsp-elementor-product' ), '--lk-danger', '' );
		$this->color_var( 'c_sp_bg', __( 'Carousel Container Background', 'wsp-elementor-product' ), '--wsp-sp-bg', '' );
		$this->color_var( 'c_qv_bg', __( 'Quick-View Modal Background', 'wsp-elementor-product' ), '--wsp-qv-bg', '' );
		$this->color_var( 'c_saved_bg', __( 'Saved-for-Later Background', 'wsp-elementor-product' ), '--wsp-saved-bg', '' );
		$this->add_control(
			'summary_bg_override',
			array(
				'label'     => __( 'Summary Card Background (Optional)', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .likadeo-summary-card' => 'background: {{VALUE}};' ),
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: Loyalty Banner ---------------- */
		$this->start_controls_section(
			'sec_loyalty_style',
			array(
				'label' => __( 'Loyalty Points Banner', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'loyalty_bar_space',
			array(
				'label'      => __( 'Loyalty Top Bar Bottom Spacing', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 60 ) ),
				'default'    => array( 'size' => 20, 'unit' => 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .likadeo-cart-root .wsp-cart-top-progress-wrap' => 'margin-bottom: {{SIZE}}{{UNIT}};',
				),
			)
		);
		$this->add_control(
			'loyalty_accent_color',
			array(
				'label'     => __( 'Loyalty Accent / Star Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .likadeo-cart-root .wsp-loyalty-star'            => 'color: {{VALUE}};',
					'{{WRAPPER}} .likadeo-cart-root .wsp-cart-top-progress-pill' => 'background: {{VALUE}}; border-color: {{VALUE}};',
				),
			)
		);
		$this->add_control(
			'loyalty_bg_color',
			array(
				'label'     => __( 'Loyalty Card Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .likadeo-cart-root .wsp-cart-top-progress-card, {{WRAPPER}} .likadeo-cart-root .wsp-cart-loyalty-banner' => 'background: {{VALUE}};',
				),
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: layout & cards ---------------- */
		$this->start_controls_section(
			'sec_cards',
			array(
				'label' => __( 'Layout & Cards', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'max_width',
			array(
				'label'      => __( 'Max Width', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array( 'min' => 600, 'max' => 1800 ),
					'%'  => array( 'min' => 40, 'max' => 100 ),
				),
				'default'    => array( 'size' => 1240, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => 'max-width: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'gap',
			array(
				'label'      => __( 'Column Gap', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 8, 'max' => 80 ) ),
				'default'    => array( 'size' => 36, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'sum_width',
			array(
				'label'      => __( 'Summary Column Width', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 300, 'max' => 560 ) ),
				'default'    => array( 'size' => 400, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-sum-w: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'card_radius',
			array(
				'label'      => __( 'Card Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'size' => 16, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'card_pad',
			array(
				'label'      => __( 'Card Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 12, 'max' => 60 ) ),
				'default'    => array( 'size' => 30, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-pad: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'sticky_top',
			array(
				'label'      => __( 'Sticky Offset Top (Header Height)', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 250 ) ),
				'default'    => array( 'size' => 120, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-sticky-top: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'bar_bottom',
			array(
				'label'      => __( 'Mobile Bar Bottom Offset', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 120 ) ),
				'default'    => array( 'size' => 0, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-bar-bottom: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'item_spacing',
			array(
				'label'      => __( 'Cart Item Spacing', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 4, 'max' => 40 ) ),
				'default'    => array( 'size' => absint( $adm['item_spacing'] ?? 14 ), 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-item-gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .likadeo-pane-inner, {{WRAPPER}} .likadeo-summary-card',
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: product image ---------------- */
		$this->start_controls_section(
			'sec_image',
			array(
				'label' => __( 'Product Thumbnail', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'img_size',
			array(
				'label'      => __( 'Thumbnail Size', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 48, 'max' => 180 ) ),
				'default'    => array( 'size' => 82, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-img: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'img_radius',
			array(
				'label'      => __( 'Thumbnail Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px', '%' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 60 ),
					'%'  => array( 'min' => 0, 'max' => 50 ),
				),
				'selectors'  => array( '{{WRAPPER}} .likadeo-item-visual img' => 'border-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: buttons ---------------- */
		$this->start_controls_section(
			'sec_buttons',
			array(
				'label' => __( 'Checkout Button', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'btn_radius',
			array(
				'label'      => __( 'Button Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 50 ) ),
				'default'    => array( 'size' => 12, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-btn-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'btn_height',
			array(
				'label'      => __( 'Checkout Button Min Height', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 36, 'max' => 68 ) ),
				'default'    => array( 'size' => absint( $adm['btn_height'] ?? 50 ), 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--lk-btn-h: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_responsive_control(
			'btn_padding',
			array(
				'label'      => __( 'Button Padding', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::DIMENSIONS,
				'size_units' => array( 'px' ),
				'selectors'  => array(
					'{{WRAPPER}} .likadeo-summary-card .likadeo-cta-checkout' => 'padding: {{TOP}}{{UNIT}} {{RIGHT}}{{UNIT}} {{BOTTOM}}{{UNIT}} {{LEFT}}{{UNIT}};',
				),
			)
		);
		$this->add_control(
			'btn_text_color',
			array(
				'label'     => __( 'Button Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .likadeo-cta-checkout, {{WRAPPER}} .likadeo-coupon-apply-btn, {{WRAPPER}} .likadeo-btn-shop' => 'color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_button',
				'selector' => '{{WRAPPER}} .likadeo-cta-checkout, {{WRAPPER}} .likadeo-btn-shop, {{WRAPPER}} .likadeo-coupon-apply-btn',
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: typography ---------------- */
		$this->start_controls_section(
			'sec_typo',
			array(
				'label' => __( 'Typography', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_title',
				'label'    => __( 'Cart Heading', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .likadeo-main-title',
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_item',
				'label'    => __( 'Product Title', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .likadeo-item-name',
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_price',
				'label'    => __( 'Line Item Price', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .likadeo-item-line-total',
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_summary',
				'label'    => __( 'Order Summary', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .likadeo-summary-row, {{WRAPPER}} .likadeo-summary-heading',
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: Carousel & Quick-View ---------------- */
		$this->start_controls_section(
			'sec_carousel_style',
			array(
				'label' => __( 'Carousel & Quick-View Style', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'sp_section_gap',
			array(
				'label'      => __( 'Carousel Top Spacing', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 80 ) ),
				'default'    => array( 'size' => 26, 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .wsp-sp-section.is-main-strip' => 'margin-top: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_sp_title',
				'label'    => __( 'Carousel Heading Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-sp-title',
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_sp_card_name',
				'label'    => __( 'Carousel Product Title', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-sp-name',
			)
		);
		$this->end_controls_section();

		/* ---------------- STYLE: Multistep Stepper & Confirmation ---------------- */
		$this->start_controls_section(
			'sec_style_multistep',
			array(
				'label' => __( 'Multistep Stepper & Confirmation', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->color_var( 'stepper_bg_color', __( 'Stepper Bar Background', 'wsp-elementor-product' ), '--wsp-step-bg', (string) ( $adm['stepper_bg_color'] ?? '' ) );
		$this->color_var( 'stepper_active_bg', __( 'Active Step Accent Color', 'wsp-elementor-product' ), '--wsp-step-active', (string) ( $adm['stepper_active_bg'] ?? '' ) );
		$this->color_var( 'stepper_active_text', __( 'Active Step Text Color', 'wsp-elementor-product' ), '--wsp-step-active-txt', (string) ( $adm['stepper_active_text'] ?? '' ) );
		$this->color_var( 'stepper_done_color', __( 'Completed Step Check Color', 'wsp-elementor-product' ), '--wsp-step-done', (string) ( $adm['stepper_done_color'] ?? '' ) );
		$this->color_var( 'stepper_line_color', __( 'Connector Track Color', 'wsp-elementor-product' ), '--wsp-step-line', (string) ( $adm['stepper_line_color'] ?? '' ) );
		$this->color_var( 'confirm_box_bg', __( 'Final Confirm Box Background', 'wsp-elementor-product' ), '--wsp-confirm-bg', (string) ( $adm['confirm_box_bg'] ?? '' ) );
		$this->color_var( 'confirm_box_border', __( 'Final Confirm Box Border', 'wsp-elementor-product' ), '--wsp-confirm-border', (string) ( $adm['confirm_box_border'] ?? '' ) );
		$this->add_responsive_control(
			'stepper_radius',
			array(
				'label'      => __( 'Stepper Pill Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 50 ) ),
				'default'    => array( 'size' => absint( $adm['stepper_radius'] ?? 14 ), 'unit' => 'px' ),
				'selectors'  => array( '{{WRAPPER}} .likadeo-cart-root' => '--wsp-step-radius: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'typo_stepper',
				'label'    => __( 'Stepper Step Titles', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-step-title',
			)
		);
		$this->end_controls_section();
	}

	protected function render(): void {
		if ( ! Luxury_Cart::is_enabled() ) {
			return;
		}
		if ( class_exists( \WSP_Elementor_Product\Admin_Hub::class ) && ! \WSP_Elementor_Product\Admin_Hub::is_widget_enabled( 'likadeo_luxury_cart' ) ) {
			if ( \WSP_Elementor_Product\Plugin::is_elementor_editor() ) {
				echo '<div class="wsp-editor-notice">' . esc_html__( 'This widget is disabled in Veltron Commerce -> Dashboard & Widgets.', 'wsp-elementor-product' ) . '</div>';
			}
			return;
		}
		$settings = $this->get_settings_for_display();
		$cfg      = Luxury_Cart::cfg_from_settings( is_array( $settings ) ? $settings : array() );

		$demo = false;
		$is_editor = \WSP_Elementor_Product\Plugin::is_elementor_editor();
		if ( $is_editor ) {
			if ( ! function_exists( 'WC' ) || ! Luxury_Cart::ensure_cart() || WC()->cart->is_empty() || 'yes' === ( $settings['demo'] ?? '' ) ) {
				$demo = true;
			}
		}

		Luxury_Cart::render_cart_markup( $cfg, null, array(), $demo );
	}
}
