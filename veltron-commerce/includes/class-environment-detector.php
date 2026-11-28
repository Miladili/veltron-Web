<?php
/**
 * Smart Store Environment, Theme, Builder, WooCommerce & Dependency Auto-Detector.
 *
 * Automatically inspects whatever WordPress + WooCommerce site Veltron Commerce is
 * installed on (theme, page builders, currencies, shipping zones, store pages,
 * product attributes, swatch/wishlist/invoice/SMTP/multilingual plugins) and
 * powers adaptive runtime fallbacks + actionable commercial setup guidance.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Environment_Detector {

	/**
	 * Option storing the auto-extracted color palette from the active website theme / Elementor Kit.
	 */
	const OPTION_DETECTED_PALETTE = 'wsp_detected_theme_palette';

	/**
	 * Per-request memoized report cache.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $summary_cache = null;

	/**
	 * Per-request memoized theme palette cache.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $theme_palette_cache = null;

	/**
	 * Resolve public store brand name (configurable override or site blog name).
	 */
	public static function get_store_name(): string {
		$opt_brand = trim( (string) get_option( 'wsp_store_brand_name', '' ) );
		if ( '' !== $opt_brand ) {
			return $opt_brand;
		}
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			$settings = Admin_Hub::get_settings();
			$custom   = trim( (string) ( $settings['store_brand_name'] ?? '' ) );
			if ( '' !== $custom ) {
				return $custom;
			}
		}
		$name = trim( wp_strip_all_tags( html_entity_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ) );
		return '' !== $name ? $name : __( 'Our Store', 'wsp-elementor-product' );
	}

	/**
	 * Detect active parent/child theme metadata.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_theme_info(): array {
		$theme       = wp_get_theme();
		$parent      = $theme->parent() ? $theme->parent() : $theme;
		$template    = strtolower( (string) get_template() );
		$stylesheet  = strtolower( (string) get_stylesheet() );
		$is_woodmart = defined( 'WOODMART_THEME_DIR' ) || function_exists( 'woodmart_get_opt' ) || 'woodmart' === $template;
		$is_block    = function_exists( 'wp_is_block_theme' ) && wp_is_block_theme();

		$known_key = 'generic';
		foreach (
			array(
				'woodmart'        => 'woodmart',
				'hello-elementor' => 'hello_elementor',
				'astra'           => 'astra',
				'storefront'      => 'storefront',
				'kadence'         => 'kadence',
				'oceanwp'         => 'oceanwp',
				'generatepress'   => 'generatepress',
				'flatsome'        => 'flatsome',
				'blocksy'         => 'blocksy',
			) as $needle => $slug
		) {
			if ( false !== strpos( $template, $needle ) || false !== strpos( $stylesheet, $needle ) ) {
				$known_key = $slug;
				break;
			}
		}
		if ( $is_woodmart ) {
			$known_key = 'woodmart';
		}

		return array(
			'key'           => $known_key,
			'name'          => (string) $parent->get( 'Name' ),
			'version'       => (string) $parent->get( 'Version' ),
			'child_name'    => $theme->parent() ? (string) $theme->get( 'Name' ) : '',
			'is_woodmart'   => $is_woodmart,
			'is_block'      => $is_block,
			'template_slug' => $template,
		);
	}

	/**
	 * Detect active page builders and WooCommerce companion plugins.
	 *
	 * @return array<string, bool>
	 */
	public static function get_plugin_flags(): array {
		$has_wc            = class_exists( 'WooCommerce' );
		$has_elementor     = did_action( 'elementor/loaded' ) || class_exists( '\Elementor\Plugin' );
		$has_elementor_pro = defined( 'ELEMENTOR_PRO_VERSION' ) || class_exists( '\ElementorPro\Plugin' );
		$has_wcboost       = class_exists( '\WCBoost\VariationSwatches\Plugin' ) || defined( 'WCBOOST_VARIATION_SWATCHES_FILE' );
		$has_wvs           = class_exists( 'Woo_Variation_Swatches' ) || defined( 'WOO_VARIATION_SWATCHES_PLUGIN_FILE' );
		$has_polylang      = function_exists( 'pll_current_language' ) || function_exists( 'PLL' );
		$has_wpml          = defined( 'ICL_SITEPRESS_VERSION' );
		$has_translatepress = defined( 'TRP_PLUGIN_VERSION' ) || function_exists( 'trp_get_languages' ) || isset( $GLOBALS['TRP_LANGUAGE'] );
		$has_weglot        = defined( 'WEGLOT_VERSION' ) || function_exists( 'weglot_get_current_language' );
		$has_challan       = class_exists( 'Challan' ) || function_exists( 'woo_invoice_init' ) || defined( 'WOO_INVOICE_VERSION' );
		$has_wcpdf         = class_exists( 'WPO_WCPDF' ) || function_exists( 'WPO_WCPDF' );
		$has_yith_wishlist = defined( 'YITH_WCWL' ) || class_exists( 'YITH_WCWL' );
		$has_ti_wishlist   = defined( 'TINVWL_VERSION' ) || function_exists( 'tinv_wishlist_template' );
		$has_smtp          = defined( 'WPMS_PLUGIN_VER' ) || defined( 'FLUENTMAIL_PLUGIN_FILE' ) || class_exists( 'Postman' ) || defined( 'POST_SMTP_VER' );

		return array(
			'woocommerce'    => $has_wc,
			'elementor'      => $has_elementor,
			'elementor_pro'  => $has_elementor_pro,
			'wcboost'        => $has_wcboost,
			'wvs'            => $has_wvs,
			'polylang'       => $has_polylang,
			'wpml'           => $has_wpml,
			'translatepress' => $has_translatepress,
			'weglot'         => $has_weglot,
			'challan'        => $has_challan,
			'wcpdf'          => $has_wcpdf,
			'yith_wishlist'  => $has_yith_wishlist,
			'ti_wishlist'    => $has_ti_wishlist,
			'smtp'           => $has_smtp,
		);
	}

	/**
	 * Convert a CSS hex / rgb() / rgba() string into normalized uppercase #RRGGBB, or '' if unusable/transparent.
	 *
	 * @param mixed $raw Raw color value from theme options / Elementor Kit / theme.json.
	 */
	public static function normalize_css_color( $raw ): string {
		if ( ! is_string( $raw ) ) {
			return '';
		}
		$val = trim( $raw );
		if ( '' === $val || 'transparent' === strtolower( $val ) || 'inherit' === strtolower( $val ) || false !== strpos( $val, 'var(' ) ) {
			return '';
		}
		if ( '#' === $val[0] ) {
			$hex = sanitize_hex_color( substr( $val, 0, 7 ) );
			if ( ! $hex ) {
				$hex = sanitize_hex_color( $val );
			}
			if ( ! $hex ) {
				return '';
			}
			if ( 4 === strlen( $hex ) ) {
				$hex = '#' . $hex[1] . $hex[1] . $hex[2] . $hex[2] . $hex[3] . $hex[3];
			}
			return strtoupper( $hex );
		}
		if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})\s*[,\s]\s*(\d{1,3})(?:\s*[,\/]\s*([0-9.]+))?\s*\)$/i', $val, $m ) ) {
			if ( isset( $m[4] ) && '' !== $m[4] && (float) $m[4] <= 0.08 ) {
				return '';
			}
			$r = max( 0, min( 255, (int) $m[1] ) );
			$g = max( 0, min( 255, (int) $m[2] ) );
			$b = max( 0, min( 255, (int) $m[3] ) );
			return sprintf( '#%02X%02X%02X', $r, $g, $b );
		}
		// Handle bare 6-char hex stored in Customizer `background_color` mod (e.g. 'faf8f4').
		if ( preg_match( '/^[0-9a-fA-F]{6}$/', $val ) ) {
			return '#' . strtoupper( $val );
		}
		return '';
	}

	/**
	 * Extract the active website's color palette from Elementor Global Kit, active Theme Options/Mods
	 * (WoodMart, Astra, Kadence, Blocksy, OceanWP, GeneratePress, Flatsome, Storefront, Hello),
	 * and WordPress Core `theme.json` Global Styles.
	 *
	 * @param bool $force_refresh Re-scan instead of returning cached snapshot.
	 * @return array<string, mixed>
	 */
	public static function detect_site_theme_palette( bool $force_refresh = false ): array {
		if ( ! $force_refresh && null !== self::$theme_palette_cache ) {
			return self::$theme_palette_cache;
		}

		$theme_info = self::get_theme_info();
		$kit_id     = (int) get_option( 'elementor_active_kit', 0 );
		$sig        = md5(
			wp_json_encode(
				array(
					'tpl'    => (string) get_stylesheet(),
					'kit'    => $kit_id,
					'kit_m'  => $kit_id > 0 ? (string) get_post_modified_time( 'U', true, $kit_id ) : '',
					'bg'     => (string) get_theme_mod( 'background_color', '' ),
					'tmod'   => (string) get_theme_mod( 'accent_color', '' ),
				)
			)
		);

		if ( ! $force_refresh ) {
			$saved = get_option( self::OPTION_DETECTED_PALETTE, array() );
			if ( is_array( $saved ) && ! empty( $saved['accent'] ) && ( (string) ( $saved['sig'] ?? '' ) === $sig ) ) {
				self::$theme_palette_cache = $saved;
				return self::$theme_palette_cache;
			}
		}

		$accent    = '';
		$secondary = '';
		$surface   = '';
		$card_bg   = '';
		$text      = '';
		$muted     = '';
		$border    = '';
		$sources   = array();

		$pick = static function ( string &$target, $candidate ) {
			if ( '' !== $target ) {
				return;
			}
			$c = self::normalize_css_color( $candidate );
			if ( '' !== $c ) {
				$target = $c;
			}
		};

		// 1. Popular WooCommerce Themes (Native Theme Options / Mods).
		$tkey = (string) $theme_info['key'];
		if ( 'woodmart' === $tkey ) {
			$wm_opts = get_option( 'xts-woodmart-options', array() );
			if ( is_array( $wm_opts ) && ! empty( $wm_opts ) ) {
				$sources[] = 'WoodMart Theme Options';
				$pick( $accent, $wm_opts['primary-color']['idle'] ?? ( $wm_opts['primary-color'] ?? '' ) );
				$pick( $accent, $wm_opts['btns_accent_bg']['idle'] ?? ( $wm_opts['btns_accent_bg'] ?? '' ) );
				$pick( $secondary, $wm_opts['secondary-color']['idle'] ?? ( $wm_opts['secondary-color'] ?? '' ) );
				$pick( $secondary, $wm_opts['link-color']['idle'] ?? ( $wm_opts['link-color'] ?? '' ) );
				$pick( $surface, $wm_opts['pages-background']['background-color'] ?? ( $wm_opts['pages_bg']['background-color'] ?? '' ) );
				$pick( $text, $wm_opts['text-font'][0]['color'] ?? ( $wm_opts['text-font']['color'] ?? '' ) );
			}
		} elseif ( 'astra' === $tkey ) {
			$astra = get_option( 'astra-settings', array() );
			if ( is_array( $astra ) && ! empty( $astra ) ) {
				$sources[] = 'Astra Customizer';
				$pal       = isset( $astra['global-color-palette']['palette'] ) && is_array( $astra['global-color-palette']['palette'] ) ? $astra['global-color-palette']['palette'] : array();
				$pick( $accent, $astra['theme-color'] ?? ( $astra['button-bg-color'] ?? ( $pal[0] ?? '' ) ) );
				$pick( $secondary, $astra['link-color'] ?? ( $pal[1] ?? '' ) );
				$pick( $text, $astra['text-color'] ?? ( $pal[2] ?? '' ) );
				$pick( $surface, $astra['site-layout-outside-bg-obj']['background-color'] ?? ( $pal[4] ?? '' ) );
				$pick( $card_bg, $astra['content-bg-obj-responsive']['desktop']['background-color'] ?? ( $pal[5] ?? '' ) );
			}
		} elseif ( 'kadence' === $tkey ) {
			$kpal = get_theme_mod( 'global_palette', '' );
			if ( is_string( $kpal ) && '' !== $kpal ) {
				$kpal = json_decode( $kpal, true );
			}
			if ( is_array( $kpal ) && ! empty( $kpal['palette'] ) ) {
				$sources[] = 'Kadence Global Palette';
				$kp        = (array) $kpal['palette'];
				$pick( $accent, $kp[0] ?? '' );
				$pick( $secondary, $kp[1] ?? '' );
				$pick( $text, $kp[2] ?? ( $kp[3] ?? '' ) );
				$pick( $muted, $kp[4] ?? '' );
				$pick( $border, $kp[6] ?? '' );
				$pick( $surface, $kp[7] ?? '' );
				$pick( $card_bg, $kp[8] ?? '' );
			}
		} elseif ( 'blocksy' === $tkey ) {
			$bpal = get_theme_mod( 'colorPalette', array() );
			if ( is_array( $bpal ) && ! empty( $bpal ) ) {
				$sources[] = 'Blocksy Color Palette';
				$pick( $accent, $bpal['color1']['color'] ?? '' );
				$pick( $secondary, $bpal['color2']['color'] ?? '' );
				$pick( $text, $bpal['color3']['color'] ?? ( $bpal['color4']['color'] ?? '' ) );
				$pick( $border, $bpal['color5']['color'] ?? '' );
				$pick( $surface, $bpal['color7']['color'] ?? '' );
				$pick( $card_bg, $bpal['color8']['color'] ?? '' );
			}
		} elseif ( 'generatepress' === $tkey ) {
			$gp_opts = get_option( 'generate_settings', array() );
			if ( is_array( $gp_opts ) && ! empty( $gp_opts ) ) {
				$sources[] = 'GeneratePress Customizer';
				$pick( $accent, $gp_opts['form_button_background_color'] ?? ( $gp_opts['link_color'] ?? '' ) );
				$pick( $secondary, $gp_opts['link_color_hover'] ?? ( $gp_opts['link_color'] ?? '' ) );
				$pick( $surface, $gp_opts['background_color'] ?? '' );
				$pick( $card_bg, $gp_opts['content_background_color'] ?? '' );
				$pick( $text, $gp_opts['text_color'] ?? '' );
				if ( ! empty( $gp_opts['global_colors'] ) && is_array( $gp_opts['global_colors'] ) ) {
					foreach ( $gp_opts['global_colors'] as $gc ) {
						$gslug = strtolower( (string) ( $gc['slug'] ?? $gc['name'] ?? '' ) );
						$gcol  = (string) ( $gc['color'] ?? '' );
						if ( false !== strpos( $gslug, 'accent' ) || false !== strpos( $gslug, 'primary' ) ) {
							$pick( $accent, $gcol );
						} elseif ( false !== strpos( $gslug, 'contrast' ) ) {
							$pick( $text, $gcol );
						} elseif ( false !== strpos( $gslug, 'base' ) ) {
							$pick( $surface, $gcol );
						}
					}
				}
			}
		} elseif ( 'oceanwp' === $tkey ) {
			$sources[] = 'OceanWP Customizer';
			$pick( $accent, get_theme_mod( 'ocean_primary_color', '' ) );
			$pick( $secondary, get_theme_mod( 'ocean_hover_primary_color', '' ) );
			$pick( $surface, get_theme_mod( 'ocean_background_color', '' ) );
			$pick( $border, get_theme_mod( 'ocean_main_border_color', '' ) );
		} elseif ( 'flatsome' === $tkey ) {
			$sources[] = 'Flatsome Theme Options';
			$pick( $accent, get_theme_mod( 'color_primary', '' ) );
			$pick( $secondary, get_theme_mod( 'color_secondary', '' ) );
			$pick( $text, get_theme_mod( 'color_texts', '' ) );
			$pick( $surface, get_theme_mod( 'body_bg', '' ) );
		} elseif ( 'storefront' === $tkey ) {
			$sources[] = 'Storefront Customizer';
			$pick( $accent, get_theme_mod( 'storefront_button_background_color', '' ) );
			$pick( $accent, get_theme_mod( 'storefront_accent_color', '' ) );
			$pick( $text, get_theme_mod( 'storefront_text_color', '' ) );
			$pick( $surface, get_theme_mod( 'background_color', '' ) );
		}

		// 2. Elementor Active Global Kit (system_colors + custom_colors + kit background/button).
		if ( $kit_id > 0 ) {
			$kit_settings = get_post_meta( $kit_id, '_elementor_page_settings', true );
			if ( is_array( $kit_settings ) && ! empty( $kit_settings ) ) {
				$el_found = false;
				foreach ( array( 'system_colors', 'custom_colors' ) as $grp_key ) {
					if ( empty( $kit_settings[ $grp_key ] ) || ! is_array( $kit_settings[ $grp_key ] ) ) {
						continue;
					}
					foreach ( $kit_settings[ $grp_key ] as $item ) {
						if ( ! is_array( $item ) || empty( $item['color'] ) ) {
							continue;
						}
						$cid   = strtolower( (string) ( $item['_id'] ?? $item['title'] ?? '' ) );
						$ccol  = self::normalize_css_color( $item['color'] );
						if ( '' === $ccol ) {
							continue;
						}
						$el_found = true;
						if ( 'primary' === $cid || false !== strpos( $cid, 'brand' ) ) {
							$pick( $accent, $ccol );
						} elseif ( 'accent' === $cid || 'secondary' === $cid || false !== strpos( $cid, 'gold' ) ) {
							$pick( $secondary, $ccol );
						} elseif ( 'text' === $cid ) {
							$pick( $text, $ccol );
						} elseif ( false !== strpos( $cid, 'surface' ) || false !== strpos( $cid, 'bg' ) || false !== strpos( $cid, 'background' ) ) {
							$pick( $surface, $ccol );
						}
					}
				}
				if ( ! empty( $kit_settings['button_background_color'] ) ) {
					$pick( $accent, $kit_settings['button_background_color'] );
					$el_found = true;
				}
				if ( ! empty( $kit_settings['body_background_color'] ) ) {
					$pick( $surface, $kit_settings['body_background_color'] );
					$el_found = true;
				}
				if ( $el_found ) {
					$sources[] = 'Elementor Global Kit';
				}
			}
		}

		// 3. WordPress Core `theme.json` Global Styles (WP 5.9+ & FSE Block Themes).
		if ( function_exists( 'wp_get_global_styles' ) ) {
			$g_styles = wp_get_global_styles();
			if ( is_array( $g_styles ) ) {
				$gs_found = false;
				if ( ! empty( $g_styles['elements']['button']['color']['background'] ) ) {
					$pick( $accent, $g_styles['elements']['button']['color']['background'] );
					$gs_found = true;
				}
				if ( ! empty( $g_styles['elements']['link']['color']['text'] ) ) {
					$pick( $secondary, $g_styles['elements']['link']['color']['text'] );
					$gs_found = true;
				}
				if ( ! empty( $g_styles['color']['background'] ) ) {
					$pick( $surface, $g_styles['color']['background'] );
					$gs_found = true;
				}
				if ( ! empty( $g_styles['color']['text'] ) ) {
					$pick( $text, $g_styles['color']['text'] );
					$gs_found = true;
				}
				if ( $gs_found ) {
					$sources[] = 'WordPress Global Styles (theme.json)';
				}
			}
		}
		if ( function_exists( 'wp_get_global_settings' ) ) {
			$theme_pal = wp_get_global_settings( array( 'color', 'palette', 'theme' ) );
			if ( is_array( $theme_pal ) && ! empty( $theme_pal ) ) {
				$tp_found = false;
				foreach ( $theme_pal as $entry ) {
					if ( ! is_array( $entry ) || empty( $entry['color'] ) ) {
						continue;
					}
					$slug = strtolower( (string) ( $entry['slug'] ?? $entry['name'] ?? '' ) );
					$col  = self::normalize_css_color( $entry['color'] );
					if ( '' === $col ) {
						continue;
					}
					$tp_found = true;
					if ( false !== strpos( $slug, 'primary' ) || false !== strpos( $slug, 'accent' ) ) {
						$pick( $accent, $col );
					} elseif ( false !== strpos( $slug, 'secondary' ) ) {
						$pick( $secondary, $col );
					} elseif ( false !== strpos( $slug, 'contrast' ) || false !== strpos( $slug, 'foreground' ) || false !== strpos( $slug, 'dark' ) ) {
						$pick( $text, $col );
					} elseif ( false !== strpos( $slug, 'base' ) || false !== strpos( $slug, 'background' ) || false !== strpos( $slug, 'surface' ) ) {
						$pick( $surface, $col );
					}
				}
				if ( $tp_found && ! in_array( 'WordPress Global Styles (theme.json)', $sources, true ) ) {
					$sources[] = 'WordPress Theme Palette (theme.json)';
				}
			}
		}

		// 4. Standard WordPress Customizer fallback mods.
		$pick( $accent, get_theme_mod( 'accent_color', '' ) );
		$pick( $accent, get_theme_mod( 'primary_color', '' ) );
		$pick( $surface, get_background_color() );
		if ( 'blank' !== get_header_textcolor() ) {
			$pick( $text, get_header_textcolor() );
		}

		$has_detected = ( '' !== $accent || '' !== $secondary || '' !== $surface || '' !== $text );
		if ( '' === $accent && '' !== $text ) {
			$accent = $text;
		}
		if ( '' === $accent ) {
			$accent = '#18181B';
		}
		if ( '' === $secondary ) {
			$secondary = $accent;
		}
		if ( '' === $surface ) {
			$surface = '#F8FAFC';
		}
		if ( '' === $card_bg ) {
			$card_bg = ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) && Industry_Presets::is_dark( $surface ) )
				? Industry_Presets::adjust_hex_brightness( $surface, 6 )
				: '#FFFFFF';
		}
		if ( '' === $text ) {
			$text = ( class_exists( __NAMESPACE__ . '\\Industry_Presets' ) && Industry_Presets::is_dark( $card_bg ) )
				? '#F4F4F5'
				: '#18181B';
		}

		$raw_tokens = array(
			'accent'        => $accent,
			'secondary'     => $secondary,
			'surface'       => $surface,
			'card_bg'       => $card_bg,
			'text'          => $text,
			'muted'         => $muted,
			'border'        => $border,
			'border_radius' => 14,
		);
		$derived    = class_exists( __NAMESPACE__ . '\\Industry_Presets' )
			? Industry_Presets::derive_palette_tokens( $raw_tokens )
			: $raw_tokens;

		$sources = array_values( array_unique( array_filter( $sources ) ) );
		if ( empty( $sources ) ) {
			$sources[] = trim( (string) ( $theme_info['name'] ?: 'WordPress Theme' ) );
		}

		$out = array(
			'sig'           => $sig,
			'detected'      => $has_detected,
			'theme_key'     => (string) $theme_info['key'],
			'theme_name'    => (string) ( $theme_info['name'] ?: 'WordPress Theme' ),
			'source_label'  => implode( ' + ', $sources ),
			'accent'        => (string) ( $derived['accent'] ?? $accent ),
			'accent_hover'  => (string) ( $derived['accent_hover'] ?? $accent ),
			'secondary'     => (string) ( $derived['secondary'] ?? $secondary ),
			'surface'       => (string) ( $derived['surface'] ?? $surface ),
			'card_bg'       => (string) ( $derived['card_bg'] ?? $card_bg ),
			'text'          => (string) ( $derived['text'] ?? $text ),
			'muted'         => (string) ( $derived['muted'] ?? '#64748B' ),
			'border'        => (string) ( $derived['border'] ?? '#E2E8F0' ),
			'btn_text'      => (string) ( $derived['btn_text'] ?? '#FFFFFF' ),
			'is_dark'       => ! empty( $derived['is_dark_surface'] ) || ! empty( $derived['is_dark_card'] ),
			'radius'        => (int) ( $derived['radius'] ?? 14 ),
			'extracted_at'  => gmdate( 'Y-m-d H:i:s' ),
		);

		self::$theme_palette_cache = $out;
		update_option( self::OPTION_DETECTED_PALETTE, $out, false );
		return $out;
	}

	/**
	 * Refresh & persist the extracted website theme palette option (called on activation & theme changes).
	 *
	 * @return array<string, mixed>
	 */
	public static function sync_site_theme_palette_option(): array {
		self::$theme_palette_cache = null;
		return self::detect_site_theme_palette( true );
	}

	/**
	 * Resolve configured WooCommerce free shipping minimum order amount (returns 0.0 when none set).
	 */
	public static function get_free_shipping_min_amount(): float {
		if ( class_exists( __NAMESPACE__ . '\\Plugin' ) && method_exists( Plugin::class, 'get_wc_free_shipping_min_amount' ) ) {
			$val = Plugin::get_wc_free_shipping_min_amount();
			return ( is_numeric( $val ) && (float) $val > 0 ) ? (float) $val : 0.0;
		}
		return 0.0;
	}

	/**
	 * Auto-detect wishlist count & URL across WoodMart, YITH WCWL, TI Wishlist, or custom filter.
	 *
	 * @return array{active: bool, provider: string, count: int, url: string}
	 */
	public static function get_wishlist_info(): array {
		$info = array(
			'active'   => false,
			'provider' => '',
			'count'    => 0,
			'url'      => '',
		);

		if ( function_exists( 'woodmart_get_wishlist_count' ) && function_exists( 'woodmart_get_wishlist_page_url' ) ) {
			$info['active']   = true;
			$info['provider'] = 'woodmart';
			$info['count']    = (int) woodmart_get_wishlist_count();
			$info['url']      = (string) woodmart_get_wishlist_page_url();
		} elseif ( function_exists( 'yith_wcwl_count_all_products' ) ) {
			$info['active']   = true;
			$info['provider'] = 'yith';
			$info['count']    = (int) yith_wcwl_count_all_products();
			if ( class_exists( 'YITH_WCWL' ) && method_exists( 'YITH_WCWL', 'get_instance' ) ) {
				$inst        = \YITH_WCWL::get_instance();
				$info['url'] = method_exists( $inst, 'get_wishlist_url' ) ? (string) $inst->get_wishlist_url() : '';
			}
			if ( '' === $info['url'] && function_exists( 'YITH_WCWL' ) && method_exists( YITH_WCWL(), 'get_wishlist_url' ) ) {
				$info['url'] = (string) YITH_WCWL()->get_wishlist_url();
			}
		} elseif ( function_exists( 'tinv_url_wishlist_default' ) ) {
			$info['active']   = true;
			$info['provider'] = 'ti_wishlist';
			$info['url']      = (string) tinv_url_wishlist_default();
			if ( class_exists( '\TInvWL_Public_WishlistCounter' ) && method_exists( '\TInvWL_Public_WishlistCounter', 'counter' ) ) {
				$info['count'] = (int) \TInvWL_Public_WishlistCounter::counter();
			}
		}

		$filtered = apply_filters( 'wsp_wishlist_info', $info );
		return is_array( $filtered ) ? $filtered : $info;
	}

	/**
	 * Auto-detect store pages (Shop, Cart, Checkout, My Account, Terms, Privacy/Returns).
	 *
	 * @return array<string, array{id: int, url: string, exists: bool, is_elementor: bool, has_block: bool}>
	 */
	public static function get_store_pages(): array {
		$keys  = array( 'shop', 'cart', 'checkout', 'myaccount', 'terms' );
		$pages = array();

		foreach ( $keys as $key ) {
			$id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( $key ) : 0;
			if ( $id > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
				$id = Polylang_Compat::translate_post_id( $id );
			}
			$exists       = $id > 0 && 'publish' === get_post_status( $id );
			$is_elementor = $exists && 'builder' === get_post_meta( $id, '_elementor_edit_mode', true );
			$has_block    = false;
			if ( $exists ) {
				$content   = (string) get_post_field( 'post_content', $id );
				$has_block = false !== strpos( $content, '<!-- wp:woocommerce/' );
			}
			$pages[ $key ] = array(
				'id'           => $id,
				'url'          => $exists ? (string) get_permalink( $id ) : '',
				'exists'       => $exists,
				'is_elementor' => $is_elementor,
				'has_block'    => $has_block,
			);
		}

		// Privacy / Return & Refund policy fallback page.
		$privacy_id = (int) get_option( 'wp_page_for_privacy_policy', 0 );
		if ( $privacy_id > 0 && class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ) {
			$privacy_id = Polylang_Compat::translate_post_id( $privacy_id );
		}
		$priv_exists      = $privacy_id > 0 && 'publish' === get_post_status( $privacy_id );
		$pages['privacy'] = array(
			'id'           => $privacy_id,
			'url'          => $priv_exists ? (string) get_permalink( $privacy_id ) : '',
			'exists'       => $priv_exists,
			'is_elementor' => false,
			'has_block'    => false,
		);

		return $pages;
	}

	/**
	 * Fetch all Elementor Library templates and Elementor-built pages available for connecting to Storefront pages.
	 *
	 * @return array<int, array{id: int, title: string, type: string, post_type: string, edit_url: string}>
	 */
	public static function get_elementor_templates(): array {
		$items = array();

		$posts = get_posts(
			array(
				'post_type'      => array( 'elementor_library', 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => 200,
				'orderby'        => 'title',
				'order'          => 'ASC',
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => '_elementor_edit_mode',
						'value' => 'builder',
					),
				),
			)
		);

		if ( empty( $posts ) || ! is_array( $posts ) ) {
			// Also include elementor_library items even if _elementor_edit_mode isn't indexed yet.
			$posts = get_posts(
				array(
					'post_type'      => 'elementor_library',
					'post_status'    => 'publish',
					'posts_per_page' => 100,
					'orderby'        => 'title',
					'order'          => 'ASC',
				)
			);
		}

		foreach ( (array) $posts as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			$tmpl_type = 'elementor_library' === $post->post_type
				? (string) get_post_meta( $post->ID, '_elementor_template_type', true )
				: 'wp_page';
			if ( 'kit' === $tmpl_type ) {
				continue;
			}
			if ( '' === $tmpl_type ) {
				$tmpl_type = 'section';
			}

			$items[] = array(
				'id'        => (int) $post->ID,
				'title'     => (string) ( '' !== $post->post_title ? $post->post_title : '#' . $post->ID ),
				'type'      => $tmpl_type,
				'post_type' => (string) $post->post_type,
				'edit_url'  => admin_url( 'post.php?post=' . (int) $post->ID . '&action=elementor' ),
			);
		}

		// Show dedicated Elementor Library templates first, then regular WordPress pages built with Elementor.
		usort(
			$items,
			static function ( array $a, array $b ): int {
				$a_is_lib = ( 'elementor_library' === $a['post_type'] ) ? 0 : 1;
				$b_is_lib = ( 'elementor_library' === $b['post_type'] ) ? 0 : 1;
				if ( $a_is_lib !== $b_is_lib ) {
					return $a_is_lib <=> $b_is_lib;
				}
				return strcasecmp( $a['title'], $b['title'] );
			}
		);

		return $items;
	}

	/**
	 * Build a complete site environment summary for Admin Hub & automated behaviors.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_environment_summary(): array {
		if ( null !== self::$summary_cache ) {
			return self::$summary_cache;
		}

		$theme    = self::get_theme_info();
		$plugins  = self::get_plugin_flags();
		$pages    = self::get_store_pages();
		$wishlist = self::get_wishlist_info();
		$lang     = class_exists( __NAMESPACE__ . '\\Polylang_Compat' ) ? Polylang_Compat::current_lang() : strtolower( substr( (string) get_locale(), 0, 2 ) );

		$currency_code = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';
		$currency_sym  = function_exists( 'get_woocommerce_currency_symbol' ) ? html_entity_decode( (string) get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' ) : '$';
		$free_ship_min = class_exists( __NAMESPACE__ . '\\Plugin' ) ? Plugin::get_wc_free_shipping_min_amount() : null;

		$attr_count = 0;
		if ( function_exists( 'wc_get_attribute_taxonomies' ) ) {
			$attr_count = count( (array) wc_get_attribute_taxonomies() );
		}

		$pll_langs = array();
		if ( function_exists( 'pll_languages_list' ) ) {
			$pll_langs = (array) pll_languages_list( array( 'fields' => 'slug' ) );
		}

		self::$summary_cache = array(
			'store_name'     => self::get_store_name(),
			'theme'          => $theme,
			'plugins'        => $plugins,
			'pages'          => $pages,
			'wishlist'       => $wishlist,
			'lang'           => $lang,
			'locale'         => (string) get_locale(),
			'is_rtl'         => is_rtl(),
			'polylang_langs' => $pll_langs,
			'currency_code'  => $currency_code,
			'currency_sym'   => $currency_sym,
			'free_ship_min'  => $free_ship_min,
			'attr_count'     => $attr_count,
		);

		return self::$summary_cache;
	}

	/**
	 * Build the Dependency & Capability Readiness Matrix for Admin Hub & setup notices.
	 *
	 * Explains exactly which companion plugin is needed for which feature and what
	 * native fallback (if any) Veltron Commerce activates automatically when absent.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_dependency_report(): array {
		$env     = self::get_environment_summary();
		$plugins = $env['plugins'];
		$theme   = $env['theme'];
		$items   = array();

		// 1. WooCommerce (Required Core).
		$items[] = array(
			'slug'        => 'woocommerce',
			'name'        => __( 'WooCommerce', 'wsp-elementor-product' ),
			'level'       => 'required',
			'status'      => $plugins['woocommerce'] ? 'ok' : 'missing_required',
			'status_text' => $plugins['woocommerce']
				? sprintf( 'v%s %s', defined( 'WC_VERSION' ) ? WC_VERSION : '', __( 'Active', 'wsp-elementor-product' ) )
				: __( 'Required — Inactive', 'wsp-elementor-product' ),
			'feature'     => __( 'All Single Product, Cart, Showcase, Filter, Loyalty & Account modules', 'wsp-elementor-product' ),
			'advice'      => $plugins['woocommerce']
				? sprintf(
					/* translators: 1: currency code, 2: currency symbol, 3: attribute count */
					__( 'Detected currency %1$s (%2$s) and %3$d product attribute taxonomies.', 'wsp-elementor-product' ),
					$env['currency_code'],
					$env['currency_sym'],
					$env['attr_count']
				)
				: __( 'Install and activate WooCommerce to unlock all eCommerce widgets and engines.', 'wsp-elementor-product' ),
			'install_url' => admin_url( 'plugin-install.php?s=woocommerce&tab=search&type=term' ),
		);

		// 2. Elementor (Required for Visual Builder & Custom Template Assignment).
		$items[] = array(
			'slug'        => 'elementor',
			'name'        => __( 'Elementor Website Builder', 'wsp-elementor-product' ),
			'level'       => 'recommended',
			'status'      => $plugins['elementor'] ? 'ok' : 'missing_recommended',
			'status_text' => $plugins['elementor']
				? sprintf( 'v%s %s', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '', __( 'Active', 'wsp-elementor-product' ) )
				: __( 'Not Active (Shortcodes Still Work)', 'wsp-elementor-product' ),
			'feature'     => __( 'All 22+ Elementor drag-and-drop widgets & connecting custom Elementor templates in Template Takeover', 'wsp-elementor-product' ),
			'advice'      => $plugins['elementor']
				? ( $plugins['elementor_pro']
					? __( 'Elementor & Elementor Pro active. Veltron Commerce Template Takeover overrides Elementor Pro when explicitly turned on.', 'wsp-elementor-product' )
					: __( 'Elementor Free active — Elementor Pro is NOT required! Use Veltron Commerce Template Takeover to connect Elementor templates directly.', 'wsp-elementor-product' ) )
				: __( 'Install Elementor to use drag-and-drop widgets or connect custom Elementor templates. Built-in shortcodes ([veltron_cart], [veltron_showcase], [veltron_dashboard]) still work without it.', 'wsp-elementor-product' ),
			'install_url' => admin_url( 'plugin-install.php?s=elementor&tab=search&type=term' ),
		);

		// 3. WCBoost Variation Swatches (Recommended for Single Product Swatches).
		$sw_active = $plugins['wcboost'] || $plugins['wvs'] || $theme['is_woodmart'];
		$items[]   = array(
			'slug'        => 'wcboost-variation-swatches',
			'name'        => __( 'WCBoost – Variation Swatches', 'wsp-elementor-product' ),
			'level'       => 'recommended',
			'status'      => $plugins['wcboost'] ? 'ok' : 'fallback_active',
			'status_text' => $plugins['wcboost']
				? __( 'Active', 'wsp-elementor-product' )
				: __( 'Not Installed — Native Swatch Fallback Active', 'wsp-elementor-product' ),
			'feature'     => __( 'Attribute image/color/button swatches on Single Product Builder & Modular Add-to-Cart widgets', 'wsp-elementor-product' ),
			'advice'      => $plugins['wcboost']
				? __( 'Full WCBoost Variation Swatches DOM & term metadata active.', 'wsp-elementor-product' )
				: ( $sw_active
					? __( 'WCBoost is not installed; Veltron Commerce automatically activated its built-in Swatch Renderer using your existing variation/attribute images & colors. Install WCBoost for dedicated term-swatch controls.', 'wsp-elementor-product' )
					: __( 'Install "WCBoost - Variation Swatches" for full image/color attribute management. Meanwhile, Veltron Commerce automatically renders tactile fallback swatches from your variation images & colors.', 'wsp-elementor-product' ) ),
			'install_url' => admin_url( 'plugin-install.php?s=wcboost+variation+swatches&tab=search&type=term' ),
		);

		// 4. Polylang / WPML / TranslatePress / Weglot (Optional Multilingual).
		$ml_active = $plugins['polylang'] || $plugins['wpml'] || ! empty( $plugins['translatepress'] ) || ! empty( $plugins['weglot'] );
		$ml_status = $plugins['polylang']
			? sprintf( '%s (%s)', __( 'Polylang Active', 'wsp-elementor-product' ), strtoupper( implode( '/', (array) $env['polylang_langs'] ) ) )
			: ( $plugins['wpml']
				? __( 'WPML Active', 'wsp-elementor-product' )
				: ( ! empty( $plugins['translatepress'] )
					? __( 'TranslatePress Active', 'wsp-elementor-product' )
					: ( ! empty( $plugins['weglot'] )
						? __( 'Weglot Active', 'wsp-elementor-product' )
						: sprintf( '%s (%s)', __( 'Single-Language Mode', 'wsp-elementor-product' ), $env['locale'] ) ) ) );
		$items[]   = array(
			'slug'        => 'polylang',
			'name'        => __( 'Polylang / WPML / TranslatePress (Multilingual)', 'wsp-elementor-product' ),
			'level'       => 'optional',
			'status'      => $ml_active ? 'ok' : 'optional_single',
			'status_text' => $ml_status,
			'feature'     => __( 'Multi-language widget dictionaries, per-language Loyalty Email/SMS templates & customer language tracking', 'wsp-elementor-product' ),
			'advice'      => $ml_active
				? __( 'Multilingual sync active across widgets, Loyalty notifications, and Elementor templates.', 'wsp-elementor-product' )
				: sprintf(
					/* translators: %s: WordPress locale */
					__( 'Not required for single-language stores (running smoothly on %s). Install Polylang/WPML/TranslatePress only if your store serves multiple languages.', 'wsp-elementor-product' ),
					$env['locale']
				),
			'install_url' => admin_url( 'plugin-install.php?s=polylang&tab=search&type=term' ),
		);

		// 5. Wishlist Integration.
		$wl = $env['wishlist'];
		$items[] = array(
			'slug'        => 'yith-woocommerce-wishlist',
			'name'        => __( 'Wishlist Plugin (WoodMart / YITH / TI)', 'wsp-elementor-product' ),
			'level'       => 'optional',
			'status'      => $wl['active'] ? 'ok' : 'optional_missing',
			'status_text' => $wl['active']
				? sprintf( '%s (%s)', __( 'Connected', 'wsp-elementor-product' ), strtoupper( $wl['provider'] ) )
				: __( 'Optional — Not Detected', 'wsp-elementor-product' ),
			'feature'     => __( 'Wishlist button & live Wishlist counter tile in Luxury Account Dashboard', 'wsp-elementor-product' ),
			'advice'      => $wl['active']
				? __( 'Wishlist counter & link automatically synced with Account Dashboard.', 'wsp-elementor-product' )
				: __( 'Install YITH WooCommerce Wishlist or TI WooCommerce Wishlist (or enable WoodMart Wishlist) to activate live Wishlist counts in My Account.', 'wsp-elementor-product' ),
			'install_url' => admin_url( 'plugin-install.php?s=ti+woocommerce+wishlist&tab=search&type=term' ),
		);

		// 6. PDF Invoices + SMTP Mailer.
		$inv_ok = $plugins['challan'] || $plugins['wcpdf'];
		$items[] = array(
			'slug'        => 'woocommerce-pdf-invoices-packing-slips',
			'name'        => __( 'PDF Invoices & SMTP Mailer', 'wsp-elementor-product' ),
			'level'       => 'optional',
			'status'      => ( $inv_ok && $plugins['smtp'] ) ? 'ok' : 'optional_missing',
			'status_text' => sprintf(
				'%s / %s',
				$inv_ok ? __( 'Invoice OK', 'wsp-elementor-product' ) : __( 'No PDF Invoice', 'wsp-elementor-product' ),
				$plugins['smtp'] ? __( 'SMTP OK', 'wsp-elementor-product' ) : __( 'Default WP Mail', 'wsp-elementor-product' )
			),
			'feature'     => __( 'One-click PDF Invoice download in Account Orders & reliable Loyalty Email delivery', 'wsp-elementor-product' ),
			'advice'      => __( 'Supports Challan Pro / WooCommerce PDF Invoices for order invoice buttons and WP Mail SMTP / FluentSMTP (or built-in SMTP fallback) for Loyalty notifications.', 'wsp-elementor-product' ),
			'install_url' => admin_url( 'plugin-install.php?s=wp+mail+smtp&tab=search&type=term' ),
		);

		return $items;
	}
}
