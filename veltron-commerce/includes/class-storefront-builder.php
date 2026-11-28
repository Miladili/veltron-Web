<?php
/**
 * Storefront Auto-Builder & WooCommerce / Elementor Page Provisioning Engine.
 *
 * Automatically creates/repairs core WooCommerce pages (Shop, Cart, Checkout, My Account)
 * and builds ready-to-edit Elementor templates/pages (using Veltron Commerce widgets and
 * shortcodes) so merchants can activate all storefront pages in 1 click on ANY theme and
 * customize every surface visually in Elementor or WooCommerce.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Storefront_Builder {

	const BACKUP_META_KEY = '_wsp_page_backup_v1';
	const BUILT_META_KEY  = '_wsp_built_surface';

	/**
	 * Map Template_Manager surface keys to WooCommerce page option keys.
	 *
	 * @return array<string, string>
	 */
	public static function surface_to_wc_key(): array {
		return array(
			'shop_archive' => 'shop',
			'cart'         => 'cart',
			'checkout'     => 'checkout',
			'my_account'   => 'myaccount',
		);
	}

	/**
	 * Check whether Elementor is loaded and usable for visual templates.
	 */
	public static function is_elementor_active(): bool {
		return did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' );
	}

	/**
	 * Detect whether Elementor Flexbox Containers experiment is active on this site.
	 */
	public static function use_elementor_containers(): bool {
		if ( ! self::is_elementor_active() || ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		$el = \Elementor\Plugin::$instance;
		if ( isset( $el->experiments ) && method_exists( $el->experiments, 'is_feature_active' ) ) {
			return (bool) $el->experiments->is_feature_active( 'container' );
		}
		return false;
	}

	/**
	 * Generate a compact 7-character Elementor node ID.
	 */
	private static function uid( string $prefix = 'wsp' ): string {
		return substr( md5( uniqid( $prefix, true ) ), 0, 7 );
	}

	/**
	 * Ensure the standard WooCommerce Page (Shop, Cart, Checkout, or My Account) exists and is published.
	 * Creates the page and assigns the WooCommerce option automatically if missing or trashed.
	 */
	public static function ensure_wc_page( string $wc_key ): int {
		$wc_key = sanitize_key( $wc_key );
		$defs   = array(
			'shop'      => array(
				'option'  => 'woocommerce_shop_page_id',
				'slug'    => _x( 'shop', 'Page slug', 'wsp-elementor-product' ),
				'title'   => __( 'Shop', 'wsp-elementor-product' ),
				'content' => '',
			),
			'cart'      => array(
				'option'  => 'woocommerce_cart_page_id',
				'slug'    => _x( 'cart', 'Page slug', 'wsp-elementor-product' ),
				'title'   => __( 'Cart', 'wsp-elementor-product' ),
				'content' => '[veltron_cart]',
			),
			'checkout'  => array(
				'option'  => 'woocommerce_checkout_page_id',
				'slug'    => _x( 'checkout', 'Page slug', 'wsp-elementor-product' ),
				'title'   => __( 'Checkout', 'wsp-elementor-product' ),
				'content' => '[veltron_checkout]',
			),
			'myaccount' => array(
				'option'  => 'woocommerce_myaccount_page_id',
				'slug'    => _x( 'my-account', 'Page slug', 'wsp-elementor-product' ),
				'title'   => __( 'My Account', 'wsp-elementor-product' ),
				'content' => '[veltron_dashboard]',
			),
		);

		if ( ! isset( $defs[ $wc_key ] ) ) {
			return 0;
		}
		$meta    = $defs[ $wc_key ];
		$page_id = (int) get_option( $meta['option'], 0 );

		// 1. Validate existing option page (restore from trash/draft if needed).
		if ( $page_id > 0 ) {
			$post = get_post( $page_id );
			if ( $post instanceof \WP_Post && 'page' === $post->post_type ) {
				if ( 'trash' === $post->post_status ) {
					wp_untrash_post( $page_id );
					wp_update_post(
						array(
							'ID'          => $page_id,
							'post_status' => 'publish',
						)
					);
				} elseif ( 'publish' !== $post->post_status ) {
					wp_update_post(
						array(
							'ID'          => $page_id,
							'post_status' => 'publish',
						)
					);
				}
				return $page_id;
			}
			$page_id = 0;
		}

		// 2. Look up an existing published page by slug to avoid duplicates.
		$existing = get_page_by_path( sanitize_title( (string) $meta['slug'] ), OBJECT, 'page' );
		if ( $existing instanceof \WP_Post ) {
			if ( 'publish' !== $existing->post_status ) {
				wp_update_post(
					array(
						'ID'          => (int) $existing->ID,
						'post_status' => 'publish',
					)
				);
			}
			update_option( $meta['option'], (int) $existing->ID );
			return (int) $existing->ID;
		}

		// 3. Create a fresh published WooCommerce page and register it in WC settings.
		$new_id = wp_insert_post(
			array(
				'post_title'     => (string) $meta['title'],
				'post_name'      => sanitize_title( (string) $meta['slug'] ),
				'post_content'   => (string) $meta['content'],
				'post_status'    => 'publish',
				'post_type'      => 'page',
				'comment_status' => 'closed',
			)
		);
		if ( is_wp_error( $new_id ) || (int) $new_id <= 0 ) {
			return 0;
		}
		$new_id = (int) $new_id;
		update_option( $meta['option'], $new_id );
		return $new_id;
	}

	/**
	 * Safely snapshot original page content & Elementor JSON before modifying an existing WC page.
	 */
	public static function backup_page_if_needed( int $page_id ): void {
		if ( $page_id <= 0 ) {
			return;
		}
		$existing_backup = get_post_meta( $page_id, self::BACKUP_META_KEY, true );
		if ( is_array( $existing_backup ) && ! empty( $existing_backup['saved_at'] ) ) {
			return;
		}
		$post = get_post( $page_id );
		if ( ! ( $post instanceof \WP_Post ) ) {
			return;
		}
		$backup = array(
			'saved_at'                => gmdate( 'Y-m-d H:i:s' ),
			'post_content'            => (string) $post->post_content,
			'_elementor_edit_mode'    => (string) get_post_meta( $page_id, '_elementor_edit_mode', true ),
			'_elementor_template_type'=> (string) get_post_meta( $page_id, '_elementor_template_type', true ),
			'_elementor_data'         => (string) get_post_meta( $page_id, '_elementor_data', true ),
			'_wp_page_template'       => (string) get_post_meta( $page_id, '_wp_page_template', true ),
		);
		update_post_meta( $page_id, self::BACKUP_META_KEY, $backup );
	}

	/**
	 * Restore a previously backed-up WooCommerce page state.
	 */
	public static function restore_page_backup( int $page_id ): bool {
		if ( $page_id <= 0 ) {
			return false;
		}
		$backup = get_post_meta( $page_id, self::BACKUP_META_KEY, true );
		if ( ! is_array( $backup ) || empty( $backup['saved_at'] ) ) {
			return false;
		}
		wp_update_post(
			array(
				'ID'           => $page_id,
				'post_content' => (string) ( $backup['post_content'] ?? '' ),
			)
		);
		foreach ( array( '_elementor_edit_mode', '_elementor_template_type', '_wp_page_template' ) as $mk ) {
			$val = (string) ( $backup[ $mk ] ?? '' );
			if ( '' !== $val ) {
				update_post_meta( $page_id, $mk, $val );
			} else {
				delete_post_meta( $page_id, $mk );
			}
		}
		$el_raw = (string) ( $backup['_elementor_data'] ?? '' );
		if ( '' !== $el_raw ) {
			update_post_meta( $page_id, '_elementor_data', wp_slash( $el_raw ) );
		} else {
			delete_post_meta( $page_id, '_elementor_data' );
		}
		delete_post_meta( $page_id, self::BACKUP_META_KEY );
		delete_post_meta( $page_id, self::BUILT_META_KEY );
		self::clear_elementor_post_css( $page_id );
		return true;
	}

	/**
	 * Force full-width theme-agnostic page metadata (especially clearing WoodMart page sidebars/titles).
	 */
	public static function apply_clean_page_theme_meta( int $page_id ): void {
		if ( $page_id <= 0 ) {
			return;
		}
		update_post_meta( $page_id, '_woodmart_main_layout', 'without' );
		update_post_meta( $page_id, '_woodmart_title_off', 'on' );
		delete_post_meta( $page_id, '_woodmart_sidebar_width' );
	}

	/**
	 * Clear cached Elementor generated CSS for a post so updated widget settings regenerate immediately.
	 */
	public static function clear_elementor_post_css( int $post_id ): void {
		if ( $post_id > 0 ) {
			delete_post_meta( $post_id, '_elementor_css' );
		}
		if ( self::is_elementor_active() && class_exists( '\Elementor\Plugin' ) ) {
			$el = \Elementor\Plugin::$instance;
			if ( isset( $el->files_manager ) && method_exists( $el->files_manager, 'clear_cache' ) ) {
				$el->files_manager->clear_cache();
			}
		}
	}

	/**
	 * Build an Elementor container (or classic Section/Column fallback) holding a row of widgets.
	 *
	 * @param array<int, array<string, mixed>> $widgets Widget definitions.
	 * @param array<string, mixed>             $box     Optional container settings.
	 * @return array<string, mixed>
	 */
	private static function build_container_node( array $widgets, array $box = array() ): array {
		if ( self::use_elementor_containers() ) {
			return array(
				'id'       => self::uid( 'cnt' ),
				'elType'   => 'container',
				'isInner'  => false,
				'settings' => array_merge(
					array(
						'content_width'  => 'boxed',
						'boxed_width'    => array( 'unit' => 'px', 'size' => 1320 ),
						'flex_direction' => 'column',
						'padding'        => array( 'unit' => 'px', 'top' => '18', 'right' => '16', 'bottom' => '24', 'left' => '16', 'isLinked' => false ),
					),
					$box
				),
				'elements' => $widgets,
			);
		}

		$sec_settings = array(
			'layout'        => 'boxed',
			'content_width' => array( 'unit' => 'px', 'size' => 1320 ),
			'padding'       => array( 'unit' => 'px', 'top' => '18', 'right' => '12', 'bottom' => '24', 'left' => '12', 'isLinked' => false ),
		);
		if ( ! empty( $box['background_color'] ) ) {
			$sec_settings['background_background'] = 'classic';
			$sec_settings['background_color']      = $box['background_color'];
		}
		return array(
			'id'       => self::uid( 'sec' ),
			'elType'   => 'section',
			'isInner'  => false,
			'settings' => $sec_settings,
			'elements' => array(
				array(
					'id'       => self::uid( 'col' ),
					'elType'   => 'column',
					'isInner'  => false,
					'settings' => array( '_column_size' => 100 ),
					'elements' => $widgets,
				),
			),
		);
	}

	/**
	 * Wrap an array of Elementor widgets/columns inside either a modern Container or classic Section/Column.
	 *
	 * @param array<int, array<string, mixed>> $widgets Widget definitions.
	 * @param array<string, mixed>             $box     Optional container settings.
	 * @return array<int, array<string, mixed>>
	 */
	private static function wrap_single_row( array $widgets, array $box = array() ): array {
		return array( self::build_container_node( $widgets, $box ) );
	}

	/**
	 * Build an editorial luxury header + optional trust strip container for any storefront surface.
	 *
	 * @param string               $title          Hero heading.
	 * @param string               $subtitle       Hero subtitle.
	 * @param string               $eyebrow        Small eyebrow label.
	 * @param array<string, mixed> $tokens         Derived WCAG tokens.
	 * @param bool                 $with_trust     Whether to include the 4-item trust & concierge strip.
	 * @return array<string, mixed>
	 */
	private static function build_editorial_hero_node( string $title, string $subtitle, string $eyebrow, array $tokens, bool $with_trust = true ): array {
		$is_dark    = ! empty( $tokens['is_dark_surface'] );
		$hero_bg    = $is_dark ? '#110f0d' : ( (string) ( $tokens['soft_surface'] ?? '#faf7f2' ) );
		$ink        = $is_dark ? '#faf6ee' : ( (string) ( $tokens['text'] ?? '#141416' ) );
		$muted      = $is_dark ? '#c4baaa' : ( (string) ( $tokens['muted'] ?? '#64748b' ) );
		$gold       = (string) ( $tokens['secondary'] ?? '#c5a059' );
		$border     = $is_dark ? 'rgba(212,175,55,0.24)' : ( (string) ( $tokens['border'] ?? '#e7dfd3' ) );

		$widgets = array();
		if ( '' !== $eyebrow ) {
			$widgets[] = array(
				'id'         => self::uid( 'eyb' ),
				'elType'     => 'widget',
				'widgetType' => 'text-editor',
				'settings'   => array(
					'editor'     => '<p style="margin:0;text-align:center;font-size:11px;font-weight:700;letter-spacing:0.22em;text-transform:uppercase;color:' . esc_attr( $gold ) . ';">◆ ' . esc_html( $eyebrow ) . ' ◆</p>',
				),
			);
		}
		$widgets[] = array(
			'id'         => self::uid( 'hdg' ),
			'elType'     => 'widget',
			'widgetType' => 'heading',
			'settings'   => array(
				'title'       => $title,
				'header_size' => 'h1',
				'align'       => 'center',
				'title_color' => $ink,
			),
		);
		if ( '' !== $subtitle ) {
			$widgets[] = array(
				'id'         => self::uid( 'sub' ),
				'elType'     => 'widget',
				'widgetType' => 'text-editor',
				'settings'   => array(
					'editor' => '<p style="margin:0 auto;max-width:680px;text-align:center;font-size:14.5px;line-height:1.65;color:' . esc_attr( $muted ) . ';">' . esc_html( $subtitle ) . '</p>',
				),
			);
		}
		if ( $with_trust ) {
			$trust_items = array(
				__( 'Certified Authenticity', 'wsp-elementor-product' ),
				__( 'Insured Express Delivery', 'wsp-elementor-product' ),
				__( 'Complimentary Gift Atelier', 'wsp-elementor-product' ),
				__( '14-Day Private Returns', 'wsp-elementor-product' ),
			);
			$trust_html = '<div class="wsp-sf-trust-strip" style="display:flex;flex-wrap:wrap;justify-content:center;gap:10px 22px;margin-top:10px;padding-top:14px;border-top:1px solid ' . esc_attr( $border ) . ';font-size:12px;font-weight:600;color:' . esc_attr( $ink ) . ';">';
			foreach ( $trust_items as $ti ) {
				$trust_html .= '<span style="display:inline-flex;align-items:center;gap:6px;"><svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="' . esc_attr( $gold ) . '" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg> ' . esc_html( $ti ) . '</span>';
			}
			$trust_html .= '</div>';

			$widgets[] = array(
				'id'         => self::uid( 'trs' ),
				'elType'     => 'widget',
				'widgetType' => 'html',
				'settings'   => array( 'html' => $trust_html ),
			);
		}

		return self::build_container_node(
			$widgets,
			array(
				'content_width'         => 'full',
				'background_background' => 'classic',
				'background_color'      => $hero_bg,
				'border_border'         => 'solid',
				'border_width'          => array( 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '1', 'left' => '0', 'isLinked' => false ),
				'border_color'          => $border,
				'padding'               => array( 'unit' => 'px', 'top' => '28', 'right' => '20', 'bottom' => '22', 'left' => '20', 'isLinked' => false ),
				'flex_gap'              => array( 'column' => '8', 'row' => '8', 'unit' => 'px', 'size' => 8 ),
			)
		);
	}

	/**
	 * Resolve effective Page Style blueprint and derived palette tokens for a surface.
	 *
	 * @param string               $surface   Surface key.
	 * @param array<string, mixed> $overrides Optional overrides.
	 * @return array<string, mixed>
	 */
	private static function resolve_surface_blueprint( string $surface, array $overrides = array() ): array {
		$tm_cfg    = class_exists( __NAMESPACE__ . '\\Template_Manager' ) ? Template_Manager::get_config() : array();
		$vertical  = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_active_vertical() : 'jewelry_luxury';
		$style_id  = sanitize_key( (string) ( $overrides['page_style'] ?? ( $tm_cfg[ $surface ]['page_style'] ?? '' ) ) );

		$surf_def  = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_surface_page_style( $surface, $style_id ) : array();
		$gen_def   = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_page_style( $style_id, $vertical ) : array();
		$style_def = ! empty( $surf_def ) ? array_merge( $gen_def, $surf_def ) : $gen_def;
		$tokens    = class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ? Industry_Presets::get_active_derived_tokens() : array();

		if ( ! empty( $overrides['palette'] ) && is_array( $overrides['palette'] ) && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$tokens = Industry_Presets::derive_palette_tokens( $overrides['palette'] );
		} elseif ( ! empty( $surf_def['palette'] ) && is_array( $surf_def['palette'] ) && '' !== $style_id && class_exists( __NAMESPACE__ . '\\Industry_Presets' ) ) {
			$tokens = Industry_Presets::derive_palette_tokens( $surf_def['palette'] );
		}

		if ( ! empty( $style_def['prefers_dark'] ) && empty( $tokens['is_dark_surface'] ) ) {
			// If user explicitly picked a Noir/Vault page style on a light palette, adapt card & hero tones smoothly.
			$tokens['is_dark_surface'] = true;
			$tokens['surface']         = '#0e0d0c';
			$tokens['soft_surface']    = '#171513';
			$tokens['card_bg']         = '#171513';
			$tokens['text']            = '#f8f4ed';
			$tokens['muted']           = '#b8aea0';
			$tokens['border']          = 'rgba(212,175,55,0.28)';
		}

		return array(
			'vertical'   => $vertical,
			'style_id'   => (string) ( $style_def['id'] ?? 'jewelry_atelier' ),
			'style'      => $style_def,
			'tokens'     => $tokens,
		);
	}

	/**
	 * Build a 2-column Elementor structure for Shop & Category Archive (Smart Filter + Product Grid).
	 *
	 * @param array<string, mixed> $filter_settings  Filter widget settings.
	 * @param array<string, mixed> $archive_settings Archive widget settings.
	 * @param array<string, mixed> $box              Optional container styling.
	 * @return array<int, array<string, mixed>>
	 */
	private static function wrap_shop_archive_layout( array $filter_settings, array $archive_settings, array $box = array() ): array {
		$filter_widget = array(
			'id'         => self::uid( 'flt' ),
			'elType'     => 'widget',
			'widgetType' => 'aurashop_smart_filter',
			'settings'   => $filter_settings,
		);
		$archive_widget = array(
			'id'         => self::uid( 'arc' ),
			'elType'     => 'widget',
			'widgetType' => 'aurashop_product_archive',
			'settings'   => $archive_settings,
		);

		if ( self::use_elementor_containers() ) {
			return array(
				array(
					'id'       => self::uid( 'shwrap' ),
					'elType'   => 'container',
					'isInner'  => false,
					'settings' => array_merge(
						array(
							'content_width'         => 'boxed',
							'boxed_width'           => array( 'unit' => 'px', 'size' => 1360 ),
							'flex_direction'        => 'row',
							'flex_direction_tablet' => 'column',
							'flex_direction_mobile' => 'column',
							'flex_wrap'             => 'nowrap',
							'flex_wrap_tablet'      => 'wrap',
							'flex_wrap_mobile'      => 'wrap',
							'flex_gap'              => array( 'column' => '26', 'row' => '20', 'unit' => 'px', 'size' => 26 ),
							'padding'               => array( 'unit' => 'px', 'top' => '24', 'right' => '18', 'bottom' => '36', 'left' => '18', 'isLinked' => false ),
						),
						$box
					),
					'elements' => array(
						array(
							'id'       => self::uid( 'shside' ),
							'elType'   => 'container',
							'isInner'  => true,
							'settings' => array(
								'content_width'       => 'full',
								'width'               => array( 'unit' => 'px', 'size' => 290 ),
								'width_tablet'        => array( 'unit' => '%', 'size' => 100 ),
								'width_mobile'        => array( 'unit' => '%', 'size' => 100 ),
								'flex_shrink'         => '0',
								'flex_shrink_tablet'  => '0',
								'flex_shrink_mobile'  => '0',
								'padding'             => array( 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => true ),
							),
							'elements' => array( $filter_widget ),
						),
						array(
							'id'       => self::uid( 'shmain' ),
							'elType'   => 'container',
							'isInner'  => true,
							'settings' => array(
								'content_width' => 'full',
								'width_tablet'  => array( 'unit' => '%', 'size' => 100 ),
								'width_mobile'  => array( 'unit' => '%', 'size' => 100 ),
								'flex_grow'     => '1',
								'padding'       => array( 'unit' => 'px', 'top' => '0', 'right' => '0', 'bottom' => '0', 'left' => '0', 'isLinked' => true ),
							),
							'elements' => array( $archive_widget ),
						),
					),
				),
			);
		}

		return array(
			array(
				'id'       => self::uid( 'shsec' ),
				'elType'   => 'section',
				'isInner'  => false,
				'settings' => array(
					'layout'        => 'boxed',
					'content_width' => array( 'unit' => 'px', 'size' => 1360 ),
					'structure'     => '20',
					'padding'       => array( 'unit' => 'px', 'top' => '24', 'right' => '16', 'bottom' => '36', 'left' => '16', 'isLinked' => false ),
				),
				'elements' => array(
					array(
						'id'       => self::uid( 'shc1' ),
						'elType'   => 'column',
						'isInner'  => false,
						'settings' => array(
							'_column_size'        => 25,
							'_inline_size'        => 24,
							'_inline_size_tablet' => 100,
							'_inline_size_mobile' => 100,
						),
						'elements' => array( $filter_widget ),
					),
					array(
						'id'       => self::uid( 'shc2' ),
						'elType'   => 'column',
						'isInner'  => false,
						'settings' => array(
							'_column_size'        => 75,
							'_inline_size'        => 76,
							'_inline_size_tablet' => 100,
							'_inline_size_mobile' => 100,
						),
						'elements' => array( $archive_widget ),
					),
				),
			),
		);
	}

	/**
	 * Build Elementor JSON data tailored to a specific storefront surface using current module settings,
	 * active industry preset, multi-section blueprint (`page_style`), and WCAG contrast palette tokens.
	 *
	 * @param string               $surface   Surface key (`single_product`, `shop_archive`, `cart`, `checkout`, `my_account`).
	 * @param array<string, mixed> $overrides Optional setting overrides (from Wizard or Takeover form).
	 * @return array<int, array<string, mixed>>
	 */
	public static function build_elementor_data_for_surface( string $surface, array $overrides = array() ): array {
		$bp        = self::resolve_surface_blueprint( $surface, $overrides );
		$style_def = $bp['style'];
		$tokens    = $bp['tokens'];
		$vertical  = $bp['vertical'];
		$is_dark   = ! empty( $tokens['is_dark_surface'] );
		$page_box  = $is_dark ? array(
			'background_background' => 'classic',
			'background_color'      => (string) ( $tokens['surface'] ?? '#0e0d0c' ),
		) : array();

		$accent    = (string) ( $tokens['accent'] ?? '#141416' );
		$gold      = (string) ( $tokens['secondary'] ?? '#c5a059' );
		$btn_text  = (string) ( $tokens['btn_text'] ?? '#ffffff' );
		$card_bg   = (string) ( $tokens['card_bg'] ?? '#ffffff' );
		$text_ink  = (string) ( $tokens['text'] ?? '#141416' );
		$muted     = (string) ( $tokens['muted'] ?? '#64748b' );
		$border    = (string) ( $tokens['border'] ?? '#e5e7eb' );
		$sc_style  = (string) ( $style_def['showcase_style'] ?? 'jewelry_crown' );
		$card_sty  = sanitize_key( (string) ( $overrides['builtin_card'] ?? ( $style_def['card_design'] ?? 'jewelry_crown' ) ) );

		$eyebrows = array(
			'jewelry_luxury'    => __( 'Haute Joaillerie & Swiss Horology', 'wsp-elementor-product' ),
			'perfume_atelier'   => __( 'Extrait de Parfum & Rare Accords', 'wsp-elementor-product' ),
			'grocery_fresh'     => __( 'Curated Fresh Market & Organic Pantry', 'wsp-elementor-product' ),
			'restaurant_bistro' => __( 'Artisan Kitchen & Chef Signature Menu', 'wsp-elementor-product' ),
			'lighter_vape'      => __( 'Collector Lighters, Pod Kits & Vape Lab', 'wsp-elementor-product' ),
			'modern_general'    => __( 'Curated Flagship Collection', 'wsp-elementor-product' ),
		);
		$eyebrow = $eyebrows[ $vertical ] ?? $eyebrows['modern_general'];

		if ( 'single_product' === $surface ) {
			$gp     = class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ? Admin_Hub::get_global_product_defaults() : array();
			$preset = sanitize_key( (string) ( $overrides['builtin_preset'] ?? ( $style_def['single_preset'] ?? ( $gp['design_preset'] ?? 'atelier' ) ) ) );
			if ( 'inherit' === $preset || '' === $preset ) {
				$preset = 'atelier';
			}
			$w_settings = array(
				'product_source'  => 'current',
				'design_preset'   => $preset,
				'accent_color'    => ! empty( $gp['accent_color'] ) ? (string) $gp['accent_color'] : $accent,
				'secondary_color' => $gold,
				'surface_color'   => $card_bg,
				'text_color'      => $text_ink,
				'border_color'    => $border,
			);

			$nodes   = array();
			$nodes[] = self::build_container_node(
				array(
					array(
						'id'         => self::uid( 'prod' ),
						'elType'     => 'widget',
						'widgetType' => 'wsp_full_product',
						'settings'   => $w_settings,
					),
				),
				array_merge( $page_box, array( 'boxed_width' => array( 'unit' => 'px', 'size' => 1360 ) ) )
			);

			$nodes[] = self::build_container_node(
				array(
					array(
						'id'         => self::uid( 'relsc' ),
						'elType'     => 'widget',
						'widgetType' => 'aurashop_product_showcase',
						'settings'   => array(
							'layout'           => 'carousel',
							'showcase_style'   => $sc_style,
							'query_source'     => 'related',
							'posts_per_page'   => 8,
							'slides_desktop'   => 4,
							'show_header'      => 'yes',
							'heading_title'    => __( 'Curated Pairings & Matching Pieces', 'wsp-elementor-product' ),
							'heading_subtitle' => __( 'Handpicked creations that complement your selection', 'wsp-elementor-product' ),
							'accent_color'     => $accent,
							'btn_text_color'   => $btn_text,
							'gold_color'       => $gold,
							'surface_color'    => $card_bg,
							'text_color'       => $text_ink,
							'muted_color'      => $muted,
							'border_color'     => $border,
							'show_sku'         => ( 'jewelry_luxury' === $vertical ? 'yes' : '' ),
						),
					),
				),
				array_merge(
					$page_box,
					array(
						'boxed_width' => array( 'unit' => 'px', 'size' => 1360 ),
						'padding'     => array( 'unit' => 'px', 'top' => '10', 'right' => '18', 'bottom' => '42', 'left' => '18', 'isLinked' => false ),
					)
				)
			);
			return $nodes;
		}

		if ( 'shop_archive' === $surface ) {
			$as_cfg = class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) ? Suites\AuraShop_Module::get_settings() : array();
			if ( 'inherit' === $card_sty || '' === $card_sty ) {
				$card_sty = ( ! empty( $as_cfg['card_design'] ) && 'inherit' !== $as_cfg['card_design'] ) ? (string) $as_cfg['card_design'] : 'jewelry_crown';
			}
			$f_design = sanitize_key( (string) ( $overrides['filter_design'] ?? ( $style_def['filter_design'] ?? ( $as_cfg['filter_design'] ?? 'design_1' ) ) ) );
			if ( 'inherit' === $f_design || '' === $f_design ) {
				$f_design = 'design_1';
			}
			$cols        = max( 2, min( 6, absint( $overrides['builtin_cols'] ?? ( $style_def['columns'] ?? ( ! empty( $as_cfg['columns_desktop'] ) ? $as_cfg['columns_desktop'] : 4 ) ) ) ) );
			$has_sidebar = isset( $style_def['has_sidebar'] ) ? ! empty( $style_def['has_sidebar'] ) : ! in_array( $f_design, array( 'design_2', 'design_4', 'design_5' ), true );
			$has_hero    = true;
			$has_trust   = ! isset( $style_def['has_trust_strip'] ) || ! empty( $style_def['has_trust_strip'] );
			$has_sc      = ! empty( $style_def['has_showcase'] );

			$filter_s = array(
				'filter_design' => $f_design,
				'target_mode'   => 'auto',
				'accent_color'  => $accent,
			);
			$archive_s = array(
				'card_design'             => $card_sty,
				'query_source'            => 'current_query',
				'columns_desktop'         => $cols,
				'show_toolbar'            => 'yes',
				'show_subcategories'      => 'yes',
				'show_active_chips'       => 'yes',
				'show_domain_pills'       => in_array( $vertical, array( 'jewelry_luxury', 'perfume_atelier', 'grocery_fresh', 'restaurant_bistro', 'lighter_vape' ), true ) ? 'yes' : '',
				'show_sku'                => in_array( $vertical, array( 'jewelry_luxury', 'lighter_vape' ), true ) ? 'yes' : '',
				'stage_tone'              => $is_dark ? 'obsidian_spotlight' : 'pure_white',
				'accent_color'            => $accent,
				'btn_text_color'          => $btn_text,
				'gold_color'              => $gold,
				'card_bg_color'           => $card_bg,
				'card_border_color'       => $border,
				'card_hover_border_color' => $gold,
				'card_title_color'        => $text_ink,
				'card_muted_color'        => $muted,
			);

			$nodes = array();
			if ( $has_hero ) {
				$nodes[] = self::build_editorial_hero_node(
					(string) ( $style_def['title'] ?? ( $style_def['label'] ?? __( 'The Flagship Catalog', 'wsp-elementor-product' ) ) ),
					(string) ( $style_def['desc'] ?? ( $style_def['description'] ?? __( 'Explore signature pieces crafted with certified provenance and timeless proportions.', 'wsp-elementor-product' ) ) ),
					$eyebrow,
					$tokens,
					$has_trust
				);
			}

			if ( $has_sc ) {
				$nodes[] = self::build_container_node(
					array(
						array(
							'id'         => self::uid( 'shsc' ),
							'elType'     => 'widget',
							'widgetType' => 'aurashop_product_showcase',
							'settings'   => array(
								'layout'           => 'carousel',
								'showcase_style'   => $sc_style,
								'query_source'     => 'featured',
								'posts_per_page'   => 8,
								'slides_desktop'   => min( 4, $cols ),
								'show_header'      => 'yes',
								'heading_title'    => __( 'Atelier Signatures & New Arrivals', 'wsp-elementor-product' ),
								'heading_subtitle' => __( 'Seasonal highlights selected by our master curators', 'wsp-elementor-product' ),
								'accent_color'     => $accent,
								'btn_text_color'   => $btn_text,
								'gold_color'       => $gold,
								'surface_color'    => $card_bg,
								'text_color'       => $text_ink,
								'muted_color'      => $muted,
								'border_color'     => $border,
							),
						),
					),
					array_merge(
						$page_box,
						array(
							'boxed_width' => array( 'unit' => 'px', 'size' => 1360 ),
							'padding'     => array( 'unit' => 'px', 'top' => '22', 'right' => '18', 'bottom' => '8', 'left' => '18', 'isLinked' => false ),
						)
					)
				);
			}

			if ( $has_sidebar ) {
				$grid_rows = self::wrap_shop_archive_layout( $filter_s, $archive_s, $page_box );
				foreach ( $grid_rows as $gr ) {
					$nodes[] = $gr;
				}
			} else {
				$nodes[] = self::build_container_node(
					array(
						array(
							'id'         => self::uid( 'flth' ),
							'elType'     => 'widget',
							'widgetType' => 'aurashop_smart_filter',
							'settings'   => $filter_s,
						),
						array(
							'id'         => self::uid( 'arch' ),
							'elType'     => 'widget',
							'widgetType' => 'aurashop_product_archive',
							'settings'   => $archive_s,
						),
					),
					array_merge(
						$page_box,
						array(
							'boxed_width' => array( 'unit' => 'px', 'size' => 1360 ),
							'flex_gap'    => array( 'column' => '20', 'row' => '20', 'unit' => 'px', 'size' => 20 ),
							'padding'     => array( 'unit' => 'px', 'top' => '24', 'right' => '18', 'bottom' => '36', 'left' => '18', 'isLinked' => false ),
						)
					)
				);
			}

			return $nodes;
		}

		if ( 'cart' === $surface ) {
			$lc     = class_exists( __NAMESPACE__ . '\\Luxury_Cart' ) ? Luxury_Cart::get_admin_config() : array();
			$preset = sanitize_key( (string) ( $overrides['builtin_preset'] ?? ( $style_def['cart_preset'] ?? ( $lc['cart_style_preset'] ?? 'atelier_classic' ) ) ) );
			$nodes  = array();
			$nodes[] = self::build_container_node(
				array(
					array(
						'id'         => self::uid( 'cart' ),
						'elType'     => 'widget',
						'widgetType' => 'likadeo_luxury_cart',
						'settings'   => array(
							'cart_style_preset' => '' !== $preset ? $preset : 'atelier_classic',
							'cart_layout_mode'  => 'inherit',
							'accent_color'      => $accent,
							'secondary_color'   => $gold,
							'surface_color'     => $card_bg,
							'text_color'        => $text_ink,
							'demo'              => 'yes',
						),
					),
				),
				array_merge(
					$page_box,
					array(
						'boxed_width' => array( 'unit' => 'px', 'size' => 1280 ),
						'padding'     => array( 'unit' => 'px', 'top' => '16', 'right' => '18', 'bottom' => '24', 'left' => '18', 'isLinked' => false ),
					)
				)
			);
			$nodes[] = self::build_container_node(
				array(
					array(
						'id'         => self::uid( 'cartsc' ),
						'elType'     => 'widget',
						'widgetType' => 'aurashop_product_showcase',
						'settings'   => array(
							'layout'           => 'carousel',
							'showcase_style'   => $sc_style,
							'query_source'     => 'bestsellers',
							'posts_per_page'   => 6,
							'slides_desktop'   => 4,
							'show_header'      => 'yes',
							'heading_title'    => __( 'Complementary Additions', 'wsp-elementor-product' ),
							'heading_subtitle' => __( 'Pair your order with our most coveted pieces', 'wsp-elementor-product' ),
							'accent_color'     => $accent,
							'btn_text_color'   => $btn_text,
							'gold_color'       => $gold,
							'surface_color'    => $card_bg,
							'text_color'       => $text_ink,
						),
					),
				),
				array_merge( $page_box, array( 'boxed_width' => array( 'unit' => 'px', 'size' => 1320 ) ) )
			);
			return $nodes;
		}

		if ( 'checkout' === $surface ) {
			$co     = class_exists( __NAMESPACE__ . '\\Checkout_Conversion' ) ? Checkout_Conversion::get_config() : array();
			$layout = sanitize_key( (string) ( $overrides['builtin_layout'] ?? ( $co['layout_mode'] ?? 'step_2_express' ) ) );
			$preset = sanitize_key( (string) ( $overrides['style_preset'] ?? ( $style_def['checkout_preset'] ?? ( $co['style_preset'] ?? 'atelier_gold' ) ) ) );
			return array(
				self::build_editorial_hero_node(
					__( 'Secure Private Checkout', 'wsp-elementor-product' ),
					__( 'Encrypted 256-bit transaction · Insured priority courier · Dedicated concierge care', 'wsp-elementor-product' ),
					$eyebrow,
					$tokens,
					false
				),
				self::build_container_node(
					array(
						array(
							'id'         => self::uid( 'co' ),
							'elType'     => 'widget',
							'widgetType' => 'wsp_checkout_builder',
							'settings'   => array(
								'layout_mode'   => '' !== $layout ? $layout : 'step_2_express',
								'style_preset'  => '' !== $preset ? $preset : 'atelier_gold',
								'accent_color'  => $accent,
								'surface_color' => $card_bg,
								'text_color'    => $text_ink,
							),
						),
					),
					array_merge( $page_box, array( 'boxed_width' => array( 'unit' => 'px', 'size' => 1260 ) ) )
				),
			);
		}

		if ( 'my_account' === $surface ) {
			$ac     = class_exists( __NAMESPACE__ . '\\Account_Dashboard' ) ? Account_Dashboard::get_config() : array();
			$preset = sanitize_key( (string) ( $overrides['builtin_preset'] ?? ( $style_def['account_preset'] ?? ( $ac['style_preset'] ?? 'atelier' ) ) ) );
			return array(
				self::build_editorial_hero_node(
					__( 'Private Client Lounge', 'wsp-elementor-product' ),
					__( 'Track orders, manage addresses, redeem loyalty rewards, and access VIP concierge benefits.', 'wsp-elementor-product' ),
					$eyebrow,
					$tokens,
					false
				),
				self::build_container_node(
					array(
						array(
							'id'         => self::uid( 'acc' ),
							'elType'     => 'widget',
							'widgetType' => 'likadeo_account_dashboard',
							'settings'   => array(
								'style_preset'  => '' !== $preset ? $preset : 'atelier',
								'accent_color'  => $accent,
								'gold_color'    => $gold,
								'surface_color' => $card_bg,
								'text_color'    => $text_ink,
							),
						),
					),
					array_merge( $page_box, array( 'boxed_width' => array( 'unit' => 'px', 'size' => 1320 ) ) )
				),
			);
		}

		return array();
	}

	/**
	 * Expected Elementor widget type slug per surface.
	 */
	public static function expected_widget_for_surface( string $surface ): string {
		$map = array(
			'single_product' => 'wsp_full_product',
			'shop_archive'   => 'aurashop_product_archive',
			'cart'           => 'likadeo_luxury_cart',
			'checkout'       => 'wsp_checkout_builder',
			'my_account'     => 'likadeo_account_dashboard',
		);
		return $map[ $surface ] ?? '';
	}

	/**
	 * Find an existing Veltron-built Elementor Library template for Single Product or Shop Archive.
	 */
	public static function find_built_library_template( string $surface ): int {
		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => 'publish',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => self::BUILT_META_KEY,
						'value' => sanitize_key( $surface ),
					),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}

	/**
	 * Create or refresh an editable Elementor Library template for `single_product` or `shop_archive`.
	 *
	 * @param string               $surface       Surface key.
	 * @param array<string, mixed> $overrides     Optional setting overrides.
	 * @param bool                 $force_rebuild Overwrite an existing Veltron-generated template when true.
	 */
	public static function create_or_update_elementor_library_template( string $surface, array $overrides = array(), bool $force_rebuild = false ): int {
		if ( ! post_type_exists( 'elementor_library' ) ) {
			return 0;
		}
		$titles = array(
			'single_product' => __( 'Veltron Single Product — Editable Studio', 'wsp-elementor-product' ),
			'shop_archive'   => __( 'Veltron Shop & Archive — Editable Studio', 'wsp-elementor-product' ),
			'cart'           => __( 'Veltron Cart — Editable Studio', 'wsp-elementor-product' ),
			'checkout'       => __( 'Veltron Checkout — Editable Studio', 'wsp-elementor-product' ),
			'my_account'     => __( 'Veltron My Account — Editable Studio', 'wsp-elementor-product' ),
		);
		$existing_id = self::find_built_library_template( $surface );
		if ( $existing_id > 0 && ! $force_rebuild ) {
			// Ensure older templates remain safely editable inside Elementor Free + WoodMart.
			$tpl_type = (string) get_post_meta( $existing_id, '_elementor_template_type', true );
			$wp_tpl   = (string) get_post_meta( $existing_id, '_wp_page_template', true );
			if ( 'page' !== $tpl_type ) {
				update_post_meta( $existing_id, '_elementor_template_type', 'page' );
			}
			if ( '' === $wp_tpl || 'default' === $wp_tpl ) {
				update_post_meta( $existing_id, '_wp_page_template', 'elementor_header_footer' );
			}
			return $existing_id;
		}

		$el_data  = self::build_elementor_data_for_surface( $surface, $overrides );
		$json     = wp_slash( (string) wp_json_encode( $el_data ) );
		$el_ver   = defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.25.0';

		if ( $existing_id > 0 ) {
			update_post_meta( $existing_id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $existing_id, '_elementor_template_type', 'page' );
			update_post_meta( $existing_id, '_wp_page_template', 'elementor_header_footer' );
			update_post_meta( $existing_id, '_elementor_version', $el_ver );
			update_post_meta( $existing_id, '_elementor_data', $json );
			self::apply_clean_page_theme_meta( $existing_id );
			self::clear_elementor_post_css( $existing_id );
			return $existing_id;
		}

		$post_id = wp_insert_post(
			array(
				'post_title'  => $titles[ $surface ] ?? ( 'Veltron ' . ucfirst( $surface ) ),
				'post_type'   => 'elementor_library',
				'post_status' => 'publish',
				'meta_input'  => array(
					'_elementor_edit_mode'     => 'builder',
					'_elementor_template_type' => 'page',
					'_wp_page_template'        => 'elementor_header_footer',
					'_elementor_version'       => $el_ver,
					'_elementor_data'          => $json,
					self::BUILT_META_KEY       => sanitize_key( $surface ),
				),
			)
		);
		if ( is_wp_error( $post_id ) || (int) $post_id <= 0 ) {
			return 0;
		}
		self::apply_clean_page_theme_meta( (int) $post_id );
		self::clear_elementor_post_css( (int) $post_id );
		return (int) $post_id;
	}

	/**
	 * Resolve a WooCommerce page ID together with all Polylang / WPML language translations.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_multilingual_pages( int $page_id ): array {
		$out = array();
		if ( $page_id <= 0 || ! get_post( $page_id ) ) {
			return $out;
		}
		$seen = array();
		if ( function_exists( 'pll_get_post_translations' ) ) {
			$trs = pll_get_post_translations( $page_id );
			if ( is_array( $trs ) ) {
				foreach ( $trs as $lc => $tr_id ) {
					$tr_id = absint( $tr_id );
					if ( $tr_id > 0 && ! isset( $seen[ $tr_id ] ) && get_post( $tr_id ) ) {
						$seen[ $tr_id ] = true;
						$out[]          = array(
							'lang'    => strtoupper( sanitize_key( (string) $lc ) ),
							'post_id' => $tr_id,
						);
					}
				}
			}
		}
		if ( has_filter( 'wpml_active_languages' ) && has_filter( 'wpml_object_id' ) ) {
			$langs = apply_filters( 'wpml_active_languages', null, array() );
			if ( is_array( $langs ) ) {
				foreach ( array_keys( $langs ) as $lc ) {
					$tr_id = absint( apply_filters( 'wpml_object_id', $page_id, 'page', false, (string) $lc ) );
					if ( $tr_id > 0 && ! isset( $seen[ $tr_id ] ) && get_post( $tr_id ) ) {
						$seen[ $tr_id ] = true;
						$out[]          = array(
							'lang'    => strtoupper( sanitize_key( (string) $lc ) ),
							'post_id' => $tr_id,
						);
					}
				}
			}
		}
		if ( ! isset( $seen[ $page_id ] ) ) {
			array_unshift(
				$out,
				array(
					'lang'    => function_exists( 'pll_get_post_language' ) ? strtoupper( (string) pll_get_post_language( $page_id, 'slug' ) ) : '',
					'post_id' => $page_id,
				)
			);
		}
		return $out;
	}

	/**
	 * Ensure an individual WordPress page or Elementor template is populated with its surface's
	 * Elementor widget ONLY if it has not already been customized in Elementor, then return its editor URL.
	 */
	public static function ensure_page_ready_for_elementor_edit( int $post_id, string $surface ): string {
		if ( $post_id <= 0 || ! get_post( $post_id ) ) {
			return '';
		}
		if ( ! self::is_elementor_active() ) {
			return (string) get_edit_post_link( $post_id, 'raw' );
		}

		$post = get_post( $post_id );
		if ( ! ( $post instanceof \WP_Post ) ) {
			return '';
		}
		if ( 'trash' === $post->post_status ) {
			wp_untrash_post( $post_id );
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
		} elseif ( 'publish' !== $post->post_status ) {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'publish' ) );
		}

		$el_mode   = (string) get_post_meta( $post_id, '_elementor_edit_mode', true );
		$el_data   = trim( (string) get_post_meta( $post_id, '_elementor_data', true ) );
		$has_nodes = ( 'builder' === $el_mode && '' !== $el_data && '[]' !== $el_data );

		if ( ! $has_nodes ) {
			if ( in_array( $surface, array( 'cart', 'checkout', 'my_account' ), true ) ) {
				self::sync_single_wc_page_post( $post_id, $surface, array(), false );
			} else {
				self::backup_page_if_needed( $post_id );
				self::apply_clean_page_theme_meta( $post_id );
				$built = self::build_elementor_data_for_surface( $surface );
				if ( ! empty( $built ) ) {
					$encoded = wp_json_encode( $built );
					update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
					update_post_meta( $post_id, '_elementor_template_type', 'elementor_library' === $post->post_type ? 'page' : 'wp-page' );
					update_post_meta( $post_id, '_wp_page_template', 'elementor_header_footer' );
					update_post_meta( $post_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.25.0' );
					update_post_meta( $post_id, '_elementor_data', wp_slash( is_string( $encoded ) ? $encoded : '[]' ) );
					update_post_meta( $post_id, self::BUILT_META_KEY, sanitize_key( $surface ) );
				}
			}
			self::clear_elementor_post_css( $post_id );
		} else {
			self::apply_clean_page_theme_meta( $post_id );
			$wp_tpl   = (string) get_post_meta( $post_id, '_wp_page_template', true );
			$tpl_type = (string) get_post_meta( $post_id, '_elementor_template_type', true );
			if ( '' === $wp_tpl || 'default' === $wp_tpl ) {
				update_post_meta( $post_id, '_wp_page_template', 'elementor_header_footer' );
			}
			if ( 'elementor_library' === $post->post_type ) {
				$has_el_pro = defined( 'ELEMENTOR_PRO_VERSION' );
				$is_veltron = ( '' !== (string) get_post_meta( $post_id, self::BUILT_META_KEY, true ) );
				if ( 'page' !== $tpl_type && ( $is_veltron || ! $has_el_pro || '' === $tpl_type ) ) {
					update_post_meta( $post_id, '_elementor_template_type', 'page' );
				}
			} elseif ( '' === $tpl_type ) {
				update_post_meta( $post_id, '_elementor_template_type', 'wp-page' );
			}
			self::clear_elementor_post_css( $post_id );
		}

		return admin_url( 'post.php?post=' . $post_id . '&action=elementor' );
	}

	/**
	 * Sync a single WordPress page post with clean theme meta, shortcode, and Elementor widget JSON.
	 *
	 * @param array<string, mixed> $overrides Optional overrides.
	 */
	private static function sync_single_wc_page_post( int $page_id, string $surface, array $overrides = array(), bool $force_rebuild = false ): void {
		if ( $page_id <= 0 || ! get_post( $page_id ) ) {
			return;
		}
		$shortcodes = array(
			'cart'       => '[veltron_cart]',
			'checkout'   => '[veltron_checkout]',
			'my_account' => '[veltron_dashboard]',
		);
		$expected_widget = self::expected_widget_for_surface( $surface );
		$cur_el_data     = (string) get_post_meta( $page_id, '_elementor_data', true );
		$cur_el_mode     = (string) get_post_meta( $page_id, '_elementor_edit_mode', true );
		$cur_content     = (string) get_post_field( 'post_content', $page_id );

		$already_has_widget = ( 'builder' === $cur_el_mode && '' !== $expected_widget && false !== strpos( $cur_el_data, $expected_widget ) );
		$already_has_sc     = ( isset( $shortcodes[ $surface ] ) && false !== strpos( $cur_content, $shortcodes[ $surface ] ) );

		// Do not clobber a merchant's already-edited Elementor page unless explicitly rebuilding.
		if ( $already_has_widget && ! $force_rebuild ) {
			self::apply_clean_page_theme_meta( $page_id );
			if ( self::is_elementor_active() ) {
				$wp_tpl = (string) get_post_meta( $page_id, '_wp_page_template', true );
				if ( '' === $wp_tpl || 'default' === $wp_tpl ) {
					update_post_meta( $page_id, '_wp_page_template', 'elementor_header_footer' );
				}
				if ( '' === (string) get_post_meta( $page_id, '_elementor_template_type', true ) ) {
					update_post_meta( $page_id, '_elementor_template_type', 'wp-page' );
				}
			}
			if ( ! $already_has_sc && isset( $shortcodes[ $surface ] ) && '' === trim( wp_strip_all_tags( $cur_content ) ) ) {
				wp_update_post(
					array(
						'ID'           => $page_id,
						'post_content' => $shortcodes[ $surface ],
					)
				);
			}
			return;
		}

		self::backup_page_if_needed( $page_id );
		self::apply_clean_page_theme_meta( $page_id );

		if ( isset( $shortcodes[ $surface ] ) ) {
			wp_update_post(
				array(
					'ID'           => $page_id,
					'post_content' => $shortcodes[ $surface ],
					'post_status'  => 'publish',
				)
			);
		}

		if ( self::is_elementor_active() ) {
			$el_data = self::build_elementor_data_for_surface( $surface, $overrides );
			update_post_meta( $page_id, '_elementor_edit_mode', 'builder' );
			update_post_meta( $page_id, '_elementor_template_type', 'wp-page' );
			update_post_meta( $page_id, '_wp_page_template', 'elementor_header_footer' );
			update_post_meta( $page_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.25.0' );
			update_post_meta( $page_id, '_elementor_data', wp_slash( (string) wp_json_encode( $el_data ) ) );
			update_post_meta( $page_id, self::BUILT_META_KEY, sanitize_key( $surface ) );
			self::clear_elementor_post_css( $page_id );
		}
	}

	/**
	 * Ensure a real WooCommerce Page (`Cart`, `Checkout`, `My Account`) and all its active Polylang/WPML
	 * translations are populated with clean Veltron shortcodes and Elementor widget JSON.
	 *
	 * Preserves user custom Elementor designs unless `$force_rebuild` is true.
	 *
	 * @param string               $surface       `cart` | `checkout` | `my_account`.
	 * @param array<string, mixed> $overrides     Optional setting overrides.
	 * @param bool                 $force_rebuild Overwrite existing page builder layout when true.
	 */
	public static function sync_wc_page_with_elementor( string $surface, array $overrides = array(), bool $force_rebuild = false ): int {
		$wc_map = self::surface_to_wc_key();
		if ( ! isset( $wc_map[ $surface ] ) ) {
			return 0;
		}
		$page_id = self::ensure_wc_page( $wc_map[ $surface ] );
		if ( $page_id <= 0 ) {
			return 0;
		}

		foreach ( self::get_multilingual_pages( $page_id ) as $entry ) {
			self::sync_single_wc_page_post( (int) ( $entry['post_id'] ?? 0 ), $surface, $overrides, $force_rebuild );
		}

		return $page_id;
	}

	/**
	 * Provision and activate a single storefront surface cleanly across WooCommerce, Elementor, and Template_Manager.
	 *
	 * @param string               $surface Surface key (`single_product`, `shop_archive`, `cart`, `checkout`, `my_account`).
	 * @param string               $mode    `auto` | `elementor` | `builtin` | `off`.
	 * @param array<string, mixed> $opts    Optional keys: `force_rebuild` (bool), `overrides` (array).
	 * @return array<string, mixed> Summary result.
	 */
	public static function provision_surface( string $surface, string $mode = 'auto', array $opts = array() ): array {
		if ( ! in_array( $surface, Template_Manager::surfaces(), true ) ) {
			return array( 'ok' => false, 'surface' => $surface );
		}

		$force_rebuild = ! empty( $opts['force_rebuild'] );
		$overrides     = isset( $opts['overrides'] ) && is_array( $opts['overrides'] ) ? $opts['overrides'] : array();
		if ( ! empty( $opts['page_style'] ) && empty( $overrides['page_style'] ) ) {
			$overrides['page_style'] = sanitize_key( (string) $opts['page_style'] );
		}
		$cfg           = Template_Manager::get_config();
		$has_el        = self::is_elementor_active();

		if ( 'auto' === $mode ) {
			$mode = $has_el ? 'elementor' : 'builtin';
		}

		if ( 'off' === $mode ) {
			$cfg[ $surface ]['mode'] = 'off';
			Template_Manager::save_config( $cfg );
			return array( 'ok' => true, 'surface' => $surface, 'mode' => 'off', 'template_id' => 0 );
		}

		// Ensure underlying WooCommerce store page exists for page-based surfaces.
		$wc_map     = self::surface_to_wc_key();
		$wc_page_id = isset( $wc_map[ $surface ] ) ? self::ensure_wc_page( $wc_map[ $surface ] ) : 0;

		$cfg[ $surface ]['wrapper']           = 'theme_header_footer';
		$cfg[ $surface ]['override_woodmart'] = 'yes';

		if ( 'elementor' === $mode && $has_el ) {
			$target_id = 0;
			if ( in_array( $surface, array( 'cart', 'checkout', 'my_account' ), true ) ) {
				$target_id = self::sync_wc_page_with_elementor( $surface, $overrides, $force_rebuild );
			} else {
				// Single Product & Shop Archive use dedicated Elementor Library templates so all categories/products work dynamically.
				$existing_tid = absint( $cfg[ $surface ]['template_id'] ?? 0 );
				if ( ! $force_rebuild && $existing_tid > 0 && 'publish' === get_post_status( $existing_tid ) && 'elementor_library' === get_post_type( $existing_tid ) ) {
					$target_id = $existing_tid;
					// Upgrade legacy `'section'` library type so Elementor loads cleanly without Elementor Pro.
					if ( 'page' !== (string) get_post_meta( $target_id, '_elementor_template_type', true ) ) {
						update_post_meta( $target_id, '_elementor_template_type', 'page' );
					}
					$wp_tpl = (string) get_post_meta( $target_id, '_wp_page_template', true );
					if ( '' === $wp_tpl || 'default' === $wp_tpl ) {
						update_post_meta( $target_id, '_wp_page_template', 'elementor_header_footer' );
					}
					self::apply_clean_page_theme_meta( $target_id );
				} else {
					$target_id = self::create_or_update_elementor_library_template( $surface, $overrides, $force_rebuild );
				}

				// Also ensure the physical WooCommerce Shop page (and its Polylang/WPML translations) is Elementor-ready if opened directly via "Edit with Elementor".
				if ( 'shop_archive' === $surface && $wc_page_id > 0 ) {
					foreach ( self::get_multilingual_pages( $wc_page_id ) as $shop_entry ) {
						$sp_id = (int) ( $shop_entry['post_id'] ?? 0 );
						if ( $sp_id <= 0 ) {
							continue;
						}
						self::apply_clean_page_theme_meta( $sp_id );
						$shop_el = (string) get_post_meta( $sp_id, '_elementor_data', true );
						if ( '' === $shop_el || '[]' === $shop_el || $force_rebuild ) {
							self::backup_page_if_needed( $sp_id );
							$el_data = self::build_elementor_data_for_surface( 'shop_archive', $overrides );
							update_post_meta( $sp_id, '_elementor_edit_mode', 'builder' );
							update_post_meta( $sp_id, '_elementor_template_type', 'wp-page' );
							update_post_meta( $sp_id, '_wp_page_template', 'elementor_header_footer' );
							update_post_meta( $sp_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.25.0' );
							update_post_meta( $sp_id, '_elementor_data', wp_slash( (string) wp_json_encode( $el_data ) ) );
							update_post_meta( $sp_id, self::BUILT_META_KEY, 'shop_archive' );
							self::clear_elementor_post_css( $sp_id );
						} elseif ( 'builder' === (string) get_post_meta( $sp_id, '_elementor_edit_mode', true ) ) {
							$wp_tpl = (string) get_post_meta( $sp_id, '_wp_page_template', true );
							if ( '' === $wp_tpl || 'default' === $wp_tpl ) {
								update_post_meta( $sp_id, '_wp_page_template', 'elementor_header_footer' );
							}
						}
					}
				}
			}

			if ( $target_id > 0 ) {
				$cfg[ $surface ]['mode']        = 'elementor_template';
				$cfg[ $surface ]['template_id'] = $target_id;
				if ( ! empty( $overrides ) ) {
					foreach ( $overrides as $ok => $ov ) {
						$cfg[ $surface ][ $ok ] = $ov;
					}
				}
				Template_Manager::save_config( $cfg );
				return array(
					'ok'          => true,
					'surface'     => $surface,
					'mode'        => 'elementor_template',
					'template_id' => $target_id,
					'wc_page_id'  => $wc_page_id,
				);
			}
		}

		// Built-in Smart Layout mode (zero-setup fallback or explicitly chosen).
		if ( in_array( $surface, array( 'cart', 'checkout', 'my_account' ), true ) && $wc_page_id > 0 ) {
			foreach ( self::get_multilingual_pages( $wc_page_id ) as $entry ) {
				self::apply_clean_page_theme_meta( (int) ( $entry['post_id'] ?? 0 ) );
			}
		}
		$cfg[ $surface ]['mode'] = 'builtin_suite';
		if ( ! empty( $overrides ) ) {
			foreach ( $overrides as $ok => $ov ) {
				$cfg[ $surface ][ $ok ] = $ov;
			}
		}
		Template_Manager::save_config( $cfg );
		return array(
			'ok'          => true,
			'surface'     => $surface,
			'mode'        => 'builtin_suite',
			'template_id' => 0,
			'wc_page_id'  => $wc_page_id,
		);
	}

	/**
	 * Provision and activate multiple (or all 5) storefront surfaces in one clean atomic batch.
	 *
	 * @param string               $mode     `auto` | `elementor` | `builtin`.
	 * @param string[]             $surfaces Subset of Template_Manager::surfaces(); empty = all 5.
	 * @param array<string, mixed> $opts     Optional provisioning options.
	 * @return array<string, array<string, mixed>>
	 */
	public static function provision_all_surfaces( string $mode = 'auto', array $surfaces = array(), array $opts = array() ): array {
		if ( empty( $surfaces ) ) {
			$surfaces = Template_Manager::surfaces();
		}
		$results = array();
		foreach ( $surfaces as $surf ) {
			$res              = self::provision_surface( $surf, $mode, $opts );
			$results[ $surf ] = $res;
			if ( ! empty( $res['template_id'] ) ) {
				self::clear_elementor_post_css( (int) $res['template_id'] );
			}
			if ( ! empty( $res['wc_page_id'] ) ) {
				self::clear_elementor_post_css( (int) $res['wc_page_id'] );
			}
		}
		delete_option( 'wsp_show_setup_banner' );
		flush_rewrite_rules( false );
		return $results;
	}

	/**
	 * Inspect current live status of a storefront surface (WC Page, Elementor editability, Takeover, WoodMart).
	 *
	 * @return array<string, mixed>
	 */
	public static function get_surface_status( string $surface ): array {
		$cfg      = Template_Manager::get_config();
		$s_cfg    = $cfg[ $surface ] ?? array();
		$mode     = (string) ( $s_cfg['mode'] ?? 'off' );
		$tpl_id   = absint( $s_cfg['template_id'] ?? 0 );
		$has_el   = self::is_elementor_active();
		$wc_map   = self::surface_to_wc_key();
		$wc_key   = $wc_map[ $surface ] ?? '';
		$wc_id    = '' !== $wc_key && function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $wc_key ) : 0;
		$wc_pub   = $wc_id > 0 && 'publish' === get_post_status( $wc_id );

		$has_block     = false;
		$wc_is_el      = false;
		$has_backup    = false;
		if ( $wc_pub ) {
			$content    = (string) get_post_field( 'post_content', $wc_id );
			$has_block  = false !== strpos( $content, '<!-- wp:woocommerce/' );
			$wc_is_el   = 'builder' === get_post_meta( $wc_id, '_elementor_edit_mode', true );
			$bk         = get_post_meta( $wc_id, self::BACKUP_META_KEY, true );
			$has_backup = is_array( $bk ) && ! empty( $bk['saved_at'] );
		}

		// Determine primary editable Elementor ID for this surface.
		$edit_el_id = 0;
		if ( $tpl_id > 0 && 'publish' === get_post_status( $tpl_id ) && 'builder' === get_post_meta( $tpl_id, '_elementor_edit_mode', true ) ) {
			$edit_el_id = $tpl_id;
		} elseif ( in_array( $surface, array( 'single_product', 'shop_archive' ), true ) ) {
			$built_id = self::find_built_library_template( $surface );
			if ( $built_id > 0 ) {
				$edit_el_id = $built_id;
			}
		} elseif ( $wc_pub && $wc_is_el ) {
			$edit_el_id = $wc_id;
		}

		// Determine live preview URL.
		$live_url = '';
		if ( 'single_product' === $surface ) {
			$prods = function_exists( 'wc_get_products' )
				? wc_get_products( array( 'status' => 'publish', 'limit' => 1, 'orderby' => 'date', 'order' => 'DESC' ) )
				: array();
			if ( ! empty( $prods ) && $prods[0] instanceof \WC_Product ) {
				$live_url = (string) get_permalink( $prods[0]->get_id() );
			}
		} elseif ( $wc_pub ) {
			$live_url = (string) get_permalink( $wc_id );
		}

		$wm_layouts = Template_Manager::get_active_woodmart_layouts();

		$lang_edit_links = array();
		if ( $has_el && $wc_pub ) {
			foreach ( self::get_multilingual_pages( $wc_id ) as $entry ) {
				$pid = (int) ( $entry['post_id'] ?? 0 );
				if ( $pid <= 0 || 'publish' !== get_post_status( $pid ) ) {
					continue;
				}
				$safe_edit_url = class_exists( __NAMESPACE__ . '\\Template_Manager' )
					? Template_Manager::quick_action_url( 'open_surface_el', $surface, '', array( 'wsp_tm_post' => $pid ) )
					: admin_url( 'post.php?post=' . $pid . '&action=elementor' );
				$lang_edit_links[] = array(
					'lang'        => (string) ( $entry['lang'] ?? '' ),
					'post_id'     => $pid,
					'title'       => (string) get_the_title( $pid ),
					'edit_el_url' => $safe_edit_url,
				);
			}
		}

		return array(
			'surface'              => $surface,
			'mode'                 => $mode,
			'page_style'           => (string) ( $s_cfg['page_style'] ?? '' ),
			'is_active'            => 'off' !== $mode,
			'template_id'          => $tpl_id,
			'elementor_active'     => $has_el,
			'wc_key'               => $wc_key,
			'wc_page_id'           => $wc_pub ? $wc_id : 0,
			'wc_page_exists'       => $wc_pub,
			'wc_has_block'         => $has_block,
			'wc_is_elementor'      => $wc_is_el,
			'has_backup'           => $has_backup,
			'editable_el_id'       => $edit_el_id,
			'edit_elementor_url'   => ( $has_el && $edit_el_id > 0 )
				? ( class_exists( __NAMESPACE__ . '\\Template_Manager' )
					? Template_Manager::quick_action_url( 'open_surface_el', $surface, '', array( 'wsp_tm_post' => $edit_el_id ) )
					: admin_url( 'post.php?post=' . $edit_el_id . '&action=elementor' ) )
				: '',
			'edit_wp_url'          => $wc_pub ? admin_url( 'post.php?post=' . $wc_id . '&action=edit' ) : '',
			'live_url'             => $live_url,
			'lang_edit_links'      => $lang_edit_links,
			'woodmart_layouts'     => $wm_layouts[ $surface ] ?? array(),
			'woodmart_overridden'  => ! empty( $wm_layouts[ $surface ] ) && 'off' !== $mode && 'yes' === ( $s_cfg['override_woodmart'] ?? 'yes' ),
		);
	}

	/**
	 * Synchronize saved Dashboard colors & preset styles into any Veltron-generated or WooCommerce
	 * Elementor pages/templates for a surface and flush Elementor's compiled post CSS cache.
	 *
	 * Accepts `$tokens` & `$preset_id` defensively so swapped/array arguments from external callers never throw a TypeError.
	 *
	 * @param string               $surface   Surface key.
	 * @param array<string, mixed>|string $tokens    WCAG derived palette tokens (or legacy preset slug if args swapped).
	 * @param string|array<string, mixed> $preset_id Optional style/preset slug for that surface's primary widget.
	 */
	public static function sync_surface_widget_palette( string $surface, $tokens = array(), $preset_id = '' ): int {
		if ( is_string( $tokens ) && is_array( $preset_id ) ) {
			$tmp       = $tokens;
			$tokens    = $preset_id;
			$preset_id = $tmp;
		}
		if ( ! is_array( $tokens ) ) {
			$tokens = array();
		}
		if ( is_array( $preset_id ) ) {
			$preset_map = array(
				'shop_archive'   => (string) ( $preset_id['card_design'] ?? ( $preset_id['page_style'] ?? '' ) ),
				'single_product' => (string) ( $preset_id['sp_preset'] ?? '' ),
				'cart'           => (string) ( $preset_id['cart_preset'] ?? '' ),
				'checkout'       => (string) ( $preset_id['co_preset'] ?? '' ),
				'my_account'     => (string) ( $preset_id['acc_preset'] ?? '' ),
			);
			$preset_id = $preset_map[ $surface ] ?? '';
		}
		$preset_id = (string) $preset_id;

		if ( ! class_exists( __NAMESPACE__ . '\\Template_Manager' ) ) {
			return 0;
		}
		$cfg      = Template_Manager::get_config();
		$s_cfg    = $cfg[ $surface ] ?? array();
		$post_ids = array();

		if ( ! empty( $s_cfg['template_id'] ) ) {
			$post_ids[] = absint( $s_cfg['template_id'] );
		}
		$built_id = self::find_built_library_template( $surface );
		if ( $built_id > 0 ) {
			$post_ids[] = $built_id;
		}
		$wc_map = self::surface_to_wc_key();
		if ( ! empty( $wc_map[ $surface ] ) && function_exists( 'wc_get_page_id' ) ) {
			$wc_id = (int) wc_get_page_id( $wc_map[ $surface ] );
			if ( $wc_id > 0 ) {
				foreach ( self::get_multilingual_pages( $wc_id ) as $entry ) {
					$pid = absint( $entry['post_id'] ?? 0 );
					if ( $pid > 0 ) {
						$post_ids[] = $pid;
					}
				}
			}
		}

		// Also include any elementor_library template tagged with `_veltron_built_surface` = $surface.
		$tagged = get_posts(
			array(
				'post_type'      => array( 'page', 'elementor_library' ),
				'post_status'    => array( 'publish', 'draft', 'private' ),
				'posts_per_page' => 20,
				'fields'         => 'ids',
				'no_found_rows'  => true,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => self::BUILT_META_KEY,
						'value' => sanitize_key( $surface ),
					),
				),
			)
		);
		foreach ( $tagged as $tid ) {
			$post_ids[] = absint( $tid );
		}

		$post_ids = array_values( array_unique( array_filter( $post_ids ) ) );
		if ( empty( $post_ids ) ) {
			return 0;
		}

		$updated = 0;
		foreach ( $post_ids as $pid ) {
			if ( ! get_post( $pid ) ) {
				continue;
			}
			$raw = (string) get_post_meta( $pid, '_elementor_data', true );
			if ( '' === trim( $raw ) || '[]' === trim( $raw ) ) {
				self::clear_elementor_post_css( $pid );
				continue;
			}
			$nodes = json_decode( $raw, true );
			if ( ! is_array( $nodes ) ) {
				self::clear_elementor_post_css( $pid );
				continue;
			}
			$is_veltron_built = ( '' !== (string) get_post_meta( $pid, self::BUILT_META_KEY, true ) );
			$changed          = self::update_elementor_nodes_palette( $nodes, $surface, $tokens, $preset_id, $is_veltron_built );
			if ( $changed ) {
				update_post_meta( $pid, '_elementor_data', wp_slash( (string) wp_json_encode( $nodes ) ) );
				$updated++;
			}
			self::clear_elementor_post_css( $pid );
		}

		if ( class_exists( '\\Elementor\\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
		return $updated;
	}

	/**
	 * Recursively apply synced palette tokens & preset styles across Elementor widget nodes.
	 *
	 * @param array<int, array<string, mixed>> $nodes           Elementor node tree.
	 * @param string                           $surface         Surface key.
	 * @param array<string, mixed>             $tokens          Derived WCAG tokens.
	 * @param string                           $preset_id       Optional style preset slug.
	 * @param bool                             $is_veltron_built True when node tree was generated by Storefront_Builder.
	 */
	private static function update_elementor_nodes_palette( array &$nodes, string $surface, array $tokens, string $preset_id, bool $is_veltron_built ): bool {
		$changed  = false;
		$accent   = (string) ( $tokens['accent'] ?? '#141416' );
		$gold     = (string) ( $tokens['secondary'] ?? '#B8965A' );
		$btn_text = (string) ( $tokens['btn_text'] ?? '#FFFFFF' );
		$surface_c = (string) ( $tokens['surface'] ?? '#FAF8F4' );
		$card_bg  = (string) ( $tokens['card_bg'] ?? '#FFFFFF' );
		$text_ink = (string) ( $tokens['text'] ?? '#141416' );
		$muted    = (string) ( $tokens['muted'] ?? '#64748B' );
		$border   = (string) ( $tokens['border'] ?? '#E5E7EB' );
		$is_dark  = ! empty( $tokens['is_dark_surface'] ) || ! empty( $tokens['is_dark'] );

		$target_widgets = array(
			'shop_archive'   => array( 'aurashop_product_archive', 'aurashop_smart_filter', 'aurashop_product_showcase', 'wsp_personalized_carousel' ),
			'single_product' => array( 'wsp_full_product', 'aurashop_product_showcase' ),
			'cart'           => array( 'likadeo_luxury_cart', 'aurashop_product_showcase' ),
			'checkout'       => array( 'wsp_checkout_builder' ),
			'my_account'     => array( 'likadeo_account_dashboard' ),
		);
		$surface_widgets = $target_widgets[ $surface ] ?? array();

		foreach ( $nodes as &$node ) {
			if ( ! is_array( $node ) ) {
				continue;
			}
			$el_type = (string) ( $node['elType'] ?? '' );
			$w_type  = (string) ( $node['widgetType'] ?? '' );

			if ( 'widget' === $el_type && in_array( $w_type, $surface_widgets, true ) ) {
				if ( ! isset( $node['settings'] ) || ! is_array( $node['settings'] ) ) {
					$node['settings'] = array();
				}
				$s =& $node['settings'];

				if ( 'aurashop_product_archive' === $w_type ) {
					$s['accent_color']            = $accent;
					$s['btn_text_color']          = $btn_text;
					$s['gold_color']              = $gold;
					$s['card_bg_color']           = $card_bg;
					$s['card_border_color']       = $border;
					$s['card_hover_border_color'] = $gold;
					$s['card_title_color']        = $text_ink;
					$s['card_muted_color']        = $muted;
					if ( '' !== $preset_id && 'inherit' !== $preset_id ) {
						$s['card_design'] = $preset_id;
						$s['stage_tone']  = $is_dark ? 'obsidian_spotlight' : ( in_array( $preset_id, array( 'jewelry_crown', 'chic_boutique' ), true ) ? 'champagne_glow' : ( 'grocery_fresh' === $preset_id ? 'pure_white' : 'ivory' ) );
					}
					$changed = true;
				} elseif ( 'aurashop_smart_filter' === $w_type ) {
					$s['accent_color'] = $accent;
					$changed           = true;
				} elseif ( in_array( $w_type, array( 'aurashop_product_showcase', 'wsp_personalized_carousel' ), true ) ) {
					$s['accent_color']   = $accent;
					$s['btn_text_color'] = $btn_text;
					$s['gold_color']     = $gold;
					$s['surface_color']  = $card_bg;
					$s['text_color']     = $text_ink;
					$s['muted_color']    = $muted;
					$s['border_color']   = $border;
					if ( 'aurashop_product_showcase' === $w_type && '' !== $preset_id && in_array( $preset_id, array( 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' ), true ) ) {
						$s['showcase_style'] = $preset_id;
					}
					$changed = true;
				} elseif ( 'wsp_full_product' === $w_type ) {
					$s['accent_color']    = $accent;
					$s['secondary_color'] = $gold;
					$s['surface_color']   = $card_bg;
					$s['text_color']      = $text_ink;
					$s['border_color']    = $border;
					if ( '' !== $preset_id && 'inherit' !== $preset_id ) {
						$s['design_preset'] = $preset_id;
					}
					$changed = true;
				} elseif ( 'likadeo_luxury_cart' === $w_type ) {
					$s['accent_color']    = $accent;
					$s['secondary_color'] = $gold;
					$s['surface_color']   = $card_bg;
					$s['text_color']      = $text_ink;
					if ( '' !== $preset_id && 'inherit' !== $preset_id ) {
						$s['cart_style_preset'] = $preset_id;
					}
					$changed = true;
				} elseif ( 'wsp_checkout_builder' === $w_type ) {
					$s['accent_color']  = $accent;
					$s['surface_color'] = $card_bg;
					$s['text_color']    = $text_ink;
					if ( '' !== $preset_id && 'inherit' !== $preset_id ) {
						$s['style_preset'] = $preset_id;
					}
					$changed = true;
				} elseif ( 'likadeo_account_dashboard' === $w_type ) {
					$s['accent_color']  = $accent;
					$s['gold_color']    = $gold;
					$s['surface_color'] = $card_bg;
					$s['text_color']    = $text_ink;
					if ( '' !== $preset_id && 'inherit' !== $preset_id ) {
						$s['style_preset'] = $preset_id;
					}
					$changed = true;
				}
			} elseif ( $is_veltron_built && in_array( $el_type, array( 'container', 'section' ), true ) ) {
				if ( isset( $node['settings']['background_background'] ) && 'classic' === $node['settings']['background_background'] ) {
					$node['settings']['background_color'] = $is_dark ? $surface_c : $card_bg;
					if ( isset( $node['settings']['border_color'] ) ) {
						$node['settings']['border_color'] = $border;
					}
					$changed = true;
				}
			} elseif ( $is_veltron_built && 'widget' === $el_type && 'heading' === $w_type && isset( $node['settings']['title_color'] ) ) {
				$node['settings']['title_color'] = $text_ink;
				$changed                         = true;
			}

			if ( ! empty( $node['elements'] ) && is_array( $node['elements'] ) ) {
				if ( self::update_elementor_nodes_palette( $node['elements'], $surface, $tokens, $preset_id, $is_veltron_built ) ) {
					$changed = true;
				}
			}
		}
		unset( $node );
		return $changed;
	}
}
