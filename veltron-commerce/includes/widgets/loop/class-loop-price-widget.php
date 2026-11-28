<?php
/**
 * Loop Card: Product Price Widget (Free).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Price_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_price';
	}

	public function get_title(): string {
		return __( 'Loop Product Price', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-price';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'price', 'sale', 'currency', 'product' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_price',
			array(
				'label' => __( 'Price Settings', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'from_prefix',
			array(
				'label'        => __( 'Variable "From" Single Price', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'sec_price_style',
			array(
				'label' => __( 'Price Styling', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'price_typography',
				'selector' => '{{WRAPPER}} .wsp-loop-price',
			)
		);

		$this->add_control(
			'price_color',
			array(
				'label'     => __( 'Regular Price Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#0f172a',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-price' => 'color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'sale_color',
			array(
				'label'     => __( 'Sale / Accent Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#15803d',
				'selectors' => array(
					'{{WRAPPER}} .wsp-loop-price ins, {{WRAPPER}} .wsp-loop-price ins .amount' => 'color: {{VALUE}};',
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
			Loop_Card_Helper::render_editor_placeholder( __( 'Loop Product Price', 'wsp-elementor-product' ) );
			return;
		}

		$html = '';
		if ( $product->is_type( 'variable' ) && 'yes' === ( $s['from_prefix'] ?? 'yes' ) ) {
			/** @var \WC_Product_Variable $product */
			$min = $product->get_variation_price( 'min', true );
			if ( '' !== (string) $min && (float) $min > 0 ) {
				$html = '<span class="wsp-loop-from">' . esc_html__( 'From', 'wsp-elementor-product' ) . '</span> ' . wc_price( (float) $min );
			}
		}
		if ( '' === $html ) {
			$html = (string) $product->get_price_html();
		}
		?>
		<div class="wsp-loop-price" data-wsp-loop-price data-orig-html="<?php echo esc_attr( $html ); ?>">
			<?php echo wp_kses_post( $html ); ?>
		</div>
		<?php
	}
}
