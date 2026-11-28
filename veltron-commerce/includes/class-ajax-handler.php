<?php
/**
 * AJAX Add to Cart & Buy Now Handler.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

class Ajax_Handler {

	/**
	 * Register AJAX actions.
	 */
	public static function init(): void {
		add_action( 'wp_loaded', array( __CLASS__, 'prevent_wc_form_double_add' ), 5 );
		add_filter( 'woocommerce_add_to_cart_fragments', array( __CLASS__, 'add_shipping_state_fragment' ), 99 );

		add_action( 'wp_ajax_wsp_add_to_cart', array( __CLASS__, 'handle_add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_wsp_add_to_cart', array( __CLASS__, 'handle_add_to_cart' ) );
		add_action( 'wp_ajax_wsp_get_shipping_state', array( __CLASS__, 'handle_get_shipping_state' ) );
		add_action( 'wp_ajax_nopriv_wsp_get_shipping_state', array( __CLASS__, 'handle_get_shipping_state' ) );
		add_action( 'wp_ajax_wsp_submit_review', array( __CLASS__, 'handle_submit_review' ) );
		add_action( 'wp_ajax_nopriv_wsp_submit_review', array( __CLASS__, 'handle_submit_review' ) );
	}

	/**
	 * Lightweight live cart & free-shipping state endpoint (syncs WoodMart side-cart / cached pages).
	 */
	public static function handle_get_shipping_state(): void {
		nocache_headers();
		Polylang_Compat::maybe_reload_domain();

		if ( function_exists( 'wc_load_cart' ) && function_exists( 'WC' ) && ! WC()->cart ) {
			wc_load_cart();
		}
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->get_cart();
			WC()->cart->calculate_totals();
		}

		wp_send_json_success(
			array(
				'shipping_state' => Plugin::get_cart_shipping_snapshot(),
			)
		);
	}

	/**
	 * Prevent WooCommerce's WC_Form_Handler::add_to_cart_action() from running on wp_loaded:20
	 * during wsp_add_to_cart AJAX requests (prevents duplicate cart additions).
	 */
	public static function prevent_wc_form_double_add(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'wsp_add_to_cart' === $_REQUEST['action'] ) {
			remove_action( 'wp_loaded', array( 'WC_Form_Handler', 'add_to_cart_action' ), 20 );
		}
	}

	/**
	 * Inject live cart subtotal & free-shipping state fragment for WooCommerce / WoodMart side-cart updates.
	 *
	 * @param array<string, string> $fragments Cart fragments.
	 * @return array<string, string>
	 */
	public static function add_shipping_state_fragment( array $fragments ): array {
		if ( function_exists( 'WC' ) && WC()->cart ) {
			WC()->cart->get_cart();
			WC()->cart->calculate_totals();
		}
		$snapshot                                = Plugin::get_cart_shipping_snapshot();
		$fragments['div.wsp-shipping-cart-state'] = sprintf(
			'<div class="wsp-shipping-cart-state" hidden data-state="%s"></div>',
			esc_attr( (string) wp_json_encode( $snapshot ) )
		);
		return $fragments;
	}

	/**
	 * Handle AJAX Add to Cart and Direct Buy Now requests.
	 *
	 * Mirrors WC_AJAX::add_to_cart() by validating purchasability, variations, stock,
	 * and WooCommerce filters directly without rejecting cached guest HTML nonces.
	 */
	public static function handle_add_to_cart(): void {
		Polylang_Compat::maybe_reload_domain();

		if ( ! function_exists( 'WC' ) || ! WC()->cart ) {
			wp_send_json_error(
				array(
					'message' => __( 'WooCommerce cart is not available.', 'wsp-elementor-product' ),
				)
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw_product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		if ( ! $raw_product_id && isset( $_POST['add-to-cart'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_product_id = absint( $_POST['add-to-cart'] );
		}

		$product_id   = apply_filters( 'woocommerce_add_to_cart_product_id', $raw_product_id );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$quantity     = isset( $_POST['quantity'] ) ? wc_stock_amount( wp_unslash( $_POST['quantity'] ) ) : 1;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$variation_id = isset( $_POST['variation_id'] ) ? absint( $_POST['variation_id'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$buy_now   = ! empty( $_POST['wsp_buy_now'] );
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$atc_token = isset( $_POST['wsp_atc_token'] ) ? sanitize_key( wp_unslash( (string) $_POST['wsp_atc_token'] ) ) : '';

		// Idempotency shield: if the exact click token was already processed within 25s, return cached response without double-adding.
		$tok_cache_key = '';
		if ( '' !== $atc_token ) {
			$session_id    = ( WC()->session && method_exists( WC()->session, 'get_customer_id' ) ) ? (string) WC()->session->get_customer_id() : (string) get_current_user_id();
			$tok_cache_key = 'wsp_atc_tok_' . md5( $session_id . ':' . $atc_token );
			$prev_payload  = get_transient( $tok_cache_key );
			if ( is_array( $prev_payload ) ) {
				wp_send_json_success( $prev_payload );
			}
		}

		if ( $product_id <= 0 ) {
			wp_send_json_error(
				array(
					'message' => __( 'Invalid product selected.', 'wsp-elementor-product' ),
				)
			);
		}

		$product = wc_get_product( $product_id );
		if ( ! $product || 'publish' !== get_post_status( $product_id ) || post_password_required( $product_id ) ) {
			wp_send_json_error(
				array(
					'message' => __( 'Product not found.', 'wsp-elementor-product' ),
				)
			);
		}

		$variation = array();
		// Collect posted attribute_* values for variable products.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		foreach ( $_POST as $key => $value ) {
			$clean_key = sanitize_text_field( wp_unslash( (string) $key ) );
			if ( 0 === strpos( $clean_key, 'attribute_' ) ) {
				$variation[ $clean_key ] = sanitize_text_field( wp_unslash( (string) $value ) );
			}
		}

		if ( $product->is_type( 'variable' ) ) {
			if ( $variation_id <= 0 ) {
				wp_send_json_error(
					array(
						'message' => __( 'Please select all product options before adding to cart.', 'wsp-elementor-product' ),
					)
				);
			}

			$variation_obj = wc_get_product( $variation_id );
			if ( ! $variation_obj || $variation_obj->get_parent_id() !== $product_id ) {
				wp_send_json_error(
					array(
						'message' => __( 'Selected variation is not valid.', 'wsp-elementor-product' ),
					)
				);
			}
		}

		$quantity = max( 1, (float) $quantity );

		$passed_validation = apply_filters(
			'woocommerce_add_to_cart_validation',
			true,
			$product_id,
			$quantity,
			$variation_id,
			$variation
		);

		if ( ! $passed_validation ) {
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$error_msg = __( 'Unable to add this product to your cart.', 'wsp-elementor-product' );
			if ( ! empty( $notices ) ) {
				$first = reset( $notices );
				if ( is_array( $first ) && ! empty( $first['notice'] ) ) {
					$error_msg = wp_strip_all_tags( $first['notice'] );
				}
			}
			wp_send_json_error( array( 'message' => $error_msg ) );
		}

		$cart_item_key = WC()->cart->add_to_cart( $product_id, $quantity, $variation_id, $variation );

		if ( ! $cart_item_key ) {
			$notices = wc_get_notices( 'error' );
			wc_clear_notices();
			$error_msg = __( 'Could not add product to cart. Please check stock availability.', 'wsp-elementor-product' );
			if ( ! empty( $notices ) ) {
				$first = reset( $notices );
				if ( is_array( $first ) && ! empty( $first['notice'] ) ) {
					$error_msg = wp_strip_all_tags( $first['notice'] );
				}
			}
			wp_send_json_error( array( 'message' => $error_msg ) );
		}

		do_action( 'woocommerce_ajax_added_to_cart', $product_id );

		if ( method_exists( WC()->cart, 'maybe_set_cart_cookies' ) ) {
			WC()->cart->maybe_set_cart_cookies();
		}
		WC()->cart->calculate_totals();

		if ( 'yes' === get_option( 'woocommerce_cart_redirect_after_add' ) && ! $buy_now ) {
			wc_add_to_cart_message( array( $product_id => $quantity ), true );
		}

		// Build refreshed fragments so WoodMart & WooCommerce mini-cart update immediately.
		ob_start();
		woocommerce_mini_cart();
		$mini_cart = ob_get_clean();

		$fragments = apply_filters(
			'woocommerce_add_to_cart_fragments',
			array(
				'div.widget_shopping_cart_content' => '<div class="widget_shopping_cart_content">' . $mini_cart . '</div>',
			)
		);

		$cart_hash = WC()->cart->get_cart_hash();

		$cart_url     = wc_get_cart_url();
		$checkout_url = wc_get_checkout_url();

		if ( function_exists( 'wc_get_page_id' ) ) {
			$cart_pid     = Polylang_Compat::translate_post_id( (int) wc_get_page_id( 'cart' ) );
			$checkout_pid = Polylang_Compat::translate_post_id( (int) wc_get_page_id( 'checkout' ) );
			if ( $cart_pid > 0 ) {
				$t_cart = get_permalink( $cart_pid );
				if ( is_string( $t_cart ) && '' !== $t_cart ) {
					$cart_url = $t_cart;
				}
			}
			if ( $checkout_pid > 0 ) {
				$t_checkout = get_permalink( $checkout_pid );
				if ( is_string( $t_checkout ) && '' !== $t_checkout ) {
					$checkout_url = $t_checkout;
				}
			}
		}

		$success_payload = array(
			'message'        => __( 'Added to your cart successfully!', 'wsp-elementor-product' ),
			'cart_url'       => $cart_url,
			'checkout_url'   => $checkout_url,
			'redirect_url'   => $buy_now ? $checkout_url : '',
			'fragments'      => $fragments,
			'cart_hash'      => $cart_hash,
			'cart_count'     => WC()->cart->get_cart_contents_count(),
			'cart_subtotal'  => WC()->cart->get_cart_subtotal(),
			'shipping_state' => Plugin::get_cart_shipping_snapshot(),
		);

		if ( '' !== $tok_cache_key ) {
			set_transient( $tok_cache_key, $success_payload, 25 );
		}

		wp_send_json_success( $success_payload );
	}

	/**
	 * Send JSON error after discarding any stray PHP notices/warnings emitted by third-party hooks.
	 *
	 * @param array<string, mixed> $data           Response payload.
	 * @param int                  $base_ob_level  Output buffer level recorded at handler start.
	 */
	private static function send_clean_json_error( array $data, int $base_ob_level = 0 ): void {
		while ( ob_get_level() > $base_ob_level ) {
			@ob_end_clean(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		wp_send_json_error( $data );
	}

	/**
	 * Send JSON success after discarding any stray PHP notices/warnings emitted by third-party hooks.
	 *
	 * @param array<string, mixed> $data           Response payload.
	 * @param int                  $base_ob_level  Output buffer level recorded at handler start.
	 */
	private static function send_clean_json_success( array $data, int $base_ob_level = 0 ): void {
		while ( ob_get_level() > $base_ob_level ) {
			@ob_end_clean(); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		wp_send_json_success( $data );
	}

	/**
	 * Handle AJAX Product Review submission cleanly across WordPress, WooCommerce & Polylang.
	 */
	public static function handle_submit_review(): void {
		$base_ob_level = ob_get_level();
		ob_start();

		try {
			Polylang_Compat::maybe_reload_domain();

			if ( false === check_ajax_referer( 'wsp_ajax_nonce', 'wsp_review_nonce', false ) ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'Security check expired. Please refresh the page and try again.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$product_id = isset( $_POST['comment_post_ID'] ) ? absint( $_POST['comment_post_ID'] ) : 0;
			if ( $product_id <= 0 || 'product' !== get_post_type( $product_id ) || 'publish' !== get_post_status( $product_id ) || post_password_required( $product_id ) ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'Invalid product for review.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			$client_ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : 'unknown';
			$rl_key    = 'wsp_rev_rl_' . md5( $client_ip . '|' . $product_id );
			$rl_count  = (int) get_transient( $rl_key );
			if ( $rl_count >= 5 ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'Too many review submissions. Please wait a few minutes and try again.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}
			set_transient( $rl_key, $rl_count + 1, 10 * MINUTE_IN_SECONDS );

			$product = wc_get_product( $product_id );
			if ( ! $product instanceof \WC_Product ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'Product not found.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			if ( 'no' === get_option( 'woocommerce_enable_reviews', 'yes' ) || ! comments_open( $product_id ) ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'Reviews are closed for this product.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			if ( get_option( 'comment_registration' ) && ! is_user_logged_in() ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'You must be logged in to post a review.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			if ( 'yes' === get_option( 'woocommerce_review_rating_verification_required' ) ) {
				$current_user = wp_get_current_user();
				$bought       = is_user_logged_in() && wc_customer_bought_product( $current_user->user_email, get_current_user_id(), $product_id );
				if ( ! $bought ) {
					self::send_clean_json_error(
						array(
							'message' => __( 'Only logged in customers who have purchased this product may leave a review.', 'wsp-elementor-product' ),
						),
						$base_ob_level
					);
				}
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$rating = isset( $_POST['rating'] ) ? absint( $_POST['rating'] ) : 0;
			if ( function_exists( 'wc_review_ratings_enabled' ) && wc_review_ratings_enabled() ) {
				$rating_required = function_exists( 'wc_review_ratings_required' ) ? wc_review_ratings_required() : ( 'yes' === get_option( 'woocommerce_review_rating_required', 'yes' ) );
				if ( $rating_required && ( $rating < 1 || $rating > 5 ) ) {
					self::send_clean_json_error(
						array(
							'message' => __( 'Please choose a star rating before submitting.', 'wsp-elementor-product' ),
						),
						$base_ob_level
					);
				}
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing
			$comment_body = isset( $_POST['comment'] ) ? trim( (string) wp_unslash( $_POST['comment'] ) ) : '';
			if ( '' === $comment_body ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'Please write your review text.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			if ( ! is_user_logged_in() && get_option( 'require_name_email' ) ) {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$author = isset( $_POST['author'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['author'] ) ) ) : '';
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$email  = isset( $_POST['email'] ) ? trim( sanitize_email( wp_unslash( (string) $_POST['email'] ) ) ) : '';
				if ( '' === $author ) {
					self::send_clean_json_error(
						array(
							'message' => __( 'Please enter your name.', 'wsp-elementor-product' ),
						),
						$base_ob_level
					);
				}
				if ( '' === $email || ! is_email( $email ) ) {
					self::send_clean_json_error(
						array(
							'message' => __( 'Please enter a valid email address.', 'wsp-elementor-product' ),
						),
						$base_ob_level
					);
				}
			}

			// Ensure WC_Comments marks top-level product comments as type 'review' even inside admin-ajax.php (where is_admin() is true).
			$force_review_type = static function ( $comment_data ) use ( $product_id ) {
				if ( ! is_array( $comment_data ) ) {
					return $comment_data;
				}
				$parent = isset( $comment_data['comment_parent'] ) ? (int) $comment_data['comment_parent'] : 0;
				if ( 0 === $parent && isset( $comment_data['comment_post_ID'] ) && (int) $comment_data['comment_post_ID'] === $product_id ) {
					$comment_data['comment_type'] = 'review';
				}
				return $comment_data;
			};
			add_filter( 'preprocess_comment', $force_review_type, 5 );

			// Encode 4-byte UTF-8 emojis cleanly if wp_comments table uses legacy utf8/utf8mb3 charset.
			$encode_emoji_if_needed = static function ( $content ) {
				global $wpdb;
				if ( ! is_string( $content ) ) {
					return $content;
				}
				if ( function_exists( 'wp_encode_emoji' ) && isset( $wpdb ) && method_exists( $wpdb, 'get_col_charset' ) ) {
					$charset = (string) $wpdb->get_col_charset( $wpdb->comments, 'comment_content' );
					if ( '' !== $charset && 'utf8mb4' !== strtolower( $charset ) ) {
						$content = wp_encode_emoji( $content );
					}
				}
				return $content;
			};
			add_filter( 'pre_comment_content', $encode_emoji_if_needed, 10 );

			// Convert any third-party wp_die() during comment submission into a clean JSON error response.
			$ajax_die_override = static function () use ( $base_ob_level ) {
				return static function ( $message = '' ) use ( $base_ob_level ) {
					$text = '';
					if ( is_wp_error( $message ) ) {
						$text = wp_strip_all_tags( $message->get_error_message() );
					} elseif ( is_string( $message ) ) {
						$text = trim( wp_strip_all_tags( $message ) );
					}
					self::send_clean_json_error(
						array(
							'message' => '' !== $text ? $text : __( 'Unable to save your review. Please try again.', 'wsp-elementor-product' ),
						),
						$base_ob_level
					);
				};
			};
			add_filter( 'wp_die_ajax_handler', $ajax_die_override, 999 );
			add_filter( 'wp_die_handler', $ajax_die_override, 999 );

			try {
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$comment = wp_handle_comment_submission( wp_unslash( $_POST ) );
			} finally {
				remove_filter( 'wp_die_ajax_handler', $ajax_die_override, 999 );
				remove_filter( 'wp_die_handler', $ajax_die_override, 999 );
				remove_filter( 'preprocess_comment', $force_review_type, 5 );
				remove_filter( 'pre_comment_content', $encode_emoji_if_needed, 10 );
			}

			if ( is_wp_error( $comment ) ) {
				self::send_clean_json_error(
					array(
						'message' => wp_strip_all_tags( $comment->get_error_message() ),
					),
					$base_ob_level
				);
			}

			if ( ! $comment instanceof \WP_Comment ) {
				self::send_clean_json_error(
					array(
						'message' => __( 'Unable to save your review. Please try again.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			if ( function_exists( 'wc_review_ratings_enabled' ) && wc_review_ratings_enabled() && $rating >= 1 && $rating <= 5 ) {
				update_comment_meta( $comment->comment_ID, 'rating', $rating );
			}

			if ( class_exists( '\WC_Comments' ) && method_exists( '\WC_Comments', 'add_comment_purchase_verification' ) ) {
				try {
					if ( ! metadata_exists( 'comment', $comment->comment_ID, 'verified' ) ) {
						\WC_Comments::add_comment_purchase_verification( $comment->comment_ID );
					}
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// Ignore verification errors if helper signature differs.
				}
			}

			$comment_status = (string) $comment->comment_approved;
			if ( 'spam' === $comment_status || 'trash' === $comment_status ) {
				if ( class_exists( '\WC_Comments' ) ) {
					try {
						\WC_Comments::clear_transients( $product_id );
					} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
						// Ignore non-fatal cache clear errors.
					}
				}
				self::send_clean_json_error(
					array(
						'message' => __( 'Your review could not be published under site moderation rules.', 'wsp-elementor-product' ),
					),
					$base_ob_level
				);
			}

			// Enforce holding submitted product reviews in pending moderation until an admin explicitly approves them.
			if ( Plugin::is_review_moderation_required() && '1' === $comment_status ) {
				wp_set_comment_status( (int) $comment->comment_ID, 'hold' );
				clean_comment_cache( (int) $comment->comment_ID );
				$fresh_c = get_comment( (int) $comment->comment_ID );
				if ( $fresh_c instanceof \WP_Comment ) {
					$comment        = $fresh_c;
					$comment_status = (string) $comment->comment_approved;
				} else {
					$comment_status = '0';
				}
			}

			// Handle optional customer photo & video uploads securely without ever crashing review persistence.
			$media_errors       = array();
			$uploaded_media_ids = self::handle_review_media_uploads( (int) $comment->comment_ID, $product_id, $media_errors );

			if ( class_exists( '\WC_Comments' ) ) {
				try {
					\WC_Comments::clear_transients( $product_id );
				} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
					// Ignore non-fatal cache clear errors.
				}
			}

			try {
				$user = wp_get_current_user();
				// phpcs:ignore WordPress.Security.NonceVerification.Missing
				$cookies_consent = ! isset( $_POST['wp-comment-cookies-consent'] ) || ! empty( $_POST['wp-comment-cookies-consent'] );
				do_action( 'set_comment_cookies', $comment, $user, $cookies_consent );
			} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Ignore cookie hook notices.
			}

			$is_approved   = ( '1' === $comment_status );
			$fresh_product = wc_get_product( $product_id );
			$fresh_reviews = $fresh_product instanceof \WC_Product ? Plugin::get_product_reviews_data( $fresh_product, true ) : array();
			$rev_count     = (int) ( $fresh_reviews['review_count'] ?? ( $fresh_product instanceof \WC_Product ? $fresh_product->get_review_count() : 0 ) );
			$avg_rating    = (float) ( $fresh_reviews['avg_rating'] ?? ( $fresh_product instanceof \WC_Product ? $fresh_product->get_average_rating() : 0.0 ) );
			$rating_counts = (array) ( $fresh_reviews['rating_counts'] ?? array() );
			$new_media     = ( $is_approved && ! empty( $uploaded_media_ids ) ) ? Plugin::get_review_media_items( $comment ) : array();
			$total_media   = count( (array) ( $fresh_reviews['media_items'] ?? array() ) );
			$review_html   = $is_approved ? Plugin::render_review_item_html( $comment ) : '';

			self::send_clean_json_success(
				array(
					'approved'          => $is_approved,
					'comment_id'        => (int) $comment->comment_ID,
					'message'           => $is_approved
						? __( 'Thank you! Your review has been published.', 'wsp-elementor-product' )
						: __( 'Thank you! Your review has been submitted and is awaiting approval.', 'wsp-elementor-product' ),
					'warning_message'   => ! empty( $media_errors ) ? implode( ' ', array_unique( $media_errors ) ) : '',
					'review_html'       => $review_html,
					'review_count'      => $rev_count,
					'average_rating'    => number_format_i18n( $avg_rating, 1 ),
					'stars_html'        => Plugin::render_svg_stars( $avg_rating ),
					'rating_bars_html'  => Plugin::render_rating_bars_html( $rating_counts ),
					'new_media_items'   => $new_media,
					'total_media_count' => $total_media,
					'short_count_label' => $rev_count > 0
						? '(' . sprintf( _n( '%s review', '%s reviews', $rev_count, 'wsp-elementor-product' ), number_format_i18n( $rev_count ) ) . ')'
						: __( 'Be the first to review', 'wsp-elementor-product' ),
					'count_label'       => $rev_count > 0
						? sprintf( _n( '%s customer review', '%s customer reviews', $rev_count, 'wsp-elementor-product' ), number_format_i18n( $rev_count ) )
						: __( 'No reviews yet — be the first to share your thoughts.', 'wsp-elementor-product' ),
				),
				$base_ob_level
			);
		} catch ( \Throwable $e ) {
			self::send_clean_json_error(
				array(
					'message' => __( 'Unable to save your review. Please try again.', 'wsp-elementor-product' ),
				),
				$base_ob_level
			);
		}
	}

	/**
	 * Securely validate and upload customer review photos & videos into WordPress Media Library.
	 *
	 * @param int      $comment_id   Comment ID.
	 * @param int      $product_id   Product ID.
	 * @param string[] $media_errors Collected non-fatal attachment error messages.
	 * @return int[] Uploaded attachment IDs.
	 */
	private static function handle_review_media_uploads( int $comment_id, int $product_id, array &$media_errors = array() ): array {
		if ( false === check_ajax_referer( 'wsp_ajax_nonce', 'wsp_review_nonce', false ) ) {
			return array();
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( empty( $_FILES['wsp_review_media'] ) || ! is_array( $_FILES['wsp_review_media'] ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput
		$raw_files = $_FILES['wsp_review_media'];
		$files     = array();

		$upload_error_msg = static function ( int $err_code ): string {
			switch ( $err_code ) {
				case UPLOAD_ERR_INI_SIZE:
				case UPLOAD_ERR_FORM_SIZE:
					return __( 'One of the selected files exceeds the server upload size limit.', 'wsp-elementor-product' );
				case UPLOAD_ERR_PARTIAL:
					return __( 'One of the files was only partially uploaded. Please try again.', 'wsp-elementor-product' );
				default:
					return __( 'Your review was saved, but one or more attachments could not be uploaded.', 'wsp-elementor-product' );
			}
		};

		if ( isset( $raw_files['name'] ) && is_array( $raw_files['name'] ) ) {
			$count = count( $raw_files['name'] );
			for ( $i = 0; $i < $count; $i++ ) {
				$raw_name = (string) ( $raw_files['name'][ $i ] ?? '' );
				$err_code = (int) ( $raw_files['error'][ $i ] ?? UPLOAD_ERR_NO_FILE );
				if ( '' === $raw_name || UPLOAD_ERR_NO_FILE === $err_code ) {
					continue;
				}
				if ( UPLOAD_ERR_OK !== $err_code ) {
					$media_errors[] = $upload_error_msg( $err_code );
					continue;
				}
				$files[] = array(
					'name'     => sanitize_file_name( wp_unslash( $raw_name ) ),
					'type'     => (string) ( $raw_files['type'][ $i ] ?? '' ),
					'tmp_name' => (string) ( $raw_files['tmp_name'][ $i ] ?? '' ),
					'error'    => 0,
					'size'     => (int) ( $raw_files['size'][ $i ] ?? 0 ),
				);
			}
		} elseif ( ! empty( $raw_files['name'] ) ) {
			$err_code = (int) ( $raw_files['error'] ?? UPLOAD_ERR_NO_FILE );
			if ( UPLOAD_ERR_OK !== $err_code && UPLOAD_ERR_NO_FILE !== $err_code ) {
				$media_errors[] = $upload_error_msg( $err_code );
			} elseif ( UPLOAD_ERR_OK === $err_code ) {
				$files[] = array(
					'name'     => sanitize_file_name( wp_unslash( (string) $raw_files['name'] ) ),
					'type'     => (string) ( $raw_files['type'] ?? '' ),
					'tmp_name' => (string) ( $raw_files['tmp_name'] ?? '' ),
					'error'    => 0,
					'size'     => (int) ( $raw_files['size'] ?? 0 ),
				);
			}
		}

		if ( empty( $files ) ) {
			return array();
		}

		$files = array_slice( $files, 0, 6 );

		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		if ( ! function_exists( 'wp_read_video_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}

		if ( function_exists( 'wp_raise_memory_limit' ) ) {
			wp_raise_memory_limit( 'image' );
		}

		$allowed_mimes = array(
			'jpg|jpeg|jpe' => 'image/jpeg',
			'png'          => 'image/png',
			'gif'          => 'image/gif',
			'webp'         => 'image/webp',
			'mp4|m4v'      => 'video/mp4',
			'webm'         => 'video/webm',
			'mov|qt'       => 'video/quicktime',
		);

		$allow_review_mimes = static function ( $mimes ) use ( $allowed_mimes ) {
			if ( ! is_array( $mimes ) ) {
				$mimes = array();
			}
			return array_merge( $mimes, $allowed_mimes );
		};

		// Keep only compact thumbnail sizes during customer review upload so 18+ theme product sizes do not exhaust RAM.
		$limit_review_sizes = static function ( $sizes ) {
			if ( ! is_array( $sizes ) ) {
				return $sizes;
			}
			$keep = array();
			foreach ( array( 'thumbnail', 'medium', 'medium_large' ) as $k ) {
				if ( isset( $sizes[ $k ] ) ) {
					$keep[ $k ] = $sizes[ $k ];
				}
			}
			return $keep;
		};

		add_filter( 'upload_mimes', $allow_review_mimes, 999 );

		$uploaded_ids = array();

		try {
			foreach ( $files as $idx => $file ) {
				if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
					continue;
				}

				$orig_name = (string) $file['name'];
				$ext_info  = pathinfo( $orig_name );
				$ext       = isset( $ext_info['extension'] ) ? strtolower( (string) $ext_info['extension'] ) : '';
				$stem      = isset( $ext_info['filename'] ) ? trim( (string) $ext_info['filename'], ".-_ \t\n\r\0\x0B" ) : '';

				$checked = wp_check_filetype_and_ext( $file['tmp_name'], $orig_name, $allowed_mimes );
				$mime    = (string) ( $checked['type'] ?? '' );

				// Fallback for hosts missing php-fileinfo or stripping non-ASCII stems before extension.
				$img_info = false;
				if ( function_exists( 'getimagesize' ) ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
					$img_info = @getimagesize( $file['tmp_name'] );
				}

				if ( ( '' === $mime || ! in_array( $mime, $allowed_mimes, true ) ) && is_array( $img_info ) && ! empty( $img_info[2] ) ) {
					$img_map = array(
						IMAGETYPE_JPEG => array( 'jpg', 'image/jpeg' ),
						IMAGETYPE_PNG  => array( 'png', 'image/png' ),
						IMAGETYPE_GIF  => array( 'gif', 'image/gif' ),
						IMAGETYPE_WEBP => array( 'webp', 'image/webp' ),
					);
					if ( isset( $img_map[ $img_info[2] ] ) ) {
						$ext  = $img_map[ $img_info[2] ][0];
						$mime = $img_map[ $img_info[2] ][1];
					}
				}

				if ( '' === $mime || ! in_array( $mime, $allowed_mimes, true ) ) {
					$media_errors[] = __( 'Only JPG, PNG, WebP, GIF images and MP4, WebM, MOV videos are supported.', 'wsp-elementor-product' );
					continue;
				}

				$is_video = ( 0 === strpos( $mime, 'video/' ) );
				if ( '' === $ext ) {
					$mime_to_ext = array(
						'image/jpeg'      => 'jpg',
						'image/png'       => 'png',
						'image/gif'       => 'gif',
						'image/webp'      => 'webp',
						'video/mp4'       => 'mp4',
						'video/webm'      => 'webm',
						'video/quicktime' => 'mov',
					);
					$ext = $mime_to_ext[ $mime ] ?? ( $is_video ? 'mp4' : 'jpg' );
				}

				if ( '' === $stem || ! preg_match( '/[A-Za-z0-9]/', $stem ) ) {
					$stem = 'review-media-' . $comment_id . '-' . ( $idx + 1 );
				}
				$file['name'] = $stem . '.' . $ext;
				$file['type'] = $mime;

				$max_size = $is_video ? 25 * MB_IN_BYTES : 10 * MB_IN_BYTES;
				if ( (int) $file['size'] <= 0 || (int) $file['size'] > $max_size ) {
					$media_errors[] = __( 'One of the selected files exceeds the maximum size (10 MB for images, 25 MB for videos).', 'wsp-elementor-product' );
					continue;
				}

				if ( ! $is_video && ( false === $img_info || empty( $img_info[0] ) || empty( $img_info[1] ) ) ) {
					$media_errors[] = __( 'Only JPG, PNG, WebP, GIF images and MP4, WebM, MOV videos are supported.', 'wsp-elementor-product' );
					continue;
				}

				$upload = wp_handle_upload(
					$file,
					array(
						'test_form' => false,
						'mimes'     => $allowed_mimes,
					)
				);

				if ( ! is_array( $upload ) || ! empty( $upload['error'] ) || empty( $upload['file'] ) || empty( $upload['url'] ) ) {
					$media_errors[] = is_array( $upload ) && ! empty( $upload['error'] )
						? wp_strip_all_tags( (string) $upload['error'] )
						: __( 'Your review was saved, but one or more attachments could not be uploaded.', 'wsp-elementor-product' );
					continue;
				}

				try {
					$attachment = array(
						'guid'           => $upload['url'],
						'post_mime_type' => $upload['type'],
						'post_title'     => preg_replace( '/\.[^.]+$/', '', basename( $upload['file'] ) ),
						'post_content'   => '',
						'post_status'    => 'inherit',
						'post_parent'    => $product_id,
					);

					$attach_id = wp_insert_attachment( $attachment, $upload['file'], $product_id );
					if ( is_wp_error( $attach_id ) || ! $attach_id ) {
						$media_errors[] = __( 'Your review was saved, but one or more attachments could not be uploaded.', 'wsp-elementor-product' );
						continue;
					}

					if ( ! $is_video ) {
						add_filter( 'intermediate_image_sizes_advanced', $limit_review_sizes, 999 );
						try {
							$meta = wp_generate_attachment_metadata( $attach_id, $upload['file'] );
							if ( is_array( $meta ) && ! empty( $meta ) ) {
								wp_update_attachment_metadata( $attach_id, $meta );
							}
						} catch ( \Throwable $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
							// Keep uploaded attachment usable via full URL even if thumbnail generation throws.
						} finally {
							remove_filter( 'intermediate_image_sizes_advanced', $limit_review_sizes, 999 );
						}
					}

					update_post_meta( $attach_id, '_wsp_review_comment_id', $comment_id );
					update_post_meta( $attach_id, '_wsp_review_product_id', $product_id );
					$uploaded_ids[] = (int) $attach_id;
				} catch ( \Throwable $e ) {
					$media_errors[] = __( 'Your review was saved, but one or more attachments could not be uploaded.', 'wsp-elementor-product' );
				}
			}
		} finally {
			remove_filter( 'upload_mimes', $allow_review_mimes, 999 );
		}

		if ( ! empty( $uploaded_ids ) ) {
			update_comment_meta( $comment_id, 'wsp_review_media_ids', $uploaded_ids );
		}

		return $uploaded_ids;
	}
}
