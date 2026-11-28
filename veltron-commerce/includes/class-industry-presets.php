<?php
/**
 * Cohesive Multi-Vertical Store Presets, Curated Palettes, Page Styles & WCAG Design System Tokens.
 *
 * Single source of truth for Jewelry/Luxury Atelier, Perfume/Cologne, Grocery/Supermarket,
 * Restaurant/Cafe, and Modern General stores across Single Product, Luxury Cart,
 * Product Showcase, Product Archive, Smart Filter, Checkout Studio, Growth Engine,
 * Elementor Loop Cards, Auth Studio, and Account Dashboard.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Industry_Presets {

	const OPTION_PROFILE = 'wsp_active_industry_profile';

	/**
	 * Return all curated store vertical definitions and cohesive multi-mood palettes.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_verticals(): array {
		return array(
			'jewelry_luxury'    => array(
				'id'               => 'jewelry_luxury',
				'icon'             => '💎',
				'title'            => __( 'Fine Jewelry, Watches & Luxury Atelier', 'wsp-elementor-product' ),
				'subtitle'         => __( 'Haute joaillerie pages, refined gold hairline frames, obsidian vaults, brushed gold & sapphire palettes, karat/stone facets & velvet gift box.', 'wsp-elementor-product' ),
				'accent'           => '#181715',
				'accent_hover'     => '#2E2B27',
				'secondary'        => '#C5A059',
				'surface'          => '#FAF8F5',
				'card_bg'          => '#FFFFFF',
				'text'             => '#181715',
				'muted'            => '#736E66',
				'border'           => '#EAE4D9',
				'badge_bg'         => '#FFFFFF',
				'badge_text'       => '#181715',
				'radius'           => 12,
				'page_style'       => 'jewelry_atelier',
				'single_preset'    => 'bento',
				'aspect_ratio'     => '1-1',
				'swatch_layout'    => 'stacked',
				'card_design'      => 'jewelry_crown',
				'showcase_style'   => 'aurum',
				'filter_design'    => 'design_1',
				'cart_preset'      => 'atelier_classic',
				'checkout_preset'  => 'likadeo_noir',
				'account_preset'   => 'atelier',
				'ls_style'         => 'studio',
				'ls_mood'          => 'ivory',
				'stepper'          => 'no',
				'domain_pills'     => 'yes',
				'blend_white_bg'   => 'yes',
				'gift_wrap'        => 'yes',
				'columns'          => 4,
				'variants'         => array(
					'atelier_likadeo'  => array(
						'label'           => __( 'Atelier Noir & Champagne Gold', 'wsp-elementor-product' ),
						'accent'          => '#181715',
						'accent_hover'    => '#2E2B27',
						'secondary'       => '#C5A059',
						'surface'         => '#FAF8F5',
						'card_bg'         => '#FFFFFF',
						'text'            => '#181715',
						'muted'           => '#736E66',
						'border'          => '#EAE4D9',
						'single_preset'   => 'bento',
						'cart_preset'     => 'atelier_classic',
						'checkout_preset' => 'likadeo_noir',
						'account_preset'  => 'atelier',
						'showcase_style'  => 'aurum',
					),
					'atelier_gold'     => array(
						'label'           => __( 'Brushed 18K Gold & Espresso Ivory', 'wsp-elementor-product' ),
						'accent'          => '#241E18',
						'accent_hover'    => '#3A3027',
						'secondary'       => '#C5A059',
						'surface'         => '#FAF8F5',
						'card_bg'         => '#FFFFFF',
						'text'            => '#181715',
						'muted'           => '#70675C',
						'border'          => '#E9E1D4',
						'single_preset'   => 'bento',
						'cart_preset'     => 'warm_sand',
						'checkout_preset' => 'atelier_gold',
						'account_preset'  => 'atelier',
						'showcase_style'  => 'aurum',
					),
					'cartier_crimson'  => array(
						'label'           => __( 'Maison Heritage Crimson & Gold', 'wsp-elementor-product' ),
						'accent'          => '#5B1422',
						'accent_hover'    => '#420D17',
						'secondary'       => '#C5A059',
						'surface'         => '#FBF8F3',
						'card_bg'         => '#FFFFFF',
						'text'            => '#1E1416',
						'muted'           => '#705A5E',
						'border'          => '#EADFD7',
						'single_preset'   => 'editorial',
						'cart_preset'     => 'atelier_classic',
						'checkout_preset' => 'rose_champagne',
						'account_preset'  => 'rose_pearl',
						'showcase_style'  => 'editorial',
					),
					'royal_emerald'    => array(
						'label'           => __( 'Royal Emerald & Satin Gold', 'wsp-elementor-product' ),
						'accent'          => '#0D3B2E',
						'accent_hover'    => '#08291F',
						'secondary'       => '#C8A464',
						'surface'         => '#F6FAF8',
						'card_bg'         => '#FFFFFF',
						'text'            => '#10241D',
						'muted'           => '#536B62',
						'border'          => '#D5E5DC',
						'single_preset'   => 'bento',
						'cart_preset'     => 'atelier_classic',
						'checkout_preset' => 'royal_emerald',
						'account_preset'  => 'emerald_gold',
						'showcase_style'  => 'aurum',
					),
					'tiffany_celadon'  => array(
						'label'           => __( 'Maison Celadon & Platinum', 'wsp-elementor-product' ),
						'accent'          => '#0D7377',
						'accent_hover'    => '#0A595C',
						'secondary'       => '#8E9AAF',
						'surface'         => '#F4FAFA',
						'card_bg'         => '#FFFFFF',
						'text'            => '#0F172A',
						'muted'           => '#5B6B73',
						'border'          => '#D3ECEC',
						'single_preset'   => 'nordic_glass',
						'cart_preset'     => 'aurora_glass',
						'checkout_preset' => 'nordic_clean',
						'account_preset'  => 'editorial',
						'showcase_style'  => 'pearl',
					),
					'imperial_sapphire' => array(
						'label'           => __( 'Imperial Sapphire & Rose Gold', 'wsp-elementor-product' ),
						'accent'          => '#14213D',
						'accent_hover'    => '#0D172B',
						'secondary'       => '#C48B71',
						'surface'         => '#F6F8FC',
						'card_bg'         => '#FFFFFF',
						'text'            => '#111827',
						'muted'           => '#5C667A',
						'border'          => '#DCE3F0',
						'single_preset'   => 'bento',
						'cart_preset'     => 'minimal_pure',
						'checkout_preset' => 'likadeo_noir',
						'account_preset'  => 'atelier',
						'showcase_style'  => 'pearl',
					),
					'obsidian_diamond' => array(
						'label'           => __( 'Obsidian Diamond Vault (Dark Luxury)', 'wsp-elementor-product' ),
						'accent'          => '#D4AF37',
						'accent_hover'    => '#E2C35D',
						'secondary'       => '#E5C585',
						'surface'         => '#0D0D10',
						'card_bg'         => '#16161B',
						'text'            => '#F5F2EB',
						'muted'           => '#A69F92',
						'border'          => '#2C2720',
						'is_dark'         => true,
						'single_preset'   => 'obsidian_luxe',
						'card_design'     => 'obsidian_atelier',
						'cart_preset'     => 'obsidian_vip',
						'checkout_preset' => 'likadeo_noir',
						'account_preset'  => 'obsidian',
						'showcase_style'  => 'noir',
					),
					'rose_blush'       => array(
						'label'           => __( 'Parisian Rose Gold & Silk Pearl', 'wsp-elementor-product' ),
						'accent'          => '#3B1E2B',
						'accent_hover'    => '#29131D',
						'secondary'       => '#C28379',
						'surface'         => '#FDF7F7',
						'card_bg'         => '#FFFFFF',
						'text'            => '#23131A',
						'muted'           => '#785D68',
						'border'          => '#EEDCE0',
						'single_preset'   => 'editorial',
						'cart_preset'     => 'atelier_classic',
						'checkout_preset' => 'rose_champagne',
						'account_preset'  => 'rose_pearl',
						'showcase_style'  => 'pearl',
					),
				),
			),
			'perfume_atelier'   => array(
				'id'               => 'perfume_atelier',
				'icon'             => '🌸',
				'title'            => __( 'Perfume, Cologne & Fragrance Boutique', 'wsp-elementor-product' ),
				'subtitle'         => __( 'Parisian ivory & champagne gold aesthetic, portrait 4:5 flacon cards, concentration & scent-note pills, and gift box integration.', 'wsp-elementor-product' ),
				'accent'           => '#1c1917',
				'accent_hover'     => '#3f3a36',
				'secondary'        => '#c59b5f',
				'surface'          => '#faf7f2',
				'card_bg'          => '#ffffff',
				'text'             => '#1c1917',
				'muted'            => '#6d645b',
				'border'           => '#e9dfd0',
				'badge_bg'         => '#1c1917',
				'badge_text'       => '#f6e7cb',
				'radius'           => 12,
				'page_style'       => 'perfume_salon',
				'single_preset'    => 'perfume_atelier',
				'aspect_ratio'     => '4-5',
				'swatch_layout'    => 'stacked',
				'card_design'      => 'perfume_atelier',
				'showcase_style'   => 'perfume_atelier',
				'filter_design'    => 'design_5',
				'cart_preset'      => 'perfume_noir',
				'checkout_preset'  => 'rose_champagne',
				'account_preset'   => 'rose_pearl',
				'ls_style'         => 'arch',
				'ls_mood'          => 'perfume',
				'stepper'          => 'no',
				'domain_pills'     => 'yes',
				'blend_white_bg'   => 'yes',
				'gift_wrap'        => 'yes',
				'columns'          => 4,
				'variants'         => array(
					'parisian_ivory' => array(
						'label'        => __( 'Parisian Ivory & Champagne Gold', 'wsp-elementor-product' ),
						'accent'       => '#1c1917',
						'accent_hover' => '#3f3a36',
						'secondary'    => '#c59b5f',
						'surface'      => '#faf7f2',
						'card_bg'      => '#ffffff',
						'text'         => '#1c1917',
						'muted'        => '#6d645b',
						'border'       => '#e9dfd0',
					),
					'oud_obsidian'   => array(
						'label'         => __( 'Midnight Oud & Smoked Amber (Dark)', 'wsp-elementor-product' ),
						'accent'        => '#d4af37',
						'accent_hover'  => '#e5c458',
						'secondary'     => '#c59b5f',
						'surface'       => '#110f0d',
						'card_bg'       => '#1a1714',
						'text'          => '#f6f1e9',
						'muted'         => '#a89d8e',
						'border'        => '#2f2922',
						'is_dark'       => true,
						'single_preset' => 'obsidian_luxe',
						'card_design'   => 'obsidian_atelier',
						'cart_preset'   => 'obsidian_vip',
					),
					'blossom_rose'   => array(
						'label'        => __( 'Botanical Rose & Musk', 'wsp-elementor-product' ),
						'accent'       => '#881337',
						'accent_hover' => '#6b0f2b',
						'secondary'    => '#be8a60',
						'surface'      => '#fdf6f7',
						'card_bg'      => '#ffffff',
						'text'         => '#271419',
						'muted'        => '#785a63',
						'border'       => '#f3d9df',
					),
				),
			),
			'grocery_fresh'     => array(
				'id'               => 'grocery_fresh',
				'icon'             => '🛒',
				'title'            => __( 'Grocery, Supermarket & Organic Market', 'wsp-elementor-product' ),
				'subtitle'         => __( 'Crisp fresh greens, fast +/- quantity steppers, unit/weight & dietary pills, and high-visibility offers.', 'wsp-elementor-product' ),
				'accent'           => '#15803d',
				'accent_hover'     => '#166534',
				'secondary'        => '#f59e0b',
				'surface'          => '#f0fdf4',
				'card_bg'          => '#ffffff',
				'text'             => '#14261c',
				'muted'            => '#4b6355',
				'border'           => '#dcfce7',
				'badge_bg'         => '#dc2626',
				'badge_text'       => '#ffffff',
				'radius'           => 14,
				'page_style'       => 'grocery_express',
				'single_preset'    => 'grocery_fresh',
				'aspect_ratio'     => '1-1',
				'swatch_layout'    => 'compact_grid',
				'card_design'      => 'grocery_fresh',
				'showcase_style'   => 'grocery_fresh',
				'filter_design'    => 'design_4',
				'cart_preset'      => 'grocery_market',
				'checkout_preset'  => 'royal_emerald',
				'account_preset'   => 'emerald_gold',
				'ls_style'         => 'studio',
				'ls_mood'          => 'grocery',
				'stepper'          => 'yes',
				'domain_pills'     => 'yes',
				'blend_white_bg'   => 'yes',
				'gift_wrap'        => 'no',
				'columns'          => 4,
				'variants'         => array(
					'fresh_herb'   => array(
						'label'        => __( 'Fresh Organic Green', 'wsp-elementor-product' ),
						'accent'       => '#15803d',
						'accent_hover' => '#166534',
						'secondary'    => '#f59e0b',
						'surface'      => '#f0fdf4',
						'card_bg'      => '#ffffff',
						'text'         => '#14261c',
						'muted'        => '#4b6355',
						'border'       => '#dcfce7',
					),
					'hyper_azure'  => array(
						'label'        => __( 'Hypermarket Fresh Teal', 'wsp-elementor-product' ),
						'accent'       => '#0d9488',
						'accent_hover' => '#0f766e',
						'secondary'    => '#fb923c',
						'surface'      => '#f0fdfa',
						'card_bg'      => '#ffffff',
						'text'         => '#132a27',
						'muted'        => '#476863',
						'border'       => '#ccfbf1',
					),
					'harvest_warm' => array(
						'label'        => __( 'Artisan Farm Harvest', 'wsp-elementor-product' ),
						'accent'       => '#3f6212',
						'accent_hover' => '#365314',
						'secondary'    => '#d97706',
						'surface'      => '#fefce8',
						'card_bg'      => '#ffffff',
						'text'         => '#242714',
						'muted'        => '#5f6343',
						'border'       => '#fef08a',
					),
				),
			),
			'restaurant_bistro' => array(
				'id'               => 'restaurant_bistro',
				'icon'             => '🍽️',
				'title'            => __( 'Restaurant, Cafe, Bakery & Fast-Food', 'wsp-elementor-product' ),
				'subtitle'         => __( 'Appetizing warm bistro palette, menu row/card layouts, prep-time/spice/calorie pills, and fast cart ordering.', 'wsp-elementor-product' ),
				'accent'           => '#c2410c',
				'accent_hover'     => '#9a3412',
				'secondary'        => '#d97706',
				'surface'          => '#fffaf5',
				'card_bg'          => '#ffffff',
				'text'             => '#231710',
				'muted'            => '#785e4d',
				'border'           => '#fed7aa',
				'badge_bg'         => '#b91c1c',
				'badge_text'       => '#ffffff',
				'radius'           => 16,
				'page_style'       => 'bistro_menu',
				'single_preset'    => 'bistro_warm',
				'aspect_ratio'     => '4-3',
				'swatch_layout'    => 'compact_grid',
				'card_design'      => 'restaurant_bistro',
				'showcase_style'   => 'restaurant_bistro',
				'filter_design'    => 'design_6',
				'cart_preset'      => 'bistro_warm',
				'checkout_preset'  => 'atelier_gold',
				'account_preset'   => 'atelier',
				'ls_style'         => 'maison',
				'ls_mood'          => 'bistro',
				'stepper'          => 'yes',
				'domain_pills'     => 'yes',
				'blend_white_bg'   => 'no',
				'gift_wrap'        => 'no',
				'columns'          => 3,
				'variants'         => array(
					'chef_terracotta' => array(
						'label'        => __( 'Warm Bistro & Flame', 'wsp-elementor-product' ),
						'accent'       => '#c2410c',
						'accent_hover' => '#9a3412',
						'secondary'    => '#d97706',
						'surface'      => '#fffaf5',
						'card_bg'      => '#ffffff',
						'text'         => '#231710',
						'muted'        => '#785e4d',
						'border'       => '#fed7aa',
					),
					'espresso_roast'  => array(
						'label'        => __( 'Specialty Coffee & Bakery', 'wsp-elementor-product' ),
						'accent'       => '#78350f',
						'accent_hover' => '#451a03',
						'secondary'    => '#b45309',
						'surface'      => '#fdf8f3',
						'card_bg'      => '#ffffff',
						'text'         => '#241812',
						'muted'        => '#755c4e',
						'border'       => '#ecdcc9',
					),
					'street_burger'   => array(
						'label'        => __( 'Urban Fast-Food Crimson', 'wsp-elementor-product' ),
						'accent'       => '#dc2626',
						'accent_hover' => '#b91c1c',
						'secondary'    => '#f59e0b',
						'surface'      => '#fff8f6',
						'card_bg'      => '#ffffff',
						'text'         => '#1f1615',
						'muted'        => '#6f5956',
						'border'       => '#fecaca',
					),
				),
			),
			'modern_general'    => array(
				'id'               => 'modern_general',
				'icon'             => '🛍️',
				'title'            => __( 'Modern General, Fashion & Lifestyle Store', 'wsp-elementor-product' ),
				'subtitle'         => __( 'Clean Nordic/Editorial balance, crisp high-contrast buttons, flexible swatches & clean cart experience.', 'wsp-elementor-product' ),
				'accent'           => '#18181b',
				'accent_hover'     => '#3f3f46',
				'secondary'        => '#8a6d3b',
				'surface'          => '#f8fafc',
				'card_bg'          => '#ffffff',
				'text'             => '#0f172a',
				'muted'            => '#64748b',
				'border'           => '#e2e8f0',
				'badge_bg'         => '#18181b',
				'badge_text'       => '#ffffff',
				'radius'           => 14,
				'page_style'       => 'modern_editorial_store',
				'single_preset'    => 'nordic_glass',
				'aspect_ratio'     => '1-1',
				'swatch_layout'    => 'compact_grid',
				'card_design'      => 'modern_editorial',
				'showcase_style'   => 'pearl',
				'filter_design'    => 'design_2',
				'cart_preset'      => 'minimal_pure',
				'checkout_preset'  => 'nordic_clean',
				'account_preset'   => 'editorial',
				'ls_style'         => 'maison',
				'ls_mood'          => 'stone',
				'stepper'          => 'no',
				'domain_pills'     => 'no',
				'blend_white_bg'   => 'yes',
				'gift_wrap'        => 'yes',
				'columns'          => 4,
				'variants'         => array(
					'nordic_slate'   => array(
						'label'        => __( 'Nordic Frost & Charcoal', 'wsp-elementor-product' ),
						'accent'       => '#18181b',
						'accent_hover' => '#3f3f46',
						'secondary'    => '#8a6d3b',
						'surface'      => '#f8fafc',
						'card_bg'      => '#ffffff',
						'text'         => '#0f172a',
						'muted'        => '#64748b',
						'border'       => '#e2e8f0',
					),
					'editorial_sand' => array(
						'label'        => __( 'Warm Sand & Bronze Minimal', 'wsp-elementor-product' ),
						'accent'       => '#292524',
						'accent_hover' => '#44403c',
						'secondary'    => '#a87d4f',
						'surface'      => '#faf8f5',
						'card_bg'      => '#ffffff',
						'text'         => '#1c1917',
						'muted'        => '#78716c',
						'border'       => '#e7e5e4',
					),
					'midnight_studio' => array(
						'label'         => __( 'Midnight Concept Studio (Dark)', 'wsp-elementor-product' ),
						'accent'        => '#e2e8f0',
						'accent_hover'  => '#ffffff',
						'secondary'     => '#c59b5f',
						'surface'       => '#0b0f17',
						'card_bg'       => '#131926',
						'text'          => '#f1f5f9',
						'muted'         => '#94a3b8',
						'border'        => '#242e42',
						'is_dark'       => true,
						'single_preset' => 'obsidian_luxe',
						'card_design'   => 'obsidian_atelier',
						'cart_preset'   => 'obsidian_vip',
					),
				),
			),
			'lighter_vape'      => array(
				'id'               => 'lighter_vape',
				'icon'             => '🔥',
				'title'            => __( 'Lighters, Vape Pods & Collector Gear', 'wsp-elementor-product' ),
				'subtitle'         => __( 'Smoked gunmetal & brushed brass aesthetic, obsidian/slate palettes, battery mAh / coil ohm / puff / nicotine / flame spec pills, fast +/- cart & gift wrapping.', 'wsp-elementor-product' ),
				'accent'           => '#1e1d1b',
				'accent_hover'     => '#33302c',
				'secondary'        => '#c97b2e',
				'surface'          => '#f6f5f2',
				'card_bg'          => '#ffffff',
				'text'             => '#18181b',
				'muted'            => '#64625d',
				'border'           => '#e4e1db',
				'badge_bg'         => '#b45309',
				'badge_text'       => '#ffffff',
				'radius'           => 12,
				'page_style'       => 'vape_pod_studio',
				'single_preset'    => 'bento',
				'aspect_ratio'     => '1-1',
				'swatch_layout'    => 'stacked',
				'card_design'      => 'modern_editorial',
				'showcase_style'   => 'noir',
				'filter_design'    => 'design_1',
				'cart_preset'      => 'minimal_pure',
				'checkout_preset'  => 'likadeo_noir',
				'account_preset'   => 'atelier',
				'ls_style'         => 'atelier',
				'ls_mood'          => 'stone',
				'stepper'          => 'yes',
				'domain_pills'     => 'yes',
				'blend_white_bg'   => 'yes',
				'gift_wrap'        => 'yes',
				'columns'          => 4,
				'variants'         => array(
					'smoked_brass'   => array(
						'label'         => __( 'Gunmetal Slate & Brushed Brass', 'wsp-elementor-product' ),
						'accent'        => '#1e1d1b',
						'accent_hover'  => '#33302c',
						'secondary'     => '#c97b2e',
						'surface'       => '#f6f5f2',
						'card_bg'       => '#ffffff',
						'text'          => '#18181b',
						'muted'         => '#64625d',
						'border'        => '#e4e1db',
					),
					'ember_obsidian' => array(
						'label'         => __( 'Obsidian Lounge & Ember Gold (Dark)', 'wsp-elementor-product' ),
						'accent'        => '#f59e0b',
						'accent_hover'  => '#fbbf24',
						'secondary'     => '#d97706',
						'surface'       => '#0f1014',
						'card_bg'       => '#171920',
						'text'          => '#f4f4f5',
						'muted'         => '#a1a1aa',
						'border'        => '#2b2e38',
						'is_dark'       => true,
						'single_preset' => 'obsidian_luxe',
						'card_design'   => 'obsidian_atelier',
						'cart_preset'   => 'obsidian_vip',
					),
					'vapor_cobalt'   => array(
						'label'         => __( 'Arctic Slate & Electric Cobalt', 'wsp-elementor-product' ),
						'accent'        => '#1e293b',
						'accent_hover'  => '#0f172a',
						'secondary'     => '#0284c7',
						'surface'       => '#f4f7fb',
						'card_bg'       => '#ffffff',
						'text'          => '#0f172a',
						'muted'         => '#64748b',
						'border'        => '#dce5f0',
					),
					'zippo_chrome'   => array(
						'label'         => __( 'Brushed Titanium & Satin Chrome', 'wsp-elementor-product' ),
						'accent'        => '#27272a',
						'accent_hover'  => '#3f3f46',
						'secondary'     => '#a16207',
						'surface'       => '#f4f4f5',
						'card_bg'       => '#ffffff',
						'text'          => '#18181b',
						'muted'         => '#71717a',
						'border'        => '#e4e4e7',
					),
				),
			),
		);
	}

	/**
	 * Ready-made Elementor page layout architectures tailored to store verticals.
	 * Especially curated for Fine Jewelry & Luxury storefronts.
	 *
	 * @param string $vertical_id Optional filter by vertical ID (empty = all).
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_page_style_presets( string $vertical_id = '' ): array {
		$all = array(
			'jewelry_atelier'      => array(
				'id'              => 'jewelry_atelier',
				'verticals'       => array( 'jewelry_luxury' ),
				'badge'           => __( 'Signature Jewelry', 'wsp-elementor-product' ),
				'title'           => __( 'Maison Haute Joaillerie (Parisian Atelier)', 'wsp-elementor-product' ),
				'desc'            => __( 'Editorial gallery hero, 4-pillar hallmark trust strip (18K purity, velvet gift box, insured express), curated showcase slider, luxury sidebar filter & double-frame Crown cards.', 'wsp-elementor-product' ),
				'card_design'     => 'jewelry_crown',
				'showcase_style'  => 'aurum',
				'filter_design'   => 'design_1',
				'single_preset'   => 'bento',
				'cart_preset'     => 'atelier_classic',
				'checkout_preset' => 'likadeo_noir',
				'account_preset'  => 'atelier',
				'loop_preset'     => 'jewelry_crown',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'jewelry_noir_vault'   => array(
				'id'              => 'jewelry_noir_vault',
				'verticals'       => array( 'jewelry_luxury' ),
				'badge'           => __( 'High-Contrast Luxury', 'wsp-elementor-product' ),
				'title'           => __( 'Noir Diamond Vault (Dark Obsidian & Gold)', 'wsp-elementor-product' ),
				'desc'            => __( 'Dramatic dark-velvet gallery header with champagne gold accents, floating filter card, spotlight obsidian cards, dark showcase & VIP obsidian checkout.', 'wsp-elementor-product' ),
				'card_design'     => 'obsidian_atelier',
				'showcase_style'  => 'noir',
				'filter_design'   => 'design_3',
				'single_preset'   => 'obsidian_luxe',
				'cart_preset'     => 'obsidian_vip',
				'checkout_preset' => 'likadeo_noir',
				'account_preset'  => 'obsidian',
				'loop_preset'     => 'obsidian_vault',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
				'prefers_dark'    => true,
			),
			'jewelry_editorial'    => array(
				'id'              => 'jewelry_editorial',
				'verticals'       => array( 'jewelry_luxury' ),
				'badge'           => __( 'Magazine Boutique', 'wsp-elementor-product' ),
				'title'           => __( 'Parisian Editorial Boutique (Wide 3-Col Gallery)', 'wsp-elementor-product' ),
				'desc'            => __( 'Full-width luxury catalog with top pill-bar filter + slide-out drawer, generous 3-column Chic Boutique gallery cards, and editorial typography.', 'wsp-elementor-product' ),
				'card_design'     => 'chic_boutique',
				'showcase_style'  => 'editorial',
				'filter_design'   => 'design_2',
				'single_preset'   => 'editorial',
				'cart_preset'     => 'warm_sand',
				'checkout_preset' => 'atelier_gold',
				'account_preset'  => 'editorial',
				'loop_preset'     => 'chic_boutique',
				'columns'         => 3,
				'has_sidebar'     => false,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'jewelry_modern_pure'  => array(
				'id'              => 'jewelry_modern_pure',
				'verticals'       => array( 'jewelry_luxury' ),
				'badge'           => __( 'Contemporary Minimal', 'wsp-elementor-product' ),
				'title'           => __( 'Swiss Minimal & Glass Showcase', 'wsp-elementor-product' ),
				'desc'            => __( 'Ultra-clean architectural whitespace, frosted glass filter bar, modern floating-CTA glass cards, and crisp Scandinavian proportions.', 'wsp-elementor-product' ),
				'card_design'     => 'glass_modern',
				'showcase_style'  => 'pearl',
				'filter_design'   => 'design_3',
				'single_preset'   => 'nordic_glass',
				'cart_preset'     => 'minimal_pure',
				'checkout_preset' => 'nordic_clean',
				'account_preset'  => 'editorial',
				'loop_preset'     => 'simple_minimal',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => false,
				'has_trust_strip' => true,
			),
			'perfume_salon'        => array(
				'id'              => 'perfume_salon',
				'verticals'       => array( 'perfume_atelier' ),
				'badge'           => __( 'Haute Parfumerie', 'wsp-elementor-product' ),
				'title'           => __( 'Parisian Fragrance Salon (4:5 Flacon Grid)', 'wsp-elementor-product' ),
				'desc'            => __( 'Curated scent-note header, olfactive accord filter drawer, 4:5 portrait flacon cards, and luxury gift presentation.', 'wsp-elementor-product' ),
				'card_design'     => 'perfume_atelier',
				'showcase_style'  => 'perfume_atelier',
				'filter_design'   => 'design_5',
				'single_preset'   => 'perfume_atelier',
				'cart_preset'     => 'perfume_noir',
				'checkout_preset' => 'rose_champagne',
				'account_preset'  => 'rose_pearl',
				'loop_preset'     => 'chic_boutique',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'perfume_oud'          => array(
				'id'              => 'perfume_oud',
				'verticals'       => array( 'perfume_atelier' ),
				'badge'           => __( 'Midnight Extrait', 'wsp-elementor-product' ),
				'title'           => __( 'Oud & Amber Reserve (Dark Atelier)', 'wsp-elementor-product' ),
				'desc'            => __( 'Rich obsidian backdrop with warm gold highlights, dark showcase, and portrait extrait gallery.', 'wsp-elementor-product' ),
				'card_design'     => 'obsidian_atelier',
				'showcase_style'  => 'noir',
				'filter_design'   => 'design_3',
				'single_preset'   => 'obsidian_luxe',
				'cart_preset'     => 'obsidian_vip',
				'checkout_preset' => 'likadeo_noir',
				'account_preset'  => 'obsidian',
				'loop_preset'     => 'obsidian_vault',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
				'prefers_dark'    => true,
			),
			'grocery_express'      => array(
				'id'              => 'grocery_express',
				'verticals'       => array( 'grocery_fresh' ),
				'badge'           => __( 'Fast Market', 'wsp-elementor-product' ),
				'title'           => __( 'Fresh Market Express (Pill Filter + Quick +/-)', 'wsp-elementor-product' ),
				'desc'            => __( 'Top dietary & freshness filter pills, compact trust promises, instant +/- stepper cards, and fast 2-step cart.', 'wsp-elementor-product' ),
				'card_design'     => 'grocery_fresh',
				'showcase_style'  => 'grocery_fresh',
				'filter_design'   => 'design_4',
				'single_preset'   => 'grocery_fresh',
				'cart_preset'     => 'grocery_market',
				'checkout_preset' => 'royal_emerald',
				'account_preset'  => 'emerald_gold',
				'loop_preset'     => 'simple_minimal',
				'columns'         => 4,
				'has_sidebar'     => false,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'grocery_organic'      => array(
				'id'              => 'grocery_organic',
				'verticals'       => array( 'grocery_fresh' ),
				'badge'           => __( 'Catalog Bazaar', 'wsp-elementor-product' ),
				'title'           => __( 'Artisan Market Sidebar + Daily Picks', 'wsp-elementor-product' ),
				'desc'            => __( 'Dedicated left/right filter sidebar alongside crisp organic product cards and featured daily harvest slider.', 'wsp-elementor-product' ),
				'card_design'     => 'grocery_fresh',
				'showcase_style'  => 'grocery_fresh',
				'filter_design'   => 'design_1',
				'single_preset'   => 'grocery_fresh',
				'cart_preset'     => 'grocery_market',
				'checkout_preset' => 'royal_emerald',
				'account_preset'  => 'emerald_gold',
				'loop_preset'     => 'simple_minimal',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'bistro_menu'          => array(
				'id'              => 'bistro_menu',
				'verticals'       => array( 'restaurant_bistro' ),
				'badge'           => __( 'Digital Menu', 'wsp-elementor-product' ),
				'title'           => __( 'Bistro Digital Menu & Horizontal Dish Rows', 'wsp-elementor-product' ),
				'desc'            => __( 'Menu category tabs, prep-time/calorie tags, horizontal delivery-style dish rows, and fast order notes.', 'wsp-elementor-product' ),
				'card_design'     => 'menu_row',
				'showcase_style'  => 'restaurant_bistro',
				'filter_design'   => 'design_5',
				'single_preset'   => 'bistro_warm',
				'cart_preset'     => 'bistro_warm',
				'checkout_preset' => 'atelier_gold',
				'account_preset'  => 'atelier',
				'loop_preset'     => 'simple_minimal',
				'columns'         => 2,
				'has_sidebar'     => false,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'bistro_gallery'       => array(
				'id'              => 'bistro_gallery',
				'verticals'       => array( 'restaurant_bistro' ),
				'badge'           => __( 'Visual Menu', 'wsp-elementor-product' ),
				'title'           => __( 'Appetizing Photo Grid & Chef Specials', 'wsp-elementor-product' ),
				'desc'            => __( 'Warm 3-column food & pastry photo cards, featured chef carousel, and instant cart ordering.', 'wsp-elementor-product' ),
				'card_design'     => 'restaurant_bistro',
				'showcase_style'  => 'restaurant_bistro',
				'filter_design'   => 'design_6',
				'single_preset'   => 'bistro_warm',
				'cart_preset'     => 'bistro_warm',
				'checkout_preset' => 'atelier_gold',
				'account_preset'  => 'atelier',
				'loop_preset'     => 'chic_boutique',
				'columns'         => 3,
				'has_sidebar'     => false,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'modern_editorial_store' => array(
				'id'              => 'modern_editorial_store',
				'verticals'       => array( 'modern_general' ),
				'badge'           => __( 'Editorial Store', 'wsp-elementor-product' ),
				'title'           => __( 'Modern Editorial Boutique (Sidebar + Framed Cards)', 'wsp-elementor-product' ),
				'desc'            => __( 'Balanced boutique header, pill filter drawer, crisp editorial product grid, and clean Nord-inspired checkout.', 'wsp-elementor-product' ),
				'card_design'     => 'modern_editorial',
				'showcase_style'  => 'pearl',
				'filter_design'   => 'design_2',
				'single_preset'   => 'nordic_glass',
				'cart_preset'     => 'minimal_pure',
				'checkout_preset' => 'nordic_clean',
				'account_preset'  => 'editorial',
				'loop_preset'     => 'chic_boutique',
				'columns'         => 4,
				'has_sidebar'     => false,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'modern_glass_store'   => array(
				'id'              => 'modern_glass_store',
				'verticals'       => array( 'modern_general' ),
				'badge'           => __( 'Ultra-Modern', 'wsp-elementor-product' ),
				'title'           => __( 'Concept Glass Store (Floating Filter + Glass Cards)', 'wsp-elementor-product' ),
				'desc'            => __( 'Frosted glass sidebar, modern glass product cards with floating action dock, and prism showcase.', 'wsp-elementor-product' ),
				'card_design'     => 'glass_modern',
				'showcase_style'  => 'prism',
				'filter_design'   => 'design_3',
				'single_preset'   => 'nordic_glass',
				'cart_preset'     => 'aurora_glass',
				'checkout_preset' => 'nordic_clean',
				'account_preset'  => 'editorial',
				'loop_preset'     => 'simple_minimal',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'vape_pod_studio'      => array(
				'id'              => 'vape_pod_studio',
				'verticals'       => array( 'lighter_vape' ),
				'badge'           => __( 'Vape & Pod Tech', 'wsp-elementor-product' ),
				'title'           => __( 'Pod, Coil & Lighter Tech Store (Spec Filter + Quick +/-)', 'wsp-elementor-product' ),
				'desc'            => __( 'Sidebar filter for battery mAh, coil ohm, puff count, nicotine & flame type, editorial cards with live spec pills & fast +/- quantity.', 'wsp-elementor-product' ),
				'card_design'     => 'modern_editorial',
				'showcase_style'  => 'noir',
				'filter_design'   => 'design_1',
				'single_preset'   => 'bento',
				'cart_preset'     => 'minimal_pure',
				'checkout_preset' => 'likadeo_noir',
				'account_preset'  => 'atelier',
				'loop_preset'     => 'chic_boutique',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
			),
			'lighter_collector_vault' => array(
				'id'              => 'lighter_collector_vault',
				'verticals'       => array( 'lighter_vape' ),
				'badge'           => __( 'Collector Lounge (Dark)', 'wsp-elementor-product' ),
				'title'           => __( 'Collector Lighters & Dark Lounge (Obsidian & Ember)', 'wsp-elementor-product' ),
				'desc'            => __( 'Smoked obsidian gallery header with warm brass highlights, spotlight cards, flame/fuel spec badges & gift box engraving support.', 'wsp-elementor-product' ),
				'card_design'     => 'obsidian_atelier',
				'showcase_style'  => 'noir',
				'filter_design'   => 'design_3',
				'single_preset'   => 'obsidian_luxe',
				'cart_preset'     => 'obsidian_vip',
				'checkout_preset' => 'obsidian_vip',
				'account_preset'  => 'obsidian',
				'loop_preset'     => 'obsidian_vault',
				'columns'         => 4,
				'has_sidebar'     => true,
				'has_showcase'    => true,
				'has_trust_strip' => true,
				'prefers_dark'    => true,
			),
		);

		if ( '' === $vertical_id ) {
			return $all;
		}
		return array_filter(
			$all,
			static function ( $item ) use ( $vertical_id ) {
				return in_array( $vertical_id, (array) ( $item['verticals'] ?? array() ), true );
			}
		);
	}

	/**
	 * Resolve a specific page style preset safely.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_page_style( string $style_id, string $fallback_vertical = 'jewelry_luxury' ): array {
		$all = self::get_page_style_presets();
		if ( isset( $all[ $style_id ] ) ) {
			return $all[ $style_id ];
		}
		$v = self::get_vertical( $fallback_vertical );
		$def_id = (string) ( $v['page_style'] ?? 'jewelry_atelier' );
		return $all[ $def_id ] ?? reset( $all );
	}

	/**
	 * Ready-made Product Card design presets spanning Simple, Chic, High-Luxury, Modern, Dark & Vertical cards.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_card_design_presets(): array {
		return array(
			'likadeo_minimal'   => array(
				'id'       => 'likadeo_minimal',
				'tier'     => __( 'Simple & Clean', 'wsp-elementor-product' ),
				'title'    => __( 'Atelier Minimal (Simple Boutique)', 'wsp-elementor-product' ),
				'desc'     => __( 'Clean museum padding, minimal hairline frame, compact price + icon CTA.', 'wsp-elementor-product' ),
				'hover'    => 'subtle_border',
				'cta'      => 'solid_accent',
				'badge'    => 'pill',
				'stage'    => 'pure_white',
			),
			'chic_boutique'     => array(
				'id'       => 'chic_boutique',
				'tier'     => __( 'Chic & Parisian', 'wsp-elementor-product' ),
				'title'    => __( 'Chic Parisian Boutique (Floating Quick-Buy)', 'wsp-elementor-product' ),
				'desc'     => __( 'Refined warm shadows, centered editorial rhythm, frosted bottom Quick-Buy pill on hover.', 'wsp-elementor-product' ),
				'hover'    => 'lift_gold',
				'cta'      => 'pill_glass',
				'badge'    => 'minimal_outline',
				'stage'    => 'pure_white',
			),
			'jewelry_crown'     => array(
				'id'       => 'jewelry_crown',
				'tier'     => __( 'High-Luxury Crown', 'wsp-elementor-product' ),
				'title'    => __( 'High Jewelry Crown (Fine Gold Frame)', 'wsp-elementor-product' ),
				'desc'     => __( 'Refined gold museum hairline frame, optional Ref./SKU line, karat/material pills, delicate sheen & couture CTA.', 'wsp-elementor-product' ),
				'hover'    => 'glint_sweep',
				'cta'      => 'gold_foil',
				'badge'    => 'minimal_outline',
				'stage'    => 'pure_white',
			),
			'obsidian_atelier'  => array(
				'id'       => 'obsidian_atelier',
				'tier'     => __( 'Dark Luxury Vault', 'wsp-elementor-product' ),
				'title'    => __( 'Obsidian Diamond Vault (Velvet Dark & Gold)', 'wsp-elementor-product' ),
				'desc'     => __( 'Deep obsidian card surface, spotlight photo backdrop, champagne gold borders & luminous ivory pricing.', 'wsp-elementor-product' ),
				'hover'    => 'lift_gold',
				'cta'      => 'gold_foil',
				'badge'    => 'gold_crest',
				'stage'    => 'obsidian_spotlight',
			),
			'glass_modern'      => array(
				'id'       => 'glass_modern',
				'tier'     => __( 'Ultra-Modern', 'wsp-elementor-product' ),
				'title'    => __( 'Modern Frosted Glass (Sleek & Interactive)', 'wsp-elementor-product' ),
				'desc'     => __( 'Translucent glass shell, crisp micro-borders, floating action bar & sleek contemporary proportions.', 'wsp-elementor-product' ),
				'hover'    => 'elevate_shadow',
				'cta'      => 'pill_glass',
				'badge'    => 'pill',
				'stage'    => 'alabaster',
			),
			'modern_editorial'  => array(
				'id'       => 'modern_editorial',
				'tier'     => __( 'Architectural', 'wsp-elementor-product' ),
				'title'    => __( 'Modern Prestige Editorial (Full-Bleed Footer)', 'wsp-elementor-product' ),
				'desc'     => __( 'Architectural full-bleed photo frame with star rating pill and persistent bottom purchase bar.', 'wsp-elementor-product' ),
				'hover'    => 'elevate_shadow',
				'cta'      => 'solid_accent',
				'badge'    => 'sharp_ribbon',
				'stage'    => 'pure_white',
			),
			'perfume_atelier'   => array(
				'id'       => 'perfume_atelier',
				'tier'     => __( 'Fragrance Atelier', 'wsp-elementor-product' ),
				'title'    => __( 'Perfume Atelier (Flacon 4:5 + Scent Pills)', 'wsp-elementor-product' ),
				'desc'     => __( 'Tailored for luxury bottles with olfactive accord tags and concentration badges.', 'wsp-elementor-product' ),
				'hover'    => 'lift_gold',
				'cta'      => 'outline_hairline',
				'badge'    => 'minimal_outline',
				'stage'    => 'ivory',
			),
			'grocery_fresh'     => array(
				'id'       => 'grocery_fresh',
				'tier'     => __( 'Supermarket & Fresh', 'wsp-elementor-product' ),
				'title'    => __( 'Fresh Market (Instant +/- Quantity Stepper)', 'wsp-elementor-product' ),
				'desc'     => __( 'Crisp fresh frame with unit weight/dietary pills and direct +/- stepper button.', 'wsp-elementor-product' ),
				'hover'    => 'subtle_border',
				'cta'      => 'solid_accent',
				'badge'    => 'pill',
				'stage'    => 'pure_white',
			),
			'restaurant_bistro' => array(
				'id'       => 'restaurant_bistro',
				'tier'     => __( 'Restaurant Grid', 'wsp-elementor-product' ),
				'title'    => __( 'Bistro & Cafe Photo Card', 'wsp-elementor-product' ),
				'desc'     => __( 'Warm inviting border, dish description preview, prep-time/spice pills & Order Now button.', 'wsp-elementor-product' ),
				'hover'    => 'elevate_shadow',
				'cta'      => 'solid_accent',
				'badge'    => 'pill',
				'stage'    => 'pure_white',
			),
			'menu_row'          => array(
				'id'       => 'menu_row',
				'tier'     => __( 'Digital Menu Row', 'wsp-elementor-product' ),
				'title'    => __( 'Bistro Digital Menu Row (Horizontal)', 'wsp-elementor-product' ),
				'desc'     => __( 'Compact 2-column horizontal menu card ideal for food ordering apps & cafes.', 'wsp-elementor-product' ),
				'hover'    => 'subtle_border',
				'cta'      => 'solid_accent',
				'badge'    => 'pill',
				'stage'    => 'pure_white',
			),
		);
	}

	/**
	 * Ready-made luxury & vertical-specific page design styles for each of the 5 built storefront pages.
	 * Every style carries its complete matching color palette so selecting a style automatically harmonizes
	 * all colors across sections, buttons, cards, badges & typography.
	 *
	 * @param string $surface Optional filter: `shop_archive` | `single_product` | `cart` | `checkout` | `my_account` (empty = all grouped).
	 * @return array<string, mixed>
	 */
	public static function get_surface_page_styles( string $surface = '' ): array {
		$all = array(
			'shop_archive'   => array(
				'jewelry_atelier'       => array(
					'id'             => 'jewelry_atelier',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Haute Joaillerie', 'wsp-elementor-product' ),
					'title'          => __( 'Maison Haute Joaillerie (Ivory & 18K Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Atelier editorial header, 4-pillar hallmark trust strip, Aurum showcase, Crown double-hairline cards & champagne gold filter.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'card_design'    => 'jewelry_crown',
					'filter_design'  => 'design_1',
					'showcase_style' => 'aurum',
					'columns'        => 4,
					'has_sidebar'    => true,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#1C1917',
						'accent_hover' => '#3A342F',
						'secondary'    => '#B8965A',
						'surface'      => '#FAF8F4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#1C1917',
						'muted'        => '#6E6459',
						'border'       => '#EAE2D3',
						'radius'       => 14,
					),
				),
				'jewelry_noir_vault'    => array(
					'id'             => 'jewelry_noir_vault',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Diamond Vault (Dark)', 'wsp-elementor-product' ),
					'title'          => __( 'Obsidian Diamond Vault (Noir Velvet & 24K Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Velvet obsidian dark backdrop, luminous ivory typography, 24K gold double frames & floating dark glass filter.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'card_design'    => 'obsidian_atelier',
					'filter_design'  => 'design_3',
					'showcase_style' => 'noir',
					'columns'        => 4,
					'has_sidebar'    => true,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'prefers_dark'   => true,
					'palette'        => array(
						'accent'       => '#D4AF37',
						'accent_hover' => '#E8C967',
						'secondary'    => '#E8D499',
						'surface'      => '#0D0D10',
						'card_bg'      => '#16161B',
						'text'         => '#F5F1E8',
						'muted'        => '#A69D8D',
						'border'       => '#2A2721',
						'radius'       => 16,
						'is_dark'      => true,
					),
				),
				'jewelry_royal_emerald' => array(
					'id'             => 'jewelry_royal_emerald',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Royal Heritage', 'wsp-elementor-product' ),
					'title'          => __( 'Royal Emerald Salon (Emerald & Satin Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Deep imperial emerald accents paired with warm satin gold borders, 3-column Chic Boutique cards & crisp gallery spacing.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'card_design'    => 'chic_boutique',
					'filter_design'  => 'design_1',
					'showcase_style' => 'chic_boutique',
					'columns'        => 3,
					'has_sidebar'    => true,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#0E4D3A',
						'accent_hover' => '#093829',
						'secondary'    => '#C8A464',
						'surface'      => '#F4FAF7',
						'card_bg'      => '#FFFFFF',
						'text'         => '#11221C',
						'muted'        => '#526B61',
						'border'       => '#D7EAE1',
						'radius'       => 14,
					),
				),
				'jewelry_editorial'     => array(
					'id'             => 'jewelry_editorial',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Parisian Boutique', 'wsp-elementor-product' ),
					'title'          => __( 'Parisian Rose & Pearl Gallery (3-Col Wide)', 'wsp-elementor-product' ),
					'desc'           => __( 'Full-width magazine catalog, horizontal pill-bar filter + slide drawer & wide 3-column Parisian Boutique cards.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'card_design'    => 'chic_boutique',
					'filter_design'  => 'design_2',
					'showcase_style' => 'editorial',
					'columns'        => 3,
					'has_sidebar'    => false,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#3B1E2B',
						'accent_hover' => '#542B3D',
						'secondary'    => '#C28379',
						'surface'      => '#FDF7F7',
						'card_bg'      => '#FFFFFF',
						'text'         => '#27171D',
						'muted'        => '#785E67',
						'border'       => '#EFE0E2',
						'radius'       => 16,
					),
				),
				'jewelry_modern_pure'   => array(
					'id'             => 'jewelry_modern_pure',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Swiss Minimal', 'wsp-elementor-product' ),
					'title'          => __( 'Swiss Frost & Celadon Glass', 'wsp-elementor-product' ),
					'desc'           => __( 'Translucent glass filter, frosted Glass Modern cards & cool architectural proportions.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'card_design'    => 'glass_modern',
					'filter_design'  => 'design_3',
					'showcase_style' => 'glass_modern',
					'columns'        => 4,
					'has_sidebar'    => true,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#0E3B3E',
						'accent_hover' => '#092B2E',
						'secondary'    => '#6EB9B1',
						'surface'      => '#F4FAFA',
						'card_bg'      => '#FFFFFF',
						'text'         => '#102426',
						'muted'        => '#557275',
						'border'       => '#D6ECEB',
						'radius'       => 18,
					),
				),
				'grocery_express'       => array(
					'id'             => 'grocery_express',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Supermarket', 'wsp-elementor-product' ),
					'title'          => __( 'Fresh Market Express (Green & Instant +/-)', 'wsp-elementor-product' ),
					'desc'           => __( 'Vibrant fresh market palette, horizontal dietary filter pills & direct +/- cart quantity cards.', 'wsp-elementor-product' ),
					'vertical'       => 'grocery_fresh',
					'card_design'    => 'grocery_fresh',
					'filter_design'  => 'design_4',
					'showcase_style' => 'grocery_fresh',
					'columns'        => 4,
					'has_sidebar'    => false,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#15803D',
						'accent_hover' => '#166534',
						'secondary'    => '#F59E0B',
						'surface'      => '#F0FDF4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#14261C',
						'muted'        => '#4B6355',
						'border'       => '#DCFCE7',
						'radius'       => 14,
					),
				),
				'bistro_menu'           => array(
					'id'             => 'bistro_menu',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Bistro & Cafe', 'wsp-elementor-product' ),
					'title'          => __( 'Gourmet Bistro Menu (Terracotta & Warm Amber)', 'wsp-elementor-product' ),
					'desc'           => __( 'Appetizing bistro tones, menu row/card grid & quick dish ordering.', 'wsp-elementor-product' ),
					'vertical'       => 'restaurant_bistro',
					'card_design'    => 'restaurant_bistro',
					'filter_design'  => 'design_5',
					'showcase_style' => 'restaurant_bistro',
					'columns'        => 3,
					'has_sidebar'    => false,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#C2410C',
						'accent_hover' => '#9A3412',
						'secondary'    => '#D97706',
						'surface'      => '#FFFAF5',
						'card_bg'      => '#FFFFFF',
						'text'         => '#231710',
						'muted'        => '#785E4D',
						'border'       => '#FED7AA',
						'radius'       => 16,
					),
				),
				'vape_pod_studio'       => array(
					'id'             => 'vape_pod_studio',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Lighters & Vape', 'wsp-elementor-product' ),
					'title'          => __( 'Smoked Slate & Brass (Pod & Lighter Tech)', 'wsp-elementor-product' ),
					'desc'           => __( 'Gunmetal slate palette with brushed brass accents, battery/ohm/puff/flame filter pills & instant +/- pod/liquid ordering.', 'wsp-elementor-product' ),
					'vertical'       => 'lighter_vape',
					'card_design'    => 'modern_editorial',
					'filter_design'  => 'design_1',
					'showcase_style' => 'noir',
					'columns'        => 4,
					'has_sidebar'    => true,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#1E1D1B',
						'accent_hover' => '#33302C',
						'secondary'    => '#C97B2E',
						'surface'      => '#F6F5F2',
						'card_bg'      => '#FFFFFF',
						'text'         => '#18181B',
						'muted'        => '#64625D',
						'border'       => '#E4E1DB',
						'radius'       => 12,
					),
				),
				'lighter_collector_vault' => array(
					'id'             => 'lighter_collector_vault',
					'surface'        => 'shop_archive',
					'badge'          => __( 'Collector Lounge (Dark)', 'wsp-elementor-product' ),
					'title'          => __( 'Obsidian Lounge & Ember Gold (Dark Edition)', 'wsp-elementor-product' ),
					'desc'           => __( 'Dark smoked obsidian lounge with warm ember amber accents, spotlight cards & flame/fuel spec badges.', 'wsp-elementor-product' ),
					'vertical'       => 'lighter_vape',
					'card_design'    => 'obsidian_atelier',
					'filter_design'  => 'design_3',
					'showcase_style' => 'noir',
					'columns'        => 4,
					'has_sidebar'    => true,
					'has_showcase'   => true,
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#F59E0B',
						'accent_hover' => '#FBBF24',
						'secondary'    => '#D97706',
						'surface'      => '#0F1014',
						'card_bg'      => '#171920',
						'text'         => '#F4F4F5',
						'muted'        => '#A1A1AA',
						'border'       => '#2B2E38',
						'radius'       => 12,
						'is_dark'      => true,
					),
				),
			),
			'single_product' => array(
				'sp_maison_atelier'  => array(
					'id'             => 'sp_maison_atelier',
					'surface'        => 'single_product',
					'badge'          => __( 'Luxury Atelier', 'wsp-elementor-product' ),
					'title'          => __( 'Maison Atelier Studio (Ivory & 18K Champagne Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Sticky Bento gallery with champagne ivory backdrop, 18K hallmark trust bar, gift-box presentation & Aurum complementary sets.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'single_preset'  => 'bento',
					'showcase_style' => 'aurum',
					'aspect_ratio'   => '1-1',
					'swatch_layout'  => 'stacked',
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#1C1917',
						'accent_hover' => '#3A342F',
						'secondary'    => '#B8965A',
						'surface'      => '#FAF8F4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#1C1917',
						'muted'        => '#6E6459',
						'border'       => '#EAE2D3',
						'radius'       => 16,
					),
				),
				'sp_obsidian_vault'  => array(
					'id'             => 'sp_obsidian_vault',
					'surface'        => 'single_product',
					'badge'          => __( 'Dark Vault Luxury', 'wsp-elementor-product' ),
					'title'          => __( 'Obsidian Diamond Vault (Velvet Dark & 24K Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Dramatic dark-velvet gallery stage, 24K brushed gold CTA, luminous ivory typography & Noir curated pairing showcase.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'single_preset'  => 'obsidian_luxe',
					'showcase_style' => 'noir',
					'aspect_ratio'   => '1-1',
					'swatch_layout'  => 'stacked',
					'has_trust_strip'=> true,
					'prefers_dark'   => true,
					'palette'        => array(
						'accent'       => '#D4AF37',
						'accent_hover' => '#E5C484',
						'secondary'    => '#E8D499',
						'surface'      => '#12100E',
						'card_bg'      => '#1B1815',
						'text'         => '#F3EDE4',
						'muted'        => '#B6AB9D',
						'border'       => '#382F22',
						'radius'       => 16,
						'is_dark'      => true,
					),
				),
				'sp_royal_heritage'  => array(
					'id'             => 'sp_royal_heritage',
					'surface'        => 'single_product',
					'badge'          => __( 'Royal Heritage', 'wsp-elementor-product' ),
					'title'          => __( 'Heritage Crimson & Gold Editorial (Maison Classic)', 'wsp-elementor-product' ),
					'desc'           => __( 'Architectural crimson-and-gold maison presentation, editorial gallery framing, certificate highlights & Jewelry Crown pairings.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'single_preset'  => 'editorial',
					'showcase_style' => 'jewelry_crown',
					'aspect_ratio'   => '4-5',
					'swatch_layout'  => 'stacked',
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#7A1228',
						'accent_hover' => '#5C0B1C',
						'secondary'    => '#C9A463',
						'surface'      => '#FDF9F6',
						'card_bg'      => '#FFFFFF',
						'text'         => '#231417',
						'muted'        => '#6E5A5E',
						'border'       => '#EEDFE2',
						'radius'       => 12,
					),
				),
				'sp_emerald_salon'   => array(
					'id'             => 'sp_emerald_salon',
					'surface'        => 'single_product',
					'badge'          => __( 'Emerald Couture', 'wsp-elementor-product' ),
					'title'          => __( 'Royal Emerald & Satin Gold Salon', 'wsp-elementor-product' ),
					'desc'           => __( 'Imperial emerald tones with warm satin gold accents, refined Bento purchase deck & Parisian showcase.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'single_preset'  => 'bento',
					'showcase_style' => 'chic_boutique',
					'aspect_ratio'   => '1-1',
					'swatch_layout'  => 'stacked',
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#0E4D3A',
						'accent_hover' => '#093829',
						'secondary'    => '#C8A464',
						'surface'      => '#F4FAF7',
						'card_bg'      => '#FFFFFF',
						'text'         => '#11221C',
						'muted'        => '#526B61',
						'border'       => '#D7EAE1',
						'radius'       => 14,
					),
				),
				'sp_nordic_glass'    => array(
					'id'             => 'sp_nordic_glass',
					'surface'        => 'single_product',
					'badge'          => __( 'Swiss Frost', 'wsp-elementor-product' ),
					'title'          => __( 'Imperial Sapphire & Nordic Glass', 'wsp-elementor-product' ),
					'desc'           => __( 'Translucent frosted cards, sapphire precision accents & Swiss-watch-inspired gallery geometry.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'single_preset'  => 'nordic_glass',
					'showcase_style' => 'glass_modern',
					'aspect_ratio'   => '1-1',
					'swatch_layout'  => 'compact_grid',
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#11224D',
						'accent_hover' => '#0B1636',
						'secondary'    => '#C59B5F',
						'surface'      => '#F7F9FD',
						'card_bg'      => '#FFFFFF',
						'text'         => '#0F1A36',
						'muted'        => '#59688A',
						'border'       => '#DCE4F4',
						'radius'       => 18,
					),
				),
				'sp_grocery_fresh'   => array(
					'id'             => 'sp_grocery_fresh',
					'surface'        => 'single_product',
					'badge'          => __( 'Fresh Market', 'wsp-elementor-product' ),
					'title'          => __( 'Fresh Supermarket & Organic Market', 'wsp-elementor-product' ),
					'desc'           => __( 'Crisp green market surface, nutritional/weight highlights, fast quantity selector & fresh pairing carousel.', 'wsp-elementor-product' ),
					'vertical'       => 'grocery_fresh',
					'single_preset'  => 'grocery_fresh',
					'showcase_style' => 'grocery_fresh',
					'aspect_ratio'   => '1-1',
					'swatch_layout'  => 'compact_grid',
					'has_trust_strip'=> false,
					'palette'        => array(
						'accent'       => '#15803D',
						'accent_hover' => '#166534',
						'secondary'    => '#F59E0B',
						'surface'      => '#F0FDF4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#14261C',
						'muted'        => '#4B6355',
						'border'       => '#DCFCE7',
						'radius'       => 14,
					),
				),
			),
			'cart'           => array(
				'cart_maison_concierge' => array(
					'id'             => 'cart_maison_concierge',
					'surface'        => 'cart',
					'badge'          => __( 'Concierge Bag', 'wsp-elementor-product' ),
					'title'          => __( 'Maison Gold Concierge Bag (Ivory & 18K Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Warm atelier ivory bag, complimentary luxury gift-wrap toggle, insured-shipping guarantees & Aurum suite pairings.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'cart_preset'    => 'atelier_classic',
					'cart_layout'    => 'single_page',
					'showcase_style' => 'aurum',
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#1C1917',
						'accent_hover' => '#3A342F',
						'secondary'    => '#B8965A',
						'surface'      => '#FAF8F4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#1C1917',
						'muted'        => '#6E6459',
						'border'       => '#EAE2D3',
						'radius'       => 16,
					),
				),
				'cart_obsidian_private' => array(
					'id'             => 'cart_obsidian_private',
					'surface'        => 'cart',
					'badge'          => __( 'Private Vault (Dark)', 'wsp-elementor-product' ),
					'title'          => __( 'Obsidian Private Vault Bag (Dark Velvet & Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Full-page obsidian velvet backdrop, 24K brushed gold checkout buttons, glowing step pills & Noir vault pairings.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'cart_preset'    => 'obsidian_vip',
					'cart_layout'    => 'single_page',
					'showcase_style' => 'noir',
					'has_trust_strip'=> true,
					'prefers_dark'   => true,
					'palette'        => array(
						'accent'       => '#D4AF37',
						'accent_hover' => '#E8C967',
						'secondary'    => '#E8D499',
						'surface'      => '#0D0D10',
						'card_bg'      => '#16161B',
						'text'         => '#F5F1E8',
						'muted'        => '#A69D8D',
						'border'       => '#2D271E',
						'radius'       => 16,
						'is_dark'      => true,
					),
				),
				'cart_parisian_silk'    => array(
					'id'             => 'cart_parisian_silk',
					'surface'        => 'cart',
					'badge'          => __( 'Parisian Silk', 'wsp-elementor-product' ),
					'title'          => __( 'Parisian Silk & Rose Gold Guided Bag', 'wsp-elementor-product' ),
					'desc'           => __( 'Warm champagne rose & bronze tones, 4-step concierge guidance, gift note chips & Parisian Boutique pairings.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'cart_preset'    => 'warm_sand',
					'cart_layout'    => 'multistep',
					'showcase_style' => 'chic_boutique',
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#3B1E2B',
						'accent_hover' => '#542B3D',
						'secondary'    => '#C28379',
						'surface'      => '#FDF7F7',
						'card_bg'      => '#FFFFFF',
						'text'         => '#27171D',
						'muted'        => '#785E67',
						'border'       => '#EFE0E2',
						'radius'       => 18,
					),
				),
				'cart_emerald_royal'    => array(
					'id'             => 'cart_emerald_royal',
					'surface'        => 'cart',
					'badge'          => __( 'Royal Emerald', 'wsp-elementor-product' ),
					'title'          => __( 'Royal Emerald & Satin Gold Bag', 'wsp-elementor-product' ),
					'desc'           => __( 'Regal deep emerald primary buttons, satin gold accents, soft mint-cream cards & Glass Modern pairings.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'cart_preset'    => 'aurora_glass',
					'cart_layout'    => 'single_page',
					'showcase_style' => 'glass_modern',
					'has_trust_strip'=> true,
					'palette'        => array(
						'accent'       => '#0E4D3A',
						'accent_hover' => '#093829',
						'secondary'    => '#C8A464',
						'surface'      => '#F4FAF7',
						'card_bg'      => '#FFFFFF',
						'text'         => '#11221C',
						'muted'        => '#526B61',
						'border'       => '#D7EAE1',
						'radius'       => 16,
					),
				),
				'cart_grocery_fresh'    => array(
					'id'             => 'cart_grocery_fresh',
					'surface'        => 'cart',
					'badge'          => __( 'Express Market', 'wsp-elementor-product' ),
					'title'          => __( 'Fresh Market Express Bag (1-Page Fast)', 'wsp-elementor-product' ),
					'desc'           => __( 'Single-view high-speed supermarket basket with crisp green accents and impulse add-on pairings.', 'wsp-elementor-product' ),
					'vertical'       => 'grocery_fresh',
					'cart_preset'    => 'grocery_market',
					'cart_layout'    => 'single_page',
					'showcase_style' => 'grocery_fresh',
					'has_trust_strip'=> false,
					'palette'        => array(
						'accent'       => '#15803D',
						'accent_hover' => '#166534',
						'secondary'    => '#F59E0B',
						'surface'      => '#F0FDF4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#14261C',
						'muted'        => '#4B6355',
						'border'       => '#DCFCE7',
						'radius'       => 14,
					),
				),
			),
			'checkout'       => array(
				'co_maison_gold'     => array(
					'id'              => 'co_maison_gold',
					'surface'         => 'checkout',
					'badge'           => __( 'Maison Express', 'wsp-elementor-product' ),
					'title'           => __( 'Maison Gold 2-Step Express Checkout', 'wsp-elementor-product' ),
					'desc'            => __( 'Champagne gold & noir concierge checkout with insured-delivery banner, sticky glass summary & frictionless 2-step flow.', 'wsp-elementor-product' ),
					'vertical'        => 'jewelry_luxury',
					'checkout_preset' => 'likadeo_noir',
					'checkout_layout' => 'step_2_express',
					'has_trust_strip' => true,
					'palette'         => array(
						'accent'       => '#1C1917',
						'accent_hover' => '#3A342F',
						'secondary'    => '#B8965A',
						'surface'      => '#FAF8F4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#1C1917',
						'muted'        => '#6E6459',
						'border'       => '#EAE2D3',
						'radius'       => 14,
					),
				),
				'co_obsidian_vip'    => array(
					'id'              => 'co_obsidian_vip',
					'surface'         => 'checkout',
					'badge'           => __( 'Private Vault (Dark)', 'wsp-elementor-product' ),
					'title'           => __( 'Obsidian Noir & 24K Gold Private Checkout', 'wsp-elementor-product' ),
					'desc'            => __( 'Deep midnight obsidian surface, champagne-gold progress pills, dark VIP order summary & 3-step guided luxury security.', 'wsp-elementor-product' ),
					'vertical'        => 'jewelry_luxury',
					'checkout_preset' => 'obsidian_vip',
					'checkout_layout' => 'step_3_luxury',
					'has_trust_strip' => true,
					'prefers_dark'    => true,
					'palette'         => array(
						'accent'       => '#E2B76B',
						'accent_hover' => '#ECC886',
						'secondary'    => '#D4AF37',
						'surface'      => '#0B1120',
						'card_bg'      => '#151E32',
						'text'         => '#F8FAFC',
						'muted'        => '#94A3B8',
						'border'       => '#29354D',
						'radius'       => 14,
						'is_dark'      => true,
					),
				),
				'co_royal_emerald'   => array(
					'id'              => 'co_royal_emerald',
					'surface'         => 'checkout',
					'badge'           => __( 'Emerald Concierge', 'wsp-elementor-product' ),
					'title'           => __( 'Royal Emerald & Gold Private Desk', 'wsp-elementor-product' ),
					'desc'            => __( 'Imperial emerald buttons paired with champagne-gold hairline dividers and calm mint-ivory order review.', 'wsp-elementor-product' ),
					'vertical'        => 'jewelry_luxury',
					'checkout_preset' => 'royal_emerald',
					'checkout_layout' => 'step_2_express',
					'has_trust_strip' => true,
					'palette'         => array(
						'accent'       => '#047857',
						'accent_hover' => '#065F46',
						'secondary'    => '#B8965A',
						'surface'      => '#F3FAF6',
						'card_bg'      => '#FFFFFF',
						'text'         => '#0F1F18',
						'muted'        => '#4B6358',
						'border'       => '#C6E7D7',
						'radius'       => 14,
					),
				),
				'co_rose_champagne'  => array(
					'id'              => 'co_rose_champagne',
					'surface'         => 'checkout',
					'badge'           => __( 'Parisian Split', 'wsp-elementor-product' ),
					'title'           => __( 'Rose Champagne Boutique 1-Page Split', 'wsp-elementor-product' ),
					'desc'            => __( 'Refined rose-champagne & gold accents in a unified 1-page split checkout for swift luxury conversions.', 'wsp-elementor-product' ),
					'vertical'        => 'jewelry_luxury',
					'checkout_preset' => 'rose_champagne',
					'checkout_layout' => 'modern_split',
					'has_trust_strip' => true,
					'palette'         => array(
						'accent'       => '#B4536A',
						'accent_hover' => '#953D52',
						'secondary'    => '#C59B5F',
						'surface'      => '#FDF7F8',
						'card_bg'      => '#FFFFFF',
						'text'         => '#27171B',
						'muted'        => '#735860',
						'border'       => '#F0D5DC',
						'radius'       => 16,
					),
				),
				'co_nordic_glass'    => array(
					'id'              => 'co_nordic_glass',
					'surface'         => 'checkout',
					'badge'           => __( 'Modern Teal', 'wsp-elementor-product' ),
					'title'           => __( 'Nordic Glass & Teal Express', 'wsp-elementor-product' ),
					'desc'            => __( 'Crisp Scandinavian teal & pure white glass summary cards.', 'wsp-elementor-product' ),
					'vertical'        => 'modern_general',
					'checkout_preset' => 'nordic_glass',
					'checkout_layout' => 'step_2_express',
					'has_trust_strip' => false,
					'palette'         => array(
						'accent'       => '#0F766E',
						'accent_hover' => '#115E59',
						'secondary'    => '#115E59',
						'surface'      => '#F0F9F8',
						'card_bg'      => '#FFFFFF',
						'text'         => '#0F172A',
						'muted'        => '#475569',
						'border'       => '#CBE5E2',
						'radius'       => 14,
					),
				),
			),
			'my_account'     => array(
				'acc_maison_lounge'     => array(
					'id'             => 'acc_maison_lounge',
					'surface'        => 'my_account',
					'badge'          => __( 'Private Lounge', 'wsp-elementor-product' ),
					'title'          => __( 'Maison Private Client Lounge (Ivory & 18K Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Warm ivory client lounge with brushed 18K gold KPI tiles, VIP concierge banner, voucher wallet & loyalty tier progress.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'account_preset' => 'atelier',
					'palette'        => array(
						'accent'       => '#1C1917',
						'accent_hover' => '#3A342F',
						'secondary'    => '#B8965A',
						'surface'      => '#FAF8F4',
						'card_bg'      => '#FFFFFF',
						'text'         => '#1C1917',
						'muted'        => '#6E6459',
						'border'       => '#EAE2D3',
						'radius'       => 16,
					),
				),
				'acc_obsidian_vip'      => array(
					'id'             => 'acc_obsidian_vip',
					'surface'        => 'my_account',
					'badge'          => __( 'Diamond VIP (Dark)', 'wsp-elementor-product' ),
					'title'          => __( 'Obsidian Diamond VIP Lounge (Velvet Dark & 24K Gold)', 'wsp-elementor-product' ),
					'desc'           => __( 'Full dark obsidian account portal, golden VIP badges, glowing glass KPI cards & 24K champagne gold accents.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'account_preset' => 'obsidian',
					'prefers_dark'   => true,
					'palette'        => array(
						'accent'       => '#D4AF37',
						'accent_hover' => '#E8C967',
						'secondary'    => '#E8D499',
						'surface'      => '#0D0D10',
						'card_bg'      => '#16161B',
						'text'         => '#F5F1E8',
						'muted'        => '#A69D8D',
						'border'       => '#2C261D',
						'radius'       => 16,
						'is_dark'      => true,
					),
				),
				'acc_emerald_salon'     => array(
					'id'             => 'acc_emerald_salon',
					'surface'        => 'my_account',
					'badge'          => __( 'Emerald Heritage', 'wsp-elementor-product' ),
					'title'          => __( 'Royal Emerald & Gold Lounge', 'wsp-elementor-product' ),
					'desc'           => __( 'Deep forest-emerald VIP header with satin gold borders, frosted metric tiles & clean cream-mint body cards.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'account_preset' => 'emerald_gold',
					'palette'        => array(
						'accent'       => '#132A22',
						'accent_hover' => '#1D4234',
						'secondary'    => '#C9A24B',
						'surface'      => '#F7FAF8',
						'card_bg'      => '#FFFFFF',
						'text'         => '#132A22',
						'muted'        => '#526B61',
						'border'       => '#D7E5DD',
						'radius'       => 16,
					),
				),
				'acc_rose_pearl'        => array(
					'id'             => 'acc_rose_pearl',
					'surface'        => 'my_account',
					'badge'          => __( 'Parisian Pearl', 'wsp-elementor-product' ),
					'title'          => __( 'Champagne Rose & Pearl Lounge', 'wsp-elementor-product' ),
					'desc'           => __( 'Soft blush-pearl hero gradient, rose-gold avatar ring & airy Parisian concierge cards.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'account_preset' => 'rose_pearl',
					'palette'        => array(
						'accent'       => '#2C2124',
						'accent_hover' => '#473439',
						'secondary'    => '#B86F7C',
						'surface'      => '#FDF9F9',
						'card_bg'      => '#FFFFFF',
						'text'         => '#2C2124',
						'muted'        => '#785E67',
						'border'       => '#EEDCE0',
						'radius'       => 18,
					),
				),
				'acc_editorial_atelier' => array(
					'id'             => 'acc_editorial_atelier',
					'surface'        => 'my_account',
					'badge'          => __( 'Architectural', 'wsp-elementor-product' ),
					'title'          => __( 'Crimson Heritage Editorial Lounge', 'wsp-elementor-product' ),
					'desc'           => __( 'Sharp editorial framing with deep heritage crimson accent & champagne gold highlights.', 'wsp-elementor-product' ),
					'vertical'       => 'jewelry_luxury',
					'account_preset' => 'editorial',
					'palette'        => array(
						'accent'       => '#7A1228',
						'accent_hover' => '#5C0B1C',
						'secondary'    => '#C9A463',
						'surface'      => '#FDF9F6',
						'card_bg'      => '#FFFFFF',
						'text'         => '#231417',
						'muted'        => '#6E5A5E',
						'border'       => '#EEDFE2',
						'radius'       => 12,
					),
				),
			),
		);

		if ( '' !== $surface ) {
			return $all[ $surface ] ?? array();
		}
		return $all;
	}

	/**
	 * Resolve a surface-specific luxury style definition (falling back to global blueprint / industry defaults).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_surface_page_style( string $surface, string $style_id = '', string $fallback_vertical = 'jewelry_luxury' ): array {
		$surface_styles = self::get_surface_page_styles( $surface );
		if ( '' !== $style_id && isset( $surface_styles[ $style_id ] ) ) {
			return $surface_styles[ $style_id ];
		}
		// Map global storewide style IDs to per-surface styles cleanly.
		if ( '' !== $style_id ) {
			$global_to_surface = array(
				'jewelry_atelier'        => array(
					'single_product' => 'sp_maison_atelier',
					'cart'           => 'cart_maison_concierge',
					'checkout'       => 'co_maison_gold',
					'my_account'     => 'acc_maison_lounge',
				),
				'jewelry_noir_vault'     => array(
					'single_product' => 'sp_obsidian_vault',
					'cart'           => 'cart_obsidian_private',
					'checkout'       => 'co_obsidian_vip',
					'my_account'     => 'acc_obsidian_vip',
				),
				'jewelry_editorial'      => array(
					'single_product' => 'sp_royal_heritage',
					'cart'           => 'cart_parisian_silk',
					'checkout'       => 'co_rose_champagne',
					'my_account'     => 'acc_rose_pearl',
				),
				'jewelry_modern_pure'    => array(
					'single_product' => 'sp_nordic_glass',
					'cart'           => 'cart_emerald_royal',
					'checkout'       => 'co_nordic_glass',
					'my_account'     => 'acc_editorial_atelier',
				),
				'grocery_express'        => array(
					'single_product' => 'sp_grocery_fresh',
					'cart'           => 'cart_grocery_fresh',
					'checkout'       => 'co_royal_emerald',
					'my_account'     => 'acc_emerald_salon',
				),
				'grocery_organic'        => array(
					'single_product' => 'sp_grocery_fresh',
					'cart'           => 'cart_grocery_fresh',
					'checkout'       => 'co_royal_emerald',
					'my_account'     => 'acc_emerald_salon',
				),
			);
			$mapped = $global_to_surface[ $style_id ][ $surface ] ?? '';
			if ( '' !== $mapped && isset( $surface_styles[ $mapped ] ) ) {
				return $surface_styles[ $mapped ];
			}
		}
		if ( ! empty( $surface_styles ) ) {
			if ( 'grocery_fresh' === $fallback_vertical ) {
				foreach ( $surface_styles as $st ) {
					if ( 'grocery_fresh' === ( $st['vertical'] ?? '' ) ) {
						return $st;
					}
				}
			}
			return reset( $surface_styles );
		}
		return self::get_page_style( $style_id, $fallback_vertical );
	}

	/**
	 * Resolve a complete WCAG-verified palette for ANY style, card design, or preset across all 5 surfaces.
	 * Ensures changing any style preset automatically swaps into an aligned, cohesive color scheme.
	 *
	 * @param string $scope     'shop_archive' | 'card_design' | 'single_product' | 'cart' | 'checkout' | 'my_account' | 'page_style'.
	 * @param string $preset_id Preset/design slug.
	 * @return array<string, mixed> Full derived token map from `derive_palette_tokens()`.
	 */
	public static function resolve_palette_for_preset( string $scope, string $preset_id ): array {
		$preset_id = sanitize_key( $preset_id );
		$scope     = sanitize_key( $scope );

		// 1. Direct match inside per-surface styles.
		$surf_map = array(
			'shop_archive'   => 'shop_archive',
			'single_product' => 'single_product',
			'cart'           => 'cart',
			'checkout'       => 'checkout',
			'my_account'     => 'my_account',
		);
		if ( isset( $surf_map[ $scope ] ) ) {
			$all_s = self::get_surface_page_styles( $surf_map[ $scope ] );
			if ( isset( $all_s[ $preset_id ]['palette'] ) ) {
				return self::derive_palette_tokens( $all_s[ $preset_id ]['palette'] );
			}
		}

		// Check all surfaces if caller passed a page_style slug.
		if ( 'page_style' === $scope ) {
			foreach ( self::get_surface_page_styles() as $group ) {
				if ( isset( $group[ $preset_id ]['palette'] ) ) {
					return self::derive_palette_tokens( $group[ $preset_id ]['palette'] );
				}
			}
		}

		// 2. Canonical preset-to-palette dictionary.
		$palettes = array(
			// AuraShop card designs & showcase skins.
			'jewelry_crown'     => array( 'accent' => '#1C1917', 'accent_hover' => '#3A342F', 'secondary' => '#B8965A', 'surface' => '#FAF8F4', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6E6459', 'border' => '#EAE2D3', 'radius' => 14 ),
			'obsidian_atelier'  => array( 'accent' => '#D4AF37', 'accent_hover' => '#E8C967', 'secondary' => '#E8D499', 'surface' => '#0D0D10', 'card_bg' => '#16161B', 'text' => '#F5F1E8', 'muted' => '#A69D8D', 'border' => '#2A2721', 'radius' => 16, 'is_dark' => true ),
			'noir'              => array( 'accent' => '#D4AF37', 'accent_hover' => '#E8C967', 'secondary' => '#E8D499', 'surface' => '#0D0D10', 'card_bg' => '#16161B', 'text' => '#F5F1E8', 'muted' => '#A69D8D', 'border' => '#2A2721', 'radius' => 16, 'is_dark' => true ),
			'chic_boutique'     => array( 'accent' => '#3B1E2B', 'accent_hover' => '#542B3D', 'secondary' => '#C28379', 'surface' => '#FDF7F7', 'card_bg' => '#FFFFFF', 'text' => '#27171D', 'muted' => '#785E67', 'border' => '#EFE0E2', 'radius' => 16 ),
			'glass_modern'      => array( 'accent' => '#0E3B3E', 'accent_hover' => '#092B2E', 'secondary' => '#6EB9B1', 'surface' => '#F4FAFA', 'card_bg' => '#FFFFFF', 'text' => '#102426', 'muted' => '#557275', 'border' => '#D6ECEB', 'radius' => 18 ),
			'prism'             => array( 'accent' => '#0E3B3E', 'accent_hover' => '#092B2E', 'secondary' => '#6EB9B1', 'surface' => '#F4FAFA', 'card_bg' => '#FFFFFF', 'text' => '#102426', 'muted' => '#557275', 'border' => '#D6ECEB', 'radius' => 18 ),
			'modern_editorial'  => array( 'accent' => '#18181B', 'accent_hover' => '#3F3F46', 'secondary' => '#8A6D3B', 'surface' => '#F8FAFC', 'card_bg' => '#FFFFFF', 'text' => '#0F172A', 'muted' => '#64748B', 'border' => '#E2E8F0', 'radius' => 12 ),
			'likadeo_minimal'   => array( 'accent' => '#141416', 'accent_hover' => '#2F2D2A', 'secondary' => '#B8965A', 'surface' => '#FAF9F6', 'card_bg' => '#FFFFFF', 'text' => '#141416', 'muted' => '#6D6862', 'border' => '#E9E4DC', 'radius' => 14 ),
			'aurum'             => array( 'accent' => '#1C1917', 'accent_hover' => '#3A342F', 'secondary' => '#B8965A', 'surface' => '#FAF8F4', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6E6459', 'border' => '#EAE2D3', 'radius' => 14 ),
			'pearl'             => array( 'accent' => '#292524', 'accent_hover' => '#44403C', 'secondary' => '#C29B63', 'surface' => '#FAFAF9', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#78716C', 'border' => '#E7E5E4', 'radius' => 14 ),
			'grocery_fresh'     => array( 'accent' => '#15803D', 'accent_hover' => '#166534', 'secondary' => '#F59E0B', 'surface' => '#F0FDF4', 'card_bg' => '#FFFFFF', 'text' => '#14261C', 'muted' => '#4B6355', 'border' => '#DCFCE7', 'radius' => 14 ),
			'grocery_market'    => array( 'accent' => '#15803D', 'accent_hover' => '#166534', 'secondary' => '#F59E0B', 'surface' => '#F0FDF4', 'card_bg' => '#FFFFFF', 'text' => '#14261C', 'muted' => '#4B6355', 'border' => '#DCFCE7', 'radius' => 14 ),
			'restaurant_bistro' => array( 'accent' => '#C2410C', 'accent_hover' => '#9A3412', 'secondary' => '#D97706', 'surface' => '#FFFAF5', 'card_bg' => '#FFFFFF', 'text' => '#231710', 'muted' => '#785E4D', 'border' => '#FED7AA', 'radius' => 16 ),
			'menu_row'          => array( 'accent' => '#C2410C', 'accent_hover' => '#9A3412', 'secondary' => '#D97706', 'surface' => '#FFFAF5', 'card_bg' => '#FFFFFF', 'text' => '#231710', 'muted' => '#785E4D', 'border' => '#FED7AA', 'radius' => 14 ),
			'bistro_warm'       => array( 'accent' => '#C2410C', 'accent_hover' => '#9A3412', 'secondary' => '#D97706', 'surface' => '#FFFAF5', 'card_bg' => '#FFFFFF', 'text' => '#231710', 'muted' => '#785E4D', 'border' => '#FED7AA', 'radius' => 16 ),
			'perfume_atelier'   => array( 'accent' => '#1C1917', 'accent_hover' => '#3F3A36', 'secondary' => '#C59B5F', 'surface' => '#FAF7F2', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6D645B', 'border' => '#E9DFD0', 'radius' => 16 ),
			'perfume_noir'      => array( 'accent' => '#292129', 'accent_hover' => '#433643', 'secondary' => '#C59B5F', 'surface' => '#FAF6F8', 'card_bg' => '#FFFFFF', 'text' => '#20181F', 'muted' => '#6E616A', 'border' => '#EADEE4', 'radius' => 16 ),

			// Single Product presets.
			'bento'             => array( 'accent' => '#1C1917', 'accent_hover' => '#3A342F', 'secondary' => '#B8965A', 'surface' => '#FAF8F4', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6E6459', 'border' => '#EAE2D3', 'radius' => 16 ),
			'classic'           => array( 'accent' => '#141416', 'accent_hover' => '#32302C', 'secondary' => '#C3935B', 'surface' => '#F7F4EF', 'card_bg' => '#FFFFFF', 'text' => '#1F1B18', 'muted' => '#6E6459', 'border' => '#E7E0D6', 'radius' => 10 ),
			'editorial'         => array( 'accent' => '#7A1228', 'accent_hover' => '#5C0B1C', 'secondary' => '#C9A463', 'surface' => '#FDF9F6', 'card_bg' => '#FFFFFF', 'text' => '#231417', 'muted' => '#6E5A5E', 'border' => '#EEDFE2', 'radius' => 12 ),
			'obsidian_luxe'     => array( 'accent' => '#D4AF37', 'accent_hover' => '#E5C484', 'secondary' => '#E8D499', 'surface' => '#12100E', 'card_bg' => '#1B1815', 'text' => '#F3EDE4', 'muted' => '#B6AB9D', 'border' => '#382F22', 'radius' => 16, 'is_dark' => true ),
			'nordic_glass'      => array( 'accent' => '#11224D', 'accent_hover' => '#0B1636', 'secondary' => '#6EB9B1', 'surface' => '#F7F9FD', 'card_bg' => '#FFFFFF', 'text' => '#0F1A36', 'muted' => '#59688A', 'border' => '#DCE4F4', 'radius' => 18 ),
			'atelier_gold'      => array( 'accent' => '#B8965A', 'accent_hover' => '#9A7B45', 'secondary' => '#1C1917', 'surface' => '#FAF8F4', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6E6459', 'border' => '#EAE2D3', 'radius' => 14 ),

			// Luxury Cart presets.
			'atelier_classic'   => array( 'accent' => '#1C1917', 'accent_hover' => '#3A342F', 'secondary' => '#B8965A', 'surface' => '#FAF8F4', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6E6459', 'border' => '#EAE2D3', 'radius' => 16 ),
			'aurora_glass'      => array( 'accent' => '#0E4D3A', 'accent_hover' => '#093829', 'secondary' => '#C8A464', 'surface' => '#F4FAF7', 'card_bg' => '#FFFFFF', 'text' => '#11221C', 'muted' => '#526B61', 'border' => '#D7EAE1', 'radius' => 16 ),
			'minimal_pure'      => array( 'accent' => '#111827', 'accent_hover' => '#374151', 'secondary' => '#64748B', 'surface' => '#F8FAFC', 'card_bg' => '#FFFFFF', 'text' => '#0F172A', 'muted' => '#64748B', 'border' => '#E2E8F0', 'radius' => 12 ),
			'obsidian_vip'      => array( 'accent' => '#D4AF37', 'accent_hover' => '#E8C967', 'secondary' => '#E8D499', 'surface' => '#0D0D10', 'card_bg' => '#16161B', 'text' => '#F5F1E8', 'muted' => '#A69D8D', 'border' => '#2D271E', 'radius' => 16, 'is_dark' => true ),
			'warm_sand'         => array( 'accent' => '#3B1E2B', 'accent_hover' => '#542B3D', 'secondary' => '#C28379', 'surface' => '#FDF7F7', 'card_bg' => '#FFFFFF', 'text' => '#27171D', 'muted' => '#785E67', 'border' => '#EFE0E2', 'radius' => 18 ),
			'royal_emerald'     => array( 'accent' => '#0E4D3A', 'accent_hover' => '#093829', 'secondary' => '#C8A464', 'surface' => '#F4FAF7', 'card_bg' => '#FFFFFF', 'text' => '#11221C', 'muted' => '#526B61', 'border' => '#D7EAE1', 'radius' => 14 ),

			// Checkout presets.
			'likadeo_noir'      => array( 'accent' => '#1C1917', 'accent_hover' => '#3A342F', 'secondary' => '#B8965A', 'surface' => '#FAF8F4', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6E6459', 'border' => '#EAE2D3', 'radius' => 14 ),
			'rose_champagne'    => array( 'accent' => '#B4536A', 'accent_hover' => '#953D52', 'secondary' => '#C59B5F', 'surface' => '#FDF7F8', 'card_bg' => '#FFFFFF', 'text' => '#27171B', 'muted' => '#735860', 'border' => '#F0D5DC', 'radius' => 16 ),

			// Account Dashboard presets.
			'atelier'           => array( 'accent' => '#1C1917', 'accent_hover' => '#3A342F', 'secondary' => '#B8965A', 'surface' => '#FAF8F4', 'card_bg' => '#FFFFFF', 'text' => '#1C1917', 'muted' => '#6E6459', 'border' => '#EAE2D3', 'radius' => 16 ),
			'obsidian'          => array( 'accent' => '#D4AF37', 'accent_hover' => '#E8C967', 'secondary' => '#E8D499', 'surface' => '#0D0D10', 'card_bg' => '#16161B', 'text' => '#F5F1E8', 'muted' => '#A69D8D', 'border' => '#2C261D', 'radius' => 16, 'is_dark' => true ),
			'rose_pearl'        => array( 'accent' => '#2C2124', 'accent_hover' => '#473439', 'secondary' => '#B86F7C', 'surface' => '#FDF9F9', 'card_bg' => '#FFFFFF', 'text' => '#2C2124', 'muted' => '#785E67', 'border' => '#EEDCE0', 'radius' => 18 ),
			'emerald_gold'      => array( 'accent' => '#132A22', 'accent_hover' => '#1D4234', 'secondary' => '#C9A24B', 'surface' => '#F7FAF8', 'card_bg' => '#FFFFFF', 'text' => '#132A22', 'muted' => '#526B61', 'border' => '#D7E5DD', 'radius' => 16 ),
		);

		if ( isset( $palettes[ $preset_id ] ) ) {
			return self::derive_palette_tokens( $palettes[ $preset_id ] );
		}
		return self::derive_palette_tokens( array() );
	}

	/**
	 * Synchronize a surface's style/preset change across its own module colors, active profile,
	 * built Elementor widget attributes, and compiled Elementor CSS cache.
	 *
	 * @param string               $surface        'shop_archive' | 'single_product' | 'cart' | 'checkout' | 'my_account'.
	 * @param string               $style_or_preset Page style ID or module preset slug.
	 * @param bool                 $sync_global    Whether to update global `wsp_active_industry_profile`.
	 * @param array<string, mixed> $custom_palette Optional explicit hex colors from caller.
	 * @return array<string, mixed> Resolved derived palette tokens.
	 */
	public static function apply_surface_palette_sync( string $surface, string $style_or_preset, bool $sync_global = false, array $custom_palette = array() ): array {
		$style_or_preset = sanitize_key( $style_or_preset );
		$surf_style      = self::get_surface_page_style( $surface, $style_or_preset );
		$raw_pal         = is_array( $surf_style['palette'] ?? null ) && ( $surf_style['id'] ?? '' ) === $style_or_preset
			? $surf_style['palette']
			: array();

		if ( empty( $raw_pal ) ) {
			$t = self::resolve_palette_for_preset( $surface, $style_or_preset );
		} else {
			$t = self::derive_palette_tokens( $raw_pal );
		}

		if ( ! empty( $custom_palette ) ) {
			$t = self::derive_palette_tokens(
				array_merge(
					array(
						'accent'        => $t['accent'],
						'accent_hover'  => $t['accent_hover'],
						'secondary'     => $t['secondary'],
						'surface'       => $t['surface'],
						'card_bg'       => $t['card_bg'],
						'text'          => $t['text'],
						'muted'         => $t['muted'],
						'border'        => $t['border'],
						'border_radius' => $t['radius'],
						'is_dark'       => ! empty( $t['is_dark_card'] ),
					),
					$custom_palette
				)
			);
		}

		// Sync module-specific options + Elementor built page settings when applicable.
		if ( 'shop_archive' === $surface && class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ) {
			$cur = Suites\AuraShop_Module::get_settings();
			if ( ! empty( $surf_style['id'] ) && $surf_style['id'] === $style_or_preset ) {
				$cur['card_design']       = (string) ( $surf_style['card_design'] ?? $cur['card_design'] );
				$cur['filter_design']     = (string) ( $surf_style['filter_design'] ?? $cur['filter_design'] );
				$cur['showcase_style']    = (string) ( $surf_style['showcase_style'] ?? $cur['showcase_style'] );
				$cur['columns_desktop']   = (int) ( $surf_style['columns'] ?? $cur['columns_desktop'] );
				$cur['active_vertical']   = (string) ( $surf_style['vertical'] ?? $cur['active_vertical'] );
				$cur['simple_qty_stepper']= ( 'grocery_fresh' === ( $cur['card_design'] ?? '' ) ) ? 'yes' : 'no';
				$cur['show_domain_pills'] = in_array( (string) ( $cur['card_design'] ?? '' ), array( 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier', 'jewelry_crown' ), true ) || 'lighter_vape' === (string) ( $cur['active_vertical'] ?? '' ) ? 'yes' : 'no';
			} elseif ( 'inherit' !== $style_or_preset && '' !== $style_or_preset ) {
				$cur['card_design']       = $style_or_preset;
				$cur['simple_qty_stepper']= ( 'grocery_fresh' === $style_or_preset ) ? 'yes' : 'no';
				$cur['show_domain_pills'] = in_array( $style_or_preset, array( 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier', 'jewelry_crown' ), true ) || 'lighter_vape' === (string) ( $cur['active_vertical'] ?? '' ) ? 'yes' : 'no';
			}
			$cur['accent_color']  = $t['accent'];
			$cur['gold_color']    = $t['secondary'];
			$cur['surface_color'] = $t['card_bg'];
			$cur['text_color']    = $t['text'];
			$cur['card_radius']   = (string) (int) $t['radius'];
			Suites\AuraShop_Module::save_settings( $cur );
		} elseif ( 'single_product' === $surface && class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$gp = Admin_Hub::get_global_product_defaults();
			if ( ! empty( $surf_style['id'] ) && $surf_style['id'] === $style_or_preset ) {
				$gp['design_preset']        = (string) ( $surf_style['single_preset'] ?? $gp['design_preset'] );
				$gp['gallery_aspect_ratio'] = (string) ( $surf_style['aspect_ratio'] ?? $gp['gallery_aspect_ratio'] );
				$gp['swatch_layout']        = (string) ( $surf_style['swatch_layout'] ?? $gp['swatch_layout'] );
				$gp['industry_vertical']    = (string) ( $surf_style['vertical'] ?? $gp['industry_vertical'] );
			} elseif ( '' !== $style_or_preset ) {
				$gp['design_preset'] = $style_or_preset;
			}
			$gp['accent_color']       = $t['accent'];
			$gp['accent_hover_color'] = $t['accent_hover'];
			$gp['secondary_color']    = $t['secondary'];
			$gp['surface_color']      = $t['surface'];
			$gp['card_bg_color']      = $t['card_bg'];
			$gp['text_color']         = $t['text'];
			$gp['border_radius']      = (int) $t['radius'];
			$gp['blend_white_bg']     = ! empty( $t['is_dark_card'] ) ? 'no' : 'yes';
			Admin_Hub::save_global_product_defaults( $gp );
		} elseif ( 'cart' === $surface && class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ) {
			$cur = Luxury_Cart::get_admin_config();
			$preset_slug = ( ! empty( $surf_style['id'] ) && $surf_style['id'] === $style_or_preset )
				? (string) ( $surf_style['cart_preset'] ?? 'atelier_classic' )
				: $style_or_preset;
			if ( '' !== $preset_slug ) {
				$cur['cart_style_preset'] = $preset_slug;
			}
			if ( ! empty( $surf_style['cart_layout'] ) && $surf_style['id'] === $style_or_preset ) {
				$cur['cart_layout_mode'] = (string) $surf_style['cart_layout'];
			}
			$cur['primary_color']       = $t['accent'];
			$cur['accent_color']        = $t['secondary'];
			$cur['custom_accent']       = $t['accent'];
			$cur['custom_secondary']    = $t['secondary'];
			$cur['bg_color']            = ! empty( $t['is_dark_surface'] ) ? $t['surface'] : '';
			$cur['card_color']          = $t['card_bg'];
			$cur['text_color']          = $t['text'];
			$cur['muted_color']         = $t['muted'];
			$cur['border_color']        = $t['border'];
			$cur['btn_text_color']      = $t['btn_text'];
			$cur['stepper_active_bg']   = $t['accent'];
			$cur['stepper_active_text'] = $t['btn_text'];
			$cur['confirm_box_bg']      = $t['surface'];
			$cur['confirm_box_border']  = $t['border'];
			$cur['card_radius']         = (int) $t['radius'];
			Luxury_Cart::save_admin_config( $cur );
		} elseif ( 'checkout' === $surface && class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) ) {
			$cur = Checkout_Conversion::get_config();
			$preset_slug = ( ! empty( $surf_style['id'] ) && $surf_style['id'] === $style_or_preset )
				? (string) ( $surf_style['checkout_preset'] ?? 'likadeo_noir' )
				: $style_or_preset;
			if ( '' !== $preset_slug ) {
				$cur['style_preset'] = $preset_slug;
			}
			if ( ! empty( $surf_style['checkout_layout'] ) && $surf_style['id'] === $style_or_preset ) {
				$cur['layout_mode'] = (string) $surf_style['checkout_layout'];
			}
			$cur['accent_color']    = $t['accent'];
			$cur['secondary_color'] = $t['secondary'];
			$cur['surface_color']   = $t['surface'];
			$cur['card_bg_color']   = $t['card_bg'];
			$cur['border_color']    = $t['border'];
			$cur['text_color']      = $t['text'];
			$cur['muted_color']     = $t['muted'];
			$cur['btn_txt_color']   = $t['btn_text'];
			$cur['card_radius']     = (int) $t['radius'];
			Checkout_Conversion::save_config( $cur );
		} elseif ( 'my_account' === $surface && class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) ) {
			$cur = Account_Dashboard::get_config();
			$preset_slug = ( ! empty( $surf_style['id'] ) && $surf_style['id'] === $style_or_preset )
				? (string) ( $surf_style['account_preset'] ?? 'atelier' )
				: $style_or_preset;
			if ( '' !== $preset_slug ) {
				$cur['style_preset'] = $preset_slug;
			}
			$cur['brand_gold']  = $t['secondary'];
			$cur['brand_ink']   = $t['is_dark_card'] ? $t['text'] : $t['accent'];
			$cur['card_radius'] = (int) $t['radius'];
			Account_Dashboard::save_config( $cur );
		}

		// Sync active global profile if explicitly requested or already active.
		if ( $sync_global ) {
			$profile = self::get_active_profile();
			$profile = array_merge(
				$profile,
				array(
					'vertical_id'   => (string) ( $surf_style['vertical'] ?? ( $profile['vertical_id'] ?? 'jewelry_luxury' ) ),
					'accent'        => $t['accent'],
					'accent_hover'  => $t['accent_hover'],
					'secondary'     => $t['secondary'],
					'surface'       => $t['surface'],
					'card_bg'       => $t['card_bg'],
					'border'        => $t['border'],
					'muted'         => $t['muted'],
					'text'          => $t['text'],
					'btn_text'      => $t['btn_text'],
					'border_radius' => (int) $t['radius'],
					'applied_at'    => gmdate( 'Y-m-d H:i:s' ),
				)
			);
			update_option( self::OPTION_PROFILE, $profile, false );
		}

		// Keep any Veltron-built Elementor page on this surface aligned & clear Elementor post CSS cache.
		if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) && method_exists( Storefront_Builder::class, 'sync_surface_widget_palette' ) ) {
			Storefront_Builder::sync_surface_widget_palette( $surface, $t, (string) $style_or_preset );
		}

		return $t;
	}

	/**
	 * Normalize hex color to #RRGGBB uppercase or fallback.
	 */
	public static function norm_hex( string $hex, string $fallback = '#1C1917' ): string {
		$c = sanitize_hex_color( trim( $hex ) );
		if ( ! $c ) {
			return strtoupper( $fallback );
		}
		if ( 4 === strlen( $c ) ) {
			$c = '#' . $c[1] . $c[1] . $c[2] . $c[2] . $c[3] . $c[3];
		}
		return strtoupper( $c );
	}

	/**
	 * Convert hex (#RRGGBB) to RGB array.
	 *
	 * @return array{0:int,1:int,2:int}
	 */
	public static function hex_to_rgb( string $hex ): array {
		$hex = ltrim( self::norm_hex( $hex ), '#' );
		return array(
			hexdec( substr( $hex, 0, 2 ) ),
			hexdec( substr( $hex, 2, 2 ) ),
			hexdec( substr( $hex, 4, 2 ) ),
		);
	}

	/**
	 * Build rgba() string from hex + opacity.
	 */
	public static function hex_to_rgba( string $hex, float $alpha ): string {
		$rgb = self::hex_to_rgb( $hex );
		$a   = max( 0.0, min( 1.0, $alpha ) );
		return sprintf( 'rgba(%d, %d, %d, %.3f)', $rgb[0], $rgb[1], $rgb[2], $a );
	}

	/**
	 * Relative WCAG luminance (0.0 = black, 1.0 = white).
	 */
	public static function hex_luminance( string $hex ): float {
		$rgb = self::hex_to_rgb( $hex );
		$lin = array();
		foreach ( $rgb as $ch ) {
			$v     = $ch / 255.0;
			$lin[] = ( $v <= 0.03928 ) ? ( $v / 12.92 ) : pow( ( $v + 0.055 ) / 1.055, 2.4 );
		}
		return 0.2126 * $lin[0] + 0.7152 * $lin[1] + 0.0722 * $lin[2];
	}

	/**
	 * Check whether a hex color is perceptually dark (WCAG luminance < 0.34).
	 */
	public static function is_dark( string $hex ): bool {
		if ( '' === trim( $hex ) ) {
			return false;
		}
		return self::hex_luminance( $hex ) < 0.34;
	}

	/**
	 * WCAG 2.1 contrast ratio between two hex colors (1.0 .. 21.0).
	 */
	public static function contrast_ratio( string $hex_a, string $hex_b ): float {
		$la = self::hex_luminance( $hex_a );
		$lb = self::hex_luminance( $hex_b );
		return ( max( $la, $lb ) + 0.05 ) / ( min( $la, $lb ) + 0.05 );
	}

	/**
	 * Pick highest-contrast foreground color (#FFFFFF or #141416) for a given background color.
	 */
	public static function pick_contrast_ink( string $bg_hex, string $light_ink = '#FFFFFF', string $dark_ink = '#141416' ): string {
		$c_light = self::contrast_ratio( $bg_hex, $light_ink );
		$c_dark  = self::contrast_ratio( $bg_hex, $dark_ink );
		return ( $c_light >= $c_dark ) ? $light_ink : $dark_ink;
	}

	/**
	 * Back-compat / readability alias for pick_contrast_ink().
	 */
	public static function best_text_contrast( string $bg_hex, string $light_ink = '#FFFFFF', string $dark_ink = '#141416' ): string {
		return self::pick_contrast_ink( $bg_hex, $light_ink, $dark_ink );
	}

	/**
	 * Shift color lightness by signed percentage (-100 .. +100).
	 */
	public static function adjust_hex_brightness( string $hex, float $percent ): string {
		$rgb = self::hex_to_rgb( $hex );
		$p   = max( -1.0, min( 1.0, $percent / 100.0 ) );
		$out = array();
		foreach ( $rgb as $ch ) {
			if ( $p >= 0 ) {
				$v = (int) round( $ch + ( ( 255 - $ch ) * $p ) );
			} else {
				$v = (int) round( $ch * ( 1.0 + $p ) );
			}
			$out[] = max( 0, min( 255, $v ) );
		}
		return sprintf( '#%02X%02X%02X', $out[0], $out[1], $out[2] );
	}

	/**
	 * Mix two hex colors linearly ($weight_a in 0..1).
	 */
	public static function mix_hex( string $hex_a, string $hex_b, float $weight_a = 0.5 ): string {
		$a = self::hex_to_rgb( $hex_a );
		$b = self::hex_to_rgb( $hex_b );
		$w = max( 0.0, min( 1.0, $weight_a ) );
		return sprintf(
			'#%02X%02X%02X',
			(int) round( $a[0] * $w + $b[0] * ( 1.0 - $w ) ),
			(int) round( $a[1] * $w + $b[1] * ( 1.0 - $w ) ),
			(int) round( $a[2] * $w + $b[2] * ( 1.0 - $w ) )
		);
	}

	/**
	 * Derive a complete, contrast-safe palette token set from primary/secondary/surface/card/text inputs.
	 * Guarantees readable contrast on dark themes, light themes, and custom user colors.
	 *
	 * @param array<string, mixed> $raw Raw partial or complete color tokens.
	 * @return array<string, mixed>
	 */
	public static function derive_palette_tokens( array $raw = array() ): array {
		$v_id = sanitize_key( (string) ( $raw['vertical_id'] ?? self::get_active_vertical() ) );
		$v    = self::get_vertical( $v_id );

		$accent    = self::norm_hex( (string) ( $raw['accent'] ?? $v['accent'] ), (string) $v['accent'] );
		$secondary = self::norm_hex( (string) ( $raw['secondary'] ?? $v['secondary'] ), (string) $v['secondary'] );
		$surface   = self::norm_hex( (string) ( $raw['surface'] ?? $v['surface'] ), (string) $v['surface'] );
		$card_bg   = self::norm_hex( (string) ( $raw['card_bg'] ?? $v['card_bg'] ), (string) $v['card_bg'] );
		$text      = self::norm_hex( (string) ( $raw['text'] ?? $v['text'] ), (string) $v['text'] );

		$is_dark_surface = self::hex_luminance( $surface ) < 0.22;
		$is_dark_card    = self::hex_luminance( $card_bg ) < 0.22;

		// Ensure readable main text against card_bg if user picked an unreadable pair.
		if ( self::contrast_ratio( $text, $card_bg ) < 3.6 ) {
			$text = $is_dark_card ? '#F5F2EB' : '#1C1917';
		}

		$raw_hover = trim( (string) ( $raw['accent_hover'] ?? '' ) );
		if ( '' !== $raw_hover && sanitize_hex_color( $raw_hover ) ) {
			$accent_hover = self::norm_hex( $raw_hover );
		} else {
			$accent_hover = ( self::hex_luminance( $accent ) < 0.28 )
				? self::adjust_hex_brightness( $accent, 14 )
				: self::adjust_hex_brightness( $accent, -14 );
		}

		$raw_muted = trim( (string) ( $raw['muted'] ?? '' ) );
		if ( '' !== $raw_muted && sanitize_hex_color( $raw_muted ) && self::contrast_ratio( $raw_muted, $card_bg ) >= 3.0 ) {
			$muted = self::norm_hex( $raw_muted );
		} else {
			$muted = self::mix_hex( $text, $card_bg, $is_dark_card ? 0.66 : 0.60 );
		}

		$raw_border = trim( (string) ( $raw['border'] ?? '' ) );
		if ( '' !== $raw_border && sanitize_hex_color( $raw_border ) ) {
			$border = self::norm_hex( $raw_border );
		} else {
			$border = $is_dark_card
				? self::mix_hex( $secondary, $card_bg, 0.24 )
				: self::mix_hex( $secondary, $card_bg, 0.22 );
		}

		$btn_text     = self::pick_contrast_ink( $accent, '#FFFFFF', '#141416' );
		$sec_btn_text = self::pick_contrast_ink( $secondary, '#FFFFFF', '#141416' );
		$surface_ink  = ( self::contrast_ratio( $text, $surface ) >= 4.0 )
			? $text
			: self::pick_contrast_ink( $surface, '#F5F2EB', '#1C1917' );

		$soft_surface = $is_dark_card
			? self::adjust_hex_brightness( $card_bg, 6 )
			: self::mix_hex( $surface, $card_bg, 0.72 );

		$stage_bg = $is_dark_card
			? 'radial-gradient(circle at 50% 42%, ' . self::adjust_hex_brightness( $card_bg, 10 ) . ' 0%, ' . $card_bg . ' 100%)'
			: '#FFFFFF';

		$radius = isset( $raw['border_radius'] ) ? max( 0, min( 32, (int) $raw['border_radius'] ) ) : (int) ( $raw['radius'] ?? $v['radius'] );

		return array(
			'vertical_id'     => $v_id,
			'accent'          => $accent,
			'accent_hover'    => $accent_hover,
			'secondary'       => $secondary,
			'surface'         => $surface,
			'soft_surface'    => $soft_surface,
			'card_bg'         => $card_bg,
			'text'            => $text,
			'surface_ink'     => $surface_ink,
			'muted'           => $muted,
			'border'          => $border,
			'border_strong'   => self::mix_hex( $text, $border, 0.22 ),
			'btn_text'        => $btn_text,
			'sec_btn_text'    => $sec_btn_text,
			'accent_soft'     => self::hex_to_rgba( $accent, $is_dark_card ? 0.18 : 0.08 ),
			'secondary_soft'  => self::hex_to_rgba( $secondary, $is_dark_card ? 0.18 : 0.14 ),
			'secondary_line'  => self::hex_to_rgba( $secondary, $is_dark_card ? 0.44 : 0.40 ),
			'stage_bg'        => $stage_bg,
			'badge_bg'        => $is_dark_card ? $secondary : $accent,
			'badge_text'      => $is_dark_card ? $sec_btn_text : $btn_text,
			'radius'          => $radius,
			'inner_radius'    => max( 0, $radius - 4 ),
			'btn_radius'      => max( 0, min( 50, $radius > 16 ? 999 : max( 2, $radius - 2 ) ) ),
			'is_dark_surface' => $is_dark_surface,
			'is_dark_card'    => $is_dark_card,
			'contrast_btn'    => round( self::contrast_ratio( $accent, $btn_text ), 2 ),
			'contrast_text'   => round( self::contrast_ratio( $text, $card_bg ), 2 ),
		);
	}

	/**
	 * Fetch a specific vertical definition safely (defaults to `modern_general`).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_vertical( string $vertical_id ): array {
		$all = self::get_verticals();
		return $all[ $vertical_id ] ?? $all['modern_general'];
	}

	/**
	 * Return currently stored store industry profile (if configured via Setup Wizard).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_active_profile(): array {
		$saved = get_option( self::OPTION_PROFILE, array() );
		return is_array( $saved ) ? $saved : array();
	}

	/**
	 * Resolve full contrast-derived palette tokens from active profile (or Admin_Hub fallback).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_active_derived_tokens(): array {
		$profile = self::get_active_profile();
		if ( empty( $profile ) && class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$gp = Admin_Hub::get_global_product_defaults();
			if ( ! empty( $gp['accent_color'] ) ) {
				$profile = array(
					'vertical_id'   => (string) ( $gp['industry_vertical'] ?? 'modern_general' ),
					'accent'        => (string) $gp['accent_color'],
					'accent_hover'  => (string) ( $gp['accent_hover_color'] ?? '' ),
					'secondary'     => (string) ( $gp['secondary_color'] ?? $gp['accent_color'] ),
					'surface'       => (string) ( $gp['surface_color'] ?? '#F8FAFC' ),
					'card_bg'       => (string) ( $gp['card_bg_color'] ?? '#FFFFFF' ),
					'text'          => (string) ( $gp['text_color'] ?? '#18181B' ),
					'border_radius' => (int) ( $gp['border_radius'] ?? 14 ),
				);
			}
		}
		if ( empty( $profile ) && 'off' !== get_option( 'wsp_auto_theme_palette', 'on' ) && class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ) {
			$site_pal = Environment_Detector::detect_site_theme_palette();
			if ( ! empty( $site_pal['detected'] ) ) {
				$profile = array(
					'vertical_id'   => 'modern_general',
					'accent'        => (string) $site_pal['accent'],
					'accent_hover'  => (string) ( $site_pal['accent_hover'] ?? '' ),
					'secondary'     => (string) ( $site_pal['secondary'] ?? $site_pal['accent'] ),
					'surface'       => (string) ( $site_pal['surface'] ?? '#F8FAFC' ),
					'card_bg'       => (string) ( $site_pal['card_bg'] ?? '#FFFFFF' ),
					'text'          => (string) ( $site_pal['text'] ?? '#18181B' ),
					'muted'         => (string) ( $site_pal['muted'] ?? '' ),
					'border'        => (string) ( $site_pal['border'] ?? '' ),
					'border_radius' => (int) ( $site_pal['radius'] ?? 14 ),
				);
			}
		}
		return self::derive_palette_tokens( $profile );
	}

	/**
	 * Resolve currently active store industry vertical slug.
	 */
	public static function get_active_vertical(): string {
		$profile = self::get_active_profile();
		if ( ! empty( $profile['vertical_id'] ) ) {
			return sanitize_key( (string) $profile['vertical_id'] );
		}
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$gp = Admin_Hub::get_global_product_defaults();
			if ( ! empty( $gp['industry_vertical'] ) ) {
				return sanitize_key( (string) $gp['industry_vertical'] );
			}
		}
		return 'modern_general';
	}

	/**
	 * Return industry-specific CSS palette presets for Single Product, Cart, Archive & Filter.
	 *
	 * @return array<string, string>
	 */
	public static function get_vertical_css_tokens( string $vertical_id ): array {
		$v = self::get_vertical( $vertical_id );
		$t = self::derive_palette_tokens( $v );
		return array(
			'--wsp-accent'        => (string) $t['accent'],
			'--wsp-accent-hover'  => (string) $t['accent_hover'],
			'--wsp-secondary'     => (string) $t['secondary'],
			'--wsp-surface'       => (string) $t['surface'],
			'--wsp-card-bg'       => (string) $t['card_bg'],
			'--wsp-text'          => (string) $t['text'],
			'--wsp-muted'         => (string) $t['muted'],
			'--wsp-border'        => (string) $t['border'],
			'--wsp-btn-text'      => (string) $t['btn_text'],
			'--wsp-badge-bg'      => (string) $t['badge_bg'],
			'--wsp-badge-text'    => (string) $t['badge_text'],
			'--wsp-radius'        => (int) $t['radius'] . 'px',
			'--wsp-inner-radius'  => (int) $t['inner_radius'] . 'px',
		);
	}

	/**
	 * Emit cohesive global CSS tokens across EVERY Veltron Commerce storefront surface
	 * (Single Product, Modular Widgets, AuraShop Archive & Filter, Showcase, Loop Builder,
	 * Luxury Cart, Checkout Studio, Account Dashboard, Growth Engine & Auth Studio).
	 *
	 * Respects user custom colors + active palette only when a profile has been applied
	 * or Global Override is active.
	 */
	public static function get_global_palette_css(): string {
		$profile = self::get_active_profile();
		$hub_gp  = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::get_global_product_defaults() : array();
		$as_cfg  = class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ? Suites\AuraShop_Module::get_settings() : array();
		$has_as_ovr = (
			! empty( $as_cfg['accent_color'] )
			|| ! empty( $as_cfg['surface_color'] )
			|| ( ! empty( $as_cfg['card_design'] ) && 'inherit' !== $as_cfg['card_design'] )
		);

		$using_auto_theme = false;
		if ( empty( $profile['applied_at'] ) && empty( $hub_gp['accent_color'] ) && ! $has_as_ovr ) {
			if ( 'off' !== get_option( 'wsp_auto_theme_palette', 'on' ) && class_exists( __NAMESPACE__ . '\\Environment_Detector' ) ) {
				$site_pal = Environment_Detector::detect_site_theme_palette();
				if ( ! empty( $site_pal['detected'] ) ) {
					$using_auto_theme = true;
					$profile          = array_merge(
						$profile,
						array(
							'vertical_id'   => 'modern_general',
							'accent'        => (string) $site_pal['accent'],
							'accent_hover'  => (string) ( $site_pal['accent_hover'] ?? '' ),
							'secondary'     => (string) ( $site_pal['secondary'] ?? $site_pal['accent'] ),
							'surface'       => (string) ( $site_pal['surface'] ?? '#F8FAFC' ),
							'card_bg'       => (string) ( $site_pal['card_bg'] ?? '#FFFFFF' ),
							'text'          => (string) ( $site_pal['text'] ?? '#18181B' ),
							'muted'         => (string) ( $site_pal['muted'] ?? '' ),
							'border'        => (string) ( $site_pal['border'] ?? '' ),
							'border_radius' => (int) ( $site_pal['radius'] ?? 14 ),
						)
					);
				}
			}
			if ( ! $using_auto_theme ) {
				return '';
			}
		}

		// Single Product surface tokens (Admin_Hub presets/colors provide zero-specificity defaults under Elementor overrides).
		$sp_profile = $profile;
		if ( ! empty( $hub_gp ) ) {
			if ( ! empty( $hub_gp['design_preset'] ) && 'inherit' !== $hub_gp['design_preset'] && empty( $hub_gp['accent_color'] ) ) {
				$sp_pal = self::resolve_palette_for_preset( 'single_product', (string) $hub_gp['design_preset'] );
				$sp_profile = array_merge( $sp_profile, array(
					'accent'       => $sp_pal['accent'],
					'accent_hover' => $sp_pal['accent_hover'],
					'secondary'    => $sp_pal['secondary'],
					'surface'      => $sp_pal['surface'],
					'card_bg'      => $sp_pal['card_bg'],
					'text'         => $sp_pal['text'],
					'muted'        => $sp_pal['muted'],
					'border'       => $sp_pal['border'],
					'is_dark'      => ! empty( $sp_pal['is_dark_card'] ),
				) );
			}
			foreach (
				array(
					'accent_color'       => 'accent',
					'accent_hover_color' => 'accent_hover',
					'secondary_color'    => 'secondary',
					'surface_color'      => 'surface',
					'card_bg_color'      => 'card_bg',
					'text_color'         => 'text',
				) as $gk => $pk
			) {
				if ( ! empty( $hub_gp[ $gk ] ) && sanitize_hex_color( (string) $hub_gp[ $gk ] ) ) {
					$sp_profile[ $pk ] = (string) $hub_gp[ $gk ];
				}
			}
			if ( isset( $hub_gp['border_radius'] ) && '' !== (string) $hub_gp['border_radius'] ) {
				$sp_profile['border_radius'] = (int) $hub_gp['border_radius'];
			}
		}
		$t = self::derive_palette_tokens( $sp_profile );

		// Shop & Archive / Filter / Showcase surface tokens (AuraShop Dashboard overrides take priority).
		$as_tokens = $t;
		if ( $has_as_ovr ) {
			$as_base = array();
			if ( ! empty( $as_cfg['card_design'] ) && 'inherit' !== $as_cfg['card_design'] ) {
				$as_base = self::resolve_palette_for_preset( 'shop_archive', (string) $as_cfg['card_design'] );
			} else {
				$as_base = $t;
			}
			$as_raw = array(
				'accent'        => ! empty( $as_cfg['accent_color'] ) ? (string) $as_cfg['accent_color'] : (string) $as_base['accent'],
				'accent_hover'  => (string) ( $as_base['accent_hover'] ?? '' ),
				'secondary'     => ! empty( $as_cfg['gold_color'] ) ? (string) $as_cfg['gold_color'] : (string) $as_base['secondary'],
				'surface'       => ! empty( $as_cfg['surface_color'] ) ? (string) $as_cfg['surface_color'] : (string) $as_base['surface'],
				'card_bg'       => ! empty( $as_cfg['surface_color'] ) ? (string) $as_cfg['surface_color'] : (string) $as_base['card_bg'],
				'text'          => ! empty( $as_cfg['text_color'] ) ? (string) $as_cfg['text_color'] : (string) $as_base['text'],
				'muted'         => (string) ( $as_base['muted'] ?? '' ),
				'border'        => (string) ( $as_base['border'] ?? '' ),
				'border_radius' => ( '' !== (string) ( $as_cfg['card_radius'] ?? '' ) ) ? (int) $as_cfg['card_radius'] : (int) $as_base['radius'],
				'is_dark'       => ! empty( $as_base['is_dark_card'] ),
			);
			$as_tokens = self::derive_palette_tokens( $as_raw );
		}

		$css = sprintf(
			':root{' .
			'--wsp-pal-accent:%1$s;--wsp-pal-hover:%2$s;--wsp-pal-gold:%3$s;--wsp-pal-secondary:%3$s;--wsp-pal-surface:%4$s;' .
			'--wsp-pal-card:%5$s;--wsp-pal-card-bg:%5$s;--wsp-pal-text:%6$s;--wsp-pal-muted:%7$s;--wsp-pal-border:%8$s;' .
			'--wsp-pal-btn-txt:%9$s;--wsp-pal-btn-text:%9$s;--wsp-pal-gold-soft:%10$s;--wsp-pal-secondary-soft:%10$s;' .
			'--wsp-pal-gold-line:%11$s;--wsp-pal-secondary-line:%11$s;--wsp-pal-radius:%12$dpx;--wsp-pal-btn-radius:%13$dpx;' .
			'}',
			esc_attr( $t['accent'] ),
			esc_attr( $t['accent_hover'] ),
			esc_attr( $t['secondary'] ),
			esc_attr( $t['surface'] ),
			esc_attr( $t['card_bg'] ),
			esc_attr( $t['text'] ),
			esc_attr( $t['muted'] ),
			esc_attr( $t['border'] ),
			esc_attr( $t['btn_text'] ),
			esc_attr( $t['secondary_soft'] ),
			esc_attr( $t['secondary_line'] ),
			(int) $t['radius'],
			(int) $t['btn_radius']
		);

		// 1. Single Product & Modular Widgets + Loop Cards (low-specificity :where() so Elementor {{WRAPPER}} Style controls always override cleanly).
		$css .= sprintf(
			':where(.wsp-product-page,.wsp-modular-widget,.wsp-loop-collection){' .
			'--wsp-accent:%1$s;--wsp-accent-hover:%2$s;--wsp-secondary:%3$s;--wsp-surface:%4$s;' .
			'--wsp-card-bg:%5$s;--wsp-text:%6$s;--wsp-muted:%7$s;--wsp-border:%8$s;' .
			'--wsp-btn-text:%9$s;--wsp-swatch-btn-active-bg:%1$s;--wsp-swatch-btn-active-color:%9$s;' .
			'--wsp-radius:%10$dpx;--wsp-inner-radius:%11$dpx;' .
			'}',
			esc_attr( $t['accent'] ),
			esc_attr( $t['accent_hover'] ),
			esc_attr( $t['secondary'] ),
			esc_attr( $t['surface'] ),
			esc_attr( $t['card_bg'] ),
			esc_attr( $t['text'] ),
			esc_attr( $t['muted'] ),
			esc_attr( $t['border'] ),
			esc_attr( $t['btn_text'] ),
			(int) $t['radius'],
			(int) $t['inner_radius']
		);

		// 2. AuraShop Archive, Smart Filter, Showcase & Quick-View Modal (:where() keeps 0-0-0 specificity so Elementor Style controls win!).
		$css .= sprintf(
			':where(.as-filter-widget,.as-archive-widget,.as-showcase-widget,.as-qv-modal,.as-filter-portal){' .
			'--as-accent:%1$s;--as-accent-hover:%2$s;--as-gold:%3$s;--as-gold-soft:%4$s;--as-gold-border:%5$s;' .
			'--as-surface:%6$s;--as-surface-warm:%7$s;--as-surface-subtle:%8$s;--as-card-bg:%6$s;' .
			'--as-text:%9$s;--as-text-muted:%10$s;--as-border:%11$s;--as-border-strong:%12$s;' .
			'--as-btn-text:%13$s;--as-stage-bg:%14$s;--as-radius:%15$dpx;--as-card-radius:%15$dpx;' .
			'--as-sc-accent:%1$s;--as-sc-gold:%3$s;--as-sc-card-bg:%6$s;--as-sc-title-text:%9$s;--as-sc-category-active:%1$s;--as-sc-category-active-text:%13$s;' .
			'}',
			esc_attr( $as_tokens['accent'] ),
			esc_attr( $as_tokens['accent_hover'] ),
			esc_attr( $as_tokens['secondary'] ),
			esc_attr( $as_tokens['secondary_soft'] ),
			esc_attr( $as_tokens['secondary_line'] ),
			esc_attr( $as_tokens['card_bg'] ),
			esc_attr( $as_tokens['surface'] ),
			esc_attr( $as_tokens['soft_surface'] ),
			esc_attr( $as_tokens['text'] ),
			esc_attr( $as_tokens['muted'] ),
			esc_attr( $as_tokens['border'] ),
			esc_attr( $as_tokens['border_strong'] ),
			esc_attr( $as_tokens['btn_text'] ),
			esc_attr( $as_tokens['stage_bg'] ),
			(int) $as_tokens['radius']
		);

		// 3. Veltron Luxury Showcase (`likadeo_ultimate_products`).
		$css .= sprintf(
			':where(.likadeo-prod-showcase-wrap){' .
			'--lk-accent:%1$s;--lk-gold:%2$s;--lk-card:%3$s;--lk-surface:%4$s;' .
			'--lk-text:%5$s;--lk-muted:%6$s;--lk-border:%7$s;--lk-btn-text:%8$s;--lk-radius:%9$dpx;' .
			'}',
			esc_attr( $as_tokens['accent'] ),
			esc_attr( $as_tokens['secondary'] ),
			esc_attr( $as_tokens['card_bg'] ),
			esc_attr( $as_tokens['surface'] ),
			esc_attr( $as_tokens['text'] ),
			esc_attr( $as_tokens['muted'] ),
			esc_attr( $as_tokens['border'] ),
			esc_attr( $as_tokens['btn_text'] ),
			(int) $as_tokens['radius']
		);

		// 3.5. Cart, Checkout, Account, Auth, Loyalty, Store Benefits & Growth Engine adaptive defaults (:where() keeps 0-0-0 specificity).
		$css .= sprintf(
			':where(.likadeo-cart-root,.wsp-co-shell,.wsp-ty-shell,.wsp-pay-shell,.wsp-acc-shell,.wsp-auth-wrap,.wsp-benefits-widget,.wsp-lp-portal,.wsp-ge-nudge,.wsp-ge-carousel-wrap){' .
			'--wsp-accent:%1$s;--wsp-accent-hover:%2$s;--wsp-secondary:%3$s;--wsp-surface:%4$s;--wsp-card-bg:%5$s;' .
			'--wsp-text:%6$s;--wsp-muted:%7$s;--wsp-border:%8$s;--wsp-btn-text:%9$s;--wsp-radius:%10$dpx;' .
			'--wsp-ge-accent:%1$s;--wsp-ge-gold:%3$s;--wsp-ge-surface:%4$s;--wsp-ge-border:%8$s;--wsp-ge-ink:%6$s;--wsp-ge-muted:%7$s;' .
			'--wsp-auth-accent:%1$s;--wsp-auth-ink:%6$s;--wsp-auth-bg:%5$s;' .
			'}',
			esc_attr( $t['accent'] ),
			esc_attr( $t['accent_hover'] ),
			esc_attr( $t['secondary'] ),
			esc_attr( $t['surface'] ),
			esc_attr( $t['card_bg'] ),
			esc_attr( $t['text'] ),
			esc_attr( $t['muted'] ),
			esc_attr( $t['border'] ),
			esc_attr( $t['btn_text'] ),
			(int) $t['radius']
		);

		// 4. Takeover Containers & Dark-Surface Coherence.
		$dark_t = ! empty( $as_tokens['is_dark_surface'] ) ? $as_tokens : ( ! empty( $t['is_dark_surface'] ) ? $t : null );
		if ( is_array( $dark_t ) ) {
			$css .= sprintf(
				':where(.wsp-takeover-container,.wsp-shop-hero-header){' .
				'background-color:%1$s;color:%2$s;' .
				'}' .
				':where(.wsp-takeover-container .wsp-shop-hero-title,.wsp-takeover-container .wsp-shop-hero-desc){color:%2$s;}' .
				':where(.as-filter-widget .as-filter-panel,.as-filter-widget .as-horiz-bar,.as-qv-dialog){background:%3$s;color:%4$s;border-color:%5$s;}',
				esc_attr( $dark_t['surface'] ),
				esc_attr( $dark_t['surface_ink'] ),
				esc_attr( $dark_t['card_bg'] ),
				esc_attr( $dark_t['text'] ),
				esc_attr( $dark_t['border'] )
			);
		}

		// Ensure primary solid buttons in AuraShop keep contrast with --as-btn-text without blocking Elementor overrides.
		$css .= ':where(.as-archive-widget .as-product-card:not(.as-cta-style-outline_hairline) .as-card-atc-btn,.as-archive-widget .as-product-card:not(.as-cta-style-outline_hairline) .as-ed-atc-btn,.as-archive-widget .as-cta-btn,.as-archive-widget .as-page-btn.is-active,.as-filter-widget .as-btn-apply-mobile,.as-archive-widget .as-load-more-btn){color:var(--as-btn-text,#ffffff);}';
		$css .= ':where(.as-archive-widget .as-product-card.as-cta-style-outline_hairline .as-card-atc-btn:not(:hover),.as-archive-widget .as-product-card.as-cta-style-outline_hairline .as-ed-atc-btn:not(:hover)){color:var(--as-text,#181715);background:transparent;}';
		$css .= ':where(.as-archive-widget .as-product-card.as-cta-style-outline_hairline .as-card-atc-btn:hover,.as-archive-widget .as-product-card.as-cta-style-outline_hairline .as-ed-atc-btn:hover){color:var(--as-btn-text,#ffffff);background:var(--as-accent,#181715);}';

		return $css;
	}
}
