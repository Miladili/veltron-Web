<?php
/**
 * Showcase card adapter, category tabs and manual badges.
 * Uses AuraShop_Card_Renderer so every original card feature remains available.
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_Showcase_Renderer {

	/** @var AuraShop_Showcase_Renderer|null */
	private static $instance = null;

	/** @return AuraShop_Showcase_Renderer */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_filter( 'aurashop_product_card_badges', array( $this, 'filter_card_badges' ), 10, 3 );
		add_filter( 'aurashop_product_card_content', array( $this, 'filter_card_content' ), 10, 3 );
	}

	/**
	 * Normalize settings consumed by the original card renderer plus showcase-only options.
	 *
	 * @param array $raw Raw settings.
	 * @return array
	 */
	public static function normalize_card_settings( $raw = array() ) {
		$raw = is_array( $raw ) ? $raw : array();
		$flag = static function( $key, $default ) use ( $raw ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				return $default;
			}
			$value = $raw[ $key ];
			return ( true === $value || 'yes' === $value || '1' === (string) $value || 1 === $value );
		};
		$value = static function( $key, $default ) use ( $raw ) {
			return isset( $raw[ $key ] ) && '' !== $raw[ $key ] ? $raw[ $key ] : $default;
		};

		$style = sanitize_key( $value( 'showcase_style', 'aurum' ) );
		if ( ! in_array( $style, array( 'aurum', 'noir', 'pearl', 'editorial', 'prism', 'archive', 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' ), true ) ) {
			$style = 'aurum';
		}
		$original_design = sanitize_key( $value( 'original_card_design', 'likadeo_minimal' ) );
		if ( ! in_array( $original_design, array( 'likadeo_minimal', 'modern_editorial', 'jewelry_crown', 'chic_boutique', 'obsidian_atelier', 'glass_modern', 'grocery_fresh', 'restaurant_bistro', 'menu_row', 'perfume_atelier' ), true ) ) {
			$original_design = 'likadeo_minimal';
		}
		$design_map = array(
			'aurum'             => 'likadeo_minimal',
			'noir'              => 'obsidian_atelier',
			'pearl'             => 'likadeo_minimal',
			'editorial'         => 'modern_editorial',
			'prism'             => 'glass_modern',
			'archive'           => $original_design,
			'jewelry_crown'     => 'jewelry_crown',
			'chic_boutique'     => 'chic_boutique',
			'obsidian_atelier'  => 'obsidian_atelier',
			'glass_modern'      => 'glass_modern',
			'grocery_fresh'     => 'grocery_fresh',
			'restaurant_bistro' => 'restaurant_bistro',
			'perfume_atelier'   => 'perfume_atelier',
		);

		$badge_mode = sanitize_key( $value( 'badge_mode', 'both' ) );
		if ( ! in_array( $badge_mode, array( 'auto', 'manual', 'both' ), true ) ) {
			$badge_mode = 'both';
		}
		$manual_badges = array();
		if ( isset( $raw['manual_badges'] ) && is_array( $raw['manual_badges'] ) ) {
			foreach ( $raw['manual_badges'] as $rule ) {
				if ( ! is_array( $rule ) || empty( $rule['text'] ) ) {
					continue;
				}
				$language = isset( $rule['language'] ) ? sanitize_key( $rule['language'] ) : 'all';
				$manual_badges[] = array(
					'product_ref' => isset( $rule['product_ref'] ) ? sanitize_text_field( $rule['product_ref'] ) : '*',
					'text'        => sanitize_text_field( $rule['text'] ),
					'bg'          => ! empty( $rule['bg'] ) ? sanitize_hex_color( $rule['bg'] ) : '',
					'color'       => ! empty( $rule['color'] ) ? sanitize_hex_color( $rule['color'] ) : '',
					'language'    => $language ? $language : 'all',
				);
			}
		}

		$manual_content = array();
		if ( isset( $raw['manual_content'] ) && is_array( $raw['manual_content'] ) ) {
			foreach ( $raw['manual_content'] as $rule ) {
				if ( ! is_array( $rule ) ) {
					continue;
				}
				$eyebrow = isset( $rule['eyebrow'] ) ? sanitize_text_field( $rule['eyebrow'] ) : '';
				$title   = isset( $rule['title'] ) ? sanitize_text_field( $rule['title'] ) : '';
				$excerpt = isset( $rule['excerpt'] ) ? sanitize_textarea_field( $rule['excerpt'] ) : '';
				if ( '' === $eyebrow && '' === $title && '' === $excerpt ) {
					continue;
				}
				$language = isset( $rule['language'] ) ? sanitize_key( $rule['language'] ) : 'all';
				$manual_content[] = array(
					'product_ref' => isset( $rule['product_ref'] ) ? sanitize_text_field( $rule['product_ref'] ) : '*',
					'language'    => $language ? $language : 'all',
					'eyebrow'     => $eyebrow,
					'title'       => $title,
					'excerpt'     => $excerpt,
				);
			}
		}

		$image_ratio = (string) $value( 'image_ratio', '1/1' );
		if ( 'custom' === $image_ratio ) {
			$image_ratio = (string) $value( 'image_ratio_custom', '1/1' );
		}
		$image_ratio = trim( $image_ratio );
		if ( ! preg_match( '/^[0-9]{1,3}(?:\.[0-9]+)?\s*\/\s*[0-9]{1,3}(?:\.[0-9]+)?$/', $image_ratio ) ) {
			$image_ratio = '1/1';
		}

		$base = array(
			'card_design'         => $design_map[ $style ],
			'card_hover_effect'   => (string) $value( 'card_hover_effect', 'auto' ),
			'card_align'          => (string) $value( 'card_align', 'auto' ),
			'cta_style'           => (string) $value( 'cta_style', 'auto' ),
			'badge_style'         => (string) $value( 'badge_style', 'auto' ),
			'show_sku'            => $flag( 'show_sku', false ),
			'title_lines'         => (int) $value( 'title_lines', 2 ),
			'query_source'        => 'custom',
			'include_cats'        => array(),
			'only_onsale'         => $flag( 'only_onsale', false ),
			'only_featured'       => $flag( 'only_featured', false ),
			'per_page'            => (int) $value( 'posts_per_page', 12 ),
			'columns_desktop'     => (int) $value( 'columns_desktop', 4 ),
			'columns_tablet'      => (int) $value( 'columns_tablet', 3 ),
			'columns_mobile'      => (int) $value( 'columns_mobile', 2 ),
			'orderby'             => (string) $value( 'orderby', 'date' ),
			'image_ratio'         => $image_ratio,
			'image_fit'           => 'cover' === $value( 'image_fit', 'contain' ) ? 'cover' : 'contain',
			'white_bg_blend'      => $flag( 'white_bg_blend', true ),
			'stage_tone'          => (string) $value( 'stage_tone', 'pure_white' ),
			'hover_second_image'  => $flag( 'hover_second_image', true ),
			'show_subcategories'  => false,
			'subcategories_mode'  => 'children_only',
			'show_toolbar'        => false,
			'show_active_chips'   => false,
			'show_per_page'       => false,
			'per_page_options'    => '9,12,18,24',
			'show_grid_switcher'  => false,
			'show_filter_toggle'  => false,
			'show_result_count'   => false,
			'show_ordering'       => false,
			'show_badges'         => $flag( 'show_badges', true ),
			'new_days_threshold'  => max( 0, (int) $value( 'new_days_threshold', 30 ) ),
			'show_category'       => $flag( 'show_category', true ),
			'show_brand'          => $flag( 'show_brand', false ),
			'show_rating'         => $flag( 'show_rating', true ),
			'show_excerpt'        => $flag( 'show_excerpt', false ),
			'excerpt_length'      => max( 1, (int) $value( 'excerpt_length', 12 ) ),
			'show_stock_label'    => $flag( 'show_stock_label', false ),
			'show_swatches'       => $flag( 'show_swatches', true ),
			'swatch_display_mode' => (string) $value( 'swatch_display_mode', 'both' ),
			'max_swatches'        => max( 0, (int) $value( 'max_swatches', 4 ) ),
			'variable_price_from' => $flag( 'variable_price_from', true ),
			'show_quick_view'     => $flag( 'show_quick_view', true ),
			'show_wishlist'       => $flag( 'show_wishlist', true ),
			'show_compare'        => $flag( 'show_compare', true ),
			'show_add_to_cart'    => $flag( 'show_add_to_cart', true ),
			'pagination_type'     => 'none',
		);
		$settings = AuraShop_Card_Renderer::instance()->normalize_settings( $base );
		$settings['is_showcase'] = true;
		$settings['showcase_style'] = $style;
		$settings['simple_qty_stepper'] = $flag( 'simple_qty_stepper', in_array( $style, array( 'grocery_fresh', 'restaurant_bistro' ), true ) );
		$settings['show_domain_pills']  = $flag( 'show_domain_pills', in_array( $style, array( 'grocery_fresh', 'restaurant_bistro', 'perfume_atelier' ), true ) );
		$settings['showcase_content_layout'] = self::resolve_content_layout( $style, $value( 'content_layout', 'auto' ) );
		$settings['original_card_design'] = $original_design;
		$settings['badge_mode'] = $badge_mode;
		$settings['badge_limit'] = max( 0, (int) $value( 'badge_limit', 3 ) );
		$settings['manual_badges'] = $manual_badges;
		$settings['manual_content'] = $manual_content;
		$settings['swatch_position'] = 'media' === $value( 'swatch_position', 'body' ) ? 'media' : 'body';
		$settings['swatch_scroll'] = $flag( 'swatch_scroll', true );
		$lim_img = (int) $value( 'max_swatches_image', -1 );
		$lim_siz = (int) $value( 'max_swatches_size', -1 );
		$settings['max_swatches_image'] = $lim_img < 0 ? -1 : $lim_img;
		$settings['max_swatches_size']  = $lim_siz < 0 ? -1 : $lim_siz;
		$settings['qty_dock_mode'] = 'glass';
		$settings['qty_dock'] = $flag( 'qty_dock', true ); // v4.1.0: glass quantity dock that slides up over the photo when a swatch is chosen.
		return $settings;
	}

	/** Merge only sanitized public settings needed by read-only AJAX rendering. */
	public static function get_ajax_settings( $raw = array() ) {
		$card = self::normalize_card_settings( $raw );
		$query = AuraShop_Showcase_Query::instance()->normalize_settings( $raw );
		return array_merge( $card, $query );
	}

	/**
	 * Add manual badges to the exact original badge stack.
	 *
	 * @param array      $badges  Automatic badges.
	 * @param WC_Product $product Product.
	 * @param array      $settings Card settings.
	 * @return array
	 */
	public function filter_card_badges( $badges, $product, $settings ) {
		if ( empty( $settings['is_showcase'] ) ) {
			return $badges;
		}
		if ( empty( $settings['show_badges'] ) ) {
			return array();
		}
		$mode = isset( $settings['badge_mode'] ) ? $settings['badge_mode'] : 'both';
		if ( 'manual' === $mode ) {
			$badges = array();
		}
		if ( 'auto' !== $mode && ! empty( $settings['manual_badges'] ) ) {
			$current_lang = AuraShop_I18n::instance()->get_current_language();
			foreach ( $settings['manual_badges'] as $rule ) {
				if ( ! empty( $rule['language'] ) && 'all' !== $rule['language'] && $current_lang !== $rule['language'] ) {
					continue;
				}
				if ( ! $this->rule_matches( $rule, $product ) ) {
					continue;
				}
				$badges[] = array(
					'type'  => 'custom',
					'text'  => $rule['text'],
					'bg'    => ! empty( $rule['bg'] ) ? $rule['bg'] : '#17171a',
					'color' => ! empty( $rule['color'] ) ? $rule['color'] : '#ffffff',
				);
			}
		}
		$limit = isset( $settings['badge_limit'] ) ? (int) $settings['badge_limit'] : 3;
		return $limit > 0 ? array_slice( $badges, 0, $limit ) : array_values( $badges );
	}

	/**
	 * Apply language-aware manual title, eyebrow and excerpt overrides.
	 * Later matching rules take precedence over earlier rules.
	 *
	 * @param array      $content  Existing overrides.
	 * @param WC_Product $product Product.
	 * @param array      $settings Card settings.
	 * @return array
	 */
	public function filter_card_content( $content, $product, $settings ) {
		if ( empty( $settings['is_showcase'] ) || empty( $settings['manual_content'] ) ) {
			return $content;
		}
		$current_lang = AuraShop_I18n::instance()->get_current_language();
		foreach ( $settings['manual_content'] as $rule ) {
			if ( ! empty( $rule['language'] ) && 'all' !== $rule['language'] && $current_lang !== $rule['language'] ) {
				continue;
			}
			if ( ! $this->rule_matches( $rule, $product ) ) {
				continue;
			}
			foreach ( array( 'eyebrow', 'title', 'excerpt' ) as $key ) {
				if ( isset( $rule[ $key ] ) && '' !== $rule[ $key ] ) {
					$content[ $key ] = $rule[ $key ];
				}
			}
		}
		return $content;
	}

	/** Match *, product ID/SKU/slug, or cat:slug / cat:ID. */
	private function rule_matches( $rule, $product ) {
		$refs = ! empty( $rule['product_ref'] ) ? $rule['product_ref'] : '*';
		$refs = preg_split( '/[,|\r\n]+/', (string) $refs );
		$sku = $product->get_sku();
		$slug = $product->get_slug();
		foreach ( $refs as $ref ) {
			$ref = trim( $ref );
			if ( '' === $ref ) {
				continue;
			}
			if ( '*' === $ref ) {
				return true;
			}
			if ( 0 === strpos( $ref, 'cat:' ) ) {
				$cat_ref = substr( $ref, 4 );
				if ( is_numeric( $cat_ref ) ) {
					$cat_ref = AuraShop_I18n::instance()->translate_term_id( absint( $cat_ref ), 'product_cat' );
				}
				$terms = get_the_terms( $product->get_id(), 'product_cat' );
				if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
					foreach ( $terms as $term ) {
						if ( ( is_numeric( $cat_ref ) && (int) $term->term_id === (int) $cat_ref ) || $term->slug === $cat_ref ) {
							return true;
						}
					}
				}
				continue;
			}
			if ( is_numeric( $ref ) && (int) $product->get_id() === (int) $ref ) {
				return true;
			}
			if ( ( $sku && 0 === strcasecmp( $sku, $ref ) ) || $slug === $ref ) {
				return true;
			}
			$translated = AuraShop_Showcase_Query::instance()->translate_product_id( absint( $ref ) );
			if ( $translated && (int) $product->get_id() === (int) $translated ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Render original product cards inside neutral grid/carousel item wrappers.
	 *
	 * @param WP_Query $query    Product query.
	 * @param array    $settings Normalized card settings.
	 * @return string
	 */
	public function render_cards( $query, $settings ) {
		if ( ! $query->have_posts() ) {
			return '<div class="as-showcase-empty" role="status"><span class="as-showcase-empty-gem" aria-hidden="true">◇</span><strong>' . esc_html( AuraShop_I18n::t( 'no_products_found' ) ) . '</strong><span>' . esc_html( AuraShop_I18n::t( 'no_products_hint' ) ) . '</span></div>';
		}
		$renderer = AuraShop_Card_Renderer::instance();
		ob_start();
		$index = 0;
		$visible_index = 0;
		while ( $query->have_posts() ) {
			$query->the_post();
			$product = wc_get_product( get_the_ID() );
			$index++;
			if ( ! $product || ! $product->is_visible() ) {
				continue;
			}
			?>
			<div class="as-showcase-slide" data-as-showcase-slide role="listitem" aria-posinset="<?php echo esc_attr( $visible_index + 1 ); ?>">
				<?php $renderer->render_single_card( $product, $settings, $index - 1 ); ?>
			</div>
			<?php
			$visible_index++;
		}
		wp_reset_postdata();
		if ( 0 === $visible_index ) {
			ob_end_clean();
			return '<div class="as-showcase-empty" role="status"><strong>' . esc_html( AuraShop_I18n::t( 'no_products_found' ) ) . '</strong></div>';
		}
		return ob_get_clean();
	}

	/**
	 * Determine which category should be pre-selected on initial render when "All Categories" tab is disabled.
	 *
	 * @param array $raw_settings Section or widget settings.
	 * @return int|string 0 for all categories, 'onsale' for virtual sale tab, or term ID.
	 */
	public function resolve_initial_category_override( $raw_settings ) {
		$show = ! isset( $raw_settings['show_category_nav'] ) || 'yes' === $raw_settings['show_category_nav'];
		if ( ! $show ) {
			return 0;
		}
		$action = isset( $raw_settings['category_nav_action'] ) && '' !== $raw_settings['category_nav_action']
			? (string) $raw_settings['category_nav_action']
			: 'ajax';
		if ( 'archive' === $action ) {
			return 0;
		}
		$show_all = array_key_exists( 'category_nav_show_all', $raw_settings )
			? ( 'yes' === $raw_settings['category_nav_show_all'] || '1' === (string) $raw_settings['category_nav_show_all'] || true === $raw_settings['category_nav_show_all'] )
			: false;
		if ( $show_all ) {
			return 0;
		}
		$items = AuraShop_Showcase_Query::instance()->get_category_nav_items( $raw_settings );
		if ( empty( $items[0]['term']->term_id ) ) {
			return 0;
		}
		$tid = $items[0]['term']->term_id;
		return ( 'onsale' === (string) $tid ) ? 'onsale' : absint( $tid );
	}

	/** Render smart hierarchical category tabs. */
	public function render_category_nav( $raw_settings ) {
		$show = ! isset( $raw_settings['show_category_nav'] ) || 'yes' === $raw_settings['show_category_nav'];
		if ( ! $show ) {
			return '';
		}
		$items = AuraShop_Showcase_Query::instance()->get_category_nav_items( $raw_settings );
		if ( empty( $items ) ) {
			return '';
		}
		$value = static function( $key, $default ) use ( $raw_settings ) {
			return isset( $raw_settings[ $key ] ) && '' !== $raw_settings[ $key ] ? $raw_settings[ $key ] : $default;
		};
		$flag = static function( $key, $default ) use ( $raw_settings ) {
			if ( ! array_key_exists( $key, $raw_settings ) ) {
				return $default;
			}
			return 'yes' === $raw_settings[ $key ] || '1' === (string) $raw_settings[ $key ] || true === $raw_settings[ $key ];
		};
		$style = sanitize_key( $value( 'category_nav_style', 'pills' ) );
		if ( ! in_array( $style, array( 'pills', 'cards', 'minimal' ), true ) ) {
			$style = 'pills';
		}
		$link_mode    = 'archive' === $value( 'category_nav_action', 'ajax' );
		$show_all     = $flag( 'category_nav_show_all', false );
		$show_count   = $flag( 'category_nav_show_count', true );
		$show_image   = $flag( 'category_nav_show_image', 'cards' === $style );
		$img_fallback = $flag( 'category_fallback_product_img', true );
		$cur_lang     = AuraShop_I18n::instance()->get_current_language();
		$cat_ver      = (string) get_option( 'aurashop_catalog_ver', '1' );
		$thumb_ckey   = 'as_cat_thumbs_' . md5( $cur_lang . '|' . $cat_ver );
		$thumb_cache  = ( $show_image && $img_fallback ) ? get_transient( $thumb_ckey ) : array();
		if ( ! is_array( $thumb_cache ) ) {
			$thumb_cache = array();
		}
		$thumb_dirty = false;
		$i18n        = AuraShop_I18n::instance();
		ob_start();
		?>
		<div class="as-showcase-categories-wrap" data-as-showcase-categories-wrap>
			<button type="button" class="as-btn-reset as-showcase-cat-scroll as-showcase-cat-prev" data-as-cat-prev aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'previous' ) ); ?>" disabled>
				<svg width="20" height="20" style="width:20px;height:20px;min-width:20px;min-height:20px;max-width:20px;max-height:20px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 12H5"/><path d="m11 6-6 6 6 6"/></svg>
			</button>
			<nav class="as-showcase-categories as-showcase-categories-<?php echo esc_attr( $style ); ?>" aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'categories' ) ); ?>" data-as-showcase-categories>
			<?php if ( $show_all ) : ?>
				<button type="button" class="as-btn-reset as-showcase-category is-active" data-as-showcase-category="0" aria-pressed="true">
					<span class="as-showcase-category-label"><?php echo esc_html( AuraShop_I18n::t( 'all_categories' ) ); ?></span>
				</button>
			<?php endif; ?>
			<?php foreach ( array_values( $items ) as $item_idx => $item ) :
				$term      = $item['term'];
				$depth     = (int) $item['depth'];
				$is_sale   = ! empty( $item['is_sale'] ) || ! empty( $term->is_sale_tab );
				$is_virt   = ( 'onsale' === (string) $term->term_id ) || ! empty( $term->is_sale_tab );
				$is_active = ( 0 === $item_idx && ! $show_all && ! $link_mode );
				if ( $is_virt ) {
					$shop_id = function_exists( 'wc_get_page_id' ) ? (int) wc_get_page_id( 'shop' ) : 0;
					if ( $shop_id > 0 && defined( 'ICL_SITEPRESS_VERSION' ) ) {
						$tr_shop = apply_filters( 'wpml_object_id', $shop_id, 'page', true, $cur_lang );
						if ( $tr_shop ) { $shop_id = (int) $tr_shop; }
					} elseif ( $shop_id > 0 && function_exists( 'pll_get_post' ) ) {
						$tr_shop = pll_get_post( $shop_id, $cur_lang );
						if ( $tr_shop ) { $shop_id = (int) $tr_shop; }
					}
					$link = $shop_id > 0 ? add_query_arg( 'on_sale', '1', get_permalink( $shop_id ) ) : add_query_arg( 'on_sale', '1', home_url( '/' ) );
					$thumb_id = 0;
					$image    = '';
				} else {
					$link = get_term_link( $term );
					if ( is_wp_error( $link ) ) {
						$link = '';
					}
					$thumb_id = (int) get_term_meta( $term->term_id, 'thumbnail_id', true );
					$image    = $thumb_id ? wp_get_attachment_image_url( $thumb_id, 'woocommerce_gallery_thumbnail' ) : '';
				}

				if ( '' === (string) $image && $show_image && $img_fallback ) {
					$tc_key = (string) $term->term_id;
					if ( isset( $thumb_cache[ $tc_key ] ) ) {
						$image = (string) $thumb_cache[ $tc_key ];
					} else {
						$cat_img_args = array(
							'post_type'      => 'product',
							'post_status'    => 'publish',
							'posts_per_page' => 1,
							'fields'         => 'ids',
							'no_found_rows'  => true,
							'meta_query'     => array( array( 'key' => '_thumbnail_id', 'compare' => 'EXISTS' ) ),
						);
						if ( $is_virt && function_exists( 'wc_get_product_ids_on_sale' ) ) {
							$sale_pids = array_values( array_filter( array_map( 'absint', (array) wc_get_product_ids_on_sale() ) ) );
							$cat_img_args['post__in'] = ! empty( $sale_pids ) ? array_slice( $sale_pids, 0, 40 ) : array( 0 );
						} else {
							$cat_img_args['tax_query'] = array(
								array(
									'taxonomy'         => 'product_cat',
									'field'            => 'term_id',
									'terms'            => array( (int) $term->term_id ),
									'include_children' => true,
								),
							);
						}
						if ( $cur_lang && function_exists( 'pll_languages_list' ) ) {
							$cat_img_args['lang'] = sanitize_key( $cur_lang );
						}
						$cat_prod_ids = get_posts( $cat_img_args );
						if ( ! empty( $cat_prod_ids ) ) {
							$p_thumb_id = (int) get_post_thumbnail_id( (int) $cat_prod_ids[0] );
							if ( $p_thumb_id > 0 ) {
								$image = (string) wp_get_attachment_image_url( $p_thumb_id, 'woocommerce_gallery_thumbnail' );
							}
						}
						$thumb_cache[ $tc_key ] = (string) $image;
						$thumb_dirty            = true;
					}
				}
				$classes = 'as-showcase-category' . ( $depth > 0 ? ' is-subcategory' : '' ) . ( $is_sale ? ' is-sale-tab' : '' ) . ( $is_active ? ' is-active' : '' );
				$inner = '';
				if ( $show_image ) {
					if ( $image ) {
						$inner .= '<span class="as-showcase-category-image"><img src="' . esc_url( $image ) . '" alt="" loading="lazy" width="44" height="44" decoding="async" draggable="false" /></span>';
					} else {
						$inner .= '<span class="as-showcase-category-image as-showcase-category-monogram" aria-hidden="true">' . ( $is_sale ? '%' : '◇' ) . '</span>';
					}
				} elseif ( $is_sale ) {
					$inner .= '<span class="as-showcase-sale-badge" aria-hidden="true">%</span>';
				}
				$inner .= '<span class="as-showcase-category-label">' . esc_html( $term->name ) . '</span>';
				if ( $show_count ) {
					$inner .= '<span class="as-showcase-category-count">' . esc_html( $i18n->format_number( $term->count ) ) . '</span>';
				}
				?>
				<?php if ( $link_mode ) : ?>
					<a class="<?php echo esc_attr( $classes ); ?>" href="<?php echo esc_url( $link ); ?>" draggable="false" style="--as-sc-cat-indent:<?php echo esc_attr( $depth * 4 ); ?>px">
						<?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</a>
				<?php else : ?>
					<button type="button" class="as-btn-reset <?php echo esc_attr( $classes ); ?>" data-as-showcase-category="<?php echo esc_attr( $term->term_id ); ?>" aria-pressed="<?php echo $is_active ? 'true' : 'false'; ?>" style="--as-sc-cat-indent:<?php echo esc_attr( $depth * 4 ); ?>px">
						<?php echo $inner; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
					</button>
				<?php endif; ?>
			<?php endforeach; ?>
			<?php
			if ( $thumb_dirty ) {
				set_transient( $thumb_ckey, $thumb_cache, 10 * MINUTE_IN_SECONDS );
			}
			?>
			</nav>
			<button type="button" class="as-btn-reset as-showcase-cat-scroll as-showcase-cat-next" data-as-cat-next aria-label="<?php echo esc_attr( AuraShop_I18n::t( 'next' ) ); ?>" disabled>
				<svg width="20" height="20" style="width:20px;height:20px;min-width:20px;min-height:20px;max-width:20px;max-height:20px;display:block;flex-shrink:0;" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.65" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14"/><path d="m13 6 6 6-6 6"/></svg>
			</button>
		</div>
		<?php
		return ob_get_clean();
	}

	/** Resolve the automatic content arrangement for each visual style. */
	public static function resolve_content_layout( $style, $requested ) {
		if ( 'auto' !== $requested ) {
			return in_array( $requested, array( 'below', 'overlay', 'split', 'minimal' ), true ) ? $requested : 'below';
		}
		$map = array(
			'aurum'             => 'below',
			'noir'              => 'below',
			'pearl'             => 'below',
			'editorial'         => 'split',
			'prism'             => 'below',
			'archive'           => 'below',
			'grocery_fresh'     => 'below',
			'restaurant_bistro' => 'below',
			'perfume_atelier'   => 'below',
		);
		return isset( $map[ $style ] ) ? $map[ $style ] : 'below';
	}
}
