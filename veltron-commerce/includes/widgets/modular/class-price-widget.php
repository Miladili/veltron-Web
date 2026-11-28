<?php
/**
 * Modular Elementor Widget: Live Product Price, Savings Badge, Stock & Inline Notice / Coupon Promo.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Live Product Price & Savings Widget.
 */
class Price_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_price';
	}

	public function get_title(): string {
		return __( 'Product Price, Savings & Promo', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-price wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'price', 'discount', 'sale', 'coupon', 'notice', 'stock', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$icon_options = array(
			'tag'      => __( 'Discount Tag', 'wsp-elementor-product' ),
			'info'     => __( 'Info Circle', 'wsp-elementor-product' ),
			'sparkles' => __( 'Sparkles', 'wsp-elementor-product' ),
			'shield'   => __( 'Verified Shield', 'wsp-elementor-product' ),
			'truck'    => __( 'Fast Delivery', 'wsp-elementor-product' ),
			'clock'    => __( 'Limited Time', 'wsp-elementor-product' ),
			'none'     => __( 'No Icon', 'wsp-elementor-product' ),
		);

		$this->start_controls_section(
			'section_price_content',
			array(
				'label' => __( 'Price, Stock, Inline Notice & Coupon', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_save_pill',
			array(
				'label'        => __( 'Show "You Save" Pill on Sale', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_stock_badge',
			array(
				'label'        => __( 'Show Live Stock Pill', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_short_desc',
			array(
				'label'        => __( 'Show Short Description Inside Card', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'notice_inline_price',
			array(
				'label'       => __( 'Inline Price Notice (Before or After Price)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. VAT included · Official guarantee', 'wsp-elementor-product' ),
				'separator'   => 'before',
			)
		);

		$this->add_control(
			'notice_inline_price_pos',
			array(
				'label'     => __( 'Inline Notice Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'after',
				'options'   => array(
					'before' => __( 'Before Price', 'wsp-elementor-product' ),
					'after'  => __( 'After Price', 'wsp-elementor-product' ),
				),
				'condition' => array( 'notice_inline_price!' => '' ),
			)
		);

		$this->add_control(
			'notice_inline_price_icon',
			array(
				'label'     => __( 'Inline Notice Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'tag',
				'options'   => $icon_options,
				'condition' => array( 'notice_inline_price!' => '' ),
			)
		);

		$this->add_control(
			'notice_before_price',
			array(
				'label'       => __( 'Notice Above Price', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Member exclusive rate', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_after_price',
			array(
				'label'       => __( 'Notice Below Price', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Ships today when ordered before 4 PM', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'info_notice_style',
			array(
				'label'   => __( 'Notice Style', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'pill',
				'options' => array(
					'pill'            => __( 'Soft Luxury Pill', 'wsp-elementor-product' ),
					'soft_bar'        => __( 'Editorial Full Bar', 'wsp-elementor-product' ),
					'glass_tag'       => __( 'Frosted Glass Tag', 'wsp-elementor-product' ),
					'bordered_accent' => __( 'Left Accent Bordered Strip', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'show_coupon_promo',
			array(
				'label'        => __( 'Smart WooCommerce Coupon Promo (Auto Rule Check)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'coupon_promo_position',
			array(
				'label'     => __( 'Coupon Placement', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'after_price',
				'options'   => array(
					'after_price'  => __( 'Directly Below Price', 'wsp-elementor-product' ),
					'inline_price' => __( 'Inline Next to Price', 'wsp-elementor-product' ),
					'before_price' => __( 'Above Price', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_coupon_promo' => 'yes' ),
			)
		);

		$this->add_control(
			'coupon_promo_template',
			array(
				'label'       => __( 'Coupon Message Template', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Get {amount} off with code {code}', 'wsp-elementor-product' ),
				'condition'   => array( 'show_coupon_promo' => 'yes' ),
			)
		);

		$this->add_control(
			'coupon_promo_auto_copy',
			array(
				'label'        => __( 'Click Code Chip to Copy', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_coupon_promo' => 'yes' ),
			)
		);

		$this->add_control(
			'show_loyalty_earn_badge',
			array(
				'label'        => __( 'Show Loyalty Points Earn Badge', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'bento_card'       => __( 'Bento Price Card', 'wsp-elementor-product' ),
				'minimal_inline'   => __( 'Minimal Clean Inline', 'wsp-elementor-product' ),
				'highlight_banner' => __( 'Soft Tinted Highlight', 'wsp-elementor-product' ),
				'dark_luxe'        => __( 'Dark Contrast Luxe', 'wsp-elementor-product' ),
			),
			'bento_card'
		);

		$this->start_controls_section(
			'section_price_style',
			array(
				'label' => __( 'Price & Promo Typography / Colors', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'price_typography',
				'selector' => '{{WRAPPER}} .wsp-price-html',
			)
		);

		$this->add_control(
			'price_color',
			array(
				'label'     => __( 'Active Price Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-price-html, {{WRAPPER}} .wsp-price-html ins' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'old_price_color',
			array(
				'label'     => __( 'Regular Strikethrough Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-price-html del' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'save_pill_bg',
			array(
				'label'     => __( 'Savings Pill Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-save-pill' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				$initial_selection = $product->is_type( 'variable' ) ? Woodmart_Compat::get_initial_variation_selection( $product, true ) : array( 'variation' => null );
				$initial_variation = ( $initial_selection['variation'] instanceof \WC_Product_Variation ) ? $initial_selection['variation'] : null;

				$default_price_html = (string) $product->get_price_html();
				$active_price_html  = ( $initial_variation && '' !== (string) $initial_variation->get_price_html() )
					? (string) $initial_variation->get_price_html()
					: $default_price_html;

				$sale_target = $initial_variation ? $initial_variation : ( ! $product->is_type( 'variable' ) ? $product : null );
				$show_save   = 'yes' === ( $settings['show_save_pill'] ?? 'yes' );
				$show_stock  = 'yes' === ( $settings['show_stock_badge'] ?? 'yes' );
				$show_short  = 'yes' === ( $settings['show_short_desc'] ?? '' );

				$notice_style  = (string) ( $settings['info_notice_style'] ?? 'pill' );
				$coupon_pos    = (string) ( $settings['coupon_promo_position'] ?? 'after_price' );
				$coupon_badge  = Plugin::render_coupon_promo_badge( $product, $settings );
				$inline_pos    = (string) ( $settings['notice_inline_price_pos'] ?? 'after' );
				$inline_notice = Plugin::render_info_notice(
					(string) ( $settings['notice_inline_price'] ?? '' ),
					array(
						'style' => $notice_style,
						'icon'  => (string) ( $settings['notice_inline_price_icon'] ?? 'tag' ),
						'class' => 'wsp-notice-inline-price',
					)
				);
				$before_notice = Plugin::render_info_notice( (string) ( $settings['notice_before_price'] ?? '' ), array( 'style' => $notice_style, 'icon' => 'clock', 'class' => 'wsp-notice-slot wsp-notice-before-price' ) );
				$after_notice  = Plugin::render_info_notice( (string) ( $settings['notice_after_price'] ?? '' ), array( 'style' => $notice_style, 'icon' => 'info', 'class' => 'wsp-notice-slot wsp-notice-after-price' ) );
				?>
				<div class="wsp-bento-price-card">
					<?php
					if ( '' !== $before_notice ) {
						echo $before_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					if ( 'before_price' === $coupon_pos && '' !== $coupon_badge ) {
						echo $coupon_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>
					<div class="wsp-price-stock-row">
						<div class="wsp-price-wrap wsp-hero-price">
							<?php
							if ( 'before' === $inline_pos && '' !== $inline_notice ) {
								echo $inline_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
							?>
							<div class="price wsp-price-html" data-default-price="<?php echo esc_attr( $default_price_html ); ?>"><?php echo wp_kses_post( $active_price_html ); ?></div>
							<?php if ( $show_save && $sale_target && $sale_target->is_on_sale() ) : ?>
								<?php
								$reg  = (float) $sale_target->get_regular_price();
								$sale = (float) $sale_target->get_sale_price();
								if ( $reg > $sale && $sale > 0 ) :
									$save     = $reg - $sale;
									$save_pct = (int) round( ( $save / $reg ) * 100 );
									?>
									<span class="wsp-save-pill">
										<?php
										if ( $save_pct > 0 ) {
											echo esc_html( '-' . $save_pct . '% · ' );
										}
										printf(
											/* translators: %s: formatted savings price */
											esc_html__( 'You save %s', 'wsp-elementor-product' ),
											wp_kses_post( wc_price( $save ) )
										);
										?>
									</span>
								<?php endif; ?>
							<?php endif; ?>
							<?php
							if ( 'after' === $inline_pos && '' !== $inline_notice ) {
								echo $inline_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
							if ( 'inline_price' === $coupon_pos && '' !== $coupon_badge ) {
								echo $coupon_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
							}
							?>
						</div>

						<?php if ( $show_stock ) : ?>
							<?php
							$stock_target = $initial_variation ? $initial_variation : $product;
							$in_stock     = $stock_target->is_in_stock();
							$qty          = ( ! $stock_target->is_type( 'variable' ) && $stock_target->managing_stock() ) ? $stock_target->get_stock_quantity() : null;
							$stock_cls    = $in_stock ? ( null !== $qty && $qty > 0 && $qty <= 5 ? 'is-low' : 'is-in' ) : 'is-out';
							if ( ! $in_stock ) {
								$stock_txt = __( 'Out of Stock', 'wsp-elementor-product' );
							} elseif ( null !== $qty && $qty > 0 ) {
								$stock_txt = sprintf( __( '%d in stock', 'wsp-elementor-product' ), (int) $qty );
							} else {
								$stock_txt = __( 'In Stock & Ready to Ship', 'wsp-elementor-product' );
							}
							?>
							<div class="wsp-price-stock-slot">
								<span class="wsp-stock-pill <?php echo esc_attr( $stock_cls ); ?>" data-default-class="<?php echo esc_attr( $stock_cls ); ?>" data-default-text="<?php echo esc_attr( $stock_txt ); ?>">
									<span class="wsp-stock-dot" aria-hidden="true"></span>
									<span class="wsp-stock-text"><?php echo esc_html( $stock_txt ); ?></span>
								</span>
							</div>
						<?php endif; ?>
					</div>

					<?php
					if ( '' !== $after_notice ) {
						echo $after_notice; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					if ( 'after_price' === $coupon_pos && '' !== $coupon_badge ) {
						echo $coupon_badge; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					if ( 'yes' === ( $settings['show_loyalty_earn_badge'] ?? 'yes' ) && class_exists( '\WSP_Elementor_Product\Loyalty_Points' ) ) {
						echo \WSP_Elementor_Product\Loyalty_Points::render_product_earn_badge( $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
					}
					?>

					<?php if ( $show_short && $product->get_short_description() ) : ?>
						<div class="wsp-short-desc">
							<?php echo wp_kses_post( wpautop( $product->get_short_description() ) ); ?>
						</div>
					<?php endif; ?>
				</div>
				<?php
			}
		);
	}
}
