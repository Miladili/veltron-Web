<?php
/**
 * Visual Elementor Loop Card Context & Rendering Helper.
 *
 * Enables building 100% custom WooCommerce product cards in Elementor Free (no Elementor Pro required)
 * using any combination of Veltron Commerce's 8 Loop Builder widgets, and reusing those
 * Elementor templates inside both `wsp_loop_grid_carousel` and `aurashop_product_archive`.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Loop_Card_Helper {

	/**
	 * Stack of active loop product contexts so nested loops restore cleanly.
	 *
	 * @var array<int, array{product: mixed, post: mixed}>
	 */
	private static $product_stack = array();

	/**
	 * Recursion guard for self-referencing template IDs.
	 *
	 * @var array<int, bool>
	 */
	private static $rendering_templates = array();

	/**
	 * Push a WooCommerce product onto the active loop context stack.
	 */
	public static function push_product( \WC_Product $product ): void {
		global $product, $post;
		self::$product_stack[] = array(
			'product' => $product,
			'post'    => $post,
			'target'  => func_get_arg( 0 ),
		);
	}

	/**
	 * Actually bind globals while pushing (separated for clean signature).
	 */
	public static function enter_product( \WC_Product $wc_product ): void {
		global $product, $post;
		self::$product_stack[] = array(
			'product' => $product,
			'post'    => $post,
			'target'  => $wc_product,
		);
		$product     = $wc_product;
		$target_post = get_post( $wc_product->get_id() );
		if ( $target_post instanceof \WP_Post ) {
			$post = $target_post;
			setup_postdata( $post );
		}
	}

	/**
	 * Pop the active loop product context and restore prior globals.
	 */
	public static function leave_product(): void {
		global $product, $post;
		if ( empty( self::$product_stack ) ) {
			return;
		}
		$prev    = array_pop( self::$product_stack );
		$product = $prev['product'] ?? null;
		$post    = $prev['post'] ?? null;
		if ( $post instanceof \WP_Post ) {
			setup_postdata( $post );
		} else {
			wp_reset_postdata();
		}
	}

	/**
	 * Resolve the active product for any Loop Builder widget.
	 *
	 * Priority:
	 * 1. Explicit widget override (`preview_product_id`) when inside Elementor editor preview.
	 * 2. Top of Loop_Card_Helper stack (when rendering a card inside Grid/Carousel/Archive).
	 * 3. Current global WooCommerce `$product` or current queried `product` post.
	 * 4. Editor fallback sample product (latest published variable or simple product) so editing a
	 *    standalone Loop Card template in Elementor shows live product data immediately.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 */
	public static function resolve_loop_product( array $settings = array() ): ?\WC_Product {
		if ( ! function_exists( 'wc_get_product' ) ) {
			return null;
		}

		// Explicit editor preview override.
		if ( ! empty( $settings['preview_product_id'] ) && Plugin::is_elementor_editor() ) {
			$override = wc_get_product( absint( $settings['preview_product_id'] ) );
			if ( $override instanceof \WC_Product ) {
				return $override;
			}
		}

		// Top of loop stack.
		if ( ! empty( self::$product_stack ) ) {
			$top = end( self::$product_stack );
			if ( isset( $top['target'] ) && $top['target'] instanceof \WC_Product ) {
				return $top['target'];
			}
		}

		// Global WooCommerce product.
		global $product, $post;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}
		if ( $post instanceof \WP_Post && 'product' === $post->post_type ) {
			$from_post = wc_get_product( $post->ID );
			if ( $from_post instanceof \WC_Product ) {
				return $from_post;
			}
		}

		// Live editor preview when designing an Elementor Loop template directly.
		if ( Plugin::is_elementor_editor() || is_singular( 'elementor_library' ) ) {
			$sample = Plugin::resolve_product( $settings );
			if ( $sample instanceof \WC_Product ) {
				return $sample;
			}
		}

		return null;
	}

	/**
	 * Render an Elementor template (`elementor_library`) for a given WooCommerce product.
	 *
	 * @param int         $template_id Elementor library post ID.
	 * @param \WC_Product $wc_product  Product to bind during rendering.
	 * @return string Rendered HTML (empty string if invalid or empty).
	 */
	public static function render_loop_template_for_product( int $template_id, \WC_Product $wc_product ): string {
		if ( $template_id <= 0 || ! empty( self::$rendering_templates[ $template_id ] ) ) {
			return '';
		}
		$tpl = get_post( $template_id );
		if ( ! $tpl instanceof \WP_Post || 'elementor_library' !== $tpl->post_type || 'trash' === $tpl->post_status ) {
			return '';
		}
		if ( ! did_action( 'elementor/loaded' ) || ! class_exists( '\Elementor\Plugin' ) ) {
			return '';
		}

		$el = \Elementor\Plugin::$instance;
		if ( ! isset( $el->frontend ) ) {
			return '';
		}

		self::$rendering_templates[ $template_id ] = true;
		self::enter_product( $wc_product );

		$html = '';
		try {
			// Pass $with_css = true so Loop Card template styles load cleanly on archive pages and AJAX refreshes.
			$html = (string) $el->frontend->get_builder_content_for_display( $template_id, true );
		} catch ( \Throwable $e ) {
			Plugin::record_diagnostic_error( $e, 'Loop_Card_Helper::render_loop_template' );
			$html = '';
		} finally {
			self::leave_product();
			unset( self::$rendering_templates[ $template_id ] );
		}

		return $html;
	}

	/**
	 * Fetch published/draft Elementor library templates for dropdown selectors.
	 *
	 * @return array<string, string>
	 */
	public static function get_loop_templates_options(): array {
		$options = array(
			'' => __( '— Select Loop Card Template —', 'wsp-elementor-product' ),
		);

		$posts = get_posts(
			array(
				'post_type'      => 'elementor_library',
				'post_status'    => array( 'publish', 'draft' ),
				'posts_per_page' => 80,
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		if ( is_array( $posts ) ) {
			foreach ( $posts as $p ) {
				$label                    = '' !== trim( (string) $p->post_title ) ? $p->post_title : ( '#' . $p->ID );
				$options[ (string) $p->ID ] = $label;
			}
		}

		return $options;
	}

	/**
	 * Build a clean placeholder notice when a widget renders in Elementor without a product.
	 */
	public static function render_editor_placeholder( string $label ): void {
		if ( ! Plugin::is_elementor_editor() ) {
			return;
		}
		echo '<div class="wsp-loop-placeholder" style="padding:10px 12px;border:1px dashed #cbd5e1;border-radius:8px;font-size:12px;color:#64748b;text-align:center;">' . esc_html( $label ) . '</div>';
	}

	/**
	 * Get image IDs (primary + first secondary hover image) safely.
	 *
	 * @return array{main: int, hover: int}
	 */
	public static function get_product_images( \WC_Product $product ): array {
		$main_id = (int) $product->get_image_id();
		$gallery = $product->get_gallery_image_ids();
		$hover   = ! empty( $gallery ) ? (int) reset( $gallery ) : 0;
		return array(
			'main'  => $main_id,
			'hover' => ( $hover > 0 && $hover !== $main_id ) ? $hover : 0,
		);
	}

	/**
	 * Extract lightweight swatch attribute items for a variable product.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_product_swatch_preview( \WC_Product $product, int $max_items = 5 ): array {
		if ( ! $product->is_type( 'variable' ) ) {
			return array();
		}
		/** @var \WC_Product_Variable $product */
		$attrs = $product->get_variation_attributes();
		if ( empty( $attrs ) ) {
			return array();
		}

		// Prefer color/shade/flavor/volume-like attributes first.
		$chosen_tax = '';
		$chosen_vals = array();
		foreach ( $attrs as $tax => $vals ) {
			if ( empty( $vals ) ) {
				continue;
			}
			$low = strtolower( (string) $tax );
			if ( false !== strpos( $low, 'color' ) || false !== strpos( $low, 'rang' ) || false !== strpos( $low, 'رنگ' ) ) {
				$chosen_tax  = $tax;
				$chosen_vals = $vals;
				break;
			}
			if ( '' === $chosen_tax ) {
				$chosen_tax  = $tax;
				$chosen_vals = $vals;
			}
		}

		if ( '' === $chosen_tax || empty( $chosen_vals ) ) {
			return array();
		}

		$is_tax     = taxonomy_exists( $chosen_tax );
		$variations = $product->get_available_variations();
		$items      = array();

		foreach ( array_slice( $chosen_vals, 0, max( 1, $max_items ) ) as $slug ) {
			$label     = (string) $slug;
			$color_hex = '';
			if ( $is_tax ) {
				$term = get_term_by( 'slug', (string) $slug, $chosen_tax );
				if ( $term instanceof \WP_Term ) {
					$label     = $term->name;
					$color_hex = (string) get_term_meta( $term->term_id, 'color', true );
					if ( '' === $color_hex ) {
						$color_hex = (string) get_term_meta( $term->term_id, 'wcboost_color', true );
					}
					if ( '' === $color_hex ) {
						$color_hex = (string) get_term_meta( $term->term_id, 'product_attribute_color', true );
					}
				}
			}

			$var_id    = 0;
			$var_img   = '';
			$var_price = '';
			$attr_key  = 'attribute_' . sanitize_title( $chosen_tax );
			foreach ( $variations as $v ) {
				$v_attrs = $v['attributes'] ?? array();
				if ( isset( $v_attrs[ $attr_key ] ) && ( '' === $v_attrs[ $attr_key ] || $v_attrs[ $attr_key ] === $slug ) ) {
					$var_id    = (int) ( $v['variation_id'] ?? 0 );
					$var_img   = ! empty( $v['image']['thumb_src'] ) ? (string) $v['image']['thumb_src'] : (string) ( $v['image']['src'] ?? '' );
					$var_price = (string) ( $v['price_html'] ?? '' );
					break;
				}
			}

			$items[] = array(
				'slug'      => (string) $slug,
				'label'     => $label,
				'color'     => sanitize_hex_color( $color_hex ) ?: '',
				'attr'      => $attr_key,
				'var_id'    => $var_id,
				'image_url' => $var_img,
				'price_htm' => $var_price,
			);
		}

		return array(
			'taxonomy' => $chosen_tax,
			'items'    => $items,
			'more'     => max( 0, count( $chosen_vals ) - count( $items ) ),
		);
	}
}
