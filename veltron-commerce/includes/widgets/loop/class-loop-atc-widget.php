<?php
/**
 * Loop Card: Add to Cart + Instant Stepper Widget (Free).
 *
 * Supports full labeled button, minimalist icon button, and instant +/- quantity stepper
 * for simple products — all working seamlessly via AJAX without page reload.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Atc_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_atc';
	}

	public function get_title(): string {
		return __( 'Loop Add to Cart & Stepper', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-add-to-cart';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'add to cart', 'stepper', 'quantity', 'button', 'ajax' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_atc',
			array(
				'label' => __( 'Add to Cart Settings', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'atc_layout',
			array(
				'label'   => __( 'Layout Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'full_btn',
				'options' => array(
					'full_btn'    => __( 'Full Width Labeled Button', 'wsp-elementor-product' ),
					'qty_stepper' => __( 'Instant +/- Quantity Stepper + Button', 'wsp-elementor-product' ),
					'icon_only'   => __( 'Minimalist Bag Icon Circle', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'custom_label',
			array(
				'label'       => __( 'Button Text Override', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Add Item / Order Now', 'wsp-elementor-product' ),
				'condition'   => array( 'atc_layout!' => 'icon_only' ),
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_atc_style',
			array(
				'label' => __( 'Button Colors & Radius', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'btn_bg',
			array(
				'label'     => __( 'Background Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#0f172a',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-atc-btn' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_hover_bg',
			array(
				'label'     => __( 'Hover Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#1e293b',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-atc-btn:hover' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_color',
			array(
				'label'     => __( 'Text & Icon Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#ffffff',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-atc-btn' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'btn_radius',
			array(
				'label'      => __( 'Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array( 'px' => array( 'min' => 0, 'max' => 40 ) ),
				'default'    => array( 'unit' => 'px', 'size' => 10 ),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-loop-atc-btn' => 'border-radius: {{SIZE}}px;',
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
			Loop_Card_Helper::render_editor_placeholder( __( 'Loop Add to Cart', 'wsp-elementor-product' ) );
			return;
		}

		$layout      = sanitize_key( (string) ( $s['atc_layout'] ?? 'full_btn' ) );
		$is_simple   = $product->is_type( 'simple' ) && $product->is_purchasable() && $product->is_in_stock();
		$is_variable = $product->is_type( 'variable' );
		$custom_txt  = trim( (string) ( $s['custom_label'] ?? '' ) );
		$btn_label   = '' !== $custom_txt
			? $custom_txt
			: ( $is_simple ? __( 'Add to Cart', 'wsp-elementor-product' ) : $product->add_to_cart_text() );
		$show_step   = ( 'qty_stepper' === $layout && $is_simple );
		$pid         = $product->get_id();
		$loop_max    = (int) $product->get_max_purchase_quantity();
		if ( $loop_max <= 0 ) {
			$loop_max = 99;
		}
		?>
		<div class="wsp-loop-atc-wrap is-layout-<?php echo esc_attr( $layout ); ?>">
			<?php if ( $show_step ) : ?>
				<div class="wsp-loop-stepper" data-wsp-loop-stepper data-max="<?php echo esc_attr( (string) $loop_max ); ?>">
					<button type="button" class="wsp-loop-ss-btn" data-wsp-loop-ss-dec aria-label="<?php esc_attr_e( 'Decrease quantity', 'wsp-elementor-product' ); ?>">-</button>
					<span class="wsp-loop-ss-val" data-wsp-loop-ss-val>1</span>
					<button type="button" class="wsp-loop-ss-btn" data-wsp-loop-ss-inc aria-label="<?php esc_attr_e( 'Increase quantity', 'wsp-elementor-product' ); ?>">+</button>
				</div>
			<?php endif; ?>

			<?php if ( $is_simple || $is_variable ) : ?>
				<a href="<?php echo esc_url( $is_simple ? $product->add_to_cart_url() : $product->get_permalink() ); ?>"
					class="wsp-loop-atc-btn <?php echo $is_simple ? 'is-ajax-ready' : 'is-variable-btn'; ?>"
					data-wsp-loop-atc
					data-product-id="<?php echo esc_attr( (string) $pid ); ?>"
					data-product-type="<?php echo esc_attr( $product->get_type() ); ?>"
					data-variation-id="0"
					data-quantity="1"
					data-product-url="<?php echo esc_url( $product->get_permalink() ); ?>"
					aria-label="<?php echo esc_attr( $btn_label ); ?>">
					<span class="wsp-btn-spinner" aria-hidden="true"></span>
					<svg class="wsp-loop-atc-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 2 3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
					<?php if ( 'icon_only' !== $layout ) : ?>
						<span class="wsp-loop-atc-label"><?php echo esc_html( $btn_label ); ?></span>
					<?php endif; ?>
				</a>
			<?php else : ?>
				<a href="<?php echo esc_url( $product->get_permalink() ); ?>" class="wsp-loop-atc-btn is-link-only">
					<span class="wsp-loop-atc-label"><?php echo esc_html( $product->add_to_cart_text() ); ?></span>
				</a>
			<?php endif; ?>
		</div>
		<?php
	}
}
