<?php
/**
 * Header & announcement builder (C1).
 *
 * Works with any theme instead of replacing it:
 *
 *  • Rotating announcement bar above the header (wp_body_open), dismissible for
 *    N days, with per-message links and optional countdown text.
 *  • Sticky header: adds a class on `wp_body_open` and a scroll observer that
 *    toggles `wsp-hb-stuck` — themes style `.site-header` however they like; we
 *    also ship sensible defaults as a safety net.
 *  • Slim mobile utility bar (search · account · cart with live count).
 *  • Optional transparent header on the home page that turns solid on scroll.
 *
 * Everything is CSS-variable driven so it inherits the site palette, with the
 * gold/ink defaults as a fallback.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Header_Builder {

	const MENU_SLUG = 'wsp-header-builder';
	const OPTION    = 'wsp_header_config';
	const NONCE     = 'wsp_header_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 39 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_header_save', array( __CLASS__, 'handle_save' ) );
			return;
		}
		add_action( 'wp_body_open', array( __CLASS__, 'render_bar' ), 2 );
		add_action( 'wp_body_open', array( __CLASS__, 'render_header' ), 4 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ), 40 );
		add_filter( 'body_class', array( __CLASS__, 'body_class' ) );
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
			__( 'Header Builder', 'wsp-elementor-product' ),
			__( 'Header Builder', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Config with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function config(): array {
		$defaults = array(
			'bar_enabled'   => 'no',
			'bar_messages'  => __( "Complimentary shipping on orders over 150 €\nHand-finished in small batches — ships within 48 h", 'wsp-elementor-product' ),
			'bar_speed'     => 6,
			'bar_bg'        => '#1f1d1b',
			'bar_fg'        => '#f4e9d6',
			'bar_link'      => '',
			'bar_dismiss'   => 7,
			'sticky'        => 'no',
			'transparent'   => 'no',
			'sticky_bg'     => '#fffdf9',
			'sticky_fg'     => '#1f1d1b',
			'blur'          => 'yes',
			'shadow'        => 'yes',
			'mobile_bar'    => 'no',
			'show_cart'     => 'yes',
			'show_account'  => 'yes',
			'show_search'   => 'yes',
			// The header itself. Off by default: a theme already renders one,
			// and stacking a second header above it is the fastest way to make
			// a site look broken. Owners switch it on deliberately.
			'header'         => 'no',
			'header_layout'  => 'classic',
			'logo_id'        => 0,
			'header_menu'    => 0,
			'mega_cats'      => 6,
			'mega_images'    => 'yes',
			'header_bestsellers' => 'yes',
			'header_lang'    => 'yes',
			'header_wishlist' => 'yes',
			'header_compare' => 'no',
			'header_phone'   => '',
			'header_note'    => '',
		);
		return Suite_Util::options( self::OPTION, $defaults );
	}

	/**
	 * Parsed announcement messages.
	 *
	 * @param array<string, mixed> $cfg Config.
	 * @return array<int, string>
	 */
	public static function messages( array $cfg ): array {
		$lines = preg_split( '/\r\n|\r|\n/', (string) $cfg['bar_messages'] );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( wp_strip_all_tags( (string) $line ) );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return array_slice( $out, 0, 5 );
	}

	/**
	 * Save settings.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		$cfg['bar_messages'] = Suite_Util::post_textarea( 'bar_messages' );
		$cfg['bar_link']     = esc_url_raw( Suite_Util::post_string( 'bar_link' ) );
		$cfg['bar_bg']       = sanitize_hex_color( Suite_Util::post_string( 'bar_bg', '#1f1d1b' ) ) ?: '#1f1d1b';
		$cfg['bar_fg']       = sanitize_hex_color( Suite_Util::post_string( 'bar_fg', '#f4e9d6' ) ) ?: '#f4e9d6';
		$cfg['sticky_bg']    = sanitize_hex_color( Suite_Util::post_string( 'sticky_bg', '#fffdf9' ) ) ?: '#fffdf9';
		$cfg['sticky_fg']    = sanitize_hex_color( Suite_Util::post_string( 'sticky_fg', '#1f1d1b' ) ) ?: '#1f1d1b';
		$cfg['bar_speed']    = max( 3, min( 20, Suite_Util::post_int( 'bar_speed', 6 ) ) );
		$cfg['bar_dismiss']  = max( 0, min( 90, Suite_Util::post_int( 'bar_dismiss', 7 ) ) );

		foreach ( array( 'bar_enabled', 'sticky', 'transparent', 'blur', 'shadow', 'mobile_bar', 'show_cart', 'show_account', 'show_search', 'header', 'mega_images', 'header_bestsellers', 'header_lang', 'header_wishlist' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}

		// Store header fields.
		$cfg['header_layout'] = Suite_Util::post_string( 'header_layout', 'classic' );
		if ( ! in_array( $cfg['header_layout'], array( 'classic', 'centered', 'split' ), true ) ) {
			$cfg['header_layout'] = 'classic';
		}
		$cfg['header_menu'] = Suite_Util::post_int( 'header_menu', 0 );
		$cfg['logo_id']     = Suite_Util::post_int( 'logo_id', 0 );
		$cfg['mega_cats']   = max( 2, min( 12, Suite_Util::post_int( 'mega_cats', 6 ) ) );
		$cfg['header_note'] = Suite_Util::post_string( 'header_note' );
		$cfg['header_phone'] = Suite_Util::post_string( 'header_phone' );
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::purge_caches( 'Veltron header updated' );
		Suite_Util::redirect( self::MENU_SLUG );
	}

	/**
	 * Front-end assets.
	 */
	public static function enqueue(): void {
		$cfg = self::config();
		if ( 'yes' !== $cfg['bar_enabled'] && 'yes' !== $cfg['sticky'] && 'yes' !== $cfg['mobile_bar'] ) {
			return;
		}
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-header-builder', WSP_PLUGIN_URL . 'assets/css/wsp-header-builder.css', array(), $ver );
		wp_enqueue_script( 'wsp-header-builder', WSP_PLUGIN_URL . 'assets/js/wsp-header-builder.js', array(), $ver, true );

		// Sticky colours + frosted-glass / shadow flags as CSS variables.
		$css = sprintf(
			':root{--wsp-hb-sticky-bg:%1$s;--wsp-hb-sticky-fg:%2$s;}',
			(string) $cfg['sticky_bg'],
			(string) $cfg['sticky_fg']
		);
		if ( 'yes' === $cfg['blur'] ) {
			$css .= '.wsp-hb-sticky .wsp-hb-stuck{-webkit-backdrop-filter:blur(16px);backdrop-filter:blur(16px);}';
		}
		if ( 'yes' === $cfg['shadow'] ) {
			$css .= '.wsp-hb-sticky .wsp-hb-stuck{box-shadow:0 14px 34px -26px rgba(31,29,27,.55);}';
		}
		wp_add_inline_style( 'wsp-header-builder', $css );

		$cart = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
		wp_localize_script(
			'wsp-header-builder',
			'WSPHeader',
			array(
				'sticky'       => 'yes' === $cfg['sticky'],
				'transparent'  => 'yes' === $cfg['transparent'] && ( is_front_page() || is_page_template( 'elementor_header_footer' ) ),
				'speed'        => (int) $cfg['bar_speed'] * 1000,
				'cartUrl'      => function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '',
				'accountUrl'   => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url(),
				'cartCount'    => (int) $cart,
				'hideDays'     => (int) $cfg['bar_dismiss'],
				'rtl'          => is_rtl(),
				'i18n'         => array(
					'cart'    => __( 'Cart', 'wsp-elementor-product' ),
					'account' => __( 'My account', 'wsp-elementor-product' ),
					'search'  => __( 'Search', 'wsp-elementor-product' ),
					'close'   => __( 'Close', 'wsp-elementor-product' ),
				),
			)
		);
	}

	/**
	 * Body classes the CSS keys off.
	 *
	 * @param array<int, string> $classes Classes.
	 * @return array<int, string>
	 */
	public static function body_class( $classes ) {
		$cfg = self::config();
		if ( 'yes' === $cfg['sticky'] ) {
			$classes[] = 'wsp-hb-sticky';
		}
		if ( 'yes' === $cfg['mobile_bar'] ) {
			$classes[] = 'wsp-hb-mobile';
		}
		if ( 'yes' === $cfg['bar_enabled'] ) {
			$classes[] = 'wsp-hb-bar';
		}
		if ( 'yes' === $cfg['bar_enabled'] && self::is_dismissed() ) {
			$classes[] = 'wsp-hb-bar-dismissed';
		}
		return $classes;
	}

	/**
	 * Has this visitor dismissed the bar inside the window?
	 */
	private static function is_dismissed(): bool {
		$cfg = self::config();
		$ttl = (int) $cfg['bar_dismiss'];
		if ( $ttl <= 0 || empty( $_COOKIE['wsp_hb_hide'] ) ) {
			return false;
		}
		return (int) $_COOKIE['wsp_hb_hide'] + $ttl * DAY_IN_SECONDS > time();
	}

	/**
	 * Print the announcement bar + mobile utility bar.
	 */
	public static function render_bar(): void {
		$cfg = self::config();
		if ( 'yes' === $cfg['bar_enabled'] && ! self::is_dismissed() ) {
			$messages = self::messages( $cfg );
			if ( ! empty( $messages ) ) {
				$link = (string) $cfg['bar_link'];
				?>
				<div class="wsp-hb-bar" id="wsp-hb-bar"
					style="--wsp-hb-bar-bg:<?php echo esc_attr( (string) $cfg['bar_bg'] ); ?>;--wsp-hb-bar-fg:<?php echo esc_attr( (string) $cfg['bar_fg'] ); ?>"
					role="region" aria-label="<?php esc_attr_e( 'Store announcement', 'wsp-elementor-product' ); ?>">
					<div class="wsp-hb-bar-track">
						<?php foreach ( $messages as $index => $message ) : ?>
							<?php if ( '' !== $link ) : ?>
								<a class="wsp-hb-msg<?php echo 0 === $index ? ' is-on' : ''; ?>" href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $message ); ?></a>
							<?php else : ?>
								<span class="wsp-hb-msg<?php echo 0 === $index ? ' is-on' : ''; ?>"><?php echo esc_html( $message ); ?></span>
							<?php endif; ?>
						<?php endforeach; ?>
					</div>
					<button type="button" class="wsp-hb-dismiss" aria-label="<?php esc_attr_e( 'Dismiss announcement', 'wsp-elementor-product' ); ?>">×</button>
				</div>
				<?php
			}
		}

		if ( 'yes' === $cfg['mobile_bar'] ) {
			$cart  = function_exists( 'WC' ) && WC()->cart ? WC()->cart->get_cart_contents_count() : 0;
			?>
			<nav class="wsp-hb-util" aria-label="<?php esc_attr_e( 'Quick store navigation', 'wsp-elementor-product' ); ?>">
				<?php if ( 'yes' === $cfg['show_search'] ) : ?>
					<a class="wsp-hb-util-item" href="#wsp-hb-search" data-wsp-hb-search>
						<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"></circle><path d="M16.5 16.5 21 21"></path></svg>
						<span><?php esc_html_e( 'Search', 'wsp-elementor-product' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( 'yes' === $cfg['show_account'] ) : ?>
					<a class="wsp-hb-util-item" href="<?php echo esc_url( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url() ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8" r="3.6"></circle><path d="M4.5 20c1.3-3.6 4-5.4 7.5-5.4s6.2 1.8 7.5 5.4"></path></svg>
						<span><?php esc_html_e( 'Account', 'wsp-elementor-product' ); ?></span>
					</a>
				<?php endif; ?>
				<?php if ( 'yes' === $cfg['show_cart'] ) : ?>
					<a class="wsp-hb-util-item" href="<?php echo esc_url( function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' ) ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7h14l-1.2 12H6.2L5 7Z"></path><path d="M9 7a3 3 0 0 1 6 0"></path></svg>
						<span><?php esc_html_e( 'Cart', 'wsp-elementor-product' ); ?></span>
						<?php if ( $cart > 0 ) : ?>
							<b class="wsp-hb-count"><?php echo (int) $cart; ?></b>
						<?php endif; ?>
					</a>
				<?php endif; ?>
			</nav>
			<?php
		}
	}

	/**
	 * The store header.
	 *
	 * WoodMart parity was the ask, so this covers the pieces a shop actually
	 * swaps a theme header for: a logo slot, the primary menu with a real mega
	 * panel (category thumbnails, live bestsellers, promo note), search, account,
	 * wishlist, cart with a live count, a Polylang/ WPML language switcher, and
	 * an optional contact strip. It is a complete header, not a class added to
	 * somebody else's markup.
	 *
	 * Off by default — see config(). Rendering it above a theme that already
	 * draws a header would be worse than not having it.
	 *
	 * @return void
	 */
	public static function render_header(): void {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['header'] ) {
			return;
		}
		if ( is_admin() || is_feed() || wp_doing_ajax() || is_embed() ) {
			return;
		}

		$layout  = in_array( (string) $cfg['header_layout'], array( 'classic', 'centered', 'split' ), true ) ? (string) $cfg['header_layout'] : 'classic';
		$menu_id = (int) $cfg['header_menu'];
		$cart    = function_exists( 'WC' ) && WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0;
		$total   = function_exists( 'WC' ) && WC()->cart ? (float) WC()->cart->get_cart_contents_total() : 0.0;
		$logo    = (int) $cfg['logo_id'] > 0 ? wp_get_attachment_image( (int) $cfg['logo_id'], 'full', false, array( 'class' => 'wsp-hdr-logo-img', 'alt' => get_bloginfo( 'name' ) ) ) : '';
		$name    = get_bloginfo( 'name' );
		$account = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'myaccount' ) : wp_login_url();
		$carturl = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : home_url( '/' );
		$wish    = get_option( 'wsp_wishlist_page', 0 );
		$wishurl = $wish ? (string) get_permalink( (int) $wish ) : '';
		?>
		<header class="wsp-hdr wsp-hdr--<?php echo esc_attr( $layout ); ?>" role="banner">
			<?php if ( '' !== (string) $cfg['header_note'] ) : ?>
				<div class="wsp-hdr-note"><?php echo esc_html( (string) $cfg['header_note'] ); ?></div>
			<?php endif; ?>

			<div class="wsp-hdr-main">
				<?php if ( 'split' === $layout ) : ?>
					<nav class="wsp-hdr-nav" aria-label="<?php esc_attr_e( 'Primary', 'wsp-elementor-product' ); ?>">
						<?php self::render_menu( $menu_id, $cfg ); ?>
					</nav>
				<?php endif; ?>

				<a class="wsp-hdr-brand" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="<?php echo esc_attr( $name ); ?>">
					<?php
					if ( '' !== $logo ) {
						echo $logo; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_get_attachment_image() is safe.
					} else {
						echo '<span class="wsp-hdr-name">' . esc_html( $name ) . '</span>';
					}
					?>
					<?php if ( get_bloginfo( 'description' ) && 'centered' !== $layout ) : ?>
						<span class="wsp-hdr-tagline"><?php echo esc_html( get_bloginfo( 'description' ) ); ?></span>
					<?php endif; ?>
				</a>

				<?php if ( 'split' !== $layout ) : ?>
					<nav class="wsp-hdr-nav" aria-label="<?php esc_attr_e( 'Primary', 'wsp-elementor-product' ); ?>">
						<?php self::render_menu( $menu_id, $cfg ); ?>
					</nav>
				<?php endif; ?>

				<div class="wsp-hdr-tools">
					<?php if ( 'yes' === (string) $cfg['show_search'] ) : ?>
						<div class="wsp-hdr-search" data-wsp-hdr-search>
							<button type="button" class="wsp-hdr-icon" aria-label="<?php esc_attr_e( 'Search', 'wsp-elementor-product' ); ?>" aria-expanded="false">
								<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6.6"></circle><path d="M16 16l4.5 4.5"></path></svg>
							</button>
							<form class="wsp-hdr-search-form" role="search" method="get" action="<?php echo esc_url( home_url( '/' ) ); ?>">
								<input type="search" name="s" placeholder="<?php esc_attr_e( 'Search products…', 'wsp-elementor-product' ); ?>" autocomplete="off" />
								<?php if ( function_exists( 'wc_get_product' ) ) : ?>
									<input type="hidden" name="post_type" value="product" />
								<?php endif; ?>
							</form>
						</div>
					<?php endif; ?>

					<?php if ( 'yes' === (string) $cfg['header_lang'] && self::language_switcher() ) : ?>
						<div class="wsp-hdr-lang"><?php echo self::language_switcher(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></div>
					<?php endif; ?>

					<?php if ( 'yes' === (string) $cfg['show_account'] ) : ?>
						<a class="wsp-hdr-icon" href="<?php echo esc_url( $account ); ?>" aria-label="<?php esc_attr_e( 'Account', 'wsp-elementor-product' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="8.4" r="3.5"></circle><path d="M4.8 20c1.2-3.5 3.9-5.2 7.2-5.2s6 1.7 7.2 5.2"></path></svg>
						</a>
					<?php endif; ?>

					<?php if ( 'yes' === (string) $cfg['header_wishlist'] && '' !== $wishurl ) : ?>
						<a class="wsp-hdr-icon" href="<?php echo esc_url( $wishurl ); ?>" aria-label="<?php esc_attr_e( 'Wishlist', 'wsp-elementor-product' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-9.2A4.1 4.1 0 0 1 12 8a4.1 4.1 0 0 1 7 2.8C19 15.6 12 20 12 20Z"></path></svg>
						</a>
					<?php endif; ?>

					<?php if ( 'yes' === (string) $cfg['show_cart'] ) : ?>
						<a class="wsp-hdr-cart" href="<?php echo esc_url( $carturl ); ?>" aria-label="<?php esc_attr_e( 'Cart', 'wsp-elementor-product' ); ?>">
							<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5.2 7.5h13.6l-1.2 11.4H6.4L5.2 7.5Z"></path><path d="M9.2 7.5a2.8 2.8 0 0 1 5.6 0"></path></svg>
							<?php if ( $cart > 0 ) : ?>
								<b class="wsp-hdr-cart-count"><?php echo (int) $cart; ?></b>
							<?php endif; ?>
							<?php if ( $total > 0 && function_exists( 'wc_price' ) ) : ?>
								<span class="wsp-hdr-cart-total"><?php echo wp_kses_post( wc_price( $total ) ); ?></span>
							<?php endif; ?>
						</a>
					<?php endif; ?>

					<button type="button" class="wsp-hdr-burger" aria-label="<?php esc_attr_e( 'Menu', 'wsp-elementor-product' ); ?>" aria-expanded="false" data-wsp-hdr-burger>
						<span></span><span></span><span></span>
					</button>
				</div>
			</div>

			<?php if ( '' !== (string) $cfg['header_phone'] ) : ?>
				<div class="wsp-hdr-contact">
					<a href="tel:<?php echo esc_attr( preg_replace( '/[^0-9+]/', '', (string) $cfg['header_phone'] ) ); ?>">
						<?php echo esc_html( (string) $cfg['header_phone'] ); ?>
					</a>
				</div>
			<?php endif; ?>
		</header>
		<?php
	}

	/**
	 * Primary menu, optionally with a mega panel attached to top-level product
	 * categories.
	 *
	 * @param int                  $menu_id Menu term ID (0 = theme location fallback).
	 * @param array<string, mixed> $cfg     Config.
	 * @return void
	 */
	public static function render_menu( int $menu_id, array $cfg ): void {
		$args = array(
			'container'      => false,
			'menu_class'     => 'wsp-hdr-menu',
			'depth'          => 2,
			'fallback_cb'    => false,
			'theme_location' => 'primary',
		);
		if ( $menu_id > 0 ) {
			$args['menu'] = $menu_id;
		}
		if ( ! has_nav_menu( 'primary' ) && 0 === $menu_id ) {
			// No menu assigned anywhere: show categories so the header is not empty.
			$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => true, 'parent' => 0, 'number' => (int) $cfg['mega_cats'] ) );
			if ( is_array( $cats ) && ! empty( $cats ) ) {
				echo '<ul class="wsp-hdr-menu">';
				foreach ( $cats as $cat ) {
					$link = get_term_link( $cat );
					if ( is_wp_error( $link ) ) {
						continue;
					}
					echo '<li class="wsp-hdr-menu-item has-mega">';
					echo '<a href="' . esc_url( $link ) . '">' . esc_html( $cat->name ) . '</a>';
					echo self::mega_panel( $cat, $cfg ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					echo '</li>';
				}
				echo '</ul>';
				return;
			}
		}
		wp_nav_menu( $args );
	}

	/**
	 * Mega panel for one category: children, thumbnails and bestsellers.
	 *
	 * @param \WP_Term             $cat Category.
	 * @param array<string, mixed> $cfg Config.
	 * @return string
	 */
	public static function mega_panel( $cat, array $cfg ): string {
		if ( ! $cat instanceof \WP_Term ) {
			return '';
		}
		$children = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => true,
				'parent'     => (int) $cat->term_id,
				'number'     => 8,
			)
		);

		$html  = '<div class="wsp-hdr-mega">';
		$html .= '<div class="wsp-hdr-mega-cols">';

		if ( is_array( $children ) && ! empty( $children ) ) {
			$html .= '<ul class="wsp-hdr-mega-list">';
			foreach ( $children as $child ) {
				$link = get_term_link( $child );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$thumb = '';
				if ( 'yes' === (string) $cfg['mega_images'] ) {
					$tid = (int) get_term_meta( $child->term_id, 'thumbnail_id', true );
					if ( $tid > 0 ) {
						$thumb = (string) wp_get_attachment_image_url( $tid, 'thumbnail' );
					}
				}
				$html .= '<li>';
				$html .= '<a href="' . esc_url( $link ) . '">';
				if ( '' !== $thumb ) {
					$html .= '<img src="' . esc_url( $thumb ) . '" alt="" loading="lazy" width="34" height="34" />';
				}
				$html .= '<span>' . esc_html( $child->name ) . '</span>';
				$html .= '<em>' . (int) $child->count . '</em>';
				$html .= '</a></li>';
			}
			$html .= '</ul>';
		}

		if ( 'yes' === (string) $cfg['header_bestsellers'] && function_exists( 'wc_get_products' ) ) {
			$best = wc_get_products(
				array(
					'status'     => 'publish',
					'limit'      => 3,
					'category'   => array( $cat->slug ),
					'orderby'    => 'meta_value_num',
					'meta_key'   => 'total_sales', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'order'      => 'DESC',
					'return'     => 'objects',
				)
			);
			if ( ! empty( $best ) ) {
				$html .= '<div class="wsp-hdr-mega-best"><span class="wsp-hdr-mega-label">' . esc_html__( 'Bestsellers', 'wsp-elementor-product' ) . '</span>';
				foreach ( $best as $product ) {
					if ( ! $product instanceof \WC_Product ) {
						continue;
					}
					$img = (string) $product->get_image( 'woocommerce_thumbnail', array( 'loading' => 'lazy' ) );
					$html .= '<a class="wsp-hdr-mega-card" href="' . esc_url( $product->get_permalink() ) . '">';
					$html .= '<span class="wsp-hdr-mega-thumb">' . $img . '</span>';
					$html .= '<span class="wsp-hdr-mega-meta"><strong>' . esc_html( $product->get_name() ) . '</strong>';
					$html .= '<em>' . wp_kses_post( $product->get_price_html() ) . '</em></span>';
					$html .= '</a>';
				}
				$html .= '</div>';
			}
		}

		$html .= '</div>';
		$html .= '<a class="wsp-hdr-mega-all" href="' . esc_url( (string) get_term_link( $cat ) ) . '">' . esc_html__( 'View all products', 'wsp-elementor-product' ) . ' &rarr;</a>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Language switcher for Polylang or WPML, rendered as a compact dropdown.
	 *
	 * @return string
	 */
	public static function language_switcher(): string {
		$items = array();

		if ( function_exists( 'pll_the_languages' ) ) {
			$langs = pll_the_languages( array( 'raw' => 1, 'hide_if_empty' => 0 ) );
			if ( is_array( $langs ) ) {
				foreach ( $langs as $slug => $lang ) {
					$items[] = array(
						'code'   => (string) $slug,
						'label'  => (string) ( $lang['name'] ?? $slug ),
						'url'    => (string) ( $lang['url'] ?? '' ),
						'active' => ! empty( $lang['current_lang'] ),
					);
				}
			}
		} elseif ( defined( 'ICL_LANGUAGE_CODE' ) ) {
			$langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			if ( is_array( $langs ) ) {
				foreach ( $langs as $code => $lang ) {
					$items[] = array(
						'code'   => (string) $code,
						'label'  => (string) ( $lang['native_name'] ?? $code ),
						'url'    => (string) ( $lang['url'] ?? '' ),
						'active' => ! empty( $lang['active'] ),
					);
				}
			}
		}

		if ( count( $items ) < 2 ) {
			return '';
		}

		$current = $items[0];
		foreach ( $items as $item ) {
			if ( $item['active'] ) {
				$current = $item;
				break;
			}
		}

		$html  = '<div class="wsp-hdr-lang-box" data-wsp-hdr-lang>';
		$html .= '<button type="button" class="wsp-hdr-lang-btn" aria-expanded="false">';
		$html .= esc_html( strtoupper( $current['code'] ) );
		$html .= '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 10l5 5 5-5"></path></svg>';
		$html .= '</button><ul class="wsp-hdr-lang-list">';
		foreach ( $items as $item ) {
			$html .= '<li><a href="' . esc_url( $item['url'] ) . '" hreflang="' . esc_attr( $item['code'] ) . '"'
				. ( $item['active'] ? ' class="is-active" aria-current="true"' : '' ) . '>'
				. esc_html( $item['label'] ) . '</a></li>';
		}
		$html .= '</ul></div>';

		return $html;
	}

	/**
	 * Admin screen.
	 */
	public static function render_page(): void {
		Suite_Util::require_cap();
		$cfg = self::config();
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-suite', WSP_PLUGIN_URL . 'assets/css/wsp-suite.css', array(), $ver );
		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Header Builder', 'wsp-elementor-product' ),
			__( 'A rotating announcement bar, a sticky header and a mobile utility bar that work with your existing theme instead of replacing it.', 'wsp-elementor-product' ),
			__( 'Experience', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wsp_header_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-card" style="margin-bottom:18px">
				<h2><?php esc_html_e( 'Store header', 'wsp-elementor-product' ); ?></h2>
				<p class="wsp-suite-hint"><?php esc_html_e( 'Builds a complete header — logo, mega menu with category thumbnails and live bestsellers, search, account, wishlist, cart count, language switcher. Off until you switch it on, because your theme already draws one.', 'wsp-elementor-product' ); ?></p>
				<div class="wsp-suite-fields">
					<label class="wsp-suite-field">
						<span class="wsp-suite-field-label"><?php esc_html_e( 'Enable the Veltron header', 'wsp-elementor-product' ); ?></span>
						<span class="wsp-toggle"><input type="checkbox" name="header" value="yes" <?php checked( 'yes', (string) $cfg['header'] ); ?> /><span class="wsp-toggle-track"></span></span>
					</label>
					<label class="wsp-suite-field">
						<span class="wsp-suite-field-label"><?php esc_html_e( 'Layout', 'wsp-elementor-product' ); ?></span>
						<select name="header_layout">
							<option value="classic" <?php selected( 'classic', (string) $cfg['header_layout'] ); ?>><?php esc_html_e( 'Classic (brand left)', 'wsp-elementor-product' ); ?></option>
							<option value="centered" <?php selected( 'centered', (string) $cfg['header_layout'] ); ?>><?php esc_html_e( 'Centered logo above menu', 'wsp-elementor-product' ); ?></option>
							<option value="split" <?php selected( 'split', (string) $cfg['header_layout'] ); ?>><?php esc_html_e( 'Split (menu either side)', 'wsp-elementor-product' ); ?></option>
						</select>
					</label>
					<label class="wsp-suite-field">
						<span class="wsp-suite-field-label"><?php esc_html_e( 'Menu', 'wsp-elementor-product' ); ?></span>
						<select name="header_menu">
							<option value="0"><?php esc_html_e( 'Theme location, else product categories', 'wsp-elementor-product' ); ?></option>
							<?php foreach ( (array) wp_get_nav_menus() as $wsp_menu ) : ?>
								<option value="<?php echo (int) $wsp_menu->term_id; ?>" <?php selected( (int) $cfg['header_menu'], (int) $wsp_menu->term_id ); ?>><?php echo esc_html( $wsp_menu->name ); ?></option>
							<?php endforeach; ?>
						</select>
					</label>
					<label class="wsp-suite-field">
						<span class="wsp-suite-field-label"><?php esc_html_e( 'Logo attachment ID', 'wsp-elementor-product' ); ?></span>
						<input type="number" name="logo_id" value="<?php echo (int) $cfg['logo_id']; ?>" min="0" />
					</label>
					<?php
					Suite_Util::field( __( 'Note above the header', 'wsp-elementor-product' ), 'header_note', $cfg['header_note'] );
					Suite_Util::field( __( 'Phone number', 'wsp-elementor-product' ), 'header_phone', $cfg['header_phone'] );
					Suite_Util::field( __( 'Categories in the mega panel', 'wsp-elementor-product' ), 'mega_cats', $cfg['mega_cats'], array( 'type' => 'number', 'min' => 2, 'max' => 12 ) );
					?>
				</div>
				<div class="wsp-suite-fields">
					<?php
					Suite_Util::toggle( 'mega_images', 'yes' === $cfg['mega_images'], __( 'Category thumbnails', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'header_bestsellers', 'yes' === $cfg['header_bestsellers'], __( 'Live bestsellers', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'header_lang', 'yes' === $cfg['header_lang'], __( 'Language switcher', 'wsp-elementor-product' ) );
					Suite_Util::toggle( 'header_wishlist', 'yes' === $cfg['header_wishlist'], __( 'Wishlist link', 'wsp-elementor-product' ) );
					?>
				</div>
			</div>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Announcement bar', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'One message per line (max 5). Messages rotate; the first one is visible immediately.', 'wsp-elementor-product' ); ?></p>
						<div class="wsp-suite-fields">
							<label class="wsp-suite-field wsp-suite-field-full">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Messages', 'wsp-elementor-product' ); ?></span>
								<textarea name="bar_messages" rows="4"><?php echo esc_textarea( (string) $cfg['bar_messages'] ); ?></textarea>
							</label>
							<?php
							Suite_Util::field( __( 'Link (optional)', 'wsp-elementor-product' ), 'bar_link', $cfg['bar_link'], array( 'type' => 'url', 'placeholder' => 'https://…' ) );
							Suite_Util::field( __( 'Rotation (seconds)', 'wsp-elementor-product' ), 'bar_speed', $cfg['bar_speed'], array( 'type' => 'number', 'min' => 3, 'max' => 20 ) );
							Suite_Util::field( __( 'Hide for N days after dismiss', 'wsp-elementor-product' ), 'bar_dismiss', $cfg['bar_dismiss'], array( 'type' => 'number', 'min' => 0, 'max' => 90 ) );
							Suite_Util::field( __( 'Background', 'wsp-elementor-product' ), 'bar_bg', $cfg['bar_bg'], array( 'type' => 'color' ) );
							Suite_Util::field( __( 'Text colour', 'wsp-elementor-product' ), 'bar_fg', $cfg['bar_fg'], array( 'type' => 'color' ) );
							?>
						</div>
						<div class="wsp-suite-actions" style="border:0;padding:0">
							<?php Suite_Util::toggle( 'bar_enabled', 'yes' === $cfg['bar_enabled'], __( 'Show the announcement bar', 'wsp-elementor-product' ) ); ?>
						</div>
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Sticky header', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Adds a stable class to your theme header so it pins on scroll. The colours below are only used if your theme has no sticky styling of its own.', 'wsp-elementor-product' ); ?></p>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Sticky background', 'wsp-elementor-product' ), 'sticky_bg', $cfg['sticky_bg'], array( 'type' => 'color' ) );
							Suite_Util::field( __( 'Sticky text', 'wsp-elementor-product' ), 'sticky_fg', $cfg['sticky_fg'], array( 'type' => 'color' ) );
							?>
						</div>
						<div class="wsp-suite-actions" style="border:0;padding:0;gap:16px">
							<?php
							Suite_Util::toggle( 'sticky', 'yes' === $cfg['sticky'], __( 'Sticky on scroll', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'transparent', 'yes' === $cfg['transparent'], __( 'Transparent on the home page', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'blur', 'yes' === $cfg['blur'], __( 'Frosted glass', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'shadow', 'yes' === $cfg['shadow'], __( 'Shadow when stuck', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Mobile utility bar', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'A fixed, thumb-reachable bar on screens under 780 px. Uses a live cart count.', 'wsp-elementor-product' ); ?></p>
						<div class="wsp-suite-actions" style="border:0;padding:0;flex-direction:column;align-items:flex-start;gap:11px">
							<?php
							Suite_Util::toggle( 'mobile_bar', 'yes' === $cfg['mobile_bar'], __( 'Show the mobile bar', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'show_search', 'yes' === $cfg['show_search'], __( 'Search', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'show_account', 'yes' === $cfg['show_account'], __( 'Account', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'show_cart', 'yes' === $cfg['show_cart'], __( 'Cart', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>
					<div class="wsp-suite-card is-accent">
						<h3><?php esc_html_e( 'Compatibility note', 'wsp-elementor-product' ); ?></h3>
						<p class="wsp-suite-hint"><?php esc_html_e( 'Works alongside Woodmart, Astra, Storefront, Blocksy and Elementor Pro theme builder headers. It never wraps or replaces your header markup — it only adds classes and sibling bars.', 'wsp-elementor-product' ); ?></p>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save header settings', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
