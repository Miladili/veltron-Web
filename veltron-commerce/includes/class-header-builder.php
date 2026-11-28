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
			'bar_enabled'   => 'yes',
			'bar_messages'  => __( "Complimentary shipping on orders over 150 €\nHand-finished in small batches — ships within 48 h", 'wsp-elementor-product' ),
			'bar_speed'     => 6,
			'bar_bg'        => '#1f1d1b',
			'bar_fg'        => '#f4e9d6',
			'bar_link'      => '',
			'bar_dismiss'   => 7,
			'sticky'        => 'yes',
			'transparent'   => 'no',
			'sticky_bg'     => '#fffdf9',
			'sticky_fg'     => '#1f1d1b',
			'blur'          => 'yes',
			'shadow'        => 'yes',
			'mobile_bar'    => 'yes',
			'show_cart'     => 'yes',
			'show_account'  => 'yes',
			'show_search'   => 'yes',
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

		foreach ( array( 'bar_enabled', 'sticky', 'transparent', 'blur', 'shadow', 'mobile_bar', 'show_cart', 'show_account', 'show_search' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		Suite_Util::store( self::OPTION, $cfg );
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
