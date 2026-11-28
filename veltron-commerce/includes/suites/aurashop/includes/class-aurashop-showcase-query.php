<?php
/**
 * Standalone product query, multilingual category navigation and smart related products.
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_Showcase_Query {

	/** @var AuraShop_Showcase_Query|null */
	private static $instance = null;

	/**
	 * Per-request memoized category navigation items.
	 *
	 * @var array<string, array>
	 */
	private $nav_items_cache = array();

	/** @return AuraShop_Showcase_Query */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_ajax_aurashop_showcase_filter', array( $this, 'handle_ajax_filter' ) );
		add_action( 'wp_ajax_nopriv_aurashop_showcase_filter', array( $this, 'handle_ajax_filter' ) );
		add_action( 'wp_ajax_aurashop_showcase_product_search', array( $this, 'handle_product_search' ) );
	}

	/**
	 * Sanitize the public query settings. No arbitrary WP_Query arguments are accepted.
	 *
	 * @param array $raw Raw settings.
	 * @return array
	 */
	public function normalize_settings( $raw = array() ) {
		$raw = is_array( $raw ) ? $raw : array();
		$yes = static function( $value, $default = false ) {
			if ( null === $value ) {
				return $default;
			}
			return ( true === $value || 'yes' === $value || '1' === (string) $value || 1 === $value );
		};

		$source = isset( $raw['query_source'] ) ? sanitize_key( $raw['query_source'] ) : 'custom';
		$allowed_sources = array( 'custom', 'manual', 'smart_related', 'related', 'upsells', 'cross_sells', 'current_product' );
		if ( ! in_array( $source, $allowed_sources, true ) ) {
			$source = 'custom';
		}

		$limit = isset( $raw['posts_per_page'] ) ? (int) $raw['posts_per_page'] : 12;
		if ( 0 === $limit ) {
			$limit = 12;
		} elseif ( $limit < 0 ) {
			$limit = -1;
		}

		$pool = isset( $raw['smart_pool_size'] ) ? (int) $raw['smart_pool_size'] : 250;
		if ( 0 === $pool ) {
			$pool = 250;
		} elseif ( $pool < 0 ) {
			$pool = -1;
		}

		$orderby = isset( $raw['orderby'] ) ? sanitize_key( $raw['orderby'] ) : 'date';
		$allowed_orderby = array( 'date', 'menu_order', 'popularity', 'rating', 'price', 'price-desc', 'rand', 'title', 'post__in', 'id' );
		if ( ! in_array( $orderby, $allowed_orderby, true ) ) {
			$orderby = 'date';
		}

		$stock = isset( $raw['stock_status'] ) ? sanitize_key( $raw['stock_status'] ) : 'woocommerce';
		if ( ! in_array( $stock, array( 'woocommerce', 'all', 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$stock = 'woocommerce';
		}

		$fallback = isset( $raw['smart_fallback'] ) ? sanitize_key( $raw['smart_fallback'] ) : 'latest';
		if ( ! in_array( $fallback, array( 'latest', 'bestselling', 'none' ), true ) ) {
			$fallback = 'latest';
		}

		$types = $this->clean_id_list( isset( $raw['product_types'] ) ? $raw['product_types'] : array(), false );
		if ( function_exists( 'wc_get_product_types' ) ) {
			$types = array_values( array_intersect( $types, array_keys( wc_get_product_types() ) ) );
		}

		return array(
			'query_source'          => $source,
			'selected_products'     => $this->clean_id_list( isset( $raw['selected_products'] ) ? $raw['selected_products'] : array() ),
			'selected_product_refs' => isset( $raw['selected_product_refs'] ) ? sanitize_textarea_field( $raw['selected_product_refs'] ) : '',
			'include_categories'    => $this->clean_id_list( isset( $raw['include_categories'] ) ? $raw['include_categories'] : array() ),
			'include_children'      => $yes( isset( $raw['include_children'] ) ? $raw['include_children'] : null, true ),
			'category_operator'     => isset( $raw['category_operator'] ) && 'AND' === $raw['category_operator'] ? 'AND' : 'IN',
			'exclude_categories'    => $this->clean_id_list( isset( $raw['exclude_categories'] ) ? $raw['exclude_categories'] : array() ),
			'include_tags'          => $this->clean_id_list( isset( $raw['include_tags'] ) ? $raw['include_tags'] : array() ),
			'exclude_tags'          => $this->clean_id_list( isset( $raw['exclude_tags'] ) ? $raw['exclude_tags'] : array() ),
			'exclude_products'      => $this->clean_id_list( isset( $raw['exclude_products'] ) ? $raw['exclude_products'] : array() ),
			'exclude_product_refs'  => isset( $raw['exclude_product_refs'] ) ? sanitize_textarea_field( $raw['exclude_product_refs'] ) : '',
			'only_onsale'           => $yes( isset( $raw['only_onsale'] ) ? $raw['only_onsale'] : null ),
			'only_featured'         => $yes( isset( $raw['only_featured'] ) ? $raw['only_featured'] : null ),
			'stock_status'          => $stock,
			'product_types'         => $types,
			'orderby'               => $orderby,
			'order'                 => isset( $raw['order'] ) && 'ASC' === strtoupper( (string) $raw['order'] ) ? 'ASC' : 'DESC',
			'posts_per_page'        => $limit,
			'offset'                => isset( $raw['offset'] ) ? max( 0, (int) $raw['offset'] ) : 0,
			'exclude_current'       => $yes( isset( $raw['exclude_current'] ) ? $raw['exclude_current'] : null, true ),
			'search'                => isset( $raw['search'] ) ? sanitize_text_field( $raw['search'] ) : '',
			'context_product_id'    => isset( $raw['context_product_id'] ) ? absint( $raw['context_product_id'] ) : 0,
			'smart_pool_size'       => $pool,
			'smart_fallback'        => $fallback,
			'smart_weight_category' => isset( $raw['smart_weight_category'] ) ? max( 0, (float) $raw['smart_weight_category'] ) : 14,
			'smart_weight_tag'      => isset( $raw['smart_weight_tag'] ) ? max( 0, (float) $raw['smart_weight_tag'] ) : 5,
			'smart_weight_brand'    => isset( $raw['smart_weight_brand'] ) ? max( 0, (float) $raw['smart_weight_brand'] ) : 12,
			'smart_weight_attribute'=> isset( $raw['smart_weight_attribute'] ) ? max( 0, (float) $raw['smart_weight_attribute'] ) : 4,
			'smart_weight_price'    => isset( $raw['smart_weight_price'] ) ? max( 0, (float) $raw['smart_weight_price'] ) : 5,
			'smart_in_stock_boost'  => $yes( isset( $raw['smart_in_stock_boost'] ) ? $raw['smart_in_stock_boost'] : null, true ),
			'category_nav_source'      => isset( $raw['category_nav_source'] ) ? sanitize_key( $raw['category_nav_source'] ) : 'auto',
			'category_nav_orderby'     => isset( $raw['category_nav_orderby'] ) && in_array( $raw['category_nav_orderby'], array( 'smart_user_pick', 'menu_order', 'popular_first', 'name' ), true ) ? $raw['category_nav_orderby'] : 'menu_order',
			'category_nav_children'    => $yes( isset( $raw['category_nav_children'] ) ? $raw['category_nav_children'] : null, true ),
			'category_nav_depth'       => isset( $raw['category_nav_depth'] ) ? max( 0, (int) $raw['category_nav_depth'] ) : 1,
			'category_nav_hide_empty'  => $yes( isset( $raw['category_nav_hide_empty'] ) ? $raw['category_nav_hide_empty'] : null, true ),
			'category_nav_max'          => isset( $raw['category_nav_max'] ) ? max( 0, (int) $raw['category_nav_max'] ) : 0,
			'category_nav_inject_sale'  => $yes( isset( $raw['category_nav_inject_sale'] ) ? $raw['category_nav_inject_sale'] : null, false ),
			'category_nav_watches_first'=> $yes( isset( $raw['category_nav_watches_first'] ) ? $raw['category_nav_watches_first'] : null, true ),
			'bestseller_fallback'       => isset( $raw['bestseller_fallback'] ) && in_array( $raw['bestseller_fallback'], array( 'featured_then_latest', 'rating_then_latest', 'none' ), true ) ? $raw['bestseller_fallback'] : 'featured_then_latest',
			'enforce_active_lang'       => $yes( isset( $raw['enforce_active_lang'] ) ? $raw['enforce_active_lang'] : null, true ),
		);
	}

	/**
	 * Clean a list of numeric IDs or slugs.
	 *
	 * @param mixed $value Input.
	 * @param bool  $numeric Return integers.
	 * @return array
	 */
	private function clean_id_list( $value, $numeric = true ) {
		if ( is_string( $value ) ) {
			$value = preg_split( '/[\s,]+/', $value );
		}
		if ( ! is_array( $value ) ) {
			return array();
		}
		$out = array();
		foreach ( $value as $item ) {
			if ( is_array( $item ) && isset( $item['id'] ) ) {
				$item = $item['id'];
			}
			$item = $numeric ? absint( $item ) : sanitize_key( $item );
			if ( $item ) {
				$out[] = $item;
			}
		}
		return array_values( array_unique( $out, $numeric ? SORT_NUMERIC : SORT_STRING ) );
	}

	/** @return int Current singular product ID, including Elementor product preview context. */
	public function detect_current_product_id() {
		$id = function_exists( 'get_queried_object_id' ) ? (int) get_queried_object_id() : 0;
		if ( $id > 0 && 'product' === get_post_type( $id ) ) {
			return $this->translate_product_id( $id );
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			global $post;
			if ( $post instanceof WP_Post && 'product' === $post->post_type ) {
				return $this->translate_product_id( $post->ID );
			}
		}
		return 0;
	}

	/** @return int Translate a product ID to the active WPML/Polylang language. */
	public function translate_product_id( $product_id ) {
		$product_id = absint( $product_id );
		if ( ! $product_id ) {
			return 0;
		}
		$lang = AuraShop_I18n::instance()->get_current_language();
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			$translated = apply_filters( 'wpml_object_id', $product_id, 'product', true, $lang );
			if ( $translated ) {
				return (int) $translated;
			}
		}
		if ( function_exists( 'pll_get_post' ) ) {
			$translated = pll_get_post( $product_id, $lang );
			if ( $translated ) {
				return (int) $translated;
			}
		}
		return $product_id;
	}

	/**
	 * Resolve IDs plus comma/newline separated IDs, SKUs and slugs.
	 *
	 * @param array  $ids  IDs.
	 * @param string $refs Additional references.
	 * @return int[]
	 */
	private function resolve_product_ids( $ids = array(), $refs = '' ) {
		$ids = $this->clean_id_list( $ids );
		$refs = preg_split( '/[\r\n,]+/', (string) $refs );
		foreach ( $refs as $ref ) {
			$ref = trim( $ref );
			if ( '' === $ref ) {
				continue;
			}
			$id = 0;
			if ( is_numeric( $ref ) ) {
				$id = absint( $ref );
			} elseif ( function_exists( 'wc_get_product_id_by_sku' ) ) {
				$id = (int) wc_get_product_id_by_sku( $ref );
			}
			if ( ! $id ) {
				$product_post = get_page_by_path( sanitize_title( $ref ), OBJECT, 'product' );
				if ( $product_post instanceof WP_Post ) {
					$id = (int) $product_post->ID;
				}
			}
			if ( $id && 'product' === get_post_type( $id ) ) {
				$ids[] = $id;
			}
		}
		$ids = array_map( array( $this, 'translate_product_id' ), array_unique( array_map( 'absint', $ids ) ) );
		return array_values( array_filter( array_unique( $ids ) ) );
	}

	/**
	 * Build and run a standalone WooCommerce product query.
	 *
	 * @param array $settings           Raw or normalized settings.
	 * @param int   $category_override  Optional category selected by AJAX tabs.
	 * @return WP_Query
	 */
	public function query( $settings = array(), $category_override = 0 ) {
		$s = $this->normalize_settings( $settings );
		if ( 'onsale' === $category_override ) {
			$s['only_onsale']  = true;
			$category_override = 0;
		} else {
			$category_override = absint( $category_override );
		}
		$current_id = $s['context_product_id'] ? $this->translate_product_id( $s['context_product_id'] ) : $this->detect_current_product_id();
		$fixed_ids  = null;
		$force_in_order = false;

		if ( 'manual' === $s['query_source'] ) {
			$fixed_ids = $this->resolve_product_ids( $s['selected_products'], $s['selected_product_refs'] );
			$force_in_order = 'post__in' === $s['orderby'];
		} elseif ( 'current_product' === $s['query_source'] ) {
			$fixed_ids = $current_id ? array( $current_id ) : array();
			$force_in_order = true;
		} elseif ( in_array( $s['query_source'], array( 'smart_related', 'related', 'upsells', 'cross_sells' ), true ) ) {
			$fixed_ids = $this->get_product_source_ids( $s, $current_id );
			$fixed_ids = array_values( array_filter( array_map( array( $this, 'translate_product_id' ), $fixed_ids ) ) );
			$force_in_order = true;
		}

		$limit = (int) $s['posts_per_page'];
		$args = array(
			'post_type'              => 'product',
			'post_status'            => 'publish',
			'posts_per_page'         => $limit,
			'paged'                  => 1,
			'ignore_sticky_posts'    => true,
			'suppress_filters'       => false,
			'no_found_rows'          => true,
			'update_post_meta_cache' => true,
			'update_post_term_cache' => true,
			'tax_query'              => array(),
			'meta_query'             => array(),
		);
		if ( $s['offset'] > 0 && $limit > 0 ) {
			$args['offset'] = $s['offset'];
		}
		if ( '' !== $s['search'] ) {
			$args['s'] = $s['search'];
		}
		$lang = AuraShop_I18n::instance()->get_current_language();
		if ( $lang && function_exists( 'pll_languages_list' ) ) {
			$args['lang'] = sanitize_key( $lang );
		}

		$ordering = AuraShop_Query_Engine::instance()->resolve_ordering_args( $s['orderby'] );
		if ( 'id' === $s['orderby'] ) {
			$ordering = array( 'orderby' => 'ID', 'order' => $s['order'], 'meta_key' => '' );
		} elseif ( 'post__in' === $s['orderby'] ) {
			$ordering = array( 'orderby' => 'post__in', 'order' => $s['order'], 'meta_key' => '' );
		} else {
			$ordering['order'] = $s['order'];
			if ( 'price-desc' === $s['orderby'] ) {
				$ordering['order'] = 'DESC';
			} elseif ( 'price' === $s['orderby'] ) {
				$ordering['order'] = 'ASC';
			} elseif ( in_array( $s['orderby'], array( 'title', 'menu_order' ), true ) && ! isset( $settings['order'] ) ) {
				$ordering['order'] = 'ASC';
			}
		}
		$args['orderby'] = $ordering['orderby'];
		$args['order']   = $ordering['order'];
		if ( ! empty( $ordering['meta_key'] ) ) {
			$args['meta_key'] = $ordering['meta_key'];
		}

		if ( null !== $fixed_ids ) {
			if ( empty( $fixed_ids ) && 'none' !== $s['smart_fallback'] && 'manual' !== $s['query_source'] && 'current_product' !== $s['query_source'] ) {
				$fixed_ids = null; // Use the normal catalog query as a graceful fallback.
				if ( 'bestselling' === $s['smart_fallback'] ) {
					$args['orderby']  = 'meta_value_num ID';
					$args['order']    = 'DESC';
					$args['meta_key'] = 'total_sales';
				} else {
					$args['orderby'] = 'date ID';
					$args['order']   = 'DESC';
					unset( $args['meta_key'] );
				}
			} else {
				$args['post__in'] = ! empty( $fixed_ids ) ? array_map( 'absint', $fixed_ids ) : array( 0 );
				if ( $force_in_order ) {
					$args['orderby'] = 'post__in';
					unset( $args['meta_key'] );
				}
			}
		}

		$raw_include = $category_override > 0 ? array( absint( $category_override ) ) : $s['include_categories'];
		$include_categories = array();
		foreach ( $raw_include as $term_id ) {
			$include_categories[] = AuraShop_I18n::instance()->translate_term_id( $term_id, 'product_cat' );
		}
		$include_categories = array_values( array_filter( array_unique( $include_categories ) ) );
		if ( ! empty( $include_categories ) ) {
			$args['tax_query'][] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => $include_categories,
				'operator'         => $s['category_operator'],
				'include_children' => (bool) $s['include_children'],
			);
		}

		$exclude_categories = array();
		foreach ( $s['exclude_categories'] as $term_id ) {
			$exclude_categories[] = AuraShop_I18n::instance()->translate_term_id( $term_id, 'product_cat' );
		}
		if ( ! empty( $exclude_categories ) ) {
			$args['tax_query'][] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'term_id',
				'terms'            => array_filter( $exclude_categories ),
				'operator'         => 'NOT IN',
				'include_children' => true,
			);
		}

		$include_tags = array();
		foreach ( $s['include_tags'] as $term_id ) {
			$include_tags[] = AuraShop_I18n::instance()->translate_term_id( $term_id, 'product_tag' );
		}
		$exclude_tags = array();
		foreach ( $s['exclude_tags'] as $term_id ) {
			$exclude_tags[] = AuraShop_I18n::instance()->translate_term_id( $term_id, 'product_tag' );
		}
		if ( ! empty( $include_tags ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'term_id',
				'terms'    => array_filter( $include_tags ),
				'operator' => 'IN',
			);
		}
		if ( ! empty( $exclude_tags ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'term_id',
				'terms'    => array_filter( $exclude_tags ),
				'operator' => 'NOT IN',
			);
		}
		if ( ! empty( $s['product_types'] ) ) {
			$args['tax_query'][] = array(
				'taxonomy' => 'product_type',
				'field'    => 'slug',
				'terms'    => $s['product_types'],
				'operator' => 'IN',
			);
		}

		if ( $s['only_featured'] && function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			$visibility = wc_get_product_visibility_term_ids();
			if ( ! empty( $visibility['featured'] ) ) {
				$args['tax_query'][] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array( (int) $visibility['featured'] ),
					'operator' => 'IN',
				);
			}
		}
		if ( 'woocommerce' === $s['stock_status'] && 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) && function_exists( 'wc_get_product_visibility_term_ids' ) ) {
			$visibility = wc_get_product_visibility_term_ids();
			if ( ! empty( $visibility['outofstock'] ) ) {
				$args['tax_query'][] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array( (int) $visibility['outofstock'] ),
					'operator' => 'NOT IN',
				);
			}
		} elseif ( 'all' !== $s['stock_status'] && 'woocommerce' !== $s['stock_status'] ) {
			$args['meta_query'][] = array(
				'key'     => '_stock_status',
				'value'   => $s['stock_status'],
				'compare' => '=',
			);
		}

		if ( $s['only_onsale'] && function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$sale_ids = array_map( 'absint', (array) wc_get_product_ids_on_sale() );
			if ( isset( $args['post__in'] ) ) {
				$args['post__in'] = array_values( array_intersect( $args['post__in'], $sale_ids ) );
			} else {
				$args['post__in'] = $sale_ids;
			}
			if ( empty( $args['post__in'] ) ) {
				$args['post__in'] = array( 0 );
			}
		}

		$exclude = $this->resolve_product_ids( $s['exclude_products'], $s['exclude_product_refs'] );
		if ( $s['exclude_current'] && $current_id && 'current_product' !== $s['query_source'] ) {
			$exclude[] = $current_id;
		}
		if ( ! empty( $exclude ) ) {
			$args['post__not_in'] = array_values( array_unique( $exclude ) );
		}

		if ( count( $args['tax_query'] ) > 1 ) {
			$args['tax_query']['relation'] = 'AND';
		}
		if ( count( $args['meta_query'] ) > 1 ) {
			$args['meta_query']['relation'] = 'AND';
		}

		$args = apply_filters( 'aurashop_showcase_query_args', $args, $s, $category_override );
		$q    = new WP_Query( $args );

		// Smart Bestseller fallback: if `total_sales` meta returns fewer products than requested
		// (common on newly launched languages/stores where some items have 0 or missing `total_sales`),
		// keep genuine top-sellers first and top up remaining slots without breaking language/category filters.
		if ( 'popularity' === $s['orderby'] && null === $fixed_ids && 'none' !== $s['bestseller_fallback'] && ( $limit < 0 || $q->post_count < $limit ) ) {
			$existing_ids = array();
			if ( ! empty( $q->posts ) ) {
				foreach ( $q->posts as $p ) {
					$existing_ids[] = $p instanceof WP_Post ? (int) $p->ID : (int) $p;
				}
			}
			$needed = $limit > 0 ? max( 0, $limit - count( $existing_ids ) ) : 24;
			if ( $needed > 0 ) {
				$fill_ids = array();
				$base_fb  = $args;
				unset( $base_fb['meta_key'] );
				$base_fb['fields']         = 'ids';
				$base_fb['posts_per_page'] = $needed;
				$base_fb['post__not_in']   = array_values( array_unique( array_merge( isset( $args['post__not_in'] ) ? (array) $args['post__not_in'] : array(), $existing_ids ) ) );

				if ( 'featured_then_latest' === $s['bestseller_fallback'] && function_exists( 'wc_get_product_visibility_term_ids' ) ) {
					$vis = wc_get_product_visibility_term_ids();
					if ( ! empty( $vis['featured'] ) ) {
						$feat_fb               = $base_fb;
						$feat_fb['orderby']    = 'date ID';
						$feat_fb['order']      = 'DESC';
						$feat_fb['tax_query'][] = array(
							'taxonomy' => 'product_visibility',
							'field'    => 'term_taxonomy_id',
							'terms'    => array( (int) $vis['featured'] ),
							'operator' => 'IN',
						);
						if ( count( $feat_fb['tax_query'] ) > 1 ) {
							$feat_fb['tax_query']['relation'] = 'AND';
						}
						$fq       = new WP_Query( $feat_fb );
						$fill_ids = array_map( 'absint', (array) $fq->posts );
					}
				} elseif ( 'rating_then_latest' === $s['bestseller_fallback'] ) {
					$rat_fb             = $base_fb;
					$rat_fb['orderby']  = 'meta_value_num ID';
					$rat_fb['order']    = 'DESC';
					$rat_fb['meta_key'] = '_wc_average_rating';
					$rq                 = new WP_Query( $rat_fb );
					$fill_ids           = array_map( 'absint', (array) $rq->posts );
				}

				$still_needed = $needed - count( $fill_ids );
				if ( $still_needed > 0 ) {
					$latest_fb                   = $base_fb;
					$latest_fb['posts_per_page'] = $still_needed;
					$latest_fb['orderby']        = 'date ID';
					$latest_fb['order']          = 'DESC';
					$latest_fb['post__not_in']   = array_values( array_unique( array_merge( $base_fb['post__not_in'], $fill_ids ) ) );
					$lq                          = new WP_Query( $latest_fb );
					$fill_ids                    = array_merge( $fill_ids, array_map( 'absint', (array) $lq->posts ) );
				}

				$combined = array_values( array_unique( array_filter( array_merge( $existing_ids, $fill_ids ) ) ) );
				if ( count( $combined ) > count( $existing_ids ) ) {
					$final_args = array(
						'post_type'           => 'product',
						'post_status'         => 'publish',
						'post__in'            => $combined,
						'orderby'             => 'post__in',
						'posts_per_page'      => count( $combined ),
						'ignore_sticky_posts' => true,
						'suppress_filters'    => false,
						'no_found_rows'       => true,
					);
					if ( ! empty( $args['lang'] ) ) {
						$final_args['lang'] = $args['lang'];
					}
					return new WP_Query( $final_args );
				}
			}
		}

		return $q;
	}

	/** @return int[] IDs for the selected current-product source. */
	private function get_product_source_ids( $s, $product_id ) {
		if ( ! $product_id ) {
			return array();
		}
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array();
		}
		$limit = (int) $s['posts_per_page'];
		$fetch_limit = $limit > 0 ? max( $limit, 24 ) : ( $s['smart_pool_size'] > 0 ? $s['smart_pool_size'] : 250 );

		switch ( $s['query_source'] ) {
			case 'upsells':
				return array_map( 'absint', $product->get_upsell_ids() );
			case 'cross_sells':
				return array_map( 'absint', $product->get_cross_sell_ids() );
			case 'related':
				return function_exists( 'wc_get_related_products' ) ? array_map( 'absint', wc_get_related_products( $product_id, $fetch_limit ) ) : array();
			case 'smart_related':
				return $this->get_smart_related_ids( $product_id, $s );
		}
		return array();
	}

	/**
	 * Score related products by taxonomy, attributes, price proximity and stock.
	 *
	 * @param int   $product_id Current product.
	 * @param array $settings   Normalized settings.
	 * @return int[]
	 */
	public function get_smart_related_ids( $product_id, $settings = array() ) {
		$s = $this->normalize_settings( $settings );
		$product_id = $this->translate_product_id( $product_id );
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return array();
		}

		$cache_key = 'as_sc_rel_' . md5( wp_json_encode( array( $product_id, $s, AuraShop_I18n::instance()->get_current_language(), get_option( 'aurashop_catalog_ver', '1' ) ) ) );
		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return array_map( 'absint', $cached );
		}

		$taxonomies = array( 'product_cat', 'product_tag' );
		$brand_tax = AuraShop_WoodMart_Bridge::instance()->get_brand_taxonomy();
		if ( $brand_tax && taxonomy_exists( $brand_tax ) ) {
			$taxonomies[] = $brand_tax;
		}

		$tax_query = array( 'relation' => 'OR' );
		$reference_terms = array();
		foreach ( $taxonomies as $taxonomy ) {
			$terms = get_the_terms( $product_id, $taxonomy );
			if ( is_wp_error( $terms ) || empty( $terms ) ) {
				$reference_terms[ $taxonomy ] = array();
				continue;
			}
			$reference_terms[ $taxonomy ] = wp_list_pluck( $terms, 'term_id' );
			$tax_query[] = array(
				'taxonomy' => $taxonomy,
				'field'    => 'term_id',
				'terms'    => array_map( 'absint', $reference_terms[ $taxonomy ] ),
				'operator' => 'IN',
			);
		}

		$ids = array();
		if ( count( $tax_query ) > 1 ) {
			$args = array(
				'post_type'           => 'product',
				'post_status'         => 'publish',
				'fields'              => 'ids',
				'posts_per_page'      => (int) $s['smart_pool_size'],
				'post__not_in'        => array( $product_id ),
				'no_found_rows'       => true,
				'suppress_filters'    => false,
				'orderby'             => 'date',
				'order'               => 'DESC',
				'tax_query'           => $tax_query,
				'update_post_meta_cache' => true,
				'update_post_term_cache' => true,
			);
			$lang = AuraShop_I18n::instance()->get_current_language();
			if ( $lang && function_exists( 'pll_languages_list' ) ) {
				$args['lang'] = sanitize_key( $lang );
			}
			$query = new WP_Query( $args );
			$ids = array_map( 'absint', $query->posts );
		}

		if ( empty( $ids ) && function_exists( 'wc_get_related_products' ) ) {
			$ids = array_map( 'absint', wc_get_related_products( $product_id, $s['smart_pool_size'] > 0 ? $s['smart_pool_size'] : 250 ) );
		}

		$attribute_maps = array();
		$current_attributes = $product->get_attributes();
		foreach ( $current_attributes as $attribute ) {
			if ( ! $attribute->is_taxonomy() ) {
				continue;
			}
			$taxonomy = $attribute->get_name();
			$terms = get_the_terms( $product_id, $taxonomy );
			if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
				$attribute_maps[ $taxonomy ] = wp_list_pluck( $terms, 'slug' );
			}
		}

		$current_price = (float) $product->get_price();
		$upsells = array_map( 'absint', $product->get_upsell_ids() );
		$scored = array();
		foreach ( array_unique( $ids ) as $candidate_id ) {
			$candidate = wc_get_product( $candidate_id );
			if ( ! $candidate || ! $candidate->is_visible() ) {
				continue;
			}
			$score = 0.0;
			foreach ( $reference_terms as $taxonomy => $reference_ids ) {
				if ( empty( $reference_ids ) ) {
					continue;
				}
				$candidate_terms = get_the_terms( $candidate_id, $taxonomy );
				if ( is_wp_error( $candidate_terms ) || empty( $candidate_terms ) ) {
					continue;
				}
				$candidate_ids = wp_list_pluck( $candidate_terms, 'term_id' );
				$shared = array_intersect( $reference_ids, $candidate_ids );
				if ( empty( $shared ) ) {
					continue;
				}
				if ( 'product_cat' === $taxonomy ) {
					foreach ( $candidate_terms as $term ) {
						if ( in_array( $term->term_id, $shared, true ) ) {
							$score += (float) $s['smart_weight_category'] * ( $term->parent ? 1.15 : 0.8 );
						}
					}
				} elseif ( 'product_tag' === $taxonomy ) {
					$score += count( $shared ) * (float) $s['smart_weight_tag'];
				} else {
					$score += count( $shared ) * (float) $s['smart_weight_brand'];
				}
			}

			foreach ( $attribute_maps as $taxonomy => $reference_slugs ) {
				$candidate_terms = get_the_terms( $candidate_id, $taxonomy );
				if ( is_wp_error( $candidate_terms ) || empty( $candidate_terms ) ) {
					continue;
				}
				$shared = array_intersect( $reference_slugs, wp_list_pluck( $candidate_terms, 'slug' ) );
				$score += min( 5, count( $shared ) ) * (float) $s['smart_weight_attribute'];
			}

			$candidate_price = (float) $candidate->get_price();
			if ( $current_price > 0 && $candidate_price > 0 && $s['smart_weight_price'] > 0 ) {
				$distance = abs( $current_price - $candidate_price ) / $current_price;
				$score += max( 0, 1 - min( 1, $distance ) ) * (float) $s['smart_weight_price'];
			}
			if ( in_array( $candidate_id, $upsells, true ) ) {
				$score += 18;
			}
			if ( $s['smart_in_stock_boost'] && $candidate->is_in_stock() ) {
				$score += 2;
			}
			$score += min( 2, (float) $candidate->get_average_rating() * 0.2 );
			$scored[] = array( 'id' => $candidate_id, 'score' => $score );
		}

		usort( $scored, static function( $a, $b ) {
			if ( $a['score'] === $b['score'] ) {
				return $b['id'] - $a['id'];
			}
			return ( $a['score'] < $b['score'] ) ? 1 : -1;
		} );
		$result = array_map( static function( $row ) { return (int) $row['id']; }, $scored );
		if ( $s['posts_per_page'] > 0 ) {
			$result = array_slice( $result, 0, $s['posts_per_page'] );
		}
		set_transient( $cache_key, $result, 10 * MINUTE_IN_SECONDS );
		return $result;
	}

	/**
	 * Detect whether a category term represents Sale / Discounted offers in any site language.
	 *
	 * @param WP_Term $term         Category term.
	 * @param int     $sale_root_tr Translated ID of the canonical 'sale' slug if any.
	 * @return bool
	 */
	public static function is_sale_category_term( $term, $sale_root_tr = 0 ) {
		if ( ! $term instanceof WP_Term ) {
			return false;
		}
		if ( $sale_root_tr > 0 && (int) $term->term_id === (int) $sale_root_tr ) {
			return true;
		}
		$slug = strtolower( (string) $term->slug );
		$name = strtolower( trim( (string) $term->name ) );
		$exact_tokens = array(
			'sale', 'sales', 'on-sale', 'onsale', 'angebote', 'angebot', 'rabatt', 'rabatte',
			'soldes', 'solde', 'promotions', 'promo', 'offers', 'offer', 'outlet', 'discount',
			'takhfif', 'haraj', 'تخفیف', 'تخفیف‌ها', 'حراج', 'تخفيضات', 'عروض', 'offerte', 'ofertas', 'indirim',
		);
		if ( in_array( $slug, $exact_tokens, true ) || in_array( $name, $exact_tokens, true ) ) {
			return true;
		}
		if ( 0 === strpos( $slug, 'sale-' ) || 0 === strpos( $slug, 'soldes-' ) || 0 === strpos( $slug, 'angebote-' ) ) {
			return true;
		}
		return false;
	}

	/**
	 * Localized label for the automatic virtual Sale tab when no explicit Sale category exists.
	 *
	 * @param string $lang Active 2-letter language code.
	 * @return string
	 */
	public static function get_sale_tab_label( $lang ) {
		$lang = strtolower( substr( (string) $lang, 0, 2 ) );
		$map  = array(
			'de' => 'Sale',
			'en' => 'Sale',
			'fr' => 'Soldes',
			'fa' => 'تخفیف‌ها',
			'ar' => 'تخفيضات',
			'it' => 'Offerte',
			'es' => 'Ofertas',
			'nl' => 'Sale',
			'tr' => 'İndirim',
			'pt' => 'Promoções',
			'pl' => 'Wyprzedaż',
		);
		return isset( $map[ $lang ] ) ? $map[ $lang ] : 'Sale';
	}

	/**
	 * Compute and cache per-category user popularity score (total_sales + item count) in one SQL query.
	 *
	 * @param int[]  $term_ids Candidate category IDs.
	 * @param string $lang     Active language code.
	 * @return array<int, float> Map of term_id => score.
	 */
	private function get_category_popularity_scores( array $term_ids, $lang ) {
		global $wpdb;
		$term_ids = array_values( array_unique( array_filter( array_map( 'absint', $term_ids ) ) ) );
		if ( empty( $term_ids ) ) {
			return array();
		}
		$cat_ver   = (string) get_option( 'aurashop_catalog_ver', '1' );
		$cache_key = 'as_cat_pop_' . md5( $lang . '|' . $cat_ver . '|' . implode( ',', $term_ids ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$placeholders = implode( ',', array_fill( 0, count( $term_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql  = $wpdb->prepare(
			"SELECT tt.term_id,
			        COUNT(DISTINCT p.ID) AS prod_cnt,
			        COALESCE(SUM(CAST(pm.meta_value AS UNSIGNED)), 0) AS total_sales
			 FROM {$wpdb->term_taxonomy} tt
			 INNER JOIN {$wpdb->term_relationships} tr ON tr.term_taxonomy_id = tt.term_taxonomy_id
			 INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type = 'product' AND p.post_status = 'publish'
			 LEFT JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = 'total_sales'
			 WHERE tt.taxonomy = 'product_cat' AND tt.term_id IN ($placeholders)
			 GROUP BY tt.term_id",
			$term_ids
		);
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$rows   = $wpdb->get_results( $sql );
		$scores = array();
		if ( is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$tid            = (int) $row->term_id;
				$scores[ $tid ] = ( (float) $row->total_sales * 5.0 ) + ( (float) $row->prod_cnt * 2.0 );
			}
		}
		set_transient( $cache_key, $scores, 10 * MINUTE_IN_SECONDS );
		return $scores;
	}

	/**
	 * Detect whether a category term represents Watches or a Watch subcategory across languages.
	 *
	 * @param WP_Term|object      $term         Category term.
	 * @param array<int, WP_Term> $term_map     Optional term_id => WP_Term lookup to avoid extra DB queries.
	 * @param bool                $check_parent Whether to inherit watch priority from the direct parent term.
	 * @return int 3 = primary Watches category, 2 = explicit Watch subcategory, 1 = child of a Watches category, 0 = other.
	 */
	public static function get_watch_category_priority( $term, array $term_map = array(), $check_parent = true ) {
		if ( ! is_object( $term ) || empty( $term->name ) ) {
			return 0;
		}
		$slug = function_exists( 'mb_strtolower' ) ? mb_strtolower( (string) ( $term->slug ?? '' ), 'UTF-8' ) : strtolower( (string) ( $term->slug ?? '' ) );
		$name = function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( (string) $term->name ), 'UTF-8' ) : strtolower( trim( (string) $term->name ) );
		$base_slug = preg_replace( '/-(?:de|fr|en|fa|ar|it|es|nl|tr|pt|pl|\d+)$/', '', $slug );
		$combined  = $slug . ' ' . $name;

		// Exclude watch accessories / straps / storage boxes unless the term literally says armbanduhr(en).
		if ( preg_match( '/(?:armb[aä]nd(?:er)?|strap|bracelets?-de-montre|watch-?band|uhrenbox|uhrenetui|etui|batterie|ersatz|repair)/iu', $combined )
			&& ! preg_match( '/armbanduhr/iu', $combined ) ) {
			return 0;
		}

		$primary_tokens = array(
			'uhren', 'uhr', 'montres', 'montre', 'watches', 'watch', 'wristwatch', 'wristwatches',
			'timepieces', 'ساعت', 'ساعت-مچی', 'ساعت‌های-مچی', 'ساعت‌ها', 'ساعات',
			'saat', 'saatler', 'relojes', 'orologi', 'horloges', 'relogios', 'zegarki',
		);
		if ( in_array( $slug, $primary_tokens, true ) || in_array( $base_slug, $primary_tokens, true ) || in_array( $name, $primary_tokens, true ) ) {
			return 3;
		}

		$sub_tokens = array(
			'armbanduhren', 'armbanduhr', 'damenuhren', 'damenuhr', 'herrenuhren', 'herrenuhr',
			'unisex-uhren', 'luxusuhren', 'chronographen', 'chronograph', 'smartwatches', 'smartwatch',
			'automatikuhren', 'quarzuhren', 'holzuhren', 'montres-femmes', 'montres-femme',
			'montres-hommes', 'montres-homme', 'montres-unisexe', 'montres-bois',
			'womens-watches', 'mens-watches', 'unisex-watches', 'luxury-watches',
			'ساعت-زنانه', 'ساعت-مردانه', 'ساعت-ست', 'ساعت-چوبی', 'ساعت-اسپرت',
		);
		if ( in_array( $slug, $sub_tokens, true ) || in_array( $base_slug, $sub_tokens, true ) || in_array( $name, $sub_tokens, true ) ) {
			return 2;
		}
		if ( preg_match( '/(?:^|[\s\-_\/])(armbanduhr(?:en)?|damenuhr(?:en)?|herrenuhr(?:en)?|uhren|montres?|watch(?:es)?|ساعت|ساعات|saat(?:ler)?|relojes|orologi|horloges)(?:$|[\s\-_\/])/iu', $combined ) ) {
			return 2;
		}

		$parent_id = isset( $term->parent ) ? (int) $term->parent : 0;
		if ( $check_parent && $parent_id > 0 ) {
			$parent_term = isset( $term_map[ $parent_id ] ) ? $term_map[ $parent_id ] : get_term( $parent_id, 'product_cat' );
			if ( $parent_term instanceof WP_Term && self::get_watch_category_priority( $parent_term, $term_map, false ) >= 2 ) {
				return 1;
			}
		}

		return 0;
	}

	/**
	 * Build hierarchical, translated, user-centric category navigation items.
	 *
	 * @param array $settings Raw or normalized settings.
	 * @return array<int,array{term:WP_Term|object,depth:int,is_sale?:bool,watch_prio?:int}>
	 */
	public function get_category_nav_items( $settings = array() ) {
		$s = $this->normalize_settings( $settings );
		$cur_lang = AuraShop_I18n::instance()->get_current_language();
		$ctx_cat  = ( 'current' === $s['category_nav_source'] && is_product_category() ) ? (int) get_queried_object_id() : 0;
		$memo_key = md5( wp_json_encode( $s ) . '|' . $cur_lang . '|' . $ctx_cat );
		if ( isset( $this->nav_items_cache[ $memo_key ] ) ) {
			return $this->nav_items_cache[ $memo_key ];
		}

		$mode = $s['category_nav_source'];
		$selected = array();
		foreach ( $s['include_categories'] as $term_id ) {
			$translated = AuraShop_I18n::instance()->translate_term_id( $term_id, 'product_cat' );
			if ( $translated ) {
				$selected[] = $translated;
			}
		}

		$items        = array();
		$seen         = array();
		$max          = (int) $s['category_nav_max'];
		$depth_limit  = $s['category_nav_children'] ? (int) $s['category_nav_depth'] : 0;
		$watches_1st  = ! empty( $s['category_nav_watches_first'] );
		$def_cat_id   = (int) get_option( 'default_product_cat', 0 );
		$def_cat_tr   = $def_cat_id > 0 ? AuraShop_I18n::instance()->translate_term_id( $def_cat_id, 'product_cat' ) : 0;
		$sale_root    = get_term_by( 'slug', 'sale', 'product_cat' );
		$sale_root_tr = ( $sale_root instanceof WP_Term ) ? AuraShop_I18n::instance()->translate_term_id( (int) $sale_root->term_id, 'product_cat' ) : 0;
		$skip_slugs   = array( 'uncategorized', 'allgemein', 'non-classe', 'senza-categoria', 'sin-categoria', 'genel', 'dastebandi-nashode' );

		$term_orderby = 'menu_order';
		$term_order   = 'ASC';
		if ( in_array( $s['category_nav_orderby'], array( 'popular_first', 'smart_user_pick' ), true ) ) {
			$term_orderby = 'count';
			$term_order   = 'DESC';
		} elseif ( 'name' === $s['category_nav_orderby'] ) {
			$term_orderby = 'name';
			$term_order   = 'ASC';
		}

		$is_valid_term = function( $term ) use ( $s, $cur_lang, $def_cat_id, $def_cat_tr, $skip_slugs ) {
			if ( ! $term instanceof WP_Term || is_wp_error( $term ) ) {
				return false;
			}
			if ( in_array( $term->slug, $skip_slugs, true ) || ( $def_cat_id > 0 && (int) $term->term_id === $def_cat_id ) || ( $def_cat_tr > 0 && (int) $term->term_id === $def_cat_tr ) ) {
				return false;
			}
			if ( ! empty( $s['enforce_active_lang'] ) && $cur_lang && function_exists( 'pll_get_term_language' ) ) {
				$t_lang = pll_get_term_language( (int) $term->term_id, 'slug' );
				if ( is_string( $t_lang ) && '' !== $t_lang && strtolower( $t_lang ) !== strtolower( $cur_lang ) ) {
					return false;
				}
			}
			return true;
		};

		$base_term_args = array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => (bool) $s['category_nav_hide_empty'],
			'pad_counts' => true,
			'orderby'    => $term_orderby,
			'order'      => $term_order,
			'number'     => 0,
		);
		if ( ! empty( $s['enforce_active_lang'] ) && $cur_lang && function_exists( 'pll_languages_list' ) ) {
			$base_term_args['lang'] = sanitize_key( $cur_lang );
		}

		if ( 'best_subcategories' === $mode && empty( $selected ) ) {
			$all_terms = get_terms( $base_term_args );
			if ( ! is_wp_error( $all_terms ) && ! empty( $all_terms ) ) {
				$valid_terms   = array();
				$parent_counts = array();
				foreach ( $all_terms as $term ) {
					if ( ! $is_valid_term( $term ) ) {
						continue;
					}
					$valid_terms[ (int) $term->term_id ] = $term;
					if ( (int) $term->parent > 0 ) {
						$parent_counts[ (int) $term->parent ] = ( $parent_counts[ (int) $term->parent ] ?? 0 ) + 1;
					}
				}
				// Prefer actionable subcategories (and leaf / Sale / Watches categories) so Watches always leads and shoppers jump straight to pieces.
				$has_subs   = ! empty( $parent_counts );
				$candidates = array();
				$watch_map  = array();
				foreach ( $valid_terms as $tid => $term ) {
					$w_prio            = $watches_1st ? self::get_watch_category_priority( $term, $valid_terms ) : 0;
					$watch_map[ $tid ] = $w_prio;
					$is_sale           = self::is_sale_category_term( $term, $sale_root_tr );
					if ( ! $has_subs || (int) $term->parent > 0 || empty( $parent_counts[ $tid ] ) || $is_sale || $w_prio >= 2 ) {
						$candidates[ $tid ] = $term;
					}
				}
				if ( empty( $candidates ) ) {
					$candidates = $valid_terms;
				}
				$scores = $this->get_category_popularity_scores( array_keys( $candidates ), $cur_lang );
				uasort(
					$candidates,
					function( $a, $b ) use ( $scores, $sale_root_tr, $s, $watch_map, $watches_1st ) {
						if ( $watches_1st ) {
							$wa = $watch_map[ (int) $a->term_id ] ?? 0;
							$wb = $watch_map[ (int) $b->term_id ] ?? 0;
							if ( $wa !== $wb ) {
								return $wb - $wa; // Watches & watch subcategories always come first!
							}
						}
						$sa = self::is_sale_category_term( $a, $sale_root_tr ) ? 1 : 0;
						$sb = self::is_sale_category_term( $b, $sale_root_tr ) ? 1 : 0;
						if ( $sa !== $sb ) {
							return $sb - $sa; // Sale category comes right after Watches!
						}
						if ( 'name' === $s['category_nav_orderby'] ) {
							return strcasecmp( (string) $a->name, (string) $b->name );
						}
						if ( 'menu_order' === $s['category_nav_orderby'] ) {
							$oa = (int) get_term_meta( $a->term_id, 'order', true );
							$ob = (int) get_term_meta( $b->term_id, 'order', true );
							if ( $oa !== $ob ) {
								return $oa - $ob;
							}
						}
						$pa = $scores[ (int) $a->term_id ] ?? (float) $a->count;
						$pb = $scores[ (int) $b->term_id ] ?? (float) $b->count;
						if ( $pa !== $pb ) {
							return ( $pa < $pb ) ? 1 : -1;
						}
						return (int) $b->count - (int) $a->count;
					}
				);
				foreach ( $candidates as $term ) {
					if ( $max > 0 && count( $items ) >= $max ) {
						break;
					}
					$items[] = array(
						'term'       => $term,
						'depth'      => 0,
						'is_sale'    => self::is_sale_category_term( $term, $sale_root_tr ),
						'watch_prio' => $watch_map[ (int) $term->term_id ] ?? 0,
					);
				}
			}
		} else {
			$term_lookup = array();
			$append_term = function( $term, $depth ) use ( &$items, &$seen, &$term_lookup, $max, $is_valid_term, $sale_root_tr, $watches_1st ) {
				if ( ! $is_valid_term( $term ) || isset( $seen[ $term->term_id ] ) ) {
					return false;
				}
				if ( $max > 0 && count( $items ) >= $max ) {
					return false;
				}
				$seen[ $term->term_id ]        = true;
				$term_lookup[ $term->term_id ] = $term;
				$items[] = array(
					'term'       => $term,
					'depth'      => (int) $depth,
					'is_sale'    => self::is_sale_category_term( $term, $sale_root_tr ),
					'watch_prio' => $watches_1st ? self::get_watch_category_priority( $term, $term_lookup ) : 0,
				);
				return true;
			};

			$walk = function( $parent_id, $depth, $explicit_term = null ) use ( &$walk, $append_term, $s, $depth_limit, &$items, $max, $base_term_args, $watches_1st, &$term_lookup ) {
				if ( $max > 0 && count( $items ) >= $max ) {
					return;
				}
				$term = $explicit_term ? $explicit_term : get_term( $parent_id, 'product_cat' );
				if ( ! $append_term( $term, $depth ) ) {
					return;
				}
				if ( $depth_limit > 0 && $depth >= $depth_limit ) {
					return;
				}
				if ( ! $s['category_nav_children'] ) {
					return;
				}
				$children = get_terms( array_merge( $base_term_args, array( 'parent' => (int) $term->term_id ) ) );
				if ( is_wp_error( $children ) || empty( $children ) ) {
					return;
				}
				if ( $watches_1st && count( $children ) > 1 ) {
					$ranked = array();
					foreach ( $children as $ci => $child ) {
						$term_lookup[ $child->term_id ] = $child;
						$ranked[] = array(
							'term' => $child,
							'prio' => self::get_watch_category_priority( $child, $term_lookup ),
							'idx'  => $ci,
						);
					}
					usort(
						$ranked,
						static function( $a, $b ) {
							return ( $a['prio'] !== $b['prio'] ) ? ( $b['prio'] - $a['prio'] ) : ( $a['idx'] - $b['idx'] );
						}
					);
					$children = array_map( static function( $row ) { return $row['term']; }, $ranked );
				}
				foreach ( $children as $child ) {
					$walk( $child->term_id, $depth + 1, $child );
				}
			};

			if ( 'selected' === $mode || ( in_array( $mode, array( 'auto', 'best_subcategories' ), true ) && ! empty( $selected ) ) ) {
				if ( $watches_1st && count( $selected ) > 1 ) {
					$ranked_sel = array();
					foreach ( $selected as $si => $term_id ) {
						$sel_term = get_term( $term_id, 'product_cat' );
						if ( $sel_term instanceof WP_Term ) {
							$term_lookup[ $sel_term->term_id ] = $sel_term;
						}
						$ranked_sel[] = array(
							'id'   => $term_id,
							'term' => $sel_term,
							'prio' => ( $sel_term instanceof WP_Term ) ? self::get_watch_category_priority( $sel_term, $term_lookup ) : 0,
							'idx'  => $si,
						);
					}
					usort(
						$ranked_sel,
						static function( $a, $b ) {
							return ( $a['prio'] !== $b['prio'] ) ? ( $b['prio'] - $a['prio'] ) : ( $a['idx'] - $b['idx'] );
						}
					);
					foreach ( $ranked_sel as $row ) {
						$walk( $row['id'], 0, ( $row['term'] instanceof WP_Term ) ? $row['term'] : null );
					}
				} else {
					foreach ( $selected as $term_id ) {
						$walk( $term_id, 0 );
					}
				}
			} else {
				$parent = 0;
				if ( 'current' === $mode && is_product_category() ) {
					$parent = get_queried_object_id();
				}
				$terms = get_terms( array_merge( $base_term_args, array( 'parent' => $parent ) ) );
				if ( ! is_wp_error( $terms ) && ! empty( $terms ) ) {
					if ( $watches_1st && count( $terms ) > 1 ) {
						$ranked_roots = array();
						foreach ( $terms as $ri => $root_term ) {
							$term_lookup[ $root_term->term_id ] = $root_term;
							$ranked_roots[] = array(
								'term' => $root_term,
								'prio' => self::get_watch_category_priority( $root_term, $term_lookup ),
								'idx'  => $ri,
							);
						}
						usort(
							$ranked_roots,
							static function( $a, $b ) {
								return ( $a['prio'] !== $b['prio'] ) ? ( $b['prio'] - $a['prio'] ) : ( $a['idx'] - $b['idx'] );
							}
						);
						$terms = array_map( static function( $row ) { return $row['term']; }, $ranked_roots );
					}
					foreach ( $terms as $term ) {
						$walk( $term->term_id, 0, $term );
					}
				}
			}

			// Stably pin Watches first, then Sale (when smart/popular ordering is active), preserving child order.
			$pin_sale = in_array( $s['category_nav_orderby'], array( 'smart_user_pick', 'popular_first' ), true );
			if ( ( $watches_1st || $pin_sale ) && count( $items ) > 1 ) {
				foreach ( $items as $idx => $entry ) {
					$items[ $idx ]['_idx'] = $idx;
				}
				usort(
					$items,
					static function( $a, $b ) use ( $watches_1st, $pin_sale ) {
						if ( $watches_1st ) {
							$wa = (int) ( $a['watch_prio'] ?? 0 );
							$wb = (int) ( $b['watch_prio'] ?? 0 );
							if ( $wa !== $wb ) {
								return $wb - $wa;
							}
						}
						if ( $pin_sale ) {
							$sa = ! empty( $a['is_sale'] ) ? 1 : 0;
							$sb = ! empty( $b['is_sale'] ) ? 1 : 0;
							if ( $sa !== $sb ) {
								return $sb - $sa;
							}
						}
						return (int) ( $a['_idx'] ?? 0 ) - (int) ( $b['_idx'] ?? 0 );
					}
				);
				foreach ( $items as $idx => $entry ) {
					unset( $items[ $idx ]['_idx'] );
				}
			}
		}

		// Ensure a "Sale" tab is available right after Watches if no explicit Sale category exists yet.
		if ( ! empty( $s['category_nav_inject_sale'] ) ) {
			$has_sale_tab = false;
			foreach ( $items as $entry ) {
				if ( ! empty( $entry['is_sale'] ) ) {
					$has_sale_tab = true;
					break;
				}
			}
			if ( ! $has_sale_tab && function_exists( 'wc_get_product_ids_on_sale' ) ) {
				$raw_sale_ids = array_values( array_filter( array_map( 'absint', (array) wc_get_product_ids_on_sale() ) ) );
				if ( ! empty( $raw_sale_ids ) ) {
					$sale_cnt = count( $raw_sale_ids );
					if ( ! empty( $s['enforce_active_lang'] ) && $cur_lang && function_exists( 'pll_languages_list' ) ) {
						$lang_sale_q = new WP_Query( array(
							'post_type'      => 'product',
							'post_status'    => 'publish',
							'post__in'       => array_slice( $raw_sale_ids, 0, 100 ),
							'posts_per_page' => 100,
							'fields'         => 'ids',
							'lang'           => sanitize_key( $cur_lang ),
							'no_found_rows'  => true,
						) );
						$sale_cnt = (int) $lang_sale_q->post_count;
					}
					if ( $sale_cnt > 0 ) {
						$virtual_sale = (object) array(
							'term_id'     => 'onsale',
							'name'        => self::get_sale_tab_label( $cur_lang ),
							'slug'        => 'sale',
							'count'       => $sale_cnt,
							'parent'      => 0,
							'is_sale_tab' => true,
						);
						$insert_at = 0;
						if ( $watches_1st ) {
							foreach ( $items as $entry ) {
								if ( ! empty( $entry['watch_prio'] ) ) {
									$insert_at++;
								} else {
									break;
								}
							}
						}
						array_splice(
							$items,
							$insert_at,
							0,
							array(
								array(
									'term'       => $virtual_sale,
									'depth'      => 0,
									'is_sale'    => true,
									'watch_prio' => 0,
								),
							)
						);
						if ( $max > 0 && count( $items ) > $max ) {
							$items = array_slice( $items, 0, $max );
						}
					}
				}
			}
		}

		$this->nav_items_cache[ $memo_key ] = $items;
		return $items;
	}

	/** Public, read-only AJAX category filter with fast transient caching. */
	public function handle_ajax_filter() {
		$ob_level = ob_get_level();
		ob_start();
		$lang = isset( $_POST['lang'] ) ? sanitize_text_field( wp_unslash( $_POST['lang'] ) ) : '';
		if ( $lang ) {
			AuraShop_I18n::instance()->switch_language_context( $lang );
		}
		$raw = isset( $_POST['settings'] ) && is_string( $_POST['settings'] ) ? wp_unslash( $_POST['settings'] ) : '';
		$signature = isset( $_POST['signature'] ) ? sanitize_text_field( wp_unslash( $_POST['signature'] ) ) : '';
		$expected_signature = hash_hmac( 'sha256', $raw, wp_salt( 'nonce' ) );
		if ( '' === $raw || '' === $signature || ! hash_equals( $expected_signature, $signature ) ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			wp_send_json_error( array( 'message' => 'Invalid showcase signature.' ), 403 );
		}
		$settings = json_decode( $raw, true );
		if ( ! is_array( $settings ) ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			wp_send_json_error( array( 'message' => 'Invalid settings.' ), 400 );
		}
		$raw_cat           = isset( $_POST['category_id'] ) ? sanitize_key( wp_unslash( $_POST['category_id'] ) ) : '0';
		$category_override = ( 'onsale' === $raw_cat ) ? 'onsale' : absint( $raw_cat );

		$cur_lang  = AuraShop_I18n::instance()->get_current_language();
		$currency  = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'EUR';
		$cat_ver   = (string) get_option( 'aurashop_catalog_ver', '1' );
		$user_tier = is_user_logged_in() ? implode( ',', (array) wp_get_current_user()->roles ) : 'guest';
		$ajax_ckey = 'as_sc_ax_' . md5( $signature . '|' . $raw_cat . '|' . $cur_lang . '|' . $currency . '|' . $cat_ver . '|' . $user_tier );
		$cached    = get_transient( $ajax_ckey );
		if ( is_array( $cached ) && isset( $cached['html'], $cached['count'] ) ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			wp_send_json_success( $cached );
		}

		$query         = $this->query( $settings, $category_override );
		$card_settings = AuraShop_Showcase_Renderer::normalize_card_settings( $settings );
		$html          = AuraShop_Showcase_Renderer::instance()->render_cards( $query, $card_settings );
		$payload       = array(
			'html'        => $html,
			'count'       => (int) $query->post_count,
			'category_id' => $category_override,
		);
		set_transient( $ajax_ckey, $payload, 10 * MINUTE_IN_SECONDS );
		while ( ob_get_level() > $ob_level ) {
			ob_end_clean();
		}
		wp_send_json_success( $payload );
	}

	/** Elementor editor product autocomplete with all-language search. */
	public function handle_product_search() {
		check_ajax_referer( 'aurashop_showcase_admin', 'nonce' );
		if ( ! current_user_can( 'edit_posts' ) ) {
			wp_send_json_error( array( 'message' => 'Forbidden.' ), 403 );
		}
		$search = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '';
		$page = isset( $_GET['page'] ) ? max( 1, absint( $_GET['page'] ) ) : 1;
		$ids = isset( $_GET['ids'] ) ? $this->clean_id_list( wp_unslash( $_GET['ids'] ) ) : array();
		$args = array(
			'post_type'        => 'product',
			'post_status'      => 'publish',
			'posts_per_page'   => ! empty( $ids ) ? -1 : 30,
			'paged'            => $page,
			's'                => $search,
			'suppress_filters' => true,
			'orderby'          => ! empty( $ids ) ? 'post__in' : 'title',
			'order'            => 'ASC',
		);
		if ( ! empty( $ids ) ) {
			$args['post__in'] = $ids;
		}
		$query = new WP_Query( $args );
		$posts = $query->posts;
		if ( empty( $ids ) && '' !== $search ) {
			$special_ids = array();
			if ( is_numeric( $search ) ) {
				$special_ids[] = absint( $search );
			}
			if ( function_exists( 'wc_get_product_id_by_sku' ) ) {
				$special_ids[] = (int) wc_get_product_id_by_sku( $search );
			}
			$special_posts = array();
			foreach ( array_unique( array_filter( $special_ids ) ) as $special_id ) {
				if ( 'product' !== get_post_type( $special_id ) || 'publish' !== get_post_status( $special_id ) ) {
					continue;
				}
				$already_included = false;
				foreach ( $posts as $product_post ) {
					if ( (int) $product_post->ID === (int) $special_id ) {
						$already_included = true;
						break;
					}
				}
				if ( ! $already_included ) {
					$special_posts[] = get_post( $special_id );
				}
			}
			$posts = array_merge( $special_posts, $posts );
		}
		$results = array();
		foreach ( $posts as $product_post ) {
			$product = wc_get_product( $product_post->ID );
			$sku = $product ? $product->get_sku() : '';
			$label = get_the_title( $product_post->ID ) . ' (#' . $product_post->ID . ( $sku ? ' · SKU: ' . $sku : '' ) . ')';
			$results[] = array( 'id' => (int) $product_post->ID, 'text' => $label );
		}
		if ( ! empty( $ids ) ) {
			$ordered = array();
			foreach ( $ids as $id ) {
				foreach ( $results as $result ) {
					if ( (int) $result['id'] === (int) $id ) {
						$ordered[] = $result;
					}
				}
			}
			$results = $ordered;
		}
		wp_send_json( array(
			'results'    => $results,
			'pagination' => array( 'more' => $page < (int) $query->max_num_pages ),
		) );
	}
}
