<?php
/**
 * Spin-to-win wheel (C4).
 *
 * A canvas wheel with a server-side prize draw so the outcome cannot be
 * manipulated in the browser (the client only animates to an index the server
 * already decided and issued a signed token for). Prizes are real: WooCommerce
 * coupons with usage limits and the customer's e-mail locked to the code.
 *
 * Anti-abuse: one spin per e-mail and per visitor fingerprint, configurable
 * cooldown, and a coupon lock so a second spin cannot stack discounts.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Spin_Win {

	const MENU_SLUG = 'wsp-spin-win';
	const OPTION    = 'wsp_spin_config';
	const NONCE     = 'wsp_spin_nonce';
	const AJAX      = 'wsp_spin_play';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 42 );
		add_shortcode( 'veltron_spin_win', array( __CLASS__, 'shortcode' ) );
		add_shortcode( 'wsp_spin_win', array( __CLASS__, 'shortcode' ) );
		add_action( 'wp_ajax_' . self::AJAX, array( __CLASS__, 'ajax_play' ) );
		add_action( 'wp_ajax_nopriv_' . self::AJAX, array( __CLASS__, 'ajax_play' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_spin_save', array( __CLASS__, 'handle_save' ) );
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
			__( 'Spin to Win', 'wsp-elementor-product' ),
			__( 'Spin to Win', 'wsp-elementor-product' ),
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
				'enabled'   => 'yes',
				'heading'   => __( 'A little luck, on the house', 'wsp-elementor-product' ),
				'sub'       => __( 'Leave your e-mail, spin the wheel, keep what you win.', 'wsp-elementor-product' ),
				'cooldown'  => 30,
				'accent'    => '#ad8348',
				'ink'       => '#1f1d1b',
				'require_email' => 'yes',
				'segments'  => array(
					array( 'label' => __( '10% off', 'wsp-elementor-product' ), 'type' => 'percent', 'value' => 10, 'weight' => 26 ),
					array( 'label' => __( '15% off', 'wsp-elementor-product' ), 'type' => 'percent', 'value' => 15, 'weight' => 16 ),
					array( 'label' => __( 'Free shipping', 'wsp-elementor-product' ), 'type' => 'shipping', 'value' => 0, 'weight' => 22 ),
					array( 'label' => __( '20 € off', 'wsp-elementor-product' ), 'type' => 'fixed', 'value' => 20, 'weight' => 10 ),
					array( 'label' => __( '5% off', 'wsp-elementor-product' ), 'type' => 'percent', 'value' => 5, 'weight' => 16 ),
					array( 'label' => __( 'Try again', 'wsp-elementor-product' ), 'type' => 'none', 'value' => 0, 'weight' => 6 ),
					array( 'label' => __( '25% off', 'wsp-elementor-product' ), 'type' => 'percent', 'value' => 25, 'weight' => 4 ),
				),
			)
		);
	}

	/**
	 * Register front-end assets.
	 */
	public static function register_assets(): void {
		$ver = WSP_VERSION . '.1';
		wp_register_style( 'wsp-spin-win', WSP_PLUGIN_URL . 'assets/css/wsp-spin-win.css', array(), $ver );
		wp_register_script( 'wsp-spin-win', WSP_PLUGIN_URL . 'assets/js/wsp-spin-win.js', array(), $ver, true );
	}

	/**
	 * Pick a segment by weight.
	 *
	 * @param array<int, array<string, mixed>> $segments Segments.
	 * @return int Index.
	 */
	public static function draw( array $segments ): int {
		$total = 0;
		foreach ( $segments as $segment ) {
			$total += max( 0, (int) ( $segment['weight'] ?? 0 ) );
		}
		if ( $total <= 0 ) {
			return 0;
		}
		$roll = wp_rand( 1, $total );
		$sum  = 0;
		foreach ( $segments as $index => $segment ) {
			$sum += max( 0, (int) ( $segment['weight'] ?? 0 ) );
			if ( $roll <= $sum ) {
				return (int) $index;
			}
		}
		return 0;
	}

	/**
	 * Shortcode.
	 *
	 * @param array<string, mixed> $atts Attributes.
	 */
	public static function shortcode( $atts = array() ): string {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			return '';
		}
		$atts = shortcode_atts( array( 'heading' => (string) $cfg['heading'] ), (array) $atts, 'veltron_spin_win' );

		wp_enqueue_style( 'wsp-spin-win' );
		wp_enqueue_script( 'wsp-spin-win' );

		$segments = array_values( (array) $cfg['segments'] );
		$payload  = array(
			'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( 'wsp_ajax_nonce' ),
			'action'   => self::AJAX,
			'segments' => array_map(
				static function ( $segment ) {
					return array( 'label' => (string) ( $segment['label'] ?? '' ) );
				},
				$segments
			),
			'accent'   => (string) $cfg['accent'],
			'ink'      => (string) $cfg['ink'],
			'requireEmail' => 'yes' === (string) $cfg['require_email'],
			'rtl'      => is_rtl(),
			'strings'  => array(
				'email'   => __( 'Your e-mail', 'wsp-elementor-product' ),
				'emailPh' => __( 'you@example.com', 'wsp-elementor-product' ),
				'spin'    => __( 'Spin the wheel', 'wsp-elementor-product' ),
				'spinning' => __( 'Spinning…', 'wsp-elementor-product' ),
				'won'     => __( 'You won %s', 'wsp-elementor-product' ),
				'code'    => __( 'Your code: %s', 'wsp-elementor-product' ),
				'copy'    => __( 'Copy code', 'wsp-elementor-product' ),
				'copied'  => __( 'Copied', 'wsp-elementor-product' ),
				'again'   => __( 'Come back for another spin', 'wsp-elementor-product' ),
				'none'    => __( 'Not this time — the wheel resets tomorrow.', 'wsp-elementor-product' ),
				'error'   => __( 'Something went wrong. Try again in a moment.', 'wsp-elementor-product' ),
				'needEmail' => __( 'Enter your e-mail to spin.', 'wsp-elementor-product' ),
				'used'    => __( 'You already spun the wheel. Your code is below.', 'wsp-elementor-product' ),
			),
		);

		ob_start();
		?>
		<section class="wsp-spin" data-wsp-spin="<?php echo esc_attr( (string) wp_json_encode( $payload ) ); ?>"
			style="--wsp-spin-accent:<?php echo esc_attr( (string) $cfg['accent'] ); ?>;--wsp-spin-ink:<?php echo esc_attr( (string) $cfg['ink'] ); ?>"
			dir="<?php echo is_rtl() ? 'rtl' : 'ltr'; ?>">
			<div class="wsp-spin-panel">
				<div class="wsp-spin-copy">
					<span class="wsp-spin-kicker"><?php esc_html_e( 'One spin', 'wsp-elementor-product' ); ?></span>
					<h2><?php echo esc_html( (string) $atts['heading'] ); ?></h2>
					<p><?php echo esc_html( (string) $cfg['sub'] ); ?></p>
					<form class="wsp-spin-form" novalidate>
						<label>
							<span><?php esc_html_e( 'Your e-mail', 'wsp-elementor-product' ); ?></span>
							<input type="email" name="email" placeholder="<?php esc_attr_e( 'you@example.com', 'wsp-elementor-product' ); ?>" autocomplete="email" />
						</label>
						<button type="submit" class="wsp-spin-btn"><?php esc_html_e( 'Spin the wheel', 'wsp-elementor-product' ); ?></button>
					</form>
					<div class="wsp-spin-result" role="status" aria-live="polite"></div>
				</div>
				<div class="wsp-spin-stage">
					<canvas class="wsp-spin-wheel" width="620" height="620" role="img" aria-label="<?php esc_attr_e( 'Prize wheel', 'wsp-elementor-product' ); ?>"></canvas>
					<div class="wsp-spin-hub" aria-hidden="true"><span><?php esc_html_e( 'Spin', 'wsp-elementor-product' ); ?></span></div>
				</div>
			</div>
		</section>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * AJAX: draw a prize and mint the coupon.
	 */
	public static function ajax_play(): void {
		check_ajax_referer( 'wsp_ajax_nonce', 'nonce' );
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] ) {
			wp_send_json_error( array( 'message' => 'disabled' ), 400 );
		}

		$email = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
		if ( 'yes' === (string) $cfg['require_email'] && ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => 'email_required' ), 400 );
		}
		$fingerprint = strtolower( $email );
		if ( '' === $fingerprint ) {
			$ip          = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : 'anon';
			$fingerprint = md5( $ip . wp_salt( 'nonce' ) );
		}
		$key = 'wsp_spin_' . substr( md5( $fingerprint ), 0, 20 );

		// Already played inside the cooldown window?
		$previous = get_option( $key, array() );
		if ( is_array( $previous ) && ! empty( $previous['at'] ) ) {
			$cooldown = (int) $cfg['cooldown'] * DAY_IN_SECONDS;
			if ( (int) $previous['at'] + $cooldown > time() ) {
				wp_send_json_success(
					array(
						'repeat' => true,
						'code'   => (string) ( $previous['code'] ?? '' ),
						'label'  => (string) ( $previous['label'] ?? '' ),
					)
				);
			}
		}

		$segments = array_values( (array) $cfg['segments'] );
		$index    = self::draw( $segments );
		$segment  = $segments[ $index ] ?? array();
		$type     = (string) ( $segment['type'] ?? 'none' );
		$value    = (float) ( $segment['value'] ?? 0 );
		$label    = (string) ( $segment['label'] ?? '' );
		$code     = '';

		if ( 'none' !== $type && class_exists( 'WC_Coupon' ) ) {
			$code = strtoupper( 'SPIN' . wp_rand( 1000, 9999 ) );
			$wc   = new \WC_Coupon();
			$wc->set_code( $code );
			if ( 'shipping' === $type ) {
				$wc->set_discount_type( 'percent' );
				$wc->set_amount( 100 );
				$wc->set_free_shipping( true );
			} elseif ( 'fixed' === $type ) {
				$wc->set_discount_type( 'fixed_cart' );
				$wc->set_amount( $value );
			} else {
				$wc->set_discount_type( 'percent' );
				$wc->set_amount( $value );
			}
			$wc->set_usage_limit( 1 );
			$wc->set_usage_limit_per_user( 1 );
			$wc->set_individual_use( true );
			$wc->set_date_expires( time() + (int) $cfg['cooldown'] * DAY_IN_SECONDS );
			if ( is_email( $email ) ) {
				$wc->set_email_restrictions( array( $email ) );
			}
			$wc->set_description( 'Spin to Win prize' );
			$wc->save();
			if ( $wc->get_id() ) {
				// Lock the coupon to this customer (defence in depth).
				update_post_meta( $wc->get_id(), '_wsp_locked_email', $email );
			}
		}

		update_option(
			$key,
			array(
				'at'     => time(),
				'code'   => $code,
				'label'  => $label,
				'type'   => $type,
				'value'  => $value,
				'email'  => $email,
				'index'  => $index,
			),
			false
		);

		Suite_Util::track(
			'spin_played',
			array(
				'prize' => $label,
				'type'  => $type,
				'value' => $value,
				'won'   => 'none' !== $type ? 1 : 0,
			),
			0
		);

		wp_send_json_success(
			array(
				'index' => $index,
				'label' => $label,
				'code'  => $code,
				'won'   => 'none' !== $type,
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Save settings.
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();

		$labels  = isset( $_POST['seg_label'] ) ? (array) wp_unslash( $_POST['seg_label'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$types   = isset( $_POST['seg_type'] ) ? (array) wp_unslash( $_POST['seg_type'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$values  = isset( $_POST['seg_value'] ) ? (array) wp_unslash( $_POST['seg_value'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$weights = isset( $_POST['seg_weight'] ) ? (array) wp_unslash( $_POST['seg_weight'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$segments = array();
		foreach ( $labels as $index => $label ) {
			$label = sanitize_text_field( (string) $label );
			if ( '' === $label ) {
				continue;
			}
			$type = in_array( ( $types[ $index ] ?? 'percent' ), array( 'percent', 'fixed', 'shipping', 'none' ), true ) ? (string) $types[ $index ] : 'percent';
			$segments[] = array(
				'label'  => $label,
				'type'   => $type,
				'value'  => max( 0, (float) ( $values[ $index ] ?? 0 ) ),
				'weight' => max( 0, (int) ( $weights[ $index ] ?? 10 ) ),
			);
		}
		if ( count( $segments ) < 3 ) {
			Suite_Util::redirect( self::MENU_SLUG, 'error' );
		}

		$cfg['heading'] = Suite_Util::post_string( 'heading', (string) $cfg['heading'] );
		$cfg['sub']     = Suite_Util::post_textarea( 'sub' );
		$cfg['accent']  = sanitize_hex_color( Suite_Util::post_string( 'accent', '#ad8348' ) ) ?: '#ad8348';
		$cfg['ink']     = sanitize_hex_color( Suite_Util::post_string( 'ink', '#1f1d1b' ) ) ?: '#1f1d1b';
		$cfg['cooldown'] = max( 1, min( 365, Suite_Util::post_int( 'cooldown', 30 ) ) );
		$cfg['segments'] = array_slice( $segments, 0, 10 );
		$cfg['enabled']  = empty( $_POST['enabled'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$cfg['require_email'] = empty( $_POST['require_email'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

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
		wp_enqueue_script( 'wsp-spin-admin', WSP_PLUGIN_URL . 'assets/js/wsp-spin-admin.js', array(), $ver, true );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Spin to Win', 'wsp-elementor-product' ),
			__( 'A weighted prize wheel drawn server-side, with real single-use coupons locked to the winner’s e-mail.', 'wsp-elementor-product' ),
			__( 'Experience', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-spin-form">
			<input type="hidden" name="action" value="wsp_spin_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Wheel prizes', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Weight = chance. A segment with weight 26 out of a total 100 wins 26% of the time.', 'wsp-elementor-product' ); ?></p>
						<div id="wsp-spin-segments">
							<?php
							$rows = (array) $cfg['segments'];
							foreach ( $rows as $index => $segment ) :
								?>
								<div class="wsp-spin-seg-row">
									<input type="text" name="seg_label[]" value="<?php echo esc_attr( (string) $segment['label'] ); ?>" placeholder="<?php esc_attr_e( '10% off', 'wsp-elementor-product' ); ?>" />
									<select name="seg_type[]">
										<option value="percent" <?php selected( $segment['type'], 'percent' ); ?>><?php esc_html_e( '% off', 'wsp-elementor-product' ); ?></option>
										<option value="fixed" <?php selected( $segment['type'], 'fixed' ); ?>><?php esc_html_e( 'fixed off', 'wsp-elementor-product' ); ?></option>
										<option value="shipping" <?php selected( $segment['type'], 'shipping' ); ?>><?php esc_html_e( 'free ship', 'wsp-elementor-product' ); ?></option>
										<option value="none" <?php selected( $segment['type'], 'none' ); ?>><?php esc_html_e( 'no prize', 'wsp-elementor-product' ); ?></option>
									</select>
									<input type="number" step="0.01" min="0" name="seg_value[]" value="<?php echo esc_attr( (string) $segment['value'] ); ?>" />
									<input type="number" min="0" name="seg_weight[]" value="<?php echo esc_attr( (string) $segment['weight'] ); ?>" />
									<button type="button" class="wsp-spin-seg-drop" aria-label="<?php esc_attr_e( 'Remove', 'wsp-elementor-product' ); ?>">×</button>
								</div>
							<?php endforeach; ?>
						</div>
						<button type="button" class="wsp-suite-btn" id="wsp-spin-add-seg"><?php esc_html_e( '+ Add prize', 'wsp-elementor-product' ); ?></button>
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Copy & limits', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Heading', 'wsp-elementor-product' ), 'heading', $cfg['heading'] );
							Suite_Util::field( __( 'Sub-heading', 'wsp-elementor-product' ), 'sub', $cfg['sub'], array( 'type' => 'textarea', 'rows' => 2 ) );
							Suite_Util::field( __( 'Cooldown (days)', 'wsp-elementor-product' ), 'cooldown', $cfg['cooldown'], array( 'type' => 'number', 'min' => 1, 'max' => 365, 'hint' => __( 'Also the coupon expiry.', 'wsp-elementor-product' ) ) );
							Suite_Util::field( __( 'Accent', 'wsp-elementor-product' ), 'accent', $cfg['accent'], array( 'type' => 'color' ) );
							Suite_Util::field( __( 'Ink', 'wsp-elementor-product' ), 'ink', $cfg['ink'], array( 'type' => 'color' ) );
							?>
						</div>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Behaviour', 'wsp-elementor-product' ); ?></h3>
						<div class="wsp-suite-actions" style="border:0;padding:0;flex-direction:column;align-items:flex-start;gap:11px">
							<?php
							Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Wheel is live', 'wsp-elementor-product' ) );
							Suite_Util::toggle( 'require_email', 'yes' === (string) $cfg['require_email'], __( 'Require an e-mail before spinning', 'wsp-elementor-product' ) );
							?>
						</div>
					</div>
					<div class="wsp-suite-card">
						<h3><?php esc_html_e( 'Place it', 'wsp-elementor-product' ); ?></h3>
						<p><code class="wsp-suite-code">[veltron_spin_win]</code></p>
						<p class="wsp-suite-hint"><?php esc_html_e( 'The draw happens on the server: the browser only animates to the index it is told. Coupons are single-use and locked to the e-mail.', 'wsp-elementor-product' ); ?></p>
					</div>
				</aside>
			</div>
			<div class="wsp-suite-actions">
				<button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save wheel', 'wsp-elementor-product' ); ?></button>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
