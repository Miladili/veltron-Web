<?php
/**
 * Modular Elementor Widget: Trust Guarantees Strip, Wishlist, Share & Size Guide.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Polylang_Compat;
use WSP_Elementor_Product\Woodmart_Compat;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Trust Guarantees & Secondary Actions Widget.
 */
class Trust_Actions_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_trust_actions';
	}

	public function get_title(): string {
		return __( 'Trust Badges, Wishlist & Share', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-check-circle-o wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'trust', 'badges', 'guarantee', 'wishlist', 'share', 'size guide', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_trust_content',
			array(
				'label' => __( 'Trust Strip & Secondary Actions', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_secondary_actions',
			array(
				'label'        => __( 'Show Wishlist, Share & Size Guide Row', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_wishlist',
			array(
				'label'        => __( 'Show Wishlist Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_secondary_actions' => 'yes' ),
			)
		);

		$this->add_control(
			'show_share',
			array(
				'label'        => __( 'Show Share & Copy Link Actions', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_secondary_actions' => 'yes' ),
			)
		);

		$this->add_control(
			'show_size_guide',
			array(
				'label'        => __( 'Show Size Guide Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_secondary_actions' => 'yes' ),
			)
		);

		$this->add_control(
			'size_guide_content',
			array(
				'label'       => __( 'Fallback Custom Size Guide HTML', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::WYSIWYG,
				'default'     => '',
				'description' => __( 'Used if no theme Size Guide is assigned to the product.', 'wsp-elementor-product' ),
				'condition'   => array(
					'show_secondary_actions' => 'yes',
					'show_size_guide'        => 'yes',
				),
			)
		);

		$this->add_control(
			'show_trust_badges',
			array(
				'label'        => __( 'Show Trust Guarantee Badges', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$repeater = new Repeater();
		$repeater->add_control(
			'icon_type',
			array(
				'label'   => __( 'Icon', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'shield',
				'options' => array(
					'shield'  => __( 'Warranty Shield', 'wsp-elementor-product' ),
					'truck'   => __( 'Express Delivery', 'wsp-elementor-product' ),
					'refresh' => __( 'Easy Returns', 'wsp-elementor-product' ),
					'card'    => __( 'Secure Payment', 'wsp-elementor-product' ),
					'support' => __( '24/7 Support', 'wsp-elementor-product' ),
				),
			)
		);
		$repeater->add_control(
			'title',
			array(
				'label'   => __( 'Badge Title', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( '100% Authentic Guarantee', 'wsp-elementor-product' ),
			)
		);
		$repeater->add_control(
			'subtitle',
			array(
				'label'   => __( 'Badge Subtitle', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Verified original quality & support', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'trust_badges',
			array(
				'label'       => __( 'Trust Badges', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'default'     => array(
					array(
						'icon_type' => 'truck',
						'title'     => __( 'Fast Insured Delivery', 'wsp-elementor-product' ),
						'subtitle'  => __( 'Tracked doorstep dispatch within 24h', 'wsp-elementor-product' ),
					),
					array(
						'icon_type' => 'shield',
						'title'     => __( 'Official Authenticity', 'wsp-elementor-product' ),
						'subtitle'  => __( 'Inspected & backed by full warranty', 'wsp-elementor-product' ),
					),
					array(
						'icon_type' => 'refresh',
						'title'     => __( 'Effortless Returns', 'wsp-elementor-product' ),
						'subtitle'  => __( 'Hassle-free 14-day exchange policy', 'wsp-elementor-product' ),
					),
					array(
						'icon_type' => 'card',
						'title'     => __( 'Encrypted Checkout', 'wsp-elementor-product' ),
						'subtitle'  => __( 'SSL protected payment gateways', 'wsp-elementor-product' ),
					),
				),
				'title_field' => '{{{ title }}}',
				'condition'   => array( 'show_trust_badges' => 'yes' ),
			)
		);

		$this->add_responsive_control(
			'trust_columns',
			array(
				'label'          => __( 'Trust Grid Columns', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '2',
				'tablet_default' => '2',
				'mobile_default' => '1',
				'options'        => array(
					'1' => __( '1 Column', 'wsp-elementor-product' ),
					'2' => __( '2 Columns', 'wsp-elementor-product' ),
					'3' => __( '3 Columns', 'wsp-elementor-product' ),
					'4' => __( '4 Columns', 'wsp-elementor-product' ),
				),
				'selectors'      => array(
					'{{WRAPPER}} .wsp-trust-strip' => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr)); display: grid;',
				),
				'condition'      => array( 'show_trust_badges' => 'yes' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'clean_cards'   => __( 'Bento Trust Cards', 'wsp-elementor-product' ),
				'inline_strip'  => __( 'Compact Horizontal Strip', 'wsp-elementor-product' ),
				'minimal_icons' => __( 'Borderless Minimal Icons', 'wsp-elementor-product' ),
				'outlined_grid' => __( 'Crisp Outlined Grid', 'wsp-elementor-product' ),
			),
			'clean_cards'
		);

		$this->start_controls_section(
			'section_trust_style',
			array(
				'label' => __( 'Trust Badges & Actions Style', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'trust_title_typography',
				'selector' => '{{WRAPPER}} .wsp-trust-title, {{WRAPPER}} .wsp-wishlist-btn, {{WRAPPER}} .wsp-share-btn',
			)
		);

		$this->add_control(
			'trust_icon_color',
			array(
				'label'     => __( 'Trust Icon Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-trust-icon' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'trust_item_bg',
			array(
				'label'     => __( 'Badge Item Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-trust-item' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				$show_sec      = 'yes' === ( $settings['show_secondary_actions'] ?? 'yes' );
				$show_wishlist = $show_sec && 'yes' === ( $settings['show_wishlist'] ?? 'yes' );
				$show_share    = $show_sec && 'yes' === ( $settings['show_share'] ?? 'yes' );
				$show_sg       = $show_sec && 'yes' === ( $settings['show_size_guide'] ?? 'yes' );

				$size_guide_data = null;
				if ( $show_sg ) {
					$size_guide_data = Woodmart_Compat::get_woodmart_size_guide( $product );
					if ( ! $size_guide_data && ! empty( $settings['size_guide_content'] ) ) {
						$size_guide_data = array(
							'title' => __( 'Size Guide', 'wsp-elementor-product' ),
							'html'  => wp_kses_post( $settings['size_guide_content'] ),
						);
					}
				}

				if ( $show_wishlist || $show_share || $size_guide_data ) :
					?>
					<div class="wsp-secondary-actions wsp-mod-secondary-actions">
						<div class="wsp-sec-left">
							<?php if ( $show_wishlist ) : ?>
								<button type="button" class="wsp-wishlist-btn" data-product-id="<?php echo esc_attr( (string) $product->get_id() ); ?>" aria-pressed="false">
									<svg class="wsp-heart-svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
									<span class="wsp-wishlist-text"><?php esc_html_e( 'Add to Wishlist', 'wsp-elementor-product' ); ?></span>
								</button>
							<?php endif; ?>

							<?php if ( $size_guide_data ) : ?>
								<button type="button" class="wsp-size-guide-trigger">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 6H3a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h18a2 2 0 0 0 2-2V8a2 2 0 0 0-2-2z"></path><line x1="7" y1="6" x2="7" y2="11"></line><line x1="12" y1="6" x2="12" y2="10"></line><line x1="17" y1="6" x2="17" y2="11"></line></svg>
									<span><?php echo esc_html( $size_guide_data['title'] ); ?></span>
								</button>
							<?php endif; ?>
						</div>

						<?php if ( $show_share ) : ?>
							<div class="wsp-share-wrap">
								<button type="button" class="wsp-share-btn wsp-copy-link-btn" data-url="<?php echo esc_url( $product->get_permalink() ); ?>" data-title="<?php echo esc_attr( $product->get_name() ); ?>">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="18" cy="5" r="3"></circle><circle cx="6" cy="12" r="3"></circle><circle cx="18" cy="19" r="3"></circle><line x1="8.59" y1="13.51" x2="15.42" y2="17.49"></line><line x1="15.41" y1="6.51" x2="8.59" y2="10.49"></line></svg>
									<span><?php esc_html_e( 'Share', 'wsp-elementor-product' ); ?></span>
								</button>
								<a class="wsp-share-social" target="_blank" rel="noopener noreferrer" title="Telegram" href="<?php echo esc_url( 'https://t.me/share/url?url=' . rawurlencode( $product->get_permalink() ) . '&text=' . rawurlencode( $product->get_name() ) ); ?>" aria-label="Telegram">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
								</a>
								<a class="wsp-share-social" target="_blank" rel="noopener noreferrer" title="WhatsApp" href="<?php echo esc_url( 'https://wa.me/?text=' . rawurlencode( $product->get_name() . ' - ' . $product->get_permalink() ) ); ?>" aria-label="WhatsApp">
									<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
								</a>
							</div>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<?php
				if ( class_exists( '\WSP_Elementor_Product\Price_Drop_Wishlist' ) ) {
					echo \WSP_Elementor_Product\Price_Drop_Wishlist::render_price_alert_box( $product, 'modular' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
				?>

				<?php if ( 'yes' === ( $settings['show_trust_badges'] ?? 'yes' ) && ! empty( $settings['trust_badges'] ) ) : ?>
					<div class="wsp-trust-strip wsp-mod-trust-strip">
						<?php foreach ( $settings['trust_badges'] as $badge ) : ?>
							<?php $icon_type = $badge['icon_type'] ?? 'shield'; ?>
							<div class="wsp-trust-item">
								<span class="wsp-trust-icon" aria-hidden="true">
									<?php if ( 'truck' === $icon_type ) : ?>
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
									<?php elseif ( 'refresh' === $icon_type ) : ?>
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><polyline points="23 4 23 10 17 10"></polyline><polyline points="1 20 1 14 7 14"></polyline><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path></svg>
									<?php elseif ( 'card' === $icon_type ) : ?>
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect><line x1="1" y1="10" x2="23" y2="10"></line></svg>
									<?php elseif ( 'support' === $icon_type ) : ?>
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M3 18v-6a9 9 0 0 1 18 0v6"></path><path d="M21 19a2 2 0 0 1-2 2h-1a2 2 0 0 1-2-2v-3a2 2 0 0 1 2-2h3zM3 19a2 2 0 0 0 2 2h1a2 2 0 0 0 2-2v-3a2 2 0 0 0-2-2H3z"></path></svg>
									<?php else : ?>
										<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path><polyline points="9 12 11 14 15 10"></polyline></svg>
									<?php endif; ?>
								</span>
								<div class="wsp-trust-copy">
									<?php if ( ! empty( $badge['title'] ) ) : ?>
										<div class="wsp-trust-title"><?php echo esc_html( Polylang_Compat::translate_ui_text( (string) $badge['title'] ) ); ?></div>
									<?php endif; ?>
									<?php if ( ! empty( $badge['subtitle'] ) ) : ?>
										<div class="wsp-trust-sub"><?php echo esc_html( Polylang_Compat::translate_ui_text( (string) $badge['subtitle'] ) ); ?></div>
									<?php endif; ?>
								</div>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>

				<?php if ( $size_guide_data ) : ?>
					<div class="wsp-modal wsp-sguide-modal" role="dialog" aria-modal="true" aria-label="<?php echo esc_attr( $size_guide_data['title'] ); ?>" hidden>
						<div class="wsp-modal-backdrop" data-wsp-close></div>
						<div class="wsp-modal-card">
							<div class="wsp-modal-header">
								<h3 class="wsp-modal-title"><?php echo esc_html( $size_guide_data['title'] ); ?></h3>
								<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
								</button>
							</div>
							<div class="wsp-modal-body"><?php echo wp_kses_post( $size_guide_data['html'] ); ?></div>
						</div>
					</div>
				<?php endif;
			}
		);
	}
}
