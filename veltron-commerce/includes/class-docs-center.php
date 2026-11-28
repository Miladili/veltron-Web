<?php
/**
 * Built-in Store Manager Guides & Interactive Documentation Center.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Docs_Center {

	const MENU_SLUG = 'wsp-docs';

	/**
	 * Register submenu.
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 82 );
	}

	/**
	 * Register submenu under Veltron Commerce Hub.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Module Guides & Documentation — Veltron Commerce', 'wsp-elementor-product' ),
			__( 'Docs & Guides', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Commercial user-facing guides for store owners and designers.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_module_guides(): array {
		$guides = array(
			'magic_wizard' => array(
				'title'        => __( 'Magic Industry Setup Wizard', 'wsp-elementor-product' ),
				'badge'        => __( '1-Click Store Setup', 'wsp-elementor-product' ),
				'summary'      => __( 'Configure cohesive color palettes, typography, card styles, filters, cart behavior, and single-product layouts tailored for Grocery/Supermarket, Restaurant/Cafe/Fast-Food, Perfume/Cologne, Jewelry/Luxury, or Modern General stores in seconds.', 'wsp-elementor-product' ),
				'widgets'      => array( 'wsp_full_product', 'aurashop_product_archive', 'aurashop_smart_filter', 'likadeo_luxury_cart' ),
				'shortcodes'   => array(),
				'steps'        => array(
					__( 'Open Overview & Setup → Magic Setup Wizard (`wsp-setup-wizard`).', 'wsp-elementor-product' ),
					__( 'Choose your Store Industry (Grocery, Restaurant/Cafe, Perfume/Cologne, Jewelry, or General).', 'wsp-elementor-product' ),
					__( 'Select or fine-tune the live Accent, Secondary, Surface, and Corner Radius tokens.', 'wsp-elementor-product' ),
					__( 'Click Apply Magic Configuration to sync Single Product, Showcase, Archive, Smart Filter, and Cart automatically.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'You can re-run the wizard anytime to switch themes or customize individual widgets afterward without losing products.', 'wsp-elementor-product' ),
			),
			'loop_builder' => array(
				'title'        => __( 'Elementor Loop Card & Carousel Builder', 'wsp-elementor-product' ),
				'badge'        => __( '8 Design Widgets', 'wsp-elementor-product' ),
				'summary'      => __( 'Design 100% custom product cards in Elementor using 7 modular Loop Card widgets (Image/Badges, Title, Price, Swatches, Quick Add-to-Cart + Stepper, Dynamic Meta/Custom Fields, Actions) and display them in any Grid, List, or Responsive Carousel using Loop Grid & Carousel Builder.', 'wsp-elementor-product' ),
				'widgets'      => array( 'wsp_loop_grid_carousel', 'wsp_loop_image', 'wsp_loop_title', 'wsp_loop_price', 'wsp_loop_swatches', 'wsp_loop_atc', 'wsp_loop_meta', 'wsp_loop_actions' ),
				'shortcodes'   => array(),
				'steps'        => array(
					__( 'Create a saved Elementor Template (Section / Container) and build your custom card layout using the "Veltron Commerce — Loop" widgets.', 'wsp-elementor-product' ),
					__( 'Drop "Loop Grid & Carousel Builder" on your Shop, Category, or Home page and pick your saved template (plus optional alternating template every N items).', 'wsp-elementor-product' ),
					__( 'Connect it to "Current Query / Filter" when paired with Smart Filter, or select Carousel mode with custom slides per breakpoint.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'All Loop Builder widgets are available out of the box with both Elementor Free and Elementor Pro.', 'wsp-elementor-product' ),
			),
			'template_takeover' => array(
				'title'        => __( 'Template & Page Takeover Engine', 'wsp-elementor-product' ),
				'badge'        => __( 'Core Engine', 'wsp-elementor-product' ),
				'summary'      => __( 'Universal storefront override engine enabling Elementor templates or built-in Veltron Commerce layouts on Single Product, Shop/Category Archives, Cart, and My Account — compatible with popular themes including WoodMart.', 'wsp-elementor-product' ),
				'widgets'      => array( 'Elementor Template ID / Built-in Layouts' ),
				'shortcodes'   => array(),
				'steps'        => array(
					__( 'Go to Overview & Setup → Template Takeover (`wsp-template-takeover`).', 'wsp-elementor-product' ),
					__( 'All 4 surfaces start OFF by default so existing live stores stay undisturbed until you enable them.', 'wsp-elementor-product' ),
					__( 'Switch any surface to Built-in Smart Layout or pick your custom Elementor Template / Page.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'If Cart still shows the default block cart, enable Cart Takeover or assign the Cart shortcode via Veltron Cart settings.', 'wsp-elementor-product' ),
			),
			'single_product' => array(
				'title'        => __( 'Single Product Studio (All-in-One + 14 Modular Widgets)', 'wsp-elementor-product' ),
				'badge'        => __( '15 Widgets', 'wsp-elementor-product' ),
				'summary'      => __( 'Full single-product builder (`wsp_full_product`) with industry presets (Grocery Fresh, Bistro Warm, Perfume Atelier, Bento, Editorial, Classic, Obsidian Luxe, Nordic Glass) plus 14 standalone modular Elementor widgets.', 'wsp-elementor-product' ),
				'widgets'      => array( 'wsp_full_product', 'wsp_gallery', 'wsp_add_to_cart', 'wsp_tabs', 'wsp_sticky_bar' ),
				'shortcodes'   => array(),
				'steps'        => array(
					__( 'Edit your Elementor Single Product template or turn on Template Takeover → Single Product.', 'wsp-elementor-product' ),
					__( 'Choose an industry preset or adjust colors, corner radius, swatches, and shipping bar in Dashboard & Modules.', 'wsp-elementor-product' ),
					__( 'Enable only the modular widgets you need under Dashboard & Modules to keep your Elementor panel clean.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'For crisp bottle/packaging photos, set Thumbnail Object-Fit to "Contain" or match aspect ratio (e.g. 4:5 for perfume bottles, 1:1 for groceries).', 'wsp-elementor-product' ),
			),
			'global_product_sync' => array(
				'title'        => __( 'Global Dashboard Design Sync & Modular Control', 'wsp-elementor-product' ),
				'badge'        => __( 'Global Tokens', 'wsp-elementor-product' ),
				'summary'      => __( 'Centralize your brand accent, secondary, surface, text, border radius, and module visibility from one Dashboard so every Elementor page, widget, and Magic Wizard theme stays visually consistent.', 'wsp-elementor-product' ),
				'widgets'      => array( 'All Veltron Commerce Widgets' ),
				'shortcodes'   => array(),
				'steps'        => array(
					__( 'Set your colors and radii in Dashboard & Modules (`wsp-product-design`) or apply a preset via Magic Setup Wizard.', 'wsp-elementor-product' ),
					__( 'Keep "Enforce Global Override" active to apply your Dashboard tokens across pre-saved Elementor widgets sitewide.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'Turn off "Enforce Global Override" if you prefer each Elementor page to use its own local widget colors.', 'wsp-elementor-product' ),
			),
			'smart_suite' => array(
				'title'        => __( 'Veltron Smart Filter, Archive & Multi-Industry Showcase', 'wsp-elementor-product' ),
				'badge'        => __( '3 Widgets + Custom Fields', 'wsp-elementor-product' ),
				'summary'      => __( 'AJAX faceted filter (`aurashop_smart_filter`) supporting Grocery, Restaurant, Perfume, and Jewelry specs plus unlimited custom taxonomies/meta fields, alongside Archive (`aurashop_product_archive`) and Showcase (`aurashop_product_showcase`).', 'wsp-elementor-product' ),
				'widgets'      => array( 'aurashop_smart_filter', 'aurashop_product_archive', 'aurashop_product_showcase' ),
				'shortcodes'   => array(),
				'steps'        => array(
					__( 'Open Storefront Builders → Smart Filter & Indexer (`wsp-smart-suite`).', 'wsp-elementor-product' ),
					__( 'Run "Rebuild Catalog Index" after importing or editing products so flavor, dietary tags, spice level, scent notes, volume, or custom specs appear instantly.', 'wsp-elementor-product' ),
					__( 'Add unlimited "Custom Meta Fields" inside Cards or "Custom Filter Groups" inside Smart Filter in Elementor whenever you need custom attributes.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'Enable the Simple Qty Stepper (`+ / -`) inside Archive/Showcase cards for rapid grocery or restaurant menu ordering.', 'wsp-elementor-product' ),
			),
			'luxury_showcase' => array(
				'title'        => __( 'Veltron Product Showcase (Grid & Carousel)', 'wsp-elementor-product' ),
				'badge'        => __( 'Widget + Shortcode', 'wsp-elementor-product' ),
				'summary'      => __( 'Multi-skin Grid & Carousel showcase featuring Studio, Maison, Arch, Cameo, Levitate 3D, Grocery, Bistro, and Perfume color moods, swatches, quick qty dock, and AJAX add-to-cart.', 'wsp-elementor-product' ),
				'widgets'      => array( 'likadeo_ultimate_products' ),
				'shortcodes'   => array( '[veltron_showcase limit="8" style="studio" mood="ivory" columns="4"]', '[veltron_products]', '[likadeo_showcase limit="8" style="studio" mood="ivory" columns="4"]', '[likadeo_products]' ),
				'steps'        => array(
					__( 'Configure global defaults in Storefront Builders → Product Showcase (`wsp-luxury-showcase`).', 'wsp-elementor-product' ),
					__( 'Use Elementor widget `likadeo_ultimate_products` or paste `[veltron_showcase]` (or legacy `[likadeo_showcase]`) into any page or block.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'Leave accent colors blank in Elementor if you want switching Presets or Industry Themes to update card colors automatically.', 'wsp-elementor-product' ),
			),
			'luxury_cart' => array(
				'title'        => __( 'Veltron Cart & Free-Shipping / Loyalty Banner', 'wsp-elementor-product' ),
				'badge'        => __( 'Widget + Shortcode', 'wsp-elementor-product' ),
				'summary'      => __( 'Responsive AJAX Cart replacement with tailored presets (Atelier, Minimal Pure, Obsidian VIP, Warm Sand, Grocery Market, Bistro Warm, Perfume Noir), automatic Shipping Zone detection, undo-remove toast, cross-sells, and Loyalty Points redemption.', 'wsp-elementor-product' ),
				'widgets'      => array( 'likadeo_luxury_cart' ),
				'shortcodes'   => array( '[veltron_cart preset="atelier"]', '[wsp_cart]', '[likadeo_cart preset="atelier"]', '[wsp_cart_loyalty_bar]' ),
				'steps'        => array(
					__( 'Open Storefront Builders → Smart Cart (`wsp-luxury-cart`) to select your preset and shipping threshold.', 'wsp-elementor-product' ),
					__( 'Assign the Cart page cleanly via Template Takeover → Cart Page or the Cart Page tool.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'Set Free Shipping Threshold to `0` to automatically read your active WooCommerce Shipping Zone minimum amount.', 'wsp-elementor-product' ),
			),
			'account_dashboard' => array(
				'title'        => __( 'Veltron Account Dashboard & Coupon Wallet', 'wsp-elementor-product' ),
				'badge'        => __( 'Widget + Shortcode', 'wsp-elementor-product' ),
				'summary'      => __( 'Upgrades WooCommerce My Account into a responsive VIP Hub with visual presets, Coupon Wallet, Gift Studio, Loyalty Portal, Wishlist counter, and Returns integration.', 'wsp-elementor-product' ),
				'widgets'      => array( 'likadeo_account_dashboard' ),
				'shortcodes'   => array( '[veltron_account preset="atelier"]', '[wsp_account_dashboard]', '[likadeo_dashboard preset="atelier"]' ),
				'steps'        => array(
					__( 'Configure defaults in Storefront Builders → Account Dashboard (`wsp-account-dashboard`).', 'wsp-elementor-product' ),
					__( 'Optionally enter your Returns Form Shortcode or customer support email.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'Leave the standard Login / Register toggle active so guest visitors can sign in smoothly.', 'wsp-elementor-product' ),
			),
			'loyalty_gift' => array(
				'title'        => __( 'Loyalty Points Engine, Alerts & Gift Wrapping', 'wsp-elementor-product' ),
				'badge'        => __( 'Retention Suite', 'wsp-elementor-product' ),
				'summary'      => __( 'Reward customers for purchases, reviews, referrals, and birthdays alongside category-aware Gift Boxes, Greeting Cards, Price Drop Alerts, and Back-in-Stock Waitlists.', 'wsp-elementor-product' ),
				'widgets'      => array( 'wsp_gift_wrap' ),
				'shortcodes'   => array( '[wsp_loyalty_account]', '[wsp_loyalty_dashboard_card]', '[wsp_cart_loyalty_bar]' ),
				'steps'        => array(
					__( 'Configure Earn/Redeem ratios, VIP Tiers, and notifications in Loyalty & Customer → Loyalty & Points (`wsp-loyalty-points`).', 'wsp-elementor-product' ),
					__( 'Manage Gift Boxes & Greeting Cards in Gift Wrapping & Cards (`wsp-gift-wrapping`), and Price Alerts + Waitlists in Price Alerts & Wishlist (`wsp-price-alerts`).', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'If My Account endpoints return 404 after activation, visit Settings → Permalinks and click Save Changes once.', 'wsp-elementor-product' ),
			),
			'conversion_growth' => array(
				'title'        => __( 'Checkout Studio, Field Builder, Order Bumps & Recovery', 'wsp-elementor-product' ),
				'badge'        => __( 'Commercial Growth Suite', 'wsp-elementor-product' ),
				'summary'      => __( 'Design a fast 2-step, 3-step, or 1-page split checkout with WoodMart/theme-safe full-width grid protection, custom Elementor checkout template compatibility, native Polylang multilingual fields/UI, visual Field Builder & Live Preview Studio, AJAX Order Bumps, Tiered Bulk & Category Pricing, FBT Bundles, multilingual Abandoned Cart Recovery with Admin Reports, Instant Search, and ROI Attribution.', 'wsp-elementor-product' ),
				'widgets'      => array( 'wsp_checkout_builder', 'wsp_live_search' ),
				'shortcodes'   => array( '[veltron_checkout layout="step_2_express"]', '[veltron_tiered_pricing]', '[veltron_fbt]', '[veltron_live_search]' ),
				'steps'        => array(
					__( 'Open Storefront Builders → Checkout & Order Bump (`wsp-checkout-bump`) to pick a visual preset, edit/reorder/add checkout fields with instant live preview, and enable one-click WooCommerce Checkout takeover.', 'wsp-elementor-product' ),
					__( 'Configure global or per-product Bulk Tiers & FBT Bundles in `wsp-bundles-pricing`, and monitor Automated Recovery & ROI in `wsp-abandoned-carts` and `wsp-roi-analytics`.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'Custom checkout fields automatically validate on submission, save safely with WooCommerce HPOS order metadata, and appear in Order Admin & Emails.', 'wsp-elementor-product' ),
			),
		);

		if ( current_user_can( 'manage_options' ) ) {
			$guides['diagnostics_security'] = array(
				'title'        => __( 'Live Security Audit & System Diagnostics', 'wsp-elementor-product' ),
				'badge'        => __( 'Admin Diagnostics', 'wsp-elementor-product' ),
				'summary'      => __( 'Runs runtime, security, SQL index, translation catalog, and environment checks inside `wp-admin` (`wsp-diagnostics`).', 'wsp-elementor-product' ),
				'widgets'      => array(),
				'shortcodes'   => array(),
				'steps'        => array(
					__( 'Visit Security & Self-Tests (`wsp-diagnostics`) after deployments or WooCommerce updates.', 'wsp-elementor-product' ),
					__( 'Export the sanitized JSON diagnostics report for environment verification.', 'wsp-elementor-product' ),
				),
				'troubleshoot' => __( 'All features, presets, and suites are active by default and updates are delivered via standard WordPress plugin package uploads.', 'wsp-elementor-product' ),
			);
		}

		return $guides;
	}

	/**
	 * Render built-in interactive Documentation & Module Guides screen.
	 */
	public static function render_admin_page(): void {
		$guides = self::get_module_guides();
		$active = isset( $_GET['guide'] ) ? sanitize_key( (string) wp_unslash( $_GET['guide'] ) ) : 'magic_wizard'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! array_key_exists( $active, $guides ) ) {
			$active = 'magic_wizard';
		}
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<div class="wsp-docs-layout">
				<aside class="wsp-docs-sidebar wsp-hub-card">
					<h3><?php esc_html_e( 'Module Guides', 'wsp-elementor-product' ); ?></h3>
					<nav class="wsp-docs-nav">
						<?php foreach ( $guides as $gkey => $gmeta ) : ?>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&guide=' . $gkey ) ); ?>"
								class="wsp-docs-link <?php echo $active === $gkey ? 'is-active' : ''; ?>">
								<span><?php echo esc_html( $gmeta['title'] ); ?></span>
								<small><?php echo esc_html( $gmeta['badge'] ); ?></small>
							</a>
						<?php endforeach; ?>
					</nav>
				</aside>

				<main class="wsp-docs-main">
					<?php $cur = $guides[ $active ]; ?>
					<section class="wsp-hub-card">
						<div class="wsp-hub-card-head">
							<div>
								<span class="wsp-dep-badge is-ok" style="margin-bottom:6px;"><?php echo esc_html( $cur['badge'] ); ?></span>
								<h2><?php echo esc_html( $cur['title'] ); ?></h2>
								<p><?php echo esc_html( $cur['summary'] ); ?></p>
							</div>
						</div>

						<div class="wsp-docs-section">
							<h3><?php esc_html_e( 'Step-by-Step Setup Checklist', 'wsp-elementor-product' ); ?></h3>
							<ol class="wsp-docs-steps">
								<?php foreach ( (array) $cur['steps'] as $step ) : ?>
									<li><?php echo esc_html( $step ); ?></li>
								<?php endforeach; ?>
							</ol>
						</div>

						<?php if ( ! empty( $cur['shortcodes'] ) ) : ?>
							<div class="wsp-docs-section">
								<h3><?php esc_html_e( 'Shortcodes (Click to Copy)', 'wsp-elementor-product' ); ?></h3>
								<div class="wsp-docs-code-list">
									<?php foreach ( (array) $cur['shortcodes'] as $sc ) : ?>
										<div class="wsp-docs-code-row">
											<code><?php echo esc_html( $sc ); ?></code>
											<button type="button" class="button button-small" data-wsp-copy="<?php echo esc_attr( $sc ); ?>">
												<?php esc_html_e( 'Copy', 'wsp-elementor-product' ); ?>
											</button>
										</div>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endif; ?>

						<?php if ( ! empty( $cur['widgets'] ) ) : ?>
							<div class="wsp-docs-section">
								<h3><?php esc_html_e( 'Elementor Widgets', 'wsp-elementor-product' ); ?></h3>
								<div class="wsp-docs-pills">
									<?php foreach ( (array) $cur['widgets'] as $w ) : ?>
										<code><?php echo esc_html( $w ); ?></code>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endif; ?>

						<div class="wsp-docs-tip">
							<strong><?php esc_html_e( 'Tip:', 'wsp-elementor-product' ); ?></strong>
							<span><?php echo esc_html( $cur['troubleshoot'] ); ?></span>
						</div>
					</section>
				</main>
			</div>
		</div>
		<?php
	}
}
