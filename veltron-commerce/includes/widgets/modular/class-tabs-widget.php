<?php
/**
 * Modular Elementor Widget: Product Description, Specifications, Reviews & Customer Media Gallery.
 *
 * Automatically opens & scrolls to Reviews when `wsp_rating_meta` star link is clicked.
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Product Tabs, Specs & Reviews Widget.
 */
class Tabs_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_tabs';
	}

	public function get_title(): string {
		return __( 'Product Tabs, Specs & Reviews', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-tabs wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'tabs', 'description', 'specifications', 'reviews', 'media', 'lightbox', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_tabs_content',
			array(
				'label' => __( 'Tabs, Reviews & Customer Media', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'tabs_layout',
			array(
				'label'   => __( 'Tabs Layout Mode', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'tabs',
				'options' => array(
					'tabs'      => __( 'Horizontal Clean Tabs', 'wsp-elementor-product' ),
					'side_rail' => __( 'Side Rail Navigation', 'wsp-elementor-product' ),
					'accordion' => __( 'Accordion Stack', 'wsp-elementor-product' ),
					'stacked'   => __( 'Editorial Stacked Sections', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'mobile_accordion',
			array(
				'label'        => __( 'Switch to Accordion on Mobile', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_desc_tab',
			array(
				'label'        => __( 'Show Description Tab', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enable_desc_collapse',
			array(
				'label'        => __( 'Collapse Long Description With "Read More"', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_desc_tab' => 'yes' ),
			)
		);

		$this->add_control(
			'show_specs_tab',
			array(
				'label'        => __( 'Show Specifications Tab', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_reviews_tab',
			array(
				'label'        => __( 'Show Customer Reviews & Media Tab', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'review_allow_media',
			array(
				'label'        => __( 'Allow Customer Photo / Video Review Uploads', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_reviews_tab' => 'yes' ),
			)
		);

		$this->add_control(
			'review_show_emoji',
			array(
				'label'        => __( 'Show Quick Emoji Bar in Review Form', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_reviews_tab' => 'yes' ),
			)
		);

		$this->add_control(
			'reviews_form_collapsed',
			array(
				'label'        => __( 'Collapse "Write a Review" Drawer Initially', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'condition'    => array( 'show_reviews_tab' => 'yes' ),
			)
		);

		$this->add_control(
			'show_customer_media_gallery',
			array(
				'label'        => __( 'Show Customer Photos & Videos Strip', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'customer_media_position',
			array(
				'label'     => __( 'Customer Media Strip Placement', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'above_tabs',
				'options'   => array(
					'above_tabs' => __( 'Above Tabs', 'wsp-elementor-product' ),
					'below_tabs' => __( 'Below Tabs', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_customer_media_gallery' => 'yes' ),
			)
		);

		$this->add_control(
			'show_extra_tab',
			array(
				'label'        => __( 'Show Custom Extra Tab (Shipping / FAQ)', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
				'separator'    => 'before',
			)
		);

		$this->add_control(
			'extra_tab_title',
			array(
				'label'     => __( 'Custom Tab Title', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::TEXT,
				'default'   => __( 'Shipping & Care', 'wsp-elementor-product' ),
				'condition' => array( 'show_extra_tab' => 'yes' ),
			)
		);

		$this->add_control(
			'extra_tab_content',
			array(
				'label'     => __( 'Custom Tab Content', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::WYSIWYG,
				'default'   => '',
				'condition' => array( 'show_extra_tab' => 'yes' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'modern_pills'    => __( 'Modern Underline & Pills', 'wsp-elementor-product' ),
				'boxed_cards'     => __( 'Framed Bento Cards', 'wsp-elementor-product' ),
				'editorial_split' => __( 'Minimal Editorial', 'wsp-elementor-product' ),
			),
			'modern_pills'
		);

		$this->start_controls_section(
			'section_tabs_style',
			array(
				'label' => __( 'Tabs & Reviews Styling', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'tabs_title_typography',
				'selector' => '{{WRAPPER}} .wsp-tab-btn, {{WRAPPER}} .wsp-accordion-trigger',
			)
		);

		$this->add_control(
			'tabs_star_color',
			array(
				'label'     => __( 'Star Rating Fill Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f59e0b',
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-star-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'tabs_panel_bg',
			array(
				'label'     => __( 'Tabs Container Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-tabs-container' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product, bool $is_editor, string $instance_id ): void {
				$reviews_data        = Plugin::get_product_reviews_data( $product );
				$show_customer_media = 'yes' === ( $settings['show_customer_media_gallery'] ?? 'yes' );
				$customer_media_pos  = (string) ( $settings['customer_media_position'] ?? 'above_tabs' );

				if ( $show_customer_media && 'above_tabs' === $customer_media_pos ) {
					Plugin::load_template(
						'single-product/customer-media-gallery.php',
						array(
							'instance_id'  => $instance_id,
							'settings'     => $settings,
							'product'      => $product,
							'reviews_data' => $reviews_data,
							'is_editor'    => $is_editor,
						)
					);
				}

				Plugin::load_template(
					'single-product/tabs.php',
					array(
						'instance_id'  => $instance_id,
						'settings'     => $settings,
						'product'      => $product,
						'reviews_data' => $reviews_data,
						'is_editor'    => $is_editor,
					)
				);

				if ( $show_customer_media && 'below_tabs' === $customer_media_pos ) {
					Plugin::load_template(
						'single-product/customer-media-gallery.php',
						array(
							'instance_id'  => $instance_id,
							'settings'     => $settings,
							'product'      => $product,
							'reviews_data' => $reviews_data,
							'is_editor'    => $is_editor,
						)
					);
				}
				?>
				<div class="wsp-modal wsp-rev-lightbox" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Customer Media Viewer', 'wsp-elementor-product' ); ?>" hidden>
					<div class="wsp-modal-backdrop" data-wsp-close></div>
					<div class="wsp-rlb-dialog">
						<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
							<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
						</button>
						<div class="wsp-rlb-stage">
							<button type="button" class="wsp-rlb-nav wsp-rlb-prev" aria-label="<?php esc_attr_e( 'Previous', 'wsp-elementor-product' ); ?>">
								<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
							</button>
							<div class="wsp-rlb-media-slot"></div>
							<button type="button" class="wsp-rlb-nav wsp-rlb-next" aria-label="<?php esc_attr_e( 'Next', 'wsp-elementor-product' ); ?>">
								<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
							</button>
							<div class="wsp-rlb-counter">1 / 1</div>
						</div>
						<div class="wsp-rlb-sidebar">
							<div class="wsp-rlb-user">
								<img class="wsp-rlb-avatar" src="" alt="" hidden />
								<div>
									<div class="wsp-rlb-author-line">
										<strong class="wsp-rlb-author"></strong>
										<span class="wsp-verified-badge wsp-rlb-verified" hidden>
											<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true"><polyline points="20 6 9 17 4 12"></polyline></svg>
											<?php esc_html_e( 'Verified Buyer', 'wsp-elementor-product' ); ?>
										</span>
									</div>
									<div class="wsp-rlb-meta">
										<span class="wsp-rlb-stars"></span>
										<span class="wsp-rlb-date"></span>
									</div>
								</div>
							</div>
							<div class="wsp-rlb-excerpt"></div>
						</div>
					</div>
				</div>
				<?php
			}
		);
	}
}
