<?php
/**
 * Modular Elementor Widget: Product Title, Brand Eyebrow & Stock Pill.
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
 * Product Title & Brand Widget.
 */
class Title_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_title';
	}

	public function get_title(): string {
		return __( 'Product Title & Brand', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-title wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'title', 'heading', 'brand', 'stock', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_title_content',
			array(
				'label' => __( 'Title & Eyebrow Content', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'title_tag',
			array(
				'label'   => __( 'HTML Heading Tag', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'h1',
				'options' => array(
					'h1'  => 'H1',
					'h2'  => 'H2',
					'h3'  => 'H3',
					'h4'  => 'H4',
					'div' => 'DIV',
				),
			)
		);

		$this->add_control(
			'show_brand',
			array(
				'label'        => __( 'Show Brand / Category Eyebrow', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_stock_badge',
			array(
				'label'        => __( 'Show Live Stock Pill Beside Eyebrow', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'notice_below_title',
			array(
				'label'       => __( 'Subtitle / Custom Notice Below Title', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Official Warranty · Authentic Collection', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_below_title_icon',
			array(
				'label'     => __( 'Notice Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'sparkles',
				'options'   => array(
					'sparkles' => __( 'Sparkles', 'wsp-elementor-product' ),
					'shield'   => __( 'Verified Shield', 'wsp-elementor-product' ),
					'tag'      => __( 'Tag', 'wsp-elementor-product' ),
					'info'     => __( 'Info Circle', 'wsp-elementor-product' ),
					'none'     => __( 'No Icon', 'wsp-elementor-product' ),
				),
				'condition' => array( 'notice_below_title!' => '' ),
			)
		);

		$this->add_responsive_control(
			'title_align',
			array(
				'label'     => __( 'Alignment', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::CHOOSE,
				'options'   => array(
					'start'  => array(
						'title' => __( 'Start', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center' => array(
						'title' => __( 'Center', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-center',
					),
					'end'    => array(
						'title' => __( 'End', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-title' => 'text-align: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'editorial_bold' => __( 'Editorial Display', 'wsp-elementor-product' ),
				'minimal_clean'  => __( 'Minimal Clean', 'wsp-elementor-product' ),
				'badge_accent'   => __( 'Accent Eyebrow + Divider', 'wsp-elementor-product' ),
				'boxed_header'   => __( 'Framed Header Card', 'wsp-elementor-product' ),
			),
			'editorial_bold'
		);

		$this->start_controls_section(
			'section_title_style',
			array(
				'label' => __( 'Title & Eyebrow Typography', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .wsp-product-title',
			)
		);

		$this->add_control(
			'title_color',
			array(
				'label'     => __( 'Title Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-product-title' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'brand_bg_color',
			array(
				'label'     => __( 'Brand Eyebrow Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-brand-eyebrow' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'brand_text_color',
			array(
				'label'     => __( 'Brand Eyebrow Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-brand-eyebrow' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				$allowed_tags = array( 'h1', 'h2', 'h3', 'h4', 'div' );
				$tag          = in_array( $settings['title_tag'] ?? 'h1', $allowed_tags, true ) ? (string) $settings['title_tag'] : 'h1';
				$show_brand   = 'yes' === ( $settings['show_brand'] ?? 'yes' );
				$show_stock   = 'yes' === ( $settings['show_stock_badge'] ?? '' );

				$brands     = $show_brand ? Woodmart_Compat::get_product_brands( $product ) : array();
				$categories = wc_get_product_terms( $product->get_id(), 'product_cat', array( 'fields' => 'all' ) );
				$has_eyebrow = ! empty( $brands ) || ( $show_brand && ! empty( $categories ) && ! is_wp_error( $categories ) );

				$initial_selection = $product->is_type( 'variable' ) ? Woodmart_Compat::get_initial_variation_selection( $product, true ) : array( 'variation' => null );
				$target            = ( $initial_selection['variation'] instanceof \WC_Product_Variation ) ? $initial_selection['variation'] : $product;
				$in_stock          = $target->is_in_stock();
				$qty               = ( ! $target->is_type( 'variable' ) && $target->managing_stock() ) ? $target->get_stock_quantity() : null;
				$stock_cls         = $in_stock ? ( null !== $qty && $qty > 0 && $qty <= 5 ? 'is-low' : 'is-in' ) : 'is-out';
				if ( ! $in_stock ) {
					$stock_txt = __( 'Out of Stock', 'wsp-elementor-product' );
				} elseif ( null !== $qty && $qty > 0 ) {
					$stock_txt = sprintf( __( '%d in stock', 'wsp-elementor-product' ), (int) $qty );
				} else {
					$stock_txt = __( 'In Stock & Ready to Ship', 'wsp-elementor-product' );
				}

				if ( $has_eyebrow || $show_stock ) :
					?>
					<div class="wsp-summary-top-meta">
						<?php if ( $has_eyebrow ) : ?>
							<div class="wsp-brand-pills">
								<?php if ( ! empty( $brands ) ) : ?>
									<?php foreach ( $brands as $brand ) : ?>
										<?php if ( ! empty( $brand['url'] ) ) : ?>
											<a class="wsp-brand-eyebrow" href="<?php echo esc_url( $brand['url'] ); ?>"><?php echo esc_html( $brand['name'] ); ?></a>
										<?php else : ?>
											<span class="wsp-brand-eyebrow"><?php echo esc_html( $brand['name'] ); ?></span>
										<?php endif; ?>
									<?php endforeach; ?>
								<?php elseif ( ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
									<?php
									$cat      = $categories[0];
									$cat_link = get_term_link( $cat );
									if ( ! is_wp_error( $cat_link ) ) :
										?>
										<a class="wsp-brand-eyebrow" href="<?php echo esc_url( $cat_link ); ?>"><?php echo esc_html( $cat->name ); ?></a>
									<?php endif; ?>
								<?php endif; ?>
							</div>
						<?php endif; ?>

						<?php if ( $show_stock ) : ?>
							<span class="wsp-stock-pill <?php echo esc_attr( $stock_cls ); ?>" data-default-class="<?php echo esc_attr( $stock_cls ); ?>" data-default-text="<?php echo esc_attr( $stock_txt ); ?>">
								<span class="wsp-stock-dot" aria-hidden="true"></span>
								<span class="wsp-stock-text"><?php echo esc_html( $stock_txt ); ?></span>
							</span>
						<?php endif; ?>
					</div>
				<?php endif; ?>

				<<?php echo esc_attr( $tag ); ?> class="wsp-product-title">
					<?php echo esc_html( $product->get_name() ); ?>
				</<?php echo esc_attr( $tag ); ?>>

				<?php
				$notice_html = Plugin::render_info_notice(
					(string) ( $settings['notice_below_title'] ?? '' ),
					array(
						'style' => 'pill',
						'icon'  => (string) ( $settings['notice_below_title_icon'] ?? 'sparkles' ),
						'class' => 'wsp-notice-slot wsp-notice-below-title',
					)
				);
				if ( '' !== $notice_html ) {
					echo $notice_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				}
			}
		);
	}
}
