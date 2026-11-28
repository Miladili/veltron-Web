<?php
/**
 * Luxury Product Card & Complete Shop Archive Renderer v3.0.
 *
 * - Seamless White-Background Photo Studio Blend (`mix-blend-mode: multiply` + configurable stage)
 * - Smart Variation Photo Swatches & Live Card Image Preview on Hover/Click (Zero raw '1, 2' boxes!)
 * - Hardened inline SVG sizing & button classes immune to WoodMart theme overrides
 * - Two Elevated Luxury Card Designs:
 *   1. `likadeo_minimal`  — Atelier Boutique Edition (Refined Likadeo.com Jewelry & Watch Showcase)
 *   2. `modern_editorial` — Prestige Framed Gallery (Elevated Card with Persistent Footer Action)
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_Card_Renderer {

	/**
	 * Singleton instance.
	 *
	 * @var AuraShop_Card_Renderer|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return AuraShop_Card_Renderer
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Normalize archive widget settings with sensible defaults.
	 *
	 * @param array $raw Raw Elementor widget settings.
	 * @return array
	 */
	public function normalize_settings( $raw = array() ) {
		$defaults = array(
			'card_design'        => 'likadeo_minimal', // 'likadeo_minimal' | 'modern_editorial' | 'jewelry_crown' | 'chic_boutique' | 'obsidian_atelier' | 'glass_modern' | 'grocery_fresh' | 'restaurant_bistro' | 'menu_row' | 'perfume_atelier' | 'custom_template'
			'custom_template_id' => 0,
			'active_vertical'    => 'auto',
			'simple_qty_stepper' => false,
			'show_domain_pills'  => false,
			'card_hover_effect'  => 'auto', // 'auto' | 'lift_gold' | 'glint_sweep' | 'subtle_border' | 'elevate_shadow' | 'zoom_soft' | 'none'
			'card_align'         => 'auto', // 'auto' | 'start' | 'center'
			'cta_style'          => 'auto', // 'auto' | 'solid_accent' | 'gold_foil' | 'outline_hairline' | 'pill_glass' | 'icon_circle'
			'badge_style'        => 'auto', // 'auto' | 'pill' | 'sharp_ribbon' | 'minimal_outline' | 'gold_crest'
			'card_shadow'        => 'auto', // 'auto' | 'none' | 'whisper' | 'boutique' | 'atelier_deep'
			'swatch_style'       => 'auto', // 'auto' | 'rounded' | 'circle' | 'pill'
			'show_sku'           => false,
			'title_lines'        => 2,
			'query_source'       => 'current_query',
			'include_cats'       => array(),
			'only_onsale'        => false,
			'only_featured'      => false,
			'per_page'           => 12,
			'columns_desktop'    => 4,
			'columns_tablet'     => 3,
			'columns_mobile'     => 2,
			'orderby'            => '',
			'image_ratio'        => '1/1',
			'image_fit'          => 'contain',
			'white_bg_blend'     => true,  // Seamless multiply studio blend for white-bg product photos!
			'stage_tone'         => 'pure_white', // 'pure_white' | 'ivory' | 'alabaster' | 'champagne_glow' | 'obsidian_spotlight' | 'transparent'
			'hover_second_image' => true,
			'show_subcategories' => true,
			'subcategories_mode' => 'children_only', // 'children_only' avoids duplicating WoodMart header root cats!
			'show_toolbar'       => true,
			'show_active_chips'  => true,
			'show_per_page'      => true,
			'per_page_options'   => '9,12,18,24',
			'show_grid_switcher' => true,
			'show_filter_toggle' => true,
			'show_result_count'  => true,
			'show_ordering'      => true,
			'show_badges'        => true,
			'new_days_threshold' => 30,
			'show_category'      => true,
			'show_brand'         => false,
			'show_rating'        => true,
			'show_excerpt'       => false,
			'excerpt_length'     => 12,
			'show_stock_label'   => false,
			'show_swatches'       => true,
			'swatch_display_mode' => 'both', // 'both' (exact image + size swatches) | 'image_only' | 'size_only'
			'max_swatches'        => 4,
			'variable_price_from' => true,   // Show 'Ab 19,90 € / از ...' on variable products with price range!
			'show_quick_view'     => true,
			'show_wishlist'      => true,
			'show_compare'       => true,
			'show_add_to_cart'   => true,
			'pagination_type'    => 'numbers',
		);

		$out = array();
		foreach ( $defaults as $k => $default_val ) {
			if ( ! isset( $raw[ $k ] ) ) {
				$out[ $k ] = $default_val;
				continue;
			}
			$v = $raw[ $k ];
			if ( is_bool( $default_val ) ) {
				$out[ $k ] = ( true === $v || 'yes' === $v || '1' === (string) $v );
			} elseif ( is_int( $default_val ) ) {
				$out[ $k ] = (int) $v;
			} else {
				$out[ $k ] = $v;
			}
		}

		$allowed_designs = array(
			'likadeo_minimal',
			'modern_editorial',
			'jewelry_crown',
			'chic_boutique',
			'obsidian_atelier',
			'glass_modern',
			'grocery_fresh',
			'restaurant_bistro',
			'menu_row',
			'perfume_atelier',
			'custom_template',
		);
		if ( ! in_array( $out['card_design'], $allowed_designs, true ) ) {
			$out['card_design'] = 'likadeo_minimal';
		}

		return $out;
	}

	/**
	 * Render Subcategories visual strip above toolbar.
	 *
	 * @param array $context  Current archive context.
	 * @param array $settings Normalized settings.
	 * @return string HTML.
	 */
	public function render_subcategories_bar( $context, $settings ) {
		if ( empty( $settings['show_subcategories'] ) ) {
			return '';
		}
		if ( ! empty( $context['taxonomy'] ) && 'product_cat' !== $context['taxonomy'] ) {
			return '';
		}

		$parent_id = ( 'product_cat' === $context['taxonomy'] && ! empty( $context['term_id'] ) ) ? (int) $context['term_id'] : 0;
		$mode      = isset( $settings['subcategories_mode'] ) ? $settings['subcategories_mode'] : 'children_only';

		// On the main shop page (parent_id === 0), skip root categories by default so we never duplicate WoodMart's header category bar!
		if ( 0 === $parent_id && 'children_only' === $mode && AuraShop_WoodMart_Bridge::instance()->is_woodmart_active() ) {
			return '';
		}

		$subcats = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'parent'     => $parent_id,
				'hide_empty' => true,
				'orderby'    => 'menu_order',
				'order'      => 'ASC',
			)
		);

		if ( is_wp_error( $subcats ) || empty( $subcats ) ) {
			return '';
		}

		$i18n = AuraShop_I18n::instance();

		ob_start();
		?>
		<div class="as-subcats-strip-wrap">
			<div class="as-subcats-strip" role="navigation" aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'subcategories' ) ); ?>">
				<?php foreach ( $subcats as $cat ) :
					if ( 'uncategorized' === $cat->slug ) {
						continue;
					}
					$thumb_id = (int) get_term_meta( $cat->term_id, 'thumbnail_id', true );
					$img_url  = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'woocommerce_gallery_thumbnail' ) : wc_placeholder_img_src( 'thumbnail' );
					$cat_link = get_term_link( $cat );
					if ( is_wp_error( $cat_link ) ) {
						continue;
					}
					?>
					<a href="<?php echo esc_url( $cat_link ); ?>" class="as-subcat-pill" data-cat-slug="<?php echo esc_attr( $cat->slug ); ?>">
						<span class="as-subcat-thumb">
							<img src="<?php echo esc_url( $img_url ); ?>" alt="<?php echo esc_attr( $cat->name ); ?>" loading="lazy" width="56" height="56" />
						</span>
						<span class="as-subcat-meta">
							<span class="as-subcat-title"><?php echo esc_html( $cat->name ); ?></span>
							<span class="as-subcat-count"><?php echo esc_html( $i18n->format_number( $cat->count ) . ' ' . AuraShop_I18n::t( 'products_label' ) ); ?></span>
						</span>
					</a>
				<?php endforeach; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render Luxury Shop Toolbar (Per-Page, Column Switcher, Smart Filter Button, Result Count, Sort).
	 *
	 * @param WP_Query $query    Executed product query.
	 * @param array    $filters  Active parsed filters.
	 * @param array    $settings Normalized widget settings.
	 * @param array    $context  Page context.
	 * @return string HTML.
	 */
	public function render_toolbar( $query, $filters, $settings, $context ) {
		if ( empty( $settings['show_toolbar'] ) ) {
			return '';
		}

		$i18n         = AuraShop_I18n::instance();
		$total        = (int) $query->found_posts;
		$per_page     = (int) $query->get( 'posts_per_page' );
		$current_page = max( 1, (int) $query->get( 'paged' ) );
		$active_cols  = ! empty( $filters['per_row'] ) ? (int) $filters['per_row'] : (int) $settings['columns_desktop'];
		$active_sort  = ! empty( $filters['orderby'] ) ? $filters['orderby'] : ( ! empty( $settings['orderby'] ) ? $settings['orderby'] : get_option( 'woocommerce_default_catalog_orderby', 'menu_order' ) );

		$pp_list = array_filter( array_map( 'absint', explode( ',', (string) $settings['per_page_options'] ) ) );
		if ( empty( $pp_list ) ) {
			$pp_list = array( 9, 12, 18, 24 );
		}

		$first = $total > 0 ? ( ( $current_page - 1 ) * $per_page ) + 1 : 0;
		$last  = min( $total, $current_page * $per_page );

		$sort_options = array(
			'menu_order' => AuraShop_I18n::t( 'sort_default' ),
			'popularity' => AuraShop_I18n::t( 'sort_popularity' ),
			'rating'     => AuraShop_I18n::t( 'sort_rating' ),
			'date'       => AuraShop_I18n::t( 'sort_date' ),
			'price'      => AuraShop_I18n::t( 'sort_price_asc' ),
			'price-desc' => AuraShop_I18n::t( 'sort_price_desc' ),
		);

		ob_start();
		?>
		<div class="as-archive-toolbar">
			<div class="as-toolbar-start">
				<?php if ( ! empty( $settings['show_filter_toggle'] ) ) : ?>
					<button type="button" class="as-btn-reset as-toolbar-filter-btn" data-as-open-drawer data-as-role="toolbar-filter-btn" aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'show_sidebar' ) ); ?>">
						<svg class="as-svg-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
							<line x1="4" y1="6" x2="20" y2="6"/><line x1="4" y1="12" x2="20" y2="12"/><line x1="4" y1="18" x2="20" y2="18"/>
							<circle cx="9" cy="6" r="2" fill="currentColor"/><circle cx="15" cy="12" r="2" fill="currentColor"/><circle cx="10" cy="18" r="2" fill="currentColor"/>
						</svg>
						<span><?php echo esc_html( AuraShop_I18n::t( 'filter_button' ) ); ?></span>
					</button>
				<?php endif; ?>

				<?php if ( ! empty( $settings['show_per_page'] ) ) : ?>
					<div class="as-per-page-nav" aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'show_label' ) ); ?>">
						<span class="as-toolbar-muted"><?php echo esc_html( AuraShop_I18n::t( 'show_label' ) . ':' ); ?></span>
						<?php foreach ( $pp_list as $idx => $pp_num ) : ?>
							<?php if ( $idx > 0 ) : ?>
								<span class="as-pp-sep">/</span>
							<?php endif; ?>
							<button type="button"
								class="as-btn-reset as-pp-link <?php echo $per_page === $pp_num ? 'is-active' : ''; ?>"
								data-as-per-page="<?php echo esc_attr( $pp_num ); ?>">
								<?php echo esc_html( $i18n->format_number( $pp_num ) ); ?>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="as-toolbar-end">
				<?php if ( ! empty( $settings['show_result_count'] ) ) : ?>
					<div class="as-result-count" data-as-result-count>
						<?php
						if ( 0 === $total ) {
							echo esc_html( AuraShop_I18n::t( 'no_products_found' ) );
						} elseif ( $total <= $per_page || 1 === $total ) {
							printf( esc_html( AuraShop_I18n::t( 'showing_single' ) ), esc_html( $i18n->format_number( $total ) ) );
						} else {
							printf(
								esc_html( AuraShop_I18n::t( 'showing_results' ) ),
								esc_html( $i18n->format_number( $first ) ),
								esc_html( $i18n->format_number( $last ) ),
								esc_html( $i18n->format_number( $total ) )
							);
						}
						?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $settings['show_grid_switcher'] ) ) : ?>
					<div class="as-grid-switchers" role="group" aria-label="Grid columns">
						<?php foreach ( array( 2, 3, 4 ) as $col ) : ?>
							<button type="button"
								class="as-btn-reset as-col-switch <?php echo $active_cols === $col ? 'is-active' : ''; ?>"
								data-as-cols="<?php echo esc_attr( $col ); ?>"
								title="<?php echo esc_attr( $col ); ?>">
								<?php echo $this->get_column_icon_svg( $col ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! empty( $settings['show_ordering'] ) ) : ?>
					<div class="as-ordering-wrap">
						<select class="as-ordering-select" data-as-orderby aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'sort_by' ) ); ?>">
							<?php foreach ( $sort_options as $val => $label ) : ?>
								<option value="<?php echo esc_attr( $val ); ?>" <?php selected( $active_sort, $val ); ?>>
									<?php echo esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<svg class="as-select-chevron" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><polyline points="6 9 12 15 18 9"/></svg>
					</div>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render removable Active Filter Chips bar.
	 *
	 * @param array $chips Active chips array.
	 * @return string HTML.
	 */
	public function render_active_chips_bar( $chips ) {
		if ( empty( $chips ) ) {
			return '<div class="as-active-chips-bar is-empty" data-as-chips-bar></div>';
		}

		ob_start();
		?>
		<div class="as-active-chips-bar" data-as-chips-bar>
			<span class="as-chips-heading"><?php echo esc_html( AuraShop_I18n::t( 'active_filters' ) ); ?>:</span>
			<div class="as-chips-list">
				<?php foreach ( $chips as $chip ) : ?>
					<button type="button"
						class="as-btn-reset as-filter-chip"
						data-as-remove-key="<?php echo esc_attr( $chip['key'] ); ?>"
						data-as-remove-val="<?php echo esc_attr( $chip['value'] ); ?>">
						<?php if ( ! empty( $chip['color'] ) ) : ?>
							<span class="as-chip-dot" style="background-color:<?php echo esc_attr( $chip['color'] ); ?>"></span>
						<?php endif; ?>
						<span class="as-chip-text"><?php echo esc_html( $chip['label'] ); ?></span>
						<span class="as-chip-x" aria-hidden="true">&times;</span>
					</button>
				<?php endforeach; ?>
				<button type="button" class="as-btn-reset as-clear-all-link" data-as-clear-all>
					<?php echo esc_html( AuraShop_I18n::t( 'clear_all' ) ); ?>
				</button>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render Product Grid Items HTML.
	 *
	 * @param WP_Query $query    Executed product query.
	 * @param array    $settings Normalized widget settings.
	 * @return string HTML.
	 */
	public function render_products_grid_items( $query, $settings ) {
		if ( ! $query->have_posts() ) {
			return $this->render_empty_state();
		}

		ob_start();
		$card_index = 0;
		while ( $query->have_posts() ) {
			$query->the_post();
			$product = wc_get_product( get_the_ID() );
			if ( ! $product || ! $product->is_visible() ) {
				continue;
			}
			$this->render_single_card( $product, $settings, $card_index );
			$card_index++;
		}
		wp_reset_postdata();

		return ob_get_clean();
	}

	/**
	 * Render a single Luxury Product Card (Design 1: Atelier Likadeo Boutique OR Design 2: Prestige Framed Editorial).
	 *
	 * @param WC_Product $product    Product object.
	 * @param array      $settings   Normalized settings.
	 * @param int        $card_index Zero-based card position in loop (optimizes above-the-fold LCP vs below-fold lazy decode).
	 */
	public function render_single_card( $product, $settings, $card_index = 99 ) {
		$i18n       = AuraShop_I18n::instance();
		$bridge     = AuraShop_WoodMart_Bridge::instance();
		$product_id = $product->get_id();
		$permalink  = $product->get_permalink();
		$title      = $product->get_name();
		$design     = $settings['card_design'];

		// Elementor Visual Loop Card Template Override (Pillar 3 integration)
		if ( 'custom_template' === $design ) {
			if ( ! empty( $settings['custom_template_id'] ) && class_exists( '\\WSP_Elementor_Product\\Loop_Card_Helper' ) ) {
				$rendered = \WSP_Elementor_Product\Loop_Card_Helper::render_loop_template_for_product( (int) $settings['custom_template_id'], $product );
				if ( '' !== $rendered ) {
					echo '<article class="as-product-card as-card-custom_template" data-product-id="' . esc_attr( $product_id ) . '">' . $rendered . '</article>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					return;
				}
			}
			// Fallback to clean Atelier Minimal if no Loop Card template is assigned yet or template output is empty.
			$design = 'likadeo_minimal';
		}

		$content    = apply_filters( 'aurashop_product_card_content', array(), $product, $settings );
		if ( ! empty( $content['title'] ) ) {
			$title = $content['title'];
		}

		// Primary & Secondary Hover Images
		$main_img_id  = $product->get_image_id();
		$main_img_url = $main_img_id ? wp_get_attachment_image_url( $main_img_id, 'woocommerce_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_thumbnail' );
		$main_srcset  = $main_img_id ? wp_get_attachment_image_srcset( $main_img_id, 'woocommerce_thumbnail' ) : '';

		$hover_img_url = '';
		$hover_srcset  = '';
		if ( ! empty( $settings['hover_second_image'] ) ) {
			$gallery_ids = $product->get_gallery_image_ids();
			if ( ! empty( $gallery_ids ) ) {
				$hover_att_id  = (int) $gallery_ids[0];
				$hover_img_url = wp_get_attachment_image_url( $hover_att_id, 'woocommerce_thumbnail' );
				$hover_srcset  = wp_get_attachment_image_srcset( $hover_att_id, 'woocommerce_thumbnail' );
			}
		}

		// Badges. The showcase can append language-aware manual badges without changing the original card markup.
		$badges = ! empty( $settings['show_badges'] ) ? $this->collect_product_badges( $product, (int) $settings['new_days_threshold'] ) : array();
		$badges = apply_filters( 'aurashop_product_card_badges', $badges, $product, $settings );

		// Category / Brand Meta
		$primary_cat_name = '';
		$primary_cat_link = '';
		if ( ! empty( $settings['show_category'] ) ) {
			$cats = get_the_terms( $product_id, 'product_cat' );
			if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
				// Prefer deepest subcategory over root category for richer context
				usort(
					$cats,
					function ( $a, $b ) {
						return (int) $b->parent - (int) $a->parent;
					}
				);
				foreach ( $cats as $c ) {
					if ( 'uncategorized' !== $c->slug ) {
						$primary_cat_name = $c->name;
						$link_try         = get_term_link( $c );
						$primary_cat_link = ! is_wp_error( $link_try ) ? $link_try : '';
						break;
					}
				}
			}
		}

		$brand_name = '';
		if ( ! empty( $settings['show_brand'] ) ) {
			$brand_tax = $bridge->get_brand_taxonomy();
			if ( $brand_tax ) {
				$b_terms = get_the_terms( $product_id, $brand_tax );
				if ( ! is_wp_error( $b_terms ) && ! empty( $b_terms ) ) {
					$brand_name = $b_terms[0]->name;
				}
			}
		}
		if ( ! empty( $content['eyebrow'] ) ) {
			$primary_cat_name = $content['eyebrow'];
			$primary_cat_link = '';
			$brand_name       = '';
		}

		// Exact Product Swatch Rows (Image Swatches + Size Swatches — ZERO artificial color dots!)
		$swatch_rows = ! empty( $settings['show_swatches'] ) ? $this->extract_product_swatches( $product, $settings ) : array();
		$price_html  = $this->format_card_price_html( $product, $settings );

		// v3.6.0: compact variation matrix so swatch taps resolve a real variation_id (buy straight from the card!)
		$var_payload = ( $product->is_type( 'variable' ) && ! empty( $swatch_rows ) ) ? $this->build_variations_payload( $product, false ) : array();
		$var_data    = ! empty( $var_payload ) ? wp_json_encode( $var_payload ) : '';
		// v3.6.4: grey out / disable swatch options that have no in-stock variation.
		$swatch_rows = $this->mark_out_of_stock_swatches( $swatch_rows, $var_payload );

		// Add to Cart / Select Options state
		$is_variable = $product->is_type( 'variable' );
		$is_simple   = $product->is_type( 'simple' );
		$in_stock    = $product->is_in_stock();
		$purchasable = $product->is_purchasable() && $in_stock;

		if ( ! $in_stock ) {
			$cta_label = AuraShop_I18n::t( 'out_of_stock' );
		} elseif ( $is_variable || ! $is_simple ) {
			$cta_label = AuraShop_I18n::t( 'select_options' );
		} else {
			$cta_label = AuraShop_I18n::t( 'add_to_cart' );
		}

		$avg_rating   = (float) $product->get_average_rating();
		$review_count = (int) $product->get_review_count();

		// Industry Vertical Meta Pills & Instant Stepper Config
		$is_vertical_card = in_array( $design, array( 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier' ), true );
		$is_jewelry_card  = in_array( $design, array( 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern' ), true );
		$use_simple_qty   = ! empty( $settings['simple_qty_stepper'] ) || in_array( $design, array( 'grocery_fresh', 'restaurant_bistro', 'menu_row' ), true );
		$show_pills       = ! empty( $settings['show_domain_pills'] ) || $is_vertical_card || 'jewelry_crown' === $design;
		$domain_pills     = array();
		if ( $show_pills && class_exists( 'AuraShop_Smart_Extractor' ) ) {
			$active_preset_v = class_exists( '\WSP_Elementor_Product\Industry_Presets' ) ? \WSP_Elementor_Product\Industry_Presets::get_active_vertical() : 'auto';
			$v_hint          = ( ! empty( $settings['active_vertical'] ) && 'auto' !== $settings['active_vertical'] )
				? (string) $settings['active_vertical']
				: ( 'lighter_vape' === $active_preset_v ? 'lighter_vape' : ( 'grocery_fresh' === $design ? 'grocery_fresh' : ( in_array( $design, array( 'restaurant_bistro', 'menu_row' ), true ) ? 'restaurant_bistro' : ( 'perfume_atelier' === $design ? 'perfume_atelier' : ( $is_jewelry_card ? 'jewelry_luxury' : 'auto' ) ) ) ) );
			$domain_pills    = AuraShop_Smart_Extractor::instance()->get_product_domain_pills( $product_id, $v_hint, 3 );
		}

		$blend_class = ( ! empty( $settings['white_bg_blend'] ) && 'obsidian_atelier' !== $design ) ? 'as-img-blend-multiply' : 'as-img-blend-normal';
		$stage_tone  = (string) ( $settings['stage_tone'] ?? 'pure_white' );
		if ( 'obsidian_atelier' === $design && in_array( $stage_tone, array( 'ivory', 'pure_white', 'alabaster', 'champagne_glow' ), true ) ) {
			$stage_tone = 'obsidian_spotlight';
		} elseif ( in_array( $design, array( 'grocery_fresh', 'restaurant_bistro', 'menu_row' ), true ) && in_array( $stage_tone, array( 'obsidian_spotlight', 'champagne_glow' ), true ) ) {
			$stage_tone = 'pure_white';
		} elseif ( 'glass_modern' === $design && in_array( $stage_tone, array( 'obsidian_spotlight', 'champagne_glow' ), true ) ) {
			$stage_tone = 'alabaster';
		}
		$stage_class = 'as-stage-' . sanitize_html_class( $stage_tone );

		$hover_effect = sanitize_key( (string) ( $settings['card_hover_effect'] ?? 'auto' ) );
		if ( 'auto' === $hover_effect ) {
			$hover_effect = ( 'jewelry_crown' === $design ) ? 'glint_sweep' : ( in_array( $design, array( 'chic_boutique', 'obsidian_atelier' ), true ) ? 'lift_gold' : 'elevate_shadow' );
		}
		$card_align = sanitize_key( (string) ( $settings['card_align'] ?? 'auto' ) );
		if ( 'auto' === $card_align ) {
			$card_align = in_array( $design, array( 'jewelry_crown', 'chic_boutique' ), true ) ? 'center' : 'start';
		}
		$cta_style = sanitize_key( (string) ( $settings['cta_style'] ?? 'auto' ) );
		if ( 'auto' === $cta_style ) {
			$cta_style = in_array( $design, array( 'jewelry_crown', 'obsidian_atelier' ), true ) ? 'gold_foil' : ( in_array( $design, array( 'chic_boutique', 'glass_modern' ), true ) ? 'pill_glass' : 'solid_accent' );
		}
		$badge_style = sanitize_key( (string) ( $settings['badge_style'] ?? 'auto' ) );
		if ( 'auto' === $badge_style ) {
			$badge_style = ( 'obsidian_atelier' === $design ) ? 'gold_crest' : ( in_array( $design, array( 'jewelry_crown', 'chic_boutique', 'likadeo_minimal' ), true ) ? 'minimal_outline' : 'pill' );
		}
		$card_shadow  = sanitize_key( (string) ( $settings['card_shadow'] ?? 'auto' ) );
		$swatch_shape = sanitize_key( (string) ( $settings['swatch_style'] ?? 'auto' ) );
		$title_lines  = max( 0, min( 4, (int) ( $settings['title_lines'] ?? 2 ) ) );

		$card_classes = array(
			'as-product-card',
			'as-card-' . $design,
			$is_vertical_card ? 'as-card-vertical-pro' : '',
			$is_jewelry_card ? 'as-card-luxury-pro' : '',
			'as-hover-' . sanitize_html_class( $hover_effect ),
			'as-align-' . sanitize_html_class( $card_align ),
			'as-cta-style-' . sanitize_html_class( $cta_style ),
			'as-badge-style-' . sanitize_html_class( $badge_style ),
			'auto' !== $card_shadow ? 'as-shadow-' . sanitize_html_class( $card_shadow ) : '',
			'auto' !== $swatch_shape ? 'as-swatch-shape-' . sanitize_html_class( $swatch_shape ) : '',
			$title_lines > 0 ? 'as-title-lines-' . $title_lines : 'as-title-lines-none',
			$blend_class,
			$stage_class,
			$in_stock ? 'is-instock' : 'is-outofstock',
			! empty( $hover_img_url ) ? 'has-hover-img' : '',
		);
		$is_above_fold = ( $card_index < 4 );
		$is_lcp_card   = ( $card_index < 2 );
		// Render once on the server at its final position, including AJAX responses.
		$showcase_media_swatches = ! empty( $settings['is_showcase'] ) && isset( $settings['swatch_position'], $settings['showcase_content_layout'] ) && 'media' === $settings['swatch_position'] && 'overlay' !== $settings['showcase_content_layout'];
		ob_start();
		?>
				<?php if ( ! empty( $swatch_rows ) ) :
					$max_sw    = max( 0, (int) $settings['max_swatches'] ); // 0 = unlimited in the standalone showcase.
					$sw_scroll = ! empty( $settings['is_showcase'] ) && ! empty( $settings['swatch_scroll'] ); // v4.3.0: one-line swipeable rows.
					?>
					<div class="as-card-swatch-stack<?php echo $showcase_media_swatches ? ' as-showcase-media-swatches' : ''; ?>">
						<?php foreach ( $swatch_rows as $s_row ) :
							if ( empty( $s_row['items'] ) ) {
								continue;
							}
							// v4.3.0: separate limits for photo swatches and size swatches (-1 / missing = general limit).
							$row_max = $max_sw;
							$lim_key = ( isset( $s_row['type'] ) && 'size' === $s_row['type'] ) ? 'max_swatches_size' : 'max_swatches_image';
							if ( isset( $settings[ $lim_key ] ) && (int) $settings[ $lim_key ] >= 0 ) {
								$row_max = (int) $settings[ $lim_key ];
							}
							if ( $sw_scroll ) {
								// Scroll mode: every option stays in ONE swipeable line; the limit is how many are visible at once.
								$shown    = array_slice( $s_row['items'], 0, 60 );
								$overflow = 0;
							} else {
								$shown    = $row_max > 0 ? array_slice( $s_row['items'], 0, $row_max ) : $s_row['items'];
								$overflow = count( $s_row['items'] ) - count( $shown );
							}
							?>
							<div class="as-card-swatches as-swatch-row-<?php echo esc_attr( $s_row['type'] ); ?><?php echo $sw_scroll ? ' as-swatches-scroll' : ''; ?>"<?php if ( $sw_scroll && $row_max > 0 ) : ?> data-as-visible="<?php echo esc_attr( $row_max ); ?>"<?php endif; ?>
								data-as-var-group="<?php echo esc_attr( isset( $s_row['attr_key'] ) ? $s_row['attr_key'] : '' ); ?>">
								<?php foreach ( $shown as $sw ) : ?>
									<?php if ( ! empty( $sw['image'] ) ) : ?>
										<button type="button"
											class="as-btn-reset as-card-swatch as-swatch-img<?php echo empty( $sw['in_stock'] ) ? ' is-oos' : ''; ?>"
											<?php if ( empty( $sw['in_stock'] ) ) : ?>disabled aria-disabled="true" data-as-var-oos="1"<?php endif; ?>
											title="<?php echo esc_attr( $sw['name'] . ( empty( $sw['in_stock'] ) ? ' · ' . AuraShop_I18n::t( 'out_of_stock' ) : '' ) ); ?>"
											<?php if ( ! empty( $sw['preview_img'] ) ) : ?>data-as-swatch-preview="<?php echo esc_url( $sw['preview_img'] ); ?>"<?php endif; ?>
											data-as-var-attr="<?php echo esc_attr( isset( $sw['attr_key'] ) ? $sw['attr_key'] : '' ); ?>"
											data-as-var-val="<?php echo esc_attr( isset( $sw['raw_opt'] ) ? $sw['raw_opt'] : '' ); ?>">
											<img src="<?php echo esc_url( $sw['image'] ); ?>" width="28" height="28" alt="<?php echo esc_attr( $sw['name'] ); ?>" loading="lazy" decoding="async" />
											<span class="as-sw-name"><?php echo esc_html( $sw['name'] ); ?></span>
										</button>
									<?php else : ?>
										<button type="button"
											class="as-btn-reset as-card-swatch as-swatch-label<?php echo empty( $sw['in_stock'] ) ? ' is-oos' : ''; ?>"
											<?php if ( empty( $sw['in_stock'] ) ) : ?>disabled aria-disabled="true" data-as-var-oos="1"<?php endif; ?>
											<?php if ( ! empty( $sw['preview_img'] ) ) : ?>data-as-swatch-preview="<?php echo esc_url( $sw['preview_img'] ); ?>"<?php endif; ?>
											data-as-var-attr="<?php echo esc_attr( isset( $sw['attr_key'] ) ? $sw['attr_key'] : '' ); ?>"
											data-as-var-val="<?php echo esc_attr( isset( $sw['raw_opt'] ) ? $sw['raw_opt'] : '' ); ?>"
											title="<?php echo esc_attr( $sw['name'] . ( empty( $sw['in_stock'] ) ? ' · ' . AuraShop_I18n::t( 'out_of_stock' ) : '' ) ); ?>">
											<?php echo esc_html( $sw['name'] ); ?>
										</button>
									<?php endif; ?>
								<?php endforeach; ?>
								<?php if ( $overflow > 0 ) : ?>
									<button type="button" class="as-btn-reset as-swatch-more"
										data-as-quickview="<?php echo esc_attr( $product_id ); ?>"
										title="<?php echo esc_attr( '+' . $overflow . ' ' . AuraShop_I18n::t( 'more_options' ) ); ?>">+<?php echo esc_html( $i18n->format_number( $overflow ) ); ?></button>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

		<?php
		$swatches_html = ob_get_clean();
		?>
		<article class="<?php echo esc_attr( implode( ' ', array_filter( $card_classes ) ) ); ?>" data-product-id="<?php echo esc_attr( $product_id ); ?>" data-orig-img="<?php echo esc_url( $main_img_url ); ?>"<?php if ( '' !== $var_data ) : ?> data-as-variations="<?php echo esc_attr( $var_data ); ?>"<?php endif; ?>>
			<div class="as-card-media" style="--as-img-ratio:<?php echo esc_attr( $settings['image_ratio'] ); ?>; --as-img-fit:<?php echo esc_attr( $settings['image_fit'] ); ?>;">
				<a href="<?php echo esc_url( $permalink ); ?>" class="as-card-img-link" aria-label="<?php echo esc_attr( $title ); ?>">
					<img
						src="<?php echo esc_url( $main_img_url ); ?>"
						<?php if ( $main_srcset ) : ?>srcset="<?php echo esc_attr( $main_srcset ); ?>" sizes="(max-width: 767px) 46vw, 25vw"<?php endif; ?>
						width="400"
						height="400"
						alt="<?php echo esc_attr( $title ); ?>"
						class="as-card-img as-card-img-primary"
						data-as-card-primary-img
						data-as-card-orig-src="<?php echo esc_url( $main_img_url ); ?>"
						<?php if ( $main_srcset ) : ?>data-as-card-orig-srcset="<?php echo esc_attr( $main_srcset ); ?>"<?php endif; ?>
						decoding="async"
						<?php if ( $is_lcp_card ) : ?>fetchpriority="high"<?php endif; ?>
						loading="<?php echo $is_above_fold ? 'eager' : 'lazy'; ?>"
					/>
					<?php if ( ! empty( $hover_img_url ) ) : ?>
						<?php
						/**
						 * v3.6.0: The hover image is loaded LAZILY and only on real hover (pointerenter).
						 * Benefits vs the old always-rendered <img src=...>:
						 *  - Zero extra image requests / decode / RAM on mobile & for cards never hovered.
						 *  - No "blank stage" flash: the primary photo stays fully visible until the
						 *    hover photo has actually finished downloading, then it cross-fades in.
						 *  - Products WITHOUT a second gallery photo never render this element at all.
						 */
						?>
						<img
							data-as-hover-src="<?php echo esc_url( $hover_img_url ); ?>"
							<?php if ( $hover_srcset ) : ?>data-as-hover-srcset="<?php echo esc_attr( $hover_srcset ); ?>"<?php endif; ?>
							width="400"
							height="400"
							alt=""
							aria-hidden="true"
							class="as-card-img as-card-img-secondary"
							data-as-card-secondary-img
							decoding="async"
							loading="lazy"
						/>
					<?php endif; ?>
				</a>

				<?php if ( ! empty( $badges ) ) : ?>
					<div class="as-card-badges">
						<?php foreach ( $badges as $badge ) : ?>
							<?php
							$badge_style = '';
							if ( ! empty( $badge['bg'] ) && sanitize_hex_color( $badge['bg'] ) ) {
								$badge_style .= '--as-badge-bg:' . sanitize_hex_color( $badge['bg'] ) . ';';
							}
							if ( ! empty( $badge['color'] ) && sanitize_hex_color( $badge['color'] ) ) {
								$badge_style .= '--as-badge-color:' . sanitize_hex_color( $badge['color'] ) . ';';
							}
							?>
							<span class="as-badge as-badge-<?php echo esc_attr( $badge['type'] ); ?>"<?php if ( $badge_style ) : ?> style="<?php echo esc_attr( $badge_style ); ?>"<?php endif; ?>>
								<?php echo esc_html( $badge['text'] ); ?>
							</span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<!-- Floating Glass Action Buttons (Hardened SVG icons with inline sizing immune to WoodMart button padding!) -->
				<div class="as-card-actions">
					<?php if ( ! empty( $settings['show_wishlist'] ) ) : ?>
						<button type="button"
							class="as-btn-reset as-action-btn as-wishlist-btn"
							data-as-wishlist="<?php echo esc_attr( $product_id ); ?>"
							data-tooltip="<?php echo esc_attr( AuraShop_I18n::t( 'wishlist' ) ); ?>"
							aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'wishlist' ) ); ?>">
							<svg class="as-svg-icon" style="width:16px;height:16px;min-width:16px;min-height:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
						</button>
					<?php endif; ?>

					<?php if ( ! empty( $settings['show_quick_view'] ) ) : ?>
						<button type="button"
							class="as-btn-reset as-action-btn as-quickview-btn"
							data-as-quickview="<?php echo esc_attr( $product_id ); ?>"
							data-tooltip="<?php echo esc_attr( AuraShop_I18n::t( 'quick_view' ) ); ?>"
							aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'quick_view' ) ); ?>">
							<svg class="as-svg-icon" style="width:16px;height:16px;min-width:16px;min-height:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
						</button>
					<?php endif; ?>

					<?php if ( ! empty( $settings['show_compare'] ) ) : ?>
						<button type="button"
							class="as-btn-reset as-action-btn as-compare-btn"
							data-as-compare="<?php echo esc_attr( $product_id ); ?>"
							data-tooltip="<?php echo esc_attr( AuraShop_I18n::t( 'compare' ) ); ?>"
							aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'compare' ) ); ?>">
							<svg class="as-svg-icon" style="width:16px;height:16px;min-width:16px;min-height:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 3 21 3 21 8"/><line x1="4" y1="20" x2="21" y2="3"/><polyline points="21 16 21 21 16 21"/><line x1="15" y1="15" x2="21" y2="21"/><line x1="4" y1="4" x2="9" y2="9"/></svg>
						</button>
					<?php endif; ?>
				</div>
					<?php
					// Classic variable quantity dock rises cleanly from the bottom of the product photo
					// whenever any variation swatch is selected (archive cards & showcase cards alike).
					$is_showcase_ctx   = ! empty( $settings['is_showcase'] );
					$show_photo_dock   = ! empty( $settings['show_add_to_cart'] ) && $is_variable && '' !== $var_data
						&& ( ! $is_showcase_ctx || ! empty( $settings['qty_dock'] ) );

					$qty_inline_html = '';
					$qty_wrap_open   = '';
					$qty_wrap_close  = '';
					if ( $show_photo_dock ) {
						echo $this->render_variable_atc_bar( $product, $cta_label, 'as-var-atc-dock' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>

					<?php
					/*
					 * v3.6.3: tiny in-card message strip. It is used when WooCommerce refuses an
					 * add-to-cart (e.g. only 1 piece left but the shopper asked for 3). The card
					 * NEVER jumps into the Quick View popup any more.
					 */
					?>
					<?php if ( $showcase_media_swatches ) { echo $swatches_html; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					<div class="as-card-toast" data-as-card-toast hidden></div>
			</div>

			<div class="as-card-body">
				<?php
				$card_sku = ! empty( $settings['show_sku'] ) ? trim( (string) $product->get_sku() ) : '';
				if ( $brand_name || $primary_cat_name || '' !== $card_sku || ( in_array( $design, array( 'modern_editorial', 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern' ), true ) && ! empty( $settings['show_rating'] ) && $avg_rating > 0 ) ) :
				?>
					<div class="as-card-eyebrow-row">
						<div class="as-card-eyebrow">
							<?php if ( $brand_name ) : ?>
								<span class="as-card-brand"><?php echo esc_html( $brand_name ); ?></span>
							<?php elseif ( $primary_cat_name ) : ?>
								<?php if ( $primary_cat_link ) : ?>
									<a href="<?php echo esc_url( $primary_cat_link ); ?>" class="as-card-cat"><?php echo esc_html( $primary_cat_name ); ?></a>
								<?php else : ?>
									<span class="as-card-cat"><?php echo esc_html( $primary_cat_name ); ?></span>
								<?php endif; ?>
							<?php endif; ?>
							<?php if ( '' !== $card_sku ) : ?>
								<span class="as-card-sku"><?php echo esc_html( 'REF. ' . $card_sku ); ?></span>
							<?php endif; ?>
						</div>

						<?php if ( in_array( $design, array( 'modern_editorial', 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern' ), true ) && ! empty( $settings['show_rating'] ) && $avg_rating > 0 ) : ?>
							<div class="as-card-rating-pill" title="<?php echo esc_attr( $avg_rating . ' / 5' ); ?>">
								<span class="as-star-gold" aria-hidden="true"><svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg></span>
								<span><?php echo esc_html( $i18n->format_number( number_format_i18n( $avg_rating, 1 ) ) ); ?></span>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<h3 class="as-card-title">
					<a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a>
				</h3>

				<?php if ( ! empty( $settings['show_stock_label'] ) ) : ?>
					<div class="as-card-stock-row">
						<?php if ( ! $in_stock ) : ?>
							<span class="as-stock-pill is-oos"><?php echo esc_html( AuraShop_I18n::t( 'out_of_stock' ) ); ?></span>
						<?php elseif ( $product->managing_stock() && $product->get_stock_quantity() !== null && (int) $product->get_stock_quantity() > 0 && (int) $product->get_stock_quantity() <= 3 ) : ?>
							<span class="as-stock-pill is-low">◆ <?php echo esc_html( sprintf( __( 'Only %d left', 'wsp-elementor-product' ), (int) $product->get_stock_quantity() ) ); ?></span>
						<?php else : ?>
							<span class="as-stock-pill is-ok">● <?php echo esc_html( __( 'In Stock & Ready', 'wsp-elementor-product' ) ); ?></span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php if ( ! $showcase_media_swatches ) { echo $swatches_html; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>

				<?php if ( ! empty( $domain_pills ) ) : ?>
					<?php
					$pill_svgs = array(
						'clock'    => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>',
						'flame'    => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/></svg>',
						'scale'    => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3v18"/><path d="M5 7h14"/><path d="M3 16l2-9 2 9a2 2 0 0 1-4 0z"/><path d="M17 16l2-9 2 9a2 2 0 0 1-4 0z"/><path d="M8 21h8"/></svg>',
						'leaf'     => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>',
						'sparkles' => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3-1.9 5.8a2 2 0 0 1-1.3 1.3L3 12l5.8 1.9a2 2 0 0 1 1.3 1.3L12 21l1.9-5.8a2 2 0 0 1 1.3-1.3L21 12l-5.8-1.9a2 2 0 0 1-1.3-1.3Z"/></svg>',
						'diamond'  => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 3h12l4 6-10 13L2 9z"/></svg>',
						'gem'      => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="6 3 18 3 22 9 12 22 2 9"/><path d="M12 22 8 9l4-6 4 6-4 13z"/><path d="M2 9h20"/></svg>',
						'compass'  => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"/></svg>',
						'bolt'     => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>',
						'droplet'  => '<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/></svg>',
					);
					?>
					<div class="as-card-domain-pills" aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'variants_label' ) ); ?>">
						<?php foreach ( $domain_pills as $dp ) : ?>
							<?php $dp_ico = ! empty( $dp['icon_key'] ) ? ( $pill_svgs[ $dp['icon_key'] ] ?? '' ) : ''; ?>
							<span class="as-domain-pill is-facet-<?php echo esc_attr( $dp['facet'] ); ?>"><?php echo $dp_ico; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?><span><?php echo esc_html( $dp['label'] ); ?></span></span>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( 'likadeo_minimal' === $design && ! empty( $settings['show_rating'] ) && $avg_rating > 0 ) : ?>
					<div class="as-card-rating" aria-label="<?php echo esc_attr( $avg_rating . ' / 5' ); ?>">
						<span class="as-stars" style="--as-rating:<?php echo esc_attr( ( $avg_rating / 5 ) * 100 ); ?>%;">★★★★★</span>
						<span class="as-rating-num">(<?php echo esc_html( $i18n->format_number( $review_count ) ); ?>)</span>
					</div>
				<?php endif; ?>

				<?php if ( in_array( $design, array( 'jewelry_crown', 'obsidian_atelier' ), true ) ) : ?>
					<div class="as-card-atelier-rule" aria-hidden="true"><span></span><i>◆</i><span></span></div>
				<?php endif; ?>

				<?php if ( ! empty( $settings['show_excerpt'] ) || ! empty( $content['excerpt'] ) || 'menu_row' === $design || 'restaurant_bistro' === $design ) :
					$short = ! empty( $content['excerpt'] ) ? $content['excerpt'] : wp_trim_words( wp_strip_all_tags( $product->get_short_description() ), isset( $settings['excerpt_length'] ) ? max( 1, (int) $settings['excerpt_length'] ) : 12 );
					if ( $short ) : ?>
						<p class="as-card-excerpt"><?php echo esc_html( $short ); ?></p>
					<?php endif;
				endif; ?>

				<?php if ( 'likadeo_minimal' === $design ) : ?>
					<div class="as-card-price-row">
						<div class="as-card-price">
							<?php echo wp_kses_post( $price_html ); ?>
						</div>
						<?php if ( ! empty( $settings['show_add_to_cart'] ) ) : ?>
							<?php if ( $is_simple && $purchasable ) : ?>
								<?php
								$s_max = (int) $product->get_max_purchase_quantity();
								if ( $s_max <= 0 ) {
									$s_max = 99;
								}
								?>
								<div class="as-atc-cluster">
									<?php if ( $use_simple_qty ) : ?>
										<div class="as-simple-stepper" data-as-simple-stepper data-max="<?php echo esc_attr( $s_max ); ?>">
											<button type="button" class="as-btn-reset as-ss-btn" data-as-ss-dec aria-label="-">&minus;</button>
											<span class="as-ss-val" data-as-ss-val>1</span>
											<button type="button" class="as-btn-reset as-ss-btn" data-as-ss-inc aria-label="+">+</button>
										</div>
									<?php endif; ?>
									<button type="button"
										class="as-btn-reset as-card-atc-btn as-card-mini-cta as-ajax-atc"
										data-product-id="<?php echo esc_attr( $product_id ); ?>"
										data-product-sku="<?php echo esc_attr( $product->get_sku() ); ?>"
										data-quantity="1"
										title="<?php echo esc_attr( $cta_label ); ?>"
										aria-label="<?php echo esc_attr( $cta_label ); ?>">
										<span class="as-atc-content">
											<svg class="as-svg-icon as-atc-cart-icon" style="width:15px;height:15px;min-width:15px;min-height:15px;flex-shrink:0;" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.3" aria-hidden="true"/><circle cx="20" cy="21" r="1.3"/><path d="M1 1h4l2.6 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
										</span>
										<?php echo $this->get_atc_state_icons_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</button>
								</div>
								<?php elseif ( $is_variable && '' !== $var_data ) : ?>
									<?php
									echo $qty_wrap_open . $qty_inline_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									echo $this->render_card_atc_button( $product, 'as-card-mini-cta' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									echo $qty_wrap_close; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									?>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				<?php else : ?>
					<!-- Prestige Editorial / Jewelry Crown / Chic / Obsidian / Glass / Industry Verticals Footer -->
					<div class="as-card-editorial-footer">
						<div class="as-card-price">
							<?php echo wp_kses_post( $price_html ); ?>
						</div>
						<?php if ( ! empty( $settings['show_add_to_cart'] ) ) : ?>
							<?php
							$show_label_cta = false;
							?>
							<?php if ( $is_simple && $purchasable ) : ?>
								<?php
								$s_max = (int) $product->get_max_purchase_quantity();
								if ( $s_max <= 0 ) {
									$s_max = 99;
								}
								?>
								<div class="as-atc-cluster">
									<?php if ( $use_simple_qty ) : ?>
										<div class="as-simple-stepper" data-as-simple-stepper data-max="<?php echo esc_attr( $s_max ); ?>">
											<button type="button" class="as-btn-reset as-ss-btn" data-as-ss-dec aria-label="-">&minus;</button>
											<span class="as-ss-val" data-as-ss-val>1</span>
											<button type="button" class="as-btn-reset as-ss-btn" data-as-ss-inc aria-label="+">+</button>
										</div>
									<?php endif; ?>
									<button type="button"
										class="as-btn-reset as-card-atc-btn as-ed-atc-btn as-ajax-atc"
										data-product-id="<?php echo esc_attr( $product_id ); ?>"
										data-product-sku="<?php echo esc_attr( $product->get_sku() ); ?>"
										data-quantity="1"
										title="<?php echo esc_attr( $cta_label ); ?>"
										aria-label="<?php echo esc_attr( $cta_label ); ?>">
										<span class="as-atc-content">
											<svg class="as-svg-icon as-atc-cart-icon" style="width:15px;height:15px;min-width:15px;min-height:15px;flex-shrink:0;" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.3" aria-hidden="true"/><circle cx="20" cy="21" r="1.3"/><path d="M1 1h4l2.6 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
											<span class="as-cta-text"><?php echo esc_html( $cta_label ); ?></span>
										</span>
										<?php echo $this->get_atc_state_icons_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
									</button>
								</div>
							<?php else : ?>
								<?php if ( $is_variable && '' !== $var_data ) : ?>
									<?php
									echo $qty_wrap_open . $qty_inline_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									echo $this->render_card_atc_button( $product, 'as-ed-atc-btn as-ed-options' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									echo $qty_wrap_close; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
									?>
								<?php else : ?>
									<a href="<?php echo esc_url( $permalink ); ?>" class="as-btn-reset as-card-atc-btn as-ed-atc-btn as-ed-options" title="<?php echo esc_attr( $cta_label ); ?>" aria-label="<?php echo esc_attr( $cta_label ); ?>">
										<span class="as-atc-content">
											<svg class="as-svg-icon as-atc-cart-icon" style="width:15px;height:15px;min-width:15px;min-height:15px;flex-shrink:0;" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.3" aria-hidden="true"/><circle cx="20" cy="21" r="1.3"/><path d="M1 1h4l2.6 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
											<span class="as-cta-text"><?php echo esc_html( $cta_label ); ?></span>
										</span>
									</a>
								<?php endif; ?>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}

	/**
	 * Collect product badges (Sale %, New / Neu, Featured / Tipp, Out of stock).
	 */
	private function collect_product_badges( $product, $new_days = 30 ) {
		$i18n   = AuraShop_I18n::instance();
		$badges = array();

		if ( ! $product->is_in_stock() ) {
			$badges[] = array(
				'type' => 'soldout',
				'text' => AuraShop_I18n::t( 'badge_soldout' ),
			);
			return $badges;
		}

		if ( $product->is_on_sale() ) {
			$pct = $this->calculate_discount_percent( $product );
			$badges[] = array(
				'type' => 'sale',
				'text' => $pct > 0 ? '-' . $i18n->format_number( $pct ) . '%' : AuraShop_I18n::t( 'badge_sale' ),
			);
		}

		if ( $product->is_featured() ) {
			$badges[] = array(
				'type' => 'hot',
				'text' => AuraShop_I18n::t( 'badge_hot' ),
			);
		}

		if ( $new_days > 0 ) {
			$created = $product->get_date_created();
			if ( $created ) {
				$age_days = ( time() - $created->getTimestamp() ) / DAY_IN_SECONDS;
				if ( $age_days <= $new_days ) {
					$badges[] = array(
						'type' => 'new',
						'text' => AuraShop_I18n::t( 'badge_new' ),
					);
				}
			}
		}

		return array_slice( $badges, 0, 2 );
	}

	/**
	 * Calculate max discount percentage for simple or variable product.
	 */
	private function calculate_discount_percent( $product ) {
		if ( $product->is_type( 'variable' ) ) {
			$prices = $product->get_variation_prices( true );
			$max_p  = 0;
			if ( ! empty( $prices['regular_price'] ) && ! empty( $prices['sale_price'] ) ) {
				foreach ( $prices['regular_price'] as $vid => $reg ) {
					$sale = isset( $prices['sale_price'][ $vid ] ) ? (float) $prices['sale_price'][ $vid ] : (float) $reg;
					$reg  = (float) $reg;
					if ( $reg > 0 && $sale < $reg ) {
						$pct = (int) round( ( ( $reg - $sale ) / $reg ) * 100 );
						if ( $pct > $max_p ) {
							$max_p = $pct;
						}
					}
				}
			}
			return $max_p;
		}

		$reg  = (float) $product->get_regular_price();
		$sale = (float) $product->get_sale_price();
		if ( $reg > 0 && $sale > 0 && $sale < $reg ) {
			return (int) round( ( ( $reg - $sale ) / $reg ) * 100 );
		}
		return 0;
	}

	/**
	 * Format Product Card & Quick View Price:
	 * When a variable or grouped product has a price range (e.g. 19,90 € – 34,90 €),
	 * displays ONLY the lowest price prefixed with localized "Ab / از / From"!
	 *
	 * @param WC_Product $product  Product object.
	 * @param array      $settings Card settings.
	 * @return string HTML price string.
	 */
	public function format_card_price_html( $product, $settings = array() ) {
		$use_from = ! isset( $settings['variable_price_from'] ) || ! empty( $settings['variable_price_from'] );

		if ( $use_from && $product->is_type( 'variable' ) ) {
			$min_price = (float) $product->get_variation_price( 'min', true );
			$max_price = (float) $product->get_variation_price( 'max', true );
			$min_reg   = (float) $product->get_variation_regular_price( 'min', true );

			if ( $min_price > 0 && $max_price > ( $min_price + 0.005 ) ) {
				$prefix = esc_html( AuraShop_I18n::t( 'price_from_prefix' ) );
				if ( $min_reg > ( $min_price + 0.005 ) ) {
					return '<span class="as-price-from-wrap"><span class="as-price-from-lbl">' . $prefix . '</span> <del>' . wc_price( $min_reg ) . '</del> <ins>' . wc_price( $min_price ) . '</ins></span>';
				}
				return '<span class="as-price-from-wrap"><span class="as-price-from-lbl">' . $prefix . '</span> <span class="as-price-from-amt">' . wc_price( $min_price ) . '</span></span>';
			}
		}

		if ( $use_from && $product->is_type( 'grouped' ) ) {
			$child_prices = array();
			foreach ( (array) $product->get_children() as $cid ) {
				$cp = wc_get_product( $cid );
				if ( $cp && '' !== $cp->get_price() ) {
					$child_prices[] = (float) wc_get_price_to_display( $cp );
				}
			}
			if ( count( $child_prices ) >= 2 ) {
				$min_c = min( $child_prices );
				$max_c = max( $child_prices );
				if ( $min_c > 0 && $max_c > ( $min_c + 0.005 ) ) {
					$prefix = esc_html( AuraShop_I18n::t( 'price_from_prefix' ) );
					return '<span class="as-price-from-wrap"><span class="as-price-from-lbl">' . $prefix . '</span> <span class="as-price-from-amt">' . wc_price( $min_c ) . '</span></span>';
				}
			}
		}

		return (string) $product->get_price_html();
	}

	/**
	 * Internal Loading Spinner + Animated Checkmark SVG inside AJAX Add-to-Cart buttons.
	 *
	 * @return string
	 */
	private function get_atc_state_icons_html() {
		return '<span class="as-atc-spinner" aria-hidden="true">'
			. '<svg class="as-svg-icon as-spin-svg" style="width:16px;height:16px;min-width:16px;min-height:16px;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><circle cx="12" cy="12" r="9.5" stroke-opacity="0.28"/><path d="M12 2.5a9.5 9.5 0 0 1 9.5 9.5"/></svg>'
			. '</span>'
			. '<span class="as-atc-check" aria-hidden="true">'
			. '<svg class="as-svg-icon as-check-svg" style="width:16px;height:16px;min-width:16px;min-height:16px;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>'
			. '</span>';
	}

	/**
	 * Build a compact variation matrix so the front-end can resolve the exact
	 * `variation_id` from the swatches the shopper taps — WITHOUT ever sending
	 * them to the product page (v3.6.0 "Buy from the card" engine).
	 *
	 * Payload shape (kept deliberately tiny so 24+ cards stay light):
	 *   array(
	 *     'k' => array( 'attribute_pa_groesse', 'attribute_pa_l_farben' ),  // ordered attribute keys
	 *     'v' => array(
	 *        array( 1234, '52', 'gold', 1 ),       // [ variation_id, val_for_k0, val_for_k1, in_stock ]
	 *        ...
	 *     ),
	 *     'p' => 0|1                                // 1 = each row also carries a price_html string
	 *   )
	 *
	 * @param WC_Product $product    Product object.
	 * @param bool       $with_price Include per-variation price HTML (Quick View only).
	 * @return array
	 */
	public function build_variations_payload( $product, $with_price = false ) {
		if ( ! $product || ! is_callable( array( $product, 'is_type' ) ) || ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$var_attrs = $product->get_variation_attributes();
		if ( empty( $var_attrs ) || ! is_array( $var_attrs ) ) {
			return array();
		}

		$keys = array();
		foreach ( array_keys( $var_attrs ) as $an ) {
			$keys[] = 'attribute_' . sanitize_title( $an );
		}

		$rows       = array();
		$children   = array_slice( (array) $product->get_children(), 0, 80 );
		$attr_count = count( $keys );

		foreach ( $children as $vid ) {
			if ( 'publish' !== get_post_status( $vid ) ) {
				continue;
			}
			$variation = wc_get_product( $vid );
			if ( ! $variation ) {
				continue;
			}

			$v_attrs = $variation->get_variation_attributes();
			if ( ! is_array( $v_attrs ) ) {
				continue;
			}

			$row = array( (int) $vid );
			for ( $i = 0; $i < $attr_count; $i++ ) {
				$row[] = isset( $v_attrs[ $keys[ $i ] ] ) ? (string) $v_attrs[ $keys[ $i ] ] : '';
			}
			// v4.1.0: a variation is only "in stock" when WooCommerce says so AND, for managed stock,
			// the real quantity is above zero (imports/old data can leave status=instock with qty 0).
			$is_in = $variation->is_in_stock();
			if ( $is_in && is_callable( array( $variation, 'managing_stock' ) ) && $variation->managing_stock() && is_callable( array( $variation, 'get_stock_quantity' ) ) ) {
				$q_raw = $variation->get_stock_quantity();
				if ( is_numeric( $q_raw ) && (int) $q_raw <= 0 && ( ! is_callable( array( $variation, 'backorders_allowed' ) ) || ! $variation->backorders_allowed() ) ) {
					$is_in = false;
				}
			}
			$row[] = $is_in ? 1 : 0;

			// v3.6.3: the real available quantity, so the stepper can stop at the true limit
			// instead of letting the shopper ask for "3" when only 1 is left (that request used
			// to be rejected by WooCommerce, which then bounced the shopper into the Quick View).
			$stock_qty = 0; // 0 = not managed / unlimited
			if ( is_callable( array( $variation, 'managing_stock' ) ) && $variation->managing_stock()
				&& is_callable( array( $variation, 'get_stock_quantity' ) ) ) {
				$raw = $variation->get_stock_quantity();
				if ( null !== $raw && '' !== $raw && false !== $raw ) {
					$stock_qty = max( 0, (int) $raw );
				}
			}
			if ( is_callable( array( $variation, 'is_sold_individually' ) ) && $variation->is_sold_individually() ) {
				$stock_qty = 1; // "sold individually" -> WooCommerce only ever accepts 1
			}
			$row[] = $stock_qty;

			if ( $with_price ) {
				$row[] = wp_strip_all_tags( html_entity_decode( (string) $variation->get_price_html(), ENT_QUOTES, 'UTF-8' ) );
			}

			$rows[] = $row;
		}

		if ( empty( $rows ) ) {
			return array();
		}

		return array(
			'k' => $keys,
			'v' => $rows,
			'p' => $with_price ? 1 : 0,
			's' => 1, // v3.6.3: every row now carries a stock-quantity column
		);
	}

	/**
	 * Icon-only add-to-cart button for VARIABLE products (v3.6.3).
	 *
	 * It lives in the price row (it used to be a second Quick-View magnifier, which made
	 * every card show two magnifiers). It adds the variation that is currently selected on
	 * the card, using the quantity from the dock that sits at the bottom of the photo.
	 *
	 * @param WC_Product $product     Product object.
	 * @param string     $extra_class Extra classes (design specific).
	 * @param string     $icon_size   Icon size in px.
	 * @return string
	 */
	/**
	 * Mark swatch options that are completely out of stock (v3.6.4).
	 *
	 * IMPORTANT: this is computed LIVE on every render and is deliberately NOT stored in
	 * the `_aurashop_swatches_v36` cache, so as soon as WooCommerce receives new stock the
	 * swatch turns back into a normal, selectable option on the very next page load
	 * (no cache flushing required).
	 *
	 * @param array $swatch_rows Rows from extract_product_swatches().
	 * @param array $var_payload Payload from build_variations_payload().
	 * @return array Rows with an extra `in_stock` flag on every item.
	 */
	private function mark_out_of_stock_swatches( $swatch_rows, $var_payload ) {
		if ( empty( $swatch_rows ) || empty( $var_payload['v'] ) || empty( $var_payload['k'] ) ) {
			return $swatch_rows;
		}

		$keys      = $var_payload['k'];
		$stock_idx = count( $keys ) + 1;                 // [ id, value0..valueN, in_stock, ... ]
		$by_attr   = array();
		$any_ok    = array();

		foreach ( $var_payload['v'] as $row ) {
			$in_stock = isset( $row[ $stock_idx ] ) ? (int) $row[ $stock_idx ] : 0;
			for ( $i = 0; $i < count( $keys ); $i++ ) {
				$k = $keys[ $i ];
				$v = isset( $row[ $i + 1 ] ) ? (string) $row[ $i + 1 ] : '';
				if ( '' === $v ) {
					// "Any" value: an in-stock variation like this keeps ALL options of the attribute available.
					if ( $in_stock ) {
						$any_ok[ $k ] = true;
					}
					continue;
				}
				if ( ! isset( $by_attr[ $k ] ) || ! is_array( $by_attr[ $k ] ) ) {
					$by_attr[ $k ] = array();
				}
				if ( ! isset( $by_attr[ $k ][ $v ] ) ) {
					$by_attr[ $k ][ $v ] = 0;
				}
				if ( $in_stock ) {
					$by_attr[ $k ][ $v ] = 1;
				}
			}
		}

		foreach ( $swatch_rows as $ri => $row ) {
			if ( empty( $row['items'] ) || ! is_array( $row['items'] ) ) {
				continue;
			}
			$row_attr = isset( $row['attr_key'] ) ? (string) $row['attr_key'] : '';
			foreach ( $row['items'] as $ii => $item ) {
				$val  = isset( $item['raw_opt'] ) ? (string) $item['raw_opt'] : '';
				$attr = ( isset( $item['attr_key'] ) && '' !== $item['attr_key'] ) ? (string) $item['attr_key'] : $row_attr;
				$ok   = true;
				if ( '' !== $val && isset( $by_attr[ $attr ][ $val ] ) ) {
					$ok = ( 1 === (int) $by_attr[ $attr ][ $val ] );
				}
				if ( ! empty( $any_ok[ $attr ] ) ) {
					$ok = true;
				}
				$swatch_rows[ $ri ]['items'][ $ii ]['in_stock'] = $ok;
			}
		}

		return $swatch_rows;
	}

	private function render_card_atc_button( $product, $extra_class = '', $icon_size = 15 ) {
		$product_id = (int) $product->get_id();
		$choose     = AuraShop_I18n::t( 'choose_variation' );
		$svg        = str_replace( 'width="15" height="15"', 'width="' . (int) $icon_size . '" height="' . (int) $icon_size . '"', $this->get_cart_icon_svg( $icon_size ) );

		ob_start();
		?>
		<button type="button"
			class="as-btn-reset as-card-atc-btn as-var-atc-btn as-ajax-atc is-disabled <?php echo esc_attr( $extra_class ); ?>"
			data-product-id="<?php echo esc_attr( $product_id ); ?>"
			data-product-sku="<?php echo esc_attr( $product->get_sku() ); ?>"
			data-variation-id="0"
			data-needs-variation="1"
			data-choose-msg="<?php echo esc_attr( $choose ); ?>"
			data-add-msg="<?php echo esc_attr( AuraShop_I18n::t( 'add_to_cart' ) ); ?>"
			data-select-msg="<?php echo esc_attr( $choose ); ?>"
			data-error-msg="<?php echo esc_attr( AuraShop_I18n::t( 'add_failed' ) ); ?>"
			data-oos-msg="<?php echo esc_attr( AuraShop_I18n::t( 'out_of_stock' ) ); ?>"
			title="<?php echo esc_attr( $choose ); ?>"
			aria-label="<?php echo esc_attr( $choose ); ?>">
			<span class="as-atc-content">
				<?php echo $svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
			</span>
			<?php echo $this->get_atc_state_icons_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
		</button>
		<?php
		return ob_get_clean();
	}

	/**
	 * The canonical shopping-cart icon (never a magnifier).
	 *
	 * @param int $size Icon size in px.
	 * @return string
	 */
	private function get_cart_icon_svg( $size = 15 ) {
		$size = max( 10, (int) $size );
		return '<svg class="as-svg-icon as-atc-cart-icon" style="width:' . $size . 'px;height:' . $size . 'px;min-width:' . $size . 'px;min-height:' . $size . 'px;flex-shrink:0;" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.3"/><circle cx="20" cy="21" r="1.3"/><path d="M1 1h4l2.6 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>';
	}

	/**
	 * Render the compact "choose quantity + add to cart" bar used by variable products.
	 *
	 * v3.6.0: tapping a swatch on the card selects the real variation; this bar then
	 * adds THAT variation to the cart over AJAX (with the chosen quantity) instead of
	 * redirecting the shopper to the product page.
	 *
	 * @param WC_Product $product  Product object.
	 * @param string     $cta_label Button label.
	 * @param string     $extra_class Extra wrapper class (design specific).
	 * @return string
	 */
	private function render_variable_atc_bar( $product, $cta_label, $extra_class = '' ) {
		$product_id = (int) $product->get_id();
		$max_qty    = (int) $product->get_max_purchase_quantity();
		if ( $max_qty <= 0 ) {
			$max_qty = 99;
		}

		ob_start();
		?>
		<div class="as-card-var-atc is-collapsed <?php echo esc_attr( $extra_class ); ?>" data-as-var-atc data-hard-max="<?php echo esc_attr( $max_qty ); ?>" data-max="<?php echo esc_attr( $max_qty ); ?>">
			<div class="as-var-qty">
				<button type="button" class="as-btn-reset" data-as-var-qty-minus aria-label="−">&minus;</button>
				<input type="text" inputmode="numeric" pattern="[0-9]*" class="as-input-reset" value="1" data-as-var-qty aria-label="Quantity" />
				<button type="button" class="as-btn-reset" data-as-var-qty-plus aria-label="+">+</button>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Extract Exact Product Swatch Rows (Image Swatches + Size Swatches — ZERO artificial color circles!):
	 * - Reads actual WooCommerce variation attributes (both global `pa_*` taxonomies AND local custom attributes).
	 * - Uses variation thumbnails (`_thumbnail_id`) AND WoodMart/WC term image meta (`resolve_term_image`)
	 *   so color/model variations ALWAYS render as authentic miniature product photos (just like the product page!).
	 * - Renders size/length/text variations as crisp size pills (`40 cm`, `45 cm`, `52`, `54`, `S`, `M`, `L`).
	 * - Never invents CSS color circles on simple or variable products!
	 *
	 * @param WC_Product $product  Product object.
	 * @param array      $settings Card settings.
	 * @return array<int, array{type:string, label:string, items:array}>
	 */
	private function extract_product_swatches( $product, $settings = array() ) {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}

		$i18n         = AuraShop_I18n::instance();
		$display_mode = isset( $settings['swatch_display_mode'] ) ? (string) $settings['swatch_display_mode'] : 'both';
		$product_id   = (int) $product->get_id();
		$lang_key     = $i18n->get_current_language();
		$cat_ver      = (string) get_option( 'aurashop_catalog_ver', '1' );

		// Read preloaded per-language postmeta cache (0 extra SQL queries across multilingual switches!)
		$cache_map = $product_id > 0 ? get_post_meta( $product_id, '_aurashop_swatches_v36', true ) : null;
		if ( ! is_array( $cache_map ) ) {
			$cache_map = array();
		}
		if ( isset( $cache_map[ $lang_key ] ) && is_array( $cache_map[ $lang_key ] ) && isset( $cache_map[ $lang_key ]['ver'] ) && $cat_ver === (string) $cache_map[ $lang_key ]['ver'] ) {
			$image_rows = isset( $cache_map[ $lang_key ]['image_rows'] ) && is_array( $cache_map[ $lang_key ]['image_rows'] ) ? $cache_map[ $lang_key ]['image_rows'] : array();
			$size_rows  = isset( $cache_map[ $lang_key ]['size_rows'] ) && is_array( $cache_map[ $lang_key ]['size_rows'] ) ? $cache_map[ $lang_key ]['size_rows'] : array();
		} else {
			$var_attrs = $product->get_variation_attributes();
			if ( empty( $var_attrs ) || ! is_array( $var_attrs ) ) {
				if ( $product_id > 0 ) {
					$cache_map[ $lang_key ] = array(
						'ver'        => $cat_ver,
						'image_rows' => array(),
						'size_rows'  => array(),
					);
					update_post_meta( $product_id, '_aurashop_swatches_v36', $cache_map );
				}
				return array();
			}

			$permalink     = $product->get_permalink();
			$main_thumb    = (int) $product->get_image_id();
			$main_mini_url = $main_thumb > 0 ? wp_get_attachment_image_url( $main_thumb, 'woocommerce_gallery_thumbnail' ) : '';
			$main_card_url = $main_thumb > 0 ? wp_get_attachment_image_url( $main_thumb, 'woocommerce_thumbnail' ) : '';

			// Map each variation attribute option -> variation image (`_thumbnail_id`)
			$var_thumb_map = array(); // [ 'attribute_pa_l_farben' ][ '1' ] => [ 'att_id', 'mini', 'card', 'single', 'diff' ]
			$children      = array_slice( (array) $product->get_children(), 0, 60 );

			foreach ( $children as $vid ) {
				if ( 'publish' !== get_post_status( $vid ) ) {
					continue;
				}
				$v_thumb = (int) get_post_thumbnail_id( $vid );
				if ( $v_thumb <= 0 ) {
					continue;
				}
				$mini_url   = wp_get_attachment_image_url( $v_thumb, 'woocommerce_gallery_thumbnail' );
				$card_url   = wp_get_attachment_image_url( $v_thumb, 'woocommerce_thumbnail' );
				$single_url = wp_get_attachment_image_url( $v_thumb, 'woocommerce_single' );
				if ( ! $mini_url ) {
					$mini_url = wp_get_attachment_image_url( $v_thumb, 'thumbnail' );
				}
				if ( ! $mini_url ) {
					continue;
				}

				$v_meta = get_post_meta( $vid );
				foreach ( $v_meta as $mk => $mv ) {
					if ( 0 !== strpos( $mk, 'attribute_' ) || ! isset( $mv[0] ) || '' === (string) $mv[0] ) {
						continue;
					}
					$raw_v    = (string) $mv[0];
					$key_norm = mb_strtolower( sanitize_title( $raw_v ), 'UTF-8' );
					$is_diff  = ( $v_thumb !== $main_thumb );

					// Keep first seen, or upgrade if this variation has a distinct photo from main thumbnail
					if ( ! isset( $var_thumb_map[ $mk ][ $key_norm ] ) || ( $is_diff && empty( $var_thumb_map[ $mk ][ $key_norm ]['diff'] ) ) ) {
						$var_thumb_map[ $mk ][ $key_norm ] = array(
							'att_id' => $v_thumb,
							'mini'   => $mini_url,
							'card'   => $card_url ? $card_url : $mini_url,
							'single' => $single_url ? $single_url : ( $card_url ? $card_url : $mini_url ),
							'diff'   => $is_diff,
						);
					}
				}
			}

			$image_rows = array();
			$size_rows  = array();

			foreach ( $var_attrs as $attr_name => $options ) {
				if ( empty( $options ) || ! is_array( $options ) ) {
					continue;
				}

				$is_tax     = taxonomy_exists( $attr_name );
				$meta_key   = 'attribute_' . sanitize_title( $attr_name );
				$attr_label = $is_tax ? $i18n->get_taxonomy_label( $attr_name ) : wc_attribute_label( $attr_name, $product );
				$probe_attr = mb_strtolower( $attr_name . ' ' . $attr_label, 'UTF-8' );

				$is_size_attr = (bool) preg_match( '/groesse|größe|size|laenge|länge|length|ring|umfang|weite|taille|longueur|misura|lunghezza|talla|longitud|maat|lengte|rozmiar|dlugosc|długość|tamanho|comprimento|سایز|طول|اندازه|beden/iu', $probe_attr );

				// Check how many distinct attachment IDs exist across options for this attribute
				$att_ids_seen    = array();
				$term_imgs_found = 0;
				$resolved_opts   = array();

				foreach ( array_values( $options ) as $idx => $opt_val ) {
					$opt_str = trim( (string) $opt_val );
					if ( '' === $opt_str ) {
						continue;
					}

					$term_obj  = $is_tax ? get_term_by( 'slug', $opt_str, $attr_name ) : false;
					$disp_name = ( $term_obj && ! is_wp_error( $term_obj ) ) ? trim( $term_obj->name ) : $opt_str;
					$lookup_k  = mb_strtolower( sanitize_title( $opt_str ), 'UTF-8' );
					$term_img  = ( $term_obj && ! is_wp_error( $term_obj ) ) ? $i18n->resolve_term_image( $term_obj ) : '';
					if ( '' !== $term_img ) {
						$term_imgs_found++;
					}

					$vt = isset( $var_thumb_map[ $meta_key ][ $lookup_k ] ) ? $var_thumb_map[ $meta_key ][ $lookup_k ] : null;
					if ( $vt && ! empty( $vt['att_id'] ) ) {
						$att_ids_seen[ $vt['att_id'] ] = true;
					}

					$resolved_opts[] = array(
						'idx'       => $idx,
						'raw_opt'   => $opt_str,
						'disp_name' => $disp_name,
						'term_img'  => $term_img,
						'vt'        => $vt,
					);
				}

				if ( empty( $resolved_opts ) ) {
					continue;
				}

				$treat_as_image_row = ( $term_imgs_found > 0 ) || ( ! $is_size_attr && ! empty( $att_ids_seen ) );

				$row_items = array();
				foreach ( $resolved_opts as $ro ) {
					$raw_name   = $ro['disp_name'];
					$is_numeric = (bool) preg_match( '/^0*\d{1,2}$/', $raw_name );
					$vt         = $ro['vt'];
					$url        = add_query_arg( $meta_key, rawurlencode( $ro['raw_opt'] ), $permalink );

					if ( $treat_as_image_row ) {
						$swatch_img  = '';
						$preview_img = '';
						$qv_img      = '';

						if ( $vt && ! empty( $vt['mini'] ) ) {
							$swatch_img  = $vt['mini'];
							$preview_img = $vt['card'];
							$qv_img      = $vt['single'];
						}
						if ( '' !== $ro['term_img'] && ( '' === $swatch_img || ! $vt || empty( $vt['diff'] ) ) ) {
							$swatch_img = $ro['term_img'];
						}
						if ( '' === $swatch_img && $main_mini_url ) {
							$swatch_img  = $main_mini_url;
							$preview_img = $main_card_url;
						}

						if ( '' === $swatch_img ) {
							continue;
						}

						$nice_title  = $is_numeric ? ( AuraShop_I18n::t( 'variant_prefix' ) . ( $ro['idx'] + 1 ) ) : $raw_name;
						$row_items[] = array(
							'name'        => $nice_title,
							'slug'        => sanitize_title( $ro['raw_opt'] ),
							'image'       => $swatch_img,
							'preview_img' => $preview_img,
							'qv_img'      => $qv_img ? $qv_img : $preview_img,
							'url'         => $url,
							'attr_key'    => $meta_key,
							'raw_opt'     => $ro['raw_opt'],
						);
					} else {
						if ( $is_numeric && (int) $raw_name < 14 && ! $is_size_attr ) {
							continue;
						}
						$row_items[] = array(
							'name'        => $raw_name,
							'slug'        => sanitize_title( $ro['raw_opt'] ),
							'image'       => '',
							'preview_img' => ( $vt && ! empty( $vt['diff'] ) ) ? $vt['card'] : '',
							'qv_img'      => ( $vt && ! empty( $vt['diff'] ) ) ? $vt['single'] : '',
							'url'         => $url,
							'attr_key'    => $meta_key,
							'raw_opt'     => $ro['raw_opt'],
						);
					}
				}

				if ( empty( $row_items ) ) {
					continue;
				}

				if ( $treat_as_image_row ) {
					$image_rows[] = array(
						'type'     => 'image',
						'label'    => $attr_label,
						'attr_key' => $meta_key,
						'items'    => $row_items,
					);
				} else {
					$size_rows[] = array(
						'type'     => 'size',
						'label'    => $attr_label,
						'attr_key' => $meta_key,
						'items'    => $row_items,
					);
				}
			}

			if ( $product_id > 0 ) {
				$cache_map[ $lang_key ] = array(
					'ver'        => $cat_ver,
					'image_rows' => $image_rows,
					'size_rows'  => $size_rows,
				);
				update_post_meta( $product_id, '_aurashop_swatches_v36', $cache_map );
			}
		}

		if ( 'image_only' === $display_mode ) {
			return ! empty( $image_rows ) ? array( $image_rows[0] ) : ( ! empty( $size_rows ) ? array( $size_rows[0] ) : array() );
		}
		if ( 'size_only' === $display_mode ) {
			return ! empty( $size_rows ) ? array( $size_rows[0] ) : array();
		}

		// Default 'both': Show primary Image Swatch row + primary Size Swatch row if the product has them!
		$final_rows = array();
		if ( ! empty( $image_rows ) ) {
			$final_rows[] = $image_rows[0];
		}
		if ( ! empty( $size_rows ) ) {
			$final_rows[] = $size_rows[0];
		}

		return $final_rows;
	}

	/**
	 * Render Pagination Bar.
	 */
	public function render_pagination( $query, $settings, $current_page = 1 ) {
		$type      = $settings['pagination_type'];
		$max_pages = (int) $query->max_num_pages;

		if ( 'none' === $type || $max_pages <= 1 ) {
			return '<div class="as-pagination-wrap is-empty" data-as-pagination></div>';
		}

		$i18n = AuraShop_I18n::instance();

		ob_start();
		?>
		<nav class="as-pagination-wrap as-pag-<?php echo esc_attr( $type ); ?>" data-as-pagination data-current-page="<?php echo esc_attr( $current_page ); ?>" data-max-pages="<?php echo esc_attr( $max_pages ); ?>" aria-label="Pagination">
			<?php if ( 'numbers' === $type ) : ?>
				<div class="as-page-numbers">
					<?php if ( $current_page > 1 ) : ?>
						<button type="button" class="as-btn-reset as-page-btn as-page-prev" data-as-page="<?php echo esc_attr( $current_page - 1 ); ?>" aria-label="Previous">
							<svg class="as-svg-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"/></svg>
						</button>
					<?php endif; ?>

					<?php
					for ( $p = 1; $p <= $max_pages; $p++ ) :
						if ( 1 === $p || $max_pages === $p || abs( $p - $current_page ) <= 2 ) :
							?>
							<button type="button"
								class="as-btn-reset as-page-btn <?php echo $p === $current_page ? 'is-current' : ''; ?>"
								data-as-page="<?php echo esc_attr( $p ); ?>">
								<?php echo esc_html( $i18n->format_number( $p ) ); ?>
							</button>
							<?php
						elseif ( 2 === $p || $max_pages - 1 === $p ) :
							echo '<span class="as-page-dots">&hellip;</span>';
						endif;
					endfor;
					?>

					<?php if ( $current_page < $max_pages ) : ?>
						<button type="button" class="as-btn-reset as-page-btn as-page-next" data-as-page="<?php echo esc_attr( $current_page + 1 ); ?>" aria-label="Next">
							<svg class="as-svg-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"/></svg>
						</button>
					<?php endif; ?>
				</div>
			<?php elseif ( 'load_more' === $type || 'infinite' === $type ) : ?>
				<?php if ( $current_page < $max_pages ) : ?>
					<button type="button"
						class="as-btn-reset as-load-more-btn <?php echo 'infinite' === $type ? 'is-infinite-sentinel' : ''; ?>"
						data-as-load-more="<?php echo esc_attr( $current_page + 1 ); ?>">
						<span class="as-lm-label"><?php echo esc_html( AuraShop_I18n::t( 'load_more' ) ); ?></span>
						<span class="as-lm-spinner" aria-hidden="true"></span>
					</button>
				<?php endif; ?>
			<?php endif; ?>
		</nav>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render empty state when no products match active filters.
	 */
	public function render_empty_state() {
		ob_start();
		?>
		<div class="as-empty-state">
			<div class="as-empty-icon">
				<svg class="as-svg-icon" width="46" height="46" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.3">
					<circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/><line x1="8" y1="11" x2="14" y2="11"/>
				</svg>
			</div>
			<h3 class="as-empty-title"><?php echo esc_html( AuraShop_I18n::t( 'no_products_found' ) ); ?></h3>
			<p class="as-empty-desc"><?php echo esc_html( AuraShop_I18n::t( 'no_products_hint' ) ); ?></p>
			<button type="button" class="as-btn-reset as-reset-empty-btn" data-as-clear-all>
				<?php echo esc_html( AuraShop_I18n::t( 'reset_filters' ) ); ?>
			</button>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Render Quick View Modal content for a single product.
	 */
	public function render_quick_view_content( $product ) {
		$product_id  = $product->get_id();
		$title       = $product->get_name();
		$permalink   = $product->get_permalink();
		$short_desc  = $product->get_short_description();
		$is_simple   = $product->is_type( 'simple' );
		$in_stock    = $product->is_in_stock();
		$purchasable = $product->is_purchasable() && $in_stock;
		$swatch_rows = $this->extract_product_swatches( $product, array( 'swatch_display_mode' => 'both' ) );
		$qv_price    = $this->format_card_price_html( $product, array( 'variable_price_from' => true ) );
		$is_variable = $product->is_type( 'variable' );

		// v3.6.0: full variation matrix (with per-variation prices) so size/colour picks resolve
		// a real variation_id and Quick View can add it to the cart — never a redirect to the product page.
		$qv_var_payload = $is_variable ? $this->build_variations_payload( $product, true ) : array();
		$qv_var_data    = ! empty( $qv_var_payload ) ? wp_json_encode( $qv_var_payload ) : '';
		// v3.6.4: grey out / disable swatch options that have no in-stock variation.
		$swatch_rows = $this->mark_out_of_stock_swatches( $swatch_rows, $qv_var_payload );

		$img_ids = array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) );
		if ( empty( $img_ids ) ) {
			$img_urls = array( wc_placeholder_img_src( 'woocommerce_single' ) );
		} else {
			$img_urls = array();
			foreach ( array_slice( array_unique( $img_ids ), 0, 6 ) as $aid ) {
				$u = wp_get_attachment_image_url( (int) $aid, 'woocommerce_single' );
				if ( $u ) {
					$img_urls[] = $u;
				}
			}
		}

		ob_start();
		?>
		<div class="as-qv-grid">
			<div class="as-qv-gallery">
				<div class="as-qv-main-img">
					<img src="<?php echo esc_url( $img_urls[0] ); ?>" alt="<?php echo esc_attr( $title ); ?>" data-as-qv-main />
				</div>
				<?php if ( count( $img_urls ) > 1 ) : ?>
					<div class="as-qv-thumbs">
						<?php foreach ( $img_urls as $idx => $u ) : ?>
							<button type="button" class="as-btn-reset as-qv-thumb <?php echo 0 === $idx ? 'is-active' : ''; ?>" data-as-qv-src="<?php echo esc_url( $u ); ?>">
								<img src="<?php echo esc_url( $u ); ?>" alt="" />
							</button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</div>

			<div class="as-qv-summary" data-as-qv-scroll>
				<h2 class="as-qv-title"><a href="<?php echo esc_url( $permalink ); ?>"><?php echo esc_html( $title ); ?></a></h2>

				<div class="as-qv-price"><?php echo wp_kses_post( $qv_price ); ?></div>

				<?php if ( ! empty( $swatch_rows ) ) : ?>
					<div class="as-qv-swatches-wrap">
						<?php foreach ( $swatch_rows as $s_row ) : ?>
							<div class="as-qv-swatch-group">
								<?php if ( ! empty( $s_row['label'] ) ) : ?>
									<div class="as-qv-swatch-lbl"><?php echo esc_html( $s_row['label'] ); ?>:</div>
								<?php endif; ?>
								<div class="as-card-swatches"
									data-as-var-group="<?php echo esc_attr( isset( $s_row['attr_key'] ) ? $s_row['attr_key'] : '' ); ?>">
									<?php foreach ( $s_row['items'] as $sw ) : ?>
										<?php if ( ! empty( $sw['image'] ) ) : ?>
											<button type="button"
												class="as-btn-reset as-card-swatch as-swatch-img<?php echo empty( $sw['in_stock'] ) ? ' is-oos' : ''; ?>"
												<?php if ( empty( $sw['in_stock'] ) ) : ?>disabled aria-disabled="true" data-as-var-oos="1"<?php endif; ?>
												title="<?php echo esc_attr( $sw['name'] . ( empty( $sw['in_stock'] ) ? ' · ' . AuraShop_I18n::t( 'out_of_stock' ) : '' ) ); ?>"
												<?php if ( ! empty( $sw['qv_img'] ) ) : ?>data-as-qv-src="<?php echo esc_url( $sw['qv_img'] ); ?>"<?php endif; ?>
												data-as-var-attr="<?php echo esc_attr( isset( $sw['attr_key'] ) ? $sw['attr_key'] : '' ); ?>"
												data-as-var-val="<?php echo esc_attr( isset( $sw['raw_opt'] ) ? $sw['raw_opt'] : '' ); ?>">
												<img src="<?php echo esc_url( $sw['image'] ); ?>" alt="<?php echo esc_attr( $sw['name'] ); ?>" />
											</button>
										<?php else : ?>
											<button type="button"
												class="as-btn-reset as-card-swatch as-swatch-label<?php echo empty( $sw['in_stock'] ) ? ' is-oos' : ''; ?>"
												<?php if ( empty( $sw['in_stock'] ) ) : ?>disabled aria-disabled="true" data-as-var-oos="1"<?php endif; ?>
												title="<?php echo esc_attr( $sw['name'] . ( empty( $sw['in_stock'] ) ? ' · ' . AuraShop_I18n::t( 'out_of_stock' ) : '' ) ); ?>"
												data-as-var-attr="<?php echo esc_attr( isset( $sw['attr_key'] ) ? $sw['attr_key'] : '' ); ?>"
												data-as-var-val="<?php echo esc_attr( isset( $sw['raw_opt'] ) ? $sw['raw_opt'] : '' ); ?>">
												<?php echo esc_html( $sw['name'] ); ?>
											</button>
										<?php endif; ?>
									<?php endforeach; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php
				$clean_short = trim( wp_strip_all_tags( (string) $short_desc ) );
				if ( '' !== $clean_short ) :
					?>
					<div class="as-qv-desc"><p><?php echo esc_html( wp_trim_words( $clean_short, 36, '…' ) ); ?></p></div>
				<?php endif; ?>

				<div class="as-qv-meta">
					<?php if ( $product->get_sku() ) : ?>
						<div class="as-qv-meta-item">
							<strong><?php echo esc_html( rtrim( AuraShop_I18n::t( 'sku' ), ': ' ) ); ?>:</strong>
							<span><?php echo esc_html( $product->get_sku() ); ?></span>
						</div>
					<?php endif; ?>
					<div class="as-qv-meta-item">
						<strong><?php echo esc_html( rtrim( AuraShop_I18n::t( 'qv_availability' ), ': ' ) ); ?>:</strong>
						<span class="<?php echo $in_stock ? 'is-instock' : 'is-outofstock'; ?>">
							<?php echo esc_html( $in_stock ? AuraShop_I18n::t( 'qv_in_stock' ) : AuraShop_I18n::t( 'out_of_stock' ) ); ?>
						</span>
					</div>
				</div>

				<?php if ( '' !== $qv_var_data ) : ?>
					<div class="as-qv-variations-data" data-as-variations="<?php echo esc_attr( $qv_var_data ); ?>" hidden aria-hidden="true"></div>
				<?php endif; ?>

				<div class="as-qv-actions">
					<?php if ( $purchasable ) : ?>
						<div class="as-qv-qty">
							<button type="button" class="as-btn-reset" data-as-qty-minus>&minus;</button>
							<input type="text" inputmode="numeric" pattern="[0-9]*" class="as-input-reset" value="1" data-max="<?php echo esc_attr( $product->get_max_purchase_quantity() > 0 ? $product->get_max_purchase_quantity() : 99 ); ?>" data-as-qv-qty />
							<button type="button" class="as-btn-reset" data-as-qty-plus>+</button>
						</div>
						<?php
						// v3.6.0: variable products get the SAME AJAX add-to-cart button as simple products.
						// The chosen size/colour is resolved to a real variation_id; until then the button
						// shows an inline "please choose an option" hint instead of leaving Quick View.
						$qv_needs_var = ( $is_variable && '' !== $qv_var_data ) ? 1 : 0;
						$qv_label     = $qv_needs_var ? AuraShop_I18n::t( 'select_options' ) : AuraShop_I18n::t( 'add_to_cart' );
						?>
						<button type="button"
							class="as-btn-reset as-qv-atc-btn as-ajax-atc<?php echo $qv_needs_var ? ' is-disabled' : ''; ?>"
							data-product-id="<?php echo esc_attr( $product_id ); ?>"
							data-variation-id="0"
							data-product-sku="<?php echo esc_attr( $product->get_sku() ); ?>"
							<?php if ( $qv_needs_var ) : ?>data-needs-variation="1"<?php endif; ?>
							data-choose-msg="<?php echo esc_attr( AuraShop_I18n::t( 'choose_variation' ) ); ?>"
							data-add-msg="<?php echo esc_attr( AuraShop_I18n::t( 'add_to_cart' ) ); ?>"
							data-select-msg="<?php echo esc_attr( AuraShop_I18n::t( 'select_options' ) ); ?>"
							data-error-msg="<?php echo esc_attr( AuraShop_I18n::t( 'add_failed' ) ); ?>"
							data-oos-msg="<?php echo esc_attr( AuraShop_I18n::t( 'out_of_stock' ) ); ?>">
							<span class="as-atc-content">
								<svg class="as-svg-icon as-atc-cart-icon" style="width:16px;height:16px;min-width:16px;min-height:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="21" r="1.3" aria-hidden="true"/><circle cx="20" cy="21" r="1.3"/><path d="M1 1h4l2.6 12.4a2 2 0 0 0 2 1.6h9.7a2 2 0 0 0 2-1.6L23 6H6"/></svg>
								<span class="as-cta-text"><?php echo esc_html( $qv_label ); ?></span>
							</span>
							<?php echo $this->get_atc_state_icons_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						</button>
						<p class="as-qv-notice" data-as-qv-notice hidden></p>
					<?php else : ?>
						<a href="<?php echo esc_url( $permalink ); ?>" class="as-qv-atc-btn">
							<span class="as-cta-text"><?php echo esc_html( AuraShop_I18n::t( 'view_product' ) ); ?></span>
							<svg class="as-svg-icon as-cta-arrow" style="width:15px;height:15px;min-width:15px;min-height:15px;flex-shrink:0;" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
						</a>
					<?php endif; ?>
				</div>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Column switcher SVG icon with explicit width/height.
	 */
	private function get_column_icon_svg( $cols ) {
		if ( 2 === $cols ) {
			return '<svg class="as-svg-icon" style="width:16px;height:16px;min-width:16px;min-height:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 18 18" fill="currentColor"><rect x="2" y="2" width="6" height="6" rx="1"/><rect x="10" y="2" width="6" height="6" rx="1"/><rect x="2" y="10" width="6" height="6" rx="1"/><rect x="10" y="10" width="6" height="6" rx="1"/></svg>';
		}
		if ( 3 === $cols ) {
			return '<svg class="as-svg-icon" style="width:16px;height:16px;min-width:16px;min-height:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 18 18" fill="currentColor"><rect x="1.5" y="2" width="4" height="6" rx="0.8"/><rect x="7" y="2" width="4" height="6" rx="0.8"/><rect x="12.5" y="2" width="4" height="6" rx="0.8"/><rect x="1.5" y="10" width="4" height="6" rx="0.8"/><rect x="7" y="10" width="4" height="6" rx="0.8"/><rect x="12.5" y="10" width="4" height="6" rx="0.8"/></svg>';
		}
		return '<svg class="as-svg-icon" style="width:16px;height:16px;min-width:16px;min-height:16px;flex-shrink:0;" width="16" height="16" viewBox="0 0 20 18" fill="currentColor"><rect x="1" y="2" width="3.3" height="6" rx="0.7"/><rect x="5.9" y="2" width="3.3" height="6" rx="0.7"/><rect x="10.8" y="2" width="3.3" height="6" rx="0.7"/><rect x="15.7" y="2" width="3.3" height="6" rx="0.7"/><rect x="1" y="10" width="3.3" height="6" rx="0.7"/><rect x="5.9" y="10" width="3.3" height="6" rx="0.7"/><rect x="10.8" y="10" width="3.3" height="6" rx="0.7"/><rect x="15.7" y="10" width="3.3" height="6" rx="0.7"/></svg>';
	}
}
