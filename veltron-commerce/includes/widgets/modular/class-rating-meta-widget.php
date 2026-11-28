<?php
/**
 * Modular Elementor Widget: Rating Stars, Live SKU, Category & Tags Row.
 *
 * Automatically syncs live variation SKU changes from `wsp_add_to_cart` and
 * scrolls/opens the Reviews tab inside `wsp_tabs` on rating click.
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
 * Product Rating & Meta Row Widget.
 */
class Rating_Meta_Widget extends Base_Product_Widget {

	public function get_name(): string {
		return 'wsp_rating_meta';
	}

	public function get_title(): string {
		return __( 'Product Rating, SKU & Meta', 'wsp-elementor-product' );
	}

	public function get_icon(): string {
		return 'eicon-product-rating wsp-eicon';
	}

	public function get_keywords(): array {
		return array( 'woocommerce', 'product', 'rating', 'stars', 'reviews', 'sku', 'category', 'tags', 'meta', 'modular', 'wsp' );
	}

	protected function register_controls(): void {
		$this->register_product_source_section();

		$this->start_controls_section(
			'section_rating_meta_content',
			array(
				'label' => __( 'Meta & Rating Visibility', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$this->add_control(
			'show_rating',
			array(
				'label'        => __( 'Show Star Rating & Review Count', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_sku',
			array(
				'label'        => __( 'Show Live Product SKU', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_categories',
			array(
				'label'        => __( 'Show Product Categories', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => 'yes',
				'return_value' => 'yes',
			)
		);

		$this->add_control(
			'show_tags',
			array(
				'label'        => __( 'Show Product Tags', 'wsp-elementor-product' ),
				'type'         => Controls_Manager::SWITCHER,
				'default'      => '',
				'return_value' => 'yes',
			)
		);

		$this->add_responsive_control(
			'meta_justify',
			array(
				'label'   => __( 'Alignment', 'wsp-elementor-product' ),
				'type'    => Controls_Manager::CHOOSE,
				'options' => array(
					'flex-start' => array(
						'title' => __( 'Start', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-left',
					),
					'center'     => array(
						'title' => __( 'Center', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-center',
					),
					'flex-end'   => array(
						'title' => __( 'End', 'wsp-elementor-product' ),
						'icon'  => 'eicon-text-align-right',
					),
				),
				'selectors' => array(
					'{{WRAPPER}} .wsp-rating-sku-row' => 'justify-content: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();

		$this->register_design_preset_section(
			array(
				'inline_pills'    => __( 'Soft Inline Pills', 'wsp-elementor-product' ),
				'editorial_clean' => __( 'Clean Editorial Divider', 'wsp-elementor-product' ),
				'framed_bar'      => __( 'Framed Summary Strip', 'wsp-elementor-product' ),
				'minimal_muted'   => __( 'Subtle Minimal', 'wsp-elementor-product' ),
			),
			'inline_pills'
		);

		$this->start_controls_section(
			'section_rating_meta_style',
			array(
				'label' => __( 'Stars & Meta Colors', 'wsp-elementor-product' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'meta_typography',
				'selector' => '{{WRAPPER}} .wsp-rating-sku-row, {{WRAPPER}} .wsp-rating-count, {{WRAPPER}} .wsp-sku-inline, {{WRAPPER}} .wsp-cat-inline',
			)
		);

		$this->add_control(
			'star_color',
			array(
				'label'     => __( 'Star Fill Color', 'wsp-elementor-product' ),
				'type'      => Controls_Manager::COLOR,
				'default'   => '#f59e0b',
				'selectors' => array(
					'{{WRAPPER}} .wsp-modular-widget' => '--wsp-star-color: {{VALUE}};',
				),
			)
		);

		$this->end_controls_section();
	}

	protected function render(): void {
		$this->render_modular_widget(
			static function ( array $settings, \WC_Product $product ): void {
				$show_rating = 'yes' === ( $settings['show_rating'] ?? 'yes' ) && wc_review_ratings_enabled();
				$show_sku    = 'yes' === ( $settings['show_sku'] ?? 'yes' ) && wc_product_sku_enabled() && ( $product->get_sku() || $product->is_type( 'variable' ) );
				$show_cats   = 'yes' === ( $settings['show_categories'] ?? 'yes' );
				$show_tags   = 'yes' === ( $settings['show_tags'] ?? '' );

				$initial_selection = $product->is_type( 'variable' ) ? Woodmart_Compat::get_initial_variation_selection( $product, true ) : array( 'variation' => null );
				$initial_variation = ( $initial_selection['variation'] instanceof \WC_Product_Variation ) ? $initial_selection['variation'] : null;

				$parent_sku = $product->get_sku() ? $product->get_sku() : __( 'N/A', 'wsp-elementor-product' );
				$active_sku = ( $initial_variation && $initial_variation->get_sku() ) ? $initial_variation->get_sku() : $parent_sku;
				$categories = $show_cats ? wc_get_product_terms( $product->get_id(), 'product_cat', array( 'fields' => 'all' ) ) : array();
				$tags       = $show_tags ? wc_get_product_terms( $product->get_id(), 'product_tag', array( 'fields' => 'all' ) ) : array();
				$list_sep   = Plugin::list_sep();
				?>
				<div class="wsp-rating-sku-row">
					<?php if ( $show_rating ) : ?>
						<?php
						$rating_summary = Plugin::get_product_reviews_data( $product );
						$review_count   = (int) ( $rating_summary['review_count'] ?? $product->get_review_count() );
						$average        = (float) ( $rating_summary['avg_rating'] ?? $product->get_average_rating() );
						$has_ratings    = ( $review_count > 0 || $average > 0 );
						?>
						<a href="#reviews" class="wsp-rating-link" data-wsp-open-tab="reviews">
							<?php echo Plugin::render_svg_stars( $average ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
							<?php if ( $has_ratings ) : ?>
								<span class="wsp-rating-avg"><?php echo esc_html( number_format_i18n( $average, 1 ) ); ?></span>
								<span class="wsp-rating-count">(<?php echo esc_html( sprintf( _n( '%s review', '%s reviews', max( 1, $review_count ), 'wsp-elementor-product' ), number_format_i18n( max( 1, $review_count ) ) ) ); ?>)</span>
							<?php else : ?>
								<span class="wsp-rating-count"><?php esc_html_e( 'Be the first to review', 'wsp-elementor-product' ); ?></span>
							<?php endif; ?>
						</a>
					<?php endif; ?>

					<?php if ( $show_sku ) : ?>
						<div class="wsp-sku-inline">
							<span class="wsp-sku-label"><?php esc_html_e( 'SKU:', 'wsp-elementor-product' ); ?></span>
							<span class="wsp-sku-val" data-default-sku="<?php echo esc_attr( $parent_sku ); ?>"><?php echo esc_html( $active_sku ); ?></span>
						</div>
					<?php endif; ?>

					<?php if ( $show_cats && ! empty( $categories ) && ! is_wp_error( $categories ) ) : ?>
						<div class="wsp-cat-inline">
							<span class="wsp-cat-inline-label"><?php esc_html_e( 'Category:', 'wsp-elementor-product' ); ?></span>
							<?php
							$links = array();
							foreach ( $categories as $cat ) {
								$link = get_term_link( $cat );
								if ( ! is_wp_error( $link ) ) {
									$links[] = '<a href="' . esc_url( $link ) . '">' . esc_html( $cat->name ) . '</a>';
								}
							}
							echo wp_kses_post( implode( $list_sep, $links ) );
							?>
						</div>
					<?php endif; ?>

					<?php if ( $show_tags && ! empty( $tags ) && ! is_wp_error( $tags ) ) : ?>
						<div class="wsp-cat-inline">
							<span class="wsp-cat-inline-label"><?php esc_html_e( 'Tags:', 'wsp-elementor-product' ); ?></span>
							<?php
							$tlinks = array();
							foreach ( $tags as $tag_term ) {
								$link = get_term_link( $tag_term );
								if ( ! is_wp_error( $link ) ) {
									$tlinks[] = '<a href="' . esc_url( $link ) . '">' . esc_html( $tag_term->name ) . '</a>';
								}
							}
							echo wp_kses_post( implode( $list_sep, $tlinks ) );
							?>
						</div>
					<?php endif; ?>
				</div>
				<?php
			}
		);
	}
}
