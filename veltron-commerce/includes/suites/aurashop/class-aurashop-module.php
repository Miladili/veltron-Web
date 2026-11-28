<?php
/**
 * Integrated Smart Filter, Archive & Showcase Suite Module for Veltron Commerce.
 *
 * Integrates smart facet filtering, archive grid, and showcase widgets natively into Veltron Commerce with:
 *  - Per-suite and per-widget enable/disable governance via Admin_Hub
 *  - Full backward compatibility (widget slugs, Elementor control, DB index table, AJAX/REST endpoints, CSS/JS handles)
 *  - Safe duplicate-plugin detection if standalone legacy filter suite is still active during migration
 *  - Dedicated Veltron Commerce -> Smart Filter & Showcase management screen
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Suites;

use WSP_Elementor_Product\Admin_Hub;
use WSP_Elementor_Product\Polylang_Compat;

defined( 'ABSPATH' ) || exit;

final class AuraShop_Module {

	const SUITE_VERSION = '4.5.7';
	const OPTION_KEY    = 'wsp_aurashop_settings';
	const PAGE_SLUG     = 'wsp-smart-suite';
	const NONCE_SAVE    = 'wsp_aurashop_save';
	const NONCE_REINDEX = 'wsp_aurashop_reindex';
	const NONCE_CACHE   = 'wsp_aurashop_clear_cache';

	/**
	 * Singleton instance.
	 *
	 * @var AuraShop_Module|null
	 */
	private static $instance = null;

	/**
	 * Whether standalone aurashop-smart-suite plugin was already loaded before WSP.
	 *
	 * @var bool
	 */
	private static $standalone_conflict = false;

	/**
	 * Cached module options.
	 *
	 * @var array<string, mixed>|null
	 */
	private static $options_cache = null;

	/**
	 * Whether frontend assets were registered this request.
	 *
	 * @var bool
	 */
	private $assets_registered = false;

	/**
	 * Whether archive/filter assets were enqueued this request.
	 *
	 * @var bool
	 */
	private $assets_enqueued = false;

	/**
	 * Whether AuraShopConfig was localized this request.
	 *
	 * @var bool
	 */
	private $frontend_localized = false;

	/**
	 * Whether AuraShopShowcaseConfig was localized this request.
	 *
	 * @var bool
	 */
	private $showcase_localized = false;

	/**
	 * Get singleton instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Base filesystem path for the integrated AuraShop suite.
	 */
	public static function base_path(): string {
		return WSP_PLUGIN_DIR . 'includes/suites/aurashop/';
	}

	/**
	 * Base URL for the integrated AuraShop suite.
	 */
	public static function base_url(): string {
		return WSP_PLUGIN_URL . 'includes/suites/aurashop/';
	}

	/**
	 * Resolve asset URL cleanly inside WSP.
	 *
	 * @param string $relative_path Path relative to suite root.
	 */
	public static function asset_url( string $relative_path ): string {
		return self::base_url() . ltrim( $relative_path, '/' );
	}

	/**
	 * Check whether the standalone aurashop-smart-suite plugin is still active.
	 */
	public static function has_standalone_conflict(): bool {
		return self::$standalone_conflict;
	}

	/**
	 * Flush cached module options so subsequent reads in the same request reflect fresh writes.
	 */
	public static function flush_settings_cache(): void {
		self::$options_cache = null;
	}

	/**
	 * Get saved module settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings(): array {
		if ( null !== self::$options_cache ) {
			return self::$options_cache;
		}
		$saved = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $saved ) ) {
			$saved = array();
		}
		$defaults            = array(
			'show_admin_bar_reindex'  => true,
			'auto_enqueue_archive'    => true,
			'enable_quick_view_modal' => true,
			'sync_widget_categories'  => 'aurashop', // 'aurashop' | 'both'
			'enforce_global'          => 'no',
			'card_design'             => 'inherit',
			'filter_design'           => 'inherit',
			'showcase_style'          => 'inherit',
			'columns_desktop'         => 0,
			'accent_color'            => '',
			'gold_color'              => '',
			'surface_color'           => '',
			'text_color'              => '',
			'card_radius'             => '',
			'simple_qty_stepper'      => 'no',
			'show_domain_pills'       => 'no',
			'active_vertical'         => 'modern_general',
		);
		$valid_cards         = array( 'inherit', 'likadeo_minimal', 'chic_boutique', 'jewelry_crown', 'obsidian_atelier', 'glass_modern', 'modern_editorial', 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier', 'custom_template' );
		$valid_filters       = array( 'inherit', 'design_1', 'design_2', 'design_3', 'design_4', 'design_5', 'design_6' );
		$valid_showcases     = array( 'inherit', 'aurum', 'noir', 'pearl', 'editorial', 'prism', 'archive', 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' );
		$valid_verticals     = array( 'modern_general', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier', 'jewelry_luxury', 'lighter_vape' );

		self::$options_cache = array(
			'show_admin_bar_reindex'  => array_key_exists( 'show_admin_bar_reindex', $saved ) ? (bool) $saved['show_admin_bar_reindex'] : $defaults['show_admin_bar_reindex'],
			'auto_enqueue_archive'    => array_key_exists( 'auto_enqueue_archive', $saved ) ? (bool) $saved['auto_enqueue_archive'] : $defaults['auto_enqueue_archive'],
			'enable_quick_view_modal' => array_key_exists( 'enable_quick_view_modal', $saved ) ? (bool) $saved['enable_quick_view_modal'] : $defaults['enable_quick_view_modal'],
			'sync_widget_categories'  => in_array( (string) ( $saved['sync_widget_categories'] ?? 'aurashop' ), array( 'aurashop', 'both' ), true )
				? (string) $saved['sync_widget_categories']
				: 'aurashop',
			'enforce_global'          => ( 'yes' === ( $saved['enforce_global'] ?? 'no' ) ) ? 'yes' : 'no',
			'card_design'             => in_array( (string) ( $saved['card_design'] ?? 'inherit' ), $valid_cards, true ) ? (string) $saved['card_design'] : 'inherit',
			'filter_design'           => in_array( (string) ( $saved['filter_design'] ?? 'inherit' ), $valid_filters, true ) ? (string) $saved['filter_design'] : 'inherit',
			'showcase_style'          => in_array( (string) ( $saved['showcase_style'] ?? 'inherit' ), $valid_showcases, true ) ? (string) $saved['showcase_style'] : 'inherit',
			'columns_desktop'         => isset( $saved['columns_desktop'] ) ? max( 0, min( 6, (int) $saved['columns_desktop'] ) ) : 0,
			'accent_color'            => sanitize_hex_color( (string) ( $saved['accent_color'] ?? '' ) ) ?: '',
			'gold_color'              => sanitize_hex_color( (string) ( $saved['gold_color'] ?? '' ) ) ?: '',
			'surface_color'           => sanitize_hex_color( (string) ( $saved['surface_color'] ?? '' ) ) ?: '',
			'text_color'              => sanitize_hex_color( (string) ( $saved['text_color'] ?? '' ) ) ?: '',
			'card_radius'             => ( isset( $saved['card_radius'] ) && '' !== (string) $saved['card_radius'] ) ? (string) max( 0, min( 32, (int) $saved['card_radius'] ) ) : '',
			'simple_qty_stepper'      => ( 'yes' === ( $saved['simple_qty_stepper'] ?? 'no' ) ) ? 'yes' : 'no',
			'show_domain_pills'       => ( 'yes' === ( $saved['show_domain_pills'] ?? 'no' ) ) ? 'yes' : 'no',
			'active_vertical'         => in_array( (string) ( $saved['active_vertical'] ?? 'modern_general' ), $valid_verticals, true ) ? (string) $saved['active_vertical'] : 'modern_general',
		);
		return self::$options_cache;
	}

	/**
	 * Apply saved AuraShop Dashboard defaults/overrides onto a widget's Elementor settings array.
	 *
	 * Elementor-First Priority:
	 * - Controls set to 'inherit', 'auto', or empty always fall back cleanly to Dashboard presets.
	 * - Explicit choices made inside Elementor (such as switching Card Design, selecting `custom_template`,
	 *   changing Filter Layout, or toggling columns) ALWAYS take priority unless strict lock (`enforce_global === 'yes'`)
	 *   was explicitly enabled by the admin.
	 *
	 * @param array<string, mixed> $settings      Elementor raw/normalized settings.
	 * @param string               $kind          'archive' | 'filter' | 'showcase'.
	 * @param array<string, mixed> $explicit_raw  Optional raw Elementor settings (`$widget->get_raw_data()['settings']`) to detect explicit edits.
	 * @return array<string, mixed>
	 */
	public static function apply_dashboard_overrides( array $settings, string $kind = 'archive', array $explicit_raw = array() ): array {
		$cfg          = self::get_settings();
		$strict_lock  = ( 'yes' === ( $cfg['enforce_global'] ?? 'no' ) );
		$card_presets = class_exists( Industry_Presets::class ) ? Industry_Presets::get_card_design_presets() : array();

		$is_explicit = static function ( string $key ) use ( $explicit_raw, $settings ): bool {
			if ( ! empty( $explicit_raw ) ) {
				if ( ! array_key_exists( $key, $explicit_raw ) ) {
					return false;
				}
				$rv = $explicit_raw[ $key ];
				return '' !== $rv && null !== $rv && 'inherit' !== $rv && 'auto' !== $rv;
			}
			$sv = $settings[ $key ] ?? '';
			return '' !== $sv && null !== $sv && 'inherit' !== $sv && 'auto' !== $sv;
		};

		if ( 'archive' === $kind ) {
			$cur_card     = (string) ( $settings['card_design'] ?? '' );
			$target_card  = (string) ( $cfg['card_design'] ?? 'inherit' );
			$wants_custom = ( 'custom_template' === $cur_card );

			// Determine whether Dashboard card_design should apply (when 'inherit', empty, not explicitly set, or strict-locked — never overwrite an explicit `custom_template`).
			$should_apply_card = ( '' !== $target_card && 'inherit' !== $target_card )
				&& (
					'inherit' === $cur_card
					|| '' === $cur_card
					|| ( ! empty( $explicit_raw ) && ! $is_explicit( 'card_design' ) )
					|| ( $strict_lock && ! $wants_custom )
				);

			if ( $should_apply_card ) {
				$prev_card               = $cur_card;
				$settings['card_design'] = $target_card;

				if ( isset( $card_presets[ $target_card ] ) ) {
					$cp = $card_presets[ $target_card ];
					if ( ! $is_explicit( 'stage_tone' ) && ( $prev_card !== $target_card || empty( $settings['stage_tone'] ) ) ) {
						$settings['stage_tone'] = (string) ( $cp['stage'] ?? 'clean_white' );
					}
					if ( ! $is_explicit( 'card_align' ) && ( empty( $settings['card_align'] ) || 'auto' === $settings['card_align'] ) ) {
						$settings['card_align'] = (string) ( $cp['align'] ?? 'auto' );
					}
					if ( ! $is_explicit( 'card_hover_effect' ) && ( empty( $settings['card_hover_effect'] ) || 'auto' === $settings['card_hover_effect'] ) ) {
						$settings['card_hover_effect'] = (string) ( $cp['hover'] ?? 'auto' );
					}
					if ( ! $is_explicit( 'cta_style' ) && ( empty( $settings['cta_style'] ) || 'auto' === $settings['cta_style'] ) ) {
						$settings['cta_style'] = (string) ( $cp['cta'] ?? 'auto' );
					}
					if ( ! $is_explicit( 'badge_style' ) && ( empty( $settings['badge_style'] ) || 'auto' === $settings['badge_style'] ) ) {
						$settings['badge_style'] = (string) ( $cp['badge'] ?? 'auto' );
					}
				}
			} elseif ( 'inherit' === $cur_card || '' === $cur_card ) {
				$settings['card_design'] = 'likadeo_minimal';
			}

			$eff_card = (string) ( $settings['card_design'] ?? '' );
			if ( in_array( $eff_card, array( 'grocery_fresh', 'restaurant_bistro', 'menu_row' ), true ) ) {
				if ( ! $is_explicit( 'simple_qty_stepper' ) ) {
					$settings['simple_qty_stepper'] = 'yes';
				}
				if ( ! $is_explicit( 'show_domain_pills' ) ) {
					$settings['show_domain_pills'] = 'yes';
				}
				$settings['active_vertical'] = ( 'grocery_fresh' === $eff_card ) ? 'grocery_fresh' : 'restaurant_bistro';
			} elseif ( in_array( $eff_card, array( 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'perfume_atelier' ), true ) ) {
				if ( 'lighter_vape' !== (string) ( $cfg['active_vertical'] ?? '' ) && 'lighter_vape' !== (string) ( $settings['active_vertical'] ?? '' ) ) {
					$settings['active_vertical'] = ( 'perfume_atelier' === $eff_card ) ? 'perfume_atelier' : 'jewelry_luxury';
				}
			}

			if ( ! empty( $cfg['columns_desktop'] ) && (int) $cfg['columns_desktop'] >= 2 ) {
				if ( $strict_lock || ( ! empty( $explicit_raw ) && ! $is_explicit( 'columns_desktop' ) ) || empty( $settings['columns_desktop'] ) ) {
					$settings['columns_desktop'] = (int) $cfg['columns_desktop'];
				}
			}
			if ( 'yes' === ( $cfg['simple_qty_stepper'] ?? 'no' ) && ( $strict_lock || ( ! empty( $explicit_raw ) && ! $is_explicit( 'simple_qty_stepper' ) ) ) ) {
				$settings['simple_qty_stepper'] = 'yes';
			}
			if ( 'yes' === ( $cfg['show_domain_pills'] ?? 'no' ) && ( $strict_lock || ( ! empty( $explicit_raw ) && ! $is_explicit( 'show_domain_pills' ) ) ) ) {
				$settings['show_domain_pills'] = 'yes';
			}
			if ( ! empty( $cfg['active_vertical'] ) && empty( $settings['active_vertical'] ) ) {
				$settings['active_vertical'] = $cfg['active_vertical'];
			}
		} elseif ( 'filter' === $kind ) {
			$cur_filter    = (string) ( $settings['filter_design'] ?? '' );
			$target_filter = (string) ( $cfg['filter_design'] ?? 'inherit' );
			if ( '' !== $target_filter && 'inherit' !== $target_filter ) {
				if ( 'inherit' === $cur_filter || '' === $cur_filter || ( ! empty( $explicit_raw ) && ! $is_explicit( 'filter_design' ) ) || $strict_lock ) {
					$settings['filter_design'] = $target_filter;
				}
			} elseif ( 'inherit' === $cur_filter || '' === $cur_filter ) {
				$settings['filter_design'] = 'design_1';
			}
		} elseif ( 'showcase' === $kind ) {
			$cur_sc    = (string) ( $settings['showcase_style'] ?? '' );
			$target_sc = (string) ( $cfg['showcase_style'] ?? 'inherit' );
			if ( ( '' === $target_sc || 'inherit' === $target_sc ) && ! empty( $cfg['card_design'] ) && 'inherit' !== $cfg['card_design'] && in_array( $cfg['card_design'], array( 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' ), true ) ) {
				$target_sc = (string) $cfg['card_design'];
			}
			if ( '' !== $target_sc && 'inherit' !== $target_sc ) {
				if ( 'inherit' === $cur_sc || '' === $cur_sc || ( ! empty( $explicit_raw ) && ! $is_explicit( 'showcase_style' ) ) || $strict_lock ) {
					$settings['showcase_style'] = $target_sc;
				}
			} elseif ( 'inherit' === $cur_sc || '' === $cur_sc ) {
				$settings['showcase_style'] = 'aurum';
			}
			if ( ! empty( $cfg['columns_desktop'] ) && (int) $cfg['columns_desktop'] >= 2 ) {
				if ( $strict_lock || ( ! empty( $explicit_raw ) && ! $is_explicit( 'slides_desktop' ) ) || empty( $settings['slides_desktop'] ) ) {
					$settings['slides_desktop'] = (int) $cfg['columns_desktop'];
				}
			}
			if ( 'yes' === ( $cfg['simple_qty_stepper'] ?? 'no' ) && ( $strict_lock || ( ! empty( $explicit_raw ) && ! $is_explicit( 'simple_qty_stepper' ) ) ) ) {
				$settings['simple_qty_stepper'] = 'yes';
			}
			if ( 'yes' === ( $cfg['show_domain_pills'] ?? 'no' ) && ( $strict_lock || ( ! empty( $explicit_raw ) && ! $is_explicit( 'show_domain_pills' ) ) ) ) {
				$settings['show_domain_pills'] = 'yes';
			}
		}
		return $settings;
	}

	/**
	 * Build inline CSS variable string (used inside `<style>:where(...)` rather than inline HTML `style=""` so Elementor Style controls always take precedence).
	 */
	public static function get_global_css_vars(): string {
		$cfg       = self::get_settings();
		$hub_g     = class_exists( Admin_Hub::class ) ? Admin_Hub::get_global_product_defaults() : array();
		$vars      = array();
		$card_des  = (string) ( $cfg['card_design'] ?? 'inherit' );
		$has_style = ( 'inherit' !== $card_des || ! empty( $cfg['accent_color'] ) || ! empty( $cfg['surface_color'] ) || ! empty( $cfg['text_color'] ) );

		$derived = array();
		if ( class_exists( Industry_Presets::class ) ) {
			if ( $has_style && 'inherit' !== $card_des ) {
				$base_t = Industry_Presets::resolve_palette_for_preset( 'shop_archive', $card_des );
			} else {
				$base_t = Industry_Presets::get_active_derived_tokens();
			}
			$raw_merge = array(
				'accent'        => ! empty( $cfg['accent_color'] ) ? (string) $cfg['accent_color'] : ( ! $has_style && ! empty( $hub_g['accent_color'] ) ? (string) $hub_g['accent_color'] : (string) ( $base_t['accent'] ?? '' ) ),
				'accent_hover'  => (string) ( $base_t['accent_hover'] ?? '' ),
				'secondary'     => ! empty( $cfg['gold_color'] ) ? (string) $cfg['gold_color'] : (string) ( $base_t['secondary'] ?? '' ),
				'surface'       => (string) ( $base_t['surface'] ?? '' ),
				'card_bg'       => ! empty( $cfg['surface_color'] ) ? (string) $cfg['surface_color'] : (string) ( $base_t['card_bg'] ?? '' ),
				'text'          => ! empty( $cfg['text_color'] ) ? (string) $cfg['text_color'] : (string) ( $base_t['text'] ?? '' ),
				'muted'         => (string) ( $base_t['muted'] ?? '' ),
				'border'        => (string) ( $base_t['border'] ?? '' ),
				'border_radius' => ( '' !== (string) ( $cfg['card_radius'] ?? '' ) ) ? (int) $cfg['card_radius'] : (int) ( $base_t['radius'] ?? 12 ),
				'is_dark'       => ! empty( $base_t['is_dark_card'] ) && ( empty( $cfg['surface_color'] ) || Industry_Presets::is_dark( (string) $cfg['surface_color'] ) ),
			);
			$derived = Industry_Presets::derive_palette_tokens( $raw_merge );
		}

		if ( $has_style && ! empty( $derived ) ) {
			$vars[] = '--as-accent:' . $derived['accent'];
			$vars[] = '--as-accent-hover:' . $derived['accent_hover'];
			$vars[] = '--as-gold:' . $derived['secondary'];
			$vars[] = '--as-gold-soft:' . $derived['secondary_soft'];
			$vars[] = '--as-gold-border:' . $derived['secondary_line'];
			$vars[] = '--as-bg:' . $derived['card_bg'];
			$vars[] = '--as-surface:' . $derived['card_bg'];
			$vars[] = '--as-surface-warm:' . $derived['surface'];
			$vars[] = '--as-surface-subtle:' . $derived['soft_surface'];
			$vars[] = '--as-card-bg:' . $derived['card_bg'];
			$vars[] = '--as-ink:' . $derived['text'];
			$vars[] = '--as-text:' . $derived['text'];
			$vars[] = '--as-text-muted:' . $derived['muted'];
			$vars[] = '--as-border:' . $derived['border'];
			$vars[] = '--as-border-strong:' . $derived['border_strong'];
			$vars[] = '--as-btn-text:' . $derived['btn_text'];
			$vars[] = '--as-stage-bg:' . $derived['stage_bg'];
			$vars[] = '--as-sc-accent:' . $derived['accent'];
			$vars[] = '--as-sc-gold:' . $derived['secondary'];
			$vars[] = '--as-sc-card-bg:' . $derived['card_bg'];
			$vars[] = '--as-sc-title-text:' . $derived['text'];
			$vars[] = '--as-sc-category-active:' . $derived['accent'];
			$vars[] = '--as-sc-category-active-text:' . $derived['btn_text'];
		} else {
			$accent = ! empty( $cfg['accent_color'] ) ? $cfg['accent_color'] : ( ! empty( $hub_g['accent_color'] ) ? $hub_g['accent_color'] : '' );
			if ( '' !== $accent ) {
				$vars[] = '--as-accent:' . sanitize_hex_color( $accent );
			}
			if ( ! empty( $cfg['gold_color'] ) ) {
				$vars[] = '--as-gold:' . sanitize_hex_color( (string) $cfg['gold_color'] );
				$vars[] = '--as-gold-border:' . sanitize_hex_color( (string) $cfg['gold_color'] );
			}
			if ( ! empty( $cfg['surface_color'] ) ) {
				$surf   = sanitize_hex_color( (string) $cfg['surface_color'] );
				$vars[] = '--as-bg:' . $surf;
				$vars[] = '--as-surface:' . $surf;
				$vars[] = '--as-card-bg:' . $surf;
				$vars[] = '--as-sc-card-bg:' . $surf;
			}
			if ( ! empty( $cfg['text_color'] ) ) {
				$ink    = sanitize_hex_color( (string) $cfg['text_color'] );
				$vars[] = '--as-ink:' . $ink;
				$vars[] = '--as-text:' . $ink;
				$vars[] = '--as-sc-title-text:' . $ink;
			}
			if ( ! empty( $derived['muted'] ) ) {
				$vars[] = '--as-text-muted:' . $derived['muted'];
			}
			if ( ! empty( $derived['border'] ) ) {
				$vars[] = '--as-border:' . $derived['border'];
			}
			if ( ! empty( $derived['btn_text'] ) ) {
				$vars[] = '--as-btn-text:' . $derived['btn_text'];
			}
		}

		$rad = ( '' !== (string) ( $cfg['card_radius'] ?? '' ) ) ? (int) $cfg['card_radius'] : ( ( isset( $hub_g['border_radius'] ) && 16 !== (int) $hub_g['border_radius'] ) ? (int) $hub_g['border_radius'] : -1 );
		if ( $rad >= 0 ) {
			$vars[] = '--as-radius:' . $rad . 'px';
			$vars[] = '--as-card-radius:' . $rad . 'px';
		}
		$vars = array_filter( $vars );
		return ! empty( $vars ) ? implode( ';', $vars ) . ';' : '';
	}

	/**
	 * Output zero-specificity `:where()` fallback CSS tag for a widget selector so Dashboard colors apply
	 * cleanly without blocking Elementor `{{WRAPPER}}` Style controls.
	 */
	public static function get_scoped_fallback_style_tag( string $selector, array $extra_vars = array() ): string {
		$vars = self::get_global_css_vars();
		if ( ! empty( $extra_vars ) ) {
			$vars .= implode( ';', array_filter( $extra_vars ) ) . ';';
		}
		if ( '' === trim( $vars ) || '' === trim( $selector ) ) {
			return '';
		}
		$safe_sel  = preg_replace( '/[^a-zA-Z0-9\s\.\#\_\-\,:\[\]\(\)]/', '', $selector );
		$safe_vars = str_replace( array( '<', '>' ), '', wp_strip_all_tags( $vars ) );
		if ( '' === trim( $safe_sel ) || '' === trim( $safe_vars ) ) {
			return '';
		}
		return '<style>:where(' . $safe_sel . '){' . $safe_vars . '}</style>';
	}

	/**
	 * Read a single setting value.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Default fallback.
	 * @return mixed
	 */
	public static function get_option( string $key, $default = null ) {
		$all = self::get_settings();
		return array_key_exists( $key, $all ) ? $all[ $key ] : $default;
	}

	/**
	 * Persist suite settings.
	 *
	 * @param array<string, mixed> $settings New settings.
	 */
	public static function save_settings( array $settings ): void {
		update_option( self::OPTION_KEY, $settings, false );
		self::$options_cache = null;
	}

	/**
	 * Check whether Filter or Archive widget is enabled under the suite.
	 */
	public static function is_archive_or_filter_enabled(): bool {
		if ( ! Admin_Hub::is_feature_enabled( 'aurashop_suite' ) ) {
			return false;
		}
		return Admin_Hub::is_widget_enabled( 'aurashop_smart_filter' )
			|| Admin_Hub::is_widget_enabled( 'aurashop_product_archive' );
	}

	/**
	 * Filter Elementor categories returned by integrated widgets.
	 *
	 * @param string[] $categories Default widget categories.
	 * @return string[]
	 */
	public static function filter_widget_categories( array $categories ): array {
		if ( 'both' === self::get_option( 'sync_widget_categories', 'aurashop' ) && ! in_array( 'wsp-product-pro', $categories, true ) ) {
			array_splice( $categories, 1, 0, array( 'wsp-product-pro' ) );
		}
		return $categories;
	}

	/**
	 * Bootstrap the integrated AuraShop module.
	 */
	public static function init(): void {
		$instance = self::instance();

		// Detect standalone plugin BEFORE defining AURASHOP_* constants or compat wrapper.
		if ( defined( 'AURASHOP_VERSION' ) || class_exists( 'AuraShop_Smart_Suite', false ) ) {
			self::$standalone_conflict = true;
			if ( is_admin() ) {
				add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 60 );
				add_action( 'admin_notices', array( __CLASS__, 'render_standalone_conflict_notice' ) );
			}
			return;
		}

		// Define backward-compatible constants pointing to the integrated suite inside WSP.
		if ( ! defined( 'AURASHOP_VERSION' ) ) {
			define( 'AURASHOP_VERSION', self::SUITE_VERSION );
		}
		if ( ! defined( 'AURASHOP_FILE' ) ) {
			define( 'AURASHOP_FILE', WSP_PLUGIN_FILE );
		}
		if ( ! defined( 'AURASHOP_PATH' ) ) {
			define( 'AURASHOP_PATH', self::base_path() );
		}
		if ( ! defined( 'AURASHOP_URL' ) ) {
			define( 'AURASHOP_URL', self::base_url() );
		}
		if ( ! defined( 'AURASHOP_BASENAME' ) ) {
			define( 'AURASHOP_BASENAME', plugin_basename( WSP_PLUGIN_FILE ) );
		}

		add_action( 'init', array( __CLASS__, 'load_suite_textdomain' ), 6 );
		add_action( 'pll_language_defined', array( __CLASS__, 'load_suite_textdomain' ), 12 );

		if ( is_admin() ) {
			add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 60 );
			add_action( 'admin_post_' . self::NONCE_SAVE, array( __CLASS__, 'handle_admin_save' ) );
			add_action( 'admin_post_' . self::NONCE_REINDEX, array( __CLASS__, 'handle_admin_reindex' ) );
			add_action( 'admin_post_' . self::NONCE_CACHE, array( __CLASS__, 'handle_admin_clear_cache' ) );
		}

		if ( ! Admin_Hub::is_feature_enabled( 'aurashop_suite' ) ) {
			return;
		}

		$has_filter   = Admin_Hub::is_widget_enabled( 'aurashop_smart_filter' );
		$has_archive  = Admin_Hub::is_widget_enabled( 'aurashop_product_archive' );
		$has_showcase = Admin_Hub::is_widget_enabled( 'aurashop_product_showcase' ) || Admin_Hub::is_widget_enabled( 'aurashop_home_collections' );

		if ( ! $has_filter && ! $has_archive && ! $has_showcase ) {
			return;
		}

		$instance->load_runtime_classes( $has_filter, $has_archive, $has_showcase );
		$instance->register_runtime_hooks( $has_filter, $has_archive, $has_showcase );
	}

	/**
	 * Load the aurashop-smart-suite textdomain from inside WSP (supporting Polylang locale switches).
	 */
	public static function load_suite_textdomain(): void {
		$is_hub_req = class_exists( Admin_Hub::class ) && Admin_Hub::is_hub_page_request();
		// Never run Polylang-driven domain reloads on regular wp-admin screens outside Veltron Commerce Hub.
		if ( is_admin() && ! wp_doing_ajax() && ! $is_hub_req ) {
			if ( doing_action( 'pll_language_defined' ) || is_textdomain_loaded( 'aurashop-smart-suite' ) ) {
				return;
			}
		}

		$lang = class_exists( Polylang_Compat::class ) ? Polylang_Compat::current_lang() : '';
		if ( 'en' === $lang ) {
			if ( is_textdomain_loaded( 'aurashop-smart-suite' ) ) {
				unload_textdomain( 'aurashop-smart-suite' );
			}
			return;
		}
		$mo_map = array(
			'fa' => 'fa_IR',
		);

		if ( isset( $mo_map[ $lang ] ) ) {
			$target_mo = self::base_path() . 'languages/aurashop-smart-suite-' . $mo_map[ $lang ] . '.mo';
			if ( file_exists( $target_mo ) ) {
				if ( is_textdomain_loaded( 'aurashop-smart-suite' ) ) {
					unload_textdomain( 'aurashop-smart-suite' );
				}
				load_textdomain( 'aurashop-smart-suite', $target_mo );
				return;
			}
		}

		load_plugin_textdomain(
			'aurashop-smart-suite',
			false,
			dirname( plugin_basename( WSP_PLUGIN_FILE ) ) . '/includes/suites/aurashop/languages'
		);
	}

	/**
	 * Load core AuraShop PHP classes needed for active widgets.
	 */
	private function load_runtime_classes( bool $has_filter, bool $has_archive, bool $has_showcase ): void {
		$inc = self::base_path() . 'includes/';

		require_once $inc . 'class-aurashop-i18n.php';
		require_once $inc . 'class-aurashop-woodmart-bridge.php';
		require_once $inc . 'class-aurashop-smart-extractor.php';
		require_once $inc . 'class-aurashop-query-engine.php';
		require_once $inc . 'class-aurashop-card-renderer.php';
		require_once $inc . 'class-aurashop-ajax-handler.php';

		\AuraShop_I18n::instance();
		\AuraShop_WoodMart_Bridge::instance();
		\AuraShop_Smart_Extractor::instance();
		\AuraShop_Query_Engine::instance();
		\AuraShop_AJAX_Handler::instance();

		if ( $has_showcase ) {
			require_once $inc . 'class-aurashop-showcase-query.php';
			require_once $inc . 'class-aurashop-showcase-renderer.php';
			\AuraShop_Showcase_Query::instance();
			\AuraShop_Showcase_Renderer::instance();
		}

		// Provide global AuraShop_Smart_Suite compatibility class when standalone is absent.
		if ( ! class_exists( 'AuraShop_Smart_Suite', false ) ) {
			require_once $inc . 'class-aurashop-compat.php';
		}
	}

	/**
	 * Register WordPress & Elementor runtime hooks for enabled AuraShop widgets.
	 */
	private function register_runtime_hooks( bool $has_filter, bool $has_archive, bool $has_showcase ): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 1 );
		if ( ( $has_filter || $has_archive ) && self::get_option( 'auto_enqueue_archive', true ) ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_archive_assets' ), 99 );
		}

		add_action( 'elementor/frontend/after_register_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'elementor/frontend/after_register_styles', array( $this, 'register_assets' ), 5 );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'register_assets' ), 1 );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'enqueue_preview_assets' ), 99 );
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'register_assets' ), 1 );
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'enqueue_preview_assets' ), 99 );

		add_action( 'elementor/elements/categories_registered', array( $this, 'register_elementor_category' ) );
		if ( $has_showcase ) {
			add_action( 'elementor/controls/register', array( $this, 'register_elementor_controls' ) );
		}
		add_action( 'elementor/widgets/register', array( $this, 'register_elementor_widgets' ) );

		// Ensure localization prints early in <head>/before deferred scripts AND when Elementor serves cached HTML.
		add_action( 'wp_enqueue_scripts', array( $this, 'ensure_localized_if_enqueued' ), 98 );
		add_action( 'wp_footer', array( $this, 'ensure_localized_if_enqueued' ), 5 );
		add_action( 'wp_footer', array( $this, 'render_quick_view_shell' ), 30 );

		add_action( 'save_post_product', array( $this, 'bump_cache_version' ) );
		add_action( 'woocommerce_update_product', array( $this, 'bump_cache_version' ) );
		add_action( 'edited_terms', array( $this, 'bump_cache_version' ) );
		add_action( 'delete_term', array( $this, 'bump_cache_version' ) );
	}

	/**
	 * Bump transient cache version when catalog changes & invalidate product swatch cache.
	 *
	 * @param int $post_id Optional post ID.
	 */
	public function bump_cache_version( $post_id = 0 ): void {
		update_option( 'aurashop_catalog_ver', (string) time(), false );
		if ( is_numeric( $post_id ) && (int) $post_id > 0 ) {
			delete_post_meta( (int) $post_id, '_aurashop_swatches_v33' );
			delete_post_meta( (int) $post_id, '_aurashop_swatches_v35' );
			delete_post_meta( (int) $post_id, '_aurashop_swatches_v36' );
		}
	}

	/**
	 * Register CSS & JS handles before Elementor resolves widget dependencies.
	 */
	public function register_assets(): void {
		if ( $this->assets_registered ) {
			return;
		}
		$this->assets_registered = true;

		$ver_for = static function ( string $rel_path ): string {
			$full = self::base_path() . ltrim( $rel_path, '/' );
			$mt   = file_exists( $full ) ? (string) @filemtime( $full ) : ''; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return '' !== $mt ? self::SUITE_VERSION . '.' . $mt : self::SUITE_VERSION;
		};

		wp_register_style(
			'aurashop-frontend',
			self::asset_url( 'assets/css/aurashop-frontend.css' ),
			array(),
			$ver_for( 'assets/css/aurashop-frontend.css' )
		);

		global $wp_version;
		$is_el_ctx   = is_admin() || ( class_exists( '\WSP_Elementor_Product\Plugin' ) && \WSP_Elementor_Product\Plugin::is_elementor_editor() );
		$script_args = ( ! $is_el_ctx && version_compare( (string) $wp_version, '6.3', '>=' ) )
			? array( 'in_footer' => true, 'strategy' => 'defer' )
			: true;

		wp_register_script(
			'aurashop-frontend',
			self::asset_url( 'assets/js/aurashop-frontend.js' ),
			array(),
			$ver_for( 'assets/js/aurashop-frontend.js' ),
			$script_args
		);

		wp_register_style(
			'aurashop-showcase',
			self::asset_url( 'assets/css/aurashop-showcase.css' ),
			array( 'aurashop-frontend' ),
			$ver_for( 'assets/css/aurashop-showcase.css' )
		);

		wp_register_script(
			'aurashop-showcase',
			self::asset_url( 'assets/js/aurashop-showcase.js' ),
			array( 'aurashop-frontend' ),
			$ver_for( 'assets/js/aurashop-showcase.js' ),
			$script_args
		);

		$this->localize_frontend_config();
		$this->localize_showcase_config();
	}

	/**
	 * Auto-enqueue archive CSS/JS on native WooCommerce shop & category archives.
	 */
	public function enqueue_archive_assets(): void {
		if ( function_exists( 'is_shop' ) && ( is_shop() || is_product_taxonomy() ) ) {
			$this->enqueue_frontend_assets();
		}
	}

	/**
	 * Keep showcase/archive assets ready in Elementor preview iframe.
	 */
	public function enqueue_preview_assets(): void {
		if ( Admin_Hub::is_widget_enabled( 'aurashop_product_showcase' ) || Admin_Hub::is_widget_enabled( 'aurashop_home_collections' ) ) {
			$this->enqueue_showcase_assets();
		} else {
			$this->enqueue_frontend_assets();
		}
	}

	/**
	 * Localize AuraShopConfig once per request.
	 */
	public function localize_frontend_config(): void {
		if ( $this->frontend_localized || ! wp_script_is( 'aurashop-frontend', 'registered' ) ) {
			return;
		}
		$this->frontend_localized = true;

		$i18n         = \AuraShop_I18n::instance();
		$bridge       = \AuraShop_WoodMart_Bridge::instance();
		$bridge->ensure_mini_cart_scripts();
		$currency_pos = get_option( 'woocommerce_currency_pos', 'left' );
		$symbol       = function_exists( 'get_woocommerce_currency_symbol' )
			? html_entity_decode( get_woocommerce_currency_symbol(), ENT_QUOTES, 'UTF-8' )
			: '€';

		wp_localize_script(
			'aurashop-frontend',
			'AuraShopConfig',
			array(
				'ajaxUrl'        => admin_url( 'admin-ajax.php' ),
				'restUrl'        => esc_url_raw( rest_url( 'aurashop/v1/' ) ),
				'nonce'          => wp_create_nonce( 'aurashop_nonce' ),
				'atcNonce'       => wp_create_nonce( 'aurashop_atc' ),
				'lang'           => $i18n->get_current_language(),
				'locale'         => $i18n->get_current_locale(),
				'isRtl'          => $i18n->is_rtl(),
				'persianDigits'  => $i18n->is_persian(),
				'isWoodMart'     => $bridge->is_woodmart_active(),
				'woodmartConfig' => $bridge->get_js_config(),
				'currency'       => array(
					'symbol'      => $symbol,
					'position'    => $currency_pos,
					'decimals'    => function_exists( 'wc_get_price_decimals' ) ? wc_get_price_decimals() : 0,
					'thousandSep' => function_exists( 'wc_get_price_thousand_separator' ) ? wc_get_price_thousand_separator() : ',',
					'decimalSep'  => function_exists( 'wc_get_price_decimal_separator' ) ? wc_get_price_decimal_separator() : '.',
				),
				'strings'        => $i18n->get_js_strings(),
			)
		);
	}

	/**
	 * Localize AuraShopShowcaseConfig once per request.
	 */
	public function localize_showcase_config(): void {
		if ( $this->showcase_localized || ! wp_script_is( 'aurashop-showcase', 'registered' ) ) {
			return;
		}
		$this->showcase_localized = true;

		$lang  = \AuraShop_I18n::instance()->get_current_language();
		$error = 'fa' === $lang
			? 'بارگذاری محصولات انجام نشد. لطفاً دوباره تلاش کنید.'
			: ( 'ar' === $lang ? 'تعذر تحميل المنتجات. حاول مرة أخرى.' : 'Could not load products. Please try again.' );
		$loading_map = array(
			'fa' => 'در حال بارگذاری محصولات…',
			'ar' => 'جارٍ تحميل المنتجات…',
			'de' => 'Produkte werden geladen…',
			'fr' => 'Chargement des produits…',
			'it' => 'Caricamento prodotti…',
			'es' => 'Cargando productos…',
			'nl' => 'Producten laden…',
			'tr' => 'Ürünler yükleniyor…',
		);
		$loading_lbl = isset( $loading_map[ $lang ] ) ? $loading_map[ $lang ] : 'Loading products…';

		wp_localize_script(
			'aurashop-showcase',
			'AuraShopShowcaseConfig',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'aurashop_showcase' ),
				'lang'    => $lang,
				'strings' => array(
					'error'    => $error,
					'loading'  => $loading_lbl,
					'products' => \AuraShop_I18n::t( 'products_label' ),
				),
			)
		);
	}

	/**
	 * Enqueue frontend CSS and JS idempotently.
	 */
	public function enqueue_frontend_assets(): void {
		$this->register_assets();
		if ( ! $this->assets_enqueued ) {
			$this->assets_enqueued = true;
			wp_enqueue_style( 'aurashop-frontend' );
			wp_enqueue_script( 'aurashop-frontend' );
		}
		$this->localize_frontend_config();
	}

	/**
	 * Enqueue Showcase assets (plus core AuraShop frontend dependency).
	 */
	public function enqueue_showcase_assets(): void {
		$this->enqueue_frontend_assets();
		wp_enqueue_style( 'aurashop-showcase' );
		wp_enqueue_script( 'aurashop-showcase' );
		$this->localize_showcase_config();
	}

	/**
	 * Guarantee localized data prints even if Elementor element cache skipped render().
	 */
	public function ensure_localized_if_enqueued(): void {
		if ( wp_script_is( 'aurashop-frontend', 'enqueued' ) ) {
			$this->assets_enqueued = true;
			$this->localize_frontend_config();
		}
		if ( wp_script_is( 'aurashop-showcase', 'enqueued' ) ) {
			$this->assets_enqueued = true;
			$this->localize_frontend_config();
			$this->localize_showcase_config();
		}
	}

	/**
	 * Mark assets as active and enqueue frontend CSS/JS when a widget renders.
	 */
	public function mark_assets_active(): void {
		$this->enqueue_frontend_assets();
	}

	/**
	 * Editor panel helper CSS.
	 */
	public function enqueue_editor_assets(): void {
		$css = '.elementor-element .icon .aurashop-el-icon{display:inline-block;font-style:normal;}';
		wp_add_inline_style( 'elementor-editor', $css );
	}

	/**
	 * Register custom Elementor category (`aurashop-suite`).
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
	 */
	public function register_elementor_category( $elements_manager ): void {
		$elements_manager->add_category(
			'aurashop-suite',
			array(
				'title' => sprintf(
					/* translators: %s: Smart Filter suite title */
					__( 'Veltron Commerce — %s', 'wsp-elementor-product' ),
					\AuraShop_I18n::t( 'widget_category' )
				),
				'icon'  => 'eicon-products',
			)
		);
	}

	/**
	 * Register custom Elementor product-select control.
	 *
	 * @param \Elementor\Controls_Manager $controls_manager Elementor controls manager.
	 */
	public function register_elementor_controls( $controls_manager ): void {
		$path = self::base_path() . 'includes/controls/class-control-product-select.php';
		if ( file_exists( $path ) ) {
			require_once $path;
			if ( class_exists( 'AuraShop_Control_Product_Select' ) ) {
				$controls_manager->register( new \AuraShop_Control_Product_Select() );
			}
		}
	}

	/**
	 * Register enabled Elementor widgets while honoring Admin_Hub per-widget toggles.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	public function register_elementor_widgets( $widgets_manager ): void {
		$map = array(
			'aurashop_smart_filter'     => array( 'class-widget-smart-filter.php', 'AuraShop_Widget_Smart_Filter' ),
			'aurashop_product_archive'  => array( 'class-widget-product-archive.php', 'AuraShop_Widget_Product_Archive' ),
			'aurashop_product_showcase' => array( 'class-widget-product-showcase.php', 'AuraShop_Widget_Product_Showcase' ),
			'aurashop_home_collections' => array( 'class-widget-home-collections.php', 'AuraShop_Widget_Home_Collections' ),
		);

		foreach ( $map as $slug => $entry ) {
			if ( ! Admin_Hub::is_widget_enabled( $slug ) ) {
				continue;
			}
			list( $file, $class_name ) = $entry;
			$path                      = self::base_path() . 'includes/widgets/' . $file;
			if ( ! file_exists( $path ) ) {
				continue;
			}
			require_once $path;
			if ( class_exists( $class_name ) ) {
				$instance = new $class_name();
				if ( method_exists( $widgets_manager, 'register' ) ) {
					$widgets_manager->register( $instance );
				} else {
					$widgets_manager->register_widget_type( $instance );
				}
			}
		}
	}

	/**
	 * Render global Quick View Modal in footer when active on page.
	 */
	public function render_quick_view_shell(): void {
		if ( ! self::get_option( 'enable_quick_view_modal', true ) ) {
			return;
		}
		$is_preview = class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->preview ) && \Elementor\Plugin::$instance->preview->is_preview_mode();
		if ( ! $this->assets_enqueued && ! wp_script_is( 'aurashop-frontend', 'enqueued' ) && ! wp_script_is( 'aurashop-showcase', 'enqueued' ) && ! $is_preview ) {
			return;
		}
		$dir = \AuraShop_I18n::instance()->is_rtl() ? 'rtl' : 'ltr';
		?>
		<div id="aurashop-quickview-modal" class="as-qv-modal" dir="<?php echo esc_attr( $dir ); ?>" aria-hidden="true" role="dialog" aria-modal="true">
			<div class="as-qv-backdrop" data-as-qv-close></div>
			<div class="as-qv-dialog" role="document">
				<button type="button" class="as-btn-reset as-qv-close" data-as-qv-close aria-label="<?php echo esc_attr( \AuraShop_I18n::t( 'close' ) ); ?>">
					<svg class="as-svg-icon" style="width:18px;height:18px;min-width:18px;min-height:18px;flex-shrink:0;" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M18 6L6 18M6 6l12 12"/></svg>
				</button>
				<div class="as-qv-body" data-as-qv-body></div>
			</div>
		</div>
		<?php
	}

	/**
	 * Register submenu under Veltron Commerce Admin Hub.
	 */
	public static function register_submenu(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$cap = current_user_can( 'manage_woocommerce' ) ? 'manage_woocommerce' : 'manage_options';

		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Shop & Archive Builder', 'wsp-elementor-product' ),
			__( 'Shop & Archive Builder', 'wsp-elementor-product' ),
			$cap,
			self::PAGE_SLUG,
			array( __CLASS__, 'render_admin_page' )
		);
	}

	/**
	 * Warn administrator if standalone aurashop-smart-suite plugin is still active alongside WSP.
	 */
	public static function render_standalone_conflict_notice(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		$screen    = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$screen_id = $screen ? (string) $screen->id : '';
		$is_hub    = Admin_Hub::is_hub_admin_screen();
		if ( ! $is_hub && 'plugins' !== $screen_id ) {
			return;
		}
		?>
		<div class="notice notice-warning">
			<p>
				<strong><?php esc_html_e( 'Veltron Commerce Integration Notice:', 'wsp-elementor-product' ); ?></strong>
				<?php
				esc_html_e(
					'A legacy standalone Smart Filter & Archive plugin is active alongside Veltron Commerce. Please deactivate and delete the standalone plugin so Veltron Commerce can manage its widgets, toggles, and index directly without conflicts.',
					'wsp-elementor-product'
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Save Smart Suite global settings.
	 */
	public static function handle_admin_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_SAVE );

		$sync_cats = isset( $_POST['sync_widget_categories'] ) ? sanitize_key( wp_unslash( $_POST['sync_widget_categories'] ) ) : 'aurashop';
		if ( ! in_array( $sync_cats, array( 'aurashop', 'both' ), true ) ) {
			$sync_cats = 'aurashop';
		}
		$card_design = sanitize_key( (string) wp_unslash( $_POST['card_design'] ?? 'inherit' ) );
		if ( ! in_array( $card_design, array( 'inherit', 'likadeo_minimal', 'chic_boutique', 'jewelry_crown', 'obsidian_atelier', 'glass_modern', 'modern_editorial', 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier', 'custom_template' ), true ) ) {
			$card_design = 'inherit';
		}
		$filter_design = sanitize_key( (string) wp_unslash( $_POST['filter_design'] ?? 'inherit' ) );
		if ( ! in_array( $filter_design, array( 'inherit', 'design_1', 'design_2', 'design_3', 'design_4', 'design_5', 'design_6' ), true ) ) {
			$filter_design = 'inherit';
		}
		$showcase_style = sanitize_key( (string) wp_unslash( $_POST['showcase_style'] ?? 'inherit' ) );
		if ( ! in_array( $showcase_style, array( 'inherit', 'aurum', 'noir', 'pearl', 'editorial', 'prism', 'archive', 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' ), true ) ) {
			$showcase_style = 'inherit';
		}
		$cols_desktop  = absint( $_POST['columns_desktop'] ?? 0 );
		$cols_desktop  = ( $cols_desktop >= 2 && $cols_desktop <= 6 ) ? $cols_desktop : 0;
		$rad_raw       = isset( $_POST['card_radius'] ) ? trim( (string) wp_unslash( $_POST['card_radius'] ) ) : '';
		$existing      = self::get_settings();
		$auto_sync     = ! isset( $_POST['auto_sync_palette'] ) || ! empty( $_POST['auto_sync_palette'] );
		$store_style   = sanitize_key( (string) wp_unslash( $_POST['store_style_preset'] ?? '' ) );

		$in_accent  = sanitize_hex_color( (string) wp_unslash( $_POST['accent_color'] ?? '' ) ) ?: '';
		$in_gold    = sanitize_hex_color( (string) wp_unslash( $_POST['gold_color'] ?? '' ) ) ?: '';
		$in_surface = sanitize_hex_color( (string) wp_unslash( $_POST['surface_color'] ?? '' ) ) ?: '';
		$in_text    = sanitize_hex_color( (string) wp_unslash( $_POST['text_color'] ?? '' ) ) ?: '';

		$style_changed = ( '' !== $store_style ) || ( 'inherit' !== $card_design && $card_design !== (string) ( $existing['card_design'] ?? 'inherit' ) );
		$colors_unchanged = (
			$in_accent === (string) ( $existing['accent_color'] ?? '' )
			&& $in_gold === (string) ( $existing['gold_color'] ?? '' )
			&& $in_surface === (string) ( $existing['surface_color'] ?? '' )
			&& $in_text === (string) ( $existing['text_color'] ?? '' )
		);

		$new_stepper  = ! empty( $_POST['simple_qty_stepper'] ) ? 'yes' : 'no';
		$new_pills    = ! empty( $_POST['show_domain_pills'] ) ? 'yes' : 'no';
		$new_vertical = (string) ( $existing['active_vertical'] ?? 'modern_general' );

		if ( '' !== $store_style && class_exists( Industry_Presets::class ) ) {
			$sp_def = Industry_Presets::get_surface_page_style( 'shop_archive', $store_style );
			if ( ! empty( $sp_def['id'] ) && $sp_def['id'] === $store_style ) {
				$card_design    = (string) ( $sp_def['card_design'] ?? $card_design );
				$filter_design  = (string) ( $sp_def['filter_design'] ?? $filter_design );
				$showcase_style = (string) ( $sp_def['showcase_style'] ?? $showcase_style );
				$cols_desktop   = (int) ( $sp_def['columns'] ?? $cols_desktop );
				$new_vertical   = (string) ( $sp_def['vertical'] ?? $new_vertical );
				$new_stepper    = ( 'grocery_fresh' === $card_design || 'restaurant_bistro' === $card_design ) ? 'yes' : 'no';
				$new_pills      = in_array( $card_design, array( 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier', 'jewelry_crown' ), true ) ? 'yes' : 'no';
				if ( $auto_sync ) {
					$pal        = Industry_Presets::derive_palette_tokens( (array) ( $sp_def['palette'] ?? array() ) );
					$in_accent  = $pal['accent'];
					$in_gold    = $pal['secondary'];
					$in_surface = $pal['card_bg'];
					$in_text    = $pal['text'];
					$rad_raw    = (string) (int) $pal['radius'];
				}
			}
		} elseif ( $auto_sync && $style_changed && $colors_unchanged && 'inherit' !== $card_design && class_exists( Industry_Presets::class ) ) {
			$pal        = Industry_Presets::resolve_palette_for_preset( 'shop_archive', $card_design );
			$in_accent  = $pal['accent'];
			$in_gold    = $pal['secondary'];
			$in_surface = $pal['card_bg'];
			$in_text    = $pal['text'];
			$rad_raw    = (string) (int) $pal['radius'];

			if ( in_array( $card_design, array( 'grocery_fresh', 'restaurant_bistro', 'menu_row' ), true ) ) {
				$new_stepper  = 'yes';
				$new_pills    = 'yes';
				$new_vertical = ( 'grocery_fresh' === $card_design ) ? 'grocery_fresh' : 'restaurant_bistro';
			} elseif ( in_array( $card_design, array( 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern' ), true ) ) {
				$new_vertical = 'jewelry_luxury';
				$new_stepper  = 'no';
				$new_pills    = ( 'jewelry_crown' === $card_design ) ? 'yes' : 'no';
			} elseif ( 'perfume_atelier' === $card_design ) {
				$new_vertical = 'perfume_atelier';
				$new_stepper  = 'no';
				$new_pills    = 'yes';
			}

			if ( 'inherit' === $filter_design || $style_changed ) {
				$filter_map = array(
					'grocery_fresh'     => 'design_4',
					'restaurant_bistro' => 'design_5',
					'menu_row'          => 'design_5',
					'perfume_atelier'   => 'design_6',
					'obsidian_atelier'  => 'design_3',
					'jewelry_crown'     => 'design_1',
					'chic_boutique'     => 'design_2',
					'glass_modern'      => 'design_3',
				);
				if ( isset( $filter_map[ $card_design ] ) ) {
					$filter_design = $filter_map[ $card_design ];
				}
			}
			if ( in_array( $card_design, array( 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' ), true ) ) {
				$showcase_style = $card_design;
			}
		}

		self::save_settings(
			array_merge(
				$existing,
				array(
					'show_admin_bar_reindex'  => ! empty( $_POST['show_admin_bar_reindex'] ),
					'auto_enqueue_archive'    => ! empty( $_POST['auto_enqueue_archive'] ),
					'enable_quick_view_modal' => ! empty( $_POST['enable_quick_view_modal'] ),
					'sync_widget_categories'  => $sync_cats,
					'enforce_global'          => ! empty( $_POST['enforce_global'] ) ? 'yes' : 'no',
					'card_design'             => $card_design,
					'filter_design'           => $filter_design,
					'showcase_style'          => $showcase_style,
					'columns_desktop'         => $cols_desktop,
					'accent_color'            => $in_accent,
					'gold_color'              => $in_gold,
					'surface_color'           => $in_surface,
					'text_color'              => $in_text,
					'card_radius'             => ( '' !== $rad_raw ) ? (string) max( 0, min( 32, (int) $rad_raw ) ) : '',
					'simple_qty_stepper'      => $new_stepper,
					'show_domain_pills'       => $new_pills,
					'active_vertical'         => $new_vertical,
				)
			)
		);

		// Keep any Veltron-built Elementor Shop/Archive page synced & clear compiled post CSS cache.
		if ( class_exists( Industry_Presets::class ) && 'inherit' !== $card_design ) {
			$sync_key = '' !== $store_style ? $store_style : $card_design;
			Industry_Presets::apply_surface_palette_sync(
				'shop_archive',
				$sync_key,
				false,
				array_filter(
					array(
						'accent'        => $in_accent,
						'secondary'     => $in_gold,
						'surface'       => $in_surface,
						'card_bg'       => $in_surface,
						'text'          => $in_text,
						'border_radius' => '' !== $rad_raw ? (int) $rad_raw : null,
					),
					static function ( $v ) {
						return null !== $v && '' !== $v;
					}
				)
			);
		}

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=design&wsp_as_saved=1' )
		);
		exit;
	}

	/**
	 * Rebuild `{prefix}aurashop_smart_index` from Veltron Commerce admin screen.
	 */
	public static function handle_admin_reindex(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_REINDEX );

		require_once self::base_path() . 'includes/class-aurashop-i18n.php';
		require_once self::base_path() . 'includes/class-aurashop-woodmart-bridge.php';
		require_once self::base_path() . 'includes/class-aurashop-smart-extractor.php';

		$extractor = \AuraShop_Smart_Extractor::instance();
		$count     = $extractor->rebuild_full_index( 0 );
		self::instance()->bump_cache_version();

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=indexer&wsp_as_reindexed=' . (int) $count )
		);
		exit;
	}

	/**
	 * Clear swatch meta caches, showcase transients, and bump catalog cache version.
	 */
	public static function handle_admin_clear_cache(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) && ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Permission denied.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::NONCE_CACHE );

		global $wpdb;
		delete_post_meta_by_key( '_aurashop_swatches_v33' );
		delete_post_meta_by_key( '_aurashop_swatches_v35' );
		delete_post_meta_by_key( '_aurashop_swatches_v36' );
		delete_post_meta_by_key( '_aurashop_att_col' );

		// Clean transient keys created by Query Engine and Showcase Query.
		$like_base = $wpdb->esc_like( '_transient_as_' ) . '%';
		$like_to   = $wpdb->esc_like( '_transient_timeout_as_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $like_base, $like_to ) );

		self::instance()->bump_cache_version();

		wp_safe_redirect(
			admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&tab=indexer&wsp_as_cache_cleared=1' )
		);
		exit;
	}

	/**
	 * Gather Smart Spec Index statistics for Admin Hub display.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_index_stats(): array {
		global $wpdb;
		$table       = $wpdb->prefix . 'aurashop_smart_index';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$table_found = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table );

		$products_with_facets = 0;
		$facet_rows           = 0;
		$orphaned_rows        = 0;
		if ( $table_found ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$products_with_facets = (int) $wpdb->get_var(
				"SELECT COUNT(DISTINCT idx.product_id)
				 FROM {$table} idx
				 INNER JOIN {$wpdb->posts} p ON p.ID = idx.product_id
				 WHERE p.post_type = 'product' AND p.post_status = 'publish'"
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$facet_rows = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$orphaned_rows = (int) $wpdb->get_var(
				"SELECT COUNT(*)
				 FROM {$table} idx
				 LEFT JOIN {$wpdb->posts} p ON p.ID = idx.product_id
				 WHERE p.ID IS NULL OR p.post_type != 'product' OR p.post_status != 'publish'"
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$published_products = (int) $wpdb->get_var(
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'product' AND post_status = 'publish'"
		);

		$idx_ver = class_exists( '\\AuraShop_Smart_Extractor' ) ? \AuraShop_Smart_Extractor::INDEX_VERSION : '3.4';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$indexed_products = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT p.ID)
				 FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID
				 WHERE p.post_type = 'product' AND p.post_status = 'publish'
				   AND pm.meta_key = '_aurashop_idx_ver' AND pm.meta_value = %s",
				$idx_ver
			)
		);

		return array(
			'table_name'           => $table,
			'table_exists'         => $table_found,
			'db_version'           => (string) get_option( 'aurashop_smart_index_db_ver', '—' ),
			'catalog_ver'          => (string) get_option( 'aurashop_catalog_ver', '1' ),
			'indexed_products'     => $indexed_products,
			'products_with_facets' => $products_with_facets,
			'published_products'   => $published_products,
			'missing_or_stale'     => max( 0, $published_products - $indexed_products ),
			'orphaned_rows'        => $orphaned_rows,
			'facet_rows'           => $facet_rows,
		);
	}

	/**
	 * Render the Shop & Archive Builder screen (Design & Filters, Smart Indexer, Product Showcase, and Shop Widgets).
	 */
	public static function render_admin_page(): void {
		$settings      = self::get_settings();
		$stats         = self::get_index_stats();
		$suite_enabled = Admin_Hub::is_feature_enabled( 'aurashop_suite' );
		$shop_widgets  = array(
			'aurashop_home_collections',
			'wsp_store_benefits',
			'aurashop_smart_filter',
			'aurashop_product_archive',
			'aurashop_product_showcase',
			'likadeo_ultimate_products',
			'wsp_personalized_carousel',
			'wsp_live_search',
			'wsp_loop_grid_carousel',
			'wsp_loop_image',
			'wsp_loop_title',
			'wsp_loop_price',
			'wsp_loop_swatches',
			'wsp_loop_atc',
			'wsp_loop_meta',
			'wsp_loop_actions',
		);
		$active_w = 0;
		foreach ( $shop_widgets as $ws ) {
			if ( Admin_Hub::is_widget_enabled( $ws ) ) {
				$active_w++;
			}
		}
		$active_tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'design'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $active_tab, array( 'design', 'indexer', 'showcase', 'widgets' ), true ) ) {
			$active_tab = 'design';
		}
		if ( isset( $_GET['wsp_as_reindexed'] ) || isset( $_GET['wsp_as_cache_cleared'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$active_tab = 'indexer';
		} elseif ( isset( $_GET['wsp_sc_saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$active_tab = 'showcase';
		}
		$base_url = admin_url( 'admin.php?page=' . self::PAGE_SLUG );
		?>
		<div class="wrap wsp-hub-wrap">
			<?php Admin_Hub::render_hub_header( self::PAGE_SLUG ); ?>

			<?php Admin_Hub::render_surface_builder_bar( 'shop_archive', self::PAGE_SLUG ); ?>

			<nav class="wsp-builder-tabs" role="tablist" aria-label="<?php esc_attr_e( 'Shop & Archive Builder Sections', 'wsp-elementor-product' ); ?>">
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'design', $base_url ) ); ?>" class="wsp-builder-tab <?php echo 'design' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-filter"></span>
					<span><?php esc_html_e( '1. Shop & Filter Settings', 'wsp-elementor-product' ); ?></span>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'indexer', $base_url ) ); ?>" class="wsp-builder-tab <?php echo 'indexer' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-database"></span>
					<span><?php esc_html_e( '2. Smart Spec Indexer & Caches', 'wsp-elementor-product' ); ?></span>
					<span class="wsp-builder-tab-badge"><?php echo esc_html( number_format_i18n( $stats['indexed_products'] ) . '/' . number_format_i18n( $stats['published_products'] ) ); ?></span>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'showcase', $base_url ) ); ?>" class="wsp-builder-tab <?php echo 'showcase' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-images-alt2"></span>
					<span><?php esc_html_e( '3. Product Showcase Cards', 'wsp-elementor-product' ); ?></span>
				</a>
				<a href="<?php echo esc_url( add_query_arg( 'tab', 'widgets', $base_url ) ); ?>" class="wsp-builder-tab <?php echo 'widgets' === $active_tab ? 'is-active' : ''; ?>">
					<span class="dashicons dashicons-screenoptions"></span>
					<span><?php esc_html_e( '4. Shop, Filter & Loop Widgets', 'wsp-elementor-product' ); ?></span>
					<span class="wsp-builder-tab-badge"><?php echo esc_html( (string) count( $shop_widgets ) ); ?></span>
				</a>
			</nav>

			<?php if ( self::$standalone_conflict ) : ?>
				<div class="wsp-hub-notice is-error">
					<strong><?php esc_html_e( 'Standalone Plugin Still Active:', 'wsp-elementor-product' ); ?></strong>
					<?php esc_html_e( 'A legacy standalone Smart Filter & Archive plugin is currently active and handling frontend requests. Deactivate and delete it from Plugins so Veltron Commerce assumes full control seamlessly.', 'wsp-elementor-product' ); ?>
				</div>
			<?php endif; ?>

			<?php if ( ! $suite_enabled ) : ?>
				<div class="wsp-hub-notice is-error">
					<?php
					printf(
						/* translators: %s: Dashboard link */
						wp_kses_post( __( 'The Smart Filter, Archive & Showcase suite is currently turned OFF in <a href="%s">Dashboard & Widgets</a>. Turn it ON there to register its Elementor widgets and frontend features.', 'wsp-elementor-product' ) ),
						esc_url( admin_url( 'admin.php?page=' . Admin_Hub::MENU_SLUG ) )
					);
					?>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['wsp_as_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Shop & Filter settings saved.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_sc_saved'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'Product Showcase defaults saved successfully.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_as_reindexed'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success">
					<?php
					printf(
						/* translators: %s: indexed product count */
						esc_html__( 'Smart Spec Index rebuilt cleanly for %s published products.', 'wsp-elementor-product' ),
						esc_html( number_format_i18n( absint( $_GET['wsp_as_reindexed'] ) ) ) // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					);
					?>
				</div>
			<?php endif; ?>
			<?php if ( isset( $_GET['wsp_as_cache_cleared'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
				<div class="wsp-hub-notice is-success"><?php esc_html_e( 'All Smart Filter swatch caches, color detections, and showcase query transients have been flushed.', 'wsp-elementor-product' ); ?></div>
			<?php endif; ?>

			<div class="wsp-hub-kpi-grid" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( add_query_arg( 'tab', 'widgets', $base_url ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Active Shop & Loop Widgets', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( $active_w . ' / ' . count( $shop_widgets ) ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Manage Shop, Filter & Loop widgets →', 'wsp-elementor-product' ); ?></span>
				</a>
				<a class="wsp-hub-kpi is-link" href="<?php echo esc_url( add_query_arg( 'tab', 'indexer', $base_url ) ); ?>">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Smart Spec Index Coverage', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" data-wsp-index-coverage><?php echo esc_html( number_format_i18n( $stats['indexed_products'] ) . ' / ' . number_format_i18n( $stats['published_products'] ) ); ?></strong>
					<span class="wsp-hub-kpi-sub" data-wsp-index-sub>
						<?php
						printf(
							/* translators: 1: facet rows count, 2: missing/stale count, 3: orphaned rows count */
							esc_html__( '%1$s facets · %2$s stale · %3$s orphans', 'wsp-elementor-product' ),
							esc_html( number_format_i18n( $stats['facet_rows'] ) ),
							esc_html( number_format_i18n( (int) ( $stats['missing_or_stale'] ?? 0 ) ) ),
							esc_html( number_format_i18n( (int) ( $stats['orphaned_rows'] ?? 0 ) ) )
						);
						?>
					</span>
				</a>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Catalog Cache Version', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val"><?php echo esc_html( $stats['catalog_ver'] ); ?></strong>
					<span class="wsp-hub-kpi-sub"><?php esc_html_e( 'Auto-bumps on product or term save', 'wsp-elementor-product' ); ?></span>
				</div>
				<div class="wsp-hub-kpi">
					<span class="wsp-hub-kpi-label"><?php esc_html_e( 'Integration Mode', 'wsp-elementor-product' ); ?></span>
					<strong class="wsp-hub-kpi-val" style="font-size:15px;">
						<?php echo self::$standalone_conflict ? esc_html__( 'Standalone Active', 'wsp-elementor-product' ) : esc_html__( 'Theme-Independent Engine', 'wsp-elementor-product' ); ?>
					</strong>
					<span class="wsp-hub-kpi-sub">
						<?php esc_html_e( 'Works cleanly with any WordPress & WooCommerce theme', 'wsp-elementor-product' ); ?>
					</span>
				</div>
			</div>

			<?php if ( 'showcase' === $active_tab && class_exists( '\\WSP_Elementor_Product\\Luxury_Showcase' ) ) : ?>
				<?php \WSP_Elementor_Product\Luxury_Showcase::render_embedded_panel( self::PAGE_SLUG ); ?>
			<?php elseif ( 'widgets' === $active_tab ) : ?>
				<?php
				Admin_Hub::render_surface_widgets_card(
					'shop_archive',
					$shop_widgets,
					array(
						array(
							'code' => '[veltron_showcase style="studio" layout="carousel" count="8" cols="4"]',
							'desc' => __( 'Embed styled Product Showcase grid or carousel anywhere.', 'wsp-elementor-product' ),
						),
						array(
							'code' => '[veltron_live_search]',
							'desc' => __( 'SKU-aware AJAX live product search & Compare dock.', 'wsp-elementor-product' ),
						),
						array(
							'code' => '[veltron_personalized_carousel style="luxury_atelier" palette="auto_sync"]',
							'desc' => __( 'Smart Personalized Recommendations Carousel widget/shortcode with 6 luxury styles & 8 color palettes.', 'wsp-elementor-product' ),
						),
					)
				);
				?>
			<?php elseif ( 'indexer' === $active_tab && ! self::$standalone_conflict ) : ?>
				<?php
				if ( class_exists( '\\WSP_Elementor_Product\\Batch_Processor' ) ) {
					\WSP_Elementor_Product\Batch_Processor::render_batch_console();
				}
				?>
				<section class="wsp-hub-card">
					<div class="wsp-hub-card-head">
						<div>
							<h2><?php esc_html_e( 'Quick Index & Cache Reset (Single-Click)', 'wsp-elementor-product' ); ?></h2>
							<p><?php esc_html_e( 'For large catalogs (500+ products), prefer the Chunked Batch Processor above to prevent server timeouts.', 'wsp-elementor-product' ); ?></p>
						</div>
						<span class="wsp-hub-status-pill is-ready">
							<code><?php echo esc_html( $stats['table_name'] ); ?></code>
						</span>
					</div>
					<div class="wsp-hub-compat-grid">
						<div>
							<strong><?php esc_html_e( 'Rebuild Smart Spec Index', 'wsp-elementor-product' ); ?></strong>
							<p><?php esc_html_e( 'Scans product attributes, variation photos, and descriptions (DE/FR/EN/FA) to refresh the fast faceted lookup index for up to 500 published products immediately (remaining items index lazily on browse).', 'wsp-elementor-product' ); ?></p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_REINDEX ); ?>" />
								<?php wp_nonce_field( self::NONCE_REINDEX ); ?>
								<button type="submit" class="button button-primary">
									<span class="dashicons dashicons-update" style="vertical-align:text-bottom;"></span>
									<?php esc_html_e( 'Rebuild Smart Index Now', 'wsp-elementor-product' ); ?>
								</button>
							</form>
						</div>
						<div>
							<strong><?php esc_html_e( 'Flush Swatch & Showcase Query Caches', 'wsp-elementor-product' ); ?></strong>
							<p><?php esc_html_e( 'Clears per-product swatch caches (_aurashop_swatches_v36), pixel color detection caches, and showcase/archive query transients without altering product data.', 'wsp-elementor-product' ); ?></p>
							<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
								<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_CACHE ); ?>" />
								<?php wp_nonce_field( self::NONCE_CACHE ); ?>
								<button type="submit" class="button button-secondary">
									<span class="dashicons dashicons-trash" style="vertical-align:text-bottom;"></span>
									<?php esc_html_e( 'Clear Swatch & Query Caches', 'wsp-elementor-product' ); ?>
								</button>
							</form>
						</div>
					</div>
				</section>
			<?php elseif ( ! self::$standalone_conflict ) : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( self::NONCE_SAVE ); ?>" />
					<?php wp_nonce_field( self::NONCE_SAVE ); ?>

					<section class="wsp-hub-card">
						<div class="wsp-hub-card-head">
							<div>
								<h2><?php esc_html_e( 'Suite Behavior & Asset Loading', 'wsp-elementor-product' ); ?></h2>
								<p><?php esc_html_e( 'Fine-tune global asset loading, Quick View footer injection, and Elementor editor categorization.', 'wsp-elementor-product' ); ?></p>
							</div>
						</div>

						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Archive Assets on Shop Pages', 'wsp-elementor-product' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="auto_enqueue_archive" value="1" <?php checked( ! empty( $settings['auto_enqueue_archive'] ) ); ?> />
										<?php esc_html_e( 'Automatically enqueue Smart Filter / Archive CSS & JS on WooCommerce Shop and Taxonomy archive pages (when Filter or Archive widget is enabled).', 'wsp-elementor-product' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Quick View Modal Shell', 'wsp-elementor-product' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enable_quick_view_modal" value="1" <?php checked( ! empty( $settings['enable_quick_view_modal'] ) ); ?> />
										<?php esc_html_e( 'Render the global Quick View dialog in footer whenever an Archive or Showcase widget loads on a page.', 'wsp-elementor-product' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Admin Bar Re-Index Button', 'wsp-elementor-product' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="show_admin_bar_reindex" value="1" <?php checked( ! empty( $settings['show_admin_bar_reindex'] ) ); ?> />
										<?php esc_html_e( 'Show the 1-click "Rebuild Smart Index" shortcut in the WordPress top Admin Bar.', 'wsp-elementor-product' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="wsp_as_sync_cats"><?php esc_html_e( 'Elementor Panel Categories', 'wsp-elementor-product' ); ?></label></th>
								<td>
									<select id="wsp_as_sync_cats" name="sync_widget_categories">
										<option value="aurashop" <?php selected( $settings['sync_widget_categories'], 'aurashop' ); ?>>
											<?php esc_html_e( 'Dedicated Smart Filter Suite category (original behavior)', 'wsp-elementor-product' ); ?>
										</option>
										<option value="both" <?php selected( $settings['sync_widget_categories'], 'both' ); ?>>
											<?php esc_html_e( 'Both Smart Filter Suite & Veltron Commerce — Full Builder categories', 'wsp-elementor-product' ); ?>
										</option>
									</select>
								</td>
							</tr>
						</table>

						<hr style="margin:22px 0;border:0;border-top:1px solid #e2e8f0;" />
						<h3 style="margin:0 0 8px;"><?php esc_html_e( 'Global Design & Grid Overrides (Propagate to All Smart Filter & Archive Widgets)', 'wsp-elementor-product' ); ?></h3>
						<p class="description" style="margin-bottom:14px;"><?php esc_html_e( 'Select any Ready-Made Shop Style below (or change Card Design) to automatically synchronize matching colors, card layouts, filters & columns across every shop archive page.', 'wsp-elementor-product' ); ?></p>

						<?php
						$shop_styles = class_exists( Industry_Presets::class ) ? Industry_Presets::get_surface_page_styles( 'shop_archive' ) : array();
						$card_pals   = array();
						if ( class_exists( Industry_Presets::class ) ) {
							foreach ( array( 'likadeo_minimal', 'chic_boutique', 'jewelry_crown', 'obsidian_atelier', 'glass_modern', 'modern_editorial', 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier' ) as $ck ) {
								$card_pals[ $ck ] = Industry_Presets::resolve_palette_for_preset( 'shop_archive', $ck );
							}
						}
						if ( ! empty( $shop_styles ) ) :
							?>
							<div style="margin-bottom:18px;padding:14px;border-radius:12px;background:#faf8f4;border:1px solid #e6ddd0;">
								<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:10px;flex-wrap:wrap;">
									<strong style="font-size:13px;color:#1c1917;"><?php esc_html_e( 'Ready-Made Shop & Archive Styles (1-Click Auto-Colors + Layout)', 'wsp-elementor-product' ); ?></strong>
									<label style="font-size:12px;font-weight:600;color:#475569;">
										<input type="checkbox" id="wsp_as_auto_sync" name="auto_sync_palette" value="1" checked />
										<?php esc_html_e( 'Auto-sync color palette when changing style', 'wsp-elementor-product' ); ?>
									</label>
								</div>
								<input type="hidden" id="wsp_as_store_style" name="store_style_preset" value="" />
								<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(215px,1fr));gap:10px;">
									<?php foreach ( $shop_styles as $sid => $st ) : ?>
										<?php
										$sp = (array) ( $st['palette'] ?? array() );
										$is_cur = ( ( $settings['card_design'] ?? '' ) === ( $st['card_design'] ?? '' ) && strtoupper( (string) ( $settings['accent_color'] ?? '' ) ) === strtoupper( (string) ( $sp['accent'] ?? '' ) ) );
										?>
										<button type="button"
											class="wsp-as-style-pick<?php echo $is_cur ? ' is-selected' : ''; ?>"
											data-style-id="<?php echo esc_attr( $sid ); ?>"
											data-card="<?php echo esc_attr( (string) ( $st['card_design'] ?? '' ) ); ?>"
											data-filter="<?php echo esc_attr( (string) ( $st['filter_design'] ?? '' ) ); ?>"
											data-showcase="<?php echo esc_attr( (string) ( $st['showcase_style'] ?? '' ) ); ?>"
											data-cols="<?php echo esc_attr( (string) ( $st['columns'] ?? 4 ) ); ?>"
											data-accent="<?php echo esc_attr( (string) ( $sp['accent'] ?? '#1C1917' ) ); ?>"
											data-gold="<?php echo esc_attr( (string) ( $sp['secondary'] ?? '#B8965A' ) ); ?>"
											data-surface="<?php echo esc_attr( (string) ( $sp['card_bg'] ?? '#FFFFFF' ) ); ?>"
											data-text="<?php echo esc_attr( (string) ( $sp['text'] ?? '#1C1917' ) ); ?>"
											data-radius="<?php echo esc_attr( (string) ( $sp['radius'] ?? 14 ) ); ?>"
											style="text-align:start;cursor:pointer;padding:11px 12px;border-radius:11px;border:2px solid <?php echo $is_cur ? '#b8965a' : '#e2e8f0'; ?>;background:<?php echo ! empty( $sp['is_dark'] ) ? '#16161b' : '#ffffff'; ?>;color:<?php echo ! empty( $sp['is_dark'] ) ? '#f5f1e8' : '#1e293b'; ?>;transition:all .16s ease;">
											<div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:6px;">
												<span style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;opacity:.78;"><?php echo esc_html( (string) ( $st['badge'] ?? '' ) ); ?></span>
												<span style="display:inline-flex;gap:3px;">
													<i style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( (string) ( $sp['accent'] ?? '' ) ); ?>;border:1px solid rgba(128,128,128,.3);"></i>
													<i style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( (string) ( $sp['secondary'] ?? '' ) ); ?>;border:1px solid rgba(128,128,128,.3);"></i>
													<i style="width:12px;height:12px;border-radius:50%;background:<?php echo esc_attr( (string) ( $sp['surface'] ?? '' ) ); ?>;border:1px solid rgba(128,128,128,.3);"></i>
												</span>
											</div>
											<div style="font-size:12.5px;font-weight:700;line-height:1.35;margin-bottom:4px;"><?php echo esc_html( (string) ( $st['title'] ?? $sid ) ); ?></div>
											<div style="font-size:11px;opacity:.76;line-height:1.35;"><?php echo esc_html( wp_trim_words( (string) ( $st['desc'] ?? '' ), 14 ) ); ?></div>
										</button>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endif; ?>

						<table class="form-table" role="presentation">
							<tr>
								<th scope="row"><?php esc_html_e( 'Strict Override Mode (Lock Widgets)', 'wsp-elementor-product' ); ?></th>
								<td>
									<label>
										<input type="checkbox" name="enforce_global" value="1" <?php checked( 'yes' === ( $settings['enforce_global'] ?? 'no' ) ); ?> />
										<?php esc_html_e( 'Force Dashboard presets to overwrite explicit Elementor widget settings (Leave unchecked so Elementor Content & Style edits always work live)', 'wsp-elementor-product' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="wsp_as_card_design"><?php esc_html_e( 'Archive Card Design Override', 'wsp-elementor-product' ); ?></label></th>
								<td>
									<select id="wsp_as_card_design" name="card_design">
										<option value="inherit" <?php selected( $settings['card_design'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( '— Follow Elementor Widget Setting —', 'wsp-elementor-product' ); ?></option>
										<option value="likadeo_minimal" <?php selected( $settings['card_design'] ?? 'inherit', 'likadeo_minimal' ); ?>><?php esc_html_e( 'Simple — Atelier Minimal', 'wsp-elementor-product' ); ?></option>
										<option value="chic_boutique" <?php selected( $settings['card_design'] ?? 'inherit', 'chic_boutique' ); ?>><?php esc_html_e( 'Chic — Parisian Boutique', 'wsp-elementor-product' ); ?></option>
										<option value="jewelry_crown" <?php selected( $settings['card_design'] ?? 'inherit', 'jewelry_crown' ); ?>><?php esc_html_e( 'High-Luxury — Jewelry Crown (Gold Hairline)', 'wsp-elementor-product' ); ?></option>
										<option value="obsidian_atelier" <?php selected( $settings['card_design'] ?? 'inherit', 'obsidian_atelier' ); ?>><?php esc_html_e( 'Vault Dark — Obsidian Diamond Atelier', 'wsp-elementor-product' ); ?></option>
										<option value="glass_modern" <?php selected( $settings['card_design'] ?? 'inherit', 'glass_modern' ); ?>><?php esc_html_e( 'Modern — Frosted Glass Luxury', 'wsp-elementor-product' ); ?></option>
										<option value="modern_editorial" <?php selected( $settings['card_design'] ?? 'inherit', 'modern_editorial' ); ?>><?php esc_html_e( 'Editorial — Modern Prestige', 'wsp-elementor-product' ); ?></option>
										<option value="grocery_fresh" <?php selected( $settings['card_design'] ?? 'inherit', 'grocery_fresh' ); ?>><?php esc_html_e( 'Market — Fresh Grocery Stepper', 'wsp-elementor-product' ); ?></option>
										<option value="restaurant_bistro" <?php selected( $settings['card_design'] ?? 'inherit', 'restaurant_bistro' ); ?>><?php esc_html_e( 'Bistro — Restaurant & Cafe Card', 'wsp-elementor-product' ); ?></option>
										<option value="menu_row" <?php selected( $settings['card_design'] ?? 'inherit', 'menu_row' ); ?>><?php esc_html_e( 'Menu Row — Digital Horizontal List', 'wsp-elementor-product' ); ?></option>
										<option value="perfume_atelier" <?php selected( $settings['card_design'] ?? 'inherit', 'perfume_atelier' ); ?>><?php esc_html_e( 'Fragrance — Perfume Atelier Glass', 'wsp-elementor-product' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="wsp_as_filter_design"><?php esc_html_e( 'Smart Filter Layout Override', 'wsp-elementor-product' ); ?></label></th>
								<td>
									<select id="wsp_as_filter_design" name="filter_design">
										<option value="inherit" <?php selected( $settings['filter_design'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( '— Follow Elementor Widget Setting —', 'wsp-elementor-product' ); ?></option>
										<option value="design_1" <?php selected( $settings['filter_design'] ?? 'inherit', 'design_1' ); ?>><?php esc_html_e( 'Design 1 — Atelier Boutique Sidebar', 'wsp-elementor-product' ); ?></option>
										<option value="design_2" <?php selected( $settings['filter_design'] ?? 'inherit', 'design_2' ); ?>><?php esc_html_e( 'Design 2 — Pill Bar & Off-Canvas Drawer', 'wsp-elementor-product' ); ?></option>
										<option value="design_3" <?php selected( $settings['filter_design'] ?? 'inherit', 'design_3' ); ?>><?php esc_html_e( 'Design 3 — Floating Luxury Glass Card', 'wsp-elementor-product' ); ?></option>
										<option value="design_4" <?php selected( $settings['filter_design'] ?? 'inherit', 'design_4' ); ?>><?php esc_html_e( 'Design 4 — Fresh Market Horizontal Pill Chips', 'wsp-elementor-product' ); ?></option>
										<option value="design_5" <?php selected( $settings['filter_design'] ?? 'inherit', 'design_5' ); ?>><?php esc_html_e( 'Design 5 — Bistro Category & Dietary Tabs', 'wsp-elementor-product' ); ?></option>
										<option value="design_6" <?php selected( $settings['filter_design'] ?? 'inherit', 'design_6' ); ?>><?php esc_html_e( 'Design 6 — Perfume Accord & Matrix Filter', 'wsp-elementor-product' ); ?></option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="wsp_as_showcase_style"><?php esc_html_e( 'Smart Showcase Style Override', 'wsp-elementor-product' ); ?></label></th>
								<td>
									<select id="wsp_as_showcase_style" name="showcase_style">
										<option value="inherit" <?php selected( $settings['showcase_style'] ?? 'inherit', 'inherit' ); ?>><?php esc_html_e( '— Follow Elementor Widget Setting —', 'wsp-elementor-product' ); ?></option>
										<option value="aurum" <?php selected( $settings['showcase_style'] ?? 'inherit', 'aurum' ); ?>>Aurum</option>
										<option value="jewelry_crown" <?php selected( $settings['showcase_style'] ?? 'inherit', 'jewelry_crown' ); ?>>Jewelry Crown (High-Luxury)</option>
										<option value="chic_boutique" <?php selected( $settings['showcase_style'] ?? 'inherit', 'chic_boutique' ); ?>>Chic Parisian Boutique</option>
										<option value="obsidian_atelier" <?php selected( $settings['showcase_style'] ?? 'inherit', 'obsidian_atelier' ); ?>>Obsidian Atelier (Dark)</option>
										<option value="glass_modern" <?php selected( $settings['showcase_style'] ?? 'inherit', 'glass_modern' ); ?>>Glass Modern</option>
										<option value="noir" <?php selected( $settings['showcase_style'] ?? 'inherit', 'noir' ); ?>>Noir</option>
										<option value="pearl" <?php selected( $settings['showcase_style'] ?? 'inherit', 'pearl' ); ?>>Pearl</option>
										<option value="editorial" <?php selected( $settings['showcase_style'] ?? 'inherit', 'editorial' ); ?>>Editorial</option>
										<option value="prism" <?php selected( $settings['showcase_style'] ?? 'inherit', 'prism' ); ?>>Prism 3D</option>
										<option value="archive" <?php selected( $settings['showcase_style'] ?? 'inherit', 'archive' ); ?>>Aura Archive</option>
										<option value="grocery_fresh" <?php selected( $settings['showcase_style'] ?? 'inherit', 'grocery_fresh' ); ?>>Fresh Market</option>
										<option value="restaurant_bistro" <?php selected( $settings['showcase_style'] ?? 'inherit', 'restaurant_bistro' ); ?>>Bistro &amp; Cafe</option>
										<option value="perfume_atelier" <?php selected( $settings['showcase_style'] ?? 'inherit', 'perfume_atelier' ); ?>>Perfume Atelier</option>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><?php esc_html_e( 'Industry Card Enhancements', 'wsp-elementor-product' ); ?></th>
								<td>
									<label style="display:block;margin-bottom:6px;">
										<input type="checkbox" name="simple_qty_stepper" value="1" <?php checked( 'yes' === ( $settings['simple_qty_stepper'] ?? 'no' ) ); ?> />
										<?php esc_html_e( 'Show instant + / - quantity stepper directly on Simple Product cards (ideal for Supermarket & Restaurant)', 'wsp-elementor-product' ); ?>
									</label>
									<label style="display:block;">
										<input type="checkbox" name="show_domain_pills" value="1" <?php checked( 'yes' === ( $settings['show_domain_pills'] ?? 'no' ) ); ?> />
										<?php esc_html_e( 'Show Smart Industry Meta Pills on cards (Dietary/Weight, Spice/Calories, Perfume Notes)', 'wsp-elementor-product' ); ?>
									</label>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="wsp_as_cols"><?php esc_html_e( 'Desktop Columns Override', 'wsp-elementor-product' ); ?></label></th>
								<td>
									<select id="wsp_as_cols" name="columns_desktop">
										<option value="0" <?php selected( (int) ( $settings['columns_desktop'] ?? 0 ), 0 ); ?>><?php esc_html_e( '— Follow Elementor Widget Setting —', 'wsp-elementor-product' ); ?></option>
										<?php for ( $ci = 2; $ci <= 6; $ci++ ) : ?>
											<option value="<?php echo esc_attr( (string) $ci ); ?>" <?php selected( (int) ( $settings['columns_desktop'] ?? 0 ), $ci ); ?>><?php echo esc_html( (string) $ci ); ?></option>
										<?php endfor; ?>
									</select>
								</td>
							</tr>
							<tr>
								<th scope="row"><label for="wsp_as_accent"><?php esc_html_e( 'Global Palette & Card Radius', 'wsp-elementor-product' ); ?></label></th>
								<td style="display:flex;gap:12px;flex-wrap:wrap;align-items:center;">
									<input id="wsp_as_accent" type="text" name="accent_color" value="<?php echo esc_attr( (string) ( $settings['accent_color'] ?? '' ) ); ?>" placeholder="Accent #141416" class="small-text" style="width:120px;" />
									<input id="wsp_as_gold" type="text" name="gold_color" value="<?php echo esc_attr( (string) ( $settings['gold_color'] ?? '' ) ); ?>" placeholder="Secondary #b8965a" class="small-text" style="width:125px;" />
									<input id="wsp_as_surface" type="text" name="surface_color" value="<?php echo esc_attr( (string) ( $settings['surface_color'] ?? '' ) ); ?>" placeholder="Surface #ffffff" class="small-text" style="width:120px;" />
									<input id="wsp_as_text" type="text" name="text_color" value="<?php echo esc_attr( (string) ( $settings['text_color'] ?? '' ) ); ?>" placeholder="Text #141416" class="small-text" style="width:120px;" />
									<input id="wsp_as_radius" type="number" min="0" max="32" name="card_radius" value="<?php echo esc_attr( (string) ( $settings['card_radius'] ?? '' ) ); ?>" placeholder="Radius (px)" class="small-text" style="width:110px;" />
								</td>
							</tr>
						</table>

						<script>
						(function(){
							var cardPalettes = <?php echo wp_json_encode( $card_pals ?? array() ); ?>;
							var btns = document.querySelectorAll('.wsp-as-style-pick');
							var hid = document.getElementById('wsp_as_store_style');
							var syncCb = document.getElementById('wsp_as_auto_sync');
							var cardSel = document.getElementById('wsp_as_card_design');
							var filSel = document.getElementById('wsp_as_filter_design');
							var scSel = document.getElementById('wsp_as_showcase_style');
							var colSel = document.getElementById('wsp_as_cols');
							var accIn = document.getElementById('wsp_as_accent');
							var gldIn = document.getElementById('wsp_as_gold');
							var srfIn = document.getElementById('wsp_as_surface');
							var txtIn = document.getElementById('wsp_as_text');
							var radIn = document.getElementById('wsp_as_radius');

							function setVal(el, val){ if(el && typeof val !== 'undefined' && val !== null){ el.value = val; } }

							btns.forEach(function(btn){
								btn.addEventListener('click', function(){
									btns.forEach(function(b){ b.style.borderColor = '#e2e8f0'; });
									btn.style.borderColor = '#b8965a';
									setVal(hid, btn.getAttribute('data-style-id') || '');
									setVal(cardSel, btn.getAttribute('data-card'));
									setVal(filSel, btn.getAttribute('data-filter'));
									setVal(scSel, btn.getAttribute('data-showcase'));
									setVal(colSel, btn.getAttribute('data-cols'));
									if (!syncCb || syncCb.checked) {
										setVal(accIn, btn.getAttribute('data-accent'));
										setVal(gldIn, btn.getAttribute('data-gold'));
										setVal(srfIn, btn.getAttribute('data-surface'));
										setVal(txtIn, btn.getAttribute('data-text'));
										setVal(radIn, btn.getAttribute('data-radius'));
									}
								});
							});

							if (cardSel) {
								cardSel.addEventListener('change', function(){
									setVal(hid, '');
									var p = cardPalettes[this.value];
									if (p && (!syncCb || syncCb.checked)) {
										setVal(accIn, p.accent || '');
										setVal(gldIn, p.secondary || '');
										setVal(srfIn, p.card_bg || p.surface || '');
										setVal(txtIn, p.text || '');
										setVal(radIn, typeof p.radius !== 'undefined' ? String(p.radius) : '');
									}
								});
							}
						})();
						</script>

						<div class="wsp-hub-save-bar">
							<button type="submit" class="button button-primary button-hero">
								<?php esc_html_e( 'Save Smart Filter & Showcase Settings', 'wsp-elementor-product' ); ?>
							</button>
						</div>
					</section>
				</form>
			<?php endif; ?>

			<section class="wsp-hub-card wsp-hub-compat-card">
				<h2><?php esc_html_e( 'Preserved Elementor Slugs, Endpoints & Data Compatibility', 'wsp-elementor-product' ); ?></h2>
				<div class="wsp-hub-compat-grid">
					<div>
						<strong><?php esc_html_e( 'Elementor Widgets & Controls', 'wsp-elementor-product' ); ?></strong>
						<ul>
							<li><code>aurashop_smart_filter</code> — <?php esc_html_e( 'Smart AJAX Filter Widget (all settings preserved)', 'wsp-elementor-product' ); ?></li>
							<li><code>aurashop_product_archive</code> — <?php esc_html_e( 'Smart Product Archive Grid (all settings preserved)', 'wsp-elementor-product' ); ?></li>
							<li><code>aurashop_product_showcase</code> — <?php esc_html_e( 'Product Carousel & Grid Showcase (all 6 skins preserved)', 'wsp-elementor-product' ); ?></li>
							<li><code>aurashop_home_collections</code> — <?php esc_html_e( 'Homepage Merchandising Sections (Collections · Bestsellers · New Arrivals, multilingual & Atelier Charcoal & Ivory palette)', 'wsp-elementor-product' ); ?></li>
							<li><code>aurashop_product_select</code> — <?php esc_html_e( 'Elementor Multi-Product Select2 Control', 'wsp-elementor-product' ); ?></li>
						</ul>
					</div>
					<div>
						<strong><?php esc_html_e( 'Database, AJAX & REST Endpoints', 'wsp-elementor-product' ); ?></strong>
						<ul>
							<li><code><?php echo esc_html( $stats['table_name'] ); ?></code> — <?php esc_html_e( 'Smart NLP Spec Lookup Table', 'wsp-elementor-product' ); ?></li>
							<li><code>/wp-json/aurashop/v1/filter</code> — <?php esc_html_e( 'REST Facet & Product Filter Endpoint', 'wsp-elementor-product' ); ?></li>
							<li><code>aurashop_filter</code>, <code>aurashop_quick_view</code>, <code>aurashop_add_to_cart</code>, <code>aurashop_showcase_filter</code></li>
						</ul>
					</div>
				</div>
			</section>
		</div>
		<?php
	}
}
