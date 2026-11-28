<?php
/**
 * WoodMart Theme & WCBoost Variation Swatches Compatibility Layer.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Woodmart_Compat {

	/**
	 * Check whether WoodMart theme is active.
	 */
	public static function is_woodmart_active(): bool {
		return defined( 'WOODMART_THEME_DIR' ) || 'woodmart' === strtolower( (string) get_template() );
	}

	/**
	 * Check whether WCBoost - Variation Swatches is active.
	 */
	public static function is_wcboost_active(): bool {
		return class_exists( '\WCBoost\VariationSwatches\Plugin' ) || defined( 'WCBOOST_VARIATION_SWATCHES_FILE' );
	}

	/**
	 * Ensure WCBoost Variation Swatches scripts/styles and WooCommerce variation scripts are enqueued.
	 */
	public static function enqueue_swatch_assets(): void {
		if ( wp_script_is( 'wc-add-to-cart-variation', 'registered' ) ) {
			wp_enqueue_script( 'wc-add-to-cart-variation' );
		}

		if ( self::is_wcboost_active() ) {
			if ( class_exists( '\WCBoost\VariationSwatches\Swatches' ) && method_exists( '\WCBoost\VariationSwatches\Swatches', 'instance' ) ) {
				$swatches = \WCBoost\VariationSwatches\Swatches::instance();
				if ( ! wp_style_is( 'wcboost-variation-swatches', 'registered' ) && method_exists( $swatches, 'register_scripts' ) ) {
					$swatches->register_scripts();
				}
				if ( ! wp_script_is( 'wcboost-variation-swatches', 'enqueued' ) && method_exists( $swatches, 'enqueue_scripts' ) ) {
					$swatches->enqueue_scripts();
				}
			}
			if ( wp_style_is( 'wcboost-variation-swatches', 'registered' ) ) {
				wp_enqueue_style( 'wcboost-variation-swatches' );
			}
			if ( wp_script_is( 'wcboost-variation-swatches', 'registered' ) ) {
				wp_enqueue_script( 'wcboost-variation-swatches' );
			}
		}
	}

	/**
	 * Ensure variation dropdown HTML always renders tactile swatches even if WCBoost skipped an attribute on live frontend.
	 *
	 * @param string            $html           Dropdown HTML from wc_dropdown_variation_attribute_options.
	 * @param \WC_Product       $product        Product object.
	 * @param string            $attribute_name Attribute name/slug.
	 * @param array<int,string> $options        Attribute options.
	 * @param string            $selected_val   Selected value.
	 * @return string
	 */
	public static function enhance_dropdown_html( string $html, \WC_Product $product, string $attribute_name, array $options, string $selected_val ): string {
		if ( false !== strpos( $html, 'wcboost-variation-swatches' ) ) {
			return $html;
		}

		if ( empty( $options ) ) {
			return $html;
		}

		$is_taxonomy = taxonomy_exists( $attribute_name );
		$terms       = $is_taxonomy ? wc_get_product_terms( $product->get_id(), $attribute_name, array( 'fields' => 'all' ) ) : array();
		$terms_by_slug = array();
		if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$terms_by_slug[ $term->slug ] = $term;
			}
		}

		// Map distinct variation featured images per option slug as fallback when terms don't define term images.
		$var_images_map      = array();
		$has_distinct_images = false;
		if ( $product instanceof \WC_Product_Variable ) {
			$attr_key = wc_variation_attribute_name( $attribute_name );
			foreach ( $product->get_available_variations() as $v ) {
				if ( ! empty( $v['attributes'][ $attr_key ] ) && ! empty( $v['image']['gallery_thumbnail_src'] ) ) {
					$val = (string) $v['attributes'][ $attr_key ];
					if ( ! isset( $var_images_map[ $val ] ) ) {
						$var_images_map[ $val ] = (string) $v['image']['gallery_thumbnail_src'];
					}
				}
			}
			if ( count( array_unique( array_values( $var_images_map ) ) ) > 1 ) {
				$has_distinct_images = true;
			}
		}

		$swatch_type = 'button';
		$items_data  = array();

		foreach ( $options as $opt_val ) {
			$opt_str = (string) $opt_val;
			$term    = $terms_by_slug[ $opt_str ] ?? null;
			$label   = $term ? $term->name : $opt_str;
			$img_url = '';
			$color   = '';

			if ( $term ) {
				// Check WCBoost term meta & WoodMart term meta.
				$wcb_img = get_term_meta( $term->term_id, 'image', true );
				if ( is_array( $wcb_img ) && ! empty( $wcb_img['id'] ) ) {
					$img_url = (string) wp_get_attachment_image_url( (int) $wcb_img['id'], 'woocommerce_gallery_thumbnail' );
				} elseif ( is_numeric( $wcb_img ) && (int) $wcb_img > 0 ) {
					$img_url = (string) wp_get_attachment_image_url( (int) $wcb_img, 'woocommerce_gallery_thumbnail' );
				} elseif ( is_array( $wcb_img ) && ! empty( $wcb_img['url'] ) ) {
					$img_url = (string) $wcb_img['url'];
				}

				if ( '' === $img_url ) {
					$wcb_color = (string) get_term_meta( $term->term_id, 'color', true );
					if ( '' !== $wcb_color ) {
						$color = $wcb_color;
					}
				}
			}

			if ( '' === $img_url && '' === $color && $has_distinct_images && isset( $var_images_map[ $opt_str ] ) ) {
				$img_url = $var_images_map[ $opt_str ];
			}

			if ( '' !== $img_url ) {
				$swatch_type = 'image';
			} elseif ( '' !== $color && 'image' !== $swatch_type ) {
				$swatch_type = 'color';
			}

			$items_data[] = array(
				'value'   => $opt_str,
				'label'   => $label,
				'img_url' => $img_url,
				'color'   => $color,
			);
		}

		// Ensure all items actually have images if we chose image type; otherwise fall back to button pills.
		if ( 'image' === $swatch_type ) {
			foreach ( $items_data as $it ) {
				if ( '' === $it['img_url'] ) {
					$swatch_type = 'button';
					break;
				}
			}
		}

		$attr_field = wc_variation_attribute_name( $attribute_name );
		$list_html  = '<ul class="wcboost-variation-swatches__wrapper" data-attribute_name="' . esc_attr( $attr_field ) . '" role="group">';

		foreach ( $items_data as $it ) {
			$is_sel = $is_taxonomy
				? ( sanitize_title( $selected_val ) === $it['value'] )
				: ( $selected_val === $it['value'] );
			$cls = 'wcboost-variation-swatches__item' . ( $is_sel ? ' selected' : '' );

			if ( 'image' === $swatch_type ) {
				$list_html .= sprintf(
					'<li class="%1$s" aria-label="%2$s" data-value="%3$s" tabindex="0" role="button" aria-pressed="%4$s"><img src="%5$s" alt="%2$s"><span class="wcboost-variation-swatches__name">%2$s</span></li>',
					esc_attr( $cls ),
					esc_attr( $it['label'] ),
					esc_attr( $it['value'] ),
					$is_sel ? 'true' : 'false',
					esc_url( $it['img_url'] )
				);
			} elseif ( 'color' === $swatch_type && '' !== $it['color'] ) {
				$list_html .= sprintf(
					'<li class="%1$s" style="--wcboost-swatches-item-color:%5$s;" aria-label="%2$s" data-value="%3$s" tabindex="0" role="button" aria-pressed="%4$s"><span class="wcboost-variation-swatches__name">%2$s</span></li>',
					esc_attr( $cls ),
					esc_attr( $it['label'] ),
					esc_attr( $it['value'] ),
					$is_sel ? 'true' : 'false',
					esc_attr( $it['color'] )
				);
			} else {
				$list_html .= sprintf(
					'<li class="%1$s" aria-label="%2$s" data-value="%3$s" tabindex="0" role="button" aria-pressed="%4$s"><span class="wcboost-variation-swatches__name">%2$s</span></li>',
					esc_attr( $cls ),
					esc_attr( $it['label'] ),
					esc_attr( $it['value'] ),
					$is_sel ? 'true' : 'false'
				);
			}
		}

		$list_html .= '</ul>';

		return '<div class="wcboost-variation-swatches wsp-native-swatches wcboost-variation-swatches--' . esc_attr( $swatch_type ) . ' wcboost-variation-swatches--rounded wcboost-variation-swatches--has-tooltip">' . $html . $list_html . '</div>';
	}

	/**
	 * Format a single WordPress attachment into a gallery image object.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array<string, mixed>|null
	 */
	public static function format_image_data( int $attachment_id ): ?array {
		if ( $attachment_id <= 0 ) {
			return null;
		}

		$full   = wp_get_attachment_image_url( $attachment_id, 'full' );
		$single = wp_get_attachment_image_url( $attachment_id, 'woocommerce_single' );
		$thumb  = wp_get_attachment_image_url( $attachment_id, 'woocommerce_gallery_thumbnail' );

		if ( ! $full && ! $single ) {
			return null;
		}

		$large_src = $single ? $single : $full;
		$thumb_src = $thumb ? $thumb : $large_src;
		$alt       = (string) get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		$title     = (string) get_the_title( $attachment_id );
		$srcset    = (string) wp_get_attachment_image_srcset( $attachment_id, 'woocommerce_single' );
		$sizes     = (string) wp_get_attachment_image_sizes( $attachment_id, 'woocommerce_single' );

		return array(
			'id'     => $attachment_id,
			'full'   => (string) $full,
			'large'  => (string) $large_src,
			'thumb'  => (string) $thumb_src,
			'srcset' => $srcset,
			'sizes'  => $sizes,
			'alt'    => $alt !== '' ? $alt : $title,
			'title'  => $title,
		);
	}

	/**
	 * Build the default product gallery array.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_default_gallery_images( \WC_Product $product ): array {
		$ids = array();

		$main_id = (int) $product->get_image_id();
		if ( $main_id > 0 ) {
			$ids[] = $main_id;
		}

		$gallery_ids = $product->get_gallery_image_ids();
		if ( is_array( $gallery_ids ) ) {
			foreach ( $gallery_ids as $gid ) {
				$gid = absint( $gid );
				if ( $gid > 0 && ! in_array( $gid, $ids, true ) ) {
					$ids[] = $gid;
				}
			}
		}

		$images = array();
		foreach ( $ids as $id ) {
			$formatted = self::format_image_data( $id );
			if ( $formatted ) {
				$images[] = $formatted;
			}
		}

		if ( empty( $images ) ) {
			$placeholder = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'woocommerce_single' ) : '';
			if ( $placeholder ) {
				$images[] = array(
					'id'     => 0,
					'full'   => $placeholder,
					'large'  => $placeholder,
					'thumb'  => $placeholder,
					'srcset' => '',
					'sizes'  => '',
					'alt'    => $product->get_name(),
					'title'  => $product->get_name(),
				);
			}
		}

		return $images;
	}

	/**
	 * Collect all variation galleries (variation featured image + WoodMart / WC extra variation gallery).
	 *
	 * @param \WC_Product_Variable $product Variable product.
	 * @return array<string, mixed>
	 */
	public static function get_variations_gallery_payload( \WC_Product_Variable $product ): array {
		$variation_galleries = array();
		$variations_map      = array();

		$woodmart_gallery_meta = get_post_meta( $product->get_id(), 'woodmart_variation_gallery_data', true );
		$woodmart_gallery_meta = is_array( $woodmart_gallery_meta ) ? $woodmart_gallery_meta : array();

		$available_variations = $product->get_available_variations();

		foreach ( $available_variations as $var_data ) {
			$variation_id = isset( $var_data['variation_id'] ) ? absint( $var_data['variation_id'] ) : 0;
			if ( ! $variation_id ) {
				continue;
			}

			$variation_obj = wc_get_product( $variation_id );
			if ( ! $variation_obj ) {
				continue;
			}

			$image_ids = array();
			$thumb_id  = (int) $variation_obj->get_image_id();
			if ( $thumb_id > 0 ) {
				$image_ids[] = $thumb_id;
			}

			// WoodMart parent meta: woodmart_variation_gallery_data[ $variation_id ] = "12,34,56" or [12,34,56]
			if ( isset( $woodmart_gallery_meta[ $variation_id ] ) && ! empty( $woodmart_gallery_meta[ $variation_id ] ) ) {
				$raw_ids = $woodmart_gallery_meta[ $variation_id ];
				$extra   = is_array( $raw_ids ) ? $raw_ids : explode( ',', (string) $raw_ids );
				foreach ( $extra as $eid ) {
					$eid = absint( trim( (string) $eid ) );
					if ( $eid > 0 && ! in_array( $eid, $image_ids, true ) ) {
						$image_ids[] = $eid;
					}
				}
			}

			// WoodMart variation-level meta fallback + standard WC Additional Variation Images meta.
			foreach ( array( 'wd_additional_variation_images_data', '_wc_additional_variation_images' ) as $meta_key ) {
				$var_extra_raw = get_post_meta( $variation_id, $meta_key, true );
				if ( ! empty( $var_extra_raw ) ) {
					$var_extra = is_array( $var_extra_raw ) ? $var_extra_raw : explode( ',', (string) $var_extra_raw );
					foreach ( $var_extra as $eid ) {
						$eid = absint( trim( (string) $eid ) );
						if ( $eid > 0 && ! in_array( $eid, $image_ids, true ) ) {
							$image_ids[] = $eid;
						}
					}
				}
			}

			$formatted_gallery = array();
			foreach ( $image_ids as $img_id ) {
				$formatted = self::format_image_data( $img_id );
				if ( $formatted ) {
					$formatted_gallery[] = $formatted;
				}
			}

			if ( ! empty( $formatted_gallery ) ) {
				$variation_galleries[ (string) $variation_id ] = $formatted_gallery;
			}

			$var_min_qty = isset( $var_data['min_qty'] ) && '' !== $var_data['min_qty']
				? max( 1, (int) $var_data['min_qty'] )
				: max( 1, (int) $variation_obj->get_min_purchase_quantity() );
			$var_max_qty = isset( $var_data['max_qty'] ) && '' !== $var_data['max_qty']
				? (int) $var_data['max_qty']
				: (int) $variation_obj->get_max_purchase_quantity();

			$variations_map[] = array(
				'variation_id' => $variation_id,
				'attributes'   => isset( $var_data['attributes'] ) && is_array( $var_data['attributes'] ) ? $var_data['attributes'] : array(),
				'image_id'     => $thumb_id,
				'has_gallery'  => ! empty( $formatted_gallery ),
				'is_in_stock'  => ! empty( $var_data['is_in_stock'] ),
				'min_qty'      => $var_min_qty,
				'max_qty'      => $var_max_qty,
			);
		}

		return array(
			'variationGalleries' => $variation_galleries,
			'variationsMap'      => $variations_map,
		);
	}

	/**
	 * Get product video URL if set via WoodMart meta.
	 */
	public static function get_product_video_url( \WC_Product $product ): string {
		$video_url = (string) get_post_meta( $product->get_id(), '_woodmart_product_video', true );
		if ( ! empty( $video_url ) ) {
			return esc_url_raw( $video_url );
		}

		$uploaded = get_post_meta( $product->get_id(), '_woodmart_product_video_upload', true );
		if ( is_array( $uploaded ) && ! empty( $uploaded['url'] ) ) {
			return esc_url_raw( (string) $uploaded['url'] );
		}

		return '';
	}

	/**
	 * Fetch WoodMart Size Guide data for a product, if configured.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array<string, string>|null
	 */
	public static function get_woodmart_size_guide( \WC_Product $product ): ?array {
		$product_id = $product->get_id();
		$sguide_id  = get_post_meta( $product_id, 'woodmart_sguide_select', true );

		if ( 'disable' === $sguide_id ) {
			return null;
		}

		$sguide_post = null;
		if ( is_numeric( $sguide_id ) && (int) $sguide_id > 0 ) {
			$candidate = get_post( (int) $sguide_id );
			if ( $candidate && 'woodmart_size_guide' === $candidate->post_type && 'publish' === $candidate->post_status ) {
				$sguide_post = $candidate;
			}
		}

		// Check category assignment if product didn't choose a specific size guide.
		if ( ! $sguide_post && post_type_exists( 'woodmart_size_guide' ) ) {
			$product_cats = wc_get_product_term_ids( $product_id, 'product_cat' );
			if ( ! empty( $product_cats ) ) {
				$guides = get_posts(
					array(
						'post_type'      => 'woodmart_size_guide',
						'post_status'    => 'publish',
						'posts_per_page' => 20,
					)
				);
				foreach ( $guides as $guide ) {
					$chosen_cats = get_post_meta( $guide->ID, 'woodmart_chosen_cats', true );
					if ( is_array( $chosen_cats ) && array_intersect( $product_cats, array_map( 'intval', $chosen_cats ) ) ) {
						$sguide_post = $guide;
						break;
					}
				}
			}
		}

		if ( ! $sguide_post ) {
			return null;
		}

		$table_data = get_post_meta( $sguide_post->ID, 'woodmart_sguide', true );
		$html       = '';

		if ( ! empty( $sguide_post->post_content ) ) {
			$html .= '<div class="wsp-sguide-desc">' . wp_kses_post( wpautop( $sguide_post->post_content ) ) . '</div>';
		}

		if ( is_array( $table_data ) && ! empty( $table_data ) ) {
			$html .= '<div class="wsp-sguide-table-wrap"><table class="wsp-sguide-table">';
			foreach ( $table_data as $row_index => $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				$tag   = ( 0 === $row_index ) ? 'th' : 'td';
				$html .= '<tr>';
				foreach ( $row as $cell ) {
					$html .= '<' . $tag . '>' . esc_html( (string) $cell ) . '</' . $tag . '>';
				}
				$html .= '</tr>';
			}
			$html .= '</table></div>';
		}

		if ( '' === $html ) {
			return null;
		}

		return array(
			'title' => (string) get_the_title( $sguide_post->ID ),
			'html'  => $html,
		);
	}

	/**
	 * Get product brand terms (WooCommerce core product_brand or pa_brand).
	 *
	 * @return array<int, array<string, string>>
	 */
	public static function get_product_brands( \WC_Product $product ): array {
		$taxonomies = array( 'product_brand', 'pa_brand', 'yith_product_brand' );
		foreach ( $taxonomies as $tax ) {
			if ( taxonomy_exists( $tax ) ) {
				$terms = wc_get_product_terms( $product->get_id(), $tax, array( 'fields' => 'all' ) );
				if ( ! empty( $terms ) && ! is_wp_error( $terms ) ) {
					$brands = array();
					foreach ( $terms as $term ) {
						$link     = get_term_link( $term );
						$brands[] = array(
							'name' => $term->name,
							'url'  => is_wp_error( $link ) ? '' : (string) $link,
						);
					}
					return $brands;
				}
			}
		}

		return array();
	}

	/**
	 * Resolve the initial variation and pre-selected attribute values for a variable product.
	 *
	 * Priority:
	 * 1. Explicit URL query parameters (?attribute_*=...)
	 * 2. Store-configured default variation (if complete and in stock)
	 * 3. First active, purchasable, in-stock variation (or first purchasable fallback) when $auto_select_first is true.
	 *
	 * @param \WC_Product_Variable $product           Variable product instance.
	 * @param bool                 $auto_select_first Whether to auto-select first in-stock variation.
	 * @return array{variation: ?\WC_Product_Variation, attributes: array<string, string>}
	 */
	public static function get_initial_variation_selection( \WC_Product_Variable $product, bool $auto_select_first = true ): array {
		static $cache = array();

		$cache_key = $product->get_id() . ':' . ( $auto_select_first ? '1' : '0' );
		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}

		$attributes = $product->get_variation_attributes();
		if ( empty( $attributes ) ) {
			$cache[ $cache_key ] = array(
				'variation'  => null,
				'attributes' => array(),
			);
			return $cache[ $cache_key ];
		}

		$requested_attrs = array();
		$has_url_request = false;
		$has_all_default = true;
		$match_input     = array();

		foreach ( $attributes as $attr_name => $options ) {
			$sanitized = sanitize_title( (string) $attr_name );
			$req_key   = 'attribute_' . $sanitized;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( isset( $_REQUEST[ $req_key ] ) && '' !== $_REQUEST[ $req_key ] ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended
				$val                           = (string) wc_clean( wp_unslash( $_REQUEST[ $req_key ] ) );
				$requested_attrs[ $attr_name ] = $val;
				$has_url_request               = true;
			} else {
				$requested_attrs[ $attr_name ] = (string) $product->get_variation_default_attribute( $attr_name );
			}

			if ( '' === $requested_attrs[ $attr_name ] ) {
				$has_all_default = false;
			}
			$match_input[ $req_key ] = $requested_attrs[ $attr_name ];
		}

		$find_matching_variation = static function ( array $attr_map ) use ( $product ): ?\WC_Product_Variation {
			try {
				$data_store = \WC_Data_Store::load( 'product' );
				if ( method_exists( $data_store, 'find_matching_product_variation' ) ) {
					$vid = (int) $data_store->find_matching_product_variation( $product, $attr_map );
					if ( $vid > 0 ) {
						$var = wc_get_product( $vid );
						if ( $var instanceof \WC_Product_Variation && $var->exists() && 'publish' === $var->get_status() ) {
							return $var;
						}
					}
				}
			} catch ( \Throwable $e ) {
				return null;
			}
			return null;
		};

		if ( $has_all_default ) {
			$default_var = $find_matching_variation( $match_input );
			if ( $default_var && ( $has_url_request || ( $default_var->is_purchasable() && $default_var->is_in_stock() ) ) ) {
				$cache[ $cache_key ] = array(
					'variation'  => $default_var,
					'attributes' => $requested_attrs,
				);
				return $cache[ $cache_key ];
			}
		}

		if ( ! $auto_select_first ) {
			$cache[ $cache_key ] = array(
				'variation'  => null,
				'attributes' => $requested_attrs,
			);
			return $cache[ $cache_key ];
		}

		$chosen_var   = null;
		$fallback_var = null;

		foreach ( $product->get_children() as $child_id ) {
			$candidate = wc_get_product( $child_id );
			if ( ! $candidate instanceof \WC_Product_Variation || ! $candidate->exists() ) {
				continue;
			}
			if ( 'publish' !== $candidate->get_status() || ! $candidate->is_purchasable() ) {
				continue;
			}
			if ( null === $fallback_var ) {
				$fallback_var = $candidate;
			}
			if ( $candidate->is_in_stock() ) {
				$chosen_var = $candidate;
				break;
			}
		}

		if ( null === $chosen_var ) {
			$chosen_var = $fallback_var;
		}

		if ( ! $chosen_var instanceof \WC_Product_Variation ) {
			$cache[ $cache_key ] = array(
				'variation'  => null,
				'attributes' => $requested_attrs,
			);
			return $cache[ $cache_key ];
		}

		$var_attrs      = $chosen_var->get_attributes();
		$resolved_attrs = array();

		foreach ( $attributes as $attr_name => $options ) {
			$options_arr = is_array( $options ) ? array_values( $options ) : array();
			$sanitized   = sanitize_title( (string) $attr_name );
			$raw_val     = '';

			if ( isset( $var_attrs[ $sanitized ] ) ) {
				$raw_val = (string) $var_attrs[ $sanitized ];
			} elseif ( isset( $var_attrs[ $attr_name ] ) ) {
				$raw_val = (string) $var_attrs[ $attr_name ];
			}

			// Wildcard "Any" attribute in variation -> keep user/default preference if valid, else pick first option.
			if ( '' === $raw_val && ! empty( $options_arr ) ) {
				$pref = $requested_attrs[ $attr_name ] ?? '';
				if ( '' !== $pref && in_array( $pref, $options_arr, true ) ) {
					$raw_val = $pref;
				} else {
					$raw_val = (string) reset( $options_arr );
				}
			} elseif ( '' !== $raw_val && ! empty( $options_arr ) && ! in_array( $raw_val, $options_arr, true ) ) {
				$matched_opt = '';
				foreach ( $options_arr as $opt ) {
					if ( sanitize_title( (string) $opt ) === sanitize_title( $raw_val ) ) {
						$matched_opt = (string) $opt;
						break;
					}
				}
				$raw_val = '' !== $matched_opt ? $matched_opt : (string) reset( $options_arr );
			}

			$resolved_attrs[ $attr_name ] = $raw_val;
		}

		$cache[ $cache_key ] = array(
			'variation'  => $chosen_var,
			'attributes' => $resolved_attrs,
		);
		return $cache[ $cache_key ];
	}

	/**
	 * Suppress WoodMart / WooCommerce duplicate notice, store notice, and geolocation banners on product pages.
	 */
	public static function suppress_single_product_geo_notices(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		remove_action( 'woocommerce_before_single_product', 'woocommerce_output_all_notices', 10 );
		remove_action( 'woocommerce_before_single_product', 'wc_print_notices', 10 );
		remove_action( 'wp_footer', 'woocommerce_demo_store' );
		remove_action( 'wp_body_open', 'woocommerce_demo_store' );

		// Unhook WoodMart's duplicate estimate delivery / shipping progress bar instances if active on single product.
		if ( class_exists( '\XTS\Modules\Shipping_Progress_Bar\Main' ) && method_exists( '\XTS\Modules\Shipping_Progress_Bar\Main', 'get_instance' ) ) {
			$spb = \XTS\Modules\Shipping_Progress_Bar\Main::get_instance();
			remove_action( 'woocommerce_single_product_summary', array( $spb, 'output_shipping_progress_bar' ), 29 );
			remove_action( 'woocommerce_before_add_to_cart_form', array( $spb, 'output_shipping_progress_bar' ) );
		}
		if ( class_exists( '\XTS\Modules\Estimate_Delivery\Frontend' ) && method_exists( '\XTS\Modules\Estimate_Delivery\Frontend', 'get_instance' ) ) {
			$ed = \XTS\Modules\Estimate_Delivery\Frontend::get_instance();
			remove_action( 'woocommerce_single_product_summary', array( $ed, 'render_on_single_product' ), 39 );
			remove_action( 'woocommerce_before_add_to_cart_form', array( $ed, 'render_on_single_product' ) );
		}

		// Strip geolocation / shipping debug notices on single product & taken-over pages without touching real cart/checkout errors.
		if ( apply_filters( 'wsp_strip_geo_debug_notices', true ) ) {
			add_filter( 'woocommerce_get_notices', array( __CLASS__, 'filter_geo_debug_notices' ), 999 );
			add_filter( 'woocommerce_add_notice', array( __CLASS__, 'filter_add_geo_notice' ), 999 );
			add_filter( 'woocommerce_add_success', array( __CLASS__, 'filter_add_geo_notice' ), 999 );
			self::purge_stored_geo_debug_notices();
		}

		// Prevent WoodMart's single-product AJAX add-to-cart listener from firing alongside Veltron's AJAX ATC handler.
		if ( self::is_woodmart_active() ) {
			add_filter( 'woodmart_option', array( __CLASS__, 'filter_woodmart_takeover_sidebar_option' ), 999, 2 );
			add_filter( 'woodmart_get_opt', array( __CLASS__, 'filter_woodmart_takeover_sidebar_option' ), 999, 2 );
			add_filter( 'xts_get_opt', array( __CLASS__, 'filter_woodmart_takeover_sidebar_option' ), 999, 2 );
		}
	}

	/**
	 * Disable WoodMart Checkout Order Table theme options so Veltron Checkout Studio owns the checkout body cleanly.
	 */
	public static function suppress_checkout_theme_options(): void {
		static $hooked = false;
		if ( ! self::is_woodmart_active() ) {
			return;
		}
		if ( ! $hooked ) {
			$hooked = true;
			add_filter( 'woodmart_option', array( __CLASS__, 'filter_woodmart_checkout_option' ), 999, 2 );
			add_filter( 'woodmart_get_opt', array( __CLASS__, 'filter_woodmart_checkout_option' ), 999, 2 );
			add_filter( 'xts_get_opt', array( __CLASS__, 'filter_woodmart_checkout_option' ), 999, 2 );
			add_filter( 'woodmart_checkout_order_table', '__return_false', 999 );
			add_filter( 'woodmart_show_page_title', '__return_false', 999 );
		}
		if ( class_exists( '\XTS\Modules\Checkout_Order_Table\Main' ) && method_exists( '\XTS\Modules\Checkout_Order_Table\Main', 'get_instance' ) ) {
			$inst = \XTS\Modules\Checkout_Order_Table\Main::get_instance();
			if ( is_object( $inst ) ) {
				remove_filter( 'woocommerce_cart_item_name', array( $inst, 'add_product_thumbnail' ), 10 );
				remove_filter( 'woocommerce_cart_item_name', array( $inst, 'checkout_product_sku' ), 10 );
				remove_filter( 'woocommerce_checkout_cart_item_quantity', array( $inst, 'add_quantity_control' ), 10 );
				remove_filter( 'woocommerce_checkout_cart_item_quantity', array( $inst, 'product_quantity' ), 10 );
			}
		}
	}

	/**
	 * Override specific WoodMart theme options during Veltron-controlled Checkout rendering.
	 *
	 * @param mixed  $value Option value.
	 * @param string $slug  Option key.
	 * @return mixed
	 */
	public static function filter_woodmart_checkout_option( $value, string $slug = '' ) {
		static $blocked = array(
			'checkout_product_sku',
			'checkout_remove_button',
			'checkout_product_quantity',
			'checkout_link_to_product',
			'checkout_show_product_image',
			'checkout_show_product_title_inline',
			'shipping_progress_bar_location_checkout',
			'checkout_page_title',
		);
		if ( '' !== $slug && in_array( $slug, $blocked, true ) ) {
			return false;
		}
		return $value;
	}

	/**
	 * Active taken-over surface tracked for WoodMart sidebar-chrome suppression.
	 *
	 * @var string
	 */
	private static $takeover_surface = '';

	/**
	 * Suppress WoodMart off-canvas/sticky shop & single-product sidebar openers and sidebar layout flags
	 * ONLY on surfaces actively controlled by Veltron Commerce (`single_product`, `shop_archive`, `cart`, `checkout`, `my_account`),
	 * leaving WoodMart pages outside Veltron Takeover 100% untouched.
	 */
	public static function suppress_takeover_sidebar_chrome( string $surface = '' ): void {
		static $hooked = false;
		if ( '' !== $surface ) {
			self::$takeover_surface = $surface;
		}
		if ( ! self::is_woodmart_active() ) {
			return;
		}

		if ( ! $hooked ) {
			$hooked = true;
			add_filter( 'woodmart_option', array( __CLASS__, 'filter_woodmart_takeover_sidebar_option' ), 999, 2 );
			add_filter( 'woodmart_get_opt', array( __CLASS__, 'filter_woodmart_takeover_sidebar_option' ), 999, 2 );
			add_filter( 'xts_get_opt', array( __CLASS__, 'filter_woodmart_takeover_sidebar_option' ), 999, 2 );
			add_filter( 'woodmart_show_sidebar', '__return_false', 999 );
		}

		// Remove WoodMart sticky/off-canvas sidebar opener callbacks without touching site header navigation.
		$known_openers = array(
			'woodmart_sticky_sidebar_opener',
			'woodmart_get_sidebar_opener',
			'woodmart_show_sidebar_btn',
			'woodmart_mobile_sidebar_btn',
			'woodmart_off_canvas_sidebar_button',
			'woodmart_sticky_sidebar_button',
			'woodmart_render_sidebar_opener',
		);
		$target_hooks = array(
			'woodmart_before_wp_footer',
			'wp_footer',
			'woodmart_after_header',
			'woodmart_after_body_open',
			'woodmart_before_main_content',
			'woodmart_main_loop',
			'woocommerce_before_main_content',
			'woocommerce_sidebar',
		);
		foreach ( $target_hooks as $hook_name ) {
			foreach ( $known_openers as $fn ) {
				$prio = has_action( $hook_name, $fn );
				if ( false !== $prio ) {
					remove_action( $hook_name, $fn, (int) $prio );
				}
			}
			if ( empty( $GLOBALS['wp_filter'][ $hook_name ] ) || ! is_object( $GLOBALS['wp_filter'][ $hook_name ] ) ) {
				continue;
			}
			$h_obj = $GLOBALS['wp_filter'][ $hook_name ];
			if ( empty( $h_obj->callbacks ) || ! is_array( $h_obj->callbacks ) ) {
				continue;
			}
			foreach ( $h_obj->callbacks as $prio => $items ) {
				foreach ( (array) $items as $cb ) {
					if ( empty( $cb['function'] ) ) {
						continue;
					}
					$cb_name = '';
					if ( is_string( $cb['function'] ) ) {
						$cb_name = $cb['function'];
					} elseif ( is_array( $cb['function'] ) && isset( $cb['function'][0], $cb['function'][1] ) ) {
						$cls     = is_object( $cb['function'][0] ) ? get_class( $cb['function'][0] ) : (string) $cb['function'][0];
						$cb_name = $cls . '::' . (string) $cb['function'][1];
					}
					if ( '' === $cb_name || false !== stripos( $cb_name, 'header' ) || false !== stripos( $cb_name, 'whb' ) ) {
						continue;
					}
					if (
						false !== stripos( $cb_name, 'sidebar_opener' ) ||
						false !== stripos( $cb_name, 'sticky_sidebar' ) ||
						false !== stripos( $cb_name, 'show_sidebar_btn' ) ||
						false !== stripos( $cb_name, 'off_canvas_sidebar' )
					) {
						remove_action( $hook_name, $cb['function'], (int) $prio );
					}
				}
			}
		}
	}

	/**
	 * Filter WoodMart sidebar/off-canvas & competing single-product AJAX options while Veltron owns the page.
	 *
	 * @param mixed  $value Option value.
	 * @param string $slug  Option key.
	 * @return mixed
	 */
	public static function filter_woodmart_takeover_sidebar_option( $value, string $slug = '' ) {
		if ( '' === $slug ) {
			return $value;
		}
		if ( 'single_ajax_add_to_cart' === $slug && ( 'single_product' === self::$takeover_surface || ( function_exists( 'is_product' ) && is_product() ) ) ) {
			return false;
		}
		if ( '' === self::$takeover_surface ) {
			return $value;
		}
		static $false_keys = array(
			'single_product_hide_sidebar_desktop',
			'single_product_hide_sidebar_tablet',
			'single_product_hide_sidebar_mobile',
			'shop_hide_sidebar_desktop',
			'shop_hide_sidebar_tablet',
			'shop_hide_sidebar_mobile',
			'sticky_sidebar_btn',
			'sticky_sidebar',
		);
		if ( in_array( $slug, $false_keys, true ) ) {
			return false;
		}
		if ( 'page_layout' === $slug ) {
			return 'without';
		}
		if ( 'single_product_layout' === $slug ) {
			return 'full-width';
		}
		if ( 'shop_archive' === self::$takeover_surface ) {
			if ( 'shop_layout' === $slug ) {
				return 'full-width';
			}
			if ( in_array( $slug, array( 'shop_filters', 'ajax_shop', 'shop_ajax', 'shop_widgets_collapse' ), true ) ) {
				return false;
			}
		}
		return $value;
	}

	/**
	 * Strip geolocation / shipping-zone debug notices on Shop, Archive, Single Product, Cart & Checkout
	 * without touching real checkout/cart validation errors.
	 */
	public static function suppress_geo_debug_notices(): void {
		if ( apply_filters( 'wsp_strip_geo_debug_notices', true ) ) {
			if ( ! has_filter( 'woocommerce_get_notices', array( __CLASS__, 'filter_geo_debug_notices' ) ) ) {
				add_filter( 'woocommerce_get_notices', array( __CLASS__, 'filter_geo_debug_notices' ), 999 );
			}
			if ( ! has_filter( 'woocommerce_add_notice', array( __CLASS__, 'filter_add_geo_notice' ) ) ) {
				add_filter( 'woocommerce_add_notice', array( __CLASS__, 'filter_add_geo_notice' ), 999 );
			}
			if ( ! has_filter( 'woocommerce_add_success', array( __CLASS__, 'filter_add_geo_notice' ) ) ) {
				add_filter( 'woocommerce_add_success', array( __CLASS__, 'filter_add_geo_notice' ), 999 );
			}
			// Suppress WooCommerce's shipping debug mode banner on public storefront pages (Shop / Archive / Product / Cart / Checkout).
			if ( ! is_admin() ) {
				add_filter( 'option_woocommerce_shipping_debug_mode', array( __CLASS__, 'filter_disable_public_shipping_debug' ), 999 );
			}
			// Also remove WoodMart / theme shipping progress bar & geo bars on Shop Archive when suppression is enabled.
			if ( function_exists( 'is_shop' ) && ( is_shop() || ( function_exists( 'is_product_taxonomy' ) && is_product_taxonomy() ) || is_post_type_archive( 'product' ) ) ) {
				self::suppress_shop_geo_zone_boxes();
			}
			self::purge_stored_geo_debug_notices();
		}
	}

	/**
	 * Disable WooCommerce shipping debug notice injection on frontend storefront views when geo suppression is active.
	 *
	 * @param mixed $val Saved option value.
	 * @return string
	 */
	public static function filter_disable_public_shipping_debug( $val ): string {
		unset( $val );
		return 'no';
	}

	/**
	 * Strip competing WoodMart / theme shipping-zone / geolocation boxes from Shop & Archive hooks.
	 */
	public static function suppress_shop_geo_zone_boxes(): void {
		static $done = false;
		if ( $done ) {
			return;
		}
		$done = true;

		if ( class_exists( '\XTS\Modules\Shipping_Progress_Bar\Main' ) && method_exists( '\XTS\Modules\Shipping_Progress_Bar\Main', 'get_instance' ) ) {
			$spb = \XTS\Modules\Shipping_Progress_Bar\Main::get_instance();
			if ( is_object( $spb ) ) {
				remove_action( 'woocommerce_before_shop_loop', array( $spb, 'output_shipping_progress_bar' ) );
				remove_action( 'woocommerce_archive_description', array( $spb, 'output_shipping_progress_bar' ) );
				remove_action( 'woodmart_before_shop_loop', array( $spb, 'output_shipping_progress_bar' ) );
			}
		}
		if ( class_exists( '\XTS\Modules\Estimate_Delivery\Frontend' ) && method_exists( '\XTS\Modules\Estimate_Delivery\Frontend', 'get_instance' ) ) {
			$ed = \XTS\Modules\Estimate_Delivery\Frontend::get_instance();
			if ( is_object( $ed ) ) {
				remove_action( 'woocommerce_before_shop_loop', array( $ed, 'render_on_single_product' ) );
			}
		}
		if ( self::is_woodmart_active() ) {
			add_filter( 'woodmart_get_opt', array( __CLASS__, 'filter_shop_geo_theme_opt' ), 999, 2 );
			add_filter( 'xts_get_opt', array( __CLASS__, 'filter_shop_geo_theme_opt' ), 999, 2 );
		}
		// Purge any queued geo notices right before WooCommerce prints shop notices.
		add_action( 'woocommerce_before_shop_loop', array( __CLASS__, 'purge_stored_geo_debug_notices' ), 1 );
	}

	/**
	 * Turn off WoodMart shop-level shipping/geo zone progress banners when geo suppression is active.
	 *
	 * @param mixed  $value Option value.
	 * @param string $slug  Option key.
	 * @return mixed
	 */
	public static function filter_shop_geo_theme_opt( $value, string $slug = '' ) {
		static $blocked = array(
			'shipping_progress_bar_enabled',
			'shipping_progress_bar_location_shop',
			'shipping_progress_bar_location_archive',
			'estimate_delivery_enabled',
		);
		if ( '' !== $slug && in_array( $slug, $blocked, true ) ) {
			return false;
		}
		return $value;
	}

	/**
	 * Block shipping/geolocation debug notices at creation time (`wc_add_notice`).
	 *
	 * @param mixed $message Notice HTML/text.
	 * @return mixed
	 */
	public static function filter_add_geo_notice( $message ) {
		if ( is_string( $message ) && self::is_geo_debug_notice( $message ) ) {
			return '';
		}
		return $message;
	}

	/**
	 * Detect whether a WooCommerce notice string looks like a shipping/geolocation debug notice.
	 */
	public static function is_geo_debug_notice( string $html ): bool {
		$plain = trim( wp_strip_all_tags( html_entity_decode( $html, ENT_QUOTES, 'UTF-8' ) ) );
		if ( '' === $plain ) {
			return false;
		}
		$needles = array(
			'keine versandart',
			'sans correspondance',
			'no shipping method',
			'kunde wurde',
			'kunde stimmt mit',
			'passende versandzone',
			'customer matched shipping zone',
			'customer matched zone',
			'matched shipping zone',
			'matched zone',
			'shipping zone',
			'delivery zone',
			'select your zone',
			'choose your zone',
			'منطقه منطبق با مشتری',
			'منطقه حمل',
			'منطقه ارسال',
			'زون ارسال',
			'correspond à la zone',
			'correspond a la zone',
			'versandzone',
			'lieferzone',
			'zone d’expédition',
			'zone d\'expedition',
			'geolocation',
			'geoip',
		);
		$lower = function_exists( 'mb_strtolower' ) ? mb_strtolower( $plain, 'UTF-8' ) : strtolower( $plain );
		foreach ( $needles as $needle ) {
			if ( false !== strpos( $lower, $needle ) ) {
				return true;
			}
		}
		// Match bare country-only notices (e.g. "Deutschland", "France", "Germany") emitted by shipping zone debuggers.
		if ( function_exists( 'WC' ) && WC()->countries && method_exists( WC()->countries, 'get_countries' ) ) {
			$countries = WC()->countries->get_countries();
			if ( is_array( $countries ) ) {
				$clean = trim( $plain, " \t\n\r\0\x0B.\"'«»„“" );
				foreach ( $countries as $cname ) {
					if ( strcasecmp( $clean, html_entity_decode( (string) $cname, ENT_QUOTES, 'UTF-8' ) ) === 0 ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/**
	 * Filter out geolocation / shipping zone debug notices from WC()->session notices when enabled.
	 *
	 * @param array<string, mixed> $all_notices WooCommerce notices grouped by type.
	 * @return array<string, mixed>
	 */
	public static function filter_geo_debug_notices( array $all_notices ): array {
		foreach ( array( 'notice', 'success' ) as $type ) {
			if ( empty( $all_notices[ $type ] ) || ! is_array( $all_notices[ $type ] ) ) {
				continue;
			}
			$filtered = array();
			foreach ( $all_notices[ $type ] as $item ) {
				$msg = is_array( $item ) ? (string) ( $item['notice'] ?? '' ) : (string) $item;
				if ( self::is_geo_debug_notice( $msg ) ) {
					continue;
				}
				$filtered[] = $item;
			}
			if ( empty( $filtered ) ) {
				unset( $all_notices[ $type ] );
			} else {
				$all_notices[ $type ] = array_values( $filtered );
			}
		}
		return $all_notices;
	}

	/**
	 * Purge stored geo debug notices from the active WC session so subsequent wc_print_notices() stays clean.
	 */
	public static function purge_stored_geo_debug_notices(): void {
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! function_exists( 'wc_get_notices' ) || ! function_exists( 'wc_set_notices' ) ) {
			return;
		}
		remove_filter( 'woocommerce_get_notices', array( __CLASS__, 'filter_geo_debug_notices' ), 999 );
		$raw = wc_get_notices();
		if ( is_array( $raw ) && ! empty( $raw ) ) {
			$cleaned = self::filter_geo_debug_notices( $raw );
			if ( count( $cleaned, COUNT_RECURSIVE ) !== count( $raw, COUNT_RECURSIVE ) ) {
				wc_set_notices( $cleaned );
			}
		}
		add_filter( 'woocommerce_get_notices', array( __CLASS__, 'filter_geo_debug_notices' ), 999 );
	}
}
