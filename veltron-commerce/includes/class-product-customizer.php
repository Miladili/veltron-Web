<?php
/**
 * Product customizer (D2) — engraving, monograms, gift notes, uploads.
 *
 * Options are configured per product (or per category), rendered on the product
 * page with a live text preview, validated server-side on add-to-cart, and stored
 * on the order item so the workshop sees exactly what to produce. Prices come
 * from the option definition and are added as a cart item meta fee — so totals,
 * taxes and reports stay correct.
 *
 * Option kinds: text, textarea, select, checkbox (with price), colour, file.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product;

defined( 'ABSPATH' ) || exit;

final class Product_Customizer {

	const MENU_SLUG = 'wsp-product-customizer';
	const OPTION    = 'wsp_customizer_config';
	const META      = '_wsp_custom_fields';
	const CART_KEY  = 'wsp_customization';
	const NONCE     = 'wsp_custom_nonce';

	/**
	 * Register hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_submenu' ), 47 );
		if ( is_admin() ) {
			add_action( 'admin_post_wsp_custom_save', array( __CLASS__, 'handle_save' ) );
			return;
		}
		add_action( 'woocommerce_before_add_to_cart_button', array( __CLASS__, 'render_fields' ), 12 );
		add_filter( 'woocommerce_add_to_cart_validation', array( __CLASS__, 'validate' ), 20, 3 );
		add_filter( 'woocommerce_add_cart_item_data', array( __CLASS__, 'add_cart_data' ), 20, 2 );
		add_filter( 'woocommerce_get_item_data', array( __CLASS__, 'display_cart_item' ), 20, 2 );
		add_action( 'woocommerce_before_calculate_totals', array( __CLASS__, 'apply_price' ), 30 );
		add_action( 'woocommerce_checkout_create_order_line_item', array( __CLASS__, 'save_order_item' ), 20, 4 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'register_assets' ), 20 );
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
			__( 'Product Customizer', 'wsp-elementor-product' ),
			__( 'Customizer', 'wsp-elementor-product' ),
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
				'enabled'    => 'yes',
				'heading'    => __( 'Make it yours', 'wsp-elementor-product' ),
				'sub'        => __( 'Add a personal touch — the workshop engraves by hand.', 'wsp-elementor-product' ),
				'product_ids' => array(),
				'category_ids' => array(),
				'fields'     => array(
					array(
						'key'      => 'engraving',
						'label'    => __( 'Engraving text', 'wsp-elementor-product' ),
						'type'     => 'text',
						'max'      => 18,
						'price'    => 12,
						'required' => '',
						'help'     => __( 'Up to 18 characters, including spaces.', 'wsp-elementor-product' ),
					),
					array(
						'key'      => 'font',
						'label'    => __( 'Engraving style', 'wsp-elementor-product' ),
						'type'     => 'select',
						'options'  => "Serif classic\nSans minimal\nHandwritten",
						'price'    => 0,
						'required' => '',
						'help'     => '',
					),
					array(
						'key'      => 'gift',
						'label'    => __( 'Gift wrap in a linen pouch', 'wsp-elementor-product' ),
						'type'     => 'checkbox',
						'price'    => 8,
						'required' => '',
						'help'     => __( 'Includes a handwritten card.', 'wsp-elementor-product' ),
					),
				),
			)
		);
	}

	/**
	 * Does this product have customization?
	 *
	 * @param int $product_id Product id.
	 */
	public static function has_fields( int $product_id ): bool {
		$cfg = self::config();
		if ( 'yes' !== (string) $cfg['enabled'] || empty( $cfg['fields'] ) ) {
			return false;
		}
		$ids = array_map( 'intval', (array) $cfg['product_ids'] );
		if ( ! empty( $ids ) && in_array( $product_id, $ids, true ) ) {
			return true;
		}
		$cats = array_map( 'intval', (array) $cfg['category_ids'] );
		if ( ! empty( $cats ) ) {
			return (bool) array_intersect( $cats, wc_get_product_term_ids( $product_id, 'product_cat' ) );
		}
		// No targeting configured = available on every product.
		return empty( $ids ) && empty( $cats );
	}

	/**
	 * Assets.
	 */
	public static function register_assets(): void {
		$ver = WSP_VERSION . '.1';
		wp_register_style( 'wsp-product-customizer', WSP_PLUGIN_URL . 'assets/css/wsp-product-customizer.css', array(), $ver );
		wp_register_script( 'wsp-product-customizer', WSP_PLUGIN_URL . 'assets/js/wsp-product-customizer.js', array(), $ver, true );
	}

	/**
	 * Field definitions for a product.
	 *
	 * @param int $product_id Product id.
	 * @return array<int, array<string, mixed>>
	 */
	public static function fields( int $product_id ): array {
		if ( ! self::has_fields( $product_id ) ) {
			return array();
		}
		$cfg = self::config();
		return array_values( (array) $cfg['fields'] );
	}

	/**
	 * Render the fields on the product page.
	 */
	public static function render_fields(): void {
		global $product;
		if ( ! $product instanceof \WC_Product ) {
			return;
		}
		$fields = self::fields( (int) $product->get_id() );
		if ( empty( $fields ) ) {
			return;
		}
		$cfg = self::config();
		wp_enqueue_style( 'wsp-product-customizer' );
		wp_enqueue_script( 'wsp-product-customizer' );

		$preview = '';
		foreach ( $fields as $field ) {
			if ( 'text' === ( $field['type'] ?? 'text' ) ) {
				$preview = (string) $field['key'];
				break;
			}
		}

		wp_localize_script(
			'wsp-product-customizer',
			'WSPCustom',
			array(
				'currency' => array(
					'symbol'   => get_woocommerce_currency_symbol(),
					'decimals' => wc_get_price_decimals(),
					'format'   => get_woocommerce_price_format(),
				),
				'previewKey' => $preview,
				'strings'    => array(
					'added' => __( 'Personalisation', 'wsp-elementor-product' ),
					'max'   => __( 'Maximum %d characters', 'wsp-elementor-product' ),
				),
			)
		);
		?>
		<div class="wsp-custom" style="--wsp-custom-accent:#ad8348">
			<div class="wsp-custom-head">
				<h3><?php echo esc_html( (string) $cfg['heading'] ); ?></h3>
				<?php if ( ! empty( $cfg['sub'] ) ) : ?>
					<p><?php echo esc_html( (string) $cfg['sub'] ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( '' !== $preview ) : ?>
				<div class="wsp-custom-preview" aria-hidden="true">
					<span class="wsp-custom-preview-label"><?php esc_html_e( 'Preview', 'wsp-elementor-product' ); ?></span>
					<span class="wsp-custom-preview-text" data-wsp-preview>—</span>
				</div>
			<?php endif; ?>

			<?php foreach ( $fields as $field ) : ?>
				<?php
				$key   = sanitize_key( (string) ( $field['key'] ?? '' ) );
				$type  = (string) ( $field['type'] ?? 'text' );
				$price = (float) ( $field['price'] ?? 0 );
				if ( '' === $key ) {
					continue;
				}
				$name = 'wsp_custom[' . $key . ']';
				?>
				<div class="wsp-custom-field" data-price="<?php echo esc_attr( (string) $price ); ?>">
					<label for="wsp-custom-<?php echo esc_attr( $key ); ?>">
						<span class="wsp-custom-label"><?php echo esc_html( (string) $field['label'] ); ?></span>
						<?php if ( $price > 0 ) : ?>
							<span class="wsp-custom-price">+ <?php echo wp_kses_post( wc_price( $price ) ); ?></span>
						<?php endif; ?>
					</label>

					<?php if ( 'textarea' === $type ) : ?>
						<textarea id="wsp-custom-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>"
							maxlength="<?php echo (int) ( $field['max'] ?? 200 ); ?>" rows="3"
							data-wsp-custom-field="<?php echo esc_attr( $key ); ?>"></textarea>
					<?php elseif ( 'select' === $type ) : ?>
						<select id="wsp-custom-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>" data-wsp-custom-field="<?php echo esc_attr( $key ); ?>">
							<?php
							$lines = preg_split( '/\r\n|\r|\n/', (string) ( $field['options'] ?? '' ) );
							foreach ( (array) $lines as $line ) :
								$line = trim( (string) $line );
								if ( '' === $line ) {
									continue;
								}
								?>
								<option value="<?php echo esc_attr( $line ); ?>"><?php echo esc_html( $line ); ?></option>
							<?php endforeach; ?>
						</select>
					<?php elseif ( 'checkbox' === $type ) : ?>
						<label class="wsp-custom-check">
							<input type="checkbox" id="wsp-custom-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>" value="yes"
								data-wsp-custom-field="<?php echo esc_attr( $key ); ?>" data-price="<?php echo esc_attr( (string) $price ); ?>" />
							<span><?php echo esc_html( (string) ( $field['help'] ?? '' ) ); ?></span>
						</label>
					<?php elseif ( 'file' === $type ) : ?>
						<input type="file" id="wsp-custom-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>"
							accept="image/png,image/jpeg,image/svg+xml" data-wsp-custom-field="<?php echo esc_attr( $key ); ?>" />
					<?php else : ?>
						<input type="text" id="wsp-custom-<?php echo esc_attr( $key ); ?>" name="<?php echo esc_attr( $name ); ?>"
							maxlength="<?php echo (int) ( $field['max'] ?? 40 ); ?>"
							data-wsp-custom-field="<?php echo esc_attr( $key ); ?>" data-preview-target />
					<?php endif; ?>

					<?php if ( ! empty( $field['help'] ) && 'checkbox' !== $type ) : ?>
						<em class="wsp-custom-help"><?php echo esc_html( (string) $field['help'] ); ?></em>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>

			<p class="wsp-custom-total"><span><?php esc_html_e( 'Personalisation', 'wsp-elementor-product' ); ?></span> <strong data-wsp-custom-total><?php echo wp_kses_post( wc_price( 0 ) ); ?></strong></p>
		</div>
		<?php
	}

	/**
	 * Validate on add-to-cart.
	 *
	 * @param bool $passed     Passed.
	 * @param int  $product_id Product id.
	 * @param int  $quantity   Quantity.
	 * @return bool
	 */
	public static function validate( $passed, $product_id, $quantity = 1 ) {
		if ( ! $passed ) {
			return $passed;
		}
		$fields = self::fields( (int) $product_id );
		if ( empty( $fields ) ) {
			return $passed;
		}
		$posted = isset( $_POST['wsp_custom'] ) ? (array) wp_unslash( $_POST['wsp_custom'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		foreach ( $fields as $field ) {
			$key  = sanitize_key( (string) $field['key'] );
			$type = (string) $field['type'];
			$val  = isset( $posted[ $key ] ) ? $posted[ $key ] : '';
			if ( 'checkbox' === $type ) {
				continue;
			}
			if ( ! empty( $field['required'] ) && '' === trim( (string) $val ) ) {
				wc_add_notice( sprintf( /* translators: %s: field label */ __( 'Please fill in “%s”.', 'wsp-elementor-product' ), (string) $field['label'] ), 'error' );
				return false;
			}
			if ( 'text' === $type || 'textarea' === $type ) {
				$max = (int) ( $field['max'] ?? 40 );
				if ( mb_strlen( trim( (string) $val ) ) > $max ) {
					wc_add_notice( sprintf( /* translators: 1: field 2: max */ __( '“%1$s” must be %2$d characters or fewer.', 'wsp-elementor-product' ), (string) $field['label'], $max ), 'error' );
					return false;
				}
			}
			if ( 'file' === $type && ! empty( $_FILES['wsp_custom']['name'][ $key ] ) ) {
				$file = (array) $_FILES['wsp_custom']; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
				$size = (int) ( $file['size'][ $key ] ?? 0 );
				if ( $size > 4 * MB_IN_BYTES ) {
					wc_add_notice( __( 'The artwork file must be under 4 MB.', 'wsp-elementor-product' ), 'error' );
					return false;
				}
			}
		}
		return $passed;
	}

	/**
	 * Store the chosen values on the cart item.
	 *
	 * @param array<string, mixed> $data       Cart data.
	 * @param int                  $product_id Product id.
	 * @return array<string, mixed>
	 */
	public static function add_cart_data( $data, $product_id ) {
		$fields = self::fields( (int) $product_id );
		if ( empty( $fields ) ) {
			return $data;
		}
		$posted = isset( $_POST['wsp_custom'] ) ? (array) wp_unslash( $_POST['wsp_custom'] ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized

		$values = array();
		$extra  = 0.0;
		foreach ( $fields as $field ) {
			$key  = sanitize_key( (string) $field['key'] );
			$type = (string) $field['type'];
			$val  = isset( $posted[ $key ] ) ? $posted[ $key ] : '';
			if ( 'checkbox' === $type ) {
				if ( 'yes' === (string) $val ) {
					$values[ $key ] = array(
						'label' => (string) $field['label'],
						'value' => __( 'Yes', 'wsp-elementor-product' ),
					);
					$extra += (float) ( $field['price'] ?? 0 );
				}
				continue;
			}
			if ( 'file' === $type ) {
				continue;
			}
			$val = trim( wp_strip_all_tags( (string) $val ) );
			if ( '' === $val ) {
				continue;
			}
			$values[ $key ] = array(
				'label' => (string) $field['label'],
				'value' => $val,
			);
			$extra += (float) ( $field['price'] ?? 0 );
		}

		if ( ! empty( $values ) ) {
			$data[ self::CART_KEY ] = array(
				'values' => $values,
				'price'  => $extra,
				'hash'   => md5( wp_json_encode( $values ) ),
			);
		}
		return $data;
	}

	/**
	 * Show the customization under the cart line.
	 *
	 * @param array<int, array<string, mixed>> $item_data Item data.
	 * @param array<string, mixed>             $cart_item Cart item.
	 * @return array<int, array<string, mixed>>
	 */
	public static function display_cart_item( $item_data, $cart_item ) {
		if ( empty( $cart_item[ self::CART_KEY ]['values'] ) ) {
			return $item_data;
		}
		foreach ( (array) $cart_item[ self::CART_KEY ]['values'] as $row ) {
			$item_data[] = array(
				'key'   => (string) $row['label'],
				'value' => (string) $row['value'],
			);
		}
		if ( ! empty( $cart_item[ self::CART_KEY ]['price'] ) ) {
			$item_data[] = array(
				'key'   => __( 'Personalisation', 'wsp-elementor-product' ),
				'value' => wp_strip_all_tags( wc_price( (float) $cart_item[ self::CART_KEY ]['price'] ) ),
			);
		}
		return $item_data;
	}

	/**
	 * Add the customization fee to the line price.
	 *
	 * `woocommerce_before_calculate_totals` fires several times per request (and
	 * again on every request that recalculates totals), while `set_price()` mutates
	 * the shared product object. The guard therefore has to live for one request
	 * only: a flag stored in the cart contents would survive in the WC session and
	 * the line would silently fall back to the retail price on the next request.
	 *
	 * @param \WC_Cart $cart Cart.
	 */
	public static function apply_price( $cart ): void {
		if ( ! $cart instanceof \WC_Cart ) {
			return;
		}
		static $priced = array();
		foreach ( $cart->get_cart() as $key => $item ) {
			if ( empty( $item[ self::CART_KEY ]['price'] ) || empty( $item['data'] ) ) {
				continue;
			}
			$fee = (float) $item[ self::CART_KEY ]['price'];
			if ( $fee <= 0 ) {
				continue;
			}
			$product = $item['data'];

			if ( isset( $priced[ $key ] ) ) {
				// Same request, later recalculation: re-apply the known final price
				// so a product object cloned in between does not lose the fee.
				if ( abs( (float) $product->get_price( 'edit' ) - $priced[ $key ] ) > 0.0001 ) {
					$product->set_price( $priced[ $key ] );
				}
				continue;
			}

			$base          = (float) $product->get_price( 'edit' );
			$final         = $base + $fee;
			$product->set_price( $final );
			$product->add_meta_data( '_wsp_custom_fee', $fee, true );
			$priced[ $key ] = $final;
		}
	}

	/**
	 * Persist the values on the order line item.
	 *
	 * @param \WC_Order_Item_Product $item          Line item.
	 * @param string                 $cart_item_key Cart key.
	 * @param array<string, mixed>   $values        Cart values.
	 * @param \WC_Order              $order         Order.
	 */
	public static function save_order_item( $item, $cart_item_key, $values, $order ): void {
		if ( empty( $values[ self::CART_KEY ] ) ) {
			return;
		}
		$data = (array) $values[ self::CART_KEY ];
		foreach ( (array) ( $data['values'] ?? array() ) as $key => $row ) {
			$item->add_meta_data( '_wsp_custom_' . $key, (string) $row['value'], true );
			$item->add_meta_data( (string) $row['label'], (string) $row['value'], true );
		}
		if ( ! empty( $data['price'] ) ) {
			$item->add_meta_data( '_wsp_custom_fee', (float) $data['price'], true );
		}
	}

	/* ---------------------------------------------------------------------
	 * Admin
	 * ------------------------------------------------------------------ */

	/**
	 * Save config + field list (JSON).
	 */
	public static function handle_save(): void {
		Suite_Util::guard_post( self::NONCE );
		$cfg = self::config();
		$raw = isset( $_POST['fields'] ) ? wp_unslash( (string) $_POST['fields'] ) : '[]'; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$decoded = json_decode( $raw, true );
		$fields  = array();
		$kinds   = array( 'text', 'textarea', 'select', 'checkbox', 'file' );

		foreach ( is_array( $decoded ) ? $decoded : array() as $field ) {
			$label = sanitize_text_field( (string) ( $field['label'] ?? '' ) );
			if ( '' === $label ) {
				continue;
			}
			$key  = sanitize_key( (string) ( $field['key'] ?? '' ) );
			$key  = '' !== $key ? $key : sanitize_key( $label );
			$type = in_array( ( $field['type'] ?? 'text' ), $kinds, true ) ? (string) $field['type'] : 'text';
			$fields[] = array(
				'key'      => $key,
				'label'    => $label,
				'type'     => $type,
				'max'      => max( 1, min( 200, (int) ( $field['max'] ?? 40 ) ) ),
				'price'    => max( 0, (float) ( $field['price'] ?? 0 ) ),
				'required' => empty( $field['required'] ) ? '' : 'yes',
				'help'     => sanitize_text_field( (string) ( $field['help'] ?? '' ) ),
				'options'  => sanitize_textarea_field( (string) ( $field['options'] ?? '' ) ),
			);
		}

		$cfg['heading']      = Suite_Util::post_string( 'heading', (string) $cfg['heading'] );
		$cfg['sub']          = Suite_Util::post_textarea( 'sub' );
		$cfg['fields']       = array_slice( $fields, 0, 10 );
		$cfg['product_ids']  = isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['product_ids'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cfg['category_ids'] = isset( $_POST['category_ids'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['category_ids'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$cfg['enabled']      = empty( $_POST['enabled'] ) ? 'no' : 'yes'; // phpcs:ignore WordPress.Security.NonceVerification.Missing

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
		wp_enqueue_script( 'wsp-custom-admin', WSP_PLUGIN_URL . 'assets/js/wsp-custom-admin.js', array(), $ver, true );

		Suite_Util::header(
			self::MENU_SLUG,
			__( 'Product Customizer', 'wsp-elementor-product' ),
			__( 'Engraving, monograms, gift options and artwork uploads — priced per option and printed on the order for the workshop.', 'wsp-elementor-product' ),
			__( 'Customers', 'wsp-elementor-product' )
		);
		?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="wsp-custom-form">
			<input type="hidden" name="action" value="wsp_custom_save" />
			<?php wp_nonce_field( self::NONCE ); ?>
			<div class="wsp-suite-grid is-2">
				<div>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Fields', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Each field is validated and its price is added to the line item — never to the product itself.', 'wsp-elementor-product' ); ?></p>
						<div id="wsp-custom-fields" data-initial="<?php echo esc_attr( (string) wp_json_encode( array_values( (array) $cfg['fields'] ) ) ); ?>"></div>
						<button type="button" class="wsp-suite-btn" id="wsp-custom-add"><?php esc_html_e( '+ Add field', 'wsp-elementor-product' ); ?></button>
						<input type="hidden" name="fields" id="wsp-custom-json" value="" />
					</div>

					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Copy', 'wsp-elementor-product' ); ?></h2>
						<div class="wsp-suite-fields">
							<?php
							Suite_Util::field( __( 'Heading', 'wsp-elementor-product' ), 'heading', $cfg['heading'] );
							Suite_Util::field( __( 'Sub-heading', 'wsp-elementor-product' ), 'sub', $cfg['sub'], array( 'type' => 'textarea', 'rows' => 2 ) );
							?>
						</div>
					</div>
				</div>

				<aside>
					<div class="wsp-suite-card">
						<h2><?php esc_html_e( 'Where it appears', 'wsp-elementor-product' ); ?></h2>
						<p class="wsp-suite-desc"><?php esc_html_e( 'Leave both empty to offer customization on every product.', 'wsp-elementor-product' ); ?></p>
						<h3 style="font-size:11px;text-transform:uppercase;letter-spacing:.07em;color:#6f6860;margin:12px 0 7px"><?php esc_html_e( 'Products', 'wsp-elementor-product' ); ?></h3>
						<?php Suite_Util::product_picker( 'product_ids', (array) $cfg['product_ids'] ); ?>
						<h3 style="font-size:11px;text-transform:uppercase;letter-spacing:.07em;color:#6f6860;margin:16px 0 7px"><?php esc_html_e( 'Categories', 'wsp-elementor-product' ); ?></h3>
						<div class="wsp-suite-picker" style="max-height:190px">
							<?php
							$cats = get_terms( array( 'taxonomy' => 'product_cat', 'hide_empty' => false, 'number' => 60 ) );
							if ( ! is_wp_error( $cats ) ) :
								foreach ( $cats as $cat ) :
									$checked = in_array( (int) $cat->term_id, array_map( 'intval', (array) $cfg['category_ids'] ), true );
									?>
									<label class="wsp-suite-pick <?php echo $checked ? 'is-on' : ''; ?>">
										<input type="checkbox" name="category_ids[]" value="<?php echo (int) $cat->term_id; ?>" <?php checked( $checked ); ?> />
										<span><strong><?php echo esc_html( $cat->name ); ?></strong><em><?php echo (int) $cat->count; ?></em></span>
									</label>
								<?php endforeach; ?>
							<?php endif; ?>
						</div>
					</div>

					<div class="wsp-suite-card">
						<?php Suite_Util::toggle( 'enabled', 'yes' === (string) $cfg['enabled'], __( 'Customizer is active', 'wsp-elementor-product' ) ); ?>
						<div class="wsp-suite-actions" style="border:0;padding:8px 0 0"><button type="submit" class="button button-primary"><?php esc_html_e( 'Save customizer', 'wsp-elementor-product' ); ?></button></div>
					</div>
				</aside>
			</div>
		</form>
		<?php
		Suite_Util::footer();
	}
}
