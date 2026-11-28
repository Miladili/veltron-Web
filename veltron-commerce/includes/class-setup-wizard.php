<?php
/**
 * Magic Store Setup Wizard — 1-Click Industry-Tailored Configuration Engine.
 *
 * Guides store owners through picking an industry (Jewelry/Watches, Perfume/Cosmetics,
 * Grocery/Supermarket, Restaurant/Cafe, or Modern General), selecting ready-made multi-section
 * Elementor page blueprints, choosing product card designs & curated color palettes with live
 * WCAG contrast feedback, and atomically syncing every Veltron module + Elementor page.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Setup_Wizard {

	const MENU_SLUG  = 'wsp-setup-wizard';
	const NONCE_RUN  = 'wsp_run_magic_wizard';

	/**
	 * Register admin submenu & POST handler.
	 */
	public static function init(): void {
		if ( ! is_admin() ) {
			return;
		}
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 8 );
		add_action( 'admin_post_' . self::NONCE_RUN, array( __CLASS__, 'handle_apply_wizard' ) );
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
			__( 'Magic Setup Wizard — Veltron Commerce', 'wsp-elementor-product' ),
			__( 'Magic Setup Wizard', 'wsp-elementor-product' ),
			$cap,
			self::MENU_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Atomically apply an industry preset, page blueprint, card style & WCAG palette across all modules.
	 */
	public static function handle_apply_wizard(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_RUN );

		$vertical_id = isset( $_POST['vertical_id'] ) ? sanitize_key( (string) wp_unslash( $_POST['vertical_id'] ) ) : 'jewelry_luxury';
		$vertical    = Industry_Presets::get_vertical( $vertical_id );

		$page_style_id = isset( $_POST['wiz_page_style'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_page_style'] ) ) : '';
		$style_def     = Industry_Presets::get_page_style( $page_style_id, $vertical['id'] );
		$page_style_id = (string) ( $style_def['id'] ?? '' );

		$raw_palette = array(
			'accent'       => sanitize_hex_color( (string) wp_unslash( $_POST['accent_color'] ?? $vertical['accent'] ) ) ?: (string) $vertical['accent'],
			'accent_hover' => sanitize_hex_color( (string) wp_unslash( $_POST['accent_hover_color'] ?? $vertical['accent_hover'] ) ) ?: (string) $vertical['accent_hover'],
			'secondary'    => sanitize_hex_color( (string) wp_unslash( $_POST['secondary_color'] ?? $vertical['secondary'] ) ) ?: (string) $vertical['secondary'],
			'surface'      => sanitize_hex_color( (string) wp_unslash( $_POST['surface_color'] ?? $vertical['surface'] ) ) ?: (string) $vertical['surface'],
			'card_bg'      => sanitize_hex_color( (string) wp_unslash( $_POST['card_bg_color'] ?? $vertical['card_bg'] ) ) ?: (string) $vertical['card_bg'],
			'border'       => sanitize_hex_color( (string) wp_unslash( $_POST['border_color'] ?? ( $vertical['border'] ?? '#E5E7EB' ) ) ) ?: (string) ( $vertical['border'] ?? '#E5E7EB' ),
			'muted'        => sanitize_hex_color( (string) wp_unslash( $_POST['muted_color'] ?? ( $vertical['muted'] ?? '#64748B' ) ) ) ?: (string) ( $vertical['muted'] ?? '#64748B' ),
			'text'         => sanitize_hex_color( (string) wp_unslash( $_POST['text_color'] ?? $vertical['text'] ) ) ?: (string) $vertical['text'],
			'radius'       => max( 0, min( 32, absint( $_POST['border_radius'] ?? $vertical['radius'] ) ) ),
		);
		$derived = Industry_Presets::derive_palette_tokens( $raw_palette );

		$accent       = $derived['accent'];
		$accent_hover = $derived['accent_hover'];
		$secondary    = $derived['secondary'];
		$surface      = $derived['surface'];
		$card_bg      = $derived['card_bg'];
		$border       = $derived['border'];
		$muted        = $derived['muted'];
		$text         = $derived['text'];
		$btn_text     = $derived['btn_text'];
		$radius       = (int) $derived['radius'];

		$rest_layout = isset( $_POST['restaurant_card_layout'] ) ? sanitize_key( (string) wp_unslash( $_POST['restaurant_card_layout'] ) ) : 'restaurant_bistro';
		if ( ! in_array( $rest_layout, array( 'restaurant_bistro', 'menu_row' ), true ) ) {
			$rest_layout = 'restaurant_bistro';
		}

		$valid_cards = array_keys( Industry_Presets::get_card_design_presets() );
		$req_card    = isset( $_POST['wiz_card_design'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_card_design'] ) ) : '';
		if ( 'restaurant_bistro' === $vertical['id'] && isset( $_POST['restaurant_card_layout'] ) && '' === $req_card ) {
			$card_design = $rest_layout;
		} elseif ( '' !== $req_card && in_array( $req_card, $valid_cards, true ) ) {
			$card_design = $req_card;
		} else {
			$card_design = (string) ( $style_def['card_design'] ?? $vertical['card_design'] );
		}

		$showcase_style = ( 'restaurant_bistro' === $vertical['id'] && 'menu_row' === $card_design )
			? 'restaurant_bistro'
			: ( in_array( $card_design, array( 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' ), true )
				? $card_design
				: (string) ( $style_def['showcase_style'] ?? $vertical['showcase_style'] ) );

		$filter_design   = (string) ( $style_def['filter_design'] ?? $vertical['filter_design'] );
		$single_preset   = (string) ( $style_def['single_preset'] ?? $vertical['single_preset'] );
		$cart_preset     = (string) ( $style_def['cart_preset'] ?? $vertical['cart_preset'] );
		$checkout_preset = (string) ( $style_def['checkout_preset'] ?? ( $vertical['checkout_preset'] ?? 'atelier_gold' ) );
		$account_preset  = (string) ( $style_def['account_preset'] ?? $vertical['account_preset'] );
		$columns         = max( 2, min( 6, (int) ( $style_def['columns'] ?? $vertical['columns'] ) ) );

		$hover_effect = isset( $_POST['wiz_hover_effect'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_hover_effect'] ) ) : 'auto';
		if ( ! in_array( $hover_effect, array( 'auto', 'glint_sweep', 'lift_gold', 'elevate_shadow', 'subtle_border', 'zoom_soft', 'none' ), true ) ) {
			$hover_effect = 'auto';
		}
		$cta_style = isset( $_POST['wiz_cta_style'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_cta_style'] ) ) : 'auto';
		if ( ! in_array( $cta_style, array( 'auto', 'solid_accent', 'gold_foil', 'outline_hairline', 'pill_glass', 'icon_circle' ), true ) ) {
			$cta_style = 'auto';
		}
		$show_sku = ! empty( $_POST['wiz_show_sku'] ) ? 'yes' : 'no';

		$stepper_choice    = isset( $_POST['wiz_stepper_mode'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_stepper_mode'] ) ) : 'auto';
		$effective_stepper = ( 'yes' === $stepper_choice || 'no' === $stepper_choice ) ? $stepper_choice : (string) $vertical['stepper'];

		$gift_choice    = isset( $_POST['wiz_gift_mode'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_gift_mode'] ) ) : 'auto';
		$effective_gift = ( 'yes' === $gift_choice || 'no' === $gift_choice ) ? $gift_choice : (string) $vertical['gift_wrap'];

		$cart_layout = isset( $_POST['wiz_cart_layout'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_cart_layout'] ) ) : 'single_page';
		if ( ! in_array( $cart_layout, array( 'fast_2step', 'multistep', 'single_page' ), true ) ) {
			$cart_layout = 'single_page';
		}
		$co_layout = isset( $_POST['wiz_checkout_layout'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_checkout_layout'] ) ) : 'step_2_express';
		if ( ! in_array( $co_layout, array( 'step_2_express', 'step_3_luxury', 'modern_split' ), true ) ) {
			$co_layout = 'step_2_express';
		}

		$apply_single   = ! empty( $_POST['apply_single'] );
		$apply_aurashop = ! empty( $_POST['apply_aurashop'] );
		$apply_cart     = ! empty( $_POST['apply_cart'] );
		$apply_checkout = ! empty( $_POST['apply_checkout'] );
		$apply_showcase = ! empty( $_POST['apply_showcase'] );
		$apply_account  = ! empty( $_POST['apply_account'] );
		$apply_growth   = ! empty( $_POST['apply_growth'] );
		$apply_auth     = ! empty( $_POST['apply_auth'] );
		$create_tpl     = ! empty( $_POST['create_loop_template'] );
		$rebuild_index  = ! empty( $_POST['rebuild_index'] );
		$force_rebuild  = ! empty( $_POST['wiz_force_rebuild'] );
		$takeover_mode  = isset( $_POST['wiz_takeover_mode'] ) ? sanitize_key( (string) wp_unslash( $_POST['wiz_takeover_mode'] ) ) : 'auto';
		if ( ! in_array( $takeover_mode, array( 'auto', 'elementor', 'builtin', 'skip' ), true ) ) {
			$takeover_mode = 'auto';
		}

		update_option( 'wsp_auto_theme_palette', ! empty( $_POST['wiz_auto_theme_palette'] ) ? 'on' : 'off', false );

		// 1. Store active industry profile & WCAG-verified tokens.
		$profile = array(
			'vertical_id'     => $vertical['id'],
			'title'           => $vertical['title'],
			'page_style'      => $page_style_id,
			'accent'          => $accent,
			'accent_hover'    => $accent_hover,
			'secondary'       => $secondary,
			'surface'         => $surface,
			'card_bg'         => $card_bg,
			'border'          => $border,
			'muted'           => $muted,
			'text'            => $text,
			'btn_text'        => $btn_text,
			'border_radius'   => $radius,
			'card_design'     => $card_design,
			'showcase_style'  => $showcase_style,
			'filter_design'   => $filter_design,
			'cart_preset'     => $cart_preset,
			'checkout_preset' => $checkout_preset,
			'single_preset'   => $single_preset,
			'account_preset'  => $account_preset,
			'hover_effect'    => $hover_effect,
			'cta_style'       => $cta_style,
			'show_sku'        => $show_sku,
			'applied_at'      => gmdate( 'Y-m-d H:i:s' ),
		);
		update_option( Industry_Presets::OPTION_PROFILE, $profile, false );

		// 2. Sync Single Product & Global Theme Tokens (Elementor-first: enforce_global stays 'no' so widget overrides always work).
		if ( $apply_single && class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$gp = Admin_Hub::get_global_product_defaults();

			$gp['enforce_global']       = 'no';
			$gp['design_preset']        = $single_preset;
			$gp['gallery_aspect_ratio'] = (string) $vertical['aspect_ratio'];
			$gp['swatch_layout']        = (string) $vertical['swatch_layout'];
			$gp['accent_color']         = $accent;
			$gp['accent_hover_color']   = $accent_hover;
			$gp['surface_color']        = $card_bg;
			$gp['text_color']           = $text;
			$gp['border_radius']        = $radius;
			$gp['blend_white_bg']       = ! empty( $derived['is_dark_card'] ) ? 'no' : (string) $vertical['blend_white_bg'];
			$gp['show_gift_wrap']       = ( 'yes' === $effective_gift ) ? 'yes' : 'no';
			$gp['industry_vertical']    = $vertical['id'];
			Admin_Hub::save_global_product_defaults( $gp );
		}

		// 3. Sync AuraShop Archive, Showcase & Smart Filter.
		if ( $apply_aurashop && class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ) {
			$cur_as = Suites\AuraShop_Module::get_settings();
			$new_as = array_merge(
				$cur_as,
				array(
					'enforce_global'     => 'no',
					'card_design'        => $card_design,
					'filter_design'      => $filter_design,
					'showcase_style'     => $showcase_style,
					'columns_desktop'    => $columns,
					'accent_color'       => $accent,
					'gold_color'         => $secondary,
					'surface_color'      => $card_bg,
					'text_color'         => $text,
					'card_radius'        => (string) $radius,
					'simple_qty_stepper' => $effective_stepper,
					'show_domain_pills'  => (string) $vertical['domain_pills'],
					'active_vertical'    => (string) $vertical['id'],
				)
			);
			update_option( Suites\AuraShop_Module::OPTION_KEY, $new_as, false );
			Suites\AuraShop_Module::flush_settings_cache();
		}

		// 4. Sync Luxury Cart.
		if ( $apply_cart && class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ) {
			$cur_cart = Luxury_Cart::get_admin_config();
			$cur_cart['enforce_global']      = 'no';
			$cur_cart['cart_style_preset']   = $cart_preset;
			$cur_cart['cart_layout_mode']    = $cart_layout;
			$cur_cart['show_order_note']     = ( 'restaurant_bistro' === $vertical['id'] || 'perfume_atelier' === $vertical['id'] ) ? 'yes' : (string) ( $cur_cart['show_order_note'] ?? 'yes' );
			$cur_cart['show_cart_gift_wrap'] = ( 'yes' === $effective_gift ) ? 'yes' : 'no';
			$cur_cart['primary_color']       = $accent;
			$cur_cart['accent_color']        = $secondary;
			$cur_cart['custom_accent']       = $accent;
			$cur_cart['custom_secondary']    = $secondary;
			$cur_cart['btn_text_color']      = $btn_text;
			$cur_cart['stepper_active_bg']   = $accent;
			$cur_cart['stepper_active_text'] = $btn_text;
			$cur_cart['confirm_box_bg']      = $surface;
			$cur_cart['confirm_box_border']  = $border;
			$cur_cart['bg_color']            = ! empty( $derived['is_dark_surface'] ) ? $surface : '';
			$cur_cart['card_color']          = $card_bg;
			$cur_cart['custom_surface']      = $card_bg;
			$cur_cart['text_color']          = $text;
			$cur_cart['custom_text']         = $text;
			$cur_cart['border_color']        = $border;
			$cur_cart['muted_color']         = $muted;
			$cur_cart['card_radius']         = $radius;
			$cur_cart['btn_radius']          = max( 4, min( 50, $radius - 2 ) );
			Luxury_Cart::save_admin_config( $cur_cart );
		}

		// 5. Sync Luxury Showcase.
		if ( $apply_showcase && class_exists( __NAMESPACE__ . '\\Luxury_Showcase' ) ) {
			$cur_sc = Luxury_Showcase::get_admin_config();
			$cur_sc['enforce_global'] = 'no';
			$cur_sc['card_style']     = (string) $vertical['ls_style'];
			$cur_sc['stage_tone']     = ! empty( $derived['is_dark_card'] ) ? 'dark' : (string) $vertical['ls_mood'];
			$cur_sc['accent_color']   = $secondary;
			$cur_sc['cols_grid']      = (string) $columns;
			$cur_sc['show_qty_dock']  = $effective_stepper;
			Luxury_Showcase::save_admin_config( $cur_sc );
		}

		// 6. Sync Account Dashboard & Loyalty Tier Accents.
		if ( $apply_account && class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) ) {
			$cur_acc = Account_Dashboard::get_config();
			$cur_acc['enforce_global'] = 'no';
			$cur_acc['style_preset']   = $account_preset;
			$cur_acc['brand_gold']     = $secondary;
			$cur_acc['brand_ink']      = $text;
			$cur_acc['card_radius']    = $radius;
			Account_Dashboard::save_config( $cur_acc );
		}
		if ( ( $apply_account || $apply_growth ) && class_exists( __NAMESPACE__ . '\\Loyalty_Points' ) ) {
			$cur_lp = Loyalty_Points::get_config();
			if ( ! empty( $cur_lp['tiers'] ) && is_array( $cur_lp['tiers'] ) ) {
				foreach ( $cur_lp['tiers'] as $ti => $tr ) {
					if ( isset( $tr['key'] ) && 'gold' === $tr['key'] ) {
						$cur_lp['tiers'][ $ti ]['color'] = $secondary;
					} elseif ( isset( $tr['key'] ) && 'obsidian' === $tr['key'] ) {
						$cur_lp['tiers'][ $ti ]['color'] = $accent;
					}
				}
				Loyalty_Points::save_config( $cur_lp );
			}
		}

		// 6.5. Sync Checkout Studio complete design tokens & layout mode.
		if ( $apply_checkout && class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) ) {
			$cur_co = Checkout_Conversion::get_config();
			$cur_co['style_preset']    = $checkout_preset;
			$cur_co['layout_mode']     = $co_layout;
			$cur_co['accent_color']    = $accent;
			$cur_co['secondary_color'] = $secondary;
			$cur_co['surface_color']   = $surface;
			$cur_co['card_bg_color']   = $card_bg;
			$cur_co['border_color']    = $border;
			$cur_co['text_color']      = $text;
			$cur_co['muted_color']     = $muted;
			$cur_co['btn_txt_color']   = $btn_text;
			$cur_co['card_radius']     = $radius;
			$cur_co['btn_radius']      = max( 4, min( 50, $radius - 2 ) );
			Checkout_Conversion::save_config( $cur_co );
		}

		// 6.6. Sync Smart Recommendations / Growth Engine palette.
		if ( $apply_growth && class_exists( __NAMESPACE__ . '\\Smart_Recommendations' ) ) {
			$cur_rec = Smart_Recommendations::get_config();
			$cur_rec['palette_mode']  = 'auto_sync';
			$cur_rec['accent_color']  = $accent;
			$cur_rec['gold_color']    = $secondary;
			$cur_rec['surface_color'] = $surface;
			$cur_rec['border_color']  = $border;
			$cur_rec['ink_color']     = $text;
			$cur_rec['muted_color']   = $muted;
			Smart_Recommendations::save_config( $cur_rec );
		}

		// 6.7. Sync Auth Studio accent color.
		if ( $apply_auth && class_exists( __NAMESPACE__ . '\\Auth_Studio' ) ) {
			$cur_auth = Auth_Studio::get_config();
			$cur_auth['accent_color'] = $accent;
			Auth_Studio::save_config( $cur_auth );
		}

		// 7. Optionally create an editable Elementor Loop Card template with free WSP Loop Builder widgets.
		$tpl_id = 0;
		if ( $create_tpl ) {
			$tpl_id = self::create_starter_loop_template( $vertical, $derived, $card_design );
		}

		// 7.5. Auto-provision all 5 storefront pages & activate Storefront Takeover ahead of theme layouts.
		$built_pages = 0;
		if ( 'skip' !== $takeover_mode && class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
			$prov_res = Storefront_Builder::provision_all_surfaces(
				$takeover_mode,
				array(),
				array(
					'force_rebuild' => $force_rebuild,
					'page_style'    => $page_style_id,
					'overrides'     => array(
						'page_style'    => $page_style_id,
						'builtin_card'  => $card_design,
						'builtin_cols'  => (string) $columns,
						'filter_design' => $filter_design,
					),
				)
			);
			foreach ( $prov_res as $pr ) {
				if ( ! empty( $pr['ok'] ) ) {
					$built_pages++;
				}
			}
		}

		// 7.6. Sync all existing Elementor Storefront Builder widgets & flush Elementor CSS cache.
		if ( class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ) {
			$wiz_presets = array(
				'shop_archive'   => (string) $card_design,
				'single_product' => (string) $sp_preset,
				'cart'           => (string) $cart_preset,
				'checkout'       => (string) $checkout_preset,
				'my_account'     => (string) $account_preset,
			);
			foreach ( array( 'shop_archive', 'single_product', 'cart', 'checkout', 'my_account' ) as $wiz_surf ) {
				Storefront_Builder::sync_surface_widget_palette(
					$wiz_surf,
					$derived,
					(string) ( $wiz_presets[ $wiz_surf ] ?? '' )
				);
			}
		}

		// 8. Refresh Smart Index sample / flush AuraShop caches.
		if ( $rebuild_index && class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Smart_Extractor' ) ) {
			$extractor = Suites\AuraShop_Smart_Extractor::instance();
			$extractor->maybe_install_table();
			$extractor->purge_orphaned_rows();
			$prod_ids = get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'publish',
					'posts_per_page' => 40,
					'fields'         => 'ids',
					'no_found_rows'  => true,
				)
			);
			if ( is_array( $prod_ids ) ) {
				foreach ( $prod_ids as $pid ) {
					$extractor->index_single_product( (int) $pid );
				}
			}
		}

		set_transient(
			'wsp_wizard_notice_' . get_current_user_id(),
			array(
				'vertical'    => $vertical['title'],
				'page_style'  => (string) ( $style_def['title'] ?? ( $style_def['label'] ?? '' ) ),
				'tpl_id'      => $tpl_id,
				'built_pages' => $built_pages,
			),
			60
		);

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::MENU_SLUG . '&wsp_wizard_done=1' ) );
		exit;
	}

	/**
	 * Create a ready-to-edit Elementor Library template containing WSP Loop Card widgets
	 * styled specifically for the selected vertical, card preset, and WCAG-derived palette.
	 *
	 * @param array<string, mixed> $vertical    Industry config.
	 * @param array<string, mixed> $tokens      Derived palette tokens (`accent`, `secondary`, `card_bg`, `text`, `btn_text`, etc.).
	 * @param string               $card_design Selected card preset ID.
	 */
	public static function create_starter_loop_template( array $vertical, array $tokens, string $card_design = 'jewelry_crown' ): int {
		if ( ! post_type_exists( 'elementor_library' ) ) {
			return 0;
		}
		$uid = static function () {
			return substr( md5( uniqid( 'wsplp', true ) ), 0, 7 );
		};

		$accent       = (string) ( $tokens['accent'] ?? '#141416' );
		$accent_hover = (string) ( $tokens['accent_hover'] ?? '#27272a' );
		$secondary    = (string) ( $tokens['secondary'] ?? '#c5a059' );
		$card_bg      = (string) ( $tokens['card_bg'] ?? '#ffffff' );
		$text         = (string) ( $tokens['text'] ?? '#141416' );
		$btn_text     = (string) ( $tokens['btn_text'] ?? '#ffffff' );
		$border       = (string) ( $tokens['border'] ?? '#e5e7eb' );
		$soft_surf    = (string) ( $tokens['soft_surface'] ?? '#f8fafc' );
		$radius       = (int) ( $tokens['radius'] ?? 12 );

		$is_dark_card = ( 'obsidian_atelier' === $card_design ) || ! empty( $tokens['is_dark_card'] );
		if ( 'obsidian_atelier' === $card_design && empty( $tokens['is_dark_card'] ) ) {
			$card_bg   = '#151311';
			$text      = '#f8f4ed';
			$border    = 'rgba(212,175,55,0.34)';
			$soft_surf = '#241f19';
		}

		$title = sprintf(
			/* translators: 1: store vertical name, 2: card preset label */
			__( 'Veltron Commerce — %1$s (%2$s Loop Card)', 'wsp-elementor-product' ),
			(string) $vertical['title'],
			ucwords( str_replace( '_', ' ', $card_design ) )
		);

		$img_ratio = '4-5' === ( $vertical['aspect_ratio'] ?? '1-1' ) ? '4/5' : ( '4-3' === ( $vertical['aspect_ratio'] ?? '1-1' ) ? '4/3' : '1/1' );
		$atc_mode  = ( 'yes' === ( $vertical['stepper'] ?? 'no' ) ) ? 'qty_stepper' : 'full_btn';

		$card_elements = array(
			array(
				'id'         => $uid(),
				'elType'     => 'widget',
				'widgetType' => 'wsp_loop_image',
				'settings'   => array(
					'image_ratio'   => $img_ratio,
					'hover_swap'    => 'yes',
					'show_badges'   => 'yes',
					'blend_white'   => $is_dark_card ? '' : 'yes',
					'border_radius' => array( 'unit' => 'px', 'size' => max( 4, $radius - 4 ) ),
				),
			),
			array(
				'id'         => $uid(),
				'elType'     => 'widget',
				'widgetType' => 'wsp_loop_meta',
				'settings'   => array(
					'meta_source' => ( 'yes' === ( $vertical['domain_pills'] ?? 'no' ) || in_array( (string) ( $vertical['id'] ?? '' ), array( 'jewelry_luxury', 'lighter_vape' ), true ) ) ? 'domain_pills' : 'category',
					'pill_bg'     => $soft_surf,
					'pill_color'  => $is_dark_card ? $secondary : $accent,
				),
			),
			array(
				'id'         => $uid(),
				'elType'     => 'widget',
				'widgetType' => 'wsp_loop_title',
				'settings'   => array(
					'title_color'       => $text,
					'title_hover_color' => $secondary,
				),
			),
			array(
				'id'         => $uid(),
				'elType'     => 'widget',
				'widgetType' => 'wsp_loop_price',
				'settings'   => array(
					'price_color' => $text,
					'sale_color'  => $secondary,
				),
			),
			array(
				'id'         => $uid(),
				'elType'     => 'widget',
				'widgetType' => 'wsp_loop_swatches',
				'settings'   => array(
					'swatch_style' => ( 'perfume_atelier' === ( $vertical['id'] ?? '' ) ) ? 'pill' : 'ring',
				),
			),
			array(
				'id'         => $uid(),
				'elType'     => 'widget',
				'widgetType' => 'wsp_loop_atc',
				'settings'   => array(
					'atc_layout'   => $atc_mode,
					'btn_bg'       => $accent,
					'btn_hover_bg' => $accent_hover,
					'btn_color'    => $btn_text,
				),
			),
		);

		$use_containers = class_exists( __NAMESPACE__ . '\\Storefront_Builder' ) ? Storefront_Builder::use_elementor_containers() : true;
		$box_settings   = array(
			'background_background' => 'classic',
			'background_color'      => $card_bg,
			'border_border'         => 'solid',
			'border_width'          => array( 'unit' => 'px', 'top' => '1', 'right' => '1', 'bottom' => '1', 'left' => '1', 'isLinked' => true ),
			'border_color'          => ( 'jewelry_crown' === $card_design ) ? $secondary : $border,
			'border_radius'         => array( 'unit' => 'px', 'top' => (string) $radius, 'right' => (string) $radius, 'bottom' => (string) $radius, 'left' => (string) $radius, 'isLinked' => true ),
			'padding'               => array( 'unit' => 'px', 'top' => '14', 'right' => '14', 'bottom' => '14', 'left' => '14', 'isLinked' => true ),
		);

		if ( $use_containers ) {
			$root_container = array(
				array(
					'id'       => $uid(),
					'elType'   => 'container',
					'isInner'  => false,
					'settings' => array_merge( array( 'flex_direction' => 'column' ), $box_settings ),
					'elements' => $card_elements,
				),
			);
		} else {
			$root_container = array(
				array(
					'id'       => $uid(),
					'elType'   => 'section',
					'isInner'  => false,
					'settings' => array( 'layout' => 'boxed' ),
					'elements' => array(
						array(
							'id'       => $uid(),
							'elType'   => 'column',
							'isInner'  => false,
							'settings' => array( '_column_size' => 100 ),
							'elements' => $card_elements,
						),
					),
				),
			);
		}

		$post_id = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_type'   => 'elementor_library',
				'post_status' => 'publish',
				'meta_input'  => array(
					'_elementor_edit_mode'     => 'builder',
					'_elementor_template_type' => 'section',
					'_elementor_version'       => defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.25.0',
					'_elementor_data'          => wp_slash( (string) wp_json_encode( $root_container ) ),
				),
			)
		);

		return is_wp_error( $post_id ) ? 0 : (int) $post_id;
	}

	/**
	 * Human-readable feature tags shown on each store-type card.
	 *
	 * @return array<string, string[]>
	 */
	private static function get_friendly_pills(): array {
		return array(
			'jewelry_luxury'    => array(
				__( '8 Curated Luxury Palettes', 'wsp-elementor-product' ),
				__( '4 Jewelry Card Styles', 'wsp-elementor-product' ),
				__( '4 Page Blueprints', 'wsp-elementor-product' ),
			),
			'perfume_atelier'   => array(
				__( '3 Olfactive Palettes', 'wsp-elementor-product' ),
				__( '4:5 Portrait Bottle Frame', 'wsp-elementor-product' ),
				__( 'Scent Notes & Volume', 'wsp-elementor-product' ),
			),
			'grocery_fresh'     => array(
				__( 'Quick +/- Stepper', 'wsp-elementor-product' ),
				__( 'Weight & Diet Badges', 'wsp-elementor-product' ),
				__( '3 Market Palettes', 'wsp-elementor-product' ),
			),
			'restaurant_bistro' => array(
				__( 'Menu Row & Bistro Grid', 'wsp-elementor-product' ),
				__( 'Prep Time & Spicy Tags', 'wsp-elementor-product' ),
				__( '3 Culinary Palettes', 'wsp-elementor-product' ),
			),
			'modern_general'    => array(
				__( 'Clean & Dark Palettes', 'wsp-elementor-product' ),
				__( 'Instant Sidebar Filter', 'wsp-elementor-product' ),
				__( 'Glass & Editorial Cards', 'wsp-elementor-product' ),
			),
			'lighter_vape'      => array(
				__( 'Pod Kits, Coils & Lighters', 'wsp-elementor-product' ),
				__( 'mAh / Ohm / Puffs / Flame', 'wsp-elementor-product' ),
				__( '4 Smoked & Ember Palettes', 'wsp-elementor-product' ),
			),
		);
	}

	/**
	 * Render the 4-Step Interactive Windowed Magic Setup Wizard inside wp-admin.
	 */
	public static function render_admin_page(): void {
		$verticals       = Industry_Presets::get_verticals();
		$active          = Industry_Presets::get_active_profile();
		$all_blueprints  = Industry_Presets::get_page_style_presets();
		$card_presets    = Industry_Presets::get_card_design_presets();
		$site_palette    = class_exists( __NAMESPACE__ . '\\Environment_Detector' )
			? Environment_Detector::detect_site_theme_palette()
			: array( 'detected' => false );
		$auto_theme_sync = ( 'off' !== get_option( 'wsp_auto_theme_palette', 'on' ) );
		$cur_id          = (string) ( $active['vertical_id'] ?? ( ! empty( $active['applied_at'] ) ? 'jewelry_luxury' : 'modern_general' ) );
		if ( ! isset( $verticals[ $cur_id ] ) ) {
			$cur_id = 'modern_general';
		}
		$cur_v           = $verticals[ $cur_id ];
		$cur_blueprints  = Industry_Presets::get_page_style_presets( $cur_id );
		$cur_bp_id       = (string) ( $active['page_style'] ?? key( $cur_blueprints ) );
		if ( ! isset( $cur_blueprints[ $cur_bp_id ] ) ) {
			$cur_bp_id = (string) key( $cur_blueprints );
		}
		$cur_card_id     = (string) ( $active['card_design'] ?? $cur_v['card_design'] );
		$friendly_pills  = self::get_friendly_pills();
		$notice          = get_transient( 'wsp_wizard_notice_' . get_current_user_id() );
		if ( $notice ) {
			delete_transient( 'wsp_wizard_notice_' . get_current_user_id() );
		}
		$done_flag = is_array( $notice ) && ! empty( $notice['vertical'] );
		$auto_open = ! $done_flag && ! isset( $_GET['wsp_wizard_done'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$sample_meta = array(
			'jewelry_luxury'    => array(
				'p1'  => __( '18K Solid Gold', 'wsp-elementor-product' ),
				'p2'  => __( 'Certified VVS1', 'wsp-elementor-product' ),
				't'   => __( 'Solitaire Halo Diamond Ring', 'wsp-elementor-product' ),
				'sku' => 'REF. LK-18K-04',
			),
			'perfume_atelier'   => array(
				'p1'  => __( 'EDP · 100ml', 'wsp-elementor-product' ),
				'p2'  => __( 'Woody · Oud', 'wsp-elementor-product' ),
				't'   => __( 'Maison Amber Extrait', 'wsp-elementor-product' ),
				'sku' => 'REF. PF-100',
			),
			'grocery_fresh'     => array(
				'p1'  => __( '500g · Organic', 'wsp-elementor-product' ),
				'p2'  => __( 'Farm Fresh', 'wsp-elementor-product' ),
				't'   => __( 'Organic Hass Avocados', 'wsp-elementor-product' ),
				'sku' => 'SKU 4081',
			),
			'restaurant_bistro' => array(
				'p1'  => __( '18 min · Hot', 'wsp-elementor-product' ),
				'p2'  => __( 'Chef Special', 'wsp-elementor-product' ),
				't'   => __( 'Wood-Fired Truffle Pizza', 'wsp-elementor-product' ),
				'sku' => 'MENU #12',
			),
			'modern_general'    => array(
				'p1'  => __( 'Express Ship', 'wsp-elementor-product' ),
				'p2'  => __( 'Bestseller', 'wsp-elementor-product' ),
				't'   => __( 'Minimalist Ceramic Vessel', 'wsp-elementor-product' ),
				'sku' => 'MOD-08',
			),
			'lighter_vape'      => array(
				'p1'  => __( '1000 mAh · 0.8 Ω', 'wsp-elementor-product' ),
				'p2'  => __( 'Windproof / USB-C', 'wsp-elementor-product' ),
				't'   => __( 'Brushed Brass Pod & Torch Lighter', 'wsp-elementor-product' ),
				'sku' => 'REF. LV-808',
			),
		);
		$cur_sample = $sample_meta[ $cur_id ] ?? $sample_meta['modern_general'];
		$use_site_fallback = empty( $active['applied_at'] ) && $auto_theme_sync && ! empty( $site_palette['detected'] );
		$cur_accent = (string) ( $active['accent'] ?? ( $use_site_fallback ? $site_palette['accent'] : $cur_v['accent'] ) );
		$cur_hover  = (string) ( $active['accent_hover'] ?? ( $use_site_fallback ? $site_palette['accent_hover'] : $cur_v['accent_hover'] ) );
		$cur_sec    = (string) ( $active['secondary'] ?? ( $use_site_fallback ? $site_palette['secondary'] : $cur_v['secondary'] ) );
		$cur_surf   = (string) ( $active['surface'] ?? ( $use_site_fallback ? $site_palette['surface'] : $cur_v['surface'] ) );
		$cur_card   = (string) ( $active['card_bg'] ?? ( $use_site_fallback ? $site_palette['card_bg'] : $cur_v['card_bg'] ) );
		$cur_text   = (string) ( $active['text'] ?? ( $use_site_fallback ? $site_palette['text'] : $cur_v['text'] ) );
		$cur_border = (string) ( $active['border'] ?? ( $use_site_fallback ? $site_palette['border'] : ( $cur_v['border'] ?? '#E7DFD3' ) ) );
		$cur_muted  = (string) ( $active['muted'] ?? ( $use_site_fallback ? $site_palette['muted'] : ( $cur_v['muted'] ?? '#6E6459' ) ) );
		$cur_rad    = absint( $active['border_radius'] ?? $cur_v['radius'] );
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::MENU_SLUG ); ?>

			<?php if ( $done_flag ) : ?>
				<div class="wsp-hub-notice is-success">
					<strong>✨ <?php esc_html_e( 'Magic Setup Applied!', 'wsp-elementor-product' ); ?></strong>
					<?php
					echo esc_html(
						sprintf(
							/* translators: 1: vertical title, 2: blueprint label */
							__( 'Your store palette, WCAG contrast tokens, product cards, filters, and multi-section Elementor layouts are now configured for %1$s (%2$s).', 'wsp-elementor-product' ),
							(string) $notice['vertical'],
							(string) ( $notice['page_style'] ?? '' )
						)
					);
					?>
					<?php if ( ! empty( $notice['built_pages'] ) ) : ?>
						— <a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Template_Manager::MENU_SLUG ) ); ?>">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %d: number of activated storefront surfaces */
									__( '%d Store Pages Built & Activated (Manage / Edit with Elementor →)', 'wsp-elementor-product' ),
									absint( $notice['built_pages'] )
								)
							);
							?>
						</a>
					<?php endif; ?>
					<?php if ( ! empty( $notice['tpl_id'] ) ) : ?>
						— <a href="<?php echo esc_url( admin_url( 'post.php?post=' . absint( $notice['tpl_id'] ) . '&action=elementor' ) ); ?>" target="_blank" rel="noopener noreferrer">
							<?php esc_html_e( 'Edit Starter Loop Card in Elementor →', 'wsp-elementor-product' ); ?>
						</a>
					<?php endif; ?>
				</div>
			<?php endif; ?>

			<!-- Launcher / Overview Surface Behind the Modal Window -->
			<section class="wsp-hub-card wsp-wiz-launcher-card">
				<div class="wsp-wiz-launcher-body">
					<div class="wsp-wiz-launcher-badge">✨ <?php esc_html_e( 'Guided 4-Step Store Architect', 'wsp-elementor-product' ); ?></div>
					<h2><?php esc_html_e( 'Design Ready-Made Multi-Section Pages, Cards & Luxury Palettes in 60 Seconds', 'wsp-elementor-product' ); ?></h2>
					<p><?php esc_html_e( 'Pick your store type, choose from curated multi-section Elementor blueprints (Hero + Trust Strip + Carousels + Smart Filter), select your product card style and color mood with automatic WCAG contrast protection, and apply across your entire store in one click.', 'wsp-elementor-product' ); ?></p>

					<div class="wsp-wiz-current-pill-row">
						<div class="wsp-wiz-cur-item">
							<span><?php esc_html_e( 'Active Store Type:', 'wsp-elementor-product' ); ?></span>
							<strong><?php echo esc_html( (string) $cur_v['icon'] . ' ' . (string) $cur_v['title'] ); ?></strong>
						</div>
						<div class="wsp-wiz-cur-item">
							<span><?php esc_html_e( 'Brand Colors:', 'wsp-elementor-product' ); ?></span>
							<span class="wsp-wiz-cur-dots">
								<i style="background:<?php echo esc_attr( $cur_accent ); ?>;"></i>
								<i style="background:<?php echo esc_attr( $cur_sec ); ?>;"></i>
								<i style="background:<?php echo esc_attr( $cur_surf ); ?>;"></i>
								<i style="background:<?php echo esc_attr( $cur_card ); ?>;"></i>
							</span>
						</div>
						<div class="wsp-wiz-cur-item">
							<span><?php esc_html_e( 'Card Preset:', 'wsp-elementor-product' ); ?></span>
							<strong><?php echo esc_html( (string) ( $card_presets[ $cur_card_id ]['title'] ?? ( $card_presets[ $cur_card_id ]['label'] ?? $cur_card_id ) ) ); ?></strong>
						</div>
					</div>

					<div class="wsp-wiz-launcher-actions">
						<button type="button" class="button button-primary button-hero" id="wsp_wiz_open_modal_btn">
							✨ <?php esc_html_e( 'Launch Step-by-Step Setup Window', 'wsp-elementor-product' ); ?>
						</button>
						<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . Template_Manager::MENU_SLUG ) ); ?>" class="button button-secondary button-hero">
							<?php esc_html_e( 'Manage Built Store Pages →', 'wsp-elementor-product' ); ?>
						</a>
					</div>
				</div>
			</section>

			<!-- Interactive Stepped Modal Window -->
			<div class="wsp-wiz-modal-backdrop <?php echo $auto_open ? 'is-open' : ''; ?>" id="wsp_wiz_modal" role="dialog" aria-modal="true" aria-labelledby="wsp_wiz_modal_title">
				<div class="wsp-wiz-modal-window">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-wizard-shell" id="wsp-magic-wizard-form">
						<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_RUN ); ?>" />
						<?php wp_nonce_field( self::NONCE_RUN ); ?>
						<input type="hidden" name="vertical_id" id="wsp_wiz_vertical_id" value="<?php echo esc_attr( $cur_id ); ?>" />
						<input type="hidden" name="wiz_page_style" id="wsp_wiz_page_style" value="<?php echo esc_attr( $cur_bp_id ); ?>" />

						<!-- Window Top Header & 4-Step Progress Bar -->
						<div class="wsp-wiz-modal-header">
							<div class="wsp-wiz-modal-title-row">
								<div class="wsp-wiz-modal-title-group">
									<span class="wsp-wiz-modal-sparkle" aria-hidden="true">✨</span>
									<div>
										<h2 id="wsp_wiz_modal_title"><?php esc_html_e( 'Magic Store Setup Wizard', 'wsp-elementor-product' ); ?></h2>
										<p id="wsp_wiz_modal_subtitle"><?php esc_html_e( 'Ready-made multi-section pages, product card styles & contrast-verified palettes', 'wsp-elementor-product' ); ?></p>
									</div>
								</div>
								<button type="button" class="wsp-wiz-modal-close" id="wsp_wiz_close_modal_btn" aria-label="<?php esc_attr_e( 'Close setup window', 'wsp-elementor-product' ); ?>">×</button>
							</div>

							<ol class="wsp-wiz-stepper-bar" id="wsp_wiz_stepper_bar">
								<li class="is-active" data-wiz-goto="1">
									<span class="wsp-wiz-step-num">1</span>
									<span class="wsp-wiz-step-lbl"><?php esc_html_e( 'Store Type', 'wsp-elementor-product' ); ?></span>
								</li>
								<li data-wiz-goto="2">
									<span class="wsp-wiz-step-num">2</span>
									<span class="wsp-wiz-step-lbl"><?php esc_html_e( 'Pages, Cards & Colors', 'wsp-elementor-product' ); ?></span>
								</li>
								<li data-wiz-goto="3">
									<span class="wsp-wiz-step-num">3</span>
									<span class="wsp-wiz-step-lbl"><?php esc_html_e( 'Store Sections', 'wsp-elementor-product' ); ?></span>
								</li>
								<li data-wiz-goto="4">
									<span class="wsp-wiz-step-num">4</span>
									<span class="wsp-wiz-step-lbl"><?php esc_html_e( 'Review & Apply', 'wsp-elementor-product' ); ?></span>
								</li>
							</ol>
						</div>

						<!-- Window Body -->
						<div class="wsp-wiz-modal-body">

							<!-- STEP 1: Store Type Question -->
							<div class="wsp-wiz-pane is-active" data-wiz-pane="1">
								<div class="wsp-wiz-q-head">
									<span class="wsp-wiz-step-badge"><?php esc_html_e( 'Question 1 of 4', 'wsp-elementor-product' ); ?></span>
									<h3><?php esc_html_e( 'What kind of products do you sell in your store?', 'wsp-elementor-product' ); ?></h3>
									<p><?php esc_html_e( 'Your selection loads tailored Elementor page blueprints, card designs, smart filters, and curated light & dark color palettes.', 'wsp-elementor-product' ); ?></p>
								</div>

								<div class="wsp-wiz-industry-grid">
									<?php foreach ( $verticals as $vid => $v ) : ?>
										<?php
										$is_sel = ( $vid === $cur_id );
										$pills  = $friendly_pills[ $vid ] ?? array();
										?>
										<button
											type="button"
											class="wsp-wiz-ind-card <?php echo $is_sel ? 'is-selected' : ''; ?>"
											data-wsp-wiz-vertical="<?php echo esc_attr( $vid ); ?>"
											data-wsp-wiz-payload="<?php echo esc_attr( (string) wp_json_encode( $v ) ); ?>"
										>
											<span class="wsp-wiz-ind-top">
												<span class="wsp-wiz-ind-icon"><?php echo esc_html( (string) $v['icon'] ); ?></span>
												<span class="wsp-wiz-ind-swatches">
													<i style="background:<?php echo esc_attr( (string) $v['accent'] ); ?>;"></i>
													<i style="background:<?php echo esc_attr( (string) $v['secondary'] ); ?>;"></i>
													<i style="background:<?php echo esc_attr( (string) $v['surface'] ); ?>;"></i>
												</span>
											</span>
											<strong><?php echo esc_html( (string) $v['title'] ); ?></strong>
											<small><?php echo esc_html( (string) $v['subtitle'] ); ?></small>
											<?php if ( ! empty( $pills ) ) : ?>
												<span class="wsp-wiz-ind-pills">
													<?php foreach ( $pills as $pill_txt ) : ?>
														<span><?php echo esc_html( $pill_txt ); ?></span>
													<?php endforeach; ?>
												</span>
											<?php endif; ?>
										</button>
									<?php endforeach; ?>
								</div>
							</div>

							<!-- STEP 2: Page Blueprint, Card Preset, Color Mood & Live WCAG Preview -->
							<div class="wsp-wiz-pane" data-wiz-pane="2">
								<div class="wsp-wiz-q-head">
									<span class="wsp-wiz-step-badge"><?php esc_html_e( 'Question 2 of 4', 'wsp-elementor-product' ); ?></span>
									<h3><?php esc_html_e( 'Choose Your Elementor Page Layout, Card Design & Palette', 'wsp-elementor-product' ); ?></h3>
									<p id="wsp_wiz_step2_context"><?php esc_html_e( 'Select a multi-section Elementor page layout, fine-tune your product card style, and pick a curated color mood or customize every color below.', 'wsp-elementor-product' ); ?></p>
								</div>

								<!-- Ready-Made Multi-Section Page Blueprints -->
								<div class="wsp-wiz-bp-section">
									<label class="wsp-wiz-section-lbl">✨ <?php esc_html_e( '1. Ready-Made Elementor Page Style (Multi-Section Architecture)', 'wsp-elementor-product' ); ?></label>
									<div class="wsp-wiz-blueprint-grid" id="wsp_wiz_blueprint_list">
										<?php foreach ( $cur_blueprints as $bp_id => $bp_data ) : ?>
											<button
												type="button"
												class="wsp-wiz-bp-card <?php echo $bp_id === $cur_bp_id ? 'is-selected' : ''; ?>"
												data-wsp-wiz-bp="<?php echo esc_attr( $bp_id ); ?>"
												data-wsp-wiz-bp-payload="<?php echo esc_attr( (string) wp_json_encode( $bp_data ) ); ?>"
											>
												<span class="wsp-wiz-bp-head">
													<strong><?php echo esc_html( (string) ( $bp_data['title'] ?? ( $bp_data['label'] ?? $bp_id ) ) ); ?></strong>
													<?php if ( ! empty( $bp_data['prefers_dark'] ) ) : ?>
														<span class="wsp-wiz-bp-tag is-dark"><?php esc_html_e( 'Dark', 'wsp-elementor-product' ); ?></span>
													<?php endif; ?>
												</span>
												<small><?php echo esc_html( (string) ( $bp_data['desc'] ?? ( $bp_data['description'] ?? '' ) ) ); ?></small>
											</button>
										<?php endforeach; ?>
									</div>
								</div>

								<!-- Card Preset & Storefront Behaviour -->
								<div class="wsp-wiz-dynamic-q">
									<div class="wsp-hub-form-grid">
										<div class="wsp-hub-field">
											<label for="wsp_wiz_card_design"><?php esc_html_e( 'Product Card Style', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_card_design" name="wiz_card_design">
												<?php foreach ( $card_presets as $cid => $cdata ) : ?>
													<option value="<?php echo esc_attr( $cid ); ?>" <?php selected( $cur_card_id, $cid ); ?>>
														<?php echo esc_html( (string) ( $cdata['title'] ?? ( $cdata['label'] ?? $cid ) ) ); ?>
													</option>
												<?php endforeach; ?>
											</select>
										</div>

										<div class="wsp-hub-field">
											<label for="wsp_wiz_hover_effect"><?php esc_html_e( 'Card Hover Animation', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_hover_effect" name="wiz_hover_effect">
												<option value="auto"><?php esc_html_e( 'Auto (Matched to Card Style)', 'wsp-elementor-product' ); ?></option>
												<option value="glint_sweep"><?php esc_html_e( 'Couture Gold Sheen Sweep + Lift', 'wsp-elementor-product' ); ?></option>
												<option value="lift_gold"><?php esc_html_e( 'Soft Lift + Gold Hairline Border', 'wsp-elementor-product' ); ?></option>
												<option value="elevate_shadow"><?php esc_html_e( 'Deep Floating Shadow', 'wsp-elementor-product' ); ?></option>
												<option value="subtle_border"><?php esc_html_e( 'Crisp Hairline Border Highlight', 'wsp-elementor-product' ); ?></option>
											</select>
										</div>

										<div class="wsp-hub-field">
											<label for="wsp_wiz_cta_style"><?php esc_html_e( 'Add-to-Cart Button Style', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_cta_style" name="wiz_cta_style">
												<option value="auto"><?php esc_html_e( 'Auto (Matched to Card Style)', 'wsp-elementor-product' ); ?></option>
												<option value="gold_foil"><?php esc_html_e( 'Brushed Gold Gradient', 'wsp-elementor-product' ); ?></option>
												<option value="solid_accent"><?php esc_html_e( 'Solid Brand Accent', 'wsp-elementor-product' ); ?></option>
												<option value="outline_hairline"><?php esc_html_e( 'Hairline Luxury Outline', 'wsp-elementor-product' ); ?></option>
												<option value="pill_glass"><?php esc_html_e( 'Frosted Pill Capsule', 'wsp-elementor-product' ); ?></option>
											</select>
										</div>

										<div class="wsp-hub-field" id="wsp_wiz_rest_layout_wrap" <?php echo 'restaurant_bistro' === $cur_id ? '' : 'hidden'; ?>>
											<label for="wsp_wiz_rest_layout"><?php esc_html_e( 'How should dishes appear on the menu?', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_rest_layout" name="restaurant_card_layout">
												<option value="restaurant_bistro" <?php selected( $cur_card_id, 'restaurant_bistro' ); ?>><?php esc_html_e( 'Visual Photo Cards (Grid)', 'wsp-elementor-product' ); ?></option>
												<option value="menu_row" <?php selected( $cur_card_id, 'menu_row' ); ?>><?php esc_html_e( 'Horizontal Food Menu Rows (Delivery App Style)', 'wsp-elementor-product' ); ?></option>
											</select>
										</div>

										<div class="wsp-hub-field" id="wsp_wiz_stepper_q_wrap">
											<label for="wsp_wiz_stepper_mode"><?php esc_html_e( 'Card Quantity Behavior', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_stepper_mode" name="wiz_stepper_mode">
												<option value="auto"><?php esc_html_e( 'Recommended for my store type', 'wsp-elementor-product' ); ?></option>
												<option value="yes"><?php esc_html_e( 'Show instant + / - quantity buttons on cards', 'wsp-elementor-product' ); ?></option>
												<option value="no"><?php esc_html_e( 'Classic single Add to Cart button', 'wsp-elementor-product' ); ?></option>
											</select>
										</div>

										<div class="wsp-hub-field" id="wsp_wiz_gift_q_wrap">
											<label for="wsp_wiz_gift_mode"><?php esc_html_e( 'Gift Box & Greeting Card Options', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_gift_mode" name="wiz_gift_mode">
												<option value="auto"><?php esc_html_e( 'Recommended for my store type', 'wsp-elementor-product' ); ?></option>
												<option value="yes"><?php esc_html_e( 'Yes — Enable Gift Wrapping & Cards', 'wsp-elementor-product' ); ?></option>
												<option value="no"><?php esc_html_e( 'No — Keep product & cart clean', 'wsp-elementor-product' ); ?></option>
											</select>
										</div>

										<div class="wsp-hub-field">
											<label for="wsp_wiz_cart_layout"><?php esc_html_e( 'Shopping Cart Flow', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_cart_layout" name="wiz_cart_layout">
												<option value="single_page" selected><?php esc_html_e( '1-Page Boutique Split Cart (Recommended)', 'wsp-elementor-product' ); ?></option>
												<option value="fast_2step"><?php esc_html_e( 'Fast 2-Step Express Cart', 'wsp-elementor-product' ); ?></option>
												<option value="multistep"><?php esc_html_e( '4-Step Guided Luxury Cart', 'wsp-elementor-product' ); ?></option>
											</select>
										</div>

										<div class="wsp-hub-field">
											<label for="wsp_wiz_checkout_layout"><?php esc_html_e( 'Checkout Page Flow', 'wsp-elementor-product' ); ?></label>
											<select id="wsp_wiz_checkout_layout" name="wiz_checkout_layout">
												<option value="step_2_express" selected><?php esc_html_e( 'Fast 2-Step Express Checkout (Recommended)', 'wsp-elementor-product' ); ?></option>
												<option value="step_3_luxury"><?php esc_html_e( '3-Step Guided Luxury Checkout', 'wsp-elementor-product' ); ?></option>
												<option value="modern_split"><?php esc_html_e( '1-Page Modern Split Checkout', 'wsp-elementor-product' ); ?></option>
											</select>
										</div>

										<div class="wsp-hub-field" style="justify-content:flex-end;">
											<label style="display:flex;align-items:center;gap:8px;cursor:pointer;min-height:38px;">
												<input type="checkbox" id="wsp_wiz_show_sku" name="wiz_show_sku" value="1" <?php checked( 'jewelry_luxury' === $cur_id || 'yes' === ( $active['show_sku'] ?? '' ) ); ?> />
												<span><?php esc_html_e( 'Show Reference / SKU Code (e.g. REF. 18K-04)', 'wsp-elementor-product' ); ?></span>
											</label>
										</div>
									</div>
								</div>

								<div class="wsp-wiz-step2-grid">
									<div class="wsp-wiz-controls-col">
										<?php if ( ! empty( $site_palette['detected'] ) ) : ?>
											<?php
											$site_var_payload = array(
												'label'        => sprintf( __( 'Active Website Theme (%s)', 'wsp-elementor-product' ), (string) ( $site_palette['theme_name'] ?? '' ) ),
												'accent'       => (string) ( $site_palette['accent'] ?? '#18181B' ),
												'accent_hover' => (string) ( $site_palette['accent_hover'] ?? '#27272A' ),
												'secondary'    => (string) ( $site_palette['secondary'] ?? '#18181B' ),
												'surface'      => (string) ( $site_palette['surface'] ?? '#F8FAFC' ),
												'card_bg'      => (string) ( $site_palette['card_bg'] ?? '#FFFFFF' ),
												'text'         => (string) ( $site_palette['text'] ?? '#18181B' ),
												'border'       => (string) ( $site_palette['border'] ?? '#E2E8F0' ),
												'muted'        => (string) ( $site_palette['muted'] ?? '#64748B' ),
											);
											?>
											<div class="wsp-wiz-theme-detect-box" style="margin-bottom:14px;padding:12px 14px;border-radius:12px;border:1px solid #d5e3f5;background:linear-gradient(135deg,#f8fbff 0%,#f1f6fc 100%);display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;">
												<div>
													<strong style="display:block;font-size:12.5px;color:#0f172a;">🎨 <?php echo esc_html( sprintf( __( 'Detected Website Palette: %s', 'wsp-elementor-product' ), (string) ( $site_palette['theme_name'] ?? 'Active Theme' ) ) ); ?></strong>
													<small style="display:block;font-size:11px;color:#475569;"><?php echo esc_html( sprintf( __( 'Extracted from: %s', 'wsp-elementor-product' ), (string) ( $site_palette['source_label'] ?? '' ) ) ); ?></small>
													<label style="display:inline-flex;align-items:center;gap:6px;margin-top:6px;font-size:11.5px;color:#334155;cursor:pointer;">
														<input type="checkbox" name="wiz_auto_theme_palette" value="1" <?php checked( $auto_theme_sync ); ?> />
														<span><?php esc_html_e( 'Auto-inherit website theme colors on fresh/unconfigured surfaces', 'wsp-elementor-product' ); ?></span>
													</label>
												</div>
												<button
													type="button"
													class="button button-secondary wsp-wiz-var-btn"
													data-wsp-wiz-variant="<?php echo esc_attr( (string) wp_json_encode( $site_var_payload ) ); ?>"
													style="font-weight:700;"
												>
													<i style="background:<?php echo esc_attr( (string) $site_var_payload['accent'] ); ?>;"></i>
													<i style="background:<?php echo esc_attr( (string) $site_var_payload['secondary'] ); ?>;"></i>
													<i style="background:<?php echo esc_attr( (string) $site_var_payload['surface'] ); ?>;"></i>
													<i style="background:<?php echo esc_attr( (string) $site_var_payload['text'] ); ?>;"></i>
													<span><?php esc_html_e( 'Adopt Website Colors', 'wsp-elementor-product' ); ?></span>
												</button>
											</div>
										<?php else : ?>
											<input type="hidden" name="wiz_auto_theme_palette" value="<?php echo $auto_theme_sync ? '1' : '0'; ?>" />
										<?php endif; ?>

										<div class="wsp-wiz-variants-wrap">
											<label><?php esc_html_e( '2. Curated Color Moods for This Store Type (Light & Dark)', 'wsp-elementor-product' ); ?></label>
											<div class="wsp-wiz-variant-pills" id="wsp_wiz_variant_list">
												<?php foreach ( (array) ( $cur_v['variants'] ?? array() ) as $var_key => $var_data ) : ?>
													<button
														type="button"
														class="button button-secondary wsp-wiz-var-btn"
														data-wsp-wiz-variant="<?php echo esc_attr( (string) wp_json_encode( $var_data ) ); ?>"
													>
														<i style="background:<?php echo esc_attr( (string) $var_data['accent'] ); ?>;"></i>
														<i style="background:<?php echo esc_attr( (string) $var_data['secondary'] ); ?>;"></i>
														<i style="background:<?php echo esc_attr( (string) $var_data['surface'] ); ?>;"></i>
														<span><?php echo esc_html( (string) $var_data['label'] ); ?></span>
													</button>
												<?php endforeach; ?>
											</div>
										</div>

										<div class="wsp-hub-form-grid" style="margin-top:14px;">
											<div class="wsp-hub-field">
												<label for="wsp_wiz_accent"><?php esc_html_e( 'Primary Brand / CTA', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_accent" value="<?php echo esc_attr( $cur_accent ); ?>" />
													<input id="wsp_wiz_accent" type="text" name="accent_color" value="<?php echo esc_attr( $cur_accent ); ?>" data-wsp-wiz-live="accent" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_accent_hover"><?php esc_html_e( 'Button Hover Color', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_accent_hover" value="<?php echo esc_attr( $cur_hover ); ?>" />
													<input id="wsp_wiz_accent_hover" type="text" name="accent_hover_color" value="<?php echo esc_attr( $cur_hover ); ?>" data-wsp-wiz-live="accentHover" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_secondary"><?php esc_html_e( 'Gold / Luxury Accent', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_secondary" value="<?php echo esc_attr( $cur_sec ); ?>" />
													<input id="wsp_wiz_secondary" type="text" name="secondary_color" value="<?php echo esc_attr( $cur_sec ); ?>" data-wsp-wiz-live="secondary" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_surface"><?php esc_html_e( 'Page Background Tint', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_surface" value="<?php echo esc_attr( $cur_surf ); ?>" />
													<input id="wsp_wiz_surface" type="text" name="surface_color" value="<?php echo esc_attr( $cur_surf ); ?>" data-wsp-wiz-live="surface" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_card_bg"><?php esc_html_e( 'Card Surface Background', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_card_bg" value="<?php echo esc_attr( $cur_card ); ?>" />
													<input id="wsp_wiz_card_bg" type="text" name="card_bg_color" value="<?php echo esc_attr( $cur_card ); ?>" data-wsp-wiz-live="cardBg" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_text"><?php esc_html_e( 'Main Ink / Text Color', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_text" value="<?php echo esc_attr( $cur_text ); ?>" />
													<input id="wsp_wiz_text" type="text" name="text_color" value="<?php echo esc_attr( $cur_text ); ?>" data-wsp-wiz-live="text" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_border"><?php esc_html_e( 'Hairline Border Color', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_border" value="<?php echo esc_attr( $cur_border ); ?>" />
													<input id="wsp_wiz_border" type="text" name="border_color" value="<?php echo esc_attr( $cur_border ); ?>" data-wsp-wiz-live="border" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_muted"><?php esc_html_e( 'Secondary Muted Text', 'wsp-elementor-product' ); ?></label>
												<div class="wsp-wiz-color-pair">
													<input type="color" data-wsp-color-picker="wsp_wiz_muted" value="<?php echo esc_attr( $cur_muted ); ?>" />
													<input id="wsp_wiz_muted" type="text" name="muted_color" value="<?php echo esc_attr( $cur_muted ); ?>" data-wsp-wiz-live="muted" />
												</div>
											</div>
											<div class="wsp-hub-field">
												<label for="wsp_wiz_radius"><?php esc_html_e( 'Corner Roundness (px)', 'wsp-elementor-product' ); ?></label>
												<input id="wsp_wiz_radius" type="number" min="0" max="32" name="border_radius" value="<?php echo esc_attr( (string) $cur_rad ); ?>" data-wsp-wiz-live="radius" />
											</div>
										</div>
									</div>

									<!-- Live Mini Preview Stage with Real Card Design & WCAG Readout -->
									<div class="wsp-wiz-preview-stage" id="wsp_wiz_preview_stage"
										style="--wiz-accent:<?php echo esc_attr( $cur_accent ); ?>;--wiz-sec:<?php echo esc_attr( $cur_sec ); ?>;--wiz-surf:<?php echo esc_attr( $cur_surf ); ?>;--wiz-card:<?php echo esc_attr( $cur_card ); ?>;--wiz-ink:<?php echo esc_attr( $cur_text ); ?>;--wiz-border:<?php echo esc_attr( $cur_border ); ?>;--wiz-muted:<?php echo esc_attr( $cur_muted ); ?>;--wiz-rad:<?php echo esc_attr( (string) $cur_rad ); ?>px;">
										<div class="wsp-wiz-prev-head">
											<strong><?php esc_html_e( 'Live Card & Contrast Preview', 'wsp-elementor-product' ); ?></strong>
											<span id="wsp_wiz_prev_label"><?php echo esc_html( (string) $cur_v['title'] ); ?></span>
										</div>
										<div class="wsp-wiz-prev-chips">
											<span class="is-on"><?php esc_html_e( 'All Creations', 'wsp-elementor-product' ); ?></span>
											<span><?php esc_html_e( '18K Gold', 'wsp-elementor-product' ); ?></span>
											<span><?php esc_html_e( 'In Stock', 'wsp-elementor-product' ); ?></span>
										</div>
										<div class="wsp-wiz-prev-card is-card-<?php echo esc_attr( $cur_card_id ); ?>" id="wsp_wiz_prev_card">
											<div class="wsp-wiz-prev-media">
												<span class="wsp-wiz-prev-badge">-15%</span>
											</div>
											<div class="wsp-wiz-prev-body">
												<span class="wsp-wiz-prev-sku" id="wsp_wiz_prev_sku"><?php echo esc_html( (string) $cur_sample['sku'] ); ?></span>
												<small id="wsp_wiz_prev_cat"><?php echo esc_html( (string) $cur_v['icon'] . ' ' . (string) $cur_v['title'] ); ?></small>
												<strong id="wsp_wiz_prev_title"><?php echo esc_html( (string) $cur_sample['t'] ); ?></strong>
												<div class="wsp-wiz-prev-pills">
													<i id="wsp_wiz_prev_p1"><?php echo esc_html( (string) $cur_sample['p1'] ); ?></i>
													<i id="wsp_wiz_prev_p2"><?php echo esc_html( (string) $cur_sample['p2'] ); ?></i>
												</div>
												<div class="wsp-wiz-prev-foot">
													<span>$2,450</span>
													<button type="button" id="wsp_wiz_prev_cta_btn"><?php esc_html_e( 'Add to Bag', 'wsp-elementor-product' ); ?></button>
												</div>
											</div>
										</div>
										<div class="wsp-wiz-contrast-row" id="wsp_wiz_contrast_row">
											<span class="wsp-wiz-contrast-pill" id="wsp_wiz_contrast_text">WCAG Text: --</span>
											<span class="wsp-wiz-contrast-pill" id="wsp_wiz_contrast_btn">WCAG Button: --</span>
										</div>
										<div class="wsp-wiz-prev-cart-bar">
											<span><?php esc_html_e( 'Insured Free Express Delivery Bar', 'wsp-elementor-product' ); ?></span>
											<i><b></b></i>
										</div>
									</div>
								</div>
							</div>

							<!-- STEP 3: Which Parts of the Store to Sync -->
							<div class="wsp-wiz-pane" data-wiz-pane="3">
								<div class="wsp-wiz-q-head">
									<span class="wsp-wiz-step-badge"><?php esc_html_e( 'Question 3 of 4', 'wsp-elementor-product' ); ?></span>
									<h3><?php esc_html_e( 'Which parts of your store should be updated automatically?', 'wsp-elementor-product' ); ?></h3>
									<p><?php esc_html_e( 'Select every section you want Veltron Commerce to style, build, and synchronize with your chosen blueprint and color palette.', 'wsp-elementor-product' ); ?></p>
								</div>

								<div class="wsp-lp-toggles-grid">
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Single Product Page Layout & Colors', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Sync product gallery ratio, swatches, and accent colors.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_single" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Single Product Page', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Shop Archive Grid & Smart Product Filter', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Match shop columns, filter layout, and product cards.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_aurashop" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Shop Grid & Smart Filter', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Shopping Cart Theme & Delivery Options', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Apply matching cart theme, shipping bar, and gift/order notes.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_cart" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Smart Shopping Cart', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Checkout Studio, Steps & Order Bump', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Sync Checkout color palette, card corners, and step flow.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_checkout" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Checkout Studio', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Smart Recommendations & Growth Engine', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Match personalized carousels, nudges, and price alert accents.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_growth" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Growth Engine', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Product Showcase Grids & Sliders', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Keep showcase carousels and sliders aligned with your palette.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_showcase" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Product Showcase', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Customer My Account Dashboard', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Apply matching colors and corner roundness to the account hub.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_account" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Customer Account Hub', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Login / Register Auth Studio Accent', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Sync your primary brand color onto customer login & OTP screens.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="apply_auth" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Auth Studio Accent', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Create Ready-to-Edit Elementor Loop Card Template', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Generates an editable product card in Elementor Templates matching your chosen card style.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="create_loop_template" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Starter Loop Card Template', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row">
										<span>
											<strong><?php esc_html_e( 'Index Latest Products for Instant Filtering', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Indexes up to 40 published products so smart filters & jewelry pills appear immediately.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="rebuild_index" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Product Filter Index', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
									<label class="wsp-lp-switch-row" style="grid-column:1 / -1;background:#f0fdf4;border-color:#bbf7d0;">
										<span>
											<strong>✨ <?php esc_html_e( 'Store Pages Auto-Builder & Theme Takeover (All 5 WooCommerce Pages)', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Automatically creates Shop, Cart, Checkout & My Account pages, builds multi-section Elementor layouts using your chosen Blueprint, and overrides theme/WoodMart layouts.', 'wsp-elementor-product' ); ?></small>
										</span>
										<select name="wiz_takeover_mode" style="min-width:240px;">
											<option value="auto" selected><?php esc_html_e( 'Auto: Build Multi-Section Elementor Pages & Activate', 'wsp-elementor-product' ); ?></option>
											<option value="builtin"><?php esc_html_e( 'Activate Built-in Smart Layouts (Zero Elementor Needed)', 'wsp-elementor-product' ); ?></option>
											<option value="skip"><?php esc_html_e( 'Skip — Keep Existing Theme Pages Unchanged', 'wsp-elementor-product' ); ?></option>
										</select>
									</label>
									<label class="wsp-lp-switch-row" style="grid-column:1 / -1;background:#fffbeb;border-color:#fde68a;">
										<span>
											<strong>↻ <?php esc_html_e( 'Rebuild Existing Veltron Elementor Store Pages with New Multi-Section Blueprint', 'wsp-elementor-product' ); ?></strong>
											<small><?php esc_html_e( 'Enable this when switching from an older single-widget setup or changing Page Style so existing Shop/Product/Cart/Checkout/Account layouts upgrade to the new multi-section design.', 'wsp-elementor-product' ); ?></small>
										</span>
										<span class="wsp-toggle"><input type="checkbox" name="wiz_force_rebuild" value="1" data-wiz-sync-lbl="<?php esc_attr_e( 'Rebuild Elementor Pages', 'wsp-elementor-product' ); ?>" checked /><span class="wsp-toggle-track"></span></span>
									</label>
								</div>
							</div>

							<!-- STEP 4: Final Summary & Confirm -->
							<div class="wsp-wiz-pane" data-wiz-pane="4">
								<div class="wsp-wiz-q-head">
									<span class="wsp-wiz-step-badge"><?php esc_html_e( 'Step 4 of 4', 'wsp-elementor-product' ); ?></span>
									<h3><?php esc_html_e( 'Review Your Choices & Launch', 'wsp-elementor-product' ); ?></h3>
									<p><?php esc_html_e( 'Everything is ready to apply safely. Confirm your selections below or jump back to any step to adjust.', 'wsp-elementor-product' ); ?></p>
								</div>

								<div class="wsp-wiz-summary-grid">
									<div class="wsp-wiz-summary-box">
										<span><?php esc_html_e( 'Selected Store Category', 'wsp-elementor-product' ); ?></span>
										<strong id="wsp_wiz_sum_vertical"><?php echo esc_html( (string) $cur_v['icon'] . ' ' . (string) $cur_v['title'] ); ?></strong>
									</div>
									<div class="wsp-wiz-summary-box">
										<span><?php esc_html_e( 'Page Blueprint & Card Style', 'wsp-elementor-product' ); ?></span>
										<strong id="wsp_wiz_sum_blueprint"><?php echo esc_html( (string) ( $cur_blueprints[ $cur_bp_id ]['title'] ?? ( $cur_blueprints[ $cur_bp_id ]['label'] ?? '' ) ) ); ?></strong>
									</div>
									<div class="wsp-wiz-summary-box">
										<span><?php esc_html_e( 'Selected Palette & Roundness', 'wsp-elementor-product' ); ?></span>
										<strong class="wsp-wiz-sum-colors">
											<i id="wsp_wiz_sum_c1" style="background:<?php echo esc_attr( $cur_accent ); ?>;"></i>
											<i id="wsp_wiz_sum_c2" style="background:<?php echo esc_attr( $cur_sec ); ?>;"></i>
											<i id="wsp_wiz_sum_c3" style="background:<?php echo esc_attr( $cur_surf ); ?>;"></i>
											<i id="wsp_wiz_sum_c4" style="background:<?php echo esc_attr( $cur_card ); ?>;"></i>
											<span id="wsp_wiz_sum_rad"><?php echo esc_attr( (string) $cur_rad ); ?>px</span>
										</strong>
									</div>
									<div class="wsp-wiz-summary-box is-wide">
										<span><?php esc_html_e( 'Storefront Sections to Configure', 'wsp-elementor-product' ); ?></span>
										<div class="wsp-wiz-sum-tags" id="wsp_wiz_sum_sections"></div>
									</div>
								</div>
							</div>

						</div>

						<!-- Window Fixed Bottom Bar -->
						<div class="wsp-wiz-modal-footer">
							<span class="wsp-wiz-footer-status" id="wsp_wiz_footer_status"></span>
							<div class="wsp-wiz-footer-actions">
								<button type="button" class="button button-secondary button-large" id="wsp_wiz_prev_btn" hidden>
									<span class="dashicons dashicons-arrow-left-alt2 wsp-wiz-dir-prev" aria-hidden="true"></span>
									<span><?php esc_html_e( 'Previous', 'wsp-elementor-product' ); ?></span>
								</button>
								<button type="button" class="button button-primary button-large" id="wsp_wiz_next_btn">
									<span><?php esc_html_e( 'Continue', 'wsp-elementor-product' ); ?></span>
									<span class="dashicons dashicons-arrow-right-alt2 wsp-wiz-dir-next" aria-hidden="true"></span>
								</button>
								<button type="submit" class="button button-primary button-hero" id="wsp_wiz_submit_btn" hidden>
									✨ <?php esc_html_e( 'Apply Magic Store Configuration', 'wsp-elementor-product' ); ?>
								</button>
							</div>
						</div>
					</form>
				</div>
			</div>
		</div>

		<script>
		( function() {
			var modal      = document.getElementById( 'wsp_wiz_modal' );
			var openBtn    = document.getElementById( 'wsp_wiz_open_modal_btn' );
			var closeBtn   = document.getElementById( 'wsp_wiz_close_modal_btn' );
			var form       = document.getElementById( 'wsp-magic-wizard-form' );
			if ( ! form || ! modal ) { return; }

			var stage       = document.getElementById( 'wsp_wiz_preview_stage' );
			var vIdInput    = document.getElementById( 'wsp_wiz_vertical_id' );
			var bpInput     = document.getElementById( 'wsp_wiz_page_style' );
			var cardSel     = document.getElementById( 'wsp_wiz_card_design' );
			var showSkuChk  = document.getElementById( 'wsp_wiz_show_sku' );
			var restWrap    = document.getElementById( 'wsp_wiz_rest_layout_wrap' );
			var stepQWrap   = document.getElementById( 'wsp_wiz_stepper_q_wrap' );
			var giftQWrap   = document.getElementById( 'wsp_wiz_gift_q_wrap' );
			var varList     = document.getElementById( 'wsp_wiz_variant_list' );
			var bpList      = document.getElementById( 'wsp_wiz_blueprint_list' );
			var prevCard    = document.getElementById( 'wsp_wiz_prev_card' );
			var prevBtnEl   = document.getElementById( 'wsp_wiz_prev_btn' );
			var prevLabel   = document.getElementById( 'wsp_wiz_prev_label' );
			var prevCat     = document.getElementById( 'wsp_wiz_prev_cat' );
			var prevSku     = document.getElementById( 'wsp_wiz_prev_sku' );
			var prevP1      = document.getElementById( 'wsp_wiz_prev_p1' );
			var prevP2      = document.getElementById( 'wsp_wiz_prev_p2' );
			var prevTitle   = document.getElementById( 'wsp_wiz_prev_title' );
			var prevCtaBtn  = document.getElementById( 'wsp_wiz_prev_cta_btn' );
			var wcagTxtPill = document.getElementById( 'wsp_wiz_contrast_text' );
			var wcagBtnPill = document.getElementById( 'wsp_wiz_contrast_btn' );

			var nextBtn    = document.getElementById( 'wsp_wiz_next_btn' );
			var submitBtn  = document.getElementById( 'wsp_wiz_submit_btn' );
			var footStatus = document.getElementById( 'wsp_wiz_footer_status' );
			var stepperLis = Array.prototype.slice.call( modal.querySelectorAll( '#wsp_wiz_stepper_bar li' ) );
			var panes      = Array.prototype.slice.call( modal.querySelectorAll( '.wsp-wiz-pane' ) );
			var curStep    = 1;
			var totalSteps = 4;

			var stepTextTpl   = <?php echo wp_json_encode( __( 'Step %1$d of %2$d', 'wsp-elementor-product' ) ); ?>;
			var sampleMeta    = <?php echo wp_json_encode( $sample_meta ); ?>;
			var allBlueprints = <?php echo wp_json_encode( $all_blueprints ); ?>;
			var darkLbl       = <?php echo wp_json_encode( __( 'Dark', 'wsp-elementor-product' ) ); ?>;

			function hexToRgb( hex ) {
				var m = String( hex || '' ).trim().replace( '#', '' );
				if ( m.length === 3 ) { m = m[0]+m[0]+m[1]+m[1]+m[2]+m[2]; }
				if ( m.length !== 6 ) { return [ 20, 20, 22 ]; }
				return [ parseInt( m.substr( 0, 2 ), 16 ) || 0, parseInt( m.substr( 2, 2 ), 16 ) || 0, parseInt( m.substr( 4, 2 ), 16 ) || 0 ];
			}

			function relLum( hex ) {
				var rgb = hexToRgb( hex ).map( function( c ) {
					c = c / 255;
					return c <= 0.03928 ? c / 12.92 : Math.pow( ( c + 0.055 ) / 1.055, 2.4 );
				} );
				return 0.2126 * rgb[0] + 0.7152 * rgb[1] + 0.0722 * rgb[2];
			}

			function contrastRatio( a, b ) {
				var la = relLum( a ), lb = relLum( b );
				return ( Math.max( la, lb ) + 0.05 ) / ( Math.min( la, lb ) + 0.05 );
			}

			function syncInput( id, val ) {
				var el = document.getElementById( id );
				if ( el && val ) { el.value = val; }
				var pk = form.querySelector( '[data-wsp-color-picker="' + id + '"]' );
				if ( pk && /^#[0-9a-fA-F]{6}$/.test( val || '' ) ) { pk.value = val; }
			}

			function adaptQuestionsToVertical( vid ) {
				if ( restWrap ) { restWrap.hidden = ( vid !== 'restaurant_bistro' ); }
				if ( stepQWrap ) { stepQWrap.hidden = ( vid === 'perfume_atelier' || vid === 'jewelry_luxury' ); }
				if ( giftQWrap ) { giftQWrap.hidden = ( vid === 'grocery_fresh' || vid === 'restaurant_bistro' ); }
			}

			function renderBlueprintsForVertical( vid ) {
				if ( ! bpList ) { return; }
				bpList.innerHTML = '';
				var firstId = '';
				Object.keys( allBlueprints ).forEach( function( bpId ) {
					var bp = allBlueprints[ bpId ];
					var verts = Array.isArray( bp.verticals ) ? bp.verticals : ( bp.vertical ? [ bp.vertical ] : [] );
					if ( verts.indexOf( vid ) === -1 ) { return; }
					if ( ! firstId ) { firstId = bpId; }
					var btn = document.createElement( 'button' );
					btn.type = 'button';
					btn.className = 'wsp-wiz-bp-card' + ( ( bpInput && bpInput.value === bpId ) ? ' is-selected' : '' );
					btn.setAttribute( 'data-wsp-wiz-bp', bpId );
					btn.setAttribute( 'data-wsp-wiz-bp-payload', JSON.stringify( bp ) );
					btn.innerHTML = '<span class="wsp-wiz-bp-head"><strong></strong></span><small></small>';
					btn.querySelector( 'strong' ).textContent = bp.title || bp.label || bpId;
					btn.querySelector( 'small' ).textContent  = bp.desc || bp.description || '';
					if ( bp.prefers_dark ) {
						var tag = document.createElement( 'span' );
						tag.className = 'wsp-wiz-bp-tag is-dark';
						tag.textContent = darkLbl;
						btn.querySelector( '.wsp-wiz-bp-head' ).appendChild( tag );
					}
					bpList.appendChild( btn );
				} );
				if ( bpInput && ( ! bpInput.value || ! allBlueprints[ bpInput.value ] || ( Array.isArray( allBlueprints[ bpInput.value ].verticals ) && allBlueprints[ bpInput.value ].verticals.indexOf( vid ) === -1 ) ) ) {
					bpInput.value = firstId;
					var firstEl = bpList.querySelector( '[data-wsp-wiz-bp="' + firstId + '"]' );
					if ( firstEl ) { firstEl.classList.add( 'is-selected' ); }
				}
			}

			function updateStage() {
				if ( ! stage ) { return; }
				var accent = ( document.getElementById( 'wsp_wiz_accent' ).value || '#241914' );
				var sec    = ( document.getElementById( 'wsp_wiz_secondary' ).value || '#c5a059' );
				var surf   = ( document.getElementById( 'wsp_wiz_surface' ).value || '#fbf8f3' );
				var card   = ( document.getElementById( 'wsp_wiz_card_bg' ).value || '#ffffff' );
				var ink    = ( document.getElementById( 'wsp_wiz_text' ).value || '#1a1510' );
				var brd    = ( document.getElementById( 'wsp_wiz_border' ).value || '#e7dfd3' );
				var muted  = ( document.getElementById( 'wsp_wiz_muted' ).value || '#6e6459' );
				var rad    = parseInt( document.getElementById( 'wsp_wiz_radius' ).value || '12', 10 );

				var btnCwWhite = contrastRatio( accent, '#ffffff' );
				var btnCwDark  = contrastRatio( accent, '#141210' );
				var bestBtnFg  = btnCwWhite >= btnCwDark ? '#ffffff' : '#141210';
				var bestBtnCr  = Math.max( btnCwWhite, btnCwDark );
				var txtCr      = contrastRatio( card, ink );

				stage.style.setProperty( '--wiz-accent', accent );
				stage.style.setProperty( '--wiz-sec', sec );
				stage.style.setProperty( '--wiz-surf', surf );
				stage.style.setProperty( '--wiz-card', card );
				stage.style.setProperty( '--wiz-ink', ink );
				stage.style.setProperty( '--wiz-border', brd );
				stage.style.setProperty( '--wiz-muted', muted );
				stage.style.setProperty( '--wiz-btn-fg', bestBtnFg );
				stage.style.setProperty( '--wiz-rad', rad + 'px' );

				if ( prevCard && cardSel ) {
					prevCard.className = 'wsp-wiz-prev-card is-card-' + cardSel.value;
				}
				if ( prevSku && showSkuChk ) {
					prevSku.hidden = ! showSkuChk.checked;
				}
				if ( wcagTxtPill ) {
					wcagTxtPill.textContent = 'Text: ' + txtCr.toFixed( 1 ) + ':1 ' + ( txtCr >= 4.5 ? '✓ AA' : '!' );
					wcagTxtPill.classList.toggle( 'is-ok', txtCr >= 4.5 );
				}
				if ( wcagBtnPill ) {
					wcagBtnPill.textContent = 'Button: ' + bestBtnCr.toFixed( 1 ) + ':1 ' + ( bestBtnCr >= 4.5 ? '✓ AA' : '!' );
					wcagBtnPill.classList.toggle( 'is-ok', bestBtnCr >= 4.5 );
				}
			}

			function refreshSummary() {
				var selCard = form.querySelector( '[data-wsp-wiz-vertical].is-selected' );
				var sumVert = document.getElementById( 'wsp_wiz_sum_vertical' );
				if ( selCard && sumVert ) {
					var iconEl  = selCard.querySelector( '.wsp-wiz-ind-icon' );
					var titleEl = selCard.querySelector( 'strong' );
					sumVert.textContent = ( iconEl ? iconEl.textContent + ' ' : '' ) + ( titleEl ? titleEl.textContent : '' );
				}
				var sumBp = document.getElementById( 'wsp_wiz_sum_blueprint' );
				if ( sumBp && bpInput ) {
					var bpInfo = allBlueprints[ bpInput.value ] || {};
					var cardTxt = ( cardSel && cardSel.options[ cardSel.selectedIndex ] ) ? cardSel.options[ cardSel.selectedIndex ].text : '';
					sumBp.textContent = ( bpInfo.title || bpInfo.label || bpInput.value ) + ( cardTxt ? ' · ' + cardTxt : '' );
				}
				var c1 = document.getElementById( 'wsp_wiz_sum_c1' );
				var c2 = document.getElementById( 'wsp_wiz_sum_c2' );
				var c3 = document.getElementById( 'wsp_wiz_sum_c3' );
				var c4 = document.getElementById( 'wsp_wiz_sum_c4' );
				var sr = document.getElementById( 'wsp_wiz_sum_rad' );
				if ( c1 ) { c1.style.background = document.getElementById( 'wsp_wiz_accent' ).value; }
				if ( c2 ) { c2.style.background = document.getElementById( 'wsp_wiz_secondary' ).value; }
				if ( c3 ) { c3.style.background = document.getElementById( 'wsp_wiz_surface' ).value; }
				if ( c4 ) { c4.style.background = document.getElementById( 'wsp_wiz_card_bg' ).value; }
				if ( sr ) { sr.textContent = ( document.getElementById( 'wsp_wiz_radius' ).value || '12' ) + 'px'; }

				var secWrap = document.getElementById( 'wsp_wiz_sum_sections' );
				if ( secWrap ) {
					secWrap.innerHTML = '';
					var checks = form.querySelectorAll( 'input[data-wiz-sync-lbl]:checked' );
					if ( ! checks.length ) {
						var emptySpan = document.createElement( 'span' );
						emptySpan.textContent = <?php echo wp_json_encode( __( 'Profile saved only (no sections overwritten)', 'wsp-elementor-product' ) ); ?>;
						secWrap.appendChild( emptySpan );
					} else {
						checks.forEach( function( chk ) {
							var tag = document.createElement( 'span' );
							tag.textContent = '✓ ' + chk.getAttribute( 'data-wiz-sync-lbl' );
							secWrap.appendChild( tag );
						} );
					}
				}
			}

			function goToStep( n ) {
				curStep = Math.max( 1, Math.min( totalSteps, n ) );
				panes.forEach( function( p ) {
					var pNum = parseInt( p.getAttribute( 'data-wiz-pane' ), 10 );
					p.classList.toggle( 'is-active', pNum === curStep );
				} );
				stepperLis.forEach( function( li ) {
					var sNum = parseInt( li.getAttribute( 'data-wiz-goto' ), 10 );
					li.classList.toggle( 'is-active', sNum === curStep );
					li.classList.toggle( 'is-done', sNum < curStep );
				} );
				if ( prevBtnEl ) { prevBtnEl.hidden = ( curStep <= 1 ); }
				if ( nextBtn ) { nextBtn.hidden = ( curStep >= totalSteps ); }
				if ( submitBtn ) { submitBtn.hidden = ( curStep < totalSteps ); }
				if ( footStatus ) {
					footStatus.textContent = stepTextTpl.replace( '%1$d', curStep ).replace( '%2$d', totalSteps );
				}
				if ( curStep === 4 ) {
					refreshSummary();
				}
				var bodyEl = modal.querySelector( '.wsp-wiz-modal-body' );
				if ( bodyEl ) { bodyEl.scrollTop = 0; }
			}

			function openModal() {
				modal.classList.add( 'is-open' );
				document.body.classList.add( 'wsp-wiz-modal-open' );
				goToStep( curStep );
				updateStage();
			}

			function closeModal() {
				modal.classList.remove( 'is-open' );
				document.body.classList.remove( 'wsp-wiz-modal-open' );
			}

			if ( openBtn ) {
				openBtn.addEventListener( 'click', function() {
					goToStep( 1 );
					openModal();
				} );
			}
			if ( closeBtn ) { closeBtn.addEventListener( 'click', closeModal ); }
			modal.addEventListener( 'click', function( e ) { if ( e.target === modal ) { closeModal(); } } );
			document.addEventListener( 'keydown', function( e ) {
				if ( 'Escape' === e.key && modal.classList.contains( 'is-open' ) ) { closeModal(); }
			} );
			if ( prevBtnEl ) { prevBtnEl.addEventListener( 'click', function() { goToStep( curStep - 1 ); } ); }
			if ( nextBtn ) { nextBtn.addEventListener( 'click', function() { goToStep( curStep + 1 ); } ); }
			stepperLis.forEach( function( li ) {
				li.addEventListener( 'click', function() { goToStep( parseInt( li.getAttribute( 'data-wiz-goto' ) || '1', 10 ) ); } );
			} );

			form.addEventListener( 'click', function( e ) {
				var card = e.target.closest( '[data-wsp-wiz-vertical]' );
				if ( card ) {
					var data = {};
					try { data = JSON.parse( card.getAttribute( 'data-wsp-wiz-payload' ) || '{}' ); } catch ( err ) {}
					form.querySelectorAll( '[data-wsp-wiz-vertical]' ).forEach( function( b ) { b.classList.remove( 'is-selected' ); } );
					card.classList.add( 'is-selected' );
					var vid = data.id || 'jewelry_luxury';
					if ( vIdInput ) { vIdInput.value = vid; }
					adaptQuestionsToVertical( vid );
					renderBlueprintsForVertical( vid );

					if ( cardSel && data.card_design ) { cardSel.value = data.card_design; }
					if ( showSkuChk ) { showSkuChk.checked = ( vid === 'jewelry_luxury' || vid === 'lighter_vape' ); }

					syncInput( 'wsp_wiz_accent', data.accent || '' );
					syncInput( 'wsp_wiz_accent_hover', data.accent_hover || '' );
					syncInput( 'wsp_wiz_secondary', data.secondary || '' );
					syncInput( 'wsp_wiz_surface', data.surface || '' );
					syncInput( 'wsp_wiz_card_bg', data.card_bg || '' );
					syncInput( 'wsp_wiz_text', data.text || '' );
					syncInput( 'wsp_wiz_border', data.border || '' );
					syncInput( 'wsp_wiz_muted', data.muted || '' );
					syncInput( 'wsp_wiz_radius', data.radius || 12 );

					if ( prevLabel ) { prevLabel.textContent = data.title || ''; }
					var sm = sampleMeta[ vid ] || sampleMeta.jewelry_luxury;
					if ( prevCat ) { prevCat.textContent = ( data.icon || '' ) + ' ' + ( data.title || '' ).split( ',' )[0]; }
					if ( prevSku ) { prevSku.textContent = sm.sku; }
					if ( prevP1 ) { prevP1.textContent = sm.p1; }
					if ( prevP2 ) { prevP2.textContent = sm.p2; }
					if ( prevTitle ) { prevTitle.textContent = sm.t; }

					if ( varList && data.variants ) {
						varList.innerHTML = '';
						Object.keys( data.variants ).forEach( function( vk ) {
							var vd = data.variants[ vk ];
							var btn = document.createElement( 'button' );
							btn.type = 'button';
							btn.className = 'button button-secondary wsp-wiz-var-btn';
							btn.setAttribute( 'data-wsp-wiz-variant', JSON.stringify( vd ) );
							btn.innerHTML = '<i style="background:' + ( vd.accent || '#000' ) + '"></i><i style="background:' + ( vd.secondary || '#ccc' ) + '"></i><i style="background:' + ( vd.surface || '#fff' ) + '"></i><span></span>';
							btn.querySelector( 'span' ).textContent = vd.label || vk;
							varList.appendChild( btn );
						} );
					}
					updateStage();
					return;
				}

				var bpCard = e.target.closest( '[data-wsp-wiz-bp]' );
				if ( bpCard ) {
					var bp = {};
					try { bp = JSON.parse( bpCard.getAttribute( 'data-wsp-wiz-bp-payload' ) || '{}' ); } catch ( err ) {}
					form.querySelectorAll( '[data-wsp-wiz-bp]' ).forEach( function( b ) { b.classList.remove( 'is-selected' ); } );
					bpCard.classList.add( 'is-selected' );
					if ( bpInput ) { bpInput.value = bp.id || ''; }
					if ( cardSel && bp.card_design ) { cardSel.value = bp.card_design; }
					if ( bp.prefers_dark ) {
						var darkBtns = form.querySelectorAll( '[data-wsp-wiz-variant]' );
						darkBtns.forEach( function( db ) {
							var vd = {};
							try { vd = JSON.parse( db.getAttribute( 'data-wsp-wiz-variant' ) || '{}' ); } catch ( err ) {}
							if ( vd.is_dark ) { db.click(); }
						} );
					}
					updateStage();
					return;
				}

				var vbtn = e.target.closest( '[data-wsp-wiz-variant]' );
				if ( vbtn ) {
					var vd = {};
					try { vd = JSON.parse( vbtn.getAttribute( 'data-wsp-wiz-variant' ) || '{}' ); } catch ( err ) {}
					form.querySelectorAll( '[data-wsp-wiz-variant]' ).forEach( function( b ) { b.classList.remove( 'is-selected' ); } );
					vbtn.classList.add( 'is-selected' );
					syncInput( 'wsp_wiz_accent', vd.accent || '' );
					syncInput( 'wsp_wiz_accent_hover', vd.accent_hover || '' );
					syncInput( 'wsp_wiz_secondary', vd.secondary || '' );
					syncInput( 'wsp_wiz_surface', vd.surface || '' );
					syncInput( 'wsp_wiz_card_bg', vd.card_bg || '' );
					syncInput( 'wsp_wiz_text', vd.text || '' );
					if ( vd.border ) { syncInput( 'wsp_wiz_border', vd.border ); }
					if ( vd.muted ) { syncInput( 'wsp_wiz_muted', vd.muted ); }
					if ( cardSel && vd.card_design ) { cardSel.value = vd.card_design; }
					updateStage();
				}
			} );

			form.addEventListener( 'change', function( e ) {
				if ( e.target === cardSel || e.target === showSkuChk ) {
					updateStage();
				}
			} );

			form.addEventListener( 'input', function( e ) {
				if ( e.target.matches( '[data-wsp-color-picker]' ) ) {
					var tid = e.target.getAttribute( 'data-wsp-color-picker' );
					var inp = document.getElementById( tid );
					if ( inp ) { inp.value = e.target.value; }
				}
				if ( e.target.matches( '[data-wsp-wiz-live], [data-wsp-color-picker]' ) ) {
					updateStage();
				}
			} );

			adaptQuestionsToVertical( vIdInput ? vIdInput.value : 'jewelry_luxury' );
			if ( modal.classList.contains( 'is-open' ) ) {
				openModal();
			} else {
				goToStep( 1 );
				updateStage();
			}
		} )();
		</script>
		<?php
	}
}
