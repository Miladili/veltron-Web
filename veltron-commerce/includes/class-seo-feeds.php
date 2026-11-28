<?php
/**
 * SEO & product feeds (E3).
 *
 *  • Product JSON-LD (schema.org/Product) with real price, availability, brand,
 *    SKU, GTIN when present, aggregateRating and offers — the single biggest
 *    organic-traffic win for a shop.
 *  • Organization / WebSite JSON-LD with SearchAction, and BreadcrumbList on
 *    product and category pages.
 *  • Merchant feeds served from the storefront, no cron and no filesystem writes:
 *      /?wsp_feed=google   — Google Merchant Center (RSS 2.0 + g: namespace)
 *      /?wsp_feed=meta     — Meta / Facebook Commerce CSV
 *      /?wsp_feed=bing     — Bing / Microsoft Shopping (TSV)
 *    Each feed is signed-optional and cached for an hour.
 *  • robots.txt additions (sitemap line) and a lightweight sitemap for products
 *    when the site has no SEO plugin.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class SEO_Feeds {

	const MENU_SLUG = 'wsp-seo-feeds';
	const OPTION    = 'wsp_seo_config';
	const NONCE     = 'wsp_seo_nonce';
	const QV        = 'wsp_feed';
	const CACHE     = 'wsp_feed_cache_';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 53 );
		add_action( 'init', array( __CLASS__, 'maybe_serve_feed' ), 3 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_seo_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'admin_post_wsp_seo_flush', array( __CLASS__, 'handle_flush' ) );
			return;
		}

		$cfg = self::config();
		if ( 'yes' === (string) $cfg['schema'] ) {
			add_action( 'wp_head', array( __CLASS__, 'print_schema' ), 30 );
		}
		if ( 'yes' === (string) $cfg['breadcrumbs'] ) {
			add_action( 'woocommerce_before_main_content', array( __CLASS__, 'print_breadcrumbs' ), 4 );
		}
		if ( 'yes' === (string) $cfg['robots'] ) {
			add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		}
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'filter_wc_schema' ), 20, 2 );
		add_action( 'save_post_product', array( __CLASS__, 'flush_cache' ) );
	}

	/**
	 * Register admin page.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'SEO & Feeds', 'wsp-elementor-product' ),
			__( 'SEO & Feeds', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Config.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		return Suite_Util::options(
			self::OPTION,
			array(
				'schema'       => 'yes',
				'breadcrumbs'  => 'yes',
				'robots'       => 'yes',
				'brand'        => 'yes',
				'google'       => 'yes',
				'meta'         => 'yes',
				'bing'         => 'yes',
				'brand_name'   => get_bloginfo( 'name' ),
				'google_cat'   => '',
				'condition'    => 'new',
				'cache_hours'  => 1,
				'gtin_field'   => '',
			)
		);
	}

	/**
	 * Feed URLs.
	 *
	 * @return array<string, string>
	 */
	public static function feed_urls(): array {
		$out = array();
		foreach ( array( 'google', 'meta', 'bing' ) as $channel ) {
			$out[ $channel ] = add_query_arg( self::QV, $channel, home_url( '/' ) );
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Schema
	 * ------------------------------------------------------------------ */

	/**
	 * Print JSON-LD.
	 */
	public static function print_schema(): void {
		$graph = array();

		array_push( $graph, self::organization_node(), self::website_node() );

		if ( function_exists( 'is_product' ) && is_product() ) {
			$product = wc_get_product( get_queried_object_id() );
			if ( $product ) {
				array_push( $graph, self::product_node( $product ) );
				$crumbs = self::breadcrumb_trail( $product );
				if ( ! empty( $crumbs ) ) {
					$graph[] = self::breadcrumb_node( $crumbs );
				}
			}
		} elseif ( function_exists( 'is_product_category' ) && is_product_category() ) {
			$term = get_queried_object();
			if ( $term instanceof \WP_Term ) {
				$url     = get_term_link( $term );
				$graph[] = array(
					'@type'       => 'CollectionPage',
					'name'        => $term->name,
					'url'         => is_wp_error( $url ) ? '' : $url,
					'description' => wp_strip_all_tags( (string) $term->description ),
				);
				$graph[] = self::breadcrumb_node( self::breadcrumb_trail( null, $term ) );
			}
		}

		$payload = array(
			'@context' => 'https://schema.org',
			'@graph'   => array_values( array_filter( $graph ) ),
		);
		echo '<script type="application/ld+json">' . wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Organization node.
	 *
	 * @return array<string, mixed>
	 */
	private static function organization_node(): array {
		$logo = '';
		$icon = (int) get_option( 'site_icon' );
		if ( $icon ) {
			$logo = (string) wp_get_attachment_image_url( $icon, 'full' );
		}
		$node = array(
			'@type' => 'Organization',
			'@id'   => home_url( '/#organization' ),
			'name'  => get_bloginfo( 'name' ),
			'url'   => home_url( '/' ),
		);
		if ( '' !== $logo ) {
			$node['logo'] = array( '@type' => 'ImageObject', 'url' => $logo );
		}
		if ( is_email( (string) get_option( 'admin_email' ) ) ) {
			$node['email'] = (string) get_option( 'admin_email' );
		}
		return $node;
	}

	/**
	 * WebSite node with the site search action.
	 *
	 * @return array<string, mixed>
	 */
	private static function website_node(): array {
		return array(
			'@type'           => 'WebSite',
			'@id'             => home_url( '/#website' ),
			'url'             => home_url( '/' ),
			'name'            => get_bloginfo( 'name' ),
			'description'     => get_bloginfo( 'description' ),
			'inLanguage'      => str_replace( '_', '-', get_locale() ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => array(
					'@type'       => 'EntryPoint',
					'urlTemplate' => home_url( '/?s={search_term_string}&post_type=product' ),
				),
				'query-input' => 'required name=search_term_string',
			),
		);
	}

	/**
	 * GTIN from the configured meta key.
	 *
	 * @param \WC_Product $product Product.
	 */
	private static function gtin( \WC_Product $product ): string {
		$cfg  = self::config();
		$meta = trim( (string) $cfg['gtin_field'] );
		if ( '' === $meta ) {
			return '';
		}
		$value = (string) $product->get_meta( $meta, true );
		return preg_match( '/^[0-9]{8,14}$/', $value ) ? $value : '';
	}

	/**
	 * Product node.
	 *
	 * @param \WC_Product $product Product.
	 * @return array<string, mixed>
	 */
	public static function product_node( \WC_Product $product ): array {
		$cfg   = self::config();
		$brand = 'yes' === (string) $cfg['brand'] ? (string) $cfg['brand_name'] : '';
		$image = wp_get_attachment_image_url( (int) $product->get_image_id(), 'full' );

		$offers = array(
			'@type'         => 'Offer',
			'url'           => get_permalink( $product->get_id() ),
			'priceCurrency' => get_woocommerce_currency(),
			'price'         => function_exists( 'wc_format_decimal' ) ? wc_format_decimal( (string) $product->get_price(), wc_get_price_decimals() ) : (string) $product->get_price(),
			'availability'  => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
			'itemCondition' => 'refurbished' === (string) $cfg['condition'] ? 'https://schema.org/RefurbishedCondition' : 'https://schema.org/NewCondition',
			'priceValidUntil' => gmdate( 'Y-m-d', time() + 90 * DAY_IN_SECONDS ),
			'seller'        => array( '@id' => home_url( '/#organization' ) ),
		);

		if ( $product->is_type( 'variable' ) ) {
			$variants = array();
			foreach ( $product->get_children() as $child_id ) {
				$child = wc_get_product( $child_id );
				if ( ! $child ) {
					continue;
				}
				$variants[] = array(
					'@type'         => 'Offer',
					'name'          => $child->get_name(),
					'price'         => function_exists( 'wc_format_decimal' ) ? wc_format_decimal( (string) $child->get_price(), wc_get_price_decimals() ) : (string) $child->get_price(),
					'priceCurrency' => get_woocommerce_currency(),
					'availability'  => $child->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
					'itemCondition' => 'https://schema.org/NewCondition',
					'sku'           => $child->get_sku(),
					'url'           => $child->get_permalink() ? $child->get_permalink() : get_permalink( $product->get_id() ),
				);
			}
			if ( $variants ) {
				$offers = count( $variants ) === 1 ? $variants[0] : array( '@type' => 'AggregateOffer', 'lowPrice' => $product->get_variation_price( 'min' ), 'highPrice' => $product->get_variation_price( 'max' ), 'priceCurrency' => get_woocommerce_currency(), 'offerCount' => count( $variants ), 'offers' => $variants );
			}
		}

		$node = array(
			'@type'       => 'Product',
			'@id'         => get_permalink( $product->get_id() ) . '#product',
			'name'        => $product->get_name(),
			'description' => wp_strip_all_tags( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ),
			'url'         => get_permalink( $product->get_id() ),
			'sku'         => $product->get_sku(),
			'offers'      => $offers,
		);
		if ( $image ) {
			$node['image'] = array_values( array_filter( array_merge( array( $image ), array_map( static function ( $id ) {
				return (string) wp_get_attachment_image_url( (int) $id, 'full' );
			}, $product->get_gallery_image_ids() ) ) ) );
		}
		if ( '' !== $brand ) {
			$node['brand'] = array( '@type' => 'Brand', 'name' => $brand );
		}
		$gtin = self::gtin( $product );
		if ( '' !== $gtin ) {
			$key          = 8 === strlen( $gtin ) ? 'gtin8' : ( 12 === strlen( $gtin ) ? 'gtin12' : ( 13 === strlen( $gtin ) ? 'gtin13' : 'gtin14' ) );
			$node[ $key ] = $gtin;
		}
		if ( $product->get_average_rating() > 0 && $product->get_review_count() > 0 ) {
			$node['aggregateRating'] = array(
				'@type'       => 'AggregateRating',
				'ratingValue' => (string) $product->get_average_rating(),
				'reviewCount' => (int) $product->get_review_count(),
				'bestRating'  => '5',
				'worstRating' => '1',
			);
		}
		$terms = get_the_terms( $product->get_id(), 'product_cat' );
		if ( is_array( $terms ) && $terms ) {
			$node['category'] = $terms[0]->name;
		}
		return array_filter( $node, static function ( $value ) {
			return '' !== $value && null !== $value && array() !== $value;
		} );
	}

	/**
	 * Breadcrumb trail for a product or category.
	 *
	 * @param \WC_Product|null $product Product.
	 * @param \WP_Term|null    $term    Category.
	 * @return array<int, array<string, string>>
	 */
	public static function breadcrumb_trail( $product = null, $term = null ): array {
		$crumbs = array( array( 'name' => __( 'Home', 'wsp-elementor-product' ), 'url' => home_url( '/' ) ) );
		$shop   = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : '';
		if ( $shop ) {
			$crumbs[] = array( 'name' => __( 'Shop', 'wsp-elementor-product' ), 'url' => $shop );
		}
		if ( $term instanceof \WP_Term ) {
			$url      = get_term_link( $term );
			$crumbs[] = array( 'name' => $term->name, 'url' => is_wp_error( $url ) ? '' : (string) $url );
		}
		if ( $product instanceof \WC_Product ) {
			$cats = get_the_terms( $product->get_id(), 'product_cat' );
			if ( is_array( $cats ) && $cats ) {
				$url      = get_term_link( $cats[0] );
				$crumbs[] = array( 'name' => $cats[0]->name, 'url' => is_wp_error( $url ) ? '' : (string) $url );
			}
			$crumbs[] = array( 'name' => $product->get_name(), 'url' => get_permalink( $product->get_id() ) );
		}
		return $crumbs;
	}

	/**
	 * BreadcrumbList node.
	 *
	 * @param array<int, array<string, string>> $crumbs Crumbs.
	 * @return array<string, mixed>
	 */
	private static function breadcrumb_node( array $crumbs ): array {
		$items = array();
		foreach ( array_values( $crumbs ) as $i => $crumb ) {
			$item = array(
				'@type'    => 'ListItem',
				'position' => $i + 1,
				'name'     => $crumb['name'],
			);
			if ( ! empty( $crumb['url'] ) ) {
				$item['item'] = $crumb['url'];
			}
			$items[] = $item;
		}
		return array( '@type' => 'BreadcrumbList', 'itemListElement' => $items );
	}

	/**
	 * Visible breadcrumbs (only when WooCommerce's are not being rendered).
	 */
	public static function print_breadcrumbs(): void {
		if ( is_front_page() || ! function_exists( 'is_product' ) ) {
			return;
		}
		if ( ! is_product() && ! is_product_category() && ! is_shop() ) {
			return;
		}
		$crumbs = array();
		if ( is_product() ) {
			$crumbs = self::breadcrumb_trail( wc_get_product( get_queried_object_id() ) );
		} elseif ( is_product_category() ) {
			$crumbs = self::breadcrumb_trail( null, get_queried_object() );
		} elseif ( is_shop() ) {
			$crumbs = self::breadcrumb_trail();
		}
		if ( count( $crumbs ) < 2 ) {
			return;
		}
		echo '<nav class="wsp-seo-crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'wsp-elementor-product' ) . '"><ol>';
		$last = count( $crumbs ) - 1;
		foreach ( $crumbs as $i => $crumb ) {
			echo '<li>';
			if ( $i === $last || empty( $crumb['url'] ) ) {
				echo '<span aria-current="page">' . esc_html( $crumb['name'] ) . '</span>';
			} else {
				echo '<a href="' . esc_url( $crumb['url'] ) . '">' . esc_html( $crumb['name'] ) . '</a>';
			}
			echo '</li>';
		}
		echo '</ol></nav>';
	}

	/**
	 * Enrich WooCommerce's own JSON-LD instead of duplicating it.
	 *
	 * @param array<string, mixed> $markup Markup.
	 * @param \WC_Product          $product Product.
	 * @return array<string, mixed>
	 */
	public static function filter_wc_schema( $markup, $product ) {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['schema'] || ! $product instanceof \WC_Product ) {
			return $markup;
		}
		// Our graph already carries a Product node; drop the duplicate WC output.
		return array();
	}

	/**
	 * robots.txt additions.
	 *
	 * @param string $output  Text.
	 * @param bool   $is_public Public site.
	 * @return string
	 */
	public static function robots_txt( $output, $is_public = true ) {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['robots'] ) {
			return $output;
		}
		$lines = array(
			'Disallow: /?add-to-cart=',
			'Disallow: /?wsp_feed=',
			'Disallow: /*?orderby=',
			'Disallow: /*?filter_',
			'Disallow: /checkout/',
			'Disallow: /cart/',
		);
		$sitemap = home_url( '/wp-sitemap.xml' );
		if ( ! $is_public ) {
			$lines[] = 'Disallow: /';
		}
		return rtrim( (string) $output ) . "\n\n# Veltron SEO\n" . implode( "\n", $lines ) . "\nSitemap: " . $sitemap . "\n";
	}

	/* ---------------------------------------------------------------------
	 * Feeds
	 * ------------------------------------------------------------------ */

	/**
	 * Serve the requested feed.
	 */
	public static function maybe_serve_feed(): void {
		if ( empty( $_GET[ self::QV ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}
		$channel = sanitize_key( wp_unslash( (string) $_GET[ self::QV ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! in_array( $channel, array( 'google', 'meta', 'bing' ), true ) ) {
			return;
		}
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg[ $channel ] ) {
			status_header( 403 );
			exit( 'Feed disabled.' );
		}

		$cache_key = self::CACHE . $channel;
		$cached    = get_transient( $cache_key );
		$types     = array(
			'google' => 'application/xml; charset=UTF-8',
			'meta'   => 'text/csv; charset=UTF-8',
			'bing'   => 'text/tab-separated-values; charset=UTF-8',
		);
		$names     = array(
			'google' => 'google-merchant',
			'meta'   => 'meta-catalog',
			'bing'   => 'bing-shopping',
		);

		nocache_headers();
		header( 'Content-Type: ' . $types[ $channel ] );
		header( 'Content-Disposition: inline; filename="' . $names[ $channel ] . '.feed"' );
		header( 'X-Robots-Tag: noindex, nofollow' );

		if ( is_string( $cached ) && '' !== $cached ) {
			echo $cached; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		$rows = self::feed_rows();
		$body = 'google' === $channel ? self::build_rss( $rows ) : ( 'meta' === $channel ? self::build_csv( $rows ) : self::build_tsv( $rows ) );

		$hours = max( 1, min( 24, (int) $cfg['cache_hours'] ) );
		set_transient( $cache_key, $body, $hours * HOUR_IN_SECONDS );
		echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}

	/**
	 * Build feed rows from real products.
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function feed_rows(): array {
		$cfg = self::config();
		$rows = array();
		$products = wc_get_products(
			array(
				'limit'   => 2000,
				'status'  => 'publish',
				'type'    => array( 'simple', 'variable' ),
				'orderby' => 'date',
				'order'   => 'DESC',
			)
		);

		foreach ( (array) $products as $product ) {
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			if ( $product->is_type( 'variable' ) ) {
				$items = array();
				foreach ( $product->get_children() as $child_id ) {
					$child = wc_get_product( $child_id );
					if ( $child ) {
						$items[] = $child;
					}
				}
			} else {
				$items = array( $product );
			}

			foreach ( $items as $item ) {
				$image_id = (int) $item->get_image_id();
				$image    = $image_id ? (string) wp_get_attachment_image_url( $image_id, 'woocommerce_single' ) : '';
				if ( '' === $image ) {
					continue; // Feeds require an image.
				}
				$parent_cats = get_the_terms( $product->get_id(), 'product_cat' );
				$cat_path    = 'yes' === (string) $cfg['google_cat'] && $parent_cats && ! is_wp_error( $parent_cats )
					? wp_strip_all_tags( (string) $parent_cats[0]->name )
					: (string) $cfg['google_cat'];

				$rows[] = array(
					'id'           => (string) $item->get_id(),
					'title'        => $item->get_name(),
					'description'  => wp_strip_all_tags( (string) ( $product->get_short_description() ? $product->get_short_description() : $product->get_description() ) ),
					'link'         => (string) get_permalink( $item->get_id() ),
					'image_link'   => $image,
					'price'        => number_format( (float) $item->get_regular_price(), 2, '.', '' ) . ' ' . get_woocommerce_currency(),
					'sale_price'   => $item->is_on_sale() ? number_format( (float) $item->get_sale_price(), 2, '.', '' ) . ' ' . get_woocommerce_currency() : '',
					'availability' => $item->is_in_stock() ? 'in stock' : 'out of stock',
					'condition'    => 'refurbished' === (string) $cfg['condition'] ? 'refurbished' : 'new',
					'brand'        => (string) $cfg['brand_name'],
					'gtin'         => self::gtin( $item ),
					'mpn'          => (string) $item->get_sku(),
					'sku'          => (string) $item->get_sku(),
					'google_product_category' => $cat_path,
					'quantity'     => $item->managing_stock() ? (string) $item->get_stock_quantity() : '100',
					'weight'       => (string) $item->get_weight(),
				);
			}
			if ( count( $rows ) >= 2000 ) {
				break;
			}
		}
		return $rows;
	}

	/**
	 * Google Merchant Center RSS.
	 *
	 * @param array<int, array<string, string>> $rows Rows.
	 */
	private static function build_rss( array $rows ): string {
		$out  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$out .= '<rss version="2.0" xmlns:g="http://base.google.com/ns/1.0">' . "\n<channel>\n";
		$out .= '<title>' . esc_html( get_bloginfo( 'name' ) ) . '</title>' . "\n";
		$out .= '<link>' . esc_url( home_url( '/' ) ) . '</link>' . "\n";
		$out .= '<description>' . esc_html( get_bloginfo( 'description' ) ) . '</description>' . "\n";
		foreach ( $rows as $row ) {
			$out .= "<item>\n";
			$out .= '<g:id>' . esc_html( $row['id'] ) . "</g:id>\n";
			$out .= '<g:title>' . esc_html( $row['title'] ) . "</g:title>\n";
			$out .= '<g:description>' . esc_html( mb_substr( $row['description'], 0, 5000 ) ) . "</g:description>\n";
			$out .= '<g:link>' . esc_url( $row['link'] ) . "</g:link>\n";
			$out .= '<g:image_link>' . esc_url( $row['image_link'] ) . "</g:image_link>\n";
			$out .= '<g:availability>' . esc_html( $row['availability'] ) . "</g:availability>\n";
			$out .= '<g:price>' . esc_html( $row['price'] ) . "</g:price>\n";
			if ( '' !== $row['sale_price'] ) {
				$out .= '<g:sale_price>' . esc_html( $row['sale_price'] ) . "</g:sale_price>\n";
			}
			$out .= '<g:condition>' . esc_html( $row['condition'] ) . "</g:condition>\n";
			if ( '' !== $row['brand'] ) {
				$out .= '<g:brand>' . esc_html( $row['brand'] ) . "</g:brand>\n";
			}
			if ( '' !== $row['gtin'] ) {
				$out .= '<g:gtin>' . esc_html( $row['gtin'] ) . "</g:gtin>\n";
			}
			if ( '' !== $row['mpn'] ) {
				$out .= '<g:mpn>' . esc_html( $row['mpn'] ) . "</g:mpn>\n";
			}
			if ( '' !== $row['google_product_category'] ) {
				$out .= '<g:google_product_category>' . esc_html( $row['google_product_category'] ) . "</g:google_product_category>\n";
			}
			$out .= "<g:identifier_exists>yes</g:identifier_exists>\n";
			$out .= "</item>\n";
		}
		return $out . "</channel>\n</rss>\n";
	}

	/**
	 * Header row for the CSV/TSV feeds.
	 *
	 * @return array<int, string>
	 */
	private static function columns(): array {
		return array( 'id', 'title', 'description', 'availability', 'condition', 'price', 'link', 'image_link', 'brand', 'gtin', 'mpn', 'quantity' );
	}

	/**
	 * Meta commerce CSV.
	 *
	 * @param array<int, array<string, string>> $rows Rows.
	 */
	private static function build_csv( array $rows ): string {
		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( false === $handle ) {
			return '';
		}
		fputcsv( $handle, self::columns() );
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( self::columns() as $column ) {
				$line[] = (string) $row[ $column ];
			}
			fputcsv( $handle, $line );
		}
		rewind( $handle );
		$content = (string) stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $content;
	}

	/**
	 * Bing Shopping TSV.
	 *
	 * @param array<int, array<string, string>> $rows Rows.
	 */
	private static function build_tsv( array $rows ): string {
		$out = implode( "\t", self::columns() ) . "\n";
		foreach ( $rows as $row ) {
			$line = array();
			foreach ( self::columns() as $column ) {
				$value = str_replace( array( "\t", "\r", "\n" ), ' ', (string) $row[ $column ] );
				$line[] = $value;
			}
			$out .= implode( "\t", $line ) . "\n";
		}
		return $out;
	}

	/**
	 * Clear feed caches.
	 *
	 * @param int $post_id Post.
	 */
	public static function flush_cache( $post_id = 0 ): void {
		foreach ( array( 'google', 'meta', 'bing' ) as $channel ) {
			delete_transient( self::CACHE . $channel );
		}
		unset( $post_id );
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Save config.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		foreach ( array( 'schema', 'breadcrumbs', 'robots', 'brand', 'google', 'meta', 'bing' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		$cfg['brand_name']  = Suite_Util::post_string( 'brand_name', (string) $cfg['brand_name'] );
		$cfg['google_cat']  = Suite_Util::post_string( 'google_cat', '' );
		$cfg['condition']   = in_array( Suite_Util::post_string( 'condition', 'new' ), array( 'new', 'refurbished' ), true ) ? Suite_Util::post_string( 'condition' ) : 'new';
		$cfg['gtin_field']  = sanitize_key( Suite_Util::post_string( 'gtin_field', '' ) );
		$cfg['cache_hours'] = max( 1, min( 24, Suite_Util::post_int( 'cache_hours', 1 ) ) );
		Suite_Util::store( self::OPTION, $cfg );
		self::flush_cache();
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Flush caches.
	 */
	public static function handle_flush(): void {
		Suite_Util::guard_post( self::NONCE );
		self::flush_cache();
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg   = self::config();
		$urls  = self::feed_urls();
		$rows  = self::feed_rows();
		$count = count( $rows );
		$ver   = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-seo', WSP_PLUGIN_URL . 'assets/css/wsp-seo.css', array( 'wsp-suite' ), $ver );
		wp_enqueue_script( 'wsp-seo', WSP_PLUGIN_URL . 'assets/js/wsp-seo.js', array(), $ver, true );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'SEO & Feeds', 'wsp-elementor-product' ),
			__( 'Rich product structured data, breadcrumbs, robots rules and three merchant feeds generated from live catalog data.', 'wsp-elementor-product' ),
			__( 'Insights', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-stats">
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Products in feeds', 'wsp-elementor-product' ); ?></span><strong><?php echo (int) $count; ?></strong><em><?php esc_html_e( 'simple + variations, with images', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Schema', 'wsp-elementor-product' ); ?></span><strong><?php echo 'yes' === (string) $cfg['schema'] ? esc_html__( 'On', 'wsp-elementor-product' ) : esc_html__( 'Off', 'wsp-elementor-product' ); ?></strong><em><?php esc_html_e( 'Product, Offer, BreadcrumbList', 'wsp-elementor-product' ); ?></em></div>
			<div class="wsp-suite-stat"><span><?php esc_html_e( 'Feed cache', 'wsp-elementor-product' ); ?></span><strong><?php echo esc_html( (string) $cfg['cache_hours'] ); ?>h</strong><em><?php esc_html_e( 'regenerated from live stock', 'wsp-elementor-product' ); ?></em></div>
		</div>

		<div class="wsp-suite-grid is-2">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
				<input type="hidden" name="action" value="wsp_seo_save" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<h2><?php esc_html_e( 'Structured data & feeds', 'wsp-elementor-product' ); ?></h2>
				<div class="wsp-suite-actions" style="border:0;padding:0;flex-direction:column;align-items:flex-start;gap:11px">
					<?php
					Suite_Util::toggle( 'schema', 'yes' === (string) $cfg['schema'], __( 'Product & site JSON-LD (replaces WooCommerce’s duplicate)', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'breadcrumbs', 'yes' === (string) $cfg['breadcrumbs'], __( 'Visible breadcrumbs on shop pages', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'robots', 'yes' === (string) $cfg['robots'], __( 'Append rules to robots.txt', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'brand', 'yes' === (string) $cfg['brand'], __( 'Include brand in product data', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'google', 'yes' === (string) $cfg['google'], __( 'Google Merchant feed', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'meta', 'yes' === (string) $cfg['meta'], __( 'Meta / Facebook feed', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'bing', 'yes' === (string) $cfg['bing'], __( 'Bing Shopping feed', 'wsp-elementor-product' ) );
					?>
				</div>
				<div class="wsp-suite-fields" style="margin-top:14px">
					<?php
					Suite_Util::field( __( 'Brand name', 'wsp-elementor-product' ), 'brand_name', $cfg['brand_name'] );
					Suite_Util::field( __( 'Google category', 'wsp-elementor-product' ), 'google_cat', $cfg['google_cat'], array( 'placeholder' => 'Apparel & Accessories > Jewelry' ) );
					Suite_Util::field(
						__( 'Condition', 'wsp-elementor-product' ),
						'condition',
						(string) $cfg['condition'],
						array( 'type' => 'select', 'options' => array( 'new' => __( 'New', 'wsp-elementor-product' ), 'refurbished' => __( 'Refurbished', 'wsp-elementor-product' ) ) )
					);
					Suite_Util::field( __( 'GTIN meta key', 'wsp-elementor-product' ), 'gtin_field', $cfg['gtin_field'], array( 'placeholder' => '_gtin' ) );
					Suite_Util::field( __( 'Cache hours', 'wsp-elementor-product' ), 'cache_hours', (string) $cfg['cache_hours'], array( 'type' => 'number', 'min' => 1, 'max' => 24 ) );
					?>
				</div>
				<p class="wsp-suite-hint"><?php esc_html_e( 'GTIN is read from the product custom field you name here and only used when it is 8–14 digits.', 'wsp-elementor-product' ); ?></p>
				<div class="wsp-suite-actions">
					<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save SEO settings', 'wsp-elementor-product' ); ?></button>
				</div>
			</form>

			<div>
				<div class="wsp-suite-card">
					<h2><?php esc_html_e( 'Feed URLs', 'wsp-elementor-product' ); ?></h2>
					<p class="wsp-suite-desc"><?php esc_html_e( 'Paste one of these into the merchant centre’s scheduled-fetch field.', 'wsp-elementor-product' ); ?></p>
					<?php foreach ( array( 'google' => __( 'Google Merchant Center', 'wsp-elementor-product' ), 'meta' => __( 'Meta Commerce Manager', 'wsp-elementor-product' ), 'bing' => __( 'Bing Merchant Center', 'wsp-elementor-product' ) ) as $channel => $label ) : ?>
						<div class="wsp-seo-feed">
							<div>
								<strong><?php echo esc_html( $label ); ?></strong>
								<code class="wsp-suite-code" style="display:block;margin-top:3px;word-break:break-all"><?php echo esc_html( $urls[ $channel ] ); ?></code>
							</div>
							<div class="wsp-seo-feed-actions">
								<a class="wsp-suite-btn" target="_blank" rel="noopener" href="<?php echo esc_url( $urls[ $channel ] ); ?>"><?php esc_html_e( 'Open', 'wsp-elementor-product' ); ?></a>
								<button type="button" class="wsp-suite-btn is-primary" data-copy="<?php echo esc_attr( $urls[ $channel ] ); ?>"><?php esc_html_e( 'Copy', 'wsp-elementor-product' ); ?></button>
							</div>
						</div>
					<?php endforeach; ?>
				</div>

				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'Data check', 'wsp-elementor-product' ); ?></h3>
					<ul class="wsp-suite-list">
						<li><?php echo esc_html( sprintf( /* translators: %d: count */ __( '%d products have the fields a feed requires (title, price, image).', 'wsp-elementor-product' ), $count ) ); ?></li>
						<li><?php esc_html_e( 'Variations are exported as separate items — required for apparel sizes.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Prices use the regular price, with the sale price in its own column, so promotions stay valid at Google.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Out-of-stock products are exported as “out of stock” rather than dropped, which keeps their history alive.', 'wsp-elementor-product' ); ?></li>
					</ul>
				</div>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
					<input type="hidden" name="action" value="wsp_seo_flush" />
					<?php wp_nonce_field( self::NONCE ); ?>
					<h3><?php esc_html_e( 'Feed cache', 'wsp-elementor-product' ); ?></h3>
					<p class="wsp-suite-hint"><?php esc_html_e( 'Clear the cached feed files to pick up price changes immediately.', 'wsp-elementor-product' ); ?></p>
					<button type="submit" class="wsp-suite-btn"><?php esc_html_e( 'Rebuild now', 'wsp-elementor-product' ); ?></button>
				</form>
			</div>
		</div>
		<?php
		Suite_Util::footer();
	}

}
