<?php
/**
 * Modular Elementor Widget: Sticky Add-to-Cart Dock Bar.
 *
 * Syncs live thumbnail, active variation label, and price with `wsp_add_to_cart`
 * sharing the same Cross-Widget Sync Group (`data-wsp-product-scope`).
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
 * Sticky Add-to-Cart Bar Widget.
 */
class Sticky_Bar_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_sticky_bar';
	}

	public function get_title(): string {
		return __( 'Sticky Add-to-Cart Bar', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-sticky wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'sticky', 'add to cart', 'bar', 'dock', 'floating', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_sticky_content',
			array(
				'label' => __( 'Sticky Bar Behavior & Visibility', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'sticky_show_thumb',
			array(
				'label'        => __( 'Show Product Thumbnail', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'sticky_show_variant',
			array(
				'label'        => __( 'Show Selected Variation Label', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'sticky_always_preview_editor',
			array(
				'label'        => __( 'Always Visible Inside Elementor Editor', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'label_add_to_cart',
			array(
				'label'       => __( 'Button Label Override', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Add to Cart', 'wsp-elementor-product' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'glass_float' => __( 'Frosted Glass Dock', 'wsp-elementor-product' ),
				'dark_luxe'   => __( 'Obsidian Luxe Bar', 'wsp-elementor-product' ),
				'clean_solid' => __( 'Crisp Solid Light Bar', 'wsp-elementor-product' ),
			),
			'glass_float'
		);

		$this->start_controls_section(
			'section_sticky_style',
			array(
				'label' => __( 'Sticky Dock Styling', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'sticky_title_typography',
				'selector' => '{{WRAPPER}} .wsp-sticky-title, {{WRAPPER}} .wsp-sticky-price, {{WRAPPER}} .wsp-sticky-atc-btn',
			)
		);

		$this->add_control(
			'sticky_bar_bg',
			array(
				'label'     => __( 'Dock Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-sticky-atc' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'sticky_btn_bg',
			array(
				'label'     => __( 'CTA Button Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-sticky-atc-btn' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'sticky_btn_color',
			array(
				'label'     => __( 'CTA Button Text Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-sticky-atc-btn' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product, bool $is_editor ): void {
				if ( ! $product->is_purchasable() ) {
					return;
				}

				$default_imgs      = Woodmart_Compat::get_default_gallery_images( $product );
				$first_img         = ! empty( $default_imgs ) ? $default_imgs[0] : null;
				$initial_selection = $product->is_type( 'variable' ) ? Woodmart_Compat::get_initial_variation_selection( $product, true ) : array( 'variation' => null );
				$initial_variation = ( $initial_selection['variation'] instanceof \WC_Product_Variation ) ? $initial_selection['variation'] : null;

				$sticky_price = ( $initial_variation && '' !== (string) $initial_variation->get_price_html() )
					? (string) $initial_variation->get_price_html()
					: (string) $product->get_price_html();

				$sticky_variant_label = '';
				if ( $initial_variation instanceof \WC_Product_Variation ) {
					$parts = array();
					foreach ( $initial_variation->get_variation_attributes() as $a_key => $a_val ) {
						$tax_name = str_replace( 'attribute_', '', $a_key );
						$term     = taxonomy_exists( $tax_name ) ? get_term_by( 'slug', $a_val, $tax_name ) : null;
						$parts[]  = ( $term && ! is_wp_error( $term ) ) ? $term->name : $a_val;
					}
					$sticky_variant_label = implode( ' · ', array_filter( $parts ) );
				}

				$editor_visible = $is_editor && 'yes' === ( $settings['sticky_always_preview_editor'] ?? 'yes' );
				$btn_label      = Plugin::get_label( $settings, 'label_add_to_cart', $product->single_add_to_cart_text() );
				?>
				<div class="wsp-sticky-atc <?php echo $editor_visible ? 'is-visible is-editor-preview' : ''; ?>" aria-hidden="<?php echo $editor_visible ? 'false' : 'true'; ?>">
					<div class="wsp-sticky-atc-inner">
						<div class="wsp-sticky-product">
							<?php if ( 'yes' === ( $settings['sticky_show_thumb'] ?? 'yes' ) && $first_img ) : ?>
								<img class="wsp-sticky-thumb" src="<?php echo esc_url( $first_img['thumb'] ); ?>" alt="<?php echo esc_attr( $product->get_name() ); ?>">
							<?php endif; ?>
							<div class="wsp-sticky-info">
								<div class="wsp-sticky-title"><?php echo esc_html( $product->get_name() ); ?></div>
								<?php if ( 'yes' === ( $settings['sticky_show_variant'] ?? 'yes' ) ) : ?>
									<div class="wsp-sticky-variant" data-default-label="<?php esc_attr_e( 'Select options', 'wsp-elementor-product' ); ?>"><?php echo esc_html( $sticky_variant_label ); ?></div>
								<?php endif; ?>
							</div>
						</div>
						<div class="wsp-sticky-actions">
							<div class="wsp-sticky-price"><?php echo wp_kses_post( $sticky_price ); ?></div>
							<button type="button" class="wsp-sticky-atc-btn">
								<span class="wsp-btn-spinner" aria-hidden="true"></span>
								<span class="wsp-btn-text"><?php echo esc_html( $btn_label ); ?></span>
							</button>
						</div>
					</div>
				</div>
				<?php
			}
		);
	}
}
