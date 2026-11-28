<?php
/**
 * Loop Card: Variation Swatches Widget (Free).
 *
 * Interactive swatches on custom Elementor Loop Cards that swap product image,
 * update price, and pre-select the variation ID for instant AJAX Add-to-Cart.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Loop;

use Elementor\Controls_Manager;
use Elementor\Widget_Base;
use WSP_Elementor_Product\Loop_Card_Helper;
use WSP_Elementor_Product\Plugin;

defined( 'ABSPATH' ) || exit;

final class Loop_Swatches_Widget extends Widget_Base {

	public function get_name(): string {
		return 'wsp_loop_swatches';
	}

	public function get_title(): string {
		return __( 'Loop Variation Swatches', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-color-picker';
	}

	public function get_categories(): array {
		return array( 'wsp-loop-builder' );
	}

	public function get_keywords(): array {
		return array( 'loop', 'swatches', 'color', 'variation', 'wcboost', 'woodmart' );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$this->start_controls_section(
			'sec_swatches',
			array(
				'label' => __( 'Swatches Settings', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'swatch_style',
			array(
				'label'   => __( 'Swatch Shape', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'ring',
				'options' => array(
					'ring'   => __( 'Circle Ring (Color Dots + Labels)', 'wsp-elementor-product' ),
					'pill'   => __( 'Rounded Pills (Volume / Size / Weight)', 'wsp-elementor-product' ),
					'square' => __( 'Minimal Square', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'max_items',
			array(
				'label'   => __( 'Max Swatches Shown', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::NUMBER,
				'default' => 5,
				'min'     => 2,
				'max'     => 10,
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		Plugin::print_inline_css_once();
		$s       = $this->get_settings_for_display();
		$product = Loop_Card_Helper::resolve_loop_product( $s );
		if ( ! $product ) {
			Loop_Card_Helper::render_editor_placeholder( __( 'Loop Variation Swatches', 'wsp-elementor-product' ) );
			return;
		}

		$max     = max( 2, min( 10, absint( $s['max_items'] ?? 5 ) ) );
		$sw_data = Loop_Card_Helper::get_product_swatch_preview( $product, $max );
		if ( empty( $sw_data['items'] ) ) {
			if ( Plugin::is_elementor_editor() ) {
				Loop_Card_Helper::render_editor_placeholder( __( 'Swatches appear on Variable products', 'wsp-elementor-product' ) );
			}
			return;
		}

		$shape = sanitize_html_class( (string) ( $s['swatch_style'] ?? 'ring' ) );
		?>
		<div class="wsp-loop-swatches is-shape-<?php echo esc_attr( $shape ); ?>" data-wsp-loop-swatches>
			<?php foreach ( $sw_data['items'] as $item ) : ?>
				<?php
				$is_color = ! empty( $item['color'] ) && 'pill' !== $shape;
				?>
				<button type="button"
					class="wsp-loop-sw-btn <?php echo $is_color ? 'is-color' : 'is-label'; ?>"
					data-wsp-loop-swatch
					data-var-id="<?php echo esc_attr( (string) ( $item['var_id'] ?? 0 ) ); ?>"
					data-attr-key="<?php echo esc_attr( (string) ( $item['attr'] ?? '' ) ); ?>"
					data-attr-val="<?php echo esc_attr( (string) ( $item['slug'] ?? '' ) ); ?>"
					data-img-src="<?php echo esc_url( (string) ( $item['image_url'] ?? '' ) ); ?>"
					data-price-html="<?php echo esc_attr( (string) ( $item['price_htm'] ?? '' ) ); ?>"
					title="<?php echo esc_attr( (string) $item['label'] ); ?>">
					<?php if ( $is_color ) : ?>
						<span class="wsp-loop-sw-dot" style="background-color: <?php echo esc_attr( (string) $item['color'] ); ?>;"></span>
					<?php else : ?>
						<span class="wsp-loop-sw-txt"><?php echo esc_html( (string) $item['label'] ); ?></span>
					<?php endif; ?>
				</button>
			<?php endforeach; ?>
			<?php if ( ! empty( $sw_data['more'] ) ) : ?>
				<span class="wsp-loop-sw-more">+<?php echo esc_html( (string) $sw_data['more'] ); ?></span>
			<?php endif; ?>
		</div>
		<?php
	}
}
