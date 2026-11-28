<?php
/**
 * Modular Elementor Widget: Product Short Description & Key Highlights / Specs.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Polylang_Compat;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Product Short Description & Key Highlights Widget.
 */
class Short_Highlights_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_short_highlights';
	}

	public function get_title(): string {
		return __( 'Product Short Desc & Highlights', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-description wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'short description', 'highlights', 'features', 'attributes', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_highlights_content',
			array(
				'label' => __( 'Short Description & Key Highlights', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_short_desc',
			array(
				'label'        => __( 'Show Short Description', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'short_desc_pos',
			array(
				'label'     => __( 'Short Description Position', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'above',
				'options'   => array(
					'above' => __( 'Above Key Highlights', 'wsp-elementor-product' ),
					'below' => __( 'Below Key Highlights', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_short_desc' => 'yes' ),
			)
		);

		$this->add_control(
			'show_highlights',
			array(
				'label'        => __( 'Show Key Highlights', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'label_highlights',
			array(
				'label'       => __( 'Highlights Heading', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'Key Features', 'wsp-elementor-product' ),
				'condition'   => array( 'show_highlights' => 'yes' ),
			)
		);

		$this->add_control(
			'highlights_source',
			array(
				'label'     => __( 'Highlights Source', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'auto_attributes',
				'options'   => array(
					'auto_attributes' => __( 'Auto From WooCommerce Attributes', 'wsp-elementor-product' ),
					'custom'          => __( 'Custom List Only', 'wsp-elementor-product' ),
					'both'            => __( 'Auto Attributes + Custom List', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_highlights' => 'yes' ),
			)
		);

		$this->add_control(
			'highlights_max_auto',
			array(
				'label'     => __( 'Max Auto Attributes', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 4,
				'min'       => 1,
				'max'       => 12,
				'condition' => array(
					'show_highlights'    => 'yes',
					'highlights_source!' => 'custom',
				),
			)
		);

		$repeater = new Repeater();
		$repeater->add_control(
			'text',
			array(
				'label'       => __( 'Highlight Text', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => __( 'Precision-crafted premium materials', 'wsp-elementor-product' ),
				'label_block' => true,
			)
		);

		$this->add_control(
			'custom_highlights',
			array(
				'label'       => __( 'Custom Highlights', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $repeater->get_controls(),
				'title_field' => '{{{ text }}}',
				'condition'   => array(
					'show_highlights'   => 'yes',
					'highlights_source' => array( 'custom', 'both' ),
				),
			)
		);

		$this->add_responsive_control(
			'highlights_columns',
			array(
				'label'          => __( 'Highlight Grid Columns', 'wsp-elementor-product' ),
				'type'           => Controls_Manager::SELECT,
				'default'        => '1',
				'tablet_default' => '1',
				'mobile_default' => '1',
				'options'        => array(
					'1' => __( '1 Column', 'wsp-elementor-product' ),
					'2' => __( '2 Columns', 'wsp-elementor-product' ),
				),
				'selectors'      => array(
					'{{WRAPPER}} .wsp-highlights-list' => 'grid-template-columns: repeat({{VALUE}}, minmax(0, 1fr));',
				),
				'condition'      => array( 'show_highlights' => 'yes' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'soft_cards'   => __( 'Soft Checkmark Card', 'wsp-elementor-product' ),
				'minimal_list' => __( 'Minimal Clean List', 'wsp-elementor-product' ),
				'grid_2col'    => __( 'Crisp Spec Chips', 'wsp-elementor-product' ),
				'bordered_box' => __( 'Editorial Framed Box', 'wsp-elementor-product' ),
			),
			'soft_cards'
		);

		$this->start_controls_section(
			'section_highlights_style',
			array(
				'label' => __( 'Highlights & Excerpt Style', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'short_desc_typography',
				'label'    => __( 'Short Description Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-short-desc',
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'highlights_typography',
				'label'    => __( 'Highlights Typography', 'wsp-elementor-product' ),
				'selector' => '{{WRAPPER}} .wsp-highlights-list li',
			)
		);

		$this->add_control(
			'check_icon_color',
			array(
				'label'     => __( 'Checkmark Icon Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-highlights-list svg' => 'color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				$show_short = 'yes' === ( $settings['show_short_desc'] ?? 'yes' ) && '' !== trim( (string) $product->get_short_description() );
				$short_pos  = (string) ( $settings['short_desc_pos'] ?? 'above' );
				$show_hi    = 'yes' === ( $settings['show_highlights'] ?? 'yes' );
				$list_sep   = Plugin::list_sep();

				$render_short = static function () use ( $show_short, $product ): void {
					if ( ! $show_short ) {
						return;
					}
					echo '<div class="wsp-short-desc wsp-mod-short-desc">' . wp_kses_post( wpautop( $product->get_short_description() ) ) . '</div>';
				};

				if ( 'above' === $short_pos ) {
					$render_short();
				}

				if ( $show_hi ) {
					$highlights_items  = array();
					$highlights_source = (string) ( $settings['highlights_source'] ?? 'auto_attributes' );
					$max_auto          = max( 1, absint( $settings['highlights_max_auto'] ?? 4 ) );

					if ( in_array( $highlights_source, array( 'auto_attributes', 'both' ), true ) ) {
						foreach ( $product->get_attributes() as $attr ) {
							if ( count( $highlights_items ) >= $max_auto ) {
								break;
							}
							if ( ! $attr instanceof \WC_Product_Attribute || ! $attr->get_visible() ) {
								continue;
							}
							$attr_name = wc_attribute_label( $attr->get_name(), $product );
							$values    = $attr->is_taxonomy()
								? wc_get_product_terms( $product->get_id(), $attr->get_name(), array( 'fields' => 'names' ) )
								: $attr->get_options();

							if ( ! empty( $values ) && ! is_wp_error( $values ) ) {
								$highlights_items[] = sprintf(
									'<strong>%s:</strong> %s',
									esc_html( $attr_name ),
									esc_html( implode( $list_sep, array_slice( (array) $values, 0, 5 ) ) )
								);
							}
						}
					}

					if ( in_array( $highlights_source, array( 'custom', 'both' ), true ) && ! empty( $settings['custom_highlights'] ) ) {
						foreach ( $settings['custom_highlights'] as $item ) {
							if ( ! empty( $item['text'] ) ) {
								$highlights_items[] = esc_html( Polylang_Compat::translate_ui_text( (string) $item['text'] ) );
							}
						}
					}

					if ( ! empty( $highlights_items ) ) :
						$highlights_title = Plugin::get_label( $settings, 'label_highlights', __( 'Key Features', 'wsp-elementor-product' ) );
						?>
						<div class="wsp-highlights-box">
							<div class="wsp-highlights-heading"><?php echo esc_html( $highlights_title ); ?></div>
							<ul class="wsp-highlights-list">
								<?php foreach ( $highlights_items as $hl ) : ?>
									<li>
										<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
										<span><?php echo wp_kses_post( $hl ); ?></span>
									</li>
								<?php endforeach; ?>
							</ul>
						</div>
						<?php
					endif;
				}

				if ( 'below' === $short_pos ) {
					$render_short();
				}
			}
		);
	}
}
