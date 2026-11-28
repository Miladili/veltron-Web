<?php
/**
 * Modular Elementor Widget: Interactive Product Gallery & Lightbox.
 *
 * Automatically receives live variation gallery swaps from `wsp_add_to_cart`
 * sharing the same Cross-Widget Sync Group (`data-wsp-product-scope`).
 *
 * @package WSP_Elementor_Product
 */

namespace WSP_Elementor_Product\Widgets\Modular;

use Elementor\Controls_Manager;
use WSP_Elementor_Product\Plugin;
use WSP_Elementor_Product\Woodmart_Compat;
use WSP_Elementor_Product\Widgets\Base_Product_Widget;

defined( 'ABSPATH' ) || exit;

/**
 * Interactive Product Gallery Widget.
 */
class Gallery_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_gallery';
	}

	public function get_title(): string {
		return __( 'Product Gallery & Lightbox', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-images wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'gallery', 'images', 'slider', 'lightbox', 'zoom', 'video', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_gallery_settings',
			array(
				'label' => __( 'Gallery Layout & Features', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'thumbs_position',
			array(
				'label'   => __( 'Thumbnails Position', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'bottom',
				'options' => array(
					'bottom' => __( 'Bottom Strip', 'wsp-elementor-product' ),
					'left'   => __( 'Vertical Side (Start)', 'wsp-elementor-product' ),
					'right'  => __( 'Vertical Side (End)', 'wsp-elementor-product' ),
					'none'   => __( 'Hidden', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'gallery_aspect_ratio',
			array(
				'label'   => __( 'Image Stage Aspect Ratio', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::SELECT,
				'default' => '1-1',
				'options' => array(
					'1-1'  => __( '1:1 Square', 'wsp-elementor-product' ),
					'4-5'  => __( '4:5 Portrait Editorial', 'wsp-elementor-product' ),
					'3-4'  => __( '3:4 Tall Fashion', 'wsp-elementor-product' ),
					'4-3'  => __( '4:3 Landscape', 'wsp-elementor-product' ),
					'auto' => __( 'Original Image Ratio', 'wsp-elementor-product' ),
				),
			)
		);

		$this->add_control(
			'blend_white_bg',
			array(
				'label'        => __( 'Blend Studio White Background', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enable_zoom',
			array(
				'label'        => __( 'Hover Magnifier Zoom', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'enable_lightbox',
			array(
				'label'        => __( 'Fullscreen Lightbox Modal', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_video_button',
			array(
				'label'        => __( 'Show Product Video Button', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'custom_video_url',
			array(
				'label'       => __( 'Override Video URL', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => 'https://youtube.com/... or .mp4',
				'condition'   => array( 'show_video_button' => 'yes' ),
			)
		);

		$this->add_control(
			'show_sale_badge',
			array(
				'label'        => __( 'Show Sale Badge', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'sale_badge_mode',
			array(
				'label'     => __( 'Sale Badge Format', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'percent',
				'options'   => array(
					'percent' => __( 'Percentage (-20%)', 'wsp-elementor-product' ),
					'text'    => __( 'Text (Sale!)', 'wsp-elementor-product' ),
				),
				'condition' => array( 'show_sale_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'show_new_badge',
			array(
				'label'        => __( 'Show "New" Badge', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'new_badge_days',
			array(
				'label'     => __( 'New Badge Days', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::NUMBER,
				'default'   => 14,
				'min'       => 1,
				'max'       => 180,
				'condition' => array( 'show_new_badge' => 'yes' ),
			)
		);

		$this->add_control(
			'notice_below_gallery',
			array(
				'label'       => __( 'Notice Below Gallery (Optional)', 'wsp-elementor-product' ),
				'type'        => Controls_Manager::TEXT,
				'default'     => '',
				'placeholder' => __( 'e.g. Studio-calibrated color accuracy', 'wsp-elementor-product' ),
			)
		);

		$this->add_control(
			'notice_below_gallery_icon',
			array(
				'label'     => __( 'Below Gallery Notice Icon', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::SELECT,
				'default'   => 'info',
				'options'   => array(
					'info'     => __( 'Info Circle', 'wsp-elementor-product' ),
					'sparkles' => __( 'Sparkles', 'wsp-elementor-product' ),
					'shield'   => __( 'Verified Shield', 'wsp-elementor-product' ),
					'none'     => __( 'None', 'wsp-elementor-product' ),
				),
				'condition' => array( 'notice_below_gallery!' => '' ),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'studio_clean'        => __( 'Pure Studio Frame', 'wsp-elementor-product' ),
				'elevated_card'       => __( 'Elevated Soft Frame', 'wsp-elementor-product' ),
				'editorial_frameless' => __( 'Frameless Editorial', 'wsp-elementor-product' ),
				'glass_showcase'      => __( 'Frosted Glass Showcase', 'wsp-elementor-product' ),
			),
			'studio_clean'
		);

		$this->start_controls_section(
			'section_gallery_style',
			array(
				'label' => __( 'Gallery Stage, Thumbs & Badges', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'gallery_stage_bg',
			array(
				'label'     => __( 'Image Stage Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-gallery-stage' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->add_responsive_control(
			'gallery_border_radius',
			array(
				'label'      => __( 'Stage Border Radius', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 0, 'max' => 40 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-gallery-stage' => 'border-radius: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_responsive_control(
			'thumb_size',
			array(
				'label'      => __( 'Thumbnail Size', 'wsp-elementor-product' ),
				'type'       => Controls_Manager::SLIDER,
				'size_units' => array( 'px' ),
				'range'      => array(
					'px' => array( 'min' => 44, 'max' => 120 ),
				),
				'selectors'  => array(
					'{{WRAPPER}} .wsp-thumb-item' => 'width: {{SIZE}}{{UNIT}}; height: {{SIZE}}{{UNIT}};',
				),
			)
		);

		$this->add_control(
			'thumb_active_border_color',
			array(
				'label'     => __( 'Active Thumbnail Border', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-thumb-item.is-active' => 'border-color: {{VALUE}};',
				),
			)
		);

		$this->add_control(
			'sale_badge_bg',
			array(
				'label'     => __( 'Sale Badge Background', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array(
					'{{WRAPPER}} .wsp-badge--sale' => 'background-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$settings       = $this->get_settings_for_display();
		$target_product = Plugin::resolve_product( $settings );

		$extra_classes = array(
			'wsp-thumbs-pos-' . sanitize_html_class( (string) ( $settings['thumbs_position'] ?? 'bottom' ) ),
			'wsp-ratio-' . sanitize_html_class( (string) ( $settings['gallery_aspect_ratio'] ?? '1-1' ) ),
			'wsp-variation-swap',
			'wsp-instant-preview',
		);
		if ( 'yes' === ( $settings['blend_white_bg'] ?? 'yes' ) ) {
			$extra_classes[] = 'wsp-blend-studio';
		}
		if ( 'yes' === ( $settings['enable_zoom'] ?? 'yes' ) ) {
			$extra_classes[] = 'wsp-zoom-enabled';
		}

		$extra_attrs = array();
		$default_imgs = array();
		$video_url    = '';

		if ( $target_product instanceof \WC_Product ) {
			$default_imgs = Woodmart_Compat::get_default_gallery_images( $target_product );
			if ( 'yes' === ( $settings['show_video_button'] ?? 'yes' ) ) {
				$video_url = ! empty( $settings['custom_video_url'] )
					? esc_url_raw( (string) $settings['custom_video_url'] )
					: Woodmart_Compat::get_product_video_url( $target_product );
			}

			$gallery_payload = array(
				'defaultGallery'     => $default_imgs,
				'variationGalleries' => array(),
				'variationsMap'      => array(),
			);
			if ( $target_product->is_type( 'variable' ) ) {
				/** @var \WC_Product_Variable $target_product */
				$var_payload                         = Woodmart_Compat::get_variations_gallery_payload( $target_product );
				$gallery_payload['variationGalleries'] = $var_payload['variationGalleries'];
				$gallery_payload['variationsMap']      = $var_payload['variationsMap'];
			}
			$extra_attrs['data-wsp-gallery'] = (string) wp_json_encode( $gallery_payload );
		}

		$this->render_modular_widget(
			static function ( array $s, \WC_Product $prod, bool $is_ed, string $instance_id ) use ( $default_imgs, $video_url ): void {
				Plugin::load_template(
					'single-product/gallery.php',
					array(
						'instance_id'  => $instance_id,
						'settings'     => $s,
						'product'      => $prod,
						'default_imgs' => $default_imgs,
						'video_url'    => $video_url,
					)
				);

				if ( 'yes' === ( $s['enable_lightbox'] ?? 'yes' ) ) :
					?>
					<div class="wsp-modal wsp-lightbox-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Product Image Lightbox', 'wsp-elementor-product' ); ?>" hidden>
						<div class="wsp-modal-backdrop" data-wsp-close></div>
						<div class="wsp-lightbox-dialog">
							<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
								<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
							</button>
							<button type="button" class="wsp-lb-nav wsp-lb-prev" aria-label="<?php esc_attr_e( 'Previous', 'wsp-elementor-product' ); ?>">
								<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="15 18 9 12 15 6"></polyline></svg>
							</button>
							<div class="wsp-lb-media"><img src="" alt=""></div>
							<button type="button" class="wsp-lb-nav wsp-lb-next" aria-label="<?php esc_attr_e( 'Next', 'wsp-elementor-product' ); ?>">
								<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="9 18 15 12 9 6"></polyline></svg>
							</button>
							<div class="wsp-lb-counter">1 / 1</div>
						</div>
					</div>
					<?php
				endif;

				if ( ! empty( $video_url ) ) :
					?>
					<div class="wsp-modal wsp-video-modal" role="dialog" aria-modal="true" aria-label="<?php esc_attr_e( 'Product Video', 'wsp-elementor-product' ); ?>" hidden data-video-url="<?php echo esc_attr( $video_url ); ?>">
						<div class="wsp-modal-backdrop" data-wsp-close></div>
						<div class="wsp-modal-card wsp-modal-card--video">
							<div class="wsp-modal-header">
								<h3 class="wsp-modal-title"><?php esc_html_e( 'Product Video', 'wsp-elementor-product' ); ?></h3>
								<button type="button" class="wsp-modal-close" data-wsp-close aria-label="<?php esc_attr_e( 'Close', 'wsp-elementor-product' ); ?>">
									<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
								</button>
							</div>
							<div class="wsp-modal-body wsp-video-container"></div>
						</div>
					</div>
					<?php
				endif;
			},
			$extra_classes,
			$extra_attrs
		);
	}
}
