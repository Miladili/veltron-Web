<?php
/**
 * Admin screen: where each storefront surface is allowed to appear.
 *
 * This is the screen Tidio makes people rely on, and its absence is why every
 * module shipped so far felt "always on or always off". One table, one row per
 * surface, one Save button.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Display_Rules_Admin {

	public const MENU_SLUG = 'wsp-display-rules';
	public const ACTION    = 'wsp_display_rules_save';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 36 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle_save' ) );
	}

	/**
	 * Human labels for the surfaces.
	 *
	 * @return array<string, string>
	 */
	private static function surface_labels(): array {
		return array(
			'ai_concierge' => __( 'AI Concierge / chat bubble', 'wsp-elementor-product' ),
			'ai_live_chat' => __( 'Live chat bubble', 'wsp-elementor-product' ),
			'ai_search'    => __( 'Search trigger', 'wsp-elementor-product' ),
			'promo_bar'    => __( 'Promo bar', 'wsp-elementor-product' ),
			'spin_win'     => __( 'Spin-to-Win popup', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Page-type labels.
	 *
	 * @return array<string, string>
	 */
	private static function page_labels(): array {
		return array(
			'home'     => __( 'Home', 'wsp-elementor-product' ),
			'shop'     => __( 'Shop', 'wsp-elementor-product' ),
			'product'  => __( 'Product', 'wsp-elementor-product' ),
			'category' => __( 'Category', 'wsp-elementor-product' ),
			'cart'     => __( 'Cart', 'wsp-elementor-product' ),
			'checkout' => __( 'Checkout', 'wsp-elementor-product' ),
			'account'  => __( 'My Account', 'wsp-elementor-product' ),
			'search'   => __( 'Search results', 'wsp-elementor-product' ),
			'blog'     => __( 'Blog', 'wsp-elementor-product' ),
			'other'    => __( 'Other', 'wsp-elementor-product' ),
		);
	}

	/**
	 * Menu entry.
	 */
	public static function register_submenu(): void {
		if ( ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		add_submenu_page(
			Admin_Hub::MENU_SLUG,
			__( 'Display Rules', 'wsp-elementor-product' ),
			__( 'Display Rules', 'wsp-elementor-product' ),
			'manage_woocommerce',
			self::MENU_SLUG,
			array( __CLASS__, 'render_page' )
		);
	}

	/**
	 * Save.
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'wsp-elementor-product' ) );
		}
		check_admin_referer( self::ACTION );

		$rows = isset( $_POST['rules'] ) && is_array( $_POST['rules'] ) ? wp_unslash( $_POST['rules'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		foreach ( array_keys( self::surface_labels() ) as $surface ) {
			$raw = isset( $rows[ $surface ] ) && is_array( $rows[ $surface ] ) ? $rows[ $surface ] : array();

			$rules = array(
				'pages'    => sanitize_key( (string) ( $raw['pages'] ?? 'all' ) ),
				'match'    => array_map( 'sanitize_key', (array) ( $raw['match'] ?? array() ) ),
				'urls'     => array_map( 'sanitize_text_field', (array) ( $raw['urls'] ?? array() ) ),
				'not_urls' => array_map( 'sanitize_text_field', (array) ( $raw['not_urls'] ?? array() ) ),
				'devices'  => array_map( 'sanitize_key', (array) ( $raw['devices'] ?? array() ) ),
				'audience' => sanitize_key( (string) ( $raw['audience'] ?? 'everyone' ) ),
				'days'     => array_map( 'intval', (array) ( $raw['days'] ?? array( 0, 1, 2, 3, 4, 5, 6 ) ) ),
				'from'     => sanitize_text_field( (string) ( $raw['from'] ?? '' ) ),
				'to'       => sanitize_text_field( (string) ( $raw['to'] ?? '' ) ),
			);
			Display_Rules::save( $surface, $rules );
		}

		// The module master switches live next to the rules, because "off" and
		// "off for checkout" are the same question asked at two strengths.
		if ( class_exists( __NAMESPACE__ . '\\Admin_Hub' ) ) {
			Admin_Hub::set_feature_flags( isset( $_POST['features'] ) && is_array( $_POST['features'] ) ? array_map( 'sanitize_key', array_keys( wp_unslash( (array) $_POST['features'] ) ) ) : array() ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}

		wp_safe_redirect( add_query_arg( array( 'page' => self::MENU_SLUG, 'saved' => '1' ), admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * The screen.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$surfaces = self::surface_labels();
		$pages    = self::page_labels();
		$days     = array(
			1 => __( 'Mon', 'wsp-elementor-product' ),
			2 => __( 'Tue', 'wsp-elementor-product' ),
			3 => __( 'Wed', 'wsp-elementor-product' ),
			4 => __( 'Thu', 'wsp-elementor-product' ),
			5 => __( 'Fri', 'wsp-elementor-product' ),
			6 => __( 'Sat', 'wsp-elementor-product' ),
			0 => __( 'Sun', 'wsp-elementor-product' ),
		);

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Display Rules', 'wsp-elementor-product' ),
			__( 'Decide exactly where and when each surface appears. Nothing here is all-or-nothing: a chat bubble can be on the shop but not the checkout, on phones but not desktops, and only during opening hours.', 'wsp-elementor-product' ),
			__( 'Storefront', 'wsp-elementor-product' )
		);

		if ( isset( $_GET['saved'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Display rules saved.', 'wsp-elementor-product' ) . '</p></div>';
		}
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="wsp-suite-form">
			<input type="hidden" name="action" value="<?php echo esc_attr( self::ACTION ); ?>" />
			<?php wp_nonce_field( self::ACTION ); ?>

			<?php foreach ( $surfaces as $surface => $label ) : ?>
				<?php
				$r       = Display_Rules::rules( $surface );
				$enabled = ! class_exists( __NAMESPACE__ . '\\Admin_Hub' ) || Admin_Hub::is_feature_enabled( $surface );
				?>
				<section class="wsp-rule-card">
					<header class="wsp-rule-head">
						<h2><?php echo esc_html( $label ); ?></h2>
						<p class="wsp-rule-summary"><?php echo esc_html( Display_Rules::summary( $surface ) ); ?></p>
					</header>

					<div class="wsp-rule-body">
						<label class="wsp-suite-switch">
							<input type="checkbox" name="features[<?php echo esc_attr( $surface ); ?>]" value="yes" <?php checked( $enabled ); ?> />
							<span class="wsp-suite-switch-track" aria-hidden="true"></span>
							<span class="wsp-suite-switch-label"><?php esc_html_e( 'Module switched on', 'wsp-elementor-product' ); ?></span>
						</label>

						<div class="wsp-rule-grid">
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Page rule', 'wsp-elementor-product' ); ?></span>
								<select name="rules[<?php echo esc_attr( $surface ); ?>][pages]">
									<option value="all" <?php selected( $r['pages'], 'all' ); ?>><?php esc_html_e( 'Everywhere', 'wsp-elementor-product' ); ?></option>
									<option value="include" <?php selected( $r['pages'], 'include' ); ?>><?php esc_html_e( 'Only on the pages ticked below', 'wsp-elementor-product' ); ?></option>
									<option value="exclude" <?php selected( $r['pages'], 'exclude' ); ?>><?php esc_html_e( 'Everywhere except the pages ticked below', 'wsp-elementor-product' ); ?></option>
								</select>
							</label>

							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Audience', 'wsp-elementor-product' ); ?></span>
								<select name="rules[<?php echo esc_attr( $surface ); ?>][audience]">
									<option value="everyone" <?php selected( $r['audience'], 'everyone' ); ?>><?php esc_html_e( 'Everyone', 'wsp-elementor-product' ); ?></option>
									<option value="guests" <?php selected( $r['audience'], 'guests' ); ?>><?php esc_html_e( 'Guests only', 'wsp-elementor-product' ); ?></option>
									<option value="customers" <?php selected( $r['audience'], 'customers' ); ?>><?php esc_html_e( 'Logged-in customers only', 'wsp-elementor-product' ); ?></option>
								</select>
							</label>
						</div>

						<fieldset class="wsp-rule-chips">
							<legend><?php esc_html_e( 'Page types', 'wsp-elementor-product' ); ?></legend>
							<?php foreach ( $pages as $key => $plabel ) : ?>
								<label class="wsp-rule-chip">
									<input type="checkbox" name="rules[<?php echo esc_attr( $surface ); ?>][match][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $r['match'], true ) ); ?> />
									<span><?php echo esc_html( $plabel ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>

						<fieldset class="wsp-rule-chips">
							<legend><?php esc_html_e( 'Devices', 'wsp-elementor-product' ); ?></legend>
							<?php
							$device_labels = array(
								'desktop' => __( 'Desktop', 'wsp-elementor-product' ),
								'tablet'  => __( 'Tablet', 'wsp-elementor-product' ),
								'mobile'  => __( 'Phone', 'wsp-elementor-product' ),
							);
							foreach ( $device_labels as $key => $dlabel ) :
								?>
								<label class="wsp-rule-chip">
									<input type="checkbox" name="rules[<?php echo esc_attr( $surface ); ?>][devices][]" value="<?php echo esc_attr( $key ); ?>" <?php checked( in_array( $key, (array) $r['devices'], true ) ); ?> />
									<span><?php echo esc_html( $dlabel ); ?></span>
								</label>
							<?php endforeach; ?>
							<em class="wsp-suite-hint"><?php esc_html_e( 'Leave all unticked for every device.', 'wsp-elementor-product' ); ?></em>
						</fieldset>

						<fieldset class="wsp-rule-chips">
							<legend><?php esc_html_e( 'Days', 'wsp-elementor-product' ); ?></legend>
							<?php foreach ( $days as $num => $dlabel ) : ?>
								<label class="wsp-rule-chip">
									<input type="checkbox" name="rules[<?php echo esc_attr( $surface ); ?>][days][]" value="<?php echo esc_attr( (string) $num ); ?>" <?php checked( in_array( $num, array_map( 'intval', (array) $r['days'] ), true ) ); ?> />
									<span><?php echo esc_html( $dlabel ); ?></span>
								</label>
							<?php endforeach; ?>
						</fieldset>

						<div class="wsp-rule-grid">
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'From', 'wsp-elementor-product' ); ?></span>
								<input type="time" name="rules[<?php echo esc_attr( $surface ); ?>][from]" value="<?php echo esc_attr( (string) $r['from'] ); ?>" />
								<em class="wsp-suite-hint"><?php esc_html_e( 'Site time. Leave empty for no time limit.', 'wsp-elementor-product' ); ?></em>
							</label>
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'To', 'wsp-elementor-product' ); ?></span>
								<input type="time" name="rules[<?php echo esc_attr( $surface ); ?>][to]" value="<?php echo esc_attr( (string) $r['to'] ); ?>" />
							</label>
						</div>

						<div class="wsp-rule-grid">
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Only on URLs', 'wsp-elementor-product' ); ?></span>
								<textarea name="rules[<?php echo esc_attr( $surface ); ?>][urls]" rows="2" placeholder="/sale/*"><?php echo esc_textarea( implode( "\n", (array) $r['urls'] ) ); ?></textarea>
								<em class="wsp-suite-hint"><?php esc_html_e( 'One per line. * matches anything. Empty means no URL limit.', 'wsp-elementor-product' ); ?></em>
							</label>
							<label class="wsp-suite-field">
								<span class="wsp-suite-field-label"><?php esc_html_e( 'Never on URLs', 'wsp-elementor-product' ); ?></span>
								<textarea name="rules[<?php echo esc_attr( $surface ); ?>][not_urls]" rows="2" placeholder="/checkout/*"><?php echo esc_textarea( implode( "\n", (array) $r['not_urls'] ) ); ?></textarea>
							</label>
						</div>
					</div>
				</section>
			<?php endforeach; ?>

			<p class="wsp-suite-actions">
				<button type="submit" class="button button-primary"><?php esc_html_e( 'Save display rules', 'wsp-elementor-product' ); ?></button>
			</p>
		</form>
		<?php
		Suite_Util::footer();
	}
}
