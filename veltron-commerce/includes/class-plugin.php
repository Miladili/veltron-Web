<?php
/**
 * Main Plugin Controller.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	/**
	 * Option key enforcing admin approval before product reviews appear on the storefront.
	 */
	const OPTION_REQUIRE_REVIEW_APPROVAL = 'wsp_reviews_require_approval';

	/**
	 * Singleton instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Guard to ensure inline CSS is printed at most once per request.
	 *
	 * @var bool
	 */
	private static $inline_css_printed = false;

	/**
	 * Guard to ensure global industry palette tokens CSS is printed at most once per request.
	 *
	 * @var bool
	 */
	private static $palette_css_printed = false;

	/**
	 * In-memory cached minified CSS string.
	 *
	 * @var string|null
	 */
	private static $minified_css_cache = null;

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
	 * Check whether all frontend product reviews must wait for admin approval before publishing.
	 */
	public static function is_review_moderation_required(): bool {
		return 'yes' === (string) get_option( self::OPTION_REQUIRE_REVIEW_APPROVAL, 'yes' );
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		Ajax_Handler::init();

		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );

		add_action( 'init', array( $this, 'maybe_migrate_elementor_first_mode' ), 5 );
		add_action( 'init', array( $this, 'register_assets' ), 20 );
		add_action( 'wp', array( $this, 'maybe_suppress_geo_notices' ), 25 );
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'wp_enqueue_scripts', array( $this, 'maybe_enqueue_product_assets' ), 99 );
		add_action( 'wp_head', array( $this, 'maybe_print_head_css' ), 99 );
		add_action( 'wp_head', array( $this, 'maybe_print_global_palette_css' ), 101 );
		add_action( 'elementor/frontend/after_register_scripts', array( $this, 'register_assets' ), 5 );
		add_action( 'elementor/editor/after_enqueue_styles', array( $this, 'enqueue_editor_styles' ) );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'enqueue_preview_styles' ) );
		add_action( 'elementor/preview/enqueue_scripts', array( $this, 'enqueue_preview_scripts' ) );

		// Enforce strict moderation for product reviews: hidden until admin approves.
		add_filter( 'pre_comment_approved', array( __CLASS__, 'enforce_product_review_moderation' ), 999, 2 );
		add_filter( 'comments_template_query_args', array( __CLASS__, 'filter_frontend_product_review_query_args' ), 999 );
		add_filter( 'woocommerce_product_review_list_args', array( __CLASS__, 'filter_frontend_product_review_query_args' ), 999 );
		add_action( 'pre_get_comments', array( __CLASS__, 'filter_frontend_comment_queries' ), 999 );

		if ( is_admin() ) {
			add_action( 'admin_init', array( $this, 'handle_diagnostic_admin_actions' ) );
			add_action( 'admin_notices', array( $this, 'render_diagnostic_admin_notice' ) );
		}
	}

	/**
	 * Register custom Elementor widget categories.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Elementor elements manager.
	 */
	public function register_category( $elements_manager ): void {
		$elements_manager->add_category(
			'wsp-product-pro',
			array(
				'title' => __( 'Veltron Commerce — Full Builder', 'wsp-elementor-product' ),
				'icon'  => 'eicon-woo-commerce',
			)
		);
		$elements_manager->add_category(
			'wsp-product-modular',
			array(
				'title' => __( 'Veltron Commerce — Modular Blocks', 'wsp-elementor-product' ),
				'icon'  => 'eicon-product-meta',
			)
		);
		$elements_manager->add_category(
			'wsp-loop-builder',
			array(
				'title' => __( 'Veltron Commerce — Loop Builder', 'wsp-elementor-product' ),
				'icon'  => 'eicon-posts-grid',
			)
		);
		$elements_manager->add_category(
			'likadeo_luxury_category',
			array(
				'title' => __( 'Veltron Commerce — Cart & Account', 'wsp-elementor-product' ),
				'icon'  => 'eicon-user-circle-o',
			)
		);
		$elements_manager->add_category(
			'likadeo-elements',
			array(
				'title' => __( 'Veltron Commerce — Showcase Elements', 'wsp-elementor-product' ),
				'icon'  => 'fa fa-diamond',
			)
		);
	}

	/**
	 * Register Elementor widgets (All-in-One + Complete Modular Widget Suite).
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 */
	public function register_widgets( $widgets_manager ): void {
		if ( ! class_exists( '\\Elementor\\Widget_Base' ) ) {
			return;
		}
		$instances = array();

		if ( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_full_product' ) ) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-full-product-widget.php';
				if ( class_exists( Widgets\Full_Product_Widget::class ) ) {
					$instances[] = new Widgets\Full_Product_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-full-product-widget.php' );
			}
		}

		try {
			require_once WSP_PLUGIN_DIR . 'includes/widgets/class-base-product-widget.php';

			$modular_classes = array(
				'wsp_breadcrumbs'      => array( 'class-breadcrumbs-widget.php', Widgets\Modular\Breadcrumbs_Widget::class ),
				'wsp_gallery'          => array( 'class-gallery-widget.php', Widgets\Modular\Gallery_Widget::class ),
				'wsp_title'            => array( 'class-title-widget.php', Widgets\Modular\Title_Widget::class ),
				'wsp_rating_meta'      => array( 'class-rating-meta-widget.php', Widgets\Modular\Rating_Meta_Widget::class ),
				'wsp_price'            => array( 'class-price-widget.php', Widgets\Modular\Price_Widget::class ),
				'wsp_short_highlights' => array( 'class-short-highlights-widget.php', Widgets\Modular\Short_Highlights_Widget::class ),
				'wsp_add_to_cart'      => array( 'class-add-to-cart-widget.php', Widgets\Modular\Add_To_Cart_Widget::class ),
				'wsp_gift_wrap'        => array( 'class-gift-wrap-widget.php', Widgets\Modular\Gift_Wrap_Widget::class ),
				'wsp_shipping_bar'     => array( 'class-shipping-bar-widget.php', Widgets\Modular\Shipping_Bar_Widget::class ),
				'wsp_info_notice'      => array( 'class-info-notice-widget.php', Widgets\Modular\Info_Notice_Widget::class ),
				'wsp_trust_actions'    => array( 'class-trust-actions-widget.php', Widgets\Modular\Trust_Actions_Widget::class ),
				'wsp_tabs'             => array( 'class-tabs-widget.php', Widgets\Modular\Tabs_Widget::class ),
				'wsp_related'          => array( 'class-related-widget.php', Widgets\Modular\Related_Widget::class ),
				'wsp_sticky_bar'       => array( 'class-sticky-bar-widget.php', Widgets\Modular\Sticky_Bar_Widget::class ),
			);

			foreach ( $modular_classes as $slug => $entry ) {
				if ( class_exists( Admin_Hub::class ) && ! Admin_Hub::is_widget_enabled( $slug ) ) {
					continue;
				}
				list( $file, $fqcn ) = $entry;
				$path                = WSP_PLUGIN_DIR . 'includes/widgets/modular/' . $file;
				if ( file_exists( $path ) ) {
					try {
						require_once $path;
						if ( class_exists( $fqcn ) ) {
							$instances[] = new $fqcn();
						}
					} catch ( \Throwable $e ) {
						self::record_diagnostic_error( $e, 'register_widget:' . $file );
					}
				}
			}
		} catch ( \Throwable $e ) {
			self::record_diagnostic_error( $e, 'register_widget:class-base-product-widget.php' );
		}

		// Visual Loop Card Builder (8 Free Widgets — available on Elementor Free & Pro).
		if ( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_feature_enabled( 'loop_builder' ) ) {
			$loop_classes = array(
				'wsp_loop_grid_carousel' => array( 'class-loop-grid-carousel-widget.php', Widgets\Loop\Loop_Grid_Carousel_Widget::class ),
				'wsp_loop_image'         => array( 'class-loop-image-widget.php', Widgets\Loop\Loop_Image_Widget::class ),
				'wsp_loop_title'         => array( 'class-loop-title-widget.php', Widgets\Loop\Loop_Title_Widget::class ),
				'wsp_loop_price'         => array( 'class-loop-price-widget.php', Widgets\Loop\Loop_Price_Widget::class ),
				'wsp_loop_swatches'      => array( 'class-loop-swatches-widget.php', Widgets\Loop\Loop_Swatches_Widget::class ),
				'wsp_loop_atc'           => array( 'class-loop-atc-widget.php', Widgets\Loop\Loop_Atc_Widget::class ),
				'wsp_loop_meta'          => array( 'class-loop-meta-widget.php', Widgets\Loop\Loop_Meta_Widget::class ),
				'wsp_loop_actions'       => array( 'class-loop-actions-widget.php', Widgets\Loop\Loop_Actions_Widget::class ),
			);
			foreach ( $loop_classes as $slug => $entry ) {
				if ( class_exists( Admin_Hub::class ) && ! Admin_Hub::is_widget_enabled( $slug ) ) {
					continue;
				}
				list( $file, $fqcn ) = $entry;
				$path                = WSP_PLUGIN_DIR . 'includes/widgets/loop/' . $file;
				if ( file_exists( $path ) ) {
					try {
						require_once $path;
						if ( class_exists( $fqcn ) ) {
							$instances[] = new $fqcn();
						}
					} catch ( \Throwable $e ) {
						self::record_diagnostic_error( $e, 'register_loop_widget:' . $file );
					}
				}
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'likadeo_account_dashboard' ) )
			&& class_exists( Account_Dashboard::class )
			&& Account_Dashboard::is_enabled()
			&& ! Account_Dashboard::has_snippet_conflict()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-account-dashboard-widget.php';
				if ( class_exists( Widgets\Account_Dashboard_Widget::class ) ) {
					$instances[] = new Widgets\Account_Dashboard_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-account-dashboard-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_auth_studio' ) )
			&& class_exists( Auth_Studio::class )
			&& Auth_Studio::is_enabled()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-auth-studio-widget.php';
				if ( class_exists( Widgets\Auth_Studio_Widget::class ) ) {
					$instances[] = new Widgets\Auth_Studio_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-auth-studio-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'likadeo_luxury_cart' ) )
			&& class_exists( Luxury_Cart::class )
			&& Luxury_Cart::is_enabled()
			&& ! Luxury_Cart::has_snippet_conflict()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-luxury-cart-widget.php';
				if ( class_exists( Widgets\Luxury_Cart_Widget::class ) ) {
					$instances[] = new Widgets\Luxury_Cart_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-luxury-cart-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'likadeo_ultimate_products' ) )
			&& class_exists( Luxury_Showcase::class )
			&& Luxury_Showcase::is_enabled()
			&& ! Luxury_Showcase::has_snippet_conflict()
			&& ! class_exists( '\Likadeo_Ultimate_Product_Widget' )
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-luxury-showcase-widget.php';
				if ( class_exists( Widgets\Luxury_Showcase_Widget::class ) ) {
					$instances[] = new Widgets\Luxury_Showcase_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-luxury-showcase-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_personalized_carousel' ) )
			&& class_exists( Smart_Recommendations::class )
			&& Smart_Recommendations::is_enabled()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-personalized-carousel-widget.php';
				if ( class_exists( Widgets\Personalized_Carousel_Widget::class ) ) {
					$instances[] = new Widgets\Personalized_Carousel_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-personalized-carousel-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_checkout_builder' ) )
			&& class_exists( Checkout_Conversion::class )
			&& Checkout_Conversion::is_enabled()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-checkout-builder-widget.php';
				if ( class_exists( Widgets\Checkout_Builder_Widget::class ) ) {
					$instances[] = new Widgets\Checkout_Builder_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-checkout-builder-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_live_search' ) )
			&& class_exists( Live_Search_Compare::class )
			&& Live_Search_Compare::is_enabled()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-live-search-widget.php';
				if ( class_exists( Widgets\Live_Search_Widget::class ) ) {
					$instances[] = new Widgets\Live_Search_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-live-search-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_store_benefits' ) )
			&& class_exists( Store_Benefits::class )
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-store-benefits-widget.php';
				if ( class_exists( Widgets\Store_Benefits_Widget::class ) ) {
					$instances[] = new Widgets\Store_Benefits_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-store-benefits-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_ai_search' ) )
			&& class_exists( AI_Search::class )
			&& AI_Search::is_enabled()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-ai-search-widget.php';
				if ( class_exists( Widgets\AI_Search_Widget::class ) ) {
					$instances[] = new Widgets\AI_Search_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-ai-search-widget.php' );
			}
		}

		if (
			( ! class_exists( Admin_Hub::class ) || Admin_Hub::is_widget_enabled( 'wsp_ai_concierge' ) )
			&& class_exists( AI_Concierge::class )
			&& AI_Concierge::is_enabled()
		) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-ai-concierge-widget.php';
				if ( class_exists( Widgets\AI_Concierge_Widget::class ) ) {
					$instances[] = new Widgets\AI_Concierge_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-ai-concierge-widget.php' );
			}
		}

		// The widget renders bar_html() directly with its own overrides, so it must
		// exist even when the automatic bar is switched off — that is the whole
		// point of placing one manually. Only the class needs to exist.
		if ( class_exists( Promo_Bar::class ) ) {
			try {
				require_once WSP_PLUGIN_DIR . 'includes/widgets/class-promo-bar-widget.php';
				if ( class_exists( Widgets\Promo_Bar_Widget::class ) ) {
					$instances[] = new Widgets\Promo_Bar_Widget();
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget:class-promo-bar-widget.php' );
			}
		}

		foreach ( $instances as $widget ) {
			try {
				if ( method_exists( $widgets_manager, 'register' ) ) {
					$widgets_manager->register( $widget );
				} else {
					$widgets_manager->register_widget_type( $widget );
				}
			} catch ( \Throwable $e ) {
				self::record_diagnostic_error( $e, 'register_widget_instance:' . get_class( $widget ) );
			}
		}
	}

	/**
	 * Register frontend CSS and JS assets early so Elementor & caches always see them.
	 */
	public function register_assets(): void {
		$css_path = WSP_PLUGIN_DIR . 'assets/css/wsp-frontend.css';
		$js_path  = WSP_PLUGIN_DIR . 'assets/js/wsp-frontend.js';
		$css_ver  = file_exists( $css_path ) ? WSP_VERSION . '.' . (string) filemtime( $css_path ) : WSP_VERSION;
		$js_ver   = file_exists( $js_path ) ? WSP_VERSION . '.' . (string) filemtime( $js_path ) : WSP_VERSION;

		if ( ! wp_style_is( 'wsp-frontend', 'registered' ) ) {
			wp_register_style(
				'wsp-frontend',
				WSP_PLUGIN_URL . 'assets/css/wsp-frontend.css',
				array(),
				$css_ver
			);
		}

		if ( ! wp_script_is( 'wsp-frontend', 'registered' ) ) {
			wp_register_script(
				'wsp-frontend',
				WSP_PLUGIN_URL . 'assets/js/wsp-frontend.js',
				array( 'jquery' ),
				$js_ver,
				true
			);
		}

		self::localize_frontend_data();
		if ( class_exists( Auth_Studio::class ) ) {
			Auth_Studio::register_frontend_assets();
		}
		if ( class_exists( Store_Benefits::class ) ) {
			Store_Benefits::register_assets();
		}
	}

	/**
	 * Refresh localized frontend strings in the active Polylang / WordPress language.
	 */
	public static function localize_frontend_data(): void {
		if ( ! wp_script_is( 'wsp-frontend', 'registered' ) ) {
			return;
		}
		Polylang_Compat::maybe_reload_domain();

		if ( function_exists( 'wp_scripts' ) ) {
			wp_scripts()->add_data( 'wsp-frontend', 'data', '' );
		}

		wp_localize_script(
			'wsp-frontend',
			'wspFrontendData',
			array(
				'ajaxUrl'        => Polylang_Compat::get_ajax_url(),
				'nonce'          => wp_create_nonce( 'wsp_ajax_nonce' ),
				'lang'           => Polylang_Compat::current_lang(),
				'isRtl'          => is_rtl(),
				'wcboostActive'  => Woodmart_Compat::is_wcboost_active(),
				'woodmartActive' => Woodmart_Compat::is_woodmart_active(),
				'priceFormat'    => self::get_price_format_data(),
				'shippingState'  => self::get_cart_shipping_snapshot(),
				'maxUploadBytes' => (int) wp_max_upload_size(),
				'maxPostBytes'   => self::get_effective_post_max_bytes(),
				'i18n'           => array(
					'addedToCart'                => __( 'Added to cart successfully!', 'wsp-elementor-product' ),
					'addedShort'                 => __( 'Added!', 'wsp-elementor-product' ),
					'viewCart'                   => __( 'View Cart', 'wsp-elementor-product' ),
					'selectOptions'              => __( 'Please select product options (e.g. color & size) first.', 'wsp-elementor-product' ),
					'copied'                     => __( 'Product link copied!', 'wsp-elementor-product' ),
					'couponCopied'               => __( 'Copied!', 'wsp-elementor-product' ),
					'adding'                     => __( 'Adding...', 'wsp-elementor-product' ),
					'close'                      => __( 'Close', 'wsp-elementor-product' ),
					'outOfStock'                 => __( 'Out of stock', 'wsp-elementor-product' ),
					'inStock'                    => __( 'In stock', 'wsp-elementor-product' ),
					'availableStock'             => __( 'Available in stock', 'wsp-elementor-product' ),
					'maxStockReached'            => __( 'Maximum available quantity in stock reached (%d).', 'wsp-elementor-product' ),
					'scrollToSelect'             => __( 'Select Options', 'wsp-elementor-product' ),
					'resetGallery'               => __( 'Main Gallery', 'wsp-elementor-product' ),
					'addedWishlist'              => __( 'Saved to Wishlist', 'wsp-elementor-product' ),
					'addWishlist'                => __( 'Add to Wishlist', 'wsp-elementor-product' ),
					'selectRating'               => __( 'Please choose a star rating before submitting.', 'wsp-elementor-product' ),
					'submittingReview'           => __( 'Submitting...', 'wsp-elementor-product' ),
					'reviewPublished'            => __( 'Thank you! Your review has been published.', 'wsp-elementor-product' ),
					'reviewPending'              => __( 'Thank you! Your review has been submitted and is awaiting approval.', 'wsp-elementor-product' ),
					'enterReviewText'            => __( 'Please write your review text.', 'wsp-elementor-product' ),
					'enterReviewerName'          => __( 'Please enter your name.', 'wsp-elementor-product' ),
					'enterReviewerEmail'         => __( 'Please enter a valid email address.', 'wsp-elementor-product' ),
					'readMore'                   => __( 'Read full description', 'wsp-elementor-product' ),
					'readLess'                   => __( 'Show less', 'wsp-elementor-product' ),
					'writeReview'                => __( 'Write a Review', 'wsp-elementor-product' ),
					'hideReviewForm'             => __( 'Close Review Form', 'wsp-elementor-product' ),
					/* translators: %s: formatted savings amount */
					'youSaveTpl'                 => __( 'You save %s', 'wsp-elementor-product' ),
					'shippingUnlockedTitle'      => __( 'Free shipping unlocked!', 'wsp-elementor-product' ),
					'shippingUnlockedSub'        => __( 'Your order qualifies for complimentary delivery.', 'wsp-elementor-product' ),
					'shippingRemainingTpl'       => __( 'Add %s more for Free Shipping', 'wsp-elementor-product' ),
					'shippingThresholdTpl'       => __( 'Free shipping on orders over %s', 'wsp-elementor-product' ),
					'shippingWithProductUnlocked'=> __( 'Adding this item unlocks Free Shipping!', 'wsp-elementor-product' ),
					'shippingWithProductRemTpl'  => __( 'With this item: %s left for Free Shipping', 'wsp-elementor-product' ),
					'mediaTooMany'               => __( 'You can attach up to 6 photos or videos per review.', 'wsp-elementor-product' ),
					'mediaInvalidType'           => __( 'Only JPG, PNG, WebP, GIF images and MP4, WebM, MOV videos are supported.', 'wsp-elementor-product' ),
					'mediaTooLarge'              => __( 'One of the selected files exceeds the maximum size (10 MB for images, 25 MB for videos).', 'wsp-elementor-product' ),
					/* translators: %s: formatted maximum server upload size */
					'mediaServerLimitTpl'        => __( 'The selected file exceeds the server upload limit (%s).', 'wsp-elementor-product' ),
					'mediaPartialWarn'           => __( 'Your review was saved, but one or more attachments could not be uploaded.', 'wsp-elementor-product' ),
					'videoLabel'                 => __( 'Video', 'wsp-elementor-product' ),
					'free'                       => __( 'Free', 'wsp-elementor-product' ),
					'voucherCopied'              => __( 'Code Copied!', 'wsp-elementor-product' ),
					'voucherApplying'            => __( 'Applying...', 'wsp-elementor-product' ),
					'redeemProcessing'           => __( 'Creating voucher...', 'wsp-elementor-product' ),
					'bdaySaving'                 => __( 'Saving...', 'wsp-elementor-product' ),
					/* translators: %s: formatted currency value */
					'redeemValueTpl'             => __( 'You will receive a %s discount voucher', 'wsp-elementor-product' ),
					'errorGeneric'               => __( 'Something went wrong. Please try again.', 'wsp-elementor-product' ),
				),
			)
		);
	}

	/**
	 * Read and safely minify frontend CSS for zero-FOUC inline delivery in <head>.
	 */
	public static function get_minified_frontend_css(): string {
		if ( null !== self::$minified_css_cache ) {
			return self::$minified_css_cache;
		}

		$css_path = WSP_PLUGIN_DIR . 'assets/css/wsp-frontend.css';
		if ( ! file_exists( $css_path ) ) {
			self::$minified_css_cache = '';
			return '';
		}

		$mtime     = (string) @filemtime( $css_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		$cache_key = 'wsp_css_' . md5( WSP_VERSION . '@' . $mtime );
		$cached    = get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			self::$minified_css_cache = $cached;
			return $cached;
		}

		$raw = file_get_contents( $css_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( ! is_string( $raw ) || '' === $raw ) {
			self::$minified_css_cache = '';
			return '';
		}

		$min = (string) preg_replace( '!/\*.*?\*/!s', '', $raw );
		$min = (string) preg_replace( '/\s+/', ' ', $min );
		$min = (string) preg_replace( '/\s*([{};,])\s*/', '$1', $min );
		$min = str_ireplace( '</style', '', trim( $min ) );

		self::$minified_css_cache = $min;
		set_transient( $cache_key, $min, 12 * HOUR_IN_SECONDS );

		return $min;
	}

	/**
	 * Print inline widget CSS once per request so slow or flaky connections never break styling.
	 */
	public static function print_inline_css_once(): void {
		if ( self::$inline_css_printed ) {
			return;
		}

		$css = self::get_minified_frontend_css();
		if ( '' === $css ) {
			return;
		}

		self::$inline_css_printed = true;
		echo "\n<style id=\"wsp-frontend-inline-css\">" . $css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$global_css = self::get_global_dashboard_css_overrides();
		if ( '' !== $global_css ) {
			echo "<style id=\"wsp-dashboard-global-vars\">" . $global_css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		self::print_global_palette_css_once();
	}

	/**
	 * Print WCAG-derived global palette CSS tokens once per request across all Veltron, AuraShop & Showcase widgets.
	 */
	public static function print_global_palette_css_once(): void {
		if ( self::$palette_css_printed || ! class_exists( Industry_Presets::class ) ) {
			return;
		}
		$pal_css = Industry_Presets::get_global_palette_css();
		if ( '' === $pal_css ) {
			return;
		}
		self::$palette_css_printed = true;
		echo "<style id=\"wsp-global-palette-tokens\">" . $pal_css . "</style>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Build global CSS variables from Dashboard settings (`Admin_Hub::get_global_product_defaults`).
	 * Uses zero-specificity `:where()` and avoids `!important` so Elementor {{WRAPPER}} Style controls always take priority.
	 */
	public static function get_global_dashboard_css_overrides(): string {
		if ( ! class_exists( Admin_Hub::class ) ) {
			return '';
		}
		$gp   = Admin_Hub::get_global_product_defaults();
		$vars = array();
		$pal  = class_exists( Industry_Presets::class )
			? Industry_Presets::resolve_palette_for_preset( 'single_product', (string) ( $gp['design_preset'] ?? 'bento' ) )
			: array();

		$accent = sanitize_hex_color( (string) ( $gp['accent_color'] ?? ( $pal['accent'] ?? '' ) ) );
		if ( $accent ) {
			$vars[] = '--wsp-accent:' . $accent;
			$btn_txt = class_exists( Industry_Presets::class ) ? Industry_Presets::best_text_contrast( $accent ) : '#ffffff';
			$vars[]  = '--wsp-btn-text:' . $btn_txt;
			$vars[]  = '--wsp-atc-text:' . $btn_txt;
		}
		$accent_h = sanitize_hex_color( (string) ( $gp['accent_hover_color'] ?? ( $pal['accent_hover'] ?? '' ) ) );
		if ( $accent_h ) {
			$vars[] = '--wsp-accent-hover:' . $accent_h;
		}
		$surface = sanitize_hex_color( (string) ( $gp['surface_color'] ?? ( $pal['surface'] ?? '' ) ) );
		if ( $surface ) {
			$vars[] = '--wsp-surface:' . $surface;
		}
		$card_bg = sanitize_hex_color( (string) ( $gp['card_bg_color'] ?? ( $pal['card_bg'] ?? '' ) ) );
		if ( $card_bg ) {
			$vars[] = '--wsp-card-bg:' . $card_bg;
		}
		$text = sanitize_hex_color( (string) ( $gp['text_color'] ?? ( $pal['text'] ?? '' ) ) );
		if ( $text ) {
			$vars[] = '--wsp-text:' . $text;
		}
		$muted = sanitize_hex_color( (string) ( $pal['muted'] ?? '' ) );
		if ( $muted ) {
			$vars[] = '--wsp-muted:' . $muted;
		}
		$border = sanitize_hex_color( (string) ( $pal['border'] ?? '' ) );
		if ( $border ) {
			$vars[] = '--wsp-border:' . $border;
		}
		if ( isset( $gp['border_radius'] ) && '' !== (string) $gp['border_radius'] ) {
			$r      = max( 0, min( 32, (int) $gp['border_radius'] ) );
			$vars[] = '--wsp-radius:' . $r . 'px';
			$vars[] = '--wsp-inner-radius:' . max( 0, $r - 4 ) . 'px';
		}
		$vars = array_filter( $vars );
		if ( empty( $vars ) ) {
			return '';
		}
		return ':where(.wsp-product-page,.wsp-modular-widget){' . implode( ';', $vars ) . ';}';
	}

	/**
	 * Detect whether current request should preload widget styles & scripts in <head>.
	 */
	public static function should_preload_assets(): bool {
		// On guest My Account login/register pages served by Auth Studio, skip heavy store CSS unless other shop widgets exist.
		if (
			! is_user_logged_in()
			&& function_exists( 'is_account_page' )
			&& is_account_page()
			&& class_exists( Auth_Studio::class )
			&& Auth_Studio::is_enabled()
			&& ! self::is_elementor_editor()
		) {
			$qid_acc = get_queried_object_id();
			$el_acc  = $qid_acc > 0 ? (string) get_post_meta( $qid_acc, '_elementor_data', true ) : '';
			$has_other_shop_widgets = '' !== $el_acc && (
				false !== strpos( $el_acc, 'wsp_full_product' )
				|| false !== strpos( $el_acc, 'likadeo_luxury_cart' )
				|| false !== strpos( $el_acc, 'wsp_checkout_builder' )
			);
			if ( ! $has_other_shop_widgets ) {
				return false;
			}
		}

		if (
			( function_exists( 'is_product' ) && is_product() )
			|| ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() )
			|| ( function_exists( 'is_woocommerce' ) && is_woocommerce() )
			|| ( class_exists( Template_Manager::class ) && Template_Manager::is_active() )
			|| ( class_exists( Account_Dashboard::class ) && Account_Dashboard::was_rendered() )
			|| ( class_exists( Luxury_Cart::class ) && Luxury_Cart::was_rendered() )
			|| ( function_exists( 'likadeo_dashboard_was_rendered' ) && likadeo_dashboard_was_rendered() )
			|| is_singular( array( 'product', 'woodmart_layout', 'elementor_library' ) )
			|| self::is_elementor_editor()
		) {
			return true;
		}

		$qid = get_queried_object_id();
		if ( $qid > 0 ) {
			$el_data = get_post_meta( $qid, '_elementor_data', true );
			$el_core = is_string( $el_data ) ? str_replace( '"widgetType":"wsp_store_benefits"', '', $el_data ) : '';
			if (
				'' !== $el_core
				&& (
					false !== strpos( $el_core, 'wsp_full_product' )
					|| false !== strpos( $el_core, '"widgetType":"wsp_' )
					|| false !== strpos( $el_core, 'likadeo_account_dashboard' )
					|| false !== strpos( $el_core, 'likadeo_luxury_cart' )
				)
			) {
				return true;
			}
		}

		if ( class_exists( Template_Manager::class ) && Template_Manager::is_active() ) {
			$tpl_id = Template_Manager::get_active_template_id();
			if ( $tpl_id > 0 ) {
				$el_data = get_post_meta( $tpl_id, '_elementor_data', true );
				if ( is_string( $el_data ) && '' !== $el_data ) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * Print inline CSS in <head> (priority 99, after theme/WoodMart styles) on matching views.
	 */
	public function maybe_print_head_css(): void {
		if ( self::should_preload_assets() ) {
			self::print_inline_css_once();
		}
	}

	/**
	 * Print global industry palette tokens in <head> whenever an active storefront profile exists
	 * or a WooCommerce / Elementor / AuraShop / Showcase surface is rendered.
	 */
	public function maybe_print_global_palette_css(): void {
		if ( self::$palette_css_printed || ! class_exists( Industry_Presets::class ) ) {
			return;
		}
		$has_saved_profile = is_array( get_option( Industry_Presets::OPTION_PROFILE, null ) );
		$is_wc_surface     = ( function_exists( 'is_woocommerce' ) && is_woocommerce() )
			|| ( function_exists( 'is_cart' ) && is_cart() )
			|| ( function_exists( 'is_checkout' ) && is_checkout() )
			|| ( function_exists( 'is_account_page' ) && is_account_page() );
		$is_store_view     = $has_saved_profile || self::should_preload_assets() || self::should_preload_showcase_assets() || $is_wc_surface;
		if ( ! $is_store_view ) {
			$qid = get_queried_object_id();
			if ( $qid > 0 ) {
				$el_data = (string) get_post_meta( $qid, '_elementor_data', true );
				$pc      = (string) get_post_field( 'post_content', $qid );
				if (
					false !== strpos( $el_data, 'aurashop_' )
					|| false !== strpos( $el_data, 'likadeo_' )
					|| false !== strpos( $el_data, 'wsp_' )
					|| false !== strpos( $pc, '[veltron_' )
					|| false !== strpos( $pc, '[aurashop_' )
					|| false !== strpos( $pc, '[lkd_' )
				) {
					$is_store_view = true;
				}
			}
		}
		if ( $is_store_view ) {
			self::print_global_palette_css_once();
		}
	}

	/**
	 * Suppress WoodMart / WooCommerce geolocation and notice boxes early on single product pages.
	 */
	public function maybe_suppress_geo_notices(): void {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return;
		}
		if ( apply_filters( 'wsp_suppress_single_product_geo_notices', true ) ) {
			Woodmart_Compat::suppress_single_product_geo_notices();
		}
	}

	/**
	 * Detect whether current request should preload Luxury Showcase styles & scripts cleanly in <head>.
	 */
	public static function should_preload_showcase_assets(): bool {
		if ( ! class_exists( Luxury_Showcase::class ) || ! Luxury_Showcase::is_enabled() || Luxury_Showcase::has_snippet_conflict() ) {
			return false;
		}
		if ( Luxury_Showcase::was_rendered() || self::is_elementor_editor() ) {
			return true;
		}
		if ( class_exists( Template_Manager::class ) && Template_Manager::is_active() ) {
			$ctx = Template_Manager::get_active_surface();
			if ( 'shop_archive' === $ctx ) {
				return true;
			}
			$tpl_id = Template_Manager::get_active_template_id();
			if ( $tpl_id > 0 ) {
				$tpl_el = get_post_meta( $tpl_id, '_elementor_data', true );
				if ( is_string( $tpl_el ) && false !== strpos( $tpl_el, 'likadeo_ultimate_products' ) ) {
					return true;
				}
			}
		}
		$qid = get_queried_object_id();
		if ( $qid > 0 ) {
			$el_data = get_post_meta( $qid, '_elementor_data', true );
			if ( is_string( $el_data ) && false !== strpos( $el_data, 'likadeo_ultimate_products' ) ) {
				return true;
			}
			$content = (string) get_post_field( 'post_content', $qid );
			if ( '' !== $content && ( false !== strpos( $content, '[likadeo_showcase' ) || false !== strpos( $content, '[likadeo_products' ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Ensure JS & swatch assets load properly on single product pages & Elementor layouts.
	 */
	public function maybe_enqueue_product_assets(): void {
		if ( self::should_preload_assets() ) {
			self::enqueue_widget_assets();
		}
		if ( self::should_preload_showcase_assets() ) {
			Luxury_Showcase::register_assets();
			wp_enqueue_style( 'likadeo-showcase' );
			wp_enqueue_script( 'likadeo-showcase' );
		}
	}

	/**
	 * Enqueue Elementor editor panel styles.
	 */
	public function enqueue_editor_styles(): void {
		wp_enqueue_style(
			'wsp-editor',
			WSP_PLUGIN_URL . 'assets/css/wsp-editor.css',
			array(),
			WSP_VERSION
		);
	}

	/**
	 * Enqueue styles inside Elementor preview iframe.
	 */
	public function enqueue_preview_styles(): void {
		$this->register_assets();
		Woodmart_Compat::enqueue_swatch_assets();
		if ( class_exists( Luxury_Showcase::class ) && Luxury_Showcase::is_enabled() && ! Luxury_Showcase::has_snippet_conflict() ) {
			Luxury_Showcase::register_assets();
			wp_enqueue_style( 'likadeo-showcase' );
		}
		if ( class_exists( Store_Benefits::class ) && Admin_Hub::is_widget_enabled( 'wsp_store_benefits' ) ) {
			Store_Benefits::register_assets();
			wp_enqueue_style( 'wsp-benefits' );
		}
	}

	/**
	 * Enqueue scripts inside Elementor preview iframe.
	 */
	public function enqueue_preview_scripts(): void {
		$this->register_assets();
		Woodmart_Compat::enqueue_swatch_assets();
		wp_enqueue_script( 'wsp-frontend' );
		if ( class_exists( Luxury_Showcase::class ) && Luxury_Showcase::is_enabled() && ! Luxury_Showcase::has_snippet_conflict() ) {
			Luxury_Showcase::register_assets();
			wp_enqueue_script( 'likadeo-showcase' );
		}
	}

	/**
	 * Enqueue assets when widget renders on the frontend.
	 */
	public static function enqueue_widget_assets(): void {
		if ( ! wp_script_is( 'wsp-frontend', 'registered' ) ) {
			self::instance()->register_assets();
		} else {
			self::localize_frontend_data();
		}
		if ( wp_script_is( 'wc-cart-fragments', 'registered' ) ) {
			wp_enqueue_script( 'wc-cart-fragments' );
		}
		Woodmart_Compat::enqueue_swatch_assets();
		wp_enqueue_script( 'wsp-frontend' );
	}

	/**
	 * Check whether Elementor editor or preview mode is active (including early hooks before Elementor flags initialize).
	 */
	public static function is_elementor_editor(): bool {
		if ( ! is_admin() && isset( $_GET['elementor-preview'] ) && '' !== trim( sanitize_text_field( wp_unslash( (string) $_GET['elementor-preview'] ) ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( is_admin() && isset( $_GET['action'] ) && 'elementor' === sanitize_key( wp_unslash( (string) $_GET['action'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 0 === strpos( sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ), 'elementor_' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return true;
		}
		if ( ! class_exists( '\Elementor\Plugin' ) ) {
			return false;
		}
		$el = \Elementor\Plugin::$instance;
		return ( isset( $el->editor ) && $el->editor->is_edit_mode() )
			|| ( isset( $el->preview ) && $el->preview->is_preview_mode() );
	}

	/**
	 * Resolve the WC_Product for the widget in all contexts.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 */
	public static function resolve_product( array $settings ): ?\WC_Product {
		$source = isset( $settings['product_source'] ) ? (string) $settings['product_source'] : 'current';

		if ( 'custom' === $source && ! empty( $settings['custom_product_id'] ) ) {
			$custom_product = wc_get_product( absint( $settings['custom_product_id'] ) );
			if ( $custom_product instanceof \WC_Product ) {
				return $custom_product;
			}
		}

		// Standard frontend / WoodMart Single Product Layout / Elementor Pro single template.
		global $product;
		if ( $product instanceof \WC_Product ) {
			return $product;
		}

		$queried_id = get_queried_object_id();
		if ( $queried_id && 'product' === get_post_type( $queried_id ) ) {
			$queried_product = wc_get_product( $queried_id );
			if ( $queried_product instanceof \WC_Product ) {
				return $queried_product;
			}
		}

		$current_id = get_the_ID();
		if ( $current_id && 'product' === get_post_type( $current_id ) ) {
			$post_product = wc_get_product( $current_id );
			if ( $post_product instanceof \WC_Product ) {
				return $post_product;
			}
		}

		// In Elementor editor / WoodMart Layout builder preview: use preview product ID or auto-pick a variable product.
		if ( ! empty( $settings['preview_product_id'] ) ) {
			$preview_product = wc_get_product( absint( $settings['preview_product_id'] ) );
			if ( $preview_product instanceof \WC_Product ) {
				return $preview_product;
			}
		}

		if ( self::is_elementor_editor() || in_array( get_post_type(), array( 'woodmart_layout', 'elementor_library' ), true ) ) {
			$variable_products = wc_get_products(
				array(
					'status'  => 'publish',
					'type'    => 'variable',
					'limit'   => 1,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);
			if ( ! empty( $variable_products ) && $variable_products[0] instanceof \WC_Product ) {
				return $variable_products[0];
			}

			$any_products = wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => 1,
					'orderby' => 'date',
					'order'   => 'DESC',
				)
			);
			if ( ! empty( $any_products ) && $any_products[0] instanceof \WC_Product ) {
				return $any_products[0];
			}
		}

		return null;
	}

	/**
	 * Load a plugin template with optional theme override.
	 *
	 * @param string               $template_name Relative path under templates/.
	 * @param array<string, mixed> $args          Variables extracted into template scope.
	 */
	public static function load_template( string $template_name, array $args = array() ): void {
		$theme_file = locate_template(
			array(
				'veltron-commerce/' . ltrim( $template_name, '/' ),
				'wsp-elementor-product/' . ltrim( $template_name, '/' ),
			)
		);
		$file       = $theme_file ? $theme_file : WSP_PLUGIN_DIR . 'templates/' . ltrim( $template_name, '/' );

		if ( ! file_exists( $file ) ) {
			return;
		}

		$render = static function ( string $__wsp_tpl_file, array $__wsp_tpl_args ): void {
			$blocked = array( 'this', 'GLOBALS', '_SERVER', '_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_REQUEST', '_ENV', 'wpdb', '__wsp_tpl_file', '__wsp_tpl_args' );
			foreach ( $__wsp_tpl_args as $__wsp_k => $__wsp_v ) {
				if ( is_string( $__wsp_k ) && ! in_array( $__wsp_k, $blocked, true ) && preg_match( '/^[a-zA-Z_][a-zA-Z0-9_]*$/', $__wsp_k ) ) {
					${$__wsp_k} = $__wsp_v;
				}
			}
			unset( $__wsp_k, $__wsp_v, $blocked );
			include $__wsp_tpl_file;
		};

		$ob_level = ob_get_level();
		ob_start();
		try {
			$render( $file, $args );
			echo ob_get_clean(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		} catch ( \Throwable $e ) {
			while ( ob_get_level() > $ob_level ) {
				ob_end_clean();
			}
			self::record_diagnostic_error( $e, 'template:' . $template_name );
			if ( self::can_show_admin_diagnostic() ) {
				echo self::render_admin_diagnostic_box( $e, 'Template: ' . $template_name ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			}
		}
	}

	/**
	 * Get a localized label, automatically resolving Polylang string translations & defaults.
	 *
	 * @param array<string, mixed> $settings Widget settings.
	 * @param string               $key      Setting key.
	 * @param string               $fallback Default fallback string.
	 */
	public static function get_label( array $settings, string $key, string $fallback ): string {
		if ( isset( $settings[ $key ] ) && '' !== trim( (string) $settings[ $key ] ) ) {
			return Polylang_Compat::translate_ui_text( (string) $settings[ $key ] );
		}
		return Polylang_Compat::translate_ui_text( $fallback );
	}

	/**
	 * Locale-aware list separator (comma for LTR languages like DE/FR/EN, Arabic comma for RTL).
	 */
	public static function list_sep(): string {
		return is_rtl() ? '، ' : ', ';
	}

	/**
	 * Render 5 crisp inline SVG stars with accurate percentage fill (100% font-independent).
	 *
	 * @param float  $rating      Rating between 0 and 5.
	 * @param string $extra_class Optional extra CSS class (e.g. 'wsp-stars--lg').
	 */
	public static function render_svg_stars( float $rating, string $extra_class = '' ): string {
		$rating   = max( 0.0, min( 5.0, $rating ) );
		$fill_pct = round( ( $rating / 5.0 ) * 100, 2 );
		$star_svg = '<svg class="wsp-star-svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>';
		$five     = str_repeat( $star_svg, 5 );

		$classes = trim( 'wsp-stars ' . $extra_class );

		return sprintf(
			'<span class="%1$s" aria-label="%2$s"><span class="wsp-stars-bg" aria-hidden="true">%3$s</span><span class="wsp-stars-fill" style="width: %4$s%%;" aria-hidden="true">%3$s</span></span>',
			esc_attr( $classes ),
			esc_attr( sprintf( __( 'Rated %s out of 5', 'wsp-elementor-product' ), number_format_i18n( $rating, 1 ) ) ),
			$five,
			esc_attr( (string) $fill_pct )
		);
	}

	/**
	 * Extract photo & video media attachments belonging to a single review comment.
	 *
	 * @param \WP_Comment $rev Review comment object.
	 * @return array<int, array<string, mixed>>
	 */
	public static function get_review_media_items( \WP_Comment $rev ): array {
		$comment_id = (int) $rev->comment_ID;
		if ( $comment_id <= 0 ) {
			return array();
		}

		$raw_ids = get_comment_meta( $comment_id, 'wsp_review_media_ids', true );
		$ids     = array();
		if ( is_array( $raw_ids ) ) {
			$ids = $raw_ids;
		} elseif ( is_string( $raw_ids ) && '' !== trim( $raw_ids ) ) {
			$ids = explode( ',', $raw_ids );
		}

		// Compatibility with WoodMart / popular WooCommerce photo review plugins if existing media exists.
		foreach ( array( '_woodmart_comment_images', 'reviews-images', 'wd_comment_images' ) as $compat_key ) {
			$compat_raw = get_comment_meta( $comment_id, $compat_key, true );
			if ( empty( $compat_raw ) ) {
				continue;
			}
			$compat_list = is_array( $compat_raw ) ? $compat_raw : explode( ',', (string) $compat_raw );
			foreach ( $compat_list as $cid ) {
				$ids[] = $cid;
			}
		}

		$clean_ids = array();
		foreach ( $ids as $id_raw ) {
			$aid = absint( trim( (string) $id_raw ) );
			if ( $aid > 0 && ! in_array( $aid, $clean_ids, true ) ) {
				$clean_ids[] = $aid;
			}
		}

		if ( empty( $clean_ids ) ) {
			return array();
		}

		$rev_rating  = (float) get_comment_meta( $comment_id, 'rating', true );
		$is_verified = function_exists( 'wc_review_is_from_verified_owner' ) && wc_review_is_from_verified_owner( $comment_id );
		$date_local  = ( ! empty( $rev->comment_date ) && '0000-00-00 00:00:00' !== $rev->comment_date ) ? $rev->comment_date : current_time( 'mysql' );
		$date_str    = date_i18n( get_option( 'date_format' ), strtotime( $date_local ) );
		$excerpt     = trim( wp_strip_all_tags( (string) $rev->comment_content ) );
		$avatar_url  = get_avatar_url( $rev, array( 'size' => 72 ) );

		$items = array();
		foreach ( $clean_ids as $att_id ) {
			$full_url = wp_get_attachment_url( $att_id );
			if ( ! $full_url ) {
				continue;
			}
			$mime = (string) get_post_mime_type( $att_id );
			if ( 0 === strpos( $mime, 'video/' ) ) {
				$items[] = array(
					'id'         => $att_id,
					'comment_id' => $comment_id,
					'type'       => 'video',
					'url'        => (string) $full_url,
					'full'       => (string) $full_url,
					'thumb'      => '',
					'mime'       => $mime,
					'alt'        => (string) $rev->comment_author,
					'author'     => (string) $rev->comment_author,
					'avatar'     => $avatar_url ? (string) $avatar_url : '',
					'rating'     => $rev_rating,
					'verified'   => $is_verified,
					'date'       => (string) $date_str,
					'excerpt'    => $excerpt,
				);
			} elseif ( wp_attachment_is_image( $att_id ) || 0 === strpos( $mime, 'image/' ) ) {
				$large = wp_get_attachment_image_url( $att_id, 'large' );
				$thumb = wp_get_attachment_image_url( $att_id, 'medium' );
				$alt   = (string) get_post_meta( $att_id, '_wp_attachment_image_alt', true );
				$items[] = array(
					'id'         => $att_id,
					'comment_id' => $comment_id,
					'type'       => 'image',
					'url'        => $large ? (string) $large : (string) $full_url,
					'full'       => (string) $full_url,
					'thumb'      => $thumb ? (string) $thumb : (string) $full_url,
					'mime'       => $mime,
					'alt'        => '' !== $alt ? $alt : (string) $rev->comment_author,
					'author'     => (string) $rev->comment_author,
					'avatar'     => $avatar_url ? (string) $avatar_url : '',
					'rating'     => $rev_rating,
					'verified'   => $is_verified,
					'date'       => (string) $date_str,
					'excerpt'    => $excerpt,
				);
			}
		}

		return $items;
	}

	/**
	 * Render 5-star breakdown bars HTML (used in tabs.php & AJAX review updates).
	 *
	 * @param array<int, int> $rating_counts Map of star (1..5) => count.
	 */
	public static function render_rating_bars_html( array $rating_counts ): string {
		$total_ratings = array_sum( $rating_counts );
		if ( $total_ratings <= 0 ) {
			return '';
		}
		ob_start();
		for ( $star = 5; $star >= 1; $star-- ) {
			$cnt = isset( $rating_counts[ $star ] ) ? (int) $rating_counts[ $star ] : 0;
			$pct = (int) round( ( $cnt / $total_ratings ) * 100 );
			?>
			<div class="wsp-rev-bar-row">
				<span class="wsp-rev-bar-label">
					<?php echo esc_html( (string) $star ); ?>
					<svg width="10" height="10" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"></polygon></svg>
				</span>
				<div class="wsp-rev-bar-track"><span style="width: <?php echo esc_attr( (string) $pct ); ?>%;"></span></div>
				<span class="wsp-rev-bar-pct"><?php echo esc_html( (string) $pct ); ?>%</span>
			</div>
			<?php
		}
		return (string) ob_get_clean();
	}

	/**
	 * Hold newly submitted frontend product reviews in pending status (`0`) until approved by an administrator.
	 *
	 * @param int|string|\WP_Error $approved    Current approval value (`0`, `1`, `spam`, `trash`, or WP_Error).
	 * @param array<string, mixed> $commentdata Sanitized comment data array.
	 * @return int|string|\WP_Error
	 */
	public static function enforce_product_review_moderation( $approved, $commentdata ) {
		if ( is_wp_error( $approved ) || 'spam' === (string) $approved || 'trash' === (string) $approved || '0' === (string) $approved ) {
			return $approved;
		}
		if ( ! self::is_review_moderation_required() ) {
			return $approved;
		}

		// Allow admin replies posted directly from wp-admin Comments / Reviews dashboard.
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $approved;
		}
		if ( wp_doing_ajax() ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$ajax_action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';
			if ( '' !== $ajax_action && 0 === strpos( $ajax_action, 'wsp_admin_' ) ) {
				return $approved;
			}
			// Admin quick-reply from wp-admin/edit-comments.php uses `replyto-comment`.
			if ( 'replyto-comment' === $ajax_action ) {
				return $approved;
			}
		}

		$post_id = is_array( $commentdata ) ? absint( $commentdata['comment_post_ID'] ?? 0 ) : 0;
		if ( $post_id > 0 && 'product' === get_post_type( $post_id ) ) {
			return 0;
		}

		return $approved;
	}

	/**
	 * Strip `include_unapproved` cookie preview from frontend WooCommerce / theme review lists
	 * so pending reviews NEVER show on product pages before admin approval.
	 *
	 * @param array<string, mixed> $args Comment query args.
	 * @return array<string, mixed>
	 */
	public static function filter_frontend_product_review_query_args( array $args ): array {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return $args;
		}
		if ( ! self::is_review_moderation_required() ) {
			return $args;
		}

		$post_id    = absint( $args['post_id'] ?? get_the_ID() );
		$is_product = ( $post_id > 0 && 'product' === get_post_type( $post_id ) )
			|| ( function_exists( 'is_product' ) && is_product() );

		if ( $is_product ) {
			unset( $args['include_unapproved'] );
			$args['status'] = 'approve';
		}

		return $args;
	}

	/**
	 * Ensure frontend comment queries for WooCommerce products strictly return approved reviews (`status = 'approve'`).
	 *
	 * @param \WP_Comment_Query $query WordPress comment query object.
	 */
	public static function filter_frontend_comment_queries( $query ): void {
		if ( ! ( $query instanceof \WP_Comment_Query ) ) {
			return;
		}
		if ( is_admin() ) {
			// Only enforce inside frontend-facing AJAX calls, never wp-admin screens or admin moderation AJAX.
			if ( ! wp_doing_ajax() ) {
				return;
			}
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$ajax_action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['action'] ) ) : '';
			if ( '' === $ajax_action || 0 === strpos( $ajax_action, 'wsp_admin_' ) || false !== strpos( $ajax_action, 'admin' ) ) {
				return;
			}
		}
		if ( ! self::is_review_moderation_required() ) {
			return;
		}

		$qv      = is_array( $query->query_vars ) ? $query->query_vars : array();
		$post_id = absint( $qv['post_id'] ?? 0 );
		$ptype   = (string) ( $qv['post_type'] ?? '' );
		$ctype   = (string) ( $qv['type'] ?? '' );

		$is_product_query = ( $post_id > 0 && 'product' === get_post_type( $post_id ) )
			|| ( 'product' === $ptype )
			|| ( 'review' === $ctype )
			|| ( function_exists( 'is_product' ) && is_product() && 0 === $post_id );

		if ( ! $is_product_query ) {
			return;
		}

		$query->query_vars['include_unapproved'] = array();
		if ( ! isset( $qv['status'] ) || '' === $qv['status'] || 'any' === $qv['status'] || 'all' === $qv['status'] || 'hold' === $qv['status'] || '0' === (string) $qv['status'] ) {
			$query->query_vars['status'] = 'approve';
		}
	}

	/**
	 * Query product reviews reliably across WooCommerce, Polylang, and pending moderation states.
	 *
	 * @param \WC_Product $product       Product instance.
	 * @param bool        $force_refresh Bypass per-request static cache.
	 * @return array<string, mixed>
	 */
	public static function get_product_reviews_data( \WC_Product $product, bool $force_refresh = false ): array {
		static $cache = array();

		$product_id = $product->get_id();
		if ( ! $force_refresh && isset( $cache[ $product_id ] ) ) {
			return $cache[ $product_id ];
		}

		$comment_args = array(
			'post_id'  => $product_id,
			'status'   => 'approve',
			'type__in' => array( 'review', 'comment', '' ),
			'orderby'  => 'comment_date_gmt',
			'order'    => 'DESC',
			'number'   => 100,
			'lang'     => '',
		);

		$comment_args = apply_filters( 'wsp_product_reviews_query_args', $comment_args, $product );
		unset( $comment_args['include_unapproved'] );
		$comment_args['status'] = 'approve';

		$raw_comments = get_comments( $comment_args );
		if ( ! is_array( $raw_comments ) ) {
			$raw_comments = array();
		}

		$excluded_types    = array( 'order_note', 'webhook_delivery', 'action_log' );
		$by_id             = array();
		$top_reviews       = array();
		$replies_by_parent = array();

		foreach ( $raw_comments as $c ) {
			if ( ! $c instanceof \WP_Comment ) {
				continue;
			}
			if ( '1' !== (string) $c->comment_approved ) {
				continue;
			}
			if ( in_array( (string) $c->comment_type, $excluded_types, true ) ) {
				continue;
			}
			$by_id[ (int) $c->comment_ID ] = $c;
		}

		foreach ( $by_id as $c ) {
			$parent_id = (int) $c->comment_parent;
			if ( $parent_id > 0 && isset( $by_id[ $parent_id ] ) ) {
				$replies_by_parent[ $parent_id ][] = $c;
			} else {
				$top_reviews[] = $c;
			}
		}

		foreach ( $replies_by_parent as $pid => $rep_list ) {
			$replies_by_parent[ $pid ] = array_reverse( $rep_list );
		}

		// Compute authoritative counts strictly from approved (`1`) reviews so stale WC transients never expose pending totals.
		$approved_top_count = 0;
		$sum_ratings        = 0.0;
		$rated_count        = 0;
		$calc_counts        = array();
		$media_items        = array();

		foreach ( $top_reviews as $rev ) {
			if ( '1' !== (string) $rev->comment_approved ) {
				continue;
			}
			$rev_media = self::get_review_media_items( $rev );
			if ( ! empty( $rev_media ) ) {
				foreach ( $rev_media as $m_item ) {
					$media_items[] = $m_item;
				}
			}
			++$approved_top_count;
			$r_val = (int) get_comment_meta( $rev->comment_ID, 'rating', true );
			if ( $r_val >= 1 && $r_val <= 5 ) {
				$sum_ratings += $r_val;
				++$rated_count;
				$calc_counts[ $r_val ] = ( $calc_counts[ $r_val ] ?? 0 ) + 1;
			}
		}

		if ( count( $raw_comments ) < 100 ) {
			$review_count  = $approved_top_count;
			$avg_rating    = $rated_count > 0 ? round( $sum_ratings / $rated_count, 2 ) : 0.0;
			$rating_counts = $calc_counts;
		} else {
			$review_count  = max( $approved_top_count, (int) $product->get_review_count() );
			$avg_rating    = (float) $product->get_average_rating();
			$rating_counts = (array) $product->get_rating_counts();
			if ( ( $avg_rating <= 0 || $rated_count > array_sum( $rating_counts ) ) && $rated_count > 0 ) {
				$avg_rating    = round( $sum_ratings / $rated_count, 2 );
				$rating_counts = $calc_counts;
			}
		}

		$cache[ $product_id ] = array(
			'reviews'           => $top_reviews,
			'replies_by_parent' => $replies_by_parent,
			'review_count'      => $review_count,
			'avg_rating'        => $avg_rating,
			'rating_counts'     => $rating_counts,
			'media_items'       => $media_items,
			'visible_total'     => count( $top_reviews ),
		);

		return $cache[ $product_id ];
	}

	/**
	 * Render a single review card HTML (shared by tabs.php template & AJAX review handler).
	 *
	 * @param \WP_Comment   $rev     Top-level review comment.
	 * @param \WP_Comment[] $replies Optional child replies.
	 */
	public static function render_review_item_html( \WP_Comment $rev, array $replies = array() ): string {
		$is_frontend_ctx = ( ! is_admin() ) || ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && 'wsp_submit_review' === $_REQUEST['action'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( $is_frontend_ctx && '1' !== (string) $rev->comment_approved ) {
			return '';
		}
		$rev_rating  = (float) get_comment_meta( $rev->comment_ID, 'rating', true );
		$is_verified = function_exists( 'wc_review_is_from_verified_owner' ) && wc_review_is_from_verified_owner( $rev->comment_ID );
		$is_pending  = ( '0' === (string) $rev->comment_approved );
		$date_gmt    = ( ! empty( $rev->comment_date_gmt ) && '0000-00-00 00:00:00' !== $rev->comment_date_gmt ) ? $rev->comment_date_gmt : gmdate( 'Y-m-d H:i:s' );
		$date_local  = ( ! empty( $rev->comment_date ) && '0000-00-00 00:00:00' !== $rev->comment_date ) ? $rev->comment_date : current_time( 'mysql' );
		$media_items = self::get_review_media_items( $rev );

		ob_start();
		?>
		<li class="wsp-review-item<?php echo $is_pending ? ' is-pending' : ''; ?>" id="comment-<?php echo esc_attr( (string) $rev->comment_ID ); ?>">
			<div class="wsp-review-head">
				<div class="wsp-review-author-wrap">
					<span class="wsp-review-avatar">
						<?php echo get_avatar( $rev, 36 ); ?>
					</span>
					<div>
						<div class="wsp-review-author-line">
							<strong class="wsp-review-author"><?php echo esc_html( $rev->comment_author ); ?></strong>
							<?php if ( $is_verified ) : ?>
								<span class="wsp-verified-badge">
									<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
									<?php esc_html_e( 'Verified Buyer', 'wsp-elementor-product' ); ?>
								</span>
							<?php endif; ?>
							<?php if ( $is_pending ) : ?>
								<span class="wsp-pending-badge"><?php esc_html_e( 'Awaiting approval', 'wsp-elementor-product' ); ?></span>
							<?php endif; ?>
						</div>
						<time class="wsp-review-date" datetime="<?php echo esc_attr( gmdate( 'c', strtotime( $date_gmt ) ) ); ?>">
							<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $date_local ) ) ); ?>
						</time>
					</div>
				</div>
				<?php if ( $rev_rating > 0 ) : ?>
					<?php echo self::render_svg_stars( $rev_rating ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
				<?php endif; ?>
			</div>
			<div class="wsp-review-body">
				<?php echo wp_kses_post( wpautop( $rev->comment_content ) ); ?>
			</div>
			<?php if ( ! empty( $media_items ) ) : ?>
				<div class="wsp-review-card-media">
					<?php foreach ( $media_items as $m_idx => $m_item ) : ?>
						<button type="button"
							class="wsp-rc-media-btn wsp-open-rev-media <?php echo 'video' === $m_item['type'] ? 'is-video' : 'is-image'; ?>"
							data-media-id="<?php echo esc_attr( (string) $m_item['id'] ); ?>"
							data-media-json="<?php echo esc_attr( (string) wp_json_encode( $m_item ) ); ?>"
							aria-label="<?php echo esc_attr( 'video' === $m_item['type'] ? __( 'Play customer video', 'wsp-elementor-product' ) : __( 'View customer photo', 'wsp-elementor-product' ) ); ?>">
							<?php if ( 'video' === $m_item['type'] ) : ?>
								<video src="<?php echo esc_url( $m_item['url'] . '#t=0.1' ); ?>" muted playsinline preload="metadata"></video>
								<span class="wsp-rc-play-badge" aria-hidden="true">
									<svg width="12" height="12" viewBox="0 0 24 24" fill="currentColor"><polygon points="6 4 20 12 6 20 6 4"></polygon></svg>
								</span>
							<?php else : ?>
								<img src="<?php echo esc_url( $m_item['thumb'] ); ?>" alt="<?php echo esc_attr( $m_item['alt'] ); ?>" loading="lazy" />
							<?php endif; ?>
						</button>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
			<?php if ( ! empty( $replies ) ) : ?>
				<ul class="wsp-review-replies">
					<?php foreach ( $replies as $reply ) : ?>
						<?php
						$rep_gmt   = ( ! empty( $reply->comment_date_gmt ) && '0000-00-00 00:00:00' !== $reply->comment_date_gmt ) ? $reply->comment_date_gmt : gmdate( 'Y-m-d H:i:s' );
						$rep_local = ( ! empty( $reply->comment_date ) && '0000-00-00 00:00:00' !== $reply->comment_date ) ? $reply->comment_date : current_time( 'mysql' );
						?>
						<li class="wsp-review-reply-item" id="comment-<?php echo esc_attr( (string) $reply->comment_ID ); ?>">
							<div class="wsp-review-reply-head">
								<strong class="wsp-review-author"><?php echo esc_html( $reply->comment_author ); ?></strong>
								<time class="wsp-review-date" datetime="<?php echo esc_attr( gmdate( 'c', strtotime( $rep_gmt ) ) ); ?>">
									<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $rep_local ) ) ); ?>
								</time>
							</div>
							<div class="wsp-review-body">
								<?php echo wp_kses_post( wpautop( $reply->comment_content ) ); ?>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</li>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Return WooCommerce currency formatting metadata for client-side live price formatting.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_price_format_data(): array {
		return array(
			'symbol'       => html_entity_decode( function_exists( 'get_woocommerce_currency_symbol' ) ? (string) get_woocommerce_currency_symbol() : '€', ENT_QUOTES, 'UTF-8' ),
			'pos'          => (string) get_option( 'woocommerce_currency_pos', 'left' ),
			'decimal_sep'  => function_exists( 'wc_get_price_decimal_separator' ) ? (string) wc_get_price_decimal_separator() : '.',
			'thousand_sep' => function_exists( 'wc_get_price_thousand_separator' ) ? (string) wc_get_price_thousand_separator() : ',',
			'decimals'     => function_exists( 'wc_get_price_decimals' ) ? absint( wc_get_price_decimals() ) : 2,
		);
	}

	/**
	 * Resolve the active WooCommerce Free Shipping minimum order threshold across shipping zones.
	 */
	public static function get_wc_free_shipping_min_amount(): ?float {
		static $resolved = false;
		static $cached   = null;

		if ( $resolved ) {
			return $cached;
		}
		$resolved = true;

		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return null;
		}

		$extract_from_zone = static function ( $zone ): ?array {
			if ( ! $zone || ! method_exists( $zone, 'get_shipping_methods' ) ) {
				return null;
			}
			$methods = $zone->get_shipping_methods( true );
			if ( ! is_array( $methods ) ) {
				return null;
			}
			$best = null;
			foreach ( $methods as $method ) {
				if ( ! is_object( $method ) || 'free_shipping' !== ( $method->id ?? '' ) ) {
					continue;
				}
				$requires         = method_exists( $method, 'get_option' ) ? (string) $method->get_option( 'requires' ) : (string) ( $method->requires ?? '' );
				$min_raw          = method_exists( $method, 'get_option' ) ? $method->get_option( 'min_amount' ) : ( $method->min_amount ?? 0 );
				$ignore_discounts = method_exists( $method, 'get_option' ) ? (string) $method->get_option( 'ignore_discounts' ) : (string) ( $method->ignore_discounts ?? 'no' );
				$min_amt          = (float) $min_raw;
				if ( $min_amt > 0 && in_array( $requires, array( 'min_amount', 'either', 'both' ), true ) ) {
					if ( null === $best || $min_amt < $best['amount'] ) {
						$best = array(
							'amount'           => $min_amt,
							'ignore_discounts' => ( 'yes' === $ignore_discounts ),
						);
					}
				}
			}
			return $best;
		};

		$best_meta = null;

		// 1. Check active cart shipping package zone first.
		if ( function_exists( 'WC' ) && WC()->cart && method_exists( WC()->cart, 'get_shipping_packages' ) && function_exists( 'wc_get_shipping_zone' ) ) {
			$packages = WC()->cart->get_shipping_packages();
			if ( ! empty( $packages ) && is_array( $packages ) ) {
				$first_pkg = reset( $packages );
				if ( is_array( $first_pkg ) ) {
					$cart_zone = wc_get_shipping_zone( $first_pkg );
					$found     = $extract_from_zone( $cart_zone );
					if ( null !== $found ) {
						$best_meta = $found;
					}
				}
			}
		}

		// 2. Fall back to store base country zone, then any configured shipping zone.
		if ( null === $best_meta ) {
			$base_country = ( function_exists( 'WC' ) && WC()->countries ) ? (string) WC()->countries->get_base_country() : '';
			$zones        = \WC_Shipping_Zones::get_zones();
			$any_found    = null;

			if ( is_array( $zones ) ) {
				foreach ( $zones as $zone_data ) {
					$zone_id = isset( $zone_data['id'] ) ? (int) $zone_data['id'] : ( isset( $zone_data['zone_id'] ) ? (int) $zone_data['zone_id'] : 0 );
					if ( $zone_id <= 0 ) {
						continue;
					}
					$zone_obj = \WC_Shipping_Zones::get_zone( $zone_id );
					$found    = $extract_from_zone( $zone_obj );
					if ( null === $found ) {
						continue;
					}

					if ( null === $any_found ) {
						$any_found = $found;
					}

					if ( '' !== $base_country && ! empty( $zone_data['zone_locations'] ) && is_array( $zone_data['zone_locations'] ) ) {
						foreach ( $zone_data['zone_locations'] as $loc ) {
							$code = is_object( $loc ) ? (string) ( $loc->code ?? '' ) : (string) ( $loc['code'] ?? '' );
							$type = is_object( $loc ) ? (string) ( $loc->type ?? '' ) : (string) ( $loc['type'] ?? '' );
							if ( ( 'country' === $type && $code === $base_country ) || ( 'state' === $type && 0 === strpos( $code, $base_country . ':' ) ) ) {
								$best_meta = $found;
								break 2;
							}
						}
					}
				}
			}

			if ( null === $best_meta ) {
				if ( null !== $any_found ) {
					$best_meta = $any_found;
				} else {
					$rest_of_world = \WC_Shipping_Zones::get_zone( 0 );
					$best_meta     = $extract_from_zone( $rest_of_world );
				}
			}
		}

		// 3. Fall back to WoodMart's Shipping Progress Bar amount if WooCommerce shipping zones had none.
		if ( null === $best_meta && function_exists( 'woodmart_get_opt' ) ) {
			$wd_amt = (float) woodmart_get_opt( 'shipping_progress_bar_amount', 0 );
			if ( $wd_amt > 0 ) {
				$best_meta = array(
					'amount'           => $wd_amt,
					'ignore_discounts' => false,
				);
			}
		}

		$cached = is_array( $best_meta ) ? (float) $best_meta['amount'] : null;

		if ( null !== $cached && has_filter( 'woodmart_shipping_progress_bar_amount' ) ) {
			$cached = (float) apply_filters( 'woodmart_shipping_progress_bar_amount', $cached );
		}

		$cached = apply_filters( 'wsp_wc_free_shipping_min_amount', $cached );
		if ( null !== $cached ) {
			$cached = max( 0.0, (float) $cached );
			if ( $cached <= 0 ) {
				$cached = null;
			}
		}

		return $cached;
	}

	/**
	 * Build live cart & free shipping progress snapshot.
	 *
	 * @param array<string, mixed> $settings Optional widget settings.
	 * @return array<string, mixed>
	 */
	public static function get_cart_shipping_snapshot( array $settings = array() ): array {
		if ( empty( $settings ) && class_exists( Admin_Hub::class ) ) {
			$settings = Admin_Hub::apply_global_product_settings( array() );
		}
		$include_tax = 'yes' === ( $settings['free_shipping_include_tax'] ?? 'yes' );
		$source      = (string) ( $settings['free_shipping_source'] ?? 'auto_wc' );
		$fallback    = isset( $settings['free_shipping_threshold'] ) ? max( 0.0, (float) $settings['free_shipping_threshold'] ) : 50.0;

		$wc_min = self::get_wc_free_shipping_min_amount();
		if ( 'custom' === $source ) {
			$threshold = $fallback;
		} else {
			$threshold = null !== $wc_min ? $wc_min : $fallback;
		}
		$threshold = max( 0.0, (float) apply_filters( 'wsp_free_shipping_threshold', $threshold, $settings ) );

		$subtotal_incl = 0.0;
		$subtotal_excl = 0.0;
		$is_empty      = true;
		$coupon_free   = false;
		$cart_count    = 0;

		if ( function_exists( 'WC' ) && WC()->cart ) {
			$cart       = WC()->cart;
			$cart_count = (int) $cart->get_cart_contents_count();
			$is_empty   = $cart->is_empty() || $cart_count <= 0;

			if ( ! $is_empty ) {
				if ( (float) $cart->get_subtotal() <= 0 ) {
					$cart->calculate_totals();
				}
				$subtotal_excl = max( 0.0, (float) $cart->get_subtotal() - (float) $cart->get_discount_total() );
				$subtotal_incl = max( 0.0, (float) $cart->get_subtotal() + (float) $cart->get_subtotal_tax() - (float) $cart->get_discount_total() - (float) $cart->get_discount_tax() );

				if ( method_exists( $cart, 'get_coupons' ) ) {
					foreach ( (array) $cart->get_coupons() as $coupon ) {
						if ( $coupon instanceof \WC_Coupon && $coupon->get_free_shipping() ) {
							$coupon_free = true;
							break;
						}
					}
				}
			}
		}

		$subtotal  = $include_tax ? $subtotal_incl : $subtotal_excl;
		$unlocked  = $coupon_free || ( $threshold > 0 && $subtotal >= $threshold );
		$remaining = $unlocked ? 0.0 : max( 0.0, $threshold - $subtotal );
		if ( $unlocked ) {
			$percent = 100;
		} elseif ( $threshold > 0 && $subtotal > 0 ) {
			$percent = min( 99, max( 1, (int) floor( ( $subtotal / $threshold ) * 100 ) ) );
		} else {
			$percent = 0;
		}

		return array(
			'subtotal'      => round( $subtotal, 4 ),
			'subtotal_incl' => round( $subtotal_incl, 4 ),
			'subtotal_excl' => round( $subtotal_excl, 4 ),
			'wc_threshold'  => null !== $wc_min ? round( $wc_min, 4 ) : null,
			'threshold'     => round( $threshold, 4 ),
			'remaining'     => round( $remaining, 4 ),
			'percent'       => $percent,
			'unlocked'      => $unlocked,
			'coupon_free'   => $coupon_free,
			'is_empty'      => $is_empty,
			'cart_count'    => $cart_count,
		);
	}

	/**
	 * Determine effective PHP post_max_size in bytes (0 if unlimited).
	 */
	public static function get_effective_post_max_bytes(): int {
		$raw = function_exists( 'ini_get' ) ? (string) ini_get( 'post_max_size' ) : '';
		if ( '' === $raw || ! function_exists( 'wp_convert_hr_to_bytes' ) ) {
			return (int) wp_max_upload_size();
		}
		$post_bytes = (int) wp_convert_hr_to_bytes( $raw );
		if ( $post_bytes <= 0 ) {
			return 0;
		}
		return $post_bytes;
	}

	/**
	 * Return SVG icon markup for Info Notices and Smart Coupon Badges.
	 */
	public static function get_notice_icon_svg( string $icon_key ): string {
		$icons = array(
			'percent'  => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="19" y1="5" x2="5" y2="19"></line><circle cx="6.5" cy="6.5" r="2.5"></circle><circle cx="17.5" cy="17.5" r="2.5"></circle></svg>',
			'tag'      => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>',
			'sparkles' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"></path></svg>',
			'truck'    => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>',
			'shield'   => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>',
			'gift'     => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 12 20 22 4 22 4 12"></polyline><rect x="2" y="7" width="20" height="5"></rect><line x1="12" y1="22" x2="12" y2="7"></line><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"></path><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"></path></svg>',
			'clock'    => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>',
			'info'     => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="16" x2="12" y2="12"></line><line x1="12" y1="8" x2="12.01" y2="8"></line></svg>',
		);
		if ( 'none' === $icon_key ) {
			return '';
		}
		return $icons[ $icon_key ] ?? $icons['sparkles'];
	}

	/**
	 * Render a clean, styled custom Info Notice slot.
	 *
	 * @param string               $raw_text Raw text (translated via Polylang string registry).
	 * @param array<string, mixed> $args     Optional rendering args (style, icon, class).
	 */
	public static function render_info_notice( string $raw_text, array $args = array() ): string {
		try {
			$text = trim( $raw_text );
			if ( '' === $text ) {
				return '';
			}
			$text         = Polylang_Compat::translate_ui_text( $text );
			$style        = sanitize_key( (string) ( $args['style'] ?? 'pill' ) );
			$valid_styles = array( 'pill', 'soft_card', 'soft_bar', 'glass_tag', 'bordered_accent', 'accent_banner', 'inline_minimal', 'vip_ticket' );
			if ( ! in_array( $style, $valid_styles, true ) ) {
				$style = 'pill';
			}
			$icon_key = sanitize_key( (string) ( $args['icon'] ?? 'sparkles' ) );
			$icon_svg = self::get_notice_icon_svg( $icon_key );
			$extra    = trim( (string) ( $args['class'] ?? '' ) );

			$classes = trim( 'wsp-info-notice wsp-notice-style-' . $style . ( '' !== $extra ? ' ' . $extra : '' ) );
			$out     = '<div class="' . esc_attr( $classes ) . '">';
			if ( '' !== $icon_svg ) {
				$out .= '<span class="wsp-notice-icon" aria-hidden="true">' . $icon_svg . '</span>';
			}
			$out .= '<span class="wsp-notice-text">' . wp_kses_post( $text ) . '</span>';
			$out .= '</div>';
			return $out;
		} catch ( \Throwable $e ) {
			self::record_diagnostic_error( $e, 'render_info_notice' );
			return self::can_show_admin_diagnostic() ? self::render_admin_diagnostic_box( $e, 'Info Notice' ) : '';
		}
	}

	/**
	 * Render Smart WooCommerce Coupon Discount Badge if product qualifies under WC Coupon rules.
	 *
	 * @param \WC_Product          $product     Product object.
	 * @param array<string, mixed> $settings    Widget settings.
	 * @param string               $extra_class Optional wrapper modifier class.
	 */
	public static function render_coupon_promo_badge( \WC_Product $product, array $settings = array(), string $extra_class = '' ): string {
		try {
			if ( ! class_exists( __NAMESPACE__ . '\\Product_Coupon_Promo' ) ) {
				return '';
			}
			$eval = Product_Coupon_Promo::evaluate_product_coupon( $product, $settings );
			if ( ! empty( $eval['error'] ) && $eval['error'] instanceof \Throwable ) {
				return self::can_show_admin_diagnostic() ? self::render_admin_diagnostic_box( $eval['error'], 'Coupon Promo Eligibility' ) : '';
			}
			if ( empty( $eval['eligible'] ) || '' === trim( (string) ( $eval['message'] ?? '' ) ) ) {
				return '';
			}

			$valid_styles = array( 'pill', 'soft_card', 'soft_bar', 'glass_tag', 'bordered_accent', 'vip_ticket', 'accent_banner', 'inline_minimal' );
			$style        = sanitize_key( (string) ( $settings['coupon_promo_style'] ?? ( $settings['info_notice_style'] ?? ( $settings['visual_preset'] ?? 'soft_card' ) ) ) );
			if ( ! in_array( $style, $valid_styles, true ) ) {
				$style = 'soft_card';
			}
			$icon_key  = sanitize_key( (string) ( $settings['coupon_promo_icon'] ?? 'percent' ) );
			$icon_svg  = self::get_notice_icon_svg( $icon_key );
			$show_code = 'yes' === ( $settings['coupon_promo_show_code'] ?? 'yes' ) && '' !== (string) $eval['coupon_code'];
			$auto_copy = 'yes' === ( $settings['coupon_promo_auto_copy'] ?? 'yes' );
			$classes   = trim( 'wsp-info-notice wsp-coupon-promo wsp-notice-style-' . $style . ( '' !== $extra_class ? ' ' . $extra_class : '' ) );

			$out = '<div class="' . esc_attr( $classes ) . '">';
			if ( '' !== $icon_svg ) {
				$out .= '<span class="wsp-notice-icon" aria-hidden="true">' . $icon_svg . '</span>';
			}
			$out .= '<span class="wsp-notice-text">' . esc_html( (string) $eval['message'] ) . '</span>';
			if ( $show_code ) {
				$code_val = (string) $eval['coupon_code'];
				if ( $auto_copy ) {
					$out .= sprintf(
						'<button type="button" class="wsp-coupon-chip" data-code="%1$s" title="%2$s" aria-label="%2$s"><span class="wsp-coupon-chip-code">%3$s</span><svg class="wsp-coupon-copy-ico" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path></svg></button>',
						esc_attr( $code_val ),
						/* translators: %s: coupon code */
						esc_attr( sprintf( __( 'Copy coupon code %s', 'wsp-elementor-product' ), $code_val ) ),
						esc_html( $code_val )
					);
				} else {
					$out .= sprintf(
						'<span class="wsp-coupon-chip is-static"><span class="wsp-coupon-chip-code">%s</span></span>',
						esc_html( $code_val )
					);
				}
			}
			$out .= '</div>';

			return $out;
		} catch ( \Throwable $e ) {
			self::record_diagnostic_error( $e, 'render_coupon_promo_badge' );
			return self::can_show_admin_diagnostic() ? self::render_admin_diagnostic_box( $e, 'Coupon Promo Badge' ) : '';
		}
	}

	/**
	 * Determine whether the current user is an administrator allowed to see runtime diagnostics.
	 */
	public static function can_show_admin_diagnostic(): bool {
		return function_exists( 'is_user_logged_in' ) && is_user_logged_in()
			&& function_exists( 'current_user_can' ) && current_user_can( 'manage_options' );
	}

	/**
	 * Log and store an unexpected runtime Throwable for admin inspection without crashing the storefront.
	 *
	 * @param \Throwable $e       Caught exception or PHP Error.
	 * @param string     $context Logical call site label.
	 */
	public static function record_diagnostic_error( \Throwable $e, string $context = '' ): void {
		$msg = sprintf(
			'[Veltron Commerce v%s][%s] %s (%s) in %s:%d',
			defined( 'WSP_VERSION' ) ? WSP_VERSION : '',
			$context,
			$e->getMessage(),
			get_class( $e ),
			$e->getFile(),
			$e->getLine()
		);
		@error_log( $msg ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log, WordPress.PHP.NoSilencedErrors.Discouraged

		if ( function_exists( 'set_transient' ) ) {
			set_transient(
				'wsp_last_runtime_error',
				array(
					'version' => defined( 'WSP_VERSION' ) ? WSP_VERSION : '',
					'type'    => get_class( $e ),
					'message' => $e->getMessage(),
					'file'    => $e->getFile(),
					'line'    => (int) $e->getLine(),
					'context' => $context,
					'url'     => isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '',
					'time'    => gmdate( 'Y-m-d H:i:s' ) . ' UTC',
					'trace'   => substr( $e->getTraceAsString(), 0, 1500 ),
				),
				15 * MINUTE_IN_SECONDS
			);
		}
	}

	/**
	 * Render a clean, copyable diagnostic box for logged-in administrators only.
	 *
	 * @param \Throwable $e       Caught exception or PHP Error.
	 * @param string     $context Logical call site label.
	 */
	public static function render_admin_diagnostic_box( \Throwable $e, string $context = '' ): string {
		if ( ! self::can_show_admin_diagnostic() ) {
			return '';
		}
		$details = sprintf(
			"Veltron Commerce v%s\nContext: %s\nType: %s\nMessage: %s\nFile: %s:%d\nTrace:\n%s",
			defined( 'WSP_VERSION' ) ? WSP_VERSION : '',
			$context,
			get_class( $e ),
			$e->getMessage(),
			$e->getFile(),
			$e->getLine(),
			substr( $e->getTraceAsString(), 0, 1200 )
		);

		return '<div class="wsp-admin-diag-box" style="margin:14px 0;padding:14px 16px;background:#fef2f2;border:1.5px solid #ef4444;border-radius:10px;color:#7f1d1d;font-family:system-ui,-apple-system,sans-serif;font-size:13px;line-height:1.5;direction:ltr;text-align:left;">'
			. '<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:8px;">'
			. '<strong>' . esc_html__( 'Veltron Commerce Diagnostic (Admin Only)', 'wsp-elementor-product' ) . '</strong>'
			. '<button type="button" onclick="var p=this.parentNode.nextElementSibling;if(navigator.clipboard&&p){navigator.clipboard.writeText(p.textContent);this.textContent=\'Copied!\';}" style="padding:4px 10px;border:1px solid #dc2626;border-radius:6px;background:#fff;color:#991b1b;font-size:12px;font-weight:600;cursor:pointer;">' . esc_html__( 'Copy Error', 'wsp-elementor-product' ) . '</button>'
			. '</div>'
			. '<pre style="margin:0;white-space:pre-wrap;word-break:break-word;font-size:12px;line-height:1.45;color:#991b1b;background:#fff;padding:10px;border-radius:6px;border:1px solid #fecaca;">' . esc_html( $details ) . '</pre>'
			. '</div>';
	}

	/**
	 * Handle admin dismissal of captured runtime diagnostic transient.
	 */
	public function handle_diagnostic_admin_actions(): void {
		$seen_ver = (string) get_option( 'wsp_diag_seen_version', '' );
		if ( defined( 'WSP_VERSION' ) && WSP_VERSION !== $seen_ver ) {
			delete_transient( 'wsp_last_runtime_error' );
			update_option( 'wsp_diag_seen_version', WSP_VERSION, false );
		}

		if ( ! isset( $_GET['wsp_dismiss_diag'] ) || ! self::can_show_admin_diagnostic() ) {
			return;
		}
		check_admin_referer( 'wsp_dismiss_diag_nonce' );
		delete_transient( 'wsp_last_runtime_error' );
		wp_safe_redirect( remove_query_arg( array( 'wsp_dismiss_diag', '_wpnonce' ) ) );
		exit;
	}

	/**
	 * Display last captured runtime error at top of wp-admin so admins never need FTP logs.
	 */
	public function render_diagnostic_admin_notice(): void {
		if ( ! self::can_show_admin_diagnostic() ) {
			return;
		}
		$err = get_transient( 'wsp_last_runtime_error' );
		if ( ! is_array( $err ) || empty( $err['message'] ) ) {
			return;
		}
		$dismiss_url = wp_nonce_url( add_query_arg( 'wsp_dismiss_diag', '1' ), 'wsp_dismiss_diag_nonce' );
		$details     = sprintf(
			"Veltron Commerce v%s (%s)\nTime: %s\nURL: %s\nContext: %s\nType: %s\nMessage: %s\nFile: %s:%d%s",
			(string) ( $err['version'] ?? ( defined( 'WSP_VERSION' ) ? WSP_VERSION : '' ) ),
			PHP_VERSION,
			(string) ( $err['time'] ?? '' ),
			(string) ( $err['url'] ?? '' ),
			(string) ( $err['context'] ?? '' ),
			(string) ( $err['type'] ?? '' ),
			(string) ( $err['message'] ?? '' ),
			(string) ( $err['file'] ?? '' ),
			(int) ( $err['line'] ?? 0 ),
			! empty( $err['trace'] ) ? "\nTrace:\n" . (string) $err['trace'] : ''
		);
		?>
		<div class="notice notice-error" style="padding:12px 16px;">
			<p style="margin:0 0 8px;display:flex;align-items:center;justify-content:space-between;gap:12px;">
				<strong><?php esc_html_e( 'Veltron Commerce Diagnostic (Admin Only):', 'wsp-elementor-product' ); ?></strong>
				<span>
					<button type="button" class="button button-small" onclick="var p=document.getElementById('wsp-admin-diag-pre');if(navigator.clipboard&&p){navigator.clipboard.writeText(p.textContent);this.textContent='Copied!';}"><?php esc_html_e( 'Copy Error', 'wsp-elementor-product' ); ?></button>
					<a class="button button-small" href="<?php echo esc_url( $dismiss_url ); ?>"><?php esc_html_e( 'Dismiss', 'wsp-elementor-product' ); ?></a>
				</span>
			</p>
			<pre id="wsp-admin-diag-pre" style="margin:0;white-space:pre-wrap;word-break:break-word;background:#fff;border:1px solid #e5e7eb;padding:10px;border-radius:6px;direction:ltr;text-align:left;font-size:12px;"><?php echo esc_html( $details ); ?></pre>
		</div>
		<?php
	}

	/**
	 * Convert a WooCommerce formatted price HTML snippet into clean plain text with decoded currency entities
	 * and stripped accessibility screen-reader spans (e.g. "Ursprünglicher Preis war...").
	 */
	public static function clean_price_text( string $price_html ): string {
		$stripped = (string) preg_replace( '#<span\b[^>]*class=(["\'])[^"\']*\bscreen-reader-text\b[^"\']*\1[^>]*>.*?</span>#is', '', $price_html );
		$spaced   = (string) preg_replace( '#</del>\s*<ins\b#i', '</del> <ins', $stripped );
		$decoded  = html_entity_decode( wp_strip_all_tags( $spaced ), ENT_QUOTES, 'UTF-8' );
		$clean    = str_replace( array( "\xc2\xa0", '&nbsp;' ), ' ', $decoded );
		return trim( (string) preg_replace( '/\s+/u', ' ', $clean ) );
	}

	/**
	 * One-time v7.5.4 upgrade migration: switch legacy Setup-Wizard/legacy `enforce_global = 'yes'`
	 * database flags to `'no'` (Elementor-first) and refine legacy gold-as-accent defaults so
	 * existing Elementor widgets immediately regain full Content & Style control.
	 */
	public function maybe_migrate_elementor_first_mode(): void {
		if ( 'yes' === (string) get_option( 'wsp_migrated_elementor_first_754', '' ) ) {
			return;
		}

		$option_keys = array(
			'wsp_global_product_defaults',
			'wsp_aurashop_settings',
			'wsp_luxury_cart_config',
			'wsp_luxury_showcase_config',
			'wsp_account_dashboard_config',
			'wsp_auth_studio_config',
		);

		foreach ( $option_keys as $opt_key ) {
			$val = get_option( $opt_key, null );
			if ( ! is_array( $val ) ) {
				continue;
			}
			$changed = false;
			if ( isset( $val['enforce_global'] ) && 'yes' === $val['enforce_global'] ) {
				$val['enforce_global'] = 'no';
				$changed               = true;
			}
			// Refine legacy Setup Wizard mustard-gold primary accent back to Obsidian Ink + Champagne Gold.
			if ( in_array( $opt_key, array( 'wsp_aurashop_settings', 'wsp_global_product_defaults' ), true ) ) {
				$cur_acc = isset( $val['accent_color'] ) ? strtolower( trim( (string) $val['accent_color'] ) ) : '';
				if ( in_array( $cur_acc, array( '#b8965a', '#b98f4d', '#b8923e' ), true ) ) {
					$val['accent_color'] = '#181715';
					if ( 'wsp_aurashop_settings' === $opt_key && empty( $val['gold_color'] ) ) {
						$val['gold_color'] = '#C5A059';
					}
					$changed = true;
				}
			}
			if ( $changed ) {
				update_option( $opt_key, $val, false );
			}
		}

		if ( class_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module' ) && method_exists( __NAMESPACE__ . '\\Suites\\AuraShop_Module', 'flush_settings_cache' ) ) {
			Suites\AuraShop_Module::flush_settings_cache();
		}

		update_option( 'wsp_migrated_elementor_first_754', 'yes', false );
	}
}
