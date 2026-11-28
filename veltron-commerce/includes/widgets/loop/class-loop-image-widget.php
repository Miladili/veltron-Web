<?php
/**
 * Loop Card: Product Image + Hover Swap + Badges Widget (Free).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Image_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_image';
	}

	public function get_title(): string {
		return __( 'Loop Product Image & Badges', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-image';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'image', 'thumbnail', 'badge', 'hover', 'product' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_image',
			array(
				'label' => __( 'Image & Badges', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'image_ratio',
			array(
				'label'   => __( 'Aspect Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1/1',
				'options' => array(
					'1/1'  => '1 : 1 (Square)',
					'4/5'  => '4 : 5 (Portrait)',
					'3/4'  => '3 : 4 (Tall)',
					'4/3'  => '4 : 3 (Landscape)',
					'16/9' => '16 : 9 (Wide)',
				),
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-img-box' => 'aspect-ratio: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'image_fit',
			array(
				'label'   => __( 'Image Fit', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'cover',
				'options' => array(
					'cover'   => __( 'Cover (Edge to Edge)', 'wsp-elementor-product' ),
					'contain' => __( 'Contain (Full Product)', 'wsp-elementor-product' ),
				),
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-img-box img' => 'object-fit: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'hover_swap',
			array(
				'label'        => __( 'Swap to Gallery Image on Hover', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'white_blend',
			array(
				'label'        => __( 'Studio White Background Blend', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => '',
			)
		);

		$this->add_control(
			'show_badges',
			array(
				'label'        => __( 'Show Sale & Stock Badges', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_img_style',
			array(
				'label' => __( 'Image Style', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'bg_color',
			array(
				'label'     => __( 'Frame Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f8fafc',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-img-box' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'border_radius',
			array(
				'label'      => __( 'Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 36 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 12 ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-loop-img-box' => 'border-radius: {{SIZE}}px;',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		Plugin::print_inline_css_once();
		$s       = $this->get_settings_for_display();
		$product = Loop_Card_Helper::resolve_loop_product( $s );
		if ( ! $product ) {
			Loop_Card_Helper::render_editor_placeholder( __( 'Loop Product Image', 'wsp-elementor-product' ) );
			return;
		}

		$imgs      = Loop_Card_Helper::get_product_images( $product );
		$main_url  = $imgs['main'] ? wp_get_attachment_image_url( $imgs['main'], 'woocommerce_thumbnail' ) : wc_placeholder_img_src( 'woocommerce_thumbnail' );
		$hover_url = ( 'yes' === ( $s['hover_swap'] ?? 'yes' ) && $imgs['hover'] > 0 ) ? wp_get_attachment_image_url( $imgs['hover'], 'woocommerce_thumbnail' ) : '';
		$blend_cls = ( 'yes' === ( $s['white_blend'] ?? '' ) ) ? ' is-blend' : '';

		$sale_pct = 0;
		if ( $product->is_on_sale() && $product->is_type( 'simple' ) ) {
			$reg  = (float) $product->get_regular_price();
			$sale = (float) $product->get_sale_price();
			if ( $reg > 0 && $sale > 0 && $sale < $reg ) {
				$sale_pct = (int) round( ( ( $reg - $sale ) / $reg ) * 100 );
			}
		}
		?>
		<div class="wsp-loop-img-box<?php echo esc_attr( $blend_cls ); ?>">
			<a class="wsp-loop-img-link" href="<?php echo esc_url( $product->get_permalink() ); ?>" aria-label="<?php echo esc_attr( $product->get_name() ); ?>">
				<img class="wsp-loop-img-main" data-wsp-loop-main-img data-orig-src="<?php echo esc_url( (string) $main_url ); ?>" src="<?php echo esc_url( (string) $main_url ); ?>" alt="<?php echo esc_attr( $product->get_name() ); ?>" loading="lazy" />
				<?php if ( '' !== (string) $hover_url ) : ?>
					<img class="wsp-loop-img-hover" src="<?php echo esc_url( (string) $hover_url ); ?>" alt="" loading="lazy" aria-hidden="true" />
				<?php endif; ?>
			</a>
			<?php if ( 'yes' === ( $s['show_badges'] ?? 'yes' ) ) : ?>
				<div class="wsp-loop-badges">
					<?php if ( ! $product->is_in_stock() ) : ?>
						<span class="wsp-loop-badge is-soldout"><?php esc_html_e( 'Sold Out', 'wsp-elementor-product' ); ?></span>
					<?php elseif ( $sale_pct > 0 ) : ?>
						<span class="wsp-loop-badge is-sale">-<?php echo esc_html( (string) $sale_pct ); ?>%</span>
					<?php elseif ( $product->is_on_sale() ) : ?>
						<span class="wsp-loop-badge is-sale"><?php esc_html_e( 'Sale', 'wsp-elementor-product' ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
