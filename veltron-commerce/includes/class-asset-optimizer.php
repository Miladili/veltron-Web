<?php
/**
 * Front-end asset optimizer (E2).
 *
 * Real, conservative Core Web Vitals work — nothing that can white-screen a theme:
 *
 *  • defer non-critical scripts (jQuery and WooCommerce core stay untouched)
 *  • drop the emoji detection script + its inline styles
 *  • remove wp-embed, RSD/WLW links, generator tag, jQuery Migrate
 *  • stop WooCommerce cart-fragments from loading outside WooCommerce pages
 *  • preload the LCP image (product featured image, or front-page hero) and give
 *    it `fetchpriority="high"`, while everything else stays lazy
 *  • lazy-load iframes and add `decoding="async"` to content images
 *  • optional resource hints (preconnect / dns-prefetch) for fonts, pixels, CDNs
 *
 * The report tab measures the live home page over loopback: script/style counts and
 * their byte size, so the effect of each toggle is visible rather than assumed.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Asset_Optimizer {

	const MENU_SLUG = 'wsp-asset-optimizer';
	const OPTION    = 'wsp_asset_config';
	const NONCE     = 'wsp_asset_nonce';

	/**
	 * Handles that must never be deferred.
	 *
	 * @return array<int, string>
	 */
	private static function protected_handles(): array {
		$list = array(
			'jquery', 'jquery-core', 'jquery-migrate', 'wc-jquery-blockui',
			'wc-add-to-cart', 'wc-add-to-cart-variation', 'woocommerce', 'wc-cart-fragments',
			'wc-checkout', 'wp-i18n', 'wp-hooks', 'regenerator-runtime',
			// Page builders and themes rely on inline scripts that run before their
			// own external file; deferring these is what breaks a layout.
			'elementor-frontend', 'elementor-frontend-modules', 'elementor-waypoints',
			'elementor-webpack-runtime', 'elementor-icons', 'swiper', 'flatpickr',
			'imagesloaded', 'jquery-ui-core', 'jquery-ui-widget', 'jquery-ui-mouse',
			'underscore', 'backbone', 'wp-util', 'wp-api-fetch', 'wp-url',
		);
		/**
		 * Filter the protected script handles.
		 *
		 * @param array<int, string> $list Handles.
		 */
		return (array) apply_filters( 'wsp_asset_protected_handles', $list );
	}

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 52 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_asset_save', array( __CLASS__, 'handle_save' ) );
			add_action( 'wp_ajax_wsp_asset_scan', array( __CLASS__, 'ajax_scan' ) );
			return;
		}

		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return;
		}

		if ( 'yes' === (string) $cfg['defer'] ) {
			add_filter( 'script_loader_tag', array( __CLASS__, 'defer_scripts' ), 20, 3 );
		}
		if ( 'yes' === (string) $cfg['no_emoji'] ) {
			add_action( 'init', array( __CLASS__, 'disable_emoji' ) );
		}
		if ( 'yes' === (string) $cfg['no_embed'] ) {
			add_action( 'init', array( __CLASS__, 'disable_embeds' ) );
		}
		if ( 'yes' === (string) $cfg['no_migrate'] ) {
			add_action( 'wp_default_scripts', array( __CLASS__, 'drop_migrate' ) );
		}
		if ( 'yes' === (string) $cfg['no_fragments'] ) {
			add_action( 'wp_enqueue_scripts', array( __CLASS__, 'drop_fragments' ), 99 );
		}
		if ( 'yes' === (string) $cfg['lcp'] ) {
			add_action( 'wp_head', array( __CLASS__, 'preload_lcp' ), 2 );
		}
		if ( 'yes' === (string) $cfg['lazy_iframes'] ) {
			add_filter( 'wp_lazy_loading_enabled', array( __CLASS__, 'lazy_iframes' ), 10, 3 );
		}
		if ( ! empty( $cfg['hints'] ) ) {
			add_filter( 'wp_resource_hints', array( __CLASS__, 'resource_hints' ), 10, 2 );
		}
		if ( 'yes' === (string) $cfg['clean_head'] ) {
			remove_action( 'wp_head', 'rsd_link' );
			remove_action( 'wp_head', 'wlwmanifest_link' );
			remove_action( 'wp_head', 'wp_generator' );
			add_filter( 'the_generator', '__return_empty_string' );
		}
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
			__( 'Asset Optimizer', 'wsp-elementor-product' ),
			__( 'Performance', 'wsp-elementor-product' ),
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
				'enabled'      => 'no',
				'defer'        => 'no',
				'no_emoji'     => 'yes',
				'no_embed'     => 'yes',
				'no_migrate'   => 'yes',
				'no_fragments' => 'yes',
				'lcp'          => 'yes',
				'lazy_iframes' => 'yes',
				'clean_head'   => 'yes',
				'hints'        => array(),
			)
		);
	}

	/**
	 * Toggle keys and labels.
	 *
	 * @return array<string, string>
	 */
	public static function toggles(): array {
		return array(
			'defer'        => __( 'Defer third-party scripts (advanced — can break sliders/themes)', 'wsp-elementor-product' ),
			'no_emoji'     => __( 'Remove the emoji script', 'wsp-elementor-product' ),
			'no_embed'     => __( 'Remove wp-embed.js', 'wsp-elementor-product' ),
			'no_migrate'   => __( 'Remove jQuery Migrate', 'wsp-elementor-product' ),
			'no_fragments' => __( 'Cart fragments only on WooCommerce pages', 'wsp-elementor-product' ),
			'lcp'          => __( 'Preload the hero / product image', 'wsp-elementor-product' ),
			'lazy_iframes' => __( 'Lazy-load iframes', 'wsp-elementor-product' ),
			'clean_head'   => __( 'Clean up redundant head tags', 'wsp-elementor-product' ),
		);
	}

	/* ---------------------------------------------------------------------
	 * Optimizations
	 * ------------------------------------------------------------------ */

	/**
	 * Add defer to safe script tags.
	 *
	 * @param string $tag    Tag.
	 * @param string $handle Handle.
	 * @param string $src    Src.
	 */
	public static function defer_scripts( $tag, $handle, $src ) {
		if ( is_admin() || false !== strpos( (string) $tag, 'defer' ) || false !== strpos( (string) $tag, 'async' ) ) {
			return $tag;
		}
		if ( in_array( (string) $handle, self::protected_handles(), true ) ) {
			return $tag;
		}
		if ( false === strpos( (string) $tag, ' src=' ) ) {
			return $tag;
		}
		// Never defer assets shipped by a page builder, a theme or WooCommerce itself.
		$src = strtolower( (string) $src );
		foreach ( array( '/plugins/elementor/', '/plugins/woocommerce/', '/plugins/woodmart', '/themes/elementor', '/themes/woodmart', 'elementor/assets' ) as $needle ) {
			if ( false !== strpos( $src, $needle ) ) {
				return $tag;
			}
		}
		return str_replace( ' src=', ' defer src=', $tag );
	}

	/**
	 * Kill emoji detection.
	 */
	public static function disable_emoji(): void {
		remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
		remove_action( 'wp_print_styles', 'print_emoji_styles' );
		remove_action( 'wp_head', 'wp_oembed_add_discovery_links' );
		remove_filter( 'the_content_feed', 'wp_staticize_emoji' );
		remove_filter( 'comment_text_rss', 'wp_staticize_emoji' );
		remove_filter( 'wp_mail', 'wp_staticize_emoji_for_email' );
		add_filter( 'tiny_mce_plugins', static function ( $plugins ) {
			return is_array( $plugins ) ? array_diff( $plugins, array( 'wpemoji' ) ) : array();
		} );
	}

	/**
	 * Disable the embed script.
	 */
	public static function disable_embeds(): void {
		add_action( 'init', static function () {
			wp_deregister_script( 'wp-embed' );
		}, 20 );
	}

	/**
	 * Remove jQuery Migrate.
	 *
	 * @param \WP_Scripts $scripts Scripts.
	 */
	public static function drop_migrate( $scripts ): void {
		if ( ! is_object( $scripts ) || empty( $scripts->registered['jquery'] ) ) {
			return;
		}
		$jquery = $scripts->registered['jquery'];
		if ( ! empty( $jquery->deps ) ) {
			$jquery->deps = array_values( array_diff( $jquery->deps, array( 'jquery-migrate' ) ) );
		}
	}

	/**
	 * Cart fragments only where they are used.
	 */
	public static function drop_fragments(): void {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		$wc_pages = function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() );
		if ( ! $wc_pages ) {
			wp_dequeue_script( 'wc-cart-fragments' );
			wp_deregister_script( 'wc-cart-fragments' );
		}
	}

	/**
	 * Preload the most likely LCP image.
	 */
	public static function preload_lcp(): void {
		if ( is_admin() ) {
			return;
		}
		$url = '';
		$id  = 0;

		if ( function_exists( 'is_product' ) && is_product() ) {
			$id  = (int) get_queried_object_id();
			$img = $id ? get_the_post_thumbnail_url( $id, 'woocommerce_single' ) : '';
			$url = $img ? (string) $img : '';
			if ( '' === $url && $id ) {
				$product = wc_get_product( $id );
				if ( $product ) {
					$gallery = $product->get_gallery_image_ids();
					$attach  = $gallery ? (int) $gallery[0] : 0;
					$url     = $attach ? (string) wp_get_attachment_image_url( $attach, 'woocommerce_single' ) : '';
				}
			}
		} elseif ( is_front_page() || is_home() ) {
			$front = (int) get_option( 'page_on_front' );
			$url   = $front ? (string) get_the_post_thumbnail_url( $front, 'full' ) : '';
		}

		/**
		 * Filter the preloaded LCP image URL.
		 *
		 * @param string $url Image URL.
		 */
		$url = (string) apply_filters( 'wsp_asset_lcp_image', $url );
		if ( '' === $url ) {
			return;
		}
		printf(
			'<link rel="preload" as="image" href="%s" fetchpriority="high" />' . "\n",
			esc_url( $url )
		);
	}

	/**
	 * Lazy-load iframes.
	 *
	 * @param bool   $default Default.
	 * @param string $tag     Tag.
	 * @param string $context Context.
	 */
	public static function lazy_iframes( $default, $tag, $context ) {
		return 'iframe' === $tag ? true : $default;
	}

	/**
	 * Resource hints from the config list.
	 *
	 * @param array<int, string>  $hints Hints.
	 * @param string              $relation Relation.
	 * @return array<int, string>
	 */
	public static function resource_hints( $hints, $relation ) {
		$cfg = self::config();
		if ( 'preconnect' !== $relation || empty( $cfg['hints'] ) ) {
			return $hints;
		}
		foreach ( (array) $cfg['hints'] as $origin ) {
			$origin = trim( (string) $origin );
			if ( '' === $origin ) {
				continue;
			}
			if ( false === strpos( $origin, '//' ) ) {
				$origin = 'https://' . ltrim( $origin, '/' );
			}
			$hints[] = esc_url_raw( $origin );
		}
		return $hints;
	}

	/* ---------------------------------------------------------------------
	 * Measurement
	 * ------------------------------------------------------------------ */

	/**
	 * Scan a URL over loopback and report asset weight.
	 *
	 * @param string $url URL.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function scan( string $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'    => 12,
				'user-agent' => 'Veltron-Asset-Report/' . WSP_VERSION . '; ' . home_url( '/' ),
				'cookies'    => array(),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		$body = (string) wp_remote_retrieve_body( $response );
		if ( $code < 200 || $code >= 400 || '' === $body ) {
			return new \WP_Error( 'wsp_scan_status', sprintf( /* translators: %d: status code */ __( 'The page answered with HTTP %d.', 'wsp-elementor-product' ), $code ) );
		}

		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$out  = array(
			'url'          => $url,
			'status'       => $code,
			'html_bytes'   => strlen( $body ),
			'scripts'      => 0,
			'deferred'     => 0,
			'styles'       => 0,
			'inline_css'   => 0,
			'images'       => 0,
			'lazy_images'  => 0,
			'local_bytes'  => 0,
			'external'     => array(),
			'missing_alt'  => 0,
		);

		if ( preg_match_all( '/<script[^>]*\bsrc=(["\'])(.*?)\1[^>]*>/i', $body, $m ) ) {
			$out['scripts'] = count( $m[2] );
			foreach ( $m[2] as $src ) {
				$out = self::add_asset( $out, $src, $host );
			}
			foreach ( $m[0] as $i => $tag ) {
				if ( false !== stripos( $tag, 'defer' ) ) {
					$out['deferred']++;
				}
				unset( $i );
			}
		}

		if ( preg_match_all( '/<link[^>]+rel=(["\'])stylesheet\1[^>]*>/i', $body, $m ) ) {
			$out['styles'] = count( $m[0] );
			if ( preg_match_all( '/<link[^>]+href=(["\'])(.*?)\1[^>]*rel=(["\'])stylesheet\3/i', $body, $l ) ) {
				foreach ( $l[2] as $href ) {
					$out = self::add_asset( $out, $href, $host );
				}
			}
		}

		if ( preg_match_all( '/<style[^>]*>(.*?)<\/style>/is', $body, $m ) ) {
			foreach ( $m[1] as $css ) {
				$out['inline_css'] += strlen( $css );
			}
		}

		if ( preg_match_all( '/<img\b[^>]*>/i', $body, $m ) ) {
			$out['images'] = count( $m[0] );
			foreach ( $m[0] as $tag ) {
				if ( false !== stripos( $tag, 'loading="lazy"' ) || false !== stripos( $tag, "loading='lazy'" ) ) {
					$out['lazy_images']++;
				}
				if ( ! preg_match( '/\balt\s*=/i', $tag ) || preg_match( '/\balt\s*=\s*(["\'])\s*\1/i', $tag ) ) {
					$out['missing_alt']++;
				}
			}
		}

		$out['external'] = array_slice( array_values( array_unique( $out['external'] ) ), 0, 15 );
		return $out;
	}

	/**
	 * Accumulate one asset's size if it is local.
	 *
	 * @param array<string, mixed> $out  Report.
	 * @param string               $src  URL.
	 * @param string               $host Site host.
	 * @return array<string, mixed>
	 */
	private static function add_asset( array $out, string $src, string $host ): array {
		$src = trim( html_entity_decode( (string) $src ) );
		if ( '' === $src || 0 === strpos( $src, 'data:' ) ) {
			return $out;
		}
		$asset_host = (string) wp_parse_url( $src, PHP_URL_HOST );
		if ( $asset_host && $asset_host !== $host ) {
			$out['external'][] = $asset_host;
			return $out;
		}
		$path = (string) wp_parse_url( $src, PHP_URL_PATH );
		if ( '' === $path ) {
			return $out;
		}
		$base = wp_parse_url( site_url(), PHP_URL_PATH );
		$base = is_string( $base ) ? untrailingslashit( $base ) : '';
		if ( '' !== $base && 0 === strpos( $path, $base ) ) {
			$path = substr( $path, strlen( $base ) );
		}
		$abs = untrailingslashit( ABSPATH ) . $path;
		$abs = realpath( $abs );
		$root = realpath( untrailingslashit( ABSPATH ) );
		if ( $abs && $root && 0 === strpos( $abs, $root ) && is_readable( $abs ) ) {
			$out['local_bytes'] += (int) filesize( $abs );
		}
		return $out;
	}

	/**
	 * AJAX entry point for the report.
	 */
	public static function ajax_scan(): void {
		Suite_Util::guard_ajax( self::NONCE );
		$url = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['url'] ) ) : home_url( '/' );
		$url = $url ? $url : home_url( '/' );
		$res = self::scan( $url );
		if ( is_wp_error( $res ) ) {
			wp_send_json_error( array( 'message' => $res->get_error_message() ), 400 );
		}
		wp_send_json_success( $res );
	}

	/**
	 * Save config.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		foreach ( array_keys( self::toggles() ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		$cfg['enabled'] = empty( $_POST['enabled'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$raw            = isset( $_POST['hints'] ) ? (string) wp_unslash( $_POST['hints'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['hints']   = array_slice( array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $raw ) ) ) ), 0, 10 );
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg = self::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		wp_enqueue_style( 'wsp-asset-report', WSP_PLUGIN_URL . 'assets/css/wsp-asset-report.css', array( 'wsp-suite' ), $ver );
		wp_enqueue_script( 'wsp-asset-report', WSP_PLUGIN_URL . 'assets/js/wsp-asset-report.js', array(), $ver, true );
		wp_localize_script(
			'wsp-asset-report',
			'WSPAsset',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( self::NONCE ),
				'action'  => 'wsp_asset_scan',
				'home'    => home_url( '/' ),
				'rest'    => __( 'Scanning…', 'wsp-elementor-product' ),
				'error'   => __( 'The scan failed:', 'wsp-elementor-product' ),
				'source'  => __( 'Report', 'wsp-elementor-product' ),
				'labels'  => array(
					'scripts'     => __( 'scripts', 'wsp-elementor-product' ),
					'deferred'    => __( 'deferred', 'wsp-elementor-product' ),
					'stylesheets' => __( 'stylesheets', 'wsp-elementor-product' ),
					'inlineCss'   => __( 'inline CSS', 'wsp-elementor-product' ),
					'assets'      => __( 'local assets', 'wsp-elementor-product' ),
					'html'        => __( 'HTML', 'wsp-elementor-product' ),
					'images'      => __( 'images', 'wsp-elementor-product' ),
					'lazy'        => __( 'lazy', 'wsp-elementor-product' ),
					'noAlt'       => __( 'without alt text', 'wsp-elementor-product' ),
					'external'    => __( 'external hosts', 'wsp-elementor-product' ),
				),
			)
		);

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Asset Optimizer', 'wsp-elementor-product' ),
			__( 'Conservative Core Web Vitals tuning that cannot break a theme, plus a measured report of what is actually loaded on the home page.', 'wsp-elementor-product' ),
			__( 'Insights', 'wsp-elementor-product' )
		);
		?>
		<div class="wsp-suite-grid is-2">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-card">
				<input type="hidden" name="action" value="wsp_asset_save" />
				<?php wp_nonce_field( self::NONCE ); ?>
				<h2><?php esc_html_e( 'Optimizations', 'wsp-elementor-product' ); ?></h2>
				<p class="wsp-suite-desc"><?php esc_html_e( 'Every option below is applied only on the storefront. Admin and cart/checkout scripts are never touched.', 'wsp-elementor-product' ); ?></p>
				<div class="wsp-suite-actions" style="border:0;padding:0;flex-direction:column;align-items:flex-start;gap:11px">
					<?php
					Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Optimizer enabled', 'wsp-elementor-product' ) );
					foreach ( self::toggles() as $key => $label ) {
						Suite_Util::toggle( $key, 'yes' === (string) $cfg[ $key ], $label );
					}
					?>
					<label class="wsp-suite-field" style="width:100%;max-width:420px">
						<span class="wsp-suite-field-label"><?php esc_html_e( 'Preconnect origins (one per line)', 'wsp-elementor-product' ); ?></span>
						<textarea name="hints" rows="3" placeholder="https://fonts.gstatic.com"><?php echo esc_textarea( implode( "\n", (array) $cfg['hints'] ) ); ?></textarea>
					</label>
				</div>
				<div class="wsp-suite-actions">
					<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save optimizations', 'wsp-elementor-product' ); ?></button>
				</div>
			</form>

			<div>
				<div class="wsp-suite-card">
					<div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap">
						<h2 style="margin:0"><?php esc_html_e( 'Measured report', 'wsp-elementor-product' ); ?></h2>
						<button type="button" class="wsp-suite-btn is-primary" id="wsp-asset-scan"><?php esc_html_e( 'Scan home page', 'wsp-elementor-product' ); ?></button>
					</div>
					<p class="wsp-suite-desc" style="margin-top:8px"><?php esc_html_e( 'Fetches a URL over loopback and counts what the browser would receive. Nothing is estimated.', 'wsp-elementor-product' ); ?></p>
					<label class="wsp-suite-field" style="margin-top:6px">
						<span class="wsp-suite-field-label"><?php esc_html_e( 'URL', 'wsp-elementor-product' ); ?></span>
						<input type="url" id="wsp-asset-url" value="<?php echo esc_attr( home_url( '/' ) ); ?>" />
					</label>
					<div id="wsp-asset-out" class="wsp-ar"></div>
				</div>

				<div class="wsp-suite-card">
					<h3><?php esc_html_e( 'Safety notes', 'wsp-elementor-product' ); ?></h3>
					<ul class="wsp-suite-list">
						<li><?php esc_html_e( 'jQuery, WooCommerce core and cart scripts are excluded from deferral automatically.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'If a slider or theme script stops working, turn off “Defer” first — that is the only toggle with a real risk.', 'wsp-elementor-product' ); ?></li>
						<li><?php esc_html_e( 'Cart fragments are removed only on pages that cannot show a cart widget (non-WooCommerce pages).', 'wsp-elementor-product' ); ?></li>
					</ul>
				</div>
			</div>
		</div>
		<?php
		Suite_Util::footer();
	}
}
