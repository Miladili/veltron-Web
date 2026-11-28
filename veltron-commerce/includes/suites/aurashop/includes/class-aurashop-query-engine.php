<?php
/**
 * Smart Faceted Product Discovery & WooCommerce Query Engine v3.0.
 *
 * Combines WooCommerce taxonomies with AuraShop_Smart_Extractor (which unifies duplicate
 * attributes, resolves cryptic numeric '1, 2, 3' terms, and extracts missing specs from
 * product titles & descriptions!) for both AuraShop Archive and WoodMart/WooCommerce loops.
 *
 * @package AuraShop_Smart_Suite
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AuraShop_Query_Engine {

	/**
	 * Singleton instance.
	 *
	 * @var AuraShop_Query_Engine|null
	 */
	private static $instance = null;

	/**
	 * Cached flag whether wc_product_attributes_lookup table is populated.
	 *
	 * @var bool|null
	 */
	private $has_attr_lookup_table = null;

	/**
	 * Request-level runtime cache for base product IDs.
	 *
	 * @var array<string, int[]>
	 */
	private $base_ids_memo = array();

	/**
	 * Request-level runtime cache for computed smart facets.
	 *
	 * @var array<string, array>
	 */
	private $facets_memo = array();

	/**
	 * Get singleton instance.
	 *
	 * @return AuraShop_Query_Engine
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		if ( ! class_exists( '\WSP_Elementor_Product\Suites\AuraShop_Module' ) || \WSP_Elementor_Product\Suites\AuraShop_Module::is_archive_or_filter_enabled() ) {
			add_action( 'woocommerce_product_query', array( $this, 'hook_woocommerce_product_query' ), 20, 2 );
			add_filter( 'woocommerce_shortcode_products_query', array( $this, 'filter_shortcode_products_query' ), 20, 3 );
			add_filter( 'loop_shop_per_page', array( $this, 'filter_loop_shop_per_page' ), 99 );
			add_filter( 'loop_shop_columns', array( $this, 'filter_loop_shop_columns' ), 99 );
		}
	}

	/**
	 * Detect current archive context from WordPress's original main query ($wp_the_query).
	 *
	 * @param array $explicit Optional explicit context passed via AJAX.
	 * @return array{taxonomy:string, term_id:int, term_slug:string, search:string, lang:string, shop_url:string}
	 */
	public function detect_page_context( $explicit = array() ) {
		$i18n = AuraShop_I18n::instance();

		if ( ! empty( $explicit ) && is_array( $explicit ) && isset( $explicit['lang'] ) ) {
			$tax     = isset( $explicit['taxonomy'] ) ? sanitize_key( $explicit['taxonomy'] ) : '';
			$term_id = isset( $explicit['term_id'] ) ? absint( $explicit['term_id'] ) : 0;
			if ( $term_id > 0 && $tax ) {
				$term_id = $i18n->translate_term_id( $term_id, $tax );
			}
			return array(
				'taxonomy'  => $tax,
				'term_id'   => $term_id,
				'term_slug' => isset( $explicit['term_slug'] ) ? sanitize_title( $explicit['term_slug'] ) : '',
				'search'    => isset( $explicit['search'] ) ? sanitize_text_field( $explicit['search'] ) : '',
				'lang'      => sanitize_key( $explicit['lang'] ),
				'shop_url'  => ! empty( $explicit['shop_url'] ) ? esc_url_raw( $explicit['shop_url'] ) : $this->get_current_archive_base_url( $tax, $term_id ),
			);
		}

		$main_query = isset( $GLOBALS['wp_the_query'] ) && $GLOBALS['wp_the_query'] instanceof WP_Query
			? $GLOBALS['wp_the_query']
			: $GLOBALS['wp_query'];

		$taxonomy  = '';
		$term_id   = 0;
		$term_slug = '';
		$search    = '';

		if ( $main_query ) {
			$queried = $main_query->get_queried_object();
			if ( $queried instanceof WP_Term && ! empty( $queried->taxonomy ) ) {
				$tax_obj = get_taxonomy( $queried->taxonomy );
				if ( $tax_obj && in_array( 'product', (array) $tax_obj->object_type, true ) ) {
					$taxonomy  = $queried->taxonomy;
					$term_id   = $i18n->translate_term_id( (int) $queried->term_id, $taxonomy );
					$term_slug = $queried->slug;
				}
			}
			if ( $main_query->is_search() ) {
				$search = (string) $main_query->get( 's' );
			}
		}

		if ( empty( $search ) && ! empty( $_GET['s'] ) ) {
			$search = sanitize_text_field( wp_unslash( $_GET['s'] ) );
		}

		return array(
			'taxonomy'  => $taxonomy,
			'term_id'   => $term_id,
			'term_slug' => $term_slug,
			'search'    => $search,
			'lang'      => $i18n->get_current_language(),
			'shop_url'  => $this->get_current_archive_base_url( $taxonomy, $term_id ),
		);
	}

	/**
	 * Resolve clean base archive URL for current context.
	 *
	 * @param string $taxonomy Taxonomy name.
	 * @param int    $term_id  Term ID.
	 * @return string
	 */
	public function get_current_archive_base_url( $taxonomy = '', $term_id = 0 ) {
		if ( ! empty( $taxonomy ) && $term_id > 0 ) {
			$link = get_term_link( (int) $term_id, $taxonomy );
			if ( ! is_wp_error( $link ) ) {
				return $link;
			}
		}
		if ( function_exists( 'is_page' ) && is_page() && ( ! function_exists( 'is_shop' ) || ! is_shop() ) ) {
			$page_id = (int) get_queried_object_id();
			if ( $page_id > 0 ) {
				$page_link = get_permalink( $page_id );
				if ( $page_link ) {
					return $page_link;
				}
			}
		}
		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$shop = wc_get_page_permalink( 'shop' );
			if ( $shop ) {
				return $shop;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Apply active AuraShop URL/request filters to any custom WP_Query product query args array.
	 *
	 * @param array      $query_args  Existing WP_Query args.
	 * @param array|null $raw_request Optional request override (defaults to $_GET).
	 * @return array
	 */
	public function apply_request_filters_to_args( $query_args, $raw_request = null ) {
		$req = ( null === $raw_request ) ? $_GET : (array) $raw_request;
		if ( ! $this->has_active_request_filters( $req ) ) {
			return $query_args;
		}
		$filters = $this->parse_filters_from_request( $req );
		if ( ! empty( $filters['orderby'] ) ) {
			$ord                    = $this->resolve_ordering_args( $filters['orderby'] );
			$query_args['orderby']  = $ord['orderby'];
			$query_args['order']    = $ord['order'];
			if ( ! empty( $ord['meta_key'] ) ) {
				$query_args['meta_key'] = $ord['meta_key'];
			} else {
				unset( $query_args['meta_key'] );
			}
		}
		if ( ! empty( $filters['per_page'] ) ) {
			$query_args['posts_per_page'] = (int) $filters['per_page'];
		}
		if ( ! empty( $filters['paged'] ) && (int) $filters['paged'] > 1 ) {
			$query_args['paged'] = (int) $filters['paged'];
		}
		return $this->apply_filters_to_query_args( $query_args, $filters );
	}

	/**
	 * Check if current HTTP request carries any active filter parameters.
	 *
	 * @param array|null $request Request array.
	 * @return bool
	 */
	public function has_active_request_filters( $request = null ) {
		if ( null === $request ) {
			$request = $_GET;
		}
		if ( empty( $request ) || ! is_array( $request ) ) {
			return false;
		}
		$filter_keys = array(
			'as_cat', 'as_brand', 'as_tag', 'as_search',
			'min_price', 'max_price', 'in_stock', 'on_sale',
			'featured', 'rating_filter', 'stock_status', 'per_page', 'per_row',
		);
		foreach ( $request as $k => $v ) {
			if ( '' === $v || array() === $v ) {
				continue;
			}
			$ks = (string) $k;
			if ( in_array( $ks, $filter_keys, true ) || 0 === strpos( $ks, 'filter_' ) || 0 === strpos( $ks, 'as_spec_' ) || 0 === strpos( $ks, 'as_meta_' ) || 0 === strpos( $ks, 'as_tax_' ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Parse and sanitize active filter selections from $_GET or AJAX payload.
	 *
	 * @param array $raw Raw input parameters.
	 * @return array Normalized filter structure.
	 */
	public function parse_filters_from_request( $raw = array() ) {
		if ( ! is_array( $raw ) ) {
			$raw = array();
		}

		$filters = array(
			'categories'        => array(),
			'brands'            => array(),
			'tags'              => array(),
			'attributes'        => array(), // raw WC taxonomies [ 'pa_color' => [...] ]
			'smart_specs'       => array(), // unified smart index [ 'color' => ['gold', 'silver'] ]
			'meta_specs'        => array(), // custom post_meta filter groups [ 'meta_key' => ['val1', 'val2'] ]
			'custom_taxonomies' => array(), // arbitrary custom product taxonomies [ 'tax_slug' => ['term1'] ]
			'min_price'         => null,
			'max_price'         => null,
			'in_stock'          => false,
			'on_sale'           => false,
			'featured'          => false,
			'rating'            => array(),
			'search'            => '',
			'orderby'           => '',
			'per_page'          => 0,
			'per_row'           => 0,
			'paged'             => 1,
		);

		if ( ! empty( $raw['as_cat'] ) ) {
			$filters['categories'] = $this->csv_to_slugs( $raw['as_cat'] );
		}
		if ( ! empty( $raw['as_brand'] ) ) {
			$filters['brands'] = $this->csv_to_slugs( $raw['as_brand'] );
		}
		if ( ! empty( $raw['as_tag'] ) ) {
			$filters['tags'] = $this->csv_to_slugs( $raw['as_tag'] );
		}

		foreach ( $raw as $key => $value ) {
			$k_str = (string) $key;
			if ( '' === $value ) {
				continue;
			}

			// Smart Unified & Description-Extracted Specs (?as_spec_color=gold,silver)
			if ( 0 === strpos( $k_str, 'as_spec_' ) ) {
				$spec_key = sanitize_key( substr( $k_str, 8 ) );
				$slugs    = $this->csv_to_slugs( $value );
				if ( '' !== $spec_key && ! empty( $slugs ) ) {
					$filters['smart_specs'][ $spec_key ] = $slugs;
				}
				continue;
			}

			// Custom Meta Field Filters (?as_meta_origin=italy,france)
			if ( 0 === strpos( $k_str, 'as_meta_' ) ) {
				$meta_key = sanitize_key( substr( $k_str, 8 ) );
				$vals     = $this->csv_to_raw_values( $value );
				if ( '' !== $meta_key && ! empty( $vals ) ) {
					$filters['meta_specs'][ $meta_key ] = $vals;
				}
				continue;
			}

			// Custom Product Taxonomy Filters (?as_tax_cuisine=italian)
			if ( 0 === strpos( $k_str, 'as_tax_' ) ) {
				$tax_slug = sanitize_key( substr( $k_str, 7 ) );
				$slugs    = $this->csv_to_slugs( $value );
				if ( '' !== $tax_slug && taxonomy_exists( $tax_slug ) && ! empty( $slugs ) ) {
					$filters['custom_taxonomies'][ $tax_slug ] = $slugs;
				}
				continue;
			}

			// Classic WooCommerce / WoodMart attribute params (?filter_color=gold)
			if ( 0 === strpos( $k_str, 'filter_' ) ) {
				$attr_short = substr( $k_str, 7 );
				if ( 'price' === $attr_short || 'rating' === $attr_short ) {
					continue;
				}
				$taxonomy = 'pa_' . sanitize_key( $attr_short );
				if ( taxonomy_exists( $taxonomy ) ) {
					$slugs = $this->csv_to_slugs( $value );
					if ( ! empty( $slugs ) ) {
						$filters['attributes'][ $taxonomy ] = $slugs;
					}
				}
			}
		}

		if ( isset( $raw['min_price'] ) && '' !== $raw['min_price'] && is_numeric( $raw['min_price'] ) ) {
			$filters['min_price'] = (float) $raw['min_price'];
		}
		if ( isset( $raw['max_price'] ) && '' !== $raw['max_price'] && is_numeric( $raw['max_price'] ) ) {
			$filters['max_price'] = (float) $raw['max_price'];
		}

		if ( ! empty( $raw['in_stock'] ) && '0' !== (string) $raw['in_stock'] ) {
			$filters['in_stock'] = true;
		}
		if ( ! empty( $raw['on_sale'] ) && '0' !== (string) $raw['on_sale'] ) {
			$filters['on_sale'] = true;
		}
		if ( ! empty( $raw['featured'] ) && '0' !== (string) $raw['featured'] ) {
			$filters['featured'] = true;
		}
		if ( ! empty( $raw['stock_status'] ) ) {
			$st = $this->csv_to_slugs( $raw['stock_status'] );
			if ( in_array( 'instock', $st, true ) ) {
				$filters['in_stock'] = true;
			}
			if ( in_array( 'onsale', $st, true ) ) {
				$filters['on_sale'] = true;
			}
		}

		if ( ! empty( $raw['rating_filter'] ) ) {
			$parts = is_array( $raw['rating_filter'] ) ? $raw['rating_filter'] : explode( ',', (string) $raw['rating_filter'] );
			foreach ( $parts as $r ) {
				$ri = absint( $r );
				if ( $ri >= 1 && $ri <= 5 ) {
					$filters['rating'][] = $ri;
				}
			}
			$filters['rating'] = array_values( array_unique( $filters['rating'] ) );
		}

		if ( ! empty( $raw['as_search'] ) ) {
			$filters['search'] = sanitize_text_field( wp_unslash( $raw['as_search'] ) );
		}
		if ( ! empty( $raw['orderby'] ) ) {
			$filters['orderby'] = sanitize_key( $raw['orderby'] );
		}
		if ( ! empty( $raw['per_page'] ) ) {
			$pp = absint( $raw['per_page'] );
			if ( $pp >= 1 && $pp <= 120 ) {
				$filters['per_page'] = $pp;
			}
		}
		if ( ! empty( $raw['per_row'] ) ) {
			$pr = absint( $raw['per_row'] );
			if ( $pr >= 1 && $pr <= 6 ) {
				$filters['per_row'] = $pr;
			}
		}
		if ( ! empty( $raw['paged'] ) ) {
			$filters['paged'] = max( 1, absint( $raw['paged'] ) );
		} elseif ( ! empty( $raw['product-page'] ) ) {
			$filters['paged'] = max( 1, absint( $raw['product-page'] ) );
		}

		return $filters;
	}

	/**
	 * Convert CSV to clean slugs.
	 *
	 * @param string|array $input Raw value.
	 * @return string[]
	 */
	private function csv_to_slugs( $input ) {
		$items = is_array( $input ) ? $input : explode( ',', (string) wp_unslash( $input ) );
		$out   = array();
		foreach ( $items as $item ) {
			$decoded = rawurldecode( trim( (string) $item ) );
			$slug    = sanitize_title( $decoded );
			if ( '' !== $slug ) {
				$out[] = $slug;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Convert CSV to clean raw values (preserving spaces/Unicode for custom post_meta matching).
	 *
	 * @param string|array $input Raw value.
	 * @return string[]
	 */
	private function csv_to_raw_values( $input ) {
		$items = is_array( $input ) ? $input : explode( ',', (string) wp_unslash( $input ) );
		$out   = array();
		foreach ( $items as $item ) {
			$decoded = sanitize_text_field( rawurldecode( trim( (string) $item ) ) );
			if ( '' !== $decoded ) {
				$out[] = $decoded;
			}
		}
		return array_values( array_unique( $out ) );
	}

	/**
	 * Hook into WooCommerce's main shop/archive query (`woocommerce_product_query`).
	 *
	 * @param WP_Query $q        Main WP_Query instance.
	 * @param WC_Query $wc_query WC_Query instance.
	 */
	public function hook_woocommerce_product_query( $q, $wc_query ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}
		if ( class_exists( '\WSP_Elementor_Product\Plugin' ) && \WSP_Elementor_Product\Plugin::is_elementor_editor() ) {
			return;
		}
		if ( ! $this->has_active_request_filters( $_GET ) ) {
			return;
		}

		$filters = $this->parse_filters_from_request( $_GET );

		$query_args = array(
			'tax_query'  => (array) $q->get( 'tax_query' ),
			'meta_query' => (array) $q->get( 'meta_query' ),
			'post__in'   => (array) $q->get( 'post__in' ),
		);

		$updated = $this->apply_filters_to_query_args( $query_args, $filters );

		$q->set( 'tax_query', $updated['tax_query'] );
		$q->set( 'meta_query', $updated['meta_query'] );

		if ( isset( $updated['post__in'] ) ) {
			$q->set( 'post__in', $updated['post__in'] );
		}
		if ( ! empty( $filters['search'] ) && '' === (string) $q->get( 's' ) ) {
			$q->set( 's', $filters['search'] );
		}
		if ( ! empty( $filters['per_page'] ) ) {
			$q->set( 'posts_per_page', $filters['per_page'] );
		}
		if ( ! empty( $filters['orderby'] ) ) {
			$ord = $this->resolve_ordering_args( $filters['orderby'] );
			$q->set( 'orderby', $ord['orderby'] );
			$q->set( 'order', $ord['order'] );
			if ( ! empty( $ord['meta_key'] ) ) {
				$q->set( 'meta_key', $ord['meta_key'] );
			}
		}
	}

	/**
	 * Filter `[products]` and Elementor WooCommerce Products shortcode queries when AuraShop URL filters are active.
	 *
	 * @param array  $query_args WP_Query args built by WooCommerce shortcode.
	 * @param array  $atts       Shortcode attributes.
	 * @param string $type       Shortcode type (products, product_category, sale_products, etc.).
	 * @return array
	 */
	public function filter_shortcode_products_query( $query_args, $atts = array(), $type = 'products' ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $query_args;
		}
		if ( in_array( (string) $type, array( 'related_products', 'upsell_products', 'cross_sell_products' ), true ) ) {
			return $query_args;
		}
		if ( ! $this->has_active_request_filters( $_GET ) ) {
			return $query_args;
		}
		return $this->apply_request_filters_to_args( $query_args, $_GET );
	}

	/**
	 * Filter loop_shop_per_page.
	 *
	 * @param int $per_page Per page.
	 * @return int
	 */
	public function filter_loop_shop_per_page( $per_page ) {
		if ( ! empty( $_GET['per_page'] ) ) {
			$custom = absint( $_GET['per_page'] );
			if ( $custom >= 1 && $custom <= 120 ) {
				return $custom;
			}
		}
		return $per_page;
	}

	/**
	 * Filter loop_shop_columns.
	 *
	 * @param int $cols Columns.
	 * @return int
	 */
	public function filter_loop_shop_columns( $cols ) {
		if ( ! empty( $_GET['per_row'] ) ) {
			$custom = absint( $_GET['per_row'] );
			if ( $custom >= 1 && $custom <= 6 ) {
				return $custom;
			}
		}
		return $cols;
	}

	/**
	 * Apply normalized AuraShop filters (including Smart Description-Extracted Specs!) to any WP_Query args array.
	 *
	 * @param array  $args       Existing WP_Query args.
	 * @param array  $filters    Normalized filters.
	 * @param string $skip_group Optional group key to skip.
	 * @return array Modified WP_Query args.
	 */
	public function apply_filters_to_query_args( $args, $filters, $skip_group = '' ) {
		$tax_query  = isset( $args['tax_query'] ) && is_array( $args['tax_query'] ) ? $args['tax_query'] : array();
		$meta_query = isset( $args['meta_query'] ) && is_array( $args['meta_query'] ) ? $args['meta_query'] : array();
		$post_in    = isset( $args['post__in'] ) && is_array( $args['post__in'] ) ? array_filter( array_map( 'absint', $args['post__in'] ) ) : array();
		$has_post_in_constraint = ! empty( $post_in );

		$product_visibility_terms = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : array();

		if ( ! empty( $product_visibility_terms['exclude-from-catalog'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'term_taxonomy_id',
				'terms'    => array( (int) $product_visibility_terms['exclude-from-catalog'] ),
				'operator' => 'NOT IN',
			);
		}

		// 1. Categories
		if ( 'categories' !== $skip_group && ! empty( $filters['categories'] ) ) {
			$tax_query[] = array(
				'taxonomy'         => 'product_cat',
				'field'            => 'slug',
				'terms'            => $filters['categories'],
				'operator'         => 'IN',
				'include_children' => true,
			);
		}

		// 2. Brands
		$brand_tax = AuraShop_WoodMart_Bridge::instance()->get_brand_taxonomy();
		if ( 'brands' !== $skip_group && ! empty( $filters['brands'] ) && ! empty( $brand_tax ) ) {
			$tax_query[] = array(
				'taxonomy' => $brand_tax,
				'field'    => 'slug',
				'terms'    => $filters['brands'],
				'operator' => 'IN',
			);
		}

		// 3. Tags
		if ( 'tags' !== $skip_group && ! empty( $filters['tags'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_tag',
				'field'    => 'slug',
				'terms'    => $filters['tags'],
				'operator' => 'IN',
			);
		}

		// 4A. Smart Unified & Description-Extracted Specs (`as_spec_*`)
		if ( ! empty( $filters['smart_specs'] ) && is_array( $filters['smart_specs'] ) ) {
			$extractor = AuraShop_Smart_Extractor::instance();
			foreach ( $filters['smart_specs'] as $spec_key => $slugs ) {
				if ( $skip_group === 'smart_' . $spec_key || empty( $slugs ) ) {
					continue;
				}
				$spec_ids = $extractor->get_product_ids_matching_spec( $spec_key, $slugs );
				if ( empty( $spec_ids ) ) {
					$args['post__in'] = array( 0 );
					return $args;
				}
				$post_in = $has_post_in_constraint ? array_values( array_intersect( $post_in, $spec_ids ) ) : $spec_ids;
				$has_post_in_constraint = true;
				if ( empty( $post_in ) ) {
					$args['post__in'] = array( 0 );
					return $args;
				}
			}
		}

		// 4B. Raw WC Product Attributes (`filter_*`)
		if ( ! empty( $filters['attributes'] ) && is_array( $filters['attributes'] ) ) {
			foreach ( $filters['attributes'] as $taxonomy => $slugs ) {
				if ( $skip_group === $taxonomy || empty( $slugs ) || ! taxonomy_exists( $taxonomy ) ) {
					continue;
				}
				if ( $filters['in_stock'] && $this->is_attribute_lookup_available() ) {
					$lookup_ids = $this->get_product_ids_from_attr_lookup( $taxonomy, $slugs, true );
					if ( empty( $lookup_ids ) ) {
						$args['post__in'] = array( 0 );
						return $args;
					}
					$post_in = $has_post_in_constraint ? array_values( array_intersect( $post_in, $lookup_ids ) ) : $lookup_ids;
					$has_post_in_constraint = true;
					if ( empty( $post_in ) ) {
						$args['post__in'] = array( 0 );
						return $args;
					}
				} else {
					$tax_query[] = array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => $slugs,
						'operator' => 'IN',
					);
				}
			}
		}

		// 4C. Custom Post Meta Filter Groups (`as_meta_*`)
		if ( ! empty( $filters['meta_specs'] ) && is_array( $filters['meta_specs'] ) ) {
			foreach ( $filters['meta_specs'] as $meta_key => $vals ) {
				if ( $skip_group === 'meta_' . $meta_key || empty( $vals ) ) {
					continue;
				}
				$meta_query[] = array(
					'key'     => sanitize_key( $meta_key ),
					'value'   => $vals,
					'compare' => 'IN',
				);
			}
		}

		// 4D. Custom Product Taxonomies (`as_tax_*`)
		if ( ! empty( $filters['custom_taxonomies'] ) && is_array( $filters['custom_taxonomies'] ) ) {
			foreach ( $filters['custom_taxonomies'] as $tax_slug => $slugs ) {
				if ( $skip_group === 'tax_' . $tax_slug || empty( $slugs ) || ! taxonomy_exists( $tax_slug ) ) {
					continue;
				}
				$tax_query[] = array(
					'taxonomy' => $tax_slug,
					'field'    => 'slug',
					'terms'    => $slugs,
					'operator' => 'IN',
				);
			}
		}

		// 5. Price Range
		if ( 'price' !== $skip_group && ( null !== $filters['min_price'] || null !== $filters['max_price'] ) ) {
			$price_ids = $this->get_product_ids_by_price_range( $filters['min_price'], $filters['max_price'] );
			if ( empty( $price_ids ) ) {
				$args['post__in'] = array( 0 );
				return $args;
			}
			$post_in = $has_post_in_constraint ? array_values( array_intersect( $post_in, $price_ids ) ) : $price_ids;
			$has_post_in_constraint = true;
			if ( empty( $post_in ) ) {
				$args['post__in'] = array( 0 );
				return $args;
			}
		}

		// 6. In Stock Only
		if ( 'in_stock' !== $skip_group && ! empty( $filters['in_stock'] ) ) {
			$meta_query[] = array(
				'key'     => '_stock_status',
				'value'   => 'instock',
				'compare' => '=',
			);
		}

		// 7. On-Sale Only
		if ( 'on_sale' !== $skip_group && ! empty( $filters['on_sale'] ) && function_exists( 'wc_get_product_ids_on_sale' ) ) {
			$sale_ids = array_map( 'absint', (array) wc_get_product_ids_on_sale() );
			if ( empty( $sale_ids ) ) {
				$args['post__in'] = array( 0 );
				return $args;
			}
			$post_in = $has_post_in_constraint ? array_values( array_intersect( $post_in, $sale_ids ) ) : $sale_ids;
			$has_post_in_constraint = true;
			if ( empty( $post_in ) ) {
				$args['post__in'] = array( 0 );
				return $args;
			}
		}

		// 8. Featured Only
		if ( 'featured' !== $skip_group && ! empty( $filters['featured'] ) && ! empty( $product_visibility_terms['featured'] ) ) {
			$tax_query[] = array(
				'taxonomy' => 'product_visibility',
				'field'    => 'term_taxonomy_id',
				'terms'    => array( (int) $product_visibility_terms['featured'] ),
				'operator' => 'IN',
			);
		}

		// 9. Customer Rating
		if ( 'rating' !== $skip_group && ! empty( $filters['rating'] ) && ! empty( $product_visibility_terms ) ) {
			$min_star     = min( $filters['rating'] );
			$rating_terms = array();
			for ( $star = $min_star; $star <= 5; $star++ ) {
				if ( ! empty( $product_visibility_terms[ 'rated-' . $star ] ) ) {
					$rating_terms[] = (int) $product_visibility_terms[ 'rated-' . $star ];
				}
			}
			if ( ! empty( $rating_terms ) ) {
				$tax_query[] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => $rating_terms,
					'operator' => 'IN',
				);
			}
		}

		// 10. Keyword Search
		if ( ! empty( $filters['search'] ) ) {
			$args['s'] = $filters['search'];
		}

		if ( count( $tax_query ) > 1 && ! isset( $tax_query['relation'] ) ) {
			$tax_query['relation'] = 'AND';
		}
		if ( count( $meta_query ) > 1 && ! isset( $meta_query['relation'] ) ) {
			$meta_query['relation'] = 'AND';
		}

		$args['tax_query']  = $tax_query;
		$args['meta_query'] = $meta_query;
		if ( $has_post_in_constraint ) {
			$args['post__in'] = ! empty( $post_in ) ? $post_in : array( 0 );
		}

		return $args;
	}

	/**
	 * Build complete WP_Query arguments.
	 */
	public function build_product_query_args( $context, $filters = array(), $archive_opts = array(), $skip_group = '' ) {
		$per_page = ! empty( $filters['per_page'] )
			? (int) $filters['per_page']
			: ( ! empty( $archive_opts['per_page'] ) ? (int) $archive_opts['per_page'] : 12 );

		$paged = ! empty( $filters['paged'] ) ? max( 1, (int) $filters['paged'] ) : 1;

		$orderby_raw = ! empty( $filters['orderby'] )
			? $filters['orderby']
			: ( ! empty( $archive_opts['orderby'] ) ? $archive_opts['orderby'] : get_option( 'woocommerce_default_catalog_orderby', 'menu_order' ) );

		$ordering = $this->resolve_ordering_args( $orderby_raw );

		$args = array(
			'post_type'           => 'product',
			'post_status'         => 'publish',
			'ignore_sticky_posts' => true,
			'suppress_filters'    => false,
			'posts_per_page'      => $per_page,
			'paged'               => $paged,
			'orderby'             => $ordering['orderby'],
			'order'               => $ordering['order'],
			'tax_query'           => array(),
			'meta_query'          => array(),
		);

		if ( ! empty( $context['lang'] ) && function_exists( 'pll_languages_list' ) ) {
			$args['lang'] = sanitize_key( $context['lang'] );
		}

		if ( ! empty( $ordering['meta_key'] ) ) {
			$args['meta_key'] = $ordering['meta_key'];
		}

		$query_mode = isset( $archive_opts['query_source'] ) ? $archive_opts['query_source'] : 'current_query';
		if ( 'custom' === $query_mode ) {
			if ( ! empty( $archive_opts['include_cats'] ) && is_array( $archive_opts['include_cats'] ) ) {
				$args['tax_query'][] = array(
					'taxonomy'         => 'product_cat',
					'field'            => 'slug',
					'terms'            => array_map( 'sanitize_title', $archive_opts['include_cats'] ),
					'operator'         => 'IN',
					'include_children' => true,
				);
			}
			if ( ! empty( $archive_opts['only_onsale'] ) && function_exists( 'wc_get_product_ids_on_sale' ) ) {
				$sale_ids         = array_map( 'absint', (array) wc_get_product_ids_on_sale() );
				$args['post__in'] = ! empty( $sale_ids ) ? $sale_ids : array( 0 );
			}
			if ( ! empty( $archive_opts['only_featured'] ) ) {
				$vis_terms = wc_get_product_visibility_term_ids();
				if ( ! empty( $vis_terms['featured'] ) ) {
					$args['tax_query'][] = array(
						'taxonomy' => 'product_visibility',
						'field'    => 'term_taxonomy_id',
						'terms'    => array( (int) $vis_terms['featured'] ),
						'operator' => 'IN',
					);
				}
			}
		} else {
			if ( ! empty( $context['taxonomy'] ) && ! empty( $context['term_id'] ) ) {
				$args['tax_query'][] = array(
					'taxonomy'         => $context['taxonomy'],
					'field'            => 'term_id',
					'terms'            => array( (int) $context['term_id'] ),
					'operator'         => 'IN',
					'include_children' => true,
				);
			}
			if ( ! empty( $context['search'] ) && empty( $filters['search'] ) ) {
				$args['s'] = $context['search'];
			}
		}

		if ( 'yes' === get_option( 'woocommerce_hide_out_of_stock_items' ) ) {
			$vis_terms = function_exists( 'wc_get_product_visibility_term_ids' ) ? wc_get_product_visibility_term_ids() : array();
			if ( ! empty( $vis_terms['outofstock'] ) ) {
				$args['tax_query'][] = array(
					'taxonomy' => 'product_visibility',
					'field'    => 'term_taxonomy_id',
					'terms'    => array( (int) $vis_terms['outofstock'] ),
					'operator' => 'NOT IN',
				);
			}
		}

		return $this->apply_filters_to_query_args( $args, $filters, $skip_group );
	}

	/**
	 * Resolve catalog ordering args.
	 */
	public function resolve_ordering_args( $orderby_value ) {
		$orderby_value = strtolower( trim( (string) $orderby_value ) );
		switch ( $orderby_value ) {
			case 'price':
				return array( 'orderby' => 'meta_value_num ID', 'order' => 'ASC', 'meta_key' => '_price' );
			case 'price-desc':
				return array( 'orderby' => 'meta_value_num ID', 'order' => 'DESC', 'meta_key' => '_price' );
			case 'popularity':
				return array( 'orderby' => 'meta_value_num ID', 'order' => 'DESC', 'meta_key' => 'total_sales' );
			case 'rating':
				return array( 'orderby' => 'meta_value_num ID', 'order' => 'DESC', 'meta_key' => '_wc_average_rating' );
			case 'date':
				return array( 'orderby' => 'date ID', 'order' => 'DESC', 'meta_key' => '' );
			case 'rand':
				return array( 'orderby' => 'rand', 'order' => 'ASC', 'meta_key' => '' );
			case 'title':
				return array( 'orderby' => 'title', 'order' => 'ASC', 'meta_key' => '' );
			default:
				return array( 'orderby' => 'menu_order title', 'order' => 'ASC', 'meta_key' => '' );
		}
	}

	/**
	 * Get all Base Product IDs belonging to the current page context.
	 */
	public function get_base_product_ids( $context ) {
		$ver       = get_option( 'aurashop_catalog_ver', '1' );
		$cache_key = 'as_base_' . md5( wp_json_encode( $context ) . '_' . $ver );

		if ( isset( $this->base_ids_memo[ $cache_key ] ) ) {
			return $this->base_ids_memo[ $cache_key ];
		}

		$cached = get_transient( $cache_key );
		if ( is_array( $cached ) ) {
			$this->base_ids_memo[ $cache_key ] = $cached;
			return $cached;
		}

		$empty_filters                  = $this->parse_filters_from_request( array() );
		$args                           = $this->build_product_query_args( $context, $empty_filters );
		$args['fields']                 = 'ids';
		$args['posts_per_page']         = -1;
		$args['paged']                  = 1;
		$args['no_found_rows']          = true;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;

		$q   = new WP_Query( $args );
		$ids = ! empty( $q->posts ) ? array_map( 'absint', $q->posts ) : array();

		set_transient( $cache_key, $ids, 10 * MINUTE_IN_SECONDS );
		$this->base_ids_memo[ $cache_key ] = $ids;
		return $ids;
	}

	/**
	 * Get Filtered Product IDs matching context + active filters.
	 */
	public function get_filtered_product_ids( $context, $filters, $skip_group = '' ) {
		$args                           = $this->build_product_query_args( $context, $filters, array(), $skip_group );
		$args['fields']                 = 'ids';
		$args['posts_per_page']         = -1;
		$args['paged']                  = 1;
		$args['no_found_rows']          = true;
		$args['update_post_meta_cache'] = false;
		$args['update_post_term_cache'] = false;

		$q = new WP_Query( $args );
		return ! empty( $q->posts ) ? array_map( 'absint', $q->posts ) : array();
	}

	/**
	 * Build ALL Smart Dynamic Facets (Categories, Brands, Unified + Description-Extracted Attributes, Price, Status, Rating).
	 */
	public function build_smart_facets( $context, $active_filters, $filter_settings = array() ) {
		$memo_key = md5( wp_json_encode( array( $context, $active_filters, $filter_settings ) ) );
		if ( isset( $this->facets_memo[ $memo_key ] ) ) {
			return $this->facets_memo[ $memo_key ];
		}

		$i18n      = AuraShop_I18n::instance();
		$bridge    = AuraShop_WoodMart_Bridge::instance();
		$brand_tax = $bridge->get_brand_taxonomy();

		$base_ids = $this->get_base_product_ids( $context );
		$all_matching_ids = $this->has_any_filter_active( $active_filters )
			? $this->get_filtered_product_ids( $context, $active_filters )
			: $base_ids;

		$hide_empty_groups = ! isset( $filter_settings['hide_empty_attributes'] ) || 'yes' === $filter_settings['hide_empty_attributes'];
		$use_smart_extract = ! isset( $filter_settings['smart_extract_descriptions'] ) || 'yes' === $filter_settings['smart_extract_descriptions'];

		$price_bounds = $this->get_price_bounds_for_products( $base_ids );

		$facets = array(
			'total_base'     => count( $base_ids ),
			'total_filtered' => count( $all_matching_ids ),
			'price'          => array(
				'min_bound'   => $price_bounds['min'],
				'max_bound'   => $price_bounds['max'],
				'current_min' => null !== $active_filters['min_price'] ? $active_filters['min_price'] : $price_bounds['min'],
				'current_max' => null !== $active_filters['max_price'] ? $active_filters['max_price'] : $price_bounds['max'],
			),
			'categories'     => array(),
			'brands'         => array(),
			'attributes'     => array(),
			'tags'           => array(),
			'status'         => array(
				'in_stock' => array(
					'label'   => AuraShop_I18n::t( 'in_stock_only' ),
					'count'   => $this->count_instock_products(
						! empty( $active_filters['in_stock'] )
							? $this->get_filtered_product_ids( $context, $active_filters, 'in_stock' )
							: $all_matching_ids
					),
					'checked' => ! empty( $active_filters['in_stock'] ),
				),
				'on_sale'  => array(
					'label'   => AuraShop_I18n::t( 'on_sale_only' ),
					'count'   => $this->count_onsale_products(
						! empty( $active_filters['on_sale'] )
							? $this->get_filtered_product_ids( $context, $active_filters, 'on_sale' )
							: $all_matching_ids
					),
					'checked' => ! empty( $active_filters['on_sale'] ),
				),
				'featured' => array(
					'label'   => AuraShop_I18n::t( 'featured_only' ),
					'count'   => $this->count_featured_products(
						! empty( $active_filters['featured'] )
							? $this->get_filtered_product_ids( $context, $active_filters, 'featured' )
							: $all_matching_ids
					),
					'checked' => ! empty( $active_filters['featured'] ),
				),
			),
			'ratings'        => array(),
			'active_chips'   => array(),
		);

		if ( empty( $base_ids ) ) {
			return $facets;
		}

		// 1. Categories Facet (Hierarchical + Parent-Disambiguated + Always fetched if Quick Tabs are active!)
		if ( ! isset( $filter_settings['show_categories'] ) || 'yes' === $filter_settings['show_categories'] || ! empty( $filter_settings['want_quick_tabs'] ) ) {
			$cat_pool_ids = ! empty( $active_filters['categories'] )
				? $this->get_filtered_product_ids( $context, $active_filters, 'categories' )
				: $all_matching_ids;

			$parent_cat           = ( 'product_cat' === $context['taxonomy'] && $context['term_id'] > 0 ) ? (int) $context['term_id'] : 0;
			$facets['categories'] = $this->get_taxonomy_facet_items(
				'product_cat',
				$base_ids,
				$cat_pool_ids,
				$active_filters['categories'],
				array(
					'parent_of'    => $parent_cat,
					'hierarchical' => true,
				)
			);
		}

		// 2. Brands Facet
		if ( ! empty( $brand_tax ) && ( ! isset( $filter_settings['show_brands'] ) || 'yes' === $filter_settings['show_brands'] ) && $context['taxonomy'] !== $brand_tax ) {
			$brand_pool_ids   = ! empty( $active_filters['brands'] )
				? $this->get_filtered_product_ids( $context, $active_filters, 'brands' )
				: $all_matching_ids;
			$facets['brands'] = $this->get_taxonomy_facet_items(
				$brand_tax,
				$base_ids,
				$brand_pool_ids,
				$active_filters['brands'],
				array( 'detect_image' => true )
			);
		}

		// 3. Smart Product Features (Unified Attributes + Description-Extracted Specs + Cryptic '1,2,3' Resolved!)
		if ( ! isset( $filter_settings['show_attributes'] ) || 'yes' === $filter_settings['show_attributes'] ) {
			if ( $use_smart_extract ) {
				$facets['attributes'] = AuraShop_Smart_Extractor::instance()->get_smart_facets_for_pool(
					$base_ids,
					$all_matching_ids,
					$active_filters,
					$context,
					$filter_settings,
					$this
				);
			} else {
				// Legacy raw taxonomy mode (if smart extraction is explicitly turned off)
				$attr_taxonomies = function_exists( 'wc_get_attribute_taxonomies' ) ? wc_get_attribute_taxonomies() : array();
				foreach ( (array) $attr_taxonomies as $attr_obj ) {
					$attr_slug = $attr_obj->attribute_name;
					if ( preg_match( '/hoehe|hohe|height|breite|width|tiefe|gewicht|weight|masse|abmessung|durchmesser/i', $attr_slug ) ) {
						continue;
					}
					$taxonomy  = wc_attribute_taxonomy_name( $attr_slug );
					if ( $taxonomy === $brand_tax || $taxonomy === $context['taxonomy'] || ! taxonomy_exists( $taxonomy ) ) {
						continue;
					}
					$chosen_slugs = isset( $active_filters['attributes'][ $taxonomy ] ) ? $active_filters['attributes'][ $taxonomy ] : array();
					$attr_pool    = ! empty( $chosen_slugs ) ? $this->get_filtered_product_ids( $context, $active_filters, $taxonomy ) : $all_matching_ids;
					$items        = $this->get_attribute_facet_items( $taxonomy, $base_ids, $attr_pool, $chosen_slugs, 'color' === $attr_obj->attribute_type, 'image' === $attr_obj->attribute_type );
					if ( empty( $items ) && $hide_empty_groups ) {
						continue;
					}
					$facets['attributes'][ $taxonomy ] = array(
						'taxonomy'     => $taxonomy,
						'short_slug'   => $attr_slug,
						'param_name'   => 'filter_' . $attr_slug,
						'label'        => $i18n->get_taxonomy_label( $taxonomy ),
						'display_type' => 'checkbox',
						'items'        => $items,
					);
				}
			}
		}

		// 4. Tags
		if ( ! empty( $filter_settings['show_tags'] ) && 'yes' === $filter_settings['show_tags'] && 'product_tag' !== $context['taxonomy'] ) {
			$tag_pool_ids   = ! empty( $active_filters['tags'] )
				? $this->get_filtered_product_ids( $context, $active_filters, 'tags' )
				: $all_matching_ids;
			$facets['tags'] = $this->get_taxonomy_facet_items( 'product_tag', $base_ids, $tag_pool_ids, $active_filters['tags'] );
		}

		// 5. Customer Ratings
		if ( ! empty( $filter_settings['show_rating'] ) && 'yes' === $filter_settings['show_rating'] ) {
			$rating_pool       = ! empty( $active_filters['rating'] )
				? $this->get_filtered_product_ids( $context, $active_filters, 'rating' )
				: $all_matching_ids;
			$facets['ratings'] = $this->build_rating_facets( $rating_pool, $active_filters['rating'] );
		}

		// 5B. Unlimited Custom User Filter Groups (Meta Key, Custom Taxonomy, or Specific Attribute)
		$facets['custom_groups'] = array();
		if ( ! empty( $filter_settings['custom_filter_groups'] ) && is_array( $filter_settings['custom_filter_groups'] ) ) {
			$facets['custom_groups'] = $this->build_custom_filter_groups(
				$filter_settings['custom_filter_groups'],
				$base_ids,
				$all_matching_ids,
				$active_filters,
				$context
			);
		}

		// 6. Active Chips
		$facets['active_chips'] = $this->build_active_chips( $active_filters, $facets, $price_bounds );

		$this->facets_memo[ $memo_key ] = $facets;
		return $facets;
	}

	/**
	 * Build unlimited Custom User Filter Groups defined in the Smart Filter Elementor widget.
	 *
	 * @param array $groups           Repeater group definitions.
	 * @param int[] $base_ids         Base archive product IDs.
	 * @param int[] $all_matching_ids Filtered product IDs.
	 * @param array $active_filters   Normalized active filters.
	 * @param array $context          Page context.
	 * @return array
	 */
	private function build_custom_filter_groups( $groups, $base_ids, $all_matching_ids, $active_filters, $context ) {
		global $wpdb;
		$out   = array();
		$clean = array_values( array_unique( array_filter( array_map( 'absint', (array) $base_ids ) ) ) );
		if ( empty( $clean ) ) {
			return $out;
		}
		$ph = implode( ',', array_fill( 0, count( $clean ), '%d' ) );

		foreach ( $groups as $idx => $g ) {
			$source_type = isset( $g['source_type'] ) ? sanitize_key( $g['source_type'] ) : 'meta';
			$source_key  = isset( $g['source_key'] ) ? trim( (string) $g['source_key'] ) : '';
			$group_title = isset( $g['group_title'] ) ? trim( (string) $g['group_title'] ) : '';
			$disp_type   = isset( $g['display_type'] ) ? sanitize_key( $g['display_type'] ) : 'checkbox';

			if ( '' === $source_key ) {
				continue;
			}
			if ( '' === $group_title ) {
				$group_title = ucwords( str_replace( array( '_', '-' ), ' ', $source_key ) );
			}

			if ( 'taxonomy' === $source_type ) {
				$tax = sanitize_key( $source_key );
				if ( ! taxonomy_exists( $tax ) ) {
					continue;
				}
				$chosen = isset( $active_filters['custom_taxonomies'][ $tax ] ) ? $active_filters['custom_taxonomies'][ $tax ] : array();
				$pool   = ! empty( $chosen ) ? $this->get_filtered_product_ids( $context, $active_filters, 'tax_' . $tax ) : $all_matching_ids;
				$items  = $this->get_taxonomy_facet_items( $tax, $clean, $pool, $chosen, array() );
				if ( empty( $items ) ) {
					continue;
				}
				$out[] = array(
					'id'           => 'custom_tax_' . $tax . '_' . $idx,
					'param_name'   => 'as_tax_' . $tax,
					'label'        => $group_title,
					'display_type' => in_array( $disp_type, array( 'checkbox', 'button', 'color' ), true ) ? $disp_type : 'checkbox',
					'items'        => $items,
				);
			} else {
				// Post Meta Field Source (allows leading underscore like `_wsp_calories` or custom ACF field key)
				$mk     = preg_replace( '/[^a-zA-Z0-9_\-]/', '', $source_key );
				$mk_url = sanitize_key( $mk );
				$chosen = isset( $active_filters['meta_specs'][ $mk_url ] ) ? $active_filters['meta_specs'][ $mk_url ] : array();
				$pool   = ! empty( $chosen ) ? $this->get_filtered_product_ids( $context, $active_filters, 'meta_' . $mk_url ) : $all_matching_ids;
				$pool   = array_values( array_unique( array_filter( array_map( 'absint', (array) $pool ) ) ) );

				$params_base = array_merge( array( $mk ), $clean );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
				$base_vals = $wpdb->get_results(
					$wpdb->prepare(
						"SELECT meta_value, COUNT(DISTINCT post_id) AS cnt
						 FROM {$wpdb->postmeta}
						 WHERE meta_key = %s AND meta_value != '' AND post_id IN ({$ph})
						 GROUP BY meta_value
						 ORDER BY cnt DESC, meta_value ASC
						 LIMIT 40",
						$params_base
					)
				);
				if ( empty( $base_vals ) ) {
					continue;
				}

				$live_map = array();
				if ( ! empty( $pool ) ) {
					$p_ph   = implode( ',', array_fill( 0, count( $pool ), '%d' ) );
					$p_args = array_merge( array( $mk ), $pool );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
					$l_rows = $wpdb->get_results(
						$wpdb->prepare(
							"SELECT meta_value, COUNT(DISTINCT post_id) AS cnt
							 FROM {$wpdb->postmeta}
							 WHERE meta_key = %s AND meta_value != '' AND post_id IN ({$p_ph})
							 GROUP BY meta_value",
							$p_args
						)
					);
					foreach ( (array) $l_rows as $lr ) {
						$live_map[ (string) $lr->meta_value ] = (int) $lr->cnt;
					}
				}

				$items = array();
				foreach ( $base_vals as $bv ) {
					$val = trim( (string) $bv->meta_value );
					if ( '' === $val || strlen( $val ) > 64 || 0 === strpos( $val, 'a:' ) || 0 === strpos( $val, '{' ) ) {
						continue;
					}
					$items[] = array(
						'term_id' => 0,
						'slug'    => $val,
						'name'    => $val,
						'parent'  => 0,
						'count'   => isset( $live_map[ $val ] ) ? $live_map[ $val ] : 0,
						'checked' => in_array( $val, $chosen, true ),
						'color'   => '',
						'image'   => '',
					);
				}

				if ( empty( $items ) ) {
					continue;
				}

				$out[] = array(
					'id'           => 'custom_meta_' . $mk_url . '_' . $idx,
					'param_name'   => 'as_meta_' . $mk_url,
					'label'        => $group_title,
					'display_type' => in_array( $disp_type, array( 'checkbox', 'button' ), true ) ? $disp_type : 'checkbox',
					'items'        => $items,
				);
			}
		}

		return $out;
	}

	/**
	 * Check if any user filter is currently applied.
	 */
	public function has_any_filter_active( $filters ) {
		return ! empty( $filters['categories'] )
			|| ! empty( $filters['brands'] )
			|| ! empty( $filters['tags'] )
			|| ! empty( $filters['attributes'] )
			|| ! empty( $filters['smart_specs'] )
			|| ! empty( $filters['meta_specs'] )
			|| ! empty( $filters['custom_taxonomies'] )
			|| null !== $filters['min_price']
			|| null !== $filters['max_price']
			|| ! empty( $filters['in_stock'] )
			|| ! empty( $filters['on_sale'] )
			|| ! empty( $filters['featured'] )
			|| ! empty( $filters['rating'] )
			|| '' !== (string) $filters['search'];
	}

	/**
	 * Build facet items + live product counts for Categories, Brands, Tags.
	 * Disambiguates identically named subcategories (e.g. 'Silberschmuck › Anhänger' vs 'Edelstahlschmuck › Anhänger')!
	 */
	private function get_taxonomy_facet_items( $taxonomy, $base_ids, $filtered_ids, $selected_slugs = array(), $opts = array() ) {
		$i18n = AuraShop_I18n::instance();

		$base_counts = $this->count_terms_for_products( $taxonomy, $base_ids, ! empty( $opts['hierarchical'] ) );
		if ( empty( $base_counts ) ) {
			return array();
		}

		$live_counts = ( $base_ids === $filtered_ids )
			? $base_counts
			: $this->count_terms_for_products( $taxonomy, $filtered_ids, ! empty( $opts['hierarchical'] ) );

		$term_args = array(
			'taxonomy'   => $taxonomy,
			'include'    => array_keys( $base_counts ),
			'hide_empty' => false,
			'orderby'    => 'menu_order',
			'order'      => 'ASC',
		);

		if ( ! empty( $opts['parent_of'] ) ) {
			$children = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'parent'     => (int) $opts['parent_of'],
					'hide_empty' => true,
					'fields'     => 'ids',
				)
			);
			if ( ! is_wp_error( $children ) && ! empty( $children ) ) {
				$term_args['parent'] = (int) $opts['parent_of'];
			}
		}

		$terms = get_terms( $term_args );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		// Build map of term_id => term for parent lookup & duplicate-name disambiguation!
		$by_id      = array();
		$name_freq  = array();
		foreach ( $terms as $t ) {
			$by_id[ (int) $t->term_id ] = $t;
			$n_key                      = mb_strtolower( trim( $t->name ), 'UTF-8' );
			$name_freq[ $n_key ]        = isset( $name_freq[ $n_key ] ) ? $name_freq[ $n_key ] + 1 : 1;
		}

		// Order hierarchically if product_cat so children appear right under their parent!
		if ( ! empty( $opts['hierarchical'] ) && empty( $opts['parent_of'] ) ) {
			$terms = $this->sort_terms_hierarchically( $terms );
		}

		$items = array();
		foreach ( $terms as $term ) {
			$tid     = (int) $term->term_id;
			$checked = in_array( $term->slug, $selected_slugs, true );
			$count   = isset( $live_counts[ $tid ] ) ? (int) $live_counts[ $tid ] : 0;

			// Skip bare numeric junk terms or WooCommerce Uncategorized/Beschreibung placeholders
			if ( preg_match( '/^\d+$/', trim( $term->name ) ) || in_array( strtolower( $term->slug ), array( 'uncategorized', 'unkategorisiert', 'beschreibung', 'ohne-kategorie' ), true ) ) {
				continue;
			}

			$display_name = $term->name;
			$depth        = isset( $term->_as_depth ) ? (int) $term->_as_depth : 0;

			// If two subcategories share the exact same name (like 'Anhänger' or 'Armbänder') and parent isn't immediately obvious in search
			$n_key = mb_strtolower( trim( $term->name ), 'UTF-8' );
			if ( ! empty( $name_freq[ $n_key ] ) && $name_freq[ $n_key ] > 1 && $term->parent > 0 ) {
				$parent_term = isset( $by_id[ (int) $term->parent ] ) ? $by_id[ (int) $term->parent ] : get_term( (int) $term->parent, $taxonomy );
				if ( $parent_term && ! is_wp_error( $parent_term ) ) {
					$display_name = $parent_term->name . ' › ' . $term->name;
				}
			}

			$items[] = array(
				'term_id' => $tid,
				'slug'    => $term->slug,
				'name'    => $display_name,
				'parent'  => (int) $term->parent,
				'depth'   => $depth,
				'count'   => $count,
				'checked' => $checked,
				'image'   => ! empty( $opts['detect_image'] ) ? $i18n->resolve_term_image( $term ) : '',
				'color'   => '',
			);
		}

		return $items;
	}

	/**
	 * Sort flat array of WP_Term objects into hierarchical tree order with `_as_depth` metadata.
	 *
	 * @param WP_Term[] $terms Terms list.
	 * @return WP_Term[]
	 */
	private function sort_terms_hierarchically( $terms ) {
		$by_id    = array();
		$children = array();
		foreach ( $terms as $t ) {
			$by_id[ (int) $t->term_id ] = $t;
		}
		$roots = array();
		foreach ( $terms as $t ) {
			$pid = (int) $t->parent;
			if ( $pid > 0 && isset( $by_id[ $pid ] ) ) {
				$children[ $pid ][] = $t;
			} else {
				$roots[] = $t;
			}
		}

		$ordered = array();
		$walk    = function ( $node, $depth ) use ( &$walk, &$ordered, &$children ) {
			$node->_as_depth = $depth;
			$ordered[]       = $node;
			$nid             = (int) $node->term_id;
			if ( ! empty( $children[ $nid ] ) ) {
				foreach ( $children[ $nid ] as $ch ) {
					$walk( $ch, $depth + 1 );
				}
			}
		};

		foreach ( $roots as $r ) {
			$walk( $r, 0 );
		}

		return $ordered;
	}

	/**
	 * Legacy raw attribute facet builder.
	 */
	private function get_attribute_facet_items( $taxonomy, $base_ids, $filtered_ids, $selected_slugs, $is_color_attr, $is_image_attr ) {
		$i18n        = AuraShop_I18n::instance();
		$base_counts = $this->count_attribute_terms_for_products( $taxonomy, $base_ids );
		if ( empty( $base_counts ) ) {
			return array();
		}
		$live_counts = ( $base_ids === $filtered_ids ) ? $base_counts : $this->count_attribute_terms_for_products( $taxonomy, $filtered_ids );
		$terms       = get_terms( array( 'taxonomy' => $taxonomy, 'include' => array_keys( $base_counts ), 'hide_empty' => false ) );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}
		$items = array();
		foreach ( $terms as $term ) {
			if ( preg_match( '/^\d+$/', trim( $term->name ) ) ) {
				continue;
			}
			$tid     = (int) $term->term_id;
			$color   = $i18n->resolve_term_color( $term, $is_color_attr );
			$image   = ( $is_image_attr || empty( $color ) ) ? $i18n->resolve_term_image( $term ) : '';
			$items[] = array(
				'term_id' => $tid,
				'slug'    => $term->slug,
				'name'    => $term->name,
				'parent'  => 0,
				'count'   => isset( $live_counts[ $tid ] ) ? (int) $live_counts[ $tid ] : 0,
				'checked' => in_array( $term->slug, $selected_slugs, true ),
				'color'   => $color,
				'image'   => $image,
			);
		}
		return $items;
	}

	/**
	 * Count distinct products per term.
	 */
	private function count_terms_for_products( $taxonomy, $product_ids, $hierarchical = false ) {
		global $wpdb;
		$clean_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
		if ( empty( $clean_ids ) ) {
			return array();
		}

		$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );
		$params       = array_merge( array( $taxonomy ), $clean_ids );

		if ( ! $hierarchical ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$rows   = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT tt.term_id, COUNT(DISTINCT tr.object_id) AS cnt
					 FROM {$wpdb->term_relationships} AS tr
					 INNER JOIN {$wpdb->term_taxonomy} AS tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
					 WHERE tt.taxonomy = %s AND tr.object_id IN ({$placeholders})
					 GROUP BY tt.term_id",
					$params
				)
			);
			$counts = array();
			foreach ( (array) $rows as $row ) {
				$counts[ (int) $row->term_id ] = (int) $row->cnt;
			}
			return $counts;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$pairs = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT tt.term_id, tr.object_id
				 FROM {$wpdb->term_relationships} AS tr
				 INNER JOIN {$wpdb->term_taxonomy} AS tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
				 WHERE tt.taxonomy = %s AND tr.object_id IN ({$placeholders})",
				$params
			)
		);

		if ( empty( $pairs ) ) {
			return array();
		}

		$term_products = array();
		$ancestors_map = array();

		foreach ( $pairs as $pair ) {
			$tid                           = (int) $pair->term_id;
			$pid                           = (int) $pair->object_id;
			$term_products[ $tid ][ $pid ] = true;

			if ( ! isset( $ancestors_map[ $tid ] ) ) {
				$ancestors_map[ $tid ] = get_ancestors( $tid, $taxonomy, 'taxonomy' );
			}
			foreach ( $ancestors_map[ $tid ] as $anc_id ) {
				$term_products[ (int) $anc_id ][ $pid ] = true;
			}
		}

		$counts = array();
		foreach ( $term_products as $tid => $pid_set ) {
			$counts[ $tid ] = count( $pid_set );
		}
		return $counts;
	}

	/**
	 * Count attribute terms.
	 */
	private function count_attribute_terms_for_products( $taxonomy, $product_ids ) {
		global $wpdb;
		$clean_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
		if ( empty( $clean_ids ) ) {
			return array();
		}
		if ( $this->is_attribute_lookup_available() ) {
			$table        = $wpdb->prefix . 'wc_product_attributes_lookup';
			$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );
			$params       = array_merge( array( $taxonomy ), $clean_ids );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT term_id, COUNT(DISTINCT product_or_parent_id) AS cnt FROM {$table} WHERE taxonomy = %s AND product_or_parent_id IN ({$placeholders}) GROUP BY term_id",
					$params
				)
			);
			if ( ! empty( $rows ) ) {
				$counts = array();
				foreach ( $rows as $row ) {
					$counts[ (int) $row->term_id ] = (int) $row->cnt;
				}
				return $counts;
			}
		}
		return $this->count_terms_for_products( $taxonomy, $clean_ids, false );
	}

	/**
	 * Check attribute lookup table availability.
	 */
	public function is_attribute_lookup_available() {
		if ( null !== $this->has_attr_lookup_table ) {
			return $this->has_attr_lookup_table;
		}
		global $wpdb;
		if ( 'yes' !== get_option( 'woocommerce_attribute_lookup_enabled', 'yes' ) ) {
			$this->has_attr_lookup_table = false;
			return false;
		}
		$table = $wpdb->prefix . 'wc_product_attributes_lookup';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			$this->has_attr_lookup_table = false;
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$has_row                     = (int) $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" );
		$this->has_attr_lookup_table = ( 1 === $has_row );
		return $this->has_attr_lookup_table;
	}

	/**
	 * Query lookup table.
	 */
	private function get_product_ids_from_attr_lookup( $taxonomy, $slugs, $require_stock = false ) {
		global $wpdb;
		$terms = get_terms( array( 'taxonomy' => $taxonomy, 'slug' => $slugs, 'hide_empty' => false, 'fields' => 'ids' ) );
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}
		$clean_tids   = array_values( array_unique( array_filter( array_map( 'absint', (array) $terms ) ) ) );
		if ( empty( $clean_tids ) ) {
			return array();
		}
		$placeholders = implode( ',', array_fill( 0, count( $clean_tids ), '%d' ) );
		$params       = array_merge( array( $taxonomy ), $clean_tids );
		$table        = $wpdb->prefix . 'wc_product_attributes_lookup';
		$stock_sql    = $require_stock ? ' AND in_stock = 1' : '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT product_or_parent_id FROM {$table} WHERE taxonomy = %s AND term_id IN ({$placeholders}){$stock_sql}", $params ) );
		return ! empty( $ids ) ? array_map( 'absint', $ids ) : array();
	}

	/**
	 * Compute price bounds.
	 */
	public function get_price_bounds_for_products( $product_ids ) {
		global $wpdb;
		$clean_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
		if ( empty( $clean_ids ) ) {
			return array( 'min' => 0.0, 'max' => 1000.0 );
		}
		$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );
		$table        = $wpdb->wc_product_meta_lookup;
		if ( ! empty( $table ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT MIN(min_price) AS min_p, MAX(max_price) AS max_p FROM {$table} WHERE product_id IN ({$placeholders}) AND max_price > 0", $clean_ids ) );
			if ( $row && null !== $row->max_p ) {
				$min = floor( max( 0, (float) $row->min_p ) );
				$max = ceil( (float) $row->max_p );
				if ( $max <= $min ) {
					$max = $min + 100;
				}
				return array( 'min' => (float) $min, 'max' => (float) $max );
			}
		}

		// Fallback to postmeta `_price` (including variations) if wc_product_meta_lookup is un-indexed.
		$pm_params = array_merge( $clean_ids, $clean_ids );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$pm_row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT MIN(CAST(pm.meta_value AS DECIMAL(19,4))) AS min_p, MAX(CAST(pm.meta_value AS DECIMAL(19,4))) AS max_p
				 FROM {$wpdb->postmeta} AS pm
				 INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id
				 WHERE pm.meta_key = '_price'
				   AND pm.meta_value != ''
				   AND CAST(pm.meta_value AS DECIMAL(19,4)) > 0
				   AND ( p.ID IN ({$placeholders}) OR ( p.post_type = 'product_variation' AND p.post_parent IN ({$placeholders}) ) )",
				$pm_params
			)
		);
		if ( $pm_row && null !== $pm_row->max_p ) {
			$min = floor( max( 0, (float) $pm_row->min_p ) );
			$max = ceil( (float) $pm_row->max_p );
			if ( $max <= $min ) {
				$max = $min + 100;
			}
			return array( 'min' => (float) $min, 'max' => (float) $max );
		}
		return array( 'min' => 0.0, 'max' => 1000.0 );
	}

	/**
	 * Query product IDs by price range.
	 */
	private function get_product_ids_by_price_range( $min, $max ) {
		global $wpdb;
		$table = $wpdb->wc_product_meta_lookup;
		if ( ! empty( $table ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			$has_lookup = (int) $wpdb->get_var( "SELECT 1 FROM {$table} WHERE max_price IS NOT NULL LIMIT 1" );
			if ( 1 === $has_lookup ) {
				$where  = array();
				$params = array();
				if ( null !== $min ) {
					$where[]  = 'max_price >= %f';
					$params[] = (float) $min;
				}
				if ( null !== $max ) {
					$where[]  = 'min_price <= %f';
					$params[] = (float) $max;
				}
				if ( empty( $where ) ) {
					return array();
				}
				$where_sql = implode( ' AND ', $where );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT product_id FROM {$table} WHERE {$where_sql}", $params ) );
				if ( ! empty( $ids ) ) {
					return array_map( 'absint', $ids );
				}
			}
		}

		// Fallback to `_price` postmeta (parent products + variations) when lookup table is empty/stale.
		$pm_where  = array( "pm.meta_key = '_price'", "pm.meta_value != ''" );
		$pm_params = array();
		if ( null !== $min ) {
			$pm_where[]  = 'CAST(pm.meta_value AS DECIMAL(19,4)) >= %f';
			$pm_params[] = (float) $min;
		}
		if ( null !== $max ) {
			$pm_where[]  = 'CAST(pm.meta_value AS DECIMAL(19,4)) <= %f';
			$pm_params[] = (float) $max;
		}
		$pm_sql = implode( ' AND ', $pm_where );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$pm_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT IF(p.post_type = 'product_variation' AND p.post_parent > 0, p.post_parent, p.ID) AS pid
				 FROM {$wpdb->postmeta} AS pm
				 INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id
				 WHERE p.post_status = 'publish' AND p.post_type IN ('product', 'product_variation') AND {$pm_sql}",
				$pm_params
			)
		);
		return ! empty( $pm_ids ) ? array_map( 'absint', $pm_ids ) : array();
	}

	/**
	 * Count in-stock products.
	 */
	private function count_instock_products( $product_ids ) {
		global $wpdb;
		$clean_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
		if ( empty( $clean_ids ) ) {
			return 0;
		}
		$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );
		$table        = $wpdb->wc_product_meta_lookup;
		if ( ! empty( $table ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(product_id) FROM {$table} WHERE product_id IN ({$placeholders}) AND stock_status = 'instock'", $clean_ids ) );
		}
		return count( $clean_ids );
	}

	/**
	 * Count on-sale products.
	 */
	private function count_onsale_products( $product_ids ) {
		if ( empty( $product_ids ) || ! function_exists( 'wc_get_product_ids_on_sale' ) ) {
			return 0;
		}
		$sale_ids = array_map( 'absint', (array) wc_get_product_ids_on_sale() );
		return count( array_intersect( $product_ids, $sale_ids ) );
	}

	/**
	 * Count featured products.
	 */
	private function count_featured_products( $product_ids ) {
		if ( empty( $product_ids ) || ! function_exists( 'wc_get_featured_product_ids' ) ) {
			return 0;
		}
		$feat_ids = array_map( 'absint', (array) wc_get_featured_product_ids() );
		return count( array_intersect( $product_ids, $feat_ids ) );
	}

	/**
	 * Build customer rating facets.
	 */
	private function build_rating_facets( $product_ids, $selected_stars = array() ) {
		global $wpdb;
		$out       = array();
		$clean_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $product_ids ) ) ) );
		if ( empty( $clean_ids ) || empty( $wpdb->wc_product_meta_lookup ) ) {
			return $out;
		}
		$placeholders = implode( ',', array_fill( 0, count( $clean_ids ), '%d' ) );
		$table        = $wpdb->wc_product_meta_lookup;
		foreach ( array( 4, 3, 2 ) as $star ) {
			$params = array_merge( $clean_ids, array( (float) $star ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
			$cnt = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(product_id) FROM {$table} WHERE product_id IN ({$placeholders}) AND average_rating >= %f", $params ) );
			if ( $cnt > 0 || in_array( $star, $selected_stars, true ) ) {
				$out[] = array(
					'stars'   => $star,
					'count'   => $cnt,
					'checked' => in_array( $star, $selected_stars, true ),
				);
			}
		}
		return $out;
	}

	/**
	 * Build structured array of removable Active Filter Chips.
	 */
	public function build_active_chips( $active_filters, $facets, $price_bounds ) {
		$chips = array();

		if ( ! empty( $active_filters['search'] ) ) {
			$chips[] = array(
				'type'  => 'search',
				'key'   => 'as_search',
				'value' => $active_filters['search'],
				'label' => '«' . $active_filters['search'] . '»',
			);
		}

		foreach ( $facets['categories'] as $item ) {
			if ( ! empty( $item['checked'] ) ) {
				$chips[] = array(
					'type'  => 'categories',
					'key'   => 'as_cat',
					'value' => $item['slug'],
					'label' => $item['name'],
				);
			}
		}

		foreach ( $facets['brands'] as $item ) {
			if ( ! empty( $item['checked'] ) ) {
				$chips[] = array(
					'type'  => 'brands',
					'key'   => 'as_brand',
					'value' => $item['slug'],
					'label' => $item['name'],
				);
			}
		}

		foreach ( $facets['attributes'] as $taxonomy => $group ) {
			$param_key = ! empty( $group['param_name'] ) ? $group['param_name'] : 'filter_' . $group['short_slug'];
			foreach ( $group['items'] as $item ) {
				if ( ! empty( $item['checked'] ) ) {
					$chips[] = array(
						'type'  => 'attribute',
						'key'   => $param_key,
						'tax'   => $taxonomy,
						'value' => $item['slug'],
						'label' => $group['label'] . ': ' . $item['name'],
						'color' => $item['color'],
					);
				}
			}
		}

		foreach ( $facets['tags'] as $item ) {
			if ( ! empty( $item['checked'] ) ) {
				$chips[] = array(
					'type'  => 'tags',
					'key'   => 'as_tag',
					'value' => $item['slug'],
					'label' => '#' . $item['name'],
				);
			}
		}

		$has_min = null !== $active_filters['min_price'] && $active_filters['min_price'] > $price_bounds['min'];
		$has_max = null !== $active_filters['max_price'] && $active_filters['max_price'] < $price_bounds['max'];
		if ( $has_min || $has_max ) {
			$min_txt = \WSP_Elementor_Product\Plugin::clean_price_text( (string) wc_price( null !== $active_filters['min_price'] ? $active_filters['min_price'] : $price_bounds['min'] ) );
			$max_txt = \WSP_Elementor_Product\Plugin::clean_price_text( (string) wc_price( null !== $active_filters['max_price'] ? $active_filters['max_price'] : $price_bounds['max'] ) );
			$chips[] = array(
				'type'  => 'price',
				'key'   => 'price',
				'value' => 'reset',
				'label' => $min_txt . ' – ' . $max_txt,
			);
		}

		if ( ! empty( $active_filters['in_stock'] ) ) {
			$chips[] = array(
				'type'  => 'in_stock',
				'key'   => 'in_stock',
				'value' => '1',
				'label' => AuraShop_I18n::t( 'in_stock_only' ),
			);
		}

		if ( ! empty( $active_filters['on_sale'] ) ) {
			$chips[] = array(
				'type'  => 'on_sale',
				'key'   => 'on_sale',
				'value' => '1',
				'label' => AuraShop_I18n::t( 'on_sale_only' ),
			);
		}

		if ( ! empty( $active_filters['featured'] ) ) {
			$chips[] = array(
				'type'  => 'featured',
				'key'   => 'featured',
				'value' => '1',
				'label' => AuraShop_I18n::t( 'featured_only' ),
			);
		}

		if ( ! empty( $active_filters['rating'] ) ) {
			$min_r   = min( $active_filters['rating'] );
			$chips[] = array(
				'type'  => 'rating',
				'key'   => 'rating_filter',
				'value' => (string) $min_r,
				'label' => $min_r . '★ ' . AuraShop_I18n::t( 'and_up' ),
			);
		}

		if ( ! empty( $facets['custom_groups'] ) && is_array( $facets['custom_groups'] ) ) {
			foreach ( $facets['custom_groups'] as $cg ) {
				foreach ( (array) $cg['items'] as $item ) {
					if ( ! empty( $item['checked'] ) ) {
						$chips[] = array(
							'type'  => 'custom',
							'key'   => $cg['param_name'],
							'value' => $item['slug'],
							'label' => $cg['label'] . ': ' . $item['name'],
						);
					}
				}
			}
		}

		return $chips;
	}
}
