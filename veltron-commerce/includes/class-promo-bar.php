<?php
/**
 * Promo bar, sticky product CTA and countdown (C7).
 *
 * Three independent, schedule-aware components:
 *  1. PROMO BAR — a bottom bar with coupon + copy button, countdown, and rules.
 *  2. STICKY CTA — a mobile sticky add-to-cart on product pages that appears
 *     after the real button scrolls away (shows price, variant count, stock).
 *  3. COUNTDOWN — a reusable [veltron_countdown to="…"] for any landing page.
 *
 * The promo bar and countdown share one scheduling format so a campaign can run
 * across both with the same dates.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Promo_Bar {

	const MENU_SLUG = 'wsp-promo-bar';
	const OPTION    = 'wsp_promo_config';
	const NONCE     = 'wsp_promo_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 45 );
		add_shortcode( 'veltron_countdown', array( __CLASS__, 'countdown' ) );
		add_shortcode( 'wsp_countdown', array( __CLASS__, 'countdown' ) );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_promo_save', array( __CLASS__, 'handle_save' ) );
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 25 );
		// The bar is an announcement at the top of the document, so it has to be
		// printed at the top. Rendering it in wp_footer (the previous behaviour)
		// forced position:fixed, which covered the footer and read like a cookie
		// banner. wp_body_open exists in every theme since WP 5.2; the fallback
		// keeps older themes working at the cost of the bar sitting after the
		// header instead of before it.
		if ( function_exists( 'wp_body_open' ) ) {
			add_action( 'wp_body_open', array( __CLASS__, 'render_bar' ), 5 );
		} else {
			add_action( 'wp_footer', array( __CLASS__, 'render_bar' ), 5 );
		}
		if ( is_product() ) {
			add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'sticky_cta' ), 20 );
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
			__( 'Promo Bar & Countdown', 'wsp-elementor-product' ),
			__( 'Promo Bar', 'wsp-elementor-product' ),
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
				'bar_enabled' => 'no',
				'bar_text'    => __( 'Launch week — 15% off everything with code', 'wsp-elementor-product' ),
				'bar_code'    => 'LAUNCH15',
				'bar_bg'      => '#1f1d1b',
				'bar_fg'      => '#f4e9d6',
				'bar_cta'     => __( 'Shop the edit', 'wsp-elementor-product' ),
				'bar_url'     => '',
				'bar_ends'    => '',
				'bar_pages'   => 'all',
				'bar_dismiss' => 'yes',
				'sticky_cta'  => 'yes',
				'sticky_text' => __( 'Add to bag', 'wsp-elementor-product' ),
				'accent'      => '#ad8348',
			)
		);
	}

	/**
	 * Campaign window check shared by bar + countdown.
	 *
	 * @param string $ends Date (Y-m-d) or datetime.
	 */
	public static function in_window( string $ends ): bool {
		if ( '' === $ends ) {
			return true;
		}
		$timestamp = strtotime( $ends . ( false === strpos( $ends, ':' ) ? ' 23:59:59' : '' ) );
		return $timestamp > time();
	}

	/**
	 * Register assets.
	 */
	public static function register_assets(): void {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['bar_enabled'] && 'yes' !== (string) $cfg['sticky_cta'] ) {
			return;
		}
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/css/wsp-promo-bar.css', array(), $ver );
		wp_enqueue_script( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/js/wsp-promo-bar.js', array(), $ver, true );
	}

	/**
	 * Should the bar show on this request?
	 *
	 * @param array<string, mixed> $cfg Config.
	 */
	private static function should_show( array $cfg ): bool {
		if ( is_admin() || is_feed() || wp_doing_ajax() || is_embed() ) {
			return false;
		}
		if ( 'yes' !== (string) $cfg['bar_enabled'] || ! self::in_window( (string) $cfg['bar_ends'] ) ) {
			return false;
		}
		if ( ! empty( $_COOKIE['wsp_promo_hide'] ) && 'yes' === (string) $cfg['bar_dismiss'] ) {
			return false;
		}
		$pages = (string) $cfg['bar_pages'];
		if ( 'cart' === $pages ) {
			return function_exists( 'is_cart' ) && is_cart();
		}
		if ( 'checkout' === $pages ) {
			return function_exists( 'is_checkout' ) && is_checkout();
		}
		if ( 'products' === $pages ) {
			return function_exists( 'is_product' ) && is_product();
		}
		if ( 'home' === $pages ) {
			return is_front_page();
		}
		return true;
	}

	/**
	 * Render the promo bar in the footer.
	 */
	public static function render_bar(): void {
		$cfg = self::config();
		if ( ! self::should_show( $cfg ) ) {
			return;
		}
		$payload = array(
			'ends'    => '' !== (string) $cfg['bar_ends'] ? (string) strtotime( (string) $cfg['bar_ends'] . ( false === strpos( (string) $cfg['bar_ends'], ':' ) ? ' 23:59:59' : '' ) ) * 1000 : 0,
			'code'    => (string) $cfg['bar_code'],
			'dismiss' => 'yes' === (string) $cfg['bar_dismiss'],
			'strings' => array(
				'copy'     => __( 'Copy code', 'wsp-elementor-product' ),
				'copied'   => __( 'Copied!', 'wsp-elementor-product' ),
				'close'    => __( 'Close', 'wsp-elementor-product' ),
				'expired'  => __( 'This offer ended', 'wsp-elementor-product' ),
				'dayShort' => __( 'd', 'wsp-elementor-product' ),
			),
		);
		?>
		<div class="wsp-pb" id="wsp-promo-bar"
			style="--wsp-pb-bg:<?php echo esc_attr( (string) $cfg['bar_bg'] ); ?>;--wsp-pb-fg:<?php echo esc_attr( (string) $cfg['bar_fg'] ); ?>;--wsp-pb-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>"
			data-wsp-promo="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
			role="region" aria-label="<?php esc_attr_e( 'Promotion', 'wsp-elementor-product' ); ?>">
			<p class="wsp-pb-text"><?php echo esc_html( (string) $cfg['bar_text'] ); ?></p>

			<?php if ( '' !== (string) $cfg['bar_code'] ) : ?>
				<button type="button" class="wsp-pb-code" data-wsp-copy="<?php echo esc_attr( (string) $cfg['bar_code'] ); ?>">
					<span class="wsp-pb-code-value"><?php echo esc_html( (string) $cfg['bar_code'] ); ?></span>
					<span class="wsp-pb-code-hint"><?php esc_html_e( 'Copy code', 'wsp-elementor-product' ); ?></span>
				</button>
			<?php endif; ?>

			<?php if ( (int) $payload['ends'] > 0 ) : ?>
				<span class="wsp-pb-timer" aria-live="off">
					<b data-unit="d">0</b><i><?php esc_html_e( 'd', 'wsp-elementor-product' ); ?></i>
					<b data-unit="h">00</b><i>:</i>
					<b data-unit="m">00</b><i>:</i>
					<b data-unit="s">00</b>
				</span>
			<?php endif; ?>

			<?php if ( '' !== (string) $cfg['bar_cta'] && '' !== (string) $cfg['bar_url'] ) : ?>
				<a class="wsp-pb-cta" href="<?php echo esc_url( (string) $cfg['bar_url'] ); ?>"><?php echo esc_html( (string) $cfg['bar_cta'] ); ?></a>
			<?php endif; ?>

			<button type="button" class="wsp-pb-close" aria-label="<?php esc_attr_e( 'Close promotion', 'wsp-elementor-product' ); ?>">×</button>
		</div>
		<?php
	}

	/**
	 * Sticky mobile add-to-cart on product pages.
	 */
	public static function sticky_cta(): void {
		global $product;
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['sticky_cta'] || ! $product instanceof \WC_Product ) {
			return;
		}
		$ver = WSP_VERSION . '.1';
		wp_enqueue_style( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/css/wsp-promo-bar.css', array(), $ver );
		wp_enqueue_script( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/js/wsp-promo-bar.js', array(), $ver, true );

		$image = '';
		if ( (int) $product->get_image_id() ) {
			$src = wp_get_attachment_image_src( (int) $product->get_image_id(), 'thumbnail' );
			$image = is_array( $src ) ? (string) $src[0] : '';
		}
		?>
		<div class="wsp-pcta" data-wsp-pcta style="--wsp-pcta-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>" hidden>
			<?php if ( '' !== $image ) : ?>
				<img src="<?php echo esc_url( $image ); ?>" alt="" />
			<?php endif; ?>
			<div class="wsp-pcta-meta">
				<strong><?php echo esc_html( wp_trim_words( $product->get_name(), 5, '…' ) ); ?></strong>
				<span><?php echo wp_kses_post( $product->get_price_html() ); ?></span>
			</div>
			<button type="button" class="wsp-pcta-btn" data-wsp-pcta-add data-label="<?php echo esc_attr( (string) $cfg['sticky_text'] ); ?>">
				<?php echo esc_html( (string) $cfg['sticky_text'] ); ?>
			</button>
		</div>
		<?php
	}

	/**
	 * Countdown shortcode.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function countdown( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'to'     => '',
				'label'  => __( 'Offer ends in', 'wsp-elementor-product' ),
				'style'  => 'blocks',
				'accent' => '#ad8348',
			),
			(array) $atts,
			'veltron_countdown'
		);
		$to = (string) $atts['to'];
		if ( '' === $to ) {
			return '';
		}
		$ts = strtotime( $to . ( false === strpos( $to, ':' ) ? ' 23:59:59' : '' ) );
		if ( ! $ts ) {
			return '';
		}
		if ( $ts < time() ) {
			return '<p class="wsp-cd is-over">' . esc_html__( 'This offer has ended.', 'wsp-elementor-product' ) . '</p>';
		}

		wp_enqueue_style( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/css/wsp-promo-bar.css', array(), WSP_VERSION . '.1' );
		wp_enqueue_script( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/js/wsp-promo-bar.js', array(), WSP_VERSION . '.1', true );
		$uid = 'wsp-cd-' . wp_rand( 1000, 9999 );

		return sprintf(
			'<div class="wsp-cd is-%1$s" id="%2$s" data-wsp-countdown="%3$d" style="--wsp-pb-accent:%4$s">' .
			'<span class="wsp-cd-label">%5$s</span>' .
			'<span class="wsp-cd-units">' .
				'<span class="wsp-cd-unit"><b data-unit="d">0</b><i>%6$s</i></span>' .
				'<span class="wsp-cd-unit"><b data-unit="h">00</b><i>%7$s</i></span>' .
				'<span class="wsp-cd-unit"><b data-unit="m">00</b><i>%8$s</i></span>' .
				'<span class="wsp-cd-unit"><b data-unit="s">00</b><i>%9$s</i></span>' .
			'</span></div>',
			esc_attr( (string) $atts['style'] ),
			esc_attr( $uid ),
			(int) ( $ts * 1000 ),
			esc_attr( (string) $atts['accent'] ),
			esc_html( (string) $atts['label'] ),
			esc_html__( 'days', 'wsp-elementor-product' ),
			esc_html__( 'hrs', 'wsp-elementor-product' ),
			esc_html__( 'min', 'wsp-elementor-product' ),
			esc_html__( 'sec', 'wsp-elementor-product' )
		);
	}

	/**
	 * Save settings.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		$cfg['bar_text'] = Suite_Util::post_textarea( 'bar_text' );
		$cfg['bar_code'] = strtoupper( preg_replace( '/[^A-Za-z0-9_-]/', '', Suite_Util::post_string( 'bar_code' ) ) );
		$cfg['bar_cta']  = Suite_Util::post_string( 'bar_cta' );
		$cfg['bar_url']  = esc_url_raw( Suite_Util::post_string( 'bar_url' ) );
		$cfg['bar_ends'] = Suite_Util::post_string( 'bar_ends' );
		$cfg['bar_bg']   = sanitize_hex_color( Suite_Util::post_string( 'bar_bg', '#1f1d1b' ) ) ?: '#1f1d1b';
		$cfg['bar_fg']   = sanitize_hex_color( Suite_Util::post_string( 'bar_fg', '#f4e9d6' ) ) ?: '#f4e9d6';
		$cfg['accent']   = sanitize_hex_color( Suite_Util::post_string( 'accent', '#ad8348' ) ) ?: '#ad8348';
		$cfg['bar_pages']   = in_array( Suite_Util::post_string( 'bar_pages' ), array( 'all', 'home', 'products', 'cart', 'checkout' ), true ) ? Suite_Util::post_string( 'bar_pages' ) : 'all';
		$cfg['sticky_text'] = Suite_Util::post_string( 'sticky_text', (string) $cfg['sticky_text'] );
		foreach ( array( 'bar_enabled', 'bar_dismiss', 'sticky_cta' ) as $flag ) {
			$cfg[ $flag ] = empty( $_POST[ $flag ] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		}
		Suite_Util::store( self::OPTION, $cfg );
		Suite_Util::purge_caches( 'Veltron promo bar updated' );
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
		wp_enqueue_style( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/css/wsp-promo-bar.css', array( 'wsp-suite' ), $ver );
		wp_enqueue_script( 'wsp-promo-bar', WSP_PLUGIN_URL . 'assets/js/wsp-promo-bar.js', array(), $ver, true );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Promo Bar & Countdown', 'wsp-elementor-product' ),
			__( 'A scheduled campaign bar with a copyable coupon and live countdown — plus a sticky mobile add-to-cart that follows the shopper down the product page.', 'wsp-elementor-product' ),
			__( 'Experience', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="wsp_promo_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Campaign bar', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<label class="wsp-suite-field wsp-suite-field-full">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Message', 'wsp-elementor-product' ); ?></span>
								<textarea name="bar_text" rows="2"><?php echo esc_textarea( (string) $cfg['bar_text'] ); ?></textarea>
							</label>
							<?php
							Suite_Util::field( __( 'Coupon code (uppercase)', 'wsp-elementor-product' ), 'bar_code', $cfg['bar_code'], array( 'placeholder' => 'LAUNCH15' ) );
							Suite_Util::field( __( 'Ends on (date or datetime)', 'wsp-elementor-product' ), 'bar_ends', $cfg['bar_ends'], array( 'type' => 'date', 'hint' => __( 'Leave empty for no countdown. The bar hides itself after this date.', 'wsp-elementor-product' ) ) );
							Suite_Util::field( __( 'CTA label', 'wsp-elementor-product' ), 'bar_cta', $cfg['bar_cta'] );
							Suite_Util::field( __( 'CTA URL', 'wsp-elementor-product' ), 'bar_url', $cfg['bar_url'], array( 'type' => 'url' ) );
							Suite_Util::field(
								__( 'Where', 'wsp-elementor-product' ),
								'bar_pages',
								$cfg['bar_pages'],
								array(
									'type'    => 'select',
									'options' => array(
										'all'      => __( 'Every page', 'wsp-elementor-product' ),
										'home'     => __( 'Home page only', 'wsp-elementor-product' ),
										'products' => __( 'Product pages', 'wsp-elementor-product' ),
										'cart'     => __( 'Cart', 'wsp-elementor-product' ),
										'checkout' => __( 'Checkout', 'wsp-elementor-product' ),
									),
								)
							);
							Suite_Util::field( __( 'Background', 'wsp-elementor-product' ), 'bar_bg', $cfg['bar_bg'], array( 'type' => 'color' ) );
							Suite_Util::field( __( 'Text colour', 'wsp-elementor-product' ), 'bar_fg', $cfg['bar_fg'], array( 'type' => 'color' ) );
							?>
						</div>
						<div class="wsp-suite-actions" style="border:0;padding:0;gap:16px">
							<?php
							Suite_Util::toggle( 'bar_enabled', 'yes' === (string) $cfg['bar_enabled'], __( 'Bar is live', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'bar_dismiss', 'yes' === (string) $cfg['bar_dismiss'], __( 'Dismissible (7 days)', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Preview', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-pb is-preview"
							style="--wsp-pb-bg:<?php echo esc_attr( (string) $cfg['bar_bg'] ); ?>;--wsp-pb-fg:<?php echo esc_attr( (string) $cfg['bar_fg'] ); ?>;--wsp-pb-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>">
							<p class="wsp-pb-text"><?php echo esc_html( (string) $cfg['bar_text'] ); ?></p>
							<span class="wsp-pb-code"><span class="wsp-pb-code-value"><?php echo esc_html( (string) $cfg['bar_code'] ); ?></span></span>
							<span class="wsp-pb-timer"><b>02</b><i>:</i><b>14</b><i>:</i><b>37</b></span>
							<span class="wsp-pb-cta"><?php echo esc_html( (string) $cfg['bar_cta'] ); ?></span>
						</div>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Sticky add-to-cart', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Mobile only. Appears after the main button scrolls away and adds the same variation the shopper selected.', 'wsp-elementor-product' ); ?></p>
						<?php Suite_Util::toggle( 'sticky_cta', 'yes' === (string) $cfg['sticky_cta'], __( 'Enable sticky CTA', 'wsp-elementor-product' ) ); ?>
						<div class="wsp-suite-fields" style="margin-top:12px">
							<?php
							Suite_Util::field( __( 'Button label', 'wsp-elementor-product' ), 'sticky_text', $cfg['sticky_text'], array( 'placeholder' => __( 'Add to bag', 'wsp-elementor-product' ) ) );
							Suite_Util::field( __( 'Accent', 'wsp-elementor-product' ), 'accent', $cfg['accent'], array( 'type' => 'color' ) );
							?>
						</div>
					</div>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Countdown shortcode', 'wsp-elementor-product' ); ?></h3>
						<p class="wsp-suite-hint"><?php esc_html_e( 'Use the same deadline anywhere on the site:', 'wsp-elementor-product' ); ?></p>
						<p><code class="wsp-suite-code">[veltron_countdown to="<?php echo esc_attr( '' !== (string) $cfg['bar_ends'] ? (string) $cfg['bar_ends'] : gmdate( 'Y-m-d', time() + 7 * DAY_IN_SECONDS ) ); ?>"]</code></p>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save campaign', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
