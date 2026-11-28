<?php
/**
 * Smart WooCommerce Coupon Eligibility & Per-Product Promo Override.
 *
 * Strictly evaluates active WooCommerce coupon restrictions (included/excluded
 * product IDs, included/excluded categories including parent/child terms,
 * sale-item exclusions, expiration, usage limits, and Polylang translations),
 * while allowing per-product enable/disable override from the Product Editor.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Product_Coupon_Promo {

	/**
	 * Per-request cached active coupon objects.
	 *
	 * @var array<int, \WC_Coupon>|null
	 */
	private static $active_coupons_cache = null;

	/**
	 * Register admin-only product meta box hooks.
	 */
	public static function init(): void {
		if ( is_admin() ) {
			add_action( 'add_meta_boxes_product', array( __CLASS__, 'register_product_metabox' ) );
			add_action( 'save_post_product', array( __CLASS__, 'save_product_metabox' ), 10, 2 );
		}
	}

	/**
	 * Safely read coupon post status across all WooCommerce versions.
	 *
	 * @param \WC_Coupon $coupon Coupon object.
	 */
	private static function get_coupon_status_safe( \WC_Coupon $coupon ): string {
		if ( method_exists( $coupon, 'get_status' ) ) {
			$status = (string) $coupon->get_status();
			if ( '' !== $status ) {
				return $status;
			}
		}
		$cid = (int) $coupon->get_id();
		return $cid > 0 ? (string) get_post_status( $cid ) : '';
	}

	/**
	 * Get all active, non-expired, non-exhausted WooCommerce coupons (cached per request).
	 *
	 * @return array<int, \WC_Coupon>
	 */
	private static function get_active_wc_coupons(): array {
		if ( null !== self::$active_coupons_cache ) {
			return self::$active_coupons_cache;
		}
		self::$active_coupons_cache = array();

		if ( ! class_exists( '\WC_Coupon' ) ) {
			return self::$active_coupons_cache;
		}

		try {
			$coupon_ids = get_posts(
				array(
					'post_type'              => 'shop_coupon',
					'post_status'            => 'publish',
					'posts_per_page'         => 40,
					'orderby'                => 'date',
					'order'                  => 'DESC',
					'fields'                 => 'ids',
					'no_found_rows'          => true,
					'suppress_filters'       => true,
					'update_post_meta_cache' => true,
					'update_post_term_cache' => false,
				)
			);

			if ( empty( $coupon_ids ) || ! is_array( $coupon_ids ) ) {
				return self::$active_coupons_cache;
			}

			$now_ts = time();
			foreach ( $coupon_ids as $cid ) {
				try {
					$coupon = new \WC_Coupon( (int) $cid );
					if ( ! $coupon->get_id() || 'publish' !== self::get_coupon_status_safe( $coupon ) ) {
						continue;
					}
					$expires = $coupon->get_date_expires();
					if ( $expires instanceof \DateTimeInterface && $expires->getTimestamp() < $now_ts ) {
						continue;
					}
					$usage_limit = (int) $coupon->get_usage_limit();
					if ( $usage_limit > 0 && (int) $coupon->get_usage_count() >= $usage_limit ) {
						continue;
					}
					$amount = (float) $coupon->get_amount();
					if ( $amount <= 0 ) {
						continue;
					}
					if ( '1' === (string) $coupon->get_meta( '_wsp_loyalty_coupon', true ) || ! empty( $coupon->get_email_restrictions() ) ) {
						continue;
					}
					self::$active_coupons_cache[] = $coupon;
				} catch ( \Throwable $e ) {
					continue;
				}
			}
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
				Plugin::record_diagnostic_error( $e, 'Product_Coupon_Promo::get_active_wc_coupons' );
			}
		}

		return self::$active_coupons_cache;
	}

	/**
	 * Gather product IDs (including Polylang translations) and category IDs (including ancestors + translations).
	 *
	 * @param \WC_Product $product Product object.
	 * @return array{product_ids: int[], cat_ids: int[]}
	 */
	private static function get_product_match_identifiers( \WC_Product $product ): array {
		$pid       = $product->get_id();
		$parent_id = $product->get_parent_id();
		$base_id   = $parent_id > 0 ? $parent_id : $pid;

		$product_ids = array_unique( array_filter( array( $pid, $base_id ) ) );
		if ( function_exists( 'pll_get_post_translations' ) ) {
			foreach ( $product_ids as $id ) {
				$trs = pll_get_post_translations( $id );
				if ( is_array( $trs ) ) {
					foreach ( $trs as $tr_id ) {
						$tr_id = absint( $tr_id );
						if ( $tr_id > 0 ) {
							$product_ids[] = $tr_id;
						}
					}
				}
			}
			$product_ids = array_values( array_unique( $product_ids ) );
		}

		$cat_ids = function_exists( 'wc_get_product_cat_ids' )
			? wc_get_product_cat_ids( $base_id )
			: wp_get_post_terms( $base_id, 'product_cat', array( 'fields' => 'ids' ) );
		$cat_ids = is_array( $cat_ids ) ? array_map( 'absint', $cat_ids ) : array();

		$expanded_cats = $cat_ids;
		foreach ( $cat_ids as $cid ) {
			$ancestors = get_ancestors( $cid, 'product_cat', 'taxonomy' );
			if ( is_array( $ancestors ) ) {
				foreach ( $ancestors as $aid ) {
					$expanded_cats[] = absint( $aid );
				}
			}
		}
		$expanded_cats = array_values( array_unique( array_filter( $expanded_cats ) ) );

		if ( function_exists( 'pll_get_term_translations' ) ) {
			$with_trs = $expanded_cats;
			foreach ( $expanded_cats as $cid ) {
				$t_trs = pll_get_term_translations( $cid );
				if ( is_array( $t_trs ) ) {
					foreach ( $t_trs as $tr_cid ) {
						$tr_cid = absint( $tr_cid );
						if ( $tr_cid > 0 ) {
							$with_trs[] = $tr_cid;
						}
					}
				}
			}
			$expanded_cats = array_values( array_unique( $with_trs ) );
		}

		return array(
			'product_ids' => $product_ids,
			'cat_ids'     => $expanded_cats,
		);
	}

	/**
	 * Check whether a single WC_Coupon applies to the given product under WooCommerce rules.
	 *
	 * @param \WC_Coupon  $coupon  Coupon object.
	 * @param \WC_Product $product Product object.
	 * @param array{product_ids: int[], cat_ids: int[]} $ids Product & category identifiers.
	 */
	private static function does_coupon_apply_to_product( \WC_Coupon $coupon, \WC_Product $product, array $ids ): bool {
		if ( $coupon->get_exclude_sale_items() && $product->is_on_sale() ) {
			return false;
		}

		$excluded_products = array_map( 'absint', (array) $coupon->get_excluded_product_ids() );
		if ( ! empty( $excluded_products ) && ! empty( array_intersect( $ids['product_ids'], $excluded_products ) ) ) {
			return false;
		}

		$excluded_cats = array_map( 'absint', (array) $coupon->get_excluded_product_categories() );
		if ( ! empty( $excluded_cats ) && ! empty( array_intersect( $ids['cat_ids'], $excluded_cats ) ) ) {
			return false;
		}

		$included_products = array_map( 'absint', (array) $coupon->get_product_ids() );
		$included_cats     = array_map( 'absint', (array) $coupon->get_product_categories() );

		if ( ! empty( $included_products ) || ! empty( $included_cats ) ) {
			$match_prod = ! empty( $included_products ) && ! empty( array_intersect( $ids['product_ids'], $included_products ) );
			$match_cat  = ! empty( $included_cats ) && ! empty( array_intersect( $ids['cat_ids'], $included_cats ) );
			if ( ! $match_prod && ! $match_cat ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Evaluate coupon eligibility and build promo display data for a product.
	 *
	 * @param \WC_Product          $product  Product object.
	 * @param array<string, mixed> $settings Widget settings.
	 * @return array<string, mixed>
	 */
	public static function evaluate_product_coupon( \WC_Product $product, array $settings = array() ): array {
		$empty = array(
			'eligible'      => false,
			'coupon_code'   => '',
			'discount_type' => '',
			'amount'        => 0.0,
			'amount_text'   => '',
			'message'       => '',
			'override'      => '',
		);

		try {
			$enabled = 'yes' === ( $settings['show_coupon_promo'] ?? 'yes' );
			if ( ! $enabled || ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) && ! Admin_Hub::is_feature_enabled( 'coupon_promo' ) ) ) {
				return $empty;
			}

			$override = (string) get_post_meta( $product->get_id(), '_wsp_coupon_promo_override', true );
			if ( 'hide' === $override ) {
				$empty['override'] = 'hide';
				return $empty;
			}

			$target_code = trim( (string) ( $settings['coupon_promo_code'] ?? '' ) );
			$ids         = self::get_product_match_identifiers( $product );
			$matched     = null;

			if ( '' !== $target_code && class_exists( '\WC_Coupon' ) ) {
				try {
					$specific = new \WC_Coupon( wc_format_coupon_code( $target_code ) );
					if ( $specific->get_id() && 'publish' === self::get_coupon_status_safe( $specific ) ) {
						$expires     = $specific->get_date_expires();
						$usage_limit = (int) $specific->get_usage_limit();
						$not_expired = ( ! ( $expires instanceof \DateTimeInterface ) || $expires->getTimestamp() >= time() );
						$has_uses    = ( $usage_limit <= 0 || (int) $specific->get_usage_count() < $usage_limit );
						if ( $not_expired && $has_uses && (float) $specific->get_amount() > 0 ) {
							if ( 'show' === $override || self::does_coupon_apply_to_product( $specific, $product, $ids ) ) {
								$matched = $specific;
							}
						}
					}
				} catch ( \Throwable $e ) {
					$matched = null;
				}
			} else {
				$coupons = self::get_active_wc_coupons();
				foreach ( $coupons as $coupon ) {
					try {
						if ( ! self::does_coupon_apply_to_product( $coupon, $product, $ids ) ) {
							continue;
						}
						if ( null === $matched ) {
							$matched = $coupon;
						} else {
							// Prefer percentage discounts first, then highest amount.
							$cur_is_pct = 'percent' === $coupon->get_discount_type();
							$old_is_pct = 'percent' === $matched->get_discount_type();
							if ( ( $cur_is_pct && ! $old_is_pct ) || ( $cur_is_pct === $old_is_pct && (float) $coupon->get_amount() > (float) $matched->get_amount() ) ) {
								$matched = $coupon;
							}
						}
					} catch ( \Throwable $e ) {
						continue;
					}
				}
			}

			if ( null === $matched && 'show' !== $override ) {
				return $empty;
			}

			$code          = $matched ? strtoupper( (string) $matched->get_code() ) : strtoupper( $target_code );
			$discount_type = $matched ? (string) $matched->get_discount_type() : 'percent';
			$amount        = $matched ? (float) $matched->get_amount() : max( 1.0, (float) ( $settings['coupon_promo_fallback_percent'] ?? 10 ) );

			if ( 'percent' === $discount_type ) {
				$amount_num  = ( floor( $amount ) === $amount ) ? (string) (int) $amount : rtrim( rtrim( number_format( $amount, 2, '.', '' ), '0' ), '.' );
				$amount_text = $amount_num . '%';
			} else {
				$amount_text = function_exists( 'wc_price' )
					? html_entity_decode( wp_strip_all_tags( (string) wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' )
					: number_format_i18n( $amount, 2 );
			}

			$custom_prod_msg = trim( (string) get_post_meta( $product->get_id(), '_wsp_coupon_promo_custom_text', true ) );
			$widget_tpl      = trim( (string) ( $settings['coupon_promo_template'] ?? ( $settings['coupon_promo_text'] ?? '' ) ) );

			if ( '' !== $custom_prod_msg ) {
				$raw_msg = Polylang_Compat::translate_ui_text( $custom_prod_msg );
			} elseif ( '' !== $widget_tpl ) {
				$raw_msg = Polylang_Compat::translate_ui_text( $widget_tpl );
			} elseif ( 'percent' === $discount_type ) {
				$raw_msg = sprintf(
					/* translators: %s: formatted percentage discount (e.g. 10%) */
					__( '%s discount also applies to this product', 'wsp-elementor-product' ),
					$amount_text
				);
			} else {
				$raw_msg = sprintf(
					/* translators: %s: formatted fixed discount (e.g. €10.00) */
					__( '%s discount also applies to this product', 'wsp-elementor-product' ),
					$amount_text
				);
			}

			$message = str_replace(
				array( '{amount}', '{code}' ),
				array( $amount_text, $code ),
				$raw_msg
			);

			return array(
				'eligible'      => true,
				'coupon_code'   => $code,
				'discount_type' => $discount_type,
				'amount'        => $amount,
				'amount_text'   => $amount_text,
				'message'       => $message,
				'override'      => $override,
			);
		} catch ( \Throwable $e ) {
			if ( class_exists( __NAMESPACE__ . '\\Plugin' ) ) {
				Plugin::record_diagnostic_error( $e, 'Product_Coupon_Promo::evaluate_product_coupon' );
			}
			$empty['error'] = $e;
			return $empty;
		}
	}

	/**
	 * Register lightweight admin metabox on Product Editor screen.
	 */
	public static function register_product_metabox(): void {
		add_meta_box(
			'wsp_coupon_promo_metabox',
			__( 'Veltron Commerce — Discount Promo Badge', 'wsp-elementor-product' ),
			array( __CLASS__, 'render_product_metabox' ),
			'product',
			'side',
			'default'
		);
	}

	/**
	 * Render product-level Coupon Discount Badge toggle inside Edit Product screen.
	 *
	 * @param \WP_Post $post Product post object.
	 */
	public static function render_product_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'wsp_save_coupon_promo_meta', 'wsp_coupon_promo_nonce' );
		$override    = (string) get_post_meta( $post->ID, '_wsp_coupon_promo_override', true );
		$custom_text = (string) get_post_meta( $post->ID, '_wsp_coupon_promo_custom_text', true );

		$wc_product = function_exists( 'wc_get_product' ) ? wc_get_product( $post->ID ) : null;
		$status_msg = __( 'Save or publish product to preview active WooCommerce coupon match.', 'wsp-elementor-product' );
		if ( $wc_product instanceof \WC_Product ) {
			$ids     = self::get_product_match_identifiers( $wc_product );
			$matched = array();
			foreach ( self::get_active_wc_coupons() as $c ) {
				try {
					if ( self::does_coupon_apply_to_product( $c, $wc_product, $ids ) ) {
						$matched[] = strtoupper( (string) $c->get_code() ) . ' (' . $c->get_amount() . ( 'percent' === $c->get_discount_type() ? '%' : '' ) . ')';
					}
				} catch ( \Throwable $e ) {
					continue;
				}
			}
			if ( ! empty( $matched ) ) {
				$status_msg = sprintf(
					/* translators: %s: matched coupon code list */
					__( 'Eligible for WC Coupon: %s', 'wsp-elementor-product' ),
					implode( ', ', $matched )
				);
			} else {
				$status_msg = __( 'No active WooCommerce coupon rules currently match this product.', 'wsp-elementor-product' );
			}
		}
		?>
		<p>
			<label for="wsp_coupon_promo_override" style="display:block;font-weight:600;margin-bottom:4px;">
				<?php esc_html_e( 'Coupon Discount Notice', 'wsp-elementor-product' ); ?>
			</label>
			<select id="wsp_coupon_promo_override" name="wsp_coupon_promo_override" style="width:100%;">
				<option value="" <?php selected( $override, '' ); ?>>
					<?php esc_html_e( 'Default On (Follow WC Coupon Rules)', 'wsp-elementor-product' ); ?>
				</option>
				<option value="hide" <?php selected( $override, 'hide' ); ?>>
					<?php esc_html_e( 'Off / Hide on This Product', 'wsp-elementor-product' ); ?>
				</option>
				<option value="show" <?php selected( $override, 'show' ); ?>>
					<?php esc_html_e( 'Force Show on This Product', 'wsp-elementor-product' ); ?>
				</option>
			</select>
		</p>
		<p>
			<label for="wsp_coupon_promo_custom_text" style="display:block;font-weight:600;margin-bottom:4px;">
				<?php esc_html_e( 'Custom Text Override (Optional)', 'wsp-elementor-product' ); ?>
			</label>
			<input type="text" id="wsp_coupon_promo_custom_text" name="wsp_coupon_promo_custom_text" value="<?php echo esc_attr( $custom_text ); ?>" placeholder="{amount} ..." style="width:100%;" />
			<span class="description" style="display:block;margin-top:4px;font-size:11.5px;">
				<?php esc_html_e( 'Leave blank to use default text. Supports {amount} and {code}.', 'wsp-elementor-product' ); ?>
			</span>
		</p>
		<p style="margin:8px 0 0;padding:8px 10px;background:#f7f5f0;border-radius:6px;font-size:11.5px;color:#4f4944;border-left:3px solid #c3935b;">
			<?php echo esc_html( $status_msg ); ?>
		</p>
		<?php
	}

	/**
	 * Save product-level Coupon Discount Badge settings cleanly.
	 *
	 * @param int      $post_id Product ID.
	 * @param \WP_Post $post    Post object.
	 */
	public static function save_product_metabox( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		if ( ! isset( $_POST['wsp_coupon_promo_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wsp_coupon_promo_nonce'] ) ), 'wsp_save_coupon_promo_meta' ) ) {
			return;
		}
		if ( ! current_user_can( 'edit_post', $post_id ) || 'product' !== $post->post_type ) {
			return;
		}

		$override = isset( $_POST['wsp_coupon_promo_override'] ) ? sanitize_key( wp_unslash( $_POST['wsp_coupon_promo_override'] ) ) : '';
		if ( in_array( $override, array( '', 'hide', 'show' ), true ) ) {
			if ( '' === $override ) {
				delete_post_meta( $post_id, '_wsp_coupon_promo_override' );
			} else {
				update_post_meta( $post_id, '_wsp_coupon_promo_override', $override );
			}
		}

		$custom_text = isset( $_POST['wsp_coupon_promo_custom_text'] ) ? sanitize_text_field( wp_unslash( $_POST['wsp_coupon_promo_custom_text'] ) ) : '';
		if ( '' === trim( $custom_text ) ) {
			delete_post_meta( $post_id, '_wsp_coupon_promo_custom_text' );
		} else {
			update_post_meta( $post_id, '_wsp_coupon_promo_custom_text', $custom_text );
		}
	}
}
